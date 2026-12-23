<?php

namespace TypechoPlugin\WiAdmin\Services;

use Typecho\Request;
use Typecho\Widget\Exception as WidgetException;
use TypechoPlugin\WiAdmin\Db;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 评论反垃圾与 Cloudflare Turnstile 无感验证服务（#6）
 */
class AntiSpamService
{
    /** 兼容的蜜罐字段名列表 */
    private const HONEYPOT_FIELDS = [
        'website_hp',
        'wi_hp',
        'wi_website_hp',
        'hp_field',
    ];

    /** 单次请求内防重复校验（避免异常重复钩子触发二次限频） */
    private static bool $passedInRequest = false;

    /**
     * Widget_Feedback::comment 过滤器
     *
     * @param array $comment 评论数据
     * @param mixed $post    关联内容对象
     * @return array
     * @throws WidgetException
     */
    public static function filterComment(array $comment, $post = null): array
    {
        if (self::$passedInRequest || (string) Db::setting('spam_enabled', '1') !== '1') {
            return $comment;
        }

        // 已登录管理员直接放行
        try {
            $user = User::alloc();
            if ($user->hasLogin() && $user->pass('administrator', true)) {
                return $comment;
            }
        } catch (\Throwable $e) {
            // 忽略用户组件初始化异常，按访客校验
        }

        $request = Request::getInstance();
        $ip = trim((string) ($comment['ip'] ?? $request->getIp()));
        if ($ip === '') {
            $ip = (string) $request->getIp();
        }
        $cid = (int) ($comment['cid'] ?? 0);
        $target = 'cid:' . $cid;

        // 1. 蜜罐字段拦截
        if ((string) Db::setting('spam_honeypot', '1') === '1') {
            foreach (self::HONEYPOT_FIELDS as $field) {
                $hpVal = trim((string) $request->get($field, ''));
                if ($hpVal !== '') {
                    Db::log('comment.spam', $target, '触发蜜罐拦截 (' . $field . ')', 0, 'guest');
                    throw new WidgetException('评论验证未通过，请勿使用自动化工具提交。', 403);
                }
            }
        }

        // 2. Cloudflare Turnstile 验证
        if ((string) Db::setting('turnstile_enabled', '0') === '1') {
            $secret = trim((string) Db::setting('turnstile_secret_key', ''));
            if ($secret !== '') {
                $token = trim((string) $request->get('cf-turnstile-response', ''));
                if ($token === '') {
                    $token = trim((string) $request->get('cf_turnstile_response', ''));
                }
                if ($token === '' || !self::verifyTurnstile($token, $ip)) {
                    Db::log('comment.spam', $target, 'Turnstile 人机验证失败', 0, 'guest');
                    throw new WidgetException('人机验证未通过或已过期，请刷新页面完成验证后重试。', 403);
                }
            }
        }

        // 3. IP 频率限制（支持冷却秒数 + 可选窗口次数上限）
        $rateSeconds = max(0, (int) Db::setting('spam_rate_limit_seconds', '15'));
        $rlKey = 'comment_rl_' . md5($ip);
        if ($rateSeconds > 0 && Db::cacheGet($rlKey) !== null) {
            Db::log('comment.spam', $target, '触发评论频率限制 (' . $rateSeconds . 's)', 0, 'guest');
            throw new WidgetException('评论提交过于频繁，请 ' . $rateSeconds . ' 秒后再试。', 403);
        }

        $windowMax = max(0, (int) Db::setting('spam_rate_window_max', '0'));
        $windowMinutes = max(1, (int) Db::setting('spam_rate_window_minutes', '10'));
        $burstKey = 'comment_burst_' . md5($ip);
        $burstData = null;
        if ($windowMax > 0) {
            $now = time();
            $windowSec = $windowMinutes * 60;
            $rawBurst = Db::cacheGet($burstKey);
            $timestamps = is_array($rawBurst) ? array_values(array_filter($rawBurst, static function ($ts) use ($now, $windowSec) {
                return is_numeric($ts) && ((int) $ts > ($now - $windowSec));
            })) : [];
            if (count($timestamps) >= $windowMax) {
                Db::log('comment.spam', $target, '触发窗口频率限制 (' . $windowMax . '/' . $windowMinutes . 'm)', 0, 'guest');
                throw new WidgetException('您在短时间内提交的评论过多，请稍后再试。', 403);
            }
            $timestamps[] = $now;
            $burstData = [$timestamps, $windowSec];
        }

        $text = (string) ($comment['text'] ?? '');
        $plainText = trim(strip_tags($text));

        // 4. 最短字数校验
        $minLength = max(0, (int) Db::setting('spam_min_length', '2'));
        if ($minLength > 0 && mb_strlen($plainText, 'UTF-8') < $minLength) {
            throw new WidgetException('评论内容过短，请至少输入 ' . $minLength . ' 个有效字符。', 403);
        }

        // 5. 最大外链数校验
        $maxLinksRaw = trim((string) Db::setting('spam_max_links', '2'));
        if ($maxLinksRaw !== '' && is_numeric($maxLinksRaw)) {
            $maxLinks = max(0, (int) $maxLinksRaw);
            $linkCount = self::countLinks($text);
            if ($linkCount > $maxLinks) {
                Db::log('comment.spam', $target, '外链数量超限 (' . $linkCount . '>' . $maxLinks . ')', 0, 'guest');
                throw new WidgetException('评论中包含过多链接（最多允许 ' . $maxLinks . ' 个），请精简后重试。', 403);
            }
        }

        // 6. 敏感词拦截
        $blockedRaw = trim((string) Db::setting('spam_blocked_words', ''));
        if ($blockedRaw !== '') {
            $words = preg_split('/[\r\n,，]+/u', $blockedRaw) ?: [];
            $haystack = implode("\n", [
                $text,
                (string) ($comment['author'] ?? ''),
                (string) ($comment['url'] ?? ''),
            ]);
            foreach ($words as $word) {
                $word = trim((string) $word);
                if ($word === '') {
                    continue;
                }
                if (mb_stripos($haystack, $word, 0, 'UTF-8') !== false) {
                    Db::log('comment.spam', $target, '命中敏感词过滤', 0, 'guest');
                    throw new WidgetException('评论内容包含不允许的敏感词，请修改后再提交。', 403);
                }
            }
        }

        // 全部通过后写入限频标记
        self::$passedInRequest = true;
        if ($rateSeconds > 0) {
            Db::cacheSet($rlKey, time(), $rateSeconds);
        }
        if ($burstData !== null) {
            Db::cacheSet($burstKey, $burstData[0], $burstData[1]);
        }

        return $comment;
    }

    /**
     * 校验 Cloudflare Turnstile 令牌（超时 5 秒）
     */
    public static function verifyTurnstile(string $token, string $ip = ''): bool
    {
        $token = trim($token);
        $secret = trim((string) Db::setting('turnstile_secret_key', ''));
        if ($token === '' || $secret === '') {
            return false;
        }

        $endpoint = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
        $postFields = [
            'secret'   => $secret,
            'response' => $token,
        ];
        if ($ip !== '') {
            $postFields['remoteip'] = $ip;
        }
        $body = http_build_query($postFields);
        $raw = null;

        if (function_exists('curl_init')) {
            $ch = curl_init($endpoint);
            if ($ch !== false) {
                curl_setopt_array($ch, [
                    CURLOPT_POST           => true,
                    CURLOPT_POSTFIELDS     => $body,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_TIMEOUT        => 5,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_HTTPHEADER     => [
                        'Content-Type: application/x-www-form-urlencoded',
                        'Accept: application/json',
                    ],
                ]);
                $res = curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                if (is_string($res) && $res !== '' && $code >= 200 && $code < 300) {
                    $raw = $res;
                }
            }
        } else {
            $ctx = stream_context_create([
                'http' => [
                    'method'        => 'POST',
                    'header'        => "Content-Type: application/x-www-form-urlencoded\r\nAccept: application/json\r\n",
                    'content'       => $body,
                    'timeout'       => 5,
                    'ignore_errors' => true,
                ],
            ]);
            $res = @file_get_contents($endpoint, false, $ctx);
            if (is_string($res) && $res !== '') {
                $raw = $res;
            }
        }

        if (!is_string($raw) || $raw === '') {
            return false;
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) && !empty($decoded['success']);
    }

    /**
     * 统计评论文本中的链接数量
     */
    private static function countLinks(string $text): int
    {
        $urls = [];
        if (preg_match_all('/(?:https?:\/\/|www\.)[^\s<>"\'\)\]]+/i', $text, $m)) {
            foreach ($m[0] as $u) {
                $urls[] = strtolower(trim((string) $u));
            }
        }
        if (preg_match_all('/<a\b[^>]*\bhref\s*=\s*["\']?([^"\'\s>]+)/i', $text, $m2)) {
            foreach ($m2[1] as $u) {
                $u = strtolower(trim((string) $u));
                if ($u !== '' && $u[0] !== '#') {
                    $urls[] = $u;
                }
            }
        }
        return count($urls);
    }
}

<?php

namespace TypechoPlugin\WiAdmin\Services;

use Typecho\Date as TypechoDate;
use Typecho\Db as TypechoDb;
use Typecho\Router;
use TypechoPlugin\WiAdmin\Db;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * IndexNow + 百度主动推送 & RSS Feed 净化服务（#12）
 */
class SeoPushService
{
    /**
     * Widget_Contents_Post_Edit::finishPublish 回调
     *
     * @param array $contents 文章数据
     * @param mixed $edit     编辑组件实例
     */
    public static function onPublish(array $contents, $edit): void
    {
        try {
            $indexNowOn = (string) Db::setting('indexnow_enabled', '0') === '1';
            $baiduOn = (string) Db::setting('baidu_push_enabled', '0') === '1';
            if (!$indexNowOn && !$baiduOn) {
                return;
            }

            $type = (string) ($contents['type'] ?? 'post');
            $status = is_object($edit) && isset($edit->status) ? (string) $edit->status : 'publish';
            $password = trim((string) ($contents['password'] ?? ''));
            if ($type !== 'post' || $status !== 'publish' || $password !== '') {
                return;
            }

            $url = '';
            if (is_object($edit) && isset($edit->permalink) && is_string($edit->permalink)) {
                $url = trim($edit->permalink);
            }
            if ($url === '' && is_object($edit) && isset($edit->cid)) {
                $url = self::resolvePostUrl((int) $edit->cid);
            }
            if ($url === '' || !preg_match('#^https?://#i', $url)) {
                return;
            }

            $res = self::pushUrls([$url]);
            Db::log('seo.push', 'post:' . (int) ($edit->cid ?? 0), substr((string) $res['message'], 0, 240), 0, 'system');
        } catch (\Throwable $e) {
            Db::log('seo.error', 'publish', substr($e->getMessage(), 0, 240), 0, 'system');
        }
    }

    /**
     * 向已启用的搜索引擎主动推送 URL 列表（cURL 超时 5 秒）
     */
    public static function pushUrls(array $urls): array
    {
        $cleanUrls = [];
        foreach ($urls as $u) {
            $u = trim((string) $u);
            if ($u !== '' && preg_match('#^https?://#i', $u) && filter_var($u, FILTER_VALIDATE_URL)) {
                $cleanUrls[] = $u;
            }
        }
        $cleanUrls = array_values(array_unique($cleanUrls));

        if (empty($cleanUrls)) {
            return [
                'ok'       => false,
                'indexnow' => ['enabled' => false, 'ok' => false, 'message' => '无有效 URL'],
                'baidu'    => ['enabled' => false, 'ok' => false, 'message' => '无有效 URL'],
                'message'  => '没有可推送的有效 URL（需以 http:// 或 https:// 开头）。',
            ];
        }

        $indexNowResult = ['enabled' => false, 'ok' => false, 'message' => '未启用'];
        $baiduResult = ['enabled' => false, 'ok' => false, 'message' => '未启用'];
        $messages = [];
        $anyEnabled = false;
        $anyOk = false;

        // 1. IndexNow
        if ((string) Db::setting('indexnow_enabled', '0') === '1') {
            $anyEnabled = true;
            $indexNowResult = self::pushIndexNow($cleanUrls);
            $indexNowResult['enabled'] = true;
            if ($indexNowResult['ok']) {
                $anyOk = true;
            }
            $messages[] = 'IndexNow：' . $indexNowResult['message'];
        }

        // 2. 百度站长主动推送
        if ((string) Db::setting('baidu_push_enabled', '0') === '1') {
            $anyEnabled = true;
            $baiduResult = self::pushBaidu($cleanUrls);
            $baiduResult['enabled'] = true;
            if ($baiduResult['ok']) {
                $anyOk = true;
            }
            $messages[] = '百度：' . $baiduResult['message'];
        }

        if (!$anyEnabled) {
            return [
                'ok'       => false,
                'indexnow' => $indexNowResult,
                'baidu'    => $baiduResult,
                'message'  => '请先开启 IndexNow 或百度主动推送开关并保存配置。',
            ];
        }

        return [
            'ok'       => $anyOk,
            'indexnow' => $indexNowResult,
            'baidu'    => $baiduResult,
            'count'    => count($cleanUrls),
            'message'  => implode('；', $messages),
        ];
    }

    /**
     * RSS / Feed 内容净化：剥离隐藏内容与所有 [ri-*]/[wi-*] 短代码
     *
     * @param string $html   原始内容
     * @param mixed  $widget Archive 组件
     * @return string
     */
    public static function sanitizeFeed(string $html, $widget): string
    {
        if ($html === '') {
            return '';
        }

        // 去除 Markdown 标记头
        $html = str_replace('<!--markdown-->', '', $html);

        // 彻底剥离登录可见与评论可见隐藏内容，严防在 RSS 中泄露
        $html = (string) preg_replace(
            '/(?:<p>\s*)?\[ri-login-hide\b[^\]]*\][\s\S]*?\[\/ri-login-hide\](?:\s*<\/p>)?/i',
            '<p>（此处包含登录可见内容，请前往原文查看）</p>',
            $html
        );
        $html = (string) preg_replace(
            '/(?:<p>\s*)?\[ri-reply-hide\b[^\]]*\][\s\S]*?\[\/ri-reply-hide\](?:\s*<\/p>)?/i',
            '<p>（此处包含评论可见内容，请前往原文查看）</p>',
            $html
        );

        // 剥离依赖前端交互的短代码（优惠券/探针/优缺点/外链卡片等）
        $html = (string) preg_replace('/(?:<p>\s*)?\[wi-probe\b[^\]]*\/?\](?:\s*\[\/wi-probe\])?(?:\s*<\/p>)?/i', '', $html);
        $html = (string) preg_replace('/(?:<p>\s*)?\[wi-coupon\b[^\]]*\/?\](?:[\s\S]*?\[\/wi-coupon\])?(?:\s*<\/p>)?/i', '', $html);

        // 其余 [ri-*] / [wi-*] 仅剥离短代码标签，保留内部文字
        $html = (string) preg_replace('/\[\/?(?:ri|wi)-[a-z0-9_\-]+(?:\s+[^\]]*)?\/?\]/i', '', $html);

        return $html;
    }

    /**
     * 获取最近已发布文章 URL 列表（供后台一键推送）
     */
    public static function latestPostUrls(int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));
        $db = Db::db();
        $options = Options::alloc();
        $index = (string) $options->index;
        $urls = [rtrim((string) $options->siteUrl, '/') . '/'];

        $posts = $db->fetchAll(
            $db->select('cid', 'slug', 'created')
                ->from('table.contents')
                ->where('type = ?', 'post')
                ->where('status = ?', 'publish')
                ->where("password IS NULL OR password = ''")
                ->order('created', TypechoDb::SORT_DESC)
                ->limit($limit)
        ) ?: [];

        foreach ($posts as $post) {
            $cid = (int) $post['cid'];
            $url = self::buildPostUrl($cid, (string) $post['slug'], (int) $post['created'], $index);
            if ($url !== '') {
                $urls[] = $url;
            }
        }

        return array_values(array_unique($urls));
    }

    /**
     * 根据 CID 解析文章绝对链接
     */
    public static function resolvePostUrl(int $cid): string
    {
        if ($cid <= 0) {
            return '';
        }
        $db = Db::db();
        $post = $db->fetchRow(
            $db->select('cid', 'slug', 'created')
                ->from('table.contents')
                ->where('cid = ?', $cid)
                ->limit(1)
        );
        if (!$post) {
            return '';
        }
        return self::buildPostUrl($cid, (string) $post['slug'], (int) $post['created'], (string) Options::alloc()->index);
    }

    private static function buildPostUrl(int $cid, string $slug, int $created, string $index): string
    {
        $db = Db::db();
        $catRow = $db->fetchRow(
            $db->select('m.slug')
                ->from('table.relationships AS r')
                ->join('table.metas AS m', 'r.mid = m.mid')
                ->where('r.cid = ?', $cid)
                ->where('m.type = ?', 'category')
                ->limit(1)
        );
        $catSlug = $catRow ? (string) $catRow['slug'] : 'default';
        $date = new TypechoDate($created);
        $url = Router::url('post', [
            'cid'       => $cid,
            'slug'      => urlencode($slug),
            'year'      => $date->year,
            'month'     => $date->month,
            'day'       => $date->day,
            'category'  => $catSlug,
            'directory' => $catSlug,
        ], $index);
        return ($url !== '' && $url !== '#') ? $url : '';
    }

    private static function pushIndexNow(array $urls): array
    {
        $key = trim((string) Db::setting('indexnow_key', ''));
        if ($key === '') {
            return ['ok' => false, 'message' => '未配置 IndexNow Key'];
        }
        $endpoint = trim((string) Db::setting('indexnow_endpoint', 'https://api.indexnow.org/indexnow'));
        if ($endpoint === '' || !preg_match('#^https?://#i', $endpoint)) {
            $endpoint = 'https://api.indexnow.org/indexnow';
        }

        $siteUrl = rtrim((string) Options::alloc()->siteUrl, '/');
        $host = (string) (parse_url($siteUrl, PHP_URL_HOST) ?: parse_url($urls[0], PHP_URL_HOST) ?: '');
        if ($host === '') {
            return ['ok' => false, 'message' => '无法解析站点域名'];
        }

        $payload = json_encode([
            'host'        => $host,
            'key'         => $key,
            'keyLocation' => $siteUrl . '/' . rawurlencode($key) . '.txt',
            'urlList'     => array_values($urls),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $resp = self::httpPost($endpoint, (string) $payload, [
            'Content-Type: application/json; charset=utf-8',
        ], 5);

        if (!$resp['ok']) {
            return ['ok' => false, 'message' => '请求异常（' . $resp['error'] . '）'];
        }

        $code = (int) $resp['status'];
        if ($code === 200 || $code === 202) {
            return ['ok' => true, 'status' => $code, 'message' => '已推送 ' . count($urls) . ' 条（HTTP ' . $code . '）'];
        }
        return ['ok' => false, 'status' => $code, 'message' => '接口返回 HTTP ' . $code];
    }

    private static function pushBaidu(array $urls): array
    {
        $token = trim((string) Db::setting('baidu_push_token', ''));
        if ($token === '') {
            return ['ok' => false, 'message' => '未配置百度推送 Token'];
        }
        $site = trim((string) Db::setting('baidu_push_site', ''));
        if ($site === '') {
            $site = rtrim((string) Options::alloc()->siteUrl, '/');
        }

        $endpoint = 'http://data.zz.baidu.com/urls?site=' . rawurlencode($site) . '&token=' . rawurlencode($token);
        $body = implode("\n", $urls);

        $resp = self::httpPost($endpoint, $body, [
            'Content-Type: text/plain; charset=utf-8',
        ], 5);

        if (!$resp['ok']) {
            return ['ok' => false, 'message' => '请求异常（' . $resp['error'] . '）'];
        }

        $decoded = json_decode((string) $resp['body'], true);
        if (is_array($decoded)) {
            if (isset($decoded['error'])) {
                $msg = (string) ($decoded['message'] ?? ('错误码 ' . $decoded['error']));
                return ['ok' => false, 'status' => (int) $resp['status'], 'message' => $msg];
            }
            $okCount = (int) ($decoded['success'] ?? 0);
            $remain = isset($decoded['remain']) ? (int) $decoded['remain'] : null;
            $msg = '成功 ' . $okCount . ' 条' . ($remain !== null ? ('，今日剩余额度 ' . $remain) : '');
            return ['ok' => $okCount > 0 || (int) $resp['status'] === 200, 'status' => (int) $resp['status'], 'message' => $msg];
        }

        $code = (int) $resp['status'];
        return [
            'ok'      => $code >= 200 && $code < 300,
            'status'  => $code,
            'message' => 'HTTP ' . $code,
        ];
    }

    private static function httpPost(string $url, string $body, array $headers, int $timeout = 5): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'cURL 初始化失败'];
            }
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $res = curl_exec($ch);
            $err = curl_error($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($res === false) {
                return ['ok' => false, 'status' => 0, 'body' => '', 'error' => $err !== '' ? $err : '请求超时'];
            }
            return ['ok' => true, 'status' => $status, 'body' => (string) $res, 'error' => ''];
        }

        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => implode("\r\n", $headers) . "\r\n",
                'content'       => $body,
                'timeout'       => $timeout,
                'ignore_errors' => true,
            ],
        ]);
        $res = @file_get_contents($url, false, $ctx);
        $status = 0;
        if (isset($http_response_header) && is_array($http_response_header) && isset($http_response_header[0])) {
            if (preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
                $status = (int) $m[1];
            }
        }
        if ($res === false) {
            return ['ok' => false, 'status' => $status, 'body' => '', 'error' => 'HTTP 请求失败'];
        }
        return ['ok' => true, 'status' => $status ?: 200, 'body' => (string) $res, 'error' => ''];
    }
}

<?php

namespace TypechoPlugin\WiAdmin\Services;

use Typecho\Common;
use TypechoPlugin\WiAdmin\Db;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 评论双向实时通知服务（#7）：
 * - 零依赖轻量 PHP SMTP Socket 客户端（支持 ssl / tls STARTTLS / none、AUTH LOGIN）
 * - Webhook 通知（企业微信 / 飞书 / Bark / 钉钉 / Server酱 / 通用 JSON；明确不做 Telegram）
 * - 新评论通知站长 + 回复评论邮件通知原评论者
 */
class NotifyService
{
    /**
     * Widget_Feedback::finishComment 钩子回调
     *
     * @param mixed $feedback Widget\Feedback 实例
     */
    public static function onComment($feedback): void
    {
        try {
            if ((string) Db::setting('notify_enabled', '0') !== '1') {
                return;
            }
            if (!is_object($feedback)) {
                return;
            }

            $coid = (int) ($feedback->coid ?? 0);
            $cid = (int) ($feedback->cid ?? 0);
            $author = trim((string) ($feedback->author ?? '访客'));
            $mail = trim((string) ($feedback->mail ?? ''));
            $text = trim((string) ($feedback->text ?? ''));
            $status = (string) ($feedback->status ?? 'approved');
            $parent = (int) ($feedback->parent ?? 0);
            $authorId = (int) ($feedback->authorId ?? 0);
            $ownerId = (int) ($feedback->ownerId ?? 0);
            $permalink = trim((string) ($feedback->permalink ?? ''));

            if ($status === 'spam') {
                return;
            }

            $options = Options::alloc();
            $siteTitle = trim((string) $options->title) ?: 'WiBlog';
            $siteUrl = rtrim((string) $options->siteUrl, '/');
            $adminManageUrl = Common::url('manage-comments.php', (string) $options->adminUrl);

            $postTitle = trim((string) ($feedback->title ?? ''));
            if ($postTitle === '' && $cid > 0) {
                $row = Db::db()->fetchRow(
                    Db::db()->select('title')->from('table.contents')->where('cid = ?', $cid)->limit(1)
                );
                if ($row) {
                    $postTitle = trim((string) $row['title']);
                }
            }
            if ($postTitle === '') {
                $postTitle = '文章 #' . $cid;
            }
            if ($permalink === '') {
                $permalink = $siteUrl . '/#comment-' . $coid;
            }

            $isAdminAuthor = ($authorId > 0 && $ownerId > 0 && $authorId === $ownerId);
            $statusLabel = $status === 'approved' ? '已展示' : '待审核';
            $adminNotifiedEmail = '';

            // 1. 推送站长（邮件 + Webhook，站长本人回复不重复打扰自己）
            if (!$isAdminAuthor) {
                $adminEmail = trim((string) Db::setting('notify_admin_email', ''));
                if ($adminEmail === '' && $ownerId > 0) {
                    $ownerRow = Db::db()->fetchRow(
                        Db::db()->select('mail')->from('table.users')->where('uid = ?', $ownerId)->limit(1)
                    );
                    if ($ownerRow) {
                        $adminEmail = trim((string) $ownerRow['mail']);
                    }
                }
                if ($adminEmail === '') {
                    $adminEmail = trim((string) Db::setting('smtp_user', ''));
                }

                if ($adminEmail !== '' && filter_var($adminEmail, FILTER_VALIDATE_EMAIL) && self::isSmtpConfigured()) {
                    $subject = '[' . $siteTitle . '] 新评论：' . $postTitle;
                    $html = self::renderAdminEmailHtml(
                        $siteTitle,
                        $postTitle,
                        $author,
                        $mail,
                        $text,
                        $statusLabel,
                        $permalink,
                        $adminManageUrl
                    );
                    $res = self::sendSmtpMail($adminEmail, $subject, $html);
                    if ($res['ok']) {
                        $adminNotifiedEmail = strtolower($adminEmail);
                        Db::log('notify.email', 'coid:' . $coid, '站长新评论邮件发送成功 -> ' . $adminEmail, 0, 'system');
                    } else {
                        Db::log('notify.error', 'coid:' . $coid, '站长邮件失败：' . $res['message'], 0, 'system');
                    }
                }

                $webhookUrl = trim((string) Db::setting('webhook_url', ''));
                if ($webhookUrl !== '') {
                    $whTitle = '[' . $siteTitle . '] 收到新评论';
                    $whBody = "文章：{$postTitle}\n作者：{$author}（{$statusLabel}）\n内容：" . mb_substr($text, 0, 240, 'UTF-8');
                    $whRes = self::sendWebhook($whTitle, $whBody, $permalink);
                    if ($whRes['ok']) {
                        Db::log('notify.webhook', 'coid:' . $coid, 'Webhook 推送成功', 0, 'system');
                    } else {
                        Db::log('notify.error', 'coid:' . $coid, 'Webhook 推送失败：' . $whRes['message'], 0, 'system');
                    }
                }
            }

            // 2. 回复他人评论时，给原评论者发送 HTML 邮件（仅在评论已审核通过时发送）
            if (
                (string) Db::setting('notify_reply_user', '1') === '1'
                && $parent > 0
                && $status === 'approved'
                && self::isSmtpConfigured()
            ) {
                $parentRow = Db::db()->fetchRow(
                    Db::db()->select('coid', 'author', 'mail', 'text')
                        ->from('table.comments')
                        ->where('coid = ?', $parent)
                        ->limit(1)
                );
                if ($parentRow) {
                    $parentMail = trim((string) ($parentRow['mail'] ?? ''));
                    $parentAuthor = trim((string) ($parentRow['author'] ?? '朋友'));
                    $parentText = trim((string) ($parentRow['text'] ?? ''));
                    $sameAsSelf = ($mail !== '' && strtolower($parentMail) === strtolower($mail));
                    $alreadySentAdmin = ($adminNotifiedEmail !== '' && strtolower($parentMail) === $adminNotifiedEmail);

                    if (
                        $parentMail !== ''
                        && filter_var($parentMail, FILTER_VALIDATE_EMAIL)
                        && !$sameAsSelf
                        && !$alreadySentAdmin
                    ) {
                        $replySubject = '[' . $siteTitle . '] 您在《' . $postTitle . '》的评论收到新回复';
                        $replyHtml = self::renderReplyEmailHtml(
                            $siteTitle,
                            $postTitle,
                            $parentAuthor,
                            $parentText,
                            $author,
                            $text,
                            $permalink
                        );
                        $replyRes = self::sendSmtpMail($parentMail, $replySubject, $replyHtml);
                        if ($replyRes['ok']) {
                            Db::log('notify.reply', 'coid:' . $coid, '回复通知发送成功 -> ' . $parentMail, 0, 'system');
                        } else {
                            Db::log('notify.error', 'coid:' . $coid, '回复通知失败：' . $replyRes['message'], 0, 'system');
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Db::log('notify.error', 'comment', substr($e->getMessage(), 0, 240), 0, 'system');
        }
    }

    /**
     * 后台测试发送（email / webhook）
     */
    public static function sendTest(string $channel, string $to = ''): array
    {
        $channel = strtolower(trim($channel));
        $options = Options::alloc();
        $siteTitle = trim((string) $options->title) ?: 'WiBlog';
        $siteUrl = (string) $options->siteUrl;

        if ($channel === 'webhook') {
            $res = self::sendWebhook(
                '[' . $siteTitle . '] 通知通道测试',
                '这是一条来自 WiAdmin 的测试推送，说明您的 Webhook 配置工作正常。时间：' . date('Y-m-d H:i:s'),
                $siteUrl
            );
            Db::log('notify.test', 'webhook', $res['ok'] ? '测试成功' : ('测试失败：' . $res['message']));
            return $res;
        }

        // 默认邮件通道测试
        $target = trim($to);
        if ($target === '') {
            $target = trim((string) Db::setting('notify_admin_email', ''));
        }
        if ($target === '') {
            $target = trim((string) Db::setting('smtp_user', ''));
        }
        if ($target === '' || !filter_var($target, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => '请先填写有效的测试收件邮箱或站长通知邮箱。'];
        }

        $html = self::wrapEmailLayout(
            $siteTitle,
            'SMTP 邮件配置测试成功',
            '<p style="margin:0 0 12px;">您好，这是一封来自 <strong>' . self::e($siteTitle) . '</strong> WiAdmin 通知服务的测试邮件。</p>'
            . '<p style="margin:0 0 12px;color:#475569;">当您看到这封邮件时，说明 SMTP 服务器连接、加密方式与身份认证均已配置成功。</p>'
            . '<p style="margin:0;font-size:12px;color:#64748b;">发送时间：' . self::e(date('Y-m-d H:i:s')) . '</p>',
            '访问站点',
            $siteUrl
        );

        $res = self::sendSmtpMail($target, '[' . $siteTitle . '] SMTP 测试邮件', $html);
        Db::log('notify.test', 'email:' . $target, $res['ok'] ? '测试成功' : ('测试失败：' . $res['message']));
        return $res;
    }

    /**
     * 发送注册邮箱 6 位验证码
     */
    public static function sendMailCodeEmail(string $to, string $code): array
    {
        if (!self::isSmtpConfigured()) {
            return ['ok' => false, 'message' => '站点尚未配置 SMTP 发信服务。'];
        }
        $options = Options::alloc();
        $siteTitle = trim((string) $options->title) ?: 'WiBlog';
        $siteUrl = (string) $options->siteUrl;
        $body = '<p style="margin:0 0 12px;">您正在 <strong>' . self::e($siteTitle) . '</strong> 注册账号，本次邮箱验证码为：</p>'
            . '<div style="margin:14px 0;padding:14px 18px;background:#eef2ff;border:1px dashed #6366f1;border-radius:8px;text-align:center;font-size:28px;font-weight:700;letter-spacing:6px;color:#1e40af;font-family:ui-monospace,Menlo,monospace;">'
            . self::e($code) . '</div>'
            . '<p style="margin:0;font-size:13px;color:#64748b;">验证码 10 分钟内有效。如非本人操作请忽略本邮件。</p>';
        $html = self::wrapEmailLayout($siteTitle, '注册邮箱验证码', $body, '', $siteUrl);
        return self::sendSmtpMail($to, '[' . $siteTitle . '] 注册验证码：' . $code, $html);
    }

    /**
     * 用户登录/注册管理员邮件提醒（受 themeOptions.mail_admin_events 控制）
     *
     * @param string $event 'login' | 'register'
     */
    public static function onUserEvent(string $event, array $userInfo, string $ip = ''): void
    {
        try {
            if (!self::isSmtpConfigured()) {
                return;
            }
            $opts = Db::themeOptions();
            $events = isset($opts['mail_admin_events']) && is_array($opts['mail_admin_events']) ? $opts['mail_admin_events'] : [];
            if (!in_array($event, $events, true)) {
                return;
            }

            $adminEmail = trim((string) Db::setting('notify_admin_email', ''));
            if ($adminEmail === '') {
                $row = Db::db()->fetchRow(
                    Db::db()->select('mail')->from('table.users')
                        ->where('group = ?', 'administrator')
                        ->order('uid', \Typecho\Db::SORT_ASC)
                        ->limit(1)
                );
                if ($row) {
                    $adminEmail = trim((string) $row['mail']);
                }
            }
            if ($adminEmail === '') {
                $adminEmail = trim((string) Db::setting('smtp_user', ''));
            }
            if ($adminEmail === '' || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
                return;
            }

            $options = Options::alloc();
            $siteTitle = trim((string) $options->title) ?: 'WiBlog';
            $adminUrl = (string) $options->adminUrl;
            $uName = trim((string) ($userInfo['name'] ?? ''));
            $uScreen = trim((string) ($userInfo['screenName'] ?? $uName));
            $uMail = trim((string) ($userInfo['mail'] ?? ''));
            $isReg = ($event === 'register');
            $title = $isReg ? '新用户注册提醒' : '用户登录提醒';
            $subject = '[' . $siteTitle . '] ' . $title . '：' . ($uScreen !== '' ? $uScreen : $uName);

            $body = '<p style="margin:0 0 12px;">站点有新的' . ($isReg ? '用户注册' : '账号登录') . '事件：</p>'
                . '<table style="width:100%;border-collapse:collapse;font-size:13px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;">'
                . '<tr><td style="padding:8px 12px;color:#64748b;width:96px;">用户名</td><td style="padding:8px 12px;color:#0f172a;font-weight:600;">' . self::e($uName) . '</td></tr>'
                . ($uMail !== '' ? '<tr><td style="padding:8px 12px;color:#64748b;">邮箱</td><td style="padding:8px 12px;color:#0f172a;">' . self::e($uMail) . '</td></tr>' : '')
                . '<tr><td style="padding:8px 12px;color:#64748b;">IP 地址</td><td style="padding:8px 12px;color:#0f172a;">' . self::e($ip !== '' ? $ip : '未知') . '</td></tr>'
                . '<tr><td style="padding:8px 12px;color:#64748b;">时间</td><td style="padding:8px 12px;color:#0f172a;">' . self::e(date('Y-m-d H:i:s')) . '</td></tr>'
                . '</table>';

            $html = self::wrapEmailLayout($siteTitle, $title, $body, '查看用户管理', Common::url('extending.php?panel=WiAdmin%2Fpanels%2Fusers.php', $adminUrl));
            $res = self::sendSmtpMail($adminEmail, $subject, $html);
            if ($res['ok']) {
                Db::log('notify.user_' . $event, 'user:' . $uName, '管理员邮件提醒已发送 -> ' . $adminEmail, 0, 'system');
            }
        } catch (\Throwable $e) {
            error_log('[WiAdmin] NotifyService::onUserEvent: ' . $e->getMessage());
        }
    }

    /**
     * 发送 Webhook 通知（支持 wecom / feishu / bark / dingtalk / serverchan / generic）
     */
    public static function sendWebhook(string $title, string $body, string $url = ''): array
    {
        $webhookUrl = trim((string) Db::setting('webhook_url', ''));
        if ($webhookUrl === '' || !preg_match('#^https?://#i', $webhookUrl)) {
            return ['ok' => false, 'message' => '未配置有效的 Webhook URL。'];
        }

        $type = strtolower(trim((string) Db::setting('webhook_type', 'generic')));
        $secret = trim((string) Db::setting('webhook_secret', ''));
        $options = Options::alloc();
        $siteTitle = trim((string) $options->title) ?: 'WiBlog';

        $postUrl = $webhookUrl;
        $headers = ['Content-Type: application/json; charset=utf-8'];
        $payload = [];

        switch ($type) {
            case 'wecom':
                $md = "**{$title}**\n{$body}" . ($url !== '' ? "\n[点击查看]({$url})" : '');
                $payload = [
                    'msgtype'  => 'markdown',
                    'markdown' => ['content' => $md],
                ];
                break;

            case 'feishu':
                $content = $title . "\n" . $body . ($url !== '' ? "\n链接：" . $url : '');
                $payload = [
                    'msg_type' => 'text',
                    'content'  => ['text' => $content],
                ];
                if ($secret !== '') {
                    $ts = (string) time();
                    $stringToSign = $ts . "\n" . $secret;
                    $payload['timestamp'] = $ts;
                    $payload['sign'] = base64_encode(hash_hmac('sha256', '', $stringToSign, true));
                }
                break;

            case 'bark':
                $payload = [
                    'title' => $title,
                    'body'  => $body,
                    'group' => $siteTitle,
                ];
                if ($url !== '') {
                    $payload['url'] = $url;
                }
                break;

            case 'dingtalk':
                $text = $title . "\n" . $body . ($url !== '' ? "\n" . $url : '');
                $payload = [
                    'msgtype' => 'text',
                    'text'    => ['content' => $text],
                ];
                if ($secret !== '') {
                    $tsMs = (string) round(microtime(true) * 1000);
                    $sign = urlencode(base64_encode(hash_hmac('sha256', $tsMs . "\n" . $secret, $secret, true)));
                    $sep = strpos($postUrl, '?') === false ? '?' : '&';
                    $postUrl .= $sep . 'timestamp=' . $tsMs . '&sign=' . $sign;
                }
                break;

            case 'serverchan':
                $payload = [
                    'title' => $title,
                    'desp'  => $body . ($url !== '' ? "\n\n[查看详情]({$url})" : ''),
                ];
                break;

            default:
                $payload = [
                    'event' => 'comment.created',
                    'site'  => $siteTitle,
                    'title' => $title,
                    'body'  => $body,
                    'url'   => $url,
                    'time'  => date('c'),
                ];
                if ($secret !== '') {
                    $headers[] = 'X-WiAdmin-Secret: ' . $secret;
                }
                break;
        }

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            return ['ok' => false, 'message' => 'Webhook JSON 序列化失败。'];
        }

        $resp = self::httpPost($postUrl, $json, $headers, 6);
        if (!$resp['ok']) {
            return ['ok' => false, 'message' => $resp['error']];
        }

        $code = (int) $resp['status'];
        if ($code < 200 || $code >= 300) {
            return ['ok' => false, 'message' => 'Webhook 返回 HTTP ' . $code . '。'];
        }

        return ['ok' => true, 'message' => 'Webhook 推送成功（HTTP ' . $code . '）。'];
    }

    /**
     * 内置零依赖轻量 PHP SMTP Socket 客户端（支持 ssl / tls STARTTLS / none、AUTH LOGIN，超时 6 秒）
     */
    public static function sendSmtpMail(string $to, string $subject, string $htmlBody): array
    {
        $host = trim((string) Db::setting('smtp_host', ''));
        $port = (int) Db::setting('smtp_port', '465');
        $secure = strtolower(trim((string) Db::setting('smtp_secure', 'ssl')));
        $user = trim((string) Db::setting('smtp_user', ''));
        $pass = (string) Db::setting('smtp_pass', '');
        $fromEmail = trim((string) Db::setting('smtp_from_email', ''));
        $fromName = trim((string) Db::setting('smtp_from_name', ''));

        if ($host === '' || $port <= 0 || $port > 65535) {
            return ['ok' => false, 'message' => '请先完整配置 SMTP 服务器地址与端口。'];
        }
        if ($fromEmail === '') {
            $fromEmail = $user;
        }
        if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => '发件人邮箱格式无效。'];
        }
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => '收件人邮箱格式无效。'];
        }
        if ($fromName === '') {
            $fromName = trim((string) Options::alloc()->title) ?: 'WiBlog';
        }

        $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $ctx = stream_context_create([
            'ssl' => [
                'verify_peer'       => false,
                'verify_peer_name'  => false,
                'allow_self_signed' => true,
            ],
        ]);

        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client($remote, $errno, $errstr, 6, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            return ['ok' => false, 'message' => '无法连接 SMTP 服务器：' . ($errstr !== '' ? $errstr : ('错误码 ' . $errno))];
        }
        stream_set_timeout($fp, 6);

        try {
            $greeting = self::smtpRead($fp);
            if ($greeting['code'] !== 220) {
                throw new \RuntimeException('SMTP 握手失败：' . $greeting['line']);
            }

            $ehloHost = preg_replace('/[^a-zA-Z0-9\.\-]/', '', (string) ($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
            self::smtpExpect($fp, 'EHLO ' . $ehloHost, [250]);

            if ($secure === 'tls') {
                self::smtpExpect($fp, 'STARTTLS', [220]);
                $crypto = @stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                if ($crypto !== true) {
                    throw new \RuntimeException('STARTTLS 加密握手失败。');
                }
                self::smtpExpect($fp, 'EHLO ' . $ehloHost, [250]);
            }

            if ($user !== '') {
                self::smtpExpect($fp, 'AUTH LOGIN', [334]);
                self::smtpExpect($fp, base64_encode($user), [334]);
                self::smtpExpect($fp, base64_encode($pass), [235]);
            }

            self::smtpExpect($fp, 'MAIL FROM:<' . $fromEmail . '>', [250]);
            self::smtpExpect($fp, 'RCPT TO:<' . $to . '>', [250, 251]);
            self::smtpExpect($fp, 'DATA', [354]);

            $cleanFromName = str_replace(["\r", "\n"], '', $fromName);
            $cleanSubject = str_replace(["\r", "\n"], '', $subject);
            $encodedFrom = '=?UTF-8?B?' . base64_encode($cleanFromName) . '?=';
            $encodedSubject = '=?UTF-8?B?' . base64_encode($cleanSubject) . '?=';
            $msgId = '<wi-' . bin2hex(random_bytes(8)) . '@' . $ehloHost . '>';

            $headers = [
                'Date: ' . date('r'),
                'Message-ID: ' . $msgId,
                'From: ' . $encodedFrom . ' <' . $fromEmail . '>',
                'To: <' . $to . '>',
                'Subject: ' . $encodedSubject,
                'MIME-Version: 1.0',
                'Content-Type: text/html; charset=UTF-8',
                'Content-Transfer-Encoding: base64',
            ];

            $dataPayload = implode("\r\n", $headers)
                . "\r\n\r\n"
                . chunk_split(base64_encode($htmlBody), 76, "\r\n")
                . "\r\n.\r\n";

            if (@fwrite($fp, $dataPayload) === false) {
                throw new \RuntimeException('写入邮件正文失败。');
            }
            $dataResp = self::smtpRead($fp);
            if ($dataResp['code'] !== 250) {
                throw new \RuntimeException('邮件发送被拒：' . $dataResp['line']);
            }

            @fwrite($fp, "QUIT\r\n");
            @fclose($fp);
            return ['ok' => true, 'message' => '邮件已成功发送至 ' . $to . '。'];
        } catch (\Throwable $e) {
            @fclose($fp);
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    private static function isSmtpConfigured(): bool
    {
        return trim((string) Db::setting('smtp_host', '')) !== ''
            && (int) Db::setting('smtp_port', '465') > 0;
    }

    private static function smtpExpect($fp, string $command, array $expectedCodes): array
    {
        if (@fwrite($fp, $command . "\r\n") === false) {
            throw new \RuntimeException('SMTP 命令发送失败。');
        }
        $resp = self::smtpRead($fp);
        if (!in_array($resp['code'], $expectedCodes, true)) {
            throw new \RuntimeException('SMTP 响应异常（' . $resp['code'] . '）：' . $resp['line']);
        }
        return $resp;
    }

    private static function smtpRead($fp): array
    {
        $lastLine = '';
        $code = 0;
        while (($line = @fgets($fp, 1024)) !== false) {
            $lastLine = trim($line);
            if (preg_match('/^(\d{3})([\s\-])/', $line, $m)) {
                $code = (int) $m[1];
                if ($m[2] === ' ') {
                    break;
                }
            } else {
                break;
            }
        }
        return ['code' => $code, 'line' => $lastLine];
    }

    private static function httpPost(string $url, string $body, array $headers, int $timeout = 6): array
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
                CURLOPT_CONNECTTIMEOUT => min(4, $timeout),
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $res = curl_exec($ch);
            $err = curl_error($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($res === false) {
                return ['ok' => false, 'status' => 0, 'body' => '', 'error' => $err !== '' ? $err : '网络请求失败'];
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

    private static function renderAdminEmailHtml(
        string $siteTitle,
        string $postTitle,
        string $author,
        string $mail,
        string $text,
        string $statusLabel,
        string $permalink,
        string $adminManageUrl
    ): string {
        $content = '<p style="margin:0 0 12px;">您的文章 <strong>《' . self::e($postTitle) . '》</strong> 收到一条新评论：</p>'
            . '<div style="padding:12px 14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;margin:0 0 14px;">'
            . '<div style="font-size:12px;color:#64748b;margin-bottom:6px;">评论者：<strong>' . self::e($author) . '</strong>'
            . ($mail !== '' ? '（' . self::e($mail) . '）' : '')
            . ' · 状态：' . self::e($statusLabel) . '</div>'
            . '<div style="font-size:14px;color:#0f172a;line-height:1.7;white-space:pre-wrap;">' . nl2br(self::e($text)) . '</div>'
            . '</div>'
            . '<p style="margin:0;font-size:12px;color:#64748b;">后台管理：<a href="' . self::e($adminManageUrl) . '" style="color:#4f46e5;">前往审核与管理评论</a></p>';

        return self::wrapEmailLayout($siteTitle, '收到新评论提醒', $content, '查看该评论', $permalink);
    }

    private static function renderReplyEmailHtml(
        string $siteTitle,
        string $postTitle,
        string $parentAuthor,
        string $parentText,
        string $replyAuthor,
        string $replyText,
        string $permalink
    ): string {
        $content = '<p style="margin:0 0 12px;">您好，<strong>' . self::e($parentAuthor) . '</strong>：</p>'
            . '<p style="margin:0 0 12px;">您在 <strong>' . self::e($siteTitle) . '</strong> 文章 <strong>《' . self::e($postTitle) . '》</strong> 中的评论收到了 <strong>' . self::e($replyAuthor) . '</strong> 的回复：</p>'
            . '<div style="padding:10px 14px;background:#f8fafc;border-left:3px solid #cbd5e1;border-radius:4px;margin:0 0 12px;font-size:13px;color:#64748b;">'
            . '<div style="margin-bottom:4px;font-size:12px;">您的原评论：</div>'
            . nl2br(self::e(mb_substr($parentText, 0, 260, 'UTF-8')))
            . '</div>'
            . '<div style="padding:12px 14px;background:#eef2ff;border:1px solid #c7d2fe;border-radius:6px;margin:0 0 14px;font-size:14px;color:#1e293b;line-height:1.7;">'
            . '<div style="font-size:12px;color:#4f46e5;font-weight:600;margin-bottom:4px;">' . self::e($replyAuthor) . ' 回复：</div>'
            . nl2br(self::e($replyText))
            . '</div>';

        return self::wrapEmailLayout($siteTitle, '您收到一条新回复', $content, '查看完整对话', $permalink);
    }

    private static function wrapEmailLayout(
        string $siteTitle,
        string $heading,
        string $bodyHtml,
        string $ctaText,
        string $ctaUrl
    ): string {
        $useTemplate = true;
        $footerNote = '此邮件由系统自动发送，请勿直接回复。';
        try {
            $opts = Db::themeOptions();
            if (array_key_exists('mail_use_template', $opts)) {
                $useTemplate = !empty($opts['mail_use_template']);
            }
            $customNote = trim((string) ($opts['mail_footer_note'] ?? ''));
            if ($customNote !== '') {
                $footerNote = $customNote;
            }
        } catch (\Throwable $e) {
        }

        if (!$useTemplate) {
            return '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"></head>'
                . '<body style="font-family:sans-serif;font-size:14px;line-height:1.6;color:#111;">'
                . '<h3 style="margin:0 0 12px;">' . self::e($heading) . '</h3>'
                . $bodyHtml
                . ($ctaText !== '' && $ctaUrl !== '' ? '<p><a href="' . self::e($ctaUrl) . '">' . self::e($ctaText) . '</a></p>' : '')
                . '<p style="font-size:12px;color:#666;">' . self::e($footerNote) . '</p>'
                . '</body></html>';
        }

        return '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"></head>'
            . '<body style="margin:0;padding:24px 16px;background:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,\'PingFang SC\',sans-serif;color:#0f172a;font-size:14px;line-height:1.6;">'
            . '<div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:8px;overflow:hidden;">'
            . '<div style="padding:16px 22px;border-bottom:1px solid #e2e8f0;background:#f8fafc;">'
            . '<div style="font-size:12px;color:#64748b;">' . self::e($siteTitle) . '</div>'
            . '<div style="font-size:16px;font-weight:600;color:#0f172a;margin-top:2px;">' . self::e($heading) . '</div>'
            . '</div>'
            . '<div style="padding:20px 22px;">' . $bodyHtml
            . ($ctaText !== '' && $ctaUrl !== '' ? '<div style="margin-top:18px;"><a href="' . self::e($ctaUrl) . '" style="display:inline-block;padding:9px 18px;background:#2163e8;color:#ffffff;text-decoration:none;border-radius:6px;font-size:13px;font-weight:500;">' . self::e($ctaText) . '</a></div>' : '')
            . '</div>'
            . '<div style="padding:12px 22px;background:#f8fafc;border-top:1px solid #e2e8f0;font-size:12px;color:#94a3b8;">' . self::e($footerNote) . '</div>'
            . '</div></body></html>';
    }

    private static function e(string $str): string
    {
        return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
    }
}

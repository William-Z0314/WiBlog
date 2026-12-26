<?php

namespace TypechoPlugin\WiAdmin\Services;

use Typecho\Db as TypechoDb;
use TypechoPlugin\WiAdmin\Db;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

require_once __DIR__ . '/NotifyService.php';
require_once __DIR__ . '/ThemeOptionsService.php';

/**
 * 邮件中心增强服务（WiBlog 扩展：单发 / 群发 / 按用户组发送 + 发送日志）
 *
 * 底层复用 NotifyService::sendSmtpMail()，单批上限 50 封防请求超时。
 * 严格兼容 PHP 7.4。
 */
class MailCenterService
{
    public const MAX_BATCH = 50;

    /**
     * 发送邮件并写入 wi_mail_logs
     *
     * @return array{ok:bool,sent:int,failed:int,total:int,message:string}
     */
    public static function sendBulk(
        string $mode,
        string $recipient,
        string $group,
        string $subject,
        string $bodyHtml,
        int $senderId
    ): array {
        $allowedModes = ['single', 'bulk_all', 'bulk_active', 'bulk_group'];
        if (!in_array($mode, $allowedModes, true)) {
            return ['ok' => false, 'sent' => 0, 'failed' => 0, 'total' => 0, 'message' => '无效的发送模式。'];
        }

        $subject = mb_substr(trim($subject), 0, 200, 'UTF-8');
        $bodyHtml = ThemeOptionsService::sanitizeBasicHtml($bodyHtml, 30000);
        if ($subject === '' || $bodyHtml === '') {
            return ['ok' => false, 'sent' => 0, 'failed' => 0, 'total' => 0, 'message' => '请填写邮件主题与正文内容。'];
        }

        $recipients = self::resolveRecipients($mode, $recipient, $group);
        if (empty($recipients)) {
            return ['ok' => false, 'sent' => 0, 'failed' => 0, 'total' => 0, 'message' => '未找到符合条件的有效收件人邮箱。'];
        }

        $finalHtml = self::wrapEmailBody($subject, $bodyHtml);
        $sent = 0;
        $failed = 0;
        $lastErr = '';

        foreach ($recipients as $email) {
            $res = NotifyService::sendSmtpMail($email, $subject, $finalHtml);
            $ok = !empty($res['ok']);
            $err = $ok ? '' : mb_substr((string) ($res['message'] ?? '发送失败'), 0, 250, 'UTF-8');
            if ($ok) {
                $sent++;
            } else {
                $failed++;
                $lastErr = $err;
            }
            self::logMail($mode, $email, $subject, $ok ? 'sent' : 'failed', $err, $senderId);
        }

        $total = count($recipients);
        $msg = '发送完成：共 ' . $total . ' 封，成功 ' . $sent . ' 封，失败 ' . $failed . ' 封。';
        if ($failed > 0 && $lastErr !== '') {
            $msg .= '（最近错误：' . $lastErr . '）';
        }
        Db::log('mail.bulk', $mode, $msg, $senderId);

        return [
            'ok'      => $sent > 0,
            'sent'    => $sent,
            'failed'  => $failed,
            'total'   => $total,
            'message' => $msg,
        ];
    }

    /**
     * 解析本次目标收件人邮箱列表（上限 MAX_BATCH）
     */
    private static function resolveRecipients(string $mode, string $recipient, string $group): array
    {
        $emails = [];
        $db = Db::db();

        if ($mode === 'single') {
            $parts = preg_split('/[\r\n,;，；]+/', $recipient) ?: [];
            foreach ($parts as $p) {
                $mail = trim($p);
                if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL) && !in_array($mail, $emails, true)) {
                    $emails[] = $mail;
                    if (count($emails) >= self::MAX_BATCH) {
                        break;
                    }
                }
            }
            return $emails;
        }

        if ($mode === 'bulk_all') {
            $rows = $db->fetchAll(
                $db->select('mail')->from('table.users')
                    ->where("mail IS NOT NULL AND mail != ''")
                    ->order('uid', TypechoDb::SORT_ASC)
                    ->limit(self::MAX_BATCH)
            ) ?: [];
            foreach ($rows as $r) {
                $m = trim((string) ($r['mail'] ?? ''));
                if ($m !== '' && filter_var($m, FILTER_VALIDATE_EMAIL) && !in_array($m, $emails, true)) {
                    $emails[] = $m;
                }
            }
            return $emails;
        }

        if ($mode === 'bulk_active') {
            $cutoff = time() - 30 * 86400;
            $rows = $db->fetchAll(
                $db->select('mail')->from('table.users')
                    ->where("mail IS NOT NULL AND mail != ''")
                    ->where('logged >= ? OR activated >= ?', $cutoff, $cutoff)
                    ->order('logged', TypechoDb::SORT_DESC)
                    ->limit(self::MAX_BATCH)
            ) ?: [];
            foreach ($rows as $r) {
                $m = trim((string) ($r['mail'] ?? ''));
                if ($m !== '' && filter_var($m, FILTER_VALIDATE_EMAIL) && !in_array($m, $emails, true)) {
                    $emails[] = $m;
                }
            }
            return $emails;
        }

        if ($mode === 'bulk_group') {
            $group = trim($group);
            if (in_array($group, ['vip', 'boosvip'], true)) {
                $shopTable = $db->getPrefix() . 'wi_shop_users';
                try {
                    $today = date('Y-m-d');
                    if ($group === 'boosvip') {
                        $sql = "SELECT u.mail FROM `{$db->getPrefix()}users` u "
                            . "INNER JOIN `{$shopTable}` s ON u.uid = s.uid "
                            . "WHERE s.vip_type = 'vip' AND s.vip_end_time = '9999-09-09' AND u.mail != '' "
                            . "LIMIT " . self::MAX_BATCH;
                    } else {
                        $sql = "SELECT u.mail FROM `{$db->getPrefix()}users` u "
                            . "INNER JOIN `{$shopTable}` s ON u.uid = s.uid "
                            . "WHERE s.vip_type = 'vip' AND s.vip_end_time >= '{$today}' AND u.mail != '' "
                            . "LIMIT " . self::MAX_BATCH;
                    }
                    $rows = $db->fetchAll($db->query($sql)) ?: [];
                    foreach ($rows as $r) {
                        $m = trim((string) ($r['mail'] ?? ''));
                        if ($m !== '' && filter_var($m, FILTER_VALIDATE_EMAIL) && !in_array($m, $emails, true)) {
                            $emails[] = $m;
                        }
                    }
                } catch (\Throwable $e) {
                    return [];
                }
                return $emails;
            }

            if (in_array($group, ['administrator', 'editor', 'contributor', 'subscriber'], true)) {
                $rows = $db->fetchAll(
                    $db->select('mail')->from('table.users')
                        ->where('`group` = ?', $group)
                        ->where("mail IS NOT NULL AND mail != ''")
                        ->order('uid', TypechoDb::SORT_ASC)
                        ->limit(self::MAX_BATCH)
                ) ?: [];
                foreach ($rows as $r) {
                    $m = trim((string) ($r['mail'] ?? ''));
                    if ($m !== '' && filter_var($m, FILTER_VALIDATE_EMAIL) && !in_array($m, $emails, true)) {
                        $emails[] = $m;
                    }
                }
            }
        }

        return $emails;
    }

    private static function wrapEmailBody(string $subject, string $bodyHtml): string
    {
        $tOpts = ThemeOptionsService::getAll();
        if (empty($tOpts['mail_use_template'])) {
            return $bodyHtml;
        }
        $siteTitle = htmlspecialchars((string) Options::alloc()->title, ENT_QUOTES, 'UTF-8');
        $siteUrl = htmlspecialchars((string) Options::alloc()->siteUrl, ENT_QUOTES, 'UTF-8');
        $escSubject = htmlspecialchars($subject, ENT_QUOTES, 'UTF-8');
        $footerNote = htmlspecialchars((string) ($tOpts['mail_footer_note'] ?? '此邮件为系统通知邮件，切勿直接回复'), ENT_QUOTES, 'UTF-8');

        return '<div style="max-width:600px;margin:0 auto;padding:24px;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,PingFang SC,Microsoft YaHei,sans-serif;background:#f8fafc;color:#0f172a;">'
            . '<div style="background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;padding:24px;">'
            . '<div style="font-size:13px;color:#64748b;margin-bottom:8px;"><a href="' . $siteUrl . '" style="color:#2563eb;text-decoration:none;font-weight:600;">' . $siteTitle . '</a></div>'
            . '<h2 style="margin:0 0 16px;font-size:18px;line-height:1.4;color:#0f172a;">' . $escSubject . '</h2>'
            . '<div style="font-size:14px;line-height:1.75;color:#334155;">' . $bodyHtml . '</div>'
            . '<hr style="border:0;border-top:1px solid #e2e8f0;margin:20px 0 12px;">'
            . '<p style="margin:0;font-size:12px;color:#94a3b8;">' . $footerNote . '</p>'
            . '</div></div>';
    }

    private static function logMail(
        string $mailType,
        string $recipient,
        string $subject,
        string $status,
        string $errorMsg,
        int $senderId
    ): void {
        try {
            $db = Db::db();
            $db->query(
                $db->insert(Db::table('mail_logs'))->rows([
                    'mail_type' => substr($mailType, 0, 24),
                    'recipient' => substr($recipient, 0, 190),
                    'subject'   => mb_substr($subject, 0, 255, 'UTF-8'),
                    'status'    => $status === 'sent' ? 'sent' : 'failed',
                    'error_msg' => mb_substr($errorMsg, 0, 255, 'UTF-8'),
                    'sender_id' => max(0, $senderId),
                    'send_time' => time(),
                ])
            );
        } catch (\Throwable $e) {
            error_log('[WiAdmin] MailCenterService::logMail failed: ' . $e->getMessage());
        }
    }

    /**
     * 邮件发送日志分页列表
     */
    public static function listLogs(int $page = 1, int $pageSize = 30, string $type = '', string $status = ''): array
    {
        $db = Db::db();
        $table = Db::table('mail_logs');
        $page = max(1, $page);
        $pageSize = max(10, min(100, $pageSize));
        $offset = ($page - 1) * $pageSize;

        $countSql = $db->select('COUNT(id) AS num')->from($table);
        $listSql = $db->select()->from($table);

        if (in_array($type, ['single', 'bulk_all', 'bulk_active', 'bulk_group'], true)) {
            $countSql->where('mail_type = ?', $type);
            $listSql->where('mail_type = ?', $type);
        }
        if (in_array($status, ['sent', 'failed'], true)) {
            $countSql->where('status = ?', $status);
            $listSql->where('status = ?', $status);
        }

        $total = (int) ($db->fetchObject($countSql)->num ?? 0);
        $items = $db->fetchAll(
            $listSql->order('id', TypechoDb::SORT_DESC)->offset($offset)->limit($pageSize)
        ) ?: [];

        return [
            'items' => $items,
            'total' => $total,
            'page'  => $page,
            'pages' => max(1, (int) ceil($total / $pageSize)),
        ];
    }

    /**
     * 统计各用户组人数供后台发信面板参考
     */
    public static function audienceCounts(): array
    {
        $db = Db::db();
        $cutoff = time() - 30 * 86400;
        $out = [
            'all'           => 0,
            'active_30d'    => 0,
            'administrator' => 0,
            'editor'        => 0,
            'contributor'   => 0,
            'subscriber'    => 0,
            'vip'           => 0,
            'boosvip'       => 0,
        ];

        $out['all'] = (int) ($db->fetchObject(
            $db->select('COUNT(uid) AS num')->from('table.users')->where("mail IS NOT NULL AND mail != ''")
        )->num ?? 0);
        $out['active_30d'] = (int) ($db->fetchObject(
            $db->select('COUNT(uid) AS num')->from('table.users')
                ->where("mail IS NOT NULL AND mail != ''")
                ->where('logged >= ? OR activated >= ?', $cutoff, $cutoff)
        )->num ?? 0);

        $rows = $db->fetchAll(
            $db->select('`group` AS grp, COUNT(uid) AS num')->from('table.users')
                ->where("mail IS NOT NULL AND mail != ''")
                ->group('`group`')
        ) ?: [];
        foreach ($rows as $r) {
            $g = (string) ($r['grp'] ?? '');
            if (array_key_exists($g, $out)) {
                $out[$g] = (int) $r['num'];
            }
        }

        try {
            $shopTable = $db->getPrefix() . 'wi_shop_users';
            $today = date('Y-m-d');
            $vRow = $db->fetchRow($db->query(
                "SELECT COUNT(u.uid) AS num FROM `{$db->getPrefix()}users` u "
                . "INNER JOIN `{$shopTable}` s ON u.uid = s.uid "
                . "WHERE s.vip_type = 'vip' AND s.vip_end_time >= '{$today}' AND u.mail != ''"
            ));
            $out['vip'] = (int) ($vRow['num'] ?? 0);
            $bRow = $db->fetchRow($db->query(
                "SELECT COUNT(u.uid) AS num FROM `{$db->getPrefix()}users` u "
                . "INNER JOIN `{$shopTable}` s ON u.uid = s.uid "
                . "WHERE s.vip_type = 'vip' AND s.vip_end_time = '9999-09-09' AND u.mail != ''"
            ));
            $out['boosvip'] = (int) ($bRow['num'] ?? 0);
        } catch (\Throwable $e) {
            // WiShop 未安装时静默保持 0
        }

        return $out;
    }
}

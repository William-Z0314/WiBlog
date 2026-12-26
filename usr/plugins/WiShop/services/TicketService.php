<?php

namespace TypechoPlugin\WiShop\Services;

use Typecho\Db as TypechoDb;
use TypechoPlugin\WiShop\Db;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 售后工单管理服务
 *
 * 状态机：0 待回复 -> 1 处理中 -> 2 已回复（管理员回复自动流转） -> 3 已关闭（用户查看回复自动结单） / -1 失效。
 * 附件校验 <=1MB 图片并存至 usr/uploads/wishop-tickets/，删工单联动删文件。
 * 严格兼容 PHP 7.4。
 */
class TicketService
{
    public const STATUS_INVALID = -1;
    public const STATUS_OPEN = 0;
    public const STATUS_PROCESSING = 1;
    public const STATUS_REPLIED = 2;
    public const STATUS_CLOSED = 3;

    public const TYPE_RESOURCE = 1;
    public const TYPE_VIP = 2;
    public const TYPE_BUG = 3;
    public const TYPE_OTHER = 4;

    public static function statusLabel(int $status): string
    {
        $map = [
            self::STATUS_INVALID    => '已失效',
            self::STATUS_OPEN       => '待回复',
            self::STATUS_PROCESSING => '处理中',
            self::STATUS_REPLIED    => '已回复',
            self::STATUS_CLOSED     => '已关闭',
        ];
        return $map[$status] ?? '其他';
    }

    public static function typeLabel(int $type): string
    {
        $map = [
            self::TYPE_RESOURCE => '资源问题',
            self::TYPE_VIP      => '会员问题',
            self::TYPE_BUG      => '网站BUG',
            self::TYPE_OTHER    => '其他问题',
        ];
        return $map[$type] ?? '其他问题';
    }

    public static function get(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $db = Db::db();
        $tTbl = Db::table('tickets');
        $uTbl = $db->getPrefix() . 'users';
        $row = $db->fetchRow(
            "SELECT `t`.*, `u1`.`name` AS creator_name, `u1`.`screenName` AS creator_screen, "
            . "`u2`.`name` AS assignee_name, `u2`.`screenName` AS assignee_screen "
            . "FROM `{$tTbl}` AS `t` "
            . "LEFT JOIN `{$uTbl}` AS `u1` ON `t`.`creator_id` = `u1`.`uid` "
            . "LEFT JOIN `{$uTbl}` AS `u2` ON `t`.`assignee_id` = `u2`.`uid` "
            . "WHERE `t`.`id` = {$id} LIMIT 1"
        );
        return is_array($row) ? $row : null;
    }

    public static function create(int $uid, int $type, string $title, string $content, ?array $uploadedFile = null): array
    {
        if ($uid <= 0) {
            return ['ok' => false, 'id' => 0, 'msg' => '请先登录后提交工单'];
        }
        if (!Db::setting('shop_tickets_enabled', true)) {
            return ['ok' => false, 'id' => 0, 'msg' => '工单功能暂未开启'];
        }
        $type = in_array($type, [1, 2, 3, 4], true) ? $type : 4;
        $title = trim(strip_tags($title));
        $content = trim(strip_tags($content, '<p><br><b><strong><i><em><ul><ol><li><code><pre>'));

        if ($title === '' || mb_strlen($title, 'UTF-8') > 200) {
            return ['ok' => false, 'id' => 0, 'msg' => '请输入 1~200 字的工单标题'];
        }
        if ($content === '') {
            return ['ok' => false, 'id' => 0, 'msg' => '请输入工单问题描述'];
        }

        $fileUrl = '';
        if (is_array($uploadedFile) && !empty($uploadedFile['tmp_name']) && (int) ($uploadedFile['error'] ?? 0) === UPLOAD_ERR_OK) {
            $upload = self::saveImageAttachment($uploadedFile);
            if (!$upload['ok']) {
                return ['ok' => false, 'id' => 0, 'msg' => $upload['msg']];
            }
            $fileUrl = $upload['url'];
        }

        $now = Db::now();
        $id = (int) Db::db()->query(
            Db::db()->insert(Db::table('tickets'))->rows([
                'type'          => $type,
                'title'         => $title,
                'content'       => $content,
                'reply_content' => '',
                'file'          => $fileUrl,
                'reply_file'    => '',
                'creator_id'    => $uid,
                'assignee_id'   => 0,
                'status'        => self::STATUS_OPEN,
                'create_time'   => $now,
                'updated_time'  => $now,
                'reply_time'    => 0,
            ])
        );
        if ($id <= 0) {
            return ['ok' => false, 'id' => 0, 'msg' => '工单提交失败，请重试'];
        }
        return ['ok' => true, 'id' => $id, 'msg' => '工单提交成功，客服会尽快回复处理'];
    }

    /**
     * 本人查看工单详情：若状态为 2（已回复），自动流转为 3（已关闭）作为已读回执
     */
    public static function viewByUser(int $id, int $uid): ?array
    {
        $ticket = self::get($id);
        if (!is_array($ticket) || (int) $ticket['creator_id'] !== $uid) {
            return null;
        }
        if ((int) $ticket['status'] === self::STATUS_REPLIED) {
            $now = Db::now();
            Db::db()->query(
                Db::db()->update(Db::table('tickets'))
                    ->rows(['status' => self::STATUS_CLOSED, 'updated_time' => $now])
                    ->where('id = ?', $id)
            );
            $ticket['status'] = self::STATUS_CLOSED;
            $ticket['updated_time'] = $now;
        }
        return $ticket;
    }

    public static function replyByAdmin(int $id, int $adminUid, string $replyContent, int $status): array
    {
        $ticket = self::get($id);
        if (!is_array($ticket)) {
            return ['ok' => false, 'msg' => '工单不存在'];
        }
        $replyClean = trim(strip_tags($replyContent, '<p><br><b><strong><i><em><ul><ol><li><code><pre><a>'));
        if (!in_array($status, [-1, 0, 1, 2, 3], true)) {
            $status = (int) $ticket['status'];
        }
        if ((int) $ticket['status'] < self::STATUS_REPLIED && $replyClean !== '') {
            $status = self::STATUS_REPLIED;
        }

        $now = Db::now();
        Db::db()->query(
            Db::db()->update(Db::table('tickets'))
                ->rows([
                    'reply_content' => $replyClean,
                    'assignee_id'   => max(0, $adminUid),
                    'status'        => $status,
                    'reply_time'    => $replyClean !== '' ? $now : (int) $ticket['reply_time'],
                    'updated_time'  => $now,
                ])
                ->where('id = ?', $id)
        );
        return ['ok' => true, 'msg' => '工单回复与状态已更新'];
    }

    /**
     * 删除工单并同步清理物理附件文件
     */
    public static function delete(int $id, ?int $onlyOwnerUid = null): bool
    {
        $ticket = self::get($id);
        if (!is_array($ticket)) {
            return false;
        }
        if ($onlyOwnerUid !== null && (int) $ticket['creator_id'] !== $onlyOwnerUid) {
            return false;
        }

        foreach (['file', 'reply_file'] as $col) {
            $url = trim((string) ($ticket[$col] ?? ''));
            if ($url !== '') {
                self::unlinkAttachmentByUrl($url);
            }
        }

        $affected = (int) Db::db()->query(
            Db::db()->delete(Db::table('tickets'))->where('id = ?', $id)
        );
        return $affected > 0;
    }

    public static function listUser(int $uid, int $limit = 20): array
    {
        if ($uid <= 0) {
            return ['items' => [], 'counts' => [0 => 0, 1 => 0, 2 => 0, 3 => 0]];
        }
        $limit = max(1, min(100, $limit));
        $db = Db::db();
        $tbl = Db::table('tickets');

        $items = $db->fetchAll(
            "SELECT * FROM `{$tbl}` WHERE `creator_id` = {$uid} ORDER BY `create_time` DESC, `updated_time` DESC LIMIT {$limit}"
        ) ?: [];

        $countRows = $db->fetchAll(
            "SELECT `status`, COUNT(`id`) AS cnt FROM `{$tbl}` WHERE `creator_id` = {$uid} GROUP BY `status`"
        ) ?: [];
        $counts = [0 => 0, 1 => 0, 2 => 0, 3 => 0];
        foreach ($countRows as $r) {
            $st = (int) $r['status'];
            if (array_key_exists($st, $counts)) {
                $counts[$st] = (int) $r['cnt'];
            }
        }

        return ['items' => $items, 'counts' => $counts];
    }

    public static function listAdmin(array $filters, int $page = 1, int $pageSize = 20): array
    {
        $page = max(1, $page);
        $pageSize = max(1, min(100, $pageSize));
        $db = Db::db();
        $tTbl = Db::table('tickets');
        $uTbl = $db->getPrefix() . 'users';

        $where = ['1=1'];
        $search = trim((string) ($filters['s'] ?? ''));
        if ($search !== '') {
            $uid = AffiliateService::resolveUserIdFromSearch($search);
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
            if ($uid > 0) {
                $where[] = "(`t`.`creator_id` = {$uid} OR `t`.`title` LIKE " . Db::quote($like) . ")";
            } else {
                $where[] = '`t`.`title` LIKE ' . Db::quote($like);
            }
        }
        if (isset($filters['status']) && $filters['status'] !== '' && $filters['status'] !== 'all') {
            $where[] = '`t`.`status` = ' . (int) $filters['status'];
        }
        if (isset($filters['type']) && $filters['type'] !== '' && $filters['type'] !== 'all') {
            $where[] = '`t`.`type` = ' . (int) $filters['type'];
        }

        $sortMap = [
            'id'           => '`t`.`id`',
            'type'         => '`t`.`type`',
            'creator_id'   => '`t`.`creator_id`',
            'create_time'  => '`t`.`create_time`',
            'updated_time' => '`t`.`updated_time`',
            'reply_time'   => '`t`.`reply_time`',
            'status'       => '`t`.`status`',
        ];
        $orderCol = $sortMap[(string) ($filters['orderby'] ?? 'id')] ?? '`t`.`id`';
        $orderDir = strtolower((string) ($filters['order'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';

        $whereSql = implode(' AND ', $where);
        $totalRow = $db->fetchRow("SELECT COUNT(`t`.`id`) AS cnt FROM `{$tTbl}` AS `t` WHERE {$whereSql}");
        $total = (int) ($totalRow['cnt'] ?? 0);
        $offset = ($page - 1) * $pageSize;

        $sql = "SELECT `t`.*, `u`.`name` AS creator_name, `u`.`screenName` AS creator_screen "
             . "FROM `{$tTbl}` AS `t` "
             . "LEFT JOIN `{$uTbl}` AS `u` ON `t`.`creator_id` = `u`.`uid` "
             . "WHERE {$whereSql} ORDER BY {$orderCol} {$orderDir} LIMIT {$offset}, {$pageSize}";
        $items = $db->fetchAll($sql) ?: [];

        return [
            'items' => $items,
            'total' => $total,
            'page'  => $page,
            'pages' => (int) ceil($total / $pageSize),
        ];
    }

    private static function saveImageAttachment(array $file): array
    {
        if ((int) ($file['size'] ?? 0) > 1048576) {
            return ['ok' => false, 'url' => '', 'msg' => '附件图片大小不能超过 1MB'];
        }
        $imgInfo = @getimagesize((string) $file['tmp_name']);
        if (!is_array($imgInfo)) {
            return ['ok' => false, 'url' => '', 'msg' => '仅支持上传有效图片附件'];
        }
        $mimeToExt = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/gif'  => 'gif',
            'image/webp' => 'webp',
        ];
        $mime = strtolower((string) ($imgInfo['mime'] ?? ''));
        if (!isset($mimeToExt[$mime])) {
            return ['ok' => false, 'url' => '', 'msg' => '仅支持 jpg/png/gif/webp 格式图片'];
        }

        $dir = __TYPECHO_ROOT_DIR__ . '/usr/uploads/wishop-tickets';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $name = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $mimeToExt[$mime];
        $target = $dir . '/' . $name;
        if (!@move_uploaded_file((string) $file['tmp_name'], $target)) {
            return ['ok' => false, 'url' => '', 'msg' => '附件保存失败'];
        }
        $siteUrl = rtrim((string) Options::alloc()->siteUrl, '/');
        return ['ok' => true, 'url' => $siteUrl . '/usr/uploads/wishop-tickets/' . $name, 'msg' => 'ok'];
    }

    private static function unlinkAttachmentByUrl(string $url): void
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $base = basename($path);
        if ($base === '' || strpos($path, '/usr/uploads/wishop-tickets/') === false) {
            return;
        }
        $root = realpath(__TYPECHO_ROOT_DIR__ . '/usr/uploads/wishop-tickets');
        $candidate = realpath(__TYPECHO_ROOT_DIR__ . '/usr/uploads/wishop-tickets/' . $base);
        if ($root !== false && $candidate !== false && strpos($candidate, $root . DIRECTORY_SEPARATOR) === 0 && is_file($candidate)) {
            @unlink($candidate);
        }
    }
}

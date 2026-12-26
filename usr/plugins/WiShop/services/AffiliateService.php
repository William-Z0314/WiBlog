<?php

namespace TypechoPlugin\WiShop\Services;

use Typecho\Db as TypechoDb;
use TypechoPlugin\WiShop\Db;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 网站推广分佣、作者分成与提现审核服务
 *
 * 归因优先级：注册推荐人 referrer_uid > 会话 Cookie _wi_aff；严禁自推。
 * 佣金类型：invite（仅在线支付返佣）/ author（投稿作者文章成交分成）。
 * 严格兼容 PHP 7.4。
 */
class AffiliateService
{
    public const STATUS_INVALID = -1;
    public const STATUS_UNWITHDRAWN = 0;
    public const STATUS_PENDING = 1;
    public const STATUS_COMPLETED = 2;

    public static function statusLabel(int $status): string
    {
        $map = [
            self::STATUS_INVALID     => '已失效',
            self::STATUS_UNWITHDRAWN => '未提现',
            self::STATUS_PENDING     => '提现中',
            self::STATUS_COMPLETED   => '已提现',
        ];
        return $map[$status] ?? '异常';
    }

    /**
     * 捕获 URL ?aff= 参数，解密后写入 30 天 Cookie
     */
    public static function captureFromRequest(): void
    {
        if (empty($_GET['aff'])) {
            return;
        }
        $uid = CryptoService::decodeUid((string) $_GET['aff']);
        if ($uid > 0) {
            CryptoService::setCookie(CryptoService::AFF_COOKIE_NAME, (string) $uid, 30 * 86400, true);
        }
    }

    /**
     * 新用户注册时固化推荐人 referrer_uid（防自推）
     */
    public static function bindOnRegister(int $newUid): void
    {
        if ($newUid <= 0) {
            return;
        }
        $cookieAff = isset($_COOKIE[CryptoService::AFF_COOKIE_NAME])
            ? (int) $_COOKIE[CryptoService::AFF_COOKIE_NAME]
            : 0;
        if ($cookieAff <= 0 || $cookieAff === $newUid) {
            return;
        }
        $row = WalletService::ensureUserRow($newUid);
        if ((int) ($row['referrer_uid'] ?? 0) > 0) {
            return;
        }
        // 核验推荐人存在
        $refUser = Db::db()->fetchRow(Db::db()->select('uid')->from('table.users')->where('uid = ?', $cookieAff));
        if (!is_array($refUser)) {
            return;
        }
        Db::db()->query(
            Db::db()->update(Db::table('users'))
                ->rows(['referrer_uid' => $cookieAff, 'updated_at' => Db::now()])
                ->where('uid = ?', $newUid)
        );
    }

    /**
     * 计算订单归因推荐人 UID（优先注册推荐人，其次 Cookie，禁止等于购买人）
     */
    public static function resolveOrderAffUid(int $buyerUid): int
    {
        $affUid = 0;
        if ($buyerUid > 0) {
            $row = WalletService::ensureUserRow($buyerUid);
            $affUid = (int) ($row['referrer_uid'] ?? 0);
        }
        if ($affUid <= 0 && isset($_COOKIE[CryptoService::AFF_COOKIE_NAME])) {
            $affUid = (int) $_COOKIE[CryptoService::AFF_COOKIE_NAME];
        }
        if ($affUid <= 0 || $affUid === $buyerUid) {
            return 0;
        }
        return $affUid;
    }

    public static function buildAffUrl(string $baseUrl, int $uid): string
    {
        if ($uid <= 0) {
            return $baseUrl;
        }
        $param = Db::setting('shop_aff_encrypt_uid', true)
            ? CryptoService::encodeUid($uid)
            : (string) $uid;
        $sep = (strpos($baseUrl, '?') !== false) ? '&' : '?';
        return $baseUrl . $sep . 'aff=' . rawurlencode($param);
    }

    public static function recordCommission(int $orderId, int $affUid, float $rate, string $note = 'invite'): bool
    {
        if ($orderId <= 0 || $affUid <= 0 || $rate <= 0 || $rate >= 1) {
            return false;
        }
        $note = ($note === 'author') ? 'author' : 'invite';
        $db = Db::db();
        $tbl = Db::table('affiliates');

        // 幂等去重：同订单同类型不重复记佣
        $exists = $db->fetchRow(
            $db->select('id')->from($tbl)->where('order_id = ? AND aff_uid = ? AND note = ?', $orderId, $affUid, $note)
        );
        if (is_array($exists)) {
            return true;
        }

        $db->query(
            $db->insert($tbl)->rows([
                'order_id'    => $orderId,
                'aff_uid'     => $affUid,
                'aff_rate'    => number_format($rate, 4, '.', ''),
                'note'        => $note,
                'status'      => self::STATUS_UNWITHDRAWN,
                'create_time' => Db::now(),
                'apply_time'  => 0,
                'comple_time' => 0,
            ])
        );
        return true;
    }

    /**
     * 获取用户推广总览（下级列表 + 4 格佣金统计）
     */
    public static function getUserSummary(int $uid): array
    {
        $out = [
            'ref_uids'   => [],
            'ref_count'  => 0,
            'leiji'      => '0.00',
            'ketixian'   => '0.00',
            'tixianzhon' => '0.00',
            'yitixian'   => '0.00',
        ];
        if ($uid <= 0) {
            return $out;
        }

        $db = Db::db();
        $uTbl = Db::table('users');
        $aTbl = Db::table('affiliates');
        $oTbl = Db::table('orders');

        $refs = $db->fetchAll(
            $db->select('uid')->from($uTbl)->where('referrer_uid = ?', $uid)->order('updated_at', TypechoDb::SORT_DESC)->limit(20)
        ) ?: [];
        foreach ($refs as $r) {
            $out['ref_uids'][] = (int) $r['uid'];
        }
        $cntRow = $db->fetchRow($db->select('COUNT(uid) AS cnt')->from($uTbl)->where('referrer_uid = ?', $uid));
        $out['ref_count'] = (int) ($cntRow['cnt'] ?? 0);

        $sql = "SELECT `a`.`status`, SUM(ROUND(`a`.`aff_rate` * `b`.`pay_price`, 2)) AS total_money "
             . "FROM `{$aTbl}` AS `a` "
             . "INNER JOIN `{$oTbl}` AS `b` ON `a`.`order_id` = `b`.`id` "
             . "WHERE `a`.`aff_uid` = " . $uid . " AND `b`.`pay_status` = 1 "
             . "GROUP BY `a`.`status`";
        $rows = $db->fetchAll($sql) ?: [];

        $sums = [0 => 0.0, 1 => 0.0, 2 => 0.0];
        foreach ($rows as $r) {
            $st = (int) $r['status'];
            if (array_key_exists($st, $sums)) {
                $sums[$st] = round((float) $r['total_money'], 2);
            }
        }
        $out['ketixian'] = number_format($sums[0], 2, '.', '');
        $out['tixianzhon'] = number_format($sums[1], 2, '.', '');
        $out['yitixian'] = number_format($sums[2], 2, '.', '');
        $out['leiji'] = number_format($sums[0] + $sums[1] + $sums[2], 2, '.', '');
        return $out;
    }

    /**
     * 前台最近 20 条推广佣金明细
     */
    public static function listUserLogs(int $uid, int $limit = 20): array
    {
        if ($uid <= 0) {
            return [];
        }
        $limit = max(1, min(100, $limit));
        $db = Db::db();
        $aTbl = Db::table('affiliates');
        $oTbl = Db::table('orders');
        $sql = "SELECT `a`.*, ROUND(`a`.`aff_rate` * `b`.`pay_price`, 2) AS aff_money, "
             . "`b`.`pay_price`, `b`.`uid` AS pay_user, `b`.`cid`, `b`.`order_type`, `b`.`order_trade_no` "
             . "FROM `{$aTbl}` AS `a` "
             . "INNER JOIN `{$oTbl}` AS `b` ON `a`.`order_id` = `b`.`id` "
             . "WHERE `a`.`aff_uid` = " . $uid . " AND `b`.`pay_status` = 1 "
             . "ORDER BY `a`.`create_time` DESC LIMIT {$limit}";
        return $db->fetchAll($sql) ?: [];
    }

    /**
     * 用户发起提现申请（校验最低提现门槛，批量流转 status: 0 -> 1）
     */
    public static function applyWithdraw(int $uid): array
    {
        if ($uid <= 0) {
            return ['ok' => false, 'amount' => '0.00', 'msg' => '请先登录'];
        }
        if (!Db::setting('shop_aff_enabled', true)) {
            return ['ok' => false, 'amount' => '0.00', 'msg' => '推广奖励功能暂未开启'];
        }

        $summary = self::getUserSummary($uid);
        $available = (float) $summary['ketixian'];
        $minWithdraw = (float) Db::setting('shop_aff_min_withdraw', 10);
        if ($available + 0.0001 < $minWithdraw) {
            return [
                'ok'     => false,
                'amount' => $summary['ketixian'],
                'msg'    => sprintf('可提现金额须满 ￥%s 才可申请', number_format($minWithdraw, 2, '.', '')),
            ];
        }

        $db = Db::db();
        $aTbl = Db::table('affiliates');
        $oTbl = Db::table('orders');
        $now = Db::now();

        $sql = "UPDATE `{$aTbl}` AS `a` INNER JOIN `{$oTbl}` AS `b` ON `a`.`order_id` = `b`.`id` "
             . "SET `a`.`status` = 1, `a`.`apply_time` = {$now} "
             . "WHERE `a`.`aff_uid` = {$uid} AND `a`.`status` = 0 AND `b`.`pay_status` = 1";
        $affected = (int) $db->query($sql, TypechoDb::WRITE, TypechoDb::UPDATE);
        if ($affected <= 0) {
            return ['ok' => false, 'amount' => '0.00', 'msg' => '没有可提现的佣金记录'];
        }

        return [
            'ok'     => true,
            'amount' => $summary['ketixian'],
            'msg'    => sprintf('已提交 ￥%s 提现申请，请联系站长或等待打款审核', $summary['ketixian']),
        ];
    }

    /**
     * 后台批量审核流转状态：0 驳回 / 1 提现中 / 2 已打款
     */
    public static function batchUpdateStatus(array $ids, int $targetStatus): int
    {
        if (!in_array($targetStatus, [0, 1, 2], true)) {
            return 0;
        }
        $clean = [];
        foreach ($ids as $id) {
            $v = (int) $id;
            if ($v > 0) {
                $clean[] = $v;
            }
        }
        if (empty($clean)) {
            return 0;
        }

        $now = Db::now();
        $rows = ['status' => $targetStatus];
        if ($targetStatus === 0) {
            $rows['apply_time'] = 0;
            $rows['comple_time'] = 0;
        } elseif ($targetStatus === 1) {
            $rows['apply_time'] = $now;
            $rows['comple_time'] = 0;
        } else {
            $rows['comple_time'] = $now;
        }

        $db = Db::db();
        return (int) $db->query(
            $db->update(Db::table('affiliates'))
                ->rows($rows)
                ->where('id IN ?', array_unique($clean))
        );
    }

    public static function listAdmin(array $filters, int $page = 1, int $pageSize = 20): array
    {
        $page = max(1, $page);
        $pageSize = max(1, min(100, $pageSize));
        $db = Db::db();
        $aTbl = Db::table('affiliates');
        $oTbl = Db::table('orders');
        $uTbl = $db->getPrefix() . 'users';

        $where = ['`b`.`id` IS NOT NULL'];
        $search = trim((string) ($filters['s'] ?? ''));
        if ($search !== '') {
            $uid = self::resolveUserIdFromSearch($search);
            if ($uid > 0) {
                $where[] = '`a`.`aff_uid` = ' . $uid;
            } else {
                $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
                $where[] = '`b`.`order_trade_no` LIKE ' . Db::quote($like);
            }
        }
        if (isset($filters['status']) && $filters['status'] !== '' && $filters['status'] !== 'all') {
            $where[] = '`a`.`status` = ' . (int) $filters['status'];
        }
        if (!empty($filters['note']) && in_array($filters['note'], ['invite', 'author'], true)) {
            $where[] = '`a`.`note` = ' . Db::quote((string) $filters['note']);
        }

        $sortMap = [
            'id'          => '`a`.`id`',
            'pay_price'   => '`b`.`pay_price`',
            'aff_rate'    => '`a`.`aff_rate`',
            'aff_money'   => 'aff_money',
            'create_time' => '`a`.`create_time`',
            'apply_time'  => '`a`.`apply_time`',
            'comple_time' => '`a`.`comple_time`',
            'status'      => '`a`.`status`',
        ];
        $orderCol = $sortMap[(string) ($filters['orderby'] ?? 'id')] ?? '`a`.`id`';
        $orderDir = strtolower((string) ($filters['order'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';

        $whereSql = implode(' AND ', $where);
        $fromSql = "FROM `{$aTbl}` AS `a` "
                 . "INNER JOIN `{$oTbl}` AS `b` ON `a`.`order_id` = `b`.`id` "
                 . "LEFT JOIN `{$uTbl}` AS `u1` ON `a`.`aff_uid` = `u1`.`uid` "
                 . "LEFT JOIN `{$uTbl}` AS `u2` ON `b`.`uid` = `u2`.`uid` "
                 . "WHERE {$whereSql}";

        $totalRow = $db->fetchRow("SELECT COUNT(`a`.`id`) AS cnt {$fromSql}");
        $total = (int) ($totalRow['cnt'] ?? 0);
        $offset = ($page - 1) * $pageSize;

        $items = $db->fetchAll(
            "SELECT `a`.*, ROUND(`a`.`aff_rate` * `b`.`pay_price`, 2) AS aff_money, "
            . "`b`.`pay_price`, `b`.`uid` AS pay_user, `b`.`cid`, `b`.`order_type`, `b`.`order_trade_no`, "
            . "`u1`.`name` AS aff_user_name, `u1`.`screenName` AS aff_screen_name, "
            . "`u2`.`name` AS buyer_user_name, `u2`.`screenName` AS buyer_screen_name "
            . "{$fromSql} ORDER BY {$orderCol} {$orderDir} LIMIT {$offset}, {$pageSize}"
        ) ?: [];

        return [
            'items' => $items,
            'total' => $total,
            'page'  => $page,
            'pages' => (int) ceil($total / $pageSize),
        ];
    }

    /**
     * 仅允许删除未提现（status=0）佣金记录
     */
    public static function deleteUnsettled(array $ids): int
    {
        $clean = [];
        foreach ($ids as $id) {
            $v = (int) $id;
            if ($v > 0) {
                $clean[] = $v;
            }
        }
        if (empty($clean)) {
            return 0;
        }
        $db = Db::db();
        $tbl = Db::table('affiliates');
        $in = implode(',', array_unique($clean));
        return (int) $db->query("DELETE FROM `{$tbl}` WHERE `status` = 0 AND `id` IN ({$in})", TypechoDb::WRITE, TypechoDb::DELETE);
    }

    public static function resolveUserIdFromSearch(string $term): int
    {
        $term = trim($term);
        if ($term === '') {
            return 0;
        }
        $db = Db::db();
        if (ctype_digit($term)) {
            $row = $db->fetchRow($db->select('uid')->from('table.users')->where('uid = ?', (int) $term));
            if (is_array($row)) {
                return (int) $row['uid'];
            }
        }
        $row = $db->fetchRow(
            $db->select('uid')->from('table.users')->where('name = ? OR mail = ?', $term, $term)
        );
        return is_array($row) ? (int) $row['uid'] : 0;
    }
}

<?php

namespace TypechoPlugin\WiShop\Services;

use Typecho\Db as TypechoDb;
use TypechoPlugin\WiShop\Db;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 订单生命周期、幂等履约回调与已购权限校验服务
 *
 * 严格兼容 PHP 7.4。
 */
class OrderService
{
    public const ORDER_TYPE_POST = 1;
    public const ORDER_TYPE_RECHARGE = 2;
    public const ORDER_TYPE_VIP = 3;
    public const ORDER_TYPE_OTHER = 4;

    public const STATUS_INVALID = -1;
    public const STATUS_UNPAID = 0;
    public const STATUS_PAID = 1;

    public const PAY_TYPE_ALIPAY = 1;
    public const PAY_TYPE_WECHAT = 2;
    public const PAY_TYPE_HPJ_ALI = 11;
    public const PAY_TYPE_HPJ_WX = 12;
    public const PAY_TYPE_XH_ALI = 21;
    public const PAY_TYPE_XH_WX = 22;
    public const PAY_TYPE_PAYJS_ALI = 31;
    public const PAY_TYPE_PAYJS_WX = 32;
    public const PAY_TYPE_EPAY_ALI = 41;
    public const PAY_TYPE_EPAY_WX = 42;
    public const PAY_TYPE_PAYPAL = 55;
    public const PAY_TYPE_MANUAL = 66;
    public const PAY_TYPE_ADMIN = 77;
    public const PAY_TYPE_CDK = 88;
    public const PAY_TYPE_BALANCE = 99;
    public const PAY_TYPE_USDT = 100;

    /** 请求级已购状态缓存 */
    private static $payStatusCache = [];

    public static function orderTypeLabel(int $type): string
    {
        $map = [
            self::ORDER_TYPE_POST     => '文章订单',
            self::ORDER_TYPE_RECHARGE => '充值订单',
            self::ORDER_TYPE_VIP      => 'VIP订单',
            self::ORDER_TYPE_OTHER    => '其他订单',
        ];
        return $map[$type] ?? '其他订单';
    }

    public static function payStatusLabel(int $status): string
    {
        $map = [
            self::STATUS_INVALID => '已失效',
            self::STATUS_UNPAID  => '未支付',
            self::STATUS_PAID    => '支付成功',
        ];
        return $map[$status] ?? '异常';
    }

    public static function payTypeLabel(int $payType): string
    {
        $map = [
            self::PAY_TYPE_ALIPAY    => '官方-支付宝',
            self::PAY_TYPE_WECHAT    => '官方-微信',
            self::PAY_TYPE_HPJ_ALI   => '虎皮椒-支付宝',
            self::PAY_TYPE_HPJ_WX    => '虎皮椒-微信',
            self::PAY_TYPE_XH_ALI    => '迅虎-支付宝',
            self::PAY_TYPE_XH_WX     => '迅虎-微信',
            self::PAY_TYPE_PAYJS_ALI => 'PAYJS-支付宝',
            self::PAY_TYPE_PAYJS_WX  => 'PAYJS-微信',
            self::PAY_TYPE_EPAY_ALI  => '易支付-支付宝',
            self::PAY_TYPE_EPAY_WX   => '易支付-微信',
            self::PAY_TYPE_PAYPAL    => 'PayPal',
            self::PAY_TYPE_MANUAL    => '手工支付',
            self::PAY_TYPE_ADMIN     => '后台充值',
            self::PAY_TYPE_CDK       => '卡密支付',
            self::PAY_TYPE_BALANCE   => '余额支付',
            self::PAY_TYPE_USDT      => 'USDT(TRC20)',
        ];
        return $map[$payType] ?? ('通道#' . $payType);
    }

    public static function generateTradeNo(): string
    {
        $rand = str_pad((string) random_int(0, 999999999), 9, '0', STR_PAD_LEFT);
        return Db::formatDate(Db::now(), 'YmdHis') . $rand;
    }

    public static function createOrder(array $params): array
    {
        $orderType = (int) ($params['order_type'] ?? self::ORDER_TYPE_POST);
        $orderPrice = round(max(0.0, (float) ($params['order_price'] ?? 0)), 2);
        $payPrice = round(max(0.0, (float) ($params['pay_price'] ?? $orderPrice)), 2);
        if ($orderPrice <= 0 || $payPrice <= 0) {
            return ['ok' => false, 'msg' => '订单金额必须大于 0', 'order' => null];
        }

        $tradeNo = trim((string) ($params['order_trade_no'] ?? ''));
        if ($tradeNo === '') {
            $tradeNo = self::generateTradeNo();
        }
        $info = $params['order_info'] ?? [];
        $infoJson = is_string($info) ? $info : (string) json_encode($info, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $row = [
            'cid'            => max(0, (int) ($params['cid'] ?? 0)),
            'uid'            => max(0, (int) ($params['uid'] ?? 0)),
            'order_type'     => $orderType,
            'order_trade_no' => $tradeNo,
            'order_price'    => number_format($orderPrice, 2, '.', ''),
            'pay_price'      => number_format($payPrice, 2, '.', ''),
            'pay_type'       => max(0, (int) ($params['pay_type'] ?? 0)),
            'pay_trade_no'   => '',
            'pay_status'     => self::STATUS_UNPAID,
            'order_info'     => $infoJson,
            'create_time'    => Db::now(),
            'pay_time'       => 0,
        ];

        $db = Db::db();
        $id = (int) $db->query($db->insert(Db::table('orders'))->rows($row));
        if ($id <= 0) {
            return ['ok' => false, 'msg' => '写入订单失败', 'order' => null];
        }
        $row['id'] = $id;
        return ['ok' => true, 'msg' => '订单创建成功', 'order' => $row];
    }

    public static function getByTradeNo(string $tradeNo): ?array
    {
        $tradeNo = trim($tradeNo);
        if ($tradeNo === '') {
            return null;
        }
        $row = Db::db()->fetchRow(
            Db::db()->select()->from(Db::table('orders'))->where('order_trade_no = ?', $tradeNo)
        );
        return is_array($row) ? $row : null;
    }

    public static function getById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $row = Db::db()->fetchRow(
            Db::db()->select()->from(Db::table('orders'))->where('id = ?', $id)
        );
        return is_array($row) ? $row : null;
    }

    /**
     * 幂等支付成功回调与履约分发（事务 + FOR UPDATE 行锁）
     *
     * @return array ['ok'=>bool, 'already_paid'=>bool, 'order'=>?array, 'msg'=>string]
     */
    public static function completeOrder(
        string $tradeNo,
        string $payTradeNo,
        ?float $paidAmount = null,
        int $operatorUid = 0
    ): array {
        $tradeNo = trim($tradeNo);
        if ($tradeNo === '') {
            return ['ok' => false, 'already_paid' => false, 'order' => null, 'msg' => '订单号为空'];
        }

        $db = Db::db();
        $tbl = Db::table('orders');

        try {
            Db::beginTransaction();

            $order = Db::fetchRowForUpdate(
                "SELECT * FROM `{$tbl}` WHERE `order_trade_no` = " . Db::quote($tradeNo) . " FOR UPDATE"
            );
            if (!is_array($order)) {
                Db::rollBack();
                return ['ok' => false, 'already_paid' => false, 'order' => null, 'msg' => '订单不存在'];
            }
            if ((int) $order['pay_status'] === self::STATUS_PAID) {
                Db::commit();
                return ['ok' => true, 'already_paid' => true, 'order' => $order, 'msg' => '订单已处理'];
            }
            if ((int) $order['pay_status'] !== self::STATUS_UNPAID) {
                Db::rollBack();
                return ['ok' => false, 'already_paid' => false, 'order' => $order, 'msg' => '订单状态不可支付'];
            }

            $expected = round((float) $order['pay_price'], 2);
            if ($paidAmount !== null && abs($expected - round($paidAmount, 2)) > 0.011) {
                Db::rollBack();
                return ['ok' => false, 'already_paid' => false, 'order' => $order, 'msg' => '回调金额与订单实付金额不符'];
            }

            $now = Db::now();
            $db->query(
                $db->update($tbl)
                    ->rows([
                        'pay_status'   => self::STATUS_PAID,
                        'pay_time'     => $now,
                        'pay_trade_no' => substr(trim($payTradeNo), 0, 100),
                    ])
                    ->where('id = ?', (int) $order['id'])
            );

            $order['pay_status'] = self::STATUS_PAID;
            $order['pay_time'] = $now;
            $order['pay_trade_no'] = $payTradeNo;

            $info = json_decode((string) ($order['order_info'] ?? '{}'), true);
            if (!is_array($info)) {
                $info = [];
            }

            $orderType = (int) $order['order_type'];
            $uid = (int) $order['uid'];
            $cid = (int) $order['cid'];
            $payType = (int) $order['pay_type'];
            $orderId = (int) $order['id'];

            // 1. 业务履约
            if ($orderType === self::ORDER_TYPE_POST && $cid > 0) {
                PriceService::incrementSalesCount($cid);
                unset(self::$payStatusCache[$uid . ':' . $cid]);

                // 投稿作者分成（支持所有支付方式）
                if (Db::setting('shop_author_aff_enabled', true)) {
                    $postRow = $db->fetchRow($db->select('authorId')->from('table.contents')->where('cid = ?', $cid));
                    $authorUid = is_array($postRow) ? (int) ($postRow['authorId'] ?? 0) : 0;
                    $authorRatio = (float) Db::setting('shop_author_aff_ratio', 0.8);
                    if ($authorUid > 0 && $authorUid !== $uid && $authorRatio > 0) {
                        AffiliateService::recordCommission($orderId, $authorUid, $authorRatio, 'author');
                    }
                }
            } elseif ($orderType === self::ORDER_TYPE_RECHARGE && $uid > 0) {
                if (!in_array($payType, [self::PAY_TYPE_ADMIN, self::PAY_TYPE_BALANCE], true)) {
                    $coinAmount = isset($info['coin_amount'])
                        ? round((float) $info['coin_amount'], 2)
                        : PriceService::convertAmount($expected, 'coin');
                    $source = ($payType === self::PAY_TYPE_CDK) ? 'cdk' : 'online_recharge';
                    $wRes = WalletService::changeBalance(
                        $uid,
                        $coinAmount,
                        '+',
                        $source,
                        $tradeNo,
                        $operatorUid,
                        $source === 'cdk' ? '卡密兑换站内币' : '在线充值入账'
                    );
                    if (!$wRes['ok']) {
                        Db::rollBack();
                        return ['ok' => false, 'already_paid' => false, 'order' => $order, 'msg' => $wRes['msg']];
                    }
                }
            } elseif ($orderType === self::ORDER_TYPE_VIP && $uid > 0) {
                $vipDay = (int) ($info['vip_day'] ?? 0);
                if ($vipDay > 0 && VipService::getUserVipType($uid) !== 'boosvip') {
                    $vRes = VipService::grantVip($uid, $vipDay, $operatorUid, 'order');
                    if (!$vRes['ok']) {
                        Db::rollBack();
                        return ['ok' => false, 'already_paid' => false, 'order' => $order, 'msg' => $vRes['msg']];
                    }
                }
            }

            // 2. 若使用了折扣优惠码则消耗次数
            if (!empty($info['coupon_code'])) {
                CdkService::markCouponUsed((string) $info['coupon_code'], $orderId, $uid);
            }

            // 3. 会员推广返佣（仅针对在线支付，排除 77/88/99）
            $affUid = (int) ($info['aff_id'] ?? 0);
            if (
                Db::setting('shop_aff_enabled', true)
                && $affUid > 0
                && $affUid !== $uid
                && !in_array($payType, [self::PAY_TYPE_ADMIN, self::PAY_TYPE_CDK, self::PAY_TYPE_BALANCE], true)
            ) {
                $affRatio = (float) Db::setting('shop_aff_ratio', 0.05);
                if ($affRatio > 0) {
                    AffiliateService::recordCommission($orderId, $affUid, $affRatio, 'invite');
                }
            }

            Db::commit();

            // 清理排行榜/仪表盘缓存
            Db::cacheDelete('ranking_pay_num');
            Db::cacheDelete('valid_vip_count');

            return ['ok' => true, 'already_paid' => false, 'order' => $order, 'msg' => '订单履约成功'];
        } catch (\Throwable $e) {
            Db::rollBack();
            return ['ok' => false, 'already_paid' => false, 'order' => null, 'msg' => '履约异常：' . $e->getMessage()];
        }
    }

    /**
     * 校验用户/游客对某篇文章的访问/下载权限：
     * - int 1     : 已单独付费购买且在有效期内（下载不计每日次数）
     * - bool true : 当前会员组价格为 0（免费或 VIP 免费，受每日次数与免登录开关约束）
     * - bool false: 无权限
     *
     * @return int|bool
     */
    public static function getUserPayPostStatus(int $uid, int $cid)
    {
        if ($cid <= 0) {
            return false;
        }
        $cacheKey = $uid . ':' . $cid;
        if (array_key_exists($cacheKey, self::$payStatusCache)) {
            return self::$payStatusCache[$cacheKey];
        }

        $expireDays = (int) Db::setting('shop_post_pay_expire_day', 0);
        $db = Db::db();
        $oTbl = Db::table('orders');

        if ($uid > 0) {
            $order = $db->fetchRow(
                $db->select('id', 'create_time', 'pay_time')
                    ->from($oTbl)
                    ->where('uid = ? AND cid = ? AND order_type = ? AND pay_status = ?', $uid, $cid, self::ORDER_TYPE_POST, self::STATUS_PAID)
                    ->order('id', TypechoDb::SORT_DESC)
                    ->limit(1)
            );
            if (is_array($order) && self::isOrderWithinValidity($order, $expireDays)) {
                return self::$payStatusCache[$cacheKey] = 1;
            }
        } elseif ((string) Db::setting('shop_mode', 'all') === 'all') {
            $tradeNo = CryptoService::verifyGuestOrderCookie($cid);
            if ($tradeNo !== null) {
                $order = $db->fetchRow(
                    $db->select('id', 'cid', 'pay_status', 'create_time', 'pay_time')
                        ->from($oTbl)
                        ->where('order_trade_no = ? AND cid = ? AND order_type = ? AND pay_status = ?', $tradeNo, $cid, self::ORDER_TYPE_POST, self::STATUS_PAID)
                        ->limit(1)
                );
                if (is_array($order) && self::isOrderWithinValidity($order, $expireDays)) {
                    return self::$payStatusCache[$cacheKey] = 1;
                }
            }
        }

        $userPrice = PriceService::getUserPostPrice($uid, $cid);
        if ($userPrice === false) {
            return self::$payStatusCache[$cacheKey] = false;
        }
        if ((float) $userPrice <= 0.0) {
            return self::$payStatusCache[$cacheKey] = true;
        }
        return self::$payStatusCache[$cacheKey] = false;
    }

    public static function isOrderWithinValidity(array $order, int $expireDays): bool
    {
        if ($expireDays <= 0) {
            return true;
        }
        $ts = (int) ($order['pay_time'] ?: $order['create_time']);
        return (Db::now() <= ($ts + $expireDays * 86400));
    }

    /**
     * 计算订单支付成功后的回跳 URL
     */
    public static function buildBackUrl(array $order): string
    {
        $siteUrl = rtrim((string) Options::alloc()->siteUrl, '/');
        $type = (int) ($order['order_type'] ?? 0);
        if ($type === self::ORDER_TYPE_POST && !empty($order['cid'])) {
            return self::getPostPermalink((int) $order['cid']);
        }
        if ($type === self::ORDER_TYPE_RECHARGE) {
            return $siteUrl . '/user/coin';
        }
        if ($type === self::ORDER_TYPE_VIP) {
            return $siteUrl . '/user/vip';
        }
        return $siteUrl . '/';
    }

    public static function getPostPermalink(int $cid): string
    {
        $siteUrl = rtrim((string) Options::alloc()->siteUrl, '/');
        if ($cid <= 0) {
            return $siteUrl . '/';
        }
        try {
            $post = \Typecho\Widget::widget('Widget\\Contents\\Post\\Recent', 'pageSize=1');
            // 使用 Typecho Router 直接拼装准确链接
            $row = Db::db()->fetchRow(
                Db::db()->select('cid', 'slug', 'created', 'type')->from('table.contents')->where('cid = ?', $cid)
            );
            if (is_array($row)) {
                $row['year'] = date('Y', (int) $row['created']);
                $row['month'] = date('m', (int) $row['created']);
                $row['day'] = date('d', (int) $row['created']);
                $path = \Typecho\Router::url('post', $row, (string) Options::alloc()->index);
                if (is_string($path) && $path !== '') {
                    return $path;
                }
            }
        } catch (\Throwable $e) {
            // fallback
        }
        return $siteUrl . '/archives/' . $cid . '/';
    }

    public static function listUserOrders(int $uid, int $orderType = 1, int $limit = 20): array
    {
        if ($uid <= 0) {
            return [];
        }
        $limit = max(1, min(100, $limit));
        $db = Db::db();
        $oTbl = Db::table('orders');
        $cTbl = $db->getPrefix() . 'contents';

        $sql = "SELECT `o`.*, `c`.`title` AS post_title "
             . "FROM `{$oTbl}` AS `o` "
             . "LEFT JOIN `{$cTbl}` AS `c` ON `o`.`cid` = `c`.`cid` "
             . "WHERE `o`.`uid` = {$uid} AND `o`.`order_type` = {$orderType} AND `o`.`pay_status` = 1 "
             . "ORDER BY `o`.`create_time` DESC LIMIT {$limit}";
        return $db->fetchAll($sql) ?: [];
    }

    public static function listAdmin(array $filters, int $page = 1, int $pageSize = 20): array
    {
        $page = max(1, $page);
        $pageSize = max(1, min(100, $pageSize));
        $db = Db::db();
        $oTbl = Db::table('orders');
        $aTbl = Db::table('affiliates');
        $uTbl = $db->getPrefix() . 'users';
        $cTbl = $db->getPrefix() . 'contents';

        $where = ['1=1'];
        $search = trim((string) ($filters['s'] ?? ''));
        if ($search !== '') {
            $uid = AffiliateService::resolveUserIdFromSearch($search);
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
            if ($uid > 0) {
                $where[] = "(`o`.`uid` = {$uid} OR `o`.`order_trade_no` LIKE " . Db::quote($like) . ")";
            } else {
                $where[] = "(`o`.`order_trade_no` LIKE " . Db::quote($like) . " OR `o`.`pay_trade_no` LIKE " . Db::quote($like) . ")";
            }
        }
        if (isset($filters['status']) && $filters['status'] !== '' && $filters['status'] !== 'all') {
            $where[] = '`o`.`pay_status` = ' . (int) $filters['status'];
        }
        if (isset($filters['order_type']) && $filters['order_type'] !== '' && $filters['order_type'] !== 'all') {
            $where[] = '`o`.`order_type` = ' . (int) $filters['order_type'];
        }
        if (isset($filters['pay_type']) && $filters['pay_type'] !== '' && $filters['pay_type'] !== 'all') {
            $where[] = '`o`.`pay_type` = ' . (int) $filters['pay_type'];
        }

        $sortMap = [
            'id'          => '`o`.`id`',
            'uid'         => '`o`.`uid`',
            'order_price' => '`o`.`order_price`',
            'pay_price'   => '`o`.`pay_price`',
            'pay_type'    => '`o`.`pay_type`',
            'pay_time'    => '`o`.`pay_time`',
            'create_time' => '`o`.`create_time`',
        ];
        $orderCol = $sortMap[(string) ($filters['orderby'] ?? 'id')] ?? '`o`.`id`';
        $orderDir = strtolower((string) ($filters['order'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';

        $whereSql = implode(' AND ', $where);
        $totalRow = $db->fetchRow("SELECT COUNT(`o`.`id`) AS cnt FROM `{$oTbl}` AS `o` WHERE {$whereSql}");
        $total = (int) ($totalRow['cnt'] ?? 0);
        $offset = ($page - 1) * $pageSize;

        $sql = "SELECT `o`.*, `u`.`name` AS user_name, `u`.`screenName` AS screen_name, `c`.`title` AS post_title, "
             . "`a`.`aff_uid`, `a`.`aff_rate`, `au`.`name` AS aff_user_name "
             . "FROM `{$oTbl}` AS `o` "
             . "LEFT JOIN `{$uTbl}` AS `u` ON `o`.`uid` = `u`.`uid` "
             . "LEFT JOIN `{$cTbl}` AS `c` ON `o`.`cid` = `c`.`cid` "
             . "LEFT JOIN `{$aTbl}` AS `a` ON `o`.`id` = `a`.`order_id` AND `a`.`note` = 'invite' "
             . "LEFT JOIN `{$uTbl}` AS `au` ON `a`.`aff_uid` = `au`.`uid` "
             . "WHERE {$whereSql} "
             . "GROUP BY `o`.`id` ORDER BY {$orderCol} {$orderDir} LIMIT {$offset}, {$pageSize}";
        $items = $db->fetchAll($sql) ?: [];

        return [
            'items' => $items,
            'total' => $total,
            'page'  => $page,
            'pages' => (int) ceil($total / $pageSize),
        ];
    }

    /**
     * 删除订单（严禁删除 pay_status=1 已支付订单以保障账务与已购权限）
     */
    public static function deleteOrders(array $ids): array
    {
        $clean = [];
        foreach ($ids as $id) {
            $v = (int) $id;
            if ($v > 0) {
                $clean[] = $v;
            }
        }
        if (empty($clean)) {
            return ['deleted' => 0, 'skipped' => 0];
        }
        $clean = array_unique($clean);
        $db = Db::db();
        $tbl = Db::table('orders');
        $in = implode(',', $clean);
        $deleted = (int) $db->query(
            "DELETE FROM `{$tbl}` WHERE `pay_status` IN (-1, 0) AND `id` IN ({$in})",
            TypechoDb::WRITE,
            TypechoDb::DELETE
        );
        return [
            'deleted' => $deleted,
            'skipped' => max(0, count($clean) - $deleted),
        ];
    }
}

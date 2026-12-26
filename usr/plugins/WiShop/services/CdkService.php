<?php

namespace TypechoPlugin\WiShop\Services;

use Typecho\Db as TypechoDb;
use TypechoPlugin\WiShop\Db;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 卡券管理服务：
 * - 类型 1: 余额充值卡
 * - 类型 2: VIP 会员兑换卡
 * - 类型 3: 注册邀请码
 * - 类型 4: 折扣/立减优惠码（原创扩展）
 *
 * 核销全程使用事务 + FOR UPDATE 行锁，彻底防止同一卡密并发重复核销。
 * 严格兼容 PHP 7.4。
 */
class CdkService
{
    public const TYPE_BALANCE = 1;
    public const TYPE_VIP = 2;
    public const TYPE_INVITE = 3;
    public const TYPE_COUPON = 4;

    public static function typeLabel(int $type): string
    {
        $map = [
            self::TYPE_BALANCE => '余额充值卡',
            self::TYPE_VIP     => '会员兑换卡',
            self::TYPE_INVITE  => '注册邀请码',
            self::TYPE_COUPON  => '折扣优惠码',
        ];
        return $map[$type] ?? '未知类型';
    }

    public static function statusLabel(int $status): string
    {
        $map = [
            -1 => '已失效',
            0  => '未使用',
            1  => '已使用',
        ];
        return $map[$status] ?? '异常';
    }

    public static function getByCode(string $code): ?array
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        $db = Db::db();
        $row = $db->fetchRow($db->select()->from(Db::table('cdks'))->where('code = ?', $code));
        return is_array($row) ? $row : null;
    }

    /**
     * 批量生成卡密（密码学安全随机串 + UNIQUE 约束去重）
     */
    public static function batchGenerate(
        int $type,
        int $count,
        int $expiryDays,
        float $amount = 0.0,
        string $info = '',
        string $prefix = ''
    ): array {
        if (!in_array($type, [self::TYPE_BALANCE, self::TYPE_VIP, self::TYPE_INVITE, self::TYPE_COUPON], true)) {
            return ['ok' => false, 'created' => 0, 'codes' => [], 'msg' => '卡券类型无效'];
        }
        if ($count <= 0 || $count > 1000) {
            return ['ok' => false, 'created' => 0, 'codes' => [], 'msg' => '单次生成数量必须在 1~1000 之间'];
        }
        if ($expiryDays <= 0 || $expiryDays > 3650) {
            return ['ok' => false, 'created' => 0, 'codes' => [], 'msg' => '有效期天数必须在 1~3650 之间'];
        }

        if ($type === self::TYPE_BALANCE) {
            $amount = round(max(0.0, $amount), 2);
            if ($amount <= 0) {
                return ['ok' => false, 'created' => 0, 'codes' => [], 'msg' => '余额充值卡金额必须大于 0'];
            }
            $info = '';
        } elseif ($type === self::TYPE_VIP) {
            $dayNum = (int) trim($info);
            $packages = VipService::getPackages();
            if (!isset($packages[$dayNum])) {
                return ['ok' => false, 'created' => 0, 'codes' => [], 'msg' => '请选择有效的 VIP 套餐'];
            }
            $amount = 0.0;
            $info = (string) $dayNum;
        } elseif ($type === self::TYPE_INVITE) {
            $amount = 0.0;
            $info = '';
        } else {
            // 类型 4: 折扣优惠码 info 为 JSON
            $decoded = json_decode($info, true);
            if (!is_array($decoded)) {
                $decoded = ['mode' => 'percent', 'value' => 0.9, 'min_order_coin' => 0, 'max_uses' => 1, 'used_count' => 0];
            }
            $mode = ($decoded['mode'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
            $val = round(max(0.01, (float) ($decoded['value'] ?? 0.9)), 2);
            if ($mode === 'percent' && $val >= 1.0) {
                $val = 0.9;
            }
            $info = (string) json_encode([
                'mode'           => $mode,
                'value'          => $val,
                'min_order_coin' => round(max(0.0, (float) ($decoded['min_order_coin'] ?? 0)), 2),
                'max_uses'       => max(1, (int) ($decoded['max_uses'] ?? 1)),
                'used_count'     => 0,
            ], JSON_UNESCAPED_UNICODE);
            $amount = ($mode === 'fixed') ? $val : 0.0;
        }

        $prefixClean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', substr($prefix, 0, 8)));
        $now = Db::now();
        $expiry = $now + ($expiryDays * 86400);
        $db = Db::db();
        $tbl = Db::table('cdks');

        $codes = [];
        $attempts = 0;
        $maxAttempts = $count * 3;
        while (count($codes) < $count && $attempts < $maxAttempts) {
            $attempts++;
            $rawCode = strtoupper(bin2hex(random_bytes(8)));
            $code = ($prefixClean !== '' ? $prefixClean . '-' : '') . $rawCode;
            try {
                $db->query(
                    $db->insert($tbl)->rows([
                        'order_id'    => 0,
                        'used_uid'    => 0,
                        'type'        => $type,
                        'code'        => $code,
                        'amount'      => number_format($amount, 2, '.', ''),
                        'info'        => $info,
                        'status'      => 0,
                        'create_time' => $now,
                        'expiry_time' => $expiry,
                        'used_time'   => 0,
                    ])
                );
                $codes[] = $code;
            } catch (\Throwable $e) {
                // UNIQUE 冲突重试
            }
        }

        return [
            'ok'      => count($codes) > 0,
            'created' => count($codes),
            'codes'   => $codes,
            'msg'     => sprintf('成功生成 %d 张卡券', count($codes)),
        ];
    }

    /**
     * 前台兑换余额卡（type=1）或 VIP 卡（type=2）
     */
    public static function redeem(int $uid, string $code, string $ip = ''): array
    {
        if ($uid <= 0) {
            return ['ok' => false, 'msg' => '请先登录后兑换'];
        }
        if (!Db::setting('is_site_cdk_pay', true)) {
            return ['ok' => false, 'msg' => '卡密兑换功能暂未开启'];
        }
        $code = trim($code);
        if ($code === '') {
            return ['ok' => false, 'msg' => '请输入卡密代码'];
        }

        $db = Db::db();
        $tbl = Db::table('cdks');
        $now = Db::now();

        try {
            Db::beginTransaction();
            $cdk = Db::fetchRowForUpdate("SELECT * FROM `{$tbl}` WHERE `code` = " . Db::quote($code) . " FOR UPDATE");
            if (!is_array($cdk)) {
                Db::rollBack();
                return ['ok' => false, 'msg' => '兑换码不存在'];
            }
            if ((int) $cdk['status'] !== 0) {
                Db::rollBack();
                return ['ok' => false, 'msg' => '兑换码已被使用或失效'];
            }
            if ($now > (int) $cdk['expiry_time']) {
                Db::rollBack();
                return ['ok' => false, 'msg' => '兑换码已过期'];
            }

            $type = (int) $cdk['type'];
            $orderInfo = ['ip' => $ip, 'cdk_code' => $code];
            if ($type === self::TYPE_BALANCE) {
                $coinAmount = round((float) $cdk['amount'], 2);
                if ($coinAmount <= 0) {
                    Db::rollBack();
                    return ['ok' => false, 'msg' => '充值卡面额异常'];
                }
                $orderType = OrderService::ORDER_TYPE_RECHARGE;
                $orderPriceRmb = PriceService::convertAmount($coinAmount, 'rmb');
                $orderInfo['coin_amount'] = $coinAmount;
            } elseif ($type === self::TYPE_VIP) {
                $dayNum = (int) trim((string) $cdk['info']);
                $packages = VipService::getPackages();
                if (!isset($packages[$dayNum])) {
                    Db::rollBack();
                    return ['ok' => false, 'msg' => '对应 VIP 套餐已下架'];
                }
                $curVip = VipService::getUserVipType($uid);
                if ($curVip === 'boosvip') {
                    Db::rollBack();
                    return ['ok' => false, 'msg' => '您已是永久会员，无需重复开通'];
                }
                $pkg = $packages[$dayNum];
                $orderType = OrderService::ORDER_TYPE_VIP;
                $orderPriceRmb = PriceService::convertAmount((float) $pkg['coin_price'], 'rmb');
                $orderInfo['vip_type'] = $pkg['type'];
                $orderInfo['vip_day'] = $pkg['day_num'];
            } else {
                Db::rollBack();
                return ['ok' => false, 'msg' => '该卡券类型不支持在此兑换'];
            }

            $created = OrderService::createOrder([
                'cid'        => 0,
                'uid'        => $uid,
                'order_type' => $orderType,
                'order_price'=> $orderPriceRmb,
                'pay_price'  => $orderPriceRmb,
                'pay_type'   => OrderService::PAY_TYPE_CDK,
                'order_info' => $orderInfo,
            ]);
            if (!$created['ok'] || empty($created['order'])) {
                Db::rollBack();
                return ['ok' => false, 'msg' => $created['msg'] ?: '创建兑换订单失败'];
            }

            $order = $created['order'];
            $db->query(
                $db->update($tbl)
                    ->rows([
                        'status'    => 1,
                        'order_id'  => (int) $order['id'],
                        'used_uid'  => $uid,
                        'used_time' => $now,
                    ])
                    ->where('id = ?', (int) $cdk['id'])
            );

            $done = OrderService::completeOrder((string) $order['order_trade_no'], $code, null, $uid);
            if (!$done['ok']) {
                Db::rollBack();
                return ['ok' => false, 'msg' => $done['msg'] ?: '订单履约失败'];
            }

            Db::commit();
            return [
                'ok'   => true,
                'type' => $type,
                'msg'  => '兑换成功，权益已即时到账',
            ];
        } catch (\Throwable $e) {
            Db::rollBack();
            return ['ok' => false, 'msg' => '兑换异常：' . $e->getMessage()];
        }
    }

    /**
     * 核销注册邀请码（type=3）
     */
    public static function consumeInviteCode(string $code, int $newUid): array
    {
        $code = trim($code);
        if ($code === '') {
            return ['ok' => false, 'msg' => '请输入注册邀请码'];
        }
        $db = Db::db();
        $tbl = Db::table('cdks');
        $now = Db::now();

        try {
            Db::beginTransaction();
            $cdk = Db::fetchRowForUpdate("SELECT * FROM `{$tbl}` WHERE `code` = " . Db::quote($code) . " FOR UPDATE");
            if (!is_array($cdk) || (int) $cdk['type'] !== self::TYPE_INVITE) {
                Db::rollBack();
                return ['ok' => false, 'msg' => '注册邀请码无效'];
            }
            if ((int) $cdk['status'] !== 0 || $now > (int) $cdk['expiry_time']) {
                Db::rollBack();
                return ['ok' => false, 'msg' => '注册邀请码已被使用或已过期'];
            }
            $db->query(
                $db->update($tbl)
                    ->rows([
                        'status'    => 1,
                        'used_uid'  => max(0, $newUid),
                        'used_time' => $now,
                    ])
                    ->where('id = ?', (int) $cdk['id'])
            );
            Db::commit();
            return ['ok' => true, 'msg' => '邀请码核销成功'];
        } catch (\Throwable $e) {
            Db::rollBack();
            return ['ok' => false, 'msg' => '邀请码核销异常'];
        }
    }

    /**
     * 折扣/立减优惠码（type=4）金额试算与校验
     */
    public static function applyDiscountCoupon(string $code, float $orderCoin): array
    {
        $code = trim($code);
        if ($code === '' || $orderCoin <= 0) {
            return ['ok' => false, 'final_coin' => $orderCoin, 'discount_coin' => 0.0, 'msg' => '优惠码无效'];
        }
        $cdk = self::getByCode($code);
        if (!is_array($cdk) || (int) $cdk['type'] !== self::TYPE_COUPON) {
            return ['ok' => false, 'final_coin' => $orderCoin, 'discount_coin' => 0.0, 'msg' => '折扣优惠码不存在'];
        }
        if ((int) $cdk['status'] !== 0 || Db::now() > (int) $cdk['expiry_time']) {
            return ['ok' => false, 'final_coin' => $orderCoin, 'discount_coin' => 0.0, 'msg' => '优惠码已使用或已过期'];
        }
        $rule = json_decode((string) ($cdk['info'] ?? ''), true);
        if (!is_array($rule)) {
            return ['ok' => false, 'final_coin' => $orderCoin, 'discount_coin' => 0.0, 'msg' => '优惠码规则异常'];
        }
        $minCoin = (float) ($rule['min_order_coin'] ?? 0);
        if ($minCoin > 0 && $orderCoin < $minCoin) {
            return ['ok' => false, 'final_coin' => $orderCoin, 'discount_coin' => 0.0, 'msg' => '未达到最低消费门槛'];
        }
        $maxUses = max(1, (int) ($rule['max_uses'] ?? 1));
        $used = max(0, (int) ($rule['used_count'] ?? 0));
        if ($used >= $maxUses) {
            return ['ok' => false, 'final_coin' => $orderCoin, 'discount_coin' => 0.0, 'msg' => '优惠码使用次数已用尽'];
        }

        $mode = (string) ($rule['mode'] ?? 'percent');
        $val = (float) ($rule['value'] ?? 1);
        if ($mode === 'fixed') {
            $discount = min($orderCoin, max(0.0, round($val, 2)));
        } else {
            $rate = ($val > 0 && $val < 1) ? $val : 1.0;
            $discount = round($orderCoin * (1.0 - $rate), 2);
        }
        $final = round(max(0.01, $orderCoin - $discount), 2);
        return [
            'ok'            => true,
            'cdk_id'        => (int) $cdk['id'],
            'final_coin'    => $final,
            'discount_coin' => $discount,
            'msg'           => '优惠码已应用',
        ];
    }

    /**
     * 订单支付成功后扣减折扣优惠码可用次数
     */
    public static function markCouponUsed(string $code, int $orderId, int $uid): void
    {
        $code = trim($code);
        if ($code === '') {
            return;
        }
        $db = Db::db();
        $tbl = Db::table('cdks');
        try {
            Db::beginTransaction();
            $cdk = Db::fetchRowForUpdate("SELECT * FROM `{$tbl}` WHERE `code` = " . Db::quote($code) . " FOR UPDATE");
            if (!is_array($cdk) || (int) $cdk['type'] !== self::TYPE_COUPON) {
                Db::rollBack();
                return;
            }
            $rule = json_decode((string) ($cdk['info'] ?? ''), true);
            if (!is_array($rule)) {
                $rule = ['max_uses' => 1, 'used_count' => 0];
            }
            $rule['used_count'] = max(0, (int) ($rule['used_count'] ?? 0)) + 1;
            $maxUses = max(1, (int) ($rule['max_uses'] ?? 1));
            $nextStatus = ($rule['used_count'] >= $maxUses) ? 1 : 0;

            $db->query(
                $db->update($tbl)
                    ->rows([
                        'info'      => json_encode($rule, JSON_UNESCAPED_UNICODE),
                        'status'    => $nextStatus,
                        'order_id'  => $orderId,
                        'used_uid'  => $uid,
                        'used_time' => Db::now(),
                    ])
                    ->where('id = ?', (int) $cdk['id'])
            );
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollBack();
        }
    }

    public static function exportUnused(int $type, int $limit = 100): array
    {
        $limit = max(1, min(2000, $limit));
        $db = Db::db();
        $select = $db->select('code')
            ->from(Db::table('cdks'))
            ->where('status = ?', 0)
            ->where('expiry_time > ?', Db::now())
            ->order('id', TypechoDb::SORT_DESC)
            ->limit($limit);
        if ($type > 0) {
            $select->where('type = ?', $type);
        }
        $rows = $db->fetchAll($select) ?: [];
        $codes = [];
        foreach ($rows as $r) {
            $codes[] = (string) $r['code'];
        }
        return $codes;
    }

    public static function listAdmin(array $filters, int $page = 1, int $pageSize = 20): array
    {
        $page = max(1, $page);
        $pageSize = max(1, min(100, $pageSize));
        $db = Db::db();
        $tbl = Db::table('cdks');

        $where = ['1=1'];
        $search = trim((string) ($filters['s'] ?? ''));
        if ($search !== '') {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
            $where[] = '`code` LIKE ' . Db::quote($like);
        }
        if (isset($filters['status']) && $filters['status'] !== '' && $filters['status'] !== 'all') {
            $where[] = '`status` = ' . (int) $filters['status'];
        }
        if (isset($filters['type']) && $filters['type'] !== '' && $filters['type'] !== 'all') {
            $where[] = '`type` = ' . (int) $filters['type'];
        }

        $allowedSort = ['id', 'type', 'amount', 'create_time', 'expiry_time', 'status'];
        $orderby = in_array((string) ($filters['orderby'] ?? 'id'), $allowedSort, true)
            ? (string) $filters['orderby']
            : 'id';
        $order = strtolower((string) ($filters['order'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';

        $whereSql = implode(' AND ', $where);
        $totalRow = $db->fetchRow("SELECT COUNT(`id`) AS cnt FROM `{$tbl}` WHERE {$whereSql}");
        $total = (int) ($totalRow['cnt'] ?? 0);
        $offset = ($page - 1) * $pageSize;
        $items = $db->fetchAll(
            "SELECT * FROM `{$tbl}` WHERE {$whereSql} ORDER BY `{$orderby}` {$order} LIMIT {$offset}, {$pageSize}"
        ) ?: [];

        return [
            'items' => $items,
            'total' => $total,
            'page'  => $page,
            'pages' => (int) ceil($total / $pageSize),
        ];
    }

    /**
     * 删除未使用或失效卡券（严格保护 status=1 已用卡密）
     */
    public static function deleteUnused(array $ids): int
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
        $tbl = Db::table('cdks');
        $in = implode(',', array_unique($clean));
        return (int) $db->query("DELETE FROM `{$tbl}` WHERE `status` <> 1 AND `id` IN ({$in})", TypechoDb::WRITE, TypechoDb::DELETE);
    }
}

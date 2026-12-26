<?php

namespace TypechoPlugin\WiShop\Gateways;

use TypechoPlugin\WiShop\Db;
use TypechoPlugin\WiShop\Services\OrderService;
use TypechoPlugin\WiShop\Services\PriceService;
use TypechoPlugin\WiShop\Services\WalletService;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 站内币余额支付网关（pay_type = 99）
 *
 * 严格使用事务行锁原子扣款，扣款后立即幂等履约。
 * 严格兼容 PHP 7.4。
 */
class BalanceGateway implements GatewayInterface
{
    public function getPayTypeId(): int
    {
        return OrderService::PAY_TYPE_BALANCE;
    }

    public function getCode(): string
    {
        return 'balance';
    }

    public function getLabel(): string
    {
        return (string) Db::setting('shop_coin_name', '金币') . '余额';
    }

    public function isEnabled(): bool
    {
        return (bool) Db::setting('is_site_coin_pay', true);
    }

    public function initiate(array $order, array $context = []): array
    {
        $tradeNo = (string) ($order['order_trade_no'] ?? '');
        $uid = (int) ($order['uid'] ?? 0);
        $orderType = (int) ($order['order_type'] ?? 0);

        if ($uid <= 0) {
            return ['ok' => false, 'method' => 'reload', 'trade_no' => $tradeNo, 'payload' => '', 'msg' => '请先登录后使用余额支付'];
        }
        if ($orderType === OrderService::ORDER_TYPE_RECHARGE) {
            return ['ok' => false, 'method' => 'reload', 'trade_no' => $tradeNo, 'payload' => '', 'msg' => '余额充值订单不支持使用余额支付'];
        }
        if ($orderType === OrderService::ORDER_TYPE_VIP && Db::setting('shop_vip_online_only', false)) {
            return ['ok' => false, 'method' => 'reload', 'trade_no' => $tradeNo, 'payload' => '', 'msg' => '站点已设置仅限在线支付开通 VIP'];
        }

        $payRmb = round((float) ($order['pay_price'] ?? 0), 2);
        $coinNeed = PriceService::convertAmount($payRmb, 'coin');
        if ($coinNeed <= 0) {
            return ['ok' => false, 'method' => 'reload', 'trade_no' => $tradeNo, 'payload' => '', 'msg' => '订单支付金额异常'];
        }

        try {
            Db::beginTransaction();
            $deduct = WalletService::changeBalance(
                $uid,
                $coinNeed,
                '-',
                'order_pay',
                $tradeNo,
                0,
                OrderService::orderTypeLabel($orderType) . '余额支付'
            );
            if (!$deduct['ok']) {
                Db::rollBack();
                return ['ok' => false, 'method' => 'reload', 'trade_no' => $tradeNo, 'payload' => '', 'msg' => $deduct['msg']];
            }

            $payTradeNo = 'BAL-' . Db::now() . '-' . random_int(1000, 9999);
            $done = OrderService::completeOrder($tradeNo, $payTradeNo, $payRmb, $uid);
            if (!$done['ok']) {
                Db::rollBack();
                return ['ok' => false, 'method' => 'reload', 'trade_no' => $tradeNo, 'payload' => '', 'msg' => $done['msg']];
            }

            Db::commit();
            return [
                'ok'       => true,
                'method'   => 'reload',
                'trade_no' => $tradeNo,
                'payload'  => OrderService::buildBackUrl($order),
                'msg'      => '余额支付成功',
            ];
        } catch (\Throwable $e) {
            Db::rollBack();
            return ['ok' => false, 'method' => 'reload', 'trade_no' => $tradeNo, 'payload' => '', 'msg' => '余额支付失败：' . $e->getMessage()];
        }
    }

    public function verifyCallback(array $params, string $rawBody = '', string $action = 'notify'): array
    {
        return ['ok' => false, 'trade_no' => '', 'pay_trade_no' => '', 'paid_amount' => null, 'ack' => 'invalid', 'msg' => '余额支付无外部回调'];
    }
}

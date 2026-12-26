<?php

namespace TypechoPlugin\WiShop\Gateways;

use TypechoPlugin\WiShop\Db;
use TypechoPlugin\WiShop\Services\OrderService;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * USDT (TRC20) 支付网关（pay_type = 100）
 *
 * 支持收款地址二维码展示 + 可选 TronGrid 主网自动查链对账 + 后台手动补单兜底。
 * 严格兼容 PHP 7.4。
 */
class UsdtTrc20Gateway implements GatewayInterface
{
    private const TRON_USDT_CONTRACT = 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t';

    public function getPayTypeId(): int
    {
        return OrderService::PAY_TYPE_USDT;
    }

    public function getCode(): string
    {
        return 'usdt_trc20';
    }

    public function getLabel(): string
    {
        return 'USDT (TRC20)';
    }

    public function isEnabled(): bool
    {
        return (bool) Db::setting('is_trc20_usdt_pay', false)
            && trim((string) Db::setting('usdt_address', '')) !== '';
    }

    public function initiate(array $order, array $context = []): array
    {
        $tradeNo = (string) $order['order_trade_no'];
        $address = trim((string) Db::setting('usdt_address', ''));
        $rates = max(0.0001, (float) Db::setting('usdt_rates', 0.14));
        $usdtAmount = number_format((float) $order['pay_price'] * $rates, 3, '.', '');

        $title = 'USDT-TRC20 精确转账 ' . $usdtAmount . ' USDT';
        $desc = '请务必通过 TRC20 网络精确转账 ' . $usdtAmount . ' USDT 至下方地址；转账后请等待 10-30 秒勿关闭窗口。';
        $html = GatewayManager::renderQrPopupHtml($title, $address, $desc, $address);
        return [
            'ok'       => true,
            'method'   => 'popup',
            'trade_no' => $tradeNo,
            'payload'  => $html,
            'msg'      => '请使用 TRC20 钱包扫码或复制地址转账',
        ];
    }

    public function verifyCallback(array $params, string $rawBody = '', string $action = 'notify'): array
    {
        return ['ok' => false, 'trade_no' => '', 'pay_trade_no' => '', 'paid_amount' => null, 'ack' => 'ok', 'msg' => 'USDT 走自动查链或后台补单'];
    }

    /**
     * 轮询检查 TronGrid TRC20 交易记录，命中时间窗 + 收款地址 + 精确金额（usdt * 1e6）即自动履约
     */
    public static function autoCheckOrder(array $order): bool
    {
        if (
            (int) ($order['pay_type'] ?? 0) !== OrderService::PAY_TYPE_USDT
            || (int) ($order['pay_status'] ?? 0) !== OrderService::STATUS_UNPAID
            || !Db::setting('is_trc20_usdt_pay', false)
            || !Db::setting('usdt_auto_check', false)
        ) {
            return false;
        }

        $address = trim((string) Db::setting('usdt_address', ''));
        if ($address === '') {
            return false;
        }
        $rates = max(0.0001, (float) Db::setting('usdt_rates', 0.14));
        $expectedMicro = (int) round((float) number_format((float) $order['pay_price'] * $rates, 3, '.', '') * 1000000);
        if ($expectedMicro <= 0) {
            return false;
        }

        $minMs = max(0, ((int) $order['create_time'] - 30)) * 1000;
        $maxMs = (Db::now() + 60) * 1000;
        $url = 'https://api.trongrid.io/v1/accounts/' . rawurlencode($address)
             . '/transactions/trc20?limit=50&only_confirmed=true&contract_address=' . self::TRON_USDT_CONTRACT
             . '&min_timestamp=' . $minMs . '&max_timestamp=' . $maxMs;

        $resp = GatewayManager::httpRequest($url, [], ['Accept: application/json'], false, 8);
        if (!$resp['ok']) {
            return false;
        }
        $data = json_decode($resp['body'], true);
        if (!is_array($data) || empty($data['data']) || !is_array($data['data'])) {
            return false;
        }

        foreach ($data['data'] as $tx) {
            if (!is_array($tx)) {
                continue;
            }
            $to = (string) ($tx['to'] ?? '');
            $val = (int) ($tx['value'] ?? 0);
            if ($to === $address && $val === $expectedMicro) {
                $txHash = trim((string) ($tx['transaction_id'] ?? ('from-' . ($tx['from'] ?? Db::now()))));
                $done = OrderService::completeOrder((string) $order['order_trade_no'], $txHash, (float) $order['pay_price'], 0);
                return !empty($done['ok']);
            }
        }
        return false;
    }
}

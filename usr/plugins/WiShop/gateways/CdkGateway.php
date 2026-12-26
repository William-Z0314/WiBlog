<?php

namespace TypechoPlugin\WiShop\Gateways;

use TypechoPlugin\WiShop\Db;
use TypechoPlugin\WiShop\Services\CdkService;
use TypechoPlugin\WiShop\Services\OrderService;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 卡密 CDK 兑换通道（pay_type = 88）
 *
 * 严格兼容 PHP 7.4。
 */
class CdkGateway implements GatewayInterface
{
    public function getPayTypeId(): int
    {
        return OrderService::PAY_TYPE_CDK;
    }

    public function getCode(): string
    {
        return 'cdk';
    }

    public function getLabel(): string
    {
        return '卡密兑换';
    }

    public function isEnabled(): bool
    {
        return (bool) Db::setting('is_site_cdk_pay', true);
    }

    public function initiate(array $order, array $context = []): array
    {
        $uid = (int) ($order['uid'] ?? 0);
        $code = trim((string) ($context['cdk_code'] ?? ''));
        $ip = (string) ($context['ip'] ?? '');
        $res = CdkService::redeem($uid, $code, $ip);
        return [
            'ok'       => (bool) $res['ok'],
            'method'   => 'reload',
            'trade_no' => (string) ($order['order_trade_no'] ?? ''),
            'payload'  => '',
            'msg'      => (string) ($res['msg'] ?? ''),
        ];
    }

    public function verifyCallback(array $params, string $rawBody = '', string $action = 'notify'): array
    {
        return ['ok' => false, 'trade_no' => '', 'pay_trade_no' => '', 'paid_amount' => null, 'ack' => 'invalid', 'msg' => '卡密无外部回调'];
    }
}

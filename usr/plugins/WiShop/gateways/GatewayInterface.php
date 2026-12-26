<?php

namespace TypechoPlugin\WiShop\Gateways;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * WiShop 统一支付网关接口
 *
 * 严格兼容 PHP 7.4。
 */
interface GatewayInterface
{
    /** 支付方式数字 ID（对应 OrderService::PAY_TYPE_*） */
    public function getPayTypeId(): int;

    /** 网关短标识（alipay/wechat/hpj_wx/epay_ali/balance/...） */
    public function getCode(): string;

    /** 前台展示名称 */
    public function getLabel(): string;

    /** 是否已在设置中开启且关键参数已就绪 */
    public function isEnabled(): bool;

    /**
     * 发起支付请求
     * 返回：['ok'=>bool, 'method'=>'popup'|'url'|'reload', 'trade_no'=>string, 'payload'=>string, 'msg'=>string]
     */
    public function initiate(array $order, array $context = []): array;

    /**
     * 校验异步/同步回调请求
     * 返回：['ok'=>bool, 'trade_no'=>string, 'pay_trade_no'=>string, 'paid_amount'=>?float, 'ack'=>string, 'msg'=>string]
     */
    public function verifyCallback(array $params, string $rawBody = '', string $action = 'notify'): array;
}

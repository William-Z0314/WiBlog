<?php

namespace TypechoPlugin\WiShop\Gateways;

use TypechoPlugin\WiShop\Db;
use TypechoPlugin\WiShop\Services\OrderService;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * PayPal 国际支付网关（pay_type = 55，NVP Express Checkout，零外部 SDK）
 *
 * 严格兼容 PHP 7.4。
 */
class PaypalGateway implements GatewayInterface
{
    public function getPayTypeId(): int
    {
        return OrderService::PAY_TYPE_PAYPAL;
    }

    public function getCode(): string
    {
        return 'paypal';
    }

    public function getLabel(): string
    {
        return 'PayPal';
    }

    public function isEnabled(): bool
    {
        return (bool) Db::setting('is_paypal', false)
            && trim((string) Db::setting('paypal_username', '')) !== ''
            && trim((string) Db::setting('paypal_password', '')) !== ''
            && trim((string) Db::setting('paypal_signature', '')) !== '';
    }

    public function initiate(array $order, array $context = []): array
    {
        $tradeNo = (string) $order['order_trade_no'];
        $rate = max(0.0001, (float) Db::setting('paypal_rates', 0.14));
        $currency = strtoupper(trim((string) Db::setting('paypal_currency', 'USD'))) ?: 'USD';
        $amt = number_format(max(0.01, round((float) $order['pay_price'] * $rate, 2)), 2, '.', '');

        $nvp = [
            'METHOD'                           => 'SetExpressCheckout',
            'VERSION'                          => '124.0',
            'USER'                             => trim((string) Db::setting('paypal_username', '')),
            'PWD'                              => trim((string) Db::setting('paypal_password', '')),
            'SIGNATURE'                        => trim((string) Db::setting('paypal_signature', '')),
            'PAYMENTREQUEST_0_PAYMENTACTION'   => 'Sale',
            'PAYMENTREQUEST_0_AMT'             => $amt,
            'PAYMENTREQUEST_0_CURRENCYCODE'    => $currency,
            'PAYMENTREQUEST_0_INVNUM'          => $tradeNo,
            'PAYMENTREQUEST_0_DESC'            => (string) Db::setting('shop_order_title', '商城自助购买'),
            'RETURNURL'                        => GatewayManager::callbackUrl('paypal', 'return'),
            'CANCELURL'                        => OrderService::buildBackUrl($order),
            'NOSHIPPING'                       => '1',
        ];

        $resp = GatewayManager::httpRequest($this->nvpEndpoint(), $nvp);
        if (!$resp['ok']) {
            return ['ok' => false, 'method' => 'url', 'trade_no' => $tradeNo, 'payload' => '', 'msg' => 'PayPal 接口请求失败：' . $resp['error']];
        }
        $parsed = [];
        parse_str($resp['body'], $parsed);
        $ack = strtoupper((string) ($parsed['ACK'] ?? ''));
        if (($ack !== 'SUCCESS' && $ack !== 'SUCCESSWITHWARNING') || empty($parsed['TOKEN'])) {
            $err = (string) ($parsed['L_LONGMESSAGE0'] ?? '初始化 PayPal 支付失败');
            return ['ok' => false, 'method' => 'url', 'trade_no' => $tradeNo, 'payload' => '', 'msg' => 'PayPal：' . $err];
        }

        $checkoutUrl = $this->checkoutBaseUrl() . '?cmd=_express-checkout&token=' . rawurlencode((string) $parsed['TOKEN']);
        return ['ok' => true, 'method' => 'url', 'trade_no' => $tradeNo, 'payload' => $checkoutUrl, 'msg' => '正在跳转 PayPal'];
    }

    public function verifyCallback(array $params, string $rawBody = '', string $action = 'return'): array
    {
        $token = trim((string) ($params['token'] ?? ''));
        $payerId = trim((string) ($params['PayerID'] ?? ''));
        if ($token === '' || $payerId === '') {
            return ['ok' => false, 'trade_no' => '', 'pay_trade_no' => '', 'paid_amount' => null, 'ack' => 'fail', 'msg' => '缺少 PayPal token/PayerID'];
        }

        $baseAuth = [
            'VERSION'   => '124.0',
            'USER'      => trim((string) Db::setting('paypal_username', '')),
            'PWD'       => trim((string) Db::setting('paypal_password', '')),
            'SIGNATURE' => trim((string) Db::setting('paypal_signature', '')),
            'TOKEN'     => $token,
        ];

        // 1. 拉取详情获取 INVNUM 与金额
        $detailsResp = GatewayManager::httpRequest($this->nvpEndpoint(), array_merge($baseAuth, ['METHOD' => 'GetExpressCheckoutDetails']));
        if (!$detailsResp['ok']) {
            return ['ok' => false, 'trade_no' => '', 'pay_trade_no' => '', 'paid_amount' => null, 'ack' => 'fail', 'msg' => '获取 PayPal 订单详情失败'];
        }
        $details = [];
        parse_str($detailsResp['body'], $details);
        $tradeNo = trim((string) ($details['PAYMENTREQUEST_0_INVNUM'] ?? ($details['INVNUM'] ?? '')));
        $amt = (string) ($details['PAYMENTREQUEST_0_AMT'] ?? ($details['AMT'] ?? '0'));
        $currency = (string) ($details['PAYMENTREQUEST_0_CURRENCYCODE'] ?? Db::setting('paypal_currency', 'USD'));

        if ($tradeNo === '') {
            return ['ok' => false, 'trade_no' => '', 'pay_trade_no' => '', 'paid_amount' => null, 'ack' => 'fail', 'msg' => 'PayPal 订单号缺失'];
        }

        // 2. 执行扣款确认
        $doResp = GatewayManager::httpRequest($this->nvpEndpoint(), array_merge($baseAuth, [
            'METHOD'                         => 'DoExpressCheckoutPayment',
            'PAYERID'                        => $payerId,
            'PAYMENTREQUEST_0_PAYMENTACTION' => 'Sale',
            'PAYMENTREQUEST_0_AMT'           => $amt,
            'PAYMENTREQUEST_0_CURRENCYCODE'  => $currency,
        ]));
        if (!$doResp['ok']) {
            return ['ok' => false, 'trade_no' => $tradeNo, 'pay_trade_no' => '', 'paid_amount' => null, 'ack' => 'fail', 'msg' => 'PayPal 确认扣款失败'];
        }
        $final = [];
        parse_str($doResp['body'], $final);
        $ack = strtoupper((string) ($final['ACK'] ?? ''));
        if ($ack !== 'SUCCESS' && $ack !== 'SUCCESSWITHWARNING') {
            return ['ok' => false, 'trade_no' => $tradeNo, 'pay_trade_no' => '', 'paid_amount' => null, 'ack' => 'fail', 'msg' => (string) ($final['L_LONGMESSAGE0'] ?? '扣款未成功')];
        }

        $txId = trim((string) ($final['PAYMENTINFO_0_TRANSACTIONID'] ?? ($final['TRANSACTIONID'] ?? ('PP-' . Db::now()))));
        return [
            'ok'           => true,
            'trade_no'     => $tradeNo,
            'pay_trade_no' => $txId,
            'paid_amount'  => null, // 结算货币已按汇率折算，此处以本地订单额为准
            'ack'          => 'success',
            'msg'          => 'ok',
        ];
    }

    private function nvpEndpoint(): string
    {
        return Db::setting('paypal_debug', false)
            ? 'https://api-3t.sandbox.paypal.com/nvp'
            : 'https://api-3t.paypal.com/nvp';
    }

    private function checkoutBaseUrl(): string
    {
        return Db::setting('paypal_debug', false)
            ? 'https://www.sandbox.paypal.com/cgi-bin/webscr'
            : 'https://www.paypal.com/cgi-bin/webscr';
    }
}

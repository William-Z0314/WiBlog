<?php

namespace TypechoPlugin\WiShop\Gateways;

use TypechoPlugin\WiShop\Db;
use TypechoPlugin\WiShop\Services\OrderService;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 支付宝官方企业支付网关（pay_type = 1，原生 OpenSSL RSA2 签名/验签，零外部 SDK）
 *
 * 支持电脑网站支付（web）、手机网站支付（wap）与当面付扫码（qr）。
 * 严格兼容 PHP 7.4。
 */
class AlipayGateway implements GatewayInterface
{
    private const GATEWAY_URL = 'https://openapi.alipay.com/gateway.do';

    public function getPayTypeId(): int
    {
        return OrderService::PAY_TYPE_ALIPAY;
    }

    public function getCode(): string
    {
        return 'alipay';
    }

    public function getLabel(): string
    {
        return '支付宝';
    }

    public function isEnabled(): bool
    {
        return (bool) Db::setting('is_alipay', false)
            && trim((string) Db::setting('alipay_appid', '')) !== ''
            && trim((string) Db::setting('alipay_private_key', '')) !== '';
    }

    public function initiate(array $order, array $context = []): array
    {
        $tradeNo = (string) $order['order_trade_no'];
        $amount = number_format((float) $order['pay_price'], 2, '.', '');
        $subject = (string) Db::setting('shop_order_title', '商城自助购买');
        $apiType = (string) Db::setting('alipay_api_type', 'web');
        $isMobile = !empty($context['is_mobile']) && (bool) Db::setting('alipay_is_mobile', false);

        if ($apiType === 'qr') {
            $biz = [
                'out_trade_no' => $tradeNo,
                'total_amount' => $amount,
                'subject'      => $subject,
            ];
            $params = $this->buildSignedParams('alipay.trade.precreate', $biz, false);
            $resp = GatewayManager::httpRequest(self::GATEWAY_URL . '?charset=utf-8', $params);
            if (!$resp['ok']) {
                return ['ok' => false, 'method' => 'popup', 'trade_no' => $tradeNo, 'payload' => '', 'msg' => '支付宝当面付请求失败：' . $resp['error']];
            }
            $data = json_decode($resp['body'], true);
            $node = is_array($data) ? ($data['alipay_trade_precreate_response'] ?? []) : [];
            if (($node['code'] ?? '') !== '10000' || empty($node['qr_code'])) {
                $err = (string) ($node['sub_msg'] ?? ($node['msg'] ?? '生成二维码失败'));
                return ['ok' => false, 'method' => 'popup', 'trade_no' => $tradeNo, 'payload' => '', 'msg' => '支付宝：' . $err];
            }
            $html = GatewayManager::renderQrPopupHtml('支付宝扫码支付 ￥' . $amount, (string) $node['qr_code']);
            return ['ok' => true, 'method' => 'popup', 'trade_no' => $tradeNo, 'payload' => $html, 'msg' => '请使用支付宝扫码支付'];
        }

        $method = $isMobile ? 'alipay.trade.wap.pay' : 'alipay.trade.page.pay';
        $biz = [
            'out_trade_no' => $tradeNo,
            'product_code' => $isMobile ? 'QUICK_WAP_WAY' : 'FAST_INSTANT_TRADE_PAY',
            'total_amount' => $amount,
            'subject'      => $subject,
        ];
        $params = $this->buildSignedParams($method, $biz, true);
        if (empty($params['sign'])) {
            return ['ok' => false, 'method' => 'url', 'trade_no' => $tradeNo, 'payload' => '', 'msg' => '支付宝应用私钥格式错误，RSA2 签名失败'];
        }
        $url = self::GATEWAY_URL . '?' . http_build_query($params);
        return ['ok' => true, 'method' => 'url', 'trade_no' => $tradeNo, 'payload' => $url, 'msg' => '正在跳转支付宝收银台'];
    }

    public function verifyCallback(array $params, string $rawBody = '', string $action = 'notify'): array
    {
        $sign = (string) ($params['sign'] ?? '');
        if ($sign === '' || !$this->verifyRsa2($params, $sign)) {
            return ['ok' => false, 'trade_no' => '', 'pay_trade_no' => '', 'paid_amount' => null, 'ack' => 'fail', 'msg' => 'RSA2 验签失败'];
        }
        $tradeNo = trim((string) ($params['out_trade_no'] ?? ''));
        $payTradeNo = trim((string) ($params['trade_no'] ?? ''));
        $paidAmount = isset($params['total_amount']) ? (float) $params['total_amount'] : null;

        if ($action === 'notify') {
            $status = (string) ($params['trade_status'] ?? '');
            if (!in_array($status, ['TRADE_SUCCESS', 'TRADE_FINISHED'], true)) {
                return ['ok' => false, 'trade_no' => $tradeNo, 'pay_trade_no' => $payTradeNo, 'paid_amount' => $paidAmount, 'ack' => 'success', 'msg' => '非支付成功状态'];
            }
        }
        return [
            'ok'           => ($tradeNo !== ''),
            'trade_no'     => $tradeNo,
            'pay_trade_no' => $payTradeNo ?: ('ALI-' . Db::now()),
            'paid_amount'  => $paidAmount,
            'ack'          => 'success',
            'msg'          => 'ok',
        ];
    }

    private function buildSignedParams(string $method, array $bizContent, bool $withReturnUrl): array
    {
        $params = [
            'app_id'      => trim((string) Db::setting('alipay_appid', '')),
            'method'      => $method,
            'format'      => 'JSON',
            'charset'     => 'utf-8',
            'sign_type'   => 'RSA2',
            'timestamp'   => Db::formatDate(Db::now(), 'Y-m-d H:i:s'),
            'version'     => '1.0',
            'notify_url'  => GatewayManager::callbackUrl('alipay', 'notify'),
            'biz_content' => (string) json_encode($bizContent, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
        if ($withReturnUrl) {
            $params['return_url'] = GatewayManager::callbackUrl('alipay', 'return');
        }
        $signStr = $this->buildSignString($params);
        $pem = $this->formatPem((string) Db::setting('alipay_private_key', ''), 'RSA PRIVATE KEY');
        $keyRes = @openssl_pkey_get_private($pem);
        if ($keyRes === false) {
            return $params;
        }
        $sig = '';
        if (openssl_sign($signStr, $sig, $keyRes, OPENSSL_ALGO_SHA256)) {
            $params['sign'] = base64_encode($sig);
        }
        return $params;
    }

    private function verifyRsa2(array $params, string $sign): bool
    {
        $filtered = $params;
        unset($filtered['sign'], $filtered['sign_type']);
        $signStr = $this->buildSignString($filtered);
        $pem = $this->formatPem((string) Db::setting('alipay_public_key', ''), 'PUBLIC KEY');
        $pubRes = @openssl_pkey_get_public($pem);
        if ($pubRes === false) {
            return false;
        }
        $decoded = base64_decode($sign, true);
        if ($decoded === false) {
            return false;
        }
        return openssl_verify($signStr, $decoded, $pubRes, OPENSSL_ALGO_SHA256) === 1;
    }

    private function buildSignString(array $params): string
    {
        ksort($params);
        $pairs = [];
        foreach ($params as $k => $v) {
            if ($v === '' || $v === null || is_array($v)) {
                continue;
            }
            $pairs[] = $k . '=' . $v;
        }
        return implode('&', $pairs);
    }

    private function formatPem(string $raw, string $type): string
    {
        $raw = trim($raw);
        if (strpos($raw, '-----BEGIN') !== false) {
            return $raw;
        }
        $clean = preg_replace('/\s+/', '', $raw);
        return "-----BEGIN {$type}-----\n" . wordwrap((string) $clean, 64, "\n", true) . "\n-----END {$type}-----";
    }
}

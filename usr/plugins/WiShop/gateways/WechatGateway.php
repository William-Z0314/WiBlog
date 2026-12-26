<?php

namespace TypechoPlugin\WiShop\Gateways;

use TypechoPlugin\WiShop\Db;
use TypechoPlugin\WiShop\Services\OrderService;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 微信官方企业支付网关（pay_type = 2，v2 UnifiedOrder Native/MWEB + XML MD5 验签，零外部 SDK）
 *
 * 严格兼容 PHP 7.4。
 */
class WechatGateway implements GatewayInterface
{
    private const UNIFIED_ORDER_URL = 'https://api.mch.weixin.qq.com/pay/unifiedorder';

    public function getPayTypeId(): int
    {
        return OrderService::PAY_TYPE_WECHAT;
    }

    public function getCode(): string
    {
        return 'wechat';
    }

    public function getLabel(): string
    {
        return '微信支付';
    }

    public function isEnabled(): bool
    {
        return (bool) Db::setting('is_weixinpay', false)
            && trim((string) Db::setting('wechat_mch_id', '')) !== ''
            && trim((string) Db::setting('wechat_appid', '')) !== ''
            && trim((string) Db::setting('wechat_api_key', '')) !== '';
    }

    public function initiate(array $order, array $context = []): array
    {
        $tradeNo = (string) $order['order_trade_no'];
        $payPrice = round((float) $order['pay_price'], 2);
        $totalFee = (int) round($payPrice * 100);
        $isMobile = !empty($context['is_mobile']) && (bool) Db::setting('wechat_is_mobile', false);
        $tradeType = $isMobile ? 'MWEB' : 'NATIVE';

        $params = [
            'appid'            => trim((string) Db::setting('wechat_appid', '')),
            'mch_id'           => trim((string) Db::setting('wechat_mch_id', '')),
            'nonce_str'        => bin2hex(random_bytes(16)),
            'body'             => (string) Db::setting('shop_order_title', '商城自助购买'),
            'out_trade_no'     => $tradeNo,
            'total_fee'        => $totalFee,
            'spbill_create_ip' => (string) ($context['ip'] ?? '127.0.0.1'),
            'notify_url'       => GatewayManager::callbackUrl('weixinpay', 'notify'),
            'trade_type'       => $tradeType,
        ];
        $params['sign'] = $this->signMd5($params);

        $xml = $this->toXml($params);
        $resp = $this->postXml(self::UNIFIED_ORDER_URL, $xml);
        if (!$resp['ok']) {
            return ['ok' => false, 'method' => 'popup', 'trade_no' => $tradeNo, 'payload' => '', 'msg' => '微信统一下单失败：' . $resp['error']];
        }
        $res = $this->parseXml($resp['body']);
        if (($res['return_code'] ?? '') !== 'SUCCESS' || ($res['result_code'] ?? '') !== 'SUCCESS') {
            $err = (string) ($res['err_code_des'] ?? ($res['return_msg'] ?? '下单失败'));
            return ['ok' => false, 'method' => 'popup', 'trade_no' => $tradeNo, 'payload' => '', 'msg' => '微信支付：' . $err];
        }

        if ($tradeType === 'MWEB' && !empty($res['mweb_url'])) {
            $redirect = (string) $res['mweb_url'] . '&redirect_url=' . rawurlencode(GatewayManager::callbackUrl('weixinpay', 'return') . '?out_trade_no=' . rawurlencode($tradeNo));
            return ['ok' => true, 'method' => 'url', 'trade_no' => $tradeNo, 'payload' => $redirect, 'msg' => '正在唤起微信支付'];
        }
        if (!empty($res['code_url'])) {
            $html = GatewayManager::renderQrPopupHtml('微信扫码支付 ￥' . number_format($payPrice, 2, '.', ''), (string) $res['code_url']);
            return ['ok' => true, 'method' => 'popup', 'trade_no' => $tradeNo, 'payload' => $html, 'msg' => '请使用微信扫码支付'];
        }
        return ['ok' => false, 'method' => 'popup', 'trade_no' => $tradeNo, 'payload' => '', 'msg' => '未获取到微信支付链接'];
    }

    public function verifyCallback(array $params, string $rawBody = '', string $action = 'notify'): array
    {
        $failAck = '<xml><return_code><![CDATA[FAIL]]></return_code><return_msg><![CDATA[SIGN_ERR]]></return_msg></xml>';
        $okAck = '<xml><return_code><![CDATA[SUCCESS]]></return_code><return_msg><![CDATA[OK]]></return_msg></xml>';

        if ($action === 'return') {
            $tradeNo = trim((string) ($params['out_trade_no'] ?? ''));
            return ['ok' => false, 'trade_no' => $tradeNo, 'pay_trade_no' => '', 'paid_amount' => null, 'ack' => '', 'msg' => 'return_only'];
        }

        $data = $this->parseXml($rawBody);
        if (empty($data) || ($data['return_code'] ?? '') !== 'SUCCESS' || ($data['result_code'] ?? '') !== 'SUCCESS') {
            return ['ok' => false, 'trade_no' => '', 'pay_trade_no' => '', 'paid_amount' => null, 'ack' => $failAck, 'msg' => '回调状态非成功'];
        }
        $sign = (string) ($data['sign'] ?? '');
        if ($sign === '' || !hash_equals($this->signMd5($data), $sign)) {
            return ['ok' => false, 'trade_no' => '', 'pay_trade_no' => '', 'paid_amount' => null, 'ack' => $failAck, 'msg' => '微信签名验证失败'];
        }

        $tradeNo = trim((string) ($data['out_trade_no'] ?? ''));
        $txId = trim((string) ($data['transaction_id'] ?? ''));
        $paidAmount = isset($data['total_fee']) ? round(((int) $data['total_fee']) / 100, 2) : null;
        return [
            'ok'           => ($tradeNo !== ''),
            'trade_no'     => $tradeNo,
            'pay_trade_no' => $txId ?: ('WX-' . Db::now()),
            'paid_amount'  => $paidAmount,
            'ack'          => $okAck,
            'msg'          => 'ok',
        ];
    }

    private function signMd5(array $params): string
    {
        unset($params['sign']);
        ksort($params);
        $pairs = [];
        foreach ($params as $k => $v) {
            if ($v === '' || $v === null) {
                continue;
            }
            $pairs[] = $k . '=' . $v;
        }
        $str = implode('&', $pairs) . '&key=' . trim((string) Db::setting('wechat_api_key', ''));
        return strtoupper(md5($str));
    }

    private function toXml(array $data): string
    {
        $xml = '<xml>';
        foreach ($data as $k => $v) {
            if (is_numeric($v)) {
                $xml .= "<{$k}>{$v}</{$k}>";
            } else {
                $safe = str_replace(']]>', ']]]]><![CDATA[>', (string) $v);
                $xml .= "<{$k}><![CDATA[{$safe}]]></{$k}>";
            }
        }
        return $xml . '</xml>';
    }

    private function parseXml(string $xml): array
    {
        if (trim($xml) === '') {
            return [];
        }
        $prev = libxml_disable_entity_loader(true);
        $obj = @simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA);
        libxml_disable_entity_loader($prev);
        if ($obj === false) {
            return [];
        }
        $arr = json_decode((string) json_encode($obj), true);
        return is_array($arr) ? $arr : [];
    }

    private function postXml(string $url, string $xml): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'body' => '', 'error' => 'cURL 未启用'];
        }
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $xml);
        curl_setopt($ch, CURLOPT_TIMEOUT, 12);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/xml; charset=utf-8']);
        $body = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        return ['ok' => ($body !== false), 'body' => is_string($body) ? $body : '', 'error' => $err];
    }
}

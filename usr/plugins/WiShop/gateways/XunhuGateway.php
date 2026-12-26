<?php

namespace TypechoPlugin\WiShop\Gateways;

use TypechoPlugin\WiShop\Db;
use TypechoPlugin\WiShop\Services\OrderService;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 迅虎支付网关（支付宝 pay_type=21 / 微信 pay_type=22）
 *
 * 严格兼容 PHP 7.4。
 */
class XunhuGateway implements GatewayInterface
{
    /** @var string 'alipay'|'wechat' */
    private $channel;

    public function __construct(string $channel = 'wechat')
    {
        $this->channel = ($channel === 'alipay') ? 'alipay' : 'wechat';
    }

    public function getPayTypeId(): int
    {
        return ($this->channel === 'alipay') ? OrderService::PAY_TYPE_XH_ALI : OrderService::PAY_TYPE_XH_WX;
    }

    public function getCode(): string
    {
        return 'xh_' . $this->channel;
    }

    public function getLabel(): string
    {
        return ($this->channel === 'alipay') ? '支付宝' : '微信支付';
    }

    public function isEnabled(): bool
    {
        $cfg = $this->config();
        return $cfg['enabled'] && $cfg['mchid'] !== '' && $cfg['key'] !== '' && $cfg['api_url'] !== '';
    }

    public function initiate(array $order, array $context = []): array
    {
        $cfg = $this->config();
        $tradeNo = (string) $order['order_trade_no'];
        $payPrice = round((float) $order['pay_price'], 2);
        $totalFee = (int) round($payPrice * 100);
        $notifyAction = ($this->channel === 'alipay') ? 'notify_ali' : 'notify_wx';

        $params = [
            'mchid'        => $cfg['mchid'],
            'out_trade_no' => $tradeNo,
            'total_fee'    => $totalFee,
            'body'         => (string) Db::setting('shop_order_title', '商城自助购买'),
            'notify_url'   => GatewayManager::callbackUrl('xhpay', $notifyAction),
            'type'         => ($this->channel === 'alipay') ? 'alipay' : 'wechat',
            'nonce_str'    => bin2hex(random_bytes(8)),
        ];
        $params['sign'] = $this->signMd5($params, $cfg['key']);

        $resp = GatewayManager::httpRequest($cfg['api_url'], $params, [], true);
        if (!$resp['ok']) {
            return ['ok' => false, 'method' => 'popup', 'trade_no' => $tradeNo, 'payload' => '', 'msg' => '迅虎下单请求失败：' . $resp['error']];
        }
        $data = json_decode($resp['body'], true);
        if (!is_array($data) || ($data['return_code'] ?? '') !== 'SUCCESS') {
            return ['ok' => false, 'method' => 'popup', 'trade_no' => $tradeNo, 'payload' => '', 'msg' => '迅虎支付：' . (string) ($data['err_msg'] ?? ($data['msg'] ?? '下单失败'))];
        }

        if (!empty($data['h5'])) {
            return ['ok' => true, 'method' => 'url', 'trade_no' => $tradeNo, 'payload' => (string) $data['h5'], 'msg' => '正在跳转支付'];
        }
        $qr = (string) ($data['code_url'] ?? ($data['qrcode'] ?? ''));
        if ($qr === '') {
            return ['ok' => false, 'method' => 'popup', 'trade_no' => $tradeNo, 'payload' => '', 'msg' => '未返回迅虎支付二维码'];
        }
        $html = GatewayManager::renderQrPopupHtml($this->getLabel() . '扫码支付 ￥' . number_format($payPrice, 2, '.', ''), $qr);
        return ['ok' => true, 'method' => 'popup', 'trade_no' => $tradeNo, 'payload' => $html, 'msg' => '请扫码完成支付'];
    }

    public function verifyCallback(array $params, string $rawBody = '', string $action = 'notify_wx'): array
    {
        if ($action === 'return') {
            return ['ok' => false, 'trade_no' => trim((string) ($params['out_trade_no'] ?? '')), 'pay_trade_no' => '', 'paid_amount' => null, 'ack' => '', 'msg' => 'return_only'];
        }
        $cfg = $this->config();
        $data = json_decode($rawBody, true);
        if (!is_array($data)) {
            $data = $params;
        }
        $sign = (string) ($data['sign'] ?? '');
        if ($sign === '' || !hash_equals($this->signMd5($data, $cfg['key']), strtoupper($sign))) {
            return ['ok' => false, 'trade_no' => '', 'pay_trade_no' => '', 'paid_amount' => null, 'ack' => 'fail', 'msg' => '签名验证失败'];
        }
        if (($data['return_code'] ?? '') !== 'SUCCESS') {
            return ['ok' => false, 'trade_no' => '', 'pay_trade_no' => '', 'paid_amount' => null, 'ack' => 'fail', 'msg' => '非支付成功回调'];
        }
        $tradeNo = trim((string) ($data['out_trade_no'] ?? ''));
        $txId = trim((string) ($data['transaction_id'] ?? ($data['order_id'] ?? '')));
        $paid = isset($data['total_fee']) ? round(((int) $data['total_fee']) / 100, 2) : null;
        return [
            'ok'           => ($tradeNo !== ''),
            'trade_no'     => $tradeNo,
            'pay_trade_no' => $txId ?: ('XH-' . Db::now()),
            'paid_amount'  => $paid,
            'ack'          => 'success',
            'msg'          => 'ok',
        ];
    }

    private function config(): array
    {
        if ($this->channel === 'alipay') {
            return [
                'enabled' => (bool) Db::setting('is_xunhupay_alipay', false),
                'mchid'   => trim((string) Db::setting('xh_ali_mchid', '')),
                'key'     => trim((string) Db::setting('xh_ali_key', '')),
                'api_url' => trim((string) Db::setting('xh_ali_api_url', '')),
            ];
        }
        return [
            'enabled' => (bool) Db::setting('is_xunhupay_weixin', false),
            'mchid'   => trim((string) Db::setting('xh_wx_mchid', '')),
            'key'     => trim((string) Db::setting('xh_wx_key', '')),
            'api_url' => trim((string) Db::setting('xh_wx_api_url', '')),
        ];
    }

    private function signMd5(array $params, string $key): string
    {
        unset($params['sign']);
        ksort($params);
        $pairs = [];
        foreach ($params as $k => $v) {
            if ($v === '' || $v === null || is_array($v)) {
                continue;
            }
            $pairs[] = $k . '=' . $v;
        }
        return strtoupper(md5(implode('&', $pairs) . '&key=' . $key));
    }
}

<?php

namespace TypechoPlugin\WiShop\Gateways;

use TypechoPlugin\WiShop\Db;
use TypechoPlugin\WiShop\Services\OrderService;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 虎皮椒 V3 支付网关（支付宝 pay_type=11 / 微信 pay_type=12）
 *
 * 严格兼容 PHP 7.4。
 */
class HupijiaoGateway implements GatewayInterface
{
    /** @var string 'alipay'|'wechat' */
    private $channel;

    public function __construct(string $channel = 'wechat')
    {
        $this->channel = ($channel === 'alipay') ? 'alipay' : 'wechat';
    }

    public function getPayTypeId(): int
    {
        return ($this->channel === 'alipay') ? OrderService::PAY_TYPE_HPJ_ALI : OrderService::PAY_TYPE_HPJ_WX;
    }

    public function getCode(): string
    {
        return 'hpj_' . $this->channel;
    }

    public function getLabel(): string
    {
        return ($this->channel === 'alipay') ? '支付宝' : '微信支付';
    }

    public function isEnabled(): bool
    {
        $cfg = $this->config();
        return $cfg['enabled'] && $cfg['appid'] !== '' && $cfg['secret'] !== '' && $cfg['api_url'] !== '';
    }

    public function initiate(array $order, array $context = []): array
    {
        $cfg = $this->config();
        $tradeNo = (string) $order['order_trade_no'];
        $amount = number_format((float) $order['pay_price'], 2, '.', '');
        $notifyAction = ($this->channel === 'alipay') ? 'notify_ali' : 'notify_wx';

        $params = [
            'version'        => '1.1',
            'appid'          => $cfg['appid'],
            'trade_order_id' => $tradeNo,
            'total_fee'      => $amount,
            'title'          => (string) Db::setting('shop_order_title', '商城自助购买'),
            'time'           => (string) Db::now(),
            'notify_url'     => GatewayManager::callbackUrl('hpjpay', $notifyAction),
            'return_url'     => GatewayManager::callbackUrl('hpjpay', 'return') . '?out_trade_no=' . rawurlencode($tradeNo),
            'nonce_str'      => bin2hex(random_bytes(8)),
            'type'           => ($this->channel === 'alipay') ? 'ALIPAY' : 'WAP',
        ];
        $params['hash'] = $this->signHash($params, $cfg['secret']);

        $resp = GatewayManager::httpRequest($cfg['api_url'], $params);
        if (!$resp['ok']) {
            return ['ok' => false, 'method' => 'popup', 'trade_no' => $tradeNo, 'payload' => '', 'msg' => '虎皮椒接口请求失败：' . $resp['error']];
        }
        $data = json_decode($resp['body'], true);
        if (!is_array($data) || (int) ($data['errcode'] ?? -1) !== 0) {
            return ['ok' => false, 'method' => 'popup', 'trade_no' => $tradeNo, 'payload' => '', 'msg' => '虎皮椒：' . (string) ($data['errmsg'] ?? '下单失败')];
        }

        if (!empty($context['is_mobile']) && !empty($data['url'])) {
            return ['ok' => true, 'method' => 'url', 'trade_no' => $tradeNo, 'payload' => (string) $data['url'], 'msg' => '正在跳转支付'];
        }
        $qr = (string) ($data['url_qrcode'] ?? ($data['url'] ?? ''));
        $html = GatewayManager::renderQrPopupHtml($this->getLabel() . '扫码支付 ￥' . $amount, $qr);
        return ['ok' => true, 'method' => 'popup', 'trade_no' => $tradeNo, 'payload' => $html, 'msg' => '请扫码完成支付'];
    }

    public function verifyCallback(array $params, string $rawBody = '', string $action = 'notify_wx'): array
    {
        if ($action === 'return') {
            return ['ok' => false, 'trade_no' => trim((string) ($params['out_trade_no'] ?? '')), 'pay_trade_no' => '', 'paid_amount' => null, 'ack' => '', 'msg' => 'return_only'];
        }
        $cfg = $this->config();
        $hash = (string) ($params['hash'] ?? '');
        if ($hash === '' || !hash_equals($this->signHash($params, $cfg['secret']), $hash)) {
            return ['ok' => false, 'trade_no' => '', 'pay_trade_no' => '', 'paid_amount' => null, 'ack' => 'fail', 'msg' => '签名验证失败'];
        }
        if ((string) ($params['status'] ?? '') !== 'OD') {
            return ['ok' => false, 'trade_no' => '', 'pay_trade_no' => '', 'paid_amount' => null, 'ack' => 'success', 'msg' => '订单尚未支付'];
        }
        $tradeNo = trim((string) ($params['trade_order_id'] ?? ''));
        $txId = trim((string) ($params['transaction_id'] ?? ($params['open_order_id'] ?? '')));
        $paid = isset($params['total_fee']) ? (float) $params['total_fee'] : null;
        return [
            'ok'           => ($tradeNo !== ''),
            'trade_no'     => $tradeNo,
            'pay_trade_no' => $txId ?: ('HPJ-' . Db::now()),
            'paid_amount'  => $paid,
            'ack'          => 'success',
            'msg'          => 'ok',
        ];
    }

    private function config(): array
    {
        if ($this->channel === 'alipay') {
            return [
                'enabled' => (bool) Db::setting('is_hupijiao_alipay', false),
                'appid'   => trim((string) Db::setting('hpj_ali_appid', '')),
                'secret'  => trim((string) Db::setting('hpj_ali_secret', '')),
                'api_url' => trim((string) Db::setting('hpj_ali_api_url', '')),
            ];
        }
        return [
            'enabled' => (bool) Db::setting('is_hupijiao_weixin', false),
            'appid'   => trim((string) Db::setting('hpj_wx_appid', '')),
            'secret'  => trim((string) Db::setting('hpj_wx_secret', '')),
            'api_url' => trim((string) Db::setting('hpj_wx_api_url', '')),
        ];
    }

    private function signHash(array $params, string $secret): string
    {
        unset($params['hash']);
        ksort($params);
        $pairs = [];
        foreach ($params as $k => $v) {
            if ($v === '' || $v === null) {
                continue;
            }
            $pairs[] = $k . '=' . $v;
        }
        return md5(implode('&', $pairs) . $secret);
    }
}

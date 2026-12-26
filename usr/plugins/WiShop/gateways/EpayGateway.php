<?php

namespace TypechoPlugin\WiShop\Gateways;

use TypechoPlugin\WiShop\Db;
use TypechoPlugin\WiShop\Services\OrderService;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 彩虹易支付网关（支付宝 pay_type=41 / 微信 pay_type=42）
 *
 * 严格兼容 PHP 7.4。
 */
class EpayGateway implements GatewayInterface
{
    /** @var string 'alipay'|'wxpay' */
    private $channel;

    public function __construct(string $channel = 'alipay')
    {
        $this->channel = ($channel === 'wxpay') ? 'wxpay' : 'alipay';
    }

    public function getPayTypeId(): int
    {
        return ($this->channel === 'wxpay') ? OrderService::PAY_TYPE_EPAY_WX : OrderService::PAY_TYPE_EPAY_ALI;
    }

    public function getCode(): string
    {
        return 'epay_' . $this->channel;
    }

    public function getLabel(): string
    {
        return ($this->channel === 'wxpay') ? '微信支付' : '支付宝';
    }

    public function isEnabled(): bool
    {
        $cfg = $this->config();
        return $cfg['enabled'] && $cfg['pid'] !== '' && $cfg['key'] !== '' && $cfg['apiurl'] !== '';
    }

    public function initiate(array $order, array $context = []): array
    {
        $cfg = $this->config();
        $tradeNo = (string) $order['order_trade_no'];
        $amount = number_format((float) $order['pay_price'], 2, '.', '');

        $params = [
            'pid'          => $cfg['pid'],
            'type'         => $this->channel,
            'notify_url'   => GatewayManager::callbackUrl('epay', 'notify'),
            'return_url'   => GatewayManager::callbackUrl('epay', 'return'),
            'out_trade_no' => $tradeNo,
            'name'         => (string) Db::setting('shop_order_title', '商城自助购买'),
            'money'        => $amount,
        ];
        $params['sign'] = $this->signMd5($params, $cfg['key']);
        $params['sign_type'] = 'MD5';

        $base = rtrim($cfg['apiurl'], '/') . '/submit.php';
        $url = $base . '?' . http_build_query($params);
        return ['ok' => true, 'method' => 'url', 'trade_no' => $tradeNo, 'payload' => $url, 'msg' => '正在跳转易支付收银台'];
    }

    public function verifyCallback(array $params, string $rawBody = '', string $action = 'notify'): array
    {
        $cfg = $this->config();
        $sign = (string) ($params['sign'] ?? '');
        if ($sign === '' || !hash_equals($this->signMd5($params, $cfg['key']), strtolower($sign))) {
            return ['ok' => false, 'trade_no' => '', 'pay_trade_no' => '', 'paid_amount' => null, 'ack' => 'fail', 'msg' => '易支付验签失败'];
        }
        if ((string) ($params['trade_status'] ?? '') !== 'TRADE_SUCCESS') {
            return ['ok' => false, 'trade_no' => '', 'pay_trade_no' => '', 'paid_amount' => null, 'ack' => 'success', 'msg' => '非支付成功状态'];
        }
        $tradeNo = trim((string) ($params['out_trade_no'] ?? ''));
        $txId = trim((string) ($params['trade_no'] ?? ''));
        $paid = isset($params['money']) ? (float) $params['money'] : null;
        return [
            'ok'           => ($tradeNo !== ''),
            'trade_no'     => $tradeNo,
            'pay_trade_no' => $txId ?: ('EPAY-' . Db::now()),
            'paid_amount'  => $paid,
            'ack'          => 'success',
            'msg'          => 'ok',
        ];
    }

    private function config(): array
    {
        if ($this->channel === 'wxpay') {
            return [
                'enabled' => (bool) Db::setting('is_epay_weixin', false),
                'pid'     => trim((string) Db::setting('epay_wx_pid', '')),
                'key'     => trim((string) Db::setting('epay_wx_key', '')),
                'apiurl'  => trim((string) Db::setting('epay_wx_apiurl', '')),
            ];
        }
        return [
            'enabled' => (bool) Db::setting('is_epay_alipay', false),
            'pid'     => trim((string) Db::setting('epay_ali_pid', '')),
            'key'     => trim((string) Db::setting('epay_ali_key', '')),
            'apiurl'  => trim((string) Db::setting('epay_ali_apiurl', '')),
        ];
    }

    private function signMd5(array $params, string $key): string
    {
        unset($params['sign'], $params['sign_type']);
        ksort($params);
        $pairs = [];
        foreach ($params as $k => $v) {
            if ($v === '' || $v === null || is_array($v)) {
                continue;
            }
            $pairs[] = $k . '=' . $v;
        }
        return strtolower(md5(implode('&', $pairs) . $key));
    }
}

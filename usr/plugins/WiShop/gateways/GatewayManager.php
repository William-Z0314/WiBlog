<?php

namespace TypechoPlugin\WiShop\Gateways;

use TypechoPlugin\WiShop\Db;
use TypechoPlugin\WiShop\Services\OrderService;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 支付网关注册中心与分发器
 *
 * 严格兼容 PHP 7.4。
 */
class GatewayManager
{
    /**
     * 按 pay_type ID 返回网关实例
     */
    public static function getByPayType(int $payType): ?GatewayInterface
    {
        switch ($payType) {
            case OrderService::PAY_TYPE_BALANCE:
                return new BalanceGateway();
            case OrderService::PAY_TYPE_CDK:
                return new CdkGateway();
            case OrderService::PAY_TYPE_ALIPAY:
                return new AlipayGateway();
            case OrderService::PAY_TYPE_WECHAT:
                return new WechatGateway();
            case OrderService::PAY_TYPE_HPJ_ALI:
                return new HupijiaoGateway('alipay');
            case OrderService::PAY_TYPE_HPJ_WX:
                return new HupijiaoGateway('wechat');
            case OrderService::PAY_TYPE_XH_ALI:
                return new XunhuGateway('alipay');
            case OrderService::PAY_TYPE_XH_WX:
                return new XunhuGateway('wechat');
            case OrderService::PAY_TYPE_EPAY_ALI:
                return new EpayGateway('alipay');
            case OrderService::PAY_TYPE_EPAY_WX:
                return new EpayGateway('wxpay');
            case OrderService::PAY_TYPE_PAYPAL:
                return new PaypalGateway();
            case OrderService::PAY_TYPE_USDT:
                return new UsdtTrc20Gateway();
            default:
                return null;
        }
    }

    /**
     * 根据回调路由 /pay/callback/{gateway}/{action} 定位网关
     */
    public static function getByCallbackRoute(string $gateway, string $action, array $params = []): ?GatewayInterface
    {
        $g = strtolower(trim($gateway));
        $a = strtolower(trim($action));
        if ($g === 'alipay') {
            return new AlipayGateway();
        }
        if ($g === 'weixinpay' || $g === 'wechat') {
            return new WechatGateway();
        }
        if ($g === 'hpjpay' || $g === 'hupijiao') {
            return ($a === 'notify_ali' || ($params['channel'] ?? '') === 'alipay')
                ? new HupijiaoGateway('alipay')
                : new HupijiaoGateway('wechat');
        }
        if ($g === 'xhpay' || $g === 'xunhu') {
            return ($a === 'notify_ali' || ($params['channel'] ?? '') === 'alipay')
                ? new XunhuGateway('alipay')
                : new XunhuGateway('wechat');
        }
        if ($g === 'epay') {
            $t = strtolower((string) ($params['type'] ?? 'alipay'));
            return ($t === 'wxpay' || $a === 'notify_wx')
                ? new EpayGateway('wxpay')
                : new EpayGateway('alipay');
        }
        if ($g === 'paypal') {
            return new PaypalGateway();
        }
        return null;
    }

    /**
     * 获取当前下单场景可用支付方式列表（自动按登录态、订单类型、仅限在线开 VIP 裁剪）
     */
    public static function availableForOrder(int $orderType, bool $loggedIn): array
    {
        $candidates = [
            OrderService::PAY_TYPE_BALANCE,
            OrderService::PAY_TYPE_ALIPAY,
            OrderService::PAY_TYPE_WECHAT,
            OrderService::PAY_TYPE_HPJ_ALI,
            OrderService::PAY_TYPE_HPJ_WX,
            OrderService::PAY_TYPE_XH_ALI,
            OrderService::PAY_TYPE_XH_WX,
            OrderService::PAY_TYPE_EPAY_ALI,
            OrderService::PAY_TYPE_EPAY_WX,
            OrderService::PAY_TYPE_PAYPAL,
            OrderService::PAY_TYPE_USDT,
        ];

        $list = [];
        foreach ($candidates as $payType) {
            if ($payType === OrderService::PAY_TYPE_BALANCE) {
                if (!$loggedIn || $orderType === OrderService::ORDER_TYPE_RECHARGE) {
                    continue;
                }
                if ($orderType === OrderService::ORDER_TYPE_VIP && Db::setting('shop_vip_online_only', false)) {
                    continue;
                }
            }
            $gw = self::getByPayType($payType);
            if ($gw !== null && $gw->isEnabled()) {
                $list[] = [
                    'pay_type' => $gw->getPayTypeId(),
                    'code'     => $gw->getCode(),
                    'label'    => $gw->getLabel(),
                ];
            }
        }
        return $list;
    }

    /**
     * 通用 HTTP POST/GET 请求助手（零第三方依赖，基于 cURL）
     */
    public static function httpRequest(string $url, array $postData = [], array $headers = [], bool $jsonBody = false, int $timeout = 12): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'code' => 0, 'body' => '', 'error' => 'PHP cURL 扩展未启用'];
        }
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 6);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

        if (!empty($postData)) {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($jsonBody) {
                $body = (string) json_encode($postData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $headers[] = 'Content-Type: application/json; charset=utf-8';
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            } else {
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
            }
        }
        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }

        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        return [
            'ok'    => ($resp !== false && $code >= 200 && $code < 300),
            'code'  => $code,
            'body'  => is_string($resp) ? $resp : '',
            'error' => $err,
        ];
    }

    public static function callbackUrl(string $gateway, string $action): string
    {
        $siteUrl = rtrim((string) Options::alloc()->siteUrl, '/');
        return $siteUrl . '/pay/callback/' . $gateway . '/' . $action;
    }

    /**
     * 生成统一扫码支付弹窗 HTML（供 QR 通道直接返回）
     */
    public static function renderQrPopupHtml(string $title, string $qrContent, string $desc = '', string $copyText = ''): string
    {
        $escTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $escQr = htmlspecialchars($qrContent, ENT_QUOTES, 'UTF-8');
        $escDesc = htmlspecialchars($desc ?: '支付完成后请等待 5 秒左右，页面将自动刷新解锁。', ENT_QUOTES, 'UTF-8');
        $copyHtml = '';
        if ($copyText !== '') {
            $escCopy = htmlspecialchars($copyText, ENT_QUOTES, 'UTF-8');
            $copyHtml = '<div class="ws-pay-copy"><code>' . $escCopy . '</code>'
                . '<button type="button" class="ws-btn ws-btn-sm ws-copy-btn" data-copy="' . $escCopy . '">复制地址</button></div>';
        }
        return '<div class="ws-pay-qr-box">'
            . '<div class="ws-pay-qr-title">' . $escTitle . '</div>'
            . '<div class="ws-pay-qr-canvas" data-qr="' . $escQr . '">'
            . '<a class="ws-pay-qr-link" href="' . $escQr . '" target="_blank" rel="nofollow noopener noreferrer">若无法扫码请点击前往支付</a>'
            . '</div>'
            . $copyHtml
            . '<p class="ws-pay-qr-desc">' . $escDesc . '</p>'
            . '</div>';
    }
}

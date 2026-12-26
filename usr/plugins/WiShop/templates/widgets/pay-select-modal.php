<?php
/**
 * WiShop Checkout Modal Fragment Template (pay-select-modal.php)
 *
 * Supports two rendering modes:
 *  - 'select' (default): payment gateway selector + optional coupon input + submit button
 *  - 'qr': QR code / USDT TRC20 scan & wait view (paired with 5s polling in wishop-front.js)
 *
 * Strictly PHP 7.4 compatible, zero external CDN, full XSS escaping.
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

$__d = (isset($data) && is_array($data)) ? $data : [];
$__e = static function ($v): string {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
};

$mode = (string) ($__d['mode'] ?? ($mode ?? 'select'));
$cid = (int) ($__d['cid'] ?? ($cid ?? 0));
$orderType = (int) ($__d['order_type'] ?? ($orderType ?? 1));
$orderInfo = (string) ($__d['order_info'] ?? ($orderInfo ?? ''));
$title = (string) ($__d['title'] ?? ($title ?? '商城自助购买'));
$coinName = (string) ($__d['coin_name'] ?? ($coinName ?? '金币'));
$coinPrice = isset($__d['coin_price']) ? (float) $__d['coin_price'] : (isset($coinPrice) ? (float) $coinPrice : 0.0);
$rmbPrice = isset($__d['rmb_price']) ? (float) $__d['rmb_price'] : (isset($rmbPrice) ? (float) $rmbPrice : 0.0);
$gateways = isset($__d['gateways']) && is_array($__d['gateways'])
    ? $__d['gateways']
    : (isset($gateways) && is_array($gateways) ? $gateways : []);
$allowCoupon = isset($__d['allow_coupon']) ? (bool) $__d['allow_coupon'] : ($orderType === 1);
$userBalance = isset($__d['user_balance']) ? (float) $__d['user_balance'] : null;

if ($mode === 'qr') {
    $tradeNo = (string) ($__d['trade_no'] ?? ($tradeNo ?? ''));
    $qrImg = (string) ($__d['qr_img'] ?? ($qrImg ?? ''));
    $qrSvg = (string) ($__d['qr_svg'] ?? ($qrSvg ?? ''));
    $payName = (string) ($__d['pay_name'] ?? ($payName ?? '扫码支付'));
    $amountText = (string) ($__d['amount_text'] ?? ($amountText ?? ('￥' . number_format($rmbPrice, 2))));
    $usdtAddr = (string) ($__d['usdt_address'] ?? ($usdtAddress ?? ''));
    $usdtAmount = (string) ($__d['usdt_amount'] ?? ($usdtAmount ?? ''));
    $tipText = (string) ($__d['tip'] ?? ($tip ?? '请使用对应客户端扫码完成支付，系统每 5 秒自动检测支付结果。'));
    ?>
    <div class="ws-qr-panel" data-ws-trade-no="<?php echo $__e($tradeNo); ?>">
        <div class="ws-badge ws-badge-accent" style="margin-bottom:8px;"><?php echo $__e($payName); ?></div>
        <div class="ws-qr-amt"><?php echo $__e($usdtAmount !== '' ? ($usdtAmount . ' USDT') : $amountText); ?></div>
        <?php if ($qrSvg !== ''): ?>
            <div class="ws-qr-box"><?php echo $qrSvg; ?></div>
        <?php elseif ($qrImg !== ''): ?>
            <div class="ws-qr-box"><img src="<?php echo $__e($qrImg); ?>" alt="支付二维码" width="190" height="190"></div>
        <?php endif; ?>
        <?php if ($usdtAddr !== ''): ?>
            <div class="ws-usdt-addr">
                <div style="font-size:11px;color:var(--ws-muted);margin-bottom:4px;">TRC20 收款钱包地址（请严格按上方精确金额转账）</div>
                <div><?php echo $__e($usdtAddr); ?></div>
            </div>
            <div style="margin-bottom:12px;">
                <button type="button" class="ws-btn ws-btn-soft ws-btn-sm" data-ws-copy="<?php echo $__e($usdtAddr); ?>" data-ws-copy-tip="TRC20 地址已复制">
                    <svg class="ws-svg" viewBox="0 0 24 24"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                    <span>复制收款地址</span>
                </button>
                <?php if ($usdtAmount !== ''): ?>
                    <button type="button" class="ws-btn ws-btn-sm" data-ws-copy="<?php echo $__e($usdtAmount); ?>" data-ws-copy-tip="精确金额已复制">复制金额</button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if ($tradeNo !== ''): ?>
            <div style="font-size:12px;color:var(--ws-muted);margin-bottom:10px;">订单号：<code><?php echo $__e($tradeNo); ?></code></div>
        <?php endif; ?>
        <div class="ws-qr-status">
            <span class="ws-spinner" aria-hidden="true"></span>
            <span>等待支付确认中…</span>
        </div>
        <p style="margin:12px 0 0;font-size:12px;color:var(--ws-muted);"><?php echo $__e($tipText); ?></p>
    </div>
    <?php
    return;
}

if (empty($gateways)) {
    ?>
    <div class="ws-pay-select">
        <div class="ws-empty">暂无可用支付方式，请先在后台「商城设置 → 支付接口」开启至少一种支付通道。</div>
    </div>
    <?php
    return;
}

$firstGw = $gateways[0];
$firstPayType = (int) ($firstGw['id'] ?? ($firstGw['pay_type'] ?? 0));
?>
<div class="ws-pay-select">
    <form class="ws-pay-select-form" data-ws-pay-form
          data-cid="<?php echo $cid; ?>"
          data-order-type="<?php echo $orderType; ?>"
          data-order-info="<?php echo $__e($orderInfo); ?>">
        <div class="ws-pay-select-summary">
            <div>
                <div class="ws-pay-select-name"><?php echo $__e($title); ?></div>
                <?php if ($userBalance !== null): ?>
                    <div style="font-size:12px;color:var(--ws-muted);margin-top:2px;">
                        当前余额：<?php echo $__e(rtrim(rtrim(number_format($userBalance, 2, '.', ''), '0'), '.')); ?> <?php echo $__e($coinName); ?>
                    </div>
                <?php endif; ?>
            </div>
            <div style="text-align:right;">
                <?php if ($rmbPrice > 0): ?>
                    <div class="ws-pay-select-amt">￥<?php echo $__e(number_format($rmbPrice, 2)); ?></div>
                <?php endif; ?>
                <?php if ($coinPrice > 0): ?>
                    <div style="font-size:12px;color:var(--ws-muted);">
                        <?php echo $__e(rtrim(rtrim(number_format($coinPrice, 2, '.', ''), '0'), '.')); ?> <?php echo $__e($coinName); ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="ws-gw-list" role="radiogroup" aria-label="选择支付方式">
            <?php foreach ($gateways as $idx => $gw):
                $gwId = (int) ($gw['id'] ?? ($gw['pay_type'] ?? 0));
                $gwName = (string) ($gw['name'] ?? ('支付方式 ' . $gwId));
                $gwLower = strtolower($gwName);
                $dotClass = 'ws-gw-dot';
                if (strpos($gwName, '支付宝') !== false || strpos($gwLower, 'ali') !== false) {
                    $dotClass .= ' is-alipay';
                } elseif (strpos($gwName, '微信') !== false || strpos($gwLower, 'wx') !== false || strpos($gwLower, 'weixin') !== false) {
                    $dotClass .= ' is-wx';
                } elseif ($gwId === 99 || strpos($gwName, '余额') !== false) {
                    $dotClass .= ' is-coin';
                } elseif ($gwId === 100 || strpos($gwLower, 'usdt') !== false) {
                    $dotClass .= ' is-usdt';
                } elseif ($gwId === 55 || strpos($gwLower, 'paypal') !== false) {
                    $dotClass .= ' is-paypal';
                }
                ?>
                <button type="button"
                        class="ws-gw-item<?php echo $idx === 0 ? ' is-selected' : ''; ?>"
                        data-ws-gw="<?php echo $gwId; ?>">
                    <span class="<?php echo $__e($dotClass); ?>" aria-hidden="true"></span>
                    <span><?php echo $__e($gwName); ?></span>
                </button>
            <?php endforeach; ?>
        </div>

        <?php if ($allowCoupon): ?>
            <div class="ws-coupon-row">
                <input type="text" class="ws-input" name="coupon_code" placeholder="输入折扣/立减优惠码（选填）" autocomplete="off">
            </div>
        <?php endif; ?>

        <input type="hidden" name="cid" value="<?php echo $cid; ?>">
        <input type="hidden" name="order_type" value="<?php echo $orderType; ?>">
        <input type="hidden" name="order_info" value="<?php echo $__e($orderInfo); ?>">
        <input type="hidden" name="pay_type" value="<?php echo $firstPayType; ?>">

        <button type="submit" class="ws-btn ws-btn-primary ws-btn-lg ws-btn-block">
            <svg class="ws-svg" viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
            <span>确认支付</span>
        </button>
    </form>
</div>

<?php
/**
 * WiShop [rihide] Paid Hidden Content Shortcode Template (pay-shortcode.php)
 *
 * Dual state:
 *  - Unlocked: displays unlocked header + $innerHtml
 *  - Locked: displays tiered price badges (normal/VIP/BoosVIP), unlock count,
 *            and purchase/login/VIP upgrade CTA without leaking $innerHtml.
 *
 * Strictly PHP 7.4 compatible, zero external CDN, full XSS escaping.
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

use TypechoPlugin\WiShop\Db;
use TypechoPlugin\WiShop\Services\OrderService;
use TypechoPlugin\WiShop\Services\PriceService;
use TypechoPlugin\WiShop\Services\VipService;

$__d = (isset($data) && is_array($data)) ? $data : [];
$__e = static function ($v): string {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
};
$__fmt = static function (float $num): string {
    $s = number_format($num, 2, '.', '');
    return rtrim(rtrim($s, '0'), '.');
};

$cid = (int) ($__d['cid'] ?? ($cid ?? 0));
$innerHtml = (string) ($__d['inner_html'] ?? ($innerHtml ?? ''));

$settings = isset($__d['settings']) && is_array($__d['settings'])
    ? $__d['settings']
    : (class_exists(Db::class) ? Db::settings() : []);

$coinName = (string) ($settings['shop_coin_name'] ?? '金币');
$shopMode = (string) ($settings['shop_mode'] ?? 'all');
$freeNologinDown = !empty($settings['shop_free_nologin_down']);

$uid = isset($__d['uid']) ? (int) $__d['uid'] : 0;
$isLoggedIn = isset($__d['is_logged_in']) ? (bool) $__d['is_logged_in'] : ($uid > 0);
if (!isset($__d['uid']) && class_exists('\Widget\User')) {
    try {
        $uObj = \Widget\User::alloc();
        $isLoggedIn = (bool) $uObj->hasLogin();
        $uid = $isLoggedIn ? (int) $uObj->uid : 0;
    } catch (\Throwable $ex) {
        $uid = 0;
        $isLoggedIn = false;
    }
}

$payStatus = array_key_exists('pay_status', $__d)
    ? $__d['pay_status']
    : (class_exists(OrderService::class) && $cid > 0 ? OrderService::getUserPayPostStatus($uid, $cid) : false);

$isPaidOwned = ($payStatus === 1);
$isFreeAccess = ($payStatus === true);
$needsLoginForFree = ($isFreeAccess && !$isLoggedIn && !$freeNologinDown);
$unlocked = $isPaidOwned || ($isFreeAccess && !$needsLoginForFree);

if ($unlocked) {
    ?>
    <div class="ws-hide-box is-unlocked">
        <div class="ws-hide-head">
            <span>
                <svg class="ws-svg" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 9.9-1"/></svg>
                <span>隐藏内容已解锁</span>
            </span>
            <span class="ws-badge ws-badge-success"><?php echo $isPaidOwned ? '已购权限' : '免费可见'; ?></span>
        </div>
        <div class="ws-hide-body"><?php echo $innerHtml; ?></div>
    </div>
    <?php
    return;
}

$fields = isset($__d['fields']) && is_array($__d['fields'])
    ? $__d['fields']
    : (class_exists(PriceService::class) && $cid > 0 ? PriceService::getPostShopFields($cid) : []);
$prices = isset($__d['prices']) && is_array($__d['prices'])
    ? $__d['prices']
    : (class_exists(PriceService::class) && $cid > 0 ? PriceService::calcPostPrices($cid) : ['default' => 0.0, 'no' => 0.0, 'vip' => 0.0, 'boosvip' => 0.0]);
$userPrice = array_key_exists('user_price', $__d)
    ? $__d['user_price']
    : (class_exists(PriceService::class) && $cid > 0 ? PriceService::getUserPostPrice($uid, $cid) : (float) ($prices['default'] ?? 0));

$vipGroups = isset($__d['vip_groups']) && is_array($__d['vip_groups'])
    ? $__d['vip_groups']
    : (class_exists(VipService::class) ? VipService::getGroups() : [
        'no'      => ['name' => '普通用户'],
        'vip'     => ['name' => 'VIP会员'],
        'boosvip' => ['name' => '永久会员'],
    ]);

$noName = (string) ($vipGroups['no']['name'] ?? '普通用户');
$vipName = (string) ($vipGroups['vip']['name'] ?? 'VIP会员');
$boosName = (string) ($vipGroups['boosvip']['name'] ?? '永久会员');

$defaultPrice = (float) ($prices['default'] ?? 0);
$noPrice = $prices['no'] ?? $defaultPrice;
$vipPrice = (float) ($prices['vip'] ?? $defaultPrice);
$boosPrice = (float) ($prices['boosvip'] ?? $vipPrice);
$salesCount = max(0, (int) ($fields['shop_paynum'] ?? 0));

$siteUrl = '/';
try {
    $siteUrl = rtrim((string) \Widget\Options::alloc()->siteUrl, '/') . '/';
} catch (\Throwable $ex) {
    $siteUrl = '/';
}
$vipPageUrl = $isLoggedIn ? ($siteUrl . 'user/vip') : ($siteUrl . 'vip-prices');
$loginUrl = $siteUrl . 'admin/login.php';
?>
<div class="ws-hide-box is-locked">
    <div class="ws-hide-head">
        <span>
            <svg class="ws-svg" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            <span>此处包含付费隐藏内容</span>
        </span>
        <?php if ($salesCount > 0): ?>
            <span class="ws-badge ws-badge-no">已有 <?php echo $salesCount; ?> 人解锁</span>
        <?php endif; ?>
    </div>
    <div class="ws-hide-body">
        <div class="ws-hide-locked">
            <?php if ($needsLoginForFree): ?>
                <div style="font-size:13.5px;color:var(--ws-muted);">当前隐藏内容对登录用户免费开放，请登录后查看。</div>
                <a class="ws-btn ws-btn-primary login-btn" href="<?php echo $__e($loginUrl); ?>" data-auth-open="login">
                    <svg class="ws-svg" viewBox="0 0 24 24"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>
                    <span>登录后免费查看</span>
                </a>
            <?php else: ?>
                <div class="ws-hide-prices">
                    <span class="ws-badge ws-badge-no">
                        <?php echo $__e($noName); ?>：<?php echo $noPrice === false ? '不可购买' : ($noPrice <= 0 ? '免费' : $__e($__fmt((float) $noPrice) . ' ' . $coinName)); ?>
                    </span>
                    <a class="ws-badge ws-badge-vip" href="<?php echo $__e($vipPageUrl); ?>">
                        <?php echo $__e($vipName); ?>：<?php echo $vipPrice <= 0 ? '免费' : $__e($__fmt($vipPrice) . ' ' . $coinName); ?>
                    </a>
                    <a class="ws-badge ws-badge-boosvip" href="<?php echo $__e($vipPageUrl); ?>">
                        <?php echo $__e($boosName); ?>：<?php echo $boosPrice <= 0 ? '免费' : $__e($__fmt($boosPrice) . ' ' . $coinName); ?>
                    </a>
                </div>

                <?php if (!$isLoggedIn && $shopMode === 'user_mod'): ?>
                    <a class="ws-btn ws-btn-primary login-btn" href="<?php echo $__e($loginUrl); ?>" data-auth-open="login">登录后购买查看</a>
                <?php elseif ($userPrice === false): ?>
                    <a class="ws-btn ws-btn-boos" href="<?php echo $__e($vipPageUrl); ?>">开通 <?php echo $__e($vipName); ?> 解锁查看</a>
                <?php else: ?>
                    <button type="button"
                            class="ws-btn ws-btn-primary js-pay-action"
                            data-cid="<?php echo $cid; ?>"
                            data-type="1"
                            data-info=""
                            data-price="<?php echo $__e($__fmt((float) $userPrice) . ' ' . $coinName); ?>">
                        <svg class="ws-svg" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <span>购买查看权限（<?php echo $__e($__fmt((float) $userPrice) . ' ' . $coinName); ?>）</span>
                    </button>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

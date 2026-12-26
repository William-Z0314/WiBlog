<?php
/**
 * WiShop Post Shop Header (post-shop-header.php)
 *
 * Two-column resource header for post_style = 'shop' (cover thumbnail + resource meta,
 * extra attributes, VIP price table, tokenized proxy download or purchase CTA, demo/DIY links).
 *
 * Strictly PHP 7.4 compatible, zero raw download URL exposure, full XSS escaping.
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

use TypechoPlugin\WiShop\Db;
use TypechoPlugin\WiShop\Services\CryptoService;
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
$__safeUrl = static function (string $url): string {
    $url = trim($url);
    if ($url === '' || preg_match('/^\s*(?:javascript|vbscript|data):/i', $url)) {
        return '';
    }
    return $url;
};

$archiveObj = $__d['archive'] ?? ($archive ?? null);
$cid = (int) ($__d['cid'] ?? ($cid ?? (is_object($archiveObj) && isset($archiveObj->cid) ? $archiveObj->cid : 0)));
if ($cid <= 0) {
    return;
}

$title = (string) ($__d['title'] ?? (is_object($archiveObj) && isset($archiveObj->title) ? $archiveObj->title : ''));
$cover = $__safeUrl((string) ($__d['cover'] ?? ''));
if ($cover === '' && is_object($archiveObj) && function_exists('wi_thumbnail')) {
    $cover = $__safeUrl((string) wi_thumbnail($archiveObj));
}
$categoryName = (string) ($__d['category'] ?? '');
if ($categoryName === '' && is_object($archiveObj) && isset($archiveObj->categories) && is_array($archiveObj->categories) && !empty($archiveObj->categories[0]['name'])) {
    $categoryName = (string) $archiveObj->categories[0]['name'];
}
$createdDate = (string) ($__d['created_date'] ?? (is_object($archiveObj) && isset($archiveObj->created) ? date('Y-m-d', (int) $archiveObj->created) : ''));
$modifiedDate = (string) ($__d['modified_date'] ?? (is_object($archiveObj) && isset($archiveObj->modified) ? date('Y-m-d', (int) $archiveObj->modified) : ''));

$settings = isset($__d['settings']) && is_array($__d['settings'])
    ? $__d['settings']
    : (class_exists(Db::class) ? Db::settings() : []);

$coinName = (string) ($settings['shop_coin_name'] ?? '金币');
$shopMode = (string) ($settings['shop_mode'] ?? 'all');
$freeNologinDown = !empty($settings['shop_free_nologin_down']);

$fields = isset($__d['fields']) && is_array($__d['fields'])
    ? $__d['fields']
    : (class_exists(PriceService::class) ? PriceService::getPostShopFields($cid) : []);
$prices = isset($__d['prices']) && is_array($__d['prices'])
    ? $__d['prices']
    : (class_exists(PriceService::class) ? PriceService::calcPostPrices($cid) : ['default' => 0.0, 'no' => 0.0, 'vip' => 0.0, 'boosvip' => 0.0]);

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
    : (class_exists(OrderService::class) ? OrderService::getUserPayPostStatus($uid, $cid) : false);

$vipGroups = isset($__d['vip_groups']) && is_array($__d['vip_groups'])
    ? $__d['vip_groups']
    : (class_exists(VipService::class) ? VipService::getGroups() : [
        'vip'     => ['name' => 'VIP会员'],
        'boosvip' => ['name' => '永久会员'],
    ]);

$vipName = (string) ($vipGroups['vip']['name'] ?? 'VIP会员');
$boosName = (string) ($vipGroups['boosvip']['name'] ?? '永久会员');

$downList = isset($fields['shop_downurls']) && is_array($fields['shop_downurls']) ? $fields['shop_downurls'] : [];
$extraInfo = isset($fields['shop_extra_info']) && is_array($fields['shop_extra_info']) ? $fields['shop_extra_info'] : [];
$demoUrl = $__safeUrl((string) ($fields['shop_demourl'] ?? ''));
$diyRaw = trim((string) ($fields['shop_diy_btn'] ?? ''));
$diyLabel = '';
$diyUrl = '';
if ($diyRaw !== '' && strpos($diyRaw, '|') !== false) {
    $parts = explode('|', $diyRaw, 2);
    $diyLabel = trim($parts[0]);
    $diyUrl = $__safeUrl(trim($parts[1]));
}

$salesCount = max(0, (int) ($fields['shop_paynum'] ?? 0));
$defaultPrice = (float) ($prices['default'] ?? 0);
$noPrice = $prices['no'] ?? $defaultPrice;
$vipPrice = (float) ($prices['vip'] ?? $defaultPrice);
$boosPrice = (float) ($prices['boosvip'] ?? $vipPrice);
$userPrice = array_key_exists('user_price', $__d)
    ? $__d['user_price']
    : (class_exists(PriceService::class) ? PriceService::getUserPostPrice($uid, $cid) : $defaultPrice);

$siteUrl = '/';
try {
    $siteUrl = rtrim((string) \Widget\Options::alloc()->siteUrl, '/') . '/';
} catch (\Throwable $ex) {
    $siteUrl = '/';
}
$gotoBase = $siteUrl . 'goto';
$vipPageUrl = $isLoggedIn ? ($siteUrl . 'user/vip') : ($siteUrl . 'vip-prices');
$loginUrl = $siteUrl . 'admin/login.php';

$isPaidOwned = ($payStatus === 1);
$isFreeAccess = ($payStatus === true);
$needsLoginForFree = ($isFreeAccess && !$isLoggedIn && !$freeNologinDown);
$canDownload = $isPaidOwned || ($isFreeAccess && !$needsLoginForFree);

$proxyDownloads = [];
if ($canDownload && !empty($downList)) {
    foreach ($downList as $idx => $item) {
        if (!is_array($item)) {
            continue;
        }
        $name = trim((string) ($item['name'] ?? ''));
        if ($name === '') {
            $name = '立即下载 ' . ($idx + 1);
        }
        $pwd = trim((string) ($item['pwd'] ?? ''));
        $token = (isset($item['token']) && is_string($item['token']) && $item['token'] !== '')
            ? $item['token']
            : (class_exists(CryptoService::class) ? CryptoService::makeDownloadToken($cid, (int) $idx) : '');
        if ($token !== '') {
            $proxyDownloads[] = [
                'name' => $name,
                'href' => $gotoBase . '?down=' . rawurlencode($token),
                'pwd'  => $pwd,
            ];
        }
    }
}
?>
<section class="ws-shop-header" data-ws-cid="<?php echo $cid; ?>">
    <div class="ws-shop-cover">
        <?php if ($cover !== ''): ?>
            <img src="<?php echo $__e($cover); ?>" alt="<?php echo $__e($title); ?>" loading="eager" decoding="async">
        <?php else: ?>
            <div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;color:var(--ws-muted);font-size:13px;">
                <svg class="ws-svg" style="width:36px;height:36px;" viewBox="0 0 24 24"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
            </div>
        <?php endif; ?>
    </div>

    <div class="ws-shop-info">
        <?php if ($title !== ''): ?>
            <h1 class="ws-shop-title"><?php echo $__e($title); ?></h1>
        <?php endif; ?>

        <div class="ws-shop-metas">
            <?php if ($categoryName !== ''): ?>
                <span class="ws-badge ws-badge-accent"><?php echo $__e($categoryName); ?></span>
            <?php endif; ?>
            <?php if ($createdDate !== ''): ?>
                <span>发布：<?php echo $__e($createdDate); ?></span>
            <?php endif; ?>
            <?php if ($modifiedDate !== '' && $modifiedDate !== $createdDate): ?>
                <span>更新：<?php echo $__e($modifiedDate); ?></span>
            <?php endif; ?>
            <span>销量：<strong><?php echo $salesCount; ?></strong></span>
            <span>资源数：<strong><?php echo count($downList); ?></strong></span>
        </div>

        <div class="ws-pay-price-box" style="margin-bottom:0;">
            <div class="ws-pay-price-main">
                <div>
                    <?php if ($noPrice === false): ?>
                        <span class="ws-badge ws-badge-boosvip">VIP 专享</span>
                    <?php elseif ($defaultPrice <= 0): ?>
                        <span class="ws-pay-price-val" style="color:var(--ws-success);">免费</span>
                    <?php else: ?>
                        <span class="ws-pay-price-val"><?php echo $__e($__fmt($defaultPrice)); ?></span>
                        <span class="ws-pay-price-unit"><?php echo $__e($coinName); ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($defaultPrice > 0): ?>
                    <div style="display:flex;flex-wrap:wrap;gap:6px;">
                        <a class="ws-badge ws-badge-vip" href="<?php echo $__e($vipPageUrl); ?>">
                            <?php echo $__e($vipName); ?>：<?php echo $vipPrice <= 0 ? '免费' : $__e($__fmt($vipPrice) . ' ' . $coinName); ?>
                        </a>
                        <a class="ws-badge ws-badge-boosvip" href="<?php echo $__e($vipPageUrl); ?>">
                            <?php echo $__e($boosName); ?>：<?php echo $boosPrice <= 0 ? '免费' : $__e($__fmt($boosPrice) . ' ' . $coinName); ?>
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($extraInfo)): ?>
            <div class="ws-shop-extra-grid">
                <?php foreach ($extraInfo as $ext):
                    if (!is_array($ext)) {
                        continue;
                    }
                    $ek = trim((string) ($ext['title'] ?? ''));
                    $ev = trim((string) ($ext['desc'] ?? ''));
                    if ($ek === '' && $ev === '') {
                        continue;
                    }
                    ?>
                    <div class="ws-shop-extra-cell">
                        <span class="ws-pay-meta-k"><?php echo $__e($ek); ?></span>
                        <span class="ws-pay-meta-v"><?php echo $__e($ev); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="ws-shop-actions-bar">
            <?php if ($canDownload): ?>
                <?php foreach ($proxyDownloads as $dl): ?>
                    <a class="ws-btn ws-btn-primary ws-btn-lg" href="<?php echo $__e($dl['href']); ?>" target="_blank" rel="nofollow noopener noreferrer">
                        <svg class="ws-svg" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                        <span><?php echo $__e($dl['name']); ?></span>
                    </a>
                    <?php if ($dl['pwd'] !== ''): ?>
                        <button type="button" class="ws-btn ws-btn-soft ws-btn-lg" data-pwd="<?php echo $__e($dl['pwd']); ?>">
                            <svg class="ws-svg" viewBox="0 0 24 24"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                            <span>提取码</span>
                        </button>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php elseif ($needsLoginForFree): ?>
                <a class="ws-btn ws-btn-primary ws-btn-lg login-btn" href="<?php echo $__e($loginUrl); ?>" data-auth-open="login">登录后免费下载</a>
            <?php elseif (!$isLoggedIn && $shopMode === 'user_mod'): ?>
                <a class="ws-btn ws-btn-primary ws-btn-lg login-btn" href="<?php echo $__e($loginUrl); ?>" data-auth-open="login">登录后购买</a>
            <?php elseif ($userPrice === false): ?>
                <a class="ws-btn ws-btn-boos ws-btn-lg" href="<?php echo $__e($vipPageUrl); ?>">升级 <?php echo $__e($vipName); ?> 解锁</a>
            <?php else: ?>
                <button type="button"
                        class="ws-btn ws-btn-primary ws-btn-lg js-pay-action"
                        data-cid="<?php echo $cid; ?>"
                        data-type="1"
                        data-info=""
                        data-title="<?php echo $__e($title); ?>"
                        data-price="<?php echo $__e($__fmt((float) $userPrice) . ' ' . $coinName); ?>">
                    <svg class="ws-svg" viewBox="0 0 24 24"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                    <span>立即购买（<?php echo $__e($__fmt((float) $userPrice) . ' ' . $coinName); ?>）</span>
                </button>
            <?php endif; ?>

            <?php if ($demoUrl !== ''): ?>
                <a class="ws-btn ws-btn-ghost ws-btn-lg" href="<?php echo $__e($demoUrl); ?>" target="_blank" rel="nofollow noopener noreferrer">演示预览</a>
            <?php endif; ?>
            <?php if ($diyLabel !== '' && $diyUrl !== ''): ?>
                <a class="ws-btn ws-btn-soft ws-btn-lg" href="<?php echo $__e($diyUrl); ?>" target="_blank" rel="nofollow noopener noreferrer"><?php echo $__e($diyLabel); ?></a>
            <?php endif; ?>
        </div>
    </div>
</section>

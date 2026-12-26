<?php
/**
 * WiShop Sidebar Widget 1: Post Resource Pay / Download Card (post-pay-card.php)
 *
 * Dual state:
 *  - Unlocked / free downloadable: proxy download links (/goto?down=<token>) + one-click copy password
 *  - Locked / login required: original price, VIP & BoosVIP discount rows, purchase/login button, sales heat
 * Plus demo URL, DIY button, resource count / updated date / sales / shop_extra_info, footer text.
 * Supports data-resize="bottom|top" for <992px automatic DOM relocation into .post-content.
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

$cid = (int) ($__d['cid'] ?? ($cid ?? 0));
if ($cid <= 0) {
    return;
}

$cfg = isset($__d['cfg']) && is_array($__d['cfg'])
    ? $__d['cfg']
    : (isset($cfg) && is_array($cfg) ? $cfg : []);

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
        'no'      => ['name' => '普通用户'],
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
$modifiedDate = (string) ($__d['modified_date'] ?? '');
if ($modifiedDate === '' && class_exists('\Typecho\Db')) {
    try {
        $row = \Typecho\Db::get()->fetchRow(
            \Typecho\Db::get()->select('modified', 'created')->from('table.contents')->where('cid = ?', $cid)->limit(1)
        );
        if ($row) {
            $ts = (int) ($row['modified'] ?: $row['created']);
            if ($ts > 0) {
                $modifiedDate = date('Y-m-d', $ts);
            }
        }
    } catch (\Throwable $ex) {
        $modifiedDate = '';
    }
}

$showDownCount = !array_key_exists('is_downurl_count', $cfg) || !empty($cfg['is_downurl_count']);
$showModified = !array_key_exists('is_modified_date', $cfg) || !empty($cfg['is_modified_date']);
$showSales = !array_key_exists('is_sales_count', $cfg) || !empty($cfg['is_sales_count']);
$resizePos = (isset($cfg['resize_position']) && $cfg['resize_position'] === 'top') ? 'top' : 'bottom';
$footerText = trim((string) ($cfg['footer_text'] ?? ''));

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

$defaultPrice = (float) ($prices['default'] ?? 0);
$noPrice = $prices['no'] ?? $defaultPrice;
$vipPrice = (float) ($prices['vip'] ?? $defaultPrice);
$boosPrice = (float) ($prices['boosvip'] ?? $vipPrice);
$userPrice = array_key_exists('user_price', $__d)
    ? $__d['user_price']
    : (class_exists(PriceService::class) ? PriceService::getUserPostPrice($uid, $cid) : $defaultPrice);
$vipRate = isset($fields['shop_vip_rate']) ? (float) $fields['shop_vip_rate'] : 1.0;

// Build tokenized proxy download items (never expose raw shop_downurls url)
$proxyDownloads = [];
if ($canDownload && !empty($downList)) {
    foreach ($downList as $idx => $item) {
        if (!is_array($item)) {
            continue;
        }
        $name = trim((string) ($item['name'] ?? ''));
        if ($name === '') {
            $name = '资源下载 ' . ($idx + 1);
        }
        $pwd = trim((string) ($item['pwd'] ?? ''));
        $token = '';
        if (isset($item['token']) && is_string($item['token']) && $item['token'] !== '') {
            $token = $item['token'];
        } elseif (class_exists(CryptoService::class)) {
            $token = CryptoService::makeDownloadToken($cid, (int) $idx);
        }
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
<aside class="ws-pay-card widget-box" data-resize="<?php echo $__e($resizePos); ?>" data-ws-cid="<?php echo $cid; ?>">
    <?php if ($canDownload): ?>
        <div class="ws-pay-card-status">
            <span>
                <svg class="ws-svg" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 9.9-1"/></svg>
                <?php echo $isPaidOwned ? '已获得下载权限' : '免费资源下载'; ?>
            </span>
            <span class="ws-badge ws-badge-success"><?php echo $isPaidOwned ? '已购' : '免费'; ?></span>
        </div>

        <?php if (!empty($proxyDownloads)): ?>
            <div class="ws-down-list">
                <?php foreach ($proxyDownloads as $dl): ?>
                    <div class="ws-down-row">
                        <a class="ws-btn ws-btn-primary ws-down-link" href="<?php echo $__e($dl['href']); ?>" target="_blank" rel="nofollow noopener noreferrer">
                            <svg class="ws-svg" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                            <span><?php echo $__e($dl['name']); ?></span>
                        </a>
                        <?php if ($dl['pwd'] !== ''): ?>
                            <button type="button" class="ws-btn ws-btn-soft ws-down-pwd" data-pwd="<?php echo $__e($dl['pwd']); ?>" title="点击复制提取密码">
                                <svg class="ws-svg" viewBox="0 0 24 24"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                                <span>密码</span>
                            </button>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="ws-empty" style="padding:14px 8px;">暂无可用下载地址</div>
        <?php endif; ?>
    <?php else: ?>
        <div class="ws-pay-price-box">
            <div class="ws-pay-price-main">
                <div>
                    <?php if ($noPrice === false): ?>
                        <span class="ws-badge ws-badge-boosvip">VIP 专享资源</span>
                    <?php elseif ($defaultPrice <= 0): ?>
                        <span class="ws-pay-price-val" style="color:var(--ws-success);">免费</span>
                    <?php else: ?>
                        <span class="ws-pay-price-val"><?php echo $__e($__fmt($defaultPrice)); ?></span>
                        <span class="ws-pay-price-unit"><?php echo $__e($coinName); ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($showSales && $salesCount > 0): ?>
                    <span class="ws-badge ws-badge-no">已售 <?php echo $salesCount; ?></span>
                <?php endif; ?>
            </div>

            <?php if ($defaultPrice > 0): ?>
                <div class="ws-pay-tiers">
                    <a class="ws-pay-tier" href="<?php echo $__e($vipPageUrl); ?>">
                        <span class="ws-badge ws-badge-vip"><?php echo $__e($vipName); ?></span>
                        <span>
                            <?php if ($vipPrice <= 0): ?>
                                <strong style="color:var(--ws-vip-dark);">免费下载</strong>
                            <?php else: ?>
                                <strong><?php echo $__e($__fmt($vipPrice) . ' ' . $coinName); ?></strong>
                                <?php if ($vipRate > 0 && $vipRate < 1): ?>
                                    <span class="ws-badge ws-badge-vip"><?php echo $__e($__fmt($vipRate * 10)); ?>折</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </span>
                    </a>
                    <a class="ws-pay-tier" href="<?php echo $__e($vipPageUrl); ?>">
                        <span class="ws-badge ws-badge-boosvip"><?php echo $__e($boosName); ?></span>
                        <span>
                            <?php if ($boosPrice <= 0): ?>
                                <strong style="color:var(--ws-boos-ink);">免费下载</strong>
                            <?php else: ?>
                                <strong><?php echo $__e($__fmt($boosPrice) . ' ' . $coinName); ?></strong>
                            <?php endif; ?>
                        </span>
                    </a>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($needsLoginForFree): ?>
            <a class="ws-btn ws-btn-primary ws-btn-lg ws-btn-block login-btn" href="<?php echo $__e($loginUrl); ?>" data-auth-open="login">
                <svg class="ws-svg" viewBox="0 0 24 24"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>
                <span>登录后免费下载</span>
            </a>
        <?php elseif (!$isLoggedIn && $shopMode === 'user_mod'): ?>
            <a class="ws-btn ws-btn-primary ws-btn-lg ws-btn-block login-btn" href="<?php echo $__e($loginUrl); ?>" data-auth-open="login">
                <svg class="ws-svg" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                <span>登录后购买</span>
            </a>
        <?php elseif ($userPrice === false): ?>
            <a class="ws-btn ws-btn-boos ws-btn-lg ws-btn-block" href="<?php echo $__e($vipPageUrl); ?>">
                <svg class="ws-svg" viewBox="0 0 24 24"><path d="M2 4l3 12h14l3-12-6 7-4-7-4 7-6-7zm3 16h14"/></svg>
                <span>升级 <?php echo $__e($vipName); ?> 解锁</span>
            </a>
        <?php else: ?>
            <button type="button"
                    class="ws-btn ws-btn-primary ws-btn-lg ws-btn-block js-pay-action"
                    data-cid="<?php echo $cid; ?>"
                    data-type="1"
                    data-info=""
                    data-price="<?php echo $__e($__fmt((float) $userPrice) . ' ' . $coinName); ?>">
                <svg class="ws-svg" viewBox="0 0 24 24"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                <span>购买下载权限（<?php echo $__e($__fmt((float) $userPrice) . ' ' . $coinName); ?>）</span>
            </button>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($demoUrl !== '' || ($diyLabel !== '' && $diyUrl !== '')): ?>
        <div class="ws-pay-sub-actions">
            <?php if ($demoUrl !== ''): ?>
                <a class="ws-btn ws-btn-ghost ws-btn-sm" href="<?php echo $__e($demoUrl); ?>" target="_blank" rel="nofollow noopener noreferrer">
                    <svg class="ws-svg" viewBox="0 0 24 24"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                    <span>演示预览</span>
                </a>
            <?php endif; ?>
            <?php if ($diyLabel !== '' && $diyUrl !== ''): ?>
                <a class="ws-btn ws-btn-soft ws-btn-sm" href="<?php echo $__e($diyUrl); ?>" target="_blank" rel="nofollow noopener noreferrer">
                    <span><?php echo $__e($diyLabel); ?></span>
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($showDownCount || $showModified || $showSales || !empty($extraInfo)): ?>
        <ul class="ws-pay-meta-list">
            <?php if ($showDownCount): ?>
                <li class="ws-pay-meta-item">
                    <span class="ws-pay-meta-k">资源数量</span>
                    <span class="ws-pay-meta-v"><?php echo count($downList); ?> 个文件</span>
                </li>
            <?php endif; ?>
            <?php if ($showModified && $modifiedDate !== ''): ?>
                <li class="ws-pay-meta-item">
                    <span class="ws-pay-meta-k">最近更新</span>
                    <span class="ws-pay-meta-v"><?php echo $__e($modifiedDate); ?></span>
                </li>
            <?php endif; ?>
            <?php if ($showSales): ?>
                <li class="ws-pay-meta-item">
                    <span class="ws-pay-meta-k">已售热度</span>
                    <span class="ws-pay-meta-v"><?php echo $salesCount; ?> 次购买</span>
                </li>
            <?php endif; ?>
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
                <li class="ws-pay-meta-item">
                    <span class="ws-pay-meta-k"><?php echo $__e($ek); ?></span>
                    <span class="ws-pay-meta-v"><?php echo $__e($ev); ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($footerText !== ''): ?>
        <div class="ws-pay-foot-tip"><?php echo nl2br($__e($footerText)); ?></div>
    <?php endif; ?>
</aside>

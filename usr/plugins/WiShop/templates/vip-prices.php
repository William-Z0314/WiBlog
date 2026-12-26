<?php
/**
 * WiShop Standalone VIP Pricing Marketing Page (/vip-prices)
 *
 * Sections:
 *  - Sticky top navigation (Home, User Center, Dark mode toggle)
 *  - Full-width VIP Hero banner
 *  - Responsive VIP package comparison grid (logged-in triggers .js-pay-action order_type=3; guest opens login)
 *  - Dual-column VIP Agreement & FAQ list
 *
 * Strictly PHP 7.4 compatible, zero external CDN, full XSS escaping, Light/Dark theme sync.
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

use TypechoPlugin\WiShop\Db;
use TypechoPlugin\WiShop\Services\VipService;

$__d = (isset($data) && is_array($data)) ? $data : [];
$__e = static function ($v): string {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
};
$__fmt = static function (float $num): string {
    $s = number_format($num, 2, '.', '');
    return rtrim(rtrim($s, '0'), '.');
};

$settings = isset($__d['settings']) && is_array($__d['settings'])
    ? $__d['settings']
    : (class_exists(Db::class) ? Db::settings() : []);

$coinName = (string) ($settings['shop_coin_name'] ?? '金币');
$coinRate = max(1, (int) ($settings['shop_coin_rate'] ?? 10));
$shopMode = (string) ($settings['shop_mode'] ?? 'all');

$packages = isset($__d['packages']) && is_array($__d['packages'])
    ? $__d['packages']
    : (class_exists(VipService::class) ? VipService::getPackages() : []);
$groups = isset($__d['vip_groups']) && is_array($__d['vip_groups'])
    ? $__d['vip_groups']
    : (class_exists(VipService::class) ? VipService::getGroups() : []);
$agreements = isset($__d['agreements']) && is_array($__d['agreements'])
    ? $__d['agreements']
    : (is_array($settings['shop_vip_agreement'] ?? null) ? $settings['shop_vip_agreement'] : []);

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

$userVipType = isset($__d['user_vip_type'])
    ? (string) $__d['user_vip_type']
    : ($isLoggedIn && class_exists(VipService::class) ? VipService::getUserVipType($uid) : 'no');

$siteTitle = 'WiShop';
$siteUrl = '/';
$pluginUrl = '/usr/plugins/WiShop';
$loginUrl = '/admin/login.php';
$nonce = (string) ($__d['nonce'] ?? '');
try {
    $opts = \Widget\Options::alloc();
    $siteTitle = (string) $opts->title;
    $siteUrl = rtrim((string) $opts->siteUrl, '/') . '/';
    $pluginUrl = rtrim((string) $opts->pluginUrl, '/') . '/WiShop';
    $loginUrl = rtrim((string) $opts->adminUrl, '/') . '/login.php?referer=' . rawurlencode($siteUrl . 'vip-prices');
    if ($nonce === '' && class_exists('\Widget\Security')) {
        $nonce = (string) \Widget\Security::alloc()->getToken($siteUrl . 'action/wishop');
    }
} catch (\Throwable $ex) {
    // keep defaults
}

$cssHref = $pluginUrl . '/assets/wishop-front.css';
$jsHref = $pluginUrl . '/assets/wishop-front.js';
if (is_file(dirname(__DIR__) . '/assets/wishop-front.min.css')) {
    $cssHref = $pluginUrl . '/assets/wishop-front.min.css';
}
if (is_file(dirname(__DIR__) . '/assets/wishop-front.min.js')) {
    $jsHref = $pluginUrl . '/assets/wishop-front.min.js';
}

$shopConfig = [
    'actionUrl'  => $siteUrl . 'action/wishop',
    'captchaUrl' => $siteUrl . 'action/wishop?do=captcha-img',
    'nonce'      => $nonce,
    'coinName'   => $coinName,
    'coinRate'   => $coinRate,
    'loggedIn'   => $isLoggedIn,
    'loginUrl'   => $loginUrl,
    'userUrl'    => $siteUrl . 'user',
    'vipUrl'     => $siteUrl . 'vip-prices',
    'shopMode'   => $shopMode,
];

$pkgCount = count($packages);
$gridClass = 'ws-vip-grid';
if ($pkgCount >= 4) {
    $gridClass .= ' is-cols-4';
} elseif ($pkgCount <= 2) {
    $gridClass .= ' is-cols-2';
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="wishop-nonce" content="<?php echo $__e($nonce); ?>">
    <title>开通 VIP 会员 - <?php echo $__e($siteTitle); ?></title>
    <script>(function(){try{var s=localStorage.getItem('wi-theme');if(s==='dark'||(!s&&window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches))document.documentElement.setAttribute('data-theme','dark');}catch(e){}})();</script>
    <link rel="stylesheet" href="<?php echo $__e($cssHref); ?>">
</head>
<body class="ws-standalone-body">
<header class="ws-topbar">
    <div class="ws-topbar-inner">
        <div class="ws-topbar-left">
            <a class="ws-brand" href="<?php echo $__e($siteUrl); ?>">
                <span class="ws-brand-dot">W</span>
                <span><?php echo $__e($siteTitle); ?></span>
            </a>
            <nav class="ws-topbar-nav" aria-label="快捷导航">
                <a class="ws-topbar-link" href="<?php echo $__e($siteUrl); ?>">返回首页</a>
                <a class="ws-topbar-link is-active" href="<?php echo $__e($siteUrl . 'vip-prices'); ?>">VIP 会员</a>
                <?php if ($isLoggedIn): ?>
                    <a class="ws-topbar-link" href="<?php echo $__e($siteUrl . 'user'); ?>">用户中心</a>
                <?php endif; ?>
            </nav>
        </div>
        <div class="ws-topbar-right">
            <?php if ($isLoggedIn): ?>
                <a class="ws-btn ws-btn-soft ws-btn-sm" href="<?php echo $__e($siteUrl . 'user/vip'); ?>">我的会员</a>
            <?php else: ?>
                <a class="ws-btn ws-btn-primary ws-btn-sm login-btn" href="<?php echo $__e($loginUrl); ?>" data-auth-open="login">登录 / 注册</a>
            <?php endif; ?>
            <button type="button" class="ws-icon-btn" data-ws-theme-toggle aria-label="切换深浅色主题" title="切换深浅色主题">
                <svg class="ws-svg ws-ico-moon" viewBox="0 0 24 24"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                <svg class="ws-svg ws-ico-sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
            </button>
        </div>
    </div>
</header>

<section class="ws-vip-hero">
    <div class="ws-vip-hero-inner">
        <div class="ws-vip-hero-badge">
            <svg class="ws-svg" viewBox="0 0 24 24"><path d="M6 3h12l4 6-10 13L2 9z"/></svg>
            <span>会员特权计划</span>
        </div>
        <h1 class="ws-vip-hero-title">开通本站 VIP · 畅享全站精选资源</h1>
        <p class="ws-vip-hero-sub">支持多种周期灵活选择，立即解锁会员免费资源、专属折扣与高额每日下载配额</p>
    </div>
</section>

<main class="ws-container" style="margin-top:-32px;position:relative;z-index:3;">
    <?php if (empty($packages)): ?>
        <div class="ws-card">
            <div class="ws-empty">暂未配置 VIP 会员套餐，请联系管理员在「商城设置 → VIP 会员配置」中添加套餐。</div>
        </div>
    <?php else: ?>
        <div class="<?php echo $__e($gridClass); ?>">
            <?php foreach ($packages as $dayKey => $pkg):
                if (!is_array($pkg)) {
                    continue;
                }
                $dayNum = (int) ($pkg['day_num'] ?? $dayKey);
                $isBoos = ($dayNum >= 9999);
                $groupKey = $isBoos ? 'boosvip' : 'vip';
                $pkgTitle = (string) ($pkg['title'] ?? ($isBoos ? '永久会员' : ($dayNum . '天会员')));
                $coinPrice = (float) ($pkg['coin_price'] ?? 0);
                $rmbPrice = isset($pkg['rmb_price']) ? (float) $pkg['rmb_price'] : round($coinPrice / $coinRate, 2);
                $grp = isset($groups[$groupKey]) && is_array($groups[$groupKey]) ? $groups[$groupKey] : [];
                $downLimit = (int) ($grp['down_limit'] ?? ($isBoos ? 99 : 10));
                $perks = isset($pkg['desc']) && is_array($pkg['desc']) ? $pkg['desc'] : (isset($grp['desc']) && is_array($grp['desc']) ? $grp['desc'] : []);
                if (empty($perks)) {
                    $perks = [
                        '每日免费资源下载配额 ' . $downLimit . ' 次',
                        $isBoos ? '永久会员专属资源全站免费下载' : 'VIP 专属资源免费下载或享折扣价',
                        '会员专属标识与售后工单优先处理',
                    ];
                }

                $btnLabel = '立即开通';
                $btnDisabled = false;
                if ($isLoggedIn) {
                    if ($userVipType === 'boosvip') {
                        $btnLabel = '已获得最高权限';
                        $btnDisabled = true;
                    } elseif ($userVipType === 'vip') {
                        $btnLabel = $isBoos ? '立即升级永久' : '立即续费';
                    }
                } else {
                    $btnLabel = '登录后开通';
                }
                ?>
                <article class="ws-vip-plan<?php echo $isBoos ? ' is-boosvip' : ''; ?>">
                    <div class="ws-vip-plan-top">
                        <div class="ws-vip-plan-head">
                            <h2 class="ws-vip-plan-name"><?php echo $__e($pkgTitle); ?></h2>
                            <span class="ws-vip-plan-dur"><?php echo $isBoos ? '永久有效' : ($dayNum . ' 天'); ?></span>
                        </div>
                        <div class="ws-vip-plan-price">
                            <span class="ws-vip-plan-num"><?php echo $__e($__fmt($coinPrice)); ?></span>
                            <span class="ws-vip-plan-unit"><?php echo $__e($coinName); ?>（约 ￥<?php echo $__e(number_format($rmbPrice, 2)); ?>）</span>
                        </div>
                        <div class="ws-vip-plan-daily">
                            <?php if ($isBoos): ?>
                                一次开通 · 终身尊享全部特权
                            <?php elseif ($dayNum > 0): ?>
                                折合每天约 <?php echo $__e($__fmt($coinPrice / $dayNum)); ?> <?php echo $__e($coinName); ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="ws-vip-plan-body">
                        <ul class="ws-vip-perks">
                            <?php foreach ($perks as $pk): ?>
                                <li>
                                    <svg class="ws-svg" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
                                    <span><?php echo $__e($pk); ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>

                        <div class="ws-vip-plan-foot">
                            <?php if (!$isLoggedIn): ?>
                                <a class="ws-btn <?php echo $isBoos ? 'ws-btn-boos' : 'ws-btn-vip'; ?> ws-btn-lg ws-btn-block login-btn"
                                   href="<?php echo $__e($loginUrl); ?>"
                                   data-auth-open="login">
                                    <?php echo $__e($btnLabel); ?>
                                </a>
                            <?php elseif ($btnDisabled): ?>
                                <button type="button" class="ws-btn ws-btn-lg ws-btn-block is-disabled" disabled>
                                    <?php echo $__e($btnLabel); ?>
                                </button>
                            <?php else: ?>
                                <button type="button"
                                        class="ws-btn <?php echo $isBoos ? 'ws-btn-boos' : 'ws-btn-vip'; ?> ws-btn-lg ws-btn-block js-pay-action"
                                        data-cid="0"
                                        data-type="3"
                                        data-info="<?php echo $dayNum; ?>"
                                        data-title="<?php echo $__e($pkgTitle); ?>"
                                        data-price="<?php echo $__e($__fmt($coinPrice) . ' ' . $coinName); ?>">
                                    <?php echo $__e($btnLabel); ?>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($agreements)): ?>
        <section style="margin-top:34px;">
            <div class="ws-home-head">
                <h2 class="ws-home-title">会员开通协议与常见问题</h2>
                <p class="ws-home-desc">开通会员前请仔细阅读以下权益与服务说明</p>
            </div>
            <div class="ws-vip-faq-grid">
                <?php $faqIdx = 0; foreach ($agreements as $ag):
                    $text = is_array($ag) ? trim((string) ($ag['content'] ?? '')) : trim((string) $ag);
                    if ($text === '') {
                        continue;
                    }
                    $faqIdx++;
                    ?>
                    <div class="ws-vip-faq-item">
                        <span class="ws-vip-faq-idx"><?php echo $faqIdx; ?></span>
                        <span><?php echo $__e($text); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</main>

<footer class="ws-footer-mini">
    &copy; <?php echo date('Y'); ?> <a href="<?php echo $__e($siteUrl); ?>"><?php echo $__e($siteTitle); ?></a> · VIP 会员服务
</footer>

<script>window.WiShopConfig=<?php echo json_encode($shopConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;</script>
<script defer src="<?php echo $__e($jsHref); ?>"></script>
</body>
</html>

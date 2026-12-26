<?php
/**
 * WiShop Frontend User Center (/user & /user/{tab})
 *
 * 9 Tabs (auto-trimmed by global settings):
 *  - profile : avatar upload, nickname/QQ/bio, email, password
 *  - coin    : balance hero + daily check-in, recharge packages, instructions, CDK redeem + captcha, recent 10 records
 *  - vip     : identity card + 4-cell quota board, agreement, VIP package grid, CDK redeem, recent 10 records
 *  - order   : recent 20 paid post orders + expiry status
 *  - down    : recent 20 grouped download logs
 *  - fav     : connected to wi_post_favs 2/3-col card grid + pagination + quick unfav
 *  - aff     : copy referral link, 4-cell commission stats + withdraw, invited user wall, instructions, recent 20 records
 *  - ticket  : list (4-state counts) / new (multipart attachment <=1MB) / view (auto-close status 2 -> 3 + delete)
 *  - tougao  : user posts by status (publish/draft/waiting/trash) with price & edit links
 *
 * Strictly PHP 7.4 compatible, zero external CDN, full XSS escaping, Light/Dark theme sync, responsive <992px.
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

use Typecho\Db as TypechoDb;
use TypechoPlugin\WiShop\Db;
use TypechoPlugin\WiShop\Services\AffiliateService;
use TypechoPlugin\WiShop\Services\OrderService;
use TypechoPlugin\WiShop\Services\PriceService;
use TypechoPlugin\WiShop\Services\TicketService;
use TypechoPlugin\WiShop\Services\VipService;
use TypechoPlugin\WiShop\Services\WalletService;

$__d = (isset($data) && is_array($data)) ? $data : [];
$__e = static function ($v): string {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
};
$__fmt = static function (float $num): string {
    $s = number_format($num, 2, '.', '');
    return rtrim(rtrim($s, '0'), '.');
};
$__mask = static function (string $name): string {
    $len = mb_strlen($name, 'UTF-8');
    if ($len <= 1) {
        return '*';
    }
    if ($len === 2) {
        return mb_substr($name, 0, 1, 'UTF-8') . '*';
    }
    return mb_substr($name, 0, 1, 'UTF-8') . str_repeat('*', min(3, $len - 2)) . mb_substr($name, -1, 1, 'UTF-8');
};

$userObj = $__d['user'] ?? ($user ?? null);
if (!is_object($userObj) && class_exists('\Widget\User')) {
    try {
        $userObj = \Widget\User::alloc();
    } catch (\Throwable $ex) {
        $userObj = null;
    }
}
if (!is_object($userObj) || !$userObj->hasLogin()) {
    return;
}

$uid = (int) $userObj->uid;
$userName = (string) $userObj->name;
$screenName = trim((string) $userObj->screenName);
if ($screenName === '') {
    $screenName = $userName;
}
$userMail = (string) $userObj->mail;
$userCreated = (int) ($userObj->created ?? 0);
$initial = $screenName !== ''
    ? (function_exists('mb_substr') ? mb_substr($screenName, 0, 1, 'UTF-8') : substr($screenName, 0, 1))
    : 'U';

$canAdmin = false;
try {
    $canAdmin = (bool) $userObj->pass('contributor', true);
} catch (\Throwable $ex) {
    $canAdmin = false;
}

$settings = isset($__d['settings']) && is_array($__d['settings'])
    ? $__d['settings']
    : (class_exists(Db::class) ? Db::settings() : []);

$shopMode = (string) ($settings['shop_mode'] ?? 'all');
$shopActive = ($shopMode !== 'close');
$affEnabled = $shopActive && !empty($settings['shop_aff_enabled']);
$ticketEnabled = !isset($settings['shop_tickets_enabled']) || !empty($settings['shop_tickets_enabled']);
$tougaoEnabled = !isset($settings['shop_tougao_enabled']) || !empty($settings['shop_tougao_enabled']);
$coinName = (string) ($settings['shop_coin_name'] ?? '金币');
$coinRate = max(1, (int) ($settings['shop_coin_rate'] ?? 10));
$coinPayMin = max(1, (int) ($settings['shop_coin_pay_min'] ?? 1));
$coinPayMax = max($coinPayMin, (int) ($settings['shop_coin_pay_max'] ?? 9999));
$checkinEnabled = !empty($settings['shop_checkin_enabled']);
$checkinCoin = (float) ($settings['shop_checkin_coin'] ?? 0.5);
$cdkEnabled = !array_key_exists('is_site_cdk_pay', $settings) || !empty($settings['is_site_cdk_pay']);
$cdkBuyLink = trim((string) ($settings['site_cdk_pay_link'] ?? ''));
if (preg_match('/^\s*(?:javascript|vbscript|data):/i', $cdkBuyLink)) {
    $cdkBuyLink = '';
}
$postExpireDays = max(0, (int) ($settings['shop_post_pay_expire_day'] ?? 0));
$minWithdraw = max(0.01, (float) ($settings['shop_aff_min_withdraw'] ?? 10));

$tabs = [
    'profile' => '基本信息',
];
if ($shopActive) {
    $tabs['coin'] = '我的余额';
    $tabs['vip'] = '我的会员';
    $tabs['order'] = '我的订单';
    $tabs['down'] = '下载记录';
}
$tabs['fav'] = '我的收藏';
if ($affEnabled) {
    $tabs['aff'] = '我的推广';
}
if ($ticketEnabled) {
    $tabs['ticket'] = '我的工单';
}
if ($tougaoEnabled) {
    $tabs['tougao'] = '我的投稿';
}

$tab = (string) ($__d['tab'] ?? ($tab ?? 'profile'));
if (!array_key_exists($tab, $tabs)) {
    $tab = 'profile';
}

$userRow = isset($__d['user_row']) && is_array($__d['user_row'])
    ? $__d['user_row']
    : (class_exists(WalletService::class) ? WalletService::ensureUserRow($uid) : []);
$balance = isset($__d['balance'])
    ? (float) $__d['balance']
    : (float) ($userRow['coin_balance'] ?? 0);
$vipData = isset($__d['vip_data']) && is_array($__d['vip_data'])
    ? $__d['vip_data']
    : (class_exists(VipService::class) ? VipService::getUserVipData($uid) : [
        'type'     => 'no',
        'name'     => '普通用户',
        'end_date' => '',
        'downnums' => ['total' => 5, 'used' => 0, 'not' => 5, 'rate' => 0],
    ]);

$vipType = (string) ($vipData['type'] ?? 'no');
$vipName = (string) ($vipData['name'] ?? '普通用户');
$vipEnd = (string) ($vipData['end_date'] ?? '');
$downNums = is_array($vipData['downnums'] ?? null) ? $vipData['downnums'] : ['total' => 5, 'used' => 0, 'not' => 5, 'rate' => 0];
$badgeClass = $vipType === 'boosvip' ? 'ws-badge-boosvip' : ($vipType === 'vip' ? 'ws-badge-vip' : 'ws-badge-no');

$siteTitle = 'WiShop';
$siteUrl = '/';
$pluginUrl = '/usr/plugins/WiShop';
$adminUrl = '/admin/';
$logoutUrl = '/action/logout';
$nonce = (string) ($__d['nonce'] ?? '');
try {
    $opts = \Widget\Options::alloc();
    $siteTitle = (string) $opts->title;
    $siteUrl = rtrim((string) $opts->siteUrl, '/') . '/';
    $pluginUrl = rtrim((string) $opts->pluginUrl, '/') . '/WiShop';
    $adminUrl = rtrim((string) $opts->adminUrl, '/') . '/';
    $logoutUrl = (string) $opts->logoutUrl;
    if ($nonce === '' && class_exists('\Widget\Security')) {
        $nonce = (string) \Widget\Security::alloc()->getToken($siteUrl . 'action/wishop');
    }
} catch (\Throwable $ex) {
    // defaults
}

$avatarUrl = trim((string) ($__d['avatar_url'] ?? ''));
if ($avatarUrl === '' && class_exists('\Typecho\Db')) {
    try {
        $avRow = \Typecho\Db::get()->fetchRow(
            \Typecho\Db::get()->select('str_value')->from('table.wi_settings')->where('k = ?', 'user_avatar_' . $uid)->limit(1)
        );
        if ($avRow && !empty($avRow['str_value'])) {
            $avatarUrl = trim((string) $avRow['str_value']);
        }
    } catch (\Throwable $ex) {
        $avatarUrl = '';
    }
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
    'loggedIn'   => true,
    'loginUrl'   => $adminUrl . 'login.php',
    'userUrl'    => $siteUrl . 'user',
    'vipUrl'     => $siteUrl . 'vip-prices',
    'shopMode'   => $shopMode,
];

$userBase = $siteUrl . 'user/';
$dbConn = \Typecho\Db::get();
$prefix = $dbConn->getPrefix();
$postPermalink = static function (int $cid) use ($siteUrl): string {
    return $siteUrl . 'archives/' . $cid . '/';
};

$tabIcons = [
    'profile' => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
    'coin'    => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 0 1 5 0c0 1.5-2.5 2-2.5 3.5"/><line x1="12" y1="16.5" x2="12.01" y2="16.5"/>',
    'vip'     => '<path d="M2 4l3 12h14l3-12-6 7-4-7-4 7-6-7zm3 16h14"/>',
    'order'   => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
    'down'    => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
    'fav'     => '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
    'aff'     => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/>',
    'ticket'  => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
    'tougao'  => '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>',
];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="wishop-nonce" content="<?php echo $__e($nonce); ?>">
    <title><?php echo $__e($tabs[$tab] . ' - 用户中心 - ' . $siteTitle); ?></title>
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
                <a class="ws-topbar-link is-active" href="<?php echo $__e($siteUrl . 'user'); ?>">用户中心</a>
                <?php if ($shopActive): ?>
                    <a class="ws-topbar-link" href="<?php echo $__e($siteUrl . 'vip-prices'); ?>">VIP 会员</a>
                <?php endif; ?>
            </nav>
        </div>
        <div class="ws-topbar-right">
            <?php if ($canAdmin): ?>
                <a class="ws-btn ws-btn-ghost ws-btn-sm" href="<?php echo $__e($adminUrl); ?>">进入后台</a>
            <?php endif; ?>
            <button type="button" class="ws-icon-btn" data-ws-theme-toggle aria-label="切换深浅色主题" title="切换深浅色主题">
                <svg class="ws-svg ws-ico-moon" viewBox="0 0 24 24"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                <svg class="ws-svg ws-ico-sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
            </button>
            <a class="ws-btn ws-btn-ghost ws-btn-sm" href="<?php echo $__e($logoutUrl); ?>">退出</a>
        </div>
    </div>
</header>

<main class="ws-container">
    <!-- Mobile Horizontal Tab Bar (<992px) -->
    <nav class="ws-uc-mobile-bar" aria-label="用户中心移动导航">
        <?php foreach ($tabs as $tKey => $tName): ?>
            <a class="ws-uc-mobile-pill<?php echo $tab === $tKey ? ' is-active' : ''; ?>" href="<?php echo $__e($userBase . $tKey); ?>">
                <svg class="ws-svg" style="width:14px;height:14px;" viewBox="0 0 24 24"><?php echo $tabIcons[$tKey] ?? ''; ?></svg>
                <span><?php echo $__e($tName); ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="ws-uc-grid">
        <!-- Sticky Left Sidebar -->
        <aside class="ws-uc-aside">
            <div class="ws-card ws-uc-profile-card">
                <div class="ws-avatar">
                    <?php if ($avatarUrl !== ''): ?>
                        <img src="<?php echo $__e($avatarUrl); ?>" alt="<?php echo $__e($screenName); ?>" data-ws-avatar-img width="68" height="68">
                    <?php else: ?>
                        <?php echo $__e($initial); ?>
                    <?php endif; ?>
                </div>
                <h2 class="ws-uc-name"><?php echo $__e($screenName); ?></h2>
                <div class="ws-uc-handle">@<?php echo $__e($userName); ?> · UID <?php echo $uid; ?></div>
                <div>
                    <span class="ws-badge <?php echo $__e($badgeClass); ?>" title="<?php echo $__e($vipEnd !== '' ? ('到期：' . $vipEnd) : $vipName); ?>">
                        <?php echo $__e($vipName); ?>
                    </span>
                </div>
                <div class="ws-uc-expire">
                    <?php if ($vipType === 'boosvip'): ?>
                        永久有效 · 尊享全站权益
                    <?php elseif ($vipType === 'vip' && $vipEnd !== ''): ?>
                        会员到期：<?php echo $__e($vipEnd); ?>
                    <?php elseif ($userCreated > 0): ?>
                        注册时间：<?php echo $__e(date('Y-m-d', $userCreated)); ?>
                    <?php endif; ?>
                </div>

                <?php if ($shopActive): ?>
                    <div class="ws-uc-quota-mini">
                        <div class="ws-uc-quota-cell">
                            <span class="ws-uc-quota-val"><?php echo (int) ($downNums['total'] ?? 0); ?></span>
                            <span class="ws-uc-quota-lbl">每日限额</span>
                        </div>
                        <div class="ws-uc-quota-cell">
                            <span class="ws-uc-quota-val"><?php echo (int) ($downNums['used'] ?? 0); ?></span>
                            <span class="ws-uc-quota-lbl">今日已用</span>
                        </div>
                        <div class="ws-uc-quota-cell">
                            <span class="ws-uc-quota-val" style="color:var(--ws-accent);"><?php echo (int) ($downNums['not'] ?? 0); ?></span>
                            <span class="ws-uc-quota-lbl">今日剩余</span>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <nav class="ws-card ws-uc-nav" aria-label="用户中心菜单">
                <?php foreach ($tabs as $tKey => $tName): ?>
                    <a class="ws-uc-nav-link<?php echo $tab === $tKey ? ' is-active' : ''; ?>" href="<?php echo $__e($userBase . $tKey); ?>">
                        <svg class="ws-svg" viewBox="0 0 24 24"><?php echo $tabIcons[$tKey] ?? ''; ?></svg>
                        <span><?php echo $__e($tName); ?></span>
                    </a>
                <?php endforeach; ?>
                <a class="ws-uc-nav-link is-logout" href="<?php echo $__e($logoutUrl); ?>">
                    <svg class="ws-svg" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                    <span>退出登录</span>
                </a>
            </nav>
        </aside>

        <!-- Right Main Content Area -->
        <section class="ws-uc-main">
            <?php if ($tab === 'profile'): ?>
                <!-- TAB 1: PROFILE -->
                <div class="ws-card">
                    <div class="ws-card-head">
                        <h1 class="ws-card-title">基本资料与头像</h1>
                    </div>
                    <div class="ws-card-body">
                        <div style="display:flex;align-items:center;gap:16px;margin-bottom:18px;padding-bottom:16px;border-bottom:1px solid var(--ws-border);">
                            <div class="ws-avatar" style="margin:0;width:60px;height:60px;font-size:20px;">
                                <?php if ($avatarUrl !== ''): ?>
                                    <img src="<?php echo $__e($avatarUrl); ?>" alt="<?php echo $__e($screenName); ?>" data-ws-avatar-img width="60" height="60">
                                <?php else: ?>
                                    <?php echo $__e($initial); ?>
                                <?php endif; ?>
                            </div>
                            <div>
                                <label class="ws-btn ws-btn-soft ws-btn-sm" style="cursor:pointer;">
                                    <span>更换头像（≤1MB）</span>
                                    <input type="file" class="js-ws-avatar-input" accept="image/jpeg,image/png,image/gif,image/webp" hidden>
                                </label>
                                <div style="font-size:12px;color:var(--ws-muted);margin-top:6px;">支持 JPG / PNG / GIF / WebP，建议正方形图片</div>
                            </div>
                        </div>

                        <form class="js-ws-ajax-form" data-action="profile-save" data-reload="1">
                            <div class="ws-form-grid">
                                <div class="ws-field">
                                    <label class="ws-label" for="wsScreenName">昵称</label>
                                    <input class="ws-input" id="wsScreenName" type="text" name="screenName" value="<?php echo $__e($screenName); ?>" required maxlength="32">
                                </div>
                                <div class="ws-field">
                                    <label class="ws-label" for="wsQq">联系 QQ</label>
                                    <input class="ws-input" id="wsQq" type="text" name="qq" value="<?php echo $__e((string) ($userRow['qq'] ?? '')); ?>" maxlength="20" placeholder="选填，便于售后或提现联系">
                                </div>
                                <div class="ws-field is-full">
                                    <label class="ws-label" for="wsBio">个人简介</label>
                                    <textarea class="ws-textarea" id="wsBio" name="bio" maxlength="500" placeholder="介绍一下你自己…"><?php echo $__e((string) ($userRow['bio'] ?? '')); ?></textarea>
                                </div>
                            </div>
                            <div style="margin-top:14px;">
                                <button type="submit" class="ws-btn ws-btn-primary">保存基本信息</button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="ws-card">
                    <div class="ws-card-head">
                        <h2 class="ws-card-title">修改绑定邮箱</h2>
                    </div>
                    <div class="ws-card-body">
                        <form class="js-ws-ajax-form" data-action="profile-email" data-reload="1">
                            <div class="ws-form-grid">
                                <div class="ws-field">
                                    <label class="ws-label">当前邮箱</label>
                                    <input class="ws-input" type="email" value="<?php echo $__e($userMail); ?>" disabled>
                                </div>
                                <div class="ws-field">
                                    <label class="ws-label" for="wsNewMail">新邮箱地址</label>
                                    <input class="ws-input" id="wsNewMail" type="email" name="new_email" required placeholder="输入新的常用邮箱">
                                </div>
                            </div>
                            <div style="margin-top:14px;">
                                <button type="submit" class="ws-btn ws-btn-primary">更新邮箱</button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="ws-card">
                    <div class="ws-card-head">
                        <h2 class="ws-card-title">修改登录密码</h2>
                    </div>
                    <div class="ws-card-body">
                        <form class="js-ws-ajax-form" data-action="profile-password">
                            <div class="ws-form-grid">
                                <div class="ws-field is-full">
                                    <label class="ws-label" for="wsOldPwd">当前密码</label>
                                    <input class="ws-input" id="wsOldPwd" type="password" name="old_password" required autocomplete="current-password">
                                </div>
                                <div class="ws-field">
                                    <label class="ws-label" for="wsNewPwd">新密码</label>
                                    <input class="ws-input" id="wsNewPwd" type="password" name="new_password" required minlength="6" autocomplete="new-password" placeholder="至少 6 位字符">
                                </div>
                                <div class="ws-field">
                                    <label class="ws-label" for="wsConfirmPwd">确认新密码</label>
                                    <input class="ws-input" id="wsConfirmPwd" type="password" name="confirm_password" required minlength="6" autocomplete="new-password">
                                </div>
                            </div>
                            <div style="margin-top:14px;">
                                <button type="submit" class="ws-btn ws-btn-primary">修改密码</button>
                            </div>
                        </form>
                    </div>
                </div>

            <?php elseif ($tab === 'coin'): ?>
                <!-- TAB 2: COIN WALLET -->
                <?php
                $checkedIn = $checkinEnabled && class_exists(WalletService::class) ? WalletService::isTodayCheckedIn($uid) : false;
                $rawPkgs = (string) ($settings['shop_coin_packages'] ?? '1,10,50,100,300,500,1000,5000');
                $coinPkgs = [];
                foreach (explode(',', $rawPkgs) as $p) {
                    $v = (int) trim($p);
                    if ($v >= $coinPayMin && $v <= $coinPayMax) {
                        $coinPkgs[] = $v;
                    }
                }
                if (empty($coinPkgs)) {
                    $coinPkgs = [10, 50, 100, 300];
                }
                $firstCoinPkg = $coinPkgs[0];
                $coinDescRaw = (string) ($settings['shop_coin_pay_desc'] ?? '');
                $coinDescList = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $coinDescRaw) ?: [])));
                $coinOrders = class_exists(OrderService::class) ? OrderService::listUserOrders($uid, OrderService::ORDER_TYPE_RECHARGE, 10) : [];
                ?>
                <div class="ws-balance-hero">
                    <div>
                        <div class="ws-balance-hero-lbl">当前可用 <?php echo $__e($coinName); ?> 余额（汇率：1 元 = <?php echo $coinRate; ?> <?php echo $__e($coinName); ?>）</div>
                        <div class="ws-balance-hero-val">
                            <?php echo $__e($__fmt($balance)); ?><span class="ws-balance-hero-unit"><?php echo $__e($coinName); ?></span>
                        </div>
                    </div>
                    <?php if ($checkinEnabled): ?>
                        <button type="button"
                                class="ws-btn ws-checkin-btn js-ws-checkin<?php echo $checkedIn ? ' is-done' : ''; ?>"
                                <?php echo $checkedIn ? 'disabled' : ''; ?>>
                            <svg class="ws-svg" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                            <span><?php echo $checkedIn ? '今日已签到' : ('每日签到 +' . $__fmt($checkinCoin) . ' ' . $coinName); ?></span>
                        </button>
                    <?php endif; ?>
                </div>

                <div class="ws-card">
                    <div class="ws-card-head">
                        <h1 class="ws-card-title">在线充值 <?php echo $__e($coinName); ?></h1>
                        <span style="font-size:12px;color:var(--ws-muted);">单笔限额 <?php echo $coinPayMin; ?> ~ <?php echo $coinPayMax; ?> <?php echo $__e($coinName); ?></span>
                    </div>
                    <div class="ws-card-body">
                        <div class="ws-coin-grid">
                            <?php foreach ($coinPkgs as $idx => $amt): ?>
                                <button type="button" class="ws-coin-pkg<?php echo $idx === 0 ? ' is-selected' : ''; ?>" data-coin="<?php echo $amt; ?>">
                                    <span class="ws-coin-pkg-num"><?php echo $amt; ?> <?php echo $__e($coinName); ?></span>
                                    <span class="ws-coin-pkg-rmb">￥<?php echo $__e(number_format($amt / $coinRate, 2)); ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>

                        <div class="ws-input-row" style="max-width:460px;">
                            <input type="number" class="ws-input" data-ws-coin-input min="<?php echo $coinPayMin; ?>" max="<?php echo $coinPayMax; ?>" step="1" value="<?php echo $firstCoinPkg; ?>" placeholder="自定义充值数量">
                            <button type="button"
                                    class="ws-btn ws-btn-primary ws-btn-lg js-pay-action"
                                    data-ws-coin-submit
                                    data-cid="0"
                                    data-type="2"
                                    data-info="<?php echo $firstCoinPkg; ?>"
                                    data-title="<?php echo $__e($coinName . '余额充值'); ?>">
                                立即充值 <?php echo $firstCoinPkg; ?> <?php echo $__e($coinName); ?>
                            </button>
                        </div>

                        <?php if (!empty($coinDescList)): ?>
                            <div style="margin-top:16px;padding-top:14px;border-top:1px solid var(--ws-border);">
                                <div style="font-size:13px;font-weight:700;color:var(--ws-ink);margin-bottom:6px;">充值说明</div>
                                <ol class="ws-note-list">
                                    <?php foreach ($coinDescList as $line): ?>
                                        <li><?php echo $__e($line); ?></li>
                                    <?php endforeach; ?>
                                </ol>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($cdkEnabled): ?>
                    <div class="ws-card">
                        <div class="ws-card-head">
                            <h2 class="ws-card-title">CDK 卡密兑换 <?php echo $__e($coinName); ?></h2>
                            <?php if ($cdkBuyLink !== ''): ?>
                                <a class="ws-btn ws-btn-soft ws-btn-sm" href="<?php echo $__e($cdkBuyLink); ?>" target="_blank" rel="nofollow noopener noreferrer">购买卡密 ↗</a>
                            <?php endif; ?>
                        </div>
                        <div class="ws-card-body">
                            <form class="js-ws-ajax-form" data-action="cdk-redeem" data-reload="1">
                                <input type="hidden" name="captcha_token" value="">
                                <div class="ws-form-grid">
                                    <div class="ws-field">
                                        <label class="ws-label" for="wsCoinCdk">卡密代码</label>
                                        <input class="ws-input" id="wsCoinCdk" type="text" name="code" required autocomplete="off" placeholder="请输入余额充值卡密">
                                    </div>
                                    <div class="ws-field">
                                        <label class="ws-label" for="wsCoinCap">图形验证码</label>
                                        <div class="ws-captcha-wrap">
                                            <input class="ws-input" id="wsCoinCap" type="text" name="captcha_code" required maxlength="8" autocomplete="off" placeholder="输入验证码">
                                            <img class="ws-captcha-img" data-ws-captcha-img data-ws-autoload="1" data-src="<?php echo $__e($siteUrl . 'action/wishop?do=captcha-img'); ?>" alt="点击刷新验证码" title="点击刷新验证码">
                                        </div>
                                    </div>
                                </div>
                                <div style="margin-top:14px;">
                                    <button type="submit" class="ws-btn ws-btn-primary">立即兑换</button>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="ws-card">
                    <div class="ws-card-head">
                        <h2 class="ws-card-title">最近 10 条充值记录</h2>
                    </div>
                    <div class="ws-table-wrap">
                        <?php if (empty($coinOrders)): ?>
                            <div class="ws-empty">暂无充值记录</div>
                        <?php else: ?>
                            <table class="ws-table">
                                <thead>
                                    <tr>
                                        <th>订单号</th>
                                        <th>支付方式</th>
                                        <th>支付金额</th>
                                        <th>支付时间</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($coinOrders as $ord): ?>
                                        <tr>
                                            <td><code><?php echo $__e($ord['order_trade_no'] ?? ''); ?></code></td>
                                            <td><?php echo $__e(OrderService::payTypeLabel((int) ($ord['pay_type'] ?? 0))); ?></td>
                                            <td><strong>￥<?php echo $__e(number_format((float) ($ord['pay_price'] ?? 0), 2)); ?></strong></td>
                                            <td><?php echo $__e(!empty($ord['pay_time']) ? date('Y-m-d H:i', (int) $ord['pay_time']) : '-'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>

            <?php elseif ($tab === 'vip'): ?>
                <!-- TAB 3: VIP MEMBERSHIP -->
                <?php
                $packages = class_exists(VipService::class) ? VipService::getPackages() : [];
                $groups = class_exists(VipService::class) ? VipService::getGroups() : [];
                $agreements = is_array($settings['shop_vip_agreement'] ?? null) ? $settings['shop_vip_agreement'] : [];
                $vipOrders = class_exists(OrderService::class) ? OrderService::listUserOrders($uid, OrderService::ORDER_TYPE_VIP, 10) : [];
                $heroCls = $vipType === 'boosvip' ? 'is-boosvip' : ($vipType === 'vip' ? 'is-vip' : '');
                ?>
                <div class="ws-balance-hero <?php echo $__e($heroCls); ?>">
                    <div>
                        <div class="ws-balance-hero-lbl">当前会员身份</div>
                        <div class="ws-balance-hero-val" style="font-size:24px;"><?php echo $__e($vipName); ?></div>
                        <div style="margin-top:4px;font-size:12.5px;opacity:0.9;">
                            <?php if ($vipType === 'boosvip'): ?>
                                永久会员 · 终身享有全站尊享权限
                            <?php elseif ($vipType === 'vip' && $vipEnd !== ''): ?>
                                有效期至：<?php echo $__e($vipEnd); ?>
                            <?php else: ?>
                                升级 VIP 解锁会员免费资源与折扣特权
                            <?php endif; ?>
                        </div>
                    </div>
                    <a class="ws-btn ws-checkin-btn" href="<?php echo $__e($siteUrl . 'vip-prices'); ?>">权益对比页 ↗</a>
                </div>

                <div class="ws-stat-grid-4">
                    <div class="ws-stat-box">
                        <div class="ws-stat-num"><?php echo (int) ($downNums['total'] ?? 0); ?></div>
                        <div class="ws-stat-label">每日免费下载上限</div>
                    </div>
                    <div class="ws-stat-box">
                        <div class="ws-stat-num"><?php echo (int) ($downNums['used'] ?? 0); ?></div>
                        <div class="ws-stat-label">今日已用次数</div>
                    </div>
                    <div class="ws-stat-box">
                        <div class="ws-stat-num" style="color:var(--ws-accent);"><?php echo (int) ($downNums['not'] ?? 0); ?></div>
                        <div class="ws-stat-label">今日剩余次数</div>
                    </div>
                    <div class="ws-stat-box">
                        <div class="ws-stat-num"><?php echo (int) ($downNums['rate'] ?? 0); ?>%</div>
                        <div class="ws-stat-label">今日配额使用率</div>
                    </div>
                </div>

                <div class="ws-card">
                    <div class="ws-card-head">
                        <h1 class="ws-card-title">开通 / 续费 VIP 套餐</h1>
                    </div>
                    <div class="ws-card-body">
                        <?php if (empty($packages)): ?>
                            <div class="ws-empty">暂未配置 VIP 套餐</div>
                        <?php else: ?>
                            <div class="ws-vip-grid<?php echo count($packages) <= 2 ? ' is-cols-2' : ''; ?>">
                                <?php foreach ($packages as $dayKey => $pkg):
                                    $dayNum = (int) ($pkg['day_num'] ?? $dayKey);
                                    $isBoos = ($dayNum >= 9999);
                                    $pkgTitle = (string) ($pkg['title'] ?? ($isBoos ? '永久会员' : ($dayNum . '天会员')));
                                    $coinPrice = (float) ($pkg['coin_price'] ?? 0);
                                    $perks = is_array($pkg['desc'] ?? null) ? $pkg['desc'] : [];
                                    $btnText = '立即开通';
                                    $disabled = false;
                                    if ($vipType === 'boosvip') {
                                        $btnText = '已获得权限';
                                        $disabled = true;
                                    } elseif ($vipType === 'vip') {
                                        $btnText = $isBoos ? '立即升级' : '立即续费';
                                    }
                                    ?>
                                    <article class="ws-vip-plan<?php echo $isBoos ? ' is-boosvip' : ''; ?>">
                                        <div class="ws-vip-plan-top">
                                            <div class="ws-vip-plan-head">
                                                <h3 class="ws-vip-plan-name"><?php echo $__e($pkgTitle); ?></h3>
                                                <span class="ws-vip-plan-dur"><?php echo $isBoos ? '永久' : ($dayNum . '天'); ?></span>
                                            </div>
                                            <div class="ws-vip-plan-price">
                                                <span class="ws-vip-plan-num"><?php echo $__e($__fmt($coinPrice)); ?></span>
                                                <span class="ws-vip-plan-unit"><?php echo $__e($coinName); ?></span>
                                            </div>
                                            <div class="ws-vip-plan-daily">
                                                <?php echo $isBoos ? '一次开通 · 终身有效' : ('日均约 ' . $__e($__fmt($dayNum > 0 ? $coinPrice / $dayNum : 0)) . ' ' . $__e($coinName)); ?>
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
                                                <?php if ($disabled): ?>
                                                    <button type="button" class="ws-btn ws-btn-block is-disabled" disabled><?php echo $__e($btnText); ?></button>
                                                <?php else: ?>
                                                    <button type="button"
                                                            class="ws-btn <?php echo $isBoos ? 'ws-btn-boos' : 'ws-btn-vip'; ?> ws-btn-block js-pay-action"
                                                            data-cid="0"
                                                            data-type="3"
                                                            data-info="<?php echo $dayNum; ?>"
                                                            data-title="<?php echo $__e($pkgTitle); ?>"
                                                            data-price="<?php echo $__e($__fmt($coinPrice) . ' ' . $coinName); ?>">
                                                        <?php echo $__e($btnText); ?>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($agreements)): ?>
                            <div style="margin-top:18px;padding-top:14px;border-top:1px solid var(--ws-border);">
                                <div style="font-size:13px;font-weight:700;color:var(--ws-ink);margin-bottom:6px;">会员开通协议</div>
                                <ol class="ws-note-list">
                                    <?php foreach ($agreements as $ag):
                                        $agText = is_array($ag) ? trim((string) ($ag['content'] ?? '')) : trim((string) $ag);
                                        if ($agText === '') {
                                            continue;
                                        }
                                        ?>
                                        <li><?php echo $__e($agText); ?></li>
                                    <?php endforeach; ?>
                                </ol>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($cdkEnabled): ?>
                    <div class="ws-card">
                        <div class="ws-card-head">
                            <h2 class="ws-card-title">CDK 卡密兑换 VIP 会员</h2>
                            <?php if ($cdkBuyLink !== ''): ?>
                                <a class="ws-btn ws-btn-soft ws-btn-sm" href="<?php echo $__e($cdkBuyLink); ?>" target="_blank" rel="nofollow noopener noreferrer">购买 VIP 卡密 ↗</a>
                            <?php endif; ?>
                        </div>
                        <div class="ws-card-body">
                            <form class="js-ws-ajax-form" data-action="cdk-redeem" data-reload="1">
                                <input type="hidden" name="captcha_token" value="">
                                <div class="ws-form-grid">
                                    <div class="ws-field">
                                        <label class="ws-label" for="wsVipCdk">VIP 卡密代码</label>
                                        <input class="ws-input" id="wsVipCdk" type="text" name="code" required autocomplete="off" placeholder="请输入 VIP 会员兑换卡密">
                                    </div>
                                    <div class="ws-field">
                                        <label class="ws-label" for="wsVipCap">图形验证码</label>
                                        <div class="ws-captcha-wrap">
                                            <input class="ws-input" id="wsVipCap" type="text" name="captcha_code" required maxlength="8" autocomplete="off" placeholder="输入验证码">
                                            <img class="ws-captcha-img" data-ws-captcha-img data-ws-autoload="1" data-src="<?php echo $__e($siteUrl . 'action/wishop?do=captcha-img'); ?>" alt="点击刷新验证码" title="点击刷新验证码">
                                        </div>
                                    </div>
                                </div>
                                <div style="margin-top:14px;">
                                    <button type="submit" class="ws-btn ws-btn-vip">兑换 VIP 会员</button>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="ws-card">
                    <div class="ws-card-head">
                        <h2 class="ws-card-title">最近 10 条 VIP 开通记录</h2>
                    </div>
                    <div class="ws-table-wrap">
                        <?php if (empty($vipOrders)): ?>
                            <div class="ws-empty">暂无 VIP 开通记录</div>
                        <?php else: ?>
                            <table class="ws-table">
                                <thead>
                                    <tr>
                                        <th>订单号</th>
                                        <th>套餐时长</th>
                                        <th>支付方式</th>
                                        <th>金额</th>
                                        <th>开通时间</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($vipOrders as $ord):
                                        $oInfo = json_decode((string) ($ord['order_info'] ?? ''), true);
                                        $vDay = is_array($oInfo) ? (int) ($oInfo['vip_day'] ?? 0) : 0;
                                        ?>
                                        <tr>
                                            <td><code><?php echo $__e($ord['order_trade_no'] ?? ''); ?></code></td>
                                            <td><?php echo $vDay >= 9999 ? '永久会员' : ($vDay > 0 ? ($vDay . ' 天') : 'VIP 套餐'); ?></td>
                                            <td><?php echo $__e(OrderService::payTypeLabel((int) ($ord['pay_type'] ?? 0))); ?></td>
                                            <td><strong>￥<?php echo $__e(number_format((float) ($ord['pay_price'] ?? 0), 2)); ?></strong></td>
                                            <td><?php echo $__e(!empty($ord['pay_time']) ? date('Y-m-d H:i', (int) $ord['pay_time']) : '-'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>

            <?php elseif ($tab === 'order'): ?>
                <!-- TAB 4: MY ORDERS -->
                <?php
                $orders = class_exists(OrderService::class) ? OrderService::listUserOrders($uid, OrderService::ORDER_TYPE_POST, 20) : [];
                $nowTs = time();
                ?>
                <div class="ws-card">
                    <div class="ws-card-head">
                        <h1 class="ws-card-title">我的文章订单（最近 20 条已付款）</h1>
                    </div>
                    <div class="ws-table-wrap">
                        <?php if (empty($orders)): ?>
                            <div class="ws-empty">您还没有已购买的资源订单</div>
                        <?php else: ?>
                            <table class="ws-table">
                                <thead>
                                    <tr>
                                        <th>文章资源</th>
                                        <th>订单号</th>
                                        <th>实付金额</th>
                                        <th>支付方式</th>
                                        <th>下单时间</th>
                                        <?php if ($postExpireDays > 0): ?><th>有效期</th><?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($orders as $ord):
                                        $ocid = (int) ($ord['cid'] ?? 0);
                                        $otitle = trim((string) ($ord['post_title'] ?? ''));
                                        if ($otitle === '') {
                                            $otitle = '文章 #' . $ocid;
                                        }
                                        $cTs = (int) ($ord['create_time'] ?? 0);
                                        $expired = ($postExpireDays > 0 && $cTs > 0 && $nowTs > ($cTs + $postExpireDays * 86400));
                                        ?>
                                        <tr>
                                            <td><a href="<?php echo $__e($postPermalink($ocid)); ?>" target="_blank" rel="noopener"><?php echo $__e($otitle); ?></a></td>
                                            <td><code><?php echo $__e($ord['order_trade_no'] ?? ''); ?></code></td>
                                            <td><strong>￥<?php echo $__e(number_format((float) ($ord['pay_price'] ?? 0), 2)); ?></strong></td>
                                            <td><?php echo $__e(OrderService::payTypeLabel((int) ($ord['pay_type'] ?? 0))); ?></td>
                                            <td><?php echo $__e($cTs > 0 ? date('Y-m-d H:i', $cTs) : '-'); ?></td>
                                            <?php if ($postExpireDays > 0): ?>
                                                <td>
                                                    <span class="ws-badge <?php echo $expired ? 'ws-badge-danger' : 'ws-badge-success'; ?>">
                                                        <?php echo $expired ? '已过期' : '有效'; ?>
                                                    </span>
                                                </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>

            <?php elseif ($tab === 'down'): ?>
                <!-- TAB 5: DOWNLOAD LOGS -->
                <?php
                $dTbl = Db::table('downloads');
                $cTbl = $prefix . 'contents';
                $downloads = $dbConn->fetchAll(
                    "SELECT `d`.`cid`, COUNT(`d`.`id`) AS down_cnt, MAX(`d`.`create_time`) AS last_time, "
                    . "SUBSTRING_INDEX(GROUP_CONCAT(`d`.`ip` ORDER BY `d`.`create_time` DESC), ',', 1) AS last_ip, "
                    . "`c`.`title` AS post_title "
                    . "FROM `{$dTbl}` AS `d` "
                    . "LEFT JOIN `{$cTbl}` AS `c` ON `d`.`cid` = `c`.`cid` "
                    . "WHERE `d`.`uid` = {$uid} "
                    . "GROUP BY `d`.`cid` ORDER BY last_time DESC LIMIT 20"
                ) ?: [];
                ?>
                <div class="ws-card">
                    <div class="ws-card-head">
                        <h1 class="ws-card-title">下载记录（最近 20 篇）</h1>
                    </div>
                    <div class="ws-table-wrap">
                        <?php if (empty($downloads)): ?>
                            <div class="ws-empty">暂无下载记录</div>
                        <?php else: ?>
                            <table class="ws-table">
                                <thead>
                                    <tr>
                                        <th>资源文章</th>
                                        <th>最近下载时间</th>
                                        <th>下载 IP</th>
                                        <th>累计次数</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($downloads as $dl):
                                        $dcid = (int) ($dl['cid'] ?? 0);
                                        $dtitle = trim((string) ($dl['post_title'] ?? ''));
                                        if ($dtitle === '') {
                                            $dtitle = '文章 #' . $dcid;
                                        }
                                        ?>
                                        <tr>
                                            <td><a href="<?php echo $__e($postPermalink($dcid)); ?>" target="_blank" rel="noopener"><?php echo $__e($dtitle); ?></a></td>
                                            <td><?php echo $__e(!empty($dl['last_time']) ? date('Y-m-d H:i', (int) $dl['last_time']) : '-'); ?></td>
                                            <td><code><?php echo $__e($dl['last_ip'] ?? '-'); ?></code></td>
                                            <td><span class="ws-badge ws-badge-accent"><?php echo (int) ($dl['down_cnt'] ?? 1); ?> 次</span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>

            <?php elseif ($tab === 'fav'): ?>
                <!-- TAB 6: FAVORITES (wi_post_favs) -->
                <?php
                $favPage = max(1, (int) ($_GET['p'] ?? 1));
                $favPageSize = 12;
                $favItems = [];
                $favTotal = 0;
                $favTable = $prefix . 'wi_post_favs';
                $cTbl = $prefix . 'contents';
                $fTbl = $prefix . 'fields';
                try {
                    $cntRow = $dbConn->fetchRow("SELECT COUNT(*) AS cnt FROM `{$favTable}` WHERE `uid` = {$uid}");
                    $favTotal = (int) ($cntRow['cnt'] ?? 0);
                    if ($favTotal > 0) {
                        $offset = ($favPage - 1) * $favPageSize;
                        $favItems = $dbConn->fetchAll(
                            "SELECT `f`.`cid`, `f`.`created` AS fav_time, `c`.`title`, `c`.`created`, "
                            . "(SELECT `fl`.`str_value` FROM `{$fTbl}` AS `fl` WHERE `fl`.`cid` = `f`.`cid` AND `fl`.`name` IN ('thumb','cover','img') AND `fl`.`str_value` <> '' LIMIT 1) AS thumb "
                            . "FROM `{$favTable}` AS `f` "
                            . "INNER JOIN `{$cTbl}` AS `c` ON `f`.`cid` = `c`.`cid` "
                            . "WHERE `f`.`uid` = {$uid} AND `c`.`status` = 'publish' "
                            . "ORDER BY `f`.`created` DESC LIMIT {$offset}, {$favPageSize}"
                        ) ?: [];
                    }
                } catch (\Throwable $ex) {
                    $favItems = [];
                }
                $favPages = max(1, (int) ceil($favTotal / $favPageSize));
                ?>
                <div class="ws-card">
                    <div class="ws-card-head">
                        <h1 class="ws-card-title">我的收藏（共 <?php echo $favTotal; ?> 篇）</h1>
                    </div>
                    <div class="ws-card-body">
                        <?php if (empty($favItems)): ?>
                            <div class="ws-empty">您还没有收藏任何文章，浏览文章时点击收藏按钮即可在此快速回看。</div>
                        <?php else: ?>
                            <div class="ws-fav-grid">
                                <?php foreach ($favItems as $fav):
                                    $fcid = (int) ($fav['cid'] ?? 0);
                                    $fthumb = trim((string) ($fav['thumb'] ?? ''));
                                    if (preg_match('/^\s*(?:javascript|vbscript|data):/i', $fthumb)) {
                                        $fthumb = '';
                                    }
                                    ?>
                                    <article class="ws-fav-card">
                                        <a class="ws-fav-thumb" href="<?php echo $__e($postPermalink($fcid)); ?>" target="_blank" rel="noopener">
                                            <?php if ($fthumb !== ''): ?>
                                                <img src="<?php echo $__e($fthumb); ?>" alt="<?php echo $__e($fav['title'] ?? ''); ?>" loading="lazy" decoding="async">
                                            <?php endif; ?>
                                        </a>
                                        <div class="ws-fav-body">
                                            <h3 class="ws-fav-title">
                                                <a href="<?php echo $__e($postPermalink($fcid)); ?>" target="_blank" rel="noopener"><?php echo $__e($fav['title'] ?? ('文章 #' . $fcid)); ?></a>
                                            </h3>
                                            <div class="ws-fav-foot">
                                                <span><?php echo $__e(!empty($fav['fav_time']) ? date('Y-m-d', (int) $fav['fav_time']) : ''); ?></span>
                                                <button type="button" class="ws-btn ws-btn-ghost ws-btn-sm js-ws-fav-remove" data-cid="<?php echo $fcid; ?>">取消收藏</button>
                                            </div>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            </div>

                            <?php if ($favPages > 1): ?>
                                <div class="ws-pager">
                                    <?php for ($i = 1; $i <= $favPages; $i++): ?>
                                        <?php if ($i === $favPage): ?>
                                            <span class="is-current"><?php echo $i; ?></span>
                                        <?php else: ?>
                                            <a href="<?php echo $__e($userBase . 'fav?p=' . $i); ?>"><?php echo $i; ?></a>
                                        <?php endif; ?>
                                    <?php endfor; ?>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>

            <?php elseif ($tab === 'aff'): ?>
                <!-- TAB 7: AFFILIATE CENTER -->
                <?php
                $affUrl = class_exists(AffiliateService::class) ? AffiliateService::buildAffUrl($siteUrl, $uid) : ($siteUrl . '?aff=' . $uid);
                $affSum = class_exists(AffiliateService::class) ? AffiliateService::getUserSummary($uid) : [
                    'ref_uids' => [], 'ref_count' => 0, 'leiji' => '0.00', 'ketixian' => '0.00', 'tixianzhon' => '0.00', 'yitixian' => '0.00',
                ];
                $canWithdraw = ((float) ($affSum['ketixian'] ?? 0) >= $minWithdraw);

                $refUsers = [];
                if (!empty($affSum['ref_uids'])) {
                    $inUids = implode(',', array_map('intval', $affSum['ref_uids']));
                    $refUsers = $dbConn->fetchAll(
                        "SELECT `uid`, `name`, `screenName` FROM `{$prefix}users` WHERE `uid` IN ({$inUids}) LIMIT 20"
                    ) ?: [];
                }

                $aTbl = Db::table('affiliates');
                $oTbl = Db::table('orders');
                $affLogs = $dbConn->fetchAll(
                    "SELECT `a`.*, `o`.`pay_price`, `o`.`order_trade_no`, `u`.`screenName` AS buyer_screen, `u`.`name` AS buyer_name "
                    . "FROM `{$aTbl}` AS `a` "
                    . "INNER JOIN `{$oTbl}` AS `o` ON `a`.`order_id` = `o`.`id` "
                    . "LEFT JOIN `{$prefix}users` AS `u` ON `o`.`uid` = `u`.`uid` "
                    . "WHERE `a`.`aff_uid` = {$uid} AND `o`.`pay_status` = 1 "
                    . "ORDER BY `a`.`create_time` DESC LIMIT 20"
                ) ?: [];

                $affDesc = is_array($settings['shop_aff_withdraw_desc'] ?? null) ? $settings['shop_aff_withdraw_desc'] : [];
                ?>
                <div class="ws-card">
                    <div class="ws-card-head">
                        <h1 class="ws-card-title">专属推广链接</h1>
                        <span class="ws-badge ws-badge-accent">累计邀请 <?php echo (int) ($affSum['ref_count'] ?? 0); ?> 人</span>
                    </div>
                    <div class="ws-card-body">
                        <div class="ws-input-row">
                            <input type="text" class="ws-input" value="<?php echo $__e($affUrl); ?>" readonly>
                            <button type="button" class="ws-btn ws-btn-primary" data-ws-copy="<?php echo $__e($affUrl); ?>" data-ws-copy-tip="推广链接已复制">复制链接</button>
                        </div>
                    </div>
                </div>

                <div class="ws-stat-grid-4">
                    <div class="ws-stat-box">
                        <div class="ws-stat-num">￥<?php echo $__e($affSum['leiji']); ?></div>
                        <div class="ws-stat-label">累计佣金</div>
                    </div>
                    <div class="ws-stat-box">
                        <div class="ws-stat-num" style="color:var(--ws-success);">￥<?php echo $__e($affSum['ketixian']); ?></div>
                        <div class="ws-stat-label">可提现（满 ￥<?php echo $__e($__fmt($minWithdraw)); ?>）</div>
                    </div>
                    <div class="ws-stat-box">
                        <div class="ws-stat-num" style="color:var(--ws-boos-ink);">￥<?php echo $__e($affSum['tixianzhon']); ?></div>
                        <div class="ws-stat-label">提现审核中</div>
                    </div>
                    <div class="ws-stat-box">
                        <div class="ws-stat-num">￥<?php echo $__e($affSum['yitixian']); ?></div>
                        <div class="ws-stat-label">已结算提现</div>
                    </div>
                </div>

                <div class="ws-card">
                    <div class="ws-card-head">
                        <h2 class="ws-card-title">申请佣金提现</h2>
                        <button type="button" class="ws-btn ws-btn-primary ws-btn-sm js-ws-withdraw" <?php echo $canWithdraw ? '' : 'disabled'; ?>>
                            <?php echo $canWithdraw ? ('申请提现 ￥' . $__e($affSum['ketixian'])) : ('满 ￥' . $__e($__fmt($minWithdraw)) . ' 可提现'); ?>
                        </button>
                    </div>
                    <div class="ws-card-body">
                        <?php if (!empty($refUsers)): ?>
                            <div style="margin-bottom:16px;">
                                <div style="font-size:13px;font-weight:700;color:var(--ws-ink);margin-bottom:8px;">最近邀请的下级用户（脱敏展示）</div>
                                <div class="ws-aff-wall">
                                    <?php foreach ($refUsers as $ru):
                                        $rName = trim((string) ($ru['screenName'] ?: $ru['name']));
                                        $masked = $__mask($rName);
                                        $dot = mb_substr($rName, 0, 1, 'UTF-8') ?: 'U';
                                        ?>
                                        <span class="ws-aff-user">
                                            <span class="ws-aff-user-dot"><?php echo $__e($dot); ?></span>
                                            <span><?php echo $__e($masked); ?></span>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($affDesc)): ?>
                            <div style="font-size:13px;font-weight:700;color:var(--ws-ink);margin-bottom:6px;">推广与提现说明</div>
                            <ol class="ws-note-list">
                                <?php foreach ($affDesc as $line):
                                    $txt = is_array($line) ? trim((string) ($line['content'] ?? '')) : trim((string) $line);
                                    if ($txt === '') {
                                        continue;
                                    }
                                    ?>
                                    <li><?php echo $__e($txt); ?></li>
                                <?php endforeach; ?>
                            </ol>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="ws-card">
                    <div class="ws-card-head">
                        <h2 class="ws-card-title">最近 20 条佣金流水</h2>
                    </div>
                    <div class="ws-table-wrap">
                        <?php if (empty($affLogs)): ?>
                            <div class="ws-empty">暂无推广或作者分成记录</div>
                        <?php else: ?>
                            <table class="ws-table">
                                <thead>
                                    <tr>
                                        <th>类型</th>
                                        <th>购买人</th>
                                        <th>订单金额</th>
                                        <th>分成比例</th>
                                        <th>佣金收益</th>
                                        <th>状态</th>
                                        <th>时间</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($affLogs as $al):
                                        $buyer = trim((string) ($al['buyer_screen'] ?: ($al['buyer_name'] ?: '游客')));
                                        $rate = (float) ($al['aff_rate'] ?? 0);
                                        $earn = round((float) ($al['pay_price'] ?? 0) * $rate, 2);
                                        $st = (int) ($al['status'] ?? 0);
                                        $stCls = $st === 2 ? 'ws-badge-success' : ($st === 1 ? 'ws-badge-boosvip' : 'ws-badge-no');
                                        ?>
                                        <tr>
                                            <td><span class="ws-badge ws-badge-accent"><?php echo ($al['note'] ?? '') === 'author' ? '作者分成' : '推广返佣'; ?></span></td>
                                            <td><?php echo $__e($buyer === '游客' ? '游客' : $__mask($buyer)); ?></td>
                                            <td>￥<?php echo $__e(number_format((float) ($al['pay_price'] ?? 0), 2)); ?></td>
                                            <td><?php echo $__e($__fmt($rate * 100)); ?>%</td>
                                            <td><strong style="color:var(--ws-success);">+￥<?php echo $__e(number_format($earn, 2)); ?></strong></td>
                                            <td><span class="ws-badge <?php echo $__e($stCls); ?>"><?php echo $__e(AffiliateService::statusLabel($st)); ?></span></td>
                                            <td><?php echo $__e(!empty($al['create_time']) ? date('Y-m-d H:i', (int) $al['create_time']) : '-'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>

            <?php elseif ($tab === 'ticket'): ?>
                <!-- TAB 8: SUPPORT TICKETS (list / new / view) -->
                <?php
                $ticketAction = (string) ($_GET['action'] ?? 'list');
                $ticketId = max(0, (int) ($_GET['id'] ?? 0));
                ?>
                <?php if ($ticketAction === 'new'): ?>
                    <div class="ws-card">
                        <div class="ws-card-head">
                            <h1 class="ws-card-title">提交新工单</h1>
                            <a class="ws-btn ws-btn-ghost ws-btn-sm" href="<?php echo $__e($userBase . 'ticket'); ?>">返回列表</a>
                        </div>
                        <div class="ws-card-body">
                            <form class="js-ws-ajax-form" data-action="ticket-create" data-redirect="<?php echo $__e($userBase . 'ticket'); ?>" enctype="multipart/form-data">
                                <div class="ws-form-grid">
                                    <div class="ws-field">
                                        <label class="ws-label" for="wsTkType">工单分类</label>
                                        <select class="ws-select" id="wsTkType" name="type">
                                            <option value="1">资源问题</option>
                                            <option value="2">会员问题</option>
                                            <option value="3">网站 BUG</option>
                                            <option value="4">其他问题</option>
                                        </select>
                                    </div>
                                    <div class="ws-field">
                                        <label class="ws-label" for="wsTkFile">问题截图（选填，≤1MB）</label>
                                        <input class="ws-input" id="wsTkFile" type="file" name="file" accept="image/jpeg,image/png,image/gif">
                                    </div>
                                    <div class="ws-field is-full">
                                        <label class="ws-label" for="wsTkTitle">问题标题</label>
                                        <input class="ws-input" id="wsTkTitle" type="text" name="title" required maxlength="200" placeholder="请简明扼要描述您遇到的问题">
                                    </div>
                                    <div class="ws-field is-full">
                                        <label class="ws-label" for="wsTkContent">详细说明</label>
                                        <textarea class="ws-textarea" id="wsTkContent" name="content" required placeholder="请提供订单号、文章链接或复现步骤，便于客服快速为您处理"></textarea>
                                    </div>
                                </div>
                                <div style="margin-top:14px;">
                                    <button type="submit" class="ws-btn ws-btn-primary">提交工单</button>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php elseif ($ticketAction === 'view' && $ticketId > 0): ?>
                    <?php
                    // Viewing status=2 auto-transitions to status=3 (closed) via TicketService::viewByUser
                    $tk = class_exists(TicketService::class) ? TicketService::viewByUser($ticketId, $uid) : null;
                    ?>
                    <div class="ws-card">
                        <div class="ws-card-head">
                            <h1 class="ws-card-title">工单详情 #<?php echo $ticketId; ?></h1>
                            <div style="display:flex;gap:8px;">
                                <?php if (is_array($tk)): ?>
                                    <button type="button" class="ws-btn ws-btn-danger ws-btn-sm js-ws-ticket-del" data-id="<?php echo $ticketId; ?>" data-redirect="<?php echo $__e($userBase . 'ticket'); ?>">删除工单</button>
                                <?php endif; ?>
                                <a class="ws-btn ws-btn-ghost ws-btn-sm" href="<?php echo $__e($userBase . 'ticket'); ?>">返回列表</a>
                            </div>
                        </div>
                        <div class="ws-card-body">
                            <?php if (!is_array($tk)): ?>
                                <div class="ws-empty">工单不存在或您无权查看。</div>
                            <?php else: ?>
                                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-bottom:14px;">
                                    <span class="ws-badge ws-badge-accent"><?php echo $__e(TicketService::typeLabel((int) ($tk['type'] ?? 4))); ?></span>
                                    <span class="ws-badge ws-badge-success"><?php echo $__e(TicketService::statusLabel((int) ($tk['status'] ?? 0))); ?></span>
                                    <span style="font-size:12px;color:var(--ws-muted);">提交时间：<?php echo $__e(!empty($tk['create_time']) ? date('Y-m-d H:i', (int) $tk['create_time']) : '-'); ?></span>
                                </div>
                                <h2 style="margin:0 0 12px;font-size:17px;color:var(--ws-ink);"><?php echo $__e($tk['title'] ?? ''); ?></h2>

                                <div class="ws-ticket-msg">
                                    <div style="font-size:12px;color:var(--ws-muted);margin-bottom:6px;">我的提交内容</div>
                                    <div><?php echo nl2br($__e(strip_tags((string) ($tk['content'] ?? '')))); ?></div>
                                    <?php if (!empty($tk['file'])): ?>
                                        <a href="<?php echo $__e($tk['file']); ?>" target="_blank" rel="noopener">
                                            <img class="ws-ticket-attach" src="<?php echo $__e($tk['file']); ?>" alt="工单附件">
                                        </a>
                                    <?php endif; ?>
                                </div>

                                <?php if (!empty($tk['reply_content'])): ?>
                                    <div class="ws-ticket-msg is-reply">
                                        <div style="font-size:12px;color:var(--ws-accent);font-weight:700;margin-bottom:6px;">
                                            客服回复（<?php echo $__e(!empty($tk['reply_time']) ? date('Y-m-d H:i', (int) $tk['reply_time']) : ''); ?>）
                                        </div>
                                        <div><?php echo nl2br($__e(strip_tags((string) $tk['reply_content']))); ?></div>
                                    </div>
                                <?php else: ?>
                                    <div style="font-size:13px;color:var(--ws-muted);">客服尚未回复，请耐心等待。</div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <?php
                    $tkData = class_exists(TicketService::class) ? TicketService::listUser($uid, 20) : ['items' => [], 'counts' => [0 => 0, 1 => 0, 2 => 0, 3 => 0]];
                    $tkCounts = $tkData['counts'] ?? [0 => 0, 1 => 0, 2 => 0, 3 => 0];
                    $tkItems = $tkData['items'] ?? [];
                    ?>
                    <div class="ws-stat-grid-4">
                        <div class="ws-stat-box">
                            <div class="ws-stat-num"><?php echo (int) ($tkCounts[0] ?? 0); ?></div>
                            <div class="ws-stat-label">待回复</div>
                        </div>
                        <div class="ws-stat-box">
                            <div class="ws-stat-num"><?php echo (int) ($tkCounts[1] ?? 0); ?></div>
                            <div class="ws-stat-label">处理中</div>
                        </div>
                        <div class="ws-stat-box">
                            <div class="ws-stat-num" style="color:var(--ws-accent);"><?php echo (int) ($tkCounts[2] ?? 0); ?></div>
                            <div class="ws-stat-label">已回复（待查看）</div>
                        </div>
                        <div class="ws-stat-box">
                            <div class="ws-stat-num"><?php echo (int) ($tkCounts[3] ?? 0); ?></div>
                            <div class="ws-stat-label">已关闭</div>
                        </div>
                    </div>

                    <div class="ws-card">
                        <div class="ws-card-head">
                            <h1 class="ws-card-title">我的工单列表</h1>
                            <a class="ws-btn ws-btn-primary ws-btn-sm" href="<?php echo $__e($userBase . 'ticket?action=new'); ?>">+ 提交新工单</a>
                        </div>
                        <div class="ws-table-wrap">
                            <?php if (empty($tkItems)): ?>
                                <div class="ws-empty">暂无工单记录，如需帮助请点击右上角提交新工单。</div>
                            <?php else: ?>
                                <table class="ws-table">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>分类</th>
                                            <th>标题</th>
                                            <th>状态</th>
                                            <th>创建时间</th>
                                            <th>操作</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($tkItems as $item):
                                            $tid = (int) ($item['id'] ?? 0);
                                            $tst = (int) ($item['status'] ?? 0);
                                            $stCls = $tst === 2 ? 'ws-badge-accent' : ($tst === 3 ? 'ws-badge-success' : ($tst === 1 ? 'ws-badge-boosvip' : 'ws-badge-no'));
                                            ?>
                                            <tr>
                                                <td>#<?php echo $tid; ?></td>
                                                <td><?php echo $__e(TicketService::typeLabel((int) ($item['type'] ?? 4))); ?></td>
                                                <td><a href="<?php echo $__e($userBase . 'ticket?action=view&id=' . $tid); ?>"><?php echo $__e($item['title'] ?? ''); ?></a></td>
                                                <td><span class="ws-badge <?php echo $__e($stCls); ?>"><?php echo $__e(TicketService::statusLabel($tst)); ?></span></td>
                                                <td><?php echo $__e(!empty($item['create_time']) ? date('Y-m-d H:i', (int) $item['create_time']) : '-'); ?></td>
                                                <td>
                                                    <a class="ws-btn ws-btn-soft ws-btn-sm" href="<?php echo $__e($userBase . 'ticket?action=view&id=' . $tid); ?>">查看</a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

            <?php elseif ($tab === 'tougao'): ?>
                <!-- TAB 9: MY POSTS (TOUGAO) -->
                <?php
                $postStatus = (string) ($_GET['status'] ?? 'publish');
                if (!in_array($postStatus, ['publish', 'draft', 'waiting', 'trash'], true)) {
                    $postStatus = 'publish';
                }
                $tgPage = max(1, (int) ($_GET['p'] ?? 1));
                $tgSize = 15;
                $cTbl = $prefix . 'contents';
                $whereType = $postStatus === 'draft' ? "`type` = 'post_draft'" : "`type` = 'post'";
                $whereStatus = $postStatus === 'draft' ? '1=1' : ("`status` = " . Db::quote($postStatus));
                $tgTotalRow = $dbConn->fetchRow(
                    "SELECT COUNT(`cid`) AS cnt FROM `{$cTbl}` WHERE `authorId` = {$uid} AND {$whereType} AND {$whereStatus}"
                );
                $tgTotal = (int) ($tgTotalRow['cnt'] ?? 0);
                $tgOffset = ($tgPage - 1) * $tgSize;
                $tgPosts = $dbConn->fetchAll(
                    "SELECT `cid`, `title`, `created`, `modified`, `status`, `type` FROM `{$cTbl}` "
                    . "WHERE `authorId` = {$uid} AND {$whereType} AND {$whereStatus} "
                    . "ORDER BY `created` DESC LIMIT {$tgOffset}, {$tgSize}"
                ) ?: [];
                $tgPages = max(1, (int) ceil($tgTotal / $tgSize));
                $statusTabs = [
                    'publish' => '已发布',
                    'draft'   => '草稿',
                    'waiting' => '待审核',
                    'trash'   => '回收站',
                ];
                ?>
                <div class="ws-card">
                    <div class="ws-card-head">
                        <h1 class="ws-card-title">我的投稿（<?php echo $tgTotal; ?> 篇）</h1>
                        <?php if ($canAdmin): ?>
                            <a class="ws-btn ws-btn-primary ws-btn-sm" href="<?php echo $__e($adminUrl . 'write-post.php'); ?>">+ 发布新文章</a>
                        <?php endif; ?>
                    </div>
                    <div class="ws-card-body" style="padding-bottom:10px;">
                        <div style="display:flex;flex-wrap:wrap;gap:6px;">
                            <?php foreach ($statusTabs as $sKey => $sLabel): ?>
                                <a class="ws-btn ws-btn-sm <?php echo $postStatus === $sKey ? 'ws-btn-primary' : 'ws-btn-ghost'; ?>"
                                   href="<?php echo $__e($userBase . 'tougao?status=' . $sKey); ?>">
                                    <?php echo $__e($sLabel); ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="ws-table-wrap">
                        <?php if (empty($tgPosts)): ?>
                            <div class="ws-empty">当前分类下暂无投稿文章</div>
                        <?php else: ?>
                            <table class="ws-table">
                                <thead>
                                    <tr>
                                        <th>标题</th>
                                        <th>售价</th>
                                        <th>发布时间</th>
                                        <th>操作</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($tgPosts as $tp):
                                        $tcid = (int) ($tp['cid'] ?? 0);
                                        $tfields = class_exists(PriceService::class) ? PriceService::getPostShopFields($tcid) : [];
                                        $tprice = !empty($tfields['has_price']) ? (float) ($tfields['shop_price'] ?? 0) : null;
                                        ?>
                                        <tr>
                                            <td>
                                                <?php if ($postStatus === 'publish'): ?>
                                                    <a href="<?php echo $__e($postPermalink($tcid)); ?>" target="_blank" rel="noopener"><?php echo $__e($tp['title'] ?? '无标题'); ?></a>
                                                <?php else: ?>
                                                    <span><?php echo $__e($tp['title'] ?? '无标题'); ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($tprice === null): ?>
                                                    <span class="ws-badge ws-badge-no">非商品</span>
                                                <?php elseif ($tprice <= 0): ?>
                                                    <span class="ws-badge ws-badge-success">免费</span>
                                                <?php else: ?>
                                                    <span class="ws-badge ws-badge-boosvip"><?php echo $__e($__fmt($tprice) . ' ' . $coinName); ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo $__e(!empty($tp['created']) ? date('Y-m-d H:i', (int) $tp['created']) : '-'); ?></td>
                                            <td>
                                                <?php if ($canAdmin): ?>
                                                    <a class="ws-btn ws-btn-soft ws-btn-sm" href="<?php echo $__e($adminUrl . 'write-post.php?cid=' . $tcid); ?>">编辑</a>
                                                <?php else: ?>
                                                    <span style="color:var(--ws-muted);font-size:12px;">-</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                    <?php if ($tgPages > 1): ?>
                        <div class="ws-card-body" style="padding-top:4px;">
                            <div class="ws-pager">
                                <?php for ($i = 1; $i <= $tgPages; $i++): ?>
                                    <?php if ($i === $tgPage): ?>
                                        <span class="is-current"><?php echo $i; ?></span>
                                    <?php else: ?>
                                        <a href="<?php echo $__e($userBase . 'tougao?status=' . $postStatus . '&p=' . $i); ?>"><?php echo $i; ?></a>
                                    <?php endif; ?>
                                <?php endfor; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>

<footer class="ws-footer-mini">
    &copy; <?php echo date('Y'); ?> <a href="<?php echo $__e($siteUrl); ?>"><?php echo $__e($siteTitle); ?></a> · 用户中心
</footer>

<script>window.WiShopConfig=<?php echo json_encode($shopConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;</script>
<script defer src="<?php echo $__e($jsHref); ?>"></script>
</body>
</html>

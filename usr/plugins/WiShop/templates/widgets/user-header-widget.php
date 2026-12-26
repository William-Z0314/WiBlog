<?php
/**
 * WiShop Header Logged-In User Dropdown Widget (user-header-widget.php)
 *
 * Renders top-bar avatar + nickname + VIP badge + Hover dropdown card:
 *  - Profile header & VIP badge
 *  - Quick daily check-in strip (when shop_checkin_enabled is true)
 *  - Dual grid: coin balance + recharge / VIP status + upgrade
 *  - 5 quick entry icons: profile / coin / vip / fav / order
 *  - Admin panel shortcut (for contributors/admins) & Logout
 *
 * Strictly PHP 7.4 compatible, zero external CDN, full XSS escaping.
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

use TypechoPlugin\WiShop\Db;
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
$screenName = trim((string) $userObj->screenName);
if ($screenName === '') {
    $screenName = trim((string) $userObj->name);
}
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

$coinName = (string) ($settings['shop_coin_name'] ?? '金币');
$checkinEnabled = !empty($settings['shop_checkin_enabled']);
$checkinCoin = (float) ($settings['shop_checkin_coin'] ?? 0.5);

$balance = isset($__d['balance'])
    ? (float) $__d['balance']
    : (class_exists(WalletService::class) ? WalletService::getBalance($uid) : 0.0);
$checkedIn = isset($__d['checked_in'])
    ? (bool) $__d['checked_in']
    : ($checkinEnabled && class_exists(WalletService::class) ? WalletService::isTodayCheckedIn($uid) : false);

$vipData = isset($__d['vip_data']) && is_array($__d['vip_data'])
    ? $__d['vip_data']
    : (class_exists(VipService::class) ? VipService::getUserVipData($uid) : [
        'type'     => 'no',
        'name'     => '普通用户',
        'end_date' => '',
    ]);

$vipType = (string) ($vipData['type'] ?? 'no');
$vipName = (string) ($vipData['name'] ?? '普通用户');
$vipEnd = (string) ($vipData['end_date'] ?? '');
$badgeClass = $vipType === 'boosvip' ? 'ws-badge-boosvip' : ($vipType === 'vip' ? 'ws-badge-vip' : 'ws-badge-no');

$avatarUrl = trim((string) ($__d['avatar_url'] ?? ''));
if ($avatarUrl === '' && class_exists('\Typecho\Db')) {
    try {
        $avatarRow = \Typecho\Db::get()->fetchRow(
            \Typecho\Db::get()->select('str_value')->from('table.wi_settings')->where('k = ?', 'user_avatar_' . $uid)->limit(1)
        );
        if ($avatarRow && !empty($avatarRow['str_value'])) {
            $avatarUrl = trim((string) $avatarRow['str_value']);
        }
    } catch (\Throwable $ex) {
        $avatarUrl = '';
    }
}

$siteUrl = '/';
$logoutUrl = '/action/logout';
$adminUrl = '/admin/';
try {
    $opts = \Widget\Options::alloc();
    $siteUrl = rtrim((string) $opts->siteUrl, '/') . '/';
    $logoutUrl = (string) $opts->logoutUrl;
    $adminUrl = (string) $opts->adminUrl;
} catch (\Throwable $ex) {
    // keep fallbacks
}
$userBase = $siteUrl . 'user/';
?>
<div class="ws-hdr-user" id="wsHeaderUser">
    <a class="ws-hdr-trigger" href="<?php echo $__e($siteUrl . 'user'); ?>" data-ws-hdr-toggle aria-haspopup="true">
        <span class="ws-hdr-avatar">
            <?php if ($avatarUrl !== ''): ?>
                <img src="<?php echo $__e($avatarUrl); ?>" alt="<?php echo $__e($screenName); ?>" data-ws-avatar-img width="28" height="28">
            <?php else: ?>
                <?php echo $__e($initial); ?>
            <?php endif; ?>
        </span>
        <span class="ws-hdr-name"><?php echo $__e($screenName); ?></span>
        <span class="ws-badge <?php echo $__e($badgeClass); ?>" style="padding:1px 6px;font-size:10.5px;"><?php echo $__e($vipName); ?></span>
    </a>

    <div class="ws-hdr-drop" role="menu">
        <div class="ws-hdr-top">
            <span class="ws-hdr-avatar" style="width:40px;height:40px;font-size:15px;">
                <?php if ($avatarUrl !== ''): ?>
                    <img src="<?php echo $__e($avatarUrl); ?>" alt="<?php echo $__e($screenName); ?>" data-ws-avatar-img width="40" height="40">
                <?php else: ?>
                    <?php echo $__e($initial); ?>
                <?php endif; ?>
            </span>
            <div class="ws-hdr-top-meta">
                <div class="ws-hdr-top-name">
                    <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?php echo $__e($screenName); ?></span>
                    <span class="ws-badge <?php echo $__e($badgeClass); ?>"><?php echo $__e($vipName); ?></span>
                </div>
                <div class="ws-hdr-top-sub">
                    <?php if ($vipType === 'boosvip'): ?>
                        永久会员 · 终身有效
                    <?php elseif ($vipType === 'vip' && $vipEnd !== ''): ?>
                        到期时间：<?php echo $__e($vipEnd); ?>
                    <?php else: ?>
                        UID: <?php echo $uid; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if ($checkinEnabled): ?>
            <button type="button"
                    class="ws-hdr-checkin js-ws-checkin<?php echo $checkedIn ? ' is-done' : ''; ?>"
                    <?php echo $checkedIn ? 'disabled' : ''; ?>>
                <span>
                    <svg class="ws-svg" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    <?php echo $checkedIn ? '今日已签到' : '每日签到领奖励'; ?>
                </span>
                <span><?php echo $checkedIn ? '✓' : ('+' . $__e($__fmt($checkinCoin)) . ' ' . $__e($coinName)); ?></span>
            </button>
        <?php endif; ?>

        <div class="ws-hdr-dual">
            <a class="ws-hdr-dual-box" href="<?php echo $__e($userBase . 'coin'); ?>">
                <span class="ws-hdr-dual-val"><?php echo $__e($__fmt($balance)); ?></span>
                <span class="ws-hdr-dual-lbl"><?php echo $__e($coinName); ?>余额 · 充值 ›</span>
            </a>
            <a class="ws-hdr-dual-box" href="<?php echo $__e($userBase . 'vip'); ?>">
                <span class="ws-hdr-dual-val" style="color:<?php echo $vipType === 'boosvip' ? 'var(--ws-boos-ink)' : 'var(--ws-vip-dark)'; ?>;">
                    <?php echo $__e($vipName); ?>
                </span>
                <span class="ws-hdr-dual-lbl"><?php echo $vipType === 'boosvip' ? '尊享特权 ›' : '升级/续费 ›'; ?></span>
            </a>
        </div>

        <div class="ws-hdr-links">
            <a class="ws-hdr-quick" href="<?php echo $__e($userBase . 'profile'); ?>">
                <svg class="ws-svg" viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                <span>资料</span>
            </a>
            <a class="ws-hdr-quick" href="<?php echo $__e($userBase . 'coin'); ?>">
                <svg class="ws-svg" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 0 1 5 0c0 1.5-2.5 2-2.5 3.5"/><line x1="12" y1="16.5" x2="12.01" y2="16.5"/></svg>
                <span>余额</span>
            </a>
            <a class="ws-hdr-quick" href="<?php echo $__e($userBase . 'vip'); ?>">
                <svg class="ws-svg" viewBox="0 0 24 24"><path d="M2 4l3 12h14l3-12-6 7-4-7-4 7-6-7zm3 16h14"/></svg>
                <span>会员</span>
            </a>
            <a class="ws-hdr-quick" href="<?php echo $__e($userBase . 'fav'); ?>">
                <svg class="ws-svg" viewBox="0 0 24 24"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                <span>收藏</span>
            </a>
            <a class="ws-hdr-quick" href="<?php echo $__e($userBase . 'order'); ?>">
                <svg class="ws-svg" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                <span>订单</span>
            </a>
        </div>

        <div class="ws-hdr-foot">
            <?php if ($canAdmin): ?>
                <a href="<?php echo $__e($adminUrl); ?>">
                    <svg class="ws-svg" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
                    <span>进入后台</span>
                </a>
            <?php else: ?>
                <a href="<?php echo $__e($userBase . 'ticket'); ?>">
                    <svg class="ws-svg" viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                    <span>工单支持</span>
                </a>
            <?php endif; ?>
            <a class="is-logout" href="<?php echo $__e($logoutUrl); ?>">
                <svg class="ws-svg" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                <span>退出登录</span>
            </a>
        </div>
    </div>
</div>

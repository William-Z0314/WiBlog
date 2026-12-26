<?php
/**
 * WiShop Home Widget 11: VIP Packages Showcase (home-vip-cards.php)
 *
 * Responsive 2/3/4 column VIP plan cards. Hides long perk lists on <768px via CSS.
 * Logged-in users jump to /user/vip; guests trigger login modal.
 *
 * Strictly PHP 7.4 compatible, zero external CDN, full XSS escaping.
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

$cfg = isset($__d['cfg']) && is_array($__d['cfg'])
    ? $__d['cfg']
    : (isset($cfg) && is_array($cfg) ? $cfg : []);

$title = trim((string) ($cfg['title'] ?? ($__d['title'] ?? '开通本站 VIP 会员')));
$desc = trim((string) ($cfg['desc'] ?? ($__d['desc'] ?? '解锁全站会员免费资源与专属折扣特权')));

$settings = isset($__d['settings']) && is_array($__d['settings'])
    ? $__d['settings']
    : (class_exists(Db::class) ? Db::settings() : []);
$coinName = (string) ($settings['shop_coin_name'] ?? '金币');

$packages = isset($__d['packages']) && is_array($__d['packages'])
    ? $__d['packages']
    : (class_exists(VipService::class) ? VipService::getPackages() : []);
$groups = isset($__d['vip_groups']) && is_array($__d['vip_groups'])
    ? $__d['vip_groups']
    : (class_exists(VipService::class) ? VipService::getGroups() : []);

if (empty($packages)) {
    return;
}

$isLoggedIn = isset($__d['is_logged_in']) ? (bool) $__d['is_logged_in'] : false;
if (!isset($__d['is_logged_in']) && class_exists('\Widget\User')) {
    try {
        $isLoggedIn = (bool) \Widget\User::alloc()->hasLogin();
    } catch (\Throwable $ex) {
        $isLoggedIn = false;
    }
}

$siteUrl = '/';
try {
    $siteUrl = rtrim((string) \Widget\Options::alloc()->siteUrl, '/') . '/';
} catch (\Throwable $ex) {
    $siteUrl = '/';
}
$userVipUrl = $siteUrl . 'user/vip';
$loginUrl = $siteUrl . 'admin/login.php';

$pkgCount = count($packages);
$gridClass = 'ws-vip-grid';
if ($pkgCount >= 4) {
    $gridClass .= ' is-cols-4';
} elseif ($pkgCount <= 2) {
    $gridClass .= ' is-cols-2';
}
?>
<section class="ws-home-section ws-home-vip">
    <div class="container">
        <?php if ($title !== '' || $desc !== ''): ?>
            <div class="ws-home-head">
                <?php if ($title !== ''): ?>
                    <h2 class="ws-home-title">
                        <svg class="ws-svg" style="width:20px;height:20px;color:var(--ws-boos);" viewBox="0 0 24 24"><path d="M2 4l3 12h14l3-12-6 7-4-7-4 7-6-7zm3 16h14"/></svg>
                        <span><?php echo $__e($title); ?></span>
                    </h2>
                <?php endif; ?>
                <?php if ($desc !== ''): ?>
                    <p class="ws-home-desc"><?php echo $__e($desc); ?></p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="<?php echo $__e($gridClass); ?>">
            <?php foreach ($packages as $dayKey => $pkg):
                if (!is_array($pkg)) {
                    continue;
                }
                $dayNum = (int) ($pkg['day_num'] ?? $dayKey);
                $isBoos = ($dayNum >= 9999);
                $groupKey = $isBoos ? 'boosvip' : 'vip';
                $pkgTitle = (string) ($pkg['title'] ?? ($isBoos ? '永久会员' : ($dayNum . '天会员')));
                $coinPrice = (float) ($pkg['coin_price'] ?? ($pkg['price'] ?? 0));
                $grp = isset($groups[$groupKey]) && is_array($groups[$groupKey]) ? $groups[$groupKey] : [];
                $downLimit = (int) ($grp['down_limit'] ?? ($isBoos ? 99 : 10));
                $rawPerks = $grp['desc'] ?? [];
                if (is_string($rawPerks)) {
                    $perks = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $rawPerks))));
                } elseif (is_array($rawPerks)) {
                    $perks = array_values(array_filter(array_map('trim', $rawPerks)));
                } else {
                    $perks = [];
                }
                if (empty($perks)) {
                    $perks = [
                        '每日免费资源下载配额 ' . $downLimit . ' 次',
                        $isBoos ? '永久 VIP 专属资源全站免费解锁' : '尊享 VIP 会员专属资源免费与折扣价',
                        '专属会员身份徽章与工单优先响应',
                    ];
                }
                ?>
                <article class="ws-vip-plan<?php echo $isBoos ? ' is-boosvip' : ''; ?>">
                    <div class="ws-vip-plan-top">
                        <div class="ws-vip-plan-head">
                            <h3 class="ws-vip-plan-name"><?php echo $__e($pkgTitle); ?></h3>
                            <span class="ws-vip-plan-dur"><?php echo $isBoos ? '永久有效' : ($dayNum . ' 天'); ?></span>
                        </div>
                        <div class="ws-vip-plan-price">
                            <span class="ws-vip-plan-num"><?php echo $__e($__fmt($coinPrice)); ?></span>
                            <span class="ws-vip-plan-unit"><?php echo $__e($coinName); ?></span>
                        </div>
                        <div class="ws-vip-plan-daily">
                            <?php if ($isBoos): ?>
                                一次开通 · 终身尊享特权
                            <?php elseif ($dayNum > 0): ?>
                                日均仅需 <?php echo $__e($__fmt($coinPrice / $dayNum)); ?> <?php echo $__e($coinName); ?>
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
                            <?php if ($isLoggedIn): ?>
                                <a class="ws-btn <?php echo $isBoos ? 'ws-btn-boos' : 'ws-btn-vip'; ?> ws-btn-block" href="<?php echo $__e($userVipUrl); ?>">立即开通</a>
                            <?php else: ?>
                                <a class="ws-btn <?php echo $isBoos ? 'ws-btn-boos' : 'ws-btn-vip'; ?> ws-btn-block login-btn" href="<?php echo $__e($loginUrl); ?>" data-auth-open="login">登录开通</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

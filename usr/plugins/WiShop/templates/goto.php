<?php
/**
 * WiShop Safe Interstitial, Special Protocol Launcher & Error Notice Page (goto.php)
 *
 * Handles:
 *  - $mode = 'protocol' : launches thunder:/magnet:/ed2k: client + copy link + auto-close hint
 *  - $mode = 'external' : external link safety warning interstitial (?url=...)
 *  - $mode = 'error'    : friendly permission denied / daily quota exceeded / expired token page
 *
 * Strictly PHP 7.4 compatible, zero external CDN, full XSS escaping, Light/Dark theme sync.
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

$__d = (isset($data) && is_array($data)) ? $data : [];
$__e = static function ($v): string {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
};

$mode = (string) ($__d['mode'] ?? ($mode ?? 'error'));
$title = (string) ($__d['title'] ?? ($title ?? '下载提示'));
$message = (string) ($__d['message'] ?? ($message ?? '请求无法继续，请返回上一页重试。'));
$targetUrl = trim((string) ($__d['target_url'] ?? ($__d['targetUrl'] ?? ($targetUrl ?? ''))));
$backUrl = trim((string) ($__d['back_url'] ?? ($__d['backUrl'] ?? ($backUrl ?? '/'))));
$vipUrl = trim((string) ($__d['vip_url'] ?? ($vipUrl ?? '/vip-prices')));
$loginUrl = trim((string) ($__d['login_url'] ?? ($loginUrl ?? '/admin/login.php')));
$showVipBtn = !empty($__d['show_vip_btn']) || strpos($message, '上限') !== false || strpos($message, '超限') !== false || strpos($message, '会员') !== false;
$showLoginBtn = !empty($__d['show_login_btn']) || strpos($message, '登录') !== false;

$siteTitle = 'WiShop';
$siteUrl = '/';
$pluginUrl = '/usr/plugins/WiShop';
try {
    $opts = \Widget\Options::alloc();
    $siteTitle = (string) $opts->title;
    $siteUrl = rtrim((string) $opts->siteUrl, '/') . '/';
    $pluginUrl = rtrim((string) $opts->pluginUrl, '/') . '/WiShop';
} catch (\Throwable $ex) {
    // defaults
}
if ($backUrl === '' || preg_match('/^\s*(?:javascript|vbscript|data):/i', $backUrl)) {
    $backUrl = $siteUrl;
}

$cssHref = $pluginUrl . '/assets/wishop-front.css';
$jsHref = $pluginUrl . '/assets/wishop-front.js';
if (is_file(dirname(__DIR__) . '/assets/wishop-front.min.css')) {
    $cssHref = $pluginUrl . '/assets/wishop-front.min.css';
}
if (is_file(dirname(__DIR__) . '/assets/wishop-front.min.js')) {
    $jsHref = $pluginUrl . '/assets/wishop-front.min.js';
}

// Strict scheme check for protocol vs external
$safeProtocolTarget = '';
$safeExternalTarget = '';
if ($mode === 'protocol' && $targetUrl !== '' && preg_match('/^(?:thunder|magnet|ed2k|ftp):/i', $targetUrl)) {
    $safeProtocolTarget = $targetUrl;
} elseif ($mode === 'external' && $targetUrl !== '' && preg_match('#^https?://#i', $targetUrl)) {
    $safeExternalTarget = $targetUrl;
}

$iconTone = $mode === 'error' ? 'is-danger' : ($mode === 'external' ? 'is-warning' : '');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo $__e($title . ' - ' . $siteTitle); ?></title>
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
        </div>
        <div class="ws-topbar-right">
            <a class="ws-btn ws-btn-ghost ws-btn-sm" href="<?php echo $__e($siteUrl); ?>">返回首页</a>
            <button type="button" class="ws-icon-btn" data-ws-theme-toggle aria-label="切换深浅色主题" title="切换深浅色主题">
                <svg class="ws-svg ws-ico-moon" viewBox="0 0 24 24"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                <svg class="ws-svg ws-ico-sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
            </button>
        </div>
    </div>
</header>

<main class="ws-goto-wrap">
    <section class="ws-goto-card">
        <div class="ws-goto-icon <?php echo $__e($iconTone); ?>">
            <?php if ($mode === 'protocol'): ?>
                <svg class="ws-svg" style="width:26px;height:26px;" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
            <?php elseif ($mode === 'external'): ?>
                <svg class="ws-svg" style="width:26px;height:26px;" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            <?php else: ?>
                <svg class="ws-svg" style="width:26px;height:26px;" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            <?php endif; ?>
        </div>

        <h1 class="ws-goto-title"><?php echo $__e($title); ?></h1>
        <p class="ws-goto-desc"><?php echo $__e($message); ?></p>

        <?php if ($mode === 'protocol' && $safeProtocolTarget !== ''): ?>
            <div class="ws-goto-url-box"><?php echo $__e($safeProtocolTarget); ?></div>
            <div class="ws-goto-actions">
                <a class="ws-btn ws-btn-primary" href="<?php echo $__e($safeProtocolTarget); ?>">立即唤起客户端下载</a>
                <button type="button" class="ws-btn ws-btn-soft" data-ws-copy="<?php echo $__e($safeProtocolTarget); ?>" data-ws-copy-tip="下载链接已复制">复制下载链接</button>
                <a class="ws-btn ws-btn-ghost" href="<?php echo $__e($backUrl); ?>">返回文章</a>
            </div>
            <script>
                (function () {
                    var target = <?php echo json_encode($safeProtocolTarget, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
                    setTimeout(function () {
                        try { window.location.href = target; } catch (e) {}
                    }, 350);
                })();
            </script>
        <?php elseif ($mode === 'external' && $safeExternalTarget !== ''): ?>
            <div class="ws-goto-url-box"><?php echo $__e($safeExternalTarget); ?></div>
            <div class="ws-goto-actions">
                <a class="ws-btn ws-btn-primary" href="<?php echo $__e($safeExternalTarget); ?>" rel="nofollow noopener noreferrer">继续访问外部链接</a>
                <a class="ws-btn ws-btn-ghost" href="<?php echo $__e($backUrl); ?>">返回本站</a>
            </div>
        <?php else: ?>
            <div class="ws-goto-actions">
                <a class="ws-btn ws-btn-primary" href="<?php echo $__e($backUrl); ?>">返回上一页</a>
                <?php if ($showVipBtn): ?>
                    <a class="ws-btn ws-btn-boos" href="<?php echo $__e($vipUrl); ?>">升级 VIP 套餐</a>
                <?php endif; ?>
                <?php if ($showLoginBtn): ?>
                    <a class="ws-btn ws-btn-soft" href="<?php echo $__e($loginUrl); ?>">前往登录</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>
</main>

<footer class="ws-footer-mini">
    &copy; <?php echo date('Y'); ?> <?php echo $__e($siteTitle); ?> · 安全下载与外链中转保护
</footer>
<script defer src="<?php echo $__e($jsHref); ?>"></script>
</body>
</html>

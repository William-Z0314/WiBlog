<?php if (!defined('__TYPECHO_ROOT_DIR__')) exit; ?>
<?php
if (!function_exists('wi_theme_options')) {
    require_once __DIR__ . '/inc/theme-options.php';
}

$themeOpts = wi_theme_options();
$brandMedia = wi_resolve_brand_media();
$siteTitleText = wi_site_title_text();
$siteDescText = wi_site_desc_text();
$isCustomizerPreview = wi_is_customizer_preview();

$footerCats = wi_top_categories(6);
$footerMenu = wi_custom_menu('footer');
$footerAboutMenu = wi_custom_menu('footer_about');
$rollbarMenu = wi_custom_menu('rollbar');
$mobileBarMenu = wi_custom_menu('mobile_bar');

$enableFooterWidget = array_key_exists('enable_footer_widget', $themeOpts) ? (bool) $themeOpts['enable_footer_widget'] : true;
$footerDescText = trim((string) ($themeOpts['footer_desc'] ?? ''));
if ($footerDescText === '') {
    $footerDescText = $siteDescText;
}
$footerContactHtml = trim((string) ($themeOpts['footer_contact_html'] ?? ''));
$footerCopyrightHtml = trim((string) ($themeOpts['footer_copyright_html'] ?? ''));
$footerCustomText = trim((string) wi_opt('footerText', ''));

$icp = trim((string) ($themeOpts['footer_icp_text'] ?? ''));
if ($icp === '') {
    $icp = trim((string) wi_opt('icp', ''));
}
$policeText = trim((string) ($themeOpts['footer_police_text'] ?? ''));
$policeUrl = trim((string) ($themeOpts['footer_police_url'] ?? ''));
if ($policeUrl !== '' && preg_match('/^\s*(?:javascript|vbscript|data):/i', $policeUrl)) {
    $policeUrl = '';
}

$enableFooterLinks = !empty($themeOpts['enable_footer_links']) && $this->is('index');
$footerLinks = $enableFooterLinks ? wi_footer_links_data(15) : [];

$enableRollbar = array_key_exists('enable_rollbar', $themeOpts) ? (bool) $themeOpts['enable_rollbar'] : true;
$enableMobileBar = array_key_exists('enable_mobile_bar', $themeOpts) ? (bool) $themeOpts['enable_mobile_bar'] : true;
$enableDarkToggle = array_key_exists('enable_dark_toggle', $themeOpts) ? (bool) $themeOpts['enable_dark_toggle'] : true;
$enableSiteSearch = array_key_exists('enable_site_search', $themeOpts) ? (bool) $themeOpts['enable_site_search'] : true;
$enableSiteNotify = !empty($themeOpts['enable_site_notify']);
$siteNotifyAuto = $enableSiteNotify && !empty($themeOpts['site_notify_auto']);
$enableLinksPage = array_key_exists('enable_links_page', $themeOpts) ? (bool) $themeOpts['enable_links_page'] : true;
$enableTagsPage = array_key_exists('enable_tags_page', $themeOpts) ? (bool) $themeOpts['enable_tags_page'] : true;
$enableUserLogin = array_key_exists('enable_user_login', $themeOpts) ? (bool) $themeOpts['enable_user_login'] : true;
$enablePopupLogin = array_key_exists('enable_popup_login', $themeOpts) ? (bool) $themeOpts['enable_popup_login'] : true;
$enableImgCaptcha = !empty($themeOpts['enable_img_captcha']);
$enableMailCaptcha = !empty($themeOpts['enable_mail_captcha']);
$userAgreementUrl = trim((string) ($themeOpts['user_agreement_url'] ?? ''));
$privacyPolicyUrl = trim((string) ($themeOpts['privacy_policy_url'] ?? ''));
if (preg_match('/^\s*(?:javascript|vbscript|data):/i', $userAgreementUrl)) {
    $userAgreementUrl = '';
}
if (preg_match('/^\s*(?:javascript|vbscript|data):/i', $privacyPolicyUrl)) {
    $privacyPolicyUrl = '';
}

$sitemapUrl = wi_url('sitemap.xml');
$currentUser = \Widget\User::alloc();
$isLoggedIn = (bool) $currentUser->hasLogin();
$adminClass = wi_admin_class();
$modalRegSetting = !empty($themeOpts['enable_user_register']) ? '1' : '0';
$turnstileSiteKey = '';
$frontBundleFooter = function_exists('wi_front_bundle') ? wi_front_bundle() : null;
if (is_array($frontBundleFooter) && isset($frontBundleFooter['settings']) && is_array($frontBundleFooter['settings'])) {
    if ((string) ($frontBundleFooter['settings']['turnstile_enabled'] ?? '0') === '1') {
        $turnstileSiteKey = trim((string) ($frontBundleFooter['settings']['turnstile_site_key'] ?? ''));
    }
} elseif ($adminClass && method_exists($adminClass, 'setting')) {
    try {
        if ((string) $adminClass::setting('turnstile_enabled', '0') === '1') {
            $turnstileSiteKey = trim((string) $adminClass::setting('turnstile_site_key', ''));
        }
    } catch (\Throwable $e) {
        $turnstileSiteKey = '';
    }
}
$allowRegister = !empty($this->options->allowRegister) && $modalRegSetting === '1';
$currentUri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
$loginUrl = wi_login_url($currentUri);
$isIndexViewFooter = $this->is('index');
$isSingleView = $this->is('post') || $this->is('page');
$isSaveData = isset($_SERVER['HTTP_SAVE_DATA']) && strtolower(trim((string) $_SERVER['HTTP_SAVE_DATA'])) === 'on';
$optSpeculationRules = (array_key_exists('opt_speculation_rules', $themeOpts) ? (bool) $themeOpts['opt_speculation_rules'] : true) && !$isSaveData;
$customFooterJs = wi_custom_footer_js();

$wiBlogConfig = [
    'actionUrl'            => wi_url('action/wiadmin'),
    'isLoggedIn'           => $isLoggedIn,
    'allowRegister'        => $allowRegister,
    'turnstileSiteKey'     => $turnstileSiteKey,
    'siteUrl'              => (string) $this->options->siteUrl,
    'siteNotifyEnabled'    => $enableSiteNotify,
    'siteNotifyAuto'       => $siteNotifyAuto,
    'enableTranslate'      => !empty($themeOpts['enable_translate']),
    'defaultLocale'        => (string) ($themeOpts['default_locale'] ?? 'zh_CN'),
    'enableImgCaptcha'     => $enableImgCaptcha,
    'enableMailCaptcha'    => $enableMailCaptcha,
    'homeTransparentHeader'=> !empty($themeOpts['home_header_transparent']),
    'enableSiteSearch'     => $enableSiteSearch,
    'searchTitleOnly'      => !empty($themeOpts['search_title_only']),
    'isCustomizerPreview'  => $isCustomizerPreview,
    'posterScriptUrl'      => wi_theme_asset('assets/js/poster.min.js') . '?v=' . wi_asset_ver('assets/js/poster.min.js'),
];
?>
<footer class="site-footer">
    <?php if ($enableFooterWidget): ?>
        <div class="container footer-grid">
            <div class="footer-brand">
                <a class="footer-logo<?php echo !empty($brandMedia['has_custom_dark']) ? ' has-dark-logo' : ''; ?>" href="<?php $this->options->siteUrl(); ?>">
                    <?php if (!empty($brandMedia['has_custom_light'])): ?>
                        <img class="brand-logo-light" src="<?php echo wi_esc($brandMedia['logo_light']); ?>" alt="<?php echo wi_esc($siteTitleText); ?>" width="34" height="34" loading="lazy" decoding="async">
                    <?php else: ?>
                        <picture class="brand-logo-light">
                            <source srcset="<?php echo wi_theme_asset('assets/img/logo.webp'); ?>?v=<?php echo wi_esc(wi_asset_ver('assets/img/logo.webp')); ?>" type="image/webp">
                            <img src="<?php echo wi_theme_asset('assets/img/logo.png'); ?>?v=<?php echo wi_esc(wi_asset_ver('assets/img/logo.png')); ?>" alt="<?php echo wi_esc($siteTitleText); ?>" width="34" height="34" loading="lazy" decoding="async">
                        </picture>
                    <?php endif; ?>
                    <?php if (!empty($brandMedia['has_custom_dark'])): ?>
                        <img class="brand-logo-dark" src="<?php echo wi_esc($brandMedia['logo_dark']); ?>" alt="<?php echo wi_esc($siteTitleText); ?>" width="34" height="34" loading="lazy" decoding="async">
                    <?php endif; ?>
                    <span><?php echo wi_esc($siteTitleText); ?></span>
                </a>
                <?php if ($footerDescText !== ''): ?>
                    <p class="footer-desc"><?php echo wi_esc($footerDescText); ?></p>
                <?php endif; ?>
                <?php if (trim((string) ($themeOpts['footer_desc'] ?? '')) === ''): ?>
                    <p class="footer-note">记录云服务器评测、运维教程与建站实践，保持实用与持续更新。</p>
                <?php endif; ?>
            </div>

            <div class="footer-col">
                <h4 data-i18n="footer_quick">快速导航</h4>
                <ul>
                    <?php if (!empty($footerMenu)): ?>
                        <?php foreach ($footerMenu as $item): ?>
                            <?php
                            $itemTarget = (isset($item['target']) && $item['target'] === '_blank') ? ' target="_blank" rel="noopener"' : '';
                            $itemIcon = isset($item['icon']) ? trim((string) $item['icon']) : '';
                            $itemIconHtml = $itemIcon !== '' ? wi_render_nav_icon($itemIcon, 'nav-svg') : '';
                            ?>
                            <li>
                                <a href="<?php echo wi_esc($item['url']); ?>"<?php echo $itemTarget; ?>>
                                    <span><?php echo $itemIconHtml; ?><?php echo wi_esc($item['title']); ?></span>
                                </a>
                                <?php if (!empty($item['children'])): ?>
                                    <ul class="footer-sub">
                                        <?php foreach ($item['children'] as $child): ?>
                                            <?php $childTarget = (isset($child['target']) && $child['target'] === '_blank') ? ' target="_blank" rel="noopener"' : ''; ?>
                                            <li><a href="<?php echo wi_esc($child['url']); ?>"<?php echo $childTarget; ?>><?php echo wi_esc($child['title']); ?></a></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    <?php elseif (!empty($footerCats)): ?>
                        <?php foreach ($footerCats as $cat): ?>
                            <li>
                                <a href="<?php echo wi_esc($cat['url']); ?>">
                                    <span><?php echo wi_esc($cat['name']); ?></span>
                                    <em><?php echo intval($cat['count']); ?></em>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <li><a href="<?php $this->options->siteUrl(); ?>">全部文章</a></li>
                    <?php endif; ?>
                </ul>
            </div>

            <div class="footer-col">
                <h4 data-i18n="footer_about">关于本站</h4>
                <ul>
                    <?php if (!empty($footerAboutMenu)): ?>
                        <?php foreach ($footerAboutMenu as $item): ?>
                            <?php
                            $itemTarget = (isset($item['target']) && $item['target'] === '_blank') ? ' target="_blank" rel="noopener"' : '';
                            $itemIcon = isset($item['icon']) ? trim((string) $item['icon']) : '';
                            $itemIconHtml = $itemIcon !== '' ? wi_render_nav_icon($itemIcon, 'nav-svg') : '';
                            ?>
                            <li>
                                <a href="<?php echo wi_esc($item['url']); ?>"<?php echo $itemTarget; ?>>
                                    <span><?php echo $itemIconHtml; ?><?php echo wi_esc($item['title']); ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <li><a href="<?php echo wi_esc(wi_page_url('about')); ?>">关于本站</a></li>
                        <?php if ($enableLinksPage): ?>
                            <li><a href="<?php echo wi_esc(wi_page_url('links')); ?>">友情链接</a></li>
                        <?php endif; ?>
                        <?php if ($enableTagsPage): ?>
                            <li><a href="<?php echo wi_esc(wi_page_url('tags')); ?>">标签聚合</a></li>
                        <?php endif; ?>
                        <li><a href="<?php echo wi_esc(wi_page_url('privacy-policy')); ?>">隐私政策</a></li>
                        <li><a href="<?php echo wi_esc($sitemapUrl); ?>" target="_blank" rel="noopener">站点地图</a></li>
                        <li><a href="<?php $this->options->feedUrl(); ?>" target="_blank" rel="noopener">RSS 订阅</a></li>
                    <?php endif; ?>
                </ul>
            </div>

            <div class="footer-col footer-cta">
                <?php if ($footerContactHtml !== ''): ?>
                    <h4 data-i18n="footer_contact">联系我们</h4>
                    <div class="footer-contact-rich"><?php echo wi_sanitize_popup_html($footerContactHtml); ?></div>
                <?php else: ?>
                    <h4 data-i18n="footer_contact">交流与订阅</h4>
                    <p>服务器选购、环境部署与建站问题，欢迎在文章评论区留言或交换友链。</p>
                    <div class="footer-cta-actions">
                        <?php if ($enableLinksPage): ?>
                            <a class="footer-cta-btn is-primary" href="<?php echo wi_esc(wi_page_url('links')); ?>">
                                申请友链 <?php echo wi_icon('arrow-right'); ?>
                            </a>
                        <?php endif; ?>
                        <a class="footer-cta-btn" href="<?php $this->options->feedUrl(); ?>" target="_blank" rel="noopener">
                            <?php echo wi_icon('rss'); ?> RSS
                        </a>
                        <a class="footer-cta-btn" href="<?php echo wi_esc($sitemapUrl); ?>" target="_blank" rel="noopener">
                            Sitemap
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($footerCustomText !== ''): ?>
        <div class="container footer-custom">
            <?php echo $footerCustomText; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($footerLinks)): ?>
        <div class="container footer-links-bar" aria-label="友情链接">
            <span class="footer-links-label"><?php echo wi_icon('link'); ?>友情链接：</span>
            <ul class="footer-links-list">
                <?php foreach ($footerLinks as $fl): ?>
                    <li><a href="<?php echo wi_esc($fl['href']); ?>" target="_blank" rel="noopener"><?php echo wi_esc($fl['title']); ?></a></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="footer-bottom">
        <div class="container footer-bottom-inner">
            <span>
                <?php if ($footerCopyrightHtml !== ''): ?>
                    <?php echo wi_sanitize_popup_html($footerCopyrightHtml); ?>
                <?php else: ?>
                    © <?php echo date('Y'); ?> <a href="<?php $this->options->siteUrl(); ?>"><?php echo wi_esc($siteTitleText); ?></a> · All rights reserved.
                <?php endif; ?>
            </span>
            <span class="footer-tech">
                Powered by WiBlog ·
                <a href="<?php $this->options->feedUrl(); ?>" target="_blank" rel="noopener">RSS</a> ·
                <a href="<?php echo wi_esc($sitemapUrl); ?>" target="_blank" rel="noopener">Sitemap</a>
            </span>
            <?php if ($icp !== '' || $policeText !== ''): ?>
                <span class="footer-beian">
                    <?php if ($icp !== ''): ?>
                        <a class="footer-icp" href="https://beian.miit.gov.cn/" target="_blank" rel="noopener nofollow"><?php echo wi_esc($icp); ?></a>
                    <?php endif; ?>
                    <?php if ($policeText !== ''): ?>
                        <?php if ($policeUrl !== ''): ?>
                            <a class="footer-police" href="<?php echo wi_esc($policeUrl); ?>" target="_blank" rel="noopener nofollow"><?php echo wi_icon('shield'); ?><?php echo wi_esc($policeText); ?></a>
                        <?php else: ?>
                            <span class="footer-police"><?php echo wi_icon('shield'); ?><?php echo wi_esc($policeText); ?></span>
                        <?php endif; ?>
                    <?php endif; ?>
                </span>
            <?php endif; ?>
        </div>
    </div>
</footer>

<div class="float-tools" aria-label="页面快捷工具">
    <?php if ($enableRollbar && !empty($rollbarMenu)): ?>
        <div class="wi-rollbar" aria-label="快捷入口">
            <?php foreach (array_slice($rollbarMenu, 0, 6) as $rb): ?>
                <?php
                $rbTarget = (isset($rb['target']) && $rb['target'] === '_blank') ? ' target="_blank" rel="noopener"' : '';
                $rbIcon = isset($rb['icon']) ? trim((string) $rb['icon']) : '';
                $rbIconHtml = $rbIcon !== '' ? wi_render_nav_icon($rbIcon, 'rollbar-svg') : wi_icon('spark', 'rollbar-svg');
                ?>
                <a class="float-btn wi-rollbar-item" href="<?php echo wi_esc($rb['url']); ?>"<?php echo $rbTarget; ?> title="<?php echo wi_esc($rb['title']); ?>" aria-label="<?php echo wi_esc($rb['title']); ?>">
                    <?php echo $rbIconHtml; ?>
                    <span class="wi-rollbar-tip"><?php echo wi_esc($rb['title']); ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if ($enableDarkToggle): ?>
        <button class="float-btn theme-toggle" data-theme-toggle type="button" aria-label="切换深浅色主题" aria-pressed="false" title="切换深浅色主题">
            <?php echo wi_icon('sun', 'icon-sun'); ?>
            <?php echo wi_icon('moon', 'icon-moon'); ?>
        </button>
    <?php endif; ?>
    <button class="float-btn back-top" id="backTop" type="button" aria-label="回到顶部" title="回到顶部">
        <?php echo wi_icon('arrow-up'); ?>
    </button>
</div>

<?php if ($enableMobileBar): ?>
<nav class="wi-m-navbar" aria-label="移动端底部导航">
    <ul>
        <?php if (!empty($mobileBarMenu)): ?>
            <?php foreach (array_slice($mobileBarMenu, 0, 5) as $mb): ?>
                <?php
                $mbTarget = (isset($mb['target']) && $mb['target'] === '_blank') ? ' target="_blank" rel="noopener"' : '';
                $mbIcon = isset($mb['icon']) ? trim((string) $mb['icon']) : '';
                $mbIconHtml = $mbIcon !== '' ? wi_render_nav_icon($mbIcon) : wi_icon('spark');
                $mbActive = wi_nav_active($mb, $this);
                ?>
                <li>
                    <a class="<?php echo $mbActive ? 'is-active' : ''; ?>" href="<?php echo wi_esc($mb['url']); ?>"<?php echo $mbTarget; ?>>
                        <?php echo $mbIconHtml; ?>
                        <span><?php echo wi_esc($mb['title']); ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        <?php else: ?>
            <li>
                <a class="<?php echo $this->is('index') ? 'is-active' : ''; ?>" href="<?php $this->options->siteUrl(); ?>">
                    <?php echo wi_icon('home'); ?>
                    <span data-i18n="nav_home">首页</span>
                </a>
            </li>
            <li>
                <a class="<?php echo $this->is('page', 'archives') ? 'is-active' : ''; ?>" href="<?php echo wi_esc(wi_page_url('archives')); ?>">
                    <?php echo wi_icon('archive'); ?>
                    <span data-i18n="nav_archives">归档</span>
                </a>
            </li>
            <?php if ($enableSiteSearch): ?>
                <li>
                    <button type="button" data-mobile-search-trigger>
                        <?php echo wi_icon('search'); ?>
                        <span data-i18n="btn_search">搜索</span>
                    </button>
                </li>
            <?php endif; ?>
            <?php if ($isLoggedIn): ?>
                <li>
                    <a href="<?php echo wi_esc((string) $this->options->profileUrl); ?>">
                        <?php echo wi_icon('user'); ?>
                        <span data-i18n="nav_mine">我的</span>
                    </a>
                </li>
            <?php elseif ($enableUserLogin): ?>
                <li>
                    <a href="<?php echo wi_esc($loginUrl); ?>"<?php if ($enablePopupLogin): ?> data-auth-open="login"<?php endif; ?>>
                        <?php echo wi_icon('user'); ?>
                        <span data-i18n="nav_login">登录</span>
                    </a>
                </li>
            <?php endif; ?>
        <?php endif; ?>
    </ul>
</nav>
<?php endif; ?>

<?php if ($enableSiteNotify): ?>
<div class="wi-modal wi-notify-modal" id="wiNotifyModal" hidden aria-hidden="true">
    <div class="wi-modal-backdrop" data-notify-close></div>
    <div class="wi-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="wiNotifyTitle" tabindex="-1">
        <div class="wi-modal-head">
            <h3 class="wi-modal-title" id="wiNotifyTitle"><?php echo wi_icon('megaphone'); ?><span>站点公告</span></h3>
            <button class="wi-modal-close" type="button" data-notify-close aria-label="关闭公告">
                <?php echo wi_icon('close'); ?>
            </button>
        </div>
        <div class="wi-modal-body wi-notify-body" id="wiNotifyBody">
            <p class="wi-notify-loading">正在加载公告内容…</p>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (!$isLoggedIn && $enableUserLogin && $enablePopupLogin): ?>
<div class="wi-modal" id="authModal" hidden aria-hidden="true">
    <div class="wi-modal-backdrop" data-auth-close></div>
    <div class="wi-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="authModalTitle" tabindex="-1">
        <div class="wi-modal-head">
            <h3 class="wi-modal-title" id="authModalTitle">账号登录</h3>
            <button class="wi-modal-close" type="button" data-auth-close aria-label="关闭弹窗">
                <?php echo wi_icon('close'); ?>
            </button>
        </div>

        <?php if ($allowRegister): ?>
            <div class="wi-modal-tabs" role="tablist">
                <button class="wi-modal-tab is-active" type="button" role="tab" data-auth-tab="login" aria-selected="true">登录</button>
                <button class="wi-modal-tab" type="button" role="tab" data-auth-tab="register" aria-selected="false">注册账号</button>
            </div>
        <?php endif; ?>

        <div class="wi-modal-body">
            <div class="wi-modal-error" id="authModalError" hidden role="alert"></div>
            <div class="wi-modal-success" id="authModalSuccess" hidden role="status"></div>

            <form id="authLoginForm" data-auth-pane="login" method="post" action="<?php echo wi_esc(wi_url('action/wiadmin?do=auth-login')); ?>" novalidate>
                <input type="hidden" name="referer" value="<?php echo wi_esc($currentUri); ?>">
                <div class="wi-modal-field">
                    <label for="authLoginName">用户名或邮箱</label>
                    <input type="text" id="authLoginName" name="name" autocomplete="username" required placeholder="请输入用户名或邮箱">
                </div>
                <div class="wi-modal-field">
                    <label for="authLoginPass">密码</label>
                    <input type="password" id="authLoginPass" name="password" autocomplete="current-password" required placeholder="请输入登录密码">
                </div>
                <?php if ($enableImgCaptcha): ?>
                    <div class="wi-modal-field wi-captcha-field">
                        <label for="authLoginCaptcha">图形验证码</label>
                        <div class="wi-captcha-row">
                            <input type="text" id="authLoginCaptcha" name="captcha_code" maxlength="6" autocomplete="off" required placeholder="输入 4 位验证码">
                            <button type="button" class="wi-captcha-img-btn" data-captcha-refresh="login" title="点击刷新验证码">
                                <img data-captcha-img="login" src="<?php echo wi_esc(wi_url('action/wiadmin?do=captcha-img&scene=login')); ?>" alt="图形验证码" width="110" height="38" loading="lazy">
                            </button>
                        </div>
                    </div>
                <?php endif; ?>
                <div class="wi-auth-row">
                    <label class="wi-auth-check">
                        <input type="checkbox" name="remember" value="1" checked>
                        <span>30 天内保持登录</span>
                    </label>
                    <a class="text-link" href="<?php echo wi_esc($loginUrl); ?>">标准登录页</a>
                </div>
                <button type="submit" class="btn btn-primary wi-modal-submit">立即登录</button>
            </form>

            <?php if ($allowRegister): ?>
                <form id="authRegisterForm" data-auth-pane="register" method="post" action="<?php echo wi_esc(wi_url('action/wiadmin?do=auth-register')); ?>" hidden novalidate>
                    <input type="hidden" name="referer" value="<?php echo wi_esc($currentUri); ?>">
                    <div class="wi-auth-hp" aria-hidden="true">
                        <label for="authRegHp">留空</label>
                        <input type="text" id="authRegHp" name="website_hp" tabindex="-1" autocomplete="off">
                    </div>
                    <div class="wi-modal-field">
                        <label for="authRegName">用户名</label>
                        <input type="text" id="authRegName" name="name" autocomplete="username" minlength="2" maxlength="32" required placeholder="2~32 个字符，不含空格">
                    </div>
                    <div class="wi-modal-field">
                        <label for="authRegMail">电子邮箱</label>
                        <input type="email" id="authRegMail" name="mail" autocomplete="email" maxlength="64" required placeholder="用于接收评论回复通知">
                    </div>
                    <?php if ($enableImgCaptcha): ?>
                        <div class="wi-modal-field wi-captcha-field">
                            <label for="authRegCaptcha">图形验证码</label>
                            <div class="wi-captcha-row">
                                <input type="text" id="authRegCaptcha" name="captcha_code" maxlength="6" autocomplete="off" required placeholder="输入 4 位验证码">
                                <button type="button" class="wi-captcha-img-btn" data-captcha-refresh="register" title="点击刷新验证码">
                                    <img data-captcha-img="register" src="<?php echo wi_esc(wi_url('action/wiadmin?do=captcha-img&scene=register')); ?>" alt="图形验证码" width="110" height="38" loading="lazy">
                                </button>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ($enableMailCaptcha): ?>
                        <div class="wi-modal-field wi-mail-captcha-field">
                            <label for="authRegMailCode">邮箱验证码</label>
                            <div class="wi-captcha-row">
                                <input type="text" id="authRegMailCode" name="mail_captcha_code" maxlength="8" autocomplete="one-time-code" required placeholder="6 位邮箱验证码">
                                <button type="button" class="btn btn-ghost btn-sm wi-mail-captcha-btn" data-mail-captcha-send>发送验证码</button>
                            </div>
                        </div>
                    <?php endif; ?>
                    <div class="wi-modal-field">
                        <label for="authRegPass">设置密码</label>
                        <input type="password" id="authRegPass" name="password" autocomplete="new-password" minlength="6" maxlength="32" required placeholder="6~32 位密码">
                    </div>
                    <div class="wi-modal-field">
                        <label for="authRegConfirm">确认密码</label>
                        <input type="password" id="authRegConfirm" name="confirm" autocomplete="new-password" minlength="6" maxlength="32" required placeholder="再次输入密码">
                    </div>
                    <button type="submit" class="btn btn-primary wi-modal-submit">注册并登录</button>
                </form>
            <?php endif; ?>

            <?php if ($userAgreementUrl !== '' || $privacyPolicyUrl !== ''): ?>
                <p class="wi-auth-legal">
                    登录或注册即表示同意本站
                    <?php if ($userAgreementUrl !== ''): ?>
                        <a href="<?php echo wi_esc($userAgreementUrl); ?>" target="_blank" rel="noopener">用户协议</a>
                    <?php endif; ?>
                    <?php if ($userAgreementUrl !== '' && $privacyPolicyUrl !== ''): ?>与<?php endif; ?>
                    <?php if ($privacyPolicyUrl !== ''): ?>
                        <a href="<?php echo wi_esc($privacyPolicyUrl); ?>" target="_blank" rel="noopener">隐私政策</a>
                    <?php endif; ?>
                </p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<?php wi_render_popups($this); ?>
<?php if (function_exists('wi_van_render_illust_popup')) { wi_van_render_illust_popup(); } ?>
<?php if (function_exists('wi_van_render_footer_promo')) { wi_van_render_footer_promo($this); } ?>

<script>window.WiBlogConfig=<?php echo json_encode($wiBlogConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;</script>
<script defer src="<?php echo wi_theme_asset('assets/js/core.min.js'); ?>?v=<?php echo wi_esc(wi_asset_ver('assets/js/core.min.js')); ?>"></script>
<?php if ($isIndexViewFooter && is_file(__DIR__ . '/assets/js/home.min.js')): ?>
<script defer src="<?php echo wi_theme_asset('assets/js/home.min.js'); ?>?v=<?php echo wi_esc(wi_asset_ver('assets/js/home.min.js')); ?>"></script>
<?php endif; ?>
<?php if ($isSingleView): ?>
<script defer src="<?php echo wi_theme_asset('assets/js/post-enhance.min.js'); ?>?v=<?php echo wi_esc(wi_asset_ver('assets/js/post-enhance.min.js')); ?>"></script>
<?php endif; ?>
<?php
$vanLoadJsFooter = function_exists('wi_van_should_load_js') && wi_van_should_load_js($this);
if ($vanLoadJsFooter && is_file(__DIR__ . '/assets/js/van-fx.min.js')):
    $wiVanConfig = function_exists('wi_van_front_config') ? wi_van_front_config($this) : [];
?>
<script>window.WiVanConfig=<?php echo json_encode($wiVanConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;</script>
<script defer src="<?php echo wi_theme_asset('assets/js/van-fx.min.js'); ?>?v=<?php echo wi_esc(wi_asset_ver('assets/js/van-fx.min.js')); ?>"></script>
<?php endif; ?>
<?php
$wishopFrontJs = (function_exists('wi_wishop_should_load_front_assets') && wi_wishop_should_load_front_assets($this))
    ? wi_wishop_asset_url('wishop-front', 'js')
    : '';
if ($wishopFrontJs !== ''):
    $wsNonce = '';
    try {
        $sec = (isset($this->security) && is_object($this->security)) ? $this->security : \Widget\Security::alloc();
        $wsNonce = (string) $sec->getToken($currentUri !== '' ? $currentUri : '/');
    } catch (\Throwable $e) {
        $wsNonce = '';
    }
    $wsCoinName = '金币';
    $wsCoinRate = 10;
    $wsShopMode = 'all';
    if (class_exists('\TypechoPlugin\WiShop\Db') && method_exists('\TypechoPlugin\WiShop\Db', 'setting')) {
        try {
            $cn = trim((string) \TypechoPlugin\WiShop\Db::setting('shop_coin_name', '金币'));
            if ($cn !== '') {
                $wsCoinName = $cn;
            }
            $cr = intval(\TypechoPlugin\WiShop\Db::setting('shop_coin_rate', 10));
            if ($cr > 0) {
                $wsCoinRate = $cr;
            }
            $sm = trim((string) \TypechoPlugin\WiShop\Db::setting('shop_mode', 'all'));
            if ($sm !== '') {
                $wsShopMode = $sm;
            }
        } catch (\Throwable $e) {
            $wsCoinName = '金币';
        }
    }
    $wiShopConfig = [
        'actionUrl'  => wi_url('action/wishop'),
        'captchaUrl' => wi_url('action/wishop?do=captcha-img'),
        'nonce'      => $wsNonce,
        'coinName'   => $wsCoinName,
        'coinRate'   => $wsCoinRate,
        'loggedIn'   => $isLoggedIn,
        'loginUrl'   => $loginUrl,
        'userUrl'    => wi_home_url('user'),
        'vipUrl'     => wi_home_url('vip-prices'),
        'shopMode'   => $wsShopMode,
        'siteUrl'    => (string) $this->options->siteUrl,
    ];
?>
<script>window.WiShopConfig=<?php echo json_encode($wiShopConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;</script>
<script defer src="<?php echo wi_esc($wishopFrontJs); ?>"></script>
<?php endif; ?>
<?php if ($optSpeculationRules): ?>
<script type="speculationrules">
{"prerender":[{"where":{"and":[{"href_matches":"/*"},{"not":{"href_matches":["/admin/*","/action/*","/go/*","/go-link*","/goto*","/user/*","/user","/vip-prices*","/pay/*","/logout*","/feed*","/sitemap*","/search/*"]}},{"not":{"href_matches":{"search":"(.+)"}}},{"not":{"selector_matches":"[rel~=\"nofollow\"],[data-no-prefetch],[download]"}}]},"eagerness":"moderate"}],"prefetch":[{"where":{"and":[{"href_matches":"/*"},{"not":{"href_matches":["/admin/*","/action/*","/go/*","/go-link*","/goto*","/user/*","/user","/vip-prices*","/pay/*","/logout*","/feed*","/sitemap*","/search/*"]}},{"not":{"href_matches":{"search":"(.+)"}}},{"not":{"selector_matches":"[rel~=\"nofollow\"],[data-no-prefetch],[download]"}}]},"eagerness":"conservative"}]}
</script>
<?php endif; ?>
<?php if ($isCustomizerPreview): ?>
<script>
(function(){
  window.addEventListener('message', function(e){
    if (e.origin !== window.location.origin || !e.data || e.data.type !== 'wi-preview-css') return;
    var el = document.getElementById('wi-custom-css');
    if (!el) {
      el = document.createElement('style');
      el.id = 'wi-custom-css';
      document.head.appendChild(el);
    }
    el.textContent = String(e.data.css || '');
  });
})();
</script>
<?php endif; ?>
<?php if ($customFooterJs !== ''): ?>
<?php echo $customFooterJs . "\n"; ?>
<?php endif; ?>
<?php $this->footer(); ?>
<?php if (function_exists('wi_render_icon_sprite')) { wi_render_icon_sprite(); } ?>
</body>
</html>

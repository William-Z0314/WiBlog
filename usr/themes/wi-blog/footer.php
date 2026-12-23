<?php if (!defined('__TYPECHO_ROOT_DIR__')) exit; ?>
<?php
$footerCats = wi_top_categories(6);
$footerMenu = wi_custom_menu('footer');
$footerCustomText = trim((string) wi_opt('footerText', ''));
$icp = trim((string) wi_opt('icp', ''));
$sitemapUrl = wi_url('sitemap.xml');

$currentUser = \Widget\User::alloc();
$isLoggedIn = (bool) $currentUser->hasLogin();
$adminClass = wi_admin_class();
$modalRegSetting = '1';
$turnstileSiteKey = '';
if ($adminClass && method_exists($adminClass, 'setting')) {
    try {
        $modalRegSetting = (string) $adminClass::setting('auth_modal_register_enabled', '1');
        if ((string) $adminClass::setting('turnstile_enabled', '0') === '1') {
            $turnstileSiteKey = trim((string) $adminClass::setting('turnstile_site_key', ''));
        }
    } catch (\Throwable $e) {
        $modalRegSetting = '1';
        $turnstileSiteKey = '';
    }
}
$allowRegister = !empty($this->options->allowRegister) && $modalRegSetting === '1';
$currentUri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
$loginUrl = wi_login_url($currentUri);
$isSingleView = $this->is('post') || $this->is('page');

$wiBlogConfig = [
    'actionUrl'        => wi_url('action/wiadmin'),
    'isLoggedIn'       => $isLoggedIn,
    'allowRegister'    => $allowRegister,
    'turnstileSiteKey' => $turnstileSiteKey,
    'siteUrl'          => (string) $this->options->siteUrl,
];
?>
<footer class="site-footer">
    <div class="container footer-grid">
        <div class="footer-brand">
            <a class="footer-logo" href="<?php $this->options->siteUrl(); ?>">
                <img src="<?php echo wi_theme_asset('assets/img/logo.svg'); ?>?v=<?php echo wi_esc(wi_asset_ver('assets/img/logo.svg')); ?>" alt="<?php $this->options->title(); ?>" width="34" height="34" loading="lazy" decoding="async">
                <span><?php $this->options->title(); ?></span>
            </a>
            <p class="footer-desc"><?php $this->options->description(); ?></p>
            <p class="footer-note">记录云服务器评测、运维教程与建站实践，保持实用与持续更新。</p>
        </div>

        <div class="footer-col">
            <h4>内容分类</h4>
            <ul>
                <?php if (!empty($footerCats)): ?>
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
            <h4>快速链接</h4>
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
                <?php else: ?>
                    <li><a href="<?php $this->options->siteUrl(); ?>">首页</a></li>
                    <li><a href="<?php echo wi_esc(wi_page_url('about')); ?>">关于本站</a></li>
                    <li><a href="<?php echo wi_esc(wi_page_url('links')); ?>">友情链接</a></li>
                    <li><a href="<?php echo wi_esc(wi_page_url('privacy-policy')); ?>">隐私政策</a></li>
                    <li><a href="<?php echo wi_esc($sitemapUrl); ?>" target="_blank" rel="noopener">站点地图</a></li>
                    <li><a href="<?php $this->options->feedUrl(); ?>" target="_blank" rel="noopener">RSS 订阅</a></li>
                <?php endif; ?>
            </ul>
        </div>

        <div class="footer-col footer-cta">
            <h4>交流与订阅</h4>
            <p>服务器选购、环境部署与建站问题，欢迎在文章评论区留言或交换友链。</p>
            <div class="footer-cta-actions">
                <a class="footer-cta-btn is-primary" href="<?php echo wi_esc(wi_page_url('links')); ?>">
                    申请友链 <?php echo wi_icon('arrow-right'); ?>
                </a>
                <a class="footer-cta-btn" href="<?php $this->options->feedUrl(); ?>" target="_blank" rel="noopener">
                    <?php echo wi_icon('rss'); ?> RSS
                </a>
                <a class="footer-cta-btn" href="<?php echo wi_esc($sitemapUrl); ?>" target="_blank" rel="noopener">
                    Sitemap
                </a>
            </div>
        </div>
    </div>

    <?php if ($footerCustomText !== ''): ?>
        <div class="container footer-custom">
            <?php echo $footerCustomText; ?>
        </div>
    <?php endif; ?>

    <div class="footer-bottom">
        <div class="container footer-bottom-inner">
            <span>© <?php echo date('Y'); ?> <a href="<?php $this->options->siteUrl(); ?>"><?php $this->options->title(); ?></a> · All rights reserved.</span>
            <span class="footer-tech">
                Powered by WiBlog ·
                <a href="<?php $this->options->feedUrl(); ?>" target="_blank" rel="noopener">RSS</a> ·
                <a href="<?php echo wi_esc($sitemapUrl); ?>" target="_blank" rel="noopener">Sitemap</a>
            </span>
            <?php if ($icp !== ''): ?>
                <a class="footer-icp" href="https://beian.miit.gov.cn/" target="_blank" rel="noopener nofollow"><?php echo wi_esc($icp); ?></a>
            <?php endif; ?>
        </div>
    </div>
</footer>

<div class="float-tools" aria-label="页面快捷工具">
    <button class="float-btn theme-toggle" data-theme-toggle type="button" aria-label="切换深浅色主题" aria-pressed="false" title="切换深浅色主题">
        <?php echo wi_icon('sun', 'icon-sun'); ?>
        <?php echo wi_icon('moon', 'icon-moon'); ?>
    </button>
    <button class="float-btn back-top" id="backTop" type="button" aria-label="回到顶部" title="回到顶部">
        <?php echo wi_icon('arrow-up'); ?>
    </button>
</div>

<?php if (!$isLoggedIn): ?>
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
        </div>
    </div>
</div>
<?php endif; ?>

<?php wi_render_popups($this); ?>

<script>window.WiBlogConfig=<?php echo json_encode($wiBlogConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;</script>
<script defer src="<?php echo wi_theme_asset('assets/js/core.min.js'); ?>?v=<?php echo wi_esc(wi_asset_ver('assets/js/core.min.js')); ?>"></script>
<?php if ($isSingleView): ?>
<script defer src="<?php echo wi_theme_asset('assets/js/post-enhance.min.js'); ?>?v=<?php echo wi_esc(wi_asset_ver('assets/js/post-enhance.min.js')); ?>"></script>
<?php endif; ?>
<script type="speculationrules">
{"prerender":[{"where":{"and":[{"href_matches":"/*"},{"not":{"href_matches":["/admin/*","/action/*","/go/*","/logout*","/feed*","/sitemap*","/search/*"]}},{"not":{"href_matches":{"search":"(.+)"}}},{"not":{"selector_matches":"[rel~=\"nofollow\"],[data-no-prefetch],[download]"}}]},"eagerness":"moderate"}],"prefetch":[{"where":{"and":[{"href_matches":"/*"},{"not":{"href_matches":["/admin/*","/action/*","/go/*","/logout*","/feed*","/sitemap*","/search/*"]}},{"not":{"href_matches":{"search":"(.+)"}}},{"not":{"selector_matches":"[rel~=\"nofollow\"],[data-no-prefetch],[download]"}}]},"eagerness":"conservative"}]}
</script>
<?php $this->footer(); ?>
<?php if (function_exists('wi_render_icon_sprite')) { wi_render_icon_sprite(); } ?>
</body>
</html>

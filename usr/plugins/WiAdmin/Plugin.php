<?php

namespace TypechoPlugin\WiAdmin;

use Typecho\Common;
use Typecho\Plugin as TypechoPlugin;
use Typecho\Plugin\PluginInterface;
use Typecho\Widget\Helper\Form;
use Typecho\Widget\Helper\Form\Element\Fake;
use Utils\Helper;
use Widget\Archive;
use Widget\Notice;
use Widget\Options;
use Widget\Security;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * WiAdmin 后台增强与运营中心插件
 *
 * 功能：全后台现代 UI 设计系统、新版文章写作台、运营总览、全站弹窗、菜单管理、
 * 优惠码、友链、返利短链、系列专栏、用户管理、分类增强、集成扩展（反垃圾/通知/SEO/AI/探针）、
 * 操作日志与登录安全、站点设置、维护工具。
 *
 * @package WiAdmin
 * @author WiBlog
 * @version 2.0.0
 * @link https://github.com/William-Z0314/WiBlog
 */
class Plugin implements PluginInterface
{
    /** 后台一级菜单名称 */
    public const MENU_NAME = '运营中心';

    /** 原生「撰写」菜单索引（Typecho 1.3.0 Widget\Menu 中为 2） */
    public const WRITE_MENU_INDEX = 2;

    /** 原生「设置」菜单索引（Typecho 1.3.0 Widget\Menu 中为 4） */
    public const SETTINGS_MENU_INDEX = 4;

    /** 挂载到原生「撰写」菜单的新版写作台面板（仅管理员可访问） */
    public const WRITE_PANEL = ['WiAdmin/panels/write-post.php', '新版写作台', 'WiBlog 主题风格文章写作台'];

    /** 挂载到原生「设置」菜单的面板 */
    public const MENU_PANEL = ['WiAdmin/panels/menus.php', '菜单管理', '顶部导航与页脚菜单编排'];

    /** 运营中心面板文件列表（相对 usr/plugins） */
    public const PANELS = [
        ['WiAdmin/panels/dashboard.php', '运营总览', '站点数据与待办'],
        ['WiAdmin/panels/theme-settings.php', '主题设置', '全站外观、布局、筛选与优化配置'],
        ['WiAdmin/panels/customizer.php', '可视化自定义', '多端实时预览与首页/侧栏可视化编排'],
        ['WiAdmin/panels/homepage.php', '主页组件', '主页可视化组件编排与设计'],
        ['WiAdmin/panels/popups.php', '弹窗管理', '全站弹窗与公告'],
        ['WiAdmin/panels/coupons.php', '优惠码', '结构化优惠码与返利统计'],
        ['WiAdmin/panels/links.php', '友链管理', '友链审核与死链巡检'],
        ['WiAdmin/panels/shortlinks.php', '返利短链', '外链短址与点击统计'],
        ['WiAdmin/panels/series.php', '系列专栏', '专题专栏与文章编排'],
        ['WiAdmin/panels/reading-stats.php', '阅读统计', '文章阅读流水与阅读量管理'],
        ['WiAdmin/panels/mail-center.php', '邮件群发', '单发、群发与按用户组发信'],
        ['WiAdmin/panels/lottery.php', '互动抽奖', '文章评论与点赞互动抽奖'],
        ['WiAdmin/panels/users.php', '用户管理', '账号、角色与封禁'],
        ['WiAdmin/panels/categories.php', '分类增强', '封面、图标与 SEO'],
        ['WiAdmin/panels/integrations.php', '集成扩展', '反垃圾、通知、SEO、AI 与探针'],
        ['WiAdmin/panels/logs.php', '日志与安全', '操作日志与登录记录'],
        ['WiAdmin/panels/settings.php', '站点设置', '站点与安全参数'],
        ['WiAdmin/panels/maintenance.php', '维护工具', '备份与配置迁移'],
    ];

    public static function activate()
    {
        Db::install();

        // 挂载新版写作台至原生「撰写」菜单下（严格限制 administrator 权限）
        Helper::addPanel(
            self::WRITE_MENU_INDEX,
            self::WRITE_PANEL[0],
            self::WRITE_PANEL[1],
            self::WRITE_PANEL[2],
            'administrator'
        );

        // WordPress 风格：将「菜单管理」挂载至 Typecho 原生「设置」菜单下
        Helper::addPanel(
            self::SETTINGS_MENU_INDEX,
            self::MENU_PANEL[0],
            self::MENU_PANEL[1],
            self::MENU_PANEL[2],
            'administrator'
        );

        $index = Helper::addMenu(self::MENU_NAME);
        foreach (self::PANELS as $panel) {
            Helper::addPanel($index, $panel[0], $panel[1], $panel[2], 'administrator');
        }

        Helper::addAction('wiadmin', 'TypechoPlugin\WiAdmin\Action');
        // 用带登录安全校验的子类替换核心登录动作
        Helper::addAction('login', 'TypechoPlugin\WiAdmin\LoginAction');

        // 注册公开路由（置于 index 之后，避免被自定义文章/页面固定链接吞掉）
        Helper::addRoute('wi_sitemap', '/sitemap.xml', '\TypechoPlugin\WiAdmin\RouteAction', 'sitemap', 'index');
        Helper::addRoute('wi_go', '/go/[slug]', '\TypechoPlugin\WiAdmin\RouteAction', 'go', 'index');
        Helper::addRoute('wi_go_link', '/go-link', '\TypechoPlugin\WiAdmin\RouteAction', 'goLink', 'index');

        // 注册插件钩子（必须在 activate() 内注册，避免文件被二次 require 时重复写入 handles）
        TypechoPlugin::factory('admin/common.php')->begin = [self::class, 'onAdminBegin'];
        TypechoPlugin::factory('admin/header.php')->header = [self::class, 'adminHeader'];
        TypechoPlugin::factory('admin/write-post.php')->bottom = [self::class, 'editorBottom'];
        TypechoPlugin::factory('admin/write-page.php')->bottom = [self::class, 'editorBottom'];
        TypechoPlugin::factory('Widget\Login')->loginSuccess = [self::class, 'onLoginSuccess'];
        TypechoPlugin::factory('Widget\Login')->loginFailure = [self::class, 'onLoginFailure'];
        TypechoPlugin::factory('TypechoPlugin\WiAdmin\LoginAction')->loginSuccess = [self::class, 'onLoginSuccess'];
        TypechoPlugin::factory('TypechoPlugin\WiAdmin\LoginAction')->loginFailure = [self::class, 'onLoginFailure'];
        TypechoPlugin::factory('Widget_Feedback')->comment = [self::class, 'onCommentFilter'];
        TypechoPlugin::factory('Widget_Feedback')->finishComment = [self::class, 'onCommentFinish'];
        TypechoPlugin::factory('Widget_Comments_Edit')->finishEdit = [self::class, 'onCommentChange'];
        TypechoPlugin::factory('Widget_Comments_Edit')->mark = [self::class, 'onCommentChange'];
        TypechoPlugin::factory('Widget_Comments_Edit')->finishDelete = [self::class, 'onCommentChange'];
        TypechoPlugin::factory('Widget_Comments_Edit')->finishComment = [self::class, 'onCommentChange'];
        TypechoPlugin::factory('Widget_Contents_Post_Edit')->finishPublish = [self::class, 'onPostPublish'];
        TypechoPlugin::factory('Widget_Contents_Post_Edit')->finishDelete = [self::class, 'onPostDelete'];
        TypechoPlugin::factory('Widget_Contents_Post_Edit')->finishMark = [self::class, 'onContentChange'];
        TypechoPlugin::factory('Widget_Contents_Page_Edit')->finishPublish = [self::class, 'onContentChange'];
        TypechoPlugin::factory('Widget_Contents_Page_Edit')->finishDelete = [self::class, 'onContentChange'];
        TypechoPlugin::factory('Widget_Contents_Page_Edit')->finishMark = [self::class, 'onContentChange'];
        TypechoPlugin::factory('Widget_Abstract_Contents')->contentEx = [self::class, 'onContentEx'];
        TypechoPlugin::factory('Widget_Abstract_Contents')->excerptEx = [self::class, 'onExcerptEx'];

        Db::log('plugin.activate', 'WiAdmin', '启用 WiAdmin 插件 v' . Db::VERSION, 0, 'system');
    }

    public static function deactivate()
    {
        Helper::removePanel(self::WRITE_MENU_INDEX, self::WRITE_PANEL[0]);
        Helper::removePanel(self::SETTINGS_MENU_INDEX, self::MENU_PANEL[0]);

        $index = Helper::removeMenu(self::MENU_NAME);
        foreach (self::PANELS as $panel) {
            Helper::removePanel($index, $panel[0]);
        }
        // 兼容从 v1.0.0 升级卸载时清理旧菜单位置
        Helper::removePanel($index, self::MENU_PANEL[0]);

        Helper::removeAction('wiadmin');
        Helper::removeAction('login');
        Helper::removeRoute('wi_sitemap');
        Helper::removeRoute('wi_go');
        Helper::removeRoute('wi_go_link');
    }

    public static function config(Form $form)
    {
        $form->addInput(new Fake('wiadmin', 'WiAdmin 的详细设置请进入后台「' . self::MENU_NAME . '」及「设置 → 菜单管理」中管理。'));
    }

    public static function personalConfig(Form $form)
    {
    }

    /**
     * 幂等同步运营中心面板注册表（用于在线升级新增面板后，无需停用再启用插件）
     */
    public static function syncPanels(): bool
    {
        try {
            $options = Options::alloc();
            $panelTable = $options->panelTable;
            if (!is_array($panelTable)) {
                $panelTable = [];
            }
            $panelTable['parent'] = isset($panelTable['parent']) && is_array($panelTable['parent']) ? $panelTable['parent'] : [];
            $panelTable['child'] = isset($panelTable['child']) && is_array($panelTable['child']) ? $panelTable['child'] : [];
            $panelTable['file'] = isset($panelTable['file']) && is_array($panelTable['file']) ? $panelTable['file'] : [];

            $parentKey = array_search(self::MENU_NAME, $panelTable['parent'], true);
            if ($parentKey === false) {
                $index = Helper::addMenu(self::MENU_NAME);
                $panelTable = Options::alloc()->panelTable;
            } else {
                $index = (int) $parentKey + 10;
            }

            $existingChild = isset($panelTable['child'][$index]) && is_array($panelTable['child'][$index])
                ? $panelTable['child'][$index]
                : [];

            $expectedFiles = [];
            $newChild = [];
            foreach (self::PANELS as $panel) {
                $encoded = urlencode(trim($panel[0], '/'));
                $expectedFiles[$encoded] = true;
                $newChild[] = [$panel[1], $panel[2], 'extending.php?panel=' . $encoded, 'administrator', false, ''];
            }
            // 保留可能存在的其他非 WiAdmin 自定义项
            foreach ($existingChild as $item) {
                if (!is_array($item) || !isset($item[2])) {
                    continue;
                }
                $isManaged = false;
                foreach (array_keys($expectedFiles) as $enc) {
                    if ($item[2] === 'extending.php?panel=' . $enc) {
                        $isManaged = true;
                        break;
                    }
                }
                if (!$isManaged) {
                    $newChild[] = $item;
                }
            }

            $files = $panelTable['file'];
            foreach (array_keys($expectedFiles) as $enc) {
                if (!in_array($enc, $files, true)) {
                    $files[] = $enc;
                }
            }
            $panelTable['child'][$index] = array_values($newChild);
            $panelTable['file'] = array_values(array_unique($files));

            Helper::setOption('panelTable', $panelTable);

            // 同步确保 /go-link 公开路由已注册（在线升级无需停用再启用）
            $routingTable = $options->routingTable;
            if (!is_array($routingTable) || !isset($routingTable['wi_go_link'])) {
                Helper::addRoute('wi_go_link', '/go-link', '\TypechoPlugin\WiAdmin\RouteAction', 'goLink', 'index');
            }
            return true;
        } catch (\Throwable $e) {
            error_log('[WiAdmin] syncPanels failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * 后台入口钩子：管理员访问 /admin/write-post.php 时默认导向新版写作台
     * 传入 ?classic=1 可显式访问原始经典备份页；非管理员/未登录不拦截
     */
    public static function onAdminBegin(): void
    {
        try {
            // 若升级后新增面板尚未注册到 panelTable，首次访问后台时幂等自动同步
            $panelTable = Options::alloc()->panelTable;
            $registeredFiles = is_array($panelTable) && isset($panelTable['file']) && is_array($panelTable['file'])
                ? $panelTable['file']
                : [];
            $needSync = !in_array(urlencode('WiAdmin/panels/homepage.php'), $registeredFiles, true)
                || !in_array(urlencode('WiAdmin/panels/theme-settings.php'), $registeredFiles, true)
                || !in_array(urlencode('WiAdmin/panels/customizer.php'), $registeredFiles, true)
                || !in_array(urlencode('WiAdmin/panels/reading-stats.php'), $registeredFiles, true)
                || !in_array(urlencode('WiAdmin/panels/mail-center.php'), $registeredFiles, true)
                || !in_array(urlencode('WiAdmin/panels/lottery.php'), $registeredFiles, true);
            if ($needSync) {
                self::syncPanels();
            }

            $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));

            // 后台登录地址安全口令保护（仅保护未登录请求访问 /admin/login.php，不锁死已登录管理员或前台 Modal）
            if ($script === 'login.php') {
                $user = \Widget\User::alloc();
                if (!$user->hasLogin()) {
                    $opts = Db::themeOptions();
                    $secret = trim((string) ($opts['admin_login_secret'] ?? ''));
                    if ($secret !== '') {
                        $request = \Typecho\Request::getInstance();
                        $param = trim((string) $request->get('security', ''));
                        $cookieName = 'wi_login_gate';
                        $expectedCookie = hash_hmac('sha256', 'login_gate|' . $secret, Db::securityKey());
                        $cookieVal = isset($_COOKIE[$cookieName]) ? (string) $_COOKIE[$cookieName] : '';
                        if ($param !== '' && hash_equals($secret, $param)) {
                            if (!headers_sent()) {
                                $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
                                setcookie($cookieName, $expectedCookie, [
                                    'expires'  => time() + 1800,
                                    'path'     => '/',
                                    'secure'   => $secure,
                                    'httponly' => true,
                                    'samesite' => 'Lax',
                                ]);
                            }
                        } elseif ($cookieVal === '' || !hash_equals($expectedCookie, $cookieVal)) {
                            http_response_code(404);
                            header('Content-Type: text/html; charset=UTF-8');
                            echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><title>404 Not Found</title></head><body style="font-family:sans-serif;text-align:center;padding:80px 20px;color:#475569;"><h1>404</h1><p>页面不存在或需要访问口令。</p></body></html>';
                            exit;
                        }
                    }
                }
                return;
            }

            if ($script !== 'write-post.php') {
                return;
            }
            $request = \Typecho\Request::getInstance();
            if ((string) $request->get('classic', '') === '1') {
                return;
            }
            $user = \Widget\User::alloc();
            if (!$user->hasLogin() || !$user->pass('administrator', true)) {
                return;
            }
            $cid = (int) $request->get('cid', 0);
            $target = Helper::url(self::WRITE_PANEL[0]) . ($cid > 0 ? '&cid=' . $cid : '');
            Options::alloc()->response->redirect($target);
        } catch (\Throwable $e) {
            // 异常时静默回退经典页
        }
    }

    /**
     * 规范化并校验后台自定义的站点 ICON URL
     */
    private static function sanitizeSiteIcon(string $url): string
    {
        $raw = trim($url);
        if ($raw === '' || preg_match('/[\x00-\x1F\x7F\s\'"<>()\\\\]/', $raw)) {
            return '';
        }
        if (preg_match('/^(?:javascript|vbscript|data):/i', $raw)) {
            return '';
        }
        if (strpos($raw, '/') === 0) {
            return strpos($raw, '//') === 0 ? '' : $raw;
        }
        if (!preg_match('#^https?://#i', $raw)) {
            return '';
        }
        $safe = (string) Common::safeUrl($raw);
        return ($safe !== '' && filter_var($safe, FILTER_VALIDATE_URL)) ? $safe : '';
    }

    /**
     * 根据图标路径推导准确 MIME 类型
     */
    private static function iconMime(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        if ($ext === 'webp') {
            return 'image/webp';
        }
        if ($ext === 'svg') {
            return 'image/svg+xml';
        }
        if ($ext === 'ico') {
            return 'image/x-icon';
        }
        if ($ext === 'jpg' || $ext === 'jpeg') {
            return 'image/jpeg';
        }
        if ($ext === 'gif') {
            return 'image/gif';
        }
        return 'image/png';
    }

    /**
     * 后台 head 注入：全后台统一 WiBlog 现代 UI 皮肤、明暗模式防闪烁与品牌统一
     */
    public static function adminHeader($header)
    {
        try {
            $options = Options::alloc();
            $base = $options->pluginUrl;
            $siteUrl = (string) $options->siteUrl;
            $adminUrl = (string) $options->adminUrl;
            $themeImgDir = dirname(__DIR__, 2) . '/themes/wi-blog/assets/img';
            $logoVer = is_file($themeImgDir . '/logo.webp') ? (string) @filemtime($themeImgDir . '/logo.webp') : Db::VERSION;
            $favPngVer = is_file($themeImgDir . '/favicon.png') ? (string) @filemtime($themeImgDir . '/favicon.png') : Db::VERSION;
            $defaultLogoUrl = Common::url('usr/themes/wi-blog/assets/img/logo.webp?v=' . $logoVer, $siteUrl);
            $defaultFaviconUrl = Common::url('usr/themes/wi-blog/assets/img/favicon.png?v=' . $favPngVer, $siteUrl);
            $customSiteIcon = self::sanitizeSiteIcon((string) ($options->siteIcon ?? ''));
            $logoUrl = $customSiteIcon !== '' ? $customSiteIcon : $defaultLogoUrl;
            $faviconPngUrl = $customSiteIcon !== '' ? $customSiteIcon : $defaultFaviconUrl;
            $faviconMime = $customSiteIcon !== '' ? self::iconMime($customSiteIcon) : 'image/png';
            $isAdmin = false;
            try {
                $u = \Widget\User::alloc();
                $isAdmin = $u->hasLogin() && $u->pass('administrator', true);
            } catch (\Throwable $ignore) {
            }

            $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));

            $themeCfg = [
                'siteTitle' => (string) $options->title,
                'siteUrl'   => $siteUrl,
                'adminUrl'  => $adminUrl,
                'logoUrl'   => $logoUrl,
                'isAdmin'   => $isAdmin,
            ];

            if ($script === 'options-general.php' && $isAdmin) {
                $security = Security::alloc();
                $themeCfg['siteIconUploadUrl'] = $security->getIndex('/action/wiadmin?do=site-icon-upload');
                $themeCfg['defaultLogoUrl'] = $defaultLogoUrl;
            }

            if ($script === 'login.php') {
                $tOpts = Db::themeOptions();
                $themeCfg['loginBg'] = [
                    'type'        => (string) ($tOpts['login_bg_type'] ?? 'img'),
                    'img'         => (string) ($tOpts['login_bg_img'] ?? ''),
                    'color'       => (string) ($tOpts['login_bg_color'] ?? '#0f172a'),
                    'accentColor' => (string) ($tOpts['login_accent_color'] ?? '#3b82f6'),
                ];
            }

            $cssFile = __DIR__ . '/assets/admin-theme.css';
            $jsFile = __DIR__ . '/assets/admin-theme.js';
            $cssVer = is_file($cssFile) ? (string) @filemtime($cssFile) : Db::VERSION;
            $jsVer = is_file($jsFile) ? (string) @filemtime($jsFile) : Db::VERSION;

            $header .= "\n<meta name=\"color-scheme\" content=\"light dark\">";
            $header .= "\n<link rel=\"icon\" type=\"" . htmlspecialchars($faviconMime, ENT_QUOTES, 'UTF-8') . "\" href=\"" . htmlspecialchars($faviconPngUrl, ENT_QUOTES, 'UTF-8') . "\">";
            $header .= "\n<script>(function(){try{var s=localStorage.getItem('wi-theme'),m=document.querySelector('meta[name=\"color-scheme\"]');if(s==='dark'||s==='light'){document.documentElement.setAttribute('data-theme',s);if(m)m.content=s;}else if(window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches){document.documentElement.setAttribute('data-theme','dark');}if(document.title&&/typecho/i.test(document.title)){document.title=document.title.replace(/\\s*[-–·|]\\s*Powered by Typecho/gi,' - WiBlog').replace(/Typecho/gi,'WiBlog');}}catch(e){}})();</script>";
            $header .= "\n<script>window.WiAdminThemeConfig=" . json_encode($themeCfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . ";</script>";
            $header .= "\n<link rel=\"stylesheet\" href=\"" . htmlspecialchars(Common::url('WiAdmin/assets/admin-theme.css?v=' . $cssVer, $base), ENT_QUOTES, 'UTF-8') . "\">";
            $header .= "\n<script defer src=\"" . htmlspecialchars(Common::url('WiAdmin/assets/admin-theme.js?v=' . $jsVer, $base), ENT_QUOTES, 'UTF-8') . "\"></script>";

            if ($script === 'options-theme.php') {
                $tabCssFile = __DIR__ . '/assets/theme-tabs.css';
                $tabJsFile = __DIR__ . '/assets/theme-tabs.js';
                $tabCssVer = is_file($tabCssFile) ? (string) @filemtime($tabCssFile) : Db::VERSION;
                $tabJsVer = is_file($tabJsFile) ? (string) @filemtime($tabJsFile) : Db::VERSION;
                $css = Common::url('WiAdmin/assets/theme-tabs.css?v=' . $tabCssVer, $base);
                $js = Common::url('WiAdmin/assets/theme-tabs.js?v=' . $tabJsVer, $base);
                $header .= "\n<link rel=\"stylesheet\" href=\"" . htmlspecialchars($css, ENT_QUOTES, 'UTF-8') . "\">";
                $header .= "\n<script defer src=\"" . htmlspecialchars($js, ENT_QUOTES, 'UTF-8') . "\"></script>";
            }
        } catch (\Throwable $e) {
            // 忽略后台注入异常
        }
        return $header;
    }

    /**
     * 后台写作页底部注入：粘贴上传 WebP + 短代码工具栏 + AI 速览生成（#3 / #4 / #17）
     */
    public static function editorBottom($post = null): void
    {
        try {
            $base = Options::alloc()->pluginUrl;
            $security = Security::alloc();
            $cid = (is_object($post) && isset($post->cid)) ? (int) $post->cid : 0;
            $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
            $studioUrl = '';
            if ($script === 'write-post.php') {
                try {
                    $u = \Widget\User::alloc();
                    if ($u->hasLogin() && $u->pass('administrator', true)) {
                        $studioUrl = Helper::url(self::WRITE_PANEL[0]) . ($cid > 0 ? '&cid=' . $cid : '');
                    }
                } catch (\Throwable $ignore) {
                }
            }
            $config = [
                'uploadUrl'   => $security->getIndex('/action/wiadmin?do=media-paste-upload'),
                'aiUrl'       => $security->getIndex('/action/wiadmin?do=ai-generate'),
                'cid'         => $cid,
                'aiEnabled'   => (string) Db::setting('ai_enabled', '0') === '1',
                'webpEnabled' => (string) Db::setting('upload_webp_enabled', '1') === '1',
                'studioUrl'   => $studioUrl,
            ];
            echo '<script>window.WiEditorConfig=' . json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';</script>' . "\n";

            $cssFile = __DIR__ . '/assets/editor-enhance.css';
            if (is_file($cssFile)) {
                $cssVer = (string) @filemtime($cssFile);
                $cssUrl = Common::url('WiAdmin/assets/editor-enhance.css?v=' . $cssVer, $base);
                echo '<link rel="stylesheet" href="' . htmlspecialchars($cssUrl, ENT_QUOTES, 'UTF-8') . '">' . "\n";
            }

            $jsFile = __DIR__ . '/assets/editor-enhance.js';
            if (is_file($jsFile)) {
                $jsVer = (string) @filemtime($jsFile);
                $jsUrl = Common::url('WiAdmin/assets/editor-enhance.js?v=' . $jsVer, $base);
                echo '<script defer src="' . htmlspecialchars($jsUrl, ENT_QUOTES, 'UTF-8') . '"></script>' . "\n";
            }
        } catch (\Throwable $e) {
            error_log('[WiAdmin] editorBottom: ' . $e->getMessage());
        }
    }

    /**
     * 评论反垃圾过滤（#6）：Turnstile + 蜜罐 + 限频 + 敏感词
     */
    public static function onCommentFilter($comment, $post = null)
    {
        $serviceFile = __DIR__ . '/services/AntiSpamService.php';
        if (!is_file($serviceFile)) {
            return $comment;
        }
        try {
            require_once $serviceFile;
            $class = '\\TypechoPlugin\\WiAdmin\\Services\\AntiSpamService';
            if (class_exists($class) && method_exists($class, 'filterComment')) {
                return $class::filterComment($comment, $post);
            }
        } catch (\Typecho\Exception $e) {
            // 合法拦截异常直接抛出给 Widget\Feedback 处理
            throw $e;
        } catch (\Throwable $e) {
            error_log('[WiAdmin] onCommentFilter: ' . $e->getMessage());
        }
        return $comment;
    }

    /**
     * 评论完成后回调（#7）：邮件 / Webhook 双向通知 + 全站缓存失效
     */
    public static function onCommentFinish($feedback): void
    {
        try {
            Db::purgePageCache('comment.finish');
        } catch (\Throwable $e) {
        }

        // 互动抽奖：评论自动入池（仅对已通过评论）
        try {
            $lotteryFile = __DIR__ . '/services/LotteryService.php';
            if (is_file($lotteryFile) && is_object($feedback)) {
                $status = (string) ($feedback->status ?? '');
                $cid = (int) ($feedback->cid ?? 0);
                if ($cid > 0 && ($status === 'approved' || $status === '')) {
                    require_once $lotteryFile;
                    \TypechoPlugin\WiAdmin\Services\LotteryService::onCommentPosted(
                        $cid,
                        (int) ($feedback->authorId ?? 0),
                        (string) ($feedback->author ?? '访客'),
                        (string) ($feedback->ip ?? '')
                    );
                }
            }
        } catch (\Throwable $e) {
            error_log('[WiAdmin] onCommentFinish Lottery: ' . $e->getMessage());
        }

        $serviceFile = __DIR__ . '/services/NotifyService.php';
        if (!is_file($serviceFile)) {
            return;
        }
        try {
            require_once $serviceFile;
            $class = '\\TypechoPlugin\\WiAdmin\\Services\\NotifyService';
            if (class_exists($class) && method_exists($class, 'onComment')) {
                $class::onComment($feedback);
            }
        } catch (\Throwable $e) {
            error_log('[WiAdmin] onCommentFinish: ' . $e->getMessage());
        }
    }

    /**
     * 后台评论编辑 / 审核状态变更 / 删除 / 回复后回调：全站缓存失效
     */
    public static function onCommentChange(...$args): void
    {
        try {
            Db::purgePageCache('comment.change');
        } catch (\Throwable $e) {
        }
    }

    /**
     * 文章/独立页面变更（删除 / 状态变更 / 页面发布）回调：全站缓存失效
     */
    public static function onContentChange(...$args): void
    {
        try {
            Db::purgePageCache('content.change');
        } catch (\Throwable $e) {
        }
    }

    /**
     * 文章删除回调：全站缓存失效 + 可选同步删除关联附件（van_enhance.delete_post_media）
     */
    public static function onPostDelete($cid, $edit = null): void
    {
        try {
            $postCid = is_numeric($cid) ? (int) $cid : (is_object($edit) && isset($edit->cid) ? (int) $edit->cid : 0);
            $tOpts = Db::themeOptions();
            $ve = isset($tOpts['van_enhance']) && is_array($tOpts['van_enhance']) ? $tOpts['van_enhance'] : [];
            if ($postCid > 0 && !empty($ve['delete_post_media'])) {
                $db = Db::db();
                $attachments = $db->fetchAll(
                    $db->select('cid', 'text')->from('table.contents')
                        ->where('type = ?', 'attachment')
                        ->where('parent = ?', $postCid)
                ) ?: [];
                $uploadsRoot = realpath(__TYPECHO_ROOT_DIR__ . '/usr/uploads');
                foreach ($attachments as $att) {
                    $meta = @unserialize((string) ($att['text'] ?? ''));
                    if (is_array($meta) && !empty($meta['path']) && $uploadsRoot !== false) {
                        $full = realpath(__TYPECHO_ROOT_DIR__ . '/' . ltrim((string) $meta['path'], '/'));
                        if ($full !== false && strpos($full, $uploadsRoot . DIRECTORY_SEPARATOR) === 0 && is_file($full)) {
                            @unlink($full);
                        }
                    }
                    $db->query($db->delete('table.contents')->where('cid = ?', (int) $att['cid']));
                }
            }
        } catch (\Throwable $e) {
            error_log('[WiAdmin] onPostDelete: ' . $e->getMessage());
        }
        self::onContentChange($cid, $edit);
    }

    /**
     * 文章发布完成回调（#12 / #17 / Van 自动匹配已有标签）：SEO 推送 + AI 摘要 + 全站缓存失效
     */
    public static function onPostPublish($contents, $edit): void
    {
        try {
            $tOpts = Db::themeOptions();
            $ve = isset($tOpts['van_enhance']) && is_array($tOpts['van_enhance']) ? $tOpts['van_enhance'] : [];
            $cid = is_object($edit) && isset($edit->cid) ? (int) $edit->cid : 0;
            $text = is_array($contents) ? (string) ($contents['text'] ?? '') : '';
            if ($cid > 0 && $text !== '' && !empty($ve['auto_tag_on_publish'])) {
                self::autoAttachExistingTags($cid, $text);
            }
        } catch (\Throwable $e) {
            error_log('[WiAdmin] onPostPublish autoTag: ' . $e->getMessage());
        }

        try {
            Db::purgePageCache('post.publish');
        } catch (\Throwable $e) {
        }

        $seoFile = __DIR__ . '/services/SeoPushService.php';
        if (is_file($seoFile)) {
            try {
                require_once $seoFile;
                $class = '\\TypechoPlugin\\WiAdmin\\Services\\SeoPushService';
                if (class_exists($class) && method_exists($class, 'onPublish')) {
                    $class::onPublish($contents, $edit);
                }
            } catch (\Throwable $e) {
                error_log('[WiAdmin] onPostPublish SeoPush: ' . $e->getMessage());
            }
        }

        $aiFile = __DIR__ . '/services/AiSummaryService.php';
        if (is_file($aiFile)) {
            try {
                require_once $aiFile;
                $class = '\\TypechoPlugin\\WiAdmin\\Services\\AiSummaryService';
                if (class_exists($class) && method_exists($class, 'onPublish')) {
                    $class::onPublish($contents, $edit);
                }
            } catch (\Throwable $e) {
                error_log('[WiAdmin] onPostPublish AiSummary: ' . $e->getMessage());
            }
        }
    }

    /**
     * 扫描正文自动关联站点已有标签（上限追加 6 个，避免刷屏）
     */
    private static function autoAttachExistingTags(int $cid, string $text): void
    {
        $db = Db::db();
        $plain = strip_tags($text);
        if ($plain === '') {
            return;
        }
        $existingRels = $db->fetchAll(
            $db->select('mid')->from('table.relationships')->where('cid = ?', $cid)
        ) ?: [];
        $hasMid = [];
        foreach ($existingRels as $r) {
            $hasMid[(int) $r['mid']] = true;
        }
        $tags = $db->fetchAll(
            $db->select('mid', 'name', 'count')->from('table.metas')
                ->where('type = ?', 'tag')
                ->order('count', \Typecho\Db::SORT_DESC)
                ->limit(200)
        ) ?: [];
        $added = 0;
        foreach ($tags as $tag) {
            $mid = (int) $tag['mid'];
            $name = trim((string) ($tag['name'] ?? ''));
            if ($name === '' || mb_strlen($name, 'UTF-8') < 2 || isset($hasMid[$mid])) {
                continue;
            }
            if (mb_stripos($plain, $name, 0, 'UTF-8') !== false) {
                try {
                    $db->query($db->insert('table.relationships')->rows(['cid' => $cid, 'mid' => $mid]));
                    $db->query($db->update('table.metas')->expression('count', 'count + 1')->where('mid = ?', $mid));
                    $hasMid[$mid] = true;
                    $added++;
                } catch (\Throwable $ignore) {
                }
                if ($added >= 6) {
                    break;
                }
            }
        }
    }

    /**
     * RSS / Feed 内容净化（#12）：仅在 feed 模式下剥离隐藏短代码与私有短代码
     */
    public static function onContentEx($content, $widget, $lastResult = null)
    {
        $html = $lastResult !== null ? (string) $lastResult : (string) $content;
        return self::sanitizeFeedOutput($html, $widget);
    }

    public static function onExcerptEx($excerpt, $widget, $lastResult = null)
    {
        $html = $lastResult !== null ? (string) $lastResult : (string) $excerpt;
        return self::sanitizeFeedOutput($html, $widget);
    }

    private static function sanitizeFeedOutput(string $html, $widget): string
    {
        try {
            if (!($widget instanceof Archive) || !$widget->is('feed')) {
                return $html;
            }
            if ((string) Db::setting('rss_sanitize', '1') !== '1') {
                return $html;
            }
            $seoFile = __DIR__ . '/services/SeoPushService.php';
            if (is_file($seoFile)) {
                require_once $seoFile;
                $class = '\\TypechoPlugin\\WiAdmin\\Services\\SeoPushService';
                if (class_exists($class) && method_exists($class, 'sanitizeFeed')) {
                    return (string) $class::sanitizeFeed($html, $widget);
                }
            }
            // 内置降级净化：防止登录可见内容与原始短代码泄露至 RSS
            $html = (string) preg_replace(
                '/\[ri-login-hide\b[^\]]*\][\s\S]*?\[\/ri-login-hide\]/i',
                '<p>（此处包含登录可见内容，请前往原文查看）</p>',
                $html
            );
            $html = (string) preg_replace('/\[\/?(?:wi|ri)-[a-z0-9\-]+(?:\s+[^\]]*)?\]/i', '', $html);
        } catch (\Throwable $e) {
            error_log('[WiAdmin] sanitizeFeedOutput: ' . $e->getMessage());
        }
        return $html;
    }

    /**
     * 登录失败：记录尝试并在达到阈值后锁定 IP / 用户名
     */
    public static function onLoginFailure($user, $name, $password, $remember = false)
    {
        try {
            $request = \Typecho\Request::getInstance();
            Db::recordLoginFailure((string) $name, (string) $request->getIp());
        } catch (\Throwable $e) {
            error_log('[WiAdmin] onLoginFailure: ' . $e->getMessage());
        }
    }

    /**
     * 登录成功：记录成功登录；被封禁的账号立即注销并提示
     */
    public static function onLoginSuccess($user, $name, $password, $remember = false)
    {
        try {
            $uid = (int) $user->uid;
            $request = \Typecho\Request::getInstance();
            $ip = (string) $request->getIp();
            Db::recordLoginSuccess($uid, (string) $name, $ip);

            $meta = Db::isBanned($uid);
            if (!empty($meta['banned'])) {
                $reason = trim((string) $meta['ban_reason']);
                $until = (int) $meta['banned_until'];
                $message = '账号已被封禁';
                if ($until > 0) {
                    $message .= '，解除时间：' . date('Y-m-d H:i', $until);
                }
                if ($reason !== '') {
                    $message .= '，原因：' . $reason;
                }
                $user->logout();
                Notice::alloc()->set($message, 'error');
                Options::alloc()->response->redirect(Options::alloc()->loginUrl);
                return;
            }

            // 登录成功管理员邮件提醒（受 themeOptions.mail_admin_events 控制，异常隔离）
            $notifyFile = __DIR__ . '/services/NotifyService.php';
            if (is_file($notifyFile)) {
                require_once $notifyFile;
                if (class_exists('\\TypechoPlugin\\WiAdmin\\Services\\NotifyService') && method_exists('\\TypechoPlugin\\WiAdmin\\Services\\NotifyService', 'onUserEvent')) {
                    \TypechoPlugin\WiAdmin\Services\NotifyService::onUserEvent('login', [
                        'uid'        => $uid,
                        'name'       => (string) $name,
                        'screenName' => (string) ($user->screenName ?? $name),
                        'mail'       => (string) ($user->mail ?? ''),
                    ], $ip);
                }
            }
        } catch (\Throwable $e) {
            error_log('[WiAdmin] onLoginSuccess: ' . $e->getMessage());
        }
    }
}

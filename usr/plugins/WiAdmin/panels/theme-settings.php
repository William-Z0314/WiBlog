<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

use Typecho\Db as TypechoDb;
use TypechoPlugin\WiAdmin\Db;
use TypechoPlugin\WiAdmin\Services\ThemeOptionsService;

require_once dirname(__DIR__) . '/services/ThemeOptionsService.php';

$opts = Db::themeOptions(true);
$display = Db::displaySettings(true);
$rawSettings = Db::settings(true);

// 读取分类供「自定义分类布局」与「高级筛选」选择
$categories = [];
try {
    $catRows = Db::db()->fetchAll(
        Db::db()->select('mid', 'name', 'slug', 'parent', 'count')
            ->from('table.metas')
            ->where('type = ?', 'category')
            ->order('order', TypechoDb::SORT_ASC)
            ->order('mid', TypechoDb::SORT_ASC)
    ) ?: [];
    foreach ($catRows as $r) {
        $categories[] = [
            'mid'    => (int) $r['mid'],
            'name'   => (string) $r['name'],
            'slug'   => (string) $r['slug'],
            'parent' => (int) $r['parent'],
            'count'  => (int) $r['count'],
        ];
    }
} catch (\Throwable $e) {
}

$validTabs = [
    'basic', 'security', 'seo',
    'layout_color', 'layout_list', 'layout_category', 'layout_post', 'layout_footer',
    'filter', 'search', 'auth', 'ads', 'mail', 'optimize',
    'van_enhance', 'van_protect', 'van_beautify', 'van_pages',
    'backup',
];
$activeTab = strtolower(trim((string) $request->get('tab', 'basic')));
if (!in_array($activeTab, $validTabs, true)) {
    $activeTab = 'basic';
}
$isLayoutTab = strpos($activeTab, 'layout_') === 0;

$backupPreviewJson = '';
if ($activeTab === 'backup') {
    $backupPreviewJson = (string) json_encode(
        ThemeOptionsService::exportBackup(),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
    );
}

$cssFile = dirname(__DIR__) . '/assets/theme-settings.css';
$jsFile = dirname(__DIR__) . '/assets/theme-settings.js';
$cssVer = is_file($cssFile) ? (string) @filemtime($cssFile) : Db::VERSION;
$jsVer = is_file($jsFile) ? (string) @filemtime($jsFile) : Db::VERSION;

$baseUrl = \Utils\Helper::url('WiAdmin/panels/theme-settings.php');
$menusBase = \Utils\Helper::url('WiAdmin/panels/menus.php');
$customizerUrl = \Utils\Helper::url('WiAdmin/panels/customizer.php');
$integrationsUrl = \Utils\Helper::url('WiAdmin/panels/integrations.php');

$tsJsConfig = [
    'activeTab'      => $activeTab,
    'saveUrl'        => $security->getIndex('/action/wiadmin?do=theme-settings-save'),
    'backupUrl'      => $security->getIndex('/action/wiadmin?do=theme-settings-backup'),
    'uploadUrl'      => $security->getIndex('/action/wiadmin?do=media-paste-upload'),
    'notifyTestUrl'  => $security->getIndex('/action/wiadmin?do=notify-test'),
    'categories'     => $categories,
    'randomThumbs'   => $display['random_thumbs'],
    'termItemStyles' => $opts['term_item_styles'],
    'postFaqItems'   => $display['post_faq_items'],
    'footerLinks'    => $opts['footer_links'],
    'customFilters'  => $opts['custom_filter_defs'],
    'filterRules'    => $opts['archive_filter_rules'],
];

$tsSwitch = static function (string $name, bool $checked, string $label = '', string $extraAttr = ''): string {
    return '<label class="wts-switch">'
        . '<input type="checkbox" name="' . wiadmin_h($name) . '" value="1"' . ($checked ? ' checked' : '') . ($extraAttr !== '' ? ' ' . $extraAttr : '') . '>'
        . '<span class="wts-switch-track"></span>'
        . '<span class="wts-switch-text">' . wiadmin_h($label !== '' ? $label : ($checked ? '已启用' : '已关闭')) . '</span>'
        . '</label>';
};

$tsUpload = static function (string $name, string $val, string $placeholder = 'https://... 或 /usr/uploads/...'): string {
    return '<div class="wts-upload" data-wts-upload>'
        . '<input type="text" name="' . wiadmin_h($name) . '" class="text wts-upload-input" value="' . wiadmin_h($val) . '" placeholder="' . wiadmin_h($placeholder) . '">'
        . '<input type="file" accept="image/*" class="wts-upload-file" hidden>'
        . '<button type="button" class="wi-btn wi-btn-s wts-upload-btn">上传</button>'
        . '<button type="button" class="wi-btn wi-btn-s wts-upload-clear">清空</button>'
        . '<div class="wts-upload-preview"' . ($val !== '' ? '' : ' hidden') . '>'
        . '<img src="' . wiadmin_h($val) . '" alt="">'
        . '</div></div>';
};

$tsColor = static function (string $name, string $val, string $fallback = '#2163e8'): string {
    $pickerVal = preg_match('/^#[0-9a-fA-F]{6}$/', $val) ? $val : $fallback;
    return '<div class="wts-color" data-wts-color>'
        . '<input type="color" class="wts-color-picker" value="' . wiadmin_h($pickerVal) . '">'
        . '<input type="text" name="' . wiadmin_h($name) . '" class="text wts-color-text" value="' . wiadmin_h($val) . '" placeholder="留空使用主题默认">'
        . '<button type="button" class="wi-btn wi-btn-s wts-color-clear">重置</button>'
        . '</div>';
};

$smtpPassConfigured = trim((string) ($rawSettings['smtp_pass'] ?? '')) !== '';

include __DIR__ . '/_top.php';
?>
<link rel="stylesheet" href="<?php $options->pluginUrl('WiAdmin/assets/theme-settings.css?v=' . $cssVer); ?>">

<div class="wts-shell" id="wiThemeSettingsApp">
    <header class="wts-header">
        <div class="wts-header-left">
            <h3 class="wts-title">WiBlog 主题设置中心</h3>
            <span class="wts-badge">v<?php echo wiadmin_h(Db::VERSION); ?> · 纯博客增强模式</span>
        </div>
        <div class="wts-header-actions">
            <a class="wi-btn wi-btn-s" href="<?php echo wiadmin_h($customizerUrl); ?>">可视化自定义器 ↗</a>
            <a class="wi-btn wi-btn-s" href="<?php echo wiadmin_h($options->siteUrl); ?>" target="_blank" rel="noopener">查看前台</a>
            <?php if ($activeTab !== 'backup'): ?>
                <button type="button" id="wtsTopSaveBtn" class="wi-btn wi-btn-primary wi-btn-s">保存当前设置</button>
            <?php endif; ?>
        </div>
    </header>

    <div class="wts-body">
        <aside class="wts-sidebar" aria-label="主题设置分组导航">
            <nav class="wts-nav">
                <a class="wts-nav-item<?php echo $activeTab === 'basic' ? ' is-active' : ''; ?>" href="<?php echo wiadmin_h($baseUrl . '&tab=basic'); ?>">基本设置</a>
                <a class="wts-nav-item<?php echo $activeTab === 'security' ? ' is-active' : ''; ?>" href="<?php echo wiadmin_h($baseUrl . '&tab=security'); ?>">安全设置</a>
                <a class="wts-nav-item<?php echo $activeTab === 'seo' ? ' is-active' : ''; ?>" href="<?php echo wiadmin_h($baseUrl . '&tab=seo'); ?>">SEO 设置</a>

                <div class="wts-nav-group<?php echo $isLayoutTab ? ' is-open' : ''; ?>" data-wts-nav-group>
                    <button type="button" class="wts-nav-item wts-nav-parent<?php echo $isLayoutTab ? ' is-active' : ''; ?>" data-wts-nav-toggle aria-expanded="<?php echo $isLayoutTab ? 'true' : 'false'; ?>">
                        <span>布局设置</span>
                        <span class="wts-caret">▾</span>
                    </button>
                    <div class="wts-nav-sub">
                        <a class="wts-nav-sub-item<?php echo $activeTab === 'layout_color' ? ' is-active' : ''; ?>" href="<?php echo wiadmin_h($baseUrl . '&tab=layout_color'); ?>">全局颜色风格</a>
                        <a class="wts-nav-sub-item<?php echo $activeTab === 'layout_list' ? ' is-active' : ''; ?>" href="<?php echo wiadmin_h($baseUrl . '&tab=layout_list'); ?>">默认文章列表</a>
                        <a class="wts-nav-sub-item<?php echo $activeTab === 'layout_category' ? ' is-active' : ''; ?>" href="<?php echo wiadmin_h($baseUrl . '&tab=layout_category'); ?>">自定义分类布局</a>
                        <a class="wts-nav-sub-item<?php echo $activeTab === 'layout_post' ? ' is-active' : ''; ?>" href="<?php echo wiadmin_h($baseUrl . '&tab=layout_post'); ?>">文章内容页</a>
                        <a class="wts-nav-sub-item<?php echo $activeTab === 'layout_footer' ? ' is-active' : ''; ?>" href="<?php echo wiadmin_h($baseUrl . '&tab=layout_footer'); ?>">网站底部设置</a>
                    </div>
                </div>

                <a class="wts-nav-item<?php echo $activeTab === 'filter' ? ' is-active' : ''; ?>" href="<?php echo wiadmin_h($baseUrl . '&tab=filter'); ?>">高级筛选</a>
                <a class="wts-nav-item<?php echo $activeTab === 'search' ? ' is-active' : ''; ?>" href="<?php echo wiadmin_h($baseUrl . '&tab=search'); ?>">高级搜索</a>
                <a class="wts-nav-item<?php echo $activeTab === 'auth' ? ' is-active' : ''; ?>" href="<?php echo wiadmin_h($baseUrl . '&tab=auth'); ?>">登录注册</a>
                <a class="wts-nav-item<?php echo $activeTab === 'ads' ? ' is-active' : ''; ?>" href="<?php echo wiadmin_h($baseUrl . '&tab=ads'); ?>">广告设置</a>
                <a class="wts-nav-item<?php echo $activeTab === 'mail' ? ' is-active' : ''; ?>" href="<?php echo wiadmin_h($baseUrl . '&tab=mail'); ?>">邮件设置</a>
                <a class="wts-nav-item<?php echo $activeTab === 'optimize' ? ' is-active' : ''; ?>" href="<?php echo wiadmin_h($baseUrl . '&tab=optimize'); ?>">网站优化</a>
                <div class="wts-nav-divider">Van 扩展套件</div>
                <a class="wts-nav-item<?php echo $activeTab === 'van_enhance' ? ' is-active' : ''; ?>" href="<?php echo wiadmin_h($baseUrl . '&tab=van_enhance'); ?>">Van 扩展增强</a>
                <a class="wts-nav-item<?php echo $activeTab === 'van_protect' ? ' is-active' : ''; ?>" href="<?php echo wiadmin_h($baseUrl . '&tab=van_protect'); ?>">网站防复制</a>
                <a class="wts-nav-item<?php echo $activeTab === 'van_beautify' ? ' is-active' : ''; ?>" href="<?php echo wiadmin_h($baseUrl . '&tab=van_beautify'); ?>">特效美化</a>
                <a class="wts-nav-item<?php echo $activeTab === 'van_pages' ? ' is-active' : ''; ?>" href="<?php echo wiadmin_h($baseUrl . '&tab=van_pages'); ?>">扩展页面设置</a>
                <div class="wts-nav-divider">维护</div>
                <a class="wts-nav-item<?php echo $activeTab === 'backup' ? ' is-active' : ''; ?>" href="<?php echo wiadmin_h($baseUrl . '&tab=backup'); ?>">备份设置</a>
            </nav>
            <div class="wts-sidebar-note">
                当前聚焦纯博客与内容运营能力，商城/支付/会员模块按计划暂缓。
            </div>
        </aside>

        <section class="wts-main">
            <?php if ($activeTab === 'backup'): ?>
                <div class="wts-panel">
                    <div class="wts-panel-head">
                        <h4>备份与恢复设置</h4>
                        <p>导出或恢复全部主题设置、列表/文章页显示配置、首页模块与侧边栏小工具（自动脱敏高敏密钥，不影响文章/评论/用户数据）。</p>
                    </div>

                    <div class="wts-field">
                        <div class="wts-label">导出配置备份</div>
                        <div class="wts-ctrl">
                            <textarea class="text wts-code" rows="10" readonly id="wtsBackupExportText"><?php echo wiadmin_h($backupPreviewJson); ?></textarea>
                            <div class="wts-btn-row" style="margin-top:8px;">
                                <a class="wi-btn wi-btn-primary" href="<?php $security->index('/action/wiadmin?do=theme-settings-backup&op=download'); ?>">下载 JSON 备份文件</a>
                                <button type="button" class="wi-btn" id="wtsCopyBackupBtn">复制 JSON</button>
                            </div>
                        </div>
                    </div>

                    <form method="post" action="<?php $security->index('/action/wiadmin?do=theme-settings-backup&op=import'); ?>" enctype="multipart/form-data" class="wts-field">
                        <div class="wts-label">导入配置备份</div>
                        <div class="wts-ctrl">
                            <textarea name="backup_json" class="text wts-code" rows="6" placeholder="粘贴导出的 JSON 备份内容，或选择下方 JSON 文件上传"></textarea>
                            <div class="wts-btn-row" style="margin-top:8px;">
                                <input type="file" name="backup_file" accept=".json,application/json">
                                <button type="submit" class="wi-btn wi-btn-primary" data-confirm="确定导入并覆盖当前主题设置、首页与侧边栏布局？">执行导入</button>
                            </div>
                        </div>
                    </form>

                    <form method="post" action="<?php $security->index('/action/wiadmin?do=theme-settings-backup&op=reset'); ?>" class="wts-field">
                        <div class="wts-label">恢复出厂默认</div>
                        <div class="wts-ctrl">
                            <p class="wts-desc" style="margin:0 0 10px;">将主题设置、列表/内容页显示配置、首页与侧边栏恢复为出厂默认值（保留安全密钥与 SMTP 密码，不会删除文章、分类、菜单或用户）。</p>
                            <button type="submit" class="wi-btn wi-danger" data-confirm="确定恢复全部主题设置与布局为出厂默认？建议先下载备份。">恢复默认设置</button>
                        </div>
                    </form>
                </div>
            <?php else: ?>
                <form method="post" id="wtsMainForm" action="<?php $security->index('/action/wiadmin?do=theme-settings-save'); ?>" class="wts-panel">
                    <input type="hidden" name="section" value="<?php echo wiadmin_h($activeTab); ?>">

                    <?php if ($activeTab === 'basic'): ?>
                        <div class="wts-panel-head">
                            <h4>基本设置</h4>
                            <p>配置全站亮暗双 Logo、Favicon、多语言切换、顶栏全站公告弹窗及自定义 CSS / JS。留空 Logo/Favicon 时自动继承「基本设置」中的网站 ICON。</p>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">网站亮色 LOGO</div>
                            <div class="wts-ctrl"><?php echo $tsUpload('site_logo_light', (string) $opts['site_logo_light']); ?><p class="wts-desc">优先级高于系统基本设置的网站 ICON；留空则自动回退。</p></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">网站暗色模式 LOGO</div>
                            <div class="wts-ctrl"><?php echo $tsUpload('site_logo_dark', (string) $opts['site_logo_dark']); ?><p class="wts-desc">深色模式下自动替换 Logo；留空则沿用亮色 Logo。</p></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">网站 Favicon 图标</div>
                            <div class="wts-ctrl"><?php echo $tsUpload('site_favicon', (string) $opts['site_favicon']); ?><p class="wts-desc">浏览器标签页图标；留空继承系统基本设置网站 ICON。</p></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">网站智能多语言切换</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('enable_translate', !empty($opts['enable_translate']), '在顶栏显示轻量多语言切换器（零外部 CDN）'); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">前端默认语言</div>
                            <div class="wts-ctrl">
                                <select name="default_locale" class="text" style="max-width:240px;">
                                    <?php foreach (['auto' => '自动跟随浏览器', 'zh_CN' => '简体中文', 'zh_TW' => '繁體中文', 'en_US' => 'English', 'ja_JP' => '日本語', 'ko_KR' => '한국어'] as $k => $v): ?>
                                        <option value="<?php echo wiadmin_h($k); ?>"<?php echo $opts['default_locale'] === $k ? ' selected' : ''; ?>><?php echo wiadmin_h($v); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">全站顶栏公告弹窗</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('enable_site_notify', !empty($opts['enable_site_notify']), '顶栏显示公告铃铛按钮，点击弹出公告窗口', 'data-wts-ctrl="enable_site_notify"'); ?></div>
                        </div>
                        <div class="wts-field" data-wts-dep="enable_site_notify=1">
                            <div class="wts-label">首次访问自动弹出</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('site_notify_auto', !empty($opts['site_notify_auto']), '访客首次打开站点延迟 1.5 秒自动弹出一次公告'); ?></div>
                        </div>
                        <div class="wts-field" data-wts-dep="enable_site_notify=1">
                            <div class="wts-label">公告弹窗标题</div>
                            <div class="wts-ctrl"><input type="text" name="site_notify_title" class="text" maxlength="120" value="<?php echo wiadmin_h($opts['site_notify_title']); ?>"></div>
                        </div>
                        <div class="wts-field" data-wts-dep="enable_site_notify=1">
                            <div class="wts-label">公告弹窗内容</div>
                            <div class="wts-ctrl"><textarea name="site_notify_desc" class="text" rows="4" placeholder="支持纯文本或基础安全 HTML（p/a/strong/img/ul）"><?php echo wiadmin_h($opts['site_notify_desc']); ?></textarea></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">站内功能开关</div>
                            <div class="wts-ctrl wts-checks">
                                <label><input type="checkbox" name="enable_site_comments" value="1"<?php echo !empty($opts['enable_site_comments']) ? ' checked' : ''; ?>> 启用全站评论功能</label>
                                <label><input type="checkbox" name="enable_tags_page" value="1"<?php echo !empty($opts['enable_tags_page']) ? ' checked' : ''; ?>> 启用标签云入口</label>
                                <label><input type="checkbox" name="enable_links_page" value="1"<?php echo !empty($opts['enable_links_page']) ? ' checked' : ''; ?>> 启用友链页入口</label>
                                <label><input type="checkbox" name="main_target_blank" value="1"<?php echo !empty($opts['main_target_blank']) ? ' checked' : ''; ?>> 文章列表主链接新窗口打开</label>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">自定义 CSS 样式</div>
                            <div class="wts-ctrl"><textarea name="site_web_css" class="text wts-code" rows="5" placeholder="无需包裹 <style> 标签，与可视化自定义器「附加 CSS」同步"><?php echo wiadmin_h($opts['site_web_css']); ?></textarea></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">底部自定义 JS / 统计代码</div>
                            <div class="wts-ctrl"><textarea name="site_web_js" class="text wts-code" rows="4" placeholder="输出在 </body> 之前，可填统计代码（含 <script> 标签）"><?php echo wiadmin_h($opts['site_web_js']); ?></textarea></div>
                        </div>

                    <?php elseif ($activeTab === 'security'): ?>
                        <div class="wts-panel-head">
                            <h4>安全设置</h4>
                            <p>防爆破登录锁定、后台登录口令保护与站内签名秘钥管理（与「日志与安全」自动同步）。</p>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">登录失败防爆破</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('login_protect', !empty($opts['login_protect']), '启用 IP 与用户名登录失败次数限制'); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">防爆破阈值与日志保留</div>
                            <div class="wts-ctrl wts-grid-3">
                                <div><label class="wts-sublabel">最大失败次数</label><input type="number" name="login_max_attempts" class="text" min="1" max="100" value="<?php echo (int) $opts['login_max_attempts']; ?>"></div>
                                <div><label class="wts-sublabel">锁定时长（分钟）</label><input type="number" name="login_lock_minutes" class="text" min="1" max="1440" value="<?php echo (int) $opts['login_lock_minutes']; ?>"></div>
                                <div><label class="wts-sublabel">日志保留天数</label><input type="number" name="log_retention_days" class="text" min="1" max="3650" value="<?php echo (int) $opts['log_retention_days']; ?>"></div>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">后台登录页安全口令</div>
                            <div class="wts-ctrl">
                                <input type="text" name="admin_login_secret" class="text" maxlength="40" value="<?php echo wiadmin_h($opts['admin_login_secret']); ?>" placeholder="留空不启用；仅允许字母、数字、下划线和短横线">
                                <p class="wts-desc">填写后未登录访问 <code>/admin/login.php</code> 需携带 <code>?security=您的口令</code>（已登录管理员与前台登录弹窗不受影响）。</p>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">隐藏下载真实文件名</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('hide_real_download_name', !empty($opts['hide_real_download_name']), '下载代理与导出不暴露服务器磁盘真实文件名'); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">站内安全签名秘钥</div>
                            <div class="wts-ctrl">
                                <input type="text" class="text wts-code" value="<?php echo wiadmin_h($opts['site_security_key']); ?>" readonly>
                                <label class="wts-inline-check" style="margin-top:6px;"><input type="checkbox" name="regenerate_security_key" value="1"> 本次保存时重新生成随机秘钥（会使当前验证码与预览令牌失效）</label>
                            </div>
                        </div>

                    <?php elseif ($activeTab === 'seo'): ?>
                        <div class="wts-panel-head">
                            <h4>SEO 设置</h4>
                            <p>控制主题内置 Canonical / OpenGraph / Twitter Card / JSON-LD 元信息与首页 TDK。IndexNow 与百度推送请前往 <a href="<?php echo wiadmin_h($integrationsUrl . '&tab=seo'); ?>">集成扩展 → SEO 推送 ↗</a>。</p>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">主题内置 SEO 输出</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('enable_theme_seo', !empty($opts['enable_theme_seo']), '自动输出 Canonical、OpenGraph、Twitter Card 与 JSON-LD', 'data-wts-ctrl="enable_theme_seo"'); ?></div>
                        </div>
                        <div class="wts-field" data-wts-dep="enable_theme_seo=1">
                            <div class="wts-label">标题连接符</div>
                            <div class="wts-ctrl"><input type="text" name="seo_title_separator" class="text" maxlength="8" style="max-width:120px;" value="<?php echo wiadmin_h($opts['seo_title_separator']); ?>"><p class="wts-desc">常见为 <code>-</code>、<code>|</code> 或 <code>_</code>。</p></div>
                        </div>
                        <div class="wts-field" data-wts-dep="enable_theme_seo=1">
                            <div class="wts-label">首页自定义关键词</div>
                            <div class="wts-ctrl"><input type="text" name="seo_home_keywords" class="text" maxlength="255" value="<?php echo wiadmin_h($opts['seo_home_keywords']); ?>" placeholder="英文逗号分隔，留空使用站点基本设置关键词"></div>
                        </div>
                        <div class="wts-field" data-wts-dep="enable_theme_seo=1">
                            <div class="wts-label">首页自定义描述</div>
                            <div class="wts-ctrl"><textarea name="seo_home_description" class="text" rows="3" maxlength="300" placeholder="留空使用站点基本设置描述"><?php echo wiadmin_h($opts['seo_home_description']); ?></textarea></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">搜索页防重复收录</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('seo_noindex_search', !empty($opts['seo_noindex_search']), '搜索结果页输出 noindex, follow 防止垃圾收录'); ?></div>
                        </div>

                    <?php elseif ($activeTab === 'layout_color'): ?>
                        <div class="wts-panel-head">
                            <h4>布局设置 · 全局颜色风格</h4>
                            <p>控制默认亮暗主题、品牌主色、页面宽度比例、背景与顶部导航栏配色。</p>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">深色暗黑模式切换</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('enable_dark_toggle', !empty($opts['enable_dark_toggle']), '在前台顶栏与悬浮工具栏显示深浅色切换按钮'); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">网站默认颜色模式</div>
                            <div class="wts-ctrl wts-radios">
                                <?php foreach (['light' => '亮色（白天）', 'dark' => '深色（黑夜）', 'auto' => '自动（跟随系统）'] as $k => $v): ?>
                                    <label><input type="radio" name="default_color_mode" value="<?php echo wiadmin_h($k); ?>"<?php echo $opts['default_color_mode'] === $k ? ' checked' : ''; ?>> <?php echo wiadmin_h($v); ?></label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">站点品牌主色</div>
                            <div class="wts-ctrl"><?php echo $tsColor('primary_color', (string) $opts['primary_color'], '#2163e8'); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">页面内容宽度</div>
                            <div class="wts-ctrl wts-grid-2">
                                <div>
                                    <label class="wts-sublabel">桌面宽度比例（&gt;1024px）</label>
                                    <select name="site_width_ratio" class="text">
                                        <?php foreach (Db::WIDTH_RATIOS as $r): ?>
                                            <option value="<?php echo $r; ?>"<?php echo (int) $opts['site_width_ratio'] === $r ? ' selected' : ''; ?>><?php echo $r; ?>%<?php echo $r === 75 ? '（默认）' : ''; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="wts-sublabel">最大像素上限（px，0 不限）</label>
                                    <input type="number" name="container_max_px" class="text" min="0" max="1920" step="20" value="<?php echo (int) $opts['container_max_px']; ?>" placeholder="0 或 960~1920">
                                </div>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">首页顶部菜单透明</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('home_header_transparent', !empty($opts['home_header_transparent']), '首页首屏透明叠压在 Hero/幻灯片上，向下滚动后恢复实色'); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">顶部导航栏配色（亮色）</div>
                            <div class="wts-ctrl wts-grid-2">
                                <div><label class="wts-sublabel">顶栏背景色</label><?php echo $tsColor('header_bg_color', (string) $opts['header_bg_color'], '#ffffff'); ?></div>
                                <div><label class="wts-sublabel">子菜单背景色</label><?php echo $tsColor('header_sub_bg_color', (string) $opts['header_sub_bg_color'], '#ffffff'); ?></div>
                                <div><label class="wts-sublabel">导航文字色</label><?php echo $tsColor('header_text_color', (string) $opts['header_text_color'], '#0f172a'); ?></div>
                                <div><label class="wts-sublabel">文字悬停/高亮色</label><?php echo $tsColor('header_hover_color', (string) $opts['header_hover_color'], '#2163e8'); ?></div>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">网站页面背景</div>
                            <div class="wts-ctrl">
                                <div class="wts-grid-2" style="margin-bottom:10px;">
                                    <div><label class="wts-sublabel">背景色（亮色）</label><?php echo $tsColor('site_bg_color', (string) $opts['site_bg_color'], '#f4f6fb'); ?></div>
                                    <div><label class="wts-sublabel">背景尺寸 / 附着</label>
                                        <div style="display:flex;gap:8px;">
                                            <select name="site_bg_size" class="text">
                                                <?php foreach (['cover' => 'cover 铺满', 'contain' => 'contain 完整', 'auto' => 'auto 原寸'] as $k => $v): ?>
                                                    <option value="<?php echo $k; ?>"<?php echo $opts['site_bg_size'] === $k ? ' selected' : ''; ?>><?php echo $v; ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <select name="site_bg_attachment" class="text">
                                                <option value="scroll"<?php echo $opts['site_bg_attachment'] === 'scroll' ? ' selected' : ''; ?>>随页面滚动</option>
                                                <option value="fixed"<?php echo $opts['site_bg_attachment'] === 'fixed' ? ' selected' : ''; ?>>固定不动</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                <?php echo $tsUpload('site_bg_image', (string) $opts['site_bg_image'], '背景图 URL（留空无背景图）'); ?>
                                <div class="wts-grid-2" style="margin-top:8px;">
                                    <select name="site_bg_position" class="text">
                                        <?php foreach (['left top', 'center top', 'right top', 'left center', 'center center', 'right center', 'left bottom', 'center bottom', 'right bottom'] as $pos): ?>
                                            <option value="<?php echo $pos; ?>"<?php echo $opts['site_bg_position'] === $pos ? ' selected' : ''; ?>>定位：<?php echo $pos; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <select name="site_bg_repeat" class="text">
                                        <?php foreach (['no-repeat' => '不平铺', 'repeat' => '全部平铺', 'repeat-x' => '横向平铺', 'repeat-y' => '纵向平铺'] as $k => $v): ?>
                                            <option value="<?php echo $k; ?>"<?php echo $opts['site_bg_repeat'] === $k ? ' selected' : ''; ?>><?php echo $v; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                    <?php elseif ($activeTab === 'layout_list'): ?>
                        <div class="wts-panel-head">
                            <h4>布局设置 · 默认文章列表布局</h4>
                            <p>统一控制全站文章缩略图策略、卡片风格、默认列数、辅助信息明细与翻页模式（与 `display_settings_json` 单一真源同步）。</p>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">文章默认兜底缩略图</div>
                            <div class="wts-ctrl"><?php echo $tsUpload('default_thumb', (string) ($display['default_thumb'] ?? ''), '留空使用主题自带双色几何占位图'); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">文章随机缩略图集</div>
                            <div class="wts-ctrl" id="wtsRandomThumbsBox">
                                <input type="hidden" name="random_thumbs_json" id="wtsRandomThumbsJson" value="<?php echo wiadmin_h(json_encode($display['random_thumbs'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>">
                                <div class="wts-btn-row" style="margin-bottom:8px;">
                                    <input type="file" id="wtsRandFile" accept="image/*" multiple hidden>
                                    <button type="button" class="wi-btn wi-btn-s wi-btn-primary" id="wtsRandUploadBtn">上传图片（多选）</button>
                                    <input type="text" class="text" id="wtsRandUrlInput" placeholder="粘贴图片 URL" style="max-width:260px;">
                                    <button type="button" class="wi-btn wi-btn-s" id="wtsRandAddBtn">添加</button>
                                    <button type="button" class="wi-btn wi-btn-s wi-danger" id="wtsRandClearBtn">清空</button>
                                </div>
                                <div id="wtsRandGrid" class="wts-thumb-grid"></div>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">缩略图比例与裁剪</div>
                            <div class="wts-ctrl wts-grid-3">
                                <div>
                                    <label class="wts-sublabel">默认比例</label>
                                    <select name="thumb_ratio" class="text">
                                        <?php foreach (['2/3', '3/4', '1/1', '4/3', '3/2', '16/9', '21/9'] as $rt): ?>
                                            <option value="<?php echo $rt; ?>"<?php echo $display['thumb_ratio'] === $rt ? ' selected' : ''; ?>><?php echo str_replace('/', ':', $rt); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="wts-sublabel">显示模式</label>
                                    <select name="thumb_fit" class="text">
                                        <?php foreach (['cover' => 'cover 铺满', 'contain' => 'contain 全图', 'auto' => 'auto 原寸'] as $k => $v): ?>
                                            <option value="<?php echo $k; ?>"<?php echo $display['thumb_fit'] === $k ? ' selected' : ''; ?>><?php echo $v; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="wts-sublabel">对齐锚点</label>
                                    <select name="thumb_position" class="text">
                                        <?php foreach (['left top' => '左上', 'center top' => '中上', 'right top' => '右上', 'center center' => '居中', 'left bottom' => '左下', 'center bottom' => '中下', 'right bottom' => '右下'] as $k => $v): ?>
                                            <option value="<?php echo $k; ?>"<?php echo $display['thumb_position'] === $k ? ' selected' : ''; ?>><?php echo $v; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">抓取与上传裁剪策略</div>
                            <div class="wts-ctrl wts-checks">
                                <label><input type="checkbox" name="auto_first_image" value="1"<?php echo !empty($display['auto_first_image']) ? ' checked' : ''; ?>> 无封面时自动抓取正文第一张图</label>
                                <label><input type="checkbox" name="disable_upload_crop" value="1"<?php echo !empty($display['disable_upload_crop']) ? ' checked' : ''; ?>> 关闭上传图片自动缩放裁剪</label>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">列表风格与列数</div>
                            <div class="wts-ctrl wts-grid-2">
                                <div>
                                    <label class="wts-sublabel">默认卡片风格</label>
                                    <select name="list_style" class="text">
                                        <?php foreach (['grid' => '网格卡片 (grid)', 'poster' => '大图海报覆盖 (poster)', 'list' => '横向图文列表 (list)', 'minimal' => '纯标题极简 (minimal)'] as $k => $v): ?>
                                            <option value="<?php echo $k; ?>"<?php echo $display['list_style'] === $k ? ' selected' : ''; ?>><?php echo $v; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="wts-sublabel">默认桌面列数</label>
                                    <select name="list_columns" class="text">
                                        <?php for ($c = 1; $c <= 6; $c++): ?>
                                            <option value="<?php echo $c; ?>"<?php echo (int) $display['list_columns'] === $c ? ' selected' : ''; ?>><?php echo $c; ?> 列</option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">列表卡片区块开关</div>
                            <div class="wts-ctrl wts-checks">
                                <label><input type="checkbox" name="list_show_cat" value="1"<?php echo !empty($display['list_show_cat']) ? ' checked' : ''; ?>> 显示分类</label>
                                <label><input type="checkbox" name="list_show_excerpt" value="1"<?php echo !empty($display['list_show_excerpt']) ? ' checked' : ''; ?>> 显示摘要</label>
                                <label><input type="checkbox" name="list_show_badge" value="1"<?php echo !empty($display['list_show_badge']) ? ' checked' : ''; ?>> 显示置顶/专栏徽章</label>
                                <label><input type="checkbox" name="list_show_meta_bar" value="1"<?php echo !empty($display['list_show_meta_bar']) ? ' checked' : ''; ?>> 显示底部元信息栏</label>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">列表元信息明细</div>
                            <div class="wts-ctrl wts-checks">
                                <label><input type="checkbox" name="meta_show_date" value="1"<?php echo !empty($display['meta_show_date']) ? ' checked' : ''; ?>> 日期</label>
                                <label><input type="checkbox" name="meta_show_views" value="1"<?php echo !empty($display['meta_show_views']) ? ' checked' : ''; ?>> 阅读量</label>
                                <label><input type="checkbox" name="meta_show_likes" value="1"<?php echo !empty($display['meta_show_likes']) ? ' checked' : ''; ?>> 点赞数</label>
                                <label><input type="checkbox" name="meta_show_favs" value="1"<?php echo !empty($display['meta_show_favs']) ? ' checked' : ''; ?>> 收藏数</label>
                                <label><input type="checkbox" name="meta_show_comments" value="1"<?php echo !empty($display['meta_show_comments']) ? ' checked' : ''; ?>> 评论数</label>
                                <label><input type="checkbox" name="meta_show_reading" value="1"<?php echo !empty($display['meta_show_reading']) ? ' checked' : ''; ?>> 阅读时长</label>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">全站翻页风格</div>
                            <div class="wts-ctrl wts-radios">
                                <?php foreach (['pagination' => '数字页码翻页', 'loadmore' => '点击按钮加载更多', 'infinite' => '下拉自动加载更多'] as $k => $v): ?>
                                    <label><input type="radio" name="pagination_mode" value="<?php echo $k; ?>"<?php echo $display['pagination_mode'] === $k ? ' checked' : ''; ?>> <?php echo $v; ?></label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                    <?php elseif ($activeTab === 'layout_category'): ?>
                        <div class="wts-panel-head">
                            <h4>布局设置 · 自定义分类布局</h4>
                            <p>为指定分类归档页与首页「分类文章模块」独立覆盖卡片风格、缩略图比例与展示列数。</p>
                        </div>
                        <input type="hidden" name="term_item_styles_json" id="wtsTermStylesJson" value="<?php echo wiadmin_h(json_encode($opts['term_item_styles'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>">
                        <div id="wtsTermStylesList" class="wts-repeater"></div>
                        <button type="button" class="wi-btn wi-btn-s" id="wtsAddTermStyleBtn">+ 添加分类布局覆盖规则</button>

                    <?php elseif ($activeTab === 'layout_post'): ?>
                        <div class="wts-panel-head">
                            <h4>布局设置 · 文章内容页</h4>
                            <p>支持标准侧栏、居中沉浸、顶部资源栏、以及全宽 Hero 头图 4 种风格；支持正文/FAQ/评论胶囊 Tab、收藏、640px Canvas 分享海报与目录导航。</p>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">文章页展示风格</div>
                            <div class="wts-ctrl wts-radios">
                                <?php foreach (['standard' => '标准侧栏', 'hero' => '全宽沉浸 Hero 头图', 'centered' => '居中无侧栏沉浸', 'resource_top' => '顶部资源概览栏', 'shop' => '商城双栏下载页（需 WiShop）'] as $k => $v): ?>
                                    <label><input type="radio" name="post_style" value="<?php echo $k; ?>"<?php echo $display['post_style'] === $k ? ' checked' : ''; ?>> <?php echo $v; ?></label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">文章内容新布局（Tab）</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('post_tab_layout', !empty($display['post_tab_layout']), '启用「详情介绍 / 常见问题 / 评论建议」胶囊 Tab 切换', 'data-wts-ctrl="post_tab_layout"'); ?></div>
                        </div>
                        <div class="wts-field" data-wts-dep="post_tab_layout=1">
                            <div class="wts-label">常见问题 FAQ 列表</div>
                            <div class="wts-ctrl">
                                <input type="hidden" name="post_faq_items_json" id="wtsFaqJson" value="<?php echo wiadmin_h(json_encode($display['post_faq_items'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>">
                                <div id="wtsFaqList" class="wts-repeater"></div>
                                <button type="button" class="wi-btn wi-btn-s" id="wtsAddFaqBtn">+ 添加常见问题</button>
                                <p class="wts-desc">留空时不显示「常见问题」Tab。</p>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">视频播放器水印 LOGO</div>
                            <div class="wts-ctrl"><?php echo $tsUpload('video_logo', (string) $display['video_logo'], '留空不显示水印 Logo'); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">顶部元信息组件</div>
                            <div class="wts-ctrl wts-checks">
                                <label><input type="checkbox" name="show_breadcrumb" value="1"<?php echo !empty($display['show_breadcrumb']) ? ' checked' : ''; ?>> 面包屑导航</label>
                                <label><input type="checkbox" name="top_show_cat" value="1"<?php echo !empty($display['top_show_cat']) ? ' checked' : ''; ?>> 分类</label>
                                <label><input type="checkbox" name="top_show_date" value="1"<?php echo !empty($display['top_show_date']) ? ' checked' : ''; ?>> 发布/更新日期</label>
                                <label><input type="checkbox" name="top_show_views" value="1"<?php echo !empty($display['top_show_views']) ? ' checked' : ''; ?>> 阅读量</label>
                                <label><input type="checkbox" name="top_show_likes" value="1"<?php echo !empty($display['top_show_likes']) ? ' checked' : ''; ?>> 点赞数</label>
                                <label><input type="checkbox" name="top_show_favs" value="1"<?php echo !empty($display['top_show_favs']) ? ' checked' : ''; ?>> 收藏数</label>
                                <label><input type="checkbox" name="top_show_reading" value="1"<?php echo !empty($display['top_show_reading']) ? ' checked' : ''; ?>> 阅读时长</label>
                                <label><input type="checkbox" name="top_show_comments" value="1"<?php echo !empty($display['top_show_comments']) ? ' checked' : ''; ?>> 评论数</label>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">媒体与侧栏目录</div>
                            <div class="wts-ctrl wts-checks">
                                <label><input type="checkbox" name="show_top_media" value="1"<?php echo !empty($display['show_top_media']) ? ' checked' : ''; ?>> 顶部自动加载音视频预览播放器</label>
                                <label><input type="checkbox" name="show_sidebar_toc" value="1"<?php echo !empty($display['show_sidebar_toc']) ? ' checked' : ''; ?>> 启用侧边栏自动 H 目录导航（TOC）</label>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">底部版权声明模板</div>
                            <div class="wts-ctrl">
                                <textarea name="copyright_text" class="text" rows="3" placeholder="支持变量：{title} {author} {site} {url}，留空隐藏"><?php echo wiadmin_h($display['copyright_text']); ?></textarea>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">底部互动与推荐</div>
                            <div class="wts-ctrl wts-checks">
                                <label><input type="checkbox" name="show_bottom_tags" value="1"<?php echo !empty($display['show_bottom_tags']) ? ' checked' : ''; ?>> 本文标签</label>
                                <label><input type="checkbox" name="show_bottom_author" value="1"<?php echo !empty($display['show_bottom_author']) ? ' checked' : ''; ?>> 底部作者信息卡</label>
                                <label><input type="checkbox" name="btn_like" value="1"<?php echo !empty($display['btn_like']) ? ' checked' : ''; ?>> 点赞按钮</label>
                                <label><input type="checkbox" name="btn_fav" value="1"<?php echo !empty($display['btn_fav']) ? ' checked' : ''; ?>> 收藏按钮</label>
                                <label><input type="checkbox" name="btn_share" value="1"<?php echo !empty($display['btn_share']) ? ' checked' : ''; ?>> 分享按钮</label>
                                <label><input type="checkbox" name="btn_poster" value="1"<?php echo !empty($display['btn_poster']) ? ' checked' : ''; ?>> 640px Canvas 分享海报</label>
                                <label><input type="checkbox" name="btn_copy" value="1"<?php echo !empty($display['btn_copy']) ? ' checked' : ''; ?>> 复制链接</label>
                                <label><input type="checkbox" name="show_prev_next" value="1"<?php echo !empty($display['show_prev_next']) ? ' checked' : ''; ?>> 上下篇翻页导航</label>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">底部相关文章数量</div>
                            <div class="wts-ctrl"><input type="number" name="related_count" class="text" min="0" max="12" style="max-width:120px;" value="<?php echo (int) $display['related_count']; ?>"><p class="wts-desc">填 0 关闭相关推荐。</p></div>
                        </div>

                    <?php elseif ($activeTab === 'layout_footer'): ?>
                        <div class="wts-panel-head">
                            <h4>布局设置 · 网站底部设置</h4>
                            <p>页脚「快速导航」「关于本站」、手机底栏、PC 右下悬浮条的菜单条目统一由菜单管理维护，避免重复配置冲突。</p>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">关联菜单快捷入口</div>
                            <div class="wts-ctrl wts-btn-row">
                                <a class="wi-btn wi-btn-s" href="<?php echo wiadmin_h($menusBase . '&location=footer'); ?>">编辑页脚快速导航 ↗</a>
                                <a class="wi-btn wi-btn-s" href="<?php echo wiadmin_h($menusBase . '&location=footer_about'); ?>">编辑关于本站列 ↗</a>
                                <a class="wi-btn wi-btn-s" href="<?php echo wiadmin_h($menusBase . '&location=mobile_bar'); ?>">编辑手机底栏 ↗</a>
                                <a class="wi-btn wi-btn-s" href="<?php echo wiadmin_h($menusBase . '&location=rollbar'); ?>">编辑 PC 右下悬浮条 ↗</a>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">高级底部与悬浮栏开关</div>
                            <div class="wts-ctrl wts-checks">
                                <label><input type="checkbox" name="enable_footer_widget" value="1"<?php echo !empty($opts['enable_footer_widget']) ? ' checked' : ''; ?>> 启用桌面 4 列高级页脚</label>
                                <label><input type="checkbox" name="enable_mobile_bar" value="1"<?php echo !empty($opts['enable_mobile_bar']) ? ' checked' : ''; ?>> 启用移动端固定底栏</label>
                                <label><input type="checkbox" name="enable_rollbar" value="1"<?php echo !empty($opts['enable_rollbar']) ? ' checked' : ''; ?>> 启用 PC 右下悬浮工具条</label>
                                <label><input type="checkbox" name="enable_footer_links" value="1"<?php echo !empty($opts['enable_footer_links']) ? ' checked' : ''; ?>> 仅首页页脚显示友情链接条</label>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">底部 Logo 下简介</div>
                            <div class="wts-ctrl"><textarea name="footer_desc" class="text" rows="2" maxlength="300" placeholder="留空回退站点描述"><?php echo wiadmin_h($opts['footer_desc']); ?></textarea></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">底部联系我们（第 4 列）</div>
                            <div class="wts-ctrl"><textarea name="footer_contact_html" class="text" rows="4" placeholder="支持基础 HTML（如二维码 <img> 与联系说明），留空回退默认交流 CTA"><?php echo wiadmin_h($opts['footer_contact_html']); ?></textarea></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">底部版权声明</div>
                            <div class="wts-ctrl"><textarea name="footer_copyright_html" class="text" rows="2" placeholder="留空使用默认版权信息"><?php echo wiadmin_h($opts['footer_copyright_html']); ?></textarea></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">备案信息</div>
                            <div class="wts-ctrl wts-grid-3">
                                <div><label class="wts-sublabel">ICP 备案号</label><input type="text" name="footer_icp_text" class="text" value="<?php echo wiadmin_h($opts['footer_icp_text']); ?>" placeholder="留空回退外观设置"></div>
                                <div><label class="wts-sublabel">公安备案号</label><input type="text" name="footer_police_text" class="text" value="<?php echo wiadmin_h($opts['footer_police_text']); ?>"></div>
                                <div><label class="wts-sublabel">公安备案链接</label><input type="text" name="footer_police_url" class="text" value="<?php echo wiadmin_h($opts['footer_police_url']); ?>" placeholder="https://beian.mps.gov.cn/..."></div>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">首页专属底部友链</div>
                            <div class="wts-ctrl">
                                <input type="hidden" name="footer_links_json" id="wtsFooterLinksJson" value="<?php echo wiadmin_h(json_encode($opts['footer_links'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>">
                                <div id="wtsFooterLinksList" class="wts-repeater"></div>
                                <button type="button" class="wi-btn wi-btn-s" id="wtsAddFooterLinkBtn">+ 添加友链条目</button>
                                <p class="wts-desc">留空时自动回退「友链管理」中已审核通过的友链（前 15 条）。</p>
                            </div>
                        </div>

                    <?php elseif ($activeTab === 'filter'): ?>
                        <div class="wts-panel-head">
                            <h4>高级筛选设置</h4>
                            <p>在分类归档页顶部启用主分类、子分类、标签、自定义字段维度与多维排序筛选条。</p>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">分类页高级筛选总开关</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('enable_archive_filter', !empty($opts['enable_archive_filter']), '启用分类归档页顶部多维筛选条', 'data-wts-ctrl="enable_archive_filter"'); ?></div>
                        </div>
                        <div class="wts-field" data-wts-dep="enable_archive_filter=1">
                            <div class="wts-label">自定义筛选字段定义</div>
                            <div class="wts-ctrl">
                                <input type="hidden" name="custom_filter_defs_json" id="wtsCustomFiltersJson" value="<?php echo wiadmin_h(json_encode($opts['custom_filter_defs'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>">
                                <div id="wtsCustomFiltersList" class="wts-repeater"></div>
                                <button type="button" class="wi-btn wi-btn-s" id="wtsAddCustomFilterBtn">+ 添加自定义筛选维度</button>
                                <p class="wts-desc">基于文章自定义字段 <code>table.fields</code>（如键名 <code>filter_region</code>，可选项填 <code>香港,日本,美国</code>）。</p>
                            </div>
                        </div>
                        <div class="wts-field" data-wts-dep="enable_archive_filter=1">
                            <div class="wts-label">各分类筛选显示规则</div>
                            <div class="wts-ctrl">
                                <input type="hidden" name="archive_filter_rules_json" id="wtsFilterRulesJson" value="<?php echo wiadmin_h(json_encode($opts['archive_filter_rules'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>">
                                <div id="wtsFilterRulesList" class="wts-repeater"></div>
                                <button type="button" class="wi-btn wi-btn-s" id="wtsAddFilterRuleBtn">+ 添加分类筛选规则</button>
                                <p class="wts-desc">关联分类选 <code>*（全部分类）</code> 可统一生效，也可为具体分类独立定制。</p>
                            </div>
                        </div>

                    <?php elseif ($activeTab === 'search'): ?>
                        <div class="wts-panel-head">
                            <h4>高级搜索设置</h4>
                            <p>控制全站搜索可用性、标题精准搜索优化与分类下拉筛选。</p>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">启用全站搜索功能</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('enable_site_search', !empty($opts['enable_site_search']), '开放前台搜索入口与站内搜索查询', 'data-wts-ctrl="enable_site_search"'); ?></div>
                        </div>
                        <div class="wts-field" data-wts-dep="enable_site_search=1">
                            <div class="wts-label">仅搜索文章标题</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('search_title_only', !empty($opts['search_title_only']), '大数据量站点建议开启，避免全文 LIKE 慢查询'); ?></div>
                        </div>
                        <div class="wts-field" data-wts-dep="enable_site_search=1">
                            <div class="wts-label">搜索框按分类筛选</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('enable_cat_search', !empty($opts['enable_cat_search']), '在顶栏搜索框与首页 Hero 搜索栏中显示分类下拉选择器'); ?></div>
                        </div>
                        <div class="wts-field" data-wts-dep="enable_site_search=1">
                            <div class="wts-label">分类下拉层级与排序</div>
                            <div class="wts-ctrl wts-grid-2">
                                <div>
                                    <label class="wts-sublabel">分类展示层级深度</label>
                                    <select name="search_cat_depth" class="text">
                                        <option value="1"<?php echo (int) $opts['search_cat_depth'] === 1 ? ' selected' : ''; ?>>仅 1 级主分类</option>
                                        <option value="2"<?php echo (int) $opts['search_cat_depth'] === 2 ? ' selected' : ''; ?>>扩展至 2 级子分类</option>
                                        <option value="3"<?php echo (int) $opts['search_cat_depth'] === 3 ? ' selected' : ''; ?>>扩展至 3 级子分类</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="wts-sublabel">分类排序规则</label>
                                    <select name="search_cat_orderby" class="text">
                                        <?php foreach (['order' => '默认排序', 'mid' => '分类 ID', 'name' => '名称', 'slug' => '别名', 'count' => '文章总数'] as $k => $v): ?>
                                            <option value="<?php echo $k; ?>"<?php echo $opts['search_cat_orderby'] === $k ? ' selected' : ''; ?>><?php echo $v; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                    <?php elseif ($activeTab === 'auth'): ?>
                        <div class="wts-panel-head">
                            <h4>登录注册设置</h4>
                            <p>配置前台认证弹窗、图形验证码、注册邮箱验证码、协议链接及登录页视觉风格。</p>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">登录与注册模式</div>
                            <div class="wts-ctrl wts-checks">
                                <label><input type="checkbox" name="enable_popup_login" value="1"<?php echo !empty($opts['enable_popup_login']) ? ' checked' : ''; ?>> 启用前台弹窗登录/注册（关闭则跳转标准登录页）</label>
                                <label><input type="checkbox" name="enable_user_login" value="1"<?php echo !empty($opts['enable_user_login']) ? ' checked' : ''; ?>> 开放前台登录入口</label>
                                <label><input type="checkbox" name="enable_user_register" value="1"<?php echo !empty($opts['enable_user_register']) ? ' checked' : ''; ?>> 开放前台注册模块（同时受系统允许注册开关控制）</label>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">验证码安全增强</div>
                            <div class="wts-ctrl wts-checks">
                                <label><input type="checkbox" name="enable_img_captcha" value="1"<?php echo !empty($opts['enable_img_captcha']) ? ' checked' : ''; ?>> 登录与注册开启本地 GD 图形验证码</label>
                                <label><input type="checkbox" name="enable_mail_captcha" value="1"<?php echo !empty($opts['enable_mail_captcha']) ? ' checked' : ''; ?>> 注册需要 6 位邮箱验证码（需先配置「邮件设置」SMTP）</label>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">协议与隐私政策链接</div>
                            <div class="wts-ctrl wts-grid-2">
                                <div><label class="wts-sublabel">用户协议地址</label><input type="text" name="user_agreement_url" class="text" value="<?php echo wiadmin_h($opts['user_agreement_url']); ?>" placeholder="/terms.html 或留空"></div>
                                <div><label class="wts-sublabel">隐私政策地址</label><input type="text" name="privacy_policy_url" class="text" value="<?php echo wiadmin_h($opts['privacy_policy_url']); ?>" placeholder="/privacy-policy.html"></div>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">登录页背景效果</div>
                            <div class="wts-ctrl">
                                <select name="login_bg_type" class="text" style="max-width:240px;" data-wts-ctrl="login_bg_type">
                                    <?php foreach (['img' => '静态图片背景', 'waves' => '动态波浪', 'clouds' => '动态云雾', 'net' => '动态星网', 'halo' => '动态流光'] as $k => $v): ?>
                                        <option value="<?php echo $k; ?>"<?php echo $opts['login_bg_type'] === $k ? ' selected' : ''; ?>><?php echo $v; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="wts-field" data-wts-dep="login_bg_type=img">
                            <div class="wts-label">登录页自定义背景图</div>
                            <div class="wts-ctrl"><?php echo $tsUpload('login_bg_img', (string) $opts['login_bg_img'], '留空使用默认登录页渐变背景'); ?></div>
                        </div>
                        <div class="wts-field" data-wts-dep="login_bg_type!=img">
                            <div class="wts-label">动效配色</div>
                            <div class="wts-ctrl wts-grid-2">
                                <div><label class="wts-sublabel">背景底色</label><?php echo $tsColor('login_bg_color', (string) $opts['login_bg_color'], '#0f172a'); ?></div>
                                <div><label class="wts-sublabel">粒子/线条强调色</label><?php echo $tsColor('login_accent_color', (string) $opts['login_accent_color'], '#3b82f6'); ?></div>
                            </div>
                        </div>

                    <?php elseif ($activeTab === 'ads'): ?>
                        <div class="wts-panel-head">
                            <h4>广告设置</h4>
                            <p>支持分类归档页与文章详情页共 4 组独立广告位，分别区分 PC 端与移动端代码。</p>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">免广告策略</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('ads_hide_logged_admin', !empty($opts['ads_hide_logged_admin']), '已登录管理员不显示全站广告位'); ?></div>
                        </div>
                        <?php
                        $adSlots = [
                            'ad_archive_top'    => '分类页 · 顶部广告位',
                            'ad_archive_bottom' => '分类页 · 底部广告位',
                            'ad_single_top'     => '文章内页 · 正文顶部广告位',
                            'ad_single_bottom'  => '文章内页 · 正文底部广告位',
                        ];
                        foreach ($adSlots as $slotKey => $slotTitle):
                        ?>
                            <div class="wts-field">
                                <div class="wts-label"><?php echo wiadmin_h($slotTitle); ?></div>
                                <div class="wts-ctrl"><?php echo $tsSwitch($slotKey, !empty($opts[$slotKey]), '启用该广告位', 'data-wts-ctrl="' . $slotKey . '"'); ?></div>
                            </div>
                            <div class="wts-field" data-wts-dep="<?php echo wiadmin_h($slotKey); ?>=1">
                                <div class="wts-label"><?php echo wiadmin_h($slotTitle); ?> 代码</div>
                                <div class="wts-ctrl wts-grid-2">
                                    <div><label class="wts-sublabel">电脑端（&gt;=768px）HTML/JS</label><textarea name="<?php echo $slotKey; ?>_pc" class="text wts-code" rows="4"><?php echo wiadmin_h($opts[$slotKey . '_pc']); ?></textarea></div>
                                    <div><label class="wts-sublabel">手机端（&lt;768px）HTML/JS</label><textarea name="<?php echo $slotKey; ?>_mobile" class="text wts-code" rows="4"><?php echo wiadmin_h($opts[$slotKey . '_mobile']); ?></textarea></div>
                                </div>
                            </div>
                        <?php endforeach; ?>

                    <?php elseif ($activeTab === 'mail'): ?>
                        <div class="wts-panel-head">
                            <h4>邮件设置</h4>
                            <p>与「集成扩展 → 双向通知」共享同一套 SMTP 凭据与 <code>NotifyService</code>，支持 HTML 卡片美化模板与登录/注册管理员邮件提醒。</p>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">邮件通知开关</div>
                            <div class="wts-ctrl wts-checks">
                                <label><input type="checkbox" name="notify_enabled" value="1"<?php echo (string) ($rawSettings['notify_enabled'] ?? '0') === '1' ? ' checked' : ''; ?>> 启用评论邮件通知</label>
                                <label><input type="checkbox" name="notify_reply_user" value="1"<?php echo (string) ($rawSettings['notify_reply_user'] ?? '1') === '1' ? ' checked' : ''; ?>> 评论被回复时邮件通知原评论者</label>
                                <label><input type="checkbox" name="mail_use_template" value="1"<?php echo !empty($opts['mail_use_template']) ? ' checked' : ''; ?>> 使用内置 HTML 卡片美化邮件模板</label>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">管理员事件邮件提醒</div>
                            <div class="wts-ctrl wts-checks">
                                <?php $evList = is_array($opts['mail_admin_events']) ? $opts['mail_admin_events'] : []; ?>
                                <label><input type="checkbox" name="mail_admin_events[]" value="login"<?php echo in_array('login', $evList, true) ? ' checked' : ''; ?>> 用户登录时提醒管理员</label>
                                <label><input type="checkbox" name="mail_admin_events[]" value="register"<?php echo in_array('register', $evList, true) ? ' checked' : ''; ?>> 新用户注册时提醒管理员</label>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">邮件模板底部自定义文字</div>
                            <div class="wts-ctrl"><input type="text" name="mail_footer_note" class="text" maxlength="200" value="<?php echo wiadmin_h($opts['mail_footer_note']); ?>"></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">SMTP 服务器与端口</div>
                            <div class="wts-ctrl wts-grid-3">
                                <div><label class="wts-sublabel">SMTP 服务器</label><input type="text" name="smtp_host" class="text" value="<?php echo wiadmin_h($rawSettings['smtp_host'] ?? ''); ?>" placeholder="smtp.qq.com"></div>
                                <div><label class="wts-sublabel">端口</label><input type="number" name="smtp_port" class="text" min="1" max="65535" value="<?php echo (int) ($rawSettings['smtp_port'] ?? 465); ?>"></div>
                                <div><label class="wts-sublabel">加密协议</label>
                                    <select name="smtp_secure" class="text">
                                        <?php $sec = (string) ($rawSettings['smtp_secure'] ?? 'ssl'); ?>
                                        <option value="ssl"<?php echo $sec === 'ssl' ? ' selected' : ''; ?>>SSL (465)</option>
                                        <option value="tls"<?php echo $sec === 'tls' ? ' selected' : ''; ?>>STARTTLS (587)</option>
                                        <option value="none"<?php echo $sec === 'none' ? ' selected' : ''; ?>>无加密 (25)</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">SMTP 认证凭据</div>
                            <div class="wts-ctrl wts-grid-3">
                                <div><label class="wts-sublabel">发信账号</label><input type="text" name="smtp_user" class="text" value="<?php echo wiadmin_h($rawSettings['smtp_user'] ?? ''); ?>" placeholder="bot@example.com"></div>
                                <div>
                                    <label class="wts-sublabel">邮箱密码 / 授权码 <?php echo $smtpPassConfigured ? wiadmin_badge('已配置', 'green') : wiadmin_badge('未配置', 'gray'); ?></label>
                                    <input type="password" name="smtp_pass" class="text" value="" autocomplete="new-password" placeholder="<?php echo $smtpPassConfigured ? '留空保持原密码不变' : '请输入授权码'; ?>">
                                    <?php if ($smtpPassConfigured): ?>
                                        <label class="wts-inline-check" style="margin-top:4px;"><input type="checkbox" name="smtp_pass_clear" value="1"> 清空密码</label>
                                    <?php endif; ?>
                                </div>
                                <div><label class="wts-sublabel">站长收件邮箱</label><input type="email" name="notify_admin_email" class="text" value="<?php echo wiadmin_h($rawSettings['notify_admin_email'] ?? ''); ?>" placeholder="留空取管理员邮箱"></div>
                            </div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">发件人显示与连通性测试</div>
                            <div class="wts-ctrl">
                                <div class="wts-grid-2" style="margin-bottom:10px;">
                                    <div><label class="wts-sublabel">发件人邮箱</label><input type="email" name="smtp_from_email" class="text" value="<?php echo wiadmin_h($rawSettings['smtp_from_email'] ?? ''); ?>" placeholder="留空同 SMTP 账号"></div>
                                    <div><label class="wts-sublabel">发件人昵称</label><input type="text" name="smtp_from_name" class="text" value="<?php echo wiadmin_h($rawSettings['smtp_from_name'] ?? ''); ?>" placeholder="<?php echo wiadmin_h($options->title); ?>"></div>
                                </div>
                                <div class="wts-btn-row">
                                    <input type="email" id="wtsTestMailTo" class="text" style="max-width:260px;" value="<?php echo wiadmin_h($rawSettings['notify_admin_email'] ?? ''); ?>" placeholder="测试收件邮箱（留空发往站长邮箱）">
                                    <button type="button" class="wi-btn wi-btn-s" id="wtsTestMailBtn">发送测试邮件</button>
                                </div>
                                <div id="wtsTestMailOut" class="wts-inline-msg" hidden></div>
                            </div>
                        </div>

                    <?php elseif ($activeTab === 'optimize'): ?>
                        <div class="wts-panel-head">
                            <h4>网站优化</h4>
                            <p>面向 Typecho 1.3.0 + WiBlog 的性能与纯净度优化开关。</p>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">菜单树内存缓存</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('opt_menu_cache', !empty($opts['opt_menu_cache']), '缓存前台 5 个位置菜单树（3600 秒，保存菜单自动清除）'); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">上传图片 MD5 重命名</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('opt_upload_md5_rename', !empty($opts['opt_upload_md5_rename']), '编辑器上传图片自动按 MD5 命名，避免中文路径异常'); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">精简前台 Head 标签</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('opt_clean_head', !empty($opts['opt_clean_head']), '清理 pingback / RSD / wlwmanifest 等冗余元标签'); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">隐藏 XML-RPC 声明</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('opt_disable_xmlrpc', !empty($opts['opt_disable_xmlrpc']), '关闭 XML-RPC 头信息暴露，降低扫描风险'); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">Speculation Rules 预渲染</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('opt_speculation_rules', !empty($opts['opt_speculation_rules']), '为现代浏览器输出智能预取/预渲染规则加速内页跳转'); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">正文图片延迟加载</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('opt_lazy_content_img', !empty($opts['opt_lazy_content_img']), '为文章正文非首图自动注入 loading="lazy" decoding="async"'); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">隐藏前台顶栏管理快捷项</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('opt_hide_frontend_admin_links', !empty($opts['opt_hide_frontend_admin_links']), '登录态在前台用户下拉菜单中隐藏后台管理入口'); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">统一 WiBlog 品牌标识</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('opt_strip_typecho_brand', !empty($opts['opt_strip_typecho_brand']), '统一前台与后台可见标识为 WiBlog'); ?></div>
                        </div>

                    <?php elseif ($activeTab === 'van_enhance'): ?>
                        <?php $ve = is_array($opts['van_enhance'] ?? null) ? $opts['van_enhance'] : []; ?>
                        <div class="wts-panel-head">
                            <h4>Van 扩展增强</h4>
                            <p>复刻 Van 子主题全部站长实用增强开关；全部默认关闭，关闭状态下前台 0 字节额外加载。</p>
                        </div>

                        <div class="wts-field">
                            <div class="wts-label">LOGO 扫光动效</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('ve_logo_shine', !empty($ve['logo_shine']), '启用顶栏站点 LOGO 斜向光带扫光效果'); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">导航栏 VIP 胶囊按钮</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('ve_header_vip_btn', !empty($ve['header_vip_btn']), '在顶栏右侧展示快捷 VIP 入口胶囊按钮', 'data-wts-ctrl="ve_header_vip_btn"'); ?></div>
                        </div>
                        <div class="wts-field" data-wts-dep="ve_header_vip_btn=1">
                            <div class="wts-label">VIP 按钮跳转地址</div>
                            <div class="wts-ctrl"><input type="text" name="ve_header_vip_url" class="text" value="<?php echo wiadmin_h($ve['header_vip_url'] ?? '/vip-prices'); ?>" placeholder="/vip-prices"></div>
                        </div>

                        <div class="wts-field">
                            <div class="wts-label">全新插画弹窗公告</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('ve_illust_popup', !empty($ve['illust_popup']), '启用顶部破框插画风格全站公告弹窗（24 小时频控）', 'data-wts-ctrl="ve_illust_popup"'); ?></div>
                        </div>
                        <div class="wts-field" data-wts-dep="ve_illust_popup=1">
                            <div class="wts-label">弹窗顶部插画图片</div>
                            <div class="wts-ctrl"><?php echo $tsUpload('ve_illust_popup_img', (string) ($ve['illust_popup_img'] ?? '')); ?></div>
                        </div>
                        <div class="wts-field" data-wts-dep="ve_illust_popup=1">
                            <div class="wts-label">弹窗标题</div>
                            <div class="wts-ctrl"><input type="text" name="ve_illust_popup_title" class="text" value="<?php echo wiadmin_h($ve['illust_popup_title'] ?? ''); ?>" placeholder="欢迎访问本站"></div>
                        </div>
                        <div class="wts-field" data-wts-dep="ve_illust_popup=1">
                            <div class="wts-label">弹窗正文（支持基础 HTML）</div>
                            <div class="wts-ctrl"><textarea name="ve_illust_popup_html" class="text" rows="4" placeholder="<p>欢迎访问，按 Ctrl+D 收藏本站！</p>"><?php echo wiadmin_h($ve['illust_popup_html'] ?? ''); ?></textarea></div>
                        </div>

                        <div class="wts-field">
                            <div class="wts-label">复制弹窗版权提示</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('ve_copy_notice', !empty($ve['copy_notice']), '用户复制文章内容后弹出零依赖原生版权轻提示', 'data-wts-ctrl="ve_copy_notice"'); ?></div>
                        </div>
                        <div class="wts-field" data-wts-dep="ve_copy_notice=1">
                            <div class="wts-label">版权提示文案与触发字数</div>
                            <div class="wts-ctrl wts-grid-2">
                                <div><label class="wts-sublabel">提示文案</label><input type="text" name="ve_copy_notice_text" class="text" value="<?php echo wiadmin_h($ve['copy_notice_text'] ?? ''); ?>"></div>
                                <div><label class="wts-sublabel">最小触发字符数</label><input type="number" name="ve_copy_notice_min_len" class="text" min="1" max="500" value="<?php echo (int) ($ve['copy_notice_min_len'] ?? 20); ?>"></div>
                            </div>
                        </div>

                        <div class="wts-field">
                            <div class="wts-label">TAG 页标题 SEO 后缀</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('ve_tag_title_suffix_on', !empty($ve['tag_title_suffix_on']), '在标签归档页 <title> 标签名后拼接自定义后缀', 'data-wts-ctrl="ve_tag_title_suffix_on"'); ?></div>
                        </div>
                        <div class="wts-field" data-wts-dep="ve_tag_title_suffix_on=1">
                            <div class="wts-label">标签后缀变量</div>
                            <div class="wts-ctrl"><input type="text" name="ve_tag_title_suffix" class="text" value="<?php echo wiadmin_h($ve['tag_title_suffix'] ?? ''); ?>" placeholder="例如：_WiBlog"></div>
                        </div>

                        <div class="wts-field">
                            <div class="wts-label">标签页失焦动态标题</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('ve_leave_title_on', !empty($ve['leave_title_on']), '访客切换至其他浏览器标签页时动态变更标题提示', 'data-wts-ctrl="ve_leave_title_on"'); ?></div>
                        </div>
                        <div class="wts-field" data-wts-dep="ve_leave_title_on=1">
                            <div class="wts-label">失焦提示标题内容</div>
                            <div class="wts-ctrl"><input type="text" name="ve_leave_title_text" class="text" value="<?php echo wiadmin_h($ve['leave_title_text'] ?? ''); ?>" placeholder="还在等你呢，快回来看看"></div>
                        </div>

                        <div class="wts-field">
                            <div class="wts-label">随机增加文章阅读量</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('ve_random_views_on', !empty($ve['random_views_on']), '单次阅读在 1~上限 间随机累加阅读量（替代固定 +1）', 'data-wts-ctrl="ve_random_views_on"'); ?></div>
                        </div>
                        <div class="wts-field" data-wts-dep="ve_random_views_on=1">
                            <div class="wts-label">单次随机增量上限</div>
                            <div class="wts-ctrl"><input type="number" name="ve_random_views_max" class="text" style="max-width:160px;" min="1" max="500" value="<?php echo (int) ($ve['random_views_max'] ?? 20); ?>"></div>
                        </div>

                        <div class="wts-field">
                            <div class="wts-label">发文与删文自动化</div>
                            <div class="wts-ctrl" style="display:flex;flex-direction:column;gap:10px;">
                                <?php echo $tsSwitch('ve_auto_tag_on_publish', !empty($ve['auto_tag_on_publish']), '自动添加标签：发布文章时扫描正文并自动关联已有标签（每次最多 6 个）'); ?>
                                <?php echo $tsSwitch('ve_delete_post_media', !empty($ve['delete_post_media']), '删除文章同步清理附件：删除文章时一并删除挂载的图片附件文件'); ?>
                            </div>
                        </div>

                        <div class="wts-field">
                            <div class="wts-label">右下角实时动态 / 交易弹幕</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('ve_barrage_on', !empty($ve['barrage_on']), '在桌面端右下角轮播展示近期交易或评论动态（含 3 分钟共享缓存）', 'data-wts-ctrl="ve_barrage_on"'); ?></div>
                        </div>
                        <div class="wts-field" data-wts-dep="ve_barrage_on=1">
                            <div class="wts-label">弹幕行数与背景色</div>
                            <div class="wts-ctrl wts-grid-2">
                                <div><label class="wts-sublabel">同时显示行数（1-8）</label><input type="number" name="ve_barrage_max_rows" class="text" min="1" max="8" value="<?php echo (int) ($ve['barrage_max_rows'] ?? 3); ?>"></div>
                                <div><label class="wts-sublabel">胶囊背景色（支持 rgba / hex）</label><input type="text" name="ve_barrage_bg_color" class="text" value="<?php echo wiadmin_h($ve['barrage_bg_color'] ?? 'rgba(15,23,42,0.72)'); ?>"></div>
                            </div>
                        </div>

                        <div class="wts-field">
                            <div class="wts-label">正文外链安全跳转（/go-link）</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('ve_go_link_on', !empty($ve['go_link_on']), '非白名单外链自动重写为 HMAC 签名安全中转页，防止恶意跳转与 XSS', 'data-wts-ctrl="ve_go_link_on"'); ?></div>
                        </div>
                        <div class="wts-field" data-wts-dep="ve_go_link_on=1">
                            <div class="wts-label">外链直通白名单域名</div>
                            <div class="wts-ctrl">
                                <textarea name="ve_go_link_whitelist" class="text wts-code" rows="4" placeholder="每行一个域名，无需 http:// 前缀，例如：&#10;example.com&#10;github.com"><?php echo wiadmin_h($ve['go_link_whitelist'] ?? ''); ?></textarea>
                                <p class="wts-desc">顶级域名自动放行其所有子域名；本站域名始终自动放行。</p>
                            </div>
                        </div>

                        <div class="wts-field">
                            <div class="wts-label">底部悬浮胶囊宣传条</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('ve_footer_promo_on', !empty($ve['footer_promo_on']), '在桌面端视口底部居中显示悬浮宣传横条（支持单次关闭）', 'data-wts-ctrl="ve_footer_promo_on"'); ?></div>
                        </div>
                        <div class="wts-field" data-wts-dep="ve_footer_promo_on=1">
                            <div class="wts-label">底部宣传条详细配置</div>
                            <div class="wts-ctrl">
                                <div style="margin-bottom:10px;"><?php echo $tsSwitch('ve_footer_promo_single', !empty($ve['footer_promo_single']), '同时在文章详情页显示（关闭则仅在首页/归档页显示）'); ?></div>
                                <div class="wts-grid-2" style="margin-bottom:10px;">
                                    <div><label class="wts-sublabel">左侧徽章标签</label><input type="text" name="ve_footer_promo_tag" class="text" value="<?php echo wiadmin_h($ve['footer_promo_tag'] ?? 'NEW'); ?>" placeholder="NEW"></div>
                                    <div><label class="wts-sublabel">右侧按钮文案</label><input type="text" name="ve_footer_promo_btn" class="text" value="<?php echo wiadmin_h($ve['footer_promo_btn'] ?? '查看详情'); ?>" placeholder="查看详情"></div>
                                </div>
                                <div class="wts-grid-2">
                                    <div><label class="wts-sublabel">宣传标题文案</label><input type="text" name="ve_footer_promo_title" class="text" value="<?php echo wiadmin_h($ve['footer_promo_title'] ?? ''); ?>" placeholder="新版本上线，限时活动开启~"></div>
                                    <div><label class="wts-sublabel">跳转链接</label><input type="text" name="ve_footer_promo_url" class="text" value="<?php echo wiadmin_h($ve['footer_promo_url'] ?? ''); ?>" placeholder="/vip-prices 或 https://..."></div>
                                </div>
                            </div>
                        </div>

                    <?php elseif ($activeTab === 'van_protect'): ?>
                        <?php $vp = is_array($opts['van_protect'] ?? null) ? $opts['van_protect'] : []; ?>
                        <div class="wts-panel-head">
                            <h4>网站防复制保护（12 项细粒度规则）</h4>
                            <p>采用单一精确键盘/指针拦截器，杜绝误伤正常输入与分屏缩放；全部规则默认关闭。</p>
                        </div>
                        <?php
                        $protectItems = [
                            'disable_right_click' => ['禁止鼠标右键单击', '拦截页面 contextmenu 菜单'],
                            'disable_select_text' => ['禁止鼠标选择文本', '对正文区域启用 user-select:none 与 selectstart 拦截'],
                            'disable_drag_image'  => ['禁止鼠标拖动图片', '拦截图片 dragstart 防止直接拖拽另存'],
                            'disable_devtools'    => ['禁止开发者工具快捷键', '拦截 F12 与 Ctrl/Cmd+Shift+I/J/C（绝不强制跳空白页）'],
                            'disable_print'       => ['禁止打印当前页面', '注入 @media print 隐藏规则并拦截 Ctrl/Cmd+P'],
                            'disable_view_source' => ['禁止查看源代码', '精准拦截 Ctrl/Cmd+U 组合键'],
                            'disable_save_page'   => ['禁止保存当前页面', '精准拦截 Ctrl/Cmd+S 组合键'],
                            'disable_select_all'  => ['禁止全选页面内容', '精准拦截非输入框内的 Ctrl/Cmd+A'],
                            'disable_copy'        => ['禁止复制快捷键', '精准拦截非输入框内的 Ctrl/Cmd+C'],
                            'disable_cut'         => ['禁止剪切快捷键', '精准拦截非输入框内的 Ctrl/Cmd+X'],
                            'exempt_admin'        => ['豁免管理员', '管理员登录态自动跳过上述全部防复制限制（建议保持开启）'],
                            'exempt_logged_in'    => ['豁免所有已登录会员', '任意已登录用户自动跳过上述全部防复制限制'],
                        ];
                        foreach ($protectItems as $pk => $pm):
                        ?>
                            <div class="wts-field">
                                <div class="wts-label"><?php echo wiadmin_h($pm[0]); ?></div>
                                <div class="wts-ctrl"><?php echo $tsSwitch('vp_' . $pk, !empty($vp[$pk]), $pm[1]); ?></div>
                            </div>
                        <?php endforeach; ?>

                    <?php elseif ($activeTab === 'van_beautify'): ?>
                        <?php $vb = is_array($opts['van_beautify'] ?? null) ? $opts['van_beautify'] : []; ?>
                        <div class="wts-panel-head">
                            <h4>特效美化（零外部 CDN · 纯原生 Canvas/CSS）</h4>
                            <p>全部视觉特效均尊重系统 prefers-reduced-motion 减弱动态偏好，全关时前台零脚本开销。</p>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">自定义鼠标指针</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('vb_custom_cursor', !empty($vb['custom_cursor']), '启用桌面端自定义默认光标与链接悬停光标', 'data-wts-ctrl="vb_custom_cursor"'); ?></div>
                        </div>
                        <div class="wts-field" data-wts-dep="vb_custom_cursor=1">
                            <div class="wts-label">普通指针图片（.cur / .png）</div>
                            <div class="wts-ctrl"><?php echo $tsUpload('vb_cursor_default_url', (string) ($vb['cursor_default_url'] ?? '')); ?></div>
                        </div>
                        <div class="wts-field" data-wts-dep="vb_custom_cursor=1">
                            <div class="wts-label">链接悬停指针图片（.cur / .png）</div>
                            <div class="wts-ctrl"><?php echo $tsUpload('vb_cursor_hover_url', (string) ($vb['cursor_hover_url'] ?? '')); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">鼠标双环跟随特效</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('vb_mouse_follow', !empty($vb['mouse_follow']), '仅在桌面精细指针设备显示平滑双圆环跟随光点'); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">鼠标点击粒子烟花</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('vb_click_boom', !empty($vb['click_boom']), '点击页面触发原生 Canvas 彩色粒子烟花'); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">鼠标点击飘落红心</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('vb_click_love', !empty($vb['click_love']), '点击页面生成随机色彩上浮淡出爱心（同屏粒子数限流）'); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">全站樱花飘落动画</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('vb_cherry_fall', !empty($vb['cherry_fall']), '原生 Canvas 自绘 3D 旋转花瓣飘落，零第三方图床外链'); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">彩色滚动条美化</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('vb_custom_scrollbar', !empty($vb['custom_scrollbar']), 'PC 端斜纹渐变滚动条，同步兼容 Firefox scrollbar-color'); ?></div>
                        </div>
                        <div class="wts-field">
                            <div class="wts-label">文字输入礼花特效</div>
                            <div class="wts-ctrl"><?php echo $tsSwitch('vb_text_input_boom', !empty($vb['text_input_boom']), '文章页/独立页评论框打字时触发微粒礼花与轻震动'); ?></div>
                        </div>

                    <?php elseif ($activeTab === 'van_pages'): ?>
                        <?php
                        $vpg = is_array($opts['van_pages'] ?? null) ? $opts['van_pages'] : [];
                        $v2h = is_array($vpg['vip2_hero'] ?? null) ? $vpg['vip2_hero'] : [];
                        $repJson = static function ($arr): string {
                            return wiadmin_h(json_encode(is_array($arr) ? array_values($arr) : [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        };
                        ?>
                        <div class="wts-panel-head">
                            <h4>扩展独立页面设置（5 套自定义页面模板）</h4>
                            <p>新建独立页面时在右侧「自定义模板」中选择对应模板（网站公告 / QQ 群联盟 / 联系客服 / ①号 VIP / ②号 VIP）即可生效。</p>
                        </div>

                        <details class="wts-section-box" open>
                            <summary>1. 网站公告时间轴页（page-notice.php）</summary>
                            <div class="wts-field">
                                <div class="wts-label">显示顶部封面横幅</div>
                                <div class="wts-ctrl"><?php echo $tsSwitch('vpg_notice_head_on', !empty($vpg['notice_head_on']), '开启则展示顶部封面与副标题', 'data-wts-ctrl="vpg_notice_head_on"'); ?></div>
                            </div>
                            <div class="wts-field" data-wts-dep="vpg_notice_head_on=1">
                                <div class="wts-label">头部背景图</div>
                                <div class="wts-ctrl"><?php echo $tsUpload('vpg_notice_head_bg', (string) ($vpg['notice_head_bg'] ?? '')); ?></div>
                            </div>
                            <div class="wts-field" data-wts-dep="vpg_notice_head_on=1">
                                <div class="wts-label">头部副标题</div>
                                <div class="wts-ctrl"><input type="text" name="vpg_notice_head_subtitle" class="text" value="<?php echo wiadmin_h($vpg['notice_head_subtitle'] ?? ''); ?>"></div>
                            </div>
                            <div class="wts-field">
                                <div class="wts-label">公告时间轴条目</div>
                                <div class="wts-ctrl" data-wts-rep="notice_items" data-wts-rep-max="50" data-wts-rep-schema='[{"k":"title","label":"公告标题","type":"text"},{"k":"date","label":"发布日期","type":"date"},{"k":"content","label":"公告正文（支持 HTML）","type":"textarea"}]'>
                                    <input type="hidden" name="vpg_notice_items_json" value="<?php echo $repJson($vpg['notice_items'] ?? []); ?>">
                                    <div class="wts-repeater"></div>
                                    <button type="button" class="wi-btn wi-btn-s" data-rep-add>+ 添加公告</button>
                                </div>
                            </div>
                        </details>

                        <details class="wts-section-box">
                            <summary>2. QQ 群联盟页（page-qqgroup.php）</summary>
                            <div class="wts-field">
                                <div class="wts-label">显示顶部封面横幅</div>
                                <div class="wts-ctrl"><?php echo $tsSwitch('vpg_qq_head_on', !empty($vpg['qq_head_on']), '开启则展示顶部封面与副标题', 'data-wts-ctrl="vpg_qq_head_on"'); ?></div>
                            </div>
                            <div class="wts-field" data-wts-dep="vpg_qq_head_on=1">
                                <div class="wts-label">头部背景图</div>
                                <div class="wts-ctrl"><?php echo $tsUpload('vpg_qq_head_bg', (string) ($vpg['qq_head_bg'] ?? '')); ?></div>
                            </div>
                            <div class="wts-field" data-wts-dep="vpg_qq_head_on=1">
                                <div class="wts-label">头部副标题</div>
                                <div class="wts-ctrl"><input type="text" name="vpg_qq_head_subtitle" class="text" value="<?php echo wiadmin_h($vpg['qq_head_subtitle'] ?? ''); ?>"></div>
                            </div>
                            <div class="wts-field">
                                <div class="wts-label">QQ 群卡片列表</div>
                                <div class="wts-ctrl" data-wts-rep="qq_groups" data-wts-rep-max="30" data-wts-rep-schema='[{"k":"title","label":"群标题","type":"text"},{"k":"num","label":"群号码","type":"text"},{"k":"people","label":"群人数","type":"text"},{"k":"href","label":"一键加群链接","type":"text"},{"k":"img","label":"群封面图片 URL","type":"text"}]'>
                                    <input type="hidden" name="vpg_qq_groups_json" value="<?php echo $repJson($vpg['qq_groups'] ?? []); ?>">
                                    <div class="wts-repeater"></div>
                                    <button type="button" class="wi-btn wi-btn-s" data-rep-add>+ 添加 QQ 群</button>
                                </div>
                            </div>
                            <div class="wts-field">
                                <div class="wts-label">底部申请条件说明</div>
                                <div class="wts-ctrl" data-wts-rep="qq_footer_notes" data-wts-rep-max="10" data-wts-rep-schema='[{"k":"title","label":"说明标题","type":"text"},{"k":"text","label":"说明正文（支持 HTML）","type":"textarea"}]'>
                                    <input type="hidden" name="vpg_qq_footer_notes_json" value="<?php echo $repJson($vpg['qq_footer_notes'] ?? []); ?>">
                                    <div class="wts-repeater"></div>
                                    <button type="button" class="wi-btn wi-btn-s" data-rep-add>+ 添加底部说明</button>
                                </div>
                            </div>
                        </details>

                        <details class="wts-section-box">
                            <summary>3. 联系客服页（page-service.php）</summary>
                            <div class="wts-field">
                                <div class="wts-label">顶部封面背景图</div>
                                <div class="wts-ctrl"><?php echo $tsUpload('vpg_service_bg', (string) ($vpg['service_bg'] ?? '')); ?></div>
                            </div>
                            <div class="wts-field">
                                <div class="wts-label">顶部标语与简介</div>
                                <div class="wts-ctrl wts-grid-2">
                                    <div><label class="wts-sublabel">主标语</label><input type="text" name="vpg_service_title" class="text" value="<?php echo wiadmin_h($vpg['service_title'] ?? ''); ?>" placeholder="心之所向 素履以往"></div>
                                    <div><label class="wts-sublabel">副简介</label><input type="text" name="vpg_service_subtitle" class="text" value="<?php echo wiadmin_h($vpg['service_subtitle'] ?? ''); ?>"></div>
                                </div>
                            </div>
                            <div class="wts-field">
                                <div class="wts-label">销售客服区标题</div>
                                <div class="wts-ctrl"><input type="text" name="vpg_service_sales_title" class="text" value="<?php echo wiadmin_h($vpg['service_sales_title'] ?? '销售与售后咨询'); ?>"></div>
                            </div>
                            <div class="wts-field">
                                <div class="wts-label">销售客服列表</div>
                                <div class="wts-ctrl" data-wts-rep="service_sales_list" data-wts-rep-max="20" data-wts-rep-schema='[{"k":"name","label":"昵称","type":"text"},{"k":"qq","label":"QQ 号","type":"text"},{"k":"wx","label":"微信号","type":"text"},{"k":"business","label":"负责业务","type":"text"}]'>
                                    <input type="hidden" name="vpg_service_sales_list_json" value="<?php echo $repJson($vpg['service_sales_list'] ?? []); ?>">
                                    <div class="wts-repeater"></div>
                                    <button type="button" class="wi-btn wi-btn-s" data-rep-add>+ 添加销售客服</button>
                                </div>
                            </div>
                            <div class="wts-field">
                                <div class="wts-label">商务合作区标题</div>
                                <div class="wts-ctrl"><input type="text" name="vpg_service_biz_title" class="text" value="<?php echo wiadmin_h($vpg['service_biz_title'] ?? '商务与合作咨询'); ?>"></div>
                            </div>
                            <div class="wts-field">
                                <div class="wts-label">商务合作列表</div>
                                <div class="wts-ctrl" data-wts-rep="service_biz_list" data-wts-rep-max="20" data-wts-rep-schema='[{"k":"name","label":"昵称","type":"text"},{"k":"qq","label":"QQ 号","type":"text"},{"k":"wx","label":"微信号","type":"text"},{"k":"business","label":"负责业务","type":"text"}]'>
                                    <input type="hidden" name="vpg_service_biz_list_json" value="<?php echo $repJson($vpg['service_biz_list'] ?? []); ?>">
                                    <div class="wts-repeater"></div>
                                    <button type="button" class="wi-btn wi-btn-s" data-rep-add>+ 添加商务客服</button>
                                </div>
                            </div>
                        </details>

                        <details class="wts-section-box">
                            <summary>4. ①号会员介绍页（page-vip-one.php）</summary>
                            <div class="wts-field">
                                <div class="wts-label">顶部背景图</div>
                                <div class="wts-ctrl"><?php echo $tsUpload('vpg_vip1_bg', (string) ($vpg['vip1_bg'] ?? '')); ?></div>
                            </div>
                            <div class="wts-field">
                                <div class="wts-label">顶部卖点条</div>
                                <div class="wts-ctrl" data-wts-rep="vip1_highlights" data-wts-rep-max="8" data-wts-rep-schema='[{"k":"icon","label":"图标标识","type":"text"},{"k":"title","label":"卖点文案","type":"text"}]'>
                                    <input type="hidden" name="vpg_vip1_highlights_json" value="<?php echo $repJson($vpg['vip1_highlights'] ?? []); ?>">
                                    <div class="wts-repeater"></div>
                                    <button type="button" class="wi-btn wi-btn-s" data-rep-add>+ 添加顶部卖点</button>
                                </div>
                            </div>
                            <div class="wts-field">
                                <div class="wts-label">套餐卡片（最多 2 档）</div>
                                <div class="wts-ctrl" data-wts-rep="vip1_plans" data-wts-rep-max="2" data-wts-rep-schema='[{"k":"title","label":"套餐标题","type":"text"},{"k":"price","label":"价格文案（支持 strong/em）","type":"text"},{"k":"desc","label":"套餐简介","type":"text"},{"k":"button_title","label":"按钮文字","type":"text"},{"k":"button_link","label":"按钮链接","type":"text"},{"k":"privilege_title","label":"权益标题","type":"text"},{"k":"privilege_desc","label":"权益清单 HTML（<li>...</li>）","type":"textarea"}]'>
                                    <input type="hidden" name="vpg_vip1_plans_json" value="<?php echo $repJson($vpg['vip1_plans'] ?? []); ?>">
                                    <div class="wts-repeater"></div>
                                    <button type="button" class="wi-btn wi-btn-s" data-rep-add>+ 添加套餐</button>
                                </div>
                            </div>
                            <div class="wts-field">
                                <div class="wts-label">特权区标题与简介</div>
                                <div class="wts-ctrl wts-grid-2">
                                    <div><label class="wts-sublabel">主标题</label><input type="text" name="vpg_vip1_perks_title" class="text" value="<?php echo wiadmin_h($vpg['vip1_perks_title'] ?? '会员尊享特权'); ?>"></div>
                                    <div><label class="wts-sublabel">简介</label><input type="text" name="vpg_vip1_perks_desc" class="text" value="<?php echo wiadmin_h($vpg['vip1_perks_desc'] ?? ''); ?>"></div>
                                </div>
                            </div>
                            <div class="wts-field">
                                <div class="wts-label">特权卡片列表</div>
                                <div class="wts-ctrl" data-wts-rep="vip1_perks" data-wts-rep-max="12" data-wts-rep-schema='[{"k":"title","label":"特权标题","type":"text"},{"k":"desc","label":"特权说明","type":"text"},{"k":"img","label":"图标 URL（建议 52x52）","type":"text"}]'>
                                    <input type="hidden" name="vpg_vip1_perks_json" value="<?php echo $repJson($vpg['vip1_perks'] ?? []); ?>">
                                    <div class="wts-repeater"></div>
                                    <button type="button" class="wi-btn wi-btn-s" data-rep-add>+ 添加特权项</button>
                                </div>
                            </div>
                            <div class="wts-field">
                                <div class="wts-label">FAQ 标题与问答列表</div>
                                <div class="wts-ctrl">
                                    <div class="wts-grid-2" style="margin-bottom:10px;">
                                        <div><label class="wts-sublabel">FAQ 主标题</label><input type="text" name="vpg_vip1_faq_title" class="text" value="<?php echo wiadmin_h($vpg['vip1_faq_title'] ?? '常见问题'); ?>"></div>
                                        <div><label class="wts-sublabel">FAQ 副标题</label><input type="text" name="vpg_vip1_faq_desc" class="text" value="<?php echo wiadmin_h($vpg['vip1_faq_desc'] ?? ''); ?>"></div>
                                    </div>
                                    <div data-wts-rep="vip1_faqs" data-wts-rep-max="20" data-wts-rep-schema='[{"k":"title","label":"问题","type":"text"},{"k":"desc","label":"回答","type":"textarea"}]'>
                                        <input type="hidden" name="vpg_vip1_faqs_json" value="<?php echo $repJson($vpg['vip1_faqs'] ?? []); ?>">
                                        <div class="wts-repeater"></div>
                                        <button type="button" class="wi-btn wi-btn-s" data-rep-add>+ 添加问答</button>
                                    </div>
                                </div>
                            </div>
                        </details>

                        <details class="wts-section-box">
                            <summary>5. ②号会员介绍页（page-vip-two.php）</summary>
                            <div class="wts-field">
                                <div class="wts-label">Hero 顶部背景与右侧配图</div>
                                <div class="wts-ctrl">
                                    <label class="wts-sublabel">背景图</label><?php echo $tsUpload('vpg_vip2_bg', (string) ($vpg['vip2_bg'] ?? '')); ?>
                                    <label class="wts-sublabel" style="margin-top:8px;">右侧配图</label><?php echo $tsUpload('vpg_vip2_hero_img', (string) ($vpg['vip2_hero_img'] ?? '')); ?>
                                </div>
                            </div>
                            <div class="wts-field">
                                <div class="wts-label">Hero 文案与双按钮</div>
                                <div class="wts-ctrl">
                                    <div class="wts-grid-2" style="margin-bottom:8px;">
                                        <div><label class="wts-sublabel">顶部导语</label><input type="text" name="vpg_vip2_hero_brief" class="text" value="<?php echo wiadmin_h($v2h['brief'] ?? ''); ?>"></div>
                                        <div><label class="wts-sublabel">描述文案</label><input type="text" name="vpg_vip2_hero_desc" class="text" value="<?php echo wiadmin_h($v2h['desc'] ?? ''); ?>"></div>
                                        <div><label class="wts-sublabel">主标题前段</label><input type="text" name="vpg_vip2_hero_title_one" class="text" value="<?php echo wiadmin_h($v2h['title_one'] ?? ''); ?>" placeholder="VIP会员"></div>
                                        <div><label class="wts-sublabel">主标题高亮段</label><input type="text" name="vpg_vip2_hero_title_two" class="text" value="<?php echo wiadmin_h($v2h['title_two'] ?? ''); ?>" placeholder="专属特权"></div>
                                        <div><label class="wts-sublabel">主按钮文字</label><input type="text" name="vpg_vip2_hero_btn1_title" class="text" value="<?php echo wiadmin_h($v2h['btn1_title'] ?? '开通会员'); ?>"></div>
                                        <div><label class="wts-sublabel">主按钮链接</label><input type="text" name="vpg_vip2_hero_btn1_url" class="text" value="<?php echo wiadmin_h($v2h['btn1_url'] ?? '/vip-prices'); ?>"></div>
                                        <div><label class="wts-sublabel">次按钮文字</label><input type="text" name="vpg_vip2_hero_btn2_title" class="text" value="<?php echo wiadmin_h($v2h['btn2_title'] ?? '联系客服'); ?>"></div>
                                        <div><label class="wts-sublabel">次按钮链接</label><input type="text" name="vpg_vip2_hero_btn2_url" class="text" value="<?php echo wiadmin_h($v2h['btn2_url'] ?? ''); ?>"></div>
                                    </div>
                                </div>
                            </div>
                            <div class="wts-field">
                                <div class="wts-label">价目区标题与套餐（最多 4 档）</div>
                                <div class="wts-ctrl">
                                    <div class="wts-grid-2" style="margin-bottom:10px;">
                                        <div><label class="wts-sublabel">价目标题</label><input type="text" name="vpg_vip2_plans_title" class="text" value="<?php echo wiadmin_h($vpg['vip2_plans_title'] ?? '会员价格'); ?>"></div>
                                        <div><label class="wts-sublabel">价目简介</label><input type="text" name="vpg_vip2_plans_desc" class="text" value="<?php echo wiadmin_h($vpg['vip2_plans_desc'] ?? ''); ?>"></div>
                                    </div>
                                    <div data-wts-rep="vip2_plans" data-wts-rep-max="4" data-wts-rep-schema='[{"k":"title","label":"套餐名","type":"text"},{"k":"price","label":"价格","type":"text"},{"k":"button_title","label":"按钮名","type":"text"},{"k":"button_link","label":"按钮链接","type":"text"},{"k":"one_bg_color","label":"首渐变色(#hex)","type":"text"},{"k":"two_bg_color","label":"尾渐变色(#hex)","type":"text"},{"k":"privilege_desc","label":"特权清单 HTML（<li>...</li>）","type":"textarea"}]'>
                                        <input type="hidden" name="vpg_vip2_plans_json" value="<?php echo $repJson($vpg['vip2_plans'] ?? []); ?>">
                                        <div class="wts-repeater"></div>
                                        <button type="button" class="wi-btn wi-btn-s" data-rep-add>+ 添加套餐</button>
                                    </div>
                                </div>
                            </div>
                            <div class="wts-field">
                                <div class="wts-label">编号特权区</div>
                                <div class="wts-ctrl">
                                    <div class="wts-grid-2" style="margin-bottom:10px;">
                                        <div><label class="wts-sublabel">主标题</label><input type="text" name="vpg_vip2_perks_title" class="text" value="<?php echo wiadmin_h($vpg['vip2_perks_title'] ?? '会员尊享特权'); ?>"></div>
                                        <div><label class="wts-sublabel">简介</label><input type="text" name="vpg_vip2_perks_desc" class="text" value="<?php echo wiadmin_h($vpg['vip2_perks_desc'] ?? ''); ?>"></div>
                                    </div>
                                    <div data-wts-rep="vip2_perks" data-wts-rep-max="12" data-wts-rep-schema='[{"k":"number","label":"编号(如01)","type":"text"},{"k":"title","label":"标题","type":"text"},{"k":"desc","label":"描述","type":"text"},{"k":"img","label":"图标 URL","type":"text"}]'>
                                        <input type="hidden" name="vpg_vip2_perks_json" value="<?php echo $repJson($vpg['vip2_perks'] ?? []); ?>">
                                        <div class="wts-repeater"></div>
                                        <button type="button" class="wi-btn wi-btn-s" data-rep-add>+ 添加编号特权</button>
                                    </div>
                                </div>
                            </div>
                            <div class="wts-field">
                                <div class="wts-label">双栏 FAQ 与右侧特权说明</div>
                                <div class="wts-ctrl">
                                    <div class="wts-grid-2" style="margin-bottom:10px;">
                                        <div><label class="wts-sublabel">FAQ 标题</label><input type="text" name="vpg_vip2_faq_title" class="text" value="<?php echo wiadmin_h($vpg['vip2_faq_title'] ?? '常见问题'); ?>"></div>
                                        <div><label class="wts-sublabel">FAQ 副标题</label><input type="text" name="vpg_vip2_faq_desc" class="text" value="<?php echo wiadmin_h($vpg['vip2_faq_desc'] ?? ''); ?>"></div>
                                    </div>
                                    <div data-wts-rep="vip2_faqs" data-wts-rep-max="20" data-wts-rep-schema='[{"k":"title","label":"问题","type":"text"},{"k":"desc","label":"回答","type":"textarea"}]' style="margin-bottom:14px;">
                                        <input type="hidden" name="vpg_vip2_faqs_json" value="<?php echo $repJson($vpg['vip2_faqs'] ?? []); ?>">
                                        <div class="wts-repeater"></div>
                                        <button type="button" class="wi-btn wi-btn-s" data-rep-add>+ 添加 FAQ</button>
                                    </div>
                                    <div class="wts-grid-3" style="margin-bottom:10px;">
                                        <div><label class="wts-sublabel">右侧卡标题</label><input type="text" name="vpg_vip2_side_title" class="text" value="<?php echo wiadmin_h($vpg['vip2_side_title'] ?? '特权说明'); ?>"></div>
                                        <div><label class="wts-sublabel">右侧按钮名</label><input type="text" name="vpg_vip2_side_btn" class="text" value="<?php echo wiadmin_h($vpg['vip2_side_btn'] ?? '开通会员'); ?>"></div>
                                        <div><label class="wts-sublabel">右侧按钮链接</label><input type="text" name="vpg_vip2_side_url" class="text" value="<?php echo wiadmin_h($vpg['vip2_side_url'] ?? '/vip-prices'); ?>"></div>
                                    </div>
                                    <div data-wts-rep="vip2_side_items" data-wts-rep-max="12" data-wts-rep-schema='[{"k":"title","label":"权益要点文案","type":"text"}]'>
                                        <input type="hidden" name="vpg_vip2_side_items_json" value="<?php echo $repJson($vpg['vip2_side_items'] ?? []); ?>">
                                        <div class="wts-repeater"></div>
                                        <button type="button" class="wi-btn wi-btn-s" data-rep-add>+ 添加权益要点</button>
                                    </div>
                                </div>
                            </div>
                        </details>
                    <?php endif; ?>

                    <div class="wts-panel-foot">
                        <span class="wi-muted">保存后自动刷新全站数据缓存与 Nginx FastCGI 页面缓存。</span>
                        <button type="submit" class="wi-btn wi-btn-primary" id="wtsSubmitBtn">保存当前设置</button>
                    </div>
                </form>
            <?php endif; ?>
        </section>
    </div>
</div>

<div id="wtsToast" class="wts-toast" hidden role="status" aria-live="polite"></div>

<script>
window.WiThemeSettingsConfig = <?php echo json_encode($tsJsConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
</script>
<script src="<?php $options->pluginUrl('WiAdmin/assets/theme-settings.js?v=' . $jsVer); ?>"></script>

<?php include __DIR__ . '/_bottom.php'; ?>

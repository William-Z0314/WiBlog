<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

use Typecho\Db as TypechoDb;
use Typecho\Router;
use TypechoPlugin\WiAdmin\Db;

if (isset($user)) {
    $user->pass('administrator');
}

Db::ensureTables();

$db = Db::db();
$siteUrl = rtrim((string) $options->siteUrl, '/');
$indexUrl = (string) $options->index;

// 1. 默认 5 项文章侧边栏小工具兜底（与契约 §3.2 一致）
$fallbackSidebarDefaults = [
    ['id' => 'sb-toc-1', 'type' => 'sidebar_toc', 'enabled' => true, 'config' => ['title' => '文章目录', 'max_depth' => 3, 'sticky' => true]],
    ['id' => 'sb-author-1', 'type' => 'sidebar_author', 'enabled' => true, 'config' => ['title' => '作者信息', 'bio' => '', 'show_posts' => true, 'show_comments' => true, 'show_favs' => true, 'show_more_btn' => true]],
    ['id' => 'sb-posts-1', 'type' => 'sidebar_posts', 'enabled' => true, 'config' => ['title' => '同分类推荐', 'category_slug' => '', 'orderby' => 'date', 'count' => 5, 'show_thumb' => true]],
    ['id' => 'sb-cats-1', 'type' => 'sidebar_categories', 'enabled' => true, 'config' => ['title' => '内容分类', 'limit' => 10, 'show_count' => true, 'only_with_posts' => true]],
    ['id' => 'sb-rank-1', 'type' => 'sidebar_ranking', 'enabled' => false, 'config' => ['title' => '热门阅读榜', 'orderby' => 'views', 'count' => 6, 'show_metric' => true]],
];

// 2. 读取已发布态与草稿态
$publishedHome = Db::homeLayout(true);
$publishedSidebar = $fallbackSidebarDefaults;
if (method_exists(Db::class, 'sidebarWidgets')) {
    $publishedSidebar = Db::sidebarWidgets(true);
} else {
    $rawSb = (string) Db::setting('sidebar_widgets_json', '');
    $decSb = $rawSb !== '' ? json_decode($rawSb, true) : null;
    if (is_array($decSb) && !empty($decSb)) {
        $publishedSidebar = $decSb;
    }
}

$themeOptions = [];
if (method_exists(Db::class, 'themeOptions')) {
    $themeOptions = Db::themeOptions();
} else {
    $rawTo = (string) Db::setting('theme_options_json', '');
    $decTo = $rawTo !== '' ? json_decode($rawTo, true) : null;
    if (is_array($decTo)) {
        $themeOptions = $decTo;
    }
}

$draftHomeRaw = (string) Db::setting('home_layout_draft_json', '');
$draftSidebarRaw = (string) Db::setting('sidebar_widgets_draft_json', '');
$draftCssRaw = (string) Db::setting('custom_css_draft', '');
$draftMetaRaw = (string) Db::setting('customizer_draft_meta', '');

$draftMeta = $draftMetaRaw !== '' ? json_decode($draftMetaRaw, true) : null;
if (!is_array($draftMeta)) {
    $draftMeta = [];
}

$hasDraft = ($draftHomeRaw !== '' || $draftSidebarRaw !== '' || $draftCssRaw !== '' || !empty($draftMeta));

$activeHome = $publishedHome;
if ($draftHomeRaw !== '') {
    $dec = json_decode($draftHomeRaw, true);
    if (is_array($dec)) {
        $activeHome = $dec;
    }
}

$activeSidebar = $publishedSidebar;
if ($draftSidebarRaw !== '') {
    $dec = json_decode($draftSidebarRaw, true);
    if (is_array($dec)) {
        $activeSidebar = $dec;
    }
}

$publishedCss = (string) ($themeOptions['site_web_css'] ?? '');
$activeCss = $draftCssRaw !== '' ? $draftCssRaw : $publishedCss;

$draftIdentity = isset($draftMeta['identity']) && is_array($draftMeta['identity']) ? $draftMeta['identity'] : [];
$activeIdentity = [
    'title'              => (string) ($draftIdentity['title'] ?? (string) $options->title),
    'description'        => (string) ($draftIdentity['description'] ?? (string) $options->description),
    'primary_color'      => (string) ($draftIdentity['primary_color'] ?? ($themeOptions['primary_color'] ?? '')),
    'default_color_mode' => (string) ($draftIdentity['default_color_mode'] ?? ($themeOptions['default_color_mode'] ?? 'auto')),
    'site_width_ratio'   => (int) ($draftIdentity['site_width_ratio'] ?? ($themeOptions['site_width_ratio'] ?? (int) Db::setting('site_width_ratio', '75'))),
];
if (!in_array($activeIdentity['default_color_mode'], ['auto', 'light', 'dark'], true)) {
    $activeIdentity['default_color_mode'] = 'auto';
}
if (!in_array($activeIdentity['site_width_ratio'], [50, 60, 75, 85, 95], true)) {
    $activeIdentity['site_width_ratio'] = 75;
}

// 3. 计算预览 HMAC Token（兼容 Track 1 合并前后）
$uid = isset($user) ? (int) $user->uid : 0;
if (method_exists(Db::class, 'previewToken')) {
    $previewToken = (string) Db::previewToken($uid);
} else {
    $secKey = method_exists(Db::class, 'securityKey')
        ? (string) Db::securityKey()
        : ((string) Db::setting('site_security_key', '') ?: md5((string) $options->secret));
    $previewToken = hash_hmac('sha256', 'wi_preview|' . $uid . '|' . date('YmdH'), $secKey);
}

// 4. 读取分类、标签、优惠码与可预览页面列表（首页 + 最近 10 篇文章 + 分类页）
$categories = [];
$previewCategories = [];
try {
    $rows = $db->fetchAll(
        $db->select('mid', 'name', 'slug', 'count')
            ->from('table.metas')
            ->where('type = ?', 'category')
            ->order('order', TypechoDb::SORT_ASC)
            ->order('mid', TypechoDb::SORT_ASC)
    ) ?: [];
    foreach ($rows as $r) {
        $catItem = [
            'mid'   => (int) $r['mid'],
            'name'  => (string) $r['name'],
            'slug'  => (string) $r['slug'],
            'count' => (int) $r['count'],
        ];
        $categories[] = $catItem;
        if (count($previewCategories) < 15) {
            $catUrl = '';
            try {
                $catUrl = (string) Router::url('category', ['slug' => $catItem['slug'], 'mid' => $catItem['mid']], $indexUrl);
            } catch (\Throwable $e) {
                $catUrl = $siteUrl . '/category/' . rawurlencode($catItem['slug']) . '/';
            }
            $previewCategories[] = [
                'label' => $catItem['name'] . ' (' . $catItem['count'] . ')',
                'url'   => $catUrl,
                'kind'  => 'category',
            ];
        }
    }
} catch (\Throwable $e) {
}

$previewPosts = [];
try {
    $pRows = $db->fetchAll(
        $db->select('cid', 'title', 'slug', 'created')
            ->from('table.contents')
            ->where('type = ?', 'post')
            ->where('status = ?', 'publish')
            ->where('password IS NULL OR password = ?', '')
            ->order('created', TypechoDb::SORT_DESC)
            ->limit(10)
    ) ?: [];
    $postCids = [];
    foreach ($pRows as $pr) {
        $postCids[] = (int) $pr['cid'];
    }
    $catByCid = [];
    if (!empty($postCids)) {
        $relRows = $db->fetchAll(
            $db->select('table.relationships.cid', 'table.metas.slug')
                ->from('table.relationships')
                ->join('table.metas', 'table.relationships.mid = table.metas.mid')
                ->where('table.relationships.cid IN ?', $postCids)
                ->where('table.metas.type = ?', 'category')
        ) ?: [];
        foreach ($relRows as $rr) {
            $rcid = (int) $rr['cid'];
            if (!isset($catByCid[$rcid])) {
                $catByCid[$rcid] = (string) $rr['slug'];
            }
        }
    }
    foreach ($pRows as $pr) {
        $cid = (int) $pr['cid'];
        $created = (int) $pr['created'];
        $params = [
            'cid'      => $cid,
            'slug'     => (string) $pr['slug'],
            'category' => $catByCid[$cid] ?? 'default',
            'year'     => date('Y', $created),
            'month'    => date('m', $created),
            'day'      => date('d', $created),
        ];
        try {
            $pUrl = (string) Router::url('post', $params, $indexUrl);
        } catch (\Throwable $e) {
            $pUrl = $siteUrl . '/archives/' . $cid . '/';
        }
        $pTitle = trim((string) $pr['title']) !== '' ? (string) $pr['title'] : ('文章 #' . $cid);
        $previewPosts[] = [
            'cid'   => $cid,
            'label' => mb_substr($pTitle, 0, 36),
            'url'   => $pUrl,
            'kind'  => 'post',
        ];
    }
} catch (\Throwable $e) {
}

$tags = [];
try {
    $rows = $db->fetchAll(
        $db->select('mid', 'name', 'slug', 'count')
            ->from('table.metas')
            ->where('type = ?', 'tag')
            ->order('count', TypechoDb::SORT_DESC)
            ->order('mid', TypechoDb::SORT_ASC)
            ->limit(30)
    ) ?: [];
    foreach ($rows as $r) {
        $tags[] = [
            'mid'   => (int) $r['mid'],
            'name'  => (string) $r['name'],
            'slug'  => (string) $r['slug'],
            'count' => (int) $r['count'],
        ];
    }
} catch (\Throwable $e) {
}

$coupons = [];
try {
    foreach (Db::coupons(false, false) as $cp) {
        $coupons[] = [
            'id'       => (int) $cp['id'],
            'merchant' => (string) ($cp['merchant'] ?? ''),
            'title'    => (string) ($cp['title'] ?? ''),
            'enabled'  => !empty($cp['enabled']),
        ];
    }
} catch (\Throwable $e) {
}

$allHomeTypes = [
    'hero', 'recent_posts', 'category_showcase', 'slider',
    'categories', 'cms_posts', 'division', 'bg_banner',
    'activity', 'title_posts', 'stats', 'coupons',
    'shop_cdk_cards', 'shop_vip_cards',
];
$blockDefaults = [];
foreach ($allHomeTypes as $t) {
    $def = Db::defaultHomeBlockConfig($t);
    if (!empty($def)) {
        $blockDefaults[$t] = $def;
    }
}

$homeUrl = $siteUrl . '/';
$customizerConfig = [
    'homeLayout'        => $activeHome,
    'sidebarWidgets'    => $activeSidebar,
    'identity'          => $activeIdentity,
    'customCss'         => $activeCss,
    'hasDraft'          => $hasDraft,
    'draftUpdated'      => (int) ($draftMeta['updated'] ?? 0),
    'previewToken'      => $previewToken,
    'homeUrl'           => $homeUrl,
    'previewPosts'      => $previewPosts,
    'previewCategories' => $previewCategories,
    'categories'        => $categories,
    'tags'              => $tags,
    'coupons'           => $coupons,
    'blockDefaults'     => $blockDefaults,
    'draftUrl'          => $security->getIndex('/action/wiadmin?do=customizer-save-draft'),
    'publishUrl'        => $security->getIndex('/action/wiadmin?do=customizer-publish'),
    'discardUrl'        => $security->getIndex('/action/wiadmin?do=customizer-discard-draft'),
    'uploadUrl'         => $security->getIndex('/action/wiadmin?do=media-paste-upload'),
    'backUrl'           => \Utils\Helper::url('WiAdmin/panels/homepage.php'),
    'menusUrl'          => \Utils\Helper::url('WiAdmin/panels/menus.php'),
    'themeSettingsUrl'  => \Utils\Helper::url('WiAdmin/panels/theme-settings.php'),
];

$adminCssVer = is_file(dirname(__DIR__) . '/assets/admin.css') ? (string) @filemtime(dirname(__DIR__) . '/assets/admin.css') : Db::VERSION;
$studioCssVer = is_file(dirname(__DIR__) . '/assets/studio-builder.css') ? (string) @filemtime(dirname(__DIR__) . '/assets/studio-builder.css') : Db::VERSION;
$studioJsVer = is_file(dirname(__DIR__) . '/assets/studio-builder.js') ? (string) @filemtime(dirname(__DIR__) . '/assets/studio-builder.js') : Db::VERSION;
$czCssVer = is_file(dirname(__DIR__) . '/assets/customizer.css') ? (string) @filemtime(dirname(__DIR__) . '/assets/customizer.css') : Db::VERSION;
$czJsVer = is_file(dirname(__DIR__) . '/assets/customizer.js') ? (string) @filemtime(dirname(__DIR__) . '/assets/customizer.js') : Db::VERSION;

include __TYPECHO_ROOT_DIR__ . '/admin/header.php';
?>
<link rel="stylesheet" href="<?php $options->pluginUrl('WiAdmin/assets/admin.css?v=' . $adminCssVer); ?>">
<link rel="stylesheet" href="<?php $options->pluginUrl('WiAdmin/assets/studio-builder.css?v=' . $studioCssVer); ?>">
<link rel="stylesheet" href="<?php $options->pluginUrl('WiAdmin/assets/customizer.css?v=' . $czCssVer); ?>">

<div id="wiCustomizerApp" class="wi-cz-app">
    <!-- 左栏：可折叠可视化控制面板 -->
    <aside id="wiCzSidebar" class="wi-cz-sidebar" aria-label="可视化自定义控制面板">
        <header class="wi-cz-side-top">
            <div class="wi-cz-side-brand">
                <a class="wi-cz-back" href="<?php echo htmlspecialchars($customizerConfig['backUrl'], ENT_QUOTES, 'UTF-8'); ?>" title="返回运营中心">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
                    <span>退出</span>
                </a>
                <div class="wi-cz-brand-meta">
                    <h1>可视化自定义器</h1>
                    <span id="wiCzStatusBadge" class="wi-cz-status<?php echo $hasDraft ? ' is-draft' : ' is-clean'; ?>">
                        <?php echo $hasDraft ? '草稿未发布' : '已发布同步'; ?>
                    </span>
                </div>
            </div>
            <div class="wi-cz-side-actions">
                <button type="button" id="wiCzDraftBtn" class="wi-btn wi-btn-s" title="保存为草稿，仅管理员预览可见，不影响访客">保存草稿</button>
                <button type="button" id="wiCzDiscardBtn" class="wi-btn wi-btn-s wi-danger" title="丢弃未发布草稿，恢复已发布配置"<?php echo $hasDraft ? '' : ' hidden'; ?>>丢弃</button>
                <button type="button" id="wiCzPublishBtn" class="wi-btn wi-btn-primary wi-btn-s">发布生效</button>
            </div>
        </header>

        <!-- 4 分区切换栏 -->
        <nav class="wi-cz-nav" role="tablist" aria-label="自定义分区">
            <button type="button" class="wi-cz-nav-btn is-active" data-cz-section="home" role="tab" aria-selected="true">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                <span>首页模块</span>
            </button>
            <button type="button" class="wi-cz-nav-btn" data-cz-section="sidebar" role="tab" aria-selected="false">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M15 3v18"/></svg>
                <span>文章侧栏</span>
            </button>
            <button type="button" class="wi-cz-nav-btn" data-cz-section="identity" role="tab" aria-selected="false">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 8v4l2.5 2.5"/></svg>
                <span>站点身份</span>
            </button>
            <button type="button" class="wi-cz-nav-btn" data-cz-section="css" role="tab" aria-selected="false">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m8 7-5 5 5 5"/><path d="m16 7 5 5-5 5"/><path d="m13.5 5-3 14"/></svg>
                <span>附加 CSS</span>
            </button>
        </nav>

        <!-- 分区滚动容器 -->
        <div class="wi-cz-body">
            <!-- 分区 1：首页模块（12 块） -->
            <section class="wi-cz-pane is-active" data-cz-pane="home">
                <div class="wi-cz-pane-head">
                    <div>
                        <strong>首页模块编排</strong>
                        <span id="wiCzHomeCount" class="wi-muted"></span>
                    </div>
                    <button type="button" class="wi-btn wi-btn-s wi-btn-primary" id="wiCzAddHomeBtn">+ 添加小工具</button>
                </div>

                <div id="wiCzHomeDrawer" class="wi-cz-drawer" hidden>
                    <div class="wi-cz-drawer-head">
                        <input type="search" id="wiCzHomeSearch" class="wi-cz-search" placeholder="搜索 14 种首页模块…">
                        <button type="button" class="wi-cz-drawer-close" data-close-drawer="home" aria-label="关闭">×</button>
                    </div>
                    <div id="wiCzHomePalette" class="wi-cz-palette"></div>
                </div>

                <ul id="wiCzHomeList" class="wi-cz-list"></ul>
            </section>

            <!-- 分区 2：文章侧边栏（10 块） -->
            <section class="wi-cz-pane" data-cz-pane="sidebar" hidden>
                <div class="wi-cz-pane-head">
                    <div>
                        <strong>文章侧边栏小工具</strong>
                        <span id="wiCzSidebarCount" class="wi-muted"></span>
                    </div>
                    <button type="button" class="wi-btn wi-btn-s wi-btn-primary" id="wiCzAddSidebarBtn">+ 添加小工具</button>
                </div>

                <div id="wiCzSidebarDrawer" class="wi-cz-drawer" hidden>
                    <div class="wi-cz-drawer-head">
                        <input type="search" id="wiCzSidebarSearch" class="wi-cz-search" placeholder="搜索 10 种侧边栏小工具…">
                        <button type="button" class="wi-cz-drawer-close" data-close-drawer="sidebar" aria-label="关闭">×</button>
                    </div>
                    <div id="wiCzSidebarPalette" class="wi-cz-palette"></div>
                </div>

                <ul id="wiCzSidebarList" class="wi-cz-list"></ul>
            </section>

            <!-- 分区 3：站点身份与全局外观 -->
            <section class="wi-cz-pane" data-cz-pane="identity" hidden>
                <div class="wi-cz-pane-head">
                    <div>
                        <strong>站点身份与基础外观</strong>
                        <span class="wi-muted">修改后可保存草稿预览或直接发布</span>
                    </div>
                </div>
                <div class="wi-cz-form-card">
                    <div class="wsb-field">
                        <label for="wiCzSiteTitle">站点标题</label>
                        <input type="text" id="wiCzSiteTitle" data-id-field="title" maxlength="80" value="<?php echo htmlspecialchars($activeIdentity['title'], ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="wsb-field">
                        <label for="wiCzSiteDesc">站点副标题 / 描述</label>
                        <textarea id="wiCzSiteDesc" data-id-field="description" rows="2" maxlength="200"><?php echo htmlspecialchars($activeIdentity['description'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                    </div>
                    <div class="wsb-field">
                        <label>主题主色调（留空使用默认 #2163e8）</label>
                        <div class="wsb-color-input">
                            <input type="color" id="wiCzPrimaryPicker" value="<?php echo htmlspecialchars($activeIdentity['primary_color'] !== '' ? $activeIdentity['primary_color'] : '#2163e8', ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="text" id="wiCzPrimaryHex" data-id-field="primary_color" maxlength="16" value="<?php echo htmlspecialchars($activeIdentity['primary_color'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="#2163e8 或留空">
                            <button type="button" id="wiCzPrimaryReset" class="wi-btn wi-btn-s">默认</button>
                        </div>
                        <div class="wi-cz-swatches">
                            <?php foreach (['#2163e8' => '科技蓝', '#3b6ff5' => '经典蓝', '#10b981' => '翡翠绿', '#8b5cf6' => '极光紫', '#ef4444' => '赤焰红', '#f59e0b' => '琥珀橙'] as $hex => $cname): ?>
                                <button type="button" class="wi-cz-swatch" data-pick-primary="<?php echo $hex; ?>" style="background:<?php echo $hex; ?>" title="<?php echo $cname; ?> (<?php echo $hex; ?>)"></button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="wsb-field">
                        <label for="wiCzColorMode">默认亮暗主题模式</label>
                        <select id="wiCzColorMode" data-id-field="default_color_mode">
                            <option value="auto"<?php echo $activeIdentity['default_color_mode'] === 'auto' ? ' selected' : ''; ?>>自动跟随系统 / 昼夜</option>
                            <option value="light"<?php echo $activeIdentity['default_color_mode'] === 'light' ? ' selected' : ''; ?>>默认浅色模式 (light)</option>
                            <option value="dark"<?php echo $activeIdentity['default_color_mode'] === 'dark' ? ' selected' : ''; ?>>默认深色模式 (dark)</option>
                        </select>
                    </div>
                    <div class="wsb-field">
                        <label for="wiCzWidthRatio">页面内容宽度比例</label>
                        <select id="wiCzWidthRatio" data-id-field="site_width_ratio">
                            <?php foreach ([50 => '50%（紧凑阅读）', 60 => '60%（精简居中）', 75 => '75%（标准推荐）', 85 => '85%（宽屏内容）', 95 => '95%（全屏大气）'] as $ratio => $rLabel): ?>
                                <option value="<?php echo $ratio; ?>"<?php echo (int) $activeIdentity['site_width_ratio'] === $ratio ? ' selected' : ''; ?>><?php echo $rLabel; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="wi-cz-quick-links">
                        <a class="wi-btn wi-btn-s" href="<?php echo htmlspecialchars($customizerConfig['menusUrl'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">管理导航菜单 ↗</a>
                        <a class="wi-btn wi-btn-s" href="<?php echo htmlspecialchars($customizerConfig['themeSettingsUrl'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">完整主题设置 ↗</a>
                    </div>
                </div>
            </section>

            <!-- 分区 4：附加 CSS（postMessage 毫秒级热更新） -->
            <section class="wi-cz-pane" data-cz-pane="css" hidden>
                <div class="wi-cz-pane-head">
                    <div>
                        <strong>附加 CSS（实时无刷新热更新）</strong>
                        <span class="wi-muted">输入即通过 postMessage 毫秒级生效预览</span>
                    </div>
                </div>
                <div class="wi-cz-form-card">
                    <div class="wi-cz-css-snippets">
                        <span class="wi-muted">快捷模板：</span>
                        <button type="button" class="wsb-chip-btn" data-css-snippet=".site-header { backdrop-filter: blur(18px); }">+ 顶栏强毛玻璃</button>
                        <button type="button" class="wsb-chip-btn" data-css-snippet=".post-card { border-radius: 14px; }">+ 大圆角卡片</button>
                        <button type="button" class="wsb-chip-btn" data-css-snippet=".post-content p { line-height: 1.9; font-size: 16px; }">+ 舒适阅读行距</button>
                    </div>
                    <textarea id="wiCzCssEditor" class="wi-cz-css-editor" spellcheck="false" placeholder="/* 在此输入自定义 CSS，右侧预览窗实时热更新，无需刷新页面 */"><?php echo htmlspecialchars($activeCss, ENT_QUOTES, 'UTF-8'); ?></textarea>
                    <p class="wi-help">发布后将同步写入 <code>theme_options.site_web_css</code> 并刷新全站缓存。</p>
                </div>
            </section>
        </div>

        <footer class="wi-cz-side-foot">
            <label class="wi-check wi-cz-auto-check" title="开启后修改参数 700ms 自动保存草稿并刷新预览画布">
                <input type="checkbox" id="wiCzAutoPreview" checked>
                <span>自动草稿实时预览</span>
            </label>
            <button type="button" id="wiCzCollapseBtn" class="wi-btn wi-btn-s" title="折叠控制栏以全屏浏览">◀ 隐藏面板</button>
        </footer>
    </aside>

    <!-- 折叠态浮动展开按钮 -->
    <button type="button" id="wiCzExpandBtn" class="wi-cz-expand-btn" hidden title="展开控制面板">▶ 展开自定义栏</button>

    <!-- 右栏：实时预览舞台 -->
    <main class="wi-cz-stage" aria-label="实时预览画布">
        <div class="wi-cz-toolbar">
            <div class="wi-cz-page-bar">
                <label class="wi-muted" for="wiCzPageSelect">预览页面：</label>
                <select id="wiCzPageSelect" class="wi-cz-page-select">
                    <option value="<?php echo htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8'); ?>" data-kind="home">站点首页 (/)</option>
                    <?php if (!empty($previewPosts)): ?>
                        <optgroup label="最近文章（测试侧边栏与详情页）">
                            <?php foreach ($previewPosts as $pp): ?>
                                <option value="<?php echo htmlspecialchars($pp['url'], ENT_QUOTES, 'UTF-8'); ?>" data-kind="post"><?php echo htmlspecialchars($pp['label'], ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                    <?php if (!empty($previewCategories)): ?>
                        <optgroup label="分类归档页">
                            <?php foreach ($previewCategories as $pc): ?>
                                <option value="<?php echo htmlspecialchars($pc['url'], ENT_QUOTES, 'UTF-8'); ?>" data-kind="category"><?php echo htmlspecialchars($pc['label'], ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                </select>
                <button type="button" id="wiCzRefreshBtn" class="wi-btn wi-btn-s" title="重新加载当前预览页">↻ 刷新</button>
                <a id="wiCzOpenTabBtn" class="wi-btn wi-btn-s" href="<?php echo htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" title="新窗口打开草稿预览">↗ 新窗口</a>
            </div>

            <div class="wi-cz-devices" role="group" aria-label="设备视口切换">
                <button type="button" class="wi-cz-dev-btn is-active" data-device="desktop" title="桌面端 (100%)">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>
                    <span>桌面</span>
                </button>
                <button type="button" class="wi-cz-dev-btn" data-device="tablet" title="平板端 (768px)">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="2" width="16" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
                    <span>平板 768</span>
                </button>
                <button type="button" class="wi-cz-dev-btn" data-device="mobile" title="手机端 (390px)">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="6" y="2" width="12" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
                    <span>手机 390</span>
                </button>
            </div>
        </div>

        <div class="wi-cz-progress-wrap">
            <div id="wiCzProgress" class="wi-cz-progress"></div>
        </div>

        <div class="wi-cz-canvas-wrap">
            <div id="wiCzViewport" class="wi-cz-viewport is-desktop">
                <iframe id="wiCzIframe" class="wi-cz-iframe" title="站点实时预览" src="about:blank"></iframe>
            </div>
        </div>
    </main>
</div>

<script>
window.WiCustomizerConfig = <?php echo json_encode($customizerConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
</script>
<script src="<?php $options->pluginUrl('WiAdmin/assets/studio-builder.js?v=' . $studioJsVer); ?>"></script>
<script src="<?php $options->pluginUrl('WiAdmin/assets/customizer.js?v=' . $czJsVer); ?>"></script>

<?php include __TYPECHO_ROOT_DIR__ . '/admin/footer.php'; ?>

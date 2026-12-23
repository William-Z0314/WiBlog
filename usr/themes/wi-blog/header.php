<?php if (!defined('__TYPECHO_ROOT_DIR__')) exit; ?>
<?php
$bodyClass = $this->is('index') ? 'home' : 'inner';
if ($this->is('post')) {
    $bodyClass .= ' is-post';
} elseif ($this->is('page')) {
    $bodyClass .= ' is-page';
} elseif ($this->is('search')) {
    $bodyClass .= ' is-search';
} elseif ($this->is('archive')) {
    $bodyClass .= ' is-archive';
}

$heroKeywords = wi_parse_list(wi_opt('heroKeywords', '技术,教程,Linux,开发,笔记,工具'));
$navCategories = wi_top_categories(6);
$customMainMenu = wi_custom_menu('main');

$seoTitle = '';
$seoDesc = '';
if (function_exists('wi_seo_meta_data')) {
    $seoMeta = wi_seo_meta_data($this);
    $seoDesc = isset($seoMeta['desc']) ? trim((string) $seoMeta['desc']) : '';
    if ($this->is('post') || $this->is('page')) {
        $seoTitle = wi_post_field($this, 'seo_title', '');
    } elseif ($this->is('category')) {
        $categoryMeta = wi_category_meta_by_slug((string) $this->getArchiveSlug());
        $seoTitle = isset($categoryMeta['seo_title']) ? trim((string) $categoryMeta['seo_title']) : '';
    }
} else {
    if ($this->is('category')) {
        $categoryMeta = wi_category_meta_by_slug((string) $this->getArchiveSlug());
        $seoTitle = isset($categoryMeta['seo_title']) ? trim((string) $categoryMeta['seo_title']) : '';
        $seoDesc = isset($categoryMeta['seo_desc']) ? trim((string) $categoryMeta['seo_desc']) : '';
    } elseif ($this->is('post') || $this->is('page')) {
        $cleanExcerpt = wi_excerpt($this, 150, '…');
        $seoDesc = $cleanExcerpt !== '' ? $cleanExcerpt : trim((string) $this->title);
    }
}
if ($seoDesc !== '' && method_exists($this, 'setArchiveDescription')) {
    $this->setArchiveDescription($seoDesc);
}

$currentUser = \Widget\User::alloc();
$isLoggedIn = (bool) $currentUser->hasLogin();
$canAdmin = $isLoggedIn && $currentUser->pass('contributor', true);
$isAdministrator = $isLoggedIn && $currentUser->pass('administrator', true);
$siteWidthRatio = 75;
try {
    if (class_exists('\\TypechoPlugin\\WiAdmin\\Db')) {
        $wiSettings = \TypechoPlugin\WiAdmin\Db::settings();
        $rawWidthRatio = isset($wiSettings['site_width_ratio']) ? (int) $wiSettings['site_width_ratio'] : 75;
        if (in_array($rawWidthRatio, [50, 60, 75, 85, 95], true)) {
            $siteWidthRatio = $rawWidthRatio;
        }
    }
} catch (\Throwable $e) {
    $siteWidthRatio = 75;
}
$adminUrl = wi_url('admin/');
$currentUri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
$loginUrl = wi_login_url($currentUri);
$userScreenName = $isLoggedIn ? trim((string) $currentUser->screenName) : '';
if ($isLoggedIn && $userScreenName === '') {
    $userScreenName = trim((string) $currentUser->name);
}
$userInitial = $userScreenName !== ''
    ? (function_exists('mb_substr') ? mb_substr($userScreenName, 0, 1, 'UTF-8') : substr($userScreenName, 0, 1))
    : 'U';

/**
 * 为默认分类导航匹配合适的线性图标
 */
$wiNavCatIcon = function ($cat, $index) {
    $slug = isset($cat['slug']) ? strtolower((string) $cat['slug']) : '';
    $name = isset($cat['name']) ? (string) $cat['name'] : '';
    if (strpos($slug, 'server') !== false || strpos($slug, 'vps') !== false || strpos($name, '云') !== false || strpos($name, '服务器') !== false) {
        return 'server';
    }
    if (strpos($slug, 'jiaocheng') !== false || strpos($slug, 'tutorial') !== false || strpos($slug, 'code') !== false || strpos($name, '教程') !== false) {
        return 'code';
    }
    if (strpos($slug, 'news') !== false || strpos($slug, 'notice') !== false || strpos($name, '动态') !== false || strpos($name, '公告') !== false) {
        return 'megaphone';
    }
    if (strpos($slug, 'cdn') !== false || strpos($slug, 'net') !== false || strpos($slug, 'web') !== false || strpos($name, '网络') !== false) {
        return 'globe';
    }
    $fallback = ['grid', 'folder', 'bookmark', 'tag', 'server', 'globe'];
    return $fallback[abs(intval($index)) % count($fallback)];
};

$isIndexView = $this->is('index');
$isPostView = $this->is('post');
$isPageView = $this->is('page');
$isSingleView = $isPostView || $isPageView;

$displayCfg = function_exists('wi_display_settings') ? wi_display_settings() : [];
$allowedRatios = ['2/3', '3/4', '1/1', '4/3', '3/2', '16/9', '21/9'];
$wiThumbRatio = isset($displayCfg['thumb_ratio']) && in_array($displayCfg['thumb_ratio'], $allowedRatios, true)
    ? $displayCfg['thumb_ratio']
    : '3/2';
$rawThumbFit = isset($displayCfg['thumb_fit']) ? (string) $displayCfg['thumb_fit'] : 'cover';
if ($rawThumbFit === 'auto') {
    $wiThumbFitCss = 'none';
} elseif ($rawThumbFit === 'contain') {
    $wiThumbFitCss = 'contain';
} else {
    $wiThumbFitCss = 'cover';
}
$allowedPositions = [
    'left top', 'center top', 'right top',
    'left center', 'center center', 'right center',
    'left bottom', 'center bottom', 'right bottom',
];
$wiThumbPos = isset($displayCfg['thumb_position']) && in_array($displayCfg['thumb_position'], $allowedPositions, true)
    ? $displayCfg['thumb_position']
    : 'center center';
$wiListCols = max(1, min(6, isset($displayCfg['list_columns']) ? intval($displayCfg['list_columns']) : 4));

$heroPreloadUrl = '';
$heroPreloadDefaultSvg = false;
if ($isIndexView) {
    $homeBlocks = function_exists('wi_home_layout') ? wi_home_layout() : [];
    $enabledHeroCfg = null;
    foreach ($homeBlocks as $hb) {
        if (is_array($hb) && !empty($hb['enabled']) && isset($hb['type']) && $hb['type'] === 'hero') {
            $enabledHeroCfg = isset($hb['config']) && is_array($hb['config']) ? $hb['config'] : [];
            break;
        }
    }
    if ($enabledHeroCfg !== null) {
        $heroBlockBg = isset($enabledHeroCfg['bg_image']) ? trim((string) $enabledHeroCfg['bg_image']) : '';
        $heroPreloadCustom = $heroBlockBg !== '' ? wi_safe_cover($heroBlockBg) : '';
        if ($heroPreloadCustom === '') {
            $heroPreloadRaw = trim((string) wi_opt('heroImage', ''));
            $heroPreloadCustom = $heroPreloadRaw !== '' ? wi_safe_cover($heroPreloadRaw) : '';
        }
        if ($heroPreloadCustom !== '') {
            $heroPreloadUrl = $heroPreloadCustom;
        } else {
            $heroPreloadDefaultSvg = true;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN" style="--site-width-ratio:<?php echo (int) $siteWidthRatio; ?>%;--wi-thumb-ratio:<?php echo wi_esc($wiThumbRatio); ?>;--wi-thumb-fit:<?php echo wi_esc($wiThumbFitCss); ?>;--wi-thumb-pos:<?php echo wi_esc($wiThumbPos); ?>;--wi-list-cols:<?php echo (int) $wiListCols; ?>">
<head>
    <meta charset="<?php $this->options->charset(); ?>">
    <meta name="renderer" content="webkit">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <script>
    (function(){
      try {
        var saved = localStorage.getItem('wi-theme');
        var dark = saved ? saved === 'dark' : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
        if (dark) document.documentElement.setAttribute('data-theme', 'dark');
      } catch (e) {}
    })();
    </script>
    <title><?php if ($seoTitle !== ''): ?><?php echo wi_esc($seoTitle); ?> - <?php $this->options->title(); ?><?php else: ?><?php $this->archiveTitle([
            'category' => '分类 %s 下的文章',
            'search'   => '包含关键字 %s 的文章',
            'tag'      => '标签 %s 下的文章',
            'author'   => '%s 发布的文章'
        ], '', ' - '); ?><?php $this->options->title(); ?><?php if ($this->is('index')): ?> - <?php $this->options->description(); ?><?php endif; ?><?php endif; ?></title>
    <link rel="icon" type="image/svg+xml" href="<?php echo wi_theme_asset('assets/img/favicon.svg'); ?>?v=<?php echo wi_esc(wi_asset_ver('assets/img/favicon.svg')); ?>">
    <link rel="icon" type="image/png" href="<?php echo wi_theme_asset('assets/img/favicon.png'); ?>?v=<?php echo wi_esc(wi_asset_ver('assets/img/favicon.png')); ?>">
    <?php if ($heroPreloadUrl !== ''): ?>
    <link rel="preload" as="image" href="<?php echo wi_esc($heroPreloadUrl); ?>" fetchpriority="high">
    <?php elseif ($heroPreloadDefaultSvg): ?>
    <link rel="preload" as="image" href="<?php echo wi_theme_asset('assets/img/hero-bg-light.svg'); ?>" media="(prefers-color-scheme: light)" fetchpriority="high">
    <link rel="preload" as="image" href="<?php echo wi_theme_asset('assets/img/hero-bg-dark.svg'); ?>" media="(prefers-color-scheme: dark)" fetchpriority="high">
    <?php endif; ?>
    <link rel="stylesheet" href="<?php echo wi_theme_asset('assets/css/core.min.css'); ?>?v=<?php echo wi_esc(wi_asset_ver('assets/css/core.min.css')); ?>">
    <?php if ($isIndexView): ?>
    <link rel="stylesheet" href="<?php echo wi_theme_asset('assets/css/home.min.css'); ?>?v=<?php echo wi_esc(wi_asset_ver('assets/css/home.min.css')); ?>">
    <?php elseif ($isPostView): ?>
    <link rel="stylesheet" href="<?php echo wi_theme_asset('assets/css/post.min.css'); ?>?v=<?php echo wi_esc(wi_asset_ver('assets/css/post.min.css')); ?>">
    <?php elseif ($isPageView): ?>
    <link rel="stylesheet" href="<?php echo wi_theme_asset('assets/css/post.min.css'); ?>?v=<?php echo wi_esc(wi_asset_ver('assets/css/post.min.css')); ?>">
    <link rel="stylesheet" href="<?php echo wi_theme_asset('assets/css/archive.min.css'); ?>?v=<?php echo wi_esc(wi_asset_ver('assets/css/archive.min.css')); ?>">
    <?php else: ?>
    <link rel="stylesheet" href="<?php echo wi_theme_asset('assets/css/archive.min.css'); ?>?v=<?php echo wi_esc(wi_asset_ver('assets/css/archive.min.css')); ?>">
    <?php endif; ?>
    <meta name="generator" content="WiBlog">
    <?php $this->header('social=0&generator='); ?>
    <?php if (function_exists('wi_render_seo_meta')) { wi_render_seo_meta($this); } ?>
</head>
<body class="<?php echo wi_esc($bodyClass); ?>">

<a class="skip-link" href="#main">跳到正文</a>

<header class="site-header" id="siteHeader">
    <div class="container header-inner">
        <a class="brand" href="<?php $this->options->siteUrl(); ?>" title="<?php $this->options->title(); ?>">
            <img class="brand-logo" src="<?php echo wi_theme_asset('assets/img/logo.svg'); ?>?v=<?php echo wi_esc(wi_asset_ver('assets/img/logo.svg')); ?>" alt="<?php $this->options->title(); ?>" width="32" height="32" decoding="async">
            <span class="brand-name"><?php $this->options->title(); ?></span>
        </a>

        <nav class="main-nav" id="mainNav" aria-label="主导航">
            <?php if (!empty($customMainMenu)): ?>
                <?php foreach ($customMainMenu as $item): ?>
                    <?php
                    $itemActive = wi_nav_active($item, $this);
                    $itemTarget = (isset($item['target']) && $item['target'] === '_blank') ? ' target="_blank" rel="noopener"' : '';
                    $itemIcon = isset($item['icon']) ? trim((string) $item['icon']) : '';
                    $itemIconHtml = $itemIcon !== ''
                        ? wi_render_nav_icon($itemIcon, 'nav-svg')
                        : ((isset($item['type']) && $item['type'] === 'home') ? wi_icon('home', 'nav-svg') : '');
                    $hasChildren = !empty($item['children']) && is_array($item['children']);
                    ?>
                    <?php if ($hasChildren): ?>
                        <div class="nav-item has-dropdown">
                            <div class="nav-item-head">
                                <a class="nav-link<?php echo $itemActive ? ' is-active' : ''; ?>" href="<?php echo wi_esc($item['url']); ?>"<?php echo $itemTarget; ?>>
                                    <?php echo $itemIconHtml; ?>
                                    <span class="nav-label"><?php echo wi_esc($item['title']); ?></span>
                                    <span class="nav-caret" aria-hidden="true"><?php echo wi_icon('chevron-down'); ?></span>
                                </a>
                                <button class="nav-sub-toggle" type="button" aria-label="展开<?php echo wi_esc($item['title']); ?>子菜单" aria-expanded="false">
                                    <?php echo wi_icon('chevron-down'); ?>
                                </button>
                            </div>
                            <div class="nav-dropdown" role="menu">
                                <?php foreach ($item['children'] as $child): ?>
                                    <?php
                                    $childTarget = (isset($child['target']) && $child['target'] === '_blank') ? ' target="_blank" rel="noopener"' : '';
                                    $childIcon = isset($child['icon']) ? trim((string) $child['icon']) : '';
                                    $childIconHtml = $childIcon !== '' ? wi_render_nav_icon($childIcon, 'nav-svg') : '';
                                    $childHasSub = !empty($child['children']) && is_array($child['children']);
                                    ?>
                                    <?php if ($childHasSub): ?>
                                        <div class="nav-sub-group has-sub">
                                            <div class="nav-sub-head">
                                                <a class="nav-drop-link" href="<?php echo wi_esc($child['url']); ?>"<?php echo $childTarget; ?> role="menuitem">
                                                    <span class="nav-drop-text"><?php echo $childIconHtml; ?><?php echo wi_esc($child['title']); ?></span>
                                                    <em class="nav-drop-arrow"><?php echo wi_icon('chevron-right'); ?></em>
                                                </a>
                                                <button class="nav-sub-toggle is-lv3" type="button" aria-label="展开<?php echo wi_esc($child['title']); ?>下级菜单" aria-expanded="false">
                                                    <?php echo wi_icon('chevron-down'); ?>
                                                </button>
                                            </div>
                                            <div class="nav-sub-dropdown" role="menu">
                                                <?php foreach ($child['children'] as $grand): ?>
                                                    <?php
                                                    $grandTarget = (isset($grand['target']) && $grand['target'] === '_blank') ? ' target="_blank" rel="noopener"' : '';
                                                    $grandIcon = isset($grand['icon']) ? trim((string) $grand['icon']) : '';
                                                    $grandIconHtml = $grandIcon !== '' ? wi_render_nav_icon($grandIcon, 'nav-svg') : '';
                                                    ?>
                                                    <a class="nav-drop-link" href="<?php echo wi_esc($grand['url']); ?>"<?php echo $grandTarget; ?> role="menuitem">
                                                        <span class="nav-drop-text"><?php echo $grandIconHtml; ?><?php echo wi_esc($grand['title']); ?></span>
                                                    </a>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <a class="nav-drop-link" href="<?php echo wi_esc($child['url']); ?>"<?php echo $childTarget; ?> role="menuitem">
                                            <span class="nav-drop-text"><?php echo $childIconHtml; ?><?php echo wi_esc($child['title']); ?></span>
                                            <em class="nav-drop-arrow"><?php echo wi_icon('chevron-right'); ?></em>
                                        </a>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <a class="nav-link<?php echo $itemActive ? ' is-active' : ''; ?>" href="<?php echo wi_esc($item['url']); ?>"<?php echo $itemTarget; ?>>
                            <?php echo $itemIconHtml; ?>
                            <span class="nav-label"><?php echo wi_esc($item['title']); ?></span>
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php else: ?>
                <a class="nav-link<?php if ($this->is('index')): ?> is-active<?php endif; ?>" href="<?php $this->options->siteUrl(); ?>">
                    <?php echo wi_icon('home', 'nav-svg'); ?>
                    <span class="nav-label">首页</span>
                </a>
                <?php foreach ($navCategories as $catIndex => $cat): ?>
                    <?php
                    $catIcon = isset($cat['meta']['icon']) ? trim((string) $cat['meta']['icon']) : '';
                    $defaultIconName = $wiNavCatIcon($cat, $catIndex);
                    $catIconHtml = $catIcon !== '' ? wi_render_nav_icon($catIcon, 'nav-svg') : wi_icon($defaultIconName, 'nav-svg');
                    $catActive = $this->is('category', $cat['slug']);
                    ?>
                    <?php if (!empty($cat['children'])): ?>
                        <div class="nav-item has-dropdown">
                            <div class="nav-item-head">
                                <a class="nav-link<?php echo $catActive ? ' is-active' : ''; ?>" href="<?php echo wi_esc($cat['url']); ?>">
                                    <?php echo $catIconHtml; ?>
                                    <span class="nav-label"><?php echo wi_esc($cat['name']); ?></span>
                                    <span class="nav-caret" aria-hidden="true"><?php echo wi_icon('chevron-down'); ?></span>
                                </a>
                                <button class="nav-sub-toggle" type="button" aria-label="展开<?php echo wi_esc($cat['name']); ?>子分类" aria-expanded="false">
                                    <?php echo wi_icon('chevron-down'); ?>
                                </button>
                            </div>
                            <div class="nav-dropdown" role="menu">
                                <?php foreach ($cat['children'] as $child): ?>
                                    <?php
                                    $childIcon = isset($child['meta']['icon']) ? trim((string) $child['meta']['icon']) : '';
                                    $childIconHtml = $childIcon !== '' ? wi_render_nav_icon($childIcon, 'nav-svg') : '';
                                    ?>
                                    <a class="nav-drop-link" href="<?php echo wi_esc($child['url']); ?>" role="menuitem">
                                        <span class="nav-drop-text"><?php echo $childIconHtml; ?><?php echo wi_esc($child['name']); ?></span>
                                        <em class="nav-drop-count"><?php echo intval($child['count']); ?></em>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <a class="nav-link<?php echo $catActive ? ' is-active' : ''; ?>" href="<?php echo wi_esc($cat['url']); ?>">
                            <?php echo $catIconHtml; ?>
                            <span class="nav-label"><?php echo wi_esc($cat['name']); ?></span>
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>
                <a class="nav-link<?php if ($this->is('page', 'links')): ?> is-active<?php endif; ?>" href="<?php echo wi_esc(wi_page_url('links')); ?>">
                    <?php echo wi_icon('link', 'nav-svg'); ?>
                    <span class="nav-label">友链</span>
                </a>
                <a class="nav-link<?php if ($this->is('page', 'about')): ?> is-active<?php endif; ?>" href="<?php echo wi_esc(wi_page_url('about')); ?>">
                    <?php echo wi_icon('info', 'nav-svg'); ?>
                    <span class="nav-label">关于</span>
                </a>
            <?php endif; ?>
        </nav>

        <div class="header-actions">
            <button class="icon-btn theme-toggle" id="themeToggle" data-theme-toggle type="button" aria-label="切换深浅色主题" aria-pressed="false" title="切换深浅色主题">
                <?php echo wi_icon('sun', 'icon-sun'); ?>
                <?php echo wi_icon('moon', 'icon-moon'); ?>
            </button>
            <button class="icon-btn" id="searchToggle" type="button" aria-label="打开搜索" aria-controls="searchOverlay" aria-expanded="false" title="站内搜索">
                <?php echo wi_icon('search'); ?>
            </button>
            <?php if ($isLoggedIn): ?>
                <div class="header-user-menu" id="headerUserMenu">
                    <button class="header-user-trigger" id="headerUserToggle" type="button" aria-haspopup="true" aria-expanded="false" title="<?php echo wi_esc($userScreenName); ?>">
                        <span class="header-user-avatar" aria-hidden="true"><?php echo wi_esc($userInitial); ?></span>
                        <span class="header-user-name"><?php echo wi_esc($userScreenName); ?></span>
                        <span class="nav-caret" aria-hidden="true"><?php echo wi_icon('chevron-down'); ?></span>
                    </button>
                    <div class="header-user-dropdown" role="menu">
                        <?php if ($canAdmin): ?>
                            <a class="nav-drop-link" href="<?php echo wi_esc($adminUrl); ?>" role="menuitem">
                                <span class="nav-drop-text"><?php echo wi_icon('grid', 'nav-svg'); ?>管理后台</span>
                            </a>
                            <a class="nav-drop-link" href="<?php echo wi_esc(wi_url('admin/write-post.php')); ?>" role="menuitem">
                                <span class="nav-drop-text"><?php echo wi_icon('code', 'nav-svg'); ?>撰写文章</span>
                            </a>
                            <a class="nav-drop-link" href="<?php echo wi_esc(wi_url('admin/extending.php?panel=WiAdmin/panels/homepage.php')); ?>" role="menuitem">
                                <span class="nav-drop-text"><?php echo wi_icon('layers', 'nav-svg'); ?>主页组件</span>
                            </a>
                            <a class="nav-drop-link" href="<?php echo wi_esc(wi_url('admin/extending.php?panel=WiAdmin/panels/settings.php')); ?>" role="menuitem">
                                <span class="nav-drop-text"><?php echo wi_icon('spark', 'nav-svg'); ?>外观与列表设置</span>
                            </a>
                            <?php if ($isAdministrator): ?>
                                <?php
                                $layoutWidthUrl = (isset($this->security) && is_object($this->security))
                                    ? $this->security->getIndex('/action/wiadmin?do=layout-width')
                                    : \Widget\Security::alloc()->getIndex('/action/wiadmin?do=layout-width');
                                ?>
                                <div class="header-user-width" data-layout-width-group data-layout-width-url="<?php echo wi_esc($layoutWidthUrl); ?>" data-current-ratio="<?php echo (int) $siteWidthRatio; ?>">
                                    <div class="header-user-width-head">
                                        <span>页面宽度</span>
                                        <span class="header-user-width-val" data-layout-width-label><?php echo (int) $siteWidthRatio; ?>%</span>
                                    </div>
                                    <div class="header-width-pills" role="group" aria-label="页面内容宽度比例">
                                        <?php foreach ([50, 60, 75, 85, 95] as $ratioOpt): ?>
                                            <button class="header-width-pill<?php echo $siteWidthRatio === $ratioOpt ? ' is-active' : ''; ?>" type="button" data-width-ratio="<?php echo $ratioOpt; ?>" aria-pressed="<?php echo $siteWidthRatio === $ratioOpt ? 'true' : 'false'; ?>"><?php echo $ratioOpt; ?>%</button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                        <a class="nav-drop-link" href="<?php echo wi_esc((string) $this->options->profileUrl); ?>" role="menuitem">
                            <span class="nav-drop-text"><?php echo wi_icon('user', 'nav-svg'); ?>个人资料</span>
                        </a>
                        <a class="nav-drop-link is-logout" href="<?php echo wi_esc((string) $this->options->logoutUrl); ?>" role="menuitem">
                            <span class="nav-drop-text"><?php echo wi_icon('login', 'nav-svg'); ?>退出登录</span>
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <a class="icon-btn header-user" href="<?php echo wi_esc($loginUrl); ?>" data-auth-open="login" aria-label="登录或注册" title="登录 / 注册">
                    <?php echo wi_icon('user'); ?>
                </a>
            <?php endif; ?>
            <button class="icon-btn nav-toggle" id="navToggle" type="button" aria-label="打开菜单" aria-expanded="false" aria-controls="mainNav">
                <?php echo wi_icon('menu', 'icon-menu'); ?>
                <?php echo wi_icon('close', 'icon-close'); ?>
            </button>
        </div>
    </div>
</header>

<div class="search-overlay" id="searchOverlay" role="dialog" aria-modal="true" aria-label="站内搜索" aria-hidden="true">
    <div class="search-panel">
        <form class="search-overlay-form" method="get" action="<?php $this->options->siteUrl(); ?>" role="search">
            <span class="search-overlay-icon" aria-hidden="true"><?php echo wi_icon('search'); ?></span>
            <input type="search" name="s" placeholder="搜索文章、教程、评测关键词…" autocomplete="off" required>
            <button type="submit" class="btn btn-primary btn-sm">搜索</button>
            <button class="icon-btn search-close" id="searchClose" type="button" aria-label="关闭搜索" title="关闭">
                <?php echo wi_icon('close'); ?>
            </button>
        </form>
        <div class="search-suggest" id="searchSuggest" hidden aria-live="polite"></div>
        <?php if (!empty($heroKeywords)): ?>
            <div class="search-overlay-hots" id="searchHots">
                <span class="search-hots-label">热门搜索</span>
                <div class="search-hots-list">
                    <?php foreach ($heroKeywords as $keyword): ?>
                        <a class="chip" href="<?php echo wi_esc(wi_home_url('?s=' . rawurlencode($keyword))); ?>"><?php echo wi_esc($keyword); ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
        <div class="search-panel-foot">
            <span><kbd>↑</kbd><kbd>↓</kbd> 选择 · <kbd>Enter</kbd> 搜索或直达</span>
            <span>按 <kbd>ESC</kbd> 关闭</span>
        </div>
    </div>
</div>

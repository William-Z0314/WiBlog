<?php
/**
 * WiBlog 404 星辰大海互动星图页面模板
 *
 * 每一颗星辰对应一篇已发布文章，星间细线相连，无人操作时星空缓慢立体转动，
 * 悬停星辰放大并浮现文章名称，点击直达对应文章。
 *
 * @package WiBlog
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

$starPosts = [];
try {
    $db = \Typecho\Db::get();
    $rows = $db->fetchAll(
        $db->select('cid', 'title', 'created')
            ->from('table.contents')
            ->where('type = ?', 'post')
            ->where('status = ?', 'publish')
            ->where('(password IS NULL OR password = ?)', '')
            ->where('created < ?', time())
            ->order('created', \Typecho\Db::SORT_DESC)
            ->limit(120)
    ) ?: [];

    // 批量读取主分类与阅读量（仅公开文章，零 N+1 查询）
    $cids = array_map(static function ($r) {
        return (int) $r['cid'];
    }, $rows);

    $catByCid = [];
    $viewsByCid = [];
    if (!empty($cids)) {
        $relRows = $db->fetchAll(
            $db->select('r.cid', 'm.name')
                ->from('table.relationships AS r')
                ->join('table.metas AS m', 'r.mid = m.mid', \Typecho\Db::INNER_JOIN)
                ->where('m.type = ?', 'category')
                ->where('r.cid IN ?', $cids)
        ) ?: [];
        foreach ($relRows as $rr) {
            $rcid = (int) $rr['cid'];
            $cname = trim((string) $rr['name']);
            if ($cname === '') {
                continue;
            }
            if (!isset($catByCid[$rcid]) || $catByCid[$rcid] === '未分类') {
                $catByCid[$rcid] = $cname;
            }
        }

        $fieldRows = $db->fetchAll(
            $db->select('cid', 'type', 'int_value', 'str_value')
                ->from('table.fields')
                ->where('name = ?', 'views')
                ->where('cid IN ?', $cids)
        ) ?: [];
        foreach ($fieldRows as $fr) {
            $fcid = (int) $fr['cid'];
            $viewsByCid[$fcid] = ($fr['type'] === 'int')
                ? max(0, (int) $fr['int_value'])
                : max(0, (int) $fr['str_value']);
        }
    }

    foreach ($rows as $row) {
        $cid = (int) $row['cid'];
        $title = trim((string) $row['title']);
        if ($cid <= 0 || $title === '') {
            continue;
        }
        $starPosts[] = [
            'cid'      => $cid,
            'title'    => $title,
            'url'      => wi_home_url('archives/' . $cid . '/'),
            'category' => $catByCid[$cid] ?? '星海笔记',
            'date'     => date('Y-m-d', (int) $row['created']),
            'views'    => $viewsByCid[$cid] ?? 0,
        ];
    }
} catch (\Throwable $e) {
    $starPosts = [];
}

$siteTitle = trim((string) $this->options->title);
if ($siteTitle === '') {
    $siteTitle = 'WiBlog';
}
$homeUrl = wi_home_url();
$customSiteIcon = function_exists('wi_custom_site_icon') ? wi_custom_site_icon() : '';
$logoUrl = $customSiteIcon !== '' ? $customSiteIcon : (wi_theme_image('assets/img/logo.png') . '?v=' . wi_asset_ver('assets/img/logo.webp'));
$faviconPngUrl = $customSiteIcon !== '' ? $customSiteIcon : (wi_theme_asset('assets/img/favicon.png') . '?v=' . wi_asset_ver('assets/img/favicon.png'));
$faviconMime = $customSiteIcon !== '' ? wi_icon_mime($customSiteIcon) : 'image/png';
$cssRel = is_file(__DIR__ . '/assets/css/cosmic-404.min.css') ? 'assets/css/cosmic-404.min.css' : 'assets/css/cosmic-404.css';
$jsRel = is_file(__DIR__ . '/assets/js/cosmic-404.min.js') ? 'assets/js/cosmic-404.min.js' : 'assets/js/cosmic-404.js';
$cssUrl = wi_theme_asset($cssRel) . '?v=' . wi_asset_ver($cssRel);
$jsUrl = wi_theme_asset($jsRel) . '?v=' . wi_asset_ver($jsRel);
$starCount = count($starPosts);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="<?php $this->options->charset(); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="dark">
    <meta name="robots" content="noindex, follow">
    <title>404 · 您找的星星好像不见了 - <?php echo wi_esc($siteTitle); ?></title>
    <link rel="icon" type="<?php echo wi_esc($faviconMime); ?>" href="<?php echo wi_esc($faviconPngUrl); ?>">
    <link rel="stylesheet" href="<?php echo wi_esc($cssUrl); ?>">
</head>
<body class="cosmic-404-body">
    <div class="cosmic-stage" id="cosmicStage">
        <!-- 深邃星辰大海背景星云层 -->
        <div class="cosmic-nebula" aria-hidden="true">
            <span class="nebula-blob is-sapphire"></span>
            <span class="nebula-blob is-cyan"></span>
            <span class="nebula-blob is-violet"></span>
            <span class="nebula-horizon"></span>
        </div>

        <!-- 3D 互动星座画布 -->
        <canvas id="cosmicCanvas" class="cosmic-canvas" aria-hidden="true"></canvas>

        <!-- 顶部极简站点标识 -->
        <header class="cosmic-header">
            <a class="cosmic-brand" href="<?php echo wi_esc($homeUrl); ?>">
                <img src="<?php echo wi_esc($logoUrl); ?>" alt="<?php echo wi_esc($siteTitle); ?>" width="26" height="26">
                <span><?php echo wi_esc($siteTitle); ?></span>
            </a>
            <div class="cosmic-header-meta">
                <span class="cosmic-star-counter">
                    <i class="cosmic-dot" aria-hidden="true"></i>
                    <span>已点亮 <?php echo $starCount; ?> 颗文章星辰</span>
                </span>
            </div>
        </header>

        <!-- 中央浮动艺术字与快捷导航 -->
        <main class="cosmic-center" id="main">
            <div class="cosmic-hero-float">
                <div class="cosmic-emblem" aria-hidden="true">
                    <svg class="cosmic-orbit-svg" viewBox="0 0 220 84" fill="none">
                        <ellipse cx="110" cy="42" rx="98" ry="26" stroke="url(#wiOrbitGrad)" stroke-width="1" stroke-dasharray="3 5" opacity="0.58"/>
                        <circle cx="203" cy="36" r="2.6" fill="#93c5fd"/>
                        <circle cx="22" cy="51" r="2" fill="#fde68a"/>
                        <defs>
                            <linearGradient id="wiOrbitGrad" x1="12" y1="42" x2="208" y2="42" gradientUnits="userSpaceOnUse">
                                <stop stop-color="#38bdf8" stop-opacity="0.1"/>
                                <stop offset="0.5" stop-color="#93c5fd" stop-opacity="0.9"/>
                                <stop offset="1" stop-color="#fde68a" stop-opacity="0.1"/>
                            </linearGradient>
                        </defs>
                    </svg>
                    <span class="cosmic-code">404</span>
                </div>

                <h1 class="cosmic-art-title">您找的星星好像不见了，看看其他的吧</h1>
                <p class="cosmic-subtitle">每一颗星辰都是一篇文章 · 悬停星点预览，轻点即可启程</p>

                <div class="cosmic-actions">
                    <a class="cosmic-btn is-primary" href="<?php echo wi_esc($homeUrl); ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5.5 9.5V20h13V9.5"/></svg>
                        <span>返回首页</span>
                    </a>
                    <?php if ($starCount > 0): ?>
                        <button type="button" class="cosmic-btn" id="cosmicRandomBtn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                            <span>随机跃迁一篇</span>
                        </button>
                    <?php endif; ?>
                    <button type="button" class="cosmic-btn is-subtle" id="cosmicMotionBtn">暂停星轨</button>
                </div>
            </div>
        </main>

        <!-- 悬停星辰浮现的文章铭牌卡片 -->
        <div class="cosmic-tooltip" id="cosmicTooltip" role="status" aria-live="polite" hidden>
            <div class="cosmic-tooltip-meta">
                <span class="cosmic-tooltip-star" id="cosmicTooltipDot" aria-hidden="true"></span>
                <span class="cosmic-tooltip-cat" id="cosmicTooltipCat"></span>
                <span class="cosmic-tooltip-date" id="cosmicTooltipDate"></span>
            </div>
            <div class="cosmic-tooltip-title" id="cosmicTooltipTitle"></div>
            <div class="cosmic-tooltip-hint">✦ 点击星辰前往阅读</div>
        </div>

        <!-- 移动端点击星辰后的底部直达卡片 -->
        <div class="cosmic-mobile-card" id="cosmicMobileCard" hidden>
            <div class="cosmic-mobile-info">
                <span class="cosmic-tooltip-cat" id="cosmicMobileCat"></span>
                <strong class="cosmic-mobile-title" id="cosmicMobileTitle"></strong>
            </div>
            <div class="cosmic-mobile-btns">
                <a class="cosmic-btn is-primary is-sm" id="cosmicMobileLink" href="<?php echo wi_esc($homeUrl); ?>">前往阅读</a>
                <button type="button" class="cosmic-btn is-subtle is-sm" id="cosmicMobileClose" aria-label="关闭">×</button>
            </div>
        </div>

        <footer class="cosmic-footer-hint" aria-hidden="true">
            <span>移动鼠标探索星辰 · 拖拽旋转星海 · 点击星辰直达文章</span>
        </footer>

        <!-- 键盘与屏幕阅读器可访问文章目录 -->
        <?php if ($starCount > 0): ?>
            <nav class="sr-only" aria-label="站内文章星图目录">
                <ul>
                    <?php foreach ($starPosts as $sp): ?>
                        <li><a href="<?php echo wi_esc($sp['url']); ?>"><?php echo wi_esc($sp['title']); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </nav>
        <?php endif; ?>
    </div>

    <script>window.WiCosmicPosts=<?php echo json_encode($starPosts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;</script>
    <script defer src="<?php echo wi_esc($jsUrl); ?>"></script>
    <?php if (function_exists('wi_render_icon_sprite')) { wi_render_icon_sprite(); } ?>
</body>
</html>

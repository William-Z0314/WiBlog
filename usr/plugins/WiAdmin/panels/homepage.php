<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

use Typecho\Db as TypechoDb;
use TypechoPlugin\WiAdmin\Db;

$db = Db::db();
$blocks = Db::homeLayout(true);

// 读取站点分类、热门标签与优惠码供检查器点选
$categories = [];
try {
    $rows = $db->fetchAll(
        $db->select('mid', 'name', 'slug', 'count')
            ->from('table.metas')
            ->where('type = ?', 'category')
            ->order('order', TypechoDb::SORT_ASC)
            ->order('mid', TypechoDb::SORT_ASC)
    ) ?: [];
    foreach ($rows as $r) {
        $categories[] = [
            'mid'   => (int) $r['mid'],
            'name'  => (string) $r['name'],
            'slug'  => (string) $r['slug'],
            'count' => (int) $r['count'],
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
foreach (Db::coupons(false, false) as $cp) {
    $coupons[] = [
        'id'       => (int) $cp['id'],
        'merchant' => (string) ($cp['merchant'] ?? ''),
        'title'    => (string) ($cp['title'] ?? ''),
        'enabled'  => !empty($cp['enabled']),
    ];
}

$blockDefaults = [
    'hero'              => Db::defaultHomeBlockConfig('hero'),
    'activity'          => Db::defaultHomeBlockConfig('activity'),
    'categories'        => Db::defaultHomeBlockConfig('categories'),
    'recent_posts'      => Db::defaultHomeBlockConfig('recent_posts'),
    'category_showcase' => Db::defaultHomeBlockConfig('category_showcase'),
    'coupons'           => Db::defaultHomeBlockConfig('coupons'),
    'stats'             => Db::defaultHomeBlockConfig('stats'),
];

$builderConfig = [
    'blocks'        => $blocks,
    'blockDefaults' => $blockDefaults,
    'categories'    => $categories,
    'tags'          => $tags,
    'coupons'       => $coupons,
    'saveUrl'       => $security->getIndex('/action/wiadmin?do=homepage-save'),
    'resetUrl'      => $security->getIndex('/action/wiadmin?do=homepage-reset'),
    'uploadUrl'     => $security->getIndex('/action/wiadmin?do=media-paste-upload'),
    'siteUrl'       => (string) $options->siteUrl,
];

$cssFile = dirname(__DIR__) . '/assets/studio-builder.css';
$jsFile = dirname(__DIR__) . '/assets/studio-builder.js';
$cssVer = is_file($cssFile) ? (string) @filemtime($cssFile) : Db::VERSION;
$jsVer = is_file($jsFile) ? (string) @filemtime($jsFile) : Db::VERSION;

include __DIR__ . '/_top.php';
?>
<link rel="stylesheet" href="<?php $options->pluginUrl('WiAdmin/assets/studio-builder.css?v=' . $cssVer); ?>">

<div id="wiHomepageStudio">
    <div class="wsb-topbar">
        <div class="wsb-topbar-left">
            <h3 class="wsb-topbar-title">主页组件库 · 可视化编排</h3>
            <span class="wi-muted">拖拽或点击上下箭头调整顺序，右侧实时配置每个组件参数</span>
            <span id="wsbDirtyBadge" class="wsb-dirty-badge" hidden>● 有未保存的更改</span>
        </div>
        <div class="wsb-topbar-actions">
            <a class="wi-btn" href="<?php echo wiadmin_h($options->siteUrl); ?>" target="_blank" rel="noopener">打开前台预览 ↗</a>
            <button type="button" id="wsbResetBtn" class="wi-btn">恢复默认布局</button>
            <button type="button" id="wsbSaveBtn" class="wi-btn wi-btn-primary">保存并发布主页</button>
        </div>
    </div>

    <div class="wsb-studio">
        <aside class="wsb-list-panel" aria-label="主页组件顺序列表">
            <div class="wsb-panel-head">
                <h3>主页组件编排</h3>
                <span id="wsbBlockCount" class="wsb-panel-count"></span>
            </div>

            <ul id="wsbBlockList" class="wsb-block-list"></ul>

            <div class="wsb-palette-wrap">
                <button type="button" id="wsbPaletteToggle" class="wi-btn wsb-palette-toggle">+ 添加组件</button>
                <div id="wsbPaletteGrid" class="wsb-palette-grid" hidden>
                    <button type="button" class="wsb-palette-btn" data-add-type="hero">
                        <strong>Hero 首屏搜索</strong>
                        <span>背景图、搜索栏与热词</span>
                    </button>
                    <button type="button" class="wsb-palette-btn" data-add-type="activity">
                        <strong>网站动态条</strong>
                        <span>公告与最新动态滚动</span>
                    </button>
                    <button type="button" class="wsb-palette-btn" data-add-type="categories">
                        <strong>分类快捷入口</strong>
                        <span>多列分类视觉卡片</span>
                    </button>
                    <button type="button" class="wsb-palette-btn" data-add-type="recent_posts">
                        <strong>最近发布文章</strong>
                        <span>文章流与分类 Tab</span>
                    </button>
                    <button type="button" class="wsb-palette-btn" data-add-type="category_showcase">
                        <strong>专题/分类橱窗</strong>
                        <span>支持添加多个分类区块</span>
                    </button>
                    <button type="button" class="wsb-palette-btn" data-add-type="coupons">
                        <strong>优惠码领取</strong>
                        <span>专属商家优惠码卡片</span>
                    </button>
                    <button type="button" class="wsb-palette-btn" data-add-type="stats">
                        <strong>站点运营数据</strong>
                        <span>可自定义增删统计指标</span>
                    </button>
                </div>
            </div>
        </aside>

        <section id="wsbInspector" class="wsb-inspector" aria-label="组件属性配置面板">
            <div class="wsb-inspector-empty">正在加载组件配置器…</div>
        </section>
    </div>
</div>

<script>
window.WiStudioBuilderConfig = <?php echo json_encode($builderConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
</script>
<script src="<?php $options->pluginUrl('WiAdmin/assets/studio-builder.js?v=' . $jsVer); ?>"></script>

<?php include __DIR__ . '/_bottom.php'; ?>

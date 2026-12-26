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

$allTypes = [
    'hero', 'recent_posts', 'category_showcase', 'slider',
    'categories', 'cms_posts', 'division', 'bg_banner',
    'activity', 'title_posts', 'stats', 'coupons',
    'shop_cdk_cards', 'shop_vip_cards',
];
$blockDefaults = [];
foreach ($allTypes as $t) {
    $def = Db::defaultHomeBlockConfig($t);
    if (!empty($def)) {
        $blockDefaults[$t] = $def;
    }
}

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

$paletteItems = [
    ['hero', '1. 高级搜索模块', '图片/视频/Canvas动效、分类搜索与热词'],
    ['recent_posts', '2. 最新文章模块', '文章流、排除分类、快捷无刷新 Tab'],
    ['category_showcase', '3. 分类文章模块', '单分类排序展示、继承分类独立风格'],
    ['slider', '4. 幻灯片模块', '全宽/容器宽度多图轮播与按钮'],
    ['categories', '5. 分类 BOX 模块', '多列视觉分类卡片，支持横向轮播'],
    ['cms_posts', '6. CMS 文章模块', '左/右大图 + 4 篇 2×2 网格或列表'],
    ['division', '7. 横条图标模块', '2~4 列彩色图标特性横条'],
    ['bg_banner', '8. 图片背景按钮', '视差背景横幅与多色胶囊行动按钮'],
    ['activity', '9. 网站动态展示', '6 色胶囊跑马灯动态与公告'],
    ['title_posts', '10. 纯标题文章展示', '1~4 列分类封面头 + 编号无图热度榜'],
    ['stats', '11. 网站统计展示', '11 项可选实时指标 + 滚动数字动画'],
    ['coupons', '12. 优惠码领取', '商家优惠码卡片与一键复制'],
    ['shop_cdk_cards', '13. 商城卡密发放（WiShop）', '站内充值卡/折扣券实时状态展示与复制'],
    ['shop_vip_cards', '14. VIP 会员介绍（WiShop）', '2~4 列响应式会员套餐卡片展示'],
];

$customizerUrl = \Utils\Helper::url('WiAdmin/panels/customizer.php');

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
            <h3 class="wsb-topbar-title">主页组件库 · 14 模块可视化编排</h3>
            <span class="wi-muted">拖拽或点击上下箭头调整顺序，右侧实时配置每个模块参数</span>
            <span id="wsbDirtyBadge" class="wsb-dirty-badge" hidden>● 有未保存的更改</span>
        </div>
        <div class="wsb-topbar-actions">
            <a class="wi-btn wi-btn-primary" href="<?php echo wiadmin_h($customizerUrl); ?>">进入可视化实时预览 ↗</a>
            <a class="wi-btn" href="<?php echo wiadmin_h($options->siteUrl); ?>" target="_blank" rel="noopener">打开前台</a>
            <button type="button" id="wsbResetBtn" class="wi-btn">恢复默认布局</button>
            <button type="button" id="wsbSaveBtn" class="wi-btn wi-btn-primary">保存并发布主页</button>
        </div>
    </div>

    <div class="wsb-studio">
        <aside class="wsb-list-panel" aria-label="主页组件顺序列表">
            <div class="wsb-panel-head">
                <h3>主页模块编排</h3>
                <span id="wsbBlockCount" class="wsb-panel-count"></span>
            </div>

            <ul id="wsbBlockList" class="wsb-block-list"></ul>

            <div class="wsb-palette-wrap">
                <button type="button" id="wsbPaletteToggle" class="wi-btn wsb-palette-toggle">+ 添加主页模块（14 种）</button>
                <div id="wsbPaletteGrid" class="wsb-palette-grid" hidden>
                    <?php foreach ($paletteItems as $pItem): ?>
                        <button type="button" class="wsb-palette-btn" data-add-type="<?php echo wiadmin_h($pItem[0]); ?>">
                            <strong><?php echo wiadmin_h($pItem[1]); ?></strong>
                            <span><?php echo wiadmin_h($pItem[2]); ?></span>
                        </button>
                    <?php endforeach; ?>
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

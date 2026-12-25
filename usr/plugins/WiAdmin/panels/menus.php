<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

use TypechoPlugin\WiAdmin\Actions\MenuActions;
use TypechoPlugin\WiAdmin\Db;

require_once dirname(__DIR__) . '/actions/MenuActions.php';

$db = Db::db();
$location = MenuActions::normalizeLocation((string) $request->get('location', 'main'));

$locationLabels = [
    'main'         => '顶部主导航',
    'footer'       => '页脚快捷导航',
    'footer_about' => '页脚关于本站',
    'mobile_bar'   => '手机底栏',
    'rollbar'      => 'PC 悬浮栏',
];
$locationHints = [
    'main'         => '支持 1~3 级嵌套下拉菜单；拖拽父级可整体移动子菜单，点击「← / →」可升/降级。',
    'footer'       => '显示在桌面端页脚第 2 列「快速导航」，支持 1~2 级链接。',
    'footer_about' => '显示在桌面端页脚第 3 列「关于本站」，建议配置 3~6 个单级链接。',
    'mobile_bar'   => '移动端底部固定毛玻璃导航栏（<768px 显示），建议配置 4~5 个带图标的单级项；为空自动回退默认 4 项。',
    'rollbar'      => 'PC 端右下角悬浮快捷按钮组（始终附带亮暗切换与回顶），建议配置 2~5 个带图标的单级项。',
];
$locationMaxDepth = [
    'main'         => 2,
    'footer'       => 1,
    'footer_about' => 0,
    'mobile_bar'   => 0,
    'rollbar'      => 0,
];
$maxDepth = $locationMaxDepth[$location] ?? 2;

$typeLabels = [
    'home'     => '首页',
    'category' => '分类',
    'page'     => '独立页',
    'post'     => '文章',
    'tag'      => '标签',
    'series'   => '专栏',
    'func'     => '功能页',
    'custom'   => '链接',
];
$visibilityLabels = [
    'all'    => '所有人可见',
    'guest'  => '仅未登录可见',
    'logged' => '仅已登录可见',
];
$badgeColorOptions = [
    ''        => '默认主题色',
    'primary' => '科技蓝 (primary)',
    'danger'  => '醒目红 (danger)',
    'success' => '清新绿 (success)',
    'warning' => '活力橙 (warning)',
    'info'    => '天空青 (info)',
];

$allInLoc = Db::menus($location, false);
$enabledCount = 0;
foreach ($allInLoc as $it) {
    if (!empty($it['enabled'])) {
        $enabledCount++;
    }
}

// 构造有序扁平树（按当前位置最大层级，防孤儿/环）
$byParent = [];
$existsMap = [];
foreach ($allInLoc as $item) {
    $existsMap[(int) $item['id']] = true;
}
foreach ($allInLoc as $item) {
    $pid = (int) $item['parent_id'];
    if ($pid > 0 && (!isset($existsMap[$pid]) || $maxDepth === 0)) {
        $pid = 0;
    }
    $byParent[$pid][] = $item;
}
$orderedItems = [];
$visited = [];
$walk = null;
$walk = static function (int $parentId, int $depth) use (&$walk, &$orderedItems, &$visited, $byParent, $maxDepth): void {
    foreach ($byParent[$parentId] ?? [] as $item) {
        $id = (int) $item['id'];
        if (isset($visited[$id])) {
            continue;
        }
        $visited[$id] = true;
        $item['_depth'] = min($maxDepth, max(0, $depth));
        $item['_url_preview'] = Db::menuUrl($item);
        $orderedItems[] = $item;
        $walk($id, $depth + 1);
    }
};
$walk(0, 0);
foreach ($allInLoc as $item) {
    $id = (int) $item['id'];
    if (!isset($visited[$id])) {
        $item['_depth'] = 0;
        $item['_url_preview'] = Db::menuUrl($item);
        $orderedItems[] = $item;
    }
}

// 左侧可选数据源：分类树 / 独立页面 / 最近文章 / 热门标签 / 专题专栏 / 站内功能页
$rawCategories = $db->fetchAll(
    $db->select('mid', 'name', 'slug', 'parent', 'count')
        ->from('table.metas')
        ->where('type = ?', 'category')
        ->order('order', \Typecho\Db::SORT_ASC)
        ->order('mid', \Typecho\Db::SORT_ASC)
) ?: [];
$catsByParent = [];
foreach ($rawCategories as $c) {
    $catsByParent[(int) $c['parent']][] = $c;
}
$catTree = [];
$walkCat = null;
$walkCat = static function (int $parentId, int $depth) use (&$walkCat, &$catTree, $catsByParent): void {
    foreach ($catsByParent[$parentId] ?? [] as $c) {
        $c['_depth'] = $depth;
        $catTree[] = $c;
        $walkCat((int) $c['mid'], $depth + 1);
    }
};
$walkCat(0, 0);

$pages = $db->fetchAll(
    $db->select('cid', 'title', 'slug')
        ->from('table.contents')
        ->where('type = ?', 'page')
        ->where('status = ?', 'publish')
        ->order('order', \Typecho\Db::SORT_ASC)
        ->order('cid', \Typecho\Db::SORT_ASC)
) ?: [];

$posts = $db->fetchAll(
    $db->select('cid', 'title', 'created')
        ->from('table.contents')
        ->where('type = ?', 'post')
        ->where('status = ?', 'publish')
        ->order('created', \Typecho\Db::SORT_DESC)
        ->limit(100)
) ?: [];

$tags = $db->fetchAll(
    $db->select('mid', 'name', 'slug', 'count')
        ->from('table.metas')
        ->where('type = ?', 'tag')
        ->order('count', \Typecho\Db::SORT_DESC)
        ->order('mid', \Typecho\Db::SORT_ASC)
        ->limit(80)
) ?: [];

$seriesList = [];
try {
    $seriesList = Db::seriesList();
} catch (\Throwable $e) {
    $seriesList = [];
}

$funcPages = MenuActions::funcPages();

// 与主题 wi_icon_definitions() 100% 对齐的 44 个内置线性 SVG 图标库（零外部 CDN）
$iconLibrary = [
    'home'          => ['首页', '<path d="m3 11 9-8 9 8"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>'],
    'server'        => ['服务器', '<rect x="3" y="4" width="18" height="6.5" rx="1.5"/><rect x="3" y="13.5" width="18" height="6.5" rx="1.5"/><circle cx="7" cy="7.2" r=".9"/><circle cx="7" cy="16.7" r=".9"/>'],
    'code'          => ['教程', '<path d="m8 7-5 5 5 5"/><path d="m16 7 5 5-5 5"/><path d="m13.5 5-3 14"/>'],
    'folder'        => ['分类', '<path d="M3 6.5A1.5 1.5 0 0 1 4.5 5H9l2 2h8.5A1.5 1.5 0 0 1 21 8.5v9a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 17.5v-11Z"/>'],
    'grid'          => ['聚合', '<rect x="3.5" y="3.5" width="7" height="7" rx="1.2"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.2"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.2"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.2"/>'],
    'globe'         => ['网络', '<circle cx="12" cy="12" r="9"/><path d="M3.5 12h17"/><path d="M12 3a13 13 0 0 1 0 18 13 13 0 0 1 0-18Z"/>'],
    'bookmark'      => ['精选', '<path d="M6 4.5A1.5 1.5 0 0 1 7.5 3h9A1.5 1.5 0 0 1 18 4.5V21l-6-4-6 4V4.5Z"/>'],
    'tag'           => ['标签', '<path d="M3 12V4a1 1 0 0 1 1-1h8l9 9-8 8-9-9Z"/><circle cx="7.5" cy="7.5" r="1.4"/>'],
    'link'          => ['友链', '<path d="M10 13a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1.5 1.5"/><path d="M14 11a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1.5-1.5"/>'],
    'info'          => ['信息', '<circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><circle cx="12" cy="8" r=".8"/>'],
    'user'          => ['关于', '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6.5 8-6.5s8 2.5 8 6.5"/>'],
    'megaphone'     => ['公告', '<path d="m3 11 13-5v12L3 13v-2Z"/><path d="M16 9.5a3 3 0 0 1 0 5"/><path d="M6.5 13.5 8 19h2.4l-1.2-5"/>'],
    'flame'         => ['热门', '<path d="M12 2.8c1.4 3 4.8 4.8 4.8 9.4a4.8 4.8 0 0 1-9.6 0c0-2 .9-3.6 2-4.8.2 1.2.8 2.1 1.6 2.5-.3-2.4.2-5 1.2-7.1Z"/><path d="M12 17a2 2 0 0 0 2-2c0-1.2-.8-2-2-3-1.2 1-2 1.8-2 3a2 2 0 0 0 2 2Z"/>'],
    'fire'          => ['爆款', '<path d="M12 3c1 3.2 4.5 4.6 4.5 9a4.5 4.5 0 0 1-9 0c0-1.6.6-2.8 1.4-3.8.3 1.2.9 2 1.6 2.4C10 8.2 10.4 5.4 12 3Z"/>'],
    'gift'          => ['优惠', '<rect x="3" y="8" width="18" height="13" rx="2"/><path d="M3 12h18M12 8v13"/><path d="M12 8c-2.5 0-4-1.2-4-2.8C8 4 9 3.2 10.2 3.2 11.5 3.2 12 4.6 12 8Zm0 0c2.5 0 4-1.2 4-2.8C16 4 15 3.2 13.8 3.2 12.5 3.2 12 4.6 12 8Z"/>'],
    'shield'        => ['安全', '<path d="M12 3 4.5 6v5.5c0 4.6 3.1 8.3 7.5 9.5 4.4-1.2 7.5-4.9 7.5-9.5V6L12 3Z"/><path d="m9.2 12 2 2 3.8-4"/>'],
    'award'         => ['测评', '<circle cx="12" cy="9" r="5.5"/><path d="M8.5 13.8 7 21l5-2.6L17 21l-1.5-7.2"/>'],
    'layers'        => ['专栏', '<path d="m12 3 9 4.5-9 4.5-9-4.5L12 3Z"/><path d="m3 12 9 4.5 9-4.5"/><path d="m3 16.5 9 4.5 9-4.5"/>'],
    'activity'      => ['探针', '<path d="M3 12h4l2.5-7 5 14 2.5-7H21"/>'],
    'cpu'           => ['硬件', '<rect x="6" y="6" width="12" height="12" rx="1.5"/><rect x="9.5" y="9.5" width="5" height="5" rx=".5"/><path d="M9 2v4M15 2v4M9 18v4M15 18v4M2 9h4M2 15h4M18 9h4M18 15h4"/>'],
    'archive'       => ['归档', '<rect x="3" y="4" width="18" height="4.5" rx="1"/><path d="M5 8.5V19a1.5 1.5 0 0 0 1.5 1.5h11A1.5 1.5 0 0 0 19 19V8.5"/><path d="M10 13h4"/>'],
    'rss'           => ['订阅', '<path d="M4 11a9 9 0 0 1 9 9"/><path d="M4 4a16 16 0 0 1 16 16"/><circle cx="5.5" cy="18.5" r="1.5"/>'],
    'spark'         => ['推荐', '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M5.6 5.6l2.8 2.8M15.6 15.6l2.8 2.8M18.4 5.6l-2.8 2.8M8.4 15.6l-2.8 2.8"/>'],
    'sparkles'      => ['精选星', '<path d="M12 3l1.6 4.4L18 9l-4.4 1.6L12 15l-1.6-4.4L6 9l4.4-1.6L12 3Z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8L19 15Z"/>'],
    'external-link' => ['外链', '<path d="M14 4h6v6"/><path d="M10 14 20 4"/><path d="M19 13v6a1.5 1.5 0 0 1-1.5 1.5h-12A1.5 1.5 0 0 1 4 19V7.5A1.5 1.5 0 0 1 5.5 6H11"/>'],
    'clock'         => ['日志', '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'],
    'search'        => ['搜索', '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>'],
    'eye'           => ['浏览', '<path d="M2 12s3.6-6.5 10-6.5S22 12 22 12s-3.6 6.5-10 6.5S2 12 2 12Z"/><circle cx="12" cy="12" r="2.8"/>'],
    'comment'       => ['评论', '<path d="M21 11.5a8.4 8.4 0 0 1-8.5 8.4 8.7 8.7 0 0 1-3.9-.9L3 21l1.9-5a8.2 8.2 0 0 1-1-4A8.4 8.4 0 0 1 12.5 3 8.4 8.4 0 0 1 21 11.5Z"/>'],
    'calendar'      => ['日历', '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/>'],
    'sun'           => ['亮色', '<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2.2M12 19.3v2.2M4.7 4.7l1.6 1.6M17.7 17.7l1.6 1.6M2.5 12h2.2M19.3 12h2.2M4.7 19.3l1.6-1.6M17.7 6.3l1.6-1.6"/>'],
    'moon'          => ['深色', '<path d="M20.4 14.2A8.5 8.5 0 0 1 9.8 3.6a8.5 8.5 0 1 0 10.6 10.6Z"/>'],
    'volume'        => ['通知', '<path d="M11 5 6 9H3v6h3l5 4V5Z"/><path d="M15.5 8.5a5 5 0 0 1 0 7"/><path d="M18.5 5.8a8.8 8.8 0 0 1 0 12.4"/>'],
    'lock'          => ['加密', '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7.5a4 4 0 0 1 8 0V11"/><circle cx="12" cy="16" r="1"/>'],
    'unlock'        => ['解锁', '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7.5a4 4 0 0 1 7.6-1.7"/><circle cx="12" cy="16" r="1"/>'],
    'list'          => ['清单', '<path d="M8 6h13M8 12h13M8 18h13"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/>'],
    'toc'           => ['目录', '<path d="M4 6h16M4 12h11M4 18h14"/>'],
    'share'         => ['分享', '<circle cx="18" cy="5" r="2.6"/><circle cx="6" cy="12" r="2.6"/><circle cx="18" cy="19" r="2.6"/><path d="m8.4 13.3 7.2 4.4M15.6 6.3l-7.2 4.4"/>'],
    'thumbs-up'     => ['点赞', '<path d="M7 11v9H4a1 1 0 0 1-1-1v-7a1 1 0 0 1 1-1h3Zm0 0 3.7-7.1A1.6 1.6 0 0 1 13.6 4.7L12.7 9h6.1a2 2 0 0 1 1.9 2.5l-1.5 6.3A2 2 0 0 1 17.3 20H7"/>'],
    'check-circle'  => ['已认证', '<circle cx="12" cy="12" r="9"/><path d="m8.5 12.2 2.4 2.4 4.8-5.2"/>'],
    'alert'         => ['提醒', '<path d="M12 3.5 2.8 19.5h18.4L12 3.5Z"/><path d="M12 10v4.2"/><circle cx="12" cy="16.8" r=".7"/>'],
    'user-plus'     => ['注册', '<circle cx="9.5" cy="8" r="3.8"/><path d="M2.5 20.5c0-3.8 3.1-6 7-6s7 2.2 7 6"/><path d="M19 8v6M16 11h6"/>'],
    'login'         => ['登录', '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="m10 17 5-5-5-5"/><path d="M15 12H3"/>'],
    'arrow-up'      => ['置顶', '<path d="M12 20V4"/><path d="m6 10 6-6 6 6"/>'],
];

$renderIconPreview = static function (string $iconVal) use ($iconLibrary): string {
    $iconVal = trim($iconVal);
    if ($iconVal === '') {
        return '';
    }
    if (stripos($iconVal, 'svg:') === 0) {
        $name = strtolower(trim(substr($iconVal, 4)));
        if (isset($iconLibrary[$name])) {
            return '<svg class="wi-mb-svg" viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $iconLibrary[$name][1] . '</svg>';
        }
        return '';
    }
    return '<span class="wi-mb-emoji">' . wiadmin_h($iconVal) . '</span>';
};

$renderBadgePreview = static function (string $badge, string $color): string {
    $badge = trim($badge);
    if ($badge === '') {
        return '<span class="wi-mb-badge-preview" hidden></span>';
    }
    $presets = ['primary', 'danger', 'success', 'warning', 'info'];
    $cls = 'wi-mb-badge-preview';
    $style = '';
    if (in_array($color, $presets, true)) {
        $cls .= ' is-' . $color;
    } elseif ($color !== '' && preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $color)) {
        $style = ' style="background:' . wiadmin_h($color) . ';color:#fff"';
    }
    return '<span class="' . $cls . '"' . $style . '>' . wiadmin_h($badge) . '</span>';
};

$menusPanelBase = \Utils\Helper::url('WiAdmin/panels/menus.php');

include __DIR__ . '/_top.php';
?>

<div class="wi-mb-topbar">
    <div class="wi-mb-tabs" role="tablist" aria-label="菜单位置">
        <?php foreach ($locationLabels as $locKey => $locTitle): ?>
            <a class="wi-mb-tab<?php echo $location === $locKey ? ' is-active' : ''; ?>"
               href="<?php echo wiadmin_h($menusPanelBase . '&location=' . $locKey); ?>"
               role="tab"
               aria-selected="<?php echo $location === $locKey ? 'true' : 'false'; ?>">
                <?php echo wiadmin_h($locTitle); ?>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="wi-mb-status">
        <?php if ($enabledCount > 0): ?>
            <?php echo wiadmin_badge('已启用 ' . $enabledCount . ' / 共 ' . count($orderedItems) . ' 项', 'green'); ?>
        <?php else: ?>
            <?php echo wiadmin_badge('当前为空 · 自动回退默认配置', 'gray'); ?>
        <?php endif; ?>
    </div>

    <div class="wi-mb-top-actions">
        <form method="post" action="<?php $security->index('/action/wiadmin?do=menu-import-default'); ?>" class="wi-inline-form">
            <input type="hidden" name="location" value="<?php echo wiadmin_h($location); ?>">
            <button type="submit" class="wi-btn wi-btn-s"
                <?php if (!empty($orderedItems)): ?>data-confirm="将以追加去重方式导入「<?php echo wiadmin_h($locationLabels[$location]); ?>」默认导航，确定继续？"<?php endif; ?>>
                一键导入默认导航
            </button>
        </form>
        <?php if (!empty($orderedItems)): ?>
            <form method="post" action="<?php $security->index('/action/wiadmin?do=menu-clear-location'); ?>" class="wi-inline-form">
                <input type="hidden" name="location" value="<?php echo wiadmin_h($location); ?>">
                <button type="submit" class="wi-btn wi-btn-s wi-danger" data-confirm="确定清空「<?php echo wiadmin_h($locationLabels[$location]); ?>」全部菜单项？清空后前台将回退默认导航。">
                    清空当前位置
                </button>
            </form>
        <?php endif; ?>
        <button type="button" class="wi-btn wi-btn-primary wi-btn-s" id="wiMenuSaveTop"<?php echo empty($orderedItems) ? ' disabled' : ''; ?>>
            保存菜单结构
        </button>
    </div>
</div>

<div class="wi-menu-builder" id="wiMenuBuilder" data-location="<?php echo wiadmin_h($location); ?>" data-max-depth="<?php echo $maxDepth; ?>">
    <!-- 左栏：WordPress 风格批量添加面板（7 类源） -->
    <aside class="wi-mb-sidebar" aria-label="添加菜单项">
        <details class="wi-mb-box" open>
            <summary class="wi-mb-box-head">
                <span>分类（<?php echo count($catTree); ?>）</span>
            </summary>
            <form method="post" action="<?php $security->index('/action/wiadmin?do=menu-batch-add'); ?>" class="wi-mb-box-body">
                <input type="hidden" name="location" value="<?php echo wiadmin_h($location); ?>">
                <input type="hidden" name="source" value="categories">
                <input type="search" class="wi-mb-filter" data-filter-list="wiMbCatList" placeholder="筛选分类名称…">
                <div class="wi-mb-checklist" id="wiMbCatList">
                    <?php if (empty($catTree)): ?>
                        <p class="wi-muted" style="padding:6px 10px">暂无分类</p>
                    <?php else: ?>
                        <?php foreach ($catTree as $cat): ?>
                            <label class="wi-mb-check-item" style="padding-left: <?php echo min(3, (int) $cat['_depth']) * 16 + 6; ?>px" data-search="<?php echo wiadmin_h(strtolower($cat['name'] . ' ' . $cat['slug'])); ?>">
                                <input type="checkbox" name="cat_ids[]" value="<?php echo (int) $cat['mid']; ?>">
                                <span class="wi-mb-check-title"><?php echo wiadmin_h($cat['name']); ?></span>
                                <small class="wi-muted">(<?php echo (int) $cat['count']; ?>)</small>
                            </label>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <?php if ($maxDepth > 0): ?>
                <label class="wi-check wi-mb-extra-opt">
                    <input type="checkbox" name="include_children" value="1" checked>
                    <span>连同子分类一起加入（最多 <?php echo ($maxDepth + 1); ?> 级）</span>
                </label>
                <?php endif; ?>
                <div class="wi-mb-box-foot">
                    <label class="wi-check"><input type="checkbox" class="wi-mb-select-all" data-target="wiMbCatList"> 全选</label>
                    <button type="submit" class="wi-btn wi-btn-s">添加到菜单</button>
                </div>
            </form>
        </details>

        <details class="wi-mb-box">
            <summary class="wi-mb-box-head">
                <span>独立页面（<?php echo count($pages); ?>）</span>
            </summary>
            <form method="post" action="<?php $security->index('/action/wiadmin?do=menu-batch-add'); ?>" class="wi-mb-box-body">
                <input type="hidden" name="location" value="<?php echo wiadmin_h($location); ?>">
                <input type="hidden" name="source" value="pages">
                <div class="wi-mb-checklist" id="wiMbPageList">
                    <?php if (empty($pages)): ?>
                        <p class="wi-muted" style="padding:6px 10px">暂无独立页面</p>
                    <?php else: ?>
                        <?php foreach ($pages as $pg): ?>
                            <label class="wi-mb-check-item">
                                <input type="checkbox" name="page_ids[]" value="<?php echo (int) $pg['cid']; ?>">
                                <span class="wi-mb-check-title"><?php echo wiadmin_h($pg['title']); ?></span>
                                <small class="wi-muted">/<?php echo wiadmin_h($pg['slug']); ?></small>
                            </label>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div class="wi-mb-box-foot">
                    <label class="wi-check"><input type="checkbox" class="wi-mb-select-all" data-target="wiMbPageList"> 全选</label>
                    <button type="submit" class="wi-btn wi-btn-s">添加到菜单</button>
                </div>
            </form>
        </details>

        <details class="wi-mb-box">
            <summary class="wi-mb-box-head">
                <span>文章（最近 <?php echo count($posts); ?> 篇）</span>
            </summary>
            <form method="post" action="<?php $security->index('/action/wiadmin?do=menu-batch-add'); ?>" class="wi-mb-box-body">
                <input type="hidden" name="location" value="<?php echo wiadmin_h($location); ?>">
                <input type="hidden" name="source" value="posts">
                <input type="search" class="wi-mb-filter" data-filter-list="wiMbPostList" placeholder="输入关键词搜索文章…">
                <div class="wi-mb-checklist" id="wiMbPostList">
                    <?php if (empty($posts)): ?>
                        <p class="wi-muted" style="padding:6px 10px">暂无已发布文章</p>
                    <?php else: ?>
                        <?php foreach ($posts as $pt): ?>
                            <?php $ptTitle = $pt['title'] !== '' ? $pt['title'] : '（无标题 #' . (int) $pt['cid'] . '）'; ?>
                            <label class="wi-mb-check-item" data-search="<?php echo wiadmin_h(strtolower($ptTitle)); ?>">
                                <input type="checkbox" name="post_ids[]" value="<?php echo (int) $pt['cid']; ?>">
                                <span class="wi-mb-check-title"><?php echo wiadmin_h($ptTitle); ?></span>
                            </label>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div class="wi-mb-box-foot">
                    <span class="wi-muted">可拖到二级下作直达项</span>
                    <button type="submit" class="wi-btn wi-btn-s">添加到菜单</button>
                </div>
            </form>
        </details>

        <details class="wi-mb-box">
            <summary class="wi-mb-box-head">
                <span>热门标签（<?php echo count($tags); ?>）</span>
            </summary>
            <form method="post" action="<?php $security->index('/action/wiadmin?do=menu-batch-add'); ?>" class="wi-mb-box-body">
                <input type="hidden" name="location" value="<?php echo wiadmin_h($location); ?>">
                <input type="hidden" name="source" value="tags">
                <input type="search" class="wi-mb-filter" data-filter-list="wiMbTagList" placeholder="筛选标签名称…">
                <div class="wi-mb-checklist" id="wiMbTagList">
                    <?php if (empty($tags)): ?>
                        <p class="wi-muted" style="padding:6px 10px">暂无标签</p>
                    <?php else: ?>
                        <?php foreach ($tags as $tg): ?>
                            <label class="wi-mb-check-item" data-search="<?php echo wiadmin_h(strtolower($tg['name'] . ' ' . $tg['slug'])); ?>">
                                <input type="checkbox" name="tag_ids[]" value="<?php echo (int) $tg['mid']; ?>">
                                <span class="wi-mb-check-title">#<?php echo wiadmin_h($tg['name']); ?></span>
                                <small class="wi-muted">(<?php echo (int) $tg['count']; ?>)</small>
                            </label>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div class="wi-mb-box-foot">
                    <label class="wi-check"><input type="checkbox" class="wi-mb-select-all" data-target="wiMbTagList"> 全选</label>
                    <button type="submit" class="wi-btn wi-btn-s">添加到菜单</button>
                </div>
            </form>
        </details>

        <details class="wi-mb-box">
            <summary class="wi-mb-box-head">
                <span>专题专栏（<?php echo count($seriesList); ?>）</span>
            </summary>
            <form method="post" action="<?php $security->index('/action/wiadmin?do=menu-batch-add'); ?>" class="wi-mb-box-body">
                <input type="hidden" name="location" value="<?php echo wiadmin_h($location); ?>">
                <input type="hidden" name="source" value="series">
                <div class="wi-mb-checklist" id="wiMbSeriesList">
                    <?php if (empty($seriesList)): ?>
                        <p class="wi-muted" style="padding:6px 10px">暂无专栏，可前往「专栏」面板创建</p>
                    <?php else: ?>
                        <?php foreach ($seriesList as $sr): ?>
                            <label class="wi-mb-check-item">
                                <input type="checkbox" name="series_ids[]" value="<?php echo (int) $sr['id']; ?>">
                                <span class="wi-mb-check-title"><?php echo wiadmin_h($sr['title'] ?? ''); ?></span>
                                <?php if (!empty($sr['slug'])): ?>
                                    <small class="wi-muted"><?php echo wiadmin_h($sr['slug']); ?></small>
                                <?php endif; ?>
                            </label>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div class="wi-mb-box-foot">
                    <label class="wi-check"><input type="checkbox" class="wi-mb-select-all" data-target="wiMbSeriesList"> 全选</label>
                    <button type="submit" class="wi-btn wi-btn-s">添加到菜单</button>
                </div>
            </form>
        </details>

        <details class="wi-mb-box">
            <summary class="wi-mb-box-head">
                <span>站内功能页（<?php echo count($funcPages); ?>）</span>
            </summary>
            <form method="post" action="<?php $security->index('/action/wiadmin?do=menu-batch-add'); ?>" class="wi-mb-box-body">
                <input type="hidden" name="location" value="<?php echo wiadmin_h($location); ?>">
                <input type="hidden" name="source" value="func">
                <div class="wi-mb-checklist" id="wiMbFuncList">
                    <?php foreach ($funcPages as $fKey => $fMeta): ?>
                        <label class="wi-mb-check-item">
                            <input type="checkbox" name="func_keys[]" value="<?php echo wiadmin_h($fKey); ?>">
                            <span class="wi-mb-check-title"><?php echo wiadmin_h($fMeta['title']); ?></span>
                            <small class="wi-muted"><?php echo wiadmin_h($fMeta['url']); ?></small>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="wi-mb-box-foot">
                    <label class="wi-check"><input type="checkbox" class="wi-mb-select-all" data-target="wiMbFuncList"> 全选</label>
                    <button type="submit" class="wi-btn wi-btn-s">添加到菜单</button>
                </div>
            </form>
        </details>

        <details class="wi-mb-box" open>
            <summary class="wi-mb-box-head">
                <span>首页与自定义链接</span>
            </summary>
            <div class="wi-mb-box-body">
                <form method="post" action="<?php $security->index('/action/wiadmin?do=menu-batch-add'); ?>" class="wi-mb-home-row">
                    <input type="hidden" name="location" value="<?php echo wiadmin_h($location); ?>">
                    <input type="hidden" name="source" value="home">
                    <span class="wi-muted">快速加入站点首页链接：</span>
                    <button type="submit" class="wi-btn wi-btn-s">+ 添加首页</button>
                </form>
                <form method="post" action="<?php $security->index('/action/wiadmin?do=menu-batch-add'); ?>" class="wi-form wi-mb-custom-form">
                    <input type="hidden" name="location" value="<?php echo wiadmin_h($location); ?>">
                    <input type="hidden" name="source" value="custom">
                    <div class="wi-form-row">
                        <label for="wiMbCustomTitle">显示名称 <em>*</em></label>
                        <input type="text" id="wiMbCustomTitle" name="custom_title" class="text" maxlength="60" required placeholder="如：服务器探针 或 限时活动">
                    </div>
                    <div class="wi-form-row">
                        <label for="wiMbCustomUrl">链接地址</label>
                        <input type="text" id="wiMbCustomUrl" name="custom_url" class="text" maxlength="255" placeholder="https://...、/status.html 或 #（分组父级）">
                    </div>
                    <div class="wi-mb-detail-grid">
                        <div class="wi-form-row">
                            <label for="wiMbCustomBadge">徽章/角标（可选）</label>
                            <input type="text" id="wiMbCustomBadge" name="custom_badge" class="text" maxlength="24" placeholder="如 NEW / 热">
                        </div>
                        <div class="wi-form-row">
                            <label for="wiMbCustomBadgeColor">角标配色</label>
                            <select id="wiMbCustomBadgeColor" name="custom_badge_color" class="text">
                                <?php foreach ($badgeColorOptions as $cKey => $cLabel): ?>
                                    <option value="<?php echo wiadmin_h($cKey); ?>"><?php echo wiadmin_h($cLabel); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="wi-mb-custom-row">
                        <label class="wi-check"><input type="checkbox" name="custom_target" value="_blank"> 新窗口打开</label>
                        <button type="submit" class="wi-btn wi-btn-s">添加到菜单</button>
                    </div>
                </form>
            </div>
        </details>
    </aside>

    <!-- 右栏：可视化拖拽菜单树 -->
    <section class="wi-card wi-mb-main">
        <div class="wi-card-head">
            <div>
                <h3><?php echo wiadmin_h($locationLabels[$location]); ?>结构（<?php echo $maxDepth > 0 ? ('支持 1~' . ($maxDepth + 1) . ' 级') : '单级排列'; ?>）</h3>
                <p class="wi-help"><?php echo wiadmin_h($locationHints[$location] ?? ''); ?></p>
            </div>
            <span class="wi-mb-dirty-tip" id="wiMenuDirtyTip" hidden>有未保存的更改</span>
        </div>

        <?php if (empty($orderedItems)): ?>
            <div class="wi-mb-empty">
                <p>当前「<?php echo wiadmin_h($locationLabels[$location]); ?>」还没有任何菜单项，前台正在显示主题默认配置。</p>
                <p class="wi-muted">建议点击右上角 <strong>「一键导入默认导航」</strong> 快速生成基础项，或从左侧勾选分类、页面、标签、专栏、功能页批量添加。</p>
            </div>
        <?php else: ?>
            <form method="post" id="wiMenuStructureForm" action="<?php $security->index('/action/wiadmin?do=menu-structure-save'); ?>">
                <input type="hidden" name="location" value="<?php echo wiadmin_h($location); ?>">
                <input type="hidden" name="structure" id="wiMenuStructureInput" value="">

                <ul class="wi-mb-tree" id="wiMenuTree">
                    <?php foreach ($orderedItems as $item): ?>
                        <?php
                        $id = (int) $item['id'];
                        $depth = (int) $item['_depth'];
                        $type = (string) $item['type'];
                        $enabled = !empty($item['enabled']);
                        $badge = trim((string) ($item['badge'] ?? ''));
                        $badgeColor = trim((string) ($item['badge_color'] ?? ''));
                        $isCustomHex = $badgeColor !== '' && strpos($badgeColor, '#') === 0;
                        ?>
                        <li class="wi-mb-item<?php echo $enabled ? '' : ' is-disabled'; ?>"
                            draggable="true"
                            data-id="<?php echo $id; ?>"
                            data-depth="<?php echo $depth; ?>"
                            data-type="<?php echo wiadmin_h($type); ?>"
                            style="--depth: <?php echo $depth; ?>">
                            <div class="wi-mb-bar">
                                <span class="wi-mb-drag" title="按住拖动排序" aria-hidden="true">⋮⋮</span>
                                <span class="wi-mb-depth-tag"><?php echo ($depth + 1); ?>级</span>
                                <span class="wi-mb-icon-preview"><?php echo $renderIconPreview((string) $item['icon']); ?></span>
                                <strong class="wi-mb-title-text"><?php echo wiadmin_h($item['title']); ?></strong>
                                <?php echo $renderBadgePreview($badge, $badgeColor); ?>
                                <span class="wi-badge wi-badge-default"><?php echo wiadmin_h($typeLabels[$type] ?? $type); ?></span>
                                <?php if (!$enabled): ?>
                                    <span class="wi-badge wi-badge-gray wi-mb-off-badge">已停用</span>
                                <?php endif; ?>
                                <?php if ($item['visibility'] === 'logged'): ?>
                                    <span class="wi-badge wi-badge-orange">仅登录</span>
                                <?php elseif ($item['visibility'] === 'guest'): ?>
                                    <span class="wi-badge wi-badge-orange">仅游客</span>
                                <?php endif; ?>

                                <div class="wi-mb-ctrl">
                                    <button type="button" class="wi-mb-btn" data-mb-act="up" title="上移">↑</button>
                                    <button type="button" class="wi-mb-btn" data-mb-act="down" title="下移">↓</button>
                                    <?php if ($maxDepth > 0): ?>
                                        <button type="button" class="wi-mb-btn" data-mb-act="outdent" title="向左升级">←</button>
                                        <button type="button" class="wi-mb-btn" data-mb-act="indent" title="向右降级为子菜单">→</button>
                                    <?php endif; ?>
                                    <button type="button" class="wi-mb-btn wi-mb-toggle-btn" data-mb-act="toggle" aria-expanded="false">编辑</button>
                                </div>
                            </div>

                            <div class="wi-mb-detail" hidden>
                                <div class="wi-mb-detail-grid">
                                    <div class="wi-form-row">
                                        <label>显示名称</label>
                                        <input type="text" class="text" data-field="title" maxlength="60" value="<?php echo wiadmin_h($item['title']); ?>">
                                    </div>
                                    <div class="wi-form-row">
                                        <label><?php echo ($type === 'custom' || $type === 'func') ? '链接地址（支持 # 作为分组父级）' : '解析地址（自动同步）'; ?></label>
                                        <?php if ($type === 'custom' || $type === 'func'): ?>
                                            <input type="text" class="text" data-field="url" maxlength="255" value="<?php echo wiadmin_h($item['url']); ?>">
                                        <?php else: ?>
                                            <input type="text" class="text" value="<?php echo wiadmin_h($item['_url_preview']); ?>" readonly>
                                        <?php endif; ?>
                                    </div>
                                    <div class="wi-form-row">
                                        <label>打开方式</label>
                                        <select class="text" data-field="target">
                                            <option value="_self"<?php echo $item['target'] !== '_blank' ? ' selected' : ''; ?>>当前窗口</option>
                                            <option value="_blank"<?php echo $item['target'] === '_blank' ? ' selected' : ''; ?>>新窗口 (_blank)</option>
                                        </select>
                                    </div>
                                    <div class="wi-form-row">
                                        <label>可见性</label>
                                        <select class="text" data-field="visibility">
                                            <?php foreach ($visibilityLabels as $vKey => $vLabel): ?>
                                                <option value="<?php echo wiadmin_h($vKey); ?>"<?php echo $item['visibility'] === $vKey ? ' selected' : ''; ?>><?php echo wiadmin_h($vLabel); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="wi-form-row">
                                        <label>徽章 / 角标文字（如 NEW、热、推荐，留空不显示）</label>
                                        <input type="text" class="text" data-field="badge" maxlength="24" value="<?php echo wiadmin_h($badge); ?>" placeholder="如 NEW / HOT / 推荐">
                                    </div>
                                    <div class="wi-form-row">
                                        <label>角标配色（预设或自定义 #HEX）</label>
                                        <div class="wi-mb-badge-row">
                                            <select class="text" data-field="badge_color_preset">
                                                <?php foreach ($badgeColorOptions as $cKey => $cLabel): ?>
                                                    <option value="<?php echo wiadmin_h($cKey); ?>"<?php echo (!$isCustomHex && $badgeColor === $cKey) ? ' selected' : ''; ?>><?php echo wiadmin_h($cLabel); ?></option>
                                                <?php endforeach; ?>
                                                <option value="__custom"<?php echo $isCustomHex ? ' selected' : ''; ?>>自定义颜色 (#HEX)</option>
                                            </select>
                                            <input type="text" class="text wi-mb-badge-hex" data-field="badge_color" maxlength="20" value="<?php echo wiadmin_h($badgeColor); ?>" placeholder="#ef4444"<?php echo $isCustomHex ? '' : ' hidden'; ?>>
                                        </div>
                                    </div>
                                </div>

                                <div class="wi-form-row">
                                    <label>菜单图标（内置 44 个线性 SVG <code>svg:名称</code> 或 Emoji / 留空）</label>
                                    <div class="wi-mb-icon-row">
                                        <input type="text" class="text" data-field="icon" maxlength="40" value="<?php echo wiadmin_h($item['icon']); ?>" placeholder="如 svg:server、svg:code 或留空">
                                        <button type="button" class="wi-btn wi-btn-s" data-mb-act="picker">选择图标 (44)</button>
                                        <button type="button" class="wi-btn wi-btn-s" data-mb-act="clear-icon">清空</button>
                                    </div>
                                    <div class="wi-mb-picker" hidden></div>
                                </div>

                                <div class="wi-mb-detail-foot">
                                    <label class="wi-check">
                                        <input type="checkbox" data-field="enabled"<?php echo $enabled ? ' checked' : ''; ?>>
                                        <span>启用该菜单项</span>
                                    </label>
                                    <a class="wi-danger wi-mb-del-link"
                                       data-confirm="确定删除菜单“<?php echo wiadmin_h($item['title']); ?>”？其子菜单将自动挂到上一级。"
                                       href="<?php $security->index('/action/wiadmin?do=menu-delete&id=' . $id); ?>">
                                        删除此项
                                    </a>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <div class="wi-mb-save-bar">
                    <span class="wi-help">提示：保存后将自动刷新导航缓存与全站页面缓存；删除父级时子菜单会自动上挂一级。</span>
                    <button type="submit" class="wi-btn wi-btn-primary" id="wiMenuSaveBottom">保存菜单结构</button>
                </div>
            </form>
        <?php endif; ?>
    </section>
</div>

<!-- 供 JS 图标选择器与即时预览使用的内置 44 个线性图标模板 -->
<script type="application/json" id="wiMenuIconLib"><?php
$libPayload = [];
foreach ($iconLibrary as $k => $meta) {
    $libPayload[] = ['name' => $k, 'label' => $meta[0], 'body' => $meta[1]];
}
echo json_encode($libPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
?></script>

<?php include __DIR__ . '/_bottom.php'; ?>

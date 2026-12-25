<?php

namespace TypechoPlugin\WiAdmin\Actions;

use Typecho\Common;
use Typecho\Db as TypechoDb;
use TypechoPlugin\WiAdmin\Action;
use TypechoPlugin\WiAdmin\Db;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 菜单管理动作处理器（WordPress 风格 3 级菜单编排 + 5 位置 + 徽章 + 标签/专栏/功能页源）
 *
 * 负责：menu-batch-add, menu-structure-save, menu-import-default, menu-clear-location
 */
class MenuActions
{
    private const ALLOWED_LOCATIONS = ['main', 'footer', 'footer_about', 'mobile_bar', 'rollbar'];
    private const ALLOWED_TYPES = ['home', 'category', 'page', 'post', 'tag', 'series', 'func', 'custom'];

    /**
     * 站内内置功能页字典
     *
     * @return array<string, array{title:string, url:string, icon:string}>
     */
    public static function funcPages(): array
    {
        return [
            'archives' => ['title' => '归档时间轴', 'url' => '/archives.html', 'icon' => 'svg:archive'],
            'tags'     => ['title' => '标签聚合', 'url' => '/tags.html', 'icon' => 'svg:tag'],
            'links'    => ['title' => '友情链接', 'url' => '/links.html', 'icon' => 'svg:link'],
            'status'   => ['title' => '服务器探针', 'url' => '/status.html', 'icon' => 'svg:activity'],
            'feed'     => ['title' => 'RSS 订阅', 'url' => '/feed/', 'icon' => 'svg:rss'],
            'sitemap'  => ['title' => '站点地图', 'url' => '/sitemap.xml', 'icon' => 'svg:globe'],
        ];
    }

    public static function normalizeLocation(string $raw): string
    {
        $loc = trim($raw);
        return in_array($loc, self::ALLOWED_LOCATIONS, true) ? $loc : 'main';
    }

    public static function sanitizeBadgeColor(string $raw): string
    {
        $val = trim($raw);
        if ($val === '') {
            return '';
        }
        $presets = ['primary', 'danger', 'success', 'warning', 'info'];
        if (in_array(strtolower($val), $presets, true)) {
            return strtolower($val);
        }
        if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $val)) {
            return strtolower($val);
        }
        return '';
    }

    public static function handle(Action $action, string $do): void
    {
        switch ($do) {
            case 'menu-batch-add':
                self::batchAdd($action);
                break;
            case 'menu-structure-save':
                self::structureSave($action);
                break;
            case 'menu-import-default':
                self::importDefault($action);
                break;
            case 'menu-clear-location':
                self::clearLocation($action);
                break;
            default:
                if ($action->isAjaxRequest()) {
                    $action->json(['ok' => false, 'message' => '未知菜单操作。'], 404);
                }
                $action->failTo('menus', '未知菜单操作。');
        }
    }

    /**
     * 批量添加菜单项（支持分类含子分类、独立页面、文章、标签、专栏、功能页、首页、自定义链接）
     */
    private static function batchAdd(Action $action): void
    {
        $request = $action->getRequest();
        $location = self::normalizeLocation((string) $request->get('location', 'main'));
        $db = $action->getDb();

        $existing = Db::menus($location, false);
        $maxSort = 0;
        foreach ($existing as $row) {
            $maxSort = max($maxSort, (int) $row['sort']);
        }
        $nextSort = $maxSort + 10;
        $inserted = 0;

        $addRow = static function (array $data) use ($location, &$nextSort, &$inserted): int {
            $title = trim((string) ($data['title'] ?? ''));
            if ($title === '') {
                return 0;
            }
            $type = (string) ($data['type'] ?? 'custom');
            if (!in_array($type, self::ALLOWED_TYPES, true)) {
                $type = 'custom';
            }
            $row = [
                'location'    => $location,
                'parent_id'   => max(0, (int) ($data['parent_id'] ?? 0)),
                'sort'        => $nextSort,
                'title'       => mb_substr($title, 0, 60),
                'type'        => $type,
                'target_id'   => max(0, (int) ($data['target_id'] ?? 0)),
                'url'         => mb_substr(trim((string) ($data['url'] ?? '')), 0, 255),
                'icon'        => mb_substr(trim((string) ($data['icon'] ?? '')), 0, 40),
                'badge'       => mb_substr(trim((string) ($data['badge'] ?? '')), 0, 24),
                'badge_color' => self::sanitizeBadgeColor((string) ($data['badge_color'] ?? '')),
                'target'      => (($data['target'] ?? '_self') === '_blank') ? '_blank' : '_self',
                'visibility'  => in_array(($data['visibility'] ?? 'all'), ['all', 'guest', 'logged'], true)
                    ? (string) $data['visibility'] : 'all',
                'enabled'     => 1,
            ];
            $nextSort += 10;
            $id = Db::saveMenu($row);
            if ($id > 0) {
                $inserted++;
            }
            return $id;
        };

        $source = (string) $request->get('source', '');

        if ($source === 'categories') {
            $catIds = array_values(array_unique(array_filter(array_map('intval', $request->getArray('cat_ids')))));
            $includeChildren = (string) $request->get('include_children', '') === '1';
            if (empty($catIds)) {
                self::respondError($action, $location, '请至少选择一个分类。');
            }

            $allCats = $db->fetchAll(
                $db->select('mid', 'name', 'slug', 'parent', 'order')
                    ->from('table.metas')
                    ->where('type = ?', 'category')
                    ->order('order', TypechoDb::SORT_ASC)
                    ->order('mid', TypechoDb::SORT_ASC)
            ) ?: [];
            $catById = [];
            $catsByParent = [];
            foreach ($allCats as $cat) {
                $mid = (int) $cat['mid'];
                $catById[$mid] = $cat;
                $catsByParent[(int) $cat['parent']][] = $cat;
            }
            $catMeta = Db::categoryMetaMap();

            // 仅主导航与页脚支持层级，其他单级位置强制扁平导入
            $maxDepth = $location === 'main' ? 3 : ($location === 'footer' ? 2 : 1);
            $selectedMap = array_fill_keys($catIds, true);
            $addedCatMenu = [];

            $insertCatTree = null;
            $insertCatTree = static function (int $mid, int $menuParentId, int $depth) use (
                &$insertCatTree,
                &$addedCatMenu,
                $catById,
                $catsByParent,
                $catMeta,
                $includeChildren,
                $maxDepth,
                $addRow
            ): void {
                if ($depth > $maxDepth || !isset($catById[$mid]) || isset($addedCatMenu[$mid])) {
                    return;
                }
                $cat = $catById[$mid];
                $icon = trim((string) ($catMeta[$mid]['icon'] ?? ''));
                if ($icon === '') {
                    $icon = $depth === 1 ? 'svg:folder' : 'svg:tag';
                }
                $menuId = $addRow([
                    'parent_id' => $menuParentId,
                    'title'     => (string) $cat['name'],
                    'type'      => 'category',
                    'target_id' => $mid,
                    'icon'      => $icon,
                ]);
                if ($menuId <= 0) {
                    return;
                }
                $addedCatMenu[$mid] = $menuId;

                if ($includeChildren && $depth < $maxDepth && !empty($catsByParent[$mid])) {
                    foreach ($catsByParent[$mid] as $child) {
                        $insertCatTree((int) $child['mid'], $menuId, $depth + 1);
                    }
                }
            };

            foreach ($catIds as $mid) {
                if (!isset($catById[$mid])) {
                    continue;
                }
                $parentMid = (int) $catById[$mid]['parent'];
                if ($includeChildren && $maxDepth > 1 && $parentMid > 0 && isset($selectedMap[$parentMid])) {
                    continue;
                }
                $insertCatTree($mid, 0, 1);
            }
        } elseif ($source === 'pages') {
            $pageIds = array_values(array_unique(array_filter(array_map('intval', $request->getArray('page_ids')))));
            if (empty($pageIds)) {
                self::respondError($action, $location, '请至少选择一个独立页面。');
            }
            foreach ($pageIds as $cid) {
                $row = $db->fetchRow(
                    $db->select('cid', 'title', 'slug')->from('table.contents')
                        ->where('cid = ?', $cid)->where('type = ?', 'page')->where('status = ?', 'publish')->limit(1)
                );
                if (!$row) {
                    continue;
                }
                $slug = strtolower((string) $row['slug']);
                $icon = 'svg:info';
                if ($slug === 'links' || $slug === 'friends') {
                    $icon = 'svg:link';
                } elseif ($slug === 'about') {
                    $icon = 'svg:user';
                } elseif ($slug === 'status') {
                    $icon = 'svg:activity';
                } elseif ($slug === 'archives' || $slug === 'archive') {
                    $icon = 'svg:archive';
                } elseif ($slug === 'tags') {
                    $icon = 'svg:tag';
                }
                $addRow([
                    'title'     => (string) $row['title'],
                    'type'      => 'page',
                    'target_id' => $cid,
                    'icon'      => $icon,
                ]);
            }
        } elseif ($source === 'posts') {
            $postIds = array_values(array_unique(array_filter(array_map('intval', $request->getArray('post_ids')))));
            if (empty($postIds)) {
                self::respondError($action, $location, '请至少选择一篇文章。');
            }
            foreach ($postIds as $cid) {
                $row = $db->fetchRow(
                    $db->select('cid', 'title')->from('table.contents')
                        ->where('cid = ?', $cid)->where('type = ?', 'post')->where('status = ?', 'publish')->limit(1)
                );
                if (!$row) {
                    continue;
                }
                $addRow([
                    'title'     => (string) ($row['title'] !== '' ? $row['title'] : '文章 #' . $cid),
                    'type'      => 'post',
                    'target_id' => $cid,
                    'icon'      => 'svg:bookmark',
                ]);
            }
        } elseif ($source === 'tags') {
            $tagIds = array_values(array_unique(array_filter(array_map('intval', $request->getArray('tag_ids')))));
            if (empty($tagIds)) {
                self::respondError($action, $location, '请至少选择一个标签。');
            }
            foreach ($tagIds as $mid) {
                $row = $db->fetchRow(
                    $db->select('mid', 'name', 'slug')->from('table.metas')
                        ->where('mid = ?', $mid)->where('type = ?', 'tag')->limit(1)
                );
                if (!$row) {
                    continue;
                }
                $addRow([
                    'title'     => (string) $row['name'],
                    'type'      => 'tag',
                    'target_id' => $mid,
                    'url'       => '/tag/' . rawurlencode((string) $row['slug']) . '/',
                    'icon'      => 'svg:tag',
                ]);
            }
        } elseif ($source === 'series') {
            $seriesIds = array_values(array_unique(array_filter(array_map('intval', $request->getArray('series_ids')))));
            if (empty($seriesIds)) {
                self::respondError($action, $location, '请至少选择一个专题专栏。');
            }
            foreach ($seriesIds as $sid) {
                $row = Db::series($sid);
                if (!$row) {
                    continue;
                }
                $slug = trim((string) ($row['slug'] ?? ''));
                $addRow([
                    'title'     => (string) ($row['title'] ?? ('专栏 #' . $sid)),
                    'type'      => 'series',
                    'target_id' => $sid,
                    'url'       => $slug !== '' ? ('/archives.html#series-' . rawurlencode($slug)) : '/archives.html',
                    'icon'      => 'svg:layers',
                ]);
            }
        } elseif ($source === 'func') {
            $funcKeys = array_values(array_unique(array_filter(array_map('trim', $request->getArray('func_keys')))));
            if (empty($funcKeys)) {
                self::respondError($action, $location, '请至少选择一个站内功能页。');
            }
            $dict = self::funcPages();
            foreach ($funcKeys as $fkey) {
                if (!isset($dict[$fkey])) {
                    continue;
                }
                $meta = $dict[$fkey];
                $addRow([
                    'title' => $meta['title'],
                    'type'  => 'func',
                    'url'   => $meta['url'],
                    'icon'  => $meta['icon'],
                ]);
            }
        } elseif ($source === 'home') {
            $addRow([
                'title' => trim((string) $request->get('title', '首页')) ?: '首页',
                'type'  => 'home',
                'icon'  => 'svg:home',
            ]);
        } elseif ($source === 'custom') {
            $title = trim((string) $request->get('custom_title', (string) $request->get('title', '')));
            $url = trim((string) $request->get('custom_url', (string) $request->get('url', '')));
            $icon = trim((string) $request->get('custom_icon', (string) $request->get('icon', 'svg:link')));
            $badge = trim((string) $request->get('custom_badge', (string) $request->get('badge', '')));
            $badgeColor = self::sanitizeBadgeColor((string) $request->get('custom_badge_color', (string) $request->get('badge_color', '')));
            $target = $request->get('custom_target') === '_blank' ? '_blank' : '_self';
            if ($title === '') {
                self::respondError($action, $location, '请填写自定义链接名称。');
            }
            if ($url === '') {
                $url = '#';
            } elseif ($url !== '#' && strpos($url, '/') !== 0) {
                $url = (string) Common::safeUrl($url);
            }
            $addRow([
                'title'       => $title,
                'type'        => 'custom',
                'url'         => $url,
                'icon'        => $icon,
                'badge'       => $badge,
                'badge_color' => $badgeColor,
                'target'      => $target,
            ]);
        } else {
            // 兼容 JSON items 数组提交
            $rawItems = $request->get('items', '');
            $items = is_array($rawItems) ? $rawItems : json_decode((string) $rawItems, true);
            if (!is_array($items) || empty($items)) {
                self::respondError($action, $location, '未收到需要添加的菜单项。');
            }
            foreach ($items as $item) {
                if (is_array($item)) {
                    $addRow($item);
                }
            }
        }

        Db::cacheFlush('menu_');
        Db::purgePageCache('menu.batch_add');
        Db::log('menu.batch_add', $location, '批量添加菜单 ' . $inserted . ' 项');
        self::respondSuccess($action, $location, '已添加 ' . $inserted . ' 个菜单项。', ['inserted' => $inserted]);
    }

    /**
     * 一次性保存菜单树结构（拖拽排序 + 1~3 级父子关系 + 行内属性 + 徽章）
     */
    private static function structureSave(Action $action): void
    {
        $request = $action->getRequest();
        $location = self::normalizeLocation((string) $request->get('location', 'main'));
        $raw = $request->get('structure', '');
        $nodes = is_array($raw) ? $raw : json_decode((string) $raw, true);

        if (!is_array($nodes)) {
            self::respondError($action, $location, '菜单结构数据格式无效，请刷新重试。');
        }

        // 清洗 badge 与 badge_color
        $cleaned = [];
        foreach ($nodes as $node) {
            if (!is_array($node)) {
                continue;
            }
            if (array_key_exists('badge', $node)) {
                $node['badge'] = mb_substr(trim((string) $node['badge']), 0, 24);
            }
            if (array_key_exists('badge_color', $node)) {
                $node['badge_color'] = self::sanitizeBadgeColor((string) $node['badge_color']);
            }
            $cleaned[] = $node;
        }

        try {
            $result = Db::saveMenuStructure($location, $cleaned);
        } catch (\Throwable $e) {
            self::respondError($action, $location, $e->getMessage());
            return;
        }

        $updated = (int) ($result['updated'] ?? 0);
        Db::cacheFlush('menu_');
        Db::purgePageCache('menu.structure_save');
        Db::log('menu.structure_save', $location, '保存菜单结构 ' . $updated . ' 项');
        self::respondSuccess($action, $location, '菜单结构已保存（共更新 ' . $updated . ' 项）。', ['updated' => $updated]);
    }

    /**
     * 一键导入当前默认导航
     */
    private static function importDefault(Action $action): void
    {
        $request = $action->getRequest();
        $location = self::normalizeLocation((string) $request->get('location', 'main'));
        if ((string) $request->get('replace', '') === '1') {
            Db::clearMenusByLocation($location);
        }
        $count = Db::importDefaultMenus($location);
        Db::cacheFlush('menu_');
        Db::purgePageCache('menu.import');
        Db::log('menu.import', $location, '导入默认菜单 ' . $count . ' 项');
        self::respondSuccess($action, $location, '已导入默认菜单 ' . $count . ' 项。', ['inserted' => $count]);
    }

    /**
     * 清空指定位置的菜单（前台自动回退默认导航）
     */
    private static function clearLocation(Action $action): void
    {
        $request = $action->getRequest();
        $location = self::normalizeLocation((string) $request->get('location', 'main'));
        $count = Db::clearMenusByLocation($location);
        Db::cacheFlush('menu_');
        Db::purgePageCache('menu.clear');
        Db::log('menu.clear', $location, '清空菜单 ' . $count . ' 项');
        self::respondSuccess($action, $location, '已清空当前位置菜单（共 ' . $count . ' 项），前台将回退默认导航。', ['deleted' => $count]);
    }

    private static function respondSuccess(Action $action, string $location, string $message, array $extra = []): void
    {
        if ($action->isAjaxRequest()) {
            $action->json(array_merge(['ok' => true, 'message' => $message], $extra));
        }
        $action->backTo('menus', $message, 'success', 'location=' . $location);
    }

    private static function respondError(Action $action, string $location, string $message, int $status = 400): void
    {
        if ($action->isAjaxRequest()) {
            $action->json(['ok' => false, 'message' => $message], $status);
        }
        $action->failTo('menus', $message, 'location=' . $location);
    }
}

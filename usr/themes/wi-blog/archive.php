<?php
/**
 * WiBlog 归档页模板（分类 / 标签 / 作者 / 日期）
 *
 * 支持：自定义分类独立布局（term_item_styles）、分类页高级多维筛选（主分类/子分类/标签/自定义字段/排序）
 * 与真实分页查询、以及分类页顶部/底部响应式广告位。
 *
 * @package WiBlog
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

if (!function_exists('wi_theme_options')) {
    require_once __DIR__ . '/inc/theme-options.php';
}

$this->need('header.php');

$themeOpts = wi_theme_options();
$archiveTitle = trim((string) wi_archive_title($this));
$archiveDesc = trim((string) wi_archive_desc($this));
$archiveTotal = intval($this->getTotal());
$isCategory = $this->is('category');
$archiveSlug = $isCategory ? (string) $this->getArchiveSlug() : '';
$categoryMeta = $isCategory ? wi_category_meta_by_slug($archiveSlug) : [];
$heroCover = wi_safe_cover(isset($categoryMeta['cover']) ? $categoryMeta['cover'] : '');
$heroIcon = isset($categoryMeta['icon']) ? trim((string) $categoryMeta['icon']) : '';
$heroColor = wi_safe_color(isset($categoryMeta['color']) ? $categoryMeta['color'] : '');
if ($isCategory && isset($categoryMeta['seo_desc']) && trim((string) $categoryMeta['seo_desc']) !== '') {
    $archiveDesc = trim((string) $categoryMeta['seo_desc']);
}
$childCategories = $isCategory ? wi_child_categories($archiveSlug) : [];
$fallbackCategories = wi_top_categories(6);

// 分类独立布局覆盖
$termStyle = $isCategory ? wi_term_item_style($archiveSlug) : [];
$overrideStyle = isset($termStyle['list_style']) ? (string) $termStyle['list_style'] : '';
$overrideCols = isset($termStyle['list_columns']) ? intval($termStyle['list_columns']) : 0;
$overrideRatio = isset($termStyle['thumb_ratio']) ? (string) $termStyle['thumb_ratio'] : '';

// 匹配分类页高级筛选规则（精确 slug 优先，其次 '*' 通用规则）
$filterRule = null;
if ($isCategory && !empty($themeOpts['enable_archive_filter'])) {
    $rules = isset($themeOpts['archive_filter_rules']) && is_array($themeOpts['archive_filter_rules'])
        ? $themeOpts['archive_filter_rules']
        : [];
    $wildcardRule = null;
    foreach ($rules as $r) {
        if (!is_array($r)) {
            continue;
        }
        $rSlug = trim((string) ($r['cat_slug'] ?? ''));
        if ($rSlug === $archiveSlug) {
            $filterRule = $r;
            break;
        }
        if ($rSlug === '*' && $wildcardRule === null) {
            $wildcardRule = $r;
        }
    }
    if ($filterRule === null && $wildcardRule !== null) {
        $filterRule = $wildcardRule;
    }
}

$customFilterDefsByKey = [];
if (!empty($themeOpts['custom_filter_defs']) && is_array($themeOpts['custom_filter_defs'])) {
    foreach ($themeOpts['custom_filter_defs'] as $def) {
        if (!is_array($def)) {
            continue;
        }
        $dk = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string) ($def['key'] ?? '')));
        $dn = trim((string) ($def['name'] ?? ''));
        $dopts = isset($def['options']) && is_array($def['options']) ? array_values(array_filter(array_map('trim', $def['options']))) : [];
        if ($dk !== '' && $dn !== '' && !empty($dopts)) {
            $customFilterDefsByKey[$dk] = [
                'key'     => $dk,
                'name'    => $dn,
                'options' => $dopts,
            ];
        }
    }
}

// 解析当前筛选查询参数
$shopEnabledArchive = $isCategory && function_exists('wi_wishop_enabled') && wi_wishop_enabled();
$activeTag = ($isCategory && isset($_GET['wtag'])) ? trim((string) $_GET['wtag']) : '';
$activeSort = ($isCategory && isset($_GET['wsort'])) ? trim((string) $_GET['wsort']) : '';
if (!in_array($activeSort, ['date', 'views', 'likes', 'favs', 'modified'], true)) {
    $activeSort = '';
}
$activePrice = ($shopEnabledArchive && isset($_GET['wprice'])) ? trim((string) $_GET['wprice']) : '';
if (!in_array($activePrice, ['free', 'vip_free', 'vip_rate', 'vip_only', 'boosvip_free'], true)) {
    $activePrice = '';
}
$activeCustomFilters = [];
if ($isCategory && !empty($customFilterDefsByKey)) {
    foreach ($customFilterDefsByKey as $dk => $def) {
        $param = 'wf_' . $dk;
        if (isset($_GET[$param])) {
            $val = trim((string) $_GET[$param]);
            if ($val !== '' && in_array($val, $def['options'], true)) {
                $activeCustomFilters[$dk] = $val;
            }
        }
    }
}
$hasActiveFilter = $isCategory && ($activeTag !== '' || $activeSort !== '' || $activePrice !== '' || !empty($activeCustomFilters));
$filterPage = max(1, isset($_GET['wpage']) ? intval($_GET['wpage']) : 1);

// 构造筛选 URL 生成器
$baseCatUrl = $isCategory ? wi_category_url($archiveSlug) : '';
$buildFilterUrl = function (array $changes) use ($baseCatUrl, $activeTag, $activeSort, $activePrice, $activeCustomFilters) {
    $params = [];
    if ($activeTag !== '') {
        $params['wtag'] = $activeTag;
    }
    if ($activeSort !== '') {
        $params['wsort'] = $activeSort;
    }
    if ($activePrice !== '') {
        $params['wprice'] = $activePrice;
    }
    foreach ($activeCustomFilters as $k => $v) {
        $params['wf_' . $k] = $v;
    }
    foreach ($changes as $k => $v) {
        if ($v === '' || $v === null) {
            unset($params[$k]);
        } else {
            $params[$k] = $v;
        }
    }
    if (!array_key_exists('wpage', $changes)) {
        unset($params['wpage']);
    }
    if (empty($params)) {
        return $baseCatUrl;
    }
    return $baseCatUrl . '?' . http_build_query($params);
};

// 高级筛选条数据准备
$filterTopCats = [];
$filterChildCats = [];
$filterTags = [];
$filterCustomRows = [];
$filterShowSort = false;

if ($filterRule !== null) {
    $allCatData = wi_all_categories_cached();
    $catBySlug = [];
    foreach ($allCatData['rows'] as $cr) {
        $catBySlug[$cr['slug']] = $cr;
    }

    if (!empty($filterRule['top_cat_slugs']) && is_array($filterRule['top_cat_slugs'])) {
        foreach ($filterRule['top_cat_slugs'] as $ts) {
            $ts = trim((string) $ts);
            if ($ts !== '' && isset($catBySlug[$ts])) {
                $filterTopCats[] = $catBySlug[$ts];
            }
        }
    }

    if (!empty($filterRule['show_child_cats']) && !empty($childCategories)) {
        $filterChildCats = $childCategories;
        $cOrderby = isset($filterRule['child_orderby']) ? (string) $filterRule['child_orderby'] : 'order';
        $cOrder = (isset($filterRule['child_order']) && strtoupper((string) $filterRule['child_order']) === 'DESC') ? -1 : 1;
        usort($filterChildCats, function ($a, $b) use ($cOrderby, $cOrder) {
            switch ($cOrderby) {
                case 'mid':
                    $cmp = intval($a['mid']) <=> intval($b['mid']);
                    break;
                case 'name':
                    $cmp = strcmp((string) $a['name'], (string) $b['name']);
                    break;
                case 'slug':
                    $cmp = strcmp((string) $a['slug'], (string) $b['slug']);
                    break;
                case 'count':
                    $cmp = intval($a['count']) <=> intval($b['count']);
                    break;
                case 'order':
                default:
                    $cmp = intval($a['order'] ?? 0) <=> intval($b['order'] ?? 0);
                    break;
            }
            return $cmp * $cOrder;
        });
    }

    if (!empty($filterRule['show_tags'])) {
        $tagCacheKey = 'cat_filter_tags_' . md5($archiveSlug);
        $cachedTags = wi_cache_get($tagCacheKey);
        if (is_array($cachedTags)) {
            $filterTags = $cachedTags;
        } else {
            try {
                $db = \Typecho\Db::get();
                $prefix = $db->getPrefix();
                $catMid = isset($allCatData['by_slug'][$archiveSlug]) ? intval($allCatData['by_slug'][$archiveSlug]) : 0;
                if ($catMid > 0) {
                    $mids = [$catMid];
                    foreach ($childCategories as $ch) {
                        $mids[] = intval($ch['mid']);
                    }
                    $midsSql = implode(',', array_unique($mids));
                    $tRows = $db->fetchAll(
                        $db->query(
                            "SELECT m.mid, m.name, m.slug, COUNT(DISTINCT r2.cid) AS cnt "
                            . "FROM `{$prefix}metas` m "
                            . "INNER JOIN `{$prefix}relationships` r2 ON r2.mid = m.mid "
                            . "INNER JOIN `{$prefix}relationships` r1 ON r1.cid = r2.cid AND r1.mid IN ({$midsSql}) "
                            . "INNER JOIN `{$prefix}contents` c ON c.cid = r2.cid AND c.type = 'post' AND c.status = 'publish' "
                            . "WHERE m.type = 'tag' "
                            . "GROUP BY m.mid, m.name, m.slug "
                            . "ORDER BY cnt DESC, m.mid ASC LIMIT 16"
                        )
                    ) ?: [];
                    foreach ($tRows as $tr) {
                        $filterTags[] = [
                            'name'  => (string) $tr['name'],
                            'slug'  => (string) $tr['slug'],
                            'count' => intval($tr['cnt']),
                        ];
                    }
                }
                wi_cache_set($tagCacheKey, $filterTags, 180);
            } catch (\Throwable $e) {
                $filterTags = [];
            }
        }
    }

    if (!empty($filterRule['custom_fields']) && is_array($filterRule['custom_fields'])) {
        foreach ($filterRule['custom_fields'] as $cfKey) {
            $cfKey = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string) $cfKey));
            if ($cfKey !== '' && isset($customFilterDefsByKey[$cfKey])) {
                $filterCustomRows[] = $customFilterDefsByKey[$cfKey];
            }
        }
    }

    $filterShowSort = array_key_exists('show_sort', $filterRule) ? (bool) $filterRule['show_sort'] : true;
}

$showFilterBox = ($filterRule !== null && (
    !empty($filterTopCats)
    || !empty($filterChildCats)
    || !empty($filterTags)
    || !empty($filterCustomRows)
    || $filterShowSort
)) || $shopEnabledArchive;

// 若存在真实筛选参数，则执行精准过滤 SQL 与分页
$filteredItems = [];
$filteredTotal = $archiveTotal;
$filteredTotalPages = 1;
$perPage = max(1, intval($this->options->pageSize ?? 12));

if ($hasActiveFilter) {
    try {
        $db = \Typecho\Db::get();
        $prefix = $db->getPrefix();
        $allCatData = wi_all_categories_cached();
        $catMid = isset($allCatData['by_slug'][$archiveSlug]) ? intval($allCatData['by_slug'][$archiveSlug]) : 0;

        if ($catMid > 0) {
            $mids = [$catMid];
            foreach ($childCategories as $ch) {
                $mids[] = intval($ch['mid']);
            }
            $midsSql = implode(',', array_unique($mids));

            $where = [
                "c.type = 'post'",
                "c.status = 'publish'",
                'c.created < ' . intval(time()),
                "(c.password IS NULL OR c.password = '')",
                "EXISTS (SELECT 1 FROM `{$prefix}relationships` r_cat WHERE r_cat.cid = c.cid AND r_cat.mid IN ({$midsSql}))",
            ];

            if ($activeTag !== '') {
                $tagRow = $db->fetchRow(
                    $db->select('mid')->from('table.metas')->where('type = ?', 'tag')->where('slug = ?', $activeTag)->limit(1)
                );
                if ($tagRow && intval($tagRow['mid']) > 0) {
                    $where[] = "EXISTS (SELECT 1 FROM `{$prefix}relationships` r_tag WHERE r_tag.cid = c.cid AND r_tag.mid = " . intval($tagRow['mid']) . ")";
                } else {
                    $where[] = '1 = 0';
                }
            }

            $cfIdx = 0;
            foreach ($activeCustomFilters as $cfKey => $cfVal) {
                $cfIdx += 1;
                $alias = 'f_cf_' . $cfIdx;
                $safeKey = $db->getAdapter()->quoteValue($cfKey);
                $safeVal = $db->getAdapter()->quoteValue($cfVal);
                $where[] = "EXISTS (SELECT 1 FROM `{$prefix}fields` {$alias} WHERE {$alias}.cid = c.cid AND {$alias}.name = {$safeKey} AND {$alias}.str_value = {$safeVal})";
            }

            // 商城 6 档价格筛选（软桥接 WiShop\Plugin::filterArchivePriceSql()）
            if ($activePrice !== '' && $shopEnabledArchive
                && class_exists('\TypechoPlugin\WiShop\Plugin')
                && method_exists('\TypechoPlugin\WiShop\Plugin', 'filterArchivePriceSql')) {
                try {
                    $priceFilterRes = \TypechoPlugin\WiShop\Plugin::filterArchivePriceSql($activePrice);
                    if (is_array($priceFilterRes)) {
                        if (isset($priceFilterRes['sql']) && is_string($priceFilterRes['sql']) && trim($priceFilterRes['sql']) !== '') {
                            $where[] = '(' . trim($priceFilterRes['sql']) . ')';
                        } elseif (isset($priceFilterRes['cids']) && is_array($priceFilterRes['cids'])) {
                            $pCids = array_values(array_filter(array_map('intval', $priceFilterRes['cids']), static function ($v) {
                                return $v > 0;
                            }));
                            $where[] = !empty($pCids) ? ('c.cid IN (' . implode(',', array_unique($pCids)) . ')') : '1 = 0';
                        } elseif (!isset($priceFilterRes['sql']) && !isset($priceFilterRes['cids'])) {
                            $pCids = array_values(array_filter(array_map('intval', $priceFilterRes), static function ($v) {
                                return $v > 0;
                            }));
                            $where[] = !empty($pCids) ? ('c.cid IN (' . implode(',', array_unique($pCids)) . ')') : '1 = 0';
                        }
                    }
                } catch (\Throwable $e) {
                    // 软桥接异常安全降级
                }
            }

            $whereStr = implode(' AND ', $where);

            $countRow = $db->fetchRow(
                $db->query("SELECT COUNT(*) AS total FROM `{$prefix}contents` c WHERE {$whereStr}")
            );
            $filteredTotal = $countRow ? intval($countRow['total']) : 0;
            $filteredTotalPages = max(1, intval(ceil($filteredTotal / $perPage)));
            if ($filterPage > $filteredTotalPages) {
                $filterPage = $filteredTotalPages;
            }
            $offset = ($filterPage - 1) * $perPage;

            if ($filteredTotal > 0) {
                $rows = [];
                if (in_array($activeSort, ['views', 'likes', 'favs'], true)) {
                    // 延迟关联：先仅按 cid 与字段指标排序取 LIMIT，再按主键回表，消除 LONGTEXT 落盘临时表
                    $idRows = $db->fetchAll(
                        $db->query(
                            "SELECT c.cid FROM `{$prefix}contents` c "
                            . "LEFT JOIN `{$prefix}fields` f_s ON f_s.cid = c.cid AND f_s.name = '{$activeSort}' "
                            . "WHERE {$whereStr} "
                            . "ORDER BY GREATEST(COALESCE(f_s.int_value, 0), CAST(COALESCE(NULLIF(f_s.str_value, ''), '0') AS UNSIGNED)) DESC, c.created DESC, c.cid DESC "
                            . "LIMIT {$perPage} OFFSET {$offset}"
                        )
                    ) ?: [];
                    $orderedCids = [];
                    foreach ($idRows as $ir) {
                        $icid = intval($ir['cid'] ?? 0);
                        if ($icid > 0) {
                            $orderedCids[] = $icid;
                        }
                    }
                    if (!empty($orderedCids)) {
                        $cidIn = implode(',', $orderedCids);
                        $fetched = $db->fetchAll(
                            $db->query(
                                "SELECT c.cid, c.title, c.slug, c.created, c.modified, c.text, c.commentsNum, c.password "
                                . "FROM `{$prefix}contents` c WHERE c.cid IN ({$cidIn})"
                            )
                        ) ?: [];
                        $byCid = [];
                        foreach ($fetched as $fr) {
                            $byCid[intval($fr['cid'])] = $fr;
                        }
                        foreach ($orderedCids as $icid) {
                            if (isset($byCid[$icid])) {
                                $rows[] = $byCid[$icid];
                            }
                        }
                    }
                } else {
                    $orderSql = ($activeSort === 'modified')
                        ? 'c.modified DESC, c.created DESC, c.cid DESC'
                        : 'c.created DESC, c.cid DESC';
                    $rows = $db->fetchAll(
                        $db->query(
                            "SELECT c.cid, c.title, c.slug, c.created, c.modified, c.text, c.commentsNum, c.password "
                            . "FROM `{$prefix}contents` c WHERE {$whereStr} "
                            . "ORDER BY {$orderSql} LIMIT {$perPage} OFFSET {$offset}"
                        )
                    ) ?: [];
                }

                $cids = [];
                foreach ($rows as $r) {
                    $cids[] = intval($r['cid']);
                }
                if (!empty($cids)) {
                    wi_prefetch_post_fields($cids);
                    wi_prefetch_post_categories($cids);
                }
                foreach ($rows as $r) {
                    $filteredItems[] = wi_home_row_to_item($r);
                }
            }
        }
    } catch (\Throwable $e) {
        $filteredItems = [];
        $filteredTotal = 0;
    }
    $archiveTotal = $filteredTotal;
}

$heroClasses = 'archive-hero';
if ($heroCover !== '') {
    $heroClasses .= ' has-cover';
}
if ($heroColor !== '') {
    $heroClasses .= ' has-accent';
}

$heroStyles = [];
if ($heroCover !== '') {
    $heroStyles[] = "background-image:url('" . wi_esc($heroCover) . "')";
}
if ($heroColor !== '') {
    $heroStyles[] = '--archive-accent:' . wi_esc($heroColor);
}
$heroStyleAttr = !empty($heroStyles) ? ' style="' . implode(';', $heroStyles) . '"' : '';

$gridMeta = wi_post_grid_attrs($overrideStyle, $overrideCols);
$gridInlineStyle = '--list-cols:' . intval($gridMeta['cols']);
if ($overrideRatio !== '') {
    $gridInlineStyle .= ';--wi-thumb-ratio:' . wi_esc($overrideRatio);
}
$cardOverrideOpts = [
    'title_tag' => 'h2',
    'style'     => $gridMeta['style'],
];
foreach (['show_cat', 'show_excerpt', 'show_badge', 'show_meta_bar'] as $ck) {
    if (array_key_exists($ck, $termStyle)) {
        $cardOverrideOpts[$ck] = (bool) $termStyle[$ck];
    }
}
?>
<main id="main" class="site-main inner-main">

    <div class="container archive-hero-wrap">
        <section class="<?php echo wi_esc($heroClasses); ?>"<?php echo $heroStyleAttr; ?>>
            <div class="archive-hero-inner">
                <nav class="breadcrumb" aria-label="当前位置">
                    <a href="<?php echo wi_esc(wi_home_url()); ?>">首页</a>
                    <span class="breadcrumb-sep" aria-hidden="true">/</span>
                    <span class="current" aria-current="page"><?php echo wi_esc($archiveTitle); ?></span>
                </nav>

                <div class="archive-head-row">
                    <?php if ($heroIcon !== ''): ?>
                        <span class="archive-icon"<?php if ($heroColor !== ''): ?> style="background:<?php echo wi_esc($heroColor); ?>"<?php endif; ?>><?php echo function_exists('wi_render_nav_icon') ? wi_render_nav_icon($heroIcon) : wi_esc($heroIcon); ?></span>
                    <?php endif; ?>
                    <h1 class="archive-title"><?php echo wi_esc($archiveTitle); ?></h1>
                    <span class="archive-count">共 <?php echo $archiveTotal; ?> 篇</span>
                </div>

                <?php if ($archiveDesc !== ''): ?>
                    <p class="archive-desc"><?php echo wi_esc($archiveDesc); ?></p>
                <?php endif; ?>

                <?php if (!empty($childCategories) && empty($filterChildCats)): ?>
                    <nav class="archive-subcats" aria-label="子分类快捷切换">
                        <span class="archive-subcats-label"><?php echo wi_icon('folder'); ?>子分类</span>
                        <div class="archive-subcats-list">
                            <?php foreach ($childCategories as $child): ?>
                                <?php $childIcon = isset($child['meta']['icon']) ? trim((string) $child['meta']['icon']) : ''; ?>
                                <a class="chip" href="<?php echo wi_esc($child['url']); ?>">
                                    <?php if ($childIcon !== ''): ?><span class="archive-subcat-icon"><?php echo function_exists('wi_render_nav_icon') ? wi_render_nav_icon($childIcon) : wi_esc($childIcon); ?></span><?php endif; ?>
                                    <span><?php echo wi_esc($child['name']); ?></span>
                                    <span class="side-cat-count"><?php echo intval($child['count']); ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </nav>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <?php if ($showFilterBox): ?>
        <div class="container">
            <section class="wi-archive-filter" aria-label="分类高级筛选">
                <?php if (!empty($filterTopCats)): ?>
                    <div class="wi-filter-row">
                        <span class="wi-filter-name">主分类</span>
                        <div class="wi-filter-links">
                            <?php foreach ($filterTopCats as $tc): ?>
                                <a class="wi-filter-pill<?php echo $tc['slug'] === $archiveSlug ? ' is-active' : ''; ?>" href="<?php echo wi_esc($tc['url']); ?>"><?php echo wi_esc($tc['name']); ?></a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($filterChildCats)): ?>
                    <div class="wi-filter-row">
                        <span class="wi-filter-name">子分类</span>
                        <div class="wi-filter-links">
                            <a class="wi-filter-pill is-active" href="<?php echo wi_esc($baseCatUrl); ?>">全部</a>
                            <?php foreach ($filterChildCats as $cc): ?>
                                <a class="wi-filter-pill" href="<?php echo wi_esc($cc['url']); ?>"><?php echo wi_esc($cc['name']); ?><em><?php echo intval($cc['count']); ?></em></a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($filterTags)): ?>
                    <div class="wi-filter-row">
                        <span class="wi-filter-name">标签</span>
                        <div class="wi-filter-links">
                            <a class="wi-filter-pill<?php echo $activeTag === '' ? ' is-active' : ''; ?>" href="<?php echo wi_esc($buildFilterUrl(['wtag' => ''])); ?>">全部</a>
                            <?php foreach ($filterTags as $ft): ?>
                                <a class="wi-filter-pill<?php echo $activeTag === $ft['slug'] ? ' is-active' : ''; ?>" href="<?php echo wi_esc($buildFilterUrl(['wtag' => $ft['slug']])); ?>"><?php echo wi_esc($ft['name']); ?></a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php foreach ($filterCustomRows as $cfRow): ?>
                    <?php $curCfVal = isset($activeCustomFilters[$cfRow['key']]) ? $activeCustomFilters[$cfRow['key']] : ''; ?>
                    <div class="wi-filter-row">
                        <span class="wi-filter-name"><?php echo wi_esc($cfRow['name']); ?></span>
                        <div class="wi-filter-links">
                            <a class="wi-filter-pill<?php echo $curCfVal === '' ? ' is-active' : ''; ?>" href="<?php echo wi_esc($buildFilterUrl(['wf_' . $cfRow['key'] => ''])); ?>">全部</a>
                            <?php foreach ($cfRow['options'] as $optVal): ?>
                                <a class="wi-filter-pill<?php echo $curCfVal === $optVal ? ' is-active' : ''; ?>" href="<?php echo wi_esc($buildFilterUrl(['wf_' . $cfRow['key'] => $optVal])); ?>"><?php echo wi_esc($optVal); ?></a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <?php if ($shopEnabledArchive): ?>
                    <?php
                    $priceOptions = [
                        ''             => '全部',
                        'free'         => '免费',
                        'vip_free'     => 'VIP免费',
                        'vip_rate'     => 'VIP折扣',
                        'vip_only'     => 'VIP专属',
                        'boosvip_free' => '永久免费',
                    ];
                    ?>
                    <div class="wi-filter-row">
                        <span class="wi-filter-name">权限</span>
                        <div class="wi-filter-links">
                            <?php foreach ($priceOptions as $pKey => $pLabel): ?>
                                <a class="wi-filter-pill<?php echo $activePrice === $pKey ? ' is-active' : ''; ?>" href="<?php echo wi_esc($buildFilterUrl(['wprice' => $pKey])); ?>"><?php echo wi_esc($pLabel); ?></a>
                            <?php endforeach; ?>
                            <?php if ($hasActiveFilter && !$filterShowSort): ?>
                                <a class="wi-filter-reset" href="<?php echo wi_esc($baseCatUrl); ?>">重置筛选</a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($filterShowSort): ?>
                    <?php
                    $sortOptions = [
                        ''         => '默认最新',
                        'views'    => '最多阅读',
                        'likes'    => '最多点赞',
                        'favs'     => '最多收藏',
                        'modified' => '最近更新',
                    ];
                    ?>
                    <div class="wi-filter-row">
                        <span class="wi-filter-name">排序</span>
                        <div class="wi-filter-links">
                            <?php foreach ($sortOptions as $sKey => $sLabel): ?>
                                <a class="wi-filter-pill<?php echo $activeSort === $sKey ? ' is-active' : ''; ?>" href="<?php echo wi_esc($buildFilterUrl(['wsort' => $sKey])); ?>"><?php echo wi_esc($sLabel); ?></a>
                            <?php endforeach; ?>
                            <?php if ($hasActiveFilter): ?>
                                <a class="wi-filter-reset" href="<?php echo wi_esc($baseCatUrl); ?>">重置筛选</a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    <?php endif; ?>

    <section class="container archive-content">
        <?php wi_render_ad('archive_top'); ?>

        <?php if ($hasActiveFilter): ?>
            <?php if (!empty($filteredItems)): ?>
                <div class="<?php echo wi_esc($gridMeta['class']); ?>" id="postGrid" style="<?php echo $gridInlineStyle; ?>">
                    <?php foreach ($filteredItems as $fIdx => $fItem): ?>
                        <?php
                        wi_render_post_card($fItem, array_merge($cardOverrideOpts, [
                            'priority' => ($fIdx === 0),
                            'eager'    => ($fIdx < 2),
                        ]));
                        ?>
                    <?php endforeach; ?>
                </div>

                <?php if ($filteredTotalPages > 1): ?>
                    <div class="section-more">
                        <nav class="pagination" aria-label="筛选结果分页">
                            <?php if ($filterPage > 1): ?>
                                <span class="page-item is-prev"><a href="<?php echo wi_esc($buildFilterUrl(['wpage' => $filterPage - 1])); ?>">上一页</a></span>
                            <?php endif; ?>
                            <?php
                            $startP = max(1, $filterPage - 2);
                            $endP = min($filteredTotalPages, $filterPage + 2);
                            for ($p = $startP; $p <= $endP; $p++):
                            ?>
                                <?php if ($p === $filterPage): ?>
                                    <span class="page-item is-current"><span><?php echo $p; ?></span></span>
                                <?php else: ?>
                                    <span class="page-item"><a href="<?php echo wi_esc($buildFilterUrl(['wpage' => $p])); ?>"><?php echo $p; ?></a></span>
                                <?php endif; ?>
                            <?php endfor; ?>
                            <?php if ($filterPage < $filteredTotalPages): ?>
                                <span class="page-item is-next"><a href="<?php echo wi_esc($buildFilterUrl(['wpage' => $filterPage + 1])); ?>">下一页</a></span>
                            <?php endif; ?>
                        </nav>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-state-icon" aria-hidden="true"><?php echo wi_icon('folder'); ?></div>
                    <h2>没有匹配筛选条件的文章</h2>
                    <p>当前筛选组合下暂无内容，请放宽条件或重置筛选。</p>
                    <div class="empty-state-actions">
                        <a class="btn btn-primary" href="<?php echo wi_esc($baseCatUrl); ?>">重置筛选</a>
                    </div>
                </div>
            <?php endif; ?>
        <?php elseif ($this->have()): ?>
            <?php
            wi_prefetch_post_fields($this);
            wi_prefetch_post_categories($this);
            ?>
            <div class="<?php echo wi_esc($gridMeta['class']); ?>" id="postGrid" style="<?php echo $gridInlineStyle; ?>">
                <?php $cardIdx = 0; while ($this->next()): ?>
                    <?php
                    wi_render_post_card($this, array_merge($cardOverrideOpts, [
                        'priority' => ($cardIdx === 0),
                        'eager'    => ($cardIdx < 2),
                    ]));
                    $cardIdx++;
                    ?>
                <?php endwhile; ?>
            </div>

            <div class="section-more">
                <?php wi_render_pagination($this); ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true"><?php echo wi_icon('folder'); ?></div>
                <h2>这里还没有内容</h2>
                <p>暂时没有找到符合当前条件的文章，可以浏览其他分类，或返回首页继续查看。</p>
                <?php if (!empty($fallbackCategories)): ?>
                    <div class="empty-state-hots">
                        <?php foreach ($fallbackCategories as $cat): ?>
                            <a class="chip" href="<?php echo wi_esc($cat['url']); ?>">
                                <?php echo wi_esc($cat['name']); ?>
                                <span class="side-cat-count"><?php echo intval($cat['count']); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <div class="empty-state-actions">
                    <a class="btn btn-primary" href="<?php echo wi_esc(wi_home_url()); ?>"><?php echo wi_icon('home'); ?>返回首页</a>
                </div>
            </div>
        <?php endif; ?>

        <?php wi_render_ad('archive_bottom'); ?>
    </section>

</main>
<?php $this->need('footer.php'); ?>

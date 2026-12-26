<?php
/**
 * WiBlog 文章侧边栏小工具渲染引擎（9 类非商城小工具 + 预览草稿支持）
 *
 * 严格兼容 PHP 7.4+，所有数据库查询均带 RAM 缓存与 SQL 参数/白名单防护。
 *
 * @package WiBlog
 */

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

if (!function_exists('wi_theme_options') && file_exists(__DIR__ . '/theme-options.php')) {
    require_once __DIR__ . '/theme-options.php';
}

/**
 * 默认文章侧边栏小工具组合（与原线上 4 卡片结构无缝衔接，外加 1 个默认关闭的排行榜）
 */
if (!function_exists('wi_default_sidebar_widgets')) {
    function wi_default_sidebar_widgets(): array
    {
        return [
            [
                'id'      => 'sb-pay-1',
                'type'    => 'sidebar_post_pay',
                'enabled' => true,
                'config'  => [
                    'is_downurl_count' => true,
                    'is_modified_date' => true,
                    'is_sales_count'   => true,
                    'resize_position'  => 'bottom',
                    'footer_text'      => '',
                ],
            ],
            [
                'id'      => 'sb-toc-1',
                'type'    => 'sidebar_toc',
                'enabled' => true,
                'config'  => [
                    'title'     => '文章目录',
                    'max_depth' => 3,
                    'sticky'    => true,
                ],
            ],
            [
                'id'      => 'sb-author-1',
                'type'    => 'sidebar_author',
                'enabled' => true,
                'config'  => [
                    'title'         => '作者信息',
                    'bio'           => '',
                    'show_posts'    => true,
                    'show_comments' => true,
                    'show_favs'     => true,
                    'show_more_btn' => true,
                ],
            ],
            [
                'id'      => 'sb-posts-1',
                'type'    => 'sidebar_posts',
                'enabled' => true,
                'config'  => [
                    'title'         => '同分类推荐',
                    'category_slug' => '',
                    'orderby'       => 'date',
                    'count'         => 5,
                    'show_thumb'    => true,
                ],
            ],
            [
                'id'      => 'sb-cats-1',
                'type'    => 'sidebar_categories',
                'enabled' => true,
                'config'  => [
                    'title'           => '内容分类',
                    'limit'           => 10,
                    'show_count'      => true,
                    'only_with_posts' => true,
                ],
            ],
            [
                'id'      => 'sb-rank-1',
                'type'    => 'sidebar_ranking',
                'enabled' => false,
                'config'  => [
                    'title'       => '热门阅读榜',
                    'orderby'     => 'views',
                    'count'       => 6,
                    'show_metric' => true,
                ],
            ],
        ];
    }
}

/**
 * 内部辅助：布尔值安全解析
 */
if (!function_exists('wi_sb_bool')) {
    function wi_sb_bool($cfg, string $key, bool $default = false): bool
    {
        if (!is_array($cfg) || !array_key_exists($key, $cfg)) {
            return $default;
        }
        $val = $cfg[$key];
        if (is_bool($val)) {
            return $val;
        }
        if (is_int($val) || is_float($val)) {
            return $val != 0;
        }
        $str = strtolower(trim((string) $val));
        return !in_array($str, ['0', 'false', 'off', 'no', ''], true);
    }
}

/**
 * 内部辅助：规范化侧边栏小工具配置列表
 */
if (!function_exists('wi_normalize_sidebar_widgets')) {
    function wi_normalize_sidebar_widgets($raw): array
    {
        if (!is_array($raw) || empty($raw)) {
            return wi_default_sidebar_widgets();
        }
        $allowed = [
            'sidebar_post_pay',
            'sidebar_toc',
            'sidebar_author',
            'sidebar_posts',
            'sidebar_ranking',
            'sidebar_search',
            'sidebar_recent_comments',
            'sidebar_categories',
            'sidebar_tag_cloud',
            'sidebar_custom_html',
        ];
        $result = [];
        $idx = 0;
        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }
            $type = trim((string) ($item['type'] ?? ''));
            if (!in_array($type, $allowed, true)) {
                continue;
            }
            $idx++;
            $id = trim((string) ($item['id'] ?? ''));
            if ($id === '') {
                $id = 'sb-' . $idx;
            }
            $result[] = [
                'id'      => $id,
                'type'    => $type,
                'enabled' => array_key_exists('enabled', $item) ? wi_sb_bool($item, 'enabled', true) : true,
                'config'  => isset($item['config']) && is_array($item['config']) ? $item['config'] : [],
            ];
            if (count($result) >= 20) {
                break;
            }
        }
        return !empty($result) ? $result : wi_default_sidebar_widgets();
    }
}

/**
 * 读取文章侧边栏小工具编排列表（支持可视化自定义器草稿预览 + 静态记忆）
 */
if (!function_exists('wi_sidebar_widgets')) {
    function wi_sidebar_widgets(): array
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }

        $isPreview = function_exists('wi_is_customizer_preview') && wi_is_customizer_preview();
        $adminClass = function_exists('wi_admin_class') ? wi_admin_class() : null;

        if ($adminClass) {
            try {
                // 预览态优先读取草稿配置
                if ($isPreview) {
                    if (method_exists($adminClass, 'sidebarWidgetsDraft')) {
                        $draft = $adminClass::sidebarWidgetsDraft();
                        if (is_array($draft) && !empty($draft)) {
                            return $cached = wi_normalize_sidebar_widgets($draft);
                        }
                    } elseif (method_exists($adminClass, 'setting')) {
                        $draftRaw = trim((string) $adminClass::setting('sidebar_widgets_draft_json', ''));
                        if ($draftRaw !== '') {
                            $decodedDraft = json_decode($draftRaw, true);
                            if (is_array($decodedDraft) && !empty($decodedDraft)) {
                                return $cached = wi_normalize_sidebar_widgets($decodedDraft);
                            }
                        }
                    }
                }

                // 正式发布态读取（优先命中 frontBundle，零额外缓存读取）
                $bundle = function_exists('wi_front_bundle') ? wi_front_bundle() : null;
                if (is_array($bundle) && isset($bundle['sidebar_widgets']) && is_array($bundle['sidebar_widgets']) && !empty($bundle['sidebar_widgets'])) {
                    return $cached = wi_normalize_sidebar_widgets($bundle['sidebar_widgets']);
                }
                if (method_exists($adminClass, 'sidebarWidgets')) {
                    $loaded = $adminClass::sidebarWidgets();
                    if (is_array($loaded) && !empty($loaded)) {
                        return $cached = wi_normalize_sidebar_widgets($loaded);
                    }
                } elseif (method_exists($adminClass, 'setting')) {
                    $pubRaw = trim((string) $adminClass::setting('sidebar_widgets_json', ''));
                    if ($pubRaw !== '') {
                        $decodedPub = json_decode($pubRaw, true);
                        if (is_array($decodedPub) && !empty($decodedPub)) {
                            return $cached = wi_normalize_sidebar_widgets($decodedPub);
                        }
                    }
                }
            } catch (\Throwable $e) {
                // 安全回退默认配置
            }
        }

        return $cached = wi_default_sidebar_widgets();
    }
}

/**
 * 内部辅助：根据文章行安全生成固定链接
 */
if (!function_exists('wi_sb_post_permalink')) {
    function wi_sb_post_permalink(array $row): string
    {
        $cid = intval($row['cid'] ?? 0);
        if ($cid <= 0) {
            return wi_home_url();
        }
        $created = intval($row['created'] ?? 0);
        $permalink = '';
        try {
            $options = \Widget\Options::alloc();
            $routeParams = [
                'cid'   => $cid,
                'slug'  => (string) ($row['slug'] ?? ''),
                'year'  => date('Y', $created > 0 ? $created : time()),
                'month' => date('m', $created > 0 ? $created : time()),
                'day'   => date('d', $created > 0 ? $created : time()),
            ];
            $permalink = (string) \Typecho\Router::url('post', $routeParams, $options->index);
        } catch (\Throwable $e) {
            $permalink = '';
        }
        if ($permalink === '' || strpos($permalink, '{') !== false) {
            $permalink = wi_home_url('archives/' . $cid . '/');
        }
        return $permalink;
    }
}

/**
 * 内部辅助：查询作者 3 列统计（文章数 / 评论数 / 收藏数，180s RAM 缓存）
 */
if (!function_exists('wi_sb_author_stats')) {
    function wi_sb_author_stats(int $uid): array
    {
        static $memo = [];
        if (isset($memo[$uid])) {
            return $memo[$uid];
        }

        $cacheKey = 'sb_author_pc_' . $uid;
        $cachedPc = function_exists('wi_cache_get') ? wi_cache_get($cacheKey) : null;
        $stats = [
            'posts'    => 0,
            'comments' => 0,
            'favs'     => 0,
        ];

        if (is_array($cachedPc) && isset($cachedPc['posts'], $cachedPc['comments'])) {
            $stats['posts'] = max(0, intval($cachedPc['posts']));
            $stats['comments'] = max(0, intval($cachedPc['comments']));
        } else {
            try {
                $db = \Typecho\Db::get();
                if ($uid > 0) {
                    $postRow = $db->fetchRow(
                        $db->select('COUNT(*) AS total')
                            ->from('table.contents')
                            ->where('type = ?', 'post')
                            ->where('status = ?', 'publish')
                            ->where('authorId = ?', $uid)
                    );
                    $stats['posts'] = $postRow ? max(0, intval($postRow['total'])) : 0;

                    $commentRow = $db->fetchRow(
                        $db->select('COUNT(*) AS total')
                            ->from('table.comments')
                            ->where('status = ?', 'approved')
                            ->where('ownerId = ?', $uid)
                    );
                    $stats['comments'] = $commentRow ? max(0, intval($commentRow['total'])) : 0;
                } else {
                    $stats['posts'] = function_exists('wi_post_count') ? intval(wi_post_count()) : 0;
                    $stats['comments'] = function_exists('wi_comment_count') ? intval(wi_comment_count()) : 0;
                }
            } catch (\Throwable $e) {
                $stats['posts'] = function_exists('wi_post_count') ? intval(wi_post_count()) : 0;
                $stats['comments'] = function_exists('wi_comment_count') ? intval(wi_comment_count()) : 0;
            }
            if (function_exists('wi_cache_set')) {
                wi_cache_set($cacheKey, [
                    'posts'    => $stats['posts'],
                    'comments' => $stats['comments'],
                ], 180);
            }
        }

        // 收藏数：优先调用 FavService::userFavCount（自带 RAM 缓存且收藏切换即失效），回退直查 wi_post_favs 表
        if ($uid > 0) {
            if (class_exists('\TypechoPlugin\WiAdmin\Services\FavService')
                && method_exists('\TypechoPlugin\WiAdmin\Services\FavService', 'userFavCount')) {
                try {
                    $stats['favs'] = max(0, intval(\TypechoPlugin\WiAdmin\Services\FavService::userFavCount($uid)));
                } catch (\Throwable $e) {
                    $stats['favs'] = 0;
                }
            } else {
                $favCacheKey = 'user_fav_cnt_' . $uid . '_sb';
                $cachedFav = function_exists('wi_cache_get') ? wi_cache_get($favCacheKey) : null;
                if ($cachedFav !== null && is_numeric($cachedFav)) {
                    $stats['favs'] = max(0, intval($cachedFav));
                } else {
                    try {
                        $db = \Typecho\Db::get();
                        $favRow = $db->fetchRow(
                            $db->select('COUNT(*) AS total')
                                ->from('table.wi_post_favs')
                                ->where('uid = ?', $uid)
                        );
                        $stats['favs'] = $favRow ? max(0, intval($favRow['total'])) : 0;
                        if (function_exists('wi_cache_set')) {
                            wi_cache_set($favCacheKey, $stats['favs'], 180);
                        }
                    } catch (\Throwable $e) {
                        // 表尚未建立时安全返回 0
                        $stats['favs'] = 0;
                    }
                }
            }
        }

        return $memo[$uid] = $stats;
    }
}

/**
 * 内部辅助：按分类与排序方式查询侧边栏文章列表（排除加密文章，180s RAM 缓存 + 批量预取）
 */
if (!function_exists('wi_sb_query_posts')) {
    function wi_sb_query_posts(string $categorySlug, string $orderby, int $count, int $excludeCid = 0): array
    {
        $count = max(1, min(12, $count));
        $allowedOrder = ['date', 'rand', 'modified', 'title', 'cid'];
        if (!in_array($orderby, $allowedOrder, true)) {
            $orderby = 'date';
        }
        $categorySlug = trim($categorySlug);

        // 随机模式缓存 36 篇候选池后在 PHP 层打散，避免慢 SQL ORDER BY RAND()
        $fetchLimit = $orderby === 'rand' ? min(48, max(24, $count * 5)) : ($count + 1);
        $cacheKey = 'sb_posts_' . substr(md5($categorySlug . '|' . $orderby . '|' . $fetchLimit), 0, 16);

        $pool = function_exists('wi_cache_get') ? wi_cache_get($cacheKey) : null;
        if (!is_array($pool)) {
            $pool = [];
            try {
                $db = \Typecho\Db::get();
                $catMid = 0;
                if ($categorySlug !== '') {
                    if (function_exists('wi_all_categories_cached')) {
                        $allCats = wi_all_categories_cached();
                        if (isset($allCats['by_slug'][$categorySlug])) {
                            $catMid = intval($allCats['by_slug'][$categorySlug]);
                        }
                    }
                    if ($catMid <= 0) {
                        $metaRow = $db->fetchRow(
                            $db->select('mid')
                                ->from('table.metas')
                                ->where('type = ?', 'category')
                                ->where('slug = ?', $categorySlug)
                                ->limit(1)
                        );
                        $catMid = $metaRow ? intval($metaRow['mid']) : 0;
                    }
                }

                $select = $db->select('c.cid', 'c.title', 'c.slug', 'c.created', 'c.modified', 'c.text')
                    ->from('table.contents AS c')
                    ->where('c.type = ?', 'post')
                    ->where('c.status = ?', 'publish')
                    ->where('c.created < ?', time())
                    ->where('(c.password IS NULL OR c.password = ?)', '');

                if ($categorySlug !== '') {
                    if ($catMid <= 0) {
                        if (function_exists('wi_cache_set')) {
                            wi_cache_set($cacheKey, [], 180);
                        }
                        return [];
                    }
                    $select->join('table.relationships AS r', 'r.cid = c.cid', \Typecho\Db::INNER_JOIN)
                        ->where('r.mid = ?', $catMid);
                }

                if ($orderby === 'modified') {
                    $select->order('c.modified', \Typecho\Db::SORT_DESC)->order('c.cid', \Typecho\Db::SORT_DESC);
                } elseif ($orderby === 'title') {
                    $select->order('c.title', \Typecho\Db::SORT_ASC)->order('c.cid', \Typecho\Db::SORT_DESC);
                } elseif ($orderby === 'cid') {
                    $select->order('c.cid', \Typecho\Db::SORT_DESC);
                } else {
                    $select->order('c.created', \Typecho\Db::SORT_DESC)->order('c.cid', \Typecho\Db::SORT_DESC);
                }

                $rows = $db->fetchAll($select->limit($fetchLimit)) ?: [];

                $cids = [];
                foreach ($rows as $row) {
                    $cid = intval($row['cid']);
                    if ($cid > 0) {
                        $cids[] = $cid;
                    }
                }
                if (!empty($cids) && function_exists('wi_prefetch_post_fields')) {
                    wi_prefetch_post_fields($cids);
                }

                foreach ($rows as $row) {
                    $cid = intval($row['cid']);
                    if ($cid <= 0) {
                        continue;
                    }
                    $stub = (object) [
                        'cid'  => $cid,
                        'text' => (string) ($row['text'] ?? ''),
                    ];
                    $thumb = function_exists('wi_thumbnail') ? wi_thumbnail($stub) : '';
                    $pool[] = [
                        'cid'              => $cid,
                        'title'            => (string) $row['title'],
                        'permalink'        => wi_sb_post_permalink($row),
                        'created'          => intval($row['created']),
                        'thumb'            => $thumb,
                        'is_default_thumb' => function_exists('wi_is_default_thumb') ? wi_is_default_thumb($thumb) : ($thumb === ''),
                    ];
                }

                if (function_exists('wi_cache_set')) {
                    wi_cache_set($cacheKey, $pool, 180);
                }
            } catch (\Throwable $e) {
                $pool = [];
            }
        }

        if (empty($pool)) {
            return [];
        }

        $filtered = [];
        foreach ($pool as $item) {
            if ($excludeCid > 0 && intval($item['cid'] ?? 0) === $excludeCid) {
                continue;
            }
            $filtered[] = $item;
        }

        if ($orderby === 'rand' && count($filtered) > 1) {
            shuffle($filtered);
        }

        return array_slice($filtered, 0, $count);
    }
}

/**
 * 内部辅助：查询排行榜文章（阅读/点赞/收藏/评论，180s RAM 缓存，严格白名单 SQL）
 */
if (!function_exists('wi_sb_query_ranking')) {
    function wi_sb_query_ranking(string $orderby, int $count): array
    {
        $count = max(1, min(12, $count));
        $allowed = ['views', 'likes', 'favs', 'comments', 'down_num', 'pay_num'];
        if (!in_array($orderby, $allowed, true)) {
            $orderby = 'views';
        }

        // 商城维度排行（down_num / pay_num）软桥接 WiShop\Plugin::rankingPostIds()
        if ($orderby === 'down_num' || $orderby === 'pay_num') {
            if (!function_exists('wi_wishop_enabled') || !wi_wishop_enabled()
                || !class_exists('\TypechoPlugin\WiShop\Plugin')
                || !method_exists('\TypechoPlugin\WiShop\Plugin', 'rankingPostIds')) {
                return [];
            }
            $cacheKey = 'sidebar_rank_shop_' . $orderby . '_' . $count;
            $cached = function_exists('wi_cache_get') ? wi_cache_get($cacheKey) : null;
            if (is_array($cached)) {
                return $cached;
            }
            $items = [];
            try {
                $rankRows = \TypechoPlugin\WiShop\Plugin::rankingPostIds($orderby, $count);
                if (is_array($rankRows) && !empty($rankRows)) {
                    $orderedIds = [];
                    $metricMap = [];
                    foreach ($rankRows as $rr) {
                        if (!is_array($rr)) {
                            continue;
                        }
                        $rcid = intval($rr['cid'] ?? 0);
                        if ($rcid > 0) {
                            $orderedIds[] = $rcid;
                            $metricMap[$rcid] = max(0, intval($rr['metric'] ?? 0));
                        }
                    }
                    if (!empty($orderedIds)) {
                        $db = \Typecho\Db::get();
                        $prefix = $db->getPrefix();
                        $cidIn = implode(',', array_unique($orderedIds));
                        $postRows = $db->fetchAll(
                            $db->query(
                                "SELECT cid, title, slug, created FROM `{$prefix}contents` "
                                . "WHERE cid IN ({$cidIn}) AND type = 'post' AND status = 'publish' "
                                . "AND (password IS NULL OR password = '')"
                            )
                        ) ?: [];
                        $byCid = [];
                        foreach ($postRows as $pr) {
                            $byCid[intval($pr['cid'])] = $pr;
                        }
                        foreach ($orderedIds as $rcid) {
                            if (!isset($byCid[$rcid])) {
                                continue;
                            }
                            $row = $byCid[$rcid];
                            $items[] = [
                                'cid'       => $rcid,
                                'title'     => (string) $row['title'],
                                'permalink' => wi_sb_post_permalink($row),
                                'metric'    => $metricMap[$rcid] ?? 0,
                            ];
                        }
                    }
                }
                if (function_exists('wi_cache_set')) {
                    wi_cache_set($cacheKey, $items, 180);
                }
            } catch (\Throwable $e) {
                $items = [];
            }
            return $items;
        }

        // 前缀 sidebar_rank_ 与 FavService::toggle() 的 cacheFlush('sidebar_rank_') 对齐
        $cacheKey = 'sidebar_rank_w_' . $orderby . '_' . $count;
        $cached = function_exists('wi_cache_get') ? wi_cache_get($cacheKey) : null;
        if (is_array($cached)) {
            return $cached;
        }

        $items = [];
        try {
            $db = \Typecho\Db::get();
            $now = time();

            if ($orderby === 'comments') {
                $rows = $db->fetchAll(
                    $db->select('cid', 'title', 'slug', 'created', 'commentsNum')
                        ->from('table.contents')
                        ->where('type = ?', 'post')
                        ->where('status = ?', 'publish')
                        ->where('created < ?', $now)
                        ->where('(password IS NULL OR password = ?)', '')
                        ->order('commentsNum', \Typecho\Db::SORT_DESC)
                        ->order('created', \Typecho\Db::SORT_DESC)
                        ->limit($count)
                ) ?: [];
                foreach ($rows as $row) {
                    $items[] = [
                        'cid'       => intval($row['cid']),
                        'title'     => (string) $row['title'],
                        'permalink' => wi_sb_post_permalink($row),
                        'metric'    => max(0, intval($row['commentsNum'])),
                    ];
                }
            } else {
                // $orderby 已在白名单 ['views', 'likes', 'favs'] 内，采用延迟关联先排序取 cid 再回表，消除临时表落盘
                $prefix = $db->getPrefix();
                $idSql = "SELECT c.cid, "
                    . "GREATEST(COALESCE(f.int_value, 0), CAST(COALESCE(NULLIF(f.str_value, ''), '0') AS UNSIGNED)) AS metric "
                    . "FROM `{$prefix}contents` c "
                    . "LEFT JOIN `{$prefix}fields` f ON f.cid = c.cid AND f.name = '{$orderby}' "
                    . "WHERE c.type = 'post' AND c.status = 'publish' AND c.created < " . intval($now) . " "
                    . "AND (c.password IS NULL OR c.password = '') "
                    . "ORDER BY metric DESC, c.created DESC, c.cid DESC "
                    . "LIMIT " . intval($count);
                $rankRows = $db->fetchAll($db->query($idSql)) ?: [];
                $orderedIds = [];
                $metricMap = [];
                foreach ($rankRows as $rr) {
                    $rcid = intval($rr['cid'] ?? 0);
                    if ($rcid > 0) {
                        $orderedIds[] = $rcid;
                        $metricMap[$rcid] = max(0, intval($rr['metric'] ?? 0));
                    }
                }
                if (!empty($orderedIds)) {
                    $cidIn = implode(',', $orderedIds);
                    $postRows = $db->fetchAll(
                        $db->query(
                            "SELECT cid, title, slug, created FROM `{$prefix}contents` WHERE cid IN ({$cidIn})"
                        )
                    ) ?: [];
                    $byCid = [];
                    foreach ($postRows as $pr) {
                        $byCid[intval($pr['cid'])] = $pr;
                    }
                    foreach ($orderedIds as $rcid) {
                        if (!isset($byCid[$rcid])) {
                            continue;
                        }
                        $row = $byCid[$rcid];
                        $items[] = [
                            'cid'       => $rcid,
                            'title'     => (string) $row['title'],
                            'permalink' => wi_sb_post_permalink($row),
                            'metric'    => $metricMap[$rcid] ?? 0,
                        ];
                    }
                }
            }

            if (function_exists('wi_cache_set')) {
                wi_cache_set($cacheKey, $items, 180);
            }
        } catch (\Throwable $e) {
            $items = [];
        }

        return $items;
    }
}

/**
 * 内部辅助：查询近期公开已审核评论（自动跳过加密文章，120s RAM 缓存）
 */
if (!function_exists('wi_sb_query_recent_comments')) {
    function wi_sb_query_recent_comments(int $count, int $excludeAuthorId = 0): array
    {
        $count = max(1, min(12, $count));
        $excludeAuthorId = max(0, $excludeAuthorId);
        $cacheKey = 'sb_rcomments_' . $count . '_' . $excludeAuthorId;

        $cached = function_exists('wi_cache_get') ? wi_cache_get($cacheKey) : null;
        if (is_array($cached)) {
            return $cached;
        }

        $items = [];
        try {
            $db = \Typecho\Db::get();
            $select = $db->select(
                'cm.coid',
                'cm.cid',
                'cm.author',
                'cm.authorId',
                'cm.text',
                'cm.created',
                'c.title AS post_title',
                'c.slug AS post_slug',
                'c.created AS post_created'
            )
                ->from('table.comments AS cm')
                ->join('table.contents AS c', 'cm.cid = c.cid', \Typecho\Db::INNER_JOIN)
                ->where('cm.status = ?', 'approved')
                ->where('cm.type = ?', 'comment')
                ->where('c.type = ?', 'post')
                ->where('c.status = ?', 'publish')
                ->where('c.created < ?', time())
                ->where('(c.password IS NULL OR c.password = ?)', '');

            if ($excludeAuthorId > 0) {
                $select->where('cm.authorId <> ?', $excludeAuthorId);
            }

            $rows = $db->fetchAll($select->order('cm.created', \Typecho\Db::SORT_DESC)->limit($count)) ?: [];

            foreach ($rows as $row) {
                $coid = intval($row['coid']);
                $postUrl = wi_sb_post_permalink([
                    'cid'     => intval($row['cid']),
                    'slug'    => (string) ($row['post_slug'] ?? ''),
                    'created' => intval($row['post_created'] ?? 0),
                ]);
                $plain = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) ($row['text'] ?? ''))));
                if (function_exists('mb_strlen') && function_exists('mb_substr')) {
                    if (mb_strlen($plain, 'UTF-8') > 48) {
                        $plain = mb_substr($plain, 0, 48, 'UTF-8') . '…';
                    }
                } elseif (strlen($plain) > 96) {
                    $plain = substr($plain, 0, 96) . '…';
                }
                $author = trim((string) ($row['author'] ?? ''));
                if ($author === '') {
                    $author = '访客';
                }
                $items[] = [
                    'coid'       => $coid,
                    'cid'        => intval($row['cid']),
                    'author'     => $author,
                    'excerpt'    => $plain,
                    'created'    => intval($row['created']),
                    'post_title' => (string) ($row['post_title'] ?? ''),
                    'url'        => $postUrl . '#comment-' . $coid,
                ];
            }

            if (function_exists('wi_cache_set')) {
                wi_cache_set($cacheKey, $items, 120);
            }
        } catch (\Throwable $e) {
            $items = [];
        }

        return $items;
    }
}

/**
 * 内部辅助：渲染单个侧边栏小工具
 */
if (!function_exists('wi_render_single_sidebar_widget')) {
    function wi_render_single_sidebar_widget(array $widget, $archive, array $ssrTocItems = [], array $ctx = []): void
    {
        $type = (string) ($widget['type'] ?? '');
        $cfg = isset($widget['config']) && is_array($widget['config']) ? $widget['config'] : [];

        // 0. 商城资源购买信息组件（软桥接 WiShop，停用插件或非付费文章返回空串）
        if ($type === 'sidebar_post_pay') {
            if (!function_exists('wi_wishop_enabled') || !wi_wishop_enabled()
                || !class_exists('\TypechoPlugin\WiShop\Plugin')
                || !method_exists('\TypechoPlugin\WiShop\Plugin', 'renderPostPayCard')) {
                return;
            }
            $cid = (is_object($archive) && isset($archive->cid)) ? intval($archive->cid) : 0;
            if ($cid <= 0) {
                return;
            }
            try {
                $payHtml = (string) \TypechoPlugin\WiShop\Plugin::renderPostPayCard($cid, [
                    'is_downurl_count' => wi_sb_bool($cfg, 'is_downurl_count', true),
                    'is_modified_date' => wi_sb_bool($cfg, 'is_modified_date', true),
                    'is_sales_count'   => wi_sb_bool($cfg, 'is_sales_count', true),
                    'resize_position'  => (isset($cfg['resize_position']) && $cfg['resize_position'] === 'top') ? 'top' : 'bottom',
                    'footer_text'      => trim((string) ($cfg['footer_text'] ?? '')),
                ]);
                if ($payHtml !== '') {
                    echo $payHtml;
                }
            } catch (\Throwable $e) {
                // 静默降级
            }
            return;
        }

        // 1. 自动 H 目录导航
        if ($type === 'sidebar_toc') {
            $showTocGlobal = array_key_exists('show_sidebar_toc', $ctx) ? (bool) $ctx['show_sidebar_toc'] : true;
            if (!$showTocGlobal) {
                return;
            }
            $title = trim((string) ($cfg['title'] ?? '文章目录'));
            if ($title === '') {
                $title = '文章目录';
            }
            $maxDepth = intval($cfg['max_depth'] ?? 3);
            if ($maxDepth !== 2 && $maxDepth !== 3) {
                $maxDepth = 3;
            }
            $sticky = wi_sb_bool($cfg, 'sticky', true);

            $filteredToc = [];
            foreach ($ssrTocItems as $item) {
                $tag = strtolower((string) ($item['tag'] ?? 'h2'));
                if ($maxDepth === 2 && $tag !== 'h2') {
                    continue;
                }
                $filteredToc[] = $item;
            }
            $hasToc = count($filteredToc) >= 2;
            $cardClass = 'side-card side-toc' . ($sticky ? ' is-sticky' : '');
            ?>
            <div class="<?php echo wi_esc($cardClass); ?>" id="postTocCard" data-toc-max-depth="<?php echo $maxDepth; ?>"<?php if (!$hasToc): ?> hidden<?php endif; ?>>
                <h3 class="side-title"><?php echo wi_esc($title); ?></h3>
                <nav class="post-toc" id="postToc" aria-label="<?php echo wi_esc($title); ?>">
                    <ul class="post-toc-list" id="postTocList"><?php if ($hasToc): ?><?php foreach ($filteredToc as $tocItem): ?><li class="toc-item is-<?php echo wi_esc($tocItem['tag']); ?>"><a class="post-toc-link is-<?php echo wi_esc($tocItem['tag']); ?>" href="#<?php echo wi_esc($tocItem['id']); ?>" data-target-id="<?php echo wi_esc($tocItem['id']); ?>"><?php echo wi_esc($tocItem['label']); ?></a></li><?php endforeach; ?><?php endif; ?></ul>
                </nav>
            </div>
            <?php
            return;
        }

        // 2. 作者信息展示（文章/评论/收藏 3 列统计 + 尊重 wi_custom_site_icon()）
        if ($type === 'sidebar_author') {
            $title = trim((string) ($cfg['title'] ?? ''));
            $bio = trim((string) ($cfg['bio'] ?? ''));
            if ($bio === '') {
                $bio = '记录技术实践、开发笔记与创作分享。';
            }
            $showPosts = wi_sb_bool($cfg, 'show_posts', true);
            $showComments = wi_sb_bool($cfg, 'show_comments', true);
            $showFavs = wi_sb_bool($cfg, 'show_favs', true);
            $showMoreBtn = wi_sb_bool($cfg, 'show_more_btn', true);

            $authorName = 'Admin';
            $authorId = 0;
            $authorUrl = wi_page_url('about');
            $authorRole = '作者';
            try {
                if (is_object($archive) && isset($archive->author)) {
                    $sn = trim((string) $archive->author->screenName);
                    if ($sn !== '') {
                        $authorName = $sn;
                    }
                    $authorId = intval($archive->authorId ?? ($archive->author->uid ?? 0));
                    $perm = trim((string) ($archive->author->permalink ?? ''));
                    if ($perm !== '') {
                        $authorUrl = $perm;
                    }
                    $grp = strtolower(trim((string) ($archive->author->group ?? '')));
                    if ($grp === 'administrator') {
                        $authorRole = '站长';
                    }
                }
            } catch (\Throwable $e) {
                // 使用默认值
            }

            $customSiteIcon = function_exists('wi_custom_site_icon') ? wi_custom_site_icon() : '';
            $authorAvatar = $customSiteIcon !== ''
                ? $customSiteIcon
                : (wi_theme_image('assets/img/logo.png') . '?v=' . wi_asset_ver('assets/img/logo.webp'));

            $stats = wi_sb_author_stats($authorId);
            $statCols = [];
            if ($showPosts) {
                $statCols[] = ['num' => $stats['posts'], 'label' => '文章'];
            }
            if ($showComments) {
                $statCols[] = ['num' => $stats['comments'], 'label' => '评论'];
            }
            if ($showFavs) {
                $statCols[] = ['num' => $stats['favs'], 'label' => '收藏'];
            }
            ?>
            <div class="side-card side-author">
                <?php if ($title !== '' && $title !== '作者信息'): ?>
                    <h3 class="side-title"><?php echo wi_esc($title); ?></h3>
                <?php endif; ?>
                <div class="side-author-top">
                    <img class="side-avatar" src="<?php echo wi_esc($authorAvatar); ?>" alt="<?php echo wi_esc($authorName); ?>" width="60" height="60" decoding="async">
                    <div class="side-author-ident">
                        <strong class="side-author-name"><?php echo wi_esc($authorName); ?></strong>
                        <span class="side-author-badge"><?php echo wi_esc($authorRole); ?></span>
                    </div>
                </div>
                <p class="side-author-desc"><?php echo wi_esc($bio); ?></p>
                <?php if (!empty($statCols)): ?>
                    <div class="side-author-stats is-cols-<?php echo count($statCols); ?>">
                        <?php foreach ($statCols as $st): ?>
                            <div class="side-stat">
                                <strong><?php echo number_format(intval($st['num'])); ?></strong>
                                <span><?php echo wi_esc($st['label']); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($showMoreBtn): ?>
                    <a class="btn btn-ghost btn-sm side-author-link" href="<?php echo wi_esc($authorUrl); ?>">
                        <span>TA 的全部文章</span><?php echo wi_icon('arrow-right'); ?>
                    </a>
                <?php endif; ?>
            </div>
            <?php
            return;
        }

        // 3. 文章展示（category_slug 留空自动取当前文章主分类）
        if ($type === 'sidebar_posts') {
            $title = trim((string) ($cfg['title'] ?? '相关文章'));
            if ($title === '') {
                $title = '相关文章';
            }
            $catSlug = trim((string) ($cfg['category_slug'] ?? ''));
            if ($catSlug === '' && is_object($archive)) {
                $cats = function_exists('wi_post_categories') ? wi_post_categories($archive) : (is_array($archive->categories) ? $archive->categories : []);
                $primary = function_exists('wi_primary_category') ? wi_primary_category($cats) : null;
                if (is_array($primary) && !empty($primary['slug'])) {
                    $catSlug = (string) $primary['slug'];
                }
            }
            $orderby = trim((string) ($cfg['orderby'] ?? 'date'));
            $count = max(1, min(12, intval($cfg['count'] ?? 6)));
            $showThumb = wi_sb_bool($cfg, 'show_thumb', true);
            $currentCid = (is_object($archive) && isset($archive->cid)) ? intval($archive->cid) : 0;

            $posts = wi_sb_query_posts($catSlug, $orderby, $count, $currentCid);
            // 若同分类下无其他文章，回退全站最新避免侧栏出现空卡片
            if (empty($posts) && $catSlug !== '') {
                $posts = wi_sb_query_posts('', $orderby, $count, $currentCid);
            }
            if (empty($posts)) {
                return;
            }
            ?>
            <div class="side-card side-widget-posts">
                <h3 class="side-title"><?php echo wi_esc($title); ?></h3>
                <div class="side-post-list<?php echo !$showThumb ? ' is-no-thumb' : ''; ?>">
                    <?php foreach ($posts as $rPost): ?>
                        <?php
                        $thumb = (string) ($rPost['thumb'] ?? '');
                        $isDefaultThumb = !empty($rPost['is_default_thumb']);
                        $created = intval($rPost['created'] ?? 0);
                        ?>
                        <a class="side-post<?php echo !$showThumb ? ' is-no-thumb' : ''; ?>" href="<?php echo wi_esc($rPost['permalink']); ?>">
                            <?php if ($showThumb): ?>
                                <span class="side-post-thumb<?php echo $isDefaultThumb ? ' is-default-thumb' : ''; ?>">
                                    <?php if (!$isDefaultThumb): ?>
                                        <img <?php echo wi_thumb_480w_attrs($thumb, '96px'); ?> alt="<?php echo wi_esc($rPost['title']); ?>" width="96" height="64" loading="lazy" decoding="async">
                                    <?php endif; ?>
                                </span>
                            <?php endif; ?>
                            <span class="side-post-body">
                                <strong class="side-post-title"><?php echo wi_esc($rPost['title']); ?></strong>
                                <?php if ($created > 0): ?>
                                    <time class="side-post-date" datetime="<?php echo wi_esc(date('c', $created)); ?>"><?php echo wi_esc(date('Y-m-d', $created)); ?></time>
                                <?php endif; ?>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php
            return;
        }

        // 4. 排行榜展示（阅读/点赞/收藏/评论/商城下载量/商城销量 彩色序号排行）
        if ($type === 'sidebar_ranking') {
            $title = trim((string) ($cfg['title'] ?? '热门排行'));
            if ($title === '') {
                $title = '热门排行';
            }
            $orderby = trim((string) ($cfg['orderby'] ?? 'views'));
            if (!in_array($orderby, ['views', 'likes', 'favs', 'comments', 'down_num', 'pay_num'], true)) {
                $orderby = 'views';
            }
            $count = max(1, min(12, intval($cfg['count'] ?? 6)));
            $showMetric = wi_sb_bool($cfg, 'show_metric', true);

            $rankItems = wi_sb_query_ranking($orderby, $count);
            $metricIconMap = [
                'views'    => 'eye',
                'likes'    => 'thumbs-up',
                'favs'     => 'bookmark',
                'comments' => 'comment',
                'down_num' => 'layers',
                'pay_num'  => 'fire',
            ];
            $metricIcon = $metricIconMap[$orderby] ?? 'eye';
            ?>
            <div class="side-card side-ranking">
                <h3 class="side-title"><?php echo wi_esc($title); ?></h3>
                <?php if (!empty($rankItems)): ?>
                    <ol class="side-ranking-list">
                        <?php foreach ($rankItems as $idx => $item): ?>
                            <?php $num = $idx + 1; ?>
                            <li class="side-rank-item">
                                <a class="side-rank-link" href="<?php echo wi_esc($item['permalink']); ?>">
                                    <span class="side-rank-num is-rank-<?php echo $num <= 3 ? $num : 'other'; ?>"><?php echo $num; ?></span>
                                    <span class="side-rank-title"><?php echo wi_esc($item['title']); ?></span>
                                    <?php if ($showMetric): ?>
                                        <span class="side-rank-metric" title="<?php echo intval($item['metric']); ?>">
                                            <?php echo wi_icon($metricIcon); ?>
                                            <span><?php echo number_format(intval($item['metric'])); ?></span>
                                        </span>
                                    <?php endif; ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php else: ?>
                    <p class="side-empty">暂无排行数据</p>
                <?php endif; ?>
            </div>
            <?php
            return;
        }

        // 5. 站内搜索（受 enable_site_search 总开关控制）
        if ($type === 'sidebar_search') {
            $searchEnabled = function_exists('wi_theme_opt') ? (bool) wi_theme_opt('enable_site_search', true) : true;
            if (!$searchEnabled) {
                return;
            }
            $title = trim((string) ($cfg['title'] ?? '站内搜索'));
            $placeholder = trim((string) ($cfg['placeholder'] ?? '输入关键词搜索…'));
            if ($placeholder === '') {
                $placeholder = '输入关键词搜索…';
            }
            $showCatSelect = wi_sb_bool($cfg, 'show_cat_select', false);
            $searchCats = ($showCatSelect && function_exists('wi_top_categories')) ? wi_top_categories(30, false) : [];
            $inputId = 'sideSearchInput-' . preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($widget['id'] ?? '1'));
            ?>
            <div class="side-card side-search">
                <?php if ($title !== ''): ?>
                    <h3 class="side-title"><?php echo wi_esc($title); ?></h3>
                <?php endif; ?>
                <form class="side-search-form" method="get" action="<?php echo wi_esc(wi_home_url()); ?>" role="search">
                    <?php if ($showCatSelect && !empty($searchCats)): ?>
                        <div class="side-search-cat-wrap">
                            <select class="side-search-cat" name="cat" aria-label="按分类筛选">
                                <option value="">全部分类</option>
                                <?php foreach ($searchCats as $sCat): ?>
                                    <option value="<?php echo wi_esc($sCat['slug']); ?>"><?php echo wi_esc($sCat['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div class="side-search-row">
                        <label class="sr-only" for="<?php echo wi_esc($inputId); ?>"><?php echo wi_esc($placeholder); ?></label>
                        <input class="side-search-input" id="<?php echo wi_esc($inputId); ?>" type="search" name="s" placeholder="<?php echo wi_esc($placeholder); ?>" required>
                        <button class="side-search-btn" type="submit" aria-label="搜索">
                            <?php echo wi_icon('search'); ?>
                        </button>
                    </div>
                </form>
            </div>
            <?php
            return;
        }

        // 6. 近期评论
        if ($type === 'sidebar_recent_comments') {
            $commentsEnabled = function_exists('wi_theme_opt') ? (bool) wi_theme_opt('enable_site_comments', true) : true;
            if (!$commentsEnabled) {
                return;
            }
            $title = trim((string) ($cfg['title'] ?? '最新评论'));
            if ($title === '') {
                $title = '最新评论';
            }
            $count = max(1, min(12, intval($cfg['count'] ?? 5)));
            $excludeAuthor = wi_sb_bool($cfg, 'exclude_author', false);
            $authorId = ($excludeAuthor && is_object($archive) && isset($archive->authorId)) ? intval($archive->authorId) : 0;

            $comments = wi_sb_query_recent_comments($count, $authorId);
            ?>
            <div class="side-card side-recent-comments">
                <h3 class="side-title"><?php echo wi_esc($title); ?></h3>
                <?php if (!empty($comments)): ?>
                    <ul class="side-comments-list">
                        <?php foreach ($comments as $cm): ?>
                            <?php
                            $cAuthor = (string) $cm['author'];
                            $tone = abs(crc32($cAuthor !== '' ? $cAuthor : 'guest')) % 5;
                            if (function_exists('mb_substr') && function_exists('mb_strtoupper')) {
                                $initial = mb_strtoupper(mb_substr($cAuthor, 0, 1, 'UTF-8'), 'UTF-8');
                            } else {
                                $initial = strtoupper(substr($cAuthor, 0, 1));
                            }
                            $relTime = function_exists('wi_relative_time') ? wi_relative_time(intval($cm['created'])) : date('m-d', intval($cm['created']));
                            ?>
                            <li class="side-comment-item">
                                <a class="side-comment-link" href="<?php echo wi_esc($cm['url']); ?>">
                                    <span class="side-comment-avatar is-tone-<?php echo $tone; ?>" aria-hidden="true"><?php echo wi_esc($initial); ?></span>
                                    <span class="side-comment-body">
                                        <span class="side-comment-meta">
                                            <strong class="side-comment-author"><?php echo wi_esc($cAuthor); ?></strong>
                                            <span class="side-comment-time"><?php echo wi_esc($relTime); ?></span>
                                        </span>
                                        <span class="side-comment-excerpt"><?php echo wi_esc($cm['excerpt']); ?></span>
                                        <?php if ($cm['post_title'] !== ''): ?>
                                            <span class="side-comment-post">评：<?php echo wi_esc($cm['post_title']); ?></span>
                                        <?php endif; ?>
                                    </span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="side-empty">暂无近期评论</p>
                <?php endif; ?>
            </div>
            <?php
            return;
        }

        // 7. 分类目录
        if ($type === 'sidebar_categories') {
            $title = trim((string) ($cfg['title'] ?? '内容分类'));
            if ($title === '') {
                $title = '内容分类';
            }
            $limit = max(3, min(30, intval($cfg['limit'] ?? 10)));
            $showCount = wi_sb_bool($cfg, 'show_count', true);
            $onlyWithPosts = wi_sb_bool($cfg, 'only_with_posts', true);

            $cats = function_exists('wi_top_categories') ? wi_top_categories($limit, $onlyWithPosts) : [];
            if (empty($cats)) {
                return;
            }
            ?>
            <div class="side-card side-widget-cats">
                <h3 class="side-title"><?php echo wi_esc($title); ?></h3>
                <div class="side-cats">
                    <?php foreach ($cats as $sideCategory): ?>
                        <a class="chip" href="<?php echo wi_esc($sideCategory['url']); ?>">
                            <span><?php echo wi_esc($sideCategory['name']); ?></span>
                            <?php if ($showCount): ?>
                                <span class="side-cat-count"><?php echo intval($sideCategory['count']); ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php
            return;
        }

        // 8. 标签云
        if ($type === 'sidebar_tag_cloud') {
            $title = trim((string) ($cfg['title'] ?? '热门标签'));
            if ($title === '') {
                $title = '热门标签';
            }
            $limit = max(5, min(50, intval($cfg['limit'] ?? 20)));
            $orderby = trim((string) ($cfg['orderby'] ?? 'count'));

            $tags = function_exists('wi_all_tags') ? wi_all_tags($limit) : [];
            if (empty($tags)) {
                return;
            }
            if ($orderby === 'name') {
                usort($tags, static function ($a, $b) {
                    return strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
                });
            }
            ?>
            <div class="side-card side-widget-tags">
                <h3 class="side-title"><?php echo wi_esc($title); ?></h3>
                <div class="side-tags">
                    <?php foreach ($tags as $tag): ?>
                        <a class="side-tag-chip" href="<?php echo wi_esc($tag['url']); ?>" title="<?php echo wi_esc($tag['name'] . ' (' . intval($tag['count']) . ')'); ?>">
                            <span># <?php echo wi_esc($tag['name']); ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php
            return;
        }

        // 9. 自定义 HTML（仅管理员可配置）
        if ($type === 'sidebar_custom_html') {
            $title = trim((string) ($cfg['title'] ?? ''));
            $html = trim((string) ($cfg['html'] ?? ''));
            if ($html === '') {
                return;
            }
            $cardWrap = wi_sb_bool($cfg, 'card_wrap', true);
            if ($cardWrap) {
                ?>
                <div class="side-card side-custom-html">
                    <?php if ($title !== ''): ?>
                        <h3 class="side-title"><?php echo wi_esc($title); ?></h3>
                    <?php endif; ?>
                    <div class="side-custom-html-body"><?php echo $html; ?></div>
                </div>
                <?php
            } else {
                ?>
                <div class="side-custom-html-raw"><?php echo $html; ?></div>
                <?php
            }
            return;
        }
    }
}

/**
 * 动态循环渲染文章侧边栏全部已启用小工具
 */
if (!function_exists('wi_render_sidebar_widgets')) {
    function wi_render_sidebar_widgets($archive, array $ssrTocItems = [], array $ctx = []): void
    {
        $widgets = wi_sidebar_widgets();
        foreach ($widgets as $widget) {
            if (empty($widget['enabled'])) {
                continue;
            }
            wi_render_single_sidebar_widget($widget, $archive, $ssrTocItems, $ctx);
        }
    }
}

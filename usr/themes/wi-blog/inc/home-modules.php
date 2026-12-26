<?php
/**
 * WiBlog 首页 12 大组件化模块渲染引擎（inc/home-modules.php）
 *
 * 完整覆盖 RiPro-V5 全部 11 个非商城首页模块 + 既有 coupons 兼容块：
 * 1. hero（高级搜索：图片/视频/4种原生Canvas动效/分类下拉搜索）
 * 2. recent_posts（最新文章：排除分类/AJAX无刷新分类切换/分页）
 * 3. category_showcase（分类文章：多排序/继承分类独立样式）
 * 4. slider（幻灯片轮播）
 * 5. categories（分类BOX：网格/横向轮播）
 * 6. cms_posts（CMS文章：左/右大图+4篇网格或列表）
 * 7. division（横条图标）
 * 8. bg_banner（图片背景按钮）
 * 9. activity（网站动态：多配色+自动轮播）
 * 10. title_posts（纯标题多栏文章列表）
 * 11. stats（网站统计：10项指标+入视口数字递增）
 * 12. coupons（优惠码领取兼容块）
 *
 * 严格兼容 PHP 7.4+，零外部 CDN，全量防 XSS / SQL 注入。
 *
 * @package WiBlog
 */

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

if (!function_exists('wi_home_safe_link')) {
    /**
     * 校验链接安全性（禁止伪协议）
     */
    function wi_home_safe_link($url): string
    {
        $url = trim((string) $url);
        if ($url === '' || preg_match('/^\s*(?:javascript|vbscript|data):/i', $url)) {
            return '';
        }
        if (strpos($url, '/') === 0 || strpos($url, '#') === 0) {
            return $url;
        }
        return (string) \Typecho\Common::safeUrl($url);
    }
}

if (!function_exists('wi_home_today_user_count')) {
    /**
     * 今日新增注册用户数（300s 缓存）
     */
    function wi_home_today_user_count(): int
    {
        static $count = null;
        if ($count !== null) {
            return $count;
        }
        $cached = function_exists('wi_cache_get') ? wi_cache_get('site_today_user_count') : null;
        if ($cached !== null && is_numeric($cached)) {
            return $count = intval($cached);
        }
        try {
            $db = \Typecho\Db::get();
            $todayStart = strtotime(date('Y-m-d 00:00:00'));
            $row = $db->fetchRow(
                $db->query(
                    'SELECT COUNT(*) AS total FROM `' . $db->getPrefix() . 'users` WHERE created >= ' . intval($todayStart)
                )
            );
            $count = $row ? intval($row['total']) : 0;
            if (function_exists('wi_cache_set')) {
                wi_cache_set('site_today_user_count', $count, 300);
            }
        } catch (\Throwable $e) {
            $count = 0;
        }
        return $count;
    }
}

if (!function_exists('wi_home_tag_count')) {
    /**
     * 标签总数（300s 缓存）
     */
    function wi_home_tag_count(): int
    {
        static $count = null;
        if ($count !== null) {
            return $count;
        }
        $cached = function_exists('wi_cache_get') ? wi_cache_get('site_tag_count') : null;
        if ($cached !== null && is_numeric($cached)) {
            return $count = intval($cached);
        }
        try {
            $db = \Typecho\Db::get();
            $row = $db->fetchRow(
                $db->query('SELECT COUNT(*) AS total FROM `' . $db->getPrefix() . "metas` WHERE type = 'tag'")
            );
            $count = $row ? intval($row['total']) : 0;
            if (function_exists('wi_cache_set')) {
                wi_cache_set('site_tag_count', $count, 300);
            }
        } catch (\Throwable $e) {
            $count = 0;
        }
        return $count;
    }
}

if (!function_exists('wi_home_query_posts')) {
    /**
     * 首页通用文章查询器（支持分类过滤、排除分类、延迟关联多维排序、防密码泄露、缓存附带预取字段/分类/摘要）
     */
    function wi_home_query_posts(array $params = []): array
    {
        $catSlug = trim((string) ($params['category_slug'] ?? ''));
        $excludeSlugs = isset($params['exclude_cats']) && is_array($params['exclude_cats'])
            ? array_values(array_filter(array_map('trim', $params['exclude_cats'])))
            : [];
        $orderby = isset($params['orderby']) ? (string) $params['orderby'] : 'date';
        if (!in_array($orderby, ['date', 'rand', 'comments', 'views', 'likes', 'favs', 'modified', 'title', 'cid'], true)) {
            $orderby = 'date';
        }
        $limit = max(1, min(48, intval($params['limit'] ?? 5)));
        $offset = max(0, intval($params['offset'] ?? 0));

        $cacheKey = '';
        if ($orderby !== 'rand') {
            $cacheKey = 'home_q_' . md5(json_encode([$catSlug, $excludeSlugs, $orderby, $limit, $offset]));
            if (function_exists('wi_cache_get')) {
                $cached = wi_cache_get($cacheKey);
                if (is_array($cached) && isset($cached['v']) && intval($cached['v']) === 2 && isset($cached['rows']) && is_array($cached['rows'])) {
                    if (!empty($cached['fields']) && is_array($cached['fields']) && function_exists('wi_prefetch_seed')) {
                        wi_prefetch_seed('fields', $cached['fields']);
                    }
                    if (!empty($cached['categories']) && is_array($cached['categories']) && function_exists('wi_prefetch_seed')) {
                        wi_prefetch_seed('categories', $cached['categories']);
                    }
                    $items = [];
                    foreach ($cached['rows'] as $r) {
                        $items[] = wi_home_row_to_item($r);
                    }
                    return $items;
                }
            }
        }

        try {
            $db = \Typecho\Db::get();
            $prefix = $db->getPrefix();
            $allCatData = wi_all_categories_cached();

            $where = [
                "c.type = 'post'",
                "c.status = 'publish'",
                'c.created < ' . intval(time()),
                "(c.password IS NULL OR c.password = '')",
            ];

            if ($catSlug !== '' && isset($allCatData['by_slug'][$catSlug])) {
                $targetMid = intval($allCatData['by_slug'][$catSlug]);
                $mids = [$targetMid];
                // 包含直接子分类
                foreach ($allCatData['rows'] as $cr) {
                    if (isset($cr['parent']) && intval($cr['parent']) === $targetMid) {
                        $mids[] = intval($cr['mid']);
                    }
                }
                $midsSql = implode(',', array_unique(array_map('intval', $mids)));
                $where[] = "EXISTS (SELECT 1 FROM `{$prefix}relationships` r_in WHERE r_in.cid = c.cid AND r_in.mid IN ({$midsSql}))";
            } elseif ($catSlug !== '') {
                return [];
            }

            if (!empty($excludeSlugs)) {
                $exMids = [];
                foreach ($excludeSlugs as $es) {
                    if (isset($allCatData['by_slug'][$es])) {
                        $exMids[] = intval($allCatData['by_slug'][$es]);
                    }
                }
                if (!empty($exMids)) {
                    $exSql = implode(',', array_unique($exMids));
                    $where[] = "NOT EXISTS (SELECT 1 FROM `{$prefix}relationships` r_ex WHERE r_ex.cid = c.cid AND r_ex.mid IN ({$exSql}))";
                }
            }

            $whereStr = implode(' AND ', $where);
            $rows = [];

            if (in_array($orderby, ['views', 'likes', 'favs'], true)) {
                // 延迟关联：先仅按 cid 与指标排序取 LIMIT，再按主键回表，避免 LONGTEXT 触发磁盘临时表
                $idRows = $db->fetchAll(
                    $db->query(
                        "SELECT c.cid FROM `{$prefix}contents` c "
                        . "LEFT JOIN `{$prefix}fields` f_s ON f_s.cid = c.cid AND f_s.name = '{$orderby}' "
                        . "WHERE {$whereStr} "
                        . "ORDER BY GREATEST(COALESCE(f_s.int_value, 0), CAST(COALESCE(NULLIF(f_s.str_value, ''), '0') AS UNSIGNED)) DESC, c.created DESC, c.cid DESC "
                        . "LIMIT {$limit} OFFSET {$offset}"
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
                $orderSql = 'c.created DESC, c.cid DESC';
                if ($orderby === 'comments') {
                    $orderSql = 'c.commentsNum DESC, c.created DESC, c.cid DESC';
                } elseif ($orderby === 'modified') {
                    $orderSql = 'c.modified DESC, c.created DESC, c.cid DESC';
                } elseif ($orderby === 'title') {
                    $orderSql = 'c.title ASC, c.cid DESC';
                } elseif ($orderby === 'cid') {
                    $orderSql = 'c.cid DESC';
                } elseif ($orderby === 'rand') {
                    $orderSql = 'RAND()';
                }

                $sql = "SELECT c.cid, c.title, c.slug, c.created, c.modified, c.text, c.commentsNum, c.password "
                    . "FROM `{$prefix}contents` c "
                    . "WHERE {$whereStr} "
                    . "ORDER BY {$orderSql} "
                    . "LIMIT {$limit} OFFSET {$offset}";
                $rows = $db->fetchAll($db->query($sql)) ?: [];
            }

            $cids = [];
            foreach ($rows as $r) {
                $cid = intval($r['cid'] ?? 0);
                if ($cid > 0) {
                    $cids[] = $cid;
                }
            }
            if (!empty($cids)) {
                wi_prefetch_post_fields($cids);
                wi_prefetch_post_categories($cids);
            }

            $items = [];
            $cacheRows = [];
            $fieldsPayload = [];
            $catsPayload = [];
            foreach ($rows as $r) {
                $item = wi_home_row_to_item($r);
                $cid = intval($item->cid);
                $thumb = wi_thumbnail($item);
                $excerptClean = wi_excerpt($item, 120, '');
                $readingMins = wi_reading_time($item);
                $item->_thumb = $thumb;
                $item->_excerpt_clean = $excerptClean;
                $item->_reading_mins = $readingMins;
                $items[] = $item;

                if ($cacheKey !== '' && $cid > 0) {
                    $fieldsPayload[$cid] = wi_post_fields_map($cid);
                    $catsPayload[$cid] = wi_post_categories($cid);
                    $cacheRows[] = [
                        'cid'            => $cid,
                        'title'          => (string) ($r['title'] ?? ''),
                        'slug'           => (string) ($r['slug'] ?? ''),
                        'created'        => intval($r['created'] ?? 0),
                        'modified'       => intval($r['modified'] ?? 0),
                        'commentsNum'    => intval($r['commentsNum'] ?? 0),
                        'password'       => (string) ($r['password'] ?? ''),
                        'permalink'      => (string) $item->permalink,
                        '_thumb'         => $thumb,
                        '_excerpt_clean' => $excerptClean,
                        '_reading_mins'  => $readingMins,
                    ];
                }
            }

            if ($cacheKey !== '' && function_exists('wi_cache_set')) {
                wi_cache_set($cacheKey, [
                    'v'          => 2,
                    'rows'       => $cacheRows,
                    'fields'     => $fieldsPayload,
                    'categories' => $catsPayload,
                ], 180);
            }

            return $items;
        } catch (\Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('wi_home_render_hero')) {
    /**
     * 模块 1：高级搜索模块（hero）
     */
    function wi_home_render_hero($archive, array $cfg, array $ctx): void
    {
        $catRowsBySlug = $ctx['catRowsBySlug'];
        $catRowsByName = $ctx['catRowsByName'];

        $heroTitle = trim((string) ($cfg['title'] ?? ''));
        if ($heroTitle === '') {
            $heroTitle = (string) wi_opt('heroTitle', wi_site_title_text());
        }
        $heroDesc = trim((string) ($cfg['subtitle'] ?? ''));
        if ($heroDesc === '') {
            $heroDesc = (string) wi_opt('heroDesc', wi_site_desc_text());
        }

        $bgType = isset($cfg['bg_type']) ? (string) $cfg['bg_type'] : 'img';
        if (!in_array($bgType, ['img', 'video', 'waves', 'clouds', 'net', 'halo'], true)) {
            $bgType = 'img';
        }
        $mobileImgBg = array_key_exists('mobile_img_bg', $cfg) ? (bool) $cfg['mobile_img_bg'] : true;
        $bgVideoUrl = ($bgType === 'video') ? wi_home_safe_link($cfg['bg_video'] ?? '') : '';
        $effectBgColor = wi_safe_color($cfg['effect_bgcolor'] ?? '#1e3a8a');
        if ($effectBgColor === '') {
            $effectBgColor = '#1e3a8a';
        }
        $effectColor = wi_safe_color($cfg['effect_color'] ?? '#60a5fa');
        if ($effectColor === '') {
            $effectColor = '#60a5fa';
        }

        $heroBgRaw = trim((string) ($cfg['bg_image'] ?? ''));
        $heroCustomImg = $heroBgRaw !== '' ? wi_safe_cover($heroBgRaw) : '';
        if ($heroCustomImg === '') {
            $optHeroRaw = trim((string) wi_opt('heroImage', ''));
            $heroCustomImg = $optHeroRaw !== '' ? wi_safe_cover($optHeroRaw) : '';
        }
        $heroIsDefault = ($heroCustomImg === '');
        $heroOverlay = max(0, min(95, isset($cfg['bg_overlay']) ? intval($cfg['bg_overlay']) : 52));
        $heroHeight  = max(200, min(720, isset($cfg['height']) ? intval($cfg['height']) : 380));
        $heroAlign   = (isset($cfg['align']) && $cfg['align'] === 'left') ? 'left' : 'center';

        $siteSearchEnabled = (bool) wi_theme_opt('enable_site_search', true);
        $showSearch = $siteSearchEnabled && (array_key_exists('show_search', $cfg) ? (bool) $cfg['show_search'] : true);
        $showCatSelect = $showSearch
            && (bool) wi_theme_opt('enable_cat_search', true)
            && (array_key_exists('show_cat_select', $cfg) ? (bool) $cfg['show_cat_select'] : true);
        $searchCats = $showCatSelect
            ? wi_category_select_options(
                intval(wi_theme_opt('search_cat_depth', 1)),
                (string) wi_theme_opt('search_cat_orderby', 'order')
            )
            : [];

        $searchPlaceholder = trim((string) ($cfg['search_placeholder'] ?? ''));
        if ($searchPlaceholder === '') {
            $searchPlaceholder = '搜索文章、教程、标签或关键词…';
        }

        $showHotTags   = array_key_exists('show_hot_tags', $cfg) ? (bool) $cfg['show_hot_tags'] : true;
        $hotTagsLabel  = trim((string) ($cfg['hot_tags_label'] ?? '搜索热词'));
        $hotTagsMode   = isset($cfg['hot_tags_mode']) ? (string) $cfg['hot_tags_mode'] : 'custom';
        $hotTagsLimit  = max(1, min(20, isset($cfg['hot_tags_limit']) ? intval($cfg['hot_tags_limit']) : 7));
        $hotTagsAction = (isset($cfg['hot_tags_action']) && $cfg['hot_tags_action'] === 'category') ? 'category' : 'search';

        $hotTagItems = [];
        $seenLabels = [];
        $pushHotTag = function ($label, $catOrTagUrl = '') use (&$hotTagItems, &$seenLabels, $hotTagsLimit, $hotTagsAction) {
            $label = trim((string) $label);
            if ($label === '' || isset($seenLabels[$label]) || count($hotTagItems) >= $hotTagsLimit) {
                return;
            }
            $seenLabels[$label] = true;
            $url = ($hotTagsAction === 'category' && $catOrTagUrl !== '')
                ? $catOrTagUrl
                : wi_home_url('?s=' . rawurlencode($label));
            $hotTagItems[] = ['label' => $label, 'url' => $url];
        };

        if ($showHotTags) {
            $customTags = [];
            if (!empty($cfg['hot_tags']) && is_array($cfg['hot_tags'])) {
                foreach ($cfg['hot_tags'] as $t) {
                    $t = trim((string) $t);
                    if ($t !== '') {
                        $customTags[] = $t;
                    }
                }
            }
            if (empty($customTags) && ($hotTagsMode === 'custom' || $hotTagsMode === 'mixed')) {
                $customTags = wi_parse_list(wi_opt('heroKeywords', '技术,教程,Linux,开发,笔记,工具'), $hotTagsLimit);
            }

            if ($hotTagsMode === 'categories') {
                $heroCats = wi_top_categories($hotTagsLimit, true);
                if (empty($heroCats)) {
                    $heroCats = wi_top_categories($hotTagsLimit, false);
                }
                foreach ($heroCats as $hc) {
                    $pushHotTag($hc['name'], $hc['url']);
                }
            } elseif ($hotTagsMode === 'tags') {
                foreach (wi_all_tags($hotTagsLimit) as $tg) {
                    $pushHotTag($tg['name'], $tg['url']);
                }
            } elseif ($hotTagsMode === 'mixed') {
                foreach ($customTags as $kw) {
                    $lk = strtolower($kw);
                    $catUrl = isset($catRowsByName[$lk]) ? $catRowsByName[$lk]['url'] : (isset($catRowsBySlug[$kw]) ? $catRowsBySlug[$kw]['url'] : '');
                    $pushHotTag($kw, $catUrl);
                }
                foreach (wi_top_categories($hotTagsLimit, true) as $hc) {
                    $pushHotTag($hc['name'], $hc['url']);
                }
                foreach (wi_all_tags($hotTagsLimit) as $tg) {
                    $pushHotTag($tg['name'], $tg['url']);
                }
            } else {
                foreach ($customTags as $kw) {
                    $lk = strtolower($kw);
                    $catUrl = isset($catRowsByName[$lk]) ? $catRowsByName[$lk]['url'] : (isset($catRowsBySlug[$kw]) ? $catRowsBySlug[$kw]['url'] : '');
                    $pushHotTag($kw, $catUrl);
                }
            }
        }

        $isCanvasFx = in_array($bgType, ['waves', 'clouds', 'net', 'halo'], true);
        $heroStyles = [
            '--hero-height:' . $heroHeight . 'px',
            '--hero-overlay:' . sprintf('%.2f', $heroOverlay / 100),
        ];
        if (!$heroIsDefault) {
            $heroStyles[] = "background-image:url('" . wi_esc($heroCustomImg) . "')";
        }
        if ($isCanvasFx) {
            $heroStyles[] = '--hero-fx-bg:' . wi_esc($effectBgColor);
        }

        $heroClasses = ['hero', 'is-bg-' . $bgType];
        if ($heroIsDefault) {
            $heroClasses[] = 'is-default-bg';
        }
        if ($heroAlign === 'left') {
            $heroClasses[] = 'is-left';
        }
        if ($mobileImgBg && ($bgType === 'video' || $isCanvasFx)) {
            $heroClasses[] = 'has-mobile-img-fallback';
        }
        ?>
        <section class="<?php echo implode(' ', $heroClasses); ?>" style="<?php echo implode(';', $heroStyles); ?>">
            <?php if ($bgType === 'video' && $bgVideoUrl !== ''): ?>
                <video class="hero-bg-video" autoplay muted loop playsinline preload="metadata"<?php if (!$heroIsDefault): ?> poster="<?php echo wi_esc($heroCustomImg); ?>"<?php endif; ?> aria-hidden="true">
                    <source src="<?php echo wi_esc($bgVideoUrl); ?>" type="video/mp4">
                </video>
            <?php elseif ($isCanvasFx): ?>
                <canvas
                    class="hero-fx-canvas"
                    data-hero-fx="<?php echo wi_esc($bgType); ?>"
                    data-bg-color="<?php echo wi_esc($effectBgColor); ?>"
                    data-accent-color="<?php echo wi_esc($effectColor); ?>"
                    data-mobile-fallback="<?php echo $mobileImgBg ? '1' : '0'; ?>"
                    aria-hidden="true"
                ></canvas>
            <?php endif; ?>
            <div class="hero-shade" aria-hidden="true"></div>
            <div class="container hero-content">
                <?php if ($heroTitle !== ''): ?>
                    <h1 class="hero-title"><?php echo wi_esc($heroTitle); ?></h1>
                <?php endif; ?>
                <?php if ($heroDesc !== ''): ?>
                    <p class="hero-desc"><?php echo wi_esc($heroDesc); ?></p>
                <?php endif; ?>

                <?php if ($showSearch): ?>
                    <form class="hero-search<?php echo !empty($searchCats) ? ' has-cat-select' : ''; ?>" method="get" action="<?php echo wi_esc(wi_home_url()); ?>" role="search">
                        <?php if (!empty($searchCats)): ?>
                            <div class="hero-search-cat">
                                <select name="cat" aria-label="按分类搜索">
                                    <option value="">全站</option>
                                    <?php foreach ($searchCats as $sc): ?>
                                        <option value="<?php echo wi_esc($sc['slug']); ?>"><?php echo wi_esc($sc['label']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>
                        <input
                            class="hero-search-input"
                            type="search"
                            name="s"
                            placeholder="<?php echo wi_esc($searchPlaceholder); ?>"
                            aria-label="搜索关键词"
                            autocomplete="off"
                        >
                        <button type="submit" class="hero-search-btn" aria-label="立即搜索">
                            <?php echo wi_icon('search'); ?>
                        </button>
                    </form>
                <?php endif; ?>

                <?php if ($showHotTags && !empty($hotTagItems)): ?>
                    <div class="hero-hots" aria-label="<?php echo wi_esc($hotTagsLabel !== '' ? $hotTagsLabel : '搜索热词'); ?>">
                        <?php if ($hotTagsLabel !== ''): ?>
                            <span class="hero-hots-label"><?php echo wi_esc($hotTagsLabel); ?></span>
                        <?php endif; ?>
                        <div class="hero-hots-list">
                            <?php foreach ($hotTagItems as $ht): ?>
                                <a class="hero-hot-tag" href="<?php echo wi_esc($ht['url']); ?>"><?php echo wi_esc($ht['label']); ?></a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </section>
        <?php
    }
}

if (!function_exists('wi_home_render_activity')) {
    /**
     * 模块 9：网站动态展示（activity）
     */
    function wi_home_render_activity($archive, array $cfg, array &$ctx): void
    {
        $ctx['activityRendered'] += 1;
        $isPrimaryActivity = ($ctx['activityRendered'] === 1);
        $avatarImg = $ctx['avatarImg'];

        $actLabel = trim((string) ($cfg['label'] ?? '网站动态'));
        if ($actLabel === '') {
            $actLabel = '网站动态';
        }
        $showNotice = array_key_exists('show_notice', $cfg) ? (bool) $cfg['show_notice'] : true;
        $noticeText = trim((string) ($cfg['notice_text'] ?? ''));
        if ($noticeText === '') {
            $noticeText = '欢迎访问 ' . wi_site_title_text() . '，持续更新服务器教程与云服务实测内容';
        }
        $actLimit = max(1, min(20, isset($cfg['limit']) ? intval($cfg['limit']) : 6));
        $bgColor = isset($cfg['bg_color']) ? (string) $cfg['bg_color'] : 'primary';
        if (!in_array($bgColor, ['primary', 'success', 'danger', 'warning', 'secondary', 'dark'], true)) {
            $bgColor = 'primary';
        }
        $autoplay = array_key_exists('autoplay', $cfg) ? (bool) $cfg['autoplay'] : true;
        $intervalMs = max(2000, min(12000, isset($cfg['interval_ms']) ? intval($cfg['interval_ms']) : 4000));
        $useCustomRunner = (!$autoplay || $intervalMs !== 4000);

        $activities = wi_activity($actLimit);
        if (!$showNotice && empty($activities)) {
            return;
        }
        ?>
        <section
            class="activity is-tone-<?php echo wi_esc($bgColor); ?>"
            <?php if ($isPrimaryActivity): ?>id="activity"<?php endif; ?>
            <?php if ($useCustomRunner): ?>
                data-activity-custom="1"
                data-autoplay="<?php echo $autoplay ? '1' : '0'; ?>"
                data-interval="<?php echo $intervalMs; ?>"
            <?php else: ?>
                data-activity-root
            <?php endif; ?>
            aria-label="<?php echo wi_esc($actLabel); ?>"
        >
            <div class="container">
                <div class="activity-card">
                    <div class="activity-label">
                        <?php echo wi_icon('megaphone'); ?>
                        <span><?php echo wi_esc($actLabel); ?></span>
                    </div>

                    <div class="activity-viewport">
                        <div class="activity-track"<?php if ($isPrimaryActivity && !$useCustomRunner): ?> id="activityTrack"<?php endif; ?> data-activity-track>
                            <?php $firstActRendered = false; ?>
                            <?php if ($showNotice): ?>
                                <?php $firstActRendered = true; ?>
                                <div class="activity-item is-active">
                                    <img class="activity-avatar" src="<?php echo wi_esc($avatarImg); ?>" alt="" width="20" height="20" decoding="async">
                                    <span class="activity-kind kind-notice">公告</span>
                                    <span class="activity-text"><?php echo wi_esc($noticeText); ?></span>
                                    <time class="activity-time">最新</time>
                                </div>
                            <?php endif; ?>
                            <?php foreach ($activities as $item): ?>
                                <?php $isActFirst = !$firstActRendered; $firstActRendered = true; ?>
                                <a class="activity-item<?php echo $isActFirst ? ' is-active' : ''; ?>" href="<?php echo wi_esc($item['url']); ?>">
                                    <img class="activity-avatar" src="<?php echo wi_esc($avatarImg); ?>" alt="" width="20" height="20" decoding="async">
                                    <span class="activity-kind kind-<?php echo wi_esc($item['kind']); ?>"><?php echo $item['kind'] === 'post' ? '更新' : '评论'; ?></span>
                                    <span class="activity-text"><?php echo wi_esc($item['text']); ?> <strong>《<?php echo wi_esc($item['title']); ?>》</strong></span>
                                    <time class="activity-time"><?php echo wi_esc(wi_relative_time($item['time'])); ?></time>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="activity-controls">
                        <button class="activity-arrow"<?php if ($isPrimaryActivity && !$useCustomRunner): ?> id="activityPrev"<?php endif; ?> data-activity-prev type="button" aria-label="上一条动态">
                            <?php echo wi_icon('chevron-left'); ?>
                        </button>
                        <button class="activity-arrow"<?php if ($isPrimaryActivity && !$useCustomRunner): ?> id="activityNext"<?php endif; ?> data-activity-next type="button" aria-label="下一条动态">
                            <?php echo wi_icon('chevron-right'); ?>
                        </button>
                    </div>
                </div>
            </div>
        </section>
        <?php
    }
}

if (!function_exists('wi_home_render_categories')) {
    /**
     * 模块 5：分类 BOX 模块（categories，支持网格与横向轮播）
     */
    function wi_home_render_categories($archive, array $cfg, array &$ctx): void
    {
        $ctx['categoriesRendered'] += 1;
        $catRowsBySlug = $ctx['catRowsBySlug'];

        $catTitle      = trim((string) ($cfg['title'] ?? ''));
        $catSubtitle   = trim((string) ($cfg['subtitle'] ?? ''));
        $catMode       = (isset($cfg['mode']) && $cfg['mode'] === 'custom') ? 'custom' : 'auto';
        $catLimit      = max(1, min(20, isset($cfg['limit']) ? intval($cfg['limit']) : 5));
        $catCols       = max(2, min(6, isset($cfg['columns']) ? intval($cfg['columns']) : 5));
        $catHeight     = max(64, min(240, isset($cfg['card_height']) ? intval($cfg['card_height']) : 102));
        $catBgMode     = (isset($cfg['bg_mode']) && $cfg['bg_mode'] === 'custom') ? 'custom' : 'theme';
        $catBgLight    = $catBgMode === 'custom' ? wi_safe_cover((string) ($cfg['bg_light'] ?? '')) : '';
        $catBgDark     = $catBgMode === 'custom' ? wi_safe_cover((string) ($cfg['bg_dark'] ?? '')) : '';
        $useCustomBg   = ($catBgMode === 'custom' && ($catBgLight !== '' || $catBgDark !== ''));
        $catShowCount  = array_key_exists('show_count', $cfg) ? (bool) $cfg['show_count'] : true;
        $catExactCount = (isset($cfg['count_format']) && $cfg['count_format'] === 'exact');
        $catShowIcon   = array_key_exists('show_icon', $cfg) ? (bool) $cfg['show_icon'] : true;
        $isCarousel    = !empty($cfg['carousel']);

        $blockCategories = [];
        if ($catMode === 'custom' && !empty($cfg['selected_slugs']) && is_array($cfg['selected_slugs'])) {
            foreach ($cfg['selected_slugs'] as $slugVal) {
                $slugKey = trim((string) $slugVal);
                if ($slugKey !== '' && isset($catRowsBySlug[$slugKey])) {
                    $blockCategories[] = $catRowsBySlug[$slugKey];
                    if (count($blockCategories) >= $catLimit) {
                        break;
                    }
                }
            }
        }
        if (empty($blockCategories)) {
            $blockCategories = wi_top_categories($catLimit, true);
            if (count($blockCategories) < $catLimit) {
                $blockCategories = wi_top_categories($catLimit, false);
            }
        }
        if (empty($blockCategories)) {
            return;
        }

        $catGridStyles = [
            '--cat-cols:' . $catCols,
            '--cat-height:' . $catHeight . 'px',
        ];
        if ($useCustomBg) {
            if ($catBgLight !== '') {
                $catGridStyles[] = "--cat-bg-light:url('" . wi_esc($catBgLight) . "')";
            }
            if ($catBgDark !== '') {
                $catGridStyles[] = "--cat-bg-dark:url('" . wi_esc($catBgDark) . "')";
            }
        }

        $gridClass = 'cat-grid';
        if ($useCustomBg) {
            $gridClass .= ' is-custom-bg';
        }
        if ($isCarousel) {
            $gridClass .= ' is-carousel';
        }
        ?>
        <section class="section section-cats" aria-label="<?php echo wi_esc($catTitle !== '' ? $catTitle : '内容分类'); ?>">
            <div class="container">
                <?php if ($catTitle !== '' || $catSubtitle !== ''): ?>
                    <div class="section-head is-centered">
                        <?php if ($catTitle !== ''): ?>
                            <h2 class="section-title"><?php echo wi_esc($catTitle); ?></h2>
                        <?php endif; ?>
                        <?php if ($catSubtitle !== ''): ?>
                            <p class="section-desc"><?php echo wi_esc($catSubtitle); ?></p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <div class="<?php echo $isCarousel ? 'cat-carousel-wrap' : 'cat-grid-wrap'; ?>"<?php if ($isCarousel): ?> data-cat-carousel<?php endif; ?>>
                    <?php if ($isCarousel): ?>
                        <button type="button" class="cat-carousel-btn is-prev" data-carousel-prev aria-label="向左滚动分类">
                            <?php echo wi_icon('chevron-left'); ?>
                        </button>
                    <?php endif; ?>
                    <div class="<?php echo wi_esc($gridClass); ?>"<?php if ($ctx['categoriesRendered'] === 1): ?> id="catCarousel"<?php endif; ?><?php if ($isCarousel): ?> data-carousel-track<?php endif; ?> style="<?php echo implode(';', $catGridStyles); ?>">
                        <?php foreach ($blockCategories as $index => $cat): ?>
                            <?php
                            $catMeta = isset($cat['meta']) && is_array($cat['meta']) ? $cat['meta'] : [];
                            $catCover = wi_safe_cover(isset($catMeta['cover']) ? $catMeta['cover'] : '');
                            $hasPerCatCover = ($catCover !== '');
                            $isDefaultBg = (!$hasPerCatCover && !$useCustomBg);
                            $isCustomBgCard = (!$hasPerCatCover && $useCustomBg);
                            $catIcon = $catShowIcon && isset($catMeta['icon']) ? trim((string) $catMeta['icon']) : '';
                            $catColor = wi_safe_color(isset($catMeta['color']) ? $catMeta['color'] : '');
                            $badgeColor = wi_cat_palette($index, $catColor);
                            $countLabel = wi_cat_count_label($cat['count'], $catExactCount);

                            $cardClasses = ['cat-card'];
                            if ($isDefaultBg) {
                                $cardClasses[] = 'is-default-bg';
                            } elseif ($isCustomBgCard) {
                                $cardClasses[] = 'is-custom-bg-card';
                            }
                            ?>
                            <a class="<?php echo implode(' ', $cardClasses); ?>" href="<?php echo wi_esc($cat['url']); ?>" title="查看「<?php echo wi_esc($cat['name']); ?>」（共 <?php echo intval($cat['count']); ?> 篇文章）">
                                <span class="cat-card-bg"<?php if ($hasPerCatCover): ?> style="background-image:url('<?php echo wi_esc($catCover); ?>')"<?php endif; ?> aria-hidden="true"></span>
                                <span class="cat-card-shade" aria-hidden="true"></span>
                                <span class="cat-card-inner">
                                    <?php if ($catShowCount): ?>
                                        <span class="cat-badge" style="background-color:<?php echo wi_esc($badgeColor); ?>"><?php echo wi_esc($countLabel); ?></span>
                                    <?php endif; ?>
                                    <span class="cat-name"><?php if ($catIcon !== ''): ?><span class="cat-icon" aria-hidden="true"><?php echo wi_render_nav_icon($catIcon); ?></span><?php endif; ?><?php echo wi_esc($cat['name']); ?></span>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($isCarousel): ?>
                        <button type="button" class="cat-carousel-btn is-next" data-carousel-next aria-label="向右滚动分类">
                            <?php echo wi_icon('chevron-right'); ?>
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </section>
        <?php
    }
}

if (!function_exists('wi_home_render_recent_posts')) {
    /**
     * 模块 2：最新文章模块（recent_posts，支持排除分类与 AJAX 无刷新分类 Tab 切换）
     */
    function wi_home_render_recent_posts($archive, array $cfg, int $blockIdx, array &$ctx): void
    {
        $ctx['recentPostsRendered'] += 1;
        $isPrimaryRecent = ($ctx['recentPostsRendered'] === 1);
        $catRowsBySlug = $ctx['catRowsBySlug'];

        $rpTitle    = trim((string) ($cfg['title'] ?? '最近发布'));
        $rpSubtitle = trim((string) ($cfg['subtitle'] ?? ''));
        $rpAlign    = (isset($cfg['align']) && $cfg['align'] === 'left') ? 'left' : 'center';
        $rpShowTabs = array_key_exists('show_tabs', $cfg) ? (bool) $cfg['show_tabs'] : true;
        $rpTabsMode = (isset($cfg['tabs_mode']) && $cfg['tabs_mode'] === 'custom') ? 'custom' : 'auto';
        $rpTabLimit = max(1, min(12, isset($cfg['tab_limit']) ? intval($cfg['tab_limit']) : 5));
        $rpAllLabel = trim((string) ($cfg['all_tab_label'] ?? '最新'));
        if ($rpAllLabel === '') {
            $rpAllLabel = '最新';
        }
        $rpPostsLimit = max(1, min(48, isset($cfg['posts_limit']) ? intval($cfg['posts_limit']) : 12));
        $rpCols       = max(0, min(6, isset($cfg['columns']) ? intval($cfg['columns']) : 0));
        $rpStyle      = isset($cfg['style']) ? (string) $cfg['style'] : 'inherit';
        $rpShowPag    = array_key_exists('show_pagination', $cfg) ? (bool) $cfg['show_pagination'] : true;
        $excludeCats  = isset($cfg['exclude_cats']) && is_array($cfg['exclude_cats'])
            ? array_values(array_filter(array_map('trim', $cfg['exclude_cats'])))
            : [];
        $ajaxTabSwitch = array_key_exists('ajax_tab_switch', $cfg) ? (bool) $cfg['ajax_tab_switch'] : true;

        $tabCategories = [];
        if ($rpShowTabs) {
            if ($rpTabsMode === 'custom' && !empty($cfg['tab_slugs']) && is_array($cfg['tab_slugs'])) {
                foreach ($cfg['tab_slugs'] as $slugVal) {
                    $slugKey = trim((string) $slugVal);
                    if ($slugKey !== '' && !in_array($slugKey, $excludeCats, true) && isset($catRowsBySlug[$slugKey])) {
                        $row = $catRowsBySlug[$slugKey];
                        $row['children'] = wi_child_categories($slugKey);
                        $tabCategories[] = $row;
                        if (count($tabCategories) >= $rpTabLimit) {
                            break;
                        }
                    }
                }
            }
            if (empty($tabCategories)) {
                $candidates = wi_top_categories($rpTabLimit + count($excludeCats), true);
                foreach ($candidates as $cand) {
                    if (!in_array($cand['slug'], $excludeCats, true)) {
                        $tabCategories[] = $cand;
                        if (count($tabCategories) >= $rpTabLimit) {
                            break;
                        }
                    }
                }
            }
        }

        $childToParentSlug = [];
        foreach ($tabCategories as $tabCat) {
            if (!empty($tabCat['children'])) {
                foreach ($tabCat['children'] as $childCat) {
                    $childToParentSlug[$childCat['slug']] = $tabCat['slug'];
                }
            }
        }

        $useCustomQuery = !empty($excludeCats);
        $useMainLoop = $isPrimaryRecent && !$useCustomQuery;
        $postsWidget = $archive;
        $customItems = [];

        if ($useCustomQuery) {
            $customItems = wi_home_query_posts([
                'exclude_cats' => $excludeCats,
                'orderby'      => 'date',
                'limit'        => $rpPostsLimit,
            ]);
        } elseif (!$useMainLoop) {
            $archive->widget(
                'Widget_Archive@recent_block_' . intval($blockIdx),
                'pageSize=' . $rpPostsLimit . '&type=index&checkPermalink=0'
            )->to($postsWidget);
        } elseif (!$rpShowPag && method_exists($archive, 'getCurrentPage') && intval($archive->getCurrentPage()) <= 1) {
            $mainPageSize = isset($archive->parameter->pageSize) ? intval($archive->parameter->pageSize) : 12;
            if ($rpPostsLimit > $mainPageSize) {
                $archive->widget(
                    'Widget_Archive@recent_ext_' . intval($blockIdx),
                    'pageSize=' . $rpPostsLimit . '&type=index&checkPermalink=0'
                )->to($postsWidget);
                $useMainLoop = false;
            }
        }

        $gridMeta = wi_post_grid_attrs($rpStyle, $rpCols);
        $gridId = $isPrimaryRecent ? 'postGrid' : ('postGrid_' . intval($blockIdx));
        $tabsId = $isPrimaryRecent ? 'postTabs' : ('postTabs_' . intval($blockIdx));
        $moreWrapId = $isPrimaryRecent ? 'postMoreWrap' : ('postMoreWrap_' . intval($blockIdx));
        ?>
        <section class="section section-posts">
            <div class="container">
                <?php if ($rpTitle !== '' || $rpSubtitle !== '' || ($rpShowTabs && !empty($tabCategories))): ?>
                    <div class="section-head <?php echo $rpAlign === 'left' ? 'is-left' : 'is-centered'; ?>">
                        <?php if ($rpTitle !== ''): ?>
                            <h2 class="section-title"><?php echo wi_esc($rpTitle); ?></h2>
                        <?php endif; ?>
                        <?php if ($rpSubtitle !== ''): ?>
                            <p class="section-desc"><?php echo wi_esc($rpSubtitle); ?></p>
                        <?php endif; ?>
                        <?php if ($rpShowTabs && !empty($tabCategories)): ?>
                            <div
                                class="post-tabs"
                                id="<?php echo wi_esc($tabsId); ?>"
                                <?php if ($ajaxTabSwitch): ?>
                                    data-post-tabs-ajax="1"
                                    data-limit="<?php echo $rpPostsLimit; ?>"
                                    data-style="<?php echo wi_esc($gridMeta['style']); ?>"
                                    data-exclude="<?php echo wi_esc(implode(',', $excludeCats)); ?>"
                                    data-more-wrap="#<?php echo wi_esc($moreWrapId); ?>"
                                <?php else: ?>
                                    data-post-tabs
                                <?php endif; ?>
                                data-target="#<?php echo wi_esc($gridId); ?>"
                                role="tablist"
                                aria-label="文章分类筛选"
                            >
                                <button class="tab is-active" type="button" data-filter="all" role="tab" aria-selected="true"><?php echo wi_esc($rpAllLabel); ?></button>
                                <?php foreach ($tabCategories as $cat): ?>
                                    <button class="tab" type="button" data-filter="<?php echo wi_esc($cat['slug']); ?>" role="tab" aria-selected="false"><?php echo wi_esc($cat['name']); ?></button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="<?php echo wi_esc($gridMeta['class']); ?>" id="<?php echo wi_esc($gridId); ?>" <?php echo $gridMeta['attr']; ?>>
                    <?php if ($useCustomQuery): ?>
                        <?php foreach ($customItems as $cIdx => $item): ?>
                            <?php
                            wi_render_post_card($item, [
                                'title_tag'       => 'h3',
                                'style'           => $gridMeta['style'],
                                'child_to_parent' => $childToParentSlug,
                                'priority'        => ($isPrimaryRecent && $cIdx === 0 && empty($ctx['lcpClaimed'])),
                                'eager'           => ($isPrimaryRecent && $cIdx < 2),
                            ]);
                            ?>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?php
                        wi_prefetch_post_fields($postsWidget);
                        wi_prefetch_post_categories($postsWidget);
                        $renderedCards = 0;
                        while ($postsWidget->next()):
                            if ($renderedCards >= $rpPostsLimit) {
                                break;
                            }
                            $cardIdx = $renderedCards;
                            $renderedCards += 1;
                            wi_render_post_card($postsWidget, [
                                'title_tag'       => 'h3',
                                'style'           => $gridMeta['style'],
                                'child_to_parent' => $childToParentSlug,
                                'priority'        => ($isPrimaryRecent && $cardIdx === 0 && empty($ctx['lcpClaimed'])),
                                'eager'           => ($isPrimaryRecent && $cardIdx < 2),
                            ]);
                        endwhile;
                        ?>
                    <?php endif; ?>
                </div>
                <?php if ($isPrimaryRecent) { $ctx['lcpClaimed'] = true; } ?>

                <?php if ($rpShowPag && $useMainLoop): ?>
                    <div class="section-more" id="<?php echo wi_esc($moreWrapId); ?>">
                        <?php wi_render_pagination($archive); ?>
                    </div>
                <?php else: ?>
                    <div class="section-more" id="<?php echo wi_esc($moreWrapId); ?>" hidden></div>
                <?php endif; ?>
            </div>
        </section>
        <?php
    }
}

if (!function_exists('wi_home_render_category_showcase')) {
    /**
     * 模块 3：分类文章模块（category_showcase，支持多排序与分类独立样式继承）
     */
    function wi_home_render_category_showcase($archive, array $cfg, int $blockIdx, array $ctx): void
    {
        $catRowsBySlug = $ctx['catRowsBySlug'];

        $scSlug = trim((string) ($cfg['category_slug'] ?? ''));
        if ($scSlug === '') {
            $scSlug = (string) wi_opt('featuredCategory', '');
        }
        $scLimit = max(1, min(16, isset($cfg['limit']) ? intval($cfg['limit']) : 5));
        $scLayout = isset($cfg['layout']) && in_array($cfg['layout'], ['featured', 'grid', 'list'], true)
            ? $cfg['layout']
            : 'featured';
        $scOrderby = isset($cfg['orderby']) ? (string) $cfg['orderby'] : 'date';
        if (!in_array($scOrderby, ['date', 'rand', 'comments', 'views', 'modified', 'title', 'cid'], true)) {
            $scOrderby = 'date';
        }
        $inheritCatStyle = array_key_exists('inherit_cat_style', $cfg) ? (bool) $cfg['inherit_cat_style'] : true;
        $scTag = isset($cfg['featured_tag']) ? trim((string) $cfg['featured_tag']) : '置顶';
        $scShowExcerpt = array_key_exists('show_excerpt', $cfg) ? (bool) $cfg['show_excerpt'] : true;
        $scShowMeta    = array_key_exists('show_meta', $cfg) ? (bool) $cfg['show_meta'] : true;
        $scShowMore    = array_key_exists('show_more_link', $cfg) ? (bool) $cfg['show_more_link'] : true;
        $scMoreText    = trim((string) ($cfg['more_text'] ?? '查看更多'));
        if ($scMoreText === '') {
            $scMoreText = '查看更多';
        }
        $scMoreUrl = wi_home_safe_link($cfg['more_url'] ?? '');

        $showcaseFromCat = ($scSlug !== '' && isset($catRowsBySlug[$scSlug]));
        $items = wi_home_query_posts([
            'category_slug' => $showcaseFromCat ? $scSlug : '',
            'orderby'       => $scOrderby,
            'limit'         => $scLimit,
        ]);
        if (empty($items) && $showcaseFromCat) {
            $showcaseFromCat = false;
            $items = wi_home_query_posts([
                'orderby' => $scOrderby,
                'limit'   => $scLimit,
            ]);
        }
        if (empty($items)) {
            return;
        }

        $scTitle = trim((string) ($cfg['title'] ?? ''));
        if ($scTitle === '') {
            $scTitle = isset($catRowsBySlug[$scSlug]['name']) ? $catRowsBySlug[$scSlug]['name'] : '精选专题';
        }
        $scDesc = trim((string) ($cfg['description'] ?? ''));
        if ($scDesc === '' && $scSlug !== '') {
            $scCatMeta = wi_category_meta_by_slug($scSlug);
            if (!empty($scCatMeta['seo_desc'])) {
                $scDesc = trim((string) $scCatMeta['seo_desc']);
            } elseif (!empty($catRowsBySlug[$scSlug]['description'])) {
                $scDesc = trim(strip_tags((string) $catRowsBySlug[$scSlug]['description']));
            }
        }
        if ($scMoreUrl === '' && $showcaseFromCat) {
            $scMoreUrl = wi_category_url($scSlug);
        }

        $termStyle = ($inheritCatStyle && $scSlug !== '') ? wi_term_item_style($scSlug) : [];
        ?>
        <section class="section section-featured is-layout-<?php echo wi_esc($scLayout); ?>">
            <div class="container">
                <div class="section-head is-centered">
                    <h2 class="section-title"><?php echo wi_esc($scTitle); ?></h2>
                    <?php if ($scDesc !== ''): ?>
                        <p class="section-desc"><?php echo wi_esc($scDesc); ?></p>
                    <?php endif; ?>
                </div>

                <?php if ($scLayout === 'featured'): ?>
                    <?php
                    $firstItem = $items[0];
                    $restItems = array_slice($items, 1);
                    $featuredMainExcerpt = $scShowExcerpt ? wi_excerpt($firstItem, 64) : '';
                    $featuredMainThumb = wi_thumbnail($firstItem);
                    $featuredMainDefault = wi_is_default_thumb($featuredMainThumb);
                    $hasRightItems = !empty($restItems);
                    ?>
                    <div class="featured-grid<?php echo $hasRightItems ? '' : ' is-single'; ?>">
                        <a class="featured-main<?php echo $featuredMainDefault ? ' is-default-thumb' : ''; ?>" href="<?php echo wi_esc($firstItem->permalink); ?>">
                            <?php if (!$featuredMainDefault): ?>
                                <img class="featured-main-img" src="<?php echo wi_esc($featuredMainThumb); ?>" alt="<?php echo wi_esc($firstItem->title); ?>" loading="lazy" decoding="async" width="720" height="450">
                            <?php endif; ?>
                            <span class="featured-main-shade" aria-hidden="true"></span>
                            <?php if ($scTag !== ''): ?>
                                <span class="featured-tag"><?php echo wi_esc($scTag); ?></span>
                            <?php endif; ?>
                            <div class="featured-main-body">
                                <h3 class="featured-main-title"><?php echo wi_esc($firstItem->title); ?></h3>
                                <?php if ($featuredMainExcerpt !== ''): ?>
                                    <p class="featured-main-desc"><?php echo wi_esc($featuredMainExcerpt); ?></p>
                                <?php endif; ?>
                                <?php if ($scShowMeta): ?>
                                    <div class="featured-meta">
                                        <span><?php echo wi_icon('clock'); ?><?php echo wi_esc(date('Y-m-d', intval($firstItem->created))); ?></span>
                                        <span><?php echo wi_icon('eye'); ?><?php echo intval(wi_views($firstItem)); ?> 阅读</span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </a>

                        <?php if ($hasRightItems): ?>
                            <div class="featured-list">
                                <?php foreach ($restItems as $rItem): ?>
                                    <?php
                                    $rThumb = wi_thumbnail($rItem);
                                    $rDefault = wi_is_default_thumb($rThumb);
                                    ?>
                                    <a class="featured-item" href="<?php echo wi_esc($rItem->permalink); ?>">
                                        <span class="featured-item-thumb<?php echo $rDefault ? ' is-default-thumb' : ''; ?>">
                                            <?php if (!$rDefault): ?>
                                                <img <?php echo wi_thumb_480w_attrs($rThumb, '240px'); ?> alt="<?php echo wi_esc($rItem->title); ?>" loading="lazy" decoding="async" width="240" height="152">
                                            <?php endif; ?>
                                        </span>
                                        <span class="featured-item-body">
                                            <strong class="featured-item-title"><?php echo wi_esc($rItem->title); ?></strong>
                                            <?php if ($scShowMeta): ?>
                                                <span class="featured-item-meta">
                                                    <span><?php echo wi_icon('clock'); ?><?php echo wi_esc(date('Y-m-d', intval($rItem->created))); ?></span>
                                                    <span><?php echo wi_icon('eye'); ?><?php echo intval(wi_views($rItem)); ?> 阅读</span>
                                                </span>
                                            <?php endif; ?>
                                        </span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <?php
                    $effStyle = !empty($termStyle['list_style']) ? $termStyle['list_style'] : ($scLayout === 'list' ? 'list' : 'grid');
                    $effCols = !empty($termStyle['list_columns']) ? intval($termStyle['list_columns']) : ($scLayout === 'list' ? 2 : 0);
                    $scGridMeta = wi_post_grid_attrs($effStyle, $effCols, $scLayout === 'list' ? 'showcase-list' : 'showcase-grid');
                    $ratioStyle = !empty($termStyle['thumb_ratio']) ? ';--wi-thumb-ratio:' . wi_esc($termStyle['thumb_ratio']) : '';
                    $gridAttr = 'style="--list-cols:' . intval($scGridMeta['cols']) . $ratioStyle . '"';
                    $cardOpts = [
                        'title_tag'     => 'h3',
                        'style'         => $scGridMeta['style'],
                        'show_excerpt'  => array_key_exists('show_excerpt', $termStyle) ? (bool) $termStyle['show_excerpt'] : $scShowExcerpt,
                        'show_meta_bar' => array_key_exists('show_meta_bar', $termStyle) ? (bool) $termStyle['show_meta_bar'] : $scShowMeta,
                    ];
                    if (array_key_exists('show_cat', $termStyle)) {
                        $cardOpts['show_cat'] = (bool) $termStyle['show_cat'];
                    }
                    if (array_key_exists('show_badge', $termStyle)) {
                        $cardOpts['show_badge'] = (bool) $termStyle['show_badge'];
                    }
                    ?>
                    <div class="<?php echo wi_esc($scGridMeta['class']); ?>" <?php echo $gridAttr; ?>>
                        <?php foreach ($items as $item): ?>
                            <?php wi_render_post_card($item, $cardOpts); ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($scShowMore && $scMoreUrl !== ''): ?>
                    <div class="featured-footer">
                        <a class="text-link" href="<?php echo wi_esc($scMoreUrl); ?>"><?php echo wi_esc($scMoreText); ?> <?php echo wi_icon('arrow-right'); ?></a>
                    </div>
                <?php endif; ?>
            </div>
        </section>
        <?php
    }
}

if (!function_exists('wi_home_render_slider')) {
    /**
     * 模块 4：幻灯片模块（slider，原生平滑轮播 + 触摸滑动 + 响应式多张）
     */
    function wi_home_render_slider($archive, array $cfg, int $blockIdx): void
    {
        $container = (isset($cfg['container']) && $cfg['container'] === 'full') ? 'full' : 'contained';
        $autoplay = array_key_exists('autoplay', $cfg) ? (bool) $cfg['autoplay'] : true;
        $autoplayMs = max(2000, min(15000, isset($cfg['autoplay_ms']) ? intval($cfg['autoplay_ms']) : 5000));
        $loop = array_key_exists('loop', $cfg) ? (bool) $cfg['loop'] : true;
        $showNav = array_key_exists('nav', $cfg) ? (bool) $cfg['nav'] : true;
        $showDots = array_key_exists('dots', $cfg) ? (bool) $cfg['dots'] : true;
        $perView = max(1, min(3, isset($cfg['items']) ? intval($cfg['items']) : 1));
        $height = max(220, min(680, isset($cfg['height']) ? intval($cfg['height']) : 420));

        $rawSlides = isset($cfg['slides']) && is_array($cfg['slides']) ? $cfg['slides'] : [];
        $slides = [];
        foreach ($rawSlides as $sl) {
            if (!is_array($sl)) {
                continue;
            }
            $img = wi_safe_cover($sl['img'] ?? '');
            $title = trim((string) ($sl['title'] ?? ''));
            $desc = trim((string) ($sl['desc'] ?? ''));
            if ($img === '' && $title === '' && $desc === '') {
                continue;
            }
            $slides[] = [
                'img'      => $img,
                'title'    => $title,
                'desc'     => $desc,
                'href'     => wi_home_safe_link($sl['href'] ?? ''),
                'target'   => (isset($sl['target']) && $sl['target'] === '_blank') ? '_blank' : '_self',
                'btn_text' => trim((string) ($sl['btn_text'] ?? '')),
            ];
            if (count($slides) >= 12) {
                break;
            }
        }
        if (empty($slides)) {
            return;
        }
        $wrapClasses = ['section', 'section-slider', 'is-' . $container];
        ?>
        <section class="<?php echo implode(' ', $wrapClasses); ?>" aria-label="精选幻灯片">
            <div class="<?php echo $container === 'full' ? 'wi-slider-full-wrap' : 'container'; ?>">
                <div
                    class="wi-slider"
                    id="wiSlider_<?php echo intval($blockIdx); ?>"
                    data-wi-slider
                    data-autoplay="<?php echo $autoplay ? '1' : '0'; ?>"
                    data-interval="<?php echo $autoplayMs; ?>"
                    data-loop="<?php echo $loop ? '1' : '0'; ?>"
                    data-items="<?php echo $perView; ?>"
                    style="--slider-height:<?php echo $height; ?>px;--slider-items:<?php echo $perView; ?>"
                >
                    <div class="wi-slider-viewport">
                        <div class="wi-slider-track" data-slider-track>
                            <?php foreach ($slides as $idx => $sl): ?>
                                <?php
                                $hasLink = ($sl['href'] !== '');
                                $targetAttr = $sl['target'] === '_blank' ? ' target="_blank" rel="noopener"' : '';
                                ?>
                                <div class="wi-slide<?php echo $sl['img'] === '' ? ' is-default-bg' : ''; ?>" data-slide-index="<?php echo $idx; ?>">
                                    <?php if ($sl['img'] !== ''): ?>
                                        <img class="wi-slide-img" src="<?php echo wi_esc($sl['img']); ?>" alt="<?php echo wi_esc($sl['title']); ?>" width="1200" height="<?php echo $height; ?>" decoding="async"<?php echo $idx === 0 ? ' fetchpriority="high"' : ' loading="lazy"'; ?>>
                                    <?php endif; ?>
                                    <span class="wi-slide-shade" aria-hidden="true"></span>
                                    <div class="wi-slide-body">
                                        <?php if ($sl['title'] !== ''): ?>
                                            <?php if ($hasLink && $sl['btn_text'] === ''): ?>
                                                <h2 class="wi-slide-title"><a href="<?php echo wi_esc($sl['href']); ?>"<?php echo $targetAttr; ?>><?php echo wi_esc($sl['title']); ?></a></h2>
                                            <?php else: ?>
                                                <h2 class="wi-slide-title"><?php echo wi_esc($sl['title']); ?></h2>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <?php if ($sl['desc'] !== ''): ?>
                                            <p class="wi-slide-desc"><?php echo wi_esc($sl['desc']); ?></p>
                                        <?php endif; ?>
                                        <?php if ($hasLink && $sl['btn_text'] !== ''): ?>
                                            <a class="btn btn-primary wi-slide-btn" href="<?php echo wi_esc($sl['href']); ?>"<?php echo $targetAttr; ?>>
                                                <?php echo wi_esc($sl['btn_text']); ?> <?php echo wi_icon('arrow-right'); ?>
                                            </a>
                                        <?php elseif ($hasLink): ?>
                                            <a class="wi-slide-cover-link" href="<?php echo wi_esc($sl['href']); ?>"<?php echo $targetAttr; ?> aria-label="<?php echo wi_esc($sl['title'] !== '' ? $sl['title'] : '查看详情'); ?>"></a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <?php if ($showNav && count($slides) > $perView): ?>
                        <button type="button" class="wi-slider-nav is-prev" data-slider-prev aria-label="上一张">
                            <?php echo wi_icon('chevron-left'); ?>
                        </button>
                        <button type="button" class="wi-slider-nav is-next" data-slider-next aria-label="下一张">
                            <?php echo wi_icon('chevron-right'); ?>
                        </button>
                    <?php endif; ?>

                    <?php if ($showDots && count($slides) > 1): ?>
                        <div class="wi-slider-dots" data-slider-dots role="tablist" aria-label="幻灯片页码">
                            <?php foreach ($slides as $idx => $_): ?>
                                <button type="button" class="wi-slider-dot<?php echo $idx === 0 ? ' is-active' : ''; ?>" data-slider-dot="<?php echo $idx; ?>" aria-label="第 <?php echo $idx + 1; ?> 张" aria-selected="<?php echo $idx === 0 ? 'true' : 'false'; ?>"></button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>
        <?php
    }
}

if (!function_exists('wi_home_render_cms_posts')) {
    /**
     * 模块 6：CMS 文章模块（cms_posts，1 大图覆盖卡 + 4 篇 2×2 网格或 4 条横排列表）
     */
    function wi_home_render_cms_posts($archive, array $cfg, array $ctx): void
    {
        $catRowsBySlug = $ctx['catRowsBySlug'];
        $title = trim((string) ($cfg['title'] ?? 'CMS 精选'));
        $subtitle = trim((string) ($cfg['subtitle'] ?? ''));
        $style = (isset($cfg['style']) && $cfg['style'] === 'list') ? 'list' : 'grid_overlay';
        $bigRight = !empty($cfg['big_right']);
        $catSlug = trim((string) ($cfg['category_slug'] ?? ''));
        $orderby = isset($cfg['orderby']) ? (string) $cfg['orderby'] : 'date';
        $showMore = array_key_exists('show_more', $cfg) ? (bool) $cfg['show_more'] : true;
        $moreUrl = wi_home_safe_link($cfg['more_url'] ?? '');

        $items = wi_home_query_posts([
            'category_slug' => ($catSlug !== '' && isset($catRowsBySlug[$catSlug])) ? $catSlug : '',
            'orderby'       => $orderby,
            'limit'         => 5,
        ]);
        if (empty($items)) {
            return;
        }
        if ($moreUrl === '' && $catSlug !== '' && isset($catRowsBySlug[$catSlug])) {
            $moreUrl = wi_category_url($catSlug);
        }

        $bigItem = $items[0];
        $subItems = array_slice($items, 1, 4);
        $bigThumb = wi_thumbnail($bigItem);
        $bigDefault = wi_is_default_thumb($bigThumb);
        $bigCat = wi_primary_category($bigItem->categories);
        $targetBlank = wi_theme_opt('main_target_blank', false) ? ' target="_blank" rel="noopener"' : '';
        ?>
        <section class="section section-cms">
            <div class="container">
                <?php if ($title !== '' || $subtitle !== '' || ($showMore && $moreUrl !== '')): ?>
                    <div class="section-head">
                        <div>
                            <?php if ($title !== ''): ?>
                                <h2 class="section-title"><?php echo wi_esc($title); ?></h2>
                            <?php endif; ?>
                            <?php if ($subtitle !== ''): ?>
                                <p class="section-desc"><?php echo wi_esc($subtitle); ?></p>
                            <?php endif; ?>
                        </div>
                        <?php if ($showMore && $moreUrl !== ''): ?>
                            <a class="text-link" href="<?php echo wi_esc($moreUrl); ?>">更多内容 <?php echo wi_icon('arrow-right'); ?></a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="wi-cms is-style-<?php echo wi_esc($style); ?><?php echo $bigRight ? ' is-big-right' : ''; ?>">
                    <article class="wi-cms-big<?php echo $bigDefault ? ' is-default-thumb' : ''; ?>">
                        <a class="wi-cms-big-link" href="<?php echo wi_esc($bigItem->permalink); ?>"<?php echo $targetBlank; ?>>
                            <?php if (!$bigDefault): ?>
                                <img class="wi-cms-big-img" src="<?php echo wi_esc($bigThumb); ?>" alt="<?php echo wi_esc($bigItem->title); ?>" width="720" height="450" loading="lazy" decoding="async">
                            <?php endif; ?>
                            <span class="wi-cms-shade" aria-hidden="true"></span>
                            <div class="wi-cms-big-body">
                                <?php if ($bigCat && !wi_is_uncategorized($bigCat)): ?>
                                    <span class="wi-cms-cat"><?php echo wi_esc($bigCat['name']); ?></span>
                                <?php endif; ?>
                                <h3 class="wi-cms-big-title"><?php echo wi_esc($bigItem->title); ?></h3>
                                <p class="wi-cms-big-desc"><?php echo wi_esc(wi_excerpt($bigItem, 70)); ?></p>
                                <div class="wi-cms-meta">
                                    <span><?php echo wi_icon('clock'); ?><?php echo wi_esc(date('Y-m-d', intval($bigItem->created))); ?></span>
                                    <span><?php echo wi_icon('eye'); ?><?php echo intval(wi_views($bigItem)); ?></span>
                                </div>
                            </div>
                        </a>
                    </article>

                    <?php if (!empty($subItems)): ?>
                        <div class="wi-cms-subs is-<?php echo wi_esc($style); ?>">
                            <?php foreach ($subItems as $sItem): ?>
                                <?php
                                $sThumb = wi_thumbnail($sItem);
                                $sDefault = wi_is_default_thumb($sThumb);
                                $sCat = wi_primary_category($sItem->categories);
                                ?>
                                <?php if ($style === 'grid_overlay'): ?>
                                    <article class="wi-cms-sub-overlay<?php echo $sDefault ? ' is-default-thumb' : ''; ?>">
                                        <a class="wi-cms-sub-link" href="<?php echo wi_esc($sItem->permalink); ?>"<?php echo $targetBlank; ?>>
                                            <?php if (!$sDefault): ?>
                                                <img <?php echo wi_thumb_480w_attrs($sThumb); ?> alt="<?php echo wi_esc($sItem->title); ?>" width="480" height="300" loading="lazy" decoding="async">
                                            <?php endif; ?>
                                            <span class="wi-cms-shade" aria-hidden="true"></span>
                                            <div class="wi-cms-sub-body">
                                                <?php if ($sCat && !wi_is_uncategorized($sCat)): ?>
                                                    <span class="wi-cms-cat"><?php echo wi_esc($sCat['name']); ?></span>
                                                <?php endif; ?>
                                                <h3 class="wi-cms-sub-title"><?php echo wi_esc($sItem->title); ?></h3>
                                            </div>
                                        </a>
                                    </article>
                                <?php else: ?>
                                    <article class="wi-cms-sub-row">
                                        <a class="wi-cms-row-thumb<?php echo $sDefault ? ' is-default-thumb' : ''; ?>" href="<?php echo wi_esc($sItem->permalink); ?>"<?php echo $targetBlank; ?> tabindex="-1" aria-hidden="true">
                                            <?php if (!$sDefault): ?>
                                                <img <?php echo wi_thumb_480w_attrs($sThumb, '240px'); ?> alt="<?php echo wi_esc($sItem->title); ?>" width="240" height="160" loading="lazy" decoding="async">
                                            <?php endif; ?>
                                        </a>
                                        <div class="wi-cms-row-body">
                                            <h3 class="wi-cms-row-title">
                                                <a href="<?php echo wi_esc($sItem->permalink); ?>"<?php echo $targetBlank; ?>><?php echo wi_esc($sItem->title); ?></a>
                                            </h3>
                                            <div class="wi-cms-row-meta">
                                                <span><?php echo wi_icon('clock'); ?><?php echo wi_esc(date('Y-m-d', intval($sItem->created))); ?></span>
                                                <span><?php echo wi_icon('eye'); ?><?php echo intval(wi_views($sItem)); ?></span>
                                            </div>
                                        </div>
                                    </article>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>
        <?php
    }
}

if (!function_exists('wi_home_render_division')) {
    /**
     * 模块 7：横条图标模块（division）
     */
    function wi_home_render_division($archive, array $cfg): void
    {
        $title = trim((string) ($cfg['title'] ?? ''));
        $iconStyle = (isset($cfg['icon_style']) && $cfg['icon_style'] === 'circle') ? 'circle' : 'rounded';
        $cols = max(2, min(4, isset($cfg['columns']) ? intval($cfg['columns']) : 4));
        $rawItems = isset($cfg['items']) && is_array($cfg['items']) ? $cfg['items'] : [];

        $items = [];
        foreach ($rawItems as $it) {
            if (!is_array($it)) {
                continue;
            }
            $itTitle = trim((string) ($it['title'] ?? ''));
            $itDesc = trim((string) ($it['desc'] ?? ''));
            if ($itTitle === '' && $itDesc === '') {
                continue;
            }
            $items[] = [
                'title'  => $itTitle,
                'desc'   => $itDesc,
                'icon'   => trim((string) ($it['icon'] ?? 'spark')),
                'color'  => wi_safe_color($it['color'] ?? ''),
                'link'   => wi_home_safe_link($it['link'] ?? ''),
                'target' => (isset($it['target']) && $it['target'] === '_blank') ? '_blank' : '_self',
            ];
            if (count($items) >= 8) {
                break;
            }
        }
        if (empty($items)) {
            return;
        }
        ?>
        <section class="section section-division">
            <div class="container">
                <?php if ($title !== ''): ?>
                    <div class="section-head is-centered">
                        <h2 class="section-title"><?php echo wi_esc($title); ?></h2>
                    </div>
                <?php endif; ?>
                <div class="wi-division-grid is-icon-<?php echo wi_esc($iconStyle); ?>" style="--div-cols:<?php echo min($cols, count($items)); ?>">
                    <?php foreach ($items as $idx => $it): ?>
                        <?php
                        $accent = $it['color'] !== '' ? $it['color'] : wi_cat_palette($idx);
                        $iconRaw = $it['icon'] !== '' ? $it['icon'] : 'spark';
                        $iconHtml = (stripos($iconRaw, 'svg:') === 0)
                            ? wi_render_nav_icon($iconRaw, 'wi-div-svg')
                            : wi_icon(preg_replace('/[^a-z0-9-]/', '', strtolower($iconRaw)), 'wi-div-svg');
                        $tag = $it['link'] !== '' ? 'a' : 'div';
                        $linkAttr = '';
                        if ($it['link'] !== '') {
                            $linkAttr = ' href="' . wi_esc($it['link']) . '"' . ($it['target'] === '_blank' ? ' target="_blank" rel="noopener"' : '');
                        }
                        ?>
                        <<?php echo $tag; ?> class="wi-division-card"<?php echo $linkAttr; ?>>
                            <span class="wi-division-icon" style="--div-accent:<?php echo wi_esc($accent); ?>"><?php echo $iconHtml; ?></span>
                            <span class="wi-division-body">
                                <?php if ($it['title'] !== ''): ?>
                                    <strong class="wi-division-title"><?php echo wi_esc($it['title']); ?></strong>
                                <?php endif; ?>
                                <?php if ($it['desc'] !== ''): ?>
                                    <span class="wi-division-desc"><?php echo wi_esc($it['desc']); ?></span>
                                <?php endif; ?>
                            </span>
                        </<?php echo $tag; ?>>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php
    }
}

if (!function_exists('wi_home_render_bg_banner')) {
    /**
     * 模块 8：图片背景按钮模块（bg_banner）
     */
    function wi_home_render_bg_banner($archive, array $cfg): void
    {
        $title = trim((string) ($cfg['title'] ?? ''));
        $desc = trim((string) ($cfg['desc'] ?? ''));
        $bgImage = wi_safe_cover($cfg['bg_image'] ?? '');
        $bgStyle = (isset($cfg['bg_style']) && $cfg['bg_style'] === 'scroll') ? 'scroll' : 'fixed';
        $overlay = max(0, min(90, isset($cfg['bg_overlay']) ? intval($cfg['bg_overlay']) : 55));

        $allowedBtnColors = ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'light', 'dark'];
        $rawBtns = isset($cfg['buttons']) && is_array($cfg['buttons']) ? $cfg['buttons'] : [];
        $buttons = [];
        foreach ($rawBtns as $b) {
            if (!is_array($b)) {
                continue;
            }
            $bt = trim((string) ($b['title'] ?? ''));
            $bl = wi_home_safe_link($b['link'] ?? '');
            if ($bt === '') {
                continue;
            }
            $bc = isset($b['color']) && in_array($b['color'], $allowedBtnColors, true) ? $b['color'] : 'primary';
            $buttons[] = [
                'title'  => $bt,
                'icon'   => trim((string) ($b['icon'] ?? '')),
                'link'   => $bl !== '' ? $bl : '#',
                'target' => (isset($b['target']) && $b['target'] === '_blank') ? '_blank' : '_self',
                'color'  => $bc,
            ];
            if (count($buttons) >= 4) {
                break;
            }
        }
        if ($title === '' && $desc === '' && empty($buttons)) {
            return;
        }

        $styles = ['--banner-overlay:' . sprintf('%.2f', $overlay / 100)];
        if ($bgImage !== '') {
            $styles[] = "background-image:url('" . wi_esc($bgImage) . "')";
        }
        ?>
        <section class="section section-bg-banner">
            <div class="container">
                <div class="wi-bg-banner is-bg-<?php echo wi_esc($bgStyle); ?><?php echo $bgImage === '' ? ' is-default-bg' : ''; ?>" style="<?php echo implode(';', $styles); ?>">
                    <span class="wi-bg-banner-shade" aria-hidden="true"></span>
                    <div class="wi-bg-banner-inner">
                        <?php if ($title !== ''): ?>
                            <h2 class="wi-bg-banner-title"><?php echo wi_esc($title); ?></h2>
                        <?php endif; ?>
                        <?php if ($desc !== ''): ?>
                            <p class="wi-bg-banner-desc"><?php echo wi_esc($desc); ?></p>
                        <?php endif; ?>
                        <?php if (!empty($buttons)): ?>
                            <div class="wi-bg-banner-actions">
                                <?php foreach ($buttons as $btn): ?>
                                    <?php
                                    $tAttr = $btn['target'] === '_blank' ? ' target="_blank" rel="noopener"' : '';
                                    $bIcon = '';
                                    if ($btn['icon'] !== '') {
                                        $bIcon = stripos($btn['icon'], 'svg:') === 0
                                            ? wi_render_nav_icon($btn['icon'])
                                            : wi_icon(preg_replace('/[^a-z0-9-]/', '', strtolower($btn['icon'])));
                                    }
                                    ?>
                                    <a class="wi-banner-btn is-<?php echo wi_esc($btn['color']); ?>" href="<?php echo wi_esc($btn['link']); ?>"<?php echo $tAttr; ?>>
                                        <?php echo $bIcon; ?>
                                        <span><?php echo wi_esc($btn['title']); ?></span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>
        <?php
    }
}

if (!function_exists('wi_home_render_title_posts')) {
    /**
     * 模块 12：纯标题文章展示（title_posts，多栏编号无图榜单列表）
     */
    function wi_home_render_title_posts($archive, array $cfg, array $ctx): void
    {
        $catRowsBySlug = $ctx['catRowsBySlug'];
        $title = trim((string) ($cfg['title'] ?? '精选导读'));
        $subtitle = trim((string) ($cfg['subtitle'] ?? ''));
        $cols = max(1, min(4, isset($cfg['columns']) ? intval($cfg['columns']) : 3));
        $count = max(2, min(12, isset($cfg['count']) ? intval($cfg['count']) : 5));
        $rawGroups = isset($cfg['groups']) && is_array($cfg['groups']) ? $cfg['groups'] : [];

        if (empty($rawGroups)) {
            $autoCats = wi_top_categories($cols, true);
            foreach ($autoCats as $ac) {
                $rawGroups[] = [
                    'category_slug' => $ac['slug'],
                    'orderby'       => 'date',
                    'title'         => $ac['name'],
                ];
            }
        }
        if (empty($rawGroups)) {
            return;
        }

        $targetBlank = wi_theme_opt('main_target_blank', false) ? ' target="_blank" rel="noopener"' : '';
        $renderedGroups = [];
        foreach (array_slice($rawGroups, 0, 8) as $idx => $grp) {
            if (!is_array($grp)) {
                continue;
            }
            $gSlug = trim((string) ($grp['category_slug'] ?? ''));
            $gOrder = isset($grp['orderby']) ? (string) $grp['orderby'] : 'date';
            $gItems = wi_home_query_posts([
                'category_slug' => ($gSlug !== '' && isset($catRowsBySlug[$gSlug])) ? $gSlug : '',
                'orderby'       => $gOrder,
                'limit'         => $count,
            ]);
            if (empty($gItems)) {
                continue;
            }
            $gTitle = trim((string) ($grp['title'] ?? ''));
            if ($gTitle === '') {
                $gTitle = isset($catRowsBySlug[$gSlug]['name']) ? $catRowsBySlug[$gSlug]['name'] : ('精选栏目 ' . ($idx + 1));
            }
            $catMeta = $gSlug !== '' ? wi_category_meta_by_slug($gSlug) : [];
            $gCover = wi_safe_cover($catMeta['cover'] ?? '');
            $gColor = wi_cat_palette($idx, $catMeta['color'] ?? '');
            $gMoreUrl = ($gSlug !== '' && isset($catRowsBySlug[$gSlug])) ? wi_category_url($gSlug) : '';

            $renderedGroups[] = [
                'title'    => $gTitle,
                'cover'    => $gCover,
                'color'    => $gColor,
                'more_url' => $gMoreUrl,
                'items'    => $gItems,
            ];
        }
        if (empty($renderedGroups)) {
            return;
        }
        ?>
        <section class="section section-title-posts">
            <div class="container">
                <?php if ($title !== '' || $subtitle !== ''): ?>
                    <div class="section-head is-centered">
                        <?php if ($title !== ''): ?>
                            <h2 class="section-title"><?php echo wi_esc($title); ?></h2>
                        <?php endif; ?>
                        <?php if ($subtitle !== ''): ?>
                            <p class="section-desc"><?php echo wi_esc($subtitle); ?></p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="wi-title-posts-grid" style="--tp-cols:<?php echo min($cols, count($renderedGroups)); ?>">
                    <?php foreach ($renderedGroups as $grp): ?>
                        <div class="wi-tp-col">
                            <div
                                class="wi-tp-head<?php echo $grp['cover'] !== '' ? ' has-cover' : ''; ?>"
                                style="<?php echo $grp['cover'] !== '' ? "background-image:url('" . wi_esc($grp['cover']) . "');" : ''; ?>--tp-accent:<?php echo wi_esc($grp['color']); ?>"
                            >
                                <span class="wi-tp-head-title"><?php echo wi_esc($grp['title']); ?></span>
                                <?php if ($grp['more_url'] !== ''): ?>
                                    <a class="wi-tp-head-more" href="<?php echo wi_esc($grp['more_url']); ?>">更多 <?php echo wi_icon('chevron-right'); ?></a>
                                <?php endif; ?>
                            </div>
                            <ol class="wi-tp-list">
                                <?php foreach ($grp['items'] as $n => $pItem): ?>
                                    <li class="wi-tp-item">
                                        <span class="wi-tp-num<?php echo $n < 3 ? ' is-top-' . ($n + 1) : ''; ?>"><?php echo $n + 1; ?></span>
                                        <a class="wi-tp-link" href="<?php echo wi_esc($pItem->permalink); ?>"<?php echo $targetBlank; ?> title="<?php echo wi_esc($pItem->title); ?>"><?php echo wi_esc($pItem->title); ?></a>
                                        <span class="wi-tp-views" title="阅读量"><?php echo wi_icon('eye'); ?><?php echo intval(wi_views($pItem)); ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ol>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php
    }
}

if (!function_exists('wi_home_render_coupons')) {
    /**
     * 模块 12（兼容保留）：优惠码领取（coupons）
     */
    function wi_home_render_coupons($archive, array $cfg): void
    {
        $cpTitle = trim((string) ($cfg['title'] ?? ''));
        if ($cpTitle === '') {
            $cpTitle = trim((string) wi_opt('couponTitle', '优惠码领取'));
        }
        $cpSubtitle = trim((string) ($cfg['subtitle'] ?? ''));
        if ($cpSubtitle === '') {
            $cpSubtitle = trim((string) wi_opt('couponDesc', ''));
        }
        $cpCols       = max(2, min(4, isset($cfg['columns']) ? intval($cfg['columns']) : 3));
        $cpLimit      = max(1, min(30, isset($cfg['limit']) ? intval($cfg['limit']) : 12));
        $cpSelected   = isset($cfg['selected_ids']) && is_array($cfg['selected_ids'])
            ? array_values(array_filter(array_map('intval', $cfg['selected_ids']), function ($v) { return $v > 0; }))
            : [];
        $cpShowBadge    = array_key_exists('show_badge', $cfg) ? (bool) $cfg['show_badge'] : true;
        $cpShowValidity = array_key_exists('show_validity', $cfg) ? (bool) $cfg['show_validity'] : true;
        $cpShowStatus   = array_key_exists('show_status', $cfg) ? (bool) $cfg['show_status'] : true;
        $cpCopyLabel    = trim((string) ($cfg['copy_label'] ?? '复制'));
        if ($cpCopyLabel === '') {
            $cpCopyLabel = '复制';
        }

        $coupons = [];
        if (function_exists('wi_coupons_structured')) {
            if (!empty($cpSelected)) {
                $pool = wi_coupons_structured(60);
                $byId = [];
                foreach ($pool as $row) {
                    if (!empty($row['id'])) {
                        $byId[intval($row['id'])] = $row;
                    }
                }
                foreach ($cpSelected as $cid) {
                    if (isset($byId[$cid])) {
                        $coupons[] = $byId[$cid];
                        if (count($coupons) >= $cpLimit) {
                            break;
                        }
                    }
                }
            } else {
                $coupons = wi_coupons_structured($cpLimit);
            }
        }
        if (empty($coupons)) {
            return;
        }
        ?>
        <section class="section section-coupons">
            <div class="container">
                <?php if ($cpTitle !== '' || $cpSubtitle !== ''): ?>
                    <div class="section-head is-centered">
                        <?php if ($cpTitle !== ''): ?>
                            <h2 class="section-title"><?php echo wi_esc($cpTitle); ?></h2>
                        <?php endif; ?>
                        <?php if ($cpSubtitle !== ''): ?>
                            <p class="section-desc"><?php echo wi_esc($cpSubtitle); ?></p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="coupon-grid" style="--coupon-cols:<?php echo $cpCols; ?>">
                    <?php $couponNow = time(); ?>
                    <?php foreach ($coupons as $coupon): ?>
                        <?php
                        $cId = isset($coupon['id']) ? intval($coupon['id']) : 0;
                        $cMerchant = isset($coupon['merchant']) ? trim((string) $coupon['merchant']) : '';
                        $cTitle = isset($coupon['title']) ? trim((string) $coupon['title']) : '';
                        $cCode = isset($coupon['code']) ? trim((string) $coupon['code']) : '';
                        $cDiscount = isset($coupon['discount_label']) ? trim((string) $coupon['discount_label']) : '';
                        $cDesc = isset($coupon['description']) ? trim((string) $coupon['description']) : '';
                        $cBadge = isset($coupon['badge']) ? trim((string) $coupon['badge']) : '';
                        $cAffUrl = wi_home_safe_link($coupon['aff_url'] ?? '');
                        $cExpiresAt = isset($coupon['expires_at']) ? intval($coupon['expires_at']) : 0;
                        $cExpired = !empty($coupon['is_expired']) || ($cExpiresAt > 0 && $cExpiresAt < $couponNow);
                        $cExpiringSoon = !$cExpired && $cExpiresAt > 0 && ($cExpiresAt - $couponNow) <= 7 * 86400;

                        if ($cExpired) {
                            $statusClass = 'is-expired';
                            $statusText = $cExpiresAt > 0 ? ('已过期 · ' . date('Y-m-d', $cExpiresAt)) : '已过期';
                        } elseif ($cExpiringSoon) {
                            $statusClass = 'is-soon';
                            $statusText = '截止 ' . date('Y-m-d', $cExpiresAt);
                        } elseif ($cExpiresAt > 0) {
                            $statusClass = 'is-valid';
                            $statusText = '截止 ' . date('Y-m-d', $cExpiresAt);
                        } else {
                            $statusClass = 'is-valid';
                            $statusText = '长期有效';
                        }

                        $brandText = $cMerchant !== '' ? $cMerchant : '优惠兑换卡';
                        $displayTitle = $cTitle !== '' && $cTitle !== '专属优惠' ? $cTitle : '';
                        $displayDesc = $cDesc !== '' ? $cDesc : ($displayTitle !== '' ? '' : '专属优惠兑换卡');
                        if ($displayTitle === '' && $displayDesc !== '') {
                            $displayTitle = $displayDesc;
                            $displayDesc = '';
                        }
                        ?>
                        <article class="coupon-card<?php echo $cExpired ? ' is-expired' : ''; ?>"<?php if ($cId > 0): ?> data-coupon-id="<?php echo $cId; ?>"<?php endif; ?>>
                            <div class="coupon-card-top">
                                <span class="coupon-brand">
                                    <span class="coupon-gift" aria-hidden="true"><?php echo wi_icon('gift'); ?></span>
                                    <span class="coupon-merchant"><?php echo wi_esc($brandText); ?></span>
                                    <?php if ($cpShowBadge && !$cExpired && $cBadge !== ''): ?>
                                        <span class="coupon-tag"><?php echo wi_esc($cBadge); ?></span>
                                    <?php endif; ?>
                                </span>
                                <?php if ($cpShowStatus): ?>
                                    <?php if ($cDiscount !== ''): ?>
                                        <span class="coupon-discount"><?php echo wi_esc($cDiscount); ?></span>
                                    <?php else: ?>
                                        <span class="coupon-status <?php echo $statusClass; ?>"><?php echo wi_esc($cExpired ? '已过期' : '可领取'); ?></span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>

                            <div class="coupon-body">
                                <?php if ($displayTitle !== ''): ?>
                                    <h3 class="coupon-title"><?php echo wi_esc($displayTitle); ?></h3>
                                <?php endif; ?>
                                <?php if ($displayDesc !== ''): ?>
                                    <p class="coupon-sub"><?php echo wi_esc($displayDesc); ?></p>
                                <?php endif; ?>
                                <?php if ($cpShowValidity): ?>
                                    <div class="coupon-validity-row">
                                        <span class="coupon-validity <?php echo $statusClass; ?>">
                                            <?php echo wi_icon('clock'); ?>
                                            <span><?php echo wi_esc($statusText); ?></span>
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="coupon-code-row">
                                <?php if ($cCode !== ''): ?>
                                    <code class="coupon-code" title="<?php echo wi_esc($cCode); ?>"><?php echo wi_esc($cCode); ?></code>
                                    <button
                                        class="coupon-copy"
                                        type="button"
                                        data-code="<?php echo wi_esc($cCode); ?>"
                                        <?php if ($cId > 0): ?>data-coupon-id="<?php echo $cId; ?>"<?php endif; ?>
                                        aria-label="复制优惠码 <?php echo wi_esc($cCode); ?>"
                                    >
                                        <?php echo wi_icon('copy'); ?><span><?php echo wi_esc($cpCopyLabel); ?></span>
                                    </button>
                                <?php else: ?>
                                    <span class="coupon-nocode">免码直享优惠</span>
                                <?php endif; ?>
                                <?php if ($cAffUrl !== ''): ?>
                                    <a
                                        class="coupon-go wi-coupon-go"
                                        href="<?php echo wi_esc($cAffUrl); ?>"
                                        <?php if ($cId > 0): ?>data-coupon-id="<?php echo $cId; ?>" data-coupon-aff="1"<?php endif; ?>
                                        target="_blank"
                                        rel="noopener noreferrer nofollow"
                                    >
                                        <span>去使用</span><?php echo wi_icon('external-link'); ?>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php
    }
}

if (!function_exists('wi_home_render_stats')) {
    /**
     * 模块 13：网站统计展示（stats，10 项指标 + 入视口数字递增动效）
     */
    function wi_home_render_stats($archive, array $cfg): void
    {
        $stTitle = trim((string) ($cfg['title'] ?? ''));
        $stBgRaw = trim((string) ($cfg['bg_image'] ?? ''));
        $statsCustomImg = $stBgRaw !== '' ? wi_safe_cover($stBgRaw) : '';
        $statsIsDefault = ($statsCustomImg === '');
        $stBgStyle    = (isset($cfg['bg_style']) && $cfg['bg_style'] === 'scroll') ? 'scroll' : 'fixed';
        $stAnimate    = array_key_exists('animate_count', $cfg) ? (bool) $cfg['animate_count'] : true;
        $stOverlay    = max(0, min(95, isset($cfg['bg_overlay']) ? intval($cfg['bg_overlay']) : 58));
        $stCols       = max(2, min(6, isset($cfg['columns']) ? intval($cfg['columns']) : 5));
        $stStartDate  = trim((string) ($cfg['start_date'] ?? ''));
        if ($stStartDate === '') {
            $stStartDate = (string) wi_opt('startDate', '');
        }
        $stRecentDays = max(1, min(365, isset($cfg['recent_days']) ? intval($cfg['recent_days']) : 7));

        $rawItems = isset($cfg['items']) && is_array($cfg['items']) ? $cfg['items'] : [];
        $statItems = [];
        foreach ($rawItems as $it) {
            if (!is_array($it) || (array_key_exists('enabled', $it) && empty($it['enabled']))) {
                continue;
            }
            $itType = isset($it['type']) ? (string) $it['type'] : 'custom';
            $itLabel = trim((string) ($it['label'] ?? ''));
            $itSuffix = trim((string) ($it['suffix'] ?? ''));
            $itVal = '';
            $itRawNum = null;

            switch ($itType) {
                case 'days':
                    $itRawNum = wi_days_since($stStartDate);
                    $itVal = (string) $itRawNum;
                    if ($itLabel === '') {
                        $itLabel = '运营天数';
                    }
                    break;
                case 'posts':
                    $itRawNum = wi_post_count();
                    $itVal = (string) $itRawNum;
                    if ($itLabel === '') {
                        $itLabel = '文章总数';
                    }
                    break;
                case 'recent_posts':
                    $itRawNum = wi_recent_post_count($stRecentDays);
                    $itVal = (string) $itRawNum;
                    if ($itLabel === '') {
                        $itLabel = '近' . $stRecentDays . '天更新';
                    }
                    break;
                case 'comments':
                    $itRawNum = wi_comment_count();
                    $itVal = (string) $itRawNum;
                    if ($itLabel === '') {
                        $itLabel = '评论总数';
                    }
                    break;
                case 'views':
                    $itRawNum = wi_total_views();
                    $itVal = number_format($itRawNum);
                    if ($itLabel === '') {
                        $itLabel = '浏览量总数';
                    }
                    break;
                case 'categories':
                    $itRawNum = wi_category_count();
                    $itVal = (string) $itRawNum;
                    if ($itLabel === '') {
                        $itLabel = '分类总数';
                    }
                    break;
                case 'tags':
                    $itRawNum = wi_home_tag_count();
                    $itVal = (string) $itRawNum;
                    if ($itLabel === '') {
                        $itLabel = '标签总数';
                    }
                    break;
                case 'users':
                    $itRawNum = wi_user_count();
                    $itVal = (string) $itRawNum;
                    if ($itLabel === '') {
                        $itLabel = '注册用户';
                    }
                    break;
                case 'today_users':
                    $itRawNum = wi_home_today_user_count();
                    $itVal = (string) $itRawNum;
                    if ($itLabel === '') {
                        $itLabel = '今日新增用户';
                    }
                    break;
                case 'vip_users':
                case 'count_user_vip':
                    $itRawNum = 0;
                    if (function_exists('wi_wishop_enabled') && wi_wishop_enabled()
                        && class_exists('\TypechoPlugin\WiShop\Plugin')
                        && method_exists('\TypechoPlugin\WiShop\Plugin', 'countValidVipUsers')) {
                        try {
                            $itRawNum = max(0, intval(\TypechoPlugin\WiShop\Plugin::countValidVipUsers()));
                        } catch (\Throwable $e) {
                            $itRawNum = 0;
                        }
                    }
                    $itVal = (string) $itRawNum;
                    if ($itLabel === '') {
                        $itLabel = 'VIP 会员';
                    }
                    break;
                case 'custom':
                default:
                    $itVal = trim((string) ($it['value'] ?? ''));
                    if (is_numeric(str_replace(',', '', $itVal))) {
                        $itRawNum = intval(str_replace(',', '', $itVal));
                    }
                    if ($itLabel === '') {
                        $itLabel = '自定义数据';
                    }
                    break;
            }

            $statItems[] = [
                'value'   => $itVal,
                'raw_num' => $itRawNum,
                'suffix'  => $itSuffix,
                'label'   => $itLabel,
            ];
        }
        if (empty($statItems)) {
            return;
        }

        if ($statsIsDefault) {
            $statsPanelStyle = sprintf('--stats-overlay:%.2f', $stOverlay / 100);
        } else {
            $statsPanelStyle = sprintf(
                "background-image:url('%s');--stats-overlay:%.2f",
                wi_esc($statsCustomImg),
                $stOverlay / 100
            );
        }
        ?>
        <section class="section section-stats" aria-label="<?php echo wi_esc($stTitle !== '' ? $stTitle : '站点数据概览'); ?>">
            <div class="container">
                <?php if ($stTitle !== ''): ?>
                    <div class="section-head is-centered">
                        <h2 class="section-title"><?php echo wi_esc($stTitle); ?></h2>
                    </div>
                <?php endif; ?>
                <div class="stats-panel is-bg-<?php echo wi_esc($stBgStyle); ?><?php echo $statsIsDefault ? ' is-default-bg' : ''; ?>" style="<?php echo $statsPanelStyle; ?>">
                    <div class="stats-grid" style="--stats-cols:<?php echo min($stCols, max(1, count($statItems))); ?>">
                        <?php foreach ($statItems as $stat): ?>
                            <div class="stat">
                                <strong>
                                    <span class="stat-num"<?php if ($stAnimate && $stat['raw_num'] !== null && $stat['raw_num'] > 0): ?> data-count-target="<?php echo intval($stat['raw_num']); ?>" data-count-comma="<?php echo strpos($stat['value'], ',') !== false ? '1' : '0'; ?>"<?php endif; ?>><?php echo wi_esc($stat['value']); ?></span><?php if ($stat['suffix'] !== ''): ?><em class="stat-suffix"><?php echo wi_esc($stat['suffix']); ?></em><?php endif; ?>
                                </strong>
                                <span><?php echo wi_esc($stat['label']); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </section>
        <?php
    }
}

if (!function_exists('wi_home_render_shop_cdk_cards')) {
    /**
     * 商城软桥接：优惠码 / 卡密发放展示（shop_cdk_cards）
     * 停用 WiShop 插件时 0 报错、0 额外 SQL。
     */
    function wi_home_render_shop_cdk_cards($archive, array $cfg): void
    {
        if (!function_exists('wi_wishop_enabled') || !wi_wishop_enabled()) {
            return;
        }
        if (!class_exists('\TypechoPlugin\WiShop\Plugin')
            || !method_exists('\TypechoPlugin\WiShop\Plugin', 'renderHomeCdkCards')) {
            return;
        }
        try {
            $html = (string) \TypechoPlugin\WiShop\Plugin::renderHomeCdkCards([
                'title'    => trim((string) ($cfg['title'] ?? '优惠码领取')),
                'desc'     => trim((string) ($cfg['desc'] ?? ($cfg['subtitle'] ?? ''))),
                'cdk_data' => (string) ($cfg['cdk_data'] ?? ''),
            ]);
            if ($html !== '') {
                echo $html;
            }
        } catch (\Throwable $e) {
            // 软桥接静默降级
        }
    }
}

if (!function_exists('wi_home_render_shop_vip_cards')) {
    /**
     * 商城软桥接：VIP 会员套餐介绍展示（shop_vip_cards）
     * 停用 WiShop 插件时 0 报错、0 额外 SQL。
     */
    function wi_home_render_shop_vip_cards($archive, array $cfg): void
    {
        if (!function_exists('wi_wishop_enabled') || !wi_wishop_enabled()) {
            return;
        }
        if (!class_exists('\TypechoPlugin\WiShop\Plugin')
            || !method_exists('\TypechoPlugin\WiShop\Plugin', 'renderHomeVipCards')) {
            return;
        }
        try {
            $html = (string) \TypechoPlugin\WiShop\Plugin::renderHomeVipCards([
                'title' => trim((string) ($cfg['title'] ?? '加入 VIP 尊享特权')),
                'desc'  => trim((string) ($cfg['desc'] ?? ($cfg['subtitle'] ?? ''))),
            ]);
            if ($html !== '') {
                echo $html;
            }
        } catch (\Throwable $e) {
            // 软桥接静默降级
        }
    }
}

if (!function_exists('wi_render_home_modules')) {
    /**
     * 主入口：按编排顺序渲染全部启用的首页模块
     */
    function wi_render_home_modules($archive, array $homeLayout): void
    {
        $brandMedia = function_exists('wi_resolve_brand_media') ? wi_resolve_brand_media() : ['logo_light' => ''];
        $avatarImg = !empty($brandMedia['logo_light'])
            ? $brandMedia['logo_light']
            : (wi_theme_image('assets/img/logo.png') . '?v=' . wi_asset_ver('assets/img/logo.webp'));

        $allCatData = wi_all_categories_cached();
        $catRowsBySlug = [];
        $catRowsByName = [];
        foreach ($allCatData['rows'] as $catRow) {
            $catRowsBySlug[$catRow['slug']] = $catRow;
            $catRowsByName[strtolower(trim((string) $catRow['name']))] = $catRow;
        }

        $ctx = [
            'avatarImg'           => $avatarImg,
            'catRowsBySlug'       => $catRowsBySlug,
            'catRowsByName'       => $catRowsByName,
            'recentPostsRendered' => 0,
            'activityRendered'    => 0,
            'categoriesRendered'  => 0,
            'lcpClaimed'          => false,
        ];

        foreach ($homeLayout as $blockIdx => $block) {
            if (!is_array($block) || empty($block['enabled'])) {
                continue;
            }
            $type = isset($block['type']) ? (string) $block['type'] : '';
            $cfg = isset($block['config']) && is_array($block['config']) ? $block['config'] : [];

            switch ($type) {
                case 'hero':
                    wi_home_render_hero($archive, $cfg, $ctx);
                    $ctx['lcpClaimed'] = true;
                    break;
                case 'activity':
                    wi_home_render_activity($archive, $cfg, $ctx);
                    break;
                case 'categories':
                    wi_home_render_categories($archive, $cfg, $ctx);
                    break;
                case 'recent_posts':
                    wi_home_render_recent_posts($archive, $cfg, intval($blockIdx), $ctx);
                    break;
                case 'category_showcase':
                    wi_home_render_category_showcase($archive, $cfg, intval($blockIdx), $ctx);
                    break;
                case 'slider':
                    wi_home_render_slider($archive, $cfg, intval($blockIdx));
                    $ctx['lcpClaimed'] = true;
                    break;
                case 'cms_posts':
                    wi_home_render_cms_posts($archive, $cfg, $ctx);
                    break;
                case 'division':
                    wi_home_render_division($archive, $cfg);
                    break;
                case 'bg_banner':
                    wi_home_render_bg_banner($archive, $cfg);
                    $ctx['lcpClaimed'] = true;
                    break;
                case 'title_posts':
                    wi_home_render_title_posts($archive, $cfg, $ctx);
                    break;
                case 'coupons':
                    wi_home_render_coupons($archive, $cfg);
                    break;
                case 'shop_cdk_cards':
                    wi_home_render_shop_cdk_cards($archive, $cfg);
                    break;
                case 'shop_vip_cards':
                    wi_home_render_shop_vip_cards($archive, $cfg);
                    break;
                case 'stats':
                    wi_home_render_stats($archive, $cfg);
                    break;
                default:
                    break;
            }
        }
    }
}

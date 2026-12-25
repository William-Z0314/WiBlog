<?php
/**
 * WiBlog 搜索结果页模板
 *
 * 响应主题高级搜索配置：enable_site_search、search_title_only、enable_cat_search 与 cat 分类筛选参数。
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
$enableSiteSearch = array_key_exists('enable_site_search', $themeOpts) ? (bool) $themeOpts['enable_site_search'] : true;
$searchTitleOnly = !empty($themeOpts['search_title_only']);
$enableCatSearch = !empty($themeOpts['enable_cat_search']);

$searchKeyword = trim((string) $this->getArchiveTitle());
if ($searchKeyword === '' && isset($_GET['s'])) {
    $searchKeyword = trim((string) $_GET['s']);
}
$selectedCatSlug = isset($_GET['cat']) ? trim((string) $_GET['cat']) : '';
$searchCatOptions = $enableCatSearch
    ? wi_category_select_options(
        intval($themeOpts['search_cat_depth'] ?? 1),
        (string) ($themeOpts['search_cat_orderby'] ?? 'order')
    )
    : [];

$searchTotal = intval($this->getTotal());
$hotKeywords = wi_parse_list(wi_opt('heroKeywords', '技术,教程,Linux,开发,笔记,工具'), 8);
$headingText = $searchKeyword !== '' ? ('搜索：' . $searchKeyword) : '站内搜索';

// 当启用仅搜标题或指定分类时，走精准 SQL 搜索并分页
$useCustomSearch = $enableSiteSearch && $searchKeyword !== '' && ($searchTitleOnly || $selectedCatSlug !== '');
$customItems = [];
$customTotalPages = 1;
$searchPage = max(1, isset($_GET['spage']) ? intval($_GET['spage']) : 1);
$perPage = max(1, intval($this->options->pageSize ?? 12));

if ($useCustomSearch) {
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

        $likePattern = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $searchKeyword) . '%';
        $safeLike = $db->getAdapter()->quoteValue($likePattern);
        if ($searchTitleOnly) {
            $where[] = "c.title LIKE {$safeLike}";
        } else {
            $where[] = "(c.title LIKE {$safeLike} OR c.text LIKE {$safeLike})";
        }

        if ($selectedCatSlug !== '') {
            if (isset($allCatData['by_slug'][$selectedCatSlug])) {
                $targetMid = intval($allCatData['by_slug'][$selectedCatSlug]);
                $mids = [$targetMid];
                foreach ($allCatData['rows'] as $cr) {
                    if (isset($cr['parent']) && intval($cr['parent']) === $targetMid) {
                        $mids[] = intval($cr['mid']);
                    }
                }
                $midsSql = implode(',', array_unique($mids));
                $where[] = "EXISTS (SELECT 1 FROM `{$prefix}relationships` r_sc WHERE r_sc.cid = c.cid AND r_sc.mid IN ({$midsSql}))";
            } else {
                $where[] = '1 = 0';
            }
        }

        $whereStr = implode(' AND ', $where);
        $countRow = $db->fetchRow(
            $db->query("SELECT COUNT(*) AS total FROM `{$prefix}contents` c WHERE {$whereStr}")
        );
        $searchTotal = $countRow ? intval($countRow['total']) : 0;
        $customTotalPages = max(1, intval(ceil($searchTotal / $perPage)));
        if ($searchPage > $customTotalPages) {
            $searchPage = $customTotalPages;
        }
        $offset = ($searchPage - 1) * $perPage;

        if ($searchTotal > 0) {
            $rows = $db->fetchAll(
                $db->query(
                    "SELECT c.cid, c.title, c.slug, c.created, c.modified, c.text, c.commentsNum, c.password "
                    . "FROM `{$prefix}contents` c WHERE {$whereStr} "
                    . "ORDER BY c.created DESC, c.cid DESC LIMIT {$perPage} OFFSET {$offset}"
                )
            ) ?: [];
            $cids = [];
            foreach ($rows as $r) {
                $cids[] = intval($r['cid']);
            }
            if (!empty($cids)) {
                wi_prefetch_post_fields($cids);
                wi_prefetch_post_categories($cids);
            }
            foreach ($rows as $r) {
                $customItems[] = wi_home_row_to_item($r);
            }
        }
    } catch (\Throwable $e) {
        $customItems = [];
        $searchTotal = 0;
    }
}

// 记录站内热搜词（仅在搜索开启时执行）
if ($enableSiteSearch && $searchKeyword !== '' && class_exists('\TypechoPlugin\WiAdmin\Db')) {
    try {
        $kwLen = function_exists('mb_strlen') ? mb_strlen($searchKeyword, 'UTF-8') : strlen($searchKeyword);
        if ($kwLen >= 2) {
            $clientIp = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
            $kwNorm = function_exists('mb_strtolower') ? mb_strtolower($searchKeyword, 'UTF-8') : strtolower($searchKeyword);
            $dedupKey = 'srch_page_' . md5($clientIp . '|' . $kwNorm);
            if (\TypechoPlugin\WiAdmin\Db::cacheGet($dedupKey) === null) {
                \TypechoPlugin\WiAdmin\Db::recordSearchKeyword($searchKeyword);
                \TypechoPlugin\WiAdmin\Db::cacheSet($dedupKey, 1, 60);
            }
        }
    } catch (\Throwable $e) {
        // 统计失败不影响搜索结果渲染
    }
}

$buildSearchPageUrl = function ($p) use ($searchKeyword, $selectedCatSlug) {
    $params = ['s' => $searchKeyword];
    if ($selectedCatSlug !== '') {
        $params['cat'] = $selectedCatSlug;
    }
    if ($p > 1) {
        $params['spage'] = $p;
    }
    return wi_home_url('?' . http_build_query($params));
};
?>
<main id="main" class="site-main inner-main">

    <?php if (!$enableSiteSearch): ?>
        <section class="container archive-content">
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true"><?php echo wi_icon('search'); ?></div>
                <h2>站内搜索已暂停</h2>
                <p>管理员当前已关闭全站搜索功能，请通过顶部分类导航或归档页面浏览内容。</p>
                <div class="empty-state-actions">
                    <a class="btn btn-primary" href="<?php echo wi_esc(wi_home_url()); ?>"><?php echo wi_icon('home'); ?>返回首页</a>
                </div>
            </div>
        </section>
    <?php else: ?>
        <div class="container archive-hero-wrap">
            <section class="archive-hero is-search">
                <div class="archive-hero-inner">
                    <nav class="breadcrumb" aria-label="当前位置">
                        <a href="<?php echo wi_esc(wi_home_url()); ?>">首页</a>
                        <span class="breadcrumb-sep" aria-hidden="true">/</span>
                        <span class="current" aria-current="page"><?php echo wi_esc($headingText); ?></span>
                    </nav>

                    <div class="archive-head-row">
                        <h1 class="archive-title"><?php echo wi_esc($headingText); ?></h1>
                        <span class="archive-count">共 <?php echo $searchTotal; ?> 篇</span>
                    </div>

                    <form class="archive-search<?php echo !empty($searchCatOptions) ? ' has-cat-select' : ''; ?>" method="get" action="<?php echo wi_esc(wi_home_url()); ?>" role="search">
                        <span class="archive-search-icon" aria-hidden="true"><?php echo wi_icon('search'); ?></span>
                        <?php if (!empty($searchCatOptions)): ?>
                            <select class="archive-search-cat" name="cat" aria-label="按分类筛选">
                                <option value="">全站</option>
                                <?php foreach ($searchCatOptions as $sc): ?>
                                    <option value="<?php echo wi_esc($sc['slug']); ?>"<?php echo $selectedCatSlug === $sc['slug'] ? ' selected' : ''; ?>><?php echo wi_esc($sc['label']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                        <input
                            type="search"
                            name="s"
                            value="<?php echo wi_esc($searchKeyword); ?>"
                            placeholder="<?php echo $searchTitleOnly ? '按文章标题重新搜索…' : '输入关键词重新搜索…'; ?>"
                            aria-label="搜索关键词"
                            autocomplete="off"
                        >
                        <button class="btn btn-primary" type="submit">搜索</button>
                    </form>

                    <?php if (!empty($hotKeywords)): ?>
                        <div class="archive-hots" aria-label="热门搜索词">
                            <span class="archive-hots-label"><?php echo wi_icon('flame'); ?>热门搜索</span>
                            <div class="archive-hots-list">
                                <?php foreach ($hotKeywords as $keyword): ?>
                                    <?php $isCurrentKw = ($searchKeyword !== '' && $keyword === $searchKeyword); ?>
                                    <a class="chip<?php echo $isCurrentKw ? ' is-active' : ''; ?>" href="<?php echo wi_esc(wi_home_url('?s=' . rawurlencode($keyword))); ?>">
                                        <?php echo wi_esc($keyword); ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>

        <section class="container archive-content">
            <?php
            $gridMeta = wi_post_grid_attrs();
            ?>
            <?php if ($useCustomSearch): ?>
                <?php if (!empty($customItems)): ?>
                    <div class="<?php echo wi_esc($gridMeta['class']); ?>" id="postGrid" <?php echo $gridMeta['attr']; ?>>
                        <?php foreach ($customItems as $sIdx => $item): ?>
                            <?php
                            wi_render_post_card($item, [
                                'title_tag' => 'h2',
                                'style'     => $gridMeta['style'],
                                'priority'  => ($sIdx === 0),
                                'eager'     => ($sIdx < 2),
                            ]);
                            ?>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($customTotalPages > 1): ?>
                        <div class="section-more">
                            <nav class="pagination" aria-label="搜索结果分页">
                                <?php if ($searchPage > 1): ?>
                                    <span class="page-item is-prev"><a href="<?php echo wi_esc($buildSearchPageUrl($searchPage - 1)); ?>">上一页</a></span>
                                <?php endif; ?>
                                <?php
                                $spStart = max(1, $searchPage - 2);
                                $spEnd = min($customTotalPages, $searchPage + 2);
                                for ($p = $spStart; $p <= $spEnd; $p++):
                                ?>
                                    <?php if ($p === $searchPage): ?>
                                        <span class="page-item is-current"><span><?php echo $p; ?></span></span>
                                    <?php else: ?>
                                        <span class="page-item"><a href="<?php echo wi_esc($buildSearchPageUrl($p)); ?>"><?php echo $p; ?></a></span>
                                    <?php endif; ?>
                                <?php endfor; ?>
                                <?php if ($searchPage < $customTotalPages): ?>
                                    <span class="page-item is-next"><a href="<?php echo wi_esc($buildSearchPageUrl($searchPage + 1)); ?>">下一页</a></span>
                                <?php endif; ?>
                            </nav>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <div class="empty-state-icon" aria-hidden="true"><?php echo wi_icon('search'); ?></div>
                        <h2>没有找到相关内容</h2>
                        <p>没有找到与“<?php echo wi_esc($searchKeyword); ?>”相关的文章，请尝试切换分类或更换关键词。</p>
                        <div class="empty-state-actions">
                            <a class="btn btn-primary" href="<?php echo wi_esc(wi_home_url('?s=' . rawurlencode($searchKeyword))); ?>">全站搜索该词</a>
                            <a class="btn btn-ghost" href="<?php echo wi_esc(wi_home_url()); ?>"><?php echo wi_icon('home'); ?>返回首页</a>
                        </div>
                    </div>
                <?php endif; ?>
            <?php elseif ($this->have()): ?>
                <?php
                wi_prefetch_post_fields($this);
                wi_prefetch_post_categories($this);
                ?>
                <div class="<?php echo wi_esc($gridMeta['class']); ?>" id="postGrid" <?php echo $gridMeta['attr']; ?>>
                    <?php $sCardIdx = 0; while ($this->next()): ?>
                        <?php
                        wi_render_post_card($this, [
                            'title_tag' => 'h2',
                            'style'     => $gridMeta['style'],
                            'priority'  => ($sCardIdx === 0),
                            'eager'     => ($sCardIdx < 2),
                        ]);
                        $sCardIdx++;
                        ?>
                    <?php endwhile; ?>
                </div>

                <div class="section-more">
                    <?php wi_render_pagination($this); ?>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-state-icon" aria-hidden="true"><?php echo wi_icon('search'); ?></div>
                    <h2>没有找到相关内容</h2>
                    <?php if ($searchKeyword !== ''): ?>
                        <p>没有找到与“<?php echo wi_esc($searchKeyword); ?>”相关的文章，请尝试更换或缩短关键词，也可以点击下方热门词快速检索。</p>
                    <?php else: ?>
                        <p>请输入关键词开始搜索，或直接点击下方热门词浏览相关内容。</p>
                    <?php endif; ?>

                    <?php if (!empty($hotKeywords)): ?>
                        <div class="empty-state-hots">
                            <?php foreach ($hotKeywords as $keyword): ?>
                                <a class="chip" href="<?php echo wi_esc(wi_home_url('?s=' . rawurlencode($keyword))); ?>">
                                    <?php echo wi_esc($keyword); ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="empty-state-actions">
                        <a class="btn btn-primary" href="<?php echo wi_esc(wi_home_url()); ?>"><?php echo wi_icon('home'); ?>返回首页</a>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

</main>
<?php $this->need('footer.php'); ?>

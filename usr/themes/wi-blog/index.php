<?php
/**
 * WiBlog 现代主题（组件化可编排首页 · 亮暗双色 · 7 大核心模块）
 *
 * @package WiBlog
 * @author WiBlog
 * @version 2.2.0
 * @link https://github.com/William-Z0314/WiBlog
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

$this->need('header.php');

$homeLayout = wi_home_layout();
$avatarImg  = wi_theme_image('assets/img/logo.svg');
$allCatData = wi_all_categories_cached();
$catRowsBySlug = [];
$catRowsByName = [];
foreach ($allCatData['rows'] as $catRow) {
    $catRowsBySlug[$catRow['slug']] = $catRow;
    $catRowsByName[strtolower(trim((string) $catRow['name']))] = $catRow;
}

$recentPostsRendered = 0;
$activityRendered = 0;
$categoriesRendered = 0;
?>

<main id="main" class="site-main home-main">

<?php foreach ($homeLayout as $blockIdx => $block): ?>
    <?php
    if (!is_array($block) || empty($block['enabled'])) {
        continue;
    }
    $blockType = isset($block['type']) ? (string) $block['type'] : '';
    $cfg = isset($block['config']) && is_array($block['config']) ? $block['config'] : [];
    ?>

    <?php if ($blockType === 'hero'): ?>
        <?php
        $heroTitle = trim((string) ($cfg['title'] ?? ''));
        if ($heroTitle === '') {
            $heroTitle = (string) wi_opt('heroTitle', $this->options->title);
        }
        $heroDesc = trim((string) ($cfg['subtitle'] ?? ''));
        if ($heroDesc === '') {
            $heroDesc = (string) wi_opt('heroDesc', $this->options->description);
        }
        $heroBgRaw = trim((string) ($cfg['bg_image'] ?? ''));
        $heroCustomImg = $heroBgRaw !== '' ? wi_safe_cover($heroBgRaw) : '';
        if ($heroCustomImg === '') {
            $optHeroRaw = trim((string) wi_opt('heroImage', ''));
            $heroCustomImg = $optHeroRaw !== '' ? wi_safe_cover($optHeroRaw) : '';
        }
        $heroIsDefault = ($heroCustomImg === '');
        $heroImage = $heroCustomImg;
        $heroOverlay = max(0, min(95, isset($cfg['bg_overlay']) ? intval($cfg['bg_overlay']) : 52));
        $heroHeight  = max(200, min(720, isset($cfg['height']) ? intval($cfg['height']) : 380));
        $heroAlign   = (isset($cfg['align']) && $cfg['align'] === 'left') ? 'left' : 'center';
        $showSearch  = array_key_exists('show_search', $cfg) ? (bool) $cfg['show_search'] : true;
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

        if ($heroIsDefault) {
            $heroStyle = sprintf(
                "--hero-height:%dpx;--hero-overlay:%.2f",
                $heroHeight,
                $heroOverlay / 100
            );
        } else {
            $heroStyle = sprintf(
                "background-image:url('%s');--hero-height:%dpx;--hero-overlay:%.2f",
                wi_esc($heroImage),
                $heroHeight,
                $heroOverlay / 100
            );
        }
        $heroClasses = ['hero'];
        if ($heroIsDefault) {
            $heroClasses[] = 'is-default-bg';
        }
        if ($heroAlign === 'left') {
            $heroClasses[] = 'is-left';
        }
        ?>
        <!-- Hero 主视觉 -->
        <section class="<?php echo implode(' ', $heroClasses); ?>" style="<?php echo $heroStyle; ?>">
            <div class="hero-shade" aria-hidden="true"></div>
            <div class="container hero-content">
                <?php if ($heroTitle !== ''): ?>
                    <h1 class="hero-title"><?php echo wi_esc($heroTitle); ?></h1>
                <?php endif; ?>
                <?php if ($heroDesc !== ''): ?>
                    <p class="hero-desc"><?php echo wi_esc($heroDesc); ?></p>
                <?php endif; ?>

                <?php if ($showSearch): ?>
                    <form class="hero-search" method="get" action="<?php $this->options->siteUrl(); ?>" role="search">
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

    <?php elseif ($blockType === 'activity'): ?>
        <?php
        $activityRendered += 1;
        $isPrimaryActivity = ($activityRendered === 1);
        $actLabel = trim((string) ($cfg['label'] ?? '网站动态'));
        if ($actLabel === '') {
            $actLabel = '网站动态';
        }
        $showNotice = array_key_exists('show_notice', $cfg) ? (bool) $cfg['show_notice'] : true;
        $noticeText = trim((string) ($cfg['notice_text'] ?? ''));
        if ($noticeText === '') {
            $noticeText = '欢迎访问 ' . $this->options->title . '，持续更新服务器教程与云服务实测内容';
        }
        $actLimit = max(1, min(20, isset($cfg['limit']) ? intval($cfg['limit']) : 6));
        $activities = wi_activity($actLimit);
        $hasAnyActivity = $showNotice || !empty($activities);
        ?>
        <?php if ($hasAnyActivity): ?>
            <!-- 网站动态条 -->
            <section class="activity"<?php if ($isPrimaryActivity): ?> id="activity"<?php endif; ?> data-activity-root aria-label="<?php echo wi_esc($actLabel); ?>">
                <div class="container">
                    <div class="activity-card">
                        <div class="activity-label">
                            <?php echo wi_icon('megaphone'); ?>
                            <span><?php echo wi_esc($actLabel); ?></span>
                        </div>

                        <div class="activity-viewport">
                            <div class="activity-track"<?php if ($isPrimaryActivity): ?> id="activityTrack"<?php endif; ?> data-activity-track>
                                <?php $firstActRendered = false; ?>
                                <?php if ($showNotice): ?>
                                    <?php $firstActRendered = true; ?>
                                    <div class="activity-item is-active">
                                        <img class="activity-avatar" src="<?php echo wi_esc($avatarImg); ?>" alt="" width="20" height="20" loading="lazy">
                                        <span class="activity-kind kind-notice">公告</span>
                                        <span class="activity-text"><?php echo wi_esc($noticeText); ?></span>
                                        <time class="activity-time">最新</time>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($activities)): ?>
                                    <?php foreach ($activities as $item): ?>
                                        <?php $isActFirst = !$firstActRendered; $firstActRendered = true; ?>
                                        <a class="activity-item<?php echo $isActFirst ? ' is-active' : ''; ?>" href="<?php echo wi_esc($item['url']); ?>">
                                            <img class="activity-avatar" src="<?php echo wi_esc($avatarImg); ?>" alt="" width="20" height="20" loading="lazy">
                                            <span class="activity-kind kind-<?php echo wi_esc($item['kind']); ?>"><?php echo $item['kind'] === 'post' ? '更新' : '评论'; ?></span>
                                            <span class="activity-text"><?php echo wi_esc($item['text']); ?> <strong>《<?php echo wi_esc($item['title']); ?>》</strong></span>
                                            <time class="activity-time"><?php echo wi_esc(wi_relative_time($item['time'])); ?></time>
                                        </a>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="activity-controls">
                            <button class="activity-arrow"<?php if ($isPrimaryActivity): ?> id="activityPrev"<?php endif; ?> data-activity-prev type="button" aria-label="上一条动态">
                                <?php echo wi_icon('chevron-left'); ?>
                            </button>
                            <button class="activity-arrow"<?php if ($isPrimaryActivity): ?> id="activityNext"<?php endif; ?> data-activity-next type="button" aria-label="下一条动态">
                                <?php echo wi_icon('chevron-right'); ?>
                            </button>
                        </div>
                    </div>
                </div>
            </section>
        <?php endif; ?>

    <?php elseif ($blockType === 'categories'): ?>
        <?php
        $categoriesRendered += 1;
        $catTitle    = trim((string) ($cfg['title'] ?? ''));
        $catSubtitle = trim((string) ($cfg['subtitle'] ?? ''));
        $catMode     = (isset($cfg['mode']) && $cfg['mode'] === 'custom') ? 'custom' : 'auto';
        $catLimit    = max(1, min(20, isset($cfg['limit']) ? intval($cfg['limit']) : 5));
        $catCols     = max(2, min(6, isset($cfg['columns']) ? intval($cfg['columns']) : 5));
        $catHeight   = max(64, min(240, isset($cfg['card_height']) ? intval($cfg['card_height']) : 102));
        $catBgMode   = (isset($cfg['bg_mode']) && $cfg['bg_mode'] === 'custom') ? 'custom' : 'theme';
        $catBgLight  = $catBgMode === 'custom' ? wi_safe_cover((string) ($cfg['bg_light'] ?? '')) : '';
        $catBgDark   = $catBgMode === 'custom' ? wi_safe_cover((string) ($cfg['bg_dark'] ?? '')) : '';
        $useCustomBg = ($catBgMode === 'custom' && ($catBgLight !== '' || $catBgDark !== ''));
        $catShowCount  = array_key_exists('show_count', $cfg) ? (bool) $cfg['show_count'] : true;
        $catExactCount = (isset($cfg['count_format']) && $cfg['count_format'] === 'exact');
        $catShowIcon   = array_key_exists('show_icon', $cfg) ? (bool) $cfg['show_icon'] : true;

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
        ?>
        <?php if (!empty($blockCategories)): ?>
            <!-- 分类导航卡片 -->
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
                    <div class="cat-grid<?php echo $useCustomBg ? ' is-custom-bg' : ''; ?>"<?php if ($categoriesRendered === 1): ?> id="catCarousel"<?php endif; ?> style="<?php echo implode(';', $catGridStyles); ?>">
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
                </div>
            </section>
        <?php endif; ?>

    <?php elseif ($blockType === 'recent_posts'): ?>
        <?php
        $recentPostsRendered += 1;
        $isPrimaryRecent = ($recentPostsRendered === 1);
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

        $tabCategories = [];
        if ($rpShowTabs) {
            if ($rpTabsMode === 'custom' && !empty($cfg['tab_slugs']) && is_array($cfg['tab_slugs'])) {
                foreach ($cfg['tab_slugs'] as $slugVal) {
                    $slugKey = trim((string) $slugVal);
                    if ($slugKey !== '' && isset($catRowsBySlug[$slugKey])) {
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
                $tabCategories = wi_top_categories($rpTabLimit, true);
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

        $useMainLoop = $isPrimaryRecent;
        $postsWidget = $this;
        if (!$useMainLoop) {
            $this->widget(
                'Widget_Archive@recent_block_' . intval($blockIdx),
                'pageSize=' . $rpPostsLimit . '&type=index&checkPermalink=0'
            )->to($postsWidget);
        } elseif (!$rpShowPag && method_exists($this, 'getCurrentPage') && intval($this->getCurrentPage()) <= 1) {
            $mainPageSize = isset($this->parameter->pageSize) ? intval($this->parameter->pageSize) : 12;
            if ($rpPostsLimit > $mainPageSize) {
                $this->widget(
                    'Widget_Archive@recent_ext_' . intval($blockIdx),
                    'pageSize=' . $rpPostsLimit . '&type=index&checkPermalink=0'
                )->to($postsWidget);
                $useMainLoop = false;
            }
        }

        $gridMeta = wi_post_grid_attrs($rpStyle, $rpCols);
        $gridId = $isPrimaryRecent ? 'postGrid' : ('postGrid_' . intval($blockIdx));
        $tabsId = $isPrimaryRecent ? 'postTabs' : ('postTabs_' . intval($blockIdx));
        ?>
        <!-- 最近发布 -->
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
                            <div class="post-tabs" id="<?php echo wi_esc($tabsId); ?>" data-post-tabs data-target="#<?php echo wi_esc($gridId); ?>" role="tablist" aria-label="文章分类筛选">
                                <button class="tab is-active" type="button" data-filter="all" role="tab" aria-selected="true"><?php echo wi_esc($rpAllLabel); ?></button>
                                <?php foreach ($tabCategories as $cat): ?>
                                    <button class="tab" type="button" data-filter="<?php echo wi_esc($cat['slug']); ?>" role="tab" aria-selected="false"><?php echo wi_esc($cat['name']); ?></button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php
                wi_prefetch_post_fields($postsWidget);
                wi_prefetch_post_categories($postsWidget);
                $renderedCards = 0;
                ?>
                <div class="<?php echo wi_esc($gridMeta['class']); ?>" id="<?php echo wi_esc($gridId); ?>" <?php echo $gridMeta['attr']; ?>>
                    <?php while ($postsWidget->next()): ?>
                        <?php
                        if ($renderedCards >= $rpPostsLimit) {
                            break;
                        }
                        $renderedCards += 1;
                        wi_render_post_card($postsWidget, [
                            'title_tag'       => 'h3',
                            'style'           => $gridMeta['style'],
                            'child_to_parent' => $childToParentSlug,
                        ]);
                        ?>
                    <?php endwhile; ?>
                </div>

                <?php if ($rpShowPag && $useMainLoop): ?>
                    <div class="section-more">
                        <?php wi_render_pagination($this); ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

    <?php elseif ($blockType === 'category_showcase'): ?>
        <?php
        $scSlug = trim((string) ($cfg['category_slug'] ?? ''));
        if ($scSlug === '') {
            $scSlug = (string) wi_opt('featuredCategory', '');
        }
        $scLimit = max(1, min(16, isset($cfg['limit']) ? intval($cfg['limit']) : 5));
        $scLayout = isset($cfg['layout']) && in_array($cfg['layout'], ['featured', 'grid', 'list'], true)
            ? $cfg['layout']
            : 'featured';
        $scTag = isset($cfg['featured_tag']) ? trim((string) $cfg['featured_tag']) : '置顶';
        $scShowExcerpt = array_key_exists('show_excerpt', $cfg) ? (bool) $cfg['show_excerpt'] : true;
        $scShowMeta    = array_key_exists('show_meta', $cfg) ? (bool) $cfg['show_meta'] : true;
        $scShowMore    = array_key_exists('show_more_link', $cfg) ? (bool) $cfg['show_more_link'] : true;
        $scMoreText    = trim((string) ($cfg['more_text'] ?? '查看更多'));
        if ($scMoreText === '') {
            $scMoreText = '查看更多';
        }
        $scMoreUrlRaw = trim((string) ($cfg['more_url'] ?? ''));
        $scMoreUrl = '';
        if ($scMoreUrlRaw !== '' && !preg_match('/^\s*(?:javascript|vbscript|data):/i', $scMoreUrlRaw)) {
            $scMoreUrl = strpos($scMoreUrlRaw, '/') === 0 ? $scMoreUrlRaw : (string) \Typecho\Common::safeUrl($scMoreUrlRaw);
        }

        $showcaseFromCat = true;
        $showcaseAlias = 'Widget_Archive@showcase_' . intval($blockIdx);
        $this->widget(
            $showcaseAlias,
            'pageSize=' . $scLimit . '&type=category&checkPermalink=0',
            'slug=' . rawurlencode($scSlug)
        )->to($showcase);
        if (!$showcase->have()) {
            $showcaseFromCat = false;
            $this->widget(
                'Widget_Archive@showcase_fb_' . intval($blockIdx),
                'pageSize=' . $scLimit . '&checkPermalink=0'
            )->to($showcase);
        }

        $scTitle = trim((string) ($cfg['title'] ?? ''));
        if ($scTitle === '') {
            if (isset($catRowsBySlug[$scSlug]['name'])) {
                $scTitle = $catRowsBySlug[$scSlug]['name'];
            } else {
                $scTitle = '精选专题';
            }
        }
        $scDesc = trim((string) ($cfg['description'] ?? ''));
        if ($scDesc === '' && $showcaseFromCat) {
            try {
                $scDesc = trim(strip_tags((string) $showcase->getDescription()));
            } catch (\Throwable $e) {
                $scDesc = '';
            }
        }
        if ($scDesc === '') {
            $scCatMeta = wi_category_meta_by_slug($scSlug);
            if (!empty($scCatMeta['seo_desc'])) {
                $scDesc = trim((string) $scCatMeta['seo_desc']);
            }
        }
        if ($scMoreUrl === '' && $showcaseFromCat) {
            $scMoreUrl = wi_category_url($scSlug);
        }
        ?>
        <?php if ($showcase->have()): ?>
            <?php
            wi_prefetch_post_fields($showcase);
            wi_prefetch_post_categories($showcase);
            ?>
            <!-- 分类专题展示 -->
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
                        $showcase->next();
                        $featuredMainExcerpt = $scShowExcerpt ? wi_excerpt($showcase, 64) : '';
                        $featuredMainThumb = wi_thumbnail($showcase);
                        $featuredMainDefault = wi_is_default_thumb($featuredMainThumb);
                        $hasRightItems = ($scLimit > 1 && $showcase->length > 1);
                        ?>
                        <div class="featured-grid<?php echo $hasRightItems ? '' : ' is-single'; ?>">
                            <a class="featured-main<?php echo $featuredMainDefault ? ' is-default-thumb' : ''; ?>" href="<?php $showcase->permalink(); ?>">
                                <?php if (!$featuredMainDefault): ?>
                                    <img class="featured-main-img" src="<?php echo wi_esc($featuredMainThumb); ?>" alt="<?php $showcase->title(); ?>" loading="lazy" width="720" height="450">
                                <?php endif; ?>
                                <span class="featured-main-shade" aria-hidden="true"></span>
                                <?php if ($scTag !== ''): ?>
                                    <span class="featured-tag"><?php echo wi_esc($scTag); ?></span>
                                <?php endif; ?>
                                <div class="featured-main-body">
                                    <h3 class="featured-main-title"><?php $showcase->title(); ?></h3>
                                    <?php if ($featuredMainExcerpt !== ''): ?>
                                        <p class="featured-main-desc"><?php echo wi_esc($featuredMainExcerpt); ?></p>
                                    <?php endif; ?>
                                    <?php if ($scShowMeta): ?>
                                        <div class="featured-meta">
                                            <span><?php echo wi_icon('clock'); ?><?php $showcase->date('Y-m-d'); ?></span>
                                            <span><?php echo wi_icon('eye'); ?><?php echo wi_views($showcase); ?> 阅读</span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </a>

                            <?php if ($hasRightItems): ?>
                                <div class="featured-list">
                                    <?php while ($showcase->next()): ?>
                                        <?php
                                        $featuredItemThumb = wi_thumbnail($showcase);
                                        $featuredItemDefault = wi_is_default_thumb($featuredItemThumb);
                                        ?>
                                        <a class="featured-item" href="<?php $showcase->permalink(); ?>">
                                            <span class="featured-item-thumb<?php echo $featuredItemDefault ? ' is-default-thumb' : ''; ?>">
                                                <?php if (!$featuredItemDefault): ?>
                                                    <img src="<?php echo wi_esc($featuredItemThumb); ?>" alt="<?php $showcase->title(); ?>" loading="lazy" width="240" height="152">
                                                <?php endif; ?>
                                            </span>
                                            <span class="featured-item-body">
                                                <strong class="featured-item-title"><?php $showcase->title(); ?></strong>
                                                <?php if ($scShowMeta): ?>
                                                    <span class="featured-item-meta">
                                                        <span><?php echo wi_icon('clock'); ?><?php $showcase->date('Y-m-d'); ?></span>
                                                        <span><?php echo wi_icon('eye'); ?><?php echo wi_views($showcase); ?> 阅读</span>
                                                    </span>
                                                <?php endif; ?>
                                            </span>
                                        </a>
                                    <?php endwhile; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php elseif ($scLayout === 'grid'): ?>
                        <?php $scGridMeta = wi_post_grid_attrs('grid', 0, 'showcase-grid'); ?>
                        <div class="<?php echo wi_esc($scGridMeta['class']); ?>" <?php echo $scGridMeta['attr']; ?>>
                            <?php while ($showcase->next()): ?>
                                <?php
                                wi_render_post_card($showcase, [
                                    'title_tag'     => 'h3',
                                    'style'         => 'grid',
                                    'show_excerpt'  => $scShowExcerpt,
                                    'show_meta_bar' => $scShowMeta,
                                ]);
                                ?>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <?php $scListMeta = wi_post_grid_attrs('list', 2, 'showcase-list'); ?>
                        <div class="<?php echo wi_esc($scListMeta['class']); ?>" <?php echo $scListMeta['attr']; ?>>
                            <?php while ($showcase->next()): ?>
                                <?php
                                wi_render_post_card($showcase, [
                                    'title_tag'     => 'h3',
                                    'style'         => 'list',
                                    'show_excerpt'  => $scShowExcerpt,
                                    'show_meta_bar' => $scShowMeta,
                                ]);
                                ?>
                            <?php endwhile; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($scShowMore && $scMoreUrl !== ''): ?>
                        <div class="featured-footer">
                            <a class="text-link" href="<?php echo wi_esc($scMoreUrl); ?>"><?php echo wi_esc($scMoreText); ?> <?php echo wi_icon('arrow-right'); ?></a>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

    <?php elseif ($blockType === 'coupons'): ?>
        <?php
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
        ?>
        <?php if (!empty($coupons)): ?>
            <!-- 优惠码 / 会员兑换卡 -->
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
                            $cAffRaw = isset($coupon['aff_url']) ? trim((string) $coupon['aff_url']) : '';
                            $cAffUrl = '';
                            if ($cAffRaw !== '' && !preg_match('/^\s*(?:javascript|vbscript|data):/i', $cAffRaw)) {
                                $cAffUrl = strpos($cAffRaw, '/') === 0 ? $cAffRaw : (string) \Typecho\Common::safeUrl($cAffRaw);
                            }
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
        <?php endif; ?>

    <?php elseif ($blockType === 'stats'): ?>
        <?php
        $stTitle = trim((string) ($cfg['title'] ?? ''));
        $stBgRaw = trim((string) ($cfg['bg_image'] ?? ''));
        $statsCustomImg = $stBgRaw !== '' ? wi_safe_cover($stBgRaw) : '';
        $statsIsDefault = ($statsCustomImg === '');
        $stBg    = $statsCustomImg;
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

            switch ($itType) {
                case 'days':
                    $itVal = (string) wi_days_since($stStartDate);
                    if ($itLabel === '') {
                        $itLabel = '运营天数';
                    }
                    break;
                case 'posts':
                    $itVal = (string) wi_post_count();
                    if ($itLabel === '') {
                        $itLabel = '文章总数';
                    }
                    break;
                case 'recent_posts':
                    $itVal = (string) wi_recent_post_count($stRecentDays);
                    if ($itLabel === '') {
                        $itLabel = '近' . $stRecentDays . '天更新';
                    }
                    break;
                case 'comments':
                    $itVal = (string) wi_comment_count();
                    if ($itLabel === '') {
                        $itLabel = '评论总数';
                    }
                    break;
                case 'views':
                    $itVal = number_format(wi_total_views());
                    if ($itLabel === '') {
                        $itLabel = '浏览量总数';
                    }
                    break;
                case 'categories':
                    $itVal = (string) wi_category_count();
                    if ($itLabel === '') {
                        $itLabel = '分类总数';
                    }
                    break;
                case 'users':
                    $itVal = (string) wi_user_count();
                    if ($itLabel === '') {
                        $itLabel = '注册用户';
                    }
                    break;
                case 'custom':
                default:
                    $itVal = trim((string) ($it['value'] ?? ''));
                    if ($itLabel === '') {
                        $itLabel = '自定义数据';
                    }
                    break;
            }

            $statItems[] = [
                'value'  => $itVal,
                'suffix' => $itSuffix,
                'label'  => $itLabel,
            ];
        }

        if ($statsIsDefault) {
            $statsPanelStyle = sprintf('--stats-overlay:%.2f', $stOverlay / 100);
        } else {
            $statsPanelStyle = sprintf(
                "background-image:url('%s');--stats-overlay:%.2f",
                wi_esc($stBg),
                $stOverlay / 100
            );
        }
        ?>
        <?php if (!empty($statItems)): ?>
            <!-- 站点概览统计条 -->
            <section class="section section-stats" aria-label="<?php echo wi_esc($stTitle !== '' ? $stTitle : '站点数据概览'); ?>">
                <div class="container">
                    <?php if ($stTitle !== ''): ?>
                        <div class="section-head is-centered">
                            <h2 class="section-title"><?php echo wi_esc($stTitle); ?></h2>
                        </div>
                    <?php endif; ?>
                    <div class="stats-panel<?php echo $statsIsDefault ? ' is-default-bg' : ''; ?>" style="<?php echo $statsPanelStyle; ?>">
                        <div class="stats-grid" style="--stats-cols:<?php echo min($stCols, max(1, count($statItems))); ?>">
                            <?php foreach ($statItems as $stat): ?>
                                <div class="stat">
                                    <strong><?php echo wi_esc($stat['value']); ?><?php if ($stat['suffix'] !== ''): ?><em class="stat-suffix"><?php echo wi_esc($stat['suffix']); ?></em><?php endif; ?></strong>
                                    <span><?php echo wi_esc($stat['label']); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </section>
        <?php endif; ?>

    <?php endif; ?>
<?php endforeach; ?>

</main>

<?php $this->need('footer.php'); ?>

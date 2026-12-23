<?php
/**
 * 标签聚合
 *
 * @package custom
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

$this->need('header.php');

$tagItems = [];
$minCount = PHP_INT_MAX;
$maxCount = 0;

\Widget\Metas\Tag\Cloud::alloc('sort=count&desc=1&limit=200')->to($tags);
while ($tags->next()) {
    $cnt = intval($tags->count);
    $tagItems[] = [
        'name'      => (string) $tags->name,
        'permalink' => (string) $tags->permalink,
        'count'     => $cnt,
    ];
    if ($cnt < $minCount) {
        $minCount = $cnt;
    }
    if ($cnt > $maxCount) {
        $maxCount = $cnt;
    }
}
if ($minCount === PHP_INT_MAX) {
    $minCount = 0;
}

$allCategories = wi_top_categories(40, false);
$catCount = count($allCategories);
foreach ($allCategories as $c) {
    if (!empty($c['children'])) {
        $catCount += count($c['children']);
    }
}
?>
<main id="main" class="site-main inner-main">

    <div class="container page-layout">
        <header class="archive-hero is-page">
            <div class="archive-hero-inner">
                <nav class="breadcrumb" aria-label="当前位置">
                    <a href="<?php echo wi_esc(wi_home_url()); ?>">首页</a>
                    <span class="breadcrumb-sep" aria-hidden="true">/</span>
                    <span class="current" aria-current="page"><?php $this->title(); ?></span>
                </nav>

                <div class="archive-head-row">
                    <h1 class="archive-title"><?php $this->title(); ?></h1>
                    <span class="archive-count"><?php echo count($tagItems); ?> 个标签</span>
                    <span class="archive-count"><?php echo $catCount; ?> 个分类</span>
                </div>
                <p class="archive-desc">按主题标签与全站分类快速定位相关技术文档、测评与教程。</p>
            </div>
        </header>

        <section class="tags-section-card" aria-labelledby="tagsWallTitle">
            <div class="tags-section-head">
                <h2 class="tags-section-title" id="tagsWallTitle"><?php echo wi_icon('tag'); ?>全部标签</h2>
                <span class="tags-section-sub">按文章数量分层</span>
            </div>

            <?php if (!empty($tagItems)): ?>
                <div class="tags-wall">
                    <?php
                    $span = max(1, $maxCount - $minCount);
                    foreach ($tagItems as $t):
                        $ratio = ($t['count'] - $minCount) / $span;
                        if ($ratio >= 0.75 && $t['count'] >= 3) {
                            $tier = 'is-tier-4';
                        } elseif ($ratio >= 0.45 && $t['count'] >= 2) {
                            $tier = 'is-tier-3';
                        } elseif ($ratio >= 0.2) {
                            $tier = 'is-tier-2';
                        } else {
                            $tier = 'is-tier-1';
                        }
                    ?>
                        <a class="tag-pill <?php echo wi_esc($tier); ?>" href="<?php echo wi_esc($t['permalink']); ?>">
                            <span class="tag-pill-hash" aria-hidden="true">#</span>
                            <span class="tag-pill-name"><?php echo wi_esc($t['name']); ?></span>
                            <span class="tag-pill-count"><?php echo intval($t['count']); ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="tags-empty-inline">
                    <?php echo wi_icon('tag'); ?>
                    <span>当前站点暂未为文章添加标签，可以通过下方分类总览浏览全部内容。</span>
                </div>
            <?php endif; ?>
        </section>

        <?php if (!empty($allCategories)): ?>
            <section class="tags-section-card" aria-labelledby="catsOverviewTitle">
                <div class="tags-section-head">
                    <h2 class="tags-section-title" id="catsOverviewTitle"><?php echo wi_icon('folder'); ?>分类导航总览</h2>
                    <span class="tags-section-sub">共 <?php echo $catCount; ?> 个分类</span>
                </div>

                <div class="cats-overview-grid">
                    <?php foreach ($allCategories as $index => $cat): ?>
                        <?php
                        $catIcon = isset($cat['meta']['icon']) ? trim((string) $cat['meta']['icon']) : '';
                        $catColor = wi_cat_palette($index, isset($cat['meta']['color']) ? (string) $cat['meta']['color'] : '');
                        ?>
                        <div class="cat-overview-card">
                            <a class="cat-overview-main" href="<?php echo wi_esc($cat['url']); ?>">
                                <span class="cat-overview-icon" style="background:<?php echo wi_esc($catColor); ?>;">
                                    <?php echo $catIcon !== '' && function_exists('wi_render_nav_icon') ? wi_render_nav_icon($catIcon) : wi_icon('folder'); ?>
                                </span>
                                <span class="cat-overview-name"><?php echo wi_esc($cat['name']); ?></span>
                                <span class="archive-count"><?php echo intval($cat['count']); ?> 篇</span>
                            </a>
                            <?php if (!empty($cat['children'])): ?>
                                <div class="cat-overview-children">
                                    <?php foreach ($cat['children'] as $child): ?>
                                        <a class="chip" href="<?php echo wi_esc($child['url']); ?>">
                                            <span><?php echo wi_esc($child['name']); ?></span>
                                            <span class="side-cat-count"><?php echo intval($child['count']); ?></span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    </div>

</main>
<?php $this->need('footer.php'); ?>

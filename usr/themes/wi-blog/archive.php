<?php
/**
 * WiBlog 归档页模板（分类 / 标签 / 作者 / 日期）
 *
 * @package WiBlog
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

$this->need('header.php');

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
$fallbackCategories = !$this->have() ? wi_top_categories(6) : [];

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

                <?php if (!empty($childCategories)): ?>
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

    <section class="container archive-content">
        <?php if ($this->have()): ?>
            <?php
            wi_prefetch_post_fields($this);
            wi_prefetch_post_categories($this);
            $gridMeta = wi_post_grid_attrs();
            ?>
            <div class="<?php echo wi_esc($gridMeta['class']); ?>" id="postGrid" <?php echo $gridMeta['attr']; ?>>
                <?php while ($this->next()): ?>
                    <?php
                    wi_render_post_card($this, [
                        'title_tag' => 'h2',
                        'style'     => $gridMeta['style'],
                    ]);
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
    </section>

</main>
<?php $this->need('footer.php'); ?>

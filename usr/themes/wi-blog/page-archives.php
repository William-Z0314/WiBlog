<?php
/**
 * 归档时间轴
 *
 * @package custom
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

$this->need('header.php');

$totalPosts = wi_post_count();
$totalDays = wi_days_since(wi_opt('startDate', ''));
$totalCategories = 0;
try {
    $db = \Typecho\Db::get();
    $catRow = $db->fetchRow(
        $db->select(['COUNT(mid)' => 'total'])
            ->from('table.metas')
            ->where('type = ?', 'category')
            ->where('slug <> ?', 'uncategorized')
    );
    $totalCategories = $catRow ? intval($catRow['total']) : 0;
} catch (\Throwable $e) {
    $totalCategories = count(wi_top_categories(50, false));
}

// 按年份/月份聚合全站已发布文章
$grouped = [];
$yearCounts = [];
\Widget\Contents\Post\Recent::alloc('pageSize=10000')->to($allPosts);
wi_prefetch_post_categories($allPosts);
while ($allPosts->next()) {
    $ts = intval($allPosts->created);
    $year = date('Y', $ts);
    $month = date('m', $ts);
    $firstCat = wi_primary_category(wi_post_categories($allPosts));

    if (!isset($grouped[$year])) {
        $grouped[$year] = [];
        $yearCounts[$year] = 0;
    }
    if (!isset($grouped[$year][$month])) {
        $grouped[$year][$month] = [];
    }
    $grouped[$year][$month][] = [
        'title'       => (string) $allPosts->title,
        'permalink'   => (string) $allPosts->permalink,
        'day'         => date('m-d', $ts),
        'cat_name'    => $firstCat ? (string) $firstCat['name'] : '',
        'cat_url'     => $firstCat ? wi_category_url($firstCat['slug']) : '',
        'commentsNum' => intval($allPosts->commentsNum),
    ];
    $yearCounts[$year]++;
}
$years = array_keys($grouped);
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
                    <span class="archive-count">共 <?php echo $totalPosts; ?> 篇</span>
                </div>

                <div class="timeline-stats">
                    <div class="timeline-stat">
                        <strong><?php echo $totalPosts; ?></strong>
                        <span>文章总数</span>
                    </div>
                    <div class="timeline-stat">
                        <strong><?php echo $totalCategories; ?></strong>
                        <span>内容分类</span>
                    </div>
                    <div class="timeline-stat">
                        <strong><?php echo $totalDays; ?></strong>
                        <span>建站天数</span>
                    </div>
                </div>

                <?php if (!empty($years)): ?>
                    <nav class="archive-subcats timeline-years" aria-label="年份快速跳转">
                        <span class="archive-subcats-label"><?php echo wi_icon('calendar'); ?>年份</span>
                        <div class="archive-subcats-list">
                            <?php foreach ($years as $y): ?>
                                <a class="chip" href="#year-<?php echo wi_esc($y); ?>">
                                    <?php echo wi_esc($y); ?> 年
                                    <span class="side-cat-count"><?php echo intval($yearCounts[$y]); ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </nav>
                <?php endif; ?>
            </div>
        </header>

        <?php if (!empty($grouped)): ?>
            <div class="archives-timeline">
                <?php foreach ($grouped as $year => $months): ?>
                    <section class="timeline-year-card" id="year-<?php echo wi_esc($year); ?>">
                        <div class="timeline-year-head">
                            <h2 class="timeline-year-title"><?php echo wi_esc($year); ?></h2>
                            <span class="archive-count"><?php echo intval($yearCounts[$year]); ?> 篇</span>
                        </div>

                        <?php foreach ($months as $month => $posts): ?>
                            <div class="timeline-month-group">
                                <h3 class="timeline-month-label"><?php echo intval($month); ?> 月</h3>
                                <ul class="timeline-list">
                                    <?php foreach ($posts as $item): ?>
                                        <li class="timeline-item">
                                            <time class="timeline-date"><?php echo wi_esc($item['day']); ?></time>
                                            <a class="timeline-link" href="<?php echo wi_esc($item['permalink']); ?>"><?php echo wi_esc($item['title']); ?></a>
                                            <?php if ($item['cat_name'] !== ''): ?>
                                                <a class="timeline-cat" href="<?php echo wi_esc($item['cat_url']); ?>"><?php echo wi_esc($item['cat_name']); ?></a>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endforeach; ?>
                    </section>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true"><?php echo wi_icon('archive'); ?></div>
                <h2>暂无归档文章</h2>
                <p>当前还没有已发布的文章，发布文章后这里会自动按年月生成时间轴。</p>
                <div class="empty-state-actions">
                    <a class="btn btn-primary" href="<?php echo wi_esc(wi_home_url()); ?>"><?php echo wi_icon('home'); ?>返回首页</a>
                </div>
            </div>
        <?php endif; ?>
    </div>

</main>
<?php $this->need('footer.php'); ?>

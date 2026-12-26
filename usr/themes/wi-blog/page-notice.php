<?php
/**
 * 网站公告
 *
 * @package custom
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

$this->need('header.php');

$vanPages = function_exists('wi_van_pages') ? wi_van_pages() : [];
$headOn = array_key_exists('notice_head_on', $vanPages) ? (bool) $vanPages['notice_head_on'] : true;
$headBg = function_exists('wi_van_safe_media_url') ? wi_van_safe_media_url($vanPages['notice_head_bg'] ?? '') : '';
$headSub = trim((string) ($vanPages['notice_head_subtitle'] ?? ''));
$rawItems = isset($vanPages['notice_items']) && is_array($vanPages['notice_items']) ? $vanPages['notice_items'] : [];

$notices = [];
foreach ($rawItems as $row) {
    if (!is_array($row)) {
        continue;
    }
    $nTitle = trim((string) ($row['title'] ?? ($row['notice_title'] ?? '')));
    $nDate = trim((string) ($row['date'] ?? ($row['notice_time'] ?? '')));
    $nContent = trim((string) ($row['content'] ?? ($row['notice_content'] ?? '')));
    if ($nTitle === '' && $nContent === '') {
        continue;
    }
    $notices[] = [
        'title'   => $nTitle !== '' ? $nTitle : '站点公告',
        'date'    => $nDate,
        'content' => function_exists('wi_sanitize_popup_html') ? wi_sanitize_popup_html($nContent) : nl2br(wi_esc($nContent)),
    ];
}

$siteTitleText = function_exists('wi_site_title_text') ? wi_site_title_text() : trim((string) $this->options->title);
$rawPageContent = trim(strip_tags((string) $this->content));
$showComments = $this->allow('comment') || intval($this->commentsNum) > 0;
?>
<main id="main" class="site-main inner-main">
    <div class="container page-layout van-page-wrap">
        <?php if ($headOn): ?>
            <header class="van-page-hero<?php echo $headBg !== '' ? ' has-cover' : ''; ?>"<?php if ($headBg !== ''): ?> style="background-image:url('<?php echo wi_esc($headBg); ?>')"<?php endif; ?>>
                <div class="van-page-hero-inner">
                    <nav class="breadcrumb" aria-label="当前位置">
                        <a href="<?php echo wi_esc(wi_home_url()); ?>">首页</a>
                        <span class="breadcrumb-sep" aria-hidden="true">/</span>
                        <span class="current" aria-current="page"><?php $this->title(); ?></span>
                    </nav>
                    <div class="van-page-hero-head">
                        <h1 class="van-page-title"><?php $this->title(); ?></h1>
                        <?php if (!empty($notices)): ?>
                            <span class="van-page-pill">共 <?php echo count($notices); ?> 条公告</span>
                        <?php endif; ?>
                    </div>
                    <?php if ($headSub !== ''): ?>
                        <p class="van-page-sub"><?php echo wi_esc($headSub); ?></p>
                    <?php endif; ?>
                </div>
            </header>
        <?php endif; ?>

        <?php if (!empty($notices)): ?>
            <section class="van-notice-timeline" aria-label="站点公告时间轴">
                <?php foreach ($notices as $idx => $item): ?>
                    <article class="van-notice-item<?php echo $idx === 0 ? ' is-latest' : ''; ?>">
                        <span class="van-notice-dot" aria-hidden="true"></span>
                        <div class="van-notice-card">
                            <div class="van-notice-card-head">
                                <h2 class="van-notice-title"><?php echo wi_esc($item['title']); ?></h2>
                                <div class="van-notice-meta">
                                    <span class="van-notice-site"><?php echo wi_esc($siteTitleText); ?></span>
                                    <?php if ($item['date'] !== ''): ?>
                                        <time class="van-notice-date" datetime="<?php echo wi_esc($item['date']); ?>">
                                            <?php echo wi_icon('calendar'); ?><?php echo wi_esc($item['date']); ?>
                                        </time>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php if ($item['content'] !== ''): ?>
                                <div class="van-notice-body"><?php echo $item['content']; ?></div>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php elseif ($rawPageContent === ''): ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true"><?php echo wi_icon('megaphone'); ?></div>
                <h2>暂无公告记录</h2>
                <p>可在后台「主题设置 → Van 独立页配置 → 网站公告」中添加公告条目。</p>
            </div>
        <?php endif; ?>

        <?php if ($rawPageContent !== '' || $showComments): ?>
            <article class="post-article page-article van-page-extra">
                <?php if ($rawPageContent !== ''): ?>
                    <div class="post-content entry-content">
                        <?php wi_render_content($this); ?>
                    </div>
                <?php endif; ?>
                <?php if ($showComments): ?>
                    <?php $this->need('comments.php'); ?>
                <?php endif; ?>
            </article>
        <?php endif; ?>
    </div>
</main>
<?php $this->need('footer.php'); ?>

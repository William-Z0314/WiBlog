<?php
/**
 * WiBlog 搜索结果页模板
 *
 * @package WiBlog
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

$this->need('header.php');

$searchKeyword = trim((string) $this->getArchiveTitle());
$searchTotal = intval($this->getTotal());
$hotKeywords = wi_parse_list(wi_opt('heroKeywords', '技术,教程,Linux,开发,笔记,工具'), 8);
$headingText = $searchKeyword !== '' ? ('搜索：' . $searchKeyword) : '站内搜索';

// #10 / #13 记录站内热搜词（安全守卫 + 60 秒 IP+词去重，异常静默忽略）
if ($searchKeyword !== '' && class_exists('\TypechoPlugin\WiAdmin\Db')) {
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
?>
<main id="main" class="site-main inner-main">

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

                <form class="archive-search" method="get" action="<?php echo wi_esc(wi_home_url()); ?>" role="search">
                    <span class="archive-search-icon" aria-hidden="true"><?php echo wi_icon('search'); ?></span>
                    <input
                        type="search"
                        name="s"
                        value="<?php echo wi_esc($searchKeyword); ?>"
                        placeholder="输入关键词重新搜索…"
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

</main>
<?php $this->need('footer.php'); ?>

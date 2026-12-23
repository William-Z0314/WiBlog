<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

use TypechoPlugin\WiAdmin\Db;

$stats = Db::dashboardStats();
$recentPosts = Db::recentPosts(6);
$recentComments = Db::recentComments(6);
$recentLogs = Db::recentLogs(8);
$hotPosts = Db::hotPosts(10);
$hotKeywords = Db::topSearchKeywords(10);

include __DIR__ . '/_top.php';
?>

<p class="wi-subtitle">集中查看站点内容、用户安全与运营插件状态。WiAdmin 版本 <?php echo wiadmin_h(Db::VERSION); ?></p>

<div class="wi-stats">
    <a class="wi-stat" href="<?php echo wiadmin_h($options->adminUrl('manage-posts.php', true)); ?>">
        <span class="wi-stat-label">已发布文章</span>
        <strong><?php echo (int) $stats['posts']; ?></strong>
        <small>独立页面 <?php echo (int) $stats['pages']; ?></small>
    </a>
    <a class="wi-stat" href="<?php echo wiadmin_h($options->adminUrl('manage-comments.php', true)); ?>">
        <span class="wi-stat-label">评论总数</span>
        <strong><?php echo (int) $stats['comments']; ?></strong>
        <small>待审核 <?php echo (int) $stats['pending_comments']; ?></small>
    </a>
    <a class="wi-stat" href="<?php echo wiadmin_h($options->adminUrl('manage-users.php', true)); ?>">
        <span class="wi-stat-label">注册用户</span>
        <strong><?php echo (int) $stats['users']; ?></strong>
        <small>已封禁 <?php echo (int) $stats['banned_users']; ?></small>
    </a>
    <a class="wi-stat" href="<?php echo wiadmin_h($options->adminUrl('manage-categories.php', true)); ?>">
        <span class="wi-stat-label">分类 / 标签</span>
        <strong><?php echo (int) $stats['categories']; ?> / <?php echo (int) $stats['tags']; ?></strong>
        <small>内容组织</small>
    </a>
    <a class="wi-stat" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/popups.php')); ?>">
        <span class="wi-stat-label">弹窗</span>
        <strong><?php echo (int) $stats['popups_enabled']; ?> / <?php echo (int) $stats['popups']; ?></strong>
        <small>启用 / 总数</small>
    </a>
    <a class="wi-stat" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/logs.php')); ?>">
        <span class="wi-stat-label">24 小时登录失败</span>
        <strong><?php echo (int) $stats['failed_24h']; ?></strong>
        <small>自定义菜单 <?php echo (int) $stats['menus']; ?> 项</small>
    </a>
</div>

<div class="wi-quick">
    <a class="wi-btn wi-btn-primary" href="<?php echo wiadmin_h($options->adminUrl('write-post.php', true)); ?>">写文章</a>
    <a class="wi-btn" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/popups.php')); ?>">管理弹窗</a>
    <a class="wi-btn" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/menus.php')); ?>">菜单管理</a>
    <a class="wi-btn" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/coupons.php')); ?>">优惠码</a>
    <a class="wi-btn" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/links.php')); ?>">友链管理</a>
    <a class="wi-btn" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/shortlinks.php')); ?>">返利短链</a>
    <a class="wi-btn" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/series.php')); ?>">系列专栏</a>
    <a class="wi-btn" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/integrations.php')); ?>">集成扩展</a>
    <a class="wi-btn" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/users.php')); ?>">管理用户</a>
    <a class="wi-btn" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/settings.php')); ?>">插件设置</a>
</div>

<div class="wi-grid-2">
    <section class="wi-card">
        <div class="wi-card-head">
            <h3>最近文章</h3>
            <a href="<?php echo wiadmin_h($options->adminUrl('manage-posts.php', true)); ?>">全部文章</a>
        </div>
        <?php if (empty($recentPosts)): ?>
            <p class="wi-empty">还没有文章。</p>
        <?php else: ?>
            <table class="wi-table">
                <thead><tr><th>标题</th><th>状态</th><th>时间</th></tr></thead>
                <tbody>
                <?php foreach ($recentPosts as $post): ?>
                    <tr>
                        <td>
                            <a href="<?php echo wiadmin_h($options->adminUrl('write-post.php?cid=' . (int) $post['cid'], true)); ?>">
                                <?php echo wiadmin_h($post['title'] !== '' ? $post['title'] : '（无标题）'); ?>
                            </a>
                        </td>
                        <td><?php echo wiadmin_badge($post['status'] === 'publish' ? '已发布' : (string) $post['status'], $post['status'] === 'publish' ? 'green' : 'gray'); ?></td>
                        <td><?php echo wiadmin_h(wiadmin_dt($post['created'])); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="wi-card">
        <div class="wi-card-head">
            <h3>最近评论</h3>
            <a href="<?php echo wiadmin_h($options->adminUrl('manage-comments.php', true)); ?>">全部评论</a>
        </div>
        <?php if (empty($recentComments)): ?>
            <p class="wi-empty">还没有评论。</p>
        <?php else: ?>
            <table class="wi-table">
                <thead><tr><th>评论者</th><th>内容</th><th>状态</th></tr></thead>
                <tbody>
                <?php foreach ($recentComments as $comment): ?>
                    <tr>
                        <td><?php echo wiadmin_h($comment['author']); ?></td>
                        <td class="wi-ellipsis"><?php echo wiadmin_h(mb_substr(strip_tags((string) $comment['text']), 0, 40)); ?></td>
                        <td><?php echo wiadmin_badge($comment['status'] === 'approved' ? '已通过' : ($comment['status'] === 'waiting' ? '待审核' : '垃圾'), $comment['status'] === 'approved' ? 'green' : ($comment['status'] === 'waiting' ? 'orange' : 'gray')); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>

<div class="wi-grid-2">
    <section class="wi-card">
        <div class="wi-card-head">
            <h3>热门文章 Top10</h3>
            <a href="<?php echo wiadmin_h($options->adminUrl('manage-posts.php', true)); ?>">管理文章</a>
        </div>
        <?php if (empty($hotPosts)): ?>
            <p class="wi-empty">暂无文章阅读数据。</p>
        <?php else: ?>
            <table class="wi-table" style="min-width:0;">
                <thead><tr><th>#</th><th>标题</th><th>阅读量</th><th>点赞</th></tr></thead>
                <tbody>
                <?php foreach ($hotPosts as $idx => $post): ?>
                    <tr>
                        <td><?php echo $idx < 3 ? wiadmin_badge((string) ($idx + 1), 'orange') : ($idx + 1); ?></td>
                        <td>
                            <a href="<?php echo wiadmin_h($options->adminUrl('write-post.php?cid=' . (int) $post['cid'], true)); ?>">
                                <?php echo wiadmin_h($post['title'] !== '' ? $post['title'] : '（无标题）'); ?>
                            </a>
                        </td>
                        <td><strong><?php echo number_format((int) ($post['views'] ?? 0)); ?></strong></td>
                        <td><?php echo (int) ($post['likes'] ?? 0); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="wi-card">
        <div class="wi-card-head">
            <h3>站内热搜词 Top10</h3>
            <span class="wi-muted">实时搜索联想自动累计</span>
        </div>
        <?php if (empty($hotKeywords)): ?>
            <p class="wi-empty">暂无站内搜索记录，访客使用搜索联想后会自动统计。</p>
        <?php else: ?>
            <table class="wi-table" style="min-width:0;">
                <thead><tr><th>#</th><th>搜索词</th><th>次数</th><th>最近搜索</th></tr></thead>
                <tbody>
                <?php foreach ($hotKeywords as $idx => $kw): ?>
                    <tr>
                        <td><?php echo $idx < 3 ? wiadmin_badge((string) ($idx + 1), 'green') : ($idx + 1); ?></td>
                        <td><code><?php echo wiadmin_h($kw['keyword']); ?></code></td>
                        <td><strong><?php echo number_format((int) ($kw['count'] ?? 0)); ?></strong></td>
                        <td><?php echo wiadmin_h(wiadmin_dt($kw['last_searched'] ?? 0)); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>

<section class="wi-card">
    <div class="wi-card-head">
        <h3>最近操作日志</h3>
        <a href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/logs.php')); ?>">全部日志</a>
    </div>
    <?php if (empty($recentLogs)): ?>
        <p class="wi-empty">暂无操作日志。启用插件后的后台操作会记录在这里。</p>
    <?php else: ?>
        <table class="wi-table">
            <thead><tr><th>时间</th><th>用户</th><th>动作</th><th>对象</th><th>说明</th><th>IP</th></tr></thead>
            <tbody>
            <?php foreach ($recentLogs as $log): ?>
                <tr>
                    <td><?php echo wiadmin_h(wiadmin_dt($log['created'])); ?></td>
                    <td><?php echo wiadmin_h($log['username'] !== '' ? $log['username'] : '—'); ?></td>
                    <td><code><?php echo wiadmin_h($log['action']); ?></code></td>
                    <td><?php echo wiadmin_h($log['target']); ?></td>
                    <td><?php echo wiadmin_h($log['detail']); ?></td>
                    <td><?php echo wiadmin_h($log['ip']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<?php include __DIR__ . '/_bottom.php'; ?>

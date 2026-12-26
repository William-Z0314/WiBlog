<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

if (is_file(dirname(__DIR__) . '/Plugin.php')) {
    require_once dirname(__DIR__) . '/Plugin.php';
}
if (!class_exists('\\TypechoPlugin\\WiShop\\Db') && is_file(dirname(__DIR__) . '/Db.php')) {
    require_once dirname(__DIR__) . '/Db.php';
}

use TypechoPlugin\WiShop\Db;
use TypechoPlugin\WiShop\Services\DownloadService;
use TypechoPlugin\WiShop\Services\OrderService;

Db::bootstrap();
Db::ensureTables();

$search = trim((string) $request->get('s', ''));
$orderby = (string) $request->get('orderby', 'id');
$order = strtoupper((string) $request->get('order', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
$page = max(1, (int) $request->get('page', 1));

$data = DownloadService::listAdmin([
    's'       => $search,
    'orderby' => $orderby,
    'order'   => $order,
], $page, 20);

$items = is_array($data['items'] ?? null) ? $data['items'] : [];
$total = (int) ($data['total'] ?? 0);
$pages = (int) ($data['pages'] ?? 1);

$baseUrl = \Utils\Helper::url('WiShop/panels/downloads.php');
$deleteUrl = $security->getIndex('/action/wishop?do=admin-down-delete');

$filterParams = [
    's'       => $search !== '' ? $search : null,
    'orderby' => $orderby !== 'id' ? $orderby : null,
    'order'   => $order !== 'DESC' ? $order : null,
];

include __DIR__ . '/_top.php';
?>

<div class="ws-page-head">
    <div class="ws-page-head-text">
        <h2>资源下载日志</h2>
        <p>共 <?php echo $total; ?> 条安全代理下载记录。删除当日日志会自动刷新对应用户的今日免费下载配额缓存。</p>
    </div>
</div>

<form method="get" action="<?php echo wishop_h($baseUrl); ?>" class="ws-filter-bar">
    <input type="hidden" name="panel" value="WiShop/panels/downloads.php">
    <input type="search" name="s" value="<?php echo wishop_h($search); ?>" placeholder="搜索用户 UID / 用户名 / IP / 文章 CID / 资源名">
    <button type="submit" class="ws-btn ws-btn-primary ws-btn-s">搜索</button>
    <a class="ws-btn ws-btn-s" href="<?php echo wishop_h($baseUrl); ?>">重置</a>
</form>

<div data-ws-bulk-scope>
    <div class="ws-bulk-bar">
        <span>已选择 <strong data-ws-selected-count>0</strong> 条下载记录</span>
        <div class="ws-bulk-actions">
            <button type="button" class="ws-btn ws-btn-danger ws-btn-s"
                    data-ws-bulk-btn
                    data-ws-url="<?php echo wishop_h($deleteUrl); ?>"
                    data-ws-confirm="确认批量删除所选下载日志？若包含今日记录，对应用户的今日已用配额将同步回退。">批量删除</button>
        </div>
    </div>

    <div class="ws-table-wrap">
        <table class="ws-table">
            <thead>
                <tr>
                    <th style="width:32px;"><input type="checkbox" data-ws-check-all aria-label="全选"></th>
                    <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'id', 'ID', $orderby, $order); ?></th>
                    <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'uid', '下载用户', $orderby, $order); ?></th>
                    <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'cid', '关联文章', $orderby, $order); ?></th>
                    <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'create_time', '下载时间', $orderby, $order); ?></th>
                    <th>下载 IP</th>
                    <th>其他信息（资源名称）</th>
                    <th>操作</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($items)): ?>
                <tr><td colspan="8"><p class="ws-empty">暂无符合条件的下载日志记录。</p></td></tr>
            <?php else: ?>
                <?php foreach ($items as $row): ?>
                    <?php
                    $id = (int) ($row['id'] ?? 0);
                    $uid = (int) ($row['uid'] ?? 0);
                    $cid = (int) ($row['cid'] ?? 0);
                    $uDisplay = $uid > 0
                        ? (string) (($row['screen_name'] ?? '') ?: ($row['user_name'] ?? ('UID ' . $uid)))
                        : '游客';
                    $pTitle = trim((string) ($row['post_title'] ?? ''));
                    $pUrl = $cid > 0 ? OrderService::getPostPermalink($cid) : '';
                    ?>
                    <tr>
                        <td><input type="checkbox" class="ws-row-check" value="<?php echo $id; ?>"></td>
                        <td class="ws-mono">#<?php echo $id; ?></td>
                        <td>
                            <div class="ws-user-cell">
                                <img src="<?php echo wishop_h(wishop_avatar_svg($uDisplay, $uid)); ?>" alt="">
                                <div class="ws-user-cell-info">
                                    <b><?php echo wishop_h($uDisplay); ?></b>
                                    <small><?php echo $uid > 0 ? ('UID #' . $uid) : '免登录下载'; ?></small>
                                </div>
                            </div>
                        </td>
                        <td>
                            <?php if ($pTitle !== '' && $pUrl !== ''): ?>
                                <a class="ws-ellipsis" style="max-width:260px;" href="<?php echo wishop_h($pUrl); ?>" target="_blank" rel="noopener" title="<?php echo wishop_h($pTitle); ?>">
                                    <?php echo wishop_h($pTitle); ?>
                                </a>
                                <small class="ws-mono" style="color:var(--ws-muted);">(#<?php echo $cid; ?>)</small>
                            <?php else: ?>
                                <span class="ws-mono">CID #<?php echo $cid; ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="ws-nowrap"><?php echo wishop_h(wishop_dt_full($row['create_time'] ?? 0)); ?></td>
                        <td class="ws-mono ws-nowrap"><code><?php echo wishop_h($row['ip'] ?: '—'); ?></code></td>
                        <td><span class="ws-ellipsis" title="<?php echo wishop_h($row['note'] ?? ''); ?>"><?php echo wishop_h($row['note'] ?: '—'); ?></span></td>
                        <td class="ws-nowrap">
                            <button type="button" class="ws-btn ws-btn-danger ws-btn-xs"
                                    data-ws-ajax-btn
                                    data-ws-url="<?php echo wishop_h($deleteUrl); ?>"
                                    data-ws-payload="<?php echo wishop_h(json_encode(['ids' => [$id]])); ?>"
                                    data-ws-confirm="<?php echo wishop_h('确认删除下载日志 #' . $id . '？'); ?>">删除</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php wishop_render_pager($baseUrl, $filterParams, $page, $pages, $total); ?>
</div>

<?php include __DIR__ . '/_bottom.php'; ?>

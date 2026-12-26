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
use TypechoPlugin\WiShop\Services\AffiliateService;

Db::bootstrap();
Db::ensureTables();

$search = trim((string) $request->get('s', ''));
$status = (string) $request->get('status', 'all');
$note = (string) $request->get('note', 'all');
$orderby = (string) $request->get('orderby', 'id');
$order = strtoupper((string) $request->get('order', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
$page = max(1, (int) $request->get('page', 1));

$data = AffiliateService::listAdmin([
    's'       => $search,
    'status'  => $status,
    'note'    => $note === 'all' ? '' : $note,
    'orderby' => $orderby,
    'order'   => $order,
], $page, 20);

$items = is_array($data['items'] ?? null) ? $data['items'] : [];
$total = (int) ($data['total'] ?? 0);
$pages = (int) ($data['pages'] ?? 1);

$baseUrl = \Utils\Helper::url('WiShop/panels/aff.php');
$ordersUrl = \Utils\Helper::url('WiShop/panels/orders.php');
$statusUrl = $security->getIndex('/action/wishop?do=admin-aff-status');
$deleteUrl = $security->getIndex('/action/wishop?do=admin-aff-delete');

$filterParams = [
    's'       => $search !== '' ? $search : null,
    'status'  => $status !== 'all' ? $status : null,
    'note'    => $note !== 'all' ? $note : null,
    'orderby' => $orderby !== 'id' ? $orderby : null,
    'order'   => $order !== 'DESC' ? $order : null,
];

include __DIR__ . '/_top.php';
?>

<div class="ws-page-head">
    <div class="ws-page-head-text">
        <h2>推广与作者分佣中心</h2>
        <p>管理会员推广返佣（<code>invite</code>）与投稿作者分成（<code>author</code>）。批量审核支持标记已打款、退回未提现或置为提现中；仅未提现记录允许删除。</p>
    </div>
</div>

<form method="get" action="<?php echo wishop_h($baseUrl); ?>" class="ws-filter-bar">
    <input type="hidden" name="panel" value="WiShop/panels/aff.php">
    <input type="search" name="s" value="<?php echo wishop_h($search); ?>" placeholder="搜索推荐人 UID / 用户名 / 关联订单号">
    <select name="status">
        <option value="all"<?php echo $status === 'all' ? ' selected' : ''; ?>>全部提现状态</option>
        <option value="0"<?php echo $status === '0' ? ' selected' : ''; ?>>未提现</option>
        <option value="1"<?php echo $status === '1' ? ' selected' : ''; ?>>提现中（待打款）</option>
        <option value="2"<?php echo $status === '2' ? ' selected' : ''; ?>>已提现（已打款）</option>
    </select>
    <select name="note">
        <option value="all"<?php echo $note === 'all' ? ' selected' : ''; ?>>全部分佣类型</option>
        <option value="invite"<?php echo $note === 'invite' ? ' selected' : ''; ?>>会员推广 (invite)</option>
        <option value="author"<?php echo $note === 'author' ? ' selected' : ''; ?>>投稿作者 (author)</option>
    </select>
    <button type="submit" class="ws-btn ws-btn-primary ws-btn-s">筛选</button>
    <a class="ws-btn ws-btn-s" href="<?php echo wishop_h($baseUrl); ?>">重置</a>
</form>

<div data-ws-bulk-scope>
    <div class="ws-bulk-bar">
        <span>已选择 <strong data-ws-selected-count>0</strong> 条佣金记录</span>
        <div class="ws-bulk-actions">
            <button type="button" class="ws-btn ws-btn-success ws-btn-s"
                    data-ws-bulk-btn
                    data-ws-url="<?php echo wishop_h($statusUrl); ?>"
                    data-ws-payload='{"status":2}'
                    data-ws-confirm="确认将所选记录标记为【已提现/已打款】并写入结算时间？">批量标记已打款</button>
            <button type="button" class="ws-btn ws-btn-warn ws-btn-s"
                    data-ws-bulk-btn
                    data-ws-url="<?php echo wishop_h($statusUrl); ?>"
                    data-ws-payload='{"status":0}'
                    data-ws-confirm="确认将所选记录【驳回并退回未提现】状态（清空申请与结算时间）？">批量驳回未提现</button>
            <button type="button" class="ws-btn ws-btn-s"
                    data-ws-bulk-btn
                    data-ws-url="<?php echo wishop_h($statusUrl); ?>"
                    data-ws-payload='{"status":1}'
                    data-ws-confirm="确认将所选记录标记为【提现中】？">标记提现中</button>
            <button type="button" class="ws-btn ws-btn-danger ws-btn-s"
                    data-ws-bulk-btn
                    data-ws-url="<?php echo wishop_h($deleteUrl); ?>"
                    data-ws-confirm="仅会删除处于【未提现 (status=0)】状态的记录，提现中与已提现记录将自动保护跳过。确认继续？">删除未提现记录</button>
        </div>
    </div>

    <div class="ws-table-wrap">
        <table class="ws-table" style="min-width:1300px;">
            <thead>
                <tr>
                    <th style="width:32px;"><input type="checkbox" data-ws-check-all aria-label="全选"></th>
                    <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'id', 'ID', $orderby, $order); ?></th>
                    <th>推荐人 / 作者</th>
                    <th>购买人</th>
                    <th>订单类型</th>
                    <th>推广类型</th>
                    <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'pay_price', '订单支付额', $orderby, $order); ?></th>
                    <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'aff_rate', '佣金比例', $orderby, $order); ?></th>
                    <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'aff_money', '佣金收益', $orderby, $order); ?></th>
                    <th>关联订单号</th>
                    <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'create_time', '创建时间', $orderby, $order); ?></th>
                    <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'apply_time', '申请提现时间', $orderby, $order); ?></th>
                    <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'comple_time', '结算时间', $orderby, $order); ?></th>
                    <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'status', '状态 / 操作', $orderby, $order); ?></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($items)): ?>
                <tr><td colspan="14"><p class="ws-empty">暂无符合条件的推广分佣记录。</p></td></tr>
            <?php else: ?>
                <?php foreach ($items as $row): ?>
                    <?php
                    $id = (int) ($row['id'] ?? 0);
                    $affUid = (int) ($row['aff_uid'] ?? 0);
                    $buyerUid = (int) ($row['pay_user'] ?? 0);
                    $affName = (string) (($row['aff_screen_name'] ?? '') ?: ($row['aff_user_name'] ?? ('UID ' . $affUid)));
                    $buyerName = $buyerUid > 0
                        ? (string) (($row['buyer_screen_name'] ?? '') ?: ($row['buyer_user_name'] ?? ('UID ' . $buyerUid)))
                        : '游客';
                    $tradeNo = (string) ($row['order_trade_no'] ?? '');
                    $st = (int) ($row['status'] ?? 0);
                    $noteVal = (string) ($row['note'] ?? 'invite');
                    ?>
                    <tr>
                        <td><input type="checkbox" class="ws-row-check" value="<?php echo $id; ?>"></td>
                        <td class="ws-mono">#<?php echo $id; ?></td>
                        <td class="ws-nowrap">
                            <strong><?php echo wishop_h($affName); ?></strong>
                            <small style="color:var(--ws-muted);">(#<?php echo $affUid; ?>)</small>
                        </td>
                        <td class="ws-nowrap">
                            <?php echo wishop_h($buyerName); ?>
                            <?php if ($buyerUid > 0): ?><small style="color:var(--ws-muted);">(#<?php echo $buyerUid; ?>)</small><?php endif; ?>
                        </td>
                        <td><span class="ws-badge"><?php echo wishop_h(wishop_order_type_label((int) ($row['order_type'] ?? 1))); ?></span></td>
                        <td>
                            <?php if ($noteVal === 'author'): ?>
                                <span class="ws-badge ws-badge-purple">作者分成</span>
                            <?php else: ?>
                                <span class="ws-badge ws-badge-blue">邀请返佣</span>
                            <?php endif; ?>
                        </td>
                        <td class="ws-mono">¥<?php echo number_format((float) ($row['pay_price'] ?? 0), 2); ?></td>
                        <td class="ws-mono"><?php echo round((float) ($row['aff_rate'] ?? 0) * 100, 2); ?>%</td>
                        <td class="ws-mono"><strong style="color:var(--ws-success);">¥<?php echo number_format((float) ($row['aff_money'] ?? 0), 2); ?></strong></td>
                        <td class="ws-mono ws-nowrap">
                            <a href="<?php echo wishop_h(wishop_build_url($ordersUrl, ['s' => $tradeNo])); ?>" title="查看订单详情">
                                <code><?php echo wishop_h($tradeNo); ?></code>
                            </a>
                        </td>
                        <td class="ws-nowrap"><?php echo wishop_h(wishop_dt($row['create_time'] ?? 0)); ?></td>
                        <td class="ws-nowrap"><?php echo wishop_h(wishop_dt($row['apply_time'] ?? 0)); ?></td>
                        <td class="ws-nowrap"><?php echo wishop_h(wishop_dt($row['comple_time'] ?? 0)); ?></td>
                        <td class="ws-nowrap">
                            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                                <?php echo wishop_aff_status_badge($st); ?>
                                <?php if ($st === 0): ?>
                                    <button type="button" class="ws-btn ws-btn-danger ws-btn-xs"
                                            data-ws-ajax-btn
                                            data-ws-url="<?php echo wishop_h($deleteUrl); ?>"
                                            data-ws-payload="<?php echo wishop_h(json_encode(['ids' => [$id]])); ?>"
                                            data-ws-confirm="<?php echo wishop_h('确认删除未提现佣金记录 #' . $id . '？'); ?>">删</button>
                                <?php endif; ?>
                            </div>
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

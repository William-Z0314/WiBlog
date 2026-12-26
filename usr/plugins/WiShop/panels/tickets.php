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
use TypechoPlugin\WiShop\Services\TicketService;

Db::bootstrap();
Db::ensureTables();

$db = Db::db();
$viewId = max(0, (int) $request->get('id', 0));
$baseUrl = \Utils\Helper::url('WiShop/panels/tickets.php');
$replyUrl = $security->getIndex('/action/wishop?do=admin-ticket-reply');
$deleteUrl = $security->getIndex('/action/wishop?do=admin-ticket-delete');

$ticket = null;
$creatorInfo = null;
$assigneeInfo = null;

if ($viewId > 0) {
    $ticket = TicketService::get($viewId);
    if (is_array($ticket)) {
        $cUid = (int) ($ticket['creator_id'] ?? 0);
        if ($cUid > 0) {
            $creatorInfo = $db->fetchRow($db->select('uid', 'name', 'screenName', 'mail')->from('table.users')->where('uid = ?', $cUid));
        }
        $aUid = (int) ($ticket['assignee_id'] ?? 0);
        if ($aUid > 0) {
            $assigneeInfo = $db->fetchRow($db->select('uid', 'name', 'screenName')->from('table.users')->where('uid = ?', $aUid));
        }
    }
}

// 列表模式查询
$items = [];
$total = 0;
$pages = 1;
$search = trim((string) $request->get('s', ''));
$status = (string) $request->get('status', 'all');
$type = (string) $request->get('type', 'all');
$orderby = (string) $request->get('orderby', 'id');
$order = strtoupper((string) $request->get('order', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
$page = max(1, (int) $request->get('page', 1));

if ($ticket === null) {
    $data = TicketService::listAdmin([
        's'       => $search,
        'status'  => $status,
        'type'    => $type,
        'orderby' => $orderby,
        'order'   => $order,
    ], $page, 20);
    $items = is_array($data['items'] ?? null) ? $data['items'] : [];
    $total = (int) ($data['total'] ?? 0);
    $pages = (int) ($data['pages'] ?? 1);
}

$filterParams = [
    's'       => $search !== '' ? $search : null,
    'status'  => $status !== 'all' ? $status : null,
    'type'    => $type !== 'all' ? $type : null,
    'orderby' => $orderby !== 'id' ? $orderby : null,
    'order'   => $order !== 'DESC' ? $order : null,
];

include __DIR__ . '/_top.php';
?>

<?php if ($ticket !== null): ?>
    <?php
    $tid = (int) $ticket['id'];
    $tStatus = (int) ($ticket['status'] ?? 0);
    $cName = is_array($creatorInfo)
        ? (string) (($creatorInfo['screenName'] ?? '') ?: ($creatorInfo['name'] ?? ('UID ' . $ticket['creator_id'])))
        : ('UID ' . (int) ($ticket['creator_id'] ?? 0));
    $aName = is_array($assigneeInfo)
        ? (string) (($assigneeInfo['screenName'] ?? '') ?: ($assigneeInfo['name'] ?? ''))
        : '';
    ?>
    <div class="ws-page-head">
        <div class="ws-page-head-text">
            <h2>工单详情 #<?php echo $tid; ?> · <?php echo wishop_h($ticket['title'] ?? ''); ?></h2>
            <p>创建人：<?php echo wishop_h($cName); ?> (UID #<?php echo (int) ($ticket['creator_id'] ?? 0); ?>) · 分类：<?php echo wishop_h(wishop_ticket_type_label((int) ($ticket['type'] ?? 4))); ?></p>
        </div>
        <div class="ws-head-actions">
            <a class="ws-btn ws-btn-s" href="<?php echo wishop_h($baseUrl); ?>">← 返回工单列表</a>
            <button type="button" class="ws-btn ws-btn-danger ws-btn-s"
                    data-ws-ajax-btn
                    data-ws-url="<?php echo wishop_h($deleteUrl); ?>"
                    data-ws-payload="<?php echo wishop_h(json_encode(['ids' => [$tid]])); ?>"
                    data-ws-confirm="<?php echo wishop_h('确认彻底删除工单 #' . $tid . ' 及其关联附件图片？此操作不可撤销。'); ?>">删除工单</button>
        </div>
    </div>

    <form method="post" action="<?php echo wishop_h($replyUrl); ?>" data-ws-ajax-form data-ws-reload="1">
        <input type="hidden" name="id" value="<?php echo $tid; ?>">
        <div class="ws-ticket-grid">
            <!-- 左：工单正文 + 附件预览 + 回复编辑 -->
            <div>
                <section class="ws-card">
                    <div class="ws-card-head">
                        <h3>用户问题描述</h3>
                        <?php echo wishop_ticket_status_badge($tStatus); ?>
                    </div>
                    <div class="ws-ticket-body"><?php echo wishop_h($ticket['content'] ?? ''); ?></div>

                    <?php if (!empty($ticket['file'])): ?>
                        <div class="ws-ticket-attach">
                            <span class="ws-sublabel">用户上传附件预览：</span>
                            <a href="<?php echo wishop_h($ticket['file']); ?>" target="_blank" rel="noopener">
                                <img src="<?php echo wishop_h($ticket['file']); ?>" alt="工单附件">
                            </a>
                            <a href="<?php echo wishop_h($ticket['file']); ?>" target="_blank" rel="noopener" style="font-size:12px;">在新窗口查看原图 ↗</a>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="ws-card">
                    <div class="ws-card-head">
                        <h3>管理员回复处理</h3>
                        <span class="ws-card-head-sub">若原状态为待回复/处理中且填写了回复内容，提交后自动流转为「已回复」</span>
                    </div>
                    <div class="ws-ctrl">
                        <textarea name="reply_content" rows="7" placeholder="请输入详细的处理结果或答复内容..."><?php echo wishop_h($ticket['reply_content'] ?? ''); ?></textarea>
                    </div>
                    <div class="ws-form-foot">
                        <button type="submit" class="ws-btn ws-btn-primary">提交回复并更新状态</button>
                    </div>
                </section>
            </div>

            <!-- 右：时间轴与状态流转 -->
            <aside>
                <section class="ws-card">
                    <div class="ws-card-head">
                        <h3>工单流转状态</h3>
                    </div>
                    <div class="ws-radios" style="flex-direction:column;gap:8px;">
                        <label><input type="radio" name="status" value="0"<?php echo $tStatus === 0 ? ' checked' : ''; ?>> 待回复 (0)</label>
                        <label><input type="radio" name="status" value="1"<?php echo $tStatus === 1 ? ' checked' : ''; ?>> 处理中 (1)</label>
                        <label><input type="radio" name="status" value="2"<?php echo $tStatus === 2 ? ' checked' : ''; ?>> 已回复 (2 · 用户阅读后自动结单)</label>
                        <label><input type="radio" name="status" value="3"<?php echo $tStatus === 3 ? ' checked' : ''; ?>> 已关闭 (3)</label>
                    </div>
                </section>

                <section class="ws-card">
                    <div class="ws-card-head">
                        <h3>工单元信息</h3>
                    </div>
                    <div style="display:flex;flex-direction:column;gap:8px;font-size:12.5px;">
                        <div><span style="color:var(--ws-muted);">工单 ID：</span><strong class="ws-mono">#<?php echo $tid; ?></strong></div>
                        <div><span style="color:var(--ws-muted);">工单类型：</span><?php echo wishop_h(wishop_ticket_type_label((int) ($ticket['type'] ?? 4))); ?></div>
                        <div><span style="color:var(--ws-muted);">创建用户：</span><?php echo wishop_h($cName); ?> (#<?php echo (int) ($ticket['creator_id'] ?? 0); ?>)</div>
                        <?php if (is_array($creatorInfo) && !empty($creatorInfo['mail'])): ?>
                            <div><span style="color:var(--ws-muted);">用户邮箱：</span><span class="ws-mono"><?php echo wishop_h($creatorInfo['mail']); ?></span></div>
                        <?php endif; ?>
                        <div><span style="color:var(--ws-muted);">处理人员：</span><?php echo $aName !== '' ? wishop_h($aName) : '暂未分配'; ?></div>
                        <div><span style="color:var(--ws-muted);">创建时间：</span><?php echo wishop_h(wishop_dt_full($ticket['create_time'] ?? 0)); ?></div>
                        <div><span style="color:var(--ws-muted);">更新时间：</span><?php echo wishop_h(wishop_dt_full($ticket['updated_time'] ?? 0)); ?></div>
                        <div><span style="color:var(--ws-muted);">回复时间：</span><?php echo wishop_h(wishop_dt_full($ticket['reply_time'] ?? 0)); ?></div>
                    </div>
                </section>
            </aside>
        </div>
    </form>

<?php else: ?>
    <div class="ws-page-head">
        <div class="ws-page-head-text">
            <h2>售后工单管理</h2>
            <p>共 <?php echo $total; ?> 条工单记录。删除工单将同步清理服务器上的物理上传附件，防止孤儿文件残留。</p>
        </div>
    </div>

    <form method="get" action="<?php echo wishop_h($baseUrl); ?>" class="ws-filter-bar">
        <input type="hidden" name="panel" value="WiShop/panels/tickets.php">
        <input type="search" name="s" value="<?php echo wishop_h($search); ?>" placeholder="搜索创建人 UID / 用户名 / 工单标题">
        <select name="status">
            <option value="all"<?php echo $status === 'all' ? ' selected' : ''; ?>>全部状态</option>
            <option value="0"<?php echo $status === '0' ? ' selected' : ''; ?>>待回复</option>
            <option value="1"<?php echo $status === '1' ? ' selected' : ''; ?>>处理中</option>
            <option value="2"<?php echo $status === '2' ? ' selected' : ''; ?>>已回复</option>
            <option value="3"<?php echo $status === '3' ? ' selected' : ''; ?>>已关闭</option>
        </select>
        <select name="type">
            <option value="all"<?php echo $type === 'all' ? ' selected' : ''; ?>>全部分类</option>
            <option value="1"<?php echo $type === '1' ? ' selected' : ''; ?>>资源问题</option>
            <option value="2"<?php echo $type === '2' ? ' selected' : ''; ?>>会员问题</option>
            <option value="3"<?php echo $type === '3' ? ' selected' : ''; ?>>网站 BUG</option>
            <option value="4"<?php echo $type === '4' ? ' selected' : ''; ?>>其他问题</option>
        </select>
        <button type="submit" class="ws-btn ws-btn-primary ws-btn-s">筛选</button>
        <a class="ws-btn ws-btn-s" href="<?php echo wishop_h($baseUrl); ?>">重置</a>
    </form>

    <div data-ws-bulk-scope>
        <div class="ws-bulk-bar">
            <span>已选择 <strong data-ws-selected-count>0</strong> 条工单</span>
            <div class="ws-bulk-actions">
                <button type="button" class="ws-btn ws-btn-danger ws-btn-s"
                        data-ws-bulk-btn
                        data-ws-url="<?php echo wishop_h($deleteUrl); ?>"
                        data-ws-confirm="确认批量删除所选工单及其关联物理附件？">批量删除工单</button>
            </div>
        </div>

        <div class="ws-table-wrap">
            <table class="ws-table">
                <thead>
                    <tr>
                        <th style="width:32px;"><input type="checkbox" data-ws-check-all aria-label="全选"></th>
                        <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'id', 'ID', $orderby, $order); ?></th>
                        <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'creator_id', '创建人', $orderby, $order); ?></th>
                        <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'type', '工单类型', $orderby, $order); ?></th>
                        <th>问题标题</th>
                        <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'create_time', '创建时间', $orderby, $order); ?></th>
                        <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'updated_time', '更新时间', $orderby, $order); ?></th>
                        <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'reply_time', '回复时间', $orderby, $order); ?></th>
                        <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'status', '状态', $orderby, $order); ?></th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($items)): ?>
                    <tr><td colspan="10"><p class="ws-empty">暂无符合条件的售后工单。</p></td></tr>
                <?php else: ?>
                    <?php foreach ($items as $row): ?>
                        <?php
                        $id = (int) ($row['id'] ?? 0);
                        $cidUid = (int) ($row['creator_id'] ?? 0);
                        $uName = (string) (($row['creator_screen'] ?? '') ?: ($row['creator_name'] ?? ('UID ' . $cidUid)));
                        $detailUrl = wishop_build_url($baseUrl, ['id' => $id]);
                        ?>
                        <tr>
                            <td><input type="checkbox" class="ws-row-check" value="<?php echo $id; ?>"></td>
                            <td class="ws-mono">#<?php echo $id; ?></td>
                            <td class="ws-nowrap">
                                <strong><?php echo wishop_h($uName); ?></strong>
                                <small style="color:var(--ws-muted);">(#<?php echo $cidUid; ?>)</small>
                            </td>
                            <td><span class="ws-badge"><?php echo wishop_h(wishop_ticket_type_label((int) ($row['type'] ?? 4))); ?></span></td>
                            <td>
                                <a href="<?php echo wishop_h($detailUrl); ?>" class="ws-ellipsis" style="max-width:260px;font-weight:600;" title="<?php echo wishop_h($row['title'] ?? ''); ?>">
                                    <?php echo wishop_h($row['title'] ?? ''); ?>
                                </a>
                                <?php if (!empty($row['file'])): ?>
                                    <span class="ws-badge ws-badge-blue" style="margin-left:4px;">含图</span>
                                <?php endif; ?>
                            </td>
                            <td class="ws-nowrap"><?php echo wishop_h(wishop_dt($row['create_time'] ?? 0)); ?></td>
                            <td class="ws-nowrap"><?php echo wishop_h(wishop_dt($row['updated_time'] ?? 0)); ?></td>
                            <td class="ws-nowrap"><?php echo wishop_h(wishop_dt($row['reply_time'] ?? 0)); ?></td>
                            <td class="ws-nowrap"><?php echo wishop_ticket_status_badge((int) ($row['status'] ?? 0)); ?></td>
                            <td class="ws-nowrap">
                                <a class="ws-btn ws-btn-primary ws-btn-xs" href="<?php echo wishop_h($detailUrl); ?>">查看 / 回复</a>
                                <button type="button" class="ws-btn ws-btn-danger ws-btn-xs"
                                        data-ws-ajax-btn
                                        data-ws-url="<?php echo wishop_h($deleteUrl); ?>"
                                        data-ws-payload="<?php echo wishop_h(json_encode(['ids' => [$id]])); ?>"
                                        data-ws-confirm="<?php echo wishop_h('确认删除工单 #' . $id . ' 及附件？'); ?>">删</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php wishop_render_pager($baseUrl, $filterParams, $page, $pages, $total); ?>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/_bottom.php'; ?>

<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

use TypechoPlugin\WiAdmin\Db;
use TypechoPlugin\WiAdmin\Services\LinkService;

require_once __DIR__ . '/../services/LinkService.php';

$action = (string) $request->get('action', '');
$statusFilter = (string) $request->get('status', '');
$groupFilter = trim((string) $request->get('group', ''));
$keyword = trim((string) $request->get('q', ''));

$stats = LinkService::stats();
$links = LinkService::listLinks($statusFilter !== '' ? $statusFilter : null, $groupFilter, $keyword);

$editing = null;
if ($action === 'edit') {
    $editing = Db::link((int) $request->get('id', 0));
}
$showForm = $action === 'new' || $editing !== null;

$defaults = [
    'id'          => 0,
    'name'        => '',
    'url'         => '',
    'avatar'      => '',
    'description' => '',
    'group_name'  => '默认',
    'sort'        => 0,
    'status'      => 'approved',
];
$item = $editing !== null ? array_merge($defaults, $editing) : $defaults;
$panelBase = \Utils\Helper::url('WiAdmin/panels/links.php');
$presetGroups = array_values(array_unique(array_merge(['默认', '推荐', '技术博客', '云商伙伴'], $stats['groups'])));

include __DIR__ . '/_top.php';
?>

<section class="wi-stats" style="grid-template-columns:repeat(4,minmax(0,1fr));">
    <a class="wi-stat" href="<?php echo wiadmin_h($panelBase); ?>">
        <span class="wi-stat-label">全部友链</span>
        <strong><?php echo (int) $stats['all']; ?></strong>
        <small>点击查看全部</small>
    </a>
    <a class="wi-stat" href="<?php echo wiadmin_h($panelBase . '&status=approved'); ?>">
        <span class="wi-stat-label">已通过</span>
        <strong><?php echo (int) $stats['approved']; ?></strong>
        <small>前台正常展示</small>
    </a>
    <a class="wi-stat" href="<?php echo wiadmin_h($panelBase . '&status=pending'); ?>">
        <span class="wi-stat-label">待审核</span>
        <strong><?php echo (int) $stats['pending']; ?></strong>
        <small>自助申请队列</small>
    </a>
    <a class="wi-stat" href="<?php echo wiadmin_h($panelBase . '&status=approved'); ?>">
        <span class="wi-stat-label">巡检异常</span>
        <strong style="<?php echo (int) $stats['dead'] > 0 ? 'color:var(--wi-red);' : ''; ?>"><?php echo (int) $stats['dead']; ?></strong>
        <small>HTTP 4xx/5xx 或超时</small>
    </a>
</section>

<div class="wi-toolbar">
    <a class="wi-btn wi-btn-primary" href="<?php echo wiadmin_h($panelBase . '&action=new'); ?>">新增友链</a>
    <a class="wi-btn" data-confirm="将对已通过友链执行 HTTP 连通性巡检（最多 50 条，每条 5 秒超时），确认开始？" href="<?php $security->index('/action/wiadmin?do=link-check&status=approved'); ?>">一键死链巡检（已通过）</a>
    <a class="wi-btn" data-confirm="将对全部友链执行 HTTP 连通性巡检（最多 50 条），确认开始？" href="<?php $security->index('/action/wiadmin?do=link-check&status=all'); ?>">巡检全部</a>
    <span class="wi-toolbar-tip">自助申请接口：<code>/action/wiadmin?do=link-apply</code>；独立页使用「友情链接」模板或 <code>links</code> 页面可自动展示卡片墙与申请表。</span>
</div>

<?php if ($showForm): ?>
<section class="wi-card wi-form-card">
    <div class="wi-card-head">
        <h3><?php echo (int) $item['id'] > 0 ? '编辑友链' : '新增友链'; ?></h3>
        <a href="<?php echo wiadmin_h($panelBase); ?>">返回列表</a>
    </div>
    <form method="post" action="<?php $security->index('/action/wiadmin?do=link-save'); ?>" class="wi-form">
        <input type="hidden" name="id" value="<?php echo (int) $item['id']; ?>">
        <div class="wi-form-grid">
            <div class="wi-form-row">
                <label for="wi-link-name">站点名称 <em>*</em></label>
                <input type="text" id="wi-link-name" name="name" class="text" maxlength="80" required value="<?php echo wiadmin_h($item['name']); ?>" placeholder="例如：WiBlog">
            </div>
            <div class="wi-form-row">
                <label for="wi-link-url">站点地址 <em>*</em></label>
                <input type="text" id="wi-link-url" name="url" class="text" maxlength="255" required value="<?php echo wiadmin_h($item['url']); ?>" placeholder="https://example.com">
            </div>
            <div class="wi-form-row">
                <label for="wi-link-group">分组名称</label>
                <input type="text" id="wi-link-group" name="group_name" class="text" maxlength="40" list="wi-link-group-list" value="<?php echo wiadmin_h($item['group_name']); ?>" placeholder="推荐 / 技术博客 / 云商伙伴">
                <datalist id="wi-link-group-list">
                    <?php foreach ($presetGroups as $g): ?>
                        <option value="<?php echo wiadmin_h($g); ?>"></option>
                    <?php endforeach; ?>
                </datalist>
            </div>
        </div>
        <div class="wi-form-grid">
            <div class="wi-form-row">
                <label for="wi-link-avatar">站点图标 / 头像 URL</label>
                <input type="text" id="wi-link-avatar" name="avatar" class="text" maxlength="255" value="<?php echo wiadmin_h($item['avatar']); ?>" placeholder="https://example.com/favicon.png（留空使用首字兜底）">
            </div>
            <div class="wi-form-row">
                <label for="wi-link-sort">排序（越小越靠前）</label>
                <input type="number" id="wi-link-sort" name="sort" class="text" value="<?php echo (int) $item['sort']; ?>">
            </div>
            <div class="wi-form-row">
                <label for="wi-link-status">审核状态</label>
                <select id="wi-link-status" name="status" class="text">
                    <option value="approved"<?php echo $item['status'] === 'approved' ? ' selected' : ''; ?>>已通过（前台展示）</option>
                    <option value="pending"<?php echo $item['status'] === 'pending' ? ' selected' : ''; ?>>待审核</option>
                    <option value="rejected"<?php echo $item['status'] === 'rejected' ? ' selected' : ''; ?>>已拒绝</option>
                </select>
            </div>
        </div>
        <div class="wi-form-row">
            <label for="wi-link-desc">站点简介</label>
            <input type="text" id="wi-link-desc" name="description" class="text" maxlength="255" value="<?php echo wiadmin_h($item['description']); ?>" placeholder="一句话介绍站点主题与定位">
        </div>
        <div class="wi-form-actions">
            <button type="submit" class="btn primary"><?php echo (int) $item['id'] > 0 ? '保存修改' : '添加友链'; ?></button>
            <a class="btn" href="<?php echo wiadmin_h($panelBase); ?>">取消</a>
        </div>
    </form>
</section>
<?php endif; ?>

<form method="get" action="<?php echo wiadmin_h($options->adminUrl('extending.php')); ?>" class="wi-filter-form">
    <input type="hidden" name="panel" value="WiAdmin/panels/links.php">
    <select name="status" class="text">
        <option value="">全部状态</option>
        <option value="approved"<?php echo $statusFilter === 'approved' ? ' selected' : ''; ?>>已通过</option>
        <option value="pending"<?php echo $statusFilter === 'pending' ? ' selected' : ''; ?>>待审核</option>
        <option value="rejected"<?php echo $statusFilter === 'rejected' ? ' selected' : ''; ?>>已拒绝</option>
    </select>
    <select name="group" class="text">
        <option value="">全部分组</option>
        <?php foreach ($stats['groups'] as $g): ?>
            <option value="<?php echo wiadmin_h($g); ?>"<?php echo $groupFilter === $g ? ' selected' : ''; ?>><?php echo wiadmin_h($g); ?></option>
        <?php endforeach; ?>
    </select>
    <input type="text" name="q" class="text" value="<?php echo wiadmin_h($keyword); ?>" placeholder="搜索站名、域名或简介…">
    <button type="submit" class="wi-btn">筛选</button>
    <?php if ($statusFilter !== '' || $groupFilter !== '' || $keyword !== ''): ?>
        <a class="wi-btn" href="<?php echo wiadmin_h($panelBase); ?>">重置</a>
    <?php endif; ?>
</form>

<section class="wi-card">
    <div class="wi-card-head">
        <h3>友链列表（<?php echo count($links); ?>）</h3>
    </div>
    <?php if (empty($links)): ?>
        <p class="wi-empty">当前筛选条件下暂无友链记录，点击上方「新增友链」添加，或等待访客在前台自助申请。</p>
    <?php else: ?>
        <table class="wi-table">
            <thead>
            <tr>
                <th>站点</th>
                <th>分组</th>
                <th>简介</th>
                <th>状态</th>
                <th>死链巡检</th>
                <th>排序</th>
                <th>操作</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($links as $row): ?>
                <?php
                $st = (string) ($row['status'] ?? 'approved');
                $stBadge = $st === 'approved'
                    ? wiadmin_badge('已通过', 'green')
                    : ($st === 'pending' ? wiadmin_badge('待审核', 'orange') : wiadmin_badge('已拒绝', 'red'));
                $http = (int) ($row['http_status'] ?? 0);
                $lastChecked = (int) ($row['last_checked'] ?? 0);
                if ($http === 0) {
                    $httpBadge = wiadmin_badge('未检测', 'gray');
                } elseif ($http >= 200 && $http < 400) {
                    $httpBadge = wiadmin_badge('HTTP ' . $http, 'green');
                } elseif ($http === -1) {
                    $httpBadge = wiadmin_badge('超时 / 不可达', 'red');
                } else {
                    $httpBadge = wiadmin_badge('异常 HTTP ' . $http, 'red');
                }
                ?>
                <tr>
                    <td>
                        <div style="display:flex;align-items:center;gap:8px;min-width:180px;">
                            <?php if (trim((string) $row['avatar']) !== ''): ?>
                                <img src="<?php echo wiadmin_h($row['avatar']); ?>" alt="" style="width:28px;height:28px;border-radius:6px;object-fit:cover;border:1px solid var(--wi-border);flex:none;" loading="lazy">
                            <?php else: ?>
                                <span style="display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:6px;background:var(--wi-primary-soft);color:var(--wi-primary);font-size:12px;font-weight:700;flex:none;"><?php echo wiadmin_h(mb_substr((string) $row['name'], 0, 1)); ?></span>
                            <?php endif; ?>
                            <div style="min-width:0;">
                                <strong><?php echo wiadmin_h($row['name']); ?></strong>
                                <div class="wi-ellipsis"><a class="wi-muted" href="<?php echo wiadmin_h($row['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo wiadmin_h($row['url']); ?></a></div>
                            </div>
                        </div>
                    </td>
                    <td><?php echo wiadmin_badge((string) ($row['group_name'] ?: '默认'), 'default'); ?></td>
                    <td class="wi-ellipsis" title="<?php echo wiadmin_h($row['description']); ?>"><?php echo wiadmin_h($row['description'] !== '' ? $row['description'] : '—'); ?></td>
                    <td><?php echo $stBadge; ?></td>
                    <td>
                        <?php echo $httpBadge; ?>
                        <?php if ($lastChecked > 0): ?>
                            <div class="wi-muted" style="margin-top:2px;font-size:11px;"><?php echo wiadmin_h(wiadmin_dt($lastChecked)); ?></div>
                        <?php endif; ?>
                    </td>
                    <td><?php echo (int) $row['sort']; ?></td>
                    <td class="wi-actions">
                        <?php if ($st !== 'approved'): ?>
                            <a href="<?php $security->index('/action/wiadmin?do=link-approve&status=approved&id=' . (int) $row['id']); ?>">通过</a>
                        <?php endif; ?>
                        <?php if ($st === 'pending'): ?>
                            <a class="wi-danger" href="<?php $security->index('/action/wiadmin?do=link-approve&status=rejected&id=' . (int) $row['id']); ?>">拒绝</a>
                        <?php endif; ?>
                        <a href="<?php $security->index('/action/wiadmin?do=link-check&id=' . (int) $row['id']); ?>">巡检</a>
                        <a href="<?php echo wiadmin_h($panelBase . '&action=edit&id=' . (int) $row['id']); ?>">编辑</a>
                        <a class="wi-danger" data-confirm="确认删除友链“<?php echo wiadmin_h($row['name']); ?>”？" href="<?php $security->index('/action/wiadmin?do=link-delete&id=' . (int) $row['id']); ?>">删除</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<?php include __DIR__ . '/_bottom.php'; ?>

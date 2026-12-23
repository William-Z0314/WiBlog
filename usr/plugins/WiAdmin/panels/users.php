<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

use TypechoPlugin\WiAdmin\Db;

$db = Db::db();
$action = (string) $request->get('action', '');
$keywords = trim((string) $request->get('keywords', ''));
$groupFilter = (string) $request->get('group', '');
$statusFilter = (string) $request->get('status', '');
$groups = ['subscriber' => '关注者', 'contributor' => '贡献者', 'editor' => '编辑', 'administrator' => '管理员'];

$allUsers = $db->fetchAll($db->select()->from('table.users')->order('uid', \Typecho\Db::SORT_ASC)) ?: [];
$metaRows = $db->fetchAll($db->select()->from('table.wi_user_meta')) ?: [];
$metaMap = [];
foreach ($metaRows as $metaRow) {
    $metaMap[(int) $metaRow['uid']] = $metaRow;
}
$countRows = $db->fetchAll($db->select('authorId', 'COUNT(*) AS c')->from('table.contents')->where('type = ?', 'post')->group('authorId')) ?: [];
$countMap = [];
foreach ($countRows as $countRow) {
    $countMap[(int) $countRow['authorId']] = (int) $countRow['c'];
}

$filtered = [];
foreach ($allUsers as $u) {
    $uid = (int) $u['uid'];
    $meta = $metaMap[$uid] ?? [];
    $banned = !empty($meta['banned']) && ((int) ($meta['banned_until'] ?? 0) === 0 || (int) $meta['banned_until'] > time());
    $u['_meta'] = $meta;
    $u['_banned'] = $banned;
    $u['_posts'] = $countMap[$uid] ?? 0;
    if ($keywords !== '') {
        $haystack = $u['name'] . ' ' . $u['screenName'] . ' ' . $u['mail'];
        if (stripos($haystack, $keywords) === false) {
            continue;
        }
    }
    if ($groupFilter !== '' && $u['group'] !== $groupFilter) {
        continue;
    }
    if ($statusFilter === 'banned' && !$banned) {
        continue;
    }
    if ($statusFilter === 'normal' && $banned) {
        continue;
    }
    $filtered[] = $u;
}

$perPage = 20;
$total = count($filtered);
$totalPages = max(1, (int) ceil($total / $perPage));
$page = min($totalPages, max(1, (int) $request->get('page', 1)));
$pageUsers = array_slice($filtered, ($page - 1) * $perPage, $perPage);

$editing = null;
if ($action === 'edit') {
    $editing = $db->fetchRow($db->select()->from('table.users')->where('uid = ?', (int) $request->get('uid', 0))->limit(1)) ?: null;
}
$showForm = $action === 'new' || $editing !== null;
$u = $editing ?: ['uid' => 0, 'name' => '', 'screenName' => '', 'mail' => '', 'url' => '', 'group' => 'subscriber'];

$banUser = null;
if ($action === 'ban') {
    $banUser = $db->fetchRow($db->select()->from('table.users')->where('uid = ?', (int) $request->get('uid', 0))->limit(1)) ?: null;
}

$queryBase = ['panel' => 'WiAdmin/panels/users.php'];
if ($keywords !== '') { $queryBase['keywords'] = $keywords; }
if ($groupFilter !== '') { $queryBase['group'] = $groupFilter; }
if ($statusFilter !== '') { $queryBase['status'] = $statusFilter; }
$pageUrl = function (int $n) use ($queryBase) {
    $q = $queryBase;
    $q['page'] = $n;
    return \Utils\Helper::url('WiAdmin/panels/users.php') . '&' . http_build_query($q);
};

include __DIR__ . '/_top.php';
?>

<div class="wi-toolbar">
    <a class="wi-btn wi-btn-primary" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/users.php') . '&action=new'); ?>">新增用户</a>
    <a class="wi-btn" href="<?php $security->index('/action/wiadmin?do=user-export'); ?>">导出 CSV</a>
    <span class="wi-toolbar-tip">共 <?php echo (int) $total; ?> 个用户。封禁会立即使该用户的现有登录会话失效。</span>
</div>

<form method="get" class="wi-filter-form">
    <input type="hidden" name="panel" value="WiAdmin/panels/users.php">
    <input type="text" name="keywords" class="text" placeholder="用户名 / 昵称 / 邮箱" value="<?php echo wiadmin_h($keywords); ?>">
    <select name="group" class="text">
        <option value="">全部用户组</option>
        <?php foreach ($groups as $key => $label): ?>
            <option value="<?php echo $key; ?>"<?php echo $groupFilter === $key ? ' selected' : ''; ?>><?php echo wiadmin_h($label); ?></option>
        <?php endforeach; ?>
    </select>
    <select name="status" class="text">
        <option value="">全部状态</option>
        <option value="normal"<?php echo $statusFilter === 'normal' ? ' selected' : ''; ?>>正常</option>
        <option value="banned"<?php echo $statusFilter === 'banned' ? ' selected' : ''; ?>>已封禁</option>
    </select>
    <button type="submit" class="btn btn-s">筛选</button>
    <a class="btn btn-s" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/users.php')); ?>">重置</a>
</form>

<?php if ($showForm): ?>
<section class="wi-card wi-form-card">
    <div class="wi-card-head">
        <h3><?php echo $u['uid'] > 0 ? '编辑用户' : '新增用户'; ?></h3>
        <a href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/users.php')); ?>">返回列表</a>
    </div>
    <form method="post" action="<?php $security->index('/action/wiadmin?do=user-save'); ?>" class="wi-form">
        <input type="hidden" name="uid" value="<?php echo (int) $u['uid']; ?>">
        <div class="wi-form-grid">
            <div class="wi-form-row">
                <label for="wi-user-name">用户名 <em>*</em></label>
                <input type="text" id="wi-user-name" name="name" class="text" required maxlength="32" value="<?php echo wiadmin_h($u['name']); ?>">
            </div>
            <div class="wi-form-row">
                <label for="wi-user-screen">昵称</label>
                <input type="text" id="wi-user-screen" name="screenName" class="text" maxlength="32" value="<?php echo wiadmin_h($u['screenName']); ?>">
            </div>
            <div class="wi-form-row">
                <label for="wi-user-mail">邮箱 <em>*</em></label>
                <input type="email" id="wi-user-mail" name="mail" class="text" required maxlength="100" value="<?php echo wiadmin_h($u['mail']); ?>">
            </div>
        </div>
        <div class="wi-form-grid">
            <div class="wi-form-row">
                <label for="wi-user-group">用户组</label>
                <select id="wi-user-group" name="group" class="text">
                    <?php foreach ($groups as $key => $label): ?>
                        <option value="<?php echo $key; ?>"<?php echo $u['group'] === $key ? ' selected' : ''; ?>><?php echo wiadmin_h($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="wi-form-row">
                <label for="wi-user-url">主页</label>
                <input type="text" id="wi-user-url" name="url" class="text" maxlength="150" value="<?php echo wiadmin_h($u['url']); ?>">
            </div>
            <div class="wi-form-row">
                <label for="wi-user-password"><?php echo $u['uid'] > 0 ? '新密码（留空不修改）' : '密码 *'; ?></label>
                <input type="password" id="wi-user-password" name="password" class="text" autocomplete="new-password" <?php echo $u['uid'] > 0 ? '' : 'required'; ?>>
            </div>
        </div>
        <div class="wi-form-actions">
            <button type="submit" class="btn primary"><?php echo $u['uid'] > 0 ? '保存修改' : '创建用户'; ?></button>
            <a class="btn" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/users.php')); ?>">取消</a>
        </div>
    </form>
</section>
<?php endif; ?>

<?php if ($banUser): ?>
<section class="wi-card wi-form-card">
    <div class="wi-card-head">
        <h3>封禁用户：<?php echo wiadmin_h($banUser['name']); ?></h3>
        <a href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/users.php')); ?>">返回列表</a>
    </div>
    <form method="post" action="<?php $security->index('/action/wiadmin?do=user-ban'); ?>" class="wi-form">
        <input type="hidden" name="uid" value="<?php echo (int) $banUser['uid']; ?>">
        <div class="wi-form-grid">
            <div class="wi-form-row">
                <label for="wi-ban-days">封禁时长</label>
                <select id="wi-ban-days" name="days" class="text">
                    <option value="1">1 天</option>
                    <option value="7" selected>7 天</option>
                    <option value="30">30 天</option>
                    <option value="90">90 天</option>
                    <option value="365">1 年</option>
                    <option value="0">永久</option>
                </select>
            </div>
            <div class="wi-form-row">
                <label for="wi-ban-reason">原因</label>
                <input type="text" id="wi-ban-reason" name="reason" class="text" maxlength="255" placeholder="可选，展示给用户">
            </div>
        </div>
        <div class="wi-form-actions">
            <button type="submit" class="btn primary">确认封禁</button>
            <a class="btn" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/users.php')); ?>">取消</a>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="wi-card">
    <form method="post" action="<?php $security->index('/action/wiadmin?do=user-bulk'); ?>">
        <div class="wi-card-head">
            <h3>用户列表</h3>
            <div class="wi-inline-form">
                <select name="op" class="text">
                    <option value="">批量操作</option>
                    <option value="ban">批量封禁（永久）</option>
                    <option value="unban">批量解封</option>
                    <option value="delete">批量删除</option>
                </select>
                <button type="submit" class="btn btn-s" data-confirm="确认对选中的用户执行批量操作？">执行</button>
            </div>
        </div>
        <?php if (empty($pageUsers)): ?>
            <p class="wi-empty">没有符合条件的用户。</p>
        <?php else: ?>
            <table class="wi-table">
                <thead>
                <tr>
                    <th><input type="checkbox" class="wi-check-all"></th>
                    <th>UID</th><th>用户名</th><th>昵称</th><th>邮箱</th><th>用户组</th><th>文章</th><th>最后登录</th><th>状态</th><th>操作</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($pageUsers as $row): ?>
                    <tr>
                        <td><input type="checkbox" name="uid[]" value="<?php echo (int) $row['uid']; ?>"></td>
                        <td><?php echo (int) $row['uid']; ?></td>
                        <td><strong><?php echo wiadmin_h($row['name']); ?></strong></td>
                        <td><?php echo wiadmin_h($row['screenName']); ?></td>
                        <td><?php echo wiadmin_h($row['mail']); ?></td>
                        <td><?php echo wiadmin_h($groups[$row['group']] ?? $row['group']); ?></td>
                        <td><?php echo (int) $row['_posts']; ?></td>
                        <td><?php echo wiadmin_h(wiadmin_dt($row['_meta']['last_login'] ?? 0)); ?></td>
                        <td>
                            <?php if ($row['_banned']): ?>
                                <?php echo wiadmin_badge('已封禁', 'red'); ?>
                                <small><?php echo (int) ($row['_meta']['banned_until'] ?? 0) > 0 ? '至 ' . wiadmin_h(date('Y-m-d', (int) $row['_meta']['banned_until'])) : '永久'; ?></small>
                            <?php else: ?>
                                <?php echo wiadmin_badge('正常', 'green'); ?>
                            <?php endif; ?>
                        </td>
                        <td class="wi-actions">
                            <a href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/users.php') . '&action=edit&uid=' . (int) $row['uid']); ?>">编辑</a>
                            <?php if ($row['_banned']): ?>
                                <a href="<?php $security->index('/action/wiadmin?do=user-unban&uid=' . (int) $row['uid']); ?>">解封</a>
                            <?php else: ?>
                                <a href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/users.php') . '&action=ban&uid=' . (int) $row['uid']); ?>">封禁</a>
                            <?php endif; ?>
                            <?php if ((int) $row['uid'] !== (int) $user->uid): ?>
                                <a class="wi-danger" data-confirm="确认删除用户“<?php echo wiadmin_h($row['name']); ?>”？此操作不可恢复。" href="<?php $security->index('/action/wiadmin?do=user-delete&uid=' . (int) $row['uid']); ?>">删除</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </form>
    <?php if ($totalPages > 1): ?>
        <div class="wi-pager">
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <a class="<?php echo $i === $page ? 'current' : ''; ?>" href="<?php echo wiadmin_h($pageUrl($i)); ?>"><?php echo $i; ?></a>
            <?php endfor; ?>
        </div>
    <?php endif; ?>
</section>

<?php include __DIR__ . '/_bottom.php'; ?>

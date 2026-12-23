<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

use TypechoPlugin\WiAdmin\Db;

$actionFilter = (string) $request->get('action', '');
$keywords = trim((string) $request->get('keywords', ''));
$perPage = 30;
$logPage = max(1, (int) $request->get('logpage', 1));
$attemptPage = max(1, (int) $request->get('attemptpage', 1));

$logResult = Db::logs(['action' => $actionFilter, 'keyword' => $keywords], $logPage, $perPage);
$attemptResult = Db::loginAttempts(['keyword' => $keywords], $attemptPage, $perPage);
$logActions = Db::logActions();
$settings = Db::settings(true);
$locks = [];
foreach ($settings as $name => $value) {
    if (strpos($name, 'lock_') === 0 && (int) $value > time()) {
        $locks[$name] = (int) $value;
    }
}

$logPages = max(1, (int) ceil($logResult['total'] / $perPage));
$attemptPages = max(1, (int) ceil($attemptResult['total'] / $perPage));
$baseQuery = ['panel' => 'WiAdmin/panels/logs.php'];
if ($actionFilter !== '') { $baseQuery['action'] = $actionFilter; }
if ($keywords !== '') { $baseQuery['keywords'] = $keywords; }
$pageLink = function (array $extra) use ($baseQuery) {
    return \Utils\Helper::url('WiAdmin/panels/logs.php') . '&' . http_build_query(array_merge($baseQuery, $extra));
};

include __DIR__ . '/_top.php';
?>

<div class="wi-toolbar">
    <a class="wi-btn" data-confirm="确认清理 30 天前的日志与登录记录？" href="<?php $security->index('/action/wiadmin?do=log-clear&days=30'); ?>">清理 30 天前日志</a>
    <a class="wi-btn wi-danger" data-confirm="确认清空全部日志与登录记录？此操作不可恢复。" href="<?php $security->index('/action/wiadmin?do=log-clear&days=0'); ?>">清空全部日志</a>
    <a class="wi-btn" data-confirm="确认清除全部登录锁定？" href="<?php $security->index('/action/wiadmin?do=lock-clear'); ?>">清除全部锁定</a>
</div>

<?php if (!empty($locks)): ?>
<section class="wi-card">
    <div class="wi-card-head"><h3>当前登录锁定（<?php echo count($locks); ?>）</h3></div>
    <table class="wi-table">
        <thead><tr><th>标识</th><th>剩余时间</th><th>操作</th></tr></thead>
        <tbody>
        <?php foreach ($locks as $name => $until): ?>
            <tr>
                <td><code><?php echo wiadmin_h($name); ?></code></td>
                <td><?php echo (int) ceil(($until - time()) / 60); ?> 分钟</td>
                <td><a class="wi-danger" href="<?php $security->index('/action/wiadmin?do=lock-unlock&key=' . urlencode($name)); ?>">解除锁定</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
<?php endif; ?>

<form method="get" class="wi-filter-form">
    <input type="hidden" name="panel" value="WiAdmin/panels/logs.php">
    <select name="action" class="text">
        <option value="">全部动作</option>
        <?php foreach ($logActions as $logAction): ?>
            <option value="<?php echo wiadmin_h($logAction); ?>"<?php echo $actionFilter === $logAction ? ' selected' : ''; ?>><?php echo wiadmin_h($logAction); ?></option>
        <?php endforeach; ?>
    </select>
    <input type="text" name="keywords" class="text" placeholder="用户 / 对象 / 说明 / IP" value="<?php echo wiadmin_h($keywords); ?>">
    <button type="submit" class="btn btn-s">筛选</button>
    <a class="btn btn-s" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/logs.php')); ?>">重置</a>
</form>

<section class="wi-card">
    <div class="wi-card-head">
        <h3>操作日志（<?php echo (int) $logResult['total']; ?>）</h3>
    </div>
    <?php if (empty($logResult['rows'])): ?>
        <p class="wi-empty">暂无日志。</p>
    <?php else: ?>
        <table class="wi-table">
            <thead><tr><th>时间</th><th>用户</th><th>动作</th><th>对象</th><th>说明</th><th>IP</th><th>UA</th></tr></thead>
            <tbody>
            <?php foreach ($logResult['rows'] as $log): ?>
                <tr>
                    <td><?php echo wiadmin_h(wiadmin_dt($log['created'])); ?></td>
                    <td><?php echo wiadmin_h($log['username'] !== '' ? $log['username'] : '—'); ?></td>
                    <td><code><?php echo wiadmin_h($log['action']); ?></code></td>
                    <td><?php echo wiadmin_h($log['target']); ?></td>
                    <td><?php echo wiadmin_h($log['detail']); ?></td>
                    <td><?php echo wiadmin_h($log['ip']); ?></td>
                    <td class="wi-ellipsis" title="<?php echo wiadmin_h($log['ua']); ?>"><?php echo wiadmin_h(mb_substr((string) $log['ua'], 0, 40)); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if ($logPages > 1): ?>
            <div class="wi-pager">
                <?php for ($i = 1; $i <= $logPages; $i++): ?>
                    <a class="<?php echo $i === $logPage ? 'current' : ''; ?>" href="<?php echo wiadmin_h($pageLink(['logpage' => $i])); ?>"><?php echo $i; ?></a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

<section class="wi-card">
    <div class="wi-card-head">
        <h3>登录记录（<?php echo (int) $attemptResult['total']; ?>）</h3>
        <a class="wi-btn wi-btn-s" data-confirm="确认清空登录记录？" href="<?php $security->index('/action/wiadmin?do=login-clear'); ?>">清空登录记录</a>
    </div>
    <?php if (empty($attemptResult['rows'])): ?>
        <p class="wi-empty">暂无登录记录。</p>
    <?php else: ?>
        <table class="wi-table">
            <thead><tr><th>时间</th><th>用户名</th><th>IP</th><th>结果</th></tr></thead>
            <tbody>
            <?php foreach ($attemptResult['rows'] as $attempt): ?>
                <tr>
                    <td><?php echo wiadmin_h(wiadmin_dt($attempt['created'])); ?></td>
                    <td><?php echo wiadmin_h($attempt['username']); ?></td>
                    <td><?php echo wiadmin_h($attempt['ip']); ?></td>
                    <td><?php echo !empty($attempt['success']) ? wiadmin_badge('成功', 'green') : wiadmin_badge('失败', 'red'); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if ($attemptPages > 1): ?>
            <div class="wi-pager">
                <?php for ($i = 1; $i <= $attemptPages; $i++): ?>
                    <a class="<?php echo $i === $attemptPage ? 'current' : ''; ?>" href="<?php echo wiadmin_h($pageLink(['attemptpage' => $i])); ?>"><?php echo $i; ?></a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php include __DIR__ . '/_bottom.php'; ?>

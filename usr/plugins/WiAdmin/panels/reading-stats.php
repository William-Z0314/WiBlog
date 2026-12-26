<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

require_once dirname(__DIR__) . '/services/ReadingStatsService.php';

use TypechoPlugin\WiAdmin\Services\ReadingStatsService;
use Utils\Helper;

$tab = (string) $request->get('tab', 'posts');
if (!in_array($tab, ['posts', 'records'], true)) {
    $tab = 'posts';
}
$cidFilter = max(0, (int) $request->get('cid', 0));
$deviceFilter = (string) $request->get('device', '');
$search = trim((string) $request->get('s', ''));
$page = max(1, (int) $request->get('paged', 1));

$overview = ReadingStatsService::overview();
$panelBaseUrl = Helper::url('WiAdmin/panels/reading-stats.php');
$updateViewsUrl = $security->getIndex('/action/wiadmin?do=reading-update-views');

if ($tab === 'records') {
    $recordsData = ReadingStatsService::listRecords($cidFilter, $page, 30, $deviceFilter);
} else {
    $postsData = ReadingStatsService::listPostSummary($search, $page, 20);
}

include __DIR__ . '/_top.php';
wiadmin_page_title('文章阅读统计与流水', '异步采集文章阅读流水与停留时长，支持管理员人工修正文章阅读量（零阻断 FastCGI 缓存）');
?>

<div class="wi-grid wi-grid-4" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:16px;">
    <div class="wi-card" style="padding:14px 16px;">
        <div class="wi-muted" style="font-size:12px;">累计阅读流水</div>
        <div style="font-size:24px;font-weight:700;margin-top:4px;"><?php echo number_format($overview['total_records']); ?></div>
    </div>
    <div class="wi-card" style="padding:14px 16px;">
        <div class="wi-muted" style="font-size:12px;">今日阅读记录</div>
        <div style="font-size:24px;font-weight:700;margin-top:4px;color:var(--wi-primary,#2563eb);"><?php echo number_format($overview['today_records']); ?></div>
    </div>
    <div class="wi-card" style="padding:14px 16px;">
        <div class="wi-muted" style="font-size:12px;">平均停留时长</div>
        <div style="font-size:24px;font-weight:700;margin-top:4px;"><?php echo wiadmin_h(ReadingStatsService::formatDuration((int) $overview['avg_stay'])); ?></div>
    </div>
    <div class="wi-card" style="padding:14px 16px;">
        <div class="wi-muted" style="font-size:12px;">已追踪文章数</div>
        <div style="font-size:24px;font-weight:700;margin-top:4px;"><?php echo number_format($overview['covered_posts']); ?></div>
    </div>
</div>

<div class="wi-card" style="margin-bottom:16px;padding:12px 16px;display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;">
    <div style="display:flex;gap:8px;align-items:center;">
        <a class="wi-btn <?php echo $tab === 'posts' ? 'wi-btn-primary' : ''; ?>" href="<?php echo wiadmin_h($panelBaseUrl . '&tab=posts'); ?>">文章阅读概览</a>
        <a class="wi-btn <?php echo $tab === 'records' ? 'wi-btn-primary' : ''; ?>" href="<?php echo wiadmin_h($panelBaseUrl . '&tab=records'); ?>">阅读流水明细</a>
        <?php if ($tab === 'records' && $cidFilter > 0): ?>
            <span class="wi-badge">当前筛选文章 #<?php echo $cidFilter; ?></span>
            <a class="wi-btn" href="<?php echo wiadmin_h($panelBaseUrl . '&tab=records'); ?>">查看全站流水</a>
        <?php endif; ?>
    </div>
    <?php if ($tab === 'posts'): ?>
        <form method="get" action="" style="display:flex;gap:8px;align-items:center;">
            <input type="hidden" name="panel" value="WiAdmin/panels/reading-stats.php">
            <input type="hidden" name="tab" value="posts">
            <input type="text" name="s" value="<?php echo wiadmin_h($search); ?>" placeholder="搜索文章标题…" style="width:220px;">
            <button type="submit" class="wi-btn">搜索</button>
        </form>
    <?php else: ?>
        <form method="get" action="" style="display:flex;gap:8px;align-items:center;">
            <input type="hidden" name="panel" value="WiAdmin/panels/reading-stats.php">
            <input type="hidden" name="tab" value="records">
            <?php if ($cidFilter > 0): ?><input type="hidden" name="cid" value="<?php echo $cidFilter; ?>"><?php endif; ?>
            <select name="device" onchange="this.form.submit()">
                <option value="">全部设备</option>
                <option value="desktop"<?php echo $deviceFilter === 'desktop' ? ' selected' : ''; ?>>桌面端</option>
                <option value="mobile"<?php echo $deviceFilter === 'mobile' ? ' selected' : ''; ?>>移动端</option>
                <option value="tablet"<?php echo $deviceFilter === 'tablet' ? ' selected' : ''; ?>>平板端</option>
            </select>
        </form>
    <?php endif; ?>
</div>

<?php if ($tab === 'posts'): ?>
    <div class="wi-card" style="overflow-x:auto;">
        <table class="wi-table" style="width:100%;">
            <thead>
                <tr>
                    <th style="width:70px;">CID</th>
                    <th>文章标题</th>
                    <th style="width:190px;">阅读量（可直接修改）</th>
                    <th style="width:100px;">追踪条数</th>
                    <th style="width:110px;">平均停留</th>
                    <th style="width:150px;">最近阅读</th>
                    <th style="width:110px;">操作</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($postsData['items'])): ?>
                    <tr><td colspan="7" class="wi-muted" style="text-align:center;padding:24px;">暂无文章数据</td></tr>
                <?php else: ?>
                    <?php foreach ($postsData['items'] as $item): ?>
                        <tr>
                            <td>#<?php echo (int) $item['cid']; ?></td>
                            <td>
                                <strong><?php echo wiadmin_h($item['title']); ?></strong>
                                <?php if ($item['status'] !== 'publish'): ?>
                                    <?php echo wiadmin_badge($item['status'], 'muted'); ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form method="post" action="<?php echo wiadmin_h($updateViewsUrl); ?>" class="wi-inline-views-form" style="display:flex;gap:6px;align-items:center;">
                                    <input type="hidden" name="cid" value="<?php echo (int) $item['cid']; ?>">
                                    <input type="number" name="views" min="0" value="<?php echo (int) $item['views']; ?>" style="width:92px;padding:4px 8px;">
                                    <button type="submit" class="wi-btn wi-btn-sm">保存</button>
                                </form>
                            </td>
                            <td><?php echo number_format((int) $item['rec_count']); ?></td>
                            <td><?php echo wiadmin_h(ReadingStatsService::formatDuration((int) $item['avg_stay'])); ?></td>
                            <td><?php echo wiadmin_dt($item['last_read']); ?></td>
                            <td>
                                <a class="wi-btn wi-btn-sm" href="<?php echo wiadmin_h($panelBaseUrl . '&tab=records&cid=' . (int) $item['cid']); ?>">查看流水</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($postsData['pages'] > 1): ?>
        <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:12px;">
            <?php for ($p = max(1, $postsData['page'] - 3); $p <= min($postsData['pages'], $postsData['page'] + 3); $p++): ?>
                <a class="wi-btn <?php echo $p === $postsData['page'] ? 'wi-btn-primary' : ''; ?>" href="<?php echo wiadmin_h($panelBaseUrl . '&tab=posts&paged=' . $p . ($search !== '' ? '&s=' . urlencode($search) : '')); ?>"><?php echo $p; ?></a>
            <?php endfor; ?>
        </div>
    <?php endif; ?>
<?php else: ?>
    <div class="wi-card" style="overflow-x:auto;">
        <table class="wi-table" style="width:100%;">
            <thead>
                <tr>
                    <th style="width:70px;">ID</th>
                    <th>文章</th>
                    <th style="width:130px;">读者</th>
                    <th style="width:130px;">IP 地址</th>
                    <th style="width:90px;">设备</th>
                    <th style="width:110px;">停留时长</th>
                    <th style="width:150px;">阅读时间</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recordsData['items'])): ?>
                    <tr><td colspan="7" class="wi-muted" style="text-align:center;padding:24px;">暂无阅读流水记录</td></tr>
                <?php else: ?>
                    <?php foreach ($recordsData['items'] as $rec): ?>
                        <tr>
                            <td>#<?php echo (int) $rec['id']; ?></td>
                            <td>
                                <a href="<?php echo wiadmin_h($panelBaseUrl . '&tab=records&cid=' . (int) $rec['cid']); ?>"><?php echo wiadmin_h($rec['post_title']); ?></a>
                            </td>
                            <td>
                                <?php echo wiadmin_h($rec['user_name']); ?>
                                <?php if ((int) $rec['uid'] > 0): ?><span class="wi-muted" style="font-size:11px;">(UID <?php echo (int) $rec['uid']; ?>)</span><?php endif; ?>
                            </td>
                            <td><code><?php echo wiadmin_h($rec['user_ip']); ?></code></td>
                            <td><?php echo wiadmin_badge($rec['device_type'] === 'mobile' ? '移动端' : ($rec['device_type'] === 'tablet' ? '平板' : '桌面端')); ?></td>
                            <td><?php echo wiadmin_h(ReadingStatsService::formatDuration((int) $rec['stay_duration'])); ?></td>
                            <td><?php echo wiadmin_dt($rec['read_time']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($recordsData['pages'] > 1): ?>
        <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:12px;">
            <?php for ($p = max(1, $recordsData['page'] - 3); $p <= min($recordsData['pages'], $recordsData['page'] + 3); $p++): ?>
                <a class="wi-btn <?php echo $p === $recordsData['page'] ? 'wi-btn-primary' : ''; ?>" href="<?php echo wiadmin_h($panelBaseUrl . '&tab=records&paged=' . $p . ($cidFilter > 0 ? '&cid=' . $cidFilter : '') . ($deviceFilter !== '' ? '&device=' . urlencode($deviceFilter) : '')); ?>"><?php echo $p; ?></a>
            <?php endfor; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php include __DIR__ . '/_bottom.php'; ?>

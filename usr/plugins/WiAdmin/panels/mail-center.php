<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

require_once dirname(__DIR__) . '/services/MailCenterService.php';

use TypechoPlugin\WiAdmin\Db;
use TypechoPlugin\WiAdmin\Services\MailCenterService;
use Utils\Helper;

$tab = (string) $request->get('tab', 'compose');
if (!in_array($tab, ['compose', 'logs'], true)) {
    $tab = 'compose';
}
$page = max(1, (int) $request->get('paged', 1));
$typeFilter = (string) $request->get('mail_type', '');
$statusFilter = (string) $request->get('status', '');

$counts = MailCenterService::audienceCounts();
$logsData = MailCenterService::listLogs($page, 30, $typeFilter, $statusFilter);
$smtpHost = trim((string) Db::setting('smtp_host', ''));
$sendActionUrl = $security->getIndex('/action/wiadmin?do=mail-send-bulk');
$panelBaseUrl = Helper::url('WiAdmin/panels/mail-center.php');
$smtpConfigUrl = Helper::url('WiAdmin/panels/theme-settings.php') . '&tab=mail';

$typeLabels = [
    'single'      => '单发/指定邮箱',
    'bulk_all'    => '全站注册用户',
    'bulk_active' => '近30天活跃用户',
    'bulk_group'  => '按用户组发送',
];

include __DIR__ . '/_top.php';
wiadmin_page_title('邮件群发中心', '复用站点 SMTP 配置向单个邮箱、全站用户、近 30 天活跃用户或指定角色/VIP 群体发送通知邮件（单批上限 ' . MailCenterService::MAX_BATCH . ' 封）');
?>

<?php if ($smtpHost === ''): ?>
    <div class="wi-card" style="padding:12px 16px;margin-bottom:16px;border-left:4px solid #f59e0b;">
        <strong>提示：</strong>尚未配置 SMTP 服务器，发送邮件前请先前往
        <a href="<?php echo wiadmin_h($smtpConfigUrl); ?>">主题设置 → 邮件设置</a> 完成发信配置。
    </div>
<?php endif; ?>

<div class="wi-card" style="margin-bottom:16px;padding:12px 16px;display:flex;gap:10px;align-items:center;justify-content:space-between;flex-wrap:wrap;">
    <div style="display:flex;gap:8px;">
        <a class="wi-btn <?php echo $tab === 'compose' ? 'wi-btn-primary' : ''; ?>" href="<?php echo wiadmin_h($panelBaseUrl . '&tab=compose'); ?>">撰写与发送</a>
        <a class="wi-btn <?php echo $tab === 'logs' ? 'wi-btn-primary' : ''; ?>" href="<?php echo wiadmin_h($panelBaseUrl . '&tab=logs'); ?>">发送日志 (<?php echo (int) $logsData['total']; ?>)</a>
    </div>
    <a class="wi-btn" href="<?php echo wiadmin_h($smtpConfigUrl); ?>">SMTP 发信配置 ↗</a>
</div>

<?php if ($tab === 'compose'): ?>
    <div class="wi-card" style="padding:20px;">
        <form method="post" action="<?php echo wiadmin_h($sendActionUrl); ?>" id="wiMailBulkForm">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px;margin-bottom:16px;">
                <div>
                    <label style="display:block;font-weight:600;margin-bottom:6px;">发送模式</label>
                    <select name="mode" id="wiMailMode" style="width:100%;">
                        <option value="single">单发 / 指定多个邮箱</option>
                        <option value="bulk_all">群发 · 全部注册用户（<?php echo (int) $counts['all']; ?> 人）</option>
                        <option value="bulk_active">群发 · 近 30 天活跃用户（<?php echo (int) $counts['active_30d']; ?> 人）</option>
                        <option value="bulk_group">按用户组 / VIP 群体发送</option>
                    </select>
                </div>

                <div id="wiMailRecipientWrap">
                    <label style="display:block;font-weight:600;margin-bottom:6px;">收件人邮箱（多个用逗号或换行分隔）</label>
                    <textarea name="recipient" rows="2" placeholder="user@example.com" style="width:100%;"></textarea>
                </div>

                <div id="wiMailGroupWrap" hidden>
                    <label style="display:block;font-weight:600;margin-bottom:6px;">目标用户组</label>
                    <select name="group" style="width:100%;">
                        <option value="subscriber">订阅者（<?php echo (int) $counts['subscriber']; ?>）</option>
                        <option value="contributor">贡献者（<?php echo (int) $counts['contributor']; ?>）</option>
                        <option value="editor">编辑（<?php echo (int) $counts['editor']; ?>）</option>
                        <option value="administrator">管理员（<?php echo (int) $counts['administrator']; ?>）</option>
                        <option value="vip">有效 VIP 会员（<?php echo (int) $counts['vip']; ?>）</option>
                        <option value="boosvip">永久会员（<?php echo (int) $counts['boosvip']; ?>）</option>
                    </select>
                </div>
            </div>

            <div style="margin-bottom:14px;">
                <label style="display:block;font-weight:600;margin-bottom:6px;">邮件主题</label>
                <input type="text" name="subject" required maxlength="200" placeholder="请输入邮件主题" style="width:100%;">
            </div>

            <div style="margin-bottom:16px;">
                <label style="display:block;font-weight:600;margin-bottom:6px;">邮件正文（支持基础 HTML 标签）</label>
                <textarea name="body_html" rows="10" required placeholder="<p>您好，这里是来自站点的最新通知…</p>" style="width:100%;font-family:inherit;"></textarea>
            </div>

            <div style="display:flex;align-items:center;gap:12px;">
                <button type="submit" class="wi-btn wi-btn-primary" onclick="return confirm('确认立即发送该批邮件？');">立即发送</button>
                <span class="wi-muted" style="font-size:12px;">为防止网关超时，单批最多发送 <?php echo MailCenterService::MAX_BATCH; ?> 封，结果将自动写入发送日志。</span>
            </div>
        </form>
    </div>
    <script>
    (function(){
        var modeSel = document.getElementById('wiMailMode');
        var recWrap = document.getElementById('wiMailRecipientWrap');
        var grpWrap = document.getElementById('wiMailGroupWrap');
        function sync(){
            if (!modeSel) return;
            var v = modeSel.value;
            if (recWrap) recWrap.hidden = (v !== 'single');
            if (grpWrap) grpWrap.hidden = (v !== 'bulk_group');
        }
        if (modeSel) { modeSel.addEventListener('change', sync); sync(); }
    })();
    </script>
<?php else: ?>
    <div class="wi-card" style="overflow-x:auto;">
        <table class="wi-table" style="width:100%;">
            <thead>
                <tr>
                    <th style="width:70px;">ID</th>
                    <th style="width:130px;">发送模式</th>
                    <th style="width:200px;">收件人</th>
                    <th>主题</th>
                    <th style="width:90px;">状态</th>
                    <th>错误信息</th>
                    <th style="width:150px;">发送时间</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logsData['items'])): ?>
                    <tr><td colspan="7" class="wi-muted" style="text-align:center;padding:24px;">暂无发信日志</td></tr>
                <?php else: ?>
                    <?php foreach ($logsData['items'] as $log): ?>
                        <tr>
                            <td>#<?php echo (int) $log['id']; ?></td>
                            <td><?php echo wiadmin_h($typeLabels[$log['mail_type']] ?? (string) $log['mail_type']); ?></td>
                            <td><code><?php echo wiadmin_h($log['recipient']); ?></code></td>
                            <td><?php echo wiadmin_h($log['subject']); ?></td>
                            <td><?php echo $log['status'] === 'sent' ? wiadmin_badge('成功', 'success') : wiadmin_badge('失败', 'danger'); ?></td>
                            <td class="wi-muted" style="font-size:12px;"><?php echo wiadmin_h($log['error_msg']); ?></td>
                            <td><?php echo wiadmin_dt($log['send_time']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($logsData['pages'] > 1): ?>
        <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:12px;">
            <?php for ($p = max(1, $logsData['page'] - 3); $p <= min($logsData['pages'], $logsData['page'] + 3); $p++): ?>
                <a class="wi-btn <?php echo $p === $logsData['page'] ? 'wi-btn-primary' : ''; ?>" href="<?php echo wiadmin_h($panelBaseUrl . '&tab=logs&paged=' . $p); ?>"><?php echo $p; ?></a>
            <?php endfor; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php include __DIR__ . '/_bottom.php'; ?>

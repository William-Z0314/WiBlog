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

use Typecho\Db as TypechoDb;
use TypechoPlugin\WiShop\Db;
use TypechoPlugin\WiShop\Services\VipService;
use TypechoPlugin\WiShop\Services\WalletService;

Db::bootstrap();
Db::ensureTables();

$db = Db::db();
$s = Db::settings();
$coinName = (string) ($s['shop_coin_name'] ?? '金币');
$vipPackages = is_array($s['shop_vip_packages'] ?? null) ? $s['shop_vip_packages'] : [];

// 支持通过 GET 预查询目标用户当前资料（核对余额与会员状态后再提交操作）
$lookupType = (string) $request->get('lookup_type', 'id');
if (!in_array($lookupType, ['id', 'name', 'mail'], true)) {
    $lookupType = 'id';
}
$lookupVal = trim((string) $request->get('lookup_val', ''));
$foundUser = null;
$lookupError = '';

if ($lookupVal !== '') {
    $sel = $db->select('uid', 'name', 'screenName', 'mail', 'group', 'created')->from('table.users');
    if ($lookupType === 'id') {
        $sel->where('uid = ?', (int) $lookupVal);
    } elseif ($lookupType === 'name') {
        $sel->where('name = ?', $lookupVal);
    } else {
        $sel->where('mail = ?', $lookupVal);
    }
    $uRow = $db->fetchRow($sel);
    if (is_array($uRow)) {
        $uid = (int) $uRow['uid'];
        $shopRow = WalletService::ensureUserRow($uid);
        $vipData = class_exists('\\TypechoPlugin\\WiShop\\Services\\VipService')
            ? VipService::getUserVipData($uid)
            : ['type' => (string) ($shopRow['vip_type'] ?? 'no'), 'name' => '普通用户', 'end_date' => (string) ($shopRow['vip_end_time'] ?? '')];
        $foundUser = [
            'uid'          => $uid,
            'name'         => (string) ($uRow['name'] ?? ''),
            'screenName'   => (string) ($uRow['screenName'] ?? ''),
            'mail'         => (string) ($uRow['mail'] ?? ''),
            'group'        => (string) ($uRow['group'] ?? ''),
            'coin_balance' => round((float) ($shopRow['coin_balance'] ?? 0), 2),
            'vip_type'     => (string) ($vipData['type'] ?? 'no'),
            'vip_name'     => (string) ($vipData['name'] ?? '普通用户'),
            'vip_end_date' => (string) ($vipData['end_date'] ?? ($shopRow['vip_end_time'] ?? '')),
        ];
    } else {
        $lookupError = '未找到匹配的用户，请检查检索方式与输入值。';
    }
}

// 余额流水列表（支持按 UID 筛选）
$logUid = max(0, (int) $request->get('log_uid', $foundUser ? $foundUser['uid'] : 0));
$page = max(1, (int) $request->get('page', 1));
$logsData = WalletService::listBalanceLogs($logUid, $page, 20);
$logItems = is_array($logsData['items'] ?? null) ? $logsData['items'] : [];
$logTotal = (int) ($logsData['total'] ?? 0);
$logPages = (int) ($logsData['pages'] ?? 1);

// 批量查询流水关联用户名与操作员名
$uidSet = [];
foreach ($logItems as $li) {
    if (!empty($li['uid'])) {
        $uidSet[(int) $li['uid']] = true;
    }
    if (!empty($li['operator_uid'])) {
        $uidSet[(int) $li['operator_uid']] = true;
    }
}
$userMap = [];
if (!empty($uidSet)) {
    $uRows = $db->fetchAll(
        $db->select('uid', 'name', 'screenName')->from('table.users')->where('uid IN ?', array_keys($uidSet))
    ) ?: [];
    foreach ($uRows as $ur) {
        $userMap[(int) $ur['uid']] = (string) ($ur['screenName'] ?: $ur['name']);
    }
}

$sourceLabels = [
    'order_pay'       => ['订单余额支付', 'ws-badge-blue'],
    'online_recharge' => ['在线充值入账', 'ws-badge-green'],
    'cdk'             => ['卡密兑换入账', 'ws-badge-purple'],
    'checkin'         => ['每日签到赠送', 'ws-badge-green'],
    'admin_recharge'  => ['后台手动充值', 'ws-badge-warn'],
    'admin_deduct'    => ['后台手动扣款', 'ws-badge-red'],
];

$baseUrl = \Utils\Helper::url('WiShop/panels/recharge.php');
$manualPayUrl = $security->getIndex('/action/wishop?do=admin-manual-pay');

include __DIR__ . '/_top.php';
?>

<div class="ws-page-head">
    <div class="ws-page-head-text">
        <h2>后台充值与会员变更</h2>
        <p>支持按 UID / 用户名 / 邮箱检索用户，执行开通/续费/变更 VIP、充值或扣除<?php echo wishop_h($coinName); ?>。后台手动操作不计入前台现金营业额。</p>
    </div>
</div>

<div class="ws-grid-2">
    <!-- 左：用户预检 + 三态操作表单 -->
    <section class="ws-card">
        <div class="ws-card-head">
            <h3>1. 检索目标用户（可选核对）</h3>
        </div>
        <form method="get" action="<?php echo wishop_h($baseUrl); ?>" class="ws-filter-bar" style="margin-bottom:14px;padding:10px;">
            <input type="hidden" name="panel" value="WiShop/panels/recharge.php">
            <select name="lookup_type">
                <option value="id"<?php echo $lookupType === 'id' ? ' selected' : ''; ?>>用户 UID</option>
                <option value="name"<?php echo $lookupType === 'name' ? ' selected' : ''; ?>>用户登录名</option>
                <option value="mail"<?php echo $lookupType === 'mail' ? ' selected' : ''; ?>>用户邮箱</option>
            </select>
            <input type="text" name="lookup_val" value="<?php echo wishop_h($lookupVal); ?>" placeholder="输入 UID / 用户名 / 邮箱">
            <button type="submit" class="ws-btn ws-btn-s">查询资料</button>
            <?php if ($lookupVal !== ''): ?>
                <a class="ws-btn ws-btn-s" href="<?php echo wishop_h($baseUrl); ?>">重置</a>
            <?php endif; ?>
        </form>

        <?php if ($lookupError !== ''): ?>
            <div class="ws-alert ws-alert-warn"><?php echo wishop_h($lookupError); ?></div>
        <?php elseif ($foundUser !== null): ?>
            <div class="ws-alert ws-alert-info" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;">
                <div class="ws-user-cell">
                    <img src="<?php echo wishop_h(wishop_avatar_svg($foundUser['screenName'] ?: $foundUser['name'], $foundUser['uid'])); ?>" alt="">
                    <div class="ws-user-cell-info">
                        <b><?php echo wishop_h($foundUser['screenName'] ?: $foundUser['name']); ?> (UID: <?php echo (int) $foundUser['uid']; ?>)</b>
                        <small><?php echo wishop_h($foundUser['name']); ?> · <?php echo wishop_h($foundUser['mail']); ?></small>
                    </div>
                </div>
                <div style="text-align:right;font-size:12.5px;">
                    <div>余额：<strong><?php echo number_format($foundUser['coin_balance'], 2); ?></strong> <?php echo wishop_h($coinName); ?></div>
                    <div>等级：<span class="ws-badge ws-badge-blue"><?php echo wishop_h($foundUser['vip_name']); ?></span>
                        <?php if ($foundUser['vip_end_date'] !== ''): ?>
                            <small>到期：<?php echo wishop_h($foundUser['vip_end_date']); ?></small>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="ws-card-head" style="margin-top:8px;">
            <h3>2. 执行后台充值 / 扣款 / 变更 VIP</h3>
        </div>
        <form method="post" action="<?php echo wishop_h($manualPayUrl); ?>"
              data-ws-ajax-form data-ws-reload="1" data-ws-confirm-fn="wsBuildManualPayConfirm">
            <div class="ws-field" style="grid-template-columns:130px minmax(0,1fr);">
                <div class="ws-label">检索方式</div>
                <div class="ws-ctrl">
                    <div class="ws-radios">
                        <label><input type="radio" name="search_type" value="id"<?php echo $lookupType === 'id' ? ' checked' : ''; ?>> 用户 UID</label>
                        <label><input type="radio" name="search_type" value="name"<?php echo $lookupType === 'name' ? ' checked' : ''; ?>> 登录名</label>
                        <label><input type="radio" name="search_type" value="mail"<?php echo $lookupType === 'mail' ? ' checked' : ''; ?>> 邮箱</label>
                    </div>
                </div>
            </div>

            <div class="ws-field" style="grid-template-columns:130px minmax(0,1fr);">
                <div class="ws-label">目标用户</div>
                <div class="ws-ctrl">
                    <input type="text" name="user_search" required value="<?php echo wishop_h($lookupVal); ?>" placeholder="输入用户 UID / 登录名 / 邮箱">
                </div>
            </div>

            <div class="ws-field" style="grid-template-columns:130px minmax(0,1fr);">
                <div class="ws-label">操作类型</div>
                <div class="ws-ctrl">
                    <div class="ws-radios">
                        <label><input type="radio" name="pay_type" data-ws-ctrl="pay_type" value="revip" checked> 开通/续费/变更 VIP</label>
                        <label><input type="radio" name="pay_type" data-ws-ctrl="pay_type" value="recharge"> 充值<?php echo wishop_h($coinName); ?></label>
                        <label><input type="radio" name="pay_type" data-ws-ctrl="pay_type" value="deduction"> 扣除<?php echo wishop_h($coinName); ?></label>
                    </div>
                </div>
            </div>

            <div class="ws-field" style="grid-template-columns:130px minmax(0,1fr);" data-ws-dep="pay_type=revip">
                <div class="ws-label">目标 VIP 套餐</div>
                <div class="ws-ctrl">
                    <select name="vip_day">
                        <option value="0">普通用户（0 天 · 立即降级重置）</option>
                        <?php foreach ($vipPackages as $pkg): ?>
                            <?php $d = (int) ($pkg['day_num'] ?? 0); ?>
                            <option value="<?php echo $d; ?>">
                                <?php echo wishop_h($pkg['title'] ?? 'VIP'); ?>（<?php echo $d === 9999 ? '永久 VIP · 9999-09-09' : ('+' . $d . ' 天'); ?>）
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="ws-desc">有效期内 VIP 续费会在原到期日顺延累加；选 0 立即降级为普通用户；选 9999 设为永久会员。</p>
                </div>
            </div>

            <div class="ws-field" style="grid-template-columns:130px minmax(0,1fr);" data-ws-dep="pay_type=recharge|deduction">
                <div class="ws-label">变动数量</div>
                <div class="ws-ctrl">
                    <input type="number" name="amount" step="0.01" min="0.01" value="10" placeholder="请输入正数，保留 2 位小数">
                    <p class="ws-desc">单位：<?php echo wishop_h($coinName); ?>。扣款采用行锁原子校验，余额不足将直接拒绝。</p>
                </div>
            </div>

            <div class="ws-field" style="grid-template-columns:130px minmax(0,1fr);">
                <div class="ws-label">操作备注</div>
                <div class="ws-ctrl">
                    <input type="text" name="remark" maxlength="200" placeholder="选填，将写入余额流水审计表">
                </div>
            </div>

            <div class="ws-form-foot">
                <button type="submit" class="ws-btn ws-btn-primary">提交操作（需二次确认）</button>
            </div>
        </form>
    </section>

    <!-- 右：账务说明与快捷规则 -->
    <section class="ws-card">
        <div class="ws-card-head">
            <h3>账务隔离与审计说明</h3>
        </div>
        <div class="ws-alert" style="margin-bottom:12px;">
            <strong>营收隔离：</strong>后台手动充值与后台开通 VIP 不生成线上现金订单，不计入仪表盘「仅在线支付」现金流统计。
        </div>
        <div class="ws-alert" style="margin-bottom:12px;">
            <strong>原子行锁：</strong>所有<?php echo wishop_h($coinName); ?>充扣均在数据库事务内执行 <code>SELECT ... FOR UPDATE</code>，严格防超扣并记录变动前/后余额。
        </div>
        <div class="ws-alert" style="margin-bottom:0;">
            <strong>VIP 累加规则：</strong>
            <ul style="margin:6px 0 0 18px;padding:0;line-height:1.7;">
                <li>选择「普通用户 (0)」：立即重置 <code>vip_type = no</code>，到期日设为当日。</li>
                <li>选择「永久 VIP (9999)」：直接设定到期日为 <code>9999-09-09</code>。</li>
                <li>选择有限期套餐：若当前已是有效期内有限期 VIP，则在原到期日顺延累加天数；否则从今日起算。</li>
            </ul>
        </div>
    </section>
</div>

<!-- 最近余额流水表 -->
<section class="ws-card">
    <div class="ws-card-head">
        <h3>最近<?php echo wishop_h($coinName); ?>余额变动流水</h3>
        <form method="get" action="<?php echo wishop_h($baseUrl); ?>" style="display:flex;align-items:center;gap:6px;margin:0;">
            <input type="hidden" name="panel" value="WiShop/panels/recharge.php">
            <input type="number" name="log_uid" min="0" value="<?php echo $logUid > 0 ? $logUid : ''; ?>" placeholder="按用户 UID 筛选" style="width:140px;height:30px;padding:3px 8px;border:1px solid var(--ws-border-strong);border-radius:6px;background:var(--ws-surface);color:var(--ws-ink);font-size:12px;">
            <button type="submit" class="ws-btn ws-btn-xs">筛选</button>
            <?php if ($logUid > 0): ?>
                <a class="ws-btn ws-btn-xs" href="<?php echo wishop_h($baseUrl); ?>">全部</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="ws-table-wrap" style="border:0;box-shadow:none;">
        <table class="ws-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>用户</th>
                    <th>变动金额</th>
                    <th>变动前 → 变动后</th>
                    <th>来源</th>
                    <th>关联单号</th>
                    <th>操作员</th>
                    <th>备注</th>
                    <th>时间</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($logItems)): ?>
                <tr><td colspan="9"><p class="ws-empty">暂无余额变动流水记录。</p></td></tr>
            <?php else: ?>
                <?php foreach ($logItems as $row): ?>
                    <?php
                    $uid = (int) ($row['uid'] ?? 0);
                    $opUid = (int) ($row['operator_uid'] ?? 0);
                    $dir = (string) ($row['direction'] ?? '+');
                    $src = (string) ($row['source'] ?? '');
                    $srcMeta = isset($sourceLabels[$src]) ? $sourceLabels[$src] : [$src ?: '未知', ''];
                    ?>
                    <tr>
                        <td class="ws-mono">#<?php echo (int) ($row['id'] ?? 0); ?></td>
                        <td>
                            <strong><?php echo wishop_h($userMap[$uid] ?? ('UID ' . $uid)); ?></strong>
                            <small class="ws-mono" style="color:var(--ws-muted);">(#<?php echo $uid; ?>)</small>
                        </td>
                        <td class="ws-nowrap">
                            <strong style="color:<?php echo $dir === '+' ? 'var(--ws-success)' : 'var(--ws-danger)'; ?>;">
                                <?php echo wishop_h($dir); ?><?php echo number_format((float) ($row['amount'] ?? 0), 2); ?>
                            </strong>
                            <small><?php echo wishop_h($coinName); ?></small>
                        </td>
                        <td class="ws-mono ws-nowrap">
                            <?php echo number_format((float) ($row['balance_before'] ?? 0), 2); ?> →
                            <strong><?php echo number_format((float) ($row['balance_after'] ?? 0), 2); ?></strong>
                        </td>
                        <td><span class="ws-badge <?php echo wishop_h($srcMeta[1]); ?>"><?php echo wishop_h($srcMeta[0]); ?></span></td>
                        <td class="ws-mono"><?php echo $row['ref_id'] !== '' ? '<code>' . wishop_h($row['ref_id']) . '</code>' : '—'; ?></td>
                        <td><?php echo $opUid > 0 ? wishop_h(($userMap[$opUid] ?? '管理员') . ' (#' . $opUid . ')') : '系统'; ?></td>
                        <td><span class="ws-ellipsis" title="<?php echo wishop_h($row['remark'] ?? ''); ?>"><?php echo wishop_h($row['remark'] ?: '—'); ?></span></td>
                        <td class="ws-nowrap"><?php echo wishop_h(wishop_dt($row['create_time'] ?? 0)); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php wishop_render_pager($baseUrl, ['log_uid' => $logUid > 0 ? $logUid : null], $page, $logPages, $logTotal); ?>
</section>

<script>
window.wsBuildManualPayConfirm = function (form) {
    var userVal = (form.querySelector('[name="user_search"]') || {}).value || '';
    var searchTypeNode = form.querySelector('[name="search_type"]:checked');
    var stMap = { id: 'UID', name: '登录名', mail: '邮箱' };
    var stLabel = stMap[searchTypeNode ? searchTypeNode.value : 'id'] || '用户';
    var payNode = form.querySelector('[name="pay_type"]:checked');
    var payType = payNode ? payNode.value : 'revip';
    if (payType === 'revip') {
        var sel = form.querySelector('[name="vip_day"]');
        var pkgText = sel && sel.options[sel.selectedIndex] ? sel.options[sel.selectedIndex].text : '';
        return '确认变更用户 [' + stLabel + ': ' + userVal + '] 的会员权限？\n目标套餐：' + pkgText;
    }
    var amt = (form.querySelector('[name="amount"]') || {}).value || '0';
    var actText = payType === 'recharge' ? '充值增加' : '扣除减少';
    return '确认对用户 [' + stLabel + ': ' + userVal + '] 执行 ' + actText + ' ' + amt + ' <?php echo wishop_h($coinName); ?>？\n操作将立即生效并写入不可篡改流水表。';
};
</script>

<?php include __DIR__ . '/_bottom.php'; ?>

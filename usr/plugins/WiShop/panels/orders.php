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
use TypechoPlugin\WiShop\Services\OrderService;
use TypechoPlugin\WiShop\Services\PriceService;
use TypechoPlugin\WiShop\Services\VipService;

Db::bootstrap();
Db::ensureTables();

$s = Db::settings();
$coinName = (string) ($s['shop_coin_name'] ?? '金币');
$vipGroups = class_exists('\\TypechoPlugin\\WiShop\\Services\\VipService') ? VipService::getGroups() : [];
$vipPackages = class_exists('\\TypechoPlugin\\WiShop\\Services\\VipService') ? VipService::getPackages() : [];

$search = trim((string) $request->get('s', ''));
$status = (string) $request->get('status', 'all');
$orderType = (string) $request->get('order_type', 'all');
$payType = (string) $request->get('pay_type', 'all');
$orderby = (string) $request->get('orderby', 'id');
$order = strtoupper((string) $request->get('order', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
$page = max(1, (int) $request->get('page', 1));

$filters = [
    's'          => $search,
    'status'     => $status,
    'order_type' => $orderType,
    'pay_type'   => $payType,
    'orderby'    => $orderby,
    'order'      => $order,
];

$data = OrderService::listAdmin($filters, $page, 20);
$items = is_array($data['items'] ?? null) ? $data['items'] : [];
$total = (int) ($data['total'] ?? 0);
$pages = (int) ($data['pages'] ?? 1);

$baseUrl = \Utils\Helper::url('WiShop/panels/orders.php');
$repairUrl = $security->getIndex('/action/wishop?do=admin-order-repair');
$deleteUrl = $security->getIndex('/action/wishop?do=admin-order-delete');

$filterParams = [
    's'          => $search !== '' ? $search : null,
    'status'     => $status !== 'all' ? $status : null,
    'order_type' => $orderType !== 'all' ? $orderType : null,
    'pay_type'   => $payType !== 'all' ? $payType : null,
    'orderby'    => $orderby !== 'id' ? $orderby : null,
    'order'      => $order !== 'DESC' ? $order : null,
];

include __DIR__ . '/_top.php';
?>

<div class="ws-page-head">
    <div class="ws-page-head-text">
        <h2>订单管理</h2>
        <p>共 <?php echo $total; ?> 笔订单。未支付订单支持管理员二次确认手动补单；删除操作严格保护已支付订单不被误删。</p>
    </div>
</div>

<!-- 筛选搜索表单 -->
<form method="get" action="<?php echo wishop_h($baseUrl); ?>" class="ws-filter-bar">
    <input type="hidden" name="panel" value="WiShop/panels/orders.php">
    <input type="search" name="s" value="<?php echo wishop_h($search); ?>" placeholder="搜索 UID / 用户名 / 本地单号 / 第三方单号">
    <select name="status">
        <option value="all"<?php echo $status === 'all' ? ' selected' : ''; ?>>全部支付状态</option>
        <option value="1"<?php echo $status === '1' ? ' selected' : ''; ?>>支付成功</option>
        <option value="0"<?php echo $status === '0' ? ' selected' : ''; ?>>未支付</option>
        <option value="-1"<?php echo $status === '-1' ? ' selected' : ''; ?>>已失效</option>
    </select>
    <select name="order_type">
        <option value="all"<?php echo $orderType === 'all' ? ' selected' : ''; ?>>全部订单类型</option>
        <option value="1"<?php echo $orderType === '1' ? ' selected' : ''; ?>>文章订单</option>
        <option value="2"<?php echo $orderType === '2' ? ' selected' : ''; ?>>充值订单</option>
        <option value="3"<?php echo $orderType === '3' ? ' selected' : ''; ?>>VIP 订单</option>
        <option value="4"<?php echo $orderType === '4' ? ' selected' : ''; ?>>其他订单</option>
    </select>
    <select name="pay_type">
        <option value="all"<?php echo $payType === 'all' ? ' selected' : ''; ?>>全部支付方式</option>
        <?php foreach ([1, 2, 11, 12, 21, 22, 41, 42, 55, 77, 88, 99, 100] as $pt): ?>
            <option value="<?php echo $pt; ?>"<?php echo (string) $pt === $payType ? ' selected' : ''; ?>><?php echo wishop_h(wishop_pay_type_label($pt)); ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="ws-btn ws-btn-primary ws-btn-s">筛选</button>
    <a class="ws-btn ws-btn-s" href="<?php echo wishop_h($baseUrl); ?>">重置</a>
</form>

<div data-ws-bulk-scope>
    <div class="ws-bulk-bar">
        <span>已选择 <strong data-ws-selected-count>0</strong> 笔可删除订单（已支付订单自动锁定勾选，防止账务损坏）</span>
        <div class="ws-bulk-actions">
            <button type="button" class="ws-btn ws-btn-danger ws-btn-s"
                    data-ws-bulk-btn
                    data-ws-url="<?php echo wishop_h($deleteUrl); ?>"
                    data-ws-confirm="确认批量删除所选未支付 / 失效订单？已支付订单将自动跳过保护。">批量删除未支付订单</button>
        </div>
    </div>

    <div class="ws-table-wrap">
        <table class="ws-table" style="min-width:1360px;">
            <thead>
                <tr>
                    <th style="width:32px;"><input type="checkbox" data-ws-check-all aria-label="全选"></th>
                    <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'id', 'ID', $orderby, $order); ?></th>
                    <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'uid', '用户', $orderby, $order); ?></th>
                    <th>订单类型</th>
                    <th>产品信息</th>
                    <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'order_price', '订单原价', $orderby, $order); ?></th>
                    <th>本地订单号</th>
                    <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'create_time', '创建时间', $orderby, $order); ?></th>
                    <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'pay_type', '支付方式', $orderby, $order); ?></th>
                    <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'pay_price', '实付金额', $orderby, $order); ?></th>
                    <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'pay_time', '支付时间', $orderby, $order); ?></th>
                    <th>第三方支付单号</th>
                    <th>推广人</th>
                    <th>佣金</th>
                    <th>支付状态 / 操作</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($items)): ?>
                <tr><td colspan="15"><p class="ws-empty">暂无符合条件的订单记录。</p></td></tr>
            <?php else: ?>
                <?php foreach ($items as $row): ?>
                    <?php
                    $id = (int) ($row['id'] ?? 0);
                    $uid = (int) ($row['uid'] ?? 0);
                    $cid = (int) ($row['cid'] ?? 0);
                    $oType = (int) ($row['order_type'] ?? 1);
                    $pStatus = (int) ($row['pay_status'] ?? 0);
                    $pType = (int) ($row['pay_type'] ?? 0);
                    $tradeNo = (string) ($row['order_trade_no'] ?? '');
                    $payTradeNo = (string) ($row['pay_trade_no'] ?? '');
                    $orderPrice = (float) ($row['order_price'] ?? 0);
                    $payPrice = (float) ($row['pay_price'] ?? 0);
                    $orderCoin = PriceService::convertAmount($orderPrice, 'coin');
                    $payCoin = PriceService::convertAmount($payPrice, 'coin');
                    $info = json_decode((string) ($row['order_info'] ?? ''), true);
                    if (!is_array($info)) {
                        $info = [];
                    }

                    // 用户显示
                    $uDisplay = $uid > 0
                        ? (string) (($row['screen_name'] ?? '') ?: ($row['user_name'] ?? ('UID ' . $uid)))
                        : '游客';

                    // 动态产品信息
                    $productHtml = '—';
                    if ($oType === 1) {
                        $pTitle = trim((string) ($row['post_title'] ?? ''));
                        $pUrl = $cid > 0 ? OrderService::getPostPermalink($cid) : '';
                        if ($pTitle !== '' && $pUrl !== '') {
                            $productHtml = '<a class="ws-ellipsis" style="max-width:190px;" href="' . wishop_h($pUrl) . '" target="_blank" rel="noopener" title="' . wishop_h($pTitle) . '">' . wishop_h($pTitle) . '</a>';
                        } else {
                            $productHtml = '<span class="ws-mono">CID #' . $cid . '</span>';
                        }
                    } elseif ($oType === 2) {
                        $productHtml = '<span>' . wishop_h($coinName) . '余额充值</span>';
                    } elseif ($oType === 3) {
                        $vipDay = (int) ($info['vip_day'] ?? 0);
                        $vipKey = ($vipDay === 9999) ? 'boosvip' : 'vip';
                        $gName = (string) ($vipGroups[$vipKey]['name'] ?? ($vipDay === 9999 ? '永久会员' : 'VIP会员'));
                        if ($vipDay > 0 && isset($vipPackages[$vipDay])) {
                            $pkgTitle = (string) ($vipPackages[$vipDay]['title'] ?? ($vipDay . '天'));
                            $productHtml = '<span>' . wishop_h($gName . ' - ' . $pkgTitle) . '</span>';
                        } elseif (!empty($info['vip_title'])) {
                            $productHtml = '<span>' . wishop_h($gName . ' - ' . $info['vip_title']) . '</span>';
                        } else {
                            $productHtml = '<span style="color:var(--ws-muted);">套餐(' . $vipDay . '天)已下架</span>';
                        }
                    } else {
                        $productHtml = wishop_h((string) ($info['title'] ?? '其他订单'));
                    }

                    $affUid = (int) ($row['aff_uid'] ?? 0);
                    $affRate = (float) ($row['aff_rate'] ?? 0);
                    $affMoney = $affUid > 0 ? round($payPrice * $affRate, 2) : 0.0;
                    $canDelete = ($pStatus !== 1);
                    ?>
                    <tr>
                        <td>
                            <input type="checkbox" class="ws-row-check" value="<?php echo $id; ?>"<?php echo $canDelete ? '' : ' disabled title="已支付订单禁止删除"'; ?>>
                        </td>
                        <td class="ws-mono">#<?php echo $id; ?></td>
                        <td>
                            <div class="ws-user-cell">
                                <img src="<?php echo wishop_h(wishop_avatar_svg($uDisplay, $uid)); ?>" alt="">
                                <div class="ws-user-cell-info">
                                    <b><?php echo wishop_h($uDisplay); ?></b>
                                    <small><?php echo $uid > 0 ? ('UID #' . $uid) : '免登录游客'; ?></small>
                                </div>
                            </div>
                        </td>
                        <td><span class="ws-badge"><?php echo wishop_h(wishop_order_type_label($oType)); ?></span></td>
                        <td><?php echo $productHtml; ?></td>
                        <td>
                            <div class="ws-price-dual">
                                <b>¥<?php echo number_format($orderPrice, 2); ?></b>
                                <small><?php echo number_format($orderCoin, 2) . ' ' . wishop_h($coinName); ?></small>
                            </div>
                        </td>
                        <td class="ws-mono ws-nowrap"><code><?php echo wishop_h($tradeNo); ?></code></td>
                        <td class="ws-nowrap"><?php echo wishop_h(wishop_dt($row['create_time'] ?? 0)); ?></td>
                        <td class="ws-nowrap"><?php echo wishop_h(wishop_pay_type_label($pType)); ?></td>
                        <td>
                            <div class="ws-price-dual">
                                <b>¥<?php echo number_format($payPrice, 2); ?></b>
                                <small><?php echo number_format($payCoin, 2) . ' ' . wishop_h($coinName); ?></small>
                            </div>
                        </td>
                        <td class="ws-nowrap"><?php echo wishop_h(wishop_dt($row['pay_time'] ?? 0)); ?></td>
                        <td class="ws-mono"><?php echo $payTradeNo !== '' ? '<code>' . wishop_h($payTradeNo) . '</code>' : '—'; ?></td>
                        <td class="ws-nowrap">
                            <?php if ($affUid > 0): ?>
                                <?php echo wishop_h(($row['aff_user_name'] ?? '用户') . ' (#' . $affUid . ')'); ?>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                        <td class="ws-nowrap">
                            <?php if ($affUid > 0): ?>
                                <strong>¥<?php echo number_format($affMoney, 2); ?></strong>
                                <small style="color:var(--ws-muted);">(<?php echo round($affRate * 100, 1); ?>%)</small>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                        <td class="ws-nowrap">
                            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                                <?php echo wishop_order_status_badge($pStatus); ?>
                                <?php if ($pStatus === 0): ?>
                                    <button type="button" class="ws-btn ws-btn-success ws-btn-xs"
                                            data-ws-ajax-btn
                                            data-ws-url="<?php echo wishop_h($repairUrl); ?>"
                                            data-ws-payload="<?php echo wishop_h(json_encode(['trade_no' => $tradeNo])); ?>"
                                            data-ws-confirm="<?php echo wishop_h('确认对订单 ' . $tradeNo . ' (实付 ¥' . number_format($payPrice, 2) . ') 执行手动补单？\n补单后将自动发放文章权限 / 余额入账 / VIP 续费及推广分佣！'); ?>">补单</button>
                                <?php endif; ?>
                                <?php if ($canDelete): ?>
                                    <button type="button" class="ws-btn ws-btn-danger ws-btn-xs"
                                            data-ws-ajax-btn
                                            data-ws-url="<?php echo wishop_h($deleteUrl); ?>"
                                            data-ws-payload="<?php echo wishop_h(json_encode(['ids' => [$id]])); ?>"
                                            data-ws-confirm="<?php echo wishop_h('确认删除未支付订单 #' . $id . '？'); ?>">删</button>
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

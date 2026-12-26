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
use TypechoPlugin\WiShop\Services\CdkService;
use TypechoPlugin\WiShop\Services\VipService;

Db::bootstrap();
Db::ensureTables();

$s = Db::settings();
$coinName = (string) ($s['shop_coin_name'] ?? '金币');
$vipPackages = class_exists('\\TypechoPlugin\\WiShop\\Services\\VipService') ? VipService::getPackages() : [];
$now = Db::now();

$view = strtolower(trim((string) $request->get('view', 'list')));
if (!in_array($view, ['list', 'add', 'export'], true)) {
    $view = 'list';
}

$baseUrl = \Utils\Helper::url('WiShop/panels/cdk.php');
$genUrl = $security->getIndex('/action/wishop?do=admin-cdk-generate');
$exportUrl = $security->getIndex('/action/wishop?do=admin-cdk-export');
$deleteUrl = $security->getIndex('/action/wishop?do=admin-cdk-delete');

// 列表视图查询
$items = [];
$total = 0;
$pages = 1;
$page = max(1, (int) $request->get('page', 1));
$search = trim((string) $request->get('s', ''));
$typeFilter = (string) $request->get('type', 'all');
$statusFilter = (string) $request->get('status', 'all');
$orderby = (string) $request->get('orderby', 'id');
$order = strtoupper((string) $request->get('order', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

if ($view === 'list') {
    $data = CdkService::listAdmin([
        's'       => $search,
        'type'    => $typeFilter,
        'status'  => $statusFilter,
        'orderby' => $orderby,
        'order'   => $order,
    ], $page, 20);
    $items = is_array($data['items'] ?? null) ? $data['items'] : [];
    $total = (int) ($data['total'] ?? 0);
    $pages = (int) ($data['pages'] ?? 1);
}

// 导出视图默认预加载当前有效卡密
$exportType = max(0, (int) $request->get('export_type', 1));
$exportLimit = max(1, min(2000, (int) $request->get('export_count', 100)));
$exportedCodes = [];
if ($view === 'export') {
    $exportedCodes = CdkService::exportUnused($exportType, $exportLimit);
}

$filterParams = [
    'view'    => 'list',
    's'       => $search !== '' ? $search : null,
    'type'    => $typeFilter !== 'all' ? $typeFilter : null,
    'status'  => $statusFilter !== 'all' ? $statusFilter : null,
    'orderby' => $orderby !== 'id' ? $orderby : null,
    'order'   => $order !== 'DESC' ? $order : null,
];

include __DIR__ . '/_top.php';
?>

<div class="ws-page-head">
    <div class="ws-page-head-text">
        <h2>卡券与优惠码管理</h2>
        <p>支持余额充值卡、VIP 兑换卡、注册邀请码与折扣优惠码 4 类卡密；已核销卡密受账务保护禁止删除。</p>
    </div>
    <div class="ws-head-actions">
        <div class="ws-seg" role="tablist">
            <a href="<?php echo wishop_h(wishop_build_url($baseUrl, ['view' => 'list'])); ?>" class="<?php echo $view === 'list' ? 'active' : ''; ?>">卡券列表</a>
            <a href="<?php echo wishop_h(wishop_build_url($baseUrl, ['view' => 'add'])); ?>" class="<?php echo $view === 'add' ? 'active' : ''; ?>">批量生成</a>
            <a href="<?php echo wishop_h(wishop_build_url($baseUrl, ['view' => 'export'])); ?>" class="<?php echo $view === 'export' ? 'active' : ''; ?>">批量导出</a>
        </div>
    </div>
</div>

<?php if ($view === 'list'): ?>
    <form method="get" action="<?php echo wishop_h($baseUrl); ?>" class="ws-filter-bar">
        <input type="hidden" name="panel" value="WiShop/panels/cdk.php">
        <input type="hidden" name="view" value="list">
        <input type="search" name="s" value="<?php echo wishop_h($search); ?>" placeholder="搜索卡券代码">
        <select name="type">
            <option value="all"<?php echo $typeFilter === 'all' ? ' selected' : ''; ?>>全部卡券类型</option>
            <option value="1"<?php echo $typeFilter === '1' ? ' selected' : ''; ?>>余额充值卡</option>
            <option value="2"<?php echo $typeFilter === '2' ? ' selected' : ''; ?>>VIP 兑换卡</option>
            <option value="3"<?php echo $typeFilter === '3' ? ' selected' : ''; ?>>注册邀请码</option>
            <option value="4"<?php echo $typeFilter === '4' ? ' selected' : ''; ?>>折扣优惠码</option>
        </select>
        <select name="status">
            <option value="all"<?php echo $statusFilter === 'all' ? ' selected' : ''; ?>>全部状态</option>
            <option value="0"<?php echo $statusFilter === '0' ? ' selected' : ''; ?>>未使用</option>
            <option value="1"<?php echo $statusFilter === '1' ? ' selected' : ''; ?>>已使用</option>
            <option value="-1"<?php echo $statusFilter === '-1' ? ' selected' : ''; ?>>已失效</option>
        </select>
        <button type="submit" class="ws-btn ws-btn-primary ws-btn-s">筛选</button>
        <a class="ws-btn ws-btn-s" href="<?php echo wishop_h(wishop_build_url($baseUrl, ['view' => 'list'])); ?>">重置</a>
    </form>

    <div data-ws-bulk-scope>
        <div class="ws-bulk-bar">
            <span>已选择 <strong data-ws-selected-count>0</strong> 张可删卡券（已使用卡券自动锁定防删）</span>
            <div class="ws-bulk-actions">
                <button type="button" class="ws-btn ws-btn-danger ws-btn-s"
                        data-ws-bulk-btn
                        data-ws-url="<?php echo wishop_h($deleteUrl); ?>"
                        data-ws-confirm="确认批量删除所选未使用/失效卡券？已核销卡密将自动跳过。">批量删除未用卡券</button>
            </div>
        </div>

        <div class="ws-table-wrap">
            <table class="ws-table">
                <thead>
                    <tr>
                        <th style="width:32px;"><input type="checkbox" data-ws-check-all aria-label="全选"></th>
                        <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'id', 'ID', $orderby, $order); ?></th>
                        <th>卡券代码</th>
                        <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'type', '卡券类型', $orderby, $order); ?></th>
                        <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'amount', '面额 (' . $coinName . ')', $orderby, $order); ?></th>
                        <th>卡券信息 / 规则</th>
                        <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'create_time', '创建时间', $orderby, $order); ?></th>
                        <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'expiry_time', '过期时间', $orderby, $order); ?></th>
                        <th>状态</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($items)): ?>
                    <tr><td colspan="10"><p class="ws-empty">暂无卡券记录，可点击右上角「批量生成」快速创建。</p></td></tr>
                <?php else: ?>
                    <?php foreach ($items as $row): ?>
                        <?php
                        $id = (int) ($row['id'] ?? 0);
                        $type = (int) ($row['type'] ?? 1);
                        $st = (int) ($row['status'] ?? 0);
                        $exp = (int) ($row['expiry_time'] ?? 0);
                        $isExpired = ($st === 0 && $exp > 0 && $now > $exp);
                        $code = (string) ($row['code'] ?? '');
                        $infoRaw = (string) ($row['info'] ?? '');

                        $infoText = '—';
                        if ($type === 2) {
                            $d = (int) $infoRaw;
                            $pkgName = isset($vipPackages[$d]) ? (string) $vipPackages[$d]['title'] : ($d === 9999 ? '永久会员' : ($d . ' 天 VIP'));
                            $infoText = $pkgName . ' (' . ($d === 9999 ? '永久' : ($d . '天')) . ')';
                        } elseif ($type === 4) {
                            $rule = json_decode($infoRaw, true);
                            if (is_array($rule)) {
                                $mode = (string) ($rule['mode'] ?? 'percent');
                                $val = (float) ($rule['value'] ?? 1);
                                $minC = (float) ($rule['min_order_coin'] ?? 0);
                                $used = (int) ($rule['used_count'] ?? 0);
                                $maxU = (int) ($rule['max_uses'] ?? 1);
                                $desc = $mode === 'fixed'
                                    ? ('立减 ' . $val . ' ' . $coinName)
                                    : (round($val * 10, 1) . ' 折');
                                $infoText = $desc . ($minC > 0 ? (' · 满' . $minC) : '') . ' · 已用 ' . $used . '/' . $maxU;
                            } else {
                                $infoText = $infoRaw ?: '折扣规则';
                            }
                        } elseif ($type === 3) {
                            $infoText = '注册邀请凭证';
                        } elseif ($type === 1) {
                            $infoText = '充值 ' . number_format((float) ($row['amount'] ?? 0), 2) . ' ' . $coinName;
                        }
                        ?>
                        <tr>
                            <td><input type="checkbox" class="ws-row-check" value="<?php echo $id; ?>"<?php echo $st === 1 ? ' disabled title="已使用卡密受保护不可删除"' : ''; ?>></td>
                            <td class="ws-mono">#<?php echo $id; ?></td>
                            <td class="ws-nowrap">
                                <code><?php echo wishop_h($code); ?></code>
                                <button type="button" class="ws-btn ws-btn-xs" data-ws-copy data-ws-copy-text="<?php echo wishop_h($code); ?>">复制</button>
                            </td>
                            <td><span class="ws-badge ws-badge-blue"><?php echo wishop_h(wishop_cdk_type_label($type)); ?></span></td>
                            <td class="ws-mono"><?php echo $type === 1 ? number_format((float) ($row['amount'] ?? 0), 2) : '—'; ?></td>
                            <td><?php echo wishop_h($infoText); ?></td>
                            <td class="ws-nowrap"><?php echo wishop_h(wishop_dt($row['create_time'] ?? 0)); ?></td>
                            <td class="ws-nowrap"><?php echo wishop_h(wishop_dt($exp)); ?></td>
                            <td class="ws-nowrap">
                                <?php if ($st === 1): ?>
                                    <span class="ws-badge ws-badge-green">已使用<?php echo !empty($row['used_uid']) ? (' (#' . (int) $row['used_uid'] . ')') : ''; ?></span>
                                <?php elseif ($st === -1 || $isExpired): ?>
                                    <span class="ws-badge ws-badge-red">已失效</span>
                                <?php else: ?>
                                    <span class="ws-badge ws-badge-blue">有效未用</span>
                                <?php endif; ?>
                            </td>
                            <td class="ws-nowrap">
                                <?php if ($st !== 1): ?>
                                    <button type="button" class="ws-btn ws-btn-danger ws-btn-xs"
                                            data-ws-ajax-btn
                                            data-ws-url="<?php echo wishop_h($deleteUrl); ?>"
                                            data-ws-payload="<?php echo wishop_h(json_encode(['ids' => [$id]])); ?>"
                                            data-ws-confirm="<?php echo wishop_h('确认删除卡券 ' . $code . '？'); ?>">删除</button>
                                <?php else: ?>
                                    <span class="ws-desc" style="margin:0;">受保护</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php wishop_render_pager($baseUrl, $filterParams, $page, $pages, $total); ?>
    </div>

<?php elseif ($view === 'add'): ?>
    <div class="ws-grid-2">
        <section class="ws-card">
            <div class="ws-card-head">
                <h3>批量生成卡券</h3>
            </div>
            <form method="post" action="<?php echo wishop_h($genUrl); ?>" id="wsCdkGenForm">
                <div class="ws-field" style="grid-template-columns:135px minmax(0,1fr);">
                    <div class="ws-label">卡券类型</div>
                    <div class="ws-ctrl">
                        <select name="type" data-ws-ctrl="type" id="wsCdkType">
                            <option value="1">1 · 余额充值卡（充值<?php echo wishop_h($coinName); ?>）</option>
                            <option value="2">2 · VIP 会员兑换卡</option>
                            <option value="3">3 · 注册邀请码</option>
                            <option value="4">4 · 折扣 / 立减优惠码</option>
                        </select>
                    </div>
                </div>

                <!-- Type 1: 余额 -->
                <div class="ws-field" style="grid-template-columns:135px minmax(0,1fr);" data-ws-dep="type=1">
                    <div class="ws-label">充值面额（<?php echo wishop_h($coinName); ?>）</div>
                    <div class="ws-ctrl">
                        <input type="number" name="amount" step="0.01" min="0.01" value="10">
                        <p class="ws-desc">每张余额充值卡核销后增加的<?php echo wishop_h($coinName); ?>数量。</p>
                    </div>
                </div>

                <!-- Type 2: VIP 套餐 -->
                <div class="ws-field" style="grid-template-columns:135px minmax(0,1fr);" data-ws-dep="type=2">
                    <div class="ws-label">关联 VIP 套餐</div>
                    <div class="ws-ctrl">
                        <select name="vip_day" id="wsCdkVipDay">
                            <?php foreach ($vipPackages as $d => $pkg): ?>
                                <option value="<?php echo (int) $d; ?>">
                                    <?php echo wishop_h($pkg['title'] ?? 'VIP'); ?>（<?php echo (int) $d === 9999 ? '永久会员' : ((int) $d . ' 天'); ?>）
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Type 4: 折扣优惠码动态规则 -->
                <div class="ws-field" style="grid-template-columns:135px minmax(0,1fr);" data-ws-dep="type=4">
                    <div class="ws-label">优惠模式与额度</div>
                    <div class="ws-ctrl ws-grid-2">
                        <div>
                            <label class="ws-sublabel">抵扣模式</label>
                            <select id="wsCouponMode">
                                <option value="percent">百分比折扣（如 0.8 = 8折）</option>
                                <option value="fixed">固定立减（单位：<?php echo wishop_h($coinName); ?>）</option>
                            </select>
                        </div>
                        <div>
                            <label class="ws-sublabel">折扣系数 / 立减金额</label>
                            <input type="number" step="0.01" min="0.01" id="wsCouponVal" value="0.8">
                        </div>
                        <div>
                            <label class="ws-sublabel">最低消费门槛（0=无门槛）</label>
                            <input type="number" step="0.01" min="0" id="wsCouponMin" value="0">
                        </div>
                        <div>
                            <label class="ws-sublabel">单码最大可用次数</label>
                            <input type="number" min="1" max="10000" id="wsCouponMaxUses" value="1">
                        </div>
                    </div>
                </div>

                <div class="ws-field" style="grid-template-columns:135px minmax(0,1fr);">
                    <div class="ws-label">卡密前缀（选填）</div>
                    <div class="ws-ctrl">
                        <input type="text" name="prefix" maxlength="8" placeholder="例如 VIP 或 CDK，仅限字母数字">
                    </div>
                </div>

                <div class="ws-field" style="grid-template-columns:135px minmax(0,1fr);">
                    <div class="ws-label">有效期 &amp; 生成数量</div>
                    <div class="ws-ctrl ws-grid-2">
                        <div>
                            <label class="ws-sublabel">有效期（天）</label>
                            <input type="number" name="expiry_day" min="1" max="3650" value="30">
                        </div>
                        <div>
                            <label class="ws-sublabel">生成数量（1 ~ 1000）</label>
                            <input type="number" name="count" min="1" max="1000" value="10">
                        </div>
                    </div>
                </div>

                <div class="ws-form-foot">
                    <button type="submit" class="ws-btn ws-btn-primary">立即批量生成</button>
                </div>
            </form>
        </section>

        <section class="ws-card">
            <div class="ws-card-head">
                <h3>本次生成结果</h3>
                <div class="ws-head-actions">
                    <button type="button" class="ws-btn ws-btn-xs" data-ws-copy="#wsGeneratedCodes">一键复制</button>
                    <button type="button" class="ws-btn ws-btn-xs" data-ws-download-txt="#wsGeneratedCodes" data-ws-filename="wishop-cdks-generated.txt">下载 .txt</button>
                </div>
            </div>
            <div class="ws-ctrl">
                <textarea id="wsGeneratedCodes" class="ws-mono" rows="15" readonly placeholder="提交左侧表单后，新生成的密码学随机卡密将显示在此处（每行一个）..."></textarea>
            </div>
        </section>
    </div>

    <script>
    (function () {
        var form = document.getElementById('wsCdkGenForm');
        if (!form) {
            return;
        }
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var fd = new FormData(form);
            var type = String(fd.get('type') || '1');
            if (type === '2') {
                var vipSel = document.getElementById('wsCdkVipDay');
                fd.set('info', vipSel ? String(vipSel.value) : '30');
                fd.set('amount', '0');
            } else if (type === '4') {
                var rule = {
                    mode: document.getElementById('wsCouponMode').value,
                    value: parseFloat(document.getElementById('wsCouponVal').value) || 0.8,
                    min_order_coin: parseFloat(document.getElementById('wsCouponMin').value) || 0,
                    max_uses: parseInt(document.getElementById('wsCouponMaxUses').value, 10) || 1,
                    used_count: 0
                };
                fd.set('info', JSON.stringify(rule));
                fd.set('amount', '0');
            } else if (type === '3') {
                fd.set('info', '');
                fd.set('amount', '0');
            }

            var btn = form.querySelector('button[type="submit"]');
            if (btn) { btn.classList.add('is-loading'); }
            window.WiShopAdmin.postForm(form.action, fd).then(function (res) {
                if (btn) { btn.classList.remove('is-loading'); }
                if (res && res.ok) {
                    window.WiShopAdmin.toast(res.msg || '卡券生成成功', 'success');
                    var codes = (res.data && Array.isArray(res.data.codes)) ? res.data.codes : [];
                    var box = document.getElementById('wsGeneratedCodes');
                    if (box) {
                        box.value = codes.join('\n');
                    }
                } else {
                    window.WiShopAdmin.toast((res && res.msg) || '生成失败', 'error');
                }
            }, function () {
                if (btn) { btn.classList.remove('is-loading'); }
                window.WiShopAdmin.toast('网络请求失败', 'error');
            });
        });
    })();
    </script>

<?php elseif ($view === 'export'): ?>
    <section class="ws-card">
        <div class="ws-card-head">
            <h3>批量导出有效未使用卡券</h3>
            <span class="ws-card-head-sub">仅查询 <code>status = 0 AND expiry_time &gt; NOW()</code> 的有效卡密，按最新生成倒序输出</span>
        </div>

        <form method="post" action="<?php echo wishop_h($exportUrl); ?>" id="wsCdkExportForm" class="ws-filter-bar" style="margin-bottom:14px;">
            <select name="type" id="wsExportType">
                <option value="0"<?php echo $exportType === 0 ? ' selected' : ''; ?>>全部类型</option>
                <option value="1"<?php echo $exportType === 1 ? ' selected' : ''; ?>>余额充值卡</option>
                <option value="2"<?php echo $exportType === 2 ? ' selected' : ''; ?>>VIP 兑换卡</option>
                <option value="3"<?php echo $exportType === 3 ? ' selected' : ''; ?>>注册邀请码</option>
                <option value="4"<?php echo $exportType === 4 ? ' selected' : ''; ?>>折扣优惠码</option>
            </select>
            <input type="number" name="count" id="wsExportCount" min="1" max="2000" value="<?php echo $exportLimit; ?>" style="width:130px;" placeholder="导出条数">
            <button type="submit" class="ws-btn ws-btn-primary ws-btn-s">查询提取</button>
            <button type="button" class="ws-btn ws-btn-s" data-ws-copy="#wsExportBox">一键复制全部</button>
            <button type="button" class="ws-btn ws-btn-s" data-ws-download-txt="#wsExportBox" data-ws-filename="wishop-cdks-export.txt">下载 .txt 文件</button>
        </form>

        <div class="ws-ctrl">
            <textarea id="wsExportBox" class="ws-mono" rows="16" readonly><?php echo wishop_h(implode("\n", $exportedCodes)); ?></textarea>
            <p class="ws-desc" id="wsExportSummary">当前共提取 <strong><?php echo count($exportedCodes); ?></strong> 条未使用且未过期卡密。</p>
        </div>
    </section>

    <script>
    (function () {
        var form = document.getElementById('wsCdkExportForm');
        if (!form) {
            return;
        }
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var fd = new FormData(form);
            window.WiShopAdmin.postForm(form.action, fd).then(function (res) {
                if (res && res.ok) {
                    var codes = (res.data && Array.isArray(res.data.codes)) ? res.data.codes : [];
                    document.getElementById('wsExportBox').value = codes.join('\n');
                    document.getElementById('wsExportSummary').innerHTML = '当前共提取 <strong>' + codes.length + '</strong> 条未使用且未过期卡密。';
                    window.WiShopAdmin.toast('已提取 ' + codes.length + ' 条有效卡密', 'success');
                } else {
                    window.WiShopAdmin.toast((res && res.msg) || '导出失败', 'error');
                }
            }, function () {
                window.WiShopAdmin.toast('网络请求失败', 'error');
            });
        });
    })();
    </script>
<?php endif; ?>

<?php include __DIR__ . '/_bottom.php'; ?>

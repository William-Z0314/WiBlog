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
use TypechoPlugin\WiShop\Services\PriceService;

Db::bootstrap();
Db::ensureTables();

$db = Db::db();
$s = Db::settings();
$coinName = (string) ($s['shop_coin_name'] ?? '金币');

// 分类下拉列表
$categories = $db->fetchAll(
    $db->select('mid', 'name', 'count')
        ->from('table.metas')
        ->where('type = ?', 'category')
        ->order('order', TypechoDb::SORT_ASC)
        ->order('mid', TypechoDb::SORT_ASC)
) ?: [];

$mid = max(0, (int) $request->get('mid', 0));
$keyword = trim((string) $request->get('s', ''));
$payFilter = (string) $request->get('pay_filter', 'all');
if (!in_array($payFilter, ['all', 'priced', 'paid_enabled', 'free'], true)) {
    $payFilter = 'all';
}
$orderby = (string) $request->get('orderby', 'cid');
if (!in_array($orderby, ['cid', 'title', 'created'], true)) {
    $orderby = 'cid';
}
$order = strtoupper((string) $request->get('order', 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
$page = max(1, (int) $request->get('page', 1));
$pageSize = 20;

// 构建筛选查询（严格参数化）
$p = $db->getPrefix();
$whereSql = ["c.type = 'post'", "c.status = 'publish'"];
$joins = [];

if ($mid > 0) {
    $joins[] = "INNER JOIN `{$p}relationships` r ON r.cid = c.cid AND r.mid = " . $mid;
}
if ($keyword !== '') {
    $like = Db::quote('%' . $keyword . '%');
    if (ctype_digit($keyword)) {
        $whereSql[] = "(c.cid = " . (int) $keyword . " OR c.title LIKE {$like})";
    } else {
        $whereSql[] = "c.title LIKE {$like}";
    }
}
if ($payFilter === 'priced') {
    $joins[] = "INNER JOIN `{$p}fields` fp ON fp.cid = c.cid AND fp.name = 'shop_price' AND fp.str_value <> ''";
} elseif ($payFilter === 'paid_enabled') {
    $joins[] = "INNER JOIN `{$p}fields` fs ON fs.cid = c.cid AND fs.name = 'shop_status' AND fs.str_value = '1'";
} elseif ($payFilter === 'free') {
    $joins[] = "INNER JOIN `{$p}fields` ff ON ff.cid = c.cid AND ff.name = 'shop_price' AND (ff.str_value = '0' OR ff.str_value = '0.00')";
}

$joinClause = implode(' ', $joins);
$whereClause = implode(' AND ', $whereSql);

$cntStmt = $db->query("SELECT COUNT(DISTINCT c.cid) AS cnt FROM `{$p}contents` c {$joinClause} WHERE {$whereClause}", TypechoDb::READ, TypechoDb::SELECT);
$cntRow = $cntStmt ? $cntStmt->fetch(\PDO::FETCH_ASSOC) : null;
$total = (int) ($cntRow['cnt'] ?? 0);
$pages = max(1, (int) ceil($total / $pageSize));
$page = min($page, $pages);
$offset = ($page - 1) * $pageSize;

$orderColMap = ['cid' => 'c.cid', 'title' => 'c.title', 'created' => 'c.created'];
$orderCol = $orderColMap[$orderby];

$listSql = "SELECT DISTINCT c.cid, c.title, c.slug, c.created FROM `{$p}contents` c {$joinClause} WHERE {$whereClause} ORDER BY {$orderCol} {$order} LIMIT {$offset}, {$pageSize}";
$listStmt = $db->query($listSql, TypechoDb::READ, TypechoDb::SELECT);
$posts = $listStmt ? ($listStmt->fetchAll(\PDO::FETCH_ASSOC) ?: []) : [];

$cids = [];
foreach ($posts as $row) {
    $cids[] = (int) $row['cid'];
}
if (!empty($cids)) {
    PriceService::prefetchPostFields($cids);
}

// 批量查文章分类名称
$postCatMap = [];
if (!empty($cids)) {
    $catRelRows = $db->fetchAll(
        $db->select('table.relationships.cid', 'table.metas.name')
            ->from('table.relationships')
            ->join('table.metas', 'table.metas.mid = table.relationships.mid')
            ->where('table.relationships.cid IN ?', $cids)
            ->where('table.metas.type = ?', 'category')
    ) ?: [];
    foreach ($catRelRows as $cr) {
        $postCatMap[(int) $cr['cid']][] = (string) $cr['name'];
    }
}

$baseUrl = \Utils\Helper::url('WiShop/panels/batch.php');
$bulkEditUrl = $security->getIndex('/action/wishop?do=admin-bulk-edit');
$filterParams = [
    'mid'        => $mid > 0 ? $mid : null,
    's'          => $keyword !== '' ? $keyword : null,
    'pay_filter' => $payFilter !== 'all' ? $payFilter : null,
    'orderby'    => $orderby !== 'cid' ? $orderby : null,
    'order'      => $order !== 'DESC' ? $order : null,
];

include __DIR__ . '/_top.php';
?>

<div class="ws-page-head">
    <div class="ws-page-head-text">
        <h2>文章价格与权限批量修改</h2>
        <p>按分类或关键词筛选文章，通过下方三态工具栏批量更新售价、VIP 折扣与下载开关（留空或“不修改”的字段将被跳过，绝不误覆盖）。</p>
    </div>
</div>

<!-- 筛选栏 -->
<form method="get" action="<?php echo wishop_h($baseUrl); ?>" class="ws-filter-bar">
    <input type="hidden" name="panel" value="WiShop/panels/batch.php">
    <input type="search" name="s" value="<?php echo wishop_h($keyword); ?>" placeholder="搜索文章标题或 CID">
    <select name="mid">
        <option value="0">全部分类</option>
        <?php foreach ($categories as $cat): ?>
            <option value="<?php echo (int) $cat['mid']; ?>"<?php echo $mid === (int) $cat['mid'] ? ' selected' : ''; ?>>
                <?php echo wishop_h($cat['name']); ?> (<?php echo (int) $cat['count']; ?>)
            </option>
        <?php endforeach; ?>
    </select>
    <select name="pay_filter">
        <option value="all"<?php echo $payFilter === 'all' ? ' selected' : ''; ?>>全部付费状态</option>
        <option value="priced"<?php echo $payFilter === 'priced' ? ' selected' : ''; ?>>已设售价文章</option>
        <option value="paid_enabled"<?php echo $payFilter === 'paid_enabled' ? ' selected' : ''; ?>>已开启付费下载</option>
        <option value="free"<?php echo $payFilter === 'free' ? ' selected' : ''; ?>>免费资源 (售价=0)</option>
    </select>
    <button type="submit" class="ws-btn ws-btn-primary ws-btn-s">筛选</button>
    <a class="ws-btn ws-btn-s" href="<?php echo wishop_h($baseUrl); ?>">重置</a>
</form>

<div data-ws-bulk-scope>
    <!-- 顶部批量修改三态工具栏 -->
    <div class="ws-batch-toolbar" id="wsBatchToolbar">
        <div class="ws-ctrl">
            <label class="ws-sublabel">批量售价（<?php echo wishop_h($coinName); ?> · 留空跳过）</label>
            <input type="number" step="0.01" min="0" id="wsBulkPrice" placeholder="留空不改，0=免费">
        </div>
        <div class="ws-ctrl">
            <label class="ws-sublabel">VIP 折扣（0~1 · 留空跳过）</label>
            <input type="number" step="0.01" min="0" max="1" id="wsBulkVipRate" placeholder="0免费 / 0.5五折 / 1原价">
        </div>
        <div class="ws-ctrl">
            <label class="ws-sublabel">永久 VIP 免费</label>
            <select id="wsBulkBoosFree">
                <option value="">— 不修改 —</option>
                <option value="1">开启（永久会员免费）</option>
                <option value="0">关闭</option>
            </select>
        </div>
        <div class="ws-ctrl">
            <label class="ws-sublabel">禁止普通用户购买</label>
            <select id="wsBulkCloseNoVip">
                <option value="">— 不修改 —</option>
                <option value="1">开启（仅 VIP 可购）</option>
                <option value="0">关闭（允许普通购）</option>
            </select>
        </div>
        <div class="ws-ctrl">
            <label class="ws-sublabel">付费下载模块开关</label>
            <select id="wsBulkShopStatus">
                <option value="">— 不修改 —</option>
                <option value="1">开启付费下载模块</option>
                <option value="0">关闭付费下载模块</option>
            </select>
        </div>
        <div class="ws-batch-actions">
            <span class="ws-desc" style="margin:0;">
                已勾选 <strong data-ws-selected-count>0</strong> 篇文章
                <?php if ($mid > 0): ?> · 当前分类筛选 CID 范围：分类 #<?php echo $mid; ?><?php endif; ?>
            </span>
            <div class="ws-bulk-actions">
                <button type="button" class="ws-btn ws-btn-primary ws-btn-s" id="wsBtnEditSelected">修改选中文章</button>
                <button type="button" class="ws-btn ws-btn-warn ws-btn-s" id="wsBtnEditAll">
                    <?php echo $mid > 0 ? '修改当前分类全部文章' : '修改全站已有价格文章'; ?>
                </button>
            </div>
        </div>
    </div>

    <!-- 文章表格 -->
    <div class="ws-table-wrap">
        <table class="ws-table">
            <thead>
                <tr>
                    <th style="width:36px;"><input type="checkbox" data-ws-check-all aria-label="全选"></th>
                    <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'cid', '文章 ID', $orderby, $order); ?></th>
                    <th><?php echo wishop_sort_link($baseUrl, $filterParams, 'title', '文章标题', $orderby, $order); ?></th>
                    <th>分类</th>
                    <th>售价（<?php echo wishop_h($coinName); ?>）</th>
                    <th>VIP 折扣</th>
                    <th>永久 VIP 免费</th>
                    <th>禁普通用户购</th>
                    <th>付费下载</th>
                    <th>已售</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($posts)): ?>
                <tr><td colspan="10"><p class="ws-empty">当前筛选条件下没有匹配的文章。</p></td></tr>
            <?php else: ?>
                <?php foreach ($posts as $post): ?>
                    <?php
                    $cid = (int) $post['cid'];
                    $f = PriceService::getPostShopFields($cid);
                    $cats = isset($postCatMap[$cid]) ? implode(' / ', $postCatMap[$cid]) : '未分类';
                    $editUrl = \Utils\Helper::url('write-post.php?cid=' . $cid);
                    ?>
                    <tr>
                        <td><input type="checkbox" class="ws-row-check" value="<?php echo $cid; ?>"></td>
                        <td class="ws-mono">#<?php echo $cid; ?></td>
                        <td>
                            <a href="<?php echo wishop_h($editUrl); ?>" target="_blank" rel="noopener" class="ws-ellipsis" style="max-width:280px;" title="<?php echo wishop_h($post['title']); ?>">
                                <?php echo wishop_h($post['title']); ?>
                            </a>
                        </td>
                        <td><span class="ws-badge"><?php echo wishop_h($cats); ?></span></td>
                        <td class="ws-mono">
                            <?php if ($f['has_price']): ?>
                                <strong><?php echo number_format((float) $f['shop_price'], 2); ?></strong>
                            <?php else: ?>
                                <span style="color:var(--ws-muted);">未设定</span>
                            <?php endif; ?>
                        </td>
                        <td class="ws-mono">
                            <?php if (!$f['has_price']): ?>
                                —
                            <?php elseif ((float) $f['shop_vip_rate'] <= 0): ?>
                                <span class="ws-badge ws-badge-green">免费 (0)</span>
                            <?php elseif ((float) $f['shop_vip_rate'] < 1): ?>
                                <span class="ws-badge ws-badge-blue"><?php echo wishop_h(round((float) $f['shop_vip_rate'] * 10, 1)); ?> 折 (<?php echo wishop_h($f['shop_vip_rate']); ?>)</span>
                            <?php else: ?>
                                原价 (1)
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php echo !empty($f['shop_boosvip_free'])
                                ? '<span class="ws-badge ws-badge-green">是</span>'
                                : '<span class="ws-badge">否</span>'; ?>
                        </td>
                        <td>
                            <?php echo !empty($f['shop_close_novip_pay'])
                                ? '<span class="ws-badge ws-badge-warn">禁普通购</span>'
                                : '<span class="ws-badge">允许</span>'; ?>
                        </td>
                        <td>
                            <?php echo !empty($f['shop_status'])
                                ? '<span class="ws-badge ws-badge-green">开启</span>'
                                : '<span class="ws-badge">关闭</span>'; ?>
                        </td>
                        <td class="ws-mono"><?php echo (int) ($f['shop_paynum'] ?? 0); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php wishop_render_pager($baseUrl, $filterParams, $page, $pages, $total); ?>
</div>

<script>
(function () {
    var bulkUrl = <?php echo json_encode($bulkEditUrl); ?>;
    var currentMid = <?php echo (int) $mid; ?>;

    function collectFields() {
        var data = {
            shop_price: (document.getElementById('wsBulkPrice').value || '').trim(),
            shop_vip_rate: (document.getElementById('wsBulkVipRate').value || '').trim(),
            shop_boosvip_free: document.getElementById('wsBulkBoosFree').value,
            shop_close_novip_pay: document.getElementById('wsBulkCloseNoVip').value,
            shop_status: document.getElementById('wsBulkShopStatus').value
        };
        var hasAny = false;
        Object.keys(data).forEach(function (k) {
            if (data[k] !== '') {
                hasAny = true;
            }
        });
        return { fields: data, hasAny: hasAny };
    }

    function runBulk(scope) {
        var collected = collectFields();
        if (!collected.hasAny) {
            window.WiShopAdmin.toast('请至少填写或选择一个要修改的字段', 'warn');
            return;
        }
        var cids = [];
        if (scope === 'cb') {
            document.querySelectorAll('.ws-row-check:checked').forEach(function (cb) {
                cids.push(cb.value);
            });
            if (!cids.length) {
                window.WiShopAdmin.toast('请先勾选需要修改的文章', 'warn');
                return;
            }
        }
        var msg = scope === 'cb'
            ? ('确认批量修改已选中的 ' + cids.length + ' 篇文章的商城字段？')
            : (currentMid > 0
                ? '确认批量修改当前分类 (MID=' + currentMid + ') 下的全部文章？此操作不可撤销。'
                : '确认批量修改全站已有价格配置的文章？此操作范围较大，请谨慎确认。');

        window.WiShopAdmin.confirm(msg, '批量修改确认').then(function (ok) {
            if (!ok) {
                return;
            }
            var fd = new FormData();
            fd.append('scope', scope);
            fd.append('mid', String(currentMid));
            cids.forEach(function (id) {
                fd.append('cids[]', id);
            });
            Object.keys(collected.fields).forEach(function (k) {
                if (collected.fields[k] !== '') {
                    fd.append(k, collected.fields[k]);
                }
            });
            window.WiShopAdmin.postForm(bulkUrl, fd).then(function (res) {
                if (res && res.ok) {
                    window.WiShopAdmin.toast(res.msg || '批量修改完成', 'success');
                    setTimeout(function () { window.location.reload(); }, 700);
                } else {
                    window.WiShopAdmin.toast((res && res.msg) || '批量修改失败', 'error');
                }
            }, function () {
                window.WiShopAdmin.toast('网络请求失败', 'error');
            });
        });
    }

    var btnSel = document.getElementById('wsBtnEditSelected');
    var btnAll = document.getElementById('wsBtnEditAll');
    if (btnSel) {
        btnSel.addEventListener('click', function () { runBulk('cb'); });
    }
    if (btnAll) {
        btnAll.addEventListener('click', function () { runBulk('all'); });
    }
})();
</script>

<?php include __DIR__ . '/_bottom.php'; ?>

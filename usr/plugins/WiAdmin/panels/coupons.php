<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

require_once dirname(__DIR__) . '/services/CouponService.php';

use TypechoPlugin\WiAdmin\Services\CouponService;

$action = (string) $request->get('action', '');
$filter = (string) $request->get('status', 'all');
$allCoupons = CouponService::listAll(false, false);
$summary = CouponService::summary($allCoupons);

$editing = null;
if ($action === 'edit') {
    $editing = CouponService::find((int) $request->get('id', 0));
}
$showForm = $action === 'new' || $editing !== null;

$defaults = [
    'id'             => 0,
    'merchant'       => '',
    'title'          => '',
    'code'           => '',
    'discount_label' => '',
    'description'    => '',
    'aff_url'        => '',
    'badge'          => '',
    'expires_at'     => 0,
    'sort'           => 10,
    'enabled'        => 1,
];
$c = $editing !== null ? array_merge($defaults, $editing) : $defaults;
$expiresDateVal = (int) $c['expires_at'] > 0 ? date('Y-m-d', (int) $c['expires_at']) : '';

// 按状态筛选列表
$coupons = [];
foreach ($allCoupons as $row) {
    $info = $row['status_info'];
    if ($filter === 'active' && (!$info['enabled'] || $info['is_expired'])) {
        continue;
    }
    if ($filter === 'expired' && !$info['is_expired']) {
        continue;
    }
    if ($filter === 'disabled' && $info['enabled']) {
        continue;
    }
    $coupons[] = $row;
}

$panelUrl = \Utils\Helper::url('WiAdmin/panels/coupons.php');

include __DIR__ . '/_top.php';
?>

<style>
.wi-coupon-stats{grid-template-columns:repeat(4,minmax(0,1fr))}
.wi-coupon-filter{display:inline-flex;align-items:center;gap:6px;margin-left:auto}
.wi-coupon-filter a{padding:4px 10px;border-radius:6px;border:1px solid var(--wi-border);background:#fff;color:var(--wi-muted);font-size:12px;text-decoration:none}
.wi-coupon-filter a:hover{border-color:var(--wi-primary);color:var(--wi-primary)}
.wi-coupon-filter a.active{background:var(--wi-primary);border-color:var(--wi-primary);color:#fff;font-weight:600}
.wi-coupon-sc{display:inline-flex;align-items:center;gap:6px}
.wi-coupon-sc-btn{padding:2px 7px;border-radius:5px;border:1px solid var(--wi-border);background:#fff;color:var(--wi-text);font-size:11px;cursor:pointer;line-height:1.5}
.wi-coupon-sc-btn:hover{border-color:var(--wi-primary);color:var(--wi-primary)}
.wi-coupon-sc-btn.is-copied{background:var(--wi-green);border-color:var(--wi-green);color:#fff}
.wi-coupon-meta-sub{display:block;font-size:11px;color:var(--wi-muted);margin-top:2px}
@media (max-width:900px){.wi-coupon-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.wi-coupon-filter{margin-left:0}}
</style>

<div class="wi-stats wi-coupon-stats">
    <a class="wi-stat" href="<?php echo wiadmin_h($panelUrl . '&status=active'); ?>">
        <span class="wi-stat-label">启用中</span>
        <strong><?php echo (int) $summary['active']; ?></strong>
        <small>共 <?php echo (int) $summary['total']; ?> 条 · 停用 <?php echo (int) $summary['disabled']; ?> 条</small>
    </a>
    <a class="wi-stat" href="<?php echo wiadmin_h($panelUrl . '&status=expired'); ?>">
        <span class="wi-stat-label">已过期</span>
        <strong><?php echo (int) $summary['expired']; ?></strong>
        <small>超过有效期自动标记</small>
    </a>
    <div class="wi-stat">
        <span class="wi-stat-label">累计复制</span>
        <strong><?php echo number_format((int) $summary['total_copies']); ?></strong>
        <small>首页与文章内短代码</small>
    </div>
    <div class="wi-stat">
        <span class="wi-stat-label">累计直达</span>
        <strong><?php echo number_format((int) $summary['total_clicks']); ?></strong>
        <small>返利链接跳转点击</small>
    </div>
</div>

<div class="wi-toolbar">
    <a class="wi-btn wi-btn-primary" href="<?php echo wiadmin_h($panelUrl . '&action=new'); ?>">新增优惠码</a>
    <form method="post" action="<?php $security->index('/action/wiadmin?do=coupon-save'); ?>" style="display:inline-flex;margin:0;">
        <input type="hidden" name="op" value="migrate">
        <button
            type="submit"
            class="wi-btn"
            data-confirm="将从旧版主题配置（coupons 字段）导入未存在的优惠码（已存在的会自动跳过），确认继续？"
        >从旧主题配置一键导入</button>
    </form>
    <div class="wi-coupon-filter" role="navigation" aria-label="状态筛选">
        <a href="<?php echo wiadmin_h($panelUrl . '&status=all'); ?>"<?php echo $filter === 'all' ? ' class="active"' : ''; ?>>全部 (<?php echo (int) $summary['total']; ?>)</a>
        <a href="<?php echo wiadmin_h($panelUrl . '&status=active'); ?>"<?php echo $filter === 'active' ? ' class="active"' : ''; ?>>进行中 (<?php echo (int) $summary['active']; ?>)</a>
        <a href="<?php echo wiadmin_h($panelUrl . '&status=expired'); ?>"<?php echo $filter === 'expired' ? ' class="active"' : ''; ?>>已过期 (<?php echo (int) $summary['expired']; ?>)</a>
        <a href="<?php echo wiadmin_h($panelUrl . '&status=disabled'); ?>"<?php echo $filter === 'disabled' ? ' class="active"' : ''; ?>>已停用 (<?php echo (int) $summary['disabled']; ?>)</a>
    </div>
</div>
<p class="wi-subtitle">结构化优惠码将自动展示在首页优惠区（表为空时自动回退旧版主题配置），亦可通过 <code>[wi-coupon id="ID"]</code> 嵌入任意测评文章并统计复制与直达点击。</p>

<?php if ($showForm): ?>
<section class="wi-card wi-form-card">
    <div class="wi-card-head">
        <h3><?php echo (int) $c['id'] > 0 ? '编辑优惠码 #' . (int) $c['id'] : '新增优惠码'; ?></h3>
        <a href="<?php echo wiadmin_h($panelUrl); ?>">返回列表</a>
    </div>
    <form method="post" action="<?php $security->index('/action/wiadmin?do=coupon-save'); ?>" class="wi-form">
        <input type="hidden" name="id" value="<?php echo (int) $c['id']; ?>">

        <div class="wi-form-grid">
            <div class="wi-form-row">
                <label for="wi-cpn-merchant">商家名称</label>
                <input type="text" id="wi-cpn-merchant" name="merchant" class="text" maxlength="80" value="<?php echo wiadmin_h($c['merchant']); ?>" placeholder="如：示例商家">
            </div>
            <div class="wi-form-row">
                <label for="wi-cpn-title">活动标题 <em>*</em></label>
                <input type="text" id="wi-cpn-title" name="title" class="text" maxlength="120" required value="<?php echo wiadmin_h($c['title']); ?>" placeholder="如：新用户首购立减 30 元">
            </div>
            <div class="wi-form-row">
                <label for="wi-cpn-code">优惠码</label>
                <input type="text" id="wi-cpn-code" name="code" class="text" maxlength="80" value="<?php echo wiadmin_h($c['code']); ?>" placeholder="如：SAVE20（可留空仅用直达）">
            </div>
        </div>

        <div class="wi-form-grid">
            <div class="wi-form-row">
                <label for="wi-cpn-discount">折扣标签</label>
                <input type="text" id="wi-cpn-discount" name="discount_label" class="text" maxlength="60" value="<?php echo wiadmin_h($c['discount_label']); ?>" placeholder="如：85折 / 立减30元 / 9折">
            </div>
            <div class="wi-form-row">
                <label for="wi-cpn-badge">角标</label>
                <input type="text" id="wi-cpn-badge" name="badge" class="text" maxlength="40" value="<?php echo wiadmin_h($c['badge']); ?>" placeholder="如：独家 / 热推 / 限时">
            </div>
            <div class="wi-form-row">
                <label for="wi-cpn-expires">有效期至（留空为长期有效）</label>
                <input type="date" id="wi-cpn-expires" name="expires_at" class="text" value="<?php echo wiadmin_h($expiresDateVal); ?>">
            </div>
        </div>

        <div class="wi-form-row">
            <label for="wi-cpn-aff">返利 / 活动直达链接</label>
            <input type="text" id="wi-cpn-aff" name="aff_url" class="text" maxlength="500" value="<?php echo wiadmin_h($c['aff_url']); ?>" placeholder="支持 https://... 或站内返利短链 /go/example">
            <p class="wi-help">填写后前台卡片会展示「去使用 ↗」直达按钮，并自动添加 nofollow 与统计点击量。</p>
        </div>

        <div class="wi-form-row">
            <label for="wi-cpn-desc">使用说明</label>
            <textarea id="wi-cpn-desc" name="description" class="text" rows="2" maxlength="255" placeholder="简要说明适用套餐、续费规则或领取条件"><?php echo wiadmin_h($c['description']); ?></textarea>
        </div>

        <div class="wi-form-grid">
            <div class="wi-form-row">
                <label for="wi-cpn-sort">排序（越小越靠前）</label>
                <input type="number" id="wi-cpn-sort" name="sort" class="text" value="<?php echo (int) $c['sort']; ?>">
            </div>
            <div class="wi-form-row">
                <label>启用状态</label>
                <label class="wi-check"><input type="checkbox" name="enabled" value="1"<?php echo !empty($c['enabled']) ? ' checked' : ''; ?>> 在前台展示并允许短代码引用</label>
            </div>
        </div>

        <div class="wi-form-actions">
            <button type="submit" class="btn primary"><?php echo (int) $c['id'] > 0 ? '保存修改' : '创建优惠码'; ?></button>
            <a class="btn" href="<?php echo wiadmin_h($panelUrl); ?>">取消</a>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="wi-card">
    <div class="wi-card-head">
        <h3>优惠码列表（<?php echo count($coupons); ?>）</h3>
    </div>
    <?php if (empty($coupons)): ?>
        <p class="wi-empty">当前暂无优惠码记录，可点击上方「新增优惠码」或「从旧主题配置一键导入」快速开始。</p>
    <?php else: ?>
        <table class="wi-table">
            <thead>
            <tr>
                <th>商家 / 活动说明</th>
                <th>优惠码 / 折扣</th>
                <th>有效期状态</th>
                <th>复制 / 直达</th>
                <th>文内短代码</th>
                <th>排序</th>
                <th>操作</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($coupons as $row): ?>
                <?php
                $info = $row['status_info'];
                $shortcode = '[wi-coupon id="' . (int) $row['id'] . '"]';
                $expText = (int) $row['expires_at'] > 0 ? ('截止 ' . date('Y-m-d', (int) $row['expires_at'])) : '长期有效';
                ?>
                <tr>
                    <td>
                        <?php if ($row['merchant'] !== ''): ?>
                            <?php echo wiadmin_badge((string) $row['merchant'], 'default'); ?>
                        <?php endif; ?>
                        <strong><?php echo wiadmin_h($row['title'] !== '' ? $row['title'] : '未命名优惠'); ?></strong>
                        <?php if ($row['badge'] !== ''): ?>
                            <?php echo wiadmin_badge((string) $row['badge'], 'orange'); ?>
                        <?php endif; ?>
                        <?php if ($row['description'] !== ''): ?>
                            <span class="wi-coupon-meta-sub wi-ellipsis" title="<?php echo wiadmin_h($row['description']); ?>"><?php echo wiadmin_h($row['description']); ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($row['code'] !== ''): ?>
                            <code><?php echo wiadmin_h($row['code']); ?></code>
                        <?php else: ?>
                            <span class="wi-muted">免码直达</span>
                        <?php endif; ?>
                        <?php if ($row['discount_label'] !== ''): ?>
                            <span class="wi-coupon-meta-sub"><?php echo wiadmin_badge((string) $row['discount_label'], 'orange'); ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php echo wiadmin_badge((string) $info['label'], (string) $info['tone']); ?>
                        <span class="wi-coupon-meta-sub"><?php echo wiadmin_h($expText); ?></span>
                    </td>
                    <td>
                        <strong><?php echo number_format((int) $row['copy_count']); ?></strong>
                        <span class="wi-muted">/</span>
                        <strong><?php echo number_format((int) $row['click_count']); ?></strong>
                        <?php if ($row['aff_url'] !== ''): ?>
                            <span class="wi-coupon-meta-sub wi-ellipsis" title="<?php echo wiadmin_h($row['aff_url']); ?>"><?php echo wiadmin_h($row['aff_url']); ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="wi-coupon-sc">
                            <code><?php echo wiadmin_h($shortcode); ?></code>
                            <button type="button" class="wi-coupon-sc-btn" data-copy-sc="<?php echo wiadmin_h($shortcode); ?>">复制</button>
                        </div>
                    </td>
                    <td><?php echo (int) $row['sort']; ?></td>
                    <td class="wi-actions">
                        <a href="<?php echo wiadmin_h($panelUrl . '&action=edit&id=' . (int) $row['id']); ?>">编辑</a>
                        <a href="<?php $security->index('/action/wiadmin?do=coupon-toggle&id=' . (int) $row['id']); ?>"><?php echo !empty($row['enabled']) ? '停用' : '启用'; ?></a>
                        <a class="wi-danger" data-confirm="确认删除优惠码“<?php echo wiadmin_h($row['title']); ?>”？" href="<?php $security->index('/action/wiadmin?do=coupon-delete&id=' . (int) $row['id']); ?>">删除</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<script>
(function () {
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-copy-sc]');
        if (!btn) return;
        var text = btn.getAttribute('data-copy-sc') || '';
        if (!text) return;
        var done = function () {
            var old = btn.textContent;
            btn.textContent = '已复制';
            btn.classList.add('is-copied');
            setTimeout(function () {
                btn.textContent = old;
                btn.classList.remove('is-copied');
            }, 1400);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(done, function () {
                var ta = document.createElement('textarea');
                ta.value = text;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                try { document.execCommand('copy'); } catch (err) {}
                document.body.removeChild(ta);
                done();
            });
        } else {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            try { document.execCommand('copy'); } catch (err) {}
            document.body.removeChild(ta);
            done();
        }
    });
})();
</script>

<?php include __DIR__ . '/_bottom.php'; ?>

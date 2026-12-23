<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

use TypechoPlugin\WiAdmin\Db;
use TypechoPlugin\WiAdmin\Services\ShortlinkService;

require_once dirname(__DIR__) . '/services/ShortlinkService.php';

$action = (string) $request->get('action', '');
$editing = null;
if ($action === 'edit') {
    $editing = Db::shortlink((int) $request->get('id', 0));
}
$showForm = $action === 'new' || $editing !== null;

$defaults = [
    'id'         => 0,
    'slug'       => '',
    'target_url' => '',
    'title'      => '',
    'merchant'   => '',
    'mode'       => 'redirect',
    'clicks'     => 0,
    'enabled'    => 1,
];
$item = $editing !== null ? array_merge($defaults, $editing) : $defaults;

$summary = ShortlinkService::listWithStats();
$links = $summary['items'];

$filterLinkId = max(0, (int) $request->get('hits', 0));
$filterLink = $filterLinkId > 0 ? Db::shortlink($filterLinkId) : null;
$topReferers = ShortlinkService::topReferers($filterLink ? $filterLinkId : 0, 10);
$recentHits = ShortlinkService::recentHits($filterLink ? $filterLinkId : 0, 20);
$goPrefix = rtrim((string) $options->index, '/') . '/go/';

include __DIR__ . '/_top.php';
?>

<div class="wi-stats" style="grid-template-columns:repeat(4,minmax(0,1fr));">
    <div class="wi-stat">
        <span class="wi-stat-label">短链总数</span>
        <strong><?php echo (int) $summary['total']; ?></strong>
        <small>全部已配置短址</small>
    </div>
    <div class="wi-stat">
        <span class="wi-stat-label">启用中</span>
        <strong><?php echo (int) $summary['enabled_count']; ?></strong>
        <small>停用 <?php echo max(0, (int) $summary['total'] - (int) $summary['enabled_count']); ?> 条</small>
    </div>
    <div class="wi-stat">
        <span class="wi-stat-label">累计点击</span>
        <strong><?php echo (int) $summary['total_clicks']; ?></strong>
        <small>总跳转次数</small>
    </div>
    <div class="wi-stat">
        <span class="wi-stat-label">近 7 天点击</span>
        <strong><?php echo (int) $summary['clicks_7d']; ?></strong>
        <small>点击流水汇总</small>
    </div>
</div>

<div class="wi-toolbar">
    <a class="wi-btn wi-btn-primary" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/shortlinks.php') . '&action=new'); ?>">新增短链</a>
    <?php if ($filterLink): ?>
        <a class="wi-btn" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/shortlinks.php')); ?>">查看全部来源统计</a>
    <?php endif; ?>
    <span class="wi-toolbar-tip">支持通过 <code>/go/&lt;slug&gt;</code> 统一管理返利与外链跳转（自动附加 <code>X-Robots-Tag: noindex, nofollow</code>），可按单条选择 302 直跳或 3 秒安全中转页。</span>
</div>

<?php if ($showForm): ?>
<section class="wi-card wi-form-card">
    <div class="wi-card-head">
        <h3><?php echo (int) $item['id'] > 0 ? '编辑返利短链' : '新增返利短链'; ?></h3>
        <a href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/shortlinks.php')); ?>">返回列表</a>
    </div>
    <form method="post" action="<?php $security->index('/action/wiadmin?do=shortlink-save'); ?>" class="wi-form">
        <input type="hidden" name="id" value="<?php echo (int) $item['id']; ?>">
        <div class="wi-form-grid">
            <div class="wi-form-row">
                <label for="wi-sl-slug">短链标识（slug）<em>*</em></label>
                <input type="text" id="wi-sl-slug" name="slug" class="text" maxlength="80" required pattern="[a-zA-Z0-9_\-]{1,80}" value="<?php echo wiadmin_h($item['slug']); ?>" placeholder="例如：cloud-hk">
                <p class="wi-help">访问地址：<code><?php echo wiadmin_h($goPrefix); ?>&lt;slug&gt;</code></p>
            </div>
            <div class="wi-form-row">
                <label for="wi-sl-title">展示标题</label>
                <input type="text" id="wi-sl-title" name="title" class="text" maxlength="120" value="<?php echo wiadmin_h($item['title']); ?>" placeholder="例如：香港轻量云主机优惠套餐">
            </div>
            <div class="wi-form-row">
                <label for="wi-sl-merchant">商家名称</label>
                <input type="text" id="wi-sl-merchant" name="merchant" class="text" maxlength="80" value="<?php echo wiadmin_h($item['merchant']); ?>" placeholder="例如：示例云商">
            </div>
        </div>
        <div class="wi-form-row">
            <label for="wi-sl-url">目标 URL <em>*</em></label>
            <input type="text" id="wi-sl-url" name="target_url" class="text" maxlength="500" required value="<?php echo wiadmin_h($item['target_url']); ?>" placeholder="https://example.com/?aff=...">
            <p class="wi-help">仅允许 <code>http://</code> 或 <code>https://</code> 开头的目标地址。</p>
        </div>
        <div class="wi-form-grid">
            <div class="wi-form-row">
                <label for="wi-sl-mode">跳转模式</label>
                <select id="wi-sl-mode" name="mode" class="text">
                    <option value="redirect"<?php echo $item['mode'] === 'redirect' ? ' selected' : ''; ?>>302 直接跳转（redirect）</option>
                    <option value="interstitial"<?php echo $item['mode'] === 'interstitial' ? ' selected' : ''; ?>>3 秒安全中转页（interstitial）</option>
                </select>
            </div>
            <div class="wi-form-row">
                <label>启用状态</label>
                <label class="wi-check" style="margin-top:6px;">
                    <input type="checkbox" name="enabled" value="1"<?php echo !empty($item['enabled']) ? ' checked' : ''; ?>> 启用此短链
                </label>
            </div>
        </div>
        <div class="wi-form-actions">
            <button type="submit" class="btn primary"><?php echo (int) $item['id'] > 0 ? '保存修改' : '创建短链'; ?></button>
            <a class="btn" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/shortlinks.php')); ?>">取消</a>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="wi-card">
    <div class="wi-card-head">
        <h3>返利短链列表（<?php echo count($links); ?>）</h3>
    </div>
    <?php if (empty($links)): ?>
        <p class="wi-empty">尚未创建任何返利短链，点击上方「新增短链」开始配置。</p>
    <?php else: ?>
        <table class="wi-table">
            <thead>
            <tr>
                <th>短链地址</th>
                <th>标题 / 商家</th>
                <th>目标 URL</th>
                <th>模式</th>
                <th>点击（总 / 7天）</th>
                <th>状态</th>
                <th>更新时间</th>
                <th>操作</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($links as $row): ?>
                <?php $goUrl = (string) $row['go_url']; ?>
                <tr>
                    <td>
                        <code>/go/<?php echo wiadmin_h($row['slug']); ?></code>
                        <button type="button" class="wi-btn wi-btn-s wi-copy-btn" data-copy="<?php echo wiadmin_h($goUrl); ?>" style="margin-left:6px;padding:2px 7px;font-size:11px;">复制</button>
                    </td>
                    <td>
                        <strong><?php echo wiadmin_h($row['title'] !== '' ? $row['title'] : $row['slug']); ?></strong>
                        <?php if ((string) $row['merchant'] !== ''): ?>
                            <div class="wi-muted"><?php echo wiadmin_h($row['merchant']); ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="wi-ellipsis" title="<?php echo wiadmin_h($row['target_url']); ?>">
                        <a href="<?php echo wiadmin_h($row['target_url']); ?>" target="_blank" rel="noopener noreferrer nofollow"><?php echo wiadmin_h($row['target_url']); ?></a>
                    </td>
                    <td>
                        <?php echo $row['mode'] === 'interstitial'
                            ? wiadmin_badge('安全中转', 'orange')
                            : wiadmin_badge('302 直跳', 'default'); ?>
                    </td>
                    <td>
                        <strong><?php echo (int) $row['clicks']; ?></strong>
                        <span class="wi-muted">/ <?php echo (int) $row['clicks_7d']; ?></span>
                    </td>
                    <td>
                        <?php echo !empty($row['enabled'])
                            ? wiadmin_badge('启用', 'green')
                            : wiadmin_badge('停用', 'gray'); ?>
                    </td>
                    <td><?php echo wiadmin_h(wiadmin_dt($row['updated'])); ?></td>
                    <td class="wi-actions">
                        <a href="<?php echo wiadmin_h($goUrl); ?>" target="_blank" rel="noopener">测试</a>
                        <a href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/shortlinks.php') . '&hits=' . (int) $row['id']); ?>">统计</a>
                        <a href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/shortlinks.php') . '&action=edit&id=' . (int) $row['id']); ?>">编辑</a>
                        <a class="wi-danger" data-confirm="确认删除短链 /go/<?php echo wiadmin_h($row['slug']); ?> 及其全部点击流水？" href="<?php $security->index('/action/wiadmin?do=shortlink-delete&id=' . (int) $row['id']); ?>">删除</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<div class="wi-grid-2">
    <section class="wi-card">
        <div class="wi-card-head">
            <h3>近 30 天来源文章 / Referer 统计<?php echo $filterLink ? ('：/go/' . wiadmin_h($filterLink['slug'])) : ''; ?></h3>
        </div>
        <?php if (empty($topReferers)): ?>
            <p class="wi-empty">暂无来源点击统计记录。</p>
        <?php else: ?>
            <table class="wi-table" style="min-width:0;">
                <thead>
                <tr><th>来源文章 / Referer</th><th>点击数</th><th>最近点击</th></tr>
                </thead>
                <tbody>
                <?php foreach ($topReferers as $ref): ?>
                    <?php
                    $label = trim((string) ($ref['post_title'] ?? ''));
                    $refUrl = trim((string) ($ref['referer_url'] ?? ''));
                    if ($label === '') {
                        $label = $refUrl !== '' ? $refUrl : '直接访问 / 无 Referer';
                    }
                    ?>
                    <tr>
                        <td class="wi-ellipsis" style="max-width:300px;" title="<?php echo wiadmin_h($refUrl !== '' ? $refUrl : $label); ?>">
                            <?php if ($refUrl !== '' && preg_match('#^https?://#i', $refUrl)): ?>
                                <a href="<?php echo wiadmin_h($refUrl); ?>" target="_blank" rel="noopener noreferrer"><?php echo wiadmin_h($label); ?></a>
                            <?php else: ?>
                                <?php echo wiadmin_h($label); ?>
                            <?php endif; ?>
                        </td>
                        <td><strong><?php echo (int) $ref['hits']; ?></strong></td>
                        <td class="wi-muted"><?php echo wiadmin_h(wiadmin_dt($ref['last_hit'])); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="wi-card">
        <div class="wi-card-head">
            <h3>最近点击流水（最近 20 条）<?php echo $filterLink ? ('：/go/' . wiadmin_h($filterLink['slug'])) : ''; ?></h3>
        </div>
        <?php if (empty($recentHits)): ?>
            <p class="wi-empty">暂无点击流水记录。</p>
        <?php else: ?>
            <table class="wi-table" style="min-width:0;">
                <thead>
                <tr><th>短链</th><th>来源</th><th>访客 IP</th><th>时间</th></tr>
                </thead>
                <tbody>
                <?php foreach ($recentHits as $hit): ?>
                    <?php
                    $srcText = trim((string) ($hit['post_title'] ?? ''));
                    if ($srcText === '') {
                        $srcText = trim((string) ($hit['referer_url'] ?? ''));
                    }
                    if ($srcText === '') {
                        $srcText = '直接访问';
                    }
                    ?>
                    <tr>
                        <td><code>/go/<?php echo wiadmin_h((string) ($hit['slug'] ?? $hit['link_id'])); ?></code></td>
                        <td class="wi-ellipsis" style="max-width:210px;" title="<?php echo wiadmin_h($srcText); ?>"><?php echo wiadmin_h($srcText); ?></td>
                        <td><code><?php echo wiadmin_h((string) $hit['ip']); ?></code></td>
                        <td class="wi-muted"><?php echo wiadmin_h(wiadmin_dt($hit['created'])); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>

<script>
(function () {
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.wi-copy-btn');
        if (!btn) { return; }
        var text = btn.getAttribute('data-copy') || '';
        if (!text) { return; }
        var done = function () {
            var old = btn.textContent;
            btn.textContent = '已复制';
            setTimeout(function () { btn.textContent = old; }, 1400);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(done).catch(function () {});
        } else {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            try { document.execCommand('copy'); done(); } catch (err) {}
            document.body.removeChild(ta);
        }
    });
})();
</script>

<?php include __DIR__ . '/_bottom.php'; ?>

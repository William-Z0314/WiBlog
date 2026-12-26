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
use TypechoPlugin\WiShop\Services\DashboardService;

Db::bootstrap();
Db::ensureTables();

$stats = DashboardService::getCleanupStats();
$ord = $stats['order'] ?? ['total' => 0, 'cleanable' => 0, 'ratio' => 0];
$dwn = $stats['down'] ?? ['total' => 0, 'cleanable' => 0, 'ratio' => 0];
$cdk = $stats['cdk'] ?? ['total' => 0, 'cleanable' => 0, 'ratio' => 0];
$tkt = $stats['ticket'] ?? ['total' => 0, 'cleanable' => 0, 'ratio' => 0];
$opt = $stats['optimize'] ?? ['tables' => 7];

$exportJson = (string) json_encode(
    Db::exportSettings(),
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
);

$cleanupUrl = $security->getIndex('/action/wishop?do=admin-cleanup');
$importUrl = $security->getIndex('/action/wishop?do=admin-settings-save');

include __DIR__ . '/_top.php';
?>

<div class="ws-page-head">
    <div class="ws-page-head-text">
        <h2>数据清理与配置备份</h2>
        <p>定期清理过期未支付订单、历史下载流水、废卡与已结工单，优化商城表碎片并支持商城配置脱敏 JSON 导入导出。</p>
    </div>
</div>

<div class="ws-alert ws-alert-warn">
    <strong>风险提示：</strong>物理清理历史订单与下载流水会同步影响商城总览仪表盘中的历史统计数与占比；所有清理操作均已内置保护规则，绝不触碰已支付订单、已核销卡密及最近 24 小时下载配额记录。
</div>

<section class="ws-card">
    <div class="ws-card-head">
        <h3>分组数据清理与表优化</h3>
        <span class="ws-card-head-sub">执行前均需二次弹窗确认</span>
    </div>

    <div class="ws-table-wrap" style="border:0;box-shadow:none;">
        <table class="ws-table">
            <thead>
                <tr>
                    <th>清理项目与安全边界</th>
                    <th>可清理 / 总数</th>
                    <th>占比</th>
                    <th>时间范围</th>
                    <th>操作</th>
                </tr>
            </thead>
            <tbody>
                <!-- 1. 未支付订单 -->
                <tr>
                    <td>
                        <strong>过期未支付订单清理</strong>
                        <div class="ws-desc" style="margin:2px 0 0;">仅删除 <code>pay_status = 0</code> 的超时未付订单，严格保护已支付订单。</div>
                    </td>
                    <td class="ws-mono"><strong><?php echo (int) $ord['cleanable']; ?></strong> / <?php echo (int) $ord['total']; ?></td>
                    <td class="ws-mono"><?php echo number_format((float) $ord['ratio'], 1); ?>%</td>
                    <td>
                        <select id="wsDaysOrder" class="ws-input" style="width:110px;height:30px;padding:2px 8px;">
                            <option value="1" selected>1 天前</option>
                            <option value="7">7 天前</option>
                            <option value="30">30 天前</option>
                        </select>
                    </td>
                    <td>
                        <button type="button" class="ws-btn ws-btn-danger ws-btn-s"
                                data-ws-ajax-btn
                                data-ws-url="<?php echo wishop_h($cleanupUrl); ?>"
                                data-ws-payload='{"hook":"order"}'
                                data-ws-days-select="#wsDaysOrder"
                                data-ws-confirm="确认物理删除所选天数之前的未支付订单？已支付订单绝不受影响。">执行清理</button>
                    </td>
                </tr>

                <!-- 2. 旧下载日志 -->
                <tr>
                    <td>
                        <strong>历史下载日志清理</strong>
                        <div class="ws-desc" style="margin:2px 0 0;">清理早期资源下载日志（强制至少保留近 1 天数据确保今日配额准确）。</div>
                    </td>
                    <td class="ws-mono"><strong><?php echo (int) $dwn['cleanable']; ?></strong> / <?php echo (int) $dwn['total']; ?></td>
                    <td class="ws-mono"><?php echo number_format((float) $dwn['ratio'], 1); ?>%</td>
                    <td>
                        <select id="wsDaysDown" class="ws-input" style="width:110px;height:30px;padding:2px 8px;">
                            <option value="7" selected>7 天前</option>
                            <option value="30">30 天前</option>
                            <option value="90">90 天前</option>
                        </select>
                    </td>
                    <td>
                        <button type="button" class="ws-btn ws-btn-danger ws-btn-s"
                                data-ws-ajax-btn
                                data-ws-url="<?php echo wishop_h($cleanupUrl); ?>"
                                data-ws-payload='{"hook":"down"}'
                                data-ws-days-select="#wsDaysDown"
                                data-ws-confirm="确认物理删除所选天数之前的下载日志？">执行清理</button>
                    </td>
                </tr>

                <!-- 3. 过期/失效卡券 -->
                <tr>
                    <td>
                        <strong>过期 / 失效废卡清理</strong>
                        <div class="ws-desc" style="margin:2px 0 0;">清理已过期未用或已失效卡密，永久保留 <code>status = 1</code> 已核销审计记录。</div>
                    </td>
                    <td class="ws-mono"><strong><?php echo (int) $cdk['cleanable']; ?></strong> / <?php echo (int) $cdk['total']; ?></td>
                    <td class="ws-mono"><?php echo number_format((float) $cdk['ratio'], 1); ?>%</td>
                    <td><span class="ws-badge">全部过期/失效</span></td>
                    <td>
                        <button type="button" class="ws-btn ws-btn-danger ws-btn-s"
                                data-ws-ajax-btn
                                data-ws-url="<?php echo wishop_h($cleanupUrl); ?>"
                                data-ws-payload='{"hook":"cdk","days":0}'
                                data-ws-confirm="确认清理全部已过期未使用及失效的废卡？">清理废卡</button>
                    </td>
                </tr>

                <!-- 4. 已关闭历史工单 -->
                <tr>
                    <td>
                        <strong>历史已关闭工单清理</strong>
                        <div class="ws-desc" style="margin:2px 0 0;">清理 <code>status = 3</code> 已结单工单，并联动物理删除上传附件图片。</div>
                    </td>
                    <td class="ws-mono"><strong><?php echo (int) $tkt['cleanable']; ?></strong> / <?php echo (int) $tkt['total']; ?></td>
                    <td class="ws-mono"><?php echo number_format((float) $tkt['ratio'], 1); ?>%</td>
                    <td>
                        <select id="wsDaysTicket" class="ws-input" style="width:110px;height:30px;padding:2px 8px;">
                            <option value="30">30 天前</option>
                            <option value="90" selected>90 天前</option>
                            <option value="180">180 天前</option>
                        </select>
                    </td>
                    <td>
                        <button type="button" class="ws-btn ws-btn-danger ws-btn-s"
                                data-ws-ajax-btn
                                data-ws-url="<?php echo wishop_h($cleanupUrl); ?>"
                                data-ws-payload='{"hook":"ticket"}'
                                data-ws-days-select="#wsDaysTicket"
                                data-ws-confirm="确认删除所选天数前已关闭的工单及其附件文件？">清理工单</button>
                    </td>
                </tr>

                <!-- 5. 数据库表优化 -->
                <tr>
                    <td>
                        <strong>商城数据表碎片优化</strong>
                        <div class="ws-desc" style="margin:2px 0 0;">对全部 7 张 <code>typecho_wi_shop_*</code> 表执行 <code>OPTIMIZE TABLE</code> 回收空间。</div>
                    </td>
                    <td class="ws-mono"><?php echo (int) ($opt['tables'] ?? 7); ?> 张表</td>
                    <td class="ws-mono">—</td>
                    <td><span class="ws-badge ws-badge-blue">InnoDB 维护</span></td>
                    <td>
                        <button type="button" class="ws-btn ws-btn-primary ws-btn-s"
                                data-ws-ajax-btn
                                data-ws-url="<?php echo wishop_h($cleanupUrl); ?>"
                                data-ws-payload='{"hook":"optimize","days":0}'
                                data-ws-confirm="确认对 7 张 WiShop 商城数据表执行 OPTIMIZE TABLE 优化？">优化数据表</button>
                    </td>
                </tr>

                <!-- 6. 商城统计与页面缓存清理 -->
                <tr>
                    <td>
                        <strong>商城统计与整站缓存清理</strong>
                        <div class="ws-desc" style="margin:2px 0 0;">刷新 APCu、<code>/dev/shm/wi-shop-cache</code> 排行榜与配额缓存，并联动 <code>WiAdmin\Db::purgePageCache()</code>。</div>
                    </td>
                    <td class="ws-mono">实时刷新</td>
                    <td class="ws-mono">—</td>
                    <td><span class="ws-badge ws-badge-green">安全无损</span></td>
                    <td>
                        <button type="button" class="ws-btn ws-btn-s"
                                data-ws-ajax-btn
                                data-ws-url="<?php echo wishop_h($cleanupUrl); ?>"
                                data-ws-payload='{"hook":"cache","days":0}'
                                data-ws-confirm="确认立即刷新全部商城内存缓存与整站页面缓存？">清理缓存</button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</section>

<!-- 商城配置脱敏 JSON 导入导出 -->
<div class="ws-grid-2">
    <section class="ws-card">
        <div class="ws-card-head">
            <h3>导出商城配置（自动脱敏密钥）</h3>
            <div class="ws-head-actions">
                <button type="button" class="ws-btn ws-btn-xs" data-ws-copy="#wsExportSettingsJson">复制 JSON</button>
                <button type="button" class="ws-btn ws-btn-xs" data-ws-download-txt="#wsExportSettingsJson" data-ws-filename="wishop-settings-backup.json">下载 .json</button>
            </div>
        </div>
        <div class="ws-ctrl">
            <textarea id="wsExportSettingsJson" class="ws-mono" rows="12" readonly><?php echo wishop_h($exportJson); ?></textarea>
            <p class="ws-desc">全部支付渠道私钥 / AppSecret / API 密钥已自动置空脱敏，可安全用于跨环境迁移备份。</p>
        </div>
    </section>

    <section class="ws-card">
        <div class="ws-card-head">
            <h3>导入商城配置 JSON</h3>
        </div>
        <form method="post" action="<?php echo wishop_h($importUrl); ?>" id="wsImportSettingsForm">
            <input type="hidden" name="group" value="import">
            <div class="ws-ctrl" style="margin-bottom:10px;">
                <textarea name="payload" id="wsImportJsonText" class="ws-mono" rows="10" placeholder="粘贴脱敏导出的商城配置 JSON 内容，或通过下方选择本地 .json 文件读取..."></textarea>
            </div>
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;">
                <input type="file" id="wsImportJsonFile" accept=".json,application/json" style="max-width:220px;">
                <button type="submit" class="ws-btn ws-btn-primary ws-btn-s">校验并导入覆盖</button>
            </div>
            <p class="ws-desc">导入时若 JSON 中敏感密钥为空，系统将自动保留当前站点已配置的支付密钥，不会误清空。</p>
        </form>
    </section>
</div>

<script>
(function () {
    var fileInput = document.getElementById('wsImportJsonFile');
    var textArea = document.getElementById('wsImportJsonText');
    var form = document.getElementById('wsImportSettingsForm');

    if (fileInput && textArea) {
        fileInput.addEventListener('change', function () {
            var file = fileInput.files && fileInput.files[0];
            if (!file) {
                return;
            }
            var reader = new FileReader();
            reader.onload = function (ev) {
                textArea.value = String(ev.target.result || '');
                window.WiShopAdmin.toast('已读取配置文件，点击「校验并导入覆盖」生效', 'success');
            };
            reader.readAsText(file, 'UTF-8');
        });
    }

    if (form && textArea) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var raw = (textArea.value || '').trim();
            if (!raw) {
                window.WiShopAdmin.toast('请先粘贴或选择 JSON 配置文件', 'warn');
                return;
            }
            try {
                var parsed = JSON.parse(raw);
                if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
                    throw new Error('JSON 根节点必须为对象');
                }
            } catch (err) {
                window.WiShopAdmin.toast('JSON 格式无效：' + err.message, 'error');
                return;
            }
            window.WiShopAdmin.confirm('确认导入并覆盖当前商城设置？（未包含的敏感支付密钥将保持原值不变）', '导入配置确认').then(function (ok) {
                if (!ok) {
                    return;
                }
                var fd = new FormData(form);
                window.WiShopAdmin.postForm(form.action, fd).then(function (res) {
                    if (res && res.ok) {
                        window.WiShopAdmin.toast(res.msg || '配置导入成功', 'success');
                        setTimeout(function () { window.location.reload(); }, 700);
                    } else {
                        window.WiShopAdmin.toast((res && res.msg) || '配置导入失败', 'error');
                    }
                }, function () {
                    window.WiShopAdmin.toast('网络请求失败', 'error');
                });
            });
        });
    }
})();
</script>

<?php include __DIR__ . '/_bottom.php'; ?>

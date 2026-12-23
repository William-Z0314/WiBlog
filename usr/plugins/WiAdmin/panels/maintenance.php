<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

use TypechoPlugin\WiAdmin\Db;

$backups = Db::listBackups();

include __DIR__ . '/_top.php';
?>

<div class="wi-toolbar">
    <a class="wi-btn wi-btn-primary" data-confirm="确认立即创建一次数据库备份？" href="<?php $security->index('/action/wiadmin?do=backup-create'); ?>">创建数据库备份</a>
    <a class="wi-btn" href="<?php $security->index('/action/wiadmin?do=config-export'); ?>">导出运营配置</a>
    <a class="wi-btn" data-confirm="确认清理全站数据缓存与 Nginx 页面缓存？" href="<?php $security->index('/action/wiadmin?do=cache-flush&from=maintenance'); ?>">清理全站缓存</a>
    <a class="wi-btn" data-confirm="确认重置 PHP OPcache？" href="<?php $security->index('/action/wiadmin?do=opcache-reset'); ?>">重置 OPcache</a>
    <span class="wi-toolbar-tip">备份保存在 usr/uploads/wi-backups，文件以 .php 包裹防止直接下载，最多保留 10 份。</span>
</div>

<div class="wi-grid-2">
    <section class="wi-card">
        <div class="wi-card-head"><h3>数据库备份（<?php echo count($backups); ?>）</h3></div>
        <?php if (empty($backups)): ?>
            <p class="wi-empty">还没有备份，点击“创建数据库备份”生成第一份完整 SQL 备份。</p>
        <?php else: ?>
            <table class="wi-table">
                <thead><tr><th>文件名</th><th>大小</th><th>时间</th><th>操作</th></tr></thead>
                <tbody>
                <?php foreach ($backups as $backup): ?>
                    <tr>
                        <td><code><?php echo wiadmin_h($backup['name']); ?></code></td>
                        <td><?php echo wiadmin_h(number_format($backup['size'] / 1024, 1)); ?> KB</td>
                        <td><?php echo wiadmin_h(wiadmin_dt($backup['time'])); ?></td>
                        <td class="wi-actions">
                            <a href="<?php $security->index('/action/wiadmin?do=backup-download&name=' . urlencode($backup['name'])); ?>">下载</a>
                            <a class="wi-danger" data-confirm="确认删除备份 <?php echo wiadmin_h($backup['name']); ?>？" href="<?php $security->index('/action/wiadmin?do=backup-delete&name=' . urlencode($backup['name'])); ?>">删除</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="wi-card wi-form-card">
        <div class="wi-card-head"><h3>导入运营配置</h3></div>
        <form method="post" enctype="multipart/form-data" action="<?php $security->index('/action/wiadmin?do=config-import'); ?>" class="wi-form">
            <div class="wi-form-row">
                <label for="wi-config-file">上传配置文件（JSON，≤2MB）</label>
                <input type="file" id="wi-config-file" name="config_file" accept="application/json,.json">
            </div>
            <div class="wi-form-row">
                <label for="wi-config-json">或粘贴 JSON 内容</label>
                <textarea id="wi-config-json" name="config_json" class="text" rows="8" placeholder='{"version":1,"popups":[],"menus":[]}'></textarea>
            </div>
            <p class="wi-help">导入会先清空当前弹窗与菜单，再写入配置中的内容；分类增强只更新仍存在的分类；设置只接受已知键。导入前请先导出备份。</p>
            <div class="wi-form-actions">
                <button type="submit" class="btn primary" data-confirm="确认导入配置？当前弹窗与菜单将被替换。">导入配置</button>
            </div>
        </form>
    </section>
</div>

<?php include __DIR__ . '/_bottom.php'; ?>

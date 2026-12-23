<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

use TypechoPlugin\WiAdmin\Db;

$db = Db::db();
$categories = $db->fetchAll(
    $db->select()->from('table.metas')->where('type = ?', 'category')->order('order', \Typecho\Db::SORT_ASC)->order('mid', \Typecho\Db::SORT_ASC)
) ?: [];

$editing = null;
$editingMeta = null;
if ((string) $request->get('action', '') === 'edit') {
    $editing = $db->fetchRow(
        $db->select()->from('table.metas')->where('mid = ?', (int) $request->get('mid', 0))->where('type = ?', 'category')->limit(1)
    ) ?: null;
    if ($editing) {
        $editingMeta = Db::categoryMeta((int) $editing['mid']);
    }
}

include __DIR__ . '/_top.php';
?>

<div class="wi-toolbar">
    <a class="wi-btn" href="<?php echo wiadmin_h($options->adminUrl('manage-categories.php', true)); ?>">分类管理</a>
    <span class="wi-toolbar-tip">在这里为已有分类补充封面、图标、主题色、SEO 标题描述与导航隐藏设置；新增/删除分类在分类管理中完成。</span>
</div>

<?php if ($editing): ?>
<section class="wi-card wi-form-card">
    <div class="wi-card-head">
        <h3>分类增强：<?php echo wiadmin_h($editing['name']); ?></h3>
        <a href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/categories.php')); ?>">返回列表</a>
    </div>
    <form method="post" action="<?php $security->index('/action/wiadmin?do=category-save'); ?>" class="wi-form">
        <input type="hidden" name="mid" value="<?php echo (int) $editing['mid']; ?>">
        <div class="wi-form-grid">
            <div class="wi-form-row">
                <label for="wi-cat-cover">封面图 URL</label>
                <input type="text" id="wi-cat-cover" name="cover" class="text" maxlength="255" value="<?php echo wiadmin_h($editingMeta['cover']); ?>" placeholder="https://...">
            </div>
            <div class="wi-form-row">
                <label for="wi-cat-icon">图标</label>
                <input type="text" id="wi-cat-icon" name="icon" class="text" maxlength="40" value="<?php echo wiadmin_h($editingMeta['icon']); ?>" placeholder="如 📚 或 ★">
            </div>
            <div class="wi-form-row">
                <label for="wi-cat-color">主题色</label>
                <input type="text" id="wi-cat-color" name="color" class="text" maxlength="20" value="<?php echo wiadmin_h($editingMeta['color']); ?>" placeholder="#4f46e5">
                <p class="wi-help">格式为 #RGB 或 #RRGGBB，用于分类徽标与标题强调色。</p>
            </div>
        </div>
        <div class="wi-form-row">
            <label for="wi-cat-seo-title">SEO 标题</label>
            <input type="text" id="wi-cat-seo-title" name="seo_title" class="text" maxlength="120" value="<?php echo wiadmin_h($editingMeta['seo_title']); ?>">
            <p class="wi-help">留空时使用分类名称。</p>
        </div>
        <div class="wi-form-row">
            <label for="wi-cat-seo-desc">SEO 描述</label>
            <textarea id="wi-cat-seo-desc" name="seo_desc" class="text" rows="3" maxlength="255"><?php echo wiadmin_h($editingMeta['seo_desc']); ?></textarea>
        </div>
        <div class="wi-form-row">
            <label>导航显示</label>
            <label class="wi-check"><input type="checkbox" name="nav_hidden" value="1"<?php echo !empty($editingMeta['nav_hidden']) ? ' checked' : ''; ?>> 在自定义菜单的“分类”来源中隐藏此分类</label>
        </div>
        <div class="wi-form-actions">
            <button type="submit" class="btn primary">保存分类增强</button>
            <a class="btn" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/categories.php')); ?>">取消</a>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="wi-card">
    <div class="wi-card-head">
        <h3>分类列表（<?php echo count($categories); ?>）</h3>
    </div>
    <?php if (empty($categories)): ?>
        <p class="wi-empty">还没有分类，请先在 <a href="<?php echo wiadmin_h($options->adminUrl('manage-categories.php', true)); ?>">分类管理</a> 中创建。</p>
    <?php else: ?>
        <table class="wi-table">
            <thead>
            <tr><th>名称</th><th>slug</th><th>文章数</th><th>封面</th><th>图标 / 颜色</th><th>SEO 标题</th><th>导航</th><th>操作</th></tr>
            </thead>
            <tbody>
            <?php foreach ($categories as $category): ?>
                <?php $meta = Db::categoryMeta((int) $category['mid']); ?>
                <tr>
                    <td><strong><?php echo wiadmin_h($category['name']); ?></strong></td>
                    <td><code><?php echo wiadmin_h($category['slug']); ?></code></td>
                    <td><?php echo (int) $category['count']; ?></td>
                    <td>
                        <?php if ($meta['cover'] !== ''): ?>
                            <img src="<?php echo wiadmin_h($meta['cover']); ?>" alt="" class="wi-thumb">
                        <?php else: ?>
                            <span class="wi-muted">未设置</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($meta['icon'] !== ''): ?><span class="wi-menu-icon"><?php echo wiadmin_h($meta['icon']); ?></span><?php endif; ?>
                        <?php if ($meta['color'] !== ''): ?><span class="wi-color-dot" style="background:<?php echo wiadmin_h($meta['color']); ?>"></span> <code><?php echo wiadmin_h($meta['color']); ?></code><?php endif; ?>
                        <?php if ($meta['icon'] === '' && $meta['color'] === ''): ?><span class="wi-muted">—</span><?php endif; ?>
                    </td>
                    <td><?php echo wiadmin_h($meta['seo_title'] !== '' ? $meta['seo_title'] : '—'); ?></td>
                    <td><?php echo !empty($meta['nav_hidden']) ? wiadmin_badge('隐藏', 'gray') : wiadmin_badge('显示', 'green'); ?></td>
                    <td class="wi-actions">
                        <a href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/categories.php') . '&action=edit&mid=' . (int) $category['mid']); ?>">增强设置</a>
                        <a href="<?php echo wiadmin_h($options->adminUrl('manage-categories.php', true)); ?>">管理</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<?php include __DIR__ . '/_bottom.php'; ?>

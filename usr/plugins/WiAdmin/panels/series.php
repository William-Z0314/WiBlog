<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

use TypechoPlugin\WiAdmin\Db;
use TypechoPlugin\WiAdmin\Services\SeriesService;

require_once dirname(__DIR__) . '/services/SeriesService.php';

$action = (string) $request->get('action', '');
$editing = null;
if ($action === 'edit') {
    $editing = Db::series((int) $request->get('id', 0));
}
$showForm = $action === 'new' || $editing !== null;

$defaults = [
    'id'          => 0,
    'name'        => '',
    'slug'        => '',
    'description' => '',
    'cover'       => '',
    'sort'        => 0,
];
$item = $editing !== null ? array_merge($defaults, $editing) : $defaults;

$seriesList = SeriesService::listWithCounts();
$viewId = max(0, (int) $request->get('view', 0));
$viewingSeries = $viewId > 0 ? Db::series($viewId) : null;
$viewingPosts = $viewingSeries ? SeriesService::postsForSeries($viewId) : [];

include __DIR__ . '/_top.php';
?>

<div class="wi-toolbar">
    <a class="wi-btn wi-btn-primary" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/series.php') . '&action=new'); ?>">新增专栏</a>
    <span class="wi-toolbar-tip">在写文章页面的自定义字段「所属系列专栏 ID（<code>series_id</code>）」中填入下方专栏 ID，前台文章页将自动展示专栏合集目录与同系列上下篇导航。</span>
</div>

<?php if ($showForm): ?>
<section class="wi-card wi-form-card">
    <div class="wi-card-head">
        <h3><?php echo (int) $item['id'] > 0 ? '编辑系列专栏' : '新增系列专栏'; ?></h3>
        <a href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/series.php')); ?>">返回列表</a>
    </div>
    <form method="post" action="<?php $security->index('/action/wiadmin?do=series-save'); ?>" class="wi-form">
        <input type="hidden" name="id" value="<?php echo (int) $item['id']; ?>">
        <div class="wi-form-grid">
            <div class="wi-form-row">
                <label for="wi-ser-name">专栏名称 <em>*</em></label>
                <input type="text" id="wi-ser-name" name="name" class="text" maxlength="100" required value="<?php echo wiadmin_h($item['name']); ?>" placeholder="例如：香港 CN2 VPS 深度横评">
            </div>
            <div class="wi-form-row">
                <label for="wi-ser-slug">专栏缩略名（slug）</label>
                <input type="text" id="wi-ser-slug" name="slug" class="text" maxlength="80" value="<?php echo wiadmin_h($item['slug']); ?>" placeholder="留空自动生成，如 hk-cn2-review">
            </div>
            <div class="wi-form-row">
                <label for="wi-ser-sort">排序（越小越靠前）</label>
                <input type="number" id="wi-ser-sort" name="sort" class="text" value="<?php echo (int) $item['sort']; ?>">
            </div>
        </div>
        <div class="wi-form-row">
            <label for="wi-ser-cover">封面图 URL</label>
            <input type="text" id="wi-ser-cover" name="cover" class="text" maxlength="255" value="<?php echo wiadmin_h($item['cover']); ?>" placeholder="https://... 或 /usr/uploads/...">
        </div>
        <div class="wi-form-row">
            <label for="wi-ser-desc">专栏简介</label>
            <textarea id="wi-ser-desc" name="description" class="text" rows="3" maxlength="255" placeholder="一句话介绍本系列专栏收录的主题与阅读价值"><?php echo wiadmin_h($item['description']); ?></textarea>
        </div>
        <div class="wi-form-actions">
            <button type="submit" class="btn primary"><?php echo (int) $item['id'] > 0 ? '保存修改' : '创建专栏'; ?></button>
            <a class="btn" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/series.php')); ?>">取消</a>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="wi-card">
    <div class="wi-card-head">
        <h3>系列专栏列表（<?php echo count($seriesList); ?>）</h3>
    </div>
    <?php if (empty($seriesList)): ?>
        <p class="wi-empty">尚未创建任何系列专栏，点击上方「新增专栏」建立第一套教程或测评合集。</p>
    <?php else: ?>
        <table class="wi-table">
            <thead>
            <tr>
                <th>专栏 ID</th>
                <th>封面</th>
                <th>专栏名称与简介</th>
                <th>Slug</th>
                <th>排序</th>
                <th>关联文章</th>
                <th>更新时间</th>
                <th>操作</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($seriesList as $row): ?>
                <tr>
                    <td><code><?php echo (int) $row['id']; ?></code></td>
                    <td>
                        <?php if ((string) $row['cover'] !== ''): ?>
                            <img class="wi-thumb" src="<?php echo wiadmin_h($row['cover']); ?>" alt="<?php echo wiadmin_h($row['name']); ?>">
                        <?php else: ?>
                            <span class="wi-muted">无封面</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <strong><?php echo wiadmin_h($row['name']); ?></strong>
                        <?php if ((string) $row['description'] !== ''): ?>
                            <div class="wi-muted" style="max-width:320px;"><?php echo wiadmin_h($row['description']); ?></div>
                        <?php endif; ?>
                    </td>
                    <td><code><?php echo wiadmin_h($row['slug']); ?></code></td>
                    <td><?php echo (int) $row['sort']; ?></td>
                    <td>
                        <?php echo wiadmin_badge((int) $row['post_count'] . ' 篇已发布', (int) $row['post_count'] > 0 ? 'green' : 'gray'); ?>
                        <?php if ((int) $row['total_post_count'] > (int) $row['post_count']): ?>
                            <span class="wi-muted">（共 <?php echo (int) $row['total_post_count']; ?>）</span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo wiadmin_h(wiadmin_dt($row['updated'])); ?></td>
                    <td class="wi-actions">
                        <a href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/series.php') . '&view=' . (int) $row['id']); ?>">查看文章</a>
                        <a href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/series.php') . '&action=edit&id=' . (int) $row['id']); ?>">编辑</a>
                        <a class="wi-danger" data-confirm="确认删除系列专栏“<?php echo wiadmin_h($row['name']); ?>”？（不会删除关联的文章内容）" href="<?php $security->index('/action/wiadmin?do=series-delete&id=' . (int) $row['id']); ?>">删除</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<?php if ($viewingSeries): ?>
<section class="wi-card" id="series-posts">
    <div class="wi-card-head">
        <h3>专栏《<?php echo wiadmin_h($viewingSeries['name']); ?>》（ID: <?php echo (int) $viewingSeries['id']; ?>）关联文章（<?php echo count($viewingPosts); ?>）</h3>
        <a href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/series.php')); ?>">收起列表</a>
    </div>
    <?php if (empty($viewingPosts)): ?>
        <p class="wi-empty">该专栏下暂无关联文章。编辑文章时在自定义字段 <code>series_id</code> 中填入 <code><?php echo (int) $viewingSeries['id']; ?></code> 即可归入本专栏。</p>
    <?php else: ?>
        <table class="wi-table" style="min-width:0;">
            <thead>
            <tr><th>序号</th><th>CID</th><th>文章标题</th><th>状态</th><th>发布时间</th><th>操作</th></tr>
            </thead>
            <tbody>
            <?php foreach ($viewingPosts as $idx => $post): ?>
                <tr>
                    <td>第 <?php echo $idx + 1; ?> 篇</td>
                    <td><code><?php echo (int) $post['cid']; ?></code></td>
                    <td><strong><?php echo wiadmin_h($post['title']); ?></strong></td>
                    <td>
                        <?php echo (string) $post['status'] === 'publish'
                            ? wiadmin_badge('已发布', 'green')
                            : wiadmin_badge((string) $post['status'], 'gray'); ?>
                    </td>
                    <td class="wi-muted"><?php echo wiadmin_h(wiadmin_dt($post['created'])); ?></td>
                    <td class="wi-actions">
                        <a href="<?php echo wiadmin_h($post['edit_url']); ?>">编辑文章</a>
                        <?php if ((string) $post['status'] === 'publish' && (string) $post['permalink'] !== ''): ?>
                            <a href="<?php echo wiadmin_h($post['permalink']); ?>" target="_blank" rel="noopener">前台查看</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php include __DIR__ . '/_bottom.php'; ?>

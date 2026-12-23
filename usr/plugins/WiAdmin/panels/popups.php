<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

use TypechoPlugin\WiAdmin\Db;

$action = (string) $request->get('action', '');
$popups = Db::popups();
$editing = null;
if ($action === 'edit') {
    $editing = Db::popup((int) $request->get('id', 0));
}
$showForm = $action === 'new' || $editing !== null;

$defaults = [
    'id' => 0, 'title' => '', 'content' => '', 'image' => '', 'button_text' => '',
    'button_url' => '', 'button_target' => '_self', 'pages' => 'all', 'custom_pages' => '',
    'audience' => 'all', 'position' => 'center', 'frequency' => 'session', 'delay' => 600,
    'start_at' => 0, 'end_at' => 0, 'priority' => 10, 'enabled' => 1,
];
$p = $editing !== null ? array_merge($defaults, $editing) : $defaults;
$selectedPages = array_filter(array_map('trim', explode(',', (string) $p['pages'])));
$pageOptions = ['all' => '全站', 'home' => '首页', 'post' => '文章页', 'page' => '独立页面', 'category' => '分类页', 'search' => '搜索页', 'archive' => '归档页', 'tag' => '标签页'];

include __DIR__ . '/_top.php';
?>

<div class="wi-toolbar">
    <a class="wi-btn wi-btn-primary" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/popups.php') . '&action=new'); ?>">新增弹窗</a>
    <span class="wi-toolbar-tip">全局弹窗会在前台按页面、访客身份、频率与时间条件自动展示，同一页面只展示优先级最高的一个。</span>
</div>

<?php if ($showForm): ?>
<section class="wi-card wi-form-card">
    <div class="wi-card-head">
        <h3><?php echo $p['id'] > 0 ? '编辑弹窗' : '新增弹窗'; ?></h3>
        <div class="wi-actions">
            <?php if ((int) $p['id'] > 0): ?>
                <a href="<?php echo wiadmin_h(rtrim((string) $options->siteUrl, '/') . '/?wi_popup_preview=' . (int) $p['id']); ?>" target="_blank" rel="noopener">前台预览</a>
            <?php endif; ?>
            <a href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/popups.php')); ?>">返回列表</a>
        </div>
    </div>
    <form method="post" action="<?php $security->index('/action/wiadmin?do=popup-save'); ?>" class="wi-form">
        <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
        <div class="wi-form-row">
            <label for="wi-popup-title">标题 <em>*</em></label>
            <input type="text" id="wi-popup-title" name="title" class="text" maxlength="120" required value="<?php echo wiadmin_h($p['title']); ?>">
        </div>
        <div class="wi-form-row">
            <label for="wi-popup-content">正文</label>
            <textarea id="wi-popup-content" name="content" class="text" rows="5"><?php echo wiadmin_h($p['content']); ?></textarea>
            <p class="wi-help">支持纯文本与基础 HTML（输出时会过滤脚本）。</p>
        </div>
        <div class="wi-form-row">
            <label for="wi-popup-image">图片 URL</label>
            <input type="text" id="wi-popup-image" name="image" class="text" maxlength="255" value="<?php echo wiadmin_h($p['image']); ?>" placeholder="https://...">
        </div>
        <div class="wi-form-grid">
            <div class="wi-form-row">
                <label for="wi-popup-button-text">按钮文字</label>
                <input type="text" id="wi-popup-button-text" name="button_text" class="text" maxlength="60" value="<?php echo wiadmin_h($p['button_text']); ?>">
            </div>
            <div class="wi-form-row">
                <label for="wi-popup-button-url">按钮链接</label>
                <input type="text" id="wi-popup-button-url" name="button_url" class="text" maxlength="255" value="<?php echo wiadmin_h($p['button_url']); ?>">
            </div>
            <div class="wi-form-row">
                <label for="wi-popup-button-target">打开方式</label>
                <select id="wi-popup-button-target" name="button_target" class="text">
                    <option value="_self"<?php echo $p['button_target'] === '_self' ? ' selected' : ''; ?>>当前窗口</option>
                    <option value="_blank"<?php echo $p['button_target'] === '_blank' ? ' selected' : ''; ?>>新窗口</option>
                </select>
            </div>
        </div>
        <div class="wi-form-row">
            <label>展示页面</label>
            <div class="wi-checks">
                <?php foreach ($pageOptions as $key => $label): ?>
                    <label class="wi-check"><input type="checkbox" name="pages[]" value="<?php echo wiadmin_h($key); ?>"<?php echo in_array($key, $selectedPages, true) ? ' checked' : ''; ?>> <?php echo wiadmin_h($label); ?></label>
                <?php endforeach; ?>
            </div>
            <p class="wi-help">勾选“全站”时忽略其他页面选择。</p>
        </div>
        <div class="wi-form-row">
            <label for="wi-popup-custom-pages">额外匹配的页面 slug</label>
            <input type="text" id="wi-popup-custom-pages" name="custom_pages" class="text" maxlength="255" value="<?php echo wiadmin_h($p['custom_pages']); ?>" placeholder="about,contact">
            <p class="wi-help">多个 slug 用英文逗号分隔；用于精确匹配独立页面或分类的 slug。</p>
        </div>
        <div class="wi-form-grid">
            <div class="wi-form-row">
                <label for="wi-popup-audience">访客身份</label>
                <select id="wi-popup-audience" name="audience" class="text">
                    <option value="all"<?php echo $p['audience'] === 'all' ? ' selected' : ''; ?>>全部访客</option>
                    <option value="guest"<?php echo $p['audience'] === 'guest' ? ' selected' : ''; ?>>仅未登录</option>
                    <option value="logged"<?php echo $p['audience'] === 'logged' ? ' selected' : ''; ?>>仅已登录</option>
                </select>
            </div>
            <div class="wi-form-row">
                <label for="wi-popup-position">展示位置</label>
                <select id="wi-popup-position" name="position" class="text">
                    <option value="center"<?php echo $p['position'] === 'center' ? ' selected' : ''; ?>>居中弹窗</option>
                    <option value="top"<?php echo $p['position'] === 'top' ? ' selected' : ''; ?>>顶部横幅</option>
                    <option value="bottom"<?php echo $p['position'] === 'bottom' ? ' selected' : ''; ?>>底部横幅</option>
                </select>
            </div>
            <div class="wi-form-row">
                <label for="wi-popup-frequency">展示频率</label>
                <select id="wi-popup-frequency" name="frequency" class="text">
                    <option value="session"<?php echo $p['frequency'] === 'session' ? ' selected' : ''; ?>>每个会话一次</option>
                    <option value="day"<?php echo $p['frequency'] === 'day' ? ' selected' : ''; ?>>每天一次</option>
                    <option value="once"<?php echo $p['frequency'] === 'once' ? ' selected' : ''; ?>>仅展示一次</option>
                    <option value="always"<?php echo $p['frequency'] === 'always' ? ' selected' : ''; ?>>每次页面加载</option>
                </select>
            </div>
        </div>
        <div class="wi-form-grid">
            <div class="wi-form-row">
                <label for="wi-popup-delay">延迟（毫秒）</label>
                <input type="number" id="wi-popup-delay" name="delay" class="text" min="0" step="100" value="<?php echo (int) $p['delay']; ?>">
            </div>
            <div class="wi-form-row">
                <label for="wi-popup-start">开始时间</label>
                <input type="datetime-local" id="wi-popup-start" name="start_at" class="text" value="<?php echo wiadmin_h(wiadmin_dt_input($p['start_at'])); ?>">
            </div>
            <div class="wi-form-row">
                <label for="wi-popup-end">结束时间</label>
                <input type="datetime-local" id="wi-popup-end" name="end_at" class="text" value="<?php echo wiadmin_h(wiadmin_dt_input($p['end_at'])); ?>">
            </div>
        </div>
        <div class="wi-form-grid">
            <div class="wi-form-row">
                <label for="wi-popup-priority">优先级（越大越优先）</label>
                <input type="number" id="wi-popup-priority" name="priority" class="text" value="<?php echo (int) $p['priority']; ?>">
            </div>
            <div class="wi-form-row">
                <label>状态</label>
                <label class="wi-check"><input type="checkbox" name="enabled" value="1"<?php echo !empty($p['enabled']) ? ' checked' : ''; ?>> 启用</label>
            </div>
        </div>
        <div class="wi-form-actions">
            <button type="submit" class="btn primary"><?php echo $p['id'] > 0 ? '保存修改' : '创建弹窗'; ?></button>
            <a class="btn" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/popups.php')); ?>">取消</a>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="wi-card">
    <div class="wi-card-head">
        <h3>弹窗列表（<?php echo count($popups); ?>）</h3>
    </div>
    <?php if (empty($popups)): ?>
        <p class="wi-empty">还没有弹窗，点击“新增弹窗”创建第一条公告或活动弹窗。</p>
    <?php else: ?>
        <table class="wi-table">
            <thead>
            <tr>
                <th>标题</th><th>页面</th><th>访客</th><th>频率</th><th>位置</th><th>延迟</th><th>优先级</th><th>状态</th><th>更新时间</th><th>操作</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($popups as $popup): ?>
                <tr>
                    <td><strong><?php echo wiadmin_h($popup['title']); ?></strong></td>
                    <td><?php echo wiadmin_h(wiadmin_pages_label((string) $popup['pages'])); ?></td>
                    <td><?php echo ['all' => '全部', 'guest' => '未登录', 'logged' => '已登录'][$popup['audience']] ?? wiadmin_h($popup['audience']); ?></td>
                    <td><?php echo ['always' => '每次', 'session' => '每会话', 'day' => '每天', 'once' => '一次'][$popup['frequency']] ?? wiadmin_h($popup['frequency']); ?></td>
                    <td><?php echo ['center' => '居中', 'top' => '顶部', 'bottom' => '底部'][$popup['position']] ?? wiadmin_h($popup['position']); ?></td>
                    <td><?php echo (int) $popup['delay']; ?> ms</td>
                    <td><?php echo (int) $popup['priority']; ?></td>
                    <td><?php echo !empty($popup['enabled']) ? wiadmin_badge('启用', 'green') : wiadmin_badge('停用', 'gray'); ?></td>
                    <td><?php echo wiadmin_h(wiadmin_dt($popup['updated'])); ?></td>
                    <td class="wi-actions">
                        <a href="<?php echo wiadmin_h(rtrim((string) $options->siteUrl, '/') . '/?wi_popup_preview=' . (int) $popup['id']); ?>" target="_blank" rel="noopener">前台预览</a>
                        <a href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/popups.php') . '&action=edit&id=' . (int) $popup['id']); ?>">编辑</a>
                        <a href="<?php $security->index('/action/wiadmin?do=popup-toggle&id=' . (int) $popup['id']); ?>"><?php echo !empty($popup['enabled']) ? '停用' : '启用'; ?></a>
                        <a class="wi-danger" data-confirm="确认删除弹窗“<?php echo wiadmin_h($popup['title']); ?>”？" href="<?php $security->index('/action/wiadmin?do=popup-delete&id=' . (int) $popup['id']); ?>">删除</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<?php include __DIR__ . '/_bottom.php'; ?>

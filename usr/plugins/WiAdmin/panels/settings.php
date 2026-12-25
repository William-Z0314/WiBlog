<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

use TypechoPlugin\WiAdmin\Db;

$settings = Db::settings(true);
$display = Db::displaySettings(true);
$dbAdapter = '';
try {
    $dbAdapter = Db::db()->getAdapterName();
} catch (\Throwable $e) {
}

$tabs = [
    'general' => '运营与安全',
    'list'    => '文章列表与缩略图',
    'post'    => '文章内容页',
];
$activeTab = strtolower(trim((string) $request->get('tab', 'general')));
if (!isset($tabs[$activeTab])) {
    $activeTab = 'general';
}

$cssFile = dirname(__DIR__) . '/assets/studio-builder.css';
$jsFile = dirname(__DIR__) . '/assets/studio-builder.js';
$cssVer = is_file($cssFile) ? (string) @filemtime($cssFile) : Db::VERSION;
$jsVer = is_file($jsFile) ? (string) @filemtime($jsFile) : Db::VERSION;

$settingsJsConfig = [
    'uploadUrl' => $security->getIndex('/action/wiadmin?do=media-paste-upload'),
];

include __DIR__ . '/_top.php';
?>
<link rel="stylesheet" href="<?php $options->pluginUrl('WiAdmin/assets/studio-builder.css?v=' . $cssVer); ?>">

<div class="wi-card" style="margin-bottom:14px;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;padding:12px 16px;">
    <div>
        <strong>全新「主题设置中心」与「可视化自定义器」已上线</strong>
        <div class="wi-help" style="margin-top:2px;">涵盖 11 大分组（基本/安全/SEO/布局5子项/高级筛选/搜索/登录注册/广告/邮件/优化/备份）与多端实时预览编排，与本页列表/文章页设置双向同步。</div>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <a class="wi-btn wi-btn-primary" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/theme-settings.php')); ?>">进入完整主题设置中心 ↗</a>
        <a class="wi-btn" href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/customizer.php')); ?>">打开可视化自定义器</a>
    </div>
</div>

<nav class="wsb-tabs" aria-label="站点设置分类">
    <?php foreach ($tabs as $tKey => $tLabel): ?>
        <a href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/settings.php') . '&tab=' . $tKey); ?>"<?php echo $activeTab === $tKey ? ' class="is-active"' : ''; ?>>
            <?php echo wiadmin_h($tLabel); ?>
        </a>
    <?php endforeach; ?>
</nav>

<?php if ($activeTab === 'general'): ?>
<div class="wi-toolbar">
    <span class="wi-toolbar-tip">WiAdmin 负责运营增强与视觉布局；基础站点设置可在系统设置菜单中修改。</span>
</div>

<div class="wi-grid-2">
    <section class="wi-card wi-form-card">
        <div class="wi-card-head"><h3>运营与安全设置</h3></div>
        <form method="post" action="<?php $security->index('/action/wiadmin?do=settings-save'); ?>" class="wi-form">
            <div class="wi-form-row">
                <label>全局弹窗</label>
                <label class="wi-check"><input type="checkbox" name="popup_enabled" value="1"<?php echo (string) $settings['popup_enabled'] === '1' ? ' checked' : ''; ?>> 启用前台全局弹窗</label>
            </div>
            <div class="wi-form-row">
                <label>登录保护</label>
                <label class="wi-check"><input type="checkbox" name="login_protect" value="1"<?php echo (string) $settings['login_protect'] === '1' ? ' checked' : ''; ?>> 启用登录失败限制与封禁拦截</label>
                <p class="wi-help">关闭后不会记录登录失败，也不会锁定 IP 或用户名；已封禁用户仍会被拦截。</p>
            </div>
            <div class="wi-form-grid">
                <div class="wi-form-row">
                    <label for="wi-set-max">窗口内最大失败次数</label>
                    <input type="number" id="wi-set-max" name="login_max_attempts" class="text" min="1" max="100" value="<?php echo (int) $settings['login_max_attempts']; ?>">
                </div>
                <div class="wi-form-row">
                    <label for="wi-set-lock">锁定时长（分钟）</label>
                    <input type="number" id="wi-set-lock" name="login_lock_minutes" class="text" min="1" max="1440" value="<?php echo (int) $settings['login_lock_minutes']; ?>">
                </div>
                <div class="wi-form-row">
                    <label for="wi-set-log">日志保留天数</label>
                    <input type="number" id="wi-set-log" name="log_retention_days" class="text" min="1" max="3650" value="<?php echo (int) $settings['log_retention_days']; ?>">
                </div>
            </div>
            <div class="wi-form-row">
                <label for="wi-set-width">页面宽度比例</label>
                <?php
                $widthRatio = (int) ($settings['site_width_ratio'] ?? 75);
                if (!in_array($widthRatio, Db::WIDTH_RATIOS, true)) {
                    $widthRatio = 75;
                }
                ?>
                <select id="wi-set-width" name="site_width_ratio" class="text">
                    <?php foreach (Db::WIDTH_RATIOS as $opt): ?>
                        <option value="<?php echo $opt; ?>"<?php echo $widthRatio === $opt ? ' selected' : ''; ?>><?php echo $opt; ?>%<?php echo $opt === 75 ? '（默认）' : ''; ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="wi-help">仅作用于桌面端 &gt;1024px，移动端自动 100% 满宽。</p>
            </div>
            <div class="wi-form-actions">
                <button type="submit" class="btn primary">保存设置</button>
            </div>
        </form>
    </section>

    <section class="wi-card">
        <div class="wi-card-head"><h3>站点与系统信息</h3></div>
        <table class="wi-table wi-kv">
            <tbody>
            <tr><th>站点名称</th><td><?php echo wiadmin_h($options->title); ?></td></tr>
            <tr><th>站点地址</th><td><?php echo wiadmin_h($options->siteUrl); ?></td></tr>
            <tr><th>WiBlog 核心版本</th><td><?php echo wiadmin_h($options->version); ?></td></tr>
            <tr><th>PHP 版本</th><td><?php echo wiadmin_h(PHP_VERSION); ?></td></tr>
            <tr><th>数据库适配器</th><td><?php echo wiadmin_h($dbAdapter !== '' ? $dbAdapter : '未知'); ?></td></tr>
            <tr><th>当前主题</th><td><?php echo wiadmin_h($options->theme); ?></td></tr>
            <tr><th>WiAdmin 版本</th><td><?php echo wiadmin_h(Db::VERSION); ?></td></tr>
            </tbody>
        </table>
        <div class="wi-quick">
            <a class="wi-btn" href="<?php echo wiadmin_h($options->adminUrl('options-general.php', true)); ?>">基础设置</a>
            <a class="wi-btn" href="<?php echo wiadmin_h($options->adminUrl('options-discussion.php', true)); ?>">评论设置</a>
            <a class="wi-btn" href="<?php echo wiadmin_h($options->adminUrl('options-reading.php', true)); ?>">阅读设置</a>
            <a class="wi-btn" href="<?php echo wiadmin_h($options->adminUrl('options-permalink.php', true)); ?>">永久链接</a>
            <a class="wi-btn" href="<?php echo wiadmin_h($options->adminUrl('options-theme.php', true)); ?>">设置外观</a>
        </div>
    </section>
</div>

<?php elseif ($activeTab === 'list'): ?>
<form method="post" action="<?php $security->index('/action/wiadmin?do=display-settings-save'); ?>" class="wi-form">
    <input type="hidden" name="section" value="list">
    <section class="wsb-settings-card">
        <div class="wsb-settings-head">
            <div>
                <h3>文章列表与缩略图设置</h3>
                <p>统一控制全站首页、分类归档与搜索结果的文章卡片比例、列数、缩略图策略及翻页模式。</p>
            </div>
            <button type="submit" class="wi-btn wi-btn-primary">保存设置</button>
        </div>

        <!-- 1. 文章随机缩略图 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">文章随机缩略图</div>
            <div class="wsb-setting-ctrl" id="wsbRandomThumbsGallery">
                <input type="hidden" name="random_thumbs_json" id="wsbRandomThumbsJson" value="<?php echo wiadmin_h(json_encode($display['random_thumbs'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>">
                <input type="file" id="wsbRandomThumbsFile" accept="image/*" multiple style="display:none">
                <div class="wsb-gallery-bar">
                    <button type="button" id="wsbRandomThumbsUploadBtn" class="wi-btn wi-btn-primary">上传图片（支持多选）</button>
                    <input type="text" id="wsbRandomThumbsUrlInput" class="wsb-gallery-url-input" placeholder="或粘贴图片 URL 后点击添加">
                    <button type="button" id="wsbRandomThumbsAddUrlBtn" class="wi-btn wi-btn-s">添加 URL</button>
                    <button type="button" id="wsbRandomThumbsClearBtn" class="wi-btn wi-btn-s wi-danger">清空图集</button>
                </div>
                <div id="wsbRandomThumbsGrid" class="wsb-gallery-grid"></div>
                <p class="wsb-setting-desc">不设置则不启用；建议添加 5~10 张。设置随机缩略图集后将自动启用，对没有封面图的文章按文章 ID 稳定绑定随机封面。</p>
            </div>
        </div>

        <!-- 2. 缩略图显示模式 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">缩略图显示模式</div>
            <div class="wsb-setting-ctrl">
                <div class="wsb-radio-pills">
                    <?php
                    $fitOptions = [
                        'cover'   => 'cover：自适应铺满',
                        'auto'    => 'auto：原图大小',
                        'contain' => 'contain：缩放全图',
                    ];
                    foreach ($fitOptions as $val => $label):
                    ?>
                        <label class="wsb-radio-pill">
                            <input type="radio" name="thumb_fit" value="<?php echo wiadmin_h($val); ?>"<?php echo $display['thumb_fit'] === $val ? ' checked' : ''; ?>>
                            <span><?php echo wiadmin_h($label); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- 3. 缩略图对齐模式 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">缩略图对齐模式</div>
            <div class="wsb-setting-ctrl">
                <div class="wsb-radio-pills">
                    <?php
                    $posOptions = [
                        'left top'      => '左上',
                        'right top'     => '右上',
                        'center top'    => '中上',
                        'center center' => '居中',
                        'center bottom' => '中下',
                        'left bottom'   => '左下',
                        'right bottom'  => '右下',
                    ];
                    foreach ($posOptions as $val => $label):
                    ?>
                        <label class="wsb-radio-pill">
                            <input type="radio" name="thumb_position" value="<?php echo wiadmin_h($val); ?>"<?php echo $display['thumb_position'] === $val ? ' checked' : ''; ?>>
                            <span><?php echo wiadmin_h($label); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <p class="wsb-setting-desc">在自适应裁剪缩略图时，优先保留对齐方向的画面主体。</p>
            </div>
        </div>

        <!-- 4. 自动抓取第一张图片 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">自动抓取第一张图片</div>
            <div class="wsb-setting-ctrl">
                <label class="wsb-switch">
                    <input type="checkbox" name="auto_first_image" value="1"<?php echo !empty($display['auto_first_image']) ? ' checked' : ''; ?>>
                    <span class="wsb-switch-track"></span>
                    <span class="wsb-switch-state"><?php echo !empty($display['auto_first_image']) ? '启用' : '禁用'; ?></span>
                </label>
                <p class="wsb-setting-desc">文章未设置自定义封面图时，自动提取正文中的第一张图片作为列表缩略图。</p>
            </div>
        </div>

        <!-- 5. 关闭上传自动裁剪缩放 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">关闭上传图片尺寸裁剪</div>
            <div class="wsb-setting-ctrl">
                <label class="wsb-switch">
                    <input type="checkbox" name="disable_upload_crop" value="1"<?php echo !empty($display['disable_upload_crop']) ? ' checked' : ''; ?>>
                    <span class="wsb-switch-track"></span>
                    <span class="wsb-switch-state"><?php echo !empty($display['disable_upload_crop']) ? '启用' : '禁用'; ?></span>
                </label>
                <p class="wsb-setting-desc">开启后，编辑器与后台上传图片将跳过最大宽度等比缩放，完整保留原图分辨率。</p>
            </div>
        </div>

        <!-- 6. 全站默认缩略图尺寸比例 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">全站默认缩略图尺寸比例</div>
            <div class="wsb-setting-ctrl">
                <div class="wsb-ratio-grid">
                    <?php
                    $ratios = [
                        '2/3'  => ['label' => '2x3',  'w' => 64, 'h' => 96],
                        '3/4'  => ['label' => '3x4',  'w' => 64, 'h' => 84],
                        '1/1'  => ['label' => '1x1',  'w' => 64, 'h' => 64],
                        '4/3'  => ['label' => '4x3',  'w' => 64, 'h' => 48],
                        '3/2'  => ['label' => '3x2',  'w' => 64, 'h' => 42],
                        '16/9' => ['label' => '16x9', 'w' => 64, 'h' => 36],
                        '21/9' => ['label' => '21x9', 'w' => 64, 'h' => 28],
                    ];
                    foreach ($ratios as $val => $r):
                    ?>
                        <label class="wsb-ratio-card">
                            <input type="radio" name="thumb_ratio" value="<?php echo wiadmin_h($val); ?>"<?php echo $display['thumb_ratio'] === $val ? ' checked' : ''; ?>>
                            <span class="wsb-ratio-box" style="width:<?php echo (int) $r['w']; ?>px;height:<?php echo (int) $r['h']; ?>px;">
                                <?php echo wiadmin_h($r['label']); ?>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <p class="wsb-setting-desc">常见推荐 3:2 或 16:9 宽屏比例；1:1 适合正方形资源卡片，2:3 / 3:4 适合竖版海报。</p>
            </div>
        </div>

        <!-- 7. 全站默认文章列表展示风格 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">全站默认文章列表展示风格</div>
            <div class="wsb-setting-ctrl">
                <div class="wsb-visual-grid">
                    <label class="wsb-visual-card">
                        <input type="radio" name="list_style" value="grid"<?php echo $display['list_style'] === 'grid' ? ' checked' : ''; ?>>
                        <span class="wsb-visual-frame">
                            <svg width="84" height="58" viewBox="0 0 84 58" fill="none">
                                <rect x="4" y="4" width="76" height="30" rx="4" fill="currentColor" opacity="0.22"/>
                                <rect x="4" y="40" width="54" height="5" rx="2" fill="currentColor" opacity="0.45"/>
                                <rect x="4" y="49" width="34" height="4" rx="2" fill="currentColor" opacity="0.25"/>
                            </svg>
                            <span class="wsb-visual-caption">网格卡片</span>
                        </span>
                    </label>
                    <label class="wsb-visual-card">
                        <input type="radio" name="list_style" value="poster"<?php echo $display['list_style'] === 'poster' ? ' checked' : ''; ?>>
                        <span class="wsb-visual-frame">
                            <svg width="84" height="58" viewBox="0 0 84 58" fill="none">
                                <rect x="4" y="4" width="76" height="50" rx="5" fill="currentColor" opacity="0.26"/>
                                <rect x="4" y="34" width="76" height="20" rx="4" fill="currentColor" opacity="0.48"/>
                                <rect x="10" y="40" width="46" height="4" rx="2" fill="#fff" opacity="0.9"/>
                                <rect x="10" y="47" width="28" height="3" rx="1.5" fill="#fff" opacity="0.65"/>
                            </svg>
                            <span class="wsb-visual-caption">大图海报</span>
                        </span>
                    </label>
                    <label class="wsb-visual-card">
                        <input type="radio" name="list_style" value="list"<?php echo $display['list_style'] === 'list' ? ' checked' : ''; ?>>
                        <span class="wsb-visual-frame">
                            <svg width="112" height="58" viewBox="0 0 112 58" fill="none">
                                <rect x="4" y="6" width="38" height="46" rx="4" fill="currentColor" opacity="0.26"/>
                                <rect x="48" y="10" width="58" height="6" rx="2" fill="currentColor" opacity="0.5"/>
                                <rect x="48" y="22" width="48" height="4" rx="2" fill="currentColor" opacity="0.28"/>
                                <rect x="48" y="30" width="36" height="4" rx="2" fill="currentColor" opacity="0.22"/>
                                <rect x="48" y="44" width="22" height="4" rx="2" fill="currentColor" opacity="0.32"/>
                                <rect x="84" y="44" width="22" height="4" rx="2" fill="currentColor" opacity="0.32"/>
                            </svg>
                            <span class="wsb-visual-caption">图文列表</span>
                        </span>
                    </label>
                    <label class="wsb-visual-card">
                        <input type="radio" name="list_style" value="minimal"<?php echo $display['list_style'] === 'minimal' ? ' checked' : ''; ?>>
                        <span class="wsb-visual-frame">
                            <svg width="112" height="58" viewBox="0 0 112 58" fill="none">
                                <rect x="6" y="10" width="96" height="6" rx="2" fill="currentColor" opacity="0.5"/>
                                <rect x="6" y="23" width="76" height="4" rx="2" fill="currentColor" opacity="0.26"/>
                                <rect x="6" y="36" width="90" height="5" rx="2" fill="currentColor" opacity="0.42"/>
                                <rect x="6" y="46" width="30" height="4" rx="2" fill="currentColor" opacity="0.24"/>
                                <rect x="78" y="46" width="24" height="4" rx="2" fill="currentColor" opacity="0.24"/>
                            </svg>
                            <span class="wsb-visual-caption">极简文字</span>
                        </span>
                    </label>
                </div>
                <p class="wsb-setting-desc">支持网格卡片、大图海报（标题浮于图片底部）、横排图文列表与无图极简风格。</p>
            </div>
        </div>

        <!-- 8. 全站默认文章列表展示列数 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">全站默认文章列表展示列数</div>
            <div class="wsb-setting-ctrl">
                <div class="wsb-visual-grid">
                    <?php for ($cols = 1; $cols <= 6; $cols++): ?>
                        <?php
                        $gap = 3;
                        $pad = 5;
                        $innerW = 64 - $pad * 2;
                        $rectW = ($innerW - $gap * ($cols - 1)) / $cols;
                        ?>
                        <label class="wsb-visual-card">
                            <input type="radio" name="list_columns" value="<?php echo $cols; ?>"<?php echo (int) $display['list_columns'] === $cols ? ' checked' : ''; ?>>
                            <span class="wsb-visual-frame">
                                <svg width="64" height="48" viewBox="0 0 64 48" fill="none">
                                    <rect x="1" y="1" width="62" height="46" rx="4" fill="currentColor" opacity="0.16"/>
                                    <?php for ($i = 0; $i < $cols; $i++): ?>
                                        <rect x="<?php echo round($pad + $i * ($rectW + $gap), 2); ?>" y="7" width="<?php echo round($rectW, 2); ?>" height="18" rx="1.5" fill="#fff" opacity="0.95"/>
                                    <?php endfor; ?>
                                    <text x="32" y="41" text-anchor="middle" font-size="13" font-weight="700" fill="currentColor"><?php echo $cols; ?></text>
                                </svg>
                                <span class="wsb-visual-caption"><?php echo $cols; ?> 列</span>
                            </span>
                        </label>
                    <?php endfor; ?>
                </div>
                <p class="wsb-setting-desc">桌面端默认展示列数，平板与手机端自动响应式降级适配。</p>
            </div>
        </div>

        <!-- 9. 全站文章列表辅助信息显示 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">全站文章列表辅助信息显示</div>
            <div class="wsb-setting-ctrl">
                <div class="wsb-check-group">
                    <label class="wsb-check-item"><input type="checkbox" name="list_show_cat" value="1"<?php echo !empty($display['list_show_cat']) ? ' checked' : ''; ?>> 显示分类</label>
                    <label class="wsb-check-item"><input type="checkbox" name="list_show_excerpt" value="1"<?php echo !empty($display['list_show_excerpt']) ? ' checked' : ''; ?>> 显示摘要</label>
                    <label class="wsb-check-item"><input type="checkbox" name="list_show_badge" value="1"<?php echo !empty($display['list_show_badge']) ? ' checked' : ''; ?>> 显示置顶 / 专栏徽章</label>
                    <label class="wsb-check-item"><input type="checkbox" name="list_show_meta_bar" value="1"<?php echo !empty($display['list_show_meta_bar']) ? ' checked' : ''; ?>> 显示时间、阅读数与点赞栏</label>
                </div>
            </div>
        </div>

        <!-- 10. 列表辅助信息开关 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">列表辅助信息明细开关</div>
            <div class="wsb-setting-ctrl">
                <div class="wsb-check-group">
                    <label class="wsb-check-item"><input type="checkbox" name="meta_show_date" value="1"<?php echo !empty($display['meta_show_date']) ? ' checked' : ''; ?>> 显示日期时间</label>
                    <label class="wsb-check-item"><input type="checkbox" name="meta_show_likes" value="1"<?php echo !empty($display['meta_show_likes']) ? ' checked' : ''; ?>> 显示点赞数</label>
                    <label class="wsb-check-item"><input type="checkbox" name="meta_show_views" value="1"<?php echo !empty($display['meta_show_views']) ? ' checked' : ''; ?>> 显示阅读量</label>
                    <label class="wsb-check-item"><input type="checkbox" name="meta_show_comments" value="1"<?php echo !empty($display['meta_show_comments']) ? ' checked' : ''; ?>> 显示评论数</label>
                    <label class="wsb-check-item"><input type="checkbox" name="meta_show_reading" value="1"<?php echo !empty($display['meta_show_reading']) ? ' checked' : ''; ?>> 显示阅读时长</label>
                </div>
            </div>
        </div>

        <!-- 11. 网站翻页风格模式 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">网站翻页风格模式</div>
            <div class="wsb-setting-ctrl">
                <div class="wsb-radio-pills">
                    <?php
                    $pagOptions = [
                        'loadmore'   => '点击按钮加载更多',
                        'infinite'   => '下拉自动加载更多',
                        'pagination' => '上/下页翻页按钮',
                    ];
                    foreach ($pagOptions as $val => $label):
                    ?>
                        <label class="wsb-radio-pill">
                            <input type="radio" name="pagination_mode" value="<?php echo wiadmin_h($val); ?>"<?php echo $display['pagination_mode'] === $val ? ' checked' : ''; ?>>
                            <span><?php echo wiadmin_h($label); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="wsb-settings-foot">
            <span class="wi-muted">保存后会自动刷新全站数据缓存与 Nginx 页面缓存，前台立即生效。</span>
            <button type="submit" class="wi-btn wi-btn-primary">保存文章列表设置</button>
        </div>
    </section>
</form>

<?php elseif ($activeTab === 'post'): ?>
<form method="post" action="<?php $security->index('/action/wiadmin?do=display-settings-save'); ?>" class="wi-form">
    <input type="hidden" name="section" value="post">
    <section class="wsb-settings-card">
        <div class="wsb-settings-head">
            <div>
                <h3>文章内容页设置</h3>
                <p>控制文章详情页布局结构、顶部媒体与元信息、侧边栏目录导航、底部版权声明、交互按钮及关联推荐。</p>
            </div>
            <button type="submit" class="wi-btn wi-btn-primary">保存设置</button>
        </div>

        <!-- 1. 内容页展示风格 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">内容页展示风格</div>
            <div class="wsb-setting-ctrl">
                <div class="wsb-visual-grid">
                    <label class="wsb-visual-card">
                        <input type="radio" name="post_style" value="standard"<?php echo $display['post_style'] === 'standard' ? ' checked' : ''; ?>>
                        <span class="wsb-visual-frame">
                            <svg width="88" height="62" viewBox="0 0 88 62" fill="none">
                                <rect x="4" y="6" width="54" height="50" rx="3" fill="currentColor" opacity="0.22"/>
                                <rect x="10" y="12" width="34" height="5" rx="2" fill="#fff" opacity="0.9"/>
                                <rect x="10" y="21" width="42" height="3" rx="1.5" fill="currentColor" opacity="0.35"/>
                                <rect x="10" y="28" width="42" height="3" rx="1.5" fill="currentColor" opacity="0.35"/>
                                <rect x="10" y="35" width="30" height="3" rx="1.5" fill="currentColor" opacity="0.35"/>
                                <rect x="62" y="6" width="22" height="50" rx="3" fill="currentColor" opacity="0.32"/>
                            </svg>
                            <span class="wsb-visual-caption">标准侧栏</span>
                        </span>
                    </label>
                    <label class="wsb-visual-card">
                        <input type="radio" name="post_style" value="centered"<?php echo $display['post_style'] === 'centered' ? ' checked' : ''; ?>>
                        <span class="wsb-visual-frame">
                            <svg width="88" height="62" viewBox="0 0 88 62" fill="none">
                                <rect x="4" y="6" width="80" height="12" rx="3" fill="currentColor" opacity="0.36"/>
                                <rect x="24" y="10" width="40" height="4" rx="2" fill="#fff" opacity="0.9"/>
                                <rect x="14" y="22" width="60" height="34" rx="3" fill="currentColor" opacity="0.22"/>
                                <rect x="20" y="28" width="48" height="3" rx="1.5" fill="currentColor" opacity="0.38"/>
                                <rect x="20" y="35" width="48" height="3" rx="1.5" fill="currentColor" opacity="0.38"/>
                                <rect x="20" y="42" width="32" height="3" rx="1.5" fill="currentColor" opacity="0.38"/>
                            </svg>
                            <span class="wsb-visual-caption">居中沉浸</span>
                        </span>
                    </label>
                    <label class="wsb-visual-card">
                        <input type="radio" name="post_style" value="resource_top"<?php echo $display['post_style'] === 'resource_top' ? ' checked' : ''; ?>>
                        <span class="wsb-visual-frame">
                            <svg width="88" height="62" viewBox="0 0 88 62" fill="none">
                                <rect x="4" y="6" width="54" height="16" rx="3" fill="currentColor" opacity="0.4"/>
                                <rect x="8" y="10" width="16" height="8" rx="2" fill="#fff" opacity="0.9"/>
                                <rect x="28" y="11" width="24" height="3" rx="1.5" fill="#fff" opacity="0.85"/>
                                <rect x="4" y="25" width="54" height="31" rx="3" fill="currentColor" opacity="0.22"/>
                                <rect x="62" y="6" width="22" height="50" rx="3" fill="currentColor" opacity="0.32"/>
                            </svg>
                            <span class="wsb-visual-caption">顶部资源栏</span>
                        </span>
                    </label>
                </div>
                <p class="wsb-setting-desc">顶部资源栏风格启用后，包含资源信息/下载/测评参数的文章会自动在正文顶部展示汇总卡片。</p>
            </div>
        </div>

        <!-- 2. 文章内容新布局（Tab 切换） -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">文章内容新布局</div>
            <div class="wsb-setting-ctrl">
                <label class="wsb-switch">
                    <input type="checkbox" name="post_tab_layout" value="1"<?php echo !empty($display['post_tab_layout']) ? ' checked' : ''; ?>>
                    <span class="wsb-switch-track"></span>
                    <span class="wsb-switch-state"><?php echo !empty($display['post_tab_layout']) ? '启用' : '禁用'; ?></span>
                </label>
                <p class="wsb-setting-desc">开启后，详情页将提供「正文内容 / 评论讨论」等 Tab 切换栏，无需长距离滑动即可快速直达评论。</p>
            </div>
        </div>

        <!-- 3. 内容页视频播放器 LOGO -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">内容页视频播放器 LOGO</div>
            <div class="wsb-setting-ctrl">
                <div class="wsb-media-field">
                    <input type="file" id="wsbVideoLogoFile" accept="image/*" style="display:none">
                    <div class="wsb-media-row">
                        <input type="text" id="wsbVideoLogoInput" name="video_logo" class="text" value="<?php echo wiadmin_h($display['video_logo']); ?>" placeholder="留空不显示水印 Logo，支持上传 PNG/SVG/WebP">
                        <button type="button" id="wsbVideoLogoUploadBtn" class="wi-btn wi-btn-s">上传 Logo</button>
                        <button type="button" id="wsbVideoLogoClearBtn" class="wi-btn wi-btn-s">清空</button>
                    </div>
                    <div id="wsbVideoLogoPreview" class="wsb-media-preview"<?php echo $display['video_logo'] !== '' ? '' : ' hidden'; ?>>
                        <img src="<?php echo wiadmin_h($display['video_logo']); ?>" alt="视频播放器 Logo 预览">
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. 文章页面面包屑导航 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">文章页面面包屑导航</div>
            <div class="wsb-setting-ctrl">
                <label class="wsb-switch">
                    <input type="checkbox" name="show_breadcrumb" value="1"<?php echo !empty($display['show_breadcrumb']) ? ' checked' : ''; ?>>
                    <span class="wsb-switch-track"></span>
                    <span class="wsb-switch-state"><?php echo !empty($display['show_breadcrumb']) ? '启用' : '禁用'; ?></span>
                </label>
            </div>
        </div>

        <!-- 5. 文章内容顶部显示小组件 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">文章内容顶部显示小组件</div>
            <div class="wsb-setting-ctrl">
                <div class="wsb-check-group">
                    <label class="wsb-check-item"><input type="checkbox" name="top_show_date" value="1"<?php echo !empty($display['top_show_date']) ? ' checked' : ''; ?>> 显示日期时间</label>
                    <label class="wsb-check-item"><input type="checkbox" name="top_show_cat" value="1"<?php echo !empty($display['top_show_cat']) ? ' checked' : ''; ?>> 显示分类</label>
                    <label class="wsb-check-item"><input type="checkbox" name="top_show_views" value="1"<?php echo !empty($display['top_show_views']) ? ' checked' : ''; ?>> 显示阅读量</label>
                    <label class="wsb-check-item"><input type="checkbox" name="top_show_likes" value="1"<?php echo !empty($display['top_show_likes']) ? ' checked' : ''; ?>> 显示点赞数</label>
                    <label class="wsb-check-item"><input type="checkbox" name="top_show_reading" value="1"<?php echo !empty($display['top_show_reading']) ? ' checked' : ''; ?>> 显示阅读时长</label>
                    <label class="wsb-check-item"><input type="checkbox" name="top_show_comments" value="1"<?php echo !empty($display['top_show_comments']) ? ' checked' : ''; ?>> 显示评论数</label>
                </div>
            </div>
        </div>

        <!-- 6. 文章内容顶部显示媒体预览播放器 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">文章内容顶部显示媒体预览播放器</div>
            <div class="wsb-setting-ctrl">
                <label class="wsb-switch">
                    <input type="checkbox" name="show_top_media" value="1"<?php echo !empty($display['show_top_media']) ? ' checked' : ''; ?>>
                    <span class="wsb-switch-track"></span>
                    <span class="wsb-switch-state"><?php echo !empty($display['show_top_media']) ? '启用' : '禁用'; ?></span>
                </label>
                <p class="wsb-setting-desc">默认开启；当文章配置了视频或音频媒体字段时，进入文章内页自动加载顶部预览播放器。</p>
            </div>
        </div>

        <!-- 7. 文章内容侧边栏 H 目录导航 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">文章内容侧边栏 H 目录导航</div>
            <div class="wsb-setting-ctrl">
                <label class="wsb-switch">
                    <input type="checkbox" name="show_sidebar_toc" value="1"<?php echo !empty($display['show_sidebar_toc']) ? ' checked' : ''; ?>>
                    <span class="wsb-switch-track"></span>
                    <span class="wsb-switch-state"><?php echo !empty($display['show_sidebar_toc']) ? '启用' : '禁用'; ?></span>
                </label>
                <p class="wsb-setting-desc">开启后，自动根据文章内容中的 H1、H2、H3 标题生成文章目录，点击可快速平滑滚动定位。</p>
            </div>
        </div>

        <!-- 8. 文章内容底部版权信息 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">文章内容底部版权信息</div>
            <div class="wsb-setting-ctrl">
                <textarea id="wsbCopyrightText" name="copyright_text" class="text" rows="3" placeholder="留空则不显示版权声明"><?php echo wiadmin_h($display['copyright_text']); ?></textarea>
                <div class="wsb-chip-bar">
                    <span class="wi-muted">点击插入变量：</span>
                    <button type="button" class="wsb-chip-btn" data-insert-token="{title}">{title} 文章标题</button>
                    <button type="button" class="wsb-chip-btn" data-insert-token="{author}">{author} 作者昵称</button>
                    <button type="button" class="wsb-chip-btn" data-insert-token="{site}">{site} 站点名称</button>
                    <button type="button" class="wsb-chip-btn" data-insert-token="{url}">{url} 原文链接</button>
                </div>
                <p class="wsb-setting-desc">不填写则不显示版权声明框。</p>
            </div>
        </div>

        <!-- 9. 文章内容底部本文标签 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">文章内容底部本文标签</div>
            <div class="wsb-setting-ctrl">
                <label class="wsb-switch">
                    <input type="checkbox" name="show_bottom_tags" value="1"<?php echo !empty($display['show_bottom_tags']) ? ' checked' : ''; ?>>
                    <span class="wsb-switch-track"></span>
                    <span class="wsb-switch-state"><?php echo !empty($display['show_bottom_tags']) ? '启用' : '禁用'; ?></span>
                </label>
            </div>
        </div>

        <!-- 10. 文章内容底部显示本文作者信息 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">文章内容底部显示本文作者信息</div>
            <div class="wsb-setting-ctrl">
                <label class="wsb-switch">
                    <input type="checkbox" name="show_bottom_author" value="1"<?php echo !empty($display['show_bottom_author']) ? ' checked' : ''; ?>>
                    <span class="wsb-switch-track"></span>
                    <span class="wsb-switch-state"><?php echo !empty($display['show_bottom_author']) ? '启用' : '禁用'; ?></span>
                </label>
            </div>
        </div>

        <!-- 11. 文章内容底部功能按钮 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">文章内容底部功能按钮</div>
            <div class="wsb-setting-ctrl">
                <div class="wsb-check-group">
                    <label class="wsb-check-item"><input type="checkbox" name="btn_share" value="1"<?php echo !empty($display['btn_share']) ? ' checked' : ''; ?>> 分享按钮</label>
                    <label class="wsb-check-item"><input type="checkbox" name="btn_copy" value="1"<?php echo !empty($display['btn_copy']) ? ' checked' : ''; ?>> 复制链接按钮</label>
                    <label class="wsb-check-item"><input type="checkbox" name="btn_like" value="1"<?php echo !empty($display['btn_like']) ? ' checked' : ''; ?>> 点赞按钮</label>
                </div>
            </div>
        </div>

        <!-- 12. 文章页底部上下篇翻页导航 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">文章页底部上下篇翻页导航</div>
            <div class="wsb-setting-ctrl">
                <label class="wsb-switch">
                    <input type="checkbox" name="show_prev_next" value="1"<?php echo !empty($display['show_prev_next']) ? ' checked' : ''; ?>>
                    <span class="wsb-switch-track"></span>
                    <span class="wsb-switch-state"><?php echo !empty($display['show_prev_next']) ? '启用' : '禁用'; ?></span>
                </label>
            </div>
        </div>

        <!-- 13. 文章底部展示相关文章数量 -->
        <div class="wsb-setting-row">
            <div class="wsb-setting-label">文章底部展示相关文章数量</div>
            <div class="wsb-setting-ctrl">
                <input type="number" name="related_count" class="text" min="0" max="12" value="<?php echo (int) $display['related_count']; ?>" style="max-width:140px;">
                <p class="wsb-setting-desc">填写 0 则关闭；启用后根据当前文章的标签与分类获取相关文章（最多 12 篇），无相关文章时自动隐藏。</p>
            </div>
        </div>

        <div class="wsb-settings-foot">
            <span class="wi-muted">保存后会自动刷新全站数据缓存与 Nginx 页面缓存，前台立即生效。</span>
            <button type="submit" class="wi-btn wi-btn-primary">保存文章内容页设置</button>
        </div>
    </section>
</form>
<?php endif; ?>

<script>
window.WiSettingsConfig = <?php echo json_encode($settingsJsConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
</script>
<script src="<?php $options->pluginUrl('WiAdmin/assets/studio-builder.js?v=' . $jsVer); ?>"></script>

<?php include __DIR__ . '/_bottom.php'; ?>

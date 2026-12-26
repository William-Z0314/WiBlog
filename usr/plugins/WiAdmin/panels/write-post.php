<?php
/**
 * WiAdmin 新版文章写作台（对齐 WiBlog 主题视觉系统）
 *
 * 权限策略（四重防护）：
 * 1. 禁止直接 HTTP 访问本文件（必须经由 Typecho 后台 extending.php 进入）
 * 2. 强制要求已登录，未登录重定向至登录页
 * 3. 强制要求 administrator 角色（普通用户 subscriber / contributor / editor 一律 403 拒绝）
 * 4. 菜单注册级别为 administrator，非管理员不可见
 */

if (!defined('__TYPECHO_ADMIN__')) {
    http_response_code(403);
    exit('Forbidden');
}

use Typecho\Common;
use Typecho\Date;
use Typecho\Db as TypechoDb;
use TypechoPlugin\WiAdmin\Db;
use Utils\Helper;
use Widget\Contents\Attachment\Related as AttachmentRelated;
use Widget\Contents\Post\Edit as PostEdit;
use Widget\Metas\Category\Rows as CategoryRows;

if (!isset($user) || !$user->hasLogin()) {
    $loginUrl = Common::url('login.php?referer=' . urlencode($request->getRequestUrl()), $options->adminUrl);
    $response->redirect($loginUrl);
}

// 强权限门禁：仅允许管理员访问，普通用户（subscriber/contributor/editor）返回 403
$user->pass('administrator');

Db::ensureTables();

$h = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};

$post = PostEdit::alloc()->prepare();
$isEditing = $post->have();
$cid = $isEditing ? (int) $post->cid : 0;

// 读取当前文章自定义字段值（兼容已有与新建文章）
$db = Db::db();
$fieldMap = [];
if ($cid > 0) {
    $fRows = $db->fetchAll(
        $db->select('name', 'type', 'str_value', 'int_value', 'float_value')
            ->from('table.fields')
            ->where('cid = ?', $cid)
    ) ?: [];
    foreach ($fRows as $fr) {
        $fname = (string) $fr['name'];
        $ftype = (string) $fr['type'];
        if ($ftype === 'int') {
            $fieldMap[$fname] = (string) (int) $fr['int_value'];
        } elseif ($ftype === 'float') {
            $fieldMap[$fname] = (string) $fr['float_value'];
        } else {
            $fieldMap[$fname] = (string) $fr['str_value'];
        }
    }
}

$wiShopActive = class_exists('\\TypechoPlugin\\WiShop\\Db') && \TypechoPlugin\WiShop\Db::isEnabled();
$shopFieldKeys = [
    'shop_price', 'shop_vip_rate', 'shop_close_novip_pay', 'shop_boosvip_free',
    'shop_paynum', 'shop_status', 'shop_downurls', 'shop_demourl', 'shop_diy_btn',
    'shop_extra_info', 'shop_video_enabled', 'shop_video_free', 'shop_video_list',
];

$themeFieldKeys = ['thumb', 'views', 'seo_title', 'seo_desc', 'ai_summary', 'outdated_status', 'series_id', 'likes', 'bgm_url', 'bgm_title', 'bgm_autoplay'];
if ($wiShopActive) {
    $themeFieldKeys = array_merge($themeFieldKeys, $shopFieldKeys);
}

$shopDefaults = [];
if ($wiShopActive) {
    try {
        $shopDefaults = \TypechoPlugin\WiShop\Db::settings();
    } catch (\Throwable $e) {
        $shopDefaults = [];
    }
}
$shopVal = static function (string $key, string $fallback = '') use ($fieldMap, $isEditing, $shopDefaults): string {
    if (array_key_exists($key, $fieldMap)) {
        return (string) $fieldMap[$key];
    }
    if (!$isEditing && array_key_exists('default_' . $key, $shopDefaults)) {
        $dv = $shopDefaults['default_' . $key];
        return is_array($dv) ? (string) json_encode($dv, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $dv;
    }
    if (!$isEditing && array_key_exists($key, $shopDefaults)) {
        $dv = $shopDefaults[$key];
        return is_array($dv) ? (string) json_encode($dv, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $dv;
    }
    return $fallback;
};
$fShopPrice = $shopVal('shop_price', '');
$fShopVipRate = $shopVal('shop_vip_rate', '0.5');
$fShopCloseNovip = $shopVal('shop_close_novip_pay', '0') === '1' ? '1' : '0';
$fShopBoosFree = $shopVal('shop_boosvip_free', '0') === '1' ? '1' : '0';
$fShopPaynum = $shopVal('shop_paynum', '0');
$fShopStatus = $shopVal('shop_status', '0') === '1' ? '1' : '0';
$fShopDownurls = $shopVal('shop_downurls', '[]');
$fShopDemourl = $shopVal('shop_demourl', '');
$fShopDiyBtn = $shopVal('shop_diy_btn', '');
$fShopExtraInfo = $shopVal('shop_extra_info', '[]');
$fShopVideoEnabled = $shopVal('shop_video_enabled', '0') === '1' ? '1' : '0';
$fShopVideoFree = $shopVal('shop_video_free', '0') === '1' ? '1' : '0';
$fShopVideoList = $shopVal('shop_video_list', '[]');
$fThumb = $fieldMap['thumb'] ?? '';
$fViews = $fieldMap['views'] ?? '0';
$fSeoTitle = $fieldMap['seo_title'] ?? '';
$fSeoDesc = $fieldMap['seo_desc'] ?? '';
$fAiSummary = $fieldMap['ai_summary'] ?? '';
$fOutdated = $fieldMap['outdated_status'] ?? 'auto';
if (!in_array($fOutdated, ['auto', 'valid', 'expired'], true)) {
    $fOutdated = 'auto';
}
$fSeriesId = $fieldMap['series_id'] ?? '';
$fLikes = $fieldMap['likes'] ?? '0';
$fBgmUrl = $fieldMap['bgm_url'] ?? '';
$fBgmTitle = $fieldMap['bgm_title'] ?? '';
$fBgmAutoplay = ($fieldMap['bgm_autoplay'] ?? '1') === '0' ? '0' : '1';

// 保留非主题默认的扩展自定义字段，避免保存时丢失
$extraFields = [];
foreach ($post->getFieldItems() as $ef) {
    $ename = (string) ($ef['name'] ?? '');
    if ($ename !== '' && !in_array($ename, $themeFieldKeys, true)) {
        $extraFields[] = $ef;
    }
}

// 分类、常用标签与系列专栏数据
$selectedCatIds = $isEditing ? array_map('intval', array_column($post->categories, 'mid')) : [];
$seriesList = Db::seriesList();

$popularTags = $db->fetchAll(
    $db->select('name', 'count')
        ->from('table.metas')
        ->where('type = ?', 'tag')
        ->order('count', TypechoDb::SORT_DESC)
        ->limit(30)
) ?: [];

// 附件列表
$attachments = [];
$attWidget = AttachmentRelated::alloc(['parentId' => $cid]);
while ($attWidget->next()) {
    $attInfo = $attWidget->attachment;
    $attachments[] = [
        'cid'     => (int) $attWidget->cid,
        'title'   => (string) $attWidget->title,
        'url'     => $attInfo ? (string) $attInfo->url : '',
        'isImage' => $attInfo ? (bool) $attInfo->isImage : false,
        'size'    => $attInfo ? (int) $attInfo->size : 0,
    ];
}

// 固定链接模板展示
$permalink = Common::url($options->routingTable['post']['url'], $options->index);
[, $permalinkNoScheme] = explode(':', $permalink, 2);
$permalinkDisplay = preg_replace('/\[([_a-z0-9-]+)[^\]]*\]/i', '{\1}', ltrim($permalinkNoScheme, '/'));
if ($isEditing) {
    $permalinkDisplay = preg_replace_callback(
        '/\{(cid|category|year|month|day)\}/i',
        static function ($m) use ($post) {
            return $post->getRouterParam($m[1]);
        },
        $permalinkDisplay
    );
}

$classicUrl = Common::url('write-post.php?classic=1' . ($cid > 0 ? '&cid=' . $cid : ''), $options->adminUrl);
$manageUrl = Common::url('manage-posts.php', $options->adminUrl);
$seriesManageUrl = Helper::url('WiAdmin/panels/series.php');
$integrationsUrl = Helper::url('WiAdmin/panels/integrations.php');

$statusLabel = '新建文章';
$statusTone = 'neutral';
if ($post->draft) {
    $statusLabel = ($post->draft['cid'] != $post->cid) ? '修订草稿' : '草稿';
    $statusTone = 'warning';
} elseif ($isEditing) {
    $st = (string) $post->status;
    if ($st === 'publish' && strlen((string) ($post->password ?? '')) === 0) {
        $statusLabel = '已发布';
        $statusTone = 'success';
    } elseif ($st === 'private') {
        $statusLabel = '私密';
        $statusTone = 'muted';
    } elseif ($st === 'hidden') {
        $statusLabel = '隐藏';
        $statusTone = 'muted';
    } elseif (strlen((string) ($post->password ?? '')) > 0) {
        $statusLabel = '密码保护';
        $statusTone = 'warning';
    } elseif ($st === 'waiting') {
        $statusLabel = '待审核';
        $statusTone = 'warning';
    }
}

$studioConfig = [
    'uploadUrl'      => $security->getIndex('/action/wiadmin?do=media-paste-upload'),
    'aiUrl'          => $security->getIndex('/action/wiadmin?do=ai-generate'),
    'cid'            => $cid,
    'aiEnabled'      => (string) Db::setting('ai_enabled', '0') === '1',
    'webpEnabled'    => (string) Db::setting('upload_webp_enabled', '1') === '1',
    'defaultThumb'   => Common::url('usr/themes/wi-blog/assets/img/thumb.webp', $options->siteUrl),
    'siteUrl'        => rtrim((string) $options->siteUrl, '/'),
    'integrationsUrl'=> $integrationsUrl,
];

$cssFile = dirname(__DIR__) . '/assets/studio-editor.css';
$jsFile = dirname(__DIR__) . '/assets/studio-editor.js';
$cssVer = is_file($cssFile) ? (string) @filemtime($cssFile) : Db::VERSION;
$jsVer = is_file($jsFile) ? (string) @filemtime($jsFile) : Db::VERSION;

include __TYPECHO_ROOT_DIR__ . '/admin/header.php';
include __TYPECHO_ROOT_DIR__ . '/admin/menu.php';
?>
<meta name="color-scheme" content="light dark">
<script>
(function(){
  try {
    var saved = localStorage.getItem('wi-theme');
    var m = document.querySelector('meta[name="color-scheme"]');
    if (saved === 'dark' || saved === 'light') {
      document.documentElement.setAttribute('data-theme', saved);
      if (m) m.content = saved;
    } else if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
      document.documentElement.setAttribute('data-theme', 'dark');
    }
  } catch (e) {}
})();
</script>
<link rel="stylesheet" href="<?php echo $h(Common::url('WiAdmin/assets/studio-editor.css?v=' . $cssVer, $options->pluginUrl)); ?>">

<div class="wi-studio-shell" id="wiStudioRoot">
    <form class="wi-studio-form" id="wiStudioForm" action="<?php $security->index('/action/contents-post-edit'); ?>" method="post" name="write_post">
        <input type="hidden" name="cid" id="wiCidInput" value="<?php echo $cid > 0 ? $cid : ''; ?>">
        <?php if ($post->draft): ?>
            <input type="hidden" name="draft" value="<?php echo (int) $post->draft['cid']; ?>">
        <?php endif; ?>
        <?php if ($options->markdown && (!$isEditing || $post->isMarkdown)): ?>
            <input type="hidden" name="markdown" value="1">
        <?php endif; ?>

        <!-- 顶部吸顶工作栏 -->
        <header class="wi-studio-topbar" role="banner">
            <div class="wi-studio-top-left">
                <a class="wi-sbtn wi-sbtn-ghost" href="<?php echo $h($manageUrl); ?>" title="返回文章管理">
                    <svg class="wi-sicon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
                    <span>文章列表</span>
                </a>
                <span class="wi-sbadge wi-sbadge-<?php echo $h($statusTone); ?>"><?php echo $h($statusLabel); ?></span>
                <?php if ($isEditing && $post->permalink): ?>
                    <a class="wi-studio-permalink-chip" href="<?php echo $h($post->permalink); ?>" target="_blank" rel="noopener" title="新窗口查看线上文章">
                        <span>#<?php echo $cid; ?></span>
                        <svg class="wi-sicon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                    </a>
                <?php endif; ?>
                <span class="wi-studio-metrics" id="wiWordStats" aria-live="polite">0 字 · 约 1 分钟</span>
            </div>

            <div class="wi-studio-top-center" role="group" aria-label="视图切换">
                <button type="button" class="wi-seg-btn is-active" data-view="write" aria-pressed="true">写作</button>
                <button type="button" class="wi-seg-btn" data-view="split" aria-pressed="false">分栏预览</button>
                <button type="button" class="wi-seg-btn" data-view="preview" aria-pressed="false">纯预览</button>
            </div>

            <div class="wi-studio-top-right">
                <button type="button" class="wi-sbtn wi-sbtn-icon" id="wiToggleSidebar" title="折叠 / 展开右侧属性栏" aria-expanded="true" aria-controls="wiStudioInspector">
                    <svg class="wi-sicon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="15" y1="3" x2="15" y2="21"/></svg>
                </button>
                <button type="button" class="wi-sbtn wi-sbtn-icon" id="wiToggleTheme" title="切换浅色 / 暗黑模式" aria-label="切换明暗模式">
                    <svg class="wi-sicon wi-icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                    <svg class="wi-sicon wi-icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
                </button>
                <a class="wi-sbtn wi-sbtn-ghost" href="<?php echo $h($classicUrl); ?>" title="切换回 WiBlog 经典备份写作页">
                    <span>经典备份页</span>
                </a>
                <button type="submit" name="do" value="save" id="btn-save" class="wi-sbtn wi-sbtn-ghost">保存草稿</button>
                <button type="submit" name="do" value="publish" id="btn-submit" class="wi-sbtn wi-sbtn-primary">
                    <?php echo $isEditing ? '更新文章' : '发布文章'; ?>
                </button>
            </div>
        </header>

        <?php if ($post->draft): ?>
            <div class="wi-studio-banner">
                <?php if ($post->draft['cid'] != $post->cid): ?>
                    <?php $postModifyDate = new Date($post->draft['modified']); ?>
                    <span>你正在编辑保存于 <?php echo $h($postModifyDate->word()); ?> 的修订版草稿。</span>
                    <a href="<?php echo $h($security->getIndex('/action/contents-post-edit?do=deleteDraft&cid=' . $post->cid)); ?>">放弃并删除该修订版</a>
                <?php else: ?>
                    <span>当前正在编辑未发布的草稿，点击右上角「发布文章」后将公开展示。</span>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- 主体双栏工作区 -->
        <div class="wi-studio-body" id="wiStudioBody" data-view="write">
            <!-- 左侧主画布 -->
            <section class="wi-studio-canvas" aria-label="文章编辑区">
                <div class="wi-canvas-head">
                    <label for="title" class="sr-only">文章标题</label>
                    <input
                        type="text"
                        id="title"
                        name="title"
                        class="wi-title-input"
                        autocomplete="off"
                        placeholder="输入文章标题，清晰概括核心主题…"
                        value="<?php echo $h($post->title); ?>"
                        required
                    >
                    <div class="wi-slug-bar">
                        <span class="wi-slug-label">链接</span>
                        <span class="wi-slug-prefix"><?php echo $h(preg_replace('/\{slug\}.*$/i', '', $permalinkDisplay)); ?></span>
                        <label for="slug" class="sr-only">网址缩略名</label>
                        <input
                            type="text"
                            id="slug"
                            name="slug"
                            class="wi-slug-input"
                            autocomplete="off"
                            placeholder="自动生成或自定义 slug"
                            value="<?php echo $h($post->slug ?? ''); ?>"
                        >
                    </div>
                </div>

                <!-- 一体化 Markdown + WiBlog 短代码工具栏 -->
                <div class="wi-toolbar" id="wiToolbar" role="toolbar" aria-label="排版与短代码工具栏">
                    <div class="wi-tb-group">
                        <button type="button" class="wi-tb-btn" data-md="h2" title="二级标题">H2</button>
                        <button type="button" class="wi-tb-btn" data-md="h3" title="三级标题">H3</button>
                        <button type="button" class="wi-tb-btn" data-md="bold" title="粗体 (Ctrl+B)"><strong>B</strong></button>
                        <button type="button" class="wi-tb-btn" data-md="italic" title="斜体 (Ctrl+I)"><em>I</em></button>
                        <button type="button" class="wi-tb-btn" data-md="code" title="行内代码">&lt;/&gt;</button>
                        <button type="button" class="wi-tb-btn" data-md="codeblock" title="代码块">代码块</button>
                        <button type="button" class="wi-tb-btn" data-md="quote" title="引用">引用</button>
                        <button type="button" class="wi-tb-btn" data-md="ul" title="无序列表">列表</button>
                        <button type="button" class="wi-tb-btn" data-md="table" title="表格">表格</button>
                        <button type="button" class="wi-tb-btn" data-md="link" title="插入链接">链接</button>
                    </div>

                    <span class="wi-tb-sep" aria-hidden="true"></span>

                    <div class="wi-tb-group">
                        <button type="button" class="wi-tb-btn" data-sc="ri-login-hide" title="插入 [ri-login-hide] 登录可见">登录可见</button>
                        <button type="button" class="wi-tb-btn" data-sc="ri-reply-hide" title="插入 [ri-reply-hide] 评论可见">评论可见</button>
                        <button type="button" class="wi-tb-btn" data-sc="ri-alerts" title="插入 [ri-alerts] 提示框">提示框</button>
                        <button type="button" class="wi-tb-btn" data-sc="ri-buttons" title="插入 [ri-buttons] 按钮">按钮</button>
                        <button type="button" class="wi-tb-btn" data-sc="wi-vps" title="插入 [wi-vps] VPS 卡片">VPS卡片</button>
                        <button type="button" class="wi-tb-btn" data-sc="wi-pros-cons" title="插入 [wi-pros-cons] 优缺点对比">优缺点</button>
                        <button type="button" class="wi-tb-btn" data-sc="wi-cardlink" title="插入 [wi-cardlink] 外链卡片">外链卡</button>
                        <button type="button" class="wi-tb-btn" data-sc="wi-coupon" title="插入 [wi-coupon] 优惠券">优惠券</button>
                        <button type="button" class="wi-tb-btn" data-sc="wi-probe" title="插入 [wi-probe] 探针节点">探针</button>
                    </div>

                    <span class="wi-tb-sep" aria-hidden="true"></span>

                    <div class="wi-tb-group">
                        <input type="file" id="wiBodyImageInput" accept="image/jpeg,image/png,image/webp,image/gif,image/svg+xml" multiple hidden>
                        <button type="button" class="wi-tb-btn wi-tb-accent" id="wiUploadImgBtn" title="上传图片（支持直接粘贴或拖拽到编辑区）">
                            <?php echo $studioConfig['webpEnabled'] ? '传图 · WebP' : '传图'; ?>
                        </button>
                        <button type="button" class="wi-tb-btn wi-tb-accent" data-sc="wi-video" title="插入 Bilibili 视频或原生 MP4/WebM 视频（一键播放）">
                            插入视频
                        </button>
                        <button type="button" class="wi-tb-btn wi-tb-accent" data-sc="wi-audio" title="插入原生音频或网易云音乐播放器">
                            插入音频
                        </button>
                        <button type="button" class="wi-tb-btn wi-tb-ai" id="wiToolbarAiBtn" title="使用 AI 自动提炼测评速览">
                            AI 速览
                        </button>
                    </div>

                    <span class="wi-tb-status" id="wiEditorStatus" aria-live="polite">支持粘贴 / 拖拽图片自动上传</span>
                </div>

                <!-- 写作与预览双工作面 -->
                <div class="wi-editor-panes">
                    <div class="wi-pane-write">
                        <label for="text" class="sr-only">文章正文（Markdown）</label>
                        <textarea
                            id="text"
                            name="text"
                            class="wi-editor-textarea"
                            autocomplete="off"
                            spellcheck="false"
                            placeholder="开始撰写 Markdown 正文… 支持直接粘贴截图或拖入图片（自动 WebP 压缩），按 Ctrl/Cmd + S 快速存草稿。"
                        ><?php echo htmlspecialchars((string) $post->text, ENT_QUOTES, 'UTF-8'); ?></textarea>
                    </div>
                    <div class="wi-pane-preview" aria-label="实时预览">
                        <div class="wi-preview-head">
                            <span>WiBlog 风格实时预览</span>
                            <small>短代码以结构化占位卡呈现</small>
                        </div>
                        <article class="wi-preview-article" id="wiPreviewOutput"></article>
                    </div>
                </div>
            </section>

            <!-- 右侧分组卡片属性栏 -->
            <aside class="wi-studio-inspector" id="wiStudioInspector" aria-label="文章属性设置">
                <!-- 卡片 1：发布与分类 -->
                <section class="wi-icard">
                    <h2 class="wi-icard-title">发布与分类</h2>

                    <div class="wi-field">
                        <div class="wi-field-head">
                            <label for="date">发布日期</label>
                            <button type="button" class="wi-link-btn" id="wiSetNowBtn">设为当前</button>
                        </div>
                        <input
                            type="text"
                            id="date"
                            name="date"
                            class="wi-input wi-mono"
                            autocomplete="off"
                            placeholder="YYYY-MM-DD HH:MM（留空为立即）"
                            value="<?php echo ($isEditing && $post->created > 0) ? $h($post->date->format('Y-m-d H:i')) : ''; ?>"
                        >
                    </div>

                    <div class="wi-field">
                        <div class="wi-field-head">
                            <label for="wiCatFilter">分类目录</label>
                            <span class="wi-field-hint" id="wiCatCount">已选 <?php echo count($selectedCatIds); ?> 项</span>
                        </div>
                        <input type="search" id="wiCatFilter" class="wi-input wi-input-sm" placeholder="筛选分类名称…">
                        <div class="wi-cat-list" id="wiCatList">
                            <?php CategoryRows::alloc()->to($category); ?>
                            <?php while ($category->next()): ?>
                                <?php $mid = (int) $category->mid; ?>
                                <?php $lvl = (int) $category->levels; ?>
                                <label class="wi-cat-item" style="--lvl: <?php echo $lvl; ?>;" data-cat-name="<?php echo $h(mb_strtolower((string) $category->name, 'UTF-8')); ?>">
                                    <input
                                        type="checkbox"
                                        name="category[]"
                                        value="<?php echo $mid; ?>"
                                        <?php echo in_array($mid, $selectedCatIds, true) ? 'checked' : ''; ?>
                                    >
                                    <span><?php echo $h($category->name); ?></span>
                                </label>
                            <?php endwhile; ?>
                        </div>
                    </div>

                    <div class="wi-field">
                        <label for="wiTagDraft">文章标签</label>
                        <input type="hidden" id="tags" name="tags" value="<?php echo $isEditing ? $h($post->tags(',', false)) : ''; ?>">
                        <div class="wi-tag-box" id="wiTagBox">
                            <div class="wi-tag-chips" id="wiTagChips"></div>
                            <input type="text" id="wiTagDraft" class="wi-tag-draft" placeholder="输入标签按回车或逗号添加">
                        </div>
                        <?php if (!empty($popularTags)): ?>
                            <div class="wi-tag-suggest" aria-label="常用标签快速添加">
                                <?php foreach (array_slice($popularTags, 0, 12) as $pt): ?>
                                    <button type="button" class="wi-tag-pill" data-add-tag="<?php echo $h($pt['name']); ?>">+ <?php echo $h($pt['name']); ?></button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="wi-field">
                        <label for="visibility">公开度</label>
                        <select id="visibility" name="visibility" class="wi-select">
                            <option value="publish"<?php echo (($post->status == 'publish' && !$post->password) || !$post->status) ? ' selected' : ''; ?>>公开（所有人可见）</option>
                            <option value="private"<?php echo ($post->status == 'private') ? ' selected' : ''; ?>>私密（仅管理员可见）</option>
                            <option value="hidden"<?php echo ($post->status == 'hidden') ? ' selected' : ''; ?>>隐藏（不出现在列表）</option>
                            <option value="password"<?php echo (strlen((string) ($post->password ?? '')) > 0) ? ' selected' : ''; ?>>密码保护</option>
                            <option value="waiting"<?php echo ($post->status == 'waiting') ? ' selected' : ''; ?>>待审核</option>
                        </select>
                        <div class="wi-pwd-wrap" id="wiPwdWrap" <?php echo strlen((string) ($post->password ?? '')) > 0 ? '' : 'hidden'; ?>>
                            <label for="protect-pwd" class="sr-only">访问密码</label>
                            <input type="text" name="password" id="protect-pwd" class="wi-input" value="<?php echo $h($post->password ?? ''); ?>" placeholder="设置文章访问密码" autocomplete="off">
                        </div>
                    </div>
                </section>

                <!-- 卡片 2：封面、专栏与时效性 -->
                <section class="wi-icard">
                    <h2 class="wi-icard-title">封面与专题属性</h2>

                    <div class="wi-field">
                        <div class="wi-field-head">
                            <label for="wiFieldThumb">封面缩略图</label>
                            <div class="wi-inline-links">
                                <button type="button" class="wi-link-btn" id="wiExtractThumbBtn">提取首图</button>
                                <button type="button" class="wi-link-btn" id="wiUploadThumbBtn">上传封面</button>
                            </div>
                        </div>
                        <input type="file" id="wiThumbFileInput" accept="image/jpeg,image/png,image/webp,image/gif" hidden>
                        <div class="wi-thumb-preview" id="wiThumbPreview">
                            <img id="wiThumbImg" src="<?php echo $h($fThumb !== '' ? $fThumb : $studioConfig['defaultThumb']); ?>" alt="封面预览">
                            <span class="wi-thumb-badge" id="wiThumbBadge"><?php echo $fThumb !== '' ? '自定义封面' : '默认占位图'; ?></span>
                        </div>
                        <input type="text" id="wiFieldThumb" name="fields[thumb]" class="wi-input wi-mono" value="<?php echo $h($fThumb); ?>" placeholder="/usr/uploads/... 或留空自动提取">
                    </div>

                    <div class="wi-field">
                        <div class="wi-field-head">
                            <label for="wiFieldSeries">所属系列专栏</label>
                            <a class="wi-link-btn" href="<?php echo $h($seriesManageUrl); ?>" target="_blank" rel="noopener">管理专栏</a>
                        </div>
                        <select id="wiFieldSeries" name="fields[series_id]" class="wi-select">
                            <option value="">不归属任何专栏</option>
                            <?php foreach ($seriesList as $ser): ?>
                                <?php $sid = (string) (int) $ser['id']; ?>
                                <option value="<?php echo $h($sid); ?>"<?php echo ($fSeriesId === $sid) ? ' selected' : ''; ?>>
                                    #<?php echo $h($sid); ?> · <?php echo $h($ser['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="wi-field">
                        <label for="wiFieldOutdated">时效性提示状态</label>
                        <select id="wiFieldOutdated" name="fields[outdated_status]" class="wi-select">
                            <option value="auto"<?php echo $fOutdated === 'auto' ? ' selected' : ''; ?>>自动（超 180 天显示温和提示）</option>
                            <option value="valid"<?php echo $fOutdated === 'valid' ? ' selected' : ''; ?>>强制有效（不显示过时提示）</option>
                            <option value="expired"<?php echo $fOutdated === 'expired' ? ' selected' : ''; ?>>已失效 / 已下架（红色警示）</option>
                        </select>
                    </div>
                </section>

                <!-- 卡片 2.5：文章背景音乐（BGM） -->
                <section class="wi-icard">
                    <div class="wi-icard-head">
                        <h2 class="wi-icard-title">文章背景音乐（BGM）</h2>
                        <button type="button" class="wi-link-btn" id="wiUploadBgmBtn">上传音频</button>
                    </div>
                    <input type="file" id="wiBgmFileInput" accept="audio/mpeg,audio/mp4,audio/ogg,audio/wav,audio/flac,audio/aac,.mp3,.m4a,.ogg,.wav,.flac" hidden>

                    <div class="wi-field">
                        <label for="wiFieldBgmUrl">音频地址 / 网易云链接或 ID</label>
                        <input
                            type="text"
                            id="wiFieldBgmUrl"
                            name="fields[bgm_url]"
                            class="wi-input wi-mono"
                            value="<?php echo $h($fBgmUrl); ?>"
                            placeholder="点右上角上传 MP3/M4A，或填直链/免费网易云 ID"
                        >
                        <span class="wi-field-hint">支持 50MB 内本地音频（推荐）；网易云 VIP/版权曲会被官方外链禁止播放</span>
                    </div>

                    <div class="wi-field">
                        <label for="wiFieldBgmTitle">悬浮窗显示曲名</label>
                        <input
                            type="text"
                            id="wiFieldBgmTitle"
                            name="fields[bgm_title]"
                            class="wi-input"
                            value="<?php echo $h($fBgmTitle); ?>"
                            placeholder="留空默认显示“文章背景音乐”"
                        >
                    </div>

                    <div class="wi-field">
                        <label for="wiFieldBgmAutoplay">播放方式</label>
                        <select id="wiFieldBgmAutoplay" name="fields[bgm_autoplay]" class="wi-select">
                            <option value="1"<?php echo $fBgmAutoplay === '1' ? ' selected' : ''; ?>>打开文章自动播放（支持悬浮暂停）</option>
                            <option value="0"<?php echo $fBgmAutoplay === '0' ? ' selected' : ''; ?>>仅手动点击悬浮窗播放</option>
                        </select>
                    </div>
                </section>

                <?php if ($wiShopActive): ?>
                <!-- 卡片 2.5：WiShop 商城与付费资源字段（仅启用 WiShop 时展示） -->
                <details class="wi-icard wi-icard-details"<?php echo ($fShopStatus === '1' || $fShopPrice !== '' || $fShopVideoEnabled === '1') ? ' open' : ''; ?>>
                    <summary class="wi-icard-summary">
                        <span>商城与付费资源（WiShop）</span>
                        <span class="wi-field-hint"><?php echo $fShopStatus === '1' ? '已启用下载' : '可选'; ?></span>
                    </summary>
                    <div class="wi-icard-details-body" id="wiShopFieldsBox">
                        <div class="wi-grid-2">
                            <div class="wi-field">
                                <label for="wiShopPrice">售价（站内币，空=免费/非商品）</label>
                                <input type="text" id="wiShopPrice" name="fields[shop_price]" class="wi-input wi-mono" value="<?php echo $h($fShopPrice); ?>" placeholder="如 10 或 0">
                            </div>
                            <div class="wi-field">
                                <label for="wiShopVipRate">VIP 折扣（0=免费，0.5=5折，1=原价）</label>
                                <input type="text" id="wiShopVipRate" name="fields[shop_vip_rate]" class="wi-input wi-mono" value="<?php echo $h($fShopVipRate); ?>" placeholder="0.5">
                            </div>
                        </div>

                        <div class="wi-grid-2">
                            <div class="wi-field">
                                <label for="wiShopStatus">付费下载模块</label>
                                <select id="wiShopStatus" name="fields[shop_status]" class="wi-select">
                                    <option value="0"<?php echo $fShopStatus !== '1' ? ' selected' : ''; ?>>关闭</option>
                                    <option value="1"<?php echo $fShopStatus === '1' ? ' selected' : ''; ?>>启用下载模块</option>
                                </select>
                            </div>
                            <div class="wi-field">
                                <label for="wiShopPaynum">已售数量</label>
                                <input type="number" min="0" id="wiShopPaynum" name="fields[shop_paynum]" class="wi-input wi-mono" value="<?php echo $h($fShopPaynum); ?>">
                            </div>
                        </div>

                        <div class="wi-grid-2">
                            <div class="wi-field">
                                <label for="wiShopCloseNovip">普通用户限制</label>
                                <select id="wiShopCloseNovip" name="fields[shop_close_novip_pay]" class="wi-select">
                                    <option value="0"<?php echo $fShopCloseNovip !== '1' ? ' selected' : ''; ?>>允许普通用户购买</option>
                                    <option value="1"<?php echo $fShopCloseNovip === '1' ? ' selected' : ''; ?>>禁止普通用户购买（仅 VIP）</option>
                                </select>
                            </div>
                            <div class="wi-field">
                                <label for="wiShopBoosFree">永久会员特权</label>
                                <select id="wiShopBoosFree" name="fields[shop_boosvip_free]" class="wi-select">
                                    <option value="0"<?php echo $fShopBoosFree !== '1' ? ' selected' : ''; ?>>按 VIP 折扣计算</option>
                                    <option value="1"<?php echo $fShopBoosFree === '1' ? ' selected' : ''; ?>>永久会员免费</option>
                                </select>
                            </div>
                        </div>

                        <div class="wi-field">
                            <div class="wi-field-head">
                                <span class="wi-field-label">资源下载地址列表</span>
                                <button type="button" class="wi-link-btn" data-shop-rep-add="downurls">+ 添加资源</button>
                            </div>
                            <input type="hidden" name="fields[shop_downurls]" id="wiShopDownurlsJson" value="<?php echo $h($fShopDownurls); ?>">
                            <div id="wiShopDownurlsList" style="display:flex;flex-direction:column;gap:8px;"></div>
                        </div>

                        <div class="wi-field">
                            <label for="wiShopDemoUrl">演示地址 URL</label>
                            <input type="text" id="wiShopDemoUrl" name="fields[shop_demourl]" class="wi-input" value="<?php echo $h($fShopDemourl); ?>" placeholder="https://demo.example.com">
                        </div>

                        <div class="wi-field">
                            <label for="wiShopDiyBtn">自定义按钮（格式：按钮文案|URL）</label>
                            <input type="text" id="wiShopDiyBtn" name="fields[shop_diy_btn]" class="wi-input" value="<?php echo $h($fShopDiyBtn); ?>" placeholder="在线文档|https://docs.example.com">
                        </div>

                        <div class="wi-field">
                            <div class="wi-field-head">
                                <span class="wi-field-label">扩展属性（如 格式 / 版本 / 大小）</span>
                                <button type="button" class="wi-link-btn" data-shop-rep-add="extrainfo">+ 添加属性</button>
                            </div>
                            <input type="hidden" name="fields[shop_extra_info]" id="wiShopExtraInfoJson" value="<?php echo $h($fShopExtraInfo); ?>">
                            <div id="wiShopExtraInfoList" style="display:flex;flex-direction:column;gap:6px;"></div>
                        </div>

                        <div class="wi-grid-2">
                            <div class="wi-field">
                                <label for="wiShopVideoEnabled">付费音视频模块</label>
                                <select id="wiShopVideoEnabled" name="fields[shop_video_enabled]" class="wi-select">
                                    <option value="0"<?php echo $fShopVideoEnabled !== '1' ? ' selected' : ''; ?>>关闭</option>
                                    <option value="1"<?php echo $fShopVideoEnabled === '1' ? ' selected' : ''; ?>>启用付费视频列表</option>
                                </select>
                            </div>
                            <div class="wi-field">
                                <label for="wiShopVideoFree">视频免费试看</label>
                                <select id="wiShopVideoFree" name="fields[shop_video_free]" class="wi-select">
                                    <option value="0"<?php echo $fShopVideoFree !== '1' ? ' selected' : ''; ?>>需按文章权限解锁</option>
                                    <option value="1"<?php echo $fShopVideoFree === '1' ? ' selected' : ''; ?>>跳过付费免费播放</option>
                                </select>
                            </div>
                        </div>

                        <div class="wi-field">
                            <div class="wi-field-head">
                                <span class="wi-field-label">付费视频剧集列表</span>
                                <button type="button" class="wi-link-btn" data-shop-rep-add="videolist">+ 添加视频</button>
                            </div>
                            <input type="hidden" name="fields[shop_video_list]" id="wiShopVideoListJson" value="<?php echo $h($fShopVideoList); ?>">
                            <div id="wiShopVideoListBox" style="display:flex;flex-direction:column;gap:8px;"></div>
                        </div>
                    </div>
                </details>
                <script>
                (function(){
                    function esc(s){return String(s==null?'':s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');}
                    function mountRep(key, inputId, listId, fields) {
                        var input = document.getElementById(inputId);
                        var list = document.getElementById(listId);
                        var addBtn = document.querySelector('[data-shop-rep-add="' + key + '"]');
                        if (!input || !list || !addBtn) return;
                        var rows = [];
                        try { var d = JSON.parse(input.value || '[]'); if (Array.isArray(d)) rows = d; } catch (e) { rows = []; }
                        function sync(){ input.value = JSON.stringify(rows); }
                        function render(){
                            sync();
                            list.innerHTML = rows.map(function(r, i){
                                var ins = fields.map(function(f){
                                    return '<input type="text" class="wi-input wi-input-sm" data-k="' + f.k + '" value="' + esc(r[f.k] || '') + '" placeholder="' + esc(f.p) + '" style="margin-bottom:4px;">';
                                }).join('');
                                return '<div style="padding:8px;border:1px solid var(--wi-border,#e2e8f0);border-radius:6px;" data-idx="' + i + '">'
                                    + '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;font-size:12px;"><span>#' + (i+1) + '</span>'
                                    + '<button type="button" class="wi-link-btn wi-danger-link" data-del="' + i + '">删除</button></div>'
                                    + ins + '</div>';
                            }).join('');
                        }
                        list.addEventListener('input', function(e){
                            var box = e.target.closest('[data-idx]'); if (!box) return;
                            var idx = parseInt(box.getAttribute('data-idx'), 10);
                            var k = e.target.getAttribute('data-k');
                            if (k && rows[idx]) { rows[idx][k] = e.target.value; sync(); }
                        });
                        list.addEventListener('click', function(e){
                            var b = e.target.closest('[data-del]'); if (!b) return;
                            rows.splice(parseInt(b.getAttribute('data-del'), 10), 1); render();
                        });
                        addBtn.addEventListener('click', function(){
                            var item = {}; fields.forEach(function(f){ item[f.k] = ''; });
                            rows.push(item); render();
                        });
                        render();
                    }
                    mountRep('downurls', 'wiShopDownurlsJson', 'wiShopDownurlsList', [
                        {k:'name', p:'资源名称（如 百度网盘 / 本地直连）'},
                        {k:'url', p:'下载地址 URL 或相对路径'},
                        {k:'pwd', p:'提取码（选填）'}
                    ]);
                    mountRep('extrainfo', 'wiShopExtraInfoJson', 'wiShopExtraInfoList', [
                        {k:'title', p:'属性名（如 文件大小）'},
                        {k:'desc', p:'属性值（如 25.6 MB）'}
                    ]);
                    mountRep('videolist', 'wiShopVideoListJson', 'wiShopVideoListBox', [
                        {k:'title', p:'剧集标题（如 第1集）'},
                        {k:'src', p:'视频直链 URL'},
                        {k:'img', p:'封面图 URL（选填）'}
                    ]);
                })();
                </script>
                <?php endif; ?>

                <!-- 卡片 3：SEO 与 AI 测评速览 -->
                <section class="wi-icard">
                    <div class="wi-icard-head">
                        <h2 class="wi-icard-title">SEO 与 AI 测评速览</h2>
                        <button type="button" class="wi-link-btn wi-link-ai" id="wiCardAiBtn">AI 一键生成</button>
                    </div>

                    <div class="wi-field">
                        <div class="wi-field-head">
                            <label for="wiFieldAiSummary">AI 测评速览摘要</label>
                            <span class="wi-field-hint" id="wiAiLen"><?php echo mb_strlen($fAiSummary, 'UTF-8'); ?> 字</span>
                        </div>
                        <textarea id="wiFieldAiSummary" name="fields[ai_summary]" class="wi-textarea" rows="4" placeholder="展示在文章顶部结论卡片中，可点右上角 AI 一键生成或手动撰写…"><?php echo $h($fAiSummary); ?></textarea>
                    </div>

                    <div class="wi-field">
                        <div class="wi-field-head">
                            <label for="wiFieldSeoTitle">自定义 SEO 标题</label>
                            <span class="wi-field-hint" id="wiSeoTitleLen"><?php echo mb_strlen($fSeoTitle, 'UTF-8'); ?>/60</span>
                        </div>
                        <input type="text" id="wiFieldSeoTitle" name="fields[seo_title]" class="wi-input" value="<?php echo $h($fSeoTitle); ?>" placeholder="留空默认使用文章标题">
                    </div>

                    <div class="wi-field">
                        <div class="wi-field-head">
                            <label for="wiFieldSeoDesc">自定义 SEO 描述</label>
                            <span class="wi-field-hint" id="wiSeoDescLen"><?php echo mb_strlen($fSeoDesc, 'UTF-8'); ?>/160</span>
                        </div>
                        <textarea id="wiFieldSeoDesc" name="fields[seo_desc]" class="wi-textarea" rows="3" placeholder="留空优先复用 AI 速览，否则提取正文摘要"><?php echo $h($fSeoDesc); ?></textarea>
                    </div>
                </section>

                <!-- 卡片 4：高级选项、附件与自定义字段 -->
                <details class="wi-icard wi-icard-details">
                    <summary class="wi-icard-summary">
                        <span>统计、权限与附件</span>
                        <span class="wi-field-hint"><?php echo count($attachments); ?> 附件</span>
                    </summary>

                    <div class="wi-icard-details-body">
                        <div class="wi-grid-2">
                            <div class="wi-field">
                                <label for="wiFieldViews">阅读量</label>
                                <input type="number" min="0" id="wiFieldViews" name="fields[views]" class="wi-input wi-mono" value="<?php echo $h($fViews); ?>">
                            </div>
                            <div class="wi-field">
                                <label for="wiFieldLikes">点赞数</label>
                                <input type="number" min="0" id="wiFieldLikes" name="fields[likes]" class="wi-input wi-mono" value="<?php echo $h($fLikes); ?>">
                            </div>
                        </div>

                        <div class="wi-field">
                            <span class="wi-field-label">互动权限</span>
                            <div class="wi-check-stack">
                                <label class="wi-check-item">
                                    <input type="checkbox" id="allowComment" name="allowComment" value="1" <?php echo $post->allow('comment') ? 'checked' : ''; ?>>
                                    <span>允许评论</span>
                                </label>
                                <label class="wi-check-item">
                                    <input type="checkbox" id="allowPing" name="allowPing" value="1" <?php echo $post->allow('ping') ? 'checked' : ''; ?>>
                                    <span>允许被引用</span>
                                </label>
                                <label class="wi-check-item">
                                    <input type="checkbox" id="allowFeed" name="allowFeed" value="1" <?php echo $post->allow('feed') ? 'checked' : ''; ?>>
                                    <span>允许在 RSS 聚合中出现</span>
                                </label>
                            </div>
                        </div>

                        <div class="wi-field">
                            <label for="trackback">引用通告</label>
                            <textarea id="trackback" name="trackback" class="wi-textarea wi-mono" rows="2" placeholder="每行一个引用 URL"></textarea>
                        </div>

                        <div class="wi-field">
                            <div class="wi-field-head">
                                <span class="wi-field-label">文章附件</span>
                                <span class="wi-field-hint" id="wiAttCount"><?php echo count($attachments); ?> 个</span>
                            </div>
                            <ul class="wi-att-list" id="wiAttList">
                                <?php if (empty($attachments)): ?>
                                    <li class="wi-att-empty" id="wiAttEmpty">暂无附件，粘贴或拖拽图片后自动归档</li>
                                <?php else: ?>
                                    <?php foreach ($attachments as $att): ?>
                                        <li class="wi-att-item">
                                            <span class="wi-att-name" title="<?php echo $h($att['title']); ?>"><?php echo $h($att['title']); ?></span>
                                            <button type="button" class="wi-link-btn" data-insert-att="<?php echo $h($att['url']); ?>" data-att-img="<?php echo $att['isImage'] ? '1' : '0'; ?>" data-att-title="<?php echo $h($att['title']); ?>">插入</button>
                                        </li>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </ul>
                        </div>

                        <div class="wi-field">
                            <div class="wi-field-head">
                                <span class="wi-field-label">扩展自定义字段</span>
                                <button type="button" class="wi-link-btn" id="wiAddExtraField">+ 新增字段</button>
                            </div>
                            <div class="wi-extra-fields" id="wiExtraFields">
                                <?php foreach ($extraFields as $ef): ?>
                                    <?php $efType = (string) ($ef['type'] ?? 'str'); ?>
                                    <?php $efVal = (string) ($ef[($efType === 'json' ? 'str' : $efType) . '_value'] ?? ''); ?>
                                    <div class="wi-extra-row">
                                        <div class="wi-extra-top">
                                            <input type="text" name="fieldNames[]" class="wi-input wi-input-sm wi-mono" value="<?php echo $h($ef['name']); ?>" placeholder="字段名" pattern="^[_a-zA-Z][_a-zA-Z0-9]*$">
                                            <select name="fieldTypes[]" class="wi-select wi-input-sm">
                                                <option value="str"<?php echo $efType === 'str' ? ' selected' : ''; ?>>字符</option>
                                                <option value="int"<?php echo $efType === 'int' ? ' selected' : ''; ?>>整数</option>
                                                <option value="float"<?php echo $efType === 'float' ? ' selected' : ''; ?>>小数</option>
                                                <option value="json"<?php echo $efType === 'json' ? ' selected' : ''; ?>>JSON</option>
                                            </select>
                                            <button type="button" class="wi-link-btn wi-danger-link" data-remove-extra>删除</button>
                                        </div>
                                        <textarea name="fieldValues[]" class="wi-textarea wi-mono" rows="2"><?php echo $h($efVal); ?></textarea>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <?php if ($isEditing): ?>
                            <?php $modifiedDate = new Date($post->modified); ?>
                            <p class="wi-meta-footnote">
                                作者：<?php echo $h($post->author->screenName); ?> · 最后更新：<?php echo $h($modifiedDate->word()); ?>
                            </p>
                        <?php endif; ?>
                    </div>
                </details>
            </aside>
        </div>
    </form>
</div>

<!-- 原生 <dialog> 短代码参数弹窗（Modern Web Guidance 规范：零手动 focus-trap / Esc 逻辑） -->
<dialog id="wiShortcodeDialog" class="wi-dialog" closedby="any" aria-labelledby="wiDialogTitle">
    <div class="wi-dialog-card">
        <div class="wi-dialog-head">
            <h1 id="wiDialogTitle" class="wi-dialog-title">插入短代码</h1>
            <button type="button" class="wi-dialog-close" data-dialog-close aria-label="关闭弹窗">&times;</button>
        </div>
        <form id="wiDialogForm" class="wi-dialog-form">
            <div class="wi-dialog-body" id="wiDialogBody"></div>
            <div class="wi-dialog-foot">
                <button type="button" class="wi-sbtn wi-sbtn-ghost" data-dialog-close>取消</button>
                <button type="submit" class="wi-sbtn wi-sbtn-primary">插入正文</button>
            </div>
        </form>
    </div>
</dialog>

<script>window.WiStudioConfig=<?php echo json_encode($studioConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;</script>
<script defer src="<?php echo $h(Common::url('WiAdmin/assets/studio-editor.js?v=' . $jsVer, $options->pluginUrl)); ?>"></script>
<?php
include __TYPECHO_ROOT_DIR__ . '/admin/common-js.php';
include __TYPECHO_ROOT_DIR__ . '/admin/footer.php';

<?php
/**
 * WiBlog 文章详情页模板
 *
 * @package WiBlog
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

$this->need('header.php');

wi_prefetch_post_fields([(int) $this->cid]);

// 读取文章页显示配置（兼容 WiAdmin 禁用或旧版本，永不 fatal）
$displayDefaults = [
    'post_style'         => 'standard',
    'post_tab_layout'    => false,
    'video_logo'         => '',
    'show_breadcrumb'    => true,
    'top_show_cat'       => true,
    'top_show_date'      => true,
    'top_show_views'     => true,
    'top_show_likes'     => false,
    'top_show_reading'   => true,
    'top_show_comments'  => true,
    'show_top_media'     => true,
    'show_sidebar_toc'   => true,
    'copyright_text'     => '本文由 {author} 发布于 {site}，转载请注明出处并保留原文链接。',
    'show_bottom_tags'   => true,
    'show_bottom_author' => false,
    'btn_like'           => true,
    'btn_copy'           => true,
    'btn_share'          => true,
    'show_prev_next'     => true,
    'related_count'      => 4,
];

$displayRaw = [];
if (function_exists('wi_display_settings')) {
    try {
        $loadedCfg = wi_display_settings();
        if (is_array($loadedCfg)) {
            $displayRaw = $loadedCfg;
        }
    } catch (\Throwable $e) {
        $displayRaw = [];
    }
} elseif (class_exists('\TypechoPlugin\WiAdmin\Db') && method_exists('\TypechoPlugin\WiAdmin\Db', 'displaySettings')) {
    try {
        $loadedCfg = \TypechoPlugin\WiAdmin\Db::displaySettings();
        if (is_array($loadedCfg)) {
            $displayRaw = $loadedCfg;
        }
    } catch (\Throwable $e) {
        $displayRaw = [];
    }
}

$displayCfg = array_merge($displayDefaults, $displayRaw);

$cfgBool = static function ($key, $default) use ($displayCfg) {
    if (!array_key_exists($key, $displayCfg)) {
        return (bool) $default;
    }
    $val = $displayCfg[$key];
    if (is_bool($val)) {
        return $val;
    }
    if (is_int($val) || is_float($val)) {
        return $val != 0;
    }
    $str = strtolower(trim((string) $val));
    return !in_array($str, ['0', 'false', 'off', 'no', ''], true);
};

$postStyle = trim((string) ($displayCfg['post_style'] ?? 'standard'));
if (!in_array($postStyle, ['standard', 'centered', 'resource_top'], true)) {
    $postStyle = 'standard';
}
$postTabLayout = $cfgBool('post_tab_layout', false);

$rawVideoLogo = trim((string) ($displayCfg['video_logo'] ?? ''));
$videoLogo = '';
if ($rawVideoLogo !== '') {
    if (function_exists('wi_shortcode_safe_url')) {
        $videoLogo = wi_shortcode_safe_url($rawVideoLogo);
    } elseif (preg_match('#^(https?:)?//#i', $rawVideoLogo) || strpos($rawVideoLogo, '/') === 0) {
        $videoLogo = $rawVideoLogo;
    }
}

$showBreadcrumb   = $cfgBool('show_breadcrumb', true);
$topShowCat       = $cfgBool('top_show_cat', true);
$topShowDate      = $cfgBool('top_show_date', true);
$topShowViews     = $cfgBool('top_show_views', true);
$topShowLikes     = $cfgBool('top_show_likes', false);
$topShowReading   = $cfgBool('top_show_reading', true);
$topShowComments  = $cfgBool('top_show_comments', true);
$showTopMedia     = $cfgBool('show_top_media', true);
$showSidebarToc   = $cfgBool('show_sidebar_toc', true);
$showBottomTags   = $cfgBool('show_bottom_tags', true);
$showBottomAuthor = $cfgBool('show_bottom_author', false);
$btnLike          = $cfgBool('btn_like', true);
$btnCopy          = $cfgBool('btn_copy', true);
$btnShare         = $cfgBool('btn_share', true);
$showPrevNext     = $cfgBool('show_prev_next', true);

$relatedCount = isset($displayCfg['related_count']) ? intval($displayCfg['related_count']) : 4;
if ($relatedCount < 0) {
    $relatedCount = 0;
} elseif ($relatedCount > 12) {
    $relatedCount = 12;
}

$postCategories = is_array($this->categories) ? $this->categories : [];
$primaryCategory = wi_primary_category($postCategories);

$rawCover = trim((string) wi_post_field($this, 'thumb', ''));
$rawContent = (string) $this->content;
$showCover = $rawCover !== ''
    && !wi_is_default_thumb($rawCover)
    && strpos($rawContent, $rawCover) === false;

$heroThumb = wi_thumbnail($this);
$heroIsDefaultThumb = wi_is_default_thumb($heroThumb);

$sideCategories = ($postStyle !== 'centered') ? wi_top_categories(10) : [];
$authorName = trim((string) $this->author->screenName);
if ($authorName === '') {
    $authorName = 'Admin';
}
$authorAvatar = wi_theme_image('assets/img/logo.svg');
$postViews = intval(wi_views($this));
$postLikes = intval(wi_likes($this));
$readingMins = intval(wi_reading_time($rawContent));
$totalPosts = intval(wi_post_count());
$totalComments = intval(wi_comment_count());
$totalViews = intval(wi_total_views());

$createdTs = intval($this->created);
$modifiedTs = intval($this->modified);
$showUpdated = ($modifiedTs > $createdTs + 86400);

$outdatedDays = 180;
$adminClass = wi_admin_class();
if ($adminClass && method_exists($adminClass, 'setting')) {
    try {
        $cfgDays = intval($adminClass::setting('outdated_days', 180));
        if ($cfgDays > 0) {
            $outdatedDays = $cfgDays;
        }
    } catch (\Throwable $e) {
        $outdatedDays = 180;
    }
}

$outdatedInfo = function_exists('wi_outdated_info')
    ? wi_outdated_info($this, $outdatedDays)
    : ['show' => false, 'level' => 'fresh', 'days' => 0, 'message' => ''];
$aiSummary = function_exists('wi_post_field') ? wi_post_field($this, 'ai_summary', '') : '';
$seriesData = function_exists('wi_post_series') ? wi_post_series($this->cid) : null;

$bgmRawUrl = function_exists('wi_post_field') ? trim(wi_post_field($this, 'bgm_url', '')) : '';
$bgmTitle = function_exists('wi_post_field') ? trim(wi_post_field($this, 'bgm_title', '')) : '';
if ($bgmTitle === '') {
    $bgmTitle = '文章背景音乐';
}
$bgmAutoplay = (function_exists('wi_post_field') ? trim(wi_post_field($this, 'bgm_autoplay', '1')) : '1') !== '0';
$bgmNetease = ($bgmRawUrl !== '' && function_exists('wi_parse_netease_music')) ? wi_parse_netease_music($bgmRawUrl) : null;
$bgmSafeNativeUrl = ($bgmRawUrl !== '' && $bgmNetease === null && function_exists('wi_shortcode_safe_url'))
    ? wi_shortcode_safe_url($bgmRawUrl)
    : '';

// 顶部媒体预览播放器来源解析（video_url > audio_url > bgm_url > 音视频附件）
$topMedia = null;
$bgmRenderedInTopMedia = false;
if ($showTopMedia) {
    $videoRawUrl = function_exists('wi_post_field') ? trim((string) wi_post_field($this, 'video_url', '')) : '';
    $audioRawUrl = function_exists('wi_post_field') ? trim((string) wi_post_field($this, 'audio_url', '')) : '';

    if ($videoRawUrl !== '') {
        $biliInfo = function_exists('wi_parse_bilibili_video') ? wi_parse_bilibili_video($videoRawUrl) : null;
        if ($biliInfo !== null) {
            $topMedia = [
                'type'     => 'video_bili',
                'bvid'     => $biliInfo['bvid'],
                'page'     => intval($biliInfo['page']),
                'title'    => (string) $this->title,
                'from_bgm' => false,
            ];
        } else {
            $safeVideoUrl = function_exists('wi_shortcode_safe_url') ? wi_shortcode_safe_url($videoRawUrl) : $videoRawUrl;
            if ($safeVideoUrl !== '') {
                $topMedia = [
                    'type'     => 'video_native',
                    'src'      => $safeVideoUrl,
                    'title'    => (string) $this->title,
                    'from_bgm' => false,
                ];
            }
        }
    } elseif ($audioRawUrl !== '') {
        $audioNetease = function_exists('wi_parse_netease_music') ? wi_parse_netease_music($audioRawUrl) : null;
        if ($audioNetease !== null) {
            $topMedia = [
                'type'     => 'audio_netease',
                'netease'  => $audioNetease,
                'title'    => (string) $this->title,
                'from_bgm' => false,
            ];
        } else {
            $safeAudioUrl = function_exists('wi_shortcode_safe_url') ? wi_shortcode_safe_url($audioRawUrl) : $audioRawUrl;
            if ($safeAudioUrl !== '') {
                $topMedia = [
                    'type'     => 'audio_native',
                    'src'      => $safeAudioUrl,
                    'title'    => (string) $this->title,
                    'from_bgm' => false,
                ];
            }
        }
    } elseif ($bgmNetease !== null) {
        $topMedia = [
            'type'     => 'audio_netease',
            'netease'  => $bgmNetease,
            'title'    => $bgmTitle,
            'from_bgm' => true,
        ];
        $bgmRenderedInTopMedia = true;
    } elseif ($bgmSafeNativeUrl !== '') {
        $topMedia = [
            'type'     => 'audio_native',
            'src'      => $bgmSafeNativeUrl,
            'title'    => $bgmTitle,
            'from_bgm' => true,
        ];
        $bgmRenderedInTopMedia = true;
    } elseif ($bgmRawUrl === '' && function_exists('wi_post_has_media_attachment') && wi_post_has_media_attachment($this->cid)) {
        try {
            $this->attachments()->to($postAttachments);
            while ($postAttachments->next()) {
                $att = $postAttachments->attachment;
                if (!$att || !empty($att->isImage)) {
                    continue;
                }
                $attUrl = trim((string) ($att->url ?? ''));
                if ($attUrl === '') {
                    continue;
                }
                $attMime = strtolower(trim((string) ($att->mime ?? '')));
                $attName = trim((string) ($att->name ?? ''));
                $safeAttUrl = function_exists('wi_shortcode_safe_url') ? wi_shortcode_safe_url($attUrl) : $attUrl;
                if ($safeAttUrl === '') {
                    continue;
                }
                if (strpos($attMime, 'video/') === 0 || preg_match('/\.(mp4|webm|m4v|ogv)(\?.*)?$/i', $safeAttUrl)) {
                    $topMedia = [
                        'type'     => 'video_native',
                        'src'      => $safeAttUrl,
                        'title'    => $attName !== '' ? $attName : (string) $this->title,
                        'from_bgm' => false,
                    ];
                    break;
                }
                if (strpos($attMime, 'audio/') === 0 || preg_match('/\.(mp3|wav|ogg|m4a|flac|aac)(\?.*)?$/i', $safeAttUrl)) {
                    $topMedia = [
                        'type'     => 'audio_native',
                        'src'      => $safeAttUrl,
                        'title'    => $attName !== '' ? $attName : (string) $this->title,
                        'from_bgm' => false,
                    ];
                    break;
                }
            }
        } catch (\Throwable $e) {
            $topMedia = null;
        }
    }
}

// 版权声明占位符安全替换（空字符串则隐藏 .post-copyright）
$copyrightRaw = isset($displayCfg['copyright_text']) ? trim((string) $displayCfg['copyright_text']) : $displayDefaults['copyright_text'];
$copyrightHtml = '';
if ($copyrightRaw !== '') {
    $postUrlRaw = (string) $this->permalink;
    $copyrightHtml = strtr(wi_esc($copyrightRaw), [
        '{title}'  => wi_esc((string) $this->title),
        '{author}' => '<strong>' . wi_esc($authorName) . '</strong>',
        '{site}'   => wi_esc((string) $this->options->title),
        '{url}'    => '<a href="' . wi_esc($postUrlRaw) . '" rel="bookmark">' . wi_esc($postUrlRaw) . '</a>',
    ]);
}

$hasEndActions = ($btnLike || $btnCopy || $btnShare);
$showPostEnd = ($copyrightHtml !== '' || $hasEndActions);

// 预先加载相关文章与侧栏最新文章并批量预取字段与分类（减少 N+1 查询）
$related = null;
$relatedCids = [];
if ($relatedCount > 0) {
    $this->related($relatedCount, 'author')->to($related);
    $relatedCids = wi_extract_cids($related);
}
$hasRelated = ($related !== null && count($relatedCids) > 0 && $related->have());
$relatedActualCount = count($relatedCids);

$recentPostsList = ($postStyle !== 'centered' && function_exists('wi_recent_posts_cached'))
    ? wi_recent_posts_cached(5)
    : [];

if (!empty($relatedCids)) {
    wi_prefetch_post_fields($relatedCids);
}
if ($hasRelated) {
    wi_prefetch_post_categories($related);
}

// 预渲染正文并提取可见 H2/H3 标题用于侧栏 TOC SSR，彻底消除桌面端 TOC 显隐 CLS
$skipFirstContentImgLazy = !$showCover && ($postStyle !== 'resource_top' || $heroIsDefaultThumb);
$renderedPostHtml = wi_render_content($this, false, $skipFirstContentImgLazy);
$ssrTocItems = [];
if ($showSidebarToc && $postStyle !== 'centered' && $renderedPostHtml !== '' && stripos($renderedPostHtml, '<h') !== false) {
    $tocScanHtml = preg_replace('/<div\b[^>]*class="[^"]*\bwi-hide-box\b[^"]*\bis-locked\b[^"]*"[^>]*>.*?<\/div>\s*<\/div>/is', '', $renderedPostHtml);
    if (preg_match_all('/<(h[23])\b[^>]*>(.*?)<\/\1>/is', (string) $tocScanHtml, $tocMatches, PREG_SET_ORDER)) {
        $tocSeq = 0;
        foreach ($tocMatches as $tm) {
            $label = trim(html_entity_decode(strip_tags($tm[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($label === '') {
                continue;
            }
            $tocSeq++;
            $ssrTocItems[] = [
                'tag'   => strtolower($tm[1]),
                'id'    => 'heading-' . $tocSeq,
                'label' => $label,
            ];
        }
    }
}
$hasSsrToc = count($ssrTocItems) >= 2;

$renderCatsBar = static function () use ($topShowCat, $primaryCategory, $postCategories) {
    if (!$topShowCat || !$primaryCategory) {
        return;
    }
    ?>
    <div class="post-cats-bar">
        <?php
        $shownCats = 0;
        foreach ($postCategories as $cat) {
            if (wi_is_uncategorized($cat) && count($postCategories) > 1) {
                continue;
            }
            $shownCats++;
            ?>
            <a class="post-cat-badge" href="<?php echo wi_esc(wi_category_url($cat['slug'])); ?>">
                <?php echo wi_icon('folder'); ?><span><?php echo wi_esc($cat['name']); ?></span>
            </a>
            <?php
            if ($shownCats >= 3) {
                break;
            }
        }
        ?>
    </div>
    <?php
};

$renderPostMeta = function () use (
    $authorAvatar,
    $authorName,
    $topShowDate,
    $showUpdated,
    $modifiedTs,
    $topShowViews,
    $postViews,
    $topShowLikes,
    $postLikes,
    $topShowReading,
    $readingMins,
    $topShowComments
) {
    ?>
    <div class="post-meta">
        <span class="post-meta-author">
            <img class="post-meta-avatar" src="<?php echo wi_esc($authorAvatar); ?>" alt="<?php echo wi_esc($authorName); ?>" width="22" height="22">
            <a href="<?php echo wi_esc($this->author->permalink); ?>"><?php echo wi_esc($authorName); ?></a>
        </span>
        <?php if ($topShowDate): ?>
            <span class="post-meta-item">
                <?php echo wi_icon('calendar'); ?>
                <time datetime="<?php $this->date('c'); ?>"><?php $this->date('Y-m-d'); ?></time>
            </span>
            <?php if ($showUpdated): ?>
                <span class="post-meta-item post-meta-updated" title="最后更新日期">
                    <?php echo wi_icon('clock'); ?>
                    <span>更新于 <time datetime="<?php echo wi_esc(date('c', $modifiedTs)); ?>"><?php echo wi_esc(date('Y-m-d', $modifiedTs)); ?></time></span>
                </span>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($topShowViews): ?>
            <span class="post-meta-item">
                <?php echo wi_icon('eye'); ?>
                <span><span data-view-count="<?php echo (int) $this->cid; ?>"><?php echo number_format($postViews); ?></span> 阅读</span>
            </span>
        <?php endif; ?>
        <?php if ($topShowLikes): ?>
            <span class="post-meta-item post-meta-likes">
                <?php echo wi_icon('thumbs-up'); ?>
                <span><span data-top-like-count="<?php echo (int) $this->cid; ?>"><?php echo number_format($postLikes); ?></span> 点赞</span>
            </span>
        <?php endif; ?>
        <?php if ($topShowReading): ?>
            <span class="post-meta-item">
                <?php echo wi_icon('clock'); ?>
                <span>约 <?php echo $readingMins; ?> 分钟</span>
            </span>
        <?php endif; ?>
        <?php if ($topShowComments): ?>
            <span class="post-meta-item">
                <?php echo wi_icon('comment'); ?>
                <a href="#comments"><?php $this->commentsNum('0 评论', '1 评论', '%d 评论'); ?></a>
            </span>
        <?php endif; ?>
    </div>
    <?php
};

$layoutClass = 'container post-layout';
if ($postStyle === 'centered') {
    $layoutClass .= ' is-style-centered';
} elseif ($postStyle === 'resource_top') {
    $layoutClass .= ' is-style-resource-top';
}
$breadcrumbWrapClass = 'container post-breadcrumb-wrap' . ($postStyle === 'centered' ? ' is-style-centered' : '');
$mainClass = 'site-main inner-main post-main' . (!$showBreadcrumb ? ' no-breadcrumb' : '');
?>
<div class="read-progress" id="readProgress" aria-hidden="true"></div>

<main id="main" class="<?php echo wi_esc($mainClass); ?>">
    <?php if ($showBreadcrumb): ?>
        <div class="<?php echo wi_esc($breadcrumbWrapClass); ?>">
            <nav class="breadcrumb" aria-label="当前位置">
                <a class="breadcrumb-home" href="<?php echo wi_esc(wi_home_url()); ?>"><?php echo wi_icon('home'); ?><span>首页</span></a>
                <span class="breadcrumb-sep" aria-hidden="true">/</span>
                <?php if ($primaryCategory): ?>
                    <a href="<?php echo wi_esc(wi_category_url($primaryCategory['slug'])); ?>"><?php echo wi_esc($primaryCategory['name']); ?></a>
                    <span class="breadcrumb-sep" aria-hidden="true">/</span>
                <?php endif; ?>
                <span class="current" aria-current="page"><?php $this->title(); ?></span>
            </nav>
        </div>
    <?php endif; ?>

    <?php if ($postStyle === 'resource_top'): ?>
        <div class="container post-resource-hero-wrap">
            <section class="post-resource-hero" aria-label="文章概览">
                <div class="post-resource-hero-media<?php echo $heroIsDefaultThumb ? ' is-placeholder' : ''; ?>">
                    <?php if (!$heroIsDefaultThumb): ?>
                        <img src="<?php echo wi_esc($heroThumb); ?>" alt="<?php echo wi_esc($this->title); ?>" width="640" height="400" fetchpriority="high" decoding="async">
                    <?php else: ?>
                        <div class="post-resource-hero-placeholder" aria-hidden="true">
                            <?php echo wi_icon('layers'); ?>
                            <span><?php echo wi_esc($primaryCategory ? $primaryCategory['name'] : $this->options->title); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="post-resource-hero-body">
                    <?php $renderCatsBar(); ?>
                    <h1 class="post-title"><?php $this->title(); ?></h1>
                    <?php $renderPostMeta(); ?>
                    <div class="post-resource-hero-actions">
                        <a class="btn btn-primary btn-sm" href="#postBodyStart">
                            <?php echo wi_icon('list'); ?><span>阅读正文</span>
                        </a>
                        <?php if ($btnLike): ?>
                            <button class="wi-like-btn" type="button" data-like-cid="<?php echo intval($this->cid); ?>" aria-pressed="false" aria-label="觉得有用，点赞支持">
                                <?php echo wi_icon('thumbs-up'); ?>
                                <span class="wi-like-label">有用</span>
                                <span class="wi-like-count" data-like-count><?php echo $postLikes; ?></span>
                            </button>
                        <?php endif; ?>
                        <?php if ($btnShare): ?>
                            <button class="btn btn-ghost btn-sm wi-share-btn" type="button" data-share-title="<?php echo wi_esc($this->title); ?>" data-share-url="<?php echo wi_esc($this->permalink); ?>" aria-label="分享这篇文章">
                                <?php echo wi_icon('share'); ?><span>分享</span>
                            </button>
                        <?php elseif ($btnCopy): ?>
                            <button class="btn btn-ghost btn-sm copy-link" type="button" data-url="<?php echo wi_esc($this->permalink); ?>" aria-label="复制当前文章链接">
                                <?php echo wi_icon('link'); ?><span>复制链接</span>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </section>
        </div>
    <?php endif; ?>

    <div class="<?php echo wi_esc($layoutClass); ?>">
        <article class="post-article<?php echo $postTabLayout ? ' has-tab-layout' : ''; ?>" data-view-cid="<?php echo (int) $this->cid; ?>"<?php echo $postTabLayout ? ' data-tab-layout="1"' : ''; ?>>
            <?php if ($postStyle !== 'resource_top'): ?>
                <header class="post-header">
                    <?php $renderCatsBar(); ?>
                    <h1 class="post-title"><?php $this->title(); ?></h1>
                    <?php $renderPostMeta(); ?>
                </header>
            <?php endif; ?>

            <?php if ($topMedia !== null): ?>
                <section class="post-top-media wi-media-card" aria-label="媒体预览播放器">
                    <div class="wi-media-head">
                        <?php if ($topMedia['type'] === 'video_bili'): ?>
                            <span class="wi-media-badge is-bili">B站视频</span>
                        <?php elseif ($topMedia['type'] === 'video_native'): ?>
                            <span class="wi-media-badge">视频预览</span>
                        <?php elseif ($topMedia['type'] === 'audio_netease'): ?>
                            <span class="wi-media-badge is-netease">网易云音乐</span>
                        <?php else: ?>
                            <span class="wi-media-badge is-audio">音频预览</span>
                        <?php endif; ?>
                        <span class="wi-media-title" title="<?php echo wi_esc($topMedia['title']); ?>"><?php echo wi_esc($topMedia['title']); ?></span>
                    </div>
                    <?php if ($topMedia['type'] === 'video_native'): ?>
                        <div class="wi-video-ratio wi-video-wrap">
                            <video controls preload="metadata" playsinline<?php if ($rawCover !== '' && !wi_is_default_thumb($rawCover)): ?> poster="<?php echo wi_esc($rawCover); ?>"<?php endif; ?> src="<?php echo wi_esc($topMedia['src']); ?>"></video>
                            <?php if ($videoLogo !== ''): ?>
                                <img class="wi-video-logo" src="<?php echo wi_esc($videoLogo); ?>" alt="" aria-hidden="true" data-no-lightbox>
                            <?php endif; ?>
                        </div>
                    <?php elseif ($topMedia['type'] === 'video_bili'): ?>
                        <?php
                        $biliEmbed = 'https://player.bilibili.com/player.html?bvid=' . rawurlencode($topMedia['bvid'])
                            . '&page=' . max(1, intval($topMedia['page']))
                            . '&high_quality=1&danmaku=0&autoplay=0';
                        ?>
                        <div class="wi-video-ratio wi-video-wrap">
                            <iframe src="<?php echo wi_esc($biliEmbed); ?>" title="<?php echo wi_esc($topMedia['title']); ?>" allowfullscreen="allowfullscreen" scrolling="no" frameborder="0" referrerpolicy="no-referrer"></iframe>
                            <?php if ($videoLogo !== ''): ?>
                                <img class="wi-video-logo" src="<?php echo wi_esc($videoLogo); ?>" alt="" aria-hidden="true" data-no-lightbox>
                            <?php endif; ?>
                        </div>
                    <?php elseif ($topMedia['type'] === 'audio_netease'): ?>
                        <?php
                        $ne = $topMedia['netease'];
                        $neHeight = (intval($ne['type']) === 2) ? 66 : 210;
                        $neIframeHeight = (intval($ne['type']) === 2) ? 86 : 230;
                        $neEmbed = 'https://music.163.com/outchain/player?type=' . intval($ne['type'])
                            . '&id=' . rawurlencode($ne['id'])
                            . '&auto=0&height=' . $neHeight;
                        ?>
                        <div class="wi-netease-wrap">
                            <iframe src="<?php echo wi_esc($neEmbed); ?>" title="<?php echo wi_esc($topMedia['title']); ?>" width="100%" height="<?php echo $neIframeHeight; ?>" frameborder="no" border="0" marginwidth="0" marginheight="0" referrerpolicy="no-referrer"></iframe>
                        </div>
                    <?php else: ?>
                        <div class="wi-audio-native-wrap">
                            <audio controls preload="metadata" src="<?php echo wi_esc($topMedia['src']); ?>"></audio>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if ($postTabLayout): ?>
                <div class="post-tabs-bar" role="tablist" aria-label="文章内容导航">
                    <button type="button" class="post-tab-btn is-active" id="tabBtnContent" role="tab" aria-selected="true" aria-controls="tab-content" data-post-tab="content" tabindex="0">
                        <?php echo wi_icon('list'); ?>
                        <span>正文内容</span>
                    </button>
                    <button type="button" class="post-tab-btn" id="tabBtnComments" role="tab" aria-selected="false" aria-controls="tab-comments" data-post-tab="comments" tabindex="-1">
                        <?php echo wi_icon('comment'); ?>
                        <span>评论讨论</span>
                        <span class="post-tab-badge"><?php echo intval($this->commentsNum); ?></span>
                    </button>
                    <?php if ($hasRelated): ?>
                        <button type="button" class="post-tab-btn" id="tabBtnRelated" role="tab" aria-selected="false" aria-controls="post-related" data-post-tab="related" tabindex="-1">
                            <?php echo wi_icon('grid'); ?>
                            <span>相关推荐</span>
                            <span class="post-tab-badge"><?php echo intval($relatedActualCount); ?></span>
                        </button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div id="postBodyStart"<?php if ($postTabLayout): ?> class="post-tab-panel is-active" role="tabpanel" aria-labelledby="tabBtnContent" data-tab-panel="content"<?php endif; ?>>
                <?php if ($postTabLayout): ?><span id="tab-content" class="post-tab-anchor" aria-hidden="true"></span><?php endif; ?>

                <?php if (!empty($outdatedInfo['show']) && !empty($outdatedInfo['message'])): ?>
                    <div class="wi-outdated-notice<?php echo $outdatedInfo['level'] === 'expired' ? ' is-expired' : ''; ?>" role="note">
                        <?php echo wi_icon('alert'); ?>
                        <div class="wi-outdated-text">
                            <?php if ($outdatedInfo['level'] === 'expired'): ?>
                                <strong>时效失效提示：</strong>
                            <?php else: ?>
                                <strong>内容时效提醒：</strong>
                            <?php endif; ?>
                            <span><?php echo wi_esc($outdatedInfo['message']); ?></span>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($aiSummary !== ''): ?>
                    <section class="wi-ai-summary" aria-label="AI 测评速览">
                        <div class="wi-ai-summary-head">
                            <span class="wi-ai-summary-title"><?php echo wi_icon('sparkles'); ?><span>AI 测评速览</span></span>
                            <span class="wi-ai-summary-tag">核心要点</span>
                        </div>
                        <div class="wi-ai-summary-body"><?php echo nl2br(wi_esc($aiSummary)); ?></div>
                    </section>
                <?php endif; ?>

                <?php if (!empty($seriesData) && !empty($seriesData['series']) && !empty($seriesData['posts'])): ?>
                    <?php
                    $seriesInfo = $seriesData['series'];
                    $seriesPosts = $seriesData['posts'];
                    $seriesTotal = intval($seriesData['total']);
                    $seriesPos = intval($seriesData['current_index']) >= 0 ? intval($seriesData['current_index']) + 1 : 1;
                    ?>
                    <details class="wi-series-box">
                        <summary class="wi-series-summary">
                            <span class="wi-series-label">
                                <?php echo wi_icon('layers'); ?>
                                <span>所属专栏：<strong><?php echo wi_esc($seriesInfo['name']); ?></strong></span>
                            </span>
                            <span class="wi-series-progress">
                                <span>第 <?php echo $seriesPos; ?> / <?php echo $seriesTotal; ?> 篇</span>
                                <?php echo wi_icon('chevron-down', 'wi-series-caret'); ?>
                            </span>
                        </summary>
                        <div class="wi-series-body">
                            <?php if (trim((string) $seriesInfo['description']) !== ''): ?>
                                <p class="wi-series-desc"><?php echo wi_esc($seriesInfo['description']); ?></p>
                            <?php endif; ?>
                            <ol class="wi-series-list">
                                <?php foreach ($seriesPosts as $idx => $sItem): ?>
                                    <li class="wi-series-item<?php echo !empty($sItem['current']) ? ' is-current' : ''; ?>">
                                        <span class="wi-series-num"><?php echo intval($idx + 1); ?></span>
                                        <?php if (!empty($sItem['current'])): ?>
                                            <span class="wi-series-link is-current" aria-current="page">
                                                <?php echo wi_esc($sItem['title']); ?>
                                                <em class="wi-series-now">当前阅读</em>
                                            </span>
                                        <?php else: ?>
                                            <a class="wi-series-link" href="<?php echo wi_esc($sItem['url']); ?>"><?php echo wi_esc($sItem['title']); ?></a>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ol>
                        </div>
                    </details>
                <?php endif; ?>

                <?php if ($showCover && $postStyle !== 'resource_top'): ?>
                    <figure class="post-cover">
                        <img src="<?php echo wi_esc($rawCover); ?>" alt="<?php echo wi_esc($this->title); ?>" width="1200" height="630" fetchpriority="high" decoding="async">
                    </figure>
                <?php endif; ?>

                <div class="post-content entry-content"<?php if ($videoLogo !== ''): ?> data-video-logo="<?php echo wi_esc($videoLogo); ?>"<?php endif; ?>>
                    <?php echo $renderedPostHtml; ?>
                </div>

                <?php if ($showBottomTags && !empty($this->tags)): ?>
                    <div class="post-tags" aria-label="文章标签">
                        <span class="post-tags-label"><?php echo wi_icon('tag'); ?><span>标签</span></span>
                        <div class="post-tags-list">
                            <?php foreach ($this->tags as $tag): ?>
                                <a class="chip" href="<?php echo wi_esc($tag['permalink']); ?>"># <?php echo wi_esc($tag['name']); ?></a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($showPostEnd): ?>
                    <div class="post-end<?php echo $copyrightHtml === '' ? ' is-actions-only' : ''; ?>">
                        <?php if ($copyrightHtml !== ''): ?>
                            <div class="post-copyright">
                                <span class="post-copyright-icon"><?php echo wi_icon('shield'); ?></span>
                                <p class="post-end-text"><?php echo $copyrightHtml; ?></p>
                            </div>
                        <?php endif; ?>
                        <?php if ($hasEndActions): ?>
                            <div class="post-end-actions">
                                <?php if ($btnLike): ?>
                                    <button class="wi-like-btn" type="button" data-like-cid="<?php echo intval($this->cid); ?>" aria-pressed="false" aria-label="觉得有用，点赞支持">
                                        <?php echo wi_icon('thumbs-up'); ?>
                                        <span class="wi-like-label">有用</span>
                                        <span class="wi-like-count" data-like-count><?php echo $postLikes; ?></span>
                                    </button>
                                <?php endif; ?>
                                <?php if ($btnCopy): ?>
                                    <button class="btn btn-ghost btn-sm copy-link" type="button" data-url="<?php echo wi_esc($this->permalink); ?>" aria-label="复制当前文章链接">
                                        <?php echo wi_icon('link'); ?><span>复制链接</span>
                                    </button>
                                <?php endif; ?>
                                <?php if ($btnShare): ?>
                                    <button class="btn btn-ghost btn-sm wi-share-btn" type="button" data-share-title="<?php echo wi_esc($this->title); ?>" data-share-url="<?php echo wi_esc($this->permalink); ?>" aria-label="分享这篇文章">
                                        <?php echo wi_icon('share'); ?><span>分享</span>
                                    </button>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if ($showBottomAuthor): ?>
                    <section class="post-bottom-author" aria-label="本文作者信息">
                        <img class="post-bottom-author-avatar" src="<?php echo wi_esc($authorAvatar); ?>" alt="<?php echo wi_esc($authorName); ?>" width="56" height="56" loading="lazy">
                        <div class="post-bottom-author-body">
                            <div class="post-bottom-author-head">
                                <strong class="post-bottom-author-name"><?php echo wi_esc($authorName); ?></strong>
                                <span class="side-author-badge">作者</span>
                                <div class="post-bottom-author-stats">
                                    <span><strong><?php echo number_format($totalPosts); ?></strong> 篇文章</span>
                                    <span><strong><?php echo number_format($totalComments); ?></strong> 条评论</span>
                                    <span><strong><?php echo number_format($totalViews); ?></strong> 次阅读</span>
                                </div>
                            </div>
                            <p class="post-bottom-author-bio">记录技术实践、开发笔记与创作分享。</p>
                        </div>
                        <a class="btn btn-ghost btn-sm post-bottom-author-cta" href="<?php echo wi_esc($this->author->permalink); ?>">
                            <span>TA 的文章</span><?php echo wi_icon('arrow-right'); ?>
                        </a>
                    </section>
                <?php endif; ?>

                <?php if (!empty($seriesData) && (!empty($seriesData['prev']) || !empty($seriesData['next']))): ?>
                    <nav class="wi-series-nav" aria-label="专栏上下文导航">
                        <div class="wi-series-nav-head">
                            <?php echo wi_icon('layers'); ?>
                            <span>专栏合集 · <?php echo wi_esc($seriesData['series']['name']); ?></span>
                        </div>
                        <div class="post-nav is-series-nav">
                            <div class="post-nav-item is-prev">
                                <span class="post-nav-label"><?php echo wi_icon('chevron-left'); ?><span>专栏上一篇</span></span>
                                <strong class="post-nav-title">
                                    <?php if (!empty($seriesData['prev'])): ?>
                                        <a href="<?php echo wi_esc($seriesData['prev']['url']); ?>"><?php echo wi_esc($seriesData['prev']['title']); ?></a>
                                    <?php else: ?>
                                        <span class="is-empty">已是专栏开篇</span>
                                    <?php endif; ?>
                                </strong>
                            </div>
                            <div class="post-nav-item is-next">
                                <span class="post-nav-label"><span>专栏下一篇</span><?php echo wi_icon('chevron-right'); ?></span>
                                <strong class="post-nav-title">
                                    <?php if (!empty($seriesData['next'])): ?>
                                        <a href="<?php echo wi_esc($seriesData['next']['url']); ?>"><?php echo wi_esc($seriesData['next']['title']); ?></a>
                                    <?php else: ?>
                                        <span class="is-empty">已是专栏最新篇</span>
                                    <?php endif; ?>
                                </strong>
                            </div>
                        </div>
                    </nav>
                <?php endif; ?>

                <?php if ($showPrevNext): ?>
                    <nav class="post-nav" aria-label="文章导航">
                        <div class="post-nav-item is-prev">
                            <span class="post-nav-label"><?php echo wi_icon('chevron-left'); ?><span>上一篇</span></span>
                            <strong class="post-nav-title"><?php $this->thePrev('%s', '<span class="is-empty">已是第一篇</span>'); ?></strong>
                        </div>
                        <div class="post-nav-item is-next">
                            <span class="post-nav-label"><span>下一篇</span><?php echo wi_icon('chevron-right'); ?></span>
                            <strong class="post-nav-title"><?php $this->theNext('%s', '<span class="is-empty">已是最新一篇</span>'); ?></strong>
                        </div>
                    </nav>
                <?php endif; ?>
            </div>

            <?php if ($hasRelated): ?>
                <section class="post-related related-section<?php echo $postTabLayout ? ' post-tab-panel' : ''; ?>" id="post-related" aria-labelledby="relatedTitle"<?php if ($postTabLayout): ?> role="tabpanel" data-tab-panel="related" hidden<?php endif; ?>>
                    <div class="post-section-head">
                        <h2 class="post-section-title" id="relatedTitle"><?php echo wi_icon('grid'); ?><span>相关推荐</span></h2>
                    </div>
                    <div class="post-grid is-related">
                        <?php while ($related->next()): ?>
                            <?php
                            $relatedThumb = wi_thumbnail($related);
                            $relatedIsDefaultThumb = wi_is_default_thumb($relatedThumb);
                            $relatedCat = wi_primary_category(wi_post_categories($related));
                            ?>
                            <article class="post-card">
                                <a class="post-card-thumb<?php echo $relatedIsDefaultThumb ? ' is-default-thumb' : ''; ?>" href="<?php echo wi_esc($related->permalink); ?>" tabindex="-1" aria-hidden="true">
                                    <?php if (!$relatedIsDefaultThumb): ?>
                                        <img src="<?php echo wi_esc($relatedThumb); ?>" alt="<?php echo wi_esc($related->title); ?>" loading="lazy" width="640" height="400">
                                    <?php endif; ?>
                                    <?php if ($relatedCat): ?>
                                        <span class="post-card-cat"><?php echo wi_esc($relatedCat['name']); ?></span>
                                    <?php endif; ?>
                                </a>
                                <div class="post-card-body">
                                    <h3 class="post-card-title"><a href="<?php echo wi_esc($related->permalink); ?>"><?php $related->title(); ?></a></h3>
                                    <div class="post-card-meta">
                                        <span><?php echo wi_icon('clock'); ?><?php $related->date('Y-m-d'); ?></span>
                                        <span><?php echo wi_icon('eye'); ?><?php echo intval(wi_views($related)); ?></span>
                                    </div>
                                </div>
                            </article>
                        <?php endwhile; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($postTabLayout): ?>
                <div class="post-comments-tab post-tab-panel" id="tab-comments" role="tabpanel" aria-labelledby="tabBtnComments" data-tab-panel="comments" hidden>
                    <?php $this->need('comments.php'); ?>
                </div>
            <?php else: ?>
                <?php $this->need('comments.php'); ?>
            <?php endif; ?>
        </article>

        <?php if ($postStyle !== 'centered'): ?>
            <aside class="post-sidebar" aria-label="文章侧边栏">
                <div class="side-card side-author">
                    <div class="side-author-top">
                        <img class="side-avatar" src="<?php echo wi_esc($authorAvatar); ?>" alt="<?php echo wi_esc($authorName); ?>" width="60" height="60" loading="lazy">
                        <div class="side-author-ident">
                            <strong class="side-author-name"><?php echo wi_esc($authorName); ?></strong>
                            <span class="side-author-badge">站长</span>
                        </div>
                    </div>
                    <p class="side-author-desc">记录技术实践、开发笔记与创作分享。</p>
                    <div class="side-author-stats">
                        <div class="side-stat">
                            <strong><?php echo number_format($totalPosts); ?></strong>
                            <span>文章</span>
                        </div>
                        <div class="side-stat">
                            <strong><?php echo number_format($totalComments); ?></strong>
                            <span>评论</span>
                        </div>
                        <div class="side-stat">
                            <strong><?php echo number_format($totalViews); ?></strong>
                            <span>阅读</span>
                        </div>
                    </div>
                    <a class="btn btn-ghost btn-sm side-author-link" href="<?php echo wi_esc(wi_page_url('about')); ?>">
                        <span>关于博主</span><?php echo wi_icon('arrow-right'); ?>
                    </a>
                </div>

                <?php if ($showSidebarToc): ?>
                    <div class="side-card side-toc" id="postTocCard"<?php if (!$hasSsrToc): ?> hidden<?php endif; ?>>
                        <h3 class="side-title">文章目录</h3>
                        <nav class="post-toc" id="postToc" aria-label="文章目录">
                            <ul class="post-toc-list" id="postTocList"><?php if ($hasSsrToc): ?><?php foreach ($ssrTocItems as $tocItem): ?><li class="toc-item is-<?php echo wi_esc($tocItem['tag']); ?>"><a class="post-toc-link is-<?php echo wi_esc($tocItem['tag']); ?>" href="#<?php echo wi_esc($tocItem['id']); ?>" data-target-id="<?php echo wi_esc($tocItem['id']); ?>"><?php echo wi_esc($tocItem['label']); ?></a></li><?php endforeach; ?><?php endif; ?></ul>
                        </nav>
                    </div>
                <?php endif; ?>

                <?php if (!empty($recentPostsList)): ?>
                    <div class="side-card">
                        <h3 class="side-title">最新文章</h3>
                        <div class="side-post-list">
                            <?php foreach ($recentPostsList as $rPost): ?>
                                <?php
                                $recentThumb = (string) ($rPost['thumb'] ?? '');
                                $recentIsDefaultThumb = !empty($rPost['is_default_thumb']);
                                $recentCreated = intval($rPost['created'] ?? 0);
                                ?>
                                <a class="side-post" href="<?php echo wi_esc($rPost['permalink']); ?>">
                                    <span class="side-post-thumb<?php echo $recentIsDefaultThumb ? ' is-default-thumb' : ''; ?>">
                                        <?php if (!$recentIsDefaultThumb): ?>
                                            <img src="<?php echo wi_esc($recentThumb); ?>" alt="<?php echo wi_esc($rPost['title']); ?>" width="96" height="64" loading="lazy">
                                        <?php endif; ?>
                                    </span>
                                    <span class="side-post-body">
                                        <strong class="side-post-title"><?php echo wi_esc($rPost['title']); ?></strong>
                                        <time class="side-post-date" datetime="<?php echo wi_esc(date('c', $recentCreated)); ?>"><?php echo wi_esc(date('Y-m-d', $recentCreated)); ?></time>
                                    </span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($sideCategories)): ?>
                    <div class="side-card">
                        <h3 class="side-title">分类导航</h3>
                        <div class="side-cats">
                            <?php foreach ($sideCategories as $sideCategory): ?>
                                <a class="chip" href="<?php echo wi_esc($sideCategory['url']); ?>">
                                    <span><?php echo wi_esc($sideCategory['name']); ?></span>
                                    <span class="side-cat-count"><?php echo intval($sideCategory['count']); ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </aside>
        <?php endif; ?>
    </div>

    <?php if ($showSidebarToc && $postStyle !== 'centered'): ?>
        <button class="wi-toc-fab" id="mobileTocBtn" type="button" aria-label="打开文章目录" aria-controls="mobileTocDrawer" aria-expanded="false" hidden>
            <?php echo wi_icon('toc'); ?>
            <span>目录</span>
        </button>

        <div class="wi-toc-drawer" id="mobileTocDrawer" aria-hidden="true" hidden>
            <div class="wi-toc-drawer-backdrop" data-toc-close></div>
            <div class="wi-toc-drawer-panel" role="dialog" aria-modal="true" aria-labelledby="mobileTocTitle" tabindex="-1">
                <div class="wi-toc-drawer-head">
                    <h3 class="wi-toc-drawer-title" id="mobileTocTitle"><?php echo wi_icon('toc'); ?><span>文章目录</span></h3>
                    <button class="wi-toc-drawer-close" type="button" data-toc-close aria-label="关闭目录"><?php echo wi_icon('close'); ?></button>
                </div>
                <nav class="wi-toc-drawer-body" aria-label="文章目录">
                    <ul class="post-toc-list" id="mobileTocList"></ul>
                </nav>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!$bgmRenderedInTopMedia && ($bgmSafeNativeUrl !== '' || $bgmNetease !== null)): ?>
        <?php if ($bgmNetease !== null): ?>
            <?php
            $bgmEmbedAuto = 'https://music.163.com/outchain/player?type=' . intval($bgmNetease['type'])
                . '&id=' . rawurlencode($bgmNetease['id'])
                . '&auto=1&height=66';
            $bgmEmbedInit = 'https://music.163.com/outchain/player?type=' . intval($bgmNetease['type'])
                . '&id=' . rawurlencode($bgmNetease['id'])
                . '&auto=' . ($bgmAutoplay ? '1' : '0') . '&height=66';
            ?>
            <aside class="wi-bgm-widget is-netease" id="wiBgmWidget" data-bgm-mode="netease" data-bgm-autoplay="<?php echo $bgmAutoplay ? '1' : '0'; ?>" data-bgm-src="<?php echo wi_esc($bgmEmbedAuto); ?>" aria-label="文章背景音乐控制">
                <div class="wi-bgm-bar">
                    <span class="wi-bgm-disc" aria-hidden="true">♪</span>
                    <div class="wi-bgm-info">
                        <strong class="wi-bgm-name" title="<?php echo wi_esc($bgmTitle); ?>"><?php echo wi_esc($bgmTitle); ?></strong>
                        <span class="wi-bgm-status" data-bgm-status><?php echo $bgmAutoplay ? '网易云 BGM' : '点击播放'; ?></span>
                    </div>
                    <button type="button" class="wi-bgm-btn" data-bgm-toggle aria-label="暂停或播放背景音乐" aria-pressed="<?php echo $bgmAutoplay ? 'true' : 'false'; ?>">
                        <?php echo $bgmAutoplay ? '暂停' : '播放'; ?>
                    </button>
                    <button type="button" class="wi-bgm-btn is-icon" data-bgm-collapse aria-label="收起或展开悬浮音乐窗" title="收起 / 展开">—</button>
                </div>
                <div class="wi-bgm-frame-wrap" data-bgm-frame-wrap>
                    <iframe data-bgm-iframe src="<?php echo wi_esc($bgmEmbedInit); ?>" title="<?php echo wi_esc($bgmTitle); ?>" width="280" height="86" frameborder="no" border="0" marginwidth="0" marginheight="0" referrerpolicy="no-referrer" allow="autoplay; encrypted-media"></iframe>
                </div>
            </aside>
        <?php else: ?>
            <aside class="wi-bgm-widget is-native" id="wiBgmWidget" data-bgm-mode="native" data-bgm-autoplay="<?php echo $bgmAutoplay ? '1' : '0'; ?>" aria-label="文章背景音乐控制">
                <audio id="wiBgmAudio" src="<?php echo wi_esc($bgmSafeNativeUrl); ?>" loop preload="metadata"></audio>
                <div class="wi-bgm-bar">
                    <button type="button" class="wi-bgm-play" data-bgm-toggle aria-label="播放或暂停背景音乐" aria-pressed="false">
                        <span class="wi-bgm-disc" aria-hidden="true">♪</span>
                    </button>
                    <div class="wi-bgm-info">
                        <strong class="wi-bgm-name" title="<?php echo wi_esc($bgmTitle); ?>"><?php echo wi_esc($bgmTitle); ?></strong>
                        <span class="wi-bgm-status" data-bgm-status><?php echo $bgmAutoplay ? '准备自动播放…' : '已暂停 · 点击播放'; ?></span>
                        <div class="wi-bgm-progress" aria-hidden="true"><span data-bgm-bar></span></div>
                    </div>
                    <button type="button" class="wi-bgm-btn" data-bgm-toggle-label aria-label="暂停或播放">播放</button>
                    <button type="button" class="wi-bgm-btn is-icon" data-bgm-mute aria-label="静音或取消静音" title="静音 / 取消静音">🔊</button>
                    <button type="button" class="wi-bgm-btn is-icon" data-bgm-collapse aria-label="收起或展开悬浮音乐窗" title="收起 / 展开">—</button>
                </div>
            </aside>
        <?php endif; ?>
    <?php endif; ?>
</main>

<?php $this->need('footer.php'); ?>

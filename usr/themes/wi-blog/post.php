<?php
/**
 * WiBlog 文章详情页模板
 *
 * 完整支持 4 种布局风格（standard / centered / resource_top / hero）、
 * 新版 Tab 布局（详情介绍 / 常见问题 / 评论建议 / 相关推荐）、收藏/点赞/分享海报、
 * 正文顶底广告位与 9 类文章侧边栏小工具动态编排。
 *
 * @package WiBlog
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

if (!function_exists('wi_theme_options') && file_exists(__DIR__ . '/inc/theme-options.php')) {
    require_once __DIR__ . '/inc/theme-options.php';
}
if (!function_exists('wi_render_sidebar_widgets') && file_exists(__DIR__ . '/inc/sidebar-widgets.php')) {
    require_once __DIR__ . '/inc/sidebar-widgets.php';
}
if (!function_exists('wi_shortcodes_render') && file_exists(__DIR__ . '/inc/shortcodes.php')) {
    require_once __DIR__ . '/inc/shortcodes.php';
}

$this->need('header.php');

wi_prefetch_post_fields([(int) $this->cid]);
wi_prefetch_post_categories([(int) $this->cid]);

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
    'top_show_favs'      => false,
    'top_show_reading'   => true,
    'top_show_comments'  => true,
    'show_top_media'     => true,
    'show_sidebar_toc'   => true,
    'copyright_text'     => '本文由 {author} 发布于 {site}，转载请注明出处并保留原文链接。',
    'show_bottom_tags'   => true,
    'show_bottom_author' => false,
    'btn_like'           => true,
    'btn_fav'            => true,
    'btn_copy'           => true,
    'btn_share'          => true,
    'btn_poster'         => true,
    'show_prev_next'     => true,
    'related_count'      => 4,
    'post_faq_items'     => [],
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
if (!in_array($postStyle, ['standard', 'centered', 'resource_top', 'hero', 'shop'], true)) {
    $postStyle = 'standard';
}
$postShopHeaderHtml = '';
if ($postStyle === 'shop') {
    if (function_exists('wi_wishop_enabled') && wi_wishop_enabled()
        && class_exists('\TypechoPlugin\WiShop\Plugin')
        && method_exists('\TypechoPlugin\WiShop\Plugin', 'renderPostShopHeader')) {
        try {
            $postShopHeaderHtml = (string) \TypechoPlugin\WiShop\Plugin::renderPostShopHeader($this);
        } catch (\Throwable $e) {
            $postShopHeaderHtml = '';
        }
    }
    if ($postShopHeaderHtml === '') {
        $postStyle = 'standard';
    }
}
$postTabLayout = $cfgBool('post_tab_layout', false);

// 读取全站评论总开关（enable_site_comments）
$enableSiteComments = true;
if (function_exists('wi_theme_opt')) {
    $enableSiteComments = (bool) wi_theme_opt('enable_site_comments', true);
} else {
    $adminClsOpt = wi_admin_class();
    if ($adminClsOpt && method_exists($adminClsOpt, 'themeOptions')) {
        try {
            $themeOptsTmp = $adminClsOpt::themeOptions();
            if (is_array($themeOptsTmp) && array_key_exists('enable_site_comments', $themeOptsTmp)) {
                $enableSiteComments = (bool) $themeOptsTmp['enable_site_comments'];
            }
        } catch (\Throwable $e) {
            $enableSiteComments = true;
        }
    }
}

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
$topShowFavs      = $cfgBool('top_show_favs', false);
$topShowReading   = $cfgBool('top_show_reading', true);
$topShowComments  = $cfgBool('top_show_comments', true) && $enableSiteComments;
$showTopMedia     = $cfgBool('show_top_media', true);
$showSidebarToc   = $cfgBool('show_sidebar_toc', true);
$showBottomTags   = $cfgBool('show_bottom_tags', true);
$showBottomAuthor = $cfgBool('show_bottom_author', false);
$btnLike          = $cfgBool('btn_like', true);
$btnFav           = $cfgBool('btn_fav', true);
$btnCopy          = $cfgBool('btn_copy', true);
$btnShare         = $cfgBool('btn_share', true);
$btnPoster        = $cfgBool('btn_poster', true);
$showPrevNext     = $cfgBool('show_prev_next', true);

$relatedCount = isset($displayCfg['related_count']) ? intval($displayCfg['related_count']) : 4;
if ($relatedCount < 0) {
    $relatedCount = 0;
} elseif ($relatedCount > 12) {
    $relatedCount = 12;
}

// 常见问题列表（仅在新版 Tab 布局且非空时显示「常见问题」Tab）
$postFaqItems = [];
if (!empty($displayCfg['post_faq_items']) && is_array($displayCfg['post_faq_items'])) {
    foreach ($displayCfg['post_faq_items'] as $faqRow) {
        if (!is_array($faqRow)) {
            continue;
        }
        $fTitle = trim((string) ($faqRow['title'] ?? ''));
        $fDesc = trim((string) ($faqRow['desc'] ?? ''));
        if ($fTitle === '' && $fDesc === '') {
            continue;
        }
        $postFaqItems[] = [
            'title' => $fTitle,
            'desc'  => $fDesc,
        ];
        if (count($postFaqItems) >= 20) {
            break;
        }
    }
}
$hasFaqTab = ($postTabLayout && !empty($postFaqItems));

$postCategories = wi_post_categories($this);
$primaryCategory = wi_primary_category($postCategories);

$rawCover = trim((string) wi_post_field($this, 'thumb', ''));
$rawText = wi_raw_post_text($this);
$showCover = $rawCover !== ''
    && !wi_is_default_thumb($rawCover)
    && strpos($rawText, $rawCover) === false;

$heroThumb = wi_thumbnail($this);
$heroIsDefaultThumb = wi_is_default_thumb($heroThumb);

$authorName = trim((string) $this->author->screenName);
if ($authorName === '') {
    $authorName = 'Admin';
}
$customSiteIcon = function_exists('wi_custom_site_icon') ? wi_custom_site_icon() : '';
$authorAvatar = $customSiteIcon !== '' ? $customSiteIcon : (wi_theme_image('assets/img/logo.png') . '?v=' . wi_asset_ver('assets/img/logo.webp'));
$postViews = intval(wi_views($this));
$postLikes = intval(wi_likes($this));

// 读取文章收藏数与当前用户收藏态（多级兜底，零 Fatal Error）
$postFavs = 0;
if (function_exists('wi_post_favs')) {
    $postFavs = max(0, intval(wi_post_favs($this)));
} elseif (function_exists('wi_favs')) {
    $postFavs = max(0, intval(wi_favs($this)));
} else {
    $postFavs = max(0, intval(wi_post_field($this, 'favs', '0')));
}

$userHasFaved = false;
if (function_exists('wi_user_has_faved')) {
    try {
        $userHasFaved = (bool) wi_user_has_faved((int) $this->cid);
    } catch (\Throwable $e) {
        $userHasFaved = false;
    }
} elseif (class_exists('\TypechoPlugin\WiAdmin\Services\FavService')) {
    try {
        $currUser = \Widget\User::alloc();
        if ($currUser->hasLogin()) {
            if (method_exists('\TypechoPlugin\WiAdmin\Services\FavService', 'isFavorited')) {
                $userHasFaved = (bool) \TypechoPlugin\WiAdmin\Services\FavService::isFavorited((int) $this->cid, (int) $currUser->uid);
            } elseif (method_exists('\TypechoPlugin\WiAdmin\Services\FavService', 'hasFaved')) {
                $userHasFaved = (bool) \TypechoPlugin\WiAdmin\Services\FavService::hasFaved((int) $this->cid, (int) $currUser->uid);
            }
        }
    } catch (\Throwable $e) {
        $userHasFaved = false;
    }
}

$readingMins = intval(wi_reading_time($this));
$totalPosts = 0;
$totalComments = 0;
$totalViews = 0;
if ($showBottomAuthor) {
    $totalPosts = intval(wi_post_count());
    $totalComments = intval(wi_comment_count());
    $totalViews = intval(wi_total_views());
}

$createdTs = intval($this->created);
$modifiedTs = intval($this->modified);
$showUpdated = ($modifiedTs > $createdTs + 86400);

$outdatedDays = 180;
$postFrontBundle = function_exists('wi_front_bundle') ? wi_front_bundle() : null;
if (is_array($postFrontBundle) && isset($postFrontBundle['settings']['outdated_days'])) {
    $cfgDays = intval($postFrontBundle['settings']['outdated_days']);
    if ($cfgDays > 0) {
        $outdatedDays = $cfgDays;
    }
} else {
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

$hasEndActions = ($btnLike || $btnFav || $btnCopy || $btnShare || $btnPoster);
$showPostEnd = ($copyrightHtml !== '' || $hasEndActions);

// 预先加载相关文章并批量预取字段与分类（减少 N+1 查询）
$related = null;
$relatedCids = [];
if ($relatedCount > 0) {
    $this->related($relatedCount, 'author')->to($related);
    $relatedCids = wi_extract_cids($related);
}
$hasRelated = ($related !== null && count($relatedCids) > 0 && $related->have());
$relatedActualCount = count($relatedCids);

if (!empty($relatedCids)) {
    wi_prefetch_post_fields($relatedCids);
}
if ($hasRelated) {
    wi_prefetch_post_categories($related);
}

// 预渲染正文并提取可见 H2/H3 标题用于侧栏 TOC SSR
// 注意：含 [ri-reply-hide]/[rihide]/[ri-hide]/[wi-pay-hide]/[wi-lottery] 或付费下载文章跳过静态缓存防串态！
$skipFirstContentImgLazy = !$showCover && ($postStyle !== 'resource_top' || $heroIsDefaultThumb) && ($postStyle !== 'hero' || $heroIsDefaultThumb) && ($postStyle !== 'shop');
$postLoggedIn = false;
try {
    $postLoggedIn = (bool) \Widget\User::alloc()->hasLogin();
} catch (\Throwable $e) {
    $postLoggedIn = false;
}

$hasDynamicShortcode = ($rawText !== '' && (
    stripos($rawText, '[ri-reply-hide') !== false
    || stripos($rawText, '[rihide') !== false
    || stripos($rawText, '[ri-hide') !== false
    || stripos($rawText, '[wi-pay-hide') !== false
    || stripos($rawText, '[wi-lottery') !== false
));
$isPaidDownloadPost = false;
if (function_exists('wi_wishop_enabled') && wi_wishop_enabled()) {
    $shopStatusVal = trim((string) wi_post_field($this, 'shop_status', '0'));
    $shopPriceVal = trim((string) wi_post_field($this, 'shop_price', ''));
    if ($shopStatusVal === '1' || $shopPriceVal !== '') {
        $isPaidDownloadPost = true;
    }
}
$vanGoLinkSig = '';
if (function_exists('wi_van_enhance')) {
    $vanEn = wi_van_enhance();
    if (!empty($vanEn['go_link_on'])) {
        $vanGoLinkSig = '_' . substr(md5('1|' . (string) ($vanEn['go_link_whitelist'] ?? '')), 0, 8);
    }
}

$canCachePostHtml = ($rawText !== '' && !$hasDynamicShortcode && !$isPaidDownloadPost && intval($this->cid) > 0);
$postHtmlCacheKey = $canCachePostHtml
    ? ('post_html_' . intval($this->cid) . '_' . intval($modifiedTs > 0 ? $modifiedTs : $createdTs) . '_' . ($postLoggedIn ? 1 : 0) . $vanGoLinkSig)
    : '';

$renderedPostHtml = '';
$ssrTocItems = [];
$postHtmlCacheHit = false;

if ($postHtmlCacheKey !== '' && function_exists('wi_cache_get')) {
    $cachedPostFrag = wi_cache_get($postHtmlCacheKey);
    if (is_array($cachedPostFrag)
        && isset($cachedPostFrag['html'], $cachedPostFrag['toc'], $cachedPostFrag['skip_first'])
        && intval($cachedPostFrag['skip_first']) === ($skipFirstContentImgLazy ? 1 : 0)
        && is_string($cachedPostFrag['html'])
        && is_array($cachedPostFrag['toc'])) {
        $renderedPostHtml = $cachedPostFrag['html'];
        if ($showSidebarToc && $postStyle !== 'centered') {
            $ssrTocItems = $cachedPostFrag['toc'];
        }
        if (!empty($cachedPostFrag['icons']) && is_array($cachedPostFrag['icons']) && function_exists('wi_icon_used')) {
            foreach ($cachedPostFrag['icons'] as $icName) {
                wi_icon_used((string) $icName);
            }
        }
        $postHtmlCacheHit = true;
    }
}

if (!$postHtmlCacheHit) {
    $renderedPostHtml = wi_render_content($this, false, $skipFirstContentImgLazy);
    $allTocItems = [];
    if ($renderedPostHtml !== '' && stripos($renderedPostHtml, '<h') !== false) {
        $tocScanHtml = preg_replace('/<div\b[^>]*class="[^"]*\bwi-hide-box\b[^"]*\bis-locked\b[^"]*"[^>]*>.*?<\/div>\s*<\/div>/is', '', $renderedPostHtml);
        if (preg_match_all('/<(h[23])\b[^>]*>(.*?)<\/\1>/is', (string) $tocScanHtml, $tocMatches, PREG_SET_ORDER)) {
            $tocSeq = 0;
            foreach ($tocMatches as $tm) {
                $label = trim(html_entity_decode(strip_tags($tm[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($label === '') {
                    continue;
                }
                $tocSeq++;
                $allTocItems[] = [
                    'tag'   => strtolower($tm[1]),
                    'id'    => 'heading-' . $tocSeq,
                    'label' => $label,
                ];
            }
        }
    }
    if ($showSidebarToc && $postStyle !== 'centered') {
        $ssrTocItems = $allTocItems;
    }
    if ($postHtmlCacheKey !== '' && $renderedPostHtml !== '' && function_exists('wi_cache_set')) {
        $fragIcons = [];
        if (strpos($renderedPostHtml, '#wi-ic-') !== false
            && preg_match_all('/#wi-ic-([a-z0-9-]+)/', $renderedPostHtml, $icMatches)) {
            $fragIcons = array_values(array_unique($icMatches[1]));
        }
        wi_cache_set($postHtmlCacheKey, [
            'html'       => $renderedPostHtml,
            'toc'        => $allTocItems,
            'icons'      => $fragIcons,
            'skip_first' => $skipFirstContentImgLazy ? 1 : 0,
        ], 1800);
    }
}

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
    $topShowFavs,
    $postFavs,
    $topShowReading,
    $readingMins,
    $topShowComments
) {
    ?>
    <div class="post-meta">
        <span class="post-meta-author">
            <img class="post-meta-avatar" src="<?php echo wi_esc($authorAvatar); ?>" alt="<?php echo wi_esc($authorName); ?>" width="22" height="22" decoding="async">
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
        <?php if ($topShowFavs): ?>
            <span class="post-meta-item post-meta-favs">
                <?php echo wi_icon('bookmark'); ?>
                <span><span data-top-fav-count="<?php echo (int) $this->cid; ?>"><?php echo number_format($postFavs); ?></span> 收藏</span>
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
} elseif ($postStyle === 'hero') {
    $layoutClass .= ' is-style-hero';
} elseif ($postStyle === 'shop') {
    $layoutClass .= ' is-style-shop';
}
$breadcrumbWrapClass = 'container post-breadcrumb-wrap' . ($postStyle === 'centered' ? ' is-style-centered' : '');
$mainClass = 'site-main inner-main post-main'
    . (!$showBreadcrumb ? ' no-breadcrumb' : '')
    . ($postStyle === 'hero' ? ' has-post-hero' : '');

$heroBgStyle = '';
if ($postStyle === 'hero' && !$heroIsDefaultThumb) {
    $safeHeroBg = function_exists('wi_safe_cover') ? wi_safe_cover($heroThumb) : $heroThumb;
    if ($safeHeroBg !== '') {
        $heroBgStyle = ' style="background-image:url(\'' . wi_esc($safeHeroBg) . '\')"';
    }
}
?>
<div class="read-progress" id="readProgress" aria-hidden="true"></div>

<main id="main" class="<?php echo wi_esc($mainClass); ?>">
    <?php if ($postStyle === 'hero'): ?>
        <section class="post-hero-banner<?php echo $heroBgStyle === '' ? ' is-gradient-fallback' : ''; ?>"<?php echo $heroBgStyle; ?> aria-label="文章头图">
            <div class="post-hero-overlay" aria-hidden="true"></div>
            <div class="container post-hero-inner">
                <?php if ($showBreadcrumb): ?>
                    <nav class="breadcrumb is-on-hero" aria-label="当前位置">
                        <a class="breadcrumb-home" href="<?php echo wi_esc(wi_home_url()); ?>"><?php echo wi_icon('home'); ?><span>首页</span></a>
                        <span class="breadcrumb-sep" aria-hidden="true">/</span>
                        <?php if ($primaryCategory): ?>
                            <a href="<?php echo wi_esc(wi_category_url($primaryCategory['slug'])); ?>"><?php echo wi_esc($primaryCategory['name']); ?></a>
                            <span class="breadcrumb-sep" aria-hidden="true">/</span>
                        <?php endif; ?>
                        <span class="current" aria-current="page"><?php $this->title(); ?></span>
                    </nav>
                <?php endif; ?>
                <div class="post-hero-content">
                    <?php $renderCatsBar(); ?>
                    <h1 class="post-title"><?php $this->title(); ?></h1>
                    <?php $renderPostMeta(); ?>
                </div>
            </div>
        </section>
    <?php elseif ($showBreadcrumb): ?>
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
                        <?php if ($btnFav): ?>
                            <button class="wi-fav-btn<?php echo $userHasFaved ? ' is-faved' : ''; ?>" type="button" data-fav-cid="<?php echo intval($this->cid); ?>" aria-pressed="<?php echo $userHasFaved ? 'true' : 'false'; ?>" aria-label="<?php echo $userHasFaved ? '取消收藏' : '收藏这篇文章'; ?>">
                                <?php echo wi_icon('bookmark'); ?>
                                <span class="wi-fav-label"><?php echo $userHasFaved ? '已收藏' : '收藏'; ?></span>
                                <span class="wi-fav-count" data-fav-count><?php echo $postFavs; ?></span>
                            </button>
                        <?php endif; ?>
                        <?php if ($btnPoster): ?>
                            <button class="btn btn-ghost btn-sm wi-poster-btn" type="button" data-poster-cid="<?php echo intval($this->cid); ?>" data-poster-title="<?php echo wi_esc($this->title); ?>" data-poster-url="<?php echo wi_esc($this->permalink); ?>" aria-label="生成分享海报">
                                <?php echo wi_icon('share'); ?><span>生成海报</span>
                            </button>
                        <?php elseif ($btnShare): ?>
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

    <?php if ($postStyle === 'shop' && $postShopHeaderHtml !== ''): ?>
        <div class="container post-shop-hero-wrap">
            <?php echo $postShopHeaderHtml; ?>
        </div>
    <?php endif; ?>

    <div class="<?php echo wi_esc($layoutClass); ?>">
        <article class="post-article<?php echo $postTabLayout ? ' has-tab-layout' : ''; ?>" data-view-cid="<?php echo (int) $this->cid; ?>"<?php echo $postTabLayout ? ' data-tab-layout="1"' : ''; ?>>
            <?php if ($postStyle !== 'resource_top' && $postStyle !== 'hero' && $postStyle !== 'shop'): ?>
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
                        <span>详情介绍</span>
                    </button>
                    <?php if ($hasFaqTab): ?>
                        <button type="button" class="post-tab-btn" id="tabBtnFaq" role="tab" aria-selected="false" aria-controls="tab-faq" data-post-tab="faq" tabindex="-1">
                            <?php echo wi_icon('info'); ?>
                            <span>常见问题</span>
                            <span class="post-tab-badge"><?php echo count($postFaqItems); ?></span>
                        </button>
                    <?php endif; ?>
                    <?php if ($enableSiteComments): ?>
                        <button type="button" class="post-tab-btn" id="tabBtnComments" role="tab" aria-selected="false" aria-controls="tab-comments" data-post-tab="comments" tabindex="-1">
                            <?php echo wi_icon('comment'); ?>
                            <span>评论建议</span>
                            <span class="post-tab-badge"><?php echo intval($this->commentsNum); ?></span>
                        </button>
                    <?php endif; ?>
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

                <?php if ($showCover && $postStyle !== 'resource_top' && $postStyle !== 'hero' && $postStyle !== 'shop'): ?>
                    <figure class="post-cover">
                        <img src="<?php echo wi_esc($rawCover); ?>" alt="<?php echo wi_esc($this->title); ?>" width="1200" height="630" fetchpriority="high" decoding="async">
                    </figure>
                <?php endif; ?>

                <?php if (function_exists('wi_render_ad')): ?>
                    <?php wi_render_ad('single_top'); ?>
                <?php endif; ?>

                <div class="post-content entry-content"<?php if ($videoLogo !== ''): ?> data-video-logo="<?php echo wi_esc($videoLogo); ?>"<?php endif; ?>>
                    <?php echo $renderedPostHtml; ?>
                </div>

                <?php if (function_exists('wi_render_ad')): ?>
                    <?php wi_render_ad('single_bottom'); ?>
                <?php endif; ?>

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
                                <?php if ($btnFav): ?>
                                    <button class="wi-fav-btn<?php echo $userHasFaved ? ' is-faved' : ''; ?>" type="button" data-fav-cid="<?php echo intval($this->cid); ?>" aria-pressed="<?php echo $userHasFaved ? 'true' : 'false'; ?>" aria-label="<?php echo $userHasFaved ? '取消收藏' : '收藏这篇文章'; ?>">
                                        <?php echo wi_icon('bookmark'); ?>
                                        <span class="wi-fav-label"><?php echo $userHasFaved ? '已收藏' : '收藏'; ?></span>
                                        <span class="wi-fav-count" data-fav-count><?php echo $postFavs; ?></span>
                                    </button>
                                <?php endif; ?>
                                <?php if ($btnPoster): ?>
                                    <button class="btn btn-ghost btn-sm wi-poster-btn" type="button" data-poster-cid="<?php echo intval($this->cid); ?>" data-poster-title="<?php echo wi_esc($this->title); ?>" data-poster-url="<?php echo wi_esc($this->permalink); ?>" aria-label="生成分享海报">
                                        <?php echo wi_icon('sparkles'); ?><span>分享海报</span>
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
                        <img class="post-bottom-author-avatar" src="<?php echo wi_esc($authorAvatar); ?>" alt="<?php echo wi_esc($authorName); ?>" width="56" height="56" loading="lazy" decoding="async">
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

            <?php if ($hasFaqTab): ?>
                <section class="post-faq-panel post-tab-panel" id="tab-faq" role="tabpanel" aria-labelledby="tabBtnFaq" data-tab-panel="faq" hidden>
                    <div class="post-section-head">
                        <h2 class="post-section-title"><?php echo wi_icon('info'); ?><span>常见问题</span></h2>
                    </div>
                    <ol class="post-faq-list">
                        <?php foreach ($postFaqItems as $faqIdx => $faqItem): ?>
                            <li class="post-faq-item">
                                <span class="post-faq-num" aria-hidden="true"><?php echo str_pad((string) ($faqIdx + 1), 2, '0', STR_PAD_LEFT); ?></span>
                                <div class="post-faq-body">
                                    <?php if ($faqItem['title'] !== ''): ?>
                                        <h3 class="post-faq-q"><?php echo wi_esc($faqItem['title']); ?></h3>
                                    <?php endif; ?>
                                    <?php if ($faqItem['desc'] !== ''): ?>
                                        <div class="post-faq-a"><?php echo nl2br(wi_esc($faqItem['desc'])); ?></div>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </section>
            <?php endif; ?>

            <?php if ($hasRelated): ?>
                <section class="post-related related-section<?php echo $postTabLayout ? ' post-tab-panel' : ''; ?>" id="post-related" aria-labelledby="<?php echo $postTabLayout ? 'tabBtnRelated' : 'relatedTitle'; ?>"<?php if ($postTabLayout): ?> role="tabpanel" data-tab-panel="related" hidden<?php endif; ?>>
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
                                        <img <?php echo wi_thumb_480w_attrs($relatedThumb); ?> alt="<?php echo wi_esc($related->title); ?>" loading="lazy" decoding="async" width="640" height="400">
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
                <?php if ($enableSiteComments): ?>
                    <div class="post-comments-tab post-tab-panel" id="tab-comments" role="tabpanel" aria-labelledby="tabBtnComments" data-tab-panel="comments" hidden>
                        <?php $this->need('comments.php'); ?>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <?php $this->need('comments.php'); ?>
            <?php endif; ?>
        </article>

        <?php if ($postStyle !== 'centered'): ?>
            <aside class="post-sidebar" aria-label="文章侧边栏">
                <?php
                if (function_exists('wi_render_sidebar_widgets')) {
                    wi_render_sidebar_widgets($this, $ssrTocItems, [
                        'show_sidebar_toc' => $showSidebarToc,
                    ]);
                }
                ?>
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

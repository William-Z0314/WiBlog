<?php
/**
 * WiBlog SEO 基础设施（inc/seo.php）
 *
 * 输出：
 * - <link rel="canonical">
 * - OpenGraph（og:type / og:locale / og:site_name / og:title / og:description / og:url / og:image / article:*）
 * - Twitter Card（summary_large_image）
 * - JSON-LD 结构化数据（首页 WebSite + SearchAction；文章页 BlogPosting + BreadcrumbList；分类/独立页 BreadcrumbList）
 *
 * 严格兼容 PHP 7.4，自动复用 seo_title / seo_desc / ai_summary / wi_excerpt()，绝不泄露隐藏短代码。
 *
 * @package WiBlog
 */

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 将相对图片或链接转为绝对 URL
 */
function wi_seo_abs_url($url)
{
    $url = trim((string) $url);
    if ($url === '') {
        return '';
    }
    if (preg_match('/^https?:\/\//i', $url)) {
        return $url;
    }
    if (strpos($url, '//') === 0) {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https:' : 'http:';
        return $scheme . $url;
    }
    $options = \Widget\Options::alloc();
    return \Typecho\Common::url(ltrim($url, '/'), $options->siteUrl);
}

/**
 * 清理 SEO 文本（去标签、去短代码、压缩空白并截断）
 */
function wi_seo_clean_text($text, $maxLen = 160)
{
    $raw = (string) $text;
    // 严格先剥离付费/权限隐藏短代码整块内容（[rihide]/[ri-hide]/[wi-pay-hide]/[ri-login-hide]/[ri-reply-hide]/[hide]）防 SEO/Meta/JSON-LD 泄露
    if ($raw !== '' && stripos($raw, 'hide') !== false) {
        $raw = (string) preg_replace('/\[(ri-(?:login-|reply-)?hide|rihide|wi-pay-hide|hide)\b[^\]]*\].*?\[\/\1\]/is', '', $raw);
        $raw = (string) preg_replace('/\[(ri-(?:login-|reply-)?hide|rihide|wi-pay-hide|hide)\b[^\]]*\].*/is', '', $raw);
    }
    if (function_exists('wi_strip_shortcodes')) {
        $raw = wi_strip_shortcodes($raw);
    } else {
        if (function_exists('wi_strip_hidden_shortcodes')) {
            $raw = wi_strip_hidden_shortcodes($raw);
        }
        if (strpos($raw, '[') !== false) {
            $raw = (string) preg_replace('/\[\/?(?:ri|wi)[_-][a-z0-9_-]+[^\]]*\]/i', '', $raw);
        }
    }
    $clean = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($raw), ENT_QUOTES, 'UTF-8')));
    if ($clean === '') {
        return '';
    }
    if ($maxLen > 0) {
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            if (mb_strlen($clean, 'UTF-8') > $maxLen) {
                return mb_substr($clean, 0, $maxLen, 'UTF-8') . '…';
            }
        } elseif (strlen($clean) > $maxLen) {
            return substr($clean, 0, $maxLen) . '…';
        }
    }
    return $clean;
}

/**
 * 汇总当前页面的 SEO 元信息（可供 header.php 复用）
 */
function wi_seo_meta_data($archive)
{
    static $memo = [];
    $memoKey = is_object($archive) ? spl_object_id($archive) . ':' . (isset($archive->cid) ? intval($archive->cid) : 0) : 'default';
    if (isset($memo[$memoKey])) {
        return $memo[$memoKey];
    }

    $options = \Widget\Options::alloc();
    $siteName = function_exists('wi_site_title_text') ? wi_site_title_text() : trim((string) $options->title);
    $siteUrl = (string) $options->siteUrl;
    $rawSiteDesc = function_exists('wi_site_desc_text') ? wi_site_desc_text() : (string) $options->description;
    $siteDesc = wi_seo_clean_text($rawSiteDesc, 160);
    $homeSeoDesc = function_exists('wi_theme_opt') ? trim((string) wi_theme_opt('seo_home_description', '')) : '';
    $homeSeoKeywords = function_exists('wi_theme_opt') ? trim((string) wi_theme_opt('seo_home_keywords', '')) : '';
    if ($homeSeoKeywords === '') {
        $homeSeoKeywords = trim((string) ($options->keywords ?? ''));
    }
    $sepRaw = function_exists('wi_theme_opt') ? trim((string) wi_theme_opt('seo_title_separator', '-')) : '-';
    $sep = $sepRaw !== '' ? (' ' . $sepRaw . ' ') : ' - ';
    $defaultImg = wi_seo_abs_url(wi_opt('heroImage', wi_theme_image('assets/img/hero.jpg')));

    $title = $siteName;
    $desc = $siteDesc;
    $keywords = '';
    $ogType = 'website';
    $canonical = $siteUrl;
    $image = $defaultImg;
    $published = '';
    $modified = '';
    $authorName = '';
    $section = '';

    try {
        if ($archive->is('index')) {
            $title = $siteName . ($siteDesc !== '' ? $sep . $siteDesc : '');
            if ($homeSeoDesc !== '') {
                $desc = wi_seo_clean_text($homeSeoDesc, 160);
            }
            $keywords = $homeSeoKeywords;
            $canonical = $siteUrl;
        } elseif ($archive->is('post')) {
            $ogType = 'article';
            $customTitle = wi_post_field($archive, 'seo_title', '');
            $customDesc = wi_post_field($archive, 'seo_desc', '');
            $aiSummary = wi_post_field($archive, 'ai_summary', '');

            $title = $customTitle !== '' ? $customTitle : trim((string) $archive->title);
            if ($customDesc !== '') {
                $desc = wi_seo_clean_text($customDesc, 160);
            } elseif ($aiSummary !== '') {
                $desc = wi_seo_clean_text($aiSummary, 160);
            } elseif ($archive->is('tag')) {
            $tagName = trim((string) $archive->getArchiveTitle());
            if ($tagName === '') {
                $tagName = trim((string) wi_archive_title($archive));
            }
            $tagSuffix = function_exists('wi_van_tag_title_suffix') ? wi_van_tag_title_suffix() : '';
            $archDesc = trim((string) wi_archive_desc($archive));
            $title = ($tagName !== '' ? ($tagName . $tagSuffix . $sep) : '') . $siteName;
            $desc = $archDesc !== '' ? wi_seo_clean_text($archDesc, 160) : $siteDesc;
            $reqUri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/';
            $reqPath = parse_url($reqUri, PHP_URL_PATH);
            $canonical = wi_seo_abs_url($reqPath ? $reqPath : '/');
        } else {
                $desc = wi_seo_clean_text(wi_excerpt($archive, 155, '…'), 160);
            }
            if ($desc === '') {
                $desc = $siteDesc;
            }
            $canonical = (string) $archive->permalink;
            $image = wi_seo_abs_url(wi_thumbnail($archive));
            $published = date('c', intval($archive->created));
            $modified = date('c', intval($archive->modified ? $archive->modified : $archive->created));
            $authorName = isset($archive->author) ? (string) $archive->author->screenName : $siteName;
            $postCid = isset($archive->cid) ? intval($archive->cid) : 0;
            if ($postCid > 0) {
                wi_prefetch_post_categories([$postCid]);
            }
            $primaryCat = wi_primary_category(wi_post_categories($archive));
            $section = $primaryCat ? (string) $primaryCat['name'] : '';
        } elseif ($archive->is('page')) {
            $customTitle = wi_post_field($archive, 'seo_title', '');
            $customDesc = wi_post_field($archive, 'seo_desc', '');

            $title = $customTitle !== '' ? $customTitle : trim((string) $archive->title);
            $desc = $customDesc !== '' ? wi_seo_clean_text($customDesc, 160) : wi_seo_clean_text(wi_excerpt($archive, 155, '…'), 160);
            if ($desc === '') {
                $desc = $siteDesc;
            }
            $canonical = (string) $archive->permalink;
            $thumb = wi_post_field($archive, 'thumb', '');
            if ($thumb !== '') {
                $image = wi_seo_abs_url($thumb);
            }
        } elseif ($archive->is('category')) {
            $slug = (string) $archive->getArchiveSlug();
            $catMeta = wi_category_meta_by_slug($slug);
            $catTitle = isset($catMeta['seo_title']) && trim((string) $catMeta['seo_title']) !== ''
                ? trim((string) $catMeta['seo_title'])
                : trim((string) $archive->getArchiveTitle());
            $catDesc = isset($catMeta['seo_desc']) && trim((string) $catMeta['seo_desc']) !== ''
                ? trim((string) $catMeta['seo_desc'])
                : trim((string) $archive->getDescription());
            $catCover = isset($catMeta['cover']) ? wi_safe_cover($catMeta['cover']) : '';

            $title = $catTitle . $sep . $siteName;
            $desc = $catDesc !== '' ? wi_seo_clean_text($catDesc, 160) : $siteDesc;
            $canonical = wi_category_url($slug);
            if ($catCover !== '') {
                $image = wi_seo_abs_url($catCover);
            }
        } elseif ($archive->is('tag')) {
            $tagName = trim((string) $archive->getArchiveTitle());
            if ($tagName === '') {
                $tagName = trim((string) wi_archive_title($archive));
            }
            $tagSuffix = function_exists('wi_van_tag_title_suffix') ? wi_van_tag_title_suffix() : '';
            $archDesc = trim((string) wi_archive_desc($archive));
            $title = ($tagName !== '' ? ($tagName . $tagSuffix . $sep) : '') . $siteName;
            $desc = $archDesc !== '' ? wi_seo_clean_text($archDesc, 160) : $siteDesc;
            $reqUri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/';
            $reqPath = parse_url($reqUri, PHP_URL_PATH);
            $canonical = wi_seo_abs_url($reqPath ? $reqPath : '/');
        } else {
            $archTitle = trim((string) wi_archive_title($archive));
            $archDesc = trim((string) wi_archive_desc($archive));
            $title = ($archTitle !== '' ? $archTitle . $sep : '') . $siteName;
            $desc = $archDesc !== '' ? wi_seo_clean_text($archDesc, 160) : $siteDesc;
            $reqUri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/';
            $reqPath = parse_url($reqUri, PHP_URL_PATH);
            $canonical = wi_seo_abs_url($reqPath ? $reqPath : '/');
        }
    } catch (\Throwable $e) {
        // 降级为站点默认值
    }

    return $memo[$memoKey] = [
        'site_name'  => $siteName,
        'site_url'   => $siteUrl,
        'title'      => $title,
        'desc'       => $desc,
        'keywords'   => $keywords,
        'separator'  => $sepRaw !== '' ? $sepRaw : '-',
        'og_type'    => $ogType,
        'canonical'  => $canonical,
        'image'      => $image,
        'published'  => $published,
        'modified'   => $modified,
        'author'     => $authorName,
        'section'    => $section,
    ];
}

/**
 * 输出 Canonical + OpenGraph + Twitter Card + JSON-LD 结构化数据
 */
function wi_render_seo_meta($archive)
{
    $noindexSearch = function_exists('wi_theme_opt') ? (bool) wi_theme_opt('seo_noindex_search', true) : true;
    $enableThemeSeo = function_exists('wi_theme_opt') ? (bool) wi_theme_opt('enable_theme_seo', true) : true;

    $lines = [];
    try {
        if ($noindexSearch && is_object($archive) && $archive->is('search')) {
            $lines[] = '<meta name="robots" content="noindex, follow">';
        }
    } catch (\Throwable $e) {
    }

    if (!$enableThemeSeo) {
        if (!empty($lines)) {
            echo implode("\n    ", $lines) . "\n";
        }
        return;
    }

    $meta = wi_seo_meta_data($archive);
    $brandLogo = '';
    if (function_exists('wi_resolve_brand_media')) {
        $bm = wi_resolve_brand_media();
        $brandLogo = !empty($bm['logo_light']) ? (string) $bm['logo_light'] : '';
    } elseif (function_exists('wi_custom_site_icon')) {
        $brandLogo = wi_custom_site_icon();
    }
    $logoUrl = $brandLogo !== '' ? wi_seo_abs_url($brandLogo) : wi_seo_abs_url(wi_theme_asset('assets/img/logo.png'));

    if (!empty($meta['keywords'])) {
        $lines[] = '<meta name="keywords" content="' . wi_esc($meta['keywords']) . '">';
    }
    if ($meta['canonical'] !== '') {
        $lines[] = '<link rel="canonical" href="' . wi_esc($meta['canonical']) . '">';
    }

    // OpenGraph
    $lines[] = '<meta property="og:locale" content="zh_CN">';
    $lines[] = '<meta property="og:type" content="' . wi_esc($meta['og_type']) . '">';
    $lines[] = '<meta property="og:site_name" content="' . wi_esc($meta['site_name']) . '">';
    $lines[] = '<meta property="og:title" content="' . wi_esc($meta['title']) . '">';
    if ($meta['desc'] !== '') {
        $lines[] = '<meta property="og:description" content="' . wi_esc($meta['desc']) . '">';
    }
    if ($meta['canonical'] !== '') {
        $lines[] = '<meta property="og:url" content="' . wi_esc($meta['canonical']) . '">';
    }
    if ($meta['image'] !== '') {
        $lines[] = '<meta property="og:image" content="' . wi_esc($meta['image']) . '">';
    }

    if ($meta['og_type'] === 'article') {
        if ($meta['published'] !== '') {
            $lines[] = '<meta property="article:published_time" content="' . wi_esc($meta['published']) . '">';
        }
        if ($meta['modified'] !== '') {
            $lines[] = '<meta property="article:modified_time" content="' . wi_esc($meta['modified']) . '">';
        }
        if ($meta['section'] !== '') {
            $lines[] = '<meta property="article:section" content="' . wi_esc($meta['section']) . '">';
        }
    }

    // Twitter Card
    $lines[] = '<meta name="twitter:card" content="summary_large_image">';
    $lines[] = '<meta name="twitter:title" content="' . wi_esc($meta['title']) . '">';
    if ($meta['desc'] !== '') {
        $lines[] = '<meta name="twitter:description" content="' . wi_esc($meta['desc']) . '">';
    }
    if ($meta['image'] !== '') {
        $lines[] = '<meta name="twitter:image" content="' . wi_esc($meta['image']) . '">';
    }

    // JSON-LD 结构化数据
    $jsonLd = null;
    try {
        if ($archive->is('index')) {
            $jsonLd = [
                '@context'        => 'https://schema.org',
                '@type'           => 'WebSite',
                'name'            => $meta['site_name'],
                'url'             => $meta['site_url'],
                'description'     => $meta['desc'],
                'potentialAction' => [
                    '@type'       => 'SearchAction',
                    'target'      => wi_home_url('?s={search_term_string}'),
                    'query-input' => 'required name=search_term_string',
                ],
            ];
        } elseif ($archive->is('post')) {
            $crumbs = [
                [
                    '@type'    => 'ListItem',
                    'position' => 1,
                    'name'     => '首页',
                    'item'     => $meta['site_url'],
                ],
            ];
            $pos = 2;
            $postCid = isset($archive->cid) ? intval($archive->cid) : 0;
            if ($postCid > 0) {
                wi_prefetch_post_categories([$postCid]);
            }
            $primaryCat = wi_primary_category(wi_post_categories($archive));
            if ($primaryCat) {
                $crumbs[] = [
                    '@type'    => 'ListItem',
                    'position' => $pos++,
                    'name'     => (string) $primaryCat['name'],
                    'item'     => wi_category_url($primaryCat['slug']),
                ];
            }
            $crumbs[] = [
                '@type'    => 'ListItem',
                'position' => $pos,
                'name'     => (string) $archive->title,
                'item'     => $meta['canonical'],
            ];

            $posting = [
                '@type'            => 'BlogPosting',
                'headline'         => $meta['title'],
                'description'      => $meta['desc'],
                'image'            => $meta['image'] !== '' ? [$meta['image']] : [],
                'datePublished'    => $meta['published'],
                'dateModified'     => $meta['modified'],
                'mainEntityOfPage' => [
                    '@type' => 'WebPage',
                    '@id'   => $meta['canonical'],
                ],
                'author'           => [
                    '@type' => 'Person',
                    'name'  => $meta['author'] !== '' ? $meta['author'] : $meta['site_name'],
                ],
                'publisher'        => [
                    '@type' => 'Organization',
                    'name'  => $meta['site_name'],
                    'logo'  => [
                        '@type' => 'ImageObject',
                        'url'   => $logoUrl,
                    ],
                ],
            ];
            if ($meta['section'] !== '') {
                $posting['articleSection'] = $meta['section'];
            }

            $jsonLd = [
                '@context' => 'https://schema.org',
                '@graph'   => [
                    $posting,
                    [
                        '@type'           => 'BreadcrumbList',
                        'itemListElement' => $crumbs,
                    ],
                ],
            ];
        } elseif ($archive->is('page') || $archive->is('category') || $archive->is('tag') || $archive->is('archive')) {
            $leafName = $archive->is('page') ? (string) $archive->title : (string) wi_archive_title($archive);
            $jsonLd = [
                '@context'        => 'https://schema.org',
                '@type'           => 'BreadcrumbList',
                'itemListElement' => [
                    [
                        '@type'    => 'ListItem',
                        'position' => 1,
                        'name'     => '首页',
                        'item'     => $meta['site_url'],
                    ],
                    [
                        '@type'    => 'ListItem',
                        'position' => 2,
                        'name'     => $leafName !== '' ? $leafName : $meta['title'],
                        'item'     => $meta['canonical'],
                    ],
                ],
            ];
        }
    } catch (\Throwable $e) {
        $jsonLd = null;
    }

    if ($jsonLd !== null) {
        $encoded = json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
        if ($encoded !== false) {
            $lines[] = '<script type="application/ld+json">' . $encoded . '</script>';
        }
    }

    echo implode("\n    ", $lines) . "\n";
}

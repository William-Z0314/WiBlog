<?php
/**
 * WiBlog 统一主题设置读取层（inc/theme-options.php）
 *
 * 严格兼容 PHP 7.4+。覆盖 11 个非商城主题设置分组、可视化自定义器草稿预览、
 * 分类独立布局覆写、广告位输出、自定义 CSS/JS 与文章收藏读取。
 * 插件未启用时全部优雅降级，绝不破坏已上线 wi_custom_site_icon() 逻辑。
 *
 * @package WiBlog
 */

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

if (!function_exists('wi_default_theme_options')) {
    /**
     * 11 个非商城主题设置分组默认值（与 porting-contract.md §1.2 严格对齐）
     */
    function wi_default_theme_options(): array
    {
        return [
            // Group 1: 基本设置
            'site_logo_light'             => '',
            'site_logo_dark'              => '',
            'site_favicon'                => '',
            'enable_translate'            => false,
            'default_locale'              => 'zh_CN',
            'enable_site_notify'          => false,
            'site_notify_auto'            => false,
            'site_notify_title'           => '本站最新公告通知',
            'site_notify_desc'            => '',
            'enable_site_comments'        => true,
            'enable_tags_page'            => true,
            'enable_links_page'           => true,
            'main_target_blank'           => false,
            'site_web_css'                => '',
            'site_web_js'                 => '',

            // Group 2: 安全设置
            'login_protect'               => true,
            'login_max_attempts'          => 5,
            'login_lock_minutes'          => 15,
            'admin_login_secret'          => '',
            'site_security_key'           => '',
            'hide_real_download_name'     => true,
            'log_retention_days'          => 30,

            // Group 3: SEO 设置
            'enable_theme_seo'            => true,
            'seo_title_separator'         => '-',
            'seo_home_keywords'           => '',
            'seo_home_description'        => '',
            'seo_noindex_search'          => true,

            // Group 4A: 全局颜色风格
            'enable_dark_toggle'          => true,
            'default_color_mode'          => 'auto',
            'primary_color'               => '',
            'site_width_ratio'            => 75,
            'container_max_px'            => 0,
            'site_bg_color'               => '',
            'site_bg_image'               => '',
            'site_bg_position'            => 'center center',
            'site_bg_repeat'              => 'no-repeat',
            'site_bg_attachment'          => 'scroll',
            'site_bg_size'                => 'cover',
            'header_bg_color'             => '',
            'header_sub_bg_color'         => '',
            'header_text_color'           => '',
            'header_hover_color'          => '',
            'home_header_transparent'     => false,

            // Group 4C: 自定义分类布局
            'term_item_styles'            => [],

            // Group 4E: 网站底部设置
            'enable_footer_widget'        => true,
            'footer_desc'                 => '',
            'footer_contact_html'         => '',
            'footer_copyright_html'       => '',
            'footer_icp_text'             => '',
            'footer_police_text'          => '',
            'footer_police_url'           => '',
            'enable_footer_links'         => true,
            'footer_links'                => [],
            'enable_mobile_bar'           => true,
            'enable_rollbar'              => true,

            // Group 5: 高级筛选
            'enable_archive_filter'       => true,
            'archive_filter_rules'        => [],
            'custom_filter_defs'          => [],

            // Group 6: 高级搜索
            'enable_site_search'          => true,
            'search_title_only'           => false,
            'enable_cat_search'           => true,
            'search_cat_depth'            => 1,
            'search_cat_orderby'          => 'order',

            // Group 7: 登录注册
            'enable_popup_login'          => true,
            'enable_user_login'           => true,
            'enable_user_register'        => true,
            'enable_img_captcha'          => false,
            'enable_mail_captcha'         => false,
            'user_agreement_url'          => '',
            'privacy_policy_url'          => '/privacy-policy.html',
            'login_bg_type'               => 'img',
            'login_bg_img'                => '',
            'login_bg_color'              => '#0f172a',
            'login_accent_color'          => '#3b82f6',

            // Group 8: 广告设置
            'ads_hide_logged_admin'       => false,
            'ad_archive_top'              => false,
            'ad_archive_top_pc'           => '',
            'ad_archive_top_mobile'       => '',
            'ad_archive_bottom'           => false,
            'ad_archive_bottom_pc'        => '',
            'ad_archive_bottom_mobile'    => '',
            'ad_single_top'               => false,
            'ad_single_top_pc'            => '',
            'ad_single_top_mobile'        => '',
            'ad_single_bottom'            => false,
            'ad_single_bottom_pc'         => '',
            'ad_single_bottom_mobile'     => '',

            // Group 9: 邮件扩展
            'mail_admin_events'           => [],
            'mail_use_template'           => true,
            'mail_footer_note'            => '此邮件为系统通知邮件，切勿直接回复',

            // Group 10: 网站优化
            'opt_menu_cache'              => true,
            'opt_upload_md5_rename'       => false,
            'opt_clean_head'              => true,
            'opt_disable_xmlrpc'          => false,
            'opt_speculation_rules'       => true,
            'opt_lazy_content_img'        => true,
            'opt_hide_frontend_admin_links' => false,
            'opt_strip_typecho_brand'     => true,

            // 商城占位（明确关闭）
            'shop_mode'                   => 'close',

            // Van 1: 功能增强（全默认关闭，零性能开销）
            'van_enhance'                 => [
                'logo_shine'           => false,
                'header_vip_btn'       => false,
                'header_vip_url'       => '/vip-prices',
                'illust_popup'         => false,
                'illust_popup_img'     => '',
                'illust_popup_title'   => '',
                'illust_popup_html'    => '',
                'copy_notice'          => false,
                'copy_notice_text'     => '转载请务必保留原文链接，申明来源，谢谢合作！',
                'copy_notice_min_len'  => 20,
                'tag_title_suffix_on'  => false,
                'tag_title_suffix'     => '',
                'leave_title_on'       => false,
                'leave_title_text'     => '',
                'random_views_on'      => false,
                'random_views_max'     => 20,
                'delete_post_media'    => false,
                'auto_tag_on_publish'  => false,
                'barrage_on'           => false,
                'barrage_max_rows'     => 3,
                'barrage_bg_color'     => 'rgba(15,23,42,0.72)',
                'go_link_on'           => false,
                'go_link_whitelist'    => '',
                'footer_promo_on'      => false,
                'footer_promo_single'  => false,
                'footer_promo_tag'     => 'NEW',
                'footer_promo_title'   => '',
                'footer_promo_btn'     => '查看详情',
                'footer_promo_url'     => '',
                'reading_heartbeat_on' => false,
            ],

            // Van 2: 网站防复制保护（12 项，全默认关闭；管理员默认豁免）
            'van_protect'                 => [
                'disable_right_click'  => false,
                'disable_select_text'  => false,
                'disable_drag_image'   => false,
                'disable_devtools'     => false,
                'disable_print'        => false,
                'disable_view_source'  => false,
                'disable_save_page'    => false,
                'disable_select_all'   => false,
                'disable_copy'         => false,
                'disable_cut'          => false,
                'exempt_admin'         => true,
                'exempt_logged_in'     => false,
            ],

            // Van 3: 特效美化（全默认关闭，零外部 CDN）
            'van_beautify'                => [
                'custom_cursor'        => false,
                'cursor_default_url'   => '',
                'cursor_hover_url'     => '',
                'mouse_follow'         => false,
                'click_boom'           => false,
                'click_love'           => false,
                'cherry_fall'          => false,
                'custom_scrollbar'     => false,
                'text_input_boom'      => false,
            ],

            // Van 4: 独立页面配置
            'van_pages'                   => [
                'notice_head_on'       => true,
                'notice_head_bg'       => '',
                'notice_head_subtitle' => '',
                'notice_items'         => [],
                'qq_head_on'           => true,
                'qq_head_bg'           => '',
                'qq_head_subtitle'     => '',
                'qq_groups'            => [],
                'qq_footer_notes'      => [],
                'service_bg'           => '',
                'service_title'        => '',
                'service_subtitle'     => '',
                'service_sales_title'  => '销售与售后咨询',
                'service_sales_list'   => [],
                'service_biz_title'    => '商务与合作咨询',
                'service_biz_list'     => [],
                'vip1_bg'              => '',
                'vip1_highlights'      => [],
                'vip1_plans'           => [],
                'vip1_perks_title'     => '会员尊享特权',
                'vip1_perks_desc'      => '',
                'vip1_perks'           => [],
                'vip1_faq_title'       => '常见问题',
                'vip1_faq_desc'        => '',
                'vip1_faqs'            => [],
                'vip2_bg'              => '',
                'vip2_hero_img'        => '',
                'vip2_hero'            => [],
                'vip2_plans_title'     => '会员价格',
                'vip2_plans_desc'      => '',
                'vip2_plans'           => [],
                'vip2_perks_title'     => '会员尊享特权',
                'vip2_perks_desc'      => '',
                'vip2_perks'           => [],
                'vip2_faq_title'       => '常见问题',
                'vip2_faq_desc'        => '',
                'vip2_faqs'            => [],
                'vip2_side_title'      => '特权说明',
                'vip2_side_btn'        => '开通会员',
                'vip2_side_url'        => '/vip-prices',
                'vip2_side_items'      => [],
                'links_banner_on'      => false,
                'links_banner_img'     => '',
                'links_banner_title'   => '',
                'links_banner_subtitle'=> '',
                'links_notice_html'    => '',
            ],
        ];
    }
}

if (!function_exists('wi_is_customizer_preview')) {
    /**
     * 判断当前请求是否为合法的管理员可视化自定义器草稿预览态
     */
    function wi_is_customizer_preview(): bool
    {
        static $result = null;
        if ($result !== null) {
            return $result;
        }

        if (empty($_GET['wi_preview']) || (string) $_GET['wi_preview'] !== '1') {
            return $result = false;
        }
        $token = isset($_GET['wi_preview_token']) ? trim((string) $_GET['wi_preview_token']) : '';
        if ($token === '') {
            return $result = false;
        }

        try {
            $user = \Widget\User::alloc();
            if (!$user->hasLogin() || !$user->pass('administrator', true)) {
                return $result = false;
            }
            $uid = intval($user->uid);
            $class = function_exists('wi_admin_class') ? wi_admin_class() : null;
            if (!$class) {
                return $result = false;
            }
            if (method_exists($class, 'verifyPreviewToken')) {
                return $result = (bool) $class::verifyPreviewToken($token, $uid);
            }
            $secret = method_exists($class, 'securityKey')
                ? (string) $class::securityKey()
                : (method_exists($class, 'setting') ? (string) $class::setting('site_security_key', '') : '');
            if ($secret === '') {
                $secret = md5(__TYPECHO_ROOT_DIR__);
            }
            $nowBucket = date('YmdH');
            $prevBucket = date('YmdH', time() - 3600);
            $expectedNow = hash_hmac('sha256', 'wi_preview|' . $uid . '|' . $nowBucket, $secret);
            $expectedPrev = hash_hmac('sha256', 'wi_preview|' . $uid . '|' . $prevBucket, $secret);
            return $result = (hash_equals($expectedNow, $token) || hash_equals($expectedPrev, $token));
        } catch (\Throwable $e) {
            return $result = false;
        }
    }
}

if (!function_exists('wi_customizer_draft_meta')) {
    /**
     * 读取预览态草稿元信息（identity 覆盖等）
     */
    function wi_customizer_draft_meta(): array
    {
        static $meta = null;
        if ($meta !== null) {
            return $meta;
        }
        if (!wi_is_customizer_preview()) {
            return $meta = [];
        }
        $class = function_exists('wi_admin_class') ? wi_admin_class() : null;
        if (!$class || !method_exists($class, 'setting')) {
            return $meta = [];
        }
        try {
            $raw = (string) $class::setting('customizer_draft_meta', '');
            if ($raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    return $meta = $decoded;
                }
            }
        } catch (\Throwable $e) {
            // 静默回退
        }
        return $meta = [];
    }
}

if (!function_exists('wi_theme_options')) {
    /**
     * 读取合并后的全量主题设置（请求级静态记忆；预览态自动叠加草稿）
     */
    function wi_theme_options(): array
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }

        $defaults = wi_default_theme_options();
        $opts = $defaults;
        $class = function_exists('wi_admin_class') ? wi_admin_class() : null;
        $bundle = function_exists('wi_front_bundle') ? wi_front_bundle() : null;

        if ($class || is_array($bundle)) {
            try {
                if (is_array($bundle) && isset($bundle['theme_options']) && is_array($bundle['theme_options'])) {
                    $opts = array_merge($defaults, $bundle['theme_options']);
                } elseif ($class && method_exists($class, 'themeOptions')) {
                    $loaded = $class::themeOptions();
                    if (is_array($loaded)) {
                        $opts = array_merge($defaults, $loaded);
                    }
                } elseif ($class && method_exists($class, 'setting')) {
                    $raw = (string) $class::setting('theme_options_json', '');
                    if ($raw !== '') {
                        $decoded = json_decode($raw, true);
                        if (is_array($decoded)) {
                            $opts = array_merge($defaults, $decoded);
                        }
                    }
                }

                // 兼容既有扁平键同步（优先复用 frontBundle.settings，零额外读取）
                $flat = null;
                if (is_array($bundle) && isset($bundle['settings']) && is_array($bundle['settings'])) {
                    $flat = $bundle['settings'];
                } elseif ($class && method_exists($class, 'settings')) {
                    $flat = $class::settings();
                }
                if (is_array($flat)) {
                    if (isset($flat['site_width_ratio']) && is_numeric($flat['site_width_ratio'])) {
                        $w = intval($flat['site_width_ratio']);
                        if (in_array($w, [50, 60, 75, 85, 95], true)) {
                            $opts['site_width_ratio'] = $w;
                        }
                    }
                    if (isset($flat['auth_modal_register_enabled'])) {
                        $opts['enable_user_register'] = ((string) $flat['auth_modal_register_enabled'] === '1');
                    }
                }

                // 预览态叠加草稿 CSS 与站点身份设置
                if (wi_is_customizer_preview()) {
                    if ($class && method_exists($class, 'setting')) {
                        $cssDraft = (string) $class::setting('custom_css_draft', '');
                        if ($cssDraft !== '') {
                            $opts['site_web_css'] = $cssDraft;
                        }
                    }
                    $draftMeta = wi_customizer_draft_meta();
                    if (!empty($draftMeta['identity']) && is_array($draftMeta['identity'])) {
                        $id = $draftMeta['identity'];
                        if (isset($id['primary_color']) && is_string($id['primary_color'])) {
                            $opts['primary_color'] = trim($id['primary_color']);
                        }
                        if (isset($id['default_color_mode']) && in_array($id['default_color_mode'], ['light', 'dark', 'auto'], true)) {
                            $opts['default_color_mode'] = $id['default_color_mode'];
                        }
                        if (isset($id['site_width_ratio']) && in_array(intval($id['site_width_ratio']), [50, 60, 75, 85, 95], true)) {
                            $opts['site_width_ratio'] = intval($id['site_width_ratio']);
                        }
                    }
                }
            } catch (\Throwable $e) {
                $opts = $defaults;
            }
        }

        // 深度合并 Van 4 组嵌套配置，避免部分保存覆盖默认子键
        foreach (['van_enhance', 'van_protect', 'van_beautify', 'van_pages'] as $vanKey) {
            if (isset($defaults[$vanKey]) && is_array($defaults[$vanKey])) {
                $loadedGroup = (isset($opts[$vanKey]) && is_array($opts[$vanKey])) ? $opts[$vanKey] : [];
                $opts[$vanKey] = array_merge($defaults[$vanKey], $loadedGroup);
            }
        }

        return $cached = $opts;
    }
}

if (!function_exists('wi_van_group')) {
    /**
     * 读取指定 Van 配置分组（van_enhance / van_protect / van_beautify / van_pages）
     */
    function wi_van_group(string $group): array
    {
        $opts = wi_theme_options();
        return (isset($opts[$group]) && is_array($opts[$group])) ? $opts[$group] : [];
    }
}

if (!function_exists('wi_wishop_enabled')) {
    /**
     * 软探测 WiShop 独立商城插件是否已激活且未处于关闭模式（停用时 0 报错、0 额外 SQL）
     */
    function wi_wishop_enabled(): bool
    {
        static $enabled = null;
        if ($enabled !== null) {
            return $enabled;
        }
        if (!class_exists('\TypechoPlugin\WiShop\Db')) {
            return $enabled = false;
        }
        try {
            return $enabled = (bool) \TypechoPlugin\WiShop\Db::isEnabled();
        } catch (\Throwable $e) {
            return $enabled = false;
        }
    }
}

if (!function_exists('wi_theme_opt')) {
    /**
     * 读取单项主题配置
     */
    function wi_theme_opt($key, $default = null)
    {
        $opts = wi_theme_options();
        if (array_key_exists($key, $opts)) {
            return $opts[$key];
        }
        return $default;
    }
}

if (!function_exists('wi_preview_home_layout')) {
    /**
     * 读取首页模块编排（自定义器预览态优先读草稿，否则读已发布）
     */
    function wi_preview_home_layout(): array
    {
        if (wi_is_customizer_preview()) {
            $class = function_exists('wi_admin_class') ? wi_admin_class() : null;
            if ($class) {
                try {
                    if (method_exists($class, 'homeLayoutDraft')) {
                        $draft = $class::homeLayoutDraft();
                        if (is_array($draft) && !empty($draft)) {
                            return $draft;
                        }
                    } elseif (method_exists($class, 'setting')) {
                        $raw = (string) $class::setting('home_layout_draft_json', '');
                        if ($raw !== '') {
                            $decoded = json_decode($raw, true);
                            if (is_array($decoded) && !empty($decoded)) {
                                return $decoded;
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    // 回退正式布局
                }
            }
        }
        return function_exists('wi_home_layout') ? wi_home_layout() : [];
    }
}

if (!function_exists('wi_site_title_text')) {
    /**
     * 获取当前站点标题（预览态支持草稿站点标题覆盖）
     */
    function wi_site_title_text(): string
    {
        $draftMeta = wi_customizer_draft_meta();
        if (!empty($draftMeta['identity']['title'])) {
            return trim((string) $draftMeta['identity']['title']);
        }
        $options = \Widget\Options::alloc();
        return trim((string) $options->title);
    }
}

if (!function_exists('wi_site_desc_text')) {
    /**
     * 获取当前站点描述（预览态支持草稿站点描述覆盖）
     */
    function wi_site_desc_text(): string
    {
        $draftMeta = wi_customizer_draft_meta();
        if (isset($draftMeta['identity']['description']) && trim((string) $draftMeta['identity']['description']) !== '') {
            return trim((string) $draftMeta['identity']['description']);
        }
        $options = \Widget\Options::alloc();
        return trim((string) $options->description);
    }
}

if (!function_exists('wi_resolve_brand_media')) {
    /**
     * 解析站点亮暗双 Logo 与 Favicon（严格遵守优先级：theme_options > wi_custom_site_icon() > 默认）
     */
    function wi_resolve_brand_media(): array
    {
        static $resolved = null;
        if ($resolved !== null) {
            return $resolved;
        }

        $safeUrl = function ($url) {
            $url = trim((string) $url);
            if ($url === '' || preg_match('/[\x00-\x1F\x7F\s\'"<>()\\\\]/', $url)) {
                return '';
            }
            if (preg_match('/^(?:javascript|vbscript|data):/i', $url)) {
                return '';
            }
            if (strpos($url, '/') === 0) {
                return strpos($url, '//') === 0 ? '' : $url;
            }
            if (!preg_match('#^https?://#i', $url)) {
                return '';
            }
            return (string) \Typecho\Common::safeUrl($url);
        };

        $customSiteIcon = function_exists('wi_custom_site_icon') ? wi_custom_site_icon() : '';
        $optLogoLight = $safeUrl(wi_theme_opt('site_logo_light', ''));
        $optLogoDark = $safeUrl(wi_theme_opt('site_logo_dark', ''));
        $optFavicon = $safeUrl(wi_theme_opt('site_favicon', ''));

        $logoLight = $optLogoLight !== '' ? $optLogoLight : $customSiteIcon;
        $logoDark = $optLogoDark;
        $favicon = $optFavicon !== '' ? $optFavicon : $customSiteIcon;

        return $resolved = [
            'logo_light'        => $logoLight,
            'logo_dark'         => $logoDark,
            'has_custom_light'  => ($logoLight !== ''),
            'has_custom_dark'   => ($logoDark !== ''),
            'favicon'           => $favicon,
        ];
    }
}

if (!function_exists('wi_term_item_style')) {
    /**
     * 按分类 slug 查找自定义分类布局覆盖规则
     */
    function wi_term_item_style($catSlug): array
    {
        $slug = trim((string) $catSlug);
        if ($slug === '') {
            return [];
        }
        $rules = wi_theme_opt('term_item_styles', []);
        if (!is_array($rules) || empty($rules)) {
            return [];
        }

        $allowedRatios = ['2/3', '3/4', '1/1', '4/3', '3/2', '16/9', '21/9'];
        $allowedStyles = ['grid', 'poster', 'list', 'minimal'];

        foreach ($rules as $rule) {
            if (!is_array($rule)) {
                continue;
            }
            $ruleSlug = trim((string) ($rule['cat_slug'] ?? ''));
            if ($ruleSlug === '' || $ruleSlug !== $slug) {
                continue;
            }
            $out = ['cat_slug' => $slug];
            if (isset($rule['thumb_ratio']) && in_array($rule['thumb_ratio'], $allowedRatios, true)) {
                $out['thumb_ratio'] = $rule['thumb_ratio'];
            }
            if (isset($rule['list_style']) && in_array($rule['list_style'], $allowedStyles, true)) {
                $out['list_style'] = $rule['list_style'];
            }
            if (isset($rule['list_columns']) && intval($rule['list_columns']) >= 1 && intval($rule['list_columns']) <= 6) {
                $out['list_columns'] = intval($rule['list_columns']);
            }
            foreach (['show_cat', 'show_excerpt', 'show_badge', 'show_meta_bar'] as $bk) {
                if (array_key_exists($bk, $rule)) {
                    $out[$bk] = (bool) $rule[$bk];
                }
            }
            return $out;
        }

        return [];
    }
}

if (!function_exists('wi_render_ad')) {
    /**
     * 渲染广告位（支持 archive_top / archive_bottom / single_top / single_bottom）
     */
    function wi_render_ad($slot): void
    {
        $slot = trim((string) $slot);
        $allowed = ['archive_top', 'archive_bottom', 'single_top', 'single_bottom'];
        if (!in_array($slot, $allowed, true)) {
            return;
        }
        if (!wi_theme_opt('ad_' . $slot, false)) {
            return;
        }
        if (wi_theme_opt('ads_hide_logged_admin', false)) {
            try {
                $user = \Widget\User::alloc();
                if ($user->hasLogin()) {
                    return;
                }
            } catch (\Throwable $e) {
                // 忽略异常
            }
        }

        $pcHtml = trim((string) wi_theme_opt('ad_' . $slot . '_pc', ''));
        $mobileHtml = trim((string) wi_theme_opt('ad_' . $slot . '_mobile', ''));
        if ($pcHtml === '' && $mobileHtml === '') {
            return;
        }
        ?>
        <div class="wi-ad-slot is-slot-<?php echo wi_esc($slot); ?>" aria-label="推广内容">
            <?php if ($pcHtml !== ''): ?>
                <div class="wi-ad-pc<?php echo $mobileHtml === '' ? ' is-all-devices' : ''; ?>"><?php echo $pcHtml; ?></div>
            <?php endif; ?>
            <?php if ($mobileHtml !== ''): ?>
                <div class="wi-ad-mobile<?php echo $pcHtml === '' ? ' is-all-devices' : ''; ?>"><?php echo $mobileHtml; ?></div>
            <?php endif; ?>
        </div>
        <?php
    }
}

if (!function_exists('wi_hex_darken')) {
    /**
     * 将 HEX 色值加深指定百分比（用于派生 --accent-hover）
     */
    function wi_hex_darken(string $hex, int $percent = 12): string
    {
        $h = ltrim($hex, '#');
        if (strlen($h) === 3) {
            $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
        }
        if (strlen($h) !== 6 || !ctype_xdigit($h)) {
            return $hex;
        }
        $factor = max(0, min(100, 100 - $percent)) / 100;
        $r = max(0, min(255, intval(round(hexdec(substr($h, 0, 2)) * $factor))));
        $g = max(0, min(255, intval(round(hexdec(substr($h, 2, 2)) * $factor))));
        $b = max(0, min(255, intval(round(hexdec(substr($h, 4, 2)) * $factor))));
        return sprintf('#%02x%02x%02x', $r, $g, $b);
    }
}

if (!function_exists('wi_hex_rgba')) {
    /**
     * 将 HEX 转为 rgba(...)
     */
    function wi_hex_rgba(string $hex, float $alpha = 0.12): string
    {
        $h = ltrim($hex, '#');
        if (strlen($h) === 3) {
            $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
        }
        if (strlen($h) !== 6 || !ctype_xdigit($h)) {
            return '';
        }
        $r = hexdec(substr($h, 0, 2));
        $g = hexdec(substr($h, 2, 2));
        $b = hexdec(substr($h, 4, 2));
        return sprintf('rgba(%d,%d,%d,%.2f)', $r, $g, $b, $alpha);
    }
}

if (!function_exists('wi_theme_dynamic_css')) {
    /**
     * 生成主题布局配色动态 CSS（主色/容器最大宽/页面背景/顶栏自定义配色）
     */
    function wi_theme_dynamic_css(): string
    {
        $rules = [];
        $rootVars = [];

        $primary = function_exists('wi_safe_color') ? wi_safe_color(wi_theme_opt('primary_color', '')) : '';
        if ($primary !== '' && strpos($primary, '#') === 0) {
            $rootVars[] = '--accent:' . $primary;
            $rootVars[] = '--primary:' . $primary;
            $rootVars[] = '--accent-hover:' . wi_hex_darken($primary, 12);
            $soft = wi_hex_rgba($primary, 0.10);
            $line = wi_hex_rgba($primary, 0.28);
            if ($soft !== '') {
                $rootVars[] = '--accent-soft:' . $soft;
            }
            if ($line !== '') {
                $rootVars[] = '--accent-line:' . $line;
            }
        }

        $headerBg = function_exists('wi_safe_color') ? wi_safe_color(wi_theme_opt('header_bg_color', '')) : '';
        $headerSubBg = function_exists('wi_safe_color') ? wi_safe_color(wi_theme_opt('header_sub_bg_color', '')) : '';
        $headerText = function_exists('wi_safe_color') ? wi_safe_color(wi_theme_opt('header_text_color', '')) : '';
        $headerHover = function_exists('wi_safe_color') ? wi_safe_color(wi_theme_opt('header_hover_color', '')) : '';

        if ($headerBg !== '') {
            $rootVars[] = '--header-bg:' . $headerBg;
        }
        if (!empty($rootVars)) {
            $rules[] = ':root{' . implode(';', $rootVars) . '}';
        }

        if ($headerText !== '') {
            $rules[] = 'html:not([data-theme="dark"]) .site-header .brand,html:not([data-theme="dark"]) .site-header .nav-link,html:not([data-theme="dark"]) .site-header .icon-btn{color:' . $headerText . '}';
        }
        if ($headerHover !== '') {
            $rules[] = 'html:not([data-theme="dark"]) .site-header .nav-link:hover,html:not([data-theme="dark"]) .site-header .nav-link.is-active,html:not([data-theme="dark"]) .site-header .brand:hover{color:' . $headerHover . '}';
        }
        if ($headerSubBg !== '') {
            $rules[] = 'html:not([data-theme="dark"]) .site-header .nav-dropdown,html:not([data-theme="dark"]) .site-header .nav-sub-dropdown{background:' . $headerSubBg . '}';
        }

        $containerMaxPx = intval(wi_theme_opt('container_max_px', 0));
        if ($containerMaxPx >= 960 && $containerMaxPx <= 1920) {
            $rules[] = '@media (min-width:1200px){.container{max-width:min(var(--container),' . $containerMaxPx . 'px)}}';
        }

        $bgColor = function_exists('wi_safe_color') ? wi_safe_color(wi_theme_opt('site_bg_color', '')) : '';
        $bgImg = function_exists('wi_safe_cover') ? wi_safe_cover(wi_theme_opt('site_bg_image', '')) : '';
        $bgDecls = [];
        if ($bgColor !== '') {
            $bgDecls[] = 'background-color:' . $bgColor;
        }
        if ($bgImg !== '') {
            $allowedPos = [
                'left top', 'center top', 'right top',
                'left center', 'center center', 'right center',
                'left bottom', 'center bottom', 'right bottom',
            ];
            $allowedRep = ['no-repeat', 'repeat', 'repeat-x', 'repeat-y'];
            $allowedAtt = ['scroll', 'fixed'];
            $allowedSize = ['cover', 'contain', 'auto'];

            $pos = (string) wi_theme_opt('site_bg_position', 'center center');
            $rep = (string) wi_theme_opt('site_bg_repeat', 'no-repeat');
            $att = (string) wi_theme_opt('site_bg_attachment', 'scroll');
            $sz  = (string) wi_theme_opt('site_bg_size', 'cover');

            $bgDecls[] = "background-image:url('" . wi_esc($bgImg) . "')";
            $bgDecls[] = 'background-position:' . (in_array($pos, $allowedPos, true) ? $pos : 'center center');
            $bgDecls[] = 'background-repeat:' . (in_array($rep, $allowedRep, true) ? $rep : 'no-repeat');
            $bgDecls[] = 'background-attachment:' . (in_array($att, $allowedAtt, true) ? $att : 'scroll');
            $bgDecls[] = 'background-size:' . (in_array($sz, $allowedSize, true) ? $sz : 'cover');
        }
        if (!empty($bgDecls)) {
            $rules[] = 'html:not([data-theme="dark"]) body{' . implode(';', $bgDecls) . '}';
        }

        return implode("\n", $rules);
    }
}

if (!function_exists('wi_custom_head_css')) {
    /**
     * 获取安全的管理员自定义 CSS（剥离 </style> 防标签逃逸）
     */
    function wi_custom_head_css(): string
    {
        $raw = (string) wi_theme_opt('site_web_css', '');
        if ($raw === '') {
            return '';
        }
        return trim((string) preg_replace('/<\/style/i', '', $raw));
    }
}

if (!function_exists('wi_custom_footer_js')) {
    /**
     * 获取管理员配置的底部自定义 JS/统计代码
     */
    function wi_custom_footer_js(): string
    {
        return trim((string) wi_theme_opt('site_web_js', ''));
    }
}

if (!function_exists('wi_post_favs')) {
    /**
     * 读取文章收藏数（优先命中预取字段表，缺失 favs 键直接返回 0，绝不回退查库）
     */
    function wi_post_favs($archive, bool $fresh = false): int
    {
        $cid = is_object($archive) && isset($archive->cid) ? intval($archive->cid) : intval($archive);
        if ($cid <= 0) {
            return 0;
        }
        if (!$fresh && function_exists('wi_post_fields_map')) {
            $map = wi_post_fields_map($cid);
            return isset($map['favs']) ? max(0, intval($map['favs'])) : 0;
        }
        try {
            $db = \Typecho\Db::get();
            $row = $db->fetchRow(
                $db->select('int_value', 'str_value')
                    ->from('table.fields')
                    ->where('cid = ?', $cid)
                    ->where('name = ?', 'favs')
                    ->limit(1)
            );
            if ($row) {
                $val = intval($row['int_value']);
                if ($val === 0 && isset($row['str_value']) && is_numeric($row['str_value'])) {
                    $val = intval($row['str_value']);
                }
                return max(0, $val);
            }
        } catch (\Throwable $e) {
            // 静默降级
        }
        return 0;
    }
}

if (!function_exists('wi_user_has_faved')) {
    /**
     * 判断指定用户是否已收藏某篇文章（表未建时优雅返回 false）
     */
    function wi_user_has_faved($cid, int $uid = 0): bool
    {
        static $memo = [];
        $cid = intval($cid);
        if ($cid <= 0) {
            return false;
        }
        if ($uid <= 0) {
            try {
                $user = \Widget\User::alloc();
                if (!$user->hasLogin()) {
                    return false;
                }
                $uid = intval($user->uid);
            } catch (\Throwable $e) {
                return false;
            }
        }
        if ($uid <= 0) {
            return false;
        }

        $key = $uid . ':' . $cid;
        if (array_key_exists($key, $memo)) {
            return $memo[$key];
        }

        if (class_exists('\TypechoPlugin\WiAdmin\Services\FavService') && method_exists('\TypechoPlugin\WiAdmin\Services\FavService', 'hasFaved')) {
            try {
                return $memo[$key] = (bool) \TypechoPlugin\WiAdmin\Services\FavService::hasFaved($cid, $uid);
            } catch (\Throwable $e) {
                return $memo[$key] = false;
            }
        }

        try {
            $db = \Typecho\Db::get();
            $row = $db->fetchRow(
                $db->select('id')
                    ->from('table.wi_post_favs')
                    ->where('cid = ?', $cid)
                    ->where('uid = ?', $uid)
                    ->limit(1)
            );
            return $memo[$key] = !empty($row);
        } catch (\Throwable $e) {
            return $memo[$key] = false;
        }
    }
}

if (!function_exists('wi_category_select_options')) {
    /**
     * 构建搜索框分类下拉选项（支持 1..3 级缩进与多种排序）
     */
    function wi_category_select_options(int $depth = 1, string $orderby = 'order'): array
    {
        $depth = max(1, min(3, $depth));
        if (!in_array($orderby, ['order', 'mid', 'name', 'slug', 'count'], true)) {
            $orderby = 'order';
        }

        $all = function_exists('wi_all_categories_cached') ? wi_all_categories_cached() : ['rows' => []];
        $rows = isset($all['rows']) && is_array($all['rows']) ? $all['rows'] : [];
        if (empty($rows)) {
            return [];
        }

        $byParent = [];
        foreach ($rows as $row) {
            if (function_exists('wi_is_uncategorized') && wi_is_uncategorized($row)) {
                continue;
            }
            $parent = isset($row['parent']) ? intval($row['parent']) : 0;
            $byParent[$parent][] = $row;
        }

        $sortFn = function (&$list) use ($orderby) {
            usort($list, function ($a, $b) use ($orderby) {
                switch ($orderby) {
                    case 'mid':
                        return intval($a['mid']) <=> intval($b['mid']);
                    case 'name':
                        return strcmp((string) $a['name'], (string) $b['name']);
                    case 'slug':
                        return strcmp((string) $a['slug'], (string) $b['slug']);
                    case 'count':
                        return intval($b['count']) <=> intval($a['count']);
                    case 'order':
                    default:
                        $oa = isset($a['order']) ? intval($a['order']) : 0;
                        $ob = isset($b['order']) ? intval($b['order']) : 0;
                        return $oa === $ob ? (intval($a['mid']) <=> intval($b['mid'])) : ($oa <=> $ob);
                }
            });
        };

        $out = [];
        $walk = function ($parentId, $level) use (&$walk, &$out, &$byParent, $depth, $sortFn) {
            if ($level > $depth || empty($byParent[$parentId])) {
                return;
            }
            $siblings = $byParent[$parentId];
            $sortFn($siblings);
            $prefix = $level > 1 ? str_repeat('└ ', $level - 1) : '';
            foreach ($siblings as $cat) {
                $out[] = [
                    'mid'   => intval($cat['mid']),
                    'slug'  => (string) $cat['slug'],
                    'name'  => (string) $cat['name'],
                    'label' => $prefix . (string) $cat['name'],
                    'count' => intval($cat['count']),
                    'level' => $level,
                ];
                $walk(intval($cat['mid']), $level + 1);
            }
        };
        $walk(0, 1);

        return $out;
    }
}

if (!function_exists('wi_footer_links_data')) {
    /**
     * 获取首页页脚友情链接（优先自定义 footer_links，为空回退 wi_links 已审核友链）
     */
    function wi_footer_links_data(int $limit = 15): array
    {
        $custom = wi_theme_opt('footer_links', []);
        $out = [];
        if (is_array($custom) && !empty($custom)) {
            foreach ($custom as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $title = trim((string) ($row['title'] ?? ''));
                $href = trim((string) ($row['href'] ?? ''));
                if ($title === '' || $href === '' || preg_match('/^\s*(?:javascript|vbscript|data):/i', $href)) {
                    continue;
                }
                $out[] = ['title' => $title, 'href' => $href];
                if (count($out) >= $limit) {
                    break;
                }
            }
            if (!empty($out)) {
                return $out;
            }
        }

        $cacheKey = 'footer_links_approved_' . $limit;
        if (function_exists('wi_cache_get')) {
            $cached = wi_cache_get($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }
        }

        try {
            $db = \Typecho\Db::get();
            $rows = $db->fetchAll(
                $db->select('name', 'url')
                    ->from('table.wi_links')
                    ->where('status = ?', 'approved')
                    ->order('sort', \Typecho\Db::SORT_ASC)
                    ->order('id', \Typecho\Db::SORT_ASC)
                    ->limit($limit)
            ) ?: [];
            foreach ($rows as $r) {
                $name = trim((string) ($r['name'] ?? ''));
                $url = trim((string) ($r['url'] ?? ''));
                if ($name !== '' && $url !== '' && !preg_match('/^\s*(?:javascript|vbscript|data):/i', $url)) {
                    $out[] = ['title' => $name, 'href' => $url];
                }
            }
            if (function_exists('wi_cache_set')) {
                wi_cache_set($cacheKey, $out, 300);
            }
        } catch (\Throwable $e) {
            // 表未建或无数据时静默返回空
        }

        return $out;
    }
}

if (!function_exists('wi_render_menu_badge')) {
    /**
     * 渲染菜单项徽章/角标（安全配色校验）
     */
    function wi_render_menu_badge(array $item): string
    {
        $badge = isset($item['badge']) ? trim((string) $item['badge']) : '';
        if ($badge === '') {
            return '';
        }
        $colorRaw = isset($item['badge_color']) ? trim((string) $item['badge_color']) : '';
        $presets = ['primary', 'danger', 'success', 'warning', 'info'];
        $cls = 'nav-badge';
        $style = '';
        if (in_array($colorRaw, $presets, true)) {
            $cls .= ' is-' . $colorRaw;
        } elseif ($colorRaw !== '' && function_exists('wi_safe_color')) {
            $safe = wi_safe_color($colorRaw);
            if ($safe !== '') {
                $style = ' style="background:' . wi_esc($safe) . ';color:#fff"';
            }
        } else {
            $cls .= ' is-primary';
        }
        return '<em class="' . wi_esc($cls) . '"' . $style . '>' . wi_esc($badge) . '</em>';
    }
}

<?php

namespace TypechoPlugin\WiAdmin\Services;

use Typecho\Common;
use TypechoPlugin\WiAdmin\Db;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 统一主题设置服务（ThemeOptionsService）
 *
 * 负责 11 个非商城主题设置分组的默认值、白名单校验清洗、与既有 display_settings_json /
 * wi_settings 扁平键的双向同步、以及脱敏导入/导出/重置。
 * 严格兼容 PHP 7.4。
 */
class ThemeOptionsService
{
    /** 扁平键双向同步映射（theme_options 键 => wi_settings 键） */
    private const FLAT_SYNC_MAP = [
        'login_protect'        => 'login_protect',
        'login_max_attempts'   => 'login_max_attempts',
        'login_lock_minutes'   => 'login_lock_minutes',
        'log_retention_days'   => 'log_retention_days',
        'site_width_ratio'     => 'site_width_ratio',
        'enable_user_register' => 'auth_modal_register_enabled',
    ];

    /** SMTP / 邮件扁平键（存于 wi_settings，不在 theme_options_json 重复存密钥） */
    private const MAIL_FLAT_KEYS = [
        'notify_enabled',
        'smtp_host',
        'smtp_port',
        'smtp_secure',
        'smtp_user',
        'smtp_pass',
        'smtp_from_email',
        'smtp_from_name',
        'notify_admin_email',
        'notify_reply_user',
    ];

    /** 导出时自动脱敏/跳过的高敏键 */
    private const SECRET_KEYS = [
        'site_security_key',
        'admin_login_secret',
        'smtp_pass',
    ];

    /** RiPro-V5 历史键名兼容映射（用于备份导入自动适配） */
    private const RIPRO_ALIAS_MAP = [
        'site_logo'                      => 'site_logo_light',
        'is_site_translate_js'           => 'enable_translate',
        'site_default_locale'            => 'default_locale',
        'is_site_notify'                 => 'enable_site_notify',
        'is_site_notify_auto'            => 'site_notify_auto',
        'is_site_comments'               => 'enable_site_comments',
        'is_site_tags_page'              => 'enable_tags_page',
        'is_site_link_manager_page'      => 'enable_links_page',
        'site_main_target_blank'         => 'main_target_blank',
        'site_login_security_param'      => 'admin_login_secret',
        'is_theme_seo'                   => 'enable_theme_seo',
        'is_site_dark_toggle'            => 'enable_dark_toggle',
        'site_default_color_mod'         => 'default_color_mode',
        'site_container_width'           => 'container_max_px',
        'is_site_home_header_transparent'=> 'home_header_transparent',
        'is_site_footer_widget'          => 'enable_footer_widget',
        'site_footer_desc'               => 'footer_desc',
        'site_contact_desc'              => 'footer_contact_html',
        'site_copyright_text'            => 'footer_copyright_html',
        'site_ipc_text'                  => 'footer_icp_text',
        'site_ipc2_text'                 => 'footer_police_text',
        'is_site_term_filter'            => 'enable_archive_filter',
        'is_site_pro_search_title'       => 'search_title_only',
        'is_site_pro_search'             => 'enable_cat_search',
        'pro_search_select_depth'        => 'search_cat_depth',
        'pro_search_select_order'        => 'search_cat_orderby',
        'is_site_popup_login'            => 'enable_popup_login',
        'is_site_user_login'             => 'enable_user_login',
        'is_site_user_register'          => 'enable_user_register',
        'is_site_img_captcha'            => 'enable_img_captcha',
        'is_site_mail_captcha'           => 'enable_mail_captcha',
        'site_user_agreement_href'       => 'user_agreement_url',
        'site_privacy_href'              => 'privacy_policy_url',
        'site_loginpage_bg_type'         => 'login_bg_type',
        'site_loginpage_bg_img'          => 'login_bg_img',
        'ad_archive_bottum'              => 'ad_archive_bottom',
        'ad_archive_bottum_pc'           => 'ad_archive_bottom_pc',
        'ad_archive_bottum_mobile'       => 'ad_archive_bottom_mobile',
        'ad_single_bottum'               => 'ad_single_bottom',
        'ad_single_bottum_pc'            => 'ad_single_bottom_pc',
        'ad_single_bottum_mobile'        => 'ad_single_bottom_mobile',
        'is_site_mail_tpl'               => 'mail_use_template',
        'mail_more_content'              => 'mail_footer_note',
        'is_site_menu_cache'             => 'opt_menu_cache',
        'site_update_file_md5_rename'    => 'opt_upload_md5_rename',
        'remove_wp_head_more'            => 'opt_clean_head',
        'remove_wp_xmlrpc'               => 'opt_disable_xmlrpc',
    ];

    public static function defaults(): array
    {
        return [
            // 1. 基本设置
            'site_logo_light'       => '',
            'site_logo_dark'        => '',
            'site_favicon'          => '',
            'enable_translate'      => false,
            'default_locale'        => 'zh_CN',
            'enable_site_notify'    => false,
            'site_notify_auto'      => false,
            'site_notify_title'     => '本站最新公告通知',
            'site_notify_desc'      => '',
            'enable_site_comments'  => true,
            'enable_tags_page'      => true,
            'enable_links_page'     => true,
            'main_target_blank'     => false,
            'site_web_css'          => '',
            'site_web_js'           => '',

            // 2. 安全设置
            'login_protect'           => true,
            'login_max_attempts'      => 5,
            'login_lock_minutes'      => 15,
            'admin_login_secret'      => '',
            'site_security_key'       => '',
            'hide_real_download_name' => true,
            'log_retention_days'      => 30,

            // 3. SEO 设置
            'enable_theme_seo'    => true,
            'seo_title_separator' => '-',
            'seo_home_keywords'   => '',
            'seo_home_description'=> '',
            'seo_noindex_search'  => true,

            // 4A. 布局设置 - 全局颜色风格
            'enable_dark_toggle'      => true,
            'default_color_mode'      => 'auto',
            'primary_color'           => '',
            'site_width_ratio'        => 75,
            'container_max_px'        => 0,
            'site_bg_color'           => '',
            'site_bg_image'           => '',
            'site_bg_position'        => 'center center',
            'site_bg_repeat'          => 'no-repeat',
            'site_bg_attachment'      => 'scroll',
            'site_bg_size'            => 'cover',
            'header_bg_color'         => '',
            'header_sub_bg_color'     => '',
            'header_text_color'       => '',
            'header_hover_color'      => '',
            'home_header_transparent' => false,

            // 4C. 布局设置 - 自定义分类布局
            'term_item_styles' => [],

            // 4E. 布局设置 - 网站底部设置
            'enable_footer_widget'  => true,
            'footer_desc'           => '',
            'footer_contact_html'   => '',
            'footer_copyright_html' => '',
            'footer_icp_text'       => '',
            'footer_police_text'    => '',
            'footer_police_url'     => '',
            'enable_footer_links'   => true,
            'footer_links'          => [],
            'enable_mobile_bar'     => true,
            'enable_rollbar'        => true,

            // 5. 高级筛选
            'enable_archive_filter' => true,
            'archive_filter_rules'  => [],
            'custom_filter_defs'    => [],

            // 6. 高级搜索
            'enable_site_search' => true,
            'search_title_only'  => false,
            'enable_cat_search'  => true,
            'search_cat_depth'   => 1,
            'search_cat_orderby' => 'order',

            // 7. 登录注册
            'enable_popup_login'   => true,
            'enable_user_login'    => true,
            'enable_user_register' => true,
            'enable_img_captcha'   => false,
            'enable_mail_captcha'  => false,
            'user_agreement_url'   => '',
            'privacy_policy_url'   => '/privacy-policy.html',
            'login_bg_type'        => 'img',
            'login_bg_img'         => '',
            'login_bg_color'       => '#0f172a',
            'login_accent_color'   => '#3b82f6',

            // 8. 广告设置
            'ads_hide_logged_admin'    => false,
            'ad_archive_top'           => false,
            'ad_archive_top_pc'        => '',
            'ad_archive_top_mobile'    => '',
            'ad_archive_bottom'        => false,
            'ad_archive_bottom_pc'     => '',
            'ad_archive_bottom_mobile' => '',
            'ad_single_top'            => false,
            'ad_single_top_pc'         => '',
            'ad_single_top_mobile'     => '',
            'ad_single_bottom'         => false,
            'ad_single_bottom_pc'      => '',
            'ad_single_bottom_mobile'  => '',

            // 9. 邮件设置（非密钥附加项，SMTP 凭据从 wi_settings 扁平键同步）
            'mail_admin_events' => [],
            'mail_use_template' => true,
            'mail_footer_note'  => '此邮件为系统通知邮件，切勿直接回复',

            // 10. 网站优化
            'opt_menu_cache'                => true,
            'opt_upload_md5_rename'         => false,
            'opt_clean_head'                => true,
            'opt_disable_xmlrpc'            => false,
            'opt_speculation_rules'         => true,
            'opt_lazy_content_img'          => true,
            'opt_hide_frontend_admin_links' => false,
            'opt_strip_typecho_brand'       => true,

            // 预留纯博客模式标识（暂缓商城）
            'shop_mode' => 'close',

            // 11. Van 功能增强（默认全关，零性能与视觉突变）
            'van_enhance' => [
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
            ],

            // 12. Van 网站防复制保护（12 项）
            'van_protect' => [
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

            // 13. Van 特效美化（全零外链）
            'van_beautify' => [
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

            // 14. Van 独立页面配置
            'van_pages' => [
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
            ],
        ];
    }

    /**
     * 读取完整主题设置（自动叠加 wi_settings 扁平键保持单一真源；优先命中已清洗缓存）
     */
    public static function getAll(bool $fresh = false): array
    {
        if (!$fresh) {
            $cached = Db::cacheGet('wi_theme_opts_clean');
            if (is_array($cached)) {
                return $cached;
            }
        }

        $def = self::defaults();
        $settings = Db::settings($fresh);
        $raw = trim((string) ($settings['theme_options_json'] ?? ''));
        $stored = [];
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $stored = $decoded;
            }
        }

        $merged = self::sanitize(array_merge($def, $stored));

        // 从 wi_settings 扁平键同步真实值（保证老面板与新面板一致）
        $merged['login_protect'] = (string) ($settings['login_protect'] ?? '1') === '1';
        $merged['login_max_attempts'] = max(1, min(100, (int) ($settings['login_max_attempts'] ?? 5)));
        $merged['login_lock_minutes'] = max(1, min(1440, (int) ($settings['login_lock_minutes'] ?? 15)));
        $merged['log_retention_days'] = max(1, min(3650, (int) ($settings['log_retention_days'] ?? 30)));
        $ratio = (int) ($settings['site_width_ratio'] ?? 75);
        $merged['site_width_ratio'] = in_array($ratio, Db::WIDTH_RATIOS, true) ? $ratio : 75;
        $merged['enable_user_register'] = (string) ($settings['auth_modal_register_enabled'] ?? '1') === '1';

        // 自动确保 site_security_key 存在
        if ($merged['site_security_key'] === '') {
            $merged['site_security_key'] = Db::securityKey();
        }

        Db::cacheSet('wi_theme_opts_clean', $merged, 3600);
        return $merged;
    }

    /**
     * 快捷读取全部或单项主题设置（直接复用已清洗内存态缓存）
     */
    public static function get(?string $key = null, $default = null)
    {
        $all = self::getAll(false);
        if ($key === null) {
            return $all;
        }
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /**
     * 校验并清洗主题设置对象
     */
    public static function sanitize(array $raw): array
    {
        // 支持 RiPro-V5 别名映射
        foreach (self::RIPRO_ALIAS_MAP as $alias => $target) {
            if (array_key_exists($alias, $raw) && !array_key_exists($target, $raw)) {
                $raw[$target] = $raw[$alias];
            }
        }
        // 反向语义兼容：remove_site_search=1 -> enable_site_search=false
        if (array_key_exists('remove_site_search', $raw) && !array_key_exists('enable_site_search', $raw)) {
            $raw['enable_site_search'] = !self::toBool($raw['remove_site_search'], false);
        }

        $def = self::defaults();
        $out = $def;

        // URL 类型字段
        $urlKeys = [
            'site_logo_light', 'site_logo_dark', 'site_favicon',
            'site_bg_image', 'footer_police_url',
            'user_agreement_url', 'privacy_policy_url', 'login_bg_img',
        ];
        foreach ($urlKeys as $k) {
            if (array_key_exists($k, $raw)) {
                $out[$k] = self::sanitizeUrl((string) $raw[$k]);
            }
        }

        // HEX 颜色字段
        $colorKeys = [
            'primary_color', 'site_bg_color',
            'header_bg_color', 'header_sub_bg_color', 'header_text_color', 'header_hover_color',
            'login_bg_color', 'login_accent_color',
        ];
        foreach ($colorKeys as $k) {
            if (array_key_exists($k, $raw)) {
                $c = self::sanitizeHexColor((string) $raw[$k]);
                $out[$k] = ($c === '' && ($k === 'login_bg_color' || $k === 'login_accent_color')) ? $def[$k] : $c;
            }
        }

        // 布尔字段
        $boolKeys = [
            'enable_translate', 'enable_site_notify', 'site_notify_auto',
            'enable_site_comments', 'enable_tags_page', 'enable_links_page', 'main_target_blank',
            'login_protect', 'hide_real_download_name',
            'enable_theme_seo', 'seo_noindex_search',
            'enable_dark_toggle', 'home_header_transparent',
            'enable_footer_widget', 'enable_footer_links', 'enable_mobile_bar', 'enable_rollbar',
            'enable_archive_filter',
            'enable_site_search', 'search_title_only', 'enable_cat_search',
            'enable_popup_login', 'enable_user_login', 'enable_user_register',
            'enable_img_captcha', 'enable_mail_captcha',
            'ads_hide_logged_admin', 'ad_archive_top', 'ad_archive_bottom', 'ad_single_top', 'ad_single_bottom',
            'mail_use_template',
            'opt_menu_cache', 'opt_upload_md5_rename', 'opt_clean_head', 'opt_disable_xmlrpc',
            'opt_speculation_rules', 'opt_lazy_content_img', 'opt_hide_frontend_admin_links', 'opt_strip_typecho_brand',
        ];
        foreach ($boolKeys as $k) {
            if (array_key_exists($k, $raw)) {
                $out[$k] = self::toBool($raw[$k], (bool) $def[$k]);
            }
        }

        // 枚举字段
        $enumMap = [
            'default_locale'     => ['auto', 'zh_CN', 'zh_TW', 'en_US', 'ja_JP', 'ko_KR'],
            'default_color_mode' => ['light', 'dark', 'auto'],
            'site_bg_position'   => ['left top', 'center top', 'right top', 'left center', 'center center', 'right center', 'left bottom', 'center bottom', 'right bottom'],
            'site_bg_repeat'     => ['no-repeat', 'repeat', 'repeat-x', 'repeat-y'],
            'site_bg_attachment' => ['scroll', 'fixed'],
            'site_bg_size'       => ['cover', 'contain', 'auto'],
            'search_cat_orderby' => ['order', 'mid', 'name', 'slug', 'count'],
            'login_bg_type'      => ['img', 'waves', 'clouds', 'net', 'halo'],
        ];
        foreach ($enumMap as $k => $allowed) {
            if (array_key_exists($k, $raw)) {
                $v = trim((string) $raw[$k]);
                $out[$k] = in_array($v, $allowed, true) ? $v : $def[$k];
            }
        }

        // 整数范围字段
        $out['login_max_attempts'] = max(1, min(100, (int) ($raw['login_max_attempts'] ?? $def['login_max_attempts'])));
        $out['login_lock_minutes'] = max(1, min(1440, (int) ($raw['login_lock_minutes'] ?? $def['login_lock_minutes'])));
        $out['log_retention_days'] = max(1, min(3650, (int) ($raw['log_retention_days'] ?? $def['log_retention_days'])));
        $ratio = (int) ($raw['site_width_ratio'] ?? $def['site_width_ratio']);
        $out['site_width_ratio'] = in_array($ratio, Db::WIDTH_RATIOS, true) ? $ratio : 75;
        $maxPx = (int) ($raw['container_max_px'] ?? $def['container_max_px']);
        $out['container_max_px'] = ($maxPx >= 960 && $maxPx <= 1920) ? $maxPx : 0;
        $depth = (int) ($raw['search_cat_depth'] ?? $def['search_cat_depth']);
        $out['search_cat_depth'] = max(1, min(3, $depth));

        // 文本字段
        $out['site_notify_title'] = mb_substr(trim((string) ($raw['site_notify_title'] ?? $def['site_notify_title'])), 0, 120, 'UTF-8');
        $out['site_notify_desc'] = self::sanitizeBasicHtml((string) ($raw['site_notify_desc'] ?? ''), 10000);
        $out['seo_title_separator'] = mb_substr(trim((string) ($raw['seo_title_separator'] ?? $def['seo_title_separator'])), 0, 8, 'UTF-8');
        if ($out['seo_title_separator'] === '') {
            $out['seo_title_separator'] = '-';
        }
        $out['seo_home_keywords'] = mb_substr(trim((string) ($raw['seo_home_keywords'] ?? '')), 0, 255, 'UTF-8');
        $out['seo_home_description'] = mb_substr(trim((string) ($raw['seo_home_description'] ?? '')), 0, 300, 'UTF-8');
        $out['footer_desc'] = mb_substr(trim((string) ($raw['footer_desc'] ?? '')), 0, 300, 'UTF-8');
        $out['footer_contact_html'] = self::sanitizeBasicHtml((string) ($raw['footer_contact_html'] ?? ''), 12000);
        $out['footer_copyright_html'] = self::sanitizeBasicHtml((string) ($raw['footer_copyright_html'] ?? ''), 2000);
        $out['footer_icp_text'] = mb_substr(trim((string) ($raw['footer_icp_text'] ?? '')), 0, 120, 'UTF-8');
        $out['footer_police_text'] = mb_substr(trim((string) ($raw['footer_police_text'] ?? '')), 0, 120, 'UTF-8');
        $out['mail_footer_note'] = mb_substr(trim((string) ($raw['mail_footer_note'] ?? $def['mail_footer_note'])), 0, 200, 'UTF-8');

        // 安全字符串
        $loginSec = trim((string) ($raw['admin_login_secret'] ?? ''));
        $out['admin_login_secret'] = preg_replace('/[^A-Za-z0-9_\-]/', '', substr($loginSec, 0, 40));
        $secKey = trim((string) ($raw['site_security_key'] ?? ''));
        $out['site_security_key'] = preg_replace('/[^a-fA-F0-9]/', '', substr($secKey, 0, 64));

        // 管理员专属 CSS / JS / 广告 HTML
        $css = (string) ($raw['site_web_css'] ?? '');
        $css = str_ireplace('</style', '<\/style', $css);
        $out['site_web_css'] = substr($css, 0, 51200);
        $out['site_web_js'] = substr((string) ($raw['site_web_js'] ?? ''), 0, 51200);

        $adHtmlKeys = [
            'ad_archive_top_pc', 'ad_archive_top_mobile',
            'ad_archive_bottom_pc', 'ad_archive_bottom_mobile',
            'ad_single_top_pc', 'ad_single_top_mobile',
            'ad_single_bottom_pc', 'ad_single_bottom_mobile',
        ];
        foreach ($adHtmlKeys as $k) {
            if (array_key_exists($k, $raw)) {
                $out[$k] = substr((string) $raw[$k], 0, 20480);
            }
        }

        // 邮件管理员事件
        $mailEvents = [];
        if (isset($raw['mail_admin_events']) && is_array($raw['mail_admin_events'])) {
            foreach ($raw['mail_admin_events'] as $ev) {
                $ev = trim((string) $ev);
                if (in_array($ev, ['login', 'register'], true) && !in_array($ev, $mailEvents, true)) {
                    $mailEvents[] = $ev;
                }
            }
        }
        $out['mail_admin_events'] = $mailEvents;

        // 4C. 自定义分类布局重复器
        $out['term_item_styles'] = self::sanitizeTermItemStyles($raw['term_item_styles'] ?? []);

        // 4E. 首页页脚友链重复器
        $out['footer_links'] = self::sanitizeFooterLinks($raw['footer_links'] ?? []);

        // 5. 高级筛选规则与自定义筛选维度
        $out['custom_filter_defs'] = self::sanitizeCustomFilterDefs($raw['custom_filter_defs'] ?? []);
        $out['archive_filter_rules'] = self::sanitizeArchiveFilterRules($raw['archive_filter_rules'] ?? []);

        // 固定非商城纯博客模式占位
        $out['shop_mode'] = 'close';

        // 11-14. Van 子主题 4 组扩展设置清洗
        $out['van_enhance'] = self::sanitizeVanEnhance($raw['van_enhance'] ?? [], $def['van_enhance']);
        $out['van_protect'] = self::sanitizeVanProtect($raw['van_protect'] ?? [], $def['van_protect']);
        $out['van_beautify'] = self::sanitizeVanBeautify($raw['van_beautify'] ?? [], $def['van_beautify']);
        $out['van_pages'] = self::sanitizeVanPages($raw['van_pages'] ?? [], $def['van_pages']);

        return $out;
    }

    /**
     * 局部或全量保存主题设置，并同步关联的扁平键与 display_settings_json
     */
    public static function save(array $patch, ?array $displayPatch = null, ?array $mailFlatPatch = null): array
    {
        $current = self::getAll(true);
        $merged = array_merge($current, $patch);
        $clean = self::sanitize($merged);

        // 1. 写入 theme_options_json
        $json = json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        Db::setSetting('theme_options_json', is_string($json) ? $json : '{}');

        // 2. 同步扁平键（仅当本次 patch 明确包含对应键时同步，避免旧值误覆盖）
        $flatUpdates = [];
        foreach (self::FLAT_SYNC_MAP as $optKey => $flatKey) {
            if (array_key_exists($optKey, $patch)) {
                $val = $clean[$optKey];
                $flatUpdates[$flatKey] = is_bool($val) ? ($val ? '1' : '0') : (string) $val;
            }
        }
        if (!empty($flatUpdates)) {
            Db::saveSettings($flatUpdates);
        }

        // 3. 同步邮件扁平键（若本次提交包含邮件配置）
        if (is_array($mailFlatPatch) && !empty($mailFlatPatch)) {
            $mailUpdates = [];
            foreach (self::MAIL_FLAT_KEYS as $mk) {
                if (array_key_exists($mk, $mailFlatPatch)) {
                    $mailUpdates[$mk] = (string) $mailFlatPatch[$mk];
                }
            }
            if (!empty($mailUpdates)) {
                Db::saveSettings($mailUpdates);
            }
        }

        // 4. 同步 display_settings_json（若本次提交包含列表或文章页配置）
        if (is_array($displayPatch) && !empty($displayPatch)) {
            $curDisplay = Db::displaySettings(true);
            $nextDisplay = Db::sanitizeDisplaySettings(array_merge($curDisplay, $displayPatch));
            Db::saveDisplaySettings($nextDisplay);
        }

        Db::purgePageCache('theme.options');
        return $clean;
    }

    /**
     * 导出完整主题配置备份（自动脱敏密钥，不含文章/用户数据）
     */
    public static function exportBackup(): array
    {
        $opts = self::getAll(true);
        foreach (self::SECRET_KEYS as $sk) {
            if (array_key_exists($sk, $opts)) {
                $opts[$sk] = '';
            }
        }

        $settings = Db::settings(true);
        $mailPublic = [];
        foreach (self::MAIL_FLAT_KEYS as $mk) {
            if ($mk === 'smtp_pass') {
                continue;
            }
            $mailPublic[$mk] = (string) ($settings[$mk] ?? '');
        }

        return [
            'format'           => 'wiblog-theme-options',
            'version'          => Db::VERSION,
            'exported_at'      => date('c'),
            'theme_options'    => $opts,
            'display_settings' => Db::displaySettings(true),
            'home_layout'      => Db::homeLayout(true),
            'sidebar_widgets'  => Db::sidebarWidgets(true),
            'mail_settings'    => $mailPublic,
        ];
    }

    /**
     * 从 JSON 数组导入主题配置备份（支持本格式与 RiPro-V5 扁平 JSON 自动映射）
     */
    public static function importBackup(array $data): array
    {
        $counts = [
            'theme_options'    => 0,
            'display_settings' => 0,
            'home_layout'      => 0,
            'sidebar_widgets'  => 0,
        ];

        $currentOpts = self::getAll(true);

        // 兼容直接粘贴 RiPro-V5 导出 JSON（无 theme_options 包裹）
        $optPatch = isset($data['theme_options']) && is_array($data['theme_options'])
            ? $data['theme_options']
            : (isset($data['format']) ? [] : $data);

        if (!empty($optPatch)) {
            // 保留现有安全密钥，避免导入空串覆盖
            foreach (self::SECRET_KEYS as $sk) {
                if (array_key_exists($sk, $optPatch) && trim((string) $optPatch[$sk]) === '') {
                    unset($optPatch[$sk]);
                }
            }
            $mailPatch = isset($data['mail_settings']) && is_array($data['mail_settings']) ? $data['mail_settings'] : null;
            if (is_array($mailPatch)) {
                unset($mailPatch['smtp_pass']);
            }
            $merged = array_merge($currentOpts, $optPatch);
            self::save($merged, null, $mailPatch);
            $counts['theme_options'] = count($optPatch);
        }

        if (isset($data['display_settings']) && is_array($data['display_settings'])) {
            $cleanDisp = Db::sanitizeDisplaySettings($data['display_settings']);
            Db::saveDisplaySettings($cleanDisp);
            $counts['display_settings'] = count($cleanDisp);
        }

        if (isset($data['home_layout']) && is_array($data['home_layout'])) {
            $cleanHome = Db::sanitizeHomeLayout($data['home_layout']);
            Db::saveHomeLayout($cleanHome);
            $counts['home_layout'] = count($cleanHome);
        }

        if (isset($data['sidebar_widgets']) && is_array($data['sidebar_widgets'])) {
            $cleanSide = Db::sanitizeSidebarWidgets($data['sidebar_widgets']);
            Db::saveSidebarWidgets($cleanSide);
            $counts['sidebar_widgets'] = count($cleanSide);
        }

        Db::purgePageCache('theme.options.import');
        return $counts;
    }

    /**
     * 恢复出厂默认主题与显示设置（保留安全密钥与 SMTP 密码，不删除内容数据）
     */
    public static function resetToDefaults(): array
    {
        $current = self::getAll(true);
        $def = self::defaults();
        $def['site_security_key'] = $current['site_security_key'] !== '' ? $current['site_security_key'] : Db::securityKey();
        $def['admin_login_secret'] = $current['admin_login_secret'];

        self::save($def, Db::defaultDisplaySettings(), null);
        Db::saveHomeLayout(Db::defaultHomeLayout());
        Db::saveSidebarWidgets(Db::defaultSidebarWidgets());
        Db::discardCustomizerDraft();
        Db::purgePageCache('theme.options.reset');
        return $def;
    }

    /**
     * 白名单安全 HTML 过滤（供公告弹窗、页脚联系我们、页脚版权等使用）
     */
    public static function sanitizeBasicHtml(string $html, int $maxBytes = 10000): string
    {
        $raw = trim($html);
        if ($raw === '') {
            return '';
        }
        $raw = substr($raw, 0, $maxBytes);
        if (method_exists(Common::class, 'removeXSS')) {
            $raw = (string) Common::removeXSS($raw);
        }
        $allowedTags = '<p><br><strong><b><em><i><a><ul><ol><li><code><span><img><div><small><hr>';
        $clean = strip_tags($raw, $allowedTags);
        $clean = (string) preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean);
        $clean = (string) preg_replace('/(href|src)\s*=\s*(["\'])\s*(?:javascript|vbscript|data):[^"\']*\2/i', '$1=$2#$2', $clean);
        return trim($clean);
    }

    private static function sanitizeTermItemStyles($rows): array
    {
        if (!is_array($rows)) {
            return [];
        }
        $allowedRatios = ['2/3', '3/4', '1/1', '4/3', '3/2', '16/9', '21/9'];
        $allowedStyles = ['grid', 'poster', 'list', 'minimal'];
        $seen = [];
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row) || count($out) >= 50) {
                continue;
            }
            $slug = mb_substr(trim((string) ($row['cat_slug'] ?? '')), 0, 80, 'UTF-8');
            if ($slug === '' || isset($seen[$slug])) {
                continue;
            }
            $seen[$slug] = true;
            $ratio = (string) ($row['thumb_ratio'] ?? '3/2');
            $style = (string) ($row['list_style'] ?? 'grid');
            $out[] = [
                'cat_slug'      => $slug,
                'thumb_ratio'   => in_array($ratio, $allowedRatios, true) ? $ratio : '3/2',
                'list_style'    => in_array($style, $allowedStyles, true) ? $style : 'grid',
                'list_columns'  => max(1, min(6, (int) ($row['list_columns'] ?? 4))),
                'show_cat'      => self::toBool($row['show_cat'] ?? true, true),
                'show_excerpt'  => self::toBool($row['show_excerpt'] ?? true, true),
                'show_badge'    => self::toBool($row['show_badge'] ?? true, true),
                'show_meta_bar' => self::toBool($row['show_meta_bar'] ?? true, true),
            ];
        }
        return $out;
    }

    private static function sanitizeFooterLinks($rows): array
    {
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row) || count($out) >= 30) {
                continue;
            }
            $title = mb_substr(trim((string) ($row['title'] ?? '')), 0, 60, 'UTF-8');
            $href = self::sanitizeUrl((string) ($row['href'] ?? ''));
            if ($title === '' || $href === '') {
                continue;
            }
            $out[] = [
                'title' => $title,
                'href'  => $href,
            ];
        }
        return $out;
    }

    private static function sanitizeCustomFilterDefs($rows): array
    {
        if (!is_array($rows)) {
            return [];
        }
        $seen = [];
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row) || count($out) >= 12) {
                continue;
            }
            $name = mb_substr(trim((string) ($row['name'] ?? '')), 0, 30, 'UTF-8');
            $key = preg_replace('/[^a-zA-Z0-9_]/', '', trim((string) ($row['key'] ?? '')));
            $key = substr((string) $key, 0, 40);
            if ($name === '' || $key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $options = [];
            $rawOpts = $row['options'] ?? [];
            if (is_string($rawOpts)) {
                $rawOpts = preg_split('/[\r\n,，|]+/u', $rawOpts) ?: [];
            }
            if (is_array($rawOpts)) {
                foreach ($rawOpts as $opt) {
                    $opt = mb_substr(trim((string) $opt), 0, 40, 'UTF-8');
                    if ($opt !== '' && !in_array($opt, $options, true)) {
                        $options[] = $opt;
                    }
                    if (count($options) >= 30) {
                        break;
                    }
                }
            }
            $out[] = [
                'name'    => $name,
                'key'     => $key,
                'options' => $options,
            ];
        }
        return $out;
    }

    private static function sanitizeArchiveFilterRules($rows): array
    {
        if (!is_array($rows)) {
            return [];
        }
        $allowedOrderby = ['order', 'mid', 'name', 'slug', 'count'];
        $seen = [];
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row) || count($out) >= 40) {
                continue;
            }
            $slug = mb_substr(trim((string) ($row['cat_slug'] ?? '')), 0, 80, 'UTF-8');
            if ($slug === '' || isset($seen[$slug])) {
                continue;
            }
            $seen[$slug] = true;
            $topCats = [];
            $rawTop = $row['top_cat_slugs'] ?? [];
            if (is_string($rawTop)) {
                $rawTop = preg_split('/[\r\n,，]+/u', $rawTop) ?: [];
            }
            if (is_array($rawTop)) {
                foreach ($rawTop as $s) {
                    $s = mb_substr(trim((string) $s), 0, 80, 'UTF-8');
                    if ($s !== '' && !in_array($s, $topCats, true)) {
                        $topCats[] = $s;
                    }
                    if (count($topCats) >= 30) {
                        break;
                    }
                }
            }
            $customFields = [];
            $rawCf = $row['custom_fields'] ?? [];
            if (is_string($rawCf)) {
                $rawCf = preg_split('/[\r\n,，]+/u', $rawCf) ?: [];
            }
            if (is_array($rawCf)) {
                foreach ($rawCf as $cf) {
                    $cf = preg_replace('/[^a-zA-Z0-9_]/', '', trim((string) $cf));
                    if ($cf !== '' && !in_array($cf, $customFields, true)) {
                        $customFields[] = $cf;
                    }
                }
            }
            $orderby = (string) ($row['child_orderby'] ?? 'order');
            $order = strtoupper((string) ($row['child_order'] ?? 'ASC'));
            $out[] = [
                'cat_slug'        => $slug,
                'top_cat_slugs'   => $topCats,
                'show_child_cats' => self::toBool($row['show_child_cats'] ?? true, true),
                'child_orderby'   => in_array($orderby, $allowedOrderby, true) ? $orderby : 'order',
                'child_order'     => $order === 'DESC' ? 'DESC' : 'ASC',
                'show_tags'       => self::toBool($row['show_tags'] ?? true, true),
                'show_sort'       => self::toBool($row['show_sort'] ?? true, true),
                'custom_fields'   => $customFields,
            ];
        }
        return $out;
    }

    public static function sanitizeUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '' || $url === '#') {
            return $url;
        }
        if (preg_match('/[\x00-\x1F\x7F\s\'"<>()\\\\]/', $url)) {
            return '';
        }
        if (preg_match('/^(?:javascript|vbscript|data):/i', $url)) {
            return '';
        }
        if (strpos($url, '/') === 0) {
            return strpos($url, '//') === 0 ? '' : mb_substr($url, 0, 500, 'UTF-8');
        }
        if (preg_match('#^https?://#i', $url)) {
            $safe = (string) Common::safeUrl($url);
            return ($safe !== '' && filter_var($safe, FILTER_VALIDATE_URL)) ? mb_substr($safe, 0, 500, 'UTF-8') : '';
        }
        return '';
    }

    public static function sanitizeHexColor(string $color): string
    {
        $color = trim($color);
        if ($color === '') {
            return '';
        }
        if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $color)) {
            return strtolower($color);
        }
        return '';
    }

    private static function sanitizeCssColor(string $color, string $default = ''): string
    {
        $c = trim($color);
        if ($c === '') {
            return $default;
        }
        if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $c)) {
            return strtolower($c);
        }
        if (preg_match('/^rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}(?:\s*,\s*(?:0|1|0?\.\d+))?\s*\)$/', $c)) {
            return $c;
        }
        return $default;
    }

    private static function sanitizeVanEnhance($raw, array $def): array
    {
        if (!is_array($raw)) {
            return $def;
        }
        $out = $def;
        $bools = [
            'logo_shine', 'header_vip_btn', 'illust_popup', 'copy_notice',
            'tag_title_suffix_on', 'leave_title_on', 'random_views_on',
            'delete_post_media', 'auto_tag_on_publish', 'barrage_on',
            'go_link_on', 'footer_promo_on', 'footer_promo_single',
        ];
        foreach ($bools as $k) {
            if (array_key_exists($k, $raw)) {
                $out[$k] = self::toBool($raw[$k], (bool) $def[$k]);
            }
        }
        $out['header_vip_url'] = self::sanitizeUrl((string) ($raw['header_vip_url'] ?? $def['header_vip_url']));
        if ($out['header_vip_url'] === '') {
            $out['header_vip_url'] = '/vip-prices';
        }
        $out['illust_popup_img'] = self::sanitizeUrl((string) ($raw['illust_popup_img'] ?? ''));
        $out['illust_popup_title'] = mb_substr(trim((string) ($raw['illust_popup_title'] ?? '')), 0, 120, 'UTF-8');
        $out['illust_popup_html'] = self::sanitizeBasicHtml((string) ($raw['illust_popup_html'] ?? ''), 10000);
        $out['copy_notice_text'] = mb_substr(trim((string) ($raw['copy_notice_text'] ?? $def['copy_notice_text'])), 0, 200, 'UTF-8');
        $out['copy_notice_min_len'] = max(1, min(500, (int) ($raw['copy_notice_min_len'] ?? $def['copy_notice_min_len'])));
        $out['tag_title_suffix'] = mb_substr(trim((string) ($raw['tag_title_suffix'] ?? '')), 0, 60, 'UTF-8');
        $out['leave_title_text'] = mb_substr(trim((string) ($raw['leave_title_text'] ?? '')), 0, 100, 'UTF-8');
        $out['random_views_max'] = max(1, min(500, (int) ($raw['random_views_max'] ?? $def['random_views_max'])));
        $out['barrage_max_rows'] = max(1, min(8, (int) ($raw['barrage_max_rows'] ?? $def['barrage_max_rows'])));
        $out['barrage_bg_color'] = self::sanitizeCssColor((string) ($raw['barrage_bg_color'] ?? ''), (string) $def['barrage_bg_color']);
        $wlLines = [];
        foreach (preg_split('/[\r\n,;]+/', (string) ($raw['go_link_whitelist'] ?? '')) ?: [] as $line) {
            $dom = strtolower(trim($line));
            $dom = (string) preg_replace('#^https?://#i', '', $dom);
            $dom = trim(explode('/', $dom)[0] ?? '');
            if ($dom !== '' && preg_match('/^[a-z0-9.\-]{2,120}$/', $dom) && !in_array($dom, $wlLines, true)) {
                $wlLines[] = $dom;
                if (count($wlLines) >= 200) {
                    break;
                }
            }
        }
        $out['go_link_whitelist'] = implode("\n", $wlLines);
        $out['footer_promo_tag'] = mb_substr(trim((string) ($raw['footer_promo_tag'] ?? $def['footer_promo_tag'])), 0, 20, 'UTF-8');
        $out['footer_promo_title'] = mb_substr(trim((string) ($raw['footer_promo_title'] ?? '')), 0, 160, 'UTF-8');
        $out['footer_promo_btn'] = mb_substr(trim((string) ($raw['footer_promo_btn'] ?? $def['footer_promo_btn'])), 0, 40, 'UTF-8');
        $out['footer_promo_url'] = self::sanitizeUrl((string) ($raw['footer_promo_url'] ?? ''));
        return $out;
    }

    private static function sanitizeVanProtect($raw, array $def): array
    {
        if (!is_array($raw)) {
            return $def;
        }
        $out = $def;
        foreach ($def as $k => $v) {
            if (array_key_exists($k, $raw)) {
                $out[$k] = self::toBool($raw[$k], (bool) $v);
            }
        }
        return $out;
    }

    private static function sanitizeVanBeautify($raw, array $def): array
    {
        if (!is_array($raw)) {
            return $def;
        }
        $out = $def;
        foreach (['custom_cursor', 'mouse_follow', 'click_boom', 'click_love', 'cherry_fall', 'custom_scrollbar', 'text_input_boom'] as $k) {
            if (array_key_exists($k, $raw)) {
                $out[$k] = self::toBool($raw[$k], (bool) $def[$k]);
            }
        }
        $out['cursor_default_url'] = self::sanitizeUrl((string) ($raw['cursor_default_url'] ?? ''));
        $out['cursor_hover_url'] = self::sanitizeUrl((string) ($raw['cursor_hover_url'] ?? ''));
        return $out;
    }

    private static function sanitizeVanPages($raw, array $def): array
    {
        if (!is_array($raw)) {
            return $def;
        }
        $out = $def;
        $out['notice_head_on'] = self::toBool($raw['notice_head_on'] ?? $def['notice_head_on'], true);
        $out['notice_head_bg'] = self::sanitizeUrl((string) ($raw['notice_head_bg'] ?? ''));
        $out['notice_head_subtitle'] = mb_substr(trim((string) ($raw['notice_head_subtitle'] ?? '')), 0, 160, 'UTF-8');
        $noticeItems = [];
        if (isset($raw['notice_items']) && is_array($raw['notice_items'])) {
            foreach ($raw['notice_items'] as $it) {
                if (!is_array($it) || count($noticeItems) >= 50) {
                    continue;
                }
                $title = mb_substr(trim((string) ($it['title'] ?? '')), 0, 120, 'UTF-8');
                $content = self::sanitizeBasicHtml((string) ($it['content'] ?? ''), 4000);
                if ($title === '' && $content === '') {
                    continue;
                }
                $date = trim((string) ($it['date'] ?? ''));
                $noticeItems[] = [
                    'title'   => $title,
                    'date'    => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : date('Y-m-d'),
                    'content' => $content,
                ];
            }
        }
        $out['notice_items'] = $noticeItems;

        $out['qq_head_on'] = self::toBool($raw['qq_head_on'] ?? $def['qq_head_on'], true);
        $out['qq_head_bg'] = self::sanitizeUrl((string) ($raw['qq_head_bg'] ?? ''));
        $out['qq_head_subtitle'] = mb_substr(trim((string) ($raw['qq_head_subtitle'] ?? '')), 0, 160, 'UTF-8');
        $qqGroups = [];
        if (isset($raw['qq_groups']) && is_array($raw['qq_groups'])) {
            foreach ($raw['qq_groups'] as $g) {
                if (!is_array($g) || count($qqGroups) >= 30) {
                    continue;
                }
                $t = mb_substr(trim((string) ($g['title'] ?? '')), 0, 80, 'UTF-8');
                $n = mb_substr(trim((string) ($g['num'] ?? '')), 0, 40, 'UTF-8');
                if ($t === '' && $n === '') {
                    continue;
                }
                $qqGroups[] = [
                    'title'  => $t,
                    'num'    => $n,
                    'people' => mb_substr(trim((string) ($g['people'] ?? '')), 0, 30, 'UTF-8'),
                    'href'   => self::sanitizeUrl((string) ($g['href'] ?? '')),
                    'img'    => self::sanitizeUrl((string) ($g['img'] ?? '')),
                ];
            }
        }
        $out['qq_groups'] = $qqGroups;

        $qqNotes = [];
        if (isset($raw['qq_footer_notes']) && is_array($raw['qq_footer_notes'])) {
            foreach ($raw['qq_footer_notes'] as $fn) {
                if (!is_array($fn) || count($qqNotes) >= 10) {
                    continue;
                }
                $t = mb_substr(trim((string) ($fn['title'] ?? '')), 0, 80, 'UTF-8');
                $txt = self::sanitizeBasicHtml((string) ($fn['text'] ?? ''), 4000);
                if ($t === '' && $txt === '') {
                    continue;
                }
                $qqNotes[] = ['title' => $t, 'text' => $txt];
            }
        }
        $out['qq_footer_notes'] = $qqNotes;

        $out['service_bg'] = self::sanitizeUrl((string) ($raw['service_bg'] ?? ''));
        $out['service_title'] = mb_substr(trim((string) ($raw['service_title'] ?? '')), 0, 100, 'UTF-8');
        $out['service_subtitle'] = mb_substr(trim((string) ($raw['service_subtitle'] ?? '')), 0, 260, 'UTF-8');
        $out['service_sales_title'] = mb_substr(trim((string) ($raw['service_sales_title'] ?? $def['service_sales_title'])), 0, 120, 'UTF-8');
        $out['service_biz_title'] = mb_substr(trim((string) ($raw['service_biz_title'] ?? $def['service_biz_title'])), 0, 120, 'UTF-8');
        foreach (['service_sales_list', 'service_biz_list'] as $sk) {
            $list = [];
            if (isset($raw[$sk]) && is_array($raw[$sk])) {
                foreach ($raw[$sk] as $row) {
                    if (!is_array($row) || count($list) >= 20) {
                        continue;
                    }
                    $name = mb_substr(trim((string) ($row['name'] ?? '')), 0, 60, 'UTF-8');
                    $qq = preg_replace('/[^0-9]/', '', (string) ($row['qq'] ?? ''));
                    $wx = mb_substr(trim((string) ($row['wx'] ?? '')), 0, 60, 'UTF-8');
                    $biz = mb_substr(trim((string) ($row['business'] ?? '')), 0, 100, 'UTF-8');
                    if ($name === '' && $qq === '' && $wx === '') {
                        continue;
                    }
                    $list[] = ['name' => $name, 'qq' => substr((string) $qq, 0, 20), 'wx' => $wx, 'business' => $biz];
                }
            }
            $out[$sk] = $list;
        }

        // VIP ①
        $out['vip1_bg'] = self::sanitizeUrl((string) ($raw['vip1_bg'] ?? ''));
        $hl = [];
        if (isset($raw['vip1_highlights']) && is_array($raw['vip1_highlights'])) {
            foreach ($raw['vip1_highlights'] as $h) {
                if (!is_array($h) || count($hl) >= 8) {
                    continue;
                }
                $t = mb_substr(trim((string) ($h['title'] ?? '')), 0, 60, 'UTF-8');
                if ($t !== '') {
                    $hl[] = [
                        'icon'  => preg_replace('/[^a-zA-Z0-9_\-\s]/', '', substr((string) ($h['icon'] ?? 'star'), 0, 32)),
                        'title' => $t,
                    ];
                }
            }
        }
        $out['vip1_highlights'] = $hl;

        $v1Plans = [];
        if (isset($raw['vip1_plans']) && is_array($raw['vip1_plans'])) {
            foreach ($raw['vip1_plans'] as $pl) {
                if (!is_array($pl) || count($v1Plans) >= 2) {
                    continue;
                }
                $t = mb_substr(trim((string) ($pl['title'] ?? '')), 0, 60, 'UTF-8');
                if ($t === '') {
                    continue;
                }
                $v1Plans[] = [
                    'title'           => $t,
                    'price'           => self::sanitizeBasicHtml((string) ($pl['price'] ?? ''), 300),
                    'desc'            => mb_substr(trim((string) ($pl['desc'] ?? '')), 0, 120, 'UTF-8'),
                    'button_title'    => mb_substr(trim((string) ($pl['button_title'] ?? '立即开通')), 0, 40, 'UTF-8'),
                    'button_link'     => self::sanitizeUrl((string) ($pl['button_link'] ?? '/vip-prices')),
                    'privilege_title' => mb_substr(trim((string) ($pl['privilege_title'] ?? '会员权益：')), 0, 60, 'UTF-8'),
                    'privilege_desc'  => self::sanitizeBasicHtml((string) ($pl['privilege_desc'] ?? ''), 3000),
                ];
            }
        }
        $out['vip1_plans'] = $v1Plans;
        $out['vip1_perks_title'] = mb_substr(trim((string) ($raw['vip1_perks_title'] ?? $def['vip1_perks_title'])), 0, 80, 'UTF-8');
        $out['vip1_perks_desc'] = mb_substr(trim((string) ($raw['vip1_perks_desc'] ?? '')), 0, 200, 'UTF-8');
        $v1Perks = [];
        if (isset($raw['vip1_perks']) && is_array($raw['vip1_perks'])) {
            foreach ($raw['vip1_perks'] as $pk) {
                if (!is_array($pk) || count($v1Perks) >= 12) {
                    continue;
                }
                $t = mb_substr(trim((string) ($pk['title'] ?? '')), 0, 60, 'UTF-8');
                if ($t !== '') {
                    $v1Perks[] = [
                        'title' => $t,
                        'desc'  => mb_substr(trim((string) ($pk['desc'] ?? '')), 0, 200, 'UTF-8'),
                        'img'   => self::sanitizeUrl((string) ($pk['img'] ?? '')),
                    ];
                }
            }
        }
        $out['vip1_perks'] = $v1Perks;
        $out['vip1_faq_title'] = mb_substr(trim((string) ($raw['vip1_faq_title'] ?? $def['vip1_faq_title'])), 0, 80, 'UTF-8');
        $out['vip1_faq_desc'] = mb_substr(trim((string) ($raw['vip1_faq_desc'] ?? '')), 0, 120, 'UTF-8');
        $out['vip1_faqs'] = self::sanitizeSimpleTitleDesc($raw['vip1_faqs'] ?? [], 20);

        // VIP ②
        $out['vip2_bg'] = self::sanitizeUrl((string) ($raw['vip2_bg'] ?? ''));
        $out['vip2_hero_img'] = self::sanitizeUrl((string) ($raw['vip2_hero_img'] ?? ''));
        $hero = isset($raw['vip2_hero']) && is_array($raw['vip2_hero']) ? $raw['vip2_hero'] : [];
        $out['vip2_hero'] = [
            'brief'      => mb_substr(trim((string) ($hero['brief'] ?? '')), 0, 160, 'UTF-8'),
            'title_one'  => mb_substr(trim((string) ($hero['title_one'] ?? '')), 0, 60, 'UTF-8'),
            'title_two'  => mb_substr(trim((string) ($hero['title_two'] ?? '')), 0, 60, 'UTF-8'),
            'desc'       => mb_substr(trim((string) ($hero['desc'] ?? '')), 0, 300, 'UTF-8'),
            'btn1_title' => mb_substr(trim((string) ($hero['btn1_title'] ?? '开通会员')), 0, 40, 'UTF-8'),
            'btn1_url'   => self::sanitizeUrl((string) ($hero['btn1_url'] ?? '/vip-prices')),
            'btn2_title' => mb_substr(trim((string) ($hero['btn2_title'] ?? '联系客服')), 0, 40, 'UTF-8'),
            'btn2_url'   => self::sanitizeUrl((string) ($hero['btn2_url'] ?? '')),
        ];
        $out['vip2_plans_title'] = mb_substr(trim((string) ($raw['vip2_plans_title'] ?? $def['vip2_plans_title'])), 0, 80, 'UTF-8');
        $out['vip2_plans_desc'] = mb_substr(trim((string) ($raw['vip2_plans_desc'] ?? '')), 0, 200, 'UTF-8');
        $v2Plans = [];
        if (isset($raw['vip2_plans']) && is_array($raw['vip2_plans'])) {
            foreach ($raw['vip2_plans'] as $pl) {
                if (!is_array($pl) || count($v2Plans) >= 4) {
                    continue;
                }
                $t = mb_substr(trim((string) ($pl['title'] ?? '')), 0, 60, 'UTF-8');
                if ($t === '') {
                    continue;
                }
                $v2Plans[] = [
                    'title'          => $t,
                    'price'          => mb_substr(trim((string) ($pl['price'] ?? '')), 0, 30, 'UTF-8'),
                    'button_title'   => mb_substr(trim((string) ($pl['button_title'] ?? '立即开通')), 0, 40, 'UTF-8'),
                    'button_link'    => self::sanitizeUrl((string) ($pl['button_link'] ?? '/vip-prices')),
                    'one_bg_color'   => self::sanitizeHexColor((string) ($pl['one_bg_color'] ?? '')) ?: '#4cc76d',
                    'two_bg_color'   => self::sanitizeHexColor((string) ($pl['two_bg_color'] ?? '')) ?: '#17a23e',
                    'privilege_desc' => self::sanitizeBasicHtml((string) ($pl['privilege_desc'] ?? ''), 3000),
                ];
            }
        }
        $out['vip2_plans'] = $v2Plans;
        $out['vip2_perks_title'] = mb_substr(trim((string) ($raw['vip2_perks_title'] ?? $def['vip2_perks_title'])), 0, 80, 'UTF-8');
        $out['vip2_perks_desc'] = mb_substr(trim((string) ($raw['vip2_perks_desc'] ?? '')), 0, 200, 'UTF-8');
        $v2Perks = [];
        if (isset($raw['vip2_perks']) && is_array($raw['vip2_perks'])) {
            foreach ($raw['vip2_perks'] as $pk) {
                if (!is_array($pk) || count($v2Perks) >= 12) {
                    continue;
                }
                $t = mb_substr(trim((string) ($pk['title'] ?? '')), 0, 60, 'UTF-8');
                if ($t !== '') {
                    $v2Perks[] = [
                        'number' => mb_substr(trim((string) ($pk['number'] ?? '')), 0, 10, 'UTF-8'),
                        'title'  => $t,
                        'desc'   => mb_substr(trim((string) ($pk['desc'] ?? '')), 0, 260, 'UTF-8'),
                        'img'    => self::sanitizeUrl((string) ($pk['img'] ?? '')),
                    ];
                }
            }
        }
        $out['vip2_perks'] = $v2Perks;
        $out['vip2_faq_title'] = mb_substr(trim((string) ($raw['vip2_faq_title'] ?? $def['vip2_faq_title'])), 0, 80, 'UTF-8');
        $out['vip2_faq_desc'] = mb_substr(trim((string) ($raw['vip2_faq_desc'] ?? '')), 0, 120, 'UTF-8');
        $out['vip2_faqs'] = self::sanitizeSimpleTitleDesc($raw['vip2_faqs'] ?? [], 20);
        $out['vip2_side_title'] = mb_substr(trim((string) ($raw['vip2_side_title'] ?? $def['vip2_side_title'])), 0, 60, 'UTF-8');
        $out['vip2_side_btn'] = mb_substr(trim((string) ($raw['vip2_side_btn'] ?? $def['vip2_side_btn'])), 0, 40, 'UTF-8');
        $out['vip2_side_url'] = self::sanitizeUrl((string) ($raw['vip2_side_url'] ?? $def['vip2_side_url']));
        $sideItems = [];
        if (isset($raw['vip2_side_items']) && is_array($raw['vip2_side_items'])) {
            foreach ($raw['vip2_side_items'] as $si) {
                if (!is_array($si) || count($sideItems) >= 12) {
                    continue;
                }
                $t = mb_substr(trim((string) ($si['title'] ?? '')), 0, 160, 'UTF-8');
                if ($t !== '') {
                    $sideItems[] = ['title' => $t];
                }
            }
        }
        $out['vip2_side_items'] = $sideItems;

        return $out;
    }

    private static function sanitizeSimpleTitleDesc($rows, int $limit = 20): array
    {
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            if (!is_array($r) || count($out) >= $limit) {
                continue;
            }
            $t = mb_substr(trim((string) ($r['title'] ?? '')), 0, 120, 'UTF-8');
            $d = mb_substr(trim((string) ($r['desc'] ?? '')), 0, 600, 'UTF-8');
            if ($t !== '' || $d !== '') {
                $out[] = ['title' => $t, 'desc' => $d];
            }
        }
        return $out;
    }

    public static function toBool($val, bool $default = false): bool
    {
        if (is_bool($val)) {
            return $val;
        }
        if (is_int($val) || is_float($val)) {
            return ((int) $val) !== 0;
        }
        if (is_string($val)) {
            $v = strtolower(trim($val));
            if (in_array($v, ['1', 'true', 'yes', 'on'], true)) {
                return true;
            }
            if (in_array($v, ['0', 'false', 'no', 'off', ''], true)) {
                return false;
            }
        }
        return $default;
    }
}

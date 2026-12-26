<?php

namespace TypechoPlugin\WiAdmin\Actions;

use TypechoPlugin\WiAdmin\Action;
use TypechoPlugin\WiAdmin\Db;
use TypechoPlugin\WiAdmin\Services\ThemeOptionsService;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

require_once dirname(__DIR__) . '/services/ThemeOptionsService.php';

/**
 * 主题设置中心管理动作处理器
 *
 * 负责：theme-settings-save, theme-settings-backup (op=export|download|import|reset)
 * 严格兼容 PHP 7.4。
 */
class ThemeSettingsActions
{
    private const SECTIONS = [
        'basic', 'security', 'seo',
        'layout_color', 'layout_list', 'layout_category', 'layout_post', 'layout_footer',
        'filter', 'search', 'auth', 'ads', 'mail', 'optimize',
        'van_enhance', 'van_protect', 'van_beautify', 'van_pages',
        'all',
    ];

    public static function handle(Action $action, string $do): void
    {
        if ($do === 'theme-settings-save') {
            self::save($action);
            return;
        }
        if ($do === 'theme-settings-backup') {
            self::backup($action);
            return;
        }
        self::respondError($action, '未知主题设置操作。', 404);
    }

    private static function save(Action $action): void
    {
        $request = $action->getRequest();
        if (!$request->isPost()) {
            self::respondError($action, '仅支持 POST 请求。', 405);
        }

        $section = strtolower(trim((string) $request->get('section', 'all')));
        if (!in_array($section, self::SECTIONS, true)) {
            $section = 'all';
        }

        // 支持 JSON payload 与标准表单两种提交方式
        $payload = self::readJsonPayload($action);
        $optPatch = [];
        $displayPatch = null;
        $mailFlatPatch = null;

        if (is_array($payload)) {
            if (isset($payload['theme_options']) && is_array($payload['theme_options'])) {
                $optPatch = $payload['theme_options'];
            } else {
                $optPatch = $payload;
            }
            if (isset($payload['display_settings']) && is_array($payload['display_settings'])) {
                $displayPatch = $payload['display_settings'];
            }
            if (isset($payload['mail_settings']) && is_array($payload['mail_settings'])) {
                $mailFlatPatch = self::extractMailFlatFromArray($payload['mail_settings']);
            }
        } else {
            self::collectFromForm($request, $section, $optPatch, $displayPatch, $mailFlatPatch);
        }

        // 重置站点安全秘钥按钮
        if ((string) $request->get('regenerate_security_key', '') === '1') {
            $optPatch['site_security_key'] = bin2hex(random_bytes(16));
        }

        $saved = ThemeOptionsService::save($optPatch, $displayPatch, $mailFlatPatch);
        Db::log('theme_settings.save', 'section:' . $section, '更新主题设置（' . $section . '）');

        if ($action->isAjaxRequest()) {
            $action->json([
                'ok'               => true,
                'section'          => $section,
                'theme_options'    => $saved,
                'display_settings' => Db::displaySettings(true),
                'message'          => '设置已保存并刷新全站缓存。',
            ]);
        }

        $action->backTo('theme-settings', '设置已保存并刷新全站缓存。', 'success', 'tab=' . $section);
    }

    private static function backup(Action $action): void
    {
        $request = $action->getRequest();
        $op = strtolower(trim((string) $request->get('op', 'export')));

        if ($op === 'export') {
            $data = ThemeOptionsService::exportBackup();
            $action->json(['ok' => true, 'data' => $data]);
        }

        if ($op === 'download') {
            $data = ThemeOptionsService::exportBackup();
            $filename = 'wi-theme-settings-' . date('Ymd-His') . '.json';
            $action->getResponse()->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
            Db::log('theme_settings.export', 'backup', '下载主题设置 JSON 备份');
            $action->getResponse()->throwContent(
                json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
                'application/json; charset=utf-8'
            );
        }

        if (!$request->isPost()) {
            self::respondError($action, '导入或重置操作仅支持 POST 请求。', 405);
        }

        if ($op === 'import') {
            $json = '';
            $file = $_FILES['backup_file'] ?? null;
            if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_uploaded_file($file['tmp_name'])) {
                if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
                    self::respondError($action, '备份文件不能超过 2MB。', 400);
                }
                $json = (string) file_get_contents($file['tmp_name']);
            }
            if (trim($json) === '') {
                $json = (string) $request->get('backup_json', '');
            }
            if (trim($json) === '') {
                $rawBody = @file_get_contents('php://input');
                if (is_string($rawBody) && trim($rawBody) !== '') {
                    $bodyDecoded = json_decode($rawBody, true);
                    if (is_array($bodyDecoded) && isset($bodyDecoded['backup_json'])) {
                        $json = is_string($bodyDecoded['backup_json'])
                            ? $bodyDecoded['backup_json']
                            : (string) json_encode($bodyDecoded['backup_json']);
                    }
                }
            }
            if (trim($json) === '' || strlen($json) > 2 * 1024 * 1024) {
                self::respondError($action, '请提供有效的备份 JSON 内容（不超过 2MB）。', 400);
            }
            $decoded = json_decode($json, true);
            if (!is_array($decoded)) {
                self::respondError($action, 'JSON 解析失败，请检查备份文本是否完整。', 400);
            }

            $counts = ThemeOptionsService::importBackup($decoded);
            $msg = '配置导入成功：主题设置 ' . $counts['theme_options'] . ' 项、显示设置 ' . $counts['display_settings']
                . ' 项、首页模块 ' . $counts['home_layout'] . ' 个、侧边栏 ' . $counts['sidebar_widgets'] . ' 个。';
            Db::log('theme_settings.import', 'backup', $msg);

            if ($action->isAjaxRequest()) {
                $action->json(['ok' => true, 'counts' => $counts, 'message' => $msg]);
            }
            $action->backTo('theme-settings', $msg, 'success', 'tab=backup');
        }

        if ($op === 'reset') {
            ThemeOptionsService::resetToDefaults();
            Db::log('theme_settings.reset', 'backup', '恢复主题设置与布局为出厂默认');
            $msg = '已恢复主题设置、显示配置、首页与侧边栏为出厂默认，并刷新全站缓存。';
            if ($action->isAjaxRequest()) {
                $action->json(['ok' => true, 'message' => $msg]);
            }
            $action->backTo('theme-settings', $msg, 'success', 'tab=backup');
        }

        self::respondError($action, '未知备份操作：' . $op, 400);
    }

    private static function collectFromForm($request, string $section, array &$optPatch, ?array &$displayPatch, ?array &$mailFlatPatch): void
    {
        $cb = static function (string $key) use ($request): bool {
            return (string) $request->get($key, '') === '1';
        };
        $str = static function (string $key, string $default = '') use ($request): string {
            return (string) $request->get($key, $default);
        };
        $int = static function (string $key, int $default = 0) use ($request): int {
            return (int) $request->get($key, $default);
        };

        $match = static function (string $target) use ($section): bool {
            return $section === 'all' || $section === $target;
        };

        if ($match('basic')) {
            $optPatch['site_logo_light'] = $str('site_logo_light');
            $optPatch['site_logo_dark'] = $str('site_logo_dark');
            $optPatch['site_favicon'] = $str('site_favicon');
            $optPatch['enable_translate'] = $cb('enable_translate');
            $optPatch['default_locale'] = $str('default_locale', 'zh_CN');
            $optPatch['enable_site_notify'] = $cb('enable_site_notify');
            $optPatch['site_notify_auto'] = $cb('site_notify_auto');
            $optPatch['site_notify_title'] = $str('site_notify_title');
            $optPatch['site_notify_desc'] = $str('site_notify_desc');
            $optPatch['enable_site_comments'] = $cb('enable_site_comments');
            $optPatch['enable_tags_page'] = $cb('enable_tags_page');
            $optPatch['enable_links_page'] = $cb('enable_links_page');
            $optPatch['main_target_blank'] = $cb('main_target_blank');
            $optPatch['site_web_css'] = $str('site_web_css');
            $optPatch['site_web_js'] = $str('site_web_js');
        }

        if ($match('security')) {
            $optPatch['login_protect'] = $cb('login_protect');
            $optPatch['login_max_attempts'] = $int('login_max_attempts', 5);
            $optPatch['login_lock_minutes'] = $int('login_lock_minutes', 15);
            $optPatch['admin_login_secret'] = $str('admin_login_secret');
            $optPatch['hide_real_download_name'] = $cb('hide_real_download_name');
            $optPatch['log_retention_days'] = $int('log_retention_days', 30);
        }

        if ($match('seo')) {
            $optPatch['enable_theme_seo'] = $cb('enable_theme_seo');
            $optPatch['seo_title_separator'] = $str('seo_title_separator', '-');
            $optPatch['seo_home_keywords'] = $str('seo_home_keywords');
            $optPatch['seo_home_description'] = $str('seo_home_description');
            $optPatch['seo_noindex_search'] = $cb('seo_noindex_search');
        }

        if ($match('layout_color')) {
            $optPatch['enable_dark_toggle'] = $cb('enable_dark_toggle');
            $optPatch['default_color_mode'] = $str('default_color_mode', 'auto');
            $optPatch['primary_color'] = $str('primary_color');
            $optPatch['site_width_ratio'] = $int('site_width_ratio', 75);
            $optPatch['container_max_px'] = $int('container_max_px', 0);
            $optPatch['site_bg_color'] = $str('site_bg_color');
            $optPatch['site_bg_image'] = $str('site_bg_image');
            $optPatch['site_bg_position'] = $str('site_bg_position', 'center center');
            $optPatch['site_bg_repeat'] = $str('site_bg_repeat', 'no-repeat');
            $optPatch['site_bg_attachment'] = $str('site_bg_attachment', 'scroll');
            $optPatch['site_bg_size'] = $str('site_bg_size', 'cover');
            $optPatch['header_bg_color'] = $str('header_bg_color');
            $optPatch['header_sub_bg_color'] = $str('header_sub_bg_color');
            $optPatch['header_text_color'] = $str('header_text_color');
            $optPatch['header_hover_color'] = $str('header_hover_color');
            $optPatch['home_header_transparent'] = $cb('home_header_transparent');
        }

        if ($match('layout_list')) {
            $displayPatch = is_array($displayPatch) ? $displayPatch : [];
            $thumbs = [];
            $thumbsJson = trim($str('random_thumbs_json'));
            if ($thumbsJson !== '') {
                $dec = json_decode($thumbsJson, true);
                if (is_array($dec)) {
                    $thumbs = $dec;
                }
            }
            $displayPatch['default_thumb'] = $str('default_thumb');
            $displayPatch['random_thumbs'] = $thumbs;
            $displayPatch['thumb_fit'] = $str('thumb_fit', 'cover');
            $displayPatch['thumb_position'] = $str('thumb_position', 'center center');
            $displayPatch['auto_first_image'] = $cb('auto_first_image');
            $displayPatch['disable_upload_crop'] = $cb('disable_upload_crop');
            $displayPatch['thumb_ratio'] = $str('thumb_ratio', '3/2');
            $displayPatch['list_style'] = $str('list_style', 'grid');
            $displayPatch['list_columns'] = $int('list_columns', 4);
            $displayPatch['list_show_cat'] = $cb('list_show_cat');
            $displayPatch['list_show_excerpt'] = $cb('list_show_excerpt');
            $displayPatch['list_show_badge'] = $cb('list_show_badge');
            $displayPatch['list_show_meta_bar'] = $cb('list_show_meta_bar');
            $displayPatch['meta_show_date'] = $cb('meta_show_date');
            $displayPatch['meta_show_likes'] = $cb('meta_show_likes');
            $displayPatch['meta_show_favs'] = $cb('meta_show_favs');
            $displayPatch['meta_show_views'] = $cb('meta_show_views');
            $displayPatch['meta_show_comments'] = $cb('meta_show_comments');
            $displayPatch['meta_show_reading'] = $cb('meta_show_reading');
            $displayPatch['pagination_mode'] = $str('pagination_mode', 'pagination');
        }

        if ($match('layout_category')) {
            $dec = json_decode($str('term_item_styles_json', '[]'), true);
            $optPatch['term_item_styles'] = is_array($dec) ? $dec : [];
        }

        if ($match('layout_post')) {
            $displayPatch = is_array($displayPatch) ? $displayPatch : [];
            $faqDec = json_decode($str('post_faq_items_json', '[]'), true);
            $displayPatch['post_style'] = $str('post_style', 'standard');
            $displayPatch['post_tab_layout'] = $cb('post_tab_layout');
            $displayPatch['video_logo'] = $str('video_logo');
            $displayPatch['post_faq_items'] = is_array($faqDec) ? $faqDec : [];
            $displayPatch['show_breadcrumb'] = $cb('show_breadcrumb');
            $displayPatch['top_show_date'] = $cb('top_show_date');
            $displayPatch['top_show_cat'] = $cb('top_show_cat');
            $displayPatch['top_show_views'] = $cb('top_show_views');
            $displayPatch['top_show_likes'] = $cb('top_show_likes');
            $displayPatch['top_show_favs'] = $cb('top_show_favs');
            $displayPatch['top_show_reading'] = $cb('top_show_reading');
            $displayPatch['top_show_comments'] = $cb('top_show_comments');
            $displayPatch['show_top_media'] = $cb('show_top_media');
            $displayPatch['show_sidebar_toc'] = $cb('show_sidebar_toc');
            $displayPatch['copyright_text'] = $str('copyright_text');
            $displayPatch['show_bottom_tags'] = $cb('show_bottom_tags');
            $displayPatch['show_bottom_author'] = $cb('show_bottom_author');
            $displayPatch['btn_share'] = $cb('btn_share');
            $displayPatch['btn_poster'] = $cb('btn_poster');
            $displayPatch['btn_copy'] = $cb('btn_copy');
            $displayPatch['btn_like'] = $cb('btn_like');
            $displayPatch['btn_fav'] = $cb('btn_fav');
            $displayPatch['show_prev_next'] = $cb('show_prev_next');
            $displayPatch['related_count'] = $int('related_count', 4);
        }

        if ($match('layout_footer')) {
            $linksDec = json_decode($str('footer_links_json', '[]'), true);
            $optPatch['enable_footer_widget'] = $cb('enable_footer_widget');
            $optPatch['footer_desc'] = $str('footer_desc');
            $optPatch['footer_contact_html'] = $str('footer_contact_html');
            $optPatch['footer_copyright_html'] = $str('footer_copyright_html');
            $optPatch['footer_icp_text'] = $str('footer_icp_text');
            $optPatch['footer_police_text'] = $str('footer_police_text');
            $optPatch['footer_police_url'] = $str('footer_police_url');
            $optPatch['enable_footer_links'] = $cb('enable_footer_links');
            $optPatch['footer_links'] = is_array($linksDec) ? $linksDec : [];
            $optPatch['enable_mobile_bar'] = $cb('enable_mobile_bar');
            $optPatch['enable_rollbar'] = $cb('enable_rollbar');
        }

        if ($match('filter')) {
            $rulesDec = json_decode($str('archive_filter_rules_json', '[]'), true);
            $defsDec = json_decode($str('custom_filter_defs_json', '[]'), true);
            $optPatch['enable_archive_filter'] = $cb('enable_archive_filter');
            $optPatch['archive_filter_rules'] = is_array($rulesDec) ? $rulesDec : [];
            $optPatch['custom_filter_defs'] = is_array($defsDec) ? $defsDec : [];
        }

        if ($match('search')) {
            $optPatch['enable_site_search'] = $cb('enable_site_search');
            $optPatch['search_title_only'] = $cb('search_title_only');
            $optPatch['enable_cat_search'] = $cb('enable_cat_search');
            $optPatch['search_cat_depth'] = $int('search_cat_depth', 1);
            $optPatch['search_cat_orderby'] = $str('search_cat_orderby', 'order');
        }

        if ($match('auth')) {
            $optPatch['enable_popup_login'] = $cb('enable_popup_login');
            $optPatch['enable_user_login'] = $cb('enable_user_login');
            $optPatch['enable_user_register'] = $cb('enable_user_register');
            $optPatch['enable_img_captcha'] = $cb('enable_img_captcha');
            $optPatch['enable_mail_captcha'] = $cb('enable_mail_captcha');
            $optPatch['user_agreement_url'] = $str('user_agreement_url');
            $optPatch['privacy_policy_url'] = $str('privacy_policy_url');
            $optPatch['login_bg_type'] = $str('login_bg_type', 'img');
            $optPatch['login_bg_img'] = $str('login_bg_img');
            $optPatch['login_bg_color'] = $str('login_bg_color', '#0f172a');
            $optPatch['login_accent_color'] = $str('login_accent_color', '#3b82f6');
        }

        if ($match('ads')) {
            $optPatch['ads_hide_logged_admin'] = $cb('ads_hide_logged_admin');
            $optPatch['ad_archive_top'] = $cb('ad_archive_top');
            $optPatch['ad_archive_top_pc'] = $str('ad_archive_top_pc');
            $optPatch['ad_archive_top_mobile'] = $str('ad_archive_top_mobile');
            $optPatch['ad_archive_bottom'] = $cb('ad_archive_bottom');
            $optPatch['ad_archive_bottom_pc'] = $str('ad_archive_bottom_pc');
            $optPatch['ad_archive_bottom_mobile'] = $str('ad_archive_bottom_mobile');
            $optPatch['ad_single_top'] = $cb('ad_single_top');
            $optPatch['ad_single_top_pc'] = $str('ad_single_top_pc');
            $optPatch['ad_single_top_mobile'] = $str('ad_single_top_mobile');
            $optPatch['ad_single_bottom'] = $cb('ad_single_bottom');
            $optPatch['ad_single_bottom_pc'] = $str('ad_single_bottom_pc');
            $optPatch['ad_single_bottom_mobile'] = $str('ad_single_bottom_mobile');
        }

        if ($match('mail')) {
            $optPatch['mail_admin_events'] = $request->getArray('mail_admin_events');
            $optPatch['mail_use_template'] = $cb('mail_use_template');
            $optPatch['mail_footer_note'] = $str('mail_footer_note');

            $secure = strtolower(trim($str('smtp_secure', 'ssl')));
            if (!in_array($secure, ['ssl', 'tls', 'none'], true)) {
                $secure = 'ssl';
            }
            $mailFlatPatch = [
                'notify_enabled'     => $cb('notify_enabled') ? '1' : '0',
                'notify_reply_user'  => $cb('notify_reply_user') ? '1' : '0',
                'smtp_host'          => trim($str('smtp_host')),
                'smtp_port'          => (string) max(1, min(65535, $int('smtp_port', 465))),
                'smtp_secure'        => $secure,
                'smtp_user'          => trim($str('smtp_user')),
                'smtp_from_email'    => trim($str('smtp_from_email')),
                'smtp_from_name'     => trim($str('smtp_from_name')),
                'notify_admin_email' => trim($str('notify_admin_email')),
            ];
            $newPass = $str('smtp_pass');
            if ($cb('smtp_pass_clear')) {
                $mailFlatPatch['smtp_pass'] = '';
            } elseif ($newPass !== '') {
                $mailFlatPatch['smtp_pass'] = $newPass;
            }
        }

        if ($match('optimize')) {
            $optPatch['opt_menu_cache'] = $cb('opt_menu_cache');
            $optPatch['opt_upload_md5_rename'] = $cb('opt_upload_md5_rename');
            $optPatch['opt_clean_head'] = $cb('opt_clean_head');
            $optPatch['opt_disable_xmlrpc'] = $cb('opt_disable_xmlrpc');
            $optPatch['opt_speculation_rules'] = $cb('opt_speculation_rules');
            $optPatch['opt_lazy_content_img'] = $cb('opt_lazy_content_img');
            $optPatch['opt_hide_frontend_admin_links'] = $cb('opt_hide_frontend_admin_links');
            $optPatch['opt_strip_typecho_brand'] = $cb('opt_strip_typecho_brand');
        }

        if ($match('van_enhance')) {
            $optPatch['van_enhance'] = [
                'logo_shine'          => $cb('ve_logo_shine'),
                'header_vip_btn'      => $cb('ve_header_vip_btn'),
                'header_vip_url'      => $str('ve_header_vip_url', '/vip-prices'),
                'illust_popup'        => $cb('ve_illust_popup'),
                'illust_popup_img'    => $str('ve_illust_popup_img'),
                'illust_popup_title'  => $str('ve_illust_popup_title'),
                'illust_popup_html'   => $str('ve_illust_popup_html'),
                'copy_notice'         => $cb('ve_copy_notice'),
                'copy_notice_text'    => $str('ve_copy_notice_text'),
                'copy_notice_min_len' => $int('ve_copy_notice_min_len', 20),
                'tag_title_suffix_on' => $cb('ve_tag_title_suffix_on'),
                'tag_title_suffix'    => $str('ve_tag_title_suffix'),
                'leave_title_on'      => $cb('ve_leave_title_on'),
                'leave_title_text'    => $str('ve_leave_title_text'),
                'random_views_on'     => $cb('ve_random_views_on'),
                'random_views_max'    => $int('ve_random_views_max', 20),
                'delete_post_media'   => $cb('ve_delete_post_media'),
                'auto_tag_on_publish' => $cb('ve_auto_tag_on_publish'),
                'barrage_on'          => $cb('ve_barrage_on'),
                'barrage_max_rows'    => $int('ve_barrage_max_rows', 3),
                'barrage_bg_color'    => $str('ve_barrage_bg_color', 'rgba(15,23,42,0.72)'),
                'go_link_on'          => $cb('ve_go_link_on'),
                'go_link_whitelist'   => $str('ve_go_link_whitelist'),
                'footer_promo_on'     => $cb('ve_footer_promo_on'),
                'footer_promo_single' => $cb('ve_footer_promo_single'),
                'footer_promo_tag'    => $str('ve_footer_promo_tag', 'NEW'),
                'footer_promo_title'  => $str('ve_footer_promo_title'),
                'footer_promo_btn'    => $str('ve_footer_promo_btn', '查看详情'),
                'footer_promo_url'    => $str('ve_footer_promo_url'),
            ];
        }

        if ($match('van_protect')) {
            $optPatch['van_protect'] = [
                'disable_right_click' => $cb('vp_disable_right_click'),
                'disable_select_text' => $cb('vp_disable_select_text'),
                'disable_drag_image'  => $cb('vp_disable_drag_image'),
                'disable_devtools'    => $cb('vp_disable_devtools'),
                'disable_print'       => $cb('vp_disable_print'),
                'disable_view_source' => $cb('vp_disable_view_source'),
                'disable_save_page'   => $cb('vp_disable_save_page'),
                'disable_select_all'  => $cb('vp_disable_select_all'),
                'disable_copy'        => $cb('vp_disable_copy'),
                'disable_cut'         => $cb('vp_disable_cut'),
                'exempt_admin'        => $cb('vp_exempt_admin'),
                'exempt_logged_in'    => $cb('vp_exempt_logged_in'),
            ];
        }

        if ($match('van_beautify')) {
            $optPatch['van_beautify'] = [
                'custom_cursor'      => $cb('vb_custom_cursor'),
                'cursor_default_url' => $str('vb_cursor_default_url'),
                'cursor_hover_url'   => $str('vb_cursor_hover_url'),
                'mouse_follow'       => $cb('vb_mouse_follow'),
                'click_boom'         => $cb('vb_click_boom'),
                'click_love'         => $cb('vb_click_love'),
                'cherry_fall'        => $cb('vb_cherry_fall'),
                'custom_scrollbar'   => $cb('vb_custom_scrollbar'),
                'text_input_boom'    => $cb('vb_text_input_boom'),
            ];
        }

        if ($match('van_pages')) {
            $jArr = static function (string $key) use ($str): array {
                $dec = json_decode($str($key, '[]'), true);
                return is_array($dec) ? $dec : [];
            };
            $optPatch['van_pages'] = [
                'notice_head_on'       => $cb('vpg_notice_head_on'),
                'notice_head_bg'       => $str('vpg_notice_head_bg'),
                'notice_head_subtitle' => $str('vpg_notice_head_subtitle'),
                'notice_items'         => $jArr('vpg_notice_items_json'),
                'qq_head_on'           => $cb('vpg_qq_head_on'),
                'qq_head_bg'           => $str('vpg_qq_head_bg'),
                'qq_head_subtitle'     => $str('vpg_qq_head_subtitle'),
                'qq_groups'            => $jArr('vpg_qq_groups_json'),
                'qq_footer_notes'      => $jArr('vpg_qq_footer_notes_json'),
                'service_bg'           => $str('vpg_service_bg'),
                'service_title'        => $str('vpg_service_title'),
                'service_subtitle'     => $str('vpg_service_subtitle'),
                'service_sales_title'  => $str('vpg_service_sales_title', '销售与售后咨询'),
                'service_sales_list'   => $jArr('vpg_service_sales_list_json'),
                'service_biz_title'    => $str('vpg_service_biz_title', '商务与合作咨询'),
                'service_biz_list'     => $jArr('vpg_service_biz_list_json'),
                'vip1_bg'              => $str('vpg_vip1_bg'),
                'vip1_highlights'      => $jArr('vpg_vip1_highlights_json'),
                'vip1_plans'           => $jArr('vpg_vip1_plans_json'),
                'vip1_perks_title'     => $str('vpg_vip1_perks_title', '会员尊享特权'),
                'vip1_perks_desc'      => $str('vpg_vip1_perks_desc'),
                'vip1_perks'           => $jArr('vpg_vip1_perks_json'),
                'vip1_faq_title'       => $str('vpg_vip1_faq_title', '常见问题'),
                'vip1_faq_desc'        => $str('vpg_vip1_faq_desc'),
                'vip1_faqs'            => $jArr('vpg_vip1_faqs_json'),
                'vip2_bg'              => $str('vpg_vip2_bg'),
                'vip2_hero_img'        => $str('vpg_vip2_hero_img'),
                'vip2_hero'            => [
                    'brief'      => $str('vpg_vip2_hero_brief'),
                    'title_one'  => $str('vpg_vip2_hero_title_one'),
                    'title_two'  => $str('vpg_vip2_hero_title_two'),
                    'desc'       => $str('vpg_vip2_hero_desc'),
                    'btn1_title' => $str('vpg_vip2_hero_btn1_title', '开通会员'),
                    'btn1_url'   => $str('vpg_vip2_hero_btn1_url', '/vip-prices'),
                    'btn2_title' => $str('vpg_vip2_hero_btn2_title', '联系客服'),
                    'btn2_url'   => $str('vpg_vip2_hero_btn2_url'),
                ],
                'vip2_plans_title'     => $str('vpg_vip2_plans_title', '会员价格'),
                'vip2_plans_desc'      => $str('vpg_vip2_plans_desc'),
                'vip2_plans'           => $jArr('vpg_vip2_plans_json'),
                'vip2_perks_title'     => $str('vpg_vip2_perks_title', '会员尊享特权'),
                'vip2_perks_desc'      => $str('vpg_vip2_perks_desc'),
                'vip2_perks'           => $jArr('vpg_vip2_perks_json'),
                'vip2_faq_title'       => $str('vpg_vip2_faq_title', '常见问题'),
                'vip2_faq_desc'        => $str('vpg_vip2_faq_desc'),
                'vip2_faqs'            => $jArr('vpg_vip2_faqs_json'),
                'vip2_side_title'      => $str('vpg_vip2_side_title', '特权说明'),
                'vip2_side_btn'        => $str('vpg_vip2_side_btn', '开通会员'),
                'vip2_side_url'        => $str('vpg_vip2_side_url', '/vip-prices'),
                'vip2_side_items'      => $jArr('vpg_vip2_side_items_json'),
            ];
        }
    }

    private static function extractMailFlatFromArray(array $arr): array
    {
        $out = [];
        foreach (['notify_enabled', 'notify_reply_user'] as $bk) {
            if (array_key_exists($bk, $arr)) {
                $out[$bk] = ThemeOptionsService::toBool($arr[$bk], false) ? '1' : '0';
            }
        }
        foreach (['smtp_host', 'smtp_user', 'smtp_from_email', 'smtp_from_name', 'notify_admin_email'] as $sk) {
            if (array_key_exists($sk, $arr)) {
                $out[$sk] = trim((string) $arr[$sk]);
            }
        }
        if (array_key_exists('smtp_port', $arr)) {
            $out['smtp_port'] = (string) max(1, min(65535, (int) $arr['smtp_port']));
        }
        if (array_key_exists('smtp_secure', $arr)) {
            $sec = strtolower(trim((string) $arr['smtp_secure']));
            $out['smtp_secure'] = in_array($sec, ['ssl', 'tls', 'none'], true) ? $sec : 'ssl';
        }
        if (!empty($arr['smtp_pass_clear'])) {
            $out['smtp_pass'] = '';
        } elseif (isset($arr['smtp_pass']) && (string) $arr['smtp_pass'] !== '') {
            $out['smtp_pass'] = (string) $arr['smtp_pass'];
        }
        return $out;
    }

    private static function readJsonPayload(Action $action): ?array
    {
        $request = $action->getRequest();
        $rawParam = trim((string) $request->get('payload_json', ''));
        if ($rawParam !== '') {
            $dec = json_decode($rawParam, true);
            return is_array($dec) ? $dec : null;
        }
        $ct = (string) $request->getHeader('Content-Type', '');
        if (stripos($ct, 'application/json') !== false) {
            $rawBody = @file_get_contents('php://input');
            if (is_string($rawBody) && trim($rawBody) !== '') {
                $dec = json_decode($rawBody, true);
                return is_array($dec) ? $dec : null;
            }
        }
        return null;
    }

    private static function respondError(Action $action, string $message, int $status = 400): void
    {
        if ($action->isAjaxRequest()) {
            $action->json(['ok' => false, 'message' => $message], $status);
        }
        $action->failTo('theme-settings', $message);
    }
}

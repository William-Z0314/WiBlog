<?php

namespace TypechoPlugin\WiAdmin;

use Typecho\Common;
use Typecho\Db as TypechoDb;
use Typecho\Router;
use Widget\Options;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * WiAdmin 数据层：建表、设置、日志、登录安全、业务数据访问
 */
class Db
{
    public const VERSION = '2.2.0';
    public const WIDTH_RATIOS = [50, 60, 75, 85, 95];
    public const MENU_LOCATIONS = ['main', 'footer', 'footer_about', 'mobile_bar', 'rollbar'];
    private const APCU_PREFIX = 'wiblog:';

    private static ?TypechoDb $db = null;
    private static ?array $settingsCache = null;
    private static ?array $themeOptionsCache = null;
    private static ?array $homeLayoutCache = null;
    private static ?array $sidebarWidgetsCache = null;
    private static ?array $displaySettingsCache = null;
    private static ?array $categoryMetaMapCache = null;
    private static ?array $enabledPopupsCache = null;
    private static array $menuTreeCache = [];
    private static array $frontBundleCache = [];
    private static array $memCache = [];
    private static ?string $resolvedCacheDir = null;
    private static ?bool $apcuAvailable = null;
    private static bool $tablesEnsured = false;

    /** 导出配置时跳过敏感凭据键 */
    private const SECRET_SETTING_KEYS = [
        'turnstile_secret_key',
        'smtp_pass',
        'webhook_secret',
        'baidu_push_token',
        'ai_api_key',
        'probe_api_token',
    ];

    public static function db(): TypechoDb
    {
        return self::$db ?? (self::$db = TypechoDb::get());
    }

    public static function table(string $name): string
    {
        return self::db()->getPrefix() . 'wi_' . $name;
    }

    public static function now(): int
    {
        return time();
    }

    /* ---------------------------------------------------------------------
     * 安装
     * ------------------------------------------------------------------- */

    public static function install(): void
    {
        $db = self::db();
        $p = $db->getPrefix();
        $tables = [
            "CREATE TABLE IF NOT EXISTS `{$p}wi_popups` (
                `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                `title` varchar(120) NOT NULL DEFAULT '',
                `content` text NULL,
                `image` varchar(255) NOT NULL DEFAULT '',
                `button_text` varchar(60) NOT NULL DEFAULT '',
                `button_url` varchar(255) NOT NULL DEFAULT '',
                `button_target` varchar(10) NOT NULL DEFAULT '_self',
                `pages` varchar(120) NOT NULL DEFAULT 'all',
                `custom_pages` varchar(255) NOT NULL DEFAULT '',
                `audience` varchar(20) NOT NULL DEFAULT 'all',
                `position` varchar(20) NOT NULL DEFAULT 'center',
                `frequency` varchar(20) NOT NULL DEFAULT 'session',
                `delay` int(10) unsigned NOT NULL DEFAULT 600,
                `start_at` int(10) unsigned NOT NULL DEFAULT 0,
                `end_at` int(10) unsigned NOT NULL DEFAULT 0,
                `priority` int(11) NOT NULL DEFAULT 10,
                `enabled` tinyint(1) NOT NULL DEFAULT 1,
                `created` int(10) unsigned NOT NULL DEFAULT 0,
                `updated` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `enabled_priority` (`enabled`, `priority`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `{$p}wi_menus` (
                `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                `location` varchar(20) NOT NULL DEFAULT 'main',
                `parent_id` int(10) unsigned NOT NULL DEFAULT 0,
                `sort` int(11) NOT NULL DEFAULT 0,
                `title` varchar(60) NOT NULL DEFAULT '',
                `type` varchar(20) NOT NULL DEFAULT 'custom',
                `target_id` int(10) unsigned NOT NULL DEFAULT 0,
                `url` varchar(255) NOT NULL DEFAULT '',
                `icon` varchar(40) NOT NULL DEFAULT '',
                `badge` varchar(24) NOT NULL DEFAULT '',
                `badge_color` varchar(20) NOT NULL DEFAULT '',
                `target` varchar(10) NOT NULL DEFAULT '_self',
                `visibility` varchar(20) NOT NULL DEFAULT 'all',
                `enabled` tinyint(1) NOT NULL DEFAULT 1,
                `created` int(10) unsigned NOT NULL DEFAULT 0,
                `updated` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `location_sort` (`location`, `parent_id`, `sort`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `{$p}wi_category_meta` (
                `mid` int(10) unsigned NOT NULL,
                `cover` varchar(255) NOT NULL DEFAULT '',
                `icon` varchar(40) NOT NULL DEFAULT '',
                `color` varchar(20) NOT NULL DEFAULT '',
                `seo_title` varchar(120) NOT NULL DEFAULT '',
                `seo_desc` varchar(255) NOT NULL DEFAULT '',
                `nav_hidden` tinyint(1) NOT NULL DEFAULT 0,
                `updated` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`mid`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `{$p}wi_logs` (
                `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                `uid` int(10) unsigned NOT NULL DEFAULT 0,
                `username` varchar(64) NOT NULL DEFAULT '',
                `action` varchar(64) NOT NULL DEFAULT '',
                `target` varchar(128) NOT NULL DEFAULT '',
                `detail` varchar(255) NOT NULL DEFAULT '',
                `ip` varchar(45) NOT NULL DEFAULT '',
                `ua` varchar(255) NOT NULL DEFAULT '',
                `created` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `created` (`created`),
                KEY `uid` (`uid`),
                KEY `action` (`action`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `{$p}wi_login_attempts` (
                `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                `username` varchar(64) NOT NULL DEFAULT '',
                `ip` varchar(45) NOT NULL DEFAULT '',
                `success` tinyint(1) NOT NULL DEFAULT 0,
                `created` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `ip_created` (`ip`, `created`),
                KEY `username_created` (`username`, `created`),
                KEY `created` (`created`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `{$p}wi_user_meta` (
                `uid` int(10) unsigned NOT NULL,
                `banned` tinyint(1) NOT NULL DEFAULT 0,
                `banned_until` int(10) unsigned NOT NULL DEFAULT 0,
                `ban_reason` varchar(255) NOT NULL DEFAULT '',
                `last_login` int(10) unsigned NOT NULL DEFAULT 0,
                `last_ip` varchar(45) NOT NULL DEFAULT '',
                `login_count` int(10) unsigned NOT NULL DEFAULT 0,
                `updated` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`uid`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `{$p}wi_settings` (
                `name` varchar(64) NOT NULL,
                `value` text NULL,
                PRIMARY KEY (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `{$p}wi_coupons` (
                `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                `merchant` varchar(80) NOT NULL DEFAULT '',
                `title` varchar(120) NOT NULL DEFAULT '',
                `code` varchar(80) NOT NULL DEFAULT '',
                `discount_label` varchar(60) NOT NULL DEFAULT '',
                `description` varchar(255) NOT NULL DEFAULT '',
                `aff_url` varchar(500) NOT NULL DEFAULT '',
                `badge` varchar(40) NOT NULL DEFAULT '',
                `expires_at` int(10) unsigned NOT NULL DEFAULT 0,
                `copy_count` int(10) unsigned NOT NULL DEFAULT 0,
                `click_count` int(10) unsigned NOT NULL DEFAULT 0,
                `sort` int(11) NOT NULL DEFAULT 0,
                `enabled` tinyint(1) NOT NULL DEFAULT 1,
                `created` int(10) unsigned NOT NULL DEFAULT 0,
                `updated` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `enabled_sort` (`enabled`, `sort`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `{$p}wi_links` (
                `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                `name` varchar(80) NOT NULL DEFAULT '',
                `url` varchar(255) NOT NULL DEFAULT '',
                `avatar` varchar(255) NOT NULL DEFAULT '',
                `description` varchar(255) NOT NULL DEFAULT '',
                `group_name` varchar(40) NOT NULL DEFAULT '默认',
                `sort` int(11) NOT NULL DEFAULT 0,
                `status` varchar(20) NOT NULL DEFAULT 'approved',
                `http_status` int(11) NOT NULL DEFAULT 0,
                `last_checked` int(10) unsigned NOT NULL DEFAULT 0,
                `created` int(10) unsigned NOT NULL DEFAULT 0,
                `updated` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `status_sort` (`status`, `sort`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `{$p}wi_shortlinks` (
                `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                `slug` varchar(80) NOT NULL,
                `target_url` varchar(500) NOT NULL DEFAULT '',
                `title` varchar(120) NOT NULL DEFAULT '',
                `merchant` varchar(80) NOT NULL DEFAULT '',
                `mode` varchar(20) NOT NULL DEFAULT 'redirect',
                `clicks` int(10) unsigned NOT NULL DEFAULT 0,
                `enabled` tinyint(1) NOT NULL DEFAULT 1,
                `created` int(10) unsigned NOT NULL DEFAULT 0,
                `updated` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_slug` (`slug`),
                KEY `enabled` (`enabled`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `{$p}wi_shortlink_hits` (
                `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                `link_id` int(10) unsigned NOT NULL,
                `referer_cid` int(10) unsigned NOT NULL DEFAULT 0,
                `referer_url` varchar(500) NOT NULL DEFAULT '',
                `ip` varchar(45) NOT NULL DEFAULT '',
                `created` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `link_created` (`link_id`, `created`),
                KEY `created` (`created`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `{$p}wi_series` (
                `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                `name` varchar(100) NOT NULL DEFAULT '',
                `slug` varchar(80) NOT NULL,
                `description` varchar(255) NOT NULL DEFAULT '',
                `cover` varchar(255) NOT NULL DEFAULT '',
                `sort` int(11) NOT NULL DEFAULT 0,
                `created` int(10) unsigned NOT NULL DEFAULT 0,
                `updated` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_slug` (`slug`),
                KEY `sort` (`sort`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `{$p}wi_search_logs` (
                `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                `keyword` varchar(100) NOT NULL,
                `count` int(10) unsigned NOT NULL DEFAULT 1,
                `last_searched` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_keyword` (`keyword`),
                KEY `count_last` (`count`, `last_searched`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `{$p}wi_post_favs` (
                `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                `cid` int(10) unsigned NOT NULL,
                `uid` int(10) unsigned NOT NULL,
                `created` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_cid_uid` (`cid`, `uid`),
                KEY `idx_cid` (`cid`),
                KEY `idx_uid_created` (`uid`, `created`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `{$p}wi_reading_records` (
                `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                `cid` int(10) unsigned NOT NULL,
                `uid` int(10) unsigned NOT NULL DEFAULT 0,
                `user_name` varchar(64) NOT NULL DEFAULT '',
                `user_ip` varchar(64) NOT NULL DEFAULT '',
                `user_agent` varchar(255) NOT NULL DEFAULT '',
                `device_type` varchar(16) NOT NULL DEFAULT 'desktop' COMMENT 'desktop|mobile|tablet',
                `read_time` int(10) unsigned NOT NULL DEFAULT 0,
                `stay_duration` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '停留秒数',
                PRIMARY KEY (`id`),
                KEY `idx_cid_time` (`cid`, `read_time`),
                KEY `idx_uid_time` (`uid`, `read_time`),
                KEY `idx_device_time` (`device_type`, `read_time`),
                KEY `idx_read_time` (`read_time`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `{$p}wi_mail_logs` (
                `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                `mail_type` varchar(24) NOT NULL DEFAULT 'single' COMMENT 'single|bulk_all|bulk_active|bulk_group',
                `recipient` varchar(190) NOT NULL DEFAULT '',
                `subject` varchar(255) NOT NULL DEFAULT '',
                `status` varchar(16) NOT NULL DEFAULT 'sent' COMMENT 'sent|failed',
                `error_msg` varchar(255) NOT NULL DEFAULT '',
                `sender_id` int(10) unsigned NOT NULL DEFAULT 0,
                `send_time` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `idx_send_time` (`send_time`),
                KEY `idx_type_status` (`mail_type`, `status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `{$p}wi_lotteries` (
                `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                `title` varchar(160) NOT NULL DEFAULT '',
                `description` text NULL,
                `cid` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '关联文章CID, 0为不限',
                `prize_name` varchar(160) NOT NULL DEFAULT '',
                `prize_count` int(10) unsigned NOT NULL DEFAULT 1,
                `participate_mode` varchar(16) NOT NULL DEFAULT 'both' COMMENT 'comment|like|both',
                `end_time` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '0为无限期',
                `status` varchar(16) NOT NULL DEFAULT 'active' COMMENT 'active|completed|cancelled',
                `created_at` int(10) unsigned NOT NULL DEFAULT 0,
                `drawn_at` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `idx_cid_status` (`cid`, `status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS `{$p}wi_lottery_participants` (
                `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                `lottery_id` int(10) unsigned NOT NULL,
                `uid` int(10) unsigned NOT NULL DEFAULT 0,
                `user_name` varchar(64) NOT NULL DEFAULT '',
                `user_ip` varchar(64) NOT NULL DEFAULT '',
                `participation_type` varchar(16) NOT NULL DEFAULT 'like' COMMENT 'comment|like',
                `is_winner` tinyint(1) NOT NULL DEFAULT 0,
                `created_at` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_lottery_user_type` (`lottery_id`, `uid`, `participation_type`, `user_ip`),
                KEY `idx_lottery_winner` (`lottery_id`, `is_winner`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];

        foreach ($tables as $sql) {
            $db->query($sql, TypechoDb::WRITE);
        }

        self::ensureMenuBadgeColumns();

        foreach (self::defaultSettings() as $key => $value) {
            if (!self::hasSetting($key)) {
                self::setSetting($key, (string) $value);
            }
        }
        self::setSetting('schema_version', self::VERSION);
        self::$tablesEnsured = true;
    }

    /**
     * 幂等为既有 wi_menus 表补齐 badge / badge_color 列（查 INFORMATION_SCHEMA 防重复报错）
     */
    private static function ensureMenuBadgeColumns(): void
    {
        try {
            $db = self::db();
            $tableName = $db->getPrefix() . 'wi_menus';
            $rows = $db->fetchAll(
                $db->query(
                    "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS "
                    . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . str_replace("'", "''", $tableName) . "' "
                    . "AND COLUMN_NAME IN ('badge', 'badge_color')"
                )
            ) ?: [];
            $existing = [];
            foreach ($rows as $r) {
                if (isset($r['COLUMN_NAME'])) {
                    $existing[(string) $r['COLUMN_NAME']] = true;
                }
            }
            $alters = [];
            if (!isset($existing['badge'])) {
                $alters[] = "ADD COLUMN `badge` varchar(24) NOT NULL DEFAULT '' AFTER `icon`";
            }
            if (!isset($existing['badge_color'])) {
                $alters[] = "ADD COLUMN `badge_color` varchar(20) NOT NULL DEFAULT '' AFTER `badge`";
            }
            if (!empty($alters)) {
                $db->query("ALTER TABLE `{$tableName}` " . implode(', ', $alters), TypechoDb::WRITE);
            }
        } catch (\Throwable $e) {
            error_log('[WiAdmin] ensureMenuBadgeColumns failed: ' . $e->getMessage());
        }
    }

    /**
     * 幂等保障数据表已就绪（升级插件后无需手动停用再启用）
     * 每次请求最多检查一次，且已升级到当前版本时零额外 DDL 开销。
     */
    public static function ensureTables(): void
    {
        if (self::$tablesEnsured) {
            return;
        }
        self::$tablesEnsured = true;
        try {
            if ((string) self::setting('schema_version', '') === self::VERSION) {
                return;
            }
            self::install();
        } catch (\Throwable $e) {
            error_log('[WiAdmin] ensureTables failed: ' . $e->getMessage());
        }
    }

    /* ---------------------------------------------------------------------
     * 设置
     * ------------------------------------------------------------------- */

    public static function defaultSettings(): array
    {
        return [
            'popup_enabled'                => '1',
            'login_protect'                => '1',
            'login_max_attempts'           => '5',
            'login_lock_minutes'           => '15',
            'log_retention_days'           => '30',
            // #6 评论反垃圾
            'spam_enabled'                 => '1',
            'spam_honeypot'                => '1',
            'spam_rate_limit_seconds'      => '15',
            'spam_min_length'              => '2',
            'spam_max_links'               => '2',
            'spam_blocked_words'           => '',
            'turnstile_enabled'            => '0',
            'turnstile_site_key'           => '',
            'turnstile_secret_key'         => '',
            // #7 评论通知
            'notify_enabled'               => '0',
            'smtp_host'                    => '',
            'smtp_port'                    => '465',
            'smtp_secure'                  => 'ssl',
            'smtp_user'                    => '',
            'smtp_pass'                    => '',
            'smtp_from_email'              => '',
            'smtp_from_name'               => '',
            'notify_admin_email'           => '',
            'notify_reply_user'            => '1',
            'webhook_url'                  => '',
            'webhook_type'                 => 'generic',
            'webhook_secret'               => '',
            // #12 SEO 推送与 RSS 净化
            'indexnow_enabled'             => '0',
            'indexnow_key'                 => '',
            'indexnow_endpoint'            => 'https://api.indexnow.org/indexnow',
            'baidu_push_enabled'           => '0',
            'baidu_push_site'              => '',
            'baidu_push_token'             => '',
            'rss_sanitize'                 => '1',
            // #17 AI 测评速览
            'ai_enabled'                   => '0',
            'ai_provider'                  => 'deepseek',
            'ai_api_base'                  => 'https://api.deepseek.com/v1',
            'ai_api_key'                   => '',
            'ai_model'                     => 'deepseek-chat',
            'ai_auto_on_publish'           => '0',
            'ai_prompt'                    => '请用中文提炼这篇 VPS/技术测评文章的核心要点，输出 120~180 字结构化速览，突出配置、优缺点与适用场景，不要使用 Markdown 标题。',
            // #15 探针
            'probe_enabled'                => '0',
            'probe_source_type'            => 'manual',
            'probe_api_url'                => '',
            'probe_api_token'              => '',
            'probe_nodes_json'             => '[]',
            'probe_cache_ttl'              => '30',
            // #3 / #9 / #14 / #20 其他扩展
            'link_apply_enabled'           => '1',
            'outdated_days'                => '180',
            'auth_modal_register_enabled'  => '1',
            'upload_webp_enabled'          => '1',
            'upload_webp_quality'          => '82',
            // 桌面端页面内容宽度比例（%）
            'site_width_ratio'             => '75',
            // 主页可视化组件布局、全站显示设置、统一主题设置与自定义器草稿（JSON）
            'home_layout_json'             => '',
            'display_settings_json'        => '',
            'theme_options_json'           => '',
            'sidebar_widgets_json'         => '',
            'home_layout_draft_json'       => '',
            'sidebar_widgets_draft_json'   => '',
            'custom_css_draft'             => '',
            'customizer_draft_meta'        => '',
        ];
    }

    public static function settings(bool $fresh = false): array
    {
        if (!$fresh && self::$settingsCache !== null) {
            return self::$settingsCache;
        }
        if (!$fresh) {
            $cached = self::cacheGet('wi_settings_all');
            if (is_array($cached)) {
                self::$settingsCache = array_merge(self::defaultSettings(), $cached);
                return self::$settingsCache;
            }
        }
        $settings = self::defaultSettings();
        try {
            $rows = self::db()->fetchAll(self::db()->select()->from('table.wi_settings'));
            foreach ($rows as $row) {
                $settings[$row['name']] = $row['value'];
            }
            self::cacheSet('wi_settings_all', $settings, 3600);
        } catch (\Throwable $e) {
            // 表尚未创建时返回默认值
        }
        self::$settingsCache = $settings;
        return self::$settingsCache;
    }

    public static function setting(string $key, $default = null)
    {
        $settings = self::settings();
        return array_key_exists($key, $settings) ? $settings[$key] : $default;
    }

    public static function hasSetting(string $name): bool
    {
        try {
            $row = self::db()->fetchRow(
                self::db()->select('name')->from('table.wi_settings')->where('name = ?', $name)->limit(1)
            );
            return !empty($row);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function setSetting(string $name, string $value): void
    {
        $db = self::db();
        if (self::hasSetting($name)) {
            $db->query($db->update('table.wi_settings')->rows(['value' => $value])->where('name = ?', $name));
        } else {
            $db->query($db->insert('table.wi_settings')->rows(['name' => $name, 'value' => $value]));
        }
        self::$settingsCache = null;
        self::$frontBundleCache = [];
        if ($name === 'home_layout_json') {
            self::$homeLayoutCache = null;
            self::cacheFlush('wi_home_layout_clean');
        } elseif ($name === 'display_settings_json') {
            self::$displaySettingsCache = null;
            self::cacheFlush('wi_display_clean');
        } elseif ($name === 'theme_options_json') {
            self::$themeOptionsCache = null;
            self::cacheFlush('wi_theme_opts_clean');
            self::cacheFlush('site_notify_payload');
        } elseif ($name === 'sidebar_widgets_json') {
            self::$sidebarWidgetsCache = null;
            self::cacheFlush('wi_sidebar_widgets_clean');
        } elseif (in_array($name, ['login_protect', 'login_max_attempts', 'login_lock_minutes', 'log_retention_days', 'site_width_ratio', 'auth_modal_register_enabled'], true)) {
            self::$themeOptionsCache = null;
            self::cacheFlush('wi_theme_opts_clean');
        }
        self::cacheFlush('wi_settings_all');
        self::cacheFlush('site_front_bundle_');
    }

    public static function saveSettings(array $values): void
    {
        $allowed = array_keys(self::defaultSettings());
        foreach ($values as $key => $value) {
            if (in_array($key, $allowed, true)) {
                self::setSetting($key, (string) $value);
            }
        }
    }

    /* ---------------------------------------------------------------------
     * 站内安全签名秘钥、预览令牌与统一主题设置（theme_options_json）
     * ------------------------------------------------------------------- */

    /**
     * 获取或惰性生成 32 位十六进制站内安全签名秘钥（用于图形验证码 HMAC、自定义器预览令牌）
     */
    public static function securityKey(): string
    {
        $settings = self::settings();
        $raw = trim((string) ($settings['theme_options_json'] ?? ''));
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && !empty($decoded['site_security_key'])) {
                $k = preg_replace('/[^a-fA-F0-9]/', '', (string) $decoded['site_security_key']);
                if (strlen((string) $k) >= 16) {
                    return (string) $k;
                }
            }
        }
        $storedKey = trim((string) self::setting('wi_internal_secret', ''));
        if (strlen($storedKey) >= 16) {
            return $storedKey;
        }
        $generated = bin2hex(random_bytes(16));
        try {
            self::setSetting('wi_internal_secret', $generated);
        } catch (\Throwable $e) {
        }
        return $generated;
    }

    /**
     * 生成管理员可视化自定义器草稿预览令牌（有效期覆盖当前与上一小时，约 2 小时）
     */
    public static function previewToken(int $uid = 0, ?string $hourSlot = null): string
    {
        if ($uid <= 0) {
            try {
                $u = User::alloc();
                if ($u->hasLogin()) {
                    $uid = (int) $u->uid;
                }
            } catch (\Throwable $e) {
            }
        }
        $slot = $hourSlot !== null ? $hourSlot : date('YmdH');
        return hash_hmac('sha256', 'wi_preview|' . $uid . '|' . $slot, self::securityKey());
    }

    /**
     * 校验管理员可视化自定义器草稿预览令牌
     */
    public static function verifyPreviewToken(string $token, int $uid = 0): bool
    {
        $token = trim($token);
        if ($token === '' || strlen($token) !== 64) {
            return false;
        }
        $cur = self::previewToken($uid, date('YmdH'));
        if (hash_equals($cur, $token)) {
            return true;
        }
        $prev = self::previewToken($uid, date('YmdH', time() - 3600));
        return hash_equals($prev, $token);
    }

    /**
     * 读取统一主题设置（11 个非商城分组，优先命中已清洗内存态缓存）
     */
    public static function themeOptions(bool $fresh = false): array
    {
        if (!$fresh && self::$themeOptionsCache !== null) {
            return self::$themeOptionsCache;
        }
        if (!$fresh) {
            $cached = self::cacheGet('wi_theme_opts_clean');
            if (is_array($cached)) {
                return self::$themeOptionsCache = $cached;
            }
        }
        $svcFile = __DIR__ . '/services/ThemeOptionsService.php';
        if (is_file($svcFile)) {
            require_once $svcFile;
            if (class_exists('\\TypechoPlugin\\WiAdmin\\Services\\ThemeOptionsService')) {
                $opts = \TypechoPlugin\WiAdmin\Services\ThemeOptionsService::getAll($fresh);
                self::cacheSet('wi_theme_opts_clean', $opts, 3600);
                return self::$themeOptionsCache = $opts;
            }
        }
        return self::$themeOptionsCache = [];
    }

    /**
     * 前台引导单键配置包（TTL 3600s）：一次性返回已清洗的 settings / theme_options /
     * display_settings / home_layout / sidebar_widgets / cat_meta_map / cat_tree /
     * popups_enabled / 5 位置 menus，彻底消除每请求 15~18 次分散缓存读取与重复清洗
     */
    public static function frontBundle(bool $loggedIn = false, bool $fresh = false): array
    {
        $keySuffix = $loggedIn ? '1' : '0';
        if (!$fresh && isset(self::$frontBundleCache[$keySuffix])) {
            return self::$frontBundleCache[$keySuffix];
        }

        $cacheKey = 'site_front_bundle_' . $keySuffix;
        if (!$fresh) {
            $cached = self::cacheGet($cacheKey);
            if (is_array($cached) && isset($cached['settings'], $cached['theme_options'], $cached['cat_tree'], $cached['menus'])) {
                self::hydrateFromBundle($cached, $loggedIn);
                return self::$frontBundleCache[$keySuffix] = $cached;
            }
        }

        $settings = self::settings($fresh);
        $themeOptions = self::themeOptions($fresh);
        $displaySettings = self::displaySettings($fresh);
        $homeLayout = self::homeLayout($fresh);
        $sidebarWidgets = self::sidebarWidgets($fresh);
        $catMetaMap = self::categoryMetaMap($fresh);
        $catTree = self::buildCategoryTreeData($catMetaMap);
        $popupsEnabled = self::popups(true);
        $menus = [];
        foreach (self::MENU_LOCATIONS as $loc) {
            $menus[$loc] = self::menuTree($loc, $loggedIn);
        }

        $bundle = [
            'settings'         => $settings,
            'theme_options'    => $themeOptions,
            'display_settings' => $displaySettings,
            'home_layout'      => $homeLayout,
            'sidebar_widgets'  => $sidebarWidgets,
            'cat_meta_map'     => $catMetaMap,
            'cat_tree'         => $catTree,
            'popups_enabled'   => $popupsEnabled,
            'menus'            => $menus,
        ];

        self::cacheSet($cacheKey, $bundle, 3600);
        self::$frontBundleCache[$keySuffix] = $bundle;
        return $bundle;
    }

    private static function hydrateFromBundle(array $bundle, bool $loggedIn): void
    {
        if (isset($bundle['settings']) && is_array($bundle['settings'])) {
            self::$settingsCache = $bundle['settings'];
        }
        if (isset($bundle['theme_options']) && is_array($bundle['theme_options'])) {
            self::$themeOptionsCache = $bundle['theme_options'];
        }
        if (isset($bundle['display_settings']) && is_array($bundle['display_settings'])) {
            self::$displaySettingsCache = $bundle['display_settings'];
        }
        if (isset($bundle['home_layout']) && is_array($bundle['home_layout'])) {
            self::$homeLayoutCache = $bundle['home_layout'];
        }
        if (isset($bundle['sidebar_widgets']) && is_array($bundle['sidebar_widgets'])) {
            self::$sidebarWidgetsCache = $bundle['sidebar_widgets'];
        }
        if (isset($bundle['cat_meta_map']) && is_array($bundle['cat_meta_map'])) {
            self::$categoryMetaMapCache = $bundle['cat_meta_map'];
        }
        if (isset($bundle['popups_enabled']) && is_array($bundle['popups_enabled'])) {
            self::$enabledPopupsCache = $bundle['popups_enabled'];
        }
        if (isset($bundle['menus']) && is_array($bundle['menus'])) {
            $flag = $loggedIn ? '1' : '0';
            foreach ($bundle['menus'] as $loc => $tree) {
                if (is_array($tree)) {
                    self::$menuTreeCache['menu_tree_' . $loc . '_' . $flag] = $tree;
                }
            }
        }
    }

    /**
     * 构建全部分类基础树（与主题 wi_all_categories_cached() 返回结构 100% 对齐）
     */
    private static function buildCategoryTreeData(array $metaMap): array
    {
        $cached = self::cacheGet('site_cat_tree');
        if (is_array($cached) && isset($cached['rows'], $cached['by_slug'])) {
            return $cached;
        }
        $rows = [];
        $bySlug = [];
        try {
            $db = self::db();
            $rawRows = $db->fetchAll(
                $db->select('mid', 'name', 'slug', 'count', 'parent', 'order')
                    ->from('table.metas')
                    ->where('type = ?', 'category')
                    ->order('order', TypechoDb::SORT_ASC)
                    ->order('mid', TypechoDb::SORT_ASC)
            ) ?: [];
            $options = Options::alloc();
            $indexUrl = (string) $options->index;
            foreach ($rawRows as $row) {
                $mid = (int) $row['mid'];
                $slug = (string) $row['slug'];
                $bySlug[$slug] = $mid;
                $url = '';
                try {
                    $url = (string) Router::url('category', ['slug' => $slug], $indexUrl);
                } catch (\Throwable $ignore) {
                    $url = Common::url('category/' . rawurlencode($slug) . '/', (string) $options->siteUrl);
                }
                $rows[] = [
                    'mid'    => $mid,
                    'name'   => (string) $row['name'],
                    'slug'   => $slug,
                    'count'  => (int) $row['count'],
                    'parent' => (int) $row['parent'],
                    'order'  => (int) ($row['order'] ?? 0),
                    'url'    => $url,
                    'meta'   => isset($metaMap[$mid]) ? $metaMap[$mid] : [],
                ];
            }
            $data = ['rows' => $rows, 'by_slug' => $bySlug];
            self::cacheSet('site_cat_tree', $data, 3600);
            return $data;
        } catch (\Throwable $e) {
            return ['rows' => [], 'by_slug' => []];
        }
    }

    /**
     * 保存统一主题设置（局部或全量 patch）
     */
    public static function saveThemeOptions(array $patch, ?array $displayPatch = null, ?array $mailFlatPatch = null): array
    {
        $svcFile = __DIR__ . '/services/ThemeOptionsService.php';
        require_once $svcFile;
        $saved = \TypechoPlugin\WiAdmin\Services\ThemeOptionsService::save($patch, $displayPatch, $mailFlatPatch);
        self::$themeOptionsCache = $saved;
        return $saved;
    }

    /* ---------------------------------------------------------------------
     * 主页可视化组件布局（home_layout_json）与站点视觉设置（display_settings_json）
     * ------------------------------------------------------------------- */

    private static function sanitizeMediaUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (preg_match('/^(?:javascript|data|vbscript):/i', $url)) {
            return '';
        }
        if (strpos($url, '/') === 0 && strpos($url, '//') !== 0) {
            return mb_substr($url, 0, 500);
        }
        if (preg_match('#^https?://#i', $url)) {
            return mb_substr(Common::safeUrl($url), 0, 500);
        }
        return '';
    }

    private static function toBool($value, bool $default = false): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return ((int) $value) !== 0;
        }
        if (is_string($value)) {
            $v = strtolower(trim($value));
            if (in_array($v, ['1', 'true', 'yes', 'on'], true)) {
                return true;
            }
            if (in_array($v, ['0', 'false', 'no', 'off', ''], true)) {
                return false;
            }
        }
        return $default;
    }

    public static function defaultHomeBlockConfig(string $type): array
    {
        switch ($type) {
            case 'hero':
                return [
                    'title'              => '',
                    'subtitle'           => '',
                    'bg_type'            => 'img',
                    'mobile_img_bg'      => true,
                    'bg_image'           => '',
                    'bg_video'           => '',
                    'effect_bgcolor'     => '#1e3a8a',
                    'effect_color'       => '#60a5fa',
                    'bg_overlay'         => 52,
                    'height'             => 380,
                    'align'              => 'center',
                    'show_search'        => true,
                    'show_cat_select'    => true,
                    'search_placeholder' => '搜索文章、教程、标签或关键词…',
                    'show_hot_tags'      => true,
                    'hot_tags_label'     => '搜索热词',
                    'hot_tags_mode'      => 'custom',
                    'hot_tags'           => ['技术', '教程', 'Linux', '开发', '笔记', '工具'],
                    'hot_tags_limit'     => 7,
                    'hot_tags_action'    => 'search',
                ];
            case 'activity':
                return [
                    'label'       => '网站动态',
                    'bg_color'    => 'primary',
                    'autoplay'    => true,
                    'interval_ms' => 4000,
                    'show_notice' => true,
                    'notice_text' => '',
                    'limit'       => 6,
                ];
            case 'categories':
                return [
                    'title'          => '',
                    'subtitle'       => '',
                    'mode'           => 'auto',
                    'selected_slugs' => [],
                    'limit'          => 5,
                    'columns'        => 5,
                    'carousel'       => false,
                    'card_height'    => 102,
                    'bg_mode'        => 'theme',
                    'bg_light'       => '',
                    'bg_dark'        => '',
                    'show_count'     => true,
                    'count_format'   => 'plus',
                    'show_icon'      => true,
                ];
            case 'recent_posts':
                return [
                    'title'           => '最近发布',
                    'subtitle'        => '',
                    'align'           => 'center',
                    'show_tabs'       => true,
                    'tabs_mode'       => 'auto',
                    'tab_slugs'       => [],
                    'tab_limit'       => 5,
                    'all_tab_label'   => '最新',
                    'exclude_cats'    => [],
                    'ajax_tab_switch' => true,
                    'posts_limit'     => 12,
                    'columns'         => 0,
                    'style'           => 'inherit',
                    'show_pagination' => true,
                ];
            case 'category_showcase':
                return [
                    'category_slug'     => '',
                    'title'             => '精选专题',
                    'description'       => '',
                    'layout'            => 'featured',
                    'orderby'           => 'date',
                    'inherit_cat_style' => true,
                    'featured_tag'      => '置顶',
                    'limit'             => 5,
                    'show_excerpt'      => true,
                    'show_meta'         => true,
                    'show_more_link'    => true,
                    'more_text'         => '查看更多',
                    'more_url'          => '',
                ];
            case 'slider':
                return [
                    'container'   => 'contained',
                    'autoplay'    => true,
                    'autoplay_ms' => 5000,
                    'loop'        => true,
                    'nav'         => true,
                    'dots'        => true,
                    'items'       => 1,
                    'height'      => 420,
                    'slides'      => [
                        [
                            'img'      => '',
                            'title'    => '欢迎来到 WiBlog',
                            'desc'     => '模块化可编排的现代博客体验',
                            'href'     => '',
                            'target'   => '_self',
                            'btn_text' => '立即探索',
                        ],
                    ],
                ];
            case 'cms_posts':
                return [
                    'title'         => 'CMS 精选',
                    'subtitle'      => '热门专题文章推荐',
                    'style'         => 'grid_overlay',
                    'big_right'     => false,
                    'category_slug' => '',
                    'orderby'       => 'date',
                    'show_more'     => true,
                    'more_url'      => '',
                ];
            case 'division':
                return [
                    'title'      => '',
                    'icon_style' => 'rounded',
                    'columns'    => 4,
                    'items'      => [
                        ['title' => '精选教程', 'icon' => 'code', 'color' => '#2163e8', 'desc' => '系统化实战开发与部署笔记', 'link' => '', 'target' => '_self'],
                        ['title' => '服务器实测', 'icon' => 'server', 'color' => '#16a34a', 'desc' => '真实基准数据与线路测评', 'link' => '', 'target' => '_self'],
                        ['title' => '效率工具', 'icon' => 'sparkles', 'color' => '#d97706', 'desc' => '实用开源项目与运维脚本', 'link' => '', 'target' => '_self'],
                        ['title' => '社区交流', 'icon' => 'globe', 'color' => '#4f46e5', 'desc' => '开放评论讨论与友邻共建', 'link' => '', 'target' => '_self'],
                    ],
                ];
            case 'bg_banner':
                return [
                    'title'      => '探索更多精选内容',
                    'desc'       => '持续更新技术教程、性能实测与建站实践',
                    'bg_image'   => '',
                    'bg_style'   => 'fixed',
                    'bg_overlay' => 55,
                    'buttons'    => [
                        ['title' => '浏览归档', 'icon' => 'archive', 'link' => '/archives.html', 'target' => '_self', 'color' => 'primary'],
                        ['title' => '交换友链', 'icon' => 'link', 'link' => '/links.html', 'target' => '_self', 'color' => 'light'],
                    ],
                ];
            case 'title_posts':
                return [
                    'title'    => '精选导读',
                    'subtitle' => '按分类快速浏览最新文章',
                    'columns'  => 3,
                    'count'    => 5,
                    'groups'   => [],
                ];
            case 'coupons':
                return [
                    'title'         => '优惠码领取',
                    'subtitle'      => '免费领取专属优惠，数量有限先到先得',
                    'columns'       => 3,
                    'limit'         => 12,
                    'selected_ids'  => [],
                    'show_badge'    => true,
                    'show_validity' => true,
                    'show_status'   => true,
                    'copy_label'    => '复制',
                ];
            case 'stats':
                return [
                    'title'         => '',
                    'bg_image'      => '',
                    'bg_style'      => 'fixed',
                    'bg_overlay'    => 58,
                    'animate_count' => true,
                    'columns'       => 5,
                    'start_date'    => '',
                    'recent_days'   => 7,
                    'items'         => [
                        ['type' => 'days', 'label' => '运营天数', 'value' => '', 'suffix' => '', 'enabled' => true],
                        ['type' => 'posts', 'label' => '文章总数', 'value' => '', 'suffix' => '', 'enabled' => true],
                        ['type' => 'recent_posts', 'label' => '近7天更新', 'value' => '', 'suffix' => '', 'enabled' => true],
                        ['type' => 'comments', 'label' => '评论总数', 'value' => '', 'suffix' => '', 'enabled' => true],
                        ['type' => 'views', 'label' => '浏览量总数', 'value' => '', 'suffix' => '', 'enabled' => true],
                    ],
                ];
            case 'shop_cdk_cards':
                return [
                    'title'    => '优惠卡密领取',
                    'desc'     => '限量站内充值卡与折扣券，先到先得',
                    'cdk_data' => '',
                ];
            case 'shop_vip_cards':
                return [
                    'title' => 'VIP 会员特权',
                    'desc'  => '加入会员畅享全站精品资源下载与专属折扣',
                ];
            default:
                return [];
        }
    }

    public static function defaultHomeLayout(): array
    {
        return [
            ['id' => 'hero-1', 'type' => 'hero', 'enabled' => true, 'config' => self::defaultHomeBlockConfig('hero')],
            ['id' => 'activity-1', 'type' => 'activity', 'enabled' => true, 'config' => self::defaultHomeBlockConfig('activity')],
            ['id' => 'categories-1', 'type' => 'categories', 'enabled' => true, 'config' => self::defaultHomeBlockConfig('categories')],
            ['id' => 'recent-posts-1', 'type' => 'recent_posts', 'enabled' => true, 'config' => self::defaultHomeBlockConfig('recent_posts')],
            ['id' => 'showcase-1', 'type' => 'category_showcase', 'enabled' => true, 'config' => self::defaultHomeBlockConfig('category_showcase')],
            ['id' => 'coupons-1', 'type' => 'coupons', 'enabled' => true, 'config' => self::defaultHomeBlockConfig('coupons')],
            ['id' => 'stats-1', 'type' => 'stats', 'enabled' => true, 'config' => self::defaultHomeBlockConfig('stats')],
        ];
    }

    public static function sanitizeHomeLayout(array $blocks): array
    {
        $allowedTypes = [
            'hero', 'activity', 'categories', 'recent_posts', 'category_showcase',
            'slider', 'cms_posts', 'division', 'bg_banner', 'title_posts',
            'coupons', 'stats', 'shop_cdk_cards', 'shop_vip_cards',
        ];
        $statItemTypes = ['days', 'posts', 'users', 'vip_users', 'today_users', 'recent_posts', 'categories', 'tags', 'comments', 'views', 'custom'];
        $allowedOrderby = ['date', 'rand', 'comments', 'views', 'modified', 'title', 'cid'];
        $allowedBtnColors = ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'light', 'dark'];
        $usedIds = [];
        $out = [];

        foreach ($blocks as $idx => $block) {
            if (count($out) >= 40) {
                break;
            }
            if (!is_array($block)) {
                continue;
            }
            $type = (string) ($block['type'] ?? '');
            if (!in_array($type, $allowedTypes, true)) {
                continue;
            }

            $rawId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) ($block['id'] ?? ''));
            if ($rawId === '') {
                $rawId = str_replace('_', '-', $type) . '-' . ($idx + 1);
            }
            $rawId = substr($rawId, 0, 40);
            $id = $rawId;
            $n = 2;
            while (isset($usedIds[$id])) {
                $id = substr($rawId, 0, 35) . '-' . $n++;
            }
            $usedIds[$id] = true;

            $enabled = self::toBool($block['enabled'] ?? true, true);
            $rawCfg = isset($block['config']) && is_array($block['config']) ? $block['config'] : [];
            $def = self::defaultHomeBlockConfig($type);
            $cfg = $def;

            switch ($type) {
                case 'hero':
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? $def['title'])), 0, 120);
                    $cfg['subtitle'] = mb_substr(trim((string) ($rawCfg['subtitle'] ?? $def['subtitle'])), 0, 260);
                    $bgType = (string) ($rawCfg['bg_type'] ?? $def['bg_type']);
                    $cfg['bg_type'] = in_array($bgType, ['img', 'video', 'waves', 'clouds', 'net', 'halo'], true) ? $bgType : 'img';
                    $cfg['mobile_img_bg'] = self::toBool($rawCfg['mobile_img_bg'] ?? $def['mobile_img_bg'], true);
                    $cfg['bg_image'] = self::sanitizeMediaUrl((string) ($rawCfg['bg_image'] ?? ''));
                    $cfg['bg_video'] = self::sanitizeMediaUrl((string) ($rawCfg['bg_video'] ?? ''));
                    $effBg = trim((string) ($rawCfg['effect_bgcolor'] ?? $def['effect_bgcolor']));
                    $cfg['effect_bgcolor'] = preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $effBg) ? strtolower($effBg) : $def['effect_bgcolor'];
                    $effFg = trim((string) ($rawCfg['effect_color'] ?? $def['effect_color']));
                    $cfg['effect_color'] = preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $effFg) ? strtolower($effFg) : $def['effect_color'];
                    $cfg['bg_overlay'] = max(0, min(90, (int) ($rawCfg['bg_overlay'] ?? $def['bg_overlay'])));
                    $cfg['height'] = max(220, min(720, (int) ($rawCfg['height'] ?? $def['height'])));
                    $align = (string) ($rawCfg['align'] ?? $def['align']);
                    $cfg['align'] = in_array($align, ['center', 'left'], true) ? $align : 'center';
                    $cfg['show_search'] = self::toBool($rawCfg['show_search'] ?? $def['show_search'], true);
                    $cfg['show_cat_select'] = self::toBool($rawCfg['show_cat_select'] ?? $def['show_cat_select'], true);
                    $cfg['search_placeholder'] = mb_substr(trim((string) ($rawCfg['search_placeholder'] ?? $def['search_placeholder'])), 0, 120);
                    $cfg['show_hot_tags'] = self::toBool($rawCfg['show_hot_tags'] ?? $def['show_hot_tags'], true);
                    $cfg['hot_tags_label'] = mb_substr(trim((string) ($rawCfg['hot_tags_label'] ?? $def['hot_tags_label'])), 0, 40);
                    $htMode = (string) ($rawCfg['hot_tags_mode'] ?? $def['hot_tags_mode']);
                    $cfg['hot_tags_mode'] = in_array($htMode, ['custom', 'categories', 'tags', 'mixed'], true) ? $htMode : 'custom';
                    $tags = [];
                    if (isset($rawCfg['hot_tags']) && is_array($rawCfg['hot_tags'])) {
                        foreach ($rawCfg['hot_tags'] as $t) {
                            $t = mb_substr(trim((string) $t), 0, 40);
                            if ($t !== '' && !in_array($t, $tags, true)) {
                                $tags[] = $t;
                            }
                            if (count($tags) >= 24) {
                                break;
                            }
                        }
                    } elseif (isset($rawCfg['hot_tags']) && is_string($rawCfg['hot_tags'])) {
                        foreach (preg_split('/[\r\n,，]+/u', $rawCfg['hot_tags']) ?: [] as $t) {
                            $t = mb_substr(trim((string) $t), 0, 40);
                            if ($t !== '' && !in_array($t, $tags, true)) {
                                $tags[] = $t;
                            }
                            if (count($tags) >= 24) {
                                break;
                            }
                        }
                    } else {
                        $tags = $def['hot_tags'];
                    }
                    $cfg['hot_tags'] = $tags;
                    $cfg['hot_tags_limit'] = max(1, min(20, (int) ($rawCfg['hot_tags_limit'] ?? $def['hot_tags_limit'])));
                    $htAction = (string) ($rawCfg['hot_tags_action'] ?? $def['hot_tags_action']);
                    $cfg['hot_tags_action'] = in_array($htAction, ['search', 'category'], true) ? $htAction : 'search';
                    break;

                case 'activity':
                    $cfg['label'] = mb_substr(trim((string) ($rawCfg['label'] ?? $def['label'])), 0, 40);
                    $bgc = (string) ($rawCfg['bg_color'] ?? $def['bg_color']);
                    $cfg['bg_color'] = in_array($bgc, ['primary', 'success', 'danger', 'warning', 'secondary', 'dark'], true) ? $bgc : 'primary';
                    $cfg['autoplay'] = self::toBool($rawCfg['autoplay'] ?? $def['autoplay'], true);
                    $cfg['interval_ms'] = max(2000, min(12000, (int) ($rawCfg['interval_ms'] ?? $def['interval_ms'])));
                    $cfg['show_notice'] = self::toBool($rawCfg['show_notice'] ?? $def['show_notice'], true);
                    $cfg['notice_text'] = mb_substr(trim((string) ($rawCfg['notice_text'] ?? $def['notice_text'])), 0, 200);
                    $cfg['limit'] = max(1, min(20, (int) ($rawCfg['limit'] ?? $def['limit'])));
                    break;

                case 'categories':
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? $def['title'])), 0, 80);
                    $cfg['subtitle'] = mb_substr(trim((string) ($rawCfg['subtitle'] ?? $def['subtitle'])), 0, 160);
                    $mode = (string) ($rawCfg['mode'] ?? $def['mode']);
                    $cfg['mode'] = in_array($mode, ['auto', 'custom'], true) ? $mode : 'auto';
                    $slugs = [];
                    if (isset($rawCfg['selected_slugs']) && is_array($rawCfg['selected_slugs'])) {
                        foreach ($rawCfg['selected_slugs'] as $s) {
                            $s = mb_substr(trim((string) $s), 0, 80);
                            if ($s !== '' && !in_array($s, $slugs, true)) {
                                $slugs[] = $s;
                            }
                            if (count($slugs) >= 24) {
                                break;
                            }
                        }
                    }
                    $cfg['selected_slugs'] = $slugs;
                    $cfg['limit'] = max(1, min(20, (int) ($rawCfg['limit'] ?? $def['limit'])));
                    $cfg['columns'] = max(2, min(6, (int) ($rawCfg['columns'] ?? $def['columns'])));
                    $cfg['carousel'] = self::toBool($rawCfg['carousel'] ?? $def['carousel'], false);
                    $cfg['card_height'] = max(64, min(240, (int) ($rawCfg['card_height'] ?? $def['card_height'])));
                    $bgMode = (string) ($rawCfg['bg_mode'] ?? $def['bg_mode']);
                    $cfg['bg_mode'] = in_array($bgMode, ['theme', 'custom'], true) ? $bgMode : 'theme';
                    $cfg['bg_light'] = self::sanitizeMediaUrl((string) ($rawCfg['bg_light'] ?? ''));
                    $cfg['bg_dark'] = self::sanitizeMediaUrl((string) ($rawCfg['bg_dark'] ?? ''));
                    $cfg['show_count'] = self::toBool($rawCfg['show_count'] ?? $def['show_count'], true);
                    $cFmt = (string) ($rawCfg['count_format'] ?? $def['count_format']);
                    $cfg['count_format'] = in_array($cFmt, ['plus', 'exact'], true) ? $cFmt : 'plus';
                    $cfg['show_icon'] = self::toBool($rawCfg['show_icon'] ?? $def['show_icon'], true);
                    break;

                case 'recent_posts':
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? $def['title'])), 0, 80);
                    $cfg['subtitle'] = mb_substr(trim((string) ($rawCfg['subtitle'] ?? $def['subtitle'])), 0, 160);
                    $align = (string) ($rawCfg['align'] ?? $def['align']);
                    $cfg['align'] = in_array($align, ['center', 'left'], true) ? $align : 'center';
                    $cfg['show_tabs'] = self::toBool($rawCfg['show_tabs'] ?? $def['show_tabs'], true);
                    $tMode = (string) ($rawCfg['tabs_mode'] ?? $def['tabs_mode']);
                    $cfg['tabs_mode'] = in_array($tMode, ['auto', 'custom'], true) ? $tMode : 'auto';
                    $tabSlugs = [];
                    if (isset($rawCfg['tab_slugs']) && is_array($rawCfg['tab_slugs'])) {
                        foreach ($rawCfg['tab_slugs'] as $s) {
                            $s = mb_substr(trim((string) $s), 0, 80);
                            if ($s !== '' && !in_array($s, $tabSlugs, true)) {
                                $tabSlugs[] = $s;
                            }
                            if (count($tabSlugs) >= 16) {
                                break;
                            }
                        }
                    }
                    $cfg['tab_slugs'] = $tabSlugs;
                    $cfg['tab_limit'] = max(1, min(12, (int) ($rawCfg['tab_limit'] ?? $def['tab_limit'])));
                    $cfg['all_tab_label'] = mb_substr(trim((string) ($rawCfg['all_tab_label'] ?? $def['all_tab_label'])), 0, 30);
                    $excl = [];
                    if (isset($rawCfg['exclude_cats']) && is_array($rawCfg['exclude_cats'])) {
                        foreach ($rawCfg['exclude_cats'] as $s) {
                            $s = mb_substr(trim((string) $s), 0, 80);
                            if ($s !== '' && !in_array($s, $excl, true)) {
                                $excl[] = $s;
                            }
                            if (count($excl) >= 30) {
                                break;
                            }
                        }
                    }
                    $cfg['exclude_cats'] = $excl;
                    $cfg['ajax_tab_switch'] = self::toBool($rawCfg['ajax_tab_switch'] ?? $def['ajax_tab_switch'], true);
                    $cfg['posts_limit'] = max(1, min(48, (int) ($rawCfg['posts_limit'] ?? $def['posts_limit'])));
                    $cfg['columns'] = max(0, min(6, (int) ($rawCfg['columns'] ?? $def['columns'])));
                    $style = (string) ($rawCfg['style'] ?? $def['style']);
                    $cfg['style'] = in_array($style, ['inherit', 'grid', 'poster', 'list', 'minimal'], true) ? $style : 'inherit';
                    $cfg['show_pagination'] = self::toBool($rawCfg['show_pagination'] ?? $def['show_pagination'], true);
                    break;

                case 'category_showcase':
                    $cfg['category_slug'] = mb_substr(trim((string) ($rawCfg['category_slug'] ?? $def['category_slug'])), 0, 80);
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? $def['title'])), 0, 80);
                    $cfg['description'] = mb_substr(trim((string) ($rawCfg['description'] ?? $def['description'])), 0, 200);
                    $layout = (string) ($rawCfg['layout'] ?? $def['layout']);
                    $cfg['layout'] = in_array($layout, ['featured', 'grid', 'list'], true) ? $layout : 'featured';
                    $ob = (string) ($rawCfg['orderby'] ?? $def['orderby']);
                    $cfg['orderby'] = in_array($ob, $allowedOrderby, true) ? $ob : 'date';
                    $cfg['inherit_cat_style'] = self::toBool($rawCfg['inherit_cat_style'] ?? $def['inherit_cat_style'], true);
                    $cfg['featured_tag'] = mb_substr(trim((string) ($rawCfg['featured_tag'] ?? $def['featured_tag'])), 0, 20);
                    $cfg['limit'] = max(1, min(16, (int) ($rawCfg['limit'] ?? $def['limit'])));
                    $cfg['show_excerpt'] = self::toBool($rawCfg['show_excerpt'] ?? $def['show_excerpt'], true);
                    $cfg['show_meta'] = self::toBool($rawCfg['show_meta'] ?? $def['show_meta'], true);
                    $cfg['show_more_link'] = self::toBool($rawCfg['show_more_link'] ?? $def['show_more_link'], true);
                    $cfg['more_text'] = mb_substr(trim((string) ($rawCfg['more_text'] ?? $def['more_text'])), 0, 40);
                    $cfg['more_url'] = self::sanitizeMediaUrl((string) ($rawCfg['more_url'] ?? ''));
                    break;

                case 'slider':
                    $cont = (string) ($rawCfg['container'] ?? $def['container']);
                    $cfg['container'] = in_array($cont, ['full', 'contained'], true) ? $cont : 'contained';
                    $cfg['autoplay'] = self::toBool($rawCfg['autoplay'] ?? $def['autoplay'], true);
                    $cfg['autoplay_ms'] = max(2000, min(15000, (int) ($rawCfg['autoplay_ms'] ?? $def['autoplay_ms'])));
                    $cfg['loop'] = self::toBool($rawCfg['loop'] ?? $def['loop'], true);
                    $cfg['nav'] = self::toBool($rawCfg['nav'] ?? $def['nav'], true);
                    $cfg['dots'] = self::toBool($rawCfg['dots'] ?? $def['dots'], true);
                    $cfg['items'] = max(1, min(3, (int) ($rawCfg['items'] ?? $def['items'])));
                    $cfg['height'] = max(220, min(680, (int) ($rawCfg['height'] ?? $def['height'])));
                    $slides = [];
                    if (isset($rawCfg['slides']) && is_array($rawCfg['slides'])) {
                        foreach ($rawCfg['slides'] as $sl) {
                            if (!is_array($sl) || count($slides) >= 12) {
                                continue;
                            }
                            $slides[] = [
                                'img'      => self::sanitizeMediaUrl((string) ($sl['img'] ?? '')),
                                'title'    => mb_substr(trim((string) ($sl['title'] ?? '')), 0, 100),
                                'desc'     => mb_substr(trim((string) ($sl['desc'] ?? '')), 0, 260),
                                'href'     => self::sanitizeMediaUrl((string) ($sl['href'] ?? '')),
                                'target'   => (($sl['target'] ?? '_self') === '_blank') ? '_blank' : '_self',
                                'btn_text' => mb_substr(trim((string) ($sl['btn_text'] ?? '')), 0, 30),
                            ];
                        }
                    } else {
                        $slides = $def['slides'];
                    }
                    $cfg['slides'] = $slides;
                    break;

                case 'cms_posts':
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? $def['title'])), 0, 80);
                    $cfg['subtitle'] = mb_substr(trim((string) ($rawCfg['subtitle'] ?? $def['subtitle'])), 0, 160);
                    $cmsStyle = (string) ($rawCfg['style'] ?? $def['style']);
                    $cfg['style'] = in_array($cmsStyle, ['grid_overlay', 'list'], true) ? $cmsStyle : 'grid_overlay';
                    $cfg['big_right'] = self::toBool($rawCfg['big_right'] ?? $def['big_right'], false);
                    $cfg['category_slug'] = mb_substr(trim((string) ($rawCfg['category_slug'] ?? '')), 0, 80);
                    $ob = (string) ($rawCfg['orderby'] ?? $def['orderby']);
                    $cfg['orderby'] = in_array($ob, $allowedOrderby, true) ? $ob : 'date';
                    $cfg['show_more'] = self::toBool($rawCfg['show_more'] ?? $def['show_more'], true);
                    $cfg['more_url'] = self::sanitizeMediaUrl((string) ($rawCfg['more_url'] ?? ''));
                    break;

                case 'division':
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? '')), 0, 80);
                    $ist = (string) ($rawCfg['icon_style'] ?? $def['icon_style']);
                    $cfg['icon_style'] = in_array($ist, ['rounded', 'circle'], true) ? $ist : 'rounded';
                    $cfg['columns'] = max(2, min(4, (int) ($rawCfg['columns'] ?? $def['columns'])));
                    $dItems = [];
                    if (isset($rawCfg['items']) && is_array($rawCfg['items'])) {
                        foreach ($rawCfg['items'] as $di) {
                            if (!is_array($di) || count($dItems) >= 8) {
                                continue;
                            }
                            $col = trim((string) ($di['color'] ?? '#2163e8'));
                            $dItems[] = [
                                'title'  => mb_substr(trim((string) ($di['title'] ?? '')), 0, 40),
                                'icon'   => mb_substr(trim((string) ($di['icon'] ?? 'spark')), 0, 40),
                                'color'  => preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $col) ? strtolower($col) : '#2163e8',
                                'desc'   => mb_substr(trim((string) ($di['desc'] ?? '')), 0, 120),
                                'link'   => self::sanitizeMediaUrl((string) ($di['link'] ?? '')),
                                'target' => (($di['target'] ?? '_self') === '_blank') ? '_blank' : '_self',
                            ];
                        }
                    } else {
                        $dItems = $def['items'];
                    }
                    $cfg['items'] = $dItems;
                    break;

                case 'bg_banner':
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? $def['title'])), 0, 120);
                    $cfg['desc'] = mb_substr(trim((string) ($rawCfg['desc'] ?? $def['desc'])), 0, 260);
                    $cfg['bg_image'] = self::sanitizeMediaUrl((string) ($rawCfg['bg_image'] ?? ''));
                    $bgs = (string) ($rawCfg['bg_style'] ?? $def['bg_style']);
                    $cfg['bg_style'] = in_array($bgs, ['fixed', 'scroll'], true) ? $bgs : 'fixed';
                    $cfg['bg_overlay'] = max(0, min(90, (int) ($rawCfg['bg_overlay'] ?? $def['bg_overlay'])));
                    $btns = [];
                    if (isset($rawCfg['buttons']) && is_array($rawCfg['buttons'])) {
                        foreach ($rawCfg['buttons'] as $bt) {
                            if (!is_array($bt) || count($btns) >= 4) {
                                continue;
                            }
                            $bc = (string) ($bt['color'] ?? 'primary');
                            $btns[] = [
                                'title'  => mb_substr(trim((string) ($bt['title'] ?? '')), 0, 30),
                                'icon'   => mb_substr(trim((string) ($bt['icon'] ?? '')), 0, 40),
                                'link'   => self::sanitizeMediaUrl((string) ($bt['link'] ?? '')),
                                'target' => (($bt['target'] ?? '_self') === '_blank') ? '_blank' : '_self',
                                'color'  => in_array($bc, $allowedBtnColors, true) ? $bc : 'primary',
                            ];
                        }
                    } else {
                        $btns = $def['buttons'];
                    }
                    $cfg['buttons'] = $btns;
                    break;

                case 'title_posts':
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? $def['title'])), 0, 80);
                    $cfg['subtitle'] = mb_substr(trim((string) ($rawCfg['subtitle'] ?? $def['subtitle'])), 0, 160);
                    $cfg['columns'] = max(1, min(4, (int) ($rawCfg['columns'] ?? $def['columns'])));
                    $cfg['count'] = max(2, min(12, (int) ($rawCfg['count'] ?? $def['count'])));
                    $groups = [];
                    if (isset($rawCfg['groups']) && is_array($rawCfg['groups'])) {
                        foreach ($rawCfg['groups'] as $gr) {
                            if (!is_array($gr) || count($groups) >= 8) {
                                continue;
                            }
                            $ob = (string) ($gr['orderby'] ?? 'date');
                            $groups[] = [
                                'category_slug' => mb_substr(trim((string) ($gr['category_slug'] ?? '')), 0, 80),
                                'orderby'       => in_array($ob, $allowedOrderby, true) ? $ob : 'date',
                                'title'         => mb_substr(trim((string) ($gr['title'] ?? '')), 0, 60),
                            ];
                        }
                    }
                    $cfg['groups'] = $groups;
                    break;

                case 'coupons':
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? $def['title'])), 0, 80);
                    $cfg['subtitle'] = mb_substr(trim((string) ($rawCfg['subtitle'] ?? $def['subtitle'])), 0, 160);
                    $cfg['columns'] = max(2, min(4, (int) ($rawCfg['columns'] ?? $def['columns'])));
                    $cfg['limit'] = max(1, min(30, (int) ($rawCfg['limit'] ?? $def['limit'])));
                    $ids = [];
                    if (isset($rawCfg['selected_ids']) && is_array($rawCfg['selected_ids'])) {
                        foreach ($rawCfg['selected_ids'] as $cid) {
                            $cid = (int) $cid;
                            if ($cid > 0 && !in_array($cid, $ids, true)) {
                                $ids[] = $cid;
                            }
                            if (count($ids) >= 30) {
                                break;
                            }
                        }
                    }
                    $cfg['selected_ids'] = $ids;
                    $cfg['show_badge'] = self::toBool($rawCfg['show_badge'] ?? $def['show_badge'], true);
                    $cfg['show_validity'] = self::toBool($rawCfg['show_validity'] ?? $def['show_validity'], true);
                    $cfg['show_status'] = self::toBool($rawCfg['show_status'] ?? $def['show_status'], true);
                    $cfg['copy_label'] = mb_substr(trim((string) ($rawCfg['copy_label'] ?? $def['copy_label'])), 0, 20);
                    break;

                case 'stats':
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? $def['title'])), 0, 80);
                    $cfg['bg_image'] = self::sanitizeMediaUrl((string) ($rawCfg['bg_image'] ?? ''));
                    $sBgs = (string) ($rawCfg['bg_style'] ?? $def['bg_style']);
                    $cfg['bg_style'] = in_array($sBgs, ['fixed', 'scroll'], true) ? $sBgs : 'fixed';
                    $cfg['bg_overlay'] = max(0, min(90, (int) ($rawCfg['bg_overlay'] ?? $def['bg_overlay'])));
                    $cfg['animate_count'] = self::toBool($rawCfg['animate_count'] ?? $def['animate_count'], true);
                    $cfg['columns'] = max(2, min(6, (int) ($rawCfg['columns'] ?? $def['columns'])));
                    $startDate = trim((string) ($rawCfg['start_date'] ?? $def['start_date']));
                    $cfg['start_date'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) ? $startDate : $def['start_date'];
                    $cfg['recent_days'] = max(1, min(365, (int) ($rawCfg['recent_days'] ?? $def['recent_days'])));
                    $items = [];
                    if (isset($rawCfg['items']) && is_array($rawCfg['items'])) {
                        foreach ($rawCfg['items'] as $item) {
                            if (!is_array($item)) {
                                continue;
                            }
                            $iType = (string) ($item['type'] ?? 'custom');
                            if (!in_array($iType, $statItemTypes, true)) {
                                continue;
                            }
                            $items[] = [
                                'type'    => $iType,
                                'label'   => mb_substr(trim((string) ($item['label'] ?? '')), 0, 40),
                                'value'   => mb_substr(trim((string) ($item['value'] ?? '')), 0, 40),
                                'suffix'  => mb_substr(trim((string) ($item['suffix'] ?? '')), 0, 16),
                                'enabled' => self::toBool($item['enabled'] ?? true, true),
                            ];
                            if (count($items) >= 12) {
                                break;
                            }
                        }
                    } else {
                        $items = $def['items'];
                    }
                    $cfg['items'] = $items;
                    break;

                case 'shop_cdk_cards':
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? $def['title'])), 0, 80);
                    $cfg['desc'] = mb_substr(trim((string) ($rawCfg['desc'] ?? $def['desc'])), 0, 200);
                    $cdkLines = [];
                    foreach (preg_split('/[\r\n]+/', (string) ($rawCfg['cdk_data'] ?? '')) ?: [] as $line) {
                        $code = trim($line);
                        if ($code !== '' && strlen($code) <= 64 && !in_array($code, $cdkLines, true)) {
                            $cdkLines[] = $code;
                            if (count($cdkLines) >= 24) {
                                break;
                            }
                        }
                    }
                    $cfg['cdk_data'] = implode("\n", $cdkLines);
                    break;

                case 'shop_vip_cards':
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? $def['title'])), 0, 80);
                    $cfg['desc'] = mb_substr(trim((string) ($rawCfg['desc'] ?? $def['desc'])), 0, 200);
                    break;
            }

            $out[] = [
                'id'      => $id,
                'type'    => $type,
                'enabled' => $enabled,
                'config'  => $cfg,
            ];
        }

        return $out;
    }

    public static function homeLayout(bool $fresh = false): array
    {
        if (!$fresh && self::$homeLayoutCache !== null) {
            return self::$homeLayoutCache;
        }
        if (!$fresh) {
            $cached = self::cacheGet('wi_home_layout_clean');
            if (is_array($cached)) {
                return self::$homeLayoutCache = $cached;
            }
        }
        $settings = self::settings($fresh);
        $raw = trim((string) ($settings['home_layout_json'] ?? ''));
        if ($raw === '') {
            $clean = self::defaultHomeLayout();
        } else {
            $decoded = json_decode($raw, true);
            $clean = is_array($decoded) ? self::sanitizeHomeLayout($decoded) : self::defaultHomeLayout();
        }
        self::cacheSet('wi_home_layout_clean', $clean, 3600);
        return self::$homeLayoutCache = $clean;
    }

    public static function saveHomeLayout(array $blocks): void
    {
        $clean = self::sanitizeHomeLayout($blocks);
        $json = json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::setSetting('home_layout_json', is_string($json) ? $json : '[]');
        self::$homeLayoutCache = $clean;
        self::cacheSet('wi_home_layout_clean', $clean, 3600);
    }

    public static function defaultDisplaySettings(): array
    {
        return [
            // 图 7: 文章列表与缩略图
            'default_thumb'        => '',
            'random_thumbs'        => [],
            'thumb_fit'            => 'cover',
            'thumb_position'       => 'center center',
            'auto_first_image'     => true,
            'disable_upload_crop'  => false,
            'thumb_ratio'          => '3/2',
            'list_style'           => 'grid',
            'list_columns'         => 4,
            'list_show_cat'        => true,
            'list_show_excerpt'    => true,
            'list_show_badge'      => true,
            'list_show_meta_bar'   => true,
            'meta_show_date'       => true,
            'meta_show_likes'      => false,
            'meta_show_favs'       => false,
            'meta_show_views'      => true,
            'meta_show_comments'   => true,
            'meta_show_reading'    => false,
            'pagination_mode'      => 'pagination',

            // 图 8: 文章内容页
            'post_style'           => 'standard',
            'post_tab_layout'      => false,
            'video_logo'           => '',
            'post_faq_items'       => [],
            'show_breadcrumb'      => true,
            'top_show_date'        => true,
            'top_show_cat'         => true,
            'top_show_views'       => true,
            'top_show_likes'       => false,
            'top_show_favs'        => false,
            'top_show_reading'     => true,
            'top_show_comments'    => true,
            'show_top_media'       => true,
            'show_sidebar_toc'     => true,
            'copyright_text'       => '本文由 {author} 发布于 {site}，转载请注明出处并保留原文链接。',
            'show_bottom_tags'     => true,
            'show_bottom_author'   => false,
            'btn_share'            => true,
            'btn_poster'           => true,
            'btn_copy'             => true,
            'btn_like'             => true,
            'btn_fav'              => true,
            'show_prev_next'       => true,
            'related_count'        => 4,
        ];
    }

    public static function sanitizeDisplaySettings(array $cfg): array
    {
        $def = self::defaultDisplaySettings();
        $out = $def;

        if (array_key_exists('default_thumb', $cfg)) {
            $out['default_thumb'] = self::sanitizeMediaUrl((string) $cfg['default_thumb']);
        }

        // random_thumbs
        $thumbs = [];
        if (isset($cfg['random_thumbs']) && is_array($cfg['random_thumbs'])) {
            foreach ($cfg['random_thumbs'] as $u) {
                $cleanUrl = self::sanitizeMediaUrl((string) $u);
                if ($cleanUrl !== '' && !in_array($cleanUrl, $thumbs, true)) {
                    $thumbs[] = $cleanUrl;
                }
                if (count($thumbs) >= 60) {
                    break;
                }
            }
        }
        $out['random_thumbs'] = $thumbs;

        $fit = (string) ($cfg['thumb_fit'] ?? $def['thumb_fit']);
        $out['thumb_fit'] = in_array($fit, ['cover', 'auto', 'contain'], true) ? $fit : 'cover';

        $allowedPos = [
            'left top', 'right top', 'center top', 'center center',
            'center bottom', 'left bottom', 'right bottom',
        ];
        $pos = (string) ($cfg['thumb_position'] ?? $def['thumb_position']);
        $out['thumb_position'] = in_array($pos, $allowedPos, true) ? $pos : 'center center';

        $allowedRatios = ['2/3', '3/4', '1/1', '4/3', '3/2', '16/9', '21/9'];
        $ratio = (string) ($cfg['thumb_ratio'] ?? $def['thumb_ratio']);
        $out['thumb_ratio'] = in_array($ratio, $allowedRatios, true) ? $ratio : '3/2';

        $listStyle = (string) ($cfg['list_style'] ?? $def['list_style']);
        $out['list_style'] = in_array($listStyle, ['grid', 'poster', 'list', 'minimal'], true) ? $listStyle : 'grid';

        $out['list_columns'] = max(1, min(6, (int) ($cfg['list_columns'] ?? $def['list_columns'])));

        $pagMode = (string) ($cfg['pagination_mode'] ?? $def['pagination_mode']);
        $out['pagination_mode'] = in_array($pagMode, ['pagination', 'loadmore', 'infinite'], true) ? $pagMode : 'pagination';

        $postStyle = (string) ($cfg['post_style'] ?? $def['post_style']);
        $out['post_style'] = in_array($postStyle, ['standard', 'centered', 'resource_top', 'hero', 'shop'], true) ? $postStyle : 'standard';

        $out['video_logo'] = self::sanitizeMediaUrl((string) ($cfg['video_logo'] ?? ''));

        $faqItems = [];
        if (isset($cfg['post_faq_items']) && is_array($cfg['post_faq_items'])) {
            foreach ($cfg['post_faq_items'] as $fq) {
                if (!is_array($fq) || count($faqItems) >= 20) {
                    continue;
                }
                $fqTitle = mb_substr(trim((string) ($fq['title'] ?? '')), 0, 140);
                $fqDesc = mb_substr(trim((string) ($fq['desc'] ?? '')), 0, 1000);
                if ($fqTitle === '' && $fqDesc === '') {
                    continue;
                }
                $faqItems[] = ['title' => $fqTitle, 'desc' => $fqDesc];
            }
        }
        $out['post_faq_items'] = $faqItems;

        $copyrightRaw = array_key_exists('copyright_text', $cfg) ? (string) $cfg['copyright_text'] : (string) $def['copyright_text'];
        $out['copyright_text'] = mb_substr(trim($copyrightRaw), 0, 1000);

        $out['related_count'] = max(0, min(12, (int) ($cfg['related_count'] ?? $def['related_count'])));

        $boolKeys = [
            'auto_first_image', 'disable_upload_crop',
            'list_show_cat', 'list_show_excerpt', 'list_show_badge', 'list_show_meta_bar',
            'meta_show_date', 'meta_show_likes', 'meta_show_favs', 'meta_show_views', 'meta_show_comments', 'meta_show_reading',
            'post_tab_layout', 'show_breadcrumb',
            'top_show_date', 'top_show_cat', 'top_show_views', 'top_show_likes', 'top_show_favs', 'top_show_reading', 'top_show_comments',
            'show_top_media', 'show_sidebar_toc',
            'show_bottom_tags', 'show_bottom_author',
            'btn_share', 'btn_poster', 'btn_copy', 'btn_like', 'btn_fav', 'show_prev_next',
        ];
        foreach ($boolKeys as $k) {
            if (array_key_exists($k, $cfg)) {
                $out[$k] = self::toBool($cfg[$k], (bool) $def[$k]);
            }
        }

        return $out;
    }

    public static function displaySettings(bool $fresh = false): array
    {
        if (!$fresh && self::$displaySettingsCache !== null) {
            return self::$displaySettingsCache;
        }
        if (!$fresh) {
            $cached = self::cacheGet('wi_display_clean');
            if (is_array($cached)) {
                return self::$displaySettingsCache = $cached;
            }
        }
        $settings = self::settings($fresh);
        $raw = trim((string) ($settings['display_settings_json'] ?? ''));
        if ($raw === '') {
            $clean = self::defaultDisplaySettings();
        } else {
            $decoded = json_decode($raw, true);
            $clean = is_array($decoded) ? self::sanitizeDisplaySettings($decoded) : self::defaultDisplaySettings();
        }
        self::cacheSet('wi_display_clean', $clean, 3600);
        return self::$displaySettingsCache = $clean;
    }

    public static function saveDisplaySettings(array $cfg): void
    {
        $clean = self::sanitizeDisplaySettings($cfg);
        $json = json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::setSetting('display_settings_json', is_string($json) ? $json : '{}');
        self::$displaySettingsCache = $clean;
        self::cacheSet('wi_display_clean', $clean, 3600);
    }

    /* ---------------------------------------------------------------------
     * 文章侧边栏小工具（sidebar_widgets_json）与可视化自定义器草稿
     * ------------------------------------------------------------------- */

    public static function defaultSidebarWidgetConfig(string $type): array
    {
        switch ($type) {
            case 'sidebar_toc':
                return [
                    'title'     => '文章目录',
                    'max_depth' => 3,
                    'sticky'    => true,
                ];
            case 'sidebar_author':
                return [
                    'title'         => '作者信息',
                    'bio'           => '',
                    'show_posts'    => true,
                    'show_comments' => true,
                    'show_favs'     => true,
                    'show_more_btn' => true,
                ];
            case 'sidebar_posts':
                return [
                    'title'         => '相关文章',
                    'category_slug' => '',
                    'orderby'       => 'date',
                    'count'         => 6,
                    'show_thumb'    => true,
                ];
            case 'sidebar_ranking':
                return [
                    'title'       => '热门排行',
                    'orderby'     => 'views',
                    'count'       => 6,
                    'show_metric' => true,
                ];
            case 'sidebar_search':
                return [
                    'title'           => '站内搜索',
                    'placeholder'     => '输入关键词搜索…',
                    'show_cat_select' => false,
                ];
            case 'sidebar_recent_comments':
                return [
                    'title'          => '最新评论',
                    'count'          => 5,
                    'exclude_author' => false,
                ];
            case 'sidebar_categories':
                return [
                    'title'           => '内容分类',
                    'limit'           => 10,
                    'show_count'      => true,
                    'only_with_posts' => true,
                ];
            case 'sidebar_tag_cloud':
                return [
                    'title'   => '热门标签',
                    'limit'   => 20,
                    'orderby' => 'count',
                ];
            case 'sidebar_custom_html':
                return [
                    'title'     => '',
                    'html'      => '',
                    'card_wrap' => true,
                ];
            case 'sidebar_post_pay':
                return [
                    'title'            => '资源下载',
                    'is_downurl_count' => true,
                    'is_modified_date' => true,
                    'is_sales_count'   => true,
                    'resize_position'  => 'bottom',
                    'footer_text'      => '',
                ];
            default:
                return [];
        }
    }

    public static function defaultSidebarWidgets(): array
    {
        $postsCfg = self::defaultSidebarWidgetConfig('sidebar_posts');
        $postsCfg['title'] = '同分类推荐';
        $postsCfg['count'] = 5;

        $rankCfg = self::defaultSidebarWidgetConfig('sidebar_ranking');
        $rankCfg['title'] = '热门阅读榜';

        return [
            ['id' => 'sb-toc-1', 'type' => 'sidebar_toc', 'enabled' => true, 'config' => self::defaultSidebarWidgetConfig('sidebar_toc')],
            ['id' => 'sb-author-1', 'type' => 'sidebar_author', 'enabled' => true, 'config' => self::defaultSidebarWidgetConfig('sidebar_author')],
            ['id' => 'sb-posts-1', 'type' => 'sidebar_posts', 'enabled' => true, 'config' => $postsCfg],
            ['id' => 'sb-cats-1', 'type' => 'sidebar_categories', 'enabled' => true, 'config' => self::defaultSidebarWidgetConfig('sidebar_categories')],
            ['id' => 'sb-rank-1', 'type' => 'sidebar_ranking', 'enabled' => false, 'config' => $rankCfg],
        ];
    }

    public static function sanitizeSidebarWidgets(array $widgets): array
    {
        $allowedTypes = [
            'sidebar_toc', 'sidebar_author', 'sidebar_posts', 'sidebar_ranking',
            'sidebar_search', 'sidebar_recent_comments', 'sidebar_categories',
            'sidebar_tag_cloud', 'sidebar_custom_html', 'sidebar_post_pay',
        ];
        $usedIds = [];
        $out = [];

        foreach ($widgets as $idx => $widget) {
            if (count($out) >= 20 || !is_array($widget)) {
                continue;
            }
            $type = (string) ($widget['type'] ?? '');
            if (!in_array($type, $allowedTypes, true)) {
                continue;
            }

            $rawId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) ($widget['id'] ?? ''));
            if ($rawId === '') {
                $rawId = str_replace('_', '-', $type) . '-' . ($idx + 1);
            }
            $rawId = substr($rawId, 0, 40);
            $id = $rawId;
            $n = 2;
            while (isset($usedIds[$id])) {
                $id = substr($rawId, 0, 35) . '-' . $n++;
            }
            $usedIds[$id] = true;

            $enabled = self::toBool($widget['enabled'] ?? true, true);
            $rawCfg = isset($widget['config']) && is_array($widget['config']) ? $widget['config'] : [];
            $def = self::defaultSidebarWidgetConfig($type);
            $cfg = $def;

            switch ($type) {
                case 'sidebar_toc':
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? $def['title'])), 0, 40);
                    $md = (int) ($rawCfg['max_depth'] ?? $def['max_depth']);
                    $cfg['max_depth'] = ($md === 2) ? 2 : 3;
                    $cfg['sticky'] = self::toBool($rawCfg['sticky'] ?? $def['sticky'], true);
                    break;
                case 'sidebar_author':
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? $def['title'])), 0, 40);
                    $cfg['bio'] = mb_substr(trim((string) ($rawCfg['bio'] ?? '')), 0, 200);
                    $cfg['show_posts'] = self::toBool($rawCfg['show_posts'] ?? true, true);
                    $cfg['show_comments'] = self::toBool($rawCfg['show_comments'] ?? true, true);
                    $cfg['show_favs'] = self::toBool($rawCfg['show_favs'] ?? true, true);
                    $cfg['show_more_btn'] = self::toBool($rawCfg['show_more_btn'] ?? true, true);
                    break;
                case 'sidebar_posts':
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? $def['title'])), 0, 40);
                    $cfg['category_slug'] = mb_substr(trim((string) ($rawCfg['category_slug'] ?? '')), 0, 80);
                    $ob = (string) ($rawCfg['orderby'] ?? $def['orderby']);
                    $cfg['orderby'] = in_array($ob, ['date', 'rand', 'modified', 'title', 'cid'], true) ? $ob : 'date';
                    $cfg['count'] = max(1, min(12, (int) ($rawCfg['count'] ?? $def['count'])));
                    $cfg['show_thumb'] = self::toBool($rawCfg['show_thumb'] ?? true, true);
                    break;
                case 'sidebar_ranking':
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? $def['title'])), 0, 40);
                    $ob = (string) ($rawCfg['orderby'] ?? $def['orderby']);
                    $cfg['orderby'] = in_array($ob, ['views', 'likes', 'favs', 'comments', 'down_num', 'pay_num'], true) ? $ob : 'views';
                    $cfg['count'] = max(1, min(12, (int) ($rawCfg['count'] ?? $def['count'])));
                    $cfg['show_metric'] = self::toBool($rawCfg['show_metric'] ?? true, true);
                    break;
                case 'sidebar_search':
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? $def['title'])), 0, 40);
                    $cfg['placeholder'] = mb_substr(trim((string) ($rawCfg['placeholder'] ?? $def['placeholder'])), 0, 80);
                    $cfg['show_cat_select'] = self::toBool($rawCfg['show_cat_select'] ?? false, false);
                    break;
                case 'sidebar_recent_comments':
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? $def['title'])), 0, 40);
                    $cfg['count'] = max(1, min(12, (int) ($rawCfg['count'] ?? $def['count'])));
                    $cfg['exclude_author'] = self::toBool($rawCfg['exclude_author'] ?? false, false);
                    break;
                case 'sidebar_categories':
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? $def['title'])), 0, 40);
                    $cfg['limit'] = max(3, min(30, (int) ($rawCfg['limit'] ?? $def['limit'])));
                    $cfg['show_count'] = self::toBool($rawCfg['show_count'] ?? true, true);
                    $cfg['only_with_posts'] = self::toBool($rawCfg['only_with_posts'] ?? true, true);
                    break;
                case 'sidebar_tag_cloud':
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? $def['title'])), 0, 40);
                    $cfg['limit'] = max(5, min(50, (int) ($rawCfg['limit'] ?? $def['limit'])));
                    $ob = (string) ($rawCfg['orderby'] ?? $def['orderby']);
                    $cfg['orderby'] = $ob === 'name' ? 'name' : 'count';
                    break;
                case 'sidebar_custom_html':
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? '')), 0, 60);
                    $cfg['html'] = substr((string) ($rawCfg['html'] ?? ''), 0, 20480);
                    $cfg['card_wrap'] = self::toBool($rawCfg['card_wrap'] ?? true, true);
                    break;
                case 'sidebar_post_pay':
                    $cfg['title'] = mb_substr(trim((string) ($rawCfg['title'] ?? $def['title'])), 0, 40);
                    $cfg['is_downurl_count'] = self::toBool($rawCfg['is_downurl_count'] ?? true, true);
                    $cfg['is_modified_date'] = self::toBool($rawCfg['is_modified_date'] ?? true, true);
                    $cfg['is_sales_count'] = self::toBool($rawCfg['is_sales_count'] ?? true, true);
                    $rp = (string) ($rawCfg['resize_position'] ?? 'bottom');
                    $cfg['resize_position'] = ($rp === 'top') ? 'top' : 'bottom';
                    $cfg['footer_text'] = mb_substr(trim((string) ($rawCfg['footer_text'] ?? '')), 0, 240);
                    break;
            }

            $out[] = [
                'id'      => $id,
                'type'    => $type,
                'enabled' => $enabled,
                'config'  => $cfg,
            ];
        }

        return $out;
    }

    public static function sidebarWidgets(bool $fresh = false): array
    {
        if (!$fresh && self::$sidebarWidgetsCache !== null) {
            return self::$sidebarWidgetsCache;
        }
        if (!$fresh) {
            $cached = self::cacheGet('wi_sidebar_widgets_clean');
            if (is_array($cached)) {
                return self::$sidebarWidgetsCache = $cached;
            }
        }
        $settings = self::settings($fresh);
        $raw = trim((string) ($settings['sidebar_widgets_json'] ?? ''));
        if ($raw === '') {
            $clean = self::defaultSidebarWidgets();
        } else {
            $decoded = json_decode($raw, true);
            $clean = is_array($decoded) ? self::sanitizeSidebarWidgets($decoded) : self::defaultSidebarWidgets();
        }
        self::cacheSet('wi_sidebar_widgets_clean', $clean, 3600);
        return self::$sidebarWidgetsCache = $clean;
    }

    public static function saveSidebarWidgets(array $widgets): void
    {
        $clean = self::sanitizeSidebarWidgets($widgets);
        $json = json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::setSetting('sidebar_widgets_json', is_string($json) ? $json : '[]');
        self::$sidebarWidgetsCache = $clean;
        self::cacheSet('wi_sidebar_widgets_clean', $clean, 3600);
    }

    public static function homeLayoutDraft(): ?array
    {
        $raw = trim((string) self::setting('home_layout_draft_json', ''));
        if ($raw === '') {
            return null;
        }
        $dec = json_decode($raw, true);
        return is_array($dec) ? self::sanitizeHomeLayout($dec) : null;
    }

    public static function sidebarWidgetsDraft(): ?array
    {
        $raw = trim((string) self::setting('sidebar_widgets_draft_json', ''));
        if ($raw === '') {
            return null;
        }
        $dec = json_decode($raw, true);
        return is_array($dec) ? self::sanitizeSidebarWidgets($dec) : null;
    }

    public static function customCssDraft(): ?string
    {
        $meta = self::customizerDraftMeta();
        if (empty($meta) || empty($meta['has_css'])) {
            return null;
        }
        return (string) self::setting('custom_css_draft', '');
    }

    public static function customizerDraftMeta(): array
    {
        $raw = trim((string) self::setting('customizer_draft_meta', ''));
        if ($raw === '') {
            return [];
        }
        $dec = json_decode($raw, true);
        return is_array($dec) ? $dec : [];
    }

    public static function hasCustomizerDraft(): bool
    {
        $meta = self::customizerDraftMeta();
        return !empty($meta['updated']);
    }

    public static function saveCustomizerDraft(array $payload, int $uid = 0): array
    {
        $meta = self::customizerDraftMeta();
        $meta['updated'] = self::now();
        $meta['uid'] = $uid;

        if (isset($payload['home_layout']) && is_array($payload['home_layout'])) {
            $cleanHome = self::sanitizeHomeLayout($payload['home_layout']);
            self::setSetting('home_layout_draft_json', (string) json_encode($cleanHome, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        if (isset($payload['sidebar_widgets']) && is_array($payload['sidebar_widgets'])) {
            $cleanSide = self::sanitizeSidebarWidgets($payload['sidebar_widgets']);
            self::setSetting('sidebar_widgets_draft_json', (string) json_encode($cleanSide, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        if (array_key_exists('custom_css', $payload)) {
            $css = str_ireplace('</style', '<\/style', substr((string) $payload['custom_css'], 0, 51200));
            self::setSetting('custom_css_draft', $css);
            $meta['has_css'] = true;
        }
        if (isset($payload['identity']) && is_array($payload['identity'])) {
            $idData = $payload['identity'];
            $cleanId = isset($meta['identity']) && is_array($meta['identity']) ? $meta['identity'] : [];
            if (array_key_exists('title', $idData)) {
                $cleanId['title'] = mb_substr(trim((string) $idData['title']), 0, 120);
            }
            if (array_key_exists('description', $idData)) {
                $cleanId['description'] = mb_substr(trim((string) $idData['description']), 0, 300);
            }
            if (array_key_exists('primary_color', $idData)) {
                $pc = trim((string) $idData['primary_color']);
                $cleanId['primary_color'] = preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $pc) ? strtolower($pc) : '';
            }
            if (array_key_exists('default_color_mode', $idData)) {
                $cm = trim((string) $idData['default_color_mode']);
                $cleanId['default_color_mode'] = in_array($cm, ['light', 'dark', 'auto'], true) ? $cm : 'auto';
            }
            if (array_key_exists('site_width_ratio', $idData)) {
                $wr = (int) $idData['site_width_ratio'];
                $cleanId['site_width_ratio'] = in_array($wr, self::WIDTH_RATIOS, true) ? $wr : 75;
            }
            $meta['identity'] = $cleanId;
        }

        self::setSetting('customizer_draft_meta', (string) json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $meta;
    }

    public static function publishCustomizerDraft(?array $payload = null, int $uid = 0): array
    {
        if (is_array($payload) && !empty($payload)) {
            self::saveCustomizerDraft($payload, $uid);
        }

        $draftHome = self::homeLayoutDraft();
        if (is_array($draftHome)) {
            self::saveHomeLayout($draftHome);
        }
        $draftSide = self::sidebarWidgetsDraft();
        if (is_array($draftSide)) {
            self::saveSidebarWidgets($draftSide);
        }

        $optPatch = [];
        $draftCss = self::customCssDraft();
        if ($draftCss !== null) {
            $optPatch['site_web_css'] = $draftCss;
        }

        $meta = self::customizerDraftMeta();
        if (!empty($meta['identity']) && is_array($meta['identity'])) {
            $id = $meta['identity'];
            if (isset($id['title']) && trim((string) $id['title']) !== '') {
                self::db()->query(
                    self::db()->update('table.options')
                        ->rows(['value' => (string) $id['title']])
                        ->where('name = ?', 'title')
                        ->where('user = ?', 0)
                );
            }
            if (array_key_exists('description', $id)) {
                self::db()->query(
                    self::db()->update('table.options')
                        ->rows(['value' => (string) $id['description']])
                        ->where('name = ?', 'description')
                        ->where('user = ?', 0)
                );
            }
            if (array_key_exists('primary_color', $id)) {
                $optPatch['primary_color'] = (string) $id['primary_color'];
            }
            if (array_key_exists('default_color_mode', $id)) {
                $optPatch['default_color_mode'] = (string) $id['default_color_mode'];
            }
            if (array_key_exists('site_width_ratio', $id)) {
                $optPatch['site_width_ratio'] = (int) $id['site_width_ratio'];
            }
        }

        if (!empty($optPatch)) {
            self::saveThemeOptions($optPatch);
        }

        self::discardCustomizerDraft();
        $finalHome = self::homeLayout(true);
        $finalSide = self::sidebarWidgets(true);
        return [
            'home_layout'     => $finalHome,
            'sidebar_widgets' => $finalSide,
            'home_count'      => count($finalHome),
            'sidebar_count'   => count($finalSide),
        ];
    }

    public static function discardCustomizerDraft(): void
    {
        self::setSetting('home_layout_draft_json', '');
        self::setSetting('sidebar_widgets_draft_json', '');
        self::setSetting('custom_css_draft', '');
        self::setSetting('customizer_draft_meta', '');
    }

    /* ---------------------------------------------------------------------
     * 日志
     * ------------------------------------------------------------------- */

    public static function log(string $action, string $target = '', string $detail = '', ?int $uid = null, ?string $username = null): void
    {
        try {
            if ($uid === null || $username === null) {
                $user = User::alloc();
                if ($user->hasLogin()) {
                    $uid = $uid ?? (int) $user->uid;
                    $username = $username ?? (string) $user->name;
                } else {
                    $uid = $uid ?? 0;
                    $username = $username ?? 'system';
                }
            }
            $request = \Typecho\Request::getInstance();
            $ua = substr((string) $request->getHeader('User-Agent', ''), 0, 255);
            self::db()->query(self::db()->insert('table.wi_logs')->rows([
                'uid'      => (int) $uid,
                'username' => substr((string) $username, 0, 64),
                'action'   => substr($action, 0, 64),
                'target'   => substr($target, 0, 128),
                'detail'   => substr($detail, 0, 255),
                'ip'       => substr($request->getIp(), 0, 45),
                'ua'       => $ua,
                'created'  => self::now(),
            ]));
        } catch (\Throwable $e) {
            error_log('[WiAdmin] log failed: ' . $e->getMessage());
        }
    }

    public static function logs(array $filters = [], int $page = 1, int $perPage = 30): array
    {
        $db = self::db();
        $apply = static function ($query) use ($filters) {
            if (!empty($filters['action'])) {
                $query->where('action = ?', $filters['action']);
            }
            if (!empty($filters['keyword'])) {
                $kw = '%' . $filters['keyword'] . '%';
                $query->where('(username LIKE ? OR target LIKE ? OR detail LIKE ? OR ip LIKE ?)', $kw, $kw, $kw, $kw);
            }
            return $query;
        };
        $totalRow = $db->fetchRow($apply($db->select('COUNT(*) AS c')->from('table.wi_logs')));
        $total = (int) ($totalRow['c'] ?? 0);
        $offset = max(0, ($page - 1) * $perPage);
        $rows = $db->fetchAll(
            $apply($db->select()->from('table.wi_logs'))->order('id', TypechoDb::SORT_DESC)->limit($perPage)->offset($offset)
        );
        return ['rows' => $rows ?: [], 'total' => $total];
    }

    public static function loginAttempts(array $filters = [], int $page = 1, int $perPage = 30): array
    {
        $db = self::db();
        $apply = static function ($query) use ($filters) {
            if (!empty($filters['keyword'])) {
                $kw = '%' . $filters['keyword'] . '%';
                $query->where('(username LIKE ? OR ip LIKE ?)', $kw, $kw);
            }
            return $query;
        };
        $totalRow = $db->fetchRow($apply($db->select('COUNT(*) AS c')->from('table.wi_login_attempts')));
        $total = (int) ($totalRow['c'] ?? 0);
        $offset = max(0, ($page - 1) * $perPage);
        $rows = $db->fetchAll(
            $apply($db->select()->from('table.wi_login_attempts'))->order('id', TypechoDb::SORT_DESC)->limit($perPage)->offset($offset)
        );
        return ['rows' => $rows ?: [], 'total' => $total];
    }

    public static function logActions(): array
    {
        try {
            $rows = self::db()->fetchAll(
                self::db()->select('action')->from('table.wi_logs')->group('action')->order('action', TypechoDb::SORT_ASC)
            );
            return array_column($rows ?: [], 'action');
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function purgeLogs(int $days): int
    {
        $days = max(1, $days);
        $cutoff = self::now() - $days * 86400;
        $db = self::db();
        $deleted = (int) $db->query($db->delete('table.wi_logs')->where('created < ?', $cutoff));
        $db->query($db->delete('table.wi_login_attempts')->where('created < ?', $cutoff));
        return $deleted;
    }

    public static function clearLoginAttempts(): void
    {
        $db = self::db();
        $db->query($db->delete('table.wi_login_attempts'));
    }

    public static function clearLocks(): void
    {
        $db = self::db();
        $db->query($db->delete('table.wi_settings')->where('name LIKE ?', 'lock_%'));
        self::$settingsCache = null;
        self::cacheFlush('wi_settings_all');
    }

    /* ---------------------------------------------------------------------
     * 登录安全
     * ------------------------------------------------------------------- */

    public static function isLocked(string $type, string $key): int
    {
        $settings = self::settings();
        $name = ($type === 'ip' ? 'lock_ip:' : 'lock_user:') . $key;
        $until = isset($settings[$name]) ? (int) $settings[$name] : 0;
        return $until > self::now() ? $until - self::now() : 0;
    }

    public static function recordLoginFailure(string $name, string $ip): void
    {
        $now = self::now();
        try {
            $db = self::db();
            $db->query($db->insert('table.wi_login_attempts')->rows([
                'username' => substr($name, 0, 64),
                'ip'       => substr($ip, 0, 45),
                'success'  => 0,
                'created'  => $now,
            ]));
            $settings = self::settings();
            if (empty($settings['login_protect'])) {
                return;
            }
            $window = max(60, (int) $settings['login_lock_minutes'] * 60);
            $max = max(1, (int) $settings['login_max_attempts']);
            $ipRow = $db->fetchRow(
                $db->select('COUNT(*) AS c')->from('table.wi_login_attempts')
                    ->where('ip = ?', $ip)->where('success = ?', 0)->where('created > ?', $now - $window)
            );
            $nameRow = $db->fetchRow(
                $db->select('COUNT(*) AS c')->from('table.wi_login_attempts')
                    ->where('username = ?', $name)->where('success = ?', 0)->where('created > ?', $now - $window)
            );
            if ((int) ($ipRow['c'] ?? 0) >= $max) {
                self::setSetting('lock_ip:' . $ip, (string) ($now + $window));
            }
            if ((int) ($nameRow['c'] ?? 0) >= $max) {
                self::setSetting('lock_user:' . $name, (string) ($now + $window));
            }
        } catch (\Throwable $e) {
            error_log('[WiAdmin] recordLoginFailure failed: ' . $e->getMessage());
        }
    }

    public static function recordLoginSuccess(int $uid, string $name, string $ip): void
    {
        try {
            $meta = self::userMeta($uid);
            $meta['last_login'] = self::now();
            $meta['last_ip'] = substr($ip, 0, 45);
            $meta['login_count'] = (int) $meta['login_count'] + 1;
            self::saveUserMeta($uid, $meta);

            $db = self::db();
            $db->query($db->delete('table.wi_login_attempts')->where('ip = ?', $ip));
            $db->query($db->delete('table.wi_login_attempts')->where('username = ?', $name));
            $db->query($db->delete('table.wi_settings')->where('name = ?', 'lock_ip:' . $ip));
            $db->query($db->delete('table.wi_settings')->where('name = ?', 'lock_user:' . $name));
            self::$settingsCache = null;
            self::cacheFlush('wi_settings_all');

            $db->query($db->insert('table.wi_login_attempts')->rows([
                'username' => substr($name, 0, 64),
                'ip'       => substr($ip, 0, 45),
                'success'  => 1,
                'created'  => self::now(),
            ]));
        } catch (\Throwable $e) {
            error_log('[WiAdmin] recordLoginSuccess failed: ' . $e->getMessage());
        }
    }

    /* ---------------------------------------------------------------------
     * 用户元数据 / 封禁
     * ------------------------------------------------------------------- */

    public static function userMeta(int $uid): array
    {
        $default = [
            'uid'          => $uid,
            'banned'       => 0,
            'banned_until' => 0,
            'ban_reason'   => '',
            'last_login'   => 0,
            'last_ip'      => '',
            'login_count'  => 0,
            'updated'      => 0,
        ];
        try {
            $row = self::db()->fetchRow(
                self::db()->select()->from('table.wi_user_meta')->where('uid = ?', $uid)->limit(1)
            );
        } catch (\Throwable $e) {
            $row = null;
        }
        if ($row) {
            $default = array_merge($default, $row);
            $default['uid'] = (int) $default['uid'];
            $default['banned'] = (int) $default['banned'];
            $default['banned_until'] = (int) $default['banned_until'];
            $default['last_login'] = (int) $default['last_login'];
            $default['login_count'] = (int) $default['login_count'];
            $default['updated'] = (int) $default['updated'];
        }
        return $default;
    }

    public static function saveUserMeta(int $uid, array $data): void
    {
        $db = self::db();
        $allowed = ['banned', 'banned_until', 'ban_reason', 'last_login', 'last_ip', 'login_count', 'updated'];
        $rows = [];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $data)) {
                $rows[$key] = $data[$key];
            }
        }
        $rows['updated'] = self::now();
        if (self::hasUserMeta($uid)) {
            $db->query($db->update('table.wi_user_meta')->rows($rows)->where('uid = ?', $uid));
        } else {
            $rows['uid'] = $uid;
            $db->query($db->insert('table.wi_user_meta')->rows($rows));
        }
    }

    public static function hasUserMeta(int $uid): bool
    {
        try {
            return !empty(self::db()->fetchRow(
                self::db()->select('uid')->from('table.wi_user_meta')->where('uid = ?', $uid)->limit(1)
            ));
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function isBanned(int $uid): array
    {
        $meta = self::userMeta($uid);
        if (!empty($meta['banned']) && (int) $meta['banned_until'] > 0 && (int) $meta['banned_until'] <= self::now()) {
            self::saveUserMeta($uid, ['banned' => 0, 'banned_until' => 0, 'ban_reason' => '']);
            $meta['banned'] = 0;
            $meta['banned_until'] = 0;
            $meta['ban_reason'] = '';
        }
        return $meta;
    }

    public static function banUser(int $uid, int $days, string $reason): void
    {
        $until = $days > 0 ? self::now() + $days * 86400 : 0;
        self::saveUserMeta($uid, [
            'banned'       => 1,
            'banned_until' => $until,
            'ban_reason'   => substr($reason, 0, 255),
        ]);
        // 改写 authCode 让已有会话立即失效
        try {
            $db = self::db();
            $db->query($db->update('table.users')->rows(['authCode' => bin2hex(random_bytes(16))])->where('uid = ?', $uid));
        } catch (\Throwable $e) {
            error_log('[WiAdmin] ban kick session failed: ' . $e->getMessage());
        }
    }

    public static function unbanUser(int $uid): void
    {
        self::saveUserMeta($uid, ['banned' => 0, 'banned_until' => 0, 'ban_reason' => '']);
    }

    public static function administratorCount(): int
    {
        $row = self::db()->fetchRow(
            self::db()->select('COUNT(*) AS c')->from('table.users')->where('group = ?', 'administrator')
        );
        return (int) ($row['c'] ?? 0);
    }

    public static function kickUser(int $uid): void
    {
        $db = self::db();
        $db->query($db->update('table.users')->rows(['authCode' => bin2hex(random_bytes(16))])->where('uid = ?', $uid));
    }

    /* ---------------------------------------------------------------------
     * 弹窗
     * ------------------------------------------------------------------- */

    public static function popups(bool $enabledOnly = false): array
    {
        if ($enabledOnly) {
            if (self::$enabledPopupsCache !== null) {
                return self::$enabledPopupsCache;
            }
            $cached = self::cacheGet('wi_popups_enabled');
            if (is_array($cached)) {
                return self::$enabledPopupsCache = $cached;
            }
        }
        try {
            $select = self::db()->select()->from('table.wi_popups');
            if ($enabledOnly) {
                $select->where('enabled = ?', 1);
            }
            $rows = self::db()->fetchAll($select->order('priority', TypechoDb::SORT_DESC)->order('id', TypechoDb::SORT_DESC)) ?: [];
            if ($enabledOnly) {
                self::$enabledPopupsCache = $rows;
                self::cacheSet('wi_popups_enabled', $rows, 3600);
            }
            return $rows;
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function popup(int $id): ?array
    {
        try {
            $row = self::db()->fetchRow(
                self::db()->select()->from('table.wi_popups')->where('id = ?', $id)->limit(1)
            );
            return $row ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function savePopup(array $data, int $id = 0): int
    {
        $db = self::db();
        $now = self::now();
        self::$enabledPopupsCache = null;
        if ($id > 0) {
            $data['updated'] = $now;
            $db->query($db->update('table.wi_popups')->rows($data)->where('id = ?', $id));
            self::cacheFlush('wi_popups_enabled');
            self::cacheFlush('site_front_bundle_');
            return $id;
        }
        $data['created'] = $now;
        $data['updated'] = $now;
        $newId = (int) $db->query($db->insert('table.wi_popups')->rows($data));
        self::cacheFlush('wi_popups_enabled');
        self::cacheFlush('site_front_bundle_');
        return $newId;
    }

    public static function deletePopup(int $id): void
    {
        $db = self::db();
        self::$enabledPopupsCache = null;
        $db->query($db->delete('table.wi_popups')->where('id = ?', $id));
        self::cacheFlush('wi_popups_enabled');
        self::cacheFlush('site_front_bundle_');
    }

    /**
     * 按上下文选取需要展示的弹窗（只取优先级最高的一个）
     */
    public static function popupForContext(string $type, string $slug, bool $loggedIn): ?array
    {
        if ((string) self::setting('popup_enabled', '1') !== '1') {
            return null;
        }
        $now = self::now();
        foreach (self::popups(true) as $popup) {
            $audience = $popup['audience'] ?: 'all';
            if ($audience === 'guest' && $loggedIn) {
                continue;
            }
            if ($audience === 'logged' && !$loggedIn) {
                continue;
            }
            $start = (int) $popup['start_at'];
            $end = (int) $popup['end_at'];
            if ($start > 0 && $start > $now) {
                continue;
            }
            if ($end > 0 && $end < $now) {
                continue;
            }
            $pages = array_filter(array_map('trim', explode(',', (string) $popup['pages'])));
            $custom = array_filter(array_map('trim', explode(',', (string) $popup['custom_pages'])));
            $match = in_array('all', $pages, true) || in_array($type, $pages, true);
            if (!$match && $slug !== '' && in_array($slug, $custom, true)) {
                $match = true;
            }
            if ($match) {
                return $popup;
            }
        }
        return null;
    }

    /* ---------------------------------------------------------------------
     * 菜单（支持 5 个位置：main / footer / footer_about / mobile_bar / rollbar）
     * ------------------------------------------------------------------- */

    public static function normalizeMenuLocation(string $location): string
    {
        $loc = strtolower(trim($location));
        return in_array($loc, self::MENU_LOCATIONS, true) ? $loc : 'main';
    }

    public static function menus(?string $location = null, bool $enabledOnly = false): array
    {
        try {
            $select = self::db()->select()->from('table.wi_menus');
            if ($location !== null) {
                $select->where('location = ?', self::normalizeMenuLocation($location));
            }
            if ($enabledOnly) {
                $select->where('enabled = ?', 1);
            }
            return self::db()->fetchAll($select->order('sort', TypechoDb::SORT_ASC)->order('id', TypechoDb::SORT_ASC)) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function menu(int $id): ?array
    {
        try {
            $row = self::db()->fetchRow(
                self::db()->select()->from('table.wi_menus')->where('id = ?', $id)->limit(1)
            );
            return $row ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function saveMenu(array $data, int $id = 0): int
    {
        self::ensureTables();
        $db = self::db();
        $now = self::now();
        if (isset($data['location'])) {
            $data['location'] = self::normalizeMenuLocation((string) $data['location']);
        }
        if ($id > 0) {
            $data['updated'] = $now;
            $db->query($db->update('table.wi_menus')->rows($data)->where('id = ?', $id));
            self::cacheFlush('menu_');
            return $id;
        }
        $data['created'] = $now;
        $data['updated'] = $now;
        $newId = (int) $db->query($db->insert('table.wi_menus')->rows($data));
        self::cacheFlush('menu_');
        return $newId;
    }

    public static function deleteMenu(int $id): void
    {
        $db = self::db();
        $menu = self::menu($id);
        $newParentId = $menu ? (int) $menu['parent_id'] : 0;
        if ($newParentId === $id) {
            $newParentId = 0;
        }
        $db->query($db->delete('table.wi_menus')->where('id = ?', $id));
        // 删除父级时将子项挂到原 parent_id，避免孤儿节点
        $db->query($db->update('table.wi_menus')->rows([
            'parent_id' => $newParentId,
            'updated'   => self::now(),
        ])->where('parent_id = ?', $id));
        self::cacheFlush('menu_');
    }

    public static function sortMenus(array $order): void
    {
        $db = self::db();
        foreach ($order as $id => $sort) {
            $db->query($db->update('table.wi_menus')->rows(['sort' => (int) $sort, 'updated' => self::now()])->where('id = ?', (int) $id));
        }
        self::cacheFlush('menu_');
    }

    /**
     * 批量保存菜单树结构（同位置校验、防环、最大深度 <= 3、支持行内字段更新）
     *
     * @param string $location main|footer
     * @param array  $nodes    每项含 id, parent_id, sort 及可选 title, url, icon, target, visibility, enabled
     * @return array
     */
    public static function saveMenuStructure(string $location, array $nodes): array
    {
        self::ensureTables();
        $location = self::normalizeMenuLocation($location);
        $existingRows = self::menus($location, false);
        $existingById = [];
        foreach ($existingRows as $row) {
            $existingById[(int) $row['id']] = $row;
        }

        $normalized = [];
        $parentMap = [];
        $sortIndex = 0;
        foreach ($nodes as $node) {
            if (!is_array($node)) {
                continue;
            }
            $id = (int) ($node['id'] ?? 0);
            if ($id <= 0 || !isset($existingById[$id])) {
                throw new \InvalidArgumentException('菜单项 #' . $id . ' 不存在或不属于当前位置。');
            }
            $parentId = max(0, (int) ($node['parent_id'] ?? 0));
            if ($parentId === $id) {
                throw new \InvalidArgumentException('菜单不能作为自己的父级。');
            }
            if ($parentId > 0 && !isset($existingById[$parentId])) {
                throw new \InvalidArgumentException('父级菜单 #' . $parentId . ' 不存在或不在同一位置。');
            }
            $sort = array_key_exists('sort', $node) ? (int) $node['sort'] : ($sortIndex * 10);
            $sortIndex++;

            $parentMap[$id] = $parentId;
            $normalized[$id] = [
                'id'        => $id,
                'parent_id' => $parentId,
                'sort'      => $sort,
                'raw'       => $node,
            ];
        }

        // 未出现在本次提交中的同位置菜单沿用原 parent_id，参与无环与深度校验
        foreach ($existingById as $id => $row) {
            if (!array_key_exists($id, $parentMap)) {
                $parentMap[$id] = (int) $row['parent_id'];
            }
        }

        // 环路检测 + 最大 3 级深度校验
        foreach (array_keys($normalized) as $id) {
            $depth = 1;
            $curr = $id;
            $seen = [$id => true];
            while (!empty($parentMap[$curr])) {
                $parent = (int) $parentMap[$curr];
                if (isset($seen[$parent])) {
                    throw new \InvalidArgumentException('检测到菜单父子循环引用，请调整层级后再保存。');
                }
                $seen[$parent] = true;
                $depth++;
                if ($depth > 3) {
                    throw new \InvalidArgumentException('菜单层级最多支持 3 级，请将超深节点向左移出。');
                }
                $curr = $parent;
            }
        }

        $db = self::db();
        $now = self::now();
        $updated = 0;

        $db->query('START TRANSACTION');
        try {
            foreach ($normalized as $item) {
                $row = [
                    'parent_id' => $item['parent_id'],
                    'sort'      => $item['sort'],
                    'updated'   => $now,
                ];
                $raw = $item['raw'];
                if (array_key_exists('title', $raw)) {
                    $title = trim((string) $raw['title']);
                    if ($title !== '') {
                        $row['title'] = mb_substr($title, 0, 60);
                    }
                }
                if (array_key_exists('url', $raw)) {
                    $row['url'] = mb_substr(trim((string) $raw['url']), 0, 255);
                }
                if (array_key_exists('icon', $raw)) {
                    $row['icon'] = mb_substr(trim((string) $raw['icon']), 0, 40);
                }
                if (array_key_exists('badge', $raw)) {
                    $row['badge'] = mb_substr(trim((string) $raw['badge']), 0, 24);
                }
                if (array_key_exists('badge_color', $raw)) {
                    $bc = trim((string) $raw['badge_color']);
                    if ($bc === '' || in_array($bc, ['primary', 'danger', 'success', 'warning', 'info'], true) || preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $bc)) {
                        $row['badge_color'] = $bc;
                    }
                }
                if (array_key_exists('target', $raw)) {
                    $row['target'] = $raw['target'] === '_blank' ? '_blank' : '_self';
                }
                if (array_key_exists('visibility', $raw) && in_array($raw['visibility'], ['all', 'guest', 'logged'], true)) {
                    $row['visibility'] = $raw['visibility'];
                }
                if (array_key_exists('enabled', $raw)) {
                    $row['enabled'] = !empty($raw['enabled']) ? 1 : 0;
                }

                $db->query($db->update('table.wi_menus')->rows($row)->where('id = ?', $item['id'])->where('location = ?', $location));
                $updated++;
            }
            $db->query('COMMIT');
        } catch (\Throwable $e) {
            $db->query('ROLLBACK');
            throw $e;
        }

        self::cacheFlush('menu_');
        return ['updated' => $updated];
    }

    /**
     * 一键导入默认菜单（主导航：首页 + 过滤未分类的分类树 + 友链 + 关于；页脚：常用站点链接）
     */
    public static function importDefaultMenus(string $location = 'main'): int
    {
        self::ensureTables();
        $location = self::normalizeMenuLocation($location);
        $db = self::db();
        $existing = self::menus($location, false);
        $maxSort = 0;
        $hasKey = [];
        foreach ($existing as $item) {
            $maxSort = max($maxSort, (int) $item['sort']);
            $sig = $item['type'] . ':' . (int) $item['target_id'] . ':' . trim((string) $item['url']);
            $hasKey[$sig] = (int) $item['id'];
        }
        $nextSort = $maxSort + 10;
        $inserted = 0;

        $addItem = static function (array $data) use ($location, &$nextSort, &$inserted, &$hasKey) {
            $sig = ($data['type'] ?? 'custom') . ':' . (int) ($data['target_id'] ?? 0) . ':' . trim((string) ($data['url'] ?? ''));
            if (isset($hasKey[$sig])) {
                return $hasKey[$sig];
            }
            $row = array_merge([
                'location'   => $location,
                'parent_id'  => 0,
                'sort'       => $nextSort,
                'title'      => '',
                'type'       => 'custom',
                'target_id'  => 0,
                'url'        => '',
                'icon'       => '',
                'target'     => '_self',
                'visibility' => 'all',
                'enabled'    => 1,
            ], $data);
            $nextSort += 10;
            $id = self::saveMenu($row);
            if ($id > 0) {
                $hasKey[$sig] = $id;
                $inserted++;
            }
            return $id;
        };

        $pages = $db->fetchAll(
            $db->select('cid', 'title', 'slug')->from('table.contents')
                ->where('type = ?', 'page')->where('status = ?', 'publish')
        ) ?: [];
        $pageBySlug = [];
        foreach ($pages as $page) {
            $pageBySlug[strtolower((string) $page['slug'])] = $page;
        }

        if ($location === 'footer_about') {
            if (isset($pageBySlug['about'])) {
                $addItem(['title' => $pageBySlug['about']['title'], 'type' => 'page', 'target_id' => (int) $pageBySlug['about']['cid'], 'icon' => 'svg:user']);
            } else {
                $addItem(['title' => '关于本站', 'type' => 'custom', 'url' => '/about.html', 'icon' => 'svg:user']);
            }
            if (isset($pageBySlug['privacy-policy'])) {
                $addItem(['title' => $pageBySlug['privacy-policy']['title'], 'type' => 'page', 'target_id' => (int) $pageBySlug['privacy-policy']['cid'], 'icon' => 'svg:shield']);
            } else {
                $addItem(['title' => '隐私政策', 'type' => 'custom', 'url' => '/privacy-policy.html', 'icon' => 'svg:shield']);
            }
            $addItem(['title' => '友情链接', 'type' => 'custom', 'url' => '/links.html', 'icon' => 'svg:link']);
            self::cacheFlush('menu_');
            return $inserted;
        }

        if ($location === 'mobile_bar') {
            $addItem(['title' => '首页', 'type' => 'home', 'icon' => 'svg:home']);
            $addItem(['title' => '归档', 'type' => 'func', 'url' => '/archives.html', 'icon' => 'svg:archive']);
            $addItem(['title' => '标签', 'type' => 'func', 'url' => '/tags.html', 'icon' => 'svg:tag']);
            $addItem(['title' => '友链', 'type' => 'func', 'url' => '/links.html', 'icon' => 'svg:link']);
            self::cacheFlush('menu_');
            return $inserted;
        }

        if ($location === 'rollbar') {
            $addItem(['title' => '首页', 'type' => 'home', 'icon' => 'svg:home']);
            $addItem(['title' => '归档', 'type' => 'func', 'url' => '/archives.html', 'icon' => 'svg:archive']);
            $addItem(['title' => '友链', 'type' => 'func', 'url' => '/links.html', 'icon' => 'svg:link']);
            $addItem(['title' => 'RSS', 'type' => 'func', 'url' => '/feed/', 'icon' => 'svg:rss', 'target' => '_blank']);
            self::cacheFlush('menu_');
            return $inserted;
        }

        if ($location === 'footer') {
            $addItem(['title' => '首页', 'type' => 'home', 'icon' => 'svg:home']);
            if (isset($pageBySlug['links'])) {
                $addItem(['title' => $pageBySlug['links']['title'], 'type' => 'page', 'target_id' => (int) $pageBySlug['links']['cid'], 'icon' => 'svg:link']);
            } elseif (isset($pageBySlug['friends'])) {
                $addItem(['title' => $pageBySlug['friends']['title'], 'type' => 'page', 'target_id' => (int) $pageBySlug['friends']['cid'], 'icon' => 'svg:link']);
            }
            if (isset($pageBySlug['about'])) {
                $addItem(['title' => $pageBySlug['about']['title'], 'type' => 'page', 'target_id' => (int) $pageBySlug['about']['cid'], 'icon' => 'svg:user']);
            }
            if (isset($pageBySlug['status'])) {
                $addItem(['title' => $pageBySlug['status']['title'], 'type' => 'page', 'target_id' => (int) $pageBySlug['status']['cid'], 'icon' => 'svg:activity']);
            }
            $addItem(['title' => '站点地图', 'type' => 'custom', 'url' => '/sitemap.xml', 'icon' => 'svg:layers', 'target' => '_blank']);
            $addItem(['title' => 'RSS 订阅', 'type' => 'custom', 'url' => '/feed/', 'icon' => 'svg:rss', 'target' => '_blank']);
            self::cacheFlush('menu_');
            return $inserted;
        }

        // 主导航：1. 首页
        $addItem(['title' => '首页', 'type' => 'home', 'icon' => 'svg:home']);

        // 2. 过滤未分类后的分类树（支持 3 级）
        $categories = $db->fetchAll(
            $db->select('mid', 'name', 'slug', 'parent', 'order')->from('table.metas')
                ->where('type = ?', 'category')
                ->order('order', TypechoDb::SORT_ASC)
                ->order('mid', TypechoDb::SORT_ASC)
        ) ?: [];
        $catMeta = self::categoryMetaMap();
        $catsByParent = [];
        foreach ($categories as $cat) {
            $slug = strtolower(trim((string) $cat['slug']));
            $name = trim((string) $cat['name']);
            $mid = (int) $cat['mid'];
            if ($slug === 'default' || $name === '未分类' || !empty($catMeta[$mid]['nav_hidden'])) {
                continue;
            }
            $catsByParent[(int) $cat['parent']][] = $cat;
        }
        $importCatLevel = null;
        $importCatLevel = static function (int $catParentId, int $menuParentId, int $depth) use (&$importCatLevel, $catsByParent, $catMeta, $addItem) {
            if ($depth > 3 || empty($catsByParent[$catParentId])) {
                return;
            }
            foreach ($catsByParent[$catParentId] as $cat) {
                $mid = (int) $cat['mid'];
                $icon = trim((string) ($catMeta[$mid]['icon'] ?? ''));
                if ($icon === '') {
                    $icon = $depth === 1 ? 'svg:folder' : 'svg:tag';
                }
                $newMenuId = $addItem([
                    'parent_id' => $menuParentId,
                    'title'     => mb_substr((string) $cat['name'], 0, 60),
                    'type'      => 'category',
                    'target_id' => $mid,
                    'icon'      => $icon,
                ]);
                if ($newMenuId > 0 && $depth < 3) {
                    $importCatLevel($mid, $newMenuId, $depth + 1);
                }
            }
        };
        $importCatLevel(0, 0, 1);

        // 3. 友链
        if (isset($pageBySlug['links'])) {
            $addItem(['title' => $pageBySlug['links']['title'], 'type' => 'page', 'target_id' => (int) $pageBySlug['links']['cid'], 'icon' => 'svg:link']);
        } elseif (isset($pageBySlug['friends'])) {
            $addItem(['title' => $pageBySlug['friends']['title'], 'type' => 'page', 'target_id' => (int) $pageBySlug['friends']['cid'], 'icon' => 'svg:link']);
        } else {
            $addItem(['title' => '友链', 'type' => 'custom', 'url' => '/links.html', 'icon' => 'svg:link']);
        }

        // 4. 关于
        if (isset($pageBySlug['about'])) {
            $addItem(['title' => $pageBySlug['about']['title'], 'type' => 'page', 'target_id' => (int) $pageBySlug['about']['cid'], 'icon' => 'svg:user']);
        } else {
            $addItem(['title' => '关于', 'type' => 'custom', 'url' => '/about.html', 'icon' => 'svg:user']);
        }

        self::cacheFlush('menu_');
        return $inserted;
    }

    /**
     * 清空指定位置的全部菜单项
     */
    public static function clearMenusByLocation(string $location): int
    {
        $location = self::normalizeMenuLocation($location);
        $db = self::db();
        $deleted = (int) $db->query($db->delete('table.wi_menus')->where('location = ?', $location));
        self::cacheFlush('menu_');
        return $deleted;
    }

    /**
     * 前台菜单树（支持 5 个位置、最多 3 级递归、防环路、可见性过滤、badge 字段与按需缓存）
     */
    public static function menuTree(string $location, bool $loggedIn): array
    {
        $loc = self::normalizeMenuLocation($location);
        $cacheKey = 'menu_tree_' . $loc . '_' . ($loggedIn ? '1' : '0');
        if (isset(self::$menuTreeCache[$cacheKey])) {
            return self::$menuTreeCache[$cacheKey];
        }

        $useCache = true;
        try {
            $opts = self::themeOptions();
            if (array_key_exists('opt_menu_cache', $opts)) {
                $useCache = !empty($opts['opt_menu_cache']);
            }
        } catch (\Throwable $e) {
        }

        if ($useCache) {
            $cached = self::cacheGet($cacheKey);
            if (is_array($cached)) {
                return self::$menuTreeCache[$cacheKey] = $cached;
            }
        }

        $items = self::menus($loc, true);
        if (empty($items)) {
            self::$menuTreeCache[$cacheKey] = [];
            if ($useCache) {
                self::cacheSet($cacheKey, [], 3600);
            }
            return [];
        }

        // 批量预取 category / tag / page / post / series 目标记录，彻底消除 menuUrl() N+1 查询
        $catIds = [];
        $tagIds = [];
        $contentIds = [];
        $seriesIds = [];
        $byParent = [];
        foreach ($items as $item) {
            $vis = $item['visibility'] ?: 'all';
            if ($vis === 'guest' && $loggedIn) {
                continue;
            }
            if ($vis === 'logged' && !$loggedIn) {
                continue;
            }
            $tid = (int) ($item['target_id'] ?? 0);
            if ($tid > 0) {
                if ($item['type'] === 'category') {
                    $catIds[$tid] = $tid;
                } elseif ($item['type'] === 'tag') {
                    $tagIds[$tid] = $tid;
                } elseif ($item['type'] === 'page' || $item['type'] === 'post') {
                    $contentIds[$tid] = $tid;
                } elseif ($item['type'] === 'series') {
                    $seriesIds[$tid] = $tid;
                }
            }
            $byParent[(int) $item['parent_id']][] = $item;
        }

        $catRows = [];
        if (!empty($catIds)) {
            try {
                $rows = self::db()->fetchAll(
                    self::db()->select('mid', 'slug')->from('table.metas')
                        ->where('type = ?', 'category')
                        ->where('mid IN ?', array_values($catIds))
                ) ?: [];
                foreach ($rows as $r) {
                    $catRows[(int) $r['mid']] = $r;
                }
            } catch (\Throwable $e) {
            }
        }

        $tagRows = [];
        if (!empty($tagIds)) {
            try {
                $rows = self::db()->fetchAll(
                    self::db()->select('mid', 'slug')->from('table.metas')
                        ->where('type = ?', 'tag')
                        ->where('mid IN ?', array_values($tagIds))
                ) ?: [];
                foreach ($rows as $r) {
                    $tagRows[(int) $r['mid']] = $r;
                }
            } catch (\Throwable $e) {
            }
        }

        $contentRows = [];
        if (!empty($contentIds)) {
            try {
                $rows = self::db()->fetchAll(
                    self::db()->select()->from('table.contents')
                        ->where('cid IN ?', array_values($contentIds))
                ) ?: [];
                foreach ($rows as $r) {
                    $contentRows[(int) $r['cid']] = $r;
                }
            } catch (\Throwable $e) {
            }
        }

        $seriesFirstPost = [];
        if (!empty($seriesIds)) {
            foreach (array_values($seriesIds) as $sid) {
                $sPosts = self::seriesPosts((int) $sid);
                if (!empty($sPosts)) {
                    $seriesFirstPost[(int) $sid] = $sPosts[0];
                }
            }
        }

        $options = Options::alloc();
        $resolveUrl = static function (array $item) use ($options, $catRows, $tagRows, $contentRows, $seriesFirstPost): string {
            try {
                $tid = (int) ($item['target_id'] ?? 0);
                switch ($item['type']) {
                    case 'home':
                        return (string) $options->siteUrl;
                    case 'category':
                        return isset($catRows[$tid])
                            ? (string) Router::url('category', ['slug' => $catRows[$tid]['slug']])
                            : '#';
                    case 'tag':
                        return isset($tagRows[$tid])
                            ? (string) Router::url('tag', ['slug' => $tagRows[$tid]['slug']])
                            : '#';
                    case 'page':
                        return (isset($contentRows[$tid]) && $contentRows[$tid]['type'] === 'page')
                            ? (string) Router::url('page', $contentRows[$tid])
                            : '#';
                    case 'post':
                        return (isset($contentRows[$tid]) && $contentRows[$tid]['type'] === 'post')
                            ? (string) Router::url('post', $contentRows[$tid])
                            : '#';
                    case 'series':
                        if (isset($seriesFirstPost[$tid])) {
                            return (string) Router::url('post', $seriesFirstPost[$tid]);
                        }
                        $u = trim((string) ($item['url'] ?? ''));
                        return $u !== '' ? (string) Common::safeUrl($u) : '#';
                    case 'func':
                    default:
                        $url = trim((string) ($item['url'] ?? ''));
                        if ($url === '' || $url === '#') {
                            return '#';
                        }
                        if (strpos($url, '/') === 0 && strpos($url, '//') !== 0) {
                            return Common::url(ltrim($url, '/'), (string) $options->siteUrl);
                        }
                        return (string) Common::safeUrl($url);
                }
            } catch (\Throwable $e) {
                return '#';
            }
        };

        $build = null;
        $build = static function (int $parentId, int $depth, array $visited) use (&$build, $byParent, $resolveUrl): array {
            if ($depth > 3 || empty($byParent[$parentId])) {
                return [];
            }
            $nodes = [];
            foreach ($byParent[$parentId] as $item) {
                $id = (int) $item['id'];
                if (isset($visited[$id])) {
                    continue;
                }
                $nextVisited = $visited;
                $nextVisited[$id] = true;
                $item['url'] = $resolveUrl($item);
                $item['badge'] = (string) ($item['badge'] ?? '');
                $item['badge_color'] = (string) ($item['badge_color'] ?? '');
                $item['depth'] = $depth;
                $item['children'] = $depth < 3 ? $build($id, $depth + 1, $nextVisited) : [];
                $nodes[] = $item;
            }
            return $nodes;
        };

        $tree = $build(0, 1, []);
        self::$menuTreeCache[$cacheKey] = $tree;
        if ($useCache) {
            self::cacheSet($cacheKey, $tree, 3600);
        }
        return $tree;
    }

    public static function menuUrl(array $item): string
    {
        $options = Options::alloc();
        try {
            switch ($item['type']) {
                case 'home':
                    return (string) $options->siteUrl;
                case 'category':
                    $row = self::db()->fetchRow(
                        self::db()->select('mid', 'slug')->from('table.metas')
                            ->where('mid = ?', (int) $item['target_id'])->where('type = ?', 'category')->limit(1)
                    );
                    return $row ? (string) Router::url('category', ['slug' => $row['slug']]) : '#';
                case 'tag':
                    $row = self::db()->fetchRow(
                        self::db()->select('mid', 'slug')->from('table.metas')
                            ->where('mid = ?', (int) $item['target_id'])->where('type = ?', 'tag')->limit(1)
                    );
                    return $row ? (string) Router::url('tag', ['slug' => $row['slug']]) : '#';
                case 'page':
                    $row = self::db()->fetchRow(
                        self::db()->select()->from('table.contents')
                            ->where('cid = ?', (int) $item['target_id'])->where('type = ?', 'page')->limit(1)
                    );
                    return $row ? (string) Router::url('page', $row) : '#';
                case 'post':
                    $row = self::db()->fetchRow(
                        self::db()->select()->from('table.contents')
                            ->where('cid = ?', (int) $item['target_id'])->where('type = ?', 'post')->limit(1)
                    );
                    return $row ? (string) Router::url('post', $row) : '#';
                case 'series':
                    $sPosts = self::seriesPosts((int) $item['target_id']);
                    if (!empty($sPosts)) {
                        return (string) Router::url('post', $sPosts[0]);
                    }
                    $su = trim((string) ($item['url'] ?? ''));
                    return $su !== '' ? (string) Common::safeUrl($su) : '#';
                case 'func':
                default:
                    $url = trim((string) ($item['url'] ?? ''));
                    if ($url === '' || $url === '#') {
                        return '#';
                    }
                    if (strpos($url, '/') === 0 && strpos($url, '//') !== 0) {
                        return Common::url(ltrim($url, '/'), (string) $options->siteUrl);
                    }
                    return (string) Common::safeUrl($url);
            }
        } catch (\Throwable $e) {
            return '#';
        }
    }

    /* ---------------------------------------------------------------------
     * 分类增强
     * ------------------------------------------------------------------- */

    public static function categoryMeta(int $mid): array
    {
        $default = ['mid' => $mid, 'cover' => '', 'icon' => '', 'color' => '', 'seo_title' => '', 'seo_desc' => '', 'nav_hidden' => 0, 'updated' => 0];
        $map = self::categoryMetaMap();
        if (isset($map[$mid])) {
            return array_merge($default, $map[$mid]);
        }
        return $default;
    }

    /**
     * 全部分类增强数据，按 mid 索引（静态 L1 + 共享内存 L2 缓存 300s）
     */
    public static function categoryMetaMap(bool $fresh = false): array
    {
        if (!$fresh && self::$categoryMetaMapCache !== null) {
            return self::$categoryMetaMapCache;
        }
        if (!$fresh) {
            $cached = self::cacheGet('wi_cat_meta_map');
            if (is_array($cached)) {
                return self::$categoryMetaMapCache = $cached;
            }
        }
        $map = [];
        try {
            $rows = self::db()->fetchAll(self::db()->select()->from('table.wi_category_meta')) ?: [];
            foreach ($rows as $row) {
                $map[(int) $row['mid']] = [
                    'mid' => (int) $row['mid'],
                    'cover' => (string) $row['cover'],
                    'icon' => (string) $row['icon'],
                    'color' => (string) $row['color'],
                    'seo_title' => (string) $row['seo_title'],
                    'seo_desc' => (string) $row['seo_desc'],
                    'nav_hidden' => (int) $row['nav_hidden'],
                    'updated' => (int) $row['updated'],
                ];
            }
            self::cacheSet('wi_cat_meta_map', $map, 3600);
        } catch (\Throwable $e) {
            return [];
        }
        return self::$categoryMetaMapCache = $map;
    }

    public static function saveCategoryMeta(int $mid, array $data): void
    {
        $db = self::db();
        $allowed = ['cover', 'icon', 'color', 'seo_title', 'seo_desc', 'nav_hidden'];
        $rows = [];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $data)) {
                $rows[$key] = $data[$key];
            }
        }
        $rows['updated'] = self::now();
        if (!empty(self::db()->fetchRow(self::db()->select('mid')->from('table.wi_category_meta')->where('mid = ?', $mid)->limit(1)))) {
            $db->query($db->update('table.wi_category_meta')->rows($rows)->where('mid = ?', $mid));
        } else {
            $rows['mid'] = $mid;
            $db->query($db->insert('table.wi_category_meta')->rows($rows));
        }
        self::$categoryMetaMapCache = null;
        self::cacheFlush('wi_cat_meta_map');
        self::cacheFlush('site_cat_tree');
        self::cacheFlush('site_front_bundle_');
    }

    /* ---------------------------------------------------------------------
     * 备份与配置
     * ------------------------------------------------------------------- */

    public static function backupDir(): string
    {
        return __TYPECHO_ROOT_DIR__ . '/usr/uploads/wi-backups';
    }

    public static function listBackups(): array
    {
        $dir = self::backupDir();
        $list = [];
        if (is_dir($dir)) {
            foreach ((array) glob($dir . '/wi-backup-*.php') as $file) {
                if (is_file($file)) {
                    $list[] = [
                        'name' => basename($file),
                        'size' => filesize($file),
                        'time' => filemtime($file),
                    ];
                }
            }
        }
        usort($list, function ($a, $b) {
            return $b['time'] <=> $a['time'];
        });
        return $list;
    }

    public static function createBackup(): array
    {
        $db = self::db();
        $adapter = $db->getAdapterName();
        $link = null;
        $pdo = null;
        if ($adapter === 'Mysqli') {
            if (!function_exists('mysqli_init')) {
                return ['ok' => false, 'message' => '服务器未启用 mysqli 扩展，请使用数据库管理工具备份数据库。'];
            }
            /** @var \mysqli $link */
            $link = $db->selectDb(TypechoDb::READ);
        } elseif ($adapter === 'Pdo_Mysql') {
            if (!class_exists('\\PDO')) {
                return ['ok' => false, 'message' => '服务器未启用 PDO 扩展，请使用数据库管理工具备份数据库。'];
            }
            /** @var \PDO $pdo */
            $pdo = $db->selectDb(TypechoDb::READ);
        } else {
            return ['ok' => false, 'message' => '当前数据库适配器（' . $adapter . '）暂不支持在线备份，请使用数据库管理工具备份数据库。'];
        }
        $dir = self::backupDir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            return ['ok' => false, 'message' => '无法创建备份目录：' . $dir];
        }
        $name = 'wi-backup-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.php';
        $path = $dir . '/' . $name;
        $fh = @fopen($path, 'w');
        if (!$fh) {
            return ['ok' => false, 'message' => '无法写入备份文件，请检查 usr/uploads 权限。'];
        }

        try {
            $tables = [];
            if ($link) {
                $res = $link->query('SHOW TABLES');
                while ($res && ($row = $res->fetch_row())) {
                    $tables[] = $row[0];
                }
                if ($res) {
                    $res->free();
                }
            } else {
                foreach ($pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_NUM) as $row) {
                    $tables[] = $row[0];
                }
            }

            fwrite($fh, "<?php exit; ?>\n");
            fwrite($fh, "-- WiBlog database backup\n-- Generated: " . date('c') . "\n");
            fwrite($fh, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

            foreach ($tables as $table) {
                $safeTable = str_replace('`', '``', $table);
                if ($link) {
                    $createRes = $link->query("SHOW CREATE TABLE `{$safeTable}`");
                    $createRow = $createRes ? $createRes->fetch_row() : null;
                    if ($createRes) {
                        $createRes->free();
                    }
                } else {
                    $createRes = $pdo->query("SHOW CREATE TABLE `{$safeTable}`");
                    $createRow = $createRes ? $createRes->fetch(\PDO::FETCH_NUM) : null;
                    if ($createRes) {
                        $createRes->closeCursor();
                    }
                }
                if (!$createRow) {
                    continue;
                }
                fwrite($fh, "DROP TABLE IF EXISTS `{$safeTable}`;\n" . $createRow[1] . ";\n\n");

                $batch = [];
                $count = 0;
                $writeRow = function (array $row) use (&$batch, &$count, $fh, $safeTable, $link, $pdo) {
                    $values = [];
                    foreach ($row as $value) {
                        if ($value === null) {
                            $values[] = 'NULL';
                        } elseif ($link) {
                            $values[] = "'" . $link->real_escape_string((string) $value) . "'";
                        } else {
                            $values[] = $pdo->quote((string) $value);
                        }
                    }
                    $batch[] = '(' . implode(',', $values) . ')';
                    $count++;
                    if (count($batch) >= 100) {
                        fwrite($fh, "INSERT INTO `{$safeTable}` VALUES\n" . implode(",\n", $batch) . ";\n");
                        $batch = [];
                    }
                };

                if ($link) {
                    $selectRes = $link->query("SELECT * FROM `{$safeTable}`", MYSQLI_USE_RESULT);
                    if (!$selectRes) {
                        continue;
                    }
                    while ($row = $selectRes->fetch_row()) {
                        $writeRow($row);
                    }
                    $selectRes->free();
                } else {
                    $selectRes = $pdo->query("SELECT * FROM `{$safeTable}`");
                    if (!$selectRes) {
                        continue;
                    }
                    while ($row = $selectRes->fetch(\PDO::FETCH_NUM)) {
                        $writeRow($row);
                    }
                    $selectRes->closeCursor();
                }
                if (!empty($batch)) {
                    fwrite($fh, "INSERT INTO `{$safeTable}` VALUES\n" . implode(",\n", $batch) . ";\n");
                }
                fwrite($fh, "\n");
            }
            fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
        } catch (\Throwable $e) {
            fclose($fh);
            @unlink($path);
            return ['ok' => false, 'message' => '备份失败：' . $e->getMessage()];
        }

        fclose($fh);

        // 只保留最近 10 个备份
        $all = self::listBackups();
        if (count($all) > 10) {
            foreach (array_slice($all, 10) as $old) {
                @unlink($dir . '/' . $old['name']);
            }
        }

        return ['ok' => true, 'message' => '备份已创建：' . $name, 'name' => $name];
    }

    public static function backupPath(string $name): ?string
    {
        $name = basename($name);
        if (!preg_match('/^wi-backup-[A-Za-z0-9\-]+\.php$/', $name)) {
            return null;
        }
        $path = self::backupDir() . '/' . $name;
        return is_file($path) ? $path : null;
    }

    public static function deleteBackup(string $name): bool
    {
        $path = self::backupPath($name);
        return $path ? @unlink($path) : false;
    }

    public static function exportConfig(): array
    {
        $db = self::db();
        $settings = self::settings(true);
        $exportSettings = [];
        foreach (self::defaultSettings() as $key => $default) {
            if (in_array($key, self::SECRET_SETTING_KEYS, true)) {
                continue;
            }
            $exportSettings[$key] = $settings[$key] ?? $default;
        }
        return [
            'version'     => 1,
            'exported_at' => date('c'),
            'popups'      => $db->fetchAll($db->select()->from('table.wi_popups')) ?: [],
            'menus'       => $db->fetchAll($db->select()->from('table.wi_menus')) ?: [],
            'categories'  => $db->fetchAll($db->select()->from('table.wi_category_meta')) ?: [],
            'settings'    => $exportSettings,
        ];
    }

    public static function importConfig(array $data): array
    {
        if (!isset($data['version']) || !is_array($data['popups'] ?? null) || !is_array($data['menus'] ?? null)) {
            throw new \InvalidArgumentException('配置文件格式不正确');
        }
        $db = self::db();
        $counts = ['popups' => 0, 'menus' => 0, 'categories' => 0, 'categories_skipped' => 0, 'settings' => 0];

        $db->query('START TRANSACTION');
        try {
            $db->query($db->delete('table.wi_popups'));
            foreach ($data['popups'] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $db->query($db->insert('table.wi_popups')->rows(self::pickPopup($row)));
                $counts['popups']++;
            }

            $db->query($db->delete('table.wi_menus'));
            foreach ($data['menus'] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $db->query($db->insert('table.wi_menus')->rows(self::pickMenu($row)));
                $counts['menus']++;
            }

            foreach ((array) ($data['categories'] ?? []) as $row) {
                if (!is_array($row) || empty($row['mid'])) {
                    continue;
                }
                $mid = (int) $row['mid'];
                $exists = $db->fetchRow($db->select('mid')->from('table.metas')->where('mid = ?', $mid)->limit(1));
                if (!$exists) {
                    $counts['categories_skipped']++;
                    continue;
                }
                self::saveCategoryMeta($mid, [
                    'cover' => (string) ($row['cover'] ?? ''),
                    'icon' => (string) ($row['icon'] ?? ''),
                    'color' => (string) ($row['color'] ?? ''),
                    'seo_title' => (string) ($row['seo_title'] ?? ''),
                    'seo_desc' => (string) ($row['seo_desc'] ?? ''),
                    'nav_hidden' => !empty($row['nav_hidden']) ? 1 : 0,
                ]);
                $counts['categories']++;
            }

            foreach ((array) ($data['settings'] ?? []) as $key => $value) {
                if (array_key_exists($key, self::defaultSettings())) {
                    self::setSetting($key, (string) $value);
                    $counts['settings']++;
                }
            }

            $db->query('COMMIT');
        } catch (\Throwable $e) {
            $db->query('ROLLBACK');
            throw $e;
        }
        return $counts;
    }

    private static function pickPopup(array $row): array
    {
        $fields = ['id', 'title', 'content', 'image', 'button_text', 'button_url', 'button_target', 'pages', 'custom_pages', 'audience', 'position', 'frequency', 'delay', 'start_at', 'end_at', 'priority', 'enabled', 'created', 'updated'];
        $out = [];
        foreach ($fields as $field) {
            if (array_key_exists($field, $row)) {
                $out[$field] = $row[$field];
            }
        }
        if (!isset($out['title'])) {
            $out['title'] = '';
        }
        return $out;
    }

    private static function pickMenu(array $row): array
    {
        $fields = ['id', 'location', 'parent_id', 'sort', 'title', 'type', 'target_id', 'url', 'icon', 'badge', 'badge_color', 'target', 'visibility', 'enabled', 'created', 'updated'];
        $out = [];
        foreach ($fields as $field) {
            if (array_key_exists($field, $row)) {
                $out[$field] = $row[$field];
            }
        }
        if (!isset($out['title'])) {
            $out['title'] = '';
        }
        return $out;
    }

    /* ---------------------------------------------------------------------
     * 总览统计
     * ------------------------------------------------------------------- */

    public static function dashboardStats(): array
    {
        $db = self::db();
        $stats = [];
        $stats['posts'] = (int) ($db->fetchRow($db->select('COUNT(*) AS c')->from('table.contents')->where('type = ?', 'post')->where('status = ?', 'publish'))['c'] ?? 0);
        $stats['pages'] = (int) ($db->fetchRow($db->select('COUNT(*) AS c')->from('table.contents')->where('type = ?', 'page')->where('status = ?', 'publish'))['c'] ?? 0);
        $stats['comments'] = (int) ($db->fetchRow($db->select('COUNT(*) AS c')->from('table.comments'))['c'] ?? 0);
        $stats['pending_comments'] = (int) ($db->fetchRow($db->select('COUNT(*) AS c')->from('table.comments')->where('status = ?', 'waiting'))['c'] ?? 0);
        $stats['users'] = (int) ($db->fetchRow($db->select('COUNT(*) AS c')->from('table.users'))['c'] ?? 0);
        $stats['categories'] = (int) ($db->fetchRow($db->select('COUNT(*) AS c')->from('table.metas')->where('type = ?', 'category'))['c'] ?? 0);
        $stats['tags'] = (int) ($db->fetchRow($db->select('COUNT(*) AS c')->from('table.metas')->where('type = ?', 'tag'))['c'] ?? 0);
        $stats['popups'] = (int) ($db->fetchRow($db->select('COUNT(*) AS c')->from('table.wi_popups'))['c'] ?? 0);
        $stats['popups_enabled'] = (int) ($db->fetchRow($db->select('COUNT(*) AS c')->from('table.wi_popups')->where('enabled = ?', 1))['c'] ?? 0);
        $stats['menus'] = (int) ($db->fetchRow($db->select('COUNT(*) AS c')->from('table.wi_menus'))['c'] ?? 0);
        $stats['banned_users'] = (int) ($db->fetchRow($db->select('COUNT(*) AS c')->from('table.wi_user_meta')->where('banned = ?', 1))['c'] ?? 0);
        $stats['failed_24h'] = (int) ($db->fetchRow($db->select('COUNT(*) AS c')->from('table.wi_login_attempts')->where('success = ?', 0)->where('created > ?', self::now() - 86400))['c'] ?? 0);
        return $stats;
    }

    public static function recentPosts(int $limit = 5): array
    {
        try {
            return self::db()->fetchAll(
                self::db()->select('cid', 'title', 'created', 'status')->from('table.contents')
                    ->where('type = ?', 'post')->order('created', TypechoDb::SORT_DESC)->limit($limit)
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function recentComments(int $limit = 5): array
    {
        try {
            return self::db()->fetchAll(
                self::db()->select('coid', 'cid', 'author', 'text', 'created', 'status')->from('table.comments')
                    ->order('coid', TypechoDb::SORT_DESC)->limit($limit)
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function recentLogs(int $limit = 5): array
    {
        try {
            return self::db()->fetchAll(
                self::db()->select()->from('table.wi_logs')->order('id', TypechoDb::SORT_DESC)->limit($limit)
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /* ---------------------------------------------------------------------
     * 搜索热词 & 热门文章（#10 / #13）
     * ------------------------------------------------------------------- */

    public static function recordSearchKeyword(string $kw): void
    {
        $kw = trim((string) preg_replace('/\s+/u', ' ', $kw));
        if ($kw === '' || mb_strlen($kw) > 100) {
            return;
        }
        // 60 秒内同归一化词通过共享内存缓存去重，避免分页/爬虫/重复搜索触发同步 MySQL 写入
        $norm = function_exists('mb_strtolower') ? mb_strtolower($kw, 'UTF-8') : strtolower($kw);
        $dedupeKey = 'srch_dedupe_' . md5($norm);
        if (self::cacheGet($dedupeKey) !== null) {
            return;
        }
        self::cacheSet($dedupeKey, 1, 60);

        self::ensureTables();
        try {
            $db = self::db();
            $now = self::now();
            $row = $db->fetchRow(
                $db->select('id', 'count')->from('table.wi_search_logs')->where('keyword = ?', $kw)->limit(1)
            );
            if ($row) {
                $db->query($db->update('table.wi_search_logs')->rows([
                    'count'         => (int) $row['count'] + 1,
                    'last_searched' => $now,
                ])->where('id = ?', (int) $row['id']));
            } else {
                $db->query($db->insert('table.wi_search_logs')->rows([
                    'keyword'       => $kw,
                    'count'         => 1,
                    'last_searched' => $now,
                ]));
            }
            self::cacheFlush('search_top_');
        } catch (\Throwable $e) {
            // 并发唯一键冲突或表不可写时静默忽略
        }
    }

    public static function topSearchKeywords(int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));
        $cacheKey = 'search_top_' . $limit;
        $cached = self::cacheGet($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }
        self::ensureTables();
        try {
            $rows = self::db()->fetchAll(
                self::db()->select('id', 'keyword', 'count', 'last_searched')
                    ->from('table.wi_search_logs')
                    ->order('count', TypechoDb::SORT_DESC)
                    ->order('last_searched', TypechoDb::SORT_DESC)
                    ->limit($limit)
            ) ?: [];
            self::cacheSet($cacheKey, $rows, 120);
            return $rows;
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function hotPosts(int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));
        $cacheKey = 'hot_posts_' . $limit;
        $cached = self::cacheGet($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }
        try {
            $db = self::db();
            $p = $db->getPrefix();
            $sql = "SELECT c.cid, c.title, c.slug, c.created, c.modified, c.commentsNum, "
                . "GREATEST(COALESCE(fv.int_value, 0), CAST(COALESCE(NULLIF(fv.str_value, ''), '0') AS UNSIGNED)) AS views, "
                . "GREATEST(COALESCE(fl.int_value, 0), CAST(COALESCE(NULLIF(fl.str_value, ''), '0') AS UNSIGNED)) AS likes "
                . "FROM `{$p}contents` c "
                . "LEFT JOIN `{$p}fields` fv ON c.cid = fv.cid AND fv.name = 'views' "
                . "LEFT JOIN `{$p}fields` fl ON c.cid = fl.cid AND fl.name = 'likes' "
                . "WHERE c.type = 'post' AND c.status = 'publish' "
                . "ORDER BY views DESC, c.created DESC "
                . "LIMIT " . (int) $limit;
            $rows = $db->fetchAll($db->query($sql)) ?: [];
            self::cacheSet($cacheKey, $rows, 180);
            return $rows;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /* ---------------------------------------------------------------------
     * 轻量内存/文件缓存（优先 /dev/shm/wi-blog-cache，回退 usr/uploads/wi-cache）
     * ------------------------------------------------------------------- */

    public const SHM_CACHE_DIR = '/dev/shm/wi-blog-cache';
    public const FASTCGI_CACHE_DIR = '/dev/shm/nginx_fastcgi_cache';

    public static function legacyCacheDir(): string
    {
        return __TYPECHO_ROOT_DIR__ . '/usr/uploads/wi-cache';
    }

    public static function cacheDir(): string
    {
        if (self::$resolvedCacheDir !== null) {
            return self::$resolvedCacheDir;
        }
        $shmDir = self::SHM_CACHE_DIR;
        if (@is_dir($shmDir) && @is_writable($shmDir)) {
            return self::$resolvedCacheDir = $shmDir;
        }
        if (!@is_dir($shmDir) && @is_dir('/dev/shm') && @is_writable('/dev/shm')) {
            if (@mkdir($shmDir, 0755, true) && @is_writable($shmDir)) {
                return self::$resolvedCacheDir = $shmDir;
            }
        }
        return self::$resolvedCacheDir = self::legacyCacheDir();
    }

    private static function ensureCacheDir(): bool
    {
        $dir = self::cacheDir();
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
                return false;
            }
        }
        // 仅在 webroot 下的回退目录写入 .htaccess 与 index.html
        if ($dir !== self::SHM_CACHE_DIR) {
            $htaccess = $dir . '/.htaccess';
            if (!is_file($htaccess)) {
                @file_put_contents($htaccess, "Options -Indexes\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n");
            }
            $index = $dir . '/index.html';
            if (!is_file($index)) {
                @file_put_contents($index, '');
            }
        }
        return is_writable($dir);
    }

    private static function cacheKeyPrefix(string $key): string
    {
        $safe = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $key);
        return substr((string) $safe, 0, 60);
    }

    private static function cachePath(string $key): string
    {
        return self::cacheDir() . '/' . self::cacheKeyPrefix($key) . '__' . substr(md5($key), 0, 12) . '.cache.php';
    }

    private static function hasApcu(): bool
    {
        if (self::$apcuAvailable !== null) {
            return self::$apcuAvailable;
        }
        if (!function_exists('apcu_fetch') || !function_exists('apcu_store') || !function_exists('apcu_delete')) {
            return self::$apcuAvailable = false;
        }
        if (PHP_SAPI === 'cli') {
            $cliOn = filter_var((string) ini_get('apc.enable_cli'), FILTER_VALIDATE_BOOLEAN);
            return self::$apcuAvailable = $cliOn;
        }
        $enabled = filter_var((string) ini_get('apc.enabled'), FILTER_VALIDATE_BOOLEAN);
        return self::$apcuAvailable = $enabled;
    }

    public static function cacheGet(string $key)
    {
        if (array_key_exists($key, self::$memCache)) {
            return self::$memCache[$key];
        }
        if (self::hasApcu()) {
            $hit = false;
            $val = apcu_fetch(self::APCU_PREFIX . $key, $hit);
            if ($hit) {
                self::$memCache[$key] = $val;
                return $val;
            }
            return null;
        }
        $path = self::cachePath($key);
        if (!is_file($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        if (strncmp($raw, '<?php exit; ?>', 14) === 0) {
            $json = ltrim(substr($raw, 14));
        } else {
            $json = (string) preg_replace('/^\s*<\?php\s+exit;\s*\?>\r?\n?/', '', $raw, 1);
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded) || !array_key_exists('exp', $decoded) || !array_key_exists('data', $decoded)) {
            @unlink($path);
            return null;
        }
        $exp = (int) $decoded['exp'];
        if ($exp > 0 && $exp < self::now()) {
            @unlink($path);
            return null;
        }
        self::$memCache[$key] = $decoded['data'];
        return $decoded['data'];
    }

    public static function cacheSet(string $key, $data, int $ttl = 300): bool
    {
        self::$memCache[$key] = $data;
        if (self::hasApcu()) {
            return (bool) apcu_store(self::APCU_PREFIX . $key, $data, max(0, $ttl));
        }
        if (!self::ensureCacheDir()) {
            return false;
        }
        $payload = json_encode([
            'exp'  => $ttl > 0 ? self::now() + $ttl : 0,
            'data' => $data,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($payload)) {
            return false;
        }
        $path = self::cachePath($key);
        $tmp = $path . '.' . getmypid() . '.tmp';
        $content = "<?php exit; ?>\n" . $payload;
        $ok = false;
        if (@file_put_contents($tmp, $content, LOCK_EX) !== false) {
            if (@rename($tmp, $path)) {
                $ok = true;
            } else {
                @unlink($tmp);
            }
        }
        if (!$ok) {
            $ok = @file_put_contents($path, $content, LOCK_EX) !== false;
        }

        // 约 2% 写概率触发过期缓存 GC，防止 srch_page_* 等短期键持续累积
        if ($ok && mt_rand(1, 50) === 1) {
            self::cacheGc(200);
        }
        return $ok;
    }

    /**
     * 清理过期缓存文件及遗留 .tmp 临时文件（单次最多扫描 $maxScan 个，避免阻塞请求）
     */
    public static function cacheGc(int $maxScan = 200): int
    {
        $dir = self::cacheDir();
        if (!is_dir($dir)) {
            return 0;
        }
        $now = self::now();
        $deleted = 0;
        $scanned = 0;
        foreach ((array) glob($dir . '/*.cache.php') as $file) {
            if ($scanned >= $maxScan) {
                break;
            }
            $scanned++;
            if (!is_file($file)) {
                continue;
            }
            $raw = @file_get_contents($file);
            if (!is_string($raw) || $raw === '') {
                @unlink($file);
                $deleted++;
                continue;
            }
            $json = preg_replace('/^\s*<\?php\s+exit;\s*\?>\r?\n?/', '', $raw, 1);
            $decoded = json_decode((string) $json, true);
            if (!is_array($decoded) || !array_key_exists('exp', $decoded)) {
                @unlink($file);
                $deleted++;
                continue;
            }
            $exp = (int) $decoded['exp'];
            if ($exp > 0 && $exp < $now) {
                if (@unlink($file)) {
                    $deleted++;
                }
            }
        }
        foreach ((array) glob($dir . '/*.tmp') as $tmpFile) {
            $mtime = @filemtime($tmpFile);
            if ($mtime !== false && ($now - $mtime) > 60) {
                @unlink($tmpFile);
            }
        }
        return $deleted;
    }

    public static function cacheFlush(string $prefix = ''): int
    {
        if ($prefix === '') {
            self::$memCache = [];
            self::$settingsCache = null;
            self::$themeOptionsCache = null;
            self::$homeLayoutCache = null;
            self::$sidebarWidgetsCache = null;
            self::$displaySettingsCache = null;
            self::$categoryMetaMapCache = null;
            self::$enabledPopupsCache = null;
            self::$menuTreeCache = [];
            self::$frontBundleCache = [];
        } else {
            foreach (array_keys(self::$memCache) as $k) {
                if (strpos($k, $prefix) === 0) {
                    unset(self::$memCache[$k]);
                }
            }
            if (strpos('menu_', $prefix) === 0 || strpos($prefix, 'menu_') === 0) {
                self::$menuTreeCache = [];
                self::$frontBundleCache = [];
            }
            if ($prefix === 'wi_settings_all') {
                self::$settingsCache = null;
                self::$themeOptionsCache = null;
                self::$homeLayoutCache = null;
                self::$sidebarWidgetsCache = null;
                self::$displaySettingsCache = null;
                self::$frontBundleCache = [];
            }
            if ($prefix === 'wi_cat_meta_map' || $prefix === 'site_cat_tree') {
                self::$categoryMetaMapCache = null;
                self::$frontBundleCache = [];
            }
            if ($prefix === 'wi_popups_enabled') {
                self::$enabledPopupsCache = null;
                self::$frontBundleCache = [];
            }
            if (strpos($prefix, 'site_front_bundle') === 0) {
                self::$frontBundleCache = [];
            }
        }

        $deleted = 0;
        if (self::hasApcu()) {
            if ($prefix === '') {
                if (class_exists('\\APCUIterator')) {
                    $it = new \APCUIterator('/^' . preg_quote(self::APCU_PREFIX, '/') . '/');
                    foreach ($it as $entry) {
                        if (isset($entry['key']) && apcu_delete((string) $entry['key'])) {
                            $deleted++;
                        }
                    }
                } elseif (function_exists('apcu_clear_cache')) {
                    apcu_clear_cache();
                }
            } else {
                $apcuKey = self::APCU_PREFIX . $prefix;
                if (apcu_delete($apcuKey)) {
                    $deleted++;
                }
                if (class_exists('\\APCUIterator')) {
                    $it = new \APCUIterator('/^' . preg_quote($apcuKey, '/') . '/');
                    foreach ($it as $entry) {
                        if (isset($entry['key']) && apcu_delete((string) $entry['key'])) {
                            $deleted++;
                        }
                    }
                }
                // 菜单/分类/设置变更同步清 frontBundle
                if (strpos($prefix, 'menu_') === 0 || $prefix === 'wi_settings_all' || $prefix === 'wi_cat_meta_map' || $prefix === 'wi_popups_enabled') {
                    apcu_delete(self::APCU_PREFIX . 'site_front_bundle_0');
                    apcu_delete(self::APCU_PREFIX . 'site_front_bundle_1');
                }
            }
        }

        $dirs = array_unique([self::cacheDir(), self::legacyCacheDir()]);
        $cleanPrefix = $prefix === '' ? '' : self::cacheKeyPrefix($prefix);
        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            foreach ((array) glob($dir . '/*.cache.php') as $file) {
                if (!is_file($file)) {
                    continue;
                }
                if ($cleanPrefix !== '' && strpos(basename($file), $cleanPrefix) !== 0) {
                    continue;
                }
                if (@unlink($file)) {
                    $deleted++;
                }
            }
        }
        return $deleted;
    }

    /**
     * 递归删除目录下常规文件（显式跳过 ./../符号链接/目录，静默吞掉并发 ENOENT 竞态不中断清理）
     */
    private static function purgeDirectoryFiles(string $dir, int $depth = 0): int
    {
        if ($depth > 4 || !@is_dir($dir) || !@is_readable($dir)) {
            return 0;
        }
        $handle = @opendir($dir);
        if ($handle === false) {
            return 0;
        }
        $deleted = 0;
        while (($entry = @readdir($handle)) !== false) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (@is_link($path)) {
                continue;
            }
            if (@is_dir($path)) {
                $deleted += self::purgeDirectoryFiles($path, $depth + 1);
                continue;
            }
            if (!@is_file($path)) {
                continue;
            }
            if (@unlink($path)) {
                $deleted++;
            } elseif (!@file_exists($path) && function_exists('error_clear_last')) {
                error_clear_last();
            }
        }
        @closedir($handle);
        return $deleted;
    }

    /**
     * 全站缓存一键失效：
     * (a) 清空 RAM/文件数据缓存（/dev/shm/wi-blog-cache 与 usr/uploads/wi-cache）
     * (b) 递归删除 /dev/shm/nginx_fastcgi_cache 内的缓存文件（保留目录结构，目录不存在或不可写时静默忽略）
     *
     * @return array{data_deleted:int,page_deleted:int,total:int}
     */
    public static function purgePageCache(string $reason = ''): array
    {
        $dataDeleted = self::cacheFlush('');
        $pageDeleted = 0;

        $fcgiDir = self::FASTCGI_CACHE_DIR;
        if (@is_dir($fcgiDir) && @is_readable($fcgiDir)) {
            try {
                $pageDeleted = self::purgeDirectoryFiles($fcgiDir);
            } catch (\Throwable $e) {
                // 静默忽略权限或竞态目录变化
            }
        }

        return [
            'data_deleted' => $dataDeleted,
            'page_deleted' => $pageDeleted,
            'total'        => $dataDeleted + $pageDeleted,
        ];
    }

    /* ---------------------------------------------------------------------
     * 优惠码（#8）
     * ------------------------------------------------------------------- */

    public static function coupons(bool $enabledOnly = false, bool $excludeExpired = false): array
    {
        self::ensureTables();
        try {
            $select = self::db()->select()->from('table.wi_coupons');
            if ($enabledOnly) {
                $select->where('enabled = ?', 1);
            }
            $rows = self::db()->fetchAll(
                $select->order('sort', TypechoDb::SORT_ASC)->order('id', TypechoDb::SORT_DESC)
            ) ?: [];
            if ($excludeExpired) {
                $now = self::now();
                $rows = array_values(array_filter($rows, static function ($row) use ($now) {
                    $exp = (int) ($row['expires_at'] ?? 0);
                    return $exp === 0 || $exp >= $now;
                }));
            }
            return $rows;
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function coupon(int $id): ?array
    {
        self::ensureTables();
        try {
            $row = self::db()->fetchRow(
                self::db()->select()->from('table.wi_coupons')->where('id = ?', $id)->limit(1)
            );
            return $row ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function saveCoupon(array $data, int $id = 0): int
    {
        self::ensureTables();
        $db = self::db();
        $now = self::now();
        if ($id > 0) {
            $data['updated'] = $now;
            $db->query($db->update('table.wi_coupons')->rows($data)->where('id = ?', $id));
            return $id;
        }
        $data['created'] = $now;
        $data['updated'] = $now;
        return (int) $db->query($db->insert('table.wi_coupons')->rows($data));
    }

    public static function deleteCoupon(int $id): void
    {
        self::ensureTables();
        $db = self::db();
        $db->query($db->delete('table.wi_coupons')->where('id = ?', $id));
    }

    public static function incrementCouponStat(int $id, string $event = 'copy'): bool
    {
        if ($id <= 0) {
            return false;
        }
        self::ensureTables();
        $col = $event === 'click' ? 'click_count' : 'copy_count';
        try {
            $db = self::db();
            $db->query(
                $db->update('table.wi_coupons')
                    ->expression($col, $col . ' + 1')
                    ->where('id = ?', $id)
            );
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /* ---------------------------------------------------------------------
     * 友链（#14）
     * ------------------------------------------------------------------- */

    public static function links(?string $status = null): array
    {
        self::ensureTables();
        try {
            $select = self::db()->select()->from('table.wi_links');
            if ($status !== null && $status !== '') {
                $select->where('status = ?', $status);
            }
            return self::db()->fetchAll(
                $select->order('sort', TypechoDb::SORT_ASC)->order('id', TypechoDb::SORT_ASC)
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function link(int $id): ?array
    {
        self::ensureTables();
        try {
            $row = self::db()->fetchRow(
                self::db()->select()->from('table.wi_links')->where('id = ?', $id)->limit(1)
            );
            return $row ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function saveLink(array $data, int $id = 0): int
    {
        self::ensureTables();
        $db = self::db();
        $now = self::now();
        if ($id > 0) {
            $data['updated'] = $now;
            $db->query($db->update('table.wi_links')->rows($data)->where('id = ?', $id));
            return $id;
        }
        $data['created'] = $now;
        $data['updated'] = $now;
        return (int) $db->query($db->insert('table.wi_links')->rows($data));
    }

    public static function deleteLink(int $id): void
    {
        self::ensureTables();
        $db = self::db();
        $db->query($db->delete('table.wi_links')->where('id = ?', $id));
    }

    /* ---------------------------------------------------------------------
     * 返利短链（#16）
     * ------------------------------------------------------------------- */

    public static function shortlinks(bool $enabledOnly = false): array
    {
        self::ensureTables();
        try {
            $select = self::db()->select()->from('table.wi_shortlinks');
            if ($enabledOnly) {
                $select->where('enabled = ?', 1);
            }
            return self::db()->fetchAll($select->order('id', TypechoDb::SORT_DESC)) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function shortlink(int $id): ?array
    {
        self::ensureTables();
        try {
            $row = self::db()->fetchRow(
                self::db()->select()->from('table.wi_shortlinks')->where('id = ?', $id)->limit(1)
            );
            return $row ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function shortlinkBySlug(string $slug): ?array
    {
        self::ensureTables();
        try {
            $row = self::db()->fetchRow(
                self::db()->select()->from('table.wi_shortlinks')->where('slug = ?', $slug)->limit(1)
            );
            return $row ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function saveShortlink(array $data, int $id = 0): int
    {
        self::ensureTables();
        $db = self::db();
        $now = self::now();
        if ($id > 0) {
            $data['updated'] = $now;
            $db->query($db->update('table.wi_shortlinks')->rows($data)->where('id = ?', $id));
            return $id;
        }
        $data['created'] = $now;
        $data['updated'] = $now;
        return (int) $db->query($db->insert('table.wi_shortlinks')->rows($data));
    }

    public static function deleteShortlink(int $id): void
    {
        self::ensureTables();
        $db = self::db();
        $db->query($db->delete('table.wi_shortlinks')->where('id = ?', $id));
        $db->query($db->delete('table.wi_shortlink_hits')->where('link_id = ?', $id));
    }

    public static function recordShortlinkHit(int $linkId, int $refererCid = 0, string $refererUrl = '', string $ip = ''): void
    {
        if ($linkId <= 0) {
            return;
        }
        self::ensureTables();
        try {
            $db = self::db();
            $db->query($db->insert('table.wi_shortlink_hits')->rows([
                'link_id'     => $linkId,
                'referer_cid' => max(0, $refererCid),
                'referer_url' => substr($refererUrl, 0, 500),
                'ip'          => substr($ip, 0, 45),
                'created'     => self::now(),
            ]));
            $db->query(
                $db->update('table.wi_shortlinks')
                    ->expression('clicks', 'clicks + 1')
                    ->where('id = ?', $linkId)
            );
        } catch (\Throwable $e) {
            error_log('[WiAdmin] recordShortlinkHit failed: ' . $e->getMessage());
        }
    }

    /* ---------------------------------------------------------------------
     * 系列专栏（#19）
     * ------------------------------------------------------------------- */

    public static function seriesList(): array
    {
        self::ensureTables();
        try {
            return self::db()->fetchAll(
                self::db()->select()->from('table.wi_series')
                    ->order('sort', TypechoDb::SORT_ASC)
                    ->order('id', TypechoDb::SORT_DESC)
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function series(int $id): ?array
    {
        self::ensureTables();
        try {
            $row = self::db()->fetchRow(
                self::db()->select()->from('table.wi_series')->where('id = ?', $id)->limit(1)
            );
            return $row ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function saveSeries(array $data, int $id = 0): int
    {
        self::ensureTables();
        $db = self::db();
        $now = self::now();
        if ($id > 0) {
            $data['updated'] = $now;
            $db->query($db->update('table.wi_series')->rows($data)->where('id = ?', $id));
            return $id;
        }
        $data['created'] = $now;
        $data['updated'] = $now;
        return (int) $db->query($db->insert('table.wi_series')->rows($data));
    }

    public static function deleteSeries(int $id): void
    {
        self::ensureTables();
        $db = self::db();
        $db->query($db->delete('table.wi_series')->where('id = ?', $id));
    }

    public static function seriesPosts(int $seriesId): array
    {
        if ($seriesId <= 0) {
            return [];
        }
        try {
            $db = self::db();
            return $db->fetchAll(
                $db->select('c.cid', 'c.title', 'c.slug', 'c.created', 'c.modified')
                    ->from('table.contents AS c')
                    ->join('table.fields AS f', 'c.cid = f.cid')
                    ->where('f.name = ?', 'series_id')
                    ->where('c.type = ?', 'post')
                    ->where('c.status = ?', 'publish')
                    ->where('(f.int_value = ? OR f.str_value = ?)', $seriesId, (string) $seriesId)
                    ->order('c.created', TypechoDb::SORT_ASC)
                    ->order('c.cid', TypechoDb::SORT_ASC)
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }
}

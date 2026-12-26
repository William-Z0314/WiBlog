<?php

namespace TypechoPlugin\WiShop;

use Typecho\Db as TypechoDb;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * WiShop 核心数据层：
 * - 7 张 typecho_wi_shop_* 幂等建表与索引
 * - 5 子分组商城配置读写、默认值与清洗
 * - APCu + /dev/shm 内存缓存与 WiAdmin 联动清缓存
 * - 支持可重入嵌套计数器的 MySQL 事务与 FOR UPDATE 行锁封装
 *
 * 严格兼容 PHP 7.4。
 */
class Db
{
    public const VERSION = '1.0.0';
    private const APCU_PREFIX = 'wishop:';
    private const SETTINGS_OPTION_KEY = 'wishop_settings_json';

    /** @var TypechoDb|null */
    private static $db = null;

    /** @var array|null */
    private static $settingsCache = null;

    /** @var bool */
    private static $tablesEnsured = false;

    /** @var int */
    private static $txDepth = 0;

    /** @var bool|null */
    private static $apcuAvailable = null;

    /** @var string|null */
    private static $cacheDir = null;

    /** @var array */
    private static $memCache = [];

    /** 敏感密钥（配置导出时自动脱敏） */
    public const SECRET_KEYS = [
        'alipay_private_key',
        'alipay_public_key',
        'wechat_api_key',
        'hpj_wx_secret',
        'hpj_ali_secret',
        'xh_wx_key',
        'xh_ali_key',
        'epay_ali_key',
        'epay_wx_key',
        'paypal_password',
        'paypal_signature',
    ];

    /**
     * 注册确定性类加载器（兼容 Linux 大小写敏感，零外部依赖）
     */
    public static function bootstrap(): void
    {
        static $registered = false;
        if ($registered) {
            return;
        }
        $registered = true;

        spl_autoload_register(function ($class) {
            $prefix = 'TypechoPlugin\\WiShop\\';
            if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
                return;
            }
            $relative = substr($class, strlen($prefix));
            $parts = explode('\\', $relative);
            if (count($parts) === 2 && $parts[0] === 'Services') {
                $file = __DIR__ . '/services/' . $parts[1] . '.php';
            } elseif (count($parts) === 2 && $parts[0] === 'Gateways') {
                $file = __DIR__ . '/gateways/' . $parts[1] . '.php';
            } elseif (count($parts) === 1) {
                $file = __DIR__ . '/' . $parts[0] . '.php';
            } else {
                return;
            }
            if (is_file($file)) {
                require_once $file;
            }
        });
    }

    public static function db(): TypechoDb
    {
        if (self::$db === null) {
            self::$db = TypechoDb::get();
        }
        return self::$db;
    }

    public static function table(string $suffix): string
    {
        return self::db()->getPrefix() . 'wi_shop_' . $suffix;
    }

    public static function quote($value): string
    {
        return self::db()->getAdapter()->quoteValue((string) $value);
    }

    public static function now(): int
    {
        return time();
    }

    /**
     * 站点时区下当日 [start, end] Unix 时间戳区间
     */
    public static function todayRange(): array
    {
        $offset = 0;
        try {
            $offset = (int) Options::alloc()->timezone;
        } catch (\Throwable $e) {
            $offset = 28800;
        }
        $localTs = time() + $offset;
        $dateStr = gmdate('Y-m-d', $localTs);
        $start = (int) strtotime($dateStr . ' 00:00:00 UTC') - $offset;
        $end = $start + 86399;
        return ['start' => $start, 'end' => $end, 'date' => $dateStr, 'offset' => $offset];
    }

    /**
     * 站点时区格式化日期
     */
    public static function formatDate(int $timestamp, string $format = 'Y-m-d H:i:s'): string
    {
        if ($timestamp <= 0) {
            return '';
        }
        $offset = 0;
        try {
            $offset = (int) Options::alloc()->timezone;
        } catch (\Throwable $e) {
            $offset = 28800;
        }
        return gmdate($format, $timestamp + $offset);
    }

    /**
     * 幂等建 7 张 typecho_wi_shop_* 业务表
     */
    public static function install(): void
    {
        $db = self::db();
        $p = $db->getPrefix();

        $tables = [
            "CREATE TABLE IF NOT EXISTS `{$p}wi_shop_orders` (
                `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                `cid` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '文章CID, 充值/VIP为0',
                `uid` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '用户UID, 游客为0',
                `order_type` tinyint(3) unsigned NOT NULL DEFAULT 1 COMMENT '1文章 2充值 3VIP 4其他',
                `order_trade_no` varchar(64) NOT NULL,
                `order_price` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '原价RMB',
                `pay_price` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '实付RMB',
                `pay_type` smallint(5) unsigned NOT NULL DEFAULT 0 COMMENT '支付方式ID',
                `pay_trade_no` varchar(100) NOT NULL DEFAULT '' COMMENT '第三方支付单号',
                `pay_status` tinyint(4) NOT NULL DEFAULT 0 COMMENT '-1失效 0未付 1已付',
                `order_info` longtext NULL COMMENT 'JSON: vip_type,vip_day,vip_rate,aff_id,ip,coupon_code',
                `create_time` int(10) unsigned NOT NULL DEFAULT 0,
                `pay_time` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_order_trade_no` (`order_trade_no`),
                KEY `idx_uid_type_status` (`uid`, `order_type`, `pay_status`),
                KEY `idx_cid_status` (`cid`, `pay_status`),
                KEY `idx_create_status` (`create_time`, `pay_status`),
                KEY `idx_pay_trade_no` (`pay_trade_no`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS `{$p}wi_shop_cdks` (
                `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                `order_id` bigint(20) unsigned NOT NULL DEFAULT 0,
                `used_uid` int(10) unsigned NOT NULL DEFAULT 0,
                `type` tinyint(3) unsigned NOT NULL DEFAULT 1 COMMENT '1余额充值卡 2VIP兑换卡 3注册邀请码 4折扣优惠码',
                `code` varchar(64) NOT NULL,
                `amount` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '类型1为站内币数',
                `info` text NULL COMMENT '类型2为套餐day_num, 类型4为JSON折扣规则',
                `status` tinyint(4) NOT NULL DEFAULT 0 COMMENT '-1失效 0未用 1已用',
                `create_time` int(10) unsigned NOT NULL DEFAULT 0,
                `expiry_time` int(10) unsigned NOT NULL DEFAULT 0,
                `used_time` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_code` (`code`),
                KEY `idx_type_status_exp` (`type`, `status`, `expiry_time`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS `{$p}wi_shop_downloads` (
                `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                `uid` int(10) unsigned NOT NULL DEFAULT 0,
                `cid` int(10) unsigned NOT NULL DEFAULT 0,
                `ip` varchar(64) NOT NULL DEFAULT '',
                `note` varchar(255) NOT NULL DEFAULT '',
                `create_time` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `idx_uid_time` (`uid`, `create_time`),
                KEY `idx_cid_time` (`cid`, `create_time`),
                KEY `idx_create_time` (`create_time`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS `{$p}wi_shop_affiliates` (
                `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                `order_id` bigint(20) unsigned NOT NULL DEFAULT 0,
                `aff_uid` int(10) unsigned NOT NULL DEFAULT 0,
                `aff_rate` decimal(5,4) NOT NULL DEFAULT 0.0000,
                `note` varchar(32) NOT NULL DEFAULT 'invite' COMMENT 'invite|author',
                `status` tinyint(4) NOT NULL DEFAULT 0 COMMENT '-1失效 0未提现 1提现中 2已提现',
                `create_time` int(10) unsigned NOT NULL DEFAULT 0,
                `apply_time` int(10) unsigned NOT NULL DEFAULT 0,
                `comple_time` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `idx_aff_status` (`aff_uid`, `status`),
                KEY `idx_order_id` (`order_id`),
                KEY `idx_create_time` (`create_time`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS `{$p}wi_shop_tickets` (
                `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                `type` tinyint(3) unsigned NOT NULL DEFAULT 1 COMMENT '1资源 2会员 3BUG 4其他',
                `title` varchar(255) NOT NULL DEFAULT '',
                `content` text NULL,
                `reply_content` text NULL,
                `file` varchar(255) NOT NULL DEFAULT '',
                `reply_file` varchar(255) NOT NULL DEFAULT '',
                `creator_id` int(10) unsigned NOT NULL DEFAULT 0,
                `assignee_id` int(10) unsigned NOT NULL DEFAULT 0,
                `status` tinyint(4) NOT NULL DEFAULT 0 COMMENT '-1失效 0待回复 1处理中 2已回复 3已关闭',
                `create_time` int(10) unsigned NOT NULL DEFAULT 0,
                `updated_time` int(10) unsigned NOT NULL DEFAULT 0,
                `reply_time` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `idx_creator_status` (`creator_id`, `status`),
                KEY `idx_status_time` (`status`, `create_time`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS `{$p}wi_shop_users` (
                `uid` int(10) unsigned NOT NULL,
                `vip_type` varchar(16) NOT NULL DEFAULT 'no' COMMENT 'no|vip',
                `vip_end_time` date NULL DEFAULT NULL COMMENT '永久会员固定 9999-09-09',
                `coin_balance` decimal(12,2) unsigned NOT NULL DEFAULT 0.00,
                `referrer_uid` int(10) unsigned NOT NULL DEFAULT 0,
                `last_checkin_time` int(10) unsigned NOT NULL DEFAULT 0,
                `qq` varchar(32) NOT NULL DEFAULT '',
                `bio` varchar(500) NOT NULL DEFAULT '',
                `favorites_json` longtext NULL,
                `updated_at` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`uid`),
                KEY `idx_vip_end` (`vip_type`, `vip_end_time`),
                KEY `idx_referrer` (`referrer_uid`),
                KEY `idx_balance` (`coin_balance`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS `{$p}wi_shop_balance_logs` (
                `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                `uid` int(10) unsigned NOT NULL,
                `direction` char(1) NOT NULL COMMENT '+|-',
                `amount` decimal(12,2) unsigned NOT NULL DEFAULT 0.00,
                `balance_before` decimal(12,2) unsigned NOT NULL DEFAULT 0.00,
                `balance_after` decimal(12,2) unsigned NOT NULL DEFAULT 0.00,
                `source` varchar(32) NOT NULL DEFAULT '' COMMENT 'order_pay|online_recharge|cdk|checkin|admin_recharge|admin_deduct',
                `ref_id` varchar(64) NOT NULL DEFAULT '',
                `operator_uid` int(10) unsigned NOT NULL DEFAULT 0,
                `remark` varchar(255) NOT NULL DEFAULT '',
                `create_time` int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `idx_uid_time` (`uid`, `create_time`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];

        foreach ($tables as $ddl) {
            $db->query($ddl, TypechoDb::WRITE, TypechoDb::SELECT);
        }
        self::$tablesEnsured = true;
    }

    public static function ensureTables(): void
    {
        if (self::$tablesEnsured) {
            return;
        }
        $flag = self::cacheGet('tables_ensured_' . self::VERSION);
        if ($flag === '1') {
            self::$tablesEnsured = true;
            return;
        }
        try {
            $db = self::db();
            $tbl = self::table('balance_logs');
            $stmt = $db->query("SHOW TABLES LIKE " . self::quote($tbl), TypechoDb::READ, TypechoDb::SELECT);
            $exists = $stmt && $stmt->fetch(\PDO::FETCH_NUM);
            if (!$exists) {
                self::install();
            } else {
                self::$tablesEnsured = true;
            }
            self::cacheSet('tables_ensured_' . self::VERSION, '1', 3600);
        } catch (\Throwable $e) {
            self::install();
        }
    }

    /**
     * 判断 WiShop 商城是否处于激活且非关闭状态
     */
    public static function isEnabled(): bool
    {
        static $pluginActive = null;
        if ($pluginActive === null) {
            try {
                $plugins = Options::alloc()->plugins;
                $activated = is_array($plugins) && isset($plugins['activated']) && is_array($plugins['activated'])
                    ? $plugins['activated']
                    : [];
                $pluginActive = array_key_exists('WiShop', $activated);
            } catch (\Throwable $e) {
                $pluginActive = true;
            }
        }
        if (!$pluginActive) {
            return false;
        }
        return (string) self::setting('shop_mode', 'all') !== 'close';
    }

    /**
     * 5 个商城设置子分组完整默认值
     */
    public static function defaultSettings(): array
    {
        return [
            // === 1. 商城基本设置 ===
            'shop_mode'                => 'all', // close | all | user_mod
            'shop_free_nologin_down'   => true,
            'shop_post_pay_expire_day' => 0,
            'shop_coin_name'           => '金币',
            'shop_coin_rate'           => 10,
            'shop_coin_icon'           => 'coins',
            'shop_coin_pay_min'        => 1,
            'shop_coin_pay_max'        => 9999,
            'shop_coin_packages'       => '1,10,50,100,300,500,1000,5000',
            'shop_coin_pay_desc'       => "充值最低额度为1金币\n充值汇率为1元=10金币\n人民币和金币不能互相转换\n余额永久有效，无时间限制",
            'shop_checkin_enabled'     => false,
            'shop_checkin_coin'        => 0.5,
            'shop_order_title'         => '商城自助购买',
            'shop_vip_price_page'      => true,
            'shop_tickets_enabled'     => true,
            'shop_tougao_enabled'      => true,
            'shop_down_real_basename'  => false,
            'shop_invite_register_only'=> false,
            'shop_invite_buy_url'      => '',

            // === 2. VIP 会员配置 ===
            'shop_vip_online_only'     => false,
            'shop_vip_groups'          => [
                'no' => [
                    'name'       => '普通用户',
                    'down_limit' => 5,
                    'desc'       => "下载本站免费资源\n每日可下载5个免费资源\n5×8小时在线人工客服\n全站无限制收藏次数",
                ],
                'vip' => [
                    'name'       => 'VIP会员',
                    'down_limit' => 10,
                    'desc'       => "可获取专属免费资源\n每日可下载10个免费资源\n5×8小时在线人工客服\n全站无限制收藏次数",
                ],
                'boosvip' => [
                    'name'       => '永久会员',
                    'down_limit' => 99,
                    'desc'       => "可获取专属免费资源\n每日可下载99个免费资源\n5×8小时在线人工客服\n全站无限制收藏次数",
                ],
            ],
            'shop_vip_packages'        => [
                ['title' => '体验会员', 'day_num' => 1,    'coin_price' => 10],
                ['title' => '包月会员', 'day_num' => 30,   'coin_price' => 300],
                ['title' => '永久会员', 'day_num' => 9999, 'coin_price' => 3000],
            ],
            'shop_vip_agreement'       => [
                '指会员所享有根据选择购买的会员选项所享有的特殊服务，具体以本站公布的服务内容为准。',
                '在遵守VIP会员协议前提下，VIP会员在会员有效期内可以享受免费或折扣权限购买获取资源。',
                'VIP会员属于虚拟服务，购买后不能够申请退款。如付款前有任何疑问，联系站长处理。',
                '本站所有资源，针对不同等级VIP会员可直接下载，特殊资源商品会注明是否免费。',
            ],

            // === 3. 网站推广设置 ===
            'shop_author_aff_enabled'  => true,
            'shop_aff_encrypt_uid'     => true,
            'shop_author_aff_ratio'    => 0.8,
            'shop_aff_enabled'         => true,
            'shop_aff_ratio'           => 0.05,
            'shop_aff_min_withdraw'    => 10,
            'shop_aff_withdraw_desc'   => [
                '申请提现后请联系网站客服，发送您的账号信息和收款码进行人工提现',
                '推广奖励只针对在线支付方式支付成功的订单记录有效',
                '如果用户是通过您的推广链接注册并购买，则成为您的下级用户',
                '如果用户是您推荐的下级，则用户每次购买都会给你发放佣金奖励',
                '如果用户是你的下级，用户使用其他推荐人链接购买，以上下级关系为准，优先给注册推荐人而不是推荐链接',
                '推广奖励金额精确到两位小数点。可提现佣金未达标无法申请提现',
                '前台无法查看推广订单详情，如需查看详情可联系管理员查看详细记录和时间',
            ],

            // === 4. 支付接口配置（11 大通道） ===
            'is_site_coin_pay'         => true,
            'is_site_cdk_pay'          => true,
            'site_cdk_pay_link'        => '',

            'is_alipay'                => false,
            'alipay_appid'             => '',
            'alipay_private_key'       => '',
            'alipay_public_key'        => '',
            'alipay_api_type'          => 'web', // web | qr
            'alipay_is_mobile'         => false,

            'is_weixinpay'             => false,
            'wechat_mch_id'            => '',
            'wechat_appid'             => '',
            'wechat_api_key'           => '',
            'wechat_is_mobile'         => false,

            'is_hupijiao_weixin'       => false,
            'hpj_wx_appid'             => '',
            'hpj_wx_secret'            => '',
            'hpj_wx_api_url'           => '',

            'is_hupijiao_alipay'       => false,
            'hpj_ali_appid'            => '',
            'hpj_ali_secret'           => '',
            'hpj_ali_api_url'          => '',

            'is_xunhupay_weixin'       => false,
            'xh_wx_mchid'              => '',
            'xh_wx_key'                => '',
            'xh_wx_api_url'            => '',

            'is_xunhupay_alipay'       => false,
            'xh_ali_mchid'             => '',
            'xh_ali_key'               => '',
            'xh_ali_api_url'           => '',

            'is_epay_alipay'           => false,
            'epay_ali_pid'             => '',
            'epay_ali_key'             => '',
            'epay_ali_apiurl'          => '',

            'is_epay_weixin'           => false,
            'epay_wx_pid'              => '',
            'epay_wx_key'              => '',
            'epay_wx_apiurl'           => '',

            'is_paypal'                => false,
            'paypal_username'          => '',
            'paypal_password'          => '',
            'paypal_signature'         => '',
            'paypal_currency'          => 'USD',
            'paypal_rates'             => 0.14,
            'paypal_debug'             => false,

            'is_trc20_usdt_pay'        => false,
            'usdt_address'             => '',
            'usdt_rates'               => 0.14,
            'usdt_auto_check'          => false,

            // === 5. 文章默认发布字段 ===
            'default_shop_price'            => 0.1,
            'default_shop_vip_rate'         => 1,
            'default_shop_close_novip_pay'  => false,
            'default_shop_boosvip_free'     => false,
            'default_shop_status'           => false,
            'default_shop_downurls'         => [],
            'default_shop_demourl'          => '',
            'default_shop_diy_btn'          => '',
            'default_shop_extra_info'       => [],
            'default_shop_paynum'           => 0,
        ];
    }

    public static function settings(bool $fresh = false): array
    {
        if (!$fresh && self::$settingsCache !== null) {
            return self::$settingsCache;
        }
        if (!$fresh) {
            $cached = self::cacheGet('settings_clean');
            if (is_array($cached)) {
                return self::$settingsCache = $cached;
            }
        }

        $defaults = self::defaultSettings();
        $stored = self::loadRawSettingsOption();
        $merged = self::sanitizeSettings(array_merge($defaults, $stored));

        self::cacheSet('settings_clean', $merged, 3600);
        return self::$settingsCache = $merged;
    }

    public static function setting(string $key, $default = null)
    {
        $all = self::settings();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public static function saveSettings(array $input): array
    {
        $current = self::settings(true);
        $merged = array_merge($current, $input);
        $clean = self::sanitizeSettings($merged);
        $json = json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        self::persistRawSettingsOption((string) $json);
        self::$settingsCache = $clean;
        self::cacheDelete('settings_clean');
        self::purgeCache('wishop.settings');
        return $clean;
    }

    /**
     * 导出脱敏 JSON 配置
     */
    public static function exportSettings(): array
    {
        $data = self::settings(true);
        foreach (self::SECRET_KEYS as $k) {
            if (array_key_exists($k, $data)) {
                $data[$k] = '';
            }
        }
        return $data;
    }

    /**
     * 导入 JSON 配置（保留现有未提供的高敏密钥）
     */
    public static function importSettings(array $payload): array
    {
        $current = self::settings(true);
        foreach (self::SECRET_KEYS as $k) {
            if (!isset($payload[$k]) || $payload[$k] === '') {
                $payload[$k] = $current[$k] ?? '';
            }
        }
        return self::saveSettings($payload);
    }

    public static function sanitizeSettings(array $raw): array
    {
        $defaults = self::defaultSettings();
        $out = $defaults;

        $boolKeys = [
            'shop_free_nologin_down', 'shop_checkin_enabled', 'shop_vip_price_page',
            'shop_tickets_enabled', 'shop_tougao_enabled', 'shop_down_real_basename',
            'shop_invite_register_only', 'shop_vip_online_only', 'shop_author_aff_enabled',
            'shop_aff_encrypt_uid', 'shop_aff_enabled', 'is_site_coin_pay', 'is_site_cdk_pay',
            'is_alipay', 'alipay_is_mobile', 'is_weixinpay', 'wechat_is_mobile',
            'is_hupijiao_weixin', 'is_hupijiao_alipay', 'is_xunhupay_weixin', 'is_xunhupay_alipay',
            'is_epay_alipay', 'is_epay_weixin', 'is_paypal', 'paypal_debug',
            'is_trc20_usdt_pay', 'usdt_auto_check',
            'default_shop_close_novip_pay', 'default_shop_boosvip_free', 'default_shop_status',
        ];
        foreach ($boolKeys as $k) {
            if (array_key_exists($k, $raw)) {
                $out[$k] = !empty($raw[$k]) && $raw[$k] !== '0' && $raw[$k] !== 'false';
            }
        }

        $mode = (string) ($raw['shop_mode'] ?? $defaults['shop_mode']);
        $out['shop_mode'] = in_array($mode, ['close', 'all', 'user_mod'], true) ? $mode : 'all';

        $out['shop_post_pay_expire_day'] = max(0, (int) ($raw['shop_post_pay_expire_day'] ?? 0));
        $out['shop_coin_name'] = trim((string) ($raw['shop_coin_name'] ?? '金币')) ?: '金币';
        $rate = (int) ($raw['shop_coin_rate'] ?? 10);
        $out['shop_coin_rate'] = max(1, min(10000, $rate));
        $out['shop_coin_icon'] = preg_replace('/[^a-zA-Z0-9_\-\s]/', '', (string) ($raw['shop_coin_icon'] ?? 'coins')) ?: 'coins';
        $out['shop_coin_pay_min'] = max(1, (int) ($raw['shop_coin_pay_min'] ?? 1));
        $out['shop_coin_pay_max'] = max($out['shop_coin_pay_min'], (int) ($raw['shop_coin_pay_max'] ?? 9999));

        $pkgNums = [];
        foreach (explode(',', (string) ($raw['shop_coin_packages'] ?? $defaults['shop_coin_packages'])) as $n) {
            $v = (int) trim($n);
            if ($v > 0) {
                $pkgNums[] = $v;
            }
        }
        $out['shop_coin_packages'] = !empty($pkgNums) ? implode(',', array_unique($pkgNums)) : $defaults['shop_coin_packages'];
        $out['shop_coin_pay_desc'] = trim((string) ($raw['shop_coin_pay_desc'] ?? $defaults['shop_coin_pay_desc']));
        $out['shop_checkin_coin'] = round(max(0.0, (float) ($raw['shop_checkin_coin'] ?? 0.5)), 2);
        $out['shop_order_title'] = trim((string) ($raw['shop_order_title'] ?? '商城自助购买')) ?: '商城自助购买';
        $out['shop_invite_buy_url'] = trim((string) ($raw['shop_invite_buy_url'] ?? ''));

        // VIP 3 组
        $groups = is_array($raw['shop_vip_groups'] ?? null) ? $raw['shop_vip_groups'] : [];
        foreach (['no', 'vip', 'boosvip'] as $gKey) {
            $gDef = $defaults['shop_vip_groups'][$gKey];
            $gIn = is_array($groups[$gKey] ?? null) ? $groups[$gKey] : [];
            $out['shop_vip_groups'][$gKey] = [
                'name'       => trim((string) ($gIn['name'] ?? $gDef['name'])) ?: $gDef['name'],
                'down_limit' => max(0, (int) ($gIn['down_limit'] ?? $gDef['down_limit'])),
                'desc'       => trim((string) ($gIn['desc'] ?? $gDef['desc'])),
            ];
        }

        // VIP 套餐
        if (isset($raw['shop_vip_packages']) && is_array($raw['shop_vip_packages'])) {
            $cleanPkgs = [];
            foreach ($raw['shop_vip_packages'] as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $title = trim((string) ($item['title'] ?? ''));
                $dayNum = max(0, (int) ($item['day_num'] ?? ($item['daynum'] ?? 0)));
                $coinPrice = round(max(0.0, (float) ($item['coin_price'] ?? ($item['price'] ?? 0))), 2);
                if ($title !== '' && $dayNum > 0 && $coinPrice > 0) {
                    $cleanPkgs[] = [
                        'title'      => $title,
                        'day_num'    => $dayNum,
                        'coin_price' => $coinPrice,
                    ];
                }
            }
            $out['shop_vip_packages'] = !empty($cleanPkgs) ? $cleanPkgs : $defaults['shop_vip_packages'];
        }

        // 协议与提现说明数组
        foreach (['shop_vip_agreement', 'shop_aff_withdraw_desc'] as $listKey) {
            if (isset($raw[$listKey])) {
                $items = [];
                if (is_string($raw[$listKey])) {
                    $lines = preg_split('/\r\n|\r|\n/', $raw[$listKey]);
                    foreach ($lines as $line) {
                        $line = trim($line);
                        if ($line !== '') {
                            $items[] = $line;
                        }
                    }
                } elseif (is_array($raw[$listKey])) {
                    foreach ($raw[$listKey] as $line) {
                        if (is_array($line) && isset($line['content'])) {
                            $line = $line['content'];
                        }
                        $line = trim((string) $line);
                        if ($line !== '') {
                            $items[] = $line;
                        }
                    }
                }
                $out[$listKey] = $items;
            }
        }

        // 推广比例
        $authorRatio = (float) ($raw['shop_author_aff_ratio'] ?? 0.8);
        $out['shop_author_aff_ratio'] = ($authorRatio > 0 && $authorRatio < 1) ? round($authorRatio, 4) : 0.0;
        $affRatio = (float) ($raw['shop_aff_ratio'] ?? 0.05);
        $out['shop_aff_ratio'] = ($affRatio > 0 && $affRatio < 1) ? round($affRatio, 4) : 0.0;
        $out['shop_aff_min_withdraw'] = round(max(0.01, (float) ($raw['shop_aff_min_withdraw'] ?? 10)), 2);

        // 字符串型支付与默认字段
        $strKeys = [
            'site_cdk_pay_link',
            'alipay_appid', 'alipay_private_key', 'alipay_public_key',
            'wechat_mch_id', 'wechat_appid', 'wechat_api_key',
            'hpj_wx_appid', 'hpj_wx_secret', 'hpj_wx_api_url',
            'hpj_ali_appid', 'hpj_ali_secret', 'hpj_ali_api_url',
            'xh_wx_mchid', 'xh_wx_key', 'xh_wx_api_url',
            'xh_ali_mchid', 'xh_ali_key', 'xh_ali_api_url',
            'epay_ali_pid', 'epay_ali_key', 'epay_ali_apiurl',
            'epay_wx_pid', 'epay_wx_key', 'epay_wx_apiurl',
            'paypal_username', 'paypal_password', 'paypal_signature', 'paypal_currency',
            'usdt_address',
            'default_shop_demourl', 'default_shop_diy_btn',
        ];
        foreach ($strKeys as $k) {
            if (array_key_exists($k, $raw)) {
                $out[$k] = trim((string) $raw[$k]);
            }
        }

        $apiType = (string) ($raw['alipay_api_type'] ?? 'web');
        $out['alipay_api_type'] = in_array($apiType, ['web', 'qr'], true) ? $apiType : 'web';
        $out['paypal_currency'] = strtoupper($out['paypal_currency'] ?: 'USD');
        $out['paypal_rates'] = max(0.0001, (float) ($raw['paypal_rates'] ?? 0.14));
        $out['usdt_rates'] = max(0.0001, (float) ($raw['usdt_rates'] ?? 0.14));

        // 默认文章发布数值
        $out['default_shop_price'] = round(max(0.0, (float) ($raw['default_shop_price'] ?? 0.1)), 2);
        $dRate = (float) ($raw['default_shop_vip_rate'] ?? 1);
        $out['default_shop_vip_rate'] = ($dRate >= 0 && $dRate <= 1) ? round($dRate, 2) : 1.0;
        $out['default_shop_paynum'] = max(0, (int) ($raw['default_shop_paynum'] ?? 0));

        if (isset($raw['default_shop_downurls']) && is_array($raw['default_shop_downurls'])) {
            $downs = [];
            foreach ($raw['default_shop_downurls'] as $d) {
                if (!is_array($d)) {
                    continue;
                }
                $u = trim((string) ($d['url'] ?? ''));
                if ($u === '') {
                    continue;
                }
                $downs[] = [
                    'name' => trim((string) ($d['name'] ?? '资源下载')) ?: '资源下载',
                    'url'  => $u,
                    'pwd'  => trim((string) ($d['pwd'] ?? '')),
                ];
            }
            $out['default_shop_downurls'] = $downs;
        }

        if (isset($raw['default_shop_extra_info']) && is_array($raw['default_shop_extra_info'])) {
            $infos = [];
            foreach ($raw['default_shop_extra_info'] as $info) {
                if (!is_array($info)) {
                    continue;
                }
                $t = trim((string) ($info['title'] ?? ''));
                $d = trim((string) ($info['desc'] ?? ''));
                if ($t !== '' || $d !== '') {
                    $infos[] = ['title' => $t, 'desc' => $d];
                }
            }
            $out['default_shop_extra_info'] = $infos;
        }

        return $out;
    }

    /**
     * 获取 32 位十六进制安全签名秘钥（优先复用 WiAdmin\Db::securityKey()）
     */
    public static function securityKey(): string
    {
        if (class_exists('\\TypechoPlugin\\WiAdmin\\Db') && method_exists('\\TypechoPlugin\\WiAdmin\\Db', 'securityKey')) {
            try {
                $key = (string) \TypechoPlugin\WiAdmin\Db::securityKey();
                if (strlen($key) >= 16) {
                    return $key;
                }
            } catch (\Throwable $e) {
                // fallback below
            }
        }

        $cached = self::cacheGet('local_security_key');
        if (is_string($cached) && strlen($cached) >= 16) {
            return $cached;
        }

        $db = self::db();
        $row = $db->fetchRow(
            $db->select('value')->from('table.options')->where('name = ? AND user = ?', 'wishop_security_key', 0)
        );
        if (is_array($row) && !empty($row['value']) && strlen((string) $row['value']) >= 16) {
            $key = (string) $row['value'];
        } else {
            $key = bin2hex(random_bytes(16));
            try {
                $db->query($db->insert('table.options')->rows([
                    'name'  => 'wishop_security_key',
                    'user'  => 0,
                    'value' => $key,
                ]));
            } catch (\Throwable $e) {
                // ignore duplicate race
            }
        }
        self::cacheSet('local_security_key', $key, 86400);
        return $key;
    }

    /* ---------------------------------------------------------------------
     * 事务与行锁封装（支持嵌套计数）
     * ------------------------------------------------------------------- */

    public static function beginTransaction(): void
    {
        if (self::$txDepth === 0) {
            self::db()->query('START TRANSACTION', TypechoDb::WRITE, TypechoDb::SELECT);
        }
        self::$txDepth++;
    }

    public static function commit(): void
    {
        if (self::$txDepth <= 0) {
            return;
        }
        self::$txDepth--;
        if (self::$txDepth === 0) {
            self::db()->query('COMMIT', TypechoDb::WRITE, TypechoDb::SELECT);
        }
    }

    public static function rollBack(): void
    {
        if (self::$txDepth <= 0) {
            return;
        }
        self::$txDepth = 0;
        try {
            self::db()->query('ROLLBACK', TypechoDb::WRITE, TypechoDb::SELECT);
        } catch (\Throwable $e) {
            // ignore rollback error when no active tx
        }
    }

    /**
     * 在写连接上执行带行锁的 SELECT ... FOR UPDATE 查询
     */
    public static function fetchRowForUpdate(string $sql): ?array
    {
        $stmt = self::db()->query($sql, TypechoDb::WRITE, TypechoDb::SELECT);
        if (!$stmt) {
            return null;
        }
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /* ---------------------------------------------------------------------
     * 缓存（APCu + /dev/shm + 联动 WiAdmin 清页缓存）
     * ------------------------------------------------------------------- */

    private static function hasApcu(): bool
    {
        if (self::$apcuAvailable !== null) {
            return self::$apcuAvailable;
        }
        self::$apcuAvailable = function_exists('apcu_fetch')
            && function_exists('apcu_store')
            && (bool) ini_get('apc.enabled')
            && (PHP_SAPI !== 'cli' || (bool) ini_get('apc.enable_cli'));
        return self::$apcuAvailable;
    }

    private static function cacheDir(): string
    {
        if (self::$cacheDir !== null) {
            return self::$cacheDir;
        }
        $shmBase = '/dev/shm/wi-blog-cache';
        $shm = $shmBase . '/wishop';
        if (@is_dir($shmBase) && @is_writable($shmBase)) {
            if (!@is_dir($shm)) {
                @mkdir($shm, 0775, true);
            }
            if (@is_dir($shm) && @is_writable($shm)) {
                return self::$cacheDir = $shm;
            }
        }
        $fallback = __TYPECHO_ROOT_DIR__ . '/usr/uploads/wi-shop-cache';
        if (!@is_dir($fallback)) {
            @mkdir($fallback, 0755, true);
        }
        return self::$cacheDir = $fallback;
    }

    public static function cacheGet(string $key)
    {
        if (array_key_exists($key, self::$memCache)) {
            return self::$memCache[$key];
        }
        if (self::hasApcu()) {
            $ok = false;
            $val = apcu_fetch(self::APCU_PREFIX . $key, $ok);
            if ($ok) {
                return self::$memCache[$key] = $val;
            }
        }
        $file = self::cacheDir() . '/' . md5($key) . '.json';
        if (!is_file($file)) {
            return null;
        }
        $raw = @file_get_contents($file);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !isset($decoded['exp']) || (int) $decoded['exp'] < time()) {
            @unlink($file);
            return null;
        }
        return self::$memCache[$key] = $decoded['v'];
    }

    public static function cacheSet(string $key, $value, int $ttl = 300): void
    {
        self::$memCache[$key] = $value;
        if (self::hasApcu()) {
            @apcu_store(self::APCU_PREFIX . $key, $value, max(1, $ttl));
        }
        $file = self::cacheDir() . '/' . md5($key) . '.json';
        $payload = json_encode(['exp' => time() + max(1, $ttl), 'v' => $value], JSON_UNESCAPED_UNICODE);
        if (is_string($payload)) {
            @file_put_contents($file, $payload, LOCK_EX);
        }
    }

    public static function cacheDelete(string $key): void
    {
        unset(self::$memCache[$key]);
        if (self::hasApcu()) {
            @apcu_delete(self::APCU_PREFIX . $key);
        }
        $file = self::cacheDir() . '/' . md5($key) . '.json';
        if (is_file($file)) {
            @unlink($file);
        }
    }

    public static function purgeCache(string $reason = 'wishop'): void
    {
        self::$memCache = [];
        self::$settingsCache = null;

        if (self::hasApcu() && class_exists('\\APCUIterator')) {
            try {
                $iter = new \APCUIterator('/^' . preg_quote(self::APCU_PREFIX, '/') . '/');
                foreach ($iter as $entry) {
                    if (isset($entry['key'])) {
                        @apcu_delete($entry['key']);
                    }
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }

        $dir = self::cacheDir();
        if (is_dir($dir)) {
            foreach (glob($dir . '/*.json') ?: [] as $f) {
                @unlink($f);
            }
        }

        if (class_exists('\\TypechoPlugin\\WiAdmin\\Db') && method_exists('\\TypechoPlugin\\WiAdmin\\Db', 'purgePageCache')) {
            try {
                \TypechoPlugin\WiAdmin\Db::purgePageCache($reason);
            } catch (\Throwable $e) {
                // ignore
            }
        }
    }

    /* ---------------------------------------------------------------------
     * 选项底层持久化（优先复用 typecho_wi_settings，否则回退 typecho_options）
     * ------------------------------------------------------------------- */

    private static function loadRawSettingsOption(): array
    {
        $raw = '';
        try {
            if (class_exists('\\TypechoPlugin\\WiAdmin\\Db') && method_exists('\\TypechoPlugin\\WiAdmin\\Db', 'setting')) {
                $raw = (string) \TypechoPlugin\WiAdmin\Db::setting(self::SETTINGS_OPTION_KEY, '');
            }
        } catch (\Throwable $e) {
            $raw = '';
        }

        if ($raw === '') {
            try {
                $db = self::db();
                $row = $db->fetchRow(
                    $db->select('value')->from('table.options')->where('name = ? AND user = ?', self::SETTINGS_OPTION_KEY, 0)
                );
                if (is_array($row) && isset($row['value'])) {
                    $raw = (string) $row['value'];
                }
            } catch (\Throwable $e) {
                $raw = '';
            }
        }

        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private static function persistRawSettingsOption(string $json): void
    {
        $db = self::db();
        $exists = $db->fetchRow(
            $db->select('name')->from('table.options')->where('name = ? AND user = ?', self::SETTINGS_OPTION_KEY, 0)
        );
        if ($exists) {
            $db->query(
                $db->update('table.options')
                    ->rows(['value' => $json])
                    ->where('name = ? AND user = ?', self::SETTINGS_OPTION_KEY, 0)
            );
        } else {
            $db->query(
                $db->insert('table.options')->rows([
                    'name'  => self::SETTINGS_OPTION_KEY,
                    'user'  => 0,
                    'value' => $json,
                ])
            );
        }

        // 同步镜像至 wi_settings（若 WiAdmin 激活）
        try {
            if (class_exists('\\TypechoPlugin\\WiAdmin\\Db') && method_exists('\\TypechoPlugin\\WiAdmin\\Db', 'setSetting')) {
                \TypechoPlugin\WiAdmin\Db::setSetting(self::SETTINGS_OPTION_KEY, $json);
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }
}

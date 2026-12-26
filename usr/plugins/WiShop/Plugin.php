<?php

namespace TypechoPlugin\WiShop;

require_once __DIR__ . '/Db.php';
Db::bootstrap();

use Typecho\Plugin as TypechoPlugin;
use Typecho\Plugin\PluginInterface;
use Typecho\Widget\Helper\Form;
use Typecho\Widget\Helper\Form\Element\Fake;
use TypechoPlugin\WiShop\Services\AffiliateService;
use TypechoPlugin\WiShop\Services\CdkService;
use TypechoPlugin\WiShop\Services\CryptoService;
use TypechoPlugin\WiShop\Services\DashboardService;
use TypechoPlugin\WiShop\Services\OrderService;
use TypechoPlugin\WiShop\Services\PriceService;
use TypechoPlugin\WiShop\Services\VipService;
use TypechoPlugin\WiShop\Services\WalletService;
use Utils\Helper;
use Widget\Options;
use Widget\Security;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * WiShop 原创虚拟资源商城、站内币钱包、VIP 会员、推广分佣与售后工单插件
 *
 * @package WiShop
 * @author WiBlog
 * @version 1.0.0
 * @link https://github.com/William-Z0314/WiBlog
 */
class Plugin implements PluginInterface
{
    /** 后台一级菜单名称 */
    public const MENU_NAME = '商城管理';

    /** 商城管理后台 10 个面板（9 管理 + 1 设置，相对 usr/plugins） */
    public const PANELS = [
        ['WiShop/panels/dashboard.php', '商城总览', '商城营业额、订单、下载与排行榜总览'],
        ['WiShop/panels/orders.php',    '订单管理', '文章/充值/VIP 订单查询与手动补单'],
        ['WiShop/panels/cdk.php',       '卡券管理', '余额卡、VIP 卡、邀请码与折扣码'],
        ['WiShop/panels/aff.php',       '推广中心', '推广佣金、作者分成与提现审核'],
        ['WiShop/panels/downloads.php', '下载日志', '资源代理下载流水与每日限额追踪'],
        ['WiShop/panels/tickets.php',   '工单管理', '用户售后工单回复与状态管理'],
        ['WiShop/panels/recharge.php',  '后台充值', '手动充扣站内币与开通续费 VIP'],
        ['WiShop/panels/batch.php',     '批量修改', '批量调整文章售价与会员折扣字段'],
        ['WiShop/panels/cleanup.php',   '数据清理', '历史未付订单、旧日志与数据表优化'],
        ['WiShop/panels/settings.php',  '商城设置', '基本设置、VIP、推广、支付接口与默认字段'],
    ];

    public static function activate()
    {
        Db::install();

        $index = Helper::addMenu(self::MENU_NAME);
        foreach (self::PANELS as $panel) {
            Helper::addPanel($index, $panel[0], $panel[1], $panel[2], 'administrator');
        }

        Helper::addAction('wishop', 'TypechoPlugin\WiShop\Action');

        // 5 条核心前台路由
        Helper::addRoute('wishop_user_root',  '/user',                              '\TypechoPlugin\WiShop\RouteAction', 'userCenter',  'index');
        Helper::addRoute('wishop_user_tab',   '/user/[tab]',                        '\TypechoPlugin\WiShop\RouteAction', 'userCenter',  'index');
        Helper::addRoute('wishop_vip_prices', '/vip-prices',                        '\TypechoPlugin\WiShop\RouteAction', 'vipPrices',   'index');
        Helper::addRoute('wishop_goto',       '/goto',                              '\TypechoPlugin\WiShop\RouteAction', 'gotoHandler', 'index');
        Helper::addRoute('wishop_pay_cb',     '/pay/callback/[gateway]/[action]',   '\TypechoPlugin\WiShop\RouteAction', 'payCallback', 'index');

        // 钩子注册
        TypechoPlugin::factory('Widget_Archive')->beforeRender = [self::class, 'onArchiveBeforeRender'];
        TypechoPlugin::factory('Widget_Register')->finishRegister = [self::class, 'onUserRegister'];
        TypechoPlugin::factory('Widget_Contents_Post_Edit')->finishPublish = [self::class, 'onPostPublish'];

        Db::purgeCache('wishop.activate');
        return 'WiShop 商城插件已激活，7 张商城数据表与 10 个管理面板初始化完成。';
    }

    public static function deactivate()
    {
        foreach (self::PANELS as $panel) {
            Helper::removePanel(0, $panel[0]);
        }
        Helper::removeMenu(self::MENU_NAME);
        Helper::removeAction('wishop');

        Helper::removeRoute('wishop_user_root');
        Helper::removeRoute('wishop_user_tab');
        Helper::removeRoute('wishop_vip_prices');
        Helper::removeRoute('wishop_goto');
        Helper::removeRoute('wishop_pay_cb');

        Db::purgeCache('wishop.deactivate');
        return 'WiShop 插件已停用（业务数据表已保留，前台自动回退纯博客模式）。';
    }

    public static function config(Form $form)
    {
        $url = Helper::url('extending.php?panel=' . rawurlencode('WiShop/panels/settings.php'));
        $tip = new Fake('wishop_config_tip', null, null, '');
        $tip->description('请前往左侧「商城管理 → 商城设置」面板完成 5 组商城配置：<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">立即前往商城设置 &rarr;</a>');
        $form->addInput($tip);
    }

    public static function personalConfig(Form $form)
    {
    }

    /* ---------------------------------------------------------------------
     * Typecho 运行时钩子
     * ------------------------------------------------------------------- */

    public static function onArchiveBeforeRender($archive = null, $select = null): void
    {
        AffiliateService::captureFromRequest();
    }

    public static function onUserRegister($userWidget = null): void
    {
        Db::ensureTables();
        $uid = 0;
        if (is_object($userWidget) && isset($userWidget->uid)) {
            $uid = (int) $userWidget->uid;
        }
        if ($uid > 0) {
            WalletService::ensureUserRow($uid);
            AffiliateService::bindOnRegister($uid);
        }
    }

    public static function onPostPublish($contents = null, $edit = null): void
    {
        $cid = 0;
        if (is_object($edit) && isset($edit->cid)) {
            $cid = (int) $edit->cid;
        }
        if ($cid > 0) {
            PriceService::clearPostFieldsCache($cid);
        }
        Db::cacheDelete('ranking_pay_num');
    }

    /* ---------------------------------------------------------------------
     * 主题软桥接方法（严格契约 §1.1.2，插件关闭/模板缺失时安全返回 ''）
     * ------------------------------------------------------------------- */

    public static function renderPostPayCard(int $cid, array $cfg = []): string
    {
        if (!Db::isEnabled() || $cid <= 0 || !PriceService::postIsDownPay($cid)) {
            return '';
        }
        $uid = self::currentUid();
        $fields = PriceService::getPostShopFields($cid);
        $prices = PriceService::calcPostPrices($cid);
        $payStatus = OrderService::getUserPayPostStatus($uid, $cid);
        $needLoginFree = ($payStatus === true && $uid <= 0 && !Db::setting('shop_free_nologin_down', true));

        $downloads = [];
        if ($payStatus && !$needLoginFree) {
            foreach ($fields['shop_downurls'] as $idx => $item) {
                $downloads[] = [
                    'name' => $item['name'],
                    'pwd'  => $item['pwd'],
                    'url'  => self::siteUrl() . '/goto?down=' . rawurlencode(CryptoService::makeDownloadToken($cid, (int) $idx)),
                ];
            }
        }

        $mergedCfg = array_merge([
            'is_downurl_count' => true,
            'is_modified_date' => true,
            'is_sales_count'   => true,
            'resize_position'  => 'bottom',
            'footer_text'      => '下载遇到问题？可前往个人中心提交工单反馈',
        ], $cfg);

        return self::renderTemplate('widgets/post-pay-card.php', [
            'cid'            => $cid,
            'uid'            => $uid,
            'cfg'            => $mergedCfg,
            'fields'         => $fields,
            'prices'         => $prices,
            'vip_groups'     => VipService::getGroups(),
            'pay_status'     => $payStatus,
            'need_login_free'=> $needLoginFree,
            'downloads'      => $downloads,
            'coin_name'      => (string) Db::setting('shop_coin_name', '金币'),
            'coin_icon'      => (string) Db::setting('shop_coin_icon', 'coins'),
            'allow_guest'    => ((string) Db::setting('shop_mode', 'all') === 'all'),
            'vip_url'        => $uid > 0 ? (self::siteUrl() . '/user/vip') : (self::siteUrl() . '/vip-prices'),
        ]);
    }

    public static function renderPostShopHeader($archive): string
    {
        if (!Db::isEnabled() || !is_object($archive) || empty($archive->cid)) {
            return '';
        }
        $cid = (int) $archive->cid;
        if (!PriceService::postIsDownPay($cid)) {
            return '';
        }
        $uid = self::currentUid();
        $fields = PriceService::getPostShopFields($cid);
        $prices = PriceService::calcPostPrices($cid);
        $payStatus = OrderService::getUserPayPostStatus($uid, $cid);
        $needLoginFree = ($payStatus === true && $uid <= 0 && !Db::setting('shop_free_nologin_down', true));

        $downloads = [];
        if ($payStatus && !$needLoginFree) {
            foreach ($fields['shop_downurls'] as $idx => $item) {
                $downloads[] = [
                    'name' => $item['name'],
                    'pwd'  => $item['pwd'],
                    'url'  => self::siteUrl() . '/goto?down=' . rawurlencode(CryptoService::makeDownloadToken($cid, (int) $idx)),
                ];
            }
        }

        return self::renderTemplate('widgets/post-shop-header.php', [
            'archive'        => $archive,
            'cid'            => $cid,
            'uid'            => $uid,
            'fields'         => $fields,
            'prices'         => $prices,
            'vip_groups'     => VipService::getGroups(),
            'pay_status'     => $payStatus,
            'need_login_free'=> $needLoginFree,
            'downloads'      => $downloads,
            'coin_name'      => (string) Db::setting('shop_coin_name', '金币'),
            'allow_guest'    => ((string) Db::setting('shop_mode', 'all') === 'all'),
        ]);
    }

    public static function renderHomeCdkCards(array $cfg): string
    {
        if (!Db::isEnabled()) {
            return '';
        }
        $raw = (string) ($cfg['cdk_data'] ?? '');
        $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        $cards = [];
        $now = Db::now();
        foreach ($lines as $line) {
            $code = trim($line);
            if ($code === '') {
                continue;
            }
            $cdk = CdkService::getByCode($code);
            $valid = is_array($cdk) && (int) $cdk['status'] === 0 && (int) $cdk['expiry_time'] > $now;
            $cards[] = [
                'code'       => $code,
                'valid'      => $valid,
                'type_label' => $valid ? CdkService::typeLabel((int) $cdk['type']) : '已被领取使用',
            ];
        }
        return self::renderTemplate('widgets/home-cdk-cards.php', [
            'cfg'   => $cfg,
            'title' => (string) ($cfg['title'] ?? '优惠码领取'),
            'desc'  => (string) ($cfg['desc'] ?? '领取限量优惠码，错过再等下一波'),
            'cards' => $cards,
        ]);
    }

    public static function renderHomeVipCards(array $cfg): string
    {
        if (!Db::isEnabled()) {
            return '';
        }
        $uid = self::currentUid();
        return self::renderTemplate('widgets/home-vip-cards.php', [
            'cfg'       => $cfg,
            'title'     => (string) ($cfg['title'] ?? '加入本站会员，开启尊贵特权之体验'),
            'desc'      => (string) ($cfg['desc'] ?? '本站资源支持会员下载专享，开通即享高速与折扣权益'),
            'packages'  => VipService::getPackages(),
            'groups'    => VipService::getGroups(),
            'coin_name' => (string) Db::setting('shop_coin_name', '金币'),
            'logged_in' => ($uid > 0),
            'user_vip'  => VipService::getUserVipData($uid),
            'vip_url'   => self::siteUrl() . '/user/vip',
        ]);
    }

    public static function renderPayShortcode(int $cid, string $innerHtml): string
    {
        if (!Db::isEnabled()) {
            return '';
        }
        $uid = self::currentUid();
        $payStatus = OrderService::getUserPayPostStatus($uid, $cid);
        $needLoginFree = ($payStatus === true && $uid <= 0 && !Db::setting('shop_free_nologin_down', true));
        $unlocked = ($payStatus && !$needLoginFree);
        $fields = PriceService::getPostShopFields($cid);

        return self::renderTemplate('widgets/pay-shortcode.php', [
            'cid'            => $cid,
            'uid'            => $uid,
            'innerHtml'      => $innerHtml,
            'unlocked'       => $unlocked,
            'need_login_free'=> $needLoginFree,
            'prices'         => PriceService::calcPostPrices($cid),
            'vip_groups'     => VipService::getGroups(),
            'sales_count'    => (int) $fields['shop_paynum'],
            'coin_name'      => (string) Db::setting('shop_coin_name', '金币'),
            'allow_guest'    => ((string) Db::setting('shop_mode', 'all') === 'all'),
        ]);
    }

    public static function renderUserHeaderWidget($user): string
    {
        if (!Db::isEnabled() || !is_object($user) || empty($user->uid)) {
            return '';
        }
        $uid = (int) $user->uid;
        return self::renderTemplate('widgets/user-header-widget.php', [
            'user'            => $user,
            'uid'             => $uid,
            'vip_data'        => VipService::getUserVipData($uid),
            'balance'         => WalletService::getBalance($uid),
            'coin_name'       => (string) Db::setting('shop_coin_name', '金币'),
            'checkin_enabled' => (bool) Db::setting('shop_checkin_enabled', false),
            'checkin_coin'    => (float) Db::setting('shop_checkin_coin', 0.5),
            'checked_today'   => WalletService::isTodayCheckedIn($uid),
            'is_admin'        => method_exists($user, 'pass') && $user->pass('administrator', true),
            'site_url'        => self::siteUrl(),
        ]);
    }

    /**
     * 文章列表价格与 VIP 角标输出
     * $mode: 'meta'（底部价格标签）| 'vip'（左上角 VIP 徽章）| 'both'
     */
    public static function renderPostPriceBadge(int $cid, string $mode = 'meta'): string
    {
        if (!Db::isEnabled() || $cid <= 0) {
            return '';
        }
        $f = PriceService::getPostShopFields($cid);
        if (!$f['has_price']) {
            return '';
        }
        $isPay = ($f['shop_status'] || ($f['shop_video_enabled'] && !$f['shop_video_free']));
        if (!$isPay && $f['shop_price'] <= 0) {
            return '';
        }

        $coinName = htmlspecialchars((string) Db::setting('shop_coin_name', '金币'), ENT_QUOTES, 'UTF-8');
        $prices = PriceService::calcPostPrices($cid);
        $isVip = ($prices['default'] !== $prices['vip']) || ($prices['default'] !== $prices['boosvip']);

        $vipHtml = $isVip ? '<span class="ws-badge ws-badge-vip">VIP</span>' : '';
        $priceText = ($prices['default'] <= 0) ? '免费' : ($prices['default'] . ' ' . $coinName);
        $metaHtml = '<span class="ws-meta-price" title="' . $priceText . '">' . $priceText . '</span>';

        if ($mode === 'vip') {
            return $vipHtml;
        }
        if ($mode === 'both') {
            return $vipHtml . $metaHtml;
        }
        return $metaHtml;
    }

    /**
     * 分类页 6 档价格筛选 SQL 命中 CID 列表（返回 null 表示不筛选）
     */
    public static function filterArchivePriceSql(string $priceFilter): ?array
    {
        if (!Db::isEnabled()) {
            return null;
        }
        $priceFilter = trim($priceFilter);
        if (!in_array($priceFilter, ['free', 'vip_free', 'vip_rate', 'vip_only', 'boosvip_free'], true)) {
            return null;
        }

        $db = Db::db();
        $fTbl = $db->getPrefix() . 'fields';
        $cTbl = $db->getPrefix() . 'contents';

        switch ($priceFilter) {
            case 'free':
                $sql = "SELECT DISTINCT `c`.`cid` FROM `{$cTbl}` AS `c` "
                     . "INNER JOIN `{$fTbl}` AS `fp` ON (`c`.`cid` = `fp`.`cid` AND `fp`.`name` = 'shop_price' AND CAST(`fp`.`str_value` AS DECIMAL(10,2)) = 0 AND `fp`.`str_value` <> '') "
                     . "LEFT JOIN `{$fTbl}` AS `fn` ON (`c`.`cid` = `fn`.`cid` AND `fn`.`name` = 'shop_close_novip_pay') "
                     . "WHERE `c`.`type` = 'post' AND `c`.`status` = 'publish' AND (`fn`.`str_value` IS NULL OR `fn`.`str_value` <> '1')";
                break;

            case 'vip_only':
                $sql = "SELECT DISTINCT `c`.`cid` FROM `{$cTbl}` AS `c` "
                     . "INNER JOIN `{$fTbl}` AS `fn` ON (`c`.`cid` = `fn`.`cid` AND `fn`.`name` = 'shop_close_novip_pay' AND `fn`.`str_value` = '1') "
                     . "WHERE `c`.`type` = 'post' AND `c`.`status` = 'publish'";
                break;

            case 'vip_free':
                $sql = "SELECT DISTINCT `c`.`cid` FROM `{$cTbl}` AS `c` "
                     . "INNER JOIN `{$fTbl}` AS `fp` ON (`c`.`cid` = `fp`.`cid` AND `fp`.`name` = 'shop_price' AND CAST(`fp`.`str_value` AS DECIMAL(10,2)) > 0) "
                     . "INNER JOIN `{$fTbl}` AS `fr` ON (`c`.`cid` = `fr`.`cid` AND `fr`.`name` = 'shop_vip_rate' AND CAST(`fr`.`str_value` AS DECIMAL(10,2)) = 0 AND `fr`.`str_value` <> '') "
                     . "WHERE `c`.`type` = 'post' AND `c`.`status` = 'publish'";
                break;

            case 'vip_rate':
                $sql = "SELECT DISTINCT `c`.`cid` FROM `{$cTbl}` AS `c` "
                     . "INNER JOIN `{$fTbl}` AS `fp` ON (`c`.`cid` = `fp`.`cid` AND `fp`.`name` = 'shop_price' AND CAST(`fp`.`str_value` AS DECIMAL(10,2)) > 0) "
                     . "INNER JOIN `{$fTbl}` AS `fr` ON (`c`.`cid` = `fr`.`cid` AND `fr`.`name` = 'shop_vip_rate' AND CAST(`fr`.`str_value` AS DECIMAL(10,2)) > 0 AND CAST(`fr`.`str_value` AS DECIMAL(10,2)) < 1) "
                     . "WHERE `c`.`type` = 'post' AND `c`.`status` = 'publish'";
                break;

            case 'boosvip_free':
                $sql = "SELECT DISTINCT `c`.`cid` FROM `{$cTbl}` AS `c` "
                     . "LEFT JOIN `{$fTbl}` AS `fb` ON (`c`.`cid` = `fb`.`cid` AND `fb`.`name` = 'shop_boosvip_free') "
                     . "LEFT JOIN `{$fTbl}` AS `fr` ON (`c`.`cid` = `fr`.`cid` AND `fr`.`name` = 'shop_vip_rate') "
                     . "WHERE `c`.`type` = 'post' AND `c`.`status` = 'publish' "
                     . "AND (`fb`.`str_value` = '1' OR (`fr`.`str_value` <> '' AND CAST(`fr`.`str_value` AS DECIMAL(10,2)) = 0))";
                break;

            default:
                return null;
        }

        $rows = $db->fetchAll($sql) ?: [];
        $cids = [];
        foreach ($rows as $r) {
            $cids[] = (int) $r['cid'];
        }
        return $cids;
    }

    public static function countValidVipUsers(): int
    {
        if (!Db::isEnabled()) {
            return 0;
        }
        return VipService::countValidVipUsers();
    }

    public static function rankingPostIds(string $type, int $limit = 6): array
    {
        if (!Db::isEnabled()) {
            return [];
        }
        return DashboardService::rankingPostIds($type, $limit);
    }

    public static function shouldLoadFrontAssets(string $viewType, int $cid = 0): bool
    {
        if (!Db::isEnabled()) {
            return false;
        }
        if (in_array($viewType, ['user', 'vip_prices', 'goto'], true)) {
            return true;
        }
        if (self::currentUid() > 0) {
            return true;
        }
        if ($viewType === 'post' && $cid > 0) {
            return PriceService::postIsPay($cid);
        }
        if ($viewType === 'home') {
            return true;
        }
        return false;
    }

    /**
     * 输出给前端 window.WiShopConfig 的标准配置数组
     */
    public static function frontConfig(): array
    {
        $siteUrl = self::siteUrl();
        $uid = self::currentUid();
        $nonce = '';
        try {
            $nonce = Security::alloc()->getToken($siteUrl . '/action/wishop');
        } catch (\Throwable $e) {
            $nonce = '';
        }
        return [
            'actionUrl'  => $siteUrl . '/action/wishop',
            'captchaUrl' => $siteUrl . '/action/wishop?do=captcha-img',
            'nonce'      => $nonce,
            'coinName'   => (string) Db::setting('shop_coin_name', '金币'),
            'coinRate'   => (int) Db::setting('shop_coin_rate', 10),
            'loggedIn'   => ($uid > 0),
            'loginUrl'   => $siteUrl . '/admin/login.php',
            'userUrl'    => $siteUrl . '/user',
            'vipUrl'     => $siteUrl . '/vip-prices',
            'shopMode'   => (string) Db::setting('shop_mode', 'all'),
        ];
    }

    /**
     * 渲染模板片段（同时透传 $data 数组与 extract 局部变量，模板不存在时安全降级为空）
     */
    public static function renderTemplate(string $relPath, array $data = []): string
    {
        $file = __DIR__ . '/templates/' . ltrim($relPath, '/');
        if (!is_file($file)) {
            return '';
        }
        $data['site_url'] = $data['site_url'] ?? self::siteUrl();
        $data['wishop_config'] = $data['wishop_config'] ?? self::frontConfig();
        ob_start();
        (function ($__file, $data) {
            extract($data, EXTR_SKIP);
            include $__file;
        })($file, $data);
        return (string) ob_get_clean();
    }

    private static function currentUid(): int
    {
        try {
            $user = User::alloc();
            return $user->hasLogin() ? (int) $user->uid : 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private static function siteUrl(): string
    {
        try {
            return rtrim((string) Options::alloc()->siteUrl, '/');
        } catch (\Throwable $e) {
            return '';
        }
    }
}

<?php

namespace TypechoPlugin\WiShop;

require_once __DIR__ . '/Db.php';
Db::bootstrap();

use Typecho\Db as TypechoDb;
use Typecho\Widget\Exception as WidgetException;
use TypechoPlugin\WiShop\Gateways\GatewayManager;
use TypechoPlugin\WiShop\Services\AffiliateService;
use TypechoPlugin\WiShop\Services\CryptoService;
use TypechoPlugin\WiShop\Services\DownloadService;
use TypechoPlugin\WiShop\Services\OrderService;
use TypechoPlugin\WiShop\Services\TicketService;
use TypechoPlugin\WiShop\Services\VipService;
use TypechoPlugin\WiShop\Services\WalletService;
use Widget\Base;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * WiShop 公开前台路由分发器：
 * - /user & /user/[tab]                -> userCenter()
 * - /vip-prices                        -> vipPrices()
 * - /goto (?down=... | ?url=...)       -> gotoHandler()
 * - /pay/callback/[gateway]/[action]   -> payCallback()
 *
 * 严格兼容 PHP 7.4。
 */
class RouteAction extends Base
{
    private const ALLOWED_TABS = [
        'profile', 'coin', 'vip', 'order', 'down', 'fav', 'aff', 'ticket', 'tougao',
    ];

    /**
     * 前台用户中心：/user 与 /user/[tab]
     */
    public function userCenter(): void
    {
        Db::ensureTables();
        AffiliateService::captureFromRequest();
        $this->noCacheHeaders();

        $siteUrl = rtrim((string) $this->options->siteUrl, '/');
        if (!$this->user->hasLogin()) {
            $reqUri = (string) ($_SERVER['REQUEST_URI'] ?? '/user');
            $loginUrl = $siteUrl . '/admin/login.php?referer=' . rawurlencode($siteUrl . $reqUri);
            $this->response->redirect($loginUrl, false);
            return;
        }

        $uid = (int) $this->user->uid;
        $shopEnabled = Db::isEnabled();
        $menus = $this->buildUserMenus($shopEnabled);

        $tab = trim((string) $this->request->get('tab', 'profile'));
        if (!in_array($tab, self::ALLOWED_TABS, true) || !isset($menus[$tab])) {
            $tab = 'profile';
        }

        $userShopRow = WalletService::ensureUserRow($uid);
        $vipData = VipService::getUserVipData($uid);
        $data = [
            'tab'             => $tab,
            'menus'           => $menus,
            'user'            => $this->user,
            'uid'             => $uid,
            'shop_enabled'    => $shopEnabled,
            'user_shop'       => $userShopRow,
            'vip_data'        => $vipData,
            'balance'         => WalletService::getBalance($uid),
            'coin_name'       => (string) Db::setting('shop_coin_name', '金币'),
            'coin_icon'       => (string) Db::setting('shop_coin_icon', 'coins'),
            'coin_rate'       => (int) Db::setting('shop_coin_rate', 10),
            'site_url'        => $siteUrl,
            'site_title'      => (string) $this->options->title,
            'checkin_enabled' => (bool) Db::setting('shop_checkin_enabled', false),
            'checkin_coin'    => (float) Db::setting('shop_checkin_coin', 0.5),
            'checked_today'   => WalletService::isTodayCheckedIn($uid),
            'cdk_enabled'     => (bool) Db::setting('is_site_cdk_pay', true),
            'cdk_buy_link'    => (string) Db::setting('site_cdk_pay_link', ''),
        ];

        // 按 Tab 惰性装配业务数据（零冗余 SQL）
        switch ($tab) {
            case 'coin':
                $pkgs = [];
                foreach (explode(',', (string) Db::setting('shop_coin_packages', '10,50,100,500')) as $p) {
                    $v = (int) trim($p);
                    if ($v > 0) {
                        $pkgs[] = $v;
                    }
                }
                $data['coin_packages'] = $pkgs;
                $data['coin_desc_lines'] = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) Db::setting('shop_coin_pay_desc', '')) ?: [])));
                $data['recharge_orders'] = OrderService::listUserOrders($uid, OrderService::ORDER_TYPE_RECHARGE, 10);
                break;

            case 'vip':
                $data['vip_packages'] = VipService::getPackages();
                $data['vip_groups'] = VipService::getGroups();
                $data['vip_agreement'] = (array) Db::setting('shop_vip_agreement', []);
                $data['vip_orders'] = OrderService::listUserOrders($uid, OrderService::ORDER_TYPE_VIP, 10);
                break;

            case 'order':
                $data['post_orders'] = OrderService::listUserOrders($uid, OrderService::ORDER_TYPE_POST, 20);
                $data['expire_days'] = (int) Db::setting('shop_post_pay_expire_day', 0);
                break;

            case 'down':
                $data['down_logs'] = DownloadService::listUserLogs($uid, 20);
                break;

            case 'fav':
                $favCids = WalletService::getFavorites($uid);
                $favPosts = [];
                if (!empty($favCids)) {
                    $favPosts = Db::db()->fetchAll(
                        Db::db()->select('cid', 'title', 'slug', 'created', 'commentsNum')
                            ->from('table.contents')
                            ->where('cid IN ?', array_slice($favCids, 0, 48))
                            ->where('type = ? AND status = ?', 'post', 'publish')
                            ->order('created', TypechoDb::SORT_DESC)
                    ) ?: [];
                }
                $data['fav_posts'] = $favPosts;
                break;

            case 'aff':
                $data['aff_url'] = AffiliateService::buildAffUrl($siteUrl . '/', $uid);
                $data['aff_summary'] = AffiliateService::getUserSummary($uid);
                $data['aff_logs'] = AffiliateService::listUserLogs($uid, 20);
                $data['aff_desc'] = (array) Db::setting('shop_aff_withdraw_desc', []);
                $data['min_withdraw'] = (float) Db::setting('shop_aff_min_withdraw', 10);
                break;

            case 'ticket':
                $tAction = trim((string) $this->request->get('action', 'list'));
                $tId = max(0, (int) $this->request->get('id', 0));
                $data['ticket_action'] = in_array($tAction, ['list', 'new', 'view'], true) ? $tAction : 'list';
                if ($data['ticket_action'] === 'view' && $tId > 0) {
                    $data['ticket_detail'] = TicketService::viewByUser($tId, $uid);
                } else {
                    $tList = TicketService::listUser($uid, 20);
                    $data['ticket_items'] = $tList['items'];
                    $data['ticket_counts'] = $tList['counts'];
                }
                break;

            case 'tougao':
                $statusFilter = trim((string) $this->request->get('status', 'publish'));
                if (!in_array($statusFilter, ['publish', 'draft', 'waiting'], true)) {
                    $statusFilter = 'publish';
                }
                $posts = Db::db()->fetchAll(
                    Db::db()->select('cid', 'title', 'slug', 'created', 'status')
                        ->from('table.contents')
                        ->where('authorId = ? AND type = ? AND status = ?', $uid, 'post', $statusFilter)
                        ->order('created', TypechoDb::SORT_DESC)
                        ->limit(20)
                ) ?: [];
                $data['tougao_status'] = $statusFilter;
                $data['tougao_posts'] = $posts;
                break;
        }

        $html = Plugin::renderTemplate('user-center.php', $data);
        if ($html === '') {
            $html = $this->renderFallbackNotice('用户中心模板尚未就绪', '请检查 usr/plugins/WiShop/templates/user-center.php。', $siteUrl . '/');
        }
        $this->response->throwContent($html, 'text/html; charset=utf-8');
    }

    /**
     * 独立 VIP 介绍页：/vip-prices
     */
    public function vipPrices(): void
    {
        Db::ensureTables();
        AffiliateService::captureFromRequest();
        $this->noCacheHeaders();

        if (!Db::isEnabled() || !Db::setting('shop_vip_price_page', true)) {
            throw new WidgetException('页面未开启', 404);
        }

        $uid = $this->user->hasLogin() ? (int) $this->user->uid : 0;
        $siteUrl = rtrim((string) $this->options->siteUrl, '/');
        $html = Plugin::renderTemplate('vip-prices.php', [
            'uid'           => $uid,
            'logged_in'     => ($uid > 0),
            'packages'      => VipService::getPackages(),
            'groups'        => VipService::getGroups(),
            'user_vip'      => VipService::getUserVipData($uid),
            'vip_agreement' => (array) Db::setting('shop_vip_agreement', []),
            'coin_name'     => (string) Db::setting('shop_coin_name', '金币'),
            'site_url'      => $siteUrl,
            'site_title'    => (string) $this->options->title,
        ]);
        if ($html === '') {
            $html = $this->renderFallbackNotice('VIP 介绍页模板尚未就绪', '请检查 usr/plugins/WiShop/templates/vip-prices.php。', $siteUrl . '/');
        }
        $this->response->throwContent($html, 'text/html; charset=utf-8');
    }

    /**
     * 安全代理下载与外链中转：/goto?down=<token> | /goto?url=<encoded>
     */
    public function gotoHandler(): void
    {
        Db::ensureTables();
        $this->noCacheHeaders();
        $siteUrl = rtrim((string) $this->options->siteUrl, '/');

        $downToken = trim((string) $this->request->get('down', ''));
        $rawUrl = trim((string) $this->request->get('url', ''));

        // 模式 1：安全代理下载
        if ($downToken !== '') {
            $uid = $this->user->hasLogin() ? (int) $this->user->uid : 0;
            $ip = substr((string) $this->request->getIp(), 0, 64);
            $res = DownloadService::handleProxyDownload($downToken, $uid, $ip);

            if ($res['action'] === 'redirect' && !empty($res['url'])) {
                $this->response->redirect((string) $res['url'], false);
                return;
            }
            if ($res['action'] === 'error' && !empty($res['need_login'])) {
                $loginUrl = $siteUrl . '/admin/login.php?referer=' . rawurlencode((string) ($res['back_url'] ?? $siteUrl . '/'));
                $this->response->redirect($loginUrl, false);
                return;
            }

            if ($res['action'] === 'error') {
                $this->response->setStatus(403);
            }
            $html = Plugin::renderTemplate('goto.php', [
                'mode'       => ($res['action'] === 'scheme') ? 'scheme' : 'error',
                'title'      => (string) ($res['title'] ?? '下载提示'),
                'message'    => (string) ($res['message'] ?? ''),
                'targetUrl'  => (string) ($res['url'] ?? ''),
                'backUrl'    => (string) ($res['back_url'] ?? $siteUrl . '/'),
                'site_url'   => $siteUrl,
                'site_title' => (string) $this->options->title,
            ]);
            if ($html === '') {
                $html = $this->renderFallbackNotice((string) ($res['title'] ?? '下载提示'), (string) ($res['message'] ?? ''), (string) ($res['back_url'] ?? $siteUrl . '/'));
            }
            $this->response->throwContent($html, 'text/html; charset=utf-8');
            return;
        }

        // 模式 2：外链安全提示
        if ($rawUrl !== '') {
            $decoded = urldecode($rawUrl);
            $parsed = parse_url($decoded);
            $scheme = isset($parsed['scheme']) ? strtolower((string) $parsed['scheme']) : '';
            $host = isset($parsed['host']) ? strtolower((string) $parsed['host']) : '';
            if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
                throw new WidgetException('目标链接非法', 400);
            }
            $siteHost = strtolower((string) parse_url($siteUrl, PHP_URL_HOST));
            if ($host === $siteHost) {
                $this->response->redirect($decoded, false);
                return;
            }

            $html = Plugin::renderTemplate('goto.php', [
                'mode'       => 'external',
                'title'      => '即将离开本站',
                'message'    => '外部链接安全性未知，请注意核实域名与账号财产安全。',
                'targetUrl'  => $decoded,
                'backUrl'    => $siteUrl . '/',
                'site_url'   => $siteUrl,
                'site_title' => (string) $this->options->title,
            ]);
            if ($html === '') {
                $html = $this->renderFallbackNotice('即将离开本站', '目标地址：' . $decoded, $decoded);
            }
            $this->response->throwContent($html, 'text/html; charset=utf-8');
            return;
        }

        $this->response->redirect($siteUrl . '/', false);
    }

    /**
     * 支付异步通知与同步跳回：/pay/callback/[gateway]/[action]
     */
    public function payCallback(): void
    {
        Db::ensureTables();
        $this->noCacheHeaders();

        $gatewayName = strtolower(trim((string) $this->request->get('gateway', '')));
        $actionName = strtolower(trim((string) $this->request->get('action', 'notify')));
        $params = array_merge($_GET, $_POST);
        $rawBody = (string) @file_get_contents('php://input');

        $gw = GatewayManager::getByCallbackRoute($gatewayName, $actionName, $params);
        if ($gw === null) {
            $this->response->setStatus(404);
            $this->response->throwContent('unknown gateway', 'text/plain; charset=utf-8');
            return;
        }

        $isReturn = ($actionName === 'return');
        $verify = $gw->verifyCallback($params, $rawBody, $actionName);
        $tradeNo = trim((string) ($verify['trade_no'] ?? ''));

        if (!empty($verify['ok']) && $tradeNo !== '') {
            OrderService::completeOrder(
                $tradeNo,
                (string) ($verify['pay_trade_no'] ?? ($gatewayName . '-' . Db::now())),
                isset($verify['paid_amount']) ? $verify['paid_amount'] : null,
                0
            );
        }

        if ($isReturn) {
            $order = ($tradeNo !== '') ? OrderService::getByTradeNo($tradeNo) : null;
            if (is_array($order) && (int) $order['pay_status'] === OrderService::STATUS_PAID) {
                if (!$this->user->hasLogin() && (string) Db::setting('shop_mode', 'all') === 'all' && (int) $order['cid'] > 0) {
                    CryptoService::signGuestOrderCookie((int) $order['cid'], (string) $order['order_trade_no']);
                }
                CryptoService::clearCurrentOrderCookie();
                $this->response->redirect(OrderService::buildBackUrl($order), false);
                return;
            }
            $siteUrl = rtrim((string) $this->options->siteUrl, '/');
            $this->response->redirect($siteUrl . '/', false);
            return;
        }

        $ack = (string) ($verify['ack'] ?? 'fail');
        $mime = (strpos($ack, '<xml>') === 0) ? 'application/xml; charset=utf-8' : 'text/plain; charset=utf-8';
        $this->response->throwContent($ack, $mime);
    }

    private function buildUserMenus(bool $shopEnabled): array
    {
        $menus = [
            'profile' => ['title' => '基本信息', 'icon' => 'user'],
        ];
        if ($shopEnabled) {
            $menus['coin']  = ['title' => '我的余额', 'icon' => 'coins'];
            $menus['vip']   = ['title' => '我的会员', 'icon' => 'gem'];
            $menus['order'] = ['title' => '我的订单', 'icon' => 'bag'];
            $menus['down']  = ['title' => '下载记录', 'icon' => 'download'];
        }
        $menus['fav'] = ['title' => '我的收藏', 'icon' => 'star'];
        if ($shopEnabled && Db::setting('shop_aff_enabled', true)) {
            $menus['aff'] = ['title' => '我的推广', 'icon' => 'share'];
        }
        if (Db::setting('shop_tickets_enabled', true)) {
            $menus['ticket'] = ['title' => '我的工单', 'icon' => 'ticket'];
        }
        if (Db::setting('shop_tougao_enabled', true)) {
            $menus['tougao'] = ['title' => '我的投稿', 'icon' => 'edit'];
        }
        return $menus;
    }

    private function noCacheHeaders(): void
    {
        $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->response->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    private function renderFallbackNotice(string $title, string $msg, string $backUrl): string
    {
        $t = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $m = htmlspecialchars($msg, ENT_QUOTES, 'UTF-8');
        $b = htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8');
        return '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
             . '<title>' . $t . '</title></head><body style="font-family:system-ui,sans-serif;max-width:520px;margin:80px auto;padding:24px;text-align:center">'
             . '<h2>' . $t . '</h2><p style="color:#475569">' . $m . '</p>'
             . '<p><a href="' . $b . '" style="display:inline-block;padding:8px 20px;background:#2563eb;color:#fff;text-decoration:none;border-radius:8px">返回</a></p>'
             . '</body></html>';
    }
}

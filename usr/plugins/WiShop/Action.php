<?php

namespace TypechoPlugin\WiShop;

require_once __DIR__ . '/Db.php';
Db::bootstrap();

use TypechoPlugin\WiShop\Gateways\GatewayManager;
use TypechoPlugin\WiShop\Gateways\UsdtTrc20Gateway;
use TypechoPlugin\WiShop\Services\AffiliateService;
use TypechoPlugin\WiShop\Services\CdkService;
use TypechoPlugin\WiShop\Services\CryptoService;
use TypechoPlugin\WiShop\Services\DashboardService;
use TypechoPlugin\WiShop\Services\DownloadService;
use TypechoPlugin\WiShop\Services\OrderService;
use TypechoPlugin\WiShop\Services\PriceService;
use TypechoPlugin\WiShop\Services\TicketService;
use TypechoPlugin\WiShop\Services\VipService;
use TypechoPlugin\WiShop\Services\WalletService;
use Utils\PasswordHash;
use Widget\ActionInterface;
use Widget\Base;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * WiShop 统一动作入口：/action/wishop?do=<action>
 *
 * 响应包络：{"ok": bool, "code": int, "msg": string, "data": array}
 * 严格兼容 PHP 7.4。
 */
class Action extends Base implements ActionInterface
{
    private const PUBLIC_ACTIONS = [
        'captcha-img',
        'pay-select',
        'pay-create',
        'pay-check',
    ];

    private const USER_ACTIONS = [
        'cdk-redeem',
        'checkin',
        'aff-withdraw',
        'ticket-create',
        'ticket-delete',
        'profile-save',
        'profile-email',
        'profile-password',
        'profile-avatar',
        'fav-toggle',
    ];

    private const ADMIN_ACTIONS = [
        'admin-order-repair',
        'admin-order-delete',
        'admin-cdk-generate',
        'admin-cdk-export',
        'admin-cdk-delete',
        'admin-aff-status',
        'admin-aff-delete',
        'admin-down-delete',
        'admin-ticket-reply',
        'admin-ticket-delete',
        'admin-manual-pay',
        'admin-bulk-edit',
        'admin-cleanup',
        'admin-settings-save',
        'admin-settings-export',
        'admin-settings-import',
    ];

    public function action()
    {
        Db::ensureTables();
        $do = trim((string) $this->request->get('do', ''));

        if ($do === 'captcha-img') {
            $this->captchaImg();
            return;
        }

        if (in_array($do, self::PUBLIC_ACTIONS, true)) {
            $this->dispatchPublic($do);
            return;
        }

        if (in_array($do, self::USER_ACTIONS, true)) {
            if (!$this->user->hasLogin()) {
                $this->json(false, 401, '请先登录后再操作');
            }
            $this->dispatchUser($do);
            return;
        }

        if (in_array($do, self::ADMIN_ACTIONS, true)) {
            if (!$this->user->pass('administrator', true)) {
                $this->json(false, 403, '需要管理员权限');
            }
            if ($do !== 'admin-settings-export') {
                $this->verifyAdminCsrf();
            }
            $this->dispatchAdmin($do);
            return;
        }

        $this->json(false, 404, '未知接口动作');
    }

    /* ---------------------------------------------------------------------
     * 公开接口（支付收银台 / 建单 / 轮询 / 验证码）
     * ------------------------------------------------------------------- */

    private function dispatchPublic(string $do): void
    {
        switch ($do) {
            case 'pay-select':
                $this->paySelect();
                break;
            case 'pay-create':
                $this->payCreate();
                break;
            case 'pay-check':
                $this->payCheck();
                break;
        }
    }

    /**
     * 自研零依赖 SVG 图形验证码（HMAC 签名校验，无 Session 依赖）
     */
    private function captchaImg(): void
    {
        $chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $code = '';
        for ($i = 0; $i < 4; $i++) {
            $code .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $exp = time() + 300;
        $sig = hash_hmac('sha256', strtolower($code) . '|' . $exp, Db::securityKey());
        $token = $exp . '.' . substr($sig, 0, 32);

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="40" viewBox="0 0 120 40">'
             . '<rect width="120" height="40" rx="6" fill="#f1f5f9"/>';
        for ($i = 0; $i < 5; $i++) {
            $x1 = random_int(0, 120);
            $y1 = random_int(0, 40);
            $x2 = random_int(0, 120);
            $y2 = random_int(0, 40);
            $svg .= '<line x1="' . $x1 . '" y1="' . $y1 . '" x2="' . $x2 . '" y2="' . $y2 . '" stroke="#cbd5e1" stroke-width="1"/>';
        }
        $colors = ['#2563eb', '#0f766e', '#b45309', '#be123c'];
        for ($i = 0; $i < 4; $i++) {
            $x = 16 + $i * 25 + random_int(-3, 3);
            $y = 28 + random_int(-3, 3);
            $rot = random_int(-15, 15);
            $c = $colors[$i % count($colors)];
            $svg .= '<text x="' . $x . '" y="' . $y . '" fill="' . $c . '" font-family="monospace" font-size="22" font-weight="700" transform="rotate(' . $rot . ' ' . $x . ' ' . $y . ')">' . $code[$i] . '</text>';
        }
        $svg .= '</svg>';

        $this->json(true, 0, 'ok', [
            'img'   => 'data:image/svg+xml;base64,' . base64_encode($svg),
            'token' => $token,
        ]);
    }

    private function verifyCaptcha(string $inputCode, string $token): bool
    {
        $inputCode = strtolower(trim($inputCode));
        $token = trim($token);
        if ($inputCode === '' || $token === '' || strpos($token, '.') === false) {
            return false;
        }
        list($expStr, $sig) = explode('.', $token, 2);
        $exp = (int) $expStr;
        if ($exp < time()) {
            return false;
        }
        $expected = substr(hash_hmac('sha256', $inputCode . '|' . $exp, Db::securityKey()), 0, 32);
        return hash_equals($expected, $sig);
    }

    private function paySelect(): void
    {
        if (!Db::isEnabled()) {
            $this->json(false, 403, '商城功能未开启');
        }
        $uid = $this->currentUid();
        $cid = max(0, (int) $this->request->get('cid', $this->request->get('post_id', 0)));
        $orderType = max(1, (int) $this->request->get('order_type', OrderService::ORDER_TYPE_POST));

        if (($orderType === OrderService::ORDER_TYPE_RECHARGE || $orderType === OrderService::ORDER_TYPE_VIP) && $uid <= 0) {
            $this->json(false, 401, '请登录后继续操作');
        }
        if ($uid <= 0 && (string) Db::setting('shop_mode', 'all') !== 'all') {
            $this->json(false, 401, '请登录后购买');
        }
        if ($orderType === OrderService::ORDER_TYPE_POST && $cid > 0) {
            $uPrice = PriceService::getUserPostPrice($uid, $cid);
            if ($uPrice === false) {
                $this->json(false, 403, '普通用户不可购买该资源，请升级 VIP 会员');
            }
        }

        $gateways = GatewayManager::availableForOrder($orderType, $uid > 0);
        if (empty($gateways)) {
            $this->json(false, 422, '站长暂未开启可用支付通道');
        }

        $html = Plugin::renderTemplate('widgets/pay-select-modal.php', [
            'cid'        => $cid,
            'order_type' => $orderType,
            'gateways'   => $gateways,
            'balance'    => $uid > 0 ? WalletService::getBalance($uid) : 0.0,
            'coin_name'  => (string) Db::setting('shop_coin_name', '金币'),
            'logged_in'  => ($uid > 0),
        ]);
        if ($html === '') {
            $btns = '';
            foreach ($gateways as $gw) {
                $btns .= '<button type="button" class="ws-pay-item" data-pay-type="' . (int) $gw['pay_type'] . '">'
                       . htmlspecialchars((string) $gw['label'], ENT_QUOTES, 'UTF-8') . '</button>';
            }
            $html = '<div class="ws-pay-select">' . $btns . '</div>';
        }

        $this->json(true, 0, 'ok', [
            'html'     => $html,
            'gateways' => $gateways,
        ]);
    }

    private function payCreate(): void
    {
        if (!Db::isEnabled()) {
            $this->json(false, 403, '商城功能未开启');
        }
        if (!$this->checkRateLimit('pay_create', 20, 60)) {
            $this->json(false, 429, '下单过于频繁，请稍后再试');
        }

        $uid = $this->currentUid();
        $cid = max(0, (int) $this->request->get('cid', $this->request->get('post_id', 0)));
        $orderType = (int) $this->request->get('order_type', OrderService::ORDER_TYPE_POST);
        $orderInfoKey = trim((string) $this->request->get('order_info', ''));
        $payType = (int) $this->request->get('pay_type', $this->request->get('pay_type_id', 0));
        $couponCode = trim((string) $this->request->get('coupon_code', ''));

        if (!in_array($orderType, [1, 2, 3, 4], true)) {
            $this->json(false, 422, '订单类型无效');
        }
        if (($orderType === OrderService::ORDER_TYPE_RECHARGE || $orderType === OrderService::ORDER_TYPE_VIP) && $uid <= 0) {
            $this->json(false, 401, '请先登录后操作');
        }
        if ($uid <= 0 && (string) Db::setting('shop_mode', 'all') !== 'all') {
            $this->json(false, 401, '请先登录后购买');
        }

        $gw = GatewayManager::getByPayType($payType);
        if ($gw === null || !$gw->isEnabled()) {
            $this->json(false, 422, '所选支付通道未开启或配置不完整');
        }

        $ip = $this->clientIp();
        $orderInfo = [
            'aff_id' => AffiliateService::resolveOrderAffUid($uid),
            'ip'     => $ip,
        ];
        $orderPriceRmb = 0.0;
        $payPriceRmb = 0.0;

        if ($orderType === OrderService::ORDER_TYPE_POST) {
            $post = Db::db()->fetchRow(
                Db::db()->select('cid', 'status')->from('table.contents')->where('cid = ?', $cid)
            );
            if (!is_array($post) || (string) $post['status'] !== 'publish') {
                $this->json(false, 404, '文章不存在或已下架');
            }
            $prices = PriceService::calcPostPrices($cid);
            $userCoinPrice = PriceService::getUserPostPrice($uid, $cid);
            if ($userCoinPrice === false) {
                $this->json(false, 403, '普通用户禁止购买该资源，请开通 VIP');
            }
            if ((float) $userCoinPrice <= 0) {
                $this->json(false, 422, '该资源当前可免费获取，无需支付');
            }
            $finalCoin = (float) $userCoinPrice;
            if ($couponCode !== '') {
                $cRes = CdkService::applyDiscountCoupon($couponCode, $finalCoin);
                if (!$cRes['ok']) {
                    $this->json(false, 422, (string) $cRes['msg']);
                }
                $finalCoin = (float) $cRes['final_coin'];
                $orderInfo['coupon_code'] = $couponCode;
                $orderInfo['coupon_discount'] = (float) $cRes['discount_coin'];
            }
            $fields = PriceService::getPostShopFields($cid);
            $orderInfo['vip_rate'] = $fields['shop_vip_rate'];
            $orderPriceRmb = PriceService::convertAmount((float) $prices['default'], 'rmb');
            $payPriceRmb = PriceService::convertAmount($finalCoin, 'rmb');
        } elseif ($orderType === OrderService::ORDER_TYPE_RECHARGE) {
            $coinAmt = (int) $orderInfoKey;
            $minCoin = (int) Db::setting('shop_coin_pay_min', 1);
            $maxCoin = (int) Db::setting('shop_coin_pay_max', 9999);
            $coinName = (string) Db::setting('shop_coin_name', '金币');
            if ($coinAmt <= 0 || $coinAmt < $minCoin || $coinAmt > $maxCoin) {
                $this->json(false, 422, sprintf('充值数量须在 %d ~ %d %s之间', $minCoin, $maxCoin, $coinName));
            }
            $cid = 0;
            $orderPriceRmb = PriceService::convertAmount((float) $coinAmt, 'rmb');
            $payPriceRmb = $orderPriceRmb;
            $orderInfo['coin_amount'] = $coinAmt;
        } elseif ($orderType === OrderService::ORDER_TYPE_VIP) {
            $dayNum = (int) $orderInfoKey;
            $packages = VipService::getPackages();
            if (!isset($packages[$dayNum])) {
                $this->json(false, 422, '所选 VIP 套餐不存在');
            }
            if (VipService::getUserVipType($uid) === 'boosvip') {
                $this->json(false, 422, '您已拥有永久会员最高权限，无需重复开通');
            }
            $pkg = $packages[$dayNum];
            $cid = 0;
            $orderPriceRmb = PriceService::convertAmount((float) $pkg['coin_price'], 'rmb');
            $payPriceRmb = $orderPriceRmb;
            $orderInfo['vip_type'] = $pkg['type'];
            $orderInfo['vip_day'] = $pkg['day_num'];
        }

        if ($payPriceRmb <= 0) {
            $this->json(false, 422, '计算支付金额异常');
        }

        $created = OrderService::createOrder([
            'cid'        => $cid,
            'uid'        => $uid,
            'order_type' => $orderType,
            'order_price'=> $orderPriceRmb,
            'pay_price'  => $payPriceRmb,
            'pay_type'   => $payType,
            'order_info' => $orderInfo,
        ]);
        if (!$created['ok'] || empty($created['order'])) {
            $this->json(false, 500, (string) ($created['msg'] ?: '订单创建失败'));
        }

        $order = $created['order'];
        $init = $gw->initiate($order, [
            'ip'        => $ip,
            'is_mobile' => $this->isMobileUa(),
        ]);
        if (empty($init['ok'])) {
            $this->json(false, 422, (string) ($init['msg'] ?: '发起支付失败'));
        }

        if ($init['method'] !== 'reload') {
            CryptoService::setCurrentOrderCookie((string) $order['order_trade_no'], 300);
        }

        $this->json(true, 0, (string) ($init['msg'] ?: 'ok'), [
            'method'   => (string) $init['method'],
            'trade_no' => (string) $order['order_trade_no'],
            'payload'  => (string) ($init['payload'] ?? ''),
        ]);
    }

    private function payCheck(): void
    {
        $tradeNo = trim((string) $this->request->get('trade_no', $this->request->get('num', '')));
        if ($tradeNo === '') {
            $this->json(false, 422, '缺少订单号', ['paid' => false, 'back_url' => '']);
        }
        $order = OrderService::getByTradeNo($tradeNo);
        if (!is_array($order)) {
            $this->json(false, 404, '订单不存在', ['paid' => false, 'back_url' => '']);
        }

        // 若为 USDT 且开启自动查链，实时核验一次
        if ((int) $order['pay_type'] === OrderService::PAY_TYPE_USDT && (int) $order['pay_status'] === OrderService::STATUS_UNPAID) {
            if (UsdtTrc20Gateway::autoCheckOrder($order)) {
                $order = OrderService::getByTradeNo($tradeNo) ?: $order;
            }
        }

        if ((int) $order['pay_status'] === OrderService::STATUS_PAID) {
            CryptoService::clearCurrentOrderCookie();
            if (!$this->user->hasLogin() && (string) Db::setting('shop_mode', 'all') === 'all' && (int) $order['cid'] > 0) {
                CryptoService::signGuestOrderCookie((int) $order['cid'], (string) $order['order_trade_no']);
            }
            $this->json(true, 0, '支付成功', [
                'paid'     => true,
                'back_url' => OrderService::buildBackUrl($order),
            ]);
        }

        $this->json(true, 0, '等待支付中', [
            'paid'     => false,
            'back_url' => '',
        ]);
    }

    /* ---------------------------------------------------------------------
     * 登录用户前台动作
     * ------------------------------------------------------------------- */

    private function dispatchUser(string $do): void
    {
        $uid = (int) $this->user->uid;
        switch ($do) {
            case 'cdk-redeem':
                if (!$this->checkRateLimit('cdk_redeem_' . $uid, 10, 60)) {
                    $this->json(false, 429, '尝试次数过多，请稍后再试');
                }
                $code = trim((string) $this->request->get('code', $this->request->get('cdk_code', '')));
                $captchaCode = trim((string) $this->request->get('captcha_code', ''));
                $captchaToken = trim((string) $this->request->get('captcha_token', ''));
                if ($captchaToken !== '' || $captchaCode !== '') {
                    if (!$this->verifyCaptcha($captchaCode, $captchaToken)) {
                        $this->json(false, 422, '图形验证码错误或已过期，请刷新重试');
                    }
                }
                $res = CdkService::redeem($uid, $code, $this->clientIp());
                $this->json(!empty($res['ok']), !empty($res['ok']) ? 0 : 422, (string) $res['msg'], [
                    'type'   => (int) ($res['type'] ?? 0),
                    'reload' => !empty($res['ok']),
                ]);
                break;

            case 'checkin':
                $res = WalletService::checkin($uid);
                $this->json(!empty($res['ok']), !empty($res['ok']) ? 0 : 422, (string) $res['msg'], [
                    'reward'  => (float) ($res['reward'] ?? 0),
                    'balance' => (float) ($res['balance'] ?? 0),
                ]);
                break;

            case 'aff-withdraw':
                if (!$this->checkRateLimit('aff_wd_' . $uid, 5, 60)) {
                    $this->json(false, 429, '操作过于频繁');
                }
                $res = AffiliateService::applyWithdraw($uid);
                $this->json(!empty($res['ok']), !empty($res['ok']) ? 0 : 422, (string) $res['msg'], [
                    'amount' => (string) ($res['amount'] ?? '0.00'),
                ]);
                break;

            case 'ticket-create':
                if (!$this->checkRateLimit('ticket_new_' . $uid, 5, 300)) {
                    $this->json(false, 429, '提交工单过于频繁，请稍后再试');
                }
                $type = (int) $this->request->get('type', 4);
                $title = (string) $this->request->get('title', '');
                $content = (string) $this->request->get('content', '');
                $file = isset($_FILES['file']) && is_array($_FILES['file']) ? $_FILES['file'] : null;
                $res = TicketService::create($uid, $type, $title, $content, $file);
                $this->json(!empty($res['ok']), !empty($res['ok']) ? 0 : 422, (string) $res['msg'], [
                    'id' => (int) ($res['id'] ?? 0),
                ]);
                break;

            case 'ticket-delete':
                $id = max(0, (int) $this->request->get('id', 0));
                $ok = TicketService::delete($id, $uid);
                $this->json($ok, $ok ? 0 : 403, $ok ? '工单已删除' : '删除失败或无权限', ['deleted' => $ok]);
                break;

            case 'profile-save':
                $screenName = trim(strip_tags((string) $this->request->get('screenName', $this->request->get('display_name', ''))));
                $qq = trim((string) $this->request->get('qq', $this->request->get('uc_lxqq', '')));
                $bio = trim(strip_tags((string) $this->request->get('bio', $this->request->get('description', ''))));
                if ($screenName !== '' && mb_strlen($screenName, 'UTF-8') <= 32) {
                    Db::db()->query(
                        Db::db()->update('table.users')->rows(['screenName' => $screenName])->where('uid = ?', $uid)
                    );
                }
                WalletService::updateProfileExtra($uid, $qq, $bio);
                $this->json(true, 0, '个人资料已保存', ['updated' => true]);
                break;

            case 'profile-email':
                $newEmail = trim((string) $this->request->get('new_email', $this->request->get('new_user_email', '')));
                if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
                    $this->json(false, 422, '请输入有效的邮箱地址');
                }
                $exists = Db::db()->fetchRow(
                    Db::db()->select('uid')->from('table.users')->where('mail = ? AND uid <> ?', $newEmail, $uid)
                );
                if (is_array($exists)) {
                    $this->json(false, 422, '该邮箱已被其他账号绑定');
                }
                Db::db()->query(
                    Db::db()->update('table.users')->rows(['mail' => $newEmail])->where('uid = ?', $uid)
                );
                $this->json(true, 0, '邮箱修改成功', ['updated' => true]);
                break;

            case 'profile-password':
                $old = (string) $this->request->get('old_password', '');
                $new1 = (string) $this->request->get('new_password', '');
                $new2 = (string) $this->request->get('confirm_password', $this->request->get('new_password2', ''));
                if (strlen($new1) < 6) {
                    $this->json(false, 422, '新密码长度不能少于 6 位');
                }
                if ($new1 !== $new2) {
                    $this->json(false, 422, '两次输入的新密码不一致');
                }
                $row = Db::db()->fetchRow(Db::db()->select('password')->from('table.users')->where('uid = ?', $uid));
                $storedHash = is_array($row) ? (string) ($row['password'] ?? '') : '';
                $hasher = new PasswordHash(8, true);
                if (!$hasher->checkPassword($old, $storedHash)) {
                    $this->json(false, 422, '原密码不正确');
                }
                $newHash = $hasher->hashPassword($new1);
                Db::db()->query(
                    Db::db()->update('table.users')->rows(['password' => $newHash])->where('uid = ?', $uid)
                );
                $this->json(true, 0, '密码修改成功，请重新登录', ['updated' => true]);
                break;

            case 'profile-avatar':
                $this->handleAvatarUpload($uid);
                break;

            case 'fav-toggle':
                $cid = max(0, (int) $this->request->get('cid', $this->request->get('post_id', 0)));
                $add = (int) $this->request->get('add', $this->request->get('is_add', 1)) === 1;
                $res = WalletService::toggleFavorite($uid, $cid, $add);
                $this->json(!empty($res['ok']), !empty($res['ok']) ? 0 : 422, (string) $res['msg'], [
                    'favorited' => (bool) $res['favorited'],
                    'count'     => (int) $res['count'],
                ]);
                break;
        }
    }

    private function handleAvatarUpload(int $uid): void
    {
        if (!isset($_FILES['file']) || !is_array($_FILES['file']) || (int) ($_FILES['file']['error'] ?? 1) !== UPLOAD_ERR_OK) {
            $this->json(false, 422, '请选择要上传的头像图片');
        }
        $file = $_FILES['file'];
        if ((int) ($file['size'] ?? 0) > 1048576) {
            $this->json(false, 422, '头像文件不能超过 1MB');
        }
        $info = @getimagesize((string) $file['tmp_name']);
        $mimeMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
        $mime = is_array($info) ? strtolower((string) ($info['mime'] ?? '')) : '';
        if (!isset($mimeMap[$mime])) {
            $this->json(false, 422, '仅支持 jpg/png/gif/webp 头像');
        }
        $dir = __TYPECHO_ROOT_DIR__ . '/usr/uploads/wishop-avatars';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $name = 'u' . $uid . '_' . time() . '.' . $mimeMap[$mime];
        $target = $dir . '/' . $name;
        if (!@move_uploaded_file((string) $file['tmp_name'], $target)) {
            $this->json(false, 500, '头像保存失败');
        }
        $siteUrl = rtrim((string) $this->options->siteUrl, '/');
        $avatarUrl = $siteUrl . '/usr/uploads/wishop-avatars/' . $name;

        // 同步写入 WiAdmin user_meta（若存在）及返回给前台
        try {
            if (class_exists('\\TypechoPlugin\\WiAdmin\\Db')) {
                $tbl = Db::db()->getPrefix() . 'wi_user_meta';
                $exists = Db::db()->fetchRow(Db::db()->select('uid')->from($tbl)->where('uid = ?', $uid));
                if ($exists) {
                    Db::db()->query(Db::db()->update($tbl)->rows(['avatar' => $avatarUrl])->where('uid = ?', $uid));
                }
            }
        } catch (\Throwable $e) {
            // ignore optional mirror
        }

        $this->json(true, 0, '头像上传成功', ['avatar_url' => $avatarUrl]);
    }

    /* ---------------------------------------------------------------------
     * 管理员后台动作（全部强制 administrator + CSRF）
     * ------------------------------------------------------------------- */

    private function dispatchAdmin(string $do): void
    {
        $adminUid = (int) $this->user->uid;

        switch ($do) {
            case 'admin-order-repair':
                $tradeNo = trim((string) $this->request->get('trade_no', $this->request->get('order_trade_no', '')));
                $res = OrderService::completeOrder($tradeNo, 'MANUAL-' . Db::now(), null, $adminUid);
                $this->json(!empty($res['ok']), !empty($res['ok']) ? 0 : 422, (string) $res['msg'], ['order' => $res['order'] ?? null]);
                break;

            case 'admin-order-delete':
                $ids = $this->parseIdsParam();
                $res = OrderService::deleteOrders($ids);
                $msg = sprintf('成功删除 %d 条未支付/失效订单', (int) $res['deleted']);
                if ($res['skipped'] > 0) {
                    $msg .= sprintf('（已自动保护跳过 %d 条已支付订单）', (int) $res['skipped']);
                }
                $this->json($res['deleted'] > 0, $res['deleted'] > 0 ? 0 : 422, $msg, $res);
                break;

            case 'admin-cdk-generate':
                $type = (int) $this->request->get('type', 1);
                $count = (int) $this->request->get('count', 10);
                $expiry = (int) $this->request->get('expiry_day', 30);
                $amount = (float) $this->request->get('amount', 0);
                $info = trim((string) $this->request->get('info', $this->request->get('vip_type', '')));
                $prefix = trim((string) $this->request->get('prefix', ''));
                $res = CdkService::batchGenerate($type, $count, $expiry, $amount, $info, $prefix);
                $this->json(!empty($res['ok']), !empty($res['ok']) ? 0 : 422, (string) $res['msg'], $res);
                break;

            case 'admin-cdk-export':
                $type = (int) $this->request->get('type', 0);
                $count = (int) $this->request->get('count', 50);
                $codes = CdkService::exportUnused($type, $count);
                $this->json(true, 0, sprintf('共导出 %d 张未使用有效卡券', count($codes)), [
                    'count' => count($codes),
                    'codes' => $codes,
                    'text'  => implode("\n", $codes),
                ]);
                break;

            case 'admin-cdk-delete':
                $deleted = CdkService::deleteUnused($this->parseIdsParam());
                $this->json($deleted > 0, $deleted > 0 ? 0 : 422, $deleted > 0 ? "成功删除 {$deleted} 张未使用卡券" : '未删除任何记录（已使用卡券受保护）', ['deleted' => $deleted]);
                break;

            case 'admin-aff-status':
                $status = (int) $this->request->get('status', 0);
                $updated = AffiliateService::batchUpdateStatus($this->parseIdsParam(), $status);
                $this->json($updated > 0, $updated > 0 ? 0 : 422, "成功更新 {$updated} 条推广记录状态", ['updated' => $updated]);
                break;

            case 'admin-aff-delete':
                $deleted = AffiliateService::deleteUnsettled($this->parseIdsParam());
                $this->json($deleted > 0, $deleted > 0 ? 0 : 422, $deleted > 0 ? "成功删除 {$deleted} 条未提现记录" : '未删除任何记录（仅允许删除未提现记录）', ['deleted' => $deleted]);
                break;

            case 'admin-down-delete':
                $deleted = DownloadService::deleteLogs($this->parseIdsParam());
                $this->json($deleted > 0, $deleted > 0 ? 0 : 422, "成功删除 {$deleted} 条下载日志", ['deleted' => $deleted]);
                break;

            case 'admin-ticket-reply':
                $id = (int) $this->request->get('id', 0);
                $reply = (string) $this->request->get('reply_content', '');
                $status = (int) $this->request->get('status', TicketService::STATUS_REPLIED);
                $res = TicketService::replyByAdmin($id, $adminUid, $reply, $status);
                $this->json(!empty($res['ok']), !empty($res['ok']) ? 0 : 422, (string) $res['msg']);
                break;

            case 'admin-ticket-delete':
                $ids = $this->parseIdsParam();
                $deleted = 0;
                foreach ($ids as $id) {
                    if (TicketService::delete($id)) {
                        $deleted++;
                    }
                }
                $this->json($deleted > 0, $deleted > 0 ? 0 : 422, "成功删除 {$deleted} 条工单（含关联附件）", ['deleted' => $deleted]);
                break;

            case 'admin-manual-pay':
                $this->handleAdminManualPay($adminUid);
                break;

            case 'admin-bulk-edit':
                $scope = (string) $this->request->get('scope', 'cb');
                $cids = $this->parseIdsParam('cids');
                if (empty($cids)) {
                    $cids = $this->parseIdsParam('id');
                }
                $mid = max(0, (int) $this->request->get('mid', 0));
                $fields = [
                    'shop_price'           => $this->request->get('shop_price', ''),
                    'shop_vip_rate'        => $this->request->get('shop_vip_rate', ''),
                    'shop_boosvip_free'    => $this->request->get('shop_boosvip_free', ''),
                    'shop_close_novip_pay' => $this->request->get('shop_close_novip_pay', ''),
                    'shop_status'          => $this->request->get('shop_status', ''),
                ];
                $res = DashboardService::bulkEditPosts($cids, $fields, $scope === 'all', $mid);
                $this->json(!empty($res['ok']), !empty($res['ok']) ? 0 : 422, (string) $res['msg'], $res);
                break;

            case 'admin-cleanup':
                $hook = trim((string) $this->request->get('hook', ''));
                $days = max(0, (int) $this->request->get('days', 0));
                $res = DashboardService::runCleanup($hook, $days);
                $this->json(!empty($res['ok']), !empty($res['ok']) ? 0 : 422, (string) $res['msg'], $res);
                break;

            case 'admin-settings-save':
                $this->handleAdminSettingsSave();
                break;

            case 'admin-settings-export':
                $data = Db::exportSettings();
                $this->json(true, 0, '已导出脱敏配置', ['settings' => $data, 'json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)]);
                break;

            case 'admin-settings-import':
                $rawJson = (string) $this->request->get('json', '');
                $decoded = json_decode($rawJson, true);
                if (!is_array($decoded)) {
                    $this->json(false, 422, 'JSON 格式无效，无法导入');
                }
                $saved = Db::importSettings($decoded);
                $this->json(true, 0, '配置导入成功并已刷新缓存', ['settings' => $saved]);
                break;
        }
    }

    private function handleAdminManualPay(int $adminUid): void
    {
        $searchType = trim((string) $this->request->get('search_type', 'id'));
        $userSearch = trim((string) $this->request->get('user_search', ''));
        $payType = trim((string) $this->request->get('pay_type', ''));
        $vipDay = (int) $this->request->get('vip_day', $this->request->get('pay_vip_type', 0));
        $amount = round(abs((float) $this->request->get('amount', 0)), 2);
        $remark = trim((string) $this->request->get('remark', ''));

        if ($userSearch === '') {
            $this->json(false, 422, '请输入目标用户信息');
        }
        $db = Db::db();
        if ($searchType === 'id') {
            $uRow = $db->fetchRow($db->select('uid', 'name', 'screenName')->from('table.users')->where('uid = ?', (int) $userSearch));
        } elseif ($searchType === 'mail' || $searchType === 'email') {
            $uRow = $db->fetchRow($db->select('uid', 'name', 'screenName')->from('table.users')->where('mail = ?', $userSearch));
        } else {
            $uRow = $db->fetchRow($db->select('uid', 'name', 'screenName')->from('table.users')->where('name = ?', $userSearch));
        }
        if (!is_array($uRow)) {
            $this->json(false, 404, '未找到匹配的用户');
        }
        $targetUid = (int) $uRow['uid'];

        if ($payType === 'revip') {
            $res = VipService::grantVip($targetUid, $vipDay, $adminUid, 'admin');
            $this->json(!empty($res['ok']), !empty($res['ok']) ? 0 : 422, sprintf('UID %d 会员已更新为 %s（到期：%s）', $targetUid, $res['vip_type'], $res['end_date']), $res);
            return;
        }
        if ($payType === 'recharge') {
            if ($amount <= 0) {
                $this->json(false, 422, '请输入大于 0 的充值金额');
            }
            $res = WalletService::changeBalance($targetUid, $amount, '+', 'admin_recharge', 'ADM-' . Db::now(), $adminUid, $remark ?: '后台手动充值');
            $this->json(!empty($res['ok']), !empty($res['ok']) ? 0 : 422, sprintf('UID %d 充值成功：原余额 %s -> 现余额 %s', $targetUid, $res['before'], $res['after']), $res);
            return;
        }
        if ($payType === 'deduction') {
            if ($amount <= 0) {
                $this->json(false, 422, '请输入大于 0 的扣减金额');
            }
            $res = WalletService::changeBalance($targetUid, $amount, '-', 'admin_deduct', 'ADM-' . Db::now(), $adminUid, $remark ?: '后台手动扣减');
            $this->json(!empty($res['ok']), !empty($res['ok']) ? 0 : 422, $res['ok'] ? sprintf('UID %d 扣减成功：原余额 %s -> 现余额 %s', $targetUid, $res['before'], $res['after']) : (string) $res['msg'], $res);
            return;
        }

        $this->json(false, 422, '请选择有效的操作类型（revip/recharge/deduction）');
    }

    private function handleAdminSettingsSave(): void
    {
        $payload = $this->request->get('payload', null);
        if (is_string($payload) && $payload !== '') {
            $decoded = json_decode($payload, true);
            $input = is_array($decoded) ? $decoded : [];
        } elseif (is_array($payload)) {
            $input = $payload;
        } else {
            $input = $_POST;
            unset($input['_'], $input['do'], $input['group']);
        }

        // 支持前端将复杂重复器以 JSON 字符串提交
        foreach (['shop_vip_groups', 'shop_vip_packages', 'shop_vip_agreement', 'shop_aff_withdraw_desc', 'default_shop_downurls', 'default_shop_extra_info'] as $jsonKey) {
            if (isset($input[$jsonKey]) && is_string($input[$jsonKey])) {
                $trimmed = trim($input[$jsonKey]);
                if ($trimmed !== '' && ($trimmed[0] === '[' || $trimmed[0] === '{')) {
                    $dec = json_decode($trimmed, true);
                    if (is_array($dec)) {
                        $input[$jsonKey] = $dec;
                    }
                }
            }
        }

        $group = trim((string) $this->request->get('group', ''));
        if ($group === 'import') {
            if (empty($input)) {
                $this->json(false, 422, '导入配置 JSON 格式无效或为空');
            }
            $saved = Db::importSettings($input);
            $this->json(true, 0, '商城配置导入成功（已自动保留现有支付密钥）并已刷新缓存', ['settings' => $saved]);
            return;
        }

        $saved = Db::saveSettings($input);
        $this->json(true, 0, '商城设置已保存并刷新全站缓存', ['settings' => $saved]);
    }

    /* ---------------------------------------------------------------------
     * 辅助方法（CSRF、限流、IP、JSON 输出）
     * ------------------------------------------------------------------- */

    private function verifyAdminCsrf(): void
    {
        $token = trim((string) $this->request->get('_', ''));
        if ($token === '' && !empty($_SERVER['HTTP_X_WISHOP_NONCE'])) {
            $token = trim((string) $_SERVER['HTTP_X_WISHOP_NONCE']);
        }
        $referer = (string) $this->request->getReferer();
        $siteUrl = rtrim((string) $this->options->siteUrl, '/');
        $validRef = ($token !== '' && $referer !== '' && hash_equals($this->security->getToken($referer), $token));
        $validAct = ($token !== '' && hash_equals($this->security->getToken($siteUrl . '/action/wishop'), $token));
        if (!$validRef && !$validAct) {
            $this->json(false, 403, '安全令牌无效或已过期，请刷新页面重试');
        }
    }

    private function parseIdsParam(string $key = 'ids'): array
    {
        $raw = $this->request->get($key, null);
        if ($raw === null && $key === 'ids') {
            $raw = $this->request->get('id', []);
        }
        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $v) {
            $i = (int) $v;
            if ($i > 0) {
                $out[] = $i;
            }
        }
        return array_values(array_unique($out));
    }

    private function checkRateLimit(string $bucket, int $maxHits, int $windowSec): bool
    {
        $key = 'rl_' . $bucket . '_' . md5($this->clientIp());
        $cur = (int) (Db::cacheGet($key) ?: 0);
        if ($cur >= $maxHits) {
            return false;
        }
        Db::cacheSet($key, $cur + 1, $windowSec);
        return true;
    }

    private function currentUid(): int
    {
        return $this->user->hasLogin() ? (int) $this->user->uid : 0;
    }

    private function clientIp(): string
    {
        return substr((string) $this->request->getIp(), 0, 64);
    }

    private function isMobileUa(): bool
    {
        $ua = strtolower((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        return (strpos($ua, 'mobile') !== false || strpos($ua, 'android') !== false || strpos($ua, 'iphone') !== false);
    }

    private function json(bool $ok, int $code, string $msg, array $data = []): void
    {
        if ($code >= 400 && $code < 600) {
            $this->response->setStatus($code);
        }
        $this->response->setHeader('X-Content-Type-Options', 'nosniff');
        $this->response->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate');
        $this->response->throwJson([
            'ok'   => $ok,
            'code' => $code,
            'msg'  => $msg,
            'data' => $data,
        ]);
    }
}

<?php

namespace TypechoPlugin\WiAdmin\Actions;

use Typecho\Common;
use TypechoPlugin\WiAdmin\Action;
use TypechoPlugin\WiAdmin\Db;
use Utils\PasswordHash;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 前台统一登录 / 注册 Modal 动作处理器
 *
 * 负责：auth-login, auth-register
 * 严格复用 Typecho 密码哈希与登录会话机制，完整联动 WiAdmin 封禁与防爆破锁定保护。
 */
class AuthActions
{
    public static function handle(Action $action, string $do): void
    {
        if (!$action->getRequest()->isPost()) {
            $action->json(['ok' => false, 'message' => '仅支持 POST 请求。'], 405);
        }

        if ($do === 'auth-login') {
            self::login($action);
            return;
        }
        if ($do === 'auth-register') {
            self::register($action);
            return;
        }

        $action->json(['ok' => false, 'message' => '未知认证操作。'], 404);
    }

    /**
     * 前台 AJAX 登录
     */
    private static function login(Action $action): void
    {
        $request = $action->getRequest();
        $user = $action->getUser();
        $options = $action->getOptions();
        $db = $action->getDb();

        $redirect = self::safeRedirect((string) $request->get('referer', ''), (string) $options->siteUrl, (string) $options->adminUrl);

        if ($user->hasLogin()) {
            $action->json([
                'ok'       => true,
                'message'  => '您已处于登录状态。',
                'redirect' => $redirect,
                'user'     => [
                    'uid'        => (int) $user->uid,
                    'name'       => (string) $user->name,
                    'screenName' => (string) $user->screenName,
                ],
            ]);
        }

        $name = trim((string) $request->get('name', ''));
        $password = (string) $request->get('password', '');
        $remember = (string) $request->get('remember', '1') === '1';
        $ip = (string) $request->getIp();

        $themeOpts = Db::themeOptions();
        if (array_key_exists('enable_user_login', $themeOpts) && empty($themeOpts['enable_user_login'])) {
            $action->json(['ok' => false, 'message' => '当前站点暂未开放前台登录。'], 403);
        }

        if ($name === '' || $password === '') {
            $action->json(['ok' => false, 'message' => '请输入用户名（或邮箱）与密码。'], 400);
        }

        if (!empty($themeOpts['enable_img_captcha'])) {
            require_once dirname(__DIR__) . '/services/CaptchaService.php';
            $capCode = trim((string) $request->get('captcha_code', ''));
            if (!\TypechoPlugin\WiAdmin\Services\CaptchaService::verifyImage($capCode, 'login', true)) {
                $action->json(['ok' => false, 'message' => '图形验证码错误或已过期，请刷新重试。'], 400);
            }
        }

        // 1. 校验 IP / 用户名防爆破锁定
        $remain = Db::isLocked('ip', $ip);
        if ($remain <= 0) {
            $remain = Db::isLocked('user', $name);
        }
        if ($remain > 0) {
            $minutes = max(1, (int) ceil($remain / 60));
            $action->json(['ok' => false, 'message' => '登录尝试次数过多，请 ' . $minutes . ' 分钟后再试。'], 429);
        }

        // 2. 可选 Turnstile 校验（仅当请求携带令牌或后台已启用且站点配置完整时）
        $turnstileError = self::verifyTurnstileIfNeeded($request, $ip);
        if ($turnstileError !== null) {
            $action->json(['ok' => false, 'message' => $turnstileError], 403);
        }

        // 3. 登录前封禁检查（兼容用户名或邮箱登录）
        $found = $db->fetchRow(
            $db->select('uid', 'name')->from('table.users')
                ->where('name = ? OR mail = ?', $name, $name)
                ->limit(1)
        );
        if ($found) {
            $banMsg = self::checkBanMessage((int) $found['uid']);
            if ($banMsg !== null) {
                $action->json(['ok' => false, 'message' => $banMsg], 403);
            }
        }

        // 4. 调用 Typecho 原生登录校验并写入安全会话 Cookie
        $expire = $remember ? 30 * 86400 : 0;
        $valid = $user->login($name, $password, false, $expire);

        if (!$valid) {
            Db::recordLoginFailure($name, $ip);
            $action->json(['ok' => false, 'message' => '用户名或密码不正确。'], 401);
        }

        // 5. 二次确认封禁状态，防止并发封禁漏网
        $uid = (int) $user->uid;
        $banMsg = self::checkBanMessage($uid);
        if ($banMsg !== null) {
            $user->logout();
            $action->json(['ok' => false, 'message' => $banMsg], 403);
        }

        Db::recordLoginSuccess($uid, (string) $user->name, $ip);
        require_once dirname(__DIR__) . '/services/NotifyService.php';
        \TypechoPlugin\WiAdmin\Services\NotifyService::onUserEvent('login', [
            'uid'        => $uid,
            'name'       => (string) $user->name,
            'screenName' => (string) $user->screenName,
            'mail'       => (string) $user->mail,
        ], $ip);

        $action->json([
            'ok'       => true,
            'message'  => '登录成功，正在刷新页面…',
            'redirect' => $redirect,
            'user'     => [
                'uid'        => $uid,
                'name'       => (string) $user->name,
                'screenName' => (string) $user->screenName,
            ],
        ]);
    }

    /**
     * 前台 AJAX 注册
     */
    private static function register(Action $action): void
    {
        $request = $action->getRequest();
        $user = $action->getUser();
        $options = $action->getOptions();
        $db = $action->getDb();

        $redirect = self::safeRedirect((string) $request->get('referer', ''), (string) $options->siteUrl, (string) $options->adminUrl);

        if ($user->hasLogin()) {
            $action->json([
                'ok'       => true,
                'message'  => '您已登录。',
                'redirect' => $redirect,
            ]);
        }

        $themeOpts = Db::themeOptions();
        if (
            empty($options->allowRegister)
            || (string) Db::setting('auth_modal_register_enabled', '1') !== '1'
            || (array_key_exists('enable_user_register', $themeOpts) && empty($themeOpts['enable_user_register']))
        ) {
            $action->json(['ok' => false, 'message' => '当前站点暂未开放用户注册。'], 403);
        }

        // 蜜罐反机器注册
        if (trim((string) $request->get('website_hp', '')) !== '') {
            $action->json(['ok' => false, 'message' => '注册验证失败。'], 400);
        }

        // 同 IP 注册限频（60 秒）
        if (!$action->checkRateLimit('auth_register', 60)) {
            $action->json(['ok' => false, 'message' => '操作过于频繁，请稍后再试。'], 429);
        }

        $ip = (string) $request->getIp();
        $turnstileError = self::verifyTurnstileIfNeeded($request, $ip);
        if ($turnstileError !== null) {
            $action->json(['ok' => false, 'message' => $turnstileError], 403);
        }

        if (!empty($themeOpts['enable_img_captcha'])) {
            require_once dirname(__DIR__) . '/services/CaptchaService.php';
            $capCode = trim((string) $request->get('captcha_code', ''));
            if (!\TypechoPlugin\WiAdmin\Services\CaptchaService::verifyImage($capCode, 'register', true)) {
                $action->json(['ok' => false, 'message' => '图形验证码错误或已过期，请刷新重试。'], 400);
            }
        }

        $name = trim((string) $request->get('name', ''));
        $mail = trim((string) $request->get('mail', ''));
        $password = (string) $request->get('password', '');
        $confirm = (string) $request->get('confirm', '');

        if (!empty($themeOpts['enable_mail_captcha'])) {
            require_once dirname(__DIR__) . '/services/CaptchaService.php';
            $mailCode = trim((string) $request->get('mail_captcha_code', (string) $request->get('mail_captcha', '')));
            if (!\TypechoPlugin\WiAdmin\Services\CaptchaService::verifyMailCode($mail, $mailCode, true)) {
                $action->json(['ok' => false, 'message' => '邮箱验证码错误或已过期，请重新获取。'], 400);
            }
        }

        $nameLen = mb_strlen($name, 'UTF-8');
        if ($name === '' || $nameLen < 2 || $nameLen > 32) {
            $action->json(['ok' => false, 'message' => '用户名长度需为 2~32 个字符。'], 400);
        }
        if (preg_match('/[<>"\'`\/\\\\\s]/', $name)) {
            $action->json(['ok' => false, 'message' => '用户名不能包含空白或特殊符号。'], 400);
        }
        if ($mail === '' || strlen($mail) > 64 || !filter_var($mail, FILTER_VALIDATE_EMAIL)) {
            $action->json(['ok' => false, 'message' => '请填写有效的电子邮箱地址。'], 400);
        }
        if (strlen($password) < 6 || strlen($password) > 32) {
            $action->json(['ok' => false, 'message' => '密码长度需为 6~32 位。'], 400);
        }
        if ($password !== $confirm) {
            $action->json(['ok' => false, 'message' => '两次输入的密码不一致。'], 400);
        }

        $dupName = $db->fetchRow(
            $db->select('uid')->from('table.users')->where('name = ? OR screenName = ?', $name, $name)->limit(1)
        );
        if ($dupName) {
            $action->json(['ok' => false, 'message' => '该用户名已被占用，请更换。'], 409);
        }
        $dupMail = $db->fetchRow(
            $db->select('uid')->from('table.users')->where('mail = ?', $mail)->limit(1)
        );
        if ($dupMail) {
            $action->json(['ok' => false, 'message' => '该邮箱已被注册，请直接登录。'], 409);
        }

        $hasher = new PasswordHash(8, true);
        $now = (int) $options->time;
        if ($now <= 0) {
            $now = time();
        }

        $newUid = (int) $db->query($db->insert('table.users')->rows([
            'name'       => $name,
            'mail'       => $mail,
            'screenName' => $name,
            'password'   => $hasher->hashPassword($password),
            'url'        => '',
            'created'    => $now,
            'group'      => 'subscriber',
        ]));

        // 注册后自动写入登录会话
        $user->login($name, $password, false, 30 * 86400);
        if ($newUid > 0) {
            Db::recordLoginSuccess($newUid, $name, $ip);
            Db::log('user.register', 'user:' . $newUid, $name, $newUid, $name);
            require_once dirname(__DIR__) . '/services/NotifyService.php';
            \TypechoPlugin\WiAdmin\Services\NotifyService::onUserEvent('register', [
                'uid'        => $newUid,
                'name'       => $name,
                'screenName' => $name,
                'mail'       => $mail,
            ], $ip);
        }

        $action->json([
            'ok'       => true,
            'message'  => '注册成功，已自动登录！',
            'redirect' => $redirect,
            'user'     => [
                'uid'        => $newUid,
                'name'       => $name,
                'screenName' => $name,
            ],
        ]);
    }

    private static function checkBanMessage(int $uid): ?string
    {
        $meta = Db::isBanned($uid);
        if (empty($meta['banned'])) {
            return null;
        }
        $message = '该账号已被封禁';
        if ((int) $meta['banned_until'] > 0) {
            $message .= '，解除时间：' . date('Y-m-d H:i', (int) $meta['banned_until']);
        }
        if (trim((string) $meta['ban_reason']) !== '') {
            $message .= '，原因：' . trim((string) $meta['ban_reason']);
        }
        return $message;
    }

    private static function verifyTurnstileIfNeeded($request, string $ip): ?string
    {
        $token = trim((string) $request->get('cf_turnstile_response', (string) $request->get('cf-turnstile-response', '')));
        if ($token === '') {
            return null;
        }
        $secret = trim((string) Db::setting('turnstile_secret_key', ''));
        if ($secret === '') {
            return null;
        }
        $serviceFile = dirname(__DIR__) . '/services/AntiSpamService.php';
        if (is_file($serviceFile)) {
            require_once $serviceFile;
            $class = '\\TypechoPlugin\\WiAdmin\\Services\\AntiSpamService';
            if (class_exists($class) && method_exists($class, 'verifyTurnstile')) {
                return $class::verifyTurnstile($token, $ip) ? null : '人机校验未通过，请重试。';
            }
        }
        return null;
    }

    private static function safeRedirect(string $referer, string $siteUrl, string $adminUrl): string
    {
        $referer = trim($referer);
        if ($referer === '') {
            return $siteUrl;
        }
        if (strpos($referer, '/') === 0 && strpos($referer, '//') !== 0) {
            return (string) Common::safeUrl($referer);
        }
        if (($siteUrl !== '' && strpos($referer, $siteUrl) === 0) || ($adminUrl !== '' && strpos($referer, $adminUrl) === 0)) {
            return (string) Common::safeUrl($referer);
        }
        return $siteUrl;
    }
}

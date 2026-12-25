<?php

namespace TypechoPlugin\WiAdmin;

use Typecho\Cookie;
use Widget\Login;
use Widget\Notice;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 登录动作：在核心登录前执行 IP / 用户名锁定与封禁检查
 */
class LoginAction extends Login
{
    /**
     * 父类 Login::action() 通过 self::pluginHandle() 触发 loginSuccess / loginFailure，
     * 继承后默认 handle 会变成当前子类，导致核心注册的 Widget\Login 钩子失效。
     * 这里显式指回核心 handle，保证登录安全钩子正常执行。
     */
    public static function pluginHandle(): \Typecho\Plugin
    {
        return \Typecho\Plugin::factory('Widget\Login');
    }

    public function action()
    {
        // 若配置了后台登录安全口令，校验经由 /admin/login.php?security=... 签发的门禁 Cookie 或请求参数
        try {
            $opts = Db::themeOptions();
            $secret = trim((string) ($opts['admin_login_secret'] ?? ''));
            if ($secret !== '' && !$this->user->hasLogin()) {
                $param = trim((string) $this->request->get('security', ''));
                $expectedCookie = hash_hmac('sha256', 'login_gate|' . $secret, Db::securityKey());
                $cookieVal = isset($_COOKIE['wi_login_gate']) ? (string) $_COOKIE['wi_login_gate'] : '';
                $okParam = ($param !== '' && hash_equals($secret, $param));
                $okCookie = ($cookieVal !== '' && hash_equals($expectedCookie, $cookieVal));
                if (!$okParam && !$okCookie) {
                    Notice::alloc()->set('后台登录受安全口令保护，请通过带口令的登录地址访问。', 'error');
                    $this->response->goBack();
                }
            }
        } catch (\Throwable $e) {
        }

        $ip = (string) $this->request->getIp();
        $name = trim((string) $this->request->get('name'));

        $remain = Db::isLocked('ip', $ip);
        if ($remain <= 0 && $name !== '') {
            $remain = Db::isLocked('user', $name);
        }

        if ($remain > 0) {
            if ($name !== '') {
                Cookie::set('__typecho_remember_name', $name);
            }
            $minutes = max(1, (int) ceil($remain / 60));
            Notice::alloc()->set('登录尝试次数过多，请 ' . $minutes . ' 分钟后再试。', 'error');
            $this->response->goBack();
        }

        if ($name !== '') {
            $row = $this->db->fetchRow(
                $this->db->select('uid')->from('table.users')->where('name = ?', $name)->limit(1)
            );
            if ($row) {
                $meta = Db::isBanned((int) $row['uid']);
                if (!empty($meta['banned'])) {
                    Cookie::set('__typecho_remember_name', $name);
                    $message = '该账号已被封禁';
                    if ((int) $meta['banned_until'] > 0) {
                        $message .= '，解除时间：' . date('Y-m-d H:i', (int) $meta['banned_until']);
                    }
                    if (trim((string) $meta['ban_reason']) !== '') {
                        $message .= '，原因：' . $meta['ban_reason'];
                    }
                    Notice::alloc()->set($message, 'error');
                    $this->response->goBack();
                }
            }
        }

        parent::action();
    }
}

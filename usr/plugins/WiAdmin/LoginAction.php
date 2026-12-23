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

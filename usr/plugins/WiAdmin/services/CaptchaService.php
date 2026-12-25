<?php

namespace TypechoPlugin\WiAdmin\Services;

use TypechoPlugin\WiAdmin\Db;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 图形验证码 & 注册邮箱验证码服务（CaptchaService）
 *
 * - 零外部依赖：优先 GD 生成干扰线 PNG，不可用时无缝降级 SVG。
 * - 令牌以 HttpOnly Cookie + HMAC 签名存储（有效期 5 分钟，用完即废）。
 * - 严格兼容 PHP 7.4。
 */
class CaptchaService
{
    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    private const COOKIE_TTL = 300;
    private const MAIL_CODE_TTL = 600;

    /**
     * 规范化场景名
     */
    public static function normalizeScene(string $scene): string
    {
        $scene = strtolower(trim($scene));
        return $scene === 'register' ? 'register' : 'login';
    }

    /**
     * 生成图形验证码并写入签名 Cookie
     *
     * @return array{mime:string,body:string}
     */
    public static function generateImage(string $scene = 'login'): array
    {
        $scene = self::normalizeScene($scene);
        $code = self::randomCode(4);
        self::storeCookieToken($scene, $code);

        if (function_exists('imagecreatetruecolor') && function_exists('imagepng')) {
            $png = self::renderGdPng($code);
            if ($png !== '') {
                return ['mime' => 'image/png', 'body' => $png];
            }
        }

        return ['mime' => 'image/svg+xml; charset=UTF-8', 'body' => self::renderSvg($code)];
    }

    /**
     * 校验图形验证码（默认校验后立即销毁 Cookie 防重放）
     */
    public static function verifyImage(string $input, string $scene = 'login', bool $consume = true): bool
    {
        $scene = self::normalizeScene($scene);
        $input = strtoupper(trim($input));
        if ($input === '' || strlen($input) > 8) {
            return false;
        }

        $cookieName = 'wi_cap_' . $scene;
        $raw = isset($_COOKIE[$cookieName]) ? (string) $_COOKIE[$cookieName] : '';
        if ($consume) {
            self::clearCookieToken($scene);
        }
        if ($raw === '' || strpos($raw, '.') === false) {
            return false;
        }

        $parts = explode('.', $raw, 2);
        $exp = (int) ($parts[0] ?? 0);
        $sig = (string) ($parts[1] ?? '');
        if ($exp < time() || $sig === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $scene . '|' . $exp . '|' . $input, Db::securityKey());
        return hash_equals($expected, $sig);
    }

    /**
     * 发送 6 位注册邮箱验证码（带 IP 与邮箱双重 60s 限频）
     *
     * @return array{ok:bool,message:string}
     */
    public static function sendMailCode(string $mail, string $ip): array
    {
        $mail = trim($mail);
        if ($mail === '' || strlen($mail) > 64 || !filter_var($mail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => '请先填写有效的电子邮箱地址。'];
        }

        $normMail = strtolower($mail);
        $ipKey = 'rl_mcap_ip_' . md5($ip);
        $mailKey = 'rl_mcap_mail_' . md5($normMail);
        if (Db::cacheGet($ipKey) !== null || Db::cacheGet($mailKey) !== null) {
            return ['ok' => false, 'message' => '验证码发送过于频繁，请 60 秒后再试。'];
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $hash = hash_hmac('sha256', $normMail . '|' . $code, Db::securityKey());

        require_once __DIR__ . '/NotifyService.php';
        $sendRes = NotifyService::sendMailCodeEmail($mail, $code);
        if (empty($sendRes['ok'])) {
            return [
                'ok'      => false,
                'message' => '邮件发送失败：' . (string) ($sendRes['message'] ?? '请检查站点 SMTP 配置'),
            ];
        }

        Db::cacheSet('reg_mcap_' . md5($normMail), [
            'hash'     => $hash,
            'exp'      => time() + self::MAIL_CODE_TTL,
            'attempts' => 0,
        ], self::MAIL_CODE_TTL);
        Db::cacheSet($ipKey, 1, 60);
        Db::cacheSet($mailKey, 1, 60);

        return ['ok' => true, 'message' => '验证码已发送至您的邮箱，10 分钟内有效。'];
    }

    /**
     * 校验 6 位注册邮箱验证码
     */
    public static function verifyMailCode(string $mail, string $code, bool $consume = true): bool
    {
        $normMail = strtolower(trim($mail));
        $code = trim($code);
        if ($normMail === '' || !preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $cacheKey = 'reg_mcap_' . md5($normMail);
        $entry = Db::cacheGet($cacheKey);
        if (!is_array($entry) || empty($entry['hash']) || (int) ($entry['exp'] ?? 0) < time()) {
            return false;
        }

        $attempts = (int) ($entry['attempts'] ?? 0);
        if ($attempts >= 5) {
            Db::cacheFlush($cacheKey);
            return false;
        }

        $expected = hash_hmac('sha256', $normMail . '|' . $code, Db::securityKey());
        if (!hash_equals((string) $entry['hash'], $expected)) {
            $entry['attempts'] = $attempts + 1;
            $remain = max(1, (int) $entry['exp'] - time());
            Db::cacheSet($cacheKey, $entry, $remain);
            return false;
        }

        if ($consume) {
            Db::cacheFlush($cacheKey);
        }
        return true;
    }

    private static function randomCode(int $length = 4): string
    {
        $chars = self::ALPHABET;
        $max = strlen($chars) - 1;
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $chars[random_int(0, $max)];
        }
        return $out;
    }

    private static function storeCookieToken(string $scene, string $code): void
    {
        $exp = time() + self::COOKIE_TTL;
        $sig = hash_hmac('sha256', $scene . '|' . $exp . '|' . strtoupper($code), Db::securityKey());
        $val = $exp . '.' . $sig;
        $cookieName = 'wi_cap_' . $scene;
        $_COOKIE[$cookieName] = $val;
        if (!headers_sent()) {
            $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
            setcookie($cookieName, $val, [
                'expires'  => $exp,
                'path'     => '/',
                'secure'   => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }

    private static function clearCookieToken(string $scene): void
    {
        $cookieName = 'wi_cap_' . $scene;
        unset($_COOKIE[$cookieName]);
        if (!headers_sent()) {
            $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
            setcookie($cookieName, '', [
                'expires'  => time() - 3600,
                'path'     => '/',
                'secure'   => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }

    private static function renderGdPng(string $code): string
    {
        $w = 120;
        $h = 40;
        $im = @imagecreatetruecolor($w, $h);
        if (!$im) {
            return '';
        }

        $bg = imagecolorallocate($im, 241, 245, 249);
        imagefilledrectangle($im, 0, 0, $w, $h, $bg);

        // 柔和干扰线
        for ($i = 0; $i < 5; $i++) {
            $lineColor = imagecolorallocate($im, random_int(160, 215), random_int(170, 220), random_int(190, 235));
            imageline($im, random_int(0, $w), random_int(0, $h), random_int(0, $w), random_int(0, $h), $lineColor);
        }

        // 噪点
        for ($i = 0; $i < 45; $i++) {
            $dotColor = imagecolorallocate($im, random_int(150, 210), random_int(160, 215), random_int(180, 230));
            imagesetpixel($im, random_int(0, $w - 1), random_int(0, $h - 1), $dotColor);
        }

        // 逐字绘制（内置字体缩放 + 轻微错位）
        $len = strlen($code);
        $palette = [
            [33, 99, 232],
            [15, 23, 42],
            [79, 70, 229],
            [14, 116, 144],
        ];
        for ($i = 0; $i < $len; $i++) {
            $rgb = $palette[$i % count($palette)];
            $fg = imagecolorallocate($im, $rgb[0], $rgb[1], $rgb[2]);
            $x = 16 + $i * 24 + random_int(-3, 3);
            $y = 10 + random_int(-3, 5);
            imagestring($im, 5, $x, $y, $code[$i], $fg);
            // 轻微加粗
            imagestring($im, 5, $x + 1, $y, $code[$i], $fg);
        }

        ob_start();
        imagepng($im);
        $png = (string) ob_get_clean();
        imagedestroy($im);
        return $png;
    }

    private static function renderSvg(string $code): string
    {
        $lines = '';
        for ($i = 0; $i < 4; $i++) {
            $x1 = random_int(0, 120);
            $y1 = random_int(0, 40);
            $x2 = random_int(0, 120);
            $y2 = random_int(0, 40);
            $lines .= '<line x1="' . $x1 . '" y1="' . $y1 . '" x2="' . $x2 . '" y2="' . $y2 . '" stroke="#cbd5e1" stroke-width="1.2"/>';
        }
        $chars = '';
        $colors = ['#2163e8', '#0f172a', '#4f46e5', '#0e7490'];
        for ($i = 0; $i < strlen($code); $i++) {
            $x = 18 + $i * 25 + random_int(-2, 2);
            $y = 28 + random_int(-3, 3);
            $rot = random_int(-14, 14);
            $c = $colors[$i % count($colors)];
            $ch = htmlspecialchars($code[$i], ENT_QUOTES, 'UTF-8');
            $chars .= '<text x="' . $x . '" y="' . $y . '" fill="' . $c . '" font-family="ui-monospace,Menlo,monospace" font-size="22" font-weight="700" transform="rotate(' . $rot . ' ' . $x . ' ' . $y . ')">' . $ch . '</text>';
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="40" viewBox="0 0 120 40">'
            . '<rect width="120" height="40" rx="6" fill="#f1f5f9"/>'
            . $lines . $chars . '</svg>';
    }
}

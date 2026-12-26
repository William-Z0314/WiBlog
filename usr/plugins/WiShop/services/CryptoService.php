<?php

namespace TypechoPlugin\WiShop\Services;

use TypechoPlugin\WiShop\Db;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 加密签名、游客凭证 Cookie、安全下载令牌与推广 ID 编码服务
 *
 * 采用 Encrypt-then-MAC（AES-128-CBC + HMAC-SHA256），杜绝 Padding Oracle 与 Cookie 伪造。
 * 严格兼容 PHP 7.4。
 */
class CryptoService
{
    public const GUEST_COOKIE_PREFIX = '_wi_post_payed_';
    public const ORDER_COOKIE_NAME = '_wi_current_order_num';
    public const AFF_COOKIE_NAME = '_wi_aff';

    public static function encryptString(string $plain): string
    {
        $secret = Db::securityKey();
        $encKey = substr(hash('sha256', 'enc:' . $secret, true), 0, 16);
        $macKey = hash('sha256', 'mac:' . $secret, true);
        $iv = random_bytes(16);

        $cipher = openssl_encrypt($plain, 'AES-128-CBC', $encKey, OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            throw new \RuntimeException('WiShop encrypt failed');
        }
        $body = $iv . $cipher;
        $mac = hash_hmac('sha256', $body, $macKey, true);
        return self::base64UrlEncode($mac . $body);
    }

    public static function decryptString(string $token): ?string
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }
        $raw = self::base64UrlDecode($token);
        if ($raw === false || strlen($raw) < 49) { // 32B MAC + 16B IV + >=1B cipher
            return null;
        }

        $secret = Db::securityKey();
        $encKey = substr(hash('sha256', 'enc:' . $secret, true), 0, 16);
        $macKey = hash('sha256', 'mac:' . $secret, true);

        $mac = substr($raw, 0, 32);
        $body = substr($raw, 32);
        $calcMac = hash_hmac('sha256', $body, $macKey, true);
        if (!hash_equals($calcMac, $mac)) {
            return null;
        }

        $iv = substr($body, 0, 16);
        $cipher = substr($body, 16);
        $plain = openssl_decrypt($cipher, 'AES-128-CBC', $encKey, OPENSSL_RAW_DATA, $iv);
        return ($plain === false) ? null : $plain;
    }

    public static function encodeUid(int $uid): string
    {
        if ($uid <= 0) {
            return '';
        }
        $secret = Db::securityKey();
        $encKey = substr(hash('sha256', 'uid:' . $secret, true), 0, 16);
        $iv = substr(hash('sha256', 'uid-iv:' . $secret . ':' . $uid, true), 0, 16);
        $plain = base_convert((string) $uid, 10, 36);
        $cipher = openssl_encrypt($plain, 'AES-128-CBC', $encKey, OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            return (string) $uid;
        }
        return bin2hex($iv . $cipher);
    }

    public static function decodeUid(string $raw): int
    {
        $raw = trim($raw);
        if ($raw === '') {
            return 0;
        }
        if (ctype_digit($raw)) {
            return max(0, (int) $raw);
        }
        if (!ctype_xdigit($raw) || (strlen($raw) % 2) !== 0 || strlen($raw) < 34) {
            return 0;
        }
        $bin = @hex2bin($raw);
        if ($bin === false || strlen($bin) < 17) {
            return 0;
        }
        $secret = Db::securityKey();
        $encKey = substr(hash('sha256', 'uid:' . $secret, true), 0, 16);
        $iv = substr($bin, 0, 16);
        $cipher = substr($bin, 16);
        $plain = openssl_decrypt($cipher, 'AES-128-CBC', $encKey, OPENSSL_RAW_DATA, $iv);
        if ($plain === false || $plain === '' || !preg_match('/^[0-9a-z]+$/', $plain)) {
            return 0;
        }
        $uid = (int) base_convert($plain, 36, 10);
        return $uid > 0 ? $uid : 0;
    }

    public static function signGuestOrderCookie(int $cid, string $tradeNo, int $ttl = 2592000): void
    {
        if ($cid <= 0 || $tradeNo === '') {
            return;
        }
        $expireDays = (int) Db::setting('shop_post_pay_expire_day', 0);
        if ($expireDays > 0) {
            $ttl = min($ttl, $expireDays * 86400);
        }
        $payload = json_encode(['cid' => $cid, 'no' => $tradeNo, 'iat' => time()]);
        $token = self::encryptString((string) $payload);
        self::setCookie(self::GUEST_COOKIE_PREFIX . $cid, $token, $ttl, true);
    }

    public static function verifyGuestOrderCookie(int $cid): ?string
    {
        if ($cid <= 0) {
            return null;
        }
        $name = self::GUEST_COOKIE_PREFIX . $cid;
        $raw = isset($_COOKIE[$name]) ? trim((string) $_COOKIE[$name]) : '';
        if ($raw === '') {
            return null;
        }
        $plain = self::decryptString($raw);
        if ($plain === null) {
            return null;
        }
        $data = json_decode($plain, true);
        if (!is_array($data) || (int) ($data['cid'] ?? 0) !== $cid || empty($data['no'])) {
            return null;
        }
        return (string) $data['no'];
    }

    public static function setCurrentOrderCookie(string $tradeNo, int $ttl = 300): void
    {
        self::setCookie(self::ORDER_COOKIE_NAME, $tradeNo, $ttl, false);
    }

    public static function clearCurrentOrderCookie(): void
    {
        self::setCookie(self::ORDER_COOKIE_NAME, '', -3600, false);
    }

    public static function makeDownloadToken(int $cid, int $downKey, int $ttl = 7200): string
    {
        $exp = time() + max(60, $ttl);
        $nonce = bin2hex(random_bytes(4));
        $payload = $cid . '|' . $downKey . '|' . $exp . '|' . $nonce;
        return self::encryptString($payload);
    }

    public static function parseDownloadToken(string $token): ?array
    {
        $plain = self::decryptString($token);
        if ($plain === null) {
            return null;
        }
        $parts = explode('|', $plain);
        if (count($parts) < 3) {
            return null;
        }
        $cid = (int) $parts[0];
        $downKey = (int) $parts[1];
        $exp = (int) $parts[2];
        if ($cid <= 0 || $downKey < 0 || $exp < time()) {
            return null;
        }
        return [
            'cid'      => $cid,
            'down_key' => $downKey,
            'exp'      => $exp,
        ];
    }

    public static function setCookie(string $name, string $value, int $ttl, bool $httpOnly = true): void
    {
        $_COOKIE[$name] = $value;
        if (headers_sent()) {
            return;
        }
        $secure = self::isHttps();
        $expire = ($ttl > 0) ? (time() + $ttl) : (time() - 3600);
        setcookie($name, $value, [
            'expires'  => $expire,
            'path'     => '/',
            'secure'   => $secure,
            'httponly' => $httpOnly,
            'samesite' => 'Lax',
        ]);
    }

    public static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
            return true;
        }
        try {
            $siteUrl = (string) Options::alloc()->siteUrl;
            return strpos($siteUrl, 'https://') === 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * @return string|false
     */
    public static function base64UrlDecode(string $data)
    {
        $b64 = strtr($data, '-_', '+/');
        $pad = strlen($b64) % 4;
        if ($pad > 0) {
            $b64 .= str_repeat('=', 4 - $pad);
        }
        return base64_decode($b64, true);
    }
}

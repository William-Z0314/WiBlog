<?php

namespace TypechoPlugin\WiShop\Services;

use Typecho\Db as TypechoDb;
use TypechoPlugin\WiShop\Db;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 资源安全代理下载与每日配额控制服务
 *
 * 7 步安全防线：
 * 1. 解密验签 Token（含 TTL 有效期）
 * 2. 校验文章已发布
 * 3. 权限校验（已购=1 / 免费=true / 无权=false）
 * 4. 游客免费免登录开关校验
 * 5. 免费/VIP 每日去重配额校验（已单独付费不扣次、同篇同日不重扣）
 * 6. 写入下载日志 + 清理配额缓存
 * 7. 三路安全交付（特殊协议唤起 / 本地 usr/uploads realpath 校验 + 8192B 分块流式混淆文件名 / 外部 302）
 *
 * 严格兼容 PHP 7.4。
 */
class DownloadService
{
    /**
     * 统计用户今日通过免费/VIP 权限消耗的下载次数（按 cid 去重，排除已单独付费文章）
     */
    public static function getUserTodayUsedCount(int $uid): int
    {
        if ($uid <= 0) {
            return 0;
        }
        $range = Db::todayRange();
        $cacheKey = 'today_down_used_' . $uid . '_' . $range['date'];
        $cached = Db::cacheGet($cacheKey);
        if (is_numeric($cached)) {
            return (int) $cached;
        }

        $db = Db::db();
        $dTbl = Db::table('downloads');
        $oTbl = Db::table('orders');
        $sql = "SELECT COUNT(DISTINCT `d`.`cid`) AS cnt "
             . "FROM `{$dTbl}` AS `d` "
             . "LEFT JOIN `{$oTbl}` AS `o` "
             . "ON (`d`.`uid` = `o`.`uid` AND `d`.`cid` = `o`.`cid` AND `o`.`order_type` = 1 AND `o`.`pay_status` = 1) "
             . "WHERE `d`.`uid` = {$uid} AND `d`.`create_time` BETWEEN {$range['start']} AND {$range['end']} "
             . "AND `o`.`id` IS NULL";
        $row = $db->fetchRow($sql);
        $cnt = (int) ($row['cnt'] ?? 0);
        Db::cacheSet($cacheKey, $cnt, 300);
        return $cnt;
    }

    /**
     * 查询用户今日是否已下载过某篇文章（同篇同日不重复扣次）
     */
    public static function getUserTodayPostCount(int $uid, int $cid): int
    {
        if ($uid <= 0 || $cid <= 0) {
            return 0;
        }
        $range = Db::todayRange();
        $db = Db::db();
        $dTbl = Db::table('downloads');
        $row = $db->fetchRow(
            "SELECT COUNT(`id`) AS cnt FROM `{$dTbl}` WHERE `uid` = {$uid} AND `cid` = {$cid} "
            . "AND `create_time` BETWEEN {$range['start']} AND {$range['end']}"
        );
        return (int) ($row['cnt'] ?? 0);
    }

    public static function clearTodayUsedCache(int $uid): void
    {
        if ($uid <= 0) {
            return;
        }
        $range = Db::todayRange();
        Db::cacheDelete('today_down_used_' . $uid . '_' . $range['date']);
    }

    public static function addLog(int $uid, int $cid, string $ip, string $note = ''): bool
    {
        Db::db()->query(
            Db::db()->insert(Db::table('downloads'))->rows([
                'uid'         => max(0, $uid),
                'cid'         => max(0, $cid),
                'ip'          => substr(trim($ip), 0, 64),
                'note'        => substr(trim($note), 0, 255),
                'create_time' => Db::now(),
            ])
        );
        if ($uid > 0) {
            self::clearTodayUsedCache($uid);
        }
        Db::cacheDelete('ranking_down_num');
        return true;
    }

    /**
     * 前台用户最近 20 条下载记录（按 cid 分组聚合下载次数）
     */
    public static function listUserLogs(int $uid, int $limit = 20): array
    {
        if ($uid <= 0) {
            return [];
        }
        $limit = max(1, min(100, $limit));
        $db = Db::db();
        $dTbl = Db::table('downloads');
        $cTbl = $db->getPrefix() . 'contents';

        $sql = "SELECT `d`.`cid`, MAX(`d`.`create_time`) AS create_time, MAX(`d`.`ip`) AS ip, "
             . "COUNT(`d`.`id`) AS down_num, `c`.`title` AS post_title "
             . "FROM `{$dTbl}` AS `d` "
             . "LEFT JOIN `{$cTbl}` AS `c` ON `d`.`cid` = `c`.`cid` "
             . "WHERE `d`.`uid` = {$uid} "
             . "GROUP BY `d`.`cid` ORDER BY create_time DESC LIMIT {$limit}";
        return $db->fetchAll($sql) ?: [];
    }

    /**
     * 执行代理下载鉴权并交付结果：
     * - 本地文件：直接流式输出并 exit
     * - 外部 HTTP(S) 链接：返回 ['action'=>'redirect', 'url'=>...]
     * - 特殊协议（thunder/magnet/ed2k）：返回 ['action'=>'scheme', 'url'=>..., 'title'=>...]
     * - 拦截/异常：返回 ['action'=>'error', 'title'=>..., 'message'=>..., 'back_url'=>..., 'need_login'=>bool]
     */
    public static function resolveProxyDownload(string $token, int $uid, string $ip): array
    {
        $siteUrl = rtrim((string) Options::alloc()->siteUrl, '/');

        // Step 1: 解密验签 + TTL
        $parsed = CryptoService::parseDownloadToken($token);
        if ($parsed === null) {
            return [
                'action'     => 'error',
                'title'      => '下载链接无效或已过期',
                'message'    => '请返回文章页面刷新后重新获取下载链接。',
                'back_url'   => $siteUrl . '/',
                'need_login' => false,
            ];
        }

        $cid = (int) $parsed['cid'];
        $downKey = (int) $parsed['down_key'];
        $postUrl = OrderService::getPostPermalink($cid);

        // Step 2: 校验文章存在且已发布
        $post = Db::db()->fetchRow(
            Db::db()->select('cid', 'title', 'status', 'type')->from('table.contents')->where('cid = ?', $cid)
        );
        if (!is_array($post) || (string) ($post['status'] ?? '') !== 'publish') {
            return [
                'action'     => 'error',
                'title'      => '资源不存在或维护中',
                'message'    => '该文章已下架或暂不可访问，请返回其他页面重试。',
                'back_url'   => $siteUrl . '/',
                'need_login' => false,
            ];
        }

        // Step 3: 权限校验
        $payStatus = OrderService::getUserPayPostStatus($uid, $cid);
        if (!$payStatus) {
            return [
                'action'     => 'error',
                'title'      => '暂无下载权限',
                'message'    => '请先购买该资源或升级对应会员权限后再下载。',
                'back_url'   => $postUrl,
                'need_login' => false,
            ];
        }

        // Step 4: 游客访问免费资源时核查免登录开关
        if ($uid <= 0 && $payStatus === true && !Db::setting('shop_free_nologin_down', true)) {
            return [
                'action'     => 'error',
                'title'      => '请登录后下载',
                'message'    => '本站已设置免费资源需登录后方可下载，请先登录账号。',
                'back_url'   => $postUrl,
                'need_login' => true,
            ];
        }

        // Step 5: 免费/VIP 免费权限每日配额校验（单独购买 $payStatus === 1 不扣次）
        if ($payStatus === true && $uid > 0) {
            self::clearTodayUsedCache($uid);
            $todayPostCount = self::getUserTodayPostCount($uid, $cid);
            if ($todayPostCount <= 0) {
                $vipData = VipService::getUserVipData($uid);
                $remaining = (int) ($vipData['downnums']['not'] ?? 0);
                if ($remaining <= 0) {
                    return [
                        'action'     => 'error',
                        'title'      => '今日免费下载次数已达上限',
                        'message'    => sprintf(
                            '您当前为【%s】，每日可免费下载 %d 个资源，今日已用尽。请明日再来或升级 VIP 提升每日限额。',
                            $vipData['name'],
                            (int) $vipData['downnums']['total']
                        ),
                        'back_url'   => $postUrl,
                        'need_login' => false,
                    ];
                }
            }
        }

        // 读取目标资源地址
        $fields = PriceService::getPostShopFields($cid);
        $list = $fields['shop_downurls'];
        if (!isset($list[$downKey]) || empty($list[$downKey]['url'])) {
            return [
                'action'     => 'error',
                'title'      => '下载地址丢失',
                'message'    => '该资源链接未配置完整，请通过工单联系管理员修复。',
                'back_url'   => $postUrl,
                'need_login' => false,
            ];
        }

        $targetUrl = trim((string) $list[$downKey]['url']);
        $resName = (string) ($list[$downKey]['name'] ?? '资源下载');

        // Step 6: 写入下载日志
        self::addLog($uid, $cid, $ip, $resName);

        // Step 7: 三路交付
        $parsedUrl = parse_url($targetUrl);
        $scheme = isset($parsedUrl['scheme']) ? strtolower((string) $parsedUrl['scheme']) : '';
        $host = isset($parsedUrl['host']) ? strtolower((string) $parsedUrl['host']) : '';

        // 7a. 特殊客户端协议（thunder / magnet / ed2k / ftp）
        if ($scheme !== '' && !in_array($scheme, ['http', 'https'], true)) {
            if (!in_array($scheme, ['thunder', 'magnet', 'ed2k', 'ftp'], true)) {
                return [
                    'action'     => 'error',
                    'title'      => '不支持的下载协议',
                    'message'    => '出于安全原因，拒绝该协议类型的下载链接。',
                    'back_url'   => $postUrl,
                    'need_login' => false,
                ];
            }
            return [
                'action'   => 'scheme',
                'url'      => $targetUrl,
                'title'    => $resName,
                'back_url' => $postUrl,
            ];
        }

        // 7b. 本站相对路径或同域静态文件 -> 严格 realpath 校验在 usr/uploads/ 内流式代理下载
        $siteHost = strtolower((string) parse_url($siteUrl, PHP_URL_HOST));
        $isLocal = ($scheme === '' && $host === '') || ($host !== '' && $host === $siteHost);
        if ($isLocal) {
            $relPath = isset($parsedUrl['path']) ? rawurldecode((string) $parsedUrl['path']) : '';
            $ext = pathinfo($relPath, PATHINFO_EXTENSION);
            if ($relPath !== '' && $ext !== '') {
                $uploadsRoot = realpath(__TYPECHO_ROOT_DIR__ . '/usr/uploads');
                $candidate = realpath(__TYPECHO_ROOT_DIR__ . '/' . ltrim($relPath, '/'));
                if (
                    $uploadsRoot !== false
                    && $candidate !== false
                    && strpos($candidate, $uploadsRoot . DIRECTORY_SEPARATOR) === 0
                    && is_file($candidate)
                    && is_readable($candidate)
                ) {
                    return [
                        'action'    => 'stream_local',
                        'file_path' => $candidate,
                        'res_name'  => $resName,
                    ];
                }
            }
            // 同域非上传目录文件，安全拼装同域链接
            if ($scheme === '') {
                $targetUrl = $siteUrl . '/' . ltrim($targetUrl, '/');
            }
        }

        // 7c. 外部网盘 / 对象存储直链 -> 302 跳转
        return [
            'action' => 'redirect',
            'url'    => $targetUrl,
        ];
    }

    /**
     * 契约快捷入口：执行代理下载（本地流式 / 302 / 特殊协议）
     */
    public static function handleProxyDownload(string $token, int $uid = 0, string $ip = ''): array
    {
        $res = self::resolveProxyDownload($token, $uid, $ip);
        if ($res['action'] === 'stream_local' && !empty($res['file_path'])) {
            self::streamLocalFile((string) $res['file_path']);
        }
        return $res;
    }

    /**
     * 本地安全分块流式输出（8192B/块，按配置隐藏真实文件名）
     */
    public static function streamLocalFile(string $filePath): void
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return;
        }
        if (ini_get('zlib.output_compression')) {
            @ini_set('zlib.output_compression', 'Off');
        }
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }

        $base = basename($filePath);
        if (Db::setting('shop_down_real_basename', false)) {
            $downloadName = rawurlencode($base);
        } else {
            $ext = pathinfo($filePath, PATHINFO_EXTENSION);
            $obfuscated = substr(md5($base . Db::securityKey()), 8, 16);
            $downloadName = rawurlencode($ext !== '' ? ($obfuscated . '.' . $ext) : $obfuscated);
        }

        header('X-Robots-Tag: noindex, nofollow');
        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $downloadName . '"');
        header('Expires: 0');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . (string) filesize($filePath));

        $fp = fopen($filePath, 'rb');
        if ($fp !== false) {
            while (!feof($fp)) {
                echo fread($fp, 8192);
                flush();
            }
            fclose($fp);
        }
        exit;
    }

    public static function listAdmin(array $filters, int $page = 1, int $pageSize = 20): array
    {
        $page = max(1, $page);
        $pageSize = max(1, min(100, $pageSize));
        $db = Db::db();
        $dTbl = Db::table('downloads');
        $uTbl = $db->getPrefix() . 'users';
        $cTbl = $db->getPrefix() . 'contents';

        $where = ['1=1'];
        $search = trim((string) ($filters['s'] ?? ''));
        if ($search !== '') {
            $uid = AffiliateService::resolveUserIdFromSearch($search);
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
            if ($uid > 0) {
                $where[] = "(`d`.`uid` = {$uid} OR `d`.`cid` = {$uid})";
            } elseif (ctype_digit($search)) {
                $num = (int) $search;
                $where[] = "(`d`.`cid` = {$num} OR `d`.`uid` = {$num})";
            } else {
                $where[] = "(`d`.`ip` LIKE " . Db::quote($like) . " OR `d`.`note` LIKE " . Db::quote($like) . ")";
            }
        }

        $sortMap = [
            'id'          => '`d`.`id`',
            'uid'         => '`d`.`uid`',
            'cid'         => '`d`.`cid`',
            'create_time' => '`d`.`create_time`',
        ];
        $orderCol = $sortMap[(string) ($filters['orderby'] ?? 'id')] ?? '`d`.`id`';
        $orderDir = strtolower((string) ($filters['order'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';

        $whereSql = implode(' AND ', $where);
        $totalRow = $db->fetchRow("SELECT COUNT(`d`.`id`) AS cnt FROM `{$dTbl}` AS `d` WHERE {$whereSql}");
        $total = (int) ($totalRow['cnt'] ?? 0);
        $offset = ($page - 1) * $pageSize;

        $sql = "SELECT `d`.*, `u`.`name` AS user_name, `u`.`screenName` AS screen_name, `c`.`title` AS post_title "
             . "FROM `{$dTbl}` AS `d` "
             . "LEFT JOIN `{$uTbl}` AS `u` ON `d`.`uid` = `u`.`uid` "
             . "LEFT JOIN `{$cTbl}` AS `c` ON `d`.`cid` = `c`.`cid` "
             . "WHERE {$whereSql} ORDER BY {$orderCol} {$orderDir} LIMIT {$offset}, {$pageSize}";
        $items = $db->fetchAll($sql) ?: [];

        return [
            'items' => $items,
            'total' => $total,
            'page'  => $page,
            'pages' => (int) ceil($total / $pageSize),
        ];
    }

    public static function deleteLogs(array $ids): int
    {
        $clean = [];
        foreach ($ids as $id) {
            $v = (int) $id;
            if ($v > 0) {
                $clean[] = $v;
            }
        }
        if (empty($clean)) {
            return 0;
        }
        $db = Db::db();
        $tbl = Db::table('downloads');
        $in = implode(',', array_unique($clean));

        // 找出受影响的用户并清理今日配额缓存
        $rows = $db->fetchAll("SELECT DISTINCT `uid` FROM `{$tbl}` WHERE `id` IN ({$in})") ?: [];
        $deleted = (int) $db->query("DELETE FROM `{$tbl}` WHERE `id` IN ({$in})", TypechoDb::WRITE, TypechoDb::DELETE);
        foreach ($rows as $r) {
            self::clearTodayUsedCache((int) $r['uid']);
        }
        Db::cacheDelete('ranking_down_num');
        return $deleted;
    }
}

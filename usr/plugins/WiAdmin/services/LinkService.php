<?php

namespace TypechoPlugin\WiAdmin\Services;

use Typecho\Common;
use TypechoPlugin\WiAdmin\Db;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 友链管理、自助申请与死链巡检服务（#14）
 * 严格兼容 PHP 7.4
 */
class LinkService
{
    public const STATUSES = ['approved', 'pending', 'rejected'];

    /**
     * 查询友链列表（支持状态、分组、关键词筛选）
     */
    public static function listLinks(?string $status = null, string $group = '', string $keyword = ''): array
    {
        $validStatus = ($status !== null && in_array($status, self::STATUSES, true)) ? $status : null;
        $rows = Db::links($validStatus);
        $group = trim($group);
        $keyword = mb_strtolower(trim($keyword));

        if ($group === '' && $keyword === '') {
            return $rows;
        }

        return array_values(array_filter($rows, static function ($row) use ($group, $keyword) {
            if ($group !== '' && trim((string) ($row['group_name'] ?? '')) !== $group) {
                return false;
            }
            if ($keyword !== '') {
                $haystack = mb_strtolower(
                    (string) ($row['name'] ?? '') . ' '
                    . (string) ($row['url'] ?? '') . ' '
                    . (string) ($row['description'] ?? '') . ' '
                    . (string) ($row['group_name'] ?? '')
                );
                if (mb_strpos($haystack, $keyword) === false) {
                    return false;
                }
            }
            return true;
        }));
    }

    /**
     * 获取已通过审核的友链并按分组聚合（带 120 秒文件缓存）
     */
    public static function groupedApprovedLinks(): array
    {
        $cacheKey = 'links_approved_grouped';
        $cached = Db::cacheGet($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $rows = Db::links('approved');
        $grouped = [];
        foreach ($rows as $row) {
            $group = trim((string) ($row['group_name'] ?? ''));
            if ($group === '') {
                $group = '默认';
            }
            if (!isset($grouped[$group])) {
                $grouped[$group] = [];
            }
            $grouped[$group][] = $row;
        }

        Db::cacheSet($cacheKey, $grouped, 120);
        return $grouped;
    }

    /**
     * 统计各状态数量、异常数与已有分组名
     */
    public static function stats(): array
    {
        $all = Db::links(null);
        $counts = [
            'all'      => count($all),
            'approved' => 0,
            'pending'  => 0,
            'rejected' => 0,
            'dead'     => 0,
            'groups'   => [],
        ];
        $groupSet = [];
        foreach ($all as $row) {
            $st = (string) ($row['status'] ?? 'approved');
            if (isset($counts[$st])) {
                $counts[$st]++;
            }
            $http = (int) ($row['http_status'] ?? 0);
            if ($http === -1 || $http >= 400) {
                $counts['dead']++;
            }
            $g = trim((string) ($row['group_name'] ?? ''));
            if ($g !== '') {
                $groupSet[$g] = true;
            }
        }
        $counts['groups'] = array_keys($groupSet);
        return $counts;
    }

    /**
     * 校验 http/https URL（防止 javascript:/data: 等协议注入）
     */
    public static function validateHttpUrl(string $url, bool $allowEmpty = false): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return $allowEmpty ? '' : null;
        }
        if (!preg_match('#^https?://#i', $url)) {
            return null;
        }
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return null;
        }
        $safe = trim((string) Common::safeUrl($url));
        if ($safe === '' || !preg_match('#^https?://#i', $safe)) {
            return null;
        }
        return mb_substr($safe, 0, 255);
    }

    /**
     * 管理员保存友链（新增/编辑）
     */
    public static function saveLink(array $input, int $id = 0): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 80) {
            return ['ok' => false, 'message' => '请填写有效的站点名称（1-80 字）。'];
        }

        $url = self::validateHttpUrl((string) ($input['url'] ?? ''), false);
        if ($url === null) {
            return ['ok' => false, 'message' => '站点地址必须以 http:// 或 https:// 开头且格式有效。'];
        }

        $avatar = self::validateHttpUrl((string) ($input['avatar'] ?? ''), true);
        if ($avatar === null) {
            return ['ok' => false, 'message' => '图标/头像地址必须为有效的 http:// 或 https:// 链接。'];
        }

        $description = mb_substr(trim((string) ($input['description'] ?? '')), 0, 255);
        $groupName = mb_substr(trim((string) ($input['group_name'] ?? '')), 0, 40);
        if ($groupName === '') {
            $groupName = '默认';
        }
        $sort = (int) ($input['sort'] ?? 0);
        $status = (string) ($input['status'] ?? 'approved');
        if (!in_array($status, self::STATUSES, true)) {
            $status = 'approved';
        }

        $savedId = Db::saveLink([
            'name'        => mb_substr($name, 0, 80),
            'url'         => $url,
            'avatar'      => $avatar,
            'description' => $description,
            'group_name'  => $groupName,
            'sort'        => $sort,
            'status'      => $status,
        ], $id);

        Db::cacheFlush('links_');
        return ['ok' => true, 'id' => $savedId, 'name' => $name];
    }

    /**
     * 更新友链审核状态
     */
    public static function updateStatus(int $id, string $status): array
    {
        if ($id <= 0 || !in_array($status, self::STATUSES, true)) {
            return ['ok' => false, 'message' => '无效的参数或状态。'];
        }
        $existing = Db::link($id);
        if (!$existing) {
            return ['ok' => false, 'message' => '友链不存在。'];
        }
        Db::saveLink(['status' => $status], $id);
        Db::cacheFlush('links_');
        return ['ok' => true, 'id' => $id, 'name' => (string) $existing['name'], 'status' => $status];
    }

    /**
     * 删除友链
     */
    public static function deleteLink(int $id): array
    {
        if ($id <= 0) {
            return ['ok' => false, 'message' => '无效的友链 ID。'];
        }
        $existing = Db::link($id);
        if (!$existing) {
            return ['ok' => false, 'message' => '友链不存在。'];
        }
        Db::deleteLink($id);
        Db::cacheFlush('links_');
        return ['ok' => true, 'id' => $id, 'name' => (string) $existing['name']];
    }

    /**
     * 前台自助友链申请（写入 pending 待审核）
     */
    public static function submitApplication(array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $urlRaw = trim((string) ($input['url'] ?? ''));
        $avatarRaw = trim((string) ($input['avatar'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $groupName = trim((string) ($input['group_name'] ?? ''));

        if ($name === '' || mb_strlen($name) > 80) {
            return ['ok' => false, 'message' => '请填写有效的站点名称（1-80 字）。'];
        }
        $url = self::validateHttpUrl($urlRaw, false);
        if ($url === null) {
            return ['ok' => false, 'message' => '请填写以 http:// 或 https:// 开头的有效站点地址。'];
        }
        if ($description === '' || mb_strlen($description) > 255) {
            return ['ok' => false, 'message' => '请填写站点简介（1-255 字）。'];
        }
        $avatar = self::validateHttpUrl($avatarRaw, true);
        if ($avatar === null) {
            return ['ok' => false, 'message' => '站点图标地址必须为有效的 http:// 或 https:// 链接。'];
        }

        // 防重复提交相同站点 URL
        $normalizedTarget = rtrim(strtolower($url), '/');
        foreach (Db::links(null) as $row) {
            $existingUrl = rtrim(strtolower((string) ($row['url'] ?? '')), '/');
            if ($existingUrl !== '' && $existingUrl === $normalizedTarget) {
                $st = (string) ($row['status'] ?? '');
                if ($st === 'approved') {
                    return ['ok' => false, 'message' => '该站点已在友链列表中，无需重复申请。'];
                }
                if ($st === 'pending') {
                    return ['ok' => false, 'message' => '该站点已提交申请，正在等待站长审核。'];
                }
            }
        }

        $allowedGroups = ['默认', '技术博客', '个人博客', '云商伙伴', '推荐'];
        if ($groupName === '' || !in_array($groupName, $allowedGroups, true)) {
            $groupName = '默认';
        }

        $id = Db::saveLink([
            'name'        => mb_substr($name, 0, 80),
            'url'         => $url,
            'avatar'      => $avatar,
            'description' => mb_substr($description, 0, 255),
            'group_name'  => mb_substr($groupName, 0, 40),
            'sort'        => 100,
            'status'      => 'pending',
        ]);

        Db::cacheFlush('links_');
        return [
            'ok'      => true,
            'id'      => $id,
            'name'    => $name,
            'url'     => $url,
            'message' => '友链申请已提交，审核通过后将在友链页展示。',
        ];
    }

    /**
     * 校验目标主机是否公网可达（防止死链检测触发内网 SSRF）
     */
    private static function isPublicHttpTarget(string $url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }
        $scheme = strtolower((string) $parts['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') {
            return false;
        }
        $host = strtolower(trim((string) $parts['host'], '[]'));
        if ($host === '' || $host === 'localhost' || substr($host, -6) === '.local') {
            return false;
        }
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : @gethostbyname($host);
        if (!$ip || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /**
     * 使用 cURL 检测单个 URL 的 HTTP 状态码（5 秒超时，HEAD 失败回退轻 GET）
     */
    public static function probeUrlStatus(string $url): int
    {
        if (!self::isPublicHttpTarget($url)) {
            return -1;
        }
        if (!function_exists('curl_init')) {
            $ctx = stream_context_create([
                'http' => [
                    'method'          => 'HEAD',
                    'timeout'         => 5,
                    'ignore_errors'   => true,
                    'follow_location' => 1,
                    'max_redirects'   => 3,
                    'user_agent'      => 'WiBlog-LinkChecker/2.0',
                ],
                'ssl'  => [
                    'verify_peer'      => false,
                    'verify_peer_name' => false,
                ],
            ]);
            $headers = @get_headers($url, 0, $ctx);
            if (is_array($headers) && !empty($headers[0]) && preg_match('/HTTP\/\S+\s+(\d{3})/', (string) $headers[0], $m)) {
                return (int) $m[1];
            }
            return -1;
        }

        $code = self::curlStatus($url, true);
        // 部分站点拒绝 HEAD（返回 403/405/501 或 0），降级轻 GET 复核
        if ($code === 0 || $code === 403 || $code === 405 || $code === 501) {
            $getCode = self::curlStatus($url, false);
            if ($getCode > 0) {
                $code = $getCode;
            }
        }
        return $code > 0 ? $code : -1;
    }

    private static function curlStatus(string $url, bool $headOnly): int
    {
        $ch = curl_init($url);
        if ($ch === false) {
            return 0;
        }
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; WiBlog-LinkChecker/2.0)',
            CURLOPT_HTTPHEADER     => ['Accept: text/html,application/xhtml+xml,*/*;q=0.8'],
        ];
        if ($headOnly) {
            $opts[CURLOPT_NOBODY] = true;
        } else {
            $opts[CURLOPT_NOBODY] = false;
            $opts[CURLOPT_RANGE] = '0-1024';
        }
        curl_setopt_array($ch, $opts);
        @curl_exec($ch);
        $errNo = curl_errno($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        // CURLE_PARTIAL_FILE(18) 或带 Range 的 206 均视为可达
        if ($httpCode === 206) {
            return 200;
        }
        if ($errNo !== 0 && $httpCode === 0) {
            return 0;
        }
        return $httpCode;
    }

    /**
     * 巡检单条友链并写回数据库
     */
    public static function checkOne(int $id): array
    {
        $row = Db::link($id);
        if (!$row) {
            return ['ok' => false, 'message' => '友链不存在。'];
        }
        $start = microtime(true);
        $status = self::probeUrlStatus((string) $row['url']);
        $elapsed = (int) round((microtime(true) - $start) * 1000);
        $now = Db::now();

        Db::saveLink([
            'http_status'  => $status,
            'last_checked' => $now,
        ], $id);
        Db::cacheFlush('links_');

        $alive = ($status >= 200 && $status < 400);
        return [
            'ok'           => true,
            'id'           => $id,
            'name'         => (string) $row['name'],
            'url'          => (string) $row['url'],
            'http_status'  => $status,
            'alive'        => $alive,
            'last_checked' => $now,
            'elapsed_ms'   => $elapsed,
        ];
    }

    /**
     * 批量巡检友链（单批最多 50 条，防止超时）
     */
    public static function checkBatch(array $ids = [], ?string $status = 'approved'): array
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(60);
        }

        $targets = [];
        if (!empty($ids)) {
            foreach ($ids as $id) {
                $row = Db::link((int) $id);
                if ($row) {
                    $targets[] = $row;
                }
            }
        } else {
            $filter = ($status !== null && in_array($status, self::STATUSES, true)) ? $status : null;
            $targets = Db::links($filter);
        }

        $targets = array_slice($targets, 0, 50);
        $results = [];
        $aliveCount = 0;
        $deadCount = 0;

        foreach ($targets as $row) {
            $res = self::checkOne((int) $row['id']);
            if (!empty($res['ok'])) {
                if (!empty($res['alive'])) {
                    $aliveCount++;
                } else {
                    $deadCount++;
                }
                $results[] = $res;
            }
        }

        return [
            'ok'      => true,
            'total'   => count($results),
            'alive'   => $aliveCount,
            'dead'    => $deadCount,
            'results' => $results,
        ];
    }
}

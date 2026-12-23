<?php

namespace TypechoPlugin\WiAdmin\Services;

use TypechoPlugin\WiAdmin\Db;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 公开服务器探针状态拉取与归一化服务（#15）
 * 支持：manual / nezha (v0/v1) / komari / beszel / custom (json)
 * 走 Db::cacheSet 30 秒缓存防高频穿透；严格兼容 PHP 7.4。
 */
class ProbeService
{
    private const CACHE_KEY = 'probe_public_data';

    /**
     * 读取公开探针数据（自动走 30 秒文件缓存）
     */
    public static function getPublicData(bool $forceRefresh = false): array
    {
        $enabled = (string) Db::setting('probe_enabled', '0') === '1';
        $sourceType = strtolower(trim((string) Db::setting('probe_source_type', '')));
        if ($sourceType === '') {
            $sourceType = strtolower(trim((string) Db::setting('probe_type', 'manual')));
        }
        if ($sourceType === '') {
            $sourceType = 'manual';
        }

        $apiUrl = trim((string) Db::setting('probe_api_url', ''));
        if ($apiUrl === '') {
            $apiUrl = trim((string) Db::setting('probe_url', ''));
        }
        $apiToken = trim((string) Db::setting('probe_api_token', ''));
        if ($apiToken === '') {
            $apiToken = trim((string) Db::setting('probe_token', ''));
        }
        $ttl = max(10, min(300, (int) Db::setting('probe_cache_ttl', '30')));

        if (!$enabled) {
            return [
                'ok'         => true,
                'enabled'    => false,
                'configured' => false,
                'source'     => $sourceType,
                'updated'    => time(),
                'nodes'      => [],
                'message'    => '探针功能尚未启用，请在后台「集成扩展」开启并配置探针数据源。',
            ];
        }

        if (!$forceRefresh) {
            $cached = Db::cacheGet(self::CACHE_KEY);
            if (is_array($cached) && isset($cached['nodes']) && is_array($cached['nodes'])) {
                $cached['cached'] = true;
                return $cached;
            }
        }

        if ($sourceType === 'manual') {
            $rawJson = trim((string) Db::setting('probe_nodes_json', '[]'));
            $decoded = json_decode($rawJson, true);
            $nodes = is_array($decoded) ? self::normalizeList($decoded, 'manual') : [];
            $configured = !empty($nodes);
            $payload = [
                'ok'         => true,
                'enabled'    => true,
                'configured' => $configured,
                'source'     => 'manual',
                'updated'    => time(),
                'nodes'      => $nodes,
                'message'    => $configured ? '' : '当前使用手动节点模式，请先在后台填入节点 JSON 或切换远程探针 API。',
            ];
            Db::cacheSet(self::CACHE_KEY, $payload, $ttl);
            return $payload;
        }

        if ($apiUrl === '' || !preg_match('#^https?://#i', $apiUrl)) {
            return [
                'ok'         => true,
                'enabled'    => true,
                'configured' => false,
                'source'     => $sourceType,
                'updated'    => time(),
                'nodes'      => [],
                'message'    => '尚未配置有效的探针 API 地址（需以 http:// 或 https:// 开头）。',
            ];
        }

        $fetched = self::fetchRemoteJson($apiUrl, $apiToken, $sourceType);
        if (!$fetched['ok']) {
            $payload = [
                'ok'         => true,
                'enabled'    => true,
                'configured' => true,
                'source'     => $sourceType,
                'updated'    => time(),
                'nodes'      => [],
                'error'      => $fetched['message'],
                'message'    => $fetched['message'],
            ];
            Db::cacheSet(self::CACHE_KEY, $payload, min(15, $ttl));
            return $payload;
        }

        $nodes = self::normalizePayload($fetched['data'], $sourceType);
        $payload = [
            'ok'         => true,
            'enabled'    => true,
            'configured' => true,
            'source'     => $sourceType,
            'updated'    => time(),
            'nodes'      => $nodes,
            'message'    => empty($nodes) ? '探针接口已连通，但未返回任何节点数据。' : '',
        ];

        Db::cacheSet(self::CACHE_KEY, $payload, $ttl);
        return $payload;
    }

    /**
     * 服务端 5 秒超时 cURL 拉取探针 JSON
     */
    private static function fetchRemoteJson(string $url, string $token, string $sourceType): array
    {
        $headers = ['Accept: application/json'];
        if ($token !== '') {
            if ($sourceType === 'nezha_v0' || $sourceType === 'nezha') {
                // 哪吒 v0 支持原样 Token，若用户已带 Bearer 则保留
                $headers[] = 'Authorization: ' . $token;
            } else {
                $hasPrefix = preg_match('/^(Bearer|Token|Basic)\s+/i', $token) === 1;
                $headers[] = 'Authorization: ' . ($hasPrefix ? $token : ('Bearer ' . $token));
            }
        }

        $body = '';
        $httpCode = 0;
        $errMsg = '';

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return ['ok' => false, 'message' => 'cURL 初始化失败。'];
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT        => 5,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
                CURLOPT_USERAGENT      => 'WiBlog-ProbeClient/2.0',
                CURLOPT_HTTPHEADER     => $headers,
            ]);
            $resp = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $errMsg = curl_error($ch);
            curl_close($ch);
            if (is_string($resp)) {
                $body = $resp;
            }
        } else {
            $ctx = stream_context_create([
                'http' => [
                    'method'        => 'GET',
                    'timeout'       => 5,
                    'ignore_errors' => true,
                    'header'        => implode("\r\n", $headers) . "\r\nUser-Agent: WiBlog-ProbeClient/2.0\r\n",
                ],
                'ssl' => [
                    'verify_peer'      => false,
                    'verify_peer_name' => false,
                ],
            ]);
            $resp = @file_get_contents($url, false, $ctx);
            if (is_string($resp)) {
                $body = $resp;
                $httpCode = 200;
            } else {
                $errMsg = '无法连接探针接口。';
            }
        }

        if ($body === '') {
            return ['ok' => false, 'message' => '探针接口请求失败：' . ($errMsg !== '' ? $errMsg : '空响应')];
        }
        if ($httpCode >= 400) {
            return ['ok' => false, 'message' => '探针接口返回异常状态码 HTTP ' . $httpCode];
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'message' => '探针接口返回的不是有效 JSON 数据。'];
        }

        return ['ok' => true, 'data' => $decoded];
    }

    /**
     * 解包不同探针外层结构并归一化节点列表
     */
    private static function normalizePayload(array $data, string $sourceType): array
    {
        $list = $data;
        if (isset($data['result']) && is_array($data['result'])) {
            $list = $data['result'];
        } elseif (isset($data['data']) && is_array($data['data'])) {
            $inner = $data['data'];
            if (isset($inner['servers']) && is_array($inner['servers'])) {
                $list = $inner['servers'];
            } elseif (isset($inner['nodes']) && is_array($inner['nodes'])) {
                $list = $inner['nodes'];
            } else {
                $list = $inner;
            }
        } elseif (isset($data['nodes']) && is_array($data['nodes'])) {
            $list = $data['nodes'];
        } elseif (isset($data['servers']) && is_array($data['servers'])) {
            $list = $data['servers'];
        } elseif (isset($data['items']) && is_array($data['items'])) {
            $list = $data['items'];
        }

        return self::normalizeList($list, $sourceType);
    }

    /**
     * 将原始节点数组归一化为统一字段
     */
    private static function normalizeList(array $list, string $sourceType): array
    {
        $nodes = [];
        $idx = 0;
        foreach ($list as $item) {
            if (!is_array($item)) {
                continue;
            }
            $idx++;
            $nodes[] = self::normalizeNode($item, $idx, $sourceType);
        }
        return $nodes;
    }

    private static function normalizeNode(array $item, int $index, string $sourceType): array
    {
        $host = isset($item['host']) && is_array($item['host']) ? $item['host'] : [];
        $state = isset($item['state']) && is_array($item['state'])
            ? $item['state']
            : (isset($item['status']) && is_array($item['status']) ? $item['status'] : []);
        $info = isset($item['info']) && is_array($item['info']) ? $item['info'] : [];
        $geo = isset($item['geoip']) && is_array($item['geoip']) ? $item['geoip'] : [];

        $id = (string) ($item['id'] ?? ($item['uuid'] ?? ('node-' . $index)));
        $name = trim((string) ($item['name'] ?? ($item['title'] ?? ($item['hostname'] ?? ('节点 #' . $index)))));
        $region = trim((string) (
            $item['region']
            ?? $item['country_code']
            ?? $item['location']
            ?? ($geo['country_code'] ?? '')
            ?? ($host['CountryCode'] ?? '')
            ?? ($host['country_code'] ?? '')
        ));

        // 在线状态判定（兼容布尔值、字符串 up/online、以及 last_active 60 秒活跃阈值）
        $online = false;
        if (array_key_exists('online', $item)) {
            $online = (bool) $item['online'];
        } elseif (isset($item['status']) && is_string($item['status'])) {
            $stLower = strtolower($item['status']);
            $online = in_array($stLower, ['up', 'online', 'ok', 'running', 'active'], true);
        } elseif (isset($item['last_active'])) {
            $ts = is_numeric($item['last_active'])
                ? (int) $item['last_active']
                : (int) strtotime((string) $item['last_active']);
            $online = ($ts > 0 && (time() - $ts) <= 90);
        } elseif (!empty($state) || !empty($info)) {
            $online = true;
        }

        // CPU %
        $cpu = self::pickFloat([
            $item['cpu'] ?? null,
            $item['cpu_usage'] ?? null,
            $state['cpu'] ?? null,
            $state['CPU'] ?? null,
            $info['cpu'] ?? null,
        ]);

        // Memory %
        $mem = self::pickFloat([
            $item['mem'] ?? null,
            $item['mem_usage'] ?? null,
            $item['ram'] ?? null,
            $info['mp'] ?? null,
        ]);
        if ($mem === null) {
            $memUsed = self::pickFloat([
                $state['mem_used'] ?? null,
                $state['MemUsed'] ?? null,
                $item['mem_used'] ?? null,
                $item['ram_used'] ?? null,
            ]);
            $memTotal = self::pickFloat([
                $host['mem_total'] ?? null,
                $host['MemTotal'] ?? null,
                $item['mem_total'] ?? null,
                $item['ram_total'] ?? null,
            ]);
            if ($memUsed !== null && $memTotal !== null && $memTotal > 0) {
                $mem = ($memUsed / $memTotal) * 100.0;
            }
        }

        // Disk %
        $disk = self::pickFloat([
            $item['disk'] ?? null,
            $item['disk_usage'] ?? null,
            $info['dp'] ?? null,
        ]);
        if ($disk === null) {
            $diskUsed = self::pickFloat([
                $state['disk_used'] ?? null,
                $state['DiskUsed'] ?? null,
                $item['disk_used'] ?? null,
            ]);
            $diskTotal = self::pickFloat([
                $host['disk_total'] ?? null,
                $host['DiskTotal'] ?? null,
                $item['disk_total'] ?? null,
            ]);
            if ($diskUsed !== null && $diskTotal !== null && $diskTotal > 0) {
                $disk = ($diskUsed / $diskTotal) * 100.0;
            }
        }

        // Network bytes/s
        $netIn = (int) (self::pickFloat([
            $item['net_in'] ?? null,
            $state['net_in_speed'] ?? null,
            $state['NetInSpeed'] ?? null,
        ]) ?? 0);
        $netOut = (int) (self::pickFloat([
            $item['net_out'] ?? null,
            $state['net_out_speed'] ?? null,
            $state['NetOutSpeed'] ?? null,
        ]) ?? 0);

        // Load
        $loadVal = $item['load'] ?? ($state['load_1'] ?? ($state['Load1'] ?? ($info['l1'] ?? '')));
        if (is_numeric($loadVal)) {
            $load = number_format((float) $loadVal, 2, '.', '');
        } else {
            $load = trim((string) $loadVal);
        }

        // Uptime (seconds)
        $uptime = (int) (self::pickFloat([
            $item['uptime'] ?? null,
            $state['uptime'] ?? null,
            $state['Uptime'] ?? null,
            $info['u'] ?? null,
        ]) ?? 0);

        // Latency (ms)
        $latency = (int) round(self::pickFloat([
            $item['latency'] ?? null,
            $item['ping'] ?? null,
            $state['latency'] ?? null,
        ]) ?? 0);

        return [
            'id'      => $id,
            'name'    => $name !== '' ? $name : ('节点 #' . $index),
            'region'  => strtoupper($region),
            'online'  => $online,
            'cpu'     => self::clampPercent($cpu ?? 0.0),
            'mem'     => self::clampPercent($mem ?? 0.0),
            'disk'    => self::clampPercent($disk ?? 0.0),
            'net_in'  => max(0, $netIn),
            'net_out' => max(0, $netOut),
            'load'    => $load,
            'uptime'  => max(0, $uptime),
            'latency' => max(0, $latency),
        ];
    }

    private static function pickFloat(array $candidates): ?float
    {
        foreach ($candidates as $val) {
            if ($val !== null && $val !== '' && is_numeric($val)) {
                return (float) $val;
            }
        }
        return null;
    }

    private static function clampPercent(float $val): float
    {
        if ($val < 0.0) {
            $val = 0.0;
        } elseif ($val > 100.0) {
            $val = 100.0;
        }
        return round($val, 1);
    }
}

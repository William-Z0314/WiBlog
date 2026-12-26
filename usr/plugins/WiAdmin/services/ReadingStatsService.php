<?php

namespace TypechoPlugin\WiAdmin\Services;

use Typecho\Db as TypechoDb;
use TypechoPlugin\WiAdmin\Db;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 文章阅读统计与逐次阅读流水服务（WiBlog 扩展）
 *
 * 严格兼容 PHP 7.4：所有写库均通过异步心跳/POST 触发，绝不阻断 FastCGI 页面缓存。
 */
class ReadingStatsService
{
    /**
     * 判断设备类型（desktop | mobile | tablet）
     */
    public static function detectDevice(string $ua): string
    {
        if ($ua === '') {
            return 'desktop';
        }
        if (preg_match('/(ipad|tablet|playbook|silk|kindle|android(?!.*mobile))/i', $ua)) {
            return 'tablet';
        }
        if (preg_match('/(mobile|iphone|ipod|android.*mobile|windows phone|blackberry|opera mini|iemobile)/i', $ua)) {
            return 'mobile';
        }
        return 'desktop';
    }

    /**
     * 记录首次阅读或回写停留时长（POST /action/wiadmin?do=reading-heartbeat）
     *
     * @return array{ok:bool,record_id:int,duration:int,message?:string}
     */
    public static function heartbeat(
        int $cid,
        int $recordId,
        int $duration,
        int $uid,
        string $userName,
        string $ip,
        string $ua
    ): array {
        if ($cid <= 0) {
            return ['ok' => false, 'record_id' => 0, 'duration' => 0, 'message' => '无效的文章 ID。'];
        }

        $db = Db::db();
        $post = $db->fetchRow(
            $db->select('cid')->from('table.contents')
                ->where('cid = ?', $cid)
                ->where('type = ?', 'post')
                ->where('status = ?', 'publish')
                ->limit(1)
        );
        if (!$post) {
            return ['ok' => false, 'record_id' => 0, 'duration' => 0, 'message' => '文章不存在。'];
        }

        $table = Db::table('reading_records');
        $cleanDuration = max(0, min(3600, $duration));
        $cleanIp = substr(trim($ip), 0, 64);
        $cleanName = mb_substr(trim($userName), 0, 64, 'UTF-8');
        $cleanUa = substr(trim($ua), 0, 255);
        $device = self::detectDevice($cleanUa);
        $now = time();

        if ($recordId > 0) {
            $row = $db->fetchRow(
                $db->select('id', 'cid', 'user_ip', 'stay_duration')
                    ->from($table)
                    ->where('id = ?', $recordId)
                    ->where('cid = ?', $cid)
                    ->limit(1)
            );
            if ($row && (string) $row['user_ip'] === $cleanIp) {
                $nextDuration = max((int) $row['stay_duration'], $cleanDuration);
                $db->query(
                    $db->update($table)
                        ->rows(['stay_duration' => $nextDuration])
                        ->where('id = ?', $recordId)
                );
                return ['ok' => true, 'record_id' => $recordId, 'duration' => $nextDuration];
            }
        }

        // 防止 10 秒内同 IP+文章重复插入多条首次记录
        $recent = $db->fetchRow(
            $db->select('id', 'stay_duration')
                ->from($table)
                ->where('cid = ?', $cid)
                ->where('user_ip = ?', $cleanIp)
                ->where('read_time >= ?', $now - 10)
                ->order('id', TypechoDb::SORT_DESC)
                ->limit(1)
        );
        if ($recent) {
            $rid = (int) $recent['id'];
            $nextDuration = max((int) $recent['stay_duration'], $cleanDuration);
            if ($nextDuration > (int) $recent['stay_duration']) {
                $db->query($db->update($table)->rows(['stay_duration' => $nextDuration])->where('id = ?', $rid));
            }
            return ['ok' => true, 'record_id' => $rid, 'duration' => $nextDuration];
        }

        $newId = (int) $db->query(
            $db->insert($table)->rows([
                'cid'           => $cid,
                'uid'           => max(0, $uid),
                'user_name'     => $cleanName !== '' ? $cleanName : '访客',
                'user_ip'       => $cleanIp,
                'user_agent'    => $cleanUa,
                'device_type'   => $device,
                'read_time'     => $now,
                'stay_duration' => $cleanDuration,
            ])
        );

        return ['ok' => true, 'record_id' => $newId, 'duration' => $cleanDuration];
    }

    /**
     * 管理员手动覆盖修改文章阅读量（typecho_fields.views）
     *
     * @return array{ok:bool,cid:int,views:int,message:string}
     */
    public static function updatePostViews(int $cid, int $views): array
    {
        if ($cid <= 0) {
            return ['ok' => false, 'cid' => 0, 'views' => 0, 'message' => '无效的文章 ID。'];
        }
        $views = max(0, $views);
        $db = Db::db();

        $post = $db->fetchRow(
            $db->select('cid', 'title')->from('table.contents')
                ->where('cid = ?', $cid)
                ->where('type = ?', 'post')
                ->limit(1)
        );
        if (!$post) {
            return ['ok' => false, 'cid' => $cid, 'views' => 0, 'message' => '文章不存在。'];
        }

        $exists = $db->fetchRow(
            $db->select('cid')->from('table.fields')
                ->where('cid = ?', $cid)
                ->where('name = ?', 'views')
                ->limit(1)
        );

        if ($exists) {
            $db->query(
                $db->update('table.fields')
                    ->rows([
                        'type'        => 'int',
                        'int_value'   => $views,
                        'str_value'   => (string) $views,
                        'float_value' => 0,
                    ])
                    ->where('cid = ?', $cid)
                    ->where('name = ?', 'views')
            );
        } else {
            $db->query(
                $db->insert('table.fields')->rows([
                    'cid'         => $cid,
                    'name'        => 'views',
                    'type'        => 'int',
                    'str_value'   => (string) $views,
                    'int_value'   => $views,
                    'float_value' => 0,
                ])
            );
        }

        Db::cacheDelete('site_total_views');
        Db::purgePageCache('reading.update_views');
        Db::log('reading.update_views', 'cid:' . $cid, '修改文章《' . (string) $post['title'] . '》阅读量为 ' . $views);

        return ['ok' => true, 'cid' => $cid, 'views' => $views, 'message' => '阅读量已更新为 ' . $views . '。'];
    }

    /**
     * 汇总概览指标（供阅读统计后台顶部卡片）
     */
    public static function overview(): array
    {
        $db = Db::db();
        $table = Db::table('reading_records');
        $todayStart = strtotime(date('Y-m-d 00:00:00'));

        $totalRecords = (int) ($db->fetchObject($db->select('COUNT(id) AS num')->from($table))->num ?? 0);
        $todayRecords = (int) ($db->fetchObject(
            $db->select('COUNT(id) AS num')->from($table)->where('read_time >= ?', $todayStart)
        )->num ?? 0);
        $avgStay = (int) round((float) ($db->fetchObject(
            $db->select('AVG(stay_duration) AS avg_s')->from($table)->where('stay_duration > ?', 0)
        )->avg_s ?? 0));
        $coveredPosts = (int) ($db->fetchObject(
            $db->select('COUNT(DISTINCT cid) AS num')->from($table)
        )->num ?? 0);

        return [
            'total_records' => $totalRecords,
            'today_records' => $todayRecords,
            'avg_stay'      => $avgStay,
            'covered_posts' => $coveredPosts,
        ];
    }

    /**
     * 文章阅读统计分页列表
     */
    public static function listPostSummary(string $search = '', int $page = 1, int $pageSize = 20): array
    {
        $db = Db::db();
        $page = max(1, $page);
        $pageSize = max(5, min(100, $pageSize));
        $offset = ($page - 1) * $pageSize;
        $search = trim($search);

        $countSql = $db->select('COUNT(cid) AS num')->from('table.contents')->where('type = ?', 'post');
        if ($search !== '') {
            $countSql->where('title LIKE ?', '%' . $search . '%');
        }
        $total = (int) ($db->fetchObject($countSql)->num ?? 0);

        $listSql = $db->select('cid', 'title', 'slug', 'created', 'status', 'commentsNum')
            ->from('table.contents')
            ->where('type = ?', 'post');
        if ($search !== '') {
            $listSql->where('title LIKE ?', '%' . $search . '%');
        }
        $posts = $db->fetchAll(
            $listSql->order('created', TypechoDb::SORT_DESC)->offset($offset)->limit($pageSize)
        ) ?: [];

        $cids = [];
        foreach ($posts as $p) {
            $cids[] = (int) $p['cid'];
        }

        $viewsMap = [];
        $statsMap = [];
        if (!empty($cids)) {
            $placeholders = implode(',', array_fill(0, count($cids), '?'));
            $pPrefix = $db->getPrefix();

            $vRows = $db->fetchAll(
                $db->select('cid', 'int_value')
                    ->from('table.fields')
                    ->where('name = ?', 'views')
                    ->where('cid IN ?', $cids)
            ) ?: [];
            foreach ($vRows as $vr) {
                $viewsMap[(int) $vr['cid']] = max(0, (int) $vr['int_value']);
            }

            $recTable = Db::table('reading_records');
            $inList = implode(',', array_map('intval', $cids));
            $rRows = $db->fetchAll(
                $db->query(
                    "SELECT cid, COUNT(id) AS rec_count, AVG(NULLIF(stay_duration, 0)) AS avg_stay, MAX(read_time) AS last_read "
                    . "FROM `{$recTable}` WHERE cid IN ({$inList}) GROUP BY cid"
                )
            ) ?: [];
            foreach ($rRows as $rr) {
                $statsMap[(int) $rr['cid']] = [
                    'rec_count' => (int) ($rr['rec_count'] ?? 0),
                    'avg_stay'  => (int) round((float) ($rr['avg_stay'] ?? 0)),
                    'last_read' => (int) ($rr['last_read'] ?? 0),
                ];
            }
        }

        $items = [];
        foreach ($posts as $p) {
            $cid = (int) $p['cid'];
            $st = $statsMap[$cid] ?? ['rec_count' => 0, 'avg_stay' => 0, 'last_read' => 0];
            $items[] = [
                'cid'       => $cid,
                'title'     => (string) $p['title'],
                'created'   => (int) $p['created'],
                'status'    => (string) $p['status'],
                'views'     => $viewsMap[$cid] ?? 0,
                'rec_count' => $st['rec_count'],
                'avg_stay'  => $st['avg_stay'],
                'last_read' => $st['last_read'],
            ];
        }

        return [
            'items' => $items,
            'total' => $total,
            'page'  => $page,
            'pages' => max(1, (int) ceil($total / $pageSize)),
        ];
    }

    /**
     * 单篇文章或全站阅读明细流水
     */
    public static function listRecords(int $cid = 0, int $page = 1, int $pageSize = 30, string $device = ''): array
    {
        $db = Db::db();
        $table = Db::table('reading_records');
        $page = max(1, $page);
        $pageSize = max(10, min(100, $pageSize));
        $offset = ($page - 1) * $pageSize;

        $countSql = $db->select('COUNT(id) AS num')->from($table);
        $listSql = $db->select()->from($table);
        if ($cid > 0) {
            $countSql->where('cid = ?', $cid);
            $listSql->where('cid = ?', $cid);
        }
        if (in_array($device, ['desktop', 'mobile', 'tablet'], true)) {
            $countSql->where('device_type = ?', $device);
            $listSql->where('device_type = ?', $device);
        }

        $total = (int) ($db->fetchObject($countSql)->num ?? 0);
        $rows = $db->fetchAll(
            $listSql->order('id', TypechoDb::SORT_DESC)->offset($offset)->limit($pageSize)
        ) ?: [];

        $postTitles = [];
        $cids = [];
        foreach ($rows as $r) {
            $c = (int) $r['cid'];
            if ($c > 0) {
                $cids[$c] = $c;
            }
        }
        if (!empty($cids)) {
            $pRows = $db->fetchAll(
                $db->select('cid', 'title')->from('table.contents')->where('cid IN ?', array_values($cids))
            ) ?: [];
            foreach ($pRows as $pr) {
                $postTitles[(int) $pr['cid']] = (string) $pr['title'];
            }
        }

        $items = [];
        foreach ($rows as $r) {
            $c = (int) $r['cid'];
            $items[] = [
                'id'            => (int) $r['id'],
                'cid'           => $c,
                'post_title'    => $postTitles[$c] ?? ('#' . $c),
                'uid'           => (int) $r['uid'],
                'user_name'     => (string) $r['user_name'],
                'user_ip'       => (string) $r['user_ip'],
                'user_agent'    => (string) $r['user_agent'],
                'device_type'   => (string) $r['device_type'],
                'read_time'     => (int) $r['read_time'],
                'stay_duration' => (int) $r['stay_duration'],
            ];
        }

        return [
            'items' => $items,
            'total' => $total,
            'page'  => $page,
            'pages' => max(1, (int) ceil($total / $pageSize)),
        ];
    }

    public static function formatDuration(int $seconds): string
    {
        if ($seconds <= 0) {
            return '0 秒';
        }
        if ($seconds < 60) {
            return $seconds . ' 秒';
        }
        $m = (int) floor($seconds / 60);
        $s = $seconds % 60;
        return $s > 0 ? ($m . ' 分 ' . $s . ' 秒') : ($m . ' 分钟');
    }
}

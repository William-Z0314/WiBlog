<?php

namespace TypechoPlugin\WiAdmin\Services;

use Typecho\Db as TypechoDb;
use TypechoPlugin\WiAdmin\Db;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 互动抽奖服务（WiBlog 扩展：评论参与 / 点赞参与 / 随机开奖 / 短代码数据）
 *
 * 严格兼容 PHP 7.4。
 */
class LotteryService
{
    public static function listAll(int $page = 1, int $pageSize = 20): array
    {
        $db = Db::db();
        $table = Db::table('lotteries');
        $partTable = Db::table('lottery_participants');
        $page = max(1, $page);
        $pageSize = max(5, min(100, $pageSize));
        $offset = ($page - 1) * $pageSize;

        $total = (int) ($db->fetchObject($db->select('COUNT(id) AS num')->from($table))->num ?? 0);
        $rows = $db->fetchAll(
            $db->select()->from($table)->order('id', TypechoDb::SORT_DESC)->offset($offset)->limit($pageSize)
        ) ?: [];

        $ids = [];
        $cids = [];
        foreach ($rows as $r) {
            $ids[] = (int) $r['id'];
            if ((int) $r['cid'] > 0) {
                $cids[(int) $r['cid']] = (int) $r['cid'];
            }
        }

        $partCounts = [];
        $winCounts = [];
        if (!empty($ids)) {
            $in = implode(',', array_map('intval', $ids));
            $cRows = $db->fetchAll(
                $db->query("SELECT lottery_id, COUNT(id) AS total_p, SUM(is_winner) AS total_w FROM `{$partTable}` WHERE lottery_id IN ({$in}) GROUP BY lottery_id")
            ) ?: [];
            foreach ($cRows as $cr) {
                $lid = (int) $cr['lottery_id'];
                $partCounts[$lid] = (int) ($cr['total_p'] ?? 0);
                $winCounts[$lid] = (int) ($cr['total_w'] ?? 0);
            }
        }

        $postTitles = [];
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
            $id = (int) $r['id'];
            $cid = (int) $r['cid'];
            $r['id'] = $id;
            $r['cid'] = $cid;
            $r['prize_count'] = (int) $r['prize_count'];
            $r['end_time'] = (int) $r['end_time'];
            $r['created_at'] = (int) $r['created_at'];
            $r['drawn_at'] = (int) $r['drawn_at'];
            $r['participant_count'] = $partCounts[$id] ?? 0;
            $r['winner_count'] = $winCounts[$id] ?? 0;
            $r['post_title'] = $cid > 0 ? ($postTitles[$cid] ?? ('#' . $cid)) : '不限文章';
            $items[] = $r;
        }

        return [
            'items' => $items,
            'total' => $total,
            'page'  => $page,
            'pages' => max(1, (int) ceil($total / $pageSize)),
        ];
    }

    public static function get(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $db = Db::db();
        $row = $db->fetchRow(
            $db->select()->from(Db::table('lotteries'))->where('id = ?', $id)->limit(1)
        );
        if (!$row) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        $row['cid'] = (int) $row['cid'];
        $row['prize_count'] = (int) $row['prize_count'];
        $row['end_time'] = (int) $row['end_time'];
        $row['created_at'] = (int) $row['created_at'];
        $row['drawn_at'] = (int) $row['drawn_at'];
        return $row;
    }

    public static function save(array $data): array
    {
        $id = max(0, (int) ($data['id'] ?? 0));
        $title = mb_substr(trim((string) ($data['title'] ?? '')), 0, 160, 'UTF-8');
        $description = mb_substr(trim((string) ($data['description'] ?? '')), 0, 2000, 'UTF-8');
        $cid = max(0, (int) ($data['cid'] ?? 0));
        $prizeName = mb_substr(trim((string) ($data['prize_name'] ?? '')), 0, 160, 'UTF-8');
        $prizeCount = max(1, min(500, (int) ($data['prize_count'] ?? 1)));
        $mode = (string) ($data['participate_mode'] ?? 'both');
        if (!in_array($mode, ['comment', 'like', 'both'], true)) {
            $mode = 'both';
        }
        $status = (string) ($data['status'] ?? 'active');
        if (!in_array($status, ['active', 'completed', 'cancelled'], true)) {
            $status = 'active';
        }

        $endTimeRaw = $data['end_time'] ?? 0;
        if (is_string($endTimeRaw) && trim($endTimeRaw) !== '' && !ctype_digit(trim($endTimeRaw))) {
            $ts = strtotime(trim($endTimeRaw));
            $endTime = $ts !== false && $ts > 0 ? $ts : 0;
        } else {
            $endTime = max(0, (int) $endTimeRaw);
        }

        if ($title === '' || $prizeName === '') {
            return ['ok' => false, 'id' => $id, 'message' => '抽奖标题与奖品名称不能为空。'];
        }

        $db = Db::db();
        $table = Db::table('lotteries');
        $fields = [
            'title'            => $title,
            'description'      => $description,
            'cid'              => $cid,
            'prize_name'       => $prizeName,
            'prize_count'      => $prizeCount,
            'participate_mode' => $mode,
            'end_time'         => $endTime,
            'status'           => $status,
        ];

        if ($id > 0) {
            $exists = self::get($id);
            if (!$exists) {
                return ['ok' => false, 'id' => 0, 'message' => '抽奖活动不存在。'];
            }
            $db->query($db->update($table)->rows($fields)->where('id = ?', $id));
            Db::log('lottery.update', 'id:' . $id, '更新抽奖活动：' . $title);
        } else {
            $fields['created_at'] = time();
            $fields['drawn_at'] = 0;
            $id = (int) $db->query($db->insert($table)->rows($fields));
            Db::log('lottery.create', 'id:' . $id, '创建抽奖活动：' . $title);
        }

        Db::purgePageCache('lottery.save');
        return ['ok' => true, 'id' => $id, 'message' => '抽奖活动已保存。'];
    }

    public static function delete(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }
        $db = Db::db();
        $db->query($db->delete(Db::table('lottery_participants'))->where('lottery_id = ?', $id));
        $affected = (int) $db->query($db->delete(Db::table('lotteries'))->where('id = ?', $id));
        Db::log('lottery.delete', 'id:' . $id, '删除抽奖活动 #' . $id);
        Db::purgePageCache('lottery.delete');
        return $affected > 0;
    }

    public static function participants(int $lotteryId, int $limit = 200): array
    {
        if ($lotteryId <= 0) {
            return [];
        }
        $db = Db::db();
        return $db->fetchAll(
            $db->select()->from(Db::table('lottery_participants'))
                ->where('lottery_id = ?', $lotteryId)
                ->order('is_winner', TypechoDb::SORT_DESC)
                ->order('id', TypechoDb::SORT_DESC)
                ->limit(max(1, min(1000, $limit)))
        ) ?: [];
    }

    public static function winners(int $lotteryId): array
    {
        if ($lotteryId <= 0) {
            return [];
        }
        $db = Db::db();
        return $db->fetchAll(
            $db->select()->from(Db::table('lottery_participants'))
                ->where('lottery_id = ?', $lotteryId)
                ->where('is_winner = ?', 1)
                ->order('id', TypechoDb::SORT_ASC)
        ) ?: [];
    }

    /**
     * 用户参与抽奖（点赞参与或评论自动入池）
     */
    public static function join(int $lotteryId, int $uid, string $userName, string $ip, string $type = 'like'): array
    {
        $lottery = self::get($lotteryId);
        if (!$lottery) {
            return ['ok' => false, 'message' => '抽奖活动不存在。'];
        }
        if ($lottery['status'] !== 'active') {
            return ['ok' => false, 'message' => '该抽奖活动已结束或已取消。'];
        }
        if ($lottery['end_time'] > 0 && time() > $lottery['end_time']) {
            return ['ok' => false, 'message' => '该抽奖活动已超过截止时间。'];
        }

        $type = ($type === 'comment') ? 'comment' : 'like';
        $mode = (string) $lottery['participate_mode'];
        if ($mode !== 'both' && $mode !== $type) {
            $hint = $mode === 'comment' ? '本活动仅支持评论参与。' : '本活动仅支持点赞参与。';
            return ['ok' => false, 'message' => $hint];
        }

        $cleanIp = substr(trim($ip), 0, 64);
        $cleanName = mb_substr(trim($userName), 0, 64, 'UTF-8');
        if ($cleanName === '') {
            $cleanName = $uid > 0 ? ('用户#' . $uid) : '访客';
        }

        $db = Db::db();
        $partTable = Db::table('lottery_participants');

        // 防重：已登录按 (lottery_id, uid)；游客按 (lottery_id, user_ip)
        $dupQuery = $db->select('id')->from($partTable)->where('lottery_id = ?', $lotteryId);
        if ($uid > 0) {
            $dupQuery->where('uid = ?', $uid);
        } else {
            $dupQuery->where('uid = ?', 0)->where('user_ip = ?', $cleanIp);
        }
        if ($db->fetchRow($dupQuery->limit(1))) {
            return ['ok' => false, 'already_joined' => true, 'message' => '您已参与过本次抽奖，请耐心等待开奖。'];
        }

        try {
            $db->query(
                $db->insert($partTable)->rows([
                    'lottery_id'         => $lotteryId,
                    'uid'                => max(0, $uid),
                    'user_name'          => $cleanName,
                    'user_ip'            => $cleanIp,
                    'participation_type' => $type,
                    'is_winner'          => 0,
                    'created_at'         => time(),
                ])
            );
        } catch (\Throwable $e) {
            return ['ok' => false, 'already_joined' => true, 'message' => '您已参与过本次抽奖。'];
        }

        $count = (int) ($db->fetchObject(
            $db->select('COUNT(id) AS num')->from($partTable)->where('lottery_id = ?', $lotteryId)
        )->num ?? 0);

        return [
            'ok'                => true,
            'lottery_id'        => $lotteryId,
            'participant_count' => $count,
            'message'           => '恭喜，已成功参与本次抽奖！',
        ];
    }

    /**
     * 评论完成后自动为关联文章的进行中抽奖入池
     */
    public static function onCommentPosted(int $cid, int $uid, string $author, string $ip): void
    {
        if ($cid <= 0) {
            return;
        }
        try {
            $db = Db::db();
            $now = time();
            $rows = $db->fetchAll(
                $db->select('id', 'end_time', 'participate_mode')
                    ->from(Db::table('lotteries'))
                    ->where('cid = ?', $cid)
                    ->where('status = ?', 'active')
            ) ?: [];
            foreach ($rows as $r) {
                $end = (int) ($r['end_time'] ?? 0);
                if ($end > 0 && $now > $end) {
                    continue;
                }
                $mode = (string) ($r['participate_mode'] ?? 'both');
                if ($mode === 'comment' || $mode === 'both') {
                    self::join((int) $r['id'], $uid, $author, $ip, 'comment');
                }
            }
        } catch (\Throwable $e) {
            error_log('[WiAdmin] LotteryService::onCommentPosted: ' . $e->getMessage());
        }
    }

    /**
     * 后台一键随机开奖（密码学随机抽取，写中奖标记并置 completed）
     */
    public static function draw(int $lotteryId): array
    {
        $lottery = self::get($lotteryId);
        if (!$lottery) {
            return ['ok' => false, 'winners' => [], 'message' => '抽奖活动不存在。'];
        }
        if ($lottery['status'] === 'completed') {
            return ['ok' => false, 'winners' => self::winners($lotteryId), 'message' => '该活动已完成开奖，请勿重复开奖。'];
        }

        $db = Db::db();
        $partTable = Db::table('lottery_participants');
        $pool = $db->fetchAll(
            $db->select()->from($partTable)
                ->where('lottery_id = ?', $lotteryId)
                ->order('id', TypechoDb::SORT_ASC)
        ) ?: [];

        if (empty($pool)) {
            return ['ok' => false, 'winners' => [], 'message' => '当前尚无参与者，无法开奖。'];
        }

        $count = min(count($pool), max(1, (int) $lottery['prize_count']));
        // Fisher-Yates using random_int
        $n = count($pool);
        for ($i = $n - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            $tmp = $pool[$i];
            $pool[$i] = $pool[$j];
            $pool[$j] = $tmp;
        }
        $selected = array_slice($pool, 0, $count);
        $winnerIds = [];
        foreach ($selected as $w) {
            $winnerIds[] = (int) $w['id'];
        }

        $db->query(
            $db->update($partTable)
                ->rows(['is_winner' => 0])
                ->where('lottery_id = ?', $lotteryId)
        );
        if (!empty($winnerIds)) {
            $db->query(
                $db->update($partTable)
                    ->rows(['is_winner' => 1])
                    ->where('id IN ?', $winnerIds)
            );
        }

        $db->query(
            $db->update(Db::table('lotteries'))
                ->rows(['status' => 'completed', 'drawn_at' => time()])
                ->where('id = ?', $lotteryId)
        );

        Db::log('lottery.draw', 'id:' . $lotteryId, '活动《' . $lottery['title'] . '》开奖完成，抽出 ' . count($selected) . ' 名中奖者');
        Db::purgePageCache('lottery.draw');

        $winners = self::winners($lotteryId);
        return [
            'ok'      => true,
            'winners' => $winners,
            'message' => '开奖成功！共抽出 ' . count($winners) . ' 名中奖用户。',
        ];
    }

    /**
     * 检查用户是否已参与某抽奖
     */
    public static function hasJoined(int $lotteryId, int $uid, string $ip): bool
    {
        $db = Db::db();
        $q = $db->select('id')->from(Db::table('lottery_participants'))->where('lottery_id = ?', $lotteryId);
        if ($uid > 0) {
            $q->where('uid = ?', $uid);
        } else {
            $q->where('uid = ?', 0)->where('user_ip = ?', substr(trim($ip), 0, 64));
        }
        return (bool) $db->fetchRow($q->limit(1));
    }

    /**
     * 统计某抽奖当前参与人数
     */
    public static function countParticipants(int $lotteryId): int
    {
        $db = Db::db();
        return (int) ($db->fetchObject(
            $db->select('COUNT(id) AS num')->from(Db::table('lottery_participants'))->where('lottery_id = ?', $lotteryId)
        )->num ?? 0);
    }
}

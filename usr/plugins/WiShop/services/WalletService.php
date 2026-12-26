<?php

namespace TypechoPlugin\WiShop\Services;

use Typecho\Db as TypechoDb;
use TypechoPlugin\WiShop\Db;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 站内币钱包、余额原子充扣、流水记录与每日签到服务
 *
 * 严格使用事务 + SELECT ... FOR UPDATE 行锁，彻底杜绝并发双花与超扣。
 * 严格兼容 PHP 7.4。
 */
class WalletService
{
    /**
     * 幂等确保用户在 wi_shop_users 中存在行
     */
    public static function ensureUserRow(int $uid): array
    {
        if ($uid <= 0) {
            return [
                'uid'               => 0,
                'vip_type'          => 'no',
                'vip_end_time'      => null,
                'coin_balance'      => 0.0,
                'referrer_uid'      => 0,
                'last_checkin_time' => 0,
                'qq'                => '',
                'bio'               => '',
                'favorites_json'    => '[]',
                'updated_at'        => 0,
            ];
        }

        $db = Db::db();
        $tbl = Db::table('users');
        $row = $db->fetchRow($db->select()->from($tbl)->where('uid = ?', $uid));
        if (is_array($row)) {
            $row['uid'] = (int) $row['uid'];
            $row['coin_balance'] = round((float) $row['coin_balance'], 2);
            $row['referrer_uid'] = (int) $row['referrer_uid'];
            $row['last_checkin_time'] = (int) $row['last_checkin_time'];
            return $row;
        }

        $now = Db::now();
        $sql = "INSERT IGNORE INTO `{$tbl}` (`uid`, `vip_type`, `vip_end_time`, `coin_balance`, `referrer_uid`, `last_checkin_time`, `qq`, `bio`, `favorites_json`, `updated_at`) "
             . "VALUES (" . $uid . ", 'no', NULL, 0.00, 0, 0, '', '', '[]', " . $now . ")";
        $db->query($sql, TypechoDb::WRITE, TypechoDb::SELECT);

        $row = $db->fetchRow($db->select()->from($tbl)->where('uid = ?', $uid));
        return is_array($row) ? $row : [
            'uid'               => $uid,
            'vip_type'          => 'no',
            'vip_end_time'      => null,
            'coin_balance'      => 0.0,
            'referrer_uid'      => 0,
            'last_checkin_time' => 0,
            'qq'                => '',
            'bio'               => '',
            'favorites_json'    => '[]',
            'updated_at'        => $now,
        ];
    }

    public static function getBalance(int $uid): float
    {
        if ($uid <= 0) {
            return 0.0;
        }
        $row = self::ensureUserRow($uid);
        return round(max(0.0, (float) ($row['coin_balance'] ?? 0)), 2);
    }

    /**
     * 原子增减站内币余额并写入独立余额流水表
     *
     * @return array ['ok'=>bool, 'before'=>float, 'after'=>float, 'msg'=>string]
     */
    public static function changeBalance(
        int $uid,
        float $amount,
        string $direction,
        string $source,
        string $refId = '',
        int $operatorUid = 0,
        string $remark = ''
    ): array {
        if ($uid <= 0) {
            return ['ok' => false, 'before' => 0.0, 'after' => 0.0, 'msg' => '用户无效'];
        }
        if (!in_array($direction, ['+', '-'], true)) {
            return ['ok' => false, 'before' => 0.0, 'after' => 0.0, 'msg' => '变动方向非法'];
        }
        $amount = round(abs($amount), 2);
        if ($amount <= 0) {
            return ['ok' => false, 'before' => 0.0, 'after' => 0.0, 'msg' => '金额必须大于 0'];
        }

        self::ensureUserRow($uid);
        $db = Db::db();
        $userTbl = Db::table('users');
        $logTbl = Db::table('balance_logs');

        try {
            Db::beginTransaction();

            $locked = Db::fetchRowForUpdate("SELECT `coin_balance` FROM `{$userTbl}` WHERE `uid` = " . $uid . " FOR UPDATE");
            if (!is_array($locked)) {
                Db::rollBack();
                return ['ok' => false, 'before' => 0.0, 'after' => 0.0, 'msg' => '账户记录不存在'];
            }

            $before = round((float) $locked['coin_balance'], 2);
            if ($direction === '-') {
                if ($before + 0.0001 < $amount) {
                    Db::rollBack();
                    return [
                        'ok'     => false,
                        'before' => $before,
                        'after'  => $before,
                        'msg'    => Db::setting('shop_coin_name', '金币') . '余额不足',
                    ];
                }
                $after = round(max(0.0, $before - $amount), 2);
            } else {
                $after = round($before + $amount, 2);
            }

            $now = Db::now();
            $db->query(
                $db->update($userTbl)
                    ->rows([
                        'coin_balance' => number_format($after, 2, '.', ''),
                        'updated_at'   => $now,
                    ])
                    ->where('uid = ?', $uid)
            );

            $db->query(
                $db->insert($logTbl)->rows([
                    'uid'            => $uid,
                    'direction'      => $direction,
                    'amount'         => number_format($amount, 2, '.', ''),
                    'balance_before' => number_format($before, 2, '.', ''),
                    'balance_after'  => number_format($after, 2, '.', ''),
                    'source'         => substr(trim($source), 0, 32),
                    'ref_id'         => substr(trim($refId), 0, 64),
                    'operator_uid'   => max(0, $operatorUid),
                    'remark'         => substr(trim($remark), 0, 255),
                    'create_time'    => $now,
                ])
            );

            Db::commit();
            return ['ok' => true, 'before' => $before, 'after' => $after, 'msg' => '余额变更成功'];
        } catch (\Throwable $e) {
            Db::rollBack();
            return ['ok' => false, 'before' => 0.0, 'after' => 0.0, 'msg' => '余额处理异常：' . $e->getMessage()];
        }
    }

    public static function isTodayCheckedIn(int $uid): bool
    {
        if ($uid <= 0) {
            return false;
        }
        $row = self::ensureUserRow($uid);
        $last = (int) ($row['last_checkin_time'] ?? 0);
        if ($last <= 0) {
            return false;
        }
        $range = Db::todayRange();
        return ($last >= $range['start'] && $last <= $range['end']);
    }

    /**
     * 每日签到领站内币（行锁防同一毫秒并发双签）
     */
    public static function checkin(int $uid): array
    {
        if ($uid <= 0) {
            return ['ok' => false, 'reward' => 0.0, 'balance' => 0.0, 'msg' => '请先登录'];
        }
        if (!Db::setting('shop_checkin_enabled', false)) {
            return ['ok' => false, 'reward' => 0.0, 'balance' => 0.0, 'msg' => '每日签到功能暂未开启'];
        }

        $reward = round(max(0.0, (float) Db::setting('shop_checkin_coin', 0.5)), 2);
        if ($reward <= 0) {
            return ['ok' => false, 'reward' => 0.0, 'balance' => self::getBalance($uid), 'msg' => '签到奖励未配置'];
        }

        self::ensureUserRow($uid);
        $db = Db::db();
        $userTbl = Db::table('users');
        $range = Db::todayRange();

        try {
            Db::beginTransaction();
            $locked = Db::fetchRowForUpdate(
                "SELECT `last_checkin_time`, `coin_balance` FROM `{$userTbl}` WHERE `uid` = " . $uid . " FOR UPDATE"
            );
            $last = (int) ($locked['last_checkin_time'] ?? 0);
            if ($last >= $range['start'] && $last <= $range['end']) {
                Db::rollBack();
                return [
                    'ok'      => false,
                    'reward'  => 0.0,
                    'balance' => round((float) ($locked['coin_balance'] ?? 0), 2),
                    'msg'     => '今日已签到，请明日再来',
                ];
            }

            $now = Db::now();
            $db->query(
                $db->update($userTbl)
                    ->rows(['last_checkin_time' => $now, 'updated_at' => $now])
                    ->where('uid = ?', $uid)
            );

            $res = self::changeBalance(
                $uid,
                $reward,
                '+',
                'checkin',
                'checkin-' . $range['date'],
                0,
                '每日签到奖励'
            );
            if (!$res['ok']) {
                Db::rollBack();
                return ['ok' => false, 'reward' => 0.0, 'balance' => 0.0, 'msg' => $res['msg']];
            }

            Db::commit();
            $coinName = (string) Db::setting('shop_coin_name', '金币');
            return [
                'ok'      => true,
                'reward'  => $reward,
                'balance' => $res['after'],
                'msg'     => sprintf('签到成功，领取 %s %s', $reward, $coinName),
            ];
        } catch (\Throwable $e) {
            Db::rollBack();
            return ['ok' => false, 'reward' => 0.0, 'balance' => 0.0, 'msg' => '签到失败'];
        }
    }

    public static function listBalanceLogs(int $uid, int $page = 1, int $pageSize = 20): array
    {
        $page = max(1, $page);
        $pageSize = max(1, min(100, $pageSize));
        $db = Db::db();
        $tbl = Db::table('balance_logs');

        $countSelect = $db->select('COUNT(id) AS cnt')->from($tbl);
        $listSelect = $db->select()->from($tbl);
        if ($uid > 0) {
            $countSelect->where('uid = ?', $uid);
            $listSelect->where('uid = ?', $uid);
        }

        $totalRow = $db->fetchRow($countSelect);
        $total = (int) ($totalRow['cnt'] ?? 0);
        $items = $db->fetchAll(
            $listSelect->order('id', TypechoDb::SORT_DESC)->page($page, $pageSize)
        ) ?: [];

        return [
            'items' => $items,
            'total' => $total,
            'page'  => $page,
            'pages' => (int) ceil($total / $pageSize),
        ];
    }

    /**
     * 更新用户扩展资料（QQ、简介）
     */
    public static function updateProfileExtra(int $uid, string $qq, string $bio): bool
    {
        if ($uid <= 0) {
            return false;
        }
        self::ensureUserRow($uid);
        Db::db()->query(
            Db::db()->update(Db::table('users'))
                ->rows([
                    'qq'         => substr(trim($qq), 0, 32),
                    'bio'        => substr(trim($bio), 0, 500),
                    'updated_at' => Db::now(),
                ])
                ->where('uid = ?', $uid)
        );
        return true;
    }

    /**
     * 获取用户收藏文章 CID 列表
     */
    public static function getFavorites(int $uid): array
    {
        if ($uid <= 0) {
            return [];
        }
        $row = self::ensureUserRow($uid);
        $decoded = json_decode((string) ($row['favorites_json'] ?? '[]'), true);
        if (!is_array($decoded)) {
            return [];
        }
        $out = [];
        foreach ($decoded as $cid) {
            $id = (int) $cid;
            if ($id > 0) {
                $out[] = $id;
            }
        }
        return array_values(array_unique($out));
    }

    /**
     * 切换收藏文章并同步回写 wi_shop_users.favorites_json
     */
    public static function toggleFavorite(int $uid, int $cid, bool $add): array
    {
        if ($uid <= 0 || $cid <= 0) {
            return ['ok' => false, 'favorited' => false, 'count' => 0, 'msg' => '请先登录'];
        }
        $favs = self::getFavorites($uid);
        if ($add) {
            if (!in_array($cid, $favs, true)) {
                array_unshift($favs, $cid);
            }
        } else {
            $favs = array_values(array_filter($favs, function ($id) use ($cid) {
                return (int) $id !== $cid;
            }));
        }
        Db::db()->query(
            Db::db()->update(Db::table('users'))
                ->rows([
                    'favorites_json' => json_encode($favs),
                    'updated_at'     => Db::now(),
                ])
                ->where('uid = ?', $uid)
        );
        return [
            'ok'        => true,
            'favorited' => $add,
            'count'     => count($favs),
            'msg'       => $add ? '收藏成功' : '已取消收藏',
        ];
    }
}

<?php

namespace TypechoPlugin\WiShop\Services;

use TypechoPlugin\WiShop\Db;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * VIP 会员组、套餐管理、权限判定与续费累加服务
 *
 * 固定 3 级权限：no (普通) / vip (会员) / boosvip (永久会员，vip_end_time='9999-09-09')。
 * 严格兼容 PHP 7.4。
 */
class VipService
{
    public const PERMANENT_DAY_NUM = 9999;
    public const PERMANENT_DATE = '9999-09-09';

    public static function getGroups(): array
    {
        $raw = Db::setting('shop_vip_groups', []);
        $defaults = Db::defaultSettings()['shop_vip_groups'];
        $out = [];
        foreach (['no', 'vip', 'boosvip'] as $key) {
            $g = is_array($raw[$key] ?? null) ? $raw[$key] : $defaults[$key];
            $descStr = (string) ($g['desc'] ?? '');
            $descArr = [];
            foreach (preg_split('/\r\n|\r|\n/', $descStr) ?: [] as $line) {
                $line = trim($line);
                if ($line !== '') {
                    $descArr[] = $line;
                }
            }
            $out[$key] = [
                'key'        => $key,
                'name'       => trim((string) ($g['name'] ?? $defaults[$key]['name'])),
                'down_limit' => max(0, (int) ($g['down_limit'] ?? $defaults[$key]['down_limit'])),
                'desc'       => $descArr,
                'desc_text'  => $descStr,
            ];
        }
        return $out;
    }

    /**
     * 以 day_num 为键返回可用 VIP 开通套餐
     */
    public static function getPackages(): array
    {
        $groups = self::getGroups();
        $raw = Db::setting('shop_vip_packages', []);
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }
            $title = trim((string) ($item['title'] ?? ''));
            $dayNum = (int) ($item['day_num'] ?? 0);
            $coinPrice = round(max(0.0, (float) ($item['coin_price'] ?? 0)), 2);
            if ($title === '' || $dayNum <= 0 || $coinPrice <= 0) {
                continue;
            }
            $type = ($dayNum === self::PERMANENT_DAY_NUM) ? 'boosvip' : 'vip';
            $g = $groups[$type];
            $out[$dayNum] = [
                'type'       => $type,
                'name'       => $g['name'],
                'desc'       => $g['desc'],
                'down_limit' => $g['down_limit'],
                'title'      => $title,
                'buy_title'  => $title,
                'day_num'    => $dayNum,
                'coin_price' => $coinPrice,
                'rmb_price'  => PriceService::convertAmount($coinPrice, 'rmb'),
            ];
        }
        return $out;
    }

    public static function getUserVipEndDate(int $uid): string
    {
        $today = Db::todayRange()['date'];
        if ($uid <= 0) {
            return $today;
        }
        $row = WalletService::ensureUserRow($uid);
        $vType = (string) ($row['vip_type'] ?? 'no');
        $endDate = trim((string) ($row['vip_end_time'] ?? ''));
        if ($vType !== 'vip' || $endDate === '') {
            return $today;
        }
        if ($endDate === self::PERMANENT_DATE || strtotime($endDate) !== false) {
            return $endDate;
        }
        return $today;
    }

    public static function getUserVipType(int $uid): string
    {
        if ($uid <= 0) {
            return 'no';
        }
        $row = WalletService::ensureUserRow($uid);
        $vType = (string) ($row['vip_type'] ?? 'no');
        if ($vType !== 'vip') {
            return 'no';
        }
        $endDate = trim((string) ($row['vip_end_time'] ?? ''));
        if ($endDate === self::PERMANENT_DATE) {
            return 'boosvip';
        }
        $today = Db::todayRange()['date'];
        if ($endDate !== '' && strcmp($endDate, $today) > 0) {
            return 'vip';
        }
        return 'no';
    }

    public static function getUserVipData(int $uid): array
    {
        $groups = self::getGroups();
        $type = self::getUserVipType($uid);
        $group = $groups[$type];
        $total = (int) $group['down_limit'];
        $used = ($uid > 0) ? DownloadService::getUserTodayUsedCount($uid) : 0;
        $not = max(0, $total - $used);
        $rate = ($total > 0) ? (int) round(($used / $total) * 100) : 0;

        return [
            'type'     => $type,
            'name'     => $group['name'],
            'end_date' => self::getUserVipEndDate($uid),
            'downnums' => [
                'total' => $total,
                'used'  => $used,
                'not'   => $not,
                'rate'  => min(100, $rate),
            ],
        ];
    }

    /**
     * 开通 / 续费 / 降级 VIP（0=普通用户，9999=永久，其他=在有效到期日累加天数）
     */
    public static function grantVip(int $uid, int $dayNum, int $operatorUid = 0, string $source = 'order'): array
    {
        if ($uid <= 0) {
            return ['ok' => false, 'msg' => '用户无效', 'vip_type' => 'no', 'end_date' => ''];
        }
        WalletService::ensureUserRow($uid);
        $today = Db::todayRange()['date'];
        $db = Db::db();
        $tbl = Db::table('users');

        try {
            Db::beginTransaction();
            $locked = Db::fetchRowForUpdate(
                "SELECT `vip_type`, `vip_end_time` FROM `{$tbl}` WHERE `uid` = " . $uid . " FOR UPDATE"
            );

            $curType = (string) ($locked['vip_type'] ?? 'no');
            $curEnd = trim((string) ($locked['vip_end_time'] ?? ''));

            if ($dayNum <= 0) {
                $newVipType = 'no';
                $newEndDate = $today;
            } elseif ($dayNum === self::PERMANENT_DAY_NUM) {
                $newVipType = 'vip';
                $newEndDate = self::PERMANENT_DATE;
            } else {
                $newVipType = 'vip';
                if ($curType === 'vip' && $curEnd !== '' && $curEnd !== self::PERMANENT_DATE && strcmp($curEnd, $today) > 0) {
                    $baseTs = (int) strtotime($curEnd . ' 00:00:00 UTC');
                } else {
                    $baseTs = (int) strtotime($today . ' 00:00:00 UTC');
                }
                $newEndDate = gmdate('Y-m-d', $baseTs + ($dayNum * 86400));
            }

            $db->query(
                $db->update($tbl)
                    ->rows([
                        'vip_type'     => $newVipType,
                        'vip_end_time' => $newEndDate,
                        'updated_at'   => Db::now(),
                    ])
                    ->where('uid = ?', $uid)
            );
            Db::commit();

            Db::cacheDelete('valid_vip_count');
            return [
                'ok'       => true,
                'msg'      => '会员等级已更新',
                'vip_type' => ($newEndDate === self::PERMANENT_DATE ? 'boosvip' : $newVipType),
                'end_date' => $newEndDate,
            ];
        } catch (\Throwable $e) {
            Db::rollBack();
            return ['ok' => false, 'msg' => '更新会员失败：' . $e->getMessage(), 'vip_type' => 'no', 'end_date' => ''];
        }
    }

    /**
     * 统计当前全站有效 VIP + 永久 VIP 会员数（供首页统计模块使用）
     */
    public static function countValidVipUsers(): int
    {
        $cached = Db::cacheGet('valid_vip_count');
        if (is_numeric($cached)) {
            return (int) $cached;
        }
        $today = Db::todayRange()['date'];
        $db = Db::db();
        $tbl = Db::table('users');
        $sql = "SELECT COUNT(`uid`) AS cnt FROM `{$tbl}` WHERE `vip_type` = 'vip' AND (`vip_end_time` = '9999-09-09' OR `vip_end_time` > " . Db::quote($today) . ")";
        $row = $db->fetchRow($sql);
        $cnt = (int) ($row['cnt'] ?? 0);
        Db::cacheSet('valid_vip_count', $cnt, 300);
        return $cnt;
    }
}

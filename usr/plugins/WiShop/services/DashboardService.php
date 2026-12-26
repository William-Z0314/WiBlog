<?php

namespace TypechoPlugin\WiShop\Services;

use Typecho\Db as TypechoDb;
use TypechoPlugin\WiShop\Db;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 商城总览仪表盘统计、排行榜、数据清理与文章批量修改服务
 *
 * 严格兼容 PHP 7.4。
 */
class DashboardService
{
    /**
     * 侧栏角标计数（今日已付款订单数 + 今日待回复工单数）
     */
    public static function getMenuBadges(): array
    {
        $range = Db::todayRange();
        $db = Db::db();
        $oTbl = Db::table('orders');
        $tTbl = Db::table('tickets');

        $ordRow = $db->fetchRow(
            "SELECT COUNT(`id`) AS cnt FROM `{$oTbl}` WHERE `pay_status` = 1 AND `create_time` BETWEEN {$range['start']} AND {$range['end']}"
        );
        $tktRow = $db->fetchRow(
            "SELECT COUNT(`id`) AS cnt FROM `{$tTbl}` WHERE `status` = 0 AND `create_time` BETWEEN {$range['start']} AND {$range['end']}"
        );
        return [
            'today_paid_orders'     => (int) ($ordRow['cnt'] ?? 0),
            'today_pending_tickets' => (int) ($tktRow['cnt'] ?? 0),
        ];
    }

    /**
     * 获取商城仪表盘完整数据（4 卡片 + 4 排行榜 + 本月每日 4 序列 + 年度 1-12 月 3 序列）
     * $payScope: 'all' | 'online'（online 排除 pay_type IN (77,88,99)）
     */
    public static function getOverview(string $payScope = 'all'): array
    {
        $payScope = ($payScope === 'online') ? 'online' : 'all';
        $notIn = ($payScope === 'online') ? '0,77,88,99' : '0';

        $db = Db::db();
        $oTbl = Db::table('orders');
        $dTbl = Db::table('downloads');
        $aTbl = Db::table('affiliates');
        $suTbl = Db::table('users');
        $uTbl = $db->getPrefix() . 'users';
        $cTbl = $db->getPrefix() . 'contents';
        $range = Db::todayRange();
        $offset = (int) $range['offset'];

        // 1. 今日订单统计
        $ordRows = $db->fetchAll(
            "SELECT `pay_status`, COUNT(`id`) AS cnt, SUM(`pay_price`) AS amount "
            . "FROM `{$oTbl}` WHERE `pay_type` NOT IN ({$notIn}) "
            . "AND `create_time` BETWEEN {$range['start']} AND {$range['end']} "
            . "GROUP BY `pay_status`"
        ) ?: [];
        $unpaidCnt = 0;
        $unpaidSum = 0.0;
        $paidCnt = 0;
        $paidSum = 0.0;
        foreach ($ordRows as $r) {
            if ((int) $r['pay_status'] === 0) {
                $unpaidCnt = (int) $r['cnt'];
                $unpaidSum = round((float) $r['amount'], 2);
            } elseif ((int) $r['pay_status'] === 1) {
                $paidCnt = (int) $r['cnt'];
                $paidSum = round((float) $r['amount'], 2);
            }
        }
        $totalOrdCnt = $unpaidCnt + $paidCnt;
        $payRatio = $totalOrdCnt > 0 ? round(($paidCnt / $totalOrdCnt) * 100, 1) : 0.0;

        // 2. 今日下载统计
        $dRow = $db->fetchRow(
            "SELECT COUNT(`id`) AS total_cnt, COUNT(DISTINCT `cid`) AS prod_cnt, COUNT(DISTINCT `uid`) AS user_cnt "
            . "FROM `{$dTbl}` WHERE `create_time` BETWEEN {$range['start']} AND {$range['end']}"
        );
        $downTotal = (int) ($dRow['total_cnt'] ?? 0);
        $downProd = (int) ($dRow['prod_cnt'] ?? 0);
        $downUsers = (int) ($dRow['user_cnt'] ?? 0);
        $dupRatio = $downTotal > 0 ? round((1 - ($downProd / $downTotal)) * 100, 1) : 0.0;

        // 3. 今日推广统计
        $affRows = $db->fetchAll(
            "SELECT `status`, COUNT(`id`) AS cnt FROM `{$aTbl}` "
            . "WHERE `create_time` BETWEEN {$range['start']} AND {$range['end']} GROUP BY `status`"
        ) ?: [];
        $aff0 = 0;
        $aff1 = 0;
        $aff2 = 0;
        foreach ($affRows as $r) {
            $st = (int) $r['status'];
            if ($st === 0) {
                $aff0 = (int) $r['cnt'];
            } elseif ($st === 1) {
                $aff1 = (int) $r['cnt'];
            } elseif ($st === 2) {
                $aff2 = (int) $r['cnt'];
            }
        }
        $affTotal = $aff0 + $aff1 + $aff2;
        $affRatio = $affTotal > 0 ? round(($aff1 / $affTotal) * 100, 1) : 0.0;

        // 4. 今日用户统计
        $totalUsers = (int) (($db->fetchRow("SELECT COUNT(`uid`) AS cnt FROM `{$uTbl}`"))['cnt'] ?? 0);
        $todayUsers = (int) (($db->fetchRow(
            "SELECT COUNT(`uid`) AS cnt FROM `{$uTbl}` WHERE `created` BETWEEN {$range['start']} AND {$range['end']}"
        ))['cnt'] ?? 0);
        $bannedUsers = 0;
        try {
            $metaTbl = $db->getPrefix() . 'wi_user_meta';
            $bRow = $db->fetchRow("SELECT COUNT(`uid`) AS cnt FROM `{$metaTbl}` WHERE `banned` = 1");
            $bannedUsers = (int) ($bRow['cnt'] ?? 0);
        } catch (\Throwable $e) {
            $bannedUsers = 0;
        }
        $banRatio = $totalUsers > 0 ? round(($bannedUsers / $totalUsers) * 100, 1) : 0.0;

        // 5. 四大 Top 10 排行榜
        $topSales = $db->fetchAll(
            "SELECT `o`.`cid`, COUNT(`o`.`id`) AS cnt, SUM(`o`.`pay_price`) AS sum_price, `c`.`title` "
            . "FROM `{$oTbl}` AS `o` LEFT JOIN `{$cTbl}` AS `c` ON `o`.`cid` = `c`.`cid` "
            . "WHERE `o`.`pay_status` = 1 AND `o`.`order_type` = 1 "
            . "GROUP BY `o`.`cid` ORDER BY cnt DESC LIMIT 10"
        ) ?: [];

        $topDownloads = $db->fetchAll(
            "SELECT `d`.`cid`, COUNT(`d`.`id`) AS cnt, `c`.`title` "
            . "FROM `{$dTbl}` AS `d` LEFT JOIN `{$cTbl}` AS `c` ON `d`.`cid` = `c`.`cid` "
            . "GROUP BY `d`.`cid` ORDER BY cnt DESC LIMIT 10"
        ) ?: [];

        $topAff = $db->fetchAll(
            "SELECT `a`.`aff_uid` AS uid, COUNT(`a`.`id`) AS cnt, `u`.`name`, `u`.`screenName` "
            . "FROM `{$aTbl}` AS `a` LEFT JOIN `{$uTbl}` AS `u` ON `a`.`aff_uid` = `u`.`uid` "
            . "GROUP BY `a`.`aff_uid` ORDER BY cnt DESC LIMIT 10"
        ) ?: [];

        $topBalance = $db->fetchAll(
            "SELECT `s`.`uid`, `s`.`coin_balance`, `u`.`name`, `u`.`screenName` "
            . "FROM `{$suTbl}` AS `s` LEFT JOIN `{$uTbl}` AS `u` ON `s`.`uid` = `u`.`uid` "
            . "WHERE `s`.`coin_balance` > 0 ORDER BY `s`.`coin_balance` DESC LIMIT 10"
        ) ?: [];

        // 6. 本月每日统计图（1 号至当日，PHP 按站点时区聚合，彻底独立于 MySQL 会话时区）
        $localNow = time() + $offset;
        $curYear = (int) gmdate('Y', $localNow);
        $curMonth = (int) gmdate('m', $localNow);
        $curDay = (int) gmdate('d', $localNow);
        $monthStart = (int) strtotime(sprintf('%04d-%02d-01 00:00:00 UTC', $curYear, $curMonth)) - $offset;
        $monthEnd = $range['end'];

        $mRawRows = $db->fetchAll(
            "SELECT `create_time`, `pay_price`, `pay_status` "
            . "FROM `{$oTbl}` "
            . "WHERE `pay_type` NOT IN ({$notIn}) AND `pay_status` IN (0, 1) "
            . "AND `create_time` BETWEEN {$monthStart} AND {$monthEnd}"
        ) ?: [];
        $mByDay = [];
        foreach ($mRawRows as $r) {
            $dIdx = (int) gmdate('j', (int) $r['create_time'] + $offset);
            if (!isset($mByDay[$dIdx])) {
                $mByDay[$dIdx] = ['amount' => 0.0, 'paid_amount' => 0.0, 'cnt' => 0, 'paid_cnt' => 0];
            }
            $price = (float) $r['pay_price'];
            $mByDay[$dIdx]['amount'] += $price;
            $mByDay[$dIdx]['cnt'] += 1;
            if ((int) $r['pay_status'] === 1) {
                $mByDay[$dIdx]['paid_amount'] += $price;
                $mByDay[$dIdx]['paid_cnt'] += 1;
            }
        }
        $mCats = [];
        $mAmounts = [];
        $mPaidAmounts = [];
        $mCounts = [];
        $mPaidCounts = [];
        $mPaidTotalAmt = 0.0;
        $mPaidTotalCnt = 0;
        for ($d = 1; $d <= $curDay; $d++) {
            $mCats[] = $d . '日';
            $r = $mByDay[$d] ?? null;
            $amt = $r ? round((float) $r['amount'], 2) : 0.0;
            $pAmt = $r ? round((float) $r['paid_amount'], 2) : 0.0;
            $cnt = $r ? (int) $r['cnt'] : 0;
            $pCnt = $r ? (int) $r['paid_cnt'] : 0;
            $mAmounts[] = $amt;
            $mPaidAmounts[] = $pAmt;
            $mCounts[] = $cnt;
            $mPaidCounts[] = $pCnt;
            $mPaidTotalAmt += $pAmt;
            $mPaidTotalCnt += $pCnt;
        }

        // 7. 年度 1~当前月统计图（PHP 按站点时区聚合，总订单金额=未付+已付、已付款金额、订单数量）
        $yearStart = (int) strtotime(sprintf('%04d-01-01 00:00:00 UTC', $curYear)) - $offset;
        $yRawRows = $db->fetchAll(
            "SELECT `create_time`, `pay_price`, `pay_status` "
            . "FROM `{$oTbl}` "
            . "WHERE `pay_type` NOT IN ({$notIn}) AND `pay_status` IN (0, 1) "
            . "AND `create_time` BETWEEN {$yearStart} AND {$monthEnd}"
        ) ?: [];
        $yByMonth = [];
        foreach ($yRawRows as $r) {
            $mIdx = (int) gmdate('n', (int) $r['create_time'] + $offset);
            if (!isset($yByMonth[$mIdx])) {
                $yByMonth[$mIdx] = ['amount' => 0.0, 'paid_amount' => 0.0, 'cnt' => 0, 'paid_cnt' => 0];
            }
            $price = (float) $r['pay_price'];
            $yByMonth[$mIdx]['amount'] += $price;
            $yByMonth[$mIdx]['cnt'] += 1;
            if ((int) $r['pay_status'] === 1) {
                $yByMonth[$mIdx]['paid_amount'] += $price;
                $yByMonth[$mIdx]['paid_cnt'] += 1;
            }
        }
        $yCats = [];
        $yTotalAmt = [];
        $yPaidAmt = [];
        $yCounts = [];
        $yPaidTotalAmt = 0.0;
        $yPaidTotalCnt = 0;
        for ($m = 1; $m <= $curMonth; $m++) {
            $yCats[] = sprintf('%02d月', $m);
            $r = $yByMonth[$m] ?? null;
            $amt = $r ? round((float) $r['amount'], 2) : 0.0;
            $pAmt = $r ? round((float) $r['paid_amount'], 2) : 0.0;
            $cnt = $r ? (int) $r['cnt'] : 0;
            $pCnt = $r ? (int) $r['paid_cnt'] : 0;
            $yTotalAmt[] = $amt;
            $yPaidAmt[] = $pAmt;
            $yCounts[] = $cnt;
            $yPaidTotalAmt += $pAmt;
            $yPaidTotalCnt += $pCnt;
        }

        return [
            'pay_scope' => $payScope,
            'date'      => $range['date'],
            'today_orders' => [
                'paid_count'   => $paidCnt,
                'paid_amount'  => round($paidSum, 2),
                'total_count'  => $totalOrdCnt,
                'total_amount' => round($unpaidSum + $paidSum, 2),
                'pay_ratio'    => $payRatio,
            ],
            'today_downloads' => [
                'product_count' => $downProd,
                'total_count'   => $downTotal,
                'user_count'    => $downUsers,
                'dup_ratio'     => $dupRatio,
            ],
            'today_aff' => [
                'total_count' => $affTotal,
                'unwithdrawn' => $aff0,
                'pending'     => $aff1,
                'completed'   => $aff2,
                'apply_ratio' => $affRatio,
            ],
            'today_users' => [
                'today_register' => $todayUsers,
                'total_users'    => $totalUsers,
                'banned_users'   => $bannedUsers,
                'ban_ratio'      => $banRatio,
            ],
            'top_sales'     => $topSales,
            'top_downloads' => $topDownloads,
            'top_aff'       => $topAff,
            'top_balance'   => $topBalance,
            'month_chart'   => [
                'title'      => sprintf('(%02d月总计) 营业额：￥%s | %d条', $curMonth, number_format($mPaidTotalAmt, 2, '.', ''), $mPaidTotalCnt),
                'categories' => $mCats,
                'series'     => [
                    ['name' => '总订单金额', 'data' => $mAmounts],
                    ['name' => '已付款金额', 'data' => $mPaidAmounts],
                    ['name' => '总订单数量', 'data' => $mCounts],
                    ['name' => '已付款订单数量', 'data' => $mPaidCounts],
                ],
            ],
            'year_chart'    => [
                'title'      => sprintf('(%04d年总计) 营业额：￥%s | %d条', $curYear, number_format($yPaidTotalAmt, 2, '.', ''), $yPaidTotalCnt),
                'categories' => $yCats,
                'series'     => [
                    ['name' => '总订单金额/￥', 'data' => $yTotalAmt],
                    ['name' => '已付款金额/￥', 'data' => $yPaidAmt],
                    ['name' => '订单数量/条', 'data' => $yCounts],
                ],
            ],
        ];
    }

    /**
     * 数据清理面板统计概览
     */
    public static function getCleanupStats(): array
    {
        $db = Db::db();
        $now = Db::now();
        $oTbl = Db::table('orders');
        $dTbl = Db::table('downloads');
        $cTbl = Db::table('cdks');
        $tTbl = Db::table('tickets');

        $ordTotal = (int) (($db->fetchRow("SELECT COUNT(`id`) AS cnt FROM `{$oTbl}`"))['cnt'] ?? 0);
        $ordUnpaid = (int) (($db->fetchRow("SELECT COUNT(`id`) AS cnt FROM `{$oTbl}` WHERE `pay_status` = 0 AND `create_time` < " . ($now - 86400)))['cnt'] ?? 0);

        $downTotal = (int) (($db->fetchRow("SELECT COUNT(`id`) AS cnt FROM `{$dTbl}`"))['cnt'] ?? 0);
        $downOld = (int) (($db->fetchRow("SELECT COUNT(`id`) AS cnt FROM `{$dTbl}` WHERE `create_time` < " . ($now - 7 * 86400)))['cnt'] ?? 0);

        $cdkTotal = (int) (($db->fetchRow("SELECT COUNT(`id`) AS cnt FROM `{$cTbl}`"))['cnt'] ?? 0);
        $cdkExpired = (int) (($db->fetchRow("SELECT COUNT(`id`) AS cnt FROM `{$cTbl}` WHERE (`status` = 0 AND `expiry_time` < {$now}) OR `status` = -1"))['cnt'] ?? 0);

        $tktTotal = (int) (($db->fetchRow("SELECT COUNT(`id`) AS cnt FROM `{$tTbl}`"))['cnt'] ?? 0);
        $tktClosedOld = (int) (($db->fetchRow("SELECT COUNT(`id`) AS cnt FROM `{$tTbl}` WHERE `status` = 3 AND `updated_time` < " . ($now - 90 * 86400)))['cnt'] ?? 0);

        return [
            'order'    => ['total' => $ordTotal, 'cleanable' => $ordUnpaid, 'ratio' => $ordTotal > 0 ? round($ordUnpaid / $ordTotal * 100, 1) : 0],
            'down'     => ['total' => $downTotal, 'cleanable' => $downOld, 'ratio' => $downTotal > 0 ? round($downOld / $downTotal * 100, 1) : 0],
            'cdk'      => ['total' => $cdkTotal, 'cleanable' => $cdkExpired, 'ratio' => $cdkTotal > 0 ? round($cdkExpired / $cdkTotal * 100, 1) : 0],
            'ticket'   => ['total' => $tktTotal, 'cleanable' => $tktClosedOld, 'ratio' => $tktTotal > 0 ? round($tktClosedOld / $tktTotal * 100, 1) : 0],
            'optimize' => ['tables' => 7],
        ];
    }

    /**
     * 执行指定数据清理任务
     */
    public static function runCleanup(string $hook, int $days = 0): array
    {
        $db = Db::db();
        $now = Db::now();

        switch ($hook) {
            case 'order':
                $d = max(1, $days > 0 ? $days : 1);
                $cutoff = $now - ($d * 86400);
                $cnt = (int) $db->query(
                    "DELETE FROM `" . Db::table('orders') . "` WHERE `pay_status` = 0 AND `create_time` < {$cutoff}",
                    TypechoDb::WRITE,
                    TypechoDb::DELETE
                );
                return ['ok' => true, 'affected' => $cnt, 'msg' => sprintf('已清理 %d 天前未支付订单 %d 条', $d, $cnt)];

            case 'down':
                $d = max(1, $days > 0 ? $days : 7); // 至少保留 1 天确保当日配额不误删
                $cutoff = $now - ($d * 86400);
                $cnt = (int) $db->query(
                    "DELETE FROM `" . Db::table('downloads') . "` WHERE `create_time` < {$cutoff}",
                    TypechoDb::WRITE,
                    TypechoDb::DELETE
                );
                Db::cacheDelete('ranking_down_num');
                return ['ok' => true, 'affected' => $cnt, 'msg' => sprintf('已清理 %d 天前下载日志 %d 条', $d, $cnt)];

            case 'cdk':
                $cnt = (int) $db->query(
                    "DELETE FROM `" . Db::table('cdks') . "` WHERE (`status` = 0 AND `expiry_time` < {$now}) OR `status` = -1",
                    TypechoDb::WRITE,
                    TypechoDb::DELETE
                );
                return ['ok' => true, 'affected' => $cnt, 'msg' => sprintf('已清理过期/失效未使用卡券 %d 张', $cnt)];

            case 'ticket':
                $d = max(1, $days > 0 ? $days : 90);
                $cutoff = $now - ($d * 86400);
                $rows = $db->fetchAll(
                    "SELECT `id` FROM `" . Db::table('tickets') . "` WHERE `status` = 3 AND `updated_time` < {$cutoff}"
                ) ?: [];
                $cnt = 0;
                foreach ($rows as $r) {
                    if (TicketService::delete((int) $r['id'])) {
                        $cnt++;
                    }
                }
                return ['ok' => true, 'affected' => $cnt, 'msg' => sprintf('已清理 %d 天前已关闭工单 %d 条（含附件）', $d, $cnt)];

            case 'optimize':
                $suffixes = ['orders', 'cdks', 'downloads', 'affiliates', 'tickets', 'users', 'balance_logs'];
                $tables = [];
                foreach ($suffixes as $s) {
                    $tables[] = '`' . Db::table($s) . '`';
                }
                $db->query('OPTIMIZE TABLE ' . implode(', ', $tables), TypechoDb::WRITE, TypechoDb::SELECT);
                return ['ok' => true, 'affected' => count($tables), 'msg' => sprintf('已优化 %d 张商城数据表', count($tables))];

            case 'cache':
                Db::purgeCache('wishop.cleanup');
                return ['ok' => true, 'affected' => 1, 'msg' => '已清理商城内存缓存并刷新整站页面缓存'];

            default:
                return ['ok' => false, 'affected' => 0, 'msg' => '未知清理指令'];
        }
    }

    /**
     * 批量修改文章商城字段（支持三态：留空/null 跳过不覆盖）
     */
    public static function bulkEditPosts(array $cids, array $fields, bool $allMatching = false, int $mid = 0): array
    {
        $db = Db::db();
        $targetCids = [];

        if ($allMatching) {
            $cTbl = $db->getPrefix() . 'contents';
            $rTbl = $db->getPrefix() . 'relationships';
            if ($mid > 0) {
                $rows = $db->fetchAll(
                    "SELECT `c`.`cid` FROM `{$cTbl}` AS `c` INNER JOIN `{$rTbl}` AS `r` ON `c`.`cid` = `r`.`cid` "
                    . "WHERE `c`.`type` = 'post' AND `c`.`status` = 'publish' AND `r`.`mid` = {$mid}"
                ) ?: [];
            } else {
                $rows = $db->fetchAll(
                    "SELECT `cid` FROM `{$cTbl}` WHERE `type` = 'post' AND `status` = 'publish'"
                ) ?: [];
            }
            foreach ($rows as $r) {
                $targetCids[] = (int) $r['cid'];
            }
        } else {
            foreach ($cids as $id) {
                $v = (int) $id;
                if ($v > 0) {
                    $targetCids[] = $v;
                }
            }
        }

        $targetCids = array_values(array_unique($targetCids));
        if (empty($targetCids)) {
            return ['ok' => false, 'updated' => 0, 'msg' => '未选中或未匹配到任何文章'];
        }

        $updates = [];
        if (isset($fields['shop_price']) && trim((string) $fields['shop_price']) !== '') {
            $updates['shop_price'] = (string) round(max(0.0, (float) $fields['shop_price']), 2);
        }
        if (isset($fields['shop_vip_rate']) && trim((string) $fields['shop_vip_rate']) !== '') {
            $r = (float) $fields['shop_vip_rate'];
            if ($r < 0 || $r > 1) {
                $r = 1.0;
            }
            $updates['shop_vip_rate'] = (string) (floor($r * 100) / 100);
        }
        foreach (['shop_boosvip_free', 'shop_close_novip_pay', 'shop_status'] as $triKey) {
            if (isset($fields[$triKey]) && ($fields[$triKey] === '0' || $fields[$triKey] === '1' || $fields[$triKey] === 0 || $fields[$triKey] === 1)) {
                $updates[$triKey] = (string) ((int) $fields[$triKey]);
            }
        }

        if (empty($updates)) {
            return ['ok' => false, 'updated' => 0, 'msg' => '请至少填写一个需要批量修改的字段'];
        }

        $updatedPosts = 0;
        foreach ($targetCids as $cid) {
            foreach ($updates as $k => $v) {
                PriceService::setPostField($cid, $k, $v);
            }
            $updatedPosts++;
        }

        Db::purgeCache('wishop.bulk_edit');
        return [
            'ok'      => true,
            'updated' => $updatedPosts,
            'msg'     => sprintf('已批量修改 %d 篇文章的商城字段', $updatedPosts),
        ];
    }

    /**
     * 侧栏排行榜商城维度（down_num / pay_num）
     */
    public static function rankingPostIds(string $type, int $limit = 6): array
    {
        $limit = max(1, min(30, $limit));
        $type = ($type === 'pay_num') ? 'pay_num' : 'down_num';
        $cacheKey = 'ranking_' . $type;
        $cached = Db::cacheGet($cacheKey);
        if (is_array($cached)) {
            return array_slice($cached, 0, $limit);
        }

        $db = Db::db();
        if ($type === 'pay_num') {
            $tbl = Db::table('orders');
            $rows = $db->fetchAll(
                "SELECT `cid`, COUNT(`id`) AS metric FROM `{$tbl}` WHERE `order_type` = 1 AND `pay_status` = 1 AND `cid` > 0 GROUP BY `cid` ORDER BY metric DESC LIMIT 30"
            ) ?: [];
        } else {
            $tbl = Db::table('downloads');
            $rows = $db->fetchAll(
                "SELECT `cid`, COUNT(`id`) AS metric FROM `{$tbl}` WHERE `cid` > 0 GROUP BY `cid` ORDER BY metric DESC LIMIT 30"
            ) ?: [];
        }
        $out = [];
        foreach ($rows as $r) {
            $out[] = ['cid' => (int) $r['cid'], 'metric' => (int) $r['metric']];
        }
        Db::cacheSet($cacheKey, $out, 300);
        return array_slice($out, 0, $limit);
    }
}

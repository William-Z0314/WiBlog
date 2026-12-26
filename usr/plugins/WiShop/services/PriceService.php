<?php

namespace TypechoPlugin\WiShop\Services;

use TypechoPlugin\WiShop\Db;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 文章商城字段读取、汇率换算与价格矩阵服务
 *
 * 复用 typecho_fields 13 个 shop_* 字段，兼容批量预取缓存（消除 N+1 SQL）。
 * 严格兼容 PHP 7.4。
 */
class PriceService
{
    public const POST_FIELD_KEYS = [
        'shop_price',
        'shop_vip_rate',
        'shop_close_novip_pay',
        'shop_boosvip_free',
        'shop_paynum',
        'shop_status',
        'shop_downurls',
        'shop_demourl',
        'shop_diy_btn',
        'shop_extra_info',
        'shop_video_enabled',
        'shop_video_free',
        'shop_video_list',
    ];

    /** @var array 请求级字段缓存 [cid => array] */
    private static $fieldsCache = [];

    /**
     * 人民币与站内币互转
     * - to='coin': RMB -> 站内币
     * - to='rmb' : 站内币 -> RMB
     */
    public static function convertAmount(float $amount, string $to = 'coin'): float
    {
        $rate = max(1, (int) Db::setting('shop_coin_rate', 10));
        if ($to === 'coin') {
            return round($amount * $rate, 2);
        }
        if ($to === 'rmb') {
            return round($amount / $rate, 2);
        }
        return round($amount, 2);
    }

    /**
     * 批量预取多个文章的 shop_* 字段，避免列表页 N+1 SQL
     */
    public static function prefetchPostFields(array $cids): void
    {
        $missing = [];
        foreach ($cids as $cid) {
            $id = (int) $cid;
            if ($id > 0 && !isset(self::$fieldsCache[$id])) {
                $missing[] = $id;
            }
        }
        if (empty($missing)) {
            return;
        }

        $db = Db::db();
        $rows = $db->fetchAll(
            $db->select('cid', 'name', 'str_value', 'int_value', 'float_value', 'type')
                ->from('table.fields')
                ->where('cid IN ?', $missing)
                ->where('name IN ?', self::POST_FIELD_KEYS)
        ) ?: [];

        $grouped = [];
        foreach ($missing as $id) {
            $grouped[$id] = [];
        }
        foreach ($rows as $r) {
            $id = (int) $r['cid'];
            $type = (string) ($r['type'] ?? 'str');
            if ($type === 'int') {
                $val = (string) $r['int_value'];
            } elseif ($type === 'float') {
                $val = (string) $r['float_value'];
            } else {
                $val = (string) $r['str_value'];
            }
            $grouped[$id][(string) $r['name']] = $val;
        }

        foreach ($grouped as $id => $map) {
            self::$fieldsCache[$id] = self::normalizeFields($map);
        }
    }

    public static function clearPostFieldsCache(int $cid = 0): void
    {
        if ($cid > 0) {
            unset(self::$fieldsCache[$cid]);
        } else {
            self::$fieldsCache = [];
        }
    }

    public static function getPostShopFields(int $cid): array
    {
        if ($cid <= 0) {
            return self::normalizeFields([]);
        }
        if (isset(self::$fieldsCache[$cid])) {
            return self::$fieldsCache[$cid];
        }
        self::prefetchPostFields([$cid]);
        return self::$fieldsCache[$cid] ?? self::normalizeFields([]);
    }

    /**
     * 写入或更新单个文章自定义字段
     */
    public static function setPostField(int $cid, string $name, string $value): void
    {
        if ($cid <= 0 || !in_array($name, self::POST_FIELD_KEYS, true)) {
            return;
        }
        $db = Db::db();
        $exists = $db->fetchRow(
            $db->select('cid')->from('table.fields')->where('cid = ? AND name = ?', $cid, $name)
        );
        if ($exists) {
            $db->query(
                $db->update('table.fields')
                    ->rows(['type' => 'str', 'str_value' => $value, 'int_value' => 0, 'float_value' => 0])
                    ->where('cid = ? AND name = ?', $cid, $name)
            );
        } else {
            $db->query(
                $db->insert('table.fields')->rows([
                    'cid'         => $cid,
                    'name'        => $name,
                    'type'        => 'str',
                    'str_value'   => $value,
                    'int_value'   => 0,
                    'float_value' => 0,
                ])
            );
        }
        unset(self::$fieldsCache[$cid]);
    }

    /**
     * 计算文章 4 档站内币价格矩阵
     * 返回 ['default'=>float, 'no'=>float|false, 'vip'=>float, 'boosvip'=>float]
     */
    public static function calcPostPrices(int $cid): array
    {
        $f = self::getPostShopFields($cid);
        $coinPrice = $f['has_price'] ? $f['shop_price'] : 0.0;
        $vipRate = $f['shop_vip_rate'];

        $prices = [
            'default' => $coinPrice,
            'no'      => $f['shop_close_novip_pay'] ? false : $coinPrice,
            'vip'     => round($coinPrice * $vipRate, 2),
            'boosvip' => $f['shop_boosvip_free'] ? 0.0 : round($coinPrice * $vipRate, 2),
        ];
        return $prices;
    }

    /**
     * 获取指定用户购买该文章的站内币价格（普通用户禁购返回 false）
     *
     * @return float|false
     */
    public static function getUserPostPrice(int $uid, int $cid)
    {
        $prices = self::calcPostPrices($cid);
        $vipType = VipService::getUserVipType($uid);
        if (!array_key_exists($vipType, $prices)) {
            $vipType = 'no';
        }
        return $prices[$vipType];
    }

    public static function postIsDownPay(int $cid): bool
    {
        $f = self::getPostShopFields($cid);
        return $f['has_price'] && $f['shop_status'];
    }

    public static function postIsHidePay(int $cid, ?string $content = null): bool
    {
        $f = self::getPostShopFields($cid);
        if (!$f['has_price']) {
            return false;
        }
        if ($content === null) {
            $db = Db::db();
            $row = $db->fetchRow($db->select('text')->from('table.contents')->where('cid = ?', $cid));
            $content = is_array($row) ? (string) ($row['text'] ?? '') : '';
        }
        return (strpos($content, '[rihide') !== false
            || strpos($content, '[ri-hide') !== false
            || strpos($content, '[wi-pay-hide') !== false);
    }

    public static function postIsVideoPay(int $cid): bool
    {
        $f = self::getPostShopFields($cid);
        return $f['has_price'] && $f['shop_video_enabled'] && !$f['shop_video_free'];
    }

    public static function postIsPay(int $cid, ?string $content = null): bool
    {
        return self::postIsDownPay($cid) || self::postIsVideoPay($cid) || self::postIsHidePay($cid, $content);
    }

    public static function postIsVipPay(int $cid, ?string $content = null): bool
    {
        if (!self::postIsPay($cid, $content)) {
            return false;
        }
        $prices = self::calcPostPrices($cid);
        return ($prices['default'] !== $prices['vip']) || ($prices['default'] !== $prices['boosvip']);
    }

    /**
     * 增加文章已售数量（支持原子累加）
     */
    public static function incrementSalesCount(int $cid): int
    {
        $f = self::getPostShopFields($cid);
        $next = $f['shop_paynum'] + 1;
        self::setPostField($cid, 'shop_paynum', (string) $next);
        return $next;
    }

    private static function normalizeFields(array $map): array
    {
        $rawPrice = isset($map['shop_price']) ? trim((string) $map['shop_price']) : '';
        $hasPrice = ($rawPrice !== '' && is_numeric($rawPrice));
        $price = $hasPrice ? round(max(0.0, (float) $rawPrice), 2) : 0.0;

        $rawRate = isset($map['shop_vip_rate']) ? trim((string) $map['shop_vip_rate']) : '';
        if ($rawRate === '' || !is_numeric($rawRate)) {
            $vipRate = 1.0;
        } else {
            $r = (float) $rawRate;
            if ($r < 0) {
                $vipRate = 0.0;
            } elseif ($r > 1) {
                $vipRate = 1.0;
            } else {
                $vipRate = floor($r * 100) / 100;
            }
        }

        $downurls = [];
        if (!empty($map['shop_downurls'])) {
            $decoded = json_decode((string) $map['shop_downurls'], true);
            if (is_array($decoded)) {
                foreach ($decoded as $idx => $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $url = trim((string) ($item['url'] ?? ''));
                    if ($url === '') {
                        continue;
                    }
                    $downurls[] = [
                        'name' => trim((string) ($item['name'] ?? '')) ?: ('下载地址 ' . ($idx + 1)),
                        'url'  => $url,
                        'pwd'  => trim((string) ($item['pwd'] ?? '')),
                    ];
                }
            }
        }

        $extraInfo = [];
        if (!empty($map['shop_extra_info'])) {
            $decoded = json_decode((string) $map['shop_extra_info'], true);
            if (is_array($decoded)) {
                foreach ($decoded as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $t = trim((string) ($item['title'] ?? ''));
                    $d = trim((string) ($item['desc'] ?? ''));
                    if ($t !== '' || $d !== '') {
                        $extraInfo[] = ['title' => $t, 'desc' => $d];
                    }
                }
            }
        }

        $videoList = [];
        if (!empty($map['shop_video_list'])) {
            $decoded = json_decode((string) $map['shop_video_list'], true);
            if (is_array($decoded)) {
                foreach ($decoded as $idx => $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $src = trim((string) ($item['src'] ?? ''));
                    if ($src === '') {
                        continue;
                    }
                    $videoList[] = [
                        'title' => trim((string) ($item['title'] ?? '')) ?: ('第' . ($idx + 1) . '集'),
                        'src'   => $src,
                        'img'   => trim((string) ($item['img'] ?? '')),
                    ];
                }
            }
        }

        return [
            'has_price'            => $hasPrice,
            'shop_price'           => $price,
            'shop_vip_rate'        => $vipRate,
            'shop_close_novip_pay' => !empty($map['shop_close_novip_pay']) && $map['shop_close_novip_pay'] !== '0',
            'shop_boosvip_free'    => !empty($map['shop_boosvip_free']) && $map['shop_boosvip_free'] !== '0',
            'shop_paynum'          => max(0, (int) ($map['shop_paynum'] ?? 0)),
            'shop_status'          => !empty($map['shop_status']) && $map['shop_status'] !== '0',
            'shop_downurls'        => $downurls,
            'shop_demourl'         => trim((string) ($map['shop_demourl'] ?? '')),
            'shop_diy_btn'         => trim((string) ($map['shop_diy_btn'] ?? '')),
            'shop_extra_info'      => $extraInfo,
            'shop_video_enabled'   => !empty($map['shop_video_enabled']) && $map['shop_video_enabled'] !== '0',
            'shop_video_free'      => !empty($map['shop_video_free']) && $map['shop_video_free'] !== '0',
            'shop_video_list'      => $videoList,
        ];
    }
}

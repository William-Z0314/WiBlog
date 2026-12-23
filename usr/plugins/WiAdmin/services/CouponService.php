<?php

namespace TypechoPlugin\WiAdmin\Services;

use Typecho\Common;
use Typecho\Db as TypechoDb;
use TypechoPlugin\WiAdmin\Db;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 结构化优惠码业务服务（#8）
 *
 * 严格兼容 PHP 7.4，封装查询、校验保存、启停、删除、统计防刷、状态判定及旧配置一键迁移。
 */
class CouponService
{
    /** 即将过期判定阈值（7 天） */
    private const EXPIRING_SOON_SECONDS = 604800;

    /**
     * 获取优惠码列表并附加状态计算字段
     */
    public static function listAll(bool $enabledOnly = false, bool $excludeExpired = false): array
    {
        $rows = Db::coupons($enabledOnly, $excludeExpired);
        $now = time();
        $result = [];
        foreach ($rows as $row) {
            $row['id'] = (int) ($row['id'] ?? 0);
            $row['expires_at'] = (int) ($row['expires_at'] ?? 0);
            $row['copy_count'] = (int) ($row['copy_count'] ?? 0);
            $row['click_count'] = (int) ($row['click_count'] ?? 0);
            $row['sort'] = (int) ($row['sort'] ?? 0);
            $row['enabled'] = !empty($row['enabled']) ? 1 : 0;
            $row['status_info'] = self::statusInfo($row, $now);
            $result[] = $row;
        }
        return $result;
    }

    /**
     * 查询单条优惠码
     */
    public static function find(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $row = Db::coupon($id);
        if (!$row) {
            return null;
        }
        $row['id'] = (int) ($row['id'] ?? 0);
        $row['expires_at'] = (int) ($row['expires_at'] ?? 0);
        $row['copy_count'] = (int) ($row['copy_count'] ?? 0);
        $row['click_count'] = (int) ($row['click_count'] ?? 0);
        $row['sort'] = (int) ($row['sort'] ?? 0);
        $row['enabled'] = !empty($row['enabled']) ? 1 : 0;
        $row['status_info'] = self::statusInfo($row);
        return $row;
    }

    /**
     * 判定单条优惠码的展示状态（启用中 / 即将过期 / 长期有效 / 已过期 / 已停用）
     */
    public static function statusInfo(array $row, ?int $now = null): array
    {
        $now = $now !== null ? $now : time();
        $enabled = !empty($row['enabled']);
        $expiresAt = (int) ($row['expires_at'] ?? 0);
        $isExpired = $expiresAt > 0 && $expiresAt < $now;
        $isExpiringSoon = $expiresAt > 0 && !$isExpired && ($expiresAt - $now) <= self::EXPIRING_SOON_SECONDS;

        if (!$enabled) {
            $key = 'disabled';
            $label = '已停用';
            $tone = 'gray';
        } elseif ($isExpired) {
            $key = 'expired';
            $label = '已过期';
            $tone = 'red';
        } elseif ($isExpiringSoon) {
            $key = 'expiring';
            $label = '即将过期';
            $tone = 'orange';
        } elseif ($expiresAt > 0) {
            $key = 'active';
            $label = '进行中';
            $tone = 'green';
        } else {
            $key = 'permanent';
            $label = '长期有效';
            $tone = 'green';
        }

        return [
            'enabled'          => $enabled,
            'expires_at'       => $expiresAt,
            'is_expired'       => $isExpired,
            'is_expiring_soon' => $isExpiringSoon,
            'key'              => $key,
            'label'            => $label,
            'tone'             => $tone,
        ];
    }

    /**
     * 计算后台顶部汇总指标
     */
    public static function summary(?array $rows = null): array
    {
        if ($rows === null) {
            $rows = self::listAll(false, false);
        }

        $total = count($rows);
        $active = 0;
        $expired = 0;
        $disabled = 0;
        $totalCopies = 0;
        $totalClicks = 0;

        foreach ($rows as $row) {
            $info = isset($row['status_info']) && is_array($row['status_info'])
                ? $row['status_info']
                : self::statusInfo($row);

            if (!$info['enabled']) {
                $disabled++;
            } elseif ($info['is_expired']) {
                $expired++;
            } else {
                $active++;
            }

            $totalCopies += (int) ($row['copy_count'] ?? 0);
            $totalClicks += (int) ($row['click_count'] ?? 0);
        }

        return [
            'total'        => $total,
            'active'       => $active,
            'expired'      => $expired,
            'disabled'     => $disabled,
            'total_copies' => $totalCopies,
            'total_clicks' => $totalClicks,
        ];
    }

    /**
     * 校验并保存优惠码（新增或更新）
     */
    public static function save(array $input, int $id = 0): array
    {
        $merchant = trim((string) ($input['merchant'] ?? ''));
        $title = trim((string) ($input['title'] ?? ''));
        $code = trim((string) ($input['code'] ?? ''));
        $discountLabel = trim((string) ($input['discount_label'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $affUrlRaw = trim((string) ($input['aff_url'] ?? ''));
        $badge = trim((string) ($input['badge'] ?? ''));
        $expiresRaw = $input['expires_at'] ?? '';
        $sort = (int) ($input['sort'] ?? 0);
        $enabled = !empty($input['enabled']) ? 1 : 0;

        if ($code === '' && $affUrlRaw === '') {
            return ['ok' => false, 'message' => '请至少填写优惠码或直达链接。'];
        }

        if ($title === '') {
            if ($merchant !== '' && $discountLabel !== '') {
                $title = $merchant . ' ' . $discountLabel;
            } elseif ($merchant !== '') {
                $title = $merchant . ' 专属优惠';
            } elseif ($description !== '') {
                $title = mb_substr($description, 0, 60);
            } else {
                $title = '优惠码 ' . $code;
            }
        }

        $affUrl = '';
        if ($affUrlRaw !== '') {
            $affUrl = self::sanitizeAffUrl($affUrlRaw);
            if ($affUrl === '') {
                return ['ok' => false, 'message' => '跳转链接仅支持 http://、https:// 或站内 /go/... 相对路径。'];
            }
        }

        $expiresAt = 0;
        if (is_int($expiresRaw) || (is_string($expiresRaw) && preg_match('/^\d+$/', trim($expiresRaw)))) {
            $expiresAt = max(0, (int) $expiresRaw);
        } elseif (is_string($expiresRaw) && trim($expiresRaw) !== '') {
            $parsed = self::parseExpiryInput($expiresRaw);
            if ($parsed === null) {
                return ['ok' => false, 'message' => '有效期日期格式不正确，请使用 YYYY-MM-DD 格式。'];
            }
            $expiresAt = $parsed;
        }

        if ($id > 0 && !Db::coupon($id)) {
            return ['ok' => false, 'message' => '要编辑的优惠码不存在。'];
        }

        $data = [
            'merchant'       => mb_substr($merchant, 0, 80),
            'title'          => mb_substr($title, 0, 120),
            'code'           => mb_substr($code, 0, 80),
            'discount_label' => mb_substr($discountLabel, 0, 60),
            'description'    => mb_substr($description, 0, 255),
            'aff_url'        => mb_substr($affUrl, 0, 500),
            'badge'          => mb_substr($badge, 0, 40),
            'expires_at'     => $expiresAt,
            'sort'           => $sort,
            'enabled'        => $enabled,
        ];

        $savedId = Db::saveCoupon($data, $id);
        Db::log(
            $id > 0 ? 'coupon.update' : 'coupon.create',
            'coupon:' . $savedId,
            $data['title'] . ($data['code'] !== '' ? ' [' . $data['code'] . ']' : '')
        );

        return [
            'ok'      => true,
            'id'      => $savedId,
            'message' => $id > 0 ? '优惠码已更新。' : '优惠码已创建。',
        ];
    }

    /**
     * 切换优惠码启用/停用状态
     */
    public static function toggle(int $id): array
    {
        $coupon = Db::coupon($id);
        if (!$coupon) {
            return ['ok' => false, 'message' => '优惠码不存在。'];
        }
        $next = empty($coupon['enabled']) ? 1 : 0;
        Db::saveCoupon(['enabled' => $next], $id);
        Db::log('coupon.toggle', 'coupon:' . $id, ($next ? '启用' : '停用') . ' ' . (string) ($coupon['code'] ?? ''));

        return [
            'ok'      => true,
            'id'      => $id,
            'enabled' => $next,
            'message' => $next ? '优惠码已启用。' : '优惠码已停用。',
        ];
    }

    /**
     * 删除优惠码
     */
    public static function delete(int $id): array
    {
        $coupon = Db::coupon($id);
        if (!$coupon) {
            return ['ok' => false, 'message' => '优惠码不存在。'];
        }
        Db::deleteCoupon($id);
        Db::log('coupon.delete', 'coupon:' . $id, (string) ($coupon['title'] ?? '') . ' [' . (string) ($coupon['code'] ?? '') . ']');

        return [
            'ok'      => true,
            'id'      => $id,
            'message' => '优惠码已删除。',
        ];
    }

    /**
     * 记录复制或跳转点击统计（同 IP + ID + 类型 10 秒防刷）
     */
    public static function track(int $id, string $type = 'copy', string $ip = ''): array
    {
        $event = $type === 'click' ? 'click' : 'copy';
        if ($id <= 0) {
            return ['ok' => false, 'message' => '无效的优惠码 ID。'];
        }
        $coupon = Db::coupon($id);
        if (!$coupon) {
            return ['ok' => false, 'message' => '优惠码不存在。'];
        }

        $counted = false;
        $rateKey = 'cpn_' . $event . '_' . md5($ip . ':' . $id);
        if (Db::cacheGet($rateKey) === null) {
            $counted = Db::incrementCouponStat($id, $event);
            Db::cacheSet($rateKey, 1, 10);
        }

        return [
            'ok'      => true,
            'id'      => $id,
            'event'   => $event,
            'counted' => $counted,
        ];
    }

    /**
     * 从旧主题配置（theme:wi-blog 的 coupons 多行文本）一键迁移至 wi_coupons 表（幂等去重）
     */
    public static function migrateFromTheme(): array
    {
        $raw = self::readLegacyThemeCouponsRaw();
        if ($raw === '') {
            return [
                'ok'          => false,
                'imported'    => 0,
                'skipped'     => 0,
                'total_found' => 0,
                'message'     => '未在主题配置中找到可导入的旧版优惠码文本。',
            ];
        }

        $parsed = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
            $line = trim((string) $line);
            if ($line === '') {
                continue;
            }
            $parts = explode('|', $line, 2);
            $code = trim($parts[0]);
            if ($code === '') {
                continue;
            }
            $parsed[] = [
                'code' => $code,
                'desc' => isset($parts[1]) ? trim($parts[1]) : '',
            ];
        }

        if (empty($parsed)) {
            return [
                'ok'          => false,
                'imported'    => 0,
                'skipped'     => 0,
                'total_found' => 0,
                'message'     => '主题配置中的优惠码格式为空，未找到可导入项。',
            ];
        }

        // 已有优惠码集合（按不区分大小写 code 去重，确保幂等）
        $existingCodes = [];
        $maxSort = 0;
        foreach (Db::coupons(false, false) as $row) {
            $c = strtolower(trim((string) ($row['code'] ?? '')));
            if ($c !== '') {
                $existingCodes[$c] = true;
            }
            $s = (int) ($row['sort'] ?? 0);
            if ($s > $maxSort) {
                $maxSort = $s;
            }
        }

        $imported = 0;
        $skipped = 0;
        $sortStep = $maxSort > 0 ? $maxSort + 10 : 10;

        foreach ($parsed as $item) {
            $key = strtolower($item['code']);
            if (isset($existingCodes[$key])) {
                $skipped++;
                continue;
            }

            $desc = $item['desc'];
            $discount = self::inferDiscountLabel($desc);
            $title = $desc !== '' ? mb_substr($desc, 0, 120) : ('专属优惠 ' . $item['code']);

            Db::saveCoupon([
                'merchant'       => '',
                'title'          => $title,
                'code'           => mb_substr($item['code'], 0, 80),
                'discount_label' => mb_substr($discount, 0, 60),
                'description'    => mb_substr($desc, 0, 255),
                'aff_url'        => '',
                'badge'          => '热推',
                'expires_at'     => 0,
                'sort'           => $sortStep,
                'enabled'        => 1,
            ], 0);

            $existingCodes[$key] = true;
            $sortStep += 10;
            $imported++;
        }

        Db::log('coupon.migrate', 'theme:wi-blog', '导入 ' . $imported . ' 条，跳过重复 ' . $skipped . ' 条');

        if ($imported === 0 && $skipped > 0) {
            $msg = '旧主题配置中的 ' . $skipped . ' 条优惠码已全部存在，无需重复导入。';
        } elseif ($skipped > 0) {
            $msg = '成功从主题配置导入 ' . $imported . ' 条优惠码（已自动跳过 ' . $skipped . ' 条重复项）。';
        } else {
            $msg = '成功从主题配置导入 ' . $imported . ' 条优惠码。';
        }

        return [
            'ok'          => true,
            'imported'    => $imported,
            'skipped'     => $skipped,
            'total_found' => count($parsed),
            'message'     => $msg,
        ];
    }

    /**
     * 安全校验跳转链接（允许 http/https 与站内相对路径 /...）
     */
    public static function sanitizeAffUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (preg_match('/^\s*(?:javascript|vbscript|data):/i', $url)) {
            return '';
        }
        if (strpos($url, '/') === 0 && strpos($url, '//') !== 0) {
            if (preg_match('/[\'"<>\s]/', $url)) {
                return '';
            }
            return $url;
        }
        if (!preg_match('#^https?://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            return '';
        }
        return (string) Common::safeUrl($url);
    }

    /**
     * 解析日期或日期时间输入（纯日期 YYYY-MM-DD 自动取当日 23:59:59）
     */
    private static function parseExpiryInput(string $raw): ?int
    {
        $raw = trim($raw);
        if ($raw === '') {
            return 0;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            $ts = strtotime($raw . ' 23:59:59');
            return $ts !== false && $ts > 0 ? (int) $ts : null;
        }
        $ts = strtotime($raw);
        return $ts !== false && $ts > 0 ? (int) $ts : null;
    }

    /**
     * 从旧文本说明中提取简短折扣标签（如 85折 / 9折 / 立减 30 元）
     */
    private static function inferDiscountLabel(string $desc): string
    {
        if ($desc === '') {
            return '';
        }
        if (preg_match('/(\d+(?:\.\d+)?\s*折)/u', $desc, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/(立减\s*[¥\$]?\s*\d+(?:\.\d+)?\s*元?)/u', $desc, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/(\d+%\s*OFF)/i', $desc, $m)) {
            return strtoupper(trim($m[1]));
        }
        return '';
    }

    /**
     * 读取 theme:wi-blog（及当前激活主题）保存的旧版 coupons 多行文本
     */
    private static function readLegacyThemeCouponsRaw(): string
    {
        try {
            $db = TypechoDb::get();
            $names = ['theme:wi-blog'];
            $options = Options::alloc();
            $activeTheme = trim((string) ($options->theme ?? ''));
            if ($activeTheme !== '' && $activeTheme !== 'wi-blog') {
                $names[] = 'theme:' . $activeTheme;
            }

            foreach ($names as $optName) {
                $row = $db->fetchRow(
                    $db->select('value')
                        ->from('table.options')
                        ->where('name = ?', $optName)
                        ->where('user = ?', 0)
                        ->limit(1)
                );
                if (empty($row) || !isset($row['value'])) {
                    continue;
                }
                $val = (string) $row['value'];
                if ($val === '') {
                    continue;
                }

                $cfg = null;
                $decoded = json_decode($val, true);
                if (is_array($decoded)) {
                    $cfg = $decoded;
                } else {
                    $unser = @unserialize($val, ['allowed_classes' => false]);
                    if (is_array($unser)) {
                        $cfg = $unser;
                    }
                }

                if (is_array($cfg) && !empty($cfg['coupons'])) {
                    return trim((string) $cfg['coupons']);
                }
            }

            $fallback = trim((string) ($options->coupons ?? ''));
            if ($fallback !== '') {
                return $fallback;
            }
        } catch (\Throwable $e) {
            return '';
        }

        return '';
    }
}

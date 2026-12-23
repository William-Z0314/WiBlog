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
 * 返利短链业务服务（#16）
 */
class ShortlinkService
{
    /**
     * 构造短链公开访问地址 /go/<slug>
     */
    public static function goUrl(string $slug): string
    {
        $index = (string) Options::alloc()->index;
        return Common::url('go/' . rawurlencode($slug), $index);
    }

    /**
     * 获取全部短链及近 7 天点击汇总
     */
    public static function listWithStats(): array
    {
        $links = Db::shortlinks(false);
        $hits7dMap = [];

        if (!empty($links)) {
            try {
                $db = Db::db();
                $p = $db->getPrefix();
                $cutoff = time() - 7 * 86400;
                $rows = $db->fetchAll(
                    $db->query(
                        "SELECT link_id, COUNT(*) AS cnt FROM `{$p}wi_shortlink_hits` WHERE created >= " . (int) $cutoff . " GROUP BY link_id"
                    )
                ) ?: [];
                foreach ($rows as $row) {
                    $hits7dMap[(int) $row['link_id']] = (int) $row['cnt'];
                }
            } catch (\Throwable $e) {
                $hits7dMap = [];
            }
        }

        $totalClicks = 0;
        $total7d = 0;
        $enabledCount = 0;
        foreach ($links as &$link) {
            $id = (int) $link['id'];
            $clicks = (int) ($link['clicks'] ?? 0);
            $c7 = $hits7dMap[$id] ?? 0;
            $link['clicks_7d'] = $c7;
            $link['go_url'] = self::goUrl((string) $link['slug']);
            $totalClicks += $clicks;
            $total7d += $c7;
            if (!empty($link['enabled'])) {
                $enabledCount++;
            }
        }
        unset($link);

        return [
            'items'         => $links,
            'total'         => count($links),
            'enabled_count' => $enabledCount,
            'total_clicks'  => $totalClicks,
            'clicks_7d'     => $total7d,
        ];
    }

    /**
     * 获取最近点击流水（附带短链标识与来源文章标题）
     */
    public static function recentHits(int $linkId = 0, int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        Db::ensureTables();
        try {
            $db = Db::db();
            $select = $db->select(
                'h.id',
                'h.link_id',
                'h.referer_cid',
                'h.referer_url',
                'h.ip',
                'h.created',
                's.slug',
                's.title AS link_title',
                'c.title AS post_title'
            )
                ->from('table.wi_shortlink_hits AS h')
                ->join('table.wi_shortlinks AS s', 'h.link_id = s.id', TypechoDb::LEFT_JOIN)
                ->join('table.contents AS c', 'h.referer_cid = c.cid', TypechoDb::LEFT_JOIN);

            if ($linkId > 0) {
                $select->where('h.link_id = ?', $linkId);
            }

            return $db->fetchAll(
                $select->order('h.id', TypechoDb::SORT_DESC)->limit($limit)
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * 最近 30 天来源文章 / Referer 点击统计排行
     */
    public static function topReferers(int $linkId = 0, int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));
        Db::ensureTables();
        try {
            $db = Db::db();
            $p = $db->getPrefix();
            $cutoff = time() - 30 * 86400;
            $where = 'h.created >= ' . (int) $cutoff;
            if ($linkId > 0) {
                $where .= ' AND h.link_id = ' . (int) $linkId;
            }
            $sql = "SELECT h.referer_cid, h.referer_url, c.title AS post_title, COUNT(*) AS hits, MAX(h.created) AS last_hit "
                . "FROM `{$p}wi_shortlink_hits` h "
                . "LEFT JOIN `{$p}contents` c ON h.referer_cid = c.cid AND h.referer_cid > 0 "
                . "WHERE {$where} "
                . "GROUP BY h.referer_cid, h.referer_url, c.title "
                . "ORDER BY hits DESC, last_hit DESC "
                . "LIMIT " . (int) $limit;
            return $db->fetchAll($db->query($sql)) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * 校验并保存短链（新建或编辑）
     */
    public static function save(array $input, int $id = 0): array
    {
        $slug = trim((string) ($input['slug'] ?? ''));
        $targetUrl = trim((string) ($input['target_url'] ?? ''));
        $title = trim((string) ($input['title'] ?? ''));
        $merchant = trim((string) ($input['merchant'] ?? ''));
        $mode = (string) ($input['mode'] ?? 'redirect') === 'interstitial' ? 'interstitial' : 'redirect';
        $enabled = !empty($input['enabled']) ? 1 : 0;

        if ($slug === '' || !preg_match('/^[a-zA-Z0-9_\-]{1,80}$/', $slug)) {
            return ['ok' => false, 'id' => 0, 'message' => '短链标识仅支持字母、数字、下划线和连字符（1-80 字符）。'];
        }

        if ($targetUrl === '' || !preg_match('#^https?://#i', $targetUrl) || !filter_var($targetUrl, FILTER_VALIDATE_URL)) {
            return ['ok' => false, 'id' => 0, 'message' => '目标地址必须是以 http:// 或 https:// 开头的有效 URL。'];
        }

        $existing = Db::shortlinkBySlug($slug);
        if ($existing && (int) $existing['id'] !== $id) {
            return ['ok' => false, 'id' => 0, 'message' => '短链标识 “' . $slug . '” 已被占用，请更换。'];
        }

        if ($id > 0 && !Db::shortlink($id)) {
            return ['ok' => false, 'id' => 0, 'message' => '要编辑的短链不存在。'];
        }

        $data = [
            'slug'       => $slug,
            'target_url' => mb_substr(Common::safeUrl($targetUrl), 0, 500, 'UTF-8'),
            'title'      => mb_substr($title, 0, 120, 'UTF-8'),
            'merchant'   => mb_substr($merchant, 0, 80, 'UTF-8'),
            'mode'       => $mode,
            'enabled'    => $enabled,
        ];

        $savedId = Db::saveShortlink($data, $id);
        Db::log(
            $id > 0 ? 'shortlink.update' : 'shortlink.create',
            'shortlink:' . $savedId,
            '/go/' . $slug . ' -> ' . mb_substr($targetUrl, 0, 140, 'UTF-8')
        );

        return [
            'ok'      => true,
            'id'      => $savedId,
            'message' => $id > 0 ? '返利短链已更新。' : '返利短链已创建。',
        ];
    }

    /**
     * 删除短链及其点击流水
     */
    public static function delete(int $id): array
    {
        $link = Db::shortlink($id);
        if (!$link) {
            return ['ok' => false, 'message' => '短链不存在。'];
        }
        Db::deleteShortlink($id);
        Db::log('shortlink.delete', 'shortlink:' . $id, '/go/' . (string) $link['slug']);
        return ['ok' => true, 'message' => '短链及其点击记录已删除。'];
    }
}

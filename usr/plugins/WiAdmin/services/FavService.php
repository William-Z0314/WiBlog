<?php

namespace TypechoPlugin\WiAdmin\Services;

use Typecho\Db as TypechoDb;
use TypechoPlugin\WiAdmin\Db;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 文章收藏服务（FavService）
 *
 * 读写 table.wi_post_favs，并同步维护 table.fields(name='favs') 计数，
 * 支撑文章页收藏按钮、侧边栏收藏排行榜、作者卡收藏数统计。
 * 严格兼容 PHP 7.4。
 */
class FavService
{
    /**
     * 切换用户对某篇文章的收藏状态（已收藏则取消，未收藏则添加）
     *
     * @return array{ok:bool,cid:int,favorited:bool,favs:int,message:string}
     */
    public static function toggle(int $cid, int $uid): array
    {
        if ($cid <= 0 || $uid <= 0) {
            return [
                'ok'        => false,
                'cid'       => $cid,
                'favorited' => false,
                'favs'      => 0,
                'message'   => '无效的文章或用户参数。',
            ];
        }

        Db::ensureTables();
        $db = Db::db();

        $post = $db->fetchRow(
            $db->select('cid')
                ->from('table.contents')
                ->where('cid = ?', $cid)
                ->where('type = ?', 'post')
                ->where('status = ?', 'publish')
                ->limit(1)
        );
        if (!$post) {
            return [
                'ok'        => false,
                'cid'       => $cid,
                'favorited' => false,
                'favs'      => 0,
                'message'   => '文章不存在或未发布。',
            ];
        }

        $existing = $db->fetchRow(
            $db->select('id')
                ->from('table.wi_post_favs')
                ->where('cid = ?', $cid)
                ->where('uid = ?', $uid)
                ->limit(1)
        );

        $favorited = false;
        if ($existing) {
            $db->query(
                $db->delete('table.wi_post_favs')
                    ->where('cid = ?', $cid)
                    ->where('uid = ?', $uid)
            );
            $favorited = false;
            $message = '已取消收藏';
        } else {
            try {
                $db->query(
                    $db->insert('table.wi_post_favs')->rows([
                        'cid'     => $cid,
                        'uid'     => $uid,
                        'created' => Db::now(),
                    ])
                );
            } catch (\Throwable $e) {
                // 并发重复插入视作已收藏
            }
            $favorited = true;
            $message = '已加入收藏';
        }

        $favs = self::syncPostFavField($cid);
        Db::cacheFlush('user_fav_cnt_' . $uid);
        Db::cacheFlush('sidebar_rank_');

        return [
            'ok'        => true,
            'cid'       => $cid,
            'favorited' => $favorited,
            'favs'      => $favs,
            'message'   => $message,
        ];
    }

    /**
     * 统计文章收藏总数并回写 table.fields(name='favs')
     */
    public static function syncPostFavField(int $cid): int
    {
        if ($cid <= 0) {
            return 0;
        }
        Db::ensureTables();
        $db = Db::db();
        $row = $db->fetchRow(
            $db->select('COUNT(*) AS c')
                ->from('table.wi_post_favs')
                ->where('cid = ?', $cid)
        );
        $count = max(0, (int) ($row['c'] ?? 0));

        $field = $db->fetchRow(
            $db->select('cid')
                ->from('table.fields')
                ->where('cid = ?', $cid)
                ->where('name = ?', 'favs')
                ->limit(1)
        );
        if ($field) {
            $db->query(
                $db->update('table.fields')->rows([
                    'type'      => 'int',
                    'int_value' => $count,
                    'str_value' => (string) $count,
                ])->where('cid = ?', $cid)->where('name = ?', 'favs')
            );
        } else {
            try {
                $db->query(
                    $db->insert('table.fields')->rows([
                        'cid'         => $cid,
                        'name'        => 'favs',
                        'type'        => 'int',
                        'str_value'   => (string) $count,
                        'int_value'   => $count,
                        'float_value' => 0,
                    ])
                );
            } catch (\Throwable $e) {
                $db->query(
                    $db->update('table.fields')->rows([
                        'type'      => 'int',
                        'int_value' => $count,
                        'str_value' => (string) $count,
                    ])->where('cid = ?', $cid)->where('name = ?', 'favs')
                );
            }
        }

        return $count;
    }

    /**
     * 读取文章收藏数
     */
    public static function postFavCount(int $cid): int
    {
        if ($cid <= 0) {
            return 0;
        }
        try {
            $db = Db::db();
            $field = $db->fetchRow(
                $db->select('int_value', 'str_value')
                    ->from('table.fields')
                    ->where('cid = ?', $cid)
                    ->where('name = ?', 'favs')
                    ->limit(1)
            );
            if ($field) {
                return max((int) $field['int_value'], (int) $field['str_value']);
            }
            Db::ensureTables();
            $row = $db->fetchRow(
                $db->select('COUNT(*) AS c')
                    ->from('table.wi_post_favs')
                    ->where('cid = ?', $cid)
            );
            return max(0, (int) ($row['c'] ?? 0));
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * 判断指定用户是否已收藏该文章
     */
    public static function isFavorited(int $cid, int $uid): bool
    {
        if ($cid <= 0 || $uid <= 0) {
            return false;
        }
        try {
            Db::ensureTables();
            $row = Db::db()->fetchRow(
                Db::db()->select('id')
                    ->from('table.wi_post_favs')
                    ->where('cid = ?', $cid)
                    ->where('uid = ?', $uid)
                    ->limit(1)
            );
            return !empty($row);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 获取用户收藏的文章数量（带 300s 缓存）
     *
     * @param int    $uid
     * @param string $mode 'owned'（该用户收藏的文章数）| 'received'（该作者文章被收藏总次数）
     */
    public static function userFavCount(int $uid, string $mode = 'owned'): int
    {
        if ($uid <= 0) {
            return 0;
        }
        $mode = $mode === 'received' ? 'received' : 'owned';
        $cacheKey = 'user_fav_cnt_' . $uid . '_' . $mode;
        $cached = Db::cacheGet($cacheKey);
        if ($cached !== null && is_numeric($cached)) {
            return (int) $cached;
        }

        try {
            Db::ensureTables();
            $db = Db::db();
            $p = $db->getPrefix();
            if ($mode === 'received') {
                $sql = "SELECT COUNT(*) AS c FROM `{$p}wi_post_favs` f "
                    . "INNER JOIN `{$p}contents` c ON f.cid = c.cid "
                    . "WHERE c.authorId = " . (int) $uid . " AND c.type = 'post' AND c.status = 'publish'";
                $row = $db->fetchRow($db->query($sql));
            } else {
                $row = $db->fetchRow(
                    $db->select('COUNT(*) AS c')
                        ->from('table.wi_post_favs')
                        ->where('uid = ?', $uid)
                );
            }
            $cnt = max(0, (int) ($row['c'] ?? 0));
            Db::cacheSet($cacheKey, $cnt, 300);
            return $cnt;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * 读取排行榜文章列表（views / likes / favs / comments，带 180s 缓存）
     */
    public static function ranking(string $orderby = 'views', int $limit = 6): array
    {
        $allowed = ['views', 'likes', 'favs', 'comments'];
        if (!in_array($orderby, $allowed, true)) {
            $orderby = 'views';
        }
        $limit = max(1, min(20, $limit));
        $cacheKey = 'sidebar_rank_' . $orderby . '_' . $limit;
        $cached = Db::cacheGet($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $db = Db::db();
            $p = $db->getPrefix();
            if ($orderby === 'comments') {
                $rows = $db->fetchAll(
                    $db->select('cid', 'title', 'slug', 'created', 'commentsNum AS metric')
                        ->from('table.contents')
                        ->where('type = ?', 'post')
                        ->where('status = ?', 'publish')
                        ->where("password IS NULL OR password = ''")
                        ->order('commentsNum', TypechoDb::SORT_DESC)
                        ->order('created', TypechoDb::SORT_DESC)
                        ->limit($limit)
                ) ?: [];
            } else {
                // 延迟关联：先仅在窄行 (cid, metric, created) 上排序取 Top N，再按主键回表，消除大宽行/磁盘临时表
                $fieldName = $orderby;
                $sql = "SELECT c.cid, c.title, c.slug, c.created, ranked.metric "
                    . "FROM ("
                    . "SELECT c2.cid, c2.created, "
                    . "GREATEST(COALESCE(f.int_value, 0), CAST(COALESCE(NULLIF(f.str_value, ''), '0') AS UNSIGNED)) AS metric "
                    . "FROM `{$p}contents` c2 "
                    . "LEFT JOIN `{$p}fields` f ON c2.cid = f.cid AND f.name = '" . $fieldName . "' "
                    . "WHERE c2.type = 'post' AND c2.status = 'publish' AND (c2.password IS NULL OR c2.password = '') "
                    . "ORDER BY metric DESC, c2.created DESC "
                    . "LIMIT " . (int) $limit
                    . ") ranked "
                    . "INNER JOIN `{$p}contents` c ON c.cid = ranked.cid "
                    . "ORDER BY ranked.metric DESC, ranked.created DESC";
                $rows = $db->fetchAll($db->query($sql)) ?: [];
            }
            Db::cacheSet($cacheKey, $rows, 180);
            return $rows;
        } catch (\Throwable $e) {
            return [];
        }
    }
}

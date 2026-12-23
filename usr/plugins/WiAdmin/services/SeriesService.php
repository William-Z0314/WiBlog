<?php

namespace TypechoPlugin\WiAdmin\Services;

use Typecho\Common;
use Typecho\Date as TypechoDate;
use Typecho\Db as TypechoDb;
use Typecho\Router;
use TypechoPlugin\WiAdmin\Db;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 系列专栏管理服务（#19）
 */
class SeriesService
{
    /**
     * 获取全部专栏及其关联文章数（批量统计，无 N+1）
     */
    public static function listWithCounts(): array
    {
        $list = Db::seriesList();
        $pubCounts = [];
        $allCounts = [];

        if (!empty($list)) {
            try {
                $db = Db::db();
                $rows = $db->fetchAll(
                    $db->select('f.int_value', 'f.str_value', 'c.status')
                        ->from('table.fields AS f')
                        ->join('table.contents AS c', 'f.cid = c.cid')
                        ->where('f.name = ?', 'series_id')
                        ->where('c.type = ?', 'post')
                ) ?: [];

                foreach ($rows as $row) {
                    $sid = (int) ($row['int_value'] ?: $row['str_value']);
                    if ($sid <= 0) {
                        continue;
                    }
                    $allCounts[$sid] = ($allCounts[$sid] ?? 0) + 1;
                    if ((string) ($row['status'] ?? '') === 'publish') {
                        $pubCounts[$sid] = ($pubCounts[$sid] ?? 0) + 1;
                    }
                }
            } catch (\Throwable $e) {
                $pubCounts = [];
                $allCounts = [];
            }
        }

        foreach ($list as &$item) {
            $sid = (int) $item['id'];
            $item['post_count'] = $pubCounts[$sid] ?? 0;
            $item['total_post_count'] = $allCounts[$sid] ?? 0;
        }
        unset($item);

        return $list;
    }

    /**
     * 获取指定专栏下的全部文章（包含草稿/已发布，附带前台与后台编辑链接）
     */
    public static function postsForSeries(int $seriesId): array
    {
        if ($seriesId <= 0) {
            return [];
        }
        try {
            $db = Db::db();
            $rows = $db->fetchAll(
                $db->select('c.cid', 'c.title', 'c.slug', 'c.status', 'c.created', 'c.modified')
                    ->from('table.contents AS c')
                    ->join('table.fields AS f', 'c.cid = f.cid')
                    ->where('f.name = ?', 'series_id')
                    ->where('c.type = ?', 'post')
                    ->where('(f.int_value = ? OR f.str_value = ?)', $seriesId, (string) $seriesId)
                    ->order('c.created', TypechoDb::SORT_ASC)
                    ->order('c.cid', TypechoDb::SORT_ASC)
            ) ?: [];

            $options = Options::alloc();
            $index = (string) $options->index;
            $adminUrl = (string) $options->adminUrl;

            foreach ($rows as &$row) {
                $cid = (int) $row['cid'];
                $catRow = $db->fetchRow(
                    $db->select('m.slug')
                        ->from('table.relationships AS r')
                        ->join('table.metas AS m', 'r.mid = m.mid')
                        ->where('r.cid = ?', $cid)
                        ->where('m.type = ?', 'category')
                        ->limit(1)
                );
                $catSlug = $catRow ? (string) $catRow['slug'] : 'default';
                $date = new TypechoDate((int) $row['created']);
                $row['permalink'] = Router::url('post', [
                    'cid'       => $cid,
                    'slug'      => urlencode((string) $row['slug']),
                    'year'      => $date->year,
                    'month'     => $date->month,
                    'day'       => $date->day,
                    'category'  => $catSlug,
                    'directory' => $catSlug,
                ], $index);
                $row['edit_url'] = Common::url('write-post.php?cid=' . $cid, $adminUrl);
            }
            unset($row);

            return $rows;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * 校验并保存系列专栏
     */
    public static function save(array $input, int $id = 0): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $slug = trim((string) ($input['slug'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $cover = trim((string) ($input['cover'] ?? ''));
        $sort = (int) ($input['sort'] ?? 0);

        if ($name === '' || mb_strlen($name, 'UTF-8') > 100) {
            return ['ok' => false, 'id' => 0, 'message' => '请填写有效的专栏名称（1-100 字）。'];
        }

        if ($slug === '') {
            $slug = 'series-' . substr(md5($name . microtime(true)), 0, 8);
        } else {
            $slug = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9_\-]+/', '-', $slug), '-'));
        }
        if ($slug === '' || !preg_match('/^[a-zA-Z0-9_\-]{1,80}$/', $slug)) {
            return ['ok' => false, 'id' => 0, 'message' => '专栏缩略名仅支持字母、数字、下划线和连字符（1-80 字符）。'];
        }

        if ($cover !== '' && !preg_match('#^(?:https?://|/)#i', $cover)) {
            return ['ok' => false, 'id' => 0, 'message' => '封面图 URL 须以 http://、https:// 或 / 开头。'];
        }

        // 检查 slug 唯一性
        $existing = Db::db()->fetchRow(
            Db::db()->select('id')->from('table.wi_series')->where('slug = ?', $slug)->limit(1)
        );
        if ($existing && (int) $existing['id'] !== $id) {
            return ['ok' => false, 'id' => 0, 'message' => '专栏缩略名 “' . $slug . '” 已存在，请更换。'];
        }

        if ($id > 0 && !Db::series($id)) {
            return ['ok' => false, 'id' => 0, 'message' => '要编辑的专栏不存在。'];
        }

        $data = [
            'name'        => mb_substr($name, 0, 100, 'UTF-8'),
            'slug'        => mb_substr($slug, 0, 80, 'UTF-8'),
            'description' => mb_substr($description, 0, 255, 'UTF-8'),
            'cover'       => $cover !== '' ? mb_substr(Common::safeUrl($cover), 0, 255, 'UTF-8') : '',
            'sort'        => $sort,
        ];

        $savedId = Db::saveSeries($data, $id);
        Db::log($id > 0 ? 'series.update' : 'series.create', 'series:' . $savedId, $name . ' (' . $slug . ')');

        return [
            'ok'      => true,
            'id'      => $savedId,
            'message' => $id > 0 ? '系列专栏已更新。' : '系列专栏已创建。',
        ];
    }

    /**
     * 删除专栏（保留文章本身的自定义字段不误删文章）
     */
    public static function delete(int $id): array
    {
        $row = Db::series($id);
        if (!$row) {
            return ['ok' => false, 'message' => '专栏不存在。'];
        }
        Db::deleteSeries($id);
        Db::log('series.delete', 'series:' . $id, (string) $row['name']);
        return ['ok' => true, 'message' => '系列专栏已删除。'];
    }
}

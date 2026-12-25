<?php

namespace TypechoPlugin\WiAdmin\Actions;

use Typecho\Common;
use Typecho\Date as TypechoDate;
use Typecho\Db as TypechoDb;
use Typecho\Router;
use TypechoPlugin\WiAdmin\Action;
use TypechoPlugin\WiAdmin\Db;
use TypechoPlugin\WiAdmin\Services\CaptchaService;
use TypechoPlugin\WiAdmin\Services\FavService;
use TypechoPlugin\WiAdmin\Services\ThemeOptionsService;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 公开前台互动接口处理器
 *
 * 负责：home-cat-posts, post-fav, post-share-data, captcha-img, site-notify, mail-captcha-send
 * 严格兼容 PHP 7.4。
 */
class FrontendActions
{
    public static function handlePublic(Action $action, string $do): void
    {
        switch ($do) {
            case 'home-cat-posts':
                self::homeCatPosts($action);
                return;
            case 'post-fav':
                self::postFav($action);
                return;
            case 'post-share-data':
                self::postShareData($action);
                return;
            case 'captcha-img':
                self::captchaImg($action);
                return;
            case 'site-notify':
                self::siteNotify($action);
                return;
            case 'mail-captcha-send':
                self::mailCaptchaSend($action);
                return;
            default:
                $action->json(['ok' => false, 'message' => '未知公开动作。'], 404);
        }
    }

    /**
     * 首页最新文章模块：分类快捷 Tab 无刷新切换（GET）
     */
    private static function homeCatPosts(Action $action): void
    {
        $request = $action->getRequest();
        $catSlug = trim((string) $request->get('cat', 'all'));
        $page = max(1, min(20, (int) $request->get('page', 1)));
        $limit = max(1, min(24, (int) $request->get('limit', 12)));
        $excludeRaw = trim((string) $request->get('exclude', ''));
        $styleReq = trim((string) $request->get('style', ''));

        $cacheKey = 'home_cat_' . md5($catSlug . '|' . $page . '|' . $limit . '|' . $excludeRaw . '|' . $styleReq);
        $cached = Db::cacheGet($cacheKey);
        if (is_array($cached)) {
            self::jsonPublic($action, $cached, 180);
        }

        $bundle = Db::frontBundle(false);
        $display = $bundle['display_settings'];
        $themeOpts = $bundle['theme_options'];
        $allowedStyles = ['grid', 'poster', 'list', 'minimal'];
        $style = in_array($styleReq, $allowedStyles, true) ? $styleReq : (string) ($display['list_style'] ?? 'grid');
        if (!in_array($style, $allowedStyles, true)) {
            $style = 'grid';
        }

        $db = $action->getDb();
        $p = $db->getPrefix();
        $options = $action->getOptions();
        $indexUrl = (string) $options->index;

        // 优先复用 frontBundle/site_cat_tree 缓存分类树，零额外查库
        $allCats = isset($bundle['cat_tree']['rows']) && is_array($bundle['cat_tree']['rows'])
            ? $bundle['cat_tree']['rows']
            : [];
        if (empty($allCats)) {
            $allCats = $db->fetchAll(
                $db->select('mid', 'name', 'slug', 'parent')
                    ->from('table.metas')
                    ->where('type = ?', 'category')
            ) ?: [];
        }
        $catBySlug = [];
        $catByMid = [];
        $childrenMap = [];
        foreach ($allCats as $c) {
            $mid = (int) $c['mid'];
            $catByMid[$mid] = $c;
            $catBySlug[(string) $c['slug']] = $c;
            $childrenMap[(int) $c['parent']][] = $mid;
        }

        $collectSubtree = null;
        $collectSubtree = static function (int $rootMid) use (&$collectSubtree, $childrenMap): array {
            $ids = [$rootMid];
            foreach ($childrenMap[$rootMid] ?? [] as $childMid) {
                $ids = array_merge($ids, $collectSubtree((int) $childMid));
            }
            return array_values(array_unique($ids));
        };

        $targetMids = [];
        $catArchiveUrl = '';
        if ($catSlug !== '' && $catSlug !== 'all') {
            if (!isset($catBySlug[$catSlug])) {
                $action->json([
                    'ok'       => true,
                    'cat'      => $catSlug,
                    'page'     => $page,
                    'has_more' => false,
                    'next_url' => '',
                    'html'     => '',
                    'count'    => 0,
                ]);
            }
            $targetMids = $collectSubtree((int) $catBySlug[$catSlug]['mid']);
            $catArchiveUrl = Router::url('category', ['slug' => $catSlug], $indexUrl);
        }

        $excludeMids = [];
        if ($excludeRaw !== '') {
            foreach (explode(',', $excludeRaw) as $ex) {
                $ex = trim($ex);
                if ($ex !== '' && isset($catBySlug[$ex])) {
                    $excludeMids = array_merge($excludeMids, $collectSubtree((int) $catBySlug[$ex]['mid']));
                }
            }
            $excludeMids = array_values(array_unique($excludeMids));
        }

        $where = [
            "c.type = 'post'",
            "c.status = 'publish'",
            "(c.password IS NULL OR c.password = '')",
        ];
        if (!empty($targetMids)) {
            $in = implode(',', array_map('intval', $targetMids));
            $where[] = "EXISTS (SELECT 1 FROM `{$p}relationships` r WHERE r.cid = c.cid AND r.mid IN ({$in}))";
        }
        if (!empty($excludeMids)) {
            $exIn = implode(',', array_map('intval', $excludeMids));
            $where[] = "NOT EXISTS (SELECT 1 FROM `{$p}relationships` rx WHERE rx.cid = c.cid AND rx.mid IN ({$exIn}))";
        }

        $offset = ($page - 1) * $limit;
        $fetchLimit = $limit + 1;
        $sql = "SELECT c.cid, c.title, c.slug, c.text, c.created, c.commentsNum "
            . "FROM `{$p}contents` c WHERE " . implode(' AND ', $where)
            . " ORDER BY c.created DESC LIMIT " . (int) $fetchLimit . " OFFSET " . (int) $offset;
        $rows = $db->fetchAll($db->query($sql)) ?: [];

        $hasMore = count($rows) > $limit;
        if ($hasMore) {
            $rows = array_slice($rows, 0, $limit);
        }

        $cids = array_map(static function ($r) {
            return (int) $r['cid'];
        }, $rows);

        // 批量预取字段与分类
        $fieldsByCid = [];
        $catsByCid = [];
        if (!empty($cids)) {
            $cidIn = implode(',', $cids);
            $fRows = $db->fetchAll(
                $db->query("SELECT cid, name, type, str_value, int_value FROM `{$p}fields` WHERE cid IN ({$cidIn})")
            ) ?: [];
            foreach ($fRows as $fr) {
                $cid = (int) $fr['cid'];
                $fieldsByCid[$cid][$fr['name']] = $fr['type'] === 'int' ? (int) $fr['int_value'] : (string) $fr['str_value'];
            }
            $cRows = $db->fetchAll(
                $db->query(
                    "SELECT r.cid, m.mid, m.name, m.slug FROM `{$p}relationships` r "
                    . "INNER JOIN `{$p}metas` m ON r.mid = m.mid "
                    . "WHERE r.cid IN ({$cidIn}) AND m.type = 'category' ORDER BY m.`order` ASC"
                )
            ) ?: [];
            foreach ($cRows as $cr) {
                $catsByCid[(int) $cr['cid']][] = $cr;
            }
        }

        $showCat = !empty($display['list_show_cat']);
        $showExcerpt = !empty($display['list_show_excerpt']);
        $showBadge = !empty($display['list_show_badge']);
        $showMetaBar = !empty($display['list_show_meta_bar']);
        $metaDate = !empty($display['meta_show_date']);
        $metaLikes = !empty($display['meta_show_likes']);
        $metaFavs = !empty($display['meta_show_favs']);
        $metaViews = !empty($display['meta_show_views']);
        $metaComments = !empty($display['meta_show_comments']);
        $autoFirstImg = !empty($display['auto_first_image']);
        $randomThumbs = isset($display['random_thumbs']) && is_array($display['random_thumbs']) ? $display['random_thumbs'] : [];
        $defaultThumb = trim((string) ($display['default_thumb'] ?? ''));
        $targetAttr = !empty($themeOpts['main_target_blank']) ? ' target="_blank" rel="noopener"' : '';

        $htmlParts = [];
        foreach ($rows as $row) {
            $cid = (int) $row['cid'];
            $fMap = $fieldsByCid[$cid] ?? [];
            $pCats = $catsByCid[$cid] ?? [];
            $primaryCat = null;
            $slugList = [];
            foreach ($pCats as $pc) {
                $slugList[] = (string) $pc['slug'];
                if ($primaryCat === null && strtolower((string) $pc['slug']) !== 'uncategorized' && $pc['name'] !== '未分类') {
                    $primaryCat = $pc;
                }
            }
            if ($primaryCat === null && !empty($pCats)) {
                $primaryCat = $pCats[0];
            }

            $date = new TypechoDate((int) $row['created']);
            $catForUrl = $primaryCat ? (string) $primaryCat['slug'] : 'default';
            $permalink = Router::url('post', [
                'cid'       => $cid,
                'slug'      => urlencode((string) $row['slug']),
                'year'      => $date->year,
                'month'     => $date->month,
                'day'       => $date->day,
                'category'  => $catForUrl,
                'directory' => $catForUrl,
            ], $indexUrl);

            $title = (string) $row['title'];
            $thumb = trim((string) ($fMap['thumb'] ?? ''));
            if ($thumb === '' && $autoFirstImg) {
                $thumb = self::extractFirstImage((string) $row['text']);
            }
            if ($thumb === '' && !empty($randomThumbs)) {
                $thumb = (string) $randomThumbs[$cid % count($randomThumbs)];
            }
            if ($thumb === '' && $defaultThumb !== '') {
                $thumb = $defaultThumb;
            }
            $isDefaultThumb = ($thumb === '');

            $badgeText = '';
            $badgeClass = '';
            if ($showBadge) {
                if (!empty($fMap['sticky']) && (string) $fMap['sticky'] !== '0') {
                    $badgeText = '置顶';
                    $badgeClass = 'is-sticky';
                } elseif (!empty($fMap['series_id']) && (int) $fMap['series_id'] > 0) {
                    $badgeText = '专栏';
                    $badgeClass = 'is-series';
                } elseif (isset($fMap['outdated_status']) && strtolower((string) $fMap['outdated_status']) === 'expired') {
                    $badgeText = '已失效';
                    $badgeClass = 'is-expired';
                }
            }

            $excerpt = $showExcerpt ? self::cleanExcerpt((string) $row['text'], 68) : '';
            $views = max(0, (int) ($fMap['views'] ?? 0));
            $likes = max(0, (int) ($fMap['likes'] ?? 0));
            $favs = max(0, (int) ($fMap['favs'] ?? 0));
            $comments = max(0, (int) ($row['commentsNum'] ?? 0));

            $card = '<article class="post-card is-card-' . self::e($style) . '" data-cats="' . self::e(implode(' ', array_unique($slugList))) . '">';
            if ($style !== 'minimal') {
                $card .= '<a class="post-card-thumb' . ($isDefaultThumb ? ' is-default-thumb' : '') . '" href="' . self::e($permalink) . '"' . $targetAttr . ' tabindex="-1" aria-hidden="true">';
                if (!$isDefaultThumb) {
                    $card .= '<img src="' . self::e($thumb) . '" alt="' . self::e($title) . '" loading="lazy" width="640" height="400">';
                }
                if ($showCat && $primaryCat && strtolower((string) $primaryCat['slug']) !== 'uncategorized') {
                    $card .= '<span class="post-card-cat">' . self::e((string) $primaryCat['name']) . '</span>';
                }
                if ($badgeText !== '') {
                    $card .= '<span class="post-card-badge ' . $badgeClass . '">' . self::e($badgeText) . '</span>';
                }
                $card .= '</a>';
            }
            $card .= '<div class="post-card-body">';
            if ($style === 'minimal' && (($showCat && $primaryCat) || $badgeText !== '')) {
                $card .= '<div class="post-card-minimal-tags">';
                if ($showCat && $primaryCat && strtolower((string) $primaryCat['slug']) !== 'uncategorized') {
                    $card .= '<span class="post-card-cat-inline">' . self::e((string) $primaryCat['name']) . '</span>';
                }
                if ($badgeText !== '') {
                    $card .= '<span class="post-card-badge-inline ' . $badgeClass . '">' . self::e($badgeText) . '</span>';
                }
                $card .= '</div>';
            }
            $card .= '<h3 class="post-card-title"><a href="' . self::e($permalink) . '"' . $targetAttr . '>' . self::e($title) . '</a></h3>';
            if ($excerpt !== '') {
                $card .= '<p class="post-card-excerpt">' . self::e($excerpt) . '</p>';
            }
            if ($showMetaBar && ($metaDate || $metaLikes || $metaFavs || $metaViews || $metaComments)) {
                $card .= '<div class="post-card-meta">';
                if ($metaDate) {
                    $card .= '<span class="meta-date">' . self::svgUse('clock') . date('Y-m-d', (int) $row['created']) . '</span>';
                }
                if ($metaLikes) {
                    $card .= '<span class="meta-likes">' . self::svgUse('thumbs-up') . $likes . '</span>';
                }
                if ($metaFavs) {
                    $card .= '<span class="meta-favs">' . self::svgUse('bookmark') . $favs . '</span>';
                }
                if ($metaViews) {
                    $card .= '<span class="meta-views">' . self::svgUse('eye') . $views . '</span>';
                }
                if ($metaComments) {
                    $card .= '<span class="meta-comments">' . self::svgUse('comment') . $comments . '</span>';
                }
                $card .= '</div>';
            }
            $card .= '</div></article>';
            $htmlParts[] = $card;
        }

        $nextUrl = '';
        if ($hasMore) {
            $nextParams = http_build_query([
                'do'      => 'home-cat-posts',
                'cat'     => $catSlug,
                'page'    => $page + 1,
                'limit'   => $limit,
                'exclude' => $excludeRaw,
                'style'   => $style,
            ]);
            $nextUrl = Common::url('action/wiadmin?' . $nextParams, (string) $options->siteUrl);
        }

        $payload = [
            'ok'          => true,
            'cat'         => $catSlug,
            'cat_url'     => $catArchiveUrl,
            'page'        => $page,
            'has_more'    => $hasMore,
            'next_url'    => $nextUrl,
            'html'        => implode("\n", $htmlParts),
            'count'       => count($rows),
        ];
        Db::cacheSet($cacheKey, $payload, 300);
        self::jsonPublic($action, $payload, 180);
    }

    /**
     * 文章收藏 / 取消收藏（POST，必须登录）
     */
    private static function postFav(Action $action): void
    {
        if (!$action->getRequest()->isPost()) {
            $action->json(['ok' => false, 'message' => '仅支持 POST 请求。'], 405);
        }

        $user = $action->getUser();
        if (!$user->hasLogin()) {
            $action->json([
                'ok'         => false,
                'need_login' => true,
                'message'    => '请先登录后再收藏文章。',
            ], 401);
        }

        $cid = (int) $action->getRequest()->get('cid', 0);
        if ($cid <= 0) {
            $rawBody = @file_get_contents('php://input');
            if (is_string($rawBody) && $rawBody !== '') {
                $dec = json_decode($rawBody, true);
                if (is_array($dec) && isset($dec['cid'])) {
                    $cid = (int) $dec['cid'];
                }
            }
        }
        if ($cid <= 0) {
            $action->json(['ok' => false, 'message' => '无效的文章 ID。'], 400);
        }

        $uid = (int) $user->uid;
        $rlKey = 'rl_fav_' . $uid . '_' . $cid;
        if (Db::cacheGet($rlKey) !== null) {
            $action->json(['ok' => false, 'message' => '操作太快了，请稍后再试。'], 429);
        }
        Db::cacheSet($rlKey, 1, 2);

        require_once dirname(__DIR__) . '/services/FavService.php';
        $res = FavService::toggle($cid, $uid);
        $action->json($res, !empty($res['ok']) ? 200 : 400);
    }

    /**
     * 文章 Canvas 分享海报数据（GET/POST）
     */
    private static function postShareData(Action $action): void
    {
        $cid = (int) $action->getRequest()->get('cid', 0);
        if ($cid <= 0) {
            $action->json(['ok' => false, 'message' => '无效的文章 ID。'], 400);
        }

        $cacheKey = 'post_share_' . $cid;
        $cached = Db::cacheGet($cacheKey);
        if (is_array($cached)) {
            self::jsonPublic($action, $cached, 600);
        }

        $db = $action->getDb();
        $row = $db->fetchRow(
            $db->select('cid', 'title', 'slug', 'text', 'created', 'type', 'status', 'password')
                ->from('table.contents')
                ->where('cid = ?', $cid)
                ->where('type = ?', 'post')
                ->where('status = ?', 'publish')
                ->limit(1)
        );
        if (!$row || trim((string) ($row['password'] ?? '')) !== '') {
            $action->json(['ok' => false, 'message' => '文章不存在或不可分享。'], 404);
        }

        $options = $action->getOptions();
        $siteUrl = (string) $options->siteUrl;
        $indexUrl = (string) $options->index;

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
        $url = Router::url('post', [
            'cid'       => $cid,
            'slug'      => urlencode((string) $row['slug']),
            'year'      => $date->year,
            'month'     => $date->month,
            'day'       => $date->day,
            'category'  => $catSlug,
            'directory' => $catSlug,
        ], $indexUrl);

        $thumbRow = $db->fetchRow(
            $db->select('str_value')->from('table.fields')
                ->where('cid = ?', $cid)->where('name = ?', 'thumb')->limit(1)
        );
        $cover = $thumbRow ? trim((string) $thumbRow['str_value']) : '';
        if ($cover === '') {
            $cover = self::extractFirstImage((string) $row['text']);
        }
        $display = Db::displaySettings();
        if ($cover === '' && !empty($display['default_thumb'])) {
            $cover = (string) $display['default_thumb'];
        }
        if ($cover === '') {
            $cover = Common::url('usr/themes/wi-blog/assets/img/hero.webp', $siteUrl);
        } else {
            $cover = self::absUrl($cover, $siteUrl);
        }

        // Logo 优先级：theme_options.site_logo_light > options.siteIcon > 默认 logo.png
        $themeOpts = Db::themeOptions();
        $logo = trim((string) ($themeOpts['site_logo_light'] ?? ''));
        if ($logo === '') {
            $logo = trim((string) ($options->siteIcon ?? ''));
        }
        if ($logo === '') {
            $logo = Common::url('usr/themes/wi-blog/assets/img/logo.png', $siteUrl);
        } else {
            $logo = self::absUrl($logo, $siteUrl);
        }

        $payload = [
            'ok'        => true,
            'cid'       => $cid,
            'title'     => (string) $row['title'],
            'excerpt'   => self::cleanExcerpt((string) $row['text'], 110),
            'date_day'  => date('d', (int) $row['created']),
            'date_ym'   => date('Y/m', (int) $row['created']),
            'url'       => $url,
            'cover'     => $cover,
            'logo'      => $logo,
            'site_name' => (string) $options->title,
            'site_desc' => (string) $options->description,
        ];
        Db::cacheSet($cacheKey, $payload, 600);
        self::jsonPublic($action, $payload, 600);
    }

    /**
     * GD 图形验证码输出（GET）
     */
    private static function captchaImg(Action $action): void
    {
        $scene = (string) $action->getRequest()->get('scene', 'login');
        require_once dirname(__DIR__) . '/services/CaptchaService.php';
        $img = CaptchaService::generateImage($scene);

        $resp = $action->getResponse();
        $resp->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $resp->setHeader('Pragma', 'no-cache');
        $resp->throwContent($img['body'], $img['mime']);
    }

    /**
     * 全站公告弹窗数据（GET，带 APCu/RAM 缓存 + 匿名 HTTP 缓存头）
     */
    private static function siteNotify(Action $action): void
    {
        $cached = Db::cacheGet('site_notify_payload');
        if (is_array($cached)) {
            self::jsonPublic($action, $cached, 600);
        }

        $opts = Db::themeOptions();
        $enabled = !empty($opts['enable_site_notify']);
        $auto = $enabled && !empty($opts['site_notify_auto']);
        $title = trim((string) ($opts['site_notify_title'] ?? '本站最新公告通知'));
        $rawDesc = (string) ($opts['site_notify_desc'] ?? '');
        require_once dirname(__DIR__) . '/services/ThemeOptionsService.php';
        $html = ThemeOptionsService::sanitizeBasicHtml($rawDesc, 10000);
        if ($html !== '' && !preg_match('/<(?:p|ul|ol|li|div|br)\b/i', $html)) {
            $html = nl2br($html);
        }

        $payload = [
            'ok'      => true,
            'enabled' => $enabled,
            'auto'    => $auto,
            'version' => substr(md5($title . '|' . $html), 0, 8),
            'title'   => $title,
            'html'    => $html,
        ];
        Db::cacheSet('site_notify_payload', $payload, 3600);
        self::jsonPublic($action, $payload, 600);
    }

    /**
     * 输出公开只读 JSON 响应：匿名请求带 Cache-Control + X-Accel-Expires，登录态维持 no-store
     */
    private static function jsonPublic(Action $action, array $payload, int $ttl): void
    {
        $loggedIn = false;
        try {
            $loggedIn = (bool) $action->getUser()->hasLogin();
        } catch (\Throwable $ignore) {
        }
        if ($loggedIn || $ttl <= 0) {
            $action->json($payload);
            return;
        }
        $resp = $action->getResponse();
        $resp->setHeader('Cache-Control', 'public, max-age=' . $ttl);
        $resp->setHeader('X-Accel-Expires', (string) $ttl);
        $resp->throwJson($payload);
    }

    /**
     * 发送注册邮箱 6 位验证码（POST）
     */
    private static function mailCaptchaSend(Action $action): void
    {
        $request = $action->getRequest();
        if (!$request->isPost()) {
            $action->json(['ok' => false, 'message' => '仅支持 POST 请求。'], 405);
        }

        $opts = Db::themeOptions();
        if (empty($opts['enable_mail_captcha']) || empty($opts['enable_user_register']) || empty($action->getOptions()->allowRegister)) {
            $action->json(['ok' => false, 'message' => '邮箱验证码注册当前未开启。'], 403);
        }

        if (trim((string) $request->get('website_hp', '')) !== '') {
            $action->json(['ok' => false, 'message' => '验证失败。'], 400);
        }

        require_once dirname(__DIR__) . '/services/CaptchaService.php';

        // 若同时启用了图形验证码，发送邮箱验证码前先校验图形验证码防轰炸
        if (!empty($opts['enable_img_captcha'])) {
            $cap = trim((string) $request->get('captcha_code', ''));
            if (!CaptchaService::verifyImage($cap, 'register', false)) {
                $action->json(['ok' => false, 'message' => '请先输入正确的图形验证码。'], 400);
            }
        }

        $mail = trim((string) $request->get('mail', ''));
        $dupMail = $action->getDb()->fetchRow(
            $action->getDb()->select('uid')->from('table.users')->where('mail = ?', $mail)->limit(1)
        );
        if ($dupMail) {
            $action->json(['ok' => false, 'message' => '该邮箱已被注册，请直接登录。'], 409);
        }

        $res = CaptchaService::sendMailCode($mail, (string) $request->getIp());
        $action->json($res, !empty($res['ok']) ? 200 : 400);
    }

    private static function extractFirstImage(string $rawText): string
    {
        if (preg_match('/!\[[^\]]*\]\((https?:\/\/[^\s\)]+|\/usr\/uploads\/[^\s\)]+)\)/i', $rawText, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/<img\b[^>]+src=["\']([^"\']+)["\']/i', $rawText, $m)) {
            return trim($m[1]);
        }
        return '';
    }

    private static function cleanExcerpt(string $raw, int $len = 68): string
    {
        $text = (string) preg_replace('/^<!--markdown-->/i', '', $raw);
        $text = (string) preg_replace('/\[(ri-(?:login-|reply-)?hide|hide)\b[^\]]*\][\s\S]*?\[\/\1\]/i', '', $text);
        $text = (string) preg_replace('/\[\/?(?:wi|ri)-[a-z0-9_\-]+[^\]]*\]/i', '', $text);
        $text = (string) preg_replace('/!\[[^\]]*\]\([^\)]*\)/', '', $text);
        $text = (string) preg_replace('/\[([^\]]+)\]\([^\)]*\)/', '$1', $text);
        $text = (string) preg_replace('/[`#>*_~]+/', ' ', strip_tags($text));
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if (mb_strlen($text, 'UTF-8') > $len) {
            return mb_substr($text, 0, $len, 'UTF-8') . '…';
        }
        return $text;
    }

    private static function absUrl(string $url, string $siteUrl): string
    {
        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }
        return Common::url(ltrim($url, '/'), $siteUrl);
    }

    private static function svgUse(string $name): string
    {
        return '<svg class="wi-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="#wi-ic-' . $name . '"></use></svg>';
    }

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }
}

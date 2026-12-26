<?php

namespace TypechoPlugin\WiAdmin;

use Typecho\Common;
use Typecho\Cookie;
use Typecho\Date as TypechoDate;
use Typecho\Db as TypechoDb;
use Typecho\Router;
use Typecho\Widget\Exception as WidgetException;
use Utils\Helper;
use Utils\PasswordHash;
use Widget\ActionInterface;
use Widget\Base;
use Widget\Notice;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * WiAdmin 后台动作入口：/action/wiadmin?do=xxx
 */
class Action extends Base implements ActionInterface
{
    private const GROUPS = ['subscriber', 'contributor', 'editor', 'administrator'];

    /** 免管理员权限的公开前台动作白名单 */
    private const PUBLIC_ACTIONS = [
        'search-suggest',
        'post-view',
        'post-like',
        'coupon-track',
        'link-apply',
        'probe-data',
        'auth-login',
        'auth-register',
        'home-cat-posts',
        'post-fav',
        'post-share-data',
        'captcha-img',
        'site-notify',
        'mail-captcha-send',
        'reading-heartbeat',
        'lottery-join',
        'van-barrage',
    ];

    public function action()
    {
        Db::ensureTables();

        $do = (string) $this->request->get('do', '');

        if (in_array($do, self::PUBLIC_ACTIONS, true)) {
            $this->dispatchPublic($do);
            return;
        }

        $forceJsonAuth = ($do === 'site-icon-upload');

        if (!$this->user->pass('administrator', true)) {
            if ($forceJsonAuth || $this->isAjaxRequest()) {
                $this->json(['ok' => false, 'message' => '需要管理员权限。'], 403);
            }
            $this->user->pass('administrator');
        }

        if ($forceJsonAuth || $this->isAjaxRequest()) {
            $token = (string) $this->request->get('_', '');
            $referer = (string) $this->request->getReferer();
            if ($token === '' || $token !== $this->security->getToken($referer)) {
                $this->json(['ok' => false, 'message' => '安全令牌无效或已过期，请刷新页面重试。'], 403);
            }
        } else {
            $this->security->protect();
        }

        switch ($do) {
            case 'popup-save':
                $this->popupSave();
                break;
            case 'popup-delete':
                $this->popupDelete();
                break;
            case 'popup-toggle':
                $this->popupToggle();
                break;
            case 'menu-save':
                $this->menuSave();
                break;
            case 'menu-delete':
                $this->menuDelete();
                break;
            case 'menu-toggle':
                $this->menuToggle();
                break;
            case 'menu-sort':
                $this->menuSort();
                break;
            case 'user-save':
                $this->userSave();
                break;
            case 'user-delete':
                $this->userDelete();
                break;
            case 'user-ban':
                $this->userBan();
                break;
            case 'user-unban':
                $this->userUnban();
                break;
            case 'user-bulk':
                $this->userBulk();
                break;
            case 'user-export':
                $this->userExport();
                break;
            case 'category-save':
                $this->categorySave();
                break;
            case 'log-clear':
                $this->logClear();
                break;
            case 'login-clear':
                $this->loginClear();
                break;
            case 'lock-clear':
                $this->lockClear();
                break;
            case 'lock-unlock':
                $this->lockUnlock();
                break;
            case 'settings-save':
                $this->settingsSave();
                break;
            case 'display-settings-save':
                $this->displaySettingsSave();
                break;
            case 'homepage-save':
                $this->homepageSave();
                break;
            case 'homepage-reset':
                $this->homepageReset();
                break;
            case 'layout-width':
                $this->layoutWidth();
                break;
            case 'backup-create':
                $this->backupCreate();
                break;
            case 'backup-delete':
                $this->backupDelete();
                break;
            case 'backup-download':
                $this->backupDownload();
                break;
            case 'config-export':
                $this->configExport();
                break;
            case 'config-import':
                $this->configImport();
                break;
            case 'site-icon-upload':
                $this->siteIconUpload();
                break;

            case 'theme-settings-save':
            case 'theme-settings-backup':
                if (!$this->delegate('ThemeSettingsActions', $do)) {
                    $this->failOrJson('theme-settings', '主题设置动作模块尚未就绪。', 503);
                }
                break;

            case 'customizer-save-draft':
            case 'customizer-publish':
            case 'customizer-discard-draft':
                if (!$this->delegate('CustomizerActions', $do)) {
                    $this->failOrJson('customizer', '可视化自定义器动作模块尚未就绪。', 503);
                }
                break;

            case 'reading-update-views':
            case 'mail-send-bulk':
            case 'lottery-save':
            case 'lottery-delete':
            case 'lottery-draw':
                if (!$this->delegate('ExtensionActions', $do)) {
                    $this->failOrJson('dashboard', '扩展动作模块尚未就绪。', 503);
                }
                break;

            case 'opcache-reset':
                $this->opcacheReset();
                break;

            // --- Wave 2 扩展管理动作（委托 actions/*.php） ---
            case 'menu-batch-add':
            case 'menu-structure-save':
            case 'menu-import-default':
            case 'menu-clear-location':
                if (!$this->delegate('MenuActions', $do)) {
                    $this->menuFallback($do);
                }
                break;

            case 'coupon-save':
            case 'coupon-delete':
            case 'coupon-toggle':
                if (!$this->delegate('CouponActions', $do)) {
                    $this->failOrJson('coupons', '优惠码动作模块尚未就绪。', 503);
                }
                break;

            case 'link-save':
            case 'link-delete':
            case 'link-approve':
            case 'link-check':
                if (!$this->delegate('LinkProbeActions', $do)) {
                    $this->failOrJson('links', '友链与探针动作模块尚未就绪。', 503);
                }
                break;

            case 'shortlink-save':
            case 'shortlink-delete':
            case 'series-save':
            case 'series-delete':
            case 'integrations-save':
            case 'notify-test':
            case 'seo-push-now':
            case 'ai-generate':
            case 'media-paste-upload':
            case 'cache-flush':
                if (!$this->delegate('OpsActions', $do)) {
                    if ($do === 'cache-flush') {
                        $res = Db::purgePageCache('manual.flush');
                        Db::log('cache.flush', 'all', '清理数据缓存 ' . $res['data_deleted'] . ' 个，页面缓存 ' . $res['page_deleted'] . ' 个');
                        $msg = '已清理全站缓存：数据缓存 ' . $res['data_deleted'] . ' 个，页面缓存 ' . $res['page_deleted'] . ' 个。';
                        if ($this->isAjaxRequest()) {
                            $this->json(['ok' => true, 'deleted' => $res['total'], 'data_deleted' => $res['data_deleted'], 'page_deleted' => $res['page_deleted'], 'message' => $msg]);
                        }
                        $this->back('maintenance', $msg);
                    }
                    $this->failOrJson('dashboard', '运营扩展动作模块尚未就绪。', 503);
                }
                break;

            default:
                throw new WidgetException('未知操作', 404);
        }
    }

    /* ---------------------------------------------------------------------
     * 暴露给 actions/*.php 子模块的公共访问器与响应辅助
     * ------------------------------------------------------------------- */

    /**
     * @return \Typecho\Widget\Request
     */
    public function getRequest()
    {
        return $this->request;
    }

    /**
     * @return \Typecho\Widget\Response
     */
    public function getResponse()
    {
        return $this->response;
    }

    public function getDb(): TypechoDb
    {
        return $this->db;
    }

    public function getUser(): \Widget\User
    {
        return $this->user;
    }

    public function getOptions(): \Widget\Options
    {
        return $this->options;
    }

    public function getSecurity(): \Widget\Security
    {
        return $this->security;
    }

    public function isAjaxRequest(): bool
    {
        if ($this->request->isAjax()) {
            return true;
        }
        $accept = (string) $this->request->getHeader('Accept', '');
        if (strpos($accept, 'application/json') !== false) {
            return true;
        }
        return (string) $this->request->get('format', '') === 'json';
    }

    public function json(array $payload, int $status = 200): void
    {
        if ($status !== 200) {
            $this->response->setStatus($status);
        }
        $this->response->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate');
        $this->response->throwJson($payload);
    }

    public function backTo(string $panel, string $message, string $type = 'success', string $extraQuery = ''): void
    {
        Notice::alloc()->set($message, $type);
        $url = Helper::url('WiAdmin/panels/' . $panel . '.php');
        if ($extraQuery !== '') {
            $url .= (strpos($url, '?') === false ? '?' : '&') . ltrim($extraQuery, '?&');
        }
        $this->response->redirect($url);
    }

    public function failTo(string $panel, string $message, string $extraQuery = ''): void
    {
        $this->backTo($panel, $message, 'error', $extraQuery);
    }

    /**
     * 按 IP + 桶名限频：返回 true 表示放行，false 表示命中限频
     */
    public function checkRateLimit(string $bucket, int $seconds): bool
    {
        if ($seconds <= 0) {
            return true;
        }
        $ip = (string) $this->request->getIp();
        $key = 'rl_' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $bucket) . '_' . md5($ip);
        if (Db::cacheGet($key) !== null) {
            return false;
        }
        Db::cacheSet($key, 1, $seconds);
        return true;
    }

    private function delegate(string $moduleName, string $do, string $method = 'handle'): bool
    {
        $file = __DIR__ . '/actions/' . $moduleName . '.php';
        if (!is_file($file)) {
            return false;
        }
        require_once $file;
        $class = '\\TypechoPlugin\\WiAdmin\\Actions\\' . $moduleName;
        if (!class_exists($class) || !method_exists($class, $method)) {
            return false;
        }
        $class::$method($this, $do);
        return true;
    }

    private function failOrJson(string $panel, string $message, int $status = 400): void
    {
        if ($this->isAjaxRequest()) {
            $this->json(['ok' => false, 'message' => $message], $status);
        }
        $this->fail($panel, $message);
    }

    /**
     * 管理员上传自定义网站 ICON 并自动缩放压缩为 WebP（<=256px）
     */
    private function siteIconUpload(): void
    {
        if (!$this->request->isPost()) {
            $this->json(['ok' => false, 'message' => '仅支持 POST 请求。'], 405);
        }
        require_once __DIR__ . '/services/MediaUploadService.php';
        $res = \TypechoPlugin\WiAdmin\Services\MediaUploadService::handleSiteIconUpload($this);
        $this->json($res, !empty($res['ok']) ? 200 : 400);
    }

    /* ---------------------------------------------------------------------
     * 公开前台动作（免管理员权限，各自校验方法 / 蜜罐 / 限频）
     * ------------------------------------------------------------------- */

    private function dispatchPublic(string $do): void
    {
        switch ($do) {
            case 'search-suggest':
                $this->publicSearchSuggest();
                break;
            case 'post-view':
                $this->publicPostView();
                break;
            case 'post-like':
                $this->publicPostLike();
                break;
            case 'coupon-track':
                $this->publicCouponTrack();
                break;
            case 'link-apply':
                if (!$this->delegate('LinkProbeActions', $do, 'handlePublic')) {
                    $this->publicLinkApplyFallback();
                }
                break;
            case 'probe-data':
                if (!$this->delegate('LinkProbeActions', $do, 'handlePublic')) {
                    $this->publicProbeDataFallback();
                }
                break;
            case 'auth-login':
            case 'auth-register':
                if (!$this->delegate('AuthActions', $do)) {
                    $this->json(['ok' => false, 'message' => '前台认证模块尚未就绪，请使用标准登录页。'], 503);
                }
                break;
            case 'home-cat-posts':
            case 'post-fav':
            case 'post-share-data':
            case 'captcha-img':
            case 'site-notify':
            case 'mail-captcha-send':
                if (!$this->delegate('FrontendActions', $do, 'handlePublic')) {
                    $this->json(['ok' => false, 'message' => '前台互动动作模块尚未就绪。'], 503);
                }
                break;
            case 'reading-heartbeat':
            case 'lottery-join':
            case 'van-barrage':
                if (!$this->delegate('ExtensionActions', $do, 'handlePublic')) {
                    $this->json(['ok' => false, 'message' => '前台扩展动作模块尚未就绪。'], 503);
                }
                break;
        }
    }

    private function publicSearchSuggest(): void
    {
        $q = trim((string) $this->request->get('q', (string) $this->request->get('s', '')));
        $q = trim((string) preg_replace('/\s+/u', ' ', $q));
        $limit = max(1, min(12, (int) $this->request->get('limit', 8)));

        $hot = array_map(static function ($row) {
            return [
                'keyword' => (string) $row['keyword'],
                'count'   => (int) $row['count'],
            ];
        }, Db::topSearchKeywords(8));

        if ($q === '') {
            $this->json(['ok' => true, 'query' => '', 'items' => [], 'hot' => $hot]);
        }

        if (mb_strlen($q) > 60) {
            $q = mb_substr($q, 0, 60);
        }

        // 记录站内热搜词（长度 >= 2 且未显式禁用日志，同 IP+词 60 秒去重）
        if (mb_strlen($q) >= 2 && (string) $this->request->get('log', '1') !== '0') {
            $dedupKey = 'srch_log_' . md5($this->request->getIp() . '|' . mb_strtolower($q));
            if (Db::cacheGet($dedupKey) === null) {
                Db::recordSearchKeyword($q);
                Db::cacheSet($dedupKey, 1, 60);
            }
        }

        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $rows = $this->db->fetchAll(
            $this->db->select('cid', 'title', 'slug', 'text', 'created', 'type')
                ->from('table.contents')
                ->where('type = ?', 'post')
                ->where('status = ?', 'publish')
                ->where("password IS NULL OR password = ''")
                ->where('(title LIKE ? OR text LIKE ?)', $like, $like)
                ->order('created', TypechoDb::SORT_DESC)
                ->limit($limit * 2)
        ) ?: [];

        // 标题命中的优先排在前面
        $qLower = mb_strtolower($q);
        usort($rows, static function ($a, $b) use ($qLower) {
            $aHit = mb_strpos(mb_strtolower((string) $a['title']), $qLower) !== false ? 0 : 1;
            $bHit = mb_strpos(mb_strtolower((string) $b['title']), $qLower) !== false ? 0 : 1;
            if ($aHit !== $bHit) {
                return $aHit <=> $bHit;
            }
            return (int) $b['created'] <=> (int) $a['created'];
        });
        $rows = array_slice($rows, 0, $limit);

        $index = (string) $this->options->index;
        $items = [];
        foreach ($rows as $row) {
            $cid = (int) $row['cid'];
            $catRow = $this->db->fetchRow(
                $this->db->select('m.slug')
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
            ], $index);

            $plain = (string) $row['text'];
            $plain = (string) preg_replace('/\[ri-login-hide\b[^\]]*\][\s\S]*?\[\/ri-login-hide\]/i', '', $plain);
            $plain = (string) preg_replace('/\[\/?(?:wi|ri)-[a-z0-9\-]+(?:\s+[^\]]*)?\]/i', '', $plain);
            $plain = trim((string) preg_replace('/\s+/u', ' ', strip_tags($plain)));

            $items[] = [
                'cid'     => $cid,
                'title'   => (string) $row['title'],
                'url'     => $url,
                'date'    => date('Y-m-d', (int) $row['created']),
                'excerpt' => mb_substr($plain, 0, 72),
            ];
        }

        $this->json([
            'ok'    => true,
            'query' => $q,
            'items' => $items,
            'hot'   => $hot,
        ]);
    }

    private function isBotUserAgent(string $ua): bool
    {
        $ua = trim($ua);
        if ($ua === '') {
            return false;
        }
        return (bool) preg_match(
            '/bot|spider|crawler|slurp|bingpreview|headless|mediapartners|facebookexternalhit|twitterbot|telegrambot|whatsapp|bytespider|petalbot|semrush|ahrefs|mj12bot|yandex|duckduckbot|lighthouse|python-requests|curl\/|wget\/|scrapy/i',
            $ua
        );
    }

    /**
     * 异步文章阅读量计数：POST /action/wiadmin?do=post-view
     * 支持 form-urlencoded 或 JSON body 传入 cid；防爬虫 + 24h Cookie & IP 去重 + 原子 SQL 累加
     */
    private function publicPostView(): void
    {
        if (!$this->request->isPost()) {
            $this->json(['ok' => false, 'message' => '仅支持 POST 请求。'], 405);
        }

        $cid = (int) $this->request->get('cid', 0);
        if ($cid <= 0) {
            $rawBody = @file_get_contents('php://input');
            if (is_string($rawBody) && $rawBody !== '') {
                $decoded = json_decode($rawBody, true);
                if (is_array($decoded) && isset($decoded['cid'])) {
                    $cid = (int) $decoded['cid'];
                }
            }
        }
        if ($cid <= 0) {
            $this->json(['ok' => false, 'message' => '无效的文章 ID。'], 400);
        }

        $post = $this->db->fetchRow(
            $this->db->select('cid')->from('table.contents')
                ->where('cid = ?', $cid)
                ->where('type = ?', 'post')
                ->where('status = ?', 'publish')
                ->limit(1)
        );
        if (!$post) {
            $this->json(['ok' => false, 'message' => '文章不存在。'], 404);
        }

        $readViews = function () use ($cid): int {
            $row = $this->db->fetchRow(
                $this->db->select('int_value')->from('table.fields')
                    ->where('cid = ?', $cid)
                    ->where('name = ?', 'views')
                    ->limit(1)
            );
            return $row ? max(0, (int) $row['int_value']) : 0;
        };

        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        if ($this->isBotUserAgent($ua)) {
            $this->json([
                'ok'      => true,
                'cid'     => $cid,
                'views'   => $readViews(),
                'counted' => false,
            ]);
        }

        // 24h Cookie 去重 + IP+cid 轻缓存去重（防止无 Cookie 脚本刷量）
        $cookieName = 'wi_viewed_cids';
        $rawCookie = isset($_COOKIE[$cookieName]) ? (string) $_COOKIE[$cookieName] : '';
        $viewed = [];
        if ($rawCookie !== '') {
            foreach (explode(',', $rawCookie) as $item) {
                $id = (int) trim($item);
                if ($id > 0) {
                    $viewed[$id] = true;
                }
            }
        }
        $ip = (string) $this->request->getIp();
        $ipKey = 'pv_ip_' . md5($ip . ':' . $cid);

        if (isset($viewed[$cid]) || Db::cacheGet($ipKey) !== null) {
            $this->json([
                'ok'      => true,
                'cid'     => $cid,
                'views'   => $readViews(),
                'counted' => false,
            ]);
        }

        // 计算阅读量增量：支持 Van 随机增量开关（默认 +1）
        $delta = 1;
        $tOpts = Db::themeOptions();
        $ve = isset($tOpts['van_enhance']) && is_array($tOpts['van_enhance']) ? $tOpts['van_enhance'] : [];
        if (!empty($ve['random_views_on'])) {
            $maxRand = max(1, min(500, (int) ($ve['random_views_max'] ?? 20)));
            try {
                $delta = random_int(1, $maxRand);
            } catch (\Throwable $e) {
                $delta = mt_rand(1, $maxRand);
            }
        }

        // 原子 SQL 累加；若尚无 views 字段行则插入（并发主键冲突时重试原子累加）
        $affected = (int) $this->db->query(
            $this->db->update('table.fields')
                ->expression('int_value', 'int_value + ' . (int) $delta)
                ->where('cid = ?', $cid)
                ->where('name = ?', 'views')
        );
        if ($affected <= 0) {
            $exists = $this->db->fetchRow(
                $this->db->select('cid')->from('table.fields')
                    ->where('cid = ?', $cid)
                    ->where('name = ?', 'views')
                    ->limit(1)
            );
            if (!$exists) {
                try {
                    $this->db->query(
                        $this->db->insert('table.fields')->rows([
                            'cid'         => $cid,
                            'name'        => 'views',
                            'type'        => 'int',
                            'str_value'   => (string) $delta,
                            'int_value'   => $delta,
                            'float_value' => 0,
                        ])
                    );
                } catch (\Throwable $e) {
                    $this->db->query(
                        $this->db->update('table.fields')
                            ->expression('int_value', 'int_value + ' . (int) $delta)
                            ->where('cid = ?', $cid)
                            ->where('name = ?', 'views')
                    );
                }
            }
        }

        $newViews = $readViews();

        // 若全站总阅读量缓存存在则同步累加，避免为单次阅读全站失效
        $cachedTotal = Db::cacheGet('site_total_views');
        if ($cachedTotal !== null && is_numeric($cachedTotal)) {
            Db::cacheSet('site_total_views', (int) $cachedTotal + $delta, 300);
        }

        $ids = array_keys($viewed);
        $ids[] = $cid;
        if (count($ids) > 50) {
            $ids = array_slice($ids, -50);
        }
        $cookieVal = implode(',', $ids);
        $_COOKIE[$cookieName] = $cookieVal;
        if (!headers_sent()) {
            $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
            setcookie($cookieName, $cookieVal, [
                'expires'  => time() + 86400,
                'path'     => '/',
                'secure'   => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        Db::cacheSet($ipKey, 1, 86400);

        $this->json([
            'ok'      => true,
            'cid'     => $cid,
            'views'   => $newViews,
            'counted' => true,
        ]);
    }

    private function publicPostLike(): void
    {
        if (!$this->request->isPost()) {
            $this->json(['ok' => false, 'message' => '仅支持 POST 请求。'], 405);
        }

        $cid = (int) $this->request->get('cid', 0);
        if ($cid <= 0) {
            $this->json(['ok' => false, 'message' => '无效的文章 ID。'], 400);
        }

        $post = $this->db->fetchRow(
            $this->db->select('cid')->from('table.contents')
                ->where('cid = ?', $cid)
                ->where('status = ?', 'publish')
                ->limit(1)
        );
        if (!$post) {
            $this->json(['ok' => false, 'message' => '文章不存在。'], 404);
        }

        $fieldRow = $this->db->fetchRow(
            $this->db->select('int_value', 'str_value')
                ->from('table.fields')
                ->where('cid = ?', $cid)
                ->where('name = ?', 'likes')
                ->limit(1)
        );
        $currentLikes = $fieldRow ? max((int) $fieldRow['int_value'], (int) $fieldRow['str_value']) : 0;

        // Cookie + IP 双重防刷
        $cookieRaw = (string) Cookie::get('wi_liked_cids', '');
        $likedIds = array_values(array_filter(array_map('intval', explode(',', $cookieRaw))));
        $ipKey = 'like_ip_' . md5($this->request->getIp() . ':' . $cid);

        if (in_array($cid, $likedIds, true) || Db::cacheGet($ipKey) !== null) {
            $this->json([
                'ok'      => false,
                'already' => true,
                'cid'     => $cid,
                'likes'   => $currentLikes,
                'message' => '您已经点过赞了。',
            ]);
        }

        $newLikes = $currentLikes + 1;
        if ($fieldRow) {
            $this->db->query(
                $this->db->update('table.fields')->rows([
                    'type'      => 'int',
                    'int_value' => $newLikes,
                    'str_value' => (string) $newLikes,
                ])->where('cid = ?', $cid)->where('name = ?', 'likes')
            );
        } else {
            $this->db->query(
                $this->db->insert('table.fields')->rows([
                    'cid'         => $cid,
                    'name'        => 'likes',
                    'type'        => 'int',
                    'str_value'   => (string) $newLikes,
                    'int_value'   => $newLikes,
                    'float_value' => 0,
                ])
            );
        }

        $likedIds[] = $cid;
        $likedIds = array_slice(array_values(array_unique($likedIds)), -100);
        Cookie::set('wi_liked_cids', implode(',', $likedIds), 86400 * 30);
        Db::cacheSet($ipKey, 1, 86400);
        Db::cacheFlush('hot_posts_');

        $this->json([
            'ok'      => true,
            'cid'     => $cid,
            'likes'   => $newLikes,
            'message' => '感谢点赞！',
        ]);
    }

    private function publicCouponTrack(): void
    {
        if (!$this->request->isPost()) {
            $this->json(['ok' => false, 'message' => '仅支持 POST 请求。'], 405);
        }

        $id = (int) $this->request->get('id', 0);
        $event = (string) $this->request->get('event', 'copy');
        $event = $event === 'click' ? 'click' : 'copy';

        if ($id <= 0) {
            $this->json(['ok' => false, 'message' => '无效的优惠码 ID。'], 400);
        }

        $coupon = Db::coupon($id);
        if (!$coupon) {
            $this->json(['ok' => false, 'message' => '优惠码不存在。'], 404);
        }

        $rateKey = 'cpn_' . $event . '_' . md5($this->request->getIp() . ':' . $id);
        if (Db::cacheGet($rateKey) === null) {
            Db::incrementCouponStat($id, $event);
            Db::cacheSet($rateKey, 1, 10);
        }

        $this->json([
            'ok'    => true,
            'id'    => $id,
            'event' => $event,
        ]);
    }

    private function publicLinkApplyFallback(): void
    {
        if (!$this->request->isPost()) {
            $this->json(['ok' => false, 'message' => '仅支持 POST 请求。'], 405);
        }
        if ((string) Db::setting('link_apply_enabled', '1') !== '1') {
            $this->json(['ok' => false, 'message' => '友链自助申请当前已关闭。'], 403);
        }
        // 蜜罐字段
        if (trim((string) $this->request->get('website_hp', '')) !== '') {
            $this->json(['ok' => false, 'message' => '提交验证失败。'], 400);
        }
        if (!$this->checkRateLimit('link_apply', 600)) {
            $this->json(['ok' => false, 'message' => '提交过于频繁，请 10 分钟后再试。'], 429);
        }

        $name = trim((string) $this->request->get('name', ''));
        $url = trim((string) $this->request->get('url', ''));
        $avatar = trim((string) $this->request->get('avatar', ''));
        $description = trim((string) $this->request->get('description', ''));
        $group = trim((string) $this->request->get('group_name', '默认'));

        if ($name === '' || mb_strlen($name) > 80) {
            $this->json(['ok' => false, 'message' => '请填写有效的站点名称（1-80 字）。'], 400);
        }
        if ($url === '' || !preg_match('#^https?://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            $this->json(['ok' => false, 'message' => '请填写以 http:// 或 https:// 开头的有效站点地址。'], 400);
        }
        if ($avatar !== '' && (!preg_match('#^https?://#i', $avatar) || !filter_var($avatar, FILTER_VALIDATE_URL))) {
            $this->json(['ok' => false, 'message' => '头像地址格式不正确。'], 400);
        }

        $id = Db::saveLink([
            'name'        => mb_substr($name, 0, 80),
            'url'         => mb_substr(Common::safeUrl($url), 0, 255),
            'avatar'      => $avatar !== '' ? mb_substr(Common::safeUrl($avatar), 0, 255) : '',
            'description' => mb_substr($description, 0, 255),
            'group_name'  => mb_substr($group !== '' ? $group : '默认', 0, 40),
            'sort'        => 100,
            'status'      => 'pending',
        ]);
        Db::log('link.apply', 'link:' . $id, $name . ' (' . $url . ')', 0, 'guest');

        $this->json([
            'ok'      => true,
            'id'      => $id,
            'message' => '友链申请已提交，等待站长审核通过后展示。',
        ]);
    }

    private function publicProbeDataFallback(): void
    {
        $serviceFile = __DIR__ . '/services/ProbeService.php';
        if (is_file($serviceFile)) {
            require_once $serviceFile;
            $class = '\\TypechoPlugin\\WiAdmin\\Services\\ProbeService';
            if (class_exists($class) && method_exists($class, 'getPublicData')) {
                $this->json($class::getPublicData(false));
            }
        }

        $enabled = (string) Db::setting('probe_enabled', '0') === '1';
        $ttl = max(10, min(300, (int) Db::setting('probe_cache_ttl', '30')));
        $cached = Db::cacheGet('probe_public_data');
        if (is_array($cached)) {
            $this->json($cached);
        }

        $nodes = json_decode((string) Db::setting('probe_nodes_json', '[]'), true);
        if (!is_array($nodes)) {
            $nodes = [];
        }
        $payload = [
            'ok'      => true,
            'enabled' => $enabled,
            'updated' => time(),
            'nodes'   => $nodes,
        ];
        Db::cacheSet('probe_public_data', $payload, $ttl);
        $this->json($payload);
    }

    private function menuFallback(string $do): void
    {
        $location = $this->request->get('location') === 'footer' ? 'footer' : 'main';
        if ($do === 'menu-import-default') {
            $count = Db::importDefaultMenus($location);
            Db::purgePageCache('menu.import');
            Db::log('menu.import', $location, '导入默认菜单 ' . $count . ' 项');
            $this->backTo('menus', '已导入默认菜单 ' . $count . ' 项。', 'success', 'location=' . $location);
        }
        if ($do === 'menu-clear-location') {
            $count = Db::clearMenusByLocation($location);
            Db::purgePageCache('menu.clear');
            Db::log('menu.clear', $location, '清空位置菜单 ' . $count . ' 项');
            $this->backTo('menus', '已清空该位置菜单共 ' . $count . ' 项。', 'success', 'location=' . $location);
        }
        if ($do === 'menu-structure-save') {
            $raw = (string) $this->request->get('structure', '');
            $nodes = json_decode($raw, true);
            if (!is_array($nodes)) {
                $this->failOrJson('menus', '菜单结构数据格式不正确。', 400);
            }
            try {
                $res = Db::saveMenuStructure($location, $nodes);
                Db::purgePageCache('menu.structure');
                Db::log('menu.structure', $location, '更新菜单结构 ' . $res['updated'] . ' 项');
                if ($this->isAjaxRequest()) {
                    $this->json(['ok' => true, 'updated' => $res['updated'], 'message' => '菜单结构已保存。']);
                }
                $this->backTo('menus', '菜单结构已保存。', 'success', 'location=' . $location);
            } catch (\Throwable $e) {
                $this->failOrJson('menus', $e->getMessage(), 400);
            }
        }
        $this->failOrJson('menus', '菜单动作模块尚未就绪。', 503);
    }

    /* ---------------------------------------------------------------------
     * 通用
     * ------------------------------------------------------------------- */

    private function back(string $panel, string $message, string $type = 'success'): void
    {
        Notice::alloc()->set($message, $type);
        $this->response->redirect(Helper::url('WiAdmin/panels/' . $panel . '.php'));
    }

    private function fail(string $panel, string $message): void
    {
        $this->back($panel, $message, 'error');
    }

    private function id(string $key = 'id'): int
    {
        return (int) $this->request->get($key, 0);
    }

    private function checkbox(string $key): int
    {
        return $this->request->get($key) ? 1 : 0;
    }

    /* ---------------------------------------------------------------------
     * 弹窗
     * ------------------------------------------------------------------- */

    private function popupSave(): void
    {
        $id = $this->id();
        $title = trim((string) $this->request->get('title', ''));
        if ($title === '') {
            $this->fail('popups', '请填写弹窗标题。');
        }

        $pages = $this->request->getArray('pages');
        $pages = array_values(array_intersect($pages, ['all', 'home', 'post', 'page', 'category', 'search', 'archive', 'tag']));
        if (empty($pages) || in_array('all', $pages, true)) {
            $pages = ['all'];
        }

        $start = trim((string) $this->request->get('start_at', ''));
        $end = trim((string) $this->request->get('end_at', ''));
        $startTs = $start === '' ? 0 : (int) strtotime($start);
        $endTs = $end === '' ? 0 : (int) strtotime($end);
        if ($start !== '' && $startTs <= 0) {
            $this->fail('popups', '开始时间格式不正确。');
        }
        if ($end !== '' && $endTs <= 0) {
            $this->fail('popups', '结束时间格式不正确。');
        }
        if ($startTs > 0 && $endTs > 0 && $endTs <= $startTs) {
            $this->fail('popups', '结束时间必须晚于开始时间。');
        }

        $data = [
            'title' => mb_substr($title, 0, 120),
            'content' => (string) Common::removeXSS((string) $this->request->get('content', '')),
            'image' => Common::safeUrl(trim((string) $this->request->get('image', ''))),
            'button_text' => mb_substr(trim((string) $this->request->get('button_text', '')), 0, 60),
            'button_url' => Common::safeUrl(trim((string) $this->request->get('button_url', ''))),
            'button_target' => $this->request->get('button_target') === '_blank' ? '_blank' : '_self',
            'pages' => implode(',', $pages),
            'custom_pages' => mb_substr(trim((string) $this->request->get('custom_pages', '')), 0, 255),
            'audience' => in_array($this->request->get('audience'), ['all', 'guest', 'logged'], true) ? $this->request->get('audience') : 'all',
            'position' => in_array($this->request->get('position'), ['center', 'top', 'bottom'], true) ? $this->request->get('position') : 'center',
            'frequency' => in_array($this->request->get('frequency'), ['always', 'session', 'day', 'once'], true) ? $this->request->get('frequency') : 'session',
            'delay' => max(0, (int) $this->request->get('delay', 600)),
            'start_at' => max(0, $startTs),
            'end_at' => max(0, $endTs),
            'priority' => (int) $this->request->get('priority', 10),
            'enabled' => $this->checkbox('enabled'),
        ];

        $savedId = Db::savePopup($data, $id);
        Db::purgePageCache('popup.save');
        Db::log($id > 0 ? 'popup.update' : 'popup.create', 'popup:' . $savedId, $data['title']);
        $this->back('popups', $id > 0 ? '弹窗已更新。' : '弹窗已创建。');
    }

    private function popupDelete(): void
    {
        $id = $this->id();
        $popup = Db::popup($id);
        if (!$popup) {
            $this->fail('popups', '弹窗不存在。');
        }
        Db::deletePopup($id);
        Db::purgePageCache('popup.delete');
        Db::log('popup.delete', 'popup:' . $id, (string) $popup['title']);
        $this->back('popups', '弹窗已删除。');
    }

    private function popupToggle(): void
    {
        $id = $this->id();
        $popup = Db::popup($id);
        if (!$popup) {
            $this->fail('popups', '弹窗不存在。');
        }
        $enabled = empty($popup['enabled']) ? 1 : 0;
        Db::savePopup(['enabled' => $enabled], $id);
        Db::purgePageCache('popup.toggle');
        Db::log('popup.toggle', 'popup:' . $id, $enabled ? '启用' : '停用');
        $this->back('popups', $enabled ? '弹窗已启用。' : '弹窗已停用。');
    }

    /* ---------------------------------------------------------------------
     * 菜单
     * ------------------------------------------------------------------- */

    private function menuSave(): void
    {
        $id = $this->id();
        $title = trim((string) $this->request->get('title', ''));
        if ($title === '') {
            $this->fail('menus', '请填写菜单名称。');
        }

        $location = $this->request->get('location') === 'footer' ? 'footer' : 'main';
        $type = in_array($this->request->get('type'), ['home', 'category', 'page', 'post', 'custom'], true)
            ? $this->request->get('type') : 'custom';
        $url = trim((string) $this->request->get('url', ''));
        if ($type === 'custom' && $url === '') {
            $this->fail('menus', '自定义链接必须填写 URL。');
        }

        $parentId = (int) $this->request->get('parent_id', 0);
        if ($id > 0 && $parentId === $id) {
            $this->fail('menus', '菜单不能作为自己的父级。');
        }
        if ($parentId > 0) {
            $parent = Db::menu($parentId);
            if (!$parent || $parent['location'] !== $location) {
                $this->fail('menus', '父级菜单不存在或不在同一位置。');
            }
        }

        $data = [
            'location' => $location,
            'parent_id' => max(0, $parentId),
            'sort' => (int) $this->request->get('sort', 0),
            'title' => mb_substr($title, 0, 60),
            'type' => $type,
            'target_id' => max(0, (int) $this->request->get('target_id', 0)),
            'url' => mb_substr($url, 0, 255),
            'icon' => mb_substr(trim((string) $this->request->get('icon', '')), 0, 40),
            'target' => $this->request->get('target') === '_blank' ? '_blank' : '_self',
            'visibility' => in_array($this->request->get('visibility'), ['all', 'guest', 'logged'], true)
                ? $this->request->get('visibility') : 'all',
            'enabled' => $this->checkbox('enabled'),
        ];

        $savedId = Db::saveMenu($data, $id);
        Db::purgePageCache('menu.save');
        Db::log($id > 0 ? 'menu.update' : 'menu.create', 'menu:' . $savedId, $data['title']);
        $this->back('menus', $id > 0 ? '菜单已更新。' : '菜单已创建。');
    }

    private function menuDelete(): void
    {
        $id = $this->id();
        $menu = Db::menu($id);
        if (!$menu) {
            $this->fail('menus', '菜单不存在。');
        }
        Db::deleteMenu($id);
        Db::purgePageCache('menu.delete');
        Db::log('menu.delete', 'menu:' . $id, (string) $menu['title']);
        $this->back('menus', '菜单已删除，其子菜单已提升为顶级。');
    }

    private function menuToggle(): void
    {
        $id = $this->id();
        $menu = Db::menu($id);
        if (!$menu) {
            $this->fail('menus', '菜单不存在。');
        }
        $enabled = empty($menu['enabled']) ? 1 : 0;
        Db::saveMenu(['enabled' => $enabled], $id);
        Db::purgePageCache('menu.toggle');
        Db::log('menu.toggle', 'menu:' . $id, $enabled ? '启用' : '停用');
        $this->back('menus', $enabled ? '菜单已启用。' : '菜单已停用。');
    }

    private function menuSort(): void
    {
        $order = $this->request->getArray('sort');
        $clean = [];
        foreach ($order as $id => $sort) {
            $clean[(int) $id] = (int) $sort;
        }
        if (!empty($clean)) {
            Db::sortMenus($clean);
            Db::purgePageCache('menu.sort');
            Db::log('menu.sort', 'menus', '调整排序：' . count($clean) . ' 项');
        }
        $this->back('menus', '菜单排序已保存。');
    }

    /* ---------------------------------------------------------------------
     * 用户
     * ------------------------------------------------------------------- */

    private function userSave(): void
    {
        $uid = $this->id('uid');
        $name = trim((string) $this->request->get('name', ''));
        $mail = trim((string) $this->request->get('mail', ''));
        $screenName = trim((string) $this->request->get('screenName', ''));
        $password = (string) $this->request->get('password', '');
        $url = trim((string) $this->request->get('url', ''));
        $group = (string) $this->request->get('group', 'subscriber');

        if ($name === '') {
            $this->fail('users', '请填写用户名。');
        }
        if (!in_array($group, self::GROUPS, true)) {
            $this->fail('users', '用户组不正确。');
        }
        if ($mail === '' || !filter_var($mail, FILTER_VALIDATE_EMAIL)) {
            $this->fail('users', '请填写有效的邮箱地址。');
        }

        $db = $this->db;
        $existing = $uid > 0
            ? $db->fetchRow($db->select()->from('table.users')->where('uid = ?', $uid)->limit(1))
            : null;
        if ($uid > 0 && !$existing) {
            $this->fail('users', '用户不存在。');
        }

        $duplicateName = $db->fetchRow(
            $db->select('uid')->from('table.users')->where('name = ?', $name)->where('uid <> ?', $uid)->limit(1)
        );
        if ($duplicateName) {
            $this->fail('users', '用户名已存在。');
        }
        $duplicateMail = $db->fetchRow(
            $db->select('uid')->from('table.users')->where('mail = ?', $mail)->where('uid <> ?', $uid)->limit(1)
        );
        if ($duplicateMail) {
            $this->fail('users', '邮箱已被其他用户使用。');
        }

        $hasher = new PasswordHash(8, true);

        if ($uid <= 0) {
            if (strlen($password) < 6) {
                $this->fail('users', '密码至少需要 6 位。');
            }
            $data = [
                'name' => $name,
                'mail' => $mail,
                'screenName' => $screenName === '' ? $name : $screenName,
                'password' => $hasher->hashPassword($password),
                'url' => $url,
                'group' => $group,
                'created' => $this->options->time,
            ];
            $newUid = (int) $db->query($db->insert('table.users')->rows($data));
            Db::log('user.create', 'user:' . $newUid, $name);
            $this->back('users', '用户已创建。');
        }

        $isSelf = (int) $this->user->uid === $uid;
        if ($isSelf && $group !== 'administrator') {
            $this->fail('users', '不能修改自己的管理员权限。');
        }
        if ($existing['group'] === 'administrator' && $group !== 'administrator' && Db::administratorCount() <= 1) {
            $this->fail('users', '至少需要保留一个管理员。');
        }

        $data = [
            'name' => $name,
            'mail' => $mail,
            'screenName' => $screenName === '' ? $name : $screenName,
            'url' => $url,
            'group' => $group,
        ];
        if ($password !== '') {
            if (strlen($password) < 6) {
                $this->fail('users', '密码至少需要 6 位。');
            }
            $data['password'] = $hasher->hashPassword($password);
        }
        $db->query($db->update('table.users')->rows($data)->where('uid = ?', $uid));
        Db::log('user.update', 'user:' . $uid, $name);
        $this->back('users', '用户已更新。');
    }

    private function userDelete(): void
    {
        $uid = $this->id('uid');
        $error = $this->deleteUserGuard($uid);
        if ($error !== null) {
            $this->fail('users', $error);
        }
        $user = $this->db->fetchRow($this->db->select('name')->from('table.users')->where('uid = ?', $uid)->limit(1));
        $this->db->query($this->db->delete('table.users')->where('uid = ?', $uid));
        try {
            $this->db->query($this->db->delete('table.wi_user_meta')->where('uid = ?', $uid));
        } catch (\Throwable $e) {
        }
        Db::log('user.delete', 'user:' . $uid, (string) ($user['name'] ?? ''));
        $this->back('users', '用户已删除。');
    }

    private function deleteUserGuard(int $uid): ?string
    {
        if ($uid <= 0) {
            return '用户不存在。';
        }
        $row = $this->db->fetchRow($this->db->select()->from('table.users')->where('uid = ?', $uid)->limit(1));
        if (!$row) {
            return '用户不存在。';
        }
        if ((int) $this->user->uid === $uid) {
            return '不能删除当前登录的管理员账号。';
        }
        $master = $this->db->fetchObject($this->db->select(['MIN(uid)' => 'num'])->from('table.users'));
        if ($master && (int) $master->num === $uid) {
            return '不能删除系统初始管理员。';
        }
        if ($row['group'] === 'administrator' && Db::administratorCount() <= 1) {
            return '至少需要保留一个管理员。';
        }
        return null;
    }

    private function userBan(): void
    {
        $uid = $this->id('uid');
        $days = max(0, (int) $this->request->get('days', 0));
        $reason = trim((string) $this->request->get('reason', ''));

        if ($uid <= 0) {
            $this->fail('users', '用户不存在。');
        }
        if ((int) $this->user->uid === $uid) {
            $this->fail('users', '不能封禁当前登录的管理员账号。');
        }
        $row = $this->db->fetchRow($this->db->select()->from('table.users')->where('uid = ?', $uid)->limit(1));
        if (!$row) {
            $this->fail('users', '用户不存在。');
        }
        if ($row['group'] === 'administrator' && Db::administratorCount() <= 1) {
            $this->fail('users', '至少需要保留一个可用的管理员。');
        }
        Db::banUser($uid, $days, $reason);
        Db::log('user.ban', 'user:' . $uid, $days > 0 ? ('封禁 ' . $days . ' 天') : '永久封禁');
        $this->back('users', '用户已封禁，其现有登录会话已失效。');
    }

    private function userUnban(): void
    {
        $uid = $this->id('uid');
        if ($uid <= 0) {
            $this->fail('users', '用户不存在。');
        }
        Db::unbanUser($uid);
        Db::log('user.unban', 'user:' . $uid, '解除封禁');
        $this->back('users', '用户已解除封禁。');
    }

    private function userBulk(): void
    {
        $op = (string) $this->request->get('op', '');
        $uids = array_map('intval', $this->request->getArray('uid'));
        $uids = array_values(array_filter($uids));
        if (empty($uids)) {
            $this->fail('users', '请先选择用户。');
        }

        $done = 0;
        $skipped = 0;
        foreach ($uids as $uid) {
            if ($op === 'delete') {
                if ($this->deleteUserGuard($uid) !== null) {
                    $skipped++;
                    continue;
                }
                $this->db->query($this->db->delete('table.users')->where('uid = ?', $uid));
                try {
                    $this->db->query($this->db->delete('table.wi_user_meta')->where('uid = ?', $uid));
                } catch (\Throwable $e) {
                }
                $done++;
            } elseif ($op === 'ban') {
                $row = $this->db->fetchRow($this->db->select('group')->from('table.users')->where('uid = ?', $uid)->limit(1));
                if (!$row || (int) $this->user->uid === $uid || ($row['group'] === 'administrator' && Db::administratorCount() <= 1)) {
                    $skipped++;
                    continue;
                }
                Db::banUser($uid, 0, '批量封禁');
                $done++;
            } elseif ($op === 'unban') {
                Db::unbanUser($uid);
                $done++;
            } else {
                $this->fail('users', '未知的批量操作。');
            }
        }
        Db::log('user.bulk', 'users', $op . '：成功 ' . $done . '，跳过 ' . $skipped);
        $this->back('users', '批量操作完成：成功 ' . $done . ' 个，跳过 ' . $skipped . ' 个。');
    }

    private function userExport(): void
    {
        $rows = $this->db->fetchAll(
            $this->db->select('u.uid', 'u.name', 'u.screenName', 'u.mail', 'u.url', 'u.group', 'u.created')
                ->from('table.users AS u')->order('u.uid', \Typecho\Db::SORT_ASC)
        ) ?: [];

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, ['UID', '用户名', '昵称', '邮箱', '主页', '用户组', '注册时间', '最后登录', '登录次数', '封禁状态']);
        foreach ($rows as $row) {
            $meta = Db::isBanned((int) $row['uid']);
            fputcsv($fh, [
                $row['uid'],
                $row['name'],
                $row['screenName'],
                $row['mail'],
                $row['url'],
                $row['group'],
                date('Y-m-d H:i', (int) $row['created']),
                (int) $meta['last_login'] > 0 ? date('Y-m-d H:i', (int) $meta['last_login']) : '',
                (int) $meta['login_count'],
                !empty($meta['banned']) ? '已封禁' : '正常',
            ]);
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);

        $filename = 'wi-users-' . date('Ymd-His') . '.csv';
        $this->response->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $this->response->throwContent($csv, 'text/csv; charset=utf-8');
    }

    /* ---------------------------------------------------------------------
     * 分类增强
     * ------------------------------------------------------------------- */

    private function categorySave(): void
    {
        $mid = $this->id('mid');
        if ($mid <= 0) {
            $this->fail('categories', '分类不存在。');
        }
        $row = $this->db->fetchRow(
            $this->db->select('mid')->from('table.metas')->where('mid = ?', $mid)->where('type = ?', 'category')->limit(1)
        );
        if (!$row) {
            $this->fail('categories', '分类不存在。');
        }

        $color = trim((string) $this->request->get('color', ''));
        if ($color !== '' && !preg_match('/^#[0-9a-fA-F]{3,8}$/', $color)) {
            $this->fail('categories', '颜色值格式应为 #RGB 或 #RRGGBB。');
        }

        Db::saveCategoryMeta($mid, [
            'cover' => Common::safeUrl(trim((string) $this->request->get('cover', ''))),
            'icon' => mb_substr(trim((string) $this->request->get('icon', '')), 0, 40),
            'color' => $color,
            'seo_title' => mb_substr(trim((string) $this->request->get('seo_title', '')), 0, 120),
            'seo_desc' => mb_substr(trim((string) $this->request->get('seo_desc', '')), 0, 255),
            'nav_hidden' => $this->checkbox('nav_hidden'),
        ]);
        Db::purgePageCache('category.save');
        Db::log('category.update', 'category:' . $mid, '更新分类增强信息');
        $this->back('categories', '分类增强信息已保存。');
    }

    /* ---------------------------------------------------------------------
     * 日志与安全
     * ------------------------------------------------------------------- */

    private function logClear(): void
    {
        $days = max(0, (int) $this->request->get('days', 0));
        if ($days > 0) {
            $deleted = Db::purgeLogs($days);
            Db::log('log.clear', 'logs', '清理 ' . $days . ' 天前日志，删除 ' . $deleted . ' 条');
            $this->back('logs', '已清理 ' . $days . ' 天前的日志，共删除 ' . $deleted . ' 条。');
        }
        $db = Db::db();
        $deleted = (int) $db->query($db->delete('table.wi_logs'));
        $db->query($db->delete('table.wi_login_attempts'));
        $this->back('logs', '已清空全部日志与登录记录。');
    }

    private function loginClear(): void
    {
        Db::clearLoginAttempts();
        Db::log('login.clear', 'login_attempts', '清空登录记录');
        $this->back('logs', '登录记录已清空。');
    }

    private function lockClear(): void
    {
        Db::clearLocks();
        Db::log('lock.clear', 'locks', '清除全部登录锁定');
        $this->back('logs', '已清除全部登录锁定。');
    }

    private function lockUnlock(): void
    {
        $key = trim((string) $this->request->get('key', ''));
        if (!preg_match('/^lock_(ip|user):.+$/', $key)) {
            $this->fail('logs', '锁定标识不正确。');
        }
        $db = Db::db();
        $db->query($db->delete('table.wi_settings')->where('name = ?', $key));
        Db::log('lock.unlock', $key, '解除单个锁定');
        $this->back('logs', '已解除锁定。');
    }

    /* ---------------------------------------------------------------------
     * 设置
     * ------------------------------------------------------------------- */

    private function settingsSave(): void
    {
        $ratio = (int) $this->request->get('site_width_ratio', 75);
        if (!in_array($ratio, Db::WIDTH_RATIOS, true)) {
            $ratio = 75;
        }
        $values = [
            'popup_enabled' => $this->checkbox('popup_enabled'),
            'login_protect' => $this->checkbox('login_protect'),
            'login_max_attempts' => max(1, min(100, (int) $this->request->get('login_max_attempts', 5))),
            'login_lock_minutes' => max(1, min(1440, (int) $this->request->get('login_lock_minutes', 15))),
            'log_retention_days' => max(1, min(3650, (int) $this->request->get('log_retention_days', 30))),
            'site_width_ratio' => (string) $ratio,
        ];
        Db::saveSettings($values);
        Db::purgePageCache('settings.save');
        Db::log('settings.update', 'settings', '更新 WiAdmin 设置');
        $this->back('settings', '设置已保存。');
    }

    private function displaySettingsSave(): void
    {
        if (!$this->request->isPost()) {
            $this->failOrJson('settings', '仅支持 POST 请求。', 405);
        }

        $section = strtolower(trim((string) $this->request->get('section', 'all')));
        if (!in_array($section, ['list', 'post', 'all'], true)) {
            $section = 'all';
        }
        $tabQuery = $section === 'all' ? '' : ('tab=' . $section);

        $merged = Db::displaySettings(true);

        // 支持 JSON payload（如 AJAX）与标准表单两种提交方式
        $jsonPayload = null;
        $rawJsonParam = trim((string) $this->request->get('display_json', ''));
        if ($rawJsonParam !== '') {
            $decoded = json_decode($rawJsonParam, true);
            if (is_array($decoded)) {
                $jsonPayload = $decoded;
            }
        } else {
            $contentType = (string) $this->request->getHeader('Content-Type', '');
            if (stripos($contentType, 'application/json') !== false) {
                $rawBody = @file_get_contents('php://input');
                if (is_string($rawBody) && trim($rawBody) !== '') {
                    $decoded = json_decode($rawBody, true);
                    if (is_array($decoded)) {
                        $jsonPayload = $decoded;
                    }
                }
            }
        }

        if (is_array($jsonPayload)) {
            $merged = array_merge($merged, $jsonPayload);
        } else {
            if ($section === 'list' || $section === 'all') {
                $thumbs = [];
                $thumbsJson = trim((string) $this->request->get('random_thumbs_json', ''));
                if ($thumbsJson !== '') {
                    $decodedThumbs = json_decode($thumbsJson, true);
                    if (is_array($decodedThumbs)) {
                        $thumbs = $decodedThumbs;
                    }
                } else {
                    $thumbsArr = $this->request->getArray('random_thumbs');
                    if (!empty($thumbsArr)) {
                        $thumbs = $thumbsArr;
                    }
                }

                $merged['random_thumbs'] = $thumbs;
                $merged['thumb_fit'] = (string) $this->request->get('thumb_fit', $merged['thumb_fit']);
                $merged['thumb_position'] = (string) $this->request->get('thumb_position', $merged['thumb_position']);
                $merged['auto_first_image'] = (bool) $this->checkbox('auto_first_image');
                $merged['disable_upload_crop'] = (bool) $this->checkbox('disable_upload_crop');
                $merged['thumb_ratio'] = (string) $this->request->get('thumb_ratio', $merged['thumb_ratio']);
                $merged['list_style'] = (string) $this->request->get('list_style', $merged['list_style']);
                $merged['list_columns'] = (int) $this->request->get('list_columns', $merged['list_columns']);
                $merged['list_show_cat'] = (bool) $this->checkbox('list_show_cat');
                $merged['list_show_excerpt'] = (bool) $this->checkbox('list_show_excerpt');
                $merged['list_show_badge'] = (bool) $this->checkbox('list_show_badge');
                $merged['list_show_meta_bar'] = (bool) $this->checkbox('list_show_meta_bar');
                $merged['meta_show_date'] = (bool) $this->checkbox('meta_show_date');
                $merged['meta_show_likes'] = (bool) $this->checkbox('meta_show_likes');
                $merged['meta_show_views'] = (bool) $this->checkbox('meta_show_views');
                $merged['meta_show_comments'] = (bool) $this->checkbox('meta_show_comments');
                $merged['meta_show_reading'] = (bool) $this->checkbox('meta_show_reading');
                $merged['pagination_mode'] = (string) $this->request->get('pagination_mode', $merged['pagination_mode']);
            }

            if ($section === 'post' || $section === 'all') {
                $merged['post_style'] = (string) $this->request->get('post_style', $merged['post_style']);
                $merged['post_tab_layout'] = (bool) $this->checkbox('post_tab_layout');
                $merged['video_logo'] = (string) $this->request->get('video_logo', '');
                $merged['show_breadcrumb'] = (bool) $this->checkbox('show_breadcrumb');
                $merged['top_show_date'] = (bool) $this->checkbox('top_show_date');
                $merged['top_show_cat'] = (bool) $this->checkbox('top_show_cat');
                $merged['top_show_views'] = (bool) $this->checkbox('top_show_views');
                $merged['top_show_likes'] = (bool) $this->checkbox('top_show_likes');
                $merged['top_show_reading'] = (bool) $this->checkbox('top_show_reading');
                $merged['top_show_comments'] = (bool) $this->checkbox('top_show_comments');
                $merged['show_top_media'] = (bool) $this->checkbox('show_top_media');
                $merged['show_sidebar_toc'] = (bool) $this->checkbox('show_sidebar_toc');
                $merged['copyright_text'] = (string) $this->request->get('copyright_text', '');
                $merged['show_bottom_tags'] = (bool) $this->checkbox('show_bottom_tags');
                $merged['show_bottom_author'] = (bool) $this->checkbox('show_bottom_author');
                $merged['btn_share'] = (bool) $this->checkbox('btn_share');
                $merged['btn_copy'] = (bool) $this->checkbox('btn_copy');
                $merged['btn_like'] = (bool) $this->checkbox('btn_like');
                $merged['show_prev_next'] = (bool) $this->checkbox('show_prev_next');
                $merged['related_count'] = (int) $this->request->get('related_count', $merged['related_count']);
            }
        }

        $clean = Db::sanitizeDisplaySettings($merged);
        Db::saveDisplaySettings($clean);
        Db::purgePageCache('display.settings');
        Db::log('display.settings', 'section:' . $section, '更新文章列表与内容页显示设置');

        if ($this->isAjaxRequest()) {
            $this->json(['ok' => true, 'settings' => $clean, 'message' => '显示设置已保存并刷新全站缓存。']);
        }
        $this->backTo('settings', '显示设置已保存并刷新全站缓存。', 'success', $tabQuery);
    }

    private function homepageSave(): void
    {
        if (!$this->request->isPost()) {
            $this->failOrJson('homepage', '仅支持 POST 请求。', 405);
        }

        $decoded = null;
        $raw = trim((string) $this->request->get('layout_json', ''));
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
        } else {
            $rawBody = @file_get_contents('php://input');
            if (is_string($rawBody) && trim($rawBody) !== '') {
                $body = json_decode($rawBody, true);
                if (is_array($body)) {
                    if (isset($body['blocks']) && is_array($body['blocks'])) {
                        $decoded = $body['blocks'];
                    } elseif (isset($body['layout_json']) && is_string($body['layout_json'])) {
                        $decoded = json_decode($body['layout_json'], true);
                    } else {
                        $decoded = $body;
                    }
                }
            }
        }

        if (!is_array($decoded)) {
            $this->failOrJson('homepage', '主页组件布局数据格式不正确。', 400);
        }

        $clean = Db::sanitizeHomeLayout($decoded);
        Db::saveHomeLayout($clean);
        Db::purgePageCache('homepage.save');
        Db::log('homepage.save', 'home_layout', '保存主页组件布局（共 ' . count($clean) . ' 个组件）');

        if ($this->isAjaxRequest()) {
            $this->json([
                'ok'      => true,
                'blocks'  => $clean,
                'count'   => count($clean),
                'message' => '主页布局已保存并刷新全站缓存。',
            ]);
        }
        $this->back('homepage', '主页布局已保存并刷新全站缓存。');
    }

    private function homepageReset(): void
    {
        if (!$this->request->isPost()) {
            $this->failOrJson('homepage', '仅支持 POST 请求。', 405);
        }

        $defaults = Db::defaultHomeLayout();
        Db::saveHomeLayout($defaults);
        Db::purgePageCache('homepage.reset');
        Db::log('homepage.reset', 'home_layout', '恢复默认主页组件布局');

        if ($this->isAjaxRequest()) {
            $this->json([
                'ok'      => true,
                'blocks'  => $defaults,
                'count'   => count($defaults),
                'message' => '已恢复默认主页布局并刷新全站缓存。',
            ]);
        }
        $this->back('homepage', '已恢复默认主页布局并刷新全站缓存。');
    }

    private function layoutWidth(): void
    {
        if (!$this->request->isPost()) {
            $this->json(['ok' => false, 'message' => '仅支持 POST 请求。'], 405);
        }
        $ratio = (int) $this->request->get('ratio', 0);
        if (!in_array($ratio, Db::WIDTH_RATIOS, true)) {
            $this->json(['ok' => false, 'message' => '无效的页面宽度比例。'], 400);
        }
        Db::saveSettings(['site_width_ratio' => (string) $ratio]);
        Db::purgePageCache('layout.width');
        Db::log('layout.width', 'site_width_ratio', $ratio . '%');
        $this->json(['ok' => true, 'ratio' => $ratio]);
    }

    /* ---------------------------------------------------------------------
     * 维护
     * ------------------------------------------------------------------- */

    private function backupCreate(): void
    {
        $result = Db::createBackup();
        if (empty($result['ok'])) {
            $this->fail('maintenance', (string) $result['message']);
        }
        Db::log('backup.create', (string) ($result['name'] ?? ''), '创建数据库备份');
        $this->back('maintenance', (string) $result['message']);
    }

    private function backupDelete(): void
    {
        $name = (string) $this->request->get('name', '');
        if (!Db::deleteBackup($name)) {
            $this->fail('maintenance', '备份不存在或无法删除。');
        }
        Db::log('backup.delete', $name, '删除数据库备份');
        $this->back('maintenance', '备份已删除。');
    }

    private function backupDownload(): void
    {
        $name = (string) $this->request->get('name', '');
        $path = Db::backupPath($name);
        if (!$path) {
            $this->fail('maintenance', '备份不存在。');
        }
        $content = (string) file_get_contents($path);
        $content = preg_replace('/^\s*<\?php\s+exit;\s*\?>\r?\n?/', '', $content, 1);
        $sqlName = preg_replace('/\.php$/', '.sql', basename($name));
        $this->response->setHeader('Content-Disposition', 'attachment; filename="' . $sqlName . '"');
        Db::log('backup.download', $name, '下载数据库备份');
        $this->response->throwContent($content, 'text/plain; charset=utf-8');
    }

    private function configExport(): void
    {
        $data = Db::exportConfig();
        $filename = 'wi-config-' . date('Ymd-His') . '.json';
        $this->response->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $this->response->throwContent(
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
            'application/json; charset=utf-8'
        );
    }

    private function configImport(): void
    {
        $json = '';
        $file = $_FILES['config_file'] ?? null;
        if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_uploaded_file($file['tmp_name'])) {
            if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
                $this->fail('maintenance', '配置文件不能超过 2MB。');
            }
            $json = (string) file_get_contents($file['tmp_name']);
        }
        if (trim($json) === '') {
            $json = (string) $this->request->get('config_json', '');
        }
        if (trim($json) === '') {
            $this->fail('maintenance', '请上传配置文件或粘贴 JSON 内容。');
        }
        if (strlen($json) > 2 * 1024 * 1024) {
            $this->fail('maintenance', '配置内容不能超过 2MB。');
        }

        $data = json_decode($json, true);
        if (!is_array($data)) {
            $this->fail('maintenance', '配置内容不是有效的 JSON。');
        }

        try {
            $counts = Db::importConfig($data);
        } catch (\Throwable $e) {
            $this->fail('maintenance', '导入失败：' . $e->getMessage());
        }

        Db::purgePageCache('config.import');
        Db::log('config.import', 'config', '导入配置：弹窗 ' . $counts['popups'] . '，菜单 ' . $counts['menus']);
        $this->back(
            'maintenance',
            '导入完成：弹窗 ' . $counts['popups'] . ' 个，菜单 ' . $counts['menus'] . ' 个，分类 ' . $counts['categories']
            . ' 个，设置 ' . $counts['settings'] . ' 项'
            . ($counts['categories_skipped'] > 0 ? '，跳过不存在的分类 ' . $counts['categories_skipped'] . ' 个' : '') . '。'
        );
    }

    private function opcacheReset(): void
    {
        if (!function_exists('opcache_reset')) {
            $this->fail('maintenance', '服务器未启用 OPcache。');
        }
        $ok = opcache_reset();
        Db::log('opcache.reset', 'opcache', $ok ? '重置成功' : '重置失败');
        $this->back('maintenance', $ok ? 'OPcache 已重置。' : 'OPcache 重置失败。');
    }
}

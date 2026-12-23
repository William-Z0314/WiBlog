<?php

namespace TypechoPlugin\WiAdmin\Actions;

use TypechoPlugin\WiAdmin\Action;
use TypechoPlugin\WiAdmin\Db;
use TypechoPlugin\WiAdmin\Services\AiSummaryService;
use TypechoPlugin\WiAdmin\Services\MediaUploadService;
use TypechoPlugin\WiAdmin\Services\NotifyService;
use TypechoPlugin\WiAdmin\Services\SeoPushService;
use TypechoPlugin\WiAdmin\Services\SeriesService;
use TypechoPlugin\WiAdmin\Services\ShortlinkService;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 运营与扩展管理动作委托：
 * shortlink-save, shortlink-delete, series-save, series-delete,
 * integrations-save, notify-test, seo-push-now, ai-generate,
 * media-paste-upload, cache-flush
 */
class OpsActions
{
    public static function handle(Action $action, string $do): void
    {
        switch ($do) {
            case 'shortlink-save':
                self::shortlinkSave($action);
                break;
            case 'shortlink-delete':
                self::shortlinkDelete($action);
                break;
            case 'series-save':
                self::seriesSave($action);
                break;
            case 'series-delete':
                self::seriesDelete($action);
                break;
            case 'integrations-save':
                self::integrationsSave($action);
                break;
            case 'notify-test':
                self::notifyTest($action);
                break;
            case 'seo-push-now':
                self::seoPushNow($action);
                break;
            case 'ai-generate':
                self::aiGenerate($action);
                break;
            case 'media-paste-upload':
                self::mediaPasteUpload($action);
                break;
            case 'cache-flush':
                self::cacheFlush($action);
                break;
            default:
                if ($action->isAjaxRequest()) {
                    $action->json(['ok' => false, 'message' => '未知扩展操作。'], 404);
                }
                $action->failTo('integrations', '未知扩展操作。');
        }
    }

    private static function shortlinkSave(Action $action): void
    {
        require_once dirname(__DIR__) . '/services/ShortlinkService.php';
        $req = $action->getRequest();
        $id = (int) $req->get('id', 0);
        $res = ShortlinkService::save([
            'slug'       => (string) $req->get('slug', ''),
            'target_url' => (string) $req->get('target_url', ''),
            'title'      => (string) $req->get('title', ''),
            'merchant'   => (string) $req->get('merchant', ''),
            'mode'       => (string) $req->get('mode', 'redirect'),
            'enabled'    => $req->get('enabled') ? 1 : 0,
        ], $id);

        if (!empty($res['ok'])) {
            Db::purgePageCache('shortlink.save');
        }
        if ($action->isAjaxRequest()) {
            $action->json($res, $res['ok'] ? 200 : 400);
        }
        if ($res['ok']) {
            $action->backTo('shortlinks', $res['message']);
        }
        $action->failTo('shortlinks', $res['message'], $id > 0 ? ('action=edit&id=' . $id) : 'action=new');
    }

    private static function shortlinkDelete(Action $action): void
    {
        require_once dirname(__DIR__) . '/services/ShortlinkService.php';
        $id = (int) $action->getRequest()->get('id', 0);
        $res = ShortlinkService::delete($id);

        if (!empty($res['ok'])) {
            Db::purgePageCache('shortlink.delete');
        }
        if ($action->isAjaxRequest()) {
            $action->json($res, $res['ok'] ? 200 : 400);
        }
        if ($res['ok']) {
            $action->backTo('shortlinks', $res['message']);
        }
        $action->failTo('shortlinks', $res['message']);
    }

    private static function seriesSave(Action $action): void
    {
        require_once dirname(__DIR__) . '/services/SeriesService.php';
        $req = $action->getRequest();
        $id = (int) $req->get('id', 0);
        $res = SeriesService::save([
            'name'        => (string) $req->get('name', ''),
            'slug'        => (string) $req->get('slug', ''),
            'description' => (string) $req->get('description', ''),
            'cover'       => (string) $req->get('cover', ''),
            'sort'        => (int) $req->get('sort', 0),
        ], $id);

        if (!empty($res['ok'])) {
            Db::purgePageCache('series.save');
        }
        if ($action->isAjaxRequest()) {
            $action->json($res, $res['ok'] ? 200 : 400);
        }
        if ($res['ok']) {
            $action->backTo('series', $res['message']);
        }
        $action->failTo('series', $res['message'], $id > 0 ? ('action=edit&id=' . $id) : 'action=new');
    }

    private static function seriesDelete(Action $action): void
    {
        require_once dirname(__DIR__) . '/services/SeriesService.php';
        $id = (int) $action->getRequest()->get('id', 0);
        $res = SeriesService::delete($id);

        if (!empty($res['ok'])) {
            Db::purgePageCache('series.delete');
        }
        if ($action->isAjaxRequest()) {
            $action->json($res, $res['ok'] ? 200 : 400);
        }
        if ($res['ok']) {
            $action->backTo('series', $res['message']);
        }
        $action->failTo('series', $res['message']);
    }

    /**
     * 按分区保存集成扩展设置（敏感凭据留空不覆盖，勾选清空才置空）
     */
    private static function integrationsSave(Action $action): void
    {
        $req = $action->getRequest();
        $section = strtolower(trim((string) $req->get('section', 'all')));
        $validSections = ['spam', 'notify', 'seo', 'ai', 'probe', 'media', 'reading', 'all'];
        if (!in_array($section, $validSections, true)) {
            $section = 'all';
        }
        $tabQuery = $section === 'all' ? '' : ('tab=' . $section);
        $toSave = [];

        if ($section === 'spam' || $section === 'all') {
            $toSave['spam_enabled'] = $req->get('spam_enabled') ? '1' : '0';
            $toSave['spam_honeypot'] = $req->get('spam_honeypot') ? '1' : '0';
            $toSave['spam_rate_limit_seconds'] = (string) max(0, min(3600, (int) $req->get('spam_rate_limit_seconds', 15)));
            $toSave['spam_min_length'] = (string) max(0, min(500, (int) $req->get('spam_min_length', 2)));
            $toSave['spam_max_links'] = (string) max(0, min(50, (int) $req->get('spam_max_links', 2)));
            $toSave['spam_blocked_words'] = trim((string) $req->get('spam_blocked_words', ''));
            $toSave['turnstile_enabled'] = $req->get('turnstile_enabled') ? '1' : '0';
            $toSave['turnstile_site_key'] = trim((string) $req->get('turnstile_site_key', ''));
            self::applySecretField($req, $toSave, 'turnstile_secret_key');

            // 可选的窗口频率上限（非 defaultSettings 键，单独持久化）
            if ($req->get('spam_rate_window_max') !== null) {
                Db::setSetting('spam_rate_window_max', (string) max(0, min(200, (int) $req->get('spam_rate_window_max', 0))));
            }
            if ($req->get('spam_rate_window_minutes') !== null) {
                Db::setSetting('spam_rate_window_minutes', (string) max(1, min(1440, (int) $req->get('spam_rate_window_minutes', 10))));
            }
        }

        if ($section === 'notify' || $section === 'all') {
            $secure = strtolower(trim((string) $req->get('smtp_secure', 'ssl')));
            if (!in_array($secure, ['ssl', 'tls', 'none'], true)) {
                $secure = 'ssl';
            }
            // 明确不包含 telegram
            $whType = strtolower(trim((string) $req->get('webhook_type', 'generic')));
            if (!in_array($whType, ['generic', 'wecom', 'feishu', 'bark', 'dingtalk', 'serverchan'], true)) {
                $whType = 'generic';
            }
            $toSave['notify_enabled'] = $req->get('notify_enabled') ? '1' : '0';
            $toSave['smtp_host'] = trim((string) $req->get('smtp_host', ''));
            $toSave['smtp_port'] = (string) max(1, min(65535, (int) $req->get('smtp_port', 465)));
            $toSave['smtp_secure'] = $secure;
            $toSave['smtp_user'] = trim((string) $req->get('smtp_user', ''));
            self::applySecretField($req, $toSave, 'smtp_pass');
            $toSave['smtp_from_email'] = trim((string) $req->get('smtp_from_email', ''));
            $toSave['smtp_from_name'] = trim((string) $req->get('smtp_from_name', ''));
            $toSave['notify_admin_email'] = trim((string) $req->get('notify_admin_email', ''));
            $toSave['notify_reply_user'] = $req->get('notify_reply_user') ? '1' : '0';
            $toSave['webhook_type'] = $whType;
            $toSave['webhook_url'] = trim((string) $req->get('webhook_url', ''));
            self::applySecretField($req, $toSave, 'webhook_secret');
        }

        if ($section === 'seo' || $section === 'all') {
            $endpoint = trim((string) $req->get('indexnow_endpoint', 'https://api.indexnow.org/indexnow'));
            if ($endpoint === '' || !preg_match('#^https?://#i', $endpoint)) {
                $endpoint = 'https://api.indexnow.org/indexnow';
            }
            $toSave['indexnow_enabled'] = $req->get('indexnow_enabled') ? '1' : '0';
            $toSave['indexnow_key'] = trim((string) $req->get('indexnow_key', ''));
            $toSave['indexnow_endpoint'] = $endpoint;
            $toSave['baidu_push_enabled'] = $req->get('baidu_push_enabled') ? '1' : '0';
            $toSave['baidu_push_site'] = trim((string) $req->get('baidu_push_site', ''));
            self::applySecretField($req, $toSave, 'baidu_push_token');
            $toSave['rss_sanitize'] = $req->get('rss_sanitize') ? '1' : '0';
            Db::cacheFlush('sitemap_');
        }

        if ($section === 'ai' || $section === 'all') {
            $provider = strtolower(trim((string) $req->get('ai_provider', 'deepseek')));
            if (!in_array($provider, ['deepseek', 'openai', 'custom'], true)) {
                $provider = 'deepseek';
            }
            $toSave['ai_enabled'] = $req->get('ai_enabled') ? '1' : '0';
            $toSave['ai_provider'] = $provider;
            $toSave['ai_api_base'] = trim((string) $req->get('ai_api_base', ''));
            self::applySecretField($req, $toSave, 'ai_api_key');
            $toSave['ai_model'] = trim((string) $req->get('ai_model', 'deepseek-chat'));
            $toSave['ai_auto_on_publish'] = $req->get('ai_auto_on_publish') ? '1' : '0';
            $toSave['ai_prompt'] = trim((string) $req->get('ai_prompt', ''));
        }

        if ($section === 'probe' || $section === 'all') {
            $sourceType = strtolower(trim((string) $req->get('probe_source_type', 'manual')));
            if (!in_array($sourceType, ['manual', 'nezha', 'nezha_v0', 'nezha_v1', 'komari', 'beszel', 'json'], true)) {
                $sourceType = 'manual';
            }
            $nodesJsonRaw = trim((string) $req->get('probe_nodes_json', '[]'));
            if ($nodesJsonRaw === '') {
                $nodesJsonRaw = '[]';
            }
            $decodedNodes = json_decode($nodesJsonRaw, true);
            if (!is_array($decodedNodes)) {
                if ($action->isAjaxRequest()) {
                    $action->json(['ok' => false, 'message' => '手动节点 JSON 格式不正确，请检查语法。'], 400);
                }
                $action->failTo('integrations', '手动节点 JSON 格式不正确，请检查语法。', 'tab=probe');
            }

            $toSave['probe_enabled'] = $req->get('probe_enabled') ? '1' : '0';
            $toSave['probe_source_type'] = $sourceType;
            $toSave['probe_api_url'] = trim((string) $req->get('probe_api_url', ''));
            self::applySecretField($req, $toSave, 'probe_api_token');
            $toSave['probe_nodes_json'] = $nodesJsonRaw;
            $toSave['probe_cache_ttl'] = (string) max(10, min(600, (int) $req->get('probe_cache_ttl', 30)));
            Db::cacheFlush('probe_');
        }

        if ($section === 'media' || $section === 'all') {
            $toSave['upload_webp_enabled'] = $req->get('upload_webp_enabled') ? '1' : '0';
            $toSave['upload_webp_quality'] = (string) max(40, min(98, (int) $req->get('upload_webp_quality', 82)));
            $maxWidth = max(0, min(4096, (int) $req->get('upload_max_width', 1920)));
            Db::setSetting('upload_max_width', (string) $maxWidth);
        }

        if ($section === 'reading' || $section === 'all') {
            $toSave['outdated_days'] = (string) max(0, min(3650, (int) $req->get('outdated_days', 180)));
            $toSave['auth_modal_register_enabled'] = $req->get('auth_modal_register_enabled') ? '1' : '0';
            $toSave['link_apply_enabled'] = $req->get('link_apply_enabled') ? '1' : '0';
        }

        if (!empty($toSave)) {
            Db::saveSettings($toSave);
        }

        Db::purgePageCache('integrations.save');
        Db::log('integrations.save', 'section:' . $section, '保存集成扩展配置');

        if ($action->isAjaxRequest()) {
            $action->json(['ok' => true, 'section' => $section, 'message' => '配置已保存。']);
        }
        $action->backTo('integrations', '集成扩展配置已保存。', 'success', $tabQuery);
    }

    private static function notifyTest(Action $action): void
    {
        require_once dirname(__DIR__) . '/services/NotifyService.php';
        $req = $action->getRequest();
        $channel = (string) $req->get('channel', 'email');
        $to = trim((string) $req->get('to', ''));
        $res = NotifyService::sendTest($channel, $to);

        if ($action->isAjaxRequest()) {
            $action->json($res, $res['ok'] ? 200 : 400);
        }
        $action->backTo('integrations', $res['message'], $res['ok'] ? 'success' : 'error', 'tab=notify');
    }

    private static function seoPushNow(Action $action): void
    {
        require_once dirname(__DIR__) . '/services/SeoPushService.php';
        $req = $action->getRequest();
        $mode = trim((string) $req->get('mode', 'custom'));
        $urls = [];

        if ($mode === 'latest') {
            $limit = max(1, min(30, (int) $req->get('limit', 10)));
            $urls = SeoPushService::latestPostUrls($limit);
        } else {
            $cid = (int) $req->get('cid', 0);
            if ($cid > 0) {
                $resolved = SeoPushService::resolvePostUrl($cid);
                if ($resolved !== '') {
                    $urls[] = $resolved;
                }
            }
            $rawUrls = trim((string) $req->get('urls', ''));
            if ($rawUrls !== '') {
                $lines = preg_split('/[\r\n]+/', $rawUrls) ?: [];
                foreach ($lines as $line) {
                    $line = trim((string) $line);
                    if ($line !== '') {
                        $urls[] = $line;
                    }
                }
            }
        }

        $res = SeoPushService::pushUrls($urls);
        Db::log('seo.push', 'manual', substr((string) $res['message'], 0, 240));

        if ($action->isAjaxRequest()) {
            $action->json($res, $res['ok'] ? 200 : 400);
        }
        $action->backTo('integrations', $res['message'], $res['ok'] ? 'success' : 'error', 'tab=seo');
    }

    private static function aiGenerate(Action $action): void
    {
        require_once dirname(__DIR__) . '/services/AiSummaryService.php';
        $req = $action->getRequest();
        $cid = max(0, (int) $req->get('cid', 0));
        $title = (string) $req->get('title', '');
        $content = (string) $req->get('content', '');

        $res = AiSummaryService::generateForPost($cid, $title, $content);
        if ($cid > 0 && !empty($res['ok'])) {
            Db::purgePageCache('ai.summary');
        }

        if ($action->isAjaxRequest()) {
            $action->json($res, $res['ok'] ? 200 : 400);
        }
        $action->backTo('integrations', $res['message'], $res['ok'] ? 'success' : 'error', 'tab=ai');
    }

    private static function mediaPasteUpload(Action $action): void
    {
        require_once dirname(__DIR__) . '/services/MediaUploadService.php';
        $res = MediaUploadService::handlePasteUpload($action);
        $action->json($res, $res['ok'] ? 200 : 400);
    }

    private static function cacheFlush(Action $action): void
    {
        $req = $action->getRequest();
        $prefix = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $req->get('prefix', ''));
        if ($prefix === '') {
            $res = Db::purgePageCache('manual.flush');
            $count = $res['total'];
            Db::log('cache.flush', 'all', '清理数据缓存 ' . $res['data_deleted'] . ' 个，页面缓存 ' . $res['page_deleted'] . ' 个');
            $msg = '已清理全站缓存：数据缓存 ' . $res['data_deleted'] . ' 个，页面缓存 ' . $res['page_deleted'] . ' 个。';
            if ($action->isAjaxRequest()) {
                $action->json(['ok' => true, 'deleted' => $count, 'data_deleted' => $res['data_deleted'], 'page_deleted' => $res['page_deleted'], 'message' => $msg]);
            }
        } else {
            $count = Db::cacheFlush((string) $prefix);
            Db::log('cache.flush', $prefix, '清理缓存文件 ' . $count . ' 个');
            $msg = '已清理前缀 ' . $prefix . ' 缓存，共删除 ' . $count . ' 个缓存文件。';
            if ($action->isAjaxRequest()) {
                $action->json(['ok' => true, 'deleted' => $count, 'message' => $msg]);
            }
        }
        $from = (string) $req->get('from', 'integrations');
        if ($from === 'maintenance') {
            $action->backTo('maintenance', $msg);
        }
        $action->backTo('integrations', $msg, 'success', 'tab=reading');
    }

    /**
     * 敏感凭据留空不覆盖策略：
     * - 勾选 <key>_clear=1 则显式清空
     * - 提交非空新值则覆盖
     * - 留空则保持数据库原值不变
     *
     * @param mixed  $req
     * @param array  $toSave
     * @param string $key
     */
    private static function applySecretField($req, array &$toSave, string $key): void
    {
        if ($req->get($key . '_clear')) {
            $toSave[$key] = '';
            return;
        }
        $val = trim((string) $req->get($key, ''));
        if ($val !== '') {
            $toSave[$key] = $val;
        }
    }
}

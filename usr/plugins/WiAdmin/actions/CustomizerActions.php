<?php

namespace TypechoPlugin\WiAdmin\Actions;

use TypechoPlugin\WiAdmin\Action;
use TypechoPlugin\WiAdmin\Db;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 可视化自定义器管理动作处理器
 *
 * 负责：customizer-save-draft, customizer-publish, customizer-discard-draft
 * 严格兼容 PHP 7.4。
 */
class CustomizerActions
{
    public static function handle(Action $action, string $do): void
    {
        if (!$action->getRequest()->isPost()) {
            $action->json(['ok' => false, 'message' => '仅支持 POST 请求。'], 405);
        }

        $uid = (int) $action->getUser()->uid;

        switch ($do) {
            case 'customizer-save-draft':
                self::saveDraft($action, $uid);
                return;
            case 'customizer-publish':
                self::publish($action, $uid);
                return;
            case 'customizer-discard-draft':
                self::discardDraft($action);
                return;
            default:
                $action->json(['ok' => false, 'message' => '未知自定义器操作。'], 404);
        }
    }

    private static function saveDraft(Action $action, int $uid): void
    {
        $payload = self::readPayload($action);
        if (!is_array($payload)) {
            $action->json(['ok' => false, 'message' => '草稿数据格式无效。'], 400);
        }

        $meta = Db::saveCustomizerDraft($payload, $uid);
        $action->json([
            'ok'            => true,
            'updated'       => (int) ($meta['updated'] ?? time()),
            'preview_token' => Db::previewToken($uid),
            'has_draft'     => true,
            'message'       => '草稿已保存（仅管理员预览可见，不影响线上访客）。',
        ]);
    }

    private static function publish(Action $action, int $uid): void
    {
        $payload = self::readPayload($action);
        $res = Db::publishCustomizerDraft($payload, $uid);
        Db::purgePageCache('customizer.publish');
        Db::log(
            'customizer.publish',
            'customizer',
            '发布可视化自定义配置（首页 ' . (int) ($res['home_count'] ?? 0) . ' 块，侧栏 ' . (int) ($res['sidebar_count'] ?? 0) . ' 块）'
        );

        $action->json([
            'ok'              => true,
            'home_layout'     => $res['home_layout'] ?? Db::homeLayout(true),
            'sidebar_widgets' => $res['sidebar_widgets'] ?? Db::sidebarWidgets(true),
            'has_draft'       => false,
            'message'         => '配置已正式发布并刷新全站缓存。',
        ]);
    }

    private static function discardDraft(Action $action): void
    {
        Db::discardCustomizerDraft();
        Db::log('customizer.discard', 'customizer', '丢弃未发布自定义器草稿');

        $action->json([
            'ok'              => true,
            'home_layout'     => Db::homeLayout(true),
            'sidebar_widgets' => Db::sidebarWidgets(true),
            'has_draft'       => false,
            'message'         => '已丢弃未发布草稿，恢复为线上已发布版本。',
        ]);
    }

    private static function readPayload(Action $action): ?array
    {
        $request = $action->getRequest();
        $rawParam = trim((string) $request->get('payload_json', ''));
        if ($rawParam !== '') {
            $dec = json_decode($rawParam, true);
            return is_array($dec) ? $dec : null;
        }
        $rawBody = @file_get_contents('php://input');
        if (is_string($rawBody) && trim($rawBody) !== '') {
            $dec = json_decode($rawBody, true);
            if (is_array($dec)) {
                return $dec;
            }
        }
        // 兼容表单字段直接提交
        $out = [];
        foreach (['home_layout', 'sidebar_widgets', 'identity'] as $jsonKey) {
            $v = $request->get($jsonKey, null);
            if (is_string($v) && trim($v) !== '') {
                $dec = json_decode($v, true);
                if (is_array($dec)) {
                    $out[$jsonKey] = $dec;
                }
            }
        }
        $css = $request->get('custom_css', null);
        if ($css !== null) {
            $out['custom_css'] = (string) $css;
        }
        return !empty($out) ? $out : null;
    }
}

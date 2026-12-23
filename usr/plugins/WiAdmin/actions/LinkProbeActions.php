<?php

namespace TypechoPlugin\WiAdmin\Actions;

use TypechoPlugin\WiAdmin\Action;
use TypechoPlugin\WiAdmin\Db;
use TypechoPlugin\WiAdmin\Services\LinkService;
use TypechoPlugin\WiAdmin\Services\ProbeService;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

require_once __DIR__ . '/../services/LinkService.php';
require_once __DIR__ . '/../services/ProbeService.php';

/**
 * 友链管理与公开探针动作处理器（#14 / #15）
 * 严格兼容 PHP 7.4
 */
class LinkProbeActions
{
    /**
     * 管理员动作：link-save / link-delete / link-approve / link-check
     */
    public static function handle(Action $action, string $do): void
    {
        $req = $action->getRequest();

        switch ($do) {
            case 'link-save':
                $id = (int) $req->get('id', 0);
                $res = LinkService::saveLink([
                    'name'        => (string) $req->get('name', ''),
                    'url'         => (string) $req->get('url', ''),
                    'avatar'      => (string) $req->get('avatar', ''),
                    'description' => (string) $req->get('description', ''),
                    'group_name'  => (string) $req->get('group_name', '默认'),
                    'sort'        => (int) $req->get('sort', 0),
                    'status'      => (string) $req->get('status', 'approved'),
                ], $id);

                if (empty($res['ok'])) {
                    if ($action->isAjaxRequest()) {
                        $action->json($res, 400);
                    }
                    $action->failTo('links', (string) ($res['message'] ?? '保存失败。'));
                }

                Db::purgePageCache('link.save');
                Db::log($id > 0 ? 'link.update' : 'link.create', 'link:' . (int) $res['id'], (string) ($res['name'] ?? ''));
                $msg = $id > 0 ? '友链已更新。' : '友链已添加。';
                if ($action->isAjaxRequest()) {
                    $action->json(['ok' => true, 'id' => (int) $res['id'], 'message' => $msg]);
                }
                $action->backTo('links', $msg);
                break;

            case 'link-delete':
                $id = (int) $req->get('id', 0);
                $res = LinkService::deleteLink($id);
                if (empty($res['ok'])) {
                    if ($action->isAjaxRequest()) {
                        $action->json($res, 404);
                    }
                    $action->failTo('links', (string) ($res['message'] ?? '删除失败。'));
                }
                Db::purgePageCache('link.delete');
                Db::log('link.delete', 'link:' . $id, (string) ($res['name'] ?? ''));
                if ($action->isAjaxRequest()) {
                    $action->json(['ok' => true, 'id' => $id, 'message' => '友链已删除。']);
                }
                $action->backTo('links', '友链已删除。');
                break;

            case 'link-approve':
                $id = (int) $req->get('id', 0);
                $status = (string) $req->get('status', 'approved');
                if (!in_array($status, LinkService::STATUSES, true)) {
                    $status = 'approved';
                }
                $res = LinkService::updateStatus($id, $status);
                if (empty($res['ok'])) {
                    if ($action->isAjaxRequest()) {
                        $action->json($res, 400);
                    }
                    $action->failTo('links', (string) ($res['message'] ?? '状态更新失败。'));
                }
                $labelMap = ['approved' => '通过审核', 'rejected' => '已拒绝', 'pending' => '置为待审'];
                $label = $labelMap[$status] ?? $status;
                Db::purgePageCache('link.status');
                Db::log('link.status', 'link:' . $id, ((string) ($res['name'] ?? '')) . ' → ' . $label);
                if ($action->isAjaxRequest()) {
                    $action->json(['ok' => true, 'id' => $id, 'status' => $status, 'message' => '状态已更新为：' . $label]);
                }
                $action->backTo('links', '友链状态已更新为：' . $label);
                break;

            case 'link-check':
                $singleId = (int) $req->get('id', 0);
                if ($singleId > 0) {
                    $res = LinkService::checkOne($singleId);
                    if (empty($res['ok'])) {
                        if ($action->isAjaxRequest()) {
                            $action->json($res, 404);
                        }
                        $action->failTo('links', (string) ($res['message'] ?? '巡检失败。'));
                    }
                    $code = (int) $res['http_status'];
                    $codeText = $code > 0 ? ('HTTP ' . $code) : '连接超时/异常';
                    Db::log('link.check', 'link:' . $singleId, $res['name'] . ' => ' . $codeText);
                    $msg = '巡检完成：' . $res['name'] . '（' . $codeText . '，' . (int) $res['elapsed_ms'] . 'ms）';
                    if ($action->isAjaxRequest()) {
                        $res['message'] = $msg;
                        $action->json($res);
                    }
                    $action->backTo('links', $msg, !empty($res['alive']) ? 'success' : 'notice');
                }

                $scope = (string) $req->get('status', 'approved');
                $statusFilter = in_array($scope, LinkService::STATUSES, true) ? $scope : null;
                $ids = array_filter(array_map('intval', $req->getArray('ids')));
                $batch = LinkService::checkBatch($ids, $statusFilter);
                $msg = '死链巡检完成：共检测 ' . (int) $batch['total'] . ' 条，正常 '
                    . (int) $batch['alive'] . ' 条，异常 ' . (int) $batch['dead'] . ' 条。';
                Db::log('link.check', 'batch', $msg);
                if ($action->isAjaxRequest()) {
                    $batch['message'] = $msg;
                    $action->json($batch);
                }
                $action->backTo('links', $msg, ((int) $batch['dead'] > 0) ? 'notice' : 'success');
                break;

            default:
                if ($action->isAjaxRequest()) {
                    $action->json(['ok' => false, 'message' => '未知友链动作。'], 404);
                }
                $action->failTo('links', '未知友链动作。');
        }
    }

    /**
     * 公开前台动作：link-apply / probe-data
     */
    public static function handlePublic(Action $action, string $do): void
    {
        $req = $action->getRequest();

        if ($do === 'link-apply') {
            if (!$req->isPost()) {
                $action->json(['ok' => false, 'message' => '仅支持 POST 请求。'], 405);
            }
            if ((string) Db::setting('link_apply_enabled', '1') !== '1') {
                $action->json(['ok' => false, 'message' => '友链自助申请当前已关闭。'], 403);
            }
            // 蜜罐反机器人校验
            $hp = trim((string) $req->get('website_hp', ''));
            $hpAlt = trim((string) $req->get('hp', ''));
            if ($hp !== '' || $hpAlt !== '') {
                $action->json(['ok' => false, 'message' => '提交验证失败。'], 400);
            }
            // 同 IP 限频（600 秒内 1 次）
            if (!$action->checkRateLimit('link_apply', 600)) {
                $action->json(['ok' => false, 'message' => '提交过于频繁，请 10 分钟后再试。'], 429);
            }

            $res = LinkService::submitApplication([
                'name'        => (string) $req->get('name', ''),
                'url'         => (string) $req->get('url', ''),
                'avatar'      => (string) $req->get('avatar', ''),
                'description' => (string) $req->get('description', ''),
                'group_name'  => (string) $req->get('group_name', '默认'),
            ]);

            if (empty($res['ok'])) {
                $action->json($res, 400);
            }

            Db::log('link.apply', 'link:' . (int) $res['id'], $res['name'] . ' (' . $res['url'] . ')', 0, 'guest');
            $action->json([
                'ok'      => true,
                'id'      => (int) $res['id'],
                'message' => (string) $res['message'],
            ]);
        }

        if ($do === 'probe-data') {
            $wantForce = (string) $req->get('force', '') === '1';
            $isAdmin = false;
            try {
                $isAdmin = (bool) $action->getUser()->pass('administrator', true);
            } catch (\Throwable $e) {
                $isAdmin = false;
            }
            $data = ProbeService::getPublicData($wantForce && $isAdmin);
            $action->json($data);
        }

        $action->json(['ok' => false, 'message' => '未知公开动作。'], 404);
    }
}

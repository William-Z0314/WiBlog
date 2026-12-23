<?php

namespace TypechoPlugin\WiAdmin\Actions;

use TypechoPlugin\WiAdmin\Action;
use TypechoPlugin\WiAdmin\Db;
use TypechoPlugin\WiAdmin\Services\CouponService;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

require_once dirname(__DIR__) . '/services/CouponService.php';

/**
 * 优惠码管理动作处理器（委托自 Action.php）
 *
 * 负责：coupon-save（含 op=migrate 从旧主题配置一键迁移）、coupon-delete、coupon-toggle。
 */
class CouponActions
{
    public static function handle(Action $action, string $do): void
    {
        switch ($do) {
            case 'coupon-save':
                self::handleSaveOrMigrate($action);
                return;
            case 'coupon-delete':
                self::handleDelete($action);
                return;
            case 'coupon-toggle':
                self::handleToggle($action);
                return;
            default:
                if ($action->isAjaxRequest()) {
                    $action->json(['ok' => false, 'message' => '未知优惠码操作。'], 404);
                }
                $action->failTo('coupons', '未知优惠码操作。');
        }
    }

    private static function handleSaveOrMigrate(Action $action): void
    {
        $req = $action->getRequest();
        $op = trim((string) $req->get('op', ''));

        if ($op === 'migrate') {
            $res = CouponService::migrateFromTheme();
            if (!empty($res['ok'])) {
                Db::purgePageCache('coupon.migrate');
            }
            if ($action->isAjaxRequest()) {
                $action->json($res, $res['ok'] ? 200 : 400);
            }
            $action->backTo('coupons', $res['message'], $res['ok'] ? 'success' : 'notice');
        }

        $id = (int) $req->get('id', 0);
        $input = [
            'merchant'       => (string) $req->get('merchant', ''),
            'title'          => (string) $req->get('title', ''),
            'code'           => (string) $req->get('code', ''),
            'discount_label' => (string) $req->get('discount_label', ''),
            'description'    => (string) $req->get('description', ''),
            'aff_url'        => (string) $req->get('aff_url', ''),
            'badge'          => (string) $req->get('badge', ''),
            'expires_at'     => (string) $req->get('expires_at', ''),
            'sort'           => (int) $req->get('sort', 0),
            'enabled'        => $req->get('enabled') ? 1 : 0,
        ];

        $res = CouponService::save($input, $id);
        if (!empty($res['ok'])) {
            Db::purgePageCache('coupon.save');
        }
        if ($action->isAjaxRequest()) {
            $action->json($res, $res['ok'] ? 200 : 400);
        }
        if (!$res['ok']) {
            $extra = $id > 0 ? ('action=edit&id=' . $id) : 'action=new';
            $action->failTo('coupons', $res['message'], $extra);
        }
        $action->backTo('coupons', $res['message']);
    }

    private static function handleDelete(Action $action): void
    {
        $id = (int) $action->getRequest()->get('id', 0);
        $res = CouponService::delete($id);
        if (!empty($res['ok'])) {
            Db::purgePageCache('coupon.delete');
        }

        if ($action->isAjaxRequest()) {
            $action->json($res, $res['ok'] ? 200 : 404);
        }
        if (!$res['ok']) {
            $action->failTo('coupons', $res['message']);
        }
        $action->backTo('coupons', $res['message']);
    }

    private static function handleToggle(Action $action): void
    {
        $id = (int) $action->getRequest()->get('id', 0);
        $res = CouponService::toggle($id);
        if (!empty($res['ok'])) {
            Db::purgePageCache('coupon.toggle');
        }

        if ($action->isAjaxRequest()) {
            $action->json($res, $res['ok'] ? 200 : 404);
        }
        if (!$res['ok']) {
            $action->failTo('coupons', $res['message']);
        }
        $action->backTo('coupons', $res['message']);
    }
}

<?php

namespace TypechoPlugin\WiAdmin\Actions;

use Typecho\Db as TypechoDb;
use TypechoPlugin\WiAdmin\Action;
use TypechoPlugin\WiAdmin\Db;
use TypechoPlugin\WiAdmin\Services\LotteryService;
use TypechoPlugin\WiAdmin\Services\MailCenterService;
use TypechoPlugin\WiAdmin\Services\ReadingStatsService;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

require_once dirname(__DIR__) . '/services/ReadingStatsService.php';
require_once dirname(__DIR__) . '/services/MailCenterService.php';
require_once dirname(__DIR__) . '/services/LotteryService.php';

/**
 * WiBlog 扩展动作处理器
 *
 * 公开动作：reading-heartbeat、lottery-join、van-barrage
 * 管理员动作：reading-update-views、mail-send-bulk、lottery-save、lottery-delete、lottery-draw
 * 严格兼容 PHP 7.4。
 */
class ExtensionActions
{
    public static function handlePublic(Action $action, string $do): void
    {
        switch ($do) {
            case 'reading-heartbeat':
                self::readingHeartbeat($action);
                return;
            case 'lottery-join':
                self::lotteryJoin($action);
                return;
            case 'van-barrage':
                self::vanBarrage($action);
                return;
            default:
                $action->json(['ok' => false, 'message' => '未知公开动作。'], 404);
        }
    }

    public static function handle(Action $action, string $do): void
    {
        switch ($do) {
            case 'reading-update-views':
                self::readingUpdateViews($action);
                return;
            case 'mail-send-bulk':
                self::mailSendBulk($action);
                return;
            case 'lottery-save':
                self::lotterySave($action);
                return;
            case 'lottery-delete':
                self::lotteryDelete($action);
                return;
            case 'lottery-draw':
                self::lotteryDraw($action);
                return;
            default:
                $action->json(['ok' => false, 'message' => '未知管理动作。'], 404);
        }
    }

    private static function readBodyData(Action $action): array
    {
        $req = $action->getRequest();
        $raw = @file_get_contents('php://input');
        if (is_string($raw) && trim($raw) !== '') {
            $first = substr(ltrim($raw), 0, 1);
            if ($first === '{') {
                $dec = json_decode($raw, true);
                if (is_array($dec)) {
                    return $dec;
                }
            }
        }
        return [
            'cid'        => $req->get('cid', 0),
            'record_id'  => $req->get('record_id', 0),
            'duration'   => $req->get('duration', 0),
            'lottery_id' => $req->get('lottery_id', 0),
            'type'       => $req->get('type', 'like'),
        ];
    }

    /**
     * POST /action/wiadmin?do=reading-heartbeat
     */
    private static function readingHeartbeat(Action $action): void
    {
        $req = $action->getRequest();
        if (!$req->isPost()) {
            $action->json(['ok' => false, 'message' => '仅支持 POST 请求。'], 405);
        }

        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        if ($ua !== '' && preg_match('/bot|crawl|spider|slurp|mediapartners|facebookexternalhit|lighthouse|headlesschrome/i', $ua)) {
            $action->json(['ok' => true, 'record_id' => 0, 'duration' => 0, 'skipped' => true]);
        }

        $body = self::readBodyData($action);
        $cid = (int) ($body['cid'] ?? 0);
        $recordId = (int) ($body['record_id'] ?? 0);
        $duration = (int) ($body['duration'] ?? 0);

        $user = $action->getUser();
        $uid = $user->hasLogin() ? (int) $user->uid : 0;
        $userName = $user->hasLogin() ? (string) ($user->screenName ?: $user->name) : '访客';
        $ip = (string) $req->getIp();

        $res = ReadingStatsService::heartbeat($cid, $recordId, $duration, $uid, $userName, $ip, $ua);
        $action->json($res, !empty($res['ok']) ? 200 : 400);
    }

    /**
     * POST /action/wiadmin?do=lottery-join
     */
    private static function lotteryJoin(Action $action): void
    {
        $req = $action->getRequest();
        if (!$req->isPost()) {
            $action->json(['ok' => false, 'message' => '仅支持 POST 请求。'], 405);
        }
        if (!$action->checkRateLimit('lottery_join', 3)) {
            $action->json(['ok' => false, 'message' => '操作过于频繁，请稍后再试。'], 429);
        }

        $body = self::readBodyData($action);
        $lotteryId = (int) ($body['lottery_id'] ?? $req->get('lottery_id', 0));
        $type = (string) ($body['type'] ?? $req->get('type', 'like'));
        if ($type !== 'like') {
            $type = 'like';
        }

        $user = $action->getUser();
        $uid = $user->hasLogin() ? (int) $user->uid : 0;
        $userName = $user->hasLogin() ? (string) ($user->screenName ?: $user->name) : '访客';
        $ip = (string) $req->getIp();

        $res = LotteryService::join($lotteryId, $uid, $userName, $ip, $type);
        $action->json($res, !empty($res['ok']) ? 200 : 400);
    }

    /**
     * GET /action/wiadmin?do=van-barrage
     * 优先取 WiShop 近期已支付订单（脱敏），否则降级取近期评论动态，带 180s 缓存
     */
    private static function vanBarrage(Action $action): void
    {
        $tOpts = Db::themeOptions();
        $ve = isset($tOpts['van_enhance']) && is_array($tOpts['van_enhance']) ? $tOpts['van_enhance'] : [];
        if (empty($ve['barrage_on'])) {
            $action->json(['ok' => true, 'items' => []]);
        }

        $cacheKey = 'van_barrage_items';
        $cached = Db::cacheGet($cacheKey);
        if (is_array($cached)) {
            $action->getResponse()->setHeader('Cache-Control', 'public, max-age=180');
            $action->getResponse()->throwJson(['ok' => true, 'items' => $cached]);
        }

        $items = [];
        $db = $action->getDb();
        $siteUrl = rtrim((string) $action->getOptions()->siteUrl, '/');

        // 1. 若 WiShop 已激活，优先取近期成交订单
        if (class_exists('\\TypechoPlugin\\WiShop\\Db') && \TypechoPlugin\WiShop\Db::isEnabled()) {
            try {
                $p = $db->getPrefix();
                $rows = $db->fetchAll($db->query(
                    "SELECT o.cid, o.uid, o.order_type, o.pay_price, o.pay_time, c.title AS post_title, u.screenName AS uname "
                    . "FROM `{$p}wi_shop_orders` o "
                    . "LEFT JOIN `{$p}contents` c ON o.cid = c.cid "
                    . "LEFT JOIN `{$p}users` u ON o.uid = u.uid "
                    . "WHERE o.pay_status = 1 ORDER BY o.id DESC LIMIT 20"
                )) ?: [];
                foreach ($rows as $r) {
                    $name = self::maskName((string) ($r['uname'] ?? '访客'));
                    $price = number_format((float) ($r['pay_price'] ?? 0), 2);
                    $otype = (int) ($r['order_type'] ?? 1);
                    if ($otype === 3) {
                        $text = $name . ' 开通了 VIP 会员';
                        $url = $siteUrl . '/vip-prices';
                    } elseif ($otype === 2) {
                        $text = $name . ' 充值了站内余额';
                        $url = $siteUrl . '/user/coin';
                    } else {
                        $pTitle = mb_substr((string) ($r['post_title'] ?? '精选资源'), 0, 24, 'UTF-8');
                        $text = $name . ' ¥' . $price . ' 购买了《' . $pTitle . '》';
                        $url = $siteUrl . '/archives/' . (int) ($r['cid'] ?? 0) . '/';
                    }
                    $items[] = [
                        'avatar_char' => mb_substr($name, 0, 1, 'UTF-8'),
                        'text'        => $text,
                        'url'         => $url,
                        'time'        => (int) ($r['pay_time'] ?? time()),
                    ];
                }
            } catch (\Throwable $e) {
                // 降级取评论动态
            }
        }

        // 2. 降级：取最近 20 条已审核评论动态
        if (empty($items)) {
            $rows = $db->fetchAll(
                $db->select('cm.author', 'cm.cid', 'cm.created', 'c.title')
                    ->from('table.comments AS cm')
                    ->join('table.contents AS c', 'cm.cid = c.cid')
                    ->where('cm.status = ?', 'approved')
                    ->where('cm.type = ?', 'comment')
                    ->where('c.status = ?', 'publish')
                    ->order('cm.coid', TypechoDb::SORT_DESC)
                    ->limit(20)
            ) ?: [];
            foreach ($rows as $r) {
                $name = self::maskName((string) ($r['author'] ?? '访客'));
                $title = mb_substr((string) ($r['title'] ?? ''), 0, 24, 'UTF-8');
                $items[] = [
                    'avatar_char' => mb_substr($name, 0, 1, 'UTF-8'),
                    'text'        => $name . ' 评论了《' . $title . '》',
                    'url'         => $siteUrl . '/archives/' . (int) $r['cid'] . '/',
                    'time'        => (int) ($r['created'] ?? time()),
                ];
            }
        }

        Db::cacheSet($cacheKey, $items, 180);
        $action->getResponse()->setHeader('Cache-Control', 'public, max-age=180');
        $action->getResponse()->throwJson(['ok' => true, 'items' => $items]);
    }

    private static function maskName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return '访客';
        }
        $len = mb_strlen($name, 'UTF-8');
        if ($len <= 1) {
            return $name . '*';
        }
        if ($len === 2) {
            return mb_substr($name, 0, 1, 'UTF-8') . '*';
        }
        return mb_substr($name, 0, 1, 'UTF-8') . str_repeat('*', min(3, $len - 2)) . mb_substr($name, -1, 1, 'UTF-8');
    }

    /**
     * POST /action/wiadmin?do=reading-update-views
     */
    private static function readingUpdateViews(Action $action): void
    {
        $req = $action->getRequest();
        if (!$req->isPost()) {
            $action->json(['ok' => false, 'message' => '仅支持 POST 请求。'], 405);
        }
        $cid = (int) $req->get('cid', 0);
        $views = (int) $req->get('views', 0);
        $res = ReadingStatsService::updatePostViews($cid, $views);
        if ($action->isAjaxRequest()) {
            $action->json($res, !empty($res['ok']) ? 200 : 400);
        }
        if (!empty($res['ok'])) {
            $action->backTo('reading-stats', $res['message']);
        }
        $action->failTo('reading-stats', $res['message']);
    }

    /**
     * POST /action/wiadmin?do=mail-send-bulk
     */
    private static function mailSendBulk(Action $action): void
    {
        $req = $action->getRequest();
        if (!$req->isPost()) {
            $action->json(['ok' => false, 'message' => '仅支持 POST 请求。'], 405);
        }
        $mode = trim((string) $req->get('mode', 'single'));
        $recipient = (string) $req->get('recipient', '');
        $group = (string) $req->get('group', '');
        $subject = (string) $req->get('subject', '');
        $bodyHtml = (string) $req->get('body_html', '');
        $senderId = (int) $action->getUser()->uid;

        $res = MailCenterService::sendBulk($mode, $recipient, $group, $subject, $bodyHtml, $senderId);
        if ($action->isAjaxRequest()) {
            $action->json($res, !empty($res['ok']) ? 200 : 400);
        }
        if (!empty($res['ok'])) {
            $action->backTo('mail-center', $res['message']);
        }
        $action->failTo('mail-center', $res['message']);
    }

    /**
     * POST /action/wiadmin?do=lottery-save
     */
    private static function lotterySave(Action $action): void
    {
        $req = $action->getRequest();
        if (!$req->isPost()) {
            $action->json(['ok' => false, 'message' => '仅支持 POST 请求。'], 405);
        }
        $res = LotteryService::save([
            'id'               => $req->get('id', 0),
            'title'            => $req->get('title', ''),
            'description'      => $req->get('description', ''),
            'cid'              => $req->get('cid', 0),
            'prize_name'       => $req->get('prize_name', ''),
            'prize_count'      => $req->get('prize_count', 1),
            'participate_mode' => $req->get('participate_mode', 'both'),
            'end_time'         => $req->get('end_time', ''),
            'status'           => $req->get('status', 'active'),
        ]);
        if ($action->isAjaxRequest()) {
            $action->json($res, !empty($res['ok']) ? 200 : 400);
        }
        if (!empty($res['ok'])) {
            $action->backTo('lottery', $res['message']);
        }
        $action->failTo('lottery', $res['message']);
    }

    /**
     * POST /action/wiadmin?do=lottery-delete
     */
    private static function lotteryDelete(Action $action): void
    {
        $req = $action->getRequest();
        if (!$req->isPost()) {
            $action->json(['ok' => false, 'message' => '仅支持 POST 请求。'], 405);
        }
        $id = (int) $req->get('id', 0);
        $ok = LotteryService::delete($id);
        $msg = $ok ? '抽奖活动已删除。' : '删除失败，活动不存在。';
        if ($action->isAjaxRequest()) {
            $action->json(['ok' => $ok, 'message' => $msg], $ok ? 200 : 400);
        }
        if ($ok) {
            $action->backTo('lottery', $msg);
        }
        $action->failTo('lottery', $msg);
    }

    /**
     * POST /action/wiadmin?do=lottery-draw
     */
    private static function lotteryDraw(Action $action): void
    {
        $req = $action->getRequest();
        if (!$req->isPost()) {
            $action->json(['ok' => false, 'message' => '仅支持 POST 请求。'], 405);
        }
        $id = (int) $req->get('id', 0);
        $res = LotteryService::draw($id);
        if ($action->isAjaxRequest()) {
            $action->json($res, !empty($res['ok']) ? 200 : 400);
        }
        if (!empty($res['ok'])) {
            $action->backTo('lottery', $res['message'], 'success', 'view=' . $id);
        }
        $action->failTo('lottery', $res['message'], 'view=' . $id);
    }
}

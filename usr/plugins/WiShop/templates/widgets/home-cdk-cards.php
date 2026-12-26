<?php
/**
 * WiShop Home Widget 10: CDK / Coupon Cards Showcase (home-cdk-cards.php)
 *
 * Real-time status validation against wi_shop_cdks + dashed one-click copy button.
 * Responsive 2 / 3 / 5 columns. Strictly PHP 7.4 compatible, full XSS escaping.
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

use TypechoPlugin\WiShop\Db;
use TypechoPlugin\WiShop\Services\CdkService;

$__d = (isset($data) && is_array($data)) ? $data : [];
$__e = static function ($v): string {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
};

$cfg = isset($__d['cfg']) && is_array($__d['cfg'])
    ? $__d['cfg']
    : (isset($cfg) && is_array($cfg) ? $cfg : []);

$title = trim((string) ($cfg['title'] ?? ($__d['title'] ?? '优惠码领取')));
$desc = trim((string) ($cfg['desc'] ?? ($__d['desc'] ?? '复制卡密前往个人中心即可免费兑换余额或 VIP 会员')));
$coinName = (string) ($__d['coin_name'] ?? (class_exists(Db::class) ? Db::setting('shop_coin_name', '金币') : '金币'));

$items = isset($__d['items']) && is_array($__d['items']) ? $__d['items'] : [];
if (empty($items)) {
    $rawData = trim((string) ($cfg['cdk_data'] ?? ($__d['cdk_data'] ?? '')));
    $lines = $rawData !== '' ? preg_split('/\r\n|\r|\n/', $rawData) : [];
    $now = time();
    $typeNames = [
        1 => $coinName . '充值卡',
        2 => 'VIP 兑换卡',
        3 => '注册邀请码',
        4 => '折扣优惠码',
    ];

    foreach ($lines as $line) {
        $code = trim((string) $line);
        if ($code === '') {
            continue;
        }
        $row = class_exists(CdkService::class) ? CdkService::getByCode($code) : null;
        $valid = false;
        $label = '已被领取使用';
        $sub = '已失效或已兑换';
        if (is_array($row) && (int) ($row['status'] ?? -1) === 0 && ((int) ($row['expiry_time'] ?? 0) === 0 || (int) $row['expiry_time'] > $now)) {
            $valid = true;
            $t = (int) ($row['type'] ?? 1);
            $label = $typeNames[$t] ?? '卡密优惠码';
            if ($t === 1 && (float) ($row['amount'] ?? 0) > 0) {
                $amt = rtrim(rtrim(number_format((float) $row['amount'], 2, '.', ''), '0'), '.');
                $sub = '可兑换 ' . $amt . ' ' . $coinName;
            } elseif ($t === 2) {
                $days = (int) ($row['info'] ?? 0);
                $sub = $days >= 9999 ? '可兑换永久 VIP' : ($days > 0 ? ('可兑换 ' . $days . ' 天 VIP') : 'VIP 会员卡');
            } elseif ($t === 4) {
                $sub = '下单结算抵扣';
            } else {
                $sub = '点击复制使用';
            }
        }
        $items[] = [
            'code'  => $code,
            'valid' => $valid,
            'label' => $label,
            'sub'   => $sub,
        ];
    }
}

if (empty($items)) {
    return;
}
?>
<section class="ws-home-section ws-home-cdk">
    <div class="container">
        <?php if ($title !== '' || $desc !== ''): ?>
            <div class="ws-home-head">
                <?php if ($title !== ''): ?>
                    <h2 class="ws-home-title">
                        <svg class="ws-svg" style="width:20px;height:20px;color:var(--ws-accent);" viewBox="0 0 24 24"><polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg>
                        <span><?php echo $__e($title); ?></span>
                    </h2>
                <?php endif; ?>
                <?php if ($desc !== ''): ?>
                    <p class="ws-home-desc"><?php echo $__e($desc); ?></p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="ws-cdk-grid">
            <?php foreach ($items as $item):
                $code = (string) ($item['code'] ?? '');
                $valid = !empty($item['valid']);
                $label = (string) ($item['label'] ?? ($valid ? '可用卡密' : '已被领取使用'));
                $sub = (string) ($item['sub'] ?? ($valid ? '点击复制卡密' : '已失效'));
                ?>
                <div class="ws-cdk-card<?php echo $valid ? '' : ' is-used'; ?>">
                    <div class="ws-cdk-type"><?php echo $__e($label); ?></div>
                    <button type="button"
                            class="ws-cdk-code-btn"
                            <?php if ($valid): ?>
                                data-ws-copy="<?php echo $__e($code); ?>"
                                data-ws-copy-tip="卡密已复制：<?php echo $__e($code); ?>"
                                title="点击复制卡密"
                            <?php else: ?>
                                disabled
                            <?php endif; ?>>
                        <?php echo $__e($code); ?>
                    </button>
                    <div class="ws-cdk-hint"><?php echo $__e($sub); ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

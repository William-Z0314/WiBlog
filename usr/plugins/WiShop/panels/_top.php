<?php
if (!defined('__TYPECHO_ADMIN__')) {
    http_response_code(403);
    exit('Forbidden');
}

if (isset($user)) {
    $user->pass('administrator');
}

if (is_file(dirname(__DIR__) . '/Plugin.php')) {
    require_once dirname(__DIR__) . '/Plugin.php';
}
if (!class_exists('\\TypechoPlugin\\WiShop\\Db') && is_file(dirname(__DIR__) . '/Db.php')) {
    require_once dirname(__DIR__) . '/Db.php';
}

use TypechoPlugin\WiShop\Db;
use TypechoPlugin\WiShop\Services\DashboardService;

Db::bootstrap();
Db::ensureTables();

if (!function_exists('wishop_h')) {
    function wishop_h($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    function wishop_dt($ts, string $fallback = '—'): string
    {
        $ts = (int) $ts;
        if ($ts <= 0) {
            return $fallback;
        }
        return Db::formatDate($ts, 'Y-m-d H:i');
    }

    function wishop_dt_full($ts, string $fallback = '—'): string
    {
        $ts = (int) $ts;
        if ($ts <= 0) {
            return $fallback;
        }
        return Db::formatDate($ts, 'Y-m-d H:i:s');
    }

    /**
     * 零外部 CDN：生成基于用户名的本地首字母 SVG Data URI 头像
     */
    function wishop_avatar_svg(string $name, int $uid = 0): string
    {
        $palette = ['#2563eb', '#0891b2', '#16a34a', '#d97706', '#7c3aed', '#db2777', '#4f46e5', '#0d9488'];
        $color = $palette[abs($uid + crc32($name)) % count($palette)];
        $clean = trim($name);
        $char = $clean !== '' ? mb_strtoupper(mb_substr($clean, 0, 1, 'UTF-8'), 'UTF-8') : 'U';
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 48 48">'
            . '<rect width="48" height="48" rx="24" fill="' . $color . '"/>'
            . '<text x="24" y="25" dominant-baseline="central" text-anchor="middle" fill="#ffffff" '
            . 'font-family="-apple-system,BlinkMacSystemFont,Segoe UI,sans-serif" font-size="20" font-weight="700">'
            . htmlspecialchars($char, ENT_XML1 | ENT_QUOTES, 'UTF-8')
            . '</text></svg>';
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    function wishop_pay_type_label(int $payType): string
    {
        $map = [
            1   => '官方-支付宝',
            2   => '官方-微信',
            11  => '虎皮椒-支付宝',
            12  => '虎皮椒-微信',
            21  => '迅虎-支付宝',
            22  => '迅虎-微信',
            31  => 'PAYJS-支付宝',
            32  => 'PAYJS-微信',
            41  => '易支付-支付宝',
            42  => '易支付-微信',
            55  => 'PayPal',
            66  => '手工支付',
            77  => '后台充值',
            88  => '卡密支付',
            99  => '余额支付',
            100 => 'USDT (TRC20)',
        ];
        return isset($map[$payType]) ? $map[$payType] : ('未知(' . $payType . ')');
    }

    function wishop_order_type_label(int $orderType): string
    {
        $map = [
            1 => '文章订单',
            2 => '充值订单',
            3 => 'VIP 订单',
            4 => '其他订单',
            0 => '其他订单',
        ];
        return isset($map[$orderType]) ? $map[$orderType] : '其他订单';
    }

    function wishop_order_status_badge(int $status): string
    {
        if ($status === 1) {
            return '<span class="ws-badge ws-badge-green">支付成功</span>';
        }
        if ($status === 0) {
            return '<span class="ws-badge ws-badge-warn">未支付</span>';
        }
        return '<span class="ws-badge ws-badge-red">已失效</span>';
    }

    function wishop_cdk_type_label(int $type): string
    {
        $map = [
            1 => '余额充值卡',
            2 => 'VIP 兑换卡',
            3 => '注册邀请码',
            4 => '折扣优惠码',
        ];
        return isset($map[$type]) ? $map[$type] : ('类型#' . $type);
    }

    function wishop_aff_status_badge(int $status): string
    {
        if ($status === 2) {
            return '<span class="ws-badge ws-badge-green">已提现</span>';
        }
        if ($status === 1) {
            return '<span class="ws-badge ws-badge-warn">提现中</span>';
        }
        if ($status === 0) {
            return '<span class="ws-badge ws-badge-blue">未提现</span>';
        }
        return '<span class="ws-badge ws-badge-red">已失效</span>';
    }

    function wishop_ticket_type_label(int $type): string
    {
        $map = [
            1 => '资源问题',
            2 => '会员问题',
            3 => '网站 BUG',
            4 => '其他问题',
        ];
        return isset($map[$type]) ? $map[$type] : '其他问题';
    }

    function wishop_ticket_status_badge(int $status): string
    {
        if ($status === 0) {
            return '<span class="ws-badge ws-badge-red">待回复</span>';
        }
        if ($status === 1) {
            return '<span class="ws-badge ws-badge-warn">处理中</span>';
        }
        if ($status === 2) {
            return '<span class="ws-badge ws-badge-blue">已回复</span>';
        }
        if ($status === 3) {
            return '<span class="ws-badge ws-badge-green">已关闭</span>';
        }
        return '<span class="ws-badge">已失效</span>';
    }

    function wishop_build_url(string $baseUrl, array $params = []): string
    {
        $clean = [];
        foreach ($params as $k => $v) {
            if ($v !== '' && $v !== null) {
                $clean[$k] = $v;
            }
        }
        if (empty($clean)) {
            return $baseUrl;
        }
        $sep = strpos($baseUrl, '?') === false ? '?' : '&';
        return $baseUrl . $sep . http_build_query($clean);
    }

    function wishop_sort_link(string $baseUrl, array $params, string $field, string $label, string $currentBy, string $currentDir): string
    {
        $isActive = ($currentBy === $field);
        $nextDir = ($isActive && strtoupper($currentDir) === 'DESC') ? 'ASC' : 'DESC';
        $arrow = $isActive ? (strtoupper($currentDir) === 'DESC' ? '↓' : '↑') : '⇅';
        $p = $params;
        $p['orderby'] = $field;
        $p['order'] = $nextDir;
        $p['page'] = 1;
        $url = wishop_build_url($baseUrl, $p);
        return '<a class="ws-sort-link' . ($isActive ? ' is-sorted' : '') . '" href="' . wishop_h($url) . '">'
            . wishop_h($label) . ' <span>' . $arrow . '</span></a>';
    }

    function wishop_render_pager(string $baseUrl, array $params, int $page, int $pages, int $total): void
    {
        $pages = max(1, $pages);
        $page = max(1, min($page, $pages));
        echo '<div class="ws-pager">';
        echo '<span>共 <strong>' . (int) $total . '</strong> 条记录 · 第 ' . $page . ' / ' . $pages . ' 页</span>';
        if ($pages > 1) {
            echo '<div class="ws-pager-links">';
            if ($page > 1) {
                $p = $params;
                $p['page'] = $page - 1;
                echo '<a href="' . wishop_h(wishop_build_url($baseUrl, $p)) . '">上一页</a>';
            }
            $start = max(1, $page - 3);
            $end = min($pages, $page + 3);
            if ($start > 1) {
                $p = $params;
                $p['page'] = 1;
                echo '<a href="' . wishop_h(wishop_build_url($baseUrl, $p)) . '">1</a>';
                if ($start > 2) {
                    echo '<span>…</span>';
                }
            }
            for ($i = $start; $i <= $end; $i++) {
                if ($i === $page) {
                    echo '<span class="is-current">' . $i . '</span>';
                } else {
                    $p = $params;
                    $p['page'] = $i;
                    echo '<a href="' . wishop_h(wishop_build_url($baseUrl, $p)) . '">' . $i . '</a>';
                }
            }
            if ($end < $pages) {
                if ($end < $pages - 1) {
                    echo '<span>…</span>';
                }
                $p = $params;
                $p['page'] = $pages;
                echo '<a href="' . wishop_h(wishop_build_url($baseUrl, $p)) . '">' . $pages . '</a>';
            }
            if ($page < $pages) {
                $p = $params;
                $p['page'] = $page + 1;
                echo '<a href="' . wishop_h(wishop_build_url($baseUrl, $p)) . '">下一页</a>';
            }
            echo '</div>';
        }
        echo '</div>';
    }
}

$wsSettings = Db::settings();
$wsCoinName = (string) ($wsSettings['shop_coin_name'] ?? '金币');
$wsCoinRate = max(1, (int) ($wsSettings['shop_coin_rate'] ?? 10));
$wsShopMode = (string) ($wsSettings['shop_mode'] ?? 'all');

$wsBadges = ['today_paid_orders' => 0, 'today_pending_tickets' => 0];
if (class_exists('\\TypechoPlugin\\WiShop\\Services\\DashboardService')) {
    try {
        $wsBadges = DashboardService::getMenuBadges();
    } catch (\Throwable $e) {
        // fallback zero badges
    }
}

$wsCurrentPanel = basename((string) $request->get('panel', 'dashboard.php'));
$wsNavItems = [
    'dashboard.php' => ['label' => '商城总览', 'badge' => 0, 'warn' => false],
    'orders.php'    => ['label' => '订单管理', 'badge' => (int) ($wsBadges['today_paid_orders'] ?? 0), 'warn' => false],
    'cdk.php'       => ['label' => '卡券管理', 'badge' => 0, 'warn' => false],
    'aff.php'       => ['label' => '推广中心', 'badge' => 0, 'warn' => false],
    'downloads.php' => ['label' => '下载日志', 'badge' => 0, 'warn' => false],
    'tickets.php'   => ['label' => '工单管理', 'badge' => (int) ($wsBadges['today_pending_tickets'] ?? 0), 'warn' => true],
    'recharge.php'  => ['label' => '后台充值', 'badge' => 0, 'warn' => false],
    'batch.php'     => ['label' => '批量修改', 'badge' => 0, 'warn' => false],
    'cleanup.php'   => ['label' => '数据清理', 'badge' => 0, 'warn' => false],
    'settings.php'  => ['label' => '商城设置', 'badge' => 0, 'warn' => false],
];

$wsCssFile = dirname(__DIR__) . '/assets/wishop-admin.css';
$wsCssVer = is_file($wsCssFile) ? (string) @filemtime($wsCssFile) : Db::VERSION;

include __TYPECHO_ROOT_DIR__ . '/admin/header.php';
include __TYPECHO_ROOT_DIR__ . '/admin/menu.php';
?>
<link rel="stylesheet" href="<?php $options->pluginUrl('WiShop/assets/wishop-admin.css?v=' . $wsCssVer); ?>">
<main class="main">
    <div class="body container">
        <?php include __TYPECHO_ROOT_DIR__ . '/admin/page-title.php'; ?>
        <nav class="ws-subnav" aria-label="WiShop 商城管理导航">
            <div class="ws-subnav-links">
                <span class="ws-subnav-brand" title="当前模式：<?php echo wishop_h($wsShopMode); ?>">
                    <span class="ws-subnav-brand-dot<?php echo $wsShopMode === 'close' ? ' is-closed' : ''; ?>"></span>
                    WiShop
                </span>
                <?php foreach ($wsNavItems as $file => $meta): ?>
                    <?php $isActive = ($wsCurrentPanel === $file); ?>
                    <a class="ws-nav-link<?php echo $isActive ? ' active' : ''; ?>"
                       href="<?php echo wishop_h(\Utils\Helper::url('WiShop/panels/' . $file)); ?>">
                        <span><?php echo wishop_h($meta['label']); ?></span>
                        <?php if ($meta['badge'] > 0): ?>
                            <span class="ws-nav-badge<?php echo $meta['warn'] ? ' is-warn' : ''; ?>">+<?php echo (int) $meta['badge']; ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
            <div class="ws-subnav-extra">
                <a class="ws-btn ws-btn-xs" href="<?php echo wishop_h(rtrim((string) $options->siteUrl, '/') . '/user'); ?>" target="_blank" rel="noopener">用户中心 ↗</a>
                <a class="ws-btn ws-btn-xs" href="<?php echo wishop_h(rtrim((string) $options->siteUrl, '/') . '/vip-prices'); ?>" target="_blank" rel="noopener">VIP 介绍 ↗</a>
            </div>
        </nav>
        <div class="ws-panel-body">

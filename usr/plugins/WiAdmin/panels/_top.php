<?php
if (!defined('__TYPECHO_ADMIN__')) {
    http_response_code(403);
    exit('Forbidden');
}

if (isset($user)) {
    $user->pass('administrator');
}

\TypechoPlugin\WiAdmin\Db::ensureTables();

if (!function_exists('wiadmin_h')) {
    function wiadmin_h($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    function wiadmin_dt($ts, string $fallback = '—'): string
    {
        $ts = (int) $ts;
        return $ts > 0 ? date('Y-m-d H:i', $ts) : $fallback;
    }

    function wiadmin_dt_input($ts): string
    {
        $ts = (int) $ts;
        return $ts > 0 ? date('Y-m-d\TH:i', $ts) : '';
    }

    function wiadmin_badge(string $text, string $tone = 'default'): string
    {
        return '<span class="wi-badge wi-badge-' . wiadmin_h($tone) . '">' . wiadmin_h($text) . '</span>';
    }

    function wiadmin_pages_label(string $pages): string
    {
        $map = [
            'all' => '全站', 'home' => '首页', 'post' => '文章', 'page' => '页面',
            'category' => '分类', 'search' => '搜索', 'archive' => '归档', 'tag' => '标签',
        ];
        $out = [];
        foreach (array_filter(array_map('trim', explode(',', $pages))) as $key) {
            $out[] = $map[$key] ?? $key;
        }
        return implode(' / ', $out);
    }

    function wiadmin_page_title(string $title, string $subtitle = ''): void
    {
        echo '<div class="wi-page-head"><h2>' . wiadmin_h($title) . '</h2>';
        if ($subtitle !== '') {
            echo '<p>' . wiadmin_h($subtitle) . '</p>';
        }
        echo '</div>';
    }
}

$wiCurrentPanel = basename((string) $request->get('panel', ''));
$wiNavGroups = [
    '运营' => [
        'dashboard.php'      => '总览',
        'theme-settings.php' => '主题设置',
        'customizer.php'     => '可视化自定义',
        'homepage.php'       => '主页组件',
        'write-post.php'     => '新版写作台',
        'popups.php'         => '弹窗',
        'menus.php'          => '菜单',
    ],
    '内容与商业' => [
        'coupons.php'       => '优惠码',
        'links.php'         => '友链',
        'shortlinks.php'    => '短链',
        'series.php'        => '专栏',
        'categories.php'    => '分类',
        'reading-stats.php' => '阅读统计',
        'mail-center.php'   => '邮件群发',
        'lottery.php'       => '互动抽奖',
    ],
    '系统与扩展' => [
        'users.php'        => '用户',
        'integrations.php' => '集成扩展',
        'logs.php'         => '日志安全',
        'settings.php'     => '设置',
        'maintenance.php'  => '维护',
    ],
];

include __TYPECHO_ROOT_DIR__ . '/admin/header.php';
include __TYPECHO_ROOT_DIR__ . '/admin/menu.php';
?>
<?php
$wiAdminCssFile = dirname(__DIR__) . '/assets/admin.css';
$wiAdminCssVer = is_file($wiAdminCssFile) ? (string) @filemtime($wiAdminCssFile) : \TypechoPlugin\WiAdmin\Db::VERSION;
?>
<link rel="stylesheet" href="<?php $options->pluginUrl('WiAdmin/assets/admin.css?v=' . $wiAdminCssVer); ?>">
<style>
.wi-subnav{display:flex;flex-wrap:wrap;align-items:center;gap:6px 14px;padding:8px 12px;margin:0 0 16px;background:var(--wi-surface,#fff);border:1px solid var(--wi-border,#e5e7eb);border-radius:8px;font-size:12px}
.wi-subnav-group{display:inline-flex;flex-wrap:wrap;align-items:center;gap:4px}
.wi-subnav-group+.wi-subnav-group{padding-left:12px;border-left:1px solid var(--wi-border,#e5e7eb)}
.wi-subnav-label{color:var(--wi-muted,#71717a);font-size:11px;font-weight:600;margin-right:2px;user-select:none}
.wi-subnav a{display:inline-block;padding:3px 9px;border-radius:5px;color:var(--wi-text,#18181b);text-decoration:none;line-height:1.5;transition:background .12s,color .12s}
.wi-subnav a:hover{background:var(--wi-surface-hover,#f1f3f7);color:var(--wi-primary,#2563eb);text-decoration:none}
.wi-subnav a.active{background:var(--wi-primary,#2563eb);color:#fff;font-weight:600}
@media (max-width:768px){.wi-subnav-group+.wi-subnav-group{padding-left:0;border-left:0}}
</style>
<main class="main">
    <div class="body container">
        <?php include __TYPECHO_ROOT_DIR__ . '/admin/page-title.php'; ?>
        <nav class="wi-subnav" aria-label="WiAdmin 面板导航">
            <?php foreach ($wiNavGroups as $groupLabel => $items): ?>
                <div class="wi-subnav-group">
                    <span class="wi-subnav-label"><?php echo wiadmin_h($groupLabel); ?></span>
                    <?php foreach ($items as $file => $label): ?>
                        <?php $isActive = $wiCurrentPanel === $file; ?>
                        <a href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/' . $file)); ?>"<?php echo $isActive ? ' class="active"' : ''; ?>><?php echo wiadmin_h($label); ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
            <?php if (class_exists('\\TypechoPlugin\\WiShop\\Db') && \TypechoPlugin\WiShop\Db::isEnabled()): ?>
                <div class="wi-subnav-group" style="margin-left:auto;">
                    <a href="<?php echo wiadmin_h(\Utils\Helper::url('WiShop/panels/dashboard.php')); ?>" style="background:rgba(37,99,235,.12);color:var(--wi-primary,#2563eb);font-weight:600;">商城管理 ↗</a>
                </div>
            <?php endif; ?>
        </nav>
        <div class="wi-panel-body">

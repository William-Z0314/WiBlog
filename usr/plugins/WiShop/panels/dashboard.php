<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

if (is_file(dirname(__DIR__) . '/Plugin.php')) {
    require_once dirname(__DIR__) . '/Plugin.php';
}
if (!class_exists('\\TypechoPlugin\\WiShop\\Db') && is_file(dirname(__DIR__) . '/Db.php')) {
    require_once dirname(__DIR__) . '/Db.php';
}

use TypechoPlugin\WiShop\Db;
use TypechoPlugin\WiShop\Services\DashboardService;
use TypechoPlugin\WiShop\Services\OrderService;
use TypechoPlugin\WiShop\Services\VipService;

Db::bootstrap();
Db::ensureTables();

$payScope = (string) $request->get('query_pay_type', 'all');
if ($payScope !== 'online') {
    $payScope = 'all';
}

$s = Db::settings();
$coinName = (string) ($s['shop_coin_name'] ?? '金币');
$overview = DashboardService::getOverview($payScope);

$to = $overview['today_orders'] ?? [];
$td = $overview['today_downloads'] ?? [];
$ta = $overview['today_aff'] ?? [];
$tu = $overview['today_users'] ?? [];

$monthChart = $overview['month_chart'] ?? ['title' => '', 'categories' => [], 'series' => []];
$yearChart = $overview['year_chart'] ?? ['title' => '', 'categories' => [], 'series' => []];

$monthJsConfig = [
    'legendId' => 'wsMonthLegend',
    'labels'   => $monthChart['categories'] ?? [],
    'series'   => [
        [
            'name'   => '总订单金额',
            'color'  => '#2563eb',
            'axis'   => 'left',
            'prefix' => '¥',
            'unit'   => '',
            'data'   => $monthChart['series'][0]['data'] ?? [],
        ],
        [
            'name'   => '已付款金额',
            'color'  => '#16a34a',
            'axis'   => 'left',
            'prefix' => '¥',
            'unit'   => '',
            'data'   => $monthChart['series'][1]['data'] ?? [],
        ],
        [
            'name'   => '总订单数量',
            'color'  => '#d97706',
            'axis'   => 'right',
            'prefix' => '',
            'unit'   => ' 条',
            'data'   => $monthChart['series'][2]['data'] ?? [],
        ],
        [
            'name'   => '已付款订单数量',
            'color'  => '#7c3aed',
            'axis'   => 'right',
            'prefix' => '',
            'unit'   => ' 条',
            'data'   => $monthChart['series'][3]['data'] ?? [],
        ],
    ],
];

$yearJsConfig = [
    'legendId' => 'wsYearLegend',
    'labels'   => $yearChart['categories'] ?? [],
    'series'   => [
        [
            'name'   => '总订单金额/￥',
            'color'  => '#3b82f6',
            'axis'   => 'left',
            'prefix' => '¥',
            'unit'   => '',
            'data'   => $yearChart['series'][0]['data'] ?? [],
        ],
        [
            'name'   => '已付款金额/￥',
            'color'  => '#16a34a',
            'axis'   => 'left',
            'prefix' => '¥',
            'unit'   => '',
            'data'   => $yearChart['series'][1]['data'] ?? [],
        ],
        [
            'name'   => '订单数量/条',
            'color'  => '#f59e0b',
            'axis'   => 'right',
            'prefix' => '',
            'unit'   => ' 条',
            'data'   => $yearChart['series'][2]['data'] ?? [],
        ],
    ],
];

$baseUrl = \Utils\Helper::url('WiShop/panels/dashboard.php');

include __DIR__ . '/_top.php';
?>

<div class="ws-page-head">
    <div class="ws-page-head-text">
        <h2>商城总览仪表盘</h2>
        <p>统计日期：<?php echo wishop_h($overview['date'] ?? date('Y-m-d')); ?> · 口径：<?php echo $payScope === 'online' ? '仅在线现金支付（已剔除余额 / 卡密 / 后台充值）' : '全部支付方式（含站内余额与卡密兑换）'; ?></p>
    </div>
    <div class="ws-head-actions">
        <div class="ws-seg" role="tablist" aria-label="统计口径切换">
            <a href="<?php echo wishop_h(wishop_build_url($baseUrl, ['query_pay_type' => 'all'])); ?>"
               class="<?php echo $payScope === 'all' ? 'active' : ''; ?>">全部支付方式</a>
            <a href="<?php echo wishop_h(wishop_build_url($baseUrl, ['query_pay_type' => 'online'])); ?>"
               class="<?php echo $payScope === 'online' ? 'active' : ''; ?>">仅在线支付</a>
        </div>
        <a class="ws-btn ws-btn-s" href="<?php echo wishop_h(\Utils\Helper::url('WiShop/panels/orders.php')); ?>">查看订单</a>
    </div>
</div>

<!-- 1. 今日核心指标 4 卡片 -->
<div class="ws-kpi-grid">
    <!-- 今日订单统计 -->
    <div class="ws-kpi-card">
        <div class="ws-kpi-top">
            <span class="ws-kpi-label">今日订单统计</span>
            <span class="ws-kpi-tag">付款率 <?php echo number_format((float) ($to['pay_ratio'] ?? 0), 1); ?>%</span>
        </div>
        <div class="ws-kpi-main">
            <strong>¥<?php echo number_format((float) ($to['paid_amount'] ?? 0), 2); ?></strong>
            <span><?php echo (int) ($to['paid_count'] ?? 0); ?> 条已付</span>
        </div>
        <div class="ws-progress">
            <div class="ws-progress-bar" style="width:<?php echo min(100, max(0, (float) ($to['pay_ratio'] ?? 0))); ?>%;"></div>
        </div>
        <div class="ws-kpi-meta">
            <div class="ws-kpi-meta-item"><span>总订单数</span><b><?php echo (int) ($to['total_count'] ?? 0); ?></b></div>
            <div class="ws-kpi-meta-item"><span>订单总额</span><b>¥<?php echo number_format((float) ($to['total_amount'] ?? 0), 2); ?></b></div>
            <div class="ws-kpi-meta-item"><span>付款率</span><b><?php echo number_format((float) ($to['pay_ratio'] ?? 0), 1); ?>%</b></div>
        </div>
    </div>

    <!-- 今日下载统计 -->
    <div class="ws-kpi-card">
        <div class="ws-kpi-top">
            <span class="ws-kpi-label">今日下载统计</span>
            <span class="ws-kpi-tag is-green">重复率 <?php echo number_format((float) ($td['dup_ratio'] ?? 0), 1); ?>%</span>
        </div>
        <div class="ws-kpi-main">
            <strong><?php echo (int) ($td['product_count'] ?? 0); ?></strong>
            <span>个独立产品</span>
        </div>
        <div class="ws-progress">
            <div class="ws-progress-bar is-green" style="width:<?php echo min(100, max(0, (float) ($td['dup_ratio'] ?? 0))); ?>%;"></div>
        </div>
        <div class="ws-kpi-meta">
            <div class="ws-kpi-meta-item"><span>总下载次</span><b><?php echo (int) ($td['total_count'] ?? 0); ?></b></div>
            <div class="ws-kpi-meta-item"><span>下载用户</span><b><?php echo (int) ($td['user_count'] ?? 0); ?></b></div>
            <div class="ws-kpi-meta-item"><span>重复率</span><b><?php echo number_format((float) ($td['dup_ratio'] ?? 0), 1); ?>%</b></div>
        </div>
    </div>

    <!-- 今日推广统计 -->
    <div class="ws-kpi-card">
        <div class="ws-kpi-top">
            <span class="ws-kpi-label">今日推广统计</span>
            <span class="ws-kpi-tag is-warn">提现率 <?php echo number_format((float) ($ta['apply_ratio'] ?? 0), 1); ?>%</span>
        </div>
        <div class="ws-kpi-main">
            <strong><?php echo (int) ($ta['total_count'] ?? 0); ?></strong>
            <span>单推广佣金</span>
        </div>
        <div class="ws-progress">
            <div class="ws-progress-bar is-warn" style="width:<?php echo min(100, max(0, (float) ($ta['apply_ratio'] ?? 0))); ?>%;"></div>
        </div>
        <div class="ws-kpi-meta">
            <div class="ws-kpi-meta-item"><span>未提现</span><b><?php echo (int) ($ta['unwithdrawn'] ?? 0); ?></b></div>
            <div class="ws-kpi-meta-item"><span>申请提现</span><b><?php echo (int) ($ta['pending'] ?? 0); ?></b></div>
            <div class="ws-kpi-meta-item"><span>提现率</span><b><?php echo number_format((float) ($ta['apply_ratio'] ?? 0), 1); ?>%</b></div>
        </div>
    </div>

    <!-- 今日用户统计 -->
    <div class="ws-kpi-card">
        <div class="ws-kpi-top">
            <span class="ws-kpi-label">今日用户统计</span>
            <span class="ws-kpi-tag is-purple">封号率 <?php echo number_format((float) ($tu['ban_ratio'] ?? 0), 1); ?>%</span>
        </div>
        <div class="ws-kpi-main">
            <strong><?php echo (int) ($tu['today_register'] ?? 0); ?></strong>
            <span>位今日新注册</span>
        </div>
        <div class="ws-progress">
            <div class="ws-progress-bar is-purple" style="width:<?php echo min(100, max(0, (float) ($tu['ban_ratio'] ?? 0))); ?>%;"></div>
        </div>
        <div class="ws-kpi-meta">
            <div class="ws-kpi-meta-item"><span>全站用户</span><b><?php echo (int) ($tu['total_users'] ?? 0); ?></b></div>
            <div class="ws-kpi-meta-item"><span>已封号</span><b><?php echo (int) ($tu['banned_users'] ?? 0); ?></b></div>
            <div class="ws-kpi-meta-item"><span>封号率</span><b><?php echo number_format((float) ($tu['ban_ratio'] ?? 0), 1); ?>%</b></div>
        </div>
    </div>
</div>

<!-- 2. 两大原生 HTML5 Canvas 高清销售统计图 -->
<section class="ws-chart-card">
    <div class="ws-chart-head">
        <div class="ws-chart-title">
            <h3>本月每日销售趋势（面积折线图）</h3>
            <div class="ws-chart-summary"><?php echo wishop_h($monthChart['title'] ?? ''); ?></div>
        </div>
        <div class="ws-chart-legend" id="wsMonthLegend"></div>
    </div>
    <div class="ws-chart-wrap">
        <canvas id="wsMonthChart"></canvas>
    </div>
</section>

<section class="ws-chart-card">
    <div class="ws-chart-head">
        <div class="ws-chart-title">
            <h3>年度 1–12 月销售对比（分组柱状图）</h3>
            <div class="ws-chart-summary"><?php echo wishop_h($yearChart['title'] ?? ''); ?></div>
        </div>
        <div class="ws-chart-legend" id="wsYearLegend"></div>
    </div>
    <div class="ws-chart-wrap">
        <canvas id="wsYearChart"></canvas>
    </div>
</section>

<!-- 3. 全站 4 大 Top 10 排行榜 -->
<div class="ws-grid-2">
    <!-- 销量排行 -->
    <section class="ws-card">
        <div class="ws-card-head">
            <h3>全站销量排行 Top 10</h3>
            <span class="ws-card-head-sub">按已付款文章单数降序</span>
        </div>
        <?php $topSales = is_array($overview['top_sales'] ?? null) ? $overview['top_sales'] : []; ?>
        <?php if (empty($topSales)): ?>
            <p class="ws-empty">暂无已付款文章销售数据。</p>
        <?php else: ?>
            <ol class="ws-rank-list">
                <?php foreach ($topSales as $idx => $item): ?>
                    <?php
                    $rank = $idx + 1;
                    $cid = (int) ($item['cid'] ?? 0);
                    $title = trim((string) ($item['title'] ?? ''));
                    $postUrl = $cid > 0 ? OrderService::getPostPermalink($cid) : '';
                    ?>
                    <li class="ws-rank-item">
                        <span class="ws-rank-no<?php echo $rank <= 3 ? (' top-' . $rank) : ''; ?>"><?php echo $rank; ?></span>
                        <div class="ws-rank-info">
                            <?php if ($title !== '' && $postUrl !== ''): ?>
                                <a class="ws-rank-title" href="<?php echo wishop_h($postUrl); ?>" target="_blank" rel="noopener" title="<?php echo wishop_h($title); ?>"><?php echo wishop_h($title); ?></a>
                            <?php else: ?>
                                <span class="ws-rank-title">PID #<?php echo $cid; ?>（文章已删）</span>
                            <?php endif; ?>
                            <span class="ws-rank-sub">文章 CID #<?php echo $cid; ?></span>
                        </div>
                        <div class="ws-rank-val">
                            <strong>¥<?php echo number_format((float) ($item['sum_price'] ?? 0), 2); ?></strong>
                            <small><?php echo (int) ($item['cnt'] ?? 0); ?> 单</small>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>

    <!-- 下载排行 -->
    <section class="ws-card">
        <div class="ws-card-head">
            <h3>全站下载排行 Top 10</h3>
            <span class="ws-card-head-sub">按代理下载日志总次数降序</span>
        </div>
        <?php $topDownloads = is_array($overview['top_downloads'] ?? null) ? $overview['top_downloads'] : []; ?>
        <?php if (empty($topDownloads)): ?>
            <p class="ws-empty">暂无资源下载统计数据。</p>
        <?php else: ?>
            <ol class="ws-rank-list">
                <?php foreach ($topDownloads as $idx => $item): ?>
                    <?php
                    $rank = $idx + 1;
                    $cid = (int) ($item['cid'] ?? 0);
                    $title = trim((string) ($item['title'] ?? ''));
                    $postUrl = $cid > 0 ? OrderService::getPostPermalink($cid) : '';
                    ?>
                    <li class="ws-rank-item">
                        <span class="ws-rank-no<?php echo $rank <= 3 ? (' top-' . $rank) : ''; ?>"><?php echo $rank; ?></span>
                        <div class="ws-rank-info">
                            <?php if ($title !== '' && $postUrl !== ''): ?>
                                <a class="ws-rank-title" href="<?php echo wishop_h($postUrl); ?>" target="_blank" rel="noopener" title="<?php echo wishop_h($title); ?>"><?php echo wishop_h($title); ?></a>
                            <?php else: ?>
                                <span class="ws-rank-title">PID #<?php echo $cid; ?>（文章已删）</span>
                            <?php endif; ?>
                            <span class="ws-rank-sub">文章 CID #<?php echo $cid; ?></span>
                        </div>
                        <div class="ws-rank-val">
                            <strong><?php echo (int) ($item['cnt'] ?? 0); ?> 次</strong>
                            <small>累计下载</small>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>

    <!-- 推广排行 -->
    <section class="ws-card">
        <div class="ws-card-head">
            <h3>全站推广排行 Top 10</h3>
            <span class="ws-card-head-sub">按推荐人累计佣金单数降序</span>
        </div>
        <?php $topAff = is_array($overview['top_aff'] ?? null) ? $overview['top_aff'] : []; ?>
        <?php if (empty($topAff)): ?>
            <p class="ws-empty">暂无推广分佣排行数据。</p>
        <?php else: ?>
            <ol class="ws-rank-list">
                <?php foreach ($topAff as $idx => $item): ?>
                    <?php
                    $rank = $idx + 1;
                    $uid = (int) ($item['uid'] ?? 0);
                    $uname = trim((string) (($item['screenName'] ?? '') ?: ($item['name'] ?? '')));
                    if ($uname === '') {
                        $uname = 'UID ' . $uid;
                    }
                    $vipInfo = class_exists('\\TypechoPlugin\\WiShop\\Services\\VipService')
                        ? VipService::getUserVipData($uid)
                        : ['name' => '普通用户'];
                    ?>
                    <li class="ws-rank-item">
                        <span class="ws-rank-no<?php echo $rank <= 3 ? (' top-' . $rank) : ''; ?>"><?php echo $rank; ?></span>
                        <img class="ws-rank-avatar" src="<?php echo wishop_h(wishop_avatar_svg($uname, $uid)); ?>" alt="">
                        <div class="ws-rank-info">
                            <span class="ws-rank-title"><?php echo wishop_h($uname); ?></span>
                            <span class="ws-rank-sub">UID #<?php echo $uid; ?> · <?php echo wishop_h($vipInfo['name'] ?? '普通用户'); ?></span>
                        </div>
                        <div class="ws-rank-val">
                            <strong><?php echo (int) ($item['cnt'] ?? 0); ?> 单</strong>
                            <small>累计推广</small>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>

    <!-- 用户余额排行 -->
    <section class="ws-card">
        <div class="ws-card-head">
            <h3>全站用户余额排行 Top 10</h3>
            <span class="ws-card-head-sub">按当前<?php echo wishop_h($coinName); ?>余额降序</span>
        </div>
        <?php $topBalance = is_array($overview['top_balance'] ?? null) ? $overview['top_balance'] : []; ?>
        <?php if (empty($topBalance)): ?>
            <p class="ws-empty">暂无持币用户排行数据。</p>
        <?php else: ?>
            <ol class="ws-rank-list">
                <?php foreach ($topBalance as $idx => $item): ?>
                    <?php
                    $rank = $idx + 1;
                    $uid = (int) ($item['uid'] ?? 0);
                    $uname = trim((string) (($item['screenName'] ?? '') ?: ($item['name'] ?? '')));
                    if ($uname === '') {
                        $uname = 'UID ' . $uid;
                    }
                    $vipInfo = class_exists('\\TypechoPlugin\\WiShop\\Services\\VipService')
                        ? VipService::getUserVipData($uid)
                        : ['name' => '普通用户'];
                    ?>
                    <li class="ws-rank-item">
                        <span class="ws-rank-no<?php echo $rank <= 3 ? (' top-' . $rank) : ''; ?>"><?php echo $rank; ?></span>
                        <img class="ws-rank-avatar" src="<?php echo wishop_h(wishop_avatar_svg($uname, $uid)); ?>" alt="">
                        <div class="ws-rank-info">
                            <span class="ws-rank-title"><?php echo wishop_h($uname); ?></span>
                            <span class="ws-rank-sub">UID #<?php echo $uid; ?> · <?php echo wishop_h($vipInfo['name'] ?? '普通用户'); ?></span>
                        </div>
                        <div class="ws-rank-val">
                            <strong><?php echo number_format((float) ($item['coin_balance'] ?? 0), 2); ?></strong>
                            <small><?php echo wishop_h($coinName); ?></small>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>
</div>

<script>
window.WiShopMonthChartData = <?php echo json_encode($monthJsConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
window.WiShopYearChartData = <?php echo json_encode($yearJsConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
</script>

<?php include __DIR__ . '/_bottom.php'; ?>

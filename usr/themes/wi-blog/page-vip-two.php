<?php
/**
 * ②号VIP会员页
 *
 * @package custom
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

$this->need('header.php');

$vanPages = function_exists('wi_van_pages') ? wi_van_pages() : [];
$vip2Bg = function_exists('wi_van_safe_media_url') ? wi_van_safe_media_url($vanPages['vip2_bg'] ?? '') : '';
$vip2HeroImg = function_exists('wi_van_safe_media_url') ? wi_van_safe_media_url($vanPages['vip2_hero_img'] ?? '') : '';
$hero = isset($vanPages['vip2_hero']) && is_array($vanPages['vip2_hero']) ? $vanPages['vip2_hero'] : [];

$heroBrief = trim((string) ($hero['brief'] ?? 'VIP 尊享计划'));
$heroTitleOne = trim((string) ($hero['title_one'] ?? '加入会员'));
$heroTitleTwo = trim((string) ($hero['title_two'] ?? '解锁全站特权'));
$heroDesc = trim((string) ($hero['desc'] ?? '畅享精选资源折扣、更高下载额度与专属优先支持。'));
$btn1Title = trim((string) ($hero['btn1_title'] ?? '开通会员'));
$btn1Url = function_exists('wi_van_safe_url') ? wi_van_safe_url($hero['btn1_url'] ?? '/vip-prices') : '/vip-prices';
if ($btn1Url === '') {
    $btn1Url = '/vip-prices';
}
$btn2Title = trim((string) ($hero['btn2_title'] ?? ''));
$btn2Url = function_exists('wi_van_safe_url') ? wi_van_safe_url($hero['btn2_url'] ?? '') : '';

$plansTitle = trim((string) ($vanPages['vip2_plans_title'] ?? '会员价格'));
$plansDesc = trim((string) ($vanPages['vip2_plans_desc'] ?? ''));
$plans = [];
if (!empty($vanPages['vip2_plans']) && is_array($vanPages['vip2_plans'])) {
    foreach (array_slice($vanPages['vip2_plans'], 0, 4) as $p) {
        if (!is_array($p)) {
            continue;
        }
        $pTitle = trim((string) ($p['title'] ?? ''));
        if ($pTitle === '') {
            continue;
        }
        $c1 = function_exists('wi_safe_color') ? wi_safe_color($p['one_bg_color'] ?? '') : '';
        $c2 = function_exists('wi_safe_color') ? wi_safe_color($p['two_bg_color'] ?? '') : '';
        $pLink = function_exists('wi_van_safe_url') ? wi_van_safe_url($p['button_link'] ?? ($p['url'] ?? '/vip-prices')) : '/vip-prices';
        if ($pLink === '') {
            $pLink = '/vip-prices';
        }
        $rawPriv = trim((string) ($p['privilege_desc'] ?? ($p['perks'] ?? '')));
        $plans[] = [
            'title'          => $pTitle,
            'price'          => trim((string) ($p['price'] ?? '')),
            'button_title'   => trim((string) ($p['button_title'] ?? '立即开通')),
            'button_link'    => $pLink,
            'c1'             => $c1 !== '' ? $c1 : '#2563eb',
            'c2'             => $c2 !== '' ? $c2 : '#1d4ed8',
            'privilege_html' => function_exists('wi_sanitize_popup_html') ? wi_sanitize_popup_html($rawPriv) : nl2br(wi_esc($rawPriv)),
        ];
    }
}

// 若后台未自定义且 WiShop 已启用，自动从商城读取最多 4 档套餐
if (empty($plans) && function_exists('wi_wishop_enabled') && wi_wishop_enabled()
    && class_exists('\TypechoPlugin\WiShop\Services\VipService')
    && method_exists('\TypechoPlugin\WiShop\Services\VipService', 'getPackages')) {
    try {
        $coinName = class_exists('\TypechoPlugin\WiShop\Db') ? (string) \TypechoPlugin\WiShop\Db::setting('shop_coin_name', '金币') : '金币';
        $pkgs = \TypechoPlugin\WiShop\Services\VipService::getPackages();
        $gradients = [
            ['#10b981', '#059669'],
            ['#3b82f6', '#2563eb'],
            ['#8b5cf6', '#6d28d9'],
            ['#f59e0b', '#d97706'],
        ];
        $gi = 0;
        foreach (array_slice(array_values($pkgs), 0, 4) as $pkg) {
            if (!is_array($pkg)) {
                continue;
            }
            $dayNum = intval($pkg['day_num'] ?? 0);
            $pair = $gradients[$gi % count($gradients)];
            $gi++;
            $plans[] = [
                'title'          => trim((string) ($pkg['title'] ?? ($dayNum >= 9999 ? '永久会员' : ($dayNum . ' 天会员')))),
                'price'          => (string) ($pkg['coin_price'] ?? 0) . ' ' . $coinName,
                'button_title'   => '立即开通',
                'button_link'    => '/vip-prices',
                'c1'             => $pair[0],
                'c2'             => $pair[1],
                'privilege_html' => '<ul><li>有效期：' . ($dayNum >= 9999 ? '永久有效' : ($dayNum . ' 天')) . '</li><li>会员专享资源折扣</li><li>每日更高免费下载配额</li></ul>',
            ];
        }
    } catch (\Throwable $e) {
        // 静默降级
    }
}

$perksTitle = trim((string) ($vanPages['vip2_perks_title'] ?? '会员尊享特权'));
$perksDesc = trim((string) ($vanPages['vip2_perks_desc'] ?? ''));
$perks = [];
if (!empty($vanPages['vip2_perks']) && is_array($vanPages['vip2_perks'])) {
    foreach ($vanPages['vip2_perks'] as $i => $pk) {
        if (!is_array($pk)) {
            continue;
        }
        $pt = trim((string) ($pk['title'] ?? ''));
        $pd = trim((string) ($pk['desc'] ?? ''));
        $pn = trim((string) ($pk['number'] ?? str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT)));
        $pi = function_exists('wi_van_safe_media_url') ? wi_van_safe_media_url($pk['img'] ?? '') : '';
        if ($pt === '' && $pd === '') {
            continue;
        }
        $perks[] = ['number' => $pn, 'title' => $pt, 'desc' => $pd, 'img' => $pi];
    }
}

$faqTitle = trim((string) ($vanPages['vip2_faq_title'] ?? '常见问题'));
$faqDesc = trim((string) ($vanPages['vip2_faq_desc'] ?? ''));
$faqs = [];
if (!empty($vanPages['vip2_faqs']) && is_array($vanPages['vip2_faqs'])) {
    foreach ($vanPages['vip2_faqs'] as $fq) {
        if (!is_array($fq)) {
            continue;
        }
        $qt = trim((string) ($fq['title'] ?? ''));
        $qd = trim((string) ($fq['desc'] ?? ''));
        if ($qt === '' && $qd === '') {
            continue;
        }
        $faqs[] = ['title' => $qt, 'desc' => $qd];
    }
}

$sideTitle = trim((string) ($vanPages['vip2_side_title'] ?? '特权说明'));
$sideBtn = trim((string) ($vanPages['vip2_side_btn'] ?? '开通会员'));
$sideUrl = function_exists('wi_van_safe_url') ? wi_van_safe_url($vanPages['vip2_side_url'] ?? '/vip-prices') : '/vip-prices';
if ($sideUrl === '') {
    $sideUrl = '/vip-prices';
}
$sideItems = [];
if (!empty($vanPages['vip2_side_items']) && is_array($vanPages['vip2_side_items'])) {
    foreach ($vanPages['vip2_side_items'] as $si) {
        if (is_array($si) && trim((string) ($si['title'] ?? '')) !== '') {
            $sideItems[] = trim((string) $si['title']);
        } elseif (is_string($si) && trim($si) !== '') {
            $sideItems[] = trim($si);
        }
    }
}

$rawPageContent = trim(strip_tags((string) $this->content));
$showComments = $this->allow('comment') || intval($this->commentsNum) > 0;
?>
<main id="main" class="site-main inner-main">
    <div class="container page-layout van-page-wrap van-vip-page is-vip-two">
        <section class="van-vip2-hero<?php echo $vip2Bg !== '' ? ' has-cover' : ''; ?>"<?php if ($vip2Bg !== ''): ?> style="background-image:url('<?php echo wi_esc($vip2Bg); ?>')"<?php endif; ?>>
            <div class="van-vip2-hero-left">
                <nav class="breadcrumb" aria-label="当前位置">
                    <a href="<?php echo wi_esc(wi_home_url()); ?>">首页</a>
                    <span class="breadcrumb-sep" aria-hidden="true">/</span>
                    <span class="current" aria-current="page"><?php $this->title(); ?></span>
                </nav>
                <?php if ($heroBrief !== ''): ?>
                    <span class="van-vip2-brief"><?php echo wi_esc($heroBrief); ?></span>
                <?php endif; ?>
                <h1 class="van-vip2-title">
                    <span><?php echo wi_esc($heroTitleOne); ?></span>
                    <?php if ($heroTitleTwo !== ''): ?><em class="van-vip2-accent"><?php echo wi_esc($heroTitleTwo); ?></em><?php endif; ?>
                </h1>
                <?php if ($heroDesc !== ''): ?>
                    <p class="van-vip2-desc"><?php echo wi_esc($heroDesc); ?></p>
                <?php endif; ?>
                <div class="van-hero-actions">
                    <a class="btn btn-primary" href="<?php echo wi_esc($btn1Url); ?>"><?php echo wi_esc($btn1Title !== '' ? $btn1Title : '开通会员'); ?><?php echo wi_icon('arrow-right'); ?></a>
                    <?php if ($btn2Title !== '' && $btn2Url !== ''): ?>
                        <a class="btn btn-ghost" href="<?php echo wi_esc($btn2Url); ?>"><?php echo wi_esc($btn2Title); ?></a>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($vip2HeroImg !== ''): ?>
                <div class="van-vip2-hero-right">
                    <img src="<?php echo wi_esc($vip2HeroImg); ?>" alt="<?php echo wi_esc($this->title); ?>" width="460" height="320" decoding="async">
                </div>
            <?php endif; ?>
        </section>

        <?php if (!empty($plans)): ?>
            <section class="van-vip-section" aria-label="会员价目对比">
                <div class="van-vip-section-head">
                    <h2><?php echo wi_esc($plansTitle); ?></h2>
                    <?php if ($plansDesc !== ''): ?><p><?php echo wi_esc($plansDesc); ?></p><?php endif; ?>
                </div>
                <div class="van-vip2-plans-grid is-cols-<?php echo min(4, count($plans)); ?>">
                    <?php foreach ($plans as $plan): ?>
                        <?php $grad = 'linear-gradient(135deg,' . wi_esc($plan['c1']) . ',' . wi_esc($plan['c2']) . ')'; ?>
                        <article class="van-vip2-plan-card">
                            <div class="van-vip2-plan-top" style="background:<?php echo $grad; ?>">
                                <h3 class="van-vip2-plan-name"><?php echo wi_esc($plan['title']); ?></h3>
                                <?php if ($plan['price'] !== ''): ?>
                                    <div class="van-vip2-plan-price"><?php echo wi_esc($plan['price']); ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="van-vip2-plan-body">
                                <?php if ($plan['privilege_html'] !== ''): ?>
                                    <div class="van-vip2-priv-list"><?php echo $plan['privilege_html']; ?></div>
                                <?php endif; ?>
                                <a class="van-vip2-plan-btn" style="background:<?php echo $grad; ?>" href="<?php echo wi_esc($plan['button_link']); ?>">
                                    <?php echo wi_esc($plan['button_title'] !== '' ? $plan['button_title'] : '立即开通'); ?>
                                </a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if (!empty($perks)): ?>
            <section class="van-vip-section" aria-label="编号特权展示">
                <div class="van-vip-section-head">
                    <h2><?php echo wi_esc($perksTitle); ?></h2>
                    <?php if ($perksDesc !== ''): ?><p><?php echo wi_esc($perksDesc); ?></p><?php endif; ?>
                </div>
                <div class="van-vip2-perks-grid">
                    <?php foreach ($perks as $pk): ?>
                        <article class="van-vip2-perk-card">
                            <span class="van-vip2-perk-num" aria-hidden="true"><?php echo wi_esc($pk['number']); ?></span>
                            <div class="van-vip2-perk-head">
                                <?php if ($pk['img'] !== ''): ?>
                                    <img class="van-vip2-perk-img" src="<?php echo wi_esc($pk['img']); ?>" alt="" width="40" height="40" loading="lazy" decoding="async">
                                <?php else: ?>
                                    <span class="van-vip2-perk-svg"><?php echo wi_icon('award'); ?></span>
                                <?php endif; ?>
                                <h3><?php echo wi_esc($pk['title']); ?></h3>
                            </div>
                            <?php if ($pk['desc'] !== ''): ?><p><?php echo wi_esc($pk['desc']); ?></p><?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if (!empty($faqs) || !empty($sideItems)): ?>
            <section class="van-vip-section van-vip2-bottom-split" aria-label="常见问题与特权说明">
                <div class="van-vip2-faq-col">
                    <div class="van-vip-section-head is-left">
                        <h2><?php echo wi_esc($faqTitle); ?></h2>
                        <?php if ($faqDesc !== ''): ?><p><?php echo wi_esc($faqDesc); ?></p><?php endif; ?>
                    </div>
                    <?php if (!empty($faqs)): ?>
                        <div class="van-vip2-faq-list">
                            <?php foreach ($faqs as $fq): ?>
                                <details class="van-vip2-faq-item" open>
                                    <summary><?php echo wi_esc($fq['title']); ?></summary>
                                    <p><?php echo nl2br(wi_esc($fq['desc'])); ?></p>
                                </details>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <aside class="van-vip2-side-card">
                    <h3><?php echo wi_icon('shield'); ?><span><?php echo wi_esc($sideTitle); ?></span></h3>
                    <?php if (!empty($sideItems)): ?>
                        <ul class="van-vip2-side-list">
                            <?php foreach ($sideItems as $sTitle): ?>
                                <li><?php echo wi_icon('check'); ?><span><?php echo wi_esc($sTitle); ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <a class="btn btn-primary van-vip2-side-cta" href="<?php echo wi_esc($sideUrl); ?>">
                        <span><?php echo wi_esc($sideBtn !== '' ? $sideBtn : '开通会员'); ?></span><?php echo wi_icon('arrow-right'); ?>
                    </a>
                </aside>
            </section>
        <?php endif; ?>

        <?php if ($rawPageContent !== '' || $showComments): ?>
            <article class="post-article page-article van-page-extra">
                <?php if ($rawPageContent !== ''): ?>
                    <div class="post-content entry-content">
                        <?php wi_render_content($this); ?>
                    </div>
                <?php endif; ?>
                <?php if ($showComments): ?>
                    <?php $this->need('comments.php'); ?>
                <?php endif; ?>
            </article>
        <?php endif; ?>
    </div>
</main>
<?php $this->need('footer.php'); ?>

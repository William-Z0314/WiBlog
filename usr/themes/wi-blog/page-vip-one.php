<?php
/**
 * ①号VIP会员页
 *
 * @package custom
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

$this->need('header.php');

$vanPages = function_exists('wi_van_pages') ? wi_van_pages() : [];
$vipBg = function_exists('wi_van_safe_media_url') ? wi_van_safe_media_url($vanPages['vip1_bg'] ?? '') : '';

$highlights = [];
if (!empty($vanPages['vip1_highlights']) && is_array($vanPages['vip1_highlights'])) {
    foreach ($vanPages['vip1_highlights'] as $h) {
        if (!is_array($h)) {
            continue;
        }
        $ht = trim((string) ($h['title'] ?? ''));
        if ($ht === '') {
            continue;
        }
        $highlights[] = [
            'icon'  => trim((string) ($h['icon'] ?? '')),
            'title' => $ht,
        ];
    }
}

$plans = [];
if (!empty($vanPages['vip1_plans']) && is_array($vanPages['vip1_plans'])) {
    foreach (array_slice($vanPages['vip1_plans'], 0, 2) as $p) {
        if (!is_array($p)) {
            continue;
        }
        $pTitle = trim((string) ($p['title'] ?? ''));
        if ($pTitle === '') {
            continue;
        }
        $pLink = function_exists('wi_van_safe_url') ? wi_van_safe_url($p['button_link'] ?? ($p['url'] ?? '/user/vip')) : '/user/vip';
        if ($pLink === '') {
            $pLink = '/user/vip';
        }
        $rawPriv = trim((string) ($p['privilege_desc'] ?? ($p['perks'] ?? '')));
        $privHtml = function_exists('wi_sanitize_popup_html') ? wi_sanitize_popup_html($rawPriv) : nl2br(wi_esc($rawPriv));
        $plans[] = [
            'title'           => $pTitle,
            'price'           => trim((string) ($p['price'] ?? '')),
            'desc'            => trim((string) ($p['desc'] ?? ($p['dosc'] ?? ''))),
            'button_title'    => trim((string) ($p['button_title'] ?? '立即开通')),
            'button_link'     => $pLink,
            'privilege_title' => trim((string) ($p['privilege_title'] ?? '尊享权益')),
            'privilege_html'  => $privHtml,
            'day_num'         => intval($p['day_num'] ?? 0),
        ];
    }
}

// 若后台未自定义套餐且 WiShop 已启用，自动读取商城 VIP 套餐平滑填充
if (empty($plans) && function_exists('wi_wishop_enabled') && wi_wishop_enabled()
    && class_exists('\TypechoPlugin\WiShop\Services\VipService')
    && method_exists('\TypechoPlugin\WiShop\Services\VipService', 'getPackages')) {
    try {
        $coinName = class_exists('\TypechoPlugin\WiShop\Db') ? (string) \TypechoPlugin\WiShop\Db::setting('shop_coin_name', '金币') : '金币';
        $pkgs = \TypechoPlugin\WiShop\Services\VipService::getPackages();
        foreach (array_slice(array_values($pkgs), 0, 2) as $pkg) {
            if (!is_array($pkg)) {
                continue;
            }
            $dayNum = intval($pkg['day_num'] ?? 0);
            $plans[] = [
                'title'           => trim((string) ($pkg['title'] ?? ($dayNum >= 9999 ? '永久会员' : ($dayNum . ' 天会员')))),
                'price'           => (string) ($pkg['coin_price'] ?? 0) . ' ' . $coinName,
                'desc'            => $dayNum >= 9999 ? '一次开通，永久畅享全站会员权益' : ('有效期 ' . $dayNum . ' 天，专享会员折扣与高速下载'),
                'button_title'    => '立即开通',
                'button_link'     => '/vip-prices',
                'privilege_title' => '包含权益',
                'privilege_html'  => '<ul><li>全站 VIP 专属折扣与免费资源</li><li>更高每日下载配额</li><li>专属会员标识与工单优先支持</li></ul>',
                'day_num'         => $dayNum,
            ];
        }
    } catch (\Throwable $e) {
        // 静默降级
    }
}

$perksTitle = trim((string) ($vanPages['vip1_perks_title'] ?? '会员尊享特权'));
$perksDesc = trim((string) ($vanPages['vip1_perks_desc'] ?? ''));
$perks = [];
if (!empty($vanPages['vip1_perks']) && is_array($vanPages['vip1_perks'])) {
    foreach ($vanPages['vip1_perks'] as $pk) {
        if (!is_array($pk)) {
            continue;
        }
        $pt = trim((string) ($pk['title'] ?? ''));
        $pd = trim((string) ($pk['desc'] ?? ''));
        $pi = function_exists('wi_van_safe_media_url') ? wi_van_safe_media_url($pk['img'] ?? '') : '';
        if ($pt === '' && $pd === '') {
            continue;
        }
        $perks[] = ['title' => $pt, 'desc' => $pd, 'img' => $pi];
    }
}

$faqTitle = trim((string) ($vanPages['vip1_faq_title'] ?? '常见问题'));
$faqDesc = trim((string) ($vanPages['vip1_faq_desc'] ?? ''));
$faqs = [];
if (!empty($vanPages['vip1_faqs']) && is_array($vanPages['vip1_faqs'])) {
    foreach ($vanPages['vip1_faqs'] as $fq) {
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

$rawPageContent = trim(strip_tags((string) $this->content));
$showComments = $this->allow('comment') || intval($this->commentsNum) > 0;
?>
<main id="main" class="site-main inner-main">
    <div class="container page-layout van-page-wrap van-vip-page is-vip-one">
        <header class="van-page-hero is-vip-hero<?php echo $vipBg !== '' ? ' has-cover' : ''; ?>"<?php if ($vipBg !== ''): ?> style="background-image:url('<?php echo wi_esc($vipBg); ?>')"<?php endif; ?>>
            <div class="van-page-hero-inner is-centered">
                <nav class="breadcrumb" aria-label="当前位置">
                    <a href="<?php echo wi_esc(wi_home_url()); ?>">首页</a>
                    <span class="breadcrumb-sep" aria-hidden="true">/</span>
                    <span class="current" aria-current="page"><?php $this->title(); ?></span>
                </nav>
                <h1 class="van-page-title"><?php $this->title(); ?></h1>
                <?php if (!empty($highlights)): ?>
                    <ul class="van-vip1-highlights">
                        <?php foreach ($highlights as $hl): ?>
                            <li>
                                <?php echo wi_icon('check-circle'); ?>
                                <span><?php echo wi_esc($hl['title']); ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </header>

        <?php if (!empty($plans)): ?>
            <section class="van-vip1-plans" aria-label="会员套餐方案">
                <?php foreach ($plans as $idx => $plan): ?>
                    <article class="van-vip1-plan-card<?php echo $idx === 1 ? ' is-featured' : ''; ?>">
                        <div class="van-vip1-plan-head">
                            <h2 class="van-vip1-plan-title"><?php echo wi_esc($plan['title']); ?></h2>
                            <?php if ($plan['price'] !== ''): ?>
                                <div class="van-vip1-plan-price"><?php echo wi_esc($plan['price']); ?></div>
                            <?php endif; ?>
                            <?php if ($plan['desc'] !== ''): ?>
                                <p class="van-vip1-plan-desc"><?php echo wi_esc($plan['desc']); ?></p>
                            <?php endif; ?>
                            <a class="btn <?php echo $idx === 1 ? 'btn-primary' : 'btn-ghost'; ?> van-vip1-plan-cta" href="<?php echo wi_esc($plan['button_link']); ?>">
                                <span><?php echo wi_esc($plan['button_title'] !== '' ? $plan['button_title'] : '立即开通'); ?></span>
                                <?php echo wi_icon('arrow-right'); ?>
                            </a>
                        </div>
                        <?php if ($plan['privilege_html'] !== ''): ?>
                            <div class="van-vip1-plan-body">
                                <?php if ($plan['privilege_title'] !== ''): ?>
                                    <h3 class="van-vip1-priv-title"><?php echo wi_esc($plan['privilege_title']); ?></h3>
                                <?php endif; ?>
                                <div class="van-vip1-priv-list"><?php echo $plan['privilege_html']; ?></div>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <?php if (!empty($perks)): ?>
            <section class="van-vip-section" aria-label="会员尊享特权">
                <div class="van-vip-section-head">
                    <h2><?php echo wi_esc($perksTitle); ?></h2>
                    <?php if ($perksDesc !== ''): ?><p><?php echo wi_esc($perksDesc); ?></p><?php endif; ?>
                </div>
                <div class="van-vip1-perks-grid">
                    <?php foreach ($perks as $pk): ?>
                        <div class="van-vip1-perk-card">
                            <div class="van-vip1-perk-icon">
                                <?php if ($pk['img'] !== ''): ?>
                                    <img src="<?php echo wi_esc($pk['img']); ?>" alt="<?php echo wi_esc($pk['title']); ?>" width="48" height="48" loading="lazy" decoding="async">
                                <?php else: ?>
                                    <?php echo wi_icon('sparkles'); ?>
                                <?php endif; ?>
                            </div>
                            <h3><?php echo wi_esc($pk['title']); ?></h3>
                            <?php if ($pk['desc'] !== ''): ?><p><?php echo wi_esc($pk['desc']); ?></p><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if (!empty($faqs)): ?>
            <section class="van-vip-section" aria-label="常见问题">
                <div class="van-vip-section-head">
                    <h2><?php echo wi_esc($faqTitle); ?></h2>
                    <?php if ($faqDesc !== ''): ?><p><?php echo wi_esc($faqDesc); ?></p><?php endif; ?>
                </div>
                <div class="van-vip-faq-grid">
                    <?php foreach ($faqs as $fq): ?>
                        <article class="van-vip-faq-card">
                            <h3><?php echo wi_icon('info'); ?><span><?php echo wi_esc($fq['title']); ?></span></h3>
                            <p><?php echo nl2br(wi_esc($fq['desc'])); ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if (empty($plans) && empty($perks) && empty($faqs) && $rawPageContent === ''): ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true"><?php echo wi_icon('award'); ?></div>
                <h2>暂未配置 ①号 VIP 页内容</h2>
                <p>可在后台「主题设置 → Van 独立页配置 → ①号 VIP 页」中配置套餐、特权与常见问题。</p>
            </div>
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

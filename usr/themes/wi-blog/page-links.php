<?php
/**
 * 友情链接
 *
 * @package custom
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

$this->need('header.php');

$approvedGroups = [];
$approvedTotal = 0;
$canApplyLink = false;

if (class_exists('\TypechoPlugin\WiAdmin\Db')) {
    try {
        $canApplyLink = (string) \TypechoPlugin\WiAdmin\Db::setting('link_apply_enabled', '1') === '1';
        $linkSvcFile = __TYPECHO_ROOT_DIR__ . '/usr/plugins/WiAdmin/services/LinkService.php';
        if (is_file($linkSvcFile)) {
            require_once $linkSvcFile;
            $approvedGroups = \TypechoPlugin\WiAdmin\Services\LinkService::groupedApprovedLinks();
        } else {
            foreach (\TypechoPlugin\WiAdmin\Db::links('approved') as $row) {
                $g = trim((string) ($row['group_name'] ?? ''));
                if ($g === '') {
                    $g = '默认';
                }
                $approvedGroups[$g][] = $row;
            }
        }
        foreach ($approvedGroups as $items) {
            $approvedTotal += count($items);
        }
    } catch (\Throwable $e) {
        $approvedGroups = [];
        $approvedTotal = 0;
    }
}

$rawPageContent = trim(strip_tags((string) $this->content));
$showComments = $this->allow('comment') || intval($this->commentsNum) > 0;
$linkApplyEndpoint = wi_url('action/wiadmin?do=link-apply');

// 兼容 Van 自助友链封面横幅与申请须知配置（van_pages.links_* 及历史 blinks 嵌套字段）
$vanPages = function_exists('wi_van_pages') ? wi_van_pages() : [];
$vanBlinks = isset($vanPages['blinks']) && is_array($vanPages['blinks']) ? $vanPages['blinks'] : [];
$linksBannerOn = !empty($vanPages['links_banner_on']) || !empty($vanBlinks['is_blinks']);
$linksBannerImg = function_exists('wi_van_safe_media_url')
    ? wi_van_safe_media_url($vanPages['links_banner_img'] ?? ($vanBlinks['blinks_img'] ?? ''))
    : '';
$linksBannerTitle = trim((string) ($vanPages['links_banner_title'] ?? ($vanBlinks['blinks_title'] ?? '')));
$linksBannerSub = trim((string) ($vanPages['links_banner_subtitle'] ?? ($vanBlinks['blinks_ftitle'] ?? '')));
$linksNoticeRaw = trim((string) ($vanPages['links_notice_html'] ?? ($vanBlinks['links_text'] ?? '')));
$linksNoticeHtml = ($linksBannerOn && $linksNoticeRaw !== '')
    ? (function_exists('wi_sanitize_popup_html') ? wi_sanitize_popup_html($linksNoticeRaw) : nl2br(wi_esc($linksNoticeRaw)))
    : '';
$heroHasCover = ($linksBannerOn && $linksBannerImg !== '');
?>
<main id="main" class="site-main inner-main">

    <div class="container page-layout">
        <header class="archive-hero is-page<?php echo $heroHasCover ? ' has-cover' : ''; ?>"<?php if ($heroHasCover): ?> style="background-image:url('<?php echo wi_esc($linksBannerImg); ?>')"<?php endif; ?>>
            <div class="archive-hero-inner">
                <nav class="breadcrumb" aria-label="当前位置">
                    <a href="<?php echo wi_esc(wi_home_url()); ?>">首页</a>
                    <span class="breadcrumb-sep" aria-hidden="true">/</span>
                    <span class="current" aria-current="page"><?php $this->title(); ?></span>
                </nav>

                <div class="archive-head-row">
                    <h1 class="archive-title"><?php echo $linksBannerOn && $linksBannerTitle !== '' ? wi_esc($linksBannerTitle) : wi_esc($this->title); ?></h1>
                    <?php if ($approvedTotal > 0): ?>
                        <span class="archive-count">共 <?php echo $approvedTotal; ?> 位友邻</span>
                    <?php endif; ?>
                </div>
                <p class="archive-desc"><?php echo wi_esc($linksBannerOn && $linksBannerSub !== '' ? $linksBannerSub : '欢迎与持续更新、内容原创的个人博客及技术站点交换友链。'); ?></p>
            </div>
        </header>

        <?php if ($linksNoticeHtml !== ''): ?>
            <section class="van-links-notice-card" aria-label="友链申请须知">
                <div class="van-links-notice-head"><?php echo wi_icon('info'); ?><span>友链申请须知</span></div>
                <div class="van-links-notice-body"><?php echo $linksNoticeHtml; ?></div>
            </section>
        <?php endif; ?>

        <?php if ($approvedTotal > 0): ?>
            <section class="links-wall-wrap" aria-label="友情链接分组卡片">
                <?php foreach ($approvedGroups as $groupName => $groupItems): ?>
                    <div class="links-group">
                        <div class="links-group-head">
                            <h2 class="links-group-title"><?php echo wi_icon('link'); ?><?php echo wi_esc($groupName); ?></h2>
                            <span class="links-group-count"><?php echo count($groupItems); ?></span>
                        </div>
                        <div class="wi-links-wall">
                            <?php foreach ($groupItems as $linkItem): ?>
                                <?php
                                $lName = (string) ($linkItem['name'] ?? '');
                                $lUrl = (string) ($linkItem['url'] ?? '#');
                                $lAvatar = trim((string) ($linkItem['avatar'] ?? ''));
                                $lDesc = trim((string) ($linkItem['description'] ?? ''));
                                $lHost = (string) parse_url($lUrl, PHP_URL_HOST);
                                $lInitial = function_exists('mb_substr') ? mb_substr($lName, 0, 1, 'UTF-8') : substr($lName, 0, 1);
                                ?>
                                <a class="wi-link-item" href="<?php echo wi_esc($lUrl); ?>" target="_blank" rel="noopener noreferrer">
                                    <span class="wi-link-avatar" aria-hidden="true">
                                        <?php if ($lAvatar !== ''): ?>
                                            <img src="<?php echo wi_esc($lAvatar); ?>" alt="" width="40" height="40" loading="lazy">
                                        <?php else: ?>
                                            <span class="wi-link-monogram"><?php echo wi_esc($lInitial !== '' ? $lInitial : '链'); ?></span>
                                        <?php endif; ?>
                                    </span>
                                    <span class="wi-link-body">
                                        <span class="wi-link-top">
                                            <strong class="wi-link-name"><?php echo wi_esc($lName); ?></strong>
                                            <span class="wi-link-ext"><?php echo wi_icon('external-link'); ?></span>
                                        </span>
                                        <?php if ($lDesc !== ''): ?>
                                            <span class="wi-link-desc"><?php echo wi_esc($lDesc); ?></span>
                                        <?php elseif ($lHost !== ''): ?>
                                            <span class="wi-link-desc"><?php echo wi_esc($lHost); ?></span>
                                        <?php endif; ?>
                                    </span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <?php if ($rawPageContent !== '' || $approvedTotal === 0 || $showComments): ?>
            <article class="post-article page-article is-links-page">
                <?php if ($rawPageContent !== '' || $approvedTotal === 0): ?>
                    <div class="post-content entry-content">
                        <?php wi_render_content($this); ?>
                    </div>
                <?php endif; ?>

                <?php if ($showComments): ?>
                    <?php $this->need('comments.php'); ?>
                <?php endif; ?>
            </article>
        <?php endif; ?>

        <?php if ($canApplyLink): ?>
            <details class="link-apply-card">
                <summary class="link-apply-summary">
                    <span class="link-apply-summary-left">
                        <?php echo wi_icon('link'); ?>
                        <span>申请交换友链</span>
                    </span>
                    <span class="link-apply-summary-tip">自助提交，审核后展示</span>
                </summary>
                <div class="link-apply-body">
                    <form class="link-apply-form" id="wiLinkApplyForm" method="post" action="<?php echo wi_esc($linkApplyEndpoint); ?>">
                        <div class="wi-hp-field" aria-hidden="true">
                            <label for="wiLinkHp">请留空</label>
                            <input type="text" id="wiLinkHp" name="website_hp" value="" tabindex="-1" autocomplete="off">
                        </div>
                        <div class="link-apply-grid">
                            <div class="link-apply-field">
                                <label for="wiApplyName">站点名称 <em>*</em></label>
                                <input type="text" id="wiApplyName" name="name" maxlength="80" required placeholder="例如：WiBlog">
                            </div>
                            <div class="link-apply-field">
                                <label for="wiApplyUrl">站点地址 <em>*</em></label>
                                <input type="url" id="wiApplyUrl" name="url" maxlength="255" required placeholder="https://example.com">
                            </div>
                            <div class="link-apply-field">
                                <label for="wiApplyAvatar">站点图标 URL（可选）</label>
                                <input type="url" id="wiApplyAvatar" name="avatar" maxlength="255" placeholder="https://example.com/favicon.png">
                            </div>
                            <div class="link-apply-field">
                                <label for="wiApplyGroup">分类标签</label>
                                <select id="wiApplyGroup" name="group_name">
                                    <option value="技术博客">技术博客</option>
                                    <option value="个人博客">个人博客</option>
                                    <option value="云商伙伴">云商伙伴</option>
                                    <option value="默认">默认</option>
                                </select>
                            </div>
                        </div>
                        <div class="link-apply-field">
                            <label for="wiApplyDesc">站点简介 <em>*</em></label>
                            <input type="text" id="wiApplyDesc" name="description" maxlength="255" required placeholder="一句话介绍你的站点内容（建议 30 字以内）">
                        </div>
                        <div class="link-apply-actions">
                            <button type="submit" class="btn btn-primary" id="wiApplySubmit">提交申请</button>
                            <span class="link-apply-note">请先在贵站添加本站链接后再提交申请。</span>
                        </div>
                        <div class="link-apply-feedback" id="wiApplyFeedback" role="status" aria-live="polite" hidden></div>
                    </form>
                </div>
            </details>
            <script>
            (function () {
              var form = document.getElementById('wiLinkApplyForm');
              if (!form) return;
              var btn = document.getElementById('wiApplySubmit');
              var fb = document.getElementById('wiApplyFeedback');
              function showMsg(ok, text) {
                if (!fb) return;
                fb.hidden = false;
                fb.className = 'link-apply-feedback ' + (ok ? 'is-ok' : 'is-err');
                fb.textContent = text;
              }
              form.addEventListener('submit', function (e) {
                e.preventDefault();
                if (btn) { btn.disabled = true; btn.textContent = '提交中…'; }
                fetch(form.action, {
                  method: 'POST',
                  body: new FormData(form),
                  headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                  credentials: 'same-origin'
                }).then(function (r) { return r.json(); }).then(function (data) {
                  if (data && data.ok) {
                    showMsg(true, data.message || '友链申请已提交，等待站长审核。');
                    form.reset();
                  } else {
                    showMsg(false, (data && data.message) || '提交失败，请检查表单内容。');
                  }
                }).catch(function () {
                  showMsg(false, '网络异常，请稍后重试。');
                }).finally(function () {
                  if (btn) { btn.disabled = false; btn.textContent = '提交申请'; }
                });
              });
            })();
            </script>
        <?php endif; ?>
    </div>

</main>
<?php $this->need('footer.php'); ?>

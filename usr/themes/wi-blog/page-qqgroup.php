<?php
/**
 * QQ群联盟
 *
 * @package custom
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

$this->need('header.php');

$vanPages = function_exists('wi_van_pages') ? wi_van_pages() : [];
$headOn = array_key_exists('qq_head_on', $vanPages) ? (bool) $vanPages['qq_head_on'] : true;
$headBg = function_exists('wi_van_safe_media_url') ? wi_van_safe_media_url($vanPages['qq_head_bg'] ?? '') : '';
$headSub = trim((string) ($vanPages['qq_head_subtitle'] ?? ''));

$rawGroups = isset($vanPages['qq_groups']) && is_array($vanPages['qq_groups']) ? $vanPages['qq_groups'] : [];
$groups = [];
foreach ($rawGroups as $g) {
    if (!is_array($g)) {
        continue;
    }
    $gTitle = trim((string) ($g['title'] ?? ($g['qq_group_title'] ?? '')));
    $gNum = trim((string) ($g['num'] ?? ($g['qq_group_num'] ?? '')));
    $gPeople = trim((string) ($g['people'] ?? ($g['qq_group_people'] ?? '')));
    $gHref = function_exists('wi_van_safe_url') ? wi_van_safe_url($g['href'] ?? ($g['qq_group_href'] ?? '')) : '';
    $gImg = function_exists('wi_van_safe_media_url') ? wi_van_safe_media_url($g['img'] ?? ($g['qq_group_img'] ?? '')) : '';
    if ($gTitle === '' && $gNum === '') {
        continue;
    }
    $groups[] = [
        'title'  => $gTitle !== '' ? $gTitle : ('交流群 ' . $gNum),
        'num'    => $gNum,
        'people' => $gPeople,
        'href'   => $gHref,
        'img'    => $gImg,
    ];
}

$rawNotes = isset($vanPages['qq_footer_notes']) && is_array($vanPages['qq_footer_notes']) ? $vanPages['qq_footer_notes'] : [];
$footerNotes = [];
foreach ($rawNotes as $n) {
    if (!is_array($n)) {
        continue;
    }
    $nt = trim((string) ($n['title'] ?? ($n['qq_group_foot_title'] ?? '')));
    $nx = trim((string) ($n['text'] ?? ($n['qq_group_foot_text'] ?? '')));
    if ($nt === '' && $nx === '') {
        continue;
    }
    $footerNotes[] = [
        'title' => $nt !== '' ? $nt : '入群须知',
        'text'  => function_exists('wi_sanitize_popup_html') ? wi_sanitize_popup_html($nx) : nl2br(wi_esc($nx)),
    ];
}

$rawPageContent = trim(strip_tags((string) $this->content));
$showComments = $this->allow('comment') || intval($this->commentsNum) > 0;
?>
<main id="main" class="site-main inner-main">
    <div class="container page-layout van-page-wrap">
        <?php if ($headOn): ?>
            <header class="van-page-hero<?php echo $headBg !== '' ? ' has-cover' : ''; ?>"<?php if ($headBg !== ''): ?> style="background-image:url('<?php echo wi_esc($headBg); ?>')"<?php endif; ?>>
                <div class="van-page-hero-inner">
                    <nav class="breadcrumb" aria-label="当前位置">
                        <a href="<?php echo wi_esc(wi_home_url()); ?>">首页</a>
                        <span class="breadcrumb-sep" aria-hidden="true">/</span>
                        <span class="current" aria-current="page"><?php $this->title(); ?></span>
                    </nav>
                    <div class="van-page-hero-head">
                        <h1 class="van-page-title"><?php $this->title(); ?></h1>
                        <?php if (!empty($groups)): ?>
                            <span class="van-page-pill">共 <?php echo count($groups); ?> 个交流群</span>
                        <?php endif; ?>
                    </div>
                    <?php if ($headSub !== ''): ?>
                        <p class="van-page-sub"><?php echo wi_esc($headSub); ?></p>
                    <?php endif; ?>
                </div>
            </header>
        <?php endif; ?>

        <?php if (!empty($groups)): ?>
            <section class="van-qq-grid" aria-label="QQ群列表">
                <?php foreach ($groups as $g): ?>
                    <?php
                    $initial = function_exists('mb_substr') ? mb_substr($g['title'], 0, 1, 'UTF-8') : substr($g['title'], 0, 1);
                    ?>
                    <article class="van-qq-card">
                        <div class="van-qq-top">
                            <span class="van-qq-avatar" aria-hidden="true">
                                <?php if ($g['img'] !== ''): ?>
                                    <img src="<?php echo wi_esc($g['img']); ?>" alt="<?php echo wi_esc($g['title']); ?>" width="56" height="56" loading="lazy" decoding="async">
                                <?php else: ?>
                                    <span class="van-qq-monogram"><?php echo wi_esc($initial !== '' ? $initial : '群'); ?></span>
                                <?php endif; ?>
                            </span>
                            <div class="van-qq-info">
                                <h2 class="van-qq-name"><?php echo wi_esc($g['title']); ?></h2>
                                <div class="van-qq-badges">
                                    <?php if ($g['num'] !== ''): ?>
                                        <span class="van-qq-num">群号 <?php echo wi_esc($g['num']); ?></span>
                                    <?php endif; ?>
                                    <?php if ($g['people'] !== ''): ?>
                                        <span class="van-qq-people"><?php echo wi_icon('user'); ?><?php echo wi_esc($g['people']); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="van-qq-actions">
                            <?php if ($g['num'] !== ''): ?>
                                <button type="button" class="btn btn-ghost btn-sm van-copy-text" data-copy-text="<?php echo wi_esc($g['num']); ?>">
                                    <?php echo wi_icon('copy'); ?><span>复制群号</span>
                                </button>
                            <?php endif; ?>
                            <?php if ($g['href'] !== ''): ?>
                                <a class="btn btn-primary btn-sm" href="<?php echo wi_esc($g['href']); ?>" target="_blank" rel="noopener noreferrer nofollow">
                                    <span>加入 QQ 群</span><?php echo wi_icon('external-link'); ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php elseif ($rawPageContent === ''): ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true"><?php echo wi_icon('user'); ?></div>
                <h2>暂未配置交流群</h2>
                <p>可在后台「主题设置 → Van 独立页配置 → QQ 群联盟」中添加群组卡片。</p>
            </div>
        <?php endif; ?>

        <?php if (!empty($footerNotes)): ?>
            <section class="van-qq-notes" aria-label="入群说明与申请条件">
                <?php foreach ($footerNotes as $note): ?>
                    <div class="van-qq-note-block">
                        <h3 class="van-qq-note-title"><?php echo wi_icon('info'); ?><span><?php echo wi_esc($note['title']); ?></span></h3>
                        <div class="van-qq-note-text"><?php echo $note['text']; ?></div>
                    </div>
                <?php endforeach; ?>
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
<script>
(function(){
  document.addEventListener('click',function(e){
    var btn=e.target&&e.target.closest?e.target.closest('.van-copy-text'):null;
    if(!btn)return;
    var val=btn.getAttribute('data-copy-text')||'';
    if(!val)return;
    var done=function(){
      var sp=btn.querySelector('span');
      var orig=sp?sp.textContent:'';
      if(sp){sp.textContent='已复制';setTimeout(function(){sp.textContent=orig;},1600);}
    };
    if(navigator.clipboard&&navigator.clipboard.writeText){
      navigator.clipboard.writeText(val).then(done).catch(function(){});
    }else{
      var ta=document.createElement('textarea');ta.value=val;ta.style.position='fixed';ta.style.opacity='0';
      document.body.appendChild(ta);ta.select();try{document.execCommand('copy');done();}catch(err){}
      document.body.removeChild(ta);
    }
  });
})();
</script>
<?php $this->need('footer.php'); ?>

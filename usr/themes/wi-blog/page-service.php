<?php
/**
 * 联系客服
 *
 * @package custom
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

$this->need('header.php');

$vanPages = function_exists('wi_van_pages') ? wi_van_pages() : [];
$svcBg = function_exists('wi_van_safe_media_url') ? wi_van_safe_media_url($vanPages['service_bg'] ?? '') : '';
$svcTitle = trim((string) ($vanPages['service_title'] ?? ''));
if ($svcTitle === '') {
    $svcTitle = trim((string) $this->title);
}
$svcSubtitle = trim((string) ($vanPages['service_subtitle'] ?? ''));
if ($svcSubtitle === '') {
    $svcSubtitle = '如有售前咨询、售后支持或商务合作需求，欢迎通过以下方式随时联系我们。';
}

$salesTitle = trim((string) ($vanPages['service_sales_title'] ?? '销售与售后咨询'));
$bizTitle = trim((string) ($vanPages['service_biz_title'] ?? '商务与合作咨询'));

$normalizeAgents = static function ($list): array {
    if (!is_array($list)) {
        return [];
    }
    $out = [];
    foreach ($list as $row) {
        if (!is_array($row)) {
            continue;
        }
        $name = trim((string) ($row['name'] ?? ($row['service_name'] ?? '')));
        $qq = trim((string) ($row['qq'] ?? ($row['service_qq'] ?? '')));
        $wx = trim((string) ($row['wx'] ?? ($row['service_wx'] ?? '')));
        $biz = trim((string) ($row['business'] ?? ($row['service_business'] ?? '')));
        if ($name === '' && $qq === '' && $wx === '') {
            continue;
        }
        $out[] = [
            'name'     => $name !== '' ? $name : '在线客服',
            'qq'       => $qq,
            'wx'       => $wx,
            'business' => $biz,
        ];
    }
    return $out;
};

$salesList = $normalizeAgents($vanPages['service_sales_list'] ?? []);
$bizList = $normalizeAgents($vanPages['service_biz_list'] ?? []);

$renderServiceTable = static function (string $sectionTitle, array $rows, string $sectionId) {
    if (empty($rows)) {
        return;
    }
    ?>
    <section class="van-service-section" id="<?php echo wi_esc($sectionId); ?>">
        <div class="van-service-head">
            <h2 class="van-service-title"><?php echo wi_icon('comment'); ?><span><?php echo wi_esc($sectionTitle); ?></span></h2>
            <span class="van-service-count"><?php echo count($rows); ?> 位专员</span>
        </div>
        <div class="van-service-table-wrap">
            <table class="van-service-table">
                <thead>
                    <tr>
                        <th>客服昵称</th>
                        <th>QQ 号码</th>
                        <th>微信号</th>
                        <th>负责业务</th>
                        <th>快捷沟通</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $agent): ?>
                        <?php $qqDigits = preg_replace('/[^0-9]/', '', $agent['qq']); ?>
                        <tr>
                            <td data-label="客服昵称"><strong class="van-agent-name"><?php echo wi_esc($agent['name']); ?></strong></td>
                            <td data-label="QQ 号码">
                                <?php if ($agent['qq'] !== ''): ?>
                                    <button type="button" class="van-inline-copy" data-copy-text="<?php echo wi_esc($agent['qq']); ?>" title="点击复制 QQ">
                                        <span><?php echo wi_esc($agent['qq']); ?></span><?php echo wi_icon('copy'); ?>
                                    </button>
                                <?php else: ?>
                                    <span class="van-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="微信号">
                                <?php if ($agent['wx'] !== ''): ?>
                                    <button type="button" class="van-inline-copy" data-copy-text="<?php echo wi_esc($agent['wx']); ?>" title="点击复制微信">
                                        <span><?php echo wi_esc($agent['wx']); ?></span><?php echo wi_icon('copy'); ?>
                                    </button>
                                <?php else: ?>
                                    <span class="van-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="负责业务"><?php echo $agent['business'] !== '' ? wi_esc($agent['business']) : '<span class="van-muted">综合咨询</span>'; ?></td>
                            <td data-label="快捷沟通">
                                <?php if ($qqDigits !== ''): ?>
                                    <a class="btn btn-primary btn-sm" href="<?php echo wi_esc('https://wpa.qq.com/msgrd?v=3&uin=' . $qqDigits . '&site=qq&menu=yes'); ?>" target="_blank" rel="noopener noreferrer nofollow">
                                        <span>QQ 咨询</span><?php echo wi_icon('external-link'); ?>
                                    </a>
                                <?php elseif ($agent['wx'] !== ''): ?>
                                    <button type="button" class="btn btn-ghost btn-sm van-inline-copy" data-copy-text="<?php echo wi_esc($agent['wx']); ?>">
                                        <?php echo wi_icon('copy'); ?><span>复制微信</span>
                                    </button>
                                <?php else: ?>
                                    <span class="van-muted">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php
};

$rawPageContent = trim(strip_tags((string) $this->content));
$showComments = $this->allow('comment') || intval($this->commentsNum) > 0;
?>
<main id="main" class="site-main inner-main">
    <div class="container page-layout van-page-wrap">
        <header class="van-page-hero is-service<?php echo $svcBg !== '' ? ' has-cover' : ''; ?>"<?php if ($svcBg !== ''): ?> style="background-image:url('<?php echo wi_esc($svcBg); ?>')"<?php endif; ?>>
            <div class="van-page-hero-inner">
                <nav class="breadcrumb" aria-label="当前位置">
                    <a href="<?php echo wi_esc(wi_home_url()); ?>">首页</a>
                    <span class="breadcrumb-sep" aria-hidden="true">/</span>
                    <span class="current" aria-current="page"><?php $this->title(); ?></span>
                </nav>
                <h1 class="van-page-title"><?php echo wi_esc($svcTitle); ?></h1>
                <p class="van-page-sub"><?php echo wi_esc($svcSubtitle); ?></p>
                <?php if (!empty($salesList) || !empty($bizList)): ?>
                    <div class="van-hero-actions">
                        <a class="btn btn-primary" href="#vanServiceContact"><?php echo wi_icon('comment'); ?><span>在线沟通</span></a>
                    </div>
                <?php endif; ?>
            </div>
        </header>

        <div id="vanServiceContact" class="van-service-groups">
            <?php
            $renderServiceTable($salesTitle, $salesList, 'vanServiceSales');
            $renderServiceTable($bizTitle, $bizList, 'vanServiceBiz');
            ?>
            <?php if (empty($salesList) && empty($bizList) && $rawPageContent === ''): ?>
                <div class="empty-state">
                    <div class="empty-state-icon" aria-hidden="true"><?php echo wi_icon('comment'); ?></div>
                    <h2>暂未配置客服人员</h2>
                    <p>可在后台「主题设置 → Van 独立页配置 → 联系客服」中添加销售与商务联系方式。</p>
                </div>
            <?php endif; ?>
        </div>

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
    var btn=e.target&&e.target.closest?e.target.closest('.van-inline-copy'):null;
    if(!btn)return;
    var val=btn.getAttribute('data-copy-text')||'';
    if(!val)return;
    var done=function(){
      var sp=btn.querySelector('span');
      var orig=sp?sp.textContent:'';
      if(sp){sp.textContent='已复制';setTimeout(function(){sp.textContent=orig;},1500);}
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

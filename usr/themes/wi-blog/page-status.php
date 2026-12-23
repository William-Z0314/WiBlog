<?php
/**
 * 服务器探针
 *
 * @package custom
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

$this->need('header.php');

$probeEndpoint = wi_url('action/wiadmin?do=probe-data');
$isAdmin = false;
$adminConfigUrl = '';
try {
    $user = \Widget\User::alloc();
    if ($user->pass('administrator', true)) {
        $isAdmin = true;
        $adminConfigUrl = \Utils\Helper::url('WiAdmin/panels/integrations.php');
    }
} catch (\Throwable $e) {
    $isAdmin = false;
}

$initialData = [
    'ok'         => true,
    'enabled'    => false,
    'configured' => false,
    'updated'    => time(),
    'nodes'      => [],
    'message'    => '尚未启用或配置服务器探针。',
];

$probeSvcFile = __TYPECHO_ROOT_DIR__ . '/usr/plugins/WiAdmin/services/ProbeService.php';
if (class_exists('\TypechoPlugin\WiAdmin\Db') && is_file($probeSvcFile)) {
    try {
        require_once $probeSvcFile;
        $initialData = \TypechoPlugin\WiAdmin\Services\ProbeService::getPublicData(false);
    } catch (\Throwable $e) {
        // 降级空态
    }
}

$nodes = isset($initialData['nodes']) && is_array($initialData['nodes']) ? $initialData['nodes'] : [];
$totalNodes = count($nodes);
$onlineNodes = 0;
foreach ($nodes as $n) {
    if (!empty($n['online'])) {
        $onlineNodes++;
    }
}
$offlineNodes = max(0, $totalNodes - $onlineNodes);
$rawPageContent = trim(strip_tags((string) $this->content));
$initialJson = json_encode($initialData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if (!is_string($initialJson)) {
    $initialJson = '{}';
}
$initialJson = str_replace('</', '<\/', $initialJson);
?>
<main id="main" class="site-main inner-main">

    <div class="container archive-hero-wrap">
        <header class="archive-hero is-status">
            <div class="archive-hero-inner">
                <nav class="breadcrumb" aria-label="当前位置">
                    <a href="<?php echo wi_esc(wi_home_url()); ?>">首页</a>
                    <span class="breadcrumb-sep" aria-hidden="true">/</span>
                    <span class="current" aria-current="page"><?php $this->title(); ?></span>
                </nav>

                <div class="probe-hero-row">
                    <div class="archive-head-row">
                        <h1 class="archive-title"><?php $this->title(); ?></h1>
                        <span class="probe-live-badge<?php echo $totalNodes > 0 && $offlineNodes === 0 ? ' is-healthy' : ($offlineNodes > 0 ? ' is-warn' : ''); ?>" id="probeGlobalBadge">
                            <span class="probe-dot" aria-hidden="true"></span>
                            <span id="probeGlobalText"><?php echo $totalNodes === 0 ? '等待配置' : ($offlineNodes === 0 ? '全部节点正常' : ($offlineNodes . ' 个节点离线')); ?></span>
                        </span>
                    </div>

                    <div class="probe-controls">
                        <span class="probe-updated" id="probeUpdated">更新于 <?php echo wi_esc(date('H:i:s', intval($initialData['updated'] ?? time()))); ?></span>
                        <label class="probe-auto-toggle">
                            <input type="checkbox" id="probeAutoRefresh" checked>
                            <span>30秒自动刷新</span>
                        </label>
                        <button type="button" class="btn btn-ghost btn-sm" id="probeRefreshBtn">
                            <?php echo wi_icon('activity'); ?>
                            <span>刷新</span>
                        </button>
                    </div>
                </div>
            </div>
        </header>
    </div>

    <section class="container archive-content probe-dashboard" id="probeDashboard" data-endpoint="<?php echo wi_esc($probeEndpoint); ?>" data-admin="<?php echo $isAdmin ? '1' : '0'; ?>">
        <div class="probe-summary-grid">
            <div class="probe-summary-card">
                <span class="probe-summary-label">总节点数</span>
                <strong class="probe-summary-val" id="probeTotal"><?php echo $totalNodes; ?></strong>
            </div>
            <div class="probe-summary-card is-online">
                <span class="probe-summary-label">在线节点</span>
                <strong class="probe-summary-val" id="probeOnline"><?php echo $onlineNodes; ?></strong>
            </div>
            <div class="probe-summary-card is-offline">
                <span class="probe-summary-label">离线节点</span>
                <strong class="probe-summary-val" id="probeOffline"><?php echo $offlineNodes; ?></strong>
            </div>
            <div class="probe-summary-card">
                <span class="probe-summary-label">在线率</span>
                <strong class="probe-summary-val" id="probeRate"><?php echo $totalNodes > 0 ? round(($onlineNodes / $totalNodes) * 100) . '%' : '—'; ?></strong>
            </div>
        </div>

        <div class="probe-grid" id="probeGrid" aria-live="polite"></div>

        <div class="probe-empty empty-state" id="probeEmpty"<?php echo $totalNodes > 0 ? ' hidden' : ''; ?>>
            <div class="empty-state-icon" aria-hidden="true"><?php echo wi_icon('server'); ?></div>
            <h2 id="probeEmptyTitle"><?php echo empty($initialData['configured']) ? '探针尚未配置' : '暂无节点数据'; ?></h2>
            <p id="probeEmptyMsg"><?php echo wi_esc((string) ($initialData['message'] ?? '请在后台「运营中心 → 集成扩展」中启用探针并填写哪吒 / Komari / Beszel / 自定义 JSON 数据源。')); ?></p>
            <div class="empty-state-actions">
                <?php if ($isAdmin && $adminConfigUrl !== ''): ?>
                    <a class="btn btn-primary" href="<?php echo wi_esc($adminConfigUrl); ?>">前往后台配置探针</a>
                <?php endif; ?>
                <a class="btn btn-ghost" href="<?php echo wi_esc(wi_home_url()); ?>"><?php echo wi_icon('home'); ?>返回首页</a>
            </div>
        </div>

        <?php if ($rawPageContent !== ''): ?>
            <article class="post-article page-article probe-notes">
                <div class="post-content entry-content">
                    <?php wi_render_content($this); ?>
                </div>
            </article>
        <?php endif; ?>
    </section>

    <script>
    (function () {
      var initial = <?php echo $initialJson; ?>;
      var root = document.getElementById('probeDashboard');
      var grid = document.getElementById('probeGrid');
      var emptyBox = document.getElementById('probeEmpty');
      var emptyTitle = document.getElementById('probeEmptyTitle');
      var emptyMsg = document.getElementById('probeEmptyMsg');
      var elTotal = document.getElementById('probeTotal');
      var elOnline = document.getElementById('probeOnline');
      var elOffline = document.getElementById('probeOffline');
      var elRate = document.getElementById('probeRate');
      var elBadge = document.getElementById('probeGlobalBadge');
      var elBadgeText = document.getElementById('probeGlobalText');
      var elUpdated = document.getElementById('probeUpdated');
      var btnRefresh = document.getElementById('probeRefreshBtn');
      var chkAuto = document.getElementById('probeAutoRefresh');
      if (!root || !grid) return;

      var endpoint = root.getAttribute('data-endpoint') || '/action/wiadmin?do=probe-data';
      var isAdmin = root.getAttribute('data-admin') === '1';
      var timer = null;

      function esc(str) {
        return String(str == null ? '' : str)
          .replace(/&/g, '&amp;')
          .replace(/</g, '&lt;')
          .replace(/>/g, '&gt;')
          .replace(/"/g, '&quot;')
          .replace(/'/g, '&#39;');
      }

      function fmtBytes(bps) {
        var n = Number(bps) || 0;
        if (n <= 0) return '0 B/s';
        if (n < 1024) return n.toFixed(0) + ' B/s';
        if (n < 1048576) return (n / 1024).toFixed(1) + ' KB/s';
        return (n / 1048576).toFixed(2) + ' MB/s';
      }

      function fmtUptime(sec) {
        var s = Math.max(0, Math.floor(Number(sec) || 0));
        if (s === 0) return '—';
        var d = Math.floor(s / 86400);
        var h = Math.floor((s % 86400) / 3600);
        var m = Math.floor((s % 3600) / 60);
        if (d > 0) return d + '天 ' + h + '时';
        if (h > 0) return h + '时 ' + m + '分';
        return m + '分';
      }

      function fmtTime(ts) {
        var dt = ts ? new Date(Number(ts) * 1000) : new Date();
        function pad(n) { return n < 10 ? '0' + n : String(n); }
        return pad(dt.getHours()) + ':' + pad(dt.getMinutes()) + ':' + pad(dt.getSeconds());
      }

      function barTone(pct) {
        var v = Number(pct) || 0;
        if (v >= 85) return 'is-high';
        if (v >= 60) return 'is-mid';
        return 'is-low';
      }

      function renderBar(label, val) {
        var num = Math.max(0, Math.min(100, Number(val) || 0));
        return '<div class="probe-metric">'
          + '<div class="probe-metric-row"><span>' + esc(label) + '</span><strong>' + num.toFixed(1) + '%</strong></div>'
          + '<div class="probe-bar"><span class="probe-bar-fill ' + barTone(num) + '" style="width:' + num.toFixed(1) + '%"></span></div>'
          + '</div>';
      }

      function render(data) {
        var nodes = (data && Array.isArray(data.nodes)) ? data.nodes : [];
        var total = nodes.length;
        var online = 0;
        for (var i = 0; i < total; i++) {
          if (nodes[i] && nodes[i].online) online++;
        }
        var offline = Math.max(0, total - online);

        if (elTotal) elTotal.textContent = String(total);
        if (elOnline) elOnline.textContent = String(online);
        if (elOffline) elOffline.textContent = String(offline);
        if (elRate) elRate.textContent = total > 0 ? (Math.round((online / total) * 100) + '%') : '—';
        if (elUpdated) elUpdated.textContent = '更新于 ' + fmtTime(data && data.updated);

        if (elBadge && elBadgeText) {
          elBadge.className = 'probe-live-badge' + (total === 0 ? '' : (offline === 0 ? ' is-healthy' : ' is-warn'));
          elBadgeText.textContent = total === 0 ? '等待配置' : (offline === 0 ? '全部节点正常' : (offline + ' 个节点离线'));
        }

        if (total === 0) {
          grid.innerHTML = '';
          if (emptyBox) emptyBox.hidden = false;
          if (emptyTitle) emptyTitle.textContent = (data && data.configured === false) ? '探针尚未配置' : '暂无节点数据';
          if (emptyMsg && data && data.message) emptyMsg.textContent = data.message;
          return;
        }

        if (emptyBox) emptyBox.hidden = true;
        var html = [];
        for (var j = 0; j < total; j++) {
          var n = nodes[j] || {};
          var isOn = !!n.online;
          var region = n.region ? '<span class="probe-region">' + esc(n.region) + '</span>' : '';
          var latency = Number(n.latency) > 0 ? '<span class="probe-latency">' + esc(n.latency) + ' ms</span>' : '';
          var loadText = n.load !== undefined && n.load !== '' ? esc(n.load) : '—';

          html.push(
            '<article class="probe-card ' + (isOn ? 'is-online' : 'is-offline') + '">'
            + '<div class="probe-card-head">'
            + '<div class="probe-card-title-wrap">'
            + '<span class="probe-dot" aria-hidden="true"></span>'
            + '<h2 class="probe-card-name">' + esc(n.name || ('节点 #' + (j + 1))) + '</h2>'
            + region
            + '</div>'
            + '<div class="probe-card-right">' + latency + '<span class="probe-state-tag">' + (isOn ? '在线' : '离线') + '</span></div>'
            + '</div>'
            + '<div class="probe-metrics">'
            + renderBar('CPU', n.cpu)
            + renderBar('内存', n.mem)
            + renderBar('硬盘', n.disk)
            + '</div>'
            + '<div class="probe-card-foot">'
            + '<span>负载 <strong>' + loadText + '</strong></span>'
            + '<span>网络 <strong>↓' + esc(fmtBytes(n.net_in)) + ' / ↑' + esc(fmtBytes(n.net_out)) + '</strong></span>'
            + '<span>在线 <strong>' + esc(fmtUptime(n.uptime)) + '</strong></span>'
            + '</div>'
            + '</article>'
          );
        }
        grid.innerHTML = html.join('');
      }

      function fetchData(force) {
        if (btnRefresh) btnRefresh.disabled = true;
        var url = endpoint + (force && isAdmin ? '&force=1' : '');
        fetch(url, {
          headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          credentials: 'same-origin'
        }).then(function (r) { return r.json(); }).then(function (data) {
          render(data);
        }).catch(function () {
          if (elUpdated) elUpdated.textContent = '刷新失败';
        }).finally(function () {
          if (btnRefresh) btnRefresh.disabled = false;
        });
      }

      function scheduleAuto() {
        if (timer) { clearInterval(timer); timer = null; }
        if (chkAuto && chkAuto.checked) {
          timer = setInterval(function () {
            if (!document.hidden) fetchData(false);
          }, 30000);
        }
      }

      render(initial);
      scheduleAuto();

      if (btnRefresh) {
        btnRefresh.addEventListener('click', function () { fetchData(true); });
      }
      if (chkAuto) {
        chkAuto.addEventListener('change', scheduleAuto);
      }
    })();
    </script>

</main>
<?php $this->need('footer.php'); ?>

<?php

namespace TypechoPlugin\WiAdmin;

use Typecho\Date as TypechoDate;
use Typecho\Db as TypechoDb;
use Typecho\Router;
use Typecho\Widget\Exception as WidgetException;
use Widget\Base;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * WiAdmin 公开路由入口：
 * - /sitemap.xml  -> RouteAction::sitemap()
 * - /go/[slug]    -> RouteAction::go()
 * - /go-link      -> RouteAction::goLink()
 */
class RouteAction extends Base
{
    /**
     * 输出标准 UTF-8 XML 站点地图（10 分钟文件缓存）
     */
    public function sitemap(): void
    {
        $xml = Db::cacheGet('sitemap_xml');
        if (!is_string($xml) || $xml === '') {
            $xml = $this->buildSitemapXml();
            Db::cacheSet('sitemap_xml', $xml, 600);
        }

        $this->response->setHeader('X-Content-Type-Options', 'nosniff');
        $this->response->setHeader('Cache-Control', 'public, max-age=600');
        $this->response->throwContent($xml, 'application/xml');
    }

    /**
     * 返利短链跳转与外链安全中转页（/go/<slug>）
     */
    public function go(): void
    {
        Db::ensureTables();

        $slug = trim((string) $this->request->get('slug', ''));
        if ($slug === '' || !preg_match('/^[a-zA-Z0-9_\-]{1,80}$/', $slug)) {
            throw new WidgetException('短链不存在', 404);
        }

        $link = Db::shortlinkBySlug($slug);
        if (!$link || empty($link['enabled'])) {
            throw new WidgetException('短链不存在或已停用', 404);
        }

        $targetUrl = trim((string) ($link['target_url'] ?? ''));
        if ($targetUrl === '' || !preg_match('#^https?://#i', $targetUrl)) {
            throw new WidgetException('短链目标地址无效', 404);
        }

        $refererUrl = substr((string) $this->request->getReferer(), 0, 500);
        $refererCid = max(0, (int) $this->request->get('cid', 0));
        $ip = substr((string) $this->request->getIp(), 0, 45);
        Db::recordShortlinkHit((int) $link['id'], $refererCid, $refererUrl, $ip);

        $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->response->setHeader('Referrer-Policy', 'no-referrer-when-downgrade');
        $this->response->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate');

        $mode = (string) ($link['mode'] ?? 'redirect');
        if ($mode !== 'interstitial') {
            $this->response->redirect($targetUrl, false);
            return;
        }

        $html = $this->renderInterstitial($link, $targetUrl);
        $this->response->throwContent($html, 'text/html; charset=utf-8');
    }

    /**
     * 外链白名单安全中转页：/go-link?u=<url_safe_base64>&sig=<hmac24>
     * 严格验签 + 仅允许 http/https + HTML 转义，彻底杜绝反射 XSS 与开放跳转钓鱼。
     */
    public function goLink(): void
    {
        $u = trim((string) $this->request->get('u', ''));
        $sig = trim((string) $this->request->get('sig', ''));

        if ($u === '' || $sig === '' || strlen($u) > 2048 || !preg_match('/^[A-Za-z0-9\-_]+$/', $u) || !preg_match('/^[a-fA-F0-9]{24}$/', $sig)) {
            throw new WidgetException('外链参数无效或签名缺失', 403);
        }

        $expected = substr(hash_hmac('sha256', $u, Db::securityKey()), 0, 24);
        if (!hash_equals($expected, strtolower($sig))) {
            throw new WidgetException('外链签名校验失败', 403);
        }

        $b64 = strtr($u, '-_', '+/');
        $pad = strlen($b64) % 4;
        if ($pad > 0) {
            $b64 .= str_repeat('=', 4 - $pad);
        }
        $targetUrl = base64_decode($b64, true);
        if (!is_string($targetUrl)) {
            throw new WidgetException('外链地址解码失败', 400);
        }
        $targetUrl = trim($targetUrl);
        $parsed = @parse_url($targetUrl);
        $scheme = is_array($parsed) ? strtolower((string) ($parsed['scheme'] ?? '')) : '';
        $host = is_array($parsed) ? trim((string) ($parsed['host'] ?? '')) : '';
        if (($scheme !== 'http' && $scheme !== 'https') || $host === '' || preg_match('/[\x00-\x1F\x7F\s<>"\']/', $targetUrl)) {
            throw new WidgetException('目标外链协议或格式不被允许', 400);
        }

        $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->response->setHeader('Referrer-Policy', 'no-referrer-when-downgrade');
        $this->response->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate');
        $this->response->setHeader('X-Content-Type-Options', 'nosniff');

        $html = $this->renderGoLinkPage($targetUrl, $host);
        $this->response->throwContent($html, 'text/html; charset=utf-8');
    }

    private function renderGoLinkPage(string $targetUrl, string $host): string
    {
        $siteTitle = htmlspecialchars((string) $this->options->title, ENT_QUOTES, 'UTF-8');
        $siteUrl = htmlspecialchars((string) $this->options->siteUrl, ENT_QUOTES, 'UTF-8');
        $escHost = htmlspecialchars($host, ENT_QUOTES, 'UTF-8');
        $escUrl = htmlspecialchars($targetUrl, ENT_QUOTES, 'UTF-8');

        return <<<HTML
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>即将离开 {$siteTitle} - 安全跳转提示</title>
<style>
:root{--bg:#f5f7fa;--card:#ffffff;--border:#e5e7eb;--text:#111827;--muted:#6b7280;--accent:#2563eb;--accent-hover:#1d4ed8;--warn-bg:#fffbeb;--warn-bd:#fde68a;--warn-fg:#92400e;}
@media (prefers-color-scheme:dark){:root{--bg:#0f172a;--card:#1e293b;--border:#334155;--text:#f1f5f9;--muted:#94a3b8;--accent:#3b82f6;--accent-hover:#60a5fa;--warn-bg:rgba(245,158,11,.12);--warn-bd:rgba(245,158,11,.35);--warn-fg:#fcd34d;}}
html[data-theme="dark"]{--bg:#0f172a;--card:#1e293b;--border:#334155;--text:#f1f5f9;--muted:#94a3b8;--accent:#3b82f6;--accent-hover:#60a5fa;--warn-bg:rgba(245,158,11,.12);--warn-bd:rgba(245,158,11,.35);--warn-fg:#fcd34d;}
html[data-theme="light"]{--bg:#f5f7fa;--card:#ffffff;--border:#e5e7eb;--text:#111827;--muted:#6b7280;--accent:#2563eb;--accent-hover:#1d4ed8;--warn-bg:#fffbeb;--warn-bd:#fde68a;--warn-fg:#92400e;}
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px;background:var(--bg);color:var(--text);font:14px/1.6 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"PingFang SC","Microsoft YaHei",sans-serif}
.gl-card{width:100%;max-width:500px;background:var(--card);border:1px solid var(--border);border-radius:12px;padding:28px 26px;box-shadow:0 12px 32px rgba(15,23,42,.08)}
.gl-site{font-size:12px;color:var(--muted);text-decoration:none;display:inline-block;margin-bottom:10px}
h1{font-size:18px;line-height:1.4;margin:0 0 10px}
.gl-warn{padding:10px 12px;border-radius:8px;background:var(--warn-bg);border:1px solid var(--warn-bd);color:var(--warn-fg);font-size:13px;margin:0 0 14px}
.gl-url{padding:10px 12px;border-radius:8px;background:var(--bg);border:1px solid var(--border);font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;word-break:break-all;color:var(--text);margin-bottom:18px}
.gl-actions{display:flex;gap:10px;align-items:center}
.gl-btn{display:inline-flex;align-items:center;justify-content:center;padding:9px 18px;border-radius:8px;font-size:13px;font-weight:500;text-decoration:none;border:1px solid var(--border);color:var(--text);background:transparent;cursor:pointer}
.gl-btn-primary{background:var(--accent);border-color:var(--accent);color:#fff;flex:1}
.gl-btn-primary:hover{background:var(--accent-hover)}
</style>
<script>
try{var t=localStorage.getItem('wi-theme');if(t==='dark'||t==='light'){document.documentElement.setAttribute('data-theme',t);}}catch(e){}
</script>
</head>
<body>
<main class="gl-card">
  <a class="gl-site" href="{$siteUrl}">{$siteTitle} · 外链安全提示</a>
  <h1>即将离开本站前往第三方站点</h1>
  <p class="gl-warn">目标域名为 <strong>{$escHost}</strong>，不属于本站受控范围，请注意保护个人账号与财产安全。</p>
  <div class="gl-url">{$escUrl}</div>
  <div class="gl-actions">
    <a class="gl-btn gl-btn-primary" href="{$escUrl}" rel="nofollow noopener noreferrer">继续访问</a>
    <a class="gl-btn" href="{$siteUrl}" onclick="if(history.length>1){history.back();return false;}">返回上一页</a>
  </div>
</main>
</body>
</html>
HTML;
    }

    private function buildSitemapXml(): string
    {
        $db = $this->db;
        $index = (string) $this->options->index;
        $siteUrl = rtrim((string) $this->options->siteUrl, '/') . '/';
        $now = time();

        $posts = $db->fetchAll(
            $db->select('cid', 'slug', 'created', 'modified', 'type')
                ->from('table.contents')
                ->where('type = ?', 'post')
                ->where('status = ?', 'publish')
                ->where("password IS NULL OR password = ''")
                ->where('created <= ?', $now)
                ->order('modified', TypechoDb::SORT_DESC)
                ->limit(5000)
        ) ?: [];

        $pages = $db->fetchAll(
            $db->select('cid', 'slug', 'created', 'modified', 'type')
                ->from('table.contents')
                ->where('type = ?', 'page')
                ->where('status = ?', 'publish')
                ->where("password IS NULL OR password = ''")
                ->order('modified', TypechoDb::SORT_DESC)
                ->limit(500)
        ) ?: [];

        $categories = $db->fetchAll(
            $db->select('mid', 'slug', 'parent', 'count')
                ->from('table.metas')
                ->where('type = ?', 'category')
                ->order('order', TypechoDb::SORT_ASC)
        ) ?: [];

        $catByMid = [];
        foreach ($categories as $cat) {
            $catByMid[(int) $cat['mid']] = $cat;
        }

        // 批量映射每篇文章的主分类 slug，避免 N+1 查询
        $postCatSlug = [];
        $postDirSlug = [];
        if (!empty($posts) && !empty($catByMid)) {
            $rels = $db->fetchAll(
                $db->select('r.cid', 'r.mid')
                    ->from('table.relationships AS r')
                    ->join('table.metas AS m', 'r.mid = m.mid')
                    ->where('m.type = ?', 'category')
            ) ?: [];
            foreach ($rels as $rel) {
                $cid = (int) $rel['cid'];
                $mid = (int) $rel['mid'];
                if (!isset($postCatSlug[$cid]) && isset($catByMid[$mid])) {
                    $postCatSlug[$cid] = (string) $catByMid[$mid]['slug'];
                    $chain = [];
                    $curr = $mid;
                    $guard = 0;
                    while ($curr > 0 && isset($catByMid[$curr]) && $guard < 6) {
                        array_unshift($chain, (string) $catByMid[$curr]['slug']);
                        $curr = (int) $catByMid[$curr]['parent'];
                        $guard++;
                    }
                    $postDirSlug[$cid] = implode('/', $chain);
                }
            }
        }

        $latestMod = !empty($posts) ? (int) ($posts[0]['modified'] ?: $posts[0]['created']) : $now;

        $lines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
            $this->urlNode($siteUrl, $latestMod, 'daily', '1.0'),
        ];

        foreach ($posts as $post) {
            $cid = (int) $post['cid'];
            $date = new TypechoDate((int) $post['created']);
            $params = [
                'cid'       => $cid,
                'slug'      => urlencode((string) $post['slug']),
                'year'      => $date->year,
                'month'     => $date->month,
                'day'       => $date->day,
                'category'  => $postCatSlug[$cid] ?? 'default',
                'directory' => $postDirSlug[$cid] ?? 'default',
            ];
            $loc = Router::url('post', $params, $index);
            if ($loc === '' || $loc === '#') {
                continue;
            }
            $lastmod = (int) ($post['modified'] ?: $post['created']);
            $lines[] = $this->urlNode($loc, $lastmod, 'weekly', '0.8');
        }

        foreach ($pages as $page) {
            $params = [
                'cid'  => (int) $page['cid'],
                'slug' => urlencode((string) $page['slug']),
            ];
            $loc = Router::url('page', $params, $index);
            if ($loc === '' || $loc === '#') {
                continue;
            }
            $lastmod = (int) ($page['modified'] ?: $page['created']);
            $lines[] = $this->urlNode($loc, $lastmod, 'monthly', '0.6');
        }

        foreach ($categories as $cat) {
            if ((int) $cat['count'] <= 0) {
                continue;
            }
            $loc = Router::url('category', [
                'mid'  => (int) $cat['mid'],
                'slug' => urlencode((string) $cat['slug']),
            ], $index);
            if ($loc === '' || $loc === '#') {
                continue;
            }
            $lines[] = $this->urlNode($loc, $latestMod, 'weekly', '0.7');
        }

        $lines[] = '</urlset>';
        return implode("\n", $lines) . "\n";
    }

    private function urlNode(string $loc, int $lastmod, string $changefreq, string $priority): string
    {
        $escapedLoc = htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $dateStr = gmdate('Y-m-d\TH:i:s\Z', $lastmod > 0 ? $lastmod : time());
        return "  <url>\n"
            . "    <loc>{$escapedLoc}</loc>\n"
            . "    <lastmod>{$dateStr}</lastmod>\n"
            . "    <changefreq>{$changefreq}</changefreq>\n"
            . "    <priority>{$priority}</priority>\n"
            . "  </url>";
    }

    private function renderInterstitial(array $link, string $targetUrl): string
    {
        $siteTitle = htmlspecialchars((string) $this->options->title, ENT_QUOTES, 'UTF-8');
        $siteUrl = htmlspecialchars((string) $this->options->siteUrl, ENT_QUOTES, 'UTF-8');
        $title = trim((string) ($link['title'] ?? ''));
        $merchant = trim((string) ($link['merchant'] ?? ''));
        $host = (string) (parse_url($targetUrl, PHP_URL_HOST) ?: '');
        $displayTitle = $title !== '' ? $title : ($merchant !== '' ? $merchant : $host);
        $escTitle = htmlspecialchars($displayTitle, ENT_QUOTES, 'UTF-8');
        $escMerchant = htmlspecialchars($merchant, ENT_QUOTES, 'UTF-8');
        $escHost = htmlspecialchars($host, ENT_QUOTES, 'UTF-8');
        $escUrl = htmlspecialchars($targetUrl, ENT_QUOTES, 'UTF-8');
        $jsonUrl = json_encode($targetUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $merchantTag = $merchant !== '' ? '<span class="go-badge">' . $escMerchant . '</span>' : '';

        return <<<HTML
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta http-equiv="refresh" content="3;url={$escUrl}">
<title>正在前往 {$escTitle} - {$siteTitle}</title>
<style>
:root{--bg:#f5f7fa;--card:#ffffff;--border:#e5e7eb;--text:#111827;--muted:#6b7280;--accent:#2563eb;--accent-hover:#1d4ed8;--soft:#eff6ff;}
@media (prefers-color-scheme:dark){:root{--bg:#0f172a;--card:#1e293b;--border:#334155;--text:#f1f5f9;--muted:#94a3b8;--accent:#3b82f6;--accent-hover:#60a5fa;--soft:#1e3a5f;}}
html[data-theme="dark"]{--bg:#0f172a;--card:#1e293b;--border:#334155;--text:#f1f5f9;--muted:#94a3b8;--accent:#3b82f6;--accent-hover:#60a5fa;--soft:#1e3a5f;}
html[data-theme="light"]{--bg:#f5f7fa;--card:#ffffff;--border:#e5e7eb;--text:#111827;--muted:#6b7280;--accent:#2563eb;--accent-hover:#1d4ed8;--soft:#eff6ff;}
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px;background:var(--bg);color:var(--text);font:14px/1.6 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"PingFang SC","Microsoft YaHei",sans-serif}
.go-card{width:100%;max-width:480px;background:var(--card);border:1px solid var(--border);border-radius:8px;padding:28px 26px;box-shadow:0 12px 32px rgba(15,23,42,.08)}
.go-top{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px}
.go-site{font-size:12px;color:var(--muted);text-decoration:none}
.go-badge{font-size:11px;padding:2px 8px;border-radius:4px;background:var(--soft);color:var(--accent);font-weight:600}
h1{font-size:18px;line-height:1.4;margin:0 0 8px}
.go-desc{margin:0 0 14px;color:var(--muted);font-size:13px}
.go-url{padding:10px 12px;border-radius:6px;background:var(--bg);border:1px solid var(--border);font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;word-break:break-all;color:var(--text);margin-bottom:16px}
.go-progress{height:4px;border-radius:4px;background:var(--border);overflow:hidden;margin-bottom:18px}
.go-progress-bar{height:100%;width:100%;background:var(--accent);transform-origin:left center;animation:wi-go-bar 3s linear forwards}
@keyframes wi-go-bar{from{transform:scaleX(0)}to{transform:scaleX(1)}}
.go-actions{display:flex;gap:10px;align-items:center}
.go-btn{display:inline-flex;align-items:center;justify-content:center;padding:8px 16px;border-radius:6px;font-size:13px;font-weight:500;text-decoration:none;border:1px solid var(--border);color:var(--text);background:transparent;cursor:pointer}
.go-btn-primary{background:var(--accent);border-color:var(--accent);color:#fff;flex:1}
.go-btn-primary:hover{background:var(--accent-hover)}
.go-tip{margin:14px 0 0;font-size:12px;color:var(--muted)}
</style>
<script>
try{var t=localStorage.getItem('wi-theme');if(t==='dark'||t==='light'){document.documentElement.setAttribute('data-theme',t);}}catch(e){}
</script>
</head>
<body>
<main class="go-card">
  <div class="go-top">
    <a class="go-site" href="{$siteUrl}">{$siteTitle} · 外链安全中转</a>
    {$merchantTag}
  </div>
  <h1>即将前往：{$escTitle}</h1>
  <p class="go-desc">您正在离开 {$siteTitle} 前往第三方站点（<strong>{$escHost}</strong>），<span id="go-sec">3</span> 秒后自动跳转。</p>
  <div class="go-url">{$escUrl}</div>
  <div class="go-progress"><div class="go-progress-bar"></div></div>
  <div class="go-actions">
    <a class="go-btn go-btn-primary" id="go-now" href="{$escUrl}" rel="noopener noreferrer nofollow">立即前往</a>
    <a class="go-btn" href="{$siteUrl}" onclick="if(history.length>1){history.back();return false;}">返回</a>
  </div>
  <p class="go-tip">提示：第三方网站内容与隐私政策不受本站控制，请注意账号与资金安全。</p>
</main>
<script>
(function(){
  var target = {$jsonUrl};
  var sec = 3;
  var el = document.getElementById('go-sec');
  var timer = setInterval(function(){
    sec--;
    if(el && sec >= 0){ el.textContent = String(sec); }
    if(sec <= 0){
      clearInterval(timer);
      if(/^https?:\/\//i.test(target)){ window.location.replace(target); }
    }
  }, 1000);
})();
</script>
</body>
</html>
HTML;
    }
}

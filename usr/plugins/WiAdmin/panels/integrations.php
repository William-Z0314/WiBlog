<?php
if (!defined('__TYPECHO_ADMIN__')) {
    exit;
}

use Typecho\Db as TypechoDb;
use TypechoPlugin\WiAdmin\Db;
use TypechoPlugin\WiAdmin\Services\MediaUploadService;

require_once dirname(__DIR__) . '/services/MediaUploadService.php';

$settings = Db::settings(true);

$tabs = [
    'spam'    => '评论反垃圾',
    'notify'  => '双向通知',
    'seo'     => 'SEO 推送与 RSS',
    'ai'      => 'AI 测评速览',
    'probe'   => '服务器探针',
    'media'   => '图片压缩',
    'reading' => '阅读与缓存',
];
$activeTab = strtolower(trim((string) $request->get('tab', 'spam')));
if (!isset($tabs[$activeTab])) {
    $activeTab = 'spam';
}

$wiMaskHint = static function (string $val): string {
    $val = trim($val);
    if ($val === '') {
        return '尚未配置，请输入凭据';
    }
    $len = strlen($val);
    if ($len >= 8) {
        return '已配置（****' . substr($val, -4) . '），留空保持不变';
    }
    return '已配置，留空保持不变';
};

$wiSecretBadge = static function (string $val): string {
    return trim($val) !== '' ? wiadmin_badge('已配置', 'green') : wiadmin_badge('未配置', 'gray');
};

$mediaCaps = MediaUploadService::capabilities();
$sitemapUrl = rtrim((string) $options->index, '/') . '/sitemap.xml';
$probeApiPreviewUrl = rtrim((string) $options->index, '/') . '/action/wiadmin?do=probe-data';

// 读取最近 50 篇已发布文章及其 ai_summary 状态（供 AI 速览页签一键生成）
$recentPostsForAi = [];
if ($activeTab === 'ai') {
    try {
        $db = Db::db();
        $p = $db->getPrefix();
        $sql = "SELECT c.cid, c.title, c.created, f.str_value AS ai_summary "
            . "FROM `{$p}contents` c "
            . "LEFT JOIN `{$p}fields` f ON c.cid = f.cid AND f.name = 'ai_summary' "
            . "WHERE c.type = 'post' AND c.status = 'publish' "
            . "ORDER BY c.created DESC LIMIT 50";
        $recentPostsForAi = $db->fetchAll($db->query($sql)) ?: [];
    } catch (\Throwable $e) {
        $recentPostsForAi = [];
    }
}

// 统计 wi-cache 文件数与占用大小（供阅读与缓存页签展示）
$cacheCount = 0;
$cacheBytes = 0;
if ($activeTab === 'reading') {
    $cacheDir = Db::cacheDir();
    if (is_dir($cacheDir)) {
        foreach ((array) glob($cacheDir . '/*.cache.php') as $cf) {
            if (is_file($cf)) {
                $cacheCount++;
                $cacheBytes += (int) @filesize($cf);
            }
        }
    }
}

$uploadMaxWidth = (int) Db::setting('upload_max_width', '1920');
$windowMax = (int) Db::setting('spam_rate_window_max', '0');
$windowMinutes = (int) Db::setting('spam_rate_window_minutes', '10');

include __DIR__ . '/_top.php';
?>

<style>
.wi-int-tabs{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 16px;padding:8px 10px;background:#fff;border:1px solid #e5e7eb;border-radius:8px}
.wi-int-tabs a{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:6px;font-size:13px;color:#374151;text-decoration:none;border:1px solid transparent;transition:all .14s}
.wi-int-tabs a:hover{background:#f3f4f6;color:#111827;text-decoration:none}
.wi-int-tabs a.active{background:#4f46e5;color:#fff;font-weight:600}
.wi-int-dot{width:7px;height:7px;border-radius:50%;background:#d1d5db;display:inline-block}
.wi-int-dot.on{background:#10b981}
.wi-int-tabs a.active .wi-int-dot.on{background:#a7f3d0}
.wi-secret-meta{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:4px;font-size:12px;color:#6b7280}
.wi-ajax-out{margin-top:10px;padding:10px 12px;border-radius:6px;font-size:12px;line-height:1.6;display:none;white-space:pre-wrap;word-break:break-word}
.wi-ajax-out.is-ok{display:block;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46}
.wi-ajax-out.is-err{display:block;background:#fef2f2;border:1px solid #fecaca;color:#991b1b}
.wi-ajax-out.is-info{display:block;background:#eef2ff;border:1px solid #c7d2fe;color:#3730a3}
</style>

<nav class="wi-int-tabs" aria-label="集成扩展分区">
    <?php
    $tabOnMap = [
        'spam'    => (string) $settings['spam_enabled'] === '1',
        'notify'  => (string) $settings['notify_enabled'] === '1',
        'seo'     => (string) $settings['indexnow_enabled'] === '1' || (string) $settings['baidu_push_enabled'] === '1',
        'ai'      => (string) $settings['ai_enabled'] === '1',
        'probe'   => (string) $settings['probe_enabled'] === '1',
        'media'   => (string) $settings['upload_webp_enabled'] === '1',
        'reading' => true,
    ];
    foreach ($tabs as $tKey => $tLabel):
        $isAct = $activeTab === $tKey;
        $isOn = !empty($tabOnMap[$tKey]);
    ?>
        <a href="<?php echo wiadmin_h(\Utils\Helper::url('WiAdmin/panels/integrations.php') . '&tab=' . $tKey); ?>"<?php echo $isAct ? ' class="active"' : ''; ?>>
            <span class="wi-int-dot<?php echo $isOn ? ' on' : ''; ?>"></span>
            <span><?php echo wiadmin_h($tLabel); ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<?php if ($activeTab === 'spam'): ?>
<section class="wi-card wi-form-card">
    <div class="wi-card-head">
        <h3>评论反垃圾与无感验证（#6）</h3>
        <?php echo (string) $settings['spam_enabled'] === '1' ? wiadmin_badge('已启用', 'green') : wiadmin_badge('已停用', 'gray'); ?>
    </div>
    <form method="post" action="<?php $security->index('/action/wiadmin?do=integrations-save'); ?>" class="wi-form">
        <input type="hidden" name="section" value="spam">
        <div class="wi-form-grid">
            <div class="wi-form-row">
                <label>反垃圾总开关</label>
                <label class="wi-check"><input type="checkbox" name="spam_enabled" value="1"<?php echo (string) $settings['spam_enabled'] === '1' ? ' checked' : ''; ?>> 启用评论反垃圾校验（已登录管理员自动放行）</label>
            </div>
            <div class="wi-form-row">
                <label>隐蔽蜜罐</label>
                <label class="wi-check"><input type="checkbox" name="spam_honeypot" value="1"<?php echo (string) $settings['spam_honeypot'] === '1' ? ' checked' : ''; ?>> 启用蜜罐字段（<code>website_hp</code> 非空直接拦截）</label>
            </div>
            <div class="wi-form-row">
                <label>Cloudflare Turnstile</label>
                <label class="wi-check"><input type="checkbox" name="turnstile_enabled" value="1"<?php echo (string) $settings['turnstile_enabled'] === '1' ? ' checked' : ''; ?>> 启用无感人机验证（未开启时不加载外部脚本）</label>
            </div>
        </div>

        <div class="wi-form-grid">
            <div class="wi-form-row">
                <label for="wi-spam-rl">同 IP 评论冷却时间（秒）</label>
                <input type="number" id="wi-spam-rl" name="spam_rate_limit_seconds" class="text" min="0" max="3600" value="<?php echo (int) $settings['spam_rate_limit_seconds']; ?>">
                <p class="wi-help">0 表示关闭冷却限制，建议 15~30 秒。</p>
            </div>
            <div class="wi-form-row">
                <label for="wi-spam-minlen">最短有效字数</label>
                <input type="number" id="wi-spam-minlen" name="spam_min_length" class="text" min="0" max="500" value="<?php echo (int) $settings['spam_min_length']; ?>">
            </div>
            <div class="wi-form-row">
                <label for="wi-spam-maxlinks">最大允许外链数</label>
                <input type="number" id="wi-spam-maxlinks" name="spam_max_links" class="text" min="0" max="50" value="<?php echo (int) $settings['spam_max_links']; ?>">
            </div>
        </div>

        <div class="wi-form-grid">
            <div class="wi-form-row">
                <label for="wi-spam-wmax">时间窗口内最大评论数（可选）</label>
                <input type="number" id="wi-spam-wmax" name="spam_rate_window_max" class="text" min="0" max="200" value="<?php echo $windowMax; ?>">
                <p class="wi-help">0 表示不启用窗口累计限频。</p>
            </div>
            <div class="wi-form-row">
                <label for="wi-spam-wmin">限频窗口时长（分钟）</label>
                <input type="number" id="wi-spam-wmin" name="spam_rate_window_minutes" class="text" min="1" max="1440" value="<?php echo $windowMinutes; ?>">
            </div>
        </div>

        <div class="wi-form-row">
            <label for="wi-spam-words">敏感词拦截列表</label>
            <textarea id="wi-spam-words" name="spam_blocked_words" class="text" rows="4" placeholder="每行一个关键词，或用英文逗号分隔"><?php echo wiadmin_h($settings['spam_blocked_words']); ?></textarea>
            <p class="wi-help">不区分大小写，命中评论正文、昵称或网址时直接拒绝。</p>
        </div>

        <div class="wi-form-grid">
            <div class="wi-form-row">
                <label for="wi-ts-site">Turnstile Site Key</label>
                <input type="text" id="wi-ts-site" name="turnstile_site_key" class="text" value="<?php echo wiadmin_h($settings['turnstile_site_key']); ?>" placeholder="0x4AAAAAAA...">
            </div>
            <div class="wi-form-row">
                <label for="wi-ts-secret">Turnstile Secret Key <?php echo $wiSecretBadge((string) $settings['turnstile_secret_key']); ?></label>
                <input type="password" id="wi-ts-secret" name="turnstile_secret_key" class="text" value="" autocomplete="new-password" placeholder="<?php echo wiadmin_h($wiMaskHint((string) $settings['turnstile_secret_key'])); ?>">
                <div class="wi-secret-meta">
                    <span>留空不会覆盖已有密钥</span>
                    <?php if (trim((string) $settings['turnstile_secret_key']) !== ''): ?>
                        <label class="wi-check"><input type="checkbox" name="turnstile_secret_key_clear" value="1"> 清空密钥</label>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="wi-form-actions">
            <button type="submit" class="btn primary">保存反垃圾配置</button>
        </div>
    </form>
</section>

<?php elseif ($activeTab === 'notify'): ?>
<div class="wi-grid-2">
    <section class="wi-card wi-form-card">
        <div class="wi-card-head">
            <h3>评论双向实时通知（#7）</h3>
            <?php echo (string) $settings['notify_enabled'] === '1' ? wiadmin_badge('已启用', 'green') : wiadmin_badge('已停用', 'gray'); ?>
        </div>
        <form method="post" action="<?php $security->index('/action/wiadmin?do=integrations-save'); ?>" class="wi-form">
            <input type="hidden" name="section" value="notify">
            <div class="wi-form-row">
                <label class="wi-check"><input type="checkbox" name="notify_enabled" value="1"<?php echo (string) $settings['notify_enabled'] === '1' ? ' checked' : ''; ?>> 启用评论实时通知（异步异常隔离，不阻塞评论提交）</label>
            </div>
            <div class="wi-form-row">
                <label class="wi-check"><input type="checkbox" name="notify_reply_user" value="1"<?php echo (string) $settings['notify_reply_user'] === '1' ? ' checked' : ''; ?>> 评论被回复时自动向原评论者发送 HTML 邮件</label>
            </div>

            <div class="wi-form-grid">
                <div class="wi-form-row">
                    <label for="wi-smtp-host">SMTP 服务器</label>
                    <input type="text" id="wi-smtp-host" name="smtp_host" class="text" value="<?php echo wiadmin_h($settings['smtp_host']); ?>" placeholder="smtp.exmail.qq.com">
                </div>
                <div class="wi-form-row">
                    <label for="wi-smtp-port">端口</label>
                    <input type="number" id="wi-smtp-port" name="smtp_port" class="text" min="1" max="65535" value="<?php echo (int) $settings['smtp_port']; ?>">
                </div>
                <div class="wi-form-row">
                    <label for="wi-smtp-secure">加密方式</label>
                    <select id="wi-smtp-secure" name="smtp_secure" class="text">
                        <option value="ssl"<?php echo $settings['smtp_secure'] === 'ssl' ? ' selected' : ''; ?>>SSL（常用 465）</option>
                        <option value="tls"<?php echo $settings['smtp_secure'] === 'tls' ? ' selected' : ''; ?>>STARTTLS（常用 587）</option>
                        <option value="none"<?php echo $settings['smtp_secure'] === 'none' ? ' selected' : ''; ?>>无加密（25）</option>
                    </select>
                </div>
            </div>

            <div class="wi-form-grid">
                <div class="wi-form-row">
                    <label for="wi-smtp-user">SMTP 账号</label>
                    <input type="text" id="wi-smtp-user" name="smtp_user" class="text" value="<?php echo wiadmin_h($settings['smtp_user']); ?>" placeholder="bot@example.com">
                </div>
                <div class="wi-form-row">
                    <label for="wi-smtp-pass">SMTP 密码 / 授权码 <?php echo $wiSecretBadge((string) $settings['smtp_pass']); ?></label>
                    <input type="password" id="wi-smtp-pass" name="smtp_pass" class="text" value="" autocomplete="new-password" placeholder="<?php echo wiadmin_h($wiMaskHint((string) $settings['smtp_pass'])); ?>">
                    <?php if (trim((string) $settings['smtp_pass']) !== ''): ?>
                        <label class="wi-check" style="margin-top:4px;"><input type="checkbox" name="smtp_pass_clear" value="1"> 清空密码</label>
                    <?php endif; ?>
                </div>
                <div class="wi-form-row">
                    <label for="wi-notify-admin">站长收件邮箱</label>
                    <input type="email" id="wi-notify-admin" name="notify_admin_email" class="text" value="<?php echo wiadmin_h($settings['notify_admin_email']); ?>" placeholder="留空默认文章作者邮箱">
                </div>
            </div>

            <div class="wi-form-grid">
                <div class="wi-form-row">
                    <label for="wi-smtp-from">发件人邮箱</label>
                    <input type="email" id="wi-smtp-from" name="smtp_from_email" class="text" value="<?php echo wiadmin_h($settings['smtp_from_email']); ?>" placeholder="留空同 SMTP 账号">
                </div>
                <div class="wi-form-row">
                    <label for="wi-smtp-name">发件人名称</label>
                    <input type="text" id="wi-smtp-name" name="smtp_from_name" class="text" value="<?php echo wiadmin_h($settings['smtp_from_name']); ?>" placeholder="<?php echo wiadmin_h($options->title); ?>">
                </div>
            </div>

            <hr style="border:0;border-top:1px solid #e5e7eb;margin:14px 0;">

            <div class="wi-form-grid">
                <div class="wi-form-row">
                    <label for="wi-wh-type">Webhook 通道类型</label>
                    <select id="wi-wh-type" name="webhook_type" class="text">
                        <option value="generic"<?php echo $settings['webhook_type'] === 'generic' ? ' selected' : ''; ?>>通用 JSON Webhook</option>
                        <option value="wecom"<?php echo $settings['webhook_type'] === 'wecom' ? ' selected' : ''; ?>>企业微信群机器人</option>
                        <option value="feishu"<?php echo $settings['webhook_type'] === 'feishu' ? ' selected' : ''; ?>>飞书自定义机器人</option>
                        <option value="bark"<?php echo $settings['webhook_type'] === 'bark' ? ' selected' : ''; ?>>Bark 推送</option>
                        <option value="dingtalk"<?php echo $settings['webhook_type'] === 'dingtalk' ? ' selected' : ''; ?>>钉钉机器人</option>
                        <option value="serverchan"<?php echo $settings['webhook_type'] === 'serverchan' ? ' selected' : ''; ?>>Server 酱</option>
                    </select>
                </div>
                <div class="wi-form-row">
                    <label for="wi-wh-secret">Webhook 签名密钥 <?php echo $wiSecretBadge((string) $settings['webhook_secret']); ?></label>
                    <input type="password" id="wi-wh-secret" name="webhook_secret" class="text" value="" autocomplete="new-password" placeholder="<?php echo wiadmin_h($wiMaskHint((string) $settings['webhook_secret'])); ?>">
                    <?php if (trim((string) $settings['webhook_secret']) !== ''): ?>
                        <label class="wi-check" style="margin-top:4px;"><input type="checkbox" name="webhook_secret_clear" value="1"> 清空密钥</label>
                    <?php endif; ?>
                </div>
            </div>
            <div class="wi-form-row">
                <label for="wi-wh-url">Webhook URL</label>
                <input type="text" id="wi-wh-url" name="webhook_url" class="text" value="<?php echo wiadmin_h($settings['webhook_url']); ?>" placeholder="https://qyapi.weixin.qq.com/cgi-bin/webhook/send?key=...">
                <p class="wi-help">留空则不启用 Webhook；修改配置后请先点「保存通知配置」再进行测试。</p>
            </div>

            <div class="wi-form-actions">
                <button type="submit" class="btn primary">保存通知配置</button>
            </div>
        </form>
    </section>

    <section class="wi-card">
        <div class="wi-card-head"><h3>连通性测试</h3></div>
        <p class="wi-help" style="margin-bottom:14px;">使用已保存的 SMTP / Webhook 配置立即发送一条测试消息，排查端口、加密方式或密钥问题。</p>
        <div class="wi-form">
            <div class="wi-form-row">
                <label for="wi-test-mail-to">测试收件邮箱（可选）</label>
                <input type="email" id="wi-test-mail-to" class="text" value="<?php echo wiadmin_h($settings['notify_admin_email']); ?>" placeholder="留空默认发往站长收件邮箱">
            </div>
            <div class="wi-form-actions">
                <button type="button" class="wi-btn wi-btn-primary" id="wi-btn-test-email" data-url="<?php $security->index('/action/wiadmin?do=notify-test'); ?>">测试发送邮件</button>
                <button type="button" class="wi-btn" id="wi-btn-test-webhook" data-url="<?php $security->index('/action/wiadmin?do=notify-test'); ?>">测试 Webhook 推送</button>
            </div>
            <div id="wi-notify-test-out" class="wi-ajax-out"></div>
        </div>
    </section>
</div>

<?php elseif ($activeTab === 'seo'): ?>
<div class="wi-grid-2">
    <section class="wi-card wi-form-card">
        <div class="wi-card-head">
            <h3>SEO 主动推送与 RSS 净化（#12）</h3>
            <a href="<?php echo wiadmin_h($sitemapUrl); ?>" target="_blank" rel="noopener">查看 /sitemap.xml ↗</a>
        </div>
        <form method="post" action="<?php $security->index('/action/wiadmin?do=integrations-save'); ?>" class="wi-form">
            <input type="hidden" name="section" value="seo">
            <div class="wi-form-row">
                <label>RSS Feed 净化</label>
                <label class="wi-check"><input type="checkbox" name="rss_sanitize" value="1"<?php echo (string) $settings['rss_sanitize'] === '1' ? ' checked' : ''; ?>> 自动在 RSS 输出中剥离 <code>[ri-login-hide]</code> / <code>[ri-reply-hide]</code> 等隐藏内容与短代码</label>
            </div>

            <hr style="border:0;border-top:1px solid #e5e7eb;margin:14px 0;">

            <div class="wi-form-row">
                <label>IndexNow（Bing / Yandex / Naver）</label>
                <label class="wi-check"><input type="checkbox" name="indexnow_enabled" value="1"<?php echo (string) $settings['indexnow_enabled'] === '1' ? ' checked' : ''; ?>> 发布文章时自动推送到 IndexNow</label>
            </div>
            <div class="wi-form-grid">
                <div class="wi-form-row">
                    <label for="wi-in-key">IndexNow Key</label>
                    <input type="text" id="wi-in-key" name="indexnow_key" class="text" value="<?php echo wiadmin_h($settings['indexnow_key']); ?>" placeholder="32 位字母数字 Key">
                </div>
                <div class="wi-form-row" style="grid-column:span 2;">
                    <label for="wi-in-ep">IndexNow 推送端点</label>
                    <input type="text" id="wi-in-ep" name="indexnow_endpoint" class="text" value="<?php echo wiadmin_h($settings['indexnow_endpoint']); ?>" placeholder="https://api.indexnow.org/indexnow">
                </div>
            </div>
            <p class="wi-help" style="margin-bottom:12px;">请确保站点根目录已放置同名校验文件 <code>/&lt;Key&gt;.txt</code>（内容为 Key 本身）。</p>

            <hr style="border:0;border-top:1px solid #e5e7eb;margin:14px 0;">

            <div class="wi-form-row">
                <label>百度搜索资源平台主动推送</label>
                <label class="wi-check"><input type="checkbox" name="baidu_push_enabled" value="1"<?php echo (string) $settings['baidu_push_enabled'] === '1' ? ' checked' : ''; ?>> 发布文章时自动推送到百度站长接口</label>
            </div>
            <div class="wi-form-grid">
                <div class="wi-form-row">
                    <label for="wi-bd-site">站点域名（site）</label>
                    <input type="text" id="wi-bd-site" name="baidu_push_site" class="text" value="<?php echo wiadmin_h($settings['baidu_push_site']); ?>" placeholder="<?php echo wiadmin_h(rtrim((string) $options->siteUrl, '/')); ?>">
                </div>
                <div class="wi-form-row" style="grid-column:span 2;">
                    <label for="wi-bd-token">百度推送 Token <?php echo $wiSecretBadge((string) $settings['baidu_push_token']); ?></label>
                    <input type="password" id="wi-bd-token" name="baidu_push_token" class="text" value="" autocomplete="new-password" placeholder="<?php echo wiadmin_h($wiMaskHint((string) $settings['baidu_push_token'])); ?>">
                    <?php if (trim((string) $settings['baidu_push_token']) !== ''): ?>
                        <label class="wi-check" style="margin-top:4px;"><input type="checkbox" name="baidu_push_token_clear" value="1"> 清空 Token</label>
                    <?php endif; ?>
                </div>
            </div>

            <div class="wi-form-actions">
                <button type="submit" class="btn primary">保存 SEO 配置</button>
            </div>
        </form>
    </section>

    <section class="wi-card">
        <div class="wi-card-head"><h3>手动立即推送</h3></div>
        <p class="wi-help" style="margin-bottom:12px;">Sitemap 入口：<code><?php echo wiadmin_h($sitemapUrl); ?></code>（每 10 分钟自动缓存，发文时自动刷新）。</p>
        <div class="wi-form">
            <div class="wi-form-row">
                <label for="wi-seo-urls">自定义推送 URL（每行一条）</label>
                <textarea id="wi-seo-urls" class="text" rows="5" placeholder="<?php echo wiadmin_h(rtrim((string) $options->siteUrl, '/') . '/'); ?>"></textarea>
            </div>
            <div class="wi-form-actions">
                <button type="button" class="wi-btn wi-btn-primary" id="wi-btn-seo-custom" data-url="<?php $security->index('/action/wiadmin?do=seo-push-now'); ?>">推送上述 URL</button>
                <button type="button" class="wi-btn" id="wi-btn-seo-latest" data-url="<?php $security->index('/action/wiadmin?do=seo-push-now'); ?>">一键推送最近 10 篇</button>
            </div>
            <div id="wi-seo-push-out" class="wi-ajax-out"></div>
        </div>
    </section>
</div>

<?php elseif ($activeTab === 'ai'): ?>
<div class="wi-grid-2">
    <section class="wi-card wi-form-card">
        <div class="wi-card-head">
            <h3>AI 测评速览接口配置（#17）</h3>
            <?php echo (string) $settings['ai_enabled'] === '1' ? wiadmin_badge('已启用', 'green') : wiadmin_badge('已停用', 'gray'); ?>
        </div>
        <form method="post" action="<?php $security->index('/action/wiadmin?do=integrations-save'); ?>" class="wi-form">
            <input type="hidden" name="section" value="ai">
            <div class="wi-form-row">
                <label class="wi-check"><input type="checkbox" name="ai_enabled" value="1"<?php echo (string) $settings['ai_enabled'] === '1' ? ' checked' : ''; ?>> 启用 AI 测评速览（兼容 DeepSeek / OpenAI `/chat/completions`）</label>
            </div>
            <div class="wi-form-row">
                <label class="wi-check"><input type="checkbox" name="ai_auto_on_publish" value="1"<?php echo (string) $settings['ai_auto_on_publish'] === '1' ? ' checked' : ''; ?>> 发布新文章且 <code>ai_summary</code> 为空时自动生成</label>
            </div>

            <div class="wi-form-grid">
                <div class="wi-form-row">
                    <label for="wi-ai-provider">服务商预设</label>
                    <select id="wi-ai-provider" name="ai_provider" class="text">
                        <option value="deepseek"<?php echo $settings['ai_provider'] === 'deepseek' ? ' selected' : ''; ?>>DeepSeek</option>
                        <option value="openai"<?php echo $settings['ai_provider'] === 'openai' ? ' selected' : ''; ?>>OpenAI</option>
                        <option value="custom"<?php echo $settings['ai_provider'] === 'custom' ? ' selected' : ''; ?>>自定义兼容接口</option>
                    </select>
                </div>
                <div class="wi-form-row" style="grid-column:span 2;">
                    <label for="wi-ai-base">API Base URL</label>
                    <input type="text" id="wi-ai-base" name="ai_api_base" class="text" value="<?php echo wiadmin_h($settings['ai_api_base']); ?>" placeholder="https://api.deepseek.com/v1">
                </div>
            </div>

            <div class="wi-form-grid">
                <div class="wi-form-row">
                    <label for="wi-ai-model">模型名称</label>
                    <input type="text" id="wi-ai-model" name="ai_model" class="text" value="<?php echo wiadmin_h($settings['ai_model']); ?>" placeholder="deepseek-chat / gpt-4o-mini">
                </div>
                <div class="wi-form-row" style="grid-column:span 2;">
                    <label for="wi-ai-key">API Key <?php echo $wiSecretBadge((string) $settings['ai_api_key']); ?></label>
                    <input type="password" id="wi-ai-key" name="ai_api_key" class="text" value="" autocomplete="new-password" placeholder="<?php echo wiadmin_h($wiMaskHint((string) $settings['ai_api_key'])); ?>">
                    <?php if (trim((string) $settings['ai_api_key']) !== ''): ?>
                        <label class="wi-check" style="margin-top:4px;"><input type="checkbox" name="ai_api_key_clear" value="1"> 清空 API Key</label>
                    <?php endif; ?>
                </div>
            </div>

            <div class="wi-form-row">
                <label for="wi-ai-prompt">系统提示词（Prompt）</label>
                <textarea id="wi-ai-prompt" name="ai_prompt" class="text" rows="4"><?php echo wiadmin_h($settings['ai_prompt']); ?></textarea>
                <p class="wi-help">建议要求输出 100~150 字结构化测评结论，系统会自动剔除 <code>[ri-login-hide]</code> 等隐藏内容后再请求模型。</p>
            </div>

            <div class="wi-form-actions">
                <button type="submit" class="btn primary">保存 AI 配置</button>
            </div>
        </form>
    </section>

    <section class="wi-card">
        <div class="wi-card-head"><h3>单篇文章一键生成 / 重新生成</h3></div>
        <p class="wi-help" style="margin-bottom:12px;">选择已发布文章立即提炼测评速览，结果自动写入 <code>table.fields(name='ai_summary')</code>。</p>
        <?php if (empty($recentPostsForAi)): ?>
            <p class="wi-empty">暂无已发布文章。</p>
        <?php else: ?>
            <div class="wi-form">
                <div class="wi-form-row">
                    <label for="wi-ai-post-cid">选择文章（最近 50 篇）</label>
                    <select id="wi-ai-post-cid" class="text">
                        <?php foreach ($recentPostsForAi as $ap): ?>
                            <?php $hasSum = trim((string) ($ap['ai_summary'] ?? '')) !== ''; ?>
                            <option value="<?php echo (int) $ap['cid']; ?>">
                                [#<?php echo (int) $ap['cid']; ?>] <?php echo wiadmin_h($ap['title']); ?><?php echo $hasSum ? '（已有摘要）' : '（待生成）'; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="wi-form-actions">
                    <button type="button" class="wi-btn wi-btn-primary" id="wi-btn-ai-gen" data-url="<?php $security->index('/action/wiadmin?do=ai-generate'); ?>">生成 / 重新生成摘要</button>
                </div>
                <div id="wi-ai-gen-out" class="wi-ajax-out"></div>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php elseif ($activeTab === 'probe'): ?>
<section class="wi-card wi-form-card">
    <div class="wi-card-head">
        <h3>服务器探针数据源配置（#15）</h3>
        <div class="wi-actions">
            <a href="<?php echo wiadmin_h($probeApiPreviewUrl); ?>" target="_blank" rel="noopener">预览 probe-data JSON ↗</a>
        </div>
    </div>
    <form method="post" action="<?php $security->index('/action/wiadmin?do=integrations-save'); ?>" class="wi-form">
        <input type="hidden" name="section" value="probe">
        <div class="wi-form-row">
            <label class="wi-check"><input type="checkbox" name="probe_enabled" value="1"<?php echo (string) $settings['probe_enabled'] === '1' ? ' checked' : ''; ?>> 启用公开探针页（<code>/status</code>）与文章内联探针 <code>[wi-probe]</code></label>
        </div>
        <div class="wi-form-grid">
            <div class="wi-form-row">
                <label for="wi-probe-type">探针类型</label>
                <select id="wi-probe-type" name="probe_source_type" class="text">
                    <option value="manual"<?php echo $settings['probe_source_type'] === 'manual' ? ' selected' : ''; ?>>手动静态节点 JSON（manual）</option>
                    <option value="nezha"<?php echo in_array($settings['probe_source_type'], ['nezha', 'nezha_v0'], true) ? ' selected' : ''; ?>>哪吒探针 v0（Nezha）</option>
                    <option value="nezha_v1"<?php echo $settings['probe_source_type'] === 'nezha_v1' ? ' selected' : ''; ?>>哪吒探针 v1（Nezha v1）</option>
                    <option value="komari"<?php echo $settings['probe_source_type'] === 'komari' ? ' selected' : ''; ?>>Komari 探针</option>
                    <option value="beszel"<?php echo $settings['probe_source_type'] === 'beszel' ? ' selected' : ''; ?>>Beszel 探针</option>
                    <option value="json"<?php echo $settings['probe_source_type'] === 'json' ? ' selected' : ''; ?>>通用 JSON 接口</option>
                </select>
            </div>
            <div class="wi-form-row">
                <label for="wi-probe-ttl">服务端缓存时间（秒）</label>
                <input type="number" id="wi-probe-ttl" name="probe_cache_ttl" class="text" min="10" max="600" value="<?php echo (int) $settings['probe_cache_ttl']; ?>">
            </div>
            <div class="wi-form-row">
                <label for="wi-probe-token">API Token <?php echo $wiSecretBadge((string) $settings['probe_api_token']); ?></label>
                <input type="password" id="wi-probe-token" name="probe_api_token" class="text" value="" autocomplete="new-password" placeholder="<?php echo wiadmin_h($wiMaskHint((string) $settings['probe_api_token'])); ?>">
                <?php if (trim((string) $settings['probe_api_token']) !== ''): ?>
                    <label class="wi-check" style="margin-top:4px;"><input type="checkbox" name="probe_api_token_clear" value="1"> 清空 Token</label>
                <?php endif; ?>
            </div>
        </div>
        <div class="wi-form-row">
            <label for="wi-probe-url">探针 API URL</label>
            <input type="text" id="wi-probe-url" name="probe_api_url" class="text" value="<?php echo wiadmin_h($settings['probe_api_url']); ?>" placeholder="https://status.example.com/api/v1/server/details">
            <p class="wi-help">选择 Nezha / Komari / Beszel / JSON 模式时填写后端拉取接口，API Token 仅在服务端使用，永不暴露到前台。</p>
        </div>
        <div class="wi-form-row">
            <label for="wi-probe-nodes">手动节点配置（JSON 数组，manual 模式使用）</label>
            <textarea id="wi-probe-nodes" name="probe_nodes_json" class="text" rows="5" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;"><?php echo wiadmin_h($settings['probe_nodes_json']); ?></textarea>
            <p class="wi-help">示例：<code>[{"id":"hk1","name":"香港CN2","region":"HK","online":true,"cpu":12.5,"mem":42.0,"disk":28.0,"uptime":864000,"latency":32}]</code></p>
        </div>
        <div class="wi-form-actions">
            <button type="submit" class="btn primary">保存探针配置</button>
        </div>
    </form>
</section>

<?php elseif ($activeTab === 'media'): ?>
<div class="wi-grid-2">
    <section class="wi-card wi-form-card">
        <div class="wi-card-head"><h3>编辑器传图与 WebP 压缩（#3）</h3></div>
        <form method="post" action="<?php $security->index('/action/wiadmin?do=integrations-save'); ?>" class="wi-form">
            <input type="hidden" name="section" value="media">
            <div class="wi-form-row">
                <label class="wi-check"><input type="checkbox" name="upload_webp_enabled" value="1"<?php echo (string) $settings['upload_webp_enabled'] === '1' ? ' checked' : ''; ?>> 粘贴/拖拽上传 JPG/PNG 时自动转为 WebP（GIF 与 SVG 保持原格式）</label>
                <p class="wi-help">服务器不支持 <code>imagewebp()</code> 时自动降级压缩为原格式 JPG/PNG，不影响上传。</p>
            </div>
            <div class="wi-form-grid">
                <div class="wi-form-row">
                    <label for="wi-media-maxw">最大宽度（像素）</label>
                    <input type="number" id="wi-media-maxw" name="upload_max_width" class="text" min="0" max="4096" value="<?php echo $uploadMaxWidth; ?>">
                    <p class="wi-help">超宽图片等比缩放至此宽度，填 <code>0</code> 表示不缩放（推荐 1920）。</p>
                </div>
                <div class="wi-form-row">
                    <label for="wi-media-q">压缩质量（40-98）</label>
                    <input type="number" id="wi-media-q" name="upload_webp_quality" class="text" min="40" max="98" value="<?php echo (int) $settings['upload_webp_quality']; ?>">
                    <p class="wi-help">推荐 80~85，在清晰度与体积间取得平衡。</p>
                </div>
            </div>
            <div class="wi-form-actions">
                <button type="submit" class="btn primary">保存图片压缩设置</button>
            </div>
        </form>
    </section>

    <section class="wi-card">
        <div class="wi-card-head"><h3>服务器图像处理能力检测</h3></div>
        <table class="wi-table wi-kv">
            <tbody>
            <tr><th>PHP GD 扩展</th><td><?php echo $mediaCaps['gd'] ? wiadmin_badge('可用', 'green') : wiadmin_badge('未安装', 'red'); ?> <?php echo wiadmin_h($mediaCaps['gd_ver']); ?></td></tr>
            <tr><th>WebP 转换（imagewebp）</th><td><?php echo $mediaCaps['webp'] ? wiadmin_badge('支持', 'green') : wiadmin_badge('不支持（将降级）', 'orange'); ?></td></tr>
            <tr><th>JPEG / PNG 压缩</th><td><?php echo ($mediaCaps['jpeg'] && $mediaCaps['png']) ? wiadmin_badge('完整支持', 'green') : wiadmin_badge('部分支持', 'orange'); ?></td></tr>
            <tr><th>单图大小上限</th><td><?php echo (int) round($mediaCaps['max_bytes'] / 1048576); ?> MB</td></tr>
            <tr><th>保存目录</th><td><code>usr/uploads/YYYY/MM/</code>（自动注册至 WiBlog 附件表）</td></tr>
            </tbody>
        </table>
    </section>
</div>

<?php elseif ($activeTab === 'reading'): ?>
<div class="wi-grid-2">
    <section class="wi-card wi-form-card">
        <div class="wi-card-head"><h3>阅读体验与前台交互设置（#9 / #14 / #20）</h3></div>
        <form method="post" action="<?php $security->index('/action/wiadmin?do=integrations-save'); ?>" class="wi-form">
            <input type="hidden" name="section" value="reading">
            <div class="wi-form-row">
                <label for="wi-read-days">测评过时提醒阈值（天）</label>
                <input type="number" id="wi-read-days" name="outdated_days" class="text" min="0" max="3650" value="<?php echo (int) $settings['outdated_days']; ?>">
                <p class="wi-help">文章最后更新超过此天数后在正文顶部显示温和时效提示；填 <code>0</code> 关闭自动提醒（单篇文章仍可通过 <code>outdated_status</code> 单独控制）。</p>
            </div>
            <div class="wi-form-row">
                <label>前台统一登录 / 注册弹窗</label>
                <label class="wi-check"><input type="checkbox" name="auth_modal_register_enabled" value="1"<?php echo (string) $settings['auth_modal_register_enabled'] === '1' ? ' checked' : ''; ?>> 在前台统一认证弹窗中开放「注册」Tab（同时受站点全局允许注册开关控制）</label>
            </div>
            <div class="wi-form-row">
                <label>友链自助申请</label>
                <label class="wi-check"><input type="checkbox" name="link_apply_enabled" value="1"<?php echo (string) $settings['link_apply_enabled'] === '1' ? ' checked' : ''; ?>> 允许访客在前台友链页自助提交友链申请（提交后进入待审核状态）</label>
            </div>
            <div class="wi-form-actions">
                <button type="submit" class="btn primary">保存前台设置</button>
            </div>
        </form>
    </section>

    <section class="wi-card">
        <div class="wi-card-head"><h3>全站文件缓存管理（#13）</h3></div>
        <table class="wi-table wi-kv" style="margin-bottom:14px;">
            <tbody>
            <tr><th>缓存目录</th><td><code>usr/uploads/wi-cache/</code></td></tr>
            <tr><th>缓存文件数</th><td><strong><?php echo $cacheCount; ?></strong> 个</td></tr>
            <tr><th>占用空间</th><td><?php echo number_format($cacheBytes / 1024, 1); ?> KB</td></tr>
            </tbody>
        </table>
        <p class="wi-help" style="margin-bottom:14px;">包含 Sitemap、热门文章榜、热搜词、站点统计与探针数据缓存。发新文章或修改配置时通常会自动清理，您也可在此手动一键清空。</p>
        <form method="post" action="<?php $security->index('/action/wiadmin?do=cache-flush'); ?>">
            <input type="hidden" name="from" value="integrations">
            <button type="submit" class="wi-btn wi-btn-primary">立即清除全站文件缓存</button>
        </form>
    </section>
</div>
<?php endif; ?>

<script>
(function () {
    'use strict';

    function postAjax(url, params, btn, outEl) {
        if (!url || !outEl) { return; }
        var oldText = btn ? btn.textContent : '';
        if (btn) { btn.disabled = true; btn.textContent = '执行中…'; }
        outEl.className = 'wi-ajax-out is-info';
        outEl.textContent = '正在请求服务端，请稍候…';

        var fd = new FormData();
        Object.keys(params || {}).forEach(function (k) {
            fd.append(k, params[k]);
        });

        fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            body: fd
        })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                var ok = !!(data && data.ok);
                outEl.className = 'wi-ajax-out ' + (ok ? 'is-ok' : 'is-err');
                var msg = (data && data.message) ? data.message : (ok ? '操作成功' : '操作失败');
                if (data && data.summary) {
                    msg += '\n\n【生成结果】\n' + data.summary;
                }
                outEl.textContent = msg;
            })
            .catch(function () {
                outEl.className = 'wi-ajax-out is-err';
                outEl.textContent = '网络请求异常或响应格式无效，请刷新页面后重试。';
            })
            .finally(function () {
                if (btn) { btn.disabled = false; btn.textContent = oldText; }
            });
    }

    var testEmailBtn = document.getElementById('wi-btn-test-email');
    if (testEmailBtn) {
        testEmailBtn.addEventListener('click', function () {
            var toInput = document.getElementById('wi-test-mail-to');
            postAjax(
                testEmailBtn.getAttribute('data-url'),
                { channel: 'email', to: toInput ? toInput.value : '' },
                testEmailBtn,
                document.getElementById('wi-notify-test-out')
            );
        });
    }

    var testWebhookBtn = document.getElementById('wi-btn-test-webhook');
    if (testWebhookBtn) {
        testWebhookBtn.addEventListener('click', function () {
            postAjax(
                testWebhookBtn.getAttribute('data-url'),
                { channel: 'webhook' },
                testWebhookBtn,
                document.getElementById('wi-notify-test-out')
            );
        });
    }

    var seoCustomBtn = document.getElementById('wi-btn-seo-custom');
    if (seoCustomBtn) {
        seoCustomBtn.addEventListener('click', function () {
            var ta = document.getElementById('wi-seo-urls');
            postAjax(
                seoCustomBtn.getAttribute('data-url'),
                { mode: 'custom', urls: ta ? ta.value : '' },
                seoCustomBtn,
                document.getElementById('wi-seo-push-out')
            );
        });
    }

    var seoLatestBtn = document.getElementById('wi-btn-seo-latest');
    if (seoLatestBtn) {
        seoLatestBtn.addEventListener('click', function () {
            postAjax(
                seoLatestBtn.getAttribute('data-url'),
                { mode: 'latest', limit: '10' },
                seoLatestBtn,
                document.getElementById('wi-seo-push-out')
            );
        });
    }

    var aiProvider = document.getElementById('wi-ai-provider');
    if (aiProvider) {
        aiProvider.addEventListener('change', function () {
            var baseInput = document.getElementById('wi-ai-base');
            var modelInput = document.getElementById('wi-ai-model');
            if (aiProvider.value === 'deepseek') {
                if (baseInput) { baseInput.value = 'https://api.deepseek.com/v1'; }
                if (modelInput) { modelInput.value = 'deepseek-chat'; }
            } else if (aiProvider.value === 'openai') {
                if (baseInput) { baseInput.value = 'https://api.openai.com/v1'; }
                if (modelInput) { modelInput.value = 'gpt-4o-mini'; }
            }
        });
    }

    var aiGenBtn = document.getElementById('wi-btn-ai-gen');
    if (aiGenBtn) {
        aiGenBtn.addEventListener('click', function () {
            var sel = document.getElementById('wi-ai-post-cid');
            postAjax(
                aiGenBtn.getAttribute('data-url'),
                { cid: sel ? sel.value : '0' },
                aiGenBtn,
                document.getElementById('wi-ai-gen-out')
            );
        });
    }
})();
</script>

<?php include __DIR__ . '/_bottom.php'; ?>

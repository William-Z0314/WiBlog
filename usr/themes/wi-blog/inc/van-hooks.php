<?php
/**
 * WiBlog Van 子主题扩展前台钩子层（inc/van-hooks.php）
 *
 * 封装 Van 全部前台输出与精确按需资产加载逻辑：
 * - 精准判断是否加载 van-fx.min.{css,js}（全关时 0 字节）
 * - 正文外链白名单安全重写为 /go-link?u=...&sig=...
 * - LOGO 扫光类、顶栏 VIP 胶囊按钮、插画破框公告弹窗、底部悬浮宣传条
 * - TAG 归档页标题后缀、精简按需 window.WiVanConfig 注入、安全推广 ?aff= 捕获
 *
 * 严格兼容 PHP 7.4.34，零外部 CDN。
 *
 * @package WiBlog
 */

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

if (!function_exists('wi_van_enhance')) {
    function wi_van_enhance(): array
    {
        return function_exists('wi_van_group') ? wi_van_group('van_enhance') : [];
    }
}

if (!function_exists('wi_van_protect')) {
    function wi_van_protect(): array
    {
        return function_exists('wi_van_group') ? wi_van_group('van_protect') : [];
    }
}

if (!function_exists('wi_van_beautify')) {
    function wi_van_beautify(): array
    {
        return function_exists('wi_van_group') ? wi_van_group('van_beautify') : [];
    }
}

if (!function_exists('wi_van_pages')) {
    function wi_van_pages(): array
    {
        return function_exists('wi_van_group') ? wi_van_group('van_pages') : [];
    }
}

if (!function_exists('wi_van_safe_url')) {
    /**
     * 校验普通链接安全（允许 http/https 与单斜杠站内路径，禁用危险伪协议）
     */
    function wi_van_safe_url($url): string
    {
        $url = trim((string) $url);
        if ($url === '' || preg_match('/[\x00-\x1F\x7F\'"<>\\\\]/', $url)) {
            return '';
        }
        if (preg_match('/^\s*(?:javascript|vbscript|data):/i', $url)) {
            return '';
        }
        if (strpos($url, '/') === 0) {
            return strpos($url, '//') === 0 ? '' : $url;
        }
        if (strpos($url, '#') === 0) {
            return $url;
        }
        if (!preg_match('#^https?://#i', $url)) {
            return '';
        }
        return (string) \Typecho\Common::safeUrl($url);
    }
}

if (!function_exists('wi_van_safe_media_url')) {
    /**
     * 校验图片/光标等静态媒体 URL（禁止空白、引号、括号防 CSS 注入）
     */
    function wi_van_safe_media_url($url): string
    {
        $url = trim((string) $url);
        if ($url === '' || preg_match('/[\x00-\x1F\x7F\s\'"<>()\\\\]/', $url)) {
            return '';
        }
        return wi_van_safe_url($url);
    }
}

if (!function_exists('wi_van_active_protect')) {
    /**
     * 计算当前访客实际生效的防复制保护项（尊重管理员/登录用户豁免开关）
     */
    function wi_van_active_protect(): array
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }

        $cfg = wi_van_protect();
        $ruleKeys = [
            'disable_right_click',
            'disable_select_text',
            'disable_drag_image',
            'disable_devtools',
            'disable_print',
            'disable_view_source',
            'disable_save_page',
            'disable_select_all',
            'disable_copy',
            'disable_cut',
        ];

        $active = [];
        foreach ($ruleKeys as $k) {
            if (!empty($cfg[$k])) {
                $active[$k] = true;
            }
        }
        if (empty($active)) {
            return $cached = [];
        }

        try {
            $user = \Widget\User::alloc();
            if ($user->hasLogin()) {
                if (!empty($cfg['exempt_logged_in'])) {
                    return $cached = [];
                }
                if (!empty($cfg['exempt_admin']) && $user->pass('administrator', true)) {
                    return $cached = [];
                }
            }
        } catch (\Throwable $e) {
            // 忽略用户读取异常
        }

        return $cached = $active;
    }
}

if (!function_exists('wi_van_page_has_lottery')) {
    /**
     * 检测或标记当前页面是否包含互动抽奖短代码（零额外 SQL）
     */
    function wi_van_page_has_lottery($archive = null, ?bool $mark = null): bool
    {
        static $marked = false;
        static $detected = null;

        if ($mark === true) {
            $marked = true;
            return true;
        }
        if ($marked) {
            return true;
        }
        if ($detected !== null) {
            return $detected;
        }

        if (is_object($archive) && method_exists($archive, 'is')) {
            try {
                if ($archive->is('post') || $archive->is('page')) {
                    $raw = function_exists('wi_raw_post_text') ? wi_raw_post_text($archive) : '';
                    if ($raw !== '' && stripos($raw, '[wi-lottery') !== false) {
                        return $detected = true;
                    }
                }
            } catch (\Throwable $e) {
                // 静默降级
            }
        }

        return $detected = false;
    }
}

if (!function_exists('wi_van_should_show_illust_popup')) {
    /**
     * 判断是否输出破框插画公告弹窗
     */
    function wi_van_should_show_illust_popup(): bool
    {
        $en = wi_van_enhance();
        if (empty($en['illust_popup'])) {
            return false;
        }
        $title = trim((string) ($en['illust_popup_title'] ?? ''));
        $html = trim((string) ($en['illust_popup_html'] ?? ''));
        return ($title !== '' || $html !== '');
    }
}

if (!function_exists('wi_van_should_show_promo')) {
    /**
     * 判断当前视图是否输出底部悬浮胶囊宣传条
     */
    function wi_van_should_show_promo($archive): bool
    {
        $en = wi_van_enhance();
        if (empty($en['footer_promo_on'])) {
            return false;
        }
        if (trim((string) ($en['footer_promo_title'] ?? '')) === '') {
            return false;
        }
        $isPost = is_object($archive) && method_exists($archive, 'is') && $archive->is('post');
        if ($isPost && empty($en['footer_promo_single'])) {
            return false;
        }
        return true;
    }
}

if (!function_exists('wi_van_reading_heartbeat_enabled')) {
    /**
     * 判断当前文章页是否启用阅读停留时长 sendBeacon 上报（默认关闭，遵守全关 0 字节铁律）
     */
    function wi_van_reading_heartbeat_enabled($archive): bool
    {
        if (!is_object($archive) || !method_exists($archive, 'is') || !$archive->is('post')) {
            return false;
        }
        if (!isset($archive->cid) || intval($archive->cid) <= 0) {
            return false;
        }
        $en = wi_van_enhance();
        return !empty($en['reading_heartbeat_on']) || !empty($en['reading_stats_on']);
    }
}

if (!function_exists('wi_van_should_load_css')) {
    /**
     * 精准判断是否需要加载 van-fx.min.css（全关时返回 false -> 0 字节）
     */
    function wi_van_should_load_css($archive): bool
    {
        $en = wi_van_enhance();
        $be = wi_van_beautify();
        $pr = wi_van_active_protect();

        if (!empty($en['logo_shine'])
            || !empty($en['header_vip_btn'])
            || !empty($en['copy_notice'])
            || !empty($en['barrage_on'])
            || wi_van_should_show_illust_popup()
            || wi_van_should_show_promo($archive)
        ) {
            return true;
        }

        if (!empty($pr['disable_select_text'])
            || !empty($pr['disable_drag_image'])
            || !empty($pr['disable_print'])
        ) {
            return true;
        }

        if (!empty($be['custom_cursor'])
            || !empty($be['mouse_follow'])
            || !empty($be['click_love'])
            || !empty($be['cherry_fall'])
            || !empty($be['custom_scrollbar'])
        ) {
            return true;
        }

        if (wi_van_page_has_lottery($archive)) {
            return true;
        }

        return false;
    }
}

if (!function_exists('wi_van_should_load_js')) {
    /**
     * 精准判断是否需要加载 van-fx.min.js（全关时返回 false -> 0 字节）
     */
    function wi_van_should_load_js($archive): bool
    {
        $en = wi_van_enhance();
        $be = wi_van_beautify();
        $pr = wi_van_active_protect();

        if (wi_van_should_show_illust_popup()
            || wi_van_should_show_promo($archive)
            || !empty($en['copy_notice'])
            || (!empty($en['leave_title_on']) && trim((string) ($en['leave_title_text'] ?? '')) !== '')
            || !empty($en['barrage_on'])
            || wi_van_reading_heartbeat_enabled($archive)
        ) {
            return true;
        }

        if (!empty($pr)) {
            return true;
        }

        $isSingle = is_object($archive) && method_exists($archive, 'is') && ($archive->is('post') || $archive->is('page'));
        if (!empty($be['mouse_follow'])
            || !empty($be['click_boom'])
            || !empty($be['click_love'])
            || !empty($be['cherry_fall'])
            || ($isSingle && !empty($be['text_input_boom']))
        ) {
            return true;
        }

        if (wi_van_page_has_lottery($archive)) {
            return true;
        }

        return false;
    }
}

if (!function_exists('wi_van_brand_class')) {
    /**
     * LOGO 扫光附加类名
     */
    function wi_van_brand_class(): string
    {
        $en = wi_van_enhance();
        return !empty($en['logo_shine']) ? ' is-logo-shine' : '';
    }
}

if (!function_exists('wi_van_body_classes')) {
    /**
     * 返回附加在 <body> 上的 Van 状态类名（全关返回空串）
     */
    function wi_van_body_classes($archive): string
    {
        $classes = [];
        $pr = wi_van_active_protect();
        $be = wi_van_beautify();

        if (!empty($pr['disable_select_text'])) {
            $classes[] = 'van-no-select';
        }
        if (!empty($pr['disable_drag_image'])) {
            $classes[] = 'van-no-drag';
        }
        if (!empty($pr['disable_print'])) {
            $classes[] = 'van-no-print';
        }
        if (!empty($be['custom_scrollbar'])) {
            $classes[] = 'van-custom-scrollbar';
        }
        if (!empty($be['custom_cursor'])) {
            $defUrl = wi_van_safe_media_url($be['cursor_default_url'] ?? '');
            $hovUrl = wi_van_safe_media_url($be['cursor_hover_url'] ?? '');
            if ($defUrl !== '' || $hovUrl !== '') {
                $classes[] = 'van-custom-cursor';
            }
        }

        return !empty($classes) ? (' ' . implode(' ', $classes)) : '';
    }
}

if (!function_exists('wi_van_inline_head_css')) {
    /**
     * 输出自定义光标规则（仅当开启 custom_cursor 且配置了安全 URL 时返回非空）
     */
    function wi_van_inline_head_css($archive): string
    {
        $be = wi_van_beautify();
        if (empty($be['custom_cursor'])) {
            return '';
        }
        $defUrl = wi_van_safe_media_url($be['cursor_default_url'] ?? '');
        $hovUrl = wi_van_safe_media_url($be['cursor_hover_url'] ?? '');
        if ($defUrl === '' && $hovUrl === '') {
            return '';
        }
        $rules = [];
        if ($defUrl !== '') {
            $rules[] = "body.van-custom-cursor{cursor:url('" . wi_esc($defUrl) . "'),default}";
        }
        if ($hovUrl !== '') {
            $rules[] = "body.van-custom-cursor a:hover,body.van-custom-cursor button:hover,body.van-custom-cursor [role='button']:hover{cursor:url('" . wi_esc($hovUrl) . "'),pointer}";
        }
        return '@media (pointer:fine){' . implode('', $rules) . '}';
    }
}

if (!function_exists('wi_van_tag_title_suffix')) {
    /**
     * 读取 TAG 归档页标题后缀（未开启返回空串）
     */
    function wi_van_tag_title_suffix(): string
    {
        $en = wi_van_enhance();
        if (empty($en['tag_title_suffix_on'])) {
            return '';
        }
        return trim((string) ($en['tag_title_suffix'] ?? ''));
    }
}

if (!function_exists('wi_van_render_header_vip_btn')) {
    /**
     * 渲染导航栏右侧 VIP 胶囊入口按钮（默认关闭）
     */
    function wi_van_render_header_vip_btn(): void
    {
        $en = wi_van_enhance();
        if (empty($en['header_vip_btn'])) {
            return;
        }
        $rawUrl = trim((string) ($en['header_vip_url'] ?? '/vip-prices'));
        if ($rawUrl === '') {
            $rawUrl = '/vip-prices';
        }
        $safeUrl = wi_van_safe_url($rawUrl);
        if ($safeUrl === '') {
            $safeUrl = '/vip-prices';
        }
        ?>
        <a class="van-header-vip-btn" href="<?php echo wi_esc($safeUrl); ?>" title="开通 VIP 会员" aria-label="VIP 会员">
            <svg class="van-vip-crown" viewBox="0 0 24 24" width="15" height="15" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M3 18h18l-1.5-10-4.5 4-3-6-3 6-4.5-4L3 18Z"/>
            </svg>
            <span>VIP</span>
        </a>
        <?php
    }
}

if (!function_exists('wi_van_render_illust_popup')) {
    /**
     * 渲染全站破框插画公告弹窗 HTML（受 van_enhance.illust_popup 控制）
     */
    function wi_van_render_illust_popup(): void
    {
        if (!wi_van_should_show_illust_popup()) {
            return;
        }
        $en = wi_van_enhance();
        $img = wi_van_safe_media_url($en['illust_popup_img'] ?? '');
        $title = trim((string) ($en['illust_popup_title'] ?? ''));
        $rawHtml = trim((string) ($en['illust_popup_html'] ?? ''));
        $safeHtml = function_exists('wi_sanitize_popup_html')
            ? wi_sanitize_popup_html($rawHtml)
            : nl2br(wi_esc(strip_tags($rawHtml)));
        $ver = substr(md5($title . '|' . $rawHtml . '|' . $img), 0, 10);
        ?>
        <div class="van-illust-pop" id="vanIllustPop" data-van-pop-ver="<?php echo wi_esc($ver); ?>" hidden aria-hidden="true">
            <div class="van-illust-backdrop" data-van-pop-close></div>
            <div class="van-illust-card" role="dialog" aria-modal="true" aria-labelledby="vanIllustTitle" tabindex="-1">
                <div class="van-illust-head<?php echo $img === '' ? ' is-no-img' : ''; ?>">
                    <?php if ($img !== ''): ?>
                        <img class="van-illust-img" src="<?php echo wi_esc($img); ?>" alt="<?php echo wi_esc($title !== '' ? $title : '站点公告'); ?>" width="260" height="180" loading="lazy" decoding="async">
                    <?php else: ?>
                        <span class="van-illust-badge" aria-hidden="true"><?php echo wi_icon('megaphone'); ?></span>
                    <?php endif; ?>
                </div>
                <div class="van-illust-body">
                    <?php if ($title !== ''): ?>
                        <h3 class="van-illust-title" id="vanIllustTitle"><span><?php echo wi_esc($title); ?></span></h3>
                    <?php endif; ?>
                    <?php if ($safeHtml !== ''): ?>
                        <div class="van-illust-content"><?php echo $safeHtml; ?></div>
                    <?php endif; ?>
                    <button type="button" class="van-illust-btn" data-van-pop-close>我记住啦</button>
                </div>
            </div>
        </div>
        <?php
    }
}

if (!function_exists('wi_van_render_footer_promo')) {
    /**
     * 渲染底部悬浮胶囊宣传条 HTML（受 van_enhance.footer_promo_on 控制）
     */
    function wi_van_render_footer_promo($archive): void
    {
        if (!wi_van_should_show_promo($archive)) {
            return;
        }
        $en = wi_van_enhance();
        $tag = trim((string) ($en['footer_promo_tag'] ?? 'NEW'));
        $title = trim((string) ($en['footer_promo_title'] ?? ''));
        $btnText = trim((string) ($en['footer_promo_btn'] ?? '查看详情'));
        if ($btnText === '') {
            $btnText = '查看详情';
        }
        $url = wi_van_safe_url($en['footer_promo_url'] ?? '');
        if ($url === '') {
            $url = '#';
        }
        $isExternal = (preg_match('#^https?://#i', $url) === 1);
        $targetAttr = $isExternal ? ' target="_blank" rel="noopener noreferrer"' : '';
        $promoVer = substr(md5($tag . '|' . $title . '|' . $url), 0, 8);
        ?>
        <aside class="van-footer-promo" id="vanFooterPromo" data-promo-ver="<?php echo wi_esc($promoVer); ?>" aria-label="站内推广通知" hidden>
            <div class="van-footer-promo-left">
                <?php if ($tag !== ''): ?>
                    <span class="van-promo-tag"><?php echo wi_esc($tag); ?></span>
                <?php endif; ?>
                <a class="van-promo-title" href="<?php echo wi_esc($url); ?>"<?php echo $targetAttr; ?>><?php echo wi_esc($title); ?></a>
            </div>
            <div class="van-footer-promo-right">
                <a class="van-promo-cta" href="<?php echo wi_esc($url); ?>"<?php echo $targetAttr; ?>><?php echo wi_esc($btnText); ?></a>
                <button type="button" class="van-promo-close" data-van-promo-close aria-label="关闭宣传条" title="关闭">
                    <?php echo wi_icon('close'); ?>
                </button>
            </div>
        </aside>
        <?php
    }
}

if (!function_exists('wi_van_security_key')) {
    /**
     * 获取外链跳转 HMAC 签名密钥（优先复用 WiAdmin\Db::securityKey()）
     */
    function wi_van_security_key(): string
    {
        static $key = null;
        if ($key !== null) {
            return $key;
        }
        $class = function_exists('wi_admin_class') ? wi_admin_class() : null;
        if ($class) {
            try {
                if (method_exists($class, 'securityKey')) {
                    $k = trim((string) $class::securityKey());
                    if ($k !== '') {
                        return $key = $k;
                    }
                }
                if (method_exists($class, 'setting')) {
                    $k = trim((string) $class::setting('site_security_key', ''));
                    if ($k !== '') {
                        return $key = $k;
                    }
                }
            } catch (\Throwable $e) {
                // 回退
            }
        }
        $optKey = function_exists('wi_theme_opt') ? trim((string) wi_theme_opt('site_security_key', '')) : '';
        if ($optKey !== '') {
            return $key = $optKey;
        }
        return $key = md5(__TYPECHO_ROOT_DIR__ . '|wi-van-go-link');
    }
}

if (!function_exists('wi_van_sign_go_link')) {
    /**
     * 生成带 HMAC-SHA256 签名的安全外链中转地址：/go-link?u=<urlsafe_b64>&sig=<24hex>
     */
    function wi_van_sign_go_link(string $targetUrl): string
    {
        $u = rtrim(strtr(base64_encode($targetUrl), '+/', '-_'), '=');
        $sig = substr(hash_hmac('sha256', $u, wi_van_security_key()), 0, 24);
        return wi_home_url('go-link?u=' . rawurlencode($u) . '&sig=' . rawurlencode($sig));
    }
}

if (!function_exists('wi_van_host_matches_whitelist')) {
    /**
     * 检查目标域名是否匹配白名单（支持精确域名与子域匹配）
     */
    function wi_van_host_matches_whitelist(string $host, array $whitelist): bool
    {
        $host = strtolower(trim($host, ". \t\n\r"));
        if ($host === '') {
            return true;
        }
        foreach ($whitelist as $rule) {
            $rule = strtolower(trim((string) $rule));
            if ($rule === '') {
                continue;
            }
            $rule = preg_replace('#^https?://#i', '', $rule);
            $slashPos = strpos($rule, '/');
            if ($slashPos !== false) {
                $rule = substr($rule, 0, $slashPos);
            }
            $colonPos = strpos($rule, ':');
            if ($colonPos !== false) {
                $rule = substr($rule, 0, $colonPos);
            }
            $rule = ltrim(trim($rule), '.');
            if ($rule === '') {
                continue;
            }
            if ($host === $rule) {
                return true;
            }
            $suffix = '.' . $rule;
            $len = strlen($suffix);
            if (strlen($host) > $len && substr($host, -$len) === $suffix) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('wi_van_rewrite_external_links')) {
    /**
     * 正文非白名单外链自动改写为带 HMAC 签名的 /go-link?u=...&sig=...
     */
    function wi_van_rewrite_external_links(string $html): string
    {
        if ($html === '' || stripos($html, '<a') === false) {
            return $html;
        }
        $en = wi_van_enhance();
        if (empty($en['go_link_on'])) {
            return $html;
        }

        $siteHost = '';
        try {
            $siteHost = strtolower((string) parse_url((string) \Widget\Options::alloc()->siteUrl, PHP_URL_HOST));
        } catch (\Throwable $e) {
            $siteHost = '';
        }

        $rawList = str_replace(["\r\n", "\r", ',', '，'], "\n", (string) ($en['go_link_whitelist'] ?? ''));
        $whitelist = array_values(array_filter(array_map('trim', explode("\n", $rawList)), static function ($v) {
            return $v !== '';
        }));
        if ($siteHost !== '') {
            $whitelist[] = $siteHost;
        }

        return (string) preg_replace_callback(
            '/<a\b([^>]*?)\bhref\s*=\s*(["\'])([^"\']+)\2([^>]*)>/i',
            static function ($m) use ($whitelist) {
                $before = $m[1];
                $quote = $m[2];
                $rawHref = html_entity_decode(trim($m[3]), ENT_QUOTES, 'UTF-8');
                $after = $m[4];

                // 仅处理完整 http/https 绝对外链，忽略锚点、相对路径与危险协议
                if (!preg_match('#^https?://#i', $rawHref)) {
                    return $m[0];
                }
                $parts = @parse_url($rawHref);
                if (!is_array($parts) || empty($parts['host'])) {
                    return $m[0];
                }
                $scheme = strtolower((string) ($parts['scheme'] ?? ''));
                if ($scheme !== 'http' && $scheme !== 'https') {
                    return $m[0];
                }
                $host = strtolower((string) $parts['host']);
                if (wi_van_host_matches_whitelist($host, $whitelist)) {
                    return $m[0];
                }
                // 跳过已是中转链接或显式声明不改写的链接
                if (strpos($before . $after, 'data-no-golink') !== false) {
                    return $m[0];
                }

                $goUrl = wi_van_sign_go_link($rawHref);
                $extraRel = '';
                if (!preg_match('/\brel\s*=/i', $before . $after)) {
                    $extraRel = ' rel="nofollow noopener noreferrer"';
                }
                $extraTarget = '';
                if (!preg_match('/\btarget\s*=/i', $before . $after)) {
                    $extraTarget = ' target="_blank"';
                }

                return '<a' . $before . 'href=' . $quote . wi_esc($goUrl) . $quote . $after . $extraTarget . $extraRel . '>';
            },
            $html
        );
    }
}

if (!function_exists('wi_van_front_config')) {
    /**
     * 构建精简的 window.WiVanConfig（仅序列化当前页面已开启特性的最小参数）
     */
    function wi_van_front_config($archive): array
    {
        $en = wi_van_enhance();
        $be = wi_van_beautify();
        $pr = wi_van_active_protect();
        $isPost = is_object($archive) && method_exists($archive, 'is') && $archive->is('post');
        $isSingle = $isPost || (is_object($archive) && method_exists($archive, 'is') && $archive->is('page'));
        $cid = ($isPost && isset($archive->cid)) ? intval($archive->cid) : 0;

        $cfg = [
            'actionUrl' => wi_url('action/wiadmin'),
        ];

        if (wi_van_should_show_illust_popup()) {
            $cfg['illustPopup'] = true;
        }
        if (wi_van_should_show_promo($archive)) {
            $cfg['footerPromo'] = true;
        }
        if (!empty($en['copy_notice'])) {
            $cfg['copyNotice'] = [
                'text'   => trim((string) ($en['copy_notice_text'] ?? '转载请务必保留原文链接，申明来源，谢谢合作！')),
                'minLen' => max(1, min(500, intval($en['copy_notice_min_len'] ?? 20))),
            ];
        }
        if (!empty($en['leave_title_on']) && trim((string) ($en['leave_title_text'] ?? '')) !== '') {
            $cfg['leaveTitle'] = trim((string) $en['leave_title_text']);
        }
        if (!empty($en['barrage_on'])) {
            $bg = function_exists('wi_safe_color') ? wi_safe_color($en['barrage_bg_color'] ?? '') : '';
            $cfg['barrage'] = [
                'endpoint' => wi_url('action/wiadmin?do=van-barrage'),
                'maxRows'  => max(1, min(6, intval($en['barrage_max_rows'] ?? 3))),
                'bgColor'  => $bg !== '' ? $bg : 'rgba(15,23,42,0.72)',
            ];
        }
        if (!empty($pr)) {
            $cfg['protect'] = $pr;
        }
        if (!empty($be['mouse_follow'])) {
            $cfg['mouseFollow'] = true;
        }
        if (!empty($be['click_boom'])) {
            $cfg['clickBoom'] = true;
        }
        if (!empty($be['click_love'])) {
            $cfg['clickLove'] = true;
        }
        if (!empty($be['cherry_fall'])) {
            $cfg['cherryFall'] = true;
        }
        if ($isSingle && !empty($be['text_input_boom'])) {
            $cfg['textInputBoom'] = true;
        }
        if (wi_van_reading_heartbeat_enabled($archive) && $cid > 0) {
            $cfg['readingHeartbeat'] = [
                'cid'      => $cid,
                'endpoint' => wi_url('action/wiadmin?do=reading-heartbeat'),
            ];
        }
        if (wi_van_page_has_lottery($archive)) {
            $cfg['lottery'] = [
                'endpoint' => wi_url('action/wiadmin?do=lottery-join'),
            ];
        }

        return $cfg;
    }
}

if (!function_exists('wi_van_capture_aff_cookie')) {
    /**
     * 安全处理推广参数 ?aff=（在发送 HTML 之前调用；WiShop 启用时直接委派 AffiliateService）
     */
    function wi_van_capture_aff_cookie(): void
    {
        if (empty($_GET['aff'])) {
            return;
        }
        if (function_exists('wi_wishop_enabled') && wi_wishop_enabled()) {
            if (class_exists('\TypechoPlugin\WiShop\Services\AffiliateService')
                && method_exists('\TypechoPlugin\WiShop\Services\AffiliateService', 'captureFromRequest')) {
                try {
                    \TypechoPlugin\WiShop\Services\AffiliateService::captureFromRequest();
                    return;
                } catch (\Throwable $e) {
                    // 静默降级
                }
            }
        }
    }
}

if (!function_exists('wi_wishop_view_context')) {
    /**
     * 计算当前 Typecho 视图类型与文章 CID，供 WiShop::shouldLoadFrontAssets() 使用
     *
     * @return array{view:string,cid:int}
     */
    function wi_wishop_view_context($archive): array
    {
        $view = 'other';
        $cid = 0;
        if (is_object($archive) && method_exists($archive, 'is')) {
            if ($archive->is('index')) {
                $view = 'index';
            } elseif ($archive->is('post')) {
                $view = 'post';
                $cid = isset($archive->cid) ? intval($archive->cid) : 0;
            } elseif ($archive->is('page')) {
                $view = 'page';
                $cid = isset($archive->cid) ? intval($archive->cid) : 0;
            } elseif ($archive->is('category') || $archive->is('tag') || $archive->is('archive')) {
                $view = 'archive';
            } elseif ($archive->is('search')) {
                $view = 'search';
            }
        }
        return ['view' => $view, 'cid' => $cid];
    }
}

if (!function_exists('wi_wishop_should_load_front_assets')) {
    /**
     * 软探测当前视图是否需要加载 wishop-front.min.{css,js}
     */
    function wi_wishop_should_load_front_assets($archive): bool
    {
        static $result = null;
        if ($result !== null) {
            return $result;
        }
        if (!function_exists('wi_wishop_enabled') || !wi_wishop_enabled()) {
            return $result = false;
        }
        if (!class_exists('\TypechoPlugin\WiShop\Plugin')
            || !method_exists('\TypechoPlugin\WiShop\Plugin', 'shouldLoadFrontAssets')) {
            return $result = false;
        }
        try {
            $ctx = wi_wishop_view_context($archive);
            return $result = (bool) \TypechoPlugin\WiShop\Plugin::shouldLoadFrontAssets($ctx['view'], $ctx['cid']);
        } catch (\Throwable $e) {
            return $result = false;
        }
    }
}

if (!function_exists('wi_wishop_asset_url')) {
    /**
     * 解析 WiShop 插件静态资产 URL（优先 .min.{css,js}，不存在时平滑回退未压缩源码）
     */
    function wi_wishop_asset_url(string $baseName, string $ext): string
    {
        $assetsDir = __TYPECHO_ROOT_DIR__ . '/usr/plugins/WiShop/assets/';
        $minFile = $baseName . '.min.' . $ext;
        $rawFile = $baseName . '.' . $ext;
        $chosen = '';
        if (is_file($assetsDir . $minFile)) {
            $chosen = $minFile;
        } elseif (is_file($assetsDir . $rawFile)) {
            $chosen = $rawFile;
        }
        if ($chosen === '') {
            return '';
        }
        $ver = @filemtime($assetsDir . $chosen);
        $url = wi_url('usr/plugins/WiShop/assets/' . $chosen);
        return $url . '?v=' . ($ver ? (string) $ver : '1.0');
    }
}

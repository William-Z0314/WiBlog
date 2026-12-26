<?php
/**
 * WiBlog 主题函数
 *
 * 现代双色主题核心函数库，严格兼容 PHP 7.4+。
 *
 * @package WiBlog
 * @author  WiBlog
 * @version 2.2.0
 */

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/* -------------------------------------------------------------------------
 * 主题配置（100% 兼容既有已保存字段）
 * ---------------------------------------------------------------------- */

function themeConfig($form)
{
    $form->addInput(new \Typecho\Widget\Helper\Form\Element\Text(
        'heroImage',
        null,
        '',
        _t('首页主视觉背景图'),
        _t('留空使用主题自带 assets/img/hero.jpg，可填写完整 URL 或 /usr/uploads/... 路径')
    ));

    $form->addInput(new \Typecho\Widget\Helper\Form\Element\Text(
        'heroTitle',
        null,
        '',
        _t('首页主标题'),
        _t('留空则使用站点标题')
    ));

    $form->addInput(new \Typecho\Widget\Helper\Form\Element\Text(
        'heroDesc',
        null,
        '',
        _t('首页副标题'),
        _t('留空则使用站点描述')
    ));

    $form->addInput(new \Typecho\Widget\Helper\Form\Element\Text(
        'heroKeywords',
        null,
        '技术,教程,Linux,开发,笔记,工具',
        _t('热门搜索词'),
        _t('多个关键词用英文逗号分隔，显示在首页搜索框下方')
    ));

    $form->addInput(new \Typecho\Widget\Helper\Form\Element\Text(
        'featuredCategory',
        null,
        '',
        _t('精选专题分类缩略名'),
        _t('首页“精选专题”区块读取该分类的最近文章，填写分类缩略名（slug）')
    ));

    $form->addInput(new \Typecho\Widget\Helper\Form\Element\Text(
        'couponTitle',
        null,
        '优惠码领取',
        _t('优惠码区块标题'),
        _t('留空则不显示优惠码区块')
    ));

    $form->addInput(new \Typecho\Widget\Helper\Form\Element\Text(
        'couponDesc',
        null,
        '免费领取专属优惠，数量有限先到先得',
        _t('优惠码区块描述')
    ));

    $form->addInput(new \Typecho\Widget\Helper\Form\Element\Textarea(
        'coupons',
        null,
        '',
        _t('优惠码列表'),
        _t('每行一个，格式：优惠码|说明。当后台「优惠码管理」为空时作为回退显示')
    ));

    $form->addInput(new \Typecho\Widget\Helper\Form\Element\Text(
        'startDate',
        null,
        '',
        _t('建站日期'),
        _t('用于首页“运营天数”统计，格式 YYYY-MM-DD')
    ));

    $form->addInput(new \Typecho\Widget\Helper\Form\Element\Textarea(
        'footerText',
        null,
        '',
        _t('页脚自定义文字'),
        _t('显示在页脚版权信息上方，支持简单 HTML')
    ));

    $form->addInput(new \Typecho\Widget\Helper\Form\Element\Text(
        'icp',
        null,
        '',
        _t('ICP 备案号'),
        _t('例如：京ICP备XXXXXXXX号，留空不显示')
    ));
}

/**
 * 主题配置保存钩子：持久化配置并自动清理全站数据缓存与 Nginx 页面缓存
 */
function themeConfigHandle($settings, $isInit)
{
    $db = \Typecho\Db::get();
    $optName = 'theme:' . basename(__DIR__);
    $encoded = json_encode($settings);
    $exists = $db->fetchRow(
        $db->select('name')->from('table.options')->where('name = ?', $optName)->where('user = ?', 0)->limit(1)
    );
    if ($exists) {
        $db->query(
            $db->update('table.options')->rows(['value' => $encoded])->where('name = ?', $optName)->where('user = ?', 0)
        );
    } else {
        $db->query(
            $db->insert('table.options')->rows(['name' => $optName, 'value' => $encoded, 'user' => 0])
        );
    }

    if (!$isInit && class_exists('\TypechoPlugin\WiAdmin\Db')) {
        try {
            \TypechoPlugin\WiAdmin\Db::purgePageCache('theme.config');
        } catch (\Throwable $e) {
            // 清理失败不影响主题配置保存
        }
    }
}

/* -------------------------------------------------------------------------
 * 文章自定义字段（兼容既有 thumb/views，新增 SEO / 摘要 / 过时 / 专栏 / 点赞）
 * ---------------------------------------------------------------------- */

function themeFields($layout)
{
    $layout->addItem(new \Typecho\Widget\Helper\Form\Element\Text(
        'thumb',
        null,
        '',
        _t('缩略图地址'),
        _t('文章列表与首页卡片使用的图片地址；留空时自动提取正文第一张图片，否则使用默认图')
    ));

    $layout->addItem(new \Typecho\Widget\Helper\Form\Element\Text(
        'views',
        null,
        '0',
        _t('阅读量'),
        _t('访问文章时自动累加（已内置防爬虫与 24h 去重），一般无需手动填写')
    ));

    $layout->addItem(new \Typecho\Widget\Helper\Form\Element\Text(
        'seo_title',
        null,
        '',
        _t('自定义 SEO 标题'),
        _t('留空则使用文章/页面标题，用于页面 &lt;title&gt; 与 OpenGraph/JSON-LD')
    ));

    $layout->addItem(new \Typecho\Widget\Helper\Form\Element\Textarea(
        'seo_desc',
        null,
        '',
        _t('自定义 SEO 描述'),
        _t('留空时自动优先复用 AI 测评速览摘要，否则提取正文摘要')
    ));

    $layout->addItem(new \Typecho\Widget\Helper\Form\Element\Textarea(
        'ai_summary',
        null,
        '',
        _t('AI 测评速览摘要'),
        _t('展示在文章顶部的速览结论卡片中，可通过后台一键生成或手动撰写')
    ));

    $layout->addItem(new \Typecho\Widget\Helper\Form\Element\Select(
        'outdated_status',
        [
            'auto'    => _t('自动（按最后更新时间判断）'),
            'valid'   => _t('强制有效（不显示过时提醒）'),
            'expired' => _t('已失效 / 已下架（显示红色警示）'),
        ],
        'auto',
        _t('时效性状态'),
        _t('适合云服务器限时优惠或历史测评，自动模式默认超过 180 天显示温和提示')
    ));

    $layout->addItem(new \Typecho\Widget\Helper\Form\Element\Text(
        'series_id',
        null,
        '',
        _t('所属系列专栏 ID'),
        _t('填写后台「系列专栏」中的数字 ID，文章页将自动展示合集目录与同系列上下篇')
    ));

    $layout->addItem(new \Typecho\Widget\Helper\Form\Element\Text(
        'likes',
        null,
        '0',
        _t('点赞数'),
        _t('读者点赞时自动累加，一般无需手动填写')
    ));

    $layout->addItem(new \Typecho\Widget\Helper\Form\Element\Text(
        'bgm_url',
        null,
        '',
        _t('文章背景音乐（BGM）'),
        _t('支持 MP3/OGG/M4A 原生音频直链，或网易云音乐单曲链接 / 歌曲 ID；留空不启用')
    ));

    $layout->addItem(new \Typecho\Widget\Helper\Form\Element\Text(
        'bgm_title',
        null,
        '',
        _t('BGM 显示曲名'),
        _t('展示在文章左下角悬浮播放器中，留空默认显示“文章背景音乐”')
    ));

    $layout->addItem(new \Typecho\Widget\Helper\Form\Element\Select(
        'bgm_autoplay',
        [
            '1' => _t('打开文章自动播放（保留左下角悬浮暂停窗）'),
            '0' => _t('手动点击悬浮窗播放'),
        ],
        '1',
        _t('BGM 自动播放'),
        _t('开启后进入文章尝试自动播放；若浏览器拦截未静音自动播放，将在悬浮窗提示并在首次点击页面时启动')
    ));
}

/* -------------------------------------------------------------------------
 * 基础工具与缓存
 * ---------------------------------------------------------------------- */

/**
 * 读取主题配置，空值回退默认值
 */
function wi_opt($key, $default = '')
{
    $options = \Widget\Options::alloc();
    $value = $options->{$key};
    if ($value === null || $value === '') {
        return $default;
    }
    return $value;
}

/**
 * 主题静态资源 URL
 */
function wi_theme_asset($path)
{
    $options = \Widget\Options::alloc();
    $path = ltrim((string) $path, '/');
    if (strpos($path, 'assets/') !== 0) {
        $path = 'assets/' . $path;
    }
    return \Typecho\Common::url($path, $options->themeUrl);
}

/**
 * 读取并校验后台基本设置中的自定义网站 ICON 链接（留空或非法时返回空串）
 */
function wi_custom_site_icon(): string
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    try {
        $options = \Widget\Options::alloc();
        $raw = trim((string) ($options->siteIcon ?? ''));
    } catch (\Throwable $e) {
        $raw = '';
    }
    if ($raw === '' || preg_match('/[\x00-\x1F\x7F\s\'"<>()\\\\]/', $raw)) {
        return $cached = '';
    }
    if (preg_match('/^(?:javascript|vbscript|data):/i', $raw)) {
        return $cached = '';
    }
    if (strpos($raw, '/') === 0) {
        if (strpos($raw, '//') === 0) {
            return $cached = '';
        }
        return $cached = $raw;
    }
    if (!preg_match('#^https?://#i', $raw)) {
        return $cached = '';
    }
    $safe = (string) \Typecho\Common::safeUrl($raw);
    if ($safe === '' || !filter_var($safe, FILTER_VALIDATE_URL)) {
        return $cached = '';
    }
    return $cached = $safe;
}

/**
 * 根据图标 URL 后缀推导准确的 MIME 类型
 */
function wi_icon_mime(string $url): string
{
    $path = (string) parse_url($url, PHP_URL_PATH);
    $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
    if ($ext === 'webp') {
        return 'image/webp';
    }
    if ($ext === 'svg') {
        return 'image/svg+xml';
    }
    if ($ext === 'ico') {
        return 'image/x-icon';
    }
    if ($ext === 'jpg' || $ext === 'jpeg') {
        return 'image/jpeg';
    }
    if ($ext === 'gif') {
        return 'image/gif';
    }
    return 'image/png';
}

/**
 * 主题图片资源 URL（磁盘存在同名 .webp 时优先返回 WebP，否则回退原图）
 */
function wi_theme_image($path)
{
    static $resolved = [];
    $path = ltrim((string) $path, '/');
    if (strpos($path, 'assets/') !== 0) {
        $path = 'assets/' . $path;
    }
    if (!isset($resolved[$path])) {
        $target = $path;
        if (preg_match('/\.(jpe?g|png)$/i', $path)) {
            $webp = (string) preg_replace('/\.(jpe?g|png)$/i', '.webp', $path);
            if (is_file(__DIR__ . '/' . $webp)) {
                $target = $webp;
            }
        }
        $resolved[$path] = wi_theme_asset($target);
    }
    return $resolved[$path];
}

/**
 * 基于主题目录 filemtime 生成静态资源版本号，文件不存在时回退 2.1
 */
function wi_asset_ver($relPath)
{
    $relPath = ltrim((string) $relPath, '/');
    $candidates = [
        __DIR__ . '/' . $relPath,
    ];
    if (strpos($relPath, 'assets/') !== 0) {
        $candidates[] = __DIR__ . '/assets/' . $relPath;
    }
    foreach ($candidates as $fullPath) {
        if (is_file($fullPath)) {
            $mtime = @filemtime($fullPath);
            if ($mtime !== false && $mtime > 0) {
                return (string) $mtime;
            }
        }
    }
    return '2.1';
}

/**
 * 站点内链接
 */
function wi_url($path = '')
{
    $options = \Widget\Options::alloc();
    return \Typecho\Common::url($path, $options->siteUrl);
}

/**
 * 首页链接
 */
function wi_home_url($path = '')
{
    $options = \Widget\Options::alloc();
    return \Typecho\Common::url($path, $options->index);
}

/**
 * 独立页面链接
 */
function wi_page_url($slug)
{
    return wi_home_url($slug . '.html');
}

/**
 * 分类链接
 */
function wi_category_url($slug)
{
    return wi_home_url('category/' . rawurlencode($slug) . '/');
}

/**
 * Typecho 登录页链接（可选登录成功后的回跳地址）
 */
function wi_login_url($redirect = '')
{
    $options = \Widget\Options::alloc();
    $loginUrl = (string) $options->loginUrl;
    if ($loginUrl === '') {
        $loginUrl = wi_url('admin/login.php');
    }
    $redirect = trim((string) $redirect);
    if ($redirect !== '') {
        $sep = strpos($loginUrl, '?') !== false ? '&' : '?';
        $loginUrl .= $sep . 'referer=' . rawurlencode($redirect);
    }
    return $loginUrl;
}

/**
 * HTML 转义
 */
function wi_esc($string)
{
    return htmlspecialchars((string) $string, ENT_QUOTES, 'UTF-8');
}

/**
 * 轻量缓存目录（与 WiAdmin\Db::cacheDir 对齐：优先 /dev/shm/wi-blog-cache，回退 usr/uploads/wi-cache）
 */
function wi_cache_dir()
{
    static $dir = null;
    if ($dir !== null) {
        return $dir;
    }
    $class = wi_admin_class();
    if ($class && method_exists($class, 'cacheDir')) {
        try {
            return $dir = (string) $class::cacheDir();
        } catch (\Throwable $e) {
        }
    }
    $shm = '/dev/shm/wi-blog-cache';
    if ((@is_dir($shm) && @is_writable($shm)) || (!@is_dir($shm) && @is_dir('/dev/shm') && @is_writable('/dev/shm') && @mkdir($shm, 0755, true))) {
        return $dir = $shm;
    }
    return $dir = __TYPECHO_ROOT_DIR__ . '/usr/uploads/wi-cache';
}

/**
 * 轻量缓存读取（复用 WiAdmin\Db::cacheGet 共享 RAM 缓存 + 请求内 L1 缓存）
 */
function wi_cache_get($key)
{
    $key = (string) $key;
    $class = wi_admin_class();
    if ($class && method_exists($class, 'cacheGet')) {
        try {
            return $class::cacheGet($key);
        } catch (\Throwable $e) {
            return null;
        }
    }
    $safe = substr((string) preg_replace('/[^a-zA-Z0-9_\-]/', '_', $key), 0, 60);
    $path = wi_cache_dir() . '/' . $safe . '__' . substr(md5($key), 0, 12) . '.cache.php';
    if (!is_file($path)) {
        return null;
    }
    $raw = @file_get_contents($path);
    if (!is_string($raw) || $raw === '') {
        return null;
    }
    $json = preg_replace('/^\s*<\?php\s+exit;\s*\?>\r?\n?/', '', $raw, 1);
    $decoded = json_decode((string) $json, true);
    if (!is_array($decoded) || !array_key_exists('exp', $decoded) || !array_key_exists('data', $decoded)) {
        @unlink($path);
        return null;
    }
    $exp = (int) $decoded['exp'];
    if ($exp > 0 && $exp < time()) {
        @unlink($path);
        return null;
    }
    return $decoded['data'];
}

/**
 * 轻量缓存写入（复用 WiAdmin\Db::cacheSet 共享 RAM 缓存，失败静默忽略）
 */
function wi_cache_set($key, $value, $ttl = 300)
{
    $key = (string) $key;
    $ttl = intval($ttl);
    $class = wi_admin_class();
    if ($class && method_exists($class, 'cacheSet')) {
        try {
            $class::cacheSet($key, $value, $ttl);
            return;
        } catch (\Throwable $e) {
            // 静默降级
        }
    }
    $dir = wi_cache_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return;
    }
    $payload = json_encode([
        'exp'  => $ttl > 0 ? time() + $ttl : 0,
        'data' => $value,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($payload)) {
        return;
    }
    $safe = substr((string) preg_replace('/[^a-zA-Z0-9_\-]/', '_', $key), 0, 60);
    $path = $dir . '/' . $safe . '__' . substr(md5($key), 0, 12) . '.cache.php';
    @file_put_contents($path, "<?php exit; ?>\n" . $payload, LOCK_EX);
}

/**
 * 内置线性 SVG 图标注册表（name => ['viewBox' => ..., 'inner' => ...]）
 */
function wi_icon_definitions(): array
{
    static $defs = null;
    if ($defs !== null) {
        return $defs;
    }

    $paths = [
        'search'        => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
        'clock'         => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'eye'           => '<path d="M2 12s3.6-6.5 10-6.5S22 12 22 12s-3.6 6.5-10 6.5S2 12 2 12Z"/><circle cx="12" cy="12" r="2.8"/>',
        'comment'       => '<path d="M21 11.5a8.4 8.4 0 0 1-8.5 8.4 8.7 8.7 0 0 1-3.9-.9L3 21l1.9-5a8.2 8.2 0 0 1-1-4A8.4 8.4 0 0 1 12.5 3 8.4 8.4 0 0 1 21 11.5Z"/>',
        'arrow-right'   => '<path d="M4 12h16"/><path d="m14 6 6 6-6 6"/>',
        'arrow-up'      => '<path d="M12 20V4"/><path d="m6 10 6-6 6 6"/>',
        'copy'          => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/>',
        'check'         => '<path d="m4 12 5 5L20 6"/>',
        'menu'          => '<path d="M4 7h16"/><path d="M4 12h16"/><path d="M4 17h16"/>',
        'close'         => '<path d="m6 6 12 12"/><path d="m18 6-12 12"/>',
        'chevron-left'  => '<path d="m15 5-7 7 7 7"/>',
        'chevron-right' => '<path d="m9 5 7 7-7 7"/>',
        'chevron-down'  => '<path d="m6 9 6 6 6-6"/>',
        'chevron-up'    => '<path d="m6 15 6-6 6 6"/>',
        'tag'           => '<path d="M3 12V4a1 1 0 0 1 1-1h8l9 9-8 8-9-9Z"/><circle cx="7.5" cy="7.5" r="1.4"/>',
        'fire'          => '<path d="M12 3c1 3.2 4.5 4.6 4.5 9a4.5 4.5 0 0 1-9 0c0-1.6.6-2.8 1.4-3.8.3 1.2.9 2 1.6 2.4C10 8.2 10.4 5.4 12 3Z"/>',
        'flame'         => '<path d="M12 2.8c1.4 3 4.8 4.8 4.8 9.4a4.8 4.8 0 0 1-9.6 0c0-2 .9-3.6 2-4.8.2 1.2.8 2.1 1.6 2.5-.3-2.4.2-5 1.2-7.1Z"/><path d="M12 17a2 2 0 0 0 2-2c0-1.2-.8-2-2-3-1.2 1-2 1.8-2 3a2 2 0 0 0 2 2Z"/>',
        'calendar'      => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/>',
        'user'          => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6.5 8-6.5s8 2.5 8 6.5"/>',
        'gift'          => '<rect x="3" y="8" width="18" height="13" rx="2"/><path d="M3 12h18M12 8v13"/><path d="M12 8c-2.5 0-4-1.2-4-2.8C8 4 9 3.2 10.2 3.2 11.5 3.2 12 4.6 12 8Zm0 0c2.5 0 4-1.2 4-2.8C16 4 15 3.2 13.8 3.2 12.5 3.2 12 4.6 12 8Z"/>',
        'link'          => '<path d="M10 13a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1.5 1.5"/><path d="M14 11a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1.5-1.5"/>',
        'home'          => '<path d="m3 11 9-8 9 8"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
        'spark'         => '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M5.6 5.6l2.8 2.8M15.6 15.6l2.8 2.8M18.4 5.6l-2.8 2.8M8.4 15.6l-2.8 2.8"/>',
        'sparkles'      => '<path d="M12 3l1.6 4.4L18 9l-4.4 1.6L12 15l-1.6-4.4L6 9l4.4-1.6L12 3Z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8L19 15Z"/><path d="M5 16l.6 1.6L7.2 18l-1.6.6L5 20.2l-.6-1.6L2.8 18l1.6-.4L5 16Z"/>',
        'sun'           => '<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2.2M12 19.3v2.2M4.7 4.7l1.6 1.6M17.7 17.7l1.6 1.6M2.5 12h2.2M19.3 12h2.2M4.7 19.3l1.6-1.6M17.7 6.3l1.6-1.6"/>',
        'moon'          => '<path d="M20.4 14.2A8.5 8.5 0 0 1 9.8 3.6a8.5 8.5 0 1 0 10.6 10.6Z"/>',
        'volume'        => '<path d="M11 5 6 9H3v6h3l5 4V5Z"/><path d="M15.5 8.5a5 5 0 0 1 0 7"/><path d="M18.5 5.8a8.8 8.8 0 0 1 0 12.4"/>',
        'megaphone'     => '<path d="m3 11 13-5v12L3 13v-2Z"/><path d="M16 9.5a3 3 0 0 1 0 5"/><path d="M6.5 13.5 8 19h2.4l-1.2-5"/>',
        'lock'          => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7.5a4 4 0 0 1 8 0V11"/><circle cx="12" cy="16" r="1"/>',
        'unlock'        => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7.5a4 4 0 0 1 7.6-1.7"/><circle cx="12" cy="16" r="1"/>',
        'list'          => '<path d="M8 6h13M8 12h13M8 18h13"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/>',
        'toc'           => '<path d="M4 6h16M4 12h11M4 18h14"/>',
        'share'         => '<circle cx="18" cy="5" r="2.6"/><circle cx="6" cy="12" r="2.6"/><circle cx="18" cy="19" r="2.6"/><path d="m8.4 13.3 7.2 4.4M15.6 6.3l-7.2 4.4"/>',
        'folder'        => '<path d="M3 6.5A1.5 1.5 0 0 1 4.5 5H9l2 2h8.5A1.5 1.5 0 0 1 21 8.5v9a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 17.5v-11Z"/>',
        'bookmark'      => '<path d="M6 4.5A1.5 1.5 0 0 1 7.5 3h9A1.5 1.5 0 0 1 18 4.5V21l-6-4-6 4V4.5Z"/>',
        'external-link' => '<path d="M14 4h6v6"/><path d="M10 14 20 4"/><path d="M19 13v6a1.5 1.5 0 0 1-1.5 1.5h-12A1.5 1.5 0 0 1 4 19V7.5A1.5 1.5 0 0 1 5.5 6H11"/>',
        'grid'          => '<rect x="3.5" y="3.5" width="7" height="7" rx="1.2"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.2"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.2"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.2"/>',
        'award'         => '<circle cx="12" cy="9" r="5.5"/><path d="M8.5 13.8 7 21l5-2.6L17 21l-1.5-7.2"/>',
        'shield'        => '<path d="M12 3 4.5 6v5.5c0 4.6 3.1 8.3 7.5 9.5 4.4-1.2 7.5-4.9 7.5-9.5V6L12 3Z"/><path d="m9.2 12 2 2 3.8-4"/>',
        'info'          => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><circle cx="12" cy="8" r=".8"/>',
        'alert'         => '<path d="M12 3.5 2.8 19.5h18.4L12 3.5Z"/><path d="M12 10v4.2"/><circle cx="12" cy="16.8" r=".7"/>',
        'code'          => '<path d="m8 7-5 5 5 5"/><path d="m16 7 5 5-5 5"/><path d="m13.5 5-3 14"/>',
        'server'        => '<rect x="3" y="4" width="18" height="6.5" rx="1.5"/><rect x="3" y="13.5" width="18" height="6.5" rx="1.5"/><circle cx="7" cy="7.2" r=".9"/><circle cx="7" cy="16.7" r=".9"/>',
        'globe'         => '<circle cx="12" cy="12" r="9"/><path d="M3.5 12h17"/><path d="M12 3a13 13 0 0 1 0 18 13 13 0 0 1 0-18Z"/>',
        'thumbs-up'     => '<path d="M7 11v9H4a1 1 0 0 1-1-1v-7a1 1 0 0 1 1-1h3Zm0 0 3.7-7.1A1.6 1.6 0 0 1 13.6 4.7L12.7 9h6.1a2 2 0 0 1 1.9 2.5l-1.5 6.3A2 2 0 0 1 17.3 20H7"/>',
        'layers'        => '<path d="m12 3 9 4.5-9 4.5-9-4.5L12 3Z"/><path d="m3 12 9 4.5 9-4.5"/><path d="m3 16.5 9 4.5 9-4.5"/>',
        'activity'      => '<path d="M3 12h4l2.5-7 5 14 2.5-7H21"/>',
        'cpu'           => '<rect x="6" y="6" width="12" height="12" rx="1.5"/><rect x="9.5" y="9.5" width="5" height="5" rx=".5"/><path d="M9 2v4M15 2v4M9 18v4M15 18v4M2 9h4M2 15h4M18 9h4M18 15h4"/>',
        'check-circle'  => '<circle cx="12" cy="12" r="9"/><path d="m8.5 12.2 2.4 2.4 4.8-5.2"/>',
        'x-circle'      => '<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/>',
        'zoom-in'       => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5M11 8v6M8 11h6"/>',
        'login'         => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="m10 17 5-5-5-5"/><path d="M15 12H3"/>',
        'user-plus'     => '<circle cx="9.5" cy="8" r="3.8"/><path d="M2.5 20.5c0-3.8 3.1-6 7-6s7 2.2 7 6"/><path d="M19 8v6M16 11h6"/>',
        'rss'           => '<path d="M4 11a9 9 0 0 1 9 9"/><path d="M4 4a16 16 0 0 1 16 16"/><circle cx="5.5" cy="18.5" r="1.5"/>',
        'archive'       => '<rect x="3" y="4" width="18" height="4.5" rx="1"/><path d="M5 8.5V19a1.5 1.5 0 0 0 1.5 1.5h11A1.5 1.5 0 0 0 19 19V8.5"/><path d="M10 13h4"/>',
    ];

    $defs = [];
    foreach ($paths as $key => $inner) {
        $defs[$key] = [
            'viewBox' => '0 0 24 24',
            'inner'   => $inner,
        ];
    }
    return $defs;
}

/**
 * 请求级已使用 SVG 图标登记表
 */
function wi_icon_used(?string $markName = null): array
{
    static $used = [];
    if ($markName !== null && $markName !== '') {
        $used[$markName] = true;
    }
    return $used;
}

/**
 * 输出紧凑 SVG <use> 图标引用（定义统一由页脚 wi_render_icon_sprite() 输出）
 */
function wi_icon($name, $class = '')
{
    $defs = wi_icon_definitions();
    $key = (is_string($name) && isset($defs[$name])) ? $name : 'spark';
    wi_icon_used($key);

    $viewBox = $defs[$key]['viewBox'];
    $classAttr = $class !== '' ? ' ' . wi_esc($class) : '';
    return '<svg class="wi-icon' . $classAttr . '" viewBox="' . $viewBox . '" aria-hidden="true"><use href="#wi-ic-' . $key . '"></use></svg>';
}

/**
 * 输出当前请求实际使用到的 SVG <symbol> 隐藏雪碧图（每个页面仅输出一次）
 * 描边属性已统一下沉至 CSS .wi-icon 规则，去除重复 <g> 包装节省 HTML 体积。
 */
function wi_render_icon_sprite(): void
{
    static $rendered = [];
    $used = wi_icon_used();
    if (empty($used)) {
        return;
    }

    $defs = wi_icon_definitions();
    $symbols = '';
    foreach ($used as $key => $_) {
        if (isset($rendered[$key]) || !isset($defs[$key])) {
            continue;
        }
        $rendered[$key] = true;
        $def = $defs[$key];
        $symbols .= '<symbol id="wi-ic-' . $key . '" viewBox="' . $def['viewBox'] . '">'
            . $def['inner']
            . '</symbol>';
    }

    if ($symbols === '') {
        return;
    }

    echo '<svg xmlns="http://www.w3.org/2000/svg" class="wi-icon-sprite" aria-hidden="true" style="position:absolute;width:0;height:0;overflow:hidden"><defs>'
        . $symbols
        . '</defs></svg>';
}

/**
 * 渲染导航图标（支持 `svg:<name>` 线性 SVG 图标与普通文本/Emoji 向下兼容）
 */
function wi_render_nav_icon($icon, $class = 'nav-svg')
{
    $icon = trim((string) $icon);
    if ($icon === '') {
        return '';
    }
    if (stripos($icon, 'svg:') === 0) {
        $svgName = strtolower(trim(substr($icon, 4)));
        if ($svgName !== '' && preg_match('/^[a-z0-9-]+$/', $svgName)) {
            return wi_icon($svgName, $class);
        }
        return '';
    }
    return '<span class="nav-icon-text">' . wi_esc($icon) . '</span>';
}

/**
 * 解析逗号分隔的关键词
 */
function wi_parse_list($string, $limit = 12)
{
    $string = str_replace(['，', '、', '|'], ',', (string) $string);
    $parts = array_filter(array_map('trim', explode(',', $string)));
    return array_slice(array_values(array_unique($parts)), 0, $limit);
}

/* -------------------------------------------------------------------------
 * 分类色板、计数与过滤辅助
 * ---------------------------------------------------------------------- */

/**
 * 判断分类是否为默认的「未分类 / uncategorized」
 */
function wi_is_uncategorized($row)
{
    if (!is_array($row)) {
        return false;
    }
    $slug = isset($row['slug']) ? strtolower(trim((string) $row['slug'])) : '';
    $name = isset($row['name']) ? trim((string) $row['name']) : '';
    return $slug === 'uncategorized' || $name === '未分类';
}

/**
 * 从文章所属分类中选取主显示分类（优先跳过「未分类」）
 */
function wi_primary_category($categories)
{
    if (empty($categories) || !is_array($categories)) {
        return null;
    }
    foreach ($categories as $cat) {
        if (!wi_is_uncategorized($cat)) {
            return $cat;
        }
    }
    return $categories[0];
}

/**
 * 分类卡片高对比 5 色徽章色板（红/蓝/绿/琥珀/靛蓝，支持 WiAdmin 自定义主题色覆盖）
 */
function wi_cat_palette($index, $customColor = '')
{
    $safe = wi_safe_color($customColor);
    if ($safe !== '') {
        return $safe;
    }
    $palette = ['#dc2626', '#2563eb', '#16a34a', '#d97706', '#4f46e5'];
    $idx = abs(intval($index)) % count($palette);
    return $palette[$idx];
}

/**
 * 分类展示文章数格式（默认 10+ / 30+ / 15+ / 1+ / 0+，支持返回精确数）
 */
function wi_cat_count_label($count, $exact = false)
{
    $count = max(0, intval($count));
    if ($exact) {
        return (string) $count;
    }
    if ($count >= 10) {
        return (intval(floor($count / 5)) * 5) . '+';
    }
    return $count . '+';
}

/* -------------------------------------------------------------------------
 * 批量预取文章字段与分类（彻底消除列表页 / 详情页 N+1 SQL）
 * ---------------------------------------------------------------------- */

/**
 * 从 CID 数组或 Typecho Widget 列表中提取去重后的正整数 CID 列表
 */
function wi_extract_cids($source)
{
    $cids = [];
    if (is_array($source)) {
        foreach ($source as $v) {
            $id = is_array($v) && isset($v['cid']) ? intval($v['cid']) : intval($v);
            if ($id > 0) {
                $cids[$id] = $id;
            }
        }
    } elseif (is_object($source)) {
        if ($source instanceof \Typecho\Widget && method_exists($source, 'have') && $source->have()) {
            foreach ($source->toArray('cid') as $v) {
                $id = intval($v);
                if ($id > 0) {
                    $cids[$id] = $id;
                }
            }
        } elseif (isset($source->cid) && intval($source->cid) > 0) {
            $id = intval($source->cid);
            $cids[$id] = $id;
        }
    }
    return array_values($cids);
}

/**
 * 内部存储：文章自定义字段与分类的请求级预取表
 */
function &wi_prefetch_store($bucket)
{
    static $stores = [
        'fields'     => [],
        'categories' => [],
    ];
    return $stores[$bucket];
}

/**
 * 将缓存中已附带的预取结果直接注入请求级预取表（跳过重复 SQL）
 */
function wi_prefetch_seed(string $bucket, array $map): void
{
    if ($bucket !== 'fields' && $bucket !== 'categories') {
        return;
    }
    $store = &wi_prefetch_store($bucket);
    foreach ($map as $cid => $val) {
        $cid = intval($cid);
        if ($cid > 0 && is_array($val) && !array_key_exists($cid, $store)) {
            $store[$cid] = $val;
        }
    }
}

/**
 * 批量预取文章自定义字段（单次 WHERE cid IN (...) 覆盖 thumb / views / likes / favs / seo_* / series_id 等）
 */
function wi_prefetch_post_fields($source)
{
    $cids = wi_extract_cids($source);
    if (empty($cids)) {
        return;
    }
    $store = &wi_prefetch_store('fields');
    $missing = [];
    foreach ($cids as $cid) {
        if (!array_key_exists($cid, $store)) {
            $missing[] = $cid;
            $store[$cid] = [];
        }
    }
    if (empty($missing)) {
        return;
    }
    try {
        $db = \Typecho\Db::get();
        $rows = $db->fetchAll(
            $db->select('cid', 'name', 'type', 'str_value', 'int_value', 'float_value')
                ->from('table.fields')
                ->where('cid IN ?', $missing)
        ) ?: [];
        foreach ($rows as $row) {
            $cid = intval($row['cid']);
            $name = (string) $row['name'];
            $type = (string) $row['type'];
            if ($type === 'int') {
                $val = intval($row['int_value']);
                if ($val === 0 && isset($row['str_value']) && is_numeric($row['str_value'])) {
                    $val = intval($row['str_value']);
                }
                $store[$cid][$name] = (string) $val;
            } elseif ($type === 'float') {
                $store[$cid][$name] = (string) $row['float_value'];
            } elseif ($type === 'json') {
                $store[$cid][$name] = (string) $row['str_value'];
            } else {
                $str = trim((string) $row['str_value']);
                if ($str === '' && intval($row['int_value']) !== 0) {
                    $str = (string) intval($row['int_value']);
                }
                $store[$cid][$name] = $str;
            }
        }
    } catch (\Throwable $e) {
        // 预取失败时保持空映射，避免抛出异常中断渲染
    }
}

/**
 * 读取指定文章的完整自定义字段映射（未预取时仅查 1 次并缓存至本次请求结束）
 */
function wi_post_fields_map($cid)
{
    $cid = intval($cid);
    if ($cid <= 0) {
        return [];
    }
    $store = &wi_prefetch_store('fields');
    if (!array_key_exists($cid, $store)) {
        wi_prefetch_post_fields([$cid]);
    }
    return $store[$cid];
}

/**
 * 批量预取文章分类（优先仅查主键覆盖索引 relationships + 复用缓存分类树，移除 SQL ORDER BY 改 PHP 内存排序）
 */
function wi_prefetch_post_categories($source)
{
    $cids = wi_extract_cids($source);
    if (empty($cids)) {
        return;
    }
    $store = &wi_prefetch_store('categories');
    $missing = [];
    foreach ($cids as $cid) {
        if (!array_key_exists($cid, $store)) {
            $missing[] = $cid;
            $store[$cid] = [];
        }
    }
    if (empty($missing)) {
        return;
    }
    try {
        $db = \Typecho\Db::get();
        $allCats = wi_all_categories_cached();
        $catByMid = [];
        if (!empty($allCats['rows']) && is_array($allCats['rows'])) {
            foreach ($allCats['rows'] as $idx => $cr) {
                $mid = intval($cr['mid'] ?? 0);
                if ($mid > 0) {
                    $catByMid[$mid] = [
                        'mid'         => $mid,
                        'name'        => (string) ($cr['name'] ?? ''),
                        'slug'        => (string) ($cr['slug'] ?? ''),
                        'description' => '',
                        'order'       => isset($cr['order']) ? intval($cr['order']) : intval($idx),
                        'parent'      => intval($cr['parent'] ?? 0),
                        'count'       => intval($cr['count'] ?? 0),
                        'permalink'   => isset($cr['url']) && $cr['url'] !== '' ? (string) $cr['url'] : wi_category_url((string) ($cr['slug'] ?? '')),
                    ];
                }
            }
        }

        if (!empty($catByMid)) {
            // 仅查 typecho_relationships 主键覆盖索引，零 JOIN、零 Using temporary/filesort
            $relRows = $db->fetchAll(
                $db->select('cid', 'mid')
                    ->from('table.relationships')
                    ->where('cid IN ?', $missing)
            ) ?: [];
            foreach ($relRows as $rel) {
                $mid = intval($rel['mid']);
                if (!isset($catByMid[$mid])) {
                    continue;
                }
                $cid = intval($rel['cid']);
                $store[$cid][] = $catByMid[$mid];
            }
        } else {
            // 回退路径：仍移除 SQL ORDER BY 避免 Using temporary; Using filesort
            $rows = $db->fetchAll(
                $db->select('r.cid', 'm.mid', 'm.name', 'm.slug', 'm.description', 'm.order', 'm.parent', 'm.count')
                    ->from('table.relationships AS r')
                    ->join('table.metas AS m', 'r.mid = m.mid', \Typecho\Db::INNER_JOIN)
                    ->where('m.type = ?', 'category')
                    ->where('r.cid IN ?', $missing)
            ) ?: [];
            foreach ($rows as $row) {
                $cid = intval($row['cid']);
                $slug = (string) $row['slug'];
                $store[$cid][] = [
                    'mid'         => intval($row['mid']),
                    'name'        => (string) $row['name'],
                    'slug'        => $slug,
                    'description' => (string) ($row['description'] ?? ''),
                    'order'       => intval($row['order'] ?? 0),
                    'parent'      => intval($row['parent'] ?? 0),
                    'count'       => intval($row['count'] ?? 0),
                    'permalink'   => wi_category_url($slug),
                ];
            }
        }

        // PHP 内存按 order ASC, mid ASC 排序
        foreach ($missing as $cid) {
            if (count($store[$cid]) > 1) {
                usort($store[$cid], static function ($a, $b) {
                    $oa = intval($a['order'] ?? 0);
                    $ob = intval($b['order'] ?? 0);
                    return $oa === $ob ? (intval($a['mid']) <=> intval($b['mid'])) : ($oa <=> $ob);
                });
            }
        }
    } catch (\Throwable $e) {
        // 静默忽略
    }
}

/**
 * 获取文章分类列表（支持传 Archive 对象或整数 CID，优先命中批量预取表）
 */
function wi_post_categories($archive)
{
    $cid = 0;
    if (is_int($archive) || is_numeric($archive)) {
        $cid = intval($archive);
    } elseif (is_object($archive)) {
        $cid = isset($archive->cid) ? intval($archive->cid) : 0;
    } else {
        return [];
    }

    if ($cid > 0) {
        $store = &wi_prefetch_store('categories');
        if (array_key_exists($cid, $store)) {
            return $store[$cid];
        }
    }

    if (!is_object($archive)) {
        return [];
    }

    try {
        $cats = $archive->categories;
        return is_array($cats) ? $cats : [];
    } catch (\Throwable $e) {
        return [];
    }
}

/* -------------------------------------------------------------------------
 * 文章字段、阅读量、点赞、专栏与时效性
 * ---------------------------------------------------------------------- */

/**
 * 安全读取文章自定义字段，空值回退默认值（命中请求级预取表，零重复 SQL）
 */
function wi_post_field($archive, $key, $default = '')
{
    $key = trim((string) $key);
    if ($key === '' || !is_object($archive)) {
        return $default;
    }

    $cid = isset($archive->cid) ? intval($archive->cid) : 0;
    if ($cid > 0) {
        $map = wi_post_fields_map($cid);
        if (isset($map[$key]) && trim((string) $map[$key]) !== '') {
            return trim((string) $map[$key]);
        }
        return $default;
    }

    try {
        if ($archive->fields) {
            $val = $archive->fields->{$key};
            if ($val !== null && trim((string) $val) !== '') {
                return trim((string) $val);
            }
        }
    } catch (\Throwable $e) {
        // 忽略
    }

    return $default;
}

/**
 * 读取文章原始正文文本（优先 $archive->text 跳过 Markdown/AutoP 解析，缺失时回退 $archive->content）
 */
function wi_raw_post_text($archive)
{
    if (is_string($archive)) {
        return $archive;
    }
    if (!is_object($archive)) {
        return '';
    }
    try {
        $text = isset($archive->text) ? (string) $archive->text : '';
        if ($text !== '') {
            return $text;
        }
    } catch (\Throwable $e) {
        // 回退读取已渲染正文
    }
    try {
        return (string) $archive->content;
    } catch (\Throwable $e) {
        return '';
    }
}

/**
 * 彻底剥离隐藏/权限/付费短代码整块内容（[ri-login-hide]/[ri-reply-hide]/[ri-hide]/[rihide]/[wi-pay-hide]/[hide]），严防泄露
 */
function wi_strip_hidden_shortcodes($raw)
{
    $text = (string) $raw;
    if ($text === '' || stripos($text, 'hide') === false) {
        return $text;
    }
    $text = (string) preg_replace(
        '/\[(ri-(?:login-|reply-)?hide|rihide|wi-pay-hide|hide)\b[^\]]*\].*?\[\/\1\]/is',
        '',
        $text
    );
    if (stripos($text, '[ri') !== false || stripos($text, '[wi-pay-hide') !== false) {
        $text = (string) preg_replace('/\[(ri-(?:login-|reply-)?hide|rihide|wi-pay-hide)\b[^\]]*\].*/is', '', $text);
    }
    return $text;
}

/**
 * 判断文章是否包含音视频附件（基于全站音视频附件 CID 集合，静态 L1 + RAM L2 缓存 300s）
 */
function wi_post_has_media_attachment($cid): bool
{
    $cid = intval($cid);
    if ($cid <= 0) {
        return false;
    }

    static $cidMap = null;
    if ($cidMap === null) {
        $cached = wi_cache_get('site_media_att_cids');
        if (is_array($cached)) {
            $cidMap = $cached;
        } else {
            $cidMap = [];
            try {
                $db = \Typecho\Db::get();
                $rows = $db->fetchAll(
                    $db->select('parent', 'text')
                        ->from('table.contents')
                        ->where('type = ?', 'attachment')
                        ->where('parent > ?', 0)
                ) ?: [];
                foreach ($rows as $row) {
                    $parent = intval($row['parent']);
                    if ($parent <= 0 || isset($cidMap[$parent])) {
                        continue;
                    }
                    $raw = (string) ($row['text'] ?? '');
                    if ($raw === '') {
                        continue;
                    }
                    if (
                        stripos($raw, 'video/') !== false
                        || stripos($raw, 'audio/') !== false
                        || preg_match('/\.(?:mp4|webm|m4v|ogv|mp3|wav|ogg|m4a|flac|aac)(?:["\'?\s]|$)/i', $raw)
                    ) {
                        $cidMap[$parent] = 1;
                    }
                }
                wi_cache_set('site_media_att_cids', $cidMap, 300);
            } catch (\Throwable $e) {
                $cidMap = [];
            }
        }
    }

    return !empty($cidMap[$cid]);
}

/**
 * 侧栏最新文章缓存（静态 L1 + RAM L2 缓存 300s，发布/修改/删除文章由 Db::purgePageCache 自动失效）
 */
function wi_recent_posts_cached($limit = 5): array
{
    static $memo = [];
    $limit = max(1, min(20, intval($limit)));
    if (isset($memo[$limit])) {
        return $memo[$limit];
    }

    $cacheKey = 'site_recent_sidebar_' . $limit;
    $cached = wi_cache_get($cacheKey);
    if (is_array($cached)) {
        return $memo[$limit] = $cached;
    }

    $items = [];
    try {
        $db = \Typecho\Db::get();
        $rows = $db->fetchAll(
            $db->select('cid', 'title', 'slug', 'created', 'text', 'password', 'type')
                ->from('table.contents')
                ->where('type = ?', 'post')
                ->where('status = ?', 'publish')
                ->where('created < ?', time())
                ->order('created', \Typecho\Db::SORT_DESC)
                ->limit($limit)
        ) ?: [];

        $cids = [];
        foreach ($rows as $row) {
            $cid = intval($row['cid']);
            if ($cid > 0) {
                $cids[] = $cid;
            }
        }
        if (!empty($cids)) {
            wi_prefetch_post_fields($cids);
        }

        $options = \Widget\Options::alloc();
        foreach ($rows as $row) {
            $cid = intval($row['cid']);
            if ($cid <= 0) {
                continue;
            }
            $isProtected = isset($row['password']) && (string) $row['password'] !== '';
            $title = $isProtected ? _t('此内容被密码保护') : (string) $row['title'];
            $created = intval($row['created']);
            $routeParams = [
                'cid'   => $cid,
                'slug'  => (string) ($row['slug'] ?? ''),
                'year'  => date('Y', $created),
                'month' => date('m', $created),
                'day'   => date('d', $created),
            ];
            $permalink = '';
            try {
                $permalink = (string) \Typecho\Router::url('post', $routeParams, $options->index);
            } catch (\Throwable $e) {
                $permalink = '';
            }
            if ($permalink === '' || strpos($permalink, '{') !== false) {
                $permalink = wi_home_url('archives/' . $cid . '/');
            }

            $stub = (object) [
                'cid'  => $cid,
                'text' => $isProtected ? '' : (string) ($row['text'] ?? ''),
            ];
            $thumb = wi_thumbnail($stub);
            $items[] = [
                'cid'              => $cid,
                'title'            => $title,
                'permalink'        => $permalink,
                'created'          => $created,
                'thumb'            => $thumb,
                'is_default_thumb' => wi_is_default_thumb($thumb),
            ];
        }

        wi_cache_set($cacheKey, $items, 300);
    } catch (\Throwable $e) {
        $items = [];
    }

    return $memo[$limit] = $items;
}

/**
 * 获取文章缩略图地址（优先级：自定义字段 thumb > 原始正文首图[受 auto_first_image 控制] > 随机缩略图池 > 默认占位图）
 */
function wi_thumbnail($archive, $fallback = '')
{
    if (is_object($archive) && isset($archive->_thumb) && is_string($archive->_thumb) && $archive->_thumb !== '') {
        return $archive->_thumb;
    }

    $cfg = wi_display_settings();
    $thumb = wi_post_field($archive, 'thumb', '');
    if ($thumb !== '' && wi_is_default_thumb($thumb)) {
        $thumb = '';
    }

    if ($thumb === '' && !empty($cfg['auto_first_image'])) {
        $raw = wi_raw_post_text($archive);
        if ($raw !== '') {
            // 先剥离隐藏短代码，避免隐藏块内图片泄露为公开封面图
            $raw = wi_strip_hidden_shortcodes($raw);
            if (strpos($raw, '```') !== false || strpos($raw, '~~~') !== false) {
                $raw = (string) preg_replace('/(```|~~~)[^\n]*\n?.*?\1/s', '', $raw);
            }
            if (stripos($raw, '<img') !== false || strpos($raw, '![') !== false) {
                $pattern = '/<img\b[^>]*\ssrc\s*=\s*["\']([^"\']+)["\']|!\[[^\]]*\]\(\s*<?([^)\s>"\']+)>?(?:\s+["\'][^"\']*["\'])?\s*\)/i';
                $offset = 0;
                while (preg_match($pattern, $raw, $match, PREG_OFFSET_CAPTURE, $offset)) {
                    $rawCand = (isset($match[1][0]) && $match[1][0] !== '')
                        ? $match[1][0]
                        : (isset($match[2][0]) ? $match[2][0] : '');
                    $candidate = trim(html_entity_decode((string) $rawCand, ENT_QUOTES, 'UTF-8'));
                    if ($candidate !== '' && !preg_match('/^\s*(?:javascript|vbscript|data):/i', $candidate)) {
                        $thumb = $candidate;
                        break;
                    }
                    $offset = $match[0][1] + strlen($match[0][0]);
                }
            }
        }
    }

    if ($thumb === '' || wi_is_default_thumb($thumb)) {
        static $safeRandomThumbs = null;
        if ($safeRandomThumbs === null) {
            $safeRandomThumbs = [];
            if (!empty($cfg['random_thumbs']) && is_array($cfg['random_thumbs'])) {
                foreach ($cfg['random_thumbs'] as $rawUrl) {
                    $cleanUrl = wi_safe_cover((string) $rawUrl);
                    if ($cleanUrl !== '') {
                        $safeRandomThumbs[] = $cleanUrl;
                    }
                }
            }
        }
        if (!empty($safeRandomThumbs)) {
            $cid = (is_object($archive) && isset($archive->cid)) ? (int) $archive->cid : 0;
            $idx = abs(crc32('wi-' . $cid)) % count($safeRandomThumbs);
            $thumb = $safeRandomThumbs[$idx];
        }
    }

    if ($thumb === '') {
        $customDefaultThumb = isset($cfg['default_thumb']) ? wi_safe_cover((string) $cfg['default_thumb']) : '';
        if ($customDefaultThumb !== '') {
            $thumb = $customDefaultThumb;
        } else {
            $thumb = $fallback !== '' ? $fallback : wi_theme_image('assets/img/thumb.jpg');
        }
    }

    return $thumb;
}

/**
 * 判断缩略图地址是否为主题默认占位封面（兼容历史 DB 中的 thumb.jpg / thumb.webp）
 */
function wi_is_default_thumb($url)
{
    $url = trim((string) $url);
    if ($url === '') {
        return true;
    }
    return (bool) preg_match('#assets/img/thumb(?:-(?:light|dark))?\.(?:jpe?g|png|webp|svg)(?:\?.*)?$#i', $url);
}

/**
 * 检测本地 /usr/uploads/ 图片是否存在同目录 *-480w.webp 列表缩略图并输出响应式属性
 * 使用请求级 L1 + APCu 内存缓存避免重复文件系统 stat，不存在时安全回退原图。
 */
function wi_thumb_480w_attrs(string $url, string $sizes = ''): string
{
    static $existsMemo = [];
    static $siteHost = null;

    $url = trim($url);
    if ($url === '') {
        return 'src=""';
    }

    $parts = @parse_url($url);
    $path = (is_array($parts) && isset($parts['path'])) ? (string) $parts['path'] : '';
    if ($path === '' || strpos($path, '/usr/uploads/') !== 0 || strpos($path, '..') !== false) {
        return 'src="' . wi_esc($url) . '"';
    }

    $host = (is_array($parts) && isset($parts['host'])) ? strtolower((string) $parts['host']) : '';
    if ($host !== '') {
        if ($siteHost === null) {
            try {
                $siteHost = strtolower((string) parse_url((string) \Widget\Options::alloc()->siteUrl, PHP_URL_HOST));
            } catch (\Throwable $e) {
                $siteHost = '';
            }
        }
        if ($siteHost !== '' && $host !== $siteHost) {
            return 'src="' . wi_esc($url) . '"';
        }
    }

    // 已经是 480w 或非光栅格式直接返回原图
    if (preg_match('/-480w\.webp$/i', $path) || !preg_match('/\.(?:webp|jpe?g|png)$/i', $path)) {
        return 'src="' . wi_esc($url) . '"';
    }

    $thumbRelPath = (string) preg_replace('/\.(?:webp|jpe?g|png)$/i', '-480w.webp', $path);
    $has480 = null;

    if (array_key_exists($thumbRelPath, $existsMemo)) {
        $has480 = $existsMemo[$thumbRelPath];
    } else {
        $apcuAvailable = function_exists('apcu_fetch') && function_exists('apcu_store');
        $apcuKey = 'wi_t480_' . md5($thumbRelPath);
        if ($apcuAvailable) {
            $ok = false;
            $val = @apcu_fetch($apcuKey, $ok);
            if ($ok) {
                $has480 = (bool) $val;
            }
        }
        if ($has480 === null) {
            $diskPath = rtrim(__TYPECHO_ROOT_DIR__, '/\\') . rawurldecode($thumbRelPath);
            $has480 = is_file($diskPath);
            if ($apcuAvailable) {
                @apcu_store($apcuKey, $has480 ? 1 : 0, 600);
            }
        }
        $existsMemo[$thumbRelPath] = $has480;
    }

    if (!$has480) {
        return 'src="' . wi_esc($url) . '"';
    }

    $thumbUrl = $thumbRelPath;
    if ($host !== '') {
        $scheme = isset($parts['scheme']) ? (string) $parts['scheme'] : 'https';
        $port = isset($parts['port']) ? (':' . intval($parts['port'])) : '';
        $thumbUrl = $scheme . '://' . $parts['host'] . $port . $thumbRelPath;
    }

    // 列表缩略图最大展示宽 <=360px：直接输出 480w 副本，避免 3x DPR 移动端因 srcset 回退拉取 1200w 大原图
    return 'src="' . wi_esc($thumbUrl) . '"';
}

/**
 * 将 contents 数据库行转为兼容 wi_render_post_card() / wi_thumbnail() 的轻量对象
 */
if (!function_exists('wi_home_row_to_item')) {
    function wi_home_row_to_item(array $row)
    {
        $cid = intval($row['cid'] ?? 0);
        $created = intval($row['created'] ?? 0);
        $permalink = isset($row['permalink']) && is_string($row['permalink']) ? trim($row['permalink']) : '';
        if ($permalink === '') {
            $options = \Widget\Options::alloc();
            $routeParams = [
                'cid'   => $cid,
                'slug'  => (string) ($row['slug'] ?? ''),
                'year'  => date('Y', $created),
                'month' => date('m', $created),
                'day'   => date('d', $created),
            ];
            try {
                $permalink = (string) \Typecho\Router::url('post', $routeParams, $options->index);
            } catch (\Throwable $e) {
                $permalink = '';
            }
            if ($permalink === '' || strpos($permalink, '{') !== false) {
                $permalink = wi_home_url('archives/' . $cid . '/');
            }
        }
        $isProtected = isset($row['password']) && (string) $row['password'] !== '';
        $title = $isProtected ? _t('此内容被密码保护') : (string) ($row['title'] ?? '');
        $text = $isProtected ? '' : (string) ($row['text'] ?? '');

        $obj = (object) [
            'cid'         => $cid,
            'title'       => $title,
            'slug'        => (string) ($row['slug'] ?? ''),
            'created'     => $created,
            'modified'    => intval($row['modified'] ?? $created),
            'text'        => $text,
            'commentsNum' => intval($row['commentsNum'] ?? 0),
            'permalink'   => $permalink,
            'categories'  => isset($row['_categories']) && is_array($row['_categories'])
                ? $row['_categories']
                : wi_post_categories($cid),
        ];
        if (isset($row['_thumb']) && is_string($row['_thumb'])) {
            $obj->_thumb = $row['_thumb'];
        }
        if (isset($row['_excerpt_clean']) && is_string($row['_excerpt_clean'])) {
            $obj->_excerpt_clean = $row['_excerpt_clean'];
        }
        if (isset($row['_reading_mins'])) {
            $obj->_reading_mins = intval($row['_reading_mins']);
        }
        return $obj;
    }
}

/**
 * 安全生成卡片摘要（直读原始 $archive->text，先彻底剥离隐藏短代码再清理 Markdown/HTML，跳过 Markdown+AutoP）
 */
function wi_excerpt($archive, $length = 72, $trim = '…')
{
    if (is_object($archive) && isset($archive->_excerpt_clean) && is_string($archive->_excerpt_clean)) {
        $preText = $archive->_excerpt_clean;
        if ($preText === '') {
            return '';
        }
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            return mb_strlen($preText, 'UTF-8') > $length
                ? (mb_substr($preText, 0, $length, 'UTF-8') . $trim)
                : $preText;
        }
        return strlen($preText) > $length ? (substr($preText, 0, $length) . $trim) : $preText;
    }

    $raw = wi_raw_post_text($archive);
    if ($raw === '') {
        return '';
    }

    // 1. 最高优先级安全剥离：移除所有隐藏短代码整块内容
    $clean = wi_strip_hidden_shortcodes($raw);

    // 2. 移除围栏代码块、HTML 注释（含 <!--markdown--> / <!--more-->）与 <script>/<style>
    if (strpos($clean, '```') !== false || strpos($clean, '~~~') !== false) {
        $clean = (string) preg_replace('/(```|~~~)[^\n]*\n?.*?\1/s', ' ', $clean);
    }
    if (strpos($clean, '<!--') !== false) {
        $clean = (string) preg_replace('/<!--.*?-->/s', ' ', $clean);
    }
    if (stripos($clean, '<script') !== false || stripos($clean, '<style') !== false) {
        $clean = (string) preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $clean);
    }

    // 3. 剥离剩余短代码（[tag ...]...[/tag] 及自闭合 [tag ...]）
    if (strpos($clean, '[') !== false) {
        $clean = (string) preg_replace('/\[([a-z][a-z0-9_-]*)(?:\s[^\]]*)?\](?!\().*?\[\/\1\]/is', ' ', $clean);
        $clean = (string) preg_replace('/\[\/?(?:ri|wi)-[a-z0-9_-]+[^\]]*\]/i', ' ', $clean);
        $clean = (string) preg_replace('/\[[a-z][a-z0-9_-]*(?:\s+[^\]]*=[^\]]*\/?|\s*\/)\](?!\()/i', ' ', $clean);
    }

    // 4. 清理 Markdown 语法（图片、链接、表格、标题、引用、分割线、列表、行内代码、强调标记）
    if (strpos($clean, '![') !== false) {
        $clean = (string) preg_replace('/!\[[^\]]*\]\([^)]*\)/', ' ', $clean);
        $clean = (string) preg_replace('/!\[[^\]]*\]\[[^\]]*\]/', ' ', $clean);
    }
    if (strpos($clean, '[') !== false) {
        $clean = (string) preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $clean);
        $clean = (string) preg_replace('/\[([^\]]+)\]\[[^\]]*\]/', '$1', $clean);
        $clean = (string) preg_replace('/^\s*\[[^\]]+\]:\s*\S+.*$/m', ' ', $clean);
    }
    if (strpos($clean, '|') !== false) {
        $clean = (string) preg_replace('/^\s*\|?(?:\s*:?-{2,}:?\s*\|)+\s*(?::?-{2,}:?\s*\|?)?\s*$/m', ' ', $clean);
        $clean = (string) preg_replace_callback('/^.*\|.*\|.*$/m', static function ($m) {
            return str_replace('|', ' ', $m[0]);
        }, $clean);
    }
    $clean = (string) preg_replace('/^\s{0,3}#{1,6}\s+/m', '', $clean);
    $clean = (string) preg_replace('/\s+#+\s*$/m', '', $clean);
    $clean = (string) preg_replace('/^\s{0,3}(?:>\s*)+/m', '', $clean);
    $clean = (string) preg_replace('/^\s{0,3}(?:[-*_]\s*){3,}$/m', ' ', $clean);
    $clean = (string) preg_replace('/^\s{0,3}(?:[-*+]\s+|\d+\.\s+)/m', '', $clean);
    if (strpos($clean, '`') !== false) {
        $clean = (string) preg_replace('/`([^`\n]+)`/', '$1', $clean);
        $clean = str_replace('`', '', $clean);
    }
    $clean = (string) preg_replace('/(\*\*|__|~~)(.+?)\1/', '$2', $clean);
    $clean = (string) preg_replace('/(?<!\w)([*_])([^*\n_]+)\1(?!\w)/', '$2', $clean);

    // 5. 块级标签转空格后 strip_tags + HTML 实体解码 + 空白折叠
    if (strpos($clean, '<') !== false) {
        $clean = (string) preg_replace('/<(?:br\s*\/?|\/(?:p|div|li|h[1-6]|tr|td|th|blockquote|section|article|pre))>/i', ' ', $clean);
        $clean = strip_tags($clean);
    }
    $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($clean, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

    if ($text === '') {
        return '';
    }

    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        if (mb_strlen($text, 'UTF-8') > $length) {
            return mb_substr($text, 0, $length, 'UTF-8') . $trim;
        }
        return $text;
    }
    if (strlen($text) > $length) {
        return substr($text, 0, $length) . $trim;
    }
    return $text;
}

/**
 * 获取文章阅读量（优先命中批量预取表，零额外 SQL）
 */
function wi_views($archive, $fresh = false)
{
    $cid = is_object($archive) && isset($archive->cid) ? intval($archive->cid) : intval($archive);
    if ($cid <= 0) {
        return 0;
    }

    if (!$fresh) {
        $map = wi_post_fields_map($cid);
        return isset($map['views']) ? max(0, intval($map['views'])) : 0;
    }

    try {
        $db = \Typecho\Db::get();
        $row = $db->fetchRow(
            $db->select('int_value')
                ->from('table.fields')
                ->where('cid = ?', $cid)
                ->where('name = ?', 'views')
                ->limit(1)
        );
        return $row ? max(0, intval($row['int_value'])) : 0;
    } catch (\Exception $e) {
        return 0;
    }
}

/**
 * 获取文章点赞数（优先命中批量预取表，零额外 SQL）
 */
function wi_likes($archive, $fresh = false)
{
    $cid = is_object($archive) && isset($archive->cid) ? intval($archive->cid) : intval($archive);
    if ($cid <= 0) {
        return 0;
    }

    if (!$fresh) {
        $map = wi_post_fields_map($cid);
        return isset($map['likes']) ? max(0, intval($map['likes'])) : 0;
    }

    try {
        $db = \Typecho\Db::get();
        $row = $db->fetchRow(
            $db->select('int_value', 'str_value')
                ->from('table.fields')
                ->where('cid = ?', $cid)
                ->where('name = ?', 'likes')
                ->limit(1)
        );
        if (!$row) {
            return 0;
        }
        $val = intval($row['int_value']);
        if ($val === 0 && isset($row['str_value']) && is_numeric($row['str_value'])) {
            $val = intval($row['str_value']);
        }
        return max(0, $val);
    } catch (\Throwable $e) {
        return 0;
    }
}

/**
 * 获取文章收藏数（优先命中批量预取表，零额外 SQL）
 */
function wi_favs($archive, $fresh = false)
{
    if (function_exists('wi_post_favs')) {
        return wi_post_favs($archive, (bool) $fresh);
    }
    $cid = is_object($archive) && isset($archive->cid) ? intval($archive->cid) : intval($archive);
    if ($cid <= 0) {
        return 0;
    }
    if (!$fresh) {
        $map = wi_post_fields_map($cid);
        return isset($map['favs']) ? max(0, intval($map['favs'])) : 0;
    }
    try {
        $db = \Typecho\Db::get();
        $row = $db->fetchRow(
            $db->select('int_value', 'str_value')
                ->from('table.fields')
                ->where('cid = ?', $cid)
                ->where('name = ?', 'favs')
                ->limit(1)
        );
        if (!$row) {
            return 0;
        }
        $val = intval($row['int_value']);
        if ($val === 0 && isset($row['str_value']) && is_numeric($row['str_value'])) {
            $val = intval($row['str_value']);
        }
        return max(0, $val);
    } catch (\Throwable $e) {
        return 0;
    }
}

/**
 * 判断 User-Agent 是否为常见爬虫 / 自动化扫描器
 */
function wi_is_bot_ua($ua = null)
{
    if ($ua === null) {
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
    }
    $ua = trim((string) $ua);
    if ($ua === '') {
        return false;
    }
    return (bool) preg_match(
        '/bot|spider|crawler|slurp|bingpreview|headless|mediapartners|facebookexternalhit|twitterbot|telegrambot|whatsapp|bytespider|petalbot|semrush|ahrefs|mj12bot|yandex|duckduckbot|lighthouse|python-requests|curl\/|wget\/|scrapy/i',
        $ua
    );
}

/**
 * 文章被访问时累加阅读量（内置爬虫过滤 + 24h Cookie 去重防刷）
 */
function wi_track_view($cid)
{
    $cid = intval($cid);
    if ($cid <= 0 || wi_is_bot_ua()) {
        return;
    }

    // 24 小时 Cookie 去重（最多保留最近 50 篇）
    $cookieName = 'wi_viewed_cids';
    $rawCookie = isset($_COOKIE[$cookieName]) ? (string) $_COOKIE[$cookieName] : '';
    $viewed = [];
    if ($rawCookie !== '') {
        foreach (explode(',', $rawCookie) as $item) {
            $id = intval(trim($item));
            if ($id > 0) {
                $viewed[$id] = true;
            }
        }
    }
    if (isset($viewed[$cid])) {
        return;
    }

    try {
        $db = \Typecho\Db::get();
        $row = $db->fetchRow(
            $db->select('int_value')
                ->from('table.fields')
                ->where('cid = ?', $cid)
                ->where('name = ?', 'views')
                ->limit(1)
        );

        if ($row) {
            $db->query(
                $db->update('table.fields')
                    ->rows(['int_value' => intval($row['int_value']) + 1])
                    ->where('cid = ?', $cid)
                    ->where('name = ?', 'views')
            );
        } else {
            $db->query(
                $db->insert('table.fields')->rows([
                    'cid'         => $cid,
                    'name'        => 'views',
                    'type'        => 'int',
                    'str_value'   => '0',
                    'int_value'   => 1,
                    'float_value' => 0,
                ])
            );
        }

        $ids = array_keys($viewed);
        $ids[] = $cid;
        if (count($ids) > 50) {
            $ids = array_slice($ids, -50);
        }
        $cookieVal = implode(',', $ids);
        $_COOKIE[$cookieName] = $cookieVal;
        if (!headers_sent()) {
            $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
            setcookie($cookieName, $cookieVal, [
                'expires'  => time() + 86400,
                'path'     => '/',
                'secure'   => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    } catch (\Exception $e) {
        // 统计失败不影响页面渲染
    }
}

/**
 * 读取文章所属系列专栏及同专栏文章列表（表不存在或未归属时返回 null；命中字段预取 + 300s 缓存）
 */
function wi_post_series($cid)
{
    $cid = is_object($cid) && isset($cid->cid) ? intval($cid->cid) : intval($cid);
    if ($cid <= 0) {
        return null;
    }

    $fieldsMap = wi_post_fields_map($cid);
    $seriesId = isset($fieldsMap['series_id']) ? intval(trim((string) $fieldsMap['series_id'])) : 0;
    if ($seriesId <= 0) {
        return null;
    }

    try {
        $cacheKey = 'site_series_' . $seriesId;
        $bundle = wi_cache_get($cacheKey);
        if (!is_array($bundle)) {
            $db = \Typecho\Db::get();
            $series = $db->fetchRow(
                $db->select()
                    ->from('table.wi_series')
                    ->where('id = ?', $seriesId)
                    ->limit(1)
            );
            if (empty($series)) {
                return null;
            }

            $prefix = $db->getPrefix();
            $rows = $db->fetchAll(
                $db->query(
                    "SELECT c.cid, c.title, c.slug, c.created FROM `{$prefix}contents` c "
                    . "INNER JOIN `{$prefix}fields` f ON f.cid = c.cid "
                    . "WHERE c.type = 'post' AND c.status = 'publish' "
                    . "AND f.name = 'series_id' AND (f.int_value = " . intval($seriesId) . " OR f.str_value = '" . intval($seriesId) . "') "
                    . "ORDER BY c.created ASC, c.cid ASC"
                )
            ) ?: [];
            $bundle = ['series' => $series, 'rows' => $rows];
            wi_cache_set($cacheKey, $bundle, 300);
        }

        $series = $bundle['series'] ?? null;
        $rows = $bundle['rows'] ?? [];
        if (empty($series) || empty($rows)) {
            return null;
        }

        $posts = [];
        $currentIndex = -1;
        foreach ($rows as $i => $r) {
            $itemCid = intval($r['cid']);
            if ($itemCid === $cid) {
                $currentIndex = $i;
            }
            $posts[] = [
                'cid'     => $itemCid,
                'title'   => (string) $r['title'],
                'url'     => wi_home_url('archives/' . $itemCid . '/'),
                'created' => intval($r['created']),
                'current' => ($itemCid === $cid),
            ];
        }

        return [
            'series'        => $series,
            'posts'         => $posts,
            'current_index' => $currentIndex,
            'total'         => count($posts),
            'prev'          => ($currentIndex > 0) ? $posts[$currentIndex - 1] : null,
            'next'          => ($currentIndex >= 0 && $currentIndex + 1 < count($posts)) ? $posts[$currentIndex + 1] : null,
        ];
    } catch (\Throwable $e) {
        return null;
    }
}

/**
 * 计算文章时效性提醒信息（结合 outdated_status 与最后修改时间）
 */
function wi_outdated_info($archive, $thresholdDays = 180)
{
    $status = strtolower(wi_post_field($archive, 'outdated_status', 'auto'));
    $modified = 0;
    try {
        $modified = intval($archive->modified ? $archive->modified : $archive->created);
    } catch (\Throwable $e) {
        $modified = 0;
    }
    $days = $modified > 0 ? max(0, intval(floor((time() - $modified) / 86400))) : 0;

    if ($status === 'valid') {
        return [
            'show'    => false,
            'level'   => 'valid',
            'days'    => $days,
            'message' => '',
        ];
    }

    if ($status === 'expired') {
        return [
            'show'    => true,
            'level'   => 'expired',
            'days'    => $days,
            'message' => '本文涉及的活动、配置或优惠已标记为失效/下架，内容仅供参考，请勿直接按旧方案下单。',
        ];
    }

    if ($days >= intval($thresholdDays)) {
        return [
            'show'    => true,
            'level'   => 'outdated',
            'days'    => $days,
            'message' => '本文最后更新于 ' . $days . ' 天前，云服务器价格、网络线路或软件版本可能已发生变化，请结合最新情况参考。',
        ];
    }

    return [
        'show'    => false,
        'level'   => 'fresh',
        'days'    => $days,
        'message' => '',
    ];
}

/**
 * 站点总阅读量（复用 WiAdmin 轻缓存，TTL 300s）
 */
function wi_total_views()
{
    static $total = null;
    if ($total !== null) {
        return $total;
    }

    $cached = wi_cache_get('site_total_views');
    if ($cached !== null && is_numeric($cached)) {
        $total = intval($cached);
        return $total;
    }

    try {
        $db = \Typecho\Db::get();
        $row = $db->fetchRow(
            $db->query('SELECT SUM(int_value) AS total FROM ' . $db->getPrefix() . "fields WHERE name = 'views'")
        );
        $total = $row && $row['total'] !== null ? intval($row['total']) : 0;
        wi_cache_set('site_total_views', $total, 300);
    } catch (\Exception $e) {
        $total = 0;
    }

    return $total;
}

/**
 * 已发布文章总数（复用 WiAdmin 轻缓存，TTL 300s）
 */
function wi_post_count()
{
    static $count = null;
    if ($count !== null) {
        return $count;
    }

    $cached = wi_cache_get('site_post_count');
    if ($cached !== null && is_numeric($cached)) {
        $count = intval($cached);
        return $count;
    }

    try {
        $db = \Typecho\Db::get();
        $row = $db->fetchRow(
            $db->query('SELECT COUNT(*) AS total FROM ' . $db->getPrefix() . "contents WHERE type = 'post' AND status = 'publish'")
        );
        $count = $row ? intval($row['total']) : 0;
        wi_cache_set('site_post_count', $count, 300);
    } catch (\Exception $e) {
        $count = 0;
    }

    return $count;
}

/**
 * 已审核评论总数（静态 L1 + 共享内存 L2 缓存 300s）
 */
function wi_comment_count()
{
    static $count = null;
    if ($count !== null) {
        return $count;
    }

    $cached = wi_cache_get('site_comment_count');
    if ($cached !== null && is_numeric($cached)) {
        return $count = intval($cached);
    }

    try {
        $db = \Typecho\Db::get();
        $row = $db->fetchRow(
            $db->query('SELECT COUNT(*) AS total FROM ' . $db->getPrefix() . "comments WHERE status = 'approved'")
        );
        $count = $row ? intval($row['total']) : 0;
        wi_cache_set('site_comment_count', $count, 300);
    } catch (\Exception $e) {
        $count = 0;
    }

    return $count;
}

/**
 * 最近 N 天发布的文章数（静态 L1 + 共享内存 L2 缓存 300s）
 */
function wi_recent_post_count($days = 7)
{
    static $counts = [];
    $days = max(1, intval($days));
    if (isset($counts[$days])) {
        return $counts[$days];
    }

    $cacheKey = 'site_recent_posts_' . $days;
    $cached = wi_cache_get($cacheKey);
    if ($cached !== null && is_numeric($cached)) {
        return $counts[$days] = intval($cached);
    }

    try {
        $db = \Typecho\Db::get();
        $row = $db->fetchRow(
            $db->query(
                'SELECT COUNT(*) AS total FROM ' . $db->getPrefix() . "contents WHERE type = 'post' AND status = 'publish' AND created >= "
                . intval(time() - $days * 86400)
            )
        );
        $val = $row ? intval($row['total']) : 0;
        wi_cache_set($cacheKey, $val, 300);
        return $counts[$days] = $val;
    } catch (\Exception $e) {
        return $counts[$days] = 0;
    }
}

/**
 * 建站天数
 */
function wi_days_since($date)
{
    $timestamp = strtotime((string) $date);
    if (!$timestamp) {
        return 0;
    }
    $diff = time() - $timestamp;
    return $diff > 0 ? intval(floor($diff / 86400)) : 0;
}

/**
 * 站点注册用户总数（静态 L1 + 共享内存 L2 缓存 300s）
 */
function wi_user_count(): int
{
    static $count = null;
    if ($count !== null) {
        return $count;
    }

    $cached = wi_cache_get('site_user_count');
    if ($cached !== null && is_numeric($cached)) {
        return $count = intval($cached);
    }

    try {
        $db = \Typecho\Db::get();
        $row = $db->fetchRow(
            $db->query('SELECT COUNT(*) AS total FROM ' . $db->getPrefix() . 'users')
        );
        $count = $row ? intval($row['total']) : 0;
        wi_cache_set('site_user_count', $count, 300);
    } catch (\Throwable $e) {
        $count = 0;
    }

    return $count;
}

/**
 * 站点分类总数（静态 L1 + 共享内存 L2 缓存 300s）
 */
function wi_category_count(): int
{
    static $count = null;
    if ($count !== null) {
        return $count;
    }

    $cached = wi_cache_get('site_category_count');
    if ($cached !== null && is_numeric($cached)) {
        return $count = intval($cached);
    }

    try {
        $db = \Typecho\Db::get();
        $row = $db->fetchRow(
            $db->query('SELECT COUNT(*) AS total FROM ' . $db->getPrefix() . "metas WHERE type = 'category'")
        );
        $count = $row ? intval($row['total']) : 0;
        wi_cache_set('site_category_count', $count, 300);
    } catch (\Throwable $e) {
        $count = 0;
    }

    return $count;
}

/**
 * 读取热门标签列表（静态 L1 + 共享内存 L2 缓存 300s）
 */
function wi_all_tags(int $limit = 16): array
{
    static $memo = [];
    $limit = max(1, min(100, intval($limit)));
    if (isset($memo[$limit])) {
        return $memo[$limit];
    }

    $cacheKey = 'site_all_tags_' . $limit;
    $cached = wi_cache_get($cacheKey);
    if (is_array($cached)) {
        return $memo[$limit] = $cached;
    }

    $tags = [];
    try {
        $db = \Typecho\Db::get();
        $rows = $db->fetchAll(
            $db->select('mid', 'name', 'slug', 'count')
                ->from('table.metas')
                ->where('type = ?', 'tag')
                ->order('count', \Typecho\Db::SORT_DESC)
                ->order('mid', \Typecho\Db::SORT_ASC)
                ->limit($limit)
        ) ?: [];
        foreach ($rows as $row) {
            $slug = (string) $row['slug'];
            $tags[] = [
                'mid'   => intval($row['mid']),
                'name'  => (string) $row['name'],
                'slug'  => $slug,
                'count' => intval($row['count']),
                'url'   => wi_home_url('tag/' . rawurlencode($slug) . '/'),
            ];
        }
        wi_cache_set($cacheKey, $tags, 300);
    } catch (\Throwable $e) {
        $tags = [];
    }

    return $memo[$limit] = $tags;
}

/**
 * 读取全部分类基础数据与增强元信息（单次查询 + 静态 L1 + RAM L2 缓存 300s）
 */
function wi_all_categories_cached()
{
    static $data = null;
    if ($data !== null) {
        return $data;
    }

    $bundle = wi_front_bundle();
    if (is_array($bundle) && isset($bundle['cat_tree']) && is_array($bundle['cat_tree'])
        && isset($bundle['cat_tree']['rows'], $bundle['cat_tree']['by_slug'])) {
        return $data = $bundle['cat_tree'];
    }

    $cached = wi_cache_get('site_cat_tree');
    if (is_array($cached) && isset($cached['rows'], $cached['by_slug'])) {
        return $data = $cached;
    }

    $rows = [];
    $bySlug = [];
    try {
        $db = \Typecho\Db::get();
        $rawRows = $db->fetchAll(
            $db->select('mid', 'name', 'slug', 'count', 'parent', 'order')
                ->from('table.metas')
                ->where('type = ?', 'category')
                ->order('order', \Typecho\Db::SORT_ASC)
                ->order('mid', \Typecho\Db::SORT_ASC)
        ) ?: [];

        $metaMap = [];
        if (is_array($bundle) && isset($bundle['cat_meta_map']) && is_array($bundle['cat_meta_map'])) {
            $metaMap = $bundle['cat_meta_map'];
        } else {
            $class = wi_admin_class();
            if ($class && method_exists($class, 'categoryMetaMap')) {
                try {
                    $metaMap = $class::categoryMetaMap();
                } catch (\Throwable $e) {
                    $metaMap = [];
                }
            }
        }

        foreach ($rawRows as $row) {
            $mid = intval($row['mid']);
            $slug = (string) $row['slug'];
            $bySlug[$slug] = $mid;
            $rows[] = [
                'mid'    => $mid,
                'name'   => (string) $row['name'],
                'slug'   => $slug,
                'count'  => intval($row['count']),
                'parent' => intval($row['parent']),
                'order'  => intval($row['order'] ?? 0),
                'url'    => wi_category_url($slug),
                'meta'   => isset($metaMap[$mid]) ? $metaMap[$mid] : [],
            ];
        }
        $data = ['rows' => $rows, 'by_slug' => $bySlug];
        wi_cache_set('site_cat_tree', $data, 300);
        return $data;
    } catch (\Throwable $e) {
        return $data = ['rows' => [], 'by_slug' => []];
    }
}

/**
 * 获取顶层分类（带子分类，基于 wi_all_categories_cached() 零重复 SQL）
 *
 * 默认自动排除 slug 为 uncategorized 或名称为「未分类」的分类，
 * 避免默认导航、首页分类卡、最近发布 Tab 出现「未分类」。
 */
function wi_top_categories($limit = 8, $onlyWithPosts = true, $excludeUncategorized = true)
{
    static $memo = [];
    $memoKey = intval($limit) . ':' . ($onlyWithPosts ? '1' : '0') . ':' . ($excludeUncategorized ? '1' : '0');
    if (isset($memo[$memoKey])) {
        return $memo[$memoKey];
    }

    $all = wi_all_categories_cached();
    $rows = $all['rows'];
    if (empty($rows)) {
        return $memo[$memoKey] = [];
    }

    $result = [];
    $index = [];
    foreach ($rows as $row) {
        if ($row['parent'] !== 0) {
            continue;
        }
        if (!empty($row['meta']['nav_hidden'])) {
            continue;
        }
        if ($excludeUncategorized && wi_is_uncategorized($row)) {
            continue;
        }
        if ($onlyWithPosts && $row['count'] < 1) {
            continue;
        }
        $pos = count($result);
        $index[$row['mid']] = $pos;
        $result[] = [
            'mid'      => $row['mid'],
            'name'     => $row['name'],
            'slug'     => $row['slug'],
            'count'    => $row['count'],
            'url'      => $row['url'],
            'meta'     => $row['meta'],
            'children' => [],
        ];
        if (count($result) >= $limit) {
            break;
        }
    }

    if (!empty($result)) {
        foreach ($rows as $child) {
            if ($child['parent'] === 0) {
                continue;
            }
            if (!empty($child['meta']['nav_hidden'])) {
                continue;
            }
            if ($excludeUncategorized && wi_is_uncategorized($child)) {
                continue;
            }
            if (isset($index[$child['parent']])) {
                $result[$index[$child['parent']]]['children'][] = [
                    'mid'   => $child['mid'],
                    'name'  => $child['name'],
                    'slug'  => $child['slug'],
                    'count' => $child['count'],
                    'url'   => $child['url'],
                    'meta'  => $child['meta'],
                ];
            }
        }
    }

    return $memo[$memoKey] = $result;
}

/**
 * 获取指定分类缩略名（slug）下的直接子分类列表（基于缓存分类树，零 SQL）
 */
function wi_child_categories($parentSlug)
{
    $parentSlug = trim((string) $parentSlug);
    if ($parentSlug === '') {
        return [];
    }

    $all = wi_all_categories_cached();
    if (!isset($all['by_slug'][$parentSlug])) {
        return [];
    }
    $parentMid = intval($all['by_slug'][$parentSlug]);
    $children = [];
    foreach ($all['rows'] as $row) {
        if ($row['parent'] !== $parentMid) {
            continue;
        }
        if (!empty($row['meta']['nav_hidden']) || wi_is_uncategorized($row)) {
            continue;
        }
        $children[] = [
            'mid'   => $row['mid'],
            'name'  => $row['name'],
            'slug'  => $row['slug'],
            'count' => $row['count'],
            'url'   => $row['url'],
            'meta'  => $row['meta'],
        ];
    }

    return $children;
}

/**
 * 站点动态（最近文章 + 最近评论；修复评论标题 N+1 查询，静态 L1 + RAM L2 缓存 120s）
 */
function wi_activity($limit = 6)
{
    static $memo = [];
    $limit = max(1, intval($limit));
    if (isset($memo[$limit])) {
        return $memo[$limit];
    }

    $cacheKey = 'site_activity_' . $limit;
    $cached = wi_cache_get($cacheKey);
    if (is_array($cached)) {
        return $memo[$limit] = $cached;
    }

    $items = [];

    try {
        $db = \Typecho\Db::get();

        $posts = $db->fetchAll(
            $db->select('cid', 'title', 'created')
                ->from('table.contents')
                ->where('type = ?', 'post')
                ->where('status = ?', 'publish')
                ->where('created < ?', time())
                ->order('created', \Typecho\Db::SORT_DESC)
                ->limit($limit)
        ) ?: [];

        $titleMap = [];
        foreach ($posts as $post) {
            $cid = intval($post['cid']);
            $titleMap[$cid] = (string) $post['title'];
            $items[] = [
                'time'  => intval($post['created']),
                'kind'  => 'post',
                'text'  => '发布了文章',
                'title' => (string) $post['title'],
                'url'   => wi_home_url('archives/' . $cid . '/'),
            ];
        }

        $comments = $db->fetchAll(
            $db->select('coid', 'cid', 'author', 'created')
                ->from('table.comments')
                ->where('status = ?', 'approved')
                ->where('created < ?', time())
                ->order('created', \Typecho\Db::SORT_DESC)
                ->limit(4)
        ) ?: [];

        // 单次 WHERE cid IN (...) 批量查询评论所属文章标题，彻底消除循环内 N+1
        $missingCids = [];
        foreach ($comments as $comment) {
            $ccid = intval($comment['cid']);
            if ($ccid > 0 && !isset($titleMap[$ccid])) {
                $missingCids[$ccid] = $ccid;
            }
        }
        if (!empty($missingCids)) {
            $titleRows = $db->fetchAll(
                $db->select('cid', 'title')
                    ->from('table.contents')
                    ->where('cid IN ?', array_values($missingCids))
            ) ?: [];
            foreach ($titleRows as $tr) {
                $titleMap[intval($tr['cid'])] = (string) $tr['title'];
            }
        }

        foreach ($comments as $comment) {
            $ccid = intval($comment['cid']);
            $items[] = [
                'time'  => intval($comment['created']),
                'kind'  => 'comment',
                'text'  => $comment['author'] . ' 评论了',
                'title' => isset($titleMap[$ccid]) ? $titleMap[$ccid] : '文章',
                'url'   => wi_home_url('archives/' . $ccid . '/'),
            ];
        }
    } catch (\Exception $e) {
        // 忽略
    }

    usort($items, function ($a, $b) {
        if ($a['time'] === $b['time']) {
            return 0;
        }
        return $a['time'] < $b['time'] ? 1 : -1;
    });

    $sliced = array_slice($items, 0, $limit);
    wi_cache_set($cacheKey, $sliced, 120);
    return $memo[$limit] = $sliced;
}

/**
 * 解析主题配置中的纯文本优惠码（回退源）
 */
function wi_coupons()
{
    $raw = wi_opt('coupons');
    if ($raw === '') {
        return [];
    }

    $coupons = [];
    foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $parts = explode('|', $line, 2);
        $code = trim($parts[0]);
        if ($code === '') {
            continue;
        }
        $coupons[] = [
            'code' => $code,
            'desc' => isset($parts[1]) ? trim($parts[1]) : '',
        ];
    }

    return $coupons;
}

/**
 * 读取结构化优惠码（优先读 wi_coupons 表启用记录，静态 L1 + RAM L2 缓存 300s，空表平滑回退 wi_coupons()）
 */
function wi_coupons_structured($limit = 12)
{
    static $memo = [];
    $limit = max(1, intval($limit));
    if (isset($memo[$limit])) {
        return $memo[$limit];
    }

    $cacheKey = 'site_coupons_' . $limit;
    $cached = wi_cache_get($cacheKey);
    if (is_array($cached)) {
        $now = time();
        foreach ($cached as &$item) {
            $exp = isset($item['expires_at']) ? intval($item['expires_at']) : 0;
            $item['is_expired'] = ($exp > 0 && $exp < $now);
        }
        unset($item);
        return $memo[$limit] = $cached;
    }

    $items = [];
    try {
        $db = \Typecho\Db::get();
        $rows = $db->fetchAll(
            $db->select()
                ->from('table.wi_coupons')
                ->where('enabled = ?', 1)
                ->order('sort', \Typecho\Db::SORT_ASC)
                ->order('id', \Typecho\Db::SORT_DESC)
                ->limit($limit)
        );
        if (!empty($rows)) {
            $now = time();
            foreach ($rows as $row) {
                $expiresAt = isset($row['expires_at']) ? intval($row['expires_at']) : 0;
                $items[] = [
                    'id'             => intval($row['id']),
                    'merchant'       => trim((string) $row['merchant']),
                    'title'          => trim((string) $row['title']),
                    'code'           => trim((string) $row['code']),
                    'discount_label' => trim((string) $row['discount_label']),
                    'description'    => trim((string) $row['description']),
                    'aff_url'        => trim((string) $row['aff_url']),
                    'badge'          => trim((string) $row['badge']),
                    'expires_at'     => $expiresAt,
                    'is_expired'     => ($expiresAt > 0 && $expiresAt < $now),
                    'copy_count'     => isset($row['copy_count']) ? intval($row['copy_count']) : 0,
                    'click_count'    => isset($row['click_count']) ? intval($row['click_count']) : 0,
                ];
            }
            wi_cache_set($cacheKey, $items, 300);
            return $memo[$limit] = $items;
        }
    } catch (\Throwable $e) {
        // 表未建或插件未启用时静默回退
    }

    foreach (wi_coupons() as $legacy) {
        $items[] = [
            'id'             => 0,
            'merchant'       => '',
            'title'          => '专属优惠',
            'code'           => $legacy['code'],
            'discount_label' => '',
            'description'    => $legacy['desc'],
            'aff_url'        => '',
            'badge'          => '限时',
            'expires_at'     => 0,
            'is_expired'     => false,
            'copy_count'     => 0,
            'click_count'    => 0,
        ];
    }

    $result = array_slice($items, 0, $limit);
    wi_cache_set($cacheKey, $result, 300);
    return $memo[$limit] = $result;
}

/**
 * 时间格式（列表用）
 */
function wi_date($timestamp, $format = 'Y-m-d')
{
    return date($format, intval($timestamp));
}

/**
 * 相对时间
 */
function wi_relative_time($timestamp)
{
    $timestamp = intval($timestamp);
    $diff = time() - $timestamp;
    if ($diff < 60) {
        return '刚刚';
    }
    if ($diff < 3600) {
        return intval($diff / 60) . ' 分钟前';
    }
    if ($diff < 86400) {
        return intval($diff / 3600) . ' 小时前';
    }
    if ($diff < 86400 * 30) {
        return intval($diff / 86400) . ' 天前';
    }
    return date('Y-m-d', $timestamp);
}

/**
 * 正文阅读时长估算（分钟，支持传入字符串或 Archive 对象且跳过 Markdown/AutoP 解析）
 */
function wi_reading_time($content)
{
    if (is_object($content) && isset($content->_reading_mins) && intval($content->_reading_mins) > 0) {
        return intval($content->_reading_mins);
    }
    $raw = is_object($content) ? wi_raw_post_text($content) : (string) $content;
    $text = trim(strip_tags(wi_strip_hidden_shortcodes($raw)));
    $length = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
    return max(1, intval(ceil($length / 400)));
}

/**
 * 文章正文渲染入口（按需加载 inc/shortcodes.php 并委派渲染）
 */
function wi_render_content($archive, $echo = true, $skipFirstImgLazy = true)
{
    if (!function_exists('wi_shortcodes_render') && file_exists(__DIR__ . '/inc/shortcodes.php')) {
        require_once __DIR__ . '/inc/shortcodes.php';
    }
    if (function_exists('wi_shortcodes_render')) {
        return wi_shortcodes_render($archive, $echo, $skipFirstImgLazy);
    }
    $html = is_string($archive) ? $archive : (is_object($archive) ? (string) $archive->content : '');
    if ($echo) {
        echo $html;
    }
    return $html;
}

/**
 * 归档标题
 */
function wi_archive_title($archive)
{
    if ($archive->is('category')) {
        return $archive->getArchiveTitle();
    }
    if ($archive->is('tag')) {
        return '标签：' . $archive->getArchiveTitle();
    }
    if ($archive->is('search')) {
        return '搜索：' . $archive->getArchiveTitle();
    }
    if ($archive->is('author')) {
        return '作者：' . $archive->getArchiveTitle();
    }
    if ($archive->is('date')) {
        return $archive->getArchiveTitle();
    }
    return $archive->getArchiveTitle();
}

/**
 * 归档描述
 */
function wi_archive_desc($archive)
{
    if ($archive->is('category')) {
        return $archive->getDescription();
    }
    if ($archive->is('search')) {
        return '以下是包含关键词“' . $archive->getArchiveTitle() . '”的文章';
    }
    if ($archive->is('tag')) {
        return '标签“' . $archive->getArchiveTitle() . '”下的全部文章';
    }
    return '';
}

/**
 * 分页导航（方正黑底激活态）
 */
function wi_page_nav($archive)
{
    $archive->pageNav(
        '<span aria-hidden="true">上一页</span>',
        '<span aria-hidden="true">下一页</span>',
        3,
        '…',
        [
            'wrapTag'      => 'nav',
            'wrapClass'    => 'pagination',
            'itemTag'      => 'span',
            'textTag'      => 'span',
            'currentClass' => 'page-item is-current',
            'prevClass'    => 'page-item is-prev',
            'nextClass'    => 'page-item is-next',
        ]
    );
}

/* -------------------------------------------------------------------------
 * 主页组件库 & 全站列表/文章页显示配置（与 WiAdmin\Db 100% 契约对齐）
 * ---------------------------------------------------------------------- */

/**
 * 默认主页 7 组件布局（WiAdmin 未启用或未配置时的完整回退）
 */
function wi_default_home_layout(): array
{
    return [
        [
            'id'      => 'hero-1',
            'type'    => 'hero',
            'enabled' => true,
            'config'  => [
                'title'              => '',
                'subtitle'           => '',
                'bg_image'           => '',
                'bg_overlay'         => 52,
                'height'             => 380,
                'align'              => 'center',
                'show_search'        => true,
                'search_placeholder' => '搜索文章、教程、标签或关键词…',
                'show_hot_tags'      => true,
                'hot_tags_label'     => '搜索热词',
                'hot_tags_mode'      => 'custom',
                'hot_tags'           => ['技术', '教程', 'Linux', '开发', '笔记', '工具'],
                'hot_tags_limit'     => 7,
                'hot_tags_action'    => 'search',
            ],
        ],
        [
            'id'      => 'activity-1',
            'type'    => 'activity',
            'enabled' => true,
            'config'  => [
                'label'       => '网站动态',
                'show_notice' => true,
                'notice_text' => '',
                'limit'       => 6,
            ],
        ],
        [
            'id'      => 'categories-1',
            'type'    => 'categories',
            'enabled' => true,
            'config'  => [
                'title'          => '',
                'subtitle'       => '',
                'mode'           => 'auto',
                'selected_slugs' => [],
                'limit'          => 5,
                'columns'        => 5,
                'card_height'    => 102,
                'bg_mode'        => 'theme',
                'bg_light'       => '',
                'bg_dark'        => '',
                'show_count'     => true,
                'count_format'   => 'plus',
                'show_icon'      => true,
            ],
        ],
        [
            'id'      => 'recent-posts-1',
            'type'    => 'recent_posts',
            'enabled' => true,
            'config'  => [
                'title'           => '最近发布',
                'subtitle'        => '',
                'align'           => 'center',
                'show_tabs'       => true,
                'tabs_mode'       => 'auto',
                'tab_slugs'       => [],
                'tab_limit'       => 5,
                'all_tab_label'   => '最新',
                'posts_limit'     => 12,
                'columns'         => 0,
                'style'           => 'inherit',
                'show_pagination' => true,
            ],
        ],
        [
            'id'      => 'showcase-1',
            'type'    => 'category_showcase',
            'enabled' => true,
            'config'  => [
                'category_slug'  => '',
                'title'          => '精选专题',
                'description'    => '',
                'layout'         => 'featured',
                'featured_tag'   => '置顶',
                'limit'          => 5,
                'show_excerpt'   => true,
                'show_meta'      => true,
                'show_more_link' => true,
                'more_text'      => '查看更多',
                'more_url'       => '',
            ],
        ],
        [
            'id'      => 'coupons-1',
            'type'    => 'coupons',
            'enabled' => true,
            'config'  => [
                'title'         => '优惠码领取',
                'subtitle'      => '免费领取专属优惠，数量有限先到先得',
                'columns'       => 3,
                'limit'         => 12,
                'selected_ids'  => [],
                'show_badge'    => true,
                'show_validity' => true,
                'show_status'   => true,
                'copy_label'    => '复制',
            ],
        ],
        [
            'id'      => 'stats-1',
            'type'    => 'stats',
            'enabled' => true,
            'config'  => [
                'title'       => '',
                'bg_image'    => '',
                'bg_overlay'  => 58,
                'columns'     => 5,
                'start_date'  => '',
                'recent_days' => 7,
                'items'       => [
                    ['type' => 'days', 'label' => '运营天数', 'value' => '', 'suffix' => '', 'enabled' => true],
                    ['type' => 'posts', 'label' => '文章总数', 'value' => '', 'suffix' => '', 'enabled' => true],
                    ['type' => 'recent_posts', 'label' => '近7天更新', 'value' => '', 'suffix' => '', 'enabled' => true],
                    ['type' => 'comments', 'label' => '评论总数', 'value' => '', 'suffix' => '', 'enabled' => true],
                    ['type' => 'views', 'label' => '浏览量总数', 'value' => '', 'suffix' => '', 'enabled' => true],
                ],
            ],
        ],
    ];
}

/**
 * 读取主页组件布局（请求级静态记忆）
 */
function wi_home_layout(): array
{
    static $layout = null;
    if ($layout !== null) {
        return $layout;
    }

    $bundle = wi_front_bundle();
    if (is_array($bundle) && isset($bundle['home_layout']) && is_array($bundle['home_layout']) && !empty($bundle['home_layout'])) {
        return $layout = $bundle['home_layout'];
    }

    $class = wi_admin_class();
    if ($class && method_exists($class, 'homeLayout')) {
        try {
            $loaded = $class::homeLayout();
            if (is_array($loaded)) {
                return $layout = $loaded;
            }
        } catch (\Throwable $e) {
            // 回退默认布局
        }
    }

    return $layout = wi_default_home_layout();
}

/**
 * 默认列表与文章页显示设置（覆盖图 7 + 图 8 全部字段）
 */
function wi_default_display_settings(): array
{
    return [
        // 图 7: 文章列表与缩略图
        'default_thumb'        => '',
        'random_thumbs'        => [],
        'thumb_fit'            => 'cover',         // cover | auto | contain
        'thumb_position'       => 'center center', // left top .. right bottom
        'auto_first_image'     => true,
        'disable_upload_crop'  => false,
        'thumb_ratio'          => '3/2',           // 2/3 | 3/4 | 1/1 | 4/3 | 3/2 | 16/9 | 21/9
        'list_style'           => 'grid',          // grid | poster | list | minimal
        'list_columns'         => 4,               // 1..6
        'list_show_cat'        => true,
        'list_show_excerpt'    => true,
        'list_show_badge'      => true,
        'list_show_meta_bar'   => true,
        'meta_show_date'       => true,
        'meta_show_likes'      => false,
        'meta_show_favs'       => false,
        'meta_show_views'      => true,
        'meta_show_comments'   => true,
        'meta_show_reading'    => false,
        'pagination_mode'      => 'pagination',    // pagination | loadmore | infinite

        // 图 8: 文章内容页
        'post_style'           => 'standard',      // standard | centered | resource_top | hero
        'post_tab_layout'      => false,
        'video_logo'           => '',
        'show_breadcrumb'      => true,
        'top_show_date'        => true,
        'top_show_cat'         => true,
        'top_show_views'       => true,
        'top_show_likes'       => false,
        'top_show_favs'        => false,
        'top_show_reading'     => true,
        'top_show_comments'    => true,
        'show_top_media'       => true,
        'show_sidebar_toc'     => true,
        'copyright_text'       => '本文由 {author} 发布于 {site}，转载请注明出处并保留原文链接。',
        'show_bottom_tags'     => true,
        'show_bottom_author'   => false,
        'btn_share'            => true,
        'btn_poster'           => true,
        'btn_fav'              => true,
        'btn_copy'             => true,
        'btn_like'             => true,
        'show_prev_next'       => true,
        'related_count'        => 4,
        'post_faq_items'       => [],
    ];
}

/**
 * 读取列表与文章页显示设置（请求级静态记忆）
 */
function wi_display_settings(): array
{
    static $settings = null;
    if ($settings !== null) {
        return $settings;
    }

    $defaults = wi_default_display_settings();
    $bundle = wi_front_bundle();
    if (is_array($bundle) && isset($bundle['display_settings']) && is_array($bundle['display_settings'])) {
        return $settings = array_merge($defaults, $bundle['display_settings']);
    }

    $class = wi_admin_class();
    if ($class && method_exists($class, 'displaySettings')) {
        try {
            $loaded = $class::displaySettings();
            if (is_array($loaded)) {
                return $settings = array_merge($defaults, $loaded);
            }
        } catch (\Throwable $e) {
            // 回退默认配置
        }
    }

    return $settings = $defaults;
}

/**
 * 规范化列表风格与列数，返回网格容器 class 与 inline style
 */
function wi_post_grid_attrs(string $styleOverride = '', int $colsOverride = 0, string $extraClass = ''): array
{
    $cfg = wi_display_settings();
    $allowedStyles = ['grid', 'poster', 'list', 'minimal'];
    $style = ($styleOverride !== '' && $styleOverride !== 'inherit')
        ? $styleOverride
        : (string) ($cfg['list_style'] ?? 'grid');
    if (!in_array($style, $allowedStyles, true)) {
        $style = 'grid';
    }

    $cols = $colsOverride > 0 ? $colsOverride : intval($cfg['list_columns'] ?? 4);
    $cols = max(1, min(6, $cols));

    $classes = ['post-grid', 'is-style-' . $style, 'cols-' . $cols];
    if ($extraClass !== '') {
        $classes[] = $extraClass;
    }

    return [
        'style' => $style,
        'cols'  => $cols,
        'class' => implode(' ', $classes),
        'attr'  => 'style="--list-cols:' . $cols . '"',
    ];
}

/**
 * 共享文章列表卡片渲染器（首页 / 归档 / 搜索 / 专题网格统一复用，完整响应图 7 配置）
 */
function wi_render_post_card($item, array $opts = [])
{
    $cfg = wi_display_settings();
    $allowedStyles = ['grid', 'poster', 'list', 'minimal'];
    $style = isset($opts['style']) && $opts['style'] !== '' && $opts['style'] !== 'inherit'
        ? (string) $opts['style']
        : (string) ($cfg['list_style'] ?? 'grid');
    if (!in_array($style, $allowedStyles, true)) {
        $style = 'grid';
    }

    $titleTag = isset($opts['title_tag']) && in_array($opts['title_tag'], ['h2', 'h3', 'h4'], true)
        ? $opts['title_tag']
        : 'h3';

    $showCat     = array_key_exists('show_cat', $opts) ? (bool) $opts['show_cat'] : !empty($cfg['list_show_cat']);
    $showExcerpt = array_key_exists('show_excerpt', $opts) ? (bool) $opts['show_excerpt'] : !empty($cfg['list_show_excerpt']);
    $showBadge   = array_key_exists('show_badge', $opts) ? (bool) $opts['show_badge'] : !empty($cfg['list_show_badge']);
    $showMetaBar = array_key_exists('show_meta_bar', $opts) ? (bool) $opts['show_meta_bar'] : !empty($cfg['list_show_meta_bar']);

    $metaShowDate     = !empty($cfg['meta_show_date']);
    $metaShowLikes    = !empty($cfg['meta_show_likes']);
    $metaShowFavs     = !empty($cfg['meta_show_favs']);
    $metaShowViews    = !empty($cfg['meta_show_views']);
    $metaShowComments = !empty($cfg['meta_show_comments']);
    $metaShowReading  = !empty($cfg['meta_show_reading']);

    $itemCategories = wi_post_categories($item);
    $childToParent = isset($opts['child_to_parent']) && is_array($opts['child_to_parent']) ? $opts['child_to_parent'] : [];
    if (isset($opts['cats']) && is_array($opts['cats'])) {
        $postCats = $opts['cats'];
    } else {
        $postCats = [];
        if (!empty($itemCategories)) {
            foreach ($itemCategories as $postCat) {
                $slug = isset($postCat['slug']) ? (string) $postCat['slug'] : '';
                if ($slug !== '') {
                    $postCats[] = $slug;
                    if (isset($childToParent[$slug])) {
                        $postCats[] = $childToParent[$slug];
                    }
                }
            }
        }
        $postCats = array_values(array_unique($postCats));
    }

    $primaryCat = wi_primary_category($itemCategories);
    $hasPrimaryCat = $showCat && $primaryCat && !wi_is_uncategorized($primaryCat);

    $cid = isset($item->cid) ? intval($item->cid) : 0;
    $fieldsMap = $cid > 0 ? wi_post_fields_map($cid) : [];
    $badgeText = '';
    $badgeClass = '';
    if ($showBadge) {
        if (!empty($opts['badge_text'])) {
            $badgeText = trim((string) $opts['badge_text']);
            $badgeClass = 'is-sticky';
        } elseif (!empty($fieldsMap['sticky']) && (string) $fieldsMap['sticky'] !== '0') {
            $badgeText = '置顶';
            $badgeClass = 'is-sticky';
        } elseif (!empty($fieldsMap['series_id']) && intval($fieldsMap['series_id']) > 0) {
            $badgeText = '专栏';
            $badgeClass = 'is-series';
        } elseif (isset($fieldsMap['outdated_status']) && strtolower((string) $fieldsMap['outdated_status']) === 'expired') {
            $badgeText = '已失效';
            $badgeClass = 'is-expired';
        }
    }

    $permalink = (string) $item->permalink;
    $title = (string) $item->title;
    $excerptLen = isset($opts['excerpt_length']) ? max(20, intval($opts['excerpt_length'])) : 68;
    $excerptText = $showExcerpt ? wi_excerpt($item, $excerptLen) : '';

    // 商城软桥接：文章列表 VIP 角标与底栏价格标签（停用 WiShop 时 0 开销、0 报错）
    $shopVipBadgeHtml = '';
    $shopMetaPriceHtml = '';
    if ($cid > 0 && function_exists('wi_wishop_enabled') && wi_wishop_enabled()
        && class_exists('\TypechoPlugin\WiShop\Plugin')
        && method_exists('\TypechoPlugin\WiShop\Plugin', 'renderPostPriceBadge')) {
        try {
            $shopVipBadgeHtml = (string) \TypechoPlugin\WiShop\Plugin::renderPostPriceBadge($cid, 'vip');
            $shopMetaPriceHtml = (string) \TypechoPlugin\WiShop\Plugin::renderPostPriceBadge($cid, 'meta');
        } catch (\Throwable $e) {
            $shopVipBadgeHtml = '';
            $shopMetaPriceHtml = '';
        }
    }

    $hasAnyMeta = $showMetaBar && ($metaShowDate || $metaShowLikes || $metaShowFavs || $metaShowViews || $metaShowComments || $metaShowReading || $shopMetaPriceHtml !== '');
    $openNewTab = function_exists('wi_theme_opt') && (bool) wi_theme_opt('main_target_blank', false);
    $linkTargetAttr = $openNewTab ? ' target="_blank" rel="noopener"' : '';

    $cardThumb = '';
    $cardIsDefaultThumb = true;
    if ($style !== 'minimal') {
        $cardThumb = wi_thumbnail($item);
        $cardIsDefaultThumb = wi_is_default_thumb($cardThumb);
    }

    $isPriority = !empty($opts['priority']);
    $isEager = $isPriority || !empty($opts['eager']);
    $imgLoadAttr = $isPriority
        ? ' fetchpriority="high" decoding="async"'
        : ($isEager ? ' decoding="async"' : ' loading="lazy" decoding="async"');
    ?>
    <article class="post-card is-card-<?php echo wi_esc($style); ?>" data-cats="<?php echo wi_esc(implode(' ', $postCats)); ?>">
        <?php if ($style !== 'minimal'): ?>
            <a class="post-card-thumb<?php echo $cardIsDefaultThumb ? ' is-default-thumb' : ''; ?>" href="<?php echo wi_esc($permalink); ?>"<?php echo $linkTargetAttr; ?> tabindex="-1" aria-hidden="true">
                <?php if (!$cardIsDefaultThumb): ?>
                    <img <?php echo wi_thumb_480w_attrs($cardThumb); ?> alt="<?php echo wi_esc($title); ?>"<?php echo $imgLoadAttr; ?> width="640" height="400">
                <?php endif; ?>
                <?php if ($hasPrimaryCat): ?>
                    <span class="post-card-cat"><?php echo wi_esc($primaryCat['name']); ?></span>
                <?php endif; ?>
                <?php if ($badgeText !== ''): ?>
                    <span class="post-card-badge <?php echo wi_esc($badgeClass); ?>"><?php echo wi_esc($badgeText); ?></span>
                <?php endif; ?>
                <?php if ($shopVipBadgeHtml !== ''): ?>
                    <?php echo $shopVipBadgeHtml; ?>
                <?php endif; ?>
            </a>
        <?php endif; ?>
        <div class="post-card-body">
            <?php if ($style === 'minimal' && ($hasPrimaryCat || $badgeText !== '' || $shopVipBadgeHtml !== '')): ?>
                <div class="post-card-minimal-tags">
                    <?php if ($hasPrimaryCat): ?>
                        <span class="post-card-cat-inline"><?php echo wi_esc($primaryCat['name']); ?></span>
                    <?php endif; ?>
                    <?php if ($badgeText !== ''): ?>
                        <span class="post-card-badge-inline <?php echo wi_esc($badgeClass); ?>"><?php echo wi_esc($badgeText); ?></span>
                    <?php endif; ?>
                    <?php if ($shopVipBadgeHtml !== ''): ?>
                        <?php echo $shopVipBadgeHtml; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <<?php echo $titleTag; ?> class="post-card-title">
                <a href="<?php echo wi_esc($permalink); ?>"<?php echo $linkTargetAttr; ?>><?php echo wi_esc($title); ?></a>
            </<?php echo $titleTag; ?>>
            <?php if ($excerptText !== ''): ?>
                <p class="post-card-excerpt"><?php echo wi_esc($excerptText); ?></p>
            <?php endif; ?>
            <?php if ($hasAnyMeta): ?>
                <div class="post-card-meta">
                    <?php if ($metaShowDate): ?>
                        <span class="meta-date"><?php echo wi_icon('clock'); ?><?php echo wi_esc(date('Y-m-d', intval($item->created))); ?></span>
                    <?php endif; ?>
                    <?php if ($metaShowReading): ?>
                        <span class="meta-reading"><?php echo wi_icon('bookmark'); ?><?php echo wi_reading_time($item); ?> 分钟</span>
                    <?php endif; ?>
                    <?php if ($metaShowLikes): ?>
                        <span class="meta-likes"><?php echo wi_icon('thumbs-up'); ?><?php echo intval(wi_likes($item)); ?></span>
                    <?php endif; ?>
                    <?php if ($metaShowFavs): ?>
                        <span class="meta-favs"><?php echo wi_icon('bookmark'); ?><?php echo intval(wi_favs($item)); ?></span>
                    <?php endif; ?>
                    <?php if ($metaShowViews): ?>
                        <span class="meta-views"><?php echo wi_icon('eye'); ?><?php echo intval(wi_views($item)); ?></span>
                    <?php endif; ?>
                    <?php if ($metaShowComments): ?>
                        <span class="meta-comments"><?php echo wi_icon('comment'); ?><?php echo intval($item->commentsNum); ?></span>
                    <?php endif; ?>
                    <?php if ($shopMetaPriceHtml !== ''): ?>
                        <?php echo $shopMetaPriceHtml; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </article>
    <?php
}

/**
 * 统一分页渲染器（支持 pagination 传统翻页 / loadmore 点击加载更多 / infinite 下拉自动加载，均含 <noscript> SEO 回退）
 */
function wi_render_pagination($archive, string $mode = '')
{
    $cfg = wi_display_settings();
    $activeMode = $mode !== '' ? $mode : (string) ($cfg['pagination_mode'] ?? 'pagination');
    if (!in_array($activeMode, ['pagination', 'loadmore', 'infinite'], true)) {
        $activeMode = 'pagination';
    }

    if ($activeMode === 'pagination') {
        wi_page_nav($archive);
        return;
    }

    ob_start();
    wi_page_nav($archive);
    $navHtml = trim((string) ob_get_clean());
    if ($navHtml === '') {
        return;
    }

    $nextUrl = '';
    if (preg_match('/class="[^"]*\bis-next\b[^"]*"[^>]*>\s*<a[^>]+href=["\']([^"\']+)["\']/i', $navHtml, $m)) {
        $nextUrl = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    } elseif (preg_match('/<a[^>]+class="[^"]*\bnext\b[^"]*"[^>]+href=["\']([^"\']+)["\']/i', $navHtml, $m)) {
        $nextUrl = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    }
    ?>
    <?php if ($nextUrl !== ''): ?>
        <div class="wi-loadmore-wrap" data-wi-loadmore data-mode="<?php echo wi_esc($activeMode); ?>" data-next-url="<?php echo wi_esc($nextUrl); ?>" data-target="#postGrid">
            <button type="button" class="btn wi-loadmore-btn" data-wi-loadmore-btn>
                <span class="wi-loadmore-spinner" aria-hidden="true"></span>
                <span class="wi-loadmore-text">加载更多文章</span>
            </button>
            <span class="wi-loadmore-status" data-wi-loadmore-status aria-live="polite"></span>
        </div>
    <?php else: ?>
        <div class="wi-loadmore-wrap is-done">
            <span class="wi-loadmore-done">已加载全部文章</span>
        </div>
    <?php endif; ?>
    <noscript><?php echo $navHtml; ?></noscript>
    <?php
}

/* -------------------------------------------------------------------------
 * WiAdmin 插件集成（插件未启用时全部安全回退，100% 保留原有接口）
 * ---------------------------------------------------------------------- */

/**
 * 获取 WiAdmin 数据库类名；插件未启用时返回 null
 */
function wi_admin_class()
{
    return class_exists('\TypechoPlugin\WiAdmin\Db') ? '\TypechoPlugin\WiAdmin\Db' : null;
}

/**
 * 单键读取前台引导配置包（接入 WiAdmin\Db::frontBundle，未升级时安全返回 null 回退）
 */
function wi_front_bundle(): ?array
{
    static $bundles = [];
    $loggedIn = false;
    try {
        $loggedIn = (bool) \Widget\User::alloc()->hasLogin();
    } catch (\Throwable $e) {
        $loggedIn = false;
    }
    $k = $loggedIn ? 1 : 0;
    if (array_key_exists($k, $bundles)) {
        return $bundles[$k];
    }
    $class = wi_admin_class();
    if ($class && method_exists($class, 'frontBundle')) {
        try {
            $b = $class::frontBundle($loggedIn);
            if (is_array($b) && !empty($b)) {
                return $bundles[$k] = $b;
            }
        } catch (\Throwable $e) {
            // 回退逐项读取
        }
    }
    return $bundles[$k] = null;
}

/**
 * 读取自定义菜单树（优先命中 frontBundle 5 位置菜单，零额外文件读取）
 */
function wi_custom_menu($location = 'main')
{
    $loc = (string) $location;
    $bundle = wi_front_bundle();
    if (is_array($bundle) && isset($bundle['menus']) && is_array($bundle['menus'])
        && array_key_exists($loc, $bundle['menus']) && is_array($bundle['menus'][$loc])) {
        return $bundle['menus'][$loc];
    }

    $class = wi_admin_class();
    if (!$class) {
        return [];
    }
    try {
        $user = \Widget\User::alloc();
        return $class::menuTree($loc, (bool) $user->hasLogin());
    } catch (\Throwable $e) {
        return [];
    }
}

/**
 * 分类增强数据（优先命中 frontBundle cat_meta_map，按分类 mid 缓存）
 */
function wi_category_meta($mid)
{
    static $cache = [];
    $mid = intval($mid);
    if ($mid <= 0) {
        return [];
    }
    if (!isset($cache[$mid])) {
        $bundle = wi_front_bundle();
        if (is_array($bundle) && isset($bundle['cat_meta_map']) && is_array($bundle['cat_meta_map'])) {
            $cache[$mid] = isset($bundle['cat_meta_map'][$mid]) && is_array($bundle['cat_meta_map'][$mid])
                ? $bundle['cat_meta_map'][$mid]
                : [];
            return $cache[$mid];
        }
        $class = wi_admin_class();
        $cache[$mid] = $class ? $class::categoryMeta($mid) : [];
    }
    return $cache[$mid];
}

/**
 * 按缩略名读取分类增强数据（复用缓存分类树，零额外 SQL）
 */
function wi_category_meta_by_slug($slug)
{
    $slug = trim((string) $slug);
    if ($slug === '') {
        return [];
    }
    $all = wi_all_categories_cached();
    return isset($all['by_slug'][$slug]) ? wi_category_meta($all['by_slug'][$slug]) : [];
}

/**
 * 判断导航项是否当前页
 */
function wi_nav_active($item, $archive)
{
    $type = isset($item['type']) ? (string) $item['type'] : '';
    if ($type === 'home') {
        return $archive->is('index');
    }
    $url = isset($item['url']) ? (string) $item['url'] : '';
    if ($url === '' || $url === '#') {
        return false;
    }
    $path = parse_url($url, PHP_URL_PATH);
    if ($path === false || $path === null) {
        return false;
    }
    $current = parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);
    if ($current === false || $current === null) {
        $current = '/';
    }
    if ($path === '/' || $path === '') {
        return $archive->is('index');
    }
    return rtrim($current, '/') === rtrim($path, '/');
}

/**
 * 校验分类颜色值，防止 CSS 注入
 */
function wi_safe_color($color)
{
    $color = trim((string) $color);
    if ($color === '') {
        return '';
    }
    if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $color)) {
        return $color;
    }
    if (preg_match('/^rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}(\s*,\s*(0|1|0?\.\d+))?\s*\)$/', $color)) {
        return $color;
    }
    return '';
}

/**
 * 校验分类封面地址（禁止引号、括号与空白，避免样式注入）
 */
function wi_safe_cover($url)
{
    $url = trim((string) $url);
    if ($url === '' || preg_match('/[\'"()\s]/', $url)) {
        return '';
    }
    return (string) \Typecho\Common::safeUrl($url);
}

/**
 * 弹窗正文白名单安全 HTML 过滤（放行基础排版标签，严防事件属性与伪协议 XSS）
 */
function wi_sanitize_popup_html($content)
{
    $raw = trim((string) $content);
    if ($raw === '') {
        return '';
    }

    if (method_exists('\Typecho\Common', 'removeXSS')) {
        $raw = (string) \Typecho\Common::removeXSS($raw);
    }

    $allowedTags = '<p><br><strong><b><em><i><a><ul><ol><li><code><span><img>';
    $clean = strip_tags($raw, $allowedTags);

    // 过滤所有内联 on* 事件属性与 style/srcdoc
    $clean = (string) preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean);
    $clean = (string) preg_replace('/\s+(?:javascript|vbscript|data\s*:\s*text\/html)\s*:/i', ' ', $clean);
    $clean = (string) preg_replace('/(href|src)\s*=\s*(["\'])\s*(?:javascript|vbscript|data):[^"\']*\2/i', '$1=$2#$2', $clean);

    // 若不含块级标签或显式换行标签，则用 nl2br 保留纯文本换行
    if (!preg_match('/<(?:p|ul|ol|li|br)\b/i', $clean)) {
        $clean = nl2br($clean);
    }

    return $clean;
}

/**
 * 渲染弹窗（由 WiAdmin 插件驱动，支持管理员 ?wi_popup_preview=<id> 即时预览）
 */
function wi_render_popup($archive)
{
    $class = wi_admin_class();
    if (!$class) {
        return;
    }

    $popup = null;
    $isPreview = false;

    try {
        $user = \Widget\User::alloc();
        $loggedIn = (bool) $user->hasLogin();

        // 管理员前台预览：?wi_popup_preview=<id>
        $previewId = isset($_GET['wi_popup_preview']) ? intval($_GET['wi_popup_preview']) : 0;
        if ($previewId > 0 && $loggedIn && $user->pass('administrator', true) && method_exists($class, 'popup')) {
            $found = $class::popup($previewId);
            if (!empty($found)) {
                $popup = $found;
                $isPreview = true;
            }
        }

        if ($popup === null) {
            $bundle = wi_front_bundle();
            if (is_array($bundle) && array_key_exists('popups_enabled', $bundle)
                && is_array($bundle['popups_enabled']) && empty($bundle['popups_enabled'])) {
                return;
            }
            $type = 'home';
            $slug = '';
            if ($archive->is('post')) {
                $type = 'post';
            } elseif ($archive->is('page')) {
                $type = 'page';
            } elseif ($archive->is('category')) {
                $type = 'category';
            } elseif ($archive->is('tag')) {
                $type = 'tag';
            } elseif ($archive->is('search')) {
                $type = 'search';
            } elseif ($archive->is('archive')) {
                $type = 'archive';
            }
            if ($type !== 'home' && $type !== 'search' && $type !== 'archive') {
                $slug = (string) $archive->getArchiveSlug();
            }
            $popup = $class::popupForContext($type, $slug, $loggedIn);
        }
    } catch (\Throwable $e) {
        return;
    }

    if (empty($popup)) {
        return;
    }

    $id = intval($popup['id']);
    $position = in_array($popup['position'], ['top', 'bottom', 'center'], true) ? $popup['position'] : 'center';
    $frequency = in_array($popup['frequency'], ['always', 'session', 'day', 'once'], true) ? $popup['frequency'] : 'day';
    $delay = $isPreview ? 0 : max(0, intval($popup['delay']));
    $target = isset($popup['button_target']) && $popup['button_target'] === '_blank' ? ' target="_blank" rel="noopener"' : '';
    $image = trim((string) $popup['image']);
    $buttonText = trim((string) $popup['button_text']);
    $buttonUrl = trim((string) $popup['button_url']);
    $safeContent = wi_sanitize_popup_html(isset($popup['content']) ? $popup['content'] : '');
    ?>
    <div class="wi-popup" id="wiPopup" data-popup-id="<?php echo $id; ?>" data-frequency="<?php echo wi_esc($frequency); ?>" data-delay="<?php echo $delay; ?>"<?php if ($isPreview): ?> data-preview="1"<?php endif; ?> hidden>
        <div class="wi-popup-backdrop" data-popup-close></div>
        <div class="wi-popup-panel wi-popup-<?php echo wi_esc($position); ?>" role="dialog" aria-modal="true" aria-labelledby="wiPopupTitle" tabindex="-1">
            <button class="wi-popup-close" type="button" data-popup-close aria-label="关闭弹窗"><?php echo wi_icon('close'); ?></button>
            <div class="wi-popup-inner">
                <?php if ($image !== ''): ?>
                    <div class="wi-popup-media">
                        <img src="<?php echo wi_esc($image); ?>" alt="<?php echo wi_esc($popup['title']); ?>" loading="lazy">
                    </div>
                <?php endif; ?>
                <div class="wi-popup-body">
                    <?php if (trim((string) $popup['title']) !== ''): ?>
                        <h3 class="wi-popup-title" id="wiPopupTitle"><?php echo wi_esc($popup['title']); ?></h3>
                    <?php endif; ?>
                    <?php if ($safeContent !== ''): ?>
                        <div class="wi-popup-text"><?php echo $safeContent; ?></div>
                    <?php endif; ?>
                    <?php if ($buttonText !== '' && $buttonUrl !== ''): ?>
                        <a class="btn btn-primary wi-popup-btn" href="<?php echo wi_esc($buttonUrl); ?>"<?php echo $target; ?>><?php echo wi_esc($buttonText); ?></a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php
}

/**
 * 兼容别名：wi_render_popups -> wi_render_popup
 */
function wi_render_popups($archive)
{
    wi_render_popup($archive);
}

/**
 * 安全 HTML 输出压缩（严格保护 <pre>/<code>/<textarea>/<script>/<style>，仅压缩标签间缩进换行空白）
 */
function wi_minify_html($html)
{
    if (!is_string($html) || strlen($html) < 256) {
        return $html;
    }
    if (function_exists('headers_list')) {
        foreach (headers_list() as $hdr) {
            if (stripos($hdr, 'Content-Type:') === 0 && stripos($hdr, 'text/html') === false) {
                return $html;
            }
        }
    }
    if (stripos($html, '<!doctype') === false && stripos($html, '<html') === false) {
        return $html;
    }

    $preserved = [];
    $work = preg_replace_callback(
        '/<(pre|code|textarea|script|style)\b[^>]*>.*?<\/\1>/is',
        static function ($m) use (&$preserved) {
            $token = "\x01WI_KEEP_" . count($preserved) . "\x02";
            $preserved[$token] = $m[0];
            return $token;
        },
        $html
    );
    if (!is_string($work)) {
        return $html;
    }

    // 去除常规 HTML 注释（保留条件注释）
    $step = preg_replace('/<!--(?!\[if\b|<!).*?-->/s', '', $work);
    if (!is_string($step)) {
        return $html;
    }
    // 仅消除跨行标签间纯缩进空白（保留同行内联标签间单空格）
    $step = preg_replace('/>\s*\r?\n\s*</', '><', $step);
    if (!is_string($step)) {
        return $html;
    }
    // 折叠剩余换行及行首尾缩进为单空格，并清理标签闭合前多余空白
    $step = preg_replace('/[ \t]*\r?\n[ \t]*/', ' ', $step);
    if (!is_string($step)) {
        return $html;
    }
    $step = preg_replace('/[ \t]{2,}/', ' ', $step);
    if (!is_string($step)) {
        return $html;
    }
    $step = preg_replace('/\s+>/', '>', $step);
    if (!is_string($step)) {
        return $html;
    }

    $out = !empty($preserved) ? strtr($step, $preserved) : $step;
    return trim($out);
}

/* -------------------------------------------------------------------------
 * 模块化扩展按路由按需加载：
 * - inc/theme-options.php & inc/seo.php：全站轻量基础层
 * - inc/home-modules.php (102KB)：仅由 index.php 按需加载
 * - inc/sidebar-widgets.php (48KB)：仅由 post.php 按需加载
 * - inc/shortcodes.php (34KB)：仅由 post.php 与 wi_render_content() 按需加载
 * ---------------------------------------------------------------------- */

if (file_exists(__DIR__ . '/inc/theme-options.php')) {
    require_once __DIR__ . '/inc/theme-options.php';
}
if (file_exists(__DIR__ . '/inc/van-hooks.php')) {
    require_once __DIR__ . '/inc/van-hooks.php';
}
if (file_exists(__DIR__ . '/inc/seo.php')) {
    require_once __DIR__ . '/inc/seo.php';
}

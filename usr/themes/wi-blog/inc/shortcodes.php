<?php
/**
 * WiBlog 短代码解析与安全渲染引擎（inc/shortcodes.php）
 *
 * 原创实现，兼容 PHP 7.4，零外链 CDN 依赖。
 * 支持：
 * - [ri-login-hide]...[/ri-login-hide]
 * - [ri-reply-hide]...[/ri-reply-hide]
 * - [ri-alerts color="..."]...[/ri-alerts]
 * - [ri-buttons ...]...[/ri-buttons]
 * - [ri-accordions title="..."]...[/ri-accordions]
 * - [wi-vps title="..." cpu="..." ram="..." disk="..." bandwidth="..." route="..." price="..." score="..." url="..." btn="..."]...[/wi-vps]
 * - [wi-pros-cons pros="优点1|优点2" cons="缺点1|缺点2"]
 * - [wi-cardlink title="..." url="..." desc="..." badge="直达"]
 * - [wi-coupon id="1"] 或 [wi-coupon code="..." desc="..." url="..."]
 * - [wi-probe node="节点名或ID"]
 *
 * @package WiBlog
 */

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 解析短代码属性（兼容 key="value" / key='value' / key=value）
 */
function wi_parse_shortcode_attrs($raw)
{
    $attrs = [];
    $raw = html_entity_decode((string) $raw, ENT_QUOTES, 'UTF-8');
    if (preg_match_all('/([a-zA-Z0-9_-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\']+))/', $raw, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $m) {
            $key = strtolower($m[1]);
            if (isset($m[2]) && $m[2] !== '') {
                $val = $m[2];
            } elseif (isset($m[3]) && $m[3] !== '') {
                $val = $m[3];
            } else {
                $val = isset($m[4]) ? $m[4] : '';
            }
            $attrs[$key] = trim($val);
        }
    }
    return $attrs;
}

/**
 * 清理正文中的隐藏短代码与所有 [ri-*] / [wi-*] 短代码标签（供摘要/SEO/RSS 使用）
 */
function wi_strip_shortcodes($raw)
{
    $text = (string) $raw;
    if ($text === '') {
        return '';
    }

    // 完全移除所有隐藏/权限短代码整块内容（[ri-login-hide]/[ri-reply-hide]/[ri-hide]/[rihide]/[wi-pay-hide]/[hide]），严防泄露
    if (function_exists('wi_strip_hidden_shortcodes')) {
        $text = wi_strip_hidden_shortcodes($text);
    } else {
        $text = (string) preg_replace('/\[(ri-(?:login-|reply-)?hide|rihide|wi-pay-hide|hide)\b[^\]]*\].*?\[\/\1\]/is', '', $text);
        $text = (string) preg_replace('/\[(ri-(?:login-|reply-)?hide|rihide|wi-pay-hide|hide)\b[^\]]*\].*/is', '', $text);
    }
    // 移除自闭合或结构化短代码（含 [wi-lottery]）
    $text = (string) preg_replace('/\[\/?(?:ri|wi)[_-][a-z0-9_-]+[^\]]*\]/i', '', $text);

    return $text;
}

/**
 * 判断当前访客是否已对指定文章发表过评论（用于 [ri-reply-hide] 解锁）
 */
function wi_has_commented($cid)
{
    $cid = intval($cid);
    if ($cid <= 0) {
        return false;
    }
    try {
        $user = \Widget\User::alloc();
        if ($user->hasLogin()) {
            return true;
        }
        $mail = \Typecho\Cookie::get('__typecho_remember_mail');
        if ($mail === null || trim((string) $mail) === '') {
            return false;
        }
        $db = \Typecho\Db::get();
        $row = $db->fetchRow(
            $db->select('coid')
                ->from('table.comments')
                ->where('cid = ?', $cid)
                ->where('mail = ?', trim((string) $mail))
                ->where('status = ?', 'approved')
                ->limit(1)
        );
        return !empty($row);
    } catch (\Throwable $e) {
        return false;
    }
}

/**
 * 校验外链 URL（仅放行 http/https 或站内相对路径）
 */
function wi_shortcode_safe_url($url)
{
    $url = trim((string) $url);
    if ($url === '' || $url === '#') {
        return '';
    }
    if (preg_match('/^\s*(?:javascript|vbscript|data):/i', $url)) {
        return '';
    }
    $safe = (string) \Typecho\Common::safeUrl($url);
    return $safe;
}

/**
 * 渲染 [wi-vps] VPS 参数配置与跑分卡片
 */
function wi_shortcode_render_vps($attrs, $inner = '')
{
    $title = isset($attrs['title']) && $attrs['title'] !== '' ? $attrs['title'] : '云服务器配置参数';
    $price = isset($attrs['price']) ? trim($attrs['price']) : '';
    $score = isset($attrs['score']) ? trim($attrs['score']) : '';
    $url = isset($attrs['url']) ? wi_shortcode_safe_url($attrs['url']) : '';
    $btn = isset($attrs['btn']) && $attrs['btn'] !== '' ? $attrs['btn'] : '查看详情';

    $specDefs = [
        'cpu'       => 'CPU',
        'ram'       => '内存',
        'disk'      => '硬盘',
        'bandwidth' => '带宽 / 流量',
        'route'     => '网络线路',
        'location'  => '机房地区',
    ];

    $specsHtml = '';
    foreach ($specDefs as $k => $label) {
        if (isset($attrs[$k]) && trim($attrs[$k]) !== '') {
            $specsHtml .= '<div class="wi-vps-spec">'
                . '<span class="wi-vps-spec-label">' . wi_esc($label) . '</span>'
                . '<strong class="wi-vps-spec-val">' . wi_esc($attrs[$k]) . '</strong>'
                . '</div>';
        }
    }

    $note = trim((string) $inner);
    $html = '<div class="wi-vps-card">';
    $html .= '<div class="wi-vps-head">';
    $html .= '<div class="wi-vps-title-wrap">' . wi_icon('server', 'wi-vps-icon') . '<h4 class="wi-vps-title">' . wi_esc($title) . '</h4></div>';
    $html .= '<div class="wi-vps-badges">';
    if ($price !== '') {
        $html .= '<span class="wi-vps-price">' . wi_esc($price) . '</span>';
    }
    if ($score !== '') {
        $scoreText = strpos($score, '/') !== false ? $score : ($score . ' 分');
        $html .= '<span class="wi-vps-score">' . wi_icon('award') . wi_esc($scoreText) . '</span>';
    }
    $html .= '</div></div>';

    if ($specsHtml !== '') {
        $html .= '<div class="wi-vps-specs">' . $specsHtml . '</div>';
    }

    if ($note !== '') {
        $html .= '<div class="wi-vps-note">' . $note . '</div>';
    }

    if ($url !== '') {
        $html .= '<div class="wi-vps-foot">'
            . '<a class="btn btn-primary btn-sm wi-vps-cta" href="' . wi_esc($url) . '" target="_blank" rel="noopener noreferrer nofollow">'
            . wi_esc($btn) . wi_icon('external-link')
            . '</a></div>';
    }

    $html .= '</div>';
    return $html;
}

/**
 * 渲染 [wi-pros-cons] 双列优缺点对比卡
 */
function wi_shortcode_render_pros_cons($attrs)
{
    $prosTitle = isset($attrs['pros_title']) && $attrs['pros_title'] !== '' ? $attrs['pros_title'] : '优势亮点';
    $consTitle = isset($attrs['cons_title']) && $attrs['cons_title'] !== '' ? $attrs['cons_title'] : '不足之处';

    $splitItems = function ($str) {
        $str = str_replace(['；', "\r\n", "\r", "\n"], '|', (string) $str);
        $parts = array_filter(array_map('trim', explode('|', $str)), function ($v) {
            return $v !== '';
        });
        return array_values($parts);
    };

    $pros = isset($attrs['pros']) ? $splitItems($attrs['pros']) : [];
    $cons = isset($attrs['cons']) ? $splitItems($attrs['cons']) : [];

    if (empty($pros) && empty($cons)) {
        return '';
    }

    $html = '<div class="wi-pros-cons">';
    $html .= '<div class="wi-pc-col is-pros">';
    $html .= '<div class="wi-pc-head">' . wi_icon('check-circle') . '<span>' . wi_esc($prosTitle) . '</span></div>';
    $html .= '<ul class="wi-pc-list">';
    foreach ($pros as $item) {
        $html .= '<li>' . wi_esc($item) . '</li>';
    }
    $html .= '</ul></div>';

    $html .= '<div class="wi-pc-col is-cons">';
    $html .= '<div class="wi-pc-head">' . wi_icon('x-circle') . '<span>' . wi_esc($consTitle) . '</span></div>';
    $html .= '<ul class="wi-pc-list">';
    foreach ($cons as $item) {
        $html .= '<li>' . wi_esc($item) . '</li>';
    }
    $html .= '</ul></div>';
    $html .= '</div>';

    return $html;
}

/**
 * 渲染 [wi-cardlink] 外链美化卡
 */
function wi_shortcode_render_cardlink($attrs, $inner = '')
{
    $url = isset($attrs['url']) ? wi_shortcode_safe_url($attrs['url']) : '';
    if ($url === '') {
        return '';
    }
    $title = isset($attrs['title']) && $attrs['title'] !== '' ? $attrs['title'] : $url;
    $desc = isset($attrs['desc']) && $attrs['desc'] !== '' ? $attrs['desc'] : trim(strip_tags((string) $inner));
    $badge = isset($attrs['badge']) && $attrs['badge'] !== '' ? $attrs['badge'] : '直达';
    $host = parse_url($url, PHP_URL_HOST);
    $hostText = $host ? (string) $host : $url;

    $html = '<a class="wi-cardlink" href="' . wi_esc($url) . '" target="_blank" rel="noopener noreferrer nofollow">';
    $html .= '<span class="wi-cardlink-icon">' . wi_icon('link') . '</span>';
    $html .= '<span class="wi-cardlink-body">';
    $html .= '<span class="wi-cardlink-top"><strong class="wi-cardlink-title">' . wi_esc($title) . '</strong>';
    if ($badge !== '') {
        $html .= '<span class="wi-cardlink-badge">' . wi_esc($badge) . '</span>';
    }
    $html .= '</span>';
    if ($desc !== '') {
        $html .= '<span class="wi-cardlink-desc">' . wi_esc($desc) . '</span>';
    }
    $html .= '<span class="wi-cardlink-host">' . wi_esc($hostText) . '</span>';
    $html .= '</span>';
    $html .= '<span class="wi-cardlink-arrow">' . wi_icon('external-link') . '</span>';
    $html .= '</a>';

    return $html;
}

/**
 * 渲染 [wi-coupon] 行内结构化优惠券卡（支持 id 查库或直接传 code）
 */
function wi_shortcode_render_coupon($attrs, $inner = '')
{
    $couponId = isset($attrs['id']) ? intval($attrs['id']) : 0;
    $row = null;

    if ($couponId > 0) {
        try {
            $db = \Typecho\Db::get();
            $found = $db->fetchRow(
                $db->select()
                    ->from('table.wi_coupons')
                    ->where('id = ?', $couponId)
                    ->where('enabled = ?', 1)
                    ->limit(1)
            );
            if (!empty($found)) {
                $row = $found;
            }
        } catch (\Throwable $e) {
            $row = null;
        }
    }

    $code = $row ? trim((string) $row['code']) : (isset($attrs['code']) ? trim($attrs['code']) : '');
    $title = $row ? trim((string) $row['title']) : (isset($attrs['title']) ? trim($attrs['title']) : '专属优惠码');
    $merchant = $row ? trim((string) $row['merchant']) : (isset($attrs['merchant']) ? trim($attrs['merchant']) : '');
    $discount = $row ? trim((string) $row['discount_label']) : (isset($attrs['discount']) ? trim($attrs['discount']) : '');
    $badge = $row ? trim((string) $row['badge']) : (isset($attrs['badge']) ? trim($attrs['badge']) : '');
    $desc = $row ? trim((string) $row['description']) : (isset($attrs['desc']) && $attrs['desc'] !== '' ? trim($attrs['desc']) : trim(strip_tags((string) $inner)));
    $affUrl = $row ? wi_shortcode_safe_url(isset($row['aff_url']) ? $row['aff_url'] : '') : wi_shortcode_safe_url(isset($attrs['url']) ? $attrs['url'] : '');
    $expiresAt = $row && isset($row['expires_at']) ? intval($row['expires_at']) : 0;
    $isExpired = $expiresAt > 0 && $expiresAt < time();
    $cidAttr = $row ? intval($row['id']) : $couponId;

    if ($code === '' && $affUrl === '') {
        return '';
    }

    $dataId = $cidAttr > 0 ? ' data-coupon-id="' . $cidAttr . '"' : '';
    $html = '<div class="wi-coupon-inline' . ($isExpired ? ' is-expired' : '') . '"' . $dataId . '>';
    $html .= '<div class="wi-coupon-inline-main">';
    $html .= '<div class="wi-coupon-inline-top">';
    $html .= '<span class="wi-coupon-inline-icon">' . wi_icon('gift') . '</span>';
    if ($merchant !== '') {
        $html .= '<span class="wi-coupon-inline-merchant">' . wi_esc($merchant) . '</span>';
    }
    $html .= '<strong class="wi-coupon-inline-title">' . wi_esc($title) . '</strong>';
    if ($discount !== '') {
        $html .= '<span class="wi-coupon-inline-discount">' . wi_esc($discount) . '</span>';
    }
    if ($isExpired) {
        $html .= '<span class="wi-coupon-inline-badge is-expired">已过期</span>';
    } elseif ($badge !== '') {
        $html .= '<span class="wi-coupon-inline-badge">' . wi_esc($badge) . '</span>';
    }
    $html .= '</div>';

    if ($desc !== '') {
        $html .= '<p class="wi-coupon-inline-desc">' . wi_esc($desc) . '</p>';
    }
    if ($expiresAt > 0) {
        $html .= '<span class="wi-coupon-inline-expire">有效期至 ' . wi_esc(date('Y-m-d', $expiresAt)) . '</span>';
    }
    $html .= '</div>';

    $html .= '<div class="wi-coupon-inline-actions">';
    if ($code !== '') {
        $html .= '<code class="wi-coupon-inline-code">' . wi_esc($code) . '</code>';
        $html .= '<button class="btn btn-primary btn-sm coupon-copy" type="button" data-code="' . wi_esc($code) . '"' . $dataId . '>'
            . wi_icon('copy') . '<span>复制优惠码</span></button>';
    }
    if ($affUrl !== '') {
        $html .= '<a class="btn btn-ghost btn-sm wi-coupon-go" href="' . wi_esc($affUrl) . '"' . $dataId . ' target="_blank" rel="noopener noreferrer nofollow">'
            . '直达领取' . wi_icon('external-link') . '</a>';
    }
    $html .= '</div></div>';

    return $html;
}

/**
 * 渲染 [wi-lottery id="N"] 互动抽奖卡片
 */
function wi_shortcode_render_lottery($attrs, int $postCid = 0): string
{
    $lotteryId = isset($attrs['id']) ? intval($attrs['id']) : 0;
    if ($lotteryId <= 0) {
        return '';
    }
    if (function_exists('wi_van_page_has_lottery')) {
        wi_van_page_has_lottery(null, true);
    }

    $lottery = null;
    $participantCount = 0;
    $winners = [];

    try {
        $db = \Typecho\Db::get();
        $lottery = $db->fetchRow(
            $db->select()
                ->from('table.wi_lotteries')
                ->where('id = ?', $lotteryId)
                ->limit(1)
        );
        if (!is_array($lottery) || empty($lottery)) {
            return '';
        }

        $cntRow = $db->fetchRow(
            $db->select('COUNT(*) AS total')
                ->from('table.wi_lottery_participants')
                ->where('lottery_id = ?', $lotteryId)
        );
        $participantCount = $cntRow ? max(0, intval($cntRow['total'])) : 0;

        if ((string) ($lottery['status'] ?? '') === 'completed') {
            $winners = $db->fetchAll(
                $db->select('user_name', 'uid', 'participation_type')
                    ->from('table.wi_lottery_participants')
                    ->where('lottery_id = ?', $lotteryId)
                    ->where('is_winner = ?', 1)
                    ->order('id', \Typecho\Db::SORT_ASC)
                    ->limit(50)
            ) ?: [];
        }
    } catch (\Throwable $e) {
        // 表尚未安装时静默降级，绝不报错
        return '';
    }

    $title = trim((string) ($lottery['title'] ?? '互动抽奖活动'));
    $desc = trim((string) ($lottery['description'] ?? ''));
    $prizeName = trim((string) ($lottery['prize_name'] ?? '神秘奖品'));
    $prizeCount = max(1, intval($lottery['prize_count'] ?? 1));
    $mode = (string) ($lottery['participate_mode'] ?? 'both');
    if (!in_array($mode, ['comment', 'like', 'both'], true)) {
        $mode = 'both';
    }
    $endTime = intval($lottery['end_time'] ?? 0);
    $status = (string) ($lottery['status'] ?? 'active');
    $isExpired = ($endTime > 0 && $endTime < time());
    $isActive = ($status === 'active' && !$isExpired);

    $statusLabel = '进行中';
    $statusClass = 'is-active';
    if ($status === 'completed') {
        $statusLabel = '已开奖';
        $statusClass = 'is-completed';
    } elseif ($status === 'cancelled') {
        $statusLabel = '已取消';
        $statusClass = 'is-cancelled';
    } elseif ($isExpired) {
        $statusLabel = '已截止';
        $statusClass = 'is-expired';
    }

    $modeLabelMap = [
        'comment' => '发表评论即可参与',
        'like'    => '点击下方按钮点赞参与',
        'both'    => '发表评论或点击点赞均可参与',
    ];
    $modeHint = $modeLabelMap[$mode] ?? $modeLabelMap['both'];
    $joinEndpoint = wi_url('action/wiadmin?do=lottery-join');

    $html = '<div class="van-lottery-card ' . wi_esc($statusClass) . '" data-lottery-card="' . $lotteryId . '">';
    $html .= '<div class="van-lottery-head">';
    $html .= '<div class="van-lottery-title-wrap">' . wi_icon('gift', 'van-lottery-icon') . '<h4 class="van-lottery-title">' . wi_esc($title) . '</h4></div>';
    $html .= '<span class="van-lottery-badge ' . wi_esc($statusClass) . '">' . wi_esc($statusLabel) . '</span>';
    $html .= '</div>';

    if ($desc !== '') {
        $html .= '<p class="van-lottery-desc">' . nl2br(wi_esc($desc)) . '</p>';
    }

    $html .= '<div class="van-lottery-meta">';
    $html .= '<div class="van-lottery-meta-item"><span>奖品</span><strong>' . wi_esc($prizeName) . ' × ' . $prizeCount . '</strong></div>';
    $html .= '<div class="van-lottery-meta-item"><span>当前参与</span><strong data-lottery-count="' . $lotteryId . '">' . $participantCount . ' 人次</strong></div>';
    $html .= '<div class="van-lottery-meta-item"><span>截止时间</span><strong>' . ($endTime > 0 ? wi_esc(date('Y-m-d H:i', $endTime)) : '长期有效') . '</strong></div>';
    $html .= '</div>';

    $html .= '<div class="van-lottery-foot">';
    $html .= '<span class="van-lottery-rule">' . wi_icon('info') . wi_esc($modeHint) . '</span>';
    $html .= '<div class="van-lottery-actions">';
    if ($isActive && ($mode === 'like' || $mode === 'both')) {
        $html .= '<button type="button" class="btn btn-primary btn-sm wi-lottery-like-btn" data-lottery-id="' . $lotteryId . '" data-endpoint="' . wi_esc($joinEndpoint) . '">'
            . wi_icon('thumbs-up') . '<span>点赞参与抽奖</span></button>';
    }
    if ($isActive && ($mode === 'comment' || $mode === 'both')) {
        $html .= '<a class="btn btn-ghost btn-sm" href="#comments">' . wi_icon('comment') . '<span>去评论参与</span></a>';
    }
    $html .= '</div>';
    $html .= '</div>';

    if ($status === 'completed') {
        $html .= '<div class="van-lottery-winners">';
        $html .= '<div class="van-lottery-winners-head">' . wi_icon('award') . '<span>中奖名单</span></div>';
        if (!empty($winners)) {
            $html .= '<div class="van-lottery-winners-list">';
            foreach ($winners as $w) {
                $wName = trim((string) ($w['user_name'] ?? ''));
                if ($wName === '') {
                    $wName = '幸运读者';
                }
                $html .= '<span class="van-lottery-winner-chip">' . wi_esc($wName) . '</span>';
            }
            $html .= '</div>';
        } else {
            $html .= '<p class="van-lottery-empty">本次活动暂无中奖记录。</p>';
        }
        $html .= '</div>';
    }

    $html .= '</div>';
    return $html;
}

/**
 * 渲染 [wi-probe] 行内探针实时状态占位卡（由前端按需拉取 /action/wiadmin?do=probe-data）
 */
function wi_shortcode_render_probe($attrs)
{
    $node = isset($attrs['node']) ? trim($attrs['node']) : '';
    if ($node === '') {
        return '';
    }
    $label = isset($attrs['label']) && $attrs['label'] !== '' ? trim($attrs['label']) : $node;
    $endpoint = wi_url('action/wiadmin?do=probe-data');

    return '<div class="wi-probe-inline" data-probe-node="' . wi_esc($node) . '" data-probe-endpoint="' . wi_esc($endpoint) . '">'
        . '<div class="wi-probe-inline-left">'
        . '<span class="wi-probe-dot" aria-hidden="true"></span>'
        . wi_icon('activity', 'wi-probe-icon')
        . '<strong class="wi-probe-name">' . wi_esc($label) . '</strong>'
        . '</div>'
        . '<div class="wi-probe-inline-metrics">'
        . '<span class="wi-probe-status">检测节点状态中…</span>'
        . '</div>'
        . '</div>';
}

/**
 * 执行全部短代码解析与安全渲染（被 functions.php::wi_render_content 委派调用）
 *
 * @param mixed $archive Typecho Archive 对象或 HTML 字符串
 * @param bool  $echo    为 true 时直接输出，为 false 时返回 HTML 字符串
 * @return string
 */
/**
 * 解析 Bilibili BV 号与分 P 序号
 *
 * @return array{bvid:string,page:int}|null
 */
function wi_parse_bilibili_video($raw, $pageAttr = 1)
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return null;
    }
    if (!preg_match('/\b(BV[0-9A-Za-z]{10})\b/', $raw, $m)) {
        return null;
    }
    $bvid = $m[1];
    $page = max(1, intval($pageAttr));
    if ($page <= 1 && preg_match('/[?&]p=(\d+)/i', $raw, $pm)) {
        $page = max(1, intval($pm[1]));
    }
    return ['bvid' => $bvid, 'page' => $page];
}

/**
 * 解析网易云音乐链接或 ID（单曲 / 歌单 / 专辑）
 *
 * @return array{id:string,type:int,kind:string}|null
 */
function wi_parse_netease_music($raw, $kindHint = '')
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return null;
    }
    $kind = strtolower(trim((string) $kindHint));
    if (preg_match('/^\d{4,15}$/', $raw)) {
        $type = ($kind === 'playlist') ? 0 : (($kind === 'album') ? 1 : 2);
        return ['id' => $raw, 'type' => $type, 'kind' => $kind !== '' ? $kind : 'song'];
    }
    if (stripos($raw, 'music.163.com') !== false) {
        $type = 2;
        $resolvedKind = 'song';
        if (stripos($raw, 'playlist') !== false) {
            $type = 0;
            $resolvedKind = 'playlist';
        } elseif (stripos($raw, 'album') !== false) {
            $type = 1;
            $resolvedKind = 'album';
        }
        if (preg_match('/[?&]id=(\d{4,15})/', $raw, $m)) {
            return ['id' => $m[1], 'type' => $type, 'kind' => $resolvedKind];
        }
    }
    return null;
}

/**
 * 渲染 [wi-video] 视频播放器（支持 Bilibili 与原生视频文件，一键播放）
 */
function wi_shortcode_render_video($attrs)
{
    $src = isset($attrs['src']) ? trim($attrs['src']) : (isset($attrs['url']) ? trim($attrs['url']) : '');
    $bvidAttr = isset($attrs['bvid']) ? trim($attrs['bvid']) : '';
    $type = isset($attrs['type']) ? strtolower(trim($attrs['type'])) : '';
    $title = isset($attrs['title']) ? trim($attrs['title']) : '';
    $poster = isset($attrs['poster']) ? wi_shortcode_safe_url($attrs['poster']) : '';
    $page = isset($attrs['page']) ? intval($attrs['page']) : 1;

    $bili = wi_parse_bilibili_video($bvidAttr !== '' ? $bvidAttr : $src, $page);
    $isBili = ($type === 'bilibili') || ($type !== 'native' && $bili !== null);

    if ($isBili && $bili !== null) {
        $iframeUrl = 'https://player.bilibili.com/player.html?bvid=' . rawurlencode($bili['bvid'])
            . '&page=' . intval($bili['page'])
            . '&high_quality=1&danmaku=0&autoplay=0';
        $originUrl = 'https://www.bilibili.com/video/' . rawurlencode($bili['bvid']) . '/?p=' . intval($bili['page']);
        $label = $title !== '' ? $title : ('Bilibili 视频 ' . $bili['bvid']);

        $html = '<figure class="wi-media-card wi-video-card is-bilibili">';
        $html .= '<div class="wi-media-head">';
        $html .= '<span class="wi-media-badge is-bili">Bilibili</span>';
        $html .= '<span class="wi-media-title">' . wi_esc($label) . '</span>';
        $html .= '<a class="wi-media-ext" href="' . wi_esc($originUrl) . '" target="_blank" rel="noopener noreferrer">原站观看</a>';
        $html .= '</div>';
        $html .= '<div class="wi-video-ratio">';
        $html .= '<iframe src="' . wi_esc($iframeUrl) . '" title="' . wi_esc($label) . '" loading="lazy" allowfullscreen="true" referrerpolicy="no-referrer" allow="autoplay; fullscreen; picture-in-picture"></iframe>';
        $html .= '</div>';
        $html .= '</figure>';
        return $html;
    }

    $safeSrc = wi_shortcode_safe_url($src);
    if ($safeSrc === '') {
        return '';
    }
    $label = $title !== '' ? $title : '视频播放';
    $posterAttr = $poster !== '' ? ' poster="' . wi_esc($poster) . '"' : '';

    $html = '<figure class="wi-media-card wi-video-card is-native">';
    if ($title !== '') {
        $html .= '<div class="wi-media-head">';
        $html .= '<span class="wi-media-badge">视频</span>';
        $html .= '<span class="wi-media-title">' . wi_esc($title) . '</span>';
        $html .= '</div>';
    }
    $html .= '<div class="wi-video-ratio">';
    $html .= '<video controls playsinline loading="lazy" preload="metadata" width="1280" height="720"' . $posterAttr . ' aria-label="' . wi_esc($label) . '">';
    $html .= '<source src="' . wi_esc($safeSrc) . '">';
    $html .= '您的浏览器暂不支持内嵌视频播放，<a href="' . wi_esc($safeSrc) . '" target="_blank" rel="noopener">点击下载观看</a>。';
    $html .= '</video>';
    $html .= '</div>';
    $html .= '</figure>';
    return $html;
}

/**
 * 渲染 [wi-audio] 音频播放器（支持原生音频文件与网易云音乐）
 */
function wi_shortcode_render_audio($attrs)
{
    $src = isset($attrs['src']) ? trim($attrs['src']) : (isset($attrs['url']) ? trim($attrs['url']) : '');
    $idAttr = isset($attrs['id']) ? trim($attrs['id']) : '';
    $type = isset($attrs['type']) ? strtolower(trim($attrs['type'])) : '';
    $title = isset($attrs['title']) ? trim($attrs['title']) : '';
    $artist = isset($attrs['artist']) ? trim($attrs['artist']) : '';
    $loop = !empty($attrs['loop']) && $attrs['loop'] !== '0';

    $netease = wi_parse_netease_music($idAttr !== '' ? $idAttr : $src, $type);
    $isNetease = ($type === 'netease') || ($type !== 'native' && $netease !== null);

    if ($isNetease && $netease !== null) {
        $isPlaylist = ($netease['type'] === 0 || $netease['type'] === 1);
        $frameH = $isPlaylist ? 430 : 66;
        $outerH = $isPlaylist ? 450 : 86;
        $embedUrl = 'https://music.163.com/outchain/player?type=' . intval($netease['type'])
            . '&id=' . rawurlencode($netease['id'])
            . '&auto=0&height=' . $frameH;
        $originUrl = 'https://music.163.com/#/' . rawurlencode($netease['kind']) . '?id=' . rawurlencode($netease['id']);
        $label = $title !== '' ? $title : '网易云音乐播放器';

        $html = '<figure class="wi-media-card wi-audio-card is-netease">';
        $html .= '<div class="wi-media-head">';
        $html .= '<span class="wi-media-badge is-netease">网易云音乐</span>';
        $html .= '<span class="wi-media-title">' . wi_esc($label) . ($artist !== '' ? ' · ' . wi_esc($artist) : '') . '</span>';
        $html .= '<a class="wi-media-ext" href="' . wi_esc($originUrl) . '" target="_blank" rel="noopener noreferrer">原站收听</a>';
        $html .= '</div>';
        $html .= '<div class="wi-netease-wrap">';
        $html .= '<iframe src="' . wi_esc($embedUrl) . '" title="' . wi_esc($label) . '" width="100%" height="' . $outerH . '" frameborder="no" border="0" marginwidth="0" marginheight="0" loading="lazy" referrerpolicy="no-referrer" allow="autoplay; encrypted-media"></iframe>';
        $html .= '</div>';
        $html .= '</figure>';
        return $html;
    }

    $safeSrc = wi_shortcode_safe_url($src);
    if ($safeSrc === '') {
        return '';
    }
    $label = $title !== '' ? $title : '音频播放';
    $loopAttr = $loop ? ' loop' : '';

    $html = '<figure class="wi-media-card wi-audio-card is-native">';
    $html .= '<div class="wi-media-head">';
    $html .= '<span class="wi-media-badge is-audio">音频</span>';
    $html .= '<span class="wi-media-title">' . wi_esc($label) . ($artist !== '' ? ' · ' . wi_esc($artist) : '') . '</span>';
    $html .= '</div>';
    $html .= '<div class="wi-audio-native-wrap">';
    $html .= '<audio controls loading="lazy" preload="metadata"' . $loopAttr . ' src="' . wi_esc($safeSrc) . '" aria-label="' . wi_esc($label) . '">您的浏览器不支持音频播放。</audio>';
    $html .= '</div>';
    $html .= '</figure>';
    return $html;
}

/**
 * 读取并缓存本地 /usr/uploads/ 图片真实宽高（请求级静态 + APCu，用于注入缺失 width/height 消除正文滚屏 CLS）
 *
 * @return array{0:int,1:int}|null
 */
function wi_local_image_dimensions(string $src): ?array
{
    static $dimMemo = [];
    static $siteHost = null;

    $src = trim($src);
    if ($src === '') {
        return null;
    }
    $parts = @parse_url($src);
    $path = (is_array($parts) && isset($parts['path'])) ? (string) $parts['path'] : '';
    if ($path === '' || strpos($path, '/usr/uploads/') !== 0 || strpos($path, '..') !== false) {
        return null;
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
            return null;
        }
    }

    $diskPath = rtrim(__TYPECHO_ROOT_DIR__, '/\\') . rawurldecode($path);
    if (array_key_exists($diskPath, $dimMemo)) {
        return $dimMemo[$diskPath];
    }

    $apcuAvailable = function_exists('apcu_fetch') && function_exists('apcu_store');
    $apcuKey = 'wi_imgdim_' . md5($diskPath);
    if ($apcuAvailable) {
        $ok = false;
        $cached = @apcu_fetch($apcuKey, $ok);
        if ($ok) {
            $res = (is_array($cached) && count($cached) === 2) ? [intval($cached[0]), intval($cached[1])] : null;
            return $dimMemo[$diskPath] = $res;
        }
    }

    $res = null;
    if (is_file($diskPath)) {
        $info = @getimagesize($diskPath);
        if (is_array($info) && isset($info[0], $info[1]) && intval($info[0]) > 0 && intval($info[1]) > 0) {
            $res = [intval($info[0]), intval($info[1])];
        }
    }
    if ($apcuAvailable) {
        @apcu_store($apcuKey, $res !== null ? $res : 0, $res !== null ? 86400 : 300);
    }

    return $dimMemo[$diskPath] = $res;
}

/**
 * 为文章正文 <img> 安全注入 loading="lazy" / fetchpriority="high" / decoding="async" 及本地图片缺失的 width/height
 * 跳过已有同类属性的图片；$skipFirst=true 时首图注入 fetchpriority="high" decoding="async"（加速首屏 LCP 图）
 */
function wi_optimize_content_images($html, $skipFirst = true)
{
    $html = (string) $html;
    if ($html === '' || stripos($html, '<img') === false) {
        return $html;
    }
    $imgIndex = 0;
    return (string) preg_replace_callback(
        '/<img\b([^>]*?)(\/?)>/i',
        static function ($m) use (&$imgIndex, $skipFirst) {
            $imgIndex++;
            $attrs = $m[1];
            $closing = $m[2];
            $added = '';
            $isPriorityFirst = ($skipFirst && $imgIndex === 1);
            if ($isPriorityFirst) {
                if (!preg_match('/\bfetchpriority\s*=/i', $attrs)) {
                    $added .= ' fetchpriority="high"';
                }
            } elseif (!preg_match('/\bloading\s*=/i', $attrs)) {
                $added .= ' loading="lazy"';
            }
            if (!preg_match('/\bdecoding\s*=/i', $attrs)) {
                $added .= ' decoding="async"';
            }
            if (!preg_match('/\bwidth\s*=/i', $attrs) && !preg_match('/\bheight\s*=/i', $attrs)) {
                if (preg_match('/\bsrc\s*=\s*(["\'])([^"\']+)\1/i', $attrs, $sm)) {
                    $srcUrl = html_entity_decode($sm[2], ENT_QUOTES, 'UTF-8');
                    $dims = wi_local_image_dimensions($srcUrl);
                    if ($dims !== null) {
                        $added .= ' width="' . $dims[0] . '" height="' . $dims[1] . '"';
                    }
                }
            }
            if ($added === '') {
                return $m[0];
            }
            return '<img' . rtrim($attrs) . $added . ($closing !== '' ? ' /' : '') . '>';
        },
        $html
    );
}

function wi_shortcodes_render($archive, $echo = true, $skipFirstImgLazy = true)
{
    $html = '';
    $cid = 0;
    $permalink = '';

    if (is_string($archive)) {
        $html = $archive;
    } elseif (is_object($archive)) {
        try {
            $html = (string) $archive->content;
            $cid = isset($archive->cid) ? intval($archive->cid) : 0;
            $permalink = isset($archive->permalink) ? (string) $archive->permalink : '';
        } catch (\Throwable $e) {
            $html = '';
        }
    }

    if ($html === '') {
        if ($echo) {
            echo '';
        }
        return '';
    }

    $loggedIn = false;
    try {
        $loggedIn = (bool) \Widget\User::alloc()->hasLogin();
    } catch (\Throwable $e) {
        $loggedIn = false;
    }

    $loginUrl = wi_login_url($permalink);

    // 0. [rihide] / [ri-hide] / [wi-pay-hide] 付费查看隐藏短代码（软桥接 WiShop\Plugin::renderPayShortcode）
    if (stripos($html, '[rihide') !== false || stripos($html, '[ri-hide') !== false || stripos($html, '[wi-pay-hide') !== false) {
        $html = (string) preg_replace_callback(
            '/(?:<p>\s*)?\[(rihide|ri-hide|wi-pay-hide)\b[^\]]*\](?:\s*<\/p>)?(.*?)(?:<p>\s*)?\[\/\1\](?:\s*<\/p>)?/is',
            static function ($matches) use ($cid) {
                $inner = trim((string) $matches[2]);
                if (function_exists('wi_wishop_enabled') && wi_wishop_enabled()
                    && class_exists('\TypechoPlugin\WiShop\Plugin')
                    && method_exists('\TypechoPlugin\WiShop\Plugin', 'renderPayShortcode')) {
                    try {
                        $rendered = (string) \TypechoPlugin\WiShop\Plugin::renderPayShortcode($cid, $inner);
                        if ($rendered !== '') {
                            return $rendered;
                        }
                    } catch (\Throwable $e) {
                        // 异常时回退锁定提示，严防付费内容泄露
                    }
                }
                return '<div class="wi-hide-box is-locked is-pay-hide">'
                    . '<div class="wi-hide-head"><span class="wi-hide-head-title">' . wi_icon('lock') . '付费隐藏内容</span></div>'
                    . '<div class="wi-hide-body wi-hide-locked-row">'
                    . '<span class="wi-hide-tip">此处为付费查看内容，商城功能当前未开启，暂不支持解锁。</span>'
                    . '</div>'
                    . '</div>';
            },
            $html
        );
    }

    // 1. [ri-login-hide]...[/ri-login-hide]
    if (stripos($html, '[ri-login-hide') !== false) {
        $html = (string) preg_replace_callback(
            '/(?:<p>\s*)?\[ri-login-hide[^\]]*\](?:\s*<\/p>)?(.*?)(?:<p>\s*)?\[\/ri-login-hide\](?:\s*<\/p>)?/is',
            function ($matches) use ($loggedIn, $loginUrl) {
                $inner = trim($matches[1]);
                if ($loggedIn) {
                    return '<div class="wi-hide-box is-unlocked">'
                        . '<div class="wi-hide-head"><span class="wi-hide-head-title">' . wi_icon('unlock') . '已解锁 · 登录可见内容</span></div>'
                        . '<div class="wi-hide-body">' . $inner . '</div>'
                        . '</div>';
                }
                return '<div class="wi-hide-box is-locked">'
                    . '<div class="wi-hide-head"><span class="wi-hide-head-title">' . wi_icon('lock') . '隐藏内容 · 登录后查看</span></div>'
                    . '<div class="wi-hide-body wi-hide-locked-row">'
                    . '<span class="wi-hide-tip">此处包含站内隐藏内容，登录账号后即可立即解锁查看。</span>'
                    . '<a class="btn btn-primary btn-sm" href="' . wi_esc($loginUrl) . '" data-auth-open="login">' . wi_icon('login') . '立即登录</a>'
                    . '</div>'
                    . '</div>';
            },
            $html
        );
    }

    // 2. [ri-reply-hide]...[/ri-reply-hide]
    if (stripos($html, '[ri-reply-hide') !== false) {
        $canViewReply = $loggedIn || wi_has_commented($cid);
        $html = (string) preg_replace_callback(
            '/(?:<p>\s*)?\[ri-reply-hide[^\]]*\](?:\s*<\/p>)?(.*?)(?:<p>\s*)?\[\/ri-reply-hide\](?:\s*<\/p>)?/is',
            function ($matches) use ($canViewReply) {
                $inner = trim($matches[1]);
                if ($canViewReply) {
                    return '<div class="wi-hide-box is-unlocked">'
                        . '<div class="wi-hide-head"><span class="wi-hide-head-title">' . wi_icon('unlock') . '已解锁 · 评论可见内容</span></div>'
                        . '<div class="wi-hide-body">' . $inner . '</div>'
                        . '</div>';
                }
                return '<div class="wi-hide-box is-locked is-reply-hide">'
                    . '<div class="wi-hide-head"><span class="wi-hide-head-title">' . wi_icon('lock') . '隐藏内容 · 评论后查看</span></div>'
                    . '<div class="wi-hide-body wi-hide-locked-row">'
                    . '<span class="wi-hide-tip">发表评论并审核通过（或登录账号）即可查看此处隐藏内容。</span>'
                    . '<a class="btn btn-primary btn-sm" href="#comments">' . wi_icon('comment') . '去评论</a>'
                    . '</div>'
                    . '</div>';
            },
            $html
        );
    }

    // 3. [ri-alerts color="..."]...[/ri-alerts]
    if (stripos($html, '[ri-alerts') !== false) {
        $html = (string) preg_replace_callback(
            '/(?:<p>\s*)?\[ri-alerts([^\]]*)\](?:\s*<\/p>)?(.*?)(?:<p>\s*)?\[\/ri-alerts\](?:\s*<\/p>)?/is',
            function ($matches) {
                $attrs = wi_parse_shortcode_attrs($matches[1]);
                $allowed = ['primary', 'info', 'success', 'warning', 'danger'];
                $color = isset($attrs['color']) && in_array(strtolower($attrs['color']), $allowed, true)
                    ? strtolower($attrs['color'])
                    : 'info';
                return '<div class="wi-alert wi-alert-' . wi_esc($color) . '">' . trim($matches[2]) . '</div>';
            },
            $html
        );
    }

    // 4. [ri-buttons ...]...[/ri-buttons]
    if (stripos($html, '[ri-buttons') !== false) {
        $html = (string) preg_replace_callback(
            '/\[ri-buttons([^\]]*)\](.*?)\[\/ri-buttons\]/is',
            function ($matches) {
                $attrs = wi_parse_shortcode_attrs($matches[1]);
                $allowed = ['primary', 'info', 'success', 'warning', 'danger'];
                $color = isset($attrs['color']) && in_array(strtolower($attrs['color']), $allowed, true)
                    ? strtolower($attrs['color'])
                    : 'primary';
                $outline = !empty($attrs['outline']) && $attrs['outline'] !== '0';
                $blank = !empty($attrs['blank']) && $attrs['blank'] !== '0';
                $href = isset($attrs['href']) ? trim($attrs['href']) : '#';
                $safeHref = $href === '#' ? '#' : wi_shortcode_safe_url($href);
                if ($safeHref === '') {
                    $safeHref = '#';
                }
                $classes = 'wi-sc-btn wi-sc-btn-' . $color . ($outline ? ' is-outline' : '');
                $target = $blank ? ' target="_blank" rel="noopener noreferrer"' : '';
                $label = trim(strip_tags($matches[2]));
                if ($label === '') {
                    $label = '查看链接';
                }
                return '<a class="' . wi_esc($classes) . '" href="' . wi_esc($safeHref) . '"' . $target . '>'
                    . wi_esc($label)
                    . ($blank ? wi_icon('external-link') : '')
                    . '</a>';
            },
            $html
        );
    }

    // 5. [ri-accordions title="..."]...[/ri-accordions]
    if (stripos($html, '[ri-accordions') !== false) {
        $html = (string) preg_replace_callback(
            '/(?:<p>\s*)?\[ri-accordions([^\]]*)\](?:\s*<\/p>)?(.*?)(?:<p>\s*)?\[\/ri-accordions\](?:\s*<\/p>)?/is',
            function ($matches) {
                $attrs = wi_parse_shortcode_attrs($matches[1]);
                $title = isset($attrs['title']) && $attrs['title'] !== '' ? $attrs['title'] : '展开详情';
                return '<details class="wi-accordion">'
                    . '<summary class="wi-accordion-title">' . wi_esc($title) . '</summary>'
                    . '<div class="wi-accordion-body">' . trim($matches[2]) . '</div>'
                    . '</details>';
            },
            $html
        );
    }

    // 6. [wi-vps ...]...[/wi-vps] 及自闭合 [wi-vps ...]
    if (stripos($html, '[wi-vps') !== false) {
        $html = (string) preg_replace_callback(
            '/(?:<p>\s*)?\[wi-vps([^\]]*)\](?:\s*<\/p>)?(.*?)(?:<p>\s*)?\[\/wi-vps\](?:\s*<\/p>)?/is',
            function ($matches) {
                return wi_shortcode_render_vps(wi_parse_shortcode_attrs($matches[1]), $matches[2]);
            },
            $html
        );
        $html = (string) preg_replace_callback(
            '/(?:<p>\s*)?\[wi-vps([^\]]*?)\/?\](?:\s*<\/p>)?/is',
            function ($matches) {
                return wi_shortcode_render_vps(wi_parse_shortcode_attrs($matches[1]), '');
            },
            $html
        );
    }

    // 7. [wi-pros-cons pros="..." cons="..."]（兼容可选闭合标签）
    if (stripos($html, '[wi-pros-cons') !== false) {
        $html = (string) preg_replace_callback(
            '/(?:<p>\s*)?\[wi-pros-cons([^\]]*?)\/?\](?:\s*\[\/wi-pros-cons\])?(?:\s*<\/p>)?/is',
            function ($matches) {
                return wi_shortcode_render_pros_cons(wi_parse_shortcode_attrs($matches[1]));
            },
            $html
        );
    }

    // 8. [wi-cardlink title="..." url="..." desc="..." badge="直达"]
    if (stripos($html, '[wi-cardlink') !== false) {
        $html = (string) preg_replace_callback(
            '/(?:<p>\s*)?\[wi-cardlink([^\]]*)\](?:\s*<\/p>)?(.*?)(?:<p>\s*)?\[\/wi-cardlink\](?:\s*<\/p>)?/is',
            function ($matches) {
                return wi_shortcode_render_cardlink(wi_parse_shortcode_attrs($matches[1]), $matches[2]);
            },
            $html
        );
        $html = (string) preg_replace_callback(
            '/(?:<p>\s*)?\[wi-cardlink([^\]]*?)\/?\](?:\s*<\/p>)?/is',
            function ($matches) {
                return wi_shortcode_render_cardlink(wi_parse_shortcode_attrs($matches[1]), '');
            },
            $html
        );
    }

    // 9. [wi-coupon id="1"] 或 [wi-coupon code="..." desc="..." url="..."]
    if (stripos($html, '[wi-coupon') !== false) {
        $html = (string) preg_replace_callback(
            '/(?:<p>\s*)?\[wi-coupon([^\]]*)\](?:\s*<\/p>)?(.*?)(?:<p>\s*)?\[\/wi-coupon\](?:\s*<\/p>)?/is',
            function ($matches) {
                return wi_shortcode_render_coupon(wi_parse_shortcode_attrs($matches[1]), $matches[2]);
            },
            $html
        );
        $html = (string) preg_replace_callback(
            '/(?:<p>\s*)?\[wi-coupon([^\]]*?)\/?\](?:\s*<\/p>)?/is',
            function ($matches) {
                return wi_shortcode_render_coupon(wi_parse_shortcode_attrs($matches[1]), '');
            },
            $html
        );
    }

    // 10. [wi-probe node="..."]
    if (stripos($html, '[wi-probe') !== false) {
        $html = (string) preg_replace_callback(
            '/(?:<p>\s*)?\[wi-probe([^\]]*?)\/?\](?:\s*\[\/wi-probe\])?(?:\s*<\/p>)?/is',
            function ($matches) {
                return wi_shortcode_render_probe(wi_parse_shortcode_attrs($matches[1]));
            },
            $html
        );
    }

    // 11. [wi-video type="bilibili|native" src="..." page="1" title="..." poster="..."]
    if (stripos($html, '[wi-video') !== false) {
        $html = (string) preg_replace_callback(
            '/(?:<p>\s*)?\[wi-video([^\]]*?)\/?\](?:\s*\[\/wi-video\])?(?:\s*<\/p>)?/is',
            function ($matches) {
                return wi_shortcode_render_video(wi_parse_shortcode_attrs($matches[1]));
            },
            $html
        );
    }

    // 12. [wi-audio type="native|netease" src="..." title="..." artist="..." loop="0"]
    if (stripos($html, '[wi-audio') !== false) {
        $html = (string) preg_replace_callback(
            '/(?:<p>\s*)?\[wi-audio([^\]]*?)\/?\](?:\s*\[\/wi-audio\])?(?:\s*<\/p>)?/is',
            function ($matches) {
                return wi_shortcode_render_audio(wi_parse_shortcode_attrs($matches[1]));
            },
            $html
        );
    }

    // 13. [wi-lottery id="N"] 互动抽奖卡片
    if (stripos($html, '[wi-lottery') !== false) {
        $html = (string) preg_replace_callback(
            '/(?:<p>\s*)?\[wi-lottery([^\]]*?)\/?\](?:\s*\[\/wi-lottery\])?(?:\s*<\/p>)?/is',
            static function ($matches) use ($cid) {
                return wi_shortcode_render_lottery(wi_parse_shortcode_attrs($matches[1]), $cid);
            },
            $html
        );
    }

    // 14. 正文外链白名单安全中转重写（仅当 van_enhance.go_link_on 开启时生效）
    if (function_exists('wi_van_rewrite_external_links')) {
        $html = wi_van_rewrite_external_links($html);
    }

    $html = wi_optimize_content_images($html, (bool) $skipFirstImgLazy);

    if ($echo) {
        echo $html;
    }
    return $html;
}

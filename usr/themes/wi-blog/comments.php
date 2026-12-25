<?php
/**
 * WiBlog 评论区模板
 *
 * @package WiBlog
 */
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

if (!function_exists('wi_theme_options') && file_exists(__DIR__ . '/inc/theme-options.php')) {
    require_once __DIR__ . '/inc/theme-options.php';
}

// 响应全站评论总开关（enable_site_comments）
$siteCommentsEnabled = true;
if (function_exists('wi_theme_opt')) {
    $siteCommentsEnabled = (bool) wi_theme_opt('enable_site_comments', true);
} else {
    $adminClsCheck = function_exists('wi_admin_class') ? wi_admin_class() : null;
    if ($adminClsCheck && method_exists($adminClsCheck, 'themeOptions')) {
        try {
            $themeOpts = $adminClsCheck::themeOptions();
            if (is_array($themeOpts) && array_key_exists('enable_site_comments', $themeOpts)) {
                $siteCommentsEnabled = (bool) $themeOpts['enable_site_comments'];
            }
        } catch (\Throwable $e) {
            $siteCommentsEnabled = true;
        }
    }
}

if (!$siteCommentsEnabled) {
    ?>
    <section class="comments is-site-disabled" id="comments" aria-label="评论区已关闭">
        <p class="comments-closed"><?php echo wi_icon('lock'); ?><span>本站评论功能已关闭。</span></p>
    </section>
    <?php
    return;
}

if (!function_exists('wi_comment_avatar_initial')) {
    function wi_comment_avatar_initial($name)
    {
        $name = trim((string) $name);
        if ($name === '') {
            return '访';
        }
        if (function_exists('mb_substr') && function_exists('mb_strtoupper')) {
            return mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8');
        }
        return strtoupper(substr($name, 0, 1));
    }
}

if (!function_exists('threadedComments')) {
    function threadedComments($comments, $options)
    {
        $isAuthor = $comments->authorId && intval($comments->authorId) === intval($comments->ownerId);
        $commentClasses = ['comment-body'];
        if ($comments->levels > 0) {
            $commentClasses[] = 'comment-child';
        } else {
            $commentClasses[] = 'comment-parent';
        }
        if ($isAuthor) {
            $commentClasses[] = 'comment-by-author';
        }

        $authorLabel = trim((string) $comments->author);
        $colorIndex = abs(crc32($authorLabel !== '' ? $authorLabel : 'guest')) % 5;
        $initial = wi_comment_avatar_initial($authorLabel);
        ?>
        <li id="<?php $comments->theId(); ?>" class="<?php echo wi_esc(implode(' ', $commentClasses)); ?>">
            <div class="comment-item">
                <div class="comment-avatar">
                    <?php if ($isAuthor): ?>
                        <?php $authorAvatarUrl = (function_exists('wi_custom_site_icon') && wi_custom_site_icon() !== '') ? wi_custom_site_icon() : (wi_theme_image('assets/img/logo.png') . '?v=' . wi_asset_ver('assets/img/logo.webp')); ?>
                        <img class="comment-avatar-img" src="<?php echo wi_esc($authorAvatarUrl); ?>" alt="<?php echo wi_esc($authorLabel); ?>" width="36" height="36" loading="lazy">
                    <?php else: ?>
                        <span class="comment-avatar-monogram is-tone-<?php echo intval($colorIndex); ?>" aria-hidden="true"><?php echo wi_esc($initial); ?></span>
                    <?php endif; ?>
                </div>

                <div class="comment-main">
                    <div class="comment-meta-bar">
                        <div class="comment-author-wrap">
                            <cite class="comment-author-name"><?php $comments->author(); ?></cite>
                            <?php if ($isAuthor): ?>
                                <span class="comment-badge-author">作者</span>
                            <?php endif; ?>
                            <?php if ('approved' !== $comments->status): ?>
                                <span class="comment-status"><?php $options->commentStatus(); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="comment-meta-right">
                            <a class="comment-time" href="<?php $comments->permalink(); ?>">
                                <time datetime="<?php $comments->date('c'); ?>"><?php $comments->date('Y-m-d H:i'); ?></time>
                            </a>
                            <span class="comment-reply">
                                <?php $comments->reply('回复'); ?>
                            </span>
                        </div>
                    </div>

                    <div class="comment-content">
                        <?php $comments->content(); ?>
                    </div>
                </div>
            </div>

            <?php if ($comments->children): ?>
                <div class="comment-children">
                    <?php $comments->threadedComments($options); ?>
                </div>
            <?php endif; ?>
        </li>
        <?php
    }
}

$spamHoneypot = true;
$turnstileEnabled = false;
$turnstileSiteKey = '';
$isAdminUser = false;
try {
    $isAdminUser = $this->user->hasLogin() && $this->user->pass('administrator', true);
} catch (\Throwable $e) {
    $isAdminUser = false;
}

$adminClass = wi_admin_class();
if ($adminClass && method_exists($adminClass, 'setting')) {
    try {
        $spamOn = (string) $adminClass::setting('spam_enabled', '1') === '1';
        $hpOn = (string) $adminClass::setting('spam_honeypot', '1') === '1';
        $spamHoneypot = $spamOn && $hpOn;

        $tsOn = (string) $adminClass::setting('turnstile_enabled', '0') === '1';
        $tsKey = trim((string) $adminClass::setting('turnstile_site_key', ''));
        if ($spamOn && $tsOn && $tsKey !== '' && !$isAdminUser) {
            $turnstileEnabled = true;
            $turnstileSiteKey = $tsKey;
        }
    } catch (\Throwable $e) {
        $turnstileEnabled = false;
    }
}

$this->comments()->to($comments);
?>
<section class="comments" id="comments" aria-labelledby="commentsHeading">
    <div class="comments-head">
        <h2 class="comments-title" id="commentsHeading">
            <?php echo wi_icon('comment'); ?>
            <span><?php $this->commentsNum('暂无评论', '1 条评论', '%d 条评论'); ?></span>
        </h2>
        <span class="comments-tip">文明发言，理性交流</span>
    </div>

    <?php if ($comments->have()): ?>
        <div class="comment-list-wrap">
            <?php $comments->listComments([
                'before'        => '<ol class="comment-list">',
                'after'         => '</ol>',
                'replyWord'     => '回复',
                'commentStatus' => '等待审核',
            ]); ?>
        </div>

        <div class="comment-pagination"><?php $comments->pageNav('上一页', '下一页', 3, '…', [
            'wrapTag'      => 'nav',
            'wrapClass'    => 'pagination',
            'itemTag'      => 'span',
            'textTag'      => 'span',
            'currentClass' => 'page-item is-current',
            'prevClass'    => 'page-item is-prev',
            'nextClass'    => 'page-item is-next',
        ]); ?></div>
    <?php endif; ?>

    <?php if ($this->allow('comment')): ?>
        <div id="<?php $this->respondId(); ?>" class="respond">
            <div class="respond-head">
                <h3 id="response" class="respond-title">发表评论</h3>
                <div class="cancel-comment-reply">
                    <?php $comments->cancelReply('取消回复'); ?>
                </div>
            </div>

            <form method="post" action="<?php $this->commentUrl(); ?>" id="comment-form" class="comment-form" role="form">
                <?php if ($spamHoneypot): ?>
                    <div class="wi-hp-field" aria-hidden="true">
                        <label for="wiWebsiteHp">请留空此字段</label>
                        <input type="text" name="website_hp" id="wiWebsiteHp" value="" tabindex="-1" autocomplete="off">
                    </div>
                <?php endif; ?>

                <?php if ($this->user->hasLogin()): ?>
                    <div class="comment-login">
                        <span class="comment-login-user">
                            <?php echo wi_icon('user'); ?>
                            <span>已登录为</span>
                            <a href="<?php $this->options->profileUrl(); ?>"><?php echo wi_esc($this->user->screenName); ?></a>
                        </span>
                        <a class="comment-logout" href="<?php $this->options->logoutUrl(); ?>" title="退出登录">退出登录</a>
                    </div>
                <?php else: ?>
                    <div class="form-row form-row-meta">
                        <div class="form-field">
                            <label for="author" class="required">称呼</label>
                            <input type="text" name="author" id="author" value="<?php $this->remember('author'); ?>" placeholder="你的昵称" required>
                        </div>
                        <div class="form-field">
                            <label for="mail"<?php if ($this->options->commentsRequireMail): ?> class="required"<?php endif; ?>>邮箱</label>
                            <input type="email" name="mail" id="mail" value="<?php $this->remember('mail'); ?>" placeholder="you@example.com"<?php if ($this->options->commentsRequireMail): ?> required<?php endif; ?>>
                        </div>
                        <div class="form-field">
                            <label for="url"<?php if ($this->options->commentsRequireUrl): ?> class="required"<?php endif; ?>>网站</label>
                            <input type="url" name="url" id="url" value="<?php $this->remember('url'); ?>" placeholder="https://"<?php if ($this->options->commentsRequireUrl): ?> required<?php endif; ?>>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="form-row">
                    <div class="form-field">
                        <label for="textarea" class="required">评论内容</label>
                        <textarea rows="5" cols="50" name="text" id="textarea" placeholder="写下你的想法、补充或遇到的问题…" required><?php $this->remember('text'); ?></textarea>
                    </div>
                </div>

                <?php if ($turnstileEnabled): ?>
                    <div class="comment-turnstile">
                        <div class="cf-turnstile" data-sitekey="<?php echo wi_esc($turnstileSiteKey); ?>" data-theme="auto"></div>
                    </div>
                <?php endif; ?>

                <div class="form-actions">
                    <span class="form-note">邮箱仅用于回复通知，不会公开展示</span>
                    <button type="submit" class="btn btn-primary">提交评论</button>
                </div>
            </form>
        </div>

        <?php if ($turnstileEnabled): ?>
            <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
        <?php endif; ?>
    <?php else: ?>
        <p class="comments-closed"><?php echo wi_icon('lock'); ?><span>本文评论区已关闭。</span></p>
    <?php endif; ?>
</section>

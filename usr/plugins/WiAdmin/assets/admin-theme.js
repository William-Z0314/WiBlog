/**
 * WiBlog 全后台 UI 增强与品牌统一脚本（admin-theme.js）
 * - 统一替换前端可见 Typecho 品牌为 WiBlog（标题、登录页、页脚、概要页）
 * - 顶栏注入 WiBlog 品牌标识与 Light/Dark 明暗切换（与前台 wi-theme 同步）
 */
(function () {
    'use strict';

    var cfg = window.WiAdminThemeConfig || {};
    var siteTitle = cfg.siteTitle || 'WiBlog';
    var adminUrl = cfg.adminUrl || '/admin/';
    var siteUrl = cfg.siteUrl || '/';
    var logoUrl = cfg.logoUrl || '/usr/themes/wi-blog/assets/img/logo.svg';
    var isAdmin = !!cfg.isAdmin;

    // 1. 立即清洗页面标题中的 Powered by Typecho
    function cleanTitle() {
        if (document.title && /typecho/i.test(document.title)) {
            document.title = document.title
                .replace(/\s*[-–·|]\s*Powered by Typecho/gi, ' - WiBlog')
                .replace(/Typecho/gi, 'WiBlog');
        }
    }
    cleanTitle();

    // 2. 明暗主题同步（对齐 Modern Web Guidance 与前台 wi-theme）
    var mqDark = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

    function applyScheme(stored) {
        var meta = document.querySelector('meta[name="color-scheme"]');
        var isDark = stored === 'dark' || (!stored && mqDark && mqDark.matches);
        document.documentElement.setAttribute('data-theme', isDark ? 'dark' : 'light');
        if (meta) {
            meta.content = stored || 'light dark';
        }
    }

    function toggleScheme() {
        var currentDark = document.documentElement.getAttribute('data-theme') === 'dark';
        var target = currentDark ? 'light' : 'dark';
        var systemDark = mqDark ? mqDark.matches : false;
        var matchesSystem = (target === 'dark') === systemDark;
        try {
            if (matchesSystem) {
                localStorage.removeItem('wi-theme');
                applyScheme(null);
            } else {
                localStorage.setItem('wi-theme', target);
                applyScheme(target);
            }
        } catch (e) {
            applyScheme(target);
        }
    }

    window.addEventListener('storage', function (e) {
        if (e.key === 'wi-theme') {
            applyScheme(e.newValue);
        }
    });

    function init() {
        cleanTitle();

        // 3. 顶栏注入 WiBlog 品牌徽标与明暗模式开关
        var navMenu = document.querySelector('.typecho-head-nav > nav > menu');
        if (navMenu && !navMenu.querySelector('.wi-admin-brand')) {
            var brandLi = document.createElement('li');
            brandLi.className = 'wi-brand-item';
            var brandLink = document.createElement('a');
            brandLink.className = 'wi-admin-brand';
            brandLink.href = adminUrl;
            brandLink.innerHTML = ''
                + '<img src="' + logoUrl.replace(/"/g, '&quot;') + '" alt="WiBlog" width="24" height="24">'
                + '<span>WiBlog</span>'
                + '<span class="wi-admin-brand-tag">Admin</span>';
            brandLi.appendChild(brandLink);
            navMenu.insertBefore(brandLi, navMenu.firstChild);
        }

        // 在顶栏右侧增加明暗切换（新版写作台自带顶栏按钮时不重复注入）
        var operate = document.querySelector('.typecho-head-nav .operate');
        if (operate && !document.getElementById('wiStudioRoot') && !operate.querySelector('.wi-nav-theme-btn')) {
            var themeBtn = document.createElement('button');
            themeBtn.type = 'button';
            themeBtn.className = 'wi-nav-theme-btn';
            themeBtn.title = '切换浅色 / 暗黑模式';
            themeBtn.setAttribute('aria-label', '切换浅色或暗黑模式');
            themeBtn.innerHTML = ''
                + '<svg class="wi-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>'
                + '<svg class="wi-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>';
            themeBtn.addEventListener('click', toggleScheme);
            operate.insertBefore(themeBtn, operate.firstChild);
        }

        // 4. 登录 / 注册页替换 Typecho Logo 为 WiBlog 品牌头
        var loginTitle = document.querySelector('.typecho-login h1');
        if (loginTitle && !loginTitle.querySelector('.wi-login-brand')) {
            var isReg = /register\.php/i.test(window.location.pathname);
            var wrap = document.createElement('a');
            wrap.className = 'wi-login-brand';
            wrap.href = siteUrl;
            wrap.innerHTML = ''
                + '<img src="' + logoUrl.replace(/"/g, '&quot;') + '" alt="WiBlog" width="44" height="44">'
                + '<span class="wi-login-brand-name">WiBlog</span>'
                + '<span class="wi-login-brand-sub">' + (isReg ? '创建新账号 · ' : '管理控制台 · ') + siteTitle.replace(/</g, '&lt;') + '</span>';
            loginTitle.textContent = '';
            loginTitle.appendChild(wrap);
        }

        // 5. 页脚替换为 WiBlog（清除 Typecho 驱动字样与外链）
        var foot = document.querySelector('.typecho-foot');
        if (foot) {
            foot.innerHTML = ''
                + '<div class="wi-admin-foot-inner">'
                + '  <span class="wi-admin-foot-brand">WiBlog</span>'
                + '  <span>·</span>'
                + '  <span>' + siteTitle.replace(/</g, '&lt;') + ' 管理后台</span>'
                + '  <span>·</span>'
                + '  <a href="' + siteUrl.replace(/"/g, '&quot;') + '" target="_blank" rel="noopener">访问站点</a>'
                + '</div>';
        }

        // 6. 控制台首页（index.php）：将原「官方最新日志（Typecho）」替换为「WiBlog 快捷运维」
        var tcMsg = document.getElementById('typecho-message');
        if (tcMsg) {
            var sec = tcMsg.closest('section.latest-link');
            if (sec) {
                var h3 = sec.querySelector('h3');
                if (h3) h3.textContent = isAdmin ? 'WiBlog 快捷运维' : '快捷入口';
                var links = isAdmin ? [
                    ['写作', '新版文章写作台', adminUrl + 'extending.php?panel=WiAdmin%2Fpanels%2Fwrite-post.php'],
                    ['总览', '运营中心数据总览', adminUrl + 'extending.php?panel=WiAdmin%2Fpanels%2Fdashboard.php'],
                    ['导航', '顶部与页脚菜单管理', adminUrl + 'extending.php?panel=WiAdmin%2Fpanels%2Fmenus.php'],
                    ['弹窗', '全站公告与弹窗管理', adminUrl + 'extending.php?panel=WiAdmin%2Fpanels%2Fpopups.php'],
                    ['优惠', '优惠码与返利统计', adminUrl + 'extending.php?panel=WiAdmin%2Fpanels%2Fcoupons.php'],
                    ['友链', '友情链接审核与巡检', adminUrl + 'extending.php?panel=WiAdmin%2Fpanels%2Flinks.php'],
                    ['短链', '返利短链与点击统计', adminUrl + 'extending.php?panel=WiAdmin%2Fpanels%2Fshortlinks.php'],
                    ['专栏', '系列专栏内容编排', adminUrl + 'extending.php?panel=WiAdmin%2Fpanels%2Fseries.php'],
                    ['扩展', '反垃圾 / 通知 / SEO / AI', adminUrl + 'extending.php?panel=WiAdmin%2Fpanels%2Fintegrations.php'],
                    ['维护', '配置迁移与系统维护', adminUrl + 'extending.php?panel=WiAdmin%2Fpanels%2Fmaintenance.php']
                ] : [
                    ['首页', '返回博客前台', siteUrl],
                    ['资料', '更新个人资料设置', adminUrl + 'profile.php']
                ];
                var ul = document.createElement('ul');
                links.forEach(function (it) {
                    var li = document.createElement('li');
                    var sp = document.createElement('span');
                    sp.textContent = it[0];
                    var a = document.createElement('a');
                    a.href = it[2];
                    a.textContent = it[1];
                    li.appendChild(sp);
                    li.appendChild(a);
                    ul.appendChild(li);
                });
                tcMsg.id = 'wi-quick-ops';
                tcMsg.textContent = '';
                tcMsg.appendChild(ul);
            }
        }

        // 7. 兜底清理剩余非代码编辑区的可见 Typecho 文案与外链
        var pathName = window.location.pathname || '';
        var isContentTablePage = /manage-(posts|pages|comments)\.php/i.test(pathName);
        if (!/theme-editor\.php|write-post\.php|write-page\.php/i.test(pathName)) {
            var walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, null);
            var node;
            while ((node = walker.nextNode())) {
                var p = node.parentElement;
                if (!p || /^(SCRIPT|STYLE|TEXTAREA|INPUT|CODE|PRE)$/i.test(p.tagName)) continue;
                if (node.nodeValue && /typecho/i.test(node.nodeValue)) {
                    // 仅跳过文章/评论内容表中的用户原标题，主题/插件列表一并替换为 WiBlog
                    if ((isContentTablePage && p.closest('.typecho-list-table tbody')) || p.closest('.latest-link li a')) continue;
                    node.nodeValue = node.nodeValue.replace(/Typecho/gi, 'WiBlog');
                }
            }
        }

        // 清理后台指向 typecho.org 的外链（如帮助文档 / 默认插件作者链接）
        document.querySelectorAll('a[href*="typecho.org"]').forEach(function (a) {
            if (a.closest('.typecho-post-area') && /docs\.typecho\.org/i.test(a.getAttribute('href') || '')) {
                a.style.display = 'none';
                return;
            }
            a.setAttribute('href', siteUrl);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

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
    var logoUrl = cfg.logoUrl || '/usr/themes/wi-blog/assets/img/logo.webp';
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

        // 8. 基本设置页「网站 ICON」上传与实时预览增强
        initSiteIconField();

        // 9. 全后台统一系统级自定义下拉框（替换浏览器原生 <select> 弹窗）
        initWiSelects();
    }

    function initSiteIconField() {
        var input = document.querySelector('input[name="siteIcon"]');
        if (!input || input.dataset.wiIconEnhanced === '1') return;
        input.dataset.wiIconEnhanced = '1';

        var uploadUrl = cfg.siteIconUploadUrl || '';
        var defaultLogo = cfg.defaultLogoUrl || logoUrl;

        var widget = document.createElement('div');
        widget.className = 'wi-site-icon-widget';

        var previewWrap = document.createElement('div');
        previewWrap.className = 'wi-site-icon-preview';
        var previewImg = document.createElement('img');
        previewImg.width = 40;
        previewImg.height = 40;
        previewImg.alt = '网站 ICON 预览';
        previewImg.decoding = 'async';
        previewImg.addEventListener('error', function () {
            if (previewImg.dataset.fallbackApplied !== '1') {
                previewImg.dataset.fallbackApplied = '1';
                previewImg.src = defaultLogo;
            }
        });
        previewWrap.appendChild(previewImg);

        var controls = document.createElement('div');
        controls.className = 'wi-site-icon-controls';

        var parent = input.parentNode;
        if (!parent) return;
        parent.insertBefore(widget, input);
        widget.appendChild(previewWrap);
        widget.appendChild(controls);
        controls.appendChild(input);

        var actionsRow = document.createElement('div');
        actionsRow.className = 'wi-site-icon-actions';

        var fileInput = document.createElement('input');
        fileInput.type = 'file';
        fileInput.accept = 'image/png,image/jpeg,image/webp,image/gif';
        fileInput.className = 'wi-site-icon-file';
        fileInput.hidden = true;

        var uploadBtn = document.createElement('button');
        uploadBtn.type = 'button';
        uploadBtn.className = 'btn btn-s';
        uploadBtn.textContent = '上传图标 (自动转 WebP)';

        var resetBtn = document.createElement('button');
        resetBtn.type = 'button';
        resetBtn.className = 'btn btn-s wi-site-icon-reset';
        resetBtn.textContent = '恢复默认';

        var statusEl = document.createElement('span');
        statusEl.className = 'wi-site-icon-status';
        statusEl.setAttribute('aria-live', 'polite');

        if (uploadUrl) {
            actionsRow.appendChild(uploadBtn);
            actionsRow.appendChild(fileInput);
        }
        actionsRow.appendChild(resetBtn);
        actionsRow.appendChild(statusEl);
        controls.appendChild(actionsRow);

        function isSafePreviewUrl(val) {
            if (!val) return false;
            if (/^(?:javascript|vbscript|data):/i.test(val)) return false;
            return /^https?:\/\//i.test(val) || (val.charAt(0) === '/' && val.charAt(1) !== '/');
        }

        function updatePreview() {
            var val = (input.value || '').trim();
            previewImg.dataset.fallbackApplied = '0';
            if (isSafePreviewUrl(val)) {
                previewImg.src = val;
                resetBtn.disabled = false;
            } else {
                previewImg.src = defaultLogo;
                resetBtn.disabled = (val === '');
            }
        }

        function setStatus(text, tone) {
            statusEl.textContent = text || '';
            statusEl.className = 'wi-site-icon-status' + (tone ? (' is-' + tone) : '');
        }

        input.addEventListener('input', function () {
            updatePreview();
            if (statusEl.textContent) setStatus('', '');
        });

        resetBtn.addEventListener('click', function () {
            input.value = '';
            updatePreview();
            setStatus('已恢复默认图标，点击下方「保存设置」生效', 'muted');
        });

        uploadBtn.addEventListener('click', function () {
            if (!uploadUrl || uploadBtn.disabled) return;
            fileInput.value = '';
            fileInput.click();
        });

        fileInput.addEventListener('change', function () {
            var file = fileInput.files && fileInput.files[0];
            if (!file) return;
            if (file.size > 10 * 1024 * 1024) {
                setStatus('图片大小不能超过 10MB', 'error');
                return;
            }

            var fd = new FormData();
            fd.append('file', file, file.name || 'site-icon.png');

            uploadBtn.disabled = true;
            var origLabel = uploadBtn.textContent;
            uploadBtn.textContent = '上传压缩中…';
            setStatus('正在上传并压缩为 WebP…', 'muted');

            fetch(uploadUrl, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })
                .then(function (res) {
                    return res.json().catch(function () {
                        return { ok: false, message: '服务器返回异常（HTTP ' + res.status + '）' };
                    });
                })
                .then(function (data) {
                    if (data && data.ok && data.url) {
                        input.value = data.url;
                        updatePreview();
                        var kb = data.size ? (data.size / 1024).toFixed(1) : '0.0';
                        setStatus('已压缩为 WebP · ' + kb + ' KB，点击下方「保存设置」生效', 'success');
                    } else {
                        setStatus((data && data.message) || '上传失败，请重试', 'error');
                    }
                })
                .catch(function () {
                    setStatus('网络请求失败，请稍后重试', 'error');
                })
                .finally(function () {
                    uploadBtn.disabled = false;
                    uploadBtn.textContent = origLabel;
                    fileInput.value = '';
                });
        });

        updatePreview();
    }

    /* ------------------------------------------------------------------
     * WiSelect: 全后台统一自定义下拉框引擎
     * - 覆盖所有原生单选 <select>（含动态插入、弹窗/<dialog>、overflow 容器）
     * - 支持 popover="manual" Top Layer + position:fixed 降级
     * - 完整保留原生表单提交、jQuery/原生 change 监听、程序化 .value 同步与键盘导航
     * ------------------------------------------------------------------ */
    var wiSelectInstances = [];
    var activeWiSelect = null;
    var wiSelectUid = 0;
    var wiSelectGlobalBound = false;
    var wiSelectMutationScheduled = false;

    var protoValueDesc = typeof HTMLSelectElement !== 'undefined'
        ? Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value')
        : null;
    var protoIndexDesc = typeof HTMLSelectElement !== 'undefined'
        ? Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'selectedIndex')
        : null;

    var CARET_SVG = '<svg class="wi-cs-caret" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>';
    var CHECK_SVG = '<svg class="wi-cs-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>';

    function shouldEnhanceSelect(select) {
        if (!select || select.tagName !== 'SELECT') return false;
        if (select._wiSelect) return false;
        if (select.multiple) return false;
        if (select.size && select.size > 1) return false;
        if (select.getAttribute('data-wi-select') === 'native') return false;
        return true;
    }

    function detectSelectClasses(select) {
        var classes = ['wi-cs'];
        var isInline = !!(
            select.closest('.typecho-list-operate, .wi-filter-form, .wi-inline-form, .dropdown-menu, #custom-field .field-name')
            || (select.closest('.typecho-option') && select.parentElement && select.parentElement.tagName === 'SPAN')
        );
        var isBlock = !isInline && !!(
            select.classList.contains('wi-select')
            || select.classList.contains('w-100')
            || select.closest('.wi-form, .wi-field, .wsb-field, .wi-ed-field, .wi-dlg-field, .wi-mb-detail, .wsb-stat-item-row, .wi-extra-top, .typecho-post-option')
        );
        var isSmall = !!(
            select.classList.contains('wi-input-sm')
            || select.closest('.typecho-list-operate, .dropdown-menu, .wi-inline-form, .wsb-stat-item-row, #custom-field, .wi-extra-top')
            || (select.closest('.typecho-option') && select.parentElement && select.parentElement.tagName === 'SPAN')
        );

        if (isInline) {
            classes.push('wi-cs--inline');
        } else if (isBlock) {
            classes.push('wi-cs--block');
        } else {
            classes.push('wi-cs--auto');
        }
        if (isSmall) {
            classes.push('wi-cs--sm');
        }
        return classes.join(' ');
    }

    function supportsPopoverApi(el) {
        return !!(el && 'popover' in HTMLElement.prototype && typeof el.showPopover === 'function');
    }

    function focusSafe(el) {
        if (!el || !el.isConnected || el.disabled) return;
        try {
            el.focus({ preventScroll: true });
        } catch (e) {
            try { el.focus(); } catch (e2) {}
        }
    }

    function scheduleMicrotask(fn) {
        if (typeof Promise !== 'undefined' && typeof Promise.resolve === 'function') {
            Promise.resolve().then(fn);
        } else {
            setTimeout(fn, 0);
        }
    }

    function cleanupOrphanedSelects() {
        for (var i = wiSelectInstances.length - 1; i >= 0; i--) {
            var inst = wiSelectInstances[i];
            if (!inst.select.isConnected || !inst.wrapper.isConnected) {
                inst.destroy();
                wiSelectInstances.splice(i, 1);
            }
        }
    }

    function closeAllWiSelects(restoreFocus) {
        if (activeWiSelect) {
            activeWiSelect.close(!!restoreFocus);
        }
    }

    function enhanceSelect(select) {
        if (!shouldEnhanceSelect(select) || !select.parentNode) return null;

        wiSelectUid += 1;
        var menuId = 'wi-cs-menu-' + wiSelectUid;

        var wrapper = document.createElement('span');
        wrapper.className = detectSelectClasses(select);

        var trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'wi-cs-trigger';
        trigger.setAttribute('role', 'combobox');
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        trigger.setAttribute('aria-controls', menuId);

        var labelSpan = document.createElement('span');
        labelSpan.className = 'wi-cs-label';
        trigger.appendChild(labelSpan);
        trigger.insertAdjacentHTML('beforeend', CARET_SVG);

        var menu = document.createElement('div');
        menu.id = menuId;
        menu.className = 'wi-cs-menu';
        menu.setAttribute('role', 'listbox');
        menu.tabIndex = -1;
        var usePopover = supportsPopoverApi(menu);
        if (usePopover) {
            menu.setAttribute('popover', 'manual');
        }

        // 将原生 select 移入 wrapper 并视觉隐藏（保留 DOM、表单提交、校验与监听）
        select.parentNode.insertBefore(wrapper, select);
        wrapper.appendChild(select);
        wrapper.appendChild(trigger);

        select.classList.add('wi-cs-native');
        select.setAttribute('tabindex', '-1');
        select.setAttribute('aria-hidden', 'true');

        var activeOptIdx = -1;
        var isOpen = false;
        var typeBuf = '';
        var typeTimer = null;
        var rafPos = 0;

        var inst = {
            select: select,
            wrapper: wrapper,
            trigger: trigger,
            menu: menu,
            sync: syncDisplay,
            open: openMenu,
            close: closeMenu,
            toggle: toggleMenu,
            destroy: destroyInstance
        };

        function getPortalHost() {
            var dlg = select.closest('dialog');
            return dlg || document.body;
        }

        function mountMenu() {
            var host = getPortalHost();
            if (menu.parentNode !== host) {
                host.appendChild(menu);
            }
        }

        function syncDisplay() {
            var idx = select.selectedIndex;
            var opt = (idx >= 0 && select.options[idx]) ? select.options[idx] : select.options[0];
            var text = opt ? (opt.textContent || '').trim() : '';
            labelSpan.textContent = text;
            trigger.title = text;

            var disabled = !!select.disabled;
            trigger.disabled = disabled;
            wrapper.classList.toggle('is-disabled', disabled);

            var ariaLabel = select.getAttribute('aria-label');
            if (ariaLabel) {
                trigger.setAttribute('aria-label', ariaLabel);
            }
        }

        function getSelectableItems() {
            return Array.prototype.slice.call(menu.querySelectorAll('.wi-cs-option:not(.is-disabled)'));
        }

        function setHighlighted(optIndex, shouldScroll) {
            activeOptIdx = optIndex;
            var items = menu.querySelectorAll('.wi-cs-option');
            var targetEl = null;
            for (var i = 0; i < items.length; i++) {
                var itemIdx = parseInt(items[i].getAttribute('data-index'), 10);
                var match = itemIdx === optIndex;
                items[i].classList.toggle('is-active', match);
                if (match) {
                    targetEl = items[i];
                }
            }
            if (targetEl && shouldScroll && typeof targetEl.scrollIntoView === 'function') {
                targetEl.scrollIntoView({ block: 'nearest' });
            }
        }

        function renderOptionNode(opt) {
            if (opt.hidden) return null;
            var optIdx = opt.index;
            var item = document.createElement('div');
            item.className = 'wi-cs-option';
            item.setAttribute('role', 'option');
            item.setAttribute('data-index', String(optIdx));

            var selected = optIdx === select.selectedIndex;
            var disabled = !!opt.disabled;
            item.setAttribute('aria-selected', selected ? 'true' : 'false');
            if (selected) item.classList.add('is-selected');
            if (disabled) {
                item.classList.add('is-disabled');
                item.setAttribute('aria-disabled', 'true');
            }

            var txt = document.createElement('span');
            txt.className = 'wi-cs-opt-text';
            txt.textContent = (opt.textContent || '').trim();
            item.appendChild(txt);
            item.insertAdjacentHTML('beforeend', CHECK_SVG);

            item.addEventListener('mouseenter', function () {
                if (!disabled) {
                    setHighlighted(optIdx, false);
                }
            });
            item.addEventListener('mousedown', function (e) {
                e.preventDefault();
                e.stopPropagation();
            });
            item.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (!disabled) {
                    commitSelection(optIdx);
                }
            });
            return item;
        }

        function buildOptions() {
            menu.textContent = '';
            var children = select.children;
            for (var i = 0; i < children.length; i++) {
                var child = children[i];
                if (child.tagName === 'OPTGROUP') {
                    if (child.hidden) continue;
                    var groupDisabled = !!child.disabled;
                    var groupItems = [];
                    var opts = child.children;
                    for (var j = 0; j < opts.length; j++) {
                        if (opts[j].tagName !== 'OPTION' || opts[j].hidden) continue;
                        var node = renderOptionNode(opts[j]);
                        if (node) {
                            if (groupDisabled) {
                                node.classList.add('is-disabled');
                                node.setAttribute('aria-disabled', 'true');
                            }
                            groupItems.push(node);
                        }
                    }
                    if (groupItems.length > 0) {
                        var grp = document.createElement('div');
                        grp.className = 'wi-cs-group-label';
                        grp.textContent = child.label || '';
                        menu.appendChild(grp);
                        groupItems.forEach(function (n) { menu.appendChild(n); });
                    }
                } else if (child.tagName === 'OPTION') {
                    var optNode = renderOptionNode(child);
                    if (optNode) menu.appendChild(optNode);
                }
            }
        }

        function positionMenu() {
            if (!isOpen) return;
            var rect = trigger.getBoundingClientRect();
            if (rect.width === 0 && rect.height === 0) {
                closeMenu(false);
                return;
            }
            var vw = window.innerWidth;
            var vh = window.innerHeight;
            var margin = 8;
            var gap = 4;

            var minW = Math.max(rect.width, 136);
            var maxW = Math.min(vw - margin * 2, Math.max(rect.width, 360));
            menu.style.minWidth = Math.round(minW) + 'px';
            menu.style.maxWidth = Math.round(maxW) + 'px';
            menu.style.maxHeight = '280px';

            var spaceBelow = vh - rect.bottom - margin - gap;
            var spaceAbove = rect.top - margin - gap;
            var naturalH = Math.min(menu.scrollHeight || 220, 280);

            var openAbove = spaceBelow < Math.min(naturalH, 160) && spaceAbove > spaceBelow;
            var maxH = Math.max(110, Math.min(280, openAbove ? spaceAbove : spaceBelow));
            menu.style.maxHeight = Math.round(maxH) + 'px';

            var finalH = Math.min(menu.scrollHeight || naturalH, maxH);
            var top = openAbove ? Math.max(margin, rect.top - gap - finalH) : (rect.bottom + gap);
            var menuW = Math.max(menu.offsetWidth || minW, minW);
            var left = rect.left;
            if (left + menuW > vw - margin) {
                left = Math.max(margin, vw - margin - menuW);
            }
            if (left < margin) {
                left = margin;
            }

            menu.setAttribute('data-placement', openAbove ? 'top' : 'bottom');
            menu.style.top = Math.round(top) + 'px';
            menu.style.left = Math.round(left) + 'px';
        }

        function scheduleReposition() {
            if (!isOpen || rafPos) return;
            rafPos = window.requestAnimationFrame(function () {
                rafPos = 0;
                if (!isOpen) return;
                var rect = trigger.getBoundingClientRect();
                if (rect.bottom < 0 || rect.top > window.innerHeight) {
                    closeMenu(false);
                    return;
                }
                positionMenu();
            });
        }

        function openMenu() {
            if (select.disabled) return;
            if (isOpen) return;
            if (activeWiSelect && activeWiSelect !== inst) {
                activeWiSelect.close(false);
            }

            buildOptions();
            mountMenu();

            isOpen = true;
            activeWiSelect = inst;
            wrapper.classList.add('is-open');
            trigger.setAttribute('aria-expanded', 'true');

            if (usePopover) {
                try {
                    menu.showPopover();
                } catch (e) {
                    // 某些特殊上下文中回退为普通 fixed 显隐
                }
            }
            menu.classList.add('is-open');
            positionMenu();
            focusSafe(trigger);

            var selIdx = select.selectedIndex;
            if (selIdx >= 0 && select.options[selIdx] && !select.options[selIdx].disabled && !select.options[selIdx].hidden) {
                setHighlighted(selIdx, true);
            } else {
                var first = getSelectableItems()[0];
                if (first) {
                    setHighlighted(parseInt(first.getAttribute('data-index'), 10), true);
                }
            }
        }

        function closeMenu(restoreFocus) {
            if (!isOpen) return;
            isOpen = false;
            if (activeWiSelect === inst) {
                activeWiSelect = null;
            }
            if (rafPos) {
                window.cancelAnimationFrame(rafPos);
                rafPos = 0;
            }
            wrapper.classList.remove('is-open');
            trigger.setAttribute('aria-expanded', 'false');
            menu.classList.remove('is-open');
            if (usePopover) {
                try {
                    menu.hidePopover();
                } catch (e) {}
            }
            if (restoreFocus && trigger.isConnected) {
                focusSafe(trigger);
            }
        }

        function toggleMenu() {
            if (isOpen) {
                closeMenu(true);
            } else {
                openMenu();
            }
        }

        function commitSelection(optIdx) {
            if (optIdx < 0 || optIdx >= select.options.length) return;
            var opt = select.options[optIdx];
            if (!opt || opt.disabled || opt.hidden) return;
            var changed = select.selectedIndex !== optIdx;

            if (protoIndexDesc && protoIndexDesc.set) {
                protoIndexDesc.set.call(select, optIdx);
            } else {
                select.selectedIndex = optIdx;
            }
            syncDisplay();
            closeMenu(true);

            if (changed) {
                select.dispatchEvent(new Event('input', { bubbles: true }));
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        function moveHighlight(delta) {
            var items = getSelectableItems();
            if (!items.length) return;
            var curPos = -1;
            for (var i = 0; i < items.length; i++) {
                if (parseInt(items[i].getAttribute('data-index'), 10) === activeOptIdx) {
                    curPos = i;
                    break;
                }
            }
            var nextPos;
            if (curPos === -1) {
                nextPos = delta > 0 ? 0 : items.length - 1;
            } else {
                nextPos = (curPos + delta + items.length) % items.length;
            }
            var nextIdx = parseInt(items[nextPos].getAttribute('data-index'), 10);
            setHighlighted(nextIdx, true);
        }

        function handleTypeahead(ch) {
            typeBuf += ch.toLowerCase();
            if (typeTimer) clearTimeout(typeTimer);
            typeTimer = setTimeout(function () { typeBuf = ''; }, 600);

            var opts = select.options;
            for (var i = 0; i < opts.length; i++) {
                var o = opts[i];
                if (o.disabled || o.hidden) continue;
                var text = (o.textContent || '').trim().toLowerCase();
                if (text.indexOf(typeBuf) === 0) {
                    if (isOpen) {
                        setHighlighted(i, true);
                    } else {
                        commitSelection(i);
                    }
                    break;
                }
            }
        }

        function handleKeydown(e) {
            if (select.disabled) return;
            var key = e.key;
            if (key === 'ArrowDown') {
                e.preventDefault();
                if (!isOpen) {
                    openMenu();
                } else {
                    moveHighlight(1);
                }
            } else if (key === 'ArrowUp') {
                e.preventDefault();
                if (!isOpen) {
                    openMenu();
                } else {
                    moveHighlight(-1);
                }
            } else if (key === 'Home' && isOpen) {
                e.preventDefault();
                var first = getSelectableItems()[0];
                if (first) setHighlighted(parseInt(first.getAttribute('data-index'), 10), true);
            } else if (key === 'End' && isOpen) {
                e.preventDefault();
                var all = getSelectableItems();
                if (all.length) setHighlighted(parseInt(all[all.length - 1].getAttribute('data-index'), 10), true);
            } else if (key === 'Enter' || key === ' ') {
                e.preventDefault();
                if (!isOpen) {
                    openMenu();
                } else if (activeOptIdx >= 0) {
                    commitSelection(activeOptIdx);
                } else {
                    closeMenu(true);
                }
            } else if (key === 'Escape' && isOpen) {
                e.preventDefault();
                e.stopPropagation();
                closeMenu(true);
            } else if (key === 'Tab' && isOpen) {
                closeMenu(false);
            } else if (key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
                handleTypeahead(key);
            }
        }

        // 拦截程序化 select.value / select.selectedIndex 赋值以实时同步按钮文案
        if (protoValueDesc && protoValueDesc.get && protoValueDesc.set) {
            try {
                Object.defineProperty(select, 'value', {
                    configurable: true,
                    get: function () { return protoValueDesc.get.call(this); },
                    set: function (val) {
                        protoValueDesc.set.call(this, val);
                        syncDisplay();
                    }
                });
            } catch (e) {}
        }
        if (protoIndexDesc && protoIndexDesc.get && protoIndexDesc.set) {
            try {
                Object.defineProperty(select, 'selectedIndex', {
                    configurable: true,
                    get: function () { return protoIndexDesc.get.call(this); },
                    set: function (idx) {
                        protoIndexDesc.set.call(this, idx);
                        syncDisplay();
                    }
                });
            } catch (e) {}
        }

        trigger.addEventListener('mousedown', function (e) {
            e.stopPropagation();
        });
        trigger.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            toggleMenu();
        });
        trigger.addEventListener('keydown', handleKeydown);
        menu.addEventListener('keydown', handleKeydown);
        menu.addEventListener('mousedown', function (e) {
            e.stopPropagation();
        });
        menu.addEventListener('click', function (e) {
            e.stopPropagation();
        });

        select.addEventListener('change', syncDisplay);
        select.addEventListener('focus', function () {
            if (trigger.isConnected && !trigger.disabled) {
                trigger.focus();
            }
        });

        // 表单重置时同步文案
        var parentForm = select.form;
        var onFormReset = function () {
            setTimeout(syncDisplay, 0);
        };
        if (parentForm) {
            parentForm.addEventListener('reset', onFormReset);
        }

        // 同步动态 disabled/option 变更
        var attrObserver = null;
        if (typeof MutationObserver !== 'undefined') {
            attrObserver = new MutationObserver(syncDisplay);
            attrObserver.observe(select, {
                attributes: true,
                attributeFilter: ['disabled'],
                childList: true,
                subtree: true
            });
        }

        function destroyInstance() {
            closeMenu(false);
            if (attrObserver) {
                attrObserver.disconnect();
                attrObserver = null;
            }
            if (parentForm) {
                parentForm.removeEventListener('reset', onFormReset);
            }
            if (menu.parentNode) {
                menu.parentNode.removeChild(menu);
            }
            delete select._wiSelect;
        }

        inst._reposition = scheduleReposition;
        select._wiSelect = inst;
        wiSelectInstances.push(inst);
        syncDisplay();
        return inst;
    }

    function enhanceAllSelects(root) {
        cleanupOrphanedSelects();
        var scope = root && root.querySelectorAll ? root : document;
        if (scope.tagName === 'SELECT') {
            enhanceSelect(scope);
            return;
        }
        var list = scope.querySelectorAll('select');
        for (var i = 0; i < list.length; i++) {
            enhanceSelect(list[i]);
        }
    }

    function bindGlobalSelectEvents() {
        if (wiSelectGlobalBound) return;
        wiSelectGlobalBound = true;

        // 点击外部关闭菜单（不干扰 manage-categories.php 的 .dropdown-menu）
        document.addEventListener('mousedown', function (e) {
            if (!activeWiSelect) return;
            var t = e.target;
            if (activeWiSelect.wrapper.contains(t) || activeWiSelect.menu.contains(t)) {
                return;
            }
            activeWiSelect.close(false);
        }, true);

        // <label for="selectId"> 点击转发到自定义 trigger
        document.addEventListener('click', function (e) {
            var lbl = e.target && e.target.closest ? e.target.closest('label[for]') : null;
            if (!lbl) return;
            var targetId = lbl.getAttribute('for');
            if (!targetId) return;
            var ctrl = document.getElementById(targetId);
            if (ctrl && ctrl._wiSelect) {
                e.preventDefault();
                e.stopPropagation();
                ctrl._wiSelect.trigger.focus();
                ctrl._wiSelect.toggle();
            }
        });

        window.addEventListener('resize', function () {
            if (activeWiSelect && activeWiSelect._reposition) {
                activeWiSelect._reposition();
            }
        }, { passive: true });

        window.addEventListener('scroll', function (e) {
            if (!activeWiSelect) return;
            if (e.target && activeWiSelect.menu.contains(e.target)) return;
            if (activeWiSelect._reposition) {
                activeWiSelect._reposition();
            }
        }, true);

        // 监听动态插入的 <select>（studio-builder / studio-editor 弹窗 / editor-enhance / custom-fields-js）
        if (typeof MutationObserver !== 'undefined' && document.body) {
            var bodyObserver = new MutationObserver(function (mutations) {
                var needsScan = false;
                for (var i = 0; i < mutations.length; i++) {
                    var m = mutations[i];
                    if (m.addedNodes.length || m.removedNodes.length) {
                        for (var a = 0; a < m.addedNodes.length; a++) {
                            var node = m.addedNodes[a];
                            if (node.nodeType === 1 && !node.classList.contains('wi-cs') && !node.classList.contains('wi-cs-menu')) {
                                if (node.tagName === 'SELECT' || (node.querySelector && node.querySelector('select'))) {
                                    needsScan = true;
                                    break;
                                }
                            }
                        }
                        if (!needsScan && m.removedNodes.length && wiSelectInstances.length) {
                            needsScan = true;
                        }
                    }
                    if (needsScan) break;
                }
                if (needsScan && !wiSelectMutationScheduled) {
                    wiSelectMutationScheduled = true;
                    scheduleMicrotask(function () {
                        wiSelectMutationScheduled = false;
                        enhanceAllSelects(document);
                    });
                }
            });
            bodyObserver.observe(document.body, { childList: true, subtree: true });
        }
    }

    function initWiSelects() {
        bindGlobalSelectEvents();
        enhanceAllSelects(document);
    }

    window.WiAdminSelect = {
        enhance: enhanceSelect,
        refresh: function (root) {
            enhanceAllSelects(root || document);
            wiSelectInstances.forEach(function (inst) { inst.sync(); });
        },
        closeAll: closeAllWiSelects
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

/**
 * WiBlog 主题交互脚本（V2.1）
 *
 * 原生 JavaScript，零第三方依赖。所有功能按需初始化，DOM 缺失时静默跳过。
 * 所有动态 DOM 写入均采用 createElement + textContent，不写入不可信 innerHTML。
 */
(function () {
    'use strict';

    const THEME_KEY = 'wi-theme';
    const config = window.WiBlogConfig || {};
    const ACTION_URL = typeof config.actionUrl === 'string' && config.actionUrl
        ? config.actionUrl
        : '/action/wiadmin';

    const reduceMotionQuery = typeof window.matchMedia === 'function'
        ? window.matchMedia('(prefers-reduced-motion: reduce)')
        : null;

    let closeNavFn = function () {};
    let closeSearchFn = function () {};
    let closeAuthFn = function () {};

    let scrollLockCount = 0;
    let previousBodyOverflow = '';

    function prefersReducedMotion() {
        return !!(reduceMotionQuery && reduceMotionQuery.matches);
    }

    function getScrollY() {
        return typeof window.pageYOffset === 'number'
            ? window.pageYOffset
            : (document.documentElement.scrollTop || document.body.scrollTop || 0);
    }

    function requestFrame(callback) {
        if (typeof window.requestAnimationFrame === 'function') {
            return window.requestAnimationFrame(callback);
        }
        return window.setTimeout(callback, 16);
    }

    function lockBodyScroll() {
        if (scrollLockCount === 0) {
            previousBodyOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
        }
        scrollLockCount += 1;
    }

    function unlockBodyScroll() {
        if (scrollLockCount <= 0) {
            return;
        }
        scrollLockCount -= 1;
        if (scrollLockCount === 0) {
            document.body.style.overflow = previousBodyOverflow;
        }
    }

    function focusSafe(el) {
        if (!el || typeof el.focus !== 'function' || !document.documentElement.contains(el)) {
            return;
        }
        try {
            el.focus({ preventScroll: true });
        } catch (err) {
            try {
                el.focus();
            } catch (err2) {
                // 忽略焦点异常
            }
        }
    }

    function scrollWindowTo(top) {
        const reduced = prefersReducedMotion();
        const root = document.documentElement;
        const previous = root ? root.style.scrollBehavior : '';

        if (reduced && root) {
            root.style.scrollBehavior = 'auto';
        }

        if (root && 'scrollBehavior' in root.style) {
            try {
                window.scrollTo({ top: Math.max(0, top), behavior: reduced ? 'auto' : 'smooth' });
            } catch (err) {
                window.scrollTo(0, Math.max(0, top));
            }
        } else {
            window.scrollTo(0, Math.max(0, top));
        }

        if (reduced && root) {
            root.style.scrollBehavior = previous;
        }
    }

    function buildActionUrl(doName, extraQuery) {
        const sep = ACTION_URL.indexOf('?') === -1 ? '?' : '&';
        let url = ACTION_URL + sep + 'do=' + encodeURIComponent(doName);
        if (extraQuery) {
            url += '&' + extraQuery;
        }
        return url;
    }

    /* -----------------------------------------------------------------
     * 1. 明暗主题切换与持久化（同步顶部与右侧悬浮按钮）
     * ----------------------------------------------------------------- */
    function initTheme() {
        const buttons = Array.from(document.querySelectorAll('[data-theme-toggle]'));
        const root = document.documentElement;

        function isDark() {
            return root.getAttribute('data-theme') === 'dark';
        }

        function syncButtons(dark) {
            const label = dark ? '切换到浅色模式' : '切换到暗黑模式';
            buttons.forEach(function (btn) {
                btn.setAttribute('aria-pressed', dark ? 'true' : 'false');
                btn.setAttribute('aria-label', label);
                btn.setAttribute('title', label);
            });
        }

        function applyTheme(dark, persist) {
            if (dark) {
                root.setAttribute('data-theme', 'dark');
            } else {
                root.removeAttribute('data-theme');
            }
            syncButtons(dark);
            if (persist) {
                try {
                    localStorage.setItem(THEME_KEY, dark ? 'dark' : 'light');
                } catch (err) {
                    // 忽略隐私模式存储异常
                }
            }
        }

        syncButtons(isDark());

        buttons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                applyTheme(!isDark(), true);
            });
        });

        if (typeof window.matchMedia === 'function') {
            const darkQuery = window.matchMedia('(prefers-color-scheme: dark)');
            const onSystemChange = function (event) {
                let saved = null;
                try {
                    saved = localStorage.getItem(THEME_KEY);
                } catch (err) {
                    saved = null;
                }
                if (!saved) {
                    applyTheme(!!event.matches, false);
                }
            };
            if (typeof darkQuery.addEventListener === 'function') {
                darkQuery.addEventListener('change', onSystemChange);
            } else if (typeof darkQuery.addListener === 'function') {
                darkQuery.addListener(onSystemChange);
            }
        }
    }

    /* -----------------------------------------------------------------
     * 2. 滚动联动：顶栏状态、阅读进度条、回到顶部
     * ----------------------------------------------------------------- */
    function initScroll() {
        const header = document.getElementById('siteHeader');
        const backTop = document.getElementById('backTop');
        const progress = document.getElementById('readProgress');

        if (!header && !backTop && !progress) {
            return;
        }

        const HIDE_OFFSET = 80;
        const DOWN_THRESHOLD = 10;
        const UP_THRESHOLD = 8;
        const hoverQuery = typeof window.matchMedia === 'function'
            ? window.matchMedia('(hover: hover)')
            : null;
        const searchOverlay = document.getElementById('searchOverlay');
        const userMenu = document.getElementById('headerUserMenu');

        let ticking = false;
        let metricsTicking = false;
        let lastY = Math.max(0, getScrollY());
        let accumulatedDelta = 0;
        let lastDir = 0;
        let cachedDocHeight = 0;
        let cachedViewportHeight = window.innerHeight || 0;
        let cachedMaxScroll = 1;

        function refreshMetrics() {
            cachedViewportHeight = window.innerHeight || document.documentElement.clientHeight || 0;
            cachedDocHeight = Math.max(
                document.documentElement.scrollHeight,
                document.body ? document.body.scrollHeight : 0
            );
            cachedMaxScroll = Math.max(1, cachedDocHeight - cachedViewportHeight);
        }

        function setHeaderHidden(hidden) {
            if (header) {
                header.classList.toggle('is-hidden', !!hidden);
            }
        }

        function isHeaderLockedVisible() {
            if (!header) {
                return true;
            }
            if (document.body && document.body.classList.contains('nav-open')) {
                return true;
            }
            if (searchOverlay && (searchOverlay.classList.contains('is-open') || searchOverlay.getAttribute('aria-hidden') === 'false')) {
                return true;
            }
            if (userMenu && userMenu.classList.contains('is-open')) {
                return true;
            }
            if (header.querySelector('.nav-item.has-dropdown.is-open')) {
                return true;
            }
            const activeEl = document.activeElement;
            if (activeEl && activeEl !== document.body && header.contains(activeEl)) {
                return true;
            }
            if (hoverQuery && hoverQuery.matches && typeof header.matches === 'function' && header.matches(':hover')) {
                return true;
            }
            return false;
        }

        function updateHeaderVisibility(rawY, docHeight, viewportHeight, syncOnly) {
            if (!header) {
                return;
            }

            // 忽略 macOS/iOS 顶部回弹
            if (rawY < 0) {
                lastY = 0;
                accumulatedDelta = 0;
                lastDir = 0;
                setHeaderHidden(false);
                return;
            }

            const y = Math.max(0, rawY);

            if (y <= HIDE_OFFSET || isHeaderLockedVisible()) {
                setHeaderHidden(false);
                lastY = y;
                accumulatedDelta = 0;
                lastDir = 0;
                return;
            }

            if (syncOnly) {
                lastY = y;
                accumulatedDelta = 0;
                lastDir = 0;
                return;
            }

            const prevY = lastY;
            const delta = y - prevY;
            lastY = y;

            // 忽略底部回弹
            const atBottom = docHeight > viewportHeight && (y + viewportHeight >= docHeight - 4);
            if (atBottom && (delta <= 0 || prevY + viewportHeight >= docHeight - 4)) {
                accumulatedDelta = 0;
                lastDir = 0;
                return;
            }

            if (delta === 0) {
                return;
            }

            const dir = delta > 0 ? 1 : -1;
            if (dir !== lastDir) {
                accumulatedDelta = 0;
                lastDir = dir;
            }
            accumulatedDelta += Math.abs(delta);

            if (dir === 1 && accumulatedDelta >= DOWN_THRESHOLD) {
                setHeaderHidden(true);
                accumulatedDelta = 0;
            } else if (dir === -1 && accumulatedDelta >= UP_THRESHOLD) {
                setHeaderHidden(false);
                accumulatedDelta = 0;
            }
        }

        function update(syncOnly) {
            ticking = false;
            const rawY = getScrollY();
            const y = Math.max(0, rawY);

            if (header) {
                header.classList.toggle('is-scrolled', y > 16);
                updateHeaderVisibility(rawY, cachedDocHeight, cachedViewportHeight, syncOnly === true);
            }
            if (backTop) {
                backTop.classList.toggle('is-visible', y > 360);
            }
            if (progress) {
                const ratio = Math.min(1, Math.max(0, y / cachedMaxScroll));
                progress.style.transform = 'scaleX(' + ratio.toFixed(4) + ')';
            }
        }

        function onScroll() {
            if (ticking) {
                return;
            }
            ticking = true;
            requestFrame(function () {
                update(false);
            });
        }

        function scheduleMetricsSync() {
            if (metricsTicking) {
                return;
            }
            metricsTicking = true;
            requestFrame(function () {
                metricsTicking = false;
                refreshMetrics();
                update(true);
            });
        }

        if (header) {
            header.addEventListener('focusin', function () {
                setHeaderHidden(false);
                accumulatedDelta = 0;
                lastDir = 0;
            });
        }

        refreshMetrics();
        window.addEventListener('scroll', onScroll, { passive: true });
        window.addEventListener('resize', scheduleMetricsSync, { passive: true });
        window.addEventListener('load', scheduleMetricsSync);
        if (typeof window.ResizeObserver === 'function' && document.documentElement) {
            const docResizeObserver = new window.ResizeObserver(scheduleMetricsSync);
            docResizeObserver.observe(document.documentElement);
        }
        update(true);

        if (backTop) {
            backTop.addEventListener('click', function () {
                scrollWindowTo(0);
            });
        }
    }

    /* -----------------------------------------------------------------
     * 3. 命令面板搜索浮层 + AJAX 实时联想（250ms 防抖 + 键盘导航）
     * ----------------------------------------------------------------- */
    function initSearch() {
        const overlay = document.getElementById('searchOverlay');
        if (!overlay) {
            return;
        }

        const toggle = document.getElementById('searchToggle');
        const closeButton = document.getElementById('searchClose');
        const input = overlay.querySelector('input[type="search"], input[name="s"], input[type="text"]');
        const suggestBox = document.getElementById('searchSuggest');
        const hotsBox = document.getElementById('searchHots');
        let lastFocused = null;
        let debounceTimer = null;
        let activeAbort = null;
        let activeIndex = -1;
        let suggestItems = [];

        function clearBox(box) {
            while (box && box.firstChild) {
                box.removeChild(box.firstChild);
            }
        }

        function setActiveIndex(nextIdx) {
            if (!suggestItems.length) {
                activeIndex = -1;
                return;
            }
            if (nextIdx < -1) {
                activeIndex = suggestItems.length - 1;
            } else if (nextIdx >= suggestItems.length) {
                activeIndex = -1;
            } else {
                activeIndex = nextIdx;
            }
            suggestItems.forEach(function (el, idx) {
                const match = idx === activeIndex;
                el.classList.toggle('is-active', match);
                if (match && typeof el.scrollIntoView === 'function') {
                    el.scrollIntoView({ block: 'nearest' });
                }
            });
        }

        function appendHighlightedText(container, text, query) {
            const raw = String(text || '');
            const q = String(query || '').trim();
            if (!q) {
                container.textContent = raw;
                return;
            }
            const lowerRaw = raw.toLowerCase();
            const lowerQ = q.toLowerCase();
            let pos = 0;
            let idx = lowerRaw.indexOf(lowerQ, pos);
            while (idx !== -1) {
                if (idx > pos) {
                    container.appendChild(document.createTextNode(raw.slice(pos, idx)));
                }
                const mark = document.createElement('mark');
                mark.textContent = raw.slice(idx, idx + q.length);
                container.appendChild(mark);
                pos = idx + q.length;
                idx = lowerRaw.indexOf(lowerQ, pos);
            }
            if (pos < raw.length) {
                container.appendChild(document.createTextNode(raw.slice(pos)));
            }
        }

        function resetSuggest() {
            if (debounceTimer !== null) {
                window.clearTimeout(debounceTimer);
                debounceTimer = null;
            }
            if (activeAbort) {
                activeAbort.abort();
                activeAbort = null;
            }
            suggestItems = [];
            activeIndex = -1;
            if (suggestBox) {
                clearBox(suggestBox);
                suggestBox.hidden = true;
            }
            if (hotsBox) {
                hotsBox.hidden = false;
            }
        }

        function renderSuggest(query, items) {
            if (!suggestBox) {
                return;
            }
            clearBox(suggestBox);
            suggestItems = [];
            activeIndex = -1;

            if (hotsBox) {
                hotsBox.hidden = true;
            }
            suggestBox.hidden = false;

            if (!items || !items.length) {
                const empty = document.createElement('div');
                empty.className = 'search-suggest-state';
                empty.textContent = '未找到与“' + query + '”直接相关的文章，按 Enter 执行全站搜索';
                suggestBox.appendChild(empty);
                return;
            }

            const frag = document.createDocumentFragment();
            items.forEach(function (item) {
                const a = document.createElement('a');
                a.className = 'search-suggest-item';
                a.href = item.url || '#';

                const top = document.createElement('div');
                top.className = 'search-suggest-top';

                const title = document.createElement('span');
                title.className = 'search-suggest-title';
                appendHighlightedText(title, item.title || '', query);
                top.appendChild(title);

                if (item.date) {
                    const date = document.createElement('span');
                    date.className = 'search-suggest-date';
                    date.textContent = item.date;
                    top.appendChild(date);
                }
                a.appendChild(top);

                if (item.excerpt) {
                    const ex = document.createElement('span');
                    ex.className = 'search-suggest-excerpt';
                    ex.textContent = item.excerpt;
                    a.appendChild(ex);
                }

                frag.appendChild(a);
                suggestItems.push(a);
            });
            suggestBox.appendChild(frag);
        }

        function fetchSuggest(query) {
            if (!suggestBox || typeof window.fetch !== 'function') {
                return;
            }
            if (activeAbort) {
                activeAbort.abort();
                activeAbort = null;
            }

            const controller = typeof window.AbortController === 'function' ? new AbortController() : null;
            activeAbort = controller;

            const url = buildActionUrl('search-suggest', 'q=' + encodeURIComponent(query) + '&limit=8&log=0');
            const opts = {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            };
            if (controller) {
                opts.signal = controller.signal;
            }

            window.fetch(url, opts)
                .then(function (resp) {
                    return resp.ok ? resp.json() : null;
                })
                .then(function (data) {
                    if (!data || !data.ok) {
                        return;
                    }
                    if (!input || input.value.trim() !== query) {
                        return;
                    }
                    renderSuggest(query, Array.isArray(data.items) ? data.items : []);
                })
                .catch(function () {
                    // 忽略中止或网络波动
                });
        }

        function openSearch() {
            if (overlay.classList.contains('is-open')) {
                focusSafe(input);
                return;
            }

            closeNavFn();
            closeAuthFn();
            lastFocused = document.activeElement;
            overlay.classList.add('is-open');
            overlay.setAttribute('aria-hidden', 'false');
            lockBodyScroll();
            if (toggle) {
                toggle.setAttribute('aria-expanded', 'true');
                toggle.setAttribute('aria-label', '关闭搜索');
            }
            requestFrame(function () {
                focusSafe(input);
            });
        }

        function closeSearch() {
            if (!overlay.classList.contains('is-open')) {
                return;
            }

            overlay.classList.remove('is-open');
            overlay.setAttribute('aria-hidden', 'true');
            unlockBodyScroll();
            if (toggle) {
                toggle.setAttribute('aria-expanded', 'false');
                toggle.setAttribute('aria-label', '打开搜索');
            }

            const target = lastFocused && lastFocused !== document.body ? lastFocused : toggle;
            lastFocused = null;
            focusSafe(target);
        }

        closeSearchFn = closeSearch;

        if (toggle) {
            toggle.setAttribute('aria-expanded', 'false');
            toggle.addEventListener('click', function () {
                if (overlay.classList.contains('is-open')) {
                    closeSearch();
                } else {
                    openSearch();
                }
            });
        }

        if (closeButton) {
            closeButton.addEventListener('click', closeSearch);
        }

        overlay.addEventListener('click', function (event) {
            if (event.target === overlay) {
                closeSearch();
            }
        });

        if (input && suggestBox) {
            input.addEventListener('input', function () {
                const q = (input.value || '').trim();
                if (debounceTimer !== null) {
                    window.clearTimeout(debounceTimer);
                    debounceTimer = null;
                }
                if (!q) {
                    resetSuggest();
                    return;
                }
                debounceTimer = window.setTimeout(function () {
                    fetchSuggest(q);
                }, 250);
            });

            input.addEventListener('keydown', function (event) {
                if (suggestBox.hidden || !suggestItems.length) {
                    return;
                }
                if (event.key === 'ArrowDown') {
                    event.preventDefault();
                    setActiveIndex(activeIndex + 1);
                } else if (event.key === 'ArrowUp') {
                    event.preventDefault();
                    setActiveIndex(activeIndex - 1);
                } else if (event.key === 'Enter' && activeIndex >= 0 && suggestItems[activeIndex]) {
                    event.preventDefault();
                    window.location.href = suggestItems[activeIndex].href;
                }
            });
        }

        document.addEventListener('keydown', function (event) {
            if ((event.metaKey || event.ctrlKey) && event.key && event.key.toLowerCase() === 'k') {
                const tag = document.activeElement ? document.activeElement.tagName : '';
                const editable = document.activeElement && document.activeElement.isContentEditable;
                if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || editable) {
                    return;
                }
                event.preventDefault();
                if (overlay.classList.contains('is-open')) {
                    closeSearch();
                } else {
                    openSearch();
                }
            }
        });
    }

    /* -----------------------------------------------------------------
     * 4. 移动端 3 级抽屉导航、多级下拉无障碍与用户菜单
     * ----------------------------------------------------------------- */
    function initNav() {
        const toggle = document.getElementById('navToggle');
        const header = document.getElementById('siteHeader');
        const nav = document.getElementById('mainNav');
        const body = document.body;

        // 顶栏已登录用户下拉
        const userMenu = document.getElementById('headerUserMenu');
        const userToggle = document.getElementById('headerUserToggle');
        if (userMenu && userToggle) {
            userToggle.addEventListener('click', function (event) {
                event.stopPropagation();
                const open = !userMenu.classList.contains('is-open');
                userMenu.classList.toggle('is-open', open);
                userToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
            document.addEventListener('click', function (event) {
                if (!userMenu.contains(event.target)) {
                    userMenu.classList.remove('is-open');
                    userToggle.setAttribute('aria-expanded', 'false');
                }
            });

            const widthGroup = userMenu.querySelector('[data-layout-width-group]');
            if (widthGroup) {
                const widthUrl = widthGroup.getAttribute('data-layout-width-url') || '';
                const widthLabel = widthGroup.querySelector('[data-layout-width-label]');
                const pills = Array.from(widthGroup.querySelectorAll('.header-width-pill'));
                const allowedRatios = [50, 60, 75, 85, 95];
                let currentRatio = parseInt(widthGroup.getAttribute('data-current-ratio') || '75', 10);
                if (allowedRatios.indexOf(currentRatio) === -1) {
                    currentRatio = 75;
                }
                let savingWidth = false;

                function applyWidthUi(ratio) {
                    document.documentElement.style.setProperty('--site-width-ratio', ratio + '%');
                    widthGroup.setAttribute('data-current-ratio', String(ratio));
                    if (widthLabel) {
                        widthLabel.textContent = ratio + '%';
                    }
                    pills.forEach(function (btn) {
                        const r = parseInt(btn.getAttribute('data-width-ratio') || '0', 10);
                        const active = r === ratio;
                        btn.classList.toggle('is-active', active);
                        btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                    });
                }

                widthGroup.addEventListener('click', function (event) {
                    const pill = event.target.closest('.header-width-pill');
                    if (!pill || !widthGroup.contains(pill) || savingWidth) {
                        return;
                    }
                    event.preventDefault();
                    event.stopPropagation();

                    const nextRatio = parseInt(pill.getAttribute('data-width-ratio') || '0', 10);
                    if (allowedRatios.indexOf(nextRatio) === -1 || nextRatio === currentRatio) {
                        return;
                    }

                    const prevRatio = currentRatio;
                    currentRatio = nextRatio;
                    applyWidthUi(nextRatio);

                    if (!widthUrl || typeof window.fetch !== 'function') {
                        return;
                    }

                    savingWidth = true;
                    pills.forEach(function (btn) {
                        btn.disabled = true;
                    });

                    const bodyParams = new window.URLSearchParams();
                    bodyParams.set('ratio', String(nextRatio));

                    window.fetch(widthUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                        },
                        body: bodyParams.toString()
                    })
                        .then(function (resp) {
                            if (!resp.ok) {
                                throw new Error('HTTP ' + resp.status);
                            }
                            return resp.json();
                        })
                        .then(function (data) {
                            if (!data || !data.ok) {
                                throw new Error((data && data.message) || 'Save failed');
                            }
                            const confirmed = parseInt(data.ratio, 10);
                            if (allowedRatios.indexOf(confirmed) !== -1) {
                                currentRatio = confirmed;
                                applyWidthUi(confirmed);
                            }
                        })
                        .catch(function () {
                            currentRatio = prevRatio;
                            applyWidthUi(prevRatio);
                        })
                        .finally(function () {
                            savingWidth = false;
                            pills.forEach(function (btn) {
                                btn.disabled = false;
                            });
                        });
                });
            }
        }

        if (!nav && !toggle) {
            return;
        }

        function isMobileDrawerMode() {
            if (!toggle || typeof window.getComputedStyle !== 'function') {
                return false;
            }
            return window.getComputedStyle(toggle).display !== 'none';
        }

        function closeAllDropdowns(exceptItem) {
            if (!nav) {
                return;
            }
            nav.querySelectorAll('.nav-item.has-dropdown.is-open').forEach(function (item) {
                if (exceptItem && item === exceptItem) {
                    return;
                }
                item.classList.remove('is-open');
                const btn = item.querySelector(':scope > .nav-item-head .nav-sub-toggle, :scope > .nav-item-head .nav-more-btn');
                if (btn) {
                    btn.setAttribute('aria-expanded', 'false');
                }
            });
            nav.querySelectorAll('.nav-sub-group.has-sub.is-open').forEach(function (group) {
                if (exceptItem && (group === exceptItem || exceptItem.contains(group))) {
                    return;
                }
                group.classList.remove('is-open');
                const btn = group.querySelector(':scope > .nav-sub-head .nav-sub-toggle');
                if (btn) {
                    btn.setAttribute('aria-expanded', 'false');
                }
            });
        }

        if (nav) {
            nav.addEventListener('click', function (event) {
                const subBtn = event.target.closest('.nav-sub-toggle');
                if (subBtn && nav.contains(subBtn)) {
                    event.preventDefault();
                    event.stopPropagation();
                    const subGroup = subBtn.closest('.nav-sub-group.has-sub');
                    if (subGroup) {
                        const nextOpen = !subGroup.classList.contains('is-open');
                        subGroup.classList.toggle('is-open', nextOpen);
                        subBtn.setAttribute('aria-expanded', nextOpen ? 'true' : 'false');
                        return;
                    }
                    const item = subBtn.closest('.nav-item.has-dropdown');
                    if (!item) {
                        return;
                    }
                    const nextOpen = !item.classList.contains('is-open');
                    closeAllDropdowns(item);
                    item.classList.toggle('is-open', nextOpen);
                    subBtn.setAttribute('aria-expanded', nextOpen ? 'true' : 'false');
                    return;
                }

                const link = event.target.closest('a[href]');
                if (!link || !nav.contains(link)) {
                    return;
                }

                const href = (link.getAttribute('href') || '').trim();
                const parentSub = link.closest('.nav-sub-group.has-sub');
                if ((href === '#' || href === '') && parentSub && link.closest('.nav-sub-head')) {
                    event.preventDefault();
                    const nextOpen = !parentSub.classList.contains('is-open');
                    parentSub.classList.toggle('is-open', nextOpen);
                    const btn = parentSub.querySelector('.nav-sub-toggle');
                    if (btn) {
                        btn.setAttribute('aria-expanded', nextOpen ? 'true' : 'false');
                    }
                    return;
                }

                const parentDrop = link.closest('.nav-item.has-dropdown');
                if ((href === '#' || href === '') && parentDrop && link.classList.contains('nav-link')) {
                    event.preventDefault();
                    const nextOpen = !parentDrop.classList.contains('is-open');
                    closeAllDropdowns(parentDrop);
                    parentDrop.classList.toggle('is-open', nextOpen);
                    const btn = parentDrop.querySelector('.nav-sub-toggle');
                    if (btn) {
                        btn.setAttribute('aria-expanded', nextOpen ? 'true' : 'false');
                    }
                    return;
                }

                if (isMobileDrawerMode() && body.classList.contains('nav-open')) {
                    closeNavFn();
                }
            });

            document.addEventListener('click', function (event) {
                if (!nav.contains(event.target)) {
                    closeAllDropdowns(null);
                }
            });

            initNavOverflow();
        }

        function initNavOverflow() {
            const headerInner = header ? header.querySelector('.header-inner') : null;
            const chevronDownSvg = '<svg class="wi-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>';
            const chevronRightSvg = '<svg class="wi-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>';

            const moreItem = document.createElement('div');
            moreItem.className = 'nav-item has-dropdown nav-more';
            moreItem.hidden = true;
            moreItem.innerHTML =
                '<div class="nav-item-head">' +
                    '<button class="nav-link nav-more-btn" type="button" aria-haspopup="true" aria-expanded="false">' +
                        '<span class="nav-label">更多</span>' +
                        '<span class="nav-caret" aria-hidden="true">' + chevronDownSvg + '</span>' +
                    '</button>' +
                '</div>' +
                '<div class="nav-dropdown" role="menu"></div>';

            const moreBtn = moreItem.querySelector('.nav-more-btn');
            const moreDropdown = moreItem.querySelector(':scope > .nav-dropdown');
            nav.appendChild(moreItem);

            moreBtn.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();
                const nextOpen = !moreItem.classList.contains('is-open');
                closeAllDropdowns(moreItem);
                moreItem.classList.toggle('is-open', nextOpen);
                moreBtn.setAttribute('aria-expanded', nextOpen ? 'true' : 'false');
            });

            moreItem.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' || event.key === 'Esc' || event.keyCode === 27) {
                    if (moreItem.classList.contains('is-open')) {
                        event.preventDefault();
                        event.stopPropagation();
                        closeAllDropdowns(null);
                        focusSafe(moreBtn);
                    }
                }
            });

            function extractLinkMeta(anchor) {
                const labelEl = anchor.querySelector('.nav-label');
                let text = labelEl ? labelEl.textContent.trim() : '';
                if (!text) {
                    const clone = anchor.cloneNode(true);
                    clone.querySelectorAll('.nav-caret, .nav-svg, .nav-icon, .nav-icon-text').forEach(function (n) {
                        n.remove();
                    });
                    text = clone.textContent.trim();
                }
                const iconEl = anchor.querySelector('.nav-svg, .nav-icon, .nav-icon-text');
                return {
                    href: anchor.getAttribute('href') || '#',
                    target: anchor.getAttribute('target') || '',
                    rel: anchor.getAttribute('rel') || '',
                    isActive: anchor.classList.contains('is-active'),
                    text: text,
                    icon: iconEl ? iconEl.cloneNode(true) : null
                };
            }

            function buildDropAnchor(meta, withArrow) {
                const a = document.createElement('a');
                a.className = 'nav-drop-link' + (meta.isActive ? ' is-active' : '');
                a.setAttribute('href', meta.href);
                if (meta.target) {
                    a.setAttribute('target', meta.target);
                }
                if (meta.rel) {
                    a.setAttribute('rel', meta.rel);
                }
                a.setAttribute('role', 'menuitem');

                const textSpan = document.createElement('span');
                textSpan.className = 'nav-drop-text';
                if (meta.icon) {
                    textSpan.appendChild(meta.icon);
                }
                textSpan.appendChild(document.createTextNode(meta.text));
                a.appendChild(textSpan);

                if (withArrow) {
                    const arrow = document.createElement('em');
                    arrow.className = 'nav-drop-arrow';
                    arrow.setAttribute('aria-hidden', 'true');
                    arrow.innerHTML = chevronRightSvg;
                    a.appendChild(arrow);
                }
                return a;
            }

            function buildOverflowMenu(overflowItems) {
                const frag = document.createDocumentFragment();
                overflowItems.forEach(function (item) {
                    if (item.matches('a.nav-link')) {
                        frag.appendChild(buildDropAnchor(extractLinkMeta(item), false));
                        return;
                    }

                    const topLink = item.querySelector(':scope > .nav-item-head > a.nav-link, :scope > a.nav-link');
                    if (!topLink) {
                        return;
                    }
                    const origDrop = item.querySelector(':scope > .nav-dropdown');
                    if (!origDrop || origDrop.children.length === 0) {
                        frag.appendChild(buildDropAnchor(extractLinkMeta(topLink), false));
                        return;
                    }

                    const subGroup = document.createElement('div');
                    subGroup.className = 'nav-sub-group has-sub';

                    const subHead = document.createElement('div');
                    subHead.className = 'nav-sub-head';
                    subHead.appendChild(buildDropAnchor(extractLinkMeta(topLink), true));
                    subGroup.appendChild(subHead);

                    const subDrop = document.createElement('div');
                    subDrop.className = 'nav-sub-dropdown';
                    subDrop.setAttribute('role', 'menu');
                    Array.from(origDrop.children).forEach(function (child) {
                        const cloned = child.cloneNode(true);
                        cloned.classList.remove('is-open');
                        cloned.querySelectorAll('.is-open').forEach(function (el) {
                            el.classList.remove('is-open');
                        });
                        subDrop.appendChild(cloned);
                    });
                    subGroup.appendChild(subDrop);
                    frag.appendChild(subGroup);
                });

                moreDropdown.innerHTML = '';
                moreDropdown.appendChild(frag);
            }

            let rafId = 0;
            let measureRafId = 0;
            let prevOverflow = [];
            let isMutatingMore = false;
            let lastAvailable = -1;
            let cachedMoreWidth = 0;
            let layoutDirty = true;

            function getNavItems() {
                return Array.from(nav.children).filter(function (el) {
                    return el !== moreItem && !el.classList.contains('nav-more');
                });
            }

            function finishMeasuring() {
                if (measureRafId) {
                    window.cancelAnimationFrame(measureRafId);
                }
                measureRafId = window.requestAnimationFrame(function () {
                    measureRafId = 0;
                    nav.classList.remove('is-measuring');
                });
            }

            function updateNavOverflow() {
                const items = getNavItems();
                if (items.length === 0) {
                    moreItem.hidden = true;
                    return;
                }

                // Batch DOM reads first to avoid forced synchronous reflow
                const mobile = isMobileDrawerMode();
                if (mobile) {
                    if (prevOverflow.length > 0 || !moreItem.hidden) {
                        items.forEach(function (item) {
                            item.classList.remove('is-overflow-hidden');
                        });
                        moreItem.hidden = true;
                        moreItem.classList.remove('is-open');
                        moreBtn.setAttribute('aria-expanded', 'false');
                        moreBtn.classList.remove('is-active');
                        prevOverflow = [];
                    }
                    lastAvailable = -1;
                    nav.classList.remove('is-measuring');
                    return;
                }

                const available = Math.floor(nav.getBoundingClientRect().width) - 4;
                if (available <= 0) {
                    return;
                }
                if (!layoutDirty && available === lastAvailable) {
                    return;
                }
                lastAvailable = available;
                layoutDirty = false;

                if (nav.lastElementChild !== moreItem) {
                    isMutatingMore = true;
                    nav.appendChild(moreItem);
                    isMutatingMore = false;
                }

                const hadHidden = prevOverflow.length > 0;
                if (hadHidden) {
                    nav.classList.add('is-measuring');
                    items.forEach(function (item) {
                        item.classList.remove('is-overflow-hidden');
                    });
                    moreItem.hidden = true;
                }

                // Single read phase: gap + all item widths
                const navStyle = window.getComputedStyle(nav);
                const gap = parseFloat(navStyle.columnGap || navStyle.gap || '0') || 0;

                let totalWidth = 0;
                const widths = items.map(function (item, idx) {
                    const w = Math.ceil(item.getBoundingClientRect().width);
                    totalWidth += w + (idx > 0 ? gap : 0);
                    return w;
                });

                if (totalWidth <= available) {
                    if (hadHidden || !moreItem.hidden) {
                        moreItem.hidden = true;
                        moreItem.classList.remove('is-open');
                        moreBtn.setAttribute('aria-expanded', 'false');
                        moreBtn.classList.remove('is-active');
                        moreDropdown.innerHTML = '';
                        prevOverflow = [];
                        finishMeasuring();
                    }
                    return;
                }

                if (!hadHidden) {
                    nav.classList.add('is-measuring');
                }
                moreItem.hidden = false;
                if (cachedMoreWidth <= 0) {
                    cachedMoreWidth = Math.ceil(moreItem.getBoundingClientRect().width);
                }
                const moreWidth = cachedMoreWidth;

                let used = 0;
                let visibleCount = 0;
                for (let i = 0; i < items.length; i++) {
                    const nextUsed = used + widths[i] + (i > 0 ? gap : 0);
                    if (nextUsed + gap + moreWidth <= available) {
                        used = nextUsed;
                        visibleCount = i + 1;
                    } else {
                        break;
                    }
                }

                // Single write phase: hide overflowed items and rebuild dropdown if changed
                const overflowItems = [];
                for (let j = visibleCount; j < items.length; j++) {
                    items[j].classList.add('is-overflow-hidden');
                    overflowItems.push(items[j]);
                }

                const sameOverflow =
                    overflowItems.length === prevOverflow.length &&
                    overflowItems.every(function (el, idx) {
                        return el === prevOverflow[idx];
                    });

                if (!sameOverflow) {
                    buildOverflowMenu(overflowItems);
                    prevOverflow = overflowItems;
                }

                const hasActive = overflowItems.some(function (item) {
                    return item.classList.contains('is-active') || !!item.querySelector('.is-active');
                });
                moreBtn.classList.toggle('is-active', hasActive);

                finishMeasuring();
            }

            function scheduleUpdate(force) {
                if (force === true) {
                    layoutDirty = true;
                    cachedMoreWidth = 0;
                }
                if (rafId) {
                    return;
                }
                rafId = window.requestAnimationFrame(function () {
                    rafId = 0;
                    updateNavOverflow();
                });
            }

            scheduleUpdate(true);

            if (typeof window.ResizeObserver === 'function') {
                const ro = new window.ResizeObserver(function () {
                    scheduleUpdate(false);
                });
                ro.observe(headerInner || nav);
            } else {
                window.addEventListener('resize', function () {
                    scheduleUpdate(false);
                }, { passive: true });
            }

            if (typeof window.MutationObserver === 'function') {
                const mo = new window.MutationObserver(function () {
                    if (!isMutatingMore) {
                        prevOverflow = [];
                        scheduleUpdate(true);
                    }
                });
                mo.observe(nav, { childList: true });
            }

            if (document.fonts && document.fonts.ready) {
                document.fonts.ready.then(function () {
                    scheduleUpdate(true);
                });
            }
        }

        if (!toggle) {
            return;
        }

        let mask = document.querySelector('.nav-mask');
        if (!mask) {
            mask = document.createElement('div');
            mask.className = 'nav-mask';
            mask.setAttribute('aria-hidden', 'true');
            body.appendChild(mask);
        }

        function openNav() {
            if (body.classList.contains('nav-open')) {
                return;
            }
            closeSearchFn();
            closeAuthFn();
            if (header) {
                header.classList.remove('is-hidden');
            }
            body.classList.add('nav-open');
            toggle.setAttribute('aria-expanded', 'true');
            toggle.setAttribute('aria-label', '关闭菜单');
            lockBodyScroll();
        }

        function closeNav() {
            if (!body.classList.contains('nav-open')) {
                return;
            }
            const focusWasInNav = !!(nav && nav.contains(document.activeElement));
            body.classList.remove('nav-open');
            toggle.setAttribute('aria-expanded', 'false');
            toggle.setAttribute('aria-label', '打开菜单');
            closeAllDropdowns(null);
            unlockBodyScroll();
            if (focusWasInNav) {
                focusSafe(toggle);
            }
        }

        closeNavFn = closeNav;

        toggle.addEventListener('click', function () {
            if (body.classList.contains('nav-open')) {
                closeNav();
            } else {
                openNav();
            }
        });

        mask.addEventListener('click', closeNav);

        document.addEventListener('click', function (event) {
            if (!body.classList.contains('nav-open')) {
                return;
            }
            if ((header && header.contains(event.target)) || (nav && nav.contains(event.target))) {
                return;
            }
            closeNav();
        });

        window.addEventListener('resize', function () {
            if (body.classList.contains('nav-open') && !isMobileDrawerMode()) {
                closeNav();
            }
        });
    }

    /* -----------------------------------------------------------------
     * 5. 前台统一登录 / 注册 Modal（#20）
     * ----------------------------------------------------------------- */
    function initAuthModal() {
        const modal = document.getElementById('authModal');
        if (!modal) {
            return;
        }

        const dialog = modal.querySelector('.wi-modal-dialog');
        const titleEl = document.getElementById('authModalTitle');
        const errorBox = document.getElementById('authModalError');
        const successBox = document.getElementById('authModalSuccess');
        const tabs = Array.from(modal.querySelectorAll('[data-auth-tab]'));
        const panes = Array.from(modal.querySelectorAll('[data-auth-pane]'));
        let lastFocused = null;

        function clearAlerts() {
            if (errorBox) {
                errorBox.hidden = true;
                errorBox.textContent = '';
            }
            if (successBox) {
                successBox.hidden = true;
                successBox.textContent = '';
            }
        }

        function showError(msg) {
            if (successBox) {
                successBox.hidden = true;
            }
            if (errorBox) {
                errorBox.textContent = msg || '操作失败，请重试。';
                errorBox.hidden = false;
            }
        }

        function showSuccess(msg) {
            if (errorBox) {
                errorBox.hidden = true;
            }
            if (successBox) {
                successBox.textContent = msg || '操作成功。';
                successBox.hidden = false;
            }
        }

        function switchTab(mode) {
            let target = mode === 'register' ? 'register' : 'login';
            const hasPane = panes.some(function (p) {
                return p.getAttribute('data-auth-pane') === target;
            });
            if (!hasPane) {
                target = 'login';
            }

            clearAlerts();
            tabs.forEach(function (tab) {
                const active = tab.getAttribute('data-auth-tab') === target;
                tab.classList.toggle('is-active', active);
                tab.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            panes.forEach(function (pane) {
                const active = pane.getAttribute('data-auth-pane') === target;
                pane.hidden = !active;
                if (active) {
                    const firstInput = pane.querySelector('input:not([type="hidden"]):not([tabindex="-1"])');
                    requestFrame(function () {
                        focusSafe(firstInput);
                    });
                }
            });
            if (titleEl) {
                titleEl.textContent = target === 'register' ? '注册新账号' : '账号登录';
            }
        }

        function openModal(mode) {
            closeNavFn();
            closeSearchFn();
            lastFocused = document.activeElement;
            modal.hidden = false;
            modal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('wi-modal-open');
            lockBodyScroll();
            switchTab(mode || 'login');
            if (dialog && !modal.querySelector('input:focus')) {
                focusSafe(dialog);
            }
        }

        function closeModal() {
            if (modal.hidden) {
                return;
            }
            modal.hidden = true;
            modal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('wi-modal-open');
            unlockBodyScroll();
            clearAlerts();
            const target = lastFocused;
            lastFocused = null;
            focusSafe(target);
        }

        closeAuthFn = closeModal;

        // 绑定页面中所有 [data-auth-open] 触发器（含顶栏登录按钮与 [ri-login-hide] 登录解锁按钮）
        document.addEventListener('click', function (event) {
            const trigger = event.target.closest('[data-auth-open]');
            if (!trigger) {
                return;
            }
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }
            event.preventDefault();
            openModal(trigger.getAttribute('data-auth-open') || 'login');
        });

        modal.addEventListener('click', function (event) {
            if (event.target.closest('[data-auth-close]')) {
                closeModal();
                return;
            }
            const tabBtn = event.target.closest('[data-auth-tab]');
            if (tabBtn && modal.contains(tabBtn)) {
                switchTab(tabBtn.getAttribute('data-auth-tab') || 'login');
            }
        });

        function bindForm(formEl, doAction, defaultBtnText) {
            if (!formEl) {
                return;
            }
            formEl.addEventListener('submit', function (event) {
                event.preventDefault();
                clearAlerts();

                const submitBtn = formEl.querySelector('button[type="submit"]');
                const formData = new FormData(formEl);

                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.textContent = '提交中…';
                }

                window.fetch(buildActionUrl(doAction), {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                })
                    .then(function (resp) {
                        return resp.json().catch(function () {
                            return { ok: false, message: '服务器返回异常，请稍后重试。' };
                        });
                    })
                    .then(function (data) {
                        if (data && data.ok) {
                            showSuccess(data.message || '登录成功，正在刷新页面…');
                            window.setTimeout(function () {
                                window.location.reload();
                            }, 360);
                            return;
                        }
                        showError((data && data.message) || '操作失败，请检查输入信息。');
                        if (submitBtn) {
                            submitBtn.disabled = false;
                            submitBtn.textContent = defaultBtnText;
                        }
                    })
                    .catch(function () {
                        showError('网络请求失败，请检查网络连接或使用标准登录页。');
                        if (submitBtn) {
                            submitBtn.disabled = false;
                            submitBtn.textContent = defaultBtnText;
                        }
                    });
            });
        }

        bindForm(document.getElementById('authLoginForm'), 'auth-login', '立即登录');
        bindForm(document.getElementById('authRegisterForm'), 'auth-register', '注册并登录');
    }

    /* -----------------------------------------------------------------
     * 6. 网站动态条（自动轮播 + 左右手动切换，兼容多实例）
     * ----------------------------------------------------------------- */
    function initActivity() {
        let roots = Array.from(document.querySelectorAll('[data-activity-root]'));
        if (!roots.length) {
            const legacyTrack = document.getElementById('activityTrack');
            if (legacyTrack) {
                roots = [legacyTrack.closest('.activity') || legacyTrack];
            }
        }
        if (!roots.length) {
            return;
        }

        roots.forEach(function (container) {
            const track = container.querySelector('[data-activity-track], #activityTrack');
            if (!track) {
                return;
            }

            const items = Array.from(track.querySelectorAll('.activity-item'));
            const prevBtn = container.querySelector('[data-activity-prev], #activityPrev');
            const nextBtn = container.querySelector('[data-activity-next], #activityNext');

            if (items.length === 0) {
                return;
            }

            if (items.length === 1) {
                items[0].classList.add('is-active');
                if (prevBtn) {
                    prevBtn.disabled = true;
                }
                if (nextBtn) {
                    nextBtn.disabled = true;
                }
                return;
            }

            let current = items.findIndex(function (el) {
                return el.classList.contains('is-active');
            });
            if (current < 0) {
                current = 0;
            }
            items.forEach(function (el, idx) {
                el.classList.toggle('is-active', idx === current);
            });

            let timer = null;
            let hovering = false;
            let focused = false;

            function show(index) {
                const next = ((index % items.length) + items.length) % items.length;
                if (next === current) {
                    return;
                }
                items[current].classList.remove('is-active');
                items[next].classList.add('is-active');
                current = next;
            }

            function stop() {
                if (timer !== null) {
                    window.clearInterval(timer);
                    timer = null;
                }
            }

            function start() {
                if (timer !== null || hovering || focused) {
                    return;
                }
                timer = window.setInterval(function () {
                    if (document.hidden) {
                        return;
                    }
                    show(current + 1);
                }, 4000);
            }

            function resetTimer() {
                stop();
                start();
            }

            if (prevBtn) {
                prevBtn.addEventListener('click', function () {
                    show(current - 1);
                    resetTimer();
                });
            }

            if (nextBtn) {
                nextBtn.addEventListener('click', function () {
                    show(current + 1);
                    resetTimer();
                });
            }

            container.addEventListener('mouseenter', function () {
                hovering = true;
                stop();
            });
            container.addEventListener('mouseleave', function () {
                hovering = false;
                start();
            });
            container.addEventListener('focusin', function () {
                focused = true;
                stop();
            });
            container.addEventListener('focusout', function (event) {
                if (event.relatedTarget && container.contains(event.relatedTarget)) {
                    return;
                }
                focused = false;
                start();
            });

            start();
        });
    }

    /* -----------------------------------------------------------------
     * 7. 首页文章分类 Tab 筛选（支持动态追加卡片后自动重筛）
     * ----------------------------------------------------------------- */
    function initTabs() {
        let tabGroups = Array.from(document.querySelectorAll('[data-post-tabs]'));
        if (!tabGroups.length) {
            const legacyTabs = document.getElementById('postTabs');
            if (legacyTabs) {
                tabGroups = [legacyTabs];
            }
        }
        if (!tabGroups.length) {
            return;
        }

        tabGroups.forEach(function (tabsRoot) {
            const targetSel = tabsRoot.getAttribute('data-target') || '#postGrid';
            const grid = document.querySelector(targetSel) || document.getElementById('postGrid');
            if (!grid) {
                return;
            }

            const tabs = Array.from(tabsRoot.querySelectorAll('.tab'));
            const emptyText = '该分类下暂无文章';
            let empty = null;
            let currentFilter = 'all';

            function getEmpty() {
                if (!empty) {
                    empty = grid.querySelector('.post-empty');
                }
                if (!empty) {
                    const sibling = grid.nextElementSibling;
                    if (sibling && sibling.classList.contains('post-empty')) {
                        empty = sibling;
                    }
                }
                if (!empty) {
                    empty = document.createElement('p');
                    empty.className = 'post-empty';
                    empty.setAttribute('role', 'status');
                    empty.textContent = emptyText;
                    grid.appendChild(empty);
                }
                return empty;
            }

            function setEmptyVisible(visible) {
                if (!visible) {
                    if (empty) {
                        empty.hidden = true;
                        empty.style.display = 'none';
                    }
                    return;
                }
                const el = getEmpty();
                el.hidden = false;
                el.style.display = '';
            }

            function applyFilter(filter) {
                const key = (filter || 'all').trim() || 'all';
                currentFilter = key;
                const cards = Array.from(grid.querySelectorAll('.post-card'));
                let visibleCount = 0;

                cards.forEach(function (card) {
                    let match = true;
                    if (key !== 'all') {
                        const cats = ' ' + (card.getAttribute('data-cats') || '').replace(/\s+/g, ' ') + ' ';
                        match = cats.indexOf(' ' + key + ' ') !== -1;
                    }
                    card.classList.toggle('is-hidden', !match);
                    if (match) {
                        visibleCount += 1;
                    }
                });

                setEmptyVisible(visibleCount === 0);
            }

            tabsRoot.addEventListener('click', function (event) {
                const tab = event.target.closest('.tab');
                if (!tab || !tabsRoot.contains(tab)) {
                    return;
                }
                event.preventDefault();

                tabs.forEach(function (item) {
                    const active = item === tab;
                    item.classList.toggle('is-active', active);
                    item.setAttribute('aria-selected', active ? 'true' : 'false');
                });

                applyFilter(tab.getAttribute('data-filter') || 'all');
            });

            grid.addEventListener('wi:cards-appended', function () {
                applyFilter(currentFilter);
            });

            const initial = tabsRoot.querySelector('.tab.is-active') || tabs[0];
            if (initial) {
                applyFilter(initial.getAttribute('data-filter') || 'all');
            }
        });
    }

    /* -----------------------------------------------------------------
     * 7b. 文章列表「加载更多」与「下拉无限滚动」
     * ----------------------------------------------------------------- */
    function initLoadMore() {
        const wraps = Array.from(document.querySelectorAll('[data-wi-loadmore]'));
        if (!wraps.length || typeof window.fetch !== 'function' || typeof window.DOMParser !== 'function') {
            return;
        }

        wraps.forEach(function (wrap) {
            const btn = wrap.querySelector('[data-wi-loadmore-btn]');
            const textEl = wrap.querySelector('.wi-loadmore-text');
            const statusEl = wrap.querySelector('[data-wi-loadmore-status]');
            const targetSel = wrap.getAttribute('data-target') || '#postGrid';
            const grid = document.querySelector(targetSel) || document.getElementById('postGrid');
            const mode = wrap.getAttribute('data-mode') === 'infinite' ? 'infinite' : 'loadmore';

            if (!grid) {
                return;
            }

            let nextUrl = (wrap.getAttribute('data-next-url') || '').trim();
            let loading = false;
            let done = !nextUrl;
            let observer = null;

            function collectExistingLinks() {
                const set = new Set();
                grid.querySelectorAll('.post-card .post-card-title a[href]').forEach(function (a) {
                    const href = (a.getAttribute('href') || '').trim();
                    if (href) {
                        set.add(href);
                    }
                });
                return set;
            }

            function markDone() {
                done = true;
                nextUrl = '';
                wrap.removeAttribute('data-next-url');
                wrap.classList.add('is-done');
                if (btn) {
                    btn.disabled = true;
                    btn.classList.remove('is-loading');
                }
                if (statusEl) {
                    statusEl.textContent = '已加载全部文章';
                }
                if (observer) {
                    observer.disconnect();
                    observer = null;
                }
            }

            function loadNext() {
                if (loading || done || !nextUrl) {
                    return;
                }
                loading = true;
                const requestUrl = nextUrl;

                if (btn) {
                    btn.disabled = true;
                    btn.classList.add('is-loading');
                }
                if (textEl) {
                    textEl.textContent = '加载中…';
                }
                if (statusEl) {
                    statusEl.textContent = '';
                }

                window.fetch(requestUrl, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'text/html'
                    }
                })
                    .then(function (resp) {
                        if (!resp.ok) {
                            throw new Error('HTTP ' + resp.status);
                        }
                        return resp.text();
                    })
                    .then(function (html) {
                        const parser = new window.DOMParser();
                        const doc = parser.parseFromString(html, 'text/html');
                        const nextGrid = doc.querySelector(targetSel) || doc.getElementById('postGrid');
                        const newCards = nextGrid ? Array.from(nextGrid.querySelectorAll('.post-card')) : [];

                        const existing = collectExistingLinks();
                        const emptyEl = grid.querySelector('.post-empty');
                        const frag = document.createDocumentFragment();
                        let appended = 0;

                        newCards.forEach(function (card) {
                            const link = card.querySelector('.post-card-title a[href]');
                            const href = link ? (link.getAttribute('href') || '').trim() : '';
                            if (href && existing.has(href)) {
                                return;
                            }
                            if (href) {
                                existing.add(href);
                            }
                            frag.appendChild(document.importNode(card, true));
                            appended += 1;
                        });

                        if (appended > 0) {
                            if (emptyEl && emptyEl.parentNode === grid) {
                                grid.insertBefore(frag, emptyEl);
                            } else {
                                grid.appendChild(frag);
                            }
                            try {
                                grid.dispatchEvent(new window.CustomEvent('wi:cards-appended', { detail: { count: appended } }));
                            } catch (err) {
                                const ev = document.createEvent('Event');
                                ev.initEvent('wi:cards-appended', true, true);
                                grid.dispatchEvent(ev);
                            }
                        }

                        const nextWrap = doc.querySelector('[data-wi-loadmore]');
                        let foundNext = nextWrap ? (nextWrap.getAttribute('data-next-url') || '').trim() : '';
                        if (!foundNext) {
                            const nextAnchor = doc.querySelector('.pagination .is-next a[href], .pagination a.next[href]');
                            if (nextAnchor) {
                                foundNext = (nextAnchor.getAttribute('href') || '').trim();
                            }
                        }

                        if (foundNext && foundNext !== requestUrl && appended > 0) {
                            nextUrl = foundNext;
                            wrap.setAttribute('data-next-url', nextUrl);
                            if (btn) {
                                btn.disabled = false;
                                btn.classList.remove('is-loading');
                            }
                            if (textEl) {
                                textEl.textContent = '加载更多文章';
                            }
                        } else {
                            markDone();
                        }
                    })
                    .catch(function () {
                        if (btn) {
                            btn.disabled = false;
                            btn.classList.remove('is-loading');
                        }
                        if (textEl) {
                            textEl.textContent = '加载失败，点击重试';
                        }
                        if (statusEl) {
                            statusEl.textContent = '网络请求异常，请点击按钮重试';
                        }
                    })
                    .finally(function () {
                        loading = false;
                    });
            }

            if (btn) {
                btn.addEventListener('click', function () {
                    loadNext();
                });
            }

            if (mode === 'infinite' && !done && typeof window.IntersectionObserver === 'function') {
                observer = new window.IntersectionObserver(function (entries) {
                    entries.forEach(function (entry) {
                        if (entry.isIntersecting && !loading && !done) {
                            loadNext();
                        }
                    });
                }, {
                    rootMargin: '240px 0px'
                });
                observer.observe(wrap);
            }
        });
    }

    /* -----------------------------------------------------------------
     * 8. 分类横滑轮播容错（窄屏溢出支持左右按钮滚动）
     * ----------------------------------------------------------------- */
    function initCarousel() {
        const carousel = document.getElementById('catCarousel');
        const prevBtn = document.getElementById('catPrev');
        const nextBtn = document.getElementById('catNext');
        if (!carousel || (!prevBtn && !nextBtn)) {
            return;
        }

        let framePending = false;

        function updateButtons() {
            framePending = false;
            const max = Math.max(0, carousel.scrollWidth - carousel.clientWidth);
            const left = carousel.scrollLeft;
            if (prevBtn) {
                prevBtn.disabled = left <= 1;
            }
            if (nextBtn) {
                nextBtn.disabled = left >= max - 1;
            }
        }

        function scheduleUpdate() {
            if (framePending) {
                return;
            }
            framePending = true;
            requestFrame(updateButtons);
        }

        function getStep() {
            const card = carousel.querySelector('.cat-card');
            if (!card) {
                return 220;
            }
            const width = card.getBoundingClientRect().width || card.offsetWidth || 200;
            const styles = typeof window.getComputedStyle === 'function' ? window.getComputedStyle(carousel) : null;
            const gap = styles ? (parseFloat(styles.columnGap || styles.gap || '14') || 14) : 14;
            return width + gap;
        }

        function scrollByDir(direction) {
            const step = getStep() * direction;
            const reduced = prefersReducedMotion();
            if (typeof carousel.scrollBy === 'function') {
                try {
                    carousel.scrollBy({ left: step, behavior: reduced ? 'auto' : 'smooth' });
                    scheduleUpdate();
                    return;
                } catch (err) {
                    // 回退到直接设置 scrollLeft
                }
            }
            carousel.scrollLeft += step;
            updateButtons();
        }

        if (prevBtn) {
            prevBtn.addEventListener('click', function () {
                scrollByDir(-1);
            });
        }
        if (nextBtn) {
            nextBtn.addEventListener('click', function () {
                scrollByDir(1);
            });
        }

        carousel.addEventListener('scroll', scheduleUpdate, { passive: true });
        window.addEventListener('resize', scheduleUpdate, { passive: true });
        window.addEventListener('load', scheduleUpdate);
        updateButtons();
    }

    /* -----------------------------------------------------------------
     * 9. 文章页目录 TOC 自动生成与滚动高亮
     * ----------------------------------------------------------------- */
    function initToc() {
        const tocCard = document.getElementById('postTocCard');
        const tocNav = document.getElementById('postToc');
        const tocList = document.getElementById('postTocList');
        const content = document.querySelector('.entry-content');

        if (!tocNav || !tocList || !content) {
            if (tocCard) {
                tocCard.hidden = true;
            }
            return;
        }

        const headings = Array.from(content.querySelectorAll('h2, h3')).filter(function (h) {
            if (h.closest('.wi-hide-box.is-locked')) {
                return false;
            }
            return (h.textContent || '').trim() !== '';
        });

        if (headings.length < 2) {
            if (tocCard) {
                tocCard.hidden = true;
            }
            return;
        }

        if (tocCard) {
            tocCard.hidden = false;
        }

        while (tocList.firstChild) {
            tocList.removeChild(tocList.firstChild);
        }

        const usedIds = new Set();
        const links = [];
        const frag = document.createDocumentFragment();

        headings.forEach(function (heading, index) {
            let id = (heading.getAttribute('id') || '').trim();
            if (!id || usedIds.has(id)) {
                let seq = index + 1;
                id = 'heading-' + seq;
                while (usedIds.has(id) || (document.getElementById(id) && document.getElementById(id) !== heading)) {
                    seq += 1;
                    id = 'heading-' + seq;
                }
                heading.id = id;
            }
            usedIds.add(id);

            const li = document.createElement('li');
            li.className = heading.tagName === 'H3' ? 'toc-item is-h3' : 'toc-item is-h2';

            const a = document.createElement('a');
            a.className = heading.tagName === 'H3' ? 'post-toc-link is-h3' : 'post-toc-link';
            a.href = '#' + encodeURIComponent(id);
            a.textContent = (heading.textContent || '').trim();
            a.setAttribute('data-target-id', id);

            li.appendChild(a);
            frag.appendChild(li);
            links.push(a);
        });

        tocList.appendChild(frag);

        let activeId = '';

        function setActive(id) {
            if (!id || id === activeId) {
                return;
            }
            activeId = id;
            links.forEach(function (link) {
                const match = link.getAttribute('data-target-id') === id;
                link.classList.toggle('is-active', match);
                if (match) {
                    link.setAttribute('aria-current', 'location');
                    if (tocNav.scrollHeight > tocNav.clientHeight) {
                        const top = link.offsetTop;
                        const bottom = top + link.offsetHeight;
                        if (top < tocNav.scrollTop || bottom > tocNav.scrollTop + tocNav.clientHeight) {
                            tocNav.scrollTop = Math.max(0, top - tocNav.clientHeight / 3);
                        }
                    }
                } else {
                    link.removeAttribute('aria-current');
                }
            });
        }

        function computeActiveByScroll() {
            const header = document.getElementById('siteHeader');
            const offset = (header ? header.getBoundingClientRect().height : 60) + 32;
            let currentId = headings[0].id;
            for (let i = 0; i < headings.length; i += 1) {
                if (headings[i].getBoundingClientRect().top <= offset) {
                    currentId = headings[i].id;
                } else {
                    break;
                }
            }
            setActive(currentId);
        }

        if (typeof window.IntersectionObserver === 'function') {
            const visibleMap = new Map();
            const observer = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    visibleMap.set(entry.target.id, entry.isIntersecting);
                });
                const firstVisible = headings.find(function (h) {
                    return visibleMap.get(h.id);
                });
                if (firstVisible) {
                    setActive(firstVisible.id);
                } else {
                    computeActiveByScroll();
                }
            }, {
                rootMargin: '-76px 0px -65% 0px',
                threshold: [0, 1]
            });

            headings.forEach(function (h) {
                observer.observe(h);
            });
        } else {
            let ticking = false;
            window.addEventListener('scroll', function () {
                if (ticking) {
                    return;
                }
                ticking = true;
                requestFrame(function () {
                    ticking = false;
                    computeActiveByScroll();
                });
            }, { passive: true });
        }

        computeActiveByScroll();
    }

    /* -----------------------------------------------------------------
     * 10. 剪贴板复制、代码块复制、优惠码复制/点击统计上报
     * ----------------------------------------------------------------- */
    function legacyCopy(text) {
        const body = document.body;
        if (!body || typeof document.execCommand !== 'function') {
            return false;
        }

        const textarea = document.createElement('textarea');
        textarea.value = text;
        textarea.setAttribute('aria-hidden', 'true');
        textarea.style.cssText = 'position:fixed;bottom:0;left:0;width:1px;height:1px;padding:0;border:0;outline:0;opacity:0;pointer-events:none;z-index:-1;';
        body.appendChild(textarea);

        let succeeded = false;
        try {
            textarea.focus();
            textarea.select();
            if (typeof textarea.setSelectionRange === 'function') {
                textarea.setSelectionRange(0, text.length);
            }
            succeeded = !!document.execCommand('copy');
        } catch (err) {
            succeeded = false;
        }

        body.removeChild(textarea);
        return succeeded;
    }

    function copyToClipboard(text, callback) {
        function fallback() {
            callback(legacyCopy(text));
        }

        let clipboard = null;
        try {
            clipboard = navigator.clipboard;
        } catch (err) {
            clipboard = null;
        }

        if (clipboard && typeof clipboard.writeText === 'function') {
            try {
                const promise = clipboard.writeText(text);
                if (promise && typeof promise.then === 'function') {
                    promise.then(function () {
                        callback(true);
                    }, fallback);
                    return;
                }
                callback(true);
                return;
            } catch (err) {
                fallback();
                return;
            }
        }

        fallback();
    }

    function trackCouponEvent(couponId, eventType) {
        const id = parseInt(couponId || '0', 10);
        if (!id || id <= 0) {
            return;
        }
        const ev = eventType === 'click' ? 'click' : 'copy';
        const url = buildActionUrl('coupon-track');
        const body = new URLSearchParams();
        body.set('id', String(id));
        body.set('event', ev);

        try {
            if (typeof navigator.sendBeacon === 'function') {
                navigator.sendBeacon(url, body);
                return;
            }
        } catch (err) {
            // 回退到 fetch
        }

        if (typeof window.fetch === 'function') {
            window.fetch(url, {
                method: 'POST',
                body: body,
                credentials: 'same-origin',
                keepalive: true
            }).catch(function () {});
        }
    }

    function initCodeCopy() {
        const blocks = document.querySelectorAll('.entry-content pre');
        if (!blocks.length) {
            return;
        }

        blocks.forEach(function (pre) {
            if (pre.getAttribute('data-wi-code-init') === '1' ||
                pre.querySelector('.code-copy-btn') ||
                pre.closest('.wi-code-block') ||
                pre.closest('.wi-code-wrap')) {
                return;
            }
            const code = pre.querySelector('code');
            const sourceText = code ? code.textContent : pre.textContent;
            if (!sourceText || !sourceText.trim()) {
                return;
            }

            pre.classList.add('has-code-copy');

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'code-copy-btn';
            btn.setAttribute('aria-label', '复制代码');
            btn.textContent = '复制';

            let timer = null;
            btn.addEventListener('click', function () {
                const text = code ? code.textContent : pre.textContent;
                copyToClipboard(text || '', function (ok) {
                    if (!ok) {
                        return;
                    }
                    if (timer !== null) {
                        window.clearTimeout(timer);
                    }
                    btn.classList.add('is-copied');
                    btn.textContent = '已复制';
                    timer = window.setTimeout(function () {
                        btn.classList.remove('is-copied');
                        btn.textContent = '复制';
                        timer = null;
                    }, 1500);
                });
            });

            pre.appendChild(btn);
        });
    }

    function initCopy() {
        const states = new WeakMap();

        function findLabel(button) {
            const spans = button.querySelectorAll('span');
            for (let i = 0; i < spans.length; i += 1) {
                if (spans[i].textContent && spans[i].textContent.trim() !== '') {
                    return spans[i];
                }
            }
            const children = button.childNodes;
            for (let j = 0; j < children.length; j += 1) {
                const child = children[j];
                if (child.nodeType === 3 && child.nodeValue && child.nodeValue.trim() !== '') {
                    return child;
                }
            }
            return null;
        }

        function getState(button) {
            let state = states.get(button);
            if (!state) {
                const label = findLabel(button);
                state = {
                    label: label,
                    original: label ? label.textContent : '',
                    timer: null
                };
                states.set(button, state);
            }
            return state;
        }

        document.addEventListener('click', function (event) {
            if (event.button && event.button !== 0) {
                return;
            }

            // 优惠码返利直达点击统计
            const affLink = event.target.closest('.wi-coupon-go[data-coupon-id], [data-coupon-aff]');
            if (affLink) {
                const affId = affLink.getAttribute('data-coupon-id') || affLink.getAttribute('data-coupon-aff');
                if (affId) {
                    trackCouponEvent(affId, 'click');
                }
            }

            const button = event.target.closest('.coupon-copy, .copy-link');
            if (!button) {
                return;
            }

            const text = button.classList.contains('coupon-copy')
                ? (button.getAttribute('data-code') || '')
                : (button.getAttribute('data-url') || window.location.href);

            if (!text) {
                return;
            }

            event.preventDefault();

            copyToClipboard(text, function (ok) {
                if (!ok) {
                    return;
                }

                if (button.classList.contains('coupon-copy')) {
                    const cId = button.getAttribute('data-coupon-id');
                    if (cId) {
                        trackCouponEvent(cId, 'copy');
                    }
                }

                const state = getState(button);
                if (state.timer !== null) {
                    window.clearTimeout(state.timer);
                }
                button.classList.add('is-copied');
                if (state.label) {
                    state.label.textContent = '已复制';
                }
                state.timer = window.setTimeout(function () {
                    button.classList.remove('is-copied');
                    if (state.label) {
                        state.label.textContent = state.original;
                    }
                    state.timer = null;
                }, 1500);
            });
        });
    }

    /* -----------------------------------------------------------------
     * 11. 行内服务器探针状态卡按需拉取（.wi-probe-inline[data-probe-node]）
     * ----------------------------------------------------------------- */
    function initInlineProbes() {
        const cards = Array.from(document.querySelectorAll('.wi-probe-inline[data-probe-node]'));
        if (!cards.length || typeof window.fetch !== 'function') {
            return;
        }

        const endpoint = cards[0].getAttribute('data-probe-endpoint') || buildActionUrl('probe-data');

        function renderMetrics(card, node) {
            const metricsBox = card.querySelector('.wi-probe-inline-metrics');
            if (!metricsBox) {
                return;
            }
            while (metricsBox.firstChild) {
                metricsBox.removeChild(metricsBox.firstChild);
            }

            if (!node) {
                card.classList.remove('is-online');
                card.classList.add('is-offline');
                const miss = document.createElement('span');
                miss.textContent = '未匹配到节点数据';
                metricsBox.appendChild(miss);
                return;
            }

            const online = !!node.online;
            card.classList.toggle('is-online', online);
            card.classList.toggle('is-offline', !online);

            const parts = [online ? '在线' : '离线'];
            if (node.region) {
                parts.push(String(node.region));
            }
            if (typeof node.cpu === 'number') {
                parts.push('CPU ' + node.cpu.toFixed(1) + '%');
            }
            if (typeof node.mem === 'number') {
                parts.push('内存 ' + node.mem.toFixed(1) + '%');
            }
            if (typeof node.latency === 'number' && node.latency > 0) {
                parts.push(Math.round(node.latency) + 'ms');
            }

            parts.forEach(function (txt) {
                const span = document.createElement('span');
                span.textContent = txt;
                metricsBox.appendChild(span);
            });
        }

        window.fetch(endpoint, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        })
            .then(function (resp) {
                return resp.ok ? resp.json() : null;
            })
            .then(function (data) {
                const nodes = data && Array.isArray(data.nodes) ? data.nodes : [];
                cards.forEach(function (card) {
                    const target = (card.getAttribute('data-probe-node') || '').trim().toLowerCase();
                    let found = nodes.find(function (n) {
                        const id = String(n.id || '').toLowerCase();
                        const name = String(n.name || '').toLowerCase();
                        return id === target || name === target;
                    });
                    if (!found && target) {
                        found = nodes.find(function (n) {
                            return String(n.name || '').toLowerCase().indexOf(target) !== -1;
                        });
                    }
                    renderMetrics(card, found || null);
                });
            })
            .catch(function () {
                cards.forEach(function (card) {
                    const metricsBox = card.querySelector('.wi-probe-inline-metrics');
                    if (metricsBox) {
                        metricsBox.textContent = '状态暂不可用';
                    }
                });
            });
    }

    /* -----------------------------------------------------------------
     * 12. 页内锚点平滑滚动（适配固定顶栏高度）
     * ----------------------------------------------------------------- */
    function findAnchorTarget(hash) {
        let id = hash.charAt(0) === '#' ? hash.slice(1) : hash;
        if (!id) {
            return null;
        }
        try {
            id = decodeURIComponent(id);
        } catch (err) {
            // 保留原始值
        }
        const byId = document.getElementById(id);
        if (byId) {
            return byId;
        }
        const named = document.getElementsByName(id);
        return named.length ? named[0] : null;
    }

    function initAnchors() {
        document.addEventListener('click', function (event) {
            if (event.defaultPrevented || (event.button && event.button !== 0)) {
                return;
            }
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }

            const link = event.target.closest('a[href]');
            if (!link || (link.target && link.target !== '_self') || link.hasAttribute('download')) {
                return;
            }

            const href = link.getAttribute('href');
            if (!href || href.indexOf('#') === -1) {
                return;
            }

            let url;
            try {
                url = new URL(href, window.location.href);
            } catch (err) {
                return;
            }

            if (url.origin !== window.location.origin ||
                url.pathname !== window.location.pathname ||
                url.search !== window.location.search) {
                return;
            }
            if (!url.hash || url.hash === '#') {
                return;
            }

            const target = findAnchorTarget(url.hash);
            if (!target) {
                return;
            }

            event.preventDefault();

            const header = document.getElementById('siteHeader');
            const offset = (header ? header.getBoundingClientRect().height : 60) + 14;
            const y = Math.max(0, target.getBoundingClientRect().top + getScrollY() - offset);
            scrollWindowTo(y);

            try {
                window.history.pushState(null, '', url.hash);
            } catch (err) {
                // 忽略历史记录更新失败
            }

            const isFocusable = /^(A|BUTTON|INPUT|SELECT|TEXTAREA)$/i.test(target.tagName) ||
                target.hasAttribute('tabindex');
            if (!isFocusable) {
                target.setAttribute('tabindex', '-1');
            }
            focusSafe(target);
        });
    }

    /* -----------------------------------------------------------------
     * 13. 前台统一自定义下拉选择框（渐进增强原生 <select>）
     * ----------------------------------------------------------------- */
    let closeActiveSelectFn = function () {
        return false;
    };

    function initCustomSelects() {
        const selectProto = typeof HTMLSelectElement !== 'undefined' ? HTMLSelectElement.prototype : null;
        const valueDesc = selectProto ? Object.getOwnPropertyDescriptor(selectProto, 'value') : null;
        const indexDesc = selectProto ? Object.getOwnPropertyDescriptor(selectProto, 'selectedIndex') : null;
        const instances = new Set();
        let activeInstance = null;
        let menuUid = 0;

        const CARET_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>';
        const CHECK_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>';

        function shouldEnhance(select) {
            if (!select || select.tagName !== 'SELECT') {
                return false;
            }
            if (select._wiCs) {
                return false;
            }
            if (select.multiple || select.size > 1) {
                return false;
            }
            if (select.getAttribute('data-wi-select') === 'native') {
                return false;
            }
            if (!select.parentNode) {
                return false;
            }
            return true;
        }

        function getNativeIndex(select) {
            return indexDesc && indexDesc.get ? indexDesc.get.call(select) : select.selectedIndex;
        }

        function setNativeIndex(select, idx) {
            if (indexDesc && indexDesc.set) {
                indexDesc.set.call(select, idx);
            } else {
                select.selectedIndex = idx;
            }
        }

        function cleanupInstance(inst) {
            if (!inst) {
                return;
            }
            if (activeInstance === inst) {
                inst.close(false);
            }
            if (inst.attrObserver) {
                inst.attrObserver.disconnect();
            }
            if (inst.menu && inst.menu.parentNode) {
                inst.menu.parentNode.removeChild(inst.menu);
            }
            instances.delete(inst);
            if (inst.select && inst.select._wiCs === inst) {
                delete inst.select._wiCs;
            }
        }

        function enhanceSelect(select) {
            if (!shouldEnhance(select)) {
                return null;
            }

            const wrapper = document.createElement('div');
            wrapper.className = 'wi-cs';
            if (select.hasAttribute('data-wi-select-inline') || select.classList.contains('is-inline')) {
                wrapper.classList.add('is-inline');
            }

            const trigger = document.createElement('button');
            trigger.type = 'button';
            trigger.className = 'wi-cs-trigger';
            trigger.setAttribute('role', 'combobox');
            trigger.setAttribute('aria-haspopup', 'listbox');
            trigger.setAttribute('aria-expanded', 'false');

            menuUid += 1;
            const menuId = 'wiCsMenu_' + menuUid;
            trigger.setAttribute('aria-controls', menuId);

            const labelSpan = document.createElement('span');
            labelSpan.className = 'wi-cs-label';
            const caretSpan = document.createElement('span');
            caretSpan.className = 'wi-cs-caret';
            caretSpan.setAttribute('aria-hidden', 'true');
            caretSpan.innerHTML = CARET_SVG;

            trigger.appendChild(labelSpan);
            trigger.appendChild(caretSpan);

            const menu = document.createElement('div');
            menu.id = menuId;
            menu.className = 'wi-cs-menu';
            menu.setAttribute('role', 'listbox');
            menu.tabIndex = -1;

            const usePopover = typeof menu.showPopover === 'function' && typeof menu.hidePopover === 'function';
            if (usePopover) {
                menu.setAttribute('popover', 'manual');
            } else {
                menu.hidden = true;
            }

            const selectAriaLabel = select.getAttribute('aria-label');
            const selectAriaLabelledBy = select.getAttribute('aria-labelledby');
            if (selectAriaLabel) {
                trigger.setAttribute('aria-label', selectAriaLabel);
                menu.setAttribute('aria-label', selectAriaLabel);
            } else if (selectAriaLabelledBy) {
                trigger.setAttribute('aria-labelledby', selectAriaLabelledBy);
                menu.setAttribute('aria-labelledby', selectAriaLabelledBy);
            } else if (select.id) {
                const assocLabel = document.querySelector('label[for="' + select.id.replace(/"/g, '\\"') + '"]');
                if (assocLabel) {
                    if (!assocLabel.id) {
                        assocLabel.id = 'wiCsLbl_' + menuUid;
                    }
                    trigger.setAttribute('aria-labelledby', assocLabel.id);
                    menu.setAttribute('aria-labelledby', assocLabel.id);
                }
            }

            select.parentNode.insertBefore(wrapper, select);
            wrapper.appendChild(select);
            wrapper.appendChild(trigger);
            document.body.appendChild(menu);

            select.classList.add('wi-cs-native-hidden');
            select.setAttribute('tabindex', '-1');
            select.setAttribute('aria-hidden', 'true');

            let isOpen = false;
            let optionButtons = [];
            let activeOptionPos = -1;
            let typeaheadBuf = '';
            let typeaheadTimer = null;

            function syncTrigger() {
                const idx = getNativeIndex(select);
                const opt = idx >= 0 && select.options[idx] ? select.options[idx] : select.options[0];
                labelSpan.textContent = opt ? opt.textContent.trim() : '';
                trigger.disabled = !!select.disabled;
                wrapper.classList.toggle('is-disabled', !!select.disabled);
            }

            function setActivePos(pos, shouldScroll) {
                if (!optionButtons.length) {
                    activeOptionPos = -1;
                    trigger.removeAttribute('aria-activedescendant');
                    return;
                }
                if (pos < 0 || pos >= optionButtons.length) {
                    return;
                }
                optionButtons.forEach(function (btn, i) {
                    btn.classList.toggle('is-active', i === pos);
                });
                activeOptionPos = pos;
                const activeBtn = optionButtons[pos];
                if (activeBtn) {
                    trigger.setAttribute('aria-activedescendant', activeBtn.id);
                    if (shouldScroll && typeof activeBtn.scrollIntoView === 'function') {
                        activeBtn.scrollIntoView({ block: 'nearest' });
                    }
                }
            }

            function moveActive(delta) {
                if (!optionButtons.length) {
                    return;
                }
                const total = optionButtons.length;
                let pos = activeOptionPos;
                for (let step = 0; step < total; step += 1) {
                    pos = (pos + delta + total) % total;
                    if (!optionButtons[pos].disabled) {
                        setActivePos(pos, true);
                        return;
                    }
                }
            }

            function jumpEdge(toEnd) {
                if (!optionButtons.length) {
                    return;
                }
                if (toEnd) {
                    for (let i = optionButtons.length - 1; i >= 0; i -= 1) {
                        if (!optionButtons[i].disabled) {
                            setActivePos(i, true);
                            return;
                        }
                    }
                } else {
                    for (let i = 0; i < optionButtons.length; i += 1) {
                        if (!optionButtons[i].disabled) {
                            setActivePos(i, true);
                            return;
                        }
                    }
                }
            }

            function buildMenu() {
                menu.innerHTML = '';
                optionButtons = [];
                const currentIdx = getNativeIndex(select);
                let optSeq = 0;

                function appendOption(opt) {
                    if (opt.hidden) {
                        return;
                    }
                    const nativeIdx = opt.index;
                    const optDisabled = !!(opt.disabled || (opt.parentElement && opt.parentElement.tagName === 'OPTGROUP' && opt.parentElement.disabled));
                    const isSelected = nativeIdx === currentIdx;

                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'wi-cs-option' + (isSelected ? ' is-selected' : '') + (optDisabled ? ' is-disabled' : '');
                    btn.id = menuId + '_opt_' + optSeq;
                    optSeq += 1;
                    btn.setAttribute('role', 'option');
                    btn.setAttribute('aria-selected', isSelected ? 'true' : 'false');
                    btn.disabled = optDisabled;
                    btn.setAttribute('data-option-index', String(nativeIdx));

                    const textEl = document.createElement('span');
                    textEl.className = 'wi-cs-option-text';
                    textEl.textContent = opt.textContent.trim();

                    const checkEl = document.createElement('span');
                    checkEl.className = 'wi-cs-check';
                    checkEl.setAttribute('aria-hidden', 'true');
                    checkEl.innerHTML = CHECK_SVG;

                    btn.appendChild(textEl);
                    btn.appendChild(checkEl);

                    btn.addEventListener('mouseenter', function () {
                        if (!btn.disabled) {
                            const idxInList = optionButtons.indexOf(btn);
                            if (idxInList !== -1) {
                                setActivePos(idxInList, false);
                            }
                        }
                    });

                    btn.addEventListener('click', function (ev) {
                        ev.preventDefault();
                        ev.stopPropagation();
                        if (!btn.disabled) {
                            commitOption(nativeIdx);
                        }
                    });

                    menu.appendChild(btn);
                    optionButtons.push(btn);
                }

                Array.from(select.children).forEach(function (child) {
                    if (child.tagName === 'OPTGROUP') {
                        if (child.hidden) {
                            return;
                        }
                        const groupEl = document.createElement('div');
                        groupEl.className = 'wi-cs-group-label';
                        groupEl.setAttribute('role', 'presentation');
                        groupEl.textContent = child.label || '';
                        menu.appendChild(groupEl);
                        Array.from(child.children).forEach(function (subOpt) {
                            if (subOpt.tagName === 'OPTION') {
                                appendOption(subOpt);
                            }
                        });
                    } else if (child.tagName === 'OPTION') {
                        appendOption(child);
                    }
                });
            }

            function positionMenu() {
                if (!isOpen) {
                    return;
                }
                const rect = trigger.getBoundingClientRect();
                const vw = window.innerWidth || document.documentElement.clientWidth || 1024;
                const vh = window.innerHeight || document.documentElement.clientHeight || 768;

                if (rect.width === 0 && rect.height === 0) {
                    close(false);
                    return;
                }
                if (rect.bottom < 0 || rect.top > vh) {
                    close(false);
                    return;
                }

                const gap = 4;
                const margin = 10;
                const minW = Math.round(rect.width);
                const maxW = Math.max(minW, Math.min(vw - margin * 2, 340));

                menu.style.minWidth = minW + 'px';
                menu.style.maxWidth = maxW + 'px';
                menu.style.maxHeight = '280px';
                menu.style.top = '0px';
                menu.style.left = '0px';

                const menuRect = menu.getBoundingClientRect();
                const naturalH = Math.min(menu.scrollHeight + 2, 280);
                const spaceBelow = vh - rect.bottom - gap - margin;
                const spaceAbove = rect.top - gap - margin;
                const openAbove = spaceBelow < Math.min(naturalH, 200) && spaceAbove > spaceBelow;

                const availH = Math.max(120, Math.min(280, openAbove ? spaceAbove : spaceBelow));
                menu.style.maxHeight = availH + 'px';
                const finalH = Math.min(naturalH, availH);

                let top = openAbove ? (rect.top - gap - finalH) : (rect.bottom + gap);
                if (top < margin) {
                    top = margin;
                }

                const menuW = Math.max(minW, Math.min(menuRect.width || minW, maxW));
                let left = rect.left;
                if (left + menuW > vw - margin) {
                    left = Math.max(margin, vw - margin - menuW);
                }
                if (left < margin) {
                    left = margin;
                }

                menu.style.top = Math.round(top) + 'px';
                menu.style.left = Math.round(left) + 'px';
                menu.classList.toggle('is-above', openAbove);
            }

            function open() {
                if (select.disabled || isOpen) {
                    return;
                }
                if (activeInstance && activeInstance !== inst) {
                    activeInstance.close(false);
                }
                buildMenu();
                isOpen = true;
                activeInstance = inst;
                wrapper.classList.add('is-open');
                trigger.setAttribute('aria-expanded', 'true');

                if (usePopover) {
                    try {
                        menu.showPopover();
                    } catch (err) {
                        menu.hidden = false;
                    }
                } else {
                    menu.hidden = false;
                }

                positionMenu();
                menu.classList.add('is-open');
                focusSafe(trigger);

                let selectedPos = -1;
                const curIdx = String(getNativeIndex(select));
                for (let i = 0; i < optionButtons.length; i += 1) {
                    if (optionButtons[i].getAttribute('data-option-index') === curIdx && !optionButtons[i].disabled) {
                        selectedPos = i;
                        break;
                    }
                }
                if (selectedPos === -1) {
                    for (let i = 0; i < optionButtons.length; i += 1) {
                        if (!optionButtons[i].disabled) {
                            selectedPos = i;
                            break;
                        }
                    }
                }
                if (selectedPos !== -1) {
                    setActivePos(selectedPos, true);
                }
            }

            function close(restoreFocus) {
                if (!isOpen) {
                    return;
                }
                isOpen = false;
                if (activeInstance === inst) {
                    activeInstance = null;
                }
                wrapper.classList.remove('is-open');
                menu.classList.remove('is-open');
                trigger.setAttribute('aria-expanded', 'false');
                trigger.removeAttribute('aria-activedescendant');

                if (usePopover) {
                    try {
                        menu.hidePopover();
                    } catch (err) {
                        menu.hidden = true;
                    }
                } else {
                    menu.hidden = true;
                }

                if (restoreFocus) {
                    focusSafe(trigger);
                }
            }

            function commitOption(nativeIdx) {
                const prevIdx = getNativeIndex(select);
                if (nativeIdx !== prevIdx) {
                    setNativeIndex(select, nativeIdx);
                    syncTrigger();
                    close(true);
                    select.dispatchEvent(new Event('input', { bubbles: true }));
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                } else {
                    syncTrigger();
                    close(true);
                }
            }

            function handleTypeahead(ch) {
                if (typeaheadTimer) {
                    clearTimeout(typeaheadTimer);
                }
                typeaheadBuf += ch.toLowerCase();
                typeaheadTimer = setTimeout(function () {
                    typeaheadBuf = '';
                }, 550);

                if (isOpen) {
                    const start = activeOptionPos >= 0 ? activeOptionPos + 1 : 0;
                    for (let i = 0; i < optionButtons.length; i += 1) {
                        const pos = (start + i) % optionButtons.length;
                        const btn = optionButtons[pos];
                        if (!btn.disabled && btn.textContent.trim().toLowerCase().indexOf(typeaheadBuf) === 0) {
                            setActivePos(pos, true);
                            return;
                        }
                    }
                } else {
                    const opts = Array.from(select.options);
                    const start = Math.max(0, getNativeIndex(select) + 1);
                    for (let i = 0; i < opts.length; i += 1) {
                        const idx = (start + i) % opts.length;
                        const opt = opts[idx];
                        if (!opt.disabled && !opt.hidden && opt.textContent.trim().toLowerCase().indexOf(typeaheadBuf) === 0) {
                            commitOption(idx);
                            return;
                        }
                    }
                }
            }

            function handleKeydown(ev) {
                if (select.disabled) {
                    return;
                }
                const key = ev.key;
                if (key === 'ArrowDown') {
                    ev.preventDefault();
                    if (!isOpen) {
                        open();
                    } else {
                        moveActive(1);
                    }
                    return;
                }
                if (key === 'ArrowUp') {
                    ev.preventDefault();
                    if (!isOpen) {
                        open();
                    } else {
                        moveActive(-1);
                    }
                    return;
                }
                if (key === 'Home' && isOpen) {
                    ev.preventDefault();
                    jumpEdge(false);
                    return;
                }
                if (key === 'End' && isOpen) {
                    ev.preventDefault();
                    jumpEdge(true);
                    return;
                }
                if (key === 'Enter' || key === ' ') {
                    ev.preventDefault();
                    if (!isOpen) {
                        open();
                    } else if (activeOptionPos >= 0 && optionButtons[activeOptionPos]) {
                        const targetIdx = parseInt(optionButtons[activeOptionPos].getAttribute('data-option-index') || '-1', 10);
                        if (targetIdx >= 0) {
                            commitOption(targetIdx);
                        }
                    }
                    return;
                }
                if (key === 'Escape' && isOpen) {
                    ev.preventDefault();
                    ev.stopPropagation();
                    close(true);
                    return;
                }
                if (key === 'Tab' && isOpen) {
                    close(false);
                    return;
                }
                if (key && key.length === 1 && !ev.ctrlKey && !ev.metaKey && !ev.altKey) {
                    handleTypeahead(key);
                }
            }

            trigger.addEventListener('click', function (ev) {
                ev.preventDefault();
                if (isOpen) {
                    close(false);
                } else {
                    open();
                }
            });

            trigger.addEventListener('keydown', handleKeydown);
            menu.addEventListener('keydown', handleKeydown);

            select.addEventListener('change', syncTrigger);
            select.addEventListener('focus', function () {
                focusSafe(trigger);
            });

            if (valueDesc && valueDesc.get && valueDesc.set) {
                try {
                    Object.defineProperty(select, 'value', {
                        configurable: true,
                        get: function () {
                            return valueDesc.get.call(this);
                        },
                        set: function (val) {
                            valueDesc.set.call(this, val);
                            syncTrigger();
                        }
                    });
                } catch (err) {
                    // 忽略无法重定义的情况
                }
            }

            if (indexDesc && indexDesc.get && indexDesc.set) {
                try {
                    Object.defineProperty(select, 'selectedIndex', {
                        configurable: true,
                        get: function () {
                            return indexDesc.get.call(this);
                        },
                        set: function (idx) {
                            indexDesc.set.call(this, idx);
                            syncTrigger();
                        }
                    });
                } catch (err) {
                    // 忽略无法重定义的情况
                }
            }

            let attrObserver = null;
            if (typeof MutationObserver !== 'undefined') {
                attrObserver = new MutationObserver(function () {
                    syncTrigger();
                });
                attrObserver.observe(select, {
                    attributes: true,
                    attributeFilter: ['disabled'],
                    childList: true,
                    subtree: true
                });
            }

            const inst = {
                select: select,
                wrapper: wrapper,
                trigger: trigger,
                menu: menu,
                attrObserver: attrObserver,
                sync: syncTrigger,
                open: open,
                close: close,
                position: positionMenu
            };

            select._wiCs = inst;
            instances.add(inst);
            syncTrigger();
            return inst;
        }

        function enhanceAll(root) {
            const scope = root && root.querySelectorAll ? root : document;
            scope.querySelectorAll('select').forEach(enhanceSelect);
        }

        closeActiveSelectFn = function () {
            if (activeInstance) {
                activeInstance.close(true);
                return true;
            }
            return false;
        };

        document.addEventListener('pointerdown', function (ev) {
            if (!activeInstance) {
                return;
            }
            if (activeInstance.wrapper.contains(ev.target) || activeInstance.menu.contains(ev.target)) {
                return;
            }
            activeInstance.close(false);
        });

        document.addEventListener('click', function (ev) {
            const lbl = ev.target && ev.target.closest ? ev.target.closest('label[for]') : null;
            if (!lbl) {
                return;
            }
            const forId = lbl.getAttribute('for');
            if (!forId) {
                return;
            }
            const target = document.getElementById(forId);
            if (target && target._wiCs) {
                ev.preventDefault();
                focusSafe(target._wiCs.trigger);
            }
        });

        document.addEventListener('reset', function (ev) {
            const form = ev.target;
            if (!form || form.tagName !== 'FORM') {
                return;
            }
            setTimeout(function () {
                form.querySelectorAll('select').forEach(function (sel) {
                    if (sel._wiCs) {
                        sel._wiCs.sync();
                    }
                });
            }, 0);
        }, true);

        window.addEventListener('resize', function () {
            if (activeInstance) {
                activeInstance.position();
            }
        }, { passive: true });

        window.addEventListener('scroll', function (ev) {
            if (!activeInstance) {
                return;
            }
            if (ev.target && activeInstance.menu.contains(ev.target)) {
                return;
            }
            activeInstance.position();
        }, { passive: true, capture: true });

        enhanceAll(document);

        if (typeof MutationObserver !== 'undefined' && document.body) {
            let pendingScan = false;
            const domObserver = new MutationObserver(function () {
                if (pendingScan) {
                    return;
                }
                pendingScan = true;
                Promise.resolve().then(function () {
                    pendingScan = false;
                    instances.forEach(function (inst) {
                        if (!document.body.contains(inst.select)) {
                            cleanupInstance(inst);
                        }
                    });
                    enhanceAll(document);
                });
            });
            domObserver.observe(document.body, { childList: true, subtree: true });
        }

        window.WiThemeSelect = {
            enhance: enhanceSelect,
            enhanceAll: enhanceAll,
            refresh: function (sel) {
                if (sel && sel._wiCs) {
                    sel._wiCs.sync();
                } else {
                    instances.forEach(function (inst) {
                        inst.sync();
                    });
                }
            }
        };
    }

    function onKeydown(event) {
        if (event.key !== 'Escape' && event.key !== 'Esc' && event.keyCode !== 27) {
            return;
        }

        if (closeActiveSelectFn()) {
            event.preventDefault();
            return;
        }

        const authModal = document.getElementById('authModal');
        if (authModal && !authModal.hidden) {
            event.preventDefault();
            closeAuthFn();
            return;
        }

        const overlay = document.getElementById('searchOverlay');
        if (overlay && overlay.classList.contains('is-open')) {
            event.preventDefault();
            closeSearchFn();
            return;
        }

        const userMenu = document.getElementById('headerUserMenu');
        if (userMenu && userMenu.classList.contains('is-open')) {
            userMenu.classList.remove('is-open');
            const userBtn = document.getElementById('headerUserToggle');
            if (userBtn) {
                userBtn.setAttribute('aria-expanded', 'false');
            }
            return;
        }

        if (document.body.classList.contains('nav-open')) {
            event.preventDefault();
            closeNavFn();
        }
    }

    function init() {
        initTheme();
        initScroll();
        initSearch();
        initNav();
        initAuthModal();
        initActivity();
        initTabs();
        initLoadMore();
        initCarousel();
        initToc();
        initCodeCopy();
        initCopy();
        initInlineProbes();
        initAnchors();
        initCustomSelects();
        document.addEventListener('keydown', onKeydown);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

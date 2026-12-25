/**
 * WiBlog 首页专用前端交互模块（ripro-home.js）
 *
 * 原生 JavaScript，零第三方依赖，独立打包为 home.min.js（仅在首页加载）。
 * 全局模块（公告弹窗、多语言、验证码、底栏搜索、分类搜索提交）已迁至 ripro-chrome.js。
 * 涵盖首页 6 大交互：
 * 1. Hero 原生 Canvas 2D 四动效（waves / clouds / net / halo，帧率节流 + 平方距离优化）
 * 2. 幻灯片平滑轮播（自动播放/暂停/触摸滑动/圆点/箭头，resize 防抖）
 * 3. 分类 BOX 横向轮播控制（scroll/resize rAF 节流）
 * 4. 首页最新文章分类 Tab AJAX 无刷新切换（do=home-cat-posts + 初始快照缓存）
 * 5. 自定义参数网站动态轮播（autoplay / interval_ms）
 * 6. 网站统计数字入视口滚动递增动画（锁定最小宽度防 CLS + 首屏可见免回弹）
 */
(function () {
    'use strict';

    var cfg = window.WiBlogConfig || {};
    var ACTION_URL = (typeof cfg.actionUrl === 'string' && cfg.actionUrl) ? cfg.actionUrl : '/action/wiadmin';

    function buildAction(doName, query) {
        var sep = ACTION_URL.indexOf('?') === -1 ? '?' : '&';
        var url = ACTION_URL + sep + 'do=' + encodeURIComponent(doName);
        if (query) {
            url += '&' + query;
        }
        return url;
    }

    function prefersReducedMotion() {
        return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    }

    function debounce(fn, wait) {
        var timer = null;
        return function () {
            if (timer !== null) {
                window.clearTimeout(timer);
            }
            timer = window.setTimeout(function () {
                timer = null;
                fn();
            }, wait);
        };
    }

    function hexToRgb(hex, fallback) {
        var h = String(hex || '').replace('#', '').trim();
        if (h.length === 3) {
            h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2];
        }
        if (h.length !== 6 || !/^[0-9a-fA-F]{6}$/.test(h)) {
            return fallback || [59, 130, 246];
        }
        return [
            parseInt(h.slice(0, 2), 16),
            parseInt(h.slice(2, 4), 16),
            parseInt(h.slice(4, 6), 16)
        ];
    }

    /* ---------------------------------------------------------------------
     * 1. Hero 原生 Canvas 2D 动效（waves / clouds / net / halo）
     * ------------------------------------------------------------------ */
    function initHeroCanvasFx() {
        if (prefersReducedMotion()) {
            return;
        }
        var canvases = Array.prototype.slice.call(document.querySelectorAll('canvas[data-hero-fx]'));
        if (!canvases.length) {
            return;
        }

        var isMobile = window.innerWidth < 768;
        canvases.forEach(function (canvas) {
            if (isMobile && canvas.getAttribute('data-mobile-fallback') === '1') {
                return;
            }
            var ctx = canvas.getContext && canvas.getContext('2d');
            if (!ctx) {
                return;
            }

            var mode = canvas.getAttribute('data-hero-fx') || 'waves';
            var bgHex = canvas.getAttribute('data-bg-color') || '#1e3a8a';
            var acRgb = hexToRgb(canvas.getAttribute('data-accent-color') || '#60a5fa', [96, 165, 250]);
            var rgbPrefix = 'rgba(' + acRgb[0] + ',' + acRgb[1] + ',' + acRgb[2] + ',';
            var w = 0;
            var h = 0;
            var dpr = Math.min(window.devicePixelRatio || 1, 2);
            var running = true;
            var visible = true;
            var rafId = 0;
            var lastTs = 0;
            var FRAME_INTERVAL = 33; // ~30fps cap for low GPU/battery overhead
            var MAX_DIST_SQ = 16900; // 130^2 (avoids Math.sqrt on non-connecting pairs)
            var t = 0;

            var nodes = [];
            function initNodes() {
                nodes = [];
                var count = mode === 'net' ? 42 : (mode === 'clouds' ? 14 : 24);
                for (var i = 0; i < count; i++) {
                    nodes.push({
                        x: Math.random() * w,
                        y: Math.random() * h,
                        vx: (Math.random() - 0.5) * (mode === 'clouds' ? 0.5 : 1.0),
                        vy: (Math.random() - 0.5) * (mode === 'clouds' ? 0.3 : 1.0),
                        r: mode === 'clouds' ? (60 + Math.random() * 110) : (2 + Math.random() * 2.5)
                    });
                }
            }

            function resize() {
                var rect = canvas.getBoundingClientRect();
                var nextW = Math.max(1, Math.floor(rect.width));
                var nextH = Math.max(1, Math.floor(rect.height));
                if (nextW === w && nextH === h) {
                    return;
                }
                w = nextW;
                h = nextH;
                canvas.width = Math.floor(w * dpr);
                canvas.height = Math.floor(h * dpr);
                ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
                initNodes();
            }

            function drawFrame(ts) {
                if (!running || !visible || document.hidden) {
                    rafId = 0;
                    return;
                }
                rafId = window.requestAnimationFrame(drawFrame);
                if (lastTs && (ts - lastTs) < FRAME_INTERVAL) {
                    return;
                }
                lastTs = ts || 0;
                t += 0.024;
                ctx.fillStyle = bgHex;
                ctx.fillRect(0, 0, w, h);

                if (mode === 'waves') {
                    for (var layer = 0; layer < 4; layer++) {
                        ctx.beginPath();
                        var baseY = h * (0.48 + layer * 0.12);
                        var amp = 16 + layer * 8;
                        ctx.moveTo(0, h);
                        for (var x = 0; x <= w; x += 24) {
                            var y = baseY + Math.sin(x * 0.006 + t * (1 + layer * 0.25) + layer * 1.4) * amp;
                            ctx.lineTo(x, y);
                        }
                        ctx.lineTo(w, h);
                        ctx.closePath();
                        ctx.fillStyle = rgbPrefix + (0.09 + layer * 0.05) + ')';
                        ctx.fill();
                    }
                } else if (mode === 'clouds') {
                    for (var c = 0; c < nodes.length; c++) {
                        var cl = nodes[c];
                        cl.x += cl.vx;
                        cl.y += cl.vy;
                        if (cl.x < -cl.r) cl.x = w + cl.r;
                        if (cl.x > w + cl.r) cl.x = -cl.r;
                        if (cl.y < -cl.r) cl.y = h + cl.r;
                        if (cl.y > h + cl.r) cl.y = -cl.r;
                        var grad = ctx.createRadialGradient(cl.x, cl.y, 0, cl.x, cl.y, cl.r);
                        grad.addColorStop(0, rgbPrefix + '0.24)');
                        grad.addColorStop(1, rgbPrefix + '0)');
                        ctx.fillStyle = grad;
                        ctx.beginPath();
                        ctx.arc(cl.x, cl.y, cl.r, 0, Math.PI * 2);
                        ctx.fill();
                    }
                } else if (mode === 'halo') {
                    for (var k = 0; k < 3; k++) {
                        var cx = w * (0.28 + k * 0.22) + Math.cos(t * (0.7 + k * 0.2) + k) * (w * 0.12);
                        var cy = h * 0.5 + Math.sin(t * (0.6 + k * 0.25) + k * 2) * (h * 0.2);
                        var rad = Math.max(w, h) * (0.35 + k * 0.08);
                        var g = ctx.createRadialGradient(cx, cy, 0, cx, cy, rad);
                        g.addColorStop(0, rgbPrefix + '0.32)');
                        g.addColorStop(0.5, rgbPrefix + '0.10)');
                        g.addColorStop(1, rgbPrefix + '0)');
                        ctx.fillStyle = g;
                        ctx.fillRect(0, 0, w, h);
                    }
                } else {
                    // net: 平方距离过滤（消除非相邻点 Math.sqrt 开销）
                    ctx.fillStyle = rgbPrefix + '0.72)';
                    ctx.lineWidth = 1;
                    for (var i = 0; i < nodes.length; i++) {
                        var p = nodes[i];
                        p.x += p.vx;
                        p.y += p.vy;
                        if (p.x < 0 || p.x > w) p.vx *= -1;
                        if (p.y < 0 || p.y > h) p.vy *= -1;
                        ctx.beginPath();
                        ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
                        ctx.fill();
                        for (var j = i + 1; j < nodes.length; j++) {
                            var q = nodes[j];
                            var dx = p.x - q.x;
                            var dy = p.y - q.y;
                            var distSq = dx * dx + dy * dy;
                            if (distSq < MAX_DIST_SQ) {
                                var alpha = (1 - distSq / MAX_DIST_SQ) * 0.32;
                                ctx.strokeStyle = rgbPrefix + alpha.toFixed(2) + ')';
                                ctx.beginPath();
                                ctx.moveTo(p.x, p.y);
                                ctx.lineTo(q.x, q.y);
                                ctx.stroke();
                            }
                        }
                    }
                }
            }

            function start() {
                if (!rafId && visible && !document.hidden) {
                    lastTs = 0;
                    rafId = window.requestAnimationFrame(drawFrame);
                }
            }

            resize();
            window.addEventListener('resize', debounce(resize, 150), { passive: true });
            document.addEventListener('visibilitychange', function () {
                if (!document.hidden) start();
            });
            if (typeof window.IntersectionObserver === 'function') {
                var io = new window.IntersectionObserver(function (entries) {
                    visible = !!(entries[0] && entries[0].isIntersecting);
                    if (visible) start();
                }, { threshold: 0.05 });
                io.observe(canvas);
            }
            start();
        });
    }

    /* ---------------------------------------------------------------------
     * 2. 幻灯片轮播（.wi-slider）
     * ------------------------------------------------------------------ */
    function initSliders() {
        var sliders = Array.prototype.slice.call(document.querySelectorAll('[data-wi-slider]'));
        sliders.forEach(function (root) {
            var track = root.querySelector('[data-slider-track]');
            var slides = Array.prototype.slice.call(root.querySelectorAll('.wi-slide'));
            if (!track || slides.length <= 1) {
                return;
            }

            var prevBtn = root.querySelector('[data-slider-prev]');
            var nextBtn = root.querySelector('[data-slider-next]');
            var dots = Array.prototype.slice.call(root.querySelectorAll('[data-slider-dot]'));
            var autoplay = root.getAttribute('data-autoplay') === '1' && !prefersReducedMotion();
            var interval = Math.max(2000, parseInt(root.getAttribute('data-interval') || '5000', 10) || 5000);
            var loop = root.getAttribute('data-loop') === '1';
            var desktopItems = Math.max(1, Math.min(3, parseInt(root.getAttribute('data-items') || '1', 10) || 1));

            var index = 0;
            var timer = null;
            var paused = false;

            function getPerView() {
                return window.innerWidth < 768 ? 1 : desktopItems;
            }

            function maxIndex() {
                return Math.max(0, slides.length - getPerView());
            }

            function goTo(nextIdx) {
                var max = maxIndex();
                if (nextIdx > max) {
                    index = loop ? 0 : max;
                } else if (nextIdx < 0) {
                    index = loop ? max : 0;
                } else {
                    index = nextIdx;
                }
                var stepPct = 100 / getPerView();
                track.style.transform = 'translateX(-' + (index * stepPct) + '%)';
                dots.forEach(function (dot, i) {
                    var active = i === index;
                    dot.classList.toggle('is-active', active);
                    dot.setAttribute('aria-selected', active ? 'true' : 'false');
                });
            }

            function stop() {
                if (timer !== null) {
                    window.clearInterval(timer);
                    timer = null;
                }
            }

            function start() {
                if (!autoplay || paused || timer !== null) {
                    return;
                }
                timer = window.setInterval(function () {
                    if (!document.hidden) {
                        goTo(index + 1);
                    }
                }, interval);
            }

            if (prevBtn) {
                prevBtn.addEventListener('click', function () {
                    goTo(index - 1);
                    stop();
                    start();
                });
            }
            if (nextBtn) {
                nextBtn.addEventListener('click', function () {
                    goTo(index + 1);
                    stop();
                    start();
                });
            }
            dots.forEach(function (dot) {
                dot.addEventListener('click', function () {
                    var idx = parseInt(dot.getAttribute('data-slider-dot') || '0', 10) || 0;
                    goTo(idx);
                    stop();
                    start();
                });
            });

            root.addEventListener('mouseenter', function () { paused = true; stop(); });
            root.addEventListener('mouseleave', function () { paused = false; start(); });

            // 触摸滑动支持
            var touchStartX = 0;
            root.addEventListener('touchstart', function (e) {
                if (e.touches && e.touches.length === 1) {
                    touchStartX = e.touches[0].clientX;
                }
            }, { passive: true });
            root.addEventListener('touchend', function (e) {
                if (!e.changedTouches || !e.changedTouches.length) return;
                var dx = e.changedTouches[0].clientX - touchStartX;
                if (Math.abs(dx) > 40) {
                    goTo(dx < 0 ? index + 1 : index - 1);
                    stop();
                    start();
                }
            }, { passive: true });

            window.addEventListener('resize', debounce(function () { goTo(index); }, 120), { passive: true });
            goTo(0);
            start();
        });
    }

    /* ---------------------------------------------------------------------
     * 3. 分类 BOX 横向轮播按钮（rAF 节流防滚动布局抖动）
     * ------------------------------------------------------------------ */
    function initCatCarousels() {
        var wraps = Array.prototype.slice.call(document.querySelectorAll('[data-cat-carousel]'));
        wraps.forEach(function (wrap) {
            var track = wrap.querySelector('[data-carousel-track]');
            var prev = wrap.querySelector('[data-carousel-prev]');
            var next = wrap.querySelector('[data-carousel-next]');
            if (!track) return;

            var rafPending = false;
            function syncBtns() {
                rafPending = false;
                var sl = track.scrollLeft;
                var cw = track.clientWidth;
                var sw = track.scrollWidth;
                if (prev) prev.disabled = sl <= 2;
                if (next) next.disabled = (sl + cw) >= (sw - 2);
            }

            function scheduleSync() {
                if (rafPending) return;
                rafPending = true;
                window.requestAnimationFrame(syncBtns);
            }

            if (prev) {
                prev.addEventListener('click', function () {
                    track.scrollBy({ left: -Math.max(240, track.clientWidth * 0.7), behavior: 'smooth' });
                });
            }
            if (next) {
                next.addEventListener('click', function () {
                    track.scrollBy({ left: Math.max(240, track.clientWidth * 0.7), behavior: 'smooth' });
                });
            }
            track.addEventListener('scroll', scheduleSync, { passive: true });
            window.addEventListener('resize', scheduleSync, { passive: true });
            syncBtns();
        });
    }

    /* ---------------------------------------------------------------------
     * 4. 首页最新文章分类 Tab AJAX 无刷新切换（do=home-cat-posts）
     * ------------------------------------------------------------------ */
    function initAjaxPostTabs() {
        var groups = Array.prototype.slice.call(document.querySelectorAll('[data-post-tabs-ajax="1"]'));
        if (!groups.length || typeof window.fetch !== 'function') {
            return;
        }

        groups.forEach(function (tabsRoot) {
            var targetSel = tabsRoot.getAttribute('data-target') || '#postGrid';
            var moreSel = tabsRoot.getAttribute('data-more-wrap') || '';
            var grid = document.querySelector(targetSel);
            if (!grid) return;

            var moreWrap = moreSel ? document.querySelector(moreSel) : null;
            var limit = tabsRoot.getAttribute('data-limit') || '12';
            var style = tabsRoot.getAttribute('data-style') || 'grid';
            var exclude = tabsRoot.getAttribute('data-exclude') || '';
            var tabs = Array.prototype.slice.call(tabsRoot.querySelectorAll('.tab'));

            var initialGridHtml = grid.innerHTML;
            var initialMoreHtml = moreWrap ? moreWrap.innerHTML : '';
            var initialMoreHidden = moreWrap ? moreWrap.hidden : true;
            var cache = { all: { html: initialGridHtml, catUrl: '', isInitial: true } };
            var activeAbort = null;

            function setNodesFromHtml(container, htmlStr) {
                while (container.firstChild) {
                    container.removeChild(container.firstChild);
                }
                if (!htmlStr) return;
                var parser = new window.DOMParser();
                var doc = parser.parseFromString('<div>' + htmlStr + '</div>', 'text/html');
                var holder = doc.body.firstChild;
                if (holder) {
                    while (holder.firstChild) {
                        container.appendChild(document.adoptNode(holder.firstChild));
                    }
                }
            }

            function renderResult(catKey, entry) {
                if (entry.isInitial) {
                    setNodesFromHtml(grid, initialGridHtml);
                    if (moreWrap) {
                        setNodesFromHtml(moreWrap, initialMoreHtml);
                        moreWrap.hidden = initialMoreHidden;
                    }
                    return;
                }
                if (!entry.html) {
                    while (grid.firstChild) grid.removeChild(grid.firstChild);
                    var empty = document.createElement('p');
                    empty.className = 'post-empty';
                    empty.setAttribute('role', 'status');
                    empty.textContent = '该分类下暂无文章';
                    grid.appendChild(empty);
                } else {
                    setNodesFromHtml(grid, entry.html);
                }
                if (moreWrap) {
                    while (moreWrap.firstChild) moreWrap.removeChild(moreWrap.firstChild);
                    if (entry.catUrl) {
                        var link = document.createElement('a');
                        link.className = 'btn btn-ghost';
                        link.href = entry.catUrl;
                        link.textContent = '查看更多该分类文章 →';
                        moreWrap.appendChild(link);
                        moreWrap.hidden = false;
                    } else {
                        moreWrap.hidden = true;
                    }
                }
            }

            tabsRoot.addEventListener('click', function (event) {
                var tab = event.target.closest('.tab');
                if (!tab || !tabsRoot.contains(tab)) return;
                event.preventDefault();

                var cat = (tab.getAttribute('data-filter') || 'all').trim() || 'all';
                tabs.forEach(function (t) {
                    var active = t === tab;
                    t.classList.toggle('is-active', active);
                    t.setAttribute('aria-selected', active ? 'true' : 'false');
                });

                if (cache[cat]) {
                    renderResult(cat, cache[cat]);
                    return;
                }

                if (activeAbort) {
                    activeAbort.abort();
                    activeAbort = null;
                }
                var controller = typeof window.AbortController === 'function' ? new window.AbortController() : null;
                activeAbort = controller;

                grid.classList.add('is-loading');
                var query = 'cat=' + encodeURIComponent(cat)
                    + '&page=1&limit=' + encodeURIComponent(limit)
                    + '&style=' + encodeURIComponent(style)
                    + (exclude ? '&exclude=' + encodeURIComponent(exclude) : '');

                var fetchOpts = {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                };
                if (controller) fetchOpts.signal = controller.signal;

                window.fetch(buildAction('home-cat-posts', query), fetchOpts)
                    .then(function (resp) { return resp.ok ? resp.json() : null; })
                    .then(function (data) {
                        if (!data || !data.ok) {
                            throw new Error('fallback');
                        }
                        cache[cat] = {
                            html: typeof data.html === 'string' ? data.html : '',
                            catUrl: typeof data.cat_url === 'string' && data.cat_url
                                ? data.cat_url
                                : (cat !== 'all' ? ((cfg.siteUrl || '/').replace(/\/+$/, '') + '/category/' + encodeURIComponent(cat) + '/') : ''),
                            isInitial: false
                        };
                        renderResult(cat, cache[cat]);
                    })
                    .catch(function (err) {
                        if (err && err.name === 'AbortError') return;
                        renderResult('all', cache.all);
                        var cards = Array.prototype.slice.call(grid.querySelectorAll('.post-card'));
                        cards.forEach(function (card) {
                            var catsStr = ' ' + (card.getAttribute('data-cats') || '').replace(/\s+/g, ' ') + ' ';
                            card.classList.toggle('is-hidden', cat !== 'all' && catsStr.indexOf(' ' + cat + ' ') === -1);
                        });
                    })
                    .finally(function () {
                        grid.classList.remove('is-loading');
                    });
            });
        });
    }

    /* ---------------------------------------------------------------------
     * 5. 自定义参数网站动态轮播（autoplay=0 或自定义 interval_ms）
     * ------------------------------------------------------------------ */
    function initCustomActivity() {
        var roots = Array.prototype.slice.call(document.querySelectorAll('[data-activity-custom="1"]'));
        roots.forEach(function (container) {
            var track = container.querySelector('[data-activity-track]');
            if (!track) return;
            var items = Array.prototype.slice.call(track.querySelectorAll('.activity-item'));
            var prevBtn = container.querySelector('[data-activity-prev]');
            var nextBtn = container.querySelector('[data-activity-next]');
            if (items.length <= 1) return;

            var autoplay = container.getAttribute('data-autoplay') === '1';
            var interval = Math.max(2000, parseInt(container.getAttribute('data-interval') || '4000', 10) || 4000);
            var current = 0;
            var timer = null;

            function show(next) {
                var idx = ((next % items.length) + items.length) % items.length;
                items[current].classList.remove('is-active');
                items[idx].classList.add('is-active');
                current = idx;
            }

            function start() {
                if (!autoplay || timer !== null) return;
                timer = window.setInterval(function () {
                    if (!document.hidden) show(current + 1);
                }, interval);
            }

            function stop() {
                if (timer !== null) {
                    window.clearInterval(timer);
                    timer = null;
                }
            }

            if (prevBtn) prevBtn.addEventListener('click', function () { show(current - 1); stop(); start(); });
            if (nextBtn) nextBtn.addEventListener('click', function () { show(current + 1); stop(); start(); });
            container.addEventListener('mouseenter', stop);
            container.addEventListener('mouseleave', start);
            start();
        });
    }

    /* ---------------------------------------------------------------------
     * 6. 网站统计数字入视口滚动递增动画（锁定最小宽度 + 首屏可见免回弹，零 CLS）
     * ------------------------------------------------------------------ */
    function initStatsCounter() {
        if (prefersReducedMotion()) {
            return;
        }
        var els = Array.prototype.slice.call(document.querySelectorAll('[data-count-target]'));
        if (!els.length) return;

        var vh = window.innerHeight || 900;
        var deferredEls = [];
        els.forEach(function (el) {
            var rect = el.getBoundingClientRect();
            // 首屏内已展示的统计值直接保持 SSR 终值，避免跳回 0 引发首屏回弹与 CLS
            if (rect.top < vh && rect.bottom > 0) {
                return;
            }
            deferredEls.push(el);
        });

        if (!deferredEls.length) {
            return;
        }

        function animateEl(el) {
            var target = parseInt(el.getAttribute('data-count-target') || '0', 10);
            if (!target || target <= 0) return;
            var useComma = el.getAttribute('data-count-comma') === '1';
            // 锁定终值宽度，递增期间零宽度变化（CLS = 0）
            var w = el.getBoundingClientRect().width;
            if (w > 0) {
                el.style.minWidth = Math.ceil(w) + 'px';
            }
            var duration = 900;
            var startTime = null;

            function step(ts) {
                if (startTime === null) startTime = ts;
                var progress = Math.min(1, (ts - startTime) / duration);
                var eased = 1 - Math.pow(1 - progress, 3);
                var val = Math.round(target * eased);
                el.textContent = useComma ? val.toLocaleString('en-US') : String(val);
                if (progress < 1) {
                    window.requestAnimationFrame(step);
                }
            }
            window.requestAnimationFrame(step);
        }

        if (typeof window.IntersectionObserver === 'function') {
            var io = new window.IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (entry.isIntersecting) {
                        animateEl(entry.target);
                        io.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.25 });
            deferredEls.forEach(function (el) { io.observe(el); });
        }
    }

    function boot() {
        initHeroCanvasFx();
        initSliders();
        initCatCarousels();
        initAjaxPostTabs();
        initCustomActivity();
        initStatsCounter();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();

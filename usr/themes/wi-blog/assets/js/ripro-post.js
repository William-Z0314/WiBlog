/**
 * WiBlog 文章详情页 RiPro 增强脚本（ripro-post.js）
 * 零外部 CDN / 零第三方 JS 依赖 · 合入 post-enhance.min.js
 *
 * 功能：
 * 1. 文章收藏 / 取消收藏 AJAX（POST /action/wiadmin?do=post-fav，401 自动唤起前台登录 Modal）
 * 2. 点击按需动态加载分享海报模块（poster.min.js，将 QR 编码器与 Canvas 绘图完全移出首屏载荷）
 * 3. FAQ Tab 锚点兼容（#tab-faq / #faq）
 */
(function () {
    'use strict';

    function buildActionUrl(doName, query) {
        var base = (window.WiBlogConfig && window.WiBlogConfig.actionUrl)
            ? String(window.WiBlogConfig.actionUrl)
            : '/action/wiadmin';
        var clean = base.replace(/\/+$/, '');
        var sep = clean.indexOf('?') === -1 ? '?' : '&';
        var url = clean + sep + 'do=' + encodeURIComponent(doName);
        if (query) {
            url += '&' + query;
        }
        return url;
    }

    function showToast(message) {
        if (window.WiPostUtil && typeof window.WiPostUtil.showToast === 'function') {
            window.WiPostUtil.showToast(message);
            return;
        }
        if (!message || !document.body) {
            return;
        }
        var toastNode = document.querySelector('.wi-post-toast');
        if (!toastNode) {
            toastNode = document.createElement('div');
            toastNode.className = 'wi-post-toast';
            toastNode.setAttribute('role', 'status');
            toastNode.setAttribute('aria-live', 'polite');
            document.body.appendChild(toastNode);
        }
        toastNode.textContent = String(message);
        window.requestAnimationFrame(function () {
            toastNode.classList.add('is-visible');
        });
        window.setTimeout(function () {
            toastNode.classList.remove('is-visible');
        }, 2300);
    }

    function openLoginModalGracefully(message) {
        showToast(message || '请先登录后再收藏');
        var authModal = document.getElementById('authModal');
        if (!authModal) {
            return;
        }
        var existingTrigger = document.querySelector('[data-auth-open="login"], [data-auth-open]');
        if (existingTrigger && typeof existingTrigger.click === 'function') {
            existingTrigger.click();
            return;
        }
        var proxy = document.createElement('button');
        proxy.type = 'button';
        proxy.setAttribute('data-auth-open', 'login');
        proxy.style.display = 'none';
        document.body.appendChild(proxy);
        proxy.click();
        document.body.removeChild(proxy);
    }

    /* =================================================================
     * 1. 文章收藏 / 取消收藏 AJAX（POST /action/wiadmin?do=post-fav）
     * ================================================================= */
    function initPostFav() {
        var buttons = document.querySelectorAll('.wi-fav-btn[data-fav-cid]');
        if (!buttons.length || typeof window.fetch !== 'function') {
            return;
        }

        function syncFavUi(cid, favorited, favsCount) {
            var countNum = Number(favsCount);
            var hasCount = isFinite(countNum) && countNum >= 0;
            var countPlain = hasCount ? String(Math.floor(countNum)) : null;
            var countFmt = hasCount ? Math.floor(countNum).toLocaleString('en-US') : null;

            document.querySelectorAll('.wi-fav-btn[data-fav-cid="' + cid + '"]').forEach(function (btn) {
                btn.classList.toggle('is-faved', !!favorited);
                btn.setAttribute('aria-pressed', favorited ? 'true' : 'false');
                btn.setAttribute('aria-label', favorited ? '取消收藏' : '收藏这篇文章');
                var label = btn.querySelector('.wi-fav-label');
                if (label) {
                    label.textContent = favorited ? '已收藏' : '收藏';
                }
                var cntEl = btn.querySelector('[data-fav-count]');
                if (cntEl && countPlain !== null) {
                    cntEl.textContent = countPlain;
                }
            });

            if (countFmt !== null) {
                document.querySelectorAll('[data-top-fav-count="' + cid + '"]').forEach(function (el) {
                    el.textContent = countFmt;
                });
            }
        }

        buttons.forEach(function (btn) {
            if (btn.getAttribute('data-fav-bound') === '1') {
                return;
            }
            btn.setAttribute('data-fav-bound', '1');

            var cid = parseInt(btn.getAttribute('data-fav-cid') || '0', 10);
            if (!cid || cid <= 0) {
                return;
            }

            var busy = false;
            btn.addEventListener('click', function () {
                if (busy) {
                    return;
                }
                busy = true;
                btn.disabled = true;

                var body = new URLSearchParams();
                body.set('cid', String(cid));

                window.fetch(buildActionUrl('post-fav'), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    },
                    body: body.toString()
                }).then(function (resp) {
                    return resp.json().catch(function () {
                        return { ok: false, need_login: resp.status === 401 };
                    }).then(function (data) {
                        return { status: resp.status, data: data || {} };
                    });
                }).then(function (res) {
                    var data = res.data;
                    if (res.status === 401 || data.need_login) {
                        openLoginModalGracefully(data.message || '请先登录后再收藏');
                        return;
                    }
                    if (data.ok) {
                        var isFaved = !!data.favorited;
                        syncFavUi(cid, isFaved, data.favs);
                        showToast(data.message || (isFaved ? '已加入收藏' : '已取消收藏'));
                    } else {
                        showToast(data.message || '操作失败，请稍后重试');
                    }
                }).catch(function () {
                    showToast('网络请求异常，请稍后重试');
                }).finally(function () {
                    busy = false;
                    btn.disabled = false;
                });
            });
        });
    }

    /* =================================================================
     * 2. 点击按需动态加载分享海报引擎（poster.min.js）
     * ================================================================= */
    function initSharePosterLoader() {
        var triggers = document.querySelectorAll('.wi-poster-btn[data-poster-cid]');
        if (!triggers.length) {
            return;
        }

        var loadPromise = null;

        function resolvePosterUrl() {
            if (window.WiBlogConfig && typeof window.WiBlogConfig.posterScriptUrl === 'string' && window.WiBlogConfig.posterScriptUrl) {
                return window.WiBlogConfig.posterScriptUrl;
            }
            var cur = document.querySelector('script[src*="post-enhance.min.js"]');
            if (cur && cur.src) {
                return cur.src.replace(/post-enhance\.min\.js/, 'poster.min.js');
            }
            return '/usr/themes/wi-blog/assets/js/poster.min.js';
        }

        function loadPosterEngine() {
            if (window.WiSharePoster && typeof window.WiSharePoster.open === 'function') {
                return Promise.resolve(window.WiSharePoster);
            }
            if (loadPromise) {
                return loadPromise;
            }
            loadPromise = new Promise(function (resolve, reject) {
                var script = document.createElement('script');
                script.src = resolvePosterUrl();
                script.async = true;
                script.onload = function () {
                    if (window.WiSharePoster && typeof window.WiSharePoster.open === 'function') {
                        resolve(window.WiSharePoster);
                    } else {
                        loadPromise = null;
                        reject(new Error('poster_init_failed'));
                    }
                };
                script.onerror = function () {
                    loadPromise = null;
                    reject(new Error('poster_load_failed'));
                };
                document.head.appendChild(script);
            });
            return loadPromise;
        }

        triggers.forEach(function (btn) {
            if (btn.getAttribute('data-poster-bound') === '1') {
                return;
            }
            btn.setAttribute('data-poster-bound', '1');
            btn.addEventListener('click', function () {
                if (window.WiSharePoster && typeof window.WiSharePoster.open === 'function') {
                    window.WiSharePoster.open(btn);
                    return;
                }
                btn.disabled = true;
                loadPosterEngine()
                    .then(function (engine) {
                        engine.open(btn);
                    })
                    .catch(function () {
                        showToast('海报组件加载失败，请刷新后重试');
                    })
                    .finally(function () {
                        btn.disabled = false;
                    });
            });
        });
    }

    /* =================================================================
     * 3. FAQ Tab 锚点兼容（#tab-faq / #faq）
     * ================================================================= */
    function initFaqTabHash() {
        var faqBtn = document.getElementById('tabBtnFaq');
        if (!faqBtn) {
            return;
        }
        function checkHash() {
            var h = String(window.location.hash || '').replace(/^#/, '').toLowerCase();
            if (h === 'tab-faq' || h === 'faq') {
                faqBtn.click();
            }
        }
        checkHash();
        window.addEventListener('hashchange', checkHash);
    }

    function init() {
        initPostFav();
        initSharePosterLoader();
        initFaqTabHash();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

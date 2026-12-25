/**
 * WiBlog 全局轻量交互扩展脚本（ripro-chrome.js）
 *
 * 原生 JavaScript，零第三方依赖，打包合入 core.min.js。
 * 仅保留全站页面可能触发的轻量交互，首页专用重模块已拆分至 ripro-home.js（home.min.js）：
 * 1. 全站公告铃铛弹窗与首次自动弹出（do=site-notify）
 * 2. 零 CDN 轻量简繁英多语言切换
 * 3. 登录/注册图形验证码刷新与邮箱验证码 60s 倒计时
 * 4. 移动端底栏搜索唤起与带分类搜索表单防 302 丢 cat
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

    function getCookie(name) {
        var m = document.cookie.match(new RegExp('(?:^|;\\s*)' + name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '=([^;]*)'));
        return m ? decodeURIComponent(m[1]) : '';
    }

    function setCookie(name, value, days) {
        var maxAge = (days || 30) * 86400;
        document.cookie = name + '=' + encodeURIComponent(String(value)) + '; path=/; max-age=' + maxAge + '; SameSite=Lax';
    }

    /* ---------------------------------------------------------------------
     * 1. 全站公告铃铛弹窗与首次自动弹出（do=site-notify）
     * ------------------------------------------------------------------ */
    function initSiteNotify() {
        var modal = document.getElementById('wiNotifyModal');
        var toggle = document.getElementById('wiNotifyToggle');
        if (!modal || !toggle || typeof window.fetch !== 'function') {
            return;
        }

        var titleSpan = modal.querySelector('#wiNotifyTitle span');
        var bodyEl = document.getElementById('wiNotifyBody');
        var loadedData = null;

        function setSafeHtml(container, html) {
            while (container.firstChild) container.removeChild(container.firstChild);
            var parser = new window.DOMParser();
            var doc = parser.parseFromString('<div>' + (html || '') + '</div>', 'text/html');
            var holder = doc.body.firstChild;
            if (holder) {
                Array.prototype.slice.call(holder.querySelectorAll('script,iframe,object,embed')).forEach(function (bad) {
                    bad.remove();
                });
                while (holder.firstChild) {
                    container.appendChild(document.adoptNode(holder.firstChild));
                }
            }
        }

        function openModal(data) {
            if (titleSpan && data.title) {
                titleSpan.textContent = data.title;
            }
            if (bodyEl) {
                if (data.html) {
                    setSafeHtml(bodyEl, data.html);
                } else {
                    bodyEl.textContent = '暂无最新公告。';
                }
            }
            modal.hidden = false;
            modal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('wi-modal-open');
        }

        function closeModal() {
            if (modal.hidden) return;
            modal.hidden = true;
            modal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('wi-modal-open');
        }

        function fetchNotify(onSuccess) {
            if (loadedData) {
                onSuccess(loadedData);
                return;
            }
            window.fetch(buildAction('site-notify'), {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(function (resp) { return resp.ok ? resp.json() : null; })
                .then(function (data) {
                    if (!data || !data.ok) return;
                    loadedData = data;
                    onSuccess(data);
                })
                .catch(function () {});
        }

        toggle.addEventListener('click', function () {
            fetchNotify(function (data) {
                openModal(data);
                if (data.version) {
                    setCookie('wi_site_notify_seen', data.version, 7);
                }
            });
        });

        modal.addEventListener('click', function (e) {
            if (e.target.closest('[data-notify-close]')) {
                closeModal();
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !modal.hidden) {
                closeModal();
            }
        });

        if (cfg.siteNotifyAuto) {
            window.setTimeout(function () {
                fetchNotify(function (data) {
                    if (!data.enabled || !data.html) return;
                    var seen = getCookie('wi_site_notify_seen');
                    if (data.version && seen === data.version) return;
                    openModal(data);
                    if (data.version) {
                        setCookie('wi_site_notify_seen', data.version, 7);
                    }
                });
            }, 1500);
        }
    }

    /* ---------------------------------------------------------------------
     * 2. 轻量零 CDN 多语言切换（简 / 繁 / EN）
     * ------------------------------------------------------------------ */
    function initLangSwitcher() {
        var wrap = document.getElementById('wiLangWrap');
        var toggle = document.getElementById('wiLangToggle');
        if (!wrap || !toggle) return;

        var labelEl = wrap.querySelector('[data-lang-label]');
        var opts = Array.prototype.slice.call(wrap.querySelectorAll('[data-set-lang]'));
        var KEY = 'wi-locale';
        var dict = {
            zh_CN: {
                _code: '简',
                nav_home: '首页', nav_links: '友链', nav_about: '关于', nav_archives: '归档',
                nav_mine: '我的', nav_login: '登录', btn_search: '搜索', hot_search: '热门搜索',
                footer_quick: '快速导航', footer_about: '关于本站', footer_contact: '联系我们'
            },
            zh_TW: {
                _code: '繁',
                nav_home: '首頁', nav_links: '友鏈', nav_about: '關於', nav_archives: '歸檔',
                nav_mine: '我的', nav_login: '登入', btn_search: '搜尋', hot_search: '熱門搜尋',
                footer_quick: '快速導航', footer_about: '關於本站', footer_contact: '聯繫我們'
            },
            en_US: {
                _code: 'EN',
                nav_home: 'Home', nav_links: 'Links', nav_about: 'About', nav_archives: 'Archive',
                nav_mine: 'Me', nav_login: 'Login', btn_search: 'Search', hot_search: 'Trending',
                footer_quick: 'Quick Links', footer_about: 'About', footer_contact: 'Contact'
            }
        };

        function applyLocale(lang, persist) {
            var pack = dict[lang] || dict.zh_CN;
            if (labelEl) labelEl.textContent = pack._code;
            opts.forEach(function (btn) {
                btn.classList.toggle('is-active', btn.getAttribute('data-set-lang') === lang);
            });
            Array.prototype.slice.call(document.querySelectorAll('[data-i18n]')).forEach(function (el) {
                var k = el.getAttribute('data-i18n');
                if (k && pack[k]) {
                    el.textContent = pack[k];
                }
            });
            document.documentElement.setAttribute('lang', lang === 'en_US' ? 'en' : (lang === 'zh_TW' ? 'zh-TW' : 'zh-CN'));
            if (persist) {
                try { localStorage.setItem(KEY, lang); } catch (e) {}
            }
        }

        toggle.addEventListener('click', function (e) {
            e.stopPropagation();
            var open = !wrap.classList.contains('is-open');
            wrap.classList.toggle('is-open', open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });

        opts.forEach(function (btn) {
            btn.addEventListener('click', function () {
                applyLocale(btn.getAttribute('data-set-lang') || 'zh_CN', true);
                wrap.classList.remove('is-open');
                toggle.setAttribute('aria-expanded', 'false');
            });
        });

        document.addEventListener('click', function (e) {
            if (!wrap.contains(e.target)) {
                wrap.classList.remove('is-open');
                toggle.setAttribute('aria-expanded', 'false');
            }
        });

        var saved = '';
        try { saved = localStorage.getItem(KEY) || ''; } catch (e) {}
        if (saved && dict[saved]) {
            applyLocale(saved, false);
        } else if (cfg.defaultLocale && dict[cfg.defaultLocale]) {
            applyLocale(cfg.defaultLocale, false);
        }
    }

    /* ---------------------------------------------------------------------
     * 3. 图形验证码点击刷新 & 邮箱验证码发送倒计时
     * ------------------------------------------------------------------ */
    function initAuthCaptcha() {
        var modal = document.getElementById('authModal');
        if (!modal) return;

        function refreshCaptcha(scene) {
            var img = modal.querySelector('img[data-captcha-img="' + scene + '"]');
            if (!img) return;
            img.src = buildAction('captcha-img', 'scene=' + encodeURIComponent(scene) + '&t=' + Date.now());
        }

        modal.addEventListener('click', function (e) {
            var capBtn = e.target.closest('[data-captcha-refresh]');
            if (capBtn) {
                e.preventDefault();
                refreshCaptcha(capBtn.getAttribute('data-captcha-refresh') || 'login');
                return;
            }

            var mailBtn = e.target.closest('[data-mail-captcha-send]');
            if (mailBtn && !mailBtn.disabled) {
                e.preventDefault();
                var regForm = document.getElementById('authRegisterForm');
                var errBox = document.getElementById('authModalError');
                var okBox = document.getElementById('authModalSuccess');
                var mailInput = regForm ? regForm.querySelector('input[name="mail"]') : null;
                var capInput = regForm ? regForm.querySelector('input[name="captcha_code"]') : null;
                var hpInput = regForm ? regForm.querySelector('input[name="website_hp"]') : null;

                var emailVal = mailInput ? mailInput.value.trim() : '';
                if (!emailVal || emailVal.indexOf('@') === -1) {
                    if (errBox) {
                        errBox.textContent = '请先输入有效的电子邮箱地址。';
                        errBox.hidden = false;
                    }
                    if (mailInput) mailInput.focus();
                    return;
                }

                mailBtn.disabled = true;
                mailBtn.textContent = '发送中…';
                var params = new window.URLSearchParams();
                params.set('mail', emailVal);
                if (capInput) params.set('captcha_code', capInput.value.trim());
                if (hpInput) params.set('website_hp', hpInput.value);

                window.fetch(buildAction('mail-captcha-send'), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                    },
                    body: params.toString()
                })
                    .then(function (resp) { return resp.json().catch(function () { return { ok: false, message: '发送失败' }; }); })
                    .then(function (data) {
                        if (data && data.ok) {
                            if (errBox) errBox.hidden = true;
                            if (okBox) {
                                okBox.textContent = data.message || '验证码已发送，请查收邮件。';
                                okBox.hidden = false;
                            }
                            var sec = 60;
                            var tick = function () {
                                if (sec <= 0) {
                                    mailBtn.disabled = false;
                                    mailBtn.textContent = '重新发送';
                                    return;
                                }
                                mailBtn.textContent = sec + 's 后重发';
                                sec -= 1;
                                window.setTimeout(tick, 1000);
                            };
                            tick();
                        } else {
                            if (okBox) okBox.hidden = true;
                            if (errBox) {
                                errBox.textContent = (data && data.message) || '验证码发送失败，请稍后重试。';
                                errBox.hidden = false;
                            }
                            mailBtn.disabled = false;
                            mailBtn.textContent = '发送验证码';
                            refreshCaptcha('register');
                        }
                    })
                    .catch(function () {
                        if (errBox) {
                            errBox.textContent = '网络异常，验证码发送失败。';
                            errBox.hidden = false;
                        }
                        mailBtn.disabled = false;
                        mailBtn.textContent = '发送验证码';
                    });
            }
        });
    }

    /* ---------------------------------------------------------------------
     * 4. 移动端底栏搜索按钮联动顶栏搜索面板 + 带分类搜索表单直跳防 302 丢 cat
     * ------------------------------------------------------------------ */
    function initMobileBarSearch() {
        document.addEventListener('click', function (e) {
            var trigger = e.target.closest('[data-mobile-search-trigger]');
            if (!trigger) return;
            e.preventDefault();
            var searchBtn = document.getElementById('searchToggle');
            if (searchBtn) {
                searchBtn.click();
            }
        });
    }

    function initCatSearchSubmit() {
        document.addEventListener('submit', function (e) {
            var form = e.target;
            if (!form || form.tagName !== 'FORM' || form.getAttribute('role') !== 'search') {
                return;
            }
            var catSel = form.querySelector('select[name="cat"]');
            var kwInput = form.querySelector('input[name="s"]');
            if (!catSel || !kwInput) {
                return;
            }
            var catVal = (catSel.value || '').trim();
            var kwVal = (kwInput.value || '').trim();
            if (!catVal || !kwVal) {
                return;
            }
            e.preventDefault();
            var base = (cfg.siteUrl || '/').replace(/\/+$/, '');
            window.location.href = base + '/search/' + encodeURIComponent(kwVal) + '/?cat=' + encodeURIComponent(catVal);
        });
    }

    function boot() {
        initSiteNotify();
        initLangSwitcher();
        initAuthCaptcha();
        initMobileBarSearch();
        initCatSearchSubmit();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();

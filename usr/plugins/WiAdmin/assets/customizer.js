(function () {
    'use strict';

    var E = window.WiStudioEngine;
    var cfg = window.WiCustomizerConfig;
    if (!E || !cfg) {
        return;
    }

    var escHtml = E.escHtml;
    var deepClone = E.deepClone;
    var showToast = E.showToast;

    var state = {
        section: 'home',
        homeLayout: Array.isArray(cfg.homeLayout) ? deepClone(cfg.homeLayout) : [],
        sidebarWidgets: Array.isArray(cfg.sidebarWidgets) ? deepClone(cfg.sidebarWidgets) : [],
        identity: deepClone(cfg.identity || {}),
        customCss: String(cfg.customCss || ''),
        openHomeId: null,
        openSidebarId: null,
        hasDraft: !!cfg.hasDraft,
        unsaved: false,
        saving: false,
        device: 'desktop',
        previewToken: String(cfg.previewToken || ''),
        currentUrl: String(cfg.homeUrl || '/'),
        currentKind: 'home',
        manualPagePinned: false
    };

    var appEl = document.getElementById('wiCustomizerApp');
    var statusEl = document.getElementById('wiCzStatusBadge');
    var draftBtn = document.getElementById('wiCzDraftBtn');
    var discardBtn = document.getElementById('wiCzDiscardBtn');
    var publishBtn = document.getElementById('wiCzPublishBtn');
    var autoCheck = document.getElementById('wiCzAutoPreview');
    var collapseBtn = document.getElementById('wiCzCollapseBtn');
    var expandBtn = document.getElementById('wiCzExpandBtn');

    var homeListEl = document.getElementById('wiCzHomeList');
    var homeCountEl = document.getElementById('wiCzHomeCount');
    var homeDrawerEl = document.getElementById('wiCzHomeDrawer');
    var homeSearchEl = document.getElementById('wiCzHomeSearch');
    var homePaletteEl = document.getElementById('wiCzHomePalette');

    var sbListEl = document.getElementById('wiCzSidebarList');
    var sbCountEl = document.getElementById('wiCzSidebarCount');
    var sbDrawerEl = document.getElementById('wiCzSidebarDrawer');
    var sbSearchEl = document.getElementById('wiCzSidebarSearch');
    var sbPaletteEl = document.getElementById('wiCzSidebarPalette');

    var cssEditorEl = document.getElementById('wiCzCssEditor');
    var pageSelectEl = document.getElementById('wiCzPageSelect');
    var refreshBtn = document.getElementById('wiCzRefreshBtn');
    var openTabBtn = document.getElementById('wiCzOpenTabBtn');
    var viewportEl = document.getElementById('wiCzViewport');
    var iframeEl = document.getElementById('wiCzIframe');
    var progressEl = document.getElementById('wiCzProgress');

    var autoDraftTimer = null;
    var cssDraftTimer = null;

    /* =========================================================================
     * 状态与预览 URL 构造
     * ========================================================================= */
    function updateStatusBadge(mode) {
        if (!statusEl) {
            return;
        }
        if (mode === 'saving') {
            statusEl.className = 'wi-cz-status is-saving';
            statusEl.textContent = '同步草稿中…';
        } else if (state.unsaved || state.hasDraft) {
            statusEl.className = 'wi-cz-status is-draft';
            statusEl.textContent = state.unsaved ? '有未保存更改' : '草稿未发布';
        } else {
            statusEl.className = 'wi-cz-status is-clean';
            statusEl.textContent = '已发布同步';
        }
        if (discardBtn) {
            discardBtn.hidden = !(state.hasDraft || state.unsaved);
        }
    }

    function buildPreviewUrl(baseUrl) {
        var url = baseUrl || cfg.homeUrl || '/';
        var sep = url.indexOf('?') === -1 ? '?' : '&';
        return url + sep + 'wi_preview=1&wi_preview_token=' + encodeURIComponent(state.previewToken) + '&_t=' + Date.now();
    }

    function sendCssToIframe() {
        if (!iframeEl || !iframeEl.contentWindow) {
            return;
        }
        try {
            iframeEl.contentWindow.postMessage({
                type: 'wi-preview-css',
                css: state.customCss
            }, window.location.origin);
        } catch (err) {
            // 忽略跨域异常
        }
    }

    function loadPreview(url, kind) {
        if (url) {
            state.currentUrl = url;
        }
        if (kind) {
            state.currentKind = kind;
        }
        var target = buildPreviewUrl(state.currentUrl);
        if (openTabBtn) {
            openTabBtn.href = target;
        }
        if (progressEl) {
            progressEl.className = 'wi-cz-progress is-loading';
        }
        if (iframeEl) {
            iframeEl.src = target;
        }
    }

    if (iframeEl) {
        iframeEl.addEventListener('load', function () {
            if (progressEl) {
                progressEl.className = 'wi-cz-progress is-done';
            }
            sendCssToIframe();
        });
    }

    /* =========================================================================
     * 服务端交互：保存草稿 / 发布生效 / 丢弃草稿
     * ========================================================================= */
    function buildPayload() {
        return {
            home_layout: state.homeLayout,
            sidebar_widgets: state.sidebarWidgets,
            custom_css: state.customCss,
            identity: {
                title: String(state.identity.title || ''),
                description: String(state.identity.description || ''),
                primary_color: String(state.identity.primary_color || ''),
                default_color_mode: String(state.identity.default_color_mode || 'auto'),
                site_width_ratio: parseInt(state.identity.site_width_ratio, 10) || 75
            }
        };
    }

    function postJson(url, payload) {
        return fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            credentials: 'same-origin',
            body: JSON.stringify(payload || {})
        }).then(function (res) {
            return res.json().catch(function () {
                return { ok: false, message: '请求解析失败（HTTP ' + res.status + '）' };
            });
        });
    }

    function saveDraft(opts) {
        opts = opts || {};
        if (state.saving) {
            return Promise.resolve(false);
        }
        state.saving = true;
        updateStatusBadge('saving');
        if (draftBtn) {
            draftBtn.disabled = true;
        }
        return postJson(cfg.draftUrl, buildPayload()).then(function (res) {
            if (res && res.ok) {
                if (res.preview_token) {
                    state.previewToken = String(res.preview_token);
                }
                state.hasDraft = true;
                state.unsaved = false;
                updateStatusBadge();
                if (!opts.silent) {
                    showToast(res.message || '草稿已保存', 'ok');
                }
                if (opts.reloadPreview !== false) {
                    loadPreview();
                }
                return true;
            }
            updateStatusBadge();
            showToast((res && res.message) || '草稿保存失败', 'err');
            return false;
        }).catch(function () {
            updateStatusBadge();
            showToast('网络异常，草稿保存失败', 'err');
            return false;
        }).finally(function () {
            state.saving = false;
            if (draftBtn) {
                draftBtn.disabled = false;
            }
        });
    }

    function scheduleAutoDraft(reloadPreview) {
        state.unsaved = true;
        updateStatusBadge();
        if (!autoCheck || !autoCheck.checked) {
            return;
        }
        if (reloadPreview) {
            if (autoDraftTimer) {
                window.clearTimeout(autoDraftTimer);
            }
            autoDraftTimer = window.setTimeout(function () {
                saveDraft({ silent: true, reloadPreview: true });
            }, 700);
        } else {
            if (cssDraftTimer) {
                window.clearTimeout(cssDraftTimer);
            }
            cssDraftTimer = window.setTimeout(function () {
                saveDraft({ silent: true, reloadPreview: false });
            }, 1200);
        }
    }

    function publishAll() {
        if (state.saving) {
            return;
        }
        state.saving = true;
        if (publishBtn) {
            publishBtn.disabled = true;
            publishBtn.textContent = '发布中…';
        }
        postJson(cfg.publishUrl, buildPayload()).then(function (res) {
            if (res && res.ok) {
                state.hasDraft = false;
                state.unsaved = false;
                updateStatusBadge();
                showToast(res.message || '已发布并刷新全站缓存', 'ok');
                loadPreview();
            } else {
                showToast((res && res.message) || '发布失败', 'err');
            }
        }).catch(function () {
            showToast('网络异常，发布失败', 'err');
        }).finally(function () {
            state.saving = false;
            if (publishBtn) {
                publishBtn.disabled = false;
                publishBtn.textContent = '发布生效';
            }
        });
    }

    function discardDraft() {
        if (!window.confirm('确认丢弃当前未发布的草稿并恢复已发布状态？')) {
            return;
        }
        if (discardBtn) {
            discardBtn.disabled = true;
        }
        postJson(cfg.discardUrl, {}).then(function (res) {
            if (res && res.ok) {
                state.unsaved = false;
                state.hasDraft = false;
                showToast(res.message || '草稿已丢弃，正在重载…', 'info');
                window.setTimeout(function () {
                    window.location.reload();
                }, 400);
            } else {
                showToast((res && res.message) || '丢弃草稿失败', 'err');
                if (discardBtn) {
                    discardBtn.disabled = false;
                }
            }
        }).catch(function () {
            showToast('网络异常，丢弃草稿失败', 'err');
            if (discardBtn) {
                discardBtn.disabled = false;
            }
        });
    }

    /* =========================================================================
     * 列表 + 手风琴渲染（首页 12 模块 & 侧边栏 9 小工具）
     * ========================================================================= */
    function generateId(list, prefix) {
        var base = prefix.replace(/_/g, '-');
        var n = 1;
        var map = {};
        list.forEach(function (x) { map[x.id] = true; });
        while (map[base + '-' + n]) {
            n++;
        }
        return base + '-' + n;
    }

    function renderAccordionList(kind) {
        var isHome = kind === 'home';
        var list = isHome ? state.homeLayout : state.sidebarWidgets;
        var ul = isHome ? homeListEl : sbListEl;
        var countEl = isHome ? homeCountEl : sbCountEl;
        var openId = isHome ? state.openHomeId : state.openSidebarId;
        var metaMap = isHome ? E.HOME_BLOCK_META : E.SIDEBAR_WIDGET_META;

        var enabledCount = list.filter(function (x) { return x.enabled !== false; }).length;
        if (countEl) {
            countEl.textContent = '（' + enabledCount + ' / ' + list.length + ' 启用）';
        }
        if (!ul) {
            return;
        }
        if (list.length === 0) {
            ul.innerHTML = '<li class="wsb-gallery-empty">暂无小工具，点击上方「+ 添加小工具」开始编排。</li>';
            return;
        }

        var html = '';
        list.forEach(function (item, idx) {
            var meta = metaMap[item.type] || { label: item.type, icon: '' };
            var summary = isHome ? E.blockSummary(item) : E.sidebarSummary(item);
            var isOpen = item.id === openId;
            var cls = 'wi-cz-card' + (isOpen ? ' is-open' : '') + (item.enabled === false ? ' is-disabled' : '');

            html += '<li class="' + cls + '" data-kind="' + kind + '" data-id="' + escHtml(item.id) + '" draggable="true">'
                + '<div class="wi-cz-card-head" data-cz-toggle="' + escHtml(item.id) + '">'
                + '<span class="wsb-drag-handle" title="拖拽排序">⋮⋮</span>'
                + '<span class="wsb-block-icon">' + (meta.icon || '') + '</span>'
                + '<div class="wi-cz-card-info">'
                + '<div class="wi-cz-card-name">' + escHtml(meta.label) + '</div>'
                + '<div class="wi-cz-card-sub">' + escHtml(summary) + '</div>'
                + '</div>'
                + '<div class="wi-cz-card-ops" data-no-toggle="1">'
                + '<label class="wsb-switch is-sm" title="启用/停用">'
                + '<input type="checkbox" class="wi-cz-enable-toggle" data-id="' + escHtml(item.id) + '"' + (item.enabled !== false ? ' checked' : '') + '>'
                + '<span class="wsb-switch-track"></span>'
                + '</label>'
                + '<button type="button" class="wsb-icon-btn" data-cz-act="up" data-id="' + escHtml(item.id) + '" title="上移"' + (idx === 0 ? ' disabled' : '') + '>↑</button>'
                + '<button type="button" class="wsb-icon-btn" data-cz-act="down" data-id="' + escHtml(item.id) + '" title="下移"' + (idx === list.length - 1 ? ' disabled' : '') + '>↓</button>'
                + '</div>'
                + '<span class="wi-cz-chev" aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg></span>'
                + '</div>';

            if (isOpen) {
                var fieldsHtml = isHome
                    ? E.renderHomeBlockFields(item, cfg)
                    : E.renderSidebarWidgetFields(item, cfg);
                html += '<div class="wi-cz-card-body">'
                    + fieldsHtml
                    + '<div class="wi-cz-card-foot">'
                    + '<button type="button" class="wi-btn wi-btn-s" data-cz-act="dup" data-id="' + escHtml(item.id) + '">复制此项</button>'
                    + '<button type="button" class="wi-btn wi-btn-s wi-danger" data-cz-act="del" data-id="' + escHtml(item.id) + '">移除小工具</button>'
                    + '</div>'
                    + '</div>';
            }

            html += '</li>';
        });

        ul.innerHTML = html;
    }

    function updateCardSummary(ul, item, isHome) {
        if (!ul || !item) {
            return;
        }
        var card = ul.querySelector('.wi-cz-card[data-id="' + item.id + '"]');
        if (!card) {
            return;
        }
        var sub = card.querySelector('.wi-cz-card-sub');
        if (sub) {
            sub.textContent = isHome ? E.blockSummary(item) : E.sidebarSummary(item);
        }
    }

    function bindAccordionList(kind) {
        var isHome = kind === 'home';
        var ul = isHome ? homeListEl : sbListEl;
        var maxItems = isHome ? 40 : 20;
        if (!ul) {
            return;
        }

        function getList() {
            return isHome ? state.homeLayout : state.sidebarWidgets;
        }

        function findIdx(id) {
            var arr = getList();
            for (var i = 0; i < arr.length; i++) {
                if (arr[i].id === id) {
                    return i;
                }
            }
            return -1;
        }

        function setOpen(id) {
            if (isHome) {
                state.openHomeId = id;
            } else {
                state.openSidebarId = id;
            }
        }

        function getOpen() {
            return isHome ? state.openHomeId : state.openSidebarId;
        }

        // 复用 studio-builder.js 的完整字段/重复器/媒体上传事件引擎
        E.bindInspectorEvents(
            ul,
            function (el) {
                var card = el && el.closest ? el.closest('.wi-cz-card') : null;
                var id = card ? card.getAttribute('data-id') : getOpen();
                var idx = id ? findIdx(id) : -1;
                return idx >= 0 ? getList()[idx] : null;
            },
            function (item, needRerender) {
                if (needRerender) {
                    renderAccordionList(kind);
                } else {
                    updateCardSummary(ul, item, isHome);
                }
                scheduleAutoDraft(true);
            },
            cfg
        );

        ul.addEventListener('click', function (e) {
            var actBtn = e.target.closest('[data-cz-act]');
            if (actBtn) {
                e.stopPropagation();
                var act = actBtn.getAttribute('data-cz-act');
                var id = actBtn.getAttribute('data-id');
                var arr = getList();
                var idx = findIdx(id);
                if (idx < 0) {
                    return;
                }
                if (act === 'up' && idx > 0) {
                    var tU = arr[idx - 1];
                    arr[idx - 1] = arr[idx];
                    arr[idx] = tU;
                    renderAccordionList(kind);
                    scheduleAutoDraft(true);
                } else if (act === 'down' && idx < arr.length - 1) {
                    var tD = arr[idx + 1];
                    arr[idx + 1] = arr[idx];
                    arr[idx] = tD;
                    renderAccordionList(kind);
                    scheduleAutoDraft(true);
                } else if (act === 'dup') {
                    if (arr.length >= maxItems) {
                        showToast('最多支持 ' + maxItems + ' 个小工具', 'err');
                        return;
                    }
                    var copy = deepClone(arr[idx]);
                    copy.id = generateId(arr, copy.type);
                    arr.splice(idx + 1, 0, copy);
                    setOpen(copy.id);
                    renderAccordionList(kind);
                    scheduleAutoDraft(true);
                } else if (act === 'del') {
                    if (!window.confirm('确认移除该小工具？')) {
                        return;
                    }
                    arr.splice(idx, 1);
                    if (getOpen() === id) {
                        setOpen(null);
                    }
                    renderAccordionList(kind);
                    scheduleAutoDraft(true);
                }
                return;
            }

            if (e.target.closest('[data-no-toggle]')) {
                return;
            }
            var head = e.target.closest('[data-cz-toggle]');
            if (head) {
                var tid = head.getAttribute('data-cz-toggle');
                setOpen(getOpen() === tid ? null : tid);
                renderAccordionList(kind);
            }
        });

        ul.addEventListener('change', function (e) {
            var toggle = e.target.closest('.wi-cz-enable-toggle');
            if (!toggle) {
                return;
            }
            var id = toggle.getAttribute('data-id');
            var idx = findIdx(id);
            if (idx < 0) {
                return;
            }
            getList()[idx].enabled = !!toggle.checked;
            renderAccordionList(kind);
            scheduleAutoDraft(true);
        });

        // 拖拽排序
        var dragId = null;
        ul.addEventListener('dragstart', function (e) {
            if (e.target.closest('.wi-cz-card-body, input, select, textarea, button')) {
                e.preventDefault();
                return;
            }
            var card = e.target.closest('.wi-cz-card');
            if (!card) {
                return;
            }
            dragId = card.getAttribute('data-id');
            card.classList.add('is-dragging');
            if (e.dataTransfer) {
                e.dataTransfer.effectAllowed = 'move';
                try {
                    e.dataTransfer.setData('text/plain', dragId);
                } catch (err) {}
            }
        });

        ul.addEventListener('dragover', function (e) {
            if (!dragId) {
                return;
            }
            e.preventDefault();
            var card = e.target.closest('.wi-cz-card');
            ul.querySelectorAll('.wi-cz-card').forEach(function (el) {
                el.classList.remove('is-drop-before', 'is-drop-after');
            });
            if (!card || card.getAttribute('data-id') === dragId) {
                return;
            }
            var rect = card.getBoundingClientRect();
            var after = (e.clientY - rect.top) > rect.height / 2;
            card.classList.add(after ? 'is-drop-after' : 'is-drop-before');
        });

        ul.addEventListener('drop', function (e) {
            if (!dragId) {
                return;
            }
            e.preventDefault();
            var card = e.target.closest('.wi-cz-card');
            if (!card) {
                return;
            }
            var targetId = card.getAttribute('data-id');
            if (!targetId || targetId === dragId) {
                return;
            }
            var arr = getList();
            var fromIdx = findIdx(dragId);
            var toIdx = findIdx(targetId);
            if (fromIdx < 0 || toIdx < 0) {
                return;
            }
            var rect = card.getBoundingClientRect();
            var after = (e.clientY - rect.top) > rect.height / 2;
            var moved = arr.splice(fromIdx, 1)[0];
            var newTo = findIdx(targetId);
            arr.splice(newTo + (after ? 1 : 0), 0, moved);
            renderAccordionList(kind);
            scheduleAutoDraft(true);
        });

        ul.addEventListener('dragend', function () {
            dragId = null;
            ul.querySelectorAll('.wi-cz-card').forEach(function (el) {
                el.classList.remove('is-dragging', 'is-drop-before', 'is-drop-after');
            });
        });
    }

    /* =========================================================================
     * 添加小工具抽屉（支持关键词搜索）
     * ========================================================================= */
    function renderPalette(kind, keyword) {
        var isHome = kind === 'home';
        var container = isHome ? homePaletteEl : sbPaletteEl;
        var order = isHome ? E.HOME_BLOCK_ORDER : E.SIDEBAR_WIDGET_ORDER;
        var metaMap = isHome ? E.HOME_BLOCK_META : E.SIDEBAR_WIDGET_META;
        if (!container) {
            return;
        }
        var kw = (keyword || '').trim().toLowerCase();
        var html = '';
        order.forEach(function (type) {
            var meta = metaMap[type];
            if (!meta) {
                return;
            }
            var hay = (type + ' ' + meta.label + ' ' + (meta.desc || '')).toLowerCase();
            if (kw && hay.indexOf(kw) === -1) {
                return;
            }
            html += '<button type="button" class="wi-cz-pal-item" data-pal-kind="' + kind + '" data-pal-type="' + escHtml(type) + '">'
                + '<span class="wsb-block-icon">' + (meta.icon || '') + '</span>'
                + '<div><strong>' + escHtml(meta.label) + '</strong><span>' + escHtml(meta.desc || '') + '</span></div>'
                + '</button>';
        });
        container.innerHTML = html || '<div class="wsb-gallery-empty">未找到匹配的小工具</div>';
    }

    function bindPalette(kind) {
        var isHome = kind === 'home';
        var addBtn = document.getElementById(isHome ? 'wiCzAddHomeBtn' : 'wiCzAddSidebarBtn');
        var drawer = isHome ? homeDrawerEl : sbDrawerEl;
        var search = isHome ? homeSearchEl : sbSearchEl;
        var palette = isHome ? homePaletteEl : sbPaletteEl;
        var maxItems = isHome ? 40 : 20;

        if (addBtn && drawer) {
            addBtn.addEventListener('click', function () {
                drawer.hidden = !drawer.hidden;
                if (!drawer.hidden) {
                    renderPalette(kind, search ? search.value : '');
                    if (search) {
                        search.focus();
                    }
                }
            });
        }
        if (search) {
            search.addEventListener('input', function () {
                renderPalette(kind, search.value);
            });
        }
        if (palette) {
            palette.addEventListener('click', function (e) {
                var btn = e.target.closest('[data-pal-type]');
                if (!btn) {
                    return;
                }
                var type = btn.getAttribute('data-pal-type');
                var arr = isHome ? state.homeLayout : state.sidebarWidgets;
                if (arr.length >= maxItems) {
                    showToast('最多支持 ' + maxItems + ' 个小工具', 'err');
                    return;
                }
                var defCfg = isHome
                    ? ((cfg.blockDefaults && cfg.blockDefaults[type] && Object.keys(cfg.blockDefaults[type]).length > 0)
                        ? deepClone(cfg.blockDefaults[type])
                        : E.defaultHomeConfig(type))
                    : E.defaultSidebarConfig(type);
                var item = {
                    id: generateId(arr, isHome ? type : ('sb-' + type.replace('sidebar_', ''))),
                    type: type,
                    enabled: true,
                    config: defCfg
                };
                arr.push(item);
                if (isHome) {
                    state.openHomeId = item.id;
                } else {
                    state.openSidebarId = item.id;
                }
                if (drawer) {
                    drawer.hidden = true;
                }
                renderAccordionList(kind);
                scheduleAutoDraft(true);
                var m = (isHome ? E.HOME_BLOCK_META : E.SIDEBAR_WIDGET_META)[type];
                showToast('已添加：' + (m ? m.label : type), 'info');
            });
        }
    }

    document.querySelectorAll('[data-close-drawer]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var k = btn.getAttribute('data-close-drawer');
            var dr = k === 'home' ? homeDrawerEl : sbDrawerEl;
            if (dr) {
                dr.hidden = true;
            }
        });
    });

    /* =========================================================================
     * 分区切换（含：切至「文章侧栏」自动预览最新文章页）
     * ========================================================================= */
    function switchSection(sec) {
        state.section = sec;
        document.querySelectorAll('[data-cz-section]').forEach(function (btn) {
            var active = btn.getAttribute('data-cz-section') === sec;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        document.querySelectorAll('[data-cz-pane]').forEach(function (pane) {
            var active = pane.getAttribute('data-cz-pane') === sec;
            pane.classList.toggle('is-active', active);
            pane.hidden = !active;
        });

        // 切换到「文章侧栏」且当前不在文章页时，自动切至最新一篇文章预览
        if (sec === 'sidebar' && state.currentKind !== 'post' && Array.isArray(cfg.previewPosts) && cfg.previewPosts.length > 0) {
            var firstPost = cfg.previewPosts[0];
            if (pageSelectEl) {
                pageSelectEl.value = firstPost.url;
            }
            loadPreview(firstPost.url, 'post');
        } else if (sec === 'home' && !state.manualPagePinned && state.currentKind !== 'home') {
            if (pageSelectEl) {
                pageSelectEl.value = cfg.homeUrl;
            }
            loadPreview(cfg.homeUrl, 'home');
        }
    }

    document.querySelectorAll('[data-cz-section]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            switchSection(btn.getAttribute('data-cz-section'));
        });
    });

    /* =========================================================================
     * 站点身份 & 附加 CSS 实时编辑
     * ========================================================================= */
    var primaryPicker = document.getElementById('wiCzPrimaryPicker');
    var primaryHex = document.getElementById('wiCzPrimaryHex');
    var primaryReset = document.getElementById('wiCzPrimaryReset');

    document.querySelectorAll('[data-id-field]').forEach(function (el) {
        var field = el.getAttribute('data-id-field');
        var evt = el.tagName === 'SELECT' ? 'change' : 'input';
        el.addEventListener(evt, function () {
            if (field === 'site_width_ratio') {
                state.identity[field] = parseInt(el.value, 10) || 75;
            } else {
                state.identity[field] = el.value;
            }
            if (field === 'primary_color' && primaryPicker && /^#[0-9a-fA-F]{6}$/.test(el.value)) {
                primaryPicker.value = el.value;
            }
            scheduleAutoDraft(true);
        });
    });

    if (primaryPicker && primaryHex) {
        primaryPicker.addEventListener('input', function () {
            primaryHex.value = primaryPicker.value;
            state.identity.primary_color = primaryPicker.value;
            scheduleAutoDraft(true);
        });
    }
    if (primaryReset && primaryHex) {
        primaryReset.addEventListener('click', function () {
            primaryHex.value = '';
            if (primaryPicker) {
                primaryPicker.value = '#2163e8';
            }
            state.identity.primary_color = '';
            scheduleAutoDraft(true);
        });
    }
    document.querySelectorAll('[data-pick-primary]').forEach(function (sw) {
        sw.addEventListener('click', function () {
            var hex = sw.getAttribute('data-pick-primary') || '';
            if (primaryHex) primaryHex.value = hex;
            if (primaryPicker) primaryPicker.value = hex;
            state.identity.primary_color = hex;
            scheduleAutoDraft(true);
        });
    });

    if (cssEditorEl) {
        cssEditorEl.addEventListener('input', function () {
            state.customCss = cssEditorEl.value;
            // 毫秒级 postMessage 热更新预览窗，无需重载 iframe
            sendCssToIframe();
            scheduleAutoDraft(false);
        });
    }

    document.querySelectorAll('[data-css-snippet]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!cssEditorEl) {
                return;
            }
            var snip = btn.getAttribute('data-css-snippet') || '';
            var cur = cssEditorEl.value.trim();
            cssEditorEl.value = cur ? (cur + '\n' + snip) : snip;
            state.customCss = cssEditorEl.value;
            sendCssToIframe();
            scheduleAutoDraft(false);
            cssEditorEl.focus();
        });
    });

    /* =========================================================================
     * 右栏工具条：页面切换、三端设备视口、折叠面板、顶栏按钮
     * ========================================================================= */
    if (pageSelectEl) {
        pageSelectEl.addEventListener('change', function () {
            var opt = pageSelectEl.options[pageSelectEl.selectedIndex];
            var kind = opt ? (opt.getAttribute('data-kind') || 'home') : 'home';
            state.manualPagePinned = true;
            loadPreview(pageSelectEl.value, kind);
        });
    }

    if (refreshBtn) {
        refreshBtn.addEventListener('click', function () {
            loadPreview();
        });
    }

    document.querySelectorAll('[data-device]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var dev = btn.getAttribute('data-device') || 'desktop';
            state.device = dev;
            document.querySelectorAll('[data-device]').forEach(function (b) {
                b.classList.toggle('is-active', b === btn);
            });
            if (viewportEl) {
                viewportEl.className = 'wi-cz-viewport is-' + dev;
            }
        });
    });

    if (collapseBtn && expandBtn && appEl) {
        collapseBtn.addEventListener('click', function () {
            appEl.classList.add('is-collapsed');
            expandBtn.hidden = false;
        });
        expandBtn.addEventListener('click', function () {
            appEl.classList.remove('is-collapsed');
            expandBtn.hidden = true;
        });
    }

    if (draftBtn) {
        draftBtn.addEventListener('click', function () {
            saveDraft({ silent: false, reloadPreview: true });
        });
    }
    if (publishBtn) {
        publishBtn.addEventListener('click', publishAll);
    }
    if (discardBtn) {
        discardBtn.addEventListener('click', discardDraft);
    }

    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
            e.preventDefault();
            saveDraft({ silent: false, reloadPreview: true });
        }
    });

    window.addEventListener('beforeunload', function (e) {
        if (state.unsaved) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    /* =========================================================================
     * 初始化
     * ========================================================================= */
    bindAccordionList('home');
    bindAccordionList('sidebar');
    bindPalette('home');
    bindPalette('sidebar');
    renderAccordionList('home');
    renderAccordionList('sidebar');
    updateStatusBadge();
    loadPreview(cfg.homeUrl, 'home');
})();

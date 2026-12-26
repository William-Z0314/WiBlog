(function () {
    'use strict';

    /* ======================================================================
     * 1. Toast & Modal Confirm
     * ====================================================================== */
    function getToastWrap() {
        var wrap = document.getElementById('wsToastWrap');
        if (!wrap) {
            wrap = document.createElement('div');
            wrap.id = 'wsToastWrap';
            wrap.className = 'ws-toast-wrap';
            document.body.appendChild(wrap);
        }
        return wrap;
    }

    function toast(message, tone) {
        var wrap = getToastWrap();
        var el = document.createElement('div');
        el.className = 'ws-toast is-' + (tone || 'success');
        el.textContent = String(message || '');
        wrap.appendChild(el);
        setTimeout(function () {
            el.style.opacity = '0';
            el.style.transform = 'translateY(-6px)';
            el.style.transition = 'opacity .18s ease, transform .18s ease';
            setTimeout(function () {
                if (el.parentNode) {
                    el.parentNode.removeChild(el);
                }
            }, 200);
        }, 3200);
    }

    function confirmModal(message, title) {
        return new Promise(function (resolve) {
            var mask = document.createElement('div');
            mask.className = 'ws-modal-mask';
            var modal = document.createElement('div');
            modal.className = 'ws-modal';
            modal.setAttribute('role', 'dialog');
            modal.setAttribute('aria-modal', 'true');

            var head = document.createElement('div');
            head.className = 'ws-modal-head';
            head.textContent = title || '操作确认';

            var body = document.createElement('div');
            body.className = 'ws-modal-body';
            body.textContent = String(message || '确认继续此操作？');

            var foot = document.createElement('div');
            foot.className = 'ws-modal-foot';

            var cancelBtn = document.createElement('button');
            cancelBtn.type = 'button';
            cancelBtn.className = 'ws-btn';
            cancelBtn.textContent = '取消';

            var okBtn = document.createElement('button');
            okBtn.type = 'button';
            okBtn.className = 'ws-btn ws-btn-primary';
            okBtn.textContent = '确认执行';

            foot.appendChild(cancelBtn);
            foot.appendChild(okBtn);
            modal.appendChild(head);
            modal.appendChild(body);
            modal.appendChild(foot);
            mask.appendChild(modal);
            document.body.appendChild(mask);

            function close(result) {
                document.removeEventListener('keydown', onKey);
                if (mask.parentNode) {
                    mask.parentNode.removeChild(mask);
                }
                resolve(result);
            }

            function onKey(e) {
                if (e.key === 'Escape') {
                    close(false);
                }
            }

            cancelBtn.addEventListener('click', function () { close(false); });
            okBtn.addEventListener('click', function () { close(true); });
            mask.addEventListener('click', function (e) {
                if (e.target === mask) {
                    close(false);
                }
            });
            document.addEventListener('keydown', onKey);
            okBtn.focus();
        });
    }

    /* ======================================================================
     * 2. AJAX Request Helper
     * ====================================================================== */
    function postForm(url, formData) {
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            body: formData
        }).then(function (resp) {
            return resp.text().then(function (text) {
                var json = null;
                try {
                    json = JSON.parse(text);
                } catch (err) {
                    json = {
                        ok: resp.ok,
                        msg: resp.ok ? '操作成功' : ('请求失败 (HTTP ' + resp.status + ')'),
                        raw: text
                    };
                }
                return json;
            });
        });
    }

    function appendPayloadToFormData(fd, payload) {
        if (!payload || typeof payload !== 'object') {
            return;
        }
        Object.keys(payload).forEach(function (k) {
            var v = payload[k];
            if (Array.isArray(v)) {
                v.forEach(function (item) {
                    fd.append(k + '[]', String(item));
                });
            } else if (v !== null && v !== undefined) {
                fd.append(k, String(v));
            }
        });
    }

    /* ======================================================================
     * 3. Clipboard & .txt Download Helpers
     * ====================================================================== */
    function copyText(text) {
        var value = String(text || '');
        if (!value) {
            toast('没有可复制的内容', 'warn');
            return;
        }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(value).then(function () {
                toast('已复制到剪贴板', 'success');
            }, function () {
                fallbackCopy(value);
            });
        } else {
            fallbackCopy(value);
        }
    }

    function fallbackCopy(value) {
        var ta = document.createElement('textarea');
        ta.value = value;
        ta.style.position = 'fixed';
        ta.style.left = '-9999px';
        document.body.appendChild(ta);
        ta.select();
        try {
            document.execCommand('copy');
            toast('已复制到剪贴板', 'success');
        } catch (err) {
            toast('复制失败，请手动选中复制', 'error');
        }
        document.body.removeChild(ta);
    }

    function downloadTxt(filename, content) {
        var text = String(content || '');
        if (!text.trim()) {
            toast('当前没有可导出的内容', 'warn');
            return;
        }
        var blob = new Blob([text], { type: 'text/plain;charset=utf-8' });
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = filename || 'export.txt';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
    }

    /* ======================================================================
     * 4. Conditional Dependencies, Inner Tabs, Repeaters, Select-All
     * ====================================================================== */
    function initDependencies() {
        var depNodes = document.querySelectorAll('[data-ws-dep]');
        if (!depNodes.length) {
            return;
        }

        function readCtrlValue(name) {
            var nodes = document.querySelectorAll('[data-ws-ctrl="' + name + '"], [name="' + name + '"]');
            if (!nodes.length) {
                return '';
            }
            var first = nodes[0];
            if (first.type === 'radio') {
                for (var i = 0; i < nodes.length; i++) {
                    if (nodes[i].checked) {
                        return String(nodes[i].value);
                    }
                }
                return '';
            }
            if (first.type === 'checkbox') {
                return first.checked ? '1' : '0';
            }
            return String(first.value);
        }

        function evaluate() {
            depNodes.forEach(function (el) {
                var expr = el.getAttribute('data-ws-dep') || '';
                var isNot = expr.indexOf('!=') !== -1;
                var parts = expr.split(isNot ? '!=' : '=');
                if (parts.length !== 2) {
                    return;
                }
                var key = parts[0].trim();
                var expectedList = parts[1].split('|').map(function (s) { return s.trim(); });
                var actual = readCtrlValue(key);
                var matched = expectedList.indexOf(actual) !== -1;
                el.hidden = isNot ? matched : !matched;
            });
        }

        document.addEventListener('change', function (e) {
            if (e.target && (e.target.hasAttribute('data-ws-ctrl') || e.target.name)) {
                evaluate();
            }
        });
        evaluate();
    }

    function initInnerTabs() {
        document.querySelectorAll('[data-ws-tabs]').forEach(function (group) {
            var btns = group.querySelectorAll('[data-ws-tab-btn]');
            var panes = group.querySelectorAll('[data-ws-tab-pane]');
            btns.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var target = btn.getAttribute('data-ws-tab-btn');
                    btns.forEach(function (b) {
                        b.classList.toggle('is-active', b === btn);
                    });
                    panes.forEach(function (p) {
                        p.hidden = p.getAttribute('data-ws-tab-pane') !== target;
                    });
                });
            });
        });
    }

    function reindexRepeater(box) {
        var prefix = box.getAttribute('data-ws-repeater') || '';
        if (!prefix) {
            return;
        }
        var items = box.querySelectorAll('.ws-repeater-item');
        items.forEach(function (item, idx) {
            item.querySelectorAll('[data-ws-field]').forEach(function (input) {
                var field = input.getAttribute('data-ws-field');
                if (field) {
                    input.name = prefix + '[' + idx + '][' + field + ']';
                }
            });
        });
    }

    function initRepeaters() {
        document.querySelectorAll('[data-ws-repeater]').forEach(function (box) {
            var list = box.querySelector('.ws-repeater-list');
            var tpl = box.querySelector('template[data-ws-repeater-tpl]');
            var addBtn = box.querySelector('[data-ws-repeater-add]');
            if (!list || !tpl) {
                return;
            }

            if (addBtn) {
                addBtn.addEventListener('click', function () {
                    var frag = tpl.content.cloneNode(true);
                    list.appendChild(frag);
                    reindexRepeater(box);
                });
            }

            list.addEventListener('click', function (e) {
                var btn = e.target.closest('[data-ws-repeater-op]');
                if (!btn) {
                    return;
                }
                var op = btn.getAttribute('data-ws-repeater-op');
                var item = btn.closest('.ws-repeater-item');
                if (!item) {
                    return;
                }
                if (op === 'remove') {
                    item.parentNode.removeChild(item);
                    reindexRepeater(box);
                } else if (op === 'up' && item.previousElementSibling) {
                    list.insertBefore(item, item.previousElementSibling);
                    reindexRepeater(box);
                } else if (op === 'down' && item.nextElementSibling) {
                    list.insertBefore(item.nextElementSibling, item);
                    reindexRepeater(box);
                }
            });

            reindexRepeater(box);
        });
    }

    function initSelectAll() {
        document.querySelectorAll('[data-ws-check-all]').forEach(function (master) {
            var scope = master.closest('[data-ws-bulk-scope]') || document;
            function updateCount() {
                var checked = scope.querySelectorAll('.ws-row-check:checked').length;
                scope.querySelectorAll('[data-ws-selected-count]').forEach(function (el) {
                    el.textContent = String(checked);
                });
            }
            master.addEventListener('change', function () {
                var rows = scope.querySelectorAll('.ws-row-check:not(:disabled)');
                rows.forEach(function (cb) {
                    cb.checked = master.checked;
                });
                updateCount();
            });
            scope.addEventListener('change', function (e) {
                if (e.target && e.target.classList.contains('ws-row-check')) {
                    var rows = scope.querySelectorAll('.ws-row-check:not(:disabled)');
                    var allOn = rows.length > 0;
                    rows.forEach(function (cb) {
                        if (!cb.checked) {
                            allOn = false;
                        }
                    });
                    master.checked = allOn;
                    updateCount();
                }
            });
            updateCount();
        });
    }

    function initGatewayToggles() {
        document.querySelectorAll('[data-ws-gw-toggle]').forEach(function (cb) {
            var card = cb.closest('.ws-gw-card');
            if (!card) {
                return;
            }
            var body = card.querySelector('.ws-gw-body');
            var badge = card.querySelector('[data-ws-gw-badge]');
            function sync() {
                var on = !!cb.checked;
                if (body) {
                    body.hidden = !on;
                }
                if (badge) {
                    badge.textContent = on ? '已开启' : '未启用';
                    badge.className = 'ws-badge ' + (on ? 'ws-badge-green' : '');
                }
            }
            cb.addEventListener('change', sync);
            sync();
        });
    }

    /* ======================================================================
     * 5. Declarative AJAX Forms, Buttons, Bulk Actions & Copy/Download
     * ====================================================================== */
    function initActions() {
        // Copy buttons
        document.addEventListener('click', function (e) {
            var copyBtn = e.target.closest('[data-ws-copy]');
            if (copyBtn) {
                e.preventDefault();
                var text = copyBtn.getAttribute('data-ws-copy-text');
                if (text === null) {
                    var targetSel = copyBtn.getAttribute('data-ws-copy');
                    var targetEl = targetSel ? document.querySelector(targetSel) : null;
                    text = targetEl ? (targetEl.value !== undefined ? targetEl.value : targetEl.textContent) : '';
                }
                copyText(text);
                return;
            }

            var dlBtn = e.target.closest('[data-ws-download-txt]');
            if (dlBtn) {
                e.preventDefault();
                var sel = dlBtn.getAttribute('data-ws-download-txt');
                var fname = dlBtn.getAttribute('data-ws-filename') || 'wishop-export.txt';
                var el = sel ? document.querySelector(sel) : null;
                var content = el ? (el.value !== undefined ? el.value : el.textContent) : '';
                downloadTxt(fname, content);
                return;
            }

            // Single AJAX button
            var ajaxBtn = e.target.closest('[data-ws-ajax-btn]');
            if (ajaxBtn) {
                e.preventDefault();
                var url = ajaxBtn.getAttribute('data-ws-url');
                if (!url) {
                    return;
                }
                var confirmMsg = ajaxBtn.getAttribute('data-ws-confirm') || '';
                var run = function () {
                    var fd = new FormData();
                    var rawPayload = ajaxBtn.getAttribute('data-ws-payload');
                    if (rawPayload) {
                        try {
                            appendPayloadToFormData(fd, JSON.parse(rawPayload));
                        } catch (err) {
                            // ignore
                        }
                    }
                    // Optional sibling days selector
                    var daysSel = ajaxBtn.getAttribute('data-ws-days-select');
                    if (daysSel) {
                        var selNode = document.querySelector(daysSel);
                        if (selNode) {
                            fd.set('days', selNode.value);
                        }
                    }
                    ajaxBtn.classList.add('is-loading');
                    postForm(url, fd).then(function (res) {
                        ajaxBtn.classList.remove('is-loading');
                        if (res && res.ok) {
                            toast(res.msg || '操作成功', 'success');
                            if (ajaxBtn.getAttribute('data-ws-reload') !== '0') {
                                setTimeout(function () { window.location.reload(); }, 650);
                            }
                        } else {
                            toast((res && res.msg) || '操作失败', 'error');
                        }
                    }, function () {
                        ajaxBtn.classList.remove('is-loading');
                        toast('网络请求失败，请重试', 'error');
                    });
                };

                if (confirmMsg) {
                    confirmModal(confirmMsg).then(function (ok) {
                        if (ok) {
                            run();
                        }
                    });
                } else {
                    run();
                }
                return;
            }

            // Bulk action button
            var bulkBtn = e.target.closest('[data-ws-bulk-btn]');
            if (bulkBtn) {
                e.preventDefault();
                var scope = bulkBtn.closest('[data-ws-bulk-scope]') || document;
                var checkedNodes = scope.querySelectorAll('.ws-row-check:checked');
                var ids = [];
                checkedNodes.forEach(function (cb) {
                    ids.push(cb.value);
                });
                var allowEmpty = bulkBtn.getAttribute('data-ws-allow-empty') === '1';
                if (!allowEmpty && ids.length === 0) {
                    toast('请先勾选至少一条记录', 'warn');
                    return;
                }
                var bulkUrl = bulkBtn.getAttribute('data-ws-url');
                if (!bulkUrl) {
                    return;
                }
                var bulkConfirm = bulkBtn.getAttribute('data-ws-confirm') || ('确认对选中的 ' + ids.length + ' 条记录执行此操作？');
                confirmModal(bulkConfirm).then(function (ok) {
                    if (!ok) {
                        return;
                    }
                    var fd = new FormData();
                    ids.forEach(function (id) {
                        fd.append('ids[]', id);
                    });
                    var rawExtra = bulkBtn.getAttribute('data-ws-payload');
                    if (rawExtra) {
                        try {
                            appendPayloadToFormData(fd, JSON.parse(rawExtra));
                        } catch (err) {
                            // ignore
                        }
                    }
                    bulkBtn.classList.add('is-loading');
                    postForm(bulkUrl, fd).then(function (res) {
                        bulkBtn.classList.remove('is-loading');
                        if (res && res.ok) {
                            toast(res.msg || '批量操作成功', 'success');
                            setTimeout(function () { window.location.reload(); }, 650);
                        } else {
                            toast((res && res.msg) || '批量操作失败', 'error');
                        }
                    }, function () {
                        bulkBtn.classList.remove('is-loading');
                        toast('网络请求失败', 'error');
                    });
                });
            }
        });

        // AJAX Forms
        document.querySelectorAll('form[data-ws-ajax-form]').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var confirmMsg = form.getAttribute('data-ws-confirm') || '';
                var dynamicConfirmFn = form.getAttribute('data-ws-confirm-fn');
                if (dynamicConfirmFn && typeof window[dynamicConfirmFn] === 'function') {
                    confirmMsg = window[dynamicConfirmFn](form) || confirmMsg;
                }
                var doSubmit = function () {
                    var submitBtns = form.querySelectorAll('button[type="submit"]');
                    submitBtns.forEach(function (b) { b.classList.add('is-loading'); });
                    var fd = new FormData(form);
                    postForm(form.action, fd).then(function (res) {
                        submitBtns.forEach(function (b) { b.classList.remove('is-loading'); });
                        if (res && res.ok) {
                            toast(res.msg || '保存成功', 'success');
                            var cbName = form.getAttribute('data-ws-callback');
                            if (cbName && typeof window[cbName] === 'function') {
                                window[cbName](res, form);
                            }
                            if (form.getAttribute('data-ws-reload') === '1') {
                                setTimeout(function () { window.location.reload(); }, 650);
                            }
                        } else {
                            toast((res && res.msg) || '操作失败', 'error');
                        }
                    }, function () {
                        submitBtns.forEach(function (b) { b.classList.remove('is-loading'); });
                        toast('网络请求失败，请检查服务日志', 'error');
                    });
                };

                if (confirmMsg) {
                    confirmModal(confirmMsg).then(function (ok) {
                        if (ok) {
                            doSubmit();
                        }
                    });
                } else {
                    doSubmit();
                }
            });
        });
    }

    /* ======================================================================
     * 6. Pure HTML5 Canvas Retina Charts (Area Chart + Grouped Bar Chart)
     *    Zero external CDN, dual-axis support, interactive hover tooltip &
     *    clickable legend toggles, automatic Dark/Light theme adaptation.
     * ====================================================================== */
    function isDarkTheme() {
        return document.documentElement.getAttribute('data-theme') === 'dark';
    }

    function getChartPalette() {
        var dark = isDarkTheme();
        return {
            text: dark ? '#9ca3af' : '#64748b',
            grid: dark ? 'rgba(255,255,255,0.08)' : 'rgba(15,23,42,0.07)',
            axis: dark ? 'rgba(255,255,255,0.14)' : 'rgba(15,23,42,0.14)',
            crosshair: dark ? 'rgba(148,163,184,0.38)' : 'rgba(37,99,235,0.28)',
            hoverBand: dark ? 'rgba(255,255,255,0.04)' : 'rgba(37,99,235,0.05)',
            surface: dark ? '#1a1d24' : '#ffffff'
        };
    }

    function niceMax(rawMax) {
        var m = Number(rawMax) || 0;
        if (m <= 0) {
            return 10;
        }
        var exp = Math.floor(Math.log10(m));
        var base = Math.pow(10, exp);
        var frac = m / base;
        var niceFrac = frac <= 1 ? 1 : (frac <= 2 ? 2 : (frac <= 5 ? 5 : 10));
        return niceFrac * base;
    }

    function formatAxisNum(val, isMoney) {
        var n = Number(val) || 0;
        var prefix = isMoney ? '¥' : '';
        if (n >= 10000) {
            return prefix + (n / 10000).toFixed(n % 10000 === 0 ? 0 : 1) + 'w';
        }
        if (n >= 1000) {
            return prefix + (n / 1000).toFixed(n % 1000 === 0 ? 0 : 1) + 'k';
        }
        return prefix + (Math.round(n * 100) / 100);
    }

    function hexToRgba(hex, alpha) {
        var clean = String(hex || '#2563eb').replace('#', '');
        if (clean.length === 3) {
            clean = clean[0] + clean[0] + clean[1] + clean[1] + clean[2] + clean[2];
        }
        var num = parseInt(clean, 16);
        var r = (num >> 16) & 255;
        var g = (num >> 8) & 255;
        var b = num & 255;
        return 'rgba(' + r + ',' + g + ',' + b + ',' + alpha + ')';
    }

    function setupChartTooltip(wrap) {
        var tt = wrap.querySelector('.ws-chart-tooltip');
        if (!tt) {
            tt = document.createElement('div');
            tt.className = 'ws-chart-tooltip';
            wrap.appendChild(tt);
        }
        return tt;
    }

    function positionTooltip(tt, wrap, px, py) {
        var w = wrap.clientWidth;
        var h = wrap.clientHeight;
        var tw = tt.offsetWidth || 170;
        var th = tt.offsetHeight || 90;
        var left = px + 14;
        if (left + tw > w - 8) {
            left = px - tw - 14;
        }
        if (left < 6) {
            left = 6;
        }
        var top = Math.max(8, Math.min(py - th / 2, h - th - 8));
        tt.style.left = left + 'px';
        tt.style.top = top + 'px';
    }

    function bindLegend(legendEl, seriesList, onToggle) {
        if (!legendEl) {
            return;
        }
        legendEl.innerHTML = '';
        seriesList.forEach(function (s, idx) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'ws-legend-btn' + (s.hidden ? ' is-off' : '');
            var dot = document.createElement('span');
            dot.className = 'ws-legend-dot';
            dot.style.background = s.color;
            btn.appendChild(dot);
            btn.appendChild(document.createTextNode(s.name));
            btn.addEventListener('click', function () {
                s.hidden = !s.hidden;
                btn.classList.toggle('is-off', !!s.hidden);
                onToggle(idx);
            });
            legendEl.appendChild(btn);
        });
    }

    function createCanvasChart(canvas, config, mode) {
        if (!canvas || !config || !Array.isArray(config.labels)) {
            return null;
        }
        var wrap = canvas.parentElement;
        var tt = setupChartTooltip(wrap);
        var seriesList = (config.series || []).map(function (s) {
            return {
                name: String(s.name || ''),
                color: String(s.color || '#2563eb'),
                axis: s.axis === 'right' ? 'right' : 'left',
                unit: String(s.unit || ''),
                prefix: String(s.prefix || ''),
                data: (s.data || []).map(function (v) { return Number(v) || 0; }),
                hidden: false
            };
        });
        var labels = config.labels.map(String);
        var hoverIndex = -1;

        var legendEl = config.legendId ? document.getElementById(config.legendId) : null;
        bindLegend(legendEl, seriesList, function () { draw(); });

        function computeScales() {
            var leftMax = 0;
            var rightMax = 0;
            var hasRight = false;
            seriesList.forEach(function (s) {
                if (s.hidden) {
                    return;
                }
                var localMax = 0;
                for (var i = 0; i < s.data.length; i++) {
                    if (s.data[i] > localMax) {
                        localMax = s.data[i];
                    }
                }
                if (s.axis === 'right') {
                    hasRight = true;
                    if (localMax > rightMax) {
                        rightMax = localMax;
                    }
                } else {
                    if (localMax > leftMax) {
                        leftMax = localMax;
                    }
                }
            });
            return {
                leftMax: niceMax(leftMax),
                rightMax: niceMax(rightMax),
                hasRight: hasRight
            };
        }

        function draw() {
            var dpr = Math.max(window.devicePixelRatio || 1, 1);
            var w = wrap.clientWidth || 600;
            var h = wrap.clientHeight || 300;
            canvas.width = Math.round(w * dpr);
            canvas.height = Math.round(h * dpr);
            var ctx = canvas.getContext('2d');
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            ctx.clearRect(0, 0, w, h);

            var pal = getChartPalette();
            var scales = computeScales();
            var pad = {
                top: 18,
                right: scales.hasRight ? 50 : 18,
                bottom: 30,
                left: 58
            };
            var plotW = Math.max(w - pad.left - pad.right, 40);
            var plotH = Math.max(h - pad.top - pad.bottom, 40);
            var n = labels.length;

            ctx.font = '11px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
            ctx.textBaseline = 'middle';

            // Horizontal grid lines + Y labels
            var ticks = 5;
            for (var t = 0; t <= ticks; t++) {
                var ratio = t / ticks;
                var y = pad.top + plotH - ratio * plotH;
                ctx.strokeStyle = t === 0 ? pal.axis : pal.grid;
                ctx.lineWidth = 1;
                ctx.beginPath();
                ctx.moveTo(pad.left, Math.round(y) + 0.5);
                ctx.lineTo(pad.left + plotW, Math.round(y) + 0.5);
                ctx.stroke();

                ctx.fillStyle = pal.text;
                ctx.textAlign = 'right';
                ctx.fillText(formatAxisNum(scales.leftMax * ratio, true), pad.left - 8, y);

                if (scales.hasRight) {
                    ctx.textAlign = 'left';
                    ctx.fillText(formatAxisNum(scales.rightMax * ratio, false), pad.left + plotW + 8, y);
                }
            }

            if (n === 0) {
                ctx.fillStyle = pal.text;
                ctx.textAlign = 'center';
                ctx.fillText('暂无统计数据', pad.left + plotW / 2, pad.top + plotH / 2);
                return;
            }

            var xStep = mode === 'bar'
                ? plotW / n
                : (n > 1 ? plotW / (n - 1) : plotW);

            function getX(i) {
                if (mode === 'bar') {
                    return pad.left + xStep * (i + 0.5);
                }
                return n > 1 ? pad.left + xStep * i : pad.left + plotW / 2;
            }

            function getY(val, axis) {
                var max = axis === 'right' ? scales.rightMax : scales.leftMax;
                var pct = max > 0 ? Math.min(Math.max(val / max, 0), 1) : 0;
                return pad.top + plotH - pct * plotH;
            }

            // X-axis labels (thin out automatically if crowded)
            var maxLabels = Math.max(Math.floor(plotW / 52), 2);
            var labelStep = Math.max(Math.ceil(n / maxLabels), 1);
            ctx.fillStyle = pal.text;
            ctx.textAlign = 'center';
            ctx.textBaseline = 'top';
            for (var xi = 0; xi < n; xi++) {
                if (xi % labelStep === 0 || xi === n - 1) {
                    ctx.fillText(labels[xi], getX(xi), pad.top + plotH + 8);
                }
            }

            if (mode === 'area') {
                // Hover crosshair
                if (hoverIndex >= 0 && hoverIndex < n) {
                    var hx = getX(hoverIndex);
                    ctx.strokeStyle = pal.crosshair;
                    ctx.lineWidth = 1;
                    ctx.setLineDash([4, 3]);
                    ctx.beginPath();
                    ctx.moveTo(hx, pad.top);
                    ctx.lineTo(hx, pad.top + plotH);
                    ctx.stroke();
                    ctx.setLineDash([]);
                }

                // Draw area fills + smooth curves
                seriesList.forEach(function (s) {
                    if (s.hidden) {
                        return;
                    }
                    var pts = [];
                    for (var i = 0; i < n; i++) {
                        pts.push({ x: getX(i), y: getY(s.data[i] || 0, s.axis) });
                    }

                    // Area gradient
                    ctx.save();
                    ctx.beginPath();
                    ctx.moveTo(pts[0].x, pad.top + plotH);
                    ctx.lineTo(pts[0].x, pts[0].y);
                    for (var j = 0; j < pts.length - 1; j++) {
                        var xc = (pts[j].x + pts[j + 1].x) / 2;
                        var yc = (pts[j].y + pts[j + 1].y) / 2;
                        ctx.quadraticCurveTo(pts[j].x, pts[j].y, xc, yc);
                    }
                    if (pts.length > 1) {
                        var last = pts[pts.length - 1];
                        ctx.lineTo(last.x, last.y);
                    }
                    ctx.lineTo(pts[pts.length - 1].x, pad.top + plotH);
                    ctx.closePath();
                    var grad = ctx.createLinearGradient(0, pad.top, 0, pad.top + plotH);
                    grad.addColorStop(0, hexToRgba(s.color, isDarkTheme() ? 0.24 : 0.18));
                    grad.addColorStop(1, hexToRgba(s.color, 0.01));
                    ctx.fillStyle = grad;
                    ctx.fill();
                    ctx.restore();

                    // Smooth stroke
                    ctx.beginPath();
                    ctx.moveTo(pts[0].x, pts[0].y);
                    for (var k = 0; k < pts.length - 1; k++) {
                        var cx = (pts[k].x + pts[k + 1].x) / 2;
                        var cy = (pts[k].y + pts[k + 1].y) / 2;
                        ctx.quadraticCurveTo(pts[k].x, pts[k].y, cx, cy);
                    }
                    if (pts.length > 1) {
                        ctx.lineTo(pts[pts.length - 1].x, pts[pts.length - 1].y);
                    }
                    ctx.strokeStyle = s.color;
                    ctx.lineWidth = 2.2;
                    ctx.lineJoin = 'round';
                    ctx.lineCap = 'round';
                    ctx.stroke();

                    // Hover active point
                    if (hoverIndex >= 0 && hoverIndex < pts.length) {
                        var p = pts[hoverIndex];
                        ctx.beginPath();
                        ctx.arc(p.x, p.y, 4.5, 0, Math.PI * 2);
                        ctx.fillStyle = pal.surface;
                        ctx.fill();
                        ctx.lineWidth = 2.5;
                        ctx.strokeStyle = s.color;
                        ctx.stroke();
                    }
                });
            } else {
                // Grouped bar chart
                var visibleSeries = seriesList.filter(function (s) { return !s.hidden; });
                var m = visibleSeries.length;
                if (hoverIndex >= 0 && hoverIndex < n) {
                    ctx.fillStyle = pal.hoverBand;
                    ctx.fillRect(pad.left + hoverIndex * xStep, pad.top, xStep, plotH);
                }
                if (m > 0) {
                    var groupW = Math.min(xStep * 0.72, m * 26);
                    var gap = Math.min(4, groupW * 0.08);
                    var barW = Math.max((groupW - gap * (m - 1)) / m, 4);
                    for (var gi = 0; gi < n; gi++) {
                        var cxBar = pad.left + xStep * (gi + 0.5);
                        var startX = cxBar - (m * barW + (m - 1) * gap) / 2;
                        for (var si = 0; si < m; si++) {
                            var sBar = visibleSeries[si];
                            var val = sBar.data[gi] || 0;
                            var yTop = getY(val, sBar.axis);
                            var barH = Math.max(pad.top + plotH - yTop, val > 0 ? 2 : 0);
                            var bx = startX + si * (barW + gap);
                            var r = Math.min(4, barW / 2, barH);
                            ctx.fillStyle = gi === hoverIndex ? sBar.color : hexToRgba(sBar.color, 0.88);
                            if (barH > 0) {
                                ctx.beginPath();
                                ctx.moveTo(bx, pad.top + plotH);
                                ctx.lineTo(bx, yTop + r);
                                ctx.quadraticCurveTo(bx, yTop, bx + r, yTop);
                                ctx.lineTo(bx + barW - r, yTop);
                                ctx.quadraticCurveTo(bx + barW, yTop, bx + barW, yTop + r);
                                ctx.lineTo(bx + barW, pad.top + plotH);
                                ctx.closePath();
                                ctx.fill();
                            }
                        }
                    }
                }
            }
        }

        function updateHover(clientX, clientY) {
            var rect = canvas.getBoundingClientRect();
            var mx = clientX - rect.left;
            var my = clientY - rect.top;
            var scales = computeScales();
            var padLeft = 58;
            var padRight = scales.hasRight ? 50 : 18;
            var plotW = Math.max(rect.width - padLeft - padRight, 40);
            var n = labels.length;
            if (n === 0 || mx < padLeft - 8 || mx > padLeft + plotW + 8) {
                if (hoverIndex !== -1) {
                    hoverIndex = -1;
                    tt.classList.remove('is-visible');
                    draw();
                }
                return;
            }
            var idx = -1;
            if (mode === 'bar') {
                idx = Math.floor(((mx - padLeft) / plotW) * n);
            } else {
                idx = n > 1 ? Math.round(((mx - padLeft) / plotW) * (n - 1)) : 0;
            }
            idx = Math.max(0, Math.min(n - 1, idx));
            hoverIndex = idx;
            draw();

            var html = '<div class="ws-chart-tt-title">' + escapeHtml(labels[idx]) + '</div>';
            seriesList.forEach(function (s) {
                if (s.hidden) {
                    return;
                }
                var v = s.data[idx] || 0;
                var formatted = s.prefix + (s.prefix === '¥' ? v.toFixed(2) : String(v)) + s.unit;
                html += '<div class="ws-chart-tt-row">'
                    + '<span class="ws-chart-tt-name"><span class="ws-legend-dot" style="background:' + s.color + '"></span>' + escapeHtml(s.name) + '</span>'
                    + '<b>' + escapeHtml(formatted) + '</b>'
                    + '</div>';
            });
            tt.innerHTML = html;
            tt.classList.add('is-visible');
            positionTooltip(tt, wrap, mx, my);
        }

        canvas.addEventListener('mousemove', function (e) {
            updateHover(e.clientX, e.clientY);
        });
        canvas.addEventListener('mouseleave', function () {
            hoverIndex = -1;
            tt.classList.remove('is-visible');
            draw();
        });

        draw();
        return { redraw: draw };
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function initDashboardCharts() {
        var instances = [];
        var monthCanvas = document.getElementById('wsMonthChart');
        if (monthCanvas && window.WiShopMonthChartData) {
            var c1 = createCanvasChart(monthCanvas, window.WiShopMonthChartData, 'area');
            if (c1) {
                instances.push(c1);
            }
        }
        var yearCanvas = document.getElementById('wsYearChart');
        if (yearCanvas && window.WiShopYearChartData) {
            var c2 = createCanvasChart(yearCanvas, window.WiShopYearChartData, 'bar');
            if (c2) {
                instances.push(c2);
            }
        }
        if (!instances.length) {
            return;
        }
        var resizeTimer = null;
        window.addEventListener('resize', function () {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(function () {
                instances.forEach(function (inst) { inst.redraw(); });
            }, 120);
        });
        if (typeof MutationObserver !== 'undefined') {
            var mo = new MutationObserver(function () {
                instances.forEach(function (inst) { inst.redraw(); });
            });
            mo.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
        }
    }

    /* ======================================================================
     * 7. Boot
     * ====================================================================== */
    window.WiShopAdmin = {
        toast: toast,
        confirm: confirmModal,
        postForm: postForm,
        copyText: copyText,
        downloadTxt: downloadTxt
    };

    document.addEventListener('DOMContentLoaded', function () {
        initDependencies();
        initInnerTabs();
        initRepeaters();
        initSelectAll();
        initGatewayToggles();
        initActions();
        initDashboardCharts();
    });
})();

(function () {
    'use strict';

    var cfg = window.WiThemeSettingsConfig || {};
    var categories = Array.isArray(cfg.categories) ? cfg.categories : [];

    function esc(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    var toastTimer = null;
    function toast(msg, type) {
        var el = document.getElementById('wtsToast');
        if (!el) return;
        el.textContent = msg;
        el.className = 'wts-toast ' + (type === 'err' ? 'is-err' : 'is-ok');
        el.hidden = false;
        if (toastTimer) clearTimeout(toastTimer);
        toastTimer = setTimeout(function () {
            el.hidden = true;
        }, 3200);
    }

    function uploadFile(file) {
        var fd = new FormData();
        fd.append('file', file);
        return fetch(cfg.uploadUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: fd
        }).then(function (r) { return r.json(); });
    }

    function initNavGroup() {
        var toggle = document.querySelector('[data-wts-nav-toggle]');
        if (!toggle) return;
        toggle.addEventListener('click', function () {
            var grp = toggle.closest('[data-wts-nav-group]');
            if (!grp) return;
            var open = grp.classList.toggle('is-open');
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    }

    function initDeps() {
        var deps = Array.prototype.slice.call(document.querySelectorAll('[data-wts-dep]'));
        if (!deps.length) return;
        function update() {
            deps.forEach(function (row) {
                var expr = row.getAttribute('data-wts-dep') || '';
                var neg = expr.indexOf('!=') !== -1;
                var parts = neg ? expr.split('!=') : expr.split('=');
                if (parts.length !== 2) return;
                var ctrl = document.querySelector('[data-wts-ctrl="' + parts[0] + '"]');
                if (!ctrl) return;
                var cur = ctrl.type === 'checkbox' ? (ctrl.checked ? '1' : '0') : String(ctrl.value || '');
                var matched = neg ? (cur !== parts[1]) : (cur === parts[1]);
                row.hidden = !matched;
            });
        }
        Array.prototype.forEach.call(document.querySelectorAll('[data-wts-ctrl]'), function (ctrl) {
            ctrl.addEventListener('change', update);
        });
        update();
    }

    function initUploads() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-wts-upload]'), function (wrap) {
            var input = wrap.querySelector('.wts-upload-input');
            var fileInput = wrap.querySelector('.wts-upload-file');
            var btn = wrap.querySelector('.wts-upload-btn');
            var clearBtn = wrap.querySelector('.wts-upload-clear');
            var prev = wrap.querySelector('.wts-upload-preview');
            var img = prev ? prev.querySelector('img') : null;

            function syncPrev() {
                var u = (input && input.value || '').trim();
                if (prev && img) {
                    if (u) {
                        img.src = u;
                        prev.hidden = false;
                    } else {
                        img.removeAttribute('src');
                        prev.hidden = true;
                    }
                }
            }

            if (input) input.addEventListener('input', syncPrev);
            if (btn && fileInput) {
                btn.addEventListener('click', function () { fileInput.click(); });
                fileInput.addEventListener('change', function () {
                    var f = fileInput.files && fileInput.files[0];
                    if (!f) return;
                    btn.disabled = true;
                    btn.textContent = '上传中…';
                    uploadFile(f).then(function (res) {
                        if (res && res.ok && res.url) {
                            input.value = res.url;
                            syncPrev();
                            toast('图片上传成功', 'ok');
                        } else {
                            toast((res && res.message) || '上传失败', 'err');
                        }
                    }).catch(function () {
                        toast('网络异常，上传失败', 'err');
                    }).finally(function () {
                        btn.disabled = false;
                        btn.textContent = '上传';
                        fileInput.value = '';
                    });
                });
            }
            if (clearBtn && input) {
                clearBtn.addEventListener('click', function () {
                    input.value = '';
                    syncPrev();
                });
            }
        });
    }

    function initColors() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-wts-color]'), function (wrap) {
            var picker = wrap.querySelector('.wts-color-picker');
            var text = wrap.querySelector('.wts-color-text');
            var clr = wrap.querySelector('.wts-color-clear');
            if (!picker || !text) return;
            picker.addEventListener('input', function () { text.value = picker.value; });
            text.addEventListener('input', function () {
                if (/^#[0-9a-fA-F]{6}$/.test(text.value.trim())) picker.value = text.value.trim();
            });
            if (clr) clr.addEventListener('click', function () { text.value = ''; });
        });
    }

    function initRandomThumbs() {
        var jsonInput = document.getElementById('wtsRandomThumbsJson');
        var grid = document.getElementById('wtsRandGrid');
        if (!jsonInput || !grid) return;
        var items = Array.isArray(cfg.randomThumbs) ? cfg.randomThumbs.slice() : [];

        function render() {
            jsonInput.value = JSON.stringify(items);
            if (!items.length) {
                grid.innerHTML = '<span class="wi-muted">暂未设置随机缩略图</span>';
                return;
            }
            grid.innerHTML = items.map(function (u, idx) {
                return '<div class="wts-thumb-item"><img src="' + esc(u) + '" alt=""><button type="button" class="wts-thumb-del" data-del-thumb="' + idx + '" aria-label="删除">×</button></div>';
            }).join('');
        }

        grid.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-del-thumb]');
            if (!btn) return;
            items.splice(parseInt(btn.getAttribute('data-del-thumb'), 10), 1);
            render();
        });

        var addBtn = document.getElementById('wtsRandAddBtn');
        var urlInput = document.getElementById('wtsRandUrlInput');
        if (addBtn && urlInput) {
            addBtn.addEventListener('click', function () {
                var u = urlInput.value.trim();
                if (!u) return;
                if (items.indexOf(u) === -1) items.push(u);
                urlInput.value = '';
                render();
            });
        }
        var clearBtn = document.getElementById('wtsRandClearBtn');
        if (clearBtn) {
            clearBtn.addEventListener('click', function () {
                items = [];
                render();
            });
        }
        var upBtn = document.getElementById('wtsRandUploadBtn');
        var upFile = document.getElementById('wtsRandFile');
        if (upBtn && upFile) {
            upBtn.addEventListener('click', function () { upFile.click(); });
            upFile.addEventListener('change', function () {
                var files = Array.prototype.slice.call(upFile.files || []);
                if (!files.length) return;
                upBtn.disabled = true;
                Promise.all(files.map(uploadFile)).then(function (list) {
                    list.forEach(function (r) {
                        if (r && r.ok && r.url && items.indexOf(r.url) === -1) items.push(r.url);
                    });
                    render();
                    toast('已添加到随机缩略图集', 'ok');
                }).finally(function () {
                    upBtn.disabled = false;
                    upFile.value = '';
                });
            });
        }
        render();
    }

    function catOptionsHtml(selectedSlug, includeAll) {
        var html = includeAll ? '<option value="*"' + (selectedSlug === '*' ? ' selected' : '') + '>*（全部分类）</option>' : '<option value="">请选择分类</option>';
        categories.forEach(function (c) {
            html += '<option value="' + esc(c.slug) + '"' + (c.slug === selectedSlug ? ' selected' : '') + '>' + esc(c.name) + ' (' + c.count + ')</option>';
        });
        return html;
    }

    function initTermStylesRepeater() {
        var input = document.getElementById('wtsTermStylesJson');
        var list = document.getElementById('wtsTermStylesList');
        var addBtn = document.getElementById('wtsAddTermStyleBtn');
        if (!input || !list || !addBtn) return;
        var rows = Array.isArray(cfg.termItemStyles) ? cfg.termItemStyles.slice() : [];

        function sync() { input.value = JSON.stringify(rows); }
        function render() {
            sync();
            if (!rows.length) {
                list.innerHTML = '<p class="wi-muted">暂无分类独立布局覆盖规则，所有分类均使用默认列表布局。</p>';
                return;
            }
            list.innerHTML = rows.map(function (r, idx) {
                return '<div class="wts-rep-card" data-idx="' + idx + '">'
                    + '<div class="wts-rep-head"><span>分类覆盖规则 #' + (idx + 1) + '</span><button type="button" class="wi-btn wi-btn-s wi-danger" data-rep-del="' + idx + '">删除</button></div>'
                    + '<div class="wts-grid-3">'
                    + '<div><label class="wts-sublabel">关联分类</label><select class="text" data-k="cat_slug">' + catOptionsHtml(r.cat_slug || '', false) + '</select></div>'
                    + '<div><label class="wts-sublabel">卡片风格</label><select class="text" data-k="list_style">'
                    + ['grid', 'poster', 'list', 'minimal'].map(function (s) { return '<option value="' + s + '"' + (r.list_style === s ? ' selected' : '') + '>' + s + '</option>'; }).join('')
                    + '</select></div>'
                    + '<div><label class="wts-sublabel">缩略图比例 / 列数</label><div style="display:flex;gap:6px;">'
                    + '<select class="text" data-k="thumb_ratio">' + ['2/3', '3/4', '1/1', '4/3', '3/2', '16/9', '21/9'].map(function (rt) { return '<option value="' + rt + '"' + ((r.thumb_ratio || '3/2') === rt ? ' selected' : '') + '>' + rt + '</option>'; }).join('') + '</select>'
                    + '<select class="text" data-k="list_columns">' + [1, 2, 3, 4, 5, 6].map(function (c) { return '<option value="' + c + '"' + (Number(r.list_columns || 4) === c ? ' selected' : '') + '>' + c + '列</option>'; }).join('') + '</select>'
                    + '</div></div></div>'
                    + '<div class="wts-checks" style="margin-top:8px;">'
                    + '<label><input type="checkbox" data-k="show_cat"' + (r.show_cat !== false ? ' checked' : '') + '> 分类</label>'
                    + '<label><input type="checkbox" data-k="show_excerpt"' + (r.show_excerpt !== false ? ' checked' : '') + '> 摘要</label>'
                    + '<label><input type="checkbox" data-k="show_badge"' + (r.show_badge !== false ? ' checked' : '') + '> 徽章</label>'
                    + '<label><input type="checkbox" data-k="show_meta_bar"' + (r.show_meta_bar !== false ? ' checked' : '') + '> 元信息栏</label>'
                    + '</div></div>';
            }).join('');
        }

        list.addEventListener('change', function (e) {
            var card = e.target.closest('.wts-rep-card');
            if (!card) return;
            var idx = parseInt(card.getAttribute('data-idx'), 10);
            var k = e.target.getAttribute('data-k');
            if (!k || !rows[idx]) return;
            if (e.target.type === 'checkbox') rows[idx][k] = e.target.checked;
            else if (k === 'list_columns') rows[idx][k] = parseInt(e.target.value, 10) || 4;
            else rows[idx][k] = e.target.value;
            sync();
        });
        list.addEventListener('click', function (e) {
            var del = e.target.closest('[data-rep-del]');
            if (!del) return;
            rows.splice(parseInt(del.getAttribute('data-rep-del'), 10), 1);
            render();
        });
        addBtn.addEventListener('click', function () {
            rows.push({ cat_slug: '', list_style: 'grid', thumb_ratio: '3/2', list_columns: 4, show_cat: true, show_excerpt: true, show_badge: true, show_meta_bar: true });
            render();
        });
        render();
    }

    function initFaqRepeater() {
        var input = document.getElementById('wtsFaqJson');
        var list = document.getElementById('wtsFaqList');
        var addBtn = document.getElementById('wtsAddFaqBtn');
        if (!input || !list || !addBtn) return;
        var rows = Array.isArray(cfg.postFaqItems) ? cfg.postFaqItems.slice() : [];
        function sync() { input.value = JSON.stringify(rows); }
        function render() {
            sync();
            list.innerHTML = rows.map(function (r, idx) {
                return '<div class="wts-rep-card" data-idx="' + idx + '">'
                    + '<div class="wts-rep-head"><span>FAQ #' + (idx + 1) + '</span><button type="button" class="wi-btn wi-btn-s wi-danger" data-rep-del="' + idx + '">删除</button></div>'
                    + '<input type="text" class="text" data-k="title" placeholder="问题标题" value="' + esc(r.title || '') + '" style="margin-bottom:6px;">'
                    + '<textarea class="text" rows="2" data-k="desc" placeholder="详细解答">' + esc(r.desc || '') + '</textarea>'
                    + '</div>';
            }).join('');
        }
        list.addEventListener('input', function (e) {
            var card = e.target.closest('.wts-rep-card');
            if (!card) return;
            var idx = parseInt(card.getAttribute('data-idx'), 10);
            var k = e.target.getAttribute('data-k');
            if (k && rows[idx]) { rows[idx][k] = e.target.value; sync(); }
        });
        list.addEventListener('click', function (e) {
            var del = e.target.closest('[data-rep-del]');
            if (!del) return;
            rows.splice(parseInt(del.getAttribute('data-rep-del'), 10), 1);
            render();
        });
        addBtn.addEventListener('click', function () {
            rows.push({ title: '', desc: '' });
            render();
        });
        render();
    }

    function initFooterLinksRepeater() {
        var input = document.getElementById('wtsFooterLinksJson');
        var list = document.getElementById('wtsFooterLinksList');
        var addBtn = document.getElementById('wtsAddFooterLinkBtn');
        if (!input || !list || !addBtn) return;
        var rows = Array.isArray(cfg.footerLinks) ? cfg.footerLinks.slice() : [];
        function sync() { input.value = JSON.stringify(rows); }
        function render() {
            sync();
            list.innerHTML = rows.map(function (r, idx) {
                return '<div class="wts-rep-card" data-idx="' + idx + '">'
                    + '<div class="wts-rep-head"><span>友链 #' + (idx + 1) + '</span><button type="button" class="wi-btn wi-btn-s wi-danger" data-rep-del="' + idx + '">删除</button></div>'
                    + '<div class="wts-grid-2">'
                    + '<input type="text" class="text" data-k="title" placeholder="站点名称" value="' + esc(r.title || '') + '">'
                    + '<input type="text" class="text" data-k="href" placeholder="https://..." value="' + esc(r.href || '') + '">'
                    + '</div></div>';
            }).join('');
        }
        list.addEventListener('input', function (e) {
            var card = e.target.closest('.wts-rep-card');
            if (!card) return;
            var idx = parseInt(card.getAttribute('data-idx'), 10);
            var k = e.target.getAttribute('data-k');
            if (k && rows[idx]) { rows[idx][k] = e.target.value; sync(); }
        });
        list.addEventListener('click', function (e) {
            var del = e.target.closest('[data-rep-del]');
            if (!del) return;
            rows.splice(parseInt(del.getAttribute('data-rep-del'), 10), 1);
            render();
        });
        addBtn.addEventListener('click', function () {
            rows.push({ title: '', href: '' });
            render();
        });
        render();
    }

    function initFilterRepeaters() {
        var defsInput = document.getElementById('wtsCustomFiltersJson');
        var defsList = document.getElementById('wtsCustomFiltersList');
        var defsAdd = document.getElementById('wtsAddCustomFilterBtn');
        if (defsInput && defsList && defsAdd) {
            var defs = Array.isArray(cfg.customFilters) ? cfg.customFilters.slice() : [];
            function syncDefs() { defsInput.value = JSON.stringify(defs); }
            function renderDefs() {
                syncDefs();
                defsList.innerHTML = defs.map(function (d, idx) {
                    var optsStr = Array.isArray(d.options) ? d.options.join(', ') : '';
                    return '<div class="wts-rep-card" data-idx="' + idx + '">'
                        + '<div class="wts-rep-head"><span>筛选维度 #' + (idx + 1) + '</span><button type="button" class="wi-btn wi-btn-s wi-danger" data-rep-del="' + idx + '">删除</button></div>'
                        + '<div class="wts-grid-3">'
                        + '<div><label class="wts-sublabel">显示名称</label><input type="text" class="text" data-k="name" value="' + esc(d.name || '') + '" placeholder="如：机房地区"></div>'
                        + '<div><label class="wts-sublabel">字段标识（英文）</label><input type="text" class="text" data-k="key" value="' + esc(d.key || '') + '" placeholder="如：filter_region"></div>'
                        + '<div><label class="wts-sublabel">可选项（逗号分隔）</label><input type="text" class="text" data-k="options" value="' + esc(optsStr) + '" placeholder="香港,日本,美国"></div>'
                        + '</div></div>';
                }).join('');
            }
            defsList.addEventListener('input', function (e) {
                var card = e.target.closest('.wts-rep-card');
                if (!card) return;
                var idx = parseInt(card.getAttribute('data-idx'), 10);
                var k = e.target.getAttribute('data-k');
                if (!k || !defs[idx]) return;
                if (k === 'options') {
                    defs[idx].options = e.target.value.split(/[,，|]+/).map(function (s) { return s.trim(); }).filter(Boolean);
                } else {
                    defs[idx][k] = e.target.value;
                }
                syncDefs();
            });
            defsList.addEventListener('click', function (e) {
                var del = e.target.closest('[data-rep-del]');
                if (!del) return;
                defs.splice(parseInt(del.getAttribute('data-rep-del'), 10), 1);
                renderDefs();
            });
            defsAdd.addEventListener('click', function () {
                defs.push({ name: '', key: '', options: [] });
                renderDefs();
            });
            renderDefs();
        }

        var rulesInput = document.getElementById('wtsFilterRulesJson');
        var rulesList = document.getElementById('wtsFilterRulesList');
        var rulesAdd = document.getElementById('wtsAddFilterRuleBtn');
        if (rulesInput && rulesList && rulesAdd) {
            var rules = Array.isArray(cfg.filterRules) ? cfg.filterRules.slice() : [];
            function syncRules() { rulesInput.value = JSON.stringify(rules); }
            function renderRules() {
                syncRules();
                rulesList.innerHTML = rules.map(function (r, idx) {
                    var topStr = Array.isArray(r.top_cat_slugs) ? r.top_cat_slugs.join(',') : '';
                    var cfStr = Array.isArray(r.custom_fields) ? r.custom_fields.join(',') : '';
                    return '<div class="wts-rep-card" data-idx="' + idx + '">'
                        + '<div class="wts-rep-head"><span>分类筛选规则 #' + (idx + 1) + '</span><button type="button" class="wi-btn wi-btn-s wi-danger" data-rep-del="' + idx + '">删除</button></div>'
                        + '<div class="wts-grid-3">'
                        + '<div><label class="wts-sublabel">生效分类</label><select class="text" data-k="cat_slug">' + catOptionsHtml(r.cat_slug || '*', true) + '</select></div>'
                        + '<div><label class="wts-sublabel">顶部分类切换（slug 逗号分隔）</label><input type="text" class="text" data-k="top_cat_slugs" value="' + esc(topStr) + '" placeholder="留空自动读顶级分类"></div>'
                        + '<div><label class="wts-sublabel">关联自定义维度（key 逗号分隔）</label><input type="text" class="text" data-k="custom_fields" value="' + esc(cfStr) + '" placeholder="filter_region"></div>'
                        + '</div>'
                        + '<div class="wts-checks" style="margin-top:8px;">'
                        + '<label><input type="checkbox" data-k="show_child_cats"' + (r.show_child_cats !== false ? ' checked' : '') + '> 显示子分类</label>'
                        + '<label><input type="checkbox" data-k="show_tags"' + (r.show_tags !== false ? ' checked' : '') + '> 显示标签筛选</label>'
                        + '<label><input type="checkbox" data-k="show_sort"' + (r.show_sort !== false ? ' checked' : '') + '> 显示排序行</label>'
                        + '</div></div>';
                }).join('');
            }
            rulesList.addEventListener('change', function (e) {
                var card = e.target.closest('.wts-rep-card');
                if (!card) return;
                var idx = parseInt(card.getAttribute('data-idx'), 10);
                var k = e.target.getAttribute('data-k');
                if (!k || !rules[idx]) return;
                if (e.target.type === 'checkbox') rules[idx][k] = e.target.checked;
                else if (k === 'top_cat_slugs' || k === 'custom_fields') {
                    rules[idx][k] = e.target.value.split(/[,，]+/).map(function (s) { return s.trim(); }).filter(Boolean);
                } else {
                    rules[idx][k] = e.target.value;
                }
                syncRules();
            });
            rulesList.addEventListener('click', function (e) {
                var del = e.target.closest('[data-rep-del]');
                if (!del) return;
                rules.splice(parseInt(del.getAttribute('data-rep-del'), 10), 1);
                renderRules();
            });
            rulesAdd.addEventListener('click', function () {
                rules.push({ cat_slug: '*', top_cat_slugs: [], show_child_cats: true, child_orderby: 'order', child_order: 'ASC', show_tags: true, show_sort: true, custom_fields: [] });
                renderRules();
            });
            renderRules();
        }
    }

    function initAjaxSave() {
        var form = document.getElementById('wtsMainForm');
        var topBtn = document.getElementById('wtsTopSaveBtn');
        var subBtn = document.getElementById('wtsSubmitBtn');
        if (!form) return;

        function doSave(e) {
            if (e) e.preventDefault();
            var btns = [topBtn, subBtn].filter(Boolean);
            btns.forEach(function (b) { b.disabled = true; });
            fetch(form.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: new FormData(form)
            }).then(function (r) { return r.json(); }).then(function (res) {
                if (res && res.ok) {
                    toast(res.message || '设置已保存并刷新全站缓存', 'ok');
                } else {
                    toast((res && res.message) || '保存失败', 'err');
                }
            }).catch(function () {
                toast('网络请求异常，请重试', 'err');
            }).finally(function () {
                btns.forEach(function (b) { b.disabled = false; });
            });
        }

        form.addEventListener('submit', doSave);
        if (topBtn) topBtn.addEventListener('click', doSave);
    }

    function initMailTest() {
        var btn = document.getElementById('wtsTestMailBtn');
        var toInput = document.getElementById('wtsTestMailTo');
        var out = document.getElementById('wtsTestMailOut');
        if (!btn || !out) return;
        btn.addEventListener('click', function () {
            btn.disabled = true;
            btn.textContent = '发送中…';
            var fd = new FormData();
            fd.append('channel', 'email');
            fd.append('to', toInput ? toInput.value : '');
            fetch(cfg.notifyTestUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: fd
            }).then(function (r) { return r.json(); }).then(function (res) {
                out.hidden = false;
                out.className = 'wts-inline-msg ' + (res && res.ok ? 'is-ok' : 'is-err');
                out.textContent = (res && res.message) || '请求完成';
            }).catch(function () {
                out.hidden = false;
                out.className = 'wts-inline-msg is-err';
                out.textContent = '测试请求异常';
            }).finally(function () {
                btn.disabled = false;
                btn.textContent = '发送测试邮件';
            });
        });
    }

    function initBackupCopy() {
        var copyBtn = document.getElementById('wtsCopyBackupBtn');
        var ta = document.getElementById('wtsBackupExportText');
        if (!copyBtn || !ta) return;
        copyBtn.addEventListener('click', function () {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(ta.value).then(function () { toast('已复制备份 JSON', 'ok'); });
            } else {
                ta.select();
                document.execCommand('copy');
                toast('已复制备份 JSON', 'ok');
            }
        });
    }

    function initGenericRepeaters() {
        var nodes = Array.prototype.slice.call(document.querySelectorAll('[data-wts-rep]'));
        nodes.forEach(function (wrap) {
            var hidden = wrap.querySelector('input[type="hidden"]');
            var list = wrap.querySelector('.wts-repeater');
            var addBtn = wrap.querySelector('[data-rep-add]');
            if (!hidden || !list || !addBtn) return;

            var schema = [];
            try { schema = JSON.parse(wrap.getAttribute('data-wts-rep-schema') || '[]'); } catch (e) { schema = []; }
            var maxCount = parseInt(wrap.getAttribute('data-wts-rep-max') || '30', 10) || 30;
            var rows = [];
            try {
                var parsed = JSON.parse(hidden.value || '[]');
                if (Array.isArray(parsed)) rows = parsed;
            } catch (e) { rows = []; }

            function sync() {
                hidden.value = JSON.stringify(rows);
                addBtn.disabled = rows.length >= maxCount;
            }

            function render() {
                sync();
                if (!rows.length) {
                    list.innerHTML = '<p class="wi-muted" style="margin:0 0 8px;font-size:12px;">暂无条目，点击下方按钮添加。</p>';
                    return;
                }
                list.innerHTML = rows.map(function (row, idx) {
                    var fieldsHtml = schema.map(function (f) {
                        var val = row && row[f.k] != null ? String(row[f.k]) : '';
                        if (f.type === 'textarea') {
                            return '<div style="grid-column:1/-1;"><label class="wts-sublabel">' + esc(f.label) + '</label>'
                                + '<textarea class="text" rows="2" data-k="' + esc(f.k) + '">' + esc(val) + '</textarea></div>';
                        }
                        var itype = f.type === 'date' ? 'date' : 'text';
                        return '<div><label class="wts-sublabel">' + esc(f.label) + '</label>'
                            + '<input type="' + itype + '" class="text" data-k="' + esc(f.k) + '" value="' + esc(val) + '"></div>';
                    }).join('');
                    return '<div class="wts-rep-card" data-idx="' + idx + '">'
                        + '<div class="wts-rep-head"><span>条目 #' + (idx + 1) + '</span>'
                        + '<button type="button" class="wi-btn wi-btn-s wi-danger" data-rep-del="' + idx + '">删除</button></div>'
                        + '<div class="wts-grid-2">' + fieldsHtml + '</div></div>';
                }).join('');
            }

            list.addEventListener('input', function (e) {
                var card = e.target.closest('.wts-rep-card');
                if (!card) return;
                var idx = parseInt(card.getAttribute('data-idx'), 10);
                var k = e.target.getAttribute('data-k');
                if (k && rows[idx]) {
                    rows[idx][k] = e.target.value;
                    sync();
                }
            });
            list.addEventListener('click', function (e) {
                var del = e.target.closest('[data-rep-del]');
                if (!del) return;
                rows.splice(parseInt(del.getAttribute('data-rep-del'), 10), 1);
                render();
            });
            addBtn.addEventListener('click', function () {
                if (rows.length >= maxCount) return;
                var item = {};
                schema.forEach(function (f) { item[f.k] = ''; });
                rows.push(item);
                render();
            });
            render();
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initNavGroup();
        initDeps();
        initUploads();
        initColors();
        initRandomThumbs();
        initTermStylesRepeater();
        initFaqRepeater();
        initFooterLinksRepeater();
        initFilterRepeaters();
        initGenericRepeaters();
        initAjaxSave();
        initMailTest();
        initBackupCopy();
    });
})();

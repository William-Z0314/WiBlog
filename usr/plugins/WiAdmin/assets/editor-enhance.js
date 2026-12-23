(function () {
    'use strict';

    var cfg = window.WiEditorConfig || {};

    function init() {
        var textarea = document.getElementById('text');
        if (!textarea || textarea.getAttribute('data-wi-ed-init') === '1') {
            return;
        }
        textarea.setAttribute('data-wi-ed-init', '1');

        var statusEl = null;
        var modalState = buildModal();

        function setStatus(msg, tone) {
            if (!statusEl) {
                return;
            }
            statusEl.textContent = msg || '';
            statusEl.className = 'wi-ed-status' + (tone ? (' is-' + tone) : '');
        }

        function getSelection() {
            var start = textarea.selectionStart || 0;
            var end = textarea.selectionEnd || 0;
            return {
                start: start,
                end: end,
                text: textarea.value.slice(start, end)
            };
        }

        function insertText(snippet, wrapSelection) {
            var sel = getSelection();
            var before = textarea.value.slice(0, sel.start);
            var after = textarea.value.slice(sel.end);
            var out = snippet;
            if (typeof wrapSelection === 'function') {
                out = wrapSelection(sel.text);
            }
            textarea.value = before + out + after;
            var caret = before.length + out.length;
            textarea.focus();
            textarea.setSelectionRange(caret, caret);
            textarea.dispatchEvent(new Event('input', { bubbles: true }));
        }

        function replaceExact(token, replacement) {
            var idx = textarea.value.indexOf(token);
            if (idx === -1) {
                if (replacement) {
                    insertText(replacement);
                }
                return;
            }
            textarea.value = textarea.value.slice(0, idx) + replacement + textarea.value.slice(idx + token.length);
            var caret = idx + replacement.length;
            textarea.setSelectionRange(caret, caret);
            textarea.dispatchEvent(new Event('input', { bubbles: true }));
        }

        function escAttr(val) {
            return String(val || '')
                .replace(/"/g, '&quot;')
                .replace(/[\r\n]+/g, ' ')
                .trim();
        }

        function getCurrentCid() {
            var cidInput = document.querySelector('input[name="cid"]');
            if (cidInput && cidInput.value) {
                var n = parseInt(cidInput.value, 10);
                if (!isNaN(n) && n > 0) {
                    return n;
                }
            }
            return parseInt(cfg.cid || 0, 10) || 0;
        }

        /* -----------------------------------------------------------------
         * #3 粘贴 / 拖拽 / 选择图片上传（WebP 自动压缩）
         * --------------------------------------------------------------- */
        var uploadSeq = 0;

        function uploadImageFile(file) {
            if (!cfg.uploadUrl) {
                setStatus('未配置上传接口地址', 'err');
                return Promise.resolve();
            }
            if (!file || (file.type && file.type.indexOf('image/') !== 0)) {
                setStatus('仅支持上传图片文件', 'err');
                return Promise.resolve();
            }
            if (file.size > 10 * 1024 * 1024) {
                setStatus('单张图片不能超过 10MB', 'err');
                return Promise.resolve();
            }

            uploadSeq += 1;
            var placeholder = '![图片上传中...](wi-uploading-' + uploadSeq + ')';
            insertText(placeholder);
            setStatus('正在上传并压缩图片…');

            var fd = new FormData();
            var fname = file.name || ('pasted-' + Date.now() + '.png');
            fd.append('file', file, fname);
            var cid = getCurrentCid();
            if (cid > 0) {
                fd.append('cid', String(cid));
            }

            return fetch(cfg.uploadUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: fd
            })
                .then(function (resp) { return resp.json(); })
                .then(function (data) {
                    if (data && data.ok && data.url) {
                        var alt = '图片';
                        replaceExact(placeholder, '![' + alt + '](' + data.url + ')');
                        var kb = data.size ? (' ' + Math.max(1, Math.round(data.size / 1024)) + 'KB') : '';
                        var tag = data.converted ? ' · 已转 WebP' : '';
                        setStatus('上传成功' + kb + tag, 'ok');
                    } else {
                        replaceExact(placeholder, '');
                        setStatus((data && data.message) ? data.message : '图片上传失败', 'err');
                    }
                })
                .catch(function () {
                    replaceExact(placeholder, '');
                    setStatus('图片上传网络异常，请重试', 'err');
                });
        }

        function uploadFileList(files) {
            var list = [];
            for (var i = 0; i < files.length; i++) {
                if (files[i] && files[i].type && files[i].type.indexOf('image/') === 0) {
                    list.push(files[i]);
                }
            }
            if (!list.length) {
                return false;
            }
            var chain = Promise.resolve();
            list.forEach(function (f) {
                chain = chain.then(function () { return uploadImageFile(f); });
            });
            return true;
        }

        textarea.addEventListener('paste', function (e) {
            var cd = e.clipboardData || window.clipboardData;
            if (!cd || !cd.items) {
                return;
            }
            var images = [];
            for (var i = 0; i < cd.items.length; i++) {
                var item = cd.items[i];
                if (item && item.kind === 'file' && item.type && item.type.indexOf('image/') === 0) {
                    var f = item.getAsFile();
                    if (f) {
                        images.push(f);
                    }
                }
            }
            if (images.length > 0) {
                e.preventDefault();
                uploadFileList(images);
            }
        });

        textarea.addEventListener('dragover', function (e) {
            if (e.dataTransfer && e.dataTransfer.types && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') !== -1) {
                e.preventDefault();
                textarea.classList.add('wi-drop-active');
            }
        });

        textarea.addEventListener('dragleave', function () {
            textarea.classList.remove('wi-drop-active');
        });

        textarea.addEventListener('drop', function (e) {
            textarea.classList.remove('wi-drop-active');
            if (!e.dataTransfer || !e.dataTransfer.files || !e.dataTransfer.files.length) {
                return;
            }
            if (uploadFileList(e.dataTransfer.files)) {
                e.preventDefault();
            }
        });

        /* -----------------------------------------------------------------
         * #17 AI 生成测评速览（写入自定义字段 ai_summary）
         * --------------------------------------------------------------- */
        function findAiSummaryInput() {
            var direct = document.querySelector('textarea[name="fields[ai_summary]"], input[name="fields[ai_summary]"]');
            if (direct) {
                return direct;
            }
            var names = document.querySelectorAll('input[name="fieldNames[]"]');
            for (var i = 0; i < names.length; i++) {
                if ((names[i].value || '').trim() === 'ai_summary') {
                    var li = names[i].closest('li.field');
                    if (li) {
                        var valEl = li.querySelector('textarea[name="fieldValues[]"], input[name="fieldValues[]"]');
                        if (valEl) {
                            return valEl;
                        }
                    }
                }
            }
            return null;
        }

        function triggerAiSummary(btn) {
            if (!cfg.aiEnabled) {
                setStatus('请先在「运营中心 → 集成扩展」开启并配置 AI 测评速览', 'err');
                return;
            }
            if (!cfg.aiUrl) {
                setStatus('未配置 AI 生成接口', 'err');
                return;
            }
            var titleEl = document.getElementById('title');
            var titleVal = titleEl ? (titleEl.value || '').trim() : '';
            var contentVal = (textarea.value || '').trim();
            if (contentVal.length < 20) {
                setStatus('请先输入至少 20 字文章正文再生成速览', 'err');
                return;
            }

            var oldText = btn.textContent;
            btn.disabled = true;
            btn.textContent = 'AI 生成中…';
            setStatus('正在调用 AI 提炼测评速览，请稍候…');

            var fd = new FormData();
            fd.append('cid', String(getCurrentCid()));
            fd.append('title', titleVal);
            fd.append('content', contentVal);

            fetch(cfg.aiUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: fd
            })
                .then(function (resp) { return resp.json(); })
                .then(function (data) {
                    if (data && data.ok && data.summary) {
                        var field = findAiSummaryInput();
                        if (field) {
                            var details = document.getElementById('custom-field');
                            if (details && details.tagName === 'DETAILS') {
                                details.open = true;
                            }
                            field.value = data.summary;
                            field.dispatchEvent(new Event('input', { bubbles: true }));
                            field.classList.add('wi-ed-field-flash');
                            setTimeout(function () { field.classList.remove('wi-ed-field-flash'); }, 1800);
                            setStatus('AI 测评速览已填充至 ai_summary 字段', 'ok');
                        } else {
                            setStatus('AI 速览已生成（当前页无 ai_summary 输入框）', 'ok');
                            window.prompt('AI 测评速览已生成，请复制使用：', data.summary);
                        }
                    } else {
                        setStatus((data && data.message) ? data.message : 'AI 生成失败', 'err');
                    }
                })
                .catch(function () {
                    setStatus('AI 接口请求失败，请检查网络或配置', 'err');
                })
                .finally(function () {
                    btn.disabled = false;
                    btn.textContent = oldText;
                });
        }

        /* -----------------------------------------------------------------
         * #4 短代码可视化工具栏定义
         * --------------------------------------------------------------- */
        var shortcodes = [
            {
                key: 'ri-login-hide',
                label: '登录可见',
                title: '插入 [ri-login-hide] 登录可见内容',
                run: function () {
                    insertText('', function (sel) {
                        return '[ri-login-hide]\n' + (sel || '此处填写登录后可见的内容') + '\n[/ri-login-hide]\n';
                    });
                }
            },
            {
                key: 'ri-reply-hide',
                label: '评论可见',
                title: '插入 [ri-reply-hide] 评论可见内容',
                run: function () {
                    insertText('', function (sel) {
                        return '[ri-reply-hide]\n' + (sel || '此处填写评论后可见的内容') + '\n[/ri-reply-hide]\n';
                    });
                }
            },
            {
                key: 'ri-alerts',
                label: '提示框',
                title: '插入 [ri-alerts] 提示框',
                fields: [
                    { name: 'color', label: '样式色系', type: 'select', value: 'info', options: [
                        ['info', '信息蓝（info）'],
                        ['primary', '主色（primary）'],
                        ['success', '成功绿（success）'],
                        ['warning', '警告橙（warning）'],
                        ['danger', '警示红（danger）']
                    ] },
                    { name: 'body', label: '提示正文', type: 'textarea', full: true, value: '', placeholder: '填写提示内容…' }
                ],
                build: function (v, sel) {
                    var body = (v.body || sel || '重要提示内容').trim();
                    return '[ri-alerts color="' + escAttr(v.color || 'info') + '"]\n' + body + '\n[/ri-alerts]\n';
                }
            },
            {
                key: 'ri-buttons',
                label: '按钮',
                title: '插入 [ri-buttons] 行动按钮',
                fields: [
                    { name: 'label', label: '按钮文字', type: 'text', value: '查看详情' },
                    { name: 'href', label: '跳转链接', type: 'text', value: '', placeholder: '/go/xxx 或 https://...' },
                    { name: 'color', label: '按钮颜色', type: 'select', value: 'primary', options: [
                        ['primary', '主色（primary）'],
                        ['info', '信息（info）'],
                        ['success', '成功（success）'],
                        ['warning', '警告（warning）'],
                        ['danger', '警示（danger）']
                    ] },
                    { name: 'flags', label: '附加属性', type: 'checkboxes', items: [
                        ['blank', '新窗口打开（blank=1）', true],
                        ['outline', '线框样式（outline=1）', false]
                    ] }
                ],
                build: function (v, sel) {
                    var attrs = ['color="' + escAttr(v.color || 'primary') + '"'];
                    if (v.href) { attrs.push('href="' + escAttr(v.href) + '"'); }
                    if (v.blank) { attrs.push('blank="1"'); }
                    if (v.outline) { attrs.push('outline="1"'); }
                    var text = (v.label || sel || '查看详情').trim();
                    return '[ri-buttons ' + attrs.join(' ') + ']' + text + '[/ri-buttons]';
                }
            },
            {
                key: 'wi-vps',
                label: 'VPS卡片',
                title: '插入 [wi-vps] VPS 配置与跑分卡片',
                fields: [
                    { name: 'title', label: '套餐标题', type: 'text', value: '', placeholder: '例如：轻量云 HK-Lite' },
                    { name: 'price', label: '参考价格', type: 'text', value: '', placeholder: '$4.99/月' },
                    { name: 'cpu', label: 'CPU', type: 'text', value: '', placeholder: '2 vCPU' },
                    { name: 'ram', label: '内存', type: 'text', value: '', placeholder: '2GB DDR4' },
                    { name: 'disk', label: '硬盘', type: 'text', value: '', placeholder: '40GB NVMe' },
                    { name: 'bandwidth', label: '带宽 / 流量', type: 'text', value: '', placeholder: '1TB / 500Mbps' },
                    { name: 'route', label: '网络线路', type: 'text', value: '', placeholder: 'CN2 GIA / CMI' },
                    { name: 'score', label: '综合评分', type: 'text', value: '', placeholder: '9.2' },
                    { name: 'url', label: '直达 / 返利链接', type: 'text', value: '', placeholder: '/go/xxx' },
                    { name: 'btn', label: '按钮文字', type: 'text', value: '查看套餐' },
                    { name: 'note', label: '简评说明（可选）', type: 'textarea', full: true, value: '', placeholder: '适合建站与轻量应用，晚高峰表现稳定。' }
                ],
                build: function (v) {
                    var keys = ['title', 'cpu', 'ram', 'disk', 'bandwidth', 'route', 'price', 'score', 'url', 'btn'];
                    var attrs = [];
                    keys.forEach(function (k) {
                        if (v[k] && v[k].trim() !== '') {
                            attrs.push(k + '="' + escAttr(v[k]) + '"');
                        }
                    });
                    var note = (v.note || '').trim();
                    if (note !== '') {
                        return '[wi-vps ' + attrs.join(' ') + ']' + note + '[/wi-vps]\n';
                    }
                    return '[wi-vps ' + attrs.join(' ') + ']\n';
                }
            },
            {
                key: 'wi-pros-cons',
                label: '优缺点',
                title: '插入 [wi-pros-cons] 优缺点对比卡',
                fields: [
                    { name: 'pros', label: '优点列表（每行一条）', type: 'textarea', full: true, value: '', placeholder: '三网回程优化\nNVMe 磁盘 I/O 高\n支持月付' },
                    { name: 'cons', label: '缺点列表（每行一条）', type: 'textarea', full: true, value: '', placeholder: '峰值带宽有限\nIPv6 需手动开启' }
                ],
                build: function (v) {
                    var joinLines = function (s) {
                        return String(s || '').split(/[\r\n|]+/).map(function (x) { return x.trim(); }).filter(Boolean).join('|');
                    };
                    var pros = joinLines(v.pros) || '优势 1|优势 2';
                    var cons = joinLines(v.cons) || '不足 1';
                    return '[wi-pros-cons pros="' + escAttr(pros) + '" cons="' + escAttr(cons) + '"]\n';
                }
            },
            {
                key: 'wi-cardlink',
                label: '外链卡片',
                title: '插入 [wi-cardlink] 外链美化卡',
                fields: [
                    { name: 'title', label: '卡片标题', type: 'text', value: '', placeholder: '官网直达' },
                    { name: 'badge', label: '角标', type: 'text', value: '直达' },
                    { name: 'url', label: '目标链接', type: 'text', full: true, value: '', placeholder: '/go/example 或 https://...' },
                    { name: 'desc', label: '简短描述', type: 'text', full: true, value: '', placeholder: '官方控制台与最新套餐说明' }
                ],
                build: function (v) {
                    var attrs = [];
                    if (v.title) { attrs.push('title="' + escAttr(v.title) + '"'); }
                    attrs.push('url="' + escAttr(v.url || 'https://example.com') + '"');
                    if (v.desc) { attrs.push('desc="' + escAttr(v.desc) + '"'); }
                    if (v.badge) { attrs.push('badge="' + escAttr(v.badge) + '"'); }
                    return '[wi-cardlink ' + attrs.join(' ') + ']\n';
                }
            },
            {
                key: 'wi-coupon',
                label: '优惠券',
                title: '插入 [wi-coupon] 优惠券卡片',
                fields: [
                    { name: 'id', label: '后台优惠码 ID（优先）', type: 'text', value: '', placeholder: '填数字 ID，留空则使用右侧手动信息' },
                    { name: 'code', label: '手动优惠码', type: 'text', value: '', placeholder: '例如：SAVE15' },
                    { name: 'desc', label: '折扣说明', type: 'text', full: true, value: '', placeholder: '全场月付 85 折' },
                    { name: 'url', label: '跳转链接', type: 'text', full: true, value: '', placeholder: '/go/xxx' }
                ],
                build: function (v) {
                    var id = (v.id || '').trim();
                    if (id !== '' && /^\d+$/.test(id)) {
                        return '[wi-coupon id="' + id + '"]\n';
                    }
                    var attrs = [];
                    if (v.code) { attrs.push('code="' + escAttr(v.code) + '"'); }
                    if (v.desc) { attrs.push('desc="' + escAttr(v.desc) + '"'); }
                    if (v.url) { attrs.push('url="' + escAttr(v.url) + '"'); }
                    if (!attrs.length) {
                        attrs.push('code="COUPON"');
                    }
                    return '[wi-coupon ' + attrs.join(' ') + ']\n';
                }
            },
            {
                key: 'wi-probe',
                label: '探针节点',
                title: '插入 [wi-probe] 行内实时探针节点卡',
                fields: [
                    { name: 'node', label: '节点名称或 ID', type: 'text', full: true, value: '', placeholder: '与服务器探针中的节点名一致，如 香港CN2' },
                    { name: 'label', label: '自定义显示名称（可选）', type: 'text', full: true, value: '', placeholder: '留空默认显示节点名' }
                ],
                build: function (v) {
                    var attrs = ['node="' + escAttr(v.node || '节点名称') + '"'];
                    if (v.label && v.label.trim() !== '') {
                        attrs.push('label="' + escAttr(v.label) + '"');
                    }
                    return '[wi-probe ' + attrs.join(' ') + ']\n';
                }
            }
        ];

        /* -----------------------------------------------------------------
         * 注入工具栏 DOM
         * --------------------------------------------------------------- */
        var bar = document.createElement('div');
        bar.className = 'wi-ed-bar';
        bar.setAttribute('role', 'toolbar');
        bar.setAttribute('aria-label', 'WiAdmin 创作工具栏');

        var scGroup = document.createElement('div');
        scGroup.className = 'wi-ed-group';

        shortcodes.forEach(function (sc) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'wi-ed-btn';
            btn.textContent = sc.label;
            btn.title = sc.title;
            btn.addEventListener('click', function () {
                if (sc.run) {
                    sc.run();
                    return;
                }
                var sel = getSelection().text;
                modalState.open(sc.title, sc.fields, function (values) {
                    insertText(sc.build(values, sel));
                });
            });
            scGroup.appendChild(btn);
        });
        bar.appendChild(scGroup);

        var sep = document.createElement('span');
        sep.className = 'wi-ed-sep';
        bar.appendChild(sep);

        var actionGroup = document.createElement('div');
        actionGroup.className = 'wi-ed-group';

        // 传图按钮 + 隐藏文件选择框
        var fileInput = document.createElement('input');
        fileInput.type = 'file';
        fileInput.accept = 'image/jpeg,image/png,image/webp,image/gif,image/svg+xml';
        fileInput.multiple = true;
        fileInput.style.display = 'none';
        fileInput.addEventListener('change', function () {
            if (fileInput.files && fileInput.files.length) {
                uploadFileList(fileInput.files);
                fileInput.value = '';
            }
        });
        bar.appendChild(fileInput);

        var uploadBtn = document.createElement('button');
        uploadBtn.type = 'button';
        uploadBtn.className = 'wi-ed-btn';
        uploadBtn.textContent = cfg.webpEnabled ? '传图(WebP)' : '传图';
        uploadBtn.title = '选择图片上传（也支持直接在编辑框粘贴或拖拽图片）';
        uploadBtn.addEventListener('click', function () {
            fileInput.click();
        });
        actionGroup.appendChild(uploadBtn);

        // AI 生成测评速览按钮
        var aiBtn = document.createElement('button');
        aiBtn.type = 'button';
        aiBtn.className = 'wi-ed-btn wi-ed-btn-ai';
        aiBtn.textContent = 'AI 生成测评速览';
        aiBtn.title = cfg.aiEnabled
            ? '调用 AI 接口提炼正文并自动填充自定义字段 ai_summary'
            : '请先在「运营中心 → 集成扩展 → AI 测评速览」启用';
        aiBtn.addEventListener('click', function () {
            triggerAiSummary(aiBtn);
        });
        actionGroup.appendChild(aiBtn);

        if (cfg.studioUrl) {
            var studioLink = document.createElement('a');
            studioLink.className = 'wi-ed-btn wi-ed-btn-primary';
            studioLink.href = cfg.studioUrl;
            studioLink.textContent = '切换新版写作台';
            studioLink.title = '打开对齐 WiBlog 主题风格的新版文章写作台（当前页保留为经典备份页）';
            studioLink.style.textDecoration = 'none';
            actionGroup.appendChild(studioLink);
        }

        bar.appendChild(actionGroup);

        statusEl = document.createElement('span');
        statusEl.className = 'wi-ed-status';
        statusEl.textContent = '支持直接粘贴/拖拽传图';
        bar.appendChild(statusEl);

        var wmdBar = document.getElementById('wmd-button-bar');
        var anchor = (wmdBar && wmdBar.parentNode) ? wmdBar : textarea;
        anchor.parentNode.insertBefore(bar, anchor);
    }

    function buildModal() {
        var mask = document.createElement('div');
        mask.className = 'wi-ed-modal-mask';
        mask.hidden = true;
        mask.innerHTML = ''
            + '<div class="wi-ed-modal" role="dialog" aria-modal="true">'
            + '  <div class="wi-ed-modal-head">'
            + '    <h4 class="wi-ed-modal-title"></h4>'
            + '    <button type="button" class="wi-ed-modal-close" aria-label="关闭">&times;</button>'
            + '  </div>'
            + '  <form class="wi-ed-modal-form">'
            + '    <div class="wi-ed-modal-body"></div>'
            + '    <div class="wi-ed-modal-foot">'
            + '      <button type="button" class="wi-ed-btn wi-ed-modal-cancel">取消</button>'
            + '      <button type="submit" class="wi-ed-btn wi-ed-btn-primary">插入短代码</button>'
            + '    </div>'
            + '  </form>'
            + '</div>';
        document.body.appendChild(mask);

        var titleEl = mask.querySelector('.wi-ed-modal-title');
        var bodyEl = mask.querySelector('.wi-ed-modal-body');
        var formEl = mask.querySelector('.wi-ed-modal-form');
        var currentCallback = null;

        function close() {
            mask.hidden = true;
            currentCallback = null;
        }

        mask.querySelector('.wi-ed-modal-close').addEventListener('click', close);
        mask.querySelector('.wi-ed-modal-cancel').addEventListener('click', close);
        mask.addEventListener('click', function (e) {
            if (e.target === mask) {
                close();
            }
        });
        document.addEventListener('keydown', function (e) {
            if (!mask.hidden && e.key === 'Escape') {
                close();
            }
        });

        formEl.addEventListener('submit', function (e) {
            e.preventDefault();
            var values = {};
            var inputs = bodyEl.querySelectorAll('[data-field]');
            for (var i = 0; i < inputs.length; i++) {
                var el = inputs[i];
                var name = el.getAttribute('data-field');
                if (el.type === 'checkbox') {
                    values[name] = !!el.checked;
                } else {
                    values[name] = el.value;
                }
            }
            var cb = currentCallback;
            close();
            if (typeof cb === 'function') {
                cb(values);
            }
        });

        return {
            open: function (title, fields, onSubmit) {
                titleEl.textContent = title || '插入短代码';
                bodyEl.innerHTML = '';
                currentCallback = onSubmit;

                (fields || []).forEach(function (f) {
                    var wrap = document.createElement('div');
                    wrap.className = 'wi-ed-field' + (f.full ? ' is-full' : '');

                    var lbl = document.createElement('label');
                    lbl.textContent = f.label;
                    wrap.appendChild(lbl);

                    if (f.type === 'select') {
                        var sel = document.createElement('select');
                        sel.setAttribute('data-field', f.name);
                        (f.options || []).forEach(function (opt) {
                            var o = document.createElement('option');
                            o.value = opt[0];
                            o.textContent = opt[1];
                            if (opt[0] === f.value) {
                                o.selected = true;
                            }
                            sel.appendChild(o);
                        });
                        wrap.appendChild(sel);
                    } else if (f.type === 'textarea') {
                        var ta = document.createElement('textarea');
                        ta.setAttribute('data-field', f.name);
                        ta.value = f.value || '';
                        if (f.placeholder) {
                            ta.placeholder = f.placeholder;
                        }
                        wrap.appendChild(ta);
                    } else if (f.type === 'checkboxes') {
                        (f.items || []).forEach(function (it) {
                            var cl = document.createElement('label');
                            cl.className = 'wi-ed-check';
                            var cb = document.createElement('input');
                            cb.type = 'checkbox';
                            cb.setAttribute('data-field', it[0]);
                            cb.checked = !!it[2];
                            cl.appendChild(cb);
                            cl.appendChild(document.createTextNode(it[1]));
                            wrap.appendChild(cl);
                        });
                    } else {
                        var inp = document.createElement('input');
                        inp.type = 'text';
                        inp.setAttribute('data-field', f.name);
                        inp.value = f.value || '';
                        if (f.placeholder) {
                            inp.placeholder = f.placeholder;
                        }
                        wrap.appendChild(inp);
                    }
                    bodyEl.appendChild(wrap);
                });

                mask.hidden = false;
                var firstInput = bodyEl.querySelector('input[type="text"], textarea, select');
                if (firstInput) {
                    firstInput.focus();
                }
            }
        };
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

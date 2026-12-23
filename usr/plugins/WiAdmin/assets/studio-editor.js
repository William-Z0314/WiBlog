(function () {
    'use strict';

    var cfg = window.WiStudioConfig || {};

    function init() {
        var form = document.getElementById('wiStudioForm');
        var textarea = document.getElementById('text');
        if (!form || !textarea) {
            return;
        }

        var bodyGrid = document.getElementById('wiStudioBody');
        var statusEl = document.getElementById('wiEditorStatus');
        var wordStatsEl = document.getElementById('wiWordStats');
        var previewEl = document.getElementById('wiPreviewOutput');
        var titleInput = document.getElementById('title');
        var isDirty = false;

        function setStatus(msg, tone) {
            if (!statusEl) return;
            statusEl.textContent = msg || '';
            statusEl.className = 'wi-tb-status' + (tone ? ' is-' + tone : '');
        }

        function escHtml(s) {
            return String(s || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function escAttr(s) {
            return String(s || '').replace(/"/g, '&quot;').replace(/[\r\n]+/g, ' ').trim();
        }

        function safeUrl(url) {
            var u = String(url || '').trim();
            if (/^(?:https?:\/\/|\/|#)/i.test(u)) {
                return u;
            }
            return '';
        }

        /* -----------------------------------------------------------------
         * 1. 明暗模式切换（对齐 WiBlog wi-theme 与 Modern Web Guidance）
         * --------------------------------------------------------------- */
        var themeBtn = document.getElementById('wiToggleTheme');
        var mqDark = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

        function applyScheme(stored) {
            var meta = document.querySelector('meta[name="color-scheme"]');
            var isDark = stored === 'dark' || (!stored && mqDark && mqDark.matches);
            if (isDark) {
                document.documentElement.setAttribute('data-theme', 'dark');
            } else {
                document.documentElement.setAttribute('data-theme', 'light');
            }
            if (meta) {
                meta.content = stored || 'light dark';
            }
        }

        if (themeBtn) {
            themeBtn.addEventListener('click', function () {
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
            });
        }

        window.addEventListener('storage', function (e) {
            if (e.key === 'wi-theme') {
                applyScheme(e.newValue);
            }
        });

        /* -----------------------------------------------------------------
         * 2. 视图切换与侧栏折叠
         * --------------------------------------------------------------- */
        var viewBtns = document.querySelectorAll('.wi-seg-btn[data-view]');
        function setView(view) {
            if (!bodyGrid) return;
            bodyGrid.setAttribute('data-view', view);
            viewBtns.forEach(function (b) {
                var active = b.getAttribute('data-view') === view;
                b.classList.toggle('is-active', active);
                b.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            if (view !== 'write') {
                renderPreview();
            }
        }

        viewBtns.forEach(function (b) {
            b.addEventListener('click', function () {
                setView(b.getAttribute('data-view') || 'write');
            });
        });

        var sidebarBtn = document.getElementById('wiToggleSidebar');
        if (sidebarBtn && bodyGrid) {
            sidebarBtn.addEventListener('click', function () {
                var collapsed = bodyGrid.classList.toggle('is-sidebar-collapsed');
                sidebarBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            });
        }

        /* -----------------------------------------------------------------
         * 3. 实时字数统计与安全 Markdown 预览（支持原生 Sanitizer API）
         * --------------------------------------------------------------- */
        function updateStats() {
            var raw = textarea.value || '';
            var clean = raw.replace(/```[\s\S]*?```/g, ' ').replace(/[#*`>\-\[\]()!]/g, ' ').trim();
            var cnCount = (clean.match(/[\u4e00-\u9fa5]/g) || []).length;
            var enCount = (clean.replace(/[\u4e00-\u9fa5]/g, ' ').match(/[A-Za-z0-9_]+/g) || []).length;
            var total = cnCount + enCount;
            var mins = Math.max(1, Math.ceil(total / 350));
            if (wordStatsEl) {
                wordStatsEl.textContent = total + ' 字 · 约 ' + mins + ' 分钟';
            }
        }

        function inlineMd(escaped) {
            return escaped
                .replace(/`([^`]+)`/g, '<code>$1</code>')
                .replace(/!\[([^\]]*)\]\(([^)]+)\)/g, function (_, alt, src) {
                    var s = safeUrl(src);
                    return s ? '<img src="' + escAttr(s) + '" alt="' + alt + '" loading="lazy">' : '';
                })
                .replace(/\[([^\]]+)\]\(([^)]+)\)/g, function (_, label, href) {
                    var h = safeUrl(href);
                    return h ? '<a href="' + escAttr(h) + '" target="_blank" rel="noopener">' + label + '</a>' : label;
                })
                .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
                .replace(/\*([^*]+)\*/g, '<em>$1</em>')
                .replace(/~~([^~]+)~~/g, '<del>$1</del>');
        }

        function renderMarkdownSafe(md) {
            var src = String(md || '').replace(/\r\n?/g, '\n');
            if (!src.trim()) {
                return '<p style="color:var(--ws-subtle)">正文预览将显示在这里…</p>';
            }

            // 保护代码块
            var codeBlocks = [];
            src = src.replace(/```([a-zA-Z0-9_-]*)\n([\s\S]*?)```/g, function (_, lang, code) {
                var idx = codeBlocks.length;
                codeBlocks.push('<pre><code>' + escHtml(code) + '</code></pre>');
                return '\n@@WI_CODE_' + idx + '@@\n';
            });

            // 将 WiBlog 短代码转为可视化预览卡片占位
            var scBlocks = [];
            src = src.replace(/\[(ri-login-hide|ri-reply-hide|ri-alerts|ri-buttons|wi-vps|wi-pros-cons|wi-cardlink|wi-coupon|wi-probe|wi-video|wi-audio)([^\]]*)\](?:([\s\S]*?)\[\/\1\])?/gi, function (_, tag, attrs, inner) {
                var idx = scBlocks.length;
                var summary = (attrs || '').trim();
                var innerText = (inner || '').trim();
                var detail = [summary, innerText].filter(Boolean).join(' — ');
                scBlocks.push(
                    '<div class="wi-preview-sc"><span class="wi-preview-sc-tag">'
                    + escHtml(tag) + '</span><span>'
                    + escHtml(detail.slice(0, 160) || '短代码模块')
                    + '</span></div>'
                );
                return '\n@@WI_SC_' + idx + '@@\n';
            });

            var lines = src.split('\n');
            var out = [];
            var inUl = false;
            var inOl = false;
            var inQuote = false;
            var tableRows = [];

            function closeLists() {
                if (inUl) { out.push('</ul>'); inUl = false; }
                if (inOl) { out.push('</ol>'); inOl = false; }
                if (inQuote) { out.push('</blockquote>'); inQuote = false; }
            }

            function flushTable() {
                if (!tableRows.length) return;
                var html = '<table><thead><tr>';
                tableRows[0].forEach(function (c) { html += '<th>' + inlineMd(escHtml(c)) + '</th>'; });
                html += '</tr></thead><tbody>';
                for (var r = 1; r < tableRows.length; r++) {
                    html += '<tr>';
                    tableRows[r].forEach(function (c) { html += '<td>' + inlineMd(escHtml(c)) + '</td>'; });
                    html += '</tr>';
                }
                html += '</tbody></table>';
                out.push(html);
                tableRows = [];
            }

            for (var i = 0; i < lines.length; i++) {
                var line = lines[i];
                var trimmed = line.trim();

                if (/^\|.+\|$/.test(trimmed)) {
                    closeLists();
                    if (/^\|[\s:\-|]+\|$/.test(trimmed)) {
                        continue;
                    }
                    var cells = trimmed.slice(1, -1).split('|').map(function (c) { return c.trim(); });
                    tableRows.push(cells);
                    continue;
                } else {
                    flushTable();
                }

                if (trimmed === '') {
                    closeLists();
                    continue;
                }

                var mCode = trimmed.match(/^@@WI_CODE_(\d+)@@$/);
                if (mCode) {
                    closeLists();
                    out.push(codeBlocks[parseInt(mCode[1], 10)] || '');
                    continue;
                }

                var mSc = trimmed.match(/^@@WI_SC_(\d+)@@$/);
                if (mSc) {
                    closeLists();
                    out.push(scBlocks[parseInt(mSc[1], 10)] || '');
                    continue;
                }

                var mH = trimmed.match(/^(#{1,4})\s+(.+)$/);
                if (mH) {
                    closeLists();
                    var lvl = mH[1].length;
                    out.push('<h' + lvl + '>' + inlineMd(escHtml(mH[2])) + '</h' + lvl + '>');
                    continue;
                }

                if (/^(?:---|\*\*\*|___)$/.test(trimmed)) {
                    closeLists();
                    out.push('<hr>');
                    continue;
                }

                var mQ = trimmed.match(/^>\s?(.*)$/);
                if (mQ) {
                    if (inUl) { out.push('</ul>'); inUl = false; }
                    if (inOl) { out.push('</ol>'); inOl = false; }
                    if (!inQuote) { out.push('<blockquote>'); inQuote = true; }
                    out.push('<p>' + inlineMd(escHtml(mQ[1])) + '</p>');
                    continue;
                } else if (inQuote) {
                    out.push('</blockquote>');
                    inQuote = false;
                }

                var mUl = trimmed.match(/^[-*+]\s+(.+)$/);
                if (mUl) {
                    if (inOl) { out.push('</ol>'); inOl = false; }
                    if (!inUl) { out.push('<ul>'); inUl = true; }
                    out.push('<li>' + inlineMd(escHtml(mUl[1])) + '</li>');
                    continue;
                }

                var mOl = trimmed.match(/^\d+\.\s+(.+)$/);
                if (mOl) {
                    if (inUl) { out.push('</ul>'); inUl = false; }
                    if (!inOl) { out.push('<ol>'); inOl = true; }
                    out.push('<li>' + inlineMd(escHtml(mOl[1])) + '</li>');
                    continue;
                }

                closeLists();
                out.push('<p>' + inlineMd(escHtml(trimmed)) + '</p>');
            }

            flushTable();
            closeLists();
            return out.join('\n');
        }

        function setPreviewHtml(html) {
            if (!previewEl) return;
            if ('setHTML' in Element.prototype) {
                previewEl.setHTML(html, {
                    sanitizer: {
                        elements: ['h1', 'h2', 'h3', 'h4', 'p', 'br', 'hr', 'strong', 'em', 'del', 'code', 'pre', 'blockquote', 'ul', 'ol', 'li', 'a', 'img', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'div', 'span'],
                        attributes: ['class', 'href', 'target', 'rel', 'src', 'alt', 'loading']
                    }
                });
            } else {
                // 所有用户输入已先经 escHtml / safeUrl 严格转义，无不可信原始 HTML
                previewEl.innerHTML = html;
            }
        }

        var previewTimer = null;
        function renderPreview() {
            if (!previewEl || !bodyGrid || bodyGrid.getAttribute('data-view') === 'write') {
                return;
            }
            var t = titleInput ? titleInput.value.trim() : '';
            var headerHtml = t ? ('<h1>' + escHtml(t) + '</h1>') : '';
            setPreviewHtml(headerHtml + renderMarkdownSafe(textarea.value));
        }

        function schedulePreview() {
            updateStats();
            if (previewTimer) clearTimeout(previewTimer);
            previewTimer = setTimeout(renderPreview, 120);
        }

        textarea.addEventListener('input', function () {
            isDirty = true;
            schedulePreview();
        });
        if (titleInput) {
            titleInput.addEventListener('input', function () {
                isDirty = true;
                schedulePreview();
            });
        }
        updateStats();

        /* -----------------------------------------------------------------
         * 4. 文本插入辅助与 Markdown 工具栏
         * --------------------------------------------------------------- */
        function getSel() {
            var s = textarea.selectionStart || 0;
            var e = textarea.selectionEnd || 0;
            return { start: s, end: e, text: textarea.value.slice(s, e) };
        }

        function insertText(snippet, wrapFn) {
            var sel = getSel();
            var before = textarea.value.slice(0, sel.start);
            var after = textarea.value.slice(sel.end);
            var out = typeof wrapFn === 'function' ? wrapFn(sel.text) : snippet;
            textarea.value = before + out + after;
            var caret = before.length + out.length;
            textarea.focus();
            textarea.setSelectionRange(caret, caret);
            isDirty = true;
            schedulePreview();
        }

        function replaceExact(token, replacement) {
            var idx = textarea.value.indexOf(token);
            if (idx === -1) {
                if (replacement) insertText(replacement);
                return;
            }
            textarea.value = textarea.value.slice(0, idx) + replacement + textarea.value.slice(idx + token.length);
            var caret = idx + replacement.length;
            textarea.setSelectionRange(caret, caret);
            isDirty = true;
            schedulePreview();
        }

        var mdActions = {
            h2: function () { insertText('', function (s) { return '\n## ' + (s || '二级标题') + '\n'; }); },
            h3: function () { insertText('', function (s) { return '\n### ' + (s || '三级标题') + '\n'; }); },
            bold: function () { insertText('', function (s) { return '**' + (s || '加粗文字') + '**'; }); },
            italic: function () { insertText('', function (s) { return '*' + (s || '斜体文字') + '*'; }); },
            code: function () { insertText('', function (s) { return '`' + (s || 'code') + '`'; }); },
            codeblock: function () { insertText('', function (s) { return '\n```bash\n' + (s || '# 在此输入代码') + '\n```\n'; }); },
            quote: function () { insertText('', function (s) { return '\n> ' + (s || '引用内容') + '\n'; }); },
            ul: function () { insertText('', function (s) { return '\n- ' + (s || '列表项 1') + '\n- 列表项 2\n'; }); },
            table: function () { insertText('\n| 项目 | 规格 | 说明 |\n| --- | --- | --- |\n| CPU | 2 vCPU | 示例 |\n| 内存 | 4 GB | 示例 |\n'); },
            link: function () { insertText('', function (s) { return '[' + (s || '链接文字') + '](https://)'; }); }
        };

        document.querySelectorAll('[data-md]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var key = btn.getAttribute('data-md');
                if (mdActions[key]) mdActions[key]();
            });
        });

        /* -----------------------------------------------------------------
         * 5. 原生 <dialog> 短代码弹窗（含 closedby="any" Safari 渐进回退）
         * --------------------------------------------------------------- */
        var dialog = document.getElementById('wiShortcodeDialog');
        var dlgTitle = document.getElementById('wiDialogTitle');
        var dlgBody = document.getElementById('wiDialogBody');
        var dlgForm = document.getElementById('wiDialogForm');
        var dlgSubmitCb = null;

        if (dialog) {
            dialog.querySelectorAll('[data-dialog-close]').forEach(function (btn) {
                btn.addEventListener('click', function () { dialog.close('cancel'); });
            });
            dialog.addEventListener('close', function () {
                dialog.returnValue = '';
                dlgSubmitCb = null;
            });
            // Safari 等尚未支持 closedby="any" 的浏览器渐进回退
            if (!('closedBy' in HTMLDialogElement.prototype)) {
                var outside = function (e) {
                    var r = dialog.getBoundingClientRect();
                    return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
                };
                var pressedOutside = false;
                dialog.addEventListener('pointerdown', function (e) { pressedOutside = outside(e); });
                dialog.addEventListener('pointerup', function (e) { if (pressedOutside && outside(e)) dialog.close('dismiss'); });
            }
        }

        if (dlgForm && dialog) {
            dlgForm.addEventListener('submit', function (e) {
                e.preventDefault();
                var vals = {};
                dlgBody.querySelectorAll('[data-field]').forEach(function (el) {
                    var name = el.getAttribute('data-field');
                    vals[name] = el.type === 'checkbox' ? !!el.checked : el.value;
                });
                var cb = dlgSubmitCb;
                dialog.close('submit');
                if (typeof cb === 'function') cb(vals);
            });
        }

        function openShortcodeDialog(title, fields, onSubmit) {
            if (!dialog || !dlgBody) return;
            dlgTitle.textContent = title;
            dlgBody.textContent = '';
            dlgSubmitCb = onSubmit;

            fields.forEach(function (f, idx) {
                var wrap = document.createElement('div');
                wrap.className = 'wi-dlg-field' + (f.full ? ' is-full' : '');
                var lbl = document.createElement('label');
                lbl.textContent = f.label;
                wrap.appendChild(lbl);

                var ctrl = null;
                if (f.type === 'select') {
                    ctrl = document.createElement('select');
                    ctrl.className = 'wi-select';
                    ctrl.setAttribute('data-field', f.name);
                    (f.options || []).forEach(function (opt) {
                        var o = document.createElement('option');
                        o.value = opt[0];
                        o.textContent = opt[1];
                        if (opt[0] === f.value) o.selected = true;
                        ctrl.appendChild(o);
                    });
                    wrap.appendChild(ctrl);
                } else if (f.type === 'textarea') {
                    ctrl = document.createElement('textarea');
                    ctrl.className = 'wi-textarea';
                    ctrl.rows = 3;
                    ctrl.setAttribute('data-field', f.name);
                    ctrl.value = f.value || '';
                    if (f.placeholder) ctrl.placeholder = f.placeholder;
                    wrap.appendChild(ctrl);
                } else if (f.type === 'checkboxes') {
                    (f.items || []).forEach(function (it) {
                        var cl = document.createElement('label');
                        cl.className = 'wi-check-item';
                        var cb = document.createElement('input');
                        cb.type = 'checkbox';
                        cb.setAttribute('data-field', it[0]);
                        cb.checked = !!it[2];
                        cl.appendChild(cb);
                        cl.appendChild(document.createTextNode(it[1]));
                        wrap.appendChild(cl);
                    });
                } else {
                    ctrl = document.createElement('input');
                    ctrl.type = 'text';
                    ctrl.className = 'wi-input';
                    ctrl.setAttribute('data-field', f.name);
                    ctrl.value = f.value || '';
                    if (f.placeholder) ctrl.placeholder = f.placeholder;
                    wrap.appendChild(ctrl);
                    if (f.uploadAccept) {
                        var upRow = document.createElement('div');
                        upRow.style.cssText = 'display:flex;align-items:center;gap:8px;margin-top:4px;';
                        var upFile = document.createElement('input');
                        upFile.type = 'file';
                        upFile.accept = f.uploadAccept;
                        upFile.hidden = true;
                        var upBtn = document.createElement('button');
                        upBtn.type = 'button';
                        upBtn.className = 'wi-link-btn';
                        upBtn.textContent = f.uploadLabel || '上传本地文件';
                        var upTip = document.createElement('span');
                        upTip.className = 'wi-field-hint';
                        upTip.textContent = f.hint || '';
                        upBtn.addEventListener('click', function () { upFile.click(); });
                        upFile.addEventListener('change', function () {
                            if (!upFile.files || !upFile.files[0]) return;
                            var picked = upFile.files[0];
                            upBtn.disabled = true;
                            upTip.textContent = '上传中…';
                            uploadMediaFile(picked, function (data) {
                                upBtn.disabled = false;
                                if (data && data.url) {
                                    ctrl.value = data.url;
                                    var titleCtrl = dlgBody.querySelector('[data-field="title"]');
                                    if (titleCtrl && !titleCtrl.value.trim() && picked.name) {
                                        titleCtrl.value = picked.name.replace(/\.[^.]+$/, '');
                                    }
                                    upTip.textContent = '已上传并填入直链';
                                } else {
                                    upTip.textContent = '上传失败，请检查文件格式与大小';
                                }
                            });
                            upFile.value = '';
                        });
                        upRow.appendChild(upFile);
                        upRow.appendChild(upBtn);
                        upRow.appendChild(upTip);
                        wrap.appendChild(upRow);
                    } else if (f.hint) {
                        var hEl = document.createElement('span');
                        hEl.className = 'wi-field-hint';
                        hEl.textContent = f.hint;
                        wrap.appendChild(hEl);
                    }
                }
                if (idx === 0 && ctrl) ctrl.autofocus = true;
                dlgBody.appendChild(wrap);
            });

            dialog.showModal();
        }

        var shortcodes = {
            'ri-login-hide': {
                run: function () { insertText('', function (s) { return '[ri-login-hide]\n' + (s || '此处填写登录后可见内容') + '\n[/ri-login-hide]\n'; }); }
            },
            'ri-reply-hide': {
                run: function () { insertText('', function (s) { return '[ri-reply-hide]\n' + (s || '此处填写评论后可见内容') + '\n[/ri-reply-hide]\n'; }); }
            },
            'ri-alerts': {
                title: '插入 [ri-alerts] 提示框',
                fields: [
                    { name: 'color', label: '样式色系', type: 'select', value: 'info', options: [['info', '信息蓝'], ['primary', '主色'], ['success', '成功绿'], ['warning', '警告橙'], ['danger', '警示红']] },
                    { name: 'body', label: '提示正文', type: 'textarea', full: true, placeholder: '填写提示内容…' }
                ],
                build: function (v, sel) {
                    return '[ri-alerts color="' + escAttr(v.color || 'info') + '"]\n' + (v.body || sel || '重要提示内容').trim() + '\n[/ri-alerts]\n';
                }
            },
            'ri-buttons': {
                title: '插入 [ri-buttons] 行动按钮',
                fields: [
                    { name: 'label', label: '按钮文字', type: 'text', value: '查看详情' },
                    { name: 'href', label: '跳转链接', type: 'text', placeholder: '/go/xxx 或 https://...' },
                    { name: 'color', label: '颜色', type: 'select', value: 'primary', options: [['primary', '主色'], ['info', '信息'], ['success', '成功'], ['warning', '警告'], ['danger', '警示']] },
                    { name: 'flags', label: '选项', type: 'checkboxes', items: [['blank', '新窗口打开', true], ['outline', '线框样式', false]] }
                ],
                build: function (v, sel) {
                    var a = ['color="' + escAttr(v.color || 'primary') + '"'];
                    if (v.href) a.push('href="' + escAttr(v.href) + '"');
                    if (v.blank) a.push('blank="1"');
                    if (v.outline) a.push('outline="1"');
                    return '[ri-buttons ' + a.join(' ') + ']' + (v.label || sel || '查看详情').trim() + '[/ri-buttons]';
                }
            },
            'wi-vps': {
                title: '插入 [wi-vps] VPS 配置卡片',
                fields: [
                    { name: 'title', label: '套餐标题', type: 'text', placeholder: '例如：轻量云 HK-Lite' },
                    { name: 'price', label: '参考价格', type: 'text', placeholder: '¥50/月' },
                    { name: 'cpu', label: 'CPU', type: 'text', placeholder: '2 vCPU' },
                    { name: 'ram', label: '内存', type: 'text', placeholder: '2GB DDR4' },
                    { name: 'disk', label: '硬盘', type: 'text', placeholder: '40GB NVMe' },
                    { name: 'bandwidth', label: '带宽/流量', type: 'text', placeholder: '500Mbps' },
                    { name: 'route', label: '网络线路', type: 'text', placeholder: 'CN2 GIA / AS9929' },
                    { name: 'score', label: '综合评分', type: 'text', placeholder: '9.2' },
                    { name: 'url', label: '直达/返利链接', type: 'text', placeholder: '/go/xxx' },
                    { name: 'btn', label: '按钮文字', type: 'text', value: '查看套餐' },
                    { name: 'note', label: '简评（可选）', type: 'textarea', full: true, placeholder: '适合建站与轻量应用…' }
                ],
                build: function (v) {
                    var keys = ['title', 'cpu', 'ram', 'disk', 'bandwidth', 'route', 'price', 'score', 'url', 'btn'];
                    var attrs = [];
                    keys.forEach(function (k) { if (v[k] && v[k].trim()) attrs.push(k + '="' + escAttr(v[k]) + '"'); });
                    var note = (v.note || '').trim();
                    return note ? '[wi-vps ' + attrs.join(' ') + ']' + note + '[/wi-vps]\n' : '[wi-vps ' + attrs.join(' ') + ']\n';
                }
            },
            'wi-pros-cons': {
                title: '插入 [wi-pros-cons] 优缺点对比卡',
                fields: [
                    { name: 'pros', label: '优点（每行一条）', type: 'textarea', full: true, placeholder: '三网回程优化\nNVMe 磁盘 I/O 高' },
                    { name: 'cons', label: '缺点（每行一条）', type: 'textarea', full: true, placeholder: '峰值带宽有限' }
                ],
                build: function (v) {
                    var norm = function (s) { return String(s || '').split(/[\r\n|]+/).map(function (x) { return x.trim(); }).filter(Boolean).join('|'); };
                    return '[wi-pros-cons pros="' + escAttr(norm(v.pros) || '优势 1') + '" cons="' + escAttr(norm(v.cons) || '不足 1') + '"]\n';
                }
            },
            'wi-cardlink': {
                title: '插入 [wi-cardlink] 外链卡片',
                fields: [
                    { name: 'title', label: '卡片标题', type: 'text', placeholder: '官网直达' },
                    { name: 'badge', label: '角标', type: 'text', value: '直达' },
                    { name: 'url', label: '目标链接', type: 'text', full: true, placeholder: '/go/xxx 或 https://...' },
                    { name: 'desc', label: '简短描述', type: 'text', full: true, placeholder: '官方控制台与最新套餐说明' }
                ],
                build: function (v) {
                    var a = [];
                    if (v.title) a.push('title="' + escAttr(v.title) + '"');
                    a.push('url="' + escAttr(v.url || 'https://example.com') + '"');
                    if (v.desc) a.push('desc="' + escAttr(v.desc) + '"');
                    if (v.badge) a.push('badge="' + escAttr(v.badge) + '"');
                    return '[wi-cardlink ' + a.join(' ') + ']\n';
                }
            },
            'wi-coupon': {
                title: '插入 [wi-coupon] 优惠券卡片',
                fields: [
                    { name: 'id', label: '后台优惠码 ID（优先）', type: 'text', placeholder: '留空则用手动信息' },
                    { name: 'code', label: '手动优惠码', type: 'text', placeholder: 'SAVE15' },
                    { name: 'desc', label: '折扣说明', type: 'text', full: true, placeholder: '全场 85 折' },
                    { name: 'url', label: '跳转链接', type: 'text', full: true, placeholder: '/go/xxx' }
                ],
                build: function (v) {
                    var id = (v.id || '').trim();
                    if (/^\d+$/.test(id)) return '[wi-coupon id="' + id + '"]\n';
                    var a = [];
                    if (v.code) a.push('code="' + escAttr(v.code) + '"');
                    if (v.desc) a.push('desc="' + escAttr(v.desc) + '"');
                    if (v.url) a.push('url="' + escAttr(v.url) + '"');
                    if (!a.length) a.push('code="COUPON"');
                    return '[wi-coupon ' + a.join(' ') + ']\n';
                }
            },
            'wi-probe': {
                title: '插入 [wi-probe] 探针节点',
                fields: [
                    { name: 'node', label: '节点名称或 ID', type: 'text', full: true, placeholder: '例如：香港CN2' },
                    { name: 'label', label: '自定义显示名称（可选）', type: 'text', full: true, placeholder: '留空默认显示节点名' }
                ],
                build: function (v) {
                    var a = ['node="' + escAttr(v.node || '节点名称') + '"'];
                    if (v.label && v.label.trim()) a.push('label="' + escAttr(v.label) + '"');
                    return '[wi-probe ' + a.join(' ') + ']\n';
                }
            },
            'wi-video': {
                title: '插入视频播放器（Bilibili / 原生视频）',
                fields: [
                    { name: 'type', label: '视频来源', type: 'select', value: 'auto', options: [['auto', '自动识别（B站 / 原生视频）'], ['bilibili', 'Bilibili 视频'], ['native', '原生视频文件（MP4/WebM）']] },
                    { name: 'page', label: 'B站分P序号（可选）', type: 'text', value: '1', placeholder: '默认 1' },
                    { name: 'src', label: '视频链接或 B站 BV 号', type: 'text', full: true, placeholder: '例如：https://www.bilibili.com/video/BV1xx411c7mD 或 https://.../demo.mp4', uploadAccept: 'video/mp4,video/webm,video/quicktime,.mp4,.webm,.mov', uploadLabel: '上传本地视频（≤50MB）', hint: 'B站支持 BV 号/链接；原生视频可直接上传' },
                    { name: 'title', label: '视频标题（可选）', type: 'text', full: true, placeholder: '例如：服务器部署演示视频' },
                    { name: 'poster', label: '原生视频封面图 URL（可选）', type: 'text', full: true, placeholder: '仅原生视频生效，留空自动取首帧' }
                ],
                build: function (v) {
                    var rawSrc = (v.src || '').trim();
                    var type = (v.type || 'auto').trim();
                    var a = [];
                    if (type && type !== 'auto') a.push('type="' + escAttr(type) + '"');
                    a.push('src="' + escAttr(rawSrc || 'BV1xx411c7mD') + '"');
                    if (v.page && v.page.trim() && v.page.trim() !== '1') a.push('page="' + escAttr(v.page) + '"');
                    if (v.title && v.title.trim()) a.push('title="' + escAttr(v.title) + '"');
                    if (v.poster && v.poster.trim()) a.push('poster="' + escAttr(v.poster) + '"');
                    return '[wi-video ' + a.join(' ') + ']\n';
                }
            },
            'wi-audio': {
                title: '插入音频播放器（原生音频 / 网易云音乐）',
                fields: [
                    { name: 'type', label: '音频来源', type: 'select', value: 'auto', options: [['auto', '自动识别（原生 / 网易云）'], ['native', '原生音频文件（MP3/OGG/M4A）'], ['netease', '网易云音乐（单曲/歌单）']] },
                    { name: 'artist', label: '歌手 / 出处（可选）', type: 'text', placeholder: '例如：周杰伦' },
                    { name: 'src', label: '音频直链或网易云链接 / ID', type: 'text', full: true, placeholder: '例如：https://.../music.mp3 或免费网易云歌曲链接/ID', uploadAccept: 'audio/mpeg,audio/mp4,audio/ogg,audio/wav,audio/flac,audio/aac,.mp3,.m4a,.ogg,.wav,.flac', uploadLabel: '上传本地音频（≤50MB）', hint: '注：网易云 VIP/版权曲官方外链无法播放，建议直接上传音频' },
                    { name: 'title', label: '曲名 / 音频标题（可选）', type: 'text', full: true, placeholder: '例如：晴天' },
                    { name: 'flags', label: '原生音频选项', type: 'checkboxes', full: true, items: [['loop', '单曲循环播放（loop=1）', false]] }
                ],
                build: function (v) {
                    var rawSrc = (v.src || '').trim();
                    var type = (v.type || 'auto').trim();
                    var a = [];
                    if (type && type !== 'auto') a.push('type="' + escAttr(type) + '"');
                    a.push('src="' + escAttr(rawSrc || 'https://example.com/audio.mp3') + '"');
                    if (v.title && v.title.trim()) a.push('title="' + escAttr(v.title) + '"');
                    if (v.artist && v.artist.trim()) a.push('artist="' + escAttr(v.artist) + '"');
                    if (v.loop) a.push('loop="1"');
                    return '[wi-audio ' + a.join(' ') + ']\n';
                }
            }
        };

        document.querySelectorAll('[data-sc]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var key = btn.getAttribute('data-sc');
                var sc = shortcodes[key];
                if (!sc) return;
                if (sc.run) { sc.run(); return; }
                var sel = getSel().text;
                openShortcodeDialog(sc.title, sc.fields, function (vals) {
                    insertText(sc.build(vals, sel));
                });
            });
        });

        /* -----------------------------------------------------------------
         * 6. 图片上传（粘贴 / 拖拽 / 选图 / 封面上传，自动 WebP）
         * --------------------------------------------------------------- */
        var uploadSeq = 0;

        function getCid() {
            var el = document.getElementById('wiCidInput');
            return el && parseInt(el.value, 10) > 0 ? parseInt(el.value, 10) : (parseInt(cfg.cid || 0, 10) || 0);
        }

        function appendAttachmentItem(name, url) {
            var list = document.getElementById('wiAttList');
            if (!list) return;
            var empty = document.getElementById('wiAttEmpty');
            if (empty) empty.remove();
            var li = document.createElement('li');
            li.className = 'wi-att-item';
            var sp = document.createElement('span');
            sp.className = 'wi-att-name';
            sp.title = name;
            sp.textContent = name;
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'wi-link-btn';
            b.textContent = '插入';
            b.addEventListener('click', function () { insertText('![' + name + '](' + url + ')\n'); });
            li.appendChild(sp);
            li.appendChild(b);
            list.insertBefore(li, list.firstChild);
            var cnt = document.getElementById('wiAttCount');
            if (cnt) cnt.textContent = list.querySelectorAll('.wi-att-item').length + ' 个';
        }

        function uploadMediaFile(file, onSuccess) {
            if (!cfg.uploadUrl) { setStatus('未配置上传接口', 'err'); return Promise.resolve(); }
            if (!file) { setStatus('未选择文件', 'err'); return Promise.resolve(); }
            if (file.size > 50 * 1024 * 1024) {
                setStatus('音视频单文件不可超过 50MB', 'err');
                return Promise.resolve();
            }
            setStatus('正在上传媒体文件…');
            var fd = new FormData();
            fd.append('file', file, file.name || ('media-' + Date.now()));
            var cid = getCid();
            if (cid > 0) fd.append('cid', String(cid));

            return fetch(cfg.uploadUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: fd
            })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data && data.ok && data.url) {
                        var mb = data.size ? (' ' + (data.size >= 1048576 ? (data.size / 1048576).toFixed(1) + 'MB' : Math.max(1, Math.round(data.size / 1024)) + 'KB')) : '';
                        setStatus('媒体上传成功' + mb, 'ok');
                        appendAttachmentItem(data.name || 'media', data.url);
                        if (typeof onSuccess === 'function') onSuccess(data);
                    } else {
                        setStatus((data && data.message) ? data.message : '上传失败', 'err');
                        if (typeof onSuccess === 'function') onSuccess(null);
                    }
                })
                .catch(function () {
                    setStatus('上传网络异常，请重试', 'err');
                    if (typeof onSuccess === 'function') onSuccess(null);
                });
        }

        function uploadFile(file, onSuccess) {
            if (!cfg.uploadUrl) { setStatus('未配置上传接口', 'err'); return Promise.resolve(); }
            if (!file || (file.type && file.type.indexOf('image/') !== 0)) {
                setStatus('仅支持图片文件', 'err');
                return Promise.resolve();
            }
            if (file.size > 10 * 1024 * 1024) {
                setStatus('单张图片不可超过 10MB', 'err');
                return Promise.resolve();
            }
            setStatus('正在上传并压缩图片…');
            var fd = new FormData();
            fd.append('file', file, file.name || ('pasted-' + Date.now() + '.png'));
            var cid = getCid();
            if (cid > 0) fd.append('cid', String(cid));

            return fetch(cfg.uploadUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: fd
            })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data && data.ok && data.url) {
                        var kb = data.size ? (' ' + Math.max(1, Math.round(data.size / 1024)) + 'KB') : '';
                        setStatus('上传成功' + kb + (data.converted ? ' · 已转 WebP' : ''), 'ok');
                        appendAttachmentItem(data.name || 'image', data.url);
                        if (typeof onSuccess === 'function') onSuccess(data);
                    } else {
                        setStatus((data && data.message) ? data.message : '上传失败', 'err');
                        if (typeof onSuccess === 'function') onSuccess(null);
                    }
                })
                .catch(function () {
                    setStatus('上传网络异常，请重试', 'err');
                    if (typeof onSuccess === 'function') onSuccess(null);
                });
        }

        function uploadToBody(files) {
            var imgs = [];
            for (var i = 0; i < files.length; i++) {
                if (files[i] && files[i].type && files[i].type.indexOf('image/') === 0) imgs.push(files[i]);
            }
            if (!imgs.length) return false;
            var chain = Promise.resolve();
            imgs.forEach(function (f) {
                chain = chain.then(function () {
                    uploadSeq += 1;
                    var ph = '![图片上传中...](wi-uploading-' + uploadSeq + ')';
                    insertText(ph);
                    return uploadFile(f, function (data) {
                        replaceExact(ph, (data && data.url) ? ('![' + (data.name || '图片') + '](' + data.url + ')') : '');
                    });
                });
            });
            return true;
        }

        var bodyImgInput = document.getElementById('wiBodyImageInput');
        var uploadImgBtn = document.getElementById('wiUploadImgBtn');
        if (uploadImgBtn && bodyImgInput) {
            uploadImgBtn.addEventListener('click', function () { bodyImgInput.click(); });
            bodyImgInput.addEventListener('change', function () {
                if (bodyImgInput.files && bodyImgInput.files.length) {
                    uploadToBody(bodyImgInput.files);
                    bodyImgInput.value = '';
                }
            });
        }

        textarea.addEventListener('paste', function (e) {
            var cd = e.clipboardData || window.clipboardData;
            if (!cd || !cd.items) return;
            var imgs = [];
            for (var i = 0; i < cd.items.length; i++) {
                if (cd.items[i].kind === 'file' && cd.items[i].type.indexOf('image/') === 0) {
                    var f = cd.items[i].getAsFile();
                    if (f) imgs.push(f);
                }
            }
            if (imgs.length) { e.preventDefault(); uploadToBody(imgs); }
        });

        textarea.addEventListener('dragover', function (e) {
            if (e.dataTransfer && e.dataTransfer.types && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') !== -1) {
                e.preventDefault();
                textarea.classList.add('is-drop-active');
            }
        });
        textarea.addEventListener('dragleave', function () { textarea.classList.remove('is-drop-active'); });
        textarea.addEventListener('drop', function (e) {
            textarea.classList.remove('is-drop-active');
            if (e.dataTransfer && e.dataTransfer.files && uploadToBody(e.dataTransfer.files)) {
                e.preventDefault();
            }
        });

        /* -----------------------------------------------------------------
         * 7. 封面预览、提取首图与直接上传封面
         * --------------------------------------------------------------- */
        var thumbInput = document.getElementById('wiFieldThumb');
        var thumbImg = document.getElementById('wiThumbImg');
        var thumbBadge = document.getElementById('wiThumbBadge');
        var thumbFileInput = document.getElementById('wiThumbFileInput');

        function syncThumbPreview() {
            if (!thumbInput || !thumbImg) return;
            var v = thumbInput.value.trim();
            if (v) {
                thumbImg.src = v;
                if (thumbBadge) thumbBadge.textContent = '自定义封面';
            } else {
                thumbImg.src = cfg.defaultThumb || '';
                if (thumbBadge) thumbBadge.textContent = '默认占位图';
            }
        }

        if (thumbInput) {
            thumbInput.addEventListener('input', function () { isDirty = true; syncThumbPreview(); });
        }

        var extractThumbBtn = document.getElementById('wiExtractThumbBtn');
        if (extractThumbBtn && thumbInput) {
            extractThumbBtn.addEventListener('click', function () {
                var mdMatch = textarea.value.match(/!\[[^\]]*\]\(([^)\s]+)\)/);
                var htmlMatch = textarea.value.match(/<img[^>]+src=["']([^"']+)["']/i);
                var found = (mdMatch && mdMatch[1]) || (htmlMatch && htmlMatch[1]) || '';
                if (!found) { setStatus('正文中未找到可用图片', 'err'); return; }
                thumbInput.value = found;
                syncThumbPreview();
                setStatus('已提取正文首图设为封面', 'ok');
            });
        }

        var uploadThumbBtn = document.getElementById('wiUploadThumbBtn');
        if (uploadThumbBtn && thumbFileInput && thumbInput) {
            uploadThumbBtn.addEventListener('click', function () { thumbFileInput.click(); });
            thumbFileInput.addEventListener('change', function () {
                if (thumbFileInput.files && thumbFileInput.files[0]) {
                    uploadFile(thumbFileInput.files[0], function (data) {
                        if (data && data.url) {
                            thumbInput.value = data.url;
                            syncThumbPreview();
                        }
                    });
                    thumbFileInput.value = '';
                }
            });
        }

        var uploadBgmBtn = document.getElementById('wiUploadBgmBtn');
        var bgmFileInput = document.getElementById('wiBgmFileInput');
        var bgmUrlInput = document.getElementById('wiFieldBgmUrl');
        var bgmTitleInput = document.getElementById('wiFieldBgmTitle');
        if (uploadBgmBtn && bgmFileInput && bgmUrlInput) {
            uploadBgmBtn.addEventListener('click', function () { bgmFileInput.click(); });
            bgmFileInput.addEventListener('change', function () {
                if (!bgmFileInput.files || !bgmFileInput.files[0]) return;
                var picked = bgmFileInput.files[0];
                uploadMediaFile(picked, function (data) {
                    if (data && data.url) {
                        bgmUrlInput.value = data.url;
                        if (bgmTitleInput && !bgmTitleInput.value.trim() && picked.name) {
                            bgmTitleInput.value = picked.name.replace(/\.[^.]+$/, '');
                        }
                        isDirty = true;
                    }
                });
                bgmFileInput.value = '';
            });
        }

        /* -----------------------------------------------------------------
         * 8. AI 测评速览生成
         * --------------------------------------------------------------- */
        var aiSummaryEl = document.getElementById('wiFieldAiSummary');
        function triggerAi(btn) {
            if (!cfg.aiEnabled) {
                setStatus('请先在「运营中心 → 集成扩展」启用 AI 测评速览', 'err');
                return;
            }
            var content = (textarea.value || '').trim();
            if (content.length < 20) {
                setStatus('请先撰写至少 20 字正文后再生成 AI 速览', 'err');
                return;
            }
            var old = btn.textContent;
            btn.disabled = true;
            btn.textContent = '生成中…';
            setStatus('正在调用 AI 提炼测评速览…');

            var fd = new FormData();
            fd.append('cid', String(getCid()));
            fd.append('title', titleInput ? titleInput.value.trim() : '');
            fd.append('content', content);

            fetch(cfg.aiUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: fd
            })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data && data.ok && data.summary && aiSummaryEl) {
                        aiSummaryEl.value = data.summary;
                        aiSummaryEl.dispatchEvent(new Event('input', { bubbles: true }));
                        aiSummaryEl.classList.add('wi-field-flash');
                        setTimeout(function () { aiSummaryEl.classList.remove('wi-field-flash'); }, 1600);
                        setStatus('AI 测评速览已生成并回填', 'ok');
                    } else {
                        setStatus((data && data.message) ? data.message : 'AI 生成失败', 'err');
                    }
                })
                .catch(function () { setStatus('AI 接口请求失败', 'err'); })
                .finally(function () { btn.disabled = false; btn.textContent = old; });
        }

        ['wiToolbarAiBtn', 'wiCardAiBtn'].forEach(function (id) {
            var b = document.getElementById(id);
            if (b) b.addEventListener('click', function () { triggerAi(b); });
        });

        /* -----------------------------------------------------------------
         * 9. 分类筛选、标签芯片、日期、公开度、字数提示与扩展字段
         * --------------------------------------------------------------- */
        var catFilter = document.getElementById('wiCatFilter');
        var catList = document.getElementById('wiCatList');
        var catCount = document.getElementById('wiCatCount');
        if (catList) {
            catList.addEventListener('change', function () {
                isDirty = true;
                if (catCount) {
                    catCount.textContent = '已选 ' + catList.querySelectorAll('input:checked').length + ' 项';
                }
            });
        }
        if (catFilter && catList) {
            catFilter.addEventListener('input', function () {
                var q = catFilter.value.trim().toLowerCase();
                catList.querySelectorAll('.wi-cat-item').forEach(function (el) {
                    var name = el.getAttribute('data-cat-name') || '';
                    el.style.display = (!q || name.indexOf(q) !== -1) ? '' : 'none';
                });
            });
        }

        // 标签芯片
        var tagsHidden = document.getElementById('tags');
        var tagChips = document.getElementById('wiTagChips');
        var tagDraft = document.getElementById('wiTagDraft');
        var tagSet = [];

        function renderTags() {
            if (!tagChips || !tagsHidden) return;
            tagChips.textContent = '';
            tagSet.forEach(function (t) {
                var span = document.createElement('span');
                span.className = 'wi-tag-chip';
                span.appendChild(document.createTextNode(t));
                var rm = document.createElement('button');
                rm.type = 'button';
                rm.setAttribute('aria-label', '移除标签 ' + t);
                rm.textContent = '×';
                rm.addEventListener('click', function () {
                    tagSet = tagSet.filter(function (x) { return x !== t; });
                    isDirty = true;
                    renderTags();
                });
                span.appendChild(rm);
                tagChips.appendChild(span);
            });
            tagsHidden.value = tagSet.join(',');
        }

        function addTag(raw) {
            String(raw || '').split(/[,，]/).forEach(function (part) {
                var t = part.trim();
                if (t && tagSet.indexOf(t) === -1) {
                    tagSet.push(t);
                    isDirty = true;
                }
            });
            renderTags();
        }

        if (tagsHidden && tagsHidden.value.trim()) {
            addTag(tagsHidden.value);
            isDirty = false;
        }
        if (tagDraft) {
            tagDraft.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ',' || e.key === '，') {
                    e.preventDefault();
                    addTag(tagDraft.value);
                    tagDraft.value = '';
                } else if (e.key === 'Backspace' && tagDraft.value === '' && tagSet.length) {
                    tagSet.pop();
                    isDirty = true;
                    renderTags();
                }
            });
            tagDraft.addEventListener('blur', function () {
                if (tagDraft.value.trim()) {
                    addTag(tagDraft.value);
                    tagDraft.value = '';
                }
            });
        }
        document.querySelectorAll('[data-add-tag]').forEach(function (p) {
            p.addEventListener('click', function () { addTag(p.getAttribute('data-add-tag')); });
        });

        // 日期快捷填充
        var nowBtn = document.getElementById('wiSetNowBtn');
        var dateInput = document.getElementById('date');
        if (nowBtn && dateInput) {
            nowBtn.addEventListener('click', function () {
                var d = new Date();
                var pad = function (n) { return n < 10 ? '0' + n : String(n); };
                dateInput.value = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
                isDirty = true;
            });
        }

        // 公开度密码框显隐
        var visSelect = document.getElementById('visibility');
        var pwdWrap = document.getElementById('wiPwdWrap');
        if (visSelect && pwdWrap) {
            visSelect.addEventListener('change', function () {
                pwdWrap.hidden = visSelect.value !== 'password';
            });
        }

        // SEO / AI 字符计数
        function bindCounter(inputId, outId, suffix) {
            var el = document.getElementById(inputId);
            var out = document.getElementById(outId);
            if (!el || !out) return;
            el.addEventListener('input', function () {
                isDirty = true;
                out.textContent = el.value.length + suffix;
            });
        }
        bindCounter('wiFieldAiSummary', 'wiAiLen', ' 字');
        bindCounter('wiFieldSeoTitle', 'wiSeoTitleLen', '/60');
        bindCounter('wiFieldSeoDesc', 'wiSeoDescLen', '/160');

        // 已有附件快捷插入
        document.querySelectorAll('[data-insert-att]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var u = btn.getAttribute('data-insert-att') || '';
                var t = btn.getAttribute('data-att-title') || '附件';
                var isImg = btn.getAttribute('data-att-img') === '1';
                insertText((isImg ? '!' : '') + '[' + t + '](' + u + ')\n');
            });
        });

        // 扩展自定义字段增删
        var extraBox = document.getElementById('wiExtraFields');
        var addExtraBtn = document.getElementById('wiAddExtraField');
        function bindRemove(row) {
            var b = row.querySelector('[data-remove-extra]');
            if (b) b.addEventListener('click', function () { row.remove(); isDirty = true; });
        }
        if (extraBox) {
            extraBox.querySelectorAll('.wi-extra-row').forEach(bindRemove);
        }
        if (addExtraBtn && extraBox) {
            addExtraBtn.addEventListener('click', function () {
                var row = document.createElement('div');
                row.className = 'wi-extra-row';
                row.innerHTML = ''
                    + '<div class="wi-extra-top">'
                    + '  <input type="text" name="fieldNames[]" class="wi-input wi-input-sm wi-mono" placeholder="字段名" pattern="^[_a-zA-Z][_a-zA-Z0-9]*$">'
                    + '  <select name="fieldTypes[]" class="wi-select wi-input-sm">'
                    + '    <option value="str">字符</option><option value="int">整数</option><option value="float">小数</option><option value="json">JSON</option>'
                    + '  </select>'
                    + '  <button type="button" class="wi-link-btn wi-danger-link" data-remove-extra>删除</button>'
                    + '</div>'
                    + '<textarea name="fieldValues[]" class="wi-textarea wi-mono" rows="2" placeholder="字段值"></textarea>';
                bindRemove(row);
                extraBox.appendChild(row);
            });
        }

        /* -----------------------------------------------------------------
         * 10. 快捷键（Ctrl/Cmd+S 存草稿、Ctrl/Cmd+B/I）与离开提醒
         * --------------------------------------------------------------- */
        document.addEventListener('keydown', function (e) {
            if (!(e.metaKey || e.ctrlKey)) return;
            var k = e.key.toLowerCase();
            if (k === 's') {
                e.preventDefault();
                var saveBtn = document.getElementById('btn-save');
                if (saveBtn) saveBtn.click();
            } else if (document.activeElement === textarea && k === 'b') {
                e.preventDefault();
                mdActions.bold();
            } else if (document.activeElement === textarea && k === 'i') {
                e.preventDefault();
                mdActions.italic();
            }
        });

        form.addEventListener('submit', function () {
            if (tagDraft && tagDraft.value.trim()) {
                addTag(tagDraft.value);
                tagDraft.value = '';
            }
            isDirty = false;
        });

        window.addEventListener('beforeunload', function (e) {
            if (!isDirty) return;
            e.preventDefault();
            e.returnValue = '';
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

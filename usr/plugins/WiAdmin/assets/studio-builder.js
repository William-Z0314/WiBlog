(function () {
    'use strict';

    /* =========================================================================
     * 通用工具函数
     * ========================================================================= */
    function escHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function deepClone(obj) {
        return JSON.parse(JSON.stringify(obj));
    }

    var toastTimer = null;
    function showToast(msg, type) {
        var el = document.getElementById('wsbToast');
        if (!el) {
            el = document.createElement('div');
            el.id = 'wsbToast';
            el.className = 'wsb-toast';
            document.body.appendChild(el);
        }
        el.textContent = msg || '';
        el.className = 'wsb-toast is-' + (type || 'info') + ' is-show';
        if (toastTimer) {
            window.clearTimeout(toastTimer);
        }
        toastTimer = window.setTimeout(function () {
            el.classList.remove('is-show');
        }, 3200);
    }

    function uploadSingleImage(uploadUrl, file) {
        var fd = new FormData();
        fd.append('file', file);
        return fetch(uploadUrl, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            credentials: 'same-origin',
            body: fd
        }).then(function (res) {
            return res.json().catch(function () {
                return { ok: false, message: '上传响应解析失败（HTTP ' + res.status + '）' };
            });
        });
    }

    /* =========================================================================
     * 1. 主页组件库可视化编排器（panels/homepage.php）
     * ========================================================================= */
    var BLOCK_META = {
        hero: {
            label: 'Hero 首屏搜索',
            desc: '背景大图、标题标语、全站搜索框与搜索热词',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="11" cy="11" r="3"/><path d="m16 16-2.2-2.2"/></svg>'
        },
        activity: {
            label: '网站动态条',
            desc: '滚动展示最新文章动态与公告文本',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/></svg>'
        },
        categories: {
            label: '分类快捷入口',
            desc: '高颜值多列分类卡片，支持自定义明暗背景',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>'
        },
        recent_posts: {
            label: '最近发布文章',
            desc: '主文章列表、分类筛选 Tab 与分页/加载更多',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h10"/></svg>'
        },
        category_showcase: {
            label: '专题/分类橱窗',
            desc: '聚焦单个分类（支持添加多个不同分类区块）',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="10" height="16" rx="1.5"/><path d="M16 6h5"/><path d="M16 12h5"/><path d="M16 18h5"/></svg>'
        },
        coupons: {
            label: '优惠码领取',
            desc: '精选商家专属优惠码卡片与一键复制',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/><path d="M13 5v2"/><path d="M13 17v2"/><path d="M13 11v2"/></svg>'
        },
        stats: {
            label: '站点运营数据',
            desc: '背景横幅统计数字，支持自由增删与自定义项',
            icon: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v18h18"/><path d="M7 14v4"/><path d="M12 10v8"/><path d="M17 6v12"/></svg>'
        }
    };

    var STAT_TYPE_OPTIONS = [
        { value: 'days', label: '运营天数 (自动)' },
        { value: 'posts', label: '文章总数 (自动)' },
        { value: 'recent_posts', label: '近期更新数 (自动)' },
        { value: 'comments', label: '评论总数 (自动)' },
        { value: 'views', label: '总浏览量 (自动)' },
        { value: 'categories', label: '分类总数 (自动)' },
        { value: 'users', label: '用户总数 (自动)' },
        { value: 'custom', label: '自定义数值' }
    ];

    function initHomepageStudio() {
        var root = document.getElementById('wiHomepageStudio');
        var cfg = window.WiStudioBuilderConfig;
        if (!root || !cfg) {
            return;
        }

        var state = {
            blocks: Array.isArray(cfg.blocks) ? deepClone(cfg.blocks) : [],
            selectedId: null,
            dirty: false,
            saving: false
        };
        if (state.blocks.length > 0) {
            state.selectedId = state.blocks[0].id;
        }

        var listEl = document.getElementById('wsbBlockList');
        var countEl = document.getElementById('wsbBlockCount');
        var inspectorEl = document.getElementById('wsbInspector');
        var dirtyEl = document.getElementById('wsbDirtyBadge');
        var saveBtn = document.getElementById('wsbSaveBtn');
        var resetBtn = document.getElementById('wsbResetBtn');
        var paletteToggle = document.getElementById('wsbPaletteToggle');
        var paletteGrid = document.getElementById('wsbPaletteGrid');

        function setDirty(flag) {
            state.dirty = !!flag;
            if (dirtyEl) {
                dirtyEl.hidden = !state.dirty;
            }
        }

        function findBlock(id) {
            for (var i = 0; i < state.blocks.length; i++) {
                if (state.blocks[i].id === id) {
                    return { block: state.blocks[i], index: i };
                }
            }
            return null;
        }

        function generateId(type) {
            var base = type.replace(/_/g, '-');
            var n = 1;
            var exists = {};
            state.blocks.forEach(function (b) { exists[b.id] = true; });
            while (exists[base + '-' + n]) {
                n++;
            }
            return base + '-' + n;
        }

        function blockSummary(block) {
            var c = block.config || {};
            switch (block.type) {
                case 'hero':
                    return (c.title || '跟随主题标题') + ' · 高度 ' + (c.height || 380) + 'px';
                case 'activity':
                    return (c.label || '网站动态') + ' · ' + (c.limit || 6) + ' 条';
                case 'categories':
                    return (c.mode === 'custom' ? ('自选 ' + (c.selected_slugs || []).length + ' 项') : ('自动前 ' + (c.limit || 5) + ' 项')) + ' · ' + (c.columns || 5) + ' 列';
                case 'recent_posts':
                    return (c.title || '最近发布') + ' · ' + (c.posts_limit || 12) + ' 篇';
                case 'category_showcase':
                    return (c.title || c.category_slug || '未指定分类') + ' · ' + (c.layout || 'featured');
                case 'coupons':
                    return (c.title || '优惠码领取') + ' · ' + (c.columns || 3) + ' 列';
                case 'stats':
                    var enabledItems = (c.items || []).filter(function (it) { return it && it.enabled !== false; }).length;
                    return (c.title || '运营数据') + ' · ' + enabledItems + ' 项指标';
                default:
                    return block.id;
            }
        }

        /* ---------- 渲染左栏列表 ---------- */
        function renderList() {
            var enabledCount = state.blocks.filter(function (b) { return b.enabled !== false; }).length;
            if (countEl) {
                countEl.textContent = enabledCount + ' / ' + state.blocks.length + ' 启用';
            }
            if (!listEl) {
                return;
            }
            if (state.blocks.length === 0) {
                listEl.innerHTML = '<li class="wsb-gallery-empty">暂无组件，请点击下方「+ 添加组件」创建主页内容。</li>';
                return;
            }
            var html = '';
            state.blocks.forEach(function (block, idx) {
                var meta = BLOCK_META[block.type] || { label: block.type, icon: '' };
                var isSelected = block.id === state.selectedId;
                var cls = 'wsb-block-card' + (isSelected ? ' is-selected' : '') + (block.enabled === false ? ' is-disabled' : '');
                html += '<li class="' + cls + '" data-id="' + escHtml(block.id) + '" draggable="true">'
                    + '<span class="wsb-drag-handle" title="拖拽排序">⋮⋮</span>'
                    + '<span class="wsb-block-icon">' + meta.icon + '</span>'
                    + '<div class="wsb-block-info">'
                    + '<div class="wsb-block-name">' + escHtml(meta.label) + '</div>'
                    + '<div class="wsb-block-meta">' + escHtml(blockSummary(block)) + '</div>'
                    + '</div>'
                    + '<div class="wsb-block-ops">'
                    + '<label class="wsb-switch is-sm" title="启用/停用" data-no-select="1">'
                    + '<input type="checkbox" class="wsb-block-toggle" data-id="' + escHtml(block.id) + '"' + (block.enabled !== false ? ' checked' : '') + '>'
                    + '<span class="wsb-switch-track"></span>'
                    + '</label>'
                    + '<button type="button" class="wsb-icon-btn" data-act="up" data-id="' + escHtml(block.id) + '" title="上移"' + (idx === 0 ? ' disabled' : '') + '>↑</button>'
                    + '<button type="button" class="wsb-icon-btn" data-act="down" data-id="' + escHtml(block.id) + '" title="下移"' + (idx === state.blocks.length - 1 ? ' disabled' : '') + '>↓</button>'
                    + '<button type="button" class="wsb-icon-btn" data-act="dup" data-id="' + escHtml(block.id) + '" title="复制组件">⧉</button>'
                    + '<button type="button" class="wsb-icon-btn is-danger" data-act="del" data-id="' + escHtml(block.id) + '" title="删除组件">×</button>'
                    + '</div>'
                    + '</li>';
            });
            listEl.innerHTML = html;
        }

        /* ---------- 表单片段构建器 ---------- */
        function switchHtml(path, label, checked, help) {
            return '<div class="wsb-field">'
                + '<label class="wsb-switch">'
                + '<input type="checkbox" data-bind="' + escHtml(path) + '" data-type="bool"' + (checked ? ' checked' : '') + '>'
                + '<span class="wsb-switch-track"></span>'
                + '<span>' + escHtml(label) + '</span>'
                + '</label>'
                + (help ? '<p class="wi-help">' + escHtml(help) + '</p>' : '')
                + '</div>';
        }

        function mediaInputHtml(path, label, val, placeholder, help) {
            return '<div class="wsb-field">'
                + '<label>' + escHtml(label) + '</label>'
                + '<div class="wsb-media-field" data-media-wrap="' + escHtml(path) + '">'
                + '<div class="wsb-media-row">'
                + '<input type="text" data-bind="' + escHtml(path) + '" value="' + escHtml(val || '') + '" placeholder="' + escHtml(placeholder || '留空使用主题默认图，或点击上传') + '">'
                + '<button type="button" class="wi-btn wi-btn-s wsb-upload-trigger" data-target-bind="' + escHtml(path) + '">上传图片</button>'
                + '<button type="button" class="wi-btn wi-btn-s wsb-clear-media" data-target-bind="' + escHtml(path) + '">清空</button>'
                + '</div>'
                + '<div class="wsb-media-preview"' + (val ? '' : ' hidden') + '>'
                + '<img src="' + escHtml(val || '') + '" alt="预览">'
                + '</div>'
                + '</div>'
                + (help ? '<p class="wi-help">' + escHtml(help) + '</p>' : '')
                + '</div>';
        }

        function rangeHtml(path, label, val, min, max, unit) {
            return '<div class="wsb-field">'
                + '<label>' + escHtml(label) + '</label>'
                + '<div class="wsb-range-row">'
                + '<input type="range" data-bind="' + escHtml(path) + '" data-type="int" min="' + min + '" max="' + max + '" value="' + escHtml(val) + '">'
                + '<span class="wsb-range-val" data-range-val="' + escHtml(path) + '">' + escHtml(val) + (unit || '') + '</span>'
                + '</div>'
                + '</div>';
        }

        function renderCategoryChips(bindPath, selectedSlugs) {
            var cats = Array.isArray(cfg.categories) ? cfg.categories : [];
            if (cats.length === 0) {
                return '<p class="wi-help">站点暂无分类。</p>';
            }
            var map = {};
            (selectedSlugs || []).forEach(function (s) { map[s] = true; });
            var html = '<div class="wsb-chip-bar" data-multi-chips="' + escHtml(bindPath) + '">';
            cats.forEach(function (cat) {
                var active = !!map[cat.slug];
                html += '<button type="button" class="wsb-chip-btn' + (active ? ' is-selected' : '') + '" data-chip-val="' + escHtml(cat.slug) + '">'
                    + escHtml(cat.name) + ' <small>(' + (cat.count || 0) + ')</small>'
                    + '</button>';
            });
            html += '</div>';
            return html;
        }

        function renderCouponChips(bindPath, selectedIds) {
            var coupons = Array.isArray(cfg.coupons) ? cfg.coupons : [];
            if (coupons.length === 0) {
                return '<p class="wi-help">当前暂无优惠码，可前往「优惠码」面板新增。</p>';
            }
            var map = {};
            (selectedIds || []).forEach(function (id) { map[String(id)] = true; });
            var html = '<div class="wsb-chip-bar" data-multi-chips="' + escHtml(bindPath) + '" data-chip-type="int">';
            coupons.forEach(function (cp) {
                var active = !!map[String(cp.id)];
                html += '<button type="button" class="wsb-chip-btn' + (active ? ' is-selected' : '') + '" data-chip-val="' + escHtml(cp.id) + '">'
                    + escHtml((cp.merchant ? cp.merchant + ' · ' : '') + cp.title)
                    + (cp.enabled ? '' : ' [停用]')
                    + '</button>';
            });
            html += '</div>';
            return html;
        }

        /* ---------- 渲染右栏检查器 ---------- */
        function renderInspector() {
            if (!inspectorEl) {
                return;
            }
            var found = state.selectedId ? findBlock(state.selectedId) : null;
            if (!found) {
                inspectorEl.innerHTML = '<div class="wsb-inspector-empty">请在左侧选择一个组件进行可视化配置，或点击「+ 添加组件」。</div>';
                return;
            }
            var block = found.block;
            var c = block.config || {};
            var meta = BLOCK_META[block.type] || { label: block.type, desc: '' };

            var head = '<div class="wsb-inspector-head">'
                + '<div class="wsb-inspector-title">'
                + '<span class="wsb-block-icon">' + (meta.icon || '') + '</span>'
                + '<div><h3>' + escHtml(meta.label) + '</h3><div class="wi-muted">' + escHtml(meta.desc || '') + '</div></div>'
                + '<span class="wsb-inspector-id">' + escHtml(block.id) + '</span>'
                + '</div>'
                + '<label class="wsb-switch">'
                + '<input type="checkbox" data-block-enabled="1"' + (block.enabled !== false ? ' checked' : '') + '>'
                + '<span class="wsb-switch-track"></span>'
                + '<span class="wsb-switch-state">' + (block.enabled !== false ? '已启用' : '已停用') + '</span>'
                + '</label>'
                + '</div>';

            var body = '<div class="wsb-inspector-body">';

            if (block.type === 'hero') {
                body += '<div class="wsb-section">'
                    + '<h4 class="wsb-section-title">主标题与视觉背景</h4>'
                    + '<div class="wsb-field-grid-2">'
                    + '<div class="wsb-field"><label>主标题</label><input type="text" data-bind="title" value="' + escHtml(c.title) + '" placeholder="留空自动继承主题设置 heroTitle"></div>'
                    + '<div class="wsb-field"><label>副标题 / 标语</label><input type="text" data-bind="subtitle" value="' + escHtml(c.subtitle) + '" placeholder="留空自动继承主题设置 heroDesc"></div>'
                    + '</div>'
                    + mediaInputHtml('bg_image', '背景大图 URL', c.bg_image, '留空默认使用主题 hero.webp', '支持上传自动转 WebP，或填写完整 https:// 图片地址。')
                    + '<div class="wsb-field-grid-3">'
                    + rangeHtml('height', '首屏高度 (px)', c.height, 220, 720, 'px')
                    + rangeHtml('bg_overlay', '暗色遮罩透明度 (%)', c.bg_overlay, 0, 90, '%')
                    + '<div class="wsb-field"><label>对齐方式</label><select data-bind="align">'
                    + '<option value="center"' + (c.align === 'center' ? ' selected' : '') + '>居中对齐</option>'
                    + '<option value="left"' + (c.align === 'left' ? ' selected' : '') + '>左对齐</option>'
                    + '</select></div>'
                    + '</div>'
                    + '</div>';

                body += '<div class="wsb-section">'
                    + '<h4 class="wsb-section-title">搜索栏设置</h4>'
                    + switchHtml('show_search', '显示 Hero 全站搜索框', !!c.show_search)
                    + '<div class="wsb-field"><label>搜索框占位提示词</label><input type="text" data-bind="search_placeholder" value="' + escHtml(c.search_placeholder) + '"></div>'
                    + '</div>';

                var hotTags = Array.isArray(c.hot_tags) ? c.hot_tags : [];
                var tagPills = hotTags.map(function (t, i) {
                    return '<span class="wsb-tag-pill">' + escHtml(t) + '<button type="button" data-del-hottag="' + i + '" title="移除">×</button></span>';
                }).join('');

                var quickSuggestions = [];
                (cfg.categories || []).slice(0, 8).forEach(function (cat) {
                    quickSuggestions.push(cat.name);
                });
                (cfg.tags || []).slice(0, 8).forEach(function (tag) {
                    if (quickSuggestions.indexOf(tag.name) === -1) {
                        quickSuggestions.push(tag.name);
                    }
                });
                var quickHtml = quickSuggestions.map(function (name) {
                    var exists = hotTags.indexOf(name) !== -1;
                    return '<button type="button" class="wsb-chip-btn' + (exists ? ' is-selected' : '') + '" data-quick-hottag="' + escHtml(name) + '">+ ' + escHtml(name) + '</button>';
                }).join('');

                body += '<div class="wsb-section">'
                    + '<h4 class="wsb-section-title">搜索热词推荐</h4>'
                    + switchHtml('show_hot_tags', '显示搜索热词标签行', !!c.show_hot_tags)
                    + '<div class="wsb-field-grid-3">'
                    + '<div class="wsb-field"><label>热词前缀标签</label><input type="text" data-bind="hot_tags_label" value="' + escHtml(c.hot_tags_label) + '"></div>'
                    + '<div class="wsb-field"><label>热词来源模式</label><select data-bind="hot_tags_mode" data-rerender="1">'
                    + '<option value="custom"' + (c.hot_tags_mode === 'custom' ? ' selected' : '') + '>自定义热词</option>'
                    + '<option value="categories"' + (c.hot_tags_mode === 'categories' ? ' selected' : '') + '>自动读取站点分类</option>'
                    + '<option value="tags"' + (c.hot_tags_mode === 'tags' ? ' selected' : '') + '>自动读取热门标签</option>'
                    + '<option value="mixed"' + (c.hot_tags_mode === 'mixed' ? ' selected' : '') + '>混合（自定义 + 自动补齐）</option>'
                    + '</select></div>'
                    + '<div class="wsb-field"><label>点击热词行为</label><select data-bind="hot_tags_action">'
                    + '<option value="search"' + (c.hot_tags_action === 'search' ? ' selected' : '') + '>触发站内搜索</option>'
                    + '<option value="category"' + (c.hot_tags_action === 'category' ? ' selected' : '') + '>优先跳转对应分类/标签页</option>'
                    + '</select></div>'
                    + '</div>'
                    + '<div class="wsb-field" style="margin-top:12px"><label>最多展示数量</label><input type="number" data-bind="hot_tags_limit" data-type="int" min="1" max="20" value="' + escHtml(c.hot_tags_limit) + '" style="max-width:160px"></div>'
                    + '<div class="wsb-field" style="margin-top:12px"><label>自定义热词列表（点击可移除）</label>'
                    + '<div class="wsb-tag-editor">'
                    + '<div class="wsb-tag-list">' + (tagPills || '<span class="wi-muted">暂无自定义热词</span>') + '</div>'
                    + '<div class="wsb-tag-input-row">'
                    + '<input type="text" id="wsbHotTagInput" placeholder="输入热词后按回车或点击添加">'
                    + '<button type="button" class="wi-btn wi-btn-s" id="wsbAddHotTagBtn">添加热词</button>'
                    + '</div>'
                    + (quickHtml ? '<div><span class="wi-muted">快速从站点分类/标签选取：</span><div class="wsb-chip-bar">' + quickHtml + '</div></div>' : '')
                    + '</div>'
                    + '</div>'
                    + '</div>';
            } else if (block.type === 'activity') {
                body += '<div class="wsb-section">'
                    + '<h4 class="wsb-section-title">网站动态配置</h4>'
                    + '<div class="wsb-field-grid-2">'
                    + '<div class="wsb-field"><label>左侧徽章标题</label><input type="text" data-bind="label" value="' + escHtml(c.label) + '"></div>'
                    + '<div class="wsb-field"><label>滚动动态条数</label><input type="number" data-bind="limit" data-type="int" min="1" max="20" value="' + escHtml(c.limit) + '"></div>'
                    + '</div>'
                    + '<div style="margin-top:12px">' + switchHtml('show_notice', '在动态条最前插入公告文案', !!c.show_notice) + '</div>'
                    + '<div class="wsb-field"><label>自定义公告文案（留空则使用主题公告）</label><input type="text" data-bind="notice_text" value="' + escHtml(c.notice_text) + '" placeholder="例如：新站上线，点击下方领取专属 VPS 优惠码！"></div>'
                    + '</div>';
            } else if (block.type === 'categories') {
                body += '<div class="wsb-section">'
                    + '<h4 class="wsb-section-title">分类卡片数据与布局</h4>'
                    + '<div class="wsb-field-grid-2">'
                    + '<div class="wsb-field"><label>区块标题（留空不显示标题行）</label><input type="text" data-bind="title" value="' + escHtml(c.title) + '" placeholder="可选，例如：精选栏目"></div>'
                    + '<div class="wsb-field"><label>副标题</label><input type="text" data-bind="subtitle" value="' + escHtml(c.subtitle) + '" placeholder="可选说明文字"></div>'
                    + '</div>'
                    + '<div class="wsb-field-grid-3" style="margin-top:12px">'
                    + '<div class="wsb-field"><label>分类来源</label><select data-bind="mode" data-rerender="1">'
                    + '<option value="auto"' + (c.mode === 'auto' ? ' selected' : '') + '>自动（按排序读取）</option>'
                    + '<option value="custom"' + (c.mode === 'custom' ? ' selected' : '') + '>手动指定分类</option>'
                    + '</select></div>'
                    + '<div class="wsb-field"><label>展示数量上限</label><input type="number" data-bind="limit" data-type="int" min="1" max="20" value="' + escHtml(c.limit) + '"></div>'
                    + '<div class="wsb-field"><label>桌面端列数</label><select data-bind="columns" data-type="int">'
                    + [2, 3, 4, 5, 6].map(function (n) { return '<option value="' + n + '"' + (Number(c.columns) === n ? ' selected' : '') + '>' + n + ' 列</option>'; }).join('')
                    + '</select></div>'
                    + '</div>'
                    + (c.mode === 'custom'
                        ? '<div class="wsb-field" style="margin-top:12px"><label>勾选要展示的分类（按点击顺序排列）</label>' + renderCategoryChips('selected_slugs', c.selected_slugs) + '</div>'
                        : '')
                    + '</div>';

                body += '<div class="wsb-section">'
                    + '<h4 class="wsb-section-title">外观样式与背景</h4>'
                    + '<div class="wsb-field-grid-3">'
                    + rangeHtml('card_height', '卡片高度 (px)', c.card_height, 64, 240, 'px')
                    + '<div class="wsb-field"><label>卡片背景模式</label><select data-bind="bg_mode" data-rerender="1">'
                    + '<option value="theme"' + (c.bg_mode === 'theme' ? ' selected' : '') + '>主题自适应明暗 SVG</option>'
                    + '<option value="custom"' + (c.bg_mode === 'custom' ? ' selected' : '') + '>自定义明暗背景图</option>'
                    + '</select></div>'
                    + '<div class="wsb-field"><label>文章数格式</label><select data-bind="count_format">'
                    + '<option value="plus"' + (c.count_format === 'plus' ? ' selected' : '') + '>带加号（如 20+）</option>'
                    + '<option value="exact"' + (c.count_format === 'exact' ? ' selected' : '') + '>精确数字（如 24 篇）</option>'
                    + '</select></div>'
                    + '</div>'
                    + (c.bg_mode === 'custom'
                        ? '<div style="margin-top:12px">'
                        + mediaInputHtml('bg_light', '浅色模式卡片背景图', c.bg_light, '上传或填写浅色背景图 URL')
                        + mediaInputHtml('bg_dark', '深色模式卡片背景图', c.bg_dark, '上传或填写深色背景图 URL')
                        + '</div>'
                        : '')
                    + '<div class="wsb-field-grid-2" style="margin-top:12px">'
                    + switchHtml('show_count', '显示分类文章数量', !!c.show_count)
                    + switchHtml('show_icon', '显示分类装饰图标', !!c.show_icon)
                    + '</div>'
                    + '</div>';
            } else if (block.type === 'recent_posts') {
                body += '<div class="wsb-section">'
                    + '<h4 class="wsb-section-title">标题与排版</h4>'
                    + '<div class="wsb-field-grid-3">'
                    + '<div class="wsb-field"><label>区块标题</label><input type="text" data-bind="title" value="' + escHtml(c.title) + '"></div>'
                    + '<div class="wsb-field"><label>副标题</label><input type="text" data-bind="subtitle" value="' + escHtml(c.subtitle) + '" placeholder="可选说明"></div>'
                    + '<div class="wsb-field"><label>标题对齐</label><select data-bind="align">'
                    + '<option value="center"' + (c.align === 'center' ? ' selected' : '') + '>居中</option>'
                    + '<option value="left"' + (c.align === 'left' ? ' selected' : '') + '>左对齐</option>'
                    + '</select></div>'
                    + '</div>'
                    + '<div class="wsb-field-grid-3" style="margin-top:12px">'
                    + '<div class="wsb-field"><label>文章展示篇数</label><input type="number" data-bind="posts_limit" data-type="int" min="1" max="48" value="' + escHtml(c.posts_limit) + '"></div>'
                    + '<div class="wsb-field"><label>列数覆盖</label><select data-bind="columns" data-type="int">'
                    + '<option value="0"' + (Number(c.columns) === 0 ? ' selected' : '') + '>跟随站点全局设置</option>'
                    + [1, 2, 3, 4, 5, 6].map(function (n) { return '<option value="' + n + '"' + (Number(c.columns) === n ? ' selected' : '') + '>' + n + ' 列</option>'; }).join('')
                    + '</select></div>'
                    + '<div class="wsb-field"><label>列表风格覆盖</label><select data-bind="style">'
                    + '<option value="inherit"' + (c.style === 'inherit' ? ' selected' : '') + '>跟随站点全局设置</option>'
                    + '<option value="grid"' + (c.style === 'grid' ? ' selected' : '') + '>网格卡片 (grid)</option>'
                    + '<option value="poster"' + (c.style === 'poster' ? ' selected' : '') + '>大图海报 (poster)</option>'
                    + '<option value="list"' + (c.style === 'list' ? ' selected' : '') + '>横排列表 (list)</option>'
                    + '<option value="minimal"' + (c.style === 'minimal' ? ' selected' : '') + '>极简文字 (minimal)</option>'
                    + '</select></div>'
                    + '</div>'
                    + '<div style="margin-top:12px">' + switchHtml('show_pagination', '显示底部分页 / 加载更多控件', !!c.show_pagination) + '</div>'
                    + '</div>';

                body += '<div class="wsb-section">'
                    + '<h4 class="wsb-section-title">分类筛选 Tabs</h4>'
                    + switchHtml('show_tabs', '显示顶部快速分类筛选栏', !!c.show_tabs)
                    + '<div class="wsb-field-grid-3">'
                    + '<div class="wsb-field"><label>全部 Tab 名称</label><input type="text" data-bind="all_tab_label" value="' + escHtml(c.all_tab_label) + '"></div>'
                    + '<div class="wsb-field"><label>Tab 分类来源</label><select data-bind="tabs_mode" data-rerender="1">'
                    + '<option value="auto"' + (c.tabs_mode === 'auto' ? ' selected' : '') + '>自动读取前 N 个分类</option>'
                    + '<option value="custom"' + (c.tabs_mode === 'custom' ? ' selected' : '') + '>手动勾选分类</option>'
                    + '</select></div>'
                    + '<div class="wsb-field"><label>最多 Tab 数</label><input type="number" data-bind="tab_limit" data-type="int" min="1" max="12" value="' + escHtml(c.tab_limit) + '"></div>'
                    + '</div>'
                    + (c.tabs_mode === 'custom'
                        ? '<div class="wsb-field" style="margin-top:12px"><label>选择筛选 Tab 分类</label>' + renderCategoryChips('tab_slugs', c.tab_slugs) + '</div>'
                        : '')
                    + '</div>';
            } else if (block.type === 'category_showcase') {
                var catOptions = '<option value="">-- 请选择分类 --</option>'
                    + (cfg.categories || []).map(function (cat) {
                        return '<option value="' + escHtml(cat.slug) + '"' + (c.category_slug === cat.slug ? ' selected' : '') + '>'
                            + escHtml(cat.name) + ' (' + escHtml(cat.slug) + ' · ' + (cat.count || 0) + '篇)</option>';
                    }).join('');

                body += '<div class="wsb-section">'
                    + '<h4 class="wsb-section-title">分类绑定与标题</h4>'
                    + '<div class="wsb-field-grid-2">'
                    + '<div class="wsb-field"><label>绑定分类</label><select data-bind="category_slug">' + catOptions + '</select></div>'
                    + '<div class="wsb-field"><label>区块主标题</label><input type="text" data-bind="title" value="' + escHtml(c.title) + '" placeholder="例如：精选专题"></div>'
                    + '</div>'
                    + '<div class="wsb-field" style="margin-top:12px"><label>区块简介（可选）</label><input type="text" data-bind="description" value="' + escHtml(c.description) + '" placeholder="展示在标题下方的简短说明"></div>'
                    + '</div>';

                body += '<div class="wsb-section">'
                    + '<h4 class="wsb-section-title">展示布局与文章数</h4>'
                    + '<div class="wsb-field-grid-3">'
                    + '<div class="wsb-field"><label>橱窗布局</label><select data-bind="layout">'
                    + '<option value="featured"' + (c.layout === 'featured' ? ' selected' : '') + '>精选头条（左大图 + 右列表）</option>'
                    + '<option value="grid"' + (c.layout === 'grid' ? ' selected' : '') + '>多列卡片网格 (grid)</option>'
                    + '<option value="list"' + (c.layout === 'list' ? ' selected' : '') + '>紧凑图文列表 (list)</option>'
                    + '</select></div>'
                    + '<div class="wsb-field"><label>头条角标文案</label><input type="text" data-bind="featured_tag" value="' + escHtml(c.featured_tag) + '" placeholder="如：置顶 / 推荐"></div>'
                    + '<div class="wsb-field"><label>文章展示篇数</label><input type="number" data-bind="limit" data-type="int" min="1" max="16" value="' + escHtml(c.limit) + '"></div>'
                    + '</div>'
                    + '<div class="wsb-field-grid-3" style="margin-top:12px">'
                    + switchHtml('show_excerpt', '显示摘要文案', !!c.show_excerpt)
                    + switchHtml('show_meta', '显示日期与阅读量', !!c.show_meta)
                    + switchHtml('show_more_link', '显示「查看更多」按钮', !!c.show_more_link)
                    + '</div>'
                    + '<div class="wsb-field-grid-2" style="margin-top:12px">'
                    + '<div class="wsb-field"><label>更多按钮文案</label><input type="text" data-bind="more_text" value="' + escHtml(c.more_text) + '"></div>'
                    + '<div class="wsb-field"><label>自定义跳转链接（留空自动跳转该分类页）</label><input type="text" data-bind="more_url" value="' + escHtml(c.more_url) + '" placeholder="留空自动使用分类归档 URL"></div>'
                    + '</div>'
                    + '</div>';
            } else if (block.type === 'coupons') {
                body += '<div class="wsb-section">'
                    + '<h4 class="wsb-section-title">优惠码区块设置</h4>'
                    + '<div class="wsb-field-grid-2">'
                    + '<div class="wsb-field"><label>区块标题</label><input type="text" data-bind="title" value="' + escHtml(c.title) + '"></div>'
                    + '<div class="wsb-field"><label>副标题</label><input type="text" data-bind="subtitle" value="' + escHtml(c.subtitle) + '"></div>'
                    + '</div>'
                    + '<div class="wsb-field-grid-3" style="margin-top:12px">'
                    + '<div class="wsb-field"><label>桌面端列数</label><select data-bind="columns" data-type="int">'
                    + [2, 3, 4].map(function (n) { return '<option value="' + n + '"' + (Number(c.columns) === n ? ' selected' : '') + '>' + n + ' 列</option>'; }).join('')
                    + '</select></div>'
                    + '<div class="wsb-field"><label>最多展示条数</label><input type="number" data-bind="limit" data-type="int" min="1" max="30" value="' + escHtml(c.limit) + '"></div>'
                    + '<div class="wsb-field"><label>复制按钮文字</label><input type="text" data-bind="copy_label" value="' + escHtml(c.copy_label) + '"></div>'
                    + '</div>'
                    + '<div class="wsb-field-grid-3" style="margin-top:12px">'
                    + switchHtml('show_badge', '显示徽章标签', !!c.show_badge)
                    + switchHtml('show_validity', '显示有效期', !!c.show_validity)
                    + switchHtml('show_status', '显示生效状态', !!c.show_status)
                    + '</div>'
                    + '<div class="wsb-field" style="margin-top:12px"><label>指定优惠码（不勾选则自动展示全部已启用优惠码）</label>'
                    + renderCouponChips('selected_ids', c.selected_ids)
                    + '</div>'
                    + '</div>';
            } else if (block.type === 'stats') {
                body += '<div class="wsb-section">'
                    + '<h4 class="wsb-section-title">背景横幅与基础参数</h4>'
                    + '<div class="wsb-field-grid-2">'
                    + '<div class="wsb-field"><label>可选区块标题</label><input type="text" data-bind="title" value="' + escHtml(c.title) + '" placeholder="留空不显示标题"></div>'
                    + '<div class="wsb-field"><label>桌面端列数</label><select data-bind="columns" data-type="int">'
                    + [2, 3, 4, 5, 6].map(function (n) { return '<option value="' + n + '"' + (Number(c.columns) === n ? ' selected' : '') + '>' + n + ' 列</option>'; }).join('')
                    + '</select></div>'
                    + '</div>'
                    + '<div style="margin-top:12px">'
                    + mediaInputHtml('bg_image', '背景图 URL', c.bg_image, '留空默认使用主题 overview.webp')
                    + '</div>'
                    + '<div class="wsb-field-grid-3" style="margin-top:12px">'
                    + rangeHtml('bg_overlay', '暗色遮罩透明度 (%)', c.bg_overlay, 0, 90, '%')
                    + '<div class="wsb-field"><label>建站日期（计算运营天数）</label><input type="date" data-bind="start_date" value="' + escHtml(c.start_date) + '"></div>'
                    + '<div class="wsb-field"><label>近期更新统计天数</label><input type="number" data-bind="recent_days" data-type="int" min="1" max="365" value="' + escHtml(c.recent_days) + '"></div>'
                    + '</div>'
                    + '</div>';

                var statItems = Array.isArray(c.items) ? c.items : [];
                var itemsHtml = statItems.map(function (it, idx) {
                    var typeOpts = STAT_TYPE_OPTIONS.map(function (opt) {
                        return '<option value="' + opt.value + '"' + (it.type === opt.value ? ' selected' : '') + '>' + escHtml(opt.label) + '</option>';
                    }).join('');
                    return '<div class="wsb-stat-item-row" data-stat-idx="' + idx + '">'
                        + '<label class="wsb-switch is-sm" title="启用">'
                        + '<input type="checkbox" data-stat-field="enabled"' + (it.enabled !== false ? ' checked' : '') + '>'
                        + '<span class="wsb-switch-track"></span>'
                        + '</label>'
                        + '<select data-stat-field="type">' + typeOpts + '</select>'
                        + '<input type="text" data-stat-field="label" value="' + escHtml(it.label) + '" placeholder="指标名称">'
                        + '<input type="text" data-stat-field="value" value="' + escHtml(it.value) + '" placeholder="' + (it.type === 'custom' ? '自定义数值' : '留空自动统计') + '"' + (it.type === 'custom' ? '' : ' disabled') + '>'
                        + '<input type="text" data-stat-field="suffix" value="' + escHtml(it.suffix) + '" placeholder="后缀(+/篇)">'
                        + '<div class="wsb-stat-item-ops">'
                        + '<button type="button" class="wsb-icon-btn" data-stat-act="up" data-stat-idx="' + idx + '"' + (idx === 0 ? ' disabled' : '') + '>↑</button>'
                        + '<button type="button" class="wsb-icon-btn" data-stat-act="down" data-stat-idx="' + idx + '"' + (idx === statItems.length - 1 ? ' disabled' : '') + '>↓</button>'
                        + '<button type="button" class="wsb-icon-btn is-danger" data-stat-act="del" data-stat-idx="' + idx + '">×</button>'
                        + '</div>'
                        + '</div>';
                }).join('');

                body += '<div class="wsb-section">'
                    + '<h4 class="wsb-section-title">统计指标项（最多 12 项）</h4>'
                    + '<div class="wsb-stats-items">' + (itemsHtml || '<div class="wsb-gallery-empty">暂无指标项，请点击下方添加。</div>') + '</div>'
                    + '<div style="margin-top:10px"><button type="button" class="wi-btn wi-btn-s" id="wsbAddStatItemBtn">+ 添加统计指标</button></div>'
                    + '</div>';
            }

            body += '</div>';
            inspectorEl.innerHTML = head + body;
        }

        function renderAll() {
            renderList();
            renderInspector();
        }

        /* ---------- 左栏事件委托（点击选择、开关、排序、复制、删除、拖拽） ---------- */
        if (listEl) {
            listEl.addEventListener('click', function (e) {
                if (e.target.closest('[data-no-select]')) {
                    return;
                }
                var actBtn = e.target.closest('[data-act]');
                if (actBtn) {
                    e.stopPropagation();
                    var act = actBtn.getAttribute('data-act');
                    var id = actBtn.getAttribute('data-id');
                    var found = findBlock(id);
                    if (!found) {
                        return;
                    }
                    var idx = found.index;
                    if (act === 'up' && idx > 0) {
                        var tmpU = state.blocks[idx - 1];
                        state.blocks[idx - 1] = state.blocks[idx];
                        state.blocks[idx] = tmpU;
                        setDirty(true);
                        renderList();
                    } else if (act === 'down' && idx < state.blocks.length - 1) {
                        var tmpD = state.blocks[idx + 1];
                        state.blocks[idx + 1] = state.blocks[idx];
                        state.blocks[idx] = tmpD;
                        setDirty(true);
                        renderList();
                    } else if (act === 'dup') {
                        if (state.blocks.length >= 40) {
                            showToast('最多允许配置 40 个主页组件', 'err');
                            return;
                        }
                        var copy = deepClone(found.block);
                        copy.id = generateId(copy.type);
                        state.blocks.splice(idx + 1, 0, copy);
                        state.selectedId = copy.id;
                        setDirty(true);
                        renderAll();
                    } else if (act === 'del') {
                        var meta = BLOCK_META[found.block.type] || { label: found.block.type };
                        if (!window.confirm('确认移除「' + meta.label + '」组件？')) {
                            return;
                        }
                        state.blocks.splice(idx, 1);
                        if (state.selectedId === id) {
                            state.selectedId = state.blocks[idx] ? state.blocks[idx].id : (state.blocks[idx - 1] ? state.blocks[idx - 1].id : null);
                        }
                        setDirty(true);
                        renderAll();
                    }
                    return;
                }

                var card = e.target.closest('.wsb-block-card');
                if (card) {
                    var cid = card.getAttribute('data-id');
                    if (cid && cid !== state.selectedId) {
                        state.selectedId = cid;
                        renderAll();
                    }
                }
            });

            listEl.addEventListener('change', function (e) {
                var toggle = e.target.closest('.wsb-block-toggle');
                if (!toggle) {
                    return;
                }
                var id = toggle.getAttribute('data-id');
                var found = findBlock(id);
                if (!found) {
                    return;
                }
                found.block.enabled = !!toggle.checked;
                setDirty(true);
                renderList();
                if (state.selectedId === id) {
                    renderInspector();
                }
            });

            // 拖拽排序
            var dragId = null;
            listEl.addEventListener('dragstart', function (e) {
                var card = e.target.closest('.wsb-block-card');
                if (!card) {
                    return;
                }
                dragId = card.getAttribute('data-id');
                card.classList.add('is-dragging');
                if (e.dataTransfer) {
                    e.dataTransfer.effectAllowed = 'move';
                    e.dataTransfer.setData('text/plain', dragId);
                }
            });

            listEl.addEventListener('dragover', function (e) {
                e.preventDefault();
                var card = e.target.closest('.wsb-block-card');
                listEl.querySelectorAll('.wsb-block-card').forEach(function (el) {
                    el.classList.remove('is-drop-before', 'is-drop-after');
                });
                if (!card || card.getAttribute('data-id') === dragId) {
                    return;
                }
                var rect = card.getBoundingClientRect();
                var after = (e.clientY - rect.top) > (rect.height / 2);
                card.classList.add(after ? 'is-drop-after' : 'is-drop-before');
            });

            listEl.addEventListener('drop', function (e) {
                e.preventDefault();
                var card = e.target.closest('.wsb-block-card');
                if (!card || !dragId) {
                    return;
                }
                var targetId = card.getAttribute('data-id');
                if (!targetId || targetId === dragId) {
                    return;
                }
                var from = findBlock(dragId);
                var to = findBlock(targetId);
                if (!from || !to) {
                    return;
                }
                var rect = card.getBoundingClientRect();
                var after = (e.clientY - rect.top) > (rect.height / 2);
                var moved = state.blocks.splice(from.index, 1)[0];
                var newTo = findBlock(targetId);
                var insertAt = newTo ? (newTo.index + (after ? 1 : 0)) : state.blocks.length;
                state.blocks.splice(insertAt, 0, moved);
                setDirty(true);
                renderList();
            });

            listEl.addEventListener('dragend', function () {
                dragId = null;
                listEl.querySelectorAll('.wsb-block-card').forEach(function (el) {
                    el.classList.remove('is-dragging', 'is-drop-before', 'is-drop-after');
                });
            });
        }

        /* ---------- 添加组件面板 ---------- */
        if (paletteToggle && paletteGrid) {
            paletteToggle.addEventListener('click', function () {
                paletteGrid.hidden = !paletteGrid.hidden;
            });
            paletteGrid.addEventListener('click', function (e) {
                var btn = e.target.closest('[data-add-type]');
                if (!btn) {
                    return;
                }
                if (state.blocks.length >= 40) {
                    showToast('最多允许配置 40 个主页组件', 'err');
                    return;
                }
                var type = btn.getAttribute('data-add-type');
                var defaults = (cfg.blockDefaults && cfg.blockDefaults[type]) ? deepClone(cfg.blockDefaults[type]) : {};
                var newBlock = {
                    id: generateId(type),
                    type: type,
                    enabled: true,
                    config: defaults
                };
                state.blocks.push(newBlock);
                state.selectedId = newBlock.id;
                paletteGrid.hidden = true;
                setDirty(true);
                renderAll();
                showToast('已添加组件：' + (BLOCK_META[type] ? BLOCK_META[type].label : type), 'info');
            });
        }

        /* ---------- 右栏检查器事件委托 ---------- */
        var hiddenFileInput = document.createElement('input');
        hiddenFileInput.type = 'file';
        hiddenFileInput.accept = 'image/*';
        hiddenFileInput.style.display = 'none';
        document.body.appendChild(hiddenFileInput);
        var uploadTargetBind = null;

        hiddenFileInput.addEventListener('change', function () {
            var file = hiddenFileInput.files && hiddenFileInput.files[0];
            hiddenFileInput.value = '';
            if (!file || !uploadTargetBind) {
                return;
            }
            var bindPath = uploadTargetBind;
            uploadTargetBind = null;
            showToast('正在上传图片…', 'info');
            uploadSingleImage(cfg.uploadUrl, file).then(function (res) {
                if (!res || !res.ok || !res.url) {
                    showToast((res && res.message) || '图片上传失败', 'err');
                    return;
                }
                var found = findBlock(state.selectedId);
                if (!found) {
                    return;
                }
                found.block.config[bindPath] = res.url;
                setDirty(true);
                renderAll();
                showToast('图片上传成功', 'ok');
            }).catch(function () {
                showToast('网络异常，图片上传失败', 'err');
            });
        });

        function applyFieldChange(el) {
            var found = state.selectedId ? findBlock(state.selectedId) : null;
            if (!found) {
                return;
            }
            var block = found.block;

            if (el.hasAttribute('data-block-enabled')) {
                block.enabled = !!el.checked;
                setDirty(true);
                renderAll();
                return;
            }

            // stats items 行内字段
            var statField = el.getAttribute('data-stat-field');
            if (statField) {
                var row = el.closest('[data-stat-idx]');
                var sIdx = row ? parseInt(row.getAttribute('data-stat-idx'), 10) : -1;
                if (sIdx >= 0 && Array.isArray(block.config.items) && block.config.items[sIdx]) {
                    if (statField === 'enabled') {
                        block.config.items[sIdx].enabled = !!el.checked;
                    } else {
                        block.config.items[sIdx][statField] = el.value;
                    }
                    setDirty(true);
                    renderList();
                    if (statField === 'type') {
                        renderInspector();
                    }
                }
                return;
            }

            var path = el.getAttribute('data-bind');
            if (!path) {
                return;
            }
            var type = el.getAttribute('data-type') || 'string';
            var val;
            if (type === 'bool') {
                val = !!el.checked;
            } else if (type === 'int') {
                val = parseInt(el.value, 10);
                if (isNaN(val)) {
                    val = 0;
                }
            } else {
                val = el.value;
            }
            block.config[path] = val;
            setDirty(true);

            // 同步滑块实时读数
            if (el.type === 'range') {
                var readout = inspectorEl.querySelector('[data-range-val="' + path + '"]');
                if (readout) {
                    var unit = path === 'height' || path === 'card_height' ? 'px' : '%';
                    readout.textContent = val + unit;
                }
            }

            // 同步图片实时预览
            var mediaWrap = el.closest('[data-media-wrap]');
            if (mediaWrap) {
                var preview = mediaWrap.querySelector('.wsb-media-preview');
                if (preview) {
                    var img = preview.querySelector('img');
                    if (val) {
                        if (img) img.src = val;
                        preview.hidden = false;
                    } else {
                        preview.hidden = true;
                    }
                }
            }

            renderList();
            if (el.getAttribute('data-rerender') === '1') {
                renderInspector();
            }
        }

        if (inspectorEl) {
            inspectorEl.addEventListener('input', function (e) {
                if (e.target.id === 'wsbHotTagInput') {
                    return;
                }
                if (e.target.type === 'checkbox' || e.target.tagName === 'SELECT') {
                    return;
                }
                applyFieldChange(e.target);
            });

            inspectorEl.addEventListener('change', function (e) {
                if (e.target.id === 'wsbHotTagInput') {
                    return;
                }
                applyFieldChange(e.target);
            });

            inspectorEl.addEventListener('keydown', function (e) {
                if (e.target.id === 'wsbHotTagInput' && e.key === 'Enter') {
                    e.preventDefault();
                    addHotTagFromInput();
                }
            });

            inspectorEl.addEventListener('click', function (e) {
                var found = state.selectedId ? findBlock(state.selectedId) : null;
                if (!found) {
                    return;
                }
                var block = found.block;

                // 图片上传触发
                var upBtn = e.target.closest('.wsb-upload-trigger');
                if (upBtn) {
                    uploadTargetBind = upBtn.getAttribute('data-target-bind');
                    hiddenFileInput.click();
                    return;
                }

                // 清空图片
                var clearBtn = e.target.closest('.wsb-clear-media');
                if (clearBtn) {
                    var targetPath = clearBtn.getAttribute('data-target-bind');
                    block.config[targetPath] = '';
                    setDirty(true);
                    renderAll();
                    return;
                }

                // 添加热词按钮
                if (e.target.id === 'wsbAddHotTagBtn') {
                    addHotTagFromInput();
                    return;
                }

                // 删除热词
                var delTagBtn = e.target.closest('[data-del-hottag]');
                if (delTagBtn) {
                    var tIdx = parseInt(delTagBtn.getAttribute('data-del-hottag'), 10);
                    if (Array.isArray(block.config.hot_tags) && tIdx >= 0) {
                        block.config.hot_tags.splice(tIdx, 1);
                        setDirty(true);
                        renderInspector();
                    }
                    return;
                }

                // 快速点击站点分类/标签作为热词
                var quickTagBtn = e.target.closest('[data-quick-hottag]');
                if (quickTagBtn) {
                    var word = quickTagBtn.getAttribute('data-quick-hottag');
                    if (!Array.isArray(block.config.hot_tags)) {
                        block.config.hot_tags = [];
                    }
                    var pos = block.config.hot_tags.indexOf(word);
                    if (pos !== -1) {
                        block.config.hot_tags.splice(pos, 1);
                    } else if (block.config.hot_tags.length < 24) {
                        block.config.hot_tags.push(word);
                    }
                    setDirty(true);
                    renderInspector();
                    return;
                }

                // 多选芯片组（分类 slug / 优惠码 ID）
                var chipBtn = e.target.closest('[data-chip-val]');
                if (chipBtn) {
                    var wrap = chipBtn.closest('[data-multi-chips]');
                    if (wrap) {
                        var bindPath = wrap.getAttribute('data-multi-chips');
                        var chipType = wrap.getAttribute('data-chip-type') || 'string';
                        var rawVal = chipBtn.getAttribute('data-chip-val');
                        var val = chipType === 'int' ? parseInt(rawVal, 10) : rawVal;
                        if (!Array.isArray(block.config[bindPath])) {
                            block.config[bindPath] = [];
                        }
                        var arr = block.config[bindPath];
                        var idx = arr.indexOf(val);
                        if (idx !== -1) {
                            arr.splice(idx, 1);
                        } else {
                            arr.push(val);
                        }
                        setDirty(true);
                        renderAll();
                        return;
                    }
                }

                // 统计项增删/移动
                if (e.target.id === 'wsbAddStatItemBtn') {
                    if (!Array.isArray(block.config.items)) {
                        block.config.items = [];
                    }
                    if (block.config.items.length >= 12) {
                        showToast('最多支持 12 个统计指标', 'err');
                        return;
                    }
                    block.config.items.push({
                        type: 'custom',
                        label: '自定义指标',
                        value: '100',
                        suffix: '+',
                        enabled: true
                    });
                    setDirty(true);
                    renderAll();
                    return;
                }

                var statActBtn = e.target.closest('[data-stat-act]');
                if (statActBtn) {
                    var sAct = statActBtn.getAttribute('data-stat-act');
                    var sIdx = parseInt(statActBtn.getAttribute('data-stat-idx'), 10);
                    var items = block.config.items || [];
                    if (sIdx < 0 || sIdx >= items.length) {
                        return;
                    }
                    if (sAct === 'up' && sIdx > 0) {
                        var tmp = items[sIdx - 1];
                        items[sIdx - 1] = items[sIdx];
                        items[sIdx] = tmp;
                    } else if (sAct === 'down' && sIdx < items.length - 1) {
                        var tmp2 = items[sIdx + 1];
                        items[sIdx + 1] = items[sIdx];
                        items[sIdx] = tmp2;
                    } else if (sAct === 'del') {
                        items.splice(sIdx, 1);
                    }
                    setDirty(true);
                    renderAll();
                }
            });
        }

        function addHotTagFromInput() {
            var inp = document.getElementById('wsbHotTagInput');
            var found = state.selectedId ? findBlock(state.selectedId) : null;
            if (!inp || !found) {
                return;
            }
            var val = (inp.value || '').trim();
            if (!val) {
                return;
            }
            if (!Array.isArray(found.block.config.hot_tags)) {
                found.block.config.hot_tags = [];
            }
            if (found.block.config.hot_tags.indexOf(val) === -1 && found.block.config.hot_tags.length < 24) {
                found.block.config.hot_tags.push(val);
                setDirty(true);
                renderInspector();
            } else {
                inp.value = '';
            }
        }

        /* ---------- 保存 & 重置 ---------- */
        function saveLayout() {
            if (state.saving) {
                return;
            }
            state.saving = true;
            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.textContent = '正在保存…';
            }
            var fd = new FormData();
            fd.append('layout_json', JSON.stringify(state.blocks));
            fetch(cfg.saveUrl, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                credentials: 'same-origin',
                body: fd
            }).then(function (res) {
                return res.json();
            }).then(function (data) {
                if (data && data.ok) {
                    if (Array.isArray(data.blocks)) {
                        state.blocks = data.blocks;
                        if (state.selectedId && !findBlock(state.selectedId)) {
                            state.selectedId = state.blocks[0] ? state.blocks[0].id : null;
                        }
                    }
                    setDirty(false);
                    renderAll();
                    showToast(data.message || '主页布局已保存并发布', 'ok');
                } else {
                    showToast((data && data.message) || '保存失败，请重试', 'err');
                }
            }).catch(function () {
                showToast('网络请求失败，请检查登录状态后重试', 'err');
            }).finally(function () {
                state.saving = false;
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.textContent = '保存并发布主页';
                }
            });
        }

        if (saveBtn) {
            saveBtn.addEventListener('click', saveLayout);
        }

        if (resetBtn) {
            resetBtn.addEventListener('click', function () {
                if (!window.confirm('确认恢复默认 7 组件主页布局？当前自定义编排将被覆盖。')) {
                    return;
                }
                resetBtn.disabled = true;
                fetch(cfg.resetUrl, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    },
                    credentials: 'same-origin'
                }).then(function (res) {
                    return res.json();
                }).then(function (data) {
                    if (data && data.ok && Array.isArray(data.blocks)) {
                        state.blocks = data.blocks;
                        state.selectedId = state.blocks[0] ? state.blocks[0].id : null;
                        setDirty(false);
                        renderAll();
                        showToast(data.message || '已恢复默认主页布局', 'ok');
                    } else {
                        showToast((data && data.message) || '恢复失败', 'err');
                    }
                }).catch(function () {
                    showToast('网络异常，恢复失败', 'err');
                }).finally(function () {
                    resetBtn.disabled = false;
                });
            });
        }

        // Ctrl/Cmd + S 快捷保存
        document.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
                e.preventDefault();
                saveLayout();
            }
        });

        window.addEventListener('beforeunload', function (e) {
            if (state.dirty) {
                e.preventDefault();
                e.returnValue = '';
            }
        });

        renderAll();
    }

    /* =========================================================================
     * 2. 站点视觉设置交互（panels/settings.php：随机缩略图画廊 / 单图上传 / 版权占位符）
     * ========================================================================= */
    function initSettingsEnhancements() {
        var cfg = window.WiSettingsConfig;
        if (!cfg) {
            return;
        }

        // (a) 随机缩略图多图上传画廊
        var galleryRoot = document.getElementById('wsbRandomThumbsGallery');
        if (galleryRoot) {
            var hiddenInput = document.getElementById('wsbRandomThumbsJson');
            var gridEl = document.getElementById('wsbRandomThumbsGrid');
            var uploadBtn = document.getElementById('wsbRandomThumbsUploadBtn');
            var fileInput = document.getElementById('wsbRandomThumbsFile');
            var urlInput = document.getElementById('wsbRandomThumbsUrlInput');
            var addUrlBtn = document.getElementById('wsbRandomThumbsAddUrlBtn');
            var clearBtn = document.getElementById('wsbRandomThumbsClearBtn');

            var thumbs = [];
            try {
                var parsed = JSON.parse((hiddenInput && hiddenInput.value) || '[]');
                if (Array.isArray(parsed)) {
                    thumbs = parsed;
                }
            } catch (err) {
                thumbs = [];
            }

            function syncAndRenderGallery() {
                if (hiddenInput) {
                    hiddenInput.value = JSON.stringify(thumbs);
                }
                if (!gridEl) {
                    return;
                }
                if (thumbs.length === 0) {
                    gridEl.innerHTML = '<div class="wsb-gallery-empty">暂未设置随机缩略图（将使用主题默认封面图）。建议上传 5~10 张统一风格配图。</div>';
                    return;
                }
                gridEl.innerHTML = thumbs.map(function (url, idx) {
                    return '<div class="wsb-gallery-item">'
                        + '<img src="' + escHtml(url) + '" alt="随机缩略图 ' + (idx + 1) + '" loading="lazy">'
                        + '<div class="wsb-gallery-item-actions">'
                        + '<button type="button" class="wsb-gallery-del" data-del-thumb="' + idx + '" title="移除">×</button>'
                        + '</div>'
                        + '</div>';
                }).join('');
            }

            if (gridEl) {
                gridEl.addEventListener('click', function (e) {
                    var del = e.target.closest('[data-del-thumb]');
                    if (!del) {
                        return;
                    }
                    var idx = parseInt(del.getAttribute('data-del-thumb'), 10);
                    if (idx >= 0 && idx < thumbs.length) {
                        thumbs.splice(idx, 1);
                        syncAndRenderGallery();
                    }
                });
            }

            if (uploadBtn && fileInput) {
                uploadBtn.addEventListener('click', function () {
                    fileInput.click();
                });
                fileInput.addEventListener('change', function () {
                    var files = Array.prototype.slice.call(fileInput.files || []);
                    fileInput.value = '';
                    if (files.length === 0) {
                        return;
                    }
                    uploadBtn.disabled = true;
                    var done = 0;
                    var added = 0;
                    var seq = Promise.resolve();
                    files.forEach(function (file) {
                        seq = seq.then(function () {
                            showToast('正在上传 (' + (done + 1) + '/' + files.length + ')…', 'info');
                            return uploadSingleImage(cfg.uploadUrl, file).then(function (res) {
                                done++;
                                if (res && res.ok && res.url && thumbs.indexOf(res.url) === -1 && thumbs.length < 60) {
                                    thumbs.push(res.url);
                                    added++;
                                    syncAndRenderGallery();
                                } else if (res && !res.ok) {
                                    showToast(res.message || '部分图片上传失败', 'err');
                                }
                            });
                        });
                    });
                    seq.finally(function () {
                        uploadBtn.disabled = false;
                        if (added > 0) {
                            showToast('成功上传 ' + added + ' 张图片，记得点击下方「保存设置」生效', 'ok');
                        }
                    });
                });
            }

            if (addUrlBtn && urlInput) {
                addUrlBtn.addEventListener('click', function () {
                    var u = (urlInput.value || '').trim();
                    if (!u) {
                        return;
                    }
                    if (!/^(https?:\/\/|\/)/i.test(u)) {
                        showToast('请输入以 https://、http:// 或 / 开头的图片地址', 'err');
                        return;
                    }
                    if (thumbs.indexOf(u) === -1 && thumbs.length < 60) {
                        thumbs.push(u);
                        syncAndRenderGallery();
                    }
                    urlInput.value = '';
                });
            }

            if (clearBtn) {
                clearBtn.addEventListener('click', function () {
                    if (thumbs.length === 0) {
                        return;
                    }
                    if (!window.confirm('确认清空全部随机缩略图？')) {
                        return;
                    }
                    thumbs = [];
                    syncAndRenderGallery();
                });
            }

            syncAndRenderGallery();
        }

        // (b) 视频播放器 Logo 单图上传
        var logoUploadBtn = document.getElementById('wsbVideoLogoUploadBtn');
        var logoFileInput = document.getElementById('wsbVideoLogoFile');
        var logoInput = document.getElementById('wsbVideoLogoInput');
        var logoClearBtn = document.getElementById('wsbVideoLogoClearBtn');
        var logoPreview = document.getElementById('wsbVideoLogoPreview');

        function syncLogoPreview() {
            if (!logoPreview || !logoInput) {
                return;
            }
            var val = (logoInput.value || '').trim();
            var img = logoPreview.querySelector('img');
            if (val) {
                if (img) img.src = val;
                logoPreview.hidden = false;
            } else {
                logoPreview.hidden = true;
            }
        }

        if (logoInput) {
            logoInput.addEventListener('input', syncLogoPreview);
        }
        if (logoClearBtn && logoInput) {
            logoClearBtn.addEventListener('click', function () {
                logoInput.value = '';
                syncLogoPreview();
            });
        }
        if (logoUploadBtn && logoFileInput && logoInput) {
            logoUploadBtn.addEventListener('click', function () {
                logoFileInput.click();
            });
            logoFileInput.addEventListener('change', function () {
                var file = logoFileInput.files && logoFileInput.files[0];
                logoFileInput.value = '';
                if (!file) {
                    return;
                }
                logoUploadBtn.disabled = true;
                showToast('正在上传 Logo…', 'info');
                uploadSingleImage(cfg.uploadUrl, file).then(function (res) {
                    if (res && res.ok && res.url) {
                        logoInput.value = res.url;
                        syncLogoPreview();
                        showToast('Logo 上传成功', 'ok');
                    } else {
                        showToast((res && res.message) || '上传失败', 'err');
                    }
                }).catch(function () {
                    showToast('网络异常，上传失败', 'err');
                }).finally(function () {
                    logoUploadBtn.disabled = false;
                });
            });
        }

        // (c) 版权模板占位符快捷插入
        var copyrightTa = document.getElementById('wsbCopyrightText');
        if (copyrightTa) {
            document.querySelectorAll('[data-insert-token]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var token = btn.getAttribute('data-insert-token') || '';
                    var start = copyrightTa.selectionStart || 0;
                    var end = copyrightTa.selectionEnd || 0;
                    var val = copyrightTa.value;
                    copyrightTa.value = val.slice(0, start) + token + val.slice(end);
                    copyrightTa.focus();
                    copyrightTa.selectionStart = copyrightTa.selectionEnd = start + token.length;
                });
            });
        }

        // (d) 同步所有 iOS 开关的「启用/禁用」文本
        document.querySelectorAll('.wsb-switch input[type="checkbox"]').forEach(function (box) {
            var stateEl = box.parentNode && box.parentNode.querySelector('.wsb-switch-state');
            if (!stateEl) {
                return;
            }
            var syncText = function () {
                stateEl.textContent = box.checked ? '启用' : '禁用';
            };
            box.addEventListener('change', syncText);
            syncText();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            initHomepageStudio();
            initSettingsEnhancements();
        });
    } else {
        initHomepageStudio();
        initSettingsEnhancements();
    }
})();

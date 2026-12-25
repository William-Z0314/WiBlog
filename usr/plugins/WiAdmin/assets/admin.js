(function () {
    'use strict';

    // 危险操作二次确认（链接与按钮通用）
    document.addEventListener('click', function (event) {
        var el = event.target.closest('[data-confirm]');
        if (!el) {
            return;
        }
        if (!window.confirm(el.getAttribute('data-confirm') || '确认执行此操作？')) {
            event.preventDefault();
            event.stopPropagation();
        }
    });

    // 用户管理全选
    document.querySelectorAll('.wi-check-all').forEach(function (master) {
        var scope = master.closest('form') || master.closest('table');
        if (!scope) {
            return;
        }
        master.addEventListener('change', function () {
            scope.querySelectorAll('input[type="checkbox"][name="uid[]"]').forEach(function (box) {
                box.checked = master.checked;
            });
        });
    });

    // 兼容旧版菜单类型联动（如有表单使用）
    document.querySelectorAll('.wi-menu-type').forEach(function (typeSelect) {
        var form = typeSelect.closest('form');
        if (!form) {
            return;
        }
        var targetRow = form.querySelector('.wi-menu-target-row');
        var urlRow = form.querySelector('.wi-menu-url-row');
        var targetSelect = form.querySelector('.wi-menu-target');
        var sync = function () {
            var type = typeSelect.value;
            if (targetRow) {
                targetRow.style.display = (type === 'category' || type === 'page' || type === 'post') ? '' : 'none';
            }
            if (urlRow) {
                urlRow.style.display = type === 'custom' ? '' : 'none';
            }
            if (targetSelect) {
                targetSelect.querySelectorAll('option[data-type]').forEach(function (option) {
                    var show = option.getAttribute('data-type') === type;
                    option.hidden = !show;
                    option.disabled = !show;
                });
                var current = targetSelect.options[targetSelect.selectedIndex];
                if (current && current.disabled) {
                    targetSelect.value = '0';
                }
            }
        };
        typeSelect.addEventListener('change', sync);
        sync();
    });

    /* -----------------------------------------------------------------
     * WordPress 风格 3 级可视化菜单编排器（panels/menus.php）
     * ----------------------------------------------------------------- */
    function initMenuBuilder() {
        var builder = document.getElementById('wiMenuBuilder');
        if (!builder) {
            return;
        }

        // 左栏实时筛选
        builder.querySelectorAll('.wi-mb-filter').forEach(function (input) {
            var listId = input.getAttribute('data-filter-list');
            var list = listId ? document.getElementById(listId) : null;
            if (!list) {
                return;
            }
            input.addEventListener('input', function () {
                var kw = (input.value || '').trim().toLowerCase();
                list.querySelectorAll('.wi-mb-check-item').forEach(function (row) {
                    var hay = (row.getAttribute('data-search') || row.textContent || '').toLowerCase();
                    row.style.display = (!kw || hay.indexOf(kw) !== -1) ? '' : 'none';
                });
            });
        });

        // 左栏全选
        builder.querySelectorAll('.wi-mb-select-all').forEach(function (master) {
            var targetId = master.getAttribute('data-target');
            var list = targetId ? document.getElementById(targetId) : null;
            if (!list) {
                return;
            }
            master.addEventListener('change', function () {
                list.querySelectorAll('.wi-mb-check-item').forEach(function (row) {
                    if (row.style.display === 'none') {
                        return;
                    }
                    var box = row.querySelector('input[type="checkbox"]');
                    if (box) {
                        box.checked = master.checked;
                    }
                });
            });
        });

        var tree = document.getElementById('wiMenuTree');
        var form = document.getElementById('wiMenuStructureForm');
        var structInput = document.getElementById('wiMenuStructureInput');
        var saveTopBtn = document.getElementById('wiMenuSaveTop');
        var dirtyTip = document.getElementById('wiMenuDirtyTip');
        var iconLibEl = document.getElementById('wiMenuIconLib');
        var iconLib = [];
        var iconMap = {};

        if (iconLibEl) {
            try {
                iconLib = JSON.parse(iconLibEl.textContent || '[]');
                iconLib.forEach(function (ic) {
                    iconMap[ic.name] = ic;
                });
            } catch (e) {
                iconLib = [];
            }
        }

        if (!tree || !form || !structInput) {
            return;
        }

        function getItems() {
            return Array.prototype.slice.call(tree.children).filter(function (el) {
                return el.classList && el.classList.contains('wi-mb-item');
            });
        }

        var maxDepth = parseInt(builder.getAttribute('data-max-depth') || '2', 10);
        if (isNaN(maxDepth) || maxDepth < 0) {
            maxDepth = 2;
        }
        if (maxDepth > 2) {
            maxDepth = 2;
        }

        function getDepth(el) {
            return Math.max(0, Math.min(maxDepth, parseInt(el.getAttribute('data-depth') || '0', 10) || 0));
        }

        function setDepth(el, depth) {
            var d = Math.max(0, Math.min(maxDepth, depth));
            el.setAttribute('data-depth', String(d));
            el.style.setProperty('--depth', String(d));
            var tag = el.querySelector('.wi-mb-depth-tag');
            if (tag) {
                tag.textContent = (d + 1) + '级';
            }
        }

        // 获取节点及其连续子孙块（类似 WordPress 菜单拖拽子树整体移动）
        function getSubtree(el) {
            var items = getItems();
            var idx = items.indexOf(el);
            if (idx < 0) {
                return [el];
            }
            var baseDepth = getDepth(el);
            var block = [el];
            for (var i = idx + 1; i < items.length; i++) {
                if (getDepth(items[i]) > baseDepth) {
                    block.push(items[i]);
                } else {
                    break;
                }
            }
            return block;
        }

        function markDirty() {
            if (dirtyTip) {
                dirtyTip.hidden = false;
            }
        }

        // 规范化整棵树深度：首项必须 0 级；任意项深度最多比上一项多 1 且 <= 2
        function normalizeTree() {
            var items = getItems();
            var prevDepth = -1;
            items.forEach(function (item, idx) {
                var d = getDepth(item);
                if (idx === 0) {
                    d = 0;
                } else if (d > prevDepth + 1) {
                    d = prevDepth + 1;
                }
                if (d > maxDepth) {
                    d = maxDepth;
                }
                setDepth(item, d);
                prevDepth = d;
            });

            // 同步按钮可用态
            items.forEach(function (item, idx) {
                var d = getDepth(item);
                var sub = getSubtree(item);
                var maxSubDepth = d;
                sub.forEach(function (node) {
                    maxSubDepth = Math.max(maxSubDepth, getDepth(node));
                });
                var prevItem = idx > 0 ? items[idx - 1] : null;
                var canIndent = maxDepth > 0 && !!prevItem && (d <= getDepth(prevItem)) && (maxSubDepth < maxDepth);
                var canOutdent = d > 0;

                var upBtn = item.querySelector('[data-mb-act="up"]');
                var downBtn = item.querySelector('[data-mb-act="down"]');
                var outBtn = item.querySelector('[data-mb-act="outdent"]');
                var inBtn = item.querySelector('[data-mb-act="indent"]');
                if (upBtn) {
                    upBtn.disabled = idx === 0;
                }
                if (downBtn) {
                    downBtn.disabled = (idx + sub.length) >= items.length;
                }
                if (outBtn) {
                    outBtn.disabled = !canOutdent;
                }
                if (inBtn) {
                    inBtn.disabled = !canIndent;
                }
            });
        }

        function createSvgIcon(body) {
            var svgNS = 'http://www.w3.org/2000/svg';
            var svg = document.createElementNS(svgNS, 'svg');
            svg.setAttribute('class', 'wi-mb-svg');
            svg.setAttribute('viewBox', '0 0 24 24');
            svg.setAttribute('width', '15');
            svg.setAttribute('height', '15');
            svg.setAttribute('fill', 'none');
            svg.setAttribute('stroke', 'currentColor');
            svg.setAttribute('stroke-width', '1.8');
            svg.setAttribute('stroke-linecap', 'round');
            svg.setAttribute('stroke-linejoin', 'round');
            svg.setAttribute('aria-hidden', 'true');
            // iconLibrary 来自服务端受控硬编码路径
            svg.innerHTML = body;
            return svg;
        }

        function updateIconPreview(item, val) {
            var box = item.querySelector('.wi-mb-icon-preview');
            if (!box) {
                return;
            }
            while (box.firstChild) {
                box.removeChild(box.firstChild);
            }
            var trimmed = (val || '').trim();
            if (!trimmed) {
                return;
            }
            if (trimmed.toLowerCase().indexOf('svg:') === 0) {
                var name = trimmed.slice(4).trim().toLowerCase();
                if (iconMap[name]) {
                    box.appendChild(createSvgIcon(iconMap[name].body));
                }
                return;
            }
            var span = document.createElement('span');
            span.className = 'wi-mb-emoji';
            span.textContent = trimmed;
            box.appendChild(span);
        }

        function updateBadgePreview(item) {
            var preview = item.querySelector('.wi-mb-badge-preview');
            if (!preview) {
                return;
            }
            var badgeEl = item.querySelector('[data-field="badge"]');
            var colorEl = item.querySelector('[data-field="badge_color"]');
            var text = badgeEl ? badgeEl.value.trim() : '';
            var color = colorEl ? colorEl.value.trim() : '';
            preview.className = 'wi-mb-badge-preview';
            preview.removeAttribute('style');
            if (!text) {
                preview.textContent = '';
                preview.hidden = true;
                return;
            }
            preview.textContent = text;
            preview.hidden = false;
            var presets = ['primary', 'danger', 'success', 'warning', 'info'];
            if (presets.indexOf(color) !== -1) {
                preview.classList.add('is-' + color);
            } else if (/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/.test(color)) {
                preview.style.background = color;
                preview.style.color = '#fff';
            }
        }

        function renderPicker(pickerEl, currentVal) {
            while (pickerEl.firstChild) {
                pickerEl.removeChild(pickerEl.firstChild);
            }
            var cur = (currentVal || '').trim().toLowerCase();
            var filterInput = document.createElement('input');
            filterInput.type = 'search';
            filterInput.className = 'wi-mb-picker-search';
            filterInput.placeholder = '输入名称快速筛选图标…';
            pickerEl.appendChild(filterInput);

            var grid = document.createElement('div');
            grid.className = 'wi-mb-picker-grid';
            iconLib.forEach(function (ic) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'wi-mb-picker-item' + (cur === ('svg:' + ic.name) ? ' is-selected' : '');
                btn.setAttribute('data-pick-icon', 'svg:' + ic.name);
                btn.setAttribute('data-search', (ic.name + ' ' + ic.label).toLowerCase());
                btn.appendChild(createSvgIcon(ic.body));
                var label = document.createElement('span');
                label.textContent = ic.label;
                btn.appendChild(label);
                grid.appendChild(btn);
            });
            pickerEl.appendChild(grid);

            filterInput.addEventListener('input', function () {
                var kw = (filterInput.value || '').trim().toLowerCase();
                grid.querySelectorAll('.wi-mb-picker-item').forEach(function (b) {
                    var hay = b.getAttribute('data-search') || '';
                    b.style.display = (!kw || hay.indexOf(kw) !== -1) ? '' : 'none';
                });
            });
        }

        // 按钮交互（上移/下移/升级/降级/编辑展开/图标选择）
        tree.addEventListener('click', function (event) {
            var pickBtn = event.target.closest('[data-pick-icon]');
            if (pickBtn && tree.contains(pickBtn)) {
                var itemForPick = pickBtn.closest('.wi-mb-item');
                var iconVal = pickBtn.getAttribute('data-pick-icon') || '';
                var iconInput = itemForPick ? itemForPick.querySelector('[data-field="icon"]') : null;
                if (iconInput) {
                    iconInput.value = iconVal;
                    updateIconPreview(itemForPick, iconVal);
                    markDirty();
                }
                var picker = itemForPick ? itemForPick.querySelector('.wi-mb-picker') : null;
                if (picker) {
                    picker.hidden = true;
                }
                return;
            }

            var btn = event.target.closest('[data-mb-act]');
            if (!btn || !tree.contains(btn)) {
                return;
            }
            var item = btn.closest('.wi-mb-item');
            if (!item) {
                return;
            }
            var act = btn.getAttribute('data-mb-act');

            if (act === 'toggle') {
                var detail = item.querySelector('.wi-mb-detail');
                if (detail) {
                    var open = detail.hidden;
                    detail.hidden = !open;
                    btn.classList.toggle('is-open', open);
                    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                    btn.textContent = open ? '收起' : '编辑';
                }
                return;
            }

            if (act === 'picker') {
                var pickerBox = item.querySelector('.wi-mb-picker');
                var inputEl = item.querySelector('[data-field="icon"]');
                if (pickerBox) {
                    if (pickerBox.hidden) {
                        renderPicker(pickerBox, inputEl ? inputEl.value : '');
                        pickerBox.hidden = false;
                    } else {
                        pickerBox.hidden = true;
                    }
                }
                return;
            }

            if (act === 'clear-icon') {
                var clearInput = item.querySelector('[data-field="icon"]');
                if (clearInput) {
                    clearInput.value = '';
                    updateIconPreview(item, '');
                    markDirty();
                }
                return;
            }

            var items = getItems();
            var idx = items.indexOf(item);
            var sub = getSubtree(item);
            var d = getDepth(item);

            if (act === 'indent') {
                if (idx <= 0) {
                    return;
                }
                var prevD = getDepth(items[idx - 1]);
                var maxSubD = d;
                sub.forEach(function (n) {
                    maxSubD = Math.max(maxSubD, getDepth(n));
                });
                if (maxDepth > 0 && d <= prevD && maxSubD < maxDepth) {
                    sub.forEach(function (n) {
                        setDepth(n, getDepth(n) + 1);
                    });
                    normalizeTree();
                    markDirty();
                }
                return;
            }

            if (act === 'outdent') {
                if (d > 0) {
                    sub.forEach(function (n) {
                        setDepth(n, getDepth(n) - 1);
                    });
                    normalizeTree();
                    markDirty();
                }
                return;
            }

            if (act === 'up' && idx > 0) {
                // 找到上方同级或更浅的前一个块起点
                var targetIdx = idx - 1;
                while (targetIdx > 0 && getDepth(items[targetIdx]) > d) {
                    targetIdx--;
                }
                var refNode = items[targetIdx];
                sub.forEach(function (n) {
                    tree.insertBefore(n, refNode);
                });
                normalizeTree();
                markDirty();
                return;
            }

            if (act === 'down') {
                var afterIdx = idx + sub.length;
                if (afterIdx >= items.length) {
                    return;
                }
                var nextBlock = getSubtree(items[afterIdx]);
                var afterNext = nextBlock[nextBlock.length - 1].nextSibling;
                sub.forEach(function (n) {
                    tree.insertBefore(n, afterNext);
                });
                normalizeTree();
                markDirty();
            }
        });

        // 行内字段同步标题/图标/状态预览
        tree.addEventListener('input', function (event) {
            var field = event.target.getAttribute('data-field');
            if (!field) {
                return;
            }
            var item = event.target.closest('.wi-mb-item');
            if (!item) {
                return;
            }
            markDirty();
            if (field === 'title') {
                var titleEl = item.querySelector('.wi-mb-title-text');
                if (titleEl) {
                    titleEl.textContent = event.target.value.trim() || '（未命名）';
                }
            } else if (field === 'icon') {
                updateIconPreview(item, event.target.value);
            } else if (field === 'badge' || field === 'badge_color') {
                updateBadgePreview(item);
            }
        });

        tree.addEventListener('change', function (event) {
            var field = event.target.getAttribute('data-field');
            if (!field) {
                return;
            }
            var item = event.target.closest('.wi-mb-item');
            if (!item) {
                return;
            }
            markDirty();
            if (field === 'enabled') {
                item.classList.toggle('is-disabled', !event.target.checked);
            } else if (field === 'badge_color_preset') {
                var hexInput = item.querySelector('[data-field="badge_color"]');
                var val = event.target.value;
                if (hexInput) {
                    if (val === '__custom') {
                        hexInput.hidden = false;
                        if (!/^#/.test(hexInput.value)) {
                            hexInput.value = '#ef4444';
                        }
                        hexInput.focus();
                    } else {
                        hexInput.hidden = true;
                        hexInput.value = val;
                    }
                }
                updateBadgePreview(item);
            } else if (field === 'badge' || field === 'badge_color') {
                updateBadgePreview(item);
            }
        });

        // HTML5 拖拽排序（整体拖动子树）
        var dragItem = null;
        var dragBlock = [];

        function clearDropHints() {
            tree.querySelectorAll('.is-drop-before, .is-drop-after').forEach(function (el) {
                el.classList.remove('is-drop-before', 'is-drop-after');
            });
        }

        tree.addEventListener('dragstart', function (event) {
            var target = event.target.closest('.wi-mb-item');
            if (!target || event.target.closest('input, select, textarea, button, a')) {
                event.preventDefault();
                return;
            }
            dragItem = target;
            dragBlock = getSubtree(target);
            dragBlock.forEach(function (n) {
                n.classList.add('is-dragging');
            });
            if (event.dataTransfer) {
                event.dataTransfer.effectAllowed = 'move';
                try {
                    event.dataTransfer.setData('text/plain', target.getAttribute('data-id') || '');
                } catch (e) {}
            }
        });

        tree.addEventListener('dragover', function (event) {
            if (!dragItem) {
                return;
            }
            var over = event.target.closest('.wi-mb-item');
            if (!over || dragBlock.indexOf(over) !== -1) {
                return;
            }
            event.preventDefault();
            clearDropHints();
            var rect = over.getBoundingClientRect();
            var after = (event.clientY - rect.top) > rect.height / 2;
            over.classList.add(after ? 'is-drop-after' : 'is-drop-before');
        });

        tree.addEventListener('drop', function (event) {
            if (!dragItem) {
                return;
            }
            var over = event.target.closest('.wi-mb-item');
            clearDropHints();
            if (!over || dragBlock.indexOf(over) !== -1) {
                return;
            }
            event.preventDefault();
            var rect = over.getBoundingClientRect();
            var after = (event.clientY - rect.top) > rect.height / 2;
            var refNode = after ? over.nextSibling : over;
            dragBlock.forEach(function (n) {
                tree.insertBefore(n, refNode);
            });
            normalizeTree();
            markDirty();
        });

        tree.addEventListener('dragend', function () {
            clearDropHints();
            dragBlock.forEach(function (n) {
                n.classList.remove('is-dragging');
            });
            dragItem = null;
            dragBlock = [];
        });

        // 序列化整棵树为 [{id, parent_id, sort, title, url, icon, target, visibility, enabled}]
        function serializeStructure() {
            normalizeTree();
            var items = getItems();
            var stack = []; // 按 depth 存放最近的父节点 ID
            var result = [];

            items.forEach(function (item, idx) {
                var id = parseInt(item.getAttribute('data-id') || '0', 10);
                var depth = getDepth(item);
                var parentId = depth > 0 && stack[depth - 1] ? stack[depth - 1] : 0;
                stack[depth] = id;
                stack.length = depth + 1;

                var titleEl = item.querySelector('[data-field="title"]');
                var urlEl = item.querySelector('[data-field="url"]');
                var iconEl = item.querySelector('[data-field="icon"]');
                var badgeEl = item.querySelector('[data-field="badge"]');
                var badgeColorEl = item.querySelector('[data-field="badge_color"]');
                var targetEl = item.querySelector('[data-field="target"]');
                var visEl = item.querySelector('[data-field="visibility"]');
                var enabledEl = item.querySelector('[data-field="enabled"]');

                var node = {
                    id: id,
                    parent_id: parentId,
                    sort: (idx + 1) * 10,
                    title: titleEl ? titleEl.value.trim() : '',
                    icon: iconEl ? iconEl.value.trim() : '',
                    badge: badgeEl ? badgeEl.value.trim() : '',
                    badge_color: badgeColorEl ? badgeColorEl.value.trim() : '',
                    target: targetEl ? targetEl.value : '_self',
                    visibility: visEl ? visEl.value : 'all',
                    enabled: enabledEl && enabledEl.checked ? 1 : 0
                };
                if (urlEl) {
                    node.url = urlEl.value.trim();
                }
                result.push(node);
            });

            return result;
        }

        form.addEventListener('submit', function () {
            structInput.value = JSON.stringify(serializeStructure());
        });

        if (saveTopBtn) {
            saveTopBtn.addEventListener('click', function () {
                structInput.value = JSON.stringify(serializeStructure());
                form.submit();
            });
        }

        normalizeTree();
    }

    initMenuBuilder();
})();

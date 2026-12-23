(function () {
    'use strict';

    function init() {
        var first = document.querySelector('[id^="typecho-option-item-heroImage-"]');
        if (!first) {
            return;
        }
        var form = first.closest('form');
        if (!form) {
            return;
        }

        var groups = [
            { id: 'home', title: '首页设置', fields: ['heroImage', 'heroTitle', 'heroDesc', 'heroKeywords', 'featuredCategory'] },
            { id: 'promo', title: '推广与优惠', fields: ['couponTitle', 'couponDesc', 'coupons'] },
            { id: 'footer', title: '页脚与站点', fields: ['startDate', 'footerText', 'icp'] }
        ];
        var fieldMap = {};
        groups.forEach(function (group) {
            group.fields.forEach(function (field) {
                fieldMap[field] = group.id;
            });
        });

        var panels = {};
        groups.forEach(function (group) {
            var panel = document.createElement('div');
            panel.className = 'wi-theme-panel';
            panel.setAttribute('data-panel', group.id);
            panel.setAttribute('role', 'tabpanel');
            panels[group.id] = panel;
        });

        Array.prototype.slice.call(form.querySelectorAll('.typecho-option')).forEach(function (el) {
            var match = (el.id || '').match(/^typecho-option-item-([a-zA-Z0-9_]+)-/);
            var name = match ? match[1] : '';
            if (!name || !fieldMap[name]) {
                return;
            }
            panels[fieldMap[name]].appendChild(el);
        });

        var submit = form.querySelector('button[type="submit"]');
        var submitWrap = submit ? submit.closest('.typecho-option') : null;
        var anchor = submitWrap && submitWrap.parentNode === form ? submitWrap : null;

        var nav = document.createElement('div');
        nav.className = 'wi-theme-tabs';
        nav.setAttribute('role', 'tablist');

        function activate(id) {
            Array.prototype.forEach.call(nav.querySelectorAll('.wi-theme-tab'), function (btn) {
                var on = btn.getAttribute('data-panel') === id;
                btn.classList.toggle('is-active', on);
                btn.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            groups.forEach(function (group) {
                panels[group.id].hidden = group.id !== id;
            });
        }

        groups.forEach(function (group, index) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'wi-theme-tab' + (index === 0 ? ' is-active' : '');
            btn.textContent = group.title;
            btn.setAttribute('role', 'tab');
            btn.setAttribute('data-panel', group.id);
            btn.setAttribute('aria-selected', index === 0 ? 'true' : 'false');
            btn.addEventListener('click', function () {
                activate(group.id);
            });
            nav.appendChild(btn);
        });

        if (anchor) {
            form.insertBefore(nav, anchor);
            groups.forEach(function (group) {
                form.insertBefore(panels[group.id], anchor);
            });
        } else {
            form.appendChild(nav);
            groups.forEach(function (group) {
                form.appendChild(panels[group.id]);
            });
        }

        activate(groups[0].id);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

(function () {
    'use strict';

    var popup = document.getElementById('wiPopup');
    if (!popup) {
        return;
    }

    var id = popup.getAttribute('data-popup-id') || '0';
    var frequency = popup.getAttribute('data-frequency') || 'day';
    var isPreview = popup.getAttribute('data-preview') === '1';
    var rawDelay = parseInt(popup.getAttribute('data-delay') || '0', 10);
    var delay = isPreview ? 0 : Math.max(0, isNaN(rawDelay) ? 0 : rawDelay);
    var key = 'wi_popup_' + id;
    var panel = popup.querySelector('.wi-popup-panel');
    var lastFocus = null;

    function today() {
        var d = new Date();
        return d.getFullYear() + '-' + (d.getMonth() + 1) + '-' + d.getDate();
    }

    function seen() {
        if (isPreview) {
            return false;
        }
        try {
            if (frequency === 'session') {
                return sessionStorage.getItem(key) === '1';
            }
            if (frequency === 'day') {
                return localStorage.getItem(key) === today();
            }
            if (frequency === 'once') {
                return localStorage.getItem(key) === '1';
            }
        } catch (e) {
            return false;
        }
        return false;
    }

    function mark() {
        if (isPreview) {
            return;
        }
        try {
            if (frequency === 'session') {
                sessionStorage.setItem(key, '1');
            } else if (frequency === 'day') {
                localStorage.setItem(key, today());
            } else if (frequency === 'once') {
                localStorage.setItem(key, '1');
            }
        } catch (e) {
            /* 忽略隐私模式下的存储异常 */
        }
    }

    function open() {
        if (seen()) {
            return;
        }
        lastFocus = document.activeElement;
        popup.hidden = false;
        document.body.classList.add('wi-popup-open');
        mark();
        if (panel && typeof panel.focus === 'function') {
            panel.focus({ preventScroll: true });
        }
    }

    function close() {
        if (popup.hidden) {
            return;
        }
        popup.hidden = true;
        document.body.classList.remove('wi-popup-open');
        if (lastFocus && typeof lastFocus.focus === 'function') {
            lastFocus.focus();
        }
    }

    popup.addEventListener('click', function (event) {
        if (event.target && typeof event.target.closest === 'function' && event.target.closest('[data-popup-close]')) {
            close();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (!popup.hidden && (event.key === 'Escape' || event.keyCode === 27)) {
            close();
        }
    });

    if (seen()) {
        return;
    }
    if (delay <= 0) {
        open();
    } else {
        window.setTimeout(open, delay);
    }
})();

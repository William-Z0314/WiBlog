/**
 * WiShop Frontend Interactions (wishop-front.js)
 * Zero external CDN · Native ES5/ES6 · Works on theme pages & standalone routes.
 * Handles:
 *  - Unified .js-pay-action checkout modal, order creation, 5s pay status polling (incl. USDT auto-check, stops on close)
 *  - Daily check-in (.js-ws-checkin)
 *  - CDK redemption form (.js-ws-cdk-form) & captcha refresh
 *  - Affiliate withdraw (.js-ws-withdraw)
 *  - Ticket create/delete (.js-ws-ticket-form, .js-ws-ticket-del)
 *  - Profile / email / password / avatar forms (.js-ws-ajax-form, .js-ws-avatar-input)
 *  - Favorite toggle (.js-ws-fav-remove)
 *  - One-click copy for download passwords, CDK codes, referral URLs, USDT addresses ([data-ws-copy], [data-pwd])
 *  - Mobile (<992px) DOM relocation of sidebar pay card to .post-content top/bottom ([data-resize])
 *  - Standalone dark mode toggle ([data-ws-theme-toggle])
 */
(function () {
  'use strict';

  var cfg = window.WiShopConfig || {};
  var pollTimer = null;
  var activeTradeNo = '';
  var modalEl = null;

  function getActionUrl(action) {
    var base = cfg.actionUrl || '/action/wishop';
    var sep = base.indexOf('?') === -1 ? '?' : '&';
    return base + sep + 'do=' + encodeURIComponent(action);
  }

  function getNonce() {
    if (cfg.nonce) {
      return String(cfg.nonce);
    }
    var meta = document.querySelector('meta[name="wishop-nonce"]');
    return meta ? String(meta.getAttribute('content') || '') : '';
  }

  /* ------------------------------------------------------------------------
   * Toast Notification
   * ------------------------------------------------------------------------ */
  function toast(msg, type) {
    if (!msg) return;
    var stack = document.getElementById('wsToastStack');
    if (!stack) {
      stack = document.createElement('div');
      stack.id = 'wsToastStack';
      stack.className = 'ws-toast-stack';
      stack.setAttribute('aria-live', 'polite');
      document.body.appendChild(stack);
    }
    var el = document.createElement('div');
    el.className = 'ws-toast' + (type ? ' is-' + type : '');
    el.textContent = String(msg);
    stack.appendChild(el);
    requestAnimationFrame(function () {
      el.classList.add('is-show');
    });
    setTimeout(function () {
      el.classList.remove('is-show');
      setTimeout(function () {
        if (el.parentNode) el.parentNode.removeChild(el);
      }, 220);
    }, 2600);
  }

  /* ------------------------------------------------------------------------
   * HTTP POST Helper (URL-encoded or FormData, sends CSRF _ & X-WiShop-Nonce)
   * ------------------------------------------------------------------------ */
  function postAction(action, payload) {
    var nonce = getNonce();
    var headers = {
      'X-Requested-With': 'XMLHttpRequest'
    };
    if (nonce) {
      headers['X-WiShop-Nonce'] = nonce;
    }

    var body;
    if (payload instanceof FormData) {
      if (nonce && !payload.has('_')) {
        payload.append('_', nonce);
      }
      body = payload;
    } else {
      headers['Content-Type'] = 'application/x-www-form-urlencoded; charset=UTF-8';
      var params = new URLSearchParams();
      if (payload && typeof payload === 'object') {
        Object.keys(payload).forEach(function (k) {
          if (payload[k] !== undefined && payload[k] !== null) {
            params.append(k, String(payload[k]));
          }
        });
      }
      if (nonce && !params.has('_')) {
        params.append('_', nonce);
      }
      body = params.toString();
    }

    var url = getActionUrl(action);
    if (nonce && url.indexOf('_=') === -1) {
      url += '&_=' + encodeURIComponent(nonce);
    }

    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: headers,
      body: body
    }).then(function (res) {
      return res.text().then(function (txt) {
        try {
          return JSON.parse(txt);
        } catch (e) {
          return { ok: false, code: res.status || 500, msg: '服务器响应异常，请稍后重试' };
        }
      });
    }).catch(function () {
      return { ok: false, code: 0, msg: '网络请求失败，请检查网络连接' };
    });
  }

  /* ------------------------------------------------------------------------
   * Clipboard Copy Helper
   * ------------------------------------------------------------------------ */
  function copyText(text, successMsg) {
    if (!text) return;
    var msg = successMsg || '已复制到剪贴板';
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(function () {
        toast(msg, 'success');
      }).catch(function () {
        fallbackCopy(text, msg);
      });
    } else {
      fallbackCopy(text, msg);
    }
  }

  function fallbackCopy(text, msg) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.top = '-9999px';
    document.body.appendChild(ta);
    ta.select();
    try {
      document.execCommand('copy');
      toast(msg, 'success');
    } catch (e) {
      toast('复制失败，请手动复制', 'error');
    }
    document.body.removeChild(ta);
  }

  /* ------------------------------------------------------------------------
   * Checkout Modal & 5s Pay Status Polling
   * ------------------------------------------------------------------------ */
  function stopPolling() {
    if (pollTimer) {
      clearInterval(pollTimer);
      pollTimer = null;
    }
    activeTradeNo = '';
  }

  function ensureModal() {
    if (modalEl) return modalEl;
    var wrap = document.createElement('div');
    wrap.id = 'wsPayModal';
    wrap.className = 'ws-modal-backdrop';
    wrap.setAttribute('role', 'dialog');
    wrap.setAttribute('aria-modal', 'true');
    wrap.setAttribute('aria-hidden', 'true');
    wrap.innerHTML =
      '<div class="ws-modal-dialog">' +
        '<div class="ws-modal-head">' +
          '<h3 class="ws-modal-title" id="wsPayModalTitle">收银台</h3>' +
          '<button type="button" class="ws-modal-close" data-ws-modal-close aria-label="关闭">' +
            '<svg class="ws-svg" viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>' +
          '</button>' +
        '</div>' +
        '<div class="ws-modal-body" id="wsPayModalBody"></div>' +
      '</div>';
    document.body.appendChild(wrap);
    wrap.addEventListener('click', function (e) {
      if (e.target === wrap || e.target.closest('[data-ws-modal-close]')) {
        closeModal();
      }
    });
    modalEl = wrap;
    return modalEl;
  }

  function openModal(title, html) {
    var m = ensureModal();
    var titleEl = m.querySelector('#wsPayModalTitle');
    var bodyEl = m.querySelector('#wsPayModalBody');
    if (titleEl && title) titleEl.textContent = title;
    if (bodyEl) bodyEl.innerHTML = html || '';
    m.classList.add('is-open');
    m.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
  }

  function closeModal() {
    stopPolling();
    if (!modalEl) return;
    modalEl.classList.remove('is-open');
    modalEl.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
  }

  function startPolling(tradeNo) {
    stopPolling();
    if (!tradeNo) return;
    activeTradeNo = tradeNo;

    var check = function () {
      if (!activeTradeNo || !modalEl || !modalEl.classList.contains('is-open')) {
        stopPolling();
        return;
      }
      postAction('pay-check', { trade_no: activeTradeNo }).then(function (res) {
        if (!res || !res.ok || !res.data) return;
        if (res.data.paid) {
          stopPolling();
          toast(res.msg || '支付成功，正在刷新页面…', 'success');
          var target = res.data.back_url || '';
          setTimeout(function () {
            if (target) {
              window.location.href = target;
            } else {
              window.location.reload();
            }
          }, 900);
        }
      });
    };

    pollTimer = setInterval(check, 5000);
  }

  function buildFallbackSelectHtml(ctx, gateways) {
    var listHtml = '';
    if (Array.isArray(gateways) && gateways.length > 0) {
      gateways.forEach(function (gw, idx) {
        var id = gw.id !== undefined ? gw.id : gw.pay_type;
        var name = gw.name || ('支付方式 ' + id);
        var cls = 'ws-gw-dot';
        var lower = String(name).toLowerCase();
        if (lower.indexOf('支付宝') !== -1 || lower.indexOf('ali') !== -1) cls += ' is-alipay';
        else if (lower.indexOf('微信') !== -1 || lower.indexOf('wx') !== -1) cls += ' is-wx';
        else if (lower.indexOf('余额') !== -1 || Number(id) === 99) cls += ' is-coin';
        else if (lower.indexOf('usdt') !== -1 || Number(id) === 100) cls += ' is-usdt';
        else if (lower.indexOf('paypal') !== -1 || Number(id) === 55) cls += ' is-paypal';
        listHtml +=
          '<button type="button" class="ws-gw-item' + (idx === 0 ? ' is-selected' : '') + '" data-ws-gw="' + escapeAttr(id) + '">' +
            '<span class="' + cls + '"></span>' +
            '<span>' + escapeHtml(name) + '</span>' +
          '</button>';
      });
    } else {
      return '<div class="ws-empty">暂无可用支付方式，请联系管理员配置支付接口。</div>';
    }

    var couponBlock = Number(ctx.orderType) === 1
      ? '<div class="ws-coupon-row"><input type="text" class="ws-input" name="coupon_code" placeholder="优惠码（选填）" autocomplete="off"></div>'
      : '';

    return (
      '<form class="ws-pay-select-form" data-ws-pay-form' +
        ' data-cid="' + escapeAttr(ctx.cid) + '"' +
        ' data-order-type="' + escapeAttr(ctx.orderType) + '"' +
        ' data-order-info="' + escapeAttr(ctx.orderInfo) + '">' +
        (ctx.title
          ? '<div class="ws-pay-select-summary">' +
              '<span class="ws-pay-select-name">' + escapeHtml(ctx.title) + '</span>' +
              (ctx.priceText ? '<span class="ws-pay-select-amt">' + escapeHtml(ctx.priceText) + '</span>' : '') +
            '</div>'
          : '') +
        '<div class="ws-gw-list">' + listHtml + '</div>' +
        couponBlock +
        '<input type="hidden" name="pay_type" value="' + escapeAttr(gateways[0].id !== undefined ? gateways[0].id : gateways[0].pay_type) + '">' +
        '<button type="submit" class="ws-btn ws-btn-primary ws-btn-lg ws-btn-block">立即支付</button>' +
      '</form>'
    );
  }

  function escapeHtml(str) {
    return String(str === undefined || str === null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function escapeAttr(str) {
    return escapeHtml(str);
  }

  function handlePayAction(trigger) {
    var cid = trigger.getAttribute('data-cid') || trigger.getAttribute('data-id') || '0';
    var orderType = trigger.getAttribute('data-type') || trigger.getAttribute('data-order-type') || '1';
    var orderInfo = trigger.getAttribute('data-info') || trigger.getAttribute('data-order-info') || '';
    var title = trigger.getAttribute('data-title') || '';
    var priceText = trigger.getAttribute('data-price') || '';

    if (String(orderType) === '2' && !orderInfo) {
      var coinInput = document.querySelector('[data-ws-coin-input]');
      if (coinInput) orderInfo = coinInput.value.trim();
    }

    openModal('选择支付方式', '<div class="ws-empty"><span class="ws-spinner"></span> 正在加载支付方式…</div>');

    postAction('pay-select', {
      cid: cid,
      order_type: orderType,
      order_info: orderInfo
    }).then(function (res) {
      if (!res || !res.ok) {
        closeModal();
        toast((res && res.msg) || '无法发起支付', 'error');
        if (res && Number(res.code) === 401) {
          triggerLoginModal();
        }
        return;
      }
      var data = res.data || {};
      var html = data.html || buildFallbackSelectHtml({
        cid: cid,
        orderType: orderType,
        orderInfo: orderInfo,
        title: title,
        priceText: priceText
      }, data.gateways || []);

      openModal('选择支付方式', html);
      var form = modalEl.querySelector('[data-ws-pay-form]');
      if (form) {
        if (!form.getAttribute('data-cid')) form.setAttribute('data-cid', cid);
        if (!form.getAttribute('data-order-type')) form.setAttribute('data-order-type', orderType);
        if (!form.getAttribute('data-order-info') && orderInfo) form.setAttribute('data-order-info', orderInfo);
      }
    });
  }

  function handlePayFormSubmit(form) {
    var submitBtn = form.querySelector('button[type="submit"]');
    var cid = form.getAttribute('data-cid') || (form.querySelector('[name="cid"]') ? form.querySelector('[name="cid"]').value : '0');
    var orderType = form.getAttribute('data-order-type') || (form.querySelector('[name="order_type"]') ? form.querySelector('[name="order_type"]').value : '1');
    var orderInfo = form.getAttribute('data-order-info') || (form.querySelector('[name="order_info"]') ? form.querySelector('[name="order_info"]').value : '');
    var payTypeInput = form.querySelector('[name="pay_type"]');
    var selectedBtn = form.querySelector('.ws-gw-item.is-selected');
    var payType = payTypeInput ? payTypeInput.value : (selectedBtn ? selectedBtn.getAttribute('data-ws-gw') : '');
    var couponInput = form.querySelector('[name="coupon_code"]');
    var couponCode = couponInput ? couponInput.value.trim() : '';

    if (!payType) {
      toast('请选择支付方式', 'warn');
      return;
    }

    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.dataset.origText = submitBtn.textContent;
      submitBtn.textContent = '正在创建订单…';
    }

    postAction('pay-create', {
      cid: cid,
      order_type: orderType,
      order_info: orderInfo,
      pay_type: payType,
      coupon_code: couponCode
    }).then(function (res) {
      if (submitBtn) {
        submitBtn.disabled = false;
        submitBtn.textContent = submitBtn.dataset.origText || '立即支付';
      }
      if (!res || !res.ok) {
        toast((res && res.msg) || '下单失败', 'error');
        return;
      }
      var data = res.data || {};
      var method = data.method || 'reload';
      var tradeNo = data.trade_no || '';
      var payload = data.payload || '';

      if (method === 'reload') {
        closeModal();
        toast(res.msg || '支付成功', 'success');
        setTimeout(function () {
          window.location.reload();
        }, 700);
      } else if (method === 'url' && payload) {
        toast('正在跳转支付页面…', 'success');
        window.location.href = payload;
      } else if (method === 'popup') {
        openModal('扫码完成支付', payload || '<div class="ws-empty">请完成支付</div>');
        if (tradeNo) {
          startPolling(tradeNo);
        }
      } else {
        toast(res.msg || '订单已创建', 'success');
        if (tradeNo) {
          startPolling(tradeNo);
        }
      }
    });
  }

  function triggerLoginModal() {
    var opener = document.querySelector('[data-auth-open="login"]');
    if (opener) {
      opener.click();
    } else if (cfg.loginUrl) {
      window.location.href = cfg.loginUrl;
    }
  }

  /* ------------------------------------------------------------------------
   * Mobile (<992px) Relocate Sidebar Pay Card to .post-content Top / Bottom
   * ------------------------------------------------------------------------ */
  function initMobilePayCardRelocate() {
    var card = document.querySelector('.ws-pay-card[data-resize]');
    if (!card) return;
    var postContent = document.querySelector('.post-content');
    if (!postContent) return;

    var originParent = card.parentNode;
    var originNext = card.nextSibling;
    var pos = (card.getAttribute('data-resize') || 'bottom').toLowerCase();
    var isRelocated = false;

    function syncPosition() {
      var shouldMove = window.innerWidth < 992;
      if (shouldMove && !isRelocated) {
        if (pos === 'top') {
          postContent.insertBefore(card, postContent.firstChild);
        } else {
          postContent.appendChild(card);
        }
        card.classList.add('is-relocated');
        isRelocated = true;
      } else if (!shouldMove && isRelocated && originParent) {
        if (originNext && originNext.parentNode === originParent) {
          originParent.insertBefore(card, originNext);
        } else {
          originParent.appendChild(card);
        }
        card.classList.remove('is-relocated');
        isRelocated = false;
      }
    }

    syncPosition();
    var resizeTick = null;
    window.addEventListener('resize', function () {
      if (resizeTick) clearTimeout(resizeTick);
      resizeTick = setTimeout(syncPosition, 120);
    });
  }

  /* ------------------------------------------------------------------------
   * Coin Package Selector Sync (User Center -> /user/coin)
   * ------------------------------------------------------------------------ */
  function initCoinPackages() {
    var pkgs = document.querySelectorAll('.ws-coin-pkg[data-coin]');
    if (!pkgs.length) return;
    var payBtn = document.querySelector('[data-ws-coin-submit]');
    var customInput = document.querySelector('[data-ws-coin-input]');
    var coinName = cfg.coinName || '金币';

    function selectAmount(val) {
      var num = parseFloat(val);
      if (isNaN(num) || num <= 0) return;
      if (customInput) customInput.value = String(num);
      if (payBtn) {
        payBtn.setAttribute('data-info', String(num));
        payBtn.textContent = '立即充值 ' + num + ' ' + coinName;
      }
    }

    pkgs.forEach(function (btn) {
      btn.addEventListener('click', function () {
        pkgs.forEach(function (b) { b.classList.remove('is-selected'); });
        btn.classList.add('is-selected');
        selectAmount(btn.getAttribute('data-coin'));
      });
    });

    if (customInput) {
      customInput.addEventListener('input', function () {
        pkgs.forEach(function (b) { b.classList.remove('is-selected'); });
        selectAmount(customInput.value);
      });
    }
  }

  /* ------------------------------------------------------------------------
   * Global Delegated Click & Submit Events
   * ------------------------------------------------------------------------ */
  document.addEventListener('click', function (e) {
    // 1. Pay Action Trigger
    var payTrigger = e.target.closest('.js-pay-action');
    if (payTrigger && !payTrigger.disabled && !payTrigger.classList.contains('is-disabled')) {
      e.preventDefault();
      handlePayAction(payTrigger);
      return;
    }

    // 2. Gateway Option Selection inside Modal
    var gwBtn = e.target.closest('.ws-gw-item[data-ws-gw]');
    if (gwBtn) {
      e.preventDefault();
      var form = gwBtn.closest('form');
      if (form) {
        form.querySelectorAll('.ws-gw-item').forEach(function (item) {
          item.classList.remove('is-selected');
        });
        gwBtn.classList.add('is-selected');
        var hidden = form.querySelector('[name="pay_type"]');
        if (hidden) hidden.value = gwBtn.getAttribute('data-ws-gw') || '';
      }
      return;
    }

    // 3. One-Click Copy (CDK, Password, Referral Link, USDT Address)
    var copyBtn = e.target.closest('[data-ws-copy], [data-pwd]');
    if (copyBtn && !copyBtn.disabled) {
      e.preventDefault();
      var text = copyBtn.getAttribute('data-ws-copy') || copyBtn.getAttribute('data-pwd') || '';
      var tip = copyBtn.getAttribute('data-ws-copy-tip') || (copyBtn.hasAttribute('data-pwd') ? '提取密码已复制：' + text : '已复制到剪贴板');
      copyText(text, tip);
      return;
    }

    // 4. Daily Check-in
    var checkinBtn = e.target.closest('.js-ws-checkin');
    if (checkinBtn && !checkinBtn.disabled && !checkinBtn.classList.contains('is-done')) {
      e.preventDefault();
      checkinBtn.disabled = true;
      postAction('checkin', {}).then(function (res) {
        if (res && res.ok) {
          toast(res.msg || '签到成功', 'success');
          checkinBtn.classList.add('is-done');
          checkinBtn.textContent = '今日已签到';
          setTimeout(function () { window.location.reload(); }, 1200);
        } else {
          checkinBtn.disabled = false;
          toast((res && res.msg) || '签到失败', 'error');
        }
      });
      return;
    }

    // 5. Affiliate Withdraw
    var withdrawBtn = e.target.closest('.js-ws-withdraw');
    if (withdrawBtn && !withdrawBtn.disabled) {
      e.preventDefault();
      if (!window.confirm('确认提交当前全部可提现佣金的提现申请？')) return;
      withdrawBtn.disabled = true;
      postAction('aff-withdraw', {}).then(function (res) {
        if (res && res.ok) {
          toast(res.msg || '提现申请已提交', 'success');
          setTimeout(function () { window.location.reload(); }, 1000);
        } else {
          withdrawBtn.disabled = false;
          toast((res && res.msg) || '提现申请失败', 'error');
        }
      });
      return;
    }

    // 6. Ticket Delete
    var delTicketBtn = e.target.closest('.js-ws-ticket-del');
    if (delTicketBtn) {
      e.preventDefault();
      var tid = delTicketBtn.getAttribute('data-id') || '';
      if (!tid || !window.confirm('确认永久删除该工单及其附件？')) return;
      delTicketBtn.disabled = true;
      postAction('ticket-delete', { id: tid }).then(function (res) {
        if (res && res.ok) {
          toast(res.msg || '工单已删除', 'success');
          var back = delTicketBtn.getAttribute('data-redirect') || '/user/ticket';
          setTimeout(function () { window.location.href = back; }, 600);
        } else {
          delTicketBtn.disabled = false;
          toast((res && res.msg) || '删除失败', 'error');
        }
      });
      return;
    }

    // 7. Favorite Remove in User Center
    var favBtn = e.target.closest('.js-ws-fav-remove');
    if (favBtn) {
      e.preventDefault();
      var cid = favBtn.getAttribute('data-cid') || '';
      if (!cid) return;
      favBtn.disabled = true;
      postAction('fav-toggle', { cid: cid, add: '0' }).then(function (res) {
        if (res && res.ok) {
          toast(res.msg || '已取消收藏', 'success');
          var card = favBtn.closest('.ws-fav-card');
          if (card && card.parentNode) card.parentNode.removeChild(card);
        } else {
          favBtn.disabled = false;
          toast((res && res.msg) || '操作失败', 'error');
        }
      });
      return;
    }

    // 8. Captcha Image Refresh (supports JSON {ok,data:{img,token}} & direct image fallback)
    var capImg = e.target.closest('[data-ws-captcha-img]');
    if (capImg) {
      refreshCaptcha(capImg);
      return;
    }

    // 9. Standalone Dark Mode Toggle
    var themeBtn = e.target.closest('[data-ws-theme-toggle]');
    if (themeBtn) {
      e.preventDefault();
      var root = document.documentElement;
      var isDark = root.getAttribute('data-theme') === 'dark';
      if (isDark) {
        root.removeAttribute('data-theme');
        try { localStorage.setItem('wi-theme', 'light'); } catch (err) {}
      } else {
        root.setAttribute('data-theme', 'dark');
        try { localStorage.setItem('wi-theme', 'dark'); } catch (err) {}
      }
      return;
    }

    // 10. Header User Dropdown Toggle on Mobile Tap
    var hdrTrigger = e.target.closest('.ws-hdr-trigger[data-ws-hdr-toggle]');
    if (hdrTrigger && window.innerWidth < 992) {
      e.preventDefault();
      var wrap = hdrTrigger.closest('.ws-hdr-user');
      if (wrap) wrap.classList.toggle('is-open');
      return;
    }
  });

  // Delegated Form Submissions
  document.addEventListener('submit', function (e) {
    // 1. Checkout Modal Form
    var payForm = e.target.closest('[data-ws-pay-form]');
    if (payForm) {
      e.preventDefault();
      handlePayFormSubmit(payForm);
      return;
    }

    // 2. CDK Redeem / Ticket Create / Profile / Email / Password AJAX Forms
    var ajaxForm = e.target.closest('.js-ws-ajax-form');
    if (ajaxForm) {
      e.preventDefault();
      var action = ajaxForm.getAttribute('data-action') || '';
      if (!action) return;
      var submitBtn = ajaxForm.querySelector('button[type="submit"]');
      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.dataset.origText = submitBtn.textContent;
        submitBtn.textContent = '提交中…';
      }
      var fd = new FormData(ajaxForm);
      postAction(action, fd).then(function (res) {
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.textContent = submitBtn.dataset.origText || '提交';
        }
        if (res && res.ok) {
          toast(res.msg || '操作成功', 'success');
          var redirect = ajaxForm.getAttribute('data-redirect') || '';
          var shouldReload = ajaxForm.getAttribute('data-reload') === '1' || (res.data && res.data.reload);
          if (redirect) {
            setTimeout(function () { window.location.href = redirect; }, 700);
          } else if (shouldReload) {
            setTimeout(function () { window.location.reload(); }, 900);
          } else {
            ajaxForm.reset();
          }
        } else {
          toast((res && res.msg) || '操作失败，请检查输入', 'error');
          var cap = ajaxForm.querySelector('[data-ws-captcha-img]');
          if (cap) cap.click();
        }
      });
    }
  });

  // Avatar File Upload Change Handler
  document.addEventListener('change', function (e) {
    var avatarInput = e.target.closest('.js-ws-avatar-input');
    if (!avatarInput || !avatarInput.files || !avatarInput.files[0]) return;
    var file = avatarInput.files[0];
    if (file.size > 1024 * 1024) {
      toast('头像图片不能超过 1MB', 'warn');
      avatarInput.value = '';
      return;
    }
    var fd = new FormData();
    fd.append('file', file);
    toast('正在上传头像…');
    postAction('profile-avatar', fd).then(function (res) {
      avatarInput.value = '';
      if (res && res.ok) {
        toast(res.msg || '头像已更新', 'success');
        if (res.data && res.data.avatar_url) {
          document.querySelectorAll('[data-ws-avatar-img]').forEach(function (img) {
            img.src = res.data.avatar_url;
          });
        } else {
          setTimeout(function () { window.location.reload(); }, 700);
        }
      } else {
        toast((res && res.msg) || '头像上传失败', 'error');
      }
    });
  });

  // ESC key closes checkout modal
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && modalEl && modalEl.classList.contains('is-open')) {
      closeModal();
    }
  });

  /* ------------------------------------------------------------------------
   * Captcha Loader (WiShop JSON SVG captcha /action/wishop?do=captcha-img)
   * ------------------------------------------------------------------------ */
  function refreshCaptcha(imgEl) {
    if (!imgEl) return;
    var url = imgEl.getAttribute('data-src') || cfg.captchaUrl || getActionUrl('captcha-img');
    var sep = url.indexOf('?') === -1 ? '?' : '&';
    fetch(url + sep + '_t=' + Date.now(), {
      method: 'GET',
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (res) {
      var ct = (res.headers.get('content-type') || '').toLowerCase();
      if (ct.indexOf('application/json') !== -1) {
        return res.json().then(function (json) {
          if (json && json.ok && json.data && json.data.img) {
            imgEl.src = json.data.img;
            var form = imgEl.closest('form');
            var tokenInput = form ? form.querySelector('input[name="captcha_token"]') : null;
            if (tokenInput && json.data.token !== undefined) {
              tokenInput.value = String(json.data.token);
            }
          }
        });
      }
      imgEl.src = url + sep + '_t=' + Date.now();
    }).catch(function () {});
  }

  function initCaptchas() {
    document.querySelectorAll('[data-ws-captcha-img]').forEach(function (imgEl) {
      if (!imgEl.getAttribute('src') || imgEl.getAttribute('data-ws-autoload') === '1') {
        refreshCaptcha(imgEl);
      }
    });
  }

  // Boot on DOM ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      initMobilePayCardRelocate();
      initCoinPackages();
      initCaptchas();
    });
  } else {
    initMobilePayCardRelocate();
    initCoinPackages();
    initCaptchas();
  }

  window.WiShop = {
    toast: toast,
    copy: copyText,
    openPayModal: handlePayAction,
    closeModal: closeModal,
    startPolling: startPolling,
    stopPolling: stopPolling
  };
})();

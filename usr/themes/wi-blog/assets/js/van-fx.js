/**
 * WiBlog Van 按需前端特效与互动脚本（van-fx.js）
 *
 * 严格按 window.WiVanConfig 按需初始化，零外部 CDN / 零框架依赖：
 * - 原生 Toast 通知 + 复制版权提示
 * - 标签页失焦动态标题
 * - 破框插画公告弹窗（24h localStorage 频控）
 * - 底部悬浮胶囊宣传条（sessionStorage 隐藏）
 * - 干净无误伤 12 项防复制（单一 keydown 精确判定，绝不跳 about:blank）
 * - 右下角实时交易/动态弹幕（悬停暂停）
 * - 双环鼠标跟随（仅 pointer:fine 且非 reduced-motion）
 * - 原生 Canvas 点击烟花（空闲停帧）
 * - 原生点击爱心（同屏上限 20）
 * - 原生 Canvas 自绘樱花飘落（零外链 PNG，切后台自动暂停）
 * - 文字输入礼花（仅文章/独立页 input/textarea）
 * - 阅读停留时长 sendBeacon 上报
 * - 互动抽奖点赞参与
 */
(function () {
  'use strict';

  var cfg = window.WiVanConfig;
  if (!cfg || typeof cfg !== 'object') {
    return;
  }

  var reducedMotion = false;
  try {
    reducedMotion = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  } catch (e) {
    reducedMotion = false;
  }

  var finePointer = false;
  try {
    finePointer = !!(window.matchMedia && window.matchMedia('(pointer: fine)').matches);
  } catch (e) {
    finePointer = false;
  }

  /* ------------------------------------------------------------------
   * 原生轻量 Toast
   * ---------------------------------------------------------------- */
  var toastStack = null;
  function showToast(msg, isError) {
    if (!msg) return;
    if (!toastStack) {
      toastStack = document.createElement('div');
      toastStack.className = 'van-toast-stack';
      toastStack.setAttribute('aria-live', 'polite');
      document.body.appendChild(toastStack);
    }
    var item = document.createElement('div');
    item.className = 'van-toast' + (isError ? ' is-err' : '');
    item.textContent = String(msg);
    toastStack.appendChild(item);
    requestAnimationFrame(function () {
      item.classList.add('is-show');
    });
    setTimeout(function () {
      item.classList.remove('is-show');
      setTimeout(function () {
        if (item.parentNode) item.parentNode.removeChild(item);
      }, 240);
    }, 2800);
  }

  /* ------------------------------------------------------------------
   * 1. 破框插画公告弹窗（24h localStorage 频控 + 按内容版本重置）
   * ---------------------------------------------------------------- */
  if (cfg.illustPopup) {
    var popEl = document.getElementById('vanIllustPop');
    if (popEl) {
      var popVer = popEl.getAttribute('data-van-pop-ver') || 'v1';
      var popKey = 'wi_van_illust_pop_' + popVer;
      var dismissedAt = 0;
      try {
        dismissedAt = parseInt(localStorage.getItem(popKey) || '0', 10) || 0;
      } catch (e) {
        dismissedAt = 0;
      }
      var closePop = function () {
        popEl.hidden = true;
        popEl.setAttribute('aria-hidden', 'true');
        try {
          localStorage.setItem(popKey, String(Date.now()));
        } catch (e) {}
      };
      if (Date.now() - dismissedAt > 86400000) {
        popEl.hidden = false;
        popEl.setAttribute('aria-hidden', 'false');
        var card = popEl.querySelector('.van-illust-card');
        if (card) {
          try { card.focus({ preventScroll: true }); } catch (e) {}
        }
      }
      popEl.addEventListener('click', function (e) {
        if (e.target && e.target.closest && e.target.closest('[data-van-pop-close]')) {
          closePop();
        }
      });
      document.addEventListener('keydown', function (e) {
        if (!popEl.hidden && e.key === 'Escape') {
          closePop();
        }
      });
    }
  }

  /* ------------------------------------------------------------------
   * 2. 底部悬浮胶囊宣传条
   * ---------------------------------------------------------------- */
  if (cfg.footerPromo) {
    var promoEl = document.getElementById('vanFooterPromo');
    if (promoEl) {
      var promoVer = promoEl.getAttribute('data-promo-ver') || 'v1';
      var promoKey = 'wi_van_promo_closed_' + promoVer;
      var promoClosed = false;
      try {
        promoClosed = sessionStorage.getItem(promoKey) === '1';
      } catch (e) {
        promoClosed = false;
      }
      if (!promoClosed) {
        promoEl.hidden = false;
      }
      var closeBtn = promoEl.querySelector('[data-van-promo-close]');
      if (closeBtn) {
        closeBtn.addEventListener('click', function () {
          promoEl.hidden = true;
          try { sessionStorage.setItem(promoKey, '1'); } catch (e) {}
        });
      }
    }
  }

  /* ------------------------------------------------------------------
   * 3. 复制版权原生 Toast 提示
   * ---------------------------------------------------------------- */
  if (cfg.copyNotice && typeof cfg.copyNotice === 'object') {
    var noticeText = cfg.copyNotice.text || '复制成功，转载请注明出处。';
    var minLen = parseInt(cfg.copyNotice.minLen, 10) || 20;
    var lastCopyToast = 0;
    document.addEventListener('copy', function () {
      var sel = window.getSelection ? String(window.getSelection()).trim() : '';
      if (sel.length < minLen) return;
      var now = Date.now();
      if (now - lastCopyToast < 3000) return;
      lastCopyToast = now;
      showToast('复制成功！' + noticeText, false);
    });
  }

  /* ------------------------------------------------------------------
   * 4. 标签页失焦动态标题
   * ---------------------------------------------------------------- */
  if (cfg.leaveTitle) {
    var origTitle = document.title;
    var leaveText = String(cfg.leaveTitle);
    document.addEventListener('visibilitychange', function () {
      if (document.hidden) {
        origTitle = document.title;
        document.title = leaveText;
      } else if (origTitle) {
        document.title = origTitle;
      }
    });
  }

  /* ------------------------------------------------------------------
   * 5. 干净无误伤 12 项防复制保护（单一 keydown，绝不跳 about:blank）
   * ---------------------------------------------------------------- */
  if (cfg.protect && typeof cfg.protect === 'object') {
    var pr = cfg.protect;
    var isEditableTarget = function (el) {
      if (!el) return false;
      var tag = el.tagName ? el.tagName.toUpperCase() : '';
      return tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || !!el.isContentEditable;
    };

    if (pr.disable_right_click) {
      document.addEventListener('contextmenu', function (e) {
        if (!isEditableTarget(e.target)) {
          e.preventDefault();
        }
      });
    }
    if (pr.disable_select_text) {
      document.addEventListener('selectstart', function (e) {
        if (!isEditableTarget(e.target)) {
          e.preventDefault();
        }
      });
    }
    if (pr.disable_drag_image) {
      document.addEventListener('dragstart', function (e) {
        if (e.target && e.target.tagName && e.target.tagName.toUpperCase() === 'IMG') {
          e.preventDefault();
        }
      });
    }
    if (pr.disable_copy) {
      document.addEventListener('copy', function (e) {
        if (!isEditableTarget(e.target)) {
          e.preventDefault();
        }
      });
    }
    if (pr.disable_cut) {
      document.addEventListener('cut', function (e) {
        if (!isEditableTarget(e.target)) {
          e.preventDefault();
        }
      });
    }

    if (pr.disable_devtools || pr.disable_print || pr.disable_view_source || pr.disable_save_page || pr.disable_select_all || pr.disable_copy || pr.disable_cut) {
      document.addEventListener('keydown', function (e) {
        var key = e.key ? String(e.key).toLowerCase() : '';
        var mod = !!(e.ctrlKey || e.metaKey);
        var editable = isEditableTarget(e.target);

        if (pr.disable_devtools) {
          if (e.key === 'F12' || e.keyCode === 123) {
            e.preventDefault();
            return;
          }
          if (mod && e.shiftKey && (key === 'i' || key === 'j' || key === 'c')) {
            e.preventDefault();
            return;
          }
        }
        if (pr.disable_print && mod && !e.shiftKey && key === 'p') {
          e.preventDefault();
          return;
        }
        if (pr.disable_view_source && mod && !e.shiftKey && key === 'u') {
          e.preventDefault();
          return;
        }
        if (pr.disable_save_page && mod && !e.shiftKey && key === 's') {
          e.preventDefault();
          return;
        }
        if (!editable) {
          if (pr.disable_select_all && mod && !e.shiftKey && key === 'a') {
            e.preventDefault();
            return;
          }
          if (pr.disable_copy && mod && !e.shiftKey && key === 'c') {
            e.preventDefault();
            return;
          }
          if (pr.disable_cut && mod && !e.shiftKey && key === 'x') {
            e.preventDefault();
            return;
          }
        }
      });
    }
  }

  /* ------------------------------------------------------------------
   * 6. 右下角实时交易/动态弹幕
   * ---------------------------------------------------------------- */
  if (cfg.barrage && typeof cfg.barrage === 'object' && window.innerWidth > 900) {
    (function initBarrage() {
      var endpoint = cfg.barrage.endpoint || '/action/wiadmin?do=van-barrage';
      var maxRows = Math.max(1, Math.min(6, parseInt(cfg.barrage.maxRows, 10) || 3));
      var bgColor = cfg.barrage.bgColor || 'rgba(15,23,42,0.72)';
      var wrap = document.createElement('div');
      wrap.className = 'van-barrage-wrap';
      wrap.style.setProperty('--van-barrage-bg', bgColor);
      wrap.setAttribute('aria-live', 'off');
      document.body.appendChild(wrap);

      var paused = false;
      wrap.addEventListener('mouseenter', function () { paused = true; });
      wrap.addEventListener('mouseleave', function () { paused = false; });

      fetch(endpoint, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          var list = (res && Array.isArray(res.items)) ? res.items : (res && res.data && Array.isArray(res.data.items) ? res.data.items : (Array.isArray(res && res.data) ? res.data : []));
          if (!list.length) return;
          var cursor = 0;

          var pushNext = function () {
            if (paused || document.hidden || window.innerWidth <= 900) return;
            var row = list[cursor % list.length];
            cursor++;
            if (!row || typeof row !== 'object') return;
            var text = String(row.text || row.title || '').trim();
            if (!text) return;
            var author = String(row.user || row.author || '访客').trim();
            var url = String(row.url || '').trim();
            var safeHref = (/^(https?:\/\/|\/[^\/])/i.test(url)) ? url : '';

            var el = document.createElement(safeHref ? 'a' : 'div');
            el.className = 'van-barrage-item';
            if (safeHref) {
              el.href = safeHref;
            }
            var av = document.createElement('span');
            av.className = 'van-barrage-avatar';
            av.textContent = author.charAt(0).toUpperCase() || 'U';
            var sp = document.createElement('span');
            sp.className = 'van-barrage-text';
            sp.textContent = text;
            el.appendChild(av);
            el.appendChild(sp);
            wrap.appendChild(el);
            requestAnimationFrame(function () { el.classList.add('is-in'); });

            while (wrap.children.length > maxRows) {
              var oldest = wrap.firstElementChild;
              if (!oldest) break;
              oldest.classList.add('is-out');
              (function (node) {
                setTimeout(function () {
                  if (node.parentNode) node.parentNode.removeChild(node);
                }, 300);
              })(oldest);
              break;
            }
          };

          setTimeout(pushNext, 1200);
          setInterval(pushNext, 3200);
        })
        .catch(function () {});
    })();
  }

  /* ------------------------------------------------------------------
   * 7. 鼠标双环跟随指针（仅 pointer:fine 且非 reduced-motion）
   * ---------------------------------------------------------------- */
  if (cfg.mouseFollow && finePointer && !reducedMotion) {
    (function initMouseFollow() {
      var dot = document.createElement('div');
      dot.className = 'van-cursor-dot';
      var ring = document.createElement('div');
      ring.className = 'van-cursor-ring';
      document.body.appendChild(dot);
      document.body.appendChild(ring);

      var mx = -100, my = -100;
      var rx = -100, ry = -100;
      var visible = false;
      var rafId = 0;

      var loop = function () {
        rx += (mx - rx) * 0.18;
        ry += (my - ry) * 0.18;
        dot.style.transform = 'translate3d(' + mx + 'px,' + my + 'px,0)';
        ring.style.transform = 'translate3d(' + rx.toFixed(1) + 'px,' + ry.toFixed(1) + 'px,0)';
        if (Math.abs(mx - rx) > 0.2 || Math.abs(my - ry) > 0.2) {
          rafId = requestAnimationFrame(loop);
        } else {
          rafId = 0;
        }
      };

      document.addEventListener('mousemove', function (e) {
        mx = e.clientX;
        my = e.clientY;
        if (!visible) {
          visible = true;
          rx = mx;
          ry = my;
          dot.style.opacity = '1';
          ring.style.opacity = '0.75';
        }
        if (!rafId) {
          rafId = requestAnimationFrame(loop);
        }
      }, { passive: true });

      document.addEventListener('mouseover', function (e) {
        var interactive = e.target && e.target.closest && e.target.closest('a,button,input,textarea,select,[role="button"],.cursor-pointer');
        dot.classList.toggle('is-hover', !!interactive);
        ring.classList.toggle('is-hover', !!interactive);
      }, { passive: true });

      document.addEventListener('mouseleave', function () {
        visible = false;
        dot.style.opacity = '0';
        ring.style.opacity = '0';
      });
    })();
  }

  /* ------------------------------------------------------------------
   * 8. 原生 Canvas 点击烟花 + 11. 文字输入礼花（共享轻量粒子画布，空闲自动停帧）
   * ---------------------------------------------------------------- */
  if ((cfg.clickBoom || cfg.textInputBoom) && !reducedMotion) {
    (function initParticleFx() {
      var canvas = document.createElement('canvas');
      canvas.className = 'van-fx-canvas';
      document.body.appendChild(canvas);
      var ctx = canvas.getContext('2d');
      if (!ctx) return;

      var dpr = Math.min(window.devicePixelRatio || 1, 2);
      var w = 0, h = 0;
      var resize = function () {
        w = window.innerWidth;
        h = window.innerHeight;
        canvas.width = Math.floor(w * dpr);
        canvas.height = Math.floor(h * dpr);
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      };
      resize();
      window.addEventListener('resize', resize, { passive: true });

      var palette = ['#3b82f6', '#ec4899', '#f59e0b', '#10b981', '#8b5cf6', '#06b6d4', '#f43f5e'];
      var particles = [];
      var raf = 0;

      var spawn = function (x, y, count, speedMax) {
        if (particles.length > 140) return;
        for (var i = 0; i < count; i++) {
          var angle = (Math.PI * 2 * i) / count + (Math.random() - 0.5) * 0.4;
          var speed = 1.4 + Math.random() * speedMax;
          particles.push({
            x: x,
            y: y,
            vx: Math.cos(angle) * speed,
            vy: Math.sin(angle) * speed - 0.6,
            r: 2 + Math.random() * 2.4,
            alpha: 1,
            decay: 0.022 + Math.random() * 0.02,
            color: palette[Math.floor(Math.random() * palette.length)]
          });
        }
        if (!raf) {
          raf = requestAnimationFrame(tick);
        }
      };

      var tick = function () {
        ctx.clearRect(0, 0, w, h);
        for (var i = particles.length - 1; i >= 0; i--) {
          var p = particles[i];
          p.x += p.vx;
          p.y += p.vy;
          p.vy += 0.08;
          p.vx *= 0.98;
          p.alpha -= p.decay;
          if (p.alpha <= 0.02) {
            particles.splice(i, 1);
            continue;
          }
          ctx.globalAlpha = p.alpha;
          ctx.fillStyle = p.color;
          ctx.beginPath();
          ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
          ctx.fill();
        }
        ctx.globalAlpha = 1;
        if (particles.length > 0) {
          raf = requestAnimationFrame(tick);
        } else {
          raf = 0;
        }
      };

      if (cfg.clickBoom) {
        document.addEventListener('click', function (e) {
          spawn(e.clientX, e.clientY, 16, 4.2);
        }, { passive: true });
      }

      if (cfg.textInputBoom) {
        var lastInputTs = 0;
        document.addEventListener('input', function (e) {
          var el = e.target;
          if (!el || !el.tagName) return;
          var tag = el.tagName.toUpperCase();
          if (tag !== 'INPUT' && tag !== 'TEXTAREA') return;
          if (tag === 'INPUT' && el.type === 'password') return;
          var now = Date.now();
          if (now - lastInputTs < 65) return;
          lastInputTs = now;
          var rect = el.getBoundingClientRect();
          var px = rect.left + Math.min(rect.width - 14, Math.max(14, (el.value.length * 8) % Math.max(30, rect.width - 24)));
          var py = rect.top + Math.min(rect.height * 0.5, 22);
          spawn(px, py, 7, 2.6);
        }, { passive: true });
      }
    })();
  }

  /* ------------------------------------------------------------------
   * 9. 原生点击爱心特效（同屏上限 20 防快速连点卡顿）
   * ---------------------------------------------------------------- */
  if (cfg.clickLove && !reducedMotion) {
    (function initClickLove() {
      var activeHearts = 0;
      var colors = ['#f43f5e', '#ec4899', '#fb7185', '#f97316', '#a855f7', '#3b82f6', '#10b981'];
      document.addEventListener('click', function (e) {
        if (activeHearts >= 20) return;
        activeHearts++;
        var heart = document.createElement('span');
        heart.className = 'van-love-heart';
        heart.style.left = e.clientX + 'px';
        heart.style.top = e.clientY + 'px';
        heart.style.background = colors[Math.floor(Math.random() * colors.length)];
        document.body.appendChild(heart);
        setTimeout(function () {
          activeHearts = Math.max(0, activeHearts - 1);
          if (heart.parentNode) heart.parentNode.removeChild(heart);
        }, 980);
      }, { passive: true });
    })();
  }

  /* ------------------------------------------------------------------
   * 10. 原生 Canvas 自绘樱花飘落（零外链图床，切后台自动暂停）
   * ---------------------------------------------------------------- */
  if (cfg.cherryFall && !reducedMotion) {
    (function initCherryFall() {
      var canvas = document.createElement('canvas');
      canvas.className = 'van-fx-canvas';
      canvas.style.zIndex = '1310';
      document.body.appendChild(canvas);
      var ctx = canvas.getContext('2d');
      if (!ctx) return;

      var dpr = Math.min(window.devicePixelRatio || 1, 2);
      var w = 0, h = 0;
      var resize = function () {
        w = window.innerWidth;
        h = window.innerHeight;
        canvas.width = Math.floor(w * dpr);
        canvas.height = Math.floor(h * dpr);
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      };
      resize();
      window.addEventListener('resize', resize, { passive: true });

      var count = w < 768 ? 16 : 28;
      var petals = [];
      var resetPetal = function (p, randomY) {
        p.x = Math.random() * w;
        p.y = randomY ? Math.random() * h : -16 - Math.random() * 40;
        p.size = 6 + Math.random() * 6;
        p.vy = 0.7 + Math.random() * 0.9;
        p.vx = -0.35 + Math.random() * 0.7;
        p.angle = Math.random() * Math.PI * 2;
        p.spin = (Math.random() - 0.5) * 0.04;
        p.flip = Math.random() * Math.PI * 2;
        p.flipSpeed = 0.02 + Math.random() * 0.03;
        p.alpha = 0.45 + Math.random() * 0.4;
      };
      for (var i = 0; i < count; i++) {
        var pt = {};
        resetPetal(pt, true);
        petals.push(pt);
      }

      var drawPetal = function (p) {
        ctx.save();
        ctx.translate(p.x, p.y);
        ctx.rotate(p.angle);
        ctx.scale(1, 0.5 + 0.5 * Math.abs(Math.cos(p.flip)));
        ctx.globalAlpha = p.alpha;
        ctx.fillStyle = '#fda4af';
        ctx.beginPath();
        ctx.moveTo(0, -p.size);
        ctx.bezierCurveTo(p.size * 0.85, -p.size * 0.65, p.size * 0.9, p.size * 0.55, 0, p.size);
        ctx.bezierCurveTo(-p.size * 0.9, p.size * 0.55, -p.size * 0.85, -p.size * 0.65, 0, -p.size);
        ctx.fill();
        ctx.restore();
      };

      var raf = 0;
      var render = function () {
        if (document.hidden) {
          raf = 0;
          return;
        }
        ctx.clearRect(0, 0, w, h);
        for (var i = 0; i < petals.length; i++) {
          var p = petals[i];
          p.y += p.vy;
          p.x += p.vx + Math.sin(p.flip) * 0.45;
          p.angle += p.spin;
          p.flip += p.flipSpeed;
          if (p.y > h + 24 || p.x < -30 || p.x > w + 30) {
            resetPetal(p, false);
          }
          drawPetal(p);
        }
        raf = requestAnimationFrame(render);
      };
      raf = requestAnimationFrame(render);
      document.addEventListener('visibilitychange', function () {
        if (!document.hidden && !raf) {
          raf = requestAnimationFrame(render);
        }
      });
    })();
  }

  /* ------------------------------------------------------------------
   * 12. 文章阅读停留时长异步 sendBeacon 上报
   * ---------------------------------------------------------------- */
  if (cfg.readingHeartbeat && cfg.readingHeartbeat.cid) {
    (function initReadingHeartbeat() {
      var cid = parseInt(cfg.readingHeartbeat.cid, 10) || 0;
      if (cid <= 0) return;
      var endpoint = cfg.readingHeartbeat.endpoint || '/action/wiadmin?do=reading-heartbeat';
      var recordId = 0;
      var totalSec = 0;
      var visibleSince = document.hidden ? 0 : Date.now();
      var lastSentSec = 0;

      var flushVisible = function () {
        if (visibleSince > 0) {
          totalSec += Math.max(0, Math.round((Date.now() - visibleSince) / 1000));
          visibleSince = document.hidden ? 0 : Date.now();
        }
        if (totalSec > 3600) totalSec = 3600;
        return totalSec;
      };

      var initFd = new URLSearchParams();
      initFd.set('cid', String(cid));
      initFd.set('duration', '0');
      fetch(endpoint, {
        method: 'POST',
        body: initFd,
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        credentials: 'same-origin'
      })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          if (data && data.record_id) {
            recordId = parseInt(data.record_id, 10) || 0;
          } else if (data && data.data && data.data.record_id) {
            recordId = parseInt(data.data.record_id, 10) || 0;
          }
        })
        .catch(function () {});

      var sendDuration = function () {
        var dur = flushVisible();
        if (dur <= lastSentSec) return;
        lastSentSec = dur;
        var payload = new URLSearchParams();
        payload.set('cid', String(cid));
        if (recordId > 0) payload.set('record_id', String(recordId));
        payload.set('duration', String(dur));
        if (navigator.sendBeacon) {
          try {
            navigator.sendBeacon(endpoint, payload);
            return;
          } catch (e) {}
        }
        try {
          fetch(endpoint, {
            method: 'POST',
            body: payload,
            keepalive: true,
            credentials: 'same-origin'
          }).catch(function () {});
        } catch (e) {}
      };

      document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
          sendDuration();
          visibleSince = 0;
        } else {
          visibleSince = Date.now();
        }
      });
      window.addEventListener('pagehide', sendDuration);
    })();
  }

  /* ------------------------------------------------------------------
   * 13. 互动抽奖点赞参与 ([wi-lottery])
   * ---------------------------------------------------------------- */
  if (cfg.lottery) {
    document.addEventListener('click', function (e) {
      var btn = e.target && e.target.closest ? e.target.closest('.wi-lottery-like-btn') : null;
      if (!btn || btn.disabled) return;
      var lotteryId = parseInt(btn.getAttribute('data-lottery-id') || '0', 10) || 0;
      if (lotteryId <= 0) return;
      var endpoint = btn.getAttribute('data-endpoint') || cfg.lottery.endpoint || '/action/wiadmin?do=lottery-join';
      var span = btn.querySelector('span');
      var origLabel = span ? span.textContent : '';
      btn.disabled = true;
      if (span) span.textContent = '提交中…';

      var fd = new URLSearchParams();
      fd.set('lottery_id', String(lotteryId));
      fd.set('type', 'like');

      fetch(endpoint, {
        method: 'POST',
        body: fd,
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        credentials: 'same-origin'
      })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          var ok = !!(res && (res.ok || res.success));
          var msg = (res && (res.msg || res.message)) || (ok ? '参与成功，祝你好运！' : '参与失败，请稍后重试。');
          showToast(msg, !ok);
          if (ok) {
            if (span) span.textContent = '已参与';
            var cntEl = document.querySelector('[data-lottery-count="' + lotteryId + '"]');
            if (cntEl) {
              var cur = parseInt(cntEl.textContent || '0', 10) || 0;
              var nextCnt = (res && res.data && typeof res.data.count === 'number') ? res.data.count : (cur + 1);
              cntEl.textContent = nextCnt + ' 人次';
            }
          } else {
            btn.disabled = false;
            if (span) span.textContent = origLabel;
          }
        })
        .catch(function () {
          showToast('网络异常，请稍后重试。', true);
          btn.disabled = false;
          if (span) span.textContent = origLabel;
        });
    });
  }
})();

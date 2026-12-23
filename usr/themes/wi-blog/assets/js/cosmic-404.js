/**
 * WiBlog 404 星辰大海互动星座引擎（cosmic-404.js）
 * - 3D 斐波那契球面分布每篇已发布文章
 * - 邻近星辰以细密星光连线织成星座，悬停时高亮关联连线并放大星点
 * - 无人操作时星空缓慢立体转动，支持鼠标视差、拖拽旋转与点击直达文章
 * - 自动兼容 prefers-reduced-motion 与手动暂停星轨
 */
(function () {
    'use strict';

    var posts = Array.isArray(window.WiCosmicPosts) ? window.WiCosmicPosts : [];
    var stage = document.getElementById('cosmicStage');
    var canvas = document.getElementById('cosmicCanvas');
    if (!canvas || !stage) return;

    var ctx = canvas.getContext('2d');
    if (!ctx) return;

    var tooltip = document.getElementById('cosmicTooltip');
    var tipDot = document.getElementById('cosmicTooltipDot');
    var tipCat = document.getElementById('cosmicTooltipCat');
    var tipDate = document.getElementById('cosmicTooltipDate');
    var tipTitle = document.getElementById('cosmicTooltipTitle');

    var mobileCard = document.getElementById('cosmicMobileCard');
    var mobileCat = document.getElementById('cosmicMobileCat');
    var mobileTitle = document.getElementById('cosmicMobileTitle');
    var mobileLink = document.getElementById('cosmicMobileLink');
    var mobileClose = document.getElementById('cosmicMobileClose');

    var motionBtn = document.getElementById('cosmicMotionBtn');
    var randomBtn = document.getElementById('cosmicRandomBtn');

    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var userPaused = !!reduceMotion;

    function syncMotionUi() {
        stage.classList.toggle('is-paused', userPaused);
        if (motionBtn) {
            motionBtn.textContent = userPaused ? '恢复星轨' : '暂停星轨';
        }
    }
    syncMotionUi();

    if (motionBtn) {
        motionBtn.addEventListener('click', function () {
            userPaused = !userPaused;
            syncMotionUi();
        });
    }

    if (randomBtn && posts.length) {
        randomBtn.addEventListener('click', function () {
            var pick = posts[Math.floor(Math.random() * posts.length)];
            if (pick && pick.url) {
                window.location.href = pick.url;
            }
        });
    }

    if (mobileClose && mobileCard) {
        mobileClose.addEventListener('click', function () {
            mobileCard.hidden = true;
            selectedIdx = -1;
        });
    }

    // 恒星光谱色板（与 WiBlog 蓝金视觉协调）
    var STAR_PALETTE = [
        { core: '#f8fafc', glow: '147, 197, 253', hex: '#93c5fd' },
        { core: '#e0f2fe', glow: '56, 189, 248',  hex: '#38bdf8' },
        { core: '#fef9c3', glow: '253, 224, 71',  hex: '#fde047' },
        { core: '#ede9fe', glow: '167, 139, 250', hex: '#a78bfa' },
        { core: '#cffafe', glow: '103, 232, 249', hex: '#67e8f9' }
    ];

    var width = 0;
    var height = 0;
    var dpr = 1;
    var sphereRadius = 320;

    function resize() {
        width = window.innerWidth;
        height = window.innerHeight;
        dpr = Math.min(window.devicePixelRatio || 1, 2);
        canvas.width = Math.round(width * dpr);
        canvas.height = Math.round(height * dpr);
        canvas.style.width = width + 'px';
        canvas.style.height = height + 'px';
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        sphereRadius = Math.max(240, Math.min(width, height) * 0.44);
    }
    resize();
    window.addEventListener('resize', resize);

    // 1. 远景背景微星（营造星辰大海的纵深）
    var bgStars = [];
    var bgCount = Math.min(280, Math.max(150, Math.round((width * height) / 5600)));
    for (var b = 0; b < bgCount; b++) {
        bgStars.push({
            x: Math.random(),
            y: Math.random(),
            r: 0.45 + Math.random() * 1.15,
            baseAlpha: 0.16 + Math.random() * 0.55,
            phase: Math.random() * Math.PI * 2,
            speed: 0.0005 + Math.random() * 0.0014,
            depth: 0.3 + Math.random() * 0.7,
            tint: b % 7 === 0 ? '253, 230, 138' : (b % 3 === 0 ? '147, 197, 253' : '226, 232, 240')
        });
    }

    // 2. 文章星座（3D 斐波那契球面均匀分布 + 微扰动）
    var stars = [];
    var totalPosts = posts.length;
    var goldenAngle = Math.PI * (3 - Math.sqrt(5));
    var maxViews = 1;
    posts.forEach(function (p) {
        if ((p.views || 0) > maxViews) maxViews = p.views;
    });

    for (var i = 0; i < totalPosts; i++) {
        var p = posts[i];
        var y = totalPosts > 1 ? 1 - (i / (totalPosts - 1)) * 2 : 0;
        var radiusAtY = Math.sqrt(Math.max(0, 1 - y * y));
        var theta = goldenAngle * i;
        // 轻微径向层次变化，形成立体星云层次感
        var radial = 0.82 + ((i * 37) % 100) / 100 * 0.34;
        var nx = Math.cos(theta) * radiusAtY * radial;
        var ny = y * 0.76 * radial;
        var nz = Math.sin(theta) * radiusAtY * radial;
        var pop = Math.log10(Math.max(10, (p.views || 0) + 10)) / Math.log10(maxViews + 10);
        var color = STAR_PALETTE[(p.cid || i) % STAR_PALETTE.length];

        stars.push({
            idx: i,
            post: p,
            x: nx,
            y: ny,
            z: nz,
            sx: 0,
            sy: 0,
            sz: 0,
            scale: 1,
            baseSize: 2.3 + pop * 2.1,
            hoverAnim: 0,
            phase: (i * 1.37) % (Math.PI * 2),
            twinkleSpeed: 0.0008 + ((i * 19) % 10) * 0.00012,
            color: color,
            neighbors: []
        });
    }

    // 预计算 3D 星座细连线（每颗星连接最近的 3 颗邻星）
    var edges = [];
    var edgeSeen = {};
    for (var a = 0; a < stars.length; a++) {
        var dists = [];
        for (var c = 0; c < stars.length; c++) {
            if (a === c) continue;
            var dx = stars[a].x - stars[c].x;
            var dy = stars[a].y - stars[c].y;
            var dz = stars[a].z - stars[c].z;
            dists.push({ idx: c, d2: dx * dx + dy * dy + dz * dz });
        }
        dists.sort(function (u, v) { return u.d2 - v.d2; });
        var k = Math.min(3, dists.length);
        for (var m = 0; m < k; m++) {
            var nb = dists[m].idx;
            var key = a < nb ? (a + ':' + nb) : (nb + ':' + a);
            if (!edgeSeen[key]) {
                edgeSeen[key] = true;
                edges.push([a, nb]);
            }
            if (stars[a].neighbors.indexOf(nb) === -1) stars[a].neighbors.push(nb);
            if (stars[nb].neighbors.indexOf(a) === -1) stars[nb].neighbors.push(a);
        }
    }

    // 3. 偶发流星
    var meteors = [];
    var nextMeteorAt = performance.now() + 2600;

    function spawnMeteor(now) {
        var angle = Math.PI * (0.14 + Math.random() * 0.14);
        meteors.push({
            x: width * (0.15 + Math.random() * 0.7),
            y: height * (0.04 + Math.random() * 0.28),
            vx: Math.cos(angle) * (9 + Math.random() * 5),
            vy: Math.sin(angle) * (9 + Math.random() * 5),
            len: 95 + Math.random() * 75,
            life: 0,
            maxLife: 48 + Math.random() * 24
        });
        nextMeteorAt = now + 4500 + Math.random() * 5500;
    }

    // 4. 旋转、交互与命中检测状态
    var rotY = 0;
    var rotX = 0.14;
    var targetParallaxX = 0;
    var targetParallaxY = 0;
    var parallaxX = 0;
    var parallaxY = 0;

    var pointerX = -9999;
    var pointerY = -9999;
    var pointerInside = false;
    var hoveredIdx = -1;
    var selectedIdx = -1;

    var isDragging = false;
    var dragMoved = false;
    var dragStartX = 0;
    var dragStartY = 0;
    var lastDragX = 0;
    var lastDragY = 0;
    var velY = 0;
    var velX = 0;

    // 点击星辰的星光扩散涟漪
    var bursts = [];

    function findHitStar(mx, my) {
        var best = -1;
        var bestScore = Infinity;
        var hitRadius = 24;
        for (var j = 0; j < stars.length; j++) {
            var s = stars[j];
            if (s.sz < -sphereRadius * 0.72) continue; // 背面极深星点不抢占前景命中
            var dx = s.sx - mx;
            var dy = s.sy - my;
            var dist = Math.sqrt(dx * dx + dy * dy);
            if (dist <= hitRadius + s.baseSize * s.scale) {
                // 优先距离更近且更靠前的星辰
                var score = dist - (s.sz / sphereRadius) * 6;
                if (score < bestScore) {
                    bestScore = score;
                    best = j;
                }
            }
        }
        return best;
    }

    function updateTooltip(star) {
        if (!tooltip) return;
        if (!star) {
            tooltip.classList.remove('is-visible');
            tooltip.hidden = true;
            return;
        }
        if (tipDot) {
            tipDot.style.background = star.color.hex;
            tipDot.style.color = star.color.hex;
        }
        if (tipCat) tipCat.textContent = star.post.category || '文章';
        if (tipDate) tipDate.textContent = star.post.date || '';
        if (tipTitle) tipTitle.textContent = star.post.title || '';
        tooltip.hidden = false;
        tooltip.classList.add('is-visible');

        var tw = tooltip.offsetWidth || 260;
        var th = tooltip.offsetHeight || 84;
        var pad = 16;
        var tx = star.sx + 20;
        var ty = star.sy - th * 0.5;
        if (tx + tw + pad > width) tx = star.sx - tw - 20;
        if (tx < pad) tx = pad;
        if (ty < 64) ty = 64;
        if (ty + th + pad > height) ty = height - th - pad;
        tooltip.style.transform = 'translate3d(' + Math.round(tx) + 'px,' + Math.round(ty) + 'px,0)';
    }

    function showMobileStar(star) {
        if (!mobileCard || !star) return;
        if (mobileCat) mobileCat.textContent = star.post.category || '文章';
        if (mobileTitle) mobileTitle.textContent = star.post.title || '';
        if (mobileLink) mobileLink.href = star.post.url;
        mobileCard.hidden = false;
    }

    canvas.addEventListener('pointerdown', function (e) {
        isDragging = true;
        dragMoved = false;
        dragStartX = lastDragX = e.clientX;
        dragStartY = lastDragY = e.clientY;
        pointerX = e.clientX;
        pointerY = e.clientY;
        pointerInside = true;
        canvas.classList.add('is-dragging');
        if (canvas.setPointerCapture) {
            try { canvas.setPointerCapture(e.pointerId); } catch (err) {}
        }
    });

    canvas.addEventListener('pointermove', function (e) {
        pointerX = e.clientX;
        pointerY = e.clientY;
        pointerInside = true;
        targetParallaxX = ((e.clientX / Math.max(1, width)) - 0.5) * 28;
        targetParallaxY = ((e.clientY / Math.max(1, height)) - 0.5) * 18;

        if (isDragging) {
            var dx = e.clientX - lastDragX;
            var dy = e.clientY - lastDragY;
            if (Math.hypot(e.clientX - dragStartX, e.clientY - dragStartY) > 6) {
                dragMoved = true;
            }
            rotY += dx * 0.005;
            rotX = Math.max(-1.05, Math.min(1.05, rotX + dy * 0.004));
            velY = dx * 0.0022;
            velX = dy * 0.0018;
            lastDragX = e.clientX;
            lastDragY = e.clientY;
        }
    });

    canvas.addEventListener('pointerup', function (e) {
        var wasMoved = dragMoved;
        isDragging = false;
        canvas.classList.remove('is-dragging');
        if (!wasMoved) {
            var hit = findHitStar(e.clientX, e.clientY);
            if (hit !== -1) {
                var targetStar = stars[hit];
                bursts.push({ x: targetStar.sx, y: targetStar.sy, r: 6, maxR: 54, alpha: 0.9, glow: targetStar.color.glow });
                if (e.pointerType === 'touch') {
                    if (selectedIdx === hit) {
                        window.location.href = targetStar.post.url;
                    } else {
                        selectedIdx = hit;
                        showMobileStar(targetStar);
                    }
                } else {
                    setTimeout(function () {
                        window.location.href = targetStar.post.url;
                    }, 150);
                }
            }
        }
    });

    canvas.addEventListener('pointerleave', function () {
        pointerInside = false;
        isDragging = false;
        hoveredIdx = -1;
        canvas.classList.remove('is-dragging');
        canvas.classList.remove('is-hovering');
        updateTooltip(null);
    });

    // 5. 渲染主循环（60fps 丝滑立体星海）
    var lastTime = performance.now();

    function drawFourPointFlare(x, y, radius, alpha, colorRgb) {
        ctx.save();
        ctx.translate(x, y);
        ctx.strokeStyle = 'rgba(' + colorRgb + ',' + alpha.toFixed(3) + ')';
        ctx.lineWidth = 1.15;
        ctx.beginPath();
        ctx.moveTo(-radius, 0);
        ctx.lineTo(radius, 0);
        ctx.moveTo(0, -radius);
        ctx.lineTo(0, radius);
        ctx.stroke();

        // 对角短芒
        var diag = radius * 0.45;
        ctx.strokeStyle = 'rgba(255,255,255,' + (alpha * 0.65).toFixed(3) + ')';
        ctx.lineWidth = 0.8;
        ctx.beginPath();
        ctx.moveTo(-diag, -diag);
        ctx.lineTo(diag, diag);
        ctx.moveTo(diag, -diag);
        ctx.lineTo(-diag, diag);
        ctx.stroke();
        ctx.restore();
    }

    function frame(now) {
        var dt = Math.min(48, Math.max(8, now - lastTime));
        lastTime = now;

        ctx.clearRect(0, 0, width, height);

        // 平滑视差
        parallaxX += (targetParallaxX - parallaxX) * 0.05;
        parallaxY += (targetParallaxY - parallaxY) * 0.05;

        // 无人操作时星空缓慢立体转动；悬停文章星辰时优雅缓停便于点击
        if (!isDragging) {
            if (!userPaused) {
                var hoverDamp = hoveredIdx !== -1 ? 0.07 : 1;
                rotY += 0.000145 * dt * hoverDamp;
                rotX += Math.sin(now * 0.00018) * 0.000018 * dt * hoverDamp;
            }
            rotY += velY;
            rotX = Math.max(-1.05, Math.min(1.05, rotX + velX));
            velY *= 0.94;
            velX *= 0.94;
        }

        // 绘制背景微星层
        for (var bi = 0; bi < bgStars.length; bi++) {
            var bs = bgStars[bi];
            var bx = (bs.x * width - parallaxX * bs.depth * 0.45 + width) % width;
            var by = (bs.y * height - parallaxY * bs.depth * 0.45 + height) % height;
            var tw = userPaused ? 1 : (0.58 + 0.42 * Math.sin(now * bs.speed + bs.phase));
            ctx.fillStyle = 'rgba(' + bs.tint + ',' + (bs.baseAlpha * tw).toFixed(3) + ')';
            ctx.beginPath();
            ctx.arc(bx, by, bs.r, 0, Math.PI * 2);
            ctx.fill();
        }

        // 偶发流星
        if (!userPaused && now >= nextMeteorAt) {
            spawnMeteor(now);
        }
        for (var mi = meteors.length - 1; mi >= 0; mi--) {
            var mt = meteors[mi];
            mt.x += mt.vx;
            mt.y += mt.vy;
            mt.life += 1;
            var prog = mt.life / mt.maxLife;
            var mAlpha = prog < 0.25 ? (prog / 0.25) : (1 - prog) / 0.75;
            var norm = Math.hypot(mt.vx, mt.vy) || 1;
            var tailX = mt.x - (mt.vx / norm) * mt.len;
            var tailY = mt.y - (mt.vy / norm) * mt.len;
            var grad = ctx.createLinearGradient(mt.x, mt.y, tailX, tailY);
            grad.addColorStop(0, 'rgba(224, 242, 254,' + (mAlpha * 0.85).toFixed(3) + ')');
            grad.addColorStop(0.35, 'rgba(147, 197, 253,' + (mAlpha * 0.35).toFixed(3) + ')');
            grad.addColorStop(1, 'rgba(59, 130, 246, 0)');
            ctx.strokeStyle = grad;
            ctx.lineWidth = 1.4;
            ctx.beginPath();
            ctx.moveTo(mt.x, mt.y);
            ctx.lineTo(tailX, tailY);
            ctx.stroke();
            if (mt.life >= mt.maxLife) {
                meteors.splice(mi, 1);
            }
        }

        // 投影 3D 文章星座到屏幕
        var cx = width * 0.5 - parallaxX * 0.35;
        var cy = height * 0.5 - parallaxY * 0.35;
        var cosY = Math.cos(rotY);
        var sinY = Math.sin(rotY);
        var cosX = Math.cos(rotX);
        var sinX = Math.sin(rotX);
        var fov = sphereRadius * 2.55;

        for (var si = 0; si < stars.length; si++) {
            var st = stars[si];
            var x1 = st.x * cosY - st.z * sinY;
            var z1 = st.x * sinY + st.z * cosY;
            var y2 = st.y * cosX - z1 * sinX;
            var z2 = st.y * sinX + z1 * cosX;

            var rz = z2 * sphereRadius;
            var persp = fov / (fov - rz);
            st.sx = cx + x1 * sphereRadius * persp * (width > height ? 1.24 : 0.96);
            st.sy = cy + y2 * sphereRadius * persp;
            st.sz = rz;
            st.scale = persp;
        }

        // 命中检测（桌面悬停）
        var activeIdx = selectedIdx;
        if (pointerInside && !isDragging) {
            hoveredIdx = findHitStar(pointerX, pointerY);
            activeIdx = hoveredIdx !== -1 ? hoveredIdx : selectedIdx;
            canvas.classList.toggle('is-hovering', hoveredIdx !== -1);
            updateTooltip(hoveredIdx !== -1 ? stars[hoveredIdx] : null);
        }

        // 平滑更新每颗星的悬停放大插值
        for (var hi = 0; hi < stars.length; hi++) {
            var targetH = hi === activeIdx ? 1 : 0;
            stars[hi].hoverAnim += (targetH - stars[hi].hoverAnim) * 0.16;
        }

        // 绘制星辰之间的细细连线
        for (var ei = 0; ei < edges.length; ei++) {
            var sA = stars[edges[ei][0]];
            var sB = stars[edges[ei][1]];
            var avgZ = (sA.sz + sB.sz) * 0.5;
            var depthNorm = Math.max(0, Math.min(1, (avgZ / sphereRadius + 1) * 0.5));
            var isLinkedActive = (activeIdx !== -1 && (edges[ei][0] === activeIdx || edges[ei][1] === activeIdx));

            var lineAlpha = isLinkedActive
                ? (0.55 + depthNorm * 0.35)
                : (0.045 + depthNorm * depthNorm * 0.16);

            ctx.strokeStyle = isLinkedActive
                ? 'rgba(147, 197, 253,' + lineAlpha.toFixed(3) + ')'
                : 'rgba(186, 230, 253,' + lineAlpha.toFixed(3) + ')';
            ctx.lineWidth = isLinkedActive ? 1.15 : 0.65;
            ctx.beginPath();
            ctx.moveTo(sA.sx, sA.sy);
            ctx.lineTo(sB.sx, sB.sy);
            ctx.stroke();
        }

        // 按深度从远到近排序绘制文章星辰
        var order = stars.slice().sort(function (u, v) { return u.sz - v.sz; });
        var activeNeighbors = activeIdx !== -1 ? stars[activeIdx].neighbors : [];

        for (var oi = 0; oi < order.length; oi++) {
            var star = order[oi];
            var depthN = Math.max(0.12, Math.min(1, (star.sz / sphereRadius + 1.08) * 0.52));
            var twinkle = userPaused ? 1 : (0.76 + 0.24 * Math.sin(now * star.twinkleSpeed + star.phase));
            var isNeighbor = activeNeighbors.indexOf(star.idx) !== -1;
            var boost = 1 + star.hoverAnim * 1.85 + (isNeighbor ? 0.32 : 0);
            var r = star.baseSize * star.scale * (0.62 + depthN * 0.55) * boost;
            var alpha = Math.min(1, (0.28 + depthN * 0.72) * twinkle + star.hoverAnim * 0.45);

            // 柔和外光晕
            var haloR = r * (3.4 + star.hoverAnim * 2.2);
            var g = ctx.createRadialGradient(star.sx, star.sy, 0, star.sx, star.sy, haloR);
            g.addColorStop(0, 'rgba(' + star.color.glow + ',' + (alpha * (0.65 + star.hoverAnim * 0.35)).toFixed(3) + ')');
            g.addColorStop(0.38, 'rgba(' + star.color.glow + ',' + (alpha * 0.22).toFixed(3) + ')');
            g.addColorStop(1, 'rgba(' + star.color.glow + ', 0)');
            ctx.fillStyle = g;
            ctx.beginPath();
            ctx.arc(star.sx, star.sy, haloR, 0, Math.PI * 2);
            ctx.fill();

            // 星核
            ctx.fillStyle = star.color.core;
            ctx.globalAlpha = alpha;
            ctx.beginPath();
            ctx.arc(star.sx, star.sy, Math.max(1.1, r * 0.72), 0, Math.PI * 2);
            ctx.fill();
            ctx.globalAlpha = 1;

            // 悬停或一等星闪烁星芒与光环
            if (star.hoverAnim > 0.05) {
                drawFourPointFlare(star.sx, star.sy, r * 3.1, star.hoverAnim * 0.92, star.color.glow);
                ctx.strokeStyle = 'rgba(' + star.color.glow + ',' + (star.hoverAnim * 0.65).toFixed(3) + ')';
                ctx.lineWidth = 1;
                ctx.beginPath();
                ctx.arc(star.sx, star.sy, r * 2.15 + Math.sin(now * 0.006) * 1.5, 0, Math.PI * 2);
                ctx.stroke();
            } else if (depthN > 0.82 && star.baseSize > 3.4) {
                drawFourPointFlare(star.sx, star.sy, r * 1.9, alpha * 0.32, star.color.glow);
            }
        }

        // 点击涟漪动画
        for (var bi2 = bursts.length - 1; bi2 >= 0; bi2--) {
            var br = bursts[bi2];
            br.r += (br.maxR - br.r) * 0.16;
            br.alpha *= 0.88;
            ctx.strokeStyle = 'rgba(' + br.glow + ',' + br.alpha.toFixed(3) + ')';
            ctx.lineWidth = 1.5;
            ctx.beginPath();
            ctx.arc(br.x, br.y, br.r, 0, Math.PI * 2);
            ctx.stroke();
            if (br.alpha < 0.04) bursts.splice(bi2, 1);
        }

        requestAnimationFrame(frame);
    }

    requestAnimationFrame(frame);
})();

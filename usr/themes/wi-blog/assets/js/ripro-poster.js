/**
 * WiBlog 文章分享海报独立按需引擎（ripro-poster.js -> poster.min.js）
 * 零外部 CDN / 零第三方依赖 · 仅在用户点击「分享海报」按钮时动态加载。
 *
 * 包含：
 * 1. ISO/IEC 18004 QR Code 矩阵编码器（UTF-8 Byte 模式，Level M，Versions 1-12）
 * 2. 640px 宽 HTML5 Canvas 精致分享海报绘制、预览弹窗、PNG 下载与复制链接
 */
(function () {
    'use strict';

    function buildActionUrl(doName, query) {
        var base = (window.WiBlogConfig && window.WiBlogConfig.actionUrl)
            ? String(window.WiBlogConfig.actionUrl)
            : '/action/wiadmin';
        var clean = base.replace(/\/+$/, '');
        var sep = clean.indexOf('?') === -1 ? '?' : '&';
        var url = clean + sep + 'do=' + encodeURIComponent(doName);
        if (query) {
            url += '&' + query;
        }
        return url;
    }

    function showToast(message) {
        if (window.WiPostUtil && typeof window.WiPostUtil.showToast === 'function') {
            window.WiPostUtil.showToast(message);
            return;
        }
        if (!message || !document.body) {
            return;
        }
        var toastNode = document.querySelector('.wi-post-toast');
        if (!toastNode) {
            toastNode = document.createElement('div');
            toastNode.className = 'wi-post-toast';
            toastNode.setAttribute('role', 'status');
            toastNode.setAttribute('aria-live', 'polite');
            document.body.appendChild(toastNode);
        }
        toastNode.textContent = String(message);
        window.requestAnimationFrame(function () {
            toastNode.classList.add('is-visible');
        });
        window.setTimeout(function () {
            toastNode.classList.remove('is-visible');
        }, 2300);
    }

    function copyText(text, callback) {
        if (window.WiPostUtil && typeof window.WiPostUtil.copyText === 'function') {
            window.WiPostUtil.copyText(text, callback);
            return;
        }
        function fallback() {
            var body = document.body;
            if (!body || typeof document.execCommand !== 'function') {
                callback(false);
                return;
            }
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('aria-hidden', 'true');
            ta.style.cssText = 'position:fixed;left:-9999px;top:0;width:1px;height:1px;opacity:0;pointer-events:none;';
            body.appendChild(ta);
            var ok = false;
            try {
                ta.focus();
                ta.select();
                ok = !!document.execCommand('copy');
            } catch (e) {
                ok = false;
            }
            body.removeChild(ta);
            callback(ok);
        }

        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            navigator.clipboard.writeText(text).then(function () {
                callback(true);
            }, fallback);
        } else {
            fallback();
        }
    }

    /* =================================================================
     * 1. 纯前端零外部依赖 QR Code 矩阵编码器（ISO/IEC 18004, Byte, Level M）
     * ================================================================= */
    var QR = (function () {
        var EXP = new Uint8Array(512);
        var LOG = new Uint8Array(256);
        (function initGf() {
            var x = 1;
            for (var i = 0; i < 255; i++) {
                EXP[i] = x;
                LOG[x] = i;
                x <<= 1;
                if (x & 0x100) {
                    x ^= 0x11d;
                }
            }
            for (var j = 255; j < 512; j++) {
                EXP[j] = EXP[j - 255];
            }
        })();

        function gfMul(a, b) {
            if (a === 0 || b === 0) return 0;
            return EXP[LOG[a] + LOG[b]];
        }

        function rsGeneratorPoly(degree) {
            var poly = [1];
            for (var i = 0; i < degree; i++) {
                var next = new Array(poly.length + 1).fill(0);
                var root = EXP[i];
                for (var j = 0; j < poly.length; j++) {
                    next[j] ^= poly[j];
                    next[j + 1] ^= gfMul(poly[j], root);
                }
                poly = next;
            }
            return poly;
        }

        function rsRemainder(data, ecCount) {
            var gen = rsGeneratorPoly(ecCount);
            var rem = new Array(ecCount).fill(0);
            for (var i = 0; i < data.length; i++) {
                var factor = data[i] ^ rem[0];
                rem.shift();
                rem.push(0);
                if (factor !== 0) {
                    for (var j = 0; j < ecCount; j++) {
                        rem[j] ^= gfMul(gen[j + 1], factor);
                    }
                }
            }
            return rem;
        }

        var VERSION_M = [
            null,
            [16, 10, 1, 16, 0, 0],
            [28, 16, 1, 28, 0, 0],
            [44, 26, 1, 44, 0, 0],
            [64, 18, 2, 32, 0, 0],
            [86, 24, 2, 43, 0, 0],
            [108, 16, 4, 27, 0, 0],
            [124, 18, 4, 31, 0, 0],
            [154, 22, 2, 38, 2, 39],
            [182, 22, 3, 36, 2, 37],
            [216, 26, 4, 43, 1, 44],
            [254, 30, 1, 50, 4, 51],
            [290, 22, 6, 36, 2, 37]
        ];

        var ALIGN_COORDS = [
            null,
            [],
            [6, 18],
            [6, 22],
            [6, 26],
            [6, 30],
            [6, 34],
            [6, 22, 38],
            [6, 24, 42],
            [6, 26, 46],
            [6, 28, 50],
            [6, 30, 54],
            [6, 32, 58]
        ];

        function toUtf8Bytes(str) {
            if (typeof TextEncoder === 'function') {
                return Array.from(new TextEncoder().encode(str));
            }
            var bytes = [];
            for (var i = 0; i < str.length; i++) {
                var c = str.charCodeAt(i);
                if (c < 0x80) {
                    bytes.push(c);
                } else if (c < 0x800) {
                    bytes.push(0xc0 | (c >> 6), 0x80 | (c & 0x3f));
                } else if (c >= 0xd800 && c <= 0xdbff && i + 1 < str.length) {
                    var c2 = str.charCodeAt(++i);
                    var cp = ((c - 0xd800) << 10) + (c2 - 0xdc00) + 0x10000;
                    bytes.push(
                        0xf0 | (cp >> 18),
                        0x80 | ((cp >> 12) & 0x3f),
                        0x80 | ((cp >> 6) & 0x3f),
                        0x80 | (cp & 0x3f)
                    );
                } else {
                    bytes.push(0xe0 | (c >> 12), 0x80 | ((c >> 6) & 0x3f), 0x80 | (c & 0x3f));
                }
            }
            return bytes;
        }

        function pickVersion(byteLen) {
            for (var v = 1; v <= 12; v++) {
                var headerBits = 4 + (v <= 9 ? 8 : 16);
                if (headerBits + byteLen * 8 <= VERSION_M[v][0] * 8) {
                    return v;
                }
            }
            return 12;
        }

        function buildCodewords(bytes, version) {
            var spec = VERSION_M[version];
            var totalData = spec[0];
            var ecPerBlock = spec[1];
            var g1Blocks = spec[2];
            var g1Data = spec[3];
            var g2Blocks = spec[4];
            var g2Data = spec[5];

            var countBits = version <= 9 ? 8 : 16;
            var maxBytes = Math.floor((totalData * 8 - 4 - countBits) / 8);
            var payload = bytes.length > maxBytes ? bytes.slice(0, maxBytes) : bytes;

            var bits = [];
            function pushBits(val, len) {
                for (var i = len - 1; i >= 0; i--) {
                    bits.push((val >> i) & 1);
                }
            }

            pushBits(4, 4);
            pushBits(payload.length, countBits);
            for (var i = 0; i < payload.length; i++) {
                pushBits(payload[i], 8);
            }
            var termLen = Math.min(4, totalData * 8 - bits.length);
            pushBits(0, termLen);
            while (bits.length % 8 !== 0) {
                bits.push(0);
            }

            var dataCw = [];
            for (var b = 0; b < bits.length; b += 8) {
                var byteVal = 0;
                for (var k = 0; k < 8; k++) {
                    byteVal = (byteVal << 1) | bits[b + k];
                }
                dataCw.push(byteVal);
            }

            var padToggle = 0;
            while (dataCw.length < totalData) {
                dataCw.push(padToggle === 0 ? 0xec : 0x11);
                padToggle ^= 1;
            }

            var dataBlocks = [];
            var ecBlocks = [];
            var offset = 0;
            for (var b1 = 0; b1 < g1Blocks; b1++) {
                var blk1 = dataCw.slice(offset, offset + g1Data);
                offset += g1Data;
                dataBlocks.push(blk1);
                ecBlocks.push(rsRemainder(blk1, ecPerBlock));
            }
            for (var b2 = 0; b2 < g2Blocks; b2++) {
                var blk2 = dataCw.slice(offset, offset + g2Data);
                offset += g2Data;
                dataBlocks.push(blk2);
                ecBlocks.push(rsRemainder(blk2, ecPerBlock));
            }

            var result = [];
            var maxDataLen = Math.max(g1Data, g2Data);
            for (var d = 0; d < maxDataLen; d++) {
                for (var bi = 0; bi < dataBlocks.length; bi++) {
                    if (d < dataBlocks[bi].length) {
                        result.push(dataBlocks[bi][d]);
                    }
                }
            }
            for (var e = 0; e < ecPerBlock; e++) {
                for (var ei = 0; ei < ecBlocks.length; ei++) {
                    result.push(ecBlocks[ei][e]);
                }
            }
            return result;
        }

        function formatInfoBits(mask) {
            var data = (0 << 3) | (mask & 7);
            var rem = data;
            for (var i = 0; i < 10; i++) {
                rem = (rem << 1) ^ ((rem >> 9) * 0x537);
            }
            return ((data << 10) | rem) ^ 0x5412;
        }

        function versionInfoBits(version) {
            var rem = version;
            for (var i = 0; i < 12; i++) {
                rem = (rem << 1) ^ ((rem >> 11) * 0x1f25);
            }
            return (version << 12) | rem;
        }

        function maskCondition(mask, r, c) {
            switch (mask) {
                case 0: return (r + c) % 2 === 0;
                case 1: return r % 2 === 0;
                case 2: return c % 3 === 0;
                case 3: return (r + c) % 3 === 0;
                case 4: return (Math.floor(r / 2) + Math.floor(c / 3)) % 2 === 0;
                case 5: return ((r * c) % 2) + ((r * c) % 3) === 0;
                case 6: return (((r * c) % 2) + ((r * c) % 3)) % 2 === 0;
                case 7: return (((r + c) % 2) + ((r * c) % 3)) % 2 === 0;
                default: return false;
            }
        }

        function createBaseMatrix(version) {
            var size = 17 + version * 4;
            var modules = [];
            var isFunc = [];
            for (var r = 0; r < size; r++) {
                modules.push(new Uint8Array(size));
                isFunc.push(new Uint8Array(size));
            }

            function setFunc(r, c, dark) {
                if (r < 0 || c < 0 || r >= size || c >= size) return;
                modules[r][c] = dark ? 1 : 0;
                isFunc[r][c] = 1;
            }

            function drawFinder(top, left) {
                for (var dr = -1; dr <= 7; dr++) {
                    for (var dc = -1; dc <= 7; dc++) {
                        var rr = top + dr;
                        var cc = left + dc;
                        if (rr < 0 || cc < 0 || rr >= size || cc >= size) continue;
                        var dist = Math.max(Math.abs(dr - 3), Math.abs(dc - 3));
                        var dark = (dist !== 2 && dist !== 4);
                        setFunc(rr, cc, dark);
                    }
                }
            }

            drawFinder(0, 0);
            drawFinder(0, size - 7);
            drawFinder(size - 7, 0);

            for (var t = 8; t < size - 8; t++) {
                setFunc(6, t, t % 2 === 0);
                setFunc(t, 6, t % 2 === 0);
            }

            var coords = ALIGN_COORDS[version];
            for (var ai = 0; ai < coords.length; ai++) {
                for (var aj = 0; aj < coords.length; aj++) {
                    var ar = coords[ai];
                    var ac = coords[aj];
                    if ((ar <= 8 && ac <= 8) || (ar <= 8 && ac >= size - 9) || (ar >= size - 9 && ac <= 8)) {
                        continue;
                    }
                    for (var dr = -2; dr <= 2; dr++) {
                        for (var dc = -2; dc <= 2; dc++) {
                            var d = Math.max(Math.abs(dr), Math.abs(dc));
                            setFunc(ar + dr, ac + dc, d !== 1);
                        }
                    }
                }
            }

            setFunc(size - 8, 8, true);
            for (var f = 0; f < 9; f++) {
                if (f !== 6) {
                    setFunc(8, f, false);
                    setFunc(f, 8, false);
                }
            }
            for (var f2 = 0; f2 < 8; f2++) {
                setFunc(8, size - 1 - f2, false);
                if (f2 < 7) {
                    setFunc(size - 1 - f2, 8, false);
                }
            }

            if (version >= 7) {
                var vBits = versionInfoBits(version);
                for (var vi = 0; vi < 18; vi++) {
                    var bit = (vBits >> vi) & 1;
                    var vr = size - 11 + (vi % 3);
                    var vc = Math.floor(vi / 3);
                    setFunc(vr, vc, bit === 1);
                    setFunc(vc, vr, bit === 1);
                }
            }

            return { size: size, modules: modules, isFunc: isFunc };
        }

        function writeFormatBits(modules, size, mask) {
            var bits = formatInfoBits(mask);
            var topLeftRow8 = [0, 1, 2, 3, 4, 5, 7, 8];
            var topLeftCol8 = [7, 5, 4, 3, 2, 1, 0];
            for (var i = 0; i < 8; i++) {
                modules[8][topLeftRow8[i]] = (bits >> (14 - i)) & 1;
            }
            for (var j = 0; j < 7; j++) {
                modules[topLeftCol8[j]][8] = (bits >> (6 - j)) & 1;
            }
            for (var k = 0; k < 7; k++) {
                modules[size - 1 - k][8] = (bits >> (14 - k)) & 1;
            }
            for (var m = 0; m < 8; m++) {
                modules[8][size - 8 + m] = (bits >> (7 - m)) & 1;
            }
            modules[size - 8][8] = 1;
        }

        function placeData(base, codewords) {
            var size = base.size;
            var modules = base.modules;
            var isFunc = base.isFunc;
            var bitIdx = 0;
            var totalBits = codewords.length * 8;
            var upward = true;

            for (var right = size - 1; right >= 1; right -= 2) {
                if (right === 6) {
                    right = 5;
                }
                for (var step = 0; step < size; step++) {
                    var r = upward ? (size - 1 - step) : step;
                    for (var dx = 0; dx < 2; dx++) {
                        var c = right - dx;
                        if (isFunc[r][c]) {
                            continue;
                        }
                        var dark = 0;
                        if (bitIdx < totalBits) {
                            dark = (codewords[bitIdx >> 3] >> (7 - (bitIdx & 7))) & 1;
                            bitIdx++;
                        }
                        modules[r][c] = dark;
                    }
                }
                upward = !upward;
            }
        }

        function evaluatePenalty(modules, size) {
            var penalty = 0;
            var darkCount = 0;

            for (var r = 0; r < size; r++) {
                var runRow = 1;
                var runCol = 1;
                darkCount += modules[r][0];
                for (var c = 1; c < size; c++) {
                    darkCount += modules[r][c];
                    if (modules[r][c] === modules[r][c - 1]) {
                        runRow++;
                        if (runRow === 5) penalty += 3;
                        else if (runRow > 5) penalty += 1;
                    } else {
                        runRow = 1;
                    }
                    if (modules[c][r] === modules[c - 1][r]) {
                        runCol++;
                        if (runCol === 5) penalty += 3;
                        else if (runCol > 5) penalty += 1;
                    } else {
                        runCol = 1;
                    }
                }
            }

            for (var r2 = 0; r2 < size - 1; r2++) {
                for (var c2 = 0; c2 < size - 1; c2++) {
                    var v = modules[r2][c2];
                    if (v === modules[r2][c2 + 1] && v === modules[r2 + 1][c2] && v === modules[r2 + 1][c2 + 1]) {
                        penalty += 3;
                    }
                }
            }

            var ratio = (darkCount * 100) / (size * size);
            penalty += Math.floor(Math.abs(ratio - 50) / 5) * 10;
            return penalty;
        }

        function encode(text) {
            var bytes = toUtf8Bytes(String(text || ''));
            var version = pickVersion(bytes.length);
            var codewords = buildCodewords(bytes, version);
            var base = createBaseMatrix(version);
            placeData(base, codewords);

            var size = base.size;
            var bestMask = 0;
            var bestPenalty = Infinity;
            var bestMatrix = null;

            for (var mask = 0; mask < 8; mask++) {
                var cand = [];
                for (var r = 0; r < size; r++) {
                    var row = new Uint8Array(base.modules[r]);
                    for (var c = 0; c < size; c++) {
                        if (!base.isFunc[r][c] && maskCondition(mask, r, c)) {
                            row[c] ^= 1;
                        }
                    }
                    cand.push(row);
                }
                writeFormatBits(cand, size, mask);
                var p = evaluatePenalty(cand, size);
                if (p < bestPenalty) {
                    bestPenalty = p;
                    bestMask = mask;
                    bestMatrix = cand;
                }
            }

            return { size: size, version: version, mask: bestMask, modules: bestMatrix };
        }

        return { encode: encode };
    })();

    /* =================================================================
     * 2. 640px 宽 HTML5 Canvas 分享海报绘制与弹窗交互
     * ================================================================= */
    var modal = null;
    var stageEl = null;
    var downloadBtn = null;
    var copyLinkBtn = null;
    var currentDataUrl = '';
    var currentShareUrl = '';
    var currentCid = 0;
    var prevOverflow = '';
    var posterCache = {};

    function loadImageSafe(url) {
        return new Promise(function (resolve) {
            if (!url) {
                resolve(null);
                return;
            }
            var img = new Image();
            var settled = false;
            var timer = window.setTimeout(function () {
                if (!settled) {
                    settled = true;
                    resolve(null);
                }
            }, 6000);

            img.crossOrigin = 'anonymous';
            img.onload = function () {
                if (settled) return;
                settled = true;
                window.clearTimeout(timer);
                resolve(img.naturalWidth > 0 ? img : null);
            };
            img.onerror = function () {
                if (settled) return;
                settled = true;
                window.clearTimeout(timer);
                resolve(null);
            };
            img.src = url;
        });
    }

    function wrapCanvasLines(ctx, text, maxWidth, maxLines) {
        var clean = String(text || '').replace(/\s+/g, ' ').trim();
        if (!clean) {
            return [];
        }
        var lines = [];
        var current = '';
        for (var i = 0; i < clean.length; i++) {
            var ch = clean.charAt(i);
            var test = current + ch;
            if (ctx.measureText(test).width > maxWidth && current.length > 0) {
                lines.push(current);
                current = ch;
                if (lines.length >= maxLines) {
                    break;
                }
            } else {
                current = test;
            }
        }
        if (lines.length < maxLines && current) {
            lines.push(current);
        } else if (lines.length === maxLines && clean.length > lines.join('').length) {
            var last = lines[maxLines - 1];
            while (last.length > 1 && ctx.measureText(last + '…').width > maxWidth) {
                last = last.slice(0, -1);
            }
            lines[maxLines - 1] = last + '…';
        }
        return lines;
    }

    function drawRoundedRect(ctx, x, y, w, h, r) {
        var rad = Math.min(r, w / 2, h / 2);
        ctx.beginPath();
        ctx.moveTo(x + rad, y);
        ctx.arcTo(x + w, y, x + w, y + h, rad);
        ctx.arcTo(x + w, y + h, x, y + h, rad);
        ctx.arcTo(x, y + h, x, y, rad);
        ctx.arcTo(x, y, x + w, y, rad);
        ctx.closePath();
    }

    function renderPosterCanvas(data, coverImg, logoImg) {
        var W = 640;
        var PAD = 38;
        var INNER_W = W - PAD * 2;
        var COVER_H = 340;
        var FONT_STACK = '-apple-system, BlinkMacSystemFont, "PingFang SC", "Microsoft YaHei", "Noto Sans SC", sans-serif';

        var probeCanvas = document.createElement('canvas');
        probeCanvas.width = W;
        probeCanvas.height = 100;
        var pCtx = probeCanvas.getContext('2d');

        pCtx.font = '700 28px ' + FONT_STACK;
        var titleLines = wrapCanvasLines(pCtx, data.title || document.title, INNER_W, 3);
        if (!titleLines.length) {
            titleLines = ['精选文章'];
        }

        pCtx.font = '400 16px ' + FONT_STACK;
        var excerptLines = wrapCanvasLines(pCtx, data.excerpt || '', INNER_W, 3);

        var titleH = titleLines.length * 40;
        var excerptH = excerptLines.length > 0 ? (excerptLines.length * 27 + 16) : 0;
        var FOOTER_H = 158;
        var H = COVER_H + 34 + titleH + excerptH + 28 + FOOTER_H;

        var canvas = document.createElement('canvas');
        canvas.width = W;
        canvas.height = H;
        var ctx = canvas.getContext('2d');

        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, W, H);

        ctx.save();
        ctx.beginPath();
        ctx.rect(0, 0, W, COVER_H);
        ctx.clip();

        if (coverImg) {
            var imgRatio = coverImg.naturalWidth / coverImg.naturalHeight;
            var boxRatio = W / COVER_H;
            var dw = W;
            var dh = COVER_H;
            var dx = 0;
            var dy = 0;
            if (imgRatio > boxRatio) {
                dh = COVER_H;
                dw = COVER_H * imgRatio;
                dx = (W - dw) / 2;
            } else {
                dw = W;
                dh = W / imgRatio;
                dy = (COVER_H - dh) / 2;
            }
            ctx.drawImage(coverImg, dx, dy, dw, dh);
        } else {
            var grad = ctx.createLinearGradient(0, 0, W, COVER_H);
            grad.addColorStop(0, '#0f172a');
            grad.addColorStop(0.55, '#1e3a8a');
            grad.addColorStop(1, '#2563eb');
            ctx.fillStyle = grad;
            ctx.fillRect(0, 0, W, COVER_H);

            ctx.fillStyle = 'rgba(255, 255, 255, 0.08)';
            ctx.beginPath();
            ctx.arc(W - 70, 68, 120, 0, Math.PI * 2);
            ctx.fill();
            ctx.beginPath();
            ctx.arc(96, COVER_H - 30, 90, 0, Math.PI * 2);
            ctx.fill();
        }

        var scrim = ctx.createLinearGradient(0, COVER_H - 130, 0, COVER_H);
        scrim.addColorStop(0, 'rgba(15, 23, 42, 0)');
        scrim.addColorStop(1, 'rgba(15, 23, 42, 0.72)');
        ctx.fillStyle = scrim;
        ctx.fillRect(0, COVER_H - 130, W, 130);

        var dayStr = String(data.date_day || ('0' + new Date().getDate()).slice(-2));
        var ymStr = String(data.date_ym || (new Date().getFullYear() + '/' + ('0' + (new Date().getMonth() + 1)).slice(-2)));
        ctx.fillStyle = 'rgba(15, 23, 42, 0.56)';
        drawRoundedRect(ctx, PAD, COVER_H - 94, 96, 68, 10);
        ctx.fill();
        ctx.strokeStyle = 'rgba(255, 255, 255, 0.35)';
        ctx.lineWidth = 1.5;
        ctx.stroke();

        ctx.fillStyle = '#ffffff';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'top';
        ctx.font = '700 30px ' + FONT_STACK;
        ctx.fillText(dayStr, PAD + 48, COVER_H - 86);
        ctx.fillStyle = 'rgba(226, 232, 240, 0.92)';
        ctx.font = '500 12px ' + FONT_STACK;
        ctx.fillText(ymStr, PAD + 48, COVER_H - 48);
        ctx.restore();

        var curY = COVER_H + 34;
        ctx.textAlign = 'left';
        ctx.textBaseline = 'top';
        ctx.fillStyle = '#18181b';
        ctx.font = '700 28px ' + FONT_STACK;
        for (var ti = 0; ti < titleLines.length; ti++) {
            ctx.fillText(titleLines[ti], PAD, curY);
            curY += 40;
        }

        if (excerptLines.length > 0) {
            curY += 12;
            ctx.fillStyle = '#52525b';
            ctx.font = '400 16px ' + FONT_STACK;
            for (var ei = 0; ei < excerptLines.length; ei++) {
                ctx.fillText(excerptLines[ei], PAD, curY);
                curY += 27;
            }
        }

        curY += 24;
        ctx.save();
        ctx.strokeStyle = '#e4e4e7';
        ctx.lineWidth = 1.5;
        ctx.setLineDash([6, 6]);
        ctx.beginPath();
        ctx.moveTo(PAD, curY);
        ctx.lineTo(W - PAD, curY);
        ctx.stroke();
        ctx.restore();

        var footTop = curY + 22;
        var qrBoxSize = 114;
        var qrX = W - PAD - qrBoxSize;
        var qrY = footTop;

        var textX = PAD;
        if (logoImg) {
            ctx.save();
            drawRoundedRect(ctx, PAD, footTop + 6, 46, 46, 10);
            ctx.clip();
            ctx.drawImage(logoImg, PAD, footTop + 6, 46, 46);
            ctx.restore();
            textX = PAD + 58;
        } else {
            var siteInitial = String(data.site_name || 'W').trim().charAt(0).toUpperCase() || 'W';
            ctx.fillStyle = '#2563eb';
            drawRoundedRect(ctx, PAD, footTop + 6, 46, 46, 10);
            ctx.fill();
            ctx.fillStyle = '#ffffff';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.font = '700 22px ' + FONT_STACK;
            ctx.fillText(siteInitial, PAD + 23, footTop + 29);
            textX = PAD + 58;
        }

        var leftMaxW = qrX - textX - 20;
        ctx.textAlign = 'left';
        ctx.textBaseline = 'top';
        ctx.fillStyle = '#18181b';
        ctx.font = '700 19px ' + FONT_STACK;
        var siteNameLine = wrapCanvasLines(ctx, data.site_name || document.title, leftMaxW, 1)[0] || '';
        ctx.fillText(siteNameLine, textX, footTop + 8);

        ctx.fillStyle = '#71717a';
        ctx.font = '400 13.5px ' + FONT_STACK;
        var siteDescLine = wrapCanvasLines(ctx, data.site_desc || '扫描右侧二维码阅读全文', leftMaxW, 1)[0] || '';
        ctx.fillText(siteDescLine, textX, footTop + 36);

        ctx.fillStyle = '#eff6ff';
        drawRoundedRect(ctx, PAD, footTop + 74, Math.min(246, qrX - PAD - 20), 32, 6);
        ctx.fill();
        ctx.fillStyle = '#2563eb';
        ctx.font = '600 13px ' + FONT_STACK;
        ctx.fillText('长按保存或微信扫码阅读全文', PAD + 14, footTop + 83);

        ctx.fillStyle = '#ffffff';
        drawRoundedRect(ctx, qrX - 4, qrY - 4, qrBoxSize + 8, qrBoxSize + 8, 8);
        ctx.fill();
        ctx.strokeStyle = '#e4e4e7';
        ctx.lineWidth = 1;
        ctx.stroke();

        var qrData = QR.encode(data.url || window.location.href);
        var quiet = 2;
        var totalMods = qrData.size + quiet * 2;
        var modSize = qrBoxSize / totalMods;
        ctx.fillStyle = '#111827';
        for (var r = 0; r < qrData.size; r++) {
            for (var c = 0; c < qrData.size; c++) {
                if (qrData.modules[r][c]) {
                    var px = Math.floor(qrX + (c + quiet) * modSize);
                    var py = Math.floor(qrY + (r + quiet) * modSize);
                    var pw = Math.ceil(qrX + (c + quiet + 1) * modSize) - px;
                    var ph = Math.ceil(qrY + (r + quiet + 1) * modSize) - py;
                    ctx.fillRect(px, py, pw, ph);
                }
            }
        }

        return canvas;
    }

    function safeExportPng(data, coverImg, logoImg) {
        try {
            return renderPosterCanvas(data, coverImg, logoImg).toDataURL('image/png');
        } catch (err) {
            try {
                return renderPosterCanvas(data, null, logoImg).toDataURL('image/png');
            } catch (err2) {
                return renderPosterCanvas(data, null, null).toDataURL('image/png');
            }
        }
    }

    function collectFallbackShareData(btn) {
        var metaDesc = document.querySelector('meta[name="description"]');
        var coverImgEl = document.querySelector('.post-cover img, .post-resource-hero-media img, .entry-content img');
        var logoEl = document.querySelector('.site-logo img, .brand img, .footer-logo img');
        var now = new Date();
        return {
            title: (btn.getAttribute('data-poster-title') || document.title || '').trim(),
            excerpt: metaDesc ? (metaDesc.getAttribute('content') || '').trim() : '',
            date_day: ('0' + now.getDate()).slice(-2),
            date_ym: now.getFullYear() + '/' + ('0' + (now.getMonth() + 1)).slice(-2),
            url: (btn.getAttribute('data-poster-url') || window.location.href).trim(),
            cover: coverImgEl ? (coverImgEl.currentSrc || coverImgEl.getAttribute('src') || '') : '',
            logo: logoEl ? (logoEl.currentSrc || logoEl.getAttribute('src') || '') : '',
            site_name: (document.querySelector('.brand span, .site-title') || {}).textContent || window.location.hostname,
            site_desc: '扫描右侧二维码阅读全文'
        };
    }

    function closeModal() {
        if (!modal || modal.hidden) {
            return;
        }
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        modal.hidden = true;
        document.body.style.overflow = prevOverflow;
    }

    function ensureModal() {
        if (modal) {
            return;
        }
        modal = document.createElement('div');
        modal.className = 'wi-poster-modal';
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('aria-label', '文章分享海报');
        modal.setAttribute('aria-hidden', 'true');
        modal.hidden = true;

        modal.innerHTML =
            '<div class="wi-poster-backdrop" data-poster-close></div>' +
            '<div class="wi-poster-dialog">' +
                '<div class="wi-poster-head">' +
                    '<h3 class="wi-poster-title">生成分享海报</h3>' +
                    '<button type="button" class="wi-poster-close" data-poster-close aria-label="关闭弹窗">×</button>' +
                '</div>' +
                '<div class="wi-poster-stage" data-poster-stage></div>' +
                '<div class="wi-poster-foot">' +
                    '<button type="button" class="btn btn-primary btn-sm" data-poster-download disabled>下载 PNG 海报</button>' +
                    '<button type="button" class="btn btn-ghost btn-sm" data-poster-copy>复制文章链接</button>' +
                '</div>' +
            '</div>';

        document.body.appendChild(modal);
        stageEl = modal.querySelector('[data-poster-stage]');
        downloadBtn = modal.querySelector('[data-poster-download]');
        copyLinkBtn = modal.querySelector('[data-poster-copy]');

        modal.addEventListener('click', function (ev) {
            if (ev.target.closest('[data-poster-close]')) {
                closeModal();
            }
        });

        downloadBtn.addEventListener('click', function () {
            if (!currentDataUrl) {
                return;
            }
            var a = document.createElement('a');
            a.href = currentDataUrl;
            a.download = 'poster-' + (currentCid || 'share') + '.png';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            showToast('海报 PNG 已开始下载');
        });

        copyLinkBtn.addEventListener('click', function () {
            var targetUrl = currentShareUrl || window.location.href;
            copyText(targetUrl, function (ok) {
                showToast(ok ? '文章链接已复制' : '复制失败，请手动复制地址栏');
            });
        });

        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape' && modal && !modal.hidden) {
                ev.preventDefault();
                closeModal();
            }
        });
    }

    function showLoading() {
        stageEl.innerHTML =
            '<div class="wi-poster-loading">' +
                '<span class="wi-poster-spinner" aria-hidden="true"></span>' +
                '<span>正在绘制高清分享海报…</span>' +
            '</div>';
        downloadBtn.disabled = true;
    }

    function showRenderedPoster(dataUrl) {
        currentDataUrl = dataUrl;
        stageEl.innerHTML = '';
        var img = document.createElement('img');
        img.className = 'wi-poster-preview-img';
        img.src = dataUrl;
        img.alt = '文章分享海报预览';
        stageEl.appendChild(img);

        var hint = document.createElement('p');
        hint.className = 'wi-poster-hint';
        hint.textContent = '点击下方按钮保存高清 640px 海报，手机端亦可长按图片保存';
        stageEl.appendChild(hint);

        downloadBtn.disabled = false;
    }

    function openPosterFor(btn) {
        var cid = parseInt(btn.getAttribute('data-poster-cid') || '0', 10);
        currentCid = cid;
        currentShareUrl = (btn.getAttribute('data-poster-url') || window.location.href).trim();

        ensureModal();
        prevOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        window.requestAnimationFrame(function () {
            modal.classList.add('is-open');
        });

        if (cid > 0 && posterCache[cid]) {
            currentShareUrl = posterCache[cid].url;
            showRenderedPoster(posterCache[cid].dataUrl);
            return;
        }

        showLoading();
        var fallbackData = collectFallbackShareData(btn);

        var fetchPromise = (cid > 0 && typeof window.fetch === 'function')
            ? window.fetch(buildActionUrl('post-share-data', 'cid=' + encodeURIComponent(String(cid))), {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            }).then(function (r) {
                return r.ok ? r.json() : null;
            }).catch(function () {
                return null;
            })
            : Promise.resolve(null);

        fetchPromise.then(function (respData) {
            var shareData = (respData && respData.ok)
                ? Object.assign({}, fallbackData, respData)
                : fallbackData;
            currentShareUrl = shareData.url || currentShareUrl;

            return Promise.all([
                loadImageSafe(shareData.cover || ''),
                loadImageSafe(shareData.logo || '')
            ]).then(function (imgs) {
                var dataUrl = safeExportPng(shareData, imgs[0], imgs[1]);
                if (cid > 0) {
                    posterCache[cid] = { dataUrl: dataUrl, url: currentShareUrl };
                }
                showRenderedPoster(dataUrl);
            });
        }).catch(function () {
            stageEl.innerHTML = '<p class="wi-poster-error">海报生成失败，请刷新页面后重试。</p>';
            downloadBtn.disabled = true;
        });
    }

    window.WiSharePoster = {
        open: openPosterFor,
        close: closeModal
    };
})();

/**
 * WiBlog 文章页增强脚本（post-enhance.js）
 * 零外部 CDN / 零第三方依赖 · 仅在文章页与独立页按需加载
 *
 * 功能：
 * 1. 本地词法代码语法高亮 + 语言顶栏 + 一键复制 + 超 24 行自动折叠
 * 2. 正文图片灯箱 Lightbox（缩放 / 多图切换 / 键盘 / 图注）
 * 3. 移动端目录悬浮按钮与抽屉（复用 #postTocList）
 * 4. 文章免登录「有用 / 点赞」异步交互
 */
(function () {
    'use strict';

    const reduceMotionQuery = typeof window.matchMedia === 'function'
        ? window.matchMedia('(prefers-reduced-motion: reduce)')
        : null;

    function prefersReducedMotion() {
        return !!(reduceMotionQuery && reduceMotionQuery.matches);
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function copyText(text, callback) {
        function fallback() {
            const body = document.body;
            if (!body || typeof document.execCommand !== 'function') {
                callback(false);
                return;
            }
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('aria-hidden', 'true');
            ta.style.cssText = 'position:fixed;left:-9999px;top:0;width:1px;height:1px;opacity:0;pointer-events:none;';
            body.appendChild(ta);
            let ok = false;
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
     * 1. 本地轻量词法高亮 + 语言顶栏 + 复制 + 长代码折叠（>24 行）
     * ================================================================= */

    const LANG_ALIASES = {
        sh: 'bash',
        shell: 'bash',
        bash: 'bash',
        zsh: 'bash',
        console: 'bash',
        terminal: 'bash',
        php: 'php',
        phtml: 'php',
        js: 'js',
        javascript: 'js',
        jsx: 'js',
        mjs: 'js',
        ts: 'ts',
        typescript: 'ts',
        tsx: 'ts',
        py: 'python',
        python: 'python',
        json: 'json',
        jsonc: 'json',
        yml: 'yaml',
        yaml: 'yaml',
        sql: 'sql',
        mysql: 'sql',
        pgsql: 'sql',
        postgres: 'sql',
        sqlite: 'sql',
        nginx: 'nginx',
        conf: 'nginx',
        apache: 'nginx',
        css: 'css',
        scss: 'css',
        less: 'css',
        html: 'html',
        htm: 'html',
        xml: 'html',
        svg: 'html',
        markup: 'html',
        ini: 'ini',
        toml: 'ini',
        env: 'ini',
        dotenv: 'ini',
        go: 'go',
        golang: 'go',
        dockerfile: 'dockerfile',
        docker: 'dockerfile',
        diff: 'diff',
        patch: 'diff'
    };

    const LANG_LABELS = {
        bash: 'BASH',
        php: 'PHP',
        js: 'JS',
        ts: 'TS',
        python: 'PYTHON',
        json: 'JSON',
        yaml: 'YAML',
        sql: 'SQL',
        nginx: 'NGINX',
        css: 'CSS',
        html: 'HTML',
        ini: 'INI',
        go: 'GO',
        dockerfile: 'DOCKERFILE',
        diff: 'DIFF',
        text: 'CODE'
    };

    function detectLanguage(pre, codeEl, raw) {
        const sources = [
            pre.getAttribute('data-lang') || '',
            codeEl ? (codeEl.getAttribute('data-lang') || '') : '',
            codeEl ? (codeEl.className || '') : '',
            pre.className || ''
        ].join(' ');

        const m = sources.match(/(?:^|\s)(?:language-|lang-)([a-zA-Z0-9_+-]+)/i);
        if (m && m[1]) {
            const key = m[1].toLowerCase();
            if (LANG_ALIASES[key]) {
                return LANG_ALIASES[key];
            }
            return key.length <= 14 ? key : 'text';
        }

        const sample = raw.trim();
        if (!sample) {
            return 'text';
        }
        if (/<\?php\b/.test(sample)) {
            return 'php';
        }
        if (/^(\{[\s\S]*\}|\[[\s\S]*\])$/.test(sample) && /"[^"\n]+"\s*:/.test(sample)) {
            return 'json';
        }
        if (/^(?:diff --git|---\s|\+\+\+\s|@@\s-\d+)/m.test(sample)) {
            return 'diff';
        }
        if (/^\s*(?:FROM|RUN|CMD|ENTRYPOINT|COPY|ADD|WORKDIR|EXPOSE|ENV)\s+/m.test(sample) && /^\s*FROM\s+/im.test(sample)) {
            return 'dockerfile';
        }
        if (/\b(?:proxy_pass|server_name|fastcgi_pass|listen\s+\d+|location\s+\S+\s*\{)/m.test(sample)) {
            return 'nginx';
        }
        if (/^\s*<(?:!DOCTYPE|html|head|body|div|section|main|nav|script|style|svg)\b/i.test(sample)) {
            return 'html';
        }
        if (/\b(?:SELECT\s+.+\s+FROM|INSERT\s+INTO|UPDATE\s+\S+\s+SET|DELETE\s+FROM|CREATE\s+TABLE|ALTER\s+TABLE)\b/i.test(sample)) {
            return 'sql';
        }
        if (/^\s*(?:#!\/bin\/|sudo\s|apt(?:-get)?\s|yum\s|dnf\s|curl\s|wget\s|systemctl\s|docker(?:\s|-compose)|chmod\s|chown\s|bash\s|sh\s|tar\s|ufw\s|iptables\s|git\s|nginx\s|certbot\s)/m.test(sample)) {
            return 'bash';
        }
        if (/^\s*\[[^\]\n]+\]\s*$/m.test(sample) && /^\s*[a-zA-Z0-9_.-]+\s*=/m.test(sample)) {
            return 'ini';
        }
        if (/^\s*package\s+\w+/m.test(sample) && /\bfunc\s+/.test(sample)) {
            return 'go';
        }
        if (/^\s*(?:def\s+\w+\s*\(|import\s+\w+|from\s+\w+\s+import\s)/m.test(sample)) {
            return 'python';
        }
        if (/\b(?:const|let|var|function|async|await|export\s+default|document\.querySelector)\b/.test(sample)) {
            return 'js';
        }
        if (/^\s*[a-zA-Z0-9_.-]+:\s+\S+/m.test(sample) && !/[{};]/.test(sample)) {
            return 'yaml';
        }
        return 'text';
    }

    function tokenizeRegex(code, regex, resolver) {
        let out = '';
        let last = 0;
        regex.lastIndex = 0;
        let match;
        while ((match = regex.exec(code)) !== null) {
            if (match.index > last) {
                out += escapeHtml(code.slice(last, match.index));
            }
            const token = match[0];
            const cls = resolver(match);
            if (cls) {
                out += '<span class="' + cls + '">' + escapeHtml(token) + '</span>';
            } else {
                out += escapeHtml(token);
            }
            last = regex.lastIndex;
            if (token.length === 0) {
                regex.lastIndex += 1;
            }
        }
        if (last < code.length) {
            out += escapeHtml(code.slice(last));
        }
        return out;
    }

    function highlightDiff(code) {
        return code.split('\n').map(function (line) {
            if (/^(?:diff --git|index |@@)/.test(line)) {
                return '<span class="tok-heading">' + escapeHtml(line) + '</span>';
            }
            if (line.charAt(0) === '+' && line.slice(0, 3) !== '+++') {
                return '<span class="tok-add">' + escapeHtml(line) + '</span>';
            }
            if (line.charAt(0) === '-' && line.slice(0, 3) !== '---') {
                return '<span class="tok-del">' + escapeHtml(line) + '</span>';
            }
            return escapeHtml(line);
        }).join('\n');
    }

    function highlightHtml(code) {
        const re = /(<!--[\s\S]*?-->)|(<\/?[a-zA-Z][a-zA-Z0-9:-]*)|(\s+[a-zA-Z_:][-a-zA-Z0-9_:.]*(?=\s*=))|("[^"]*"|'[^']*')/g;
        return tokenizeRegex(code, re, function (m) {
            if (m[1]) return 'tok-comment';
            if (m[2]) return 'tok-tag';
            if (m[3]) return 'tok-attr';
            if (m[4]) return 'tok-string';
            return '';
        });
    }

    function highlightJson(code) {
        const re = /(\/\/[^\n]*|\/\*[\s\S]*?\*\/)|("(?:\\.|[^"\\])*")(\s*:)?|\b(true|false|null)\b|(-?\b\d+(?:\.\d+)?(?:[eE][+-]?\d+)?\b)/g;
        return tokenizeRegex(code, re, function (m) {
            if (m[1]) return 'tok-comment';
            if (m[2]) return m[3] ? 'tok-property' : 'tok-string';
            if (m[4]) return 'tok-keyword';
            if (m[5]) return 'tok-number';
            return '';
        });
    }

    function highlightYaml(code) {
        const re = /(#[^\n]*)|("(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*')|(^[ \t]*-?[ \t]*[a-zA-Z0-9_.-]+(?=\s*:))|\b(true|false|null|yes|no|on|off)\b|(-?\b\d+(?:\.\d+)?\b)/gm;
        return tokenizeRegex(code, re, function (m) {
            if (m[1]) return 'tok-comment';
            if (m[2]) return 'tok-string';
            if (m[3]) return 'tok-property';
            if (m[4]) return 'tok-keyword';
            if (m[5]) return 'tok-number';
            return '';
        });
    }

    function highlightIni(code) {
        const re = /(^[ \t]*[;#][^\n]*)|(^[ \t]*\[[^\]\n]+\])|(^[ \t]*[a-zA-Z0-9_.-]+(?=\s*=))|("(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*')|\b(true|false|yes|no|on|off)\b|(\b\d+(?:\.\d+)?\b)/gm;
        return tokenizeRegex(code, re, function (m) {
            if (m[1]) return 'tok-comment';
            if (m[2]) return 'tok-heading';
            if (m[3]) return 'tok-property';
            if (m[4]) return 'tok-string';
            if (m[5]) return 'tok-keyword';
            if (m[6]) return 'tok-number';
            return '';
        });
    }

    function highlightCss(code) {
        const re = /(\/\*[\s\S]*?\*\/)|("(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*')|(@[a-zA-Z-]+)|(--[a-zA-Z0-9_-]+)|([a-zA-Z-]+(?=\s*:))|(#[0-9a-fA-F]{3,8}\b|\b\d+(?:\.\d+)?(?:px|rem|em|%|vh|vw|s|ms|fr|deg)?\b)/g;
        return tokenizeRegex(code, re, function (m) {
            if (m[1]) return 'tok-comment';
            if (m[2]) return 'tok-string';
            if (m[3]) return 'tok-keyword';
            if (m[4]) return 'tok-variable';
            if (m[5]) return 'tok-property';
            if (m[6]) return 'tok-number';
            return '';
        });
    }

    function highlightBash(code) {
        const re = /(#[^\n]*)|("(?:\\.|[^"\\])*"|'[^']*'|`[^`]*`)|(\$\{[^}]+\}|\$[a-zA-Z_][a-zA-Z0-9_]*|\$[0-9?#@*!])|(\s--?[a-zA-Z0-9][a-zA-Z0-9-]*)|\b(if|then|else|elif|fi|for|in|do|done|while|until|case|esac|function|return|local|export|unset|set|sudo|exit|break|continue|eval|exec|source)\b|\b(echo|printf|cd|ls|cp|mv|rm|mkdir|chmod|chown|cat|grep|sed|awk|curl|wget|tar|gzip|unzip|apt|apt-get|yum|dnf|apk|systemctl|service|docker|docker-compose|git|nginx|php|python3?|node|npm|ufw|iptables|ssh|scp|rsync|crontab|screen|tmux|certbot|bash|sh)\b|(\b\d+(?:\.\d+)?\b)/g;
        return tokenizeRegex(code, re, function (m) {
            if (m[1]) return 'tok-comment';
            if (m[2]) return 'tok-string';
            if (m[3]) return 'tok-variable';
            if (m[4]) return 'tok-flag';
            if (m[5]) return 'tok-keyword';
            if (m[6]) return 'tok-builtin';
            if (m[7]) return 'tok-number';
            return '';
        });
    }

    function highlightNginx(code) {
        const re = /(#[^\n]*)|("(?:\\.|[^"\\])*"|'[^']*')|(\$[a-zA-Z_][a-zA-Z0-9_]*)|\b(http|server|location|upstream|events|stream|map|geo|types|if|return|rewrite|break|set|include)\b|\b(listen|server_name|root|index|try_files|proxy_pass|proxy_set_header|proxy_redirect|proxy_http_version|fastcgi_pass|fastcgi_param|fastcgi_index|ssl_certificate|ssl_certificate_key|ssl_protocols|ssl_ciphers|gzip|gzip_types|access_log|error_log|client_max_body_size|keepalive_timeout|add_header|expires|worker_processes|worker_connections)\b|(\b\d+(?:[kKmMgGsShHdD])?\b)/g;
        return tokenizeRegex(code, re, function (m) {
            if (m[1]) return 'tok-comment';
            if (m[2]) return 'tok-string';
            if (m[3]) return 'tok-variable';
            if (m[4]) return 'tok-keyword';
            if (m[5]) return 'tok-property';
            if (m[6]) return 'tok-number';
            return '';
        });
    }

    function highlightSql(code) {
        const re = /(--[^\n]*|\/\*[\s\S]*?\*\/|#[^\n]*)|('(?:''|\\.|[^'\\])*'|"(?:\\.|[^"\\])*"|`[^`]*`)|\b(SELECT|FROM|WHERE|INSERT|INTO|VALUES|UPDATE|SET|DELETE|CREATE|ALTER|DROP|TABLE|INDEX|VIEW|DATABASE|IF|NOT|EXISTS|PRIMARY|KEY|UNIQUE|FOREIGN|REFERENCES|JOIN|INNER|LEFT|RIGHT|OUTER|ON|AS|AND|OR|IN|IS|NULL|ORDER|BY|GROUP|HAVING|LIMIT|OFFSET|ASC|DESC|DISTINCT|UNION|ALL|CASE|WHEN|THEN|ELSE|END|DEFAULT|AUTO_INCREMENT|ENGINE|CHARSET|COLLATE|SHOW|DESCRIBE|USE|GRANT|FLUSH|PRIVILEGES)\b|\b(INT|BIGINT|TINYINT|SMALLINT|VARCHAR|CHAR|TEXT|MEDIUMTEXT|LONGTEXT|FLOAT|DOUBLE|DECIMAL|DATETIME|TIMESTAMP|DATE|BOOLEAN|BOOL|JSON|UNSIGNED|COUNT|SUM|AVG|MIN|MAX|NOW|COALESCE)\b|(\b\d+(?:\.\d+)?\b)/gi;
        return tokenizeRegex(code, re, function (m) {
            if (m[1]) return 'tok-comment';
            if (m[2]) return 'tok-string';
            if (m[3]) return 'tok-keyword';
            if (m[4]) return 'tok-builtin';
            if (m[5]) return 'tok-number';
            return '';
        });
    }

    function highlightDockerfile(code) {
        const re = /(#[^\n]*)|("(?:\\.|[^"\\])*"|'[^']*')|(^[ \t]*(?:FROM|AS|RUN|CMD|LABEL|MAINTAINER|EXPOSE|ENV|ADD|COPY|ENTRYPOINT|VOLUME|USER|WORKDIR|ARG|ONBUILD|STOPSIGNAL|HEALTHCHECK|SHELL)\b)|(\$\{?[\w]+\}?)/gm;
        return tokenizeRegex(code, re, function (m) {
            if (m[1]) return 'tok-comment';
            if (m[2]) return 'tok-string';
            if (m[3]) return 'tok-keyword';
            if (m[4]) return 'tok-variable';
            return '';
        });
    }

    function highlightCLike(code, lang) {
        const kwMap = {
            php: 'abstract|and|array|as|break|callable|case|catch|class|clone|const|continue|declare|default|do|echo|else|elseif|empty|endfor|endforeach|endif|endswitch|endwhile|extends|final|finally|fn|for|foreach|function|global|if|implements|include|include_once|instanceof|interface|isset|list|namespace|new|or|print|private|protected|public|require|require_once|return|static|switch|throw|trait|try|unset|use|var|while|yield|true|false|null',
            js: 'async|await|break|case|catch|class|const|continue|debugger|default|delete|do|else|export|extends|finally|for|from|function|if|import|in|instanceof|let|new|of|return|static|super|switch|this|throw|try|typeof|var|void|while|with|yield|true|false|null|undefined',
            ts: 'abstract|any|as|async|await|boolean|break|case|catch|class|const|continue|declare|default|delete|do|else|enum|export|extends|finally|for|from|function|if|implements|import|in|instanceof|interface|keyof|let|module|namespace|never|new|number|object|of|private|protected|public|readonly|return|static|string|super|switch|this|throw|try|type|typeof|unknown|var|void|while|yield|true|false|null|undefined',
            python: 'and|as|assert|async|await|break|class|continue|def|del|elif|else|except|finally|for|from|global|if|import|in|is|lambda|nonlocal|not|or|pass|raise|return|try|while|with|yield|True|False|None',
            go: 'break|case|chan|const|continue|default|defer|else|fallthrough|for|func|go|goto|if|import|interface|map|package|range|return|select|struct|switch|type|var|true|false|nil|iota'
        };
        const kw = kwMap[lang] || kwMap.js;
        const commentRe = lang === 'python'
            ? '(#[^\\n]*)'
            : lang === 'php'
                ? '(\\/\\/[^\\n]*|\\/\\*[\\s\\S]*?\\*\\/|#[^\\n]*)'
                : '(\\/\\/[^\\n]*|\\/\\*[\\s\\S]*?\\*\\/)';
        const varRe = lang === 'php' ? '(\\$[a-zA-Z_][a-zA-Z0-9_]*)' : '($^)';
        const pattern = commentRe
            + '|("(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'|`(?:\\\\.|[^`\\\\])*`)'
            + '|' + varRe
            + '|\\b(' + kw + ')\\b'
            + '|\\b([a-zA-Z_][a-zA-Z0-9_]*)(?=\\s*\\()'
            + '|(\\b0x[0-9a-fA-F]+\\b|\\b\\d+(?:\\.\\d+)?\\b)';
        const re = new RegExp(pattern, 'g');
        return tokenizeRegex(code, re, function (m) {
            if (m[1]) return 'tok-comment';
            if (m[2]) return 'tok-string';
            if (m[3]) return 'tok-variable';
            if (m[4]) return 'tok-keyword';
            if (m[5]) return 'tok-function';
            if (m[6]) return 'tok-number';
            return '';
        });
    }

    function highlightCode(raw, lang) {
        switch (lang) {
            case 'diff': return highlightDiff(raw);
            case 'html': return highlightHtml(raw);
            case 'json': return highlightJson(raw);
            case 'yaml': return highlightYaml(raw);
            case 'ini': return highlightIni(raw);
            case 'css': return highlightCss(raw);
            case 'bash': return highlightBash(raw);
            case 'nginx': return highlightNginx(raw);
            case 'sql': return highlightSql(raw);
            case 'dockerfile': return highlightDockerfile(raw);
            case 'php':
            case 'js':
            case 'ts':
            case 'python':
            case 'go':
                return highlightCLike(raw, lang);
            default:
                return escapeHtml(raw);
        }
    }

    function initCodeBlocks() {
        const preList = document.querySelectorAll('.entry-content pre');
        if (!preList.length) {
            return;
        }

        const COLLAPSE_LINE_LIMIT = 24;

        preList.forEach(function (pre) {
            if (pre.getAttribute('data-wi-code-init') === '1' || pre.closest('.wi-code-block')) {
                return;
            }

            // 清理可能由 main.js 提前注入的裸复制按钮，避免重复
            const strayBtns = pre.querySelectorAll(':scope > .code-copy-btn');
            strayBtns.forEach(function (btn) {
                btn.remove();
            });

            let codeEl = pre.querySelector('code');
            const rawText = (codeEl ? codeEl.textContent : pre.textContent) || '';
            if (!rawText.trim()) {
                return;
            }

            const cleanText = rawText.replace(/\r\n/g, '\n').replace(/\n$/, '');
            const lineCount = cleanText ? cleanText.split('\n').length : 0;
            const lang = detectLanguage(pre, codeEl, cleanText);
            const displayLang = LANG_LABELS[lang] || lang.toUpperCase();

            pre.setAttribute('data-wi-code-init', '1');
            pre.classList.add('has-code-copy');

            if (!codeEl) {
                codeEl = document.createElement('code');
                pre.textContent = '';
                pre.appendChild(codeEl);
            }
            codeEl.innerHTML = highlightCode(cleanText, lang);

            // 构建包装器与顶栏
            const wrapper = document.createElement('div');
            wrapper.className = 'wi-code-block';
            wrapper.setAttribute('data-lang', lang);

            const head = document.createElement('div');
            head.className = 'wi-code-head';

            const meta = document.createElement('div');
            meta.className = 'wi-code-meta';

            const langTag = document.createElement('span');
            langTag.className = 'wi-code-lang';
            langTag.textContent = displayLang;
            meta.appendChild(langTag);

            if (lineCount > 1) {
                const lineTag = document.createElement('span');
                lineTag.className = 'wi-code-lines';
                lineTag.textContent = lineCount + ' 行';
                meta.appendChild(lineTag);
            }

            const copyBtn = document.createElement('button');
            copyBtn.type = 'button';
            copyBtn.className = 'code-copy-btn';
            copyBtn.setAttribute('aria-label', '复制代码');
            copyBtn.textContent = '复制';

            let copyTimer = null;
            copyBtn.addEventListener('click', function () {
                copyText(cleanText, function (ok) {
                    if (!ok) {
                        return;
                    }
                    if (copyTimer !== null) {
                        window.clearTimeout(copyTimer);
                    }
                    copyBtn.classList.add('is-copied');
                    copyBtn.textContent = '已复制';
                    copyTimer = window.setTimeout(function () {
                        copyBtn.classList.remove('is-copied');
                        copyBtn.textContent = '复制';
                        copyTimer = null;
                    }, 1500);
                });
            });

            head.appendChild(meta);
            head.appendChild(copyBtn);

            const body = document.createElement('div');
            body.className = 'wi-code-body';

            const parent = pre.parentNode;
            if (!parent) {
                return;
            }
            parent.insertBefore(wrapper, pre);
            body.appendChild(pre);
            wrapper.appendChild(head);
            wrapper.appendChild(body);

            // 超过 24 行自动折叠（适合 yabs / bench.sh / 路由追踪长日志）
            if (lineCount > COLLAPSE_LINE_LIMIT) {
                wrapper.classList.add('is-collapsible', 'is-collapsed');

                const fade = document.createElement('div');
                fade.className = 'wi-code-fade';
                fade.setAttribute('aria-hidden', 'true');
                body.appendChild(fade);

                const toggleBtn = document.createElement('button');
                toggleBtn.type = 'button';
                toggleBtn.className = 'wi-code-toggle';
                toggleBtn.setAttribute('aria-expanded', 'false');
                const expandLabel = '展开全部（共 ' + lineCount + ' 行）';
                const collapseLabel = '收起代码';
                toggleBtn.textContent = expandLabel;

                toggleBtn.addEventListener('click', function () {
                    const collapsed = wrapper.classList.toggle('is-collapsed');
                    toggleBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                    toggleBtn.textContent = collapsed ? expandLabel : collapseLabel;
                });

                wrapper.appendChild(toggleBtn);
            }
        });
    }

    /* =================================================================
     * 2. 正文图片灯箱 Lightbox（缩放 / 多图切换 / 键盘 / 图注）
     * ================================================================= */

    function initLightbox() {
        const container = document.querySelector('.entry-content');
        if (!container) {
            return;
        }

        const imgs = Array.from(container.querySelectorAll('img')).filter(function (img) {
            if (!img.getAttribute('src')) {
                return false;
            }
            if (img.hasAttribute('data-no-lightbox') || img.classList.contains('wi-icon') || img.classList.contains('wi-video-logo')) {
                return false;
            }
            if (img.closest('.wi-hide-box.is-locked')) {
                return false;
            }
            // 若图片被非图片外链包裹，不劫持原链接跳转
            const link = img.closest('a[href]');
            if (link) {
                const href = link.getAttribute('href') || '';
                if (!/\.(png|jpe?g|gif|webp|avif|svg)(\?.*)?$/i.test(href) && href !== img.getAttribute('src')) {
                    return false;
                }
            }
            return true;
        });

        if (!imgs.length) {
            return;
        }

        imgs.forEach(function (img, idx) {
            img.classList.add('wi-zoomable');
            img.setAttribute('data-lb-index', String(idx));
        });

        let root = null;
        let stageImg = null;
        let captionEl = null;
        let counterEl = null;
        let zoomLabelEl = null;
        let prevBtn = null;
        let nextBtn = null;
        let currentIndex = 0;
        let scale = 1;
        let lastFocused = null;
        let prevOverflow = '';

        function getCaption(img) {
            const fig = img.closest('figure');
            if (fig) {
                const cap = fig.querySelector('figcaption');
                if (cap && cap.textContent.trim()) {
                    return cap.textContent.trim();
                }
            }
            return (img.getAttribute('alt') || img.getAttribute('title') || '').trim();
        }

        function applyScale(nextScale) {
            scale = Math.max(0.5, Math.min(3, Math.round(nextScale * 100) / 100));
            if (stageImg) {
                stageImg.style.transform = 'scale(' + scale + ')';
                stageImg.classList.toggle('is-zoomed', scale > 1.01);
            }
            if (zoomLabelEl) {
                zoomLabelEl.textContent = Math.round(scale * 100) + '%';
            }
        }

        function showImage(index) {
            currentIndex = ((index % imgs.length) + imgs.length) % imgs.length;
            const img = imgs[currentIndex];
            const link = img.closest('a[href]');
            const src = (link && /\.(png|jpe?g|gif|webp|avif|svg)(\?.*)?$/i.test(link.getAttribute('href') || ''))
                ? link.getAttribute('href')
                : (img.currentSrc || img.getAttribute('src'));

            applyScale(1);
            stageImg.src = src;
            stageImg.alt = img.getAttribute('alt') || '';
            captionEl.textContent = getCaption(img);
            captionEl.hidden = !captionEl.textContent;
            counterEl.textContent = (currentIndex + 1) + ' / ' + imgs.length;

            const multi = imgs.length > 1;
            prevBtn.hidden = !multi;
            nextBtn.hidden = !multi;
        }

        function closeLightbox() {
            if (!root || root.hidden) {
                return;
            }
            root.classList.remove('is-open');
            root.setAttribute('aria-hidden', 'true');
            root.hidden = true;
            document.body.style.overflow = prevOverflow;
            if (lastFocused && typeof lastFocused.focus === 'function') {
                try {
                    lastFocused.focus({ preventScroll: true });
                } catch (e) {
                    // 忽略
                }
            }
            lastFocused = null;
        }

        function ensureDom() {
            if (root) {
                return;
            }
            root = document.createElement('div');
            root.className = 'wi-lightbox';
            root.setAttribute('role', 'dialog');
            root.setAttribute('aria-modal', 'true');
            root.setAttribute('aria-label', '图片预览');
            root.setAttribute('aria-hidden', 'true');
            root.hidden = true;

            root.innerHTML =
                '<div class="wi-lb-backdrop" data-lb-close></div>' +
                '<div class="wi-lb-toolbar">' +
                    '<span class="wi-lb-counter"></span>' +
                    '<div class="wi-lb-actions">' +
                        '<button type="button" class="wi-lb-btn" data-lb-action="zoom-out" aria-label="缩小">−</button>' +
                        '<button type="button" class="wi-lb-btn wi-lb-zoom-val" data-lb-action="zoom-reset" aria-label="重置缩放">100%</button>' +
                        '<button type="button" class="wi-lb-btn" data-lb-action="zoom-in" aria-label="放大">+</button>' +
                        '<button type="button" class="wi-lb-btn wi-lb-close" data-lb-close aria-label="关闭预览">×</button>' +
                    '</div>' +
                '</div>' +
                '<button type="button" class="wi-lb-nav is-prev" data-lb-action="prev" aria-label="上一张">‹</button>' +
                '<div class="wi-lb-stage">' +
                    '<img class="wi-lb-img" alt="">' +
                '</div>' +
                '<button type="button" class="wi-lb-nav is-next" data-lb-action="next" aria-label="下一张">›</button>' +
                '<div class="wi-lb-caption" hidden></div>';

            document.body.appendChild(root);

            stageImg = root.querySelector('.wi-lb-img');
            captionEl = root.querySelector('.wi-lb-caption');
            counterEl = root.querySelector('.wi-lb-counter');
            zoomLabelEl = root.querySelector('.wi-lb-zoom-val');
            prevBtn = root.querySelector('.wi-lb-nav.is-prev');
            nextBtn = root.querySelector('.wi-lb-nav.is-next');

            root.addEventListener('click', function (event) {
                if (event.target.closest('[data-lb-close]') || event.target.classList.contains('wi-lb-stage')) {
                    closeLightbox();
                    return;
                }
                const actionBtn = event.target.closest('[data-lb-action]');
                if (!actionBtn) {
                    return;
                }
                const action = actionBtn.getAttribute('data-lb-action');
                if (action === 'prev') showImage(currentIndex - 1);
                else if (action === 'next') showImage(currentIndex + 1);
                else if (action === 'zoom-in') applyScale(scale + 0.25);
                else if (action === 'zoom-out') applyScale(scale - 0.25);
                else if (action === 'zoom-reset') applyScale(1);
            });

            stageImg.addEventListener('dblclick', function () {
                applyScale(scale > 1.05 ? 1 : 1.75);
            });

            root.addEventListener('wheel', function (event) {
                if (root.hidden) {
                    return;
                }
                event.preventDefault();
                applyScale(scale + (event.deltaY < 0 ? 0.2 : -0.2));
            }, { passive: false });

            document.addEventListener('keydown', function (event) {
                if (!root || root.hidden) {
                    return;
                }
                if (event.key === 'Escape') {
                    event.preventDefault();
                    closeLightbox();
                } else if (event.key === 'ArrowLeft' && imgs.length > 1) {
                    event.preventDefault();
                    showImage(currentIndex - 1);
                } else if (event.key === 'ArrowRight' && imgs.length > 1) {
                    event.preventDefault();
                    showImage(currentIndex + 1);
                } else if (event.key === '+' || event.key === '=') {
                    event.preventDefault();
                    applyScale(scale + 0.25);
                } else if (event.key === '-') {
                    event.preventDefault();
                    applyScale(scale - 0.25);
                } else if (event.key === '0') {
                    event.preventDefault();
                    applyScale(1);
                }
            });
        }

        function openLightbox(index) {
            ensureDom();
            lastFocused = document.activeElement;
            prevOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            root.hidden = false;
            root.setAttribute('aria-hidden', 'false');
            showImage(index);
            window.requestAnimationFrame(function () {
                root.classList.add('is-open');
            });
        }

        container.addEventListener('click', function (event) {
            const img = event.target.closest('img.wi-zoomable');
            if (!img || !container.contains(img)) {
                return;
            }
            const idx = parseInt(img.getAttribute('data-lb-index') || '-1', 10);
            if (isNaN(idx) || idx < 0 || idx >= imgs.length) {
                return;
            }
            event.preventDefault();
            openLightbox(idx);
        });
    }

    /* =================================================================
     * 3. 移动端目录悬浮按钮与抽屉（同步 #postTocList）
     * ================================================================= */

    function initMobileToc() {
        const sourceList = document.getElementById('postTocList');
        const fabBtn = document.getElementById('mobileTocBtn');
        const drawer = document.getElementById('mobileTocDrawer');
        const mobileList = document.getElementById('mobileTocList');

        if (!sourceList || !fabBtn || !drawer || !mobileList) {
            return;
        }

        let prevOverflow = '';

        function syncTocItems() {
            const items = sourceList.querySelectorAll('li');
            if (items.length < 2) {
                fabBtn.hidden = true;
                return;
            }

            while (mobileList.firstChild) {
                mobileList.removeChild(mobileList.firstChild);
            }
            const frag = document.createDocumentFragment();
            items.forEach(function (li) {
                frag.appendChild(li.cloneNode(true));
            });
            mobileList.appendChild(frag);
            fabBtn.hidden = false;
        }

        function syncActiveState() {
            const activeSource = sourceList.querySelector('a.is-active');
            const activeId = activeSource ? activeSource.getAttribute('data-target-id') : '';
            const mobileLinks = mobileList.querySelectorAll('a');
            mobileLinks.forEach(function (a) {
                const match = !!(activeId && a.getAttribute('data-target-id') === activeId);
                a.classList.toggle('is-active', match);
            });
        }

        function openDrawer() {
            if (!drawer.hidden) {
                return;
            }
            syncActiveState();
            prevOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            drawer.hidden = false;
            drawer.setAttribute('aria-hidden', 'false');
            fabBtn.setAttribute('aria-expanded', 'true');
            window.requestAnimationFrame(function () {
                drawer.classList.add('is-open');
            });
        }

        function closeDrawer() {
            if (drawer.hidden) {
                return;
            }
            drawer.classList.remove('is-open');
            drawer.setAttribute('aria-hidden', 'true');
            drawer.hidden = true;
            fabBtn.setAttribute('aria-expanded', 'false');
            document.body.style.overflow = prevOverflow;
        }

        fabBtn.addEventListener('click', openDrawer);

        drawer.addEventListener('click', function (event) {
            if (event.target.closest('[data-toc-close]')) {
                closeDrawer();
                return;
            }
            const link = event.target.closest('a[href^="#"]');
            if (link) {
                event.preventDefault();
                const id = link.getAttribute('data-target-id') || decodeURIComponent(link.getAttribute('href').slice(1));
                closeDrawer();
                const target = id ? document.getElementById(id) : null;
                if (target) {
                    const header = document.getElementById('siteHeader');
                    const offset = (header ? header.getBoundingClientRect().height : 60) + 14;
                    const top = Math.max(0, target.getBoundingClientRect().top + window.pageYOffset - offset);
                    window.scrollTo({ top: top, behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
                }
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !drawer.hidden) {
                event.preventDefault();
                closeDrawer();
            }
        });

        syncTocItems();

        if (typeof window.MutationObserver === 'function') {
            const observer = new MutationObserver(function () {
                syncTocItems();
            });
            observer.observe(sourceList, { childList: true });
        }
    }

    /* =================================================================
     * 4. 文章「有用 / 点赞」异步交互
     * ================================================================= */

    function initPostLike() {
        const buttons = document.querySelectorAll('.wi-like-btn[data-like-cid]');
        if (!buttons.length) {
            return;
        }

        const STORAGE_KEY = 'wi_liked_posts';

        function readLikedSet() {
            try {
                const raw = window.localStorage.getItem(STORAGE_KEY);
                const parsed = raw ? JSON.parse(raw) : [];
                return Array.isArray(parsed) ? parsed.map(Number) : [];
            } catch (e) {
                return [];
            }
        }

        function saveLikedCid(cid) {
            try {
                const list = readLikedSet();
                if (list.indexOf(cid) === -1) {
                    list.push(cid);
                    window.localStorage.setItem(STORAGE_KEY, JSON.stringify(list.slice(-100)));
                }
            } catch (e) {
                // 忽略隐私模式存储限制
            }
        }

        function getActionUrl() {
            const base = (window.WiBlogConfig && window.WiBlogConfig.actionUrl)
                ? window.WiBlogConfig.actionUrl
                : '/action/wiadmin';
            return base.replace(/\/+$/, '') + '?do=post-like';
        }

        const likedList = readLikedSet();

        buttons.forEach(function (btn) {
            const cid = parseInt(btn.getAttribute('data-like-cid') || '0', 10);
            if (!cid) {
                return;
            }
            const labelEl = btn.querySelector('.wi-like-label');
            const countEl = btn.querySelector('[data-like-count]');
            let busy = false;
            let feedbackTimer = null;

            function flashLabel(text, fallbackText) {
                if (!labelEl) {
                    return;
                }
                if (feedbackTimer !== null) {
                    window.clearTimeout(feedbackTimer);
                }
                labelEl.textContent = text;
                feedbackTimer = window.setTimeout(function () {
                    labelEl.textContent = fallbackText;
                    feedbackTimer = null;
                }, 1400);
            }

            if (likedList.indexOf(cid) !== -1) {
                btn.classList.add('is-liked');
                btn.setAttribute('aria-pressed', 'true');
                if (labelEl) {
                    labelEl.textContent = '已赞';
                }
            }

            btn.addEventListener('click', function () {
                if (busy) {
                    return;
                }
                if (btn.classList.contains('is-liked')) {
                    flashLabel('已赞过', '已赞');
                    return;
                }

                busy = true;
                btn.disabled = true;

                const body = new URLSearchParams();
                body.set('cid', String(cid));

                fetch(getActionUrl(), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    },
                    body: body.toString()
                }).then(function (resp) {
                    return resp.json();
                }).then(function (data) {
                    if (data && typeof data.likes !== 'undefined') {
                        const likesVal = String(data.likes);
                        document.querySelectorAll('.wi-like-btn[data-like-cid="' + cid + '"] [data-like-count]').forEach(function (el) {
                            el.textContent = likesVal;
                        });
                        const likesNum = Number(data.likes);
                        const likesFmt = isFinite(likesNum) ? Math.floor(likesNum).toLocaleString('en-US') : likesVal;
                        document.querySelectorAll('[data-top-like-count="' + cid + '"]').forEach(function (el) {
                            el.textContent = likesFmt;
                        });
                    }
                    if (data && (data.ok || data.already)) {
                        document.querySelectorAll('.wi-like-btn[data-like-cid="' + cid + '"]').forEach(function (peerBtn) {
                            peerBtn.classList.add('is-liked');
                            peerBtn.setAttribute('aria-pressed', 'true');
                            const peerLabel = peerBtn.querySelector('.wi-like-label');
                            if (peerLabel && peerBtn !== btn) {
                                peerLabel.textContent = '已赞';
                            }
                        });
                        saveLikedCid(cid);
                        flashLabel(data.already ? '已赞过' : '感谢支持', '已赞');
                    } else {
                        flashLabel('稍后再试', '有用');
                    }
                }).catch(function () {
                    flashLabel('网络异常', '有用');
                }).finally(function () {
                    busy = false;
                    btn.disabled = false;
                });
            });
        });
    }

    /* =================================================================
     * 5. 异步文章阅读量上报（兼容全页缓存，零阻塞渲染）
     * ================================================================= */
    function initViewBeacon() {
        const viewHost = document.querySelector('[data-view-cid]');
        if (!viewHost || typeof window.fetch !== 'function') {
            return;
        }
        const cid = parseInt(viewHost.getAttribute('data-view-cid') || '0', 10);
        if (!cid || cid <= 0) {
            return;
        }
        if (viewHost.getAttribute('data-view-sent') === '1' || viewHost.getAttribute('data-view-bound') === '1') {
            return;
        }
        viewHost.setAttribute('data-view-bound', '1');

        function sendView() {
            if (document.prerendering || viewHost.getAttribute('data-view-sent') === '1') {
                return;
            }
            viewHost.setAttribute('data-view-sent', '1');

            const base = (window.WiBlogConfig && window.WiBlogConfig.actionUrl)
                ? String(window.WiBlogConfig.actionUrl)
                : '/action/wiadmin';
            const cleanBase = base.replace(/\/+$/, '');
            const sep = cleanBase.indexOf('?') === -1 ? '?' : '&';
            const url = cleanBase + sep + 'do=post-view';
            const body = new URLSearchParams();
            body.set('cid', String(cid));

            window.fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                keepalive: true,
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: body.toString()
            }).then(function (resp) {
                return resp.ok ? resp.json() : null;
            }).then(function (data) {
                if (!data || !data.ok || typeof data.views === 'undefined') {
                    return;
                }
                const num = Number(data.views);
                if (!isFinite(num) || num < 0) {
                    return;
                }
                const formatted = Math.floor(num).toLocaleString('en-US');
                const targets = document.querySelectorAll('[data-view-count="' + cid + '"]');
                targets.forEach(function (el) {
                    const prev = (el.textContent || '').trim();
                    el.textContent = /阅读$/.test(prev) ? (formatted + ' 阅读') : formatted;
                });
            }).catch(function () {
                // 静默忽略统计上报失败
            });
        }

        function runBeacon() {
            if (typeof window.requestIdleCallback === 'function') {
                window.requestIdleCallback(sendView, { timeout: 1500 });
            } else {
                window.setTimeout(sendView, 200);
            }
        }

        if (document.prerendering) {
            document.addEventListener('prerenderingchange', runBeacon, { once: true });
        } else {
            runBeacon();
        }
    }

    /* =================================================================
     * 6. 文章 BGM 自动播放与悬浮暂停控制窗
     * ================================================================= */
    function initArticleBgm() {
        const widget = document.getElementById('wiBgmWidget');
        if (!widget) {
            return;
        }
        if (document.prerendering) {
            document.addEventListener('prerenderingchange', initArticleBgm, { once: true });
            return;
        }
        if (widget.getAttribute('data-bgm-init') === '1') {
            return;
        }
        widget.setAttribute('data-bgm-init', '1');
        const mode = widget.getAttribute('data-bgm-mode') || 'native';
        const wantAuto = widget.getAttribute('data-bgm-autoplay') === '1';
        const statusEl = widget.querySelector('[data-bgm-status]');
        const collapseBtn = widget.querySelector('[data-bgm-collapse]');

        if (collapseBtn) {
            collapseBtn.addEventListener('click', function () {
                const collapsed = widget.classList.toggle('is-collapsed');
                collapseBtn.textContent = collapsed ? '+' : '—';
                collapseBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            });
        }

        if (mode === 'netease') {
            const iframe = widget.querySelector('[data-bgm-iframe]');
            const toggleBtn = widget.querySelector('[data-bgm-toggle]');
            const playSrc = widget.getAttribute('data-bgm-src') || '';
            let active = wantAuto;
            if (active) {
                widget.classList.add('is-playing');
            }
            if (toggleBtn && iframe) {
                toggleBtn.addEventListener('click', function () {
                    active = !active;
                    if (active) {
                        iframe.src = playSrc;
                        widget.classList.add('is-playing');
                        toggleBtn.textContent = '暂停';
                        toggleBtn.setAttribute('aria-pressed', 'true');
                        if (statusEl) statusEl.textContent = '网易云 BGM 播放中';
                    } else {
                        iframe.src = 'about:blank';
                        widget.classList.remove('is-playing');
                        toggleBtn.textContent = '播放';
                        toggleBtn.setAttribute('aria-pressed', 'false');
                        if (statusEl) statusEl.textContent = '已暂停';
                    }
                });
            }
            return;
        }

        const audio = document.getElementById('wiBgmAudio');
        if (!audio) {
            return;
        }
        const playBtn = widget.querySelector('[data-bgm-toggle]');
        const labelBtn = widget.querySelector('[data-bgm-toggle-label]');
        const muteBtn = widget.querySelector('[data-bgm-mute]');
        const barEl = widget.querySelector('[data-bgm-bar]');
        let userPaused = false;
        let gestureBound = false;

        function fmtTime(sec) {
            if (!isFinite(sec) || sec < 0) return '0:00';
            const m = Math.floor(sec / 60);
            const s = Math.floor(sec % 60);
            return m + ':' + (s < 10 ? '0' + s : String(s));
        }

        function syncUi() {
            const playing = !audio.paused && !audio.ended;
            widget.classList.toggle('is-playing', playing);
            if (playing) {
                widget.classList.remove('is-needs-click');
            }
            if (playBtn) playBtn.setAttribute('aria-pressed', playing ? 'true' : 'false');
            if (labelBtn) labelBtn.textContent = playing ? '暂停' : '播放';
            if (muteBtn) muteBtn.textContent = audio.muted ? '🔇' : '🔊';
            if (statusEl) {
                if (playing) {
                    const dur = isFinite(audio.duration) && audio.duration > 0 ? (' / ' + fmtTime(audio.duration)) : '';
                    statusEl.textContent = '播放中 · ' + fmtTime(audio.currentTime) + dur;
                } else if (!widget.classList.contains('is-needs-click')) {
                    statusEl.textContent = '已暂停 · 点击播放';
                }
            }
            if (barEl && isFinite(audio.duration) && audio.duration > 0) {
                barEl.style.width = Math.min(100, (audio.currentTime / audio.duration) * 100).toFixed(1) + '%';
            }
        }

        function attemptPlay() {
            if (document.prerendering) {
                return;
            }
            const p = audio.play();
            if (p && typeof p.then === 'function') {
                p.then(function () {
                    syncUi();
                }).catch(function () {
                    if (userPaused) return;
                    widget.classList.add('is-needs-click');
                    if (statusEl) statusEl.textContent = '点击任意处或播放键开启 BGM';
                    if (!gestureBound) {
                        gestureBound = true;
                        const onFirstGesture = function (ev) {
                            document.removeEventListener('pointerdown', onFirstGesture, true);
                            document.removeEventListener('keydown', onFirstGesture, true);
                            gestureBound = false;
                            if (userPaused) return;
                            if (ev && ev.target && widget.contains(ev.target)) return;
                            audio.play().then(syncUi).catch(function () {});
                        };
                        document.addEventListener('pointerdown', onFirstGesture, true);
                        document.addEventListener('keydown', onFirstGesture, true);
                    }
                });
            }
        }

        function togglePlay() {
            if (audio.paused) {
                userPaused = false;
                attemptPlay();
            } else {
                userPaused = true;
                audio.pause();
                syncUi();
            }
        }

        if (playBtn) playBtn.addEventListener('click', togglePlay);
        if (labelBtn) labelBtn.addEventListener('click', togglePlay);
        if (muteBtn) {
            muteBtn.addEventListener('click', function () {
                audio.muted = !audio.muted;
                syncUi();
            });
        }

        audio.addEventListener('play', syncUi);
        audio.addEventListener('pause', syncUi);
        audio.addEventListener('timeupdate', syncUi);
        audio.addEventListener('loadedmetadata', syncUi);

        syncUi();
        if (wantAuto) {
            attemptPlay();
        }
    }

    /* =================================================================
     * 7. 轻量 Toast 提示工具（供分享按钮等交互复用）
     * ================================================================= */
    let toastEl = null;
    let toastTimer = null;

    function showToast(message) {
        if (!message || !document.body) {
            return;
        }
        if (!toastEl) {
            toastEl = document.createElement('div');
            toastEl.className = 'wi-post-toast';
            toastEl.setAttribute('role', 'status');
            toastEl.setAttribute('aria-live', 'polite');
            document.body.appendChild(toastEl);
        }
        toastEl.textContent = String(message);
        if (toastTimer !== null) {
            window.clearTimeout(toastTimer);
        }
        window.requestAnimationFrame(function () {
            if (toastEl) {
                toastEl.classList.add('is-visible');
            }
        });
        toastTimer = window.setTimeout(function () {
            if (toastEl) {
                toastEl.classList.remove('is-visible');
            }
            toastTimer = null;
        }, 2200);
    }

    /* =================================================================
     * 8. 视频播放器右上角 LOGO 水印（data-video-logo）
     * ================================================================= */
    function initVideoLogo() {
        const content = document.querySelector('.post-content[data-video-logo]');
        if (!content) {
            return;
        }
        const logoUrl = (content.getAttribute('data-video-logo') || '').trim();
        if (!logoUrl) {
            return;
        }
        const videos = content.querySelectorAll('video');
        if (!videos.length) {
            return;
        }

        videos.forEach(function (video) {
            let wrap = video.closest('.wi-video-wrap');
            if (wrap && wrap.querySelector(':scope > .wi-video-logo')) {
                return;
            }
            const ratioParent = video.closest('.wi-video-ratio');
            if (ratioParent) {
                ratioParent.classList.add('wi-video-wrap');
                wrap = ratioParent;
            } else {
                wrap = document.createElement('div');
                wrap.className = 'wi-video-wrap';
                const parent = video.parentNode;
                if (!parent) {
                    return;
                }
                parent.insertBefore(wrap, video);
                wrap.appendChild(video);
            }

            const logo = document.createElement('img');
            logo.className = 'wi-video-logo';
            logo.src = logoUrl;
            logo.alt = '';
            logo.setAttribute('aria-hidden', 'true');
            logo.setAttribute('data-no-lightbox', '1');
            wrap.appendChild(logo);
        });
    }

    /* =================================================================
     * 9. 文章内容 TAB 切换新布局（role="tablist" / ARIA 键盘无障碍）
     * ================================================================= */
    function initPostTabs() {
        const tabBar = document.querySelector('.post-tabs-bar[role="tablist"]');
        const article = tabBar ? tabBar.closest('.post-article') : null;
        if (!tabBar || !article) {
            return;
        }

        const tabs = Array.from(tabBar.querySelectorAll('[role="tab"][data-post-tab]'));
        const panels = Array.from(article.querySelectorAll('[data-tab-panel]'));
        if (!tabs.length || !panels.length) {
            return;
        }

        function scrollToTarget(el) {
            if (!el) {
                return;
            }
            const header = document.getElementById('siteHeader');
            const offset = (header ? header.getBoundingClientRect().height : 60) + 18;
            const top = Math.max(0, el.getBoundingClientRect().top + window.pageYOffset - offset);
            window.scrollTo({ top: top, behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
        }

        function activateTab(name, options) {
            const opts = options || {};
            const matchedTab = tabs.find(function (t) {
                return t.getAttribute('data-post-tab') === name;
            });
            if (!matchedTab) {
                return false;
            }

            tabs.forEach(function (tab) {
                const active = tab === matchedTab;
                tab.classList.toggle('is-active', active);
                tab.setAttribute('aria-selected', active ? 'true' : 'false');
                tab.setAttribute('tabindex', active ? '0' : '-1');
            });

            panels.forEach(function (panel) {
                const active = panel.getAttribute('data-tab-panel') === name;
                panel.classList.toggle('is-active', active);
                panel.hidden = !active;
            });

            if (opts.focus) {
                try {
                    matchedTab.focus({ preventScroll: true });
                } catch (e) {
                    matchedTab.focus();
                }
            }
            if (opts.scrollTarget) {
                window.requestAnimationFrame(function () {
                    scrollToTarget(opts.scrollTarget);
                });
            }
            return true;
        }

        function resolveHashTab(hash) {
            const clean = String(hash || '').replace(/^#/, '');
            if (!clean) {
                return null;
            }
            if (clean === 'comments' || clean === 'tab-comments' || clean === 'respond' || /^comment-/.test(clean) || /^respond-/.test(clean)) {
                return 'comments';
            }
            if (clean === 'post-related' || clean === 'relatedTitle') {
                return 'related';
            }
            if (clean === 'tab-content' || clean === 'postBodyStart') {
                return 'content';
            }
            return null;
        }

        tabs.forEach(function (tab, index) {
            tab.addEventListener('click', function () {
                const targetName = tab.getAttribute('data-post-tab');
                activateTab(targetName);
            });

            tab.addEventListener('keydown', function (event) {
                let nextIdx = -1;
                if (event.key === 'ArrowRight') {
                    nextIdx = (index + 1) % tabs.length;
                } else if (event.key === 'ArrowLeft') {
                    nextIdx = (index - 1 + tabs.length) % tabs.length;
                } else if (event.key === 'Home') {
                    nextIdx = 0;
                } else if (event.key === 'End') {
                    nextIdx = tabs.length - 1;
                }
                if (nextIdx !== -1) {
                    event.preventDefault();
                    const nextTab = tabs[nextIdx];
                    activateTab(nextTab.getAttribute('data-post-tab'), { focus: true });
                }
            });
        });

        // 拦截页内锚点跳转（如顶部评论数链接 -> #comments），先切换对应 TAB 再平滑滚动
        document.addEventListener('click', function (event) {
            const link = event.target.closest('a[href^="#"]');
            if (!link) {
                return;
            }
            const href = link.getAttribute('href') || '';
            const tabName = resolveHashTab(href);
            if (!tabName) {
                return;
            }
            const targetId = href.slice(1);
            const targetEl = targetId ? document.getElementById(targetId) : null;
            if (activateTab(tabName, { scrollTarget: targetEl || tabBar })) {
                event.preventDefault();
            }
        });

        function syncFromLocationHash() {
            const tabName = resolveHashTab(window.location.hash);
            if (!tabName) {
                return;
            }
            const targetId = window.location.hash.slice(1);
            const targetEl = targetId ? document.getElementById(targetId) : null;
            activateTab(tabName, { scrollTarget: targetEl || tabBar });
        }

        syncFromLocationHash();
        window.addEventListener('hashchange', syncFromLocationHash);
    }

    /* =================================================================
     * 10. 文章分享按钮（navigator.share 优先，降级复制「标题 + URL」+ Toast）
     * ================================================================= */
    function initPostShare() {
        const buttons = document.querySelectorAll('.wi-share-btn');
        if (!buttons.length) {
            return;
        }

        buttons.forEach(function (btn) {
            let feedbackTimer = null;
            const labelEl = btn.querySelector('span');
            const originalLabel = labelEl ? labelEl.textContent : '分享';

            function markCopied() {
                if (feedbackTimer !== null) {
                    window.clearTimeout(feedbackTimer);
                }
                btn.classList.add('is-shared');
                if (labelEl) {
                    labelEl.textContent = '已复制';
                }
                showToast('已复制文章标题和链接，快去分享吧');
                feedbackTimer = window.setTimeout(function () {
                    btn.classList.remove('is-shared');
                    if (labelEl) {
                        labelEl.textContent = originalLabel;
                    }
                    feedbackTimer = null;
                }, 1600);
            }

            function copyShareFallback(title, url) {
                const payload = title ? (title + ' ' + url) : url;
                copyText(payload, function (ok) {
                    if (ok) {
                        markCopied();
                    } else {
                        showToast('复制失败，请手动复制地址栏链接');
                    }
                });
            }

            btn.addEventListener('click', function () {
                const title = (btn.getAttribute('data-share-title') || document.title || '').trim();
                const url = (btn.getAttribute('data-share-url') || window.location.href).trim();

                if (navigator.share && typeof navigator.share === 'function') {
                    navigator.share({ title: title, url: url }).then(function () {
                        showToast('分享面板已打开');
                    }).catch(function (err) {
                        if (err && err.name === 'AbortError') {
                            return;
                        }
                        copyShareFallback(title, url);
                    });
                } else {
                    copyShareFallback(title, url);
                }
            });
        });
    }

    /* =================================================================
     * 11. 延迟接管 Typecho 1.3.0 评论回复定位（替代 <head> 4.4KB 阻塞脚本）
     * ================================================================= */
    function initTypechoComment() {
        if (window.TypechoComment && typeof window.TypechoComment.reply === 'function') {
            return;
        }
        window.TypechoComment = {
            dom: function (sel) {
                return document.querySelector(sel);
            },
            visiable: function (el, show) {
                if (el) {
                    el.style.display = show ? '' : 'none';
                }
            },
            create: function (tag, attr) {
                const el = document.createElement(tag);
                if (attr) {
                    for (const key in attr) {
                        if (Object.prototype.hasOwnProperty.call(attr, key)) {
                            el.setAttribute(key, attr[key]);
                        }
                    }
                }
                return el;
            },
            inputParent: function (response, coid) {
                if (!response) {
                    return;
                }
                const form = response.tagName && response.tagName.toLowerCase() === 'form'
                    ? response
                    : response.querySelector('form');
                if (!form) {
                    return;
                }
                let input = form.querySelector('input[name=parent]');
                if (input === null && coid) {
                    input = this.create('input', { type: 'hidden', name: 'parent' });
                    form.appendChild(input);
                }
                if (coid && input) {
                    input.setAttribute('value', String(coid));
                } else if (input && input.parentNode) {
                    input.parentNode.removeChild(input);
                }
            },
            getChild: function (root, node) {
                if (!root || !node) {
                    return null;
                }
                const parentNode = node.parentNode;
                if (parentNode === null) {
                    return null;
                }
                if (parentNode === root) {
                    return node;
                }
                return this.getChild(root, parentNode);
            },
            _respond: function () {
                return this.dom('.respond[id^="respond-"]') || this.dom('.respond');
            },
            reply: function (htmlId, coid, btn) {
                const response = this._respond();
                const comment = this.dom('#' + htmlId);
                if (!response || !comment) {
                    return true;
                }
                const textarea = response.querySelector('textarea[name=text]');
                const child = btn ? this.getChild(comment, btn) : null;
                const holderId = (response.id || 'respond') + '-holder';

                this.inputParent(response, coid);

                if (this.dom('#' + holderId) === null && response.parentNode) {
                    const holder = this.create('div', { id: holderId });
                    response.parentNode.insertBefore(holder, response);
                }

                if (child && child.parentNode === comment) {
                    comment.insertBefore(response, child.nextSibling);
                } else {
                    comment.appendChild(response);
                }

                this.visiable(this.dom('#cancel-comment-reply-link'), true);

                if (textarea) {
                    textarea.focus();
                }

                return false;
            },
            cancelReply: function () {
                const response = this._respond();
                if (!response) {
                    return true;
                }
                const holderId = (response.id || 'respond') + '-holder';
                const holder = this.dom('#' + holderId);

                this.inputParent(response, false);

                if (holder === null || !holder.parentNode) {
                    return true;
                }

                this.visiable(this.dom('#cancel-comment-reply-link'), false);
                holder.parentNode.insertBefore(response, holder);
                return false;
            }
        };
    }

    window.WiPostUtil = {
        showToast: showToast,
        copyText: copyText
    };
    initTypechoComment();

    function init() {
        initTypechoComment();
        initCodeBlocks();
        initVideoLogo();
        initLightbox();
        initMobileToc();
        initPostLike();
        initPostTabs();
        initPostShare();
        initViewBeacon();
        initArticleBgm();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

#!/usr/bin/env node
/**
 * Reproducible zero-dependency asset bundler, minifier, and gzip-9 pre-compressor
 * for WiBlog theme CSS/JS bundles.
 *
 * Usage: node tools/build-theme-assets.mjs
 */
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import zlib from 'node:zlib';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const rootDir = path.resolve(__dirname, '..');
const cssDir = path.join(rootDir, 'usr/themes/wi-blog/assets/css');
const jsDir = path.join(rootDir, 'usr/themes/wi-blog/assets/js');

/**
 * Lexically safe CSS minifier:
 * - Preserves quoted strings and url(...) verbatim
 * - Preserves spaces around +/- inside calc(...) and after media keywords
 * - Never removes space before ":" (avoids breaking descendant pseudo-selectors)
 * - Strips comments and redundant whitespace/trailing semicolons
 */
function minifyCss(source) {
  let out = '';
  const n = source.length;
  let i = 0;

  function flushChunk(chunk) {
    if (!chunk) return;
    let s = chunk.replace(/\s+/g, ' ');
    // Strip space around structural delimiters (NOT '+' or '-' to protect calc(), NOT before ':' to protect descendant pseudo-selectors)
    s = s.replace(/\s*([{};,>~])\s*/g, '$1');
    // Strip space after ':' (property values and media feature colons)
    s = s.replace(/:\s+/g, ':');
    // Strip space immediately after '(' or before ')' (keeps space before '(' for @media ... and (...))
    s = s.replace(/\(\s+/g, '(').replace(/\s+\)/g, ')');
    // Remove trailing semicolon before '}'
    s = s.replace(/;}/g, '}');
    // Safe shorthand compressions outside strings/url(): #aabbcc -> #abc, 0.5 -> .5, and 0px/0em/0rem -> 0 outside math/env functions
    s = s.replace(/#([0-9a-fA-F])\1([0-9a-fA-F])\2([0-9a-fA-F])\3\b/g, '#$1$2$3');
    s = s.replace(/([:\s,(])0\.(\d+)/g, '$1.$2');
    s = s.replace(/(?:calc|env|min|max|clamp)\([^;{}]*\)|([:\s])0(?:px|em|rem)\b/g, (m, pre) => (pre ? pre + '0' : m));
    out += s;
  }

  let buf = '';
  while (i < n) {
    const ch = source[i];
    const next = source[i + 1];

    // Block comment
    if (ch === '/' && next === '*') {
      flushChunk(buf);
      buf = '';
      i += 2;
      while (i < n && !(source[i] === '*' && source[i + 1] === '/')) i++;
      i += 2;
      continue;
    }

    // Quoted string
    if (ch === '"' || ch === "'") {
      flushChunk(buf);
      buf = '';
      const quote = ch;
      let str = ch;
      i++;
      while (i < n) {
        const c = source[i];
        str += c;
        i++;
        if (c === '\\' && i < n) {
          str += source[i];
          i++;
        } else if (c === quote) {
          break;
        }
      }
      out += str;
      continue;
    }

    // url(...) verbatim
    if (
      (ch === 'u' || ch === 'U') &&
      source.slice(i, i + 4).toLowerCase() === 'url('
    ) {
      flushChunk(buf);
      buf = '';
      let urlTok = 'url(';
      i += 4;
      while (i < n && /\s/.test(source[i])) i++;
      if (source[i] === '"' || source[i] === "'") {
        const quote = source[i];
        urlTok += quote;
        i++;
        while (i < n) {
          const c = source[i];
          urlTok += c;
          i++;
          if (c === '\\' && i < n) {
            urlTok += source[i];
            i++;
          } else if (c === quote) {
            break;
          }
        }
        while (i < n && source[i] !== ')') i++;
        if (i < n) {
          urlTok += ')';
          i++;
        }
      } else {
        let inner = '';
        while (i < n && source[i] !== ')') {
          inner += source[i];
          i++;
        }
        urlTok += inner.trim();
        if (i < n) {
          urlTok += ')';
          i++;
        }
      }
      out += urlTok;
      continue;
    }

    buf += ch;
    i++;
  }
  flushChunk(buf);
  return out.replace(/;}/g, '}').trim();
}

const REGEX_PREV_KEYWORDS = new Set([
  'return', 'case', 'throw', 'in', 'instanceof', 'typeof', 'void',
  'delete', 'new', 'do', 'else', 'of', 'yield', 'await'
]);
const REGEX_PREV_PUNCT = new Set([
  '(', '[', '{', ',', ';', ':', '?', '=', '!', '&', '|', '^', '~',
  '+', '-', '*', '/', '%', '<', '>'
]);

function isIdentChar(ch) {
  return !!ch && /[A-Za-z0-9_$]/.test(ch);
}

/**
 * Lexically safe JS minifier:
 * - Accurate scanner for strings, template literals, regex literals, line/block comments
 * - Preserves ASI safety by keeping '\n' between statement boundaries when needed
 * - Verified via vm.Script compile check on every output bundle
 */
function minifyJs(source) {
  const tokens = [];
  const n = source.length;
  let i = 0;

  function lastNonWsToken() {
    for (let k = tokens.length - 1; k >= 0; k--) {
      if (tokens[k].type !== 'ws' && tokens[k].type !== 'nl') return tokens[k];
    }
    return null;
  }

  function canStartRegex() {
    const prev = lastNonWsToken();
    if (!prev) return true;
    if (prev.type === 'word') return REGEX_PREV_KEYWORDS.has(prev.val);
    if (prev.type === 'punct') {
      if (prev.val === '++' || prev.val === '--') return false;
      const lastChar = prev.val[prev.val.length - 1];
      return REGEX_PREV_PUNCT.has(lastChar);
    }
    return false;
  }

  while (i < n) {
    const ch = source[i];
    const next = source[i + 1];

    // Whitespace / Newlines
    if (ch === ' ' || ch === '\t' || ch === '\r' || ch === '\n' || ch === '\f' || ch === '\v') {
      let hasNl = false;
      while (i < n && (source[i] === ' ' || source[i] === '\t' || source[i] === '\r' || source[i] === '\n' || source[i] === '\f' || source[i] === '\v')) {
        if (source[i] === '\n' || source[i] === '\r') hasNl = true;
        i++;
      }
      tokens.push({ type: hasNl ? 'nl' : 'ws', val: hasNl ? '\n' : ' ' });
      continue;
    }

    // Line comment
    if (ch === '/' && next === '/') {
      i += 2;
      while (i < n && source[i] !== '\n' && source[i] !== '\r') i++;
      continue;
    }

    // Block comment
    if (ch === '/' && next === '*') {
      let hasNl = false;
      i += 2;
      while (i < n && !(source[i] === '*' && source[i + 1] === '/')) {
        if (source[i] === '\n' || source[i] === '\r') hasNl = true;
        i++;
      }
      i += 2;
      tokens.push({ type: hasNl ? 'nl' : 'ws', val: hasNl ? '\n' : ' ' });
      continue;
    }

    // String literal
    if (ch === '"' || ch === "'") {
      const quote = ch;
      let str = ch;
      i++;
      while (i < n) {
        const c = source[i];
        str += c;
        i++;
        if (c === '\\' && i < n) {
          str += source[i];
          i++;
        } else if (c === quote) {
          break;
        }
      }
      tokens.push({ type: 'str', val: str });
      continue;
    }

    // Template literal
    if (ch === '`') {
      let str = ch;
      i++;
      while (i < n) {
        const c = source[i];
        str += c;
        i++;
        if (c === '\\' && i < n) {
          str += source[i];
          i++;
        } else if (c === '`') {
          break;
        }
      }
      tokens.push({ type: 'str', val: str });
      continue;
    }

    // Regex literal
    if (ch === '/' && canStartRegex()) {
      let rx = '/';
      i++;
      let inClass = false;
      while (i < n) {
        const c = source[i];
        rx += c;
        i++;
        if (c === '\\' && i < n) {
          rx += source[i];
          i++;
        } else if (c === '[') {
          inClass = true;
        } else if (c === ']') {
          inClass = false;
        } else if (c === '/' && !inClass) {
          break;
        }
      }
      while (i < n && /[a-z]/i.test(source[i])) {
        rx += source[i];
        i++;
      }
      tokens.push({ type: 'regex', val: rx });
      continue;
    }

    // Identifier / number
    if (isIdentChar(ch)) {
      let word = '';
      while (i < n && (isIdentChar(source[i]) || (source[i] === '.' && /^\d+$/.test(word) && /\d/.test(source[i + 1] || '')))) {
        word += source[i];
        i++;
      }
      tokens.push({ type: 'word', val: word });
      continue;
    }

    // Multi-char operators
    const three = source.slice(i, i + 3);
    const two = source.slice(i, i + 2);
    if (three === '===' || three === '!==' || three === '>>>' || three === '...') {
      tokens.push({ type: 'punct', val: three });
      i += 3;
      continue;
    }
    if (
      two === '==' || two === '!=' || two === '<=' || two === '>=' ||
      two === '&&' || two === '||' || two === '??' || two === '++' ||
      two === '--' || two === '+=' || two === '-=' || two === '*=' ||
      two === '/=' || two === '%=' || two === '=>' || two === '<<' ||
      two === '>>' || two === '**' || two === '?.'
    ) {
      tokens.push({ type: 'punct', val: two });
      i += 2;
      continue;
    }

    tokens.push({ type: 'punct', val: ch });
    i++;
  }

  // Re-emit tokens dropping redundant whitespace while keeping ASI-safe newlines
  const NO_NL_AFTER = new Set([
    '{', ';', ',', '(', '[', ':', '?', '=', '&&', '||', '??',
    '+', '-', '*', '/', '%', '!', '&', '|', '^', '~', '<', '>',
    '===', '!==', '==', '!=', '<=', '>=', '+=', '-=', '*=', '/=', '=>'
  ]);
  const NO_NL_BEFORE = new Set([
    '}', ')', ']', ';', ',', ':', '?', '&&', '||', '??',
    '===', '!==', '==', '!=', '<=', '>=', '.'
  ]);

  let out = '';
  let prevSig = null;

  for (let k = 0; k < tokens.length; k++) {
    const tok = tokens[k];
    if (tok.type === 'ws' || tok.type === 'nl') {
      // Find next significant token
      let nextSig = null;
      let hasNl = tok.type === 'nl';
      while (k + 1 < tokens.length && (tokens[k + 1].type === 'ws' || tokens[k + 1].type === 'nl')) {
        k++;
        if (tokens[k].type === 'nl') hasNl = true;
      }
      if (k + 1 < tokens.length) nextSig = tokens[k + 1];
      if (!prevSig || !nextSig) continue;

      const prevLast = prevSig.val[prevSig.val.length - 1];
      const nextFirst = nextSig.val[0];

      // Prevent token merging
      const needsSpace =
        (isIdentChar(prevLast) && isIdentChar(nextFirst)) ||
        (prevLast === '+' && nextFirst === '+') ||
        (prevLast === '-' && nextFirst === '-') ||
        (prevLast === '/' && (nextFirst === '/' || nextFirst === '*')) ||
        (prevSig.type === 'word' && nextSig.type === 'regex') ||
        (prevSig.val === 'in' || prevSig.val === 'of' || prevSig.val === 'return' || prevSig.val === 'throw' || prevSig.val === 'case' || prevSig.val === 'typeof' || prevSig.val === 'void' || prevSig.val === 'delete' || prevSig.val === 'new' || prevSig.val === 'else') && (nextSig.type === 'str' || nextSig.type === 'regex' || isIdentChar(nextFirst));

      // Keep newline where ASI might apply (e.g. after return/break/continue/throw, or between expressions/statements)
      const needsNl =
        hasNl &&
        !NO_NL_AFTER.has(prevSig.val) &&
        !NO_NL_BEFORE.has(nextSig.val) &&
        !(prevSig.type === 'word' && prevSig.val === 'else');

      if (needsNl) {
        out += '\n';
      } else if (needsSpace) {
        out += ' ';
      }
      continue;
    }

    out += tok.val;
    prevSig = tok;
  }

  return out.trim();
}

function validateCss(name, css) {
  let depth = 0;
  let inStr = null;
  for (let i = 0; i < css.length; i++) {
    const c = css[i];
    if (inStr) {
      if (c === '\\') { i++; continue; }
      if (c === inStr) inStr = null;
      continue;
    }
    if (c === '"' || c === "'") { inStr = c; continue; }
    if (c === '{') depth++;
    else if (c === '}') depth--;
    if (depth < 0) throw new Error(`Unbalanced '}' in ${name}`);
  }
  if (depth !== 0) throw new Error(`Unbalanced braces (depth=${depth}) in ${name}`);
  // Verify calc(...) kept spaces around + / -
  const badCalc = css.match(/calc\([^)]*(?:\d|%|px|rem|em|vw|vh)[+-](?:\d|var\()/g);
  if (badCalc) {
    throw new Error(`Broken calc() spacing in ${name}: ${badCalc[0]}`);
  }
}

function writeWithCompressed(filePath, content) {
  const buf = Buffer.from(content, 'utf8');
  fs.writeFileSync(filePath, buf);
  const gz = zlib.gzipSync(buf, { level: 9 });
  fs.writeFileSync(filePath + '.gz', gz);
  const br = zlib.brotliCompressSync(buf, {
    params: { [zlib.constants.BROTLI_PARAM_QUALITY]: 11 }
  });
  fs.writeFileSync(filePath + '.br', br);
  return { raw: buf.length, gz: gz.length, br: br.length };
}

function buildCssBundle(outName, inputs) {
  const srcParts = inputs.map((f) => fs.readFileSync(path.join(cssDir, f), 'utf8'));
  const origBytes = srcParts.reduce((a, b) => a + Buffer.byteLength(b, 'utf8'), 0);
  const minified = srcParts.map(minifyCss).join('\n');
  validateCss(outName, minified);
  const { raw, gz, br } = writeWithCompressed(path.join(cssDir, outName), minified);
  console.log(`CSS ${outName.padEnd(20)} src=${String(origBytes).padStart(7)}B -> min=${String(raw).padStart(7)}B -> gz=${String(gz).padStart(6)}B -> br=${String(br).padStart(6)}B`);
}

function buildJsBundle(outName, inputs) {
  const srcParts = inputs.map((f) => fs.readFileSync(path.join(jsDir, f), 'utf8'));
  const origBytes = srcParts.reduce((a, b) => a + Buffer.byteLength(b, 'utf8'), 0);
  const minified = srcParts.map(minifyJs).join(';\n');
  // Syntax check via V8 parser
  new vm.Script(minified, { filename: outName });
  const { raw, gz, br } = writeWithCompressed(path.join(jsDir, outName), minified);
  console.log(`JS  ${outName.padEnd(20)} src=${String(origBytes).padStart(7)}B -> min=${String(raw).padStart(7)}B -> gz=${String(gz).padStart(6)}B -> br=${String(br).padStart(6)}B`);
}

buildCssBundle('core.min.css', ['tokens.css', 'chrome.css', 'ripro-chrome.css', 'popup.css']);
buildCssBundle('home.min.css', ['home.css', 'ripro-home.css']);
buildCssBundle('post.min.css', ['post.css', 'ripro-post.css', 'prism-wi.css']);
buildCssBundle('archive.min.css', ['archive.css']);
buildCssBundle('pages.min.css', ['pages.css']);
buildCssBundle('cosmic-404.min.css', ['cosmic-404.css']);
if (fs.existsSync(path.join(cssDir, 'van-fx.css'))) {
  buildCssBundle('van-fx.min.css', ['van-fx.css']);
}

buildJsBundle('core.min.js', ['popup.js', 'main.js', 'ripro-chrome.js']);
buildJsBundle('home.min.js', ['ripro-home.js']);
buildJsBundle('post-enhance.min.js', ['post-enhance.js', 'ripro-post.js']);
buildJsBundle('poster.min.js', ['ripro-poster.js']);
buildJsBundle('cosmic-404.min.js', ['cosmic-404.js']);
if (fs.existsSync(path.join(jsDir, 'van-fx.js'))) {
  buildJsBundle('van-fx.min.js', ['van-fx.js']);
}

// Optional: compress WiShop plugin front/admin assets when present (guarded for parallel builds)
const wishopAssetsDir = path.join(rootDir, 'usr/plugins/WiShop/assets');
if (fs.existsSync(wishopAssetsDir)) {
  for (const base of ['wishop-front', 'wishop-admin']) {
    const cssSrcPath = path.join(wishopAssetsDir, base + '.css');
    if (fs.existsSync(cssSrcPath)) {
      const src = fs.readFileSync(cssSrcPath, 'utf8');
      const min = minifyCss(src);
      validateCss(base + '.min.css', min);
      const { raw, gz, br } = writeWithCompressed(path.join(wishopAssetsDir, base + '.min.css'), min);
      console.log(`CSS ${(base + '.min.css').padEnd(20)} src=${String(Buffer.byteLength(src, 'utf8')).padStart(7)}B -> min=${String(raw).padStart(7)}B -> gz=${String(gz).padStart(6)}B -> br=${String(br).padStart(6)}B`);
    }
    const jsSrcPath = path.join(wishopAssetsDir, base + '.js');
    if (fs.existsSync(jsSrcPath)) {
      const src = fs.readFileSync(jsSrcPath, 'utf8');
      const min = minifyJs(src);
      new vm.Script(min, { filename: base + '.min.js' });
      const { raw, gz, br } = writeWithCompressed(path.join(wishopAssetsDir, base + '.min.js'), min);
      console.log(`JS  ${(base + '.min.js').padEnd(20)} src=${String(Buffer.byteLength(src, 'utf8')).padStart(7)}B -> min=${String(raw).padStart(7)}B -> gz=${String(gz).padStart(6)}B -> br=${String(br).padStart(6)}B`);
    }
  }
}

// Also pre-compress unminified cosmic-404 assets for 404.php (owned by backend-opt)
for (const [dir, name] of [[cssDir, 'cosmic-404.css'], [jsDir, 'cosmic-404.js']]) {
  const buf = fs.readFileSync(path.join(dir, name));
  fs.writeFileSync(path.join(dir, name + '.gz'), zlib.gzipSync(buf, { level: 9 }));
  fs.writeFileSync(path.join(dir, name + '.br'), zlib.brotliCompressSync(buf, {
    params: { [zlib.constants.BROTLI_PARAM_QUALITY]: 11 }
  }));
}

// Pre-compress SVG vector assets in assets/img/ for Nginx gzip_static / brotli_static
const imgDir = path.join(rootDir, 'usr/themes/wi-blog/assets/img');
if (fs.existsSync(imgDir)) {
  for (const name of fs.readdirSync(imgDir).sort()) {
    if (!name.endsWith('.svg')) continue;
    const fullPath = path.join(imgDir, name);
    const buf = fs.readFileSync(fullPath);
    const gz = zlib.gzipSync(buf, { level: 9 });
    const br = zlib.brotliCompressSync(buf, {
      params: { [zlib.constants.BROTLI_PARAM_QUALITY]: 11 }
    });
    fs.writeFileSync(fullPath + '.gz', gz);
    fs.writeFileSync(fullPath + '.br', br);
    console.log(`SVG ${name.padEnd(20)} raw=${String(buf.length).padStart(7)}B -> gz=${String(gz.length).padStart(6)}B -> br=${String(br.length).padStart(6)}B`);
  }
}
console.log('Done.');

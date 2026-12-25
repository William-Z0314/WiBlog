#!/usr/bin/env bash
# WiBlog FastCGI & APCu 缓存预热脚本
# 用法：bash tools/warm-cache.sh [host] [ip]
# 在远端服务器本机执行时通过 --resolve 直连 127.0.0.1:443，零外网抖动。

set -euo pipefail

HOST="${1:?用法: bash tools/warm-cache.sh <domain> [ip]}"
IP="${2:-127.0.0.1}"
BASE="https://${HOST}"

warm_url() {
    local path="$1"
    local status cache ttfb
    local out
    out=$(curl -sS -o /dev/null -D - \
        --resolve "${HOST}:443:${IP}" \
        --http2 \
        -H "Accept-Encoding: gzip, deflate" \
        -H "User-Agent: WiBlogCacheWarmer/1.0" \
        -w "\nWARM_STAT %{http_code} %{time_starttransfer}" \
        "${BASE}${path}" 2>/dev/null || true)
    cache=$(printf '%s\n' "$out" | awk -F': ' 'tolower($1)=="x-fastcgi-cache"{gsub(/\r/,"",$2); print $2; exit}')
    status=$(printf '%s\n' "$out" | awk '/^WARM_STAT /{print $2; exit}')
    ttfb=$(printf '%s\n' "$out" | awk '/^WARM_STAT /{printf "%.1fms", $3*1000; exit}')
    printf "  %-52s HTTP=%-3s CACHE=%-6s TTFB=%s\n" "$path" "${status:-ERR}" "${cache:-NONE}" "${ttfb:-?}"
}

echo "=== Warming core routes on ${BASE} (${IP}) ==="

# 1. 核心入口与只读公开 AJAX 接口
CORE_PATHS=(
    "/"
    "/action/wiadmin?do=home-cat-posts&cat=all&page=1"
    "/action/wiadmin?do=site-notify"
    "/archives.html"
    "/tags.html"
    "/links.html"
)

for p in "${CORE_PATHS[@]}"; do
    warm_url "$p"
done

# 2. 从 sitemap.xml 自动发现热门分类与最新 12 篇文章
SITEMAP_XML=$(curl -sS --resolve "${HOST}:443:${IP}" --http2 "${BASE}/sitemap.xml" 2>/dev/null || true)

if [ -n "$SITEMAP_XML" ]; then
    echo "=== Warming categories & top posts from sitemap.xml ==="
    CAT_PATHS=$(printf '%s\n' "$SITEMAP_XML" \
        | grep -oE "https?://${HOST}/category/[^<\" ]+" \
        | sed -E "s#https?://${HOST}##" \
        | head -n 8 || true)
    for cp in $CAT_PATHS; do
        warm_url "$cp"
        warm_url "${cp}?wsort=views"
    done

    POST_PATHS=$(printf '%s\n' "$SITEMAP_XML" \
        | grep -oE "https?://${HOST}/archives/[0-9]+/" \
        | sed -E "s#https?://${HOST}##" \
        | head -n 12 || true)
    for pp in $POST_PATHS; do
        warm_url "$pp"
    done
fi

echo "=== Warm-up complete ==="

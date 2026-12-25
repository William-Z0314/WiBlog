#!/usr/bin/env php
<?php
/**
 * 非破坏性 480w 列表缩略图批量生成器（严格兼容 PHP 7.4+）
 *
 * 用法：php tools/gen-thumbs.php [uploads_dir] [--force]
 * - 扫描 /usr/uploads/*.{webp,jpg,jpeg,png}（跳过 *-480w.webp、*_icon_* 与宽 <= 520px 的小图）
 * - 原图完整保留，同目录输出 <stem>-480w.webp（GD 高质量重采样，quality=80，保留 Alpha 通道）
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only.\n");
    exit(1);
}

if (!extension_loaded('gd') || !function_exists('imagewebp')) {
    fwrite(STDERR, "GD extension with WebP support is required.\n");
    exit(1);
}

$force = false;
$uploadsDir = '';
for ($i = 1; $i < $argc; $i++) {
    $arg = (string) $argv[$i];
    if ($arg === '--force') {
        $force = true;
    } elseif ($uploadsDir === '') {
        $uploadsDir = $arg;
    }
}
if ($uploadsDir === '') {
    $uploadsDir = dirname(__DIR__) . '/usr/uploads';
}
$uploadsDir = rtrim($uploadsDir, '/');
if (!is_dir($uploadsDir)) {
    fwrite(STDERR, "Directory not found: {$uploadsDir}\n");
    exit(1);
}

$targetWidth = 480;
$minWidth = 520;
$quality = 80;

$stats = [
    'scanned'        => 0,
    'generated'      => 0,
    'skipped_exists' => 0,
    'skipped_small'  => 0,
    'skipped_other'  => 0,
    'errors'         => 0,
    'orig_bytes'     => 0,
    'thumb_bytes'    => 0,
];

$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($uploadsDir, FilesystemIterator::SKIP_DOTS)
);

foreach ($it as $fileInfo) {
    if (!$fileInfo->isFile()) {
        continue;
    }
    $path = $fileInfo->getPathname();
    $base = $fileInfo->getFilename();
    $ext = strtolower($fileInfo->getExtension());
    if (!in_array($ext, ['webp', 'jpg', 'jpeg', 'png'], true)) {
        continue;
    }
    if (preg_match('/-480w\.webp$/i', $base) || strpos($base, '_icon_') !== false) {
        $stats['skipped_other']++;
        continue;
    }

    $stats['scanned']++;
    $stem = pathinfo($path, PATHINFO_FILENAME);
    $destPath = dirname($path) . '/' . $stem . '-480w.webp';

    if (!$force && is_file($destPath) && filesize($destPath) > 0) {
        $stats['skipped_exists']++;
        continue;
    }

    $info = @getimagesize($path);
    if (!is_array($info) || empty($info[0]) || empty($info[1])) {
        $stats['errors']++;
        continue;
    }
    $srcW = (int) $info[0];
    $srcH = (int) $info[1];
    if ($srcW <= $minWidth || $srcH <= 0) {
        $stats['skipped_small']++;
        continue;
    }

    $type = (int) ($info[2] ?? 0);
    $src = null;
    if ($type === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp')) {
        $src = @imagecreatefromwebp($path);
    } elseif ($type === IMAGETYPE_JPEG && function_exists('imagecreatefromjpeg')) {
        $src = @imagecreatefromjpeg($path);
    } elseif ($type === IMAGETYPE_PNG && function_exists('imagecreatefrompng')) {
        $src = @imagecreatefrompng($path);
    }
    if (!$src) {
        $stats['errors']++;
        continue;
    }

    $dstW = $targetWidth;
    $dstH = max(1, (int) round($srcH * ($dstW / $srcW)));
    $dst = @imagecreatetruecolor($dstW, $dstH);
    if (!$dst) {
        @imagedestroy($src);
        $stats['errors']++;
        continue;
    }
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
    imagefill($dst, 0, 0, $transparent);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
    @imagedestroy($src);

    $tmp = $destPath . '.' . getmypid() . '.tmp';
    $ok = @imagewebp($dst, $tmp, $quality);
    @imagedestroy($dst);

    if (!$ok || !is_file($tmp) || filesize($tmp) <= 0) {
        @unlink($tmp);
        $stats['errors']++;
        continue;
    }
    if (!@rename($tmp, $destPath)) {
        @unlink($tmp);
        $stats['errors']++;
        continue;
    }
    @chmod($destPath, 0644);

    $origBytes = (int) @filesize($path);
    $thumbBytes = (int) @filesize($destPath);
    $stats['generated']++;
    $stats['orig_bytes'] += $origBytes;
    $stats['thumb_bytes'] += $thumbBytes;
}

$origKb = round($stats['orig_bytes'] / 1024, 1);
$thumbKb = round($stats['thumb_bytes'] / 1024, 1);
$savedPct = $stats['orig_bytes'] > 0
    ? round((1 - $stats['thumb_bytes'] / $stats['orig_bytes']) * 100, 1)
    : 0.0;

echo sprintf(
    "gen-thumbs done: scanned=%d generated=%d skipped_exists=%d skipped_small=%d skipped_other=%d errors=%d | orig=%.1fKB -> 480w=%.1fKB (saved %.1f%%)\n",
    $stats['scanned'],
    $stats['generated'],
    $stats['skipped_exists'],
    $stats['skipped_small'],
    $stats['skipped_other'],
    $stats['errors'],
    $origKb,
    $thumbKb,
    $savedPct
);

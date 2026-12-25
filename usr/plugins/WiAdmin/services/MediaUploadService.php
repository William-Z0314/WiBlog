<?php

namespace TypechoPlugin\WiAdmin\Services;

use Typecho\Common;
use TypechoPlugin\WiAdmin\Action;
use TypechoPlugin\WiAdmin\Db;
use Widget\Upload;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 编辑器粘贴/拖拽上传与本地 GD 压缩转 WebP 服务（#3）
 */
class MediaUploadService
{
    /** 单图最大体积：10MB */
    private const MAX_BYTES = 10485760;

    /** 音视频最大体积：50MB */
    private const MAX_MEDIA_BYTES = 52428800;

    /** 允许的图片 MIME 与默认扩展名 */
    private const ALLOWED_MIMES = [
        'image/jpeg'    => 'jpg',
        'image/png'     => 'png',
        'image/gif'     => 'gif',
        'image/webp'    => 'webp',
        'image/svg+xml' => 'svg',
    ];

    /** 允许的音视频 MIME 与默认扩展名 */
    private const ALLOWED_MEDIA_MIMES = [
        'audio/mpeg'       => 'mp3',
        'audio/mp3'        => 'mp3',
        'audio/mp4'        => 'm4a',
        'audio/x-m4a'      => 'm4a',
        'audio/aac'        => 'aac',
        'audio/ogg'        => 'ogg',
        'application/ogg'  => 'ogg',
        'audio/wav'        => 'wav',
        'audio/x-wav'      => 'wav',
        'audio/flac'       => 'flac',
        'audio/x-flac'     => 'flac',
        'video/mp4'        => 'mp4',
        'video/webm'       => 'webm',
        'video/quicktime'  => 'mov',
    ];

    /**
     * 处理粘贴/拖拽上传请求，压缩转换后写入 usr/uploads/YYYY/MM/ 并注册 Typecho 附件表
     */
    public static function handlePasteUpload(Action $action): array
    {
        $file = self::pickUploadedFile();
        if ($file === null) {
            return self::error('未接收到图片文件。');
        }

        $uploadErr = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($uploadErr !== UPLOAD_ERR_OK) {
            return self::error(self::uploadErrorMessage($uploadErr));
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            return self::error('无效的上传临时文件。');
        }

        $origName = (string) ($file['name'] ?? 'image');
        $mime = self::detectMime($tmpPath, $origName);
        $isImage = isset(self::ALLOWED_MIMES[$mime]);
        $isMedia = isset(self::ALLOWED_MEDIA_MIMES[$mime]);
        if (!$isImage && !$isMedia) {
            return self::error('不支持的文件格式（检测到：' . $mime . '）。支持图片、MP3/M4A/OGG/WAV/FLAC 音频与 MP4/WebM 视频。');
        }

        $origSize = (int) @filesize($tmpPath);
        $maxBytes = $isMedia ? self::MAX_MEDIA_BYTES : self::MAX_BYTES;
        if ($origSize <= 0 || $origSize > $maxBytes) {
            $maxMb = (int) round($maxBytes / 1048576);
            return self::error('文件大小须在 1 字节至 ' . $maxMb . 'MB 之间。');
        }

        // SVG 基础安全校验，拒绝包含脚本或事件处理器的矢量文件
        if ($mime === 'image/svg+xml') {
            $svgRaw = (string) @file_get_contents($tmpPath);
            if ($svgRaw === '' || preg_match('/<script\b|javascript:|on[a-z]+\s*=/i', $svgRaw)) {
                return self::error('SVG 文件包含不安全的脚本内容，已被拦截。');
            }
        }

        $uploadBaseRel = defined('__TYPECHO_UPLOAD_DIR__') ? (string) __TYPECHO_UPLOAD_DIR__ : Upload::UPLOAD_DIR;
        $uploadRoot = defined('__TYPECHO_UPLOAD_ROOT_DIR__') ? (string) __TYPECHO_UPLOAD_ROOT_DIR__ : (string) __TYPECHO_ROOT_DIR__;
        $ym = date('Y') . '/' . date('m');
        $targetDir = rtrim($uploadRoot, '/') . '/' . trim($uploadBaseRel, '/') . '/' . $ym;

        if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
            return self::error('无法创建上传目录，请检查 usr/uploads 目录写权限。');
        }
        if (!is_writable($targetDir)) {
            return self::error('上传目录不可写，请检查 usr/uploads 权限。');
        }

        $webpEnabled = (string) Db::setting('upload_webp_enabled', '1') === '1';
        $quality = max(40, min(98, (int) Db::setting('upload_webp_quality', '82')));
        $displaySettings = Db::displaySettings();
        $disableCrop = !empty($displaySettings['disable_upload_crop']);
        $maxWidth = $disableCrop ? 0 : max(0, min(4096, (int) Db::setting('upload_max_width', '1920')));

        $baseRand = date('YmdHis') . '_' . bin2hex(random_bytes(6));
        $finalExt = $isMedia ? self::ALLOWED_MEDIA_MIMES[$mime] : self::ALLOWED_MIMES[$mime];
        $finalMime = $mime;
        $targetPath = '';
        $converted = false;

        // 仅普通位图走 GD 压缩转 WebP；GIF / SVG / 音视频原样保存
        if ($isImage && $mime !== 'image/gif' && $mime !== 'image/svg+xml' && self::canUseGd($mime)) {
            $processed = self::processWithGd($tmpPath, $mime, $targetDir, $baseRand, $webpEnabled, $quality, $maxWidth);
            if ($processed !== null) {
                $targetPath = $processed['path'];
                $finalExt = $processed['ext'];
                $finalMime = $processed['mime'];
                $converted = $processed['converted'];
            }
        }

        // 未走 GD 或降级保留原文件
        if ($targetPath === '') {
            $targetPath = $targetDir . '/' . $baseRand . '.' . $finalExt;
            if (!@move_uploaded_file($tmpPath, $targetPath)) {
                return self::error('保存上传图片失败。');
            }
        }

        // 为普通位图顺手生成 480w 列表缩略图副本（失败静默忽略，绝不影响上传）
        if ($isImage && $mime !== 'image/gif' && $mime !== 'image/svg+xml') {
            self::generateThumb480w($targetPath, 480, 80);
        }

        $finalSize = (int) @filesize($targetPath);
        $fileName = basename($targetPath);
        $relPath = '/' . trim($uploadBaseRel, '/') . '/' . $ym . '/' . $fileName;
        $options = $action->getOptions();
        $baseUrl = defined('__TYPECHO_UPLOAD_URL__') ? (string) __TYPECHO_UPLOAD_URL__ : (string) $options->siteUrl;
        $publicUrl = Common::url($relPath, $baseUrl);

        $displayName = self::buildDisplayName($origName, $finalExt, $fileName);
        $parentCid = max(0, (int) $action->getRequest()->get('cid', 0));
        $insertId = self::registerAttachment($action, [
            'name' => $displayName,
            'path' => $relPath,
            'size' => $finalSize,
            'type' => $finalExt,
            'mime' => $finalMime,
        ], $parentCid);

        Db::log(
            'media.upload',
            'att:' . $insertId,
            $fileName . ' (' . round($finalSize / 1024, 1) . ' KB' . ($converted ? ', WebP' : '') . ')'
        );

        return [
            'ok'        => true,
            'url'       => $publicUrl,
            'cid'       => $insertId,
            'name'      => $displayName,
            'mime'      => $finalMime,
            'size'      => $finalSize,
            'converted' => $converted,
            'message'   => '上传成功',
        ];
    }

    /**
     * 处理站点 ICON 上传：位图等比缩放至最大 256×256（绝不放大）并自动压缩为 WebP，写入 /usr/uploads/YYYY/MM/
     */
    public static function handleSiteIconUpload(Action $action): array
    {
        $file = self::pickUploadedFile();
        if ($file === null) {
            return self::error('未接收到图标文件。');
        }

        $uploadErr = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($uploadErr !== UPLOAD_ERR_OK) {
            return self::error(self::uploadErrorMessage($uploadErr));
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            return self::error('无效的上传临时文件。');
        }

        $origName = (string) ($file['name'] ?? 'site-icon');
        $mime = self::detectMime($tmpPath, $origName);
        if (!isset(self::ALLOWED_MIMES[$mime])) {
            return self::error('不支持的图标格式（检测到：' . $mime . '），请上传 PNG、JPG、WebP、GIF 或 SVG 图片。');
        }

        $origSize = (int) @filesize($tmpPath);
        if ($origSize <= 0 || $origSize > self::MAX_BYTES) {
            return self::error('图标文件大小须在 1 字节至 10MB 之间。');
        }

        $uploadBaseRel = defined('__TYPECHO_UPLOAD_DIR__') ? (string) __TYPECHO_UPLOAD_DIR__ : Upload::UPLOAD_DIR;
        $uploadRoot = defined('__TYPECHO_UPLOAD_ROOT_DIR__') ? (string) __TYPECHO_UPLOAD_ROOT_DIR__ : (string) __TYPECHO_ROOT_DIR__;
        $ym = date('Y') . '/' . date('m');
        $targetDir = rtrim($uploadRoot, '/') . '/' . trim($uploadBaseRel, '/') . '/' . $ym;

        if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
            return self::error('无法创建上传目录，请检查 usr/uploads 目录写权限。');
        }
        if (!is_writable($targetDir)) {
            return self::error('上传目录不可写，请检查 usr/uploads 权限。');
        }

        $baseName = time() . '_icon_' . bin2hex(random_bytes(4));

        if ($mime === 'image/svg+xml') {
            $svgRaw = (string) @file_get_contents($tmpPath);
            if ($svgRaw === '' || preg_match('/<script\b|<foreignObject\b|<iframe\b|<object\b|<embed\b|javascript:|vbscript:|on[a-z]+\s*=/i', $svgRaw)) {
                return self::error('SVG 图标包含不安全内容，已被拦截。');
            }
            $targetPath = $targetDir . '/' . $baseName . '.svg';
            if (!@move_uploaded_file($tmpPath, $targetPath)) {
                return self::error('保存 SVG 图标失败。');
            }
            @chmod($targetPath, 0644);
            $finalSize = (int) @filesize($targetPath);
            if ($finalSize <= 0) {
                @unlink($targetPath);
                return self::error('保存的 SVG 图标为空。');
            }
            $width = 0;
            $height = 0;
            $finalMime = 'image/svg+xml';
        } else {
            $targetPath = $targetDir . '/' . $baseName . '.webp';
            $conv = self::convertIconToWebp($tmpPath, $mime, $targetPath, 256, 85);
            if (empty($conv['ok'])) {
                return self::error((string) ($conv['message'] ?? '图标转换为 WebP 失败。'));
            }
            $finalSize = (int) $conv['size'];
            $width = (int) $conv['width'];
            $height = (int) $conv['height'];
            $finalMime = 'image/webp';
        }

        $fileName = basename($targetPath);
        $relPath = '/' . trim($uploadBaseRel, '/') . '/' . $ym . '/' . $fileName;
        $options = $action->getOptions();
        $baseUrl = defined('__TYPECHO_UPLOAD_URL__') ? (string) __TYPECHO_UPLOAD_URL__ : (string) $options->siteUrl;
        $publicUrl = Common::url($relPath, $baseUrl);

        Db::log(
            'site_icon.upload',
            'icon',
            $fileName . ' (' . round($finalSize / 1024, 1) . ' KB' . ($width > 0 ? (', ' . $width . 'x' . $height) : '') . ')'
        );

        return [
            'ok'      => true,
            'url'     => $publicUrl,
            'path'    => $relPath,
            'size'    => $finalSize,
            'width'   => $width,
            'height'  => $height,
            'mime'    => $finalMime,
            'message' => '图标上传并压缩成功',
        ];
    }

    /**
     * 将位图（PNG/JPEG/WebP/GIF）保留透明通道、等比缩放至最大 $maxDim×$maxDim（不放大）并编码为 WebP
     */
    public static function convertIconToWebp(
        string $srcPath,
        string $mime,
        string $destPath,
        int $maxDim = 256,
        int $quality = 85
    ): array {
        if (!extension_loaded('gd') || !function_exists('imagewebp')) {
            return ['ok' => false, 'message' => '服务器 GD 库未启用 WebP 编码支持。'];
        }

        $src = null;
        if ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
            $src = @imagecreatefrompng($srcPath);
        } elseif ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
            $src = @imagecreatefromjpeg($srcPath);
        } elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
            $src = @imagecreatefromwebp($srcPath);
        } elseif ($mime === 'image/gif' && function_exists('imagecreatefromgif')) {
            $src = @imagecreatefromgif($srcPath);
        }

        if (!$src) {
            return ['ok' => false, 'message' => '无法解析上传的图片文件，请检查文件是否损坏。'];
        }

        if ($mime === 'image/jpeg' && function_exists('exif_read_data') && function_exists('imagerotate')) {
            $exif = @exif_read_data($srcPath);
            $orientation = is_array($exif) && isset($exif['Orientation']) ? (int) $exif['Orientation'] : 1;
            if ($orientation === 3) {
                $rot = @imagerotate($src, 180, 0);
                if ($rot) {
                    @imagedestroy($src);
                    $src = $rot;
                }
            } elseif ($orientation === 6) {
                $rot = @imagerotate($src, -90, 0);
                if ($rot) {
                    @imagedestroy($src);
                    $src = $rot;
                }
            } elseif ($orientation === 8) {
                $rot = @imagerotate($src, 90, 0);
                if ($rot) {
                    @imagedestroy($src);
                    $src = $rot;
                }
            }
        }

        if (!imageistruecolor($src) && function_exists('imagepalettetotruecolor')) {
            @imagepalettetotruecolor($src);
        }
        imagealphablending($src, true);
        imagesavealpha($src, true);

        $srcW = imagesx($src);
        $srcH = imagesy($src);
        if ($srcW <= 0 || $srcH <= 0) {
            @imagedestroy($src);
            return ['ok' => false, 'message' => '图片尺寸无效。'];
        }

        $img = $src;
        if ($maxDim > 0 && ($srcW > $maxDim || $srcH > $maxDim)) {
            $scale = min($maxDim / $srcW, $maxDim / $srcH);
            $dstW = max(1, (int) round($srcW * $scale));
            $dstH = max(1, (int) round($srcH * $scale));
            $dst = @imagecreatetruecolor($dstW, $dstH);
            if (!$dst) {
                @imagedestroy($src);
                return ['ok' => false, 'message' => '创建缩放画布失败。'];
            }
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            imagefill($dst, 0, 0, $transparent);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
            @imagedestroy($src);
            $img = $dst;
        }

        if (!imageistruecolor($img) && function_exists('imagepalettetotruecolor')) {
            @imagepalettetotruecolor($img);
        }
        imagealphablending($img, true);
        imagesavealpha($img, true);

        $encoded = @imagewebp($img, $destPath, max(40, min(98, $quality)));
        @imagedestroy($img);

        if (!$encoded || !is_file($destPath)) {
            @unlink($destPath);
            return ['ok' => false, 'message' => '编码 WebP 图标失败。'];
        }

        $finalSize = (int) @filesize($destPath);
        $info = @getimagesize($destPath);
        if ($finalSize <= 0 || !is_array($info) || (int) ($info[2] ?? 0) !== IMAGETYPE_WEBP) {
            @unlink($destPath);
            return ['ok' => false, 'message' => '生成的 WebP 图标校验失败。'];
        }

        @chmod($destPath, 0644);

        return [
            'ok'     => true,
            'path'   => $destPath,
            'size'   => $finalSize,
            'width'  => (int) $info[0],
            'height' => (int) $info[1],
            'mime'   => 'image/webp',
        ];
    }

    /**
     * 为本地位图非破坏性生成 *-480w.webp 列表缩略图（仅宽 > 520px 时生成，失败静默返回 null）
     */
    public static function generateThumb480w(string $srcPath, int $targetWidth = 480, int $quality = 80): ?string
    {
        try {
            if (!is_file($srcPath) || !extension_loaded('gd') || !function_exists('imagewebp')) {
                return null;
            }
            if (preg_match('/-480w\.webp$/i', $srcPath)) {
                return null;
            }
            $info = @getimagesize($srcPath);
            if (!is_array($info) || empty($info[0]) || empty($info[1])) {
                return null;
            }
            $srcW = (int) $info[0];
            $srcH = (int) $info[1];
            if ($srcW <= 520 || $srcH <= 0) {
                return null;
            }

            $type = (int) ($info[2] ?? 0);
            $src = null;
            if ($type === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp')) {
                $src = @imagecreatefromwebp($srcPath);
            } elseif ($type === IMAGETYPE_JPEG && function_exists('imagecreatefromjpeg')) {
                $src = @imagecreatefromjpeg($srcPath);
            } elseif ($type === IMAGETYPE_PNG && function_exists('imagecreatefrompng')) {
                $src = @imagecreatefrompng($srcPath);
            }
            if (!$src) {
                return null;
            }

            $dstW = max(160, $targetWidth);
            $dstH = max(1, (int) round($srcH * ($dstW / $srcW)));
            $dst = @imagecreatetruecolor($dstW, $dstH);
            if (!$dst) {
                @imagedestroy($src);
                return null;
            }
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            imagefill($dst, 0, 0, $transparent);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
            @imagedestroy($src);

            $dir = dirname($srcPath);
            $stem = pathinfo($srcPath, PATHINFO_FILENAME);
            $destPath = $dir . '/' . $stem . '-480w.webp';
            $tmpDest = $destPath . '.' . getmypid() . '.tmp';

            $ok = @imagewebp($dst, $tmpDest, max(40, min(95, $quality)));
            @imagedestroy($dst);

            if (!$ok || !is_file($tmpDest) || (int) @filesize($tmpDest) <= 0) {
                @unlink($tmpDest);
                return null;
            }
            if (!@rename($tmpDest, $destPath)) {
                @unlink($tmpDest);
                return null;
            }
            @chmod($destPath, 0644);
            return $destPath;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * 检测服务器图片处理能力（供后台设置面板展示）
     */
    public static function capabilities(): array
    {
        $gd = extension_loaded('gd') && function_exists('gd_info');
        $info = $gd ? gd_info() : [];
        return [
            'gd'        => $gd,
            'webp'      => $gd && function_exists('imagewebp'),
            'jpeg'      => $gd && function_exists('imagejpeg'),
            'png'       => $gd && function_exists('imagepng'),
            'gd_ver'    => isset($info['GD Version']) ? (string) $info['GD Version'] : '',
            'max_bytes' => self::MAX_BYTES,
        ];
    }

    private static function pickUploadedFile(): ?array
    {
        if (empty($_FILES)) {
            return null;
        }
        if (isset($_FILES['file']) && is_array($_FILES['file'])) {
            return $_FILES['file'];
        }
        if (isset($_FILES['image']) && is_array($_FILES['image'])) {
            return $_FILES['image'];
        }
        foreach ($_FILES as $item) {
            if (is_array($item) && isset($item['tmp_name'])) {
                return $item;
            }
        }
        return null;
    }

    private static function detectMime(string $tmpPath, string $origName): string
    {
        $mime = '';
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $detected = @finfo_file($finfo, $tmpPath);
                @finfo_close($finfo);
                if (is_string($detected) && $detected !== '') {
                    $mime = strtolower(trim($detected));
                }
            }
        }

        if ($mime === '' || $mime === 'application/octet-stream' || $mime === 'text/plain' || $mime === 'text/xml') {
            $imgInfo = @getimagesize($tmpPath);
            $ext = strtolower((string) pathinfo($origName, PATHINFO_EXTENSION));
            if (is_array($imgInfo) && !empty($imgInfo['mime'])) {
                $mime = strtolower((string) $imgInfo['mime']);
            } elseif ($ext === 'svg') {
                $head = (string) @file_get_contents($tmpPath, false, null, 0, 512);
                if (stripos($head, '<svg') !== false) {
                    $mime = 'image/svg+xml';
                }
            } else {
                $extMap = [
                    'mp3' => 'audio/mpeg',
                    'm4a' => 'audio/mp4',
                    'aac' => 'audio/aac',
                    'ogg' => 'audio/ogg',
                    'wav' => 'audio/wav',
                    'flac' => 'audio/flac',
                    'mp4' => 'video/mp4',
                    'webm' => 'video/webm',
                    'mov' => 'video/quicktime',
                ];
                if (isset($extMap[$ext])) {
                    $mime = $extMap[$ext];
                }
            }
        }

        if ($mime === 'image/jpg' || $mime === 'image/pjpeg') {
            $mime = 'image/jpeg';
        }
        return $mime;
    }

    private static function canUseGd(string $mime): bool
    {
        if (!extension_loaded('gd')) {
            return false;
        }
        if ($mime === 'image/jpeg') {
            return function_exists('imagecreatefromjpeg');
        }
        if ($mime === 'image/png') {
            return function_exists('imagecreatefrompng');
        }
        if ($mime === 'image/webp') {
            return function_exists('imagecreatefromwebp');
        }
        return false;
    }

    private static function processWithGd(
        string $tmpPath,
        string $mime,
        string $targetDir,
        string $baseRand,
        bool $webpEnabled,
        int $quality,
        int $maxWidth
    ): ?array {
        $src = null;
        if ($mime === 'image/jpeg') {
            $src = @imagecreatefromjpeg($tmpPath);
        } elseif ($mime === 'image/png') {
            $src = @imagecreatefrompng($tmpPath);
        } elseif ($mime === 'image/webp') {
            $src = @imagecreatefromwebp($tmpPath);
        }

        if (!$src) {
            return null;
        }

        // JPEG EXIF 方向自动矫正
        if ($mime === 'image/jpeg' && function_exists('exif_read_data') && function_exists('imagerotate')) {
            $exif = @exif_read_data($tmpPath);
            $orientation = is_array($exif) && isset($exif['Orientation']) ? (int) $exif['Orientation'] : 1;
            if ($orientation === 3) {
                $rot = @imagerotate($src, 180, 0);
                if ($rot) {
                    @imagedestroy($src);
                    $src = $rot;
                }
            } elseif ($orientation === 6) {
                $rot = @imagerotate($src, -90, 0);
                if ($rot) {
                    @imagedestroy($src);
                    $src = $rot;
                }
            } elseif ($orientation === 8) {
                $rot = @imagerotate($src, 90, 0);
                if ($rot) {
                    @imagedestroy($src);
                    $src = $rot;
                }
            }
        }

        $srcW = imagesx($src);
        $srcH = imagesy($src);
        $img = $src;

        // 按最大宽等比缩放
        if ($maxWidth > 0 && $srcW > $maxWidth && $srcH > 0) {
            $dstW = $maxWidth;
            $dstH = max(1, (int) round($srcH * ($dstW / $srcW)));
            $dst = @imagecreatetruecolor($dstW, $dstH);
            if ($dst) {
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
                imagefill($dst, 0, 0, $transparent);
                imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
                @imagedestroy($src);
                $img = $dst;
            }
        }

        // 优先输出 WebP（开启且 GD 支持 imagewebp）
        if ($webpEnabled && function_exists('imagewebp')) {
            if (!imageistruecolor($img) && function_exists('imagepalettetotruecolor')) {
                @imagepalettetotruecolor($img);
            }
            imagealphablending($img, true);
            imagesavealpha($img, true);
            $outPath = $targetDir . '/' . $baseRand . '.webp';
            if (@imagewebp($img, $outPath, $quality) && is_file($outPath) && (int) @filesize($outPath) > 0) {
                @imagedestroy($img);
                return [
                    'path'      => $outPath,
                    'ext'       => 'webp',
                    'mime'      => 'image/webp',
                    'converted' => ($mime !== 'image/webp'),
                ];
            }
            @unlink($outPath);
        }

        // 降级：压缩为 JPG 或 PNG
        if ($mime === 'image/png' && function_exists('imagepng')) {
            imagealphablending($img, false);
            imagesavealpha($img, true);
            $outPath = $targetDir . '/' . $baseRand . '.png';
            if (@imagepng($img, $outPath, 6) && is_file($outPath)) {
                @imagedestroy($img);
                return [
                    'path'      => $outPath,
                    'ext'       => 'png',
                    'mime'      => 'image/png',
                    'converted' => false,
                ];
            }
            @unlink($outPath);
        } elseif ($mime === 'image/jpeg' && function_exists('imagejpeg')) {
            $outPath = $targetDir . '/' . $baseRand . '.jpg';
            if (@imagejpeg($img, $outPath, $quality) && is_file($outPath)) {
                @imagedestroy($img);
                return [
                    'path'      => $outPath,
                    'ext'       => 'jpg',
                    'mime'      => 'image/jpeg',
                    'converted' => false,
                ];
            }
            @unlink($outPath);
        }

        @imagedestroy($img);
        return null;
    }

    private static function registerAttachment(Action $action, array $attachmentData, int $parentCid): int
    {
        try {
            $db = $action->getDb();
            $user = $action->getUser();
            $now = time();

            if ($parentCid > 0) {
                $exists = $db->fetchRow(
                    $db->select('cid')->from('table.contents')->where('cid = ?', $parentCid)->limit(1)
                );
                if (!$exists) {
                    $parentCid = 0;
                }
            }

            $slug = $attachmentData['name'];
            $slugCheck = $db->fetchRow(
                $db->select('cid')->from('table.contents')->where('slug = ?', $slug)->limit(1)
            );
            if ($slugCheck) {
                $slug = pathinfo($slug, PATHINFO_FILENAME) . '-' . substr(bin2hex(random_bytes(3)), 0, 6) . '.' . $attachmentData['type'];
            }

            return (int) $db->query($db->insert('table.contents')->rows([
                'title'        => mb_substr($attachmentData['name'], 0, 150, 'UTF-8'),
                'slug'         => mb_substr($slug, 0, 150, 'UTF-8'),
                'created'      => $now,
                'modified'     => $now,
                'text'         => json_encode($attachmentData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'order'        => 0,
                'authorId'     => (int) $user->uid,
                'template'     => null,
                'type'         => 'attachment',
                'status'       => 'publish',
                'password'     => null,
                'commentsNum'  => 0,
                'allowComment' => 1,
                'allowPing'    => 0,
                'allowFeed'    => 1,
                'parent'       => $parentCid,
            ]));
        } catch (\Throwable $e) {
            error_log('[WiAdmin] registerAttachment failed: ' . $e->getMessage());
            return 0;
        }
    }

    private static function buildDisplayName(string $origName, string $ext, string $fallback): string
    {
        $clean = str_replace(['"', '<', '>', '\\', '/'], '', trim($origName));
        $base = pathinfo($clean, PATHINFO_FILENAME);
        $base = trim((string) preg_replace('/[^\p{L}\p{N}_\-\.]/u', '-', (string) $base), '-_.');
        if ($base === '' || $base === 'image') {
            return $fallback;
        }
        return mb_substr($base, 0, 80, 'UTF-8') . '.' . $ext;
    }

    private static function uploadErrorMessage(int $code): string
    {
        $map = [
            UPLOAD_ERR_INI_SIZE   => '图片体积超过服务器 php.ini 限制。',
            UPLOAD_ERR_FORM_SIZE  => '图片体积超过表单限制。',
            UPLOAD_ERR_PARTIAL    => '图片仅部分上传，请重试。',
            UPLOAD_ERR_NO_FILE    => '未选择任何图片文件。',
            UPLOAD_ERR_NO_TMP_DIR => '服务器缺少临时上传目录。',
            UPLOAD_ERR_CANT_WRITE => '服务器磁盘写入失败。',
        ];
        return $map[$code] ?? '图片上传失败（错误码 ' . $code . '）。';
    }

    private static function error(string $message): array
    {
        return [
            'ok'      => false,
            'url'     => '',
            'cid'     => 0,
            'name'    => '',
            'mime'    => '',
            'message' => $message,
        ];
    }
}

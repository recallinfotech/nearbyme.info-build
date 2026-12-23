<?php

require_once __DIR__ . '/og-helper.php';

$serveFallbackLogo = static function (): void {
    $fallbackPath = __DIR__ . '/assets/image/icon.png';
    if (is_file($fallbackPath)) {
        header('Content-Type: image/png');
        header('Cache-Control: public, max-age=3600');
        header('Content-Length: ' . filesize($fallbackPath));
        readfile($fallbackPath);
        exit;
    }
    http_response_code(404);
    exit;
};

$target = nearby_resolve_target($_GET);
if (!$target) {
    $serveFallbackLogo();
}

$data = nearby_fetch_item($target['type'], $target['id']);
if (!$data) {
    $serveFallbackLogo();
}

$imageUrl = nearby_extract_image_url($target['type'], $data);
if (!$imageUrl) {
    $serveFallbackLogo();
}

$remote = nearby_http_get($imageUrl, ['Accept: image/*'], 6);
if (!$remote || empty($remote['body'])) {
    $serveFallbackLogo();
}

$rawBytes = $remote['body'];

if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
    $src = @imagecreatefromstring($rawBytes);

    if (!$src && function_exists('imagecreatefromwebp')) {
        $tmpFile = @tempnam(sys_get_temp_dir(), 'nbog_');
        if ($tmpFile !== false) {
            file_put_contents($tmpFile, $rawBytes);
            $src = @imagecreatefromwebp($tmpFile);
            @unlink($tmpFile);
        }
    }

    if ($src) {
        $srcW = imagesx($src);
        $srcH = imagesy($src);

        if ($srcW > 0 && $srcH > 0) {
            $maxDim = 1200;
            if ($srcW > $maxDim || $srcH > $maxDim) {
                $scale = $maxDim / max($srcW, $srcH);
                $dstW = max(1, (int) round($srcW * $scale));
                $dstH = max(1, (int) round($srcH * $scale));
            } else {
                $dstW = $srcW;
                $dstH = $srcH;
            }

            $dst = imagecreatetruecolor($dstW, $dstH);
            $white = imagecolorallocate($dst, 255, 255, 255);
            imagefilledrectangle($dst, 0, 0, $dstW, $dstH, $white);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

            ob_start();
            imagejpeg($dst, null, 85);
            $jpegBytes = ob_get_clean();

            // WhatsApp silently drops og:image files above ~600 KB
            if (strlen($jpegBytes) > 550000) {
                ob_start();
                imagejpeg($dst, null, 70);
                $jpegBytes = ob_get_clean();
            }

            imagedestroy($dst);
            imagedestroy($src);

            if ($jpegBytes !== false && strlen($jpegBytes) > 0) {
                header('Content-Type: image/jpeg');
                header('Cache-Control: public, max-age=86400');
                header('Content-Length: ' . strlen($jpegBytes));
                echo $jpegBytes;
                exit;
            }
        } else {
            imagedestroy($src);
        }
    }
}

// Fallback if GD is unavailable on host: serve original image bytes if already JPEG/PNG
$contentType = strtolower(trim(explode(';', (string) ($remote['content_type'] ?? ''))[0]));
if (in_array($contentType, ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'], true)) {
    header('Content-Type: ' . $contentType);
    header('Cache-Control: public, max-age=86400');
    header('Content-Length: ' . strlen($rawBytes));
    echo $rawBytes;
    exit;
}

$serveFallbackLogo();

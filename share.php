<?php

require_once __DIR__ . '/og-helper.php';

$indexPath = __DIR__ . '/index.html';
if (!is_file($indexPath)) {
    http_response_code(404);
    exit('Not found');
}

$html = file_get_contents($indexPath);
if ($html === false) {
    http_response_code(500);
    exit('Failed to load template');
}

header('Content-Type: text/html; charset=UTF-8');

$target = nearby_resolve_target($_GET);
if (!$target) {
    echo $html;
    exit;
}

$type = $target['type'];
$id = $target['id'];
$data = nearby_fetch_item($type, $id);

if (!$data) {
    echo $html;
    exit;
}

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$canonicalUrl = NEARBY_PUBLIC_ORIGIN . $requestPath;
if ($requestPath === '/' && !empty($_SERVER['QUERY_STRING'])) {
    $canonicalUrl .= '?' . $_SERVER['QUERY_STRING'];
}

if ($type === 'event') {
    $itemTitle = trim((string) ($data['title'] ?? ''));
    if ($itemTitle === '') {
        $itemTitle = 'Event Details';
    }

    $rawDesc = trim((string) ($data['description'] ?? ''));
    if ($rawDesc === '') {
        $parts = array_filter([
            trim((string) ($data['category_name'] ?? '')),
            trim((string) ($data['address'] ?? '')),
            trim((string) ($data['event_date'] ?? '')),
        ]);
        $rawDesc = !empty($parts)
            ? implode(' • ', $parts) . ' — View details on Nearby Me.'
            : 'Discover local events, jobs, rentals & deals on Nearby Me.';
    }
} else {
    $itemTitle = trim((string) ($data['business_name'] ?? ''));
    if ($itemTitle === '') {
        $itemTitle = 'Local Business';
    }

    $parts = array_filter([
        trim((string) ($data['category_name'] ?? '')),
        trim((string) ($data['sub_category_name'] ?? '')),
        trim((string) ($data['address'] ?? ($data['display_name'] ?? ($data['city'] ?? '')))),
    ]);
    $rawDesc = !empty($parts)
        ? implode(' • ', $parts) . ' — Verified on Nearby Me.'
        : 'Find verified local businesses and services on Nearby Me.';
}

$cleanDesc = preg_replace('/\s+/u', ' ', strip_tags($rawDesc));
if (function_exists('mb_strlen') && mb_strlen($cleanDesc, 'UTF-8') > 180) {
    $cleanDesc = rtrim(mb_substr($cleanDesc, 0, 177, 'UTF-8')) . '...';
} elseif (strlen($cleanDesc) > 180) {
    $cleanDesc = rtrim(substr($cleanDesc, 0, 177)) . '...';
}

$pageTitle = $itemTitle . ' - Nearby Me';
$ogTitle = $itemTitle;

$sourceImage = nearby_extract_image_url($type, $data);
if ($sourceImage) {
    $ogImage = NEARBY_PUBLIC_ORIGIN . '/og-image/' . $type . '/' . rawurlencode($id) . '.jpg';
    $ogImageType = 'image/jpeg';
    $hasCustomImage = true;
} else {
    $ogImage = NEARBY_PUBLIC_ORIGIN . '/assets/image/icon.png';
    $ogImageType = 'image/png';
    $hasCustomImage = false;
}

$esc = static function (string $val): string {
    return htmlspecialchars($val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$safePageTitle = $esc($pageTitle);
$safeOgTitle = $esc($ogTitle);
$safeDesc = $esc($cleanDesc);
$safeUrl = $esc($canonicalUrl);
$safeImage = $esc($ogImage);
$safeImageType = $esc($ogImageType);

$html = preg_replace('/<title>.*?<\/title>/is', '<title>' . $safePageTitle . '</title>', $html, 1);
$html = preg_replace('/<meta\b[^>]*\bname=["\']description["\'][^>]*>/is', '<meta name="description" content="' . $safeDesc . '" />', $html, 1);
$html = preg_replace('/<link\b[^>]*\brel=["\']canonical["\'][^>]*>/is', '<link rel="canonical" href="' . $safeUrl . '" />', $html, 1);

$html = preg_replace('/<meta\b[^>]*\bproperty=["\']og:url["\'][^>]*>/is', '<meta property="og:url" content="' . $safeUrl . '" />', $html, 1);
$html = preg_replace('/<meta\b[^>]*\bproperty=["\']og:title["\'][^>]*>/is', '<meta property="og:title" content="' . $safeOgTitle . '" />', $html, 1);
$html = preg_replace('/<meta\b[^>]*\bproperty=["\']og:description["\'][^>]*>/is', '<meta property="og:description" content="' . $safeDesc . '" />', $html, 1);

$imageTags = '<meta property="og:image" content="' . $safeImage . '" />' . "\n"
    . '    <meta property="og:image:secure_url" content="' . $safeImage . '" />' . "\n"
    . '    <meta property="og:image:type" content="' . $safeImageType . '" />' . "\n"
    . '    <meta property="og:image:alt" content="' . $safeOgTitle . '" />';

$html = preg_replace('/<meta\b[^>]*\bproperty=["\']og:image["\'][^>]*>/is', $imageTags, $html, 1);

if ($hasCustomImage) {
    $html = preg_replace('/\s*<meta\b[^>]*\bproperty=["\']og:image:(?:width|height)["\'][^>]*>/is', '', $html);
}

$html = preg_replace('/<meta\b[^>]*\bname=["\']twitter:title["\'][^>]*>/is', '<meta name="twitter:title" content="' . $safeOgTitle . '" />', $html, 1);
$html = preg_replace('/<meta\b[^>]*\bname=["\']twitter:description["\'][^>]*>/is', '<meta name="twitter:description" content="' . $safeDesc . '" />', $html, 1);
$html = preg_replace('/<meta\b[^>]*\bname=["\']twitter:image["\'][^>]*>/is', '<meta name="twitter:image" content="' . $safeImage . '" />', $html, 1);

echo $html;

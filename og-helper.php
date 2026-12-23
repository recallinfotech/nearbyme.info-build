<?php

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'og-helper.php') {
    http_response_code(403);
    exit('Forbidden');
}

const NEARBY_API_BASE = 'https://nearby.recallinfotech.com/api';
const NEARBY_IMAGE_BASE = 'https://nearby.recallinfotech.com/';
const NEARBY_APP_KEY = 'nearby_sec_2026_recall_app_key';
const NEARBY_PUBLIC_ORIGIN = 'https://nearbyme.info';

/**
 * Resolve requested listing type ('event' | 'business') and sanitized ID from query params.
 */
function nearby_resolve_target(array $query): ?array
{
    $type = isset($query['type']) ? strtolower(trim((string) $query['type'])) : '';
    $id = isset($query['id']) ? trim((string) $query['id']) : '';

    if ($type === '' || $id === '') {
        if (!empty($query['event_id'])) {
            $type = 'event';
            $id = trim((string) $query['event_id']);
        } elseif (!empty($query['e'])) {
            $type = 'event';
            $id = trim((string) $query['e']);
        } elseif (!empty($query['business_id'])) {
            $type = 'business';
            $id = trim((string) $query['business_id']);
        } elseif (!empty($query['provider_id'])) {
            $type = 'business';
            $id = trim((string) $query['provider_id']);
        } elseif (!empty($query['b'])) {
            $type = 'business';
            $id = trim((string) $query['b']);
        }
    }

    if (!in_array($type, ['event', 'business'], true)) {
        return null;
    }

    $cleanId = preg_replace('/[^0-9a-zA-Z_-]/', '', $id);
    if ($cleanId === '') {
        return null;
    }

    return ['type' => $type, 'id' => $cleanId];
}

/**
 * Perform an HTTP GET request with cURL (and stream fallback) returning raw body or null.
 */
function nearby_http_get(string $url, array $headers = [], int $timeout = 5): ?array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => 'NearbyMe-OG-Fetcher/1.0',
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);

        if ($body !== false && $status >= 200 && $status < 400) {
            return [
                'body' => $body,
                'status' => $status,
                'content_type' => $contentType,
            ];
        }
        return null;
    }

    $headerStr = implode("\r\n", $headers);
    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => $timeout,
            'header' => $headerStr,
            'ignore_errors' => true,
        ],
    ]);
    $body = @file_get_contents($url, false, $ctx);
    if ($body === false) {
        return null;
    }

    return [
        'body' => $body,
        'status' => 200,
        'content_type' => '',
    ];
}

/**
 * Fetch event or business detail JSON from NearbyMe production API.
 */
function nearby_fetch_item(string $type, string $id): ?array
{
    $endpoint = $type === 'event'
        ? NEARBY_API_BASE . '/event-details/' . rawurlencode($id)
        : NEARBY_API_BASE . '/provider/' . rawurlencode($id);

    $res = nearby_http_get($endpoint, [
        'Accept: application/json',
        'X-App-Key: ' . NEARBY_APP_KEY,
    ], 4);

    if (!$res || empty($res['body'])) {
        return null;
    }

    $json = json_decode($res['body'], true);
    if (!is_array($json) || empty($json['status']) || empty($json['data']) || !is_array($json['data'])) {
        return null;
    }

    return $json['data'];
}

/**
 * Normalize a potentially relative storage path into a full HTTPS URL.
 */
function nearby_normalize_image_url(?string $rawUrl): ?string
{
    $url = trim((string) $rawUrl);
    if ($url === '') {
        return null;
    }

    if (preg_match('#^https?://#i', $url)) {
        return preg_replace('#^http://#i', 'https://', $url);
    }

    return NEARBY_IMAGE_BASE . ltrim($url, '/');
}

/**
 * Extract the primary preview image URL for an event or business item.
 */
function nearby_extract_image_url(string $type, array $data): ?string
{
    if ($type === 'event') {
        $primary = nearby_normalize_image_url($data['image'] ?? '');
        if ($primary) {
            return $primary;
        }

        $extra = $data['extra_images'] ?? null;
        if (is_string($extra) && $extra !== '') {
            $decoded = json_decode($extra, true);
            if (is_array($decoded)) {
                $extra = $decoded;
            } else {
                $extra = array_map('trim', explode(',', $extra));
            }
        }
        if (is_array($extra)) {
            foreach ($extra as $candidate) {
                if (is_string($candidate)) {
                    $normalized = nearby_normalize_image_url($candidate);
                    if ($normalized) {
                        return $normalized;
                    }
                }
            }
        }

        return null;
    }

    $banner = nearby_normalize_image_url($data['banner_image'] ?? '');
    if ($banner) {
        return $banner;
    }

    return nearby_normalize_image_url($data['icon_url'] ?? '');
}

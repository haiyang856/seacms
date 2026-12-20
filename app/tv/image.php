<?php
/**
 * TV 远程海报同源读取与缓存。
 * 仅返回经过校验的图片，不记录日志，不修改 CMS 数据。
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/php-bootstrap.php';

const TV_IMAGE_MAX_BYTES = 12582912;
const TV_IMAGE_MAX_PIXELS = 24000000;

function tv_image_fail(int $status, string $message): void
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    exit($message);
}

function tv_image_configured_host(): string
{
    $name = strtolower(trim((string)($_SERVER['SERVER_NAME'] ?? '')));
    $name = (string)preg_replace('/:\d+$/', '', $name);
    return rtrim($name, '.');
}

function tv_image_valid_public_ip(string $ip, bool $allowSameHost, string $host): ?string
{
    $host = strtolower(rtrim(trim($host), '.'));
    $configuredHost = tv_image_configured_host();
    // 同源判断只信任配置的站点域名（SERVER_NAME），绝不使用可伪造的 HTTP_HOST
    $sameHost = $allowSameHost && $host !== '' && $configuredHost !== '' && $host === $configuredHost;
    if (!$sameHost && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return null;
    }
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
}

function tv_image_public_ip(string $host, bool $allowSameHost): ?string
{
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        return tv_image_valid_public_ip($host, $allowSameHost, $host);
    }
    $ips = @gethostbynamel($host) ?: [];
    foreach ($ips as $ip) {
        $valid = tv_image_valid_public_ip($ip, $allowSameHost, $host);
        if ($valid) return $valid;
    }
    // 本地 DNS 被污染或解析失败时，使用 DoH 获取临时连接地址；仍执行内网 IP 拦截。
    foreach (['https://dns.alidns.com/resolve', 'https://doh.pub/dns-query'] as $endpoint) {
        $ch = curl_init($endpoint . '?name=' . rawurlencode($host) . '&type=A');
        if (!$ch) continue;
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_HTTPHEADER => ['Accept: application/dns-json'],
            CURLOPT_USERAGENT => 'SeaCMS-TV-Image/1.0',
        ]);
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($raw === false || $status !== 200) continue;
        $json = json_decode((string)$raw, true);
        foreach (($json['Answer'] ?? []) as $answer) {
            if ((int)($answer['type'] ?? 0) !== 1 || empty($answer['data'])) continue;
            $valid = tv_image_valid_public_ip((string)$answer['data'], $allowSameHost, $host);
            if ($valid) return $valid;
        }
    }
    return null;
}

function tv_image_validate_url(string $url, bool $allowSameHost): ?array
{
    $parts = parse_url($url);
    if (!$parts || empty($parts['scheme']) || empty($parts['host'])) return null;
    $scheme = strtolower((string)$parts['scheme']);
    if (!in_array($scheme, ['http', 'https'], true)) return null;
    if (isset($parts['user']) || isset($parts['pass'])) return null;
    $port = (int)($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
    if (!in_array($port, [80, 443], true)) return null;
    $host = strtolower(rtrim((string)$parts['host'], '.'));
    $configuredHost = tv_image_configured_host();
    $isSameHost = $configuredHost !== '' && $host === $configuredHost;
    $path = (string)($parts['path'] ?? '/');
    if ($isSameHost
        && !preg_match('#^/(?:uploads?|pic|images?|static|assets|templets|app/(?:mobile|tv)/(?:assets|data)|data/(?:attachment|upload|media))(?:/|$)#i', $path)
        && !preg_match('/\.(?:jpe?g|png|gif|webp|avif)$/i', $path)) {
        return null;
    }
    if (in_array($host, ['localhost', 'localhost.localdomain', 'metadata.google.internal'], true) && $host !== $configuredHost) {
        return null;
    }
    $ip = tv_image_public_ip($host, $allowSameHost);
    if (!$ip) return null;
    return ['url' => $url, 'host' => $host, 'port' => $port, 'ip' => $ip, 'scheme' => $scheme];
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    tv_image_fail(405, 'Method Not Allowed');
}

$rawUrl = trim((string)($_GET['url'] ?? ''));
if ($rawUrl === '' || strlen($rawUrl) > 4096) tv_image_fail(400, 'Invalid image URL');
$allowPublicFallback = ($_GET['fallback'] ?? '') === '1';

$allowSameHost = true;
$current = tv_image_validate_url($rawUrl, $allowSameHost);
if (!$current) tv_image_fail(400, 'Unsupported image host');

$cacheDir = dirname(__DIR__, 2) . '/data/cache/tv-images';
$cacheKey = hash('sha256', $rawUrl . '|original|v2');
$cacheFile = $cacheDir . '/' . $cacheKey . '.img';
$cacheTag = '"' . substr($cacheKey, 0, 20) . '"';
$browserCacheHeaders = static function (string $mime, int $length) use ($cacheTag): void {
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . $length);
    header('Cache-Control: public, max-age=604800, stale-while-revalidate=86400');
    header('ETag: ' . $cacheTag);
    header('X-Content-Type-Options: nosniff');
};
if (is_file($cacheFile) && filesize($cacheFile) > 0 && time() - (int)filemtime($cacheFile) < 604800) {
    $cached = @file_get_contents($cacheFile);
    $info = $cached ? @getimagesizefromstring($cached) : false;
    if ($info && strlen($cached) <= TV_IMAGE_MAX_BYTES) {
        $browserCacheHeaders(image_type_to_mime_type((int)$info[2]), strlen($cached));
        header('X-TV-Image-Cache: HIT');
        if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $cacheTag) {
            http_response_code(304);
            exit;
        }
        echo $cached;
        exit;
    }
    @unlink($cacheFile);
}
if (!is_dir($cacheDir)) @mkdir($cacheDir, 0755, true);

$body = '';
$contentType = '';
$status = 0;
$location = '';
$validated = false;
$fallbackTried = false;

for ($redirect = 0; $redirect < 4; $redirect++) {
    $body = '';
    $location = '';
    $headers = [];
    $ch = curl_init($current['url']);
    if (!$ch) tv_image_fail(502, 'Image fetch failed');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Linux; Android 10) AppleWebKit/537.36 Chrome/120.0 Mobile Safari/537.36 SeaCMS-TV',
        CURLOPT_HTTPHEADER => ['Accept: image/avif,image/webp,image/png,image/jpeg,image/gif,image/*;q=0.8'],
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_BUFFERSIZE => 32768,
        CURLOPT_RESOLVE => [$current['host'] . ':' . $current['port'] . ':' . $current['ip']],
        CURLOPT_HEADERFUNCTION => static function ($curl, $line) use (&$headers, &$location) {
            $length = strlen($line);
            if (stripos($line, 'Location:') === 0) $location = trim(substr($line, 9));
            return $length;
        },
        CURLOPT_WRITEFUNCTION => static function ($curl, $chunk) use (&$body) {
            $body .= $chunk;
            return strlen($body) > TV_IMAGE_MAX_BYTES ? 0 : strlen($chunk);
        },
    ]);
    $result = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $contentType = strtolower(trim((string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE)));
    $errno = curl_errno($ch);

    if ($allowPublicFallback && !$fallbackTried && empty(parse_url($current['url'], PHP_URL_QUERY)) && ($result === false || $errno !== 0 || $status >= 400)) {
        $fallbackTried = true;
        $fallbackUrl = 'https://wsrv.nl/?url=' . rawurlencode($current['url']);
        $fallback = curl_init($fallbackUrl);
        if ($fallback) {
            $fallbackBody = '';
            curl_setopt_array($fallback, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_USERAGENT => 'SeaCMS-TV-Image/1.0',
                CURLOPT_WRITEFUNCTION => static function ($curl, $chunk) use (&$fallbackBody) {
                    $fallbackBody .= $chunk;
                    return strlen($fallbackBody) > TV_IMAGE_MAX_BYTES ? 0 : strlen($chunk);
                },
            ]);
            $fallbackResult = curl_exec($fallback);
            $fallbackStatus = (int)curl_getinfo($fallback, CURLINFO_RESPONSE_CODE);
            if ($fallbackResult !== false && $fallbackStatus === 200 && $fallbackBody !== '' && @getimagesizefromstring($fallbackBody)) {
                $body = $fallbackBody;
                $status = 200;
                $validated = true;
                break;
            }
        }
    }
    if ($result === false || $errno !== 0) tv_image_fail(502, 'Image temporarily unavailable');
    if ($status >= 300 && $status < 400 && $location !== '') {
        $nextUrl = $location;
        $parts = parse_url($nextUrl);
        if (empty($parts['host'])) {
            $base = parse_url($current['url']);
            $nextUrl = ($base['scheme'] ?? 'https') . '://' . ($base['host'] ?? '') . $nextUrl;
        }
        $current = tv_image_validate_url($nextUrl, $allowSameHost);
        if (!$current) tv_image_fail(400, 'Unsupported image redirect');
        continue;
    }
    if ($status !== 200 || $body === '') tv_image_fail(404, 'Image not found');
    $validated = true;
    break;
}

if (!$validated) tv_image_fail(502, 'Too many redirects');
if (strlen($body) > TV_IMAGE_MAX_BYTES) tv_image_fail(413, 'Image too large');

$info = @getimagesizefromstring($body);
$allowedTypes = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP];
if (defined('IMAGETYPE_AVIF')) $allowedTypes[] = IMAGETYPE_AVIF;
if (!$info || !in_array((int)$info[2], $allowedTypes, true)) tv_image_fail(415, 'Unsupported image');
if ((int)$info[0] <= 0 || (int)$info[1] <= 0 || (int)$info[0] * (int)$info[1] > TV_IMAGE_MAX_PIXELS) {
    tv_image_fail(415, 'Image dimensions not allowed');
}

$mime = image_type_to_mime_type((int)$info[2]);

if (is_dir($cacheDir) && is_writable($cacheDir)) {
    $tempFile = $cacheFile . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tempFile, $body, LOCK_EX) !== false) @rename($tempFile, $cacheFile);
    else @unlink($tempFile);
}
$browserCacheHeaders($mime, strlen($body));
header('X-TV-Image-Cache: MISS');
if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $cacheTag) {
    http_response_code(304);
    exit;
}
echo $body;

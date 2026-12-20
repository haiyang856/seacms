<?php
/**
 * 海洋 ARTPlayer 专用解析接口配置。
 * 接口地址由后台维护，接口返回内容需为 json 数据。
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}

function parse_default_config()
{
    return array(
        'interfaces' => array(),
        'updated_at' => 0
    );
}

function parse_config_file()
{
    return sea_DATA . '/admin/player_parse.php';
}

function parse_clean_text($value, $limit)
{
    // 去除控制字符，保留 UTF-8 文本；配置通过 var_export 写入 PHP 文件。
    $value = preg_replace('/[\x00-\x1F\x7F]/', '', (string)$value);
    return mb_substr(trim($value), 0, $limit, 'UTF-8');
}

function parse_clean_sites($value)
{
    // 适配站点留空表示全部站点；多个站点用 # 分割，保存时去空、去重。
    $value = parse_clean_text($value, 500);
    if ($value === '') {
        return '';
    }
    $sites = array();
    foreach (explode('#', $value) as $site) {
        $site = trim($site);
        if ($site === '' || in_array($site, $sites, true)) {
            continue;
        }
        $sites[] = $site;
    }
    return implode('#', $sites);
}

function parse_normalize_interfaces($rows)
{
    if (!is_array($rows)) {
        return array();
    }
    $interfaces = array();
    foreach ($rows as $row) {
        if (is_array($row)) {
            $url = $row['url'] ?? ($row['api'] ?? '');
            $name = $row['name'] ?? '';
            $sites = $row['sites'] ?? ($row['site'] ?? '');
        } else {
            $url = $row;
            $name = '';
            $sites = '';
        }
        if (!is_scalar($url)) {
            continue;
        }
        $url = parse_clean_text($url, 2000);
        if ($url === '') {
            // 地址留空即删除该解析接口。
            continue;
        }
        $interfaces[] = array(
            'name' => parse_clean_text(is_scalar($name) ? $name : '', 60),
            'url' => $url,
            'sites' => parse_clean_sites(is_scalar($sites) ? $sites : '')
        );
        if (count($interfaces) >= 5) {
            break;
        }
    }
    return $interfaces;
}

function parse_load_config($force = false)
{
    static $cache = null;
    if ($cache !== null && !$force) {
        return $cache;
    }
    $config = parse_default_config();
    $file = parse_config_file();
    if (is_file($file)) {
        $player_parse_config = null;
        include $file;
        if (is_array($player_parse_config)) {
            $config = array_replace_recursive($config, $player_parse_config);
        }
    }
    $config['interfaces'] = parse_normalize_interfaces($config['interfaces'] ?? array());
    $config['updated_at'] = intval($config['updated_at'] ?? 0);
    $cache = $config;
    return $cache;
}

function parse_save_config($input)
{
    $current = parse_load_config(true);
    $input = is_array($input) ? $input : array();
    $rows = array();

    // 固定表单通常会提交全部 5 行；若请求只包含部分行，未提交的旧行保持不变。
    for ($i = 0; $i < 5; $i++) {
        if (array_key_exists($i, $input)) {
            $rows[$i] = $input[$i];
        } elseif (isset($current['interfaces'][$i])) {
            $rows[$i] = $current['interfaces'][$i];
        }
    }

    $config = array(
        'interfaces' => parse_normalize_interfaces($rows),
        'updated_at' => time()
    );
    $file = parse_config_file();
    $tmp = $file . '.' . getmypid() . '.tmp';
    $content = "<?php\n\$player_parse_config = " . var_export($config, true) . ";\n";
    if (@file_put_contents($tmp, $content, LOCK_EX) === false || !@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($file, true);
    }
    parse_load_config(true);
    return true;
}

/* ==================== 前台解析：请求、识别、清晰度合并 ==================== */

function parse_input_url($value)
{
    if (!is_scalar($value)) {
        return '';
    }
    $value = trim((string)$value);
    if (function_exists('get_magic_quotes_gpc') && @get_magic_quotes_gpc()) {
        $value = stripslashes($value);
    }
    // 海洋公共过滤会给 GPC 中的引号加斜杠；播放 URL 本身不应携带这些转义符。
    if (strpos($value, "\\'") !== false || strpos($value, '\\"') !== false) {
        $value = stripslashes($value);
    }
    return mb_substr($value, 0, 8000, 'UTF-8');
}

function parse_valid_http_url($value)
{
    if (!is_string($value) || $value === '') {
        return false;
    }
    $parts = parse_url($value);
    return is_array($parts)
        && in_array(strtolower((string)($parts['scheme'] ?? '')), array('http', 'https'), true)
        && !empty($parts['host']);
}

function parse_host_of($url)
{
    $host = strtolower((string)parse_url((string)$url, PHP_URL_HOST));
    return preg_replace('/:\d+$/', '', $host);
}

function parse_site_matches($sites, $originalUrl, $from = '')
{
    $sites = trim((string)$sites);
    if ($sites === '') {
        return true;
    }
    $host = parse_host_of($originalUrl);
    $from = strtolower(trim((string)$from));
    foreach (explode('#', $sites) as $site) {
        $site = strtolower(trim($site));
        if ($site === '') {
            continue;
        }
        $siteHost = parse_host_of($site);
        if ($siteHost === '') {
            $siteHost = parse_host_of('http://' . $site);
        }
        $siteHost = ltrim($siteHost, '.');
        if ($siteHost !== '' && ($host === $siteHost || ($host !== '' && substr($host, -strlen('.' . $siteHost)) === '.' . $siteHost))) {
            return true;
        }
        // 历史数据中的播放地址可能不是标准 URL，允许用来源后缀辅助匹配。
        if ($from !== '' && strlen($site) >= 2 && stripos($from, $site) !== false) {
            return true;
        }
    }
    return false;
}

function parse_media_kind($url, $hint = '')
{
    $text = strtolower($hint . ' ' . $url);
    if (preg_match('/(?:m3u8|application\/vnd\.apple\.mpegurl|\bhls\b)/i', $text)) {
        return 'hls';
    }
    if (preg_match('/(?:\.flv(?:[?#;]|$)|\bflv\b|video\/x-flv)/i', $text)) {
        return 'flv';
    }
    if (preg_match('/(?:\.mpd(?:[?#;]|$)|\bdash\b|application\/dash\+xml)/i', $text)) {
        return 'dash';
    }
    if (preg_match('/\.(?:mp4|webm|ogg|ogv|mov|m4v)(?:[?#;]|$)/i', $text)) {
        return 'video';
    }
    return 'auto';
}

function parse_is_direct_media($url)
{
    if (!is_string($url) || $url === '') {
        return false;
    }
    $path = (string)parse_url($url, PHP_URL_PATH);
    if ($path === '') {
        $path = $url;
    }
    return (bool)preg_match('/\.(?:mp4|webm|ogg|ogv|m3u8|flv|mpd|mov|m4v)(?:[;]|$)/i', $path);
}

function parse_standard_quality($height)
{
    $height = intval($height);
    if ($height >= 4000) return '8K';
    if ($height >= 2000) return '4K';
    if ($height >= 1300) return '2K';
    return $height . 'P';
}

function parse_quality_from_text($value)
{
    if (!is_scalar($value)) {
        return null;
    }
    $text = trim((string)$value);
    if ($text === '' || mb_strlen($text, 'UTF-8') > 40) {
        return null;
    }
    $lower = strtolower($text);
    $height = 0;
    if (preg_match('/(\d{3,4})\s*[x×*]\s*(\d{3,4})/i', $text, $m)) {
        $height = min(intval($m[1]), intval($m[2]));
    } elseif (preg_match('/\b(4320|2160|1440|1080|720|480|360|240|144)\s*p\b/i', $text, $m)) {
        $height = intval($m[1]);
    } elseif (preg_match('/\b(4320|2160|1440|1080|720|480|360|240|144)p\b/i', $text, $m)) {
        $height = intval($m[1]);
    } elseif (preg_match('/\b8\s*k\b|4320p/i', $lower)) {
        $height = 4320;
    } elseif (preg_match('/\b4\s*k\b|\buhd\b|2160p/i', $lower)) {
        $height = 2160;
    } elseif (preg_match('/\b2\s*k\b|\bqhd\b|1440p/i', $lower)) {
        $height = 1440;
    } elseif (preg_match('/\bfhd\b|全高清|蓝光|超清/i', $lower)) {
        $height = 1080;
    } elseif (preg_match('/\bhd\b|高清/i', $lower)) {
        $height = 720;
    } elseif (preg_match('/\bsd\b|标清|流畅/i', $lower)) {
        $height = 480;
    }
    if ($height >= 144 && $height <= 4320) {
        return array('key' => $height . 'p', 'label' => parse_standard_quality($height), 'height' => $height);
    }
    return null;
}

function parse_quality_from_context($node, $parent = null, $objectKey = '')
{
    $quality = is_array($parent) ? $parent : null;
    if ($objectKey !== '' && !preg_match('/^\d+$/', $objectKey)) {
        $fromKey = parse_quality_from_text($objectKey);
        if ($fromKey) $quality = $fromKey;
    }
    if (!is_array($node)) {
        return $quality;
    }
    foreach (array('quality', 'definition', 'resolution', 'clarity', 'format_name', 'display_name') as $field) {
        if (isset($node[$field]) && is_scalar($node[$field])) {
            $rawValue = $node[$field];
            $found = parse_quality_from_text($rawValue);
            if (!$found && is_numeric($rawValue) && in_array(intval($rawValue), array(4320, 2160, 1440, 1080, 720, 480, 360, 240, 144), true)) {
                $height = intval($rawValue);
                $found = array('key' => $height . 'p', 'label' => parse_standard_quality($height), 'height' => $height);
            }
            if ($found) $quality = $found;
        }
    }
    foreach (array('height', 'width') as $field) {
        if (isset($node[$field]) && is_numeric($node[$field])) {
            $number = intval($node[$field]);
            if ($field === 'height' && $number >= 144 && $number <= 4320) {
                $quality = array('key' => $number . 'p', 'label' => parse_standard_quality($number), 'height' => $number);
            } elseif ($field === 'width' && $number >= 240 && $number <= 7680 && (!$quality || $quality['height'] <= 0)) {
                $height = max(144, intval(round($number * 9 / 16)));
                $height = min(4320, $height);
                $quality = array('key' => $height . 'p', 'label' => parse_standard_quality($height), 'height' => $height);
            }
        }
    }
    // name/title/desc 只有内容本身像清晰度标签时才采用，避免把影片名当成画质。
    foreach (array('name', 'title', 'desc', 'label', 'size') as $field) {
        if (isset($node[$field]) && is_scalar($node[$field])) {
            $found = parse_quality_from_text($node[$field]);
            if ($found) $quality = $found;
        }
    }
    if (!$quality) {
        $raw = '';
        foreach (array('quality', 'definition', 'resolution', 'clarity', 'name', 'label') as $field) {
            if (isset($node[$field]) && is_scalar($node[$field])) {
                $candidate = trim((string)$node[$field]);
                if ($candidate !== '' && mb_strlen($candidate, 'UTF-8') <= 30 && !is_numeric($candidate)) {
                    $raw = $candidate;
                    break;
                }
            }
        }
        if ($raw !== '') {
            $raw = preg_replace('/[\x00-\x1F\x7F]/', '', $raw);
            $isQualityField = false;
            foreach (array('quality', 'definition', 'resolution', 'clarity') as $field) {
                if (isset($node[$field]) && is_scalar($node[$field])) { $isQualityField = true; break; }
            }
            $looksLikeQualityName = (bool)preg_match('/^(?:原画|原始|默认|蓝光|超清|高清|标清|流畅|极速|稳定|清晰|普清|BD|HD|UHD|SD)(?:\s*\d*)?$/iu', $raw);
            $looksLikeEpisodeName = (bool)preg_match('/(?:第\s*\d+\s*[集期话]|EP\s*\d+|E\s*\d+|预告|花絮|正片)/i', $raw);
            if (!$looksLikeEpisodeName && ($isQualityField || $looksLikeQualityName)) {
                $key = $raw === '原画' || $raw === '原始' ? 'original' : 'unknown:' . md5(mb_strtolower($raw, 'UTF-8'));
                $quality = array('key' => $key, 'label' => $raw, 'height' => 0);
            }
        }
    }
    return $quality;
}

function parse_url_field_name($key)
{
    $key = strtolower((string)$key);
    if ($key === '' || preg_match('/^\d+$/', $key)) {
        return false;
    }
    if (preg_match('/(?:pic|img|image|cover|poster|avatar|icon|logo|qrcode|screenshot|subtitle|danmaku|bullet|stat|count|time|title|name|msg|message|html|iframe|jump|link_page|web_url|share)/i', $key)) {
        // play_link 等仍可能是播放地址，下面的明确媒体字段优先放行。
        if (!preg_match('/(?:playurl|play_url|videourl|video_url|mediaurl|media_url|m3u8|hls|flv|mpd|dash)/i', $key)) {
            return false;
        }
    }
    return (bool)preg_match('/(?:url|src|file|path|link|play|video|media|stream|m3u8|hls|flv|mpd|dash|source)/i', $key);
}

function parse_excluded_media_url($url)
{
    $path = strtolower((string)parse_url($url, PHP_URL_PATH));
    return (bool)preg_match('/\.(?:jpe?g|png|gif|webp|bmp|svg|ico|css|js|json|xml|srt|vtt|ass|ssa|html?|htm)(?:$|[;])/i', $path);
}

function parse_resolve_media_url($value, $baseUrl)
{
    if (!is_string($value)) {
        return '';
    }
    $value = html_entity_decode(trim($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $value = trim($value, " \t\r\n\0\x0B\"'");
    if ($value === '' || stripos($value, 'javascript:') === 0 || stripos($value, 'data:') === 0 || stripos($value, 'blob:') === 0) {
        return '';
    }
    if (strpos($value, '//') === 0) {
        $scheme = strtolower((string)parse_url($baseUrl, PHP_URL_SCHEME));
        if (!in_array($scheme, array('http', 'https'), true)) $scheme = 'https';
        $value = $scheme . ':' . $value;
    } elseif (preg_match('/^(?:\/|\.\/|\.\.\/)/', $value) && $baseUrl !== '') {
        $value = (string)parse_url($baseUrl, PHP_URL_SCHEME) . '://' . (string)parse_url($baseUrl, PHP_URL_HOST)
            . ((string)parse_url($baseUrl, PHP_URL_PORT) ? ':' . (string)parse_url($baseUrl, PHP_URL_PORT) : '')
            . (strpos($value, '/') === 0 ? $value : rtrim((string)parse_url($baseUrl, PHP_URL_PATH), '/') . '/' . $value);
        if (strpos($value, '/../') !== false || strpos($value, '/./') !== false) {
            $resolved = parse_url($value);
            if (is_array($resolved)) {
                $path = preg_replace('/\/[^\/]+\/\.\.\//', '/', (string)($resolved['path'] ?? '/'));
                $value = $resolved['scheme'] . '://' . $resolved['host'] . (isset($resolved['port']) ? ':' . $resolved['port'] : '') . $path
                    . (isset($resolved['query']) ? '?' . $resolved['query'] : '');
            }
        }
    }
    if (!parse_valid_http_url($value) || parse_excluded_media_url($value)) {
        return '';
    }
    return $value;
}

function parse_walk_json($node, $context, $fieldHint, $baseUrl, $interfaceIndex, &$items, $depth = 0)
{
    if ($depth > 7 || count($items) >= 80) {
        return;
    }
    if (is_string($node)) {
        $quality = is_array($context) ? $context : array('key' => 'default', 'label' => '默认', 'height' => 0);
        $fromHint = parse_quality_from_text($fieldHint);
        if ($fromHint) {
            $quality = $fromHint;
            $quality['quality_key_from_name'] = true;
        }
        $trimmed = trim($node);
        if ($trimmed !== '' && in_array($trimmed[0], array('{', '['), true)) {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                parse_walk_json($decoded, $quality, $fieldHint, $baseUrl, $interfaceIndex, $items, $depth + 1);
                return;
            }
        }
        $looksMedia = $fieldHint !== '' && parse_url_field_name($fieldHint);
        $looksMedia = $looksMedia || parse_is_direct_media($node);
        $knownQuality = !empty($quality['height']) || in_array((string)($quality['key'] ?? ''), array('original', 'default'), true) || strpos((string)($quality['key'] ?? ''), 'unknown:') === 0;
        if (!$looksMedia && !$knownQuality) {
            return;
        }
        if (!$looksMedia && empty($quality['quality_key_from_name'])) {
            return;
        }
        // 只拆分明确的空白/换行分隔；&、逗号和编码后的 query 必须保留。
        $values = preg_split('/[\r\n\t ]+/', $node, -1, PREG_SPLIT_NO_EMPTY);
        if (!$values) $values = array($node);
        foreach ($values as $value) {
            $url = parse_resolve_media_url($value, $baseUrl);
            if ($url === '') continue;
            $items[] = array(
                'url' => $url,
                'type' => parse_media_kind($url, $fieldHint),
                'quality_key' => $quality['key'],
                'quality_label' => $quality['label'],
                'height' => intval($quality['height']),
                'interface' => intval($interfaceIndex),
                'order' => count($items)
            );
        }
        return;
    }
    if (!is_array($node)) {
        return;
    }

    $isList = array_keys($node) === range(0, count($node) - 1);
    $objectKey = $isList ? '' : $fieldHint;
    $quality = parse_quality_from_context($node, $context, $objectKey);
    if ($quality && $objectKey !== '') {
        $fromKey = parse_quality_from_text($objectKey);
        if ($fromKey) $quality['quality_key_from_name'] = true;
    }
    if (!$quality) {
        $quality = array('key' => 'default', 'label' => '默认', 'height' => 0);
    }

    $formatHint = '';
    foreach (array('format', 'suffix', 'media_type', 'mediatype') as $formatField) {
        if (isset($node[$formatField]) && is_scalar($node[$formatField])) {
            $formatHint .= ' ' . $node[$formatField];
        }
    }
    foreach ($node as $key => $value) {
        $childHint = (is_string($key) && !preg_match('/^\d+$/', $key) ? $key : $fieldHint) . $formatHint;
        if (is_array($value)) {
            parse_walk_json($value, $quality, $childHint, $baseUrl, $interfaceIndex, $items, $depth + 1);
        } elseif (is_string($value) || is_numeric($value)) {
            // height/width/bitrate 等数值不是 URL；只有字符串可能包含媒体地址。
            if (!is_string($value)) continue;
            $before = count($items);
            parse_walk_json($value, $quality, $childHint, $baseUrl, $interfaceIndex, $items, $depth + 1);
            // 明确的播放字段即使没有常规 URL 字段名，也由下一层的 direct media 判断处理。
            if (count($items) === $before && is_string($key) && preg_match('/^(?:m3u8|hls|flv|mpd|dash)$/i', $key)) {
                $synthetic = array($key => $value);
                parse_walk_json($synthetic, $quality, $fieldHint, $baseUrl, $interfaceIndex, $items, $depth + 1);
            }
        }
    }
}

function parse_extract_response($payload, $baseUrl, $interfaceIndex)
{
    $items = array();
    parse_walk_json($payload, null, '', $baseUrl, $interfaceIndex, $items);
    $seen = array();
    $result = array();
    foreach ($items as $item) {
        $signature = $item['quality_key'] . '|' . $item['url'];
        if (isset($seen[$signature])) continue;
        $seen[$signature] = true;
        $result[] = $item;
        if (count($result) >= 40) break;
    }
    return $result;
}

function parse_fetch_interfaces($jobs)
{
    $responses = array();
    $downloaded = array();
    $responseBodies = array();
    if (!function_exists('curl_init')) {
        foreach ($jobs as $job) {
            $body = @file_get_contents($job['url'], false, stream_context_create(array(
                'http' => array('timeout' => 8, 'follow_location' => 1, 'max_redirects' => 3, 'ignore_errors' => true),
                'ssl' => array('verify_peer' => true, 'verify_peer_name' => true)
            )));
            $responses[$job['index']] = array('body' => is_string($body) ? $body : '', 'final_url' => $job['url']);
        }
        return $responses;
    }
    $multi = curl_multi_init();
    $handles = array();
    foreach ($jobs as $job) {
        $ch = curl_init();
        curl_setopt_array($ch, array(
            CURLOPT_URL => $job['url'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_ENCODING => '',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => array('Accept: application/json,text/plain,*/*', 'User-Agent: Mozilla/5.0 (compatible; SeaCMS Player Parser)'),
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS
        ));
        // 限制下载体积，避免异常响应耗尽内存。
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch, $chunk) use (&$downloaded, &$responseBodies, $job) {
            $index = $job['index'];
            if (!isset($downloaded[$index])) $downloaded[$index] = 0;
            $downloaded[$index] += strlen($chunk);
            if ($downloaded[$index] > 2097152) return 0;
            if (!isset($responseBodies[$index])) $responseBodies[$index] = '';
            $responseBodies[$index] .= $chunk;
            return strlen($chunk);
        });
        $handles[$job['index']] = array('ch' => $ch, 'url' => $job['url']);
        curl_multi_add_handle($multi, $ch);
    }
    $running = null;
    do {
        $status = curl_multi_exec($multi, $running);
        if ($running) curl_multi_select($multi, 1.0);
    } while ($running > 0 && $status === CURLM_OK);

    foreach ($handles as $index => $entry) {
        $ch = $entry['ch'];
        $body = $responseBodies[$index] ?? '';
        $httpCode = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        $finalUrl = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        if ($httpCode >= 200 && $httpCode < 300 && is_string($body) && strlen($body) <= 2097152) {
            $responses[$index] = array('body' => $body, 'final_url' => $finalUrl ?: $entry['url']);
        }
        curl_multi_remove_handle($multi, $ch);
    }
    curl_multi_close($multi);
    return $responses;
}

function parse_decode_body($body)
{
    if (!is_string($body) || $body === '') return null;
    $body = preg_replace('/^\xEF\xBB\xBF/', '', ltrim($body));
    $decoded = json_decode($body, true);
    if (is_array($decoded)) return $decoded;
    // 兼容极少数 callback({...}) / 前后带说明文字的 JSON 响应。
    $start = strpos($body, '{');
    $startList = strpos($body, '[');
    if ($start === false || ($startList !== false && $startList < $start)) $start = $startList;
    $end = max(strrpos($body, '}'), strrpos($body, ']'));
    if ($start !== false && $end !== false && $end > $start) {
        $decoded = json_decode(substr($body, $start, $end - $start + 1), true);
        if (is_array($decoded)) return $decoded;
    }
    return null;
}

function parse_resolve_all($originalUrl, $from = '')
{
    $empty = array(
        'qualities' => array(),
        'default_key' => null,
        'multiple' => false,
        'manual_required' => false,
        'direct' => false
    );
    $originalUrl = parse_input_url($originalUrl);
    if ($originalUrl === '' || !parse_valid_http_url($originalUrl)) {
        return $empty;
    }
    if (parse_is_direct_media($originalUrl)) {
        $empty['direct'] = true;
        $empty['qualities'][] = array(
            'key' => 'default', 'label' => '默认', 'height' => 0, 'bitrate' => 0,
            'candidates' => array(array('url' => $originalUrl, 'type' => parse_media_kind($originalUrl), 'interface' => -1))
        );
        $empty['default_key'] = 'default';
        return $empty;
    }

    $config = parse_load_config();
    $jobs = array();
    $interfaceOrder = array();
    foreach ($config['interfaces'] as $index => $interface) {
        if (!parse_valid_http_url($interface['url']) || !parse_site_matches($interface['sites'], $originalUrl, $from)) continue;
        $interfaceOrder[] = $index;
        $jobs[] = array('index' => $index, 'url' => $interface['url'] . rawurlencode($originalUrl));
    }
    if (!$jobs) return $empty;
    $responses = parse_fetch_interfaces($jobs);
    $groups = array();

    foreach ($interfaceOrder as $interfaceIndex) {
        if (!isset($responses[$interfaceIndex])) continue;
        $response = $responses[$interfaceIndex];
        $payload = parse_decode_body($response['body']);
        if (!is_array($payload)) continue;
        $items = parse_extract_response($payload, $response['final_url'], $interfaceIndex);
        foreach ($items as $item) {
            $key = $item['quality_key'];
            if (!isset($groups[$key])) {
                $group = array(
                    'key' => $key,
                    'label' => $item['quality_label'],
                    'height' => $item['height'],
                    'bitrate' => 0,
                    'candidates' => array()
                );
                $groups[$key] = $group;
            }
            $candidate = array(
                'url' => $item['url'],
                'type' => $item['type'],
                'interface' => $item['interface']
            );
            $signature = md5($item['url']);
            $groups[$key]['candidates'][$signature] = $candidate;
        }
    }

    $resultGroups = array();
    foreach ($groups as $key => $group) {
        $group['candidates'] = array_values($group['candidates']);
        // 每档最多保留 20 个跨接口候选，避免异常 JSON 造成无限重试。
        $group['candidates'] = array_slice($group['candidates'], 0, 20);
        if (!$group['candidates']) continue;
        $resultGroups[$key] = $group;
    }
    if (!$resultGroups) return $empty;

    $knownGroups = array();
    $unknownGroups = array();
    foreach ($resultGroups as $key => $group) {
        if ($group['height'] > 0) $knownGroups[] = $group;
        else $unknownGroups[] = $group;
    }
    usort($knownGroups, function ($a, $b) {
        if ($a['height'] === $b['height']) return strcmp($a['key'], $b['key']);
        return $a['height'] > $b['height'] ? -1 : 1;
    });
    $qualities = array_merge($knownGroups, $unknownGroups);

    $defaultKey = null;
    $manualRequired = false;
    foreach ($knownGroups as $group) {
        if ($group['height'] <= 2160) {
            $defaultKey = $group['key'];
            break;
        }
    }
    if ($defaultKey === null && $knownGroups) {
        $manualRequired = true;
    } elseif ($defaultKey === null && $unknownGroups) {
        $defaultKey = $unknownGroups[0]['key'];
    }

    return array(
        'qualities' => array_values($qualities),
        'default_key' => $defaultKey,
        'multiple' => count($qualities) > 1,
        'manual_required' => $manualRequired,
        'direct' => false
    );
}

<?php
/**
 * App / TV 播放器规则。
 *
 * 读取后台写入 js/play.js 的 forcejx、unforcejx 与 A-E 通用解析配置。
 * 仅做安全的文本解析，不执行该文件中的 JavaScript。
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}

function player_rules_site_root()
{
    return rtrim(str_replace('\\', '/', sea_ROOT), '/');
}

function player_rules_read_js($force = false)
{
    static $content = null;
    if ($content !== null && !$force) {
        return $content;
    }
    $file = player_rules_site_root() . '/js/play.js';
    $content = is_file($file) ? (string)@file_get_contents($file) : '';
    return $content;
}

function player_rules_value($content, $name, $default = '')
{
    $pattern = '/(?:^|[\s;])' . preg_quote($name, '/') . '\s*=\s*(["\'])(.*?)\1\s*;/is';
    if (preg_match($pattern, (string)$content, $matches)) {
        $value = $matches[2];
        // 后台保存时会转义引号；URL 中的其他反斜杠保持原样。
        return str_replace(array('\\"', "\\'", '\\\\'), array('"', "'", '\\'), $value);
    }
    return $default;
}

function player_rules_clean_from($value)
{
    $value = trim((string)$value);
    return preg_match('/^[A-Za-z0-9_-]{1,40}$/', $value) ? $value : '';
}

function player_rules_is_direct_media($url)
{
    $url = trim((string)$url);
    if ($url === '' || preg_match('~^(?:javascript|data):~i', $url)) {
        return false;
    }
    $path = parse_url($url, PHP_URL_PATH);
    if (!is_string($path) || $path === '') {
        $path = $url;
    }
    return (bool)preg_match('~\.(?:mp4|webm|ogg|ogv|m3u8|flv|mpd|mov|m4v)(?:[;]|$)~i', $path);
}

function player_rules_template_path($from)
{
    $from = player_rules_clean_from($from);
    if ($from === '') {
        return null;
    }
    $base = realpath(player_rules_site_root() . '/js/player');
    if ($base === false || !is_dir($base)) {
        return null;
    }
    $file = realpath($base . '/' . $from . '.html');
    if ($file === false || !is_file($file)) {
        return null;
    }
    $prefix = rtrim(str_replace('\\', '/', $base), '/') . '/';
    $normalized = str_replace('\\', '/', $file);
    if (strpos($normalized, $prefix) !== 0 || basename($normalized) !== $from . '.html') {
        return null;
    }
    return $file;
}

function player_rules_load($force = false)
{
    static $cache = null;
    if ($cache !== null && !$force) {
        return $cache;
    }
    $js = player_rules_read_js($force);
    $forcejx = player_rules_value($js, 'forcejx', 'no');
    if (in_array($forcejx, array('ck', 'dp'), true)) {
        $forcejx = 'dm';
    }
    if (!in_array($forcejx, array('no', 'jiexi', 'dm', 'art'), true)) {
        $forcejx = 'no';
    }

    $excluded = array();
    foreach (explode('#', player_rules_value($js, 'unforcejx', '')) as $item) {
        $item = trim($item);
        if ($item !== '') {
            $excluded[] = $item;
        }
    }

    $interfaces = array();
    foreach (range('A', 'E') as $slot) {
        $url = trim(player_rules_value($js, 'jx' . $slot . 'api', ''));
        $name = trim(player_rules_value($js, 'jx' . $slot . 'name', ''));
        $parts = $url !== '' ? parse_url($url) : false;
        $validUrl = is_array($parts)
            && in_array(strtolower((string)($parts['scheme'] ?? '')), array('http', 'https'), true)
            && !empty($parts['host'])
            && !preg_match('/[\x00-\x1F\x7F<>"\']/', $url);
        if ($url !== '' && !$validUrl) {
            $url = '';
        }
        $interfaces[$slot] = array(
            'slot' => $slot,
            'name' => $name !== '' ? $name : '接口 ' . $slot,
            'url' => $url,
            'enabled' => $url !== ''
        );
    }

    $cache = array(
        'force' => $forcejx,
        'excluded' => $excluded,
        'interfaces' => $interfaces
    );
    return $cache;
}

function player_rules_is_excluded($originalFrom, $excluded)
{
    $originalFrom = trim((string)$originalFrom);
    if ($originalFrom === '') {
        return false;
    }
    foreach ((array)$excluded as $item) {
        if ((string)$item === $originalFrom) {
            return true;
        }
    }
    return false;
}

/**
 * 返回当前集的最终播放模式。
 *
 * mode: native | web | external_info | cloud_info | config_error
 * reason 仅用于排查和客户端展示，不包含上游敏感信息。
 */
function player_rules_resolve($originalFrom, $originalUrl)
{
    $rules = player_rules_load(true);
    $originalFrom = trim((string)$originalFrom);
    $selectedFrom = $originalFrom;
    if ($rules['force'] !== 'no' && !player_rules_is_excluded($originalFrom, $rules['excluded'])) {
        $selectedFrom = $rules['force'];
    }

    $result = array(
        'original_from' => $originalFrom,
        'selected_from' => $selectedFrom,
        'mode' => 'native',
        'reason' => '',
        'template' => '',
        'parser_slots' => array()
    );

    if ($selectedFrom === 'dm' || $selectedFrom === 'art') {
        $result['reason'] = $selectedFrom;
        return $result;
    }
    if ($selectedFrom === 'url') {
        $result['mode'] = 'external_info';
        $result['reason'] = 'url';
        return $result;
    }
    if ($selectedFrom === 'yunpan') {
        $result['mode'] = 'cloud_info';
        $result['reason'] = 'yunpan';
        return $result;
    }
    if ($selectedFrom === 'jiexi') {
        $enabled = array();
        foreach ($rules['interfaces'] as $slot => $interface) {
            if ($interface['enabled']) {
                $enabled[] = $slot;
            }
        }
        if (!$enabled) {
            $result['mode'] = 'config_error';
            $result['reason'] = 'jiexi_empty';
            return $result;
        }
        $result['mode'] = 'web';
        $result['template'] = 'jiexi';
        $result['reason'] = 'jiexi';
        $result['parser_slots'] = $enabled;
        return $result;
    }

    if (player_rules_template_path($selectedFrom) !== null) {
        $result['mode'] = 'web';
        $result['template'] = player_rules_clean_from($selectedFrom);
        $result['reason'] = 'template';
        return $result;
    }

    if (player_rules_is_direct_media($originalUrl)) {
        $result['mode'] = 'native';
        $result['reason'] = 'missing_template_direct';
        return $result;
    }

    $result['mode'] = 'native';
    $result['reason'] = 'missing_template_json';
    return $result;
}

function player_rules_public_interfaces($slots)
{
    $rules = player_rules_load();
    $result = array();
    foreach ((array)$slots as $slot) {
        $slot = strtoupper((string)$slot);
        if (!isset($rules['interfaces'][$slot]) || !$rules['interfaces'][$slot]['enabled']) {
            continue;
        }
        $interface = $rules['interfaces'][$slot];
        $result[] = array(
            'slot' => $slot,
            'name' => $interface['name'],
            'enabled' => true
        );
    }
    return $result;
}

function player_rules_site_base_path()
{
    $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($scriptName !== '' && basename($scriptName) === 'json.php') {
        $base = str_replace('\\', '/', dirname(dirname($scriptName)));
        return $base === '/' ? '' : rtrim($base, '/');
    }
    $cmsPath = isset($GLOBALS['cfg_cmspath']) ? trim((string)$GLOBALS['cfg_cmspath']) : '';
    $cmsPath = '/' . trim(str_replace('\\', '/', $cmsPath), '/');
    return $cmsPath === '/' ? '' : rtrim($cmsPath, '/');
}

/**
 * 创建短期 Web 播放上下文。票据只存在于当前 Session，不携带原始 URL。
 */
function player_rules_create_ticket($payload)
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return '';
    }
    $ticket = bin2hex(random_bytes(32));
    $records = isset($_SESSION['sea_app_player_tickets']) && is_array($_SESSION['sea_app_player_tickets'])
        ? $_SESSION['sea_app_player_tickets']
        : array();
    $now = time();
    foreach ($records as $key => $record) {
        if (!is_array($record) || intval($record['expires_at'] ?? 0) < $now) {
            unset($records[$key]);
        }
    }
    $records[$ticket] = array_merge((array)$payload, array('expires_at' => $now + 300));
    // 只保留最近 12 个票据，避免 Session 随切集无限增长。
    if (count($records) > 12) {
        uasort($records, function ($a, $b) {
            return intval($a['created_at'] ?? 0) <=> intval($b['created_at'] ?? 0);
        });
        while (count($records) > 12) {
            array_shift($records);
        }
    }
    $records[$ticket]['created_at'] = $now;
    $_SESSION['sea_app_player_tickets'] = $records;
    return $ticket;
}

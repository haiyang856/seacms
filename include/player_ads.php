<?php
/**
 * 播放器广告配置、定向、频控与统计。
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}
require_once sea_INC . '/player_badge.php';

function ads_admin_escape($value)
{
    global $dsql;
    $value = (string)$value;
    if (is_object($dsql) && isset($dsql->linkID)) {
        return mysqli_real_escape_string($dsql->linkID, $value);
    }
    return addslashes($value);
}

function ads_default_config()
{
    return array(
        'ads' => array(),
        'migrated_app_pre' => 0,
        'updated_at' => 0
    );
}

function ads_config_file()
{
    return sea_DATA . '/admin/player_ads.php';
}

function ads_load_config($force = false)
{
    static $cache = null;
    if ($cache !== null && !$force) {
        return $cache;
    }
    $config = ads_default_config();
    $file = ads_config_file();
    if (is_file($file)) {
        $player_ads_config = null;
        include $file;
        if (is_array($player_ads_config)) {
            $config = array_replace_recursive($config, $player_ads_config);
        }
    }
    if (!isset($config['ads']) || !is_array($config['ads'])) {
        $config['ads'] = array();
    }
    foreach ($config['ads'] as $index => $ad) {
        if (is_array($ad)) {
            $config['ads'][$index] = ads_normalize_ad($ad, $ad);
        }
    }
    $config = array(
        'ads' => array_values(array_filter($config['ads'], 'is_array')),
        'updated_at' => intval($config['updated_at'] ?? 0)
    );
    $cache = $config;
    return $cache;
}

function ads_save_config($config)
{
    $old = ads_load_config(true);
    $input = is_array($config) ? $config : array();
    $config = array(
        'ads' => isset($input['ads']) && is_array($input['ads']) ? array_values($input['ads']) : $old['ads'],
        'updated_at' => time()
    );
    $file = ads_config_file();
    $tmp = $file . '.' . getmypid() . '.tmp';
    $content = "<?php\n\$player_ads_config = " . var_export($config, true) . ";\n";
    if (@file_put_contents($tmp, $content, LOCK_EX) === false || !@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($file, true);
    }
    ads_load_config(true);
    return true;
}

function ads_default_ad($slot = 'pre')
{
    return array(
        'id' => 'ad_' . substr(bin2hex(random_bytes(8)), 0, 12),
        'name' => '新广告',
        'enabled' => 0,
        'terminals' => array('web' => 1, 'mobile' => 1, 'tv' => 1),
        'slot' => $slot,
        'materials' => array(),
        'text' => '',
        'text_url' => '',
        'skip_enabled' => 1,
        'skip_after' => 5,
        'top_seconds' => 0,
        'closable' => 1,
        'sticker' => array('x' => 70, 'y' => 12, 'width' => 24, 'height' => 18, 'start' => 0, 'end' => 0),
        'mid' => array('seconds' => array()),
        'created_at' => time(),
        'updated_at' => time()
    );
}

function ads_clean_url($url)
{
    $url = trim((string)$url);
    if ($url === '') {
        return '';
    }
    if (preg_match('#^(?:/|\./|\.\./|https?://)#i', $url)) {
        if (preg_match('#^(?:javascript|data|vbscript):#i', $url)) {
            return '';
        }
        return $url;
    }
    return '';
}

function ads_normalize_ad($input, $current = null)
{
    $allowed = ads_default_ad();
    $ad = is_array($current) ? array_replace_recursive($allowed, array_intersect_key($current, $allowed)) : $allowed;
    $slot = in_array($input['slot'] ?? $ad['slot'], array('pre', 'pause', 'top', 'sticker', 'mid'), true)
        ? ($input['slot'] ?? $ad['slot']) : 'pre';
    $ad['name'] = mb_substr(trim((string)($input['name'] ?? $ad['name'])), 0, 80, 'UTF-8');
    $ad['enabled'] = !empty($input['enabled']) ? 1 : 0;
    foreach (array('web', 'mobile', 'tv') as $terminal) {
        $ad['terminals'][$terminal] = !empty($input['terminals'][$terminal] ?? $input['terminal_' . $terminal] ?? $ad['terminals'][$terminal]) ? 1 : 0;
    }
    $ad['slot'] = $slot;
    $ad['text'] = mb_substr(trim((string)($input['text'] ?? $ad['text'])), 0, 160, 'UTF-8');
    $ad['text_url'] = ads_clean_url($input['text_url'] ?? $ad['text_url']);
    $ad['skip_enabled'] = !empty(array_key_exists('skip_enabled', $input) ? $input['skip_enabled'] : $ad['skip_enabled']) ? 1 : 0;
    $ad['skip_after'] = max(0, min(60, intval($input['skip_after'] ?? $ad['skip_after'])));
    $ad['closable'] = !empty(array_key_exists('closable', $input) ? $input['closable'] : $ad['closable']) ? 1 : 0;
    $ad['top_seconds'] = max(0, min(3600, intval($input['top_seconds'] ?? $ad['top_seconds'])));
    $sticker = is_array($input['sticker'] ?? null) ? $input['sticker'] : array();
    $ad['sticker'] = array(
        'x' => max(0, min(95, floatval($sticker['x'] ?? $ad['sticker']['x']))),
        'y' => max(0, min(95, floatval($sticker['y'] ?? $ad['sticker']['y']))),
        'width' => max(2, min(80, floatval($sticker['width'] ?? $ad['sticker']['width']))),
        'height' => max(2, min(80, floatval($sticker['height'] ?? $ad['sticker']['height']))),
        'start' => max(0, intval($sticker['start'] ?? $ad['sticker']['start'])),
        'end' => max(0, intval($sticker['end'] ?? $ad['sticker']['end']))
    );
    $mid = is_array($input['mid'] ?? null) ? $input['mid'] : array();
    $rawSeconds = array_key_exists('seconds', $mid) ? $mid['seconds'] : ($ad['mid']['seconds'] ?? array());
    if (is_array($rawSeconds)) {
        $rawSeconds = implode(',', $rawSeconds);
    }
    $seconds = array();
    foreach (preg_split('/[,，\s]+/', (string)$rawSeconds) as $second) {
        if (is_numeric($second) && floatval($second) >= 0) {
            $seconds[] = floatval($second);
        }
    }
    $ad['mid'] = array('seconds' => array_values(array_unique($seconds)));
    $materials = array();
    $rawMaterials = $input['materials'] ?? $ad['materials'];
    if (is_array($rawMaterials)) {
        foreach ($rawMaterials as $materialIndex => $material) {
            if (!is_array($material)) {
                continue;
            }
            $oldMaterial = $ad['materials'][$materialIndex] ?? array();
            $type = ($material['type'] ?? '') === 'video' ? 'video' : 'image';
            $url = ads_clean_url($material['url'] ?? '');
            if ($url === '') {
                continue;
            }
            $materials[] = array(
                'type' => $type,
                'url' => $url,
                'link' => ads_clean_url($material['link'] ?? ''),
                'title' => mb_substr(trim((string)($material['title'] ?? $oldMaterial['title'] ?? '')), 0, 80, 'UTF-8'),
                'duration' => max(1, min(120, intval($material['duration'] ?? 5)))
            );
        }
    }
    $ad['materials'] = $materials;
    $ad['updated_at'] = time();
    return $ad;
}

function ads_public_ad($ad, $terminal)
{
    $materials = $ad['materials'];
    if ($ad['slot'] === 'top') {
        // 顶部滚动文字广告只展示文字，不依赖图片/视频素材。
        if (trim((string)$ad['text']) === '') {
            return null;
        }
        $material = $materials ? $materials[0] : array(
            'type' => 'image',
            'url' => '',
            'link' => '',
            'title' => '',
            'duration' => 5
        );
    } elseif (!$materials) {
        return null;
    } else {
        // 多素材采用请求级随机：每次请求随机选取一条素材投放。
        $material = count($materials) === 1 ? $materials[0] : $materials[random_int(0, count($materials) - 1)];
    }
    return array(
        'id' => $ad['id'],
        'name' => $ad['name'],
        'slot' => $ad['slot'],
        'material' => $material,
        'text' => $ad['text'],
        'text_url' => $ad['text_url'],
        'skip_enabled' => intval($ad['skip_enabled']),
        'skip_after' => intval($ad['skip_after']),
        'top_seconds' => intval($ad['top_seconds'] ?? 0),
        'closable' => intval($ad['closable']),
        'sticker' => $ad['sticker'],
        'mid' => $ad['mid'],
        'terminal' => $terminal
    );
}

function ads_for_playback($input, $uid = 0, $terminal = 'web')
{
    $cfg = ads_load_config();
    $now = time();
    $candidates = array();
    foreach ($cfg['ads'] as $ad) {
        if (empty($ad['enabled']) || empty($ad['terminals'][$terminal])) {
            continue;
        }
        $candidates[] = $ad;
    }
    $selected = array();
    $slots = array('pre', 'pause', 'top', 'sticker', 'mid');
    foreach ($slots as $slot) {
        foreach ($candidates as $ad) {
            if ($ad['slot'] !== $slot) {
                continue;
            }
            $public = ads_public_ad($ad, $terminal);
            if ($public === null) {
                continue;
            }
            $selected[] = $public;
            // 贴片广告可同时投放多条，其余广告位每个位置仅取第一条有效广告。
            if ($slot !== 'sticker') {
                break;
            }
        }
    }
    // 没有启用且可投放的广告时，投放状态自动为关闭。
    return array('enabled' => !empty($selected) ? 1 : 0, 'ads' => $selected, 'badge' => badge_public_config($terminal), 'server_time' => $now);
}

function ads_record_event($input, $uid = 0, $terminal = 'web')
{
    // 广告统计与频控已移除；保留兼容入口，旧客户端上报不再写库。
    return array('ok' => true, 'ignored' => true);
}



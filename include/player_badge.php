<?php
/**
 * 播放器角标配置与投放。
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}

function badge_default_config()
{
    return array(
        'enabled' => 0,
        'image' => '',
        'link' => '',
        'position' => 'tr',
        'width' => 10,
        'opacity' => 90,
        'terminals' => array('web' => 1, 'mobile' => 1, 'tv' => 1),
        'updated_at' => 0
    );
}

function badge_config_file()
{
    return sea_DATA . '/admin/player_badge.php';
}

function badge_clean_url($url)
{
    $url = trim((string)$url);
    if ($url === '') {
        return '';
    }
    if (preg_match('#^(?:javascript|data|vbscript):#i', $url)) {
        return '';
    }
    if (preg_match('#^(?:/|\./|\.\./|https?://)#i', $url)) {
        return $url;
    }
    return '';
}

function badge_normalize_config($input, $current = null)
{
    $config = badge_default_config();
    if (is_array($current)) {
        $config = array_replace_recursive($config, array_intersect_key($current, $config));
    }
    $input = is_array($input) ? $input : array();
    $config['enabled'] = !empty($input['enabled']) ? 1 : 0;
    $config['image'] = badge_clean_url($input['image'] ?? $config['image']);
    $config['link'] = badge_clean_url($input['link'] ?? $config['link']);
    $positions = array('tl', 'tr', 'bl', 'br');
    $position = $input['position'] ?? $config['position'];
    $config['position'] = in_array($position, $positions, true) ? $position : 'tr';
    $config['width'] = max(3, min(30, intval($input['width'] ?? $config['width'])));
    $config['opacity'] = max(0, min(100, intval($input['opacity'] ?? $config['opacity'])));
    foreach (array('web', 'mobile', 'tv') as $terminal) {
        $config['terminals'][$terminal] = !empty($input['terminals'][$terminal] ?? $config['terminals'][$terminal]) ? 1 : 0;
    }
    $config['updated_at'] = intval($input['updated_at'] ?? $config['updated_at']);
    return $config;
}

function badge_load_config($force = false)
{
    static $cache = null;
    if ($cache !== null && !$force) {
        return $cache;
    }
    $raw = null;
    $file = badge_config_file();
    if (is_file($file)) {
        $player_badge_config = null;
        include $file;
        if (is_array($player_badge_config)) {
            $raw = $player_badge_config;
        }
    }
    $cache = badge_normalize_config(is_array($raw) ? $raw : array(), $raw);
    return $cache;
}

function badge_save_config($config)
{
    $config = badge_normalize_config(is_array($config) ? $config : array(), badge_load_config(true));
    $config['updated_at'] = time();
    $file = badge_config_file();
    $tmp = $file . '.' . getmypid() . '.tmp';
    $content = "<?php\n\$player_badge_config = " . var_export($config, true) . ";\n";
    if (@file_put_contents($tmp, $content, LOCK_EX) === false || !@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($file, true);
    }
    badge_load_config(true);
    return true;
}

function badge_public_config($terminal = 'web')
{
    $cfg = badge_load_config();
    if (empty($cfg['enabled']) || empty($cfg['terminals'][$terminal]) || $cfg['image'] === '') {
        return null;
    }
    return array(
        'image' => $cfg['image'],
        'link' => $cfg['link'],
        'position' => $cfg['position'],
        'width' => intval($cfg['width']),
        'opacity' => intval($cfg['opacity'])
    );
}

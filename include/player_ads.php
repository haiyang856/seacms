<?php
/**
 * 播放器广告配置、定向、频控与统计。
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}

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
        'enabled' => 0,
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
    $cache = $config;
    return $cache;
}

function ads_save_config($config)
{
    $old = ads_load_config(true);
    $config = array_replace_recursive($old, is_array($config) ? $config : array());
    $config['updated_at'] = time();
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
        'priority' => 0,
        'terminals' => array('web' => 1, 'mobile' => 1, 'tv' => 1),
        'slot' => $slot,
        'materials' => array(),
        'text' => '',
        'text_url' => '',
        'rotation' => 'sequence',
        'start_at' => 0,
        'end_at' => 0,
        'target_gids' => array(),
        'exempt_gids' => array(),
        'skip_enabled' => 1,
        'skip_after' => 5,
        'closable' => 1,
        'frequency' => array('per_episode' => 1, 'per_day' => 3, 'min_interval' => 30),
        'sticker' => array('x' => 70, 'y' => 12, 'width' => 24, 'height' => 18, 'start' => 0, 'end' => 0),
        'mid' => array('seconds' => array(), 'percent' => array(), 'interval' => 0, 'max_per_episode' => 1, 'min_end_gap' => 30),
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
    $ad = is_array($current) ? $current : ads_default_ad($input['slot'] ?? 'pre');
    $slot = in_array($input['slot'] ?? $ad['slot'], array('pre', 'pause', 'top', 'sticker', 'mid'), true)
        ? ($input['slot'] ?? $ad['slot']) : 'pre';
    $ad['name'] = mb_substr(trim((string)($input['name'] ?? $ad['name'])), 0, 80, 'UTF-8');
    $ad['enabled'] = !empty($input['enabled']) ? 1 : 0;
    $ad['priority'] = max(-1000, min(1000, intval($input['priority'] ?? $ad['priority'])));
    foreach (array('web', 'mobile', 'tv') as $terminal) {
        $ad['terminals'][$terminal] = !empty($input['terminals'][$terminal] ?? $input['terminal_' . $terminal] ?? $ad['terminals'][$terminal]) ? 1 : 0;
    }
    $ad['slot'] = $slot;
    $ad['text'] = mb_substr(trim((string)($input['text'] ?? $ad['text'])), 0, 160, 'UTF-8');
    $ad['text_url'] = ads_clean_url($input['text_url'] ?? $ad['text_url']);
    $ad['rotation'] = in_array($input['rotation'] ?? $ad['rotation'], array('sequence', 'random', 'weight'), true) ? ($input['rotation'] ?? $ad['rotation']) : 'sequence';
    $ad['start_at'] = max(0, intval($input['start_at'] ?? $ad['start_at']));
    $ad['end_at'] = max(0, intval($input['end_at'] ?? $ad['end_at']));
    if ($ad['end_at'] > 0 && $ad['start_at'] > $ad['end_at']) {
        $ad['end_at'] = $ad['start_at'];
    }
    foreach (array('target_gids', 'exempt_gids') as $key) {
        $value = $input[$key] ?? $ad[$key];
        if (is_string($value)) {
            $value = preg_split('/[,，\s]+/', $value);
        }
        $ad[$key] = array_values(array_filter(array_unique(array_map('intval', is_array($value) ? $value : array()))));
    }
    $ad['skip_enabled'] = !empty($input['skip_enabled'] ?? $ad['skip_enabled']) ? 1 : 0;
    $ad['skip_after'] = max(0, min(60, intval($input['skip_after'] ?? $ad['skip_after'])));
    $ad['closable'] = !empty($input['closable'] ?? $ad['closable']) ? 1 : 0;
    $freq = is_array($input['frequency'] ?? null) ? $input['frequency'] : array();
    $ad['frequency'] = array(
        'per_episode' => max(0, min(100, intval($freq['per_episode'] ?? $ad['frequency']['per_episode']))),
        'per_day' => max(0, min(1000, intval($freq['per_day'] ?? $ad['frequency']['per_day']))),
        'min_interval' => max(0, min(86400, intval($freq['min_interval'] ?? $ad['frequency']['min_interval'])))
    );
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
    $seconds = array();
    foreach (preg_split('/[,，\s]+/', (string)($mid['seconds'] ?? implode(',', (array)$ad['mid']['seconds']))) as $second) {
        if (is_numeric($second) && floatval($second) >= 0) {
            $seconds[] = floatval($second);
        }
    }
    $percent = array();
    foreach (preg_split('/[,，\s]+/', (string)($mid['percent'] ?? implode(',', (array)$ad['mid']['percent']))) as $value) {
        if (is_numeric($value) && floatval($value) > 0 && floatval($value) < 100) {
            $percent[] = floatval($value);
        }
    }
    $ad['mid'] = array(
        'seconds' => array_values(array_unique($seconds)),
        'percent' => array_values(array_unique($percent)),
        'interval' => max(0, min(86400, intval($mid['interval'] ?? $ad['mid']['interval']))),
        'max_per_episode' => max(0, min(20, intval($mid['max_per_episode'] ?? $ad['mid']['max_per_episode']))),
        'min_end_gap' => max(0, min(600, intval($mid['min_end_gap'] ?? $ad['mid']['min_end_gap'])))
    );
    $materials = array();
    $rawMaterials = $input['materials'] ?? $ad['materials'];
    if (is_array($rawMaterials)) {
        foreach ($rawMaterials as $material) {
            if (!is_array($material)) {
                continue;
            }
            $type = ($material['type'] ?? '') === 'video' ? 'video' : 'image';
            $url = ads_clean_url($material['url'] ?? '');
            if ($url === '') {
                continue;
            }
            $materials[] = array(
                'type' => $type,
                'url' => $url,
                'link' => ads_clean_url($material['link'] ?? ''),
                'title' => mb_substr(trim((string)($material['title'] ?? '')), 0, 80, 'UTF-8'),
                'duration' => max(1, min(120, intval($material['duration'] ?? 5))),
                'weight' => max(1, min(100, intval($material['weight'] ?? 1)))
            );
        }
    }
    $ad['materials'] = $materials;
    $ad['updated_at'] = time();
    return $ad;
}

function ads_ensure_schema()
{
    static $done = false;
    if ($done) {
        return;
    }
    if (!function_exists('dm_table_exists')) {
        require_once __DIR__ . '/danmaku.php';
    }
    global $dsql;
    $prefix = $GLOBALS['cfg_dbprefix'] ?? 'sea_';
    $log = $prefix . 'player_ad_log';
    $stat = $prefix . 'player_ad_stat_daily';
    if (!dm_table_exists($log)) {
        $dsql->ExecuteNoneQuery("CREATE TABLE IF NOT EXISTS `$log` (
          `id` bigint unsigned NOT NULL AUTO_INCREMENT,
          `event_uuid` varchar(64) NOT NULL,
          `ad_id` varchar(40) NOT NULL DEFAULT '',
          `vid` int unsigned NOT NULL DEFAULT 0,
          `terminal` varchar(16) NOT NULL DEFAULT 'web',
          `event_type` varchar(20) NOT NULL DEFAULT 'impression',
          `actor_key` varchar(190) NOT NULL DEFAULT '',
          `episode_key` varchar(190) NOT NULL DEFAULT '',
          `addtime` int unsigned NOT NULL DEFAULT 0,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uk_event_uuid` (`event_uuid`),
          KEY `idx_freq` (`actor_key`,`ad_id`,`addtime`),
          KEY `idx_episode` (`actor_key`,`ad_id`,`episode_key`,`addtime`),
          KEY `idx_addtime` (`addtime`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if (!dm_table_exists($stat)) {
        $dsql->ExecuteNoneQuery("CREATE TABLE IF NOT EXISTS `$stat` (
          `stat_date` date NOT NULL,
          `ad_id` varchar(40) NOT NULL,
          `terminal` varchar(16) NOT NULL DEFAULT '',
          `impressions` int unsigned NOT NULL DEFAULT 0,
          `completes` int unsigned NOT NULL DEFAULT 0,
          `skips` int unsigned NOT NULL DEFAULT 0,
          `clicks` int unsigned NOT NULL DEFAULT 0,
          PRIMARY KEY (`stat_date`,`ad_id`,`terminal`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    $done = true;
}

function ads_actor_key($uid = 0)
{
    $uid = intval($uid);
    if ($uid > 0) {
        return 'u:' . $uid;
    }
    if (function_exists('dm_actor_key')) {
        return dm_actor_key(0);
    }
    return 'ip:' . hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? ''));
}

function ads_frequency_allowed($ad, $actorKey, $episodeKey)
{
    global $dsql;
    $freq = $ad['frequency'];
    if ($freq['per_episode'] <= 0 && $freq['per_day'] <= 0 && $freq['min_interval'] <= 0) {
        return true;
    }
    $safeActor = ads_admin_escape($actorKey);
    $safeAd = ads_admin_escape($ad['id']);
    $now = time();
    if ($freq['min_interval'] > 0) {
        $row = $dsql->GetOne("SELECT MAX(addtime) AS t FROM sea_player_ad_log WHERE actor_key='$safeActor' AND ad_id='$safeAd' AND event_type='impression'");
        if (intval($row['t'] ?? 0) + $freq['min_interval'] > $now) {
            return false;
        }
    }
    if ($freq['per_day'] > 0) {
        $dayStart = strtotime('today');
        $row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_player_ad_log WHERE actor_key='$safeActor' AND ad_id='$safeAd' AND event_type='impression' AND addtime>=$dayStart");
        if (intval($row['c'] ?? 0) >= $freq['per_day']) {
            return false;
        }
    }
    if ($freq['per_episode'] > 0 && $episodeKey !== '') {
        $safeEpisode = ads_admin_escape($episodeKey);
        $row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_player_ad_log WHERE actor_key='$safeActor' AND ad_id='$safeAd' AND episode_key='$safeEpisode' AND event_type='impression'");
        if (intval($row['c'] ?? 0) >= $freq['per_episode']) {
            return false;
        }
    }
    return true;
}

function ads_public_ad($ad, $terminal)
{
    $materials = $ad['materials'];
    if (!$materials) {
        return null;
    }
    $material = $materials[0];
    if ($ad['rotation'] === 'random') {
        $material = $materials[array_rand($materials)];
    } elseif ($ad['rotation'] === 'weight') {
        $total = 0;
        foreach ($materials as $item) {
            $total += $item['weight'];
        }
        $pick = mt_rand(1, max(1, $total));
        foreach ($materials as $item) {
            $pick -= $item['weight'];
            if ($pick <= 0) {
                $material = $item;
                break;
            }
        }
    } else {
        $sessionKey = 'sea_ad_seq_' . $ad['id'];
        $index = intval($_SESSION[$sessionKey] ?? 0) % count($materials);
        $material = $materials[$index];
        $_SESSION[$sessionKey] = ($index + 1) % count($materials);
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
        'closable' => intval($ad['closable']),
        'sticker' => $ad['sticker'],
        'mid' => $ad['mid'],
        'terminal' => $terminal
    );
}

function ads_for_playback($input, $uid = 0, $terminal = 'web')
{
    ads_ensure_schema();
    $cfg = ads_load_config();
    if (empty($cfg['enabled'])) {
        return array('enabled' => 0, 'ads' => array());
    }
    $member = function_exists('play_access_member') ? play_access_member($uid) : array('gid' => 1);
    $gid = intval($member['gid']);
    $vid = intval($input['vid'] ?? 0);
    $sourceNo = intval($input['source_no'] ?? 0);
    $episodeNo = intval($input['episode_no'] ?? 0);
    $episodeKey = $vid . '-' . $sourceNo . '-' . $episodeNo;
    $actorKey = ads_actor_key($uid);
    $now = time();
    $candidates = array();
    foreach ($cfg['ads'] as $ad) {
        if (empty($ad['enabled']) || empty($ad['terminals'][$terminal])) {
            continue;
        }
        if ($ad['start_at'] > 0 && $ad['start_at'] > $now) {
            continue;
        }
        if ($ad['end_at'] > 0 && $ad['end_at'] < $now) {
            continue;
        }
        if ($ad['target_gids'] && !in_array($gid, $ad['target_gids'], true)) {
            continue;
        }
        if ($ad['exempt_gids'] && in_array($gid, $ad['exempt_gids'], true)) {
            continue;
        }
        if (!ads_frequency_allowed($ad, $actorKey, $episodeKey)) {
            continue;
        }
        $candidates[] = $ad;
    }
    usort($candidates, function ($a, $b) {
        return intval($b['priority']) <=> intval($a['priority']);
    });
    $selected = array();
    $slots = array('pre', 'pause', 'top', 'sticker', 'mid');
    foreach ($slots as $slot) {
        foreach ($candidates as $ad) {
            if ($ad['slot'] !== $slot) {
                continue;
            }
            $public = ads_public_ad($ad, $terminal);
            if ($public !== null) {
                $selected[] = $public;
            }
            break;
        }
    }
    return array('enabled' => 1, 'ads' => $selected, 'server_time' => $now);
}

function ads_record_event($input, $uid = 0, $terminal = 'web')
{
    ads_ensure_schema();
    $eventUuid = preg_match('/^[A-Za-z0-9_\-]{16,64}$/', (string)($input['event_uuid'] ?? '')) ? (string)$input['event_uuid'] : '';
    $adId = preg_match('/^[A-Za-z0-9_\-]{3,40}$/', (string)($input['ad_id'] ?? '')) ? (string)$input['ad_id'] : '';
    $type = in_array($input['event_type'] ?? '', array('impression', 'complete', 'skip', 'click'), true) ? $input['event_type'] : '';
    if ($eventUuid === '' || $adId === '' || $type === '') {
        return array('ok' => false, 'code' => 400, 'msg' => '广告事件参数无效');
    }
    $cfg = ads_load_config();
    $found = false;
    foreach ($cfg['ads'] as $ad) {
        if ($ad['id'] === $adId) {
            $found = true;
            break;
        }
    }
    if (!$found) {
        return array('ok' => false, 'code' => 404, 'msg' => '广告不存在');
    }
    global $dsql;
    $safeUuid = ads_admin_escape($eventUuid);
    $exists = $dsql->GetOne("SELECT id FROM sea_player_ad_log WHERE event_uuid='$safeUuid' LIMIT 1");
    if (is_array($exists)) {
        return array('ok' => true, 'duplicate' => true);
    }
    $vid = intval($input['vid'] ?? 0);
    $sourceNo = intval($input['source_no'] ?? 0);
    $episodeNo = intval($input['episode_no'] ?? 0);
    $episodeKey = $vid . '-' . $sourceNo . '-' . $episodeNo;
    $actorKey = ads_actor_key($uid);
    $now = time();
    $safeAd = ads_admin_escape($adId);
    $safeTerminal = ads_admin_escape($terminal);
    $safeActor = ads_admin_escape($actorKey);
    $safeEpisode = ads_admin_escape($episodeKey);
    $dsql->ExecuteNoneQuery("INSERT INTO sea_player_ad_log(event_uuid,ad_id,vid,terminal,event_type,actor_key,episode_key,addtime) "
        . "VALUES('$safeUuid','$safeAd',$vid,'$safeTerminal','$type','$safeActor','$safeEpisode',$now)");
    if ($type === 'impression') {
        $column = 'impressions';
    } elseif ($type === 'complete') {
        $column = 'completes';
    } elseif ($type === 'skip') {
        $column = 'skips';
    } else {
        $column = 'clicks';
    }
    $date = date('Y-m-d', $now);
    $dsql->ExecuteNoneQuery("INSERT INTO sea_player_ad_stat_daily(stat_date,ad_id,terminal,$column) VALUES('$date','$safeAd','$safeTerminal',1) "
        . "ON DUPLICATE KEY UPDATE $column=$column+1");
    if (mt_rand(1, 100) === 1) {
        $dsql->ExecuteNoneQuery('DELETE FROM sea_player_ad_log WHERE addtime<' . ($now - 30 * 86400) . ' LIMIT 2000');
    }
    return array('ok' => true);
}

function ads_migrate_app_pre()
{
    $appFile = sea_DATA . '/admin/app.php';
    if (!is_file($appFile)) {
        return false;
    }
    $app_config = array();
    include $appFile;
    $video = trim((string)($app_config['ad_play_video'] ?? ''));
    if ($video === '') {
        return false;
    }
    $cfg = ads_load_config(true);
    if (!empty($cfg['migrated_app_pre'])) {
        return true;
    }
    $ad = ads_default_ad('pre');
    $ad['name'] = 'App 旧播放前广告';
    $ad['enabled'] = 0;
    $ad['terminals'] = array('web' => 0, 'mobile' => 1, 'tv' => 1);
    $ad['materials'] = array(array(
        'type' => preg_match('/\.(m3u8|mp4|webm)(\?|$)/i', $video) ? 'video' : 'image',
        'url' => $video,
        'link' => ads_clean_url($app_config['ad_play_link'] ?? ''),
        'title' => '',
        'duration' => max(1, min(60, intval($app_config['ad_play_skip'] ?? 5))),
        'weight' => 1
    ));
    $ad['skip_after'] = max(0, min(60, intval($app_config['ad_play_skip'] ?? 5)));
    $cfg['enabled'] = 1;
    $cfg['ads'][] = $ad;
    $cfg['migrated_app_pre'] = time();
    return ads_save_config($cfg);
}

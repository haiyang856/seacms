<?php
header('Content-Type:text/html;charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
require_once(dirname(__FILE__) . '/config.php');
require_once sea_INC . '/meiliserach.php';
require_once sea_INC . '/meili_search.php';
CheckPurview();

function admin_redis_format_bytes($bytes)
{
    $bytes = floatval($bytes);
    if ($bytes < 1024) {
        return intval($bytes) . ' B';
    }
    $units = array('KB', 'MB', 'GB', 'TB');
    $index = 0;
    $bytes /= 1024;
    while ($bytes >= 1024 && $index < count($units) - 1) {
        $bytes /= 1024;
        $index++;
    }
    return round($bytes, 2) . ' ' . $units[$index];
}

function admin_redis_int($key, $default, $min, $max)
{
    $value = isset($_POST[$key]) ? intval($_POST[$key]) : $default;
    if ($value < $min) {
        $value = $min;
    }
    if ($value > $max) {
        $value = $max;
    }
    return $value;
}

$action = isset($action) ? (string)$action : '';
$tab = preg_replace('/[^a-z]/', '', stripslashes((string)($_GET['tab'] ?? 'dashboard')));
if (!in_array($tab, array('dashboard', 'settings'), true)) {
    $tab = 'dashboard';
}

$cacheCfgFile = sea_DATA . '/config.cache.inc.php';
$optCfgFile = redis_opt_config_file();
$cacheConfigWritable = is_file($cacheCfgFile) ? is_writable($cacheCfgFile) : is_writable(dirname($cacheCfgFile));
$optConfigWritable = is_file($optCfgFile) ? is_writable($optCfgFile) : is_writable(dirname($optCfgFile));
$configWritable = $cacheConfigWritable && $optConfigWritable;

$channelOptions = array(
    'site_index' => '网站首页',
    'video_search' => '视频搜索',
    'filter' => '筛选页',
    'video_list' => '视频列表',
    'mobile' => '手机端',
    'tv' => 'TV 端',
    'news_search' => '新闻搜索',
    'news_list' => '新闻列表',
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'save_settings') {
        if (!$configWritable) {
            ShowMsg('配置文件不可写，请检查 data/config.cache.inc.php 与 data/admin/redis.php 的写入权限', '-1');
            exit;
        }
        $oldOpt = redis_opt_config_read(true);

        $redisHost = trim(stripslashes((string)($_POST['redishost'] ?? '')));
        if ($redisHost === '') {
            $redisHost = '127.0.0.1';
        }
        if (strlen($redisHost) > 128 || !preg_match('/^[A-Za-z0-9_.\-:\[\]]+$/', $redisHost)) {
            ShowMsg('Redis 主机地址格式不正确', '-1');
            exit;
        }
        $redisPort = admin_redis_int('redisport', 6379, 1, 65535);
        $redisPsw = stripslashes((string)($_POST['redispsw'] ?? ''));
        $redisPsw = str_replace(array("\r", "\n"), '', $redisPsw);
        if (strlen($redisPsw) > 256) {
            $redisPsw = substr($redisPsw, 0, 256);
        }

        $newOpt = $oldOpt;
        $newOpt['opt_enabled'] = !empty($_POST['opt_enabled']) ? 'on' : 'off';
        $newOpt['connect_timeout_ms'] = (string)admin_redis_int('connect_timeout_ms', 300, 50, 5000);
        $newOpt['read_timeout_ms'] = (string)admin_redis_int('read_timeout_ms', 500, 50, 5000);
        $newOpt['persistent'] = !empty($_POST['persistent']) ? 'on' : 'off';

        $newOpt['meili_cache_enabled'] = !empty($_POST['meili_cache_enabled']) ? 'on' : 'off';
        $meiliMode = (string)($_POST['meili_cache_mode'] ?? 'full');
        if (!in_array($meiliMode, array('off', 'ids', 'full'), true)) {
            $meiliMode = 'full';
        }
        $newOpt['meili_cache_mode'] = $meiliMode;
        $postedChannels = isset($_POST['meili_cache_channels']) && is_array($_POST['meili_cache_channels']) ? $_POST['meili_cache_channels'] : array();
        $cleanChannels = array();
        foreach ($postedChannels as $ch) {
            $ch = preg_replace('/[^a-z0-9_]/', '', strtolower((string)$ch));
            if ($ch !== '' && !in_array($ch, $cleanChannels, true)) {
                $cleanChannels[] = $ch;
            }
        }
        $newOpt['meili_cache_channels'] = implode(',', $cleanChannels);
        $newOpt['meili_cache_max_bytes'] = (string)admin_redis_int('meili_cache_max_bytes', 131072, 1024, 2097152);

        $newOpt['list_cache_enabled'] = !empty($_POST['list_cache_enabled']) ? 'on' : 'off';
        $newOpt['count_cache_enabled'] = !empty($_POST['count_cache_enabled']) ? 'on' : 'off';

        $newOpt['queue_enabled'] = !empty($_POST['queue_enabled']) ? 'on' : 'off';
        $newOpt['circuit_shared'] = !empty($_POST['circuit_shared']) ? 'on' : 'off';
        $newOpt['rate_limit_enabled'] = !empty($_POST['rate_limit_enabled']) ? 'on' : 'off';
        $newOpt['rate_limit_max'] = (string)admin_redis_int('rate_limit_max', 120, 1, 100000);
        $newOpt['rate_limit_window'] = (string)admin_redis_int('rate_limit_window', 60, 1, 3600);
        $newOpt['lock_enabled'] = !empty($_POST['lock_enabled']) ? 'on' : 'off';

        $cacheUpdates = array(
            'cfg_redishost' => $redisHost,
            'cfg_redisport' => (string)$redisPort,
            'cfg_redispsw' => $redisPsw,
        );

        if (!redis_opt_config_save($newOpt)) {
            ShowMsg('保存 Redis 优化设置失败，请检查 data/admin 目录写入权限', '-1');
            exit;
        }
        if (!redis_cache_config_save($cacheUpdates)) {
            ShowMsg('保存缓存配置失败，请检查 data/config.cache.inc.php 写入权限', '-1');
            exit;
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        ShowMsg('Redis 设置已保存，缓存前缀与过期时间已统一由网站设置-性能效率维护（基准 TTL + 分层规则）', 'admin_redis.php?tab=settings');
        exit;
    }

    if ($action === 'test_connection') {
        $res = sea_redis_test($redisError);
        if (!$res['ok']) {
            ShowMsg('连接失败：' . $res['error'], '-1');
            exit;
        }
        $versionText = $res['version'] !== '' ? '，版本 ' . $res['version'] : '';
        ShowMsg('连接成功' . $versionText . '，耗时 ' . intval($res['elapsed_ms']) . ' ms', 'admin_redis.php?tab=settings');
        exit;
    }

    if ($action === 'clear_cache') {
        $res = sea_redis_test($redisError);
        if (!$res['ok']) {
            ShowMsg('清理失败：' . $redisError, '-1');
            exit;
        }
        $prefix = redis_cache_prefix();
        $patterns = array($prefix . '*');
        // 兼容清理旧版独立优化键前缀
        $legacyOptRaw = is_file($optCfgFile) ? @file_get_contents($optCfgFile) : '';
        $legacyOpt = is_string($legacyOptRaw) ? redis_parse_php_vars($legacyOptRaw) : array();
        $legacyPrefix = isset($legacyOpt['redis_key_prefix']) ? trim((string)$legacyOpt['redis_key_prefix']) : '';
        if ($legacyPrefix !== '') {
            $legacyPrefix = rtrim($legacyPrefix, ':') . ':';
            if ($legacyPrefix !== $prefix) {
                foreach (array('meili:ids:*', 'meili:rows:*', 'meili:news_ids:*', 'index:*', 'list:*', 'detail:*', 'play:*', 'news:*', 'topic:*', 'ver:*', 'lock:*', 'rl:*', 'meili:circuit', 'meili:queue') as $legacyPattern) {
                    $patterns[] = $legacyPrefix . $legacyPattern;
                }
            }
        }
        // 兼容清理旧版无冒号页面缓存键
        $mark = isset($GLOBALS['cfg_cachemark']) ? (string)$GLOBALS['cfg_cachemark'] : redis_cache_setting('cfg_cachemark', '');
        $mark = preg_replace('/[^a-zA-Z0-9_.\-]/', '', $mark);
        if ($mark !== '') {
            $patterns[] = $mark . '*';
        }
        $deleted = 0;
        foreach ($patterns as $pattern) {
            $deleted += sea_redis_delete_pattern($pattern, 20000);
        }
        ShowMsg('已清理 ' . intval($deleted) . ' 个缓存键（按前缀 SCAN 删除，未执行 FLUSHDB）', 'admin_redis.php?tab=settings');
        exit;
    }
}

$cacheCfg = redis_cache_config_read(true);
$optCfg = redis_opt_config_read(true);
$cacheMasterEnabled = isset($cacheCfg['cfg_iscache']) && (string)$cacheCfg['cfg_iscache'] === '1';
$cacheType = isset($cacheCfg['cfg_cachetype']) && $cacheCfg['cfg_cachetype'] === 'redis' ? 'redis' : 'file';
$optEnabled = isset($optCfg['opt_enabled']) ? $optCfg['opt_enabled'] === 'on' : true;
$cacheTimeMinutes = isset($cacheCfg['cfg_cachetime']) ? intval($cacheCfg['cfg_cachetime']) : 5;
if ($cacheTimeMinutes < 1 || $cacheTimeMinutes > 1440) {
    $cacheTimeMinutes = 5;
}
$cacheMarkValue = isset($cacheCfg['cfg_cachemark']) ? (string)$cacheCfg['cfg_cachemark'] : '';
$cacheMarkValue = preg_replace('/[^a-zA-Z0-9_.\-]/', '', $cacheMarkValue);
if ($cacheMarkValue === '') {
    $cacheMarkValue = 'seacms';
}
$tierTtl = array(
    'meta' => function_exists('sea_cache_tier_ttl') ? sea_cache_tier_ttl('meta', $cacheTimeMinutes) : min($cacheTimeMinutes * 240, 3600),
    'page' => function_exists('sea_cache_tier_ttl') ? sea_cache_tier_ttl('page', $cacheTimeMinutes) : $cacheTimeMinutes * 60,
    'count' => function_exists('sea_cache_tier_ttl') ? sea_cache_tier_ttl('count', $cacheTimeMinutes) : min($cacheTimeMinutes * 120, 1800),
    'search' => function_exists('sea_cache_tier_ttl') ? sea_cache_tier_ttl('search', $cacheTimeMinutes) : max(30, min($cacheTimeMinutes * 60, 60)),
);

$redisTest = sea_redis_test($redisError);
$redisOnline = $redisTest['ok'];
$redisInfo = array();
$redisDashboard = array(
    'online' => $redisOnline,
    'error' => $redisError,
    'elapsed_ms' => intval($redisTest['elapsed_ms']),
    'version' => (string)$redisTest['version'],
    'uptime_seconds' => 0,
    'used_memory' => 0,
    'used_memory_human' => '',
    'maxmemory' => 0,
    'maxmemory_policy' => '',
    'connected_clients' => 0,
    'blocked_clients' => 0,
    'hits' => 0,
    'misses' => 0,
    'hit_rate' => 0,
    'ops_per_sec' => 0,
    'evicted_keys' => 0,
    'expired_keys' => 0,
    'total_commands' => 0,
    'keys' => 0,
);
$keyspace = array();
if ($redisOnline) {
    $info = sea_redis_info();
    if (is_array($info)) {
        $redisInfo = $info;
        $redisDashboard['version'] = isset($info['redis_version']) ? (string)$info['redis_version'] : $redisDashboard['version'];
        $redisDashboard['uptime_seconds'] = intval($info['uptime_in_seconds'] ?? 0);
        $redisDashboard['used_memory'] = intval($info['used_memory'] ?? 0);
        $redisDashboard['used_memory_human'] = (string)($info['used_memory_human'] ?? admin_redis_format_bytes($redisDashboard['used_memory']));
        $redisDashboard['maxmemory'] = intval($info['maxmemory'] ?? 0);
        $redisDashboard['maxmemory_policy'] = (string)($info['maxmemory_policy'] ?? '');
        $redisDashboard['connected_clients'] = intval($info['connected_clients'] ?? 0);
        $redisDashboard['blocked_clients'] = intval($info['blocked_clients'] ?? 0);
        $redisDashboard['hits'] = intval($info['keyspace_hits'] ?? 0);
        $redisDashboard['misses'] = intval($info['keyspace_misses'] ?? 0);
        $totalLookups = $redisDashboard['hits'] + $redisDashboard['misses'];
        $redisDashboard['hit_rate'] = $totalLookups > 0 ? round($redisDashboard['hits'] * 100 / $totalLookups, 1) : 0;
        $redisDashboard['ops_per_sec'] = intval($info['instantaneous_ops_per_sec'] ?? 0);
        $redisDashboard['evicted_keys'] = intval($info['evicted_keys'] ?? 0);
        $redisDashboard['expired_keys'] = intval($info['expired_keys'] ?? 0);
        $redisDashboard['total_commands'] = intval($info['total_commands_processed'] ?? 0);
        foreach ($info as $infoKey => $infoValue) {
            if (preg_match('/^db\d+$/', (string)$infoKey)) {
                $parsed = array();
                parse_str(str_replace(',', '&', (string)$infoValue), $parsed);
                $dbKeys = intval($parsed['keys'] ?? 0);
                $keyspace[] = array(
                    'db' => (string)$infoKey,
                    'keys' => $dbKeys,
                    'expires' => intval($parsed['expires'] ?? 0),
                    'avg_ttl' => intval($parsed['avg_ttl'] ?? 0),
                );
                $redisDashboard['keys'] += $dbKeys;
            }
        }
    }
}

$redisActive = $cacheMasterEnabled && $cacheType === 'redis' && $optEnabled && $redisOnline;
$feature = function ($key) use ($optCfg) {
    return isset($optCfg[$key]) && $optCfg[$key] === 'on';
};
$features = array(
    'meili' => array('configured' => $feature('meili_cache_enabled'), 'active' => $redisActive && $feature('meili_cache_enabled')),
    'list' => array('configured' => $feature('list_cache_enabled'), 'active' => $redisActive && $feature('list_cache_enabled')),
    'count' => array('configured' => $feature('count_cache_enabled'), 'active' => $redisActive && $feature('count_cache_enabled')),
    'lock' => array('configured' => $feature('lock_enabled'), 'active' => $redisActive && $feature('lock_enabled')),
    'circuit' => array('configured' => $feature('circuit_shared'), 'active' => $redisActive && $feature('circuit_shared')),
    'rate' => array('configured' => $feature('rate_limit_enabled'), 'active' => $redisActive && $feature('rate_limit_enabled')),
    'queue' => array('configured' => $feature('queue_enabled'), 'active' => $redisActive && $feature('queue_enabled')),
);

$redisKeyStats = array();
if ($redisOnline) {
    $prefix = redis_opt_key_prefix();
    $keyPatterns = array(
        'Meili ID 缓存' => $prefix . 'meili:ids:*',
        'Meili 完整结果缓存' => $prefix . 'meili:rows:*',
        'Meili 新闻检索缓存' => $prefix . 'meili:news_ids:*',
        '视频列表 / 计数缓存' => $prefix . 'list:*',
        '视频内容页缓存' => $prefix . 'detail:video:*',
        '播放页缓存' => $prefix . 'play:video:*',
        '新闻列表 / 详情缓存' => $prefix . 'news:*',
        '新闻内容页缓存' => $prefix . 'news:content:*',
        '网站首页缓存' => $prefix . 'index:*',
        '专题内容页缓存' => $prefix . 'topic:content:*',
        '专题列表页缓存' => $prefix . 'topic:index:*',
        '版本号' => $prefix . 'ver:*',
        '限流计数' => $prefix . 'rl:*',
        '分布式锁' => $prefix . 'lock:*',
        '共享熔断' => $prefix . 'meili:circuit',
        '队列通知' => $prefix . 'meili:queue',
    );
    $mark = isset($cacheCfg['cfg_cachemark']) ? (string)$cacheCfg['cfg_cachemark'] : '';
    if ($mark !== '') {
        $keyPatterns['页面缓存（缓存前缀）'] = $mark . '*';
    }
    foreach ($keyPatterns as $label => $pattern) {
        $keys = sea_redis_scan_keys($pattern, 2001);
        $count = count($keys);
        $redisKeyStats[] = array(
            'label' => $label,
            'pattern' => $pattern,
            'count' => $count > 2000 ? 2000 : $count,
            'capped' => $count > 2000,
        );
    }
}

$versions = array();
if ($redisOnline) {
    $prefix = redis_opt_key_prefix();
    foreach (array('videos', 'news', 'topics', 'credits', 'danmaku', 'comments') as $scope) {
        $rawVersion = sea_redis_get($prefix . 'ver:' . $scope);
        $versions[$scope] = ($rawVersion === false || $rawVersion === null || $rawVersion === '') ? '1' : (string)$rawVersion;
    }
}

$circuit = array('fail' => 0, 'open_until' => 0, 'last_error' => '', 'updated' => 0);
$circuitOpen = false;
if (function_exists('meili_circuit_read')) {
    $circuit = meili_circuit_read();
    $circuitOpen = function_exists('meili_circuit_is_open') ? meili_circuit_is_open() : (intval($circuit['open_until'] ?? 0) > time());
}
$queuePending = null;
if (function_exists('meili_queue_count')) {
    try {
        $queuePending = intval(meili_queue_count());
    } catch (Throwable $e) {
        $queuePending = null;
    }
}
$queueNotifyLength = 0;
if ($redisOnline) {
    $queueNotifyLength = sea_redis_llen(redis_opt_key_prefix() . 'meili:queue');
}

$enabledChannels = array();
$channelRaw = isset($optCfg['meili_cache_channels']) ? (string)$optCfg['meili_cache_channels'] : '';
foreach (explode(',', $channelRaw) as $ch) {
    $ch = trim($ch);
    if ($ch !== '') {
        $enabledChannels[$ch] = true;
    }
}

include(sea_ADMIN . '/templets/admin_redis.htm');
?>

<?php
/**
 * Redis 统一封装：配置读写、连接复用、容错降级、缓存辅助、限流与分布式锁。
 * 所有函数均保证 Redis 不可用时安全返回，不抛出未捕获异常。
 */
if (!defined('sea_INC')) {
    define('sea_INC', __DIR__);
}
if (!defined('sea_ROOT')) {
    define('sea_ROOT', dirname(__DIR__));
}
if (!defined('sea_DATA')) {
    define('sea_DATA', sea_ROOT . '/data');
}
require_once __DIR__ . '/cache/ttl.php';

function redis_opt_defaults()
{
    return array(
        'opt_enabled' => 'on',
        'connect_timeout_ms' => '300',
        'read_timeout_ms' => '500',
        'persistent' => 'off',
        'meili_cache_enabled' => 'on',
        'meili_cache_mode' => 'full',
        'meili_cache_channels' => 'site_index,video_search,filter,video_list,mobile,tv,news_search,news_list',
        'meili_cache_max_bytes' => '131072',
        'list_cache_enabled' => 'on',
        'count_cache_enabled' => 'on',
        'queue_enabled' => 'off',
        'circuit_shared' => 'off',
        'rate_limit_enabled' => 'off',
        'rate_limit_max' => '120',
        'rate_limit_window' => '60',
        'lock_enabled' => 'on',
    );
}

function redis_opt_config_file()
{
    return sea_DATA . '/admin/redis.php';
}

function redis_parse_php_vars($content)
{
    $vars = array();
    if (!is_string($content) || $content === '') {
        return $vars;
    }
    if (preg_match_all('/\$([A-Za-z_][A-Za-z0-9_]*)\s*=\s*([^;]*);/', $content, $m, PREG_SET_ORDER)) {
        foreach ($m as $item) {
            $raw = trim($item[2]);
            if ($raw !== '' && $raw[0] === '\'' && substr($raw, -1) === '\'') {
                $vars[$item[1]] = stripcslashes(substr($raw, 1, -1));
            } elseif ($raw !== '' && $raw[0] === '"' && substr($raw, -1) === '"') {
                $vars[$item[1]] = stripcslashes(substr($raw, 1, -1));
            } else {
                $vars[$item[1]] = $raw;
            }
        }
    }
    return $vars;
}

function redis_opt_config_read($refresh = false)
{
    static $cfg = null;
    if ($cfg !== null && !$refresh) {
        return $cfg;
    }
    $cfg = redis_opt_defaults();
    $file = redis_opt_config_file();
    if (is_file($file)) {
        $loaded = redis_parse_php_vars(@file_get_contents($file));
        foreach (array_keys($cfg) as $key) {
            $var = 'redis_' . $key;
            if (isset($loaded[$var]) && is_scalar($loaded[$var])) {
                $cfg[$key] = (string)$loaded[$var];
            }
        }
    }
    return $cfg;
}

function redis_opt_config_save(array $cfg)
{
    $cfg = array_merge(redis_opt_defaults(), $cfg);
    $file = redis_opt_config_file();
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $content = "<?php exit; ?>\n";
    foreach ($cfg as $key => $value) {
        $content .= '$redis_' . $key . ' = ' . var_export((string)$value, true) . ";\n";
    }
    $content .= "?>\n";
    $tmp = $file . '.tmp.' . getmypid();
    if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
        return false;
    }
    @chmod($tmp, 0644);
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    clearstatcache(true, $file);
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($file, true);
    }
    redis_opt_config_read(true);
    return true;
}

/**
 * 读取 data/config.cache.inc.php 中的全部 cfg_* 变量。
 */
function redis_cache_config_read($refresh = false)
{
    static $vars = null;
    if ($vars !== null && !$refresh) {
        return $vars;
    }
    $vars = array();
    $file = sea_DATA . '/config.cache.inc.php';
    if (is_file($file)) {
        $loaded = (static function ($f) {
            include $f;
            return get_defined_vars();
        })($file);
        foreach ($loaded as $key => $value) {
            if ($key !== 'f' && strpos($key, 'cfg_') === 0) {
                $vars[$key] = $value;
            }
        }
    }
    return $vars;
}

/**
 * 更新 data/config.cache.inc.php 中指定的 cfg_* 变量，保留其它全部配置项。
 */
function redis_cache_config_save(array $updates)
{
    $vars = redis_cache_config_read(true);
    foreach ($updates as $key => $value) {
        if (preg_match('/^cfg_[a-zA-Z0-9_]+$/', (string)$key)) {
            $vars[$key] = is_scalar($value) ? (string)$value : $value;
        }
    }
    $file = sea_DATA . '/config.cache.inc.php';
    $content = "<?php\n";
    foreach ($vars as $key => $value) {
        $content .= '$' . $key . ' = ' . var_export($value, true) . ";\n";
    }
    $content .= "?>\n";
    $tmp = $file . '.tmp.' . getmypid();
    if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
        return false;
    }
    @chmod($tmp, 0644);
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    clearstatcache(true, $file);
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($file, true);
    }
    redis_cache_config_read(true);
    return true;
}

function redis_cache_setting($key, $default = '')
{
    if (isset($GLOBALS[$key]) && $GLOBALS[$key] !== null && $GLOBALS[$key] !== '') {
        return (string)$GLOBALS[$key];
    }
    $vars = redis_cache_config_read();
    if (isset($vars[$key]) && $vars[$key] !== '') {
        return (string)$vars[$key];
    }
    return (string)$default;
}

function redis_cache_master_enabled()
{
    return redis_cache_setting('cfg_iscache', '0') === '1' && redis_cache_setting('cfg_cachetype', 'file') === 'redis';
}

function redis_opt_active($featureKey = null)
{
    $cfg = redis_opt_config_read();
    if ((isset($cfg['opt_enabled']) ? $cfg['opt_enabled'] : 'on') !== 'on') {
        return false;
    }
    if ($featureKey !== null && (isset($cfg[$featureKey]) ? $cfg[$featureKey] : 'on') !== 'on') {
        return false;
    }
    // 基础设施功能（锁/限流/共享熔断/队列）不要求站点主缓存切换为 Redis；缓存类功能则必须。
    $infraFeatures = array('lock_enabled', 'rate_limit_enabled', 'circuit_shared', 'queue_enabled');
    if ($featureKey === null || !in_array($featureKey, $infraFeatures, true)) {
        if (!redis_cache_master_enabled()) {
            return false;
        }
    }
    return sea_redis_client() !== null;
}

function &sea_redis_state()
{
    static $state = array('client' => null, 'failed' => false, 'last_error' => '');
    return $state;
}

function sea_redis_mark_failed($error = '')
{
    $state = &sea_redis_state();
    $state['failed'] = true;
    if ($error !== '') {
        $state['last_error'] = (string)$error;
    }
}

function sea_redis_reset()
{
    $state = &sea_redis_state();
    $state['client'] = null;
    $state['failed'] = false;
    $state['last_error'] = '';
}

function sea_redis_client($fresh = false, $ignoreAdminGuard = false)
{
    if (!$ignoreAdminGuard && defined('sea_ADMIN_NO_REDIS') && sea_ADMIN_NO_REDIS) {
        return null;
    }
    $state = &sea_redis_state();
    if ($fresh) {
        $state['client'] = null;
        $state['failed'] = false;
        $state['last_error'] = '';
    }
    if ($state['failed']) {
        return null;
    }
    if ($state['client'] instanceof Redis) {
        return $state['client'];
    }
    if (!class_exists('Redis')) {
        sea_redis_mark_failed('phpredis extension not loaded');
        return null;
    }
    $opt = redis_opt_config_read();
    $host = redis_cache_setting('cfg_redishost', '127.0.0.1');
    if ($host === '') {
        $host = '127.0.0.1';
    }
    $port = intval(redis_cache_setting('cfg_redisport', '6379'));
    if ($port <= 0 || $port > 65535) {
        $port = 6379;
    }
    $psw = redis_cache_setting('cfg_redispsw', '');
    $timeout = max(0.05, min(5.0, intval($opt['connect_timeout_ms']) / 1000));
    $readTimeout = max(0.05, min(5.0, intval($opt['read_timeout_ms']) / 1000));
    try {
        $redis = new Redis();
        $persistent = (isset($opt['persistent']) ? $opt['persistent'] : 'off') === 'on';
        $connected = $persistent ? @$redis->pconnect($host, $port, $timeout) : @$redis->connect($host, $port, $timeout);
        if (!$connected) {
            sea_redis_mark_failed('connect failed');
            return null;
        }
        if ($psw !== '') {
            $auth = @$redis->auth($psw);
            if (!$auth) {
                sea_redis_mark_failed('auth failed');
                return null;
            }
        }
        if (defined('Redis::OPT_READ_TIMEOUT')) {
            @$redis->setOption(Redis::OPT_READ_TIMEOUT, $readTimeout);
        }
        $state['client'] = $redis;
        return $redis;
    } catch (Throwable $e) {
        sea_redis_mark_failed($e->getMessage());
        return null;
    }
}

function sea_redis_get($key)
{
    $redis = sea_redis_client();
    if (!$redis) {
        return false;
    }
    try {
        return @$redis->get($key);
    } catch (Throwable $e) {
        sea_redis_mark_failed($e->getMessage());
        return false;
    }
}

function sea_redis_set($key, $value, $ttl = 0)
{
    $redis = sea_redis_client();
    if (!$redis) {
        return false;
    }
    try {
        $ttl = intval($ttl);
        if ($ttl > 0) {
            return (bool)@$redis->setex($key, $ttl, $value);
        }
        return (bool)@$redis->set($key, $value);
    } catch (Throwable $e) {
        sea_redis_mark_failed($e->getMessage());
        return false;
    }
}

function sea_redis_set_nx($key, $value, $ttl)
{
    $redis = sea_redis_client();
    if (!$redis) {
        return false;
    }
    try {
        $ttl = max(1, intval($ttl));
        $res = @$redis->rawCommand('SET', $key, $value, 'NX', 'EX', $ttl);
        return $res !== false && $res !== null;
    } catch (Throwable $e) {
        sea_redis_mark_failed($e->getMessage());
        return false;
    }
}

function sea_redis_delete($key)
{
    $redis = sea_redis_client();
    if (!$redis) {
        return false;
    }
    try {
        return @$redis->del($key);
    } catch (Throwable $e) {
        sea_redis_mark_failed($e->getMessage());
        return false;
    }
}

function sea_redis_exists($key)
{
    $redis = sea_redis_client();
    if (!$redis) {
        return false;
    }
    try {
        return (bool)@$redis->exists($key);
    } catch (Throwable $e) {
        sea_redis_mark_failed($e->getMessage());
        return false;
    }
}

function sea_redis_ttl($key)
{
    $redis = sea_redis_client();
    if (!$redis) {
        return -2;
    }
    try {
        return intval(@$redis->ttl($key));
    } catch (Throwable $e) {
        sea_redis_mark_failed($e->getMessage());
        return -2;
    }
}

function sea_redis_expire($key, $ttl)
{
    $redis = sea_redis_client();
    if (!$redis) {
        return false;
    }
    try {
        return (bool)@$redis->expire($key, max(1, intval($ttl)));
    } catch (Throwable $e) {
        sea_redis_mark_failed($e->getMessage());
        return false;
    }
}

function sea_redis_incr($key)
{
    $redis = sea_redis_client();
    if (!$redis) {
        return false;
    }
    try {
        return @$redis->incr($key);
    } catch (Throwable $e) {
        sea_redis_mark_failed($e->getMessage());
        return false;
    }
}

function sea_redis_rpush($key, $value)
{
    $redis = sea_redis_client();
    if (!$redis) {
        return false;
    }
    try {
        return @$redis->rPush($key, $value);
    } catch (Throwable $e) {
        sea_redis_mark_failed($e->getMessage());
        return false;
    }
}

function sea_redis_lpop($key)
{
    $redis = sea_redis_client();
    if (!$redis) {
        return false;
    }
    try {
        return @$redis->lPop($key);
    } catch (Throwable $e) {
        sea_redis_mark_failed($e->getMessage());
        return false;
    }
}

function sea_redis_llen($key)
{
    $redis = sea_redis_client();
    if (!$redis) {
        return 0;
    }
    try {
        return intval(@$redis->lLen($key));
    } catch (Throwable $e) {
        sea_redis_mark_failed($e->getMessage());
        return 0;
    }
}

function sea_redis_ltrim($key, $start, $end)
{
    $redis = sea_redis_client();
    if (!$redis) {
        return false;
    }
    try {
        return (bool)@$redis->lTrim($key, intval($start), intval($end));
    } catch (Throwable $e) {
        sea_redis_mark_failed($e->getMessage());
        return false;
    }
}

function sea_redis_info($section = null)
{
    $redis = sea_redis_client();
    if (!$redis) {
        return false;
    }
    try {
        $info = $section !== null ? @$redis->info($section) : @$redis->info();
        return is_array($info) ? $info : false;
    } catch (Throwable $e) {
        sea_redis_mark_failed($e->getMessage());
        return false;
    }
}

function sea_redis_test(&$error = '')
{
    $error = '';
    $start = microtime(true);
    sea_redis_reset();
    $redis = sea_redis_client(true);
    if (!$redis) {
        $state = &sea_redis_state();
        $error = $state['last_error'] !== '' ? $state['last_error'] : '无法连接 Redis';
        return array('ok' => false, 'error' => $error, 'elapsed_ms' => intval(round((microtime(true) - $start) * 1000)), 'version' => '');
    }
    try {
        $pong = @$redis->ping();
        $ok = ($pong === true || $pong === '+PONG' || $pong === 'PONG');
        if (!$ok) {
            $error = 'PING 失败';
            return array('ok' => false, 'error' => $error, 'elapsed_ms' => intval(round((microtime(true) - $start) * 1000)), 'version' => '');
        }
        $info = @$redis->info('server');
        $version = is_array($info) && isset($info['redis_version']) ? (string)$info['redis_version'] : '';
        return array('ok' => true, 'error' => '', 'elapsed_ms' => intval(round((microtime(true) - $start) * 1000)), 'version' => $version);
    } catch (Throwable $e) {
        $error = $e->getMessage();
        return array('ok' => false, 'error' => $error, 'elapsed_ms' => intval(round((microtime(true) - $start) * 1000)), 'version' => '');
    }
}

function sea_redis_scan_keys($pattern, $limit = 1000)
{
    $redis = sea_redis_client();
    if (!$redis) {
        return array();
    }
    $keys = array();
    try {
        $iterator = null;
        $limit = max(1, min(100000, intval($limit)));
        while (count($keys) < $limit) {
            $batch = @$redis->scan($iterator, $pattern, 200);
            if ($batch === false) {
                break;
            }
            if (!empty($batch)) {
                foreach ($batch as $key) {
                    $keys[] = (string)$key;
                    if (count($keys) >= $limit) {
                        break;
                    }
                }
            }
            if ($iterator === 0 || $iterator === null || $iterator === false) {
                break;
            }
        }
    } catch (Throwable $e) {
        sea_redis_mark_failed($e->getMessage());
    }
    return $keys;
}

function sea_redis_delete_pattern($pattern, $limit = 10000)
{
    $keys = sea_redis_scan_keys($pattern, $limit);
    if (!$keys) {
        return 0;
    }
    $redis = sea_redis_client();
    if (!$redis) {
        return 0;
    }
    $deleted = 0;
    try {
        foreach (array_chunk($keys, 200) as $chunk) {
            $n = @$redis->del($chunk);
            $deleted += intval($n);
        }
    } catch (Throwable $e) {
        sea_redis_mark_failed($e->getMessage());
    }
    return $deleted;
}

/**
 * 统一缓存前缀：所有 Redis 缓存（传统 CMS 缓存 + 优化缓存）均使用后台缓存标识 cfg_cachemark。
 */
function redis_cache_prefix()
{
    $mark = trim((string)redis_cache_setting('cfg_cachemark', ''));
    $mark = preg_replace('/[^a-zA-Z0-9_.\-]/', '', $mark);
    if ($mark === '') {
        $mark = 'seacms';
    }
    return rtrim($mark, ':') . ':';
}

function redis_opt_key_prefix()
{
    return redis_cache_prefix();
}

function redis_opt_cache_get($key, &$found = null)
{
    $found = false;
    if (!redis_opt_active()) {
        return null;
    }
    $raw = sea_redis_get(redis_opt_key_prefix() . $key);
    if (!is_string($raw) || $raw === '') {
        return null;
    }
    $data = @unserialize($raw);
    if (!is_array($data) || !array_key_exists('v', $data)) {
        return null;
    }
    $found = true;
    return $data['v'];
}

function redis_opt_cache_set($key, $value, $ttl)
{
    if (!redis_opt_active()) {
        return false;
    }
    $ttl = max(1, intval($ttl));
    $jitter = mt_rand(0, max(1, intval($ttl / 10)));
    $raw = serialize(array('v' => $value));
    return sea_redis_set(redis_opt_key_prefix() . $key, $raw, $ttl + $jitter);
}

function redis_opt_version($scope = 'videos')
{
    if (!redis_opt_active()) {
        return '1';
    }
    $key = redis_opt_key_prefix() . 'ver:' . preg_replace('/[^a-zA-Z0-9_]/', '', (string)$scope);
    $value = sea_redis_get($key);
    if ($value === false || $value === null || $value === '') {
        sea_redis_set($key, '1', 0);
        return '1';
    }
    return (string)$value;
}

function redis_opt_bump_version($scope = 'videos')
{
    if (!redis_opt_active()) {
        return false;
    }
    $key = redis_opt_key_prefix() . 'ver:' . preg_replace('/[^a-zA-Z0-9_]/', '', (string)$scope);
    return sea_redis_incr($key) !== false;
}

/**
 * 后台编辑内容后主动递增版本号：后台默认禁用 Redis 缓存读取，这里仅做版本号自增以失效前台页面缓存。
 */
function redis_opt_bump_version_admin($scope = 'videos')
{
    if (!redis_cache_master_enabled()) {
        return false;
    }
    $cfg = redis_opt_config_read();
    if ((isset($cfg['opt_enabled']) ? $cfg['opt_enabled'] : 'on') !== 'on') {
        return false;
    }
    $redis = sea_redis_client(false, true);
    if (!$redis) {
        return false;
    }
    $key = redis_opt_key_prefix() . 'ver:' . preg_replace('/[^a-zA-Z0-9_]/', '', (string)$scope);
    try {
        if (!@$redis->exists($key)) {
            @$redis->set($key, '1');
        }
        return @$redis->incr($key) !== false;
    } catch (Throwable $e) {
        sea_redis_mark_failed($e->getMessage());
        return false;
    }
}

/**
 * 按当前上下文选择可用方式递增版本号（后台走 admin 通道，前台走常规通道）。
 */
function redis_opt_bump_version_any($scope = 'videos')
{
    if (defined('sea_ADMIN_NO_REDIS') && sea_ADMIN_NO_REDIS) {
        return redis_opt_bump_version_admin($scope);
    }
    return redis_opt_bump_version($scope);
}

/**
 * 读取后台缓存过期时间基准（分钟），默认/非法值回退 5 分钟。
 */
function redis_opt_cache_minutes()
{
    $minutes = intval(redis_cache_setting('cfg_cachetime', '5'));
    if ($minutes < 1 || $minutes > 1440) {
        $minutes = 5;
    }
    return $minutes;
}

/**
 * 分层缓存 TTL（秒），统一由后台 cfg_cachetime 基准换算。
 */
function redis_opt_tier_ttl($tier)
{
    if (function_exists('sea_cache_tier_ttl')) {
        return sea_cache_tier_ttl($tier, redis_opt_cache_minutes());
    }
    $base = redis_opt_cache_minutes() * 60;
    if ($tier === 'meta') {
        return min($base * 4, 3600);
    }
    if ($tier === 'count') {
        return min($base * 2, 1800);
    }
    if ($tier === 'search') {
        return max(30, min($base, 60));
    }
    return $base;
}

function redis_opt_meta_ttl()
{
    return redis_opt_tier_ttl('meta');
}

function redis_opt_count_ttl()
{
    return redis_opt_tier_ttl('count');
}

function redis_opt_search_ttl()
{
    return redis_opt_tier_ttl('search');
}

/**
 * 页面层缓存 TTL（秒），等于后台基准。
 */
function redis_opt_cache_ttl()
{
    return redis_opt_tier_ttl('page');
}

function redis_opt_list_ttl()
{
    return redis_opt_cache_ttl();
}

/**
 * 前台内容页/播放页/专题页缓存开关：需启用列表缓存、当前为游客访问。
 * 登录用户与会员权限站直接走动态渲染，避免用户态串页。
 */
function redis_opt_guest_page_cache_allowed()
{
    if (!redis_opt_active('list_cache_enabled')) {
        return false;
    }
    if (!empty($_SESSION['sea_user_id'])) {
        return false;
    }
    return true;
}

function redis_opt_stampede_lock($key, $ttl = 5)
{
    if (!redis_opt_active()) {
        return true;
    }
    $name = 'stampede:' . md5((string)$key);
    $lockKey = redis_opt_key_prefix() . 'lock:' . $name;
    $token = bin2hex(random_bytes(8));
    if (sea_redis_set_nx($lockKey, $token, max(1, intval($ttl)))) {
        return $token;
    }
    if (sea_redis_client() === null) {
        return true;
    }
    return false;
}

function redis_opt_stampede_unlock($key, $token)
{
    if (!is_string($token) || $token === '') {
        return false;
    }
    return sea_redis_unlock('stampede:' . md5((string)$key), $token);
}

function sea_redis_rate_limit_hit($bucket, $limit = null, $window = null)
{
    if (!redis_opt_active('rate_limit_enabled')) {
        return true;
    }
    $opt = redis_opt_config_read();
    if ($limit === null) {
        $limit = max(1, intval(isset($opt['rate_limit_max']) ? $opt['rate_limit_max'] : 120));
    }
    if ($window === null) {
        $window = max(1, intval(isset($opt['rate_limit_window']) ? $opt['rate_limit_window'] : 60));
    }
    $slot = floor(time() / $window);
    $key = redis_opt_key_prefix() . 'rl:' . md5((string)$bucket) . ':' . $slot;
    $count = sea_redis_incr($key);
    if ($count === false) {
        return true;
    }
    if (intval($count) === 1) {
        sea_redis_expire($key, $window + 1);
    }
    return intval($count) <= intval($limit);
}

/**
 * 获取分布式锁。
 * 返回字符串 token 表示加锁成功；返回 false 表示锁被占用；返回 true 表示未启用/Redis 不可用，直接放行。
 */
function sea_redis_lock($name, $ttl = 60)
{
    if (!redis_opt_active('lock_enabled')) {
        return true;
    }
    $key = redis_opt_key_prefix() . 'lock:' . preg_replace('/[^a-zA-Z0-9_:.\-]/', '', (string)$name);
    $token = bin2hex(random_bytes(8));
    if (sea_redis_set_nx($key, $token, max(1, intval($ttl)))) {
        return $token;
    }
    if (sea_redis_client() === null) {
        return true;
    }
    return false;
}

function sea_redis_unlock($name, $token)
{
    if (!is_string($token) || $token === '') {
        return true;
    }
    $redis = sea_redis_client();
    if (!$redis) {
        return false;
    }
    $key = redis_opt_key_prefix() . 'lock:' . preg_replace('/[^a-zA-Z0-9_:.\-]/', '', (string)$name);
    try {
        $script = 'if redis.call("get", KEYS[1]) == ARGV[1] then return redis.call("del", KEYS[1]) else return 0 end';
        @$redis->eval($script, array($key, $token), 1);
        return true;
    } catch (Throwable $e) {
        sea_redis_mark_failed($e->getMessage());
        return false;
    }
}

<?php
/**
 * Meilisearch 搜索服务配置与慢查询日志基础函数
 *
 * 更新记录（2026-12-23）：
 * - meili_process_info()：新增 Windows 分支，改用 PowerShell 读取 Meilisearch 进程信息，POSIX 分支保持 ps 方式；
 * - meili_disk_info()：新增 Windows 分支，改用 disk_total_space()/disk_free_space()，不再依赖 df 命令。
 */

function meili_config_defaults()
{
    return array(
        'enabled' => 'off',
        'host' => 'http://127.0.0.1',
        'port' => '7700',
        'api_key' => '',
        'connect_timeout_ms' => '200',
        'request_timeout_ms' => '1000',
        'max_total_hits' => '500000',
        'auto_sync_mode' => 'off',
        'auto_sync_interval' => '10',
        'reindex_batch_size' => '2000',
        'channel_video_search' => 'on',
        'channel_filter' => 'on',
        'channel_video_list' => 'on',
        'channel_mobile' => 'on',
        'channel_tv' => 'on',
        'channel_admin_video' => 'on',
        'channel_admin_credits' => 'on',
        'channel_admin_dm' => 'on',
        'channel_admin_comment' => 'on',
        'channel_news_search' => 'on',
        'channel_news_list' => 'on',
        'channel_admin_news' => 'on',
        'channel_admin_member' => 'on',
        'channel_admin_cck' => 'on',
        'channel_admin_paylog' => 'on',
        'channel_admin_dist_user' => 'on',
        'channel_admin_dist_commission' => 'on',
        'channel_admin_dist_withdraw' => 'on',
        'circuit_fail_threshold' => '5',
        'circuit_cooldown_seconds' => '60',
        'slow_log_enabled' => 'on',
        'slow_log_threshold_ms' => '200',
        'slow_log_mode' => 'threshold',
        'slow_log_retention_days' => '7',
    );
}

function meili_data_dir()
{
    if (defined('sea_DATA')) {
        return rtrim((string)sea_DATA, '/\\');
    }
    return dirname(__DIR__) . '/data';
}

function meili_config_file()
{
    return meili_data_dir() . '/admin/meiliserach.php';
}

/**
 * 按配置文件新建一个独立的 MySQL 连接。
 */
function meili_new_db_link()
{
    $file = meili_data_dir() . '/common.inc.php';
    if (!is_file($file) || !function_exists('mysqli_connect')) {
        return null;
    }
    $cfg_dbhost = '127.0.0.1';
    $cfg_dbuser = '';
    $cfg_dbpwd = '';
    $cfg_dbname = '';
    $cfg_dbport = '3306';
    $cfg_dbprefix = 'sea_';
    include $file;
    if (empty($GLOBALS['cfg_dbprefix']) && !empty($cfg_dbprefix)) {
        $GLOBALS['cfg_dbprefix'] = $cfg_dbprefix;
    }
    mysqli_report(MYSQLI_REPORT_OFF);
    $conn = @mysqli_connect($cfg_dbhost, $cfg_dbuser, $cfg_dbpwd, $cfg_dbname, intval($cfg_dbport) ?: 3306);
    if (!$conn) {
        return null;
    }
    @mysqli_set_charset($conn, 'utf8mb4');
    // 保留非严格模式兼容旧版空字符串写入数值列；启用 ONLY_FULL_GROUP_BY 暴露非法分组查询
    @mysqli_query($conn, "SET sql_mode='ONLY_FULL_GROUP_BY,NO_ENGINE_SUBSTITUTION'");
    return $conn;
}

/**
 * 返回可用的 MySQL 读连接：优先复用 CMS 的 $dsql，其次复用外部注入的 mysqli，最后按配置文件连接。
 */
function meili_db_link()
{
    global $dsql;
    if (is_object($dsql) && isset($dsql->linkID) && $dsql->linkID) {
        return $dsql->linkID;
    }
    if (isset($GLOBALS['meili_mysqli']) && $GLOBALS['meili_mysqli'] instanceof mysqli) {
        return $GLOBALS['meili_mysqli'];
    }
    static $link = null;
    static $tried = false;
    if ($tried) {
        return $link;
    }
    $tried = true;
    $link = meili_new_db_link();
    return $link;
}

/**
 * 返回独立的 MySQL 写连接：不复用 CMS 的 $dsql，避免状态污染（字符集、sql_mode、事务）。
 */
function meili_write_db_link()
{
    static $link = null;
    static $tried = false;
    if ($tried) {
        return $link;
    }
    $tried = true;
    $link = meili_new_db_link();
    return $link;
}

function meili_write_db_query($sql)
{
    $link = meili_write_db_link();
    if (!$link) {
        return false;
    }
    try {
        return @mysqli_query($link, $sql);
    } catch (Throwable $error) {
        return false;
    }
}

function meili_db_query($sql)
{
    $link = meili_db_link();
    if (!$link) {
        return false;
    }
    try {
        return @mysqli_query($link, $sql);
    } catch (Throwable $error) {
        return false;
    }
}

function meili_db_fetch_all($sql)
{
    $rows = array();
    $res = meili_db_query($sql);
    if (!$res) {
        return $rows;
    }
    while ($row = mysqli_fetch_assoc($res)) {
        $rows[] = $row;
    }
    mysqli_free_result($res);
    return $rows;
}

function meili_unquote_php($raw)
{
    $raw = trim((string)$raw);
    if ($raw !== '' && $raw[0] === '\'' && substr($raw, -1) === '\'') {
        return str_replace(array('\\\\', '\\\''), array('\\', '\''), substr($raw, 1, -1));
    }
    if ($raw !== '' && $raw[0] === '"' && substr($raw, -1) === '"') {
        return stripcslashes(substr($raw, 1, -1));
    }
    return $raw;
}

function meili_config_read()
{
    $cfg = meili_config_defaults();
    $file = meili_config_file();
    if (is_file($file)) {
        $content = @file_get_contents($file);
        if (is_string($content) && $content !== '') {
            $vars = array();
            if (preg_match_all('/\$meili_([a-z0-9_]+)\s*=\s*(\'(?:\\\\.|[^\'\\\\])*\'|"(?:\\\\.|[^"\\\\])*"|[^;\r\n]+);/', $content, $m, PREG_SET_ORDER)) {
                foreach ($m as $item) {
                    $vars[$item[1]] = meili_unquote_php($item[2]);
                }
            }
            $hasAutoSyncMode = isset($vars['auto_sync_mode']);
            $hasPort = isset($vars['port']);
            foreach (array_keys($cfg) as $key) {
                if (isset($vars[$key]) && is_scalar($vars[$key])) {
                    $cfg[$key] = (string)$vars[$key];
                }
            }
            // 兼容旧配置：host 中带端口时拆分到 port
            if (!$hasPort && $vars) {
                $hostParts = @parse_url($cfg['host']);
                if (is_array($hostParts) && !empty($hostParts['host'])) {
                    if (isset($hostParts['port'])) {
                        $cfg['port'] = (string)intval($hostParts['port']);
                    } else {
                        $cfg['port'] = (isset($hostParts['scheme']) && strtolower((string)$hostParts['scheme']) === 'https') ? '443' : '80';
                    }
                    $scheme = !empty($hostParts['scheme']) ? strtolower((string)$hostParts['scheme']) : 'http';
                    $path = !empty($hostParts['path']) && $hostParts['path'] !== '/' ? rtrim((string)$hostParts['path'], '/') : '';
                    $cfg['host'] = $scheme . '://' . $hostParts['host'] . $path;
                }
            }
            if (!$hasAutoSyncMode) {
                if (isset($vars['auto_sync_enabled']) && (string)$vars['auto_sync_enabled'] === 'on') {
                    $cfg['auto_sync_mode'] = 'cms';
                } elseif (isset($vars['auto_sync_enabled']) && (string)$vars['auto_sync_enabled'] === 'off') {
                    $cfg['auto_sync_mode'] = 'off';
                }
            }
        }
    }
    return $cfg;
}

function meili_config_save(array $cfg)
{
    $cfg = array_merge(meili_config_defaults(), $cfg);
    $content = "<?php exit; ?>\n";
    foreach ($cfg as $key => $value) {
        $content .= '$meili_' . $key . ' = ' . var_export((string)$value, true) . ";\n";
    }
    $content .= "?>\n";
    return @file_put_contents(meili_config_file(), $content, LOCK_EX) !== false;
}

function meili_e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * 组合服务地址与端口，生成 Meilisearch API 基础 URL。
 */
function meili_base_url(array $cfg)
{
    $host = trim((string)(isset($cfg['host']) ? $cfg['host'] : ''));
    if ($host === '') {
        return '';
    }
    $port = isset($cfg['port']) ? intval($cfg['port']) : 7700;
    if ($port < 1 || $port > 65535) {
        $port = 7700;
    }
    $parts = @parse_url($host);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return rtrim($host, '/');
    }
    $url = strtolower((string)$parts['scheme']) . '://' . $parts['host'] . ':' . $port;
    if (!empty($parts['path']) && $parts['path'] !== '/') {
        $url .= rtrim((string)$parts['path'], '/');
    }
    return $url;
}

function meili_format_bytes($bytes)
{
    $bytes = max(0, intval($bytes));
    if ($bytes >= 1073741824) {
        return round($bytes / 1073741824, 2) . ' GB';
    }
    if ($bytes >= 1048576) {
        return round($bytes / 1048576, 2) . ' MB';
    }
    if ($bytes >= 1024) {
        return round($bytes / 1024, 1) . ' KB';
    }
    return $bytes . ' B';
}

function meili_table_prefix()
{
    $prefix = isset($GLOBALS['cfg_dbprefix']) ? (string)$GLOBALS['cfg_dbprefix'] : '';
    if ($prefix === '') {
        static $filePrefix = null;
        if ($filePrefix === null) {
            $filePrefix = 'sea_';
            $file = meili_data_dir() . '/common.inc.php';
            if (is_file($file)) {
                $cfg_dbprefix = '';
                include $file;
                if ($cfg_dbprefix !== '') {
                    $filePrefix = (string)$cfg_dbprefix;
                }
            }
        }
        $prefix = $filePrefix;
    }
    return preg_match('/^[a-zA-Z0-9_]+$/', $prefix) ? $prefix : 'sea_';
}

function meili_slowlog_table()
{
    return meili_table_prefix() . 'search_slow_log';
}

function meili_escape($value)
{
    $link = meili_db_link();
    if ($link) {
        try {
            return mysqli_real_escape_string($link, (string)$value);
        } catch (Throwable $error) {
            return addslashes((string)$value);
        }
    }
    return addslashes((string)$value);
}

function meili_table_exists($table)
{
    $safe = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$table);
    if ($safe === '') {
        return false;
    }
    $link = meili_db_link();
    if (!$link) {
        return false;
    }
    try {
        $safeEsc = mysqli_real_escape_string($link, $safe);
        $res = @mysqli_query($link, "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$safeEsc' LIMIT 1");
        if (!$res) {
            return false;
        }
        $row = mysqli_fetch_row($res);
        mysqli_free_result($res);
        return $row !== null;
    } catch (Throwable $error) {
        return false;
    }
}

/**
 * 按保留天数清理过期慢查询日志。
 */
function meili_slowlog_cleanup()
{
    $cfg = meili_config_read();
    $days = max(1, intval($cfg['slow_log_retention_days']));
    $table = meili_slowlog_table();
    if (!meili_table_exists($table)) {
        return 0;
    }
    $link = meili_write_db_link();
    if (!$link) {
        return 0;
    }
    $cutoff = time() - $days * 86400;
    $sql = "DELETE FROM `$table` WHERE created_at < $cutoff";
    if (!meili_write_db_query($sql)) {
        return 0;
    }
    return intval(mysqli_affected_rows($link));
}

/**
 * 记录一条慢查询日志；未开启记录或未达到模式条件时不写入。
 */
function meili_slowlog_record($channel, $keyword, $filterSummary, $engine, $processingMs, $totalMs, $resultCount, $isFallback = false, $isCircuitOpen = false)
{
    $cfg = meili_config_read();
    if ((isset($cfg['slow_log_enabled']) ? $cfg['slow_log_enabled'] : 'off') !== 'on') {
        return false;
    }
    $threshold = max(1, intval($cfg['slow_log_threshold_ms']));
    $processingMs = max(0, intval($processingMs));
    $totalMs = max(0, intval($totalMs));
    $mode = isset($cfg['slow_log_mode']) ? $cfg['slow_log_mode'] : 'threshold';
    if ($mode === 'fallback_only') {
        if (!$isFallback && !$isCircuitOpen) {
            return false;
        }
    } elseif ($mode === 'threshold') {
        if ($processingMs < $threshold && $totalMs < $threshold) {
            return false;
        }
    }
    $table = meili_slowlog_table();
    $channel = mb_substr((string)$channel, 0, 32, 'UTF-8');
    $keyword = mb_substr((string)$keyword, 0, 255, 'UTF-8');
    $filterSummary = mb_substr((string)$filterSummary, 0, 500, 'UTF-8');
    $engine = mb_substr((string)$engine, 0, 20, 'UTF-8');
    $resultCount = max(0, intval($resultCount));
    $isFallback = $isFallback ? 1 : 0;
    $isCircuitOpen = $isCircuitOpen ? 1 : 0;
    $createdAt = time();
    $sql = "INSERT INTO `$table` (`channel`,`keyword`,`filter_summary`,`engine`,`processing_ms`,`total_ms`,`result_count`,`is_fallback`,`is_circuit_open`,`created_at`) VALUES ("
        . "'" . meili_escape($channel) . "',"
        . "'" . meili_escape($keyword) . "',"
        . "'" . meili_escape($filterSummary) . "',"
        . "'" . meili_escape($engine) . "',"
        . "$processingMs,$totalMs,$resultCount,$isFallback,$isCircuitOpen,$createdAt)";
    return (bool)meili_write_db_query($sql);
}

/**
 * 调用 Meilisearch HTTP API，返回统一结果数组。
 */
function meili_http_request(array $cfg, $method, $path, $body = null, $timeoutMs = null)
{
    $result = array('ok' => false, 'status' => 0, 'data' => null, 'error' => '', 'elapsed_ms' => 0);
    if (!function_exists('curl_init')) {
        $result['error'] = 'PHP 未启用 curl 扩展';
        return $result;
    }
    $host = meili_base_url($cfg);
    if ($host === '' || !preg_match('#^https?://#i', $host)) {
        $result['error'] = '服务地址未配置或格式不正确';
        return $result;
    }
    $url = rtrim($host, '/') . '/' . ltrim((string)$path, '/');
    $connectTimeout = max(50, intval(isset($cfg['connect_timeout_ms']) ? $cfg['connect_timeout_ms'] : 200));
    $timeout = $timeoutMs !== null ? max(50, intval($timeoutMs)) : max(100, intval(isset($cfg['request_timeout_ms']) ? $cfg['request_timeout_ms'] : 1000));
    $headers = array('Accept: application/json');
    $apiKey = trim((string)(isset($cfg['api_key']) ? $cfg['api_key'] : ''));
    if ($apiKey !== '') {
        $headers[] = 'Authorization: Bearer ' . $apiKey;
    }
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper((string)$method));
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT_MS, $connectTimeout);
    curl_setopt($ch, CURLOPT_TIMEOUT_MS, $timeout);
    if (defined('CURLOPT_NOSIGNAL')) {
        curl_setopt($ch, CURLOPT_NOSIGNAL, 1);
    }
    if ($body !== null) {
        if (is_string($body)) {
            $json = $body;
        } else {
            $jsonFlags = JSON_UNESCAPED_UNICODE;
            if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
                $jsonFlags |= JSON_INVALID_UTF8_SUBSTITUTE;
            }
            $json = json_encode($body, $jsonFlags);
        }
        curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
        $headers[] = 'Content-Type: application/json';
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $start = microtime(true);
    $raw = curl_exec($ch);
    $result['elapsed_ms'] = (int)round((microtime(true) - $start) * 1000);
    if ($raw === false) {
        $result['error'] = curl_error($ch) ?: '连接失败';
        return $result;
    }
    $result['status'] = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
    $decoded = json_decode($raw, true);
    if ($result['status'] >= 200 && $result['status'] < 300) {
        $result['ok'] = true;
        $result['data'] = $decoded;
    } else {
        $result['data'] = $decoded;
        if (is_array($decoded) && isset($decoded['message'])) {
            $result['error'] = (string)$decoded['message'];
        } else {
            $result['error'] = 'HTTP ' . $result['status'];
        }
    }
    return $result;
}

/**
 * 读取本机 Meilisearch 进程信息（尽力而为，受 PHP 禁用函数限制）。
 */
function meili_process_info()
{
    $info = array('available' => false, 'running' => false, 'pid' => '', 'uptime' => '', 'cpu' => '', 'memory_mb' => 0);
    if (!function_exists('shell_exec')) {
        return $info;
    }
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    if (in_array('shell_exec', $disabled, true)) {
        return $info;
    }
    $info['available'] = true;
    if (PHP_OS_FAMILY === 'Windows') {
        // Windows 下用 PowerShell 读取进程信息，避免依赖 ps/grep
        $ps = "Get-Process -Name meilisearch -ErrorAction SilentlyContinue | Select-Object -First 1 | ForEach-Object { \$_.Id.ToString() + '|' + [math]::Round(\$_.WorkingSet64 / 1MB, 1) + '|' + [math]::Round(\$_.CPU, 1) + '|' + [int]((Get-Date) - \$_.StartTime).TotalSeconds }";
        $encoded = function_exists('iconv') ? @iconv('UTF-8', 'UTF-16LE//IGNORE', $ps) : false;
        if (!is_string($encoded) || $encoded === '') {
            $encoded = '';
            for ($i = 0, $len = strlen($ps); $i < $len; $i++) {
                $encoded .= $ps[$i] . "\0";
            }
        }
        $out = @shell_exec('powershell -NoProfile -ExecutionPolicy Bypass -EncodedCommand ' . base64_encode($encoded) . ' 2>NUL');
        if (!is_string($out) || trim($out) === '') {
            return $info;
        }
        $cols = explode('|', trim($out));
        if (count($cols) >= 4) {
            $info['running'] = true;
            $info['pid'] = trim($cols[0]);
            $info['memory_mb'] = round(floatval($cols[1]), 1);
            $info['cpu'] = trim($cols[2]);
            $uptime = max(0, intval($cols[3]));
            $days = intval($uptime / 86400);
            $info['uptime'] = ($days > 0 ? $days . '-' : '') . sprintf('%02d:%02d:%02d', intval(($uptime % 86400) / 3600), intval(($uptime % 3600) / 60), $uptime % 60);
        }
        return $info;
    }
    $out = @shell_exec("ps -axo pid=,etime=,%cpu=,rss=,command= 2>/dev/null | grep -i '[m]eilisearch' | head -1");
    if (!is_string($out) || trim($out) === '') {
        return $info;
    }
    $parts = preg_split('/\s+/', trim($out), 5);
    if (count($parts) >= 4) {
        $info['running'] = true;
        $info['pid'] = $parts[0];
        $info['uptime'] = $parts[1];
        $info['cpu'] = $parts[2];
        $info['memory_mb'] = round(intval($parts[3]) / 1024, 1);
    }
    return $info;
}

/**
 * 读取指定路径所在文件系统的磁盘空间。
 */
function meili_disk_info($path = '/')
{
    $info = array('available' => false, 'total' => 0, 'used' => 0, 'free' => 0);
    if (PHP_OS_FAMILY === 'Windows') {
        if (!function_exists('disk_total_space') || !function_exists('disk_free_space')) {
            return $info;
        }
        $drive = getenv('SystemDrive');
        $target = ($drive !== false && $drive !== '' ? $drive : 'C:') . '\\';
        $total = @disk_total_space($target);
        $free = @disk_free_space($target);
        if ($total !== false && $free !== false && $total > 0) {
            $info['available'] = true;
            $info['total'] = (int)$total;
            $info['free'] = (int)$free;
            $info['used'] = max(0, (int)$total - (int)$free);
        }
        return $info;
    }
    if (!function_exists('shell_exec')) {
        return $info;
    }
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    if (in_array('shell_exec', $disabled, true)) {
        return $info;
    }
    $path = $path === '' ? '/' : $path;
    $out = @shell_exec('df -k ' . escapeshellarg($path) . ' 2>/dev/null');
    if (!is_string($out) || trim($out) === '') {
        return $info;
    }
    $lines = preg_split('/\r?\n/', trim($out));
    if (count($lines) < 2) {
        return $info;
    }
    $cols = preg_split('/\s+/', trim($lines[1]));
    if (count($cols) < 4) {
        return $info;
    }
    $info['available'] = true;
    $info['total'] = intval($cols[1]) * 1024;
    $info['used'] = intval($cols[2]) * 1024;
    $info['free'] = intval($cols[3]) * 1024;
    return $info;
}

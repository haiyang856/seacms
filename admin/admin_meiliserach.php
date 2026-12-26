<?php
/**
 * 更新记录（2026-12-23）：
 * - meili_job_start()：按 PHP_OS_FAMILY 跨平台启动后台任务（Linux/macOS 用 /bin/sh，Windows 用批处理 + PowerShell），并统一附加 -d memory_limit=-1；
 * - meili_job_process_alive()：新增 Windows tasklist 检测分支及 POSIX exec 回退；
 * - meili_job_cli_binary()：新增 Windows php.exe 查找逻辑；
 * - 修复 PHP-FPM 下 nohup 无法 detach 导致重建索引后台进程立即退出的问题。
 */
header('Content-Type:text/html;charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
require_once(dirname(__FILE__) . '/config.php');
require_once sea_INC . '/meiliserach.php';
require_once sea_INC . '/meili_search.php';
CheckPurview();

$action = isset($action) ? (string)$action : '';
$tab = preg_replace('/[^a-z]/', '', stripslashes((string)($_GET['tab'] ?? 'dashboard')));
if (!in_array($tab, array('dashboard', 'settings', 'slowlog'), true)) {
    $tab = 'dashboard';
}

function meili_job_type($type)
{
    return (string)$type === 'sync' ? 'sync' : 'reindex';
}

function meili_job_state_file()
{
    return meili_data_dir() . '/admin/meiliserach_job.php';
}

function meili_job_log_file($type)
{
    return meili_data_dir() . '/admin/meiliserach_' . meili_job_type($type) . '.log';
}

function meili_job_exit_file($type)
{
    return meili_data_dir() . '/admin/meiliserach_' . meili_job_type($type) . '.exit';
}

function meili_job_state_read()
{
    $file = meili_job_state_file();
    if (!is_file($file)) {
        return null;
    }
    $raw = @file_get_contents($file);
    if (!is_string($raw)) {
        return null;
    }
    $pos = strpos($raw, '{');
    if ($pos === false) {
        return null;
    }
    $data = json_decode(substr($raw, $pos), true);
    return is_array($data) ? $data : null;
}

function meili_job_state_save(array $state)
{
    $content = "<?php exit; ?>\n" . json_encode($state, JSON_UNESCAPED_UNICODE);
    return @file_put_contents(meili_job_state_file(), $content, LOCK_EX) !== false;
}

function meili_job_cli_binary()
{
    $isWindows = PHP_OS_FAMILY === 'Windows';
    $cliName = $isWindows ? 'php.exe' : 'php';
    $candidates = array();
    if (defined('PHP_BINDIR') && PHP_BINDIR !== '') {
        $candidates[] = PHP_BINDIR . DIRECTORY_SEPARATOR . $cliName;
    }
    if (defined('PHP_BINARY') && PHP_BINARY !== '') {
        $base = strtolower(basename(PHP_BINARY));
        if (strpos($base, 'fpm') === false && strpos($base, 'cgi') === false) {
            $candidates[] = PHP_BINARY;
        }
    }
    if (!$isWindows) {
        $candidates[] = '/Applications/ServBay/package/php/current/bin/php';
        $candidates[] = '/Applications/ServBay/script/alias/php';
    }
    foreach ($candidates as $candidate) {
        if ($candidate !== '' && @is_file($candidate) && ($isWindows || @is_executable($candidate))) {
            return $candidate;
        }
    }
    if ($isWindows) {
        $out = array();
        $code = 0;
        if (function_exists('exec')) {
            @exec('where php.exe 2>NUL', $out, $code);
        } elseif (function_exists('shell_exec')) {
            $raw = @shell_exec('where php.exe 2>NUL');
            $out = is_string($raw) ? preg_split('/\r?\n/', trim($raw)) : array();
        }
        foreach ($out as $line) {
            $line = trim((string)$line);
            if ($line !== '' && @is_file($line)) {
                return $line;
            }
        }
        return '';
    }
    if (function_exists('shell_exec')) {
        $which = @shell_exec('command -v php 2>/dev/null');
        if (is_string($which) && trim($which) !== '' && @is_file(trim($which)) && @is_executable(trim($which))) {
            return trim($which);
        }
    }
    return '';
}

function meili_job_process_alive($pid)
{
    $pid = intval($pid);
    if ($pid <= 0) {
        return false;
    }
    if (PHP_OS_FAMILY === 'Windows') {
        $out = array();
        $code = 0;
        if (function_exists('exec')) {
            @exec('tasklist /FI "PID eq ' . $pid . '" /NH 2>NUL', $out, $code);
        } elseif (function_exists('shell_exec')) {
            $raw = @shell_exec('tasklist /FI "PID eq ' . $pid . '" /NH 2>NUL');
            $out = is_string($raw) ? preg_split('/\r?\n/', $raw) : array();
        }
        foreach ($out as $line) {
            if (preg_match('/\b' . $pid . '\b/', (string)$line)) {
                return true;
            }
        }
        return false;
    }
    if (function_exists('posix_kill')) {
        return @posix_kill($pid, 0);
    }
    if (function_exists('shell_exec')) {
        $out = @shell_exec('ps -p ' . $pid . ' -o pid= 2>/dev/null');
        return is_string($out) && trim($out) !== '';
    }
    if (function_exists('exec')) {
        $out = array();
        $code = 0;
        @exec('ps -p ' . $pid . ' -o pid= 2>/dev/null', $out, $code);
        return !empty($out);
    }
    return false;
}

function meili_job_state_refresh($state)
{
    if (!is_array($state) || (isset($state['status']) ? $state['status'] : '') !== 'running') {
        return $state;
    }
    $type = isset($state['type']) ? (string)$state['type'] : 'reindex';
    $exitFile = meili_job_exit_file($type);
    if (!is_file($exitFile) && !meili_job_process_alive(isset($state['pid']) ? $state['pid'] : 0)) {
        usleep(200000);
    }
    if (is_file($exitFile)) {
        $raw = @file_get_contents($exitFile);
        $code = intval(trim((string)$raw));
        $state['exit_code'] = $code;
        $state['status'] = $code === 0 ? 'done' : 'failed';
        $state['finished_at'] = time();
        if ($code === 0) {
            $state['message'] = '';
        } elseif ($code === 2) {
            $state['message'] = '队列中有记录处理失败，请查看日志';
        } else {
            $state['message'] = '任务执行失败，请查看日志';
        }
        meili_job_state_save($state);
    } elseif (!meili_job_process_alive(isset($state['pid']) ? $state['pid'] : 0)) {
        $state['status'] = 'failed';
        $state['exit_code'] = -1;
        $state['finished_at'] = time();
        $state['message'] = '后台进程已终止，请查看日志';
        meili_job_state_save($state);
    }
    return $state;
}

function meili_job_current()
{
    $state = meili_job_state_refresh(meili_job_state_read());
    return is_array($state) ? $state : null;
}

function meili_job_is_running($state)
{
    return is_array($state) && (isset($state['status']) ? $state['status'] : '') === 'running';
}

function meili_job_log_tail($type, $maxBytes = 4096)
{
    $file = meili_job_log_file($type);
    if (!is_file($file)) {
        return '';
    }
    $size = @filesize($file);
    if (!$size) {
        return '';
    }
    $fp = @fopen($file, 'rb');
    if (!$fp) {
        return '';
    }
    if ($size > $maxBytes) {
        fseek($fp, $size - $maxBytes);
    }
    $tail = stream_get_contents($fp);
    fclose($fp);
    if (!is_string($tail) || $tail === '') {
        return '';
    }
    if ($size > $maxBytes) {
        $nl = strpos($tail, "\n");
        if ($nl !== false) {
            $tail = substr($tail, $nl + 1);
        }
    }
    return trim(str_replace("\r\n", "\n", $tail));
}

function meili_job_start($type, array $args, $label)
{
    $type = meili_job_type($type);
    if (!function_exists('exec')) {
        return array('ok' => false, 'error' => 'PHP 已禁用 exec 函数，无法启动后台任务');
    }
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    if (in_array('exec', $disabled, true)) {
        return array('ok' => false, 'error' => 'PHP 已禁用 exec 函数，无法启动后台任务');
    }
    $php = meili_job_cli_binary();
    if ($php === '') {
        return array('ok' => false, 'error' => '未找到 PHP CLI 可执行文件');
    }
    $worker = sea_ROOT . '/include/crons/meili_worker.php';
    if (!is_file($worker)) {
        return array('ok' => false, 'error' => '缺少后台任务脚本 include/crons/meili_worker.php');
    }
    $logFile = meili_job_log_file($type);
    $exitFile = meili_job_exit_file($type);
    @file_put_contents($logFile, '');
    @unlink($exitFile);
    $pid = 0;
    if (PHP_OS_FAMILY === 'Windows') {
        // Windows：写批处理包装器，用 PowerShell Start-Process 隐藏窗口启动并返回 PID
        $batchFile = str_replace('/', '\\', meili_data_dir() . '/admin/meiliserach_' . $type . '.cmd');
        $winLogFile = str_replace('/', '\\', $logFile);
        $winExitFile = str_replace('/', '\\', $exitFile);
        $parts = array(
            '"' . str_replace('"', '""', str_replace('/', '\\', $php)) . '"',
            '-d',
            'memory_limit=-1',
            '"' . str_replace('"', '""', str_replace('/', '\\', $worker)) . '"',
        );
        foreach ($args as $arg) {
            $parts[] = '"' . str_replace('"', '""', (string)$arg) . '"';
        }
        $batch = "@echo off\r\n"
            . implode(' ', $parts) . ' > "' . str_replace('"', '""', $winLogFile) . '" 2>&1' . "\r\n"
            . 'echo %ERRORLEVEL%>"' . str_replace('"', '""', $winExitFile) . '"' . "\r\n";
        if (@file_put_contents($batchFile, $batch) !== false) {
            $ps = '$p = Start-Process -FilePath \'cmd.exe\' -ArgumentList \'/c\', (\'"\' + \''
                . str_replace("'", "''", $batchFile)
                . '\' + \'"\') -WindowStyle Hidden -PassThru; Write-Output $p.Id';
            $encoded = function_exists('iconv') ? @iconv('UTF-8', 'UTF-16LE//IGNORE', $ps) : false;
            if (!is_string($encoded) || $encoded === '') {
                $encoded = '';
                $len = strlen($ps);
                for ($i = 0; $i < $len; $i++) {
                    $encoded .= $ps[$i] . "\0";
                }
            }
            $output = array();
            $code = 0;
            @exec('powershell -NoProfile -ExecutionPolicy Bypass -EncodedCommand ' . base64_encode($encoded), $output, $code);
            $pid = intval(trim((string)(isset($output[0]) ? $output[0] : '')));
        }
    } else {
        $cmdParts = array(escapeshellarg($php), '-d', 'memory_limit=-1', escapeshellarg($worker));
        foreach ($args as $arg) {
            $cmdParts[] = escapeshellarg((string)$arg);
        }
        $inner = implode(' ', $cmdParts)
            . ' > ' . escapeshellarg($logFile) . ' 2>&1; echo $? > ' . escapeshellarg($exitFile);
        // FPM 环境下没有控制终端，nohup 会报 can't detach from console 而无法启动，改为直接后台启动并重定向标准流
        $cmd = '/bin/sh -c ' . escapeshellarg($inner) . ' > /dev/null 2>&1 < /dev/null & echo $!';
        $output = array();
        $code = 0;
        @exec($cmd, $output, $code);
        $pid = intval(trim((string)(isset($output[0]) ? $output[0] : '')));
    }
    if ($pid <= 0) {
        return array('ok' => false, 'error' => '后台任务启动失败');
    }
    $state = array(
        'type' => $type,
        'label' => (string)$label,
        'status' => 'running',
        'pid' => $pid,
        'started_at' => time(),
        'finished_at' => 0,
        'exit_code' => null,
        'message' => '',
    );
    if (!meili_job_state_save($state)) {
        return array('ok' => false, 'error' => '无法写入任务状态文件，请检查 data/admin 目录权限');
    }
    return array('ok' => true, 'state' => $state);
}

$slowTable = meili_slowlog_table();
$schemaReady = meili_table_exists($slowTable);
if ($schemaReady) {
    meili_slowlog_cleanup();
}
$cfgFile = meili_config_file();
$configWritable = (is_file($cfgFile) && is_writable($cfgFile)) || (!is_file($cfgFile) && is_writable(dirname($cfgFile)));

$channelLabels = array(
    'video_search' => '视频搜索',
    'filter' => '筛选页',
    'video_list' => '视频列表',
    'mobile' => '手机端',
    'tv' => 'TV 端',
    'admin_video' => '后台视频',
    'admin_credits' => '后台演职人员',
    'admin_dm' => '后台弹幕',
    'admin_comment' => '后台评论',
    'news_search' => '新闻搜索',
    'news_list' => '新闻列表',
    'admin_news' => '后台新闻',
    'admin_member' => '后台会员',
    'admin_cck' => '后台卡密',
    'admin_paylog' => '后台充值记录',
    'admin_dist_user' => '后台分销员',
    'admin_dist_commission' => '后台佣金流水',
    'admin_dist_withdraw' => '后台提现审核',
);
$engineLabels = array(
    'meili' => 'Meilisearch',
    'meili_cache' => 'Meilisearch 缓存',
    'mysql_fallback' => 'MySQL 回退',
);
$slowLogModes = array(
    'threshold' => '仅超阈值记录',
    'all' => '全量记录',
    'fallback_only' => '仅回退或熔断记录',
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'save_settings') {
        $old = meili_config_read();
        $enabled = !empty($_POST['enabled']) ? 'on' : 'off';
        $host = trim(stripslashes((string)($_POST['host'] ?? '')));
        $host = rtrim($host, '/');
        $hostParts = $host !== '' ? @parse_url($host) : false;
        if ($host === '' || !$hostParts || empty($hostParts['scheme']) || !in_array(strtolower($hostParts['scheme']), array('http', 'https'), true) || empty($hostParts['host'])) {
            ShowMsg('服务地址必须是 http:// 或 https:// 开头的有效地址', '-1');
            exit;
        }
        if (isset($hostParts['port'])) {
            ShowMsg('服务地址无需填写端口，请在端口栏单独填写', '-1');
            exit;
        }
        if (isset($hostParts['user']) || isset($hostParts['pass']) || isset($hostParts['query']) || isset($hostParts['fragment'])) {
            ShowMsg('服务地址格式不正确', '-1');
            exit;
        }
        $host = strtolower($hostParts['scheme']) . '://' . $hostParts['host'] . (!empty($hostParts['path']) && $hostParts['path'] !== '/' ? rtrim($hostParts['path'], '/') : '');
        $port = intval($_POST['port'] ?? 7700);
        if ($port < 1 || $port > 65535) {
            $port = 7700;
        }
        $apiKey = trim(stripslashes((string)($_POST['api_key'] ?? '')));
        $apiKey = preg_replace('/[\r\n\t]+/', '', $apiKey);
        if ($apiKey === '') {
            ShowMsg('请填写 API Key（Meilisearch 的 Admin API Key），否则无法获取版本信息与同步数据', '-1');
            exit;
        }
        $connectTimeout = intval($_POST['connect_timeout_ms'] ?? 200);
        if ($connectTimeout < 50 || $connectTimeout > 5000) {
            $connectTimeout = 200;
        }
        $requestTimeout = intval($_POST['request_timeout_ms'] ?? 1000);
        if ($requestTimeout < 100 || $requestTimeout > 30000) {
            $requestTimeout = 1000;
        }
        $maxTotalHits = intval($_POST['max_total_hits'] ?? 500000);
        if ($maxTotalHits < 1000) {
            $maxTotalHits = 1000;
        }
        if ($maxTotalHits > 10000000) {
            $maxTotalHits = 10000000;
        }
        $circuitFail = intval($_POST['circuit_fail_threshold'] ?? 5);
        if ($circuitFail < 1 || $circuitFail > 100) {
            $circuitFail = 5;
        }
        $circuitCooldown = intval($_POST['circuit_cooldown_seconds'] ?? 60);
        if ($circuitCooldown < 5 || $circuitCooldown > 3600) {
            $circuitCooldown = 60;
        }
        $newCfg = $old;
        $newCfg['enabled'] = $enabled;
        $newCfg['host'] = $host;
        $newCfg['port'] = (string)$port;
        $newCfg['api_key'] = $apiKey;
        $newCfg['connect_timeout_ms'] = (string)$connectTimeout;
        $newCfg['request_timeout_ms'] = (string)$requestTimeout;
        $newCfg['max_total_hits'] = (string)$maxTotalHits;
        $newCfg['circuit_fail_threshold'] = (string)$circuitFail;
        $newCfg['circuit_cooldown_seconds'] = (string)$circuitCooldown;
        $autoSyncModePost = isset($_POST['auto_sync_mode']) ? (string)$_POST['auto_sync_mode'] : 'off';
        if (!in_array($autoSyncModePost, array('off', 'system', 'cms'), true)) {
            $autoSyncModePost = 'off';
        }
        $autoSyncIntervalPost = intval($_POST['auto_sync_interval'] ?? 10);
        if ($autoSyncIntervalPost < 1) {
            $autoSyncIntervalPost = 1;
        }
        if ($autoSyncIntervalPost > 1440) {
            $autoSyncIntervalPost = 1440;
        }
        $newCfg['auto_sync_mode'] = $autoSyncModePost;
        $newCfg['auto_sync_interval'] = (string)$autoSyncIntervalPost;
        $reindexBatchSize = intval($_POST['reindex_batch_size'] ?? 2000);
        if ($reindexBatchSize < 100) {
            $reindexBatchSize = 100;
        }
        if ($reindexBatchSize > 10000) {
            $reindexBatchSize = 10000;
        }
        $newCfg['reindex_batch_size'] = (string)$reindexBatchSize;
        foreach (array_keys($channelLabels) as $ch) {
            $field = 'channel_' . $ch;
            $newCfg[$field] = !empty($_POST[$field]) ? 'on' : 'off';
        }
        if (!meili_config_save($newCfg)) {
            ShowMsg('保存失败，请检查 data/admin 目录写入权限', '-1');
            exit;
        }
        if ($newCfg['enabled'] === 'on' && function_exists('meili_setup_indexes')) {
            @meili_setup_indexes($newCfg, null, null);
        }
        if (function_exists('meili_auto_sync_ensure_cron')) {
            meili_auto_sync_ensure_cron($autoSyncModePost);
        }
        ShowMsg('Meilisearch 设置已保存', 'admin_meiliserach.php?tab=settings');
        exit;
    }

    if ($action === 'test_connection') {
        $cfg = meili_config_read();
        $health = meili_http_request($cfg, 'GET', '/health');
        if (!$health['ok'] || !is_array($health['data']) || (($health['data']['status'] ?? '') !== 'available')) {
            ShowMsg('连接失败：' . ($health['error'] !== '' ? $health['error'] : '服务不可用'), '-1');
            exit;
        }
        $versionText = '';
        $ver = meili_http_request($cfg, 'GET', '/version');
        if ($ver['ok'] && is_array($ver['data']) && !empty($ver['data']['pkgVersion'])) {
            $versionText = '，版本 ' . $ver['data']['pkgVersion'];
        }
        ShowMsg('连接成功' . $versionText . '，耗时 ' . intval($health['elapsed_ms']) . ' ms', 'admin_meiliserach.php?tab=settings');
        exit;
    }

    if ($action === 'save_slowlog') {
        $old = meili_config_read();
        $slowEnabled = !empty($_POST['slow_log_enabled']) ? 'on' : 'off';
        $threshold = intval($_POST['slow_log_threshold_ms'] ?? 200);
        if ($threshold < 1 || $threshold > 60000) {
            $threshold = 200;
        }
        $mode = stripslashes((string)($_POST['slow_log_mode'] ?? 'threshold'));
        if (!isset($slowLogModes[$mode])) {
            $mode = 'threshold';
        }
        $retention = intval($_POST['slow_log_retention_days'] ?? 7);
        if ($retention < 1 || $retention > 365) {
            $retention = 7;
        }
        $old['slow_log_enabled'] = $slowEnabled;
        $old['slow_log_threshold_ms'] = (string)$threshold;
        $old['slow_log_mode'] = $mode;
        $old['slow_log_retention_days'] = (string)$retention;
        if (!meili_config_save($old)) {
            ShowMsg('保存失败，请检查 data/admin 目录写入权限', '-1');
            exit;
        }
        ShowMsg('慢查询记录设置已保存', 'admin_meiliserach.php?tab=slowlog');
        exit;
    }

    if ($action === 'clear_slowlog') {
        global $dsql;
        $table = meili_slowlog_table();
        if (meili_table_exists($table)) {
            $dsql->ExecuteNoneQuery("DELETE FROM `$table`");
        }
        ShowMsg('慢查询日志已清空', 'admin_meiliserach.php?tab=slowlog');
        exit;
    }

    if ($action === 'clear_tasks') {
        $cfg = meili_config_read();
        $res = meili_http_request($cfg, 'DELETE', '/tasks?statuses=succeeded,failed,canceled');
        if (!$res['ok']) {
            ShowMsg('清理历史任务失败：' . ($res['error'] !== '' ? $res['error'] : '未知错误'), '-1');
            exit;
        }
        $taskUid = is_array($res['data']) && isset($res['data']['taskUid']) ? intval($res['data']['taskUid']) : 0;
        ShowMsg('已提交历史任务清理' . ($taskUid > 0 ? '（任务 UID ' . $taskUid . '）' : ''), 'admin_meiliserach.php?tab=settings');
        exit;
    }

    if ($action === 'reindex') {
        $jobState = meili_job_current();
        if (meili_job_is_running($jobState)) {
            ShowMsg('已有后台任务正在运行，请等待完成后再试', '-1');
            exit;
        }
        $cfg = meili_config_read();
        $host = meili_base_url($cfg);
        if ($host === '' || !preg_match('#^https?://#i', $host)) {
            ShowMsg('请先在设置中配置有效的 Meilisearch 服务地址', '-1');
            exit;
        }
        $health = meili_http_request($cfg, 'GET', '/health');
        if (!$health['ok'] || !is_array($health['data']) || (($health['data']['status'] ?? '') !== 'available')) {
            ShowMsg('无法连接 Meilisearch：' . ($health['error'] !== '' ? $health['error'] : '服务不可用'), '-1');
            exit;
        }
        if (!meili_table_exists(meili_table_prefix() . 'data')) {
            ShowMsg('未找到视频数据表，无法重建索引', '-1');
            exit;
        }
        $started = meili_job_start('reindex', array('reindex', 'all'), '全量重建索引');
        if (!$started['ok']) {
            ShowMsg('启动全量重建索引失败：' . $started['error'], '-1');
            exit;
        }
        ShowMsg('已启动后台全量重建索引，页面将自动刷新进度', 'admin_meiliserach.php?tab=settings');
        exit;
    }

    if ($action === 'retry_failed') {
        $jobState = meili_job_current();
        if (meili_job_is_running($jobState)) {
            ShowMsg('已有后台任务正在运行，请等待完成后再试', '-1');
            exit;
        }
        if (!meili_table_exists(meili_queue_table())) {
            ShowMsg('同步队列表不存在，无法重试', '-1');
            exit;
        }
        $failedCount = meili_queue_count(2);
        if ($failedCount <= 0) {
            ShowMsg('同步队列当前没有失败记录', 'admin_meiliserach.php?tab=settings');
            exit;
        }
        $cfg = meili_config_read();
        $health = meili_http_request($cfg, 'GET', '/health');
        if (!$health['ok'] || !is_array($health['data']) || (($health['data']['status'] ?? '') !== 'available')) {
            ShowMsg('无法连接 Meilisearch：' . ($health['error'] !== '' ? $health['error'] : '服务不可用'), '-1');
            exit;
        }
        $reset = meili_queue_retry_failed();
        if ($reset === false) {
            ShowMsg('重置失败队列记录失败，请检查数据库连接', '-1');
            exit;
        }
        $resetCount = intval($reset) > 0 ? intval($reset) : $failedCount;
        $started = meili_job_start('sync', array('sync', '500'), '重试失败队列');
        if (!$started['ok']) {
            ShowMsg('已重置 ' . $resetCount . ' 条失败记录，但启动后台重试失败：' . $started['error'], '-1');
            exit;
        }
        ShowMsg('已重置 ' . $resetCount . ' 条失败记录并启动后台重试', 'admin_meiliserach.php?tab=settings');
        exit;
    }
}

if ($action === 'job_status') {
    header('Content-Type: application/json; charset=utf-8');
    $state = meili_job_current();
    $job = null;
    if (is_array($state)) {
        $startedAt = intval($state['started_at'] ?? 0);
        $finishedAt = intval($state['finished_at'] ?? 0);
        $job = array(
            'type' => (string)($state['type'] ?? ''),
            'label' => (string)($state['label'] ?? ''),
            'status' => (string)($state['status'] ?? ''),
            'message' => (string)($state['message'] ?? ''),
            'started_at' => $startedAt,
            'finished_at' => $finishedAt,
            'elapsed' => $finishedAt > 0 ? max(0, $finishedAt - $startedAt) : max(0, time() - $startedAt),
            'exit_code' => $state['exit_code'] ?? null,
            'log' => meili_job_log_tail((string)($state['type'] ?? 'reindex')),
        );
    }
    $queuePending = 0;
    $queueFailed = 0;
    if (meili_table_exists(meili_queue_table())) {
        $queuePending = meili_queue_count(0);
        $queueFailed = meili_queue_count(2);
    }
    echo json_encode(array(
        'ok' => true,
        'job' => $job,
        'queue' => array('pending' => $queuePending, 'failed' => $queueFailed),
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

$cfg = meili_config_read();
$autoSyncMode = function_exists('meili_auto_sync_mode') ? meili_auto_sync_mode($cfg) : 'off';
$autoSyncInterval = function_exists('meili_auto_sync_interval_minutes') ? meili_auto_sync_interval_minutes($cfg) : 10;
if (function_exists('meili_auto_sync_ensure_cron')) {
    meili_auto_sync_ensure_cron($autoSyncMode);
}
$autoSyncState = function_exists('meili_auto_sync_state_read') ? meili_auto_sync_state_read() : array();
$autoSyncCron = function_exists('meili_auto_sync_cron_row') ? meili_auto_sync_cron_row() : null;
$slowLogEnabled = (($cfg['slow_log_enabled'] ?? 'on') === 'on');
$slowLogThreshold = max(1, intval($cfg['slow_log_threshold_ms'] ?? 200));
$slowLogMode = isset($slowLogModes[$cfg['slow_log_mode'] ?? '']) ? $cfg['slow_log_mode'] : 'threshold';
$slowLogRetention = max(1, intval($cfg['slow_log_retention_days'] ?? 7));

// 看板数据（仅看板页加载）
if ($tab === 'dashboard') {
$dashboard = array(
    'status' => 'disabled',
    'error' => '',
    'version' => '',
    'database_size' => 0,
    'last_update' => 0,
    'indexes' => array(),
    'total_docs' => null,
    'elapsed_ms' => 0,
    'tasks' => array('enqueued' => 0, 'processing' => 0, 'failed' => 0, 'failed_list' => array()),
);
if (($cfg['enabled'] ?? 'off') === 'on') {
    $health = meili_http_request($cfg, 'GET', '/health');
    if (!$health['ok'] || !is_array($health['data']) || (($health['data']['status'] ?? '') !== 'available')) {
        $dashboard['status'] = 'error';
        $dashboard['error'] = $health['error'] !== '' ? $health['error'] : '服务不可用';
    } else {
        $dashboard['status'] = 'ok';
        $dashboard['elapsed_ms'] = intval($health['elapsed_ms']);
        $ver = meili_http_request($cfg, 'GET', '/version');
        if ($ver['ok'] && is_array($ver['data'])) {
            $dashboard['version'] = (string)($ver['data']['pkgVersion'] ?? '');
        }
        $stats = meili_http_request($cfg, 'GET', '/stats');
        if ($stats['ok'] && is_array($stats['data'])) {
            $dashboard['database_size'] = intval($stats['data']['databaseSize'] ?? 0);
            $lastUpdate = $stats['data']['lastUpdate'] ?? null;
            if (is_numeric($lastUpdate)) {
                $dashboard['last_update'] = intval($lastUpdate);
            } elseif (is_string($lastUpdate) && $lastUpdate !== '') {
                $dashboard['last_update'] = intval(strtotime($lastUpdate));
            }
            $indexes = isset($stats['data']['indexes']) && is_array($stats['data']['indexes']) ? $stats['data']['indexes'] : array();
            $dashboard['total_docs'] = 0;
            foreach ($indexes as $uid => $info) {
                if (!is_array($info)) {
                    continue;
                }
                $dist = isset($info['fieldDistribution']) && is_array($info['fieldDistribution']) ? $info['fieldDistribution'] : array();
                if ($dist) {
                    arsort($dist);
                }
                $docs = intval($info['numberOfDocuments'] ?? 0);
                $dashboard['indexes'][] = array(
                    'uid' => (string)$uid,
                    'documents' => $docs,
                    'indexing' => !empty($info['isIndexing']),
                    'fields' => count($dist),
                    'field_distribution' => $dist,
                );
                $dashboard['total_docs'] += $docs;
            }
        }
        foreach (array('enqueued', 'processing', 'failed') as $taskStatus) {
            $taskRes = meili_http_request($cfg, 'GET', '/tasks?statuses=' . $taskStatus . '&limit=0');
            if ($taskRes['ok'] && is_array($taskRes['data']) && isset($taskRes['data']['total'])) {
                $dashboard['tasks'][$taskStatus] = intval($taskRes['data']['total']);
            }
        }
        $failedRes = meili_http_request($cfg, 'GET', '/tasks?statuses=failed&limit=5');
        if ($failedRes['ok'] && is_array($failedRes['data']) && isset($failedRes['data']['results']) && is_array($failedRes['data']['results'])) {
            foreach ($failedRes['data']['results'] as $task) {
                if (!is_array($task)) {
                    continue;
                }
                $errMsg = '';
                if (isset($task['error']) && is_array($task['error'])) {
                    $errMsg = (string)($task['error']['message'] ?? '');
                    if ($errMsg === '' && !empty($task['error']['code'])) {
                        $errMsg = (string)$task['error']['code'];
                    }
                } elseif (isset($task['error']) && is_string($task['error'])) {
                    $errMsg = $task['error'];
                }
                $dashboard['tasks']['failed_list'][] = array(
                    'uid' => intval($task['uid'] ?? 0),
                    'index_uid' => (string)($task['indexUid'] ?? ''),
                    'type' => (string)($task['type'] ?? ''),
                    'error' => $errMsg,
                    'duration' => (string)($task['duration'] ?? ''),
                    'finished_at' => (string)($task['finishedAt'] ?? ($task['enqueuedAt'] ?? '')),
                );
            }
        }
    }
}

$processInfo = meili_process_info();
$diskInfo = meili_disk_info('/');
$meiliMysqlTables = array(
    'videos' => 'data',
    'news' => 'news',
    'credits' => 'credits',
    'danmaku' => 'danmaku_list',
    'comments' => 'comment',
);
$mysqlTotal = null;
foreach ($meiliMysqlTables as $uid => $tbl) {
    $table = meili_table_prefix() . $tbl;
    if (!meili_table_exists($table)) {
        continue;
    }
    if ($mysqlTotal === null) {
        $mysqlTotal = 0;
    }
    $countRow = $dsql->GetOne("SELECT COUNT(*) AS c FROM `$table`");
    $mysqlTotal += (is_array($countRow) && isset($countRow['c'])) ? intval($countRow['c']) : 0;
}

$slowTotal = 0;
$slowToday = 0;
$slowStats = array();
$recentSlow = array();
if ($schemaReady && meili_table_exists($slowTable)) {
    $rowTotal = $dsql->GetOne("SELECT COUNT(*) AS c FROM `$slowTable`");
    $slowTotal = intval($rowTotal['c'] ?? 0);
    $todayStart = strtotime('today');
    $rowToday = $dsql->GetOne("SELECT COUNT(*) AS c FROM `$slowTable` WHERE created_at >= $todayStart");
    $slowToday = intval($rowToday['c'] ?? 0);
    $dsql->SetQuery("SELECT channel, COUNT(*) AS c, AVG(total_ms) AS avg_total, MAX(total_ms) AS max_total FROM `$slowTable` GROUP BY channel ORDER BY c DESC");
    $dsql->Execute('meili_slow_stats');
    while ($row = $dsql->GetArray('meili_slow_stats')) {
        $slowStats[] = $row;
    }
    $dsql->SetQuery("SELECT id,channel,keyword,filter_summary,engine,processing_ms,total_ms,result_count,is_fallback,is_circuit_open,created_at FROM `$slowTable` ORDER BY id DESC LIMIT 5");
    $dsql->Execute('meili_slow_recent');
    while ($row = $dsql->GetArray('meili_slow_recent')) {
        $recentSlow[] = $row;
    }
}
}

// 慢日志查询
$logChannel = stripslashes(trim((string)($_GET['channel'] ?? '')));
if ($logChannel !== '' && !isset($channelLabels[$logChannel])) {
    $logChannel = '';
}
$logEngine = stripslashes(trim((string)($_GET['engine'] ?? '')));
if ($logEngine !== '' && !isset($engineLabels[$logEngine])) {
    $logEngine = '';
}
$logKeyword = stripslashes(trim((string)($_GET['keyword'] ?? '')));
$logPerPage = 20;
$logPage = max(1, intval($_GET['page'] ?? 1));
$logs = array();
$logTotal = 0;

if ($tab === 'slowlog' && $schemaReady && meili_table_exists($slowTable)) {
    $where = '1=1';
    if ($logChannel !== '') {
        $where .= " AND channel='" . meili_escape($logChannel) . "'";
    }
    if ($logEngine !== '') {
        $where .= " AND engine='" . meili_escape($logEngine) . "'";
    }
    if ($logKeyword !== '') {
        $where .= " AND keyword LIKE '%" . meili_escape($logKeyword) . "%'";
    }
    $rowCount = $dsql->GetOne("SELECT COUNT(*) AS c FROM `$slowTable` WHERE $where");
    $logTotal = intval($rowCount['c'] ?? 0);
    $totalPages = max(1, (int)ceil($logTotal / $logPerPage));
    if ($logPage > $totalPages) {
        $logPage = $totalPages;
    }
    $offset = ($logPage - 1) * $logPerPage;
    $dsql->SetQuery("SELECT id,channel,keyword,filter_summary,engine,processing_ms,total_ms,result_count,is_fallback,is_circuit_open,created_at FROM `$slowTable` WHERE $where ORDER BY id DESC LIMIT $offset,$logPerPage");
    $dsql->Execute('meili_slow_logs');
    while ($row = $dsql->GetArray('meili_slow_logs')) {
        $logs[] = $row;
    }
}

$jobState = null;
$jobRunning = false;
$jobLogTail = '';
$jobElapsed = 0;
$queuePending = 0;
$queueFailed = 0;
$queueTableReady = false;
if ($tab === 'settings') {
    $jobState = meili_job_current();
    $jobRunning = meili_job_is_running($jobState);
    if (is_array($jobState) && !empty($jobState['type'])) {
        $jobLogTail = meili_job_log_tail($jobState['type']);
        $jobStartedAt = intval($jobState['started_at'] ?? 0);
        $jobFinishedAt = intval($jobState['finished_at'] ?? 0);
        $jobElapsed = $jobFinishedAt > 0 ? max(0, $jobFinishedAt - $jobStartedAt) : max(0, time() - $jobStartedAt);
    }
    $queueTableReady = meili_table_exists(meili_queue_table());
    if ($queueTableReady) {
        $queuePending = meili_queue_count(0);
        $queueFailed = meili_queue_count(2);
    }
}

$meiliCliWorker = str_replace('\\', '/', sea_ROOT) . '/include/crons/meili_worker.php';

include(sea_ADMIN . '/templets/admin_meiliserach.htm');
?>

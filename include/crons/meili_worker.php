#!/usr/bin/env php
<?php
/**
 * Meilisearch 索引维护 CLI：
 *   php include/crons/meili_worker.php setup
 *   php include/crons/meili_worker.php reindex [videos|credits|danmaku|comments|all]
 *   php include/crons/meili_worker.php sync [limit]
 *   php include/crons/meili_worker.php autosync [limit]
 *   php include/crons/meili_worker.php reconcile [videos|credits|danmaku|comments|all]
 *   php include/crons/meili_worker.php status
 *   php include/crons/meili_worker.php reset_circuit
 *
 * 更新记录（2026-12-23）：
 *   CLI 入口设置 memory_limit=-1，避免全量重建索引处理大量数据时内存不足退出。
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

@ini_set('memory_limit', '-1');

define('sea_ROOT', dirname(__DIR__, 2));
define('sea_INC', sea_ROOT . '/include');
define('sea_DATA', sea_ROOT . '/data');

require_once sea_INC . '/meiliserach.php';
require_once sea_INC . '/meili_search.php';

function meili_cli_log($message)
{
    echo '[' . date('Y-m-d H:i:s') . '] ' . $message . "\n";
    flush();
}

function meili_cli_fail($message)
{
    fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] ERROR: ' . $message . "\n");
    exit(1);
}

function meili_cli_lock_acquire($name, $ttl = 600, $skipOnBusy = true)
{
    if (!function_exists('sea_redis_lock')) {
        return true;
    }
    $token = sea_redis_lock('meili:worker:' . $name, $ttl);
    if ($token === false) {
        if ($skipOnBusy) {
            meili_cli_log('lock busy: ' . $name . ', skip');
            exit(0);
        }
        return false;
    }
    if (is_string($token)) {
        register_shutdown_function(function () use ($name, $token) {
            if (function_exists('sea_redis_unlock')) {
                sea_redis_unlock('meili:worker:' . $name, $token);
            }
        });
    }
    return $token;
}

$action = isset($argv[1]) ? trim((string)$argv[1]) : 'sync';
$arg2 = isset($argv[2]) ? trim((string)$argv[2]) : '';
$cfg = meili_config_read();
$host = meili_base_url($cfg);
if ($host === '') {
    meili_cli_fail('服务地址未配置');
}

if ($action === 'setup') {
    meili_cli_lock_acquire('maintenance', 600);
    $res = meili_setup_indexes($cfg, null, 'meili_cli_log');
    if (!$res['ok']) {
        meili_cli_fail($res['error']);
    }
    meili_cli_log('index setup complete');
    exit(0);
}

if ($action === 'reindex') {
    if (meili_cli_lock_acquire('maintenance', 1800, false) === false) {
        meili_cli_fail('maintenance lock busy');
    }
    $target = $arg2 !== '' ? $arg2 : 'all';
    $targets = $target === 'all' ? meili_queue_doc_types() : array($target);
    $setup = meili_setup_indexes($cfg, null, 'meili_cli_log');
    if (!$setup['ok']) {
        meili_cli_fail($setup['error']);
    }
    foreach ($targets as $uid) {
        meili_cli_log('reindex start: ' . $uid);
        $res = meili_reindex_index($uid, $cfg, 'meili_cli_log');
        if (!$res['ok']) {
            meili_cli_fail($uid . ': ' . $res['error']);
        }
        if (function_exists('redis_opt_bump_version')) {
            redis_opt_bump_version($uid);
        }
        meili_cli_log('reindex done: ' . $uid . ' (' . intval($res['count']) . ' docs)');
    }
    exit(0);
}

if ($action === 'sync') {
    meili_cli_lock_acquire('sync', 900);
    $limit = $arg2 !== '' ? intval($arg2) : 500;
    if ($limit < 1) {
        $limit = 500;
    }
    $total = array('processed' => 0, 'upserts' => 0, 'deletes' => 0, 'failed' => 0);
    for ($i = 0; $i < 500; $i++) {
        $stats = meili_sync_process_queue($limit);
        $total['processed'] += $stats['processed'];
        $total['upserts'] += $stats['upserts'];
        $total['deletes'] += $stats['deletes'];
        $total['failed'] += $stats['failed'];
        if ($stats['processed'] > 0 || $stats['failed'] > 0) {
            meili_cli_log('batch: processed=' . $stats['processed'] . ' upserts=' . $stats['upserts'] . ' deletes=' . $stats['deletes'] . ' failed=' . $stats['failed'] . ' remaining=' . $stats['remaining']);
        }
        if ($stats['error'] !== '' && $stats['processed'] === 0) {
            if ($stats['circuit_open']) {
                meili_cli_log('circuit open, stop');
            } else {
                meili_cli_log('stop: ' . $stats['error']);
            }
            break;
        }
        if ($stats['remaining'] <= 0) {
            break;
        }
        if ($stats['processed'] <= 0) {
            break;
        }
    }
    meili_cli_log('sync summary: processed=' . $total['processed'] . ' upserts=' . $total['upserts'] . ' deletes=' . $total['deletes'] . ' failed=' . $total['failed'] . ' remaining=' . meili_queue_count());

    // 每日对账：检查 MySQL 与索引文档差异，自动补齐缺失/清理多余文档
    $stateFile = meili_data_dir() . '/admin/meiliserach_reconcile.php';
    $lastReconcile = 0;
    if (is_file($stateFile)) {
        $rawState = @file_get_contents($stateFile);
        if (is_string($rawState)) {
            $pos = strpos($rawState, '{');
            if ($pos !== false) {
                $decodedState = json_decode(substr($rawState, $pos), true);
                if (is_array($decodedState) && isset($decodedState['last'])) {
                    $lastReconcile = intval($decodedState['last']);
                }
            }
        }
    }
    if ($total['failed'] === 0 && time() - $lastReconcile >= 86400 && !meili_circuit_is_open()) {
        $recLock = function_exists('sea_redis_lock') ? sea_redis_lock('meili:worker:maintenance', 1200) : true;
        if ($recLock === false) {
            meili_cli_log('daily reconcile skipped: maintenance lock busy');
        } else {
            meili_cli_log('daily reconcile start');
            $allOk = true;
            foreach (meili_queue_doc_types() as $uid) {
                $rec = meili_reconcile_index($uid, $cfg);
                if ($rec['ok']) {
                    meili_cli_log('reconcile ' . $uid . ': db=' . $rec['db'] . ' index=' . $rec['index'] . ' missing=' . $rec['missing'] . ' extra=' . $rec['extra']);
                } else {
                    $allOk = false;
                    meili_cli_log('reconcile ' . $uid . ' failed: ' . $rec['error']);
                }
            }
            if ($allOk) {
                @file_put_contents($stateFile, "<?php exit; ?>\n" . json_encode(array('last' => time())));
            }
            if (is_string($recLock)) {
                sea_redis_unlock('meili:worker:maintenance', $recLock);
            }
        }
    }
    exit($total['failed'] > 0 ? 2 : 0);
}

if ($action === 'autosync') {
    $limit = $arg2 !== '' ? intval($arg2) : 200;
    if ($limit < 1) {
        $limit = 200;
    }
    $res = meili_auto_sync_run($limit, 'system');
    if (empty($res['ran'])) {
        meili_cli_log('autosync skipped: ' . ($res['skipped'] !== '' ? $res['skipped'] : 'unknown'));
        exit(0);
    }
    meili_cli_log('autosync done: processed=' . intval($res['processed']) . ' upserts=' . intval($res['upserts']) . ' deletes=' . intval($res['deletes']) . ' failed=' . intval($res['failed']) . ' remaining=' . intval($res['remaining']) . ' reconciled=' . (!empty($res['reconciled']) ? 'yes' : 'no') . ($res['error'] !== '' ? ' error=' . $res['error'] : ''));
    exit((intval($res['failed']) > 0 || $res['error'] !== '') ? 2 : 0);
}

if ($action === 'reconcile') {
    meili_cli_lock_acquire('maintenance', 1200);
    $target = $arg2 !== '' ? $arg2 : 'all';
    $targets = $target === 'all' ? meili_queue_doc_types() : array($target);
    $failed = false;
    foreach ($targets as $uid) {
        $res = meili_reconcile_index($uid, $cfg);
        if (!$res['ok']) {
            meili_cli_log($uid . ': ' . $res['error']);
            $failed = true;
            continue;
        }
        meili_cli_log($uid . ': db=' . $res['db'] . ' index=' . $res['index'] . ' missing=' . $res['missing'] . ' extra=' . $res['extra']);
    }
    exit($failed ? 1 : 0);
}

if ($action === 'status') {
    $enabled = (isset($cfg['enabled']) ? $cfg['enabled'] : 'off') === 'on' ? 'on' : 'off';
    $circuit = meili_circuit_read();
    meili_cli_log('enabled=' . $enabled . ' host=' . $host . ' circuit_open=' . (meili_circuit_is_open() ? 'yes' : 'no') . ' circuit_fail=' . intval($circuit['fail']) . ' queue_pending=' . meili_queue_count());
    foreach (meili_queue_doc_types() as $uid) {
        $res = meili_http_request($cfg, 'GET', '/indexes/' . rawurlencode($uid) . '/stats');
        if ($res['ok'] && is_array($res['data'])) {
            meili_cli_log($uid . ': docs=' . intval(isset($res['data']['numberOfDocuments']) ? $res['data']['numberOfDocuments'] : 0) . ' indexing=' . (!empty($res['data']['isIndexing']) ? 'yes' : 'no'));
        } else {
            meili_cli_log($uid . ': ' . ($res['error'] !== '' ? $res['error'] : 'unavailable'));
        }
    }
    exit(0);
}

if ($action === 'reset_circuit') {
    meili_circuit_success();
    meili_cli_log('circuit reset');
    exit(0);
}

meili_cli_fail('unknown action: ' . $action);

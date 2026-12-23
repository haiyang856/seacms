<?php
/**
 * Meilisearch 搜索服务层：索引定义、文档构建、查询封装、熔断、同步队列与全量重建。
 * MySQL 始终是唯一事实来源；Meilisearch 仅用于加速检索、筛选、排序和计数。
 */
require_once __DIR__ . '/meiliserach.php';
require_once __DIR__ . '/redis.func.php';

/* ============================ 熔断与配置 ============================ */

function meili_channel_is_enabled(array $cfg, $channel)
{
    if ((isset($cfg['enabled']) ? $cfg['enabled'] : 'off') !== 'on') {
        return false;
    }
    $key = 'channel_' . $channel;
    return !isset($cfg[$key]) || $cfg[$key] === 'on';
}

function meili_circuit_file()
{
    return meili_data_dir() . '/admin/meiliserach_circuit.php';
}

function meili_circuit_state_default()
{
    return array('fail' => 0, 'open_until' => 0, 'last_error' => '', 'updated' => 0);
}

function meili_circuit_normalize($data, $state)
{
    if (!is_array($data)) {
        return $state;
    }
    foreach (array_keys($state) as $key) {
        if (isset($data[$key])) {
            $state[$key] = $key === 'last_error' ? (string)$data[$key] : intval($data[$key]);
        }
    }
    return $state;
}

function meili_circuit_redis_active()
{
    return function_exists('redis_opt_active') && redis_opt_active('circuit_shared');
}

function meili_circuit_read()
{
    $state = meili_circuit_state_default();
    if (meili_circuit_redis_active()) {
        $raw = sea_redis_get(redis_opt_key_prefix() . 'meili:circuit');
        if (is_string($raw) && $raw !== '') {
            $data = json_decode($raw, true);
            if (is_array($data)) {
                return meili_circuit_normalize($data, $state);
            }
        }
    }
    $file = meili_circuit_file();
    if (!is_file($file)) {
        return $state;
    }
    $raw = @file_get_contents($file);
    if (!is_string($raw)) {
        return $state;
    }
    $pos = strpos($raw, '{');
    if ($pos === false) {
        return $state;
    }
    $data = json_decode(substr($raw, $pos), true);
    if (!is_array($data)) {
        return $state;
    }
    foreach (array_keys($state) as $key) {
        if (isset($data[$key])) {
            $state[$key] = $key === 'last_error' ? (string)$data[$key] : intval($data[$key]);
        }
    }
    return $state;
}

function meili_circuit_mutate($callback)
{
    if (meili_circuit_redis_active()) {
        $key = redis_opt_key_prefix() . 'meili:circuit';
        $lock = sea_redis_lock('meili:circuit', 5);
        if ($lock === false) {
            return null;
        }
        $state = meili_circuit_read();
        $state = $callback($state);
        $ok = sea_redis_set($key, json_encode($state, JSON_UNESCAPED_UNICODE), 0);
        if (is_string($lock)) {
            sea_redis_unlock('meili:circuit', $lock);
        }
        if ($ok) {
            return $state;
        }
    }
    $file = meili_circuit_file();
    $fp = @fopen($file, 'c+');
    if (!$fp) {
        return null;
    }
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        return null;
    }
    $raw = stream_get_contents($fp);
    $state = array('fail' => 0, 'open_until' => 0, 'last_error' => '', 'updated' => 0);
    if (is_string($raw)) {
        $pos = strpos($raw, '{');
        if ($pos !== false) {
            $data = json_decode(substr($raw, $pos), true);
            if (is_array($data)) {
                foreach (array_keys($state) as $key) {
                    if (isset($data[$key])) {
                        $state[$key] = $key === 'last_error' ? (string)$data[$key] : intval($data[$key]);
                    }
                }
            }
        }
    }
    $state = $callback($state);
    $content = "<?php exit; ?>\n" . json_encode($state, JSON_UNESCAPED_UNICODE);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, $content);
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return $state;
}

function meili_circuit_is_open()
{
    $state = meili_circuit_read();
    return intval($state['open_until']) > time();
}

function meili_circuit_failure($error = '')
{
    $cfg = meili_config_read();
    $threshold = max(1, intval(isset($cfg['circuit_fail_threshold']) ? $cfg['circuit_fail_threshold'] : 5));
    $cooldown = max(1, intval(isset($cfg['circuit_cooldown_seconds']) ? $cfg['circuit_cooldown_seconds'] : 60));
    meili_circuit_mutate(function ($state) use ($threshold, $cooldown, $error) {
        $state['fail'] = intval($state['fail']) + 1;
        $state['last_error'] = (string)$error;
        $state['updated'] = time();
        if ($state['fail'] >= $threshold) {
            $state['open_until'] = time() + $cooldown;
            $state['fail'] = 0;
        }
        return $state;
    });
}

function meili_circuit_success()
{
    $state = meili_circuit_read();
    if (intval($state['fail']) === 0 && intval($state['open_until']) === 0 && $state['last_error'] === '') {
        return;
    }
    meili_circuit_mutate(function ($state) {
        $state['fail'] = 0;
        $state['open_until'] = 0;
        $state['last_error'] = '';
        $state['updated'] = time();
        return $state;
    });
}

function meili_service_request(array $cfg, $method, $path, $body = null, $timeoutMs = null, $trackCircuit = true)
{
    $res = meili_http_request($cfg, $method, $path, $body, $timeoutMs);
    if ($trackCircuit) {
        if ($res['ok']) {
            meili_circuit_success();
        } elseif (intval($res['status']) === 0 || intval($res['status']) >= 500) {
            meili_circuit_failure($res['error']);
        }
    }
    return $res;
}

/* ============================ 索引定义 ============================ */

function meili_max_total_hits()
{
    $cfg = meili_config_read();
    $value = isset($cfg['max_total_hits']) ? intval($cfg['max_total_hits']) : 500000;
    return $value > 0 ? $value : 500000;
}

function meili_index_definitions()
{
    return array(
        'videos' => array(
            'primary_key' => 'v_id',
            'settings' => array(
                'searchableAttributes' => array('v_name', 'v_actor', 'v_director', 'v_nickname', 'v_tags', 'v_enname', 'pinyin_initials'),
                'filterableAttributes' => array(
                    'v_id', 'v_recycled', 'type_ids', 'v_publishyear', 'v_letter', 'v_publisharea', 'v_lang',
                    'jq_list', 'is_finished', 'is_paid', 'v_ver', 'v_commend', 'v_topic', 'v_isunion',
                    'has_psd', 'has_pic', 'pic_err', 'playfrom_list', 'downfrom_list', 'has_play',
                    'has_down', 'playfrom_empty', 'reweek_list'
                ),
                'sortableAttributes' => array(
                    'v_addtime', 'v_id', 'v_hit', 'v_dayhit', 'v_weekhit', 'v_monthhit', 'v_score', 'score_avg',
                    'v_commend', 'v_digg', 'v_douban', 'v_mtime', 'v_imdb', 'v_publishyear'
                ),
                'displayedAttributes' => array('v_id', 'v_name'),
                'typoTolerance' => array('enabled' => false),
                'pagination' => array('maxTotalHits' => meili_max_total_hits()),
            ),
        ),
        'news' => array(
            'primary_key' => 'n_id',
            'settings' => array(
                'searchableAttributes' => array('n_title', 'n_keyword', 'n_author', 'n_from', 'n_outline', 'n_entitle'),
                'filterableAttributes' => array(
                    'n_recycled', 'tid', 'n_letter', 'n_commend', 'n_keyword',
                    'n_addtime', 'has_pic', 'pic_err'
                ),
                'sortableAttributes' => array('n_id', 'n_addtime', 'n_hit', 'n_digg', 'n_commend', 'n_letter', 'n_title'),
                'displayedAttributes' => array('n_id', 'n_title'),
                'typoTolerance' => array('enabled' => false),
                'pagination' => array('maxTotalHits' => meili_max_total_hits()),
            ),
        ),
        'credits' => array(
            'primary_key' => 'id',
            'settings' => array(
                'searchableAttributes' => array('name', 'uniqname', 'ename'),
                'filterableAttributes' => array('ischeck', 'type'),
                'sortableAttributes' => array('id', 'type'),
                'displayedAttributes' => array('id', 'name', 'uniqname', 'ename', 'type', 'ischeck'),
                'typoTolerance' => array('enabled' => false),
                'pagination' => array('maxTotalHits' => meili_max_total_hits()),
            ),
        ),
        'danmaku' => array(
            'primary_key' => 'id',
            'settings' => array(
                'searchableAttributes' => array('text', 'user'),
                'filterableAttributes' => array('status', 'vid', 'hidden_reason'),
                'sortableAttributes' => array('id', 'time'),
                'displayedAttributes' => array('id', 'text', 'user', 'status', 'vid', 'hidden_reason', 'time'),
                'typoTolerance' => array('enabled' => false),
                'pagination' => array('maxTotalHits' => meili_max_total_hits()),
            ),
        ),
        'comments' => array(
            'primary_key' => 'id',
            'settings' => array(
                'searchableAttributes' => array('msg'),
                'filterableAttributes' => array('m_type', 'ischeck', 'vid', 'report_hidden'),
                'sortableAttributes' => array('id', 'dtime'),
                'displayedAttributes' => array('id', 'msg', 'm_type', 'ischeck', 'vid', 'report_hidden', 'dtime'),
                'typoTolerance' => array('enabled' => false),
                'pagination' => array('maxTotalHits' => meili_max_total_hits()),
            ),
        ),
        'members' => array(
            'primary_key' => 'id',
            'settings' => array(
                'searchableAttributes' => array('username'),
                'filterableAttributes' => array('gid', 'state'),
                'sortableAttributes' => array('id', 'regtime'),
                'displayedAttributes' => array('id', 'username'),
                'typoTolerance' => array('enabled' => false),
                'pagination' => array('maxTotalHits' => meili_max_total_hits()),
            ),
        ),
        'cck' => array(
            'primary_key' => 'id',
            'settings' => array(
                'searchableAttributes' => array('ckey'),
                'filterableAttributes' => array('status', 'rtype', 'climit'),
                'sortableAttributes' => array('id'),
                'displayedAttributes' => array('id', 'ckey'),
                'typoTolerance' => array('enabled' => false),
                'pagination' => array('maxTotalHits' => meili_max_total_hits()),
            ),
        ),
        'paylog' => array(
            'primary_key' => 'id',
            'settings' => array(
                'searchableAttributes' => array('uname'),
                'filterableAttributes' => array('rtype', 'channel', 'status', 'uid', 'addtime'),
                'sortableAttributes' => array('id', 'addtime'),
                'displayedAttributes' => array('id', 'uname'),
                'typoTolerance' => array('enabled' => false),
                'pagination' => array('maxTotalHits' => meili_max_total_hits()),
            ),
        ),
        'dist_user' => array(
            'primary_key' => 'uid',
            'settings' => array(
                'searchableAttributes' => array('username', 'invite_code'),
                'filterableAttributes' => array('status', 'grade'),
                'sortableAttributes' => array('uid', 'create_time'),
                'displayedAttributes' => array('uid', 'username'),
                'typoTolerance' => array('enabled' => false),
                'pagination' => array('maxTotalHits' => meili_max_total_hits()),
            ),
        ),
        'dist_commission' => array(
            'primary_key' => 'id',
            'settings' => array(
                'searchableAttributes' => array('order_no', 'username'),
                'filterableAttributes' => array('status', 'level', 'uid', 'buyer_uid'),
                'sortableAttributes' => array('id', 'create_time', 'settle_time'),
                'displayedAttributes' => array('id', 'order_no'),
                'typoTolerance' => array('enabled' => false),
                'pagination' => array('maxTotalHits' => meili_max_total_hits()),
            ),
        ),
        'dist_withdraw' => array(
            'primary_key' => 'id',
            'settings' => array(
                'searchableAttributes' => array('withdraw_no', 'username'),
                'filterableAttributes' => array('status', 'channel', 'uid'),
                'sortableAttributes' => array('id', 'create_time'),
                'displayedAttributes' => array('id', 'withdraw_no'),
                'typoTolerance' => array('enabled' => false),
                'pagination' => array('maxTotalHits' => meili_max_total_hits()),
            ),
        ),
    );
}

function meili_wait_task(array $cfg, $taskUid, $timeoutSec = 60, $intervalMs = 100)
{
    $taskUid = intval($taskUid);
    if ($taskUid < 0) {
        return array('ok' => false, 'error' => '无效任务 UID');
    }
    $deadline = microtime(true) + max(1, intval($timeoutSec));
    do {
        $res = meili_http_request($cfg, 'GET', '/tasks/' . $taskUid, null, 5000);
        if (!$res['ok'] || !is_array($res['data'])) {
            return array('ok' => false, 'error' => $res['error'] !== '' ? $res['error'] : '查询任务失败');
        }
        $task = $res['data'];
        $status = isset($task['status']) ? (string)$task['status'] : '';
        if ($status === 'succeeded') {
            return array('ok' => true, 'task' => $task);
        }
        if ($status === 'failed' || $status === 'canceled') {
            $message = '';
            if (isset($task['error']) && is_array($task['error'])) {
                $message = isset($task['error']['message']) ? (string)$task['error']['message'] : '';
            }
            return array('ok' => false, 'error' => $message !== '' ? $message : ('任务状态：' . $status), 'task' => $task);
        }
        usleep(max(20, intval($intervalMs)) * 1000);
    } while (microtime(true) < $deadline);
    return array('ok' => false, 'error' => '等待任务超时');
}

function meili_index_exists(array $cfg, $uid)
{
    $res = meili_http_request($cfg, 'GET', '/indexes/' . rawurlencode($uid));
    return $res['ok'];
}

function meili_create_index(array $cfg, $uid, $primaryKey)
{
    $res = meili_http_request($cfg, 'POST', '/indexes', array('uid' => $uid, 'primaryKey' => $primaryKey));
    if (!$res['ok']) {
        $code = is_array($res['data']) && isset($res['data']['code']) ? (string)$res['data']['code'] : '';
        if (intval($res['status']) === 409 || $code === 'index_already_exists') {
            return array('ok' => true);
        }
        return array('ok' => false, 'error' => $res['error'] !== '' ? $res['error'] : '创建索引失败');
    }
    $taskUid = is_array($res['data']) && isset($res['data']['taskUid']) ? intval($res['data']['taskUid']) : -1;
    return meili_wait_task($cfg, $taskUid, 60);
}

function meili_apply_settings(array $cfg, $uid, array $settings)
{
    $res = meili_http_request($cfg, 'PATCH', '/indexes/' . rawurlencode($uid) . '/settings', $settings);
    if (!$res['ok']) {
        return array('ok' => false, 'error' => $res['error'] !== '' ? $res['error'] : '更新索引设置失败');
    }
    $taskUid = is_array($res['data']) && isset($res['data']['taskUid']) ? intval($res['data']['taskUid']) : -1;
    return meili_wait_task($cfg, $taskUid, 120);
}

function meili_ensure_index(array $cfg, $uid, array $definition, $log = null)
{
    if (!meili_index_exists($cfg, $uid)) {
        $created = meili_create_index($cfg, $uid, $definition['primary_key']);
        if (!$created['ok']) {
            return $created;
        }
        if ($log) {
            $log('created index ' . $uid);
        }
    }
    $settings = meili_apply_settings($cfg, $uid, $definition['settings']);
    if (!$settings['ok']) {
        return $settings;
    }
    if ($log) {
        $log('settings applied: ' . $uid);
    }
    return array('ok' => true);
}

function meili_delete_index_if_exists(array $cfg, $uid)
{
    if (!meili_index_exists($cfg, $uid)) {
        return array('ok' => true);
    }
    $res = meili_http_request($cfg, 'DELETE', '/indexes/' . rawurlencode($uid));
    if (!$res['ok']) {
        $code = is_array($res['data']) && isset($res['data']['code']) ? (string)$res['data']['code'] : '';
        if (intval($res['status']) === 404 || $code === 'index_not_found') {
            return array('ok' => true);
        }
        return array('ok' => false, 'error' => $res['error'] !== '' ? $res['error'] : '删除索引失败');
    }
    $taskUid = is_array($res['data']) && isset($res['data']['taskUid']) ? intval($res['data']['taskUid']) : -1;
    return meili_wait_task($cfg, $taskUid, 120);
}

function meili_swap_indexes(array $cfg, $first, $second)
{
    $res = meili_http_request($cfg, 'POST', '/swap-indexes', array(array('indexes' => array($first, $second))));
    if (!$res['ok']) {
        return array('ok' => false, 'error' => $res['error'] !== '' ? $res['error'] : '切换索引失败');
    }
    $taskUid = is_array($res['data']) && isset($res['data']['taskUid']) ? intval($res['data']['taskUid']) : -1;
    return meili_wait_task($cfg, $taskUid, 120);
}

function meili_setup_indexes(array $cfg, $only = null, $log = null)
{
    $defs = meili_index_definitions();
    $results = array();
    foreach ($defs as $uid => $def) {
        if ($only !== null && $uid !== $only) {
            continue;
        }
        $results[$uid] = meili_ensure_index($cfg, $uid, $def, $log);
        if (!$results[$uid]['ok']) {
            return array('ok' => false, 'error' => $uid . ': ' . $results[$uid]['error'], 'results' => $results);
        }
    }
    return array('ok' => true, 'results' => $results);
}

/* ============================ 文档构建 ============================ */

function meili_type_map($force = false)
{
    static $map = null;
    if ($map === null || $force) {
        $map = array();
        $prefix = meili_table_prefix();
        $rows = meili_db_fetch_all("SELECT tid,upid FROM `{$prefix}type`");
        foreach ($rows as $row) {
            $map[intval($row['tid'])] = intval($row['upid']);
        }
    }
    return $map;
}

function meili_type_ids($tid, $extratype, $map = null)
{
    if ($map === null) {
        $map = meili_type_map();
    }
    $ids = array();
    $tid = intval($tid);
    $guard = 0;
    while ($tid > 0 && $guard < 30) {
        $ids[$tid] = 1;
        if (!isset($map[$tid])) {
            break;
        }
        $upid = intval($map[$tid]);
        if ($upid <= 0 || isset($ids[$upid])) {
            break;
        }
        $tid = $upid;
        $guard++;
    }
    $extratype = (string)$extratype;
    if ($extratype !== '') {
        $parts = preg_split('/[^0-9]+/', $extratype);
        if (is_array($parts)) {
            foreach ($parts as $one) {
                $one = intval($one);
                if ($one > 0) {
                    $ids[$one] = 1;
                }
            }
        }
    }
    $out = array_keys($ids);
    sort($out, SORT_NUMERIC);
    return $out;
}

function meili_split_tokens($value)
{
    $value = trim((string)$value);
    if ($value === '') {
        return array();
    }
    $parts = preg_split('/[\s,，、\/|;；]+/u', $value);
    $out = array();
    if (is_array($parts)) {
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part !== '') {
                $out[$part] = 1;
            }
        }
    }
    return array_keys($out);
}

function meili_parse_playdata($body)
{
    $body = trim((string)$body);
    $froms = array();
    $emptyFrom = 0;
    if ($body !== '') {
        if (strncmp($body, '$$', 2) === 0) {
            $emptyFrom = 1;
        }
        $blocks = explode('$$$', $body);
        foreach ($blocks as $block) {
            $block = trim($block);
            if ($block === '') {
                continue;
            }
            $pos = strpos($block, '$$');
            $from = $pos === false ? $block : substr($block, 0, $pos);
            $from = trim($from);
            if ($from !== '') {
                $froms[$from] = 1;
            }
        }
    }
    return array('froms' => array_map('strval', array_keys($froms)), 'has' => $body !== '' ? 1 : 0, 'empty_from' => $emptyFrom);
}

function meili_pinyin_initials($title)
{
    static $ready = false;
    static $available = false;
    static $cache = array();
    $title = (string)$title;
    if (isset($cache[$title])) {
        return $cache[$title];
    }
    if (!$ready) {
        $ready = true;
        if (!function_exists('Pinyin')) {
            $file = dirname(__DIR__) . '/include/common.func.php';
            if (is_file($file)) {
                if (!defined('sea_INC')) {
                    define('sea_INC', dirname(__DIR__) . '/include');
                }
                @include_once $file;
            }
        }
        $available = function_exists('Pinyin');
    }
    if (!$available) {
        $cache[$title] = '';
        return '';
    }
    $previous = error_reporting(0);
    ob_start();
    try {
        $value = strtolower((string)Pinyin($title, true));
    } catch (Throwable $error) {
        $value = '';
    } finally {
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        error_reporting($previous);
    }
    $result = preg_replace('/[^a-z0-9]/', '', $value);
    if (!is_string($result)) {
        $result = '';
    }
    $cache[$title] = $result;
    return $result;
}

function meili_build_video_doc(array $row, $typeMap = null)
{
    if ($typeMap === null) {
        $typeMap = meili_type_map();
    }
    $scoreNum = intval(isset($row['v_scorenum']) ? $row['v_scorenum'] : 0);
    $scoreSum = floatval(isset($row['v_score']) ? $row['v_score'] : 0);
    if ($scoreNum === 1 && $scoreSum == 0.0) {
        $scoreNum = 0;
    }
    $scoreAvg = $scoreNum > 0 ? round($scoreSum / $scoreNum, 4) : 0;
    $play = meili_parse_playdata(isset($row['play_body']) ? $row['play_body'] : '');
    $down = meili_parse_playdata(isset($row['down_body']) ? $row['down_body'] : '');
    $name = isset($row['v_name']) ? (string)$row['v_name'] : '';
    $enname = strtolower(preg_replace('/[^a-z0-9]/i', '', isset($row['v_enname']) ? (string)$row['v_enname'] : ''));
    if (!is_string($enname)) {
        $enname = '';
    }
    $initials = meili_pinyin_initials($name);
    if ($initials === '') {
        $letter = strtolower(preg_replace('/[^a-z0-9]/i', '', isset($row['v_letter']) ? (string)$row['v_letter'] : ''));
        if (!is_string($letter)) {
            $letter = '';
        }
        $initials = $letter . $enname;
    }
    $psd = trim((string)(isset($row['v_psd']) ? $row['v_psd'] : ''));
    $pic = trim((string)(isset($row['v_pic']) ? $row['v_pic'] : ''));
    $picErr = (strlen($pic) >= 3 && strtolower(substr($pic, -3)) === 'err') ? 1 : 0;
    return array(
        'v_id' => intval(isset($row['v_id']) ? $row['v_id'] : 0),
        'v_name' => $name,
        'v_actor' => isset($row['v_actor']) ? (string)$row['v_actor'] : '',
        'v_director' => isset($row['v_director']) ? (string)$row['v_director'] : '',
        'v_nickname' => isset($row['v_nickname']) ? (string)$row['v_nickname'] : '',
        'v_tags' => isset($row['v_tags']) ? (string)$row['v_tags'] : '',
        'v_enname' => $enname,
        'pinyin_initials' => $initials,
        'v_recycled' => intval(isset($row['v_recycled']) ? $row['v_recycled'] : 0),
        'type_ids' => meili_type_ids(isset($row['tid']) ? $row['tid'] : 0, isset($row['v_extratype']) ? $row['v_extratype'] : '', $typeMap),
        'v_publishyear' => intval(isset($row['v_publishyear']) ? $row['v_publishyear'] : 0),
        'v_letter' => isset($row['v_letter']) ? (string)$row['v_letter'] : '',
        'v_publisharea' => isset($row['v_publisharea']) ? (string)$row['v_publisharea'] : '',
        'v_lang' => isset($row['v_lang']) ? (string)$row['v_lang'] : '',
        'jq_list' => meili_split_tokens(isset($row['v_jq']) ? $row['v_jq'] : ''),
        'is_finished' => intval(isset($row['v_state']) ? $row['v_state'] : 0) > 0 ? 1 : 0,
        'is_paid' => intval(isset($row['v_money']) ? $row['v_money'] : 0) !== 0 ? 1 : 0,
        'v_ver' => isset($row['v_ver']) ? (string)$row['v_ver'] : '',
        'v_commend' => intval(isset($row['v_commend']) ? $row['v_commend'] : 0),
        'v_topic' => intval(isset($row['v_topic']) ? $row['v_topic'] : 0),
        'v_isunion' => intval(isset($row['v_isunion']) ? $row['v_isunion'] : 0),
        'has_psd' => $psd !== '' ? 1 : 0,
        'has_pic' => $pic !== '' ? 1 : 0,
        'pic_err' => $picErr,
        'playfrom_list' => $play['froms'],
        'downfrom_list' => $down['froms'],
        'has_play' => intval($play['has']),
        'has_down' => intval($down['has']),
        'playfrom_empty' => intval($play['empty_from']),
        'reweek_list' => meili_split_tokens(isset($row['v_reweek']) ? $row['v_reweek'] : ''),
        'v_addtime' => intval(isset($row['v_addtime']) ? $row['v_addtime'] : 0),
        'v_hit' => intval(isset($row['v_hit']) ? $row['v_hit'] : 0),
        'v_dayhit' => intval(isset($row['v_dayhit']) ? $row['v_dayhit'] : 0),
        'v_weekhit' => intval(isset($row['v_weekhit']) ? $row['v_weekhit'] : 0),
        'v_monthhit' => intval(isset($row['v_monthhit']) ? $row['v_monthhit'] : 0),
        'v_score' => intval(isset($row['v_score']) ? $row['v_score'] : 0),
        'v_digg' => intval(isset($row['v_digg']) ? $row['v_digg'] : 0),
        'score_avg' => $scoreAvg,
        'v_douban' => floatval(isset($row['v_douban']) ? $row['v_douban'] : 0),
        'v_mtime' => floatval(isset($row['v_mtime']) ? $row['v_mtime'] : 0),
        'v_imdb' => floatval(isset($row['v_imdb']) ? $row['v_imdb'] : 0),
    );
}

function meili_build_news_doc(array $row)
{
    $pic = trim((string)(isset($row['n_pic']) ? $row['n_pic'] : ''));
    $picErr = (strpos($pic, '#err') !== false || (strlen($pic) >= 3 && strtolower(substr($pic, -3)) === 'err')) ? 1 : 0;
    return array(
        'n_id' => intval(isset($row['n_id']) ? $row['n_id'] : 0),
        'n_title' => isset($row['n_title']) ? (string)$row['n_title'] : '',
        'n_keyword' => isset($row['n_keyword']) ? (string)$row['n_keyword'] : '',
        'n_author' => isset($row['n_author']) ? (string)$row['n_author'] : '',
        'n_from' => isset($row['n_from']) ? (string)$row['n_from'] : '',
        'n_outline' => isset($row['n_outline']) ? (string)$row['n_outline'] : '',
        'n_entitle' => isset($row['n_entitle']) ? (string)$row['n_entitle'] : '',
        'tid' => intval(isset($row['tid']) ? $row['tid'] : 0),
        'n_recycled' => intval(isset($row['n_recycled']) ? $row['n_recycled'] : 0),
        'n_letter' => isset($row['n_letter']) ? (string)$row['n_letter'] : '',
        'n_commend' => intval(isset($row['n_commend']) ? $row['n_commend'] : 0),
        'n_addtime' => intval(isset($row['n_addtime']) ? $row['n_addtime'] : 0),
        'n_hit' => intval(isset($row['n_hit']) ? $row['n_hit'] : 0),
        'n_digg' => intval(isset($row['n_digg']) ? $row['n_digg'] : 0),
        'has_pic' => $pic !== '' ? 1 : 0,
        'pic_err' => $picErr,
    );
}

function meili_build_credit_doc(array $row)
{
    return array(
        'id' => intval(isset($row['id']) ? $row['id'] : 0),
        'name' => isset($row['name']) ? (string)$row['name'] : '',
        'uniqname' => isset($row['uniqname']) ? (string)$row['uniqname'] : '',
        'ename' => isset($row['ename']) ? (string)$row['ename'] : '',
        'type' => intval(isset($row['type']) ? $row['type'] : 0),
        'ischeck' => intval(isset($row['ischeck']) ? $row['ischeck'] : 0),
    );
}

function meili_build_danmaku_doc(array $row)
{
    return array(
        'id' => intval(isset($row['cid']) ? $row['cid'] : (isset($row['id']) ? $row['id'] : 0)),
        'text' => isset($row['text']) ? (string)$row['text'] : '',
        'user' => isset($row['user']) ? (string)$row['user'] : '',
        'status' => intval(isset($row['status']) ? $row['status'] : 0),
        'vid' => intval(isset($row['vid']) ? $row['vid'] : 0),
        'hidden_reason' => isset($row['hidden_reason']) ? (string)$row['hidden_reason'] : '',
        'time' => intval(isset($row['time']) ? $row['time'] : 0),
    );
}

function meili_build_comment_doc(array $row)
{
    return array(
        'id' => intval(isset($row['id']) ? $row['id'] : 0),
        'msg' => isset($row['msg']) ? (string)$row['msg'] : '',
        'm_type' => intval(isset($row['m_type']) ? $row['m_type'] : 0),
        'ischeck' => intval(isset($row['ischeck']) ? $row['ischeck'] : 0),
        'vid' => intval(isset($row['v_id']) ? $row['v_id'] : (isset($row['vid']) ? $row['vid'] : 0)),
        'report_hidden' => intval(isset($row['report_hidden']) ? $row['report_hidden'] : 0),
        'dtime' => intval(isset($row['dtime']) ? $row['dtime'] : 0),
    );
}

function meili_build_member_doc(array $row)
{
    return array(
        'id' => intval(isset($row['id']) ? $row['id'] : 0),
        'username' => isset($row['username']) ? (string)$row['username'] : '',
        'gid' => intval(isset($row['gid']) ? $row['gid'] : 0),
        'state' => intval(isset($row['state']) ? $row['state'] : 1),
        'regtime' => intval(isset($row['regtime']) ? $row['regtime'] : 0),
    );
}

function meili_build_cck_doc(array $row)
{
    return array(
        'id' => intval(isset($row['id']) ? $row['id'] : 0),
        'ckey' => isset($row['ckey']) ? (string)$row['ckey'] : '',
        'status' => isset($row['status']) ? (string)$row['status'] : '0',
        'rtype' => intval(isset($row['rtype']) ? $row['rtype'] : 0),
        'climit' => intval(isset($row['climit']) ? $row['climit'] : 0),
    );
}

function meili_build_paylog_doc(array $row)
{
    return array(
        'id' => intval(isset($row['id']) ? $row['id'] : 0),
        'uname' => isset($row['uname']) ? (string)$row['uname'] : '',
        'rtype' => intval(isset($row['rtype']) ? $row['rtype'] : 0),
        'channel' => isset($row['channel']) ? (string)$row['channel'] : '',
        'status' => intval(isset($row['status']) ? $row['status'] : 0),
        'uid' => intval(isset($row['uid']) ? $row['uid'] : 0),
        'addtime' => intval(isset($row['addtime']) ? $row['addtime'] : 0),
    );
}

function meili_build_dist_user_doc(array $row)
{
    return array(
        'uid' => intval(isset($row['uid']) ? $row['uid'] : 0),
        'username' => isset($row['username']) ? (string)$row['username'] : '',
        'invite_code' => isset($row['invite_code']) ? (string)$row['invite_code'] : '',
        'status' => intval(isset($row['status']) ? $row['status'] : 0),
        'grade' => intval(isset($row['grade']) ? $row['grade'] : 1),
        'create_time' => intval(isset($row['create_time']) ? $row['create_time'] : 0),
    );
}

function meili_build_dist_commission_doc(array $row)
{
    return array(
        'id' => intval(isset($row['id']) ? $row['id'] : 0),
        'order_no' => isset($row['order_no']) ? (string)$row['order_no'] : '',
        'username' => isset($row['username']) ? (string)$row['username'] : '',
        'status' => intval(isset($row['status']) ? $row['status'] : 0),
        'level' => intval(isset($row['level']) ? $row['level'] : 1),
        'uid' => intval(isset($row['uid']) ? $row['uid'] : 0),
        'buyer_uid' => intval(isset($row['buyer_uid']) ? $row['buyer_uid'] : 0),
        'create_time' => intval(isset($row['create_time']) ? $row['create_time'] : 0),
        'settle_time' => intval(isset($row['settle_time']) ? $row['settle_time'] : 0),
    );
}

function meili_build_dist_withdraw_doc(array $row)
{
    return array(
        'id' => intval(isset($row['id']) ? $row['id'] : 0),
        'withdraw_no' => isset($row['withdraw_no']) ? (string)$row['withdraw_no'] : '',
        'username' => isset($row['username']) ? (string)$row['username'] : '',
        'status' => intval(isset($row['status']) ? $row['status'] : 0),
        'channel' => isset($row['channel']) ? (string)$row['channel'] : '',
        'uid' => intval(isset($row['uid']) ? $row['uid'] : 0),
        'create_time' => intval(isset($row['create_time']) ? $row['create_time'] : 0),
    );
}

function meili_video_select_columns()
{
    return 'd.v_id,d.tid,d.v_name,d.v_actor,d.v_director,d.v_nickname,d.v_tags,d.v_enname,d.v_extratype,d.v_jq,d.v_reweek,'
        . 'd.v_publishyear,d.v_letter,d.v_publisharea,d.v_lang,d.v_ver,d.v_commend,d.v_topic,d.v_isunion,'
        . 'd.v_recycled,d.v_state,d.v_money,d.v_psd,d.v_pic,d.v_addtime,d.v_hit,d.v_dayhit,d.v_weekhit,d.v_monthhit,'
        . 'd.v_score,d.v_scorenum,d.v_digg,d.v_douban,d.v_mtime,d.v_imdb,p.body AS play_body,p.body1 AS down_body';
}

function meili_fetch_video_docs(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return array();
    }
    $prefix = meili_table_prefix();
    $sql = 'SELECT ' . meili_video_select_columns() . " FROM `{$prefix}data` d LEFT JOIN `{$prefix}playdata` p ON p.v_id=d.v_id WHERE d.v_id IN (" . implode(',', $ids) . ')';
    $rows = meili_db_fetch_all($sql);
    $map = meili_type_map();
    $out = array();
    foreach ($rows as $row) {
        $out[intval($row['v_id'])] = meili_build_video_doc($row, $map);
    }
    return $out;
}

function meili_news_select_columns()
{
    return 'n_id,tid,n_title,n_keyword,n_author,n_from,n_outline,n_entitle,n_recycled,n_letter,n_commend,n_addtime,n_hit,n_digg,n_pic';
}

function meili_fetch_news_docs(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return array();
    }
    $prefix = meili_table_prefix();
    $rows = meili_db_fetch_all('SELECT ' . meili_news_select_columns() . " FROM `{$prefix}news` WHERE n_id IN (" . implode(',', $ids) . ')');
    $out = array();
    foreach ($rows as $row) {
        $out[intval($row['n_id'])] = meili_build_news_doc($row);
    }
    return $out;
}

function meili_fetch_credit_docs(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return array();
    }
    $prefix = meili_table_prefix();
    $rows = meili_db_fetch_all("SELECT id,name,uniqname,ename,type,ischeck FROM `{$prefix}credits` WHERE id IN (" . implode(',', $ids) . ')');
    $out = array();
    foreach ($rows as $row) {
        $out[intval($row['id'])] = meili_build_credit_doc($row);
    }
    return $out;
}

function meili_fetch_danmaku_docs(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return array();
    }
    $prefix = meili_table_prefix();
    $rows = meili_db_fetch_all("SELECT cid,vid,text,user,status,hidden_reason,time FROM `{$prefix}danmaku_list` WHERE cid IN (" . implode(',', $ids) . ')');
    $out = array();
    foreach ($rows as $row) {
        $out[intval($row['cid'])] = meili_build_danmaku_doc($row);
    }
    return $out;
}

function meili_fetch_comment_docs(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return array();
    }
    $prefix = meili_table_prefix();
    $rows = meili_db_fetch_all("SELECT id,msg,m_type,ischeck,v_id,report_hidden,dtime FROM `{$prefix}comment` WHERE id IN (" . implode(',', $ids) . ')');
    $out = array();
    foreach ($rows as $row) {
        $out[intval($row['id'])] = meili_build_comment_doc($row);
    }
    return $out;
}

function meili_fetch_member_docs(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return array();
    }
    $prefix = meili_table_prefix();
    $rows = meili_db_fetch_all("SELECT id,username,gid,state,regtime FROM `{$prefix}member` WHERE id IN (" . implode(',', $ids) . ')');
    $out = array();
    foreach ($rows as $row) {
        $out[intval($row['id'])] = meili_build_member_doc($row);
    }
    return $out;
}

function meili_fetch_cck_docs(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return array();
    }
    $prefix = meili_table_prefix();
    $rows = meili_db_fetch_all("SELECT id,ckey,status,rtype,climit FROM `{$prefix}cck` WHERE id IN (" . implode(',', $ids) . ')');
    $out = array();
    foreach ($rows as $row) {
        $out[intval($row['id'])] = meili_build_cck_doc($row);
    }
    return $out;
}

function meili_fetch_paylog_docs(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return array();
    }
    $prefix = meili_table_prefix();
    $rows = meili_db_fetch_all("SELECT id,uname,rtype,channel,status,uid,addtime FROM `{$prefix}paylog` WHERE id IN (" . implode(',', $ids) . ')');
    $out = array();
    foreach ($rows as $row) {
        $out[intval($row['id'])] = meili_build_paylog_doc($row);
    }
    return $out;
}

function meili_fetch_dist_user_docs(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return array();
    }
    $prefix = meili_table_prefix();
    $rows = meili_db_fetch_all("SELECT u.uid,u.invite_code,u.status,u.grade,u.create_time,m.username FROM `{$prefix}dist_user` u LEFT JOIN `{$prefix}member` m ON m.id=u.uid WHERE u.uid IN (" . implode(',', $ids) . ')');
    $out = array();
    foreach ($rows as $row) {
        $out[intval($row['uid'])] = meili_build_dist_user_doc($row);
    }
    return $out;
}

function meili_fetch_dist_commission_docs(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return array();
    }
    $prefix = meili_table_prefix();
    $rows = meili_db_fetch_all("SELECT c.id,c.order_no,c.status,c.level,c.uid,c.buyer_uid,c.create_time,c.settle_time,m.username FROM `{$prefix}dist_commission` c LEFT JOIN `{$prefix}member` m ON m.id=c.uid WHERE c.id IN (" . implode(',', $ids) . ')');
    $out = array();
    foreach ($rows as $row) {
        $out[intval($row['id'])] = meili_build_dist_commission_doc($row);
    }
    return $out;
}

function meili_fetch_dist_withdraw_docs(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return array();
    }
    $prefix = meili_table_prefix();
    $rows = meili_db_fetch_all("SELECT w.id,w.withdraw_no,w.status,w.channel,w.uid,w.create_time,m.username FROM `{$prefix}dist_withdraw` w LEFT JOIN `{$prefix}member` m ON m.id=w.uid WHERE w.id IN (" . implode(',', $ids) . ')');
    $out = array();
    foreach ($rows as $row) {
        $out[intval($row['id'])] = meili_build_dist_withdraw_doc($row);
    }
    return $out;
}

/**
 * 按 docType 统一分发文档抓取，供单条同步与批量同步复用。
 */
function meili_fetch_docs_for_type($docType, array $ids)
{
    switch ($docType) {
        case 'videos':
            return meili_fetch_video_docs($ids);
        case 'news':
            return meili_fetch_news_docs($ids);
        case 'credits':
            return meili_fetch_credit_docs($ids);
        case 'danmaku':
            return meili_fetch_danmaku_docs($ids);
        case 'comments':
            return meili_fetch_comment_docs($ids);
        case 'members':
            return meili_fetch_member_docs($ids);
        case 'cck':
            return meili_fetch_cck_docs($ids);
        case 'paylog':
            return meili_fetch_paylog_docs($ids);
        case 'dist_user':
            return meili_fetch_dist_user_docs($ids);
        case 'dist_commission':
            return meili_fetch_dist_commission_docs($ids);
        case 'dist_withdraw':
            return meili_fetch_dist_withdraw_docs($ids);
    }
    return array();
}

/* ============================ 过滤与排序 ============================ */

function meili_filter_quote($value)
{
    return '"' . str_replace(array('\\', '"'), array('\\\\', '\\"'), (string)$value) . '"';
}

function meili_filter_eq($attribute, $value, $numeric = false)
{
    $attribute = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$attribute);
    if ($attribute === '') {
        return '';
    }
    if ($numeric) {
        return $attribute . ' = ' . intval($value);
    }
    return $attribute . ' = ' . meili_filter_quote($value);
}

function meili_filter_in($attribute, array $values, $numeric = false)
{
    $attribute = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$attribute);
    if ($attribute === '' || !$values) {
        return '';
    }
    $items = array();
    foreach ($values as $value) {
        $items[] = $numeric ? (string)intval($value) : meili_filter_quote($value);
    }
    return $attribute . ' IN [' . implode(', ', $items) . ']';
}

function meili_filter_not_in($attribute, array $values, $numeric = false)
{
    $attribute = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$attribute);
    if ($attribute === '' || !$values) {
        return '';
    }
    $items = array();
    foreach ($values as $value) {
        $items[] = $numeric ? (string)intval($value) : meili_filter_quote($value);
    }
    return $attribute . ' NOT IN [' . implode(', ', $items) . ']';
}

/**
 * 构建 videos 索引的 Meilisearch 过滤条件数组（各条件之间为 AND）。
 */
function meili_build_video_filters(array $filters)
{
    $out = array();
    foreach ($filters as $key => $value) {
        if ($value === null || $value === '') {
            continue;
        }
        switch ($key) {
            case 'recycled':
                $out[] = 'v_recycled = ' . intval($value);
                break;
            case 'v_id':
                if (is_array($value)) {
                    $value = array_map('intval', $value);
                    $out[] = meili_filter_in('v_id', $value, true);
                } else {
                    $out[] = 'v_id = ' . intval($value);
                }
                break;
            case 'type_ids':
                $out[] = 'type_ids = ' . intval($value);
                break;
            case 'type_ids_in':
                $value = array_map('intval', (array)$value);
                $out[] = meili_filter_in('type_ids', $value, true);
                break;
            case 'year':
                $out[] = 'v_publishyear = ' . intval($value);
                break;
            case 'year_not_in':
                $value = array_map('intval', (array)$value);
                $out[] = meili_filter_not_in('v_publishyear', $value, true);
                break;
            case 'letter':
                $out[] = meili_filter_eq('v_letter', $value);
                break;
            case 'letter_in':
                $out[] = meili_filter_in('v_letter', (array)$value);
                break;
            case 'area':
                $out[] = meili_filter_eq('v_publisharea', $value);
                break;
            case 'lang':
                $out[] = meili_filter_eq('v_lang', $value);
                break;
            case 'jq':
                $out[] = meili_filter_eq('jq_list', $value);
                break;
            case 'ver':
                $out[] = meili_filter_eq('v_ver', $value);
                break;
            case 'state':
                if ($value === 'l') {
                    $out[] = 'is_finished = 1';
                } elseif ($value === 'w') {
                    $out[] = 'is_finished = 0';
                }
                break;
            case 'money':
                if ($value === 's') {
                    $out[] = 'is_paid = 1';
                } elseif ($value === 'm') {
                    $out[] = 'is_paid = 0';
                }
                break;
            case 'is_finished':
                $out[] = 'is_finished = ' . intval($value);
                break;
            case 'is_paid':
                $out[] = 'is_paid = ' . intval($value);
                break;
            case 'commend':
                $out[] = 'v_commend = ' . intval($value);
                break;
            case 'commend_gt':
                $out[] = 'v_commend > ' . intval($value);
                break;
            case 'topic':
                $out[] = 'v_topic = ' . intval($value);
                break;
            case 'isunion':
                $out[] = 'v_isunion = ' . intval($value);
                break;
            case 'has_psd':
            case 'has_pic':
            case 'pic_err':
            case 'has_play':
            case 'has_down':
            case 'playfrom_empty':
                $out[] = $key . ' = ' . intval($value);
                break;
            case 'playfrom':
                $out[] = meili_filter_eq('playfrom_list', $value);
                break;
            case 'downfrom':
                $out[] = meili_filter_eq('downfrom_list', $value);
                break;
            case 'reweek':
                $out[] = meili_filter_eq('reweek_list', $value);
                break;
        }
    }
    $out = array_values(array_filter($out, function ($item) {
        return $item !== '';
    }));
    return $out;
}

function meili_video_sort($order)
{
    $order = trim((string)$order);
    $map = array(
        'time' => 'v_addtime:desc',
        'timeasc' => 'v_addtime:asc',
        'hit' => 'v_hit:desc',
        'hitasc' => 'v_hit:asc',
        'id' => 'v_id:desc',
        'idasc' => 'v_id:asc',
        'commend' => 'v_commend:desc',
        'commendasc' => 'v_commend:asc',
        'score' => 'v_score:desc',
        'scoreasc' => 'v_score:asc',
        'score_avg' => 'score_avg:desc',
        'score_avg_asc' => 'score_avg:asc',
        'digg' => 'v_digg:desc',
        'diggasc' => 'v_digg:asc',
        'hot' => 'v_hit:desc',
        'hotasc' => 'v_hit:asc',
        'douban' => 'v_douban:desc',
        'mtime' => 'v_mtime:desc',
        'imdb' => 'v_imdb:desc',
        'dayhit' => 'v_dayhit:desc',
        'dayhitasc' => 'v_dayhit:asc',
        'weekhit' => 'v_weekhit:desc',
        'weekhitasc' => 'v_weekhit:asc',
        'monthhit' => 'v_monthhit:desc',
        'monthhitasc' => 'v_monthhit:asc',
        'doubanasc' => 'v_douban:asc',
        'mtimeasc' => 'v_mtime:asc',
        'imdbasc' => 'v_imdb:asc',
        'year' => 'v_publishyear:desc',
        'yearasc' => 'v_publishyear:asc',
        'v_addtime' => 'v_addtime:desc',
        'v_addtimeasc' => 'v_addtime:asc',
        'v_id' => 'v_id:desc',
        'v_idasc' => 'v_id:asc',
        'v_hit' => 'v_hit:desc',
        'v_hitasc' => 'v_hit:asc',
        'v_commend' => 'v_commend:desc',
        'v_commendasc' => 'v_commend:asc',
        'v_score' => 'v_score:desc',
        'v_scoreasc' => 'v_score:asc',
        'v_digg' => 'v_digg:desc',
        'v_diggasc' => 'v_digg:asc',
        'v_hot' => 'v_hit:desc',
        'v_hotasc' => 'v_hit:asc',
        'v_dayhit' => 'v_dayhit:desc',
        'v_dayhitasc' => 'v_dayhit:asc',
        'v_weekhit' => 'v_weekhit:desc',
        'v_weekhitasc' => 'v_weekhit:asc',
        'v_monthhit' => 'v_monthhit:desc',
        'v_monthhitasc' => 'v_monthhit:asc',
        'v_douban' => 'v_douban:desc',
        'v_doubanasc' => 'v_douban:asc',
        'v_mtime' => 'v_mtime:desc',
        'v_mtimeasc' => 'v_mtime:asc',
        'v_imdb' => 'v_imdb:desc',
        'v_imdbasc' => 'v_imdb:asc',
        'v_publishyear' => 'v_publishyear:desc',
        'v_publishyearasc' => 'v_publishyear:asc',
    );
    return isset($map[$order]) ? $map[$order] : null;
}

/* ============================ 慢查询日志封装 ============================ */

function meili_record_fallback($channel, $keyword, $filterSummary, array $attempt, $resultCount, $startTime)
{
    if (empty($attempt['attempted'])) {
        return false;
    }
    $engineMs = isset($attempt['elapsed_ms']) ? intval($attempt['elapsed_ms']) : 0;
    $totalMs = (int)round((microtime(true) - floatval($startTime)) * 1000);
    return meili_slowlog_record($channel, $keyword, $filterSummary, 'mysql_fallback', $engineMs, $totalMs, $resultCount, true, !empty($attempt['circuit_open']));
}

function meili_slowlog_pending_set($channel, $keyword, $filterSummary, $engine, $processingMs, $resultCount, $isFallback, $isCircuitOpen, $startTime)
{
    $GLOBALS['meili_slowlog_pending'][$channel] = array(
        'channel' => (string)$channel,
        'keyword' => (string)$keyword,
        'filter_summary' => (string)$filterSummary,
        'engine' => (string)$engine,
        'processing_ms' => max(0, intval($processingMs)),
        'result_count' => max(0, intval($resultCount)),
        'is_fallback' => $isFallback ? true : false,
        'is_circuit_open' => $isCircuitOpen ? true : false,
        'start' => floatval($startTime),
    );
}

function meili_slowlog_pending_flush($channel)
{
    if (empty($GLOBALS['meili_slowlog_pending'][$channel])) {
        return false;
    }
    $pending = $GLOBALS['meili_slowlog_pending'][$channel];
    unset($GLOBALS['meili_slowlog_pending'][$channel]);
    $totalMs = (int)round((microtime(true) - floatval($pending['start'])) * 1000);
    return meili_slowlog_record(
        $pending['channel'],
        $pending['keyword'],
        $pending['filter_summary'],
        $pending['engine'],
        $pending['processing_ms'],
        $totalMs,
        $pending['result_count'],
        $pending['is_fallback'],
        $pending['is_circuit_open']
    );
}

/* ============================ 搜索查询 ============================ */

function meili_search_index(array $cfg, $uid, array $body, $timeoutMs = null)
{
    $res = meili_service_request($cfg, 'POST', '/indexes/' . rawurlencode($uid) . '/search', $body, $timeoutMs);
    if (!$res['ok']) {
        return array('ok' => false, 'error' => $res['error'], 'elapsed_ms' => $res['elapsed_ms'], 'status' => $res['status']);
    }
    $data = $res['data'];
    if (!is_array($data)) {
        return array('ok' => false, 'error' => '响应格式错误', 'elapsed_ms' => $res['elapsed_ms'], 'status' => $res['status']);
    }
    $hits = isset($data['hits']) && is_array($data['hits']) ? $data['hits'] : array();
    if (isset($data['totalHits'])) {
        $total = intval($data['totalHits']);
    } elseif (isset($data['estimatedTotalHits'])) {
        $total = intval($data['estimatedTotalHits']);
    } else {
        $total = count($hits);
    }
    return array(
        'ok' => true,
        'hits' => $hits,
        'total' => $total,
        'processing_ms' => isset($data['processingTimeMs']) ? intval($data['processingTimeMs']) : 0,
        'elapsed_ms' => $res['elapsed_ms'],
    );
}

function meili_cache_opt($key, $default = '')
{
    $opt = redis_opt_config_read();
    return isset($opt[$key]) ? (string)$opt[$key] : (string)$default;
}

function meili_cache_channel_allowed($channel)
{
    if (defined('sea_ADMIN_NO_REDIS') && sea_ADMIN_NO_REDIS) {
        return false;
    }
    $channels = meili_cache_opt('meili_cache_channels', 'site_index,video_search,filter,video_list,mobile,tv,news_search,news_list');
    $list = array_filter(array_map('trim', explode(',', $channels)));
    return in_array((string)$channel, $list, true);
}

function meili_cache_mode()
{
    $mode = meili_cache_opt('meili_cache_mode', 'full');
    if (!in_array($mode, array('off', 'ids', 'full'), true)) {
        $mode = 'full';
    }
    return $mode;
}

function meili_cache_ttl()
{
    if (function_exists('redis_opt_search_ttl')) {
        return redis_opt_search_ttl();
    }
    return 60;
}

function meili_cache_max_bytes()
{
    $bytes = intval(meili_cache_opt('meili_cache_max_bytes', '131072'));
    if ($bytes < 1024) {
        $bytes = 1024;
    }
    if ($bytes > 2097152) {
        $bytes = 2097152;
    }
    return $bytes;
}

function meili_cache_page_allowed($page, $pageSize)
{
    return intval($page) >= 1 && intval($page) <= 5 && intval($pageSize) >= 1 && intval($pageSize) <= 100;
}

function meili_cache_key($kind, $channel, $keyword, array $filters, $order, $page, $pageSize, array $options = array(), $extra = '', $versionScope = 'videos')
{
    $filters = array_values(array_filter($filters, function ($item) {
        return $item !== '' && $item !== null;
    }));
    sort($filters);
    $sort = isset($options['sort']) && is_array($options['sort']) ? array_values($options['sort']) : null;
    $attrs = !empty($options['attributes_to_search_on']) && is_array($options['attributes_to_search_on']) ? array_values($options['attributes_to_search_on']) : array();
    $strategy = isset($options['matching_strategy']) ? (string)$options['matching_strategy'] : (((string)$keyword !== '') ? 'all' : '');
    $signature = serialize(array(
        (string)$keyword,
        $filters,
        (string)$order,
        intval($page),
        intval($pageSize),
        $sort,
        $attrs,
        $strategy,
        (string)$extra,
    ));
    $version = function_exists('redis_opt_version') ? redis_opt_version($versionScope) : '1';
    return 'meili:' . $kind . ':' . preg_replace('/[^a-zA-Z0-9_]/', '', (string)$channel) . ':v' . $version . ':' . md5($signature);
}

/* ============================ 新闻搜索与缓存 ============================ */

function meili_build_news_filters(array $filters)
{
    $out = array();
    foreach ($filters as $key => $value) {
        if ($value === null || $value === '') {
            continue;
        }
        switch ($key) {
            case 'recycled':
                $out[] = 'n_recycled = ' . intval($value);
                break;
            case 'tid':
                if (is_array($value)) {
                    $value = array_values(array_filter(array_map('intval', $value)));
                    if ($value) {
                        $out[] = meili_filter_in('tid', $value, true);
                    }
                } else {
                    $out[] = 'tid = ' . intval($value);
                }
                break;
            case 'type_ids':
                $value = array_values(array_filter(array_map('intval', (array)$value)));
                if ($value) {
                    $out[] = meili_filter_in('tid', $value, true);
                }
                break;
            case 'n_id':
            case 'id_in':
                $value = array_values(array_filter(array_map('intval', (array)$value)));
                if ($value) {
                    $out[] = meili_filter_in('n_id', $value, true);
                }
                break;
            case 'letter':
                $out[] = meili_filter_eq('n_letter', strtoupper((string)$value));
                break;
            case 'letter_in':
                $value = array_values(array_filter(array_map('strval', (array)$value), function ($item) {
                    return $item !== '';
                }));
                if ($value) {
                    $out[] = meili_filter_in('n_letter', $value, false);
                }
                break;
            case 'commend':
                $out[] = 'n_commend = ' . intval($value);
                break;
            case 'commend_gt':
                $out[] = 'n_commend > ' . intval($value);
                break;
            case 'commend_in':
                $value = array_values(array_filter(array_map('intval', (array)$value)));
                if ($value) {
                    $out[] = meili_filter_in('n_commend', $value, true);
                }
                break;
            case 'n_keyword':
                $out[] = meili_filter_eq('n_keyword', (string)$value);
                break;
            case 'time_after':
                $out[] = 'n_addtime > ' . intval($value);
                break;
            case 'has_pic':
                $out[] = 'has_pic = ' . intval($value);
                break;
            case 'pic_err':
                $out[] = 'pic_err = ' . intval($value);
                break;
        }
    }
    return array_values(array_filter($out));
}

function meili_news_sort($order)
{
    switch ((string)$order) {
        case 'id':
            return 'n_id:desc';
        case 'idasc':
            return 'n_id:asc';
        case 'time':
            return 'n_addtime:desc';
        case 'timeasc':
            return 'n_addtime:asc';
        case 'hit':
        case 'hot':
            return 'n_hit:desc';
        case 'hitasc':
            return 'n_hit:asc';
        case 'digg':
            return 'n_digg:desc';
        case 'commend':
            return 'n_commend:desc';
        case 'name':
            return 'n_title:asc';
        case 'letter':
            return 'n_letter:asc';
    }
    return 'n_addtime:desc';
}

function meili_news_search_ids(array $cfg, $keyword, array $filters, $order, $page, $pageSize, array $options = array())
{
    $start = microtime(true);
    $result = array(
        'ok' => false,
        'ids' => array(),
        'total' => 0,
        'processing_ms' => 0,
        'elapsed_ms' => 0,
        'error' => '',
        'circuit_open' => false,
        'attempted' => false,
        'skipped' => false,
        'cache_hit' => false,
    );
    $channel = isset($options['channel']) ? (string)$options['channel'] : 'news_search';
    if (!meili_channel_is_enabled($cfg, $channel)) {
        $result['skipped'] = true;
        $result['error'] = 'channel_disabled';
        return $result;
    }
    $result['attempted'] = true;
    $page = max(1, intval($page));
    $pageSize = max(1, intval($pageSize));
    if (meili_circuit_is_open()) {
        $result['circuit_open'] = true;
        $result['error'] = 'circuit_open';
        return $result;
    }
    if (($page - 1) * $pageSize + $pageSize > meili_max_total_hits()) {
        $result['error'] = 'max_total_hits';
        return $result;
    }
    $filters = array_values(array_filter($filters, function ($item) {
        return $item !== '' && $item !== null;
    }));
    $filterSummary = isset($options['filter_summary']) ? (string)$options['filter_summary'] : implode(' AND ', $filters);
    $cacheChannel = isset($options['cache_channel']) ? (string)$options['cache_channel'] : $channel;
    $cacheMode = meili_cache_mode();
    $cacheEnabled = function_exists('redis_opt_active')
        && redis_opt_active('meili_cache_enabled')
        && $cacheMode !== 'off'
        && meili_cache_channel_allowed($cacheChannel)
        && meili_cache_page_allowed($page, $pageSize);
    $cacheKey = '';
    if ($cacheEnabled) {
        $cacheKey = meili_cache_key('news_ids', $cacheChannel, $keyword, $filters, $order, $page, $pageSize, $options, '', 'news');
        $cached = redis_opt_cache_get($cacheKey, $cacheFound);
        if ($cacheFound && is_array($cached) && isset($cached['ids']) && isset($cached['total'])) {
            $ids = array_values(array_map('intval', (array)$cached['ids']));
            $totalMs = (int)round((microtime(true) - $start) * 1000);
            meili_slowlog_record($channel, $keyword, $filterSummary, 'meili_cache', 0, $totalMs, count($ids), false, false);
            $result['ok'] = true;
            $result['ids'] = $ids;
            $result['total'] = intval($cached['total']);
            $result['processing_ms'] = 0;
            $result['cache_hit'] = true;
            return $result;
        }
    }
    $body = array(
        'q' => (string)$keyword,
        'page' => $page,
        'hitsPerPage' => $pageSize,
        'attributesToRetrieve' => array('n_id'),
    );
    if ($filters) {
        $body['filter'] = $filters;
    }
    $sort = isset($options['sort']) && is_array($options['sort']) ? $options['sort'] : array(meili_news_sort($order), 'n_id:desc');
    $body['sort'] = array_values(array_unique($sort));
    if (!empty($options['attributes_to_search_on'])) {
        $body['attributesToSearchOn'] = array_values($options['attributes_to_search_on']);
    }
    if (!empty($options['matching_strategy'])) {
        $body['matchingStrategy'] = (string)$options['matching_strategy'];
    } elseif ((string)$keyword !== '') {
        $body['matchingStrategy'] = 'all';
    }
    $timeoutMs = isset($options['timeout_ms']) ? intval($options['timeout_ms']) : null;
    $res = meili_search_index($cfg, 'news', $body, $timeoutMs);
    $result['elapsed_ms'] = intval($res['elapsed_ms']);
    if (!$res['ok']) {
        $result['error'] = $res['error'] !== '' ? $res['error'] : '搜索失败';
        return $result;
    }
    $ids = array();
    foreach ($res['hits'] as $hit) {
        if (is_array($hit) && isset($hit['n_id'])) {
            $ids[] = intval($hit['n_id']);
        }
    }
    $totalMs = (int)round((microtime(true) - $start) * 1000);
    meili_slowlog_record($channel, $keyword, $filterSummary, 'meili', intval($res['processing_ms']), $totalMs, count($ids), false, false);
    $result['ok'] = true;
    $result['ids'] = $ids;
    $result['total'] = intval($res['total']);
    $result['processing_ms'] = intval($res['processing_ms']);
    if ($cacheEnabled && $cacheKey !== '') {
        $payload = array('ids' => $ids, 'total' => $result['total']);
        if (strlen(serialize($payload)) <= meili_cache_max_bytes()) {
            redis_opt_cache_set($cacheKey, $payload, meili_cache_ttl());
        }
    }
    return $result;
}

function meili_news_cache_ttl()
{
    if (function_exists('redis_opt_meta_ttl')) {
        return redis_opt_meta_ttl();
    }
    return 300;
}

/**
 * 读取新闻详情行（Redis 缓存，随 news 版本号失效）。
 */
function meili_news_detail_row($id)
{
    $id = intval($id);
    if ($id <= 0) {
        return null;
    }
    $cacheEnabled = meili_cache_channel_allowed('news_list') && function_exists('redis_opt_active') && redis_opt_active('list_cache_enabled') && function_exists('redis_opt_cache_get');
    $cacheKey = '';
    if ($cacheEnabled) {
        $ver = function_exists('redis_opt_version') ? redis_opt_version('news') : '1';
        $cacheKey = 'news:detail:v' . $ver . ':' . $id;
        $cached = redis_opt_cache_get($cacheKey, $found);
        if ($found && is_array($cached) && isset($cached['n_id'])) {
            return $cached;
        }
    }
    $prefix = meili_table_prefix();
    $rows = meili_db_fetch_all("SELECT * FROM `{$prefix}news` WHERE n_id=$id LIMIT 1");
    $row = isset($rows[0]) && is_array($rows[0]) ? $rows[0] : null;
    if ($row && $cacheEnabled && $cacheKey !== '') {
        if (strlen(serialize($row)) <= meili_cache_max_bytes()) {
            $detailTtl = function_exists('redis_opt_list_ttl') ? redis_opt_list_ttl() : 300;
            redis_opt_cache_set($cacheKey, $row, $detailTtl);
        }
    }
    return $row;
}

function meili_video_search_ids(array $cfg, $keyword, array $filters, $order, $page, $pageSize, array $options = array())
{
    $start = microtime(true);
    $result = array(
        'ok' => false,
        'ids' => array(),
        'total' => 0,
        'processing_ms' => 0,
        'elapsed_ms' => 0,
        'error' => '',
        'circuit_open' => false,
        'attempted' => false,
        'skipped' => false,
        'cache_hit' => false,
    );
    $channel = isset($options['channel']) ? (string)$options['channel'] : 'video_search';
    if (!meili_channel_is_enabled($cfg, $channel)) {
        $result['skipped'] = true;
        $result['error'] = 'channel_disabled';
        return $result;
    }
    $result['attempted'] = true;
    $page = max(1, intval($page));
    $pageSize = max(1, intval($pageSize));
    if (meili_circuit_is_open()) {
        $result['circuit_open'] = true;
        $result['error'] = 'circuit_open';
        return $result;
    }
    if (($page - 1) * $pageSize + $pageSize > meili_max_total_hits()) {
        $result['error'] = 'max_total_hits';
        return $result;
    }
    $filters = array_values(array_filter($filters, function ($item) {
        return $item !== '' && $item !== null;
    }));
    $filterSummary = isset($options['filter_summary']) ? (string)$options['filter_summary'] : implode(' AND ', $filters);
    $cacheMode = meili_cache_mode();
    $cacheEnabled = function_exists('redis_opt_active')
        && redis_opt_active('meili_cache_enabled')
        && $cacheMode !== 'off'
        && meili_cache_channel_allowed($channel)
        && meili_cache_page_allowed($page, $pageSize);
    $cacheKey = '';
    if ($cacheEnabled) {
        $cacheKey = meili_cache_key('ids', $channel, $keyword, $filters, $order, $page, $pageSize, $options);
        $cached = redis_opt_cache_get($cacheKey, $cacheFound);
        if ($cacheFound && is_array($cached) && isset($cached['ids']) && isset($cached['total'])) {
            $result['ok'] = true;
            $result['ids'] = array_values(array_map('intval', (array)$cached['ids']));
            $result['total'] = intval($cached['total']);
            $result['processing_ms'] = 0;
            $result['cache_hit'] = true;
            $totalMs = (int)round((microtime(true) - $start) * 1000);
            meili_slowlog_record($channel, $keyword, $filterSummary, 'meili_cache', 0, $totalMs, count($result['ids']), false, false);
            return $result;
        }
    }
    $body = array(
        'q' => (string)$keyword,
        'page' => $page,
        'hitsPerPage' => $pageSize,
        'attributesToRetrieve' => array('v_id'),
    );
    if ($filters) {
        $body['filter'] = $filters;
    }
    $sort = isset($options['sort']) && is_array($options['sort']) ? $options['sort'] : null;
    if ($sort === null) {
        $mapped = meili_video_sort($order);
        if ($mapped !== null) {
            $sort = array($mapped);
        }
    }
    if ($sort) {
        $body['sort'] = array_values($sort);
    }
    if (!empty($options['attributes_to_search_on'])) {
        $body['attributesToSearchOn'] = array_values($options['attributes_to_search_on']);
    }
    if (!empty($options['matching_strategy'])) {
        $body['matchingStrategy'] = (string)$options['matching_strategy'];
    } elseif ((string)$keyword !== '') {
        $body['matchingStrategy'] = 'all';
    }
    $timeoutMs = isset($options['timeout_ms']) ? intval($options['timeout_ms']) : null;
    $res = meili_search_index($cfg, 'videos', $body, $timeoutMs);
    $result['elapsed_ms'] = intval($res['elapsed_ms']);
    if (!$res['ok']) {
        $result['error'] = $res['error'] !== '' ? $res['error'] : '搜索失败';
        return $result;
    }
    $ids = array();
    foreach ($res['hits'] as $hit) {
        if (is_array($hit) && isset($hit['v_id'])) {
            $ids[] = intval($hit['v_id']);
        }
    }
    $result['ok'] = true;
    $result['ids'] = $ids;
    $result['total'] = intval($res['total']);
    $result['processing_ms'] = intval($res['processing_ms']);
    $totalMs = (int)round((microtime(true) - $start) * 1000);
    meili_slowlog_record($channel, $keyword, $filterSummary, 'meili', intval($res['processing_ms']), $totalMs, count($ids), false, false);
    if ($cacheEnabled && $cacheKey !== '') {
        redis_opt_cache_set($cacheKey, array('ids' => $ids, 'total' => $result['total']), meili_cache_ttl());
    }
    return $result;
}

function meili_video_hydrate(array $ids, $select = '*', $onlyActive = false)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return array();
    }
    $prefix = meili_table_prefix();
    $sql = "SELECT {$select} FROM `{$prefix}data` WHERE v_id IN (" . implode(',', $ids) . ')';
    if ($onlyActive) {
        $sql .= ' AND v_recycled=0';
    }
    $rows = meili_db_fetch_all($sql);
    $map = array();
    foreach ($rows as $row) {
        $map[intval($row['v_id'])] = $row;
    }
    $ordered = array();
    foreach ($ids as $id) {
        if (isset($map[$id])) {
            $ordered[] = $map[$id];
        }
    }
    return $ordered;
}

/**
 * 视频搜索 + MySQL 回填行数据（数组），用于手机端/TV 端等。
 * 失败时返回 attempted/elapsed_ms/circuit_open，由调用方执行 MySQL 回退并记录慢日志。
 */
function meili_video_search_rows($channel, $keyword, array $filters, $order, $page, $pageSize, $select, $onlyActive = false, array $options = array())
{
    $start = microtime(true);
    $cfg = meili_config_read();
    $options['channel'] = $channel;
    $page = max(1, intval($page));
    $pageSize = max(1, intval($pageSize));
    if (!meili_channel_is_enabled($cfg, $channel)) {
        return array(
            'ok' => false,
            'skipped' => true,
            'attempted' => false,
            'circuit_open' => false,
            'elapsed_ms' => 0,
            'error' => 'channel_disabled',
            'rows' => array(),
            'total' => 0,
            'cache_hit' => false,
        );
    }
    if (($page - 1) * $pageSize + $pageSize > meili_max_total_hits()) {
        return array(
            'ok' => false,
            'skipped' => false,
            'attempted' => true,
            'circuit_open' => false,
            'elapsed_ms' => 0,
            'error' => 'max_total_hits',
            'rows' => array(),
            'total' => 0,
            'cache_hit' => false,
        );
    }
    $filters = array_values(array_filter($filters, function ($item) {
        return $item !== '' && $item !== null;
    }));
    $cacheMode = meili_cache_mode();
    $cacheEnabled = function_exists('redis_opt_active')
        && redis_opt_active('meili_cache_enabled')
        && $cacheMode === 'full'
        && meili_cache_channel_allowed($channel)
        && meili_cache_page_allowed($page, $pageSize);
    $cacheKey = '';
    if ($cacheEnabled) {
        $cacheKey = meili_cache_key('rows', $channel, $keyword, $filters, $order, $page, $pageSize, $options, (string)$select . '|' . ($onlyActive ? '1' : '0'));
        $cached = redis_opt_cache_get($cacheKey, $cacheFound);
        if ($cacheFound && is_array($cached) && isset($cached['rows']) && isset($cached['total'])) {
            $totalMs = (int)round((microtime(true) - $start) * 1000);
            $filterSummary = isset($options['filter_summary']) ? $options['filter_summary'] : implode(' AND ', $filters);
            meili_slowlog_record($channel, $keyword, $filterSummary, 'meili_cache', 0, $totalMs, count($cached['rows']), false, false);
            return array(
                'ok' => true,
                'skipped' => false,
                'attempted' => true,
                'circuit_open' => false,
                'rows' => $cached['rows'],
                'total' => intval($cached['total']),
                'processing_ms' => 0,
                'total_ms' => $totalMs,
                'error' => '',
                'cache_hit' => true,
            );
        }
    }
    $lockToken = null;
    if ($cacheEnabled && $cacheKey !== '') {
        $lockToken = redis_opt_stampede_lock($cacheKey, 5);
        if ($lockToken === false) {
            usleep(40000);
            $cached = redis_opt_cache_get($cacheKey, $cacheFound);
            if ($cacheFound && is_array($cached) && isset($cached['rows']) && isset($cached['total'])) {
                $totalMs = (int)round((microtime(true) - $start) * 1000);
                $filterSummary = isset($options['filter_summary']) ? $options['filter_summary'] : implode(' AND ', $filters);
                meili_slowlog_record($channel, $keyword, $filterSummary, 'meili_cache', 0, $totalMs, count($cached['rows']), false, false);
                return array(
                    'ok' => true,
                    'skipped' => false,
                    'attempted' => true,
                    'circuit_open' => false,
                    'rows' => $cached['rows'],
                    'total' => intval($cached['total']),
                    'processing_ms' => 0,
                    'total_ms' => $totalMs,
                    'error' => '',
                    'cache_hit' => true,
                );
            }
            $lockToken = null;
        }
    }
    try {
        $qres = meili_video_search_ids($cfg, $keyword, $filters, $order, $page, $pageSize, $options);
        if (!$qres['ok']) {
            return array(
                'ok' => false,
                'skipped' => !empty($qres['skipped']),
                'attempted' => !empty($qres['attempted']),
                'circuit_open' => !empty($qres['circuit_open']),
                'elapsed_ms' => intval($qres['elapsed_ms']),
                'error' => $qres['error'],
                'rows' => array(),
                'total' => 0,
                'cache_hit' => false,
            );
        }
        $rows = meili_video_hydrate($qres['ids'], $select, $onlyActive);
        $totalMs = (int)round((microtime(true) - $start) * 1000);
        $result = array(
            'ok' => true,
            'skipped' => false,
            'attempted' => true,
            'circuit_open' => false,
            'rows' => $rows,
            'total' => $qres['total'],
            'processing_ms' => $qres['processing_ms'],
            'total_ms' => $totalMs,
            'error' => '',
            'cache_hit' => false,
        );
        if ($cacheEnabled && $cacheKey !== '' && !meili_circuit_is_open()) {
            $payload = array('rows' => $rows, 'total' => intval($qres['total']));
            if (strlen(serialize($payload)) <= meili_cache_max_bytes()) {
                redis_opt_cache_set($cacheKey, $payload, meili_cache_ttl());
            }
        }
        return $result;
    } finally {
        if (is_string($lockToken) && $lockToken !== '') {
            redis_opt_stampede_unlock($cacheKey, $lockToken);
        }
    }
}

/**
 * 演职人员搜索：返回 MySQL 行数据（关联数组）。
 */
function meili_credit_search_rows($keyword, array $filters, array $sort, $page, $pageSize, $select = '*', $channel = 'admin_credits', array $options = array())
{
    $start = microtime(true);
    $cfg = meili_config_read();
    $result = array('ok' => false, 'skipped' => true, 'attempted' => false, 'circuit_open' => false, 'elapsed_ms' => 0, 'error' => '', 'rows' => array(), 'total' => 0, 'cache_hit' => false);
    if (!meili_channel_is_enabled($cfg, $channel)) {
        return $result;
    }
    $result['attempted'] = true;
    $result['skipped'] = false;
    if (meili_circuit_is_open()) {
        $result['circuit_open'] = true;
        $result['error'] = 'circuit_open';
        return $result;
    }
    $page = max(1, intval($page));
    $pageSize = max(1, intval($pageSize));
    if (($page - 1) * $pageSize + $pageSize > meili_max_total_hits()) {
        $result['error'] = 'max_total_hits';
        return $result;
    }
    $body = array(
        'q' => (string)$keyword,
        'page' => $page,
        'hitsPerPage' => $pageSize,
        'attributesToRetrieve' => array('id'),
    );
    $filterList = array();
    foreach ($filters as $f) {
        if ($f !== '' && $f !== null) {
            $filterList[] = $f;
        }
    }
    $filterSummary = isset($options['filter_summary']) ? $options['filter_summary'] : implode(' AND ', $filterList);
    if ($filterList) {
        $body['filter'] = $filterList;
    }
    if ($sort) {
        $body['sort'] = array_values($sort);
    }
    if ((string)$keyword !== '') {
        $body['matchingStrategy'] = 'all';
    }
    $res = meili_search_index($cfg, 'credits', $body);
    $result['elapsed_ms'] = intval($res['elapsed_ms']);
    if (!$res['ok']) {
        $result['error'] = $res['error'];
        return $result;
    }
    $ids = array();
    foreach ($res['hits'] as $hit) {
        if (is_array($hit) && isset($hit['id'])) {
            $ids[] = intval($hit['id']);
        }
    }
    $prefix = meili_table_prefix();
    $rows = array();
    if ($ids) {
        $fetched = meili_db_fetch_all("SELECT {$select} FROM `{$prefix}credits` WHERE id IN (" . implode(',', $ids) . ')');
        $map = array();
        foreach ($fetched as $row) {
            $map[intval($row['id'])] = $row;
        }
        foreach ($ids as $id) {
            if (isset($map[$id])) {
                $rows[] = $map[$id];
            }
        }
    }
    $totalMs = (int)round((microtime(true) - $start) * 1000);
    meili_slowlog_record($channel, $keyword, $filterSummary, 'meili', $res['processing_ms'], $totalMs, count($rows), false, false);
    $result['ok'] = true;
    $result['rows'] = $rows;
    $result['total'] = intval($res['total']);
    $result['processing_ms'] = intval($res['processing_ms']);
    $result['total_ms'] = $totalMs;
    return $result;
}

/**
 * 弹幕搜索：返回关联 sea_data 视频名的行数据。
 */
function meili_danmaku_search_rows($keyword, array $filters, array $sort, $page, $pageSize, array $options = array())
{
    $start = microtime(true);
    $cfg = meili_config_read();
    $channel = 'admin_dm';
    $result = array('ok' => false, 'skipped' => true, 'attempted' => false, 'circuit_open' => false, 'elapsed_ms' => 0, 'error' => '', 'rows' => array(), 'total' => 0, 'cache_hit' => false);
    if (!meili_channel_is_enabled($cfg, $channel)) {
        return $result;
    }
    $result['attempted'] = true;
    $result['skipped'] = false;
    if (meili_circuit_is_open()) {
        $result['circuit_open'] = true;
        $result['error'] = 'circuit_open';
        return $result;
    }
    $page = max(1, intval($page));
    $pageSize = max(1, intval($pageSize));
    if (($page - 1) * $pageSize + $pageSize > meili_max_total_hits()) {
        $result['error'] = 'max_total_hits';
        return $result;
    }
    $body = array(
        'q' => (string)$keyword,
        'page' => $page,
        'hitsPerPage' => $pageSize,
        'attributesToRetrieve' => array('id'),
    );
    $filterList = array();
    foreach ($filters as $f) {
        if ($f !== '' && $f !== null) {
            $filterList[] = $f;
        }
    }
    $filterSummary = isset($options['filter_summary']) ? $options['filter_summary'] : implode(' AND ', $filterList);
    if ($filterList) {
        $body['filter'] = $filterList;
    }
    if ($sort) {
        $body['sort'] = array_values($sort);
    }
    if (!empty($options['attributes_to_search_on'])) {
        $body['attributesToSearchOn'] = array_values($options['attributes_to_search_on']);
    }
    if (!empty($options['matching_strategy'])) {
        $body['matchingStrategy'] = (string)$options['matching_strategy'];
    } elseif ((string)$keyword !== '') {
        $body['matchingStrategy'] = 'all';
    }
    $res = meili_search_index($cfg, 'danmaku', $body);
    $result['elapsed_ms'] = intval($res['elapsed_ms']);
    if (!$res['ok']) {
        $result['error'] = $res['error'];
        return $result;
    }
    $ids = array();
    foreach ($res['hits'] as $hit) {
        if (is_array($hit) && isset($hit['id'])) {
            $ids[] = intval($hit['id']);
        }
    }
    $rows = array();
    if ($ids) {
        $prefix = meili_table_prefix();
        $fetched = meili_db_fetch_all("SELECT dm.*,d.v_name FROM `{$prefix}danmaku_list` dm LEFT JOIN `{$prefix}data` d ON d.v_id=dm.vid WHERE dm.cid IN (" . implode(',', $ids) . ')');
        $map = array();
        foreach ($fetched as $row) {
            $map[intval($row['cid'])] = $row;
        }
        foreach ($ids as $id) {
            if (isset($map[$id])) {
                $rows[] = $map[$id];
            }
        }
    }
    $totalMs = (int)round((microtime(true) - $start) * 1000);
    meili_slowlog_record($channel, $keyword, $filterSummary, 'meili', $res['processing_ms'], $totalMs, count($rows), false, false);
    $result['ok'] = true;
    $result['rows'] = $rows;
    $result['total'] = intval($res['total']);
    $result['processing_ms'] = intval($res['processing_ms']);
    $result['total_ms'] = $totalMs;
    return $result;
}

/**
 * 评论搜索结果回填：按命中 ID 顺序返回评论及关联的视频/新闻标题行。
 */
function meili_comment_hydrate_rows(array $ids, $news = false)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return array();
    }
    $prefix = meili_table_prefix();
    if ($news) {
        $sql = "SELECT c.id,c.uid,c.v_id,c.username,c.ip,c.ischeck,c.dtime,c.msg,c.report_count,c.report_hidden,c.hidden_reason,d.n_title,d.tid"
            . " FROM `{$prefix}comment` c LEFT JOIN `{$prefix}news` d ON d.n_id=c.v_id WHERE c.id IN (" . implode(',', $ids) . ')';
    } else {
        $sql = "SELECT c.id,c.uid,c.v_id,c.username,c.ip,c.ischeck,c.dtime,c.msg,c.report_count,c.report_hidden,c.hidden_reason,d.v_name,d.tid,d.v_enname,d.v_addtime"
            . " FROM `{$prefix}comment` c LEFT JOIN `{$prefix}data` d ON d.v_id=c.v_id WHERE c.id IN (" . implode(',', $ids) . ')';
    }
    $fetched = meili_db_fetch_all($sql);
    $map = array();
    foreach ($fetched as $row) {
        $map[intval($row['id'])] = $row;
    }
    $rows = array();
    foreach ($ids as $id) {
        if (isset($map[$id])) {
            $rows[] = $map[$id];
        }
    }
    return $rows;
}

/**
 * 评论搜索：返回评论与视频/新闻标题关联后的行数据。
 * 新闻评论搜索（$news=true）支持 Redis 热点缓存，缓存随 comments 版本号失效。
 */
function meili_comment_search_rows($keyword, array $filters, $page, $pageSize, $news = false, array $options = array())
{
    $start = microtime(true);
    $cfg = meili_config_read();
    $channel = 'admin_comment';
    $result = array('ok' => false, 'skipped' => true, 'attempted' => false, 'circuit_open' => false, 'elapsed_ms' => 0, 'error' => '', 'rows' => array(), 'ids' => array(), 'total' => 0, 'cache_hit' => false);
    if (!meili_channel_is_enabled($cfg, $channel)) {
        return $result;
    }
    $result['attempted'] = true;
    $result['skipped'] = false;
    if (meili_circuit_is_open()) {
        $result['circuit_open'] = true;
        $result['error'] = 'circuit_open';
        return $result;
    }
    $page = max(1, intval($page));
    $pageSize = max(1, intval($pageSize));
    if (($page - 1) * $pageSize + $pageSize > meili_max_total_hits()) {
        $result['error'] = 'max_total_hits';
        return $result;
    }
    $filterList = array();
    foreach ($filters as $f) {
        if ($f !== '' && $f !== null) {
            $filterList[] = $f;
        }
    }
    $filterSummary = isset($options['filter_summary']) ? $options['filter_summary'] : implode(' AND ', $filterList);
    $body = array(
        'q' => (string)$keyword,
        'page' => $page,
        'hitsPerPage' => $pageSize,
        'attributesToRetrieve' => array('id'),
        'sort' => array('dtime:desc', 'id:desc'),
    );
    if ($filterList) {
        $body['filter'] = $filterList;
    }
    if ((string)$keyword !== '') {
        $body['matchingStrategy'] = 'all';
    }
    $res = meili_search_index($cfg, 'comments', $body);
    $result['elapsed_ms'] = intval($res['elapsed_ms']);
    if (!$res['ok']) {
        $result['error'] = $res['error'] !== '' ? $res['error'] : '搜索失败';
        return $result;
    }
    $ids = array();
    foreach ($res['hits'] as $hit) {
        if (is_array($hit) && isset($hit['id'])) {
            $ids[] = intval($hit['id']);
        }
    }
    $rows = meili_comment_hydrate_rows($ids, $news);
    $totalMs = (int)round((microtime(true) - $start) * 1000);
    meili_slowlog_record($channel, $keyword, $filterSummary, 'meili', $res['processing_ms'], $totalMs, count($rows), false, false);
    $result['ok'] = true;
    $result['rows'] = $rows;
    $result['ids'] = $ids;
    $result['total'] = intval($res['total']);
    $result['processing_ms'] = intval($res['processing_ms']);
    $result['total_ms'] = $totalMs;
    return $result;
}

/**
 * 通用关键词搜索：返回命中主键 ID 列表（按 Meili 排序），展示内容回 MySQL 回填。
 * 仅用于后台列表“有关键词”时的检索加速；空关键词浏览、复杂筛选、深分页、导出仍走 MySQL。
 */
function meili_generic_search_ids(array $cfg, $docType, $keyword, array $filters, array $sort, $page, $pageSize, array $options = array())
{
    $start = microtime(true);
    $result = array(
        'ok' => false,
        'ids' => array(),
        'total' => 0,
        'processing_ms' => 0,
        'elapsed_ms' => 0,
        'error' => '',
        'circuit_open' => false,
        'attempted' => false,
        'skipped' => false,
        'cache_hit' => false,
    );
    $channel = isset($options['channel']) ? (string)$options['channel'] : ('admin_' . $docType);
    if (!meili_channel_is_enabled($cfg, $channel)) {
        $result['skipped'] = true;
        $result['error'] = 'channel_disabled';
        return $result;
    }
    $conf = meili_doc_type_config($docType);
    if (!$conf) {
        $result['skipped'] = true;
        $result['error'] = 'unknown_doc_type';
        return $result;
    }
    $result['attempted'] = true;
    $page = max(1, intval($page));
    $pageSize = max(1, intval($pageSize));
    if (meili_circuit_is_open()) {
        $result['circuit_open'] = true;
        $result['error'] = 'circuit_open';
        return $result;
    }
    if (($page - 1) * $pageSize + $pageSize > meili_max_total_hits()) {
        $result['error'] = 'max_total_hits';
        return $result;
    }
    $filters = array_values(array_filter($filters, function ($item) {
        return $item !== '' && $item !== null;
    }));
    $filterSummary = isset($options['filter_summary']) ? (string)$options['filter_summary'] : implode(' AND ', $filters);
    $body = array(
        'q' => (string)$keyword,
        'page' => $page,
        'hitsPerPage' => $pageSize,
        'attributesToRetrieve' => array($conf['primary']),
    );
    if ($filters) {
        $body['filter'] = $filters;
    }
    $sort = array_values(array_unique(array_filter(array_map('strval', $sort))));
    if ($sort) {
        $body['sort'] = $sort;
    }
    if ((string)$keyword !== '') {
        $body['matchingStrategy'] = 'all';
    }
    $timeoutMs = isset($options['timeout_ms']) ? intval($options['timeout_ms']) : null;
    $res = meili_search_index($cfg, $conf['uid'], $body, $timeoutMs);
    $result['elapsed_ms'] = intval($res['elapsed_ms']);
    if (!$res['ok']) {
        $result['error'] = $res['error'] !== '' ? $res['error'] : '搜索失败';
        return $result;
    }
    $ids = array();
    $pk = $conf['primary'];
    foreach ($res['hits'] as $hit) {
        if (is_array($hit) && isset($hit[$pk])) {
            $ids[] = intval($hit[$pk]);
        }
    }
    $totalMs = (int)round((microtime(true) - $start) * 1000);
    meili_slowlog_record($channel, $keyword, $filterSummary, 'meili', intval($res['processing_ms']), $totalMs, count($ids), false, false);
    $result['ok'] = true;
    $result['ids'] = $ids;
    $result['total'] = intval($res['total']);
    $result['processing_ms'] = intval($res['processing_ms']);
    return $result;
}

/**
 * 按命中 ID 顺序回填行数据（$fromSql 为不含 WHERE 的 FROM/JOIN 段，主键列名由 $idColumn 指定）。
 */
function meili_hydrate_rows_by_ids(array $ids, $select, $fromSql, $idColumn)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return array();
    }
    $keyField = strpos($idColumn, '.') !== false ? substr($idColumn, strrpos($idColumn, '.') + 1) : $idColumn;
    $rows = meili_db_fetch_all('SELECT ' . $select . ' FROM ' . $fromSql . ' WHERE ' . $idColumn . ' IN (' . implode(',', $ids) . ')');
    $map = array();
    foreach ($rows as $row) {
        $map[intval($row[$keyField])] = $row;
    }
    $ordered = array();
    foreach ($ids as $id) {
        if (isset($map[$id])) {
            $ordered[] = $map[$id];
        }
    }
    return $ordered;
}

/* ============================ 同步队列 ============================ */

function meili_queue_table()
{
    return meili_table_prefix() . 'search_sync_queue';
}

function meili_queue_doc_types()
{
    return array('videos', 'news', 'credits', 'danmaku', 'comments', 'members', 'cck', 'paylog', 'dist_user', 'dist_commission', 'dist_withdraw');
}

function meili_bump_version($docType)
{
    if (function_exists('redis_opt_bump_version_any')) {
        redis_opt_bump_version_any($docType);
        return;
    }
    if (function_exists('redis_opt_bump_version')) {
        redis_opt_bump_version($docType);
    }
}

function meili_queue_redis_notify($docType, $docId, $action = 'upsert')
{
    if (!function_exists('redis_opt_active') || !redis_opt_active('queue_enabled')) {
        return false;
    }
    $key = redis_opt_key_prefix() . 'meili:queue';
    $item = json_encode(array(
        't' => (string)$docType,
        'i' => substr((string)$docId, 0, 64),
        'a' => $action === 'delete' ? 'delete' : 'upsert',
    ), JSON_UNESCAPED_UNICODE);
    if (sea_redis_rpush($key, $item) === false) {
        return false;
    }
    sea_redis_ltrim($key, -10000, -1);
    return true;
}

function meili_queue_enqueue($docType, $docId, $action = 'upsert')
{
    if (!in_array($docType, meili_queue_doc_types(), true)) {
        return false;
    }
    if ($action !== 'delete') {
        $action = 'upsert';
    }
    $docId = substr((string)$docId, 0, 64);
    if ($docId === '') {
        return false;
    }
    $table = meili_queue_table();
    $now = time();
    $docTypeEsc = meili_escape($docType);
    $docIdEsc = meili_escape($docId);
    $actionEsc = meili_escape($action);
    $sql = "INSERT INTO `$table` (`doc_type`,`doc_id`,`action`,`status`,`retries`,`created_at`,`updated_at`)"
        . " VALUES ('$docTypeEsc','$docIdEsc','$actionEsc',0,0,$now,$now)"
        . " ON DUPLICATE KEY UPDATE `action`='$actionEsc',`status`=0,`retries`=0,`updated_at`=$now";
    $ok = (bool)meili_write_db_query($sql);
    if ($ok) {
        meili_queue_redis_notify($docType, $docId, $action);
    }
    return $ok;
}

function meili_queue_enqueue_bulk($docType, array $docIds, $action = 'upsert')
{
    if (!in_array($docType, meili_queue_doc_types(), true)) {
        return 0;
    }
    if ($action !== 'delete') {
        $action = 'upsert';
    }
    $clean = array();
    foreach ($docIds as $id) {
        $id = substr(trim((string)$id), 0, 64);
        if ($id !== '' && preg_match('/^[0-9]+$/', $id)) {
            $clean[$id] = 1;
        }
    }
    $clean = array_keys($clean);
    if (!$clean) {
        return 0;
    }
    $table = meili_queue_table();
    $now = time();
    $docTypeEsc = meili_escape($docType);
    $actionEsc = meili_escape($action);
    foreach (array_chunk($clean, 500) as $chunk) {
        $values = array();
        foreach ($chunk as $id) {
            $idEsc = meili_escape($id);
            $values[] = "('$docTypeEsc','$idEsc','$actionEsc',0,0,$now,$now)";
        }
        $sql = "INSERT INTO `$table` (`doc_type`,`doc_id`,`action`,`status`,`retries`,`created_at`,`updated_at`) VALUES "
            . implode(',', $values)
            . " ON DUPLICATE KEY UPDATE `action`='$actionEsc',`status`=0,`retries`=0,`updated_at`=$now";
        if (!meili_write_db_query($sql)) {
            return false;
        }
    }
    $notifyIds = array_slice($clean, 0, 200);
    foreach ($notifyIds as $notifyId) {
        meili_queue_redis_notify($docType, $notifyId, $action);
    }
    return count($clean);
}

function meili_queue_delete_rows(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return false;
    }
    $table = meili_queue_table();
    return (bool)meili_write_db_query("DELETE FROM `$table` WHERE id IN (" . implode(',', $ids) . ')');
}

function meili_queue_delete_doc($docType, $docId)
{
    $table = meili_queue_table();
    $docTypeEsc = meili_escape($docType);
    $docIdEsc = meili_escape(substr((string)$docId, 0, 64));
    return (bool)meili_write_db_query("DELETE FROM `$table` WHERE doc_type='$docTypeEsc' AND doc_id='$docIdEsc'");
}

function meili_queue_mark_failed($docType, $docId)
{
    $table = meili_queue_table();
    $docTypeEsc = meili_escape($docType);
    $docIdEsc = meili_escape(substr((string)$docId, 0, 64));
    $now = time();
    return (bool)meili_write_db_query("UPDATE `$table` SET status=2,retries=retries+1,updated_at=$now WHERE doc_type='$docTypeEsc' AND doc_id='$docIdEsc'");
}

function meili_queue_mark_failed_ids(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return false;
    }
    $table = meili_queue_table();
    $now = time();
    return (bool)meili_write_db_query("UPDATE `$table` SET status=2,retries=retries+1,updated_at=$now WHERE id IN (" . implode(',', $ids) . ')');
}

function meili_queue_count($status = null)
{
    $table = meili_queue_table();
    $sql = "SELECT COUNT(*) AS dd FROM `$table`";
    if ($status !== null) {
        $sql .= ' WHERE status=' . intval($status);
    }
    $row = meili_db_fetch_all($sql);
    return isset($row[0]['dd']) ? intval($row[0]['dd']) : 0;
}

/**
 * 将同步队列中失败（status=2）的记录重置为待处理（status=0）。
 * 成功返回受影响行数，数据库不可用时返回 false。
 */
function meili_queue_retry_failed()
{
    $link = meili_write_db_link();
    if (!$link) {
        return false;
    }
    $table = meili_queue_table();
    $now = time();
    if (!meili_write_db_query("UPDATE `$table` SET status=0,retries=0,updated_at=$now WHERE status=2")) {
        return false;
    }
    try {
        return intval(mysqli_affected_rows($link));
    } catch (Throwable $error) {
        return false;
    }
}

function meili_doc_type_config($docType)
{
    $map = array(
        'videos' => array('uid' => 'videos', 'primary' => 'v_id'),
        'news' => array('uid' => 'news', 'primary' => 'n_id'),
        'credits' => array('uid' => 'credits', 'primary' => 'id'),
        'danmaku' => array('uid' => 'danmaku', 'primary' => 'id'),
        'comments' => array('uid' => 'comments', 'primary' => 'id'),
        'members' => array('uid' => 'members', 'primary' => 'id'),
        'cck' => array('uid' => 'cck', 'primary' => 'id'),
        'paylog' => array('uid' => 'paylog', 'primary' => 'id'),
        'dist_user' => array('uid' => 'dist_user', 'primary' => 'uid'),
        'dist_commission' => array('uid' => 'dist_commission', 'primary' => 'id'),
        'dist_withdraw' => array('uid' => 'dist_withdraw', 'primary' => 'id'),
    );
    return isset($map[$docType]) ? $map[$docType] : null;
}

function meili_index_documents(array $cfg, $uid, array $docs, $waitTimeout = 120)
{
    if (!$docs) {
        return array('ok' => true);
    }
    $res = meili_service_request($cfg, 'PUT', '/indexes/' . rawurlencode($uid) . '/documents', array_values($docs), 30000);
    if (!$res['ok']) {
        return array('ok' => false, 'error' => $res['error'] !== '' ? $res['error'] : '写入文档失败');
    }
    $taskUid = is_array($res['data']) && isset($res['data']['taskUid']) ? intval($res['data']['taskUid']) : -1;
    return meili_wait_task($cfg, $taskUid, $waitTimeout, 80);
}

function meili_delete_documents(array $cfg, $uid, array $ids, $waitTimeout = 120)
{
    $ids = array_values(array_unique(array_filter($ids, function ($id) {
        return $id !== '' && $id !== null;
    })));
    if (!$ids) {
        return array('ok' => true);
    }
    $res = meili_service_request($cfg, 'POST', '/indexes/' . rawurlencode($uid) . '/documents/delete-batch', array_values($ids), 30000);
    if (!$res['ok']) {
        return array('ok' => false, 'error' => $res['error'] !== '' ? $res['error'] : '删除文档失败');
    }
    $taskUid = is_array($res['data']) && isset($res['data']['taskUid']) ? intval($res['data']['taskUid']) : -1;
    return meili_wait_task($cfg, $taskUid, $waitTimeout, 80);
}

/**
 * 立即同步单条文档（内联尽力而为）。成功返回 true 并删除队列记录；失败保留队列。
 */
function meili_sync_process_row($docType, $docId, $action, array $cfg, $inline = true)
{
    $conf = meili_doc_type_config($docType);
    if (!$conf) {
        return false;
    }
    $uid = $conf['uid'];
    $primary = $conf['primary'];
    $docId = trim((string)$docId);
    if ($docId === '') {
        return false;
    }
    $timeout = $inline ? 800 : 10000;
    if ($action === 'delete') {
        $res = meili_service_request($cfg, 'DELETE', '/indexes/' . rawurlencode($uid) . '/documents/' . rawurlencode($docId), null, $timeout);
        if (!$res['ok']) {
            return false;
        }
        $taskUid = is_array($res['data']) && isset($res['data']['taskUid']) ? intval($res['data']['taskUid']) : -1;
        $wait = meili_wait_task($cfg, $taskUid, $inline ? 2 : 30, 60);
        if (!$wait['ok']) {
            return false;
        }
        meili_queue_delete_doc($docType, $docId);
        meili_bump_version($docType);
        return true;
    }
    $docs = array();
    $intId = intval($docId);
    $docs = meili_fetch_docs_for_type($docType, array($intId));
    if (empty($docs[$intId])) {
        $res = meili_service_request($cfg, 'DELETE', '/indexes/' . rawurlencode($uid) . '/documents/' . rawurlencode($docId), null, $timeout);
        if (!$res['ok']) {
            return false;
        }
        $taskUid = is_array($res['data']) && isset($res['data']['taskUid']) ? intval($res['data']['taskUid']) : -1;
        $wait = meili_wait_task($cfg, $taskUid, $inline ? 2 : 30, 60);
        if (!$wait['ok']) {
            return false;
        }
        meili_queue_delete_doc($docType, $docId);
        meili_bump_version($docType);
        return true;
    }
    $res = meili_service_request($cfg, 'PUT', '/indexes/' . rawurlencode($uid) . '/documents', array($docs[$intId]), $timeout);
    if (!$res['ok']) {
        return false;
    }
    $taskUid = is_array($res['data']) && isset($res['data']['taskUid']) ? intval($res['data']['taskUid']) : -1;
    $wait = meili_wait_task($cfg, $taskUid, $inline ? 2 : 30, 60);
    if (!$wait['ok']) {
        return false;
    }
    meili_queue_delete_doc($docType, $docId);
    meili_bump_version($docType);
    return true;
}

function meili_sync_enqueue_and_inline($docType, $docId, $action = 'upsert', $inline = true)
{
    try {
        if (!meili_queue_enqueue($docType, $docId, $action)) {
            return false;
        }
        // 内容已变更即递增版本号，确保前台内容页/列表页缓存立即失效（即使 Meili 未配置或离线）
        meili_bump_version($docType);
        if (!$inline) {
            return true;
        }
        $cfg = meili_config_read();
        $host = meili_base_url($cfg);
        if ($host === '' || meili_circuit_is_open()) {
            return true;
        }
        $ok = meili_sync_process_row($docType, (string)$docId, $action, $cfg, true);
        if (!$ok) {
            meili_queue_mark_failed($docType, $docId);
        }
        return $ok;
    } catch (Throwable $error) {
        return false;
    }
}

function meili_sync_many($docType, array $ids, $action = 'upsert', $inlineLimit = 10)
{
    try {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return false;
        }
        $action = $action === 'delete' ? 'delete' : 'upsert';
        meili_queue_enqueue_bulk($docType, $ids, $action);
        meili_bump_version($docType);
        if (count($ids) <= $inlineLimit) {
            $cfg = meili_config_read();
            $host = meili_base_url($cfg);
            if ($host !== '' && !meili_circuit_is_open()) {
                foreach ($ids as $id) {
                    if (!meili_sync_process_row($docType, (string)$id, $action, $cfg, true)) {
                        meili_queue_mark_failed($docType, (string)$id);
                    }
                }
            }
        }
        return true;
    } catch (Throwable $error) {
        return false;
    }
}

function meili_sync_video($id, $action = 'upsert')
{
    return meili_sync_enqueue_and_inline('videos', intval($id), $action, true);
}

function meili_sync_videos(array $ids, $action = 'upsert', $inlineLimit = 10)
{
    return meili_sync_many('videos', $ids, $action, $inlineLimit);
}

function meili_sync_news($id, $action = 'upsert')
{
    return meili_sync_enqueue_and_inline('news', intval($id), $action, true);
}

function meili_sync_news_many(array $ids, $action = 'upsert', $inlineLimit = 10)
{
    return meili_sync_many('news', $ids, $action, $inlineLimit);
}

function meili_sync_credit($id, $action = 'upsert')
{
    return meili_sync_enqueue_and_inline('credits', intval($id), $action, true);
}

function meili_sync_credits(array $ids, $action = 'upsert', $inlineLimit = 10)
{
    return meili_sync_many('credits', $ids, $action, $inlineLimit);
}

function meili_sync_danmaku($id, $action = 'upsert')
{
    return meili_sync_enqueue_and_inline('danmaku', intval($id), $action, true);
}

function meili_sync_danmakus(array $ids, $action = 'upsert', $inlineLimit = 10)
{
    return meili_sync_many('danmaku', $ids, $action, $inlineLimit);
}

function meili_sync_comment($id, $action = 'upsert')
{
    return meili_sync_enqueue_and_inline('comments', intval($id), $action, true);
}

function meili_sync_comments(array $ids, $action = 'upsert', $inlineLimit = 10)
{
    return meili_sync_many('comments', $ids, $action, $inlineLimit);
}

function meili_sync_member($id, $action = 'upsert')
{
    return meili_sync_enqueue_and_inline('members', intval($id), $action, true);
}

function meili_sync_members(array $ids, $action = 'upsert', $inlineLimit = 10)
{
    return meili_sync_many('members', $ids, $action, $inlineLimit);
}

function meili_sync_cck($id, $action = 'upsert')
{
    return meili_sync_enqueue_and_inline('cck', intval($id), $action, true);
}

function meili_sync_ccks(array $ids, $action = 'upsert', $inlineLimit = 10)
{
    return meili_sync_many('cck', $ids, $action, $inlineLimit);
}

function meili_sync_paylog($id, $action = 'upsert')
{
    return meili_sync_enqueue_and_inline('paylog', intval($id), $action, true);
}

function meili_sync_paylogs(array $ids, $action = 'upsert', $inlineLimit = 10)
{
    return meili_sync_many('paylog', $ids, $action, $inlineLimit);
}

function meili_sync_dist_user($id, $action = 'upsert')
{
    return meili_sync_enqueue_and_inline('dist_user', intval($id), $action, true);
}

function meili_sync_dist_users(array $ids, $action = 'upsert', $inlineLimit = 10)
{
    return meili_sync_many('dist_user', $ids, $action, $inlineLimit);
}

function meili_sync_dist_commission($id, $action = 'upsert')
{
    return meili_sync_enqueue_and_inline('dist_commission', intval($id), $action, true);
}

function meili_sync_dist_commissions(array $ids, $action = 'upsert', $inlineLimit = 10)
{
    return meili_sync_many('dist_commission', $ids, $action, $inlineLimit);
}

function meili_sync_dist_withdraw($id, $action = 'upsert')
{
    return meili_sync_enqueue_and_inline('dist_withdraw', intval($id), $action, true);
}

function meili_sync_dist_withdraws(array $ids, $action = 'upsert', $inlineLimit = 10)
{
    return meili_sync_many('dist_withdraw', $ids, $action, $inlineLimit);
}

function meili_enqueue_all($docType)
{
    if (!in_array($docType, meili_queue_doc_types(), true)) {
        return false;
    }
    $prefix = meili_table_prefix();
    $table = meili_queue_table();
    $now = time();
    $sources = array(
        'videos' => "SELECT CAST(v_id AS CHAR) AS doc_id FROM `{$prefix}data`",
        'news' => "SELECT CAST(n_id AS CHAR) AS doc_id FROM `{$prefix}news`",
        'credits' => "SELECT CAST(id AS CHAR) AS doc_id FROM `{$prefix}credits`",
        'danmaku' => "SELECT CAST(cid AS CHAR) AS doc_id FROM `{$prefix}danmaku_list`",
        'comments' => "SELECT CAST(id AS CHAR) AS doc_id FROM `{$prefix}comment`",
        'members' => "SELECT CAST(id AS CHAR) AS doc_id FROM `{$prefix}member`",
        'cck' => "SELECT CAST(id AS CHAR) AS doc_id FROM `{$prefix}cck`",
        'paylog' => "SELECT CAST(id AS CHAR) AS doc_id FROM `{$prefix}paylog`",
        'dist_user' => "SELECT CAST(uid AS CHAR) AS doc_id FROM `{$prefix}dist_user`",
        'dist_commission' => "SELECT CAST(id AS CHAR) AS doc_id FROM `{$prefix}dist_commission`",
        'dist_withdraw' => "SELECT CAST(id AS CHAR) AS doc_id FROM `{$prefix}dist_withdraw`",
    );
    if (!isset($sources[$docType])) {
        return false;
    }
    $sql = "INSERT INTO `$table` (`doc_type`,`doc_id`,`action`,`status`,`retries`,`created_at`,`updated_at`)"
        . " SELECT '$docType', src.doc_id, 'upsert', 0, 0, $now, $now FROM (" . $sources[$docType] . ") AS src"
        . " ON DUPLICATE KEY UPDATE `action`='upsert',`status`=0,`retries`=0,`updated_at`=$now";
    $ok = (bool)meili_write_db_query($sql);
    return $ok;
}

function meili_enqueue_all_videos()
{
    return meili_enqueue_all('videos');
}

/**
 * 批量处理同步队列。返回统计信息。
 */
function meili_sync_process_queue($limit = 500)
{
    $stats = array('processed' => 0, 'upserts' => 0, 'deletes' => 0, 'failed' => 0, 'remaining' => 0, 'circuit_open' => false, 'error' => '');
    $cfg = meili_config_read();
    $host = meili_base_url($cfg);
    if ($host === '') {
        $stats['error'] = 'host_not_configured';
        return $stats;
    }
    if (meili_circuit_is_open()) {
        $stats['circuit_open'] = true;
        $stats['error'] = 'circuit_open';
        $stats['remaining'] = meili_queue_count();
        return $stats;
    }
    $table = meili_queue_table();
    $limit = max(1, min(5000, intval($limit)));
    if (function_exists('redis_opt_active') && redis_opt_active('queue_enabled')) {
        $notifyKey = redis_opt_key_prefix() . 'meili:queue';
        $maxNotify = min($limit, 200);
        $redisProcessed = 0;
        for ($i = 0; $i < $maxNotify; $i++) {
            $item = sea_redis_lpop($notifyKey);
            if ($item === false || $item === null || $item === '') {
                break;
            }
            $data = json_decode($item, true);
            if (!is_array($data) || empty($data['t']) || empty($data['i'])) {
                continue;
            }
            $docType = (string)$data['t'];
            $docId = substr((string)$data['i'], 0, 64);
            if (!in_array($docType, meili_queue_doc_types(), true)) {
                continue;
            }
            $docTypeEsc = meili_escape($docType);
            $docIdEsc = meili_escape($docId);
            $qrow = meili_db_fetch_all("SELECT id,action FROM `$table` WHERE doc_type='$docTypeEsc' AND doc_id='$docIdEsc' AND status IN (0,2) LIMIT 1");
            if (!$qrow) {
                continue;
            }
            $action = (isset($qrow[0]['action']) && $qrow[0]['action'] === 'delete') ? 'delete' : 'upsert';
            $ok = meili_sync_process_row($docType, $docId, $action, $cfg, false);
            $redisProcessed++;
            if ($ok) {
                $stats['processed']++;
                if ($action === 'delete') {
                    $stats['deletes']++;
                } else {
                    $stats['upserts']++;
                }
            } else {
                meili_queue_mark_failed($docType, $docId);
                $stats['failed']++;
                $stats['error'] = 'queue_process_failed';
            }
            if (meili_circuit_is_open()) {
                $stats['circuit_open'] = true;
                $stats['error'] = 'circuit_open';
                $stats['remaining'] = meili_queue_count();
                return $stats;
            }
        }
        if ($redisProcessed >= $limit) {
            $stats['remaining'] = meili_queue_count();
            return $stats;
        }
        $limit = max(1, $limit - $redisProcessed);
    }
    $rows = meili_db_fetch_all("SELECT id,doc_type,doc_id,action,retries FROM `$table` WHERE status IN (0,2) ORDER BY status ASC,updated_at ASC,id ASC LIMIT $limit");
    if (!$rows) {
        return $stats;
    }
    $groups = array();
    foreach ($rows as $row) {
        $type = (string)$row['doc_type'];
        if (!in_array($type, meili_queue_doc_types(), true)) {
            continue;
        }
        $action = $row['action'] === 'delete' ? 'delete' : 'upsert';
        $groups[$type][$action][] = $row;
    }
    foreach ($groups as $docType => $actions) {
        $conf = meili_doc_type_config($docType);
        if (!$conf) {
            continue;
        }
        $uid = $conf['uid'];
        foreach ($actions as $action => $groupRows) {
            $queueIds = array();
            $docIds = array();
            foreach ($groupRows as $row) {
                $queueIds[] = intval($row['id']);
                $docIds[] = (string)$row['doc_id'];
            }
            $docIds = array_values(array_unique($docIds));
            if ($action === 'delete') {
                $delFailed = false;
                foreach (array_chunk($groupRows, 500) as $chunkRows) {
                    $chunkQueueIds = array();
                    $chunkDocIds = array();
                    foreach ($chunkRows as $chunkRow) {
                        $chunkQueueIds[] = intval($chunkRow['id']);
                        $chunkDocIds[] = (string)$chunkRow['doc_id'];
                    }
                    $res = meili_delete_documents($cfg, $uid, $chunkDocIds, 120);
                    if (!$res['ok']) {
                        $delFailed = true;
                        meili_queue_mark_failed_ids($chunkQueueIds);
                        $stats['failed'] += count($chunkQueueIds);
                        $stats['error'] = $res['error'];
                        if (meili_circuit_is_open()) {
                            $stats['circuit_open'] = true;
                            break 3;
                        }
                        continue;
                    }
                    meili_queue_delete_rows($chunkQueueIds);
                    $stats['processed'] += count($chunkQueueIds);
                    $stats['deletes'] += count($chunkQueueIds);
                }
                if (!$delFailed) {
                    meili_bump_version($docType);
                }
                continue;
            }
            $intIds = array_values(array_unique(array_filter(array_map('intval', $docIds))));
            $docsMap = meili_fetch_docs_for_type($docType, $intIds);
            $docs = array();
            $missingIds = array();
            foreach ($intIds as $id) {
                if (isset($docsMap[$id])) {
                    $docs[] = $docsMap[$id];
                } else {
                    $missingIds[] = $id;
                }
            }
            $okAll = true;
            foreach (array_chunk($docs, 200) as $chunk) {
                $res = meili_index_documents($cfg, $uid, $chunk, 120);
                if (!$res['ok']) {
                    $okAll = false;
                    $stats['error'] = $res['error'];
                    break;
                }
            }
            if ($missingIds) {
                foreach (array_chunk($missingIds, 500) as $chunk) {
                    $res = meili_delete_documents($cfg, $uid, $chunk, 120);
                    if (!$res['ok']) {
                        $okAll = false;
                        $stats['error'] = $res['error'];
                        break;
                    }
                }
            }
            if ($okAll) {
                meili_queue_delete_rows($queueIds);
                $stats['processed'] += count($queueIds);
                $stats['upserts'] += count($queueIds);
                meili_bump_version($docType);
            } else {
                meili_queue_mark_failed_ids($queueIds);
                $stats['failed'] += count($queueIds);
                if (meili_circuit_is_open()) {
                    $stats['circuit_open'] = true;
                    break 2;
                }
            }
        }
    }
    $stats['remaining'] = meili_queue_count();
    return $stats;
}

/* ============================ 全量重建与对账 ============================ */

function meili_reindex_generic(array $cfg, $uid, $sql, $builder, $batchSize = 2000, $log = null)
{
    $defs = meili_index_definitions();
    if (!isset($defs[$uid])) {
        return array('ok' => false, 'error' => '未知索引：' . $uid);
    }
    $def = $defs[$uid];
    $ensure = meili_ensure_index($cfg, $uid, $def, $log);
    if (!$ensure['ok']) {
        return $ensure;
    }
    $buildUid = $uid . '_build';
    $deleted = meili_delete_index_if_exists($cfg, $buildUid);
    if (!$deleted['ok']) {
        return $deleted;
    }
    $created = meili_create_index($cfg, $buildUid, $def['primary_key']);
    if (!$created['ok']) {
        return $created;
    }
    $settings = meili_apply_settings($cfg, $buildUid, $def['settings']);
    if (!$settings['ok']) {
        meili_delete_index_if_exists($cfg, $buildUid);
        return $settings;
    }
    $link = meili_db_link();
    if (!$link) {
        return array('ok' => false, 'error' => '数据库连接失败');
    }
    $res = @mysqli_query($link, $sql, MYSQLI_USE_RESULT);
    if (!$res) {
        meili_delete_index_if_exists($cfg, $buildUid);
        return array('ok' => false, 'error' => '读取数据失败：' . mysqli_error($link));
    }
    $batch = array();
    $count = 0;
    $error = '';
    while ($row = mysqli_fetch_assoc($res)) {
        $doc = call_user_func($builder, $row);
        if (is_array($doc) && !empty($doc)) {
            $batch[] = $doc;
        }
        if (count($batch) >= $batchSize) {
            $written = meili_index_documents($cfg, $buildUid, $batch, 180);
            if (!$written['ok']) {
                $error = $written['error'];
                break;
            }
            $count += count($batch);
            $batch = array();
            if ($log) {
                $log($uid . ': ' . $count . ' docs indexed');
            }
        }
    }
    mysqli_free_result($res);
    if ($error === '' && $batch) {
        $written = meili_index_documents($cfg, $buildUid, $batch, 180);
        if (!$written['ok']) {
            $error = $written['error'];
        } else {
            $count += count($batch);
        }
    }
    if ($error !== '') {
        meili_delete_index_if_exists($cfg, $buildUid);
        return array('ok' => false, 'error' => $error);
    }
    $swap = meili_swap_indexes($cfg, $uid, $buildUid);
    if (!$swap['ok']) {
        return $swap;
    }
    meili_delete_index_if_exists($cfg, $buildUid);
    if ($log) {
        $log($uid . ': reindex complete, ' . $count . ' docs');
    }
    return array('ok' => true, 'count' => $count);
}

function meili_reindex_batch_size(?array $cfg = null)
{
    if ($cfg === null) {
        $cfg = meili_config_read();
    }
    $size = isset($cfg['reindex_batch_size']) ? intval($cfg['reindex_batch_size']) : 2000;
    if ($size < 100) {
        $size = 100;
    }
    if ($size > 10000) {
        $size = 10000;
    }
    return $size;
}

function meili_reindex_index($uid, array $cfg, $log = null)
{
    $prefix = meili_table_prefix();
    $batchSize = meili_reindex_batch_size($cfg);
    if ($uid === 'videos') {
        $ensure = meili_ensure_index($cfg, 'videos', meili_index_definitions()['videos'], $log);
        if (!$ensure['ok']) {
            return $ensure;
        }
        $buildUid = 'videos_build';
        $deleted = meili_delete_index_if_exists($cfg, $buildUid);
        if (!$deleted['ok']) {
            return $deleted;
        }
        $def = meili_index_definitions()['videos'];
        $created = meili_create_index($cfg, $buildUid, $def['primary_key']);
        if (!$created['ok']) {
            return $created;
        }
        $settings = meili_apply_settings($cfg, $buildUid, $def['settings']);
        if (!$settings['ok']) {
            meili_delete_index_if_exists($cfg, $buildUid);
            return $settings;
        }
        $typeMap = meili_type_map(true);
        $sql = 'SELECT ' . meili_video_select_columns() . " FROM `{$prefix}data` d LEFT JOIN `{$prefix}playdata` p ON p.v_id=d.v_id ORDER BY d.v_id ASC";
        $link = meili_db_link();
        if (!$link) {
            return array('ok' => false, 'error' => '数据库连接失败');
        }
        $res = @mysqli_query($link, $sql, MYSQLI_USE_RESULT);
        if (!$res) {
            meili_delete_index_if_exists($cfg, $buildUid);
            return array('ok' => false, 'error' => '读取视频数据失败：' . mysqli_error($link));
        }
        $batch = array();
        $count = 0;
        $error = '';
        while ($row = mysqli_fetch_assoc($res)) {
            $batch[] = meili_build_video_doc($row, $typeMap);
            if (count($batch) >= $batchSize) {
                $written = meili_index_documents($cfg, $buildUid, $batch, 180);
                if (!$written['ok']) {
                    $error = $written['error'];
                    break;
                }
                $count += count($batch);
                $batch = array();
                if ($log) {
                    $log('videos: ' . $count . ' docs indexed');
                }
            }
        }
        mysqli_free_result($res);
        if ($error === '' && $batch) {
            $written = meili_index_documents($cfg, $buildUid, $batch, 180);
            if (!$written['ok']) {
                $error = $written['error'];
            } else {
                $count += count($batch);
            }
        }
        if ($error !== '') {
            meili_delete_index_if_exists($cfg, $buildUid);
            return array('ok' => false, 'error' => $error);
        }
        $swap = meili_swap_indexes($cfg, 'videos', $buildUid);
        if (!$swap['ok']) {
            return $swap;
        }
        meili_delete_index_if_exists($cfg, $buildUid);
        if ($log) {
            $log('videos: reindex complete, ' . $count . ' docs');
        }
        return array('ok' => true, 'count' => $count);
    }
    if ($uid === 'news') {
        return meili_reindex_generic($cfg, 'news', 'SELECT ' . meili_news_select_columns() . " FROM `{$prefix}news` ORDER BY n_id ASC", 'meili_build_news_doc', $batchSize, $log);
    }
    if ($uid === 'credits') {
        return meili_reindex_generic($cfg, 'credits', "SELECT id,name,uniqname,ename,type,ischeck FROM `{$prefix}credits` ORDER BY id ASC", 'meili_build_credit_doc', $batchSize, $log);
    }
    if ($uid === 'danmaku') {
        return meili_reindex_generic($cfg, 'danmaku', "SELECT cid,vid,text,user,status,hidden_reason,time FROM `{$prefix}danmaku_list` ORDER BY cid ASC", 'meili_build_danmaku_doc', $batchSize, $log);
    }
    if ($uid === 'comments') {
        return meili_reindex_generic($cfg, 'comments', "SELECT id,msg,m_type,ischeck,v_id,report_hidden,dtime FROM `{$prefix}comment` ORDER BY id ASC", 'meili_build_comment_doc', $batchSize, $log);
    }
    if ($uid === 'members') {
        return meili_reindex_generic($cfg, 'members', "SELECT id,username,gid,state,regtime FROM `{$prefix}member` ORDER BY id ASC", 'meili_build_member_doc', $batchSize, $log);
    }
    if ($uid === 'cck') {
        return meili_reindex_generic($cfg, 'cck', "SELECT id,ckey,status,rtype,climit FROM `{$prefix}cck` ORDER BY id ASC", 'meili_build_cck_doc', $batchSize, $log);
    }
    if ($uid === 'paylog') {
        return meili_reindex_generic($cfg, 'paylog', "SELECT id,uname,rtype,channel,status,uid,addtime FROM `{$prefix}paylog` ORDER BY id ASC", 'meili_build_paylog_doc', $batchSize, $log);
    }
    if ($uid === 'dist_user') {
        return meili_reindex_generic($cfg, 'dist_user', "SELECT u.uid,u.invite_code,u.status,u.grade,u.create_time,m.username FROM `{$prefix}dist_user` u LEFT JOIN `{$prefix}member` m ON m.id=u.uid ORDER BY u.uid ASC", 'meili_build_dist_user_doc', $batchSize, $log);
    }
    if ($uid === 'dist_commission') {
        return meili_reindex_generic($cfg, 'dist_commission', "SELECT c.id,c.order_no,c.status,c.level,c.uid,c.buyer_uid,c.create_time,c.settle_time,m.username FROM `{$prefix}dist_commission` c LEFT JOIN `{$prefix}member` m ON m.id=c.uid ORDER BY c.id ASC", 'meili_build_dist_commission_doc', $batchSize, $log);
    }
    if ($uid === 'dist_withdraw') {
        return meili_reindex_generic($cfg, 'dist_withdraw', "SELECT w.id,w.withdraw_no,w.status,w.channel,w.uid,w.create_time,m.username FROM `{$prefix}dist_withdraw` w LEFT JOIN `{$prefix}member` m ON m.id=w.uid ORDER BY w.id ASC", 'meili_build_dist_withdraw_doc', $batchSize, $log);
    }
    return array('ok' => false, 'error' => '未知索引：' . $uid);
}

function meili_list_index_ids(array $cfg, $uid, $primaryKey, $pageSize = 1000, $max = 500000)
{
    $ids = array();
    $offset = 0;
    $pageSize = max(1, min(5000, intval($pageSize)));
    while ($offset < $max) {
        $path = '/indexes/' . rawurlencode($uid) . '/documents?limit=' . $pageSize . '&offset=' . $offset . '&fields=' . rawurlencode($primaryKey);
        $res = meili_http_request($cfg, 'GET', $path, null, 10000);
        if (!$res['ok'] || !is_array($res['data'])) {
            return array('ok' => false, 'error' => $res['error'] !== '' ? $res['error'] : '读取索引文档失败');
        }
        $rows = isset($res['data']['results']) && is_array($res['data']['results']) ? $res['data']['results'] : array();
        if (!$rows) {
            break;
        }
        foreach ($rows as $row) {
            if (is_array($row) && isset($row[$primaryKey])) {
                $ids[intval($row[$primaryKey])] = 1;
            }
        }
        $total = isset($res['data']['total']) ? intval($res['data']['total']) : 0;
        $offset += count($rows);
        if ($total > 0 && $offset >= $total) {
            break;
        }
        if (count($rows) < $pageSize) {
            break;
        }
    }
    return array('ok' => true, 'ids' => $ids);
}

function meili_reconcile_index($uid, array $cfg)
{
    $prefix = meili_table_prefix();
    $map = array(
        'videos' => array('pk' => 'v_id', 'sql' => "SELECT v_id AS id FROM `{$prefix}data`"),
        'news' => array('pk' => 'n_id', 'sql' => "SELECT n_id AS id FROM `{$prefix}news`"),
        'credits' => array('pk' => 'id', 'sql' => "SELECT id FROM `{$prefix}credits`"),
        'danmaku' => array('pk' => 'id', 'sql' => "SELECT cid AS id FROM `{$prefix}danmaku_list`"),
        'comments' => array('pk' => 'id', 'sql' => "SELECT id FROM `{$prefix}comment`"),
        'members' => array('pk' => 'id', 'sql' => "SELECT id FROM `{$prefix}member`"),
        'cck' => array('pk' => 'id', 'sql' => "SELECT id FROM `{$prefix}cck`"),
        'paylog' => array('pk' => 'id', 'sql' => "SELECT id FROM `{$prefix}paylog`"),
        'dist_user' => array('pk' => 'uid', 'sql' => "SELECT uid AS id FROM `{$prefix}dist_user`"),
        'dist_commission' => array('pk' => 'id', 'sql' => "SELECT id FROM `{$prefix}dist_commission`"),
        'dist_withdraw' => array('pk' => 'id', 'sql' => "SELECT id FROM `{$prefix}dist_withdraw`"),
    );
    if (!isset($map[$uid])) {
        return array('ok' => false, 'error' => '未知索引：' . $uid);
    }
    if (!meili_index_exists($cfg, $uid)) {
        return array('ok' => false, 'error' => '索引不存在：' . $uid);
    }
    $indexIds = meili_list_index_ids($cfg, $uid, $map[$uid]['pk']);
    if (!$indexIds['ok']) {
        return $indexIds;
    }
    $indexSet = $indexIds['ids'];
    $link = meili_db_link();
    if (!$link) {
        return array('ok' => false, 'error' => '数据库连接失败');
    }
    $dbRes = meili_db_query($map[$uid]['sql']);
    if (!$dbRes) {
        return array('ok' => false, 'error' => '读取数据失败');
    }
    $dbSet = array();
    while ($row = mysqli_fetch_assoc($dbRes)) {
        $dbSet[intval($row['id'])] = 1;
    }
    mysqli_free_result($dbRes);
    $missing = array();
    foreach ($dbSet as $id => $v) {
        if (!isset($indexSet[$id])) {
            $missing[] = $id;
        }
    }
    $extra = array();
    foreach ($indexSet as $id => $v) {
        if (!isset($dbSet[$id])) {
            $extra[] = $id;
        }
    }
    if ($missing) {
        if (meili_queue_enqueue_bulk($uid, $missing, 'upsert') === false) {
            return array('ok' => false, 'error' => '写入同步队列失败');
        }
    }
    if ($extra) {
        if (meili_queue_enqueue_bulk($uid, $extra, 'delete') === false) {
            return array('ok' => false, 'error' => '写入同步队列失败');
        }
    }
    return array('ok' => true, 'db' => count($dbSet), 'index' => count($indexSet), 'missing' => count($missing), 'extra' => count($extra));
}

function meili_reconcile_all(array $cfg)
{
    $out = array();
    foreach (meili_queue_doc_types() as $uid) {
        $out[$uid] = meili_reconcile_index($uid, $cfg);
    }
    return $out;
}

/* ============================ 自动同步 ============================ */

function meili_auto_sync_interval_minutes(?array $cfg = null)
{
    if ($cfg === null) {
        $cfg = meili_config_read();
    }
    $minutes = isset($cfg['auto_sync_interval']) ? intval($cfg['auto_sync_interval']) : 10;
    if ($minutes < 1) {
        $minutes = 1;
    }
    if ($minutes > 1440) {
        $minutes = 1440;
    }
    return $minutes;
}

function meili_auto_sync_mode(?array $cfg = null)
{
    if ($cfg === null) {
        $cfg = meili_config_read();
    }
    $mode = isset($cfg['auto_sync_mode']) ? (string)$cfg['auto_sync_mode'] : 'off';
    if (!in_array($mode, array('off', 'system', 'cms'), true)) {
        $mode = 'off';
    }
    return $mode;
}

function meili_auto_sync_enabled(?array $cfg = null)
{
    return meili_auto_sync_mode($cfg) !== 'off';
}

function meili_auto_sync_state_file()
{
    return meili_data_dir() . '/admin/meiliserach_autosync.php';
}

function meili_auto_sync_state_read()
{
    $file = meili_auto_sync_state_file();
    if (!is_file($file)) {
        return array();
    }
    $raw = @file_get_contents($file);
    if (!is_string($raw)) {
        return array();
    }
    $pos = strpos($raw, '{');
    if ($pos === false) {
        return array();
    }
    $data = json_decode(substr($raw, $pos), true);
    return is_array($data) ? $data : array();
}

function meili_auto_sync_state_save(array $state)
{
    $content = "<?php exit; ?>\n" . json_encode($state, JSON_UNESCAPED_UNICODE);
    return @file_put_contents(meili_auto_sync_state_file(), $content, LOCK_EX) !== false;
}

function meili_auto_sync_cron_row()
{
    $prefix = meili_table_prefix();
    $table = $prefix . 'crons';
    if (!meili_table_exists($table)) {
        return null;
    }
    $rows = meili_db_fetch_all("SELECT * FROM `{$table}` WHERE filename='meili_sync.php' LIMIT 1");
    return $rows ? $rows[0] : null;
}

/**
 * 按自动同步模式自动登记/移除 SeaCMS 计划任务（每分钟检查，由任务内按间隔节流）。
 * 仅 mode=cms 时登记并启用；off / system 模式会删除 CMS 计划任务。
 */
function meili_auto_sync_ensure_cron($mode = null)
{
    $cfg = meili_config_read();
    if ($mode === null) {
        $mode = meili_auto_sync_mode($cfg);
    }
    if ($mode === true) {
        $mode = 'cms';
    } elseif ($mode === false) {
        $mode = 'off';
    }
    $enabled = ((string)$mode === 'cms');
    $prefix = meili_table_prefix();
    $table = $prefix . 'crons';
    if (!meili_table_exists($table)) {
        return false;
    }
    $name = meili_escape('Meilisearch 自动同步');
    // 采用 5 分钟粒度（长度 29），兼容 sea_crons.minute（varchar(255)）且无需对核心表执行 DDL。
    // 内部仍按 auto_sync_interval 节流；需要更细粒度时请使用 system 模式（外部 crontab）。
    $minute = '0,5,10,15,20,25,30,35,40,45,50,55';
    $now = time();
    $row = meili_auto_sync_cron_row();
    if ($enabled) {
        if ($row) {
            $cronid = intval($row['cronid']);
            $needs = ((string)$row['available'] !== '1')
                || ((string)$row['type'] !== 'system')
                || intval($row['hour']) !== -1
                || intval($row['day']) !== -1
                || intval($row['weekday']) !== -1
                || (string)$row['minute'] !== $minute;
            if ($needs) {
                $nextrun = intval($row['nextrun']);
                if ($nextrun <= 0 || $nextrun > $now + 60) {
                    $nextrun = $now;
                }
                meili_write_db_query("UPDATE `{$table}` SET `name`='{$name}',`type`='system',`available`=1,`weekday`=-1,`day`=-1,`hour`=-1,`minute`='{$minute}',`nextrun`={$nextrun} WHERE `cronid`={$cronid}");
                if (function_exists('updatecronscache') && isset($GLOBALS['dsql'])) {
                    updatecronscache();
                }
            }
        } else {
            meili_write_db_query("INSERT INTO `{$table}` (`name`,`type`,`available`,`weekday`,`day`,`hour`,`minute`,`nextrun`,`filename`,`lastrun`) VALUES ('{$name}','system',1,-1,-1,-1,'{$minute}',{$now},'meili_sync.php',0)");
            if (function_exists('updatecronscache') && isset($GLOBALS['dsql'])) {
                updatecronscache();
            }
        }
        return true;
    }
    if ($row) {
        meili_write_db_query("DELETE FROM `{$table}` WHERE `cronid`=" . intval($row['cronid']));
        if (function_exists('updatecronscache') && isset($GLOBALS['dsql'])) {
            updatecronscache();
        }
    }
    return true;
}

function meili_auto_sync_reconcile_due(array $cfg)
{
    $out = array('ran' => false, 'reason' => '', 'details' => array());
    $stateFile = meili_data_dir() . '/admin/meiliserach_reconcile.php';
    $last = 0;
    if (is_file($stateFile)) {
        $raw = @file_get_contents($stateFile);
        if (is_string($raw)) {
            $pos = strpos($raw, '{');
            if ($pos !== false) {
                $decoded = json_decode(substr($raw, $pos), true);
                if (is_array($decoded) && isset($decoded['last'])) {
                    $last = intval($decoded['last']);
                }
            }
        }
    }
    if ($last > 0 && time() - $last < 86400) {
        $out['reason'] = 'not_due';
        return $out;
    }
    $recLock = function_exists('sea_redis_lock') ? sea_redis_lock('meili:worker:maintenance', 1200) : true;
    if ($recLock === false) {
        $out['reason'] = 'lock_busy';
        return $out;
    }
    $out['ran'] = true;
    $allOk = true;
    foreach (meili_queue_doc_types() as $uid) {
        $rec = meili_reconcile_index($uid, $cfg);
        $out['details'][$uid] = $rec;
        if (empty($rec['ok'])) {
            $allOk = false;
        }
    }
    if ($allOk) {
        @file_put_contents($stateFile, "<?php exit; ?>\n" . json_encode(array('last' => time())));
    }
    if (is_string($recLock) && function_exists('sea_redis_unlock')) {
        sea_redis_unlock('meili:worker:maintenance', $recLock);
    }
    return $out;
}

/**
 * 执行一次自动同步：按间隔节流，处理同步队列并触发每日对账。
 */
function meili_auto_sync_run($limit = 200, $source = '')
{
    $result = array(
        'ran' => false,
        'skipped' => '',
        'processed' => 0,
        'upserts' => 0,
        'deletes' => 0,
        'failed' => 0,
        'remaining' => 0,
        'reconciled' => false,
        'error' => '',
    );
    $cfg = meili_config_read();
    $mode = meili_auto_sync_mode($cfg);
    if ($mode === 'off') {
        $result['skipped'] = 'disabled';
        return $result;
    }
    if ($source === 'cms' && $mode !== 'cms') {
        $result['skipped'] = 'mode_mismatch';
        return $result;
    }
    if ($source === 'system' && $mode !== 'system') {
        $result['skipped'] = 'mode_mismatch';
        return $result;
    }
    if ((isset($cfg['enabled']) ? $cfg['enabled'] : 'off') !== 'on') {
        $result['skipped'] = 'meili_disabled';
        return $result;
    }
    $interval = meili_auto_sync_interval_minutes($cfg);
    $now = time();
    $state = meili_auto_sync_state_read();
    $lastRun = isset($state['last_run']) ? intval($state['last_run']) : 0;
    if ($lastRun > 0 && $now - $lastRun < $interval * 60) {
        $result['skipped'] = 'interval';
        return $result;
    }
    if (meili_circuit_is_open()) {
        $result['skipped'] = 'circuit_open';
        return $result;
    }
    $lockFile = meili_data_dir() . '/admin/meiliserach_autosync.lock';
    $lockFp = @fopen($lockFile, 'c');
    if (!$lockFp) {
        $result['skipped'] = 'lock_open_failed';
        return $result;
    }
    if (!@flock($lockFp, LOCK_EX | LOCK_NB)) {
        @fclose($lockFp);
        $result['skipped'] = 'locked';
        return $result;
    }
    try {
        $result['ran'] = true;
        $limit = max(1, min(500, intval($limit)));
        for ($i = 0; $i < 5; $i++) {
            $stats = meili_sync_process_queue($limit);
            $result['processed'] += intval($stats['processed']);
            $result['upserts'] += intval($stats['upserts']);
            $result['deletes'] += intval($stats['deletes']);
            $result['failed'] += intval($stats['failed']);
            if ($stats['error'] !== '' && intval($stats['processed']) === 0) {
                $result['error'] = $stats['error'];
                break;
            }
            if (intval($stats['remaining']) <= 0 || intval($stats['processed']) <= 0) {
                break;
            }
        }
        $result['remaining'] = meili_queue_count();
        if ($result['failed'] === 0 && !meili_circuit_is_open()) {
            $rec = meili_auto_sync_reconcile_due($cfg);
            if (!empty($rec['ran'])) {
                $result['reconciled'] = true;
            }
        }
        $state = meili_auto_sync_state_read();
        $state['last_run'] = $now;
        $state['last_finished'] = time();
        $state['last_result'] = array(
            'processed' => $result['processed'],
            'upserts' => $result['upserts'],
            'deletes' => $result['deletes'],
            'failed' => $result['failed'],
            'remaining' => $result['remaining'],
            'reconciled' => $result['reconciled'] ? 1 : 0,
            'error' => $result['error'],
        );
        meili_auto_sync_state_save($state);
    } catch (Throwable $error) {
        $result['error'] = $error->getMessage();
    }
    @flock($lockFp, LOCK_UN);
    @fclose($lockFp);
    return $result;
}

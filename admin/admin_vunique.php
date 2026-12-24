<?php
/**
 * 影片去重优化（独立模块）
 * 入口：admin_vunique.php
 * 仅处理影片数据，包含内容对比去重与 AI 智能去重
 */
@set_time_limit(0);
@ignore_user_abort(true);
require_once(dirname(__FILE__) . '/config.php');
require_once(sea_INC . '/ai.php');
require_once(sea_INC . '/meili_search.php');
require_once(sea_INC . '/dedup.php');
require_once(sea_INC . '/dedup_ai.php');
CheckPurview();

$adminName = (string)$cuserLogin->getUserName();
if($adminName === '' || $adminName === '-1') $adminName = 'admin';

function vu_json($data)
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function vu_fail($msg)
{
    vu_json(array('ok' => false, 'error' => (string)$msg));
}

function vu_post_arr($key)
{
    if(!isset($_POST[$key])) return array();
    $v = $_POST[$key];
    if(is_array($v)) return $v;
    $v = trim((string)$v);
    if($v === '') return array();
    $decoded = json_decode($v, true);
    if(is_array($decoded)) return $decoded;
    return array_filter(array_map('trim', explode(',', $v)), function($x) { return $x !== ''; });
}

function vu_bool($key, $default = false)
{
    if(!isset($_POST[$key])) return $default;
    $v = $_POST[$key];
    if(is_bool($v)) return $v;
    return in_array(strtolower(trim((string)$v)), array('1','on','true','yes'), true);
}

// 按推荐主记录（或 AI 主记录）执行单个分组的批量处理
function vu_batch_apply_cluster($dsql, $cluster, $act, $strategy, $options, $adminName)
{
    $cid = intval($cluster['id']);
    $members = array_values(array_filter(array_map('intval', explode(',', (string)$cluster['member_ids']))));
    $master = !empty($members) ? max($members) : intval($cluster['master_id']);
    if($strategy === 'ai' && intval($cluster['ai_master_id']) > 0 && in_array(intval($cluster['ai_master_id']), $members, true))
    {
        $master = intval($cluster['ai_master_id']);
    }
    dedup_apply_group($dsql, $cid, $master, $act, $options, $adminName);
}

dedup_ensure_tables($dsql);

/* ================= 页面渲染 ================= */
if($action === '')
{
    dedup_cleanup_expired_logs($dsql);
    $dedupCfg = dedup_load_config();
    $aiStatus = ai_dedup_status();
    $aiCfg = $aiStatus['cfg'];
    $types = array();
    $dsql->SetQuery("SELECT tid,tname FROM sea_type ORDER BY tid ASC");
    $dsql->Execute('vu_types');
    while($t = $dsql->GetArray('vu_types')) $types[] = $t;

    $latestTask = null;
    $row = $dsql->GetOne("SELECT * FROM sea_dedup_task ORDER BY id DESC LIMIT 1");
    if(is_array($row)) $latestTask = dedup_task_get($dsql, intval($row['id']));
    $runningTask = null;
    $row = $dsql->GetOne("SELECT * FROM sea_dedup_task WHERE status IN ('pending','running','paused') ORDER BY id DESC LIMIT 1");
    if(is_array($row)) $runningTask = dedup_task_get($dsql, intval($row['id']));
    $latestDone = null;
    $row = $dsql->GetOne("SELECT * FROM sea_dedup_task WHERE status='done' ORDER BY id DESC LIMIT 1");
    if(is_array($row)) $latestDone = dedup_task_get($dsql, intval($row['id']));

    include(sea_ADMIN . '/templets/admin_vunique.htm');
    exit;
}

// JSON 接口统一释放会话锁
if(function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE) session_write_close();
header('Content-Type: application/json; charset=utf-8');
// 致命错误兜底：保证前端始终能拿到 JSON 而不是 HTML 错误页
register_shutdown_function(function(){
    $e = error_get_last();
    if($e && in_array($e['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true))
    {
        if(!headers_sent()) header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array('ok' => false, 'error' => '服务端异常：' . $e['message']), JSON_UNESCAPED_UNICODE);
    }
});

/* ================= 扫描任务 ================= */

if($action === 'scan_start')
{
    $running = $dsql->GetOne("SELECT id,status,updated_at FROM sea_dedup_task WHERE status IN ('pending','running','paused') ORDER BY id DESC LIMIT 1");
    if(is_array($running))
    {
        // 超过 10 分钟无进展视为中断任务，自动取消，避免阻塞新扫描
        if(intval($running['updated_at']) < time() - 600)
        {
            dedup_task_save($dsql, intval($running['id']), array('status' => 'cancelled'));
        }
        else
        {
            vu_fail('存在进行中的去重任务（#' . intval($running['id']) . '），请先完成或继续该任务');
        }
    }

    $scope = array(
        'include_hidden' => vu_bool('include_hidden') ? 1 : 0,
        'allow_cross_tid' => vu_bool('allow_cross_tid', true) ? 1 : 0,
        'rules' => array(
            'title' => vu_bool('rule_title', true) ? 1 : 0,
            'title_year' => vu_bool('rule_title_year', true) ? 1 : 0,
            'alias' => vu_bool('rule_alias', true) ? 1 : 0,
            'url' => vu_bool('rule_url', true) ? 1 : 0,
            'content' => vu_bool('rule_content', true) ? 1 : 0,
            'tid' => vu_bool('rule_tid', true) ? 1 : 0,
        ),
        'threshold' => isset($_POST['threshold']) ? max(0.5, min(0.99, floatval($_POST['threshold']))) : 0.85,
    );
    $total = dedup_count_scope($dsql, $scope);
    if($total <= 0) vu_fail('所选范围内没有可扫描的影片数据');

    $now = time();
    $sql = "INSERT INTO sea_dedup_task (mode,scope_json,status,stage,`cursor`,pair_cursor,total_docs,processed_docs,pair_total,pair_judged,stats_json,admin_id,created_at,updated_at,finished_at) VALUES ("
        . "'content','" . $dsql->realescape(json_encode($scope, JSON_UNESCAPED_UNICODE)) . "','pending','fp',0,0,{$total},0,0,0,'{}','"
        . $dsql->realescape($adminName) . "',{$now},{$now},0)";
    if(!$dsql->ExecuteNoneQuery($sql)) vu_fail('创建任务失败');
    $taskId = intval($dsql->GetLastID());

    // 指纹表按最新任务范围重建，避免旧范围干扰候选召回
    $dsql->ExecuteNoneQuery("TRUNCATE TABLE sea_dedup_fp");
    $dsql->ExecuteNoneQuery("TRUNCATE TABLE sea_dedup_key");

    vu_json(array('ok' => true, 'task_id' => $taskId, 'total' => $total));
}

if($action === 'scan_step')
{
    $taskId = isset($_POST['task_id']) ? intval($_POST['task_id']) : 0;
    $task = dedup_task_get($dsql, $taskId);
    if(!$task) vu_fail('任务不存在');
    if(in_array($task['status'], array('cancelled', 'failed'), true)) vu_fail('任务已终止');
    if($task['status'] === 'paused') vu_json(array('ok' => true, 'paused' => true, 'task' => vu_task_progress($dsql, $task)));
    if($task['status'] === 'done') vu_json(array('ok' => true, 'done' => true, 'task' => vu_task_progress($dsql, $task)));

    if($task['status'] !== 'running') dedup_task_save($dsql, $taskId, array('status' => 'running'));
    // 同一任务加文件锁，避免多标签页/自动重试并发执行同一分片
    $lockFile = dirname(__FILE__) . '/../data/admin/dedup_scan_' . $taskId . '.lock';
    $lockFp = @fopen($lockFile, 'c');
    if($lockFp && !flock($lockFp, LOCK_EX | LOCK_NB))
    {
        fclose($lockFp);
        vu_json(array('ok' => true, 'busy' => true, 'task' => vu_task_progress($dsql, $task)));
    }
    if($lockFp)
    {
        register_shutdown_function(function() use ($lockFp){
            @flock($lockFp, LOCK_UN);
            @fclose($lockFp);
        });
    }
    $scope = $task['scope'];
    $stage = $task['stage'];
    $stats = $task['stats'];
    $done = false;
    $t0 = microtime(true);
    // 根据单步耗时动态调整分片大小，避免大数据下单请求过久触发网关超时
    $chunk = isset($stats['chunk_size']) ? intval($stats['chunk_size']) : 100;
    $chunk = max(30, min(300, $chunk));

    if($stage === 'fp')
    {
        $res = dedup_build_fp_chunk($dsql, $scope, intval($task['cursor']), $chunk);
        $processed = intval($task['processed_docs']) + intval($res['processed']);
        $fields = array('processed_docs' => $processed, 'cursor' => intval($res['last_id']));
        if(!empty($res['done']))
        {
            $fields['stage'] = 'candidate';
            $fields['cursor'] = 0;
            $fields['stats'] = array_merge($stats, array('fp_done' => 1));
        }
    }
    elseif($stage === 'candidate')
    {
        $ruleIndex = intval($task['cursor']);
        $pairCount = dedup_candidate_rule($dsql, $taskId, $ruleIndex, time());
        $ruleIndex++;
        $fields = array('cursor' => $ruleIndex, 'pair_total' => $pairCount);
        if($ruleIndex >= dedup_candidate_rule_count())
        {
            $fields['stage'] = 'score';
            $fields['cursor'] = 0;
            $fields['processed_docs'] = 0;
            $row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_dedup_pair WHERE task_id={$taskId} AND level=0");
            $fields['pair_total'] = is_array($row) ? intval($row['c']) : 0;
            $fields['stats'] = array_merge($stats, array('candidate_pairs' => $pairCount));
        }
    }
    elseif($stage === 'score')
    {
        $scoreLimit = max(50, min(600, $chunk * 2));
        $res = dedup_score_pairs_chunk($dsql, $taskId, $scoreLimit);
        $scored = intval($task['processed_docs']) + intval($res['processed']);
        $row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_dedup_pair WHERE task_id={$taskId} AND level=0");
        $left = is_array($row) ? intval($row['c']) : 0;
        $fields = array('processed_docs' => $scored);
        if(!empty($res['done']) || $left === 0)
        {
            $fields['stage'] = 'cluster';
            $fields['cursor'] = 0;
            $totalPairs = 0;
            $r2 = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_dedup_pair WHERE task_id={$taskId}");
            if(is_array($r2)) $totalPairs = intval($r2['c']);
            $fields['pair_total'] = $totalPairs;
            $fields['stats'] = array_merge($stats, array('scored' => $scored));
        }
    }
    elseif($stage === 'cluster')
    {
        @ini_set('memory_limit', '-1');
        $clusters = dedup_cluster_task($dsql, $taskId);
        dedup_task_save($dsql, $taskId, array(
            'stage' => 'finalize',
            'status' => 'done',
            'finished_at' => time(),
            'stats' => array_merge($stats, array('clusters' => $clusters)),
        ));
        $done = true;
    }
    else
    {
        dedup_task_save($dsql, $taskId, array('status' => 'done', 'finished_at' => time()));
        $done = true;
    }

    // 按本步耗时调整下一分片大小（>5s 缩小，<1.2s 放大）
    $elapsed = microtime(true) - $t0;
    $newChunk = $chunk;
    if($elapsed > 5.0) $newChunk = max(30, intval($chunk * 0.6));
    elseif($elapsed < 1.2) $newChunk = min(300, intval($chunk * 1.5));
    if(!isset($fields) || !is_array($fields)) $fields = array();
    $statsOut = (isset($fields['stats']) && is_array($fields['stats'])) ? $fields['stats'] : $stats;
    $statsOut['chunk_size'] = $newChunk;
    $statsOut['last_step_ms'] = intval($elapsed * 1000);
    $fields['stats'] = $statsOut;
    dedup_task_save($dsql, $taskId, $fields);

    $task = dedup_task_get($dsql, $taskId);
    vu_json(array('ok' => true, 'done' => $done, 'task' => vu_task_progress($dsql, $task)));
}

function vu_task_progress($dsql, $task)
{
    if(!$task) return null;
    $stage = $task['stage'];
    $total = max(0, intval($task['total_docs']));
    $processed = intval($task['processed_docs']);
    $pairTotal = intval($task['pair_total']);
    $percent = 0;
    $label = '准备中';
    if($stage === 'fp')
    {
        $label = '构建指纹';
        $percent = $total > 0 ? min(99, intval($processed * 100 / $total)) : 0;
    }
    elseif($stage === 'candidate')
    {
        $label = '生成候选';
        $percent = 20 + intval(intval($task['cursor']) / max(1, dedup_candidate_rule_count()) * 25);
        $percent = min(45, $percent);
    }
    elseif($stage === 'score')
    {
        $label = '评分分档';
        $left = 0;
        $row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_dedup_pair WHERE task_id=" . intval($task['id']) . " AND level=0");
        if(is_array($row)) $left = intval($row['c']);
        $doneCnt = max(0, $pairTotal - $left);
        $percent = 45 + ($pairTotal > 0 ? intval($doneCnt * 100 / $pairTotal) * 0.45 : 45);
        $percent = min(90, $percent);
    }
    elseif($stage === 'cluster')
    {
        $label = '分组聚类';
        $percent = 95;
    }
    elseif($stage === 'finalize' || $task['status'] === 'done')
    {
        $label = '已完成';
        $percent = 100;
    }
    $counts = array();
    $dsql->SetQuery("SELECT level,COUNT(*) AS c FROM sea_dedup_cluster WHERE task_id=" . intval($task['id']) . " AND status=0 GROUP BY level");
    $dsql->Execute('vu_counts');
    while($r = $dsql->GetArray('vu_counts')) $counts[intval($r['level'])] = intval($r['c']);
    return array(
        'id' => intval($task['id']),
        'mode' => $task['mode'],
        'status' => $task['status'],
        'stage' => $stage,
        'stage_label' => $label,
        'percent' => $percent,
        'processed_docs' => $processed,
        'total_docs' => $total,
        'pair_total' => $pairTotal,
        'pair_judged' => intval($task['pair_judged']),
        'counts' => $counts,
        'created_at' => intval($task['created_at']),
        'finished_at' => intval($task['finished_at']),
        'admin_id' => $task['admin_id'],
        'scope' => $task['scope'],
        'stats' => $task['stats'],
    );
}

if($action === 'task_status')
{
    $taskId = isset($_REQUEST['task_id']) ? intval($_REQUEST['task_id']) : 0;
    $task = dedup_task_get($dsql, $taskId);
    if(!$task) vu_fail('任务不存在');
    vu_json(array('ok' => true, 'task' => vu_task_progress($dsql, $task)));
}

if($action === 'task_pause' || $action === 'task_resume' || $action === 'task_cancel')
{
    $taskId = isset($_POST['task_id']) ? intval($_POST['task_id']) : 0;
    $task = dedup_task_get($dsql, $taskId);
    if(!$task) vu_fail('任务不存在');
    if($action === 'task_pause')
    {
        if(in_array($task['status'], array('pending', 'running'), true)) dedup_task_save($dsql, $taskId, array('status' => 'paused'));
    }
    elseif($action === 'task_resume')
    {
        if(in_array($task['status'], array('paused', 'failed'), true)) dedup_task_save($dsql, $taskId, array('status' => 'running'));
    }
    else
    {
        if(!in_array($task['status'], array('done', 'cancelled'), true)) dedup_task_save($dsql, $taskId, array('status' => 'cancelled'));
    }
    vu_json(array('ok' => true, 'task' => vu_task_progress($dsql, dedup_task_get($dsql, $taskId))));
}

if($action === 'task_list')
{
    $page = max(1, isset($_GET['page']) ? intval($_GET['page']) : 1);
    $per = 20;
    $row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_dedup_task");
    $total = is_array($row) ? intval($row['c']) : 0;
    $offset = ($page - 1) * $per;
    $list = array();
    $dsql->SetQuery("SELECT * FROM sea_dedup_task ORDER BY id DESC LIMIT {$offset},{$per}");
    $dsql->Execute('vu_task_list');
    while($r = $dsql->GetArray('vu_task_list'))
    {
        $scope = json_decode((string)$r['scope_json'], true);
        $stats = json_decode((string)$r['stats_json'], true);
        $list[] = array(
            'id' => intval($r['id']),
            'mode' => $r['mode'],
            'status' => $r['status'],
            'stage' => $r['stage'],
            'total_docs' => intval($r['total_docs']),
            'processed_docs' => intval($r['processed_docs']),
            'pair_total' => intval($r['pair_total']),
            'pair_judged' => intval($r['pair_judged']),
            'admin_id' => $r['admin_id'],
            'created_at' => date('Y-m-d H:i', intval($r['created_at'])),
            'finished_at' => intval($r['finished_at']) > 0 ? date('Y-m-d H:i', intval($r['finished_at'])) : '',
            'scope' => is_array($scope) ? $scope : array(),
            'stats' => is_array($stats) ? $stats : array(),
        );
    }
    vu_json(array('ok' => true, 'total' => $total, 'page' => $page, 'per' => $per, 'list' => $list));
}

/* ================= 分组工作台 ================= */

if($action === 'group_list')
{
    $taskId = isset($_GET['task_id']) ? intval($_GET['task_id']) : 0;
    if($taskId <= 0)
    {
        $row = $dsql->GetOne("SELECT id FROM sea_dedup_task WHERE status='done' ORDER BY id DESC LIMIT 1");
        if(is_array($row)) $taskId = intval($row['id']);
    }
    if($taskId <= 0) vu_fail('暂无可查看的扫描任务，请先执行内容对比扫描');
    $level = isset($_GET['level']) && $_GET['level'] !== '' ? intval($_GET['level']) : 0;
    $status = isset($_GET['status']) && $_GET['status'] !== '' ? intval($_GET['status']) : 0;
    $keyword = isset($_GET['keyword']) ? trim((string)$_GET['keyword']) : '';
    $page = max(1, isset($_GET['page']) ? intval($_GET['page']) : 1);
    $per = max(1, min(50, isset($_GET['page_size']) ? intval($_GET['page_size']) : 20));

    $where = "task_id={$taskId} AND status={$status}";
    if($level > 0) $where .= " AND level={$level}";
    if($keyword !== '')
    {
        $kw = $dsql->realescape($keyword);
        $where .= " AND (EXISTS (SELECT 1 FROM sea_data d WHERE d.v_id=master_id AND d.v_name LIKE '%{$kw}%') OR EXISTS (SELECT 1 FROM sea_data d WHERE FIND_IN_SET(d.v_id,member_ids) AND d.v_name LIKE '%{$kw}%'))";
    }
    $row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_dedup_cluster WHERE {$where}");
    $total = is_array($row) ? intval($row['c']) : 0;
    $totalPages = max(1, intval(ceil($total / $per)));
    if($page > $totalPages) $page = $totalPages;
    $offset = ($page - 1) * $per;
    $list = array();
    $dsql->SetQuery("SELECT c.*, d.v_name AS master_name, d.v_publishyear AS master_year, t.tname AS master_type FROM sea_dedup_cluster c LEFT JOIN sea_data d ON d.v_id=c.master_id LEFT JOIN sea_type t ON t.tid=d.tid WHERE {$where} ORDER BY c.level ASC, c.score DESC, c.id DESC LIMIT {$offset},{$per}");
    $dsql->Execute('vu_group_list');
    while($c = $dsql->GetArray('vu_group_list'))
    {
        $members = array_values(array_filter(array_map('intval', explode(',', (string)$c['member_ids']))));
        // 列表主记录与详情保持一致：统一取分组内最大 ID
        $masterId = !empty($members) ? max($members) : intval($c['master_id']);
        $masterName = (string)$c['master_name'];
        $masterYear = (string)$c['master_year'];
        $masterType = (string)$c['master_type'];
        if($masterId !== intval($c['master_id']))
        {
            $md = $dsql->GetOne("SELECT d.v_name,d.v_publishyear,t.tname FROM sea_data d LEFT JOIN sea_type t ON t.tid=d.tid WHERE d.v_id={$masterId}");
            if(is_array($md))
            {
                $masterName = (string)$md['v_name'];
                $masterYear = (string)$md['v_publishyear'];
                $masterType = (string)$md['tname'];
            }
        }
        $list[] = array(
            'id' => intval($c['id']),
            'task_id' => intval($c['task_id']),
            'member_ids' => $members,
            'member_count' => count($members),
            'master_id' => $masterId,
            'master_name' => $masterName,
            'master_year' => $masterYear,
            'master_type' => $masterType,
            'level' => intval($c['level']),
            'score' => floatval($c['score']),
            'ai_verdict' => (string)$c['ai_verdict'],
            'ai_confidence' => floatval($c['ai_confidence']),
            'ai_reason' => (string)$c['ai_reason'],
            'ai_master_id' => intval($c['ai_master_id']),
            'status' => intval($c['status']),
            'handled_by' => (string)$c['handled_by'],
            'handled_at' => intval($c['handled_at']) > 0 ? date('Y-m-d H:i', intval($c['handled_at'])) : '',
        );
    }
    $counts = array();
    $dsql->SetQuery("SELECT level,COUNT(*) AS c FROM sea_dedup_cluster WHERE task_id={$taskId} AND status=0 GROUP BY level");
    $dsql->Execute('vu_group_counts');
    while($r = $dsql->GetArray('vu_group_counts')) $counts[intval($r['level'])] = intval($r['c']);
    vu_json(array('ok' => true, 'task_id' => $taskId, 'total' => $total, 'page' => $page, 'per' => $per, 'counts' => $counts, 'list' => $list));
}

if($action === 'group_detail')
{
    $clusterId = isset($_GET['cluster_id']) ? intval($_GET['cluster_id']) : 0;
    $data = dedup_group_detail($dsql, $clusterId);
    if(!$data) vu_fail('分组不存在');
    vu_json(array('ok' => true, 'cluster' => $data['cluster'], 'rows' => $data['rows']));
}

if($action === 'group_apply')
{
    $clusterId = isset($_POST['cluster_id']) ? intval($_POST['cluster_id']) : 0;
    $masterId = isset($_POST['master_id']) ? intval($_POST['master_id']) : 0;
    $act = isset($_POST['op']) ? trim((string)$_POST['op']) : '';
    if(!in_array($act, array('merge', 'merge_hide', 'delete', 'hide'), true)) vu_fail('无效操作');
    $options = array(
        'fill_empty' => vu_bool('fill_empty', true) ? 1 : 0,
        'merge_play' => vu_bool('merge_play', true) ? 1 : 0,
        'merge_down' => vu_bool('merge_down', true) ? 1 : 0,
        'transfer_extra' => vu_bool('transfer_extra', true) ? 1 : 0,
        'longer_content' => vu_bool('longer_content', true) ? 1 : 0,
    );
    try
    {
        $res = dedup_apply_group($dsql, $clusterId, $masterId, $act, $options, $adminName);
        vu_json(array('ok' => true, 'result' => $res));
    }
    catch(Exception $e)
    {
        vu_fail($e->getMessage());
    }
}

if($action === 'group_batch_apply')
{
    $clusterIds = array_map('intval', vu_post_arr('cluster_ids'));
    $act = isset($_POST['op']) ? trim((string)$_POST['op']) : 'merge';
    if(!in_array($act, array('merge', 'merge_hide', 'delete', 'hide'), true)) vu_fail('无效操作');
    $strategy = isset($_POST['strategy']) ? trim((string)$_POST['strategy']) : 'recommend';
    $options = array(
        'fill_empty' => vu_bool('fill_empty', true) ? 1 : 0,
        'merge_play' => vu_bool('merge_play', true) ? 1 : 0,
        'merge_down' => vu_bool('merge_down', true) ? 1 : 0,
        'transfer_extra' => vu_bool('transfer_extra', true) ? 1 : 0,
        'longer_content' => vu_bool('longer_content', true) ? 1 : 0,
    );
    $success = 0;
    $failList = array();
    foreach($clusterIds as $cid)
    {
        try
        {
            $cluster = $dsql->GetOne("SELECT * FROM sea_dedup_cluster WHERE id=" . intval($cid));
            if(!is_array($cluster)) throw new Exception('分组不存在');
            vu_batch_apply_cluster($dsql, $cluster, $act, $strategy, $options, $adminName);
            $success++;
        }
        catch(Exception $e)
        {
            $failList[] = '#' . $cid . '：' . $e->getMessage();
        }
    }
    vu_json(array('ok' => true, 'success' => $success, 'failed' => count($failList), 'errors' => $failList));
}

if($action === 'group_batch_page')
{
    $taskId = isset($_POST['task_id']) ? intval($_POST['task_id']) : 0;
    if($taskId <= 0) vu_fail('缺少任务参数，请刷新列表后重试');
    $act = isset($_POST['op']) ? trim((string)$_POST['op']) : '';
    if(!in_array($act, array('merge', 'merge_hide', 'delete', 'hide'), true)) vu_fail('无效操作');
    $strategy = isset($_POST['strategy']) ? trim((string)$_POST['strategy']) : 'recommend';
    $level = isset($_POST['level']) ? intval($_POST['level']) : 0;
    $keyword = isset($_POST['keyword']) ? trim((string)$_POST['keyword']) : '';
    $afterId = isset($_POST['after_id']) ? intval($_POST['after_id']) : 0;
    $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 5;
    if($limit < 1) $limit = 1;
    if($limit > 20) $limit = 20;
    $options = array(
        'fill_empty' => vu_bool('fill_empty', true) ? 1 : 0,
        'merge_play' => vu_bool('merge_play', true) ? 1 : 0,
        'merge_down' => vu_bool('merge_down', true) ? 1 : 0,
        'transfer_extra' => vu_bool('transfer_extra', true) ? 1 : 0,
        'longer_content' => vu_bool('longer_content', true) ? 1 : 0,
    );

    // 游标分页：仅处理待处理(status=0)且 id 大于游标的分组，已处理的分组会变为 status=2 不再命中
    $where = "task_id={$taskId} AND status=0 AND id>{$afterId}";
    if($level > 0) $where .= " AND level={$level}";
    if($keyword !== '')
    {
        $kw = $dsql->realescape($keyword);
        $where .= " AND (EXISTS (SELECT 1 FROM sea_data d WHERE d.v_id=master_id AND d.v_name LIKE '%{$kw}%') OR EXISTS (SELECT 1 FROM sea_data d WHERE FIND_IN_SET(d.v_id,member_ids) AND d.v_name LIKE '%{$kw}%'))";
    }
    $row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_dedup_cluster WHERE {$where}");
    $remainingBefore = is_array($row) ? intval($row['c']) : 0;

    $rows = array();
    $dsql->SetQuery("SELECT * FROM sea_dedup_cluster WHERE {$where} ORDER BY id ASC LIMIT {$limit}");
    $dsql->Execute('vu_batch_page');
    while($c = $dsql->GetArray('vu_batch_page')) $rows[] = $c;

    $success = 0;
    $failList = array();
    $lastId = $afterId;
    foreach($rows as $cluster)
    {
        $cid = intval($cluster['id']);
        if($cid > $lastId) $lastId = $cid;
        try
        {
            vu_batch_apply_cluster($dsql, $cluster, $act, $strategy, $options, $adminName);
            $success++;
        }
        catch(Exception $e)
        {
            $failList[] = '#' . $cid . '：' . $e->getMessage();
        }
    }
    vu_json(array(
        'ok' => true,
        'processed' => count($rows),
        'success' => $success,
        'failed' => count($failList),
        'errors' => $failList,
        'last_id' => $lastId,
        'remaining' => max(0, $remainingBefore - count($rows)),
    ));
}

if($action === 'group_ignore')
{
    $clusterId = isset($_POST['cluster_id']) ? intval($_POST['cluster_id']) : 0;
    $cluster = $dsql->GetOne("SELECT * FROM sea_dedup_cluster WHERE id=" . intval($clusterId));
    if(!is_array($cluster)) vu_fail('分组不存在');
    $members = array_values(array_filter(array_map('intval', explode(',', (string)$cluster['member_ids']))));
    if(count($members) >= 2)
    {
        $dsql->SetQuery("SELECT a_id,b_id FROM sea_dedup_pair WHERE task_id=" . intval($cluster['task_id']) . " AND a_id IN (" . implode(',', $members) . ") AND b_id IN (" . implode(',', $members) . ")");
        $dsql->Execute('vu_ignore_pairs');
        while($p = $dsql->GetArray('vu_ignore_pairs'))
        {
            dedup_ignore_pair($dsql, intval($p['a_id']), intval($p['b_id']), $adminName);
        }
    }
    $dsql->ExecuteNoneQuery("UPDATE sea_dedup_cluster SET status=1,updated_at=" . time() . " WHERE id=" . intval($clusterId));
    $dsql->ExecuteNoneQuery("UPDATE sea_dedup_pair SET status=1,updated_at=" . time() . " WHERE task_id=" . intval($cluster['task_id']) . " AND a_id IN (" . implode(',', $members) . ") AND b_id IN (" . implode(',', $members) . ")");
    dedup_log_insert($dsql, intval($cluster['task_id']), intval($clusterId), 'ignore', 0, $members, array(), $adminName);
    vu_json(array('ok' => true));
}

if($action === 'group_unignore')
{
    $clusterId = isset($_POST['cluster_id']) ? intval($_POST['cluster_id']) : 0;
    if($clusterId > 0)
    {
        $cluster = $dsql->GetOne("SELECT * FROM sea_dedup_cluster WHERE id=" . intval($clusterId));
        if(!is_array($cluster)) vu_fail('分组不存在');
        $members = array_values(array_filter(array_map('intval', explode(',', (string)$cluster['member_ids']))));
        if(count($members) >= 2)
        {
            $dsql->SetQuery("SELECT a_id,b_id FROM sea_dedup_pair WHERE task_id=" . intval($cluster['task_id']) . " AND a_id IN (" . implode(',', $members) . ") AND b_id IN (" . implode(',', $members) . ")");
            $dsql->Execute('vu_unignore_pairs');
            while($p = $dsql->GetArray('vu_unignore_pairs')) dedup_unignore_pair($dsql, intval($p['a_id']), intval($p['b_id']));
        }
        $dsql->ExecuteNoneQuery("UPDATE sea_dedup_cluster SET status=0,updated_at=" . time() . " WHERE id=" . intval($clusterId));
        $dsql->ExecuteNoneQuery("UPDATE sea_dedup_pair SET status=0,updated_at=" . time() . " WHERE task_id=" . intval($cluster['task_id']) . " AND a_id IN (" . implode(',', $members) . ") AND b_id IN (" . implode(',', $members) . ")");
        vu_json(array('ok' => true));
    }
    $a = isset($_POST['a_id']) ? intval($_POST['a_id']) : 0;
    $b = isset($_POST['b_id']) ? intval($_POST['b_id']) : 0;
    if($a <= 0 || $b <= 0) vu_fail('参数错误');
    dedup_unignore_pair($dsql, $a, $b);
    vu_json(array('ok' => true));
}

/* ================= AI 智能去重 ================= */

if($action === 'ai_estimate')
{
    $status = ai_dedup_status();
    if(!$status['ok']) vu_fail($status['error']);
    $cfg = $status['cfg'];
    $taskId = isset($_POST['task_id']) ? intval($_POST['task_id']) : 0;
    if($taskId <= 0)
    {
        $row = $dsql->GetOne("SELECT id FROM sea_dedup_task WHERE status='done' ORDER BY id DESC LIMIT 1");
        if(is_array($row)) $taskId = intval($row['id']);
    }
    if($taskId <= 0) vu_fail('暂无已完成的内容对比任务，请先执行内容对比扫描');
    $maxPairs = isset($cfg['ai_dedup_max_pairs']) ? max(1, intval($cfg['ai_dedup_max_pairs'])) : 300;
    $batchSize = isset($cfg['ai_dedup_batch_size']) ? max(5, min(20, intval($cfg['ai_dedup_batch_size']))) : 10;

    $dsql->SetQuery("SELECT id,a_id,b_id FROM sea_dedup_pair WHERE task_id={$taskId} AND level IN (2,3) AND status=0 AND ai_verdict='' ORDER BY score DESC, id ASC LIMIT 0,{$maxPairs}");
    $dsql->Execute('vu_ai_pairs');
    $pairs = array();
    $ids = array();
    while($p = $dsql->GetArray('vu_ai_pairs'))
    {
        $pairs[] = $p;
        $ids[] = intval($p['a_id']);
        $ids[] = intval($p['b_id']);
    }
    $cached = 0;
    if(!empty($pairs))
    {
        $ids = array_values(array_unique($ids));
        $verMap = array();
        $dsql->SetQuery("SELECT v_id,v_addtime,v_name,v_publishyear,v_nickname,v_enname FROM sea_data WHERE v_id IN (" . implode(',', $ids) . ")");
        $dsql->Execute('vu_ai_ver');
        while($v = $dsql->GetArray('vu_ai_ver')) $verMap[intval($v['v_id'])] = ai_dedup_version_from_row($v);
        $cacheKeys = array();
        foreach($pairs as $p)
        {
            $a = intval($p['a_id']);
            $b = intval($p['b_id']);
            $cacheKeys[] = ai_dedup_cache_key($a, $b, isset($verMap[$a]) ? $verMap[$a] : 0, isset($verMap[$b]) ? $verMap[$b] : 0);
        }
        foreach(array_chunk($cacheKeys, 150) as $chunk)
        {
            $in = "'" . implode("','", array_map(array($dsql, 'realescape'), $chunk)) . "'";
            $row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_dedup_ai_cache WHERE cache_key IN ({$in})");
            if(is_array($row)) $cached += intval($row['c']);
        }
    }
    $total = count($pairs);
    $pending = max(0, $total - $cached);
    $requests = $pending > 0 ? (int)ceil($pending / $batchSize) : 0;
    $pairIds = array();
    foreach($pairs as $p) $pairIds[] = intval($p['id']);
    vu_json(array(
        'ok' => true,
        'task_id' => $taskId,
        'total' => $total,
        'cached' => $cached,
        'pending' => $pending,
        'requests' => $requests,
        'batch_size' => $batchSize,
        'max_pairs' => $maxPairs,
        'daily_used' => ai_dedup_daily_used($dsql),
        'daily_limit' => isset($cfg['ai_dedup_daily_limit']) ? intval($cfg['ai_dedup_daily_limit']) : 0,
        'pair_ids' => $pairIds,
    ));
}

if($action === 'ai_judge')
{
    $status = ai_dedup_status();
    if(!$status['ok']) vu_fail($status['error']);
    $taskId = isset($_POST['task_id']) ? intval($_POST['task_id']) : 0;
    $pairIds = array_map('intval', vu_post_arr('pair_ids'));
    if($taskId <= 0 || empty($pairIds)) vu_fail('参数错误');
    $cfg = $status['cfg'];
    $batchSize = isset($cfg['ai_dedup_batch_size']) ? max(5, min(20, intval($cfg['ai_dedup_batch_size']))) : 10;
    if(count($pairIds) > $batchSize) $pairIds = array_slice($pairIds, 0, $batchSize);
    $in = implode(',', $pairIds);
    $dsql->SetQuery("SELECT * FROM sea_dedup_pair WHERE task_id={$taskId} AND id IN ({$in})");
    $dsql->Execute('vu_ai_judge_rows');
    $pairs = array();
    while($p = $dsql->GetArray('vu_ai_judge_rows')) $pairs[] = $p;
    if(empty($pairs)) vu_fail('没有可判定的候选对');
    try
    {
        $res = ai_dedup_judge_pairs($dsql, $pairs, $taskId, $adminName);
        $row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_dedup_pair WHERE task_id={$taskId} AND ai_verdict<>''");
        dedup_task_save($dsql, $taskId, array('pair_judged' => is_array($row) ? intval($row['c']) : 0));
        $summary = array();
        foreach($res['results'] as $one) $summary[$one['verdict']] = isset($summary[$one['verdict']]) ? $summary[$one['verdict']] + 1 : 1;
        vu_json(array('ok' => true, 'cached' => $res['cached'], 'calls' => $res['calls'], 'errors' => $res['errors'], 'summary' => $summary, 'results' => array_values($res['results'])));
    }
    catch(Exception $e)
    {
        vu_fail($e->getMessage());
    }
}

if($action === 'ai_retry')
{
    $taskId = isset($_POST['task_id']) ? intval($_POST['task_id']) : 0;
    if($taskId <= 0) vu_fail('参数错误');
    $dsql->ExecuteNoneQuery("UPDATE sea_dedup_pair SET ai_verdict='',ai_reason='',updated_at=" . time() . " WHERE task_id={$taskId} AND ai_verdict='error'");
    vu_json(array('ok' => true));
}

if($action === 'ai_group_recheck')
{
    $status = ai_dedup_status();
    if(!$status['ok']) vu_fail($status['error']);
    $clusterId = isset($_POST['cluster_id']) ? intval($_POST['cluster_id']) : 0;
    $cluster = $dsql->GetOne("SELECT * FROM sea_dedup_cluster WHERE id=" . intval($clusterId));
    if(!is_array($cluster)) vu_fail('分组不存在');
    $members = array_values(array_filter(array_map('intval', explode(',', (string)$cluster['member_ids']))));
    if(count($members) < 2) vu_fail('分组记录不足');
    $in = implode(',', $members);
    $dsql->SetQuery("SELECT * FROM sea_dedup_pair WHERE task_id=" . intval($cluster['task_id']) . " AND a_id IN ({$in}) AND b_id IN ({$in}) ORDER BY score DESC LIMIT 20");
    $dsql->Execute('vu_ai_recheck');
    $pairs = array();
    while($p = $dsql->GetArray('vu_ai_recheck')) $pairs[] = $p;
    if(empty($pairs)) vu_fail('该分组没有候选对');
    try
    {
        $res = ai_dedup_judge_pairs($dsql, $pairs, intval($cluster['task_id']), $adminName);
        vu_json(array('ok' => true, 'cached' => $res['cached'], 'calls' => $res['calls'], 'errors' => $res['errors'], 'results' => array_values($res['results'])));
    }
    catch(Exception $e)
    {
        vu_fail($e->getMessage());
    }
}

/* ================= 记录 / 回收站 / 忽略 ================= */

if($action === 'log_list')
{
    $page = max(1, isset($_GET['page']) ? intval($_GET['page']) : 1);
    $per = 20;
    $taskId = isset($_GET['task_id']) ? intval($_GET['task_id']) : 0;
    $where = $taskId > 0 ? " WHERE task_id={$taskId}" : '';
    $row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_dedup_log{$where}");
    $total = is_array($row) ? intval($row['c']) : 0;
    $offset = ($page - 1) * $per;
    $list = array();
    $dsql->SetQuery("SELECT * FROM sea_dedup_log{$where} ORDER BY id DESC LIMIT {$offset},{$per}");
    $dsql->Execute('vu_log_list');
    while($r = $dsql->GetArray('vu_log_list'))
    {
        $list[] = array(
            'id' => intval($r['id']),
            'task_id' => intval($r['task_id']),
            'cluster_id' => intval($r['cluster_id']),
            'action' => $r['action'],
            'master_id' => intval($r['master_id']),
            'target_ids' => $r['target_ids'],
            'detail' => json_decode((string)$r['detail_json'], true),
            'admin_id' => $r['admin_id'],
            'created_at' => date('Y-m-d H:i:s', intval($r['created_at'])),
        );
    }
    vu_json(array('ok' => true, 'total' => $total, 'page' => $page, 'per' => $per, 'list' => $list));
}

if($action === 'trash_list')
{
    $page = max(1, isset($_GET['page']) ? intval($_GET['page']) : 1);
    $per = 20;
    $keyword = isset($_GET['keyword']) ? trim((string)$_GET['keyword']) : '';
    $where = '';
    if($keyword !== '')
    {
        $kw = $dsql->realescape($keyword);
        $where = " WHERE title LIKE '%{$kw}%' OR v_id='" . intval($keyword) . "'";
    }
    $row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_dedup_trash{$where}");
    $total = is_array($row) ? intval($row['c']) : 0;
    $offset = ($page - 1) * $per;
    $list = array();
    $dsql->SetQuery("SELECT id,v_id,title,created_at,restored_at,purge_after FROM sea_dedup_trash{$where} ORDER BY id DESC LIMIT {$offset},{$per}");
    $dsql->Execute('vu_trash_list');
    while($r = $dsql->GetArray('vu_trash_list'))
    {
        $list[] = array(
            'id' => intval($r['id']),
            'v_id' => intval($r['v_id']),
            'title' => $r['title'],
            'created_at' => date('Y-m-d H:i:s', intval($r['created_at'])),
            'restored_at' => intval($r['restored_at']) > 0 ? date('Y-m-d H:i:s', intval($r['restored_at'])) : '',
            'purge_after' => date('Y-m-d H:i:s', intval($r['purge_after'])),
            'expired' => (intval($r['restored_at']) === 0 && intval($r['purge_after']) > 0 && intval($r['purge_after']) < time()) ? 1 : 0,
        );
    }
    vu_json(array('ok' => true, 'total' => $total, 'page' => $page, 'per' => $per, 'list' => $list));
}

if($action === 'trash_restore')
{
    $trashId = isset($_POST['trash_id']) ? intval($_POST['trash_id']) : 0;
    if($trashId <= 0) vu_fail('参数错误');
    try
    {
        $res = dedup_restore_trash($dsql, $trashId, $adminName);
        vu_json(array('ok' => true, 'result' => $res));
    }
    catch(Exception $e)
    {
        vu_fail($e->getMessage());
    }
}

if($action === 'trash_purge')
{
    if(vu_bool('purge_expired'))
    {
        $row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_dedup_trash WHERE restored_at=0 AND purge_after>0 AND purge_after<" . time());
        $cnt = is_array($row) ? intval($row['c']) : 0;
        $dsql->ExecuteNoneQuery("DELETE FROM sea_dedup_trash WHERE restored_at=0 AND purge_after>0 AND purge_after<" . time());
        dedup_log_insert($dsql, 0, 0, 'purge', 0, array(), array('expired' => $cnt), $adminName);
        vu_json(array('ok' => true, 'purged' => $cnt));
    }
    $ids = array_map('intval', vu_post_arr('trash_ids'));
    if(empty($ids)) vu_fail('请选择要清理的记录');
    $in = implode(',', $ids);
    $row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_dedup_trash WHERE id IN ({$in}) AND restored_at=0");
    $cnt = is_array($row) ? intval($row['c']) : 0;
    $dsql->ExecuteNoneQuery("DELETE FROM sea_dedup_trash WHERE id IN ({$in}) AND restored_at=0");
    dedup_log_insert($dsql, 0, 0, 'purge', 0, $ids, array('count' => $cnt), $adminName);
    vu_json(array('ok' => true, 'purged' => $cnt));
}

if($action === 'ignore_list')
{
    $page = max(1, isset($_GET['page']) ? intval($_GET['page']) : 1);
    $per = 20;
    $row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_dedup_ignore");
    $total = is_array($row) ? intval($row['c']) : 0;
    $offset = ($page - 1) * $per;
    $list = array();
    $dsql->SetQuery("SELECT i.*, da.v_name AS a_name, db.v_name AS b_name FROM sea_dedup_ignore i LEFT JOIN sea_data da ON da.v_id=i.a_id LEFT JOIN sea_data db ON db.v_id=i.b_id ORDER BY i.created_at DESC LIMIT {$offset},{$per}");
    $dsql->Execute('vu_ignore_list');
    while($r = $dsql->GetArray('vu_ignore_list'))
    {
        $list[] = array(
            'a_id' => intval($r['a_id']),
            'b_id' => intval($r['b_id']),
            'a_name' => (string)$r['a_name'],
            'b_name' => (string)$r['b_name'],
            'admin_id' => $r['admin_id'],
            'created_at' => date('Y-m-d H:i:s', intval($r['created_at'])),
        );
    }
    vu_json(array('ok' => true, 'total' => $total, 'page' => $page, 'per' => $per, 'list' => $list));
}

if($action === 'ignore_remove')
{
    $a = isset($_POST['a_id']) ? intval($_POST['a_id']) : 0;
    $b = isset($_POST['b_id']) ? intval($_POST['b_id']) : 0;
    if($a <= 0 || $b <= 0) vu_fail('参数错误');
    dedup_unignore_pair($dsql, $a, $b);
    vu_json(array('ok' => true));
}

/* ================= AI 参数设置 ================= */

if($action === 'ai_settings_save')
{
    $path = deepseek_ai_config_path();
    $vars = deepseek_ai_read_vars($path);
    $vars['ai_dedup_batch_size'] = isset($_POST['ai_dedup_batch_size']) ? max(5, min(20, intval($_POST['ai_dedup_batch_size']))) : 10;
    $vars['ai_dedup_max_pairs'] = isset($_POST['ai_dedup_max_pairs']) ? max(1, min(2000, intval($_POST['ai_dedup_max_pairs']))) : 300;
    $vars['ai_dedup_daily_limit'] = isset($_POST['ai_dedup_daily_limit']) ? max(0, intval($_POST['ai_dedup_daily_limit'])) : 100;
    $vars['ai_dedup_min_confidence'] = isset($_POST['ai_dedup_min_confidence']) ? max(0, min(1, floatval($_POST['ai_dedup_min_confidence']))) : 0.75;
    $vars['ai_dedup_auto_apply'] = (isset($_POST['ai_dedup_auto_apply']) && $_POST['ai_dedup_auto_apply'] === 'on') ? 'on' : 'off';
    $lock = deepseek_ai_lock();
    $saved = deepseek_ai_write_vars($path, $vars);
    if($lock) { flock($lock, LOCK_UN); fclose($lock); }
    if(!$saved) vu_fail('保存失败，请检查 data/admin/ai.php 是否可写');
    $cfg = deepseek_load_config(true);
    vu_json(array('ok' => true, 'config' => array(
        'ai_dedup_batch_size' => intval($cfg['ai_dedup_batch_size']),
        'ai_dedup_max_pairs' => intval($cfg['ai_dedup_max_pairs']),
        'ai_dedup_daily_limit' => intval($cfg['ai_dedup_daily_limit']),
        'ai_dedup_min_confidence' => floatval($cfg['ai_dedup_min_confidence']),
        'ai_dedup_auto_apply' => $cfg['ai_dedup_auto_apply'],
    )));
}

/* ================= 设置 ================= */

if($action === 'settings_get')
{
    vu_json(array('ok' => true, 'config' => dedup_load_config()));
}

if($action === 'settings_save')
{
    $input = array(
        'dedup_trash_days' => isset($_POST['dedup_trash_days']) ? intval($_POST['dedup_trash_days']) : 30,
        'dedup_log_days' => isset($_POST['dedup_log_days']) ? intval($_POST['dedup_log_days']) : 90,
        'dedup_ignore_words' => isset($_POST['dedup_ignore_words']) ? (string)$_POST['dedup_ignore_words'] : '',
    );
    if(!dedup_save_config($input)) vu_fail('保存失败，请检查 data/admin 目录是否可写');
    dedup_cleanup_expired_logs($dsql);
    vu_json(array('ok' => true, 'config' => dedup_load_config(true)));
}

vu_fail('未知操作');

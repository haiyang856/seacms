<?php
/**
 * 影片去重优化核心库（AI 智能去重）
 * 依赖 include/ai.php 的 deepseek_chat_json / deepseek_load_config / deepseek_ai_active_providers
 */

if(!defined('sea_INC'))
{
    if(defined('sea_ADMIN')) define('sea_INC', dirname(__FILE__));
    else exit('Request Error!');
}

define('AI_DEDUP_PROMPT_VERSION', 'v1');

function ai_dedup_status()
{
    if(!function_exists('deepseek_load_config'))
    {
        return array('ok' => false, 'error' => 'AI 模块未加载', 'cfg' => array(), 'providers' => array());
    }
    $cfg = deepseek_load_config();
    $providers = deepseek_ai_active_providers($cfg);
    $ok = true;
    $error = '';
    if($cfg['open'] !== 'on')
    {
        $ok = false;
        $error = 'AI 功能未开启（请到 AI 配置开启顶部「功能开关」）';
    }
    elseif(empty($providers))
    {
        $ok = false;
        $error = '没有可用的 AI 接口（请检查接口启用状态、URL、Key、模型）';
    }
    return array('ok' => $ok, 'error' => $error, 'cfg' => $cfg, 'providers' => $providers);
}

function ai_dedup_stat_table()
{
    return function_exists('sea_state_table') ? sea_state_table('ai_stat') : 'sea_ai_stat';
}

function ai_dedup_daily_used($dsql)
{
    $table = ai_dedup_stat_table();
    $row = $dsql->GetOne("SELECT COALESCE(SUM(calls),0) AS c FROM {$table} WHERE scene='dedup' AND stat_date='" . date('Y-m-d') . "'");
    return is_array($row) ? intval($row['c']) : 0;
}

function ai_dedup_cache_key($aId, $bId, $verA, $verB)
{
    $a = min(intval($aId), intval($bId));
    $b = max(intval($aId), intval($bId));
    return sha1($a . '|' . $b . '|' . (string)$verA . '|' . (string)$verB . '|' . AI_DEDUP_PROMPT_VERSION);
}

function ai_dedup_version_from_row($row)
{
    if(!is_array($row)) return '0';
    return md5(intval(isset($row['v_addtime']) ? $row['v_addtime'] : 0)
        . '|' . (isset($row['v_name']) ? $row['v_name'] : '')
        . '|' . (isset($row['v_publishyear']) ? $row['v_publishyear'] : '')
        . '|' . (isset($row['v_nickname']) ? $row['v_nickname'] : '')
        . '|' . (isset($row['v_enname']) ? $row['v_enname'] : ''));
}

function ai_dedup_record_version($dsql, $vid)
{
    $row = $dsql->GetOne("SELECT v_addtime,v_name,v_publishyear,v_nickname,v_enname FROM sea_data WHERE v_id=" . intval($vid));
    if(!is_array($row)) return '0';
    return ai_dedup_version_from_row($row);
}

function ai_dedup_summary($dsql, $vid)
{
    $vid = intval($vid);
    $row = $dsql->GetOne("SELECT d.v_id,d.v_name,d.v_enname,d.v_nickname,d.v_publishyear,d.v_publisharea,d.v_director,d.v_actor,d.v_total,d.v_addtime,d.tid,t.tname,"
        . " c.body AS content_body, p.body AS play_body"
        . " FROM sea_data d LEFT JOIN sea_type t ON t.tid=d.tid LEFT JOIN sea_content c ON c.v_id=d.v_id LEFT JOIN sea_playdata p ON p.v_id=d.v_id"
        . " WHERE d.v_id={$vid}");
    if(!is_array($row)) return null;
    $content = dedup_plain_text(isset($row['content_body']) ? $row['content_body'] : '');
    $excerpt = function_exists('mb_substr') ? mb_substr($content, 0, 120, 'UTF-8') : substr($content, 0, 120);
    $sources = array();
    if(function_exists('meili_parse_playdata'))
    {
        $pd = meili_parse_playdata(isset($row['play_body']) ? $row['play_body'] : '');
        $sources = isset($pd['froms']) ? $pd['froms'] : array();
    }
    return array(
        'id' => $vid,
        'title' => (string)$row['v_name'],
        'enname' => (string)$row['v_enname'],
        'nickname' => (string)$row['v_nickname'],
        'year' => intval($row['v_publishyear']),
        'area' => (string)$row['v_publisharea'],
        'type' => (string)$row['tname'],
        'director' => (string)$row['v_director'],
        'actor' => (string)$row['v_actor'],
        'total_episodes' => (string)$row['v_total'],
        'play_sources' => $sources,
        'content_excerpt' => $excerpt,
        'addtime' => intval($row['v_addtime']) > 0 ? date('Y-m-d', intval($row['v_addtime'])) : '',
    );
}

function ai_dedup_build_messages(array $pairPayload)
{
    $system = "你是严谨的影视数据库去重审核员。判断两条站内影片记录是否指向同一部作品。\n\n"
        . "判定口径：\n"
        . "- duplicate：同一部作品被重复录入。标题写法、繁简、别名、标点、清晰度/版本标签不同，但年份、主创、剧情、播放源等核心信息一致。\n"
        . "- variant：同一作品的不同版本/更新进度/合集与单集（如“全集”与“更新至10集”），不是错误数据，但可考虑合并或保留其一。\n"
        . "- not_duplicate：同名不同作品（翻拍、续集、不同季、电影与剧集）、不同内容。\n"
        . "- uncertain：信息不足，无法判断。\n\n"
        . "特别注意：\n"
        . "1. 续集、第二季、番外、同名翻拍必须判为 not_duplicate，不要被相似标题误导。\n"
        . "2. 年份相差 2 年以上且标题相同，优先考虑同名不同作品，除非别名/主创/播放源能证明是同一作品。\n"
        . "3. 只输出 JSON，不要输出解释性文字或 Markdown。";
    $user = "请判断以下候选对，pair_id 必须原样返回：\n"
        . json_encode($pairPayload, JSON_UNESCAPED_UNICODE) . "\n\n"
        . "输出格式：\n"
        . '{"results":[{"pair_id":"101-998","verdict":"duplicate|variant|not_duplicate|uncertain",'
        . '"confidence":0.0,"canonical_title":"","master_id":101,'
        . '"merge_advice":"keep_master|merge_fields|manual","reason":"不超过60字"}]}';
    return array(
        array('role' => 'system', 'content' => $system),
        array('role' => 'user', 'content' => $user),
    );
}

/**
 * 判定一批候选对（含缓存命中处理），返回结果数组
 *
 * @param array $pairs sea_dedup_pair 行数组（含 id/a_id/b_id）
 * @return array ['results'=>[pair_id=>...], 'cached'=>int, 'calls'=>int, 'errors'=>int]
 */
function ai_dedup_judge_pairs($dsql, array $pairs, $taskId, $adminId)
{
    $status = ai_dedup_status();
    if(!$status['ok']) throw new Exception($status['error']);
    $cfg = $status['cfg'];
    $batchSize = isset($cfg['ai_dedup_batch_size']) ? max(5, min(20, intval($cfg['ai_dedup_batch_size']))) : 10;
    $minConf = isset($cfg['ai_dedup_min_confidence']) ? floatval($cfg['ai_dedup_min_confidence']) : 0.75;
    $dailyLimit = isset($cfg['ai_dedup_daily_limit']) ? intval($cfg['ai_dedup_daily_limit']) : 100;
    if($dailyLimit > 0)
    {
        $used = ai_dedup_daily_used($dsql);
        if($used >= $dailyLimit)
        {
            throw new Exception('今日 AI 去重额度已用完（' . $used . '/' . $dailyLimit . ' 次）');
        }
    }

    $results = array();
    $cacheHits = 0;
    $calls = 0;
    $errors = 0;
    $pending = array();
    $summaryCache = array();
    $verCache = array();

    foreach($pairs as $p)
    {
        $origA = intval($p['a_id']);
        $origB = intval($p['b_id']);
        $a = min($origA, $origB);
        $b = max($origA, $origB);
        if(!isset($verCache[$a])) $verCache[$a] = ai_dedup_record_version($dsql, $a);
        if(!isset($verCache[$b])) $verCache[$b] = ai_dedup_record_version($dsql, $b);
        $key = ai_dedup_cache_key($a, $b, $verCache[$a], $verCache[$b]);
        $c = $dsql->GetOne("SELECT * FROM sea_dedup_ai_cache WHERE cache_key='" . $dsql->realescape($key) . "'");
        if(is_array($c))
        {
            $res = array(
                'pair_id' => $a . '-' . $b,
                'a_id' => $a,
                'b_id' => $b,
                'verdict' => (string)$c['verdict'],
                'confidence' => floatval($c['confidence']),
                'reason' => (string)$c['reason'],
                'canonical_title' => (string)$c['canonical_title'],
                'master_id' => intval($c['master_id']),
                'merge_advice' => (string)$c['merge_advice'],
                'model' => (string)$c['model'],
                'cached' => true,
            );
            $results[$a . '-' . $b] = $res;
            $cacheHits++;
            ai_dedup_apply_result($dsql, $taskId, $a, $b, $res, $adminId, true);
        }
        else
        {
            $pending[] = array('a' => $a, 'b' => $b, 'key' => $key);
        }
    }

    if(!empty($pending))
    {
        // 按 batch_size 分批调用
        foreach(array_chunk($pending, $batchSize) as $chunk)
        {
            $payload = array();
            foreach($chunk as $item)
            {
                if(!isset($summaryCache[$item['a']])) $summaryCache[$item['a']] = ai_dedup_summary($dsql, $item['a']);
                if(!isset($summaryCache[$item['b']])) $summaryCache[$item['b']] = ai_dedup_summary($dsql, $item['b']);
                if(!$summaryCache[$item['a']] || !$summaryCache[$item['b']]) continue;
                $payload[] = array(
                    'pair_id' => $item['a'] . '-' . $item['b'],
                    'a' => $summaryCache[$item['a']],
                    'b' => $summaryCache[$item['b']],
                );
            }
            if(empty($payload)) continue;
            $messages = ai_dedup_build_messages($payload);
            $calls++;
            $resp = deepseek_chat_json($messages, 0.0, 120, 2000, 'dedup');
            if(empty($resp['ok']))
            {
                $errors += count($payload);
                foreach($payload as $pl)
                {
                    $parts = explode('-', $pl['pair_id']);
                    $a = intval($parts[0]);
                    $b = intval($parts[1]);
                    ai_dedup_apply_error($dsql, $taskId, $a, $b, isset($resp['error']) ? $resp['error'] : 'AI 调用失败');
                }
                continue;
            }
            $data = isset($resp['data']) && is_array($resp['data']) ? $resp['data'] : array();
            $list = isset($data['results']) && is_array($data['results']) ? $data['results'] : array();
            $byId = array();
            foreach($list as $one)
            {
                if(is_array($one) && isset($one['pair_id'])) $byId[(string)$one['pair_id']] = $one;
            }
            $model = isset($cfg['model']) ? (string)$cfg['model'] : '';
            foreach($payload as $pl)
            {
                $pid = $pl['pair_id'];
                $parts = explode('-', $pid);
                $a = intval($parts[0]);
                $b = intval($parts[1]);
                if(!isset($byId[$pid]))
                {
                    $errors++;
                    ai_dedup_apply_error($dsql, $taskId, $a, $b, 'AI 未返回该 pair 结果');
                    continue;
                }
                $one = $byId[$pid];
                $verdict = isset($one['verdict']) ? strtolower(trim((string)$one['verdict'])) : 'uncertain';
                if(!in_array($verdict, array('duplicate','variant','not_duplicate','uncertain'), true)) $verdict = 'uncertain';
                $conf = isset($one['confidence']) ? floatval($one['confidence']) : 0.0;
                $conf = max(0.0, min(1.0, $conf));
                if($verdict !== 'not_duplicate' && $conf < $minConf) $verdict = 'uncertain';
                $master = isset($one['master_id']) ? intval($one['master_id']) : 0;
                if($master !== $a && $master !== $b) $master = 0;
                $advice = isset($one['merge_advice']) ? trim((string)$one['merge_advice']) : '';
                if(!in_array($advice, array('keep_master','merge_fields','manual'), true)) $advice = '';
                $reason = isset($one['reason']) ? trim((string)$one['reason']) : '';
                if(function_exists('mb_substr')) $reason = mb_substr($reason, 0, 120, 'UTF-8');
                $canonical = isset($one['canonical_title']) ? trim((string)$one['canonical_title']) : '';
                if(function_exists('mb_substr')) $canonical = mb_substr($canonical, 0, 120, 'UTF-8');

                $res = array(
                    'pair_id' => $pid,
                    'a_id' => $a,
                    'b_id' => $b,
                    'verdict' => $verdict,
                    'confidence' => round($conf, 2),
                    'reason' => $reason,
                    'canonical_title' => $canonical,
                    'master_id' => $master,
                    'merge_advice' => $advice,
                    'model' => $model,
                    'cached' => false,
                );
                // 写缓存
                $raw = json_encode($one, JSON_UNESCAPED_UNICODE);
                $dsql->ExecuteNoneQuery("INSERT INTO sea_dedup_ai_cache (cache_key,a_id,b_id,verdict,confidence,reason,canonical_title,master_id,merge_advice,model,raw_json,created_at) VALUES ("
                    . "'" . $dsql->realescape($itemKey = ai_dedup_cache_key($a, $b, $verCache[$a], $verCache[$b])) . "',"
                    . $a . "," . $b . ",'" . $dsql->realescape($verdict) . "'," . round($conf, 2) . ",'"
                    . $dsql->realescape($reason) . "','" . $dsql->realescape($canonical) . "'," . $master . ",'"
                    . $dsql->realescape($advice) . "','" . $dsql->realescape($model) . "','"
                    . $dsql->realescape($raw) . "'," . time() . ") ON DUPLICATE KEY UPDATE verdict=VALUES(verdict),confidence=VALUES(confidence),reason=VALUES(reason),canonical_title=VALUES(canonical_title),master_id=VALUES(master_id),merge_advice=VALUES(merge_advice),model=VALUES(model),raw_json=VALUES(raw_json),created_at=VALUES(created_at)");
                $results[$pid] = $res;
                ai_dedup_apply_result($dsql, $taskId, $a, $b, $res, $adminId, false);
            }
        }
    }

    return array('results' => $results, 'cached' => $cacheHits, 'calls' => $calls, 'errors' => $errors);
}

function ai_dedup_level_for_verdict($verdict)
{
    $map = array('duplicate' => 4, 'variant' => 5, 'uncertain' => 6, 'not_duplicate' => 7);
    return isset($map[$verdict]) ? $map[$verdict] : 0;
}

/**
 * 依据分组内所有候选对的 AI 结论重新聚合分组级结论
 * 优先级：duplicate > variant > uncertain > not_duplicate
 */
function ai_dedup_refresh_cluster($dsql, $taskId, $cluster)
{
    $members = array_values(array_filter(array_map('intval', explode(',', (string)$cluster['member_ids']))));
    if(count($members) < 2) return $cluster;
    $in = implode(',', $members);
    $priority = array('duplicate' => 4, 'variant' => 3, 'uncertain' => 2, 'not_duplicate' => 1);
    $best = null;
    $bestPri = 0;
    $bestConf = -1.0;
    $dsql->SetQuery("SELECT ai_verdict,ai_confidence,ai_reason,ai_master_id FROM sea_dedup_pair WHERE task_id=" . intval($taskId)
        . " AND a_id IN ({$in}) AND b_id IN ({$in}) AND ai_verdict IN ('duplicate','variant','uncertain','not_duplicate')");
    $dsql->Execute('dedup_ai_refresh_pairs');
    while($p = $dsql->GetArray('dedup_ai_refresh_pairs'))
    {
        $v = (string)$p['ai_verdict'];
        if(!isset($priority[$v])) continue;
        $conf = floatval($p['ai_confidence']);
        $pri = $priority[$v];
        if($best === null || $pri > $bestPri || ($pri === $bestPri && $conf > $bestConf))
        {
            $best = $p;
            $bestPri = $pri;
            $bestConf = $conf;
        }
    }
    if($best === null) return $cluster;
    $verdict = (string)$best['ai_verdict'];
    $level = ai_dedup_level_for_verdict($verdict);
    $row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_dedup_pair WHERE task_id=" . intval($taskId)
        . " AND a_id IN ({$in}) AND b_id IN ({$in}) AND status=0 AND ai_verdict<>'not_duplicate'");
    $unresolved = is_array($row) ? intval($row['c']) : 0;
    $newStatus = ($verdict === 'not_duplicate' && $unresolved === 0) ? 1 : 0;
    // 已人工处理的分组不自动改动
    if(intval($cluster['status']) === 2) return $cluster;
    $now = time();
    $dsql->ExecuteNoneQuery("UPDATE sea_dedup_cluster SET ai_verdict='" . $dsql->realescape($verdict) . "',ai_confidence=" . round(floatval($best['ai_confidence']), 2)
        . ",ai_reason='" . $dsql->realescape($best['ai_reason']) . "',ai_master_id=" . intval($best['ai_master_id'])
        . ",level=" . intval($level) . ",status=" . intval($newStatus) . ",updated_at={$now} WHERE id=" . intval($cluster['id']));
    $cluster['ai_verdict'] = $verdict;
    $cluster['ai_confidence'] = round(floatval($best['ai_confidence']), 2);
    $cluster['ai_reason'] = $best['ai_reason'];
    $cluster['ai_master_id'] = intval($best['ai_master_id']);
    $cluster['level'] = $level;
    $cluster['status'] = $newStatus;
    return $cluster;
}

function ai_dedup_apply_result($dsql, $taskId, $a, $b, array $res, $adminId, $fromCache)
{
    $origA = intval($a);
    $origB = intval($b);
    $a = min($origA, $origB);
    $b = max($origA, $origB);
    $level = ai_dedup_level_for_verdict($res['verdict']);
    $status = ($res['verdict'] === 'not_duplicate') ? 1 : 0;
    $sql = "UPDATE sea_dedup_pair SET ai_verdict='" . $dsql->realescape($res['verdict']) . "',ai_confidence=" . round(floatval($res['confidence']), 2)
        . ",ai_reason='" . $dsql->realescape($res['reason']) . "',ai_master_id=" . intval($res['master_id'])
        . ",ai_merge_advice='" . $dsql->realescape($res['merge_advice']) . "',ai_model='" . $dsql->realescape($res['model'])
        . "',ai_time=" . time() . ",level=" . intval($level) . ",status=" . intval($status) . ",updated_at=" . time()
        . " WHERE task_id=" . intval($taskId) . " AND a_id={$a} AND b_id={$b}";
    $dsql->ExecuteNoneQuery($sql);

    if($res['verdict'] === 'not_duplicate')
    {
        dedup_ignore_pair($dsql, $a, $b, $adminId);
    }

    // 同步分组 AI 信息（按分组内全部候选对聚合，避免单对结论覆盖整组）
    $clusters = array();
    $dsql->SetQuery("SELECT * FROM sea_dedup_cluster WHERE task_id=" . intval($taskId) . " AND FIND_IN_SET({$a},member_ids) AND FIND_IN_SET({$b},member_ids)");
    $dsql->Execute('dedup_ai_clusters');
    while($c = $dsql->GetArray('dedup_ai_clusters')) $clusters[] = $c;
    foreach($clusters as $c)
    {
        $c = ai_dedup_refresh_cluster($dsql, $taskId, $c);
        // 可选：自动执行高置信重复（默认关闭，必须同时满足严格条件）
        if($res['verdict'] === 'duplicate' && floatval($res['confidence']) >= 0.95 && intval($c['status']) === 0)
        {
            $aiCfg = function_exists('deepseek_load_config') ? deepseek_load_config() : array();
            if(isset($aiCfg['ai_dedup_auto_apply']) && $aiCfg['ai_dedup_auto_apply'] === 'on' && function_exists('dedup_apply_group'))
            {
                $members = array_values(array_filter(array_map('intval', explode(',', (string)$c['member_ids']))));
                if(count($members) === 2)
                {
                    $ra = $dsql->GetOne("SELECT v_publishyear,tid,v_recycled FROM sea_data WHERE v_id={$a}");
                    $rb = $dsql->GetOne("SELECT v_publishyear,tid,v_recycled FROM sea_data WHERE v_id={$b}");
                    $ya = is_array($ra) ? intval($ra['v_publishyear']) : 0;
                    $yb = is_array($rb) ? intval($rb['v_publishyear']) : 0;
                    $sameYear = ($ya > 0 && $ya === $yb);
                    $sameTid = (is_array($ra) && is_array($rb) && intval($ra['tid']) === intval($rb['tid']));
                    $notHidden = (is_array($ra) && is_array($rb) && intval($ra['v_recycled']) === 0 && intval($rb['v_recycled']) === 0);
                    if($sameYear && $sameTid && $notHidden)
                    {
                        $master = intval($c['ai_master_id']);
                        if(!in_array($master, $members, true)) $master = max($members);
                        try
                        {
                            dedup_apply_group($dsql, intval($c['id']), $master, 'merge', array(
                                'fill_empty' => 1, 'merge_play' => 1, 'merge_down' => 1, 'transfer_extra' => 1, 'longer_content' => 1,
                            ), 'ai_auto');
                        }
                        catch(Exception $e)
                        {
                            // 自动执行失败不影响 AI 结果展示，保留待人工审核
                        }
                    }
                }
            }
        }
    }
}

function ai_dedup_apply_error($dsql, $taskId, $a, $b, $error)
{
    $origA = intval($a);
    $origB = intval($b);
    $a = min($origA, $origB);
    $b = max($origA, $origB);
    $reason = function_exists('mb_substr') ? mb_substr((string)$error, 0, 120, 'UTF-8') : substr((string)$error, 0, 120);
    $dsql->ExecuteNoneQuery("UPDATE sea_dedup_pair SET ai_verdict='error',ai_reason='" . $dsql->realescape($reason) . "',ai_time=" . time() . ",updated_at=" . time() . " WHERE task_id=" . intval($taskId) . " AND a_id={$a} AND b_id={$b}");
}

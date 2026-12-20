<?php
/**
 * 弹幕配置、存储、权限与治理服务。
 * 依赖 include/common.php 中的 $dsql；所有公开输出均不包含 IP 或管理备注。
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}
require_once sea_INC . '/play_access.php';
require_once sea_INC . '/interaction.php';
if (is_file(sea_INC . '/ai.php')) {
    require_once sea_INC . '/ai.php';
}

function dm_db()
{
    global $dsql;
    return $dsql;
}

function dm_e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function dm_escape($value)
{
    global $dsql;
    $value = (string)$value;
    if (is_object($dsql) && isset($dsql->linkID)) {
        return mysqli_real_escape_string($dsql->linkID, $value);
    }
    return addslashes($value);
}

function dm_json($value)
{
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function dm_client_ip()
{
    $ip = function_exists('GetIP') ? GetIP() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $ip = trim((string)$ip);
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    }
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function dm_actor_key($uid = 0)
{
    $uid = intval($uid);
    if ($uid > 0) {
        return 'u:' . $uid;
    }
    $ip = dm_client_ip();
    $ua = substr(hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 16);
    return 'ip:' . hash('sha256', $ip . '|' . $ua);
}

function dm_default_config()
{
    return array(
        'enabled' => 'off',
        'terminals' => array('web' => 1, 'mobile' => 1, 'tv' => 1),
        'guest_send' => 0,
        'allowed_gids' => array(2),
        'interval' => 5,
        'rate_limit' => 20,
        'rate_window' => 60,
        'max_length' => 50,
        'banned_words' => '',
        'banned_users' => '',
        'audit_mode' => 'open',
        'report_auto_hide' => 5,
        'report_reasons' => array('违法违禁', '色情低俗', '广告诈骗', '人身攻击', '侵犯隐私', '剧透', '引战', '恶意刷屏'),
        'quick_phrases' => array('前方高能', '哈哈哈', '说得好', '名场面', '泪目了', '下回更精彩'),
        'sync_interval' => 15,
        'window_seconds' => 180,
        'colors' => array('#FFFFFF', '#FE0302', '#FF7204', '#FFD302', '#00CD00', '#00A1D6'),
        'modes' => array('right', 'top', 'bottom'),
        'sizes' => array('small', 'normal', 'large'),
        'defaults' => array(
            'show' => 1,
            'opacity' => 0.9,
            'font_scale' => 1,
            'area' => 0.75,
            'speed' => 1,
            'density' => 'standard',
            'anti_overlap' => 1,
            'sync_video' => 0
        ),
        'migrated_old' => 0,
        'updated_at' => 0
    );
}

function dm_config_file()
{
    return sea_DATA . '/admin/dm.php';
}

function dm_load_config($force = false)
{
    static $cache = null;
    if ($cache !== null && !$force) {
        return $cache;
    }
    $config = dm_default_config();
    $file = dm_config_file();
    if (is_file($file)) {
        $dm_config = null;
        include $file;
        if (is_array($dm_config)) {
            $config = array_replace_recursive($config, $dm_config);
        }
    }
    $config['enabled'] = $config['enabled'] === 'on' ? 'on' : 'off';
    foreach (array('interval', 'rate_limit', 'rate_window', 'max_length', 'report_auto_hide', 'sync_interval', 'window_seconds') as $key) {
        $config[$key] = intval($config[$key]);
    }
    $config['interval'] = max(0, min(3600, $config['interval']));
    $config['rate_limit'] = max(1, min(1000, $config['rate_limit']));
    $config['rate_window'] = max(10, min(86400, $config['rate_window']));
    $config['max_length'] = max(1, min(128, $config['max_length']));
    $config['report_auto_hide'] = max(0, min(10000, $config['report_auto_hide']));
    $config['sync_interval'] = max(5, min(300, $config['sync_interval']));
    $config['window_seconds'] = max(30, min(1800, $config['window_seconds']));
    if (!in_array($config['audit_mode'], array('open', 'review', 'ai'), true)) {
        $config['audit_mode'] = 'open';
    }
    $config['allowed_gids'] = array_values(array_unique(array_map('intval', (array)$config['allowed_gids'])));
    foreach (array('web', 'mobile', 'tv') as $terminal) {
        $config['terminals'][$terminal] = !empty($config['terminals'][$terminal]) ? 1 : 0;
    }
    $cache = $config;
    return $cache;
}

function dm_save_config($config)
{
    $current = dm_load_config(true);
    $config = array_replace_recursive($current, is_array($config) ? $config : array());
    $config['updated_at'] = time();
    $file = dm_config_file();
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $content = "<?php\n\$dm_config = " . var_export($config, true) . ";\n";
    $tmp = $file . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
        return false;
    }
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($file, true);
    }
    dm_load_config(true);
    return true;
}

function dm_parse_pool_id($poolId)
{
    $poolId = trim((string)$poolId);
    if (preg_match('/^(\d+)-(\d+)-(\d+)(?:\s*P)?$/i', $poolId, $m)) {
        return array('vid' => intval($m[1]), 'source_no' => intval($m[2]), 'episode_no' => intval($m[3]));
    }
    return null;
}

function dm_pool_key($vid, $sourceNo, $episodeNo)
{
    return intval($vid) . '-' . intval($sourceNo) . '-' . intval($episodeNo);
}

function dm_public_config($uid = 0, $terminal = 'web')
{
    $cfg = dm_load_config();
    $member = play_access_member($uid);
    $gid = intval($member['gid']);
    $switch = ci_config('dm_switch', '0');
    $enabled = $switch !== '0';
    $canSend = $enabled && ($switch === '1' || $uid > 0);
    $muted = $uid > 0 ? ci_mute_status($uid) : array('muted' => false);
    if (!empty($muted['muted'])) {
        $canSend = false;
    }
    return array(
        'enabled' => $enabled,
        'terminal_enabled' => $enabled,
        'can_send' => $canSend,
        'reason' => $canSend ? '' : (!$enabled ? 'disabled' : (!empty($muted['muted']) ? 'muted' : 'login_required')),
        'logged_in' => $uid > 0,
        'gid' => $gid,
        'switch' => $switch,
        'max_length' => 120,
        'interval' => ci_config('dm_times', 5),
        'audit' => 0,
        'report_auto_hide' => ci_config('report_hide', 5),
        'modes' => $cfg['modes'],
        'colors' => $cfg['colors'],
        'sizes' => $cfg['sizes'],
        'defaults' => $cfg['defaults'],
        'report_reasons' => ci_report_reasons(),
        'muted' => !empty($muted['muted']),
        'mute_until' => intval($muted['until'] ?? 0),
        'server_time' => time()
    );
}

function dm_clean_text($text)
{
    $text = (string)$text;
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
    $text = preg_replace('/\s+/u', ' ', $text);
    return trim((string)$text);
}

function dm_banned_hit($text, $rawWords)
{
    $parts = preg_split('/[,，\r\n]+/u', (string)$rawWords);
    foreach ($parts as $word) {
        $word = trim((string)$word);
        if ($word !== '' && mb_stripos($text, $word, 0, 'UTF-8') !== false) {
            return $word;
        }
    }
    return false;
}

function dm_is_muted($uid = 0, $username = '')
{
    global $dsql;
    $uid = intval($uid);
    $now = time();
    if ($uid > 0) {
        $row = $dsql->GetOne("SELECT id,until,reason FROM sea_danmaku_mute WHERE uid=$uid AND (until=0 OR until>$now) ORDER BY id DESC LIMIT 1");
        if (is_array($row)) {
            return array('muted' => true, 'until' => intval($row['until']), 'reason' => (string)$row['reason']);
        }
    }
    $actor = dm_escape(dm_actor_key($uid));
    $row = $dsql->GetOne("SELECT id,until,reason FROM sea_danmaku_mute WHERE actor_key='$actor' AND (until=0 OR until>$now) ORDER BY id DESC LIMIT 1");
    if (is_array($row)) {
        return array('muted' => true, 'until' => intval($row['until']), 'reason' => (string)$row['reason']);
    }
    return array('muted' => false, 'until' => 0, 'reason' => '');
}

function dm_add_event($cid, $poolKey, $action)
{
    $cid = intval($cid);
    $poolKey = dm_escape($poolKey);
    $action = dm_escape($action);
    $now = time();
    dm_db()->ExecuteNoneQuery("INSERT INTO sea_danmaku_event(cid,pool_key,action,addtime) VALUES($cid,'$poolKey','$action',$now)");
}

function dm_send($input, $uid = 0, $terminal = 'web')
{
    $cfg = dm_load_config();
    $member = play_access_member($uid);
    $uid = intval($member['uid']);
    $username = $uid > 0 ? (string)$member['username'] : '游客';
    if ($member['state'] !== 1 && $uid > 0) {
        return array('ok' => false, 'code' => 403, 'reason' => 'account_disabled', 'msg' => '账号已被禁用');
    }
    $permission = ci_dm_can_send($uid);
    if (empty($permission['ok'])) {
        return $permission;
    }
    $mute = ci_assert_can_publish($uid);
    if (empty($mute['ok'])) {
        return $mute;
    }

    $vid = intval($input['vid'] ?? 0);
    $sourceNo = intval($input['source_no'] ?? $input['s'] ?? -1);
    $episodeNo = intval($input['episode_no'] ?? $input['e'] ?? -1);
    $access = play_access_episode($vid, $sourceNo, $episodeNo, $uid);
    if (empty($access['ok'])) {
        return array('ok' => false, 'code' => 400, 'reason' => 'invalid_episode', 'msg' => '播放剧集不存在');
    }
    if (empty($access['full_access'])) {
        return array('ok' => false, 'code' => 403, 'reason' => $access['reason'] ?: 'purchase_required', 'msg' => '购买或解锁本集后才能发送弹幕');
    }

    $text = dm_clean_text($input['text'] ?? '');
    $length = mb_strlen($text, 'UTF-8');
    if ($length < 1) {
        return array('ok' => false, 'code' => 400, 'reason' => 'empty_text', 'msg' => '弹幕内容不能为空');
    }
    if ($length > 120) {
        return array('ok' => false, 'code' => 400, 'reason' => 'text_too_long', 'msg' => '弹幕最多 120 个字符');
    }
    $word = ci_banned_hit($text);
    if ($word !== false) {
        return array('ok' => false, 'code' => 400, 'reason' => 'banned_word', 'msg' => '弹幕包含禁止发布的内容');
    }
    if (function_exists('ai_input_censor_guard') && !ai_input_censor_guard($text, 'danmaku', $input['ai_ticket'] ?? '', $input['ai_ts'] ?? 0)) {
        return array('ok' => false, 'code' => 400, 'reason' => 'ai_rejected', 'msg' => '检测到不合规内容');
    }
    $text = ci_filter_words($text);
    $mode = (string)($input['mode'] ?? 'right');
    $color = strtoupper((string)($input['color'] ?? '#FFFFFF'));
    $size = (string)($input['size'] ?? 'normal');
    if (!in_array($mode, $cfg['modes'], true)) {
        $mode = 'right';
    }
    if (!in_array($size, $cfg['sizes'], true)) {
        $size = 'normal';
    }
    $allowedColors = array_map('strtoupper', $cfg['colors']);
    if (!in_array($color, $allowedColors, true) || !preg_match('/^#[0-9A-F]{6}$/', $color)) {
        $color = '#FFFFFF';
    }
    $time = floatval($input['time'] ?? 0);
    if (!is_finite($time) || $time < 0 || $time > 86400) {
        $time = 0;
    }
    $clientMsgId = preg_match('/^[A-Za-z0-9_\-]{8,64}$/', (string)($input['client_msg_id'] ?? '')) ? (string)$input['client_msg_id'] : '';
    if ($clientMsgId !== '') {
        $safeClient = dm_escape($clientMsgId);
        $idScope = $uid > 0 ? "uid=$uid" : "ip='" . dm_escape(dm_client_ip()) . "'";
        $exists = dm_db()->GetOne("SELECT cid,status FROM sea_danmaku_list WHERE $idScope AND client_msg_id='$safeClient' LIMIT 1");
        if (is_array($exists)) {
            return array('ok' => true, 'duplicate' => true, 'cid' => intval($exists['cid']), 'status' => intval($exists['status']), 'result' => 'duplicate');
        }
    }

    $actorKey = dm_escape(dm_actor_key($uid));
    $now = time();
    $interval = ci_config('dm_times', 5);
    $state = dm_db()->GetOne("SELECT * FROM sea_danmaku_send_state WHERE actor_key='$actorKey' LIMIT 1");
    if (is_array($state)) {
        if ($interval > 0 && $now - intval($state['last_send']) < $interval) {
            $wait = $interval - ($now - intval($state['last_send']));
            return array('ok' => false, 'code' => 429, 'reason' => 'rate_limited', 'msg' => '发送太频繁，请 ' . max(1, $wait) . ' 秒后再试');
        }
        dm_db()->ExecuteNoneQuery("UPDATE sea_danmaku_send_state SET last_send=$now,update_time=$now WHERE actor_key='$actorKey'");
    } else {
        dm_db()->ExecuteNoneQuery("INSERT INTO sea_danmaku_send_state(actor_key,last_send,window_start,window_count,update_time) VALUES('$actorKey',$now,$now,1,$now)");
    }

    // 发布后默认可见；后台「会员交互」可设置发布后默认隐藏
    $status = ci_config('dm_publish_hidden', 0) ? 3 : 1;
    $hiddenReason = $status === 3 ? '弹幕发布后默认隐藏' : '';
    $safeHiddenReason = dm_escape($hiddenReason);

    $poolKey = dm_pool_key($vid, $sourceNo, $episodeNo);
    $safeText = dm_escape($text);
    $safeUser = dm_escape($username);
    $safeIp = dm_escape(dm_client_ip());
    $safePool = dm_escape($poolKey);
    $safeMode = dm_escape($mode);
    $safeColor = dm_escape($color);
    $safeSize = dm_escape($size);
    $safeSource = dm_escape(in_array($terminal, array('web', 'mobile', 'tv'), true) ? $terminal : 'web');
    $clientSql = $clientMsgId === '' ? 'NULL' : "'" . dm_escape($clientMsgId) . "'";
    $sql = "INSERT INTO sea_danmaku_list(id,vid,source_no,episode_no,uid,type,text,color,size,videotime,ip,time,user,status,client_msg_id,source,audit_time,update_time,hidden_reason) "
        . "VALUES('$safePool',$vid,$sourceNo,$episodeNo,$uid,'$safeMode','$safeText','$safeColor','$safeSize',$time,'$safeIp',$now,'$safeUser',$status,$clientSql,'$safeSource',$now,$now,'$safeHiddenReason')";
    if (!dm_db()->ExecuteNoneQuery($sql)) {
        if ($clientMsgId !== '') {
            $exists = dm_db()->GetOne("SELECT cid,status FROM sea_danmaku_list WHERE $idScope AND client_msg_id='$safeClient' LIMIT 1");
            if (is_array($exists)) {
                return array('ok' => true, 'duplicate' => true, 'cid' => intval($exists['cid']), 'status' => intval($exists['status']), 'result' => 'duplicate');
            }
        }
        return array('ok' => false, 'code' => 500, 'reason' => 'write_failed', 'msg' => '弹幕保存失败，请稍后重试');
    }
    $cidRow = dm_db()->GetOne('SELECT LAST_INSERT_ID() AS id');
    $cid = intval($cidRow['id'] ?? 0);
    if ($cid > 0 && function_exists('meili_sync_danmaku')) {
        meili_sync_danmaku($cid, 'upsert');
    }
    $eventId = 0;
    if ($status === 1) {
        dm_add_event($cid, $poolKey, 'upsert');
        $eventRow = dm_db()->GetOne('SELECT MAX(event_id) AS id FROM sea_danmaku_event WHERE cid=' . $cid);
        $eventId = intval($eventRow['id'] ?? 0);
    }
    return array(
        'ok' => true,
        'cid' => $cid,
        'status' => $status,
        'result' => $status === 1 ? 'published' : 'hidden',
        'event_id' => $eventId,
        'time' => $time
    );
}

function dm_format_item($row, $uid = 0)
{
    $uid = intval($uid);
    return array(
        'cid' => intval($row['cid']),
        'time' => round(floatval($row['videotime']), 3),
        'text' => (string)$row['text'],
        'color' => (string)$row['color'],
        'mode' => (string)$row['type'],
        'size' => (string)$row['size'],
        'user' => intval($row['uid']) > 0 ? (string)$row['user'] : '游客',
        'send_time' => intval($row['time']),
        'is_self' => $uid > 0 && intval($row['uid']) === $uid
    );
}

function dm_list($input, $uid = 0)
{
    $cfg = dm_load_config();
    if (!ci_dm_enabled()) {
        return array('items' => array(), 'has_more' => false, 'next_cursor' => 0, 'resync' => false, 'disabled' => true);
    }
    $vid = intval($input['vid'] ?? 0);
    $sourceNo = intval($input['source_no'] ?? $input['s'] ?? -1);
    $episodeNo = intval($input['episode_no'] ?? $input['e'] ?? -1);
    $all = !empty($input['all']) || !isset($input['from']);
    $from = max(0, floatval($input['from'] ?? 0));
    $to = max($from, floatval($input['to'] ?? 86400));
    $limit = max(1, min(500, intval($input['limit'] ?? 500)));
    $cursor = max(0, intval($input['cursor'] ?? 0));
    if ($vid <= 0 || $sourceNo < 0 || $episodeNo < 0) {
        return array('items' => array(), 'has_more' => false, 'next_cursor' => 0, 'resync' => false);
    }
    $sql = "SELECT * FROM sea_danmaku_list WHERE vid=$vid AND source_no=$sourceNo AND episode_no=$episodeNo AND status=1 AND cid>$cursor ";
    if (!$all) {
        $sql .= "AND videotime>=$from AND videotime<=$to ";
    }
    $sql .= "ORDER BY cid ASC LIMIT " . ($limit + 1);
    dm_db()->SetQuery($sql);
    dm_db()->Execute('dm_list');
    $items = array();
    while ($row = dm_db()->GetArray('dm_list')) {
        $items[] = $row;
    }
    $hasMore = count($items) > $limit;
    if ($hasMore) {
        array_pop($items);
    }
    $out = array();
    $next = $cursor;
    foreach ($items as $row) {
        $out[] = dm_format_item($row, $uid);
        $next = intval($row['cid']);
    }
    $latest = dm_db()->GetOne('SELECT MAX(event_id) AS id FROM sea_danmaku_event');
    return array(
        'items' => $out,
        'has_more' => $hasMore,
        'next_cursor' => $next,
        'from' => $from,
        'to' => $to,
        'high_water_event' => intval($latest['id'] ?? 0),
        'server_time' => time()
    );
}

function dm_sync($input, $uid = 0)
{
    if (!ci_dm_enabled()) {
        return array('events' => array(), 'has_more' => false, 'resync' => false, 'disabled' => true);
    }
    $vid = intval($input['vid'] ?? 0);
    $sourceNo = intval($input['source_no'] ?? $input['s'] ?? -1);
    $episodeNo = intval($input['episode_no'] ?? $input['e'] ?? -1);
    $after = max(0, intval($input['after_event'] ?? 0));
    $limit = max(1, min(200, intval($input['limit'] ?? 200)));
    $pool = dm_escape(dm_pool_key($vid, $sourceNo, $episodeNo));
    $oldest = dm_db()->GetOne('SELECT MIN(event_id) AS id FROM sea_danmaku_event');
    $oldestId = intval($oldest['id'] ?? 0);
    if ($after > 0 && $oldestId > 0 && $after < $oldestId - 1) {
        return array('events' => array(), 'has_more' => false, 'resync' => true, 'latest_event' => intval($oldestId));
    }
    dm_db()->SetQuery("SELECT * FROM sea_danmaku_event WHERE pool_key='$pool' AND event_id>$after ORDER BY event_id ASC LIMIT " . ($limit + 1));
    dm_db()->Execute('dm_sync');
    $rows = array();
    while ($row = dm_db()->GetArray('dm_sync')) {
        $rows[] = $row;
    }
    $hasMore = count($rows) > $limit;
    if ($hasMore) {
        array_pop($rows);
    }
    $events = array();
    $latest = $after;
    foreach ($rows as $row) {
        $event = array('event_id' => intval($row['event_id']), 'action' => $row['action'], 'cid' => intval($row['cid']));
        if ($row['action'] === 'upsert') {
            $cid = intval($row['cid']);
            $item = dm_db()->GetOne("SELECT * FROM sea_danmaku_list WHERE cid=$cid AND status=1 LIMIT 1");
            if (is_array($item)) {
                $event['item'] = dm_format_item($item, $uid);
            } else {
                $event['action'] = 'delete';
            }
        }
        $events[] = $event;
        $latest = intval($row['event_id']);
    }
    $max = dm_db()->GetOne('SELECT MAX(event_id) AS id FROM sea_danmaku_event');
    return array('events' => $events, 'has_more' => $hasMore, 'resync' => false, 'latest_event' => $latest, 'server_time' => time());
}

function dm_report($input, $uid = 0)
{
    if (!ci_dm_enabled()) {
        return array('ok' => false, 'code' => 403, 'reason' => 'disabled', 'msg' => '弹幕功能已关闭');
    }
    $uid = intval($uid);
    if ($uid <= 0) {
        return array('ok' => false, 'code' => 2001, 'reason' => 'login_required', 'msg' => '请先登录后再举报');
    }
    $member = play_access_member($uid);
    if ($member['state'] !== 1) {
        return array('ok' => false, 'code' => 403, 'reason' => 'account_disabled', 'msg' => '账号已被禁用');
    }
    $cid = intval($input['cid'] ?? 0);
    $reason = dm_clean_text($input['reason'] ?? '');
    $detail = mb_substr(dm_clean_text($input['detail'] ?? ''), 0, 255, 'UTF-8');
    $cfg = dm_load_config();
    if ($cid <= 0 || !in_array($reason, ci_report_reasons(), true)) {
        return array('ok' => false, 'code' => 400, 'reason' => 'invalid_report', 'msg' => '请选择有效的举报原因');
    }
    $danmaku = dm_db()->GetOne("SELECT * FROM sea_danmaku_list WHERE cid=$cid LIMIT 1");
    if (!is_array($danmaku)) {
        return array('ok' => false, 'code' => 404, 'reason' => 'not_found', 'msg' => '弹幕不存在');
    }
    $key = dm_escape('u:' . $uid);
    $exists = dm_db()->GetOne("SELECT rid FROM sea_danmaku_report WHERE cid=$cid AND reporter_key='$key' LIMIT 1");
    if (is_array($exists)) {
        return array('ok' => true, 'duplicate' => true, 'msg' => '你已经举报过该弹幕');
    }
    $safeReason = dm_escape($reason);
    $safeDetail = dm_escape($detail);
    $safeIp = dm_escape(dm_client_ip());
    $pool = dm_escape((string)$danmaku['id']);
    $now = time();
    if (!dm_db()->ExecuteNoneQuery("INSERT INTO sea_danmaku_report(cid,id,uid,reporter_key,reason,detail,text,type,time,ip,status) VALUES($cid,'$pool',$uid,'$key','$safeReason','$safeDetail','$safeDetail','$safeReason','$now','$safeIp',0)")) {
        return array('ok' => false, 'code' => 500, 'reason' => 'write_failed', 'msg' => '举报提交失败，请稍后重试');
    }
    dm_db()->ExecuteNoneQuery("UPDATE sea_danmaku_list SET report_count=report_count+1,update_time=$now WHERE cid=$cid");
    $count = intval(dm_db()->GetOne("SELECT report_count FROM sea_danmaku_list WHERE cid=$cid")['report_count'] ?? 0);
    $reportHide = ci_config('report_hide', 5);
    if ($reportHide > 0 && $count >= $reportHide && intval($danmaku['status']) === 1) {
        dm_db()->ExecuteNoneQuery("UPDATE sea_danmaku_list SET status=3,hidden_reason='达到举报阈值自动隐藏',update_time=$now WHERE cid=$cid");
        if (function_exists('meili_sync_danmaku')) {
            meili_sync_danmaku($cid, 'upsert');
        }
        dm_add_event($cid, (string)$danmaku['id'], 'hide');
    }
    return array('ok' => true, 'report_count' => $count, 'msg' => '举报成功，感谢你的反馈');
}

function dm_preferences($uid, $input = null)
{
    if ($input !== null && !ci_dm_enabled()) {
        return array('ok' => false, 'code' => 403, 'reason' => 'disabled', 'msg' => '弹幕功能已关闭');
    }
    $uid = intval($uid);
    if ($uid <= 0) {
        return array('ok' => false, 'code' => 2001, 'reason' => 'login_required', 'msg' => '请先登录');
    }
    $row = dm_db()->GetOne("SELECT * FROM sea_danmaku_preference WHERE uid=$uid LIMIT 1");
    $decode = function ($json, $default) {
        $data = json_decode((string)$json, true);
        return is_array($data) ? $data : $default;
    };
    $defaults = dm_default_config()['defaults'];
    $current = array(
        'settings' => array_merge($defaults, $decode($row['settings_json'] ?? '', array())),
        'settings_revision' => intval($row['settings_revision'] ?? 0),
        'settings_update_time' => intval($row['settings_update_time'] ?? 0)
    );
    if ($input === null) {
        return array('ok' => true, 'preferences' => $current, 'server_time' => time());
    }
    $nowMs = intval(round(microtime(true) * 1000));
    $clientSettingsTime = max(0, intval($input['settings_update_time'] ?? 0));
    $settings = is_array($input['settings'] ?? null) ? $input['settings'] : array();
    $allowed = array('show', 'opacity', 'font_scale', 'area', 'speed', 'density', 'anti_overlap', 'sync_video');
    $newSettings = $current['settings'];
    foreach ($allowed as $key) {
        if (!array_key_exists($key, $settings)) {
            continue;
        }
        $value = $settings[$key];
        if (in_array($key, array('show', 'anti_overlap', 'sync_video'), true)) {
            $newSettings[$key] = !empty($value) ? 1 : 0;
        } elseif ($key === 'density') {
            if (in_array($value, array('compact', 'standard', 'dense'), true)) {
                $newSettings[$key] = $value;
            }
        } else {
            $value = floatval($value);
            $ranges = array('opacity' => array(0.25, 1), 'font_scale' => array(0.75, 1.5), 'area' => array(0.25, 1), 'speed' => array(0.5, 2));
            if ($value >= $ranges[$key][0] && $value <= $ranges[$key][1]) {
                $newSettings[$key] = $value;
            }
        }
    }
    // 没有时间戳的旧客户端视为最新提交；有时间戳时只允许不比云端更旧的标量覆盖。
    if ($clientSettingsTime > 0 && $clientSettingsTime < $current['settings_update_time']) {
        $newSettings = $current['settings'];
        $settingsTime = $current['settings_update_time'];
    } else {
        $settingsTime = $nowMs;
    }
    $settingsJson = dm_escape(dm_json($newSettings));
    $settingsRevision = $current['settings_revision'] + 1;
    $now = time();
    if (is_array($row)) {
        $sql = "UPDATE sea_danmaku_preference SET settings_json='$settingsJson',"
            . "settings_revision=$settingsRevision,settings_update_time=$settingsTime,updatetime=$now WHERE uid=$uid";
    } else {
        $sql = "INSERT INTO sea_danmaku_preference(uid,settings_json,settings_revision,settings_update_time,updatetime) "
            . "VALUES($uid,'$settingsJson',$settingsRevision,$settingsTime,$now)";
    }
    dm_db()->ExecuteNoneQuery($sql);
    return dm_preferences($uid, null);
}

function dm_delete_mine($uid, $cid)
{
    $uid = intval($uid);
    $cid = intval($cid);
    if ($uid <= 0 || $cid <= 0) {
        return false;
    }
    $owned = dm_db()->GetOne("SELECT cid,id FROM sea_danmaku_list WHERE cid=$cid AND uid=$uid LIMIT 1");
    if (!is_array($owned)) {
        return false;
    }
    if (!dm_db()->ExecuteNoneQuery("DELETE FROM sea_danmaku_list WHERE cid=$cid AND uid=$uid LIMIT 1")) {
        return false;
    }
    if (function_exists('meili_sync_danmaku')) {
        meili_sync_danmaku($cid, 'delete');
    }
    dm_db()->ExecuteNoneQuery("DELETE FROM sea_danmaku_report WHERE cid=$cid");
    dm_db()->ExecuteNoneQuery("DELETE FROM sea_ai_censor WHERE src='danmaku' AND rid=$cid");
    dm_add_event($cid, (string)$owned['id'], 'delete');
    return true;
}

function dm_mine($uid, $page = 1, $limit = 20, $status = -1)
{
    global $dsql;
    $uid = intval($uid);
    $page = max(1, intval($page));
    $limit = max(1, min(50, intval($limit)));
    $offset = ($page - 1) * $limit;
    $where = "dm.uid=$uid";
    if (in_array(intval($status), array(0, 1, 2, 3), true) && intval($status) >= 0) {
        $where .= ' AND dm.status=' . intval($status);
    }
    $countRow = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_danmaku_list dm WHERE $where");
    $total = intval($countRow['c'] ?? 0);
    $dsql->SetQuery("SELECT dm.*,d.v_name,d.tid FROM sea_danmaku_list dm LEFT JOIN sea_data d ON d.v_id=dm.vid WHERE $where ORDER BY dm.cid DESC LIMIT $offset,$limit");
    $dsql->Execute('dm_mine');
    $items = array();
    while ($row = $dsql->GetArray('dm_mine')) {
        $items[] = array(
            'cid' => intval($row['cid']),
            'vid' => intval($row['vid']),
            'video_title' => (string)($row['v_name'] ?? ''),
            'source_no' => intval($row['source_no']),
            'episode_no' => intval($row['episode_no']),
            'time' => round(floatval($row['videotime']), 3),
            'text' => (string)$row['text'],
            'status' => intval($row['status']),
            'reason' => intval($row['status']) === 1 ? '' : (string)$row['hidden_reason'],
            'send_time' => intval($row['time'])
        );
    }
    return array(
        'items' => $items,
        'list' => array_map(function ($item) {
            return array(
                'id' => $item['cid'],
                'cid' => $item['cid'],
                'vid' => $item['vid'],
                'name' => $item['video_title'],
                'msg' => $item['text'],
                'dtime' => $item['send_time'],
                'sendtime' => $item['send_time'],
                'status' => $item['status'],
                'reason' => $item['reason'],
                'time' => $item['time'],
                'source_no' => $item['source_no'],
                'episode_no' => $item['episode_no']
            );
        }, $items),
        'total' => $total,
        'page' => $page,
        'limit' => $limit,
        'pages' => max(1, (int)ceil($total / $limit)),
        'totalpage' => max(1, (int)ceil($total / $limit))
    );
}

function dm_cleanup()
{
    $now = time();
    if (mt_rand(1, 100) !== 1) {
        return;
    }
    dm_db()->ExecuteNoneQuery('DELETE FROM sea_danmaku_event WHERE addtime<' . ($now - 7 * 86400) . ' LIMIT 2000');
    dm_db()->ExecuteNoneQuery('DELETE FROM sea_danmaku_report WHERE status>0 AND handle_time>0 AND handle_time<' . ($now - 180 * 86400) . ' LIMIT 1000');
    dm_db()->ExecuteNoneQuery('DELETE FROM sea_danmaku_send_state WHERE update_time<' . ($now - 7 * 86400) . ' LIMIT 1000');
}

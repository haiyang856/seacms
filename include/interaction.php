<?php
/**
 * 会员互动治理：弹幕/评论共用禁言、举报阈值与评论缓存处理。
 * 依赖 include/common.php 中的 $dsql；本文件不输出任何内容。
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}

require_once __DIR__ . '/meili_search.php';

function ci_e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function ci_escape($value)
{
    global $dsql;
    $value = (string)$value;
    if (is_object($dsql) && isset($dsql->linkID)) {
        return mysqli_real_escape_string($dsql->linkID, $value);
    }
    return addslashes($value);
}

function ci_table($name)
{
    global $cfg_dbprefix;
    $prefix = preg_match('/^[a-zA-Z0-9_]+$/', (string)$cfg_dbprefix) ? $cfg_dbprefix : 'sea_';
    return '`' . $prefix . $name . '`';
}

function ci_config($key, $default = '')
{
    global $cfg_dm_switch, $cfg_dm_times, $cfg_report_hide, $cfg_dm_publish_hidden, $cfg_comment_publish_hidden;
    $map = array(
        'dm_switch' => array('cfg_dm_switch', 'off'),
        'dm_times' => array('cfg_dm_times', 5),
        'report_hide' => array('cfg_report_hide', 5),
        'dm_publish_hidden' => array('cfg_dm_publish_hidden', 0),
        'comment_publish_hidden' => array('cfg_comment_publish_hidden', 0),
    );
    if (!isset($map[$key])) {
        return $default;
    }
    list($globalKey, $installDefault) = $map[$key];
    if (isset($GLOBALS[$globalKey]) && $GLOBALS[$globalKey] !== '') {
        $value = $GLOBALS[$globalKey];
    } else {
        // 升级兼容：新全局键尚未保存时读取旧弹幕配置，不改变线上既有状态。
        static $legacy = null;
        if ($legacy === null) {
            $legacy = array();
            $file = sea_DATA . '/admin/dm.php';
            if (is_file($file)) {
                $dm_config = null;
                include $file;
                if (is_array($dm_config)) {
                    $legacy = $dm_config;
                }
            }
        }
        if ($key === 'dm_switch') {
            if (($legacy['enabled'] ?? 'off') !== 'on') {
                $value = '0';
            } else {
                $value = !empty($legacy['guest_send']) ? '1' : '2';
            }
        } elseif ($key === 'dm_times') {
            $value = $legacy['interval'] ?? $installDefault;
        } elseif ($key === 'report_hide') {
            $value = $legacy['report_auto_hide'] ?? $installDefault;
        } else {
            $value = $installDefault;
        }
    }
    if ($key === 'dm_switch') {
        $value = (string)$value;
        return in_array($value, array('0', '1', '2'), true) ? $value : '0';
    }
    if ($key === 'dm_times') {
        return max(0, min(3600, intval($value)));
    }
    if ($key === 'report_hide') {
        return max(0, min(10000, intval($value)));
    }
    if ($key === 'dm_publish_hidden' || $key === 'comment_publish_hidden') {
        return intval($value) === 1 ? 1 : 0;
    }
    return $default;
}

function ci_dm_enabled()
{
    return ci_config('dm_switch', '0') !== '0';
}

function ci_dm_can_send($uid)
{
    $switch = ci_config('dm_switch', '0');
    if ($switch === '0') {
        return array('ok' => false, 'code' => 403, 'reason' => 'disabled', 'msg' => '弹幕功能已关闭');
    }
    if ($switch === '2' && intval($uid) <= 0) {
        return array('ok' => false, 'code' => 2001, 'reason' => 'login_required', 'msg' => '请先登录后再发送弹幕');
    }
    return array('ok' => true);
}

function ci_comment_switch()
{
    $value = isset($GLOBALS['cfg_gbookstart']) ? (string)$GLOBALS['cfg_gbookstart'] : '1';
    return in_array($value, array('0', '1', '2'), true) ? $value : '1';
}

function ci_comment_can_publish($uid)
{
    $switch = ci_comment_switch();
    if ($switch === '0') {
        return array('ok' => false, 'code' => 403, 'reason' => 'disabled', 'msg' => '评论功能已关闭');
    }
    if ($switch === '2' && intval($uid) <= 0) {
        return array('ok' => false, 'code' => 2001, 'reason' => 'login_required', 'msg' => '请先登录后再发表评论');
    }
    return array('ok' => true);
}

function ci_report_reasons()
{
    return array('违法违禁', '色情低俗', '广告诈骗', '人身攻击', '侵犯隐私', '剧透', '引战', '恶意刷屏');
}

function ci_valid_report_reason($reason)
{
    return in_array((string)$reason, ci_report_reasons(), true);
}

function ci_mute_row($uid)
{
    global $dsql;
    $uid = intval($uid);
    if ($uid <= 0) {
        return null;
    }
    $now = time();
    $table = ci_table('danmaku_mute');
    return $dsql->GetOne("SELECT id,uid,username,until,reason,admin_name,addtime,updatetime FROM $table WHERE uid=$uid AND (until=0 OR until>$now) ORDER BY id DESC LIMIT 1");
}

function ci_mute_status($uid)
{
    $row = ci_mute_row($uid);
    if (!is_array($row)) {
        return array('muted' => false, 'until' => 0, 'reason' => '');
    }
    return array('muted' => true, 'until' => intval($row['until']), 'reason' => (string)$row['reason']);
}

function ci_mute_message($status)
{
    $until = intval($status['until'] ?? 0);
    $when = $until === 0 ? '永久' : ('至 ' . date('Y-m-d H:i', $until));
    return '你已被禁言（' . $when . '），暂时不能发表评论或弹幕';
}

function ci_assert_can_publish($uid)
{
    $status = ci_mute_status($uid);
    if (!empty($status['muted'])) {
        return array('ok' => false, 'code' => 403, 'reason' => 'muted', 'msg' => ci_mute_message($status), 'until' => intval($status['until']));
    }
    return array('ok' => true);
}

/**
 * $days=null 表示不修改；'' 表示解除；'0' 永久；正整数 N 天。
 */
function ci_set_mute($uid, $days, $reason, $adminName = '')
{
    global $dsql;
    $uid = intval($uid);
    if ($uid <= 0 || $days === null) {
        return false;
    }
    $member = $dsql->GetOne('SELECT id,username FROM ' . ci_table('member') . " WHERE id=$uid LIMIT 1");
    if (!is_array($member)) {
        return false;
    }
    $table = ci_table('danmaku_mute');
    $now = time();
    $safeUser = ci_escape($member['username']);
    $safeReason = ci_escape(mb_substr(trim((string)$reason), 0, 255, 'UTF-8'));
    if ($safeReason === '') {
        $safeReason = ci_escape('违反会员互动规则');
    }
    $safeAdmin = ci_escape(mb_substr((string)$adminName, 0, 60, 'UTF-8'));
    if (trim((string)$days) === '') {
        return (bool)$dsql->ExecuteNoneQuery("UPDATE $table SET until=1,reason='$safeReason',admin_name='$safeAdmin',updatetime=$now WHERE uid=$uid AND (until=0 OR until>$now)");
    }
    $days = intval($days);
    if ($days < 0 || $days > 36500) {
        return false;
    }
    $until = $days > 0 ? $now + $days * 86400 : 0;
    // 同一 UID 仅保留一个当前有效期限；历史记录保留用于审计。
    $dsql->ExecuteNoneQuery("UPDATE $table SET until=1,updatetime=$now WHERE uid=$uid AND (until=0 OR until>$now)");
    $actor = ci_escape('u:' . $uid);
    return (bool)$dsql->ExecuteNoneQuery("INSERT INTO $table(uid,username,actor_key,scope,until,reason,admin_name,addtime,updatetime) VALUES($uid,'$safeUser','$actor','all',$until,'$safeReason','$safeAdmin',$now,$now)");
}

function ci_delete_comment_cache($mType, $vid)
{
    $mType = intval($mType) === 1 ? 1 : 0;
    $vid = intval($vid);
    if ($vid <= 0 || !defined('sea_DATA')) {
        return;
    }
    $file = sea_DATA . '/cache/review/' . $mType . '/' . $vid . '.js';
    if (is_file($file)) {
        @unlink($file);
    }
}

function ci_comment_is_hidden($row)
{
    return intval($row['report_hidden'] ?? 0) === 1;
}

/**
 * 解析评论 reply 字段（父评论 ID）对应的被回复用户名，用于后台列表与详情展示 @用户名。
 * 父评论已删除返回空字符串；父评论为匿名时返回“匿名网友”。
 */
function ci_comment_reply_name($replyId)
{
    global $dsql;
    static $cache = array();
    $replyId = intval($replyId);
    if ($replyId <= 0 || !is_object($dsql)) {
        return '';
    }
    if (array_key_exists($replyId, $cache)) {
        return $cache[$replyId];
    }
    $name = '';
    $row = $dsql->GetOne("SELECT username FROM sea_comment WHERE id=$replyId LIMIT 0,1");
    if (is_array($row)) {
        $uname = trim((string)$row['username']);
        $name = $uname !== '' ? $uname : '匿名网友';
    }
    $cache[$replyId] = $name;
    return $name;
}

function ci_report_comment($cid, $uid, $reason, $detail = '', $ip = '')
{
    global $dsql;
    $cid = intval($cid);
    $uid = intval($uid);
    if ($uid <= 0) {
        return array('ok' => false, 'code' => 2001, 'reason' => 'login_required', 'msg' => '请先登录后再举报');
    }
    if (!ci_valid_report_reason($reason)) {
        return array('ok' => false, 'code' => 400, 'reason' => 'invalid_reason', 'msg' => '请选择有效的举报原因');
    }
    $commentTable = ci_table('comment');
    $comment = $dsql->GetOne("SELECT id,v_id,m_type,ischeck,report_hidden FROM $commentTable WHERE id=$cid LIMIT 1");
    if (!is_array($comment)) {
        return array('ok' => false, 'code' => 404, 'reason' => 'not_found', 'msg' => '评论不存在');
    }
    $mType = intval($comment['m_type']) === 1 ? 1 : 0;
    $vid = intval($comment['v_id']);
    $reportTable = ci_table('comment_report');
    $key = ci_escape('u:' . $uid);
    $exists = $dsql->GetOne("SELECT rid FROM $reportTable WHERE cid=$cid AND reporter_key='$key' LIMIT 1");
    if (is_array($exists)) {
        return array('ok' => true, 'duplicate' => true, 'report_count' => intval($dsql->GetOne("SELECT report_count FROM $commentTable WHERE id=$cid")['report_count'] ?? 0), 'msg' => '你已经举报过该评论');
    }
    $safeReason = ci_escape($reason);
    $safeDetail = ci_escape(mb_substr(trim((string)$detail), 0, 255, 'UTF-8'));
    $safeIp = ci_escape(substr((string)$ip, 0, 64));
    $now = time();
    $sql = "INSERT INTO $reportTable(cid,m_type,v_id,uid,reporter_key,reason,detail,ip,status,addtime) VALUES($cid,$mType,$vid,$uid,'$key','$safeReason','$safeDetail','$safeIp',0,$now)";
    if (!$dsql->ExecuteNoneQuery($sql)) {
        return array('ok' => false, 'code' => 500, 'reason' => 'write_failed', 'msg' => '举报提交失败，请稍后重试');
    }
    $updated = $dsql->ExecuteNoneQuery("UPDATE $commentTable SET report_count=report_count+1 WHERE id=$cid");
    if ($updated === false) {
        return array('ok' => false, 'code' => 500, 'reason' => 'count_update_failed', 'msg' => '举报计数更新失败，请稍后重试');
    }
    $count = intval($dsql->GetOne("SELECT report_count FROM $commentTable WHERE id=$cid")['report_count'] ?? 0);
    $threshold = ci_config('report_hide', 5);
    if ($threshold > 0 && $count >= $threshold && intval($comment['report_hidden']) === 0) {
        $dsql->ExecuteNoneQuery("UPDATE $commentTable SET report_hidden=1,hidden_reason='达到举报阈值自动隐藏' WHERE id=$cid");
        meili_sync_comment($cid, 'upsert');
        ci_delete_comment_cache($mType, $vid);
    }
    return array('ok' => true, 'duplicate' => false, 'report_count' => $count, 'hidden' => $threshold > 0 && $count >= $threshold, 'msg' => '举报成功，感谢你的反馈');
}

function ci_set_comment_hidden($cid, $hidden, $adminName = '', $reason = '')
{
    global $dsql;
    $cid = intval($cid);
    $table = ci_table('comment');
    $row = $dsql->GetOne("SELECT v_id,m_type FROM $table WHERE id=$cid LIMIT 1");
    if (!is_array($row)) {
        return false;
    }
    $hidden = $hidden ? 1 : 0;
    $safeReason = ci_escape(mb_substr((string)$reason, 0, 255, 'UTF-8'));
    $dsql->ExecuteNoneQuery("UPDATE $table SET report_hidden=$hidden,hidden_reason='$safeReason' WHERE id=$cid");
    ci_delete_comment_cache(intval($row['m_type']), intval($row['v_id']));
    meili_sync_comment($cid, 'upsert');
    return true;
}

function ci_comment_locations($ids)
{
    global $dsql;
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)$ids))));
    $locations = array();
    if (!$ids) {
        return $locations;
    }
    $table = ci_table('comment');
    $idList = implode(',', $ids);
    $dsql->SetQuery("SELECT id,v_id,m_type FROM $table WHERE id IN ($idList)");
    $dsql->Execute('ci_comment_locations');
    while ($row = $dsql->GetArray('ci_comment_locations')) {
        $locations[intval($row['id'])] = array('v_id' => intval($row['v_id']), 'm_type' => intval($row['m_type']));
    }
    return $locations;
}

function ci_delete_comment_caches($ids)
{
    foreach (ci_comment_locations($ids) as $location) {
        ci_delete_comment_cache($location['m_type'], $location['v_id']);
    }
}

function ci_comment_voter_key($uid = 0, $create = false)
{
    $uid = intval($uid);
    if ($uid > 0) {
        return 'u:' . $uid;
    }
    $cookieName = 'sea_comment_voter';
    $current = (string)($_COOKIE[$cookieName] ?? '');
    if (preg_match('/^g:[a-f0-9]{32}$/', $current)) {
        return $current;
    }
    if (!$create) {
        return '';
    }
    $key = 'g:' . bin2hex(random_bytes(16));
    $https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (!empty($_SERVER['REQUEST_SCHEME']) && strtolower($_SERVER['REQUEST_SCHEME']) === 'https')
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'])[0])) === 'https');
    setcookie($cookieName, $key, array(
        'expires' => time() + 31536000,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax'
    ));
    $_COOKIE[$cookieName] = $key;
    return $key;
}

function ci_merge_guest_comment_votes($uid)
{
    global $dsql;
    $uid = intval($uid);
    $guestKey = ci_comment_voter_key(0, false);
    if ($uid <= 0 || $guestKey === '') {
        return false;
    }
    $voteTable = ci_table('comment_vote');
    $commentTable = ci_table('comment');
    $guestSql = ci_escape($guestKey);
    $userKey = 'u:' . $uid;
    $userSql = ci_escape($userKey);
    $rows = array();
    $dsql->SetQuery("SELECT cid,vote FROM $voteTable WHERE voter_key='$guestSql'");
    $dsql->Execute('guest_comment_votes_merge');
    while ($row = $dsql->GetArray('guest_comment_votes_merge')) {
        $rows[] = $row;
    }
    if (empty($rows)) {
        return true;
    }
    $inTx = @mysqli_begin_transaction($dsql->linkID);
    foreach ($rows as $row) {
        $cid = intval($row['cid']);
        $guestVote = intval($row['vote']) === -1 ? -1 : 1;
        $userVote = $dsql->GetOne("SELECT id FROM $voteTable WHERE cid=$cid AND voter_key='$userSql' LIMIT 1");
        if (is_array($userVote)) {
            // 同评论已有会员票：删除游客重复票，并撤回游客票产生的计数。
            $dsql->ExecuteNoneQuery("DELETE FROM $voteTable WHERE cid=$cid AND voter_key='$guestSql' LIMIT 1");
            $column = $guestVote === 1 ? 'agree' : 'anti';
            $dsql->ExecuteNoneQuery("UPDATE $commentTable SET $column=GREATEST($column-1,0) WHERE id=$cid");
        } else {
            $dsql->ExecuteNoneQuery("UPDATE $voteTable SET uid=$uid,voter_key='$userSql',updatetime=" . time() . " WHERE cid=$cid AND voter_key='$guestSql' LIMIT 1");
        }
    }
    if ($inTx) {
        @mysqli_commit($dsql->linkID);
    }
    $_COOKIE['sea_comment_voter'] = '';
    setcookie('sea_comment_voter', '', time() - 3600, '/');
    return true;
}

function ci_comment_vote_statuses($cids, $voterKey)
{
    global $dsql;
    $voterKey = (string)$voterKey;
    $statuses = array();
    if (!preg_match('/^(?:u:[1-9][0-9]*|g:[a-f0-9]{32})$/', $voterKey) || !is_array($cids) || empty($cids)) {
        return $statuses;
    }
    $ids = array();
    foreach ($cids as $cid) {
        $cid = intval($cid);
        if ($cid > 0) {
            $ids[$cid] = $cid;
        }
    }
    if (empty($ids)) {
        return $statuses;
    }
    $ids = array_slice(array_values($ids), 0, 1000);
    $idStr = implode(',', $ids);
    $voterSql = ci_escape($voterKey);
    $table = ci_table('comment_vote');
    $dsql->SetQuery("SELECT cid,vote FROM $table WHERE voter_key='$voterSql' AND cid IN ($idStr)");
    $dsql->Execute('comment_vote_statuses');
    while ($row = $dsql->GetArray('comment_vote_statuses')) {
        $vote = intval($row['vote'] ?? 0);
        if ($vote === 1 || $vote === -1) {
            $statuses[intval($row['cid'])] = $vote;
        }
    }
    return $statuses;
}

function ci_react_comment($cid, $uid, $requestedVote)
{
    global $dsql;
    $cid = intval($cid);
    $uid = intval($uid);
    $requestedVote = intval($requestedVote) === -1 ? -1 : 1;
    if ($cid <= 0) {
        return array('ok' => false, 'code' => 400, 'reason' => 'invalid_comment', 'msg' => '评论参数错误');
    }
    $clientIp = function_exists('GetIP') ? GetIP() : (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    $rateBucket = $uid > 0 ? 'commentvote:u:' . $uid : 'commentvote:ip:' . $clientIp;
    if (!sea_server_limit_hit($rateBucket, 20, 60)) {
        return array('ok' => false, 'code' => 429, 'reason' => 'rate_limited', 'msg' => '操作太频繁，请稍后再试');
    }
    $voterKey = ci_comment_voter_key($uid, true);
    $voterSql = ci_escape($voterKey);
    $commentTable = ci_table('comment');
    $voteTable = ci_table('comment_vote');
    if (!@mysqli_begin_transaction($dsql->linkID)) {
        return array('ok' => false, 'code' => 500, 'reason' => 'db_error', 'msg' => '投票失败，请稍后再试');
    }
    $comment = $dsql->GetOne("SELECT id,v_id,m_type FROM $commentTable WHERE id=$cid AND ischeck=1 AND report_hidden=0 LIMIT 1 FOR UPDATE");
    if (!is_array($comment)) {
        @mysqli_rollback($dsql->linkID);
        return array('ok' => false, 'code' => 404, 'reason' => 'not_found', 'msg' => '评论不存在或暂不可见');
    }
    $previous = $dsql->GetOne("SELECT vote FROM $voteTable WHERE cid=$cid AND voter_key='$voterSql' LIMIT 1 FOR UPDATE");
    $oldVote = is_array($previous) ? intval($previous['vote']) : 0;
    if ($oldVote !== 1 && $oldVote !== -1) {
        $oldVote = 0;
    }
    $newVote = $oldVote === $requestedVote ? 0 : $requestedVote;
    $now = time();
    if ($oldVote === 0 && $newVote !== 0) {
        $written = $dsql->ExecuteNoneQuery("INSERT INTO $voteTable(cid,uid,voter_key,vote,addtime,updatetime) VALUES($cid,$uid,'$voterSql',$newVote,$now,$now)");
    } elseif ($oldVote !== 0 && $newVote === 0) {
        $written = $dsql->ExecuteNoneQuery("DELETE FROM $voteTable WHERE cid=$cid AND voter_key='$voterSql' LIMIT 1");
    } else {
        $written = $dsql->ExecuteNoneQuery("UPDATE $voteTable SET uid=$uid,vote=$newVote,updatetime=$now WHERE cid=$cid AND voter_key='$voterSql' LIMIT 1");
    }
    if (!$written) {
        @mysqli_rollback($dsql->linkID);
        return array('ok' => false, 'code' => 500, 'reason' => 'db_error', 'msg' => '投票失败，请稍后再试');
    }
    if ($oldVote === 1 && $newVote !== 1) {
        $dsql->ExecuteNoneQuery("UPDATE $commentTable SET agree=GREATEST(agree-1,0) WHERE id=$cid");
    }
    if ($oldVote === -1 && $newVote !== -1) {
        $dsql->ExecuteNoneQuery("UPDATE $commentTable SET anti=GREATEST(anti-1,0) WHERE id=$cid");
    }
    if ($newVote === 1 && $oldVote !== 1) {
        $dsql->ExecuteNoneQuery("UPDATE $commentTable SET agree=agree+1 WHERE id=$cid");
    }
    if ($newVote === -1 && $oldVote !== -1) {
        $dsql->ExecuteNoneQuery("UPDATE $commentTable SET anti=anti+1 WHERE id=$cid");
    }
    $counts = $dsql->GetOne("SELECT agree,anti FROM $commentTable WHERE id=$cid LIMIT 1");
    if (!is_array($counts)) {
        @mysqli_rollback($dsql->linkID);
        return array('ok' => false, 'code' => 500, 'reason' => 'db_error', 'msg' => '投票失败，请稍后再试');
    }
    @mysqli_commit($dsql->linkID);
    ci_delete_comment_cache(intval($comment['m_type']), intval($comment['v_id']));
    return array(
        'ok' => true,
        'cid' => $cid,
        'myvote' => $newVote,
        'agree' => max(0, intval($counts['agree'])),
        'anti' => max(0, intval($counts['anti'])),
        'msg' => $newVote === 1 ? '已顶' : ($newVote === -1 ? '已踩' : '已取消')
    );
}

function ci_recount_comment_reports($cid = 0)
{
    global $dsql;
    $table = ci_table('comment');
    $report = ci_table('comment_report');
    $cid = intval($cid);
    $where = $cid > 0 ? " WHERE c.id=$cid" : '';
    $dsql->ExecuteNoneQuery("UPDATE $table c LEFT JOIN (SELECT cid,COUNT(*) AS cnt FROM $report GROUP BY cid) r ON r.cid=c.id SET c.report_count=COALESCE(r.cnt,0)$where");
    return true;
}

function ci_delete_comment($cid)
{
    global $dsql;
    $cid = intval($cid);
    $table = ci_table('comment');
    $row = $dsql->GetOne("SELECT v_id,m_type FROM $table WHERE id=$cid LIMIT 1");
    if (!is_array($row)) {
        return false;
    }
    $dsql->ExecuteNoneQuery('DELETE FROM ' . ci_table('comment_report') . " WHERE cid=$cid");
    $dsql->ExecuteNoneQuery('DELETE FROM ' . ci_table('comment_vote') . " WHERE cid=$cid");
    $dsql->ExecuteNoneQuery("DELETE FROM " . ci_table('ai_censor') . " WHERE src='comment' AND rid=$cid");
    $dsql->ExecuteNoneQuery("DELETE FROM $table WHERE id=$cid LIMIT 1");
    ci_delete_comment_cache(intval($row['m_type']), intval($row['v_id']));
    meili_sync_comment($cid, 'delete');
    return true;
}

function ci_banned_hit($text)
{
    global $cfg_banwords;
    $words = preg_split('/\r\n|\r|\n|\||,|，/u', (string)$cfg_banwords);
    foreach ($words as $word) {
        $word = trim((string)$word);
        if ($word !== '' && mb_strpos((string)$text, $word, 0, 'UTF-8') !== false) {
            return $word;
        }
    }
    return false;
}

function ci_filter_words($text)
{
    global $cfg_notallowstr;
    $words = preg_split('/\r\n|\r|\n|\||,|，/u', (string)$cfg_notallowstr);
    foreach ($words as $word) {
        $word = trim((string)$word);
        if ($word !== '') {
            $text = str_replace($word, '*', $text);
        }
    }
    return $text;
}

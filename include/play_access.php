<?php
/**
 * Web / App 共用的单集播放权限判断。
 * 不改变现有 videoaccess 的收费集序号规则：线路和集均使用 CMS 原始下标（从 0 开始）。
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}

function play_access_escape($value)
{
    global $dsql;
    $value = (string)$value;
    if (is_object($dsql) && isset($dsql->linkID)) {
        return mysqli_real_escape_string($dsql->linkID, $value);
    }
    return addslashes($value);
}

function play_access_member($uid = 0)
{
    global $dsql;
    $uid = max(0, intval($uid));
    if ($uid <= 0) {
        return array('uid' => 0, 'gid' => 1, 'username' => '', 'state' => 1, 'vip_end' => 0);
    }
    $row = $dsql->GetOne("SELECT id,username,gid,state,vipendtime FROM sea_member WHERE id=$uid LIMIT 1");
    if (!is_array($row)) {
        return array('uid' => 0, 'gid' => 1, 'username' => '', 'state' => 0, 'vip_end' => 0);
    }
    $gid = max(1, intval($row['gid']));
    $vipEnd = intval($row['vipendtime']);
    if ($gid > 2 && $vipEnd > 0 && $vipEnd < time()) {
        $gid = 2;
        $dsql->ExecuteNoneQuery("UPDATE sea_member SET gid=2 WHERE id=$uid");
        if (isset($_SESSION)) {
            $_SESSION['sea_user_group'] = 2;
        }
    } elseif (isset($_SESSION)) {
        $_SESSION['sea_user_group'] = $gid;
    }
    return array(
        'uid' => $uid,
        'gid' => $gid,
        'username' => (string)$row['username'],
        'state' => intval($row['state']),
        'vip_end' => $vipEnd
    );
}

/**
 * 解析播放数据。保留所有原始线路位置；空线路是否返回由 $includeEmpty 决定。
 */
function play_access_parse_sources($raw, $includeEmpty = true)
{
    $sources = array();
    if (!is_string($raw) || $raw === '') {
        return $sources;
    }
    $groups = explode('$$$', $raw);
    $displayIndex = 0;
    foreach ($groups as $sourceNo => $group) {
        if ($group === '' && !$includeEmpty) {
            continue;
        }
        $parts = explode('$$', $group, 2);
        $episodes = array();
        $rawEpisodes = isset($parts[1]) ? explode('#', $parts[1]) : array();
        foreach ($rawEpisodes as $episodeNo => $rawEpisode) {
            if ($rawEpisode === '') {
                continue;
            }
            $fields = explode('$', $rawEpisode);
            $url = trim((string)($fields[1] ?? ''));
            if ($url === '') {
                continue;
            }
            $episodes[] = array(
                'index' => intval($episodeNo),
                'name' => trim((string)($fields[0] ?? '')),
                'url' => $url,
                'player' => trim((string)($fields[2] ?? ''))
            );
        }
        if (!$episodes && !$includeEmpty) {
            continue;
        }
        $sources[] = array(
            'index' => $displayIndex,
            'source_no' => intval($sourceNo),
            'name' => trim((string)$parts[0]),
            'count' => count($rawEpisodes),
            'episodes' => $episodes
        );
        $displayIndex++;
    }
    return $sources;
}

function play_access_charge_indexes($rule, $count)
{
    $rule = trim((string)$rule);
    $count = max(0, intval($count));
    $indexes = array();
    if ($count === 0 || $rule === '') {
        return $indexes;
    }
    if (strpos($rule, 's') !== false) {
        $limit = max(0, intval(str_ireplace('s', '', $rule)));
        $indexes = $limit > 0 ? range(0, min($count, $limit) - 1) : array();
    } elseif (strpos($rule, 'e') !== false) {
        $limit = max(0, intval(str_ireplace('e', '', $rule)));
        $start = max(0, $count - $limit);
        $indexes = $limit > 0 ? range($start, $count - 1) : array();
    } elseif (strpos($rule, 'a') !== false) {
        $indexes = range(0, $count - 1);
    } elseif (strpos($rule, 'f') !== false) {
        $start = max(0, intval(str_ireplace('f', '', $rule)));
        if ($start < $count) {
            $indexes = range($start, $count - 1);
        }
    } else {
        foreach (explode(',', $rule) as $value) {
            $episode = intval($value) - 1;
            if ($episode >= 0 && $episode < $count) {
                $indexes[] = $episode;
            }
        }
    }
    return array_values(array_unique(array_map('intval', $indexes)));
}

/**
 * 返回指定原始线路/集的播放与发送权限。
 */
function play_access_episode($vid, $sourceNo, $episodeNo, $uid = 0)
{
    global $dsql;
    $vid = max(0, intval($vid));
    $sourceNo = max(0, intval($sourceNo));
    $episodeNo = max(0, intval($episodeNo));
    $uid = max(0, intval($uid));
    $result = array(
        'ok' => false,
        'reason' => 'invalid_episode',
        'vid' => $vid,
        'source_no' => $sourceNo,
        'episode_no' => $episodeNo,
        'full_access' => false,
        'trial_only' => false,
        'trial_seconds' => 0,
        'password_required' => false,
        'chargeable' => false,
        'purchased' => false,
        'episode' => null,
        'video' => null
    );
    if ($vid <= 0) {
        return $result;
    }
    $video = $dsql->GetOne(
        "SELECT d.v_id,d.tid,d.v_name,d.v_money,d.v_try,d.v_vip,d.v_psd,d.v_recycled,p.body AS playdata " .
        "FROM sea_data d LEFT JOIN sea_playdata p ON p.v_id=d.v_id " .
        "WHERE d.v_id=$vid LIMIT 1"
    );
    if (!is_array($video) || intval($video['v_recycled']) === 1) {
        $result['reason'] = 'video_not_found';
        return $result;
    }
    $sources = play_access_parse_sources((string)($video['playdata'] ?? ''), true);
    if (!isset($sources[$sourceNo])) {
        return $result;
    }
    $source = $sources[$sourceNo];
    $episode = null;
    foreach ($source['episodes'] as $item) {
        if (intval($item['index']) === $episodeNo) {
            $episode = $item;
            break;
        }
    }
    if ($episode === null) {
        return $result;
    }
    $result['ok'] = true;
    $result['episode'] = $episode;
    $result['video'] = $video;
    $result['trial_seconds'] = max(0, intval($video['v_try']));

    $member = play_access_member($uid);
    $payAll = false;
    if ($uid > 0 && intval($video['tid']) > 0 && function_exists('getUserAuth')) {
        $payAll = (bool)getUserAuth(intval($video['tid']), 'pay');
    }
    $purchased = false;
    if ($uid > 0) {
        $buy = $dsql->GetOne("SELECT id FROM sea_buy WHERE uid=$uid AND vid=$vid AND vfrom=$episodeNo LIMIT 1");
        $purchased = is_array($buy);
    }
    $count = max(intval($source['count']), $episodeNo + 1);
    $restricted = play_access_charge_indexes((string)($video['v_vip'] ?? ''), $count);
    $money = max(0, intval($video['v_money']));
    $chargeable = $money > 0 && in_array($episodeNo, $restricted, true);
    $accessible = !$chargeable || $payAll || $purchased;

    $passwordRequired = false;
    if (trim((string)($video['v_psd'] ?? '')) !== '') {
        $passwordRequired = ((string)($video['v_vip'] ?? '') === '' || !in_array($episodeNo, $restricted, true));
    }
    $unlocked = false;
    if (isset($_SESSION['sea_play_passwords'][$vid])) {
        $unlocked = (bool)$_SESSION['sea_play_passwords'][$vid];
    } elseif (isset($_POST['password']) && is_string($_POST['password']) && hash_equals((string)($video['v_psd'] ?? ''), $_POST['password'])) {
        $unlocked = true;
        // 匿名访客提交播放密码时按需启动会话，保证解锁状态可跨请求保持
        if (session_status() !== PHP_SESSION_ACTIVE && function_exists('sea_front_session_start')) {
            sea_front_session_start();
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['sea_play_passwords'][$vid] = true;
        }
    }
    if ($passwordRequired && $unlocked) {
        $passwordRequired = false;
    }

    $result['chargeable'] = $chargeable;
    $result['purchased'] = $purchased;
    $result['password_required'] = $passwordRequired;
    $result['full_access'] = $accessible && !$passwordRequired;
    $result['trial_only'] = $chargeable && !$accessible && $result['trial_seconds'] > 0;
    if (!$accessible) {
        $result['reason'] = 'purchase_required';
    } elseif ($passwordRequired) {
        $result['reason'] = 'password_required';
    } else {
        $result['reason'] = '';
    }
    return $result;
}

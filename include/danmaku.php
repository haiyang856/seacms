<?php
/**
 * 弹幕配置、存储、权限与治理服务。
 * 依赖 include/common.php 中的 $dsql；所有公开输出均不包含 IP 或管理备注。
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}
require_once sea_INC . '/play_access.php';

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
            'density' => 'standard'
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

function dm_table_columns($table)
{
    global $dsql;
    $table = dm_escape($table);
    $rows = array();
    $dsql->SetQuery("SHOW COLUMNS FROM `$table`");
    $dsql->Execute('dm_cols');
    while ($row = $dsql->GetArray('dm_cols')) {
        $rows[$row['Field']] = $row;
    }
    return $rows;
}

function dm_table_exists($table)
{
    global $dsql;
    $table = dm_escape($table);
    $result = mysqli_query($dsql->linkID, "SHOW TABLES LIKE '$table'");
    return $result && mysqli_fetch_row($result) !== null;
}

function dm_indexes($table)
{
    global $dsql;
    $table = dm_escape($table);
    $indexes = array();
    $dsql->SetQuery("SHOW INDEX FROM `$table`");
    $dsql->Execute('dm_idx');
    while ($row = $dsql->GetArray('dm_idx')) {
        $key = $row['Key_name'];
        if (!isset($indexes[$key])) {
            $indexes[$key] = array('unique' => intval($row['Non_unique']) === 0, 'columns' => array());
        }
        $indexes[$key]['columns'][intval($row['Seq_in_index']) - 1] = $row['Column_name'];
    }
    foreach ($indexes as &$index) {
        ksort($index['columns']);
        $index['columns'] = array_values($index['columns']);
    }
    return $indexes;
}

function dm_exec_ddl($sql)
{
    global $dsql;
    // 仅用于本文件内固定的建表/改表语句，避免旧 CheckSql 将 varchar( 误判为 char(。
    $result = mysqli_query($dsql->linkID, $sql);
    if ($result === false && getenv('DM_DEBUG_SQL')) {
        fwrite(STDERR, 'DDL ERROR: ' . mysqli_error($dsql->linkID) . "\nSQL: $sql\n");
    }
    return $result;
}

function dm_add_column($table, $column, $definition)
{
    $columns = dm_table_columns($table);
    if (!isset($columns[$column])) {
        dm_exec_ddl("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    }
}

function dm_add_index($table, $name, $columns, $unique = false)
{
    $indexes = dm_indexes($table);
    foreach ($indexes as $existingName => $index) {
        if ($index['columns'] === array_values($columns) && $index['unique'] === $unique) {
            return;
        }
        if ($existingName === $name) {
            return;
        }
    }
    $type = $unique ? 'UNIQUE KEY' : 'KEY';
    $cols = implode(',', array_map(function ($col) {
        return '`' . $col . '`';
    }, $columns));
    dm_exec_ddl("ALTER TABLE `$table` ADD $type `$name` ($cols)");
}

function dm_ensure_schema()
{
    static $done = false;
    $schemaMarker = sea_DATA . '/admin/danmaku_schema.v2';
    if ($done || is_file($schemaMarker)) {
        $done = true;
        return true;
    }
    $db = dm_db();
    $prefix = $GLOBALS['cfg_dbprefix'] ?? 'sea_';
    $list = $prefix . 'danmaku_list';
    $report = $prefix . 'danmaku_report';
    $ip = $prefix . 'danmaku_ip';

    if (!dm_table_exists($list)) {
        $db->ExecuteNoneQuery("CREATE TABLE IF NOT EXISTS `$list` (
          `cid` int NOT NULL AUTO_INCREMENT,
          `id` varchar(128) NOT NULL DEFAULT '' COMMENT '旧弹幕池id',
          `vid` int unsigned NOT NULL DEFAULT 0,
          `source_no` int NOT NULL DEFAULT 0,
          `episode_no` int NOT NULL DEFAULT 0,
          `uid` int unsigned NOT NULL DEFAULT 0,
          `type` varchar(32) NOT NULL DEFAULT 'right',
          `text` varchar(128) NOT NULL,
          `color` varchar(32) NOT NULL DEFAULT '#FFFFFF',
          `size` varchar(32) NOT NULL DEFAULT 'normal',
          `videotime` float NOT NULL DEFAULT 0,
          `ip` varchar(64) NOT NULL DEFAULT '',
          `time` int NOT NULL DEFAULT 0,
          `user` varchar(60) NOT NULL DEFAULT '游客',
          `status` tinyint NOT NULL DEFAULT 1,
          `report_count` int unsigned NOT NULL DEFAULT 0,
          `client_msg_id` varchar(64) DEFAULT NULL,
          `source` varchar(16) NOT NULL DEFAULT 'web',
          `audit_time` int unsigned NOT NULL DEFAULT 0,
          `update_time` int unsigned NOT NULL DEFAULT 0,
          `hidden_reason` varchar(255) NOT NULL DEFAULT '',
          PRIMARY KEY (`cid`),
          KEY `id` (`id`),
          KEY `idx_pool_time` (`vid`,`source_no`,`episode_no`,`status`,`videotime`),
          KEY `idx_uid_status` (`uid`,`status`,`time`),
          KEY `idx_status_time` (`status`,`time`),
          KEY `idx_report_count` (`report_count`,`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } else {
        $definitions = array(
            'uid' => "int unsigned NOT NULL DEFAULT 0 AFTER `cid`",
            'vid' => "int unsigned NOT NULL DEFAULT 0 AFTER `id`",
            'source_no' => "int NOT NULL DEFAULT 0 AFTER `vid`",
            'episode_no' => "int NOT NULL DEFAULT 0 AFTER `source_no`",
            'status' => "tinyint NOT NULL DEFAULT 1 AFTER `user`",
            'report_count' => "int unsigned NOT NULL DEFAULT 0 AFTER `status`",
            'client_msg_id' => "varchar(64) AFTER `report_count`",
            'source' => "varchar(16) NOT NULL DEFAULT 'web' AFTER `client_msg_id`",
            'audit_time' => "int unsigned NOT NULL DEFAULT 0 AFTER `source`",
            'update_time' => "int unsigned NOT NULL DEFAULT 0 AFTER `audit_time`",
            'hidden_reason' => "varchar(255) NOT NULL AFTER `update_time`"
        );
        foreach ($definitions as $column => $definition) {
            dm_add_column($list, $column, $definition);
        }
        dm_add_index($list, 'idx_pool_time', array('vid', 'source_no', 'episode_no', 'status', 'videotime'));
        dm_add_index($list, 'idx_uid_status', array('uid', 'status', 'time'));
        dm_add_index($list, 'idx_status_time', array('status', 'time'));
        dm_add_index($list, 'idx_report_count', array('report_count', 'status'));
        dm_add_index($list, 'uk_uid_client_msg', array('uid', 'client_msg_id'), true);
    }

    if (!dm_table_exists($report)) {
        $db->ExecuteNoneQuery("CREATE TABLE IF NOT EXISTS `$report` (
          `rid` int unsigned NOT NULL AUTO_INCREMENT,
          `cid` int NOT NULL,
          `id` varchar(128) NOT NULL DEFAULT '',
          `uid` int unsigned NOT NULL DEFAULT 0,
          `reporter_key` varchar(190) NOT NULL DEFAULT '',
          `reason` varchar(60) NOT NULL DEFAULT '',
          `detail` varchar(255) NOT NULL DEFAULT '',
          `text` varchar(255) NOT NULL DEFAULT '',
          `type` varchar(128) NOT NULL DEFAULT '',
          `time` varchar(20) NOT NULL DEFAULT '',
          `ip` varchar(64) NOT NULL DEFAULT '',
          `status` tinyint NOT NULL DEFAULT 0,
          `handle_time` int unsigned NOT NULL DEFAULT 0,
          `handle_admin` varchar(60) NOT NULL DEFAULT '',
          PRIMARY KEY (`rid`),
          UNIQUE KEY `uk_cid_reporter` (`cid`,`reporter_key`),
          KEY `idx_cid` (`cid`),
          KEY `idx_status` (`status`,`rid`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } else {
        $columns = dm_table_columns($report);
        if (!isset($columns['rid'])) {
            // 旧表以 text 为主键。必须先移除旧主键，才能新增 AUTO_INCREMENT 列。
            $indexes = dm_indexes($report);
            foreach ($indexes as $name => $index) {
                if ($index['unique'] && $index['columns'] === array('text')) {
                    if ($name === 'PRIMARY') {
                        dm_exec_ddl("ALTER TABLE `$report` DROP PRIMARY KEY");
                    } else {
                        dm_exec_ddl("ALTER TABLE `$report` DROP INDEX `$name`");
                    }
                }
            }
            dm_exec_ddl("ALTER TABLE `$report` ADD COLUMN `rid` int unsigned NOT NULL AUTO_INCREMENT FIRST, ADD PRIMARY KEY (`rid`)");
        }
        foreach (array(
            'uid' => "int unsigned NOT NULL DEFAULT 0 AFTER `cid`",
            'reporter_key' => "varchar(190) NOT NULL AFTER `uid`",
            'reason' => "varchar(60) NOT NULL AFTER `reporter_key`",
            'detail' => "varchar(255) NOT NULL AFTER `reason`",
            'status' => "tinyint NOT NULL DEFAULT 0 AFTER `ip`",
            'handle_time' => "int unsigned NOT NULL DEFAULT 0 AFTER `status`",
            'handle_admin' => "varchar(60) NOT NULL AFTER `handle_time`"
        ) as $column => $definition) {
            dm_add_column($report, $column, $definition);
        }
        // 旧记录没有 reporter_key，使用 rid 生成不会冲突的历史键。
        $db->ExecuteNoneQuery("UPDATE `$report` SET reporter_key=CONCAT('legacy:',rid) WHERE reporter_key=''");
        dm_add_index($report, 'uk_cid_reporter', array('cid', 'reporter_key'), true);
        dm_add_index($report, 'idx_cid', array('cid'));
        dm_add_index($report, 'idx_status', array('status', 'rid'));
    }

    if (!dm_table_exists($ip)) {
        $db->ExecuteNoneQuery("CREATE TABLE IF NOT EXISTS `$ip` (
          `ip` varchar(64) NOT NULL,
          `c` int NOT NULL DEFAULT 1,
          `time` int NOT NULL DEFAULT 0,
          PRIMARY KEY (`ip`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    $newTables = array(
        $prefix . 'danmaku_mute' => "CREATE TABLE IF NOT EXISTS `{$prefix}danmaku_mute` (
          `id` int unsigned NOT NULL AUTO_INCREMENT,
          `uid` int unsigned NOT NULL DEFAULT 0,
          `username` varchar(60) NOT NULL DEFAULT '',
          `actor_key` varchar(190) NOT NULL DEFAULT '',
          `scope` varchar(20) NOT NULL DEFAULT 'all',
          `until` int unsigned NOT NULL DEFAULT 0,
          `reason` varchar(255) NOT NULL DEFAULT '',
          `admin_name` varchar(60) NOT NULL DEFAULT '',
          `addtime` int unsigned NOT NULL DEFAULT 0,
          `updatetime` int unsigned NOT NULL DEFAULT 0,
          PRIMARY KEY (`id`),
          KEY `idx_uid_until` (`uid`,`until`),
          KEY `idx_actor` (`actor_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        $prefix . 'danmaku_send_state' => "CREATE TABLE IF NOT EXISTS `{$prefix}danmaku_send_state` (
          `actor_key` varchar(190) NOT NULL,
          `last_send` int unsigned NOT NULL DEFAULT 0,
          `window_start` int unsigned NOT NULL DEFAULT 0,
          `window_count` int unsigned NOT NULL DEFAULT 0,
          `update_time` int unsigned NOT NULL DEFAULT 0,
          PRIMARY KEY (`actor_key`),
          KEY `idx_update` (`update_time`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        $prefix . 'danmaku_event' => "CREATE TABLE IF NOT EXISTS `{$prefix}danmaku_event` (
          `event_id` bigint unsigned NOT NULL AUTO_INCREMENT,
          `cid` int NOT NULL DEFAULT 0,
          `pool_key` varchar(190) NOT NULL DEFAULT '',
          `action` varchar(16) NOT NULL DEFAULT 'upsert',
          `addtime` int unsigned NOT NULL DEFAULT 0,
          PRIMARY KEY (`event_id`),
          KEY `idx_pool_event` (`pool_key`,`event_id`),
          KEY `idx_addtime` (`addtime`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        $prefix . 'danmaku_preference' => "CREATE TABLE IF NOT EXISTS `{$prefix}danmaku_preference` (
          `uid` int unsigned NOT NULL,
          `settings_json` text,
          `blocked_words_json` text,
          `blocked_users_json` text,
          `settings_revision` int unsigned NOT NULL DEFAULT 0,
          `settings_update_time` bigint NOT NULL DEFAULT 0,
          `blocks_revision` int unsigned NOT NULL DEFAULT 0,
          `blocks_update_time` bigint NOT NULL DEFAULT 0,
          `updatetime` int unsigned NOT NULL DEFAULT 0,
          PRIMARY KEY (`uid`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    foreach ($newTables as $table => $sql) {
        if (!dm_table_exists($table)) {
            $db->ExecuteNoneQuery($sql);
        }
    }

    // 历史数据分批回填；无法解析的池标记为 -1，避免每个请求重复扫描。
    $backfillMarker = sea_DATA . '/admin/danmaku_backfill.done';
    if (!is_file($backfillMarker)) {
        $db->SetQuery("SELECT cid,id FROM `$list` WHERE vid=0 ORDER BY cid ASC LIMIT 500");
        $db->Execute('dm_backfill');
        $pending = array();
        while ($row = $db->GetArray('dm_backfill')) {
            $pending[] = $row;
        }
        foreach ($pending as $row) {
            $parsed = dm_parse_pool_id($row['id']);
            $cid = intval($row['cid']);
            if ($parsed) {
                $db->ExecuteNoneQuery("UPDATE `$list` SET vid={$parsed['vid']},source_no={$parsed['source_no']},episode_no={$parsed['episode_no']},status=1 WHERE cid=$cid AND vid=0");
            } else {
                $db->ExecuteNoneQuery("UPDATE `$list` SET vid=-1,status=1 WHERE cid=$cid AND vid=0");
            }
        }
        if (count($pending) < 500) {
            @file_put_contents($backfillMarker, (string)time());
        }
    }
    $uidMarker = sea_DATA . '/admin/danmaku_uid_backfill.done';
    if (!is_file($uidMarker)) {
        $db->SetQuery("SELECT cid,`user` FROM `$list` WHERE uid=0 AND `user`<>'游客' ORDER BY cid ASC LIMIT 500");
        $db->Execute('dm_uid_backfill');
        $uidRows = array();
        while ($row = $db->GetArray('dm_uid_backfill')) { $uidRows[] = $row; }
        foreach ($uidRows as $row) {
            $cid = intval($row['cid']);
            $username = dm_escape($row['user']);
            $member = $db->GetOne("SELECT COUNT(*) AS cnt,MIN(id) AS uid FROM sea_member WHERE username='$username'");
            if (is_array($member) && intval($member['cnt']) === 1) {
                $uid = intval($member['uid']);
                $db->ExecuteNoneQuery("UPDATE `$list` SET uid=$uid WHERE cid=$cid AND uid=0");
            }
        }
        if (count($uidRows) < 500) {
            @file_put_contents($uidMarker, (string)time());
        }
    }
    if (is_file($backfillMarker) && is_file($uidMarker)) {
        @file_put_contents($schemaMarker, (string)time());
    }
    $done = true;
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
    $canSend = $cfg['enabled'] === 'on'
        && !empty($cfg['terminals'][$terminal])
        && ($gid === 1 ? !empty($cfg['guest_send']) : in_array($gid, $cfg['allowed_gids'], true));
    return array(
        'enabled' => $cfg['enabled'] === 'on',
        'terminal_enabled' => !empty($cfg['terminals'][$terminal]),
        'can_send' => $canSend,
        'reason' => $canSend ? '' : ($cfg['enabled'] !== 'on' ? 'disabled' : 'group_denied'),
        'gid' => $gid,
        'guest_send' => !empty($cfg['guest_send']),
        'max_length' => $cfg['max_length'],
        'interval' => $cfg['interval'],
        'modes' => $cfg['modes'],
        'colors' => $cfg['colors'],
        'sizes' => $cfg['sizes'],
        'defaults' => $cfg['defaults'],
        'report_reasons' => $cfg['report_reasons'],
        'quick_phrases' => $cfg['quick_phrases'],
        'sync_interval' => $cfg['sync_interval'],
        'window_seconds' => $cfg['window_seconds'],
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
    $gid = intval($member['gid']);
    if ($member['state'] !== 1 && $uid > 0) {
        return array('ok' => false, 'code' => 403, 'reason' => 'account_disabled', 'msg' => '账号已被禁用');
    }
    if ($cfg['enabled'] !== 'on' || empty($cfg['terminals'][$terminal])) {
        return array('ok' => false, 'code' => 403, 'reason' => 'disabled', 'msg' => '弹幕功能已关闭');
    }
    if ($gid === 1) {
        if (empty($cfg['guest_send'])) {
            return array('ok' => false, 'code' => 2001, 'reason' => 'login_required', 'msg' => '请先登录后再发送弹幕');
        }
    } elseif (!in_array($gid, $cfg['allowed_gids'], true)) {
        return array('ok' => false, 'code' => 403, 'reason' => 'group_denied', 'msg' => '当前会员组没有发送弹幕的权限');
    }
    if ($uid > 0 && dm_banned_hit($username, $cfg['banned_users']) !== false) {
        return array('ok' => false, 'code' => 403, 'reason' => 'user_banned', 'msg' => '该用户名已被禁止发送弹幕');
    }
    $mute = dm_is_muted($uid, $username);
    if ($mute['muted']) {
        return array('ok' => false, 'code' => 403, 'reason' => 'muted', 'msg' => '你已被禁言' . ($mute['until'] > 0 ? '至' . date('Y-m-d H:i', $mute['until']) : ''));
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
    if ($length > $cfg['max_length']) {
        return array('ok' => false, 'code' => 400, 'reason' => 'text_too_long', 'msg' => '弹幕最多 ' . $cfg['max_length'] . ' 个字符');
    }
    $word = dm_banned_hit($text, $cfg['banned_words']);
    if ($word !== false) {
        return array('ok' => false, 'code' => 400, 'reason' => 'banned_word', 'msg' => '弹幕包含禁止发布的内容');
    }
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
    $state = dm_db()->GetOne("SELECT * FROM sea_danmaku_send_state WHERE actor_key='$actorKey' LIMIT 1");
    if (is_array($state)) {
        if ($cfg['interval'] > 0 && $now - intval($state['last_send']) < $cfg['interval']) {
            $wait = $cfg['interval'] - ($now - intval($state['last_send']));
            return array('ok' => false, 'code' => 429, 'reason' => 'rate_limited', 'msg' => '发送太频繁，请 ' . max(1, $wait) . ' 秒后再试');
        }
        $windowStart = intval($state['window_start']);
        $count = intval($state['window_count']);
        if ($windowStart + $cfg['rate_window'] <= $now) {
            $windowStart = $now;
            $count = 0;
        }
        if ($count >= $cfg['rate_limit']) {
            return array('ok' => false, 'code' => 429, 'reason' => 'rate_limited', 'msg' => '本时段发送次数已达上限');
        }
        dm_db()->ExecuteNoneQuery("UPDATE sea_danmaku_send_state SET last_send=$now,window_start=$windowStart,window_count=" . ($count + 1) . ",update_time=$now WHERE actor_key='$actorKey'");
    } else {
        dm_db()->ExecuteNoneQuery("INSERT INTO sea_danmaku_send_state(actor_key,last_send,window_start,window_count,update_time) VALUES('$actorKey',$now,$now,1,$now)");
    }

    $status = 1;
    if ($cfg['audit_mode'] === 'review') {
        $status = 0;
    } elseif ($cfg['audit_mode'] === 'ai' && function_exists('deepseek_censor_text')) {
        $ai = deepseek_censor_text($text, '弹幕');
        if (!empty($ai['ok']) && !empty($ai['bad'])) {
            return array('ok' => false, 'code' => 400, 'reason' => 'ai_rejected', 'msg' => '弹幕内容未通过安全检测');
        }
        // AI 不可用、关闭或超时时按既定规则：本地禁止词通过后直接发布。
    }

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
    $sql = "INSERT INTO sea_danmaku_list(id,vid,source_no,episode_no,uid,type,text,color,size,videotime,ip,time,user,status,client_msg_id,source,audit_time,update_time) "
        . "VALUES('$safePool',$vid,$sourceNo,$episodeNo,$uid,'$safeMode','$safeText','$safeColor','$safeSize',$time,'$safeIp',$now,'$safeUser',$status,$clientSql,'$safeSource',$now,$now)";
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
        'result' => $status === 1 ? 'published' : 'pending',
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
    $vid = intval($input['vid'] ?? 0);
    $sourceNo = intval($input['source_no'] ?? $input['s'] ?? -1);
    $episodeNo = intval($input['episode_no'] ?? $input['e'] ?? -1);
    $from = max(0, floatval($input['from'] ?? 0));
    $to = max($from, floatval($input['to'] ?? ($from + $cfg['window_seconds'])));
    if ($to - $from > $cfg['window_seconds']) {
        $to = $from + $cfg['window_seconds'];
    }
    $limit = max(1, min(500, intval($input['limit'] ?? 500)));
    $cursor = max(0, intval($input['cursor'] ?? 0));
    if ($vid <= 0 || $sourceNo < 0 || $episodeNo < 0) {
        return array('items' => array(), 'has_more' => false, 'next_cursor' => 0, 'resync' => false);
    }
    $sql = "SELECT * FROM sea_danmaku_list WHERE vid=$vid AND source_no=$sourceNo AND episode_no=$episodeNo AND status=1 "
        . "AND videotime>=$from AND videotime<=$to AND cid>$cursor ORDER BY videotime ASC,cid ASC LIMIT " . ($limit + 1);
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
    $uid = intval($uid);
    if ($uid <= 0) {
        return array('ok' => false, 'code' => 2001, 'reason' => 'login_required', 'msg' => '请先登录后再举报');
    }
    $member = play_access_member($uid);
    if ($member['state'] !== 1) {
        return array('ok' => false, 'code' => 403, 'reason' => 'account_disabled', 'msg' => '账号已被禁用');
    }
    $mute = dm_is_muted($uid, $member['username']);
    if ($mute['muted']) {
        return array('ok' => false, 'code' => 403, 'reason' => 'muted', 'msg' => '禁言期间不能举报');
    }
    $cid = intval($input['cid'] ?? 0);
    $reason = dm_clean_text($input['reason'] ?? '');
    $detail = mb_substr(dm_clean_text($input['detail'] ?? ''), 0, 255, 'UTF-8');
    $cfg = dm_load_config();
    if ($cid <= 0 || !in_array($reason, $cfg['report_reasons'], true)) {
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
    dm_db()->ExecuteNoneQuery("INSERT INTO sea_danmaku_report(cid,id,uid,reporter_key,reason,detail,text,type,time,ip,status) VALUES($cid,'$pool',$uid,'$key','$safeReason','$safeDetail','$safeDetail','$safeReason','$now','$safeIp',0)");
    $count = intval(dm_db()->GetOne("SELECT COUNT(*) AS c FROM sea_danmaku_report WHERE cid=$cid")['c'] ?? 0);
    dm_db()->ExecuteNoneQuery("UPDATE sea_danmaku_list SET report_count=$count,update_time=$now WHERE cid=$cid");
    if ($cfg['report_auto_hide'] > 0 && $count >= $cfg['report_auto_hide'] && intval($danmaku['status']) === 1) {
        dm_db()->ExecuteNoneQuery("UPDATE sea_danmaku_list SET status=3,hidden_reason='达到举报阈值自动隐藏',update_time=$now WHERE cid=$cid");
        dm_add_event($cid, (string)$danmaku['id'], 'hide');
    }
    return array('ok' => true, 'report_count' => $count, 'msg' => '举报成功，感谢你的反馈');
}

function dm_preferences($uid, $input = null)
{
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
        'blocked_words' => $decode($row['blocked_words_json'] ?? '', array()),
        'blocked_users' => $decode($row['blocked_users_json'] ?? '', array()),
        'settings_revision' => intval($row['settings_revision'] ?? 0),
        'settings_update_time' => intval($row['settings_update_time'] ?? 0),
        'blocks_revision' => intval($row['blocks_revision'] ?? 0),
        'blocks_update_time' => intval($row['blocks_update_time'] ?? 0)
    );
    if ($input === null) {
        return array('ok' => true, 'preferences' => $current, 'server_time' => time());
    }
    $nowMs = intval(round(microtime(true) * 1000));
    $clientSettingsTime = max(0, intval($input['settings_update_time'] ?? 0));
    $clientBlocksTime = max(0, intval($input['blocks_update_time'] ?? 0));
    $settings = is_array($input['settings'] ?? null) ? $input['settings'] : array();
    $allowed = array('show', 'opacity', 'font_scale', 'area', 'speed', 'density');
    $newSettings = $current['settings'];
    foreach ($allowed as $key) {
        if (!array_key_exists($key, $settings)) {
            continue;
        }
        $value = $settings[$key];
        if (in_array($key, array('show'), true)) {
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
    $cleanList = function ($values, $maxLength) {
        $out = array();
        foreach ((array)$values as $value) {
            $value = mb_substr(dm_clean_text($value), 0, $maxLength, 'UTF-8');
            if ($value !== '') {
                $out[$value] = $value;
            }
            if (count($out) >= 200) {
                break;
            }
        }
        return array_values($out);
    };
    $words = $cleanList($input['blocked_words'] ?? array(), 30);
    $users = $cleanList($input['blocked_users'] ?? array(), 60);
    if ($clientBlocksTime > 0 && $clientBlocksTime < $current['blocks_update_time']) {
        $words = array_values(array_unique(array_merge($current['blocked_words'], $words)));
        $users = array_values(array_unique(array_merge($current['blocked_users'], $users)));
    } else {
        // 本次提交代表设备完整屏蔽列表；仍与云端取并集，避免另一台设备的屏蔽项被清除。
        $words = array_values(array_unique(array_merge($current['blocked_words'], $words)));
        $users = array_values(array_unique(array_merge($current['blocked_users'], $users)));
    }
    $blocksTime = $nowMs;
    $settingsJson = dm_escape(dm_json($newSettings));
    $wordsJson = dm_escape(dm_json($words));
    $usersJson = dm_escape(dm_json($users));
    $settingsRevision = $current['settings_revision'] + 1;
    $blocksRevision = $current['blocks_revision'] + 1;
    $now = time();
    if (is_array($row)) {
        $sql = "UPDATE sea_danmaku_preference SET settings_json='$settingsJson',blocked_words_json='$wordsJson',blocked_users_json='$usersJson',"
            . "settings_revision=$settingsRevision,settings_update_time=$settingsTime,blocks_revision=$blocksRevision,blocks_update_time=$blocksTime,updatetime=$now WHERE uid=$uid";
    } else {
        $sql = "INSERT INTO sea_danmaku_preference(uid,settings_json,blocked_words_json,blocked_users_json,settings_revision,settings_update_time,blocks_revision,blocks_update_time,updatetime) "
            . "VALUES($uid,'$settingsJson','$wordsJson','$usersJson',$settingsRevision,$settingsTime,$blocksRevision,$blocksTime,$now)";
    }
    dm_db()->ExecuteNoneQuery($sql);
    return dm_preferences($uid, null);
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

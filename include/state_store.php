<?php
/**
 * 统一临时状态存储层：Redis 优先、MySQL 兜底、异常 fail-open。
 *
 * 覆盖：接口防重放 nonce、评分/投票去重、登录失败锁定、通用窗口限频、
 * AI 日/分钟配额、AI 接口轮换游标、AI 合规票据一次性 nonce。
 */
if (!defined('sea_INC')) {
    define('sea_INC', __DIR__);
}
if (!defined('sea_ROOT')) {
    define('sea_ROOT', dirname(__DIR__));
}
if (!defined('sea_DATA')) {
    define('sea_DATA', sea_ROOT . '/data');
}

if (!function_exists('sea_state_table')) {
    function sea_state_table($name)
    {
        $prefix = isset($GLOBALS['cfg_dbprefix']) ? (string)$GLOBALS['cfg_dbprefix'] : '';
        if (!preg_match('/^[A-Za-z0-9_]+$/', $prefix)) {
            $prefix = 'sea_';
        }
        return '`' . $prefix . preg_replace('/[^a-z0-9_]/', '', strtolower((string)$name)) . '`';
    }
}

if (!function_exists('sea_state_db')) {
    function sea_state_db()
    {
        if (isset($GLOBALS['dsql']) && is_object($GLOBALS['dsql'])) {
            $link = isset($GLOBALS['dsql']->linkID) ? $GLOBALS['dsql']->linkID : null;
            if ($link instanceof mysqli) {
                return $link;
            }
        }
        static $own = null;
        static $tried = false;
        if ($tried) {
            return $own;
        }
        $tried = true;
        $host = isset($GLOBALS['cfg_dbhost']) ? (string)$GLOBALS['cfg_dbhost'] : '';
        $user = isset($GLOBALS['cfg_dbuser']) ? (string)$GLOBALS['cfg_dbuser'] : '';
        $pwd = isset($GLOBALS['cfg_dbpwd']) ? (string)$GLOBALS['cfg_dbpwd'] : '';
        $name = isset($GLOBALS['cfg_dbname']) ? (string)$GLOBALS['cfg_dbname'] : '';
        $port = isset($GLOBALS['cfg_dbport']) && intval($GLOBALS['cfg_dbport']) > 0 ? intval($GLOBALS['cfg_dbport']) : 3306;
        if ($host === '' || $name === '') {
            $cfgFile = sea_DATA . '/common.inc.php';
            if (is_file($cfgFile)) {
                $cfg_dbhost = $cfg_dbuser = $cfg_dbpwd = $cfg_dbname = $cfg_dbport = $cfg_db_language = '';
                include $cfgFile;
                $host = isset($cfg_dbhost) ? (string)$cfg_dbhost : '';
                $user = isset($cfg_dbuser) ? (string)$cfg_dbuser : '';
                $pwd = isset($cfg_dbpwd) ? (string)$cfg_dbpwd : '';
                $name = isset($cfg_dbname) ? (string)$cfg_dbname : '';
                $port = isset($cfg_dbport) && intval($cfg_dbport) > 0 ? intval($cfg_dbport) : 3306;
                if (!isset($GLOBALS['cfg_dbprefix']) && isset($cfg_dbprefix) && $cfg_dbprefix !== '') {
                    $GLOBALS['cfg_dbprefix'] = (string)$cfg_dbprefix;
                }
            }
        }
        if ($host === '' || $name === '') {
            return null;
        }
        if (function_exists('mysqli_report')) {
            @mysqli_report(MYSQLI_REPORT_OFF);
        }
        $link = @mysqli_connect($host, $user, $pwd, $name, $port);
        if (!$link) {
            return null;
        }
        $charset = isset($GLOBALS['cfg_db_language']) && $GLOBALS['cfg_db_language'] !== '' ? (string)$GLOBALS['cfg_db_language'] : 'utf8mb4';
        @mysqli_set_charset($link, $charset);
        $own = $link;
        return $own;
    }
}

if (!function_exists('sea_state_db_run')) {
    /**
     * 预处理执行 SQL，失败返回 null（调用方按 fail-open 处理）。
     *
     * @return array|null ['affected'=>int,'insert_id'=>int,'rows'=>array]
     */
    function sea_state_db_run($sql, $types = '', $params = array(), $wantRows = false)
    {
        $db = sea_state_db();
        if (!$db) {
            return null;
        }
        $stmt = @mysqli_prepare($db, $sql);
        if (!$stmt) {
            return null;
        }
        if ($types !== '' && $params) {
            $args = array($stmt, (string)$types);
            foreach ($params as $k => $v) {
                $args[] = &$params[$k];
            }
            if (!@call_user_func_array('mysqli_stmt_bind_param', $args)) {
                @mysqli_stmt_close($stmt);
                return null;
            }
        }
        if (!@mysqli_stmt_execute($stmt)) {
            @mysqli_stmt_close($stmt);
            return null;
        }
        $result = array(
            'affected' => intval(@mysqli_stmt_affected_rows($stmt)),
            'insert_id' => intval(@mysqli_stmt_insert_id($stmt)),
            'rows' => array()
        );
        if ($wantRows && function_exists('mysqli_stmt_get_result')) {
            $res = @mysqli_stmt_get_result($stmt);
            if ($res) {
                while ($row = @mysqli_fetch_assoc($res)) {
                    $result['rows'][] = $row;
                }
                @mysqli_free_result($res);
            }
        }
        @mysqli_stmt_close($stmt);
        return $result;
    }
}

if (!function_exists('sea_state_redis')) {
    function sea_state_redis()
    {
        if (!function_exists('sea_redis_client')) {
            return null;
        }
        if (function_exists('sea_redis_state')) {
            $state = &sea_redis_state();
            if (!empty($state['failed'])) {
                return null;
            }
        }
        $client = sea_redis_client();
        return $client ? $client : null;
    }
}

if (!function_exists('sea_state_redis_failed')) {
    function sea_state_redis_failed()
    {
        if (!function_exists('sea_redis_state')) {
            return true;
        }
        $state = &sea_redis_state();
        return !empty($state['failed']);
    }
}

if (!function_exists('sea_state_redis_key')) {
    function sea_state_redis_key($suffix)
    {
        $prefix = function_exists('redis_cache_prefix') ? redis_cache_prefix() : 'seacms:';
        if ($prefix === '') {
            $prefix = 'seacms:';
        }
        return $prefix . 'state:' . $suffix;
    }
}

if (!function_exists('sea_state_gc')) {
    function sea_state_gc($table, $column = 'expire_at', $before = null)
    {
        if (mt_rand(1, 100) !== 1) {
            return;
        }
        if (!preg_match('/^[a-z_]+$/', (string)$column)) {
            $column = 'expire_at';
        }
        $before = $before === null ? time() : intval($before);
        $t = sea_state_table($table);
        sea_state_db_run("DELETE FROM {$t} WHERE `{$column}` < ? LIMIT 500", 'i', array($before));
    }
}

if (!function_exists('sea_state_window_hit')) {
    /**
     * 固定窗口计数（窗口从该 bucket 首次命中起算）。返回 true 放行并计数。
     * 存储不可用时 fail-open 放行。
     */
    function sea_state_window_hit($bucket, $limit = 1, $window = 60, &$remain = null)
    {
        $limit = max(1, intval($limit));
        $window = max(1, intval($window));
        $now = time();
        $hash = hash('sha256', (string)$bucket);
        $remain = 0;

        if (sea_state_redis()) {
            $rkey = sea_state_redis_key('hit:' . $hash);
            $n = sea_redis_incr($rkey);
            if ($n !== false && !sea_state_redis_failed()) {
                if (intval($n) === 1) {
                    sea_redis_expire($rkey, $window);
                }
                if (intval($n) > $limit) {
                    $ttl = sea_redis_ttl($rkey);
                    $remain = intval($ttl) > 0 ? intval($ttl) : $window;
                    return false;
                }
                return true;
            }
        }

        $table = sea_state_table('rate_hit');
        $sql = "INSERT INTO {$table} (`bucket_hash`,`hit_count`,`window_start`,`expire_at`,`updated_at`) VALUES (?,1,?,?,?)"
            . " ON DUPLICATE KEY UPDATE"
            . " `hit_count`=LAST_INSERT_ID(IF(`expire_at`<=?,1,`hit_count`+1)),"
            . " `window_start`=IF(`expire_at`<=?,?,`window_start`),"
            . " `expire_at`=IF(`expire_at`<=?,?,`expire_at`),"
            . " `updated_at`=?";
        $expire = $now + $window;
        $res = sea_state_db_run($sql, 'siiiiiiiii', array($hash, $now, $expire, $now, $now, $now, $now, $now, $expire, $now));
        if ($res === null) {
            return true;
        }
        $count = $res['insert_id'] > 0 ? $res['insert_id'] : 1;
        if ($count <= $limit) {
            return true;
        }
        $remain = $window;
        $row = sea_state_db_run("SELECT `expire_at` FROM {$table} WHERE `bucket_hash`=? LIMIT 1", 's', array($hash), true);
        if ($row && !empty($row['rows'][0]['expire_at'])) {
            $remain = max(1, intval($row['rows'][0]['expire_at']) - $now);
        }
        sea_state_gc('rate_hit');
        return false;
    }
}

if (!function_exists('sea_state_window_multi_hit')) {
    /**
     * 多窗口原子命中：所有 bucket 均未超限时一次性全部计数，任一超限则全部不计数。
     *
     * $items: array of array('bucket'=>string,'limit'=>int,'window'=>int)
     * $remain: 返回被拒绝 bucket 的剩余等待秒数
     * $deniedIndex: 返回被拒绝 bucket 在 $items 中的下标
     */
    function sea_state_window_multi_hit($items, &$remain = null, &$deniedIndex = null)
    {
        $remain = 0;
        $deniedIndex = null;
        $norm = array();
        foreach ((array)$items as $idx => $it) {
            if (!is_array($it) || !isset($it['bucket'])) {
                continue;
            }
            $norm[] = array(
                'index' => $idx,
                'bucket' => (string)$it['bucket'],
                'limit' => max(1, intval(isset($it['limit']) ? $it['limit'] : 1)),
                'window' => max(1, intval(isset($it['window']) ? $it['window'] : 60))
            );
        }
        if (empty($norm)) {
            return true;
        }
        if (count($norm) === 1) {
            $one = $norm[0];
            $ok = sea_state_window_hit($one['bucket'], $one['limit'], $one['window'], $remain);
            if (!$ok) {
                $deniedIndex = $one['index'];
            }
            return $ok;
        }

        $now = time();
        foreach ($norm as $k => $it) {
            $norm[$k]['hash'] = hash('sha256', $it['bucket']);
            $norm[$k]['expire'] = $now + $it['window'];
        }

        if (sea_state_redis()) {
            $redis = sea_state_redis();
            $keys = array();
            $args = array();
            foreach ($norm as $it) {
                $keys[] = sea_state_redis_key('hit:' . $it['hash']);
                $args[] = $it['limit'];
                $args[] = $it['window'];
            }
            $lua = "local ok = 1\n"
                . "local denyRemain = 0\n"
                . "local denyIndex = 0\n"
                . "for i = 1, #KEYS do\n"
                . "  local limit = tonumber(ARGV[(i - 1) * 2 + 1])\n"
                . "  local window = tonumber(ARGV[(i - 1) * 2 + 2])\n"
                . "  local cur = tonumber(redis.call('GET', KEYS[i]) or '0')\n"
                . "  local ttl = tonumber(redis.call('TTL', KEYS[i]))\n"
                . "  if ttl < 0 then cur = 0 end\n"
                . "  if cur >= limit then ok = 0; denyRemain = (ttl > 0) and ttl or window; denyIndex = i; break end\n"
                . "end\n"
                . "if ok == 1 then\n"
                . "  for i = 1, #KEYS do\n"
                . "    local window = tonumber(ARGV[(i - 1) * 2 + 2])\n"
                . "    local n = redis.call('INCR', KEYS[i])\n"
                . "    if n == 1 or tonumber(redis.call('TTL', KEYS[i])) < 0 then redis.call('EXPIRE', KEYS[i], window) end\n"
                . "  end\n"
                . "end\n"
                . "return {ok, denyRemain, denyIndex}";
            try {
                $res = @$redis->eval($lua, array_merge($keys, $args), count($keys));
                if (is_array($res) && isset($res[0])) {
                    if (intval($res[0]) === 1) {
                        return true;
                    }
                    $remain = max(0, intval(isset($res[1]) ? $res[1] : 0));
                    $pos = max(1, intval(isset($res[2]) ? $res[2] : 1)) - 1;
                    $deniedIndex = isset($norm[$pos]['index']) ? $norm[$pos]['index'] : $norm[0]['index'];
                    return false;
                }
            } catch (Throwable $e) {
                if (function_exists('sea_redis_mark_failed')) {
                    sea_redis_mark_failed($e->getMessage());
                }
            }
            if (function_exists('sea_redis_mark_failed')) {
                sea_redis_mark_failed('eval failed');
            }
        }

        $table = sea_state_table('rate_hit');
        $seed = "INSERT IGNORE INTO {$table} (`bucket_hash`,`hit_count`,`window_start`,`expire_at`,`updated_at`) VALUES (?,0,0,0,?)";
        foreach ($norm as $it) {
            sea_state_db_run($seed, 'si', array($it['hash'], $now));
        }
        $placeholders = implode(',', array_fill(0, count($norm), '?'));
        $hashes = array();
        foreach ($norm as $it) {
            $hashes[] = $it['hash'];
        }
        $selectSql = "SELECT `bucket_hash`,`hit_count`,`expire_at` FROM {$table} WHERE `bucket_hash` IN ({$placeholders}) FOR UPDATE";
        $types = str_repeat('s', count($norm));

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $db = sea_state_db();
            if (!$db || !@mysqli_begin_transaction($db)) {
                return true;
            }
            $res = sea_state_db_run($selectSql, $types, $hashes, true);
            if ($res === null) {
                @mysqli_rollback($db);
                usleep(mt_rand(2000, 8000));
                continue;
            }
            $rows = array();
            foreach ($res['rows'] as $row) {
                $rows[$row['bucket_hash']] = $row;
            }
            $allowed = true;
            $updates = array();
            foreach ($norm as $it) {
                $row = isset($rows[$it['hash']]) ? $rows[$it['hash']] : null;
                $expireAt = $row ? intval($row['expire_at']) : 0;
                $expired = ($expireAt <= $now);
                $count = $expired ? 0 : intval($row['hit_count']);
                if ($count >= $it['limit']) {
                    $allowed = false;
                    $remain = $expired ? $it['window'] : max(1, $expireAt - $now);
                    $deniedIndex = $it['index'];
                    break;
                }
                $updates[] = array('it' => $it, 'expired' => $expired);
            }
            $ok = true;
            if ($allowed) {
                foreach ($updates as $u) {
                    $it = $u['it'];
                    if ($u['expired']) {
                        $sql = "UPDATE {$table} SET `hit_count`=1, `window_start`=?, `expire_at`=?, `updated_at`=? WHERE `bucket_hash`=?";
                        $r = sea_state_db_run($sql, 'iiis', array($now, $it['expire'], $now, $it['hash']));
                    } else {
                        $sql = "UPDATE {$table} SET `hit_count`=`hit_count`+1, `updated_at`=? WHERE `bucket_hash`=?";
                        $r = sea_state_db_run($sql, 'is', array($now, $it['hash']));
                    }
                    if ($r === null) {
                        $ok = false;
                        break;
                    }
                }
            }
            if (!$ok) {
                @mysqli_rollback($db);
                usleep(mt_rand(2000, 8000));
                continue;
            }
            if (!@mysqli_commit($db)) {
                @mysqli_rollback($db);
                usleep(mt_rand(2000, 8000));
                continue;
            }
            if ($allowed) {
                sea_state_gc('rate_hit');
            }
            return $allowed;
        }
        return true;
    }
}

if (!function_exists('sea_state_score_claim')) {
    /**
     * 评分/投票去重占位：同一 kind+目标+用户/IP 在 TTL 内只允许一次。
     */
    function sea_state_score_claim($kind, $targetId, $actorKey, $ttl = 86400)
    {
        $kind = substr(preg_replace('/[^a-z0-9_]/', '', strtolower((string)$kind)), 0, 20);
        $targetId = max(0, intval($targetId));
        $ttl = max(1, intval($ttl));
        $actorHash = hash('sha256', (string)$actorKey);
        $now = time();

        if (sea_state_redis()) {
            $rkey = sea_state_redis_key('dedup:' . $kind . ':' . $targetId . ':' . $actorHash);
            $set = sea_redis_set_nx($rkey, '1', $ttl);
            if (!sea_state_redis_failed()) {
                return (bool)$set;
            }
        }

        $table = sea_state_table('score_dedup');
        $expire = $now + $ttl;
        $sql = "INSERT INTO {$table} (`kind`,`target_id`,`actor_hash`,`expire_at`) VALUES (?,?,?,?)"
            . " ON DUPLICATE KEY UPDATE `expire_at`=IF(`expire_at`<=?,?,`expire_at`)";
        $res = sea_state_db_run($sql, 'sisiii', array($kind, $targetId, $actorHash, $expire, $now, $expire));
        if ($res === null) {
            return true;
        }
        sea_state_gc('score_dedup');
        return $res['affected'] > 0;
    }
}

if (!function_exists('sea_state_api_nonce_claim')) {
    /**
     * 接口写请求防重放 nonce 占位，TTL 内重复返回 false。
     */
    function sea_state_api_nonce_claim($nonce, $ttl = 300)
    {
        $ttl = max(1, intval($ttl));
        $now = time();
        $hash = hash('sha256', (string)$nonce);

        if (sea_state_redis()) {
            $rkey = sea_state_redis_key('nonce:api:' . $hash);
            $set = sea_redis_set_nx($rkey, '1', $ttl);
            if (!sea_state_redis_failed()) {
                return (bool)$set;
            }
        }

        $table = sea_state_table('api_nonce');
        $expire = $now + $ttl;
        $sql = "INSERT INTO {$table} (`nonce_hash`,`expire_at`) VALUES (?,?)"
            . " ON DUPLICATE KEY UPDATE `expire_at`=IF(`expire_at`<=?,?,`expire_at`)";
        $res = sea_state_db_run($sql, 'siii', array($hash, $expire, $now, $expire));
        if ($res === null) {
            return true;
        }
        sea_state_gc('api_nonce');
        return $res['affected'] > 0;
    }
}

if (!function_exists('sea_state_censor_nonce_claim')) {
    /**
     * AI 合规放行票据一次性 nonce 占位，同一 nonce 在 TTL 内只能使用一次。
     */
    function sea_state_censor_nonce_claim($nonce, $ttl = 120)
    {
        $nonce = strtolower((string)$nonce);
        if (!preg_match('/^[a-f0-9]{16,64}$/', $nonce)) {
            return false;
        }
        $ttl = max(1, intval($ttl));
        $now = time();

        if (sea_state_redis()) {
            $rkey = sea_state_redis_key('nonce:censor:' . $nonce);
            $set = sea_redis_set_nx($rkey, '1', $ttl);
            if (!sea_state_redis_failed()) {
                return (bool)$set;
            }
        }

        $table = sea_state_table('ai_censor_nonce');
        $expire = $now + $ttl;
        $sql = "INSERT INTO {$table} (`nonce`,`expire_at`) VALUES (?,?)"
            . " ON DUPLICATE KEY UPDATE `expire_at`=IF(`expire_at`<=?,?,`expire_at`)";
        $res = sea_state_db_run($sql, 'siii', array($nonce, $expire, $now, $expire));
        if ($res === null) {
            return true;
        }
        sea_state_gc('ai_censor_nonce');
        return $res['affected'] > 0;
    }
}

if (!function_exists('sea_state_fail_key_hash')) {
    function sea_state_fail_key_hash($scope, $key)
    {
        return hash('sha256', (string)$scope . '|' . (string)$key);
    }
}

if (!function_exists('sea_state_login_fail_locked')) {
    function sea_state_login_fail_locked($key, $max = 5, $window = 900, $scope = 'member')
    {
        $max = max(1, intval($max));
        $window = max(1, intval($window));
        $hash = sea_state_fail_key_hash($scope, $key);
        $now = time();

        if (sea_state_redis()) {
            $rkey = sea_state_redis_key('loginfail:' . $hash);
            $val = sea_redis_get($rkey);
            if ($val !== false && !sea_state_redis_failed()) {
                return intval($val) >= $max;
            }
        }

        $table = sea_state_table('login_fail');
        $res = sea_state_db_run("SELECT `fail_count`,`expire_at` FROM {$table} WHERE `key_hash`=? LIMIT 1", 's', array($hash), true);
        if ($res === null || empty($res['rows'])) {
            return false;
        }
        $row = $res['rows'][0];
        return intval($row['expire_at']) > $now && intval($row['fail_count']) >= $max;
    }
}

if (!function_exists('sea_state_login_fail_add')) {
    function sea_state_login_fail_add($key, $window = 900, $scope = 'member')
    {
        $window = max(1, intval($window));
        $now = time();
        $expire = $now + $window;
        $hash = sea_state_fail_key_hash($scope, $key);
        $scope = substr(preg_replace('/[^a-z]/', '', strtolower((string)$scope)), 0, 16);
        if ($scope === '') {
            $scope = 'member';
        }

        if (sea_state_redis()) {
            $rkey = sea_state_redis_key('loginfail:' . $hash);
            $n = sea_redis_incr($rkey);
            if ($n !== false && !sea_state_redis_failed()) {
                sea_redis_expire($rkey, $window);
            }
        }

        $table = sea_state_table('login_fail');
        $sql = "INSERT INTO {$table} (`key_hash`,`scope`,`fail_count`,`expire_at`,`updated_at`) VALUES (?,?,1,?,?)"
            . " ON DUPLICATE KEY UPDATE"
            . " `fail_count`=IF(`expire_at`<=?,1,`fail_count`+1),"
            . " `expire_at`=IF(`expire_at`<=?,?,`expire_at`),"
            . " `updated_at`=?";
        $res = sea_state_db_run($sql, 'ssiiiiii', array($hash, $scope, $expire, $now, $now, $now, $expire, $now));
        if ($res !== null) {
            sea_state_gc('login_fail');
        }
        return $res !== null;
    }
}

if (!function_exists('sea_state_login_fail_clear')) {
    function sea_state_login_fail_clear($key, $scope = 'member')
    {
        $hash = sea_state_fail_key_hash($scope, $key);
        if (sea_state_redis()) {
            sea_redis_delete(sea_state_redis_key('loginfail:' . $hash));
        }
        $table = sea_state_table('login_fail');
        sea_state_db_run("DELETE FROM {$table} WHERE `key_hash`=?", 's', array($hash));
        return true;
    }
}

if (!function_exists('sea_state_ai_quota_consume')) {
    /**
     * AI 调用配额检查并计数（数据库事务原子更新）。0 表示不限额但仍计数。
     * 存储异常时 fail-open 放行。
     */
    function sea_state_ai_quota_consume($dailyLimit, $minuteLimit)
    {
        $dailyLimit = max(0, intval($dailyLimit));
        $minuteLimit = max(0, intval($minuteLimit));
        $db = sea_state_db();
        if (!$db) {
            return true;
        }
        $table = sea_state_table('ai_usage');
        $now = time();
        $dayKey = date('Y-m-d');
        $minuteKey = date('Y-m-d H:i');

        // 先在事务外补齐周期行，避免并发 INSERT IGNORE 的共享锁升级为死锁
        $seed = "INSERT IGNORE INTO {$table} (`usage_type`,`period_key`,`usage_count`,`updated_at`) VALUES (?,?,0,?)";
        sea_state_db_run($seed, 'ssi', array('day', $dayKey, $now));
        sea_state_db_run($seed, 'ssi', array('minute', $minuteKey, $now));

        for ($attempt = 0; $attempt < 3; $attempt++) {
            if (!@mysqli_begin_transaction($db)) {
                return true;
            }
            $res = sea_state_db_run(
                "SELECT `usage_type`,`usage_count` FROM {$table} WHERE (`usage_type`='day' AND `period_key`=?) OR (`usage_type`='minute' AND `period_key`=?) FOR UPDATE",
                'ss',
                array($dayKey, $minuteKey),
                true
            );
            if ($res === null) {
                @mysqli_rollback($db);
                usleep(mt_rand(2000, 8000));
                continue;
            }
            $dayCount = 0;
            $minuteCount = 0;
            foreach ($res['rows'] as $row) {
                if ($row['usage_type'] === 'day') {
                    $dayCount = intval($row['usage_count']);
                } elseif ($row['usage_type'] === 'minute') {
                    $minuteCount = intval($row['usage_count']);
                }
            }
            $allowed = !(
                ($dailyLimit > 0 && $dayCount >= $dailyLimit) ||
                ($minuteLimit > 0 && $minuteCount >= $minuteLimit)
            );
            if ($allowed) {
                $u = "UPDATE {$table} SET `usage_count`=`usage_count`+1, `updated_at`=? WHERE `usage_type`=? AND `period_key`=?";
                $u1 = sea_state_db_run($u, 'iss', array($now, 'day', $dayKey));
                $u2 = sea_state_db_run($u, 'iss', array($now, 'minute', $minuteKey));
                if ($u1 === null || $u2 === null) {
                    @mysqli_rollback($db);
                    usleep(mt_rand(2000, 8000));
                    continue;
                }
            }
            if (!@mysqli_commit($db)) {
                @mysqli_rollback($db);
                usleep(mt_rand(2000, 8000));
                continue;
            }
            if ($allowed) {
                sea_state_gc('ai_usage', 'updated_at', $now - 7 * 86400);
            }
            return $allowed;
        }
        return true;
    }
}

if (!function_exists('sea_state_ai_usage_get')) {
    function sea_state_ai_usage_get()
    {
        $out = array('day' => 0, 'minute' => 0);
        $table = sea_state_table('ai_usage');
        $res = sea_state_db_run(
            "SELECT `usage_type`,`usage_count` FROM {$table} WHERE (`usage_type`='day' AND `period_key`=?) OR (`usage_type`='minute' AND `period_key`=?)",
            'ss',
            array(date('Y-m-d'), date('Y-m-d H:i')),
            true
        );
        if ($res === null) {
            return $out;
        }
        foreach ($res['rows'] as $row) {
            if ($row['usage_type'] === 'day') {
                $out['day'] = intval($row['usage_count']);
            } elseif ($row['usage_type'] === 'minute') {
                $out['minute'] = intval($row['usage_count']);
            }
        }
        return $out;
    }
}

if (!function_exists('sea_state_ai_rotate_next')) {
    /**
     * AI 多接口轮询游标：返回本次使用的下标并推进到下一个。
     */
    function sea_state_ai_rotate_next($count)
    {
        $count = intval($count);
        if ($count <= 1) {
            return 0;
        }
        if (sea_state_redis()) {
            $n = sea_redis_incr(sea_state_redis_key('ai:rotate'));
            if ($n !== false && !sea_state_redis_failed()) {
                return (intval($n) - 1) % $count;
            }
        }
        $db = sea_state_db();
        if ($db) {
            $table = sea_state_table('ai_rotate');
            $now = time();
            sea_state_db_run("INSERT IGNORE INTO {$table} (`scope`,`next_index`,`updated_at`) VALUES ('default',0,?)", 'i', array($now));
            if (@mysqli_begin_transaction($db)) {
                $res = sea_state_db_run("SELECT `next_index` FROM {$table} WHERE `scope`='default' FOR UPDATE", '', array(), true);
                if ($res !== null && !empty($res['rows'])) {
                    $cur = intval($res['rows'][0]['next_index']);
                    $idx = $cur % $count;
                    $next = ($idx + 1) % $count;
                    $upd = sea_state_db_run("UPDATE {$table} SET `next_index`=?, `updated_at`=? WHERE `scope`='default'", 'ii', array($next, $now));
                    if ($upd !== null) {
                        @mysqli_commit($db);
                        return $idx;
                    }
                }
                @mysqli_rollback($db);
            }
        }
        return mt_rand(0, $count - 1);
    }
}

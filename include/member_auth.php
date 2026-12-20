<?php
/**
 * 前台会员长期设备登录。
 * Cookie 仅保存 selector 与随机校验器；数据库只保存校验器的 SHA-256 哈希。
 * 令牌不设过期时间，只有主动退出、账号禁用或删除等情况才会失效。
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}

if (!defined('SEA_MEMBER_REMEMBER_COOKIE')) {
    define('SEA_MEMBER_REMEMBER_COOKIE', 'sea_member_remember');
}
if (!defined('SEA_MEMBER_LOGOUT_PENDING_COOKIE')) {
    define('SEA_MEMBER_LOGOUT_PENDING_COOKIE', 'sea_member_logout_pending');
}

if (!function_exists('sea_member_auth_table')) {
    function sea_member_auth_table()
    {
        global $cfg_dbprefix;
        $prefix = preg_match('/^[a-zA-Z0-9_]+$/', (string)$cfg_dbprefix) ? $cfg_dbprefix : 'sea_';
        return '`' . $prefix . 'member_auth_token`';
    }
}

if (!function_exists('sea_member_auth_cookie_options')) {
    function sea_member_auth_cookie_options($expires)
    {
        return array(
            'expires' => (int)$expires,
            'path' => '/',
            'domain' => '',
            'secure' => sea_member_session_is_https(),
            'httponly' => true,
            'samesite' => 'Lax'
        );
    }
}

if (!function_exists('sea_member_auth_clear_cookie')) {
    function sea_member_auth_clear_cookie()
    {
        if (!headers_sent()) {
            $options = sea_member_auth_cookie_options(time() - 3600);
            if (PHP_VERSION_ID >= 70300) {
                @setcookie(SEA_MEMBER_REMEMBER_COOKIE, '', $options);
            } else {
                @setcookie(
                    SEA_MEMBER_REMEMBER_COOKIE,
                    '',
                    $options['expires'],
                    $options['path'],
                    $options['domain'],
                    $options['secure'],
                    true
                );
            }
        }
        unset($_COOKIE[SEA_MEMBER_REMEMBER_COOKIE]);
    }
}

if (!function_exists('sea_member_auth_clear_logout_pending')) {
    function sea_member_auth_clear_logout_pending()
    {
        if (!headers_sent()) {
            $options = sea_member_auth_cookie_options(time() - 3600);
            if (PHP_VERSION_ID >= 70300) {
                @setcookie(SEA_MEMBER_LOGOUT_PENDING_COOKIE, '', $options);
            } else {
                @setcookie(
                    SEA_MEMBER_LOGOUT_PENDING_COOKIE,
                    '',
                    $options['expires'],
                    $options['path'],
                    $options['domain'],
                    $options['secure'],
                    true
                );
            }
        }
        unset($_COOKIE[SEA_MEMBER_LOGOUT_PENDING_COOKIE]);
    }
}

if (!function_exists('sea_member_auth_set_cookie')) {
    function sea_member_auth_set_cookie($value, $expires)
    {
        if (headers_sent()) {
            return false;
        }
        $options = sea_member_auth_cookie_options($expires);
        if (PHP_VERSION_ID >= 70300) {
            $ok = @setcookie(SEA_MEMBER_REMEMBER_COOKIE, $value, $options);
        } else {
            $ok = @setcookie(
                SEA_MEMBER_REMEMBER_COOKIE,
                $value,
                $options['expires'],
                $options['path'],
                $options['domain'],
                $options['secure'],
                true
            );
        }
        if ($ok) {
            $_COOKIE[SEA_MEMBER_REMEMBER_COOKIE] = $value;
        }
        return $ok;
    }
}

if (!function_exists('sea_member_auth_device_name')) {
    function sea_member_auth_device_name()
    {
        $client = isset($_SERVER['HTTP_X_APP_CLIENT']) ? strtolower(trim((string)$_SERVER['HTTP_X_APP_CLIENT'])) : '';
        if ($client === 'tv/1.0') {
            return 'TV 端';
        }
        if ($client === 'h5/1.0') {
            return '手机端';
        }
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string)$_SERVER['HTTP_USER_AGENT'] : '';
        if (preg_match('/Android|iPhone|iPad|iPod|Mobile/i', $ua)) {
            return '手机浏览器';
        }
        return '网页端';
    }
}

if (!function_exists('sea_member_auth_issue')) {
    function sea_member_auth_issue($uid, $deviceName = '')
    {
        global $dsql;
        $uid = (int)$uid;
        if ($uid <= 0) {
            return false;
        }

        $selector = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));
        $hash = hash('sha256', $validator);
        $now = time();
        if ($deviceName === '') {
            $deviceName = sea_member_auth_device_name();
        }
        $deviceName = mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', (string)$deviceName), 0, 120);

        $sql = 'INSERT INTO ' . sea_member_auth_table()
            . ' (`uid`,`selector`,`token_hash`,`device_name`,`created_at`,`last_used_at`,`revoked_at`)'
            . ' VALUES (?,?,?,?,?,?,NULL)';
        $stmt = mysqli_prepare($dsql->linkID, $sql);
        if (!$stmt) {
            return false;
        }
        mysqli_stmt_bind_param($stmt, 'isssii', $uid, $selector, $hash, $deviceName, $now, $now);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        if (!$ok) {
            return false;
        }

        sea_member_auth_set_cookie($selector . '.' . $validator, $now + SEA_MEMBER_SESSION_LIFETIME);
        return true;
    }
}

if (!function_exists('sea_member_auth_expected_hash')) {
    function sea_member_auth_expected_hash()
    {
        global $cfg_dbpwd, $cfg_dbname, $cfg_dbuser;
        return md5((string)$cfg_dbpwd . (string)$cfg_dbname . (string)$cfg_dbuser . 'front');
    }
}

if (!function_exists('sea_member_session_uid')) {
    function sea_member_session_uid()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return 0;
        }
        $uid = (int)($_SESSION['sea_user_id'] ?? 0);
        if ($uid <= 0) {
            return 0;
        }
        $expected = sea_member_auth_expected_hash();
        $actual = (string)($_SESSION['hashstr'] ?? '');
        if ($actual === '' || !hash_equals($expected, $actual)) {
            return 0;
        }
        return $uid;
    }
}

if (!function_exists('sea_member_auth_restore')) {
    function sea_member_auth_restore()
    {
        global $dsql;
        if (empty($_COOKIE[SEA_MEMBER_REMEMBER_COOKIE]) || !is_string($_COOKIE[SEA_MEMBER_REMEMBER_COOKIE])) {
            return 0;
        }
        $raw = $_COOKIE[SEA_MEMBER_REMEMBER_COOKIE];
        if (!preg_match('/^([a-f0-9]{24})\.([a-f0-9]{64})$/', $raw, $matches)) {
            sea_member_auth_clear_cookie();
            return 0;
        }
        $selector = $matches[1];
        $validator = $matches[2];
        $sql = 'SELECT t.`id` AS token_id,t.`uid`,t.`token_hash`,t.`last_used_at`,'
            . 'm.`username`,m.`gid`,m.`state`,m.`vipendtime`'
            . ' FROM ' . sea_member_auth_table() . ' t'
            . ' INNER JOIN `' . (preg_match('/^[a-zA-Z0-9_]+$/', (string)$GLOBALS['cfg_dbprefix']) ? $GLOBALS['cfg_dbprefix'] : 'sea_') . 'member` m ON m.`id`=t.`uid`'
            . ' WHERE t.`selector`=? AND t.`revoked_at` IS NULL LIMIT 1';
        $stmt = mysqli_prepare($dsql->linkID, $sql);
        if (!$stmt) {
            return 0;
        }
        mysqli_stmt_bind_param($stmt, 's', $selector);
        if (!mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            return 0;
        }
        $result = mysqli_stmt_get_result($stmt);
        $row = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);

        if (!is_array($row) || !hash_equals((string)($row['token_hash'] ?? ''), hash('sha256', $validator))) {
            sea_member_auth_clear_cookie();
            return 0;
        }
        if ((int)$row['state'] !== 1) {
            // 被禁用账号的设备令牌立即作废；不影响该浏览器随后登录其他账号。
            $tokenId = (int)$row['token_id'];
            $now = time();
            $disable = 'UPDATE ' . sea_member_auth_table() . ' SET `revoked_at`=? WHERE `id`=? AND `revoked_at` IS NULL LIMIT 1';
            $stmt = mysqli_prepare($dsql->linkID, $disable);
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'ii', $now, $tokenId);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
            sea_member_auth_clear_cookie();
            return 0;
        }

        $uid = (int)$row['uid'];
        if ($uid <= 0) {
            sea_member_auth_clear_cookie();
            return 0;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_regenerate_id(true);
        }
        $_SESSION['sea_user_id'] = $uid;
        $_SESSION['sea_user_name'] = (string)$row['username'];
        $gid = (int)$row['gid'];
        $vipEnd = (int)$row['vipendtime'];
        if ($gid !== 2 && $vipEnd < time()) {
            $gid = 2;
            $dsql->ExecuteNoneQuery('UPDATE `sea_member` SET `gid`=2 WHERE `id`=' . $uid);
        }
        $_SESSION['sea_user_group'] = $gid > 0 ? $gid : 2;
        $_SESSION['hashstr'] = sea_member_auth_expected_hash();
        sea_member_session_persist_cookie();

        $now = time();
        if ($now - (int)$row['last_used_at'] > 86400) {
            $tokenId = (int)$row['token_id'];
            $update = 'UPDATE ' . sea_member_auth_table() . ' SET `last_used_at`=? WHERE `id`=? LIMIT 1';
            $stmt = mysqli_prepare($dsql->linkID, $update);
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'ii', $now, $tokenId);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
            sea_member_auth_set_cookie($raw, $now + SEA_MEMBER_SESSION_LIFETIME);
        }
        return $uid;
    }
}

if (!function_exists('sea_member_auth_revoke')) {
    function sea_member_auth_revoke($clearCookie = true)
    {
        global $dsql;
        $raw = isset($_COOKIE[SEA_MEMBER_REMEMBER_COOKIE]) && is_string($_COOKIE[SEA_MEMBER_REMEMBER_COOKIE])
            ? $_COOKIE[SEA_MEMBER_REMEMBER_COOKIE]
            : '';
        if (preg_match('/^([a-f0-9]{24})\.([a-f0-9]{64})$/', $raw, $matches)) {
            $selector = $matches[1];
            $now = time();
            $sql = 'UPDATE ' . sea_member_auth_table()
                . ' SET `revoked_at`=? WHERE `selector`=? AND `revoked_at` IS NULL LIMIT 1';
            $stmt = mysqli_prepare($dsql->linkID, $sql);
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'is', $now, $selector);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
        }
        if ($clearCookie) {
            sea_member_auth_clear_cookie();
        } else {
            unset($_COOKIE[SEA_MEMBER_REMEMBER_COOKIE]);
        }
    }
}

if (!function_exists('sea_member_auth_bootstrap')) {
    function sea_member_auth_bootstrap()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return 0;
        }

        if (!empty($_COOKIE[SEA_MEMBER_LOGOUT_PENDING_COOKIE])) {
            sea_member_auth_revoke();
            sea_member_auth_clear_logout_pending();
            sea_member_session_reset();
            return 0;
        }

        $uid = sea_member_session_uid();
        if ($uid <= 0) {
            unset($_SESSION['sea_user_id'], $_SESSION['sea_user_name'], $_SESSION['sea_user_group'], $_SESSION['hashstr']);
            $uid = sea_member_auth_restore();
        } elseif (empty($_COOKIE[SEA_MEMBER_REMEMBER_COOKIE])) {
            // 已登录的老设备无需重新登录，首次经过公共入口时自动补领长期凭据。
            sea_member_auth_issue($uid);
            sea_member_session_persist_cookie();
        } else {
            // 活跃设备每天顺延一次 Cookie，避免浏览器对超长有效期的上限导致掉线。
            $now = time();
            $refreshedAt = (int)($_SESSION['sea_remember_cookie_at'] ?? 0);
            if ($now - $refreshedAt > 86400) {
                sea_member_auth_set_cookie((string)$_COOKIE[SEA_MEMBER_REMEMBER_COOKIE], $now + SEA_MEMBER_SESSION_LIFETIME);
                $_SESSION['sea_remember_cookie_at'] = $now;
            }
        }
        return $uid;
    }
}

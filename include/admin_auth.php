<?php
/**
 * 后台管理员长期设备登录。
 * Cookie 仅保存 selector 与随机校验器；数据库只保存校验器的 SHA-256 哈希。
 * 令牌不设过期时间，只有主动退出、账号禁用、删除或重置密码等情况才会失效。
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}
require_once __DIR__ . '/session_runtime.php';

if (!defined('SEA_ADMIN_REMEMBER_COOKIE')) {
    define('SEA_ADMIN_REMEMBER_COOKIE', 'sea_admin_remember');
}

if (!function_exists('sea_admin_auth_prefix')) {
    function sea_admin_auth_prefix()
    {
        global $cfg_dbprefix;
        return preg_match('/^[a-zA-Z0-9_]+$/', (string)$cfg_dbprefix) ? (string)$cfg_dbprefix : 'sea_';
    }
}

if (!function_exists('sea_admin_auth_table')) {
    function sea_admin_auth_table()
    {
        return '`' . sea_admin_auth_prefix() . 'admin_auth_token`';
    }
}

if (!function_exists('sea_admin_auth_admin_table')) {
    function sea_admin_auth_admin_table()
    {
        return '`' . sea_admin_auth_prefix() . 'admin`';
    }
}

if (!function_exists('sea_admin_auth_cookie_options')) {
    function sea_admin_auth_cookie_options($expires)
    {
        return array(
            'expires' => (int)$expires,
            'path' => '/',
            'domain' => '',
            'secure' => sea_session_is_https(),
            'httponly' => true,
            'samesite' => 'Lax'
        );
    }
}

if (!function_exists('sea_admin_auth_set_cookie')) {
    function sea_admin_auth_set_cookie($value, $expires)
    {
        if (headers_sent()) {
            return false;
        }
        $options = sea_admin_auth_cookie_options($expires);
        if (PHP_VERSION_ID >= 70300) {
            $ok = @setcookie(SEA_ADMIN_REMEMBER_COOKIE, $value, $options);
        } else {
            $ok = @setcookie(
                SEA_ADMIN_REMEMBER_COOKIE,
                $value,
                $options['expires'],
                $options['path'],
                $options['domain'],
                $options['secure'],
                true
            );
        }
        if ($ok) {
            $_COOKIE[SEA_ADMIN_REMEMBER_COOKIE] = $value;
        }
        return $ok;
    }
}

if (!function_exists('sea_admin_auth_clear_cookie')) {
    function sea_admin_auth_clear_cookie()
    {
        if (!headers_sent()) {
            $options = sea_admin_auth_cookie_options(time() - 3600);
            if (PHP_VERSION_ID >= 70300) {
                @setcookie(SEA_ADMIN_REMEMBER_COOKIE, '', $options);
            } else {
                @setcookie(
                    SEA_ADMIN_REMEMBER_COOKIE,
                    '',
                    $options['expires'],
                    $options['path'],
                    $options['domain'],
                    $options['secure'],
                    true
                );
            }
        }
        unset($_COOKIE[SEA_ADMIN_REMEMBER_COOKIE]);
    }
}

if (!function_exists('sea_admin_auth_device_name')) {
    function sea_admin_auth_device_name()
    {
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string)$_SERVER['HTTP_USER_AGENT'] : '';
        if (preg_match('/Android|iPhone|iPad|iPod|Mobile/i', $ua)) {
            return '移动浏览器';
        }
        if ($ua === '') {
            return '后台客户端';
        }
        return '后台浏览器';
    }
}

if (!function_exists('sea_admin_auth_expected_hash')) {
    function sea_admin_auth_expected_hash()
    {
        global $cfg_dbpwd, $cfg_dbname, $cfg_dbuser;
        return md5((string)$cfg_dbpwd . (string)$cfg_dbname . (string)$cfg_dbuser);
    }
}

if (!function_exists('sea_admin_auth_issue')) {
    function sea_admin_auth_issue($adminId, $deviceName = '')
    {
        global $dsql;
        $adminId = (int)$adminId;
        if ($adminId <= 0 || !is_object($dsql) || empty($dsql->linkID)) {
            return false;
        }
        $selector = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));
        $hash = hash('sha256', $validator);
        $now = time();
        if ($deviceName === '') {
            $deviceName = sea_admin_auth_device_name();
        }
        $deviceName = function_exists('mb_substr')
            ? mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', (string)$deviceName), 0, 120)
            : substr(preg_replace('/[\x00-\x1F\x7F]/', '', (string)$deviceName), 0, 120);

        $sql = 'INSERT INTO ' . sea_admin_auth_table()
            . ' (`admin_id`,`selector`,`token_hash`,`device_name`,`created_at`,`last_used_at`,`revoked_at`)'
            . ' VALUES (?,?,?,?,?,?,NULL)';
        $stmt = mysqli_prepare($dsql->linkID, $sql);
        if (!$stmt) {
            return false;
        }
        mysqli_stmt_bind_param($stmt, 'isssii', $adminId, $selector, $hash, $deviceName, $now, $now);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        if (!$ok) {
            return false;
        }
        sea_admin_auth_set_cookie($selector . '.' . $validator, $now + SEA_SESSION_LIFETIME);
        return true;
    }
}

if (!function_exists('sea_admin_auth_revoke')) {
    function sea_admin_auth_revoke($clearCookie = true)
    {
        global $dsql;
        $raw = isset($_COOKIE[SEA_ADMIN_REMEMBER_COOKIE]) && is_string($_COOKIE[SEA_ADMIN_REMEMBER_COOKIE])
            ? $_COOKIE[SEA_ADMIN_REMEMBER_COOKIE]
            : '';
        if (preg_match('/^([a-f0-9]{24})\.([a-f0-9]{64})$/', $raw, $matches)) {
            $selector = $matches[1];
            $now = time();
            $sql = 'UPDATE ' . sea_admin_auth_table()
                . ' SET `revoked_at`=? WHERE `selector`=? AND `revoked_at` IS NULL LIMIT 1';
            if (is_object($dsql) && !empty($dsql->linkID)) {
                $stmt = mysqli_prepare($dsql->linkID, $sql);
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'is', $now, $selector);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                }
            }
        }
        if ($clearCookie) {
            sea_admin_auth_clear_cookie();
        } else {
            unset($_COOKIE[SEA_ADMIN_REMEMBER_COOKIE]);
        }
    }
}

if (!function_exists('sea_admin_auth_revoke_all')) {
    function sea_admin_auth_revoke_all($adminId)
    {
        global $dsql;
        $adminId = (int)$adminId;
        if ($adminId <= 0 || !is_object($dsql) || empty($dsql->linkID)) {
            return false;
        }
        $now = time();
        $sql = 'UPDATE ' . sea_admin_auth_table()
            . ' SET `revoked_at`=? WHERE `admin_id`=? AND `revoked_at` IS NULL';
        $stmt = mysqli_prepare($dsql->linkID, $sql);
        if (!$stmt) {
            return false;
        }
        mysqli_stmt_bind_param($stmt, 'ii', $now, $adminId);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok;
    }
}

if (!function_exists('sea_admin_session_persist_cookie')) {
    function sea_admin_session_persist_cookie()
    {
        return sea_session_persist_current_cookie();
    }
}

if (!function_exists('sea_admin_session_destroy')) {
    function sea_admin_session_destroy()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return false;
        }
        $_SESSION = array();
        sea_session_clear_current_cookie();
        return @session_destroy();
    }
}

if (!function_exists('sea_admin_session_uid')) {
    function sea_admin_session_uid()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return 0;
        }
        $adminId = (int)($_SESSION['sea_admin_id'] ?? 0);
        if ($adminId <= 0) {
            return 0;
        }
        $expected = sea_admin_auth_expected_hash();
        $actual = (string)($_SESSION['hashstr'] ?? '');
        if ($actual === '' || !hash_equals($expected, $actual)) {
            return 0;
        }
        if (!isset($_SESSION['sea_group_id']) || !isset($_SESSION['sea_admin_name'])) {
            return 0;
        }
        return $adminId;
    }
}

if (!function_exists('sea_admin_auth_restore')) {
    function sea_admin_auth_restore()
    {
        global $dsql;
        if (empty($_COOKIE[SEA_ADMIN_REMEMBER_COOKIE]) || !is_string($_COOKIE[SEA_ADMIN_REMEMBER_COOKIE])) {
            return 0;
        }
        $raw = $_COOKIE[SEA_ADMIN_REMEMBER_COOKIE];
        if (!preg_match('/^([a-f0-9]{24})\.([a-f0-9]{64})$/', $raw, $matches)) {
            sea_admin_auth_clear_cookie();
            return 0;
        }
        if (!is_object($dsql) || empty($dsql->linkID)) {
            return 0;
        }
        $selector = $matches[1];
        $validator = $matches[2];
        $sql = 'SELECT t.`id` AS token_id,t.`admin_id`,t.`token_hash`,t.`last_used_at`,'
            . 'a.`name`,a.`groupid`,a.`state`'
            . ' FROM ' . sea_admin_auth_table() . ' t'
            . ' INNER JOIN ' . sea_admin_auth_admin_table() . ' a ON a.`id`=t.`admin_id`'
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
            sea_admin_auth_clear_cookie();
            return 0;
        }
        if ((int)($row['state'] ?? 0) !== 1) {
            $tokenId = (int)($row['token_id'] ?? 0);
            $now = time();
            if ($tokenId > 0) {
                $disable = 'UPDATE ' . sea_admin_auth_table() . ' SET `revoked_at`=? WHERE `id`=? AND `revoked_at` IS NULL LIMIT 1';
                $stmt = mysqli_prepare($dsql->linkID, $disable);
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'ii', $now, $tokenId);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                }
            }
            sea_admin_auth_clear_cookie();
            return 0;
        }
        $adminId = (int)($row['admin_id'] ?? 0);
        if ($adminId <= 0) {
            sea_admin_auth_clear_cookie();
            return 0;
        }
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            @session_regenerate_id(true);
        }
        $_SESSION['sea_admin_id'] = $adminId;
        $_SESSION['sea_group_id'] = (int)($row['groupid'] ?? 0);
        $_SESSION['sea_admin_name'] = (string)($row['name'] ?? '');
        $_SESSION['hashstr'] = sea_admin_auth_expected_hash();
        $_SESSION['sea_admin_remember_cookie_at'] = time();
        sea_admin_session_persist_cookie();

        $now = time();
        if ($now - (int)($row['last_used_at'] ?? 0) > 86400) {
            $tokenId = (int)($row['token_id'] ?? 0);
            if ($tokenId > 0) {
                $update = 'UPDATE ' . sea_admin_auth_table() . ' SET `last_used_at`=? WHERE `id`=? LIMIT 1';
                $stmt = mysqli_prepare($dsql->linkID, $update);
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'ii', $now, $tokenId);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                }
            }
            sea_admin_auth_set_cookie($raw, $now + SEA_SESSION_LIFETIME);
        }
        return $adminId;
    }
}

if (!function_exists('sea_admin_auth_bootstrap')) {
    function sea_admin_auth_bootstrap()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return 0;
        }
        $adminId = sea_admin_session_uid();
        if ($adminId <= 0) {
            unset($_SESSION['sea_admin_id'], $_SESSION['sea_admin_name'], $_SESSION['sea_group_id'], $_SESSION['hashstr']);
            $adminId = sea_admin_auth_restore();
        } elseif (empty($_COOKIE[SEA_ADMIN_REMEMBER_COOKIE])) {
            // 已登录的老会话首次进入后台时自动补领长期凭据
            sea_admin_auth_issue($adminId);
            $_SESSION['sea_admin_remember_cookie_at'] = time();
            sea_admin_session_persist_cookie();
        } else {
            $now = time();
            $refreshedAt = (int)($_SESSION['sea_admin_remember_cookie_at'] ?? 0);
            if ($now - $refreshedAt > 86400) {
                sea_admin_auth_set_cookie((string)$_COOKIE[SEA_ADMIN_REMEMBER_COOKIE], $now + SEA_SESSION_LIFETIME);
                $_SESSION['sea_admin_remember_cookie_at'] = $now;
            }
        }
        return $adminId;
    }
}

if (!function_exists('sea_admin_auth_login_bind')) {
    function sea_admin_auth_login_bind($adminId)
    {
        $adminId = (int)$adminId;
        if ($adminId <= 0) {
            return false;
        }
        sea_admin_auth_revoke(false);
        $ok = sea_admin_auth_issue($adminId);
        $_SESSION['sea_admin_remember_cookie_at'] = time();
        sea_admin_session_persist_cookie();
        return $ok;
    }
}

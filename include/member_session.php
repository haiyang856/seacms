<?php
/**
 * 前台会员 Session 统一配置。
 * 长期登录的最终依据是 member_auth.php 中的设备令牌，Session 仅作访问加速层。
 */
require_once __DIR__ . '/session_runtime.php';

if (!defined('SEA_MEMBER_SESSION_LIFETIME')) {
    define('SEA_MEMBER_SESSION_LIFETIME', SEA_SESSION_LIFETIME); // 10 年；活跃设备会自动续期
}

if (!function_exists('sea_member_session_is_https')) {
    function sea_member_session_is_https()
    {
        return sea_session_is_https();
    }
}

if (!function_exists('sea_member_session_configure')) {
    function sea_member_session_configure()
    {
        sea_session_configure(SEA_SESSION_FRONT_NAME);
    }
}

if (!function_exists('sea_member_session_start')) {
    function sea_member_session_start()
    {
        sea_member_session_configure();
        if (session_status() === PHP_SESSION_ACTIVE) {
            sea_session_gc_if_due();
            return true;
        }
        if (headers_sent()) {
            return false;
        }
        $ok = sea_front_session_start();
        return $ok;
    }
}

if (!function_exists('sea_member_csrf_map')) {
    function sea_member_csrf_map()
    {
        return array(
            'member_csrf_token' => 'sea_member_csrf',
            'comment_csrf_token' => 'sea_comment_csrf',
            'player_csrf_token' => 'sea_player_csrf'
        );
    }
}

if (!function_exists('sea_member_csrf_valid')) {
    function sea_member_csrf_valid($value)
    {
        return is_string($value) && preg_match('/^[a-f0-9]{16,128}$/', $value) ? $value : '';
    }
}

if (!function_exists('sea_member_csrf_sign')) {
    function sea_member_csrf_sign($token, $cookieName)
    {
        global $cfg_cookie_encode, $cfg_dbpwd, $cfg_dbname, $cfg_dbuser;
        $cookieEncode = isset($cfg_cookie_encode) ? (string)$cfg_cookie_encode : '';
        $secret = $cookieEncode !== '' ? $cookieEncode : md5((string)($cfg_dbpwd ?? '') . (string)($cfg_dbname ?? '') . (string)($cfg_dbuser ?? ''));
        return hash_hmac('sha256', $cookieName . '|' . $token, $secret);
    }
}

if (!function_exists('sea_member_csrf_cookie_token')) {
    function sea_member_csrf_cookie_token($cookieName)
    {
        $raw = isset($_COOKIE[$cookieName]) && is_string($_COOKIE[$cookieName]) ? $_COOKIE[$cookieName] : '';
        if (!preg_match('/^([a-f0-9]{16,128})\.([a-f0-9]{64})$/', $raw, $matches)) {
            return '';
        }
        $token = $matches[1];
        if (!hash_equals(sea_member_csrf_sign($token, $cookieName), $matches[2])) {
            return '';
        }
        return $token;
    }
}

if (!function_exists('sea_member_csrf_cookie_issue')) {
    function sea_member_csrf_cookie_issue($cookieName)
    {
        $cookieName = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$cookieName);
        if ($cookieName === '') {
            return '';
        }
        $token = sea_member_csrf_cookie_token($cookieName);
        if ($token !== '') {
            return $token;
        }
        $token = bin2hex(random_bytes(24));
        $cookieValue = $token . '.' . sea_member_csrf_sign($token, $cookieName);
        if (!headers_sent()) {
            $options = array(
                'expires' => time() + SEA_SESSION_FILE_TTL,
                'path' => '/',
                'domain' => '',
                'secure' => sea_member_session_is_https(),
                'httponly' => true,
                'samesite' => 'Lax'
            );
            if (PHP_VERSION_ID >= 70300) {
                @setcookie($cookieName, $cookieValue, $options);
            } else {
                @setcookie($cookieName, $cookieValue, $options['expires'], '/', '', $options['secure'], true);
            }
        }
        $_COOKIE[$cookieName] = $cookieValue;
        return $token;
    }
}

if (!function_exists('sea_member_csrf_persist')) {
    function sea_member_csrf_persist($sessionKey, $cookieName)
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return '';
        }
        $token = sea_member_csrf_valid($_SESSION[$sessionKey] ?? '');
        $cookieToken = sea_member_csrf_cookie_token($cookieName);
        if ($cookieToken !== '' && $cookieToken !== $token) {
            // 页面可能在同步前刚生成新值；有效签名 Cookie 代表 Session 丢失前的表单令牌，应优先恢复。
            $token = $cookieToken;
            $_SESSION[$sessionKey] = $token;
        }
        if ($token !== '') {
            if ($cookieToken !== $token && !headers_sent()) {
                $cookieValue = $token . '.' . sea_member_csrf_sign($token, $cookieName);
                $options = array(
                    'expires' => time() + SEA_MEMBER_SESSION_LIFETIME,
                    'path' => '/',
                    'domain' => '',
                    'secure' => sea_member_session_is_https(),
                    'httponly' => true,
                    'samesite' => 'Lax'
                );
                if (PHP_VERSION_ID >= 70300) {
                    @setcookie($cookieName, $cookieValue, $options);
                } else {
                    @setcookie($cookieName, $cookieValue, $options['expires'], '/', '', $options['secure'], true);
                }
                $_COOKIE[$cookieName] = $cookieValue;
            }
            return $token;
        }
        return '';
    }
}

if (!function_exists('sea_member_csrf_sync')) {
    function sea_member_csrf_sync()
    {
        foreach (sea_member_csrf_map() as $sessionKey => $cookieName) {
            sea_member_csrf_persist($sessionKey, $cookieName);
        }
    }
}

if (!function_exists('sea_member_csrf_clear')) {
    function sea_member_csrf_clear()
    {
        foreach (sea_member_csrf_map() as $sessionKey => $cookieName) {
            unset($_SESSION[$sessionKey], $_COOKIE[$cookieName]);
            if (headers_sent()) continue;
            $options = array(
                'expires' => time() - 3600,
                'path' => '/',
                'domain' => '',
                'secure' => sea_member_session_is_https(),
                'httponly' => true,
                'samesite' => 'Lax'
            );
            if (PHP_VERSION_ID >= 70300) {
                @setcookie($cookieName, '', $options);
            } else {
                @setcookie($cookieName, '', time() - 3600, '/', '', $options['secure'], true);
            }
        }
    }
}

if (!function_exists('sea_member_session_reset')) {
    function sea_member_session_reset()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return sea_member_session_start();
        }
        $_SESSION = array();
        sea_member_csrf_clear();
        if (!headers_sent()) {
            @session_regenerate_id(true);
        }
        sea_member_session_persist_cookie();
        return true;
    }
}

if (!function_exists('sea_member_session_destroy')) {
    function sea_member_session_destroy()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION = array();
        sea_member_csrf_clear();
        if (!headers_sent()) {
            $params = session_get_cookie_params();
            $path = !empty($params['path']) ? $params['path'] : '/';
            $domain = isset($params['domain']) ? (string)$params['domain'] : '';
            if (PHP_VERSION_ID >= 70300) {
                setcookie(session_name(), '', array(
                    'expires' => time() - 3600,
                    'path' => $path,
                    'domain' => $domain,
                    'secure' => sea_member_session_is_https(),
                    'httponly' => true,
                    'samesite' => !empty($params['samesite']) ? $params['samesite'] : 'Lax'
                ));
            } else {
                setcookie(session_name(), '', time() - 3600, $path, $domain, sea_member_session_is_https(), true);
            }
        }
        @session_destroy();
    }
}

if (!function_exists('sea_member_session_persist_cookie')) {
    function sea_member_session_persist_cookie()
    {
        if (session_status() !== PHP_SESSION_ACTIVE || headers_sent()) {
            return false;
        }
        $params = session_get_cookie_params();
        $path = !empty($params['path']) ? $params['path'] : '/';
        $domain = isset($params['domain']) ? (string)$params['domain'] : '';
        $secure = sea_member_session_is_https();
        if (PHP_VERSION_ID >= 70300) {
            return setcookie(session_name(), session_id(), array(
                'expires' => time() + SEA_MEMBER_SESSION_LIFETIME,
                'path' => $path,
                'domain' => $domain,
                'secure' => $secure,
                'httponly' => true,
                'samesite' => !empty($params['samesite']) ? $params['samesite'] : 'Lax'
            ));
        }
        return setcookie(session_name(), session_id(), time() + SEA_MEMBER_SESSION_LIFETIME, $path, $domain, $secure, true);
    }
}

<?php
/**
 * Session 统一运行时层：私有目录、Cookie 参数、内置 GC 关闭、节流清理与前台/后台独立命名空间。
 * Session 文件仅作为访问加速层，长期登录由 member_auth.php / admin_auth.php 的设备令牌负责。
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

if (!defined('SEA_SESSION_LIFETIME')) {
    define('SEA_SESSION_LIFETIME', 315360000); // 10 年；活跃设备自动续期
}
if (!defined('SEA_SESSION_FILE_TTL')) {
    define('SEA_SESSION_FILE_TTL', 7200); // Session 文件超过 2 小时未活动即清理
}
if (!defined('SEA_SESSION_GC_INTERVAL')) {
    define('SEA_SESSION_GC_INTERVAL', 600); // 清理节流间隔（秒）
}
if (!defined('SEA_SESSION_FRONT_NAME')) {
    define('SEA_SESSION_FRONT_NAME', 'PHPSESSID');
}
if (!defined('SEA_SESSION_ADMIN_NAME')) {
    define('SEA_SESSION_ADMIN_NAME', 'SEA_ADMIN_SESSID');
}

if (!function_exists('sea_session_is_https')) {
    function sea_session_is_https()
    {
        return (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
            || (!empty($_SERVER['REQUEST_SCHEME']) && strtolower((string)$_SERVER['REQUEST_SCHEME']) === 'https')
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower(trim(explode(',', (string)$_SERVER['HTTP_X_FORWARDED_PROTO'])[0])) === 'https');
    }
}

if (!function_exists('sea_session_private_dir')) {
    function sea_session_private_dir()
    {
        if (defined('SEA_SESSION_DIR') && (string)SEA_SESSION_DIR !== '') {
            return rtrim(str_replace('\\', '/', (string)SEA_SESSION_DIR), '/');
        }
        // 默认放在项目 data/sessions/ 目录，兼容虚拟主机目录权限
        return rtrim(str_replace('\\', '/', sea_DATA), '/') . '/sessions';
    }
}

if (!function_exists('sea_session_cookies_enabled')) {
    function sea_session_cookies_enabled()
    {
        $value = ini_get('session.use_cookies');
        if ($value === false || $value === '') {
            return true;
        }
        $value = strtolower((string)$value);
        return !($value === '0' || $value === 'off' || $value === 'false' || $value === 'no');
    }
}

if (!function_exists('sea_session_prepare')) {
    function sea_session_prepare()
    {
        if (session_status() !== PHP_SESSION_NONE) {
            return session_save_path() !== '';
        }
        $dir = sea_session_private_dir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $pathOk = is_dir($dir) && is_writable($dir);
        if ($pathOk) {
            @session_save_path($dir);
        }
        if (!headers_sent()) {
            @ini_set('session.use_strict_mode', '1');
            @ini_set('session.gc_probability', '0'); // 关闭 PHP 随机 GC，由 sea_session_gc_if_due() 统一清理
            @ini_set('session.gc_maxlifetime', (string)SEA_SESSION_LIFETIME);
            if (sea_session_cookies_enabled()) {
                @ini_set('session.cookie_lifetime', (string)SEA_SESSION_LIFETIME);
                @ini_set('session.cookie_httponly', '1');
                @ini_set('session.cookie_secure', sea_session_is_https() ? '1' : '0');
                @ini_set('session.cookie_samesite', 'Lax');
            }
        }
        return $pathOk;
    }
}

if (!function_exists('sea_session_configure')) {
    function sea_session_configure($name)
    {
        if (session_status() !== PHP_SESSION_NONE) {
            return;
        }
        sea_session_prepare();
        if (headers_sent()) {
            return;
        }
        $name = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$name);
        if ($name !== '' && session_name() !== $name) {
            @session_name($name);
        }
        if (!sea_session_cookies_enabled()) {
            return;
        }
        $params = session_get_cookie_params();
        $path = !empty($params['path']) ? $params['path'] : '/';
        $domain = isset($params['domain']) ? (string)$params['domain'] : '';
        $secure = sea_session_is_https();
        if (PHP_VERSION_ID >= 70300) {
            session_set_cookie_params(array(
                'lifetime' => SEA_SESSION_LIFETIME,
                'path' => $path,
                'domain' => $domain,
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Lax'
            ));
        } else {
            session_set_cookie_params(SEA_SESSION_LIFETIME, $path, $domain, $secure, true);
        }
    }
}

if (!function_exists('sea_session_start_named')) {
    function sea_session_start_named($name)
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            sea_session_gc_if_due();
            return true;
        }
        sea_session_configure($name);
        if (headers_sent()) {
            return false;
        }
        $ok = @session_start();
        if ($ok) {
            sea_session_gc_if_due();
        }
        return $ok;
    }
}

if (!function_exists('sea_front_session_start')) {
    function sea_front_session_start()
    {
        return sea_session_start_named(SEA_SESSION_FRONT_NAME);
    }
}

if (!function_exists('sea_admin_session_start')) {
    function sea_admin_session_start()
    {
        return sea_session_start_named(SEA_SESSION_ADMIN_NAME);
    }
}

if (!function_exists('sea_session_private_path_active')) {
    function sea_session_private_path_active()
    {
        $actual = (string)session_save_path();
        if ($actual === '') {
            return false;
        }
        $expected = sea_session_private_dir();
        $normalize = static function ($path) {
            $real = @realpath($path);
            return rtrim(str_replace('\\', '/', $real !== false ? $real : $path), '/');
        };
        return $normalize($actual) === $normalize($expected);
    }
}

if (!function_exists('sea_session_gc_if_due')) {
    function sea_session_gc_if_due()
    {
        if (session_status() !== PHP_SESSION_ACTIVE || !sea_session_private_path_active()) {
            return 0;
        }
        $dir = sea_session_private_dir();
        $stamp = $dir . '/.gc_stamp';
        $lock = $dir . '/.gc_lock';
        $now = time();
        clearstatcache(true, $stamp);
        if (is_file($stamp) && $now - (int)@file_get_contents($stamp) < SEA_SESSION_GC_INTERVAL) {
            return 0;
        }
        $fp = @fopen($lock, 'c');
        if (!$fp) {
            return 0;
        }
        if (!flock($fp, LOCK_EX | LOCK_NB)) {
            fclose($fp);
            return 0;
        }
        clearstatcache(true, $stamp);
        if (is_file($stamp) && $now - (int)@file_get_contents($stamp) < SEA_SESSION_GC_INTERVAL) {
            flock($fp, LOCK_UN);
            fclose($fp);
            return 0;
        }
        $deleted = 0;
        $expireBefore = $now - SEA_SESSION_FILE_TTL;
        $currentId = preg_replace('/[^a-zA-Z0-9,-]/', '', (string)session_id());
        $dh = @opendir($dir);
        if ($dh) {
            while (($entry = readdir($dh)) !== false) {
                if (strncmp($entry, 'sess_', 5) !== 0) {
                    continue;
                }
                if ($currentId !== '' && $entry === 'sess_' . $currentId) {
                    continue;
                }
                $file = $dir . '/' . $entry;
                if (is_link($file) || !is_file($file)) {
                    continue;
                }
                $mtime = @filemtime($file);
                if ($mtime !== false && $mtime < $expireBefore && @unlink($file)) {
                    $deleted++;
                }
            }
            closedir($dh);
        }
        @file_put_contents($stamp, (string)$now);
        flock($fp, LOCK_UN);
        fclose($fp);
        return $deleted;
    }
}

if (!function_exists('sea_session_persist_current_cookie')) {
    function sea_session_persist_current_cookie()
    {
        if (session_status() !== PHP_SESSION_ACTIVE || headers_sent()) {
            return false;
        }
        $params = session_get_cookie_params();
        $path = !empty($params['path']) ? $params['path'] : '/';
        $domain = isset($params['domain']) ? (string)$params['domain'] : '';
        $secure = sea_session_is_https();
        $samesite = !empty($params['samesite']) ? $params['samesite'] : 'Lax';
        if (PHP_VERSION_ID >= 70300) {
            return setcookie(session_name(), session_id(), array(
                'expires' => time() + SEA_SESSION_LIFETIME,
                'path' => $path,
                'domain' => $domain,
                'secure' => $secure,
                'httponly' => true,
                'samesite' => $samesite
            ));
        }
        return setcookie(session_name(), session_id(), time() + SEA_SESSION_LIFETIME, $path, $domain, $secure, true);
    }
}

if (!function_exists('sea_session_clear_current_cookie')) {
    function sea_session_clear_current_cookie()
    {
        if (headers_sent()) {
            return false;
        }
        $params = session_get_cookie_params();
        $path = !empty($params['path']) ? $params['path'] : '/';
        $domain = isset($params['domain']) ? (string)$params['domain'] : '';
        $secure = sea_session_is_https();
        $samesite = !empty($params['samesite']) ? $params['samesite'] : 'Lax';
        if (PHP_VERSION_ID >= 70300) {
            @setcookie(session_name(), '', array(
                'expires' => time() - 3600,
                'path' => $path,
                'domain' => $domain,
                'secure' => $secure,
                'httponly' => true,
                'samesite' => $samesite
            ));
        } else {
            @setcookie(session_name(), '', time() - 3600, $path, $domain, $secure, true);
        }
        return true;
    }
}

<?php
/**
 * CSRF tokens for legacy public/web forms.
 * 'ajax' scope uses a stateless HMAC-signed cookie so anonymous browsing does not create session files.
 * Other scopes remain Session-bound and start a session on demand.
 * App HMAC request signing is a separate mechanism and must not use this helper.
 */
function sea_form_csrf_start_session()
{
    if (session_status() === PHP_SESSION_NONE) {
        require_once __DIR__ . '/session_runtime.php';
        sea_front_session_start();
    }
}

if (!function_exists('sea_form_csrf_secret')) {
    function sea_form_csrf_secret()
    {
        global $cfg_cookie_encode, $cfg_dbpwd, $cfg_dbname, $cfg_dbuser;
        $cookieEncode = isset($cfg_cookie_encode) ? (string)$cfg_cookie_encode : '';
        return $cookieEncode !== ''
            ? $cookieEncode
            : md5((string)($cfg_dbpwd ?? '') . (string)($cfg_dbname ?? '') . (string)($cfg_dbuser ?? ''));
    }
}

if (!function_exists('sea_form_csrf_https')) {
    function sea_form_csrf_https()
    {
        if (function_exists('sea_session_is_https')) {
            return sea_session_is_https();
        }
        return (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
    }
}

if (!function_exists('sea_form_csrf_ajax_ttl')) {
    function sea_form_csrf_ajax_ttl()
    {
        return 7200;
    }
}

if (!function_exists('sea_form_csrf_ajax_cookie_name')) {
    function sea_form_csrf_ajax_cookie_name()
    {
        return 'sea_csrf_ajax';
    }
}

if (!function_exists('sea_form_csrf_ajax_cookie_token')) {
    function sea_form_csrf_ajax_cookie_token()
    {
        $name = sea_form_csrf_ajax_cookie_name();
        $raw = isset($_COOKIE[$name]) && is_string($_COOKIE[$name]) ? $_COOKIE[$name] : '';
        if (!preg_match('/^([a-f0-9]{32,128})\.(\d{10})\.([a-f0-9]{64})$/', $raw, $matches)) {
            return '';
        }
        $token = $matches[1];
        $issuedAt = intval($matches[2]);
        if ($issuedAt <= 0 || time() - $issuedAt > sea_form_csrf_ajax_ttl()) {
            return '';
        }
        $expect = hash_hmac('sha256', 'ajax|' . $token . '|' . $issuedAt, sea_form_csrf_secret());
        if (!hash_equals($expect, $matches[3])) {
            return '';
        }
        return $token;
    }
}

if (!function_exists('sea_form_csrf_ajax_issue_token')) {
    function sea_form_csrf_ajax_issue_token()
    {
        $token = sea_form_csrf_ajax_cookie_token();
        if ($token !== '') {
            return $token;
        }
        $token = bin2hex(random_bytes(32));
        $issuedAt = time();
        $sig = hash_hmac('sha256', 'ajax|' . $token . '|' . $issuedAt, sea_form_csrf_secret());
        $value = $token . '.' . $issuedAt . '.' . $sig;
        $name = sea_form_csrf_ajax_cookie_name();
        if (!headers_sent()) {
            $options = array(
                'expires' => $issuedAt + sea_form_csrf_ajax_ttl(),
                'path' => '/',
                'domain' => '',
                'secure' => sea_form_csrf_https(),
                'httponly' => true,
                'samesite' => 'Lax'
            );
            if (PHP_VERSION_ID >= 70300) {
                @setcookie($name, $value, $options);
            } else {
                @setcookie($name, $value, $options['expires'], '/', '', $options['secure'], true);
            }
        }
        $_COOKIE[$name] = $value;
        return $token;
    }
}

function sea_form_csrf_token($scope)
{
    $scope = preg_replace('/[^a-z0-9_\-]/i', '', (string)$scope);
    if ($scope === '') throw new InvalidArgumentException('Invalid CSRF scope');
    if ($scope === 'ajax') {
        return sea_form_csrf_ajax_issue_token();
    }
    sea_form_csrf_start_session();
    if (empty($_SESSION['sea_form_csrf'][$scope]) || !is_string($_SESSION['sea_form_csrf'][$scope])) {
        $_SESSION['sea_form_csrf'][$scope] = bin2hex(random_bytes(32));
        $_SESSION['sea_form_csrf_time'][$scope] = time();
    } elseif (empty($_SESSION['sea_form_csrf_time'][$scope])) {
        $_SESSION['sea_form_csrf_time'][$scope] = time();
    }
    return $_SESSION['sea_form_csrf'][$scope];
}

function sea_form_csrf_field($scope)
{
    return '<input type="hidden" name="csrf_token" value="'
        . htmlspecialchars(sea_form_csrf_token($scope), ENT_QUOTES, 'UTF-8') . '">';
}

function sea_form_origin_is_same_site()
{
    $origin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
    if ($origin === '') {
        $referer = trim((string)($_SERVER['HTTP_REFERER'] ?? ''));
        if ($referer === '') return true; // Non-browser clients rely on the token.
        $origin = $referer;
    }
    $parts = parse_url($origin);
    if (!is_array($parts) || empty($parts['host'])) return false;
    $requestHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $originHost = strtolower((string)$parts['host']);
    $originPort = isset($parts['port']) ? intval($parts['port']) : null;
    $originScheme = strtolower((string)($parts['scheme'] ?? 'http'));
    if ($originPort !== null && !(($originScheme === 'http' && $originPort === 80) || ($originScheme === 'https' && $originPort === 443))) {
        $originHost .= ':' . $originPort;
    }
    if ($requestHost !== '') return hash_equals($requestHost, $originHost);
    return hash_equals(strtolower((string)($_SERVER['SERVER_NAME'] ?? '')), $originHost);
}

function sea_form_csrf_check($scope)
{
    if (strtolower(trim((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''))) === 'cross-site') return false;
    if (!sea_form_origin_is_same_site()) return false;
    $scope = preg_replace('/[^a-z0-9_\-]/i', '', (string)$scope);
    if ($scope === '') return false;
    $provided = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ((!is_string($provided) || $provided === '') && isset($_SERVER['CONTENT_TYPE'])
        && stripos((string)$_SERVER['CONTENT_TYPE'], 'application/x-www-form-urlencoded') !== false) {
        $rawBody = file_get_contents('php://input');
        if (is_string($rawBody) && $rawBody !== '') {
            parse_str($rawBody, $bodyValues);
            if (isset($bodyValues['csrf_token'])) $provided = $bodyValues['csrf_token'];
            if (empty($_POST) && is_array($bodyValues)) $_POST = $bodyValues;
        }
    }
    if ($scope === 'ajax') {
        $expected = sea_form_csrf_ajax_cookie_token();
        if ($expected === '' && session_status() === PHP_SESSION_ACTIVE) {
            $expected = isset($_SESSION['sea_form_csrf']['ajax']) && is_string($_SESSION['sea_form_csrf']['ajax'])
                ? $_SESSION['sea_form_csrf']['ajax'] : '';
            $issuedAt = intval($_SESSION['sea_form_csrf_time']['ajax'] ?? 0);
            if ($issuedAt > 0 && time() - $issuedAt > sea_form_csrf_ajax_ttl()) {
                $expected = '';
            }
        }
        if (is_array($provided) || !is_string($provided) || !is_string($expected) || $expected === '') {
            return false;
        }
        return hash_equals($expected, $provided);
    }
    sea_form_csrf_start_session();
    $expected = $_SESSION['sea_form_csrf'][$scope] ?? '';
    $issuedAt = intval($_SESSION['sea_form_csrf_time'][$scope] ?? 0);
    if ($issuedAt > 0 && time() - $issuedAt > 7200) {
        unset($_SESSION['sea_form_csrf'][$scope], $_SESSION['sea_form_csrf_time'][$scope]);
        return false;
    }
    if (is_array($provided) || !is_string($provided) || !is_string($expected) || $expected === '') {
        return false;
    }
    return hash_equals($expected, $provided);
}

function sea_form_csrf_meta()
{
    return '<meta name="sea-csrf-token" content="'
        . htmlspecialchars(sea_form_csrf_token('ajax'), ENT_QUOTES, 'UTF-8') . '">';
}

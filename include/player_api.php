<?php
/**
 * Web Video.js 播放器同源接口。
 * GET 读取公开数据；POST 必须携带会话 CSRF 令牌并校验同源 Origin。
 */
@ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
$cfg_NotPrintHead = true;
if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
        || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443
        || (!empty($_SERVER['REQUEST_SCHEME']) && strtolower($_SERVER['REQUEST_SCHEME']) === 'https')
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'])[0])) === 'https');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_secure', $https ? '1' : '0');
    session_start();
}
require_once __DIR__ . '/common.php';
require_once sea_INC . '/danmaku.php';
require_once sea_INC . '/player_ads.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function player_api_output($data, $code = 200, $msg = 'success')
{
    if ($code >= 400) {
        http_response_code($code);
    }
    echo json_encode(array('code' => $code, 'msg' => $msg, 'data' => $data, 'time' => time()), JSON_UNESCAPED_UNICODE);
    exit;
}

$originHost = function ($value) {
    $host = parse_url((string)$value, PHP_URL_HOST);
    return strtolower((string)$host);
};
$expectedHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
$expectedHost = preg_replace('/:\d+$/', '', $expectedHost);
foreach (array('HTTP_ORIGIN', 'HTTP_REFERER') as $header) {
    if (!empty($_SERVER[$header])) {
        $actual = $originHost($_SERVER[$header]);
        if ($actual !== '' && $actual !== $expectedHost) {
            player_api_output(null, 403, '来源不合法');
        }
    }
}

if (empty($_SESSION['player_csrf_token'])) {
    $_SESSION['player_csrf_token'] = bin2hex(random_bytes(24));
}
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method === 'POST') {
    $token = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '');
    if ($token === '' || !hash_equals((string)$_SESSION['player_csrf_token'], $token)) {
        player_api_output(null, 403, '页面已过期，请刷新后重试');
    }
}

$raw = file_get_contents('php://input');
$json = array();
if (is_string($raw) && trim($raw) !== '' && in_array(trim($raw)[0], array('{', '['), true)) {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $json = $decoded;
    }
}
$params = array_merge($_GET, $_POST, $json);
$ac = (string)($params['ac'] ?? $params['action'] ?? 'config');
$uid = intval($_SESSION['sea_user_id'] ?? 0);
dm_ensure_schema();
dm_cleanup();

switch ($ac) {
    case 'config':
        $config = dm_public_config($uid, 'web');
        $config['csrf_token'] = $_SESSION['player_csrf_token'];
        player_api_output($config);
        break;
    case 'list':
    case 'danmakulist':
        player_api_output(dm_list($params, $uid));
        break;
    case 'sync':
    case 'danmakusync':
        player_api_output(dm_sync($params, $uid));
        break;
    case 'send':
    case 'danmakusend':
        $result = dm_send($params, $uid, 'web');
        if (empty($result['ok'])) {
            player_api_output(array('reason' => $result['reason'] ?? 'rejected'), intval($result['code'] ?? 400), $result['msg'] ?? '发送失败');
        }
        player_api_output($result, 200, ($result['result'] ?? '') === 'pending' ? '已提交审核' : '发送成功');
        break;
    case 'report':
    case 'danmakureport':
        $result = dm_report($params, $uid);
        if (empty($result['ok'])) {
            player_api_output(array('reason' => $result['reason'] ?? 'rejected'), intval($result['code'] ?? 400), $result['msg'] ?? '举报失败');
        }
        player_api_output($result, 200, $result['msg'] ?? '举报成功');
        break;
    case 'prefs':
    case 'danmakeprefs':
        if ($uid <= 0) {
            player_api_output(array('login' => false), 2001, '请先登录');
        }
        $result = dm_preferences($uid, $method === 'POST' ? $params : null);
        if (empty($result['ok'])) {
            player_api_output(null, intval($result['code'] ?? 400), $result['msg'] ?? '读取失败');
        }
        player_api_output($result);
        break;
    case 'ads':
    case 'playerads':
        player_api_output(ads_for_playback($params, $uid, 'web'));
        break;
    case 'adevent':
    case 'playeradevent':
        $result = ads_record_event($params, $uid, 'web');
        if (empty($result['ok'])) {
            player_api_output(null, intval($result['code'] ?? 400), $result['msg'] ?? '上报失败');
        }
        player_api_output($result);
        break;
    default:
        player_api_output(null, 404, '未知操作');
}

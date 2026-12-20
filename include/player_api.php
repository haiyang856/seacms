<?php
/**
 * Web ArtPlayer 播放器同源接口。
 * GET 读取公开数据；POST 必须携带 CSRF 令牌并校验同源 Origin。
 * 匿名访问不启动 Session，令牌使用签名 Cookie 无状态下发。
 */
@ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
$cfg_NotPrintHead = true;
require_once __DIR__ . '/common.php';
require_once sea_INC . '/danmaku.php';
require_once sea_INC . '/player_ads.php';
require_once sea_INC . '/interaction.php';
require_once sea_INC . '/player_parse.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function player_api_output($data, $code = 200, $msg = 'success')
{
    // 仅合法 HTTP 状态码才写入响应头，业务码（如 2001）只放在 JSON 体里
    if ($code >= 400 && $code <= 599) {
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

$playerCsrfToken = '';
if (session_status() === PHP_SESSION_ACTIVE) {
    if (empty($_SESSION['player_csrf_token'])) {
        $cookiePlayerToken = sea_member_csrf_cookie_token('sea_player_csrf');
        $_SESSION['player_csrf_token'] = $cookiePlayerToken !== '' ? $cookiePlayerToken : bin2hex(random_bytes(24));
    }
    $persistedPlayerToken = sea_member_csrf_persist('player_csrf_token', 'sea_player_csrf');
    $playerCsrfToken = $persistedPlayerToken !== '' ? $persistedPlayerToken : (string)$_SESSION['player_csrf_token'];
} else {
    $playerCsrfToken = sea_member_csrf_cookie_issue('sea_player_csrf');
}
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method === 'POST') {
    $token = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '');
    if ($token === '' || $playerCsrfToken === '' || !hash_equals($playerCsrfToken, $token)) {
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
dm_cleanup();

switch ($ac) {
    case 'config':
        $config = dm_public_config($uid, 'web');
        $config['csrf_token'] = $playerCsrfToken;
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
        player_api_output($result, 200, '发送成功');
        break;
    case 'report':
    case 'danmakureport':
        $result = dm_report($params, $uid);
        if (empty($result['ok'])) {
            player_api_output(array('reason' => $result['reason'] ?? 'rejected'), intval($result['code'] ?? 400), $result['msg'] ?? '举报失败');
        }
        player_api_output($result, 200, $result['msg'] ?? '举报成功');
        break;
    case 'commentreport':
        $result = ci_report_comment(intval($params['cid'] ?? 0), $uid, (string)($params['reason'] ?? ''), (string)($params['detail'] ?? ''), dm_client_ip());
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
    case 'playparse':
        $parseUrl = parse_input_url($params['url'] ?? '');
        if ($parseUrl === '') {
            player_api_output(null, 400, '缺少播放地址');
        }
        player_api_output(parse_resolve_all($parseUrl, (string)($params['from'] ?? '')));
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

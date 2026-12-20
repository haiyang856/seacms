<?php
/** Web 评论 iframe 举报接口：同源校验 + CSRF 令牌由 comment.js 获取（匿名不启动 Session）。 */
@ini_set('display_errors', '0');
$cfg_NotPrintHead = true;
require_once dirname(__DIR__, 2) . '/include/common.php';
require_once sea_INC . '/interaction.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function comment_report_output($data, $code = 200, $msg = '')
{
    // 业务码（如 2001 未登录）保留在响应 body 中，HTTP 状态码使用标准范围，避免非法状态行
    http_response_code(($code >= 100 && $code <= 599) ? $code : 200);
    echo json_encode(array('code' => $code, 'msg' => $msg ?: ($data['msg'] ?? ''), 'data' => $data), JSON_UNESCAPED_UNICODE);
    exit;
}

$expectedHost = preg_replace('/:\d+$/', '', strtolower((string)($_SERVER['HTTP_HOST'] ?? '')));
foreach (array('HTTP_ORIGIN', 'HTTP_REFERER') as $header) {
    if (!empty($_SERVER[$header])) {
        $host = strtolower((string)parse_url((string)$_SERVER[$header], PHP_URL_HOST));
        if ($host !== '' && $host !== $expectedHost) {
            comment_report_output(null, 403, '来源不合法');
        }
    }
}
$commentCsrfToken = '';
if (session_status() === PHP_SESSION_ACTIVE) {
    if (empty($_SESSION['comment_csrf_token'])) {
        $cookieCommentToken = sea_member_csrf_cookie_token('sea_comment_csrf');
        $_SESSION['comment_csrf_token'] = $cookieCommentToken !== '' ? $cookieCommentToken : bin2hex(random_bytes(24));
    }
    $persistedCommentToken = sea_member_csrf_persist('comment_csrf_token', 'sea_comment_csrf');
    $commentCsrfToken = $persistedCommentToken !== '' ? $persistedCommentToken : (string)$_SESSION['comment_csrf_token'];
} else {
    $commentCsrfToken = sea_member_csrf_cookie_issue('sea_comment_csrf');
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['ac'] ?? '') === 'config') {
    comment_report_output(array(
        'csrf_token' => $commentCsrfToken,
        'uid' => intval($_SESSION['sea_user_id'] ?? 0),
        'reasons' => ci_report_reasons(),
        'report_hide' => ci_config('report_hide', 5)
    ));
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    comment_report_output(null, 405, '请求方式不允许');
}
$token = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '');
if ($commentCsrfToken === '' || !hash_equals($commentCsrfToken, $token)) {
    comment_report_output(null, 403, '页面已过期，请刷新后重试');
}
$raw = file_get_contents('php://input');
$input = $_POST;
if (is_string($raw) && trim($raw) !== '' && trim($raw)[0] === '{') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $input = $decoded;
    }
}
$uid = intval($_SESSION['sea_user_id'] ?? 0);
if ($uid <= 0) {
    comment_report_output(array('reason' => 'login_required'), 2001, '请先登录后再举报');
}
$cid = intval($input['cid'] ?? 0);
$reason = trim((string)($input['reason'] ?? ''));
$detail = trim((string)($input['detail'] ?? ''));
$result = ci_report_comment($cid, $uid, $reason, $detail, GetIP());
if (empty($result['ok'])) {
    comment_report_output(array('reason' => $result['reason'] ?? 'rejected'), intval($result['code'] ?? 400), $result['msg'] ?? '举报失败');
}
comment_report_output($result, 200, $result['msg'] ?? '举报成功');

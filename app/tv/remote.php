<?php
/**
 * TV 手机输入适配接口。
 * 支持一次性搜索指令、登录与注册资料中继；不修改 CMS 或数据库结构。
 */
declare(strict_types=1);

header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$action = (string)($_GET['action'] ?? $_POST['action'] ?? '');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$storageDir = __DIR__ . '/data/remote';
$ttl = 600;

function remoteRespond(int $code, string $message, array $data = []): never
{
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($code === 200 ? 200 : $code);
    echo json_encode(['code' => $code, 'msg' => $message, 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}

function remoteToken(int $length = 32): string
{
    return rtrim(strtr(base64_encode(random_bytes($length)), '+/', '-_'), '=');
}

function remoteClean(string $value, int $max = 40, bool $trim = true): string
{
    if ($trim) $value = trim($value);
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
    return mb_substr($value, 0, $max, 'UTF-8');
}

function remoteCaptchaEnabled(string $root): bool
{
    $configFile = $root . '/data/config.cache.inc.php';
    if (!is_file($configFile)) return false;
    $cfg_feedback_ck = 0;
    include $configFile;
    return intval($cfg_feedback_ck) === 1;
}

function remoteFile(string $dir, string $session): string
{
    if (!preg_match('/^[a-zA-Z0-9_-]{24,80}$/', $session)) remoteRespond(400, '配对码无效');
    return $dir . '/' . hash('sha256', $session) . '.php';
}

function remoteCleanupExpired(string $dir, int $now): void
{
    $files = glob($dir . '/*.php') ?: [];
    foreach (array_slice($files, 0, 100) as $file) {
        if (basename($file) === 'index.php') continue;
        $data = remoteRead($file);
        if (($data === null && @filemtime($file) < $now - 86400)
            || (is_array($data) && (int)($data['expires'] ?? 0) < $now)) {
            @unlink($file);
        }
    }
}

function remoteRead(string $file): ?array
{
    if (!is_file($file)) return null;
    $raw = @file_get_contents($file);
    if ($raw !== false && str_starts_with($raw, '<?php')) {
        $raw = substr($raw, strpos($raw, "\n") + 1);
    }
    $data = $raw ? json_decode($raw, true) : null;
    return is_array($data) ? $data : null;
}

function remoteWrite(string $file, array $data): void
{
    $dir = dirname($file);
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $temp = $file . '.' . getmypid() . '.tmp';
    $guard = "<?php http_response_code(403); exit('Forbidden'); ?>\n";
    if (@file_put_contents($temp, $guard . json_encode($data, JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
        @unlink($temp);
        remoteRespond(500, '手机输入服务暂不可写，请检查 app/tv/data 目录权限');
    }
    @chmod($temp, 0640);
    @rename($temp, $file);
}

if ($action === 'create' && $method === 'POST') {
    if (!is_dir($storageDir) && !@mkdir($storageDir, 0750, true) && !is_dir($storageDir)) {
        remoteRespond(500, '无法创建配对目录');
    }
    $scope = (string)($_POST['scope'] ?? $_GET['scope'] ?? 'search');
    if (!in_array($scope, ['search', 'auth', 'danmaku'], true)) remoteRespond(400, '配对用途无效');

    $phpSessionId = '';
    if ($scope === 'auth') {
        // 与 include/json.php 共用同一个 PHP 会话，手机验证码通过鉴权代理读取。
        if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
        $phpSessionId = session_id() ?: '';
    }

    $session = remoteToken(24);
    $tvToken = remoteToken(32);
    $phoneToken = remoteToken(32);
    $now = time();
    $distEnabled = false;
    $captchaEnabled = false;
    if ($scope === 'auth') {
        $root = dirname(__DIR__, 2);
        if (!defined('sea_INC')) define('sea_INC', $root . '/include');
        if (!defined('sea_ROOT')) define('sea_ROOT', $root);
        $captchaEnabled = remoteCaptchaEnabled($root);
        $distConfig = $root . '/include/dist/config.php';
        if (is_file($distConfig)) {
            require_once $distConfig;
            $distEnabled = function_exists('dist_enabled') && dist_enabled();
        }
    }
    if (random_int(1, 20) === 1) remoteCleanupExpired($storageDir, $now);
    remoteWrite($storageDir . '/' . hash('sha256', $session) . '.php', [
        'session' => $session,
        'scope' => $scope,
        'pool' => $scope === 'danmaku' ? [
            'vid' => max(0, intval($_POST['vid'] ?? 0)),
            'source_no' => max(0, intval($_POST['source_no'] ?? 0)),
            'episode_no' => max(0, intval($_POST['episode_no'] ?? 0)),
            'episode_name' => remoteClean((string)($_POST['episode_name'] ?? ''), 80)
        ] : null,
        'dist_enabled' => $distEnabled,
        'captcha_enabled' => $captchaEnabled,
        'php_session_id' => $phpSessionId,
        'tv_token_hash' => hash('sha256', $tvToken),
        'phone_token_hash' => hash('sha256', $phoneToken),
        'created' => $now,
        'expires' => $now + $ttl,
        'command' => null,
        'result' => null
    ]);
    remoteRespond(200, '配对已创建', [
        'session' => $session,
        'tv_token' => $tvToken,
        'phone_token' => $phoneToken,
        'scope' => $scope,
        'dist_enabled' => $distEnabled,
        'captcha_enabled' => $captchaEnabled,
        'expires_in' => $ttl
    ]);
}

$session = (string)($_REQUEST['session'] ?? '');
$token = (string)($_REQUEST['token'] ?? '');
$file = remoteFile($storageDir, $session);
$data = remoteRead($file);
if (!$data || (int)($data['expires'] ?? 0) < time()) {
    if (is_file($file)) @unlink($file);
    remoteRespond(410, '配对已过期，请在电视上重新扫码');
}

$isTv = hash_equals((string)($data['tv_token_hash'] ?? ''), hash('sha256', $token));
$isPhone = hash_equals((string)($data['phone_token_hash'] ?? ''), hash('sha256', $token));
if (!$isTv && !$isPhone) remoteRespond(403, '配对凭证无效');
$scope = (string)($data['scope'] ?? 'search');
$remoteRoot = dirname(__DIR__, 2);
$remoteAppName = '';
if (is_file($remoteRoot . '/data/admin/app.php')) {
    $app_name = '';
    include $remoteRoot . '/data/admin/app.php';
    $remoteAppName = trim((string)$app_name);
}
if ($remoteAppName === '' && is_file($remoteRoot . '/data/config.cache.inc.php')) {
    $cfg_webname = '';
    include $remoteRoot . '/data/config.cache.inc.php';
    $remoteAppName = trim((string)$cfg_webname);
}
if ($remoteAppName === '') $remoteAppName = '本站';

if ($action === 'captcha' && $method === 'GET') {
    if ($scope !== 'auth') remoteRespond(404, '验证码不可用');
    $sid = (string)($data['php_session_id'] ?? '');
    if ($sid === '' || !preg_match('/^[a-zA-Z0-9,-]{16,128}$/', $sid)) remoteRespond(400, '验证码会话无效');
    // vdimgck.php 自己调用 session_start，因此这里只指定 TV 的会话 ID。
    // 手机响应不能把这个 TV 会话 ID 作为 Cookie 写回手机。
    ini_set('session.use_cookies', '0');
    header_register_callback(static function (): void {
        header_remove('Set-Cookie');
    });
    session_id($sid);
    $captcha = dirname(__DIR__, 2) . '/include/vdimgck.php';
    if (!is_file($captcha)) remoteRespond(404, '验证码文件不存在');
    require $captcha;
    exit;
}

if ($action === 'status' && $method === 'GET') {
    if ($isPhone) {
        $result = $data['result'] ?? null;
        if (is_array($result) && !empty($result['ok'])) @unlink($file);
        remoteRespond(200, 'ok', [
            'expires_in' => max(0, (int)$data['expires'] - time()),
            'sent' => !empty($data['command']),
            'result' => $result,
            'dist_enabled' => !empty($data['dist_enabled']),
            'captcha_enabled' => !empty($data['captcha_enabled']),
            'pool' => $data['pool'] ?? null,
            'brand_name' => $remoteAppName
        ]);
    }
    if (!$isTv) remoteRespond(403, '仅电视端可读取指令');
    $command = $data['command'] ?? null;
    if ($command !== null) {
        $data['command'] = null;
        remoteWrite($file, $data);
    }
    remoteRespond(200, 'ok', ['command' => $command, 'expires_in' => max(0, (int)$data['expires'] - time())]);
}

if ($action === 'send' && $method === 'POST') {
    if (!$isPhone) remoteRespond(403, '仅手机端可提交内容');
    $mode = (string)($_POST['mode'] ?? '');
    if ($scope === 'search') {
        $keyword = remoteClean((string)($_POST['keyword'] ?? ''));
        if ($keyword === '') remoteRespond(400, '请输入搜索内容');
        $data['command'] = $keyword;
    } elseif ($scope === 'danmaku') {
        $text = remoteClean((string)($_POST['text'] ?? ''), 128);
        if ($text === '') remoteRespond(400, '请输入弹幕内容');
        if (!in_array(($_POST['mode'] ?? 'right'), ['right', 'top', 'bottom'], true)) {
            $_POST['mode'] = 'right';
        }
        $data['command'] = [
            'type' => 'danmaku',
            'payload' => [
                'text' => $text,
                'mode' => (string)($_POST['mode'] ?? 'right'),
                'color' => preg_match('/^#[0-9A-Fa-f]{6}$/', (string)($_POST['color'] ?? '')) ? strtoupper($_POST['color']) : '#FFFFFF',
                'size' => in_array(($_POST['size'] ?? 'normal'), ['small', 'normal', 'large'], true) ? $_POST['size'] : 'normal',
                'client_msg_id' => preg_match('/^[A-Za-z0-9_\-]{8,64}$/', (string)($_POST['client_msg_id'] ?? '')) ? $_POST['client_msg_id'] : remoteToken(16)
            ]
        ];
    } else {
        if (!in_array($mode, ['login', 'register'], true)) remoteRespond(400, '账号操作类型无效');
        $payload = [
            'mode' => $mode,
            'userid' => remoteClean((string)($_POST['userid'] ?? ''), 60),
            'username' => remoteClean((string)($_POST['username'] ?? ''), 30),
            'password' => remoteClean((string)($_POST['password'] ?? ''), 128, false),
            'repassword' => remoteClean((string)($_POST['repassword'] ?? ''), 128, false),
            'email' => remoteClean((string)($_POST['email'] ?? ''), 120),
            'phone' => remoteClean((string)($_POST['phone'] ?? ''), 30),
            'validate' => remoteClean((string)($_POST['validate'] ?? ''), 12),
            'ref' => remoteClean((string)($_POST['ref'] ?? ''), 16)
        ];
        if ($mode === 'register') {
            $payload['username'] = $payload['username'] !== '' ? $payload['username'] : $payload['userid'];
            $payload['userid'] = $payload['username'];
        } else {
            $payload['userid'] = $payload['userid'] !== '' ? $payload['userid'] : $payload['username'];
        }
        $account = $mode === 'login' ? $payload['userid'] : $payload['username'];
        if ($account === '' || $payload['password'] === '') remoteRespond(400, '请填写账号和密码');
        if ($mode === 'register') {
            if ($payload['repassword'] === '') $payload['repassword'] = $payload['password'];
            if ($payload['password'] !== $payload['repassword']) remoteRespond(400, '两次输入的密码不一致');
            if ($payload['email'] === '' || !filter_var($payload['email'], FILTER_VALIDATE_EMAIL)) remoteRespond(400, '请填写正确的邮箱');
        }
        $data['command'] = ['type' => 'auth', 'payload' => $payload];
    }
    $data['result'] = null;
    $data['updated'] = time();
    remoteWrite($file, $data);
    remoteRespond(200, '已发送到电视', $scope === 'search'
        ? ['keyword' => $data['command']]
        : ['sent' => true, 'command' => $data['command']]);
}

if ($action === 'result' && $method === 'POST') {
    if (!$isTv) remoteRespond(403, '仅电视端可回传执行结果');
    $ok = (string)($_POST['ok'] ?? '0') === '1';
    $message = remoteClean((string)($_POST['message'] ?? ''), 160);
    $now = time();
    $data['result'] = ['ok' => $ok, 'message' => $message, 'time' => $now];
    if ($ok) $data['expires'] = min((int)$data['expires'], $now + 120);
    remoteWrite($file, $data);
    remoteRespond(200, '结果已回传');
}

if ($action === 'destroy' && $method === 'POST') {
    if (!$isTv) remoteRespond(403, '仅电视端可结束配对');
    @unlink($file);
    remoteRespond(200, '配对已结束');
}

remoteRespond(404, '未知操作');

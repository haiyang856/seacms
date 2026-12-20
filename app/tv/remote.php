<?php
/**
 * TV 手机输入适配接口。
 * 支持一次性搜索指令、登录与注册资料中继；不修改 CMS 或数据库结构。
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/php-bootstrap.php';
require_once dirname(__DIR__, 2) . '/include/session_runtime.php';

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

function remoteDanmakuOptions(string $root): array
{
    $colors = ['#FFFFFF', '#FE0302', '#FF7204', '#FFD302', '#00CD00', '#00A1D6'];
    $modes = ['right', 'top', 'bottom'];
    $file = $root . '/data/admin/dm.php';
    if (is_file($file)) {
        $dm_config = null;
        include $file;
        if (is_array($dm_config)) {
            if (!empty($dm_config['colors']) && is_array($dm_config['colors'])) $colors = $dm_config['colors'];
            if (!empty($dm_config['modes']) && is_array($dm_config['modes'])) $modes = $dm_config['modes'];
        }
    }
    $validColors = [];
    foreach ($colors as $color) {
        $color = strtoupper(trim((string)$color));
        if (preg_match('/^#[0-9A-F]{6}$/', $color)) $validColors[$color] = $color;
    }
    $validModes = array_values(array_intersect(['right', 'top', 'bottom'], array_map('strval', $modes)));
    return [
        'colors' => array_values($validColors) ?: ['#FFFFFF'],
        'modes' => $validModes ?: ['right']
    ];
}

function remoteCaptchaEnabled(string $root): bool
{
    $configFile = $root . '/data/config.cache.inc.php';
    if (!is_file($configFile)) return false;
    $cfg_feedback_ck = 0;
    include $configFile;
    return intval($cfg_feedback_ck) === 1;
}

function remoteRegVerifyChannels(string $root): array
{
    $config = $root . '/include/messaging/config.php';
    if (!is_file($config)) return ['sms' => false, 'email' => false];
    if (!defined('sea_INC')) define('sea_INC', $root . '/include');
    if (!defined('sea_ROOT')) define('sea_ROOT', $root);
    require_once $config;
    if (!function_exists('msg_regverify_channels')) return ['sms' => false, 'email' => false];
    $channels = msg_regverify_channels();
    return ['sms' => !empty($channels['sms']), 'email' => !empty($channels['email'])];
}

function remoteFile(string $dir, string $session): string
{
    if (!preg_match('/^[a-zA-Z0-9_-]{24,80}$/', $session)) remoteRespond(400, '配对码无效');
    return $dir . '/' . hash('sha256', $session) . '.php';
}

function remoteCleanupExpired(string $dir, int $now): void
{
    $files = glob($dir . '/*') ?: [];
    foreach ($files as $file) {
        if (!is_file($file) || is_link($file)) continue;
        $name = basename($file);

        if (preg_match('/^[a-f0-9]{64}\.php$/D', $name)) {
            $status = '';
            $data = remoteRead($file, $status);
            if ($status === 'corrupt') {
                @unlink($file);
                continue;
            }
            // 文件不存在、无权读取或加锁失败时不能判定为损坏，跳过即可。
            if ($status !== 'valid' || !is_array($data)) continue;
            if (!array_key_exists('expires', $data)) {
                @unlink($file);
                continue;
            }
            $expires = $data['expires'];
            if (!is_int($expires) && !(is_string($expires) && ctype_digit($expires))) {
                @unlink($file);
                continue;
            }
            if ((int)$expires < $now) @unlink($file);
            continue;
        }

        // 仅清理当前写入逻辑遗留的临时文件，并预留 1 小时避免误删正在写入的新配对。
        if (preg_match('/^[a-f0-9]{64}\.php\.[0-9]+\.[a-f0-9]{8}\.tmp$/D', $name)) {
            $mtime = @filemtime($file);
            if ($mtime !== false && $mtime < $now - 3600) @unlink($file);
        }
    }
}

function remoteDecode(string $raw): ?array
{
    if ($raw !== '' && str_starts_with($raw, '<?php')) {
        $newline = strpos($raw, "\n");
        $raw = $newline === false ? '' : substr($raw, $newline + 1);
    }
    $data = $raw ? json_decode($raw, true) : null;
    return is_array($data) ? $data : null;
}

function remoteRead(string $file, string &$status = ''): ?array
{
    $status = 'unreadable';
    if (!is_file($file)) return null;
    $handle = @fopen($file, 'rb');
    if (!$handle) return null;
    $data = null;
    if (flock($handle, LOCK_SH)) {
        $raw = stream_get_contents($handle);
        flock($handle, LOCK_UN);
        if ($raw === false) {
            fclose($handle);
            return null;
        }
        $data = remoteDecode($raw);
        $status = is_array($data) ? 'valid' : 'corrupt';
    }
    fclose($handle);
    return $data;
}

/**
 * 在同一把文件锁内完成“读取—修改—写回”，避免手机轮询、TV 取指令和回执互相覆盖。
 *
 * @return mixed 返回更新回调的结果。
 */
function remoteUpdate(string $file, callable $update)
{
    $handle = @fopen($file, 'c+b');
    if (!$handle) remoteRespond(500, '配对状态暂不可写，请检查 app/tv/data 目录权限');
    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        remoteRespond(500, '配对状态锁定失败，请稍后重试');
    }
    $raw = (string)stream_get_contents($handle);
    $data = remoteDecode($raw);
    if (!is_array($data)) {
        flock($handle, LOCK_UN);
        fclose($handle);
        remoteRespond(410, '配对状态已损坏，请在电视上重新扫码');
    }
    $result = $update($data);
    $json = json_encode($data, JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        flock($handle, LOCK_UN);
        fclose($handle);
        remoteRespond(500, '配对状态编码失败');
    }
    $guard = "<?php http_response_code(403); exit('Forbidden'); ?>\n";
    rewind($handle);
    ftruncate($handle, 0);
    $payload = $guard . $json;
    $written = fwrite($handle, $payload);
    if ($written === false || $written !== strlen($payload) || !fflush($handle)) {
        flock($handle, LOCK_UN);
        fclose($handle);
        remoteRespond(500, '配对状态保存失败，请检查磁盘空间');
    }
    flock($handle, LOCK_UN);
    fclose($handle);
    return $result;
}

function remoteWrite(string $file, array $data): void
{
    $dir = dirname($file);
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $temp = $file . '.' . getmypid() . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $guard = "<?php http_response_code(403); exit('Forbidden'); ?>\n";
    if (@file_put_contents($temp, $guard . json_encode($data, JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
        @unlink($temp);
        remoteRespond(500, '手机输入服务暂不可写，请检查 app/tv/data 目录权限');
    }
    @chmod($temp, 0640);
    if (!@rename($temp, $file)) {
        @unlink($temp);
        remoteRespond(500, '配对文件创建失败，请稍后重试');
    }
}

if ($action === 'create' && $method === 'POST') {
    if (!is_dir($storageDir) && !@mkdir($storageDir, 0750, true) && !is_dir($storageDir)) {
        remoteRespond(500, '无法创建配对目录');
    }
    $scope = (string)($_POST['scope'] ?? $_GET['scope'] ?? 'search');
    if (!in_array($scope, ['search', 'auth', 'danmaku', 'comment'], true)) remoteRespond(400, '配对用途无效');

    $phpSessionId = '';
    if ($scope === 'auth') {
        // 与 include/json.php 共用同一个 PHP 会话，手机验证码通过鉴权代理读取。
        if (session_status() !== PHP_SESSION_ACTIVE) sea_front_session_start();
        $phpSessionId = session_id() ?: '';
    }

    $session = remoteToken(24);
    $tvToken = remoteToken(32);
    $phoneToken = remoteToken(32);
    $now = time();
    $distEnabled = false;
    $captchaEnabled = false;
    $regSms = false;
    $regMail = false;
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
        $regChannels = remoteRegVerifyChannels($root);
        $regSms = $regChannels['sms'];
        $regMail = $regChannels['email'];
    }
    remoteCleanupExpired($storageDir, $now);
    remoteWrite($storageDir . '/' . hash('sha256', $session) . '.php', [
        'session' => $session,
        'scope' => $scope,
        'pool' => in_array($scope, ['danmaku', 'comment'], true) ? [
            'vid' => max(0, intval($_POST['vid'] ?? 0)),
            'source_no' => max(0, intval($_POST['source_no'] ?? 0)),
            'episode_no' => max(0, intval($_POST['episode_no'] ?? 0)),
            'episode_name' => remoteClean((string)($_POST['episode_name'] ?? ''), 80),
            'video_title' => remoteClean((string)($_POST['video_title'] ?? ''), 120)
        ] : null,
        'dist_enabled' => $distEnabled,
        'captcha_enabled' => $captchaEnabled,
        'reg_sms' => $regSms,
        'reg_mail' => $regMail,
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
        'reg_sms' => $regSms,
        'reg_mail' => $regMail,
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

if ($action === 'input' && $method === 'GET') {
    if (!$isPhone) remoteRespond(403, '仅手机端可打开输入页');
    if (!in_array($scope, ['search', 'danmaku', 'comment'], true)) remoteRespond(404, '当前配对不支持文字输入');
    $isCommentInput = $scope === 'comment';
    $isSearchInput = $scope === 'search';
    $maxLength = $isCommentInput ? 500 : ($isSearchInput ? 40 : 120);
    $minLength = $isCommentInput ? 2 : 1;
    $dmOptions = $scope === 'danmaku' ? remoteDanmakuOptions(dirname(__DIR__, 2)) : ['colors' => ['#FFFFFF'], 'modes' => ['right']];
    $inputConfig = json_encode([
        'scope' => $scope,
        'session' => $session,
        'token' => $token,
        'maxLength' => $maxLength,
        'minLength' => $minLength,
        'brand' => $remoteAppName,
        'videoTitle' => (string)($data['pool']['video_title'] ?? ''),
        'colors' => $dmOptions['colors'],
        'modes' => $dmOptions['modes']
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    header('Content-Type: text/html; charset=utf-8');
    header('X-Frame-Options: DENY');
    $remoteAppNameHtml = htmlspecialchars($remoteAppName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $pageTitle = $isSearchInput ? '搜索影片' : ($isCommentInput ? '发布视频评论' : '发布弹幕');
    $pageIntro = $isSearchInput ? '提交后电视自动搜索，并关闭扫码窗口。' : '提交后电视直接发布，并关闭扫码窗口。';
    $inputLabel = $isSearchInput ? '搜索内容' : ($isCommentInput ? '评论内容' : '弹幕内容');
    $placeholder = $isSearchInput ? '请输入片名、演员或导演' : ($isCommentInput ? '请输入评论（至少 2 个字符）' : '请输入弹幕，最多 120 个字符');
    $submitLabel = $isSearchInput ? '发送并在电视搜索' : ($isCommentInput ? '发送并直接发布评论' : '发送并直接发布弹幕');
    $privacyTip = '提交后由电视执行搜索或发布，请确认内容。电视仍会执行登录、禁言、审核和禁止词检查。';
    echo <<<HTML
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#0b0c0f"><meta name="referrer" content="no-referrer"><meta name="robots" content="noindex,nofollow">
<title>{$pageTitle} · {$remoteAppNameHtml} TV</title>
<style>
:root{color-scheme:dark;--accent:#e8b66f;--text:#f1f0ed;--muted:#92959e;--line:rgba(255,255,255,.1);--danger:#efaaa3;--ok:#9ed3b2}*{box-sizing:border-box}[hidden]{display:none!important}body{margin:0;min-height:100dvh;background:radial-gradient(circle at 50% -20%,#302719 0,#0b0c0f 46%);color:var(--text);font-family:-apple-system,BlinkMacSystemFont,"PingFang SC","Microsoft YaHei",sans-serif}main{width:min(560px,100%);margin:0 auto;padding:max(28px,env(safe-area-inset-top)) 20px max(28px,env(safe-area-inset-bottom))}.brand{color:var(--accent);font-size:13px;letter-spacing:.1em}h1{margin:24px 0 9px;font-size:28px}.intro{margin:0;color:var(--muted);font-size:14px;line-height:1.8}.context{margin-top:14px;padding:10px 13px;border:1px solid var(--line);border-radius:12px;color:#c9c7c0;background:rgba(255,255,255,.035);font-size:13px;line-height:1.6}.status{display:inline-flex;align-items:center;gap:8px;margin-top:18px;color:#b9bbc1;font-size:12px}.status i{width:7px;height:7px;border-radius:50%;background:var(--ok)}.status.error{color:var(--danger)}.status.error i{background:var(--danger)}form{margin-top:16px;padding:20px;border:1px solid var(--line);border-radius:22px;background:rgba(23,25,31,.92)}label{display:block;color:#cfd0d4;font-size:13px}textarea{width:100%;min-height:142px;margin-top:10px;padding:15px;border:1px solid rgba(255,255,255,.13);border-radius:14px;outline:none;background:#0e1014;color:var(--text);font:inherit;font-size:17px;line-height:1.7;resize:vertical}textarea:focus{border-color:var(--accent);box-shadow:0 0 0 3px rgba(232,182,111,.09)}.counter{margin-top:7px;text-align:right;color:var(--muted);font-size:12px}select{height:42px;margin-top:12px;padding:0 10px;border:1px solid var(--line);border-radius:10px;background:#0e1014;color:#fff;font:inherit}button.primary{width:100%;min-height:54px;margin-top:15px;border:0;border-radius:14px;background:var(--accent);color:#20180e;font:inherit;font-size:17px;font-weight:650}button.primary:disabled{opacity:.55}.message{min-height:24px;margin:13px 2px 0;color:var(--accent);font-size:14px;line-height:1.6}.message.error{color:var(--danger)}.tips{margin-top:18px;color:var(--muted);font-size:12px;line-height:1.9}.expired{display:none;margin-top:18px;padding:16px;border-radius:14px;background:rgba(239,143,134,.08);color:var(--danger);font-size:14px;line-height:1.7}
.relay-note{display:flex;gap:9px;margin-top:14px;padding:11px 12px;border:1px solid rgba(232,182,111,.18);border-radius:12px;background:rgba(232,182,111,.06);color:#c9bda8;font-size:12px;line-height:1.7}.relay-note:before{content:"TV";flex:0 0 auto;color:var(--accent);font-size:10px;font-weight:700;letter-spacing:.08em}
.dm-options{display:flex;flex-direction:column;gap:15px;margin-top:17px;padding-top:16px;border-top:1px solid var(--line)}.dm-fieldset{min-width:0;margin:0;padding:0;border:0}.dm-fieldset legend{display:flex;justify-content:space-between;width:100%;margin-bottom:9px;padding:0;color:#d6d7db;font-size:13px;font-weight:600}.dm-fieldset legend small{color:var(--muted);font-size:11px;font-weight:400}.dm-mode-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}.dm-mode-option{display:flex;align-items:center;justify-content:center;gap:6px;min-height:48px;padding:7px 5px;border:1px solid rgba(255,255,255,.11);border-radius:12px;background:#101217;color:#9ca1ab;font:inherit;font-size:13px}.dm-mode-option.is-selected{border-color:rgba(232,182,111,.55);background:rgba(232,182,111,.1);color:#f2cf96}.dm-color-grid{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:8px}.dm-color-option{display:grid;place-items:center;min-width:0;min-height:46px;padding:4px;border:1px solid transparent;border-radius:12px;background:rgba(255,255,255,.035)}.dm-color-option.is-selected{border-color:var(--swatch);background:rgba(255,255,255,.07);box-shadow:0 0 0 1px var(--swatch) inset}.dm-color-swatch{display:grid;place-items:center;width:27px;height:27px;border-radius:50%;background:var(--swatch);box-shadow:0 0 0 1px rgba(255,255,255,.2) inset}.dm-color-swatch svg{width:16px;height:16px;fill:none;stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round}.dm-color-swatch svg.is-light{stroke:#17191f}.dm-color-swatch svg.is-dark{stroke:#fff}
body.keyboard-open textarea,body.keyboard-open input,body.keyboard-open button{scroll-margin-block:16px}
body.keyboard-open main{padding-top:max(12px,env(safe-area-inset-top));padding-bottom:calc(24px + var(--remote-keyboard-inset, 42vh) + env(safe-area-inset-bottom))}
body.keyboard-open .brand,body.keyboard-open .intro,body.keyboard-open .context,body.keyboard-open .status,body.keyboard-open .tips{display:none}
body.keyboard-open h1{margin:10px 0 0;font-size:22px}
body.keyboard-open form{margin-top:12px;padding:16px}
body.keyboard-open textarea{min-height:112px;max-height:30dvh;resize:none}
body.keyboard-open .message{min-height:0;margin-top:9px}
body.keyboard-open .relay-note,body.keyboard-open .dm-options{display:none}
@media(max-width:380px){body.keyboard-open form{padding:13px}}
</style>
</head>
<body><main>
<div class="brand">▶ {$remoteAppNameHtml} TV / 手机输入</div>
<h1>{$pageTitle}</h1><p class="intro">{$pageIntro}</p>
<div class="context" id="context" hidden></div>
<div class="status" id="status"><i></i><span id="status-text">已连接电视</span></div>
<form id="input-form">
<label for="text">{$inputLabel}</label>
<textarea id="text" maxlength="{$maxLength}" placeholder="{$placeholder}" autocomplete="off"></textarea>
<div class="counter"><span id="count">0</span> / {$maxLength}</div>
<div class="relay-note">手机提交后由电视自动执行</div>
<div class="dm-options" id="dm-options" hidden>
  <fieldset class="dm-fieldset">
    <legend><span>弹幕类型</span><small id="dm-mode-hint">从右向左滚动</small></legend>
    <div class="dm-mode-grid" id="dm-modes" role="group" aria-label="弹幕类型"></div>
  </fieldset>
  <fieldset class="dm-fieldset">
    <legend><span>文字颜色</span><small id="dm-color-name">白色</small></legend>
    <div class="dm-color-grid" id="dm-colors" role="group" aria-label="弹幕文字颜色"></div>
  </fieldset>
</div>
<button class="primary" id="send" type="submit">{$submitLabel}</button>
<p class="message" id="message" role="status"></p>
</form>
<div class="tips">{$privacyTip}配对 10 分钟后失效。</div>
<div class="expired" id="expired"></div>
</main>
<script>
(() => {
  const config = {$inputConfig};
  const $ = id => document.getElementById(id);
  let alive = true, sending = false;
  let selectedMode = 'right', selectedColor = '#FFFFFF';
  const modeOptions = [
    { value: 'right', label: '滚动', hint: '从右向左滚动' },
    { value: 'top', label: '顶部', hint: '固定在屏幕顶部' },
    { value: 'bottom', label: '底部', hint: '固定在屏幕底部' }
  ];
  const colorNames = { '#FFFFFF': '白色', '#FE0302': '红色', '#FF7204': '橙色', '#FFD302': '黄色', '#00CD00': '绿色', '#00A1D6': '蓝色' };
  const chars = value => Array.from(String(value || '')).length;
  function lightColor(hex) {
    const value = hex.slice(1);
    const channels = [0, 2, 4].map(start => parseInt(value.slice(start, start + 2), 16) / 255);
    const linear = channels.map(v => v <= .04045 ? v / 12.92 : Math.pow((v + .055) / 1.055, 2.4));
    return .2126 * linear[0] + .7152 * linear[1] + .0722 * linear[2] > .42;
  }
  function renderDanmakuOptions() {
    if (config.scope !== 'danmaku') return;
    $('dm-options').hidden = false;
    const allowedModes = modeOptions.filter(item => (config.modes || []).includes(item.value));
    if (!allowedModes.length) allowedModes.push(modeOptions[0]);
    if (!allowedModes.some(item => item.value === selectedMode)) selectedMode = allowedModes[0].value;
    $('dm-modes').style.gridTemplateColumns = `repeat(\${allowedModes.length}, minmax(0, 1fr))`;
    $('dm-modes').innerHTML = allowedModes.map(item => `<button type="button" class="dm-mode-option\${selectedMode === item.value ? ' is-selected' : ''}" data-mode="\${item.value}" aria-pressed="\${selectedMode === item.value}">\${item.label}</button>`).join('');
    const colors = [...new Set((config.colors || []).map(color => String(color).toUpperCase()).filter(color => /^#[0-9A-F]{6}$/.test(color)))];
    if (!colors.length) colors.push('#FFFFFF');
    selectedColor = colors.includes(selectedColor) ? selectedColor : colors[0];
    $('dm-colors').innerHTML = colors.map(color => {
      const selected = selectedColor === color;
      const name = colorNames[color] || color;
      return `<button type="button" class="dm-color-option\${selected ? ' is-selected' : ''}" data-color="\${color}" style="--swatch:\${color}" aria-label="\${name}" aria-pressed="\${selected}"><span class="dm-color-swatch">\${selected ? `<svg class="\${lightColor(color) ? 'is-light' : 'is-dark'}" viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12.5 4.3 4.3L19 7"/></svg>` : ''}</span></button>`;
    }).join('');
    $('dm-mode-hint').textContent = allowedModes.find(item => item.value === selectedMode)?.hint || '';
    $('dm-color-name').textContent = colorNames[selectedColor] || selectedColor;
    $('dm-modes').querySelectorAll('button').forEach(button => button.addEventListener('click', () => { selectedMode = button.dataset.mode; renderDanmakuOptions(); }));
    $('dm-colors').querySelectorAll('button').forEach(button => button.addEventListener('click', () => { selectedColor = button.dataset.color; renderDanmakuOptions(); }));
  }
  renderDanmakuOptions();
  function newMessageId() {
    const bytes = new Uint8Array(16);
    if (window.crypto && crypto.getRandomValues) crypto.getRandomValues(bytes);
    else for (let i = 0; i < bytes.length; i++) bytes[i] = Math.floor(Math.random() * 256);
    return Array.from(bytes, value => value.toString(16).padStart(2, '0')).join('');
  }
  function setStatus(text, error) { $('status-text').textContent = text; $('status').classList.toggle('error', !!error); }
  function message(text, error) { $('message').textContent = text || ''; $('message').className = 'message' + (error ? ' error' : ''); }
  function expired(text) {
    alive = false; sending = false; $('send').disabled = true; $('text').disabled = true;
    $('expired').style.display = 'block'; $('expired').textContent = text || '配对已失效，请在电视上重新扫码。'; setStatus('配对已失效', true);
  }
  function endpoint(action) {
    const url = new URL('./remote.php', location.href);
    url.searchParams.set('action', action); url.searchParams.set('session', config.session); url.searchParams.set('token', config.token); return url;
  }
  async function request(action, options = {}, attempts = 2) {
    let lastError = null;
    for (let attempt = 0; attempt <= attempts; attempt++) {
      const controller = new AbortController();
      const timeout = setTimeout(() => controller.abort(), 9000);
      try {
        const response = await fetch(endpoint(action), { credentials: 'same-origin', cache: 'no-store', ...options, signal: controller.signal });
        const raw = await response.text();
        let data = null;
        try { data = JSON.parse(raw); } catch (_) {}
        if (!data) {
          const err = new Error('服务器响应不完整');
          err.retryable = true;
          throw err;
        }
        if ([403, 410].includes(data.code)) { expired(data.msg); throw new Error(data.msg); }
        if (data.code !== 200) {
          const err = new Error(data.msg || '请求失败');
          err.retryable = data.code >= 500;
          throw err;
        }
        return data.data;
      } catch (error) {
        lastError = error;
        const retryable = error.retryable !== undefined
          ? error.retryable
          : (error.name === 'AbortError' || error instanceof TypeError || /fetch|abort|timeout|network|网络|响应不完整/i.test(error.message || ''));
        if (!retryable) throw error;
        if (attempt < attempts) await new Promise(resolve => setTimeout(resolve, 650 * (attempt + 1)));
      } finally {
        clearTimeout(timeout);
      }
    }
    const networkError = new Error('网络连接不稳定，文字暂时无法送达');
    networkError.network = true;
    networkError.cause = lastError;
    throw networkError;
  }
  const viewport = window.visualViewport;
  const coarsePointer = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
  let revealTimer = 0;
  function activeTextInput() {
    return document.activeElement === $('text') && !$('text').disabled ? $('text') : null;
  }
  function revealActiveInput() {
    if (!['comment', 'danmaku'].includes(config.scope)) return;
    const input = activeTextInput();
    if (!input) return;
    const top = viewport ? viewport.offsetTop : 0;
    const bottom = top + (viewport ? viewport.height : window.innerHeight);
    const inputRect = input.getBoundingClientRect();
    const sendRect = $('send').getBoundingClientRect();
    const groupTop = inputRect.top - 12;
    const groupBottom = Math.max(inputRect.bottom, sendRect.bottom) + 18;
    if (groupBottom > bottom - 12) window.scrollBy({ top: groupBottom - bottom + 24, behavior: 'auto' });
    else if (groupTop < top + 12) window.scrollBy({ top: groupTop - top - 16, behavior: 'auto' });
  }
  function syncKeyboardLayout() {
    if (!['comment', 'danmaku'].includes(config.scope)) return;
    const input = activeTextInput();
    const keyboardInset = viewport ? Math.max(0, window.innerHeight - viewport.height) : 0;
    const resizedByKeyboard = keyboardInset > 100;
    document.body.classList.toggle('keyboard-open', !!input && (coarsePointer || resizedByKeyboard));
    if (input && keyboardInset > 8) document.documentElement.style.setProperty('--remote-keyboard-inset', Math.round(keyboardInset) + 'px');
    else document.documentElement.style.removeProperty('--remote-keyboard-inset');
    if (input) revealActiveInput();
  }
  function scheduleReveal() {
    requestAnimationFrame(syncKeyboardLayout);
    clearTimeout(revealTimer);
    revealTimer = setTimeout(syncKeyboardLayout, 260);
    setTimeout(revealActiveInput, 620);
  }
  $('text').addEventListener('focus', scheduleReveal);
  $('text').addEventListener('blur', () => setTimeout(syncKeyboardLayout, 80));
  if (viewport) {
    viewport.addEventListener('resize', scheduleReveal);
    viewport.addEventListener('scroll', syncKeyboardLayout);
  }
  window.addEventListener('orientationchange', scheduleReveal);
  $('text').addEventListener('input', () => { $('count').textContent = chars($('text').value); revealActiveInput(); });
  if (config.videoTitle) { $('context').hidden = false; $('context').textContent = config.videoTitle; }
  $('input-form').addEventListener('submit', async event => {
    event.preventDefault();
    if (sending || !alive) return;
    const text = $('text').value.trim();
    if (chars(text) < config.minLength) {
      message(config.scope === 'search' ? '请输入搜索内容' : config.scope === 'comment' ? '评论至少需要 2 个字符' : '请输入弹幕内容', true);
      return;
    }
    if (chars(text) > config.maxLength) { message('内容超过长度限制', true); return; }
    sending = true;
    $('send').disabled = true;
    $('send').textContent = '正在提交到电视…';
    message('正在等待电视执行…', false);
    setStatus('正在连接电视');
    try {
      const body = new URLSearchParams({ text, client_msg_id: newMessageId() });
      if (config.scope === 'danmaku') {
        body.set('mode', selectedMode);
        body.set('color', selectedColor);
        body.set('size', 'normal');
      }
      await request('send', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' }, body });
      message('指令已送达电视，电视将自动执行并关闭扫码窗口。', false);
      setStatus('已送达电视');
    } catch (error) {
      message(error.message, true);
      setStatus('发送失败，请重试', true);
    } finally {
      sending = false;
      $('send').disabled = false;
      $('send').textContent = config.submitLabel;
    }
  });
  request('status', {}, 1).then(data => {
    if (data.brand) document.title = (data.brand + ' TV / ' ) + (config.scope === 'comment' ? '评论输入' : config.scope === 'search' ? '搜索输入' : '弹幕输入');
    setStatus('已连接电视，可以输入');
  }).catch(() => {});
})();
</script>
</body></html>
HTML;
    exit;
}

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

if ($action === 'sendcode' && $method === 'POST') {
    if (!$isPhone) remoteRespond(403, '仅手机端可发送验证码');
    if ($scope !== 'auth') remoteRespond(404, '当前配对不支持发送验证码');
    $channel = strtolower(trim((string)($_POST['channel'] ?? '')));
    $target = remoteClean((string)($_POST['target'] ?? ''), 120);
    $validate = remoteClean((string)($_POST['validate'] ?? ''), 12);
    if (!in_array($channel, ['sms', 'email'], true)) remoteRespond(400, '验证码类型无效');
    $root = dirname(__DIR__, 2);
    if (!defined('sea_INC')) define('sea_INC', $root . '/include');
    if (!defined('sea_ROOT')) define('sea_ROOT', $root);
    require_once $root . '/include/state_store.php';
    require_once $root . '/include/messaging/service.php';
    // 手机端无独立会话，图形验证码答案保存在电视端配对会话中。
    // 先校验图形验证码，避免未验证请求探测开关、账号是否存在或触发发送。
    $sid = (string)($data['php_session_id'] ?? '');
    if ($sid === '' || !preg_match('/^[a-zA-Z0-9,-]{16,128}$/', $sid)) {
        remoteRespond(400, '验证码会话无效，请在电视上重新扫码');
    }
    ini_set('session.use_cookies', '0');
    header_register_callback(static function (): void {
        header_remove('Set-Cookie');
    });
    sea_session_configure(SEA_SESSION_FRONT_NAME);
    session_id($sid);
    if (!@session_start()) {
        remoteRespond(400, '验证码会话无效，请在电视上重新扫码');
    }
    $expect = isset($_SESSION['sea_ckstr']) ? strtolower(trim((string)$_SESSION['sea_ckstr'])) : '';
    unset($_SESSION['sea_ckstr'], $_SESSION['sea_ckstr_last']);
    session_write_close();
    if ($expect === '' || $validate === '' || !hash_equals($expect, strtolower($validate))) {
        remoteRespond(400, '图形验证码不正确');
    }
    if (!msg_regverify_on($channel)) {
        remoteRespond(400, $channel === 'sms' ? '短信注册验证未启用' : '邮件注册验证未启用');
    }
    if ($channel === 'sms') {
        if (!msg_sms_enabled()) remoteRespond(400, '短信通道未启用');
    } else {
        if (!msg_mail_enabled()) remoteRespond(400, '邮件通道未启用');
        if (trim((string)msg_cfg('smtpserver')) === '' || trim((string)msg_cfg('smtpusermail')) === '') {
            remoteRespond(400, '邮件通道未配置');
        }
    }
    if (!isset($GLOBALS['dsql']) || !is_object($GLOBALS['dsql'])) {
        require_once $root . '/data/common.inc.php';
        require_once $root . '/include/common.func.php';
        require_once $root . '/include/sql.class.php';
    }
    global $dsql;
    if ($channel === 'sms') {
        if (!preg_match('/^1[3-9]\d{9}$/', $target)) remoteRespond(400, '手机号格式不正确');
        $t = $dsql->realescape($target);
        $row = $dsql->GetOne("SELECT id FROM sea_member WHERE phone='$t'");
        if (is_array($row)) remoteRespond(400, '该账号已注册');
    } else {
        if (!filter_var($target, FILTER_VALIDATE_EMAIL)) remoteRespond(400, '邮箱格式不正确');
        $t = $dsql->realescape($target);
        $row = $dsql->GetOne("SELECT id FROM sea_member WHERE email='$t'");
        if (is_array($row)) remoteRespond(400, '该账号已注册');
    }
    $GLOBALS['cfg_webname'] = $remoteAppName;
    $result = msg_send_verification('register', $channel, $target, 0);
    if (empty($result['ok'])) {
        switch ((string)($result['code'] ?? '')) {
            case 'INTERVAL':
                remoteRespond(429, '请求过于频繁，请稍后再试');
                break;
            case 'LIMIT':
                remoteRespond(429, '操作过于频繁，请稍后再试');
                break;
            case 'BAD_TARGET':
            case 'PARAM':
                remoteRespond(400, '参数错误');
                break;
            case 'CONFIG':
                remoteRespond(400, '通道未配置');
                break;
            default:
                remoteRespond(400, '验证码发送失败，请稍后重试');
        }
    }
    remoteRespond(200, '验证码已发送', [
        'interval' => intval($result['interval']),
        'expire' => intval($result['ttl']),
        'masked' => msg_mask_target($target, $channel)
    ]);
}

if ($action === 'status' && $method === 'GET') {
    if ($isPhone) {
        if (in_array($scope, ['danmaku', 'comment'], true)) {
            // 结果保留到下一条指令发送，手机轮询重试不会因一次响应丢失而永远等待。
            $result = $data['result'] ?? null;
        } else {
            $result = remoteUpdate($file, static function (array &$current): ?array {
                return $current['result'] ?? null;
            });
            if (is_array($result) && !empty($result['ok'])) @unlink($file);
        }
        if (!in_array($scope, ['danmaku', 'comment'], true) && is_file($file) === false) {
            remoteRespond(200, 'ok', ['expires_in' => 0, 'sent' => false, 'result' => $result]);
        }
        remoteRespond(200, 'ok', [
            'expires_in' => max(0, (int)$data['expires'] - time()),
            'sent' => !empty($data['command']),
            'result' => $result,
            'dist_enabled' => !empty($data['dist_enabled']),
            'captcha_enabled' => !empty($data['captcha_enabled']),
            'reg_sms' => !empty($data['reg_sms']),
            'reg_mail' => !empty($data['reg_mail']),
            'pool' => $data['pool'] ?? null,
            'brand_name' => $remoteAppName
        ]);
    }
    if (!$isTv) remoteRespond(403, '仅电视端可读取指令');
    $command = remoteUpdate($file, static function (array &$current) {
        $pending = $current['command'] ?? null;
        if ($pending !== null) $current['command'] = null;
        return $pending;
    });
    remoteRespond(200, 'ok', ['command' => $command, 'expires_in' => max(0, (int)$data['expires'] - time())]);
}

if ($action === 'send' && $method === 'POST') {
    if (!$isPhone) remoteRespond(403, '仅手机端可提交内容');
    $mode = (string)($_POST['mode'] ?? '');
    $isTextInput = in_array($scope, ['search', 'danmaku', 'comment'], true);
    $clientMessageId = preg_match('/^[A-Za-z0-9_\-]{8,64}$/', (string)($_POST['client_msg_id'] ?? ''))
        ? (string)$_POST['client_msg_id']
        : remoteToken(16);
    if ($isTextInput) {
        $maxLength = $scope === 'comment' ? 500 : ($scope === 'search' ? 40 : 120);
        $text = remoteClean((string)($_POST['text'] ?? $_POST['keyword'] ?? ''), $maxLength);
        if ($text === '') {
            remoteRespond(400, $scope === 'search' ? '请输入搜索内容' : ($scope === 'comment' ? '请输入评论内容' : '请输入弹幕内容'));
        }
        if ($scope === 'danmaku') {
            $requestedMode = (string)($_POST['mode'] ?? 'right');
            if (!in_array($requestedMode, ['right', 'top', 'bottom'], true)) $requestedMode = 'right';
            $requestedColor = (string)($_POST['color'] ?? '#FFFFFF');
            if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $requestedColor)) $requestedColor = '#FFFFFF';
        }
        $command = [
            'type' => $scope,
            'payload' => [
                'text' => $text,
                'client_msg_id' => $clientMessageId,
                'vid' => max(0, intval($data['pool']['vid'] ?? 0)),
                'source_no' => max(0, intval($data['pool']['source_no'] ?? 0)),
                'episode_no' => max(0, intval($data['pool']['episode_no'] ?? 0)),
                'mode' => $requestedMode ?? 'right',
                'color' => strtoupper($requestedColor ?? '#FFFFFF'),
                'size' => 'normal'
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
            'sms_code' => remoteClean((string)($_POST['sms_code'] ?? ''), 12),
            'email_code' => remoteClean((string)($_POST['email_code'] ?? ''), 12),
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
        $command = ['type' => 'auth', 'payload' => $payload];
    }
    $sendResult = remoteUpdate($file, static function (array &$current) use ($command, $isTextInput) {
        // 扫码动作允许新指令覆盖尚未取走的旧指令；TV 按顺序执行搜索或发布。
        $current['command'] = $command;
        if ($isTextInput) $current['text_revision'] = (int)($current['text_revision'] ?? 0) + 1;
        else $current['result'] = null;
        $current['updated'] = time();
        return ['command' => $command];
    });
    $responseData = ['sent' => true, 'command' => $sendResult['command']];
    if ($scope === 'search') $responseData['keyword'] = $sendResult['command']['payload']['text'] ?? '';
    remoteRespond(200, $isTextInput ? '指令已发送到电视' : '已发送到电视', $responseData);
}

if ($action === 'result' && $method === 'POST') {
    if (!$isTv) remoteRespond(403, '仅电视端可回传执行结果');
    $ok = (string)($_POST['ok'] ?? '0') === '1';
    $message = remoteClean((string)($_POST['message'] ?? ''), 160);
    $clientMessageId = preg_match('/^[A-Za-z0-9_\-]{8,64}$/', (string)($_POST['client_msg_id'] ?? ''))
        ? (string)$_POST['client_msg_id']
        : '';
    $now = time();
    remoteUpdate($file, static function (array &$current) use ($ok, $message, $clientMessageId, $now) {
        $activeId = (string)($current['active_message_id'] ?? '');
        $lastId = (string)($current['last_message_id'] ?? '');
        $expectedId = $activeId !== '' ? $activeId : $lastId;
        if ($clientMessageId !== '' && $expectedId !== '' && !hash_equals($expectedId, $clientMessageId)) return;
        $current['result'] = ['ok' => $ok, 'message' => $message, 'time' => $now, 'client_msg_id' => $clientMessageId];
        $current['active_message_id'] = '';
        $current['active_started'] = 0;
        if ($ok) $current['expires'] = min((int)$current['expires'], $now + 120);
    });
    remoteRespond(200, '结果已回传');
}

if ($action === 'destroy' && $method === 'POST') {
    if (!$isTv) remoteRespond(403, '仅电视端可结束配对');
    @unlink($file);
    remoteRespond(200, '配对已结束');
}

remoteRespond(404, '未知操作');

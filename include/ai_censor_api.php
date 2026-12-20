<?php
/**
 * 前台提交内容实时合规检测接口
 *
 * POST: scene=comment|newscomment|gbook|err  content=用户正文
 * 返回: {"ok":1,"bad":0|1,"ticket":"...","ts":1234567890}
 *
 * 仅在后台「前台提交实时合规检测」开关开启时启用；
 * 仅接受同源 POST，并按 IP+会话做频率限制；
 * 仅 bad=0 签发一次性票据（绑定内容哈希/scene/ts/nonce）；
 * AI 超时/异常时一律放行（fail-open），避免阻断正常用户。
 */
@ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);

if (session_status() === PHP_SESSION_NONE) {
    require_once __DIR__ . '/session_runtime.php';
    sea_front_session_start();
}
require_once(dirname(__FILE__).'/common.php');
require_once(sea_INC.'/ai.php');

header('Content-Type: application/json; charset=utf-8');

if(($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST')
{
	http_response_code(405);
	header('Allow: POST');
	echo json_encode(array('ok'=>0, 'error'=>'请求方式不正确'), JSON_UNESCAPED_UNICODE);
	exit;
}

// 同源校验：浏览器提供的 Origin/Referer 必须指向当前站点
$expectedHost = preg_replace('/:\d+$/', '', strtolower((string)($_SERVER['HTTP_HOST'] ?? '')));
foreach(array('HTTP_ORIGIN', 'HTTP_REFERER') as $h)
{
	if(!empty($_SERVER[$h]))
	{
		$actualHost = strtolower((string)parse_url((string)$_SERVER[$h], PHP_URL_HOST));
		if($actualHost !== '' && $actualHost !== $expectedHost)
		{
			http_response_code(403);
			echo json_encode(array('ok'=>0, 'error'=>'非法来源'), JSON_UNESCAPED_UNICODE);
			exit;
		}
	}
}

if(!ai_input_censor_enabled())
{
	echo json_encode(array('ok'=>1, 'bad'=>0, 'off'=>1, 'ticket'=>'', 'ts'=>0), JSON_UNESCAPED_UNICODE);
	exit;
}

// IP + 会话双重频率限制（统一状态存储：Redis 优先、MySQL 兜底）
$censorIp = function_exists('GetIP') ? GetIP() : (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
$censorSid = session_id();
$censorIpOk = sea_state_window_hit('ai_censor:ip:' . $censorIp, 30, 60);
$censorSessOk = sea_state_window_hit('ai_censor:sess:' . $censorSid, 20, 60);
if(!$censorIpOk || !$censorSessOk)
{
	http_response_code(429);
	echo json_encode(array('ok'=>0, 'error'=>'请求过于频繁，请稍后再试'), JSON_UNESCAPED_UNICODE);
	exit;
}

$scene   = isset($_POST['scene']) ? $_POST['scene'] : (isset($_GET['scene']) ? $_GET['scene'] : '');
$content = isset($_POST['content']) ? $_POST['content'] : (isset($_GET['content']) ? $_GET['content'] : '');
$content = is_string($content) ? mb_substr(trim($content), 0, 1500, 'UTF-8') : '';

$result = ai_input_censor_api_check($content, $scene);
echo json_encode($result, JSON_UNESCAPED_UNICODE);

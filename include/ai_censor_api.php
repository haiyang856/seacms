<?php
/**
 * 前台提交内容实时合规检测接口
 *
 * POST: scene=comment|newscomment|gbook|err  content=用户正文
 * 返回: {"ok":1,"bad":0|1,"ticket":"...","ts":1234567890}
 *
 * 仅在后台「前台提交实时合规检测」开关开启时启用；
 * 不做独立限流，提交频率由各入口已有的提交间隔限制控制；
 * AI 超时/异常时一律放行（fail-open），避免阻断正常用户。
 */
@ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);

if(session_status() === PHP_SESSION_NONE) session_start();
require_once(dirname(__FILE__).'/common.php');
require_once(sea_INC.'/ai.php');

header('Content-Type: application/json; charset=utf-8');

if(!ai_input_censor_enabled())
{
	echo json_encode(array('ok'=>1, 'bad'=>0, 'off'=>1, 'ticket'=>'', 'ts'=>0), JSON_UNESCAPED_UNICODE);
	exit;
}

$scene   = isset($_POST['scene']) ? $_POST['scene'] : (isset($_GET['scene']) ? $_GET['scene'] : '');
$content = isset($_POST['content']) ? $_POST['content'] : (isset($_GET['content']) ? $_GET['content'] : '');
$content = is_string($content) ? mb_substr(trim($content), 0, 1500, 'UTF-8') : '';

$result = ai_input_censor_api_check($content, $scene);
echo json_encode($result, JSON_UNESCAPED_UNICODE);

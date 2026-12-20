<?php 
require_once("../../include/common.php");
require_once(sea_INC.'/main.class.php');
require_once(sea_INC."/filter.inc.php");
require_once(sea_INC.'/ai.php');
require_once(sea_INC.'/interaction.php');
if(!isset($action))
{
	$action = '';
}

// 评论写操作：校验来源（若浏览器提供）与会话 CSRF 令牌。
$commentExpectedHost = preg_replace('/:\d+$/', '', strtolower((string)($_SERVER['HTTP_HOST'] ?? '')));
foreach (array('HTTP_ORIGIN', 'HTTP_REFERER') as $commentOriginHeader) {
	if (!empty($_SERVER[$commentOriginHeader])) {
		$commentActualHost = strtolower((string)parse_url((string)$_SERVER[$commentOriginHeader], PHP_URL_HOST));
		if ($commentActualHost !== '' && $commentActualHost !== $commentExpectedHost) {
			http_response_code(403);
			exit('Invalid origin');
		}
	}
}
if (in_array($action, array('send', '2', '3', 'checkcaptcha'), true)) {
	$cookieCommentToken = sea_member_csrf_cookie_token('sea_comment_csrf');
	if (session_status() === PHP_SESSION_ACTIVE) {
		$expectedCommentCsrf = isset($_SESSION['comment_csrf_token']) ? (string)$_SESSION['comment_csrf_token'] : $cookieCommentToken;
	} else {
		$expectedCommentCsrf = $cookieCommentToken;
	}
	$commentCsrf = (string)($_POST['csrf_token'] ?? $_GET['csrf_token'] ?? '');
	if ($expectedCommentCsrf === '' || !hash_equals($expectedCommentCsrf, $commentCsrf)) {
		http_response_code(403);
		exit('Invalid CSRF token');
	}
	// 令牌校验通过后再按需启动会话，避免无效请求创建会话文件
	if (session_status() !== PHP_SESSION_ACTIVE) {
		sea_front_session_start();
	}
	if (empty($_SESSION['comment_csrf_token'])) {
		$_SESSION['comment_csrf_token'] = $expectedCommentCsrf;
	}
	sea_member_csrf_persist('comment_csrf_token', 'sea_comment_csrf');
}

// 评论/新闻评论验证码 AJAX 预校验：不销毁验证码，仅返回校验结果
if ($action === 'checkcaptcha') {
	header('Content-Type: application/json; charset=utf-8');
	header('Cache-Control: no-store');
	if ($cfg_feedback_ck == '1') {
		$validate = isset($_POST['captcha']) && is_string($_POST['captcha']) ? strtolower(trim($_POST['captcha'])) : '';
		if (!SeaCheckVdValue($validate)) {
			echo json_encode(array('ok'=>0, 'msg'=>'验证码错误！'), JSON_UNESCAPED_UNICODE);
			exit();
		}
	}
	echo json_encode(array('ok'=>1), JSON_UNESCAPED_UNICODE);
	exit();
}

$ischeck = 1;
$publishHidden = ci_config('comment_publish_hidden', 0) ? 1 : 0;
$hiddenReason = $publishHidden ? '评论发布后默认隐藏' : '';

$id = (isset($gid) && is_numeric($gid)) ? $gid : 0;
$itype = (isset($ctype) && is_numeric($ctype)) ? $ctype : 0;
$cparent = (isset($cparent) && is_numeric($cparent)) ? $cparent : 0;

if(empty($id))
{
	echo "err";
	exit();
}



if($action=='send')
{
	
	$uid = intval($_SESSION['sea_user_id'] ?? 0);
	$commentGate = ci_comment_can_publish($uid);
	if (empty($commentGate['ok'])) {
		echo "<script>alert(" . json_encode($commentGate['msg'], JSON_UNESCAPED_UNICODE) . ");</script>";
		exit();
	}
	$validate = isset($captcha) && is_string($captcha) ? strtolower(trim($captcha)) : '';
	if($cfg_feedback_ck=='1')
	{
		$vdOk = SeaCheckVdValue($validate);
		// 验证码使用一次后立即销毁，防止重复使用
		ResetVdValue();
		if(!$vdOk)
		{
			echo "<script>alert('验证码错误！');</script>";
			exit();
		}
	}
	$tmpname = empty($tmpname) ? '' : $tmpname;
	$ip = GetIP();
	$dtime = time();
	$msg = $talkwhat ?? '';
	//检查评论间隔时间；
	if(!empty($cfg_comment_times))
	{
		$row = $dsql->GetOne("SELECT dtime FROM `sea_comment` WHERE `ip` = '$ip' ORDER BY `id` desc ");
		if(is_array($row) && $dtime - $row['dtime'] < $cfg_comment_times)
		{
			echo "<script>alert('评论太快，请休息一下再来评论！');</script>";
			exit();
		}
	}
		//检查留言IP
	/*if(!empty($cfg_banIPS))
	{
		$myarr = explode ('|',$cfg_banIPS);
		for($i=0;$i<count($myarr);$i++)
		{
			if($ip==$myarr[$i])
			{
			echo "<script>alert('您所在的IP不能评论！');</script>";
			exit();
			}
		}
		
	}*/
	$msgRaw = trim(unescape((string)$msg));
	$msgLen = mb_strlen($msgRaw, 'UTF-8');
	if($msgLen < 2)
	{
		echo "<script>alert('评论内容至少需要 2 个字符！');</script>";
		exit();
	}
	if($msgLen > 500)
	{
		echo "<script>alert('评论内容不能超过500字！');</script>";
		exit();
	}
	$msg = cn_substrR(TrimMsg($msgRaw),500);
	$tmpname = cn_substrR(HtmlReplace(unescape($tmpname),2),20);
	$tmpname = _Replace_Badword($tmpname);
	//检查禁止词语
	if(!empty($cfg_banwords))
	{
		$myarr = explode ('|',$cfg_banwords);
		for($i=0;$i<count($myarr);$i++)
		{
			$userisok = strpos($tmpname, $myarr[$i]);
			$msgisok = strpos($msg, $myarr[$i]);
			if(is_int($userisok)||is_int($msgisok))
			{
			echo "<script>alert('您发表的评论中有禁用词语！');</script>";
			exit();
			}
		}
		
	}
	//保存评论内容

	$muteCheck = ci_assert_can_publish($uid);
	if (empty($muteCheck['ok'])) {
		echo "<script>alert(" . json_encode($muteCheck['msg'], JSON_UNESCAPED_UNICODE) . ");</script>";
		exit();
	}
	$tmpname = addslashes(cn_substr(RemoveXSS(stripslashes((string)($_SESSION['sea_user_name'] ?? ''))),20));
	if($msg!='')
	{
		$msg = _Replace_Badword($msg);
		$msg = ci_filter_words($msg);
		// 前台提交实时合规检测（后台开关开启时生效；票据有效则直接放行）
		$aiRawText = isset($_POST['talkwhat']) ? trim($_POST['talkwhat']) : $msg;
		if(!ai_input_censor_guard($aiRawText, $itype == 1 ? 'newscomment' : 'comment', $_POST['ai_ticket'] ?? '', $_POST['ai_ts'] ?? 0))
		{
			echo "<script>alert('检测到不合规内容！');</script>";
			exit();
		}
		$inquery = "INSERT INTO `sea_comment`(`v_id`,`uid`,`username`,`ip`,`ischeck`,`report_hidden`,`hidden_reason`,`reply`,`agree`,`anti`,`dtime`,`msg`,`m_type`) VALUES ('$id','$uid','$tmpname','$ip',$ischeck,$publishHidden,'$hiddenReason',$cparent,0,0,'$dtime','$msg','$itype'); ";
		$rs = $dsql->ExecuteNoneQuery($inquery);
		if(!$rs)
		{
			// 安全:不向客户端回显数据库错误详情
			http_response_code(500);
			exit();
		}
		$newCommentId = intval($dsql->GetLastID());
		if($newCommentId > 0 && function_exists('meili_sync_comment')) meili_sync_comment($newCommentId, 'upsert');
	}
	ci_delete_comment_cache($itype, $id);
	echo "<script>parent.success();</script>";
	exit();
}elseif($action=='2' || $action=='3')
{
	// 旧版顶踩入口统一走 ci_react_comment，复用去重、切换与限频逻辑
	$uid = intval($_SESSION['sea_user_id'] ?? 0);
	$result = ci_react_comment($id, $uid, $action == '2' ? 1 : -1);
	header('Content-Type: application/json; charset=utf-8');
	if (empty($result['ok'])) {
		$code = intval($result['code'] ?? 400);
		http_response_code($code >= 400 && $code <= 599 ? $code : 400);
		echo json_encode(array('code' => $code, 'msg' => $result['msg'] ?? '操作失败'), JSON_UNESCAPED_UNICODE);
	} else {
		echo json_encode(array('code' => 200, 'msg' => $result['msg'] ?? '操作成功', 'data' => $result), JSON_UNESCAPED_UNICODE);
	}
	exit();
}

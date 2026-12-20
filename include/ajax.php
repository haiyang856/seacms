<?php
error_reporting(0);
require_once(__DIR__.'/gpc.filter.php');
  
require_once('common.php');
global $cfg_isallphp;
//备用线路配置（只读，需在“禁止数据交互”判断前返回）
if(isset($_GET['action']) && $_GET['action']==='backuplines')
{
	header('Content-Type: application/json; charset=utf-8');
	header('Cache-Control: no-store, no-cache, must-revalidate');
	header('Pragma: no-cache');
	header('Expires: 0');
	echo getBackupLinesJson();
	exit();
}
//拦截检测配置（只读，需在“禁止数据交互”判断前返回）
if(isset($_GET['action']) && $_GET['action']==='adblockconfig')
{
	header('Content-Type: application/json; charset=utf-8');
	header('Cache-Control: no-store, no-cache, must-revalidate');
	header('Pragma: no-cache');
	header('Expires: 0');
	echo getAdblockConfigJson();
	exit();
}
if($cfg_isallphp=='1'){exit();};
AjaxHead();
$action = (isset($action) && is_string($action)) ? trim($action) : '';
$id = (isset($id) && is_numeric($id)) ? $id : 0;
$id = RemoveXSS(stripslashes($id));
$id = addslashes(cn_substr($id,20));
if($action=="" or empty($action))
{
	exit();
}
$csrfWriteActions = ['digg','tread','score','diggnews','treadnews','scorenews','hit','hitnews','addfav'];
if (in_array($action, $csrfWriteActions, true)) {
	if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST' || !sea_form_csrf_check('ajax')) {
		http_response_code(403);
		exit('err');
	}
}
switch ($action) {
	case "digg":
	case "tread":
	case "score":
		echo scoreVideo($action);
	break;
	case "diggnews":
	case "treadnews":
	case "scorenews":
		echo scoreNews($action);
	break;
	case "hit":
		echo updateHit();
	break;
	case "hitnews":
		echo updateHitNews();
	break;
	case "addfav":
		echo addfav();
	break;
	case "videoscore":
	case "newsscore":
		echo getScore($action);
	break;
	case "vpingfen":
		echo vpingfen($action);
	break;
	case "npingfen":
		echo npingfen($action);
	break;
	case "member":
		echo member();
	break;
}

function getScore($operType){
	global $id,$dsql;
	if($operType=="videoscore")
	{
		$sql="select v_digg,v_tread,v_score,v_scorenum from sea_data where v_id=".$id;
		$row=$dsql->GetOne($sql);
		if(is_array($row))
		{
			$num = sea_score_effective_num($row['v_score'], $row['v_scorenum']);
			return "[".$row['v_digg'].",".$row['v_tread'].",".$row['v_score'].",".$num."]";
		}else{
			return 0;
		}
	}elseif($operType=="newsscore")
	{
		$sql="select n_digg,n_tread,n_score,n_scorenum from sea_news where n_id=".$id;
		$row=$dsql->GetOne($sql);
		if(is_array($row))
		{
			$num = sea_score_effective_num($row['n_score'], $row['n_scorenum']);
			return "[".$row['n_digg'].",".$row['n_tread'].",".$row['n_score'].",".$num."]";
		}else{
			return 0;
		}
	}else{
		return "err";
	}
}

function scoreVideo($operType){
	global $id,$dsql,$score;
	$id = intval($id);
	if($id < 1) return "err";
	$uid = isset($_SESSION['sea_user_id']) ? intval($_SESSION['sea_user_id']) : 0;
	$actor = $uid > 0 ? ('u:'.$uid) : ('ip:'.GetIP());
	$scoreVal = 0;
	if($operType=="score"){
		$scoreRaw = '';
		if(isset($_GET['score']) && is_string($_GET['score'])) $scoreRaw = trim($_GET['score']);
		elseif(isset($_POST['score']) && is_string($_POST['score'])) $scoreRaw = trim($_POST['score']);
		elseif(isset($score) && is_scalar($score)) $scoreRaw = trim((string)$score);
		if(!preg_match('/^[0-9]{1,2}$/', $scoreRaw)) return "err";
		$scoreVal = intval($scoreRaw);
		if($scoreVal < 1 || $scoreVal > 10) return "err";
	}
	if ($operType=="digg" || $operType=="tread") {
		if(!sea_state_score_claim('video_vote',$id,$actor,86400)) return "havescore";
		$field = $operType=="digg" ? 'v_digg' : 'v_tread';
		$dsql->ExecuteNoneQuery("Update `sea_data` set $field = $field + 1 where v_id=$id");
		$row = $dsql->GetOne("Select $field From `sea_data` where v_id=$id ");
		$num = is_array($row) ? intval($row[$field]) : 0;
		PutCookie("ssea2_score".$id,"ok",3600 * 24,'/');
		return $num;
	}elseif($operType=="score"){
		if(!sea_state_score_claim('video_score',$id,$actor,86400)) return "havescore";
		$dsql->ExecuteNoneQuery("Update `sea_data` set v_scorenum=CASE WHEN v_scorenum=1 AND v_score=0 THEN 1 WHEN v_scorenum=0 THEN 1 ELSE v_scorenum+1 END,v_score=v_score+".$scoreVal." where v_id=$id");
		PutCookie("ssea3_score".$id,"ok",3600 * 24,'/');
		return '';
	}else{
		return "err";
	}
}

function scoreNews($operType){
	global $id,$dsql,$score;
	$id = intval($id);
	if($id < 1) return "err";
	$uid = isset($_SESSION['sea_user_id']) ? intval($_SESSION['sea_user_id']) : 0;
	$actor = $uid > 0 ? ('u:'.$uid) : ('ip:'.GetIP());
	$scoreVal = 0;
	if($operType=="scorenews"){
		$scoreRaw = '';
		if(isset($_GET['score']) && is_string($_GET['score'])) $scoreRaw = trim($_GET['score']);
		elseif(isset($_POST['score']) && is_string($_POST['score'])) $scoreRaw = trim($_POST['score']);
		elseif(isset($score) && is_scalar($score)) $scoreRaw = trim((string)$score);
		if(!preg_match('/^[0-9]{1,2}$/', $scoreRaw)) return "err";
		$scoreVal = intval($scoreRaw);
		if($scoreVal < 1 || $scoreVal > 10) return "err";
	}
	if ($operType=="diggnews" || $operType=="treadnews") {
		if(!sea_state_score_claim('news_vote',$id,$actor,86400)) return "havescore";
		$field = $operType=="diggnews" ? 'n_digg' : 'n_tread';
		$dsql->ExecuteNoneQuery("Update `sea_news` set $field = $field + 1 where n_id=$id");
		$row = $dsql->GetOne("Select $field From `sea_news` where n_id=$id ");
		$num = is_array($row) ? intval($row[$field]) : 0;
		PutCookie("ssea2_newsscore".$id,"ok",3600 * 24,'/');
		return $num;
	}elseif($operType=="scorenews"){
		if(!sea_state_score_claim('news_score',$id,$actor,86400)) return "havescore";
		$dsql->ExecuteNoneQuery("Update `sea_news` set n_scorenum=CASE WHEN n_scorenum=1 AND n_score=0 THEN 1 WHEN n_scorenum=0 THEN 1 ELSE n_scorenum+1 END,n_score=n_score+".$scoreVal." where n_id=$id");
		PutCookie("ssea3_newsscore".$id,"ok",3600 * 24,'/');
		return '';
	}else{
		return "err";
	}
}

function updateHit(){
	global $id,$dsql;
	if($id < 1) return "err";
	$dsql->ExecuteNoneQuery("Update `sea_data` set v_hit = v_hit + 1 where v_id=$id");
	$row = $dsql->GetOne("Select v_hit,v_daytime,v_weektime,v_monthtime From `sea_data` where v_id=$id ");
	$n=time(); //当前时间
	$row=is_array($row)?$row:array(); $day=$row['v_daytime'];
	$week=$row['v_weektime'];
	$month=$row['v_monthtime'];

	if(($n-$day)<86400)
	{
		$dsql->ExecuteNoneQuery("Update `sea_data` set v_dayhit = v_dayhit + 1 where v_id=$id");
	}
	else
	{
		$dsql->ExecuteNoneQuery("Update `sea_data` set v_dayhit = 1 where v_id=$id");
		$dsql->ExecuteNoneQuery("Update `sea_data` set v_daytime = '$n' where v_id=$id");
	}

	if(($n-$week)<604800)
	{
		$dsql->ExecuteNoneQuery("Update `sea_data` set v_weekhit = v_weekhit + 1 where v_id=$id");
	}
	else
	{
		$dsql->ExecuteNoneQuery("Update `sea_data` set v_weekhit = 1 where v_id=$id");
		$dsql->ExecuteNoneQuery("Update `sea_data` set v_weektime = '$n' where v_id=$id");
	}
	
	if(($n-$month)<2592000)
	{
		$dsql->ExecuteNoneQuery("Update `sea_data` set v_monthhit = v_monthhit + 1 where v_id=$id");
	}
	else
	{
		$dsql->ExecuteNoneQuery("Update `sea_data` set v_monthhit = 1 where v_id=$id");
		$dsql->ExecuteNoneQuery("Update `sea_data` set v_monthtime = '$n' where v_id=$id");
	}
	
	if(is_array($row))
	{
		$hit=$row['v_hit'];
	}else{
		return "err";
	}
	return $hit;
}

function updateHitNews(){
	global $id,$dsql;
	if($id < 1) return "err";
	$dsql->ExecuteNoneQuery("Update `sea_news` set n_hit = n_hit + 1 where n_id=$id");
	$row = $dsql->GetOne("Select n_hit From `sea_news` where n_id=$id ");
	if(is_array($row))
	{
		$hit=$row['n_hit'];
	}else{
		return "err";
	}
	return $hit;
}

function addfav(){
	global $id,$dsql,$cfg_user;
	$uid=intval($_SESSION['sea_user_id'] ?? 0);
	if($uid < 1) return "err";
	sea_db_execute(
		"INSERT IGNORE INTO `sea_favorite`(uid,vid,kptime) VALUES(?,?,?)",
		'iii', [$uid, intval($id), time()]
	);
	return "ok";
}

function vpingfen(){
	global $id,$dsql;
	$row = $dsql->GetOne("Select v_score,v_scorenum From `sea_data` where v_id=$id ");
	$row=is_array($row)?$row:array(); $sum=floatval($row['v_score'] ?? 0);
	$num=sea_score_effective_num($sum, $row['v_scorenum'] ?? 0);
	$sc=sea_score_average($sum, $num);
	return "$num,$sum,$sc";
}

function npingfen(){
	global $id,$dsql;
	$row = $dsql->GetOne("Select n_score,n_scorenum From `sea_news` where n_id=$id ");
	$row=is_array($row)?$row:array(); $sum=floatval($row['n_score'] ?? 0);
	$num=sea_score_effective_num($sum, $row['n_scorenum'] ?? 0);
	$sc=sea_score_average($sum, $num);
	return "$num,$sum,$sc";
}
function member()
{
	global $cfg_user;
	if($cfg_user==0) return '';
	global $cfg_phpurl;
	if(!empty($_SESSION['sea_user_id'])) {
		
		$__uname = htmlspecialchars((string)($_SESSION['sea_user_name'] ?? ''), ENT_QUOTES, 'UTF-8');
		$member = "您好<font id='user_name'>".$__uname." </font>[<form method='post' action='".$cfg_phpurl."member/exit.php' style='display:inline'>".sea_form_csrf_field('logout')."<button type='submit' style='border:0;background:none;padding:0;color:inherit;cursor:pointer'>退出</button></form>] [<a href='".$cfg_phpurl."member/index.php' target='_blank'>会员中心</a>]";
	} else {
		$member = "<a href='".$cfg_phpurl."member/login.php'>登录</a> <a href='".$cfg_phpurl."member/reg.php'>注册</a>";
	}
	return $member;
}

//备用线路配置JSON（供前台自动弹窗使用）
function getBackupLinesJson()
{
	global $cfg_backup_line_enable,$cfg_backup_line_notice,$cfg_backup_line_list,$cfg_backup_line_interval,$cfg_backup_line_title;
	$enable = (isset($cfg_backup_line_enable) && $cfg_backup_line_enable=='1') ? 1 : 0;
	$interval = isset($cfg_backup_line_interval) ? intval($cfg_backup_line_interval) : 24;
	if($interval < 0) $interval = 0;
	if($interval > 8760) $interval = 8760;
	$title = (isset($cfg_backup_line_title) && trim($cfg_backup_line_title)!=='') ? $cfg_backup_line_title : '备用线路';
	$result = array(
		'enable' => $enable,
		'title' => $title,
		'notice' => isset($cfg_backup_line_notice) ? $cfg_backup_line_notice : '',
		'interval' => $interval,
		'lines'  => array()
	);
	if($enable)
	{
		$raw = isset($cfg_backup_line_list) ? str_replace('，',',',$cfg_backup_line_list) : '';
		foreach(preg_split("/\r\n|\r|\n/",$raw) as $line)
		{
			$line = trim($line);
			if($line==='') continue;
			$sep = strpos($line,',');
			if($sep===false) continue;
			$name = trim(substr($line,0,$sep));
			$url = trim(substr($line,$sep+1));
			if($url==='' || !preg_match('#^https?://[^\s]+$#i',$url)) continue;
			if($name==='') $name = $url;
			$result['lines'][] = array('name'=>$name,'url'=>$url);
			if(count($result['lines'])>=50) break;
		}
	}
	return json_encode($result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}

//拦截检测配置JSON（供前台防广告拦截提示使用）
function getAdblockConfigJson()
{
	global $cfg_adblock_enable,$cfg_adblock_mode,$cfg_adblock_title,$cfg_adblock_notice,$cfg_adblock_button,$cfg_adblock_link,$cfg_adblock_interval,$cfg_adblock_delay;
	$enable = (isset($cfg_adblock_enable) && $cfg_adblock_enable=='1') ? 1 : 0;
	$modes = array();
	$rawModes = isset($cfg_adblock_mode) ? explode(',',$cfg_adblock_mode) : array();
	foreach($rawModes as $rawMode)
	{
		$rawMode = trim($rawMode);
		if($rawMode==='banner') $rawMode = 'top';
		if(in_array($rawMode,array('top','bottom','modal'),true) && !in_array($rawMode,$modes,true)) $modes[] = $rawMode;
	}
	if(empty($modes)) $modes[] = 'top';
	$title = (isset($cfg_adblock_title) && trim($cfg_adblock_title)!=='') ? $cfg_adblock_title : '检测到广告拦截插件';
	$notice = (isset($cfg_adblock_notice) && trim($cfg_adblock_notice)!=='') ? $cfg_adblock_notice : '本站依赖广告维持运营，请关闭广告拦截插件后刷新页面。';
	$button = (isset($cfg_adblock_button) && trim($cfg_adblock_button)!=='') ? $cfg_adblock_button : '我已关闭';
	$link = isset($cfg_adblock_link) ? trim($cfg_adblock_link) : '';
	if($link!=='' && !preg_match('#^https?://[^\s]+$#i',$link)) $link = '';
	$interval = isset($cfg_adblock_interval) ? intval($cfg_adblock_interval) : 24;
	if($interval < 0) $interval = 0;
	if($interval > 8760) $interval = 8760;
	$delay = isset($cfg_adblock_delay) ? intval($cfg_adblock_delay) : 1500;
	if($delay < 500) $delay = 500;
	if($delay > 10000) $delay = 10000;
	$result = array(
		'enable' => $enable,
		'mode' => $modes[0],
		'modes' => $modes,
		'title' => $title,
		'notice' => $notice,
		'button' => $button,
		'link' => $link,
		'interval' => $interval,
		'delay' => $delay
	);
	return json_encode($result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}
?>
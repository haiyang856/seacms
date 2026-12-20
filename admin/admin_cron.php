<?php 
require_once(dirname(__FILE__)."/config.php");
CheckPurview();
if(empty($action))
{
	$action = '';
}
$showtablerow = array();

if($action=="update")
{
	$delete = isset($delete) ? $delete : array();
	$namenew = isset($namenew) && is_array($namenew) ? $namenew : array();
	$availablenew = isset($availablenew) && is_array($availablenew) ? $availablenew : array();
	if($ids = implodeids($delete)) {
		$dsql->ExecuteNoneQuery("DELETE FROM sea_crons WHERE cronid IN ($ids) AND type='user'");
	}
	if(is_array($namenew)) {
		foreach($namenew as $id => $name) {
			$dsql->ExecuteNoneQuery("UPDATE sea_crons SET name='$name',available='".(empty($availablenew[$id])?'0':$availablenew[$id])."' ".(empty($availablenew[$id]) ? ', nextrun=\'0\'' : '')." WHERE cronid='$id' AND type='user'");
		}
	}

	$sql="SELECT cronid, filename FROM sea_crons";
	$dsql->SetQuery($sql);
	$dsql->Execute('crons_list');
	while($cron = $dsql->GetObject('crons_list')) {
		$filename=(string)$cron->filename;
		if(strpos($filename,'$')!==false){$filenameArr=explode("$",$filename);$filename=$filenameArr[0];}
		if(strpos($filename,'#')!==false){$filenameArr=explode("#",$filename);$filename=$filenameArr[0];}
		if(!file_exists(sea_INC.'/crons/'.$filename)) {
			$dsql->ExecuteNoneQuery("UPDATE sea_crons SET available='0', nextrun='0' WHERE cronid='".$cron->cronid."'");
		}
	}
	updatecronscache();
	header("Location:admin_cron.php?");
	exit;
}
elseif($action=="edit")
{
	$cron = $dsql->GetOne("SELECT * FROM sea_crons WHERE cronid='$id'");
	if(!is_array($cron)){
		ShowMsg("出现错误","-1");
		exit;
	}
	if(isset($cron['type']) && $cron['type'] == 'system'){
		ShowMsg("该任务受系统设置限制，禁止编辑","admin_cron.php");
		exit;
	}
	$cron['filename'] = str_replace(array('..', '/', '\\'), array('', '', ''), $cron['filename']);
	$cronminute = $cron['minute'];
	$cron['minute'] = explode(",", $cron['minute']);
	$weekdayselect = $dayselect = $hourselect = '';
	for($i = 0; $i <= 6; $i++) {
		$weekdayselect .= "<option value=\"$i\" ".($cron['weekday'] == $i ? 'selected' : '').">".$lang['misc_cron_wesea_day_'.$i]."</option>";
	}

	for($i = 1; $i <= 31; $i++) {
		$dayselect .= "<option value=\"$i\" ".($cron['day'] == $i ? 'selected' : '').">$i 日</option>";
	}

	for($i = 0; $i <= 23; $i++) {
		$hourselect .= "<option value=\"$i\" ".($cron['hour'] == $i ? 'selected' : '').">$i 时</option>";
	}
	include(sea_ADMIN.'/templets/admin_cron.htm');
	exit();
}
elseif($action=="editsave")
{
	$editCron = $dsql->GetOne("SELECT type FROM sea_crons WHERE cronid='".intval($id)."'");
	if(is_array($editCron) && isset($editCron['type']) && $editCron['type'] == 'system'){
		ShowMsg("该任务受系统设置限制，禁止修改","admin_cron.php");
		exit;
	}
	$daynew = $weekdaynew != -1 ? -1 : $daynew;
	if(strpos($minutenew, ',') !== FALSE) {
		$minutenew = explode(',', $minutenew);
		foreach($minutenew as $key => $val) {
			$minutenew[$key] = $val = intval($val);
			if($val < 0 || $val > 59) {
				unset($minutenew[$key]);
			}
		}
		$minutenew = array_slice(array_unique($minutenew), 0, 12);
		asort($minutenew);
		$minutenew = implode(",", $minutenew);
	} else {
		$minutenew = intval($minutenew);
		$minutenew = $minutenew >= 0 && $minutenew < 60 ? $minutenew : '';
	}

	if(preg_match("/[\\\\\/\:\*\?\"\<\>\|]+/", $filenamenew)) {
		ShowMsg("文件名非法","-1");
		exit;
	} elseif(!is_readable(sea_INC.($cronfile = "/crons/$filenamenew"))) {
		ShowMsg("您指定的任务脚本文件($cronfile)不存在或包含语法错误，请返回修改","-1");
		exit;
	} elseif($weekdaynew == -1 && $daynew == -1 && $hournew == -1 && $minutenew === '') {
		ShowMsg("时间不能都为空","-1");
		exit;
	}
	if(!isset($collectIDa))
	{
		$downpic = isset($downpic)?1:0;
		$rfromarr =  explode('#',$_POST['resourcefrom']);
		$rid = $rfromarr[0];
		$url = $rfromarr[1];
		$filename = "autoreslib.php".'$'.$rid.'$'.$url.'$'.$downpic;
	}else
	{
		
		if(strpos($zf,'autocollectnews')!== false)
		{$filename = "autocollectnews.php".'#'.$_POST['collectIDa'].'#'.$_POST['collectPageNum'].'#'.$_POST['autogetconnum'];}
		else
		{$filename = "autocollect.php".'#'.$_POST['collectIDa'].'#'.$_POST['collectPageNum'].'#'.$_POST['autogetconnum'];}
	}
	if(!isset($filenamenew)){
		$dsql->ExecuteNoneQuery("UPDATE sea_crons SET weekday='$weekdaynew', day='$daynew', hour='$hournew', minute='$minutenew', filename='".trim($filename)."' WHERE cronid='$id'");
	}
	else{
		$dsql->ExecuteNoneQuery("UPDATE sea_crons SET weekday='$weekdaynew', day='$daynew', hour='$hournew', minute='$minutenew', filename='".trim($filenamenew)."' WHERE cronid='$id'");
	}
	require_once sea_INC.'/cron.func.php';
	$cron = $dsql->GetOne("SELECT * FROM sea_crons WHERE cronid='$id'");
	$cron=is_array($cron)?$cron:array();
	cronnextrun($cron,false);
	updatecronscache();
	ShowMsg("计划任务更新成功","admin_cron.php");
	exit;
}
elseif($action=="addCron")
{
	$daynew = $weekdaynew != -1 ? -1 : $daynew;
	if(strpos($minutenew, ',') !== FALSE) {
		$minutenew = explode(',', $minutenew);
		foreach($minutenew as $key => $val) {
			$minutenew[$key] = $val = intval($val);
			if($val < 0 || $val > 59) {
				unset($minutenew[$key]);
			}
		}
		$minutenew = array_slice(array_unique($minutenew), 0, 12);
		asort($minutenew);
		$minutenew = implode(",", $minutenew);
	} else {
		$minutenew = intval($minutenew);
		$minutenew = $minutenew >= 0 && $minutenew < 60 ? $minutenew : '';
	}
	if($newname==''){
		ShowMsg("请填写计划名称","-1");
		exit;
	}
	if($weekdaynew == -1 && $daynew == -1 && $hournew == -1 && $minutenew == '') {
		ShowMsg("时间不能都为空","-1");
		exit;
	}
	$newname = trim($newname);
	if($PlanMode==0)
	{
		$downpic = isset($downpic)?1:0;
		$rfromarr =  explode('#',$_POST['resourcefrom']);
		$rid = $rfromarr[0];
		$url = $rfromarr[1];
		$filename = "autoreslib.php".'$'.$rid.'$'.$url.'$'.$downpic;
		$dsql->ExecuteNoneQuery("INSERT INTO sea_crons (name, type, available, weekday, day, hour, minute, nextrun,filename)
			VALUES ('".dhtmlspecialchars($newname)."', 'user', '0', '$weekdaynew', '$daynew', '$hournew', '$minutenew', '$timestamp','$filename')");
	}
	elseif($PlanMode==1)
	{
		$dsql->ExecuteNoneQuery("INSERT INTO sea_crons (name, type, available, weekday, day, hour, minute, nextrun,filename)
			VALUES ('".dhtmlspecialchars($newname)."', 'user', '0', '$weekdaynew', '$daynew', '$hournew', '$minutenew', '$timestamp','automakehtml.php')");
	}
	elseif($PlanMode==2)
	{
		$filename = "autocollect.php".'#'.$_POST['collectID'].'#'.$_POST['collectPageNum'].'#'.$_POST['autogetconnum'];
		$dsql->ExecuteNoneQuery("INSERT INTO sea_crons (name, type, available, weekday, day, hour, minute, nextrun,filename)
			VALUES ('".dhtmlspecialchars($newname)."', 'user', '0', '$weekdaynew', '$daynew', '$hournew', '$minutenew', '$timestamp','$filename')");
	}
	elseif($PlanMode==4)
	{
		$newsCollectID = isset($_POST['collectIDnews']) ? $_POST['collectIDnews'] : (isset($_POST['collectID']) ? $_POST['collectID'] : '0');
		$newsPageNum = isset($_POST['collectPageNumnews']) ? $_POST['collectPageNumnews'] : (isset($_POST['collectPageNum']) ? $_POST['collectPageNum'] : '0');
		$newsGetNum = isset($_POST['autogetconnumnews']) ? $_POST['autogetconnumnews'] : (isset($_POST['autogetconnum']) ? $_POST['autogetconnum'] : '0');
		$filename = "autocollectnews.php".'#'.$newsCollectID.'#'.$newsPageNum.'#'.$newsGetNum;
		$dsql->ExecuteNoneQuery("INSERT INTO sea_crons (name, type, available, weekday, day, hour, minute, nextrun,filename)
			VALUES ('".dhtmlspecialchars($newname)."', 'user', '0', '$weekdaynew', '$daynew', '$hournew', '$minutenew', '$timestamp','$filename')");
	}
	updatecronscache();
	ShowMsg("计划任务更新成功","admin_cron.php");
	exit;
}
elseif($action=="addCustomCron")
{
	if($newname = trim($newname)) {
		$dsql->ExecuteNoneQuery("INSERT INTO sea_crons (name, type, available, weekday, day, hour, minute, nextrun)
			VALUES ('".dhtmlspecialchars($newname)."', 'user', '0', '-1', '-1', '-1', '', '0')");
	}
	header("Location:admin_cron.php?");
	exit;
}
elseif($action=="toggle")
{
	header('Content-Type: application/json; charset=utf-8');
	if(($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
		http_response_code(405);
		echo json_encode(array('code'=>1,'msg'=>'请求方式错误'));
		exit;
	}
	$toggleId = isset($_POST['id']) ? intval($_POST['id']) : 0;
	$cron = $dsql->GetOne("SELECT * FROM sea_crons WHERE cronid='$toggleId'");
	if(!is_array($cron)) {
		http_response_code(404);
		echo json_encode(array('code'=>1,'msg'=>'任务不存在'));
		exit;
	}
	if(isset($cron['type']) && $cron['type'] == 'system') {
		echo json_encode(array('code'=>1,'msg'=>'该任务受系统设置限制，禁止开关'));
		exit;
	}
	$enable = empty($cron['available']);
	if($enable) {
		if($cron['weekday'] == -1 && $cron['day'] == -1 && $cron['hour'] == -1 && trim((string)$cron['minute']) === '') {
			echo json_encode(array('code'=>1,'msg'=>'请先编辑任务并设置执行时间'));
			exit;
		}
		$dsql->ExecuteNoneQuery("UPDATE sea_crons SET available='1' WHERE cronid='$toggleId'");
		$cron['available'] = 1;
		cronnextrun($cron, false);
		$after = $dsql->GetOne("SELECT available,nextrun FROM sea_crons WHERE cronid='$toggleId'");
		$after = is_array($after) ? $after : array();
		if(empty($after['available'])) {
			$dsql->ExecuteNoneQuery("UPDATE sea_crons SET available='0', nextrun='0' WHERE cronid='$toggleId'");
			updatecronscache();
			echo json_encode(array('code'=>1,'msg'=>'任务时间设置无效，无法开启'));
			exit;
		}
		$available = 1;
		$nextrun = intval($after['nextrun'] ?? 0);
	} else {
		$dsql->ExecuteNoneQuery("UPDATE sea_crons SET available='0', nextrun='0' WHERE cronid='$toggleId'");
		$available = 0;
		$nextrun = 0;
	}
	updatecronscache();
	$nextrunHtml = $nextrun ? gmdate("Y-n-j<\b\\r />H:i", $nextrun + $cfg_cli_time * 3600) : '<b>N/A</b>';
	echo json_encode(array('code'=>0,'available'=>$available,'label'=>$available ? '已开启' : '已关闭','nextrun_html'=>$nextrunHtml,'nextrun'=>$nextrun));
	exit;
}
elseif($action=="delete")
{
	header('Content-Type: application/json; charset=utf-8');
	if(($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
		http_response_code(405);
		echo json_encode(array('code'=>1,'msg'=>'请求方式错误'));
		exit;
	}
	$deleteId = isset($_POST['id']) ? intval($_POST['id']) : 0;
	$cron = $dsql->GetOne("SELECT * FROM sea_crons WHERE cronid='$deleteId'");
	if(!is_array($cron)) {
		http_response_code(404);
		echo json_encode(array('code'=>1,'msg'=>'任务不存在'));
		exit;
	}
	if($cron['type'] == 'system') {
		echo json_encode(array('code'=>1,'msg'=>'该任务受系统设置限制，禁止删除'));
		exit;
	}
	$dsql->ExecuteNoneQuery("DELETE FROM sea_crons WHERE cronid='$deleteId' AND type='user'");
	updatecronscache();
	echo json_encode(array('code'=>0,'msg'=>'删除成功'));
	exit;
}
elseif($action=="run")
{
	$cron = $dsql->GetOne("SELECT * FROM sea_crons WHERE cronid='$id'");
	if(!is_array($cron)){
		ShowMsg("出现错误","-1");
		exit;
	}
	$filename=$cron['filename'];
	if(strpos($filename,'$')!==false){
	    $filenameArr=explode("$",$filename);
		$filename=$filenameArr[0];
		$rid1=$filenameArr[1];
		$var_url1=$filenameArr[2];
	}elseif(strpos($filename,'#')!==false){
	    $filenameArr=explode("#",$filename);
		$filename=$filenameArr[0];
		$collectID=$filenameArr[1];
		$collectPageNum=$filenameArr[2]; 
		$getconnum=$filenameArr[3];   
	}
	if(!@include_once sea_INC.($cronfile = "/crons/$filename")) {
		ShowMsg("您指定的任务脚本文件($cronfile)不存在或包含语法错误，请返回修改","-1");
		exit;
	} else {
		require_once sea_INC.'/cron.func.php';
		cronnextrun($cron);
		ShowMsg("计划任务执行成功","admin_cron.php");
		exit;
	}
}
else
{
	$cliPhp = 'php';
	if(defined('PHP_BINDIR') && PHP_BINDIR !== '') {
		$cliPhpFile = rtrim(str_replace('\\', '/', PHP_BINDIR), '/').(DIRECTORY_SEPARATOR === '\\' ? '/php.exe' : '/php');
		if(@is_file($cliPhpFile) && @is_executable($cliPhpFile)) {
			$cliPhp = $cliPhpFile;
		}
	}
	$sqlStr="SELECT * FROM sea_crons ORDER BY type DESC";
	$dsql->SetQuery($sqlStr);
	$dsql->Execute('crons_list');
	while($row=$dsql->GetObject('crons_list'))
	{
		$disabled = $row->weekday == -1 && $row->day == -1 && $row->hour == -1 && $row->minute == '' ? 'disabled' : '';
		if($row->day > 0 && $row->day < 32) {
			$cron['time'] = '每月'.$row->day.'日';
		} elseif($row->weekday >= 0 && $row->weekday < 7) {
			$cron['time'] = '每周'.$lang['misc_cron_wesea_day_'.$row->weekday];
		} elseif($row->hour >= 0 && $row->hour < 24) {
			$cron['time'] = '每日';
		} else {
			$cron['time'] = '每小时';
		}

		$cron['time'] .= $row->hour >= 0 && $row->hour < 24 ? sprintf('%02d', $row->hour).'时' : '';

		if(!in_array($row->minute, array(-1, ''))) {
			foreach($row->minute = explode(",", $row->minute) as $k => $v) {
				$row->minute[$k] = sprintf('%02d', $v);
			}
			$row->minute = implode(',', $row->minute);
			$cron['time'] .= $row->minute.'分';
		} else {
			$cron['time'] .= '00分';
		}
		$rawFilename = (string)$row->filename;
		$filename = $rawFilename;
		if(strpos($filename,'$')!==false){$filenameArr=explode("$",$filename);$filename=$filenameArr[0];}
		if(strpos($filename,'#')!==false){$filenameArr=explode("#",$filename);$filename=$filenameArr[0];}
		$cronCliCmd = '';
		$cliCronDir = rtrim(str_replace('\\', '/', sea_ROOT), '/').'/include/crons/';
		if($filename === 'automakehtml.php') {
			$cronCliCmd = $cliPhp.' '.$cliCronDir.'automakehtml.php';
		} elseif($filename === 'meili_sync.php') {
			$cronCliCmd = $cliPhp.' '.$cliCronDir.'meili_worker.php autosync 200';
		} elseif(($filename === 'autocollect.php' || $filename === 'autocollectnews.php') && strpos($rawFilename,'#')!==false) {
			$cliParts = explode('#', $rawFilename);
			$cronCliCmd = $cliPhp.' '.$cliCronDir.$filename.' '.($cliParts[1] ?? 'ID').' '.($cliParts[2] ?? '1').' '.($cliParts[3] ?? '10');
		} elseif($filename === 'autoreslib.php' && strpos($rawFilename,'$')!==false) {
			$cliParts = explode('$', $rawFilename);
			$cronCliCmd = $cliPhp.' '.$cliCronDir.'autoreslib.php '.($cliParts[1] ?? 'ID').' '.escapeshellarg($cliParts[2] ?? 'URL').' '.($cliParts[3] ?? '1');
		}
		$cron['lastrun'] = $row->lastrun ? gmdate("Y-n-j<\b\\r />H:i", $row->lastrun + $cfg_cli_time * 3600) : '<b>N/A</b>';
		$cron['nextcolor'] = $row->nextrun && $row->nextrun + $cfg_cli_time * 3600 < $timestamp ? 'style="color: #ff0000"' : '';
		$cron['nextrun'] = $row->nextrun ? gmdate("Y-n-j<\b\\r />H:i", $row->nextrun + $cfg_cli_time * 3600) : '<b>N/A</b>';
		$nameEscaped = htmlspecialchars((string)$row->name, ENT_QUOTES, 'UTF-8');
		$isSystem = ($row->type == 'system');
		$isEnabled = !empty($row->available);
		$noSchedule = ($row->weekday == -1 && $row->day == -1 && $row->hour == -1 && trim((string)$row->minute) === '');
		$nameCell = "<div class=\"cron-name\">".$nameEscaped."</div>";
		$nameCell .= "<div class=\"cron-filename\"><code>".htmlspecialchars($filename, ENT_QUOTES, 'UTF-8')."</code></div>";

		if($isSystem) {
			$toggleHtml = '<button type="button" class="cron-btn cron-btn-disabled" onclick="cronSystemLimit(event)" title="受系统设置限制">'.($isEnabled ? '已开启' : '已关闭').'</button>';
			$editHtml = '<button type="button" class="cron-btn cron-btn-disabled" onclick="cronSystemLimit(event)" title="受系统设置限制">编辑</button>';
			$runHtml = $isEnabled
				? '<a id="cron-run-'.$row->cronid.'" href="?action=run&id='.$row->cronid.'" class="cron-btn cron-btn-ghost">运行</a>'
				: '<span id="cron-run-'.$row->cronid.'" class="cron-btn cron-btn-disabled">运行</span>';
			$deleteHtml = '<button type="button" class="cron-btn cron-btn-disabled" onclick="cronSystemLimit(event)" title="受系统设置限制">删除</button>';
		} else {
			$toggleAttrs = 'id="cron-toggle-'.$row->cronid.'" data-id="'.$row->cronid.'" data-available="'.($isEnabled ? '1' : '0').'" onclick="cronToggleTask(this)"';
			if($noSchedule && !$isEnabled) {
				$toggleAttrs .= ' disabled title="请先编辑任务设置执行时间"';
			} else {
				$toggleAttrs .= ' title="'.($isEnabled ? '点击关闭任务' : '点击开启任务').'"';
			}
			$toggleHtml = '<button type="button" class="cron-btn cron-toggle '.($isEnabled ? 'cron-btn-on' : 'cron-btn-off').'" '.$toggleAttrs.'>'.($isEnabled ? '已开启' : '已关闭').'</button>';
			$editHtml = '<a href="?action=edit&id='.$row->cronid.'" class="cron-btn cron-btn-ghost">编辑</a>';
			$runHtml = $isEnabled
				? '<a id="cron-run-'.$row->cronid.'" href="?action=run&id='.$row->cronid.'" class="cron-btn cron-btn-ghost">运行</a>'
				: '<span id="cron-run-'.$row->cronid.'" class="cron-btn cron-btn-disabled">运行</span>';
			$deleteHtml = '<button type="button" class="cron-btn cron-btn-danger" onclick="cronDeleteTask(this, '.$row->cronid.')">删除</button>';
		}
		$cliRow = '';
		if($cronCliCmd !== '') {
			$cmdEscaped = htmlspecialchars($cronCliCmd, ENT_QUOTES, 'UTF-8');
			$cliRow = '<div class="cron-cli-hint"><span>CLI</span><code>'.$cmdEscaped.'</code><button type="button" class="cron-copy" data-cmd="'.$cmdEscaped.'" onclick="cronCopy(this)">复制</button></div>';
		}
		$showtablerow[]=array(
			$nameCell,
			"<span class=\"cron-badge ".($isSystem ? 'cron-badge-system' : 'cron-badge-user')."\">".($isSystem ? '内置' : '自定义')."</span>",
			"<span class=\"cron-time\">".$cron['time']."</span>",
			"<span class=\"cron-date\">".$cron['lastrun']."</span>",
			"<span id=\"cron-nextrun-".$row->cronid."\" class=\"cron-date\" ".$cron['nextcolor'].">".$cron['nextrun']."</span>",
			"<div class=\"cron-actions\">".$toggleHtml.$editHtml.$runHtml.$deleteHtml."</div>",
			$row->cronid,
			$cliRow
		);
	}
	$weekdayselect = $dayselect = $hourselect = '';
	for($i = 0; $i <= 6; $i++) {
		$weekdayselect .= "<option value=\"$i\">".$lang['misc_cron_wesea_day_'.$i]."</option>";
	}

	for($i = 1; $i <= 31; $i++) {
		$dayselect .= "<option value=\"$i\">$i 日</option>";
	}

	for($i = 0; $i <= 23; $i++) {
		$hourselect .= "<option value=\"$i\">$i 时</option>";
	}
	include(sea_ADMIN.'/templets/admin_cron.htm');
	exit();
}
?>
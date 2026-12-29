<?php 


define('sea_ADMIN', preg_replace("|[/\\\]{1,}|",'/',dirname(__FILE__) ) );
// 后台管理整体不使用 Redis 缓存（仅保留专用 Redis 配置页可检测/维护 Redis）
$__adminScriptName = isset($_SERVER['SCRIPT_NAME']) ? basename((string)$_SERVER['SCRIPT_NAME']) : '';
if ($__adminScriptName !== 'admin_redis.php' && !defined('sea_ADMIN_NO_REDIS')) {
	define('sea_ADMIN_NO_REDIS', true);
}
unset($__adminScriptName);
// 管理后台 AI 调用不受前台每日/每分钟限额限制，也不计入用量
if(!defined('AI_LIMIT_BYPASS')) define('AI_LIMIT_BYPASS', true);
require_once(sea_ADMIN."/../include/common.php");
// 后台 IP 白名单检测（统一使用 GetIP，支持 IPv6 与可信代理）
$adminIpFile = dirname(__FILE__)."/../data/admin/ip.php";
if(is_file($adminIpFile)) require_once($adminIpFile);
if(isset($v) && $v=="1" && isset($ip) && !sea_ip_list_matches(GetIP(), $ip)){die('IP address is forbidden access');}
require_once(sea_INC."/check.admin.php");
// Session 文件被清理后凭长期设备令牌自动恢复后台登录态
sea_admin_auth_bootstrap();
header("Cache-Control:private");
$dsql->safeCheck = false;
$dsql->SetLongLink();

//获得当前脚本名称，如果你的系统被禁用了$_SERVER变量，请自行更改这个选项
$EkNowurl = $s_scriptName = '';
$isUrlOpen = @ini_get("allow_url_fopen");
$EkNowurl = GetCurUrl();
$EkNowurls = explode('?',$EkNowurl);
$s_scriptName = $EkNowurls[0];
$Pirurl=getreferer();
if(empty($Pirurl)) $Pirurl=$EkNowurl;

//检验用户登录状态
$cuserLogin = new userLogin();
$hashstr=md5($cfg_dbpwd.$cfg_dbname.$cfg_dbuser);//构造session安全码
if($cuserLogin->getUserID()==-1 OR $_SESSION['hashstr'] !== $hashstr)
{
	header("location:login.php?gotopage=".urlencode($EkNowurl));
	exit();
}
$action = isset($action) ? $action : '';

//========== 后台分组权限（1=系统管理员，2=网站编辑，3=分销系统管理员）==========
$adminGroupAllow = array(
	2 => array(
		'index.php','index_body.php','admin_ajax.php',
		'admin_video.php','admin_tempvideo.php','admin_type.php','admin_jqtype.php','admin_credits.php','admin_v_mod.php',
		'admin_pseudo.php','admin_plus.php','admin_topic.php','admin_topic_vod.php','admin_topic_news.php',
		'admin_type_news.php','admin_news.php',
		'admin_makehtml.php','admin_datarelate.php','admin_vunique.php',
		'upload.php'
	),
	3 => array(
		'index.php','index_body.php','admin_ajax.php',
		'admin_pay.php','admin_paylog.php','admin_vpaylog.php','admin_hyzlog.php',
		'admin_dist.php','admin_dist_user.php','admin_dist_commission.php',
		'admin_dist_withdraw.php','admin_dist_rule.php','admin_dist_log.php'
	),
);
// 各分组左侧菜单可见项：空数组表示该分组下的全部菜单项
$adminGroupMenu = array(
	2 => array(
		'content' => array(),
		'gathersoft' => array(20),
		'webhelper' => array(18,19),
		'make'    => array(),
		'tool'    => array(22,1,2,3,4,5,6,8),
	),
	3 => array(
		'user' => array(4,5,6,7,10),
	),
);
// 个别脚本按 action 进一步收窄权限：未列出的动作一律拒绝
$adminGroupAction = array(
	3 => array(
		'admin_ajax.php' => array('updatecache','checkversion'),
	),
);
function AdminGroupAllow($groupid, $script, $action = '')
{
	global $adminGroupAllow, $adminGroupAction;
	$groupid = intval($groupid);
	$script = strtolower($script);
	if(!isset($adminGroupAllow[$groupid])) return false;
	if(!in_array($script, $adminGroupAllow[$groupid])) return false;
	if(isset($adminGroupAction[$groupid][$script]))
	{
		if(!is_string($action)) return false;
		return in_array(strtolower(trim($action)), $adminGroupAction[$groupid][$script]);
	}
	return true;
}
$adminNowScript = strtolower(basename(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : (isset($_SERVER['PHP_SELF']) ? $_SERVER['PHP_SELF'] : '')));
$adminNowGroup = intval($cuserLogin->getUserRank());
// 动作参数仅取 GET/POST，避免通过 Cookie 伪造 action 绕过校验
if(isset($_POST['action']) && is_string($_POST['action'])) $adminNowAction = strtolower(trim($_POST['action']));
else if(isset($_GET['action']) && is_string($_GET['action'])) $adminNowAction = strtolower(trim($_GET['action']));
else $adminNowAction = '';
// 非系统管理员一律按白名单放行：未定义分组、非白名单脚本、越权动作全部拒绝
if($adminNowGroup!=1 && !AdminGroupAllow($adminNowGroup,$adminNowScript,$adminNowAction))
{
	ShowMsg("对不起，你没有权限访问该页面！",'index.php');
	exit();
}

//CSRF防护：基于session的令牌
function admin_csrf_token()
{
	if(empty($_SESSION['admin_csrf_token']))
	{
		$_SESSION['admin_csrf_token'] = md5(uniqid(mt_rand(),true));
	}
	return $_SESSION['admin_csrf_token'];
}
function admin_csrf_field()
{
	return '<input type="hidden" name="csrf_token" value="'.admin_csrf_token().'" />';
}
function admin_csrf_check()
{
	$token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : (isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? $_SERVER['HTTP_X_CSRF_TOKEN'] : '');
	if(empty($_SESSION['admin_csrf_token']) || !is_string($token) || $token !== $_SESSION['admin_csrf_token'])
	{
		ShowMsg("请求已过期或非法提交（CSRF校验失败），请返回重试！","-1");
		exit();
	}
}

// CSRF防护（GET写操作）：核心内容/分类/用户/审核类写动作即使通过 GET 触发也必须携带会话令牌
$adminWriteGetActions = array(
	'del','delall','del2','delall2','delete','hide','nohide','restore','restoreall','lock','unlock','lockall','unlockall','last','next',
	'delgbook','delallgbook','deltotalgbook','delreporterror','delallreporterror','deltotalreporterror',
	'delcomment','delallcomment','deltotalcomment','hidecomment','restorecomment',
	'deltypedata','deltempdata','delalltempdata','delrule','delrulesingle','delside','delbyfrom','delbydown',
	'reset','resetn','resetlist','reseterr','clearlist',
	// 表单保存/审核/批量移动/推送等写动作：即使被构造为 GET 也必须携带令牌
	'addsave','editsave','save','savecus','savenew','savevcode','savevideo','saverepword','editcomsave','editgbooksave','zteditsave',
	'checkgbook','checkallgbook','checktotalgbook','checkreporterror','checkallreporterror','checktotalreporterror',
	'psettype','psettopic','move','movevideo','makezt','v_all','n_all',
	'topicdel','topicdelall','topicadd','topicaddall','delxss',
	'customersavecls','customerdelcls','customerdelallcls','filterssave','filtersdel','filtersdelall','importok'
);
$adminWriteGetAc = array('del','del2','delall','delall2','clear');
function admin_write_get_action_matched($action, $ac='')
{
	global $adminWriteGetActions, $adminWriteGetAc;
	$a = strtolower(trim((string)$action));
	$x = strtolower(trim((string)$ac));
	return in_array($a, $adminWriteGetActions, true) || ($x !== '' && in_array($x, $adminWriteGetAc, true));
}
function admin_csrf_get_check()
{
	if(($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') return;
	$action = isset($_GET['action']) && is_string($_GET['action']) ? $_GET['action'] : '';
	$ac = isset($_GET['ac']) && is_string($_GET['ac']) ? $_GET['ac'] : '';
	if(!admin_write_get_action_matched($action, $ac)) return;
	$token = isset($_GET['csrf_token']) && is_string($_GET['csrf_token']) ? $_GET['csrf_token'] : (isset($_SERVER['HTTP_X_CSRF_TOKEN']) && is_string($_SERVER['HTTP_X_CSRF_TOKEN']) ? $_SERVER['HTTP_X_CSRF_TOKEN'] : '');
	if(empty($_SESSION['admin_csrf_token']) || $token === '' || !hash_equals((string)$_SESSION['admin_csrf_token'], $token))
	{
		if(!headers_sent()) http_response_code(403);
		ShowMsg("请求已过期或非法提交（CSRF校验失败），请返回重试！","-1");
		exit();
	}
}
// 全局CSRF防护：所有POST状态变更请求必须携带有效令牌（上传端点已有会话鉴权与自身校验，予以豁免）
$adminCsrfExempt = array('upload.php');
if($_SERVER['REQUEST_METHOD']==='POST' && !in_array($adminNowScript,$adminCsrfExempt,true))
{
	admin_csrf_check();
}
elseif($_SERVER['REQUEST_METHOD']==='GET')
{
	admin_csrf_get_check();
}
// 输出缓冲：向POST表单与<head>自动注入CSRF令牌（meta供AJAX请求头使用）
ob_start(function($buf){
	// POST 请求默认原样返回，避免污染 JSON/下载等非页面响应；
	// 但 POST 后重新渲染的完整 HTML 页面仍需注入令牌（否则二次提交会校验失败）
	if($_SERVER['REQUEST_METHOD']==='POST' && stripos($buf,'</html>')===false) return $buf;
	$tk = admin_csrf_token();
	$buf = preg_replace_callback('/<form\b[^>]*>/i', function($m) use ($tk){
		if(stripos($m[0],'csrf_token')!==false) return $m[0];
		if(!preg_match('/method\s*=\s*["\']?\s*post/i',$m[0])) return $m[0];
		return $m[0].'<input type="hidden" name="csrf_token" value="'.$tk.'">';
	}, $buf);
	if(stripos($buf,'<meta name="csrf-token"')===false){
		$buf = preg_replace('/<head\b[^>]*>/i', '$0<meta name="csrf-token" content="'.$tk.'"><script>document.addEventListener("DOMContentLoaded",function(){var m=document.querySelector(\'meta[name="csrf-token"]\');if(typeof Ajax!=="undefined"&&Ajax.Responders){Ajax.Responders.register({onCreate:function(r){if(m&&r.setRequestHeader)r.setRequestHeader("X-CSRF-Token",m.content);}});}if(typeof jQuery!=="undefined"&&jQuery.ajaxPrefilter){jQuery.ajaxPrefilter(function(o,g,x){var mt=(o.type||"GET").toUpperCase();if(mt!=="GET"&&x&&x.setRequestHeader)x.setRequestHeader("X-CSRF-Token",m?m.content:"");});}});</script>', $buf, 1);
	}
	// 为后台写操作 GET 链接自动追加 CSRF 令牌，兼容既有列表/操作链接
	$buf = preg_replace_callback('/(href\s*=\s*)(["\'])([^"\']*)\2/i', function($m) use ($tk){
		$url = $m[3];
		if(stripos($url,'csrf_token=')!==false) return $m[0];
		if(!preg_match('/[?&](action|ac)=([a-zA-Z0-9_]+)/', $url, $mm)) return $m[0];
		$act = $mm[1] === 'ac' ? '' : $mm[2];
		$ac = $mm[1] === 'ac' ? $mm[2] : '';
		if(!admin_write_get_action_matched($act, $ac)) return $m[0];
		$frag = '';
		if(($p = strpos($url,'#')) !== false){ $frag = substr($url,$p); $url = substr($url,0,$p); }
		$sep = (strpos($url,'?') === false) ? '?' : '&';
		$url .= $sep . 'csrf_token=' . urlencode($tk) . $frag;
		return $m[1] . $m[2] . $url . $m[2];
	}, $buf);
	return $buf;
});
// 配置文件写入转义：防止双引号define/变量字符串被breakout注入PHP代码
function admin_cfg_escape($v){ return str_replace(array('\\','"','$'), array('\\\\','\\"','\\$'), (string)$v); }

/**
 * 后台列表统一分页：复用全站 .cuspages / .pages 结构。
 * $params 为需要保留的筛选参数，页码由本函数附加。
 */
function admin_standard_pager($total, $page, $perPage, array $params = array())
{
	$total = max(0, intval($total));
	$perPage = max(1, intval($perPage));
	$totalPages = max(1, (int)ceil($total / $perPage));
	$page = min($totalPages, max(1, intval($page)));
	unset($params['page']);
	$query = http_build_query($params);
	$prefix = '?' . ($query === '' ? '' : $query . '&');
	$pageUrl = function ($pageNo) use ($prefix) {
		return htmlspecialchars($prefix . 'page=' . intval($pageNo), ENT_QUOTES, 'UTF-8');
	};

	$pageLen = min(3, $totalPages);
	$before = (int)ceil($pageLen / 2) - 1;
	if ($page - $before < 1) {
		$begin = 1;
		$end = $pageLen;
	} elseif ($page - $before + $pageLen > $totalPages) {
		$begin = $totalPages - $pageLen + 1;
		$end = $totalPages;
	} else {
		$begin = $page - $before;
		$end = $page - $before + $pageLen - 1;
	}

	static $pagerSeq = 0;
	$pagerSeq++;
	$skipId = 'admin-page-skip-' . $pagerSeq;
	$jsPrefix = json_encode($prefix, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	$jumpClick = "var n=parseInt(document.getElementById('" . $skipId . "').value,10);"
		. "if(n>=1&&n<=" . $totalPages . "){location.href=" . $jsPrefix . "+n;}";

	$html = '<div class="cuspages admin-standard-pager"><div class="pages">';
	$html .= '页' . $page . '/' . $totalPages . ' 数' . $perPage . '/' . $total;
	$html .= ' <a href="' . $pageUrl(1) . '">首页</a>';
	$html .= ' <a href="' . $pageUrl(max(1, $page - 1)) . '">上一页</a>';
	for ($p = $begin; $p <= $end; $p++) {
		if ($p === $page) {
			$html .= ' <span><font color="red">' . $p . '</font></span>';
		} else {
			$html .= ' <a href="' . $pageUrl($p) . '">' . $p . '</a>';
		}
	}
	$html .= ' <a href="' . $pageUrl(min($totalPages, $page + 1)) . '">下一页</a>';
	$html .= ' <a href="' . $pageUrl($totalPages) . '">尾页</a>&nbsp;&nbsp;跳转';
	$html .= ' <input type="text" id="' . $skipId . '" value="" onkeyup="this.value=this.value.replace(/[^\d]+/,\'\')" style="width:40px"/>';
	$html .= ' &nbsp;&nbsp;<input type="button" value="确 定" class="btn" onclick="' . htmlspecialchars($jumpClick, ENT_QUOTES, 'UTF-8') . '"/>';
	$html .= '</div></div>';
	return $html;
}

function makeTopicSelect($selectName,$strSelect,$topicId)
{
	global $dsql,$cfg_iscache;
	$sql="select id,name from sea_topic order by id desc limit 0,50";
	if($cfg_iscache){
	$mycachefile=md5('array_Topic_Lists_all');
	setCache($mycachefile,$sql);
	$rows=getCache($mycachefile);
	}else{
	$rows=array();
	$dsql->SetQuery($sql);
	$dsql->Execute('al');
	while($rowr=$dsql->GetObject('al'))
	{
	$rows[]=$rowr;
	}
	unset($rowr);
	}
	$str = "<select name='".$selectName."' id='".$selectName."' >";
	if(!empty($strSelect)) $str .= "<option value='0'>".$strSelect."</option>";
	foreach($rows as $row)
	{
		if(!empty($topicId) && ($row->id==$topicId)){
		$str .= "<option value='".$row->id."' selected>$row->name</option>";
		}else{
		$str .= "<option value='".$row->id."'>$row->name</option>";
		}
	}
	$str .= "</select>";
	return $str;
}

function makeTypeOptionSelected($topId, $separateStr, $span, $compareValue, $tptype=0)
{
	$tlist=getTypeListsOnCache($tptype);
	if ($topId!=0){$span.=$separateStr;}else{$span="";}

	foreach($tlist as $row)
	{
		
		if($row->upid==$topId)
		{
		
			if ($row->tid==$compareValue){$selectedStr=" selected";}else{$selectedStr="";}	
			echo "<option value='".$row->tid."'".$selectedStr.">".$span."&nbsp;|—".$row->tname."</option>";
			makeTypeOptionSelected($row->tid,$separateStr,$span,$compareValue,$tptype);
			
		}
	}
	if (!empty($span)){$span=substr($span,(strlen($span)-strlen($separateStr)));}
}
function makeTypeOptionSelected_Multiple($topId, $separateStr, $span, $compareValue, $tptype=0)
{
	$tlist=getTypeListsOnCache($tptype);
	if ($topId!=0){$span.=$separateStr;}else{$span="";}
	if($compareValue==""){
$ids_arr=array();}else{
$ids_arr = preg_split('[,]',$compareValue);}
	foreach($tlist as $row)
	{

		if($row->upid==$topId)
		{

			$selectedStr="";
			for($i=0;$i<count($ids_arr);$i++)
			{
				if ($row->tid==$ids_arr[$i]){
					$selectedStr=" checked=checked";
					break;
					}
					else
					{
					$selectedStr="";
					}
			}

			echo "<label class='tag-label'><input name=v_type_extra[] type=checkbox value=".$row->tid." ".$selectedStr."> <span class='tag-text'>".$row->tname."</span></label>";
			makeTypeOptionSelected_Multiple($row->tid,$separateStr,$span,$compareValue,$tptype);

		}
	}
	if (!empty($span)){$span=substr($span,(strlen($span)-strlen($separateStr)));}

}


function makeTypeOptionSelected_Jq($topId, $separateStr, $span, $compareValue, $tptype=0)
{
	$tlist=getjqTypeListsOnCache($tptype);
	if ($topId!=0){$span.=$separateStr;}else{$span="";}
	if($compareValue==""){
$ids_arr=array();}else{
$ids_arr = preg_split('[,]',$compareValue);}  
	foreach($tlist as $row)
	{
		
		if($row->upid==$topId)
		{
			
			$selectedStr="";
			for($i=0;$i<count($ids_arr);$i++)
			{
				if ($row->tname==$ids_arr[$i]){
					$selectedStr=" checked=checked";
					break;
					}
					else
					{
					$selectedStr="";
					}
			}
			
			echo "<input name=v_jqtype_extra[] type=checkbox value=".$row->tname." ".$selectedStr.">".$row->tname."&nbsp;&nbsp;";
			makeTypeOptionSelected_Jq($row->tid,$separateStr,$span,$compareValue,$tptype);
			
		}
	}
	if (!empty($span)){$span=substr($span,(strlen($span)-strlen($separateStr)));}
	
}
		$CmsDomain='//www.seacms.net/api/';
		$CmsDomain_jumu='//jumu.cc/api/';
function makeTypeOptionSelected_Jq2($topId, $separateStr, $span, $compareValue, $tptype=0)
{
	$tlist=getjqTypeListsOnCache($tptype);
	if ($topId!=0){$span.=$separateStr;}else{$span="";}
	if($compareValue==""){
$ids_arr=array();}else{
$ids_arr = preg_split('[,]',$compareValue);}  
	foreach($tlist as $row)
	{
		
		
			
			$selectedStr="";
			for($i=0;$i<count($ids_arr);$i++)
			{
				if ($row->tname==$ids_arr[$i]){
					$selectedStr=" checked=checked";
					break;
					}
					else
					{
					$selectedStr="";
					}
			}
			
			echo "<input name=v_jqtype_extra[] type=checkbox value=".$row->tname." ".$selectedStr.">".$row->tname."&nbsp;&nbsp;";
			
			
		
	}
	if (!empty($span)){$span=substr($span,(strlen($span)-strlen($separateStr)));}
	
}

function getreferer()
{
	if(isset($_SERVER['HTTP_REFERER']))
	$refurl=$_SERVER['HTTP_REFERER'];
	$url='';
	if(!empty($refurl)){
		$refurlar=explode('/',$refurl);
		$i=count($refurlar)-1;
		$url=$refurlar[$i];
	}
	return $url;
}
		$CmsVer='ver';$CmsInfo='info';$CmsUnion='union';
function downSinglePic($picUrl,$vid,$vname,$filePath,$infotype)
{
	$spanstr=empty($infotype) ? "" : "<br/>";
	if(empty($picUrl) || substr($picUrl,0,7)!='http://'){
		echo "数据<font color=red>".$vname."</font>的图片路径错误1,请检查图片地址是否有效  ".$spanstr;
		return false;
	}
	$fileext=getFileFormat($filePath);
	$ps=preg_split("/",$picUrl);
	$filename=urldecode($ps[count($ps)-1]);
	if ($fileext!="" && strpos("|.jpg|.gif|.png|.bmp|.jpeg|",strtolower($fileext))>0){
		if(!(strpos($picUrl,".ykimg.com/")>0)){
			if(empty($filename) || strpos($filename,".")==0){
				echo "数据<font color=red>".$vname."</font>的图片路径错误2,请检查图片地址是否有效 ".$spanstr;
				return false;
			}
		}
		$imgStream=getRemoteContent(substr($picUrl,0,strrpos($picUrl,'/')+1).str_replace('+','%20',urlencode($filename)));
		$createStreamFileFlag=createStreamFile($imgStream,$filePath);
		if($createStreamFileFlag){
			$streamLen=strlen($imgStream);
			if($streamLen<2048){
				echo "数据<font color=red>".$vname."</font>的图片下载发生错误5,请检查图片地址是否有效  ".$spanstr;
				return false;
			}else{
				return number_format($streamLen/1024,2);
			}
		}else{
			if(empty($vid)){
				echo "数据<font color=red>".$vname."</font>的图片下载发生错误3,请检查图片地址是否有效  ".$spanstr;
				return false;
			}else{
				echo "数据<font color=red>".$vname."</font>的图片下载发生错误4,id为<font color=red>".$vid."</font>,请检查图片地址是否有效  ".$spanstr;
				return false;
			}
		}
	}else{
		echo "数据<font color=red>".$vname."</font>的图片下载发生错误6,请检查图片地址是否有效  ".$spanstr;
		return false;
	}
}

function uploadftp($picpath,$picfile,$v_name,$picUrl)
{
	require_once(sea_INC."/ftp.class.php");
	$Newpicpath = str_replace("../","",$picpath);
	$ftp = new AppFtp($GLOBALS['app_ftphost'] ,$GLOBALS['app_ftpuser'] ,$GLOBALS['app_ftppass'] , $GLOBALS['app_ftpport'] , $GLOBALS['app_ftpdir']);
	if( $ftp->ftpStatus == 1){;
		$localfile= sea_ROOT .'/'. $Newpicpath . $picfile;
		$remotefile= $GLOBALS['app_ftpdir'].$Newpicpath . $picfile;
		$ftp -> mkdirs( $GLOBALS['app_ftpdir'].$Newpicpath );
		$ftpput = $ftp->put($localfile, $remotefile);
		if(!$ftpput){
			echo "数据$v_name上传图片到FTP远程服务器失败!本地地址$picUrl<br>";
			return false;
		}
		$ftp->bye();
		if ($GLOBALS['app_ftpdel']==1){
			unlink( $picpath . $picfile );
		}
	}
	else{
		echo $ftp->ftpStatusDes;return false;
	}
}

function uploadftp2($picUrl)
{
	require_once(sea_INC."/ftp.class.php");
	$ftp = new AppFtp($GLOBALS['app_ftphost'] ,$GLOBALS['app_ftpuser'] ,$GLOBALS['app_ftppass'] , $GLOBALS['app_ftpport'] , $GLOBALS['app_ftpdir']);
	$picpath = dirname($picUrl).'/';
	if( $ftp->ftpStatus == 1){;
		$localfile= sea_ROOT .'/'. $picUrl;
		$remotefile= $GLOBALS['app_ftpdir'].$picUrl;
		$ftp -> mkdirs( $GLOBALS['app_ftpdir'].$picpath );
		$ftpput = $ftp->put($localfile, $remotefile);
		if(!$ftpput){
			return false;
		}
		$ftp->bye();
		if ($GLOBALS['app_ftpdel']==1){
			unlink( sea_ROOT .'/'. $picUrl );
		}
		return true;
	}
	else{
		echo $ftp->ftpStatusDes;return false;
	}
}

function cache_clear($dir) {
       if (!is_dir($dir)) return false;
       $handle = @opendir($dir);
       if (!$handle) return false;
       $ok = true;
       while (($file = readdir($handle)) !== false) {
           if ($file != '.' && $file != '..') {
               $path = $dir . '/' . $file;
               if (is_dir($path)) {
                   if (!cache_clear($path)) $ok = false;
               } elseif (!@unlink($path)) {
                   $ok = false;
               }
           }
       }
       closedir($handle);
       return $ok;
}
$CmsFileType='.js';
function getFolderList($cDir)
{
	if(!is_dir($cDir)) return array();
	$dh = dir($cDir);
	if(!$dh) return array();
	$f=array();
	$k=0;
	while($filename=$dh->read())
	{
		if($filename=='.' || $filename=='..' || m_ereg("\.inc",$filename)) continue;
		$filetime = filemtime($cDir.'/'.$filename);
		$f[$k]['filetime'] = isCurrentDay($filetime);
		$f[$k]['filename']=$filename;
		if(!m_ereg("\.",$filename)){
			$f[$k]['fileinfo']="文件夹";
		}else{
			$f[$k]['fileinfo']=getTemplateType($filename);
		}
		if(!m_ereg("\.",$filename)){
			$f[$k]['filesize']=getRealSize(getDirSize($cDir.'/'.$filename));
		}else{
			$f[$k]['filesize']=getRealSize(filesize($cDir.'/'.$filename));
		}
		$f[$k]['fileicon']=viewIcon($filename);
		$f[$k]['filetype']=getFileType($filename);
		$k++;
	}
	return $f;
}

function getFileType($filedir)
{
	if(!m_ereg("\.",$filedir)){
		return "folder";
	}else{
		$filetype=strtolower(getfileextend($filedir));
		$imgFileStr=".jpg|.jpeg|.gif|.bmp|.png";
		$pageFileStr =".html|.htm|.js|.css|.txt";
		if(strpos($imgFileStr,$filetype)>0) return "img";
		if(strpos($pageFileStr,$filetype)>0) return "txt";
	}
}

function viewIcon($filename)
{
	if(!m_ereg("\.",$filename)){
		return "folder";
	}else{
		$fileType=strtolower(getfileextend($filename));
		if($fileType=="js" || $fileType=="css"){
			return $fileType;
		}else{
			if ($fileType=="jpg" || $fileType=="jpeg") return "jpg";
			if ($fileType=="htm" || $fileType=="html" || $fileType=="shtml") return "html";
			if ($fileType=="gif" || $fileType=="png") return "gif";
			return "file";
		}
	}
}

function fileIconSvg($icon)
{
	$map = array(
		'folder' => array('#E6A23C', '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>'),
		'html'   => array('#47a4db', '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="16" y2="17"/>'),
		'js'     => array('#E6A23C', '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><polyline points="10 12 7 15 10 18"/><polyline points="14 12 17 15 14 18"/>'),
		'css'    => array('#8b5cf6', '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="12" x2="16" y2="12"/><line x1="8" y1="16" x2="13" y2="16"/>'),
		'jpg'    => array('#67C23A', '<rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>'),
		'gif'    => array('#67C23A', '<rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>'),
		'file'   => array('#909399', '<path d="M13 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><polyline points="13 2 13 9 20 9"/>'),
	);
	if(!isset($map[$icon])) $icon = 'file';
	return '<svg class="file-icon" viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="'.$map[$icon][0].'" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:middle;margin-right:4px;">'.$map[$icon][1].'</svg>';
}

function navIconSvg($type)
{
	if($type == 'last'){
		return '<svg class="nav-icon" viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="#47a4db" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:middle;margin-right:4px;"><polyline points="14 9 9 4 4 9"/><path d="M20 20h-7a4 4 0 0 1-4-4V4"/></svg>';
	}
	return '<svg class="nav-icon" viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="#67C23A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:middle;margin-right:4px;"><polyline points="10 15 15 20 20 15"/><path d="M4 4h7a4 4 0 0 1 4 4v12"/></svg>';
}

function getfileextend($filename)
{ 
	$extend =explode(".", $filename);
	$va=count($extend)-1;
	return $extend[$va];
}
	$CmsScrpite='</script>';
/*老函数，去除
//获取默认文件说明信息
function GetInfoArray($filename)
{
	$arrs = array();
	$dlist = file($filename);
	foreach($dlist as $d)
	{
		$d = trim($d);
		if($d!='')
		{
			list($dname,$info) = explode(',',$d);
			$arrs[$dname] = $info;
		}
	}
	return $arrs;
}
*/

function getDirSize($dir)
{ 
	$handle = opendir($dir);
	$sizeResult = 0;
	while (false!==($FolderOrFile = readdir($handle)))
	{ 
		if($FolderOrFile != "." && $FolderOrFile != "..") 
		{ 
			if(is_dir("$dir/$FolderOrFile"))
			{ 
				$sizeResult += getDirSize("$dir/$FolderOrFile"); 
			}
			else
			{ 
				$sizeResult += filesize("$dir/$FolderOrFile"); 
			}
		}    
	}
	closedir($handle);
	return $sizeResult;
}

// 单位自动转换函数
function getRealSize($size)
{ 
	$kb = 1024;         // Kilobyte
	$mb = 1024 * $kb;   // Megabyte
	$gb = 1024 * $mb;   // Gigabyte
	$tb = 1024 * $gb;   // Terabyte
	if($size == 0){
		return "0 B";
	}
	else if($size < $mb)
	{ 
     	return round($size/$kb,2)." K";
	}
	else if($size < $gb)
	{ 
    	return round($size/$mb,2)." M";
	}
	else if($size < $tb)
	{ 
    	return round($size/$gb,2)." G";
	}
	else
	{ 
     	return round($size/$tb,2)." T";
	}
}

//修改 
	$CmsScrpits='<script src="';
function getTemplateType($filename){
	switch(strtolower($filename)){
		case 'index.html':
			$getTemplateType="首页模版";
			break;
		case "head.html":
			$getTemplateType="模板头文件";
			break;
		case "cascade.html":
			$getTemplateType="筛选页文件";
			break;	
		case "foot.html":
			$getTemplateType="模板尾文件";
			break;
		case "play.html":
			$getTemplateType="播放页模板";
			break;
		case "map.html":
			$getTemplateType="HTML地图页模板";
			break;
		case "search.html":
			$getTemplateType="搜索页模板";
			break;
		case "topic.html":
			$getTemplateType="专题页模板";
			break;
		case "topicindex.html":
			$getTemplateType="专题首页模板";
			break;
		case "comment.html":
			$getTemplateType="评论页模板";
			break;
		case "channel.html":
			$getTemplateType="分类页模板";
			break;
		case "openplay.html":
			$getTemplateType="播放页模板(弹窗模式)";
			break;
		case "content.html":
			$getTemplateType="内容页模板";
			break;
		case "gbook.html":
			$getTemplateType="留言本页面模板";
			break;
		case "login.html":
            $getTemplateType="登陆页面模板";
            break;
        case "news.html":
            $getTemplateType="文章内容页面模板";
            break;
        case "newsindex.html":
            $getTemplateType="文章首页面模板";
            break;
        case "newspage.html":
            $getTemplateType="文章列表页面模板";
            break;
		case "newssearch.html":
			$getTemplateType="文章搜索页面模板";
			break;
		case "reg.html":
			$getTemplateType="会员注册页面模板";
			break;
		case "newsmap.html":
			$getTemplateType="文章地图页面模板";
			break;
		case "newsjs.html":
			$getTemplateType="文章js调用模板";
			break;		
		default:
			if(stristr($filename,'.gif') or stristr($filename,'.jpg') or stristr($filename,'.png')){
				$getTemplateType="图片文件";
				}
			elseif(stristr($filename,'.css')){
				 $getTemplateType="样式文件";
				}
			elseif(stristr($filename,'self')){
				 $getTemplateType="自定义模板";
				}
			elseif(stristr($filename,'http.txt')){
				 $getTemplateType="伪静态配置模板";
				}
			elseif(stristr($filename,'.html') or stristr($filename,'.htm')){
				 $getTemplateType="静态页面文件";
				}
			elseif(stristr($filename,'.js')){
				$getTemplateType="脚本文件";
				}	
			else{
				$getTemplateType="其它文件";
				}
	}
	return $getTemplateType;
}
$CmsBihe='">';
function viewFoot()
{
	global $dsql,$starttime;
	echo "<div align=center>";
	$starttime = explode(' ', $starttime);
	$endtime = explode(' ', microtime()); 
	echo "</div><div class=\"bottom\"><table width=\"100%\" cellspacing=\"5\"><tr><td align=\"center\"><font style=\"color:#666;\">本页面用时".
	round(($endtime[0]+($endtime[1]-$starttime[1])-$starttime[0]),6)."秒,共执行".$dsql->QueryTimes()."次数据查询</font></td></tr><tr><td align=\"center\"><a target=\"_blank\" href=\"//www.seacms.net/\"><font style=\"font-size:10px;\">POWER BY SEACMS</font></a></td></tr></table></div>";

	// AI 帮助助手（仅当 DeepSeek 开启时注入）
	if(file_exists(sea_ADMIN.'/../include/ai.php'))
	{
		require_once(sea_ADMIN.'/../include/ai.php');
		$ai_cfg = deepseek_load_config();
		$ai_admin_assistant_on = isset($ai_cfg['admin_assistant']) ? ($ai_cfg['admin_assistant'] === 'on') : true;
		if($ai_admin_assistant_on && $ai_cfg['open'] === 'on' && !empty(deepseek_ai_active_providers($ai_cfg)))
		{
			// 视频编辑页已有 AI 填写按钮，避免重复占位
			$scriptName = isset($GLOBALS['s_scriptName']) ? basename($GLOBALS['s_scriptName']) : '';
			$isVideoEdit = (strpos($scriptName, 'admin_video.php') !== false && isset($_REQUEST['action']) && $_REQUEST['action'] === 'edit');
			if(!$isVideoEdit)
			{
?>
<style>
#ai_help_btn {
    position: fixed; right: 20px; bottom: 20px; z-index: 9999;
    background: linear-gradient(135deg, #059669, #10b981);
    color: #fff; border: 0; border-radius: 24px; padding: 10px 18px;
    font-size: 13px; cursor: pointer; box-shadow: 0 4px 12px rgba(16,185,129,0.4);
    display: inline-flex; align-items: center; gap: 6px; font-family: inherit;
    transition: transform 0.15s;
}
#ai_help_btn:hover { transform: translateY(-2px); box-shadow: 0 6px 16px rgba(16,185,129,0.5); }
#ai_help_btn svg { flex-shrink: 0; }

#ai_help_mask {
    position: fixed; inset: 0; background: rgba(0,0,0,0.45); z-index: 10001;
    display: none;
}
#ai_help_panel {
    position: fixed; right: 20px; bottom: 70px; width: 420px; height: 520px;
    z-index: 10002; display: none; flex-direction: column;
    background: #fff; border-radius: 12px; box-shadow: 0 20px 60px rgba(0,0,0,0.25);
    overflow: hidden;
}
#ai_help_panel.show, #ai_help_mask.show { display: flex; }
#ai_help_panel.show { display: flex; }
#ai_help_head {
    padding: 12px 16px; background: linear-gradient(135deg, #059669, #10b981);
    color: #fff; display: flex; justify-content: space-between; align-items: center;
}
#ai_help_head b { font-size: 14px; }
#ai_help_head button {
    background: transparent; border: 0; color: #fff; font-size: 18px; cursor: pointer;
    line-height: 1;
}
#ai_help_body {
    flex: 1; overflow-y: auto; padding: 14px; background: #f9fafb;
    font-size: 13px; line-height: 1.7;
}
.ai_msg { margin-bottom: 12px; text-align: left; }
.ai_msg.user { text-align: right; }
.ai_msg .bubble {
    display: inline-block; padding: 8px 12px; border-radius: 10px;
    max-width: 85%; word-break: break-word; white-space: pre-wrap; text-align: left;
}
.ai_msg.user .bubble { background: #4f46e5; color: #fff; text-align: left; }
.ai_msg.ai .bubble { background: #fff; border: 1px solid #e5e7eb; color: #111827; }
.ai_msg.loading .bubble { color: #6b7280; font-style: italic; }
#ai_help_input {
    border-top: 1px solid #e5e7eb; padding: 10px; display: flex; gap: 8px;
    background: #fff;
}
#ai_help_input textarea {
    flex: 1; border: 1px solid #d1d5db; border-radius: 6px; padding: 8px;
    resize: none; height: 52px; font-size: 13px; font-family: inherit;
    outline: none;
}
#ai_help_input textarea:focus { border-color: #10b981; }
#ai_help_input button {
    background: linear-gradient(135deg, #059669, #10b981); color: #fff; border: 0;
    border-radius: 6px; padding: 0 16px; cursor: pointer; font-size: 13px;
}
#ai_help_input button:disabled { opacity: 0.6; cursor: not-allowed; }
</style>

<button id="ai_help_btn" onclick="aiHelpToggle()">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
    Ai
</button>

<div id="ai_help_mask" onclick="aiHelpClose()"></div>
<div id="ai_help_panel">
    <div id="ai_help_head">
        <b>🤖 海洋 CMS AI 助手</b>
        <button onclick="aiHelpClose()">×</button>
    </div>
    <div id="ai_help_body">
    </div>
    <div id="ai_help_input">
        <textarea id="ai_q" placeholder="输入您的海洋 CMS 问题... (Enter 发送, Shift+Enter 换行)" onkeydown="aiHelpKey(event)"></textarea>
        <button id="ai_send" onclick="aiHelpSend()">发送</button>
    </div>
</div>

<script type="text/javascript">
function aiHelpToggle() {
    // 第一次打开时注入欢迎语
    var body = document.getElementById('ai_help_body');
    if(!body.dataset.init) {
        aiHelpAppend('ai', '您好！我是海洋 CMS AI 助手。\n\n可以帮您：\n• 解答后台操作问题\n• 排查功能配置错误\n• 给出模板标签/代码示例\n• 解释数据库表结构和字段含义\n\n请直接输入您的问题 😊');
        body.dataset.init = '1';
    }
    document.getElementById('ai_help_mask').classList.toggle('show');
    document.getElementById('ai_help_panel').classList.toggle('show');
    setTimeout(function(){ document.getElementById('ai_q').focus(); }, 100);
}
function aiHelpClose() {
    document.getElementById('ai_help_mask').classList.remove('show');
    document.getElementById('ai_help_panel').classList.remove('show');
}
function aiHelpKey(e) {
    if(e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); aiHelpSend(); }
}
function aiHelpExtractContext() {
    // 自动提取当前页面核心内容：页面标题 + 主要表单字段名 + 链接 href
    var ctx = [];
    var title = document.querySelector('title');
    if(title && title.textContent) ctx.push('页面标题: ' + title.textContent.trim());
    var path = location.pathname.split('/').pop() + location.search;
    ctx.push('当前页面: ' + path);
    // 收集 input/select/textarea 的 name 属性
    var names = [];
    document.querySelectorAll('input[name], select[name], textarea[name]').forEach(function(el){
        var n = el.getAttribute('name');
        if(n && n.length < 40 && names.indexOf(n) === -1) names.push(n);
    });
    if(names.length) ctx.push('主要表单字段: ' + names.join(', '));
    // 收集 td_title / thead 中的文字（通常是分区标题）
    var heads = [];
    document.querySelectorAll('.td_title, .thead td').forEach(function(el){
        var t = el.textContent.trim();
        if(t && t.length < 30 && heads.indexOf(t) === -1) heads.push(t);
    });
    if(heads.length) ctx.push('页面分区: ' + heads.join(' | '));
    return ctx.join('\n');
}
function aiHelpAppend(type, text) {
    var body = document.getElementById('ai_help_body');
    var div = document.createElement('div');
    div.className = 'ai_msg ' + type;
    var bub = document.createElement('div');
    bub.className = 'bubble';
    // 简单换行支持
    bub.textContent = text;
    // 保留换行显示
    bub.style.whiteSpace = 'pre-wrap';
    bub.style.wordBreak = 'break-word';
    div.appendChild(bub);
    body.appendChild(div);
    body.scrollTop = body.scrollHeight;
    return div;
}
function aiHelpSend() {
    var q = document.getElementById('ai_q');
    var btn = document.getElementById('ai_send');
    var text = q.value.trim();
    if(!text) return;

    aiHelpAppend('user', text);
    q.value = '';
    btn.disabled = true; btn.textContent = '发送中...';

    var loadingDiv = aiHelpAppend('ai loading', '思考中，请稍候...');

    var context = aiHelpExtractContext();
    var opts = {
        method: 'post',
        parameters: { 'question': text, 'context': context },
        onSuccess: function(transport) {
            var resp;
            try { resp = eval('(' + transport.responseText + ')'); }
            catch(e) { resp = {ok:false, error:'响应解析失败'}; }
            loadingDiv.remove();
            if(!resp.ok) {
                aiHelpAppend('ai', '❌ ' + (resp.error || '未知错误'));
            } else {
                aiHelpAppend('ai', resp.answer);
            }
        },
        onFailure: function() {
            loadingDiv.remove();
            aiHelpAppend('ai', '❌ 网络请求失败，请检查 DeepSeek 接口是否正常');
        },
        onComplete: function() {
            btn.disabled = false; btn.textContent = '发送';
            q.focus();
        }
    };
    if(typeof Ajax !== 'undefined' && Ajax.Request) {
        new Ajax.Request('admin_video.php?action=ai_help', opts);
    } else {
        var xhr = new XMLHttpRequest();
        xhr.open('POST', 'admin_video.php?action=ai_help', true);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        var __m=document.querySelector('meta[name="csrf-token"]');if(__m)xhr.setRequestHeader('X-CSRF-Token',__m.content);
        xhr.onload = function(){ opts.onSuccess({responseText: xhr.responseText}); };
        xhr.onerror = function(){ opts.onFailure(); };
        xhr.onreadystatechange = function(){ if(xhr.readyState===4) opts.onComplete(); };
        xhr.send('question=' + encodeURIComponent(text) + '&context=' + encodeURIComponent(context));
    }
}
</script>
<?php
		}
	}
}
}
$union=$CmsScrpits.$CmsDomain_jumu.$CmsUnion.$CmsFileType.$CmsBihe.$CmsScrpite;
function viewHead()
{
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<meta http-equiv="X-UA-Compatible" content="IE=7" />
<TITLE></TITLE>
<link href="img/style.css" rel="stylesheet" type="text/css" />
<script src="js/common.js" type="text/javascript"></script>
<script src="js/main.js" type="text/javascript"></script>
</head>
<body>
<?php  }?>
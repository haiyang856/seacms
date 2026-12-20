<?php
require_once __DIR__.'/include/session_runtime.php';
require_once("include/common.php");
//前置跳转start
$cs=$_SERVER["REQUEST_URI"];
if($GLOBALS['cfg_mskin']==3 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost$cs");}
if($GLOBALS['cfg_mskin']==4 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost");}
//前置跳转end
require_once(sea_INC."/filter.inc.php");
require_once(sea_INC.'/ai.php');
require_once(sea_INC.'/main.class.php');

	if($cfg_feedbackstart=='0'){
		showMsg('对不起，留言暂时关闭','-1');
		exit();
	}
if($cfg_feedbackcheck=='1') $needCheck = 0;
else $needCheck = 1;

if(empty($action)) $action = '';
// 留言页验证码 AJAX 预校验：不销毁验证码，仅返回校验结果，避免错误提示依赖页面刷新
if($action=='checkcaptcha')
{
	header('Content-Type: application/json; charset=utf-8');
	header('Cache-Control: no-store');
	if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST' || !sea_form_csrf_check('guestbook')) {
		echo json_encode(array('ok'=>0,'msg'=>'留言表单已过期或来源无效，请返回刷新后重试'), JSON_UNESCAPED_UNICODE);
		exit();
	}
	if($cfg_feedback_ck=='1')
	{
		$validate = isset($_POST['validate']) ? $_POST['validate'] : '';
		if(!SeaCheckVdValue($validate))
		{
			echo json_encode(array('ok'=>0,'msg'=>'验证码不正确!'), JSON_UNESCAPED_UNICODE);
			exit();
		}
	}
	echo json_encode(array('ok'=>1), JSON_UNESCAPED_UNICODE);
	exit();
}
if($action=='add')
{
	$ip = GetIP();
	$dtime = time();
	if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST' || !sea_form_csrf_check('guestbook')) {
		http_response_code(403);
		exit('留言表单已过期或来源无效，请返回刷新后重试');
	}
	//检查验证码是否正确；无论成败均一次性销毁。
if($cfg_feedback_ck=='1')
{
	$validate = isset($validate) ? $validate : '';
	$vdOk = SeaCheckVdValue($validate);
	ResetVdValue();
	if(!$vdOk)
	{
		alertMsg('验证码不正确!');
		exit();
	}
}
	$sessionUid = intval($_SESSION['sea_user_id'] ?? 0);
	if ($sessionUid > 0) {
		$memberRow = sea_db_get_one('SELECT username FROM sea_member WHERE id=? LIMIT 1', 'i', [$sessionUid]);
		if (!is_array($memberRow)) {
			ShowMsg('会员状态异常，请重新登录','-1');
			exit();
		}
		$userid = $sessionUid;
		$m_author = $memberRow['username'];
	} else {
		$userid = 0;
	}
	$uname = trimMsg($m_author);
	$uname =  _Replace_Badword($uname);
	$msg = trimMsg(cn_substrR($m_content, 1024), 1);
	
	if(!preg_match("/[".chr(0xa1)."-".chr(0xff)."]/",$msg)){
		showMsg('你必需输入中文才能发表!','-1');
		exit();
	}
	
	$reid = empty($reid) ? 0 : intval($reid);

	if(!empty($cfg_banwords))
	{
		$myarr = explode ('|',$cfg_banwords);
		for($i=0;$i<count($myarr);$i++)
		{
			$userisok = strpos($uname, $myarr[$i]);
			$msgisok = strpos($msg, $myarr[$i]);
			if(is_int($userisok)||is_int($msgisok))
			{
				showMsg('您发表的评论中有禁用词语!','-1');
				exit();
			}
		}
	}
	
	if($msg=='' || $uname=='') {
		showMsg('你的姓名和留言内容不能为空!','-1');
		exit();
	}
	// 前台提交实时合规检测（后台开关开启时生效；票据有效则直接放行）
	$aiRawText = isset($_POST['m_content']) ? trim($_POST['m_content']) : $msg;
	if(!ai_input_censor_guard($aiRawText, 'gbook', $_POST['ai_ticket'] ?? '', $_POST['ai_ts'] ?? 0))
	{
		showMsg('检测到不合规内容！','-1');
		exit();
	}
	$title = HtmlReplace( cn_substrR($title,60), 1 );
	if($title=='') $title = '无标题';
		$title = _Replace_Badword($title);

	if($reid != 0)
	{
		$row = $dsql->GetOne("Select msg From `sea_guestbook` where id='$reid' ");
		$row=is_array($row)?$row:array(); $msg = "<div class=\\'rebox\\'>".addslashes($row['msg'])."</div>\n".$msg;
	}
	$msg = _Replace_Badword($msg);
	$g_mid = isset($g_mid) ? intval($g_mid) : 0;
	//检查留言间隔时间（原子计数，避免先查后插并发穿透）；
	if(!empty($cfg_feedback_times) && !sea_server_limit_hit('guestbook:ip:' . $ip, 1, max(1, intval($cfg_feedback_times))))
	{
		ShowMsg("发布频繁，请稍后再操作！","-1");
		exit();
	}
	$query = "INSERT INTO `sea_guestbook`(title,mid,uname,uid,msg,ip,dtime,ischeck)
                  VALUES ('$title','{$g_mid}','$uname','$userid','$msg','$ip','$dtime','$needCheck'); ";
	$dsql->ExecuteNoneQuery($query);
	if($needCheck==1)
	{
		ShowMsg('感谢您的留言，我们会尽快回复您！','gbook.php',0,3000);
		exit();
	}
	else
	{
		ShowMsg('成功发送一则留言，但需审核后才能显示！','gbook.php',0,3000);
		exit();
	}
}
//显示所有留言
else
{
	if(isset($key) && is_string($key) && $key!=''){
	$key="您好，我想看".HtmlReplace($key).",多谢了";
	$title="求片";
	}else{
	$key='';
	$title='';
	}
	$page=empty($page) ? 1 : intval($page);
	if($page==0) $page=1;
	$tempfile = sea_ROOT."/templets/".$GLOBALS['cfg_df_style']."/".$GLOBALS['cfg_df_html']."/gbook.html";
	if($GLOBALS['cfg_mskin']!=0 AND $GLOBALS['cfg_mskin']!=3 AND $GLOBALS['cfg_mskin']!=4  AND $GLOBALS['isMobile']==1)
	{$tempfile = sea_ROOT."/templets/".$GLOBALS['cfg_df_mstyle']."/".$GLOBALS['cfg_df_html']."/gbook.html";}
	$content=loadFile($tempfile);

	//页面标签数据
	$gbIsLogin = !empty($_SESSION['sea_user_name']) ? 1 : 0;
	$gbUserid = $gbIsLogin ? intval($_SESSION['sea_user_id']) : 0;
	$gbUname = $gbIsLogin ? trim((string)$_SESSION['sea_user_name']) : '匿名网友';
	$gbPagesize = isset($cfg_gb_size) ? intval($cfg_gb_size) : 0;
	if($gbPagesize < 1) $gbPagesize = 20;
	$gbCountRow = $dsql->GetOne("select count(*) as dd from `sea_guestbook` where ischeck='1'");
	$gbTotal = is_array($gbCountRow) ? intval($gbCountRow['dd']) : 0;

	$t=$content;

	// 旧版留言模板兼容：{gbook:viewLeaveWord} / {gbook:main}
	if(strpos($t,'{gbook:viewLeaveWord}')!==false || strpos($t,'{gbook:main}')!==false)
	{
		$gbLegacyMain='<div class="leaveNavInfo"><h3><span id="adminleaveword"></span>'.htmlspecialchars((string)$GLOBALS['cfg_webname'],ENT_QUOTES,'UTF-8').'留言板</h3></div>';
		$gbLegacyForm=<<<'HTML'
<div class="sea_main"><div class="sea_main_1"><div class="sea_main_2">
<div class="sea_main_3"><div class="sea_main_4"><div class="sea_title" id="sea_title">我要留言</div></div></div>
<form id="f_leaveword" action="{gbook:action}" method="post" {if:{gbook:captcha}==1}onsubmit="return leaveWordgbook()"{else}onsubmit="return leaveWordgbook2()"{end if}>
{gbook:csrf}
<input type="hidden" value="{gbook:userid}" name="userid" />
<input type="hidden" value="{gbook:uname}" name="m_author" />
<div class="sea_main_5"><div class="sea_main_6">
<div class="sea_posttxt"><textarea class="sea_main_8" placeholder="请输入留言内容..." name="m_content" id="m_content"></textarea></div>
<div class="sea_postsub">
{if:{gbook:captcha}==1}<img id="vdimgck" src="/{seacms:sitepath}include/vdimgck.php" alt="看不清？点击更换" align="absmiddle" style="cursor:pointer;display:none;" onClick="this.src='/{seacms:sitepath}include/vdimgck.php?get='+new Date().getTime()+'_'+Math.random()"/>&nbsp;<input name="validate" type="text" placeholder="验证码" class="sea_main_9" id="vdcode" style="text-transform:uppercase;" onClick="document.getElementById('vdimgck').style.display='inline';" tabindex="3"/>&nbsp;{end if}<input type="submit" value="提交留言" class="sea_main_11"/>
</div></div></div></form>
</div></div></div>
<div class="sea_main_12"><ul class="sea_listul">
{seacms:gbooklist page=1 pagesize={gbook:pagesize} order=id}
<li class="sea_pannel"><div class="sea_pannel-box"><div class="sea_c-pd"><div class="sea_topwords"><span class="sea_text-name"><img class="sea_face" src="[gbooklist:avatar]">[gbooklist:nickname]</span><span class="sea_text-muted">发表于 [gbooklist:time style=yyyy-mm-dd]</span><span class="sea_text-red">#[gbooklist:i]</span></div><div class="sea_top-line">[gbooklist:msg]</div></div></div></li>
{/seacms:gbooklist}
</ul>
{if:{gbook:total}==0}<ul><li class="words">当前没有留言</li></ul>{end if}
<div class="sea_page"><div class="sea_page_box">[gbooklist:pagenumber len=5]</div></div>
</div>
<script type="text/javascript">window.SEA_AI_CHECK_URL="/{seacms:sitepath}include/ai_censor_api.php";</script>
<script type="text/javascript" src="/{seacms:sitepath}js/ai_censor.js"></script>
<script type="text/javascript" src="js/base.js"></script>
HTML;
		$gbLegacyStyle=<<<'HTML'
<style>
.sea_page{text-align:center;display:block;margin-top:20px;}
.sea_page_box{display:inline-block;zoom:1;*display:inline;margin:auto;}
.sea_page a{float:left;font-family:Tahoma;height:22px;line-height:22px;padding:0 8px;margin-left:3px;background-color:#ddd;border-radius:2px;font-size:12px;color:#405884;list-style:none;}
.sea_page a:link{color:#405884;text-decoration:none;}
.sea_page a:visited{color:#405884;text-decoration:none;}
.sea_page a:hover{color:#405884;text-decoration:none;background:#6394c8;}
.sea_page a:active{color:#405884;text-decoration:none;}
.sea_page .sea_num{float:left;font-family:Tahoma;height:22px;line-height:22px;padding:0 8px;margin-left:3px;background-color:#6394c8;border-radius:2px;font-size:12px;color:#fff;list-style:none;}
.sea_title{font-size:16px;margin-bottom:8px;font-weight:bold;}
.sea_main_6{list-style:none;}
.sea_main_8{width:100%;height:60px;border:0;background-color:#f5f5f52b;font-size:14px;line-height:22px;font-family:Microsoft YaHei;border:1px solid #0d0d0d1c;border-radius:2px;margin-bottom:6px;}
.sea_main_8 input,textarea{outline:none;border:#0d0d0d1c 1px solid;}
.sea_postsub{float:right;margin-right:2px;}
.sea_postsub img{align:middle;height:28px;line-height:30px;border:0;border-radius:2px;}
.sea_main_9{text-transform:uppercase;width:60px;height:28px;text-align:center;border-radius:2px;background-color:#f5f5f52b;border:1px solid #0d0d0d1c;align:middle;}
.sea_main_11{align:middle;cursor:pointer;color:#fff;width:80px;background-color:#5682b2;height:28px;border:0;border-radius:2px;}
.sea_listul{display:block;margin-top:10px;}
.sea_pannel{width:100%;overflow:hidden;list-style:none;border-bottom:1px solid #efefef;margin:20px 2px;}
.sea_pannel-box{padding:0px;}
.sea_face{float:left;border-radius:50%;width:40px;height:40px;}
.sea_text-name{margin-left:5px;font-size:14px;font-weight:bold;line-height:30px;}
.sea_text-muted{margin-left:5px;font-size:12px;color:#BBB;}
.sea_text-red{float:right;color:#3295d1;}
.sea_top-line{padding-left:45px;padding-top:3px;line-height:25px;}
.sea_top-line span{color:#ab1010;}
</style>
HTML;
		$t=str_replace('{gbook:main}',$gbLegacyMain,$t);
		$t=str_replace('{gbook:viewLeaveWord}',$gbLegacyForm,$t);
		if(stripos($t,'</head>')!==false)
		{
			$t=preg_replace('/<\/head>/i',$gbLegacyStyle.'</head>',$t,1);
		}
		else
		{
			$t=$gbLegacyStyle.$t;
		}
	}

	$t=str_replace(array(
		'{gbook:action}',
		'{gbook:csrf}',
		'{gbook:userid}',
		'{gbook:uname}',
		'{gbook:captcha}',
		'{gbook:pagesize}',
		'{gbook:total}'
	), array(
		'/'.$GLOBALS['cfg_cmspath'].'gbook.php?action=add',
		sea_form_csrf_field('guestbook'),
		$gbUserid,
		htmlspecialchars($gbUname, ENT_QUOTES, 'UTF-8'),
		$cfg_feedback_ck=='1' ? '1' : '0',
		$gbPagesize,
		$gbTotal
	), $t);
	$t=$mainClassObj->parseTopAndFoot($t);
	$t=$mainClassObj->parseHistory($t);
	$t=$mainClassObj->parseSelf($t);
	$t=$mainClassObj->parseGlobal($t);
	$t=$mainClassObj->parseAreaList($t);
	$t=$mainClassObj->parseMenuList($t,"");
	$t=$mainClassObj->parseVideoList($t,-444,'','');
	$t=$mainClassObj->parseNewsList($t,-444,'','');
	$t=$mainClassObj->parseCommentList($t,0);
	$t=$mainClassObj->parseGbookList($t);
	$t=$mainClassObj->parseTopicList($t);
	$t=replaceCurrentTypeId($t,-444);
	$t=$mainClassObj->parseIf($t);
	$t=str_replace("{seacms:runinfo}",getRunTime($t1),$t);
	$t=str_replace("{seacms:member}",front_member(),$t);
	echo $t;
	exit();
}
?>

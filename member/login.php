<?php
require_once(dirname(__DIR__)."/include/common.php");
//前置跳转start
$cs=$_SERVER["REQUEST_URI"];
if($GLOBALS['cfg_mskin']==3 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost$cs");}
if($GLOBALS['cfg_mskin']==4 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost");}
//前置跳转end
require_once(sea_INC."/main.class.php");
require_once(sea_ROOT."/include/messaging/config.php");
require_once(sea_ROOT."/include/sso/config.php");
require_once(sea_ROOT."/include/sso/buttons.php");
if($cfg_user==0)
{
	ShowMsg('系统已关闭会员功能!','../index.php');
	exit();
}
$front='front';
$hashstr=md5($cfg_dbpwd.$cfg_dbname.$cfg_dbuser.$front); //构造session安全码
$svali = $_SESSION['sea_ckstr'] ?? '';
// 兼容未携带 dopost 隐藏域的表单提交
$isLoginPost = (isset($dopost) && $dopost=='login')
	|| (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD']==='POST'
		&& (isset($_POST['userid']) || isset($_POST['pwd'])));
if($isLoginPost)
{
	if($cfg_feedback_ck=='1')
	{
		$validate = (isset($validate) && is_string($validate)) ? strtolower(trim($validate)) : '';
		$vdOk = $validate !== '' && is_scalar($svali) && (string)$svali !== '' && hash_equals(strtolower((string)$svali), $validate);
		ResetVdValue();
		if(!$vdOk)
		{
			ShowMsg('验证码不正确!','-1');
			exit();
		}
	}
	if(!isset($userid) || !is_string($userid) || $userid==='')
	{
		ShowMsg('请输入用户名!','-1');
		exit();
	}
	if(!isset($pwd) || !is_string($pwd) || $pwd==='')
	{
		ShowMsg('请输入密码!','-1');
		exit();
	}
	//登录失败频率限制：服务端维度 5 次失败锁定 15 分钟
	$loginNameRaw = isset($_POST['userid']) && is_string($_POST['userid']) ? $_POST['userid'] : (string)$userid;
	$failKey = sea_login_fail_key($loginNameRaw);
	if(sea_login_fail_locked($failKey,5,900))
	{
		ShowMsg('尝试次数过多，请15分钟后再试','login.php',0,5000);
		exit();
	}

$userid = RemoveXSS(stripslashes($userid));
$userid = addslashes(cn_substr($userid,60));

//登录后跳转地址
$member_to=$cfg_member_to;
if($member_to=="" || $member_to=='member.php'){$member_to='index.php';}

$pwdRaw = isset($_POST['pwd']) && is_string($_POST['pwd']) ? $_POST['pwd'] : (string)$pwd;
$row1=$dsql->GetOne("select * from sea_member where state=1 and username='$userid'");
$storedPwd = is_array($row1) ? (string)$row1['password'] : '';
$needsRehash = false;
$pwdOk = is_array($row1) && sea_password_check($pwdRaw, $storedPwd, $needsRehash);
if(is_array($row1) AND $row1['username']==$userid AND $pwdOk)
		{
					//旧截断MD5或旧加斜杠哈希透明升级为 password_hash
					if($needsRehash){
						$newHash = addslashes(password_hash($pwdRaw, PASSWORD_DEFAULT));
						$dsql->ExecuteNoneQuery("UPDATE sea_member SET password='$newHash' WHERE id=".intval($row1['id']));
					}
					sea_login_fail_clear($failKey);
					unset($_SESSION['member_login_fail']);
					session_regenerate_id(true);
					$_SESSION['sea_user_id'] = $row1['id'];
					$uid=$row1['id'];
					$_SESSION['sea_user_name'] = $row1['username'];
					sea_member_auth_revoke(false);
					sea_member_auth_issue($uid);
					sea_member_session_persist_cookie();
					if($row1['vipendtime']<time()){
						$_SESSION['sea_user_group'] = 2;
						$dsql->ExecuteNoneQuery("update `sea_member` set gid=2 where id=$uid");
						$_SESSION['hashstr']=$hashstr;
						$dsql->ExecuteNoneQuery("UPDATE `sea_member` set logincount=logincount+1 where id='$uid'");
						if($row1['gid'] !=2){
							ShowMsg("您购买的会员已到期，请注意续费!","$member_to",0,5000);
						}else{
							ShowMsg("成功登录，正在转向会员中心！","$member_to",0,3000);
						}
					}else{
						$_SESSION['sea_user_group'] = $row1['gid'];
						$_SESSION['hashstr']=$hashstr;
						$dsql->ExecuteNoneQuery("UPDATE `sea_member` set logincount=logincount+1 where id='$uid'");
						ShowMsg("成功登录，正在转向会员中心！","$member_to",0,3000);
					}
					
					exit();

		}
		else
		{
			sea_login_fail_add($failKey,900);
			ShowMsg("密码错误或账户已被禁用","login.php",0,3000);
			exit();
		}
}
else
{
	$tempfile = sea_ROOT."/templets/".$GLOBALS['cfg_df_style']."/".$GLOBALS['cfg_df_html']."/login.html";
	if($GLOBALS['cfg_mskin']!=0 AND $GLOBALS['cfg_mskin']!=3 AND $GLOBALS['cfg_mskin']!=4  AND $GLOBALS['isMobile']==1)
	{$tempfile = sea_ROOT."/templets/".$GLOBALS['cfg_df_mstyle']."/".$GLOBALS['cfg_df_html']."/login.html";}
	$content=loadFile($tempfile);
	$t=$content;
	$t=str_replace(array(
		'{login:action}',
		'{login:captcha}',
		'{login:findpwd}',
		'{login:regurl}',
		'{login:getpwdurl}'
	), array(
		'/'.$GLOBALS['cfg_cmspath'].'member/login.php',
		$cfg_feedback_ck=='1' ? '1' : '0',
		msg_findpwd_enabled() ? '1' : '0',
		'./reg.php',
		'./getpassword.php'
	), $t);
	$t=sso_replace_tags($t);
	$t=$mainClassObj->parseTopAndFoot($t);
	$t=$mainClassObj->parseHistory($t);
	$t=$mainClassObj->parseSelf($t);
	$t=$mainClassObj->parseGlobal($t);
	$t=$mainClassObj->parseAreaList($t);
	$t=$mainClassObj->parseNewsAreaList($t);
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

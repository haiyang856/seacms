<?php
require_once(dirname(__DIR__)."/include/common.php");
//前置跳转start
$cs=$_SERVER["REQUEST_URI"];
if($GLOBALS['cfg_mskin']==3 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost$cs");}
if($GLOBALS['cfg_mskin']==4 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost");}
//前置跳转end
require_once(sea_INC.'/main.class.php');
require_once(sea_INC.'/netpay/order.php');
require_once(sea_ROOT.'/include/messaging/config.php');
require_once(sea_ROOT.'/include/messaging/service.php');
require_once(sea_ROOT.'/include/sso/config.php');
require_once(sea_ROOT.'/include/sso/buttons.php');
if($cfg_user==0)
{
	ShowMsg('系统已关闭会员功能!','../index.php');
	exit();
}

$svali = $_SESSION['sea_ckstr'] ?? '';
$action = isset($action) ? trim($action) : '';
if($action=='reg')
{
	
$checkmail="/^[a-z0-9\-_\.]+@[a-z0-9]+\.[a-z0-9\-_\.]+$/i";
if(!preg_match($checkmail,$email)||!$email)
{
ShowMsg('请正确填写邮箱!','-1');
exit();
}
 
$dtime = time();

if($cfg_feedback_ck=='1')
{
$validate = empty($validate) ? '' : strtolower(trim($validate));
$vdOk = $validate !== '' && is_scalar($svali) && (string)$svali !== '' && hash_equals(strtolower((string)$svali), $validate);
ResetVdValue();
if(!$vdOk)
	{
		ShowMsg('验证码不正确!','-1');
		exit();
	}
}

// 注册手机号（与验证码配套）
$regPhone = isset($_POST['phone']) ? trim(stripslashes((string)$_POST['phone'])) : '';
$emailRaw = is_string($email) ? trim(stripslashes($email)) : '';
if($regPhone!=='' && !preg_match('/^1[3-9]\d{9}$/',$regPhone))
{
	ShowMsg('请填写正确的手机号!','-1');
	exit();
}
if($regPhone!==''){
	$pEsc = $dsql->realescape($regPhone);
	$phoneRow = $dsql->GetOne("select id from sea_member where phone='$pEsc'");
	if(is_array($phoneRow)){
		ShowMsg('该手机号已注册','-1');
		exit();
	}
}

// 启用注册验证时，按已启用的渠道校验验证码
$smsVerify = msg_regverify_on('sms') && msg_sms_enabled();
$mailVerify = msg_regverify_on('email') && msg_mail_enabled();
if($smsVerify || $mailVerify)
{
	$smsCode = isset($_POST['sms_code']) ? trim(stripslashes((string)$_POST['sms_code'])) : '';
	$mailCode = isset($_POST['email_code']) ? trim(stripslashes((string)$_POST['email_code'])) : '';
	$verified = false;
	if($smsCode!='')
	{
		if(!$smsVerify)
		{
			ShowMsg('短信注册验证未启用','-1');
			exit();
		}
		if($regPhone==='')
		{
			ShowMsg('请先填写手机号','-1');
			exit();
		}
		$vr = code_verify('register','sms',$regPhone,$smsCode);
		if($vr['ok']){$verified = true;}
		else{ShowMsg('短信验证码不正确或已过期','-1');exit();}
	}
	elseif($mailCode!='')
	{
		if(!$mailVerify)
		{
			ShowMsg('邮件注册验证未启用','-1');
			exit();
		}
		if($emailRaw==='' || !filter_var($emailRaw,FILTER_VALIDATE_EMAIL))
		{
			ShowMsg('请正确填写邮箱!','-1');
			exit();
		}
		$vr = code_verify('register','email',$emailRaw,$mailCode);
		if($vr['ok']){$verified = true;}
		else{ShowMsg('邮件验证码不正确或已过期','-1');exit();}
	}
	if(!$verified)
	{
		$tip = ($smsVerify && $mailVerify) ? '请先获取并填写短信或邮件验证码' : ($smsVerify ? '请先获取并填写短信验证码' : '请先获取并填写邮件验证码');
		ShowMsg($tip,'-1');
		exit();
	}
}

$rawPwd = isset($_POST['m_pwd']) && is_string($_POST['m_pwd']) ? $_POST['m_pwd'] : (string)$m_pwd;
$rawPwd2 = isset($_POST['m_pwd2']) && is_string($_POST['m_pwd2']) ? $_POST['m_pwd2'] : (string)$m_pwd2;
if(trim($rawPwd)<>trim($rawPwd2) || trim($rawPwd)=='')
	{
		ShowMsg('两次输入密码不一致或密码为空','-1');
		exit();
	}
if(mb_strlen(trim($rawPwd),'UTF-8') < 6)
	{
		ShowMsg('密码长度不能少于6位','-1');
		exit();
	}
	
$username = $m_user;
$username = RemoveXSS(stripslashes(trim((string)$username)));
$usernameLen = mb_strlen($username, 'UTF-8');
if ($usernameLen < 3 || $usernameLen > 20 || !preg_match('/^[A-Za-z0-9_\x{4e00}-\x{9fa5}]+$/u', $username)) {
	ShowMsg('用户名需为3-20位的中英文、数字或下划线','-1');
	exit();
}
$username = $dsql->realescape($username);
$email = RemoveXSS(stripslashes($email));
$email = addslashes(cn_substr($email,200));

$row1=$dsql->GetOne("select username  from sea_member where username='$username'");
$row1=is_array($row1)?$row1:array(); if(isset($row1['username']) && $row1['username']==$username)
{
		ShowMsg('用户已存在','-1');
		exit();
}
$row2=$dsql->GetOne("select email  from sea_member where email='$email'");
$row2=is_array($row2)?$row2:array(); if(isset($row2['email']) && $row2['email']==$email)
{
		ShowMsg('邮箱已存在','-1');
		exit();
}

// 三级分销：注册前校验邀请码，避免无效码被静默忽略
$distRef = '';
if (!empty($_POST['ref']) && is_string($_POST['ref'])) {
	$distRef = $_POST['ref'];
} elseif (!empty($_GET['ref']) && is_string($_GET['ref'])) {
	$distRef = $_GET['ref'];
} elseif (!empty($_COOKIE['sea_dist_ref']) && is_string($_COOKIE['sea_dist_ref'])) {
	$distRef = $_COOKIE['sea_dist_ref'];
}
$distRef = preg_replace('/[^A-Za-z0-9]/', '', (string)$distRef);
if ($distRef !== '') {
	require_once(sea_ROOT . '/include/dist/bootstrap.php');
	if (!dist_enabled()) {
		$distRef = '';
	} elseif (!preg_match('/^[A-Za-z0-9]{4,16}$/', $distRef)) {
		ShowMsg('邀请码格式不正确','-1');
		exit();
	} else {
		$distInv = $dsql->GetOne("SELECT u.uid,u.status,m.state AS mstate FROM sea_dist_user u LEFT JOIN sea_member m ON m.id=u.uid WHERE u.invite_code='" . addslashes($distRef) . "' limit 1");
		if (!is_array($distInv) || intval($distInv['status']) !== 1 || intval($distInv['mstate']) !== 1) {
			ShowMsg('邀请码不存在，请核对或留空','-1');
			exit();
		}
	}
}

	$pwd = password_hash($rawPwd, PASSWORD_DEFAULT);
	$ip = GetIP();
	$phoneSql = ($regPhone === '') ? 'NULL' : "'" . $dsql->realescape($regPhone) . "'";
	
	$regpoints=intval($cfg_regpoints);
	if($regpoints=="" OR empty($regpoints)){$regpoints=0;}
	if($username) {
		$dsql->ExecuteNoneQuery("INSERT INTO `sea_member`(id,username,password,email,phone,regtime,regip,state,gid,points,logincount,stime,vipendtime,msgstate,pic)
                  VALUES ('','$username','$pwd','$email',$phoneSql,'$dtime','$ip','1','2','$regpoints','1','1533686888','$dtime','y','uploads/user/a.png')");

		$newRow = $dsql->GetOne("select id from sea_member where username='$username'");
		$newUid = is_array($newRow) ? intval($newRow['id']) : 0;
		if ($newUid > 0) {
			if (function_exists('meili_sync_member')) meili_sync_member($newUid, 'upsert');
			if ($regpoints > 0) {
				netpay_log_points($newUid, 6, 'reg', $regpoints, '注册赠送积分');
			}
			// 三级分销：注册携带邀请码自动绑定（邀请码已在注册前校验）
			if ($distRef !== '') {
				require_once(sea_ROOT . '/include/dist/bootstrap.php');
				dist_bind($newUid, $distRef, 1, (isset($GLOBALS['isMobile']) && intval($GLOBALS['isMobile']) === 1) ? 'h5' : 'pc');
				setcookie('sea_dist_ref', '', time() - 86400, '/');
			}
		}

		$row=$dsql->GetOne("select id from sea_member where username='$username'");
		$row=is_array($row)?$row:array(); $uid=$row['id'];
		$_SESSION['sea_user_id'] = $uid;
		$_SESSION['sea_user_name'] = $username;
		$_SESSION['sea_user_group'] = 2;
		$front='front';
		$hashstr=md5($cfg_dbpwd.$cfg_dbname.$cfg_dbuser.$front);//构造session安全码
		$_SESSION['hashstr']=$hashstr;
		session_regenerate_id(true);
		sea_member_auth_revoke(false);
		sea_member_auth_issue($uid);
		sea_member_session_persist_cookie();
		$dsql->ExecuteNoneQuery("UPDATE `sea_member` set logincount=logincount+1 where id='$uid'");
		ShowMsg("注册成功，正在转向会员中心！","index.php",0,3000);exit;
		exit;
	}
}
else
{
	require_once(sea_ROOT.'/include/dist/config.php');
	//页面标签数据
	$regCaptcha = ($cfg_feedback_ck=='1' || msg_regverify_enabled()) ? '1' : '0';
	$regRefEnabled = dist_enabled() ? '1' : '0';
	$regRefValue = '';
	if (!empty($_GET['ref']) && is_string($_GET['ref'])) {
		$regRefValue = $_GET['ref'];
	} elseif (!empty($_COOKIE['sea_dist_ref']) && is_string($_COOKIE['sea_dist_ref'])) {
		$regRefValue = $_COOKIE['sea_dist_ref'];
	}
	$regRefValue = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$regRefValue));
	$regRefValue = substr($regRefValue, 0, 16);
	$regSmsOn = (msg_regverify_on('sms') && msg_sms_enabled()) ? '1' : '0';
	$regMailOn = (msg_regverify_on('email') && msg_mail_enabled() && trim((string)msg_cfg('smtpserver')) !== '' && trim((string)msg_cfg('smtpusermail')) !== '') ? '1' : '0';
	$regVerify = (msg_regverify_enabled() && ($regSmsOn === '1' || $regMailOn === '1')) ? '1' : '0';

	$tempfile = sea_ROOT."/templets/".$GLOBALS['cfg_df_style']."/".$GLOBALS['cfg_df_html']."/reg.html";
	if($GLOBALS['cfg_mskin']!=0 AND $GLOBALS['cfg_mskin']!=3 AND $GLOBALS['cfg_mskin']!=4  AND $GLOBALS['isMobile']==1)
	{$tempfile = sea_ROOT."/templets/".$GLOBALS['cfg_df_mstyle']."/".$GLOBALS['cfg_df_html']."/reg.html";}
	$content=loadFile($tempfile);
	$t=$content;
	$t=str_replace(array(
		'{register:action}',
		'{register:captcha}',
		'{register:ref}',
		'{register:refvalue}',
		'{register:sms}',
		'{register:mail}',
		'{register:verify}',
		'{register:loginurl}'
	), array(
		'/'.$GLOBALS['cfg_cmspath'].'member/reg.php?action=reg',
		$regCaptcha,
		$regRefEnabled,
		htmlspecialchars($regRefValue, ENT_QUOTES, 'UTF-8'),
		$regSmsOn,
		$regMailOn,
		$regVerify,
		'./login.php'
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

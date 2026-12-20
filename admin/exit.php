<?php 
require_once(dirname(__FILE__).'/../include/common.php');
require_once(sea_INC.'/check.admin.php');
$cuserLogin = new userLogin();
$cuserLogin->exitUser();
// 仅撤销后台设备令牌并销毁后台独立 Session，不影响前台会员登录态
sea_admin_auth_revoke();
sea_admin_session_destroy();
if(empty($needclose))
{
	header('location:index.php');
}
else
{
	$msg = "<script language='javascript'>
	if(document.all) window.opener=true;
	window.close();
	</script>";
	echo $msg;
}
?>
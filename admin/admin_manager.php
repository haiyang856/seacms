<?php 
require_once(dirname(__FILE__)."/config.php");
CheckPurview();
if(empty($action))
{
	$action = '';
}
$id = isset($id) ? intval($id) : 0;
$username = isset($username) ? trim((string)$username) : '';

if($action=="add")
{
	if(m_ereg("[^0-9a-zA-Z_@!\.-]",$pwd) || m_ereg("[^0-9a-zA-Z_@!\.-]",$username) || m_ereg("[^0-9a-zA-Z_@!\.-]",$pwd2))
	{
		ShowMsg("密码或用户名不合法，<br />请使用[0-9a-zA-Z_@!.-]内的字符！","-1",0,3000);
		exit();
	}
	if($pwd!=$pwd2)
	{
		ShowMsg("密码和确认密码不一样，请返回修改！","-1",0,3000);
		exit();
	}
	$row = $dsql->GetOne("Select count(*) as dd from `sea_admin` where name like '$username' ");
	$row=is_array($row)?$row:array(); if($row['dd']>0)
	{
		ShowMsg('用户名已存在！','-1');
		exit();
	}
	$groupid = $groupid ? intval($groupid) : 2;
	if(!in_array($groupid,array(1,2,3))) $groupid = 2;
	$pwdHash = addslashes(password_hash($pwd, PASSWORD_DEFAULT));

	$inquery = "Insert Into `sea_admin`(password,name,groupid,state) values('$pwdHash','$username',$groupid,1)";
	$dsql->ExecuteNoneQuery($inquery);
	ShowMsg('成功增加一个用户！','admin_manager.php');
	exit();
}
elseif($action=="save")
{
	$pwd = trim($pwd);
	$pwd2 = trim($pwd2);
	if(m_ereg("[^0-9a-zA-Z_@!\.-]",$pwd) || m_ereg("[^0-9a-zA-Z_@!\.-]",$username) || m_ereg("[^0-9a-zA-Z_@!\.-]",$pwd2))
	{
		ShowMsg("密码或用户名不合法，<br />请使用[0-9a-zA-Z_@!.-]内的字符！","-1",0,3000);
		exit();
	}
	if($pwd!=$pwd2)
	{
		ShowMsg("密码和确认密码不一样，请返回修改！","-1",0,3000);
		exit();
	}
	$dupRow = $dsql->GetOne("Select count(*) as dd from `sea_admin` where name='$username' and id<>'$id' ");
	$dupRow = is_array($dupRow) ? $dupRow : array();
	if(!empty($dupRow['dd']))
	{
		ShowMsg('用户名已存在！','-1');
		exit();
	}
	$pwdm = '';
	$pwdChanged = ($pwd != '');
	if($pwd!='')
	{
		$pwdm = ",pwd=''";
		$pwd = ",password='".addslashes(password_hash($pwd, PASSWORD_DEFAULT))."'";
	}
	$groupid = $groupid ? intval($groupid) : 2;
	if(!in_array($groupid,array(1,2,3))) $groupid = 2;
	$stateVal = intval($state);
	$oldRow = $dsql->GetOne("Select groupid,state from `sea_admin` where id='$id'");
	$oldRow = is_array($oldRow) ? $oldRow : array();
	$query = "Update `sea_admin` set name='$username',groupid='$groupid',state='$state' $pwd where id='$id'";
	$dsql->ExecuteNoneQuery($query);
	if($pwdChanged || $stateVal !== 1 || intval($oldRow['groupid'] ?? 0) !== $groupid)
	{
		sea_admin_auth_revoke_all($id);
	}
	ShowMsg("成功更改一个帐户！","admin_manager.php");
	exit();
}
elseif($action=="del")
{
	$rs = $dsql->ExecuteNoneQuery2("delete from `sea_admin` where id='$id' And id<>1 And id<>'".$cuserLogin->getUserID()."'");
	if($rs>0)
	{
		sea_admin_auth_revoke_all($id);
		header("Location:admin_manager.php");
	}
	else
	{
		ShowMsg("不能删除id为1的创建人帐号，不能删除自己！","admin_manager.php",0,3000);
	}
	exit();
}
elseif($action=="delall")
{
	if(empty($e_id))
	{
		ShowMsg("请选择需要删除的链接","-1");
		exit();
	}
	$deletedIds = array();
	foreach((array)$e_id as $eid)
	{
		$eid = intval($eid);
		if($eid > 0) $deletedIds[] = $eid;
	}
	$deletedIds = array_unique($deletedIds);
	if(empty($deletedIds))
	{
		ShowMsg("请选择需要删除的链接","-1");
		exit();
	}
	$ids = implode(',',$deletedIds);
	$dsql->ExecuteNoneQuery("delete from `sea_admin` where id in ($ids) And id<>1 And id<>'".$cuserLogin->getUserID()."'");
	foreach($deletedIds as $eid)
	{
		sea_admin_auth_revoke_all($eid);
	}
	header("Location:admin_manager.php");
	exit();
}
elseif($action=="savevcode")
{
	$v2 = (isset($_POST['vcode_open']) && $_POST['vcode_open']=="1") ? "1" : "0";
	if(@file_put_contents("../data/admin/adminvcode.txt",$v2)===false)
	{
		ShowMsg("保存失败，请检查 data/admin/adminvcode.txt 文件是否可写！","admin_manager.php",0,3000);
	}
	else
	{
		ShowMsg("成功保存设置!","admin_manager.php");
	}
	exit();
}
else
{
	include(sea_ADMIN.'/templets/admin_manager.htm');
	exit;
}

function getManagerLevel($groupid)
{
	if($groupid==1){
		return "系统管理员";
	}else if($groupid==2){
		return "网站编辑员";
	}else if($groupid==3){
		return "分销系统管理员";
	}else{
		return "未知类型";
	}
}

function getManagerState($s)
{
	if($s==1){
		return "激活";
	}else if($s==0){
		return "锁定";
	}else{
		return "未知";
	}
}
?>
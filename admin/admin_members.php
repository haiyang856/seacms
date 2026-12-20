<?php 
require_once(dirname(__FILE__)."/config.php");
require_once sea_INC.'/interaction.php';
require_once sea_INC.'/danmaku.php';
CheckPurview();
if(empty($ac))
{
	header('Location: admin_memberslist.php');
	exit();
}

if($ac=='clear')
{
	if(empty($uid1)&&empty($uname1))
	{
		ShowMsg("抱歉，没有搜索到需要删除的用户",'-1');
		exit();
	}else
	{
		$wheresql = "where";
		if(!empty($uid1)) $wheresql .= " uid in ($uid1) and";
		if(!empty($uname1)) 
		{
			$uname1 = str_replace('*','%',$uname1);
			$wheresql .= " username like '$uname1'";
		}
	}
	$sql = "delete from sea_member $wheresql";
	$ret = $dsql->ExecuteNoneQuery2($sql);
	if($ret==0)
	{
		ShowMsg("抱歉，没有搜索到需要删除的用户",'-1');
		exit();
	}elseif($ret==-1)
	{
		ShowMsg("请正确填写条件",'-1');
		exit();
	}
	else
	{
		ShowMsg("删除成功",'-1');
		exit();
	}
}elseif($ac=='edit')
{
	$id=intval($id);
	$muteStatus = ci_mute_status($id);
	$row = $dsql->GetOne("select * from sea_member where id='$id'");
	if(!is_array($row))
	{
		ShowMsg("该会员不存在或已被删除","admin_memberslist.php");
		exit();
	}
}
elseif($ac=='editsave')
{
	if($_SERVER['REQUEST_METHOD'] !== 'POST')
	{
		ShowMsg('请通过会员编辑表单提交保存','-1');
		exit();
	}
	$id = intval($id);
	$gid = intval($gid);
	$upoints = intval($upoints);
	$email = isset($email) ? trim((string)$email) : '';
	if($email !== '' && !filter_var(stripslashes($email), FILTER_VALIDATE_EMAIL))
	{
		ShowMsg('邮箱格式不正确，请填写正确的邮箱地址','-1');
		exit();
	}

	// 只有表单实际提交 mute_days 才修改禁言；未勾选“修改禁言”时保持原值。
	$muteDays = null;
	if(array_key_exists('mute_days', $_POST))
	{
		$muteDays = trim((string)$_POST['mute_days']);
		if($muteDays !== '' && !preg_match('/^\d+$/D', $muteDays))
		{
			ShowMsg('禁言天数只能为留空、0 或正整数', '-1');
			exit();
		}
		if($muteDays !== '' && intval($muteDays) > 36500)
		{
			ShowMsg('禁言天数不能超过 36500 天', '-1');
			exit();
		}
	}
	$muteReason = isset($_POST['mute_reason']) ? trim(stripslashes((string)$_POST['mute_reason'])) : '';

	$vipendtime2=strtotime($vipendtime);


	$ustate = intval($ustate);
	if($delpic==1){$picsql="update sea_member set pic='' where id=$id";$dsql->ExecuteNoneQuery($picsql);}
		if($psd =="")
			{$sql="update sea_member set gid=$gid,points=$upoints,email='$email',state=$ustate,vipendtime='$vipendtime2' where id=$id";}
		else
			{
				$psd=addslashes(password_hash($psd, PASSWORD_DEFAULT));
				$sql="update sea_member set gid=$gid,points=$upoints,email='$email',state=$ustate,password='$psd',vipendtime='$vipendtime2' where id=$id";}
				
	if($dsql->ExecuteNoneQuery($sql))
	{
		meili_sync_member($id, 'upsert');
		if($muteDays !== null)
		{
			$adminName = (string)($cuserLogin->userName ?? ($_SESSION['sea_admin_name'] ?? 'admin'));
			if(!ci_set_mute($id, $muteDays, $muteReason, $adminName))
			{
				ShowMsg('会员资料已更新，但禁言设置保存失败（会员可能不存在）', '-1');
				exit();
			}
		}
		ShowMsg("更新成功",'?ac=edit&id='.$id);
	}
	else
	{
		ShowMsg("更新失败，请检查输入是否正确",'-1');
	}
		exit();
}elseif($ac=='del')
{	
	$sql = "delete from sea_member where id='$id'";
	if($dsql->ExecuteNoneQuery($sql))
	{
		meili_sync_member(intval($id), 'delete');
		ShowMsg("删除成功",'admin_members.php');
	}else
	{
		ShowMsg("删除失败",'admin_members.php');
	}
	exit();
}
elseif($ac=='del2')
{	
	$sql = "delete from sea_member where id='$id'";
	if($dsql->ExecuteNoneQuery($sql))
	{
		meili_sync_member(intval($id), 'delete');
		ShowMsg("删除成功",'admin_memberslist.php');
	}else
	{
		ShowMsg("删除失败",'admin_memberslist.php');
	}
	exit();
}
elseif($ac=='delall')
{	
	if(empty($uidarray))
	{
		ShowMsg("请选择要删除的用户",'-1');
		exit();
	}
	$delIds = array();
	foreach($uidarray as $id)
	{
		$sql = "delete from sea_member where id='$id'";
		$dsql->ExecuteNoneQuery($sql);
		$delIds[] = intval($id);
	}
	if (!empty($delIds)) meili_sync_members($delIds, 'delete');
	ShowMsg("删除成功",'admin_members.php');
	exit();
}
elseif($ac=='delall2')
{	
	if(empty($uidarray))
	{
		ShowMsg("请选择要删除的用户",'-1');
		exit();
	}
	$delIds = array();
	foreach($uidarray as $id)
	{
		$sql = "delete from sea_member where id='$id'";
		$dsql->ExecuteNoneQuery($sql);
		$delIds[] = intval($id);
	}
	if (!empty($delIds)) meili_sync_members($delIds, 'delete');
	ShowMsg("删除成功",'admin_memberslist.php');
	exit();
}
include(sea_ADMIN.'/templets/admin_members.htm');
exit();

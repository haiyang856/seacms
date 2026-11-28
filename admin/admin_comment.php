<?php 
require_once(dirname(__FILE__)."/config.php");
CheckPurview();
if(empty($action))
{
	$action = '';
}

$id = empty($id) ? 0 : intval($id);
$whereStr = '';
if(!isset($page)) $page=1;
if(!isset($TotalPage)) $TotalPage=0;
if(!isset($TotalResult)) $TotalResult=0;
if(!isset($numPerPage)) $numPerPage=20;
if(!isset($keyword)) $keyword='';

if($action=="editcomsave")
{
	delcommentcache(intval($id));
	$msg = cn_substrR($msg,2500);
	$adminmsg = trim($adminmsg);
	if($adminmsg!="")
	{
		$adminmsg = cn_substrR($adminmsg,1500);
		$adminmsg = str_replace("<","&lt;",$adminmsg);
		$adminmsg = str_replace(">","&gt;",$adminmsg);
		$adminmsg = str_replace("  ","&nbsp;&nbsp;",$adminmsg);
		$adminmsg = str_replace("\r\n","<br/>\n",$adminmsg);
		$msg = $msg."<br/>\n"."<span>管理员回复： $adminmsg</span>\n";
	}
	$query = "update `sea_comment` set username='$username',msg='$msg',ischeck=1 where id=$id";
	$dsql->ExecuteNoneQuery($query);
	ShowMsg("成功回复一则评论！","admin_comment.php");
	exit();
}
if($action=="editgbooksave")
{
	$msg = cn_substrR($msg,2500);
	$adminmsg = trim($adminmsg);
	if($adminmsg!="")
	{
		$adminmsg = cn_substrR($adminmsg,1500);
		$adminmsg = str_replace("<","&lt;",$adminmsg);
		$adminmsg = str_replace(">","&gt;",$adminmsg);
		$adminmsg = str_replace("  ","&nbsp;&nbsp;",$adminmsg);
		$adminmsg = str_replace("\r\n","<br/>\n",$adminmsg);
		$msg = $msg."<br/>\n"."<span>管理员回复： $adminmsg</span>\n";
	}
	$query = "update `sea_guestbook` set uname='$uname',msg='$msg',ischeck=1 where id=$id";
	$dsql->ExecuteNoneQuery($query);
	ShowMsg("成功回复一则留言！","admin_comment.php?action=gbook");
	exit();
}
elseif($action=="delcomment")
{
	delcommentcache(intval($id));
	$dsql->ExecuteNoneQuery("delete from sea_comment where id=".intval($id));
	ShowMsg("成功删除一则评论！","admin_comment.php");
	exit();
}
elseif($action=="delallcomment")
{
	if(empty($e_id))
	{
		ShowMsg("请选择需要删除的评论","admin_comment.php");
		exit();
	}
	$ids = implode(',',array_map('intval',(array)$e_id));
	delcommentcache($ids);
	$dsql->ExecuteNoneQuery("delete from sea_comment where id in(".$ids.")");
	ShowMsg("成功删除所选评论！","admin_comment.php");
	exit();
}
elseif($action=="deltotalcomment")
{
	@cache_clear(sea_ROOT.'/data/cache/review/0');
	$dsql->ExecuteNoneQuery("delete from sea_comment");
	ShowMsg("成功删除所有评论！","admin_comment.php");
	exit();
}
elseif($action=="checkcomment")
{
	if(empty($e_id))
	{
		ShowMsg("请选择需要审核的评论","admin_comment.php");
		exit();
	}
	$ids = implode(',',array_map('intval',(array)$e_id));
	$dsql->ExecuteNoneQuery("update sea_comment set ischeck=1 where id in(".$ids.")");
	ShowMsg("成功审核所选评论！","admin_comment.php");
	exit();
}
elseif($action=="gbook" || $action=="viewgbook" || $action=="editgbook")
{
	include(sea_ADMIN.'/templets/admin_gbook.htm');
	exit();
}
elseif($action=="delgbook")
{
	$dsql->ExecuteNoneQuery("delete from sea_guestbook where id=".intval($id));
	ShowMsg("成功删除一则留言！","admin_comment.php?action=gbook");
	exit();
}
elseif($action=="delallgbook")
{
	if(empty($e_id))
	{
		ShowMsg("请选择需要删除的留言","admin_comment.php?action=gbook");
		exit();
	}
	$ids = implode(',',array_map('intval',(array)$e_id));
	$dsql->ExecuteNoneQuery("delete from sea_guestbook where id in(".$ids.")");
	ShowMsg("成功删除所选留言！","admin_comment.php?action=gbook");
	exit();
}
elseif($action=="delallreporterror")
{
	if(empty($e_id))
	{
		ShowMsg("请选择需要删除的报错","admin_comment.php?action=reporterror");
		exit();
	}
	$ids = implode(',',array_map('intval',(array)$e_id));
	$dsql->ExecuteNoneQuery("delete from sea_erradd where id in(".$ids.")");
	ShowMsg("成功删除所选报错！","admin_comment.php?action=reporterror");
	exit();
}
elseif($action=="deltotalgbook")
{
	$dsql->ExecuteNoneQuery("delete from sea_guestbook");
	ShowMsg("成功删除所有留言！","admin_comment.php?action=gbook");
	exit();
}
elseif($action=="deltotalreporterror")
{
	$dsql->ExecuteNoneQuery("delete from sea_erradd");
	ShowMsg("成功删除所有报错！","admin_comment.php?action=reporterror");
	exit();
}
elseif($action=="checkgbook")
{
	if(empty($e_id))
	{
		ShowMsg("请选择需要审核的留言","admin_comment.php?action=gbook");
		exit();
	}
	$ids = implode(',',array_map('intval',(array)$e_id));
	$dsql->ExecuteNoneQuery("update sea_guestbook set ischeck=1 where id in(".$ids.")");
	ShowMsg("成功审核所选留言！","admin_comment.php?action=gbook");
	exit();
}
elseif($action=="checkallreporterror")
{
	if(empty($e_id))
	{
		ShowMsg("请选择需要审核的留言","admin_comment.php?action=gbook");
		exit();
	}
	$ids = implode(',',array_map('intval',(array)$e_id));
	$dsql->ExecuteNoneQuery("update sea_erradd set ischeck=1 where id in(".$ids.")");
	ShowMsg("成功标记所有报错！","admin_comment.php?action=reporterror");
	exit();
}
elseif($action=="delreporterror")
{
	$dsql->ExecuteNoneQuery("delete from sea_erradd where id=".intval($id));
	ShowMsg("成功删除一条报错信息！","admin_comment.php?action=reporterror");
	exit();
}
elseif($action=="checkreporterror")
{
	$dsql->ExecuteNoneQuery("UPDATE sea_erradd SET ischeck =1 WHERE id =".$id);
	ShowMsg("成功处理完成一条报错信息！","admin_comment.php?action=reporterror");
	exit();
}
elseif($action=="delallreporterror")
{
	if(empty($e_id))
	{
		ShowMsg("请选择需要删除的信息","admin_comment.php?action=reporterror");
		exit();
	}
	$ids = implode(',',array_map('intval',(array)$e_id));
	$dsql->ExecuteNoneQuery("delete from sea_erradd where id in(".$ids.")");
	ShowMsg("成功删除所选信息！","admin_comment.php?action=reporterror");
	exit();
}

else
{
	include(sea_ADMIN.'/templets/admin_comment.htm');
	exit();
}

function delcommentcache($id)
{
	global $dsql;
	$dsql->setQuery("select v_id from sea_comment where id in (".$id.")");
	$dsql->Execute("delcommentcache");
	while($row = $dsql->GetArray("delcommentcache"))
	{
		if(file_exists(sea_DATA.'/cache/review/0/'.$row['v_id'].'.js'))
		{
			delfile(sea_DATA.'/cache/review/0/'.$row['v_id'].'.js');
		}
	}
}

function IsCheck($st)
{
	return $st==1 ? "[已审核]" : "<font color='red'>[未审核]</font>";
}
?>
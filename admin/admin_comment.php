<?php 
require_once(dirname(__FILE__)."/config.php");
require_once sea_INC.'/interaction.php';
require_once sea_INC.'/meili_search.php';
CheckPurview();
if(empty($action))
{
	$action = '';
}
$commentWriteActions = array('editcomsave','delcomment','delallcomment','deltotalcomment','hidecomment','restorecomment','editgbooksave','checkgbook','checkallgbook','checktotalgbook','delgbook','delallgbook','deltotalgbook','checkreporterror','checkallreporterror','checktotalreporterror','delreporterror','delallreporterror','deltotalreporterror');
if($_SERVER['REQUEST_METHOD'] !== 'POST' && in_array($action, $commentWriteActions, true))
{
	ShowMsg('请通过后台表单提交写操作（CSRF 校验未通过）','-1');
	exit();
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
	$commentId = intval($id);
	$ownsComment = $dsql->GetOne("select id from sea_comment where id=$commentId and m_type=0");
	if(!is_array($ownsComment))
	{
		ShowMsg("需要编辑的视频评论不存在或类型不匹配！","-1");
		exit();
	}
	delcommentcache($commentId);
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
	meili_sync_comment($id, 'upsert');
	ShowMsg("成功回复一则评论！","admin_comment.php");
	exit();
}
if($action=="editgbooksave")
{
	// 留言内容按纯文本入库：换行标签还原为换行、解码已有实体后统一转义，
	// 避免后台粘贴 HTML 造成存储型 XSS（前台 parseGbookList 输出侧不再转义）
	$msg = str_ireplace(array('<br/>','<br />','<br>'), "\n", (string)$msg);
	$msg = TrimMsg(cn_substrR(html_entity_decode($msg, ENT_QUOTES, 'UTF-8'), 2500));
	$uname = TrimMsg(cn_substrR((string)$uname, 60));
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
	$commentId = intval($id);
	$ownsComment = $dsql->GetOne("select id from sea_comment where id=$commentId and m_type=0");
	if(!is_array($ownsComment))
	{
		ShowMsg("需要删除的视频评论不存在或类型不匹配！","-1");
		exit();
	}
	ci_delete_comment($commentId);
	ShowMsg("成功删除一则评论！","admin_comment.php");
	exit();
}
elseif($action=="hidecomment" || $action=="restorecomment")
{
	$isAjax = (string)($_POST['ajax'] ?? '') === '1';
	$commentId = intval($id);
	$ownsComment = $dsql->GetOne("select id from sea_comment where id=$commentId and m_type=0");
	if(!is_array($ownsComment))
	{
		if($isAjax)
		{
			header('Content-Type:application/json;charset=utf-8');
			echo json_encode(array('ok'=>false,'msg'=>'需要操作的视频评论不存在或类型不匹配！'), JSON_UNESCAPED_UNICODE);
			exit();
		}
		ShowMsg("需要操作的视频评论不存在或类型不匹配！","-1");
		exit();
	}
	$hidden = $action === 'hidecomment';
	$adminName = (string)($cuserLogin->userName ?? ($_SESSION['sea_admin_name'] ?? 'admin'));
	$reason = $hidden ? '后台评论列表人工隐藏' : '';
	if(!ci_set_comment_hidden($commentId, $hidden, $adminName, $reason))
	{
		if($isAjax)
		{
			header('Content-Type:application/json;charset=utf-8');
			echo json_encode(array('ok'=>false,'msg'=>'评论状态更新失败！'), JSON_UNESCAPED_UNICODE);
			exit();
		}
		ShowMsg("评论状态更新失败！","-1");
		exit();
	}
	$resultMsg = $hidden ? "已隐藏该评论！" : "已恢复该评论！";
	if($isAjax)
	{
		header('Content-Type:application/json;charset=utf-8');
		echo json_encode(array('ok'=>true,'msg'=>$resultMsg,'hidden'=>$hidden,'reason'=>$reason), JSON_UNESCAPED_UNICODE);
		exit();
	}
	ShowMsg($resultMsg,"admin_comment.php");
	exit();
}
elseif($action=="delallcomment")
{
	if(empty($e_id))
	{
		ShowMsg("请选择需要删除的评论","admin_comment.php");
		exit();
	}
	$commentIds = array_values(array_unique(array_filter(array_map('intval',(array)$e_id))));
	if(!$commentIds)
	{
		ShowMsg("请选择需要删除的评论","admin_comment.php");
		exit();
	}
	$ids = implode(',',$commentIds);
	$owned = array();
	$dsql->SetQuery("select id from sea_comment where id in($ids) and m_type=0");
	$dsql->Execute('admin_video_comment_ids');
	while($ownedRow=$dsql->GetArray('admin_video_comment_ids')) $owned[] = intval($ownedRow['id']);
	foreach($owned as $commentId) ci_delete_comment($commentId);
	ShowMsg("成功删除所选评论！","admin_comment.php");
	exit();
}
elseif($action=="deltotalcomment")
{
	@cache_clear(sea_ROOT.'/data/cache/review/0');
	$allIds = array();
	$dsql->SetQuery("SELECT id FROM sea_comment WHERE m_type=0");
	$dsql->Execute('all_video_comment_ids');
	while($idRow=$dsql->GetArray('all_video_comment_ids')) $allIds[]=intval($idRow['id']);
	if($allIds){ $idList=implode(',',$allIds); $dsql->ExecuteNoneQuery("DELETE FROM sea_ai_censor WHERE src='comment' AND rid IN($idList)"); $dsql->ExecuteNoneQuery("DELETE FROM sea_comment_vote WHERE cid IN($idList)"); }
	$dsql->ExecuteNoneQuery("delete from sea_comment where m_type=0");
	$dsql->ExecuteNoneQuery("delete from sea_comment_report where m_type=0");
	if (!empty($allIds)) {
		meili_sync_comments($allIds, 'delete');
	}
	ShowMsg("成功删除所有视频评论！","admin_comment.php");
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
	$isAjax = (string)($_POST['ajax'] ?? '') === '1';
	$gbIds = array();
	if(intval($id) > 0) $gbIds[] = intval($id);
	if(isset($e_id))
	{
		foreach((array)$e_id as $gbId)
		{
			$gbId = intval($gbId);
			if($gbId > 0) $gbIds[] = $gbId;
		}
	}
	$gbIds = array_values(array_unique($gbIds));
	if(!$gbIds)
	{
		if($isAjax)
		{
			header('Content-Type:application/json;charset=utf-8');
			echo json_encode(array('ok'=>false,'msg'=>'请选择需要审核的留言'), JSON_UNESCAPED_UNICODE);
			exit();
		}
		ShowMsg("请选择需要审核的留言","admin_comment.php?action=gbook");
		exit();
	}
	$idList = implode(',', $gbIds);
	$dsql->ExecuteNoneQuery("update sea_guestbook set ischeck=1 where id in(".$idList.")");
	if($isAjax)
	{
		header('Content-Type:application/json;charset=utf-8');
		echo json_encode(array('ok'=>true,'msg'=>'审核成功','ids'=>$gbIds), JSON_UNESCAPED_UNICODE);
		exit();
	}
	ShowMsg("成功审核所选留言！","admin_comment.php?action=gbook");
	exit();
}
elseif($action=="checkallgbook")
{
	$dsql->ExecuteNoneQuery("update sea_guestbook set ischeck=1");
	ShowMsg("成功审核所有留言！","admin_comment.php?action=gbook");
	exit();
}
elseif($action=="checktotalreporterror")
{
	$dsql->ExecuteNoneQuery("update sea_erradd set ischeck=1");
	ShowMsg("成功将全部报错标记为已处理！","admin_comment.php?action=reporterror");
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
	$isAjax = (string)($_POST['ajax'] ?? '') === '1';
	$errorId = intval($id);
	if($errorId <= 0)
	{
		if($isAjax)
		{
			header('Content-Type:application/json;charset=utf-8');
			echo json_encode(array('ok'=>false,'msg'=>'报错记录不存在！'), JSON_UNESCAPED_UNICODE);
			exit();
		}
		ShowMsg("报错记录不存在！","-1");
		exit();
	}
	$dsql->ExecuteNoneQuery("UPDATE sea_erradd SET ischeck =1 WHERE id =".$errorId);
	if($isAjax)
	{
		header('Content-Type:application/json;charset=utf-8');
		echo json_encode(array('ok'=>true,'msg'=>'成功处理完成一条报错信息！','id'=>$errorId,'ischeck'=>1), JSON_UNESCAPED_UNICODE);
		exit();
	}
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
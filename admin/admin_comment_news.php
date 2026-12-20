<?php 
require_once(dirname(__FILE__)."/config.php");
require_once sea_INC.'/interaction.php';
require_once sea_INC.'/meili_search.php';
CheckPurview();
if(empty($action))
{
	$action = '';
}

$id = empty($id) ? 0 : intval($id);
$commentWriteActions = array('editcomsave','delcomment','delallcomment','deltotalcomment','hidecomment','restorecomment');
if($_SERVER['REQUEST_METHOD'] !== 'POST' && in_array($action, $commentWriteActions, true))
{
	ShowMsg('请通过后台表单提交评论写操作，CSRF 校验未执行','-1');
	exit();
}
$whereStr = '';
if(!isset($page)) $page=1;
if(!isset($TotalPage)) $TotalPage=0;
if(!isset($TotalResult)) $TotalResult=0;
if(!isset($numPerPage)) $numPerPage=20;
if(!isset($keyword)) $keyword='';

if($action=="editcomsave")
{
	$row = $dsql->GetOne("select id from sea_comment where id=$id and m_type=1");
	if(!is_array($row))
	{
		ShowMsg("需要编辑的评论不存在！","-1");
		exit();
	}
	$username = addslashes(htmlspecialchars(stripslashes($username),ENT_QUOTES));
	$msg = stripslashes($msg);
	$msg = htmlspecialchars($msg,ENT_QUOTES);
	$msg = str_replace(array("&lt;br/&gt;","&lt;br /&gt;"),"<br/>",$msg);
	$msg = cn_substr(addslashes($msg),2500);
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
	delcommentcache($id);
	$query = "update `sea_comment` set username='$username',msg='$msg',ischeck=1 where id=$id and m_type=1";
	$dsql->ExecuteNoneQuery($query);
	meili_sync_comment($id, 'upsert');
	ShowMsg("成功回复一则评论！","admin_comment_news.php");
	exit();
}
elseif($action=="delcomment")
{
	$row = $dsql->GetOne("select id from sea_comment where id=$id and m_type=1");
	if(!is_array($row))
	{
		ShowMsg("需要删除的评论不存在！","-1");
		exit();
	}
	ci_delete_comment($id);
	ShowMsg("成功删除一则评论！","admin_comment_news.php");
	exit();
}
elseif($action=="hidecomment" || $action=="restorecomment")
{
	$isAjax = (string)($_POST['ajax'] ?? '') === '1';
	$row = $dsql->GetOne("select id from sea_comment where id=$id and m_type=1");
	if(!is_array($row))
	{
		if($isAjax)
		{
			header('Content-Type:application/json;charset=utf-8');
			echo json_encode(array('ok'=>false,'msg'=>'需要操作的新闻评论不存在！'), JSON_UNESCAPED_UNICODE);
			exit();
		}
		ShowMsg("需要操作的新闻评论不存在！","-1");
		exit();
	}
	$hidden = $action === 'hidecomment';
	$adminName = (string)($cuserLogin->userName ?? ($_SESSION['sea_admin_name'] ?? 'admin'));
	$reason = $hidden ? '后台评论列表人工隐藏' : '';
	if(!ci_set_comment_hidden($id, $hidden, $adminName, $reason))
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
	ShowMsg($resultMsg,"admin_comment_news.php");
	exit();
}
elseif($action=="delallcomment")
{
	$e_id = (isset($e_id) && is_array($e_id)) ? array_filter(array_map('intval',$e_id)) : array();
	if(empty($e_id))
	{
		ShowMsg("请选择需要删除的评论","admin_comment_news.php");
		exit();
	}
	$e_id = array_values(array_unique(array_filter(array_map('intval', $e_id))));
	if(!$e_id)
	{
		ShowMsg("请选择需要删除的评论","admin_comment_news.php");
		exit();
	}
	$ids = implode(',',$e_id);
	$owned = array();
	$dsql->SetQuery("select id from sea_comment where id in($ids) and m_type=1");
	$dsql->Execute('admin_news_comment_ids');
	while($ownedRow=$dsql->GetArray('admin_news_comment_ids')) $owned[] = intval($ownedRow['id']);
	foreach($owned as $commentId) ci_delete_comment($commentId);
	ShowMsg("成功删除所选评论！","admin_comment_news.php");
	exit();
}
elseif($action=="deltotalcomment")
{
	@cache_clear(sea_ROOT.'/data/cache/review/1');
	$allIds = array();
	$dsql->SetQuery("SELECT id FROM sea_comment WHERE m_type=1");
	$dsql->Execute('all_news_comment_ids');
	while($idRow=$dsql->GetArray('all_news_comment_ids')) $allIds[]=intval($idRow['id']);
	if($allIds){ $idList=implode(',',$allIds); $dsql->ExecuteNoneQuery("DELETE FROM sea_ai_censor WHERE src='comment' AND rid IN($idList)"); $dsql->ExecuteNoneQuery("DELETE FROM sea_comment_vote WHERE cid IN($idList)"); }
	$dsql->ExecuteNoneQuery("delete from sea_comment where m_type=1");
	$dsql->ExecuteNoneQuery("delete from sea_comment_report where m_type=1");
	if (!empty($allIds)) {
		meili_sync_comments($allIds, 'delete');
	}
	ShowMsg("成功删除所有新闻评论！","admin_comment_news.php");
	exit();
}
elseif($action=="delreporterror")
{
	$row = $dsql->GetOne("select id from sea_erradd where id=".$id);
	if(!is_array($row))
	{
		ShowMsg("需要删除的报错信息不存在！","-1");
		exit();
	}
	$dsql->ExecuteNoneQuery("delete from sea_erradd where id=".$id);
	ShowMsg("成功删除一条报错信息！","admin_comment_news.php");
	exit();
}
elseif($action=="delallreporterror")
{
	$e_id = (isset($e_id) && is_array($e_id)) ? array_filter(array_map('intval',$e_id)) : array();
	if(empty($e_id))
	{
		ShowMsg("请选择需要删除的信息","admin_comment_news.php");
		exit();
	}
	$ids = implode(',',$e_id);
	$dsql->ExecuteNoneQuery("delete from sea_erradd where id in(".$ids.")");
	ShowMsg("成功删除所选信息！","admin_comment_news.php");
	exit();
}
else
{
	include(sea_ADMIN.'/templets/admin_comment_news.htm');
	exit();
}

function delcommentcache($id)
{
	global $dsql;
	$dsql->setQuery("select v_id from sea_comment where id in (".$id.")");
	$dsql->Execute("delcommentcache");
	while($row = $dsql->GetArray("delcommentcache"))
	{
		if(file_exists(sea_DATA.'/cache/review/1/'.$row['v_id'].'.js'))
		{
			delfile(sea_DATA.'/cache/review/1/'.$row['v_id'].'.js');
		}
	}
}

function IsCheck($st)
{
	return $st==1 ? "[已审核]" : "<font color='red'>[未审核]</font>";
}
?>
<?php 
require_once("../../include/common.php");
require_once(sea_INC.'/interaction.php');

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$id = (isset($gid) && is_numeric($gid)) ? intval($gid) : 0;
$page = (isset($page) && is_numeric($page)) ? max(1, intval($page)) : 1;
$type = (isset($type) && is_numeric($type)) ? intval($type) : 1;
$pCount = 0;
$rlist = array();
$jsoncachefile = sea_DATA."/cache/review/$type/$id.js";
//缓存第一页的评论
if($page<2 && is_file($jsoncachefile))
{
	$json = @file_get_contents($jsoncachefile);
	if($json !== false && $json !== '')
	{
		$cacheData = json_decode($json, true);
		if(is_array($cacheData) && isset($cacheData['mlist']) && isset($cacheData['rlist']) && isset($cacheData['page']))
		{
			die($json);
		}
	}
}
$h = ReadData($id,$page);
$rlist = array();
if($page<2)
{
	CommentCacheWrite($jsoncachefile,$h);
}
die($h);	

//原子写入评论缓存：先写临时文件再 rename，避免并发写入产生半截文件
function CommentCacheWrite($file,$content)
{
	if(!is_string($content) || $content === '')
	{
		return false;
	}
	$dir = dirname($file);
	if(!is_dir($dir))
	{
		if(!@mkdir($dir,0755,true) && !is_dir($dir))
		{
			return false;
		}
	}
	$tmp = $dir . '/.' . basename($file) . '.' . getmypid() . '.' . bin2hex(random_bytes(4)) . '.tmp';
	$bytes = @file_put_contents($tmp,$content,LOCK_EX);
	if($bytes === false || $bytes !== strlen($content))
	{
		@unlink($tmp);
		return false;
	}
	@chmod($tmp,0644);
	if(!@rename($tmp,$file))
	{
		@unlink($tmp);
		return false;
	}
	return true;
}


function ReadData($id,$page)
{
	global $type,$pCount,$rlist,$cfg_pl_size;
	$vsize=20;
	$cfg_pl_size=intval($cfg_pl_size);
	if($cfg_pl_size !=0){$vsize=$cfg_pl_size;}
	$mlist = array();
	$replyList = array();
	if($id>0)
	{
		$mlist = Readmlist($id,$page,$vsize);
		$ids = array();
		foreach($rlist as $rid)
		{
			$rid = intval($rid);
			if($rid>0 && !in_array($rid,$ids,true))
			{
				$ids[] = $rid;
			}
		}
		if(!empty($ids))
		{
			$replyList = Readrlist($ids,1,10000);
		}
	}
	$data = array(
		'mlist' => $mlist,
		'rlist' => empty($replyList) ? new stdClass() : $replyList,
		'page' => array(
			'page' => intval($page),
			'count' => intval($pCount),
			'size' => intval($vsize),
			'type' => intval($type),
			'id' => intval($id)
		)
	);
	return FormatJson($data);
}

function Readmlist($id,$page,$size)
{
	global $dsql,$type,$pCount,$rlist;
	$id = intval($id);
	$page = max(1, intval($page));
	$size = max(1, intval($size));
	$type = intval($type);
	$ml=array();
	if($id>0)
	{
		$sqlCount = "SELECT count(*) as dd FROM sea_comment WHERE m_type=$type AND v_id=$id AND ischeck=1 AND report_hidden=0";
		$rs = $dsql->GetOne($sqlCount);
		$pCount = is_array($rs) ? intval(ceil($rs['dd']/$size)) : 0;
		$offset = ($page-1)*$size;
		$sql = "SELECT id,uid,username,dtime,reply,msg,agree,anti,pic,vote,ischeck,report_count,report_hidden FROM sea_comment WHERE m_type=$type AND v_id=$id AND ischeck=1 AND report_hidden=0 ORDER BY id DESC limit $offset,$size";
		$dsql->setQuery($sql);
		$dsql->Execute('commentmlist');
		while($row=$dsql->GetArray('commentmlist'))
		{
			$uid = intval($row['uid']);
			$upic = 'uploads/user/a.png';
			//优先按 uid 关联会员头像，避免按用户名拼接 SQL 导致二阶注入
			if($uid>0)
			{
				$picrow = $dsql->GetOne("select pic from sea_member where id=$uid");
			}
			else
			{
				$unameEsc = method_exists($dsql, 'realescape') ? $dsql->realescape((string)$row['username']) : addslashes((string)$row['username']);
				$picrow = $dsql->GetOne("select pic from sea_member where username='$unameEsc'");
			}
			if(is_array($picrow) && isset($picrow['pic']) && $picrow['pic']!=""){$upic=$picrow['pic'];}
			$reply = (string)$row['reply'].ReadReplyID($id,$row['reply'],$rlist);
			$ml[] = array(
				'cmid' => intval($row['id']),
				'uid' => $uid,
				'tmp' => '',
				'nick' => (string)$row['username'],
				'face' => '',
				'star' => '',
				'anony' => empty($row['username']) ? 1 : 0,
				'from' => (string)$row['username'],
				'time' => date("Y/n/j H:i:s", intval($row['dtime'])),
				'reply' => $reply,
				'content' => (string)$row['msg'],
				'agree' => intval($row['agree']),
				'aginst' => intval($row['anti']),
				'pic' => (string)$row['pic'],
				'vote' => (string)$row['vote'],
				'allow' => empty($row['anti']) ? '0' : '1',
				'check' => (string)$row['ischeck'],
				'report_count' => intval($row['report_count']),
				'upic' => (string)$upic
			);
		}
	}
	return $ml;
}

function Readrlist($ids,$page,$size)
{
	global $dsql,$type;
	$type = intval($type);
	$clean = array();
	if(is_array($ids))
	{
		foreach($ids as $v)
		{
			$v = intval($v);
			if($v>0 && !in_array($v,$clean,true)){$clean[]=$v;}
		}
	}
	else
	{
		foreach(explode(',',(string)$ids) as $v)
		{
			$v = intval($v);
			if($v>0 && !in_array($v,$clean,true)){$clean[]=$v;}
		}
	}
	$rl=array();
	if(empty($clean))
	{
		return $rl;
	}
	$idList = implode(',', $clean);
	$sql = "SELECT id,uid,username,dtime,reply,msg,agree,anti,pic,vote,ischeck,report_count,report_hidden FROM sea_comment WHERE m_type=$type AND id in ($idList) AND ischeck=1 AND report_hidden=0 ORDER BY id DESC";
	$dsql->setQuery($sql);
	$dsql->Execute('commentrlist');
	while($row=$dsql->GetArray('commentrlist'))
	{
		$rl[(string)$row['id']] = array(
			'uid' => intval($row['uid']),
			'tmp' => '',
			'nick' => (string)$row['username'],
			'face' => '',
			'star' => '',
			'anony' => empty($row['username']) ? 1 : 0,
			'from' => (string)$row['username'],
			'time' => (string)$row['dtime'],
			'reply' => (string)$row['reply'],
			'content' => (string)$row['msg'],
			'agree' => intval($row['agree']),
			'aginst' => intval($row['anti']),
			'pic' => (string)$row['pic'],
			'vote' => (string)$row['vote'],
			'allow' => empty($row['anti']) ? '0' : '1',
			'check' => (string)$row['ischeck']
		);
	}
	return $rl;
}

function ReadReplyID($gid,$cmid,&$rlist)
{
	global $dsql;
	$ReplyID = "";
	$visited = array();
	$cur = intval($cmid);
	$maxDepth = 20;
	$depth = 0;
	while($cur > 0 && $depth < $maxDepth)
	{
		if(isset($visited[$cur]))
		{
			break;
		}
		$visited[$cur] = true;
		if(!in_array($cur,$rlist,true))
		{
			$rlist[] = $cur;
		}
		$row = $dsql->GetOne("SELECT reply FROM sea_comment WHERE id=$cur limit 0,1");
		if(!is_array($row))
		{
			break;
		}
		$next = intval($row['reply']);
		if($next <= 0 || isset($visited[$next]))
		{
			break;
		}
		$ReplyID .= ",".$next;
		$cur = $next;
		$depth++;
	}
	return $ReplyID;
}

function FormatJson($data)
{
	$json = json_encode(
		$data,
		JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE
	);
	return $json === false ? '{"mlist":[],"rlist":{},"page":{}}' : $json;
}

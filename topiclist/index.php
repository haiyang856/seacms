<?php 
require_once(dirname(__FILE__)."/../include/common.php");
//前置跳转start
$cs=$_SERVER["REQUEST_URI"];
if($GLOBALS['cfg_mskin']==3 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost$cs");}
if($GLOBALS['cfg_mskin']==4 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost");}
//前置跳转end
require_once(sea_INC."/main.class.php");
 
$paras=str_replace(getfileSuffix(),'',$_SERVER['QUERY_STRING']);
if(strpos($paras,"-")>0){
	$parasArray=explode("-",$paras);
	$id=intval($parasArray[0]);
	$page=intval($parasArray[1]);
}else{
	$id=intval($paras);
	$page=1;
}
$id = isset($id) && is_numeric($id) ? $id : 0;
$page = isset($page) && is_numeric($page) ? $page : 1;
$id=intval($id);
$page=intval($page);
if($id==0){
	showmsg('参数丢失，请返回！', -1);
	exit;
}
echoTopic();

function echoTopic()
{
	global $dsql,$cfg_iscache,$mainClassObj,$page,$t1,$id;
	$sql="select id,name,template,enname from sea_topic where id =".$id;
	$row = $dsql->GetOne($sql);
	if(!is_array($row)) exit("不存在此专题");
	$cacheName="parse_topic_".$id.$GLOBALS['cfg_mskin'].$GLOBALS['isMobile'];
	$topicTemplatePath="/templets/".$GLOBALS['cfg_df_style']."/".$GLOBALS['cfg_df_html']."/".$row['template'];
	if($GLOBALS['cfg_mskin']!=0 AND $GLOBALS['cfg_mskin']!=3 AND $GLOBALS['cfg_mskin']!=4  AND $GLOBALS['isMobile']==1)
	{$topicTemplatePath="/templets/".$GLOBALS['cfg_df_mstyle']."/".$GLOBALS['cfg_df_html']."/".$row['template'];}
	$currentTopicId=$row['id'];

	$redisCacheActive = function_exists('redis_opt_guest_page_cache_allowed') && redis_opt_guest_page_cache_allowed();
	$redisCacheKey = '';
	$redisCacheHit = false;
	$content = '';
	if ($redisCacheActive) {
		$topicsVersion = function_exists('redis_opt_version') ? redis_opt_version('topics') : '1';
		$videosVersion = function_exists('redis_opt_version') ? redis_opt_version('videos') : '1';
		$newsVersion = function_exists('redis_opt_version') ? redis_opt_version('news') : '1';
		$tplMtime = @filemtime(sea_ROOT.$topicTemplatePath);
		$sig = serialize(array(
			'tid' => intval($id),
			'page' => intval($page),
			'mskin' => isset($GLOBALS['cfg_mskin']) ? $GLOBALS['cfg_mskin'] : '',
			'mobile' => isset($GLOBALS['isMobile']) ? $GLOBALS['isMobile'] : '',
			'style' => isset($GLOBALS['cfg_df_style']) ? $GLOBALS['cfg_df_style'] : '',
			'mstyle' => isset($GLOBALS['cfg_df_mstyle']) ? $GLOBALS['cfg_df_mstyle'] : '',
			'html' => isset($GLOBALS['cfg_df_html']) ? $GLOBALS['cfg_df_html'] : '',
			'basehost' => isset($GLOBALS['cfg_basehost']) ? $GLOBALS['cfg_basehost'] : '',
			'webname' => isset($GLOBALS['cfg_webname']) ? $GLOBALS['cfg_webname'] : '',
			'cmspath' => isset($GLOBALS['cfg_cmspath']) ? $GLOBALS['cfg_cmspath'] : '',
			'runmode' => isset($GLOBALS['cfg_runmode']) ? $GLOBALS['cfg_runmode'] : '',
			'publisharea_mtime' => @filemtime(sea_DATA . '/admin/publisharea.txt') ?: 0,
			'publishyear_mtime' => @filemtime(sea_DATA . '/admin/publishyear.txt') ?: 0,
			'tpl' => (string)$topicTemplatePath,
			'tplmtime' => $tplMtime === false ? 0 : intval($tplMtime),
			'topics_ver' => (string)$topicsVersion,
			'videos_ver' => (string)$videosVersion,
			'news_ver' => (string)$newsVersion,
		));
		$redisCacheKey = 'topic:content:v' . $topicsVersion . '.v' . $videosVersion . '.n' . $newsVersion . ':' . intval($id) . ':p' . intval($page) . ':' . md5($sig);
		$cached = function_exists('redis_opt_cache_get') ? redis_opt_cache_get($redisCacheKey, $redisCacheFound) : null;
		if (!empty($redisCacheFound) && is_string($cached) && $cached !== '') {
			$content = $cached;
			$redisCacheHit = true;
		}
	}
	$redisTtl = function_exists('redis_opt_list_ttl') ? redis_opt_list_ttl() : 300;
	$lockKey = '';
	$lockToken = null;
	if (!$redisCacheHit && $redisCacheActive && $redisCacheKey !== '') {
		$lockKey = $redisCacheKey;
		$lockToken = function_exists('redis_opt_stampede_lock') ? redis_opt_stampede_lock($lockKey, 5) : true;
		if ($lockToken === false) {
			usleep(60000);
			$cached = function_exists('redis_opt_cache_get') ? redis_opt_cache_get($lockKey, $redisCacheFound) : null;
			if (!empty($redisCacheFound) && is_string($cached) && $cached !== '') {
				$content = $cached;
				$redisCacheHit = true;
			}
			$lockToken = null;
		}
	}

	if (!$redisCacheHit) {
		//echo $topicId; 专题id
		$sql="select * from sea_topic where id='$id'";
		$rows=array();
		$dsql->SetQuery($sql);
		$dsql->Execute('al');
		while($rowr=$dsql->GetObject('al'))
		{
		$rows[]=$rowr;
		}
		unset($rowr);
		$aa=explode("ttttt",$rows[0]->vod);
		$topicDes=$rows[0]->des;
		$topicKeyword=$rows[0]->keyword;
		$topicName=$rows[0]->name;
		$topicContent=$rows[0]->content;
		$topicAddtime=$rows[0]->addtime;
		
		$topicPic=$rows[0]->pic;
		if(empty($topicPic)){$topicPic="/".$GLOBALS['cfg_cmspath']."pic/nopic.gif";}
		elseif(strpos($topicPic,'://')>0){$topicPic=$topicPic;}
		else{$topicPic=$GLOBALS['cfg_cmspath']."/".$topicPic;}
		
		$topicsPic=$rows[0]->spic;
		if(empty($topicsPic)){$topicsPic="/".$GLOBALS['cfg_cmspath']."pic/nopic.gif";}
		elseif(strpos($topicsPic,'://')>0){$topicsPic=$topicsPic;}
		else{$topicsPic=$GLOBALS['cfg_cmspath']."/".$topicsPic;}
		
		$topicgPic=$rows[0]->gpic;
		if(empty($topicgPic)){$topicgPic="/".$GLOBALS['cfg_cmspath']."pic/nopic.gif";}
		elseif(strpos($topicgPic,'://')>0){$topicgPic=$topicgPic;}
		else{$topicgPic=$GLOBALS['cfg_cmspath']."/".$topicgPic;}

		$page_size = getPageSizeOnCache($topicTemplatePath,"topicpage",$row['template']);
		if (empty($page_size)) $page_size=12;
		if(is_array($aa))
		{
			$TotalResult = count($aa)-1;
		}
		else
		{
			$TotalResult = 0;
		}
		$pCount = ceil($TotalResult/$page_size);
		if($cfg_iscache){
			if(chkFileCache($cacheName)){
				$content = getFileCache($cacheName);
			}else{
				$content = parseTopicPart($topicName,$topicTemplatePath,$id,$topicDes,$topicContent,$topicAddtime,$topicKeyword,$topicPic,$topicsPic,$topicgPic);
				$content = str_replace("{seacms:currrent_topic_id}",$currentTopicId,$content);
				setFileCache($cacheName,$content);
			}
		}else{
				$content = parseTopicPart($topicName,$topicTemplatePath,$id,$topicDes,$topicContent,$topicAddtime,$topicKeyword,$topicPic,$topicsPic,$topicgPic);
				$content = str_replace("{seacms:currrent_topic_id}",$currentTopicId,$content);
		}
		$content=$mainClassObj->ParsePageList($content,$id,$page,$pCount,$TotalResult,"topicpage",$currentTopicId);
		$content=$mainClassObj->parseNewsPageList($content,$id,1,$TotalResult,"topicnewspage",$currentTopicId);
		                       
		$content=$mainClassObj->parseIf($content);
		if ($redisCacheActive && $redisCacheKey !== '' && strlen($content) <= 524288) {
			if (function_exists('redis_opt_cache_set')) {
				redis_opt_cache_set($redisCacheKey, $content, $redisTtl);
			}
		}
		if (is_string($lockToken) && $lockToken !== '' && function_exists('redis_opt_stampede_unlock')) {
			redis_opt_stampede_unlock($lockKey, $lockToken);
		}
	}
	$content=str_replace("{seacms:member}",front_member(),$content);
	echo str_replace("{seacms:runinfo}",getRunTime($t1),$content);
}

function parseTopicPart($ptopicName,$templatePath,$id,$ptopicDes,$ptopicContent,$ptopicAddtime,$ptopicKeyword,$ptopicPic,$ptopicsPic,$ptopicgPic)
{
	global $mainClassObj;
	$content=loadFile(sea_ROOT.$templatePath);
	$content=$mainClassObj->parseTopAndFoot($content);
	$content = str_replace("{seacms:currenttypeid}",-444,$content);
	$content=$mainClassObj->parseHistory($content);
	$content=$mainClassObj->parseSelf($content);
	$content=$mainClassObj->parseGlobal($content);
	$content=$mainClassObj->parseMenuList($content,"",$currentTypeId);
	$content=$mainClassObj->parseAreaList($content);
	$content=$mainClassObj->parseVideoList($content,$currentTypeId,$id,'');
	$content=$mainClassObj->parseNewsList($content,$currentTypeId,'','');
	$content=$mainClassObj->parseCommentList($content,0);
	$content=$mainClassObj->parseGbookList($content);
	$content=$mainClassObj->parseTopicList($content);
	$content=$mainClassObj->parseLinkList($content);
	$content = str_replace("{seacms:topicname}",$ptopicName,$content);
	$content = str_replace("{seacms:topicdes}",$ptopicDes,$content);
	$content = str_replace("{seacms:topiccontent}",$ptopicContent,$content);
	$content = str_replace("{seacms:topicaddtime}",MyDate('Y-m-d H:i',$ptopicAddtime),$content);
	$content = str_replace("{seacms:topickeyword}",$ptopicKeyword,$content);
	$content = str_replace("{seacms:topicpic}",$ptopicPic,$content);
	$content = str_replace("{seacms:topicspic}",$ptopicsPic,$content);
	$content = str_replace("{seacms:topicgpic}",$ptopicgPic,$content);
	return $content;
}
?>
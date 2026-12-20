<?php 
require_once(dirname(__FILE__)."/../include/common.php");
//前置跳转start
$cs=$_SERVER["REQUEST_URI"];
if($GLOBALS['cfg_mskin']==3 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost$cs");}
if($GLOBALS['cfg_mskin']==4 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost");}
//前置跳转end
require_once(sea_INC."/main.class.php");

 

if($GLOBALS['cfg_runmode2']==2||$GLOBALS['cfg_newsparamset']==0){
	$paras=str_replace(getnewsfileSuffix(),'',$_SERVER['QUERY_STRING']);
	if(strpos($paras,"-")>0){
		$parasArray=explode("-",$paras);
		$tid=$parasArray[0];
		$page=$parasArray[1];
	}else{
		$tid=$paras;
		$page=1;
	}
	$tid = isset($tid) && is_numeric($tid) ? $tid : 0;
	$page = isset($page) && is_numeric($page) ? $page : 1;
}else{
	$paramIdName = isset($GLOBALS['cfg_newsparamid']) ? $GLOBALS['cfg_newsparamid'] : 'id';
	$paramPageName = isset($GLOBALS['cfg_newsparampage']) ? $GLOBALS['cfg_newsparampage'] : 'page';
	$tid = isset($GLOBALS[$paramIdName]) ? $GLOBALS[$paramIdName] : 0;
	$page = isset($GLOBALS[$paramPageName]) ? $GLOBALS[$paramPageName] : 1;
	$tid = isset($tid) && is_numeric($tid) ? $tid : 0;
	$page = isset($page) && is_numeric($page) ? $page : 1;
}
$tid=intval($tid);
$page=intval($page);
if($tid==0){
	showmsg('参数丢失，请返回！', -1);
	exit;
}
echoChannel($tid);

function echoChannel($typeId)
{
	global $dsql,$cfg_iscache,$mainClassObj,$page,$t1;
	$channelTmpName=getTypeTemplate($typeId,1);
	$channelTmpName=empty($channelTmpName) ? "newspage.html" : $channelTmpName;
	$channelTemplatePath = "/templets/".$GLOBALS['cfg_df_style']."/".$GLOBALS['cfg_df_html']."/".$channelTmpName;
	if($GLOBALS['cfg_mskin']!=0 AND $GLOBALS['cfg_mskin']!=3 AND $GLOBALS['cfg_mskin']!=4  AND $GLOBALS['isMobile']==1)
	{$channelTemplatePath = "/templets/".$GLOBALS['cfg_df_mstyle']."/".$GLOBALS['cfg_df_html']."/".$channelTmpName;}
	if (strpos(" ,".getHideTypeIDS().",",",".$typeId.",")>0) exit("<font color='red'>文章列表为空或被隐藏</font><br>");
	$pSize = getPageSizeOnCache($channelTemplatePath,"newspage",$channelTmpName);
	if (empty($pSize)) $pSize=12;
	$typeIds = getTypeId($typeId,1);
	$typename=getNewsTypeName($typeId);
	$newsListChannelAllowed = function_exists('meili_cache_channel_allowed') ? meili_cache_channel_allowed('news_list') : true;
	$redisListActive = $newsListChannelAllowed && function_exists('redis_opt_active') && redis_opt_active('list_cache_enabled');
	$newsVersion = function_exists('redis_opt_version') ? redis_opt_version('news') : '1';
	$newsTtl = function_exists('redis_opt_list_ttl') ? redis_opt_list_ttl() : 300;
	$newsCountTtl = function_exists('redis_opt_count_ttl') ? redis_opt_count_ttl() : 600;
	$TotalResult = null;
	if ($redisListActive) {
		$countKey = 'news:count:v' . $newsVersion . ':' . md5((string)$typeIds);
		$cachedCount = redis_opt_cache_get($countKey, $countFound);
		if ($countFound && is_numeric($cachedCount)) {
			$TotalResult = intval($cachedCount);
		}
	}
	if ($TotalResult === null) {
		$sql="select count(*) as dd from sea_news where tid in (".$typeIds.") AND n_recycled=0"; 
		$row = $dsql->GetOne($sql);
		if(is_array($row))
		{
			$TotalResult = intval($row['dd']);
		}
		else
		{
			$TotalResult = 0;
		}
		if ($redisListActive) {
			redis_opt_cache_set($countKey, $TotalResult, $newsCountTtl);
		}
	}
	$pCount = ceil($TotalResult/$pSize);
	$currentTypeId = $typeId;
	$listCacheKey = '';
	$listCacheHit = false;
	$content = '';
	if ($redisListActive && $page >= 1 && $page <= 20) {
		$tplMtime = @filemtime(sea_ROOT.$channelTemplatePath);
		$listSignature = serialize(array(
			'tid' => intval($typeId),
			'typeIds' => (string)$typeIds,
			'page' => intval($page),
			'psize' => intval($pSize),
			'mskin' => isset($GLOBALS['cfg_mskin']) ? $GLOBALS['cfg_mskin'] : '',
			'mobile' => isset($GLOBALS['isMobile']) ? $GLOBALS['isMobile'] : '',
			'style' => isset($GLOBALS['cfg_df_style']) ? $GLOBALS['cfg_df_style'] : '',
			'html' => isset($GLOBALS['cfg_df_html']) ? $GLOBALS['cfg_df_html'] : '',
			'tpl' => (string)$channelTemplatePath,
			'tplmtime' => $tplMtime === false ? 0 : intval($tplMtime),
			'ver' => (string)$newsVersion,
		));
		$listCacheKey = 'news:list:v' . $newsVersion . ':' . md5($listSignature);
		$cachedContent = redis_opt_cache_get($listCacheKey, $listCacheFound);
		if ($listCacheFound && is_string($cachedContent) && $cachedContent !== '') {
			$content = $cachedContent;
			$listCacheHit = true;
		}
	}
	if (!$listCacheHit) {
		$cacheName = "parse_channel_".$currentTypeId.$GLOBALS['cfg_mskin'].$GLOBALS['isMobile'];
		if($cfg_iscache){
			if(chkFileCache($cacheName)){
				$content = getFileCache($cacheName);
			}else{
				$content = parseChannelPart($channelTemplatePath,$currentTypeId);
				$content = str_replace("{newspagelist:typename}",$typename,$content);
				$content = str_replace("{newspagelist:keywords}",getNewsTypeKeywords($currentTypeId),$content);
				$content = str_replace("{newspagelist:description}",getNewsTypeDescription($currentTypeId),$content);
				$content = str_replace("{newspagelist:upid}",getUpId($typeId,1),$content);
				$content = str_replace("{newspagelist:typeid}",$currentTypeId,$content);
				setFileCache($cacheName,$content);
			}
		}else{
				$content = parseChannelPart($channelTemplatePath,$currentTypeId);
				$content = str_replace("{newspagelist:typename}",$typename,$content);
				$content = str_replace("{newspagelist:keywords}",getNewsTypeKeywords($currentTypeId),$content);
				$content = str_replace("{newspagelist:description}",getNewsTypeDescription($currentTypeId),$content);
				$content = str_replace("{newspagelist:upid}",getUpId($typeId,1),$content);
				$content = str_replace("{newspagelist:typeid}",$currentTypeId,$content);
		}
		$content=$mainClassObj->parseNewsPageList($content,$typeIds,$page,$pCount,'newspage',$currentTypeId);
		$content=$mainClassObj->parseIf($content);
		if ($redisListActive && $listCacheKey !== '' && strlen($content) <= 524288) {
			redis_opt_cache_set($listCacheKey, $content, $newsTtl);
		}
	}
	$content=str_replace("{seacms:member}",front_member(),$content);
	echo str_replace("{seacms:runinfo}",getRunTime($t1),$content) ;
}

function parseChannelPart($templatePath,$currentTypeId)
{
	global $mainClassObj;
	$content=loadFile(sea_ROOT.$templatePath);
	$content=$mainClassObj->parseTopAndFoot($content);
	$content = str_replace("{seacms:currenttypeid}",$currentTypeId,$content);
	$content=$mainClassObj->parseHistory($content);
	$content=$mainClassObj->parseSelf($content);
	$content=$mainClassObj->parseGlobal($content);
	$content=$mainClassObj->parseMenuList($content,"",$currentTypeId);
	$content=$mainClassObj->parseAreaList($content);
	$content=$mainClassObj->parseNewsAreaList($content);
	$content=$mainClassObj->parseVideoList($content,$currentTypeId,'','');
	$content=$mainClassObj->parseNewsList($content,$currentTypeId,'','');
	$content=$mainClassObj->parseCommentList($content,0);
	$content=$mainClassObj->parseGbookList($content);
	$content=$mainClassObj->parseTopicList($content);
	$content = str_replace("{newspagelist:typetext}",getTypeText($currentTypeId,1),$content);
	return $content;
}
?>
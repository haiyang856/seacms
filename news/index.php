<?php 
require_once(dirname(__FILE__)."/../include/common.php");
//前置跳转start
$cs=$_SERVER["REQUEST_URI"];
if($GLOBALS['cfg_mskin']==3 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost$cs");}
if($GLOBALS['cfg_mskin']==4 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost");}
//前置跳转end
require_once(sea_INC."/main.class.php");

echoIndex();

function echoIndex()
{
	global $cfg_iscache,$t1;;
	$cacheName="parsed_news".$GLOBALS['cfg_mskin'].$GLOBALS['isMobile'];
	$templatePath="/templets/".$GLOBALS['cfg_df_style']."/".$GLOBALS['cfg_df_html']."/newsindex.html";
	if($GLOBALS['cfg_mskin']!=0 AND $GLOBALS['cfg_mskin']!=3 AND $GLOBALS['cfg_mskin']!=4  AND $GLOBALS['isMobile']==1)
	{$templatePath="/templets/".$GLOBALS['cfg_df_mstyle']."/".$GLOBALS['cfg_df_html']."/newsindex.html";}
	$newsListChannelAllowed = function_exists('meili_cache_channel_allowed') ? meili_cache_channel_allowed('news_list') : true;
	$redisListActive = $newsListChannelAllowed && function_exists('redis_opt_active') && redis_opt_active('list_cache_enabled');
	$indexStr = '';
	$redisCacheHit = false;
	if ($redisListActive) {
		$newsVersion = function_exists('redis_opt_version') ? redis_opt_version('news') : '1';
		$tplMtime = @filemtime(sea_ROOT.$templatePath);
		$sig = serialize(array(
			'mskin' => isset($GLOBALS['cfg_mskin']) ? $GLOBALS['cfg_mskin'] : '',
			'mobile' => isset($GLOBALS['isMobile']) ? $GLOBALS['isMobile'] : '',
			'style' => isset($GLOBALS['cfg_df_style']) ? $GLOBALS['cfg_df_style'] : '',
			'html' => isset($GLOBALS['cfg_df_html']) ? $GLOBALS['cfg_df_html'] : '',
			'tpl' => (string)$templatePath,
			'tplmtime' => $tplMtime === false ? 0 : intval($tplMtime),
			'ver' => (string)$newsVersion,
		));
		$redisKey = 'news:index:v' . $newsVersion . ':' . md5($sig);
		$cached = redis_opt_cache_get($redisKey, $redisCacheFound);
		if ($redisCacheFound && is_string($cached) && $cached !== '') {
			$indexStr = $cached;
			$redisCacheHit = true;
		}
	}
	if (!$redisCacheHit) {
		if($cfg_iscache){
			if(chkFileCache($cacheName)){
				$indexStr = getFileCache($cacheName);
			}else{
				$indexStr = parseIndexPart($templatePath);
				setFileCache($cacheName,$indexStr);
			}
		}else{
				$indexStr = parseIndexPart($templatePath);
		}
		if ($redisListActive && strlen($indexStr) <= 524288) {
			$ttl = function_exists('redis_opt_list_ttl') ? redis_opt_list_ttl() : 300;
			redis_opt_cache_set($redisKey, $indexStr, $ttl);
		}
	}
	$indexStr=str_replace("{seacms:member}",front_member(),$indexStr);
	echo str_replace("{seacms:runinfo}",getRunTime($t1),$indexStr) ;
}

function parseIndexPart($templatePath)
{
	global $mainClassObj;
	$currentTypeId = -444;
	$content=loadFile(sea_ROOT.$templatePath);
	$content=$mainClassObj->parseTopAndFoot($content);
	$content=replaceCurrentTypeId($content,-444);
	$content=$mainClassObj->parseHistory($content);
	$content=$mainClassObj->parseSelf($content);
	$content=$mainClassObj->parseGlobal($content);
	$content=$mainClassObj->parseAreaList($content);
	$content=$mainClassObj->parseNewsAreaList($content);
	$content=$mainClassObj->parseMenuList($content,"",$currentTypeId);
	$content=$mainClassObj->parseVideoList($content,$currentTypeId,'','');
	$content=$mainClassObj->parseNewsList($content,$currentTypeId,'','');
	$content=$mainClassObj->parseCommentList($content,0);
	$content=$mainClassObj->parseGbookList($content);
	$content=$mainClassObj->parseLinkList($content);
	$content=$mainClassObj->parseIf($content);
	return $content;
}
?>
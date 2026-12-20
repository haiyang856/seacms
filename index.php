<?php
if(!file_exists("data/common.inc.php"))
{
    header("Location:install/index.php");
    exit();
}
require_once ("include/common.php");
//静态模式仅在首页静态文件已生成时才跳转，否则直接动态输出，避免 try_files 回落到 index.php 后无限重定向
if($cfg_runmode==0 && is_file(sea_ROOT.'/index'.$cfg_filesuffix2)){ header("Location:/index".$cfg_filesuffix2);exit;}

//前置跳转start
$cs=$_SERVER["REQUEST_URI"];
if($GLOBALS['cfg_mskin']==3 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost");}
if($GLOBALS['cfg_mskin']==4 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost");}
//前置跳转end

require_once sea_INC."/main.class.php";
echoIndex();
function echoIndex()
{
	global $cfg_iscache,$t1;
	$cacheName="parsed_index".$GLOBALS['cfg_mskin'].$GLOBALS['isMobile'];
	$templatePath="/templets/".$GLOBALS['cfg_df_style']."/".$GLOBALS['cfg_df_html']."/index.html";
	if($GLOBALS['cfg_mskin']!=0 AND $GLOBALS['cfg_mskin']!=3 AND $GLOBALS['cfg_mskin']!=4  AND $GLOBALS['isMobile']==1)
	{$templatePath="/templets/".$GLOBALS['cfg_df_mstyle']."/".$GLOBALS['cfg_df_html']."/index.html";}
	$siteIndexChannelAllowed = function_exists('meili_cache_channel_allowed') ? meili_cache_channel_allowed('site_index') : true;
	$redisListActive = $siteIndexChannelAllowed && function_exists('redis_opt_active') && redis_opt_active('list_cache_enabled');
	$indexStr = '';
	$redisCacheHit = false;
	$redisKey = '';
	$listTtl = 300;
	if ($redisListActive) {
		$listTtl = function_exists('redis_opt_list_ttl') ? redis_opt_list_ttl() : 300;
		$videosVersion = function_exists('redis_opt_version') ? redis_opt_version('videos') : '1';
		$newsVersion = function_exists('redis_opt_version') ? redis_opt_version('news') : '1';
		$tplMtime = @filemtime(sea_ROOT.$templatePath);
		$sig = serialize(array(
			'mskin' => isset($GLOBALS['cfg_mskin']) ? $GLOBALS['cfg_mskin'] : '',
			'mobile' => isset($GLOBALS['isMobile']) ? $GLOBALS['isMobile'] : '',
			'style' => isset($GLOBALS['cfg_df_style']) ? $GLOBALS['cfg_df_style'] : '',
			'html' => isset($GLOBALS['cfg_df_html']) ? $GLOBALS['cfg_df_html'] : '',
			'basehost' => isset($GLOBALS['cfg_basehost']) ? $GLOBALS['cfg_basehost'] : '',
			'webname' => isset($GLOBALS['cfg_webname']) ? $GLOBALS['cfg_webname'] : '',
			'cmspath' => isset($GLOBALS['cfg_cmspath']) ? $GLOBALS['cfg_cmspath'] : '',
			'runmode' => isset($GLOBALS['cfg_runmode']) ? $GLOBALS['cfg_runmode'] : '',
			'publisharea_mtime' => @filemtime(sea_DATA . '/admin/publisharea.txt') ?: 0,
			'publishyear_mtime' => @filemtime(sea_DATA . '/admin/publishyear.txt') ?: 0,
			'tpl' => (string)$templatePath,
			'tplmtime' => $tplMtime === false ? 0 : intval($tplMtime),
			'videos_ver' => (string)$videosVersion,
			'news_ver' => (string)$newsVersion,
		));
		$redisKey = 'index:home:v' . $videosVersion . '.n' . $newsVersion . ':' . md5($sig);
		$cached = function_exists('redis_opt_cache_get') ? redis_opt_cache_get($redisKey, $redisCacheFound) : null;
		if (!empty($redisCacheFound) && is_string($cached) && $cached !== '') {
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
		if ($redisListActive && $redisKey !== '' && strlen($indexStr) <= 524288) {
			if (function_exists('redis_opt_cache_set')) {
				redis_opt_cache_set($redisKey, $indexStr, $listTtl);
			}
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
	$content=$mainClassObj->parseSelf($content);
	$content=$mainClassObj->parseHistory($content);
	$content=$mainClassObj->parseGlobal($content);
	$content=$mainClassObj->parseAreaList($content);
	$content=$mainClassObj->parseNewsAreaList($content);
	$content=$mainClassObj->parseMenuList($content,"",$currentTypeId);
	$content=$mainClassObj->parseVideoList($content,$currentTypeId,'','');
	$content=$mainClassObj->parseNewsList($content,$currentTypeId,'','');
	$content=$mainClassObj->parseCommentList($content,0);
	$content=$mainClassObj->parseGbookList($content);
	$content=$mainClassObj->parseTopicList($content);
	$content=$mainClassObj->parseLinkList($content);
	$content=$mainClassObj->parseIf($content);
	return $content;
}

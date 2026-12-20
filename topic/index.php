<?php 
require_once(dirname(__FILE__)."/../include/common.php");
//前置跳转start
$cs=$_SERVER["REQUEST_URI"];
if($GLOBALS['cfg_mskin']==3 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost$cs");}
if($GLOBALS['cfg_mskin']==4 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost");}
//前置跳转end
require_once(sea_INC."/main.class.php");

 
$paras=str_replace(getfileSuffix(),'',$_SERVER['QUERY_STRING']);
$page=$paras;
$page = (isset($page) && is_numeric($page) ? $page : 0);
$page=intval($page);
if($page<1)$page=1;
echoTopicIndex();
function echoTopicIndex()
{
	global $mainClassObj,$cfg_iscache,$t1,$cfg_filesuffix2,$dsql,$page;
		$cacheName="parse_topic_index".$GLOBALS['cfg_mskin'].$GLOBALS['isMobile'];
		$templatePath="/templets/".$GLOBALS['cfg_df_style']."/".$GLOBALS['cfg_df_html']."/topicindex.html";
		if($GLOBALS['cfg_mskin']!=0 AND $GLOBALS['cfg_mskin']!=3 AND $GLOBALS['cfg_mskin']!=4  AND $GLOBALS['isMobile']==1)
		{$templatePath="/templets/".$GLOBALS['cfg_df_mstyle']."/".$GLOBALS['cfg_df_html']."/topicindex.html";}

	$redisCacheActive = function_exists('redis_opt_guest_page_cache_allowed') && redis_opt_guest_page_cache_allowed();
	$redisCacheKey = '';
	$redisCacheHit = false;
	$content = '';
	if ($redisCacheActive) {
		$topicsVersion = function_exists('redis_opt_version') ? redis_opt_version('topics') : '1';
		$videosVersion = function_exists('redis_opt_version') ? redis_opt_version('videos') : '1';
		$newsVersion = function_exists('redis_opt_version') ? redis_opt_version('news') : '1';
		$tplMtime = @filemtime(sea_ROOT.$templatePath);
		$sig = serialize(array(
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
			'tpl' => (string)$templatePath,
			'tplmtime' => $tplMtime === false ? 0 : intval($tplMtime),
			'topics_ver' => (string)$topicsVersion,
			'videos_ver' => (string)$videosVersion,
			'news_ver' => (string)$newsVersion,
		));
		$redisCacheKey = 'topic:index:v' . $topicsVersion . '.v' . $videosVersion . '.n' . $newsVersion . ':p' . intval($page) . ':' . md5($sig);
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
		$content = parseTopicIndexPart($templatePath,$page);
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
	echo str_replace("{seacms:runinfo}",getRunTime($t1),$content) ;
}

function parseTopicIndexPart($templatePath,$page)
{
	global $mainClassObj;
	$content=loadFile(sea_ROOT.$templatePath);
	$content=$mainClassObj->parseTopAndFoot($content);
	$content=replaceCurrentTypeId($content,-444);
	$content=$mainClassObj->parseHistory($content);
	$content=$mainClassObj->parseSelf($content);
	$content=$mainClassObj->parseGlobal($content);
	$content=$mainClassObj->parseMenuList($content,"");
	$content=$mainClassObj->parseAreaList($content);
	$content=$mainClassObj->parseVideoList($content,'','','');
	$content=$mainClassObj->parseNewsList($content,'','','');
	$content=$mainClassObj->parseCommentList($content,0);
	$content=$mainClassObj->parseGbookList($content);
	$content=$mainClassObj->parseTopicList($content);
	$content=$mainClassObj->parseTopicIndexList($content,$page);
	$content=$mainClassObj->parseLinkList($content);
	$content=$mainClassObj->parseIf($content);
	return $content;
}
?>
<?php 
require_once(dirname(__FILE__)."/../include/common.php");
//前置跳转start
$cs=$_SERVER["REQUEST_URI"];
if($GLOBALS['cfg_mskin']==3 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost$cs");}
if($GLOBALS['cfg_mskin']==4 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost");}
//前置跳转end
require_once(sea_INC."/main.class.php");

if($GLOBALS['cfg_runmode']==2||$GLOBALS['cfg_paramset']==0){
	$paras=str_replace(getfileSuffix(),'',$_SERVER['QUERY_STRING']);
	if(strpos($paras,"-")>0){
		$parasArray=explode("-",$paras);
		$tid=$parasArray[0];
		$page=$parasArray[1];
	}else{
		$tid=intval($paras);
		$page=1;
	}
	$tid = isset($tid) && is_numeric($tid) ? $tid : 0;
	$page = isset($page) && is_numeric($page) ? $page : 1;
}else{
	$tid = ${$GLOBALS['cfg_paramid']};
	$page = ${$GLOBALS['cfg_parampage']};
	$tid = isset($tid) && is_numeric($tid) ? $tid : 0;
	$page = isset($page) && is_numeric($page) ? $page : 1;
}
$tid=intval($tid);
$page=intval($page);
if($tid==0){
	showmsg('参数丢失，请返回！', -1);
	exit;
}
$GLOBALS['tid']=$tid;
echoChannel($tid);

function echoChannel($typeId)
{
    global $dsql,$cfg_iscache,$mainClassObj,$page,$t1,$cfg_user,$cfg_basehost;
    $channelTmpName=getTypeTemplate($typeId);
    $channelTmpName=empty($channelTmpName) ? "channel.html" : $channelTmpName;
    $channelTemplatePath = "/templets/".$GLOBALS['cfg_df_style']."/".$GLOBALS['cfg_df_html']."/".$channelTmpName;
    if($GLOBALS['cfg_mskin']!=0 AND $GLOBALS['cfg_mskin']!=3 AND $GLOBALS['cfg_mskin']!=4 AND $GLOBALS['isMobile']==1)
    {$channelTemplatePath = "/templets/".$GLOBALS['cfg_df_mstyle']."/".$GLOBALS['cfg_df_html']."/".$channelTmpName;}
    if (strpos(" ,".getHideTypeIDS().",",",".$typeId.",")>0) exit("<font color='red'>视频列表为空或被隐藏</font><br>");
    if ($cfg_user == 1){
        if (!getUserAuth($typeId, "list")){ShowMsg("您当前的会员级别没有权限浏览此内容！","../member/index.php",0,20000);exit();}
    }
    $pSize = getPageSizeOnCache($channelTemplatePath,"channel",$channelTmpName);
    if (empty($pSize)) $pSize=12;
    $typeIds = getTypeId($typeId);
    $typename=getTypeName($typeId);
    if($typeId!="")
        $extrasql = " or FIND_IN_SET('".$typeId."',v_extratype)<>0 ";
    else
        $extrasql = "";
    $currentTypeId = $typeId;

    $videoListChannelAllowed = function_exists('meili_cache_channel_allowed') ? meili_cache_channel_allowed('video_list') : true;
    $redisListActive = $videoListChannelAllowed && function_exists('redis_opt_active') && redis_opt_active('list_cache_enabled');
    $listCacheKey = '';
    $listCacheHit = false;
    $content = '';
    if ($redisListActive && $page >= 1 && $page <= 20) {
        $listTtl = function_exists('redis_opt_list_ttl') ? redis_opt_list_ttl() : 300;
        $templateMtime = @filemtime(sea_ROOT.$channelTemplatePath);
        $videosVersion = function_exists('redis_opt_version') ? redis_opt_version('videos') : '1';
        $listSignature = serialize(array(
            'tid' => intval($typeId),
            'typeIds' => (string)$typeIds,
            'extrasql' => (string)$extrasql,
            'page' => intval($page),
            'psize' => intval($pSize),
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
            'publishyuyan_mtime' => @filemtime(sea_DATA . '/admin/publishyuyan.txt') ?: 0,
            'verlist_mtime' => @filemtime(sea_DATA . '/admin/verlist.txt') ?: 0,
            'tpl' => (string)$channelTemplatePath,
            'tplmtime' => $templateMtime === false ? 0 : intval($templateMtime),
            'ver' => (string)$videosVersion,
        ));
        $listCacheKey = 'list:channel:v' . $videosVersion . ':' . md5($listSignature);
        $cachedContent = function_exists('redis_opt_cache_get') ? redis_opt_cache_get($listCacheKey, $listCacheFound) : null;
        if ($listCacheFound && is_string($cachedContent) && $cachedContent !== '') {
            $content = $cachedContent;
            $listCacheHit = true;
        }
    }

    $listLockKey = '';
    $listLockToken = null;
    if (!$listCacheHit && $redisListActive && $listCacheKey !== '') {
        $listLockKey = $listCacheKey;
        $listLockToken = function_exists('redis_opt_stampede_lock') ? redis_opt_stampede_lock($listLockKey, 5) : true;
        if ($listLockToken === false) {
            usleep(60000);
            $cachedContent = function_exists('redis_opt_cache_get') ? redis_opt_cache_get($listLockKey, $listCacheFound) : null;
            if ($listCacheFound && is_string($cachedContent) && $cachedContent !== '') {
                $content = $cachedContent;
                $listCacheHit = true;
            }
            $listLockToken = null;
        }
    }

    if (!$listCacheHit) {
        $countCacheKey = '';
        $redisCountActive = $videoListChannelAllowed && function_exists('redis_opt_active') && redis_opt_active('count_cache_enabled');
        if ($redisCountActive) {
            $countTtl = function_exists('redis_opt_count_ttl') ? redis_opt_count_ttl() : 600;
            $videosVersionCount = function_exists('redis_opt_version') ? redis_opt_version('videos') : '1';
            $countCacheKey = 'list:count:v' . $videosVersionCount . ':' . md5((string)$typeIds . '|' . (string)$extrasql);
            $cachedCount = function_exists('redis_opt_cache_get') ? redis_opt_cache_get($countCacheKey, $countFound) : null;
            if ($countFound && is_numeric($cachedCount)) {
                $TotalResult = intval($cachedCount);
            } else {
                $TotalResult = null;
            }
        } else {
            $TotalResult = null;
        }
        if ($TotalResult === null) {
            $sql="select count(*) as dd from sea_data where (tid in (".$typeIds.") ".$extrasql.") AND v_recycled=0";
            $row = $dsql->GetOne($sql);
            if(is_array($row))
            {
                $TotalResult = intval($row['dd']);
            }
            else
            {
                $TotalResult = 0;
            }
            if ($redisCountActive && $countCacheKey !== '') {
                redis_opt_cache_set($countCacheKey, $TotalResult, $countTtl);
            }
        }
        $pCount = ceil($TotalResult/$pSize);
        $cacheName = "parse_channel_".$currentTypeId.$GLOBALS['cfg_mskin'].$GLOBALS['isMobile'];
        if($cfg_iscache){
            if(chkFileCache($cacheName)){
                $content = getFileCache($cacheName);
            }else{
                $content = parseChannelPart($channelTemplatePath,$currentTypeId);
                $content = str_replace("{channelpage:typename}",$typename,$content);
                $content = str_replace("{channelpage:typeid}",$currentTypeId,$content);
                $content = str_replace("{channelpage:upid}",getUpId($typeId),$content);
                setFileCache($cacheName,$content);
            }
        }else{
                $content = parseChannelPart($channelTemplatePath,$currentTypeId);
                $content = str_replace("{channelpage:typename}",$typename,$content);
                $content = str_replace("{channelpage:typeid}",$currentTypeId,$content);
                $content = str_replace("{channelpage:upid}",getUpId($typeId),$content);
        }
        $content = str_replace("{channelpage:page}",$page,$content);
        $content=$mainClassObj->ParsePageList($content,$typeIds,$page,$pCount,$TotalResult,"channel",$currentTypeId);
        $content=$mainClassObj->parseIf($content);
        $content = str_replace("{channelpage:order-hit-link}",$cfg_basehost."/search.php?page=1&searchtype=5&order=hit&tid=".$typeId,$content);
        $content = str_replace("{channelpage:order-hitasc-link}",$cfg_basehost."/search.php?page=1&searchtype=5&order=hitasc&tid=".$typeId,$content);
        $content = str_replace("{channelpage:order-id-link}",$cfg_basehost."/search.php?page=1&searchtype=5&order=id&tid=".$typeId,$content);
        $content = str_replace("{channelpage:order-idasc-link}",$cfg_basehost."/search.php?page=1&searchtype=5&order=idasc&tid=".$typeId,$content);
        $content = str_replace("{channelpage:order-time-link}",$cfg_basehost."/search.php?page=1&searchtype=5&order=time&tid=".$typeId,$content);
        $content = str_replace("{channelpage:order-timeasc-link}",$cfg_basehost."/search.php?page=1&searchtype=5&order=timeasc&tid=".$typeId,$content);
        $content = str_replace("{channelpage:order-commend-link}",$cfg_basehost."/search.php?page=1&searchtype=5&order=commend&tid=".$typeId,$content);
        $content = str_replace("{channelpage:order-commendasc-link}",$cfg_basehost."/search.php?page=1&searchtype=5&order=commendasc&tid=".$typeId,$content);
        $content = str_replace("{channelpage:order-score-link}",$cfg_basehost."/search.php?page=1&searchtype=5&order=score&tid=".$typeId,$content);
        $content = str_replace("{channelpage:order-scoreasc-link}",$cfg_basehost."/search.php?page=1&searchtype=5&order=scoreasc&tid=".$typeId,$content);
        if ($redisListActive && $listCacheKey !== '' && strlen($content) <= 524288) {
            redis_opt_cache_set($listCacheKey, $content, $listTtl);
        }
        if (is_string($listLockToken) && $listLockToken !== '' && function_exists('redis_opt_stampede_unlock')) {
            redis_opt_stampede_unlock($listLockKey, $listLockToken);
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
	$content=$mainClassObj->parseSelf($content);
	$content=$mainClassObj->parseHistory($content);
	$content=$mainClassObj->parseGlobal($content);
	$content=$mainClassObj->parseMenuList($content,"",$currentTypeId);
	$content=$mainClassObj->parseAreaList($content);
	$content=$mainClassObj->parseVideoList($content,$currentTypeId,'','');
	$content=$mainClassObj->parseNewsList($content,$currentTypeId,'','');
	$content=$mainClassObj->parseCommentList($content,0);
	$content=$mainClassObj->parseGbookList($content);
	$content=$mainClassObj->parseTopicList($content);
	$content = str_replace("{channelpage:typetext}",getTypeText($currentTypeId),$content);
	$content = str_replace("{channelpage:keywords}",getTypeKeywords($currentTypeId),$content);
	$content = str_replace("{channelpage:description}",getTypeDescription($currentTypeId),$content);
	$content = str_replace("{channelpage:title}",getTypeTitle($currentTypeId),$content);
	return $content;
}
?>
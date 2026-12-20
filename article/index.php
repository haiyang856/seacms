<?php 
require_once(dirname(__FILE__)."/../include/common.php");
//前置跳转start
$cs=$_SERVER["REQUEST_URI"];
if($GLOBALS['cfg_mskin']==3 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost$cs");}
if($GLOBALS['cfg_mskin']==4 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost");}
//前置跳转end
require_once(sea_INC."/main.class.php");

 
if($GLOBALS['cfg_newsparamset']==0||$GLOBALS['cfg_runmode2']==2){
	$paras=str_replace(getnewsfileSuffix(),'',$_SERVER['QUERY_STRING']);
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
}else{
	$paramIdName = isset($GLOBALS['cfg_newsparamid']) ? $GLOBALS['cfg_newsparamid'] : 'id';
	$paramPageName = isset($GLOBALS['cfg_newsparampage']) ? $GLOBALS['cfg_newsparampage'] : 'page';
	$id = isset($GLOBALS[$paramIdName]) ? $GLOBALS[$paramIdName] : 0;
	$page = isset($GLOBALS[$paramPageName]) ? $GLOBALS[$paramPageName] : 1;
	$id = isset($id) && is_numeric($id) ? $id : 0;
	$page = isset($page) && is_numeric($page) ? $page : 1;
}
if($id==0){
	showmsg('参数丢失，请返回！', -1);
	exit;
}
$id=intval($id);
echoContent($id);

function echoContent($vId)
{
	global $dsql,$cfg_iscache,$mainClassObj,$t1,$page;
	// 轻量查询：命中 Redis 页面缓存时避免读取新闻正文大字段
	$lightRow=$dsql->GetOne("Select n_id,tid,n_hit,n_score,n_scorenum,n_digg,n_tread From `sea_news` where n_id='$vId'");
	if(!is_array($lightRow)){
		echo "<font color='red'>文章ID:".$vId." 该文章所属分类被隐藏</font><br>";
		return false;
	}
	$vType=$lightRow['tid'];
	$contentTmpName=getContentTemplate($vType,1);
	$contentTmpName=empty($contentTmpName) ? "news.html" : $contentTmpName;
	$contentTemplatePath = "/templets/".$GLOBALS['cfg_df_style']."/".$GLOBALS['cfg_df_html']."/".$contentTmpName;
	if($GLOBALS['cfg_mskin']!=0 AND $GLOBALS['cfg_mskin']!=3 AND $GLOBALS['cfg_mskin']!=4  AND $GLOBALS['isMobile']==1)
	{$contentTemplatePath = "/templets/".$GLOBALS['cfg_df_mstyle']."/".$GLOBALS['cfg_df_html']."/".$contentTmpName;}
	if (strpos(" ,".getHideTypeIDS(1).",",",".$vType.",")>0) exit("<font color='red'>该文章被删除或隐藏</font><br>");

	$redisCacheActive = function_exists('redis_opt_guest_page_cache_allowed') && redis_opt_guest_page_cache_allowed();
	$redisCacheKey = '';
	$redisCacheHit = false;
	$content = '';
	if ($redisCacheActive) {
		$newsVersion = function_exists('redis_opt_version') ? redis_opt_version('news') : '1';
		$tplMtime = @filemtime(sea_ROOT.$contentTemplatePath);
		$sig = serialize(array(
			'nid' => intval($vId),
			'tid' => intval($vType),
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
			'tpl' => (string)$contentTemplatePath,
			'tplmtime' => $tplMtime === false ? 0 : intval($tplMtime),
			'ver' => (string)$newsVersion,
		));
		$redisCacheKey = 'news:content:v' . $newsVersion . ':' . intval($vId) . ':p' . intval($page) . ':' . md5($sig);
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
	$dynHit = '<!--SEA_CACHE_DYN_NEWS_HIT-->';
	$dynDiggnum = '<!--SEA_CACHE_DYN_NEWS_DIGGNUM-->';
	$dynScore = '<!--SEA_CACHE_DYN_NEWS_SCORE-->';
	$dynScorenum = '<!--SEA_CACHE_DYN_NEWS_SCORENUM-->';
	$dynScorenumer = '<!--SEA_CACHE_DYN_NEWS_SCORENUMER-->';
	$dynTreadnum = '<!--SEA_CACHE_DYN_NEWS_TREADNUM-->';

	if (!$redisCacheHit) {
	$row = function_exists('meili_news_detail_row') ? meili_news_detail_row($vId) : null;
	if (!$row) {
		$row=$dsql->GetOne("Select * From `sea_news` where n_id='$vId'");
	}
	if(!is_array($row)){
		echo "<font color='red'>文章ID:".$vId." 该文章所属分类被隐藏</font><br>";
		return false;
	}
	$typeText = getTypeText($vType,1);
	$contentLink = getArticleLink($vType,$vId,"link");
	$currentTypeId=$vType;
	$typeFlag = "parse_content_" ;
	$cacheName = $typeFlag.$vType.$GLOBALS['cfg_mskin'].$GLOBALS['isMobile'];
	$vtag=$row['n_keyword'];
	if($cfg_iscache){
		if(chkFileCache($cacheName)){
			$content = parseContentPart($contentTemplatePath,$currentTypeId,$vtag);
		}else{
			$content = parseContentPart($contentTemplatePath,$currentTypeId,$vtag);
			$content=str_replace("{news:typename}",getNewsTypeNameOnCache($vType),$content);
			$content=str_replace("{news:typeid}",$vType,$content);
			setFileCache($cacheName,$content);
		}
	}else{
			$content = parseContentPart($contentTemplatePath,$currentTypeId,$vtag);
			$content=str_replace("{news:typename}",getNewsTypeNameOnCache($vType),$content);
			$content=str_replace("{news:typeid}",$vType,$content);
	}
	$content=str_replace("{news:typeid}",$vType,$content);
	$content=str_replace("{news:typename}",getNewsTypeNameOnCache($vType),$content);
	$content=str_replace("{news:title}",$row['n_title'],$content);
	$content=str_replace("{news:colortitle}","<span style='color:".$row['n_color']."'>".$row['n_title']."</span>",$content);
	$content=str_replace("{news:encodetitle}",urlencode($row['n_title']),$content);
	$content=str_replace("{news:note}",$row['n_note'],$content);
	$content=str_replace("{news:hit}",$dynHit,$content);
	$content=str_replace("{news:link}",$contentLink,$content);
	$content=str_replace("{news:typelink}",getnewspageLink($vType),$content);
	$content=str_replace("{news:url}",$GLOBALS['cfg_basehost'].$contentLink,$content);
	$content=str_replace("{news:upid}",getUpId($vType,1),$content);
	if (strpos($content,"{news:subcontent}")>0||strpos($content,"{news:subtitle}")>0||strpos($content,"{news:subpagenumber}")>0)
	{
		$subarr=parseSubpage($row['n_content']);
		$content=str_replace("{news:subtitle}",$subarr[1],$content);
		$content=str_replace("{news:subcontent}",$subarr[2],$content);
		$substr=getSubStrByFromAndEnd_en($content, "{news:subpagenumber","}","");
		$substrarr=$mainClassObj->parseAttr($substr);
		if($subarr[0]>1)
		$subpagenum=newsSubPageLinkInfo($page,$substrarr['len'],$subarr[0],$vType,$vId);
		else
		$subpagenum='';
		$content=str_replace("{news:subpagenumber".$substr."}",$subpagenum,$content);
	}
	$content=str_replace("{news:diggnum}",$dynDiggnum,$content);
	$content=str_replace("{news:score}",$dynScore,$content);
	$content=str_replace("{news:scorenum}",$dynScorenum,$content);
	$content=str_replace("{news:scorenumer}",$dynScorenumer,$content);
	$content=str_replace("{news:treadnum}",$dynTreadnum,$content);
	$content=str_replace("{news:nolinkkeywords}",$row['n_keyword'],$content);
	if (strpos($content,"{news:keyword}")>0)
	$content=str_replace("{news:keyword}",getnewsKeywordsList($row['n_keyword'],"&nbsp;&nbsp;"),$content);
	
	$n_pic=$row['n_pic'];
	if(!empty($n_pic)){
		if(strpos(' '.$n_pic,'://')>0){
			$content=str_replace("{news:pic}",$n_pic,$content);
		}else{
			$content=str_replace("{news:pic}",'/'.$GLOBALS['cfg_cmspath'].ltrim($n_pic,'/'),$content);
		}
	}else{
		$content=str_replace("{news:pic}",'/'.$GLOBALS['cfg_cmspath'].'pic/nopic.gif',$content);
	}
	
	$n_spic=$row['n_spic'];
	if(!empty($n_spic)){
		if(strpos(' '.$n_spic,'://')>0){
			$content=str_replace("{news:spic}",$n_spic,$content);
		}else{
			$content=str_replace("{news:spic}",'/'.$GLOBALS['cfg_cmspath'].ltrim($n_spic,'/'),$content);
		}
	}else{
		$content=str_replace("{news:spic}",'/'.$GLOBALS['cfg_cmspath'].'pic/nopic.gif',$content);
	}
	
	$n_gpic=$row['n_gpic'];
	if(!empty($n_gpic)){
		if(strpos(' '.$n_gpic,'://')>0){
			$content=str_replace("{news:gpic}",$n_gpic,$content);
		}else{
			$content=str_replace("{news:gpic}",'/'.$GLOBALS['cfg_cmspath'].ltrim($n_gpic,'/'),$content);
		}
	}else{
		$content=str_replace("{news:gpic}",'/'.$GLOBALS['cfg_cmspath'].'pic/nopic.gif',$content);
	}
	
	$content=str_replace("{news:author}",$row['n_author'],$content);
	$content=str_replace("{news:from}",$row['n_from'],$content);
	$content=str_replace("{news:addtime}",MyDate('Y-m-d H:i',$row['n_addtime']),$content);
	$content=str_replace("{news:addtime2}",MyDate('Y-m-d\TH:i:s',$row['n_addtime']),$content);
	$content=str_replace("{news:scorenum}",$dynScorenum,$content);
	$content=str_replace("{news:outline}",$row['n_outline'],$content);
	$content=str_replace("{news:commend}",$row['n_commend'],$content);
	$content=str_replace("{news:content}",$row['n_content'],$content);
	$content = parseNewsLabelHaveLen($content,$row['n_title'],"title");
	$content = parseNewsLabelHaveLen($content,$row['n_outline'],"outline");
	$content = parseNewsLabelHaveLen($content,$row['n_content'],"content");
	$content = $mainClassObj->paresPreNextNews($content,$vId,$typeFlag,$vType);
	$content = $mainClassObj->paresPreNews($content,$vId,$typeFlag,$vType);
	$content = $mainClassObj->paresNextNews($content,$vId,$typeFlag,$vType);
	$content = $mainClassObj->paresVideoInNews($content);
	$content = str_replace("{news:textlink}",$typeText."&nbsp;&nbsp;&raquo;&nbsp;&nbsp;".$row['n_title'],$content);
	$content=$mainClassObj->parseIf($content);
	$content=$mainClassObj->parseNews($content,$row['n_title'],$row['n_color'],$row['n_content'],$row['n_addtime']);
	$content=str_replace("{news:id}",$row['n_id'],$content);
		if ($redisCacheActive && $redisCacheKey !== '' && strlen($content) <= 524288) {
			if (function_exists('redis_opt_cache_set')) {
				redis_opt_cache_set($redisCacheKey, $content, $redisTtl);
			}
		}
		if (is_string($lockToken) && $lockToken !== '' && function_exists('redis_opt_stampede_unlock')) {
			redis_opt_stampede_unlock($lockKey, $lockToken);
		}
	}
	$scorenum = sea_score_effective_num($lightRow['n_score'], $lightRow['n_scorenum']);
	$score = sea_score_average($lightRow['n_score'], $scorenum);
	$content=str_replace(
		array($dynHit,$dynDiggnum,$dynScore,$dynScorenum,$dynScorenumer,$dynTreadnum),
		array($lightRow['n_hit'],$lightRow['n_digg'],$score,$lightRow['n_score'],$scorenum,$lightRow['n_tread']),
		$content
	);
	$content=str_replace("{seacms:member}",front_member(),$content);
	echo str_replace("{seacms:runinfo}",getRunTime($t1),$content) ;
}

function parseContentPart($templatePath,$currentTypeId,$vtag)
{
	global $mainClassObj;
	$topid = isset($topid) ? $topid : 0;
	$content=loadFile(sea_ROOT.$templatePath);
	$content=$mainClassObj->parseTopAndFoot($content);
	$content = str_replace("{seacms:currenttypeid}",$currentTypeId,$content);
	$content=$mainClassObj->parseNewsPageSpecial($content);
	$content=$mainClassObj->parseHistory($content);
	$content=$mainClassObj->parseSelf($content);
	$content=$mainClassObj->parseGlobal($content);
	$content=$mainClassObj->parseMenuList($content,"",$currentTypeId);	
	$content=$mainClassObj->parseAreaList($content);
	$content=$mainClassObj->parseNewsAreaList($content);
	$content=$mainClassObj->parseVideoList($content,$currentTypeId,$topid,$vtag);
	$content=$mainClassObj->parseNewsList($content,$currentTypeId,$vtag,'');
	$content=$mainClassObj->parseCommentList($content,0);
	$content=$mainClassObj->parseGbookList($content);
	$content=$mainClassObj->parseTopicList($content);
	return $content;
}

function parseSubpage($des)
{
	global $page;
	$desarr=explode("#p#",$des);
	$ret=array(count($desarr),"","");
	$i=$page-1;
	if($i>-1&&$ret[0]>=$i)
	{
		if(strpos(" ".$desarr[$i],"#e#")>0)
		{
			$y=explode("#e#",$desarr[$i]);$ret[1]=$y[0];$ret[2]=$y[1];
		}else
		{
			$ret[1]='';$ret[2]=$desarr[$i];
		}
	}
	return $ret;
}
?>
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
	$id=intval($paras);
	$id = (isset($id) && is_numeric($id) ? $id : 0);
}else{
	$id=${$GLOBALS['cfg_paramid']};
	$id=intval($id);
}
$id=intval($id);
if($id==0){
	showmsg('参数丢失，请返回！', -1);
	exit;
}
	require(dirname(__FILE__)."/../data/config.plus.inc.php"); 
	//网站改版
    if($PLUS["JmpVideo"]['off']){$pID=$PLUS["JmpVideo"]['data'][$id];if($pID){$id=$pID;}}
echoContent($id);

function echoContent($vId)
{
	global $dsql,$cfg_iscache,$mainClassObj,$t1,$cfg_user,$cfg_isfromsort;
	// 轻量查询：命中 Redis 页面缓存时避免读取 sea_playdata / sea_content 大字段
	$lightRow=$dsql->GetOne("Select v_id,tid,v_extratype,v_recycled,v_score,v_scorenum,v_digg,v_tread,v_dayhit,v_weekhit,v_monthhit From `sea_data` where v_id='$vId'");
	if(!is_array($lightRow)){ShowMsg("该内容已被删除或者隐藏","../index.php",0,10000);exit();}
	$vType=$lightRow['tid'];
	$vExtraType = $lightRow['v_extratype'];
	if (strpos(" ,".getHideTypeIDS().",",",".$vType.",")>0){ShowMsg("该内容已被删除或者隐藏","../index.php",0,10000);exit();}
	if ($lightRow['v_recycled']==1){ShowMsg("该内容已被删除或者隐藏","../index.php",0,10000);exit();};
	if ($cfg_user == 1){
        if (!getUserAuth($vType, "detail")){ShowMsg("您当前的会员级别没有权限浏览此内容！","../member/index.php",0,20000);exit();}
	}
	$contentTmpName=getContentTemplateOnCache($vType);
	$contentTmpName=empty($contentTmpName) ? "content.html" : $contentTmpName;
	$contentTemplatePath = "/templets/".$GLOBALS['cfg_df_style']."/".$GLOBALS['cfg_df_html']."/".$contentTmpName;
	if($GLOBALS['cfg_mskin']!=0 AND $GLOBALS['cfg_mskin']!=3 AND $GLOBALS['cfg_mskin']!=4  AND $GLOBALS['isMobile']==1)
	{$contentTemplatePath = "/templets/".$GLOBALS['cfg_df_mstyle']."/".$GLOBALS['cfg_df_html']."/".$contentTmpName;}

	// 会员权限校验已在上方完成，游客在权限通过后页面内容与登录态无关，可安全缓存
	$redisCacheActive = function_exists('redis_opt_guest_page_cache_allowed') && redis_opt_guest_page_cache_allowed();
	$redisCacheKey = '';
	$redisCacheHit = false;
	$content = '';
	if ($redisCacheActive) {
		$videosVersion = function_exists('redis_opt_version') ? redis_opt_version('videos') : '1';
		$tplMtime = @filemtime(sea_ROOT.$contentTemplatePath);
		$sig = serialize(array(
			'vid' => intval($vId),
			'tid' => intval($vType),
			'extratype' => (string)$vExtraType,
			'mskin' => isset($GLOBALS['cfg_mskin']) ? $GLOBALS['cfg_mskin'] : '',
			'mobile' => isset($GLOBALS['isMobile']) ? $GLOBALS['isMobile'] : '',
			'style' => isset($GLOBALS['cfg_df_style']) ? $GLOBALS['cfg_df_style'] : '',
			'mstyle' => isset($GLOBALS['cfg_df_mstyle']) ? $GLOBALS['cfg_df_mstyle'] : '',
			'html' => isset($GLOBALS['cfg_df_html']) ? $GLOBALS['cfg_df_html'] : '',
			'basehost' => isset($GLOBALS['cfg_basehost']) ? $GLOBALS['cfg_basehost'] : '',
			'webname' => isset($GLOBALS['cfg_webname']) ? $GLOBALS['cfg_webname'] : '',
			'cmspath' => isset($GLOBALS['cfg_cmspath']) ? $GLOBALS['cfg_cmspath'] : '',
			'runmode' => isset($GLOBALS['cfg_runmode']) ? $GLOBALS['cfg_runmode'] : '',
			'isfromsort' => isset($GLOBALS['cfg_isfromsort']) ? $GLOBALS['cfg_isfromsort'] : '',
			'playaddr_enc' => isset($GLOBALS['cfg_playaddr_enc']) ? $GLOBALS['cfg_playaddr_enc'] : '',
			'score' => isset($lightRow['v_score']) ? (string)$lightRow['v_score'] : '',
			'scorenum' => isset($lightRow['v_scorenum']) ? (string)$lightRow['v_scorenum'] : '',
			'publisharea_mtime' => @filemtime(sea_DATA . '/admin/publisharea.txt') ?: 0,
			'publishyear_mtime' => @filemtime(sea_DATA . '/admin/publishyear.txt') ?: 0,
			'publishyuyan_mtime' => @filemtime(sea_DATA . '/admin/publishyuyan.txt') ?: 0,
			'verlist_mtime' => @filemtime(sea_DATA . '/admin/verlist.txt') ?: 0,
			'tpl' => (string)$contentTemplatePath,
			'tplmtime' => $tplMtime === false ? 0 : intval($tplMtime),
			'ver' => (string)$videosVersion,
		));
		$redisCacheKey = 'detail:video:v' . $videosVersion . ':' . intval($vId) . ':' . md5($sig);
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
	// 动态字段占位符：命中缓存时用最新值替换
	$dynScore = '<!--SEA_CACHE_DYN_SCORE-->';
	$dynScorenum = '<!--SEA_CACHE_DYN_SCORENUM-->';
	$dynScorenumer = '<!--SEA_CACHE_DYN_SCORENUMER-->';
	$dynDiggnum = '<!--SEA_CACHE_DYN_DIGGNUM-->';
	$dynTreadnum = '<!--SEA_CACHE_DYN_TREADNUM-->';
	$dynDayhit = '<!--SEA_CACHE_DYN_DAYHIT-->';
	$dynWeekhit = '<!--SEA_CACHE_DYN_WEEKHIT-->';
	$dynMonthhit = '<!--SEA_CACHE_DYN_MONTHHIT-->';
	$dynPlnum = '<!--SEA_CACHE_DYN_PLNUM-->';
	$dynScnum = '<!--SEA_CACHE_DYN_SCNUM-->';

	if (!$redisCacheHit) {
	$row=$dsql->GetOne("Select d.*,p.body as v_playdata,p.body1 as v_downdata,c.body as v_content From `sea_data` d left join `sea_playdata` p on p.v_id=d.v_id left join `sea_content` c on c.v_id=d.v_id where d.v_id='$vId'");
	if(!is_array($row)){ShowMsg("该内容已被删除或者隐藏","../index.php",0,10000);exit();}
	$vtag=$row['v_name'];
	$contentLink=getContentLink($vType,$vId,"link",date('Y-n',$row['v_addtime']),$row['v_enname']);
	$typeText = getTypeText($vType);
	$currentTypeId=$vType;
	$GLOBALS['tid']=$currentTypeId;
	$typeFlag = "parse_content_" ;
	$cacheName = $typeFlag.$vType.$GLOBALS['cfg_mskin'].$GLOBALS['isMobile'];
	
	if($cfg_iscache){
		if(chkFileCache($cacheName)){
			$content = getFileCache($cacheName);
		}else{
			$content = parseContentPart($contentTemplatePath,$currentTypeId,$vtag,$vId);
		}
	}else{
			$content = parseContentPart($contentTemplatePath,$currentTypeId,$vtag,$vId);
	}
	$content=$mainClassObj->parsePlayList($content,$vId,$vType,date('Y-n',$row['v_addtime']),$row['v_enname'],$row['v_playdata'],'play');
	$content=$mainClassObj->parsePlayList($content,$vId,$vType,date('Y-n',$row['v_addtime']),$row['v_enname'],$row['v_downdata'],'down');
	$content=str_replace("{playpage:id}",$row['v_id'],$content);
	$content=str_replace("{playpage:upid}",getUpId($vType),$content);
	$content=str_replace("{playpage:name}",$row['v_name'],$content);
	$content=str_replace("{playpage:url}",$GLOBALS['cfg_basehost'].$contentLink,$content);
	$content=str_replace("{playpage:link}",$contentLink,$content);
	
	
	//如果开启播放来源排序，获取第一排序的播放组地址
	if($cfg_isfromsort==1){
		$playDataArray = getPlayurlArray ($row['v_playdata']);
		$playerDic = getPlayerKindsArray ();
		$vnum1 = substr_count ($row['v_playdata'], '$$' );
					if ($vnum1 == 0) {
						$vnum = 0;
					} else {
						$vnum = count ( $playDataArray );
					}
		for($i = 0; $i <= $vnum; $i ++) {
							$singlePlayData = explode ( "$$", $playDataArray [$i] );
							$playerSingleInfoArray[] = $playerDic [$singlePlayData [0]];
							
						}
		$playerSingleInfoArray=array_filter($playerSingleInfoArray);

		foreach($playerSingleInfoArray as $k=>$v){
			{$b[$k]=(string)$v['sort'];}
			}
		$d=array_search(min($b),$b);
	}else{
		$d=0;
	}
	
	
	
	$content=str_replace("{playpage:playlink}",getPlayLink2($vType,$vId,date('Y-n',$row['v_addtime']),$row['v_enname'],$d),$content);
	$content=str_replace("{playpage:typelink}",getChannelPagesLink($vType),$content);
	if(strpos($content,"{playpage:typename}")>0) 
	{
		$content=str_replace("{playpage:typename}",getTypeName($vType).getExtraTypeName($vExtraType),$content);	
	}
	if(strpos($content,"{playpage:linktypename}")>0) 
	{
		$connector = "</a>";
		$content=str_replace("{playpage:linktypename}","<a href=\"".getChannelPagesLink($vType)."\">".getTypeName($vType).$connector.getExtraTypeName($vExtraType,$connector).$connector,$content);	
	}
	$content=str_replace("{playpage:typeid}",$vType,$content);
	$content=str_replace("{playpage:lang}",$row['v_lang'],$content);
	$content=str_replace("{playpage:encodename}",urlencode($row['v_name']),$content);
	$content=str_replace("{playpage:note}",$row['v_note'],$content);
	$content=str_replace("{playpage:longtxt}",$row['v_longtxt'],$content);
	$content=str_replace("{playpage:diggnum}",$dynDiggnum,$content);
	$content=str_replace("{playpage:scorenum}",$dynScorenum,$content);
	$content=str_replace("{playpage:scorenumer}",$dynScorenumer,$content);
	$content=str_replace("{playpage:score}",$dynScore,$content);
	$content=str_replace("{playpage:treadnum}",$dynTreadnum,$content);
	$content=str_replace("{playpage:nolinkkeywords}",$row['v_tags'],$content);
	$content=str_replace("{playpage:nolinkjqtype}",$row['v_jq'],$content);
	$content=str_replace("{playpage:money}",$row['v_money'],$content);
	$content=str_replace("{playpage:dayhit}",$dynDayhit,$content);
	$content=str_replace("{playpage:weekhit}",$dynWeekhit,$content);
	$content=str_replace("{playpage:monthhit}",$dynMonthhit,$content);
	$content=str_replace("{playpage:nickname}",$row['v_nickname'],$content);
	$content=str_replace("{playpage:reweek}",$row['v_reweek'],$content);
	$content=str_replace("{playpage:vodlen}",$row['v_len'],$content);
	$content=str_replace("{playpage:vodtotal}",$row['v_total'],$content);
	$content=str_replace("{playpage:douban}",$row['v_douban'],$content);
	$content=str_replace("{playpage:mtime}",$row['v_mtime'],$content);
	$content=str_replace("{playpage:imdb}",$row['v_imdb'],$content);
	$content=str_replace("{playpage:tvs}",$row['v_tvs'],$content);
	$content=str_replace("{playpage:company}",$row['v_company'],$content); 	
	$content=str_replace("{playpage:desktopurl}",'/'.$GLOBALS['cfg_cmspath'].'desktop.php?name='.urlencode($row['v_name']).'&url='.urlencode($GLOBALS['cfg_basehost'].$contentLink),$content);
	if (strpos($content,"{playpage:keywords}")>0) $content=str_replace("{playpage:keywords}",getKeywordsList($row['v_tags'],"&nbsp;&nbsp;"),$content);
	if (strpos($content,"{playpage:jqtype}")>0) $content=str_replace("{playpage:jqtype}",getJqList($row['v_jq'],"&nbsp;&nbsp;"),$content);
	$v_pic=$row['v_pic'];
	
	if(!empty($v_pic)){
		if(strpos(' '.$v_pic,'://')>0){
		$content=str_replace("{playpage:pic}",$v_pic,$content);
		}else{
		$content=str_replace("{playpage:pic}",'/'.$GLOBALS['cfg_cmspath'].ltrim($v_pic,'/'),$content);
		}
	}else{
	$content=str_replace("{playpage:pic}",'/'.$GLOBALS['cfg_cmspath'].'pic/nopic.gif',$content);
	}
	
	$v_spic=$row['v_spic'];
	
	if(!empty($v_spic)){
		if(strpos(' '.$v_spic,'://')>0){
		$content=str_replace("{playpage:spic}",$v_spic,$content);
		}else{
		$content=str_replace("{playpage:spic}",'/'.$GLOBALS['cfg_cmspath'].ltrim($v_spic,'/'),$content);
		}
	}else{
	$content=str_replace("{playpage:spic}",'/'.$GLOBALS['cfg_cmspath'].'pic/nopic.gif',$content);
	}
	
	$v_gpic=$row['v_gpic'];
	
	if(!empty($v_gpic)){
		if(strpos(' '.$v_gpic,'://')>0){
		$content=str_replace("{playpage:gpic}",$v_gpic,$content);
		}else{
		$content=str_replace("{playpage:gpic}",'/'.$GLOBALS['cfg_cmspath'].ltrim($v_gpic,'/'),$content);
		}
	}else{
	$content=str_replace("{playpage:gpic}",'/'.$GLOBALS['cfg_cmspath'].'pic/nopic.gif',$content);
	}

	$content = str_replace("{playpage:plnum}",$dynPlnum,$content);
	$content = str_replace("{playpage:scnum}",$dynScnum,$content);

	$v_actor=$row['v_actor'];
	$v_tags=$row['v_tags'];
	$v_des=$row['v_content'];
	$v_des=htmlspecialchars_decode($v_des);
	$v_des=doPseudo($v_des, $vId);
	$content=str_replace("{playpage:actor}",getKeywordsList($v_actor,"&nbsp;&nbsp;"),$content);
	$content=str_replace("{playpage:director}",getKeywordsList($row['v_director'],"&nbsp;&nbsp;"),$content);
	$content=$mainClassObj->parseCreditsList($content,$row);
	$content=$mainClassObj->parseEpisodeList($content,$row);
	$content=$mainClassObj->parseRoleList($content,$row);
	$content=$mainClassObj->parseCastList($content,$row);
	$content=$mainClassObj->parseCurrentEpisode($content,$row,-1);
	$content=str_replace("{playpage:tags}",getTagsList($v_tags,"&nbsp;&nbsp;"),$content);
	$content=str_replace("{playpage:nolinkactor}",$v_actor,$content);
	$content=str_replace("{playpage:nolinkdirector}",$row['v_director'],$content);
	$content=str_replace("{playpage:nolinkatags}",$v_tags,$content);
	$content=str_replace("{playpage:publishtime}",$row['v_publishyear'],$content);
	$content=str_replace("{playpage:ver}",$row['v_ver'],$content);
	$content=str_replace("{playpage:publisharea}",$row['v_publisharea'],$content);
	$content=str_replace("{playpage:addtime}",MyDate('Y-m-d H:i',$row['v_addtime']),$content);
	$content=str_replace("{playpage:addtime2}",MyDate('Y-m-d\TH:i:s',$row['v_addtime']),$content);
	$content=str_replace("{playpage:state}",$row['v_state'],$content);
	$content=str_replace("{playpage:commend}",$row['v_commend'],$content);
	$content=str_replace("{playpage:des}",$v_des,$content);
	$content = parseLabelHaveLen($content,$v_actor,"actor");
	$content = parseLabelHaveLen($content,$v_actor,"nolinkactor");
	$content = parseLabelHaveLen($content,$v_tags,"tags");
	$content = parseLabelHaveLen($content,$v_tags,"nolinktags");
	$content = parseLabelHaveLen($content,Html2Text($v_des),"des");
	$content = parseLabelHaveLen($content,$row['v_name'],"name");
	$content = parseLabelHaveLen($content,$row['v_note'],"note");
	$content = $mainClassObj->paresPreNextVideo($content,$vId,$typeFlag,$vType);
	$content = $mainClassObj->paresPreVideo($content,$vId,$typeFlag,$vType);
	$content = $mainClassObj->paresNextVideo($content,$vId,$typeFlag,$vType);
	$content = str_replace("{playpage:textlink}",$typeText."&nbsp;&nbsp;&raquo;&nbsp;&nbsp;".$row['v_name'],$content);
	$ifScore = sea_score_average($lightRow['v_score'], $lightRow['v_scorenum']);
	$ifScorenum = sea_score_effective_num($lightRow['v_score'], $lightRow['v_scorenum']);
	$ifPlaceholders = array(
		$dynScore => $ifScore,
		$dynScorenum => (string)$lightRow['v_score'],
		$dynScorenumer => (string)$ifScorenum,
		$dynDiggnum => (string)$lightRow['v_digg'],
		$dynTreadnum => (string)$lightRow['v_tread'],
		$dynDayhit => (string)$lightRow['v_dayhit'],
		$dynWeekhit => (string)$lightRow['v_weekhit'],
		$dynMonthhit => (string)$lightRow['v_monthhit'],
	);
	$content = preg_replace_callback('/\{(?:if|subif|elseif):([^{}]*)\}/i', function($m) use ($ifPlaceholders) {
		return str_replace(array_keys($ifPlaceholders), array_values($ifPlaceholders), $m[0]);
	}, $content);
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
	// 动态数据始终取最新值，命中缓存也不展示旧数据
	$PLnumSQL=$dsql->getOne("select count(id) as dd from sea_comment where v_id=".$vId);
	$vPLnum=is_array($PLnumSQL) && isset($PLnumSQL['dd']) ? intval($PLnumSQL['dd']) : 0;
	$SCnumSQL=$dsql->getOne("select count(id) as dd from sea_favorite where vid=".$vId);
	$vSCnum=is_array($SCnumSQL) && isset($SCnumSQL['dd']) ? intval($SCnumSQL['dd']) : 0;
	$scorenum=sea_score_effective_num($lightRow['v_score'],$lightRow['v_scorenum']);
	$score=sea_score_average($lightRow['v_score'],$lightRow['v_scorenum']);
	$content=str_replace(
		array($dynScore,$dynScorenum,$dynScorenumer,$dynDiggnum,$dynTreadnum,$dynDayhit,$dynWeekhit,$dynMonthhit,$dynPlnum,$dynScnum),
		array($score,$lightRow['v_score'],$scorenum,$lightRow['v_digg'],$lightRow['v_tread'],$lightRow['v_dayhit'],$lightRow['v_weekhit'],$lightRow['v_monthhit'],$vPLnum,$vSCnum),
		$content
	);
	$content=str_replace("{seacms:member}",front_member(),$content);
	echo str_replace("{seacms:runinfo}",getRunTime($t1),$content) ;
}

function parseContentPart($templatePath,$currentTypeId,$vtag,$vId=0)
{
	global $mainClassObj;
	$content=loadFile(sea_ROOT.$templatePath);
	$content=$mainClassObj->parsePlayPageSpecial($content);
	$content=$mainClassObj->parseTopAndFoot($content);
	$content = str_replace("{seacms:currenttypeid}",$currentTypeId,$content);
	$content=$mainClassObj->parseHistory($content);
	$content=$mainClassObj->parseSelf($content);
	$content=$mainClassObj->parseGlobal($content);
	$content=$mainClassObj->parseMenuList($content,"",$currentTypeId);
	$content=$mainClassObj->parseAreaList($content);
	$content=$mainClassObj->parseVideoList($content,$currentTypeId,'','');
	$content=$mainClassObj->parseNewsList($content,$currentTypeId,$vtag,'');
	$content=$mainClassObj->parseCommentList($content,$vId);
	$content=$mainClassObj->parseGbookList($content);
	$content=$mainClassObj->parseTopicList($content);
	return $content;
}
?>
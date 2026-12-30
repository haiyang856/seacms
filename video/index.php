<?php 
require_once(dirname(__FILE__)."/../include/common.php");
//前置跳转start
$cs=$_SERVER["REQUEST_URI"];
if($GLOBALS['cfg_mskin']==3 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost$cs");}
if($GLOBALS['cfg_mskin']==4 AND $GLOBALS['isMobile']==1){header("location:$cfg_mhost");}
//前置跳转end
require_once(sea_INC."/main.class.php");
require_once(sea_INC."/player_rules.php");

if($GLOBALS['cfg_runmode']==2||$GLOBALS['cfg_paramset']==0){
	$paras=str_replace(getfileSuffix(),'',$_SERVER['QUERY_STRING']);
	if(strpos($paras,"-")>0){
		$parasArray=explode("-",$paras);
		if(count($parasArray)>2){
		$vid=$parasArray[0];
		$id=$parasArray[1];
		$from=$parasArray[2];
		}else{
			showmsg('参数丢失，请返回！', -1);
			exit;
		}
	}else{
		$vid=$paras;
		$id=0;
		$from=0;
	}
	$vid = (isset($vid) && is_numeric($vid) ? $vid : 0);
	$from = (isset($from) && is_numeric($from) ? $from : 0);
	$id = (isset($id) && is_numeric($id) ? $id : 0);
}else{
	$vid = ${$GLOBALS['cfg_paramid']};
	$id = ${$GLOBALS['cfg_parampage']};
	$from = ${$GLOBALS['cfg_paramindex']};
	$vid = (isset($vid) && is_numeric($vid) ? $vid : 0);
	$from = (isset($from) && is_numeric($from) ? $from : 0);
	$id = (isset($id) && is_numeric($id) ? $id : 0);
}
$id=intval($id);
$vid=intval($vid);
$from=intval($from);
if($vid==0){
	showmsg('参数丢失，请返回！', -1);
	exit;
}
	require(dirname(__FILE__)."/../data/config.plus.inc.php"); 
	//网站改版
    if($PLUS["JmpVideo"]['off']){$pID=$PLUS["JmpVideo"]['data'][$vid];if($pID){$vid=$pID;}}
if($GLOBALS['cfg_runmode']==1) {$action=isset($_POST['action']) ? $_POST['action'] : (isset($_GET['action']) ? $_GET['action'] : '');}
$uid=isset($_SESSION['sea_user_id']) ? $_SESSION['sea_user_id'] : 0;
$uid = intval($uid);
if($action=="pay")
{
	if(empty($_SESSION['sea_user_id'])){showMsg("请先登录","../member/login.php"); exit();}
	$from2 = isset($_REQUEST['from2']) && is_numeric($_REQUEST['from2']) ? intval($_REQUEST['from2']) : intval($from);
	if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
		$back = 'javascript:history.back()';
		$confirmAction = htmlspecialchars((string)($_SERVER['REQUEST_URI'] ?? ''), ENT_QUOTES, 'UTF-8');
		if ($confirmAction === '') $confirmAction = 'index.php?action=pay&amp;vid=' . intval($vid) . '&amp;from=' . intval($from);
		header('Content-Type: text/html; charset=utf-8');
		echo '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>确认购买</title></head><body style="font-family:sans-serif;max-width:520px;margin:60px auto;padding:0 20px">';
		echo '<h2>确认使用积分购买本集？</h2><p>购买后将获得本集观看权限。原链接不会直接扣款，请确认后提交。</p>';
		echo '<form method="post" action="' . $confirmAction . '">';
		echo sea_form_csrf_field('video_buy');
		echo '<input type="hidden" name="action" value="pay"><input type="hidden" name="vid" value="' . intval($vid) . '"><input type="hidden" name="from2" value="' . intval($from2) . '">';
		echo '<button type="submit" style="padding:10px 22px">确认购买</button> <a href="' . htmlspecialchars($back, ENT_QUOTES) . '">返回</a></form></body></html>';
		exit;
	}
	if (!sea_form_csrf_check('video_buy')) {
		http_response_code(403);
		exit('购买请求已过期或来源无效，请返回播放页刷新后重试');
	}
	$__payUri = (string)($_SERVER['REQUEST_URI'] ?? '');
	$__payPath = parse_url($__payUri, PHP_URL_PATH);
	$__payPath = is_string($__payPath) ? preg_replace('/[\x00-\x1F\x7F]/', '', $__payPath) : '';
	if($__payPath === '' || $__payPath[0] !== '/' || strpos($__payPath, '//') === 0 || strpos($__payPath, '\\') !== false)
	{
		$__payPath = '/';
	}
	$__payQuery = parse_url($__payUri, PHP_URL_QUERY);
	$__payKeep = array();
	if(is_string($__payQuery) && $__payQuery !== '')
	{
		$__payQuery = preg_replace('/[\x00-\x1F\x7F]/', '', $__payQuery);
		foreach(explode('&', $__payQuery) as $__seg)
		{
			if($__seg === '') continue;
			$__pos = strpos($__seg, '=');
			if($__pos === false)
			{
				$__k = rawurldecode($__seg);
				if($__k === 'action' || $__k === 'from2') continue;
				$__payKeep[] = rawurlencode($__k);
			}else
			{
				$__k = rawurldecode(substr($__seg, 0, $__pos));
				$__v = rawurldecode(substr($__seg, $__pos + 1));
				if($__k === 'action' || $__k === 'from2') continue;
				$__payKeep[] = rawurlencode($__k) . '=' . rawurlencode($__v);
			}
		}
	}
	$__payQueryStr = implode('&', $__payKeep);
	$turl = $__payPath . ($__payQueryStr !== '' ? '?' . $__payQueryStr : '');
	$turlJs = json_encode($turl, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	if($turlJs === false)
	{
		$turlJs = '"/"';
	}
	unset($__payUri, $__payPath, $__payQuery, $__payKeep, $__payQueryStr, $__seg, $__pos, $__k, $__v);
	$row7=$dsql->GetOne("Select v_money,tid from sea_data where v_id='$vid'");
	$row7=is_array($row7)?$row7:array(); $vmoney=intval($row7['v_money'] ?? 0);
	if($vmoney<=0 || getUserAuth(intval($row7['tid'] ?? 0),'pay')){echo "<script>alert('本集无需购买');top.location.href=".$turlJs.";</script>";exit;}
	$chargeCount = 0;
	$playRow = $dsql->GetOne("select body from sea_playdata where v_id=$vid");
	$playGroups = explode('$$$', (string)($playRow['body'] ?? ''));
	$currentPlayGroup = $playGroups[intval($from)] ?? '';
	$pair = explode('$$', $currentPlayGroup, 2);
	$chargeCount = isset($pair[1]) ? count(explode('#', $pair[1])) : 0;
	$vipRule = $dsql->GetOne("select v_vip from sea_data where v_id=$vid");
	$vipRuleText = (string)($vipRule['v_vip'] ?? '');
	$chargeIndexes = array();
	if(strpos($vipRuleText,'s')!==false){
		$limit=max(0,intval(str_ireplace('s','',$vipRuleText)));
		for($i=0;$i<min($chargeCount,$limit);$i++) $chargeIndexes[]=$i;
	}elseif(strpos($vipRuleText,'e')!==false){
		$limit=max(0,intval(str_ireplace('e','',$vipRuleText)));
		for($i=max(0,$chargeCount-$limit);$i<$chargeCount;$i++) $chargeIndexes[]=$i;
	}elseif(strpos($vipRuleText,'a')!==false){
		for($i=0;$i<$chargeCount;$i++) $chargeIndexes[]=$i;
	}elseif(strpos($vipRuleText,'f')!==false){
		$start=max(0,intval(str_ireplace('f','',$vipRuleText)));
		for($i=$start;$i<$chargeCount;$i++) $chargeIndexes[]=$i;
	}else{
		foreach(explode(',',$vipRuleText) as $value){$index=intval($value)-1;if($index>=0) $chargeIndexes[]=$index;}
	}
	if(!in_array($from2,$chargeIndexes,true)){echo "<script>alert('本集无需购买');top.location.href=".$turlJs.";</script>";exit;}
	$row3 = sea_db_get_one("SELECT id FROM sea_buy WHERE vid=? AND vfrom=? AND uid=? LIMIT 1", 'iii', [$vid, $from2, $uid]);
	if(is_array($row3))
	{
		echo "<script>alert('本集已购买，无需重复支付');top.location.href=".$turlJs.";</script>";exit;
	}
	$row6=sea_db_get_one("SELECT username,points FROM sea_member WHERE id=? LIMIT 1", 'i', [$uid]);
	$row6=is_array($row6)?$row6:array();
	if(!is_array($row6) || intval($row6['points'] ?? 0)<$vmoney)
	{
		showMsg("抱歉，".$cfg_pointsname."不足，系统将跳转至充值中心","../member/index.php",0,5000); exit();
	}
	require_once(sea_ROOT . '/include/dist/bootstrap.php');
	$distOrderNo = function_exists('dist_new_no') ? dist_new_no('V') : ('V' . date('YmdHis') . $uid . random_int(1000, 9999));
	try {
		sea_db_tx_begin();
		sea_db_execute("INSERT INTO sea_buy(uid,vid,vfrom,vpaypoints,kptime) VALUES(?,?,?,?,?)", 'iiiii', [$uid, $vid, $from2, $vmoney, time()]);
		$debit = sea_db_execute("UPDATE sea_member SET points=points-? WHERE id=? AND points>=?", 'iii', [$vmoney, $uid, $vmoney]);
		if ($debit['affected_rows'] !== 1) throw new RuntimeException('insufficient_points');
		sea_db_tx_commit();
	} catch (Throwable $e) {
		sea_db_tx_rollback();
		if (sea_db_is_duplicate($e)) {
			echo "<script>alert('本集已购买，无需重复支付');top.location.href=".$turlJs.";</script>";exit;
		}
		error_log('[WEB BUY] uid=' . $uid . ' vid=' . $vid . ' err=' . intval($e->getCode()));
		$message = $e->getMessage() === 'insufficient_points'
			? "抱歉，".$cfg_pointsname."不足或账户状态已变化，请刷新后重试"
			: "购买未完成，未扣除积分，请稍后重试";
		showMsg($message,"-1");exit;
	}
	// 分销在购买事务提交后执行，使用稳定单号保证重试幂等。
	if (function_exists('dist_commission_on_consume')) {
		try {
			dist_commission_on_consume($uid, intval($vmoney), 1, intval($vid), $distOrderNo);
			dist_try_activate($uid);
		} catch (Throwable $e) {
			error_log('[WEB BUY DIST] uid=' . $uid . ' vid=' . $vid . ' err=' . intval($e->getCode()));
		}
	}
	echo "<script>alert('购买成功');top.location.href=".$turlJs.";</script>";
	exit;
}

echoPlay($vid);

function echoPlay($vId)
{
	global $dsql,$cfg_isalertwin,$cfg_ismakeplay,$cfg_iscache,$mainClassObj,$cfg_playaddr_enc,$id,$from,$t1,$cfg_runmode,$cfg_user,$cfg_pointsname,$payid,$cfg_cmspath,$cfg_isfromsort;
	
	// 轻量查询：命中 Redis 页面缓存时避免读取播放地址与正文大字段
	$lightRow=$dsql->GetOne("Select v_id,tid,v_name,v_recycled,v_psd,v_money,v_vip,v_extratype,v_score,v_scorenum,v_digg,v_tread,v_dayhit,v_weekhit,v_monthhit From `sea_data` where v_id='$vId'");
	if(!is_array($lightRow)){ShowMsg("该内容已被删除或者隐藏","../index.php",0,10000);exit();}
	$vType=$lightRow['tid'];
	
	$playTemFileName=getPlayTemplateOnCache($vType);
	$playTemFileName=empty($playTemFileName) ? "play.html" : $playTemFileName;
	$playTemplatePath = "/templets/".$GLOBALS['cfg_df_style']."/".$GLOBALS['cfg_df_html']."/".$playTemFileName;
	if($GLOBALS['cfg_mskin']!=0 AND $GLOBALS['cfg_mskin']!=3 AND $GLOBALS['cfg_mskin']!=4  AND $GLOBALS['isMobile']==1)
	{$playTemplatePath = "/templets/".$GLOBALS['cfg_df_mstyle']."/".$GLOBALS['cfg_df_html']."/".$playTemFileName;}
	
	if (strpos(" ,".getHideTypeIDS().",",",".$vType.",")>0){ShowMsg("该内容已被删除或者隐藏","../index.php",0,10000);exit();}
	if ($lightRow['v_recycled']==1){ShowMsg("该内容已被删除或者隐藏","../index.php",0,10000);exit();};
	$uid=isset($_SESSION['sea_user_id']) ? $_SESSION['sea_user_id'] : 0;

	// 会员权限校验：开启会员权限时先校验播放权限，若本片存在 VIP/付费集数则跳过缓存
	$guestPlayAllowed = true;
	if ($cfg_user == 1) {
		if (!getUserAuth($vType, "play")){ShowMsg("您当前的会员级别没有权限浏览此内容！","../member/index.php",0,20000);exit();}
		if (!empty($lightRow['v_vip'])) { $guestPlayAllowed = false; }
	}
	// 仅缓存游客、无播放密码、无付费、无会员限制且未命中屏蔽规则的安全场景；
	// 登录态、密码、VIP/购买与屏蔽规则一律动态渲染，避免串页与权限绕过。
	$redisCacheActive = function_exists('redis_opt_guest_page_cache_allowed') && redis_opt_guest_page_cache_allowed() && $guestPlayAllowed && intval($uid) === 0 && empty($lightRow['v_psd']) && intval($lightRow['v_money']) <= 0;
	if ($redisCacheActive) {
		require(dirname(__FILE__)."/../data/config.plus.inc.php");
		$hideHit = false;
		if (!empty($PLUS["HideVideo"]['off']) && in_array($vId, (array)$PLUS["HideVideo"]['data'])) { $hideHit = true; }
		if (!empty($PLUS["HideName"]['off']) && !empty($PLUS["HideName"]['data'][0]) && preg_match("{".implode("|", (array)$PLUS["HideName"]['data'])."}i", $lightRow['v_name'])) { $hideHit = true; }
		if (!empty($PLUS["HideType"]['off']) && $GLOBALS['isMobile']==false && !empty($PLUS["HideType"]['data'][0]) && in_array($vType, (array)$PLUS["HideType"]['data'])) { $hideHit = true; }
		if ($hideHit) { $redisCacheActive = false; }
	}
	$redisCacheKey = '';
	$redisCacheHit = false;
	$content = '';
	if ($redisCacheActive) {
		$videosVersion = function_exists('redis_opt_version') ? redis_opt_version('videos') : '1';
		$tplMtime = @filemtime(sea_ROOT.$playTemplatePath);
		$sig = serialize(array(
			'vid' => intval($vId),
			'line' => intval($id),
			'episode' => intval($from),
			'tid' => intval($vType),
			'extratype' => (string)$lightRow['v_extratype'],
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
			'plus_mtime' => @filemtime(sea_DATA . '/config.plus.inc.php') ?: 0,
			'player_js_mtime' => @filemtime(sea_ROOT . '/js/play.js') ?: 0,
			'publisharea_mtime' => @filemtime(sea_DATA . '/admin/publisharea.txt') ?: 0,
			'publishyear_mtime' => @filemtime(sea_DATA . '/admin/publishyear.txt') ?: 0,
			'tpl' => (string)$playTemplatePath,
			'tplmtime' => $tplMtime === false ? 0 : intval($tplMtime),
			'ver' => (string)$videosVersion,
		));
		$redisCacheKey = 'play:video:v' . $videosVersion . ':' . intval($vId) . '-' . intval($id) . '-' . intval($from) . ':' . md5($sig);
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
	$vmoney=$row['v_money'];
	if($vmoney=="" OR empty($vmoney)){$vmoney=0;}
	$vtry=$row['v_try'];
	$vExtraType = $row['v_extratype'];
	$webPartName=getPartName2($row['v_playdata'],$id,$from);
	$webOriginalFrom=isset($webPartName[3]) ? (string)$webPartName[3] : '';
	$webPlayerRules=player_rules_load(true);
	$webFinalFrom=$webOriginalFrom;
	if($webPlayerRules['force']!=='no' && !player_rules_is_excluded($webOriginalFrom,$webPlayerRules['excluded']))
	{
		$webFinalFrom=$webPlayerRules['force'];
	}
	// 所有播放来源都执行单集播放密码与购买拦截；
	// 试看与自动连播仅最终使用海洋播放器（dm / art）时支持。
	$webIsArtPlayer=in_array($webFinalFrom,array('dm','art'),true);
	$vipstop='';
	$viparr=array();
	if ($cfg_user == 1){
		
		$rowvip=$dsql->GetOne("SELECT v_vip FROM sea_data where v_id=".$vId);
		$rowvip=is_array($rowvip)?$rowvip:array(); $vip=$rowvip['v_vip'];
		$urlArray=getLinkArr($row['v_playdata'],$id);
		$totalLinkvip = count($urlArray);
		
		if(strpos($vip,'s')!==false)
		{
			$vips=str_ireplace('s', "", $vip);
			$viparr=array_flip(array_slice($urlArray,0,$vips,true));
		}
		elseif(strpos($vip,'e')!==false)
		{
			$vipe=str_ireplace('e', "", $vip);
			$vipes=$totalLinkvip - $vipe;
			$viparr=array_flip(array_slice($urlArray,$vipes,$vipe,true));		
		}
		elseif(strpos($vip,'a')!==false)
		{
			$viparr=array_flip(array_slice($urlArray,0,$totalLinkvip,true));		
		}
		elseif(strpos($vip,'f')!==false)
		{
			$vips=str_ireplace('f', "", $vip);
			$viparr=array_flip(array_slice($urlArray,$vips,NULL,true));
		}
		else
		{
			$viparr2=explode(',',$vip);
			foreach ($viparr2 as $value) 
			{
			  $viparr[]=intval($value)-1;
			}
		}

		
        if(!getUserAuth($vType, "play")){ShowMsg("您当前的会员级别没有权限浏览此内容！","../member/index.php",0,20000);exit();}
		//if(in_array($from,$viparr) AND empty($_SESSION['sea_user_id'])){showMsg("请先登录","../member/login.php"); exit();}	
		$webTrialAllowed=$webIsArtPlayer && intval($vtry)>0;
		if(in_array($from,$viparr) AND !$webTrialAllowed AND !getUserAuth($vType, "pay"))
		{
			$row2=$dsql->GetOne("Select * from sea_buy where vid='$vId' and vfrom=$from and uid='$uid'");
			if(!is_array($row2))
			{
					$vipstop='yes';		
			}
		}
	}
	
	$typeText = getTypeText($vType);
	$contentLink = getContentLink($vType,$vId,"",date('Y-n',$row['v_addtime']),$row['v_enname']);
	$contentLink2 = getContentLink($vType,$vId,"link",date('Y-n',$row['v_addtime']),$row['v_enname']);
	$currentTypeId=$vType;
	$GLOBALS['tid']=$currentTypeId;
	$typeFlag = "parse_play_" ;
	$cacheName = $typeFlag.$vType.$GLOBALS['cfg_mskin'].$GLOBALS['isMobile'];
	if($cfg_iscache){
		if(chkFileCache($cacheName)){
			$content = getFileCache($cacheName);
		}else{
			$content = parsePlayPart($playTemplatePath,$currentTypeId,$vtag);
		}
	}else{
			$content = parsePlayPart($playTemplatePath,$currentTypeId,$vtag);
	}
	$content=$mainClassObj->parsePlayList($content,$vId,$vType,date('Y-n',$row['v_addtime']),$row['v_enname'],$row['v_playdata'],'play');
	$content=$mainClassObj->parsePlayList($content,$vId,$vType,date('Y-n',$row['v_addtime']),$row['v_enname'],$row['v_downdata'],'down');
	$content=str_replace("{playpage:id}",$row['v_id'],$content);
	$content=str_replace("{playpage:upid}",getUpId($vType),$content);
	$content=str_replace("{playpage:name}",$row['v_name'],$content);
	$content=str_replace("{playpage:url}",$GLOBALS['cfg_basehost'].$contentLink2,$content);
	$content=str_replace("{playpage:link}",$contentLink,$content);
	$content=str_replace("{playpage:plnum}",$dynPlnum,$content);
	$content=str_replace("{playpage:scnum}",$dynScnum,$content);
	
	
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
	$totalLink = getLinkNum($row['v_playdata'],$id);
	$nextplaylink = getPlayLink2($vType,$vId,date('Y-n',$row['v_addtime']),$row['v_enname'],$id,$from+1>=$totalLink?$totalLink:$from+1);
	$preplaylink  = getPlayLink2($vType,$vId,date('Y-n',$row['v_addtime']),$row['v_enname'],$id,$from-1<=0?0:$from-1);
	$content=str_replace("{playpage:nextplaylink}",$nextplaylink,$content);
	$content=str_replace("{playpage:preplaylink}",$preplaylink,$content);
	if(strpos($content,"{playpage:typename}")>0) 
	{
		$content=str_replace("{playpage:typename}",getTypeName($vType).getExtraTypeName($vExtraType),$content);	
	}
	if(strpos($content,"{playpage:linktypename}")>0) 
	{
		$connector = "</a>";
		$content=str_replace("{playpage:linktypename}","<a href=\"".getChannelPagesLink($vType)."\">".getTypeName($vType).$connector.getExtraTypeName($vExtraType,$connector).$connector,$content);	
	}
	$content=str_replace("{playpage:typelink}",getChannelPagesLink($vType),$content);
	$content=str_replace("{playpage:encodename}",urlencode($row['v_name']),$content);
	$content=str_replace("{playpage:note}",$row['v_note'],$content);
	$content=str_replace("{playpage:longtxt}",$row['v_longtxt'],$content);
	$content=str_replace("{playpage:typeid}",$row['tid'],$content); 
	$content=str_replace("{playpage:diggnum}",$dynDiggnum,$content);
	$content=str_replace("{playpage:treadnum}",$dynTreadnum,$content);
	$content=str_replace("{playpage:score}",$dynScore,$content);
	$content=str_replace("{playpage:scorenum}",$dynScorenum,$content);
	$content=str_replace("{playpage:scorenumer}",$dynScorenumer,$content);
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
	$content=$mainClassObj->parseCurrentEpisode($content,$row,intval($from));
	$content=str_replace("{playpage:tags}",getTagsList($v_tags,"&nbsp;&nbsp;"),$content);
	$content=str_replace("{playpage:nolinkactor}",$v_actor,$content);
	$content=str_replace("{playpage:nolinkdirector}",$row['v_director'],$content);
	$content=str_replace("{playpage:nolinkatags}",$v_tags,$content);
	$content=str_replace("{playpage:publishtime}",$row['v_publishyear'],$content);
	$content=str_replace("{playpage:ver}",$row['v_ver'],$content);
	$content=str_replace("{playpage:publisharea}",$row['v_publisharea'],$content);
	$content=str_replace("{playpage:lang}",$row['v_lang'],$content);
	$content=str_replace("{playpage:addtime}",MyDate('Y-m-d H:i',$row['v_addtime']),$content);
	$content=str_replace("{playpage:addtime2}",MyDate('Y-m-d\TH:i:s',$row['v_addtime']),$content);
	$content=str_replace("{playpage:state}",$row['v_state'],$content);
	$content=str_replace("{playpage:commend}",$row['v_commend'],$content);
	$content=str_replace("{playpage:des}",$v_des,$content);
	$content=str_replace("{seacms:shang}",'<a href="#" onclick="shang(prePage,sssss)">上一集</a>',$content) ;
	$content=str_replace("{seacms:xia}",'<a href="#" onclick="xia(nextPage,zno)">下一集</a>',$content) ;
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
	$partName=getPartName2($row['v_playdata'],$id,$from);
	$partNameN=getPartName2($row['v_playdata'],$id,$from+1);
	$partNameP=getPartName2($row['v_playdata'],$id,$from-1);
	$content = str_replace("{playpage:from}",$partName[0],$content);
	$content = str_replace("{playpage:part}",$partName[1],$content);
	$content = str_replace("{playpage:predz}",$partNameP[2],$content);
	$content = str_replace("{playpage:dz}",$partName[2],$content);
	$content = str_replace("{playpage:nextdz}",$partNameN[2],$content);
	$content = str_replace("{playpage:ename}",$partName[3],$content);

	$linkArr=getLinkArr($row['v_playdata'],0);

	// 获取$linkArr里所有集数 生成数组
	$episodeList = array();
	foreach ($linkArr as $key => $item) {
		// 跳过空项
		if (empty(trim($item))) {
			continue;
		}
		
		// 格式：集数名称$视频地址$其他信息
		$episodeParts = explode('$', $item);
		
		$episodeInfo = array(
			'index' => $key,
			'name' => isset($episodeParts[0]) ? $episodeParts[0] : '',
			'url' => isset($episodeParts[1]) ? $episodeParts[1] : '',
			'extra' => isset($episodeParts[2]) ? $episodeParts[2] : ''
		);
		
		$episodeList[] = $episodeInfo;
	}
	
	// 输出调试（可选）
	//print_r($episodeList['url']); 
	$eurls = '';
	foreach($episodeList as $key=>$item)
	{
		$eurls.=$item['url'].",";
	}
	$eurls=trim($eurls,",");
	$content = str_replace("{playpage:alldz}",$eurls,$content);
	//print_r($eurls); 
	// die;

	
//隐藏的播放地址start
$str=$row['v_playdata'];
$arr1=array();
$arr2=array();
$arr1=explode('$$$',$str);
$p=getPlayerKindsArray2();
foreach($p as $key=>$player2)
{
	if($player2[0]==0)
	{$arr2[]=$key;}
}
foreach($arr2 as $player)
{
	foreach($arr1 as $key=>$dz)
	{
		if(strstr($dz,$player)!==false)
		{$arr1[$key]='该组已屏蔽$$已屏蔽';}
	}
}
$str=implode('$$$',$arr1); //最终地址
//隐藏的播放地址end
	if($cfg_playaddr_enc=='escape'){
		$content = str_replace("{playpage:playurlinfo}","<script>var vid=\"".$row['v_id']."\";var vfrom=\"".$id."\";var vpart=\"".$from."\"; var now=unescape(\"".escape($partName[2])."\");var pn=\"".$partName[3]."\";var next=unescape(\"".escape($partNameN[2])."\");var prePage=\"".$preplaylink."\";var nextPage=\"".$nextplaylink."\";</script>",$content);
	}elseif($cfg_playaddr_enc=='base64'){
		$content = str_replace("{playpage:playurlinfo}","<script>var vid=\"".$row['v_id']."\";var vfrom=\"".$id."\";var vpart=\"".$from."\"; var now=base64decode(\"".base64_encode($partName[2])."\");var pn=\"".$partName[3]."\";var next=base64decode(\"".base64_encode($partNameN[2])."\");var prePage=\"".$preplaylink."\";var nextPage=\"".$nextplaylink."\";</script>",$content);
	}else{
		$content = str_replace("{playpage:playurlinfo}","<script>var vid=\"".$row['v_id']."\";var vfrom=\"".$id."\";var vpart=\"".$from."\";var now=\"".$partName[2]."\";var pn=\"".$partName[3]."\"; var next=\"".$partNameN[2]."\";var prePage=\"".$preplaylink."\";var nextPage=\"".$nextplaylink."\";</script>",$content);
	}
	$content = str_replace("{playpage:textlink}",$typeText."&nbsp;&nbsp;&raquo;&nbsp;&nbsp;<a href='".$contentLink2."'>".$row['v_name']."</a>",$content);
	$playerwidth = 1;
	$playerheight = 1;
	
/*---------插件管理---------*/ 
	require(dirname(__FILE__)."/../data/config.plus.inc.php");   	
  	
    //提高兼容性
	  $HideVideo_off=$PLUS["HideVideo"]['off'] ; $HideVideo_data=$PLUS["HideVideo"]['data'];  $HideVideo_info=$PLUS["HideVideo"]['info']; 
      $HideName_off=$PLUS["HideName"]['off'] ; $HideName_data=$PLUS["HideName"]['data'];  $HideName_info=$PLUS["HideName"]['info']; 
      $HideType_off=$PLUS["HideType"]['off'] ;  $HideType_data=$PLUS["HideType"]['data']; $HideType_info=$PLUS["HideType"]['info']; 
    
	//版权屏蔽
    if($HideVideo_off && in_array($vId,$HideVideo_data)){
		//$content=$mainClassObj->parseGlobal($HideVideo_info);ShowMsg($content,"../index.php",0,2000);exit();
		$content = str_replace("{playpage:player}",$HideVideo_info,$content);
		}
    
	//视频屏蔽
	elseif($HideName_off &&  $HideName_data[0]!="" && preg_match("{".implode("|",$HideName_data) . "}i", $row['v_name'])) {
	 	//$content=$mainClassObj->parseGlobal($HideName_info);ShowMsg($content,"../index.php",0,2000);exit();
		$content = str_replace("{playpage:player}",$HideName_info,$content);
	 		 	
	//限制分类必须使用移动设备
    }elseif($HideType_off  &&  $GLOBALS['isMobile']==false &&  $HideType_data[0]!=""  &&  in_array($row['tid'],$HideType_data)){      	
      	$content = str_replace("{playpage:player}",$HideType_info,$content);					 
    }
	//视频收费
	elseif($vipstop=="yes"){ 
		$viptips="<div class='x-showtips-txt'  style='position:absolute;top:50%;left:50%;width: 100%;transform:translate(-50%,-50%);text-align:center;background: #1a1b1b;padding: 20px;'><div class='x-tips-title' style='font-size:16px;font-weight:700;color:#fff';>抱歉，本片需要购买观看完整版</div><div class='x-tips-subTitle'   style='font-size: 12px;color: #ccc;margin-top: 4px;max-height: 17px';>开通VIP购买此片，可享受会员权限</div><div class='x-showtips-btn'   style='width: 100%;float: left;padding: 5px';><div class='x-btn x-btn-try'  style='border: 1px solid #ebba73;border-radius: 22.5px;box-sizing: border-box;width: 150px;position: relative;margin-top: 14px;display: inline-block;padding: 0 12px; margin-right: 12px;color: #c8a764;background-image: linear-gradient(270deg,#1b1b1b 0,#000 99%)';><div class='x-btn-text' ><a style='display: inline-block;text-align: center;font-size: 13px;color: #ebba73;height: 32px;line-height: 36px; width: 100%;max-width: 100%;overflow: hidden;text-overflow: ellipsis;white-space: nowrap;text-decoration:none'; href=//".$_SERVER['HTTP_HOST']."/video/?".$vId."-".$id."-".$from.getfileSuffix()."&action=pay&from2=".$from.">非会员".$vmoney."".$cfg_pointsname."购买</a></div></div><div class='x-btn x-btn-buy' style='border: 1px solid #ebba73;border-radius: 22.5px;box-sizing: border-box;width: 150px;position: relative;margin-top: 14px;display: inline-block;padding: 0 12px;background-image: linear-gradient(132deg,#e1b271 0,#fce5aa 100%)';><div class='x-btn-text x-btn-buy-text'><a  style='display: inline-block;text-align: center;font-size: 13px;color: #ebba73;height: 32px;line-height: 36px;width: 100%;max-width: 100%;overflow: hidden;text-overflow: ellipsis;white-space: nowrap;font-size: 13px;font-size: 13px;font-weight: 700;color: #5b3301;text-decoration:none'; href='/member/index.php'>开通会员</a></div></div></div></div>";
	
      	$content = str_replace("{playpage:player}",$viptips,$content);					 
    }
	else{  	
/*---------插件管理---------*/
     
$password=$row['v_psd'];
$playerurl='/'.$cfg_cmspath.'/js/player/';
$playerurl=str_replace('//','/',$playerurl);
if(!empty($password) AND !in_array($from,$viparr)){
		$postedPassword = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
		if(!hash_equals((string)$password, $postedPassword))  {
		$playPasswordQr = trim((string)$GLOBALS['cfg_ewm']);
		if ($playPasswordQr !== '') {
			$playPasswordQr = preg_replace('#^https?:#i', '', $playPasswordQr);
		}
		$playPasswordFallbackQr = '/' . ltrim((string)$cfg_cmspath, '/') . 'pic/ewm.png';
		if ($playPasswordQr === '') {
			$playPasswordQr = $playPasswordFallbackQr;
		}
		$playPasswordFailed = array_key_exists('password', $_POST);
		$playPasswordVideoId = intval($vId);
		ob_start();
		?>
		<style>
		.sea-play-password{position:absolute;inset:0;z-index:20;display:flex;align-items:center;justify-content:center;padding:22px;overflow-y:auto;color:#f5f6f8;background:radial-gradient(circle at 50% -10%,rgba(255,138,0,.18),transparent 46%),linear-gradient(135deg,#101114 0%,#1a1b20 52%,#101114 100%);font-family:"PingFang SC","Microsoft YaHei",-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;-webkit-font-smoothing:antialiased;}
		.sea-play-password *,.sea-play-password *::before,.sea-play-password *::after{box-sizing:border-box;}
		.sea-play-password__card{display:flex;align-items:center;justify-content:center;gap:30px;width:100%;max-width:600px;margin:auto;padding:26px 30px;border:1px solid rgba(255,255,255,.09);border-radius:20px;background:rgba(27,28,33,.88);box-shadow:0 24px 60px -28px rgba(0,0,0,.85);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);}
		.sea-play-password__main{flex:1 1 310px;min-width:0;text-align:center;}
		.sea-play-password__lock{display:flex;align-items:center;justify-content:center;width:52px;height:52px;margin:0 auto 14px;border:1px solid rgba(255,138,0,.28);border-radius:16px;background:rgba(255,138,0,.12);color:#ffa733;font-size:22px;box-shadow:0 10px 26px -14px rgba(255,138,0,.7);}
		.sea-play-password__title{margin:0;color:#fff;font-size:21px;font-weight:700;line-height:30px;letter-spacing:.02em;}
		.sea-play-password__desc{margin:5px 0 0;color:rgba(255,255,255,.58);font-size:13px;line-height:20px;}
		.sea-play-password__error{margin:12px 0 0;padding:7px 10px;border:1px solid rgba(255,99,99,.25);border-radius:8px;background:rgba(255,72,72,.12);color:#ffaaaa;font-size:12px;line-height:18px;}
		.sea-play-password__form{display:flex;gap:9px;margin-top:19px;}
		.sea-play-password__input{flex:1 1 auto;min-width:0;width:100%;height:44px;padding:0 13px;border:1px solid #3b3e46;border-radius:10px;outline:0;background:#111216;color:#fff;font-size:14px;line-height:42px;transition:border-color .18s ease,box-shadow .18s ease;}
		.sea-play-password__input::placeholder{color:#737783;}
		.sea-play-password__input:focus{border-color:#ff8a00;box-shadow:0 0 0 3px rgba(255,138,0,.14);}
		.sea-play-password__submit{flex:0 0 auto;height:44px;padding:0 19px;border:0;border-radius:10px;background:linear-gradient(135deg,#ff9f1a,#ff6a00);color:#fff;font-family:inherit;font-size:14px;font-weight:600;line-height:44px;white-space:nowrap;cursor:pointer;box-shadow:0 10px 24px -12px rgba(255,138,0,.8);transition:filter .18s ease,transform .18s ease;}
		.sea-play-password__submit:hover{filter:brightness(1.07);}
		.sea-play-password__submit:active{transform:translateY(1px);}
		.sea-play-password__submit:focus-visible{outline:2px solid rgba(255,167,51,.65);outline-offset:2px;}
		.sea-play-password__hint{margin:11px 0 0;color:rgba(255,255,255,.42);font-size:12px;line-height:18px;}
		.sea-play-password__hint strong{color:#ffa733;font-weight:600;}
		.sea-play-password__qr{flex:0 0 132px;padding-left:26px;border-left:1px solid rgba(255,255,255,.09);text-align:center;}
		.sea-play-password__qr img{display:block;width:112px;height:112px;margin:0 auto 9px;padding:5px;border-radius:10px;background:#fff;object-fit:contain;}
		.sea-play-password__qr p{margin:0;color:rgba(255,255,255,.5);font-size:11px;line-height:18px;}
		@media (max-width:767px){
			.sea-play-password{padding:10px;}
			.sea-play-password__card{max-width:430px;padding:12px;border-radius:14px;gap:12px;}
			.sea-play-password__main{flex:1 1 auto;}
			.sea-play-password__qr{display:block;flex:0 0 82px;padding-left:12px;}
			.sea-play-password__qr img{width:76px;height:76px;margin-bottom:5px;padding:3px;border-radius:7px;}
			.sea-play-password__qr p{font-size:9px;line-height:14px;}
			.sea-play-password__lock{display:none;}
			.sea-play-password__title{font-size:15px;line-height:21px;}
			.sea-play-password__desc{margin-top:3px;font-size:11px;line-height:16px;}
			.sea-play-password__error{margin-top:7px;padding:4px 8px;font-size:11px;line-height:16px;}
			.sea-play-password__form{margin-top:11px;gap:7px;}
			.sea-play-password__input{height:36px;padding:0 10px;border-radius:8px;font-size:12px;line-height:34px;}
			.sea-play-password__submit{height:36px;padding:0 12px;border-radius:8px;font-size:12px;line-height:36px;}
			.sea-play-password__hint{margin-top:8px;font-size:10px;line-height:15px;}
		}
		@media (max-width:420px){
			.sea-play-password__card{gap:9px;padding:10px;}
			.sea-play-password__qr{flex-basis:68px;padding-left:9px;}
			.sea-play-password__qr img{width:62px;height:62px;}
			.sea-play-password__qr p{font-size:8px;line-height:12px;}
			.sea-play-password__title{font-size:14px;}
			.sea-play-password__desc{font-size:10px;}
			.sea-play-password__submit{padding:0 10px;}
		}
		@media (prefers-reduced-motion:reduce){
			.sea-play-password__input,.sea-play-password__submit{transition:none;}
		}
		</style>
		<div class="sea-play-password">
			<div class="sea-play-password__card">
				<div class="sea-play-password__main">
					<div class="sea-play-password__lock" aria-hidden="true"><i class="fa fa-lock"></i></div>
					<h3 class="sea-play-password__title">本集受播放密码保护</h3>
					<p class="sea-play-password__desc">请输入播放密码，验证通过后即可观看</p>
					<?php if ($playPasswordFailed) { ?>
					<div class="sea-play-password__error" role="alert">密码不正确，请重新输入</div>
					<?php } ?>
					<form class="sea-play-password__form" action="" method="post">
						<input class="sea-play-password__input" type="password" name="password" maxlength="30" autocomplete="off" aria-label="播放密码" placeholder="请输入播放密码" required />
						<button class="sea-play-password__submit" type="submit">立即播放</button>
					</form>
					<p class="sea-play-password__hint">没有密码？请扫码关注公众号，回复影片编号 <strong><?php echo $playPasswordVideoId; ?></strong> 获取</p>
				</div>
				<?php if ($playPasswordQr !== '') { ?>
				<div class="sea-play-password__qr">
					<img src="<?php echo htmlspecialchars($playPasswordQr, ENT_QUOTES, 'UTF-8'); ?>" width="112" height="112" alt="扫码关注公众号获取播放密码" data-fallback="<?php echo htmlspecialchars($playPasswordFallbackQr, ENT_QUOTES, 'UTF-8'); ?>" onerror="if(this.getAttribute('data-fallback')&&this.src!==this.getAttribute('data-fallback')){this.src=this.getAttribute('data-fallback');this.removeAttribute('data-fallback');}else{this.parentNode.style.display='none';}" />
					<p>扫码关注公众号<br />回复编号 <?php echo $playPasswordVideoId; ?></p>
				</div>
				<?php } ?>
			</div>
		</div>
		<?php
		$playPasswordHtml = ob_get_clean();
		$content = str_replace("{playpage:player}", $playPasswordHtml, $content);
		unset($playPasswordQr, $playPasswordFallbackQr, $playPasswordFailed, $playPasswordVideoId, $playPasswordHtml);
		}
	else{
		if($cfg_runmode==2) $content = str_replace("{playpage:player}","<iframe id='cciframe' scrolling='no' frameborder='0' allowfullscreen></iframe><script>var pn=pn;var forcejx1=forcejx;var forcejx2=\"no\";var forcejx3=forcejx;if(forcejx1!=forcejx2 && contains(unforcejxARR,pn)==false){pn=forcejx3;}else{pn=pn;}document.getElementById(\"cciframe\").width = playerw;document.getElementById(\"cciframe\").height = playerh;document.getElementById(\"cciframe\").src = '{$playerurl}'+ pn + '.html?v=20261217fullscreen1';</script>",$content);
		else $content = str_replace("{playpage:player}","<iframe id='cciframe' scrolling='no' frameborder='0' allowfullscreen></iframe><script>var pn=pn;var forcejx1=forcejx;var forcejx2=\"no\";var forcejx3=forcejx;if(forcejx1!=forcejx2 && contains(unforcejxARR,pn)==false){pn=forcejx3;}else{pn=pn;}document.getElementById(\"cciframe\").width = playerw;document.getElementById(\"cciframe\").height = playerh;document.getElementById(\"cciframe\").src = '{$playerurl}'+ pn + '.html?v=20261217fullscreen1';</script>",$content);
	}	
	
}
else{
	if($cfg_runmode==2) $content = str_replace("{playpage:player}","<iframe id='cciframe' scrolling='no' frameborder='0' allowfullscreen></iframe><script>var pn=pn;var forcejx1=forcejx;var forcejx2=\"no\";var forcejx3=forcejx;if(forcejx1!=forcejx2 && contains(unforcejxARR,pn)==false){pn=forcejx3;}else{pn=pn;}document.getElementById(\"cciframe\").width = playerw;document.getElementById(\"cciframe\").height = playerh;document.getElementById(\"cciframe\").src = '{$playerurl}'+ pn + '.html?v=20261217fullscreen1';</script>",$content);
	else $content = str_replace("{playpage:player}","<iframe id='cciframe' scrolling='no' frameborder='0' allowfullscreen></iframe><script>var pn=pn;var forcejx1=forcejx;var forcejx2=\"no\";var forcejx3=forcejx;if(forcejx1!=forcejx2 && contains(unforcejxARR,pn)==false){pn=forcejx3;}else{pn=pn;}document.getElementById(\"cciframe\").width = playerw;document.getElementById(\"cciframe\").height = playerh;document.getElementById(\"cciframe\").src = '{$playerurl}'+ pn + '.html?v=20261217fullscreen1';</script>",$content);
}
	}

	$content=$mainClassObj->parseIf($content);
	$content=$mainClassObj->parseGlobal($content);
	$content=str_replace("{playpage:link}",$contentLink,$content);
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



function parsePlayPart($templatePath,$currentTypeId,$vtag)
{
	global $mainClassObj;
	$content=loadFile(sea_ROOT.$templatePath);
	$content=$mainClassObj->parsePlayPageSpecial($content);
	$content=$mainClassObj->parseTopAndFoot($content);
	$content=$mainClassObj->parseMenuList($content,"",$currentTypeId);
	$content=$mainClassObj->parseHistory($content);
	$content=$mainClassObj->parseSelf($content);
	$content=$mainClassObj->parseGlobal($content);	
	$content=$mainClassObj->parseAreaList($content);
	$content=$mainClassObj->parseVideoList($content,$currentTypeId,'','');
	$content=$mainClassObj->parseNewsList($content,$currentTypeId,$vtag,'');
	$content=$mainClassObj->parseCommentList($content,0);
	$content=$mainClassObj->parseGbookList($content);
	$content=$mainClassObj->parseTopicList($content);
	$content = str_replace("{seacms:currenttypeid}",$currentTypeId,$content);
	return $content;
}

function getPartName2($playData,$m,$n){
	$PartName=array('','','','');
	$playDataarray1=explode("$$$",$playData);
	if(strpos(isset($playDataarray1[$m]) ? $playDataarray1[$m] : '',"$$")>0){
		$playDataarray2=explode("$$",$playDataarray1[$m]);
		$PartName[0]=$playDataarray2[0];
			$playDataarray3=explode("#",isset($playDataarray2[1]) ? $playDataarray2[1] : '');
			if(strpos(isset($playDataarray3[$n]) ? $playDataarray3[$n] : '',"$")>0){
				$playDataarray4=explode("$",$playDataarray3[$n]);
				$PartName[1]=isset($playDataarray4[0]) ? $playDataarray4[0] : '';
				$PartName[2]=isset($playDataarray4[1]) ? $playDataarray4[1] : '';
				$PartName[3]=isset($playDataarray4[2]) ? $playDataarray4[2] : '';
			}
	}

return $PartName;
}




function getLinkNum($playData,$m){
	//if(strpos($playData,"$$$")>0){
	$playDataarray1=explode("$$$",(string)$playData);
	if(!isset($playDataarray1[$m])) return 0;
	$playDataarray2=explode("$$",$playDataarray1[$m]);
	if(!isset($playDataarray2[1])) return 0;
	return count(explode('#',$playDataarray2[1]))-1;
}

function getLinkArr($playData,$m){
	//if(strpos($playData,"$$$")>0){
	$playDataarray1=explode("$$$",(string)$playData);
	if(!isset($playDataarray1[$m])) return array();
	$playDataarray2=explode("$$",$playDataarray1[$m]);
	if(!isset($playDataarray2[1])) return array();
	return explode('#',$playDataarray2[1]);
}
?>
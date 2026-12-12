<?php 
require_once(dirname(__FILE__)."/config.php");
require_once(sea_INC."/charset.func.php");
require_once(sea_INC."/danmaku.php");
require_once(sea_INC."/player_ads.php");


CheckPurview();
dm_ensure_schema();
ads_ensure_schema();
if(empty($action))
{
	$action = '';
}
global $cfg_ismakeplay,$cfg_alertwinw,$cfg_alertwinh;
$m_file = sea_ROOT."/js/play.js";
$playerKindsfile = sea_DATA."/admin/playerKinds.xml";
if ($action === 'save_danmaku') {
    $allowedGids = isset($_POST['allowed_gids']) && is_array($_POST['allowed_gids']) ? array_map('intval', $_POST['allowed_gids']) : array();
    $config = array(
        'enabled' => isset($_POST['enabled']) && $_POST['enabled'] === 'on' ? 'on' : 'off',
        'terminals' => array(
            'web' => !empty($_POST['terminal_web']) ? 1 : 0,
            'mobile' => !empty($_POST['terminal_mobile']) ? 1 : 0,
            'tv' => !empty($_POST['terminal_tv']) ? 1 : 0
        ),
        'guest_send' => !empty($_POST['guest_send']) ? 1 : 0,
        'allowed_gids' => $allowedGids,
        'interval' => intval($_POST['interval'] ?? 5),
        'rate_limit' => intval($_POST['rate_limit'] ?? 20),
        'rate_window' => intval($_POST['rate_window'] ?? 60),
        'max_length' => intval($_POST['max_length'] ?? 50),
        'banned_words' => trim((string)($_POST['banned_words'] ?? '')),
        'banned_users' => trim((string)($_POST['banned_users'] ?? '')),
        'audit_mode' => (string)($_POST['audit_mode'] ?? 'open'),
        'report_auto_hide' => intval($_POST['report_auto_hide'] ?? 5),
        'quick_phrases' => array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', (string)($_POST['quick_phrases'] ?? ''))), 'strlen')),
        'sync_interval' => intval($_POST['sync_interval'] ?? 15),
        'window_seconds' => intval($_POST['window_seconds'] ?? 180)
    );
    if (!dm_save_config($config)) {
        ShowMsg('保存失败，请检查 data/admin 目录写入权限', '-1');
    }
    ShowMsg('弹幕设置已保存', 'admin_player.php?tab=danmaku');
    exit;
}
if ($action === 'ad_stats') {
    $adId = preg_replace('/[^A-Za-z0-9_\-]/', '', (string)($_GET['id'] ?? ''));
    $stats = array();
    if ($adId !== '') {
        $safeAd = dm_escape($adId);
        $dsql->SetQuery("SELECT * FROM sea_player_ad_stat_daily WHERE ad_id='$safeAd' ORDER BY stat_date DESC LIMIT 30");
        $dsql->Execute('admin_ad_stats');
        while ($row = $dsql->GetArray('admin_ad_stats')) { $stats[] = $row; }
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($stats, JSON_UNESCAPED_UNICODE);
    exit;
}
if ($action === 'save_ads') {
    $adsConfig = ads_load_config(true);
    $adsConfig['enabled'] = !empty($_POST['ads_enabled']) ? 1 : 0;
    $ads = isset($_POST['ads']) && is_array($_POST['ads']) ? $_POST['ads'] : array();
    $normalized = array();
    foreach ($ads as $id => $input) {
        if (!is_array($input)) continue;
        $input['id'] = preg_match('/^[A-Za-z0-9_\-]{3,40}$/', (string)$id) ? (string)$id : '';
        $current = null;
        foreach ($adsConfig['ads'] as $oldAd) {
            if ($oldAd['id'] === $id) { $current = $oldAd; break; }
        }
        $input['enabled'] = !empty($input['enabled']) ? 1 : 0;
        foreach (array('web', 'mobile', 'tv') as $terminal) {
            $input['terminals'][$terminal] = !empty($input['terminals'][$terminal]) ? 1 : 0;
        }
        $ad = ads_normalize_ad($input, $current);
        if ($input['id'] === '') continue;
        $ad['id'] = $input['id'];
        $normalized[] = $ad;
    }
    $adsConfig['ads'] = $normalized;
    if (!ads_save_config($adsConfig)) {
        ShowMsg('广告配置保存失败，请检查 data/admin 目录写入权限', '-1');
    }
    ShowMsg('广告设置已保存', 'admin_player.php?tab=ads');
    exit;
}
if ($action === 'ad_migrate_app') {
    if (ads_migrate_app_pre()) {
        ShowMsg('旧 App 播放前广告已导入，默认关闭，请确认素材后手动启用', 'admin_player.php?tab=ads');
    } else {
        ShowMsg('没有可迁移的 App 播放前视频，或已经迁移', 'admin_player.php?tab=ads');
    }
    exit;
}
if ($action === 'ad_delete') {
    $id = preg_replace('/[^A-Za-z0-9_\-]/', '', (string)($_POST['id'] ?? ''));
    $config = ads_load_config(true);
    $config['ads'] = array_values(array_filter($config['ads'], function ($ad) use ($id) { return $ad['id'] !== $id; }));
    ads_save_config($config);
    ShowMsg('广告已删除', 'admin_player.php?tab=ads');
    exit;
}
if ($action === 'ad_add') {
    $config = ads_load_config(true);
    $slot = (string)($_POST['slot'] ?? 'pre');
    $ad = ads_default_ad($slot);
    $ad['name'] = '新广告（请编辑）';
    $config['ads'][] = $ad;
    ads_save_config($config);
    header('Location: admin_player.php?tab=ads&edit=' . urlencode($ad['id']));
    exit;
}

if($action=="edit")
{
	$forcejx = (string)($forcejx ?? 'dm');
	if (in_array($forcejx, array('ck', 'dp'), true)) { $forcejx = 'dm'; $_POST['forcejx'] = 'dm'; }
	$fp = fopen($m_file,'r');
	$player = fread($fp,filesize($m_file));
	fclose($fp);
	$player=preg_replace("/playerw='(.*?)';/is","playerw='".$playerwidth."';",$player);
	$player=preg_replace("/playerh='(.*?)';/is","playerh='".$playerheight."';",$player);
	$player=preg_replace("/mplayerw='(.*?)';/is","mplayerw='".$mplayerwidth."';",$player);
	$player=preg_replace("/mplayerh='(.*?)';/is","mplayerh='".$mplayerheight."';",$player);
	$player=preg_replace("/adsPage=(.*?)\";/is","adsPage=\"".$adbeforeplay."\";",$player);
	$player=preg_replace("/adsTime=(\d+);/is","adsTime=".$adtimebeforeplay.";",$player);
	$player=preg_replace("/jxAname=(.*?)\";/is","jxAname=\"".$jxAname."\";",$player);
	$player=preg_replace("/jxBname=(.*?)\";/is","jxBname=\"".$jxBname."\";",$player);
	$player=preg_replace("/jxCname=(.*?)\";/is","jxCname=\"".$jxCname."\";",$player);
	$player=preg_replace("/jxDname=(.*?)\";/is","jxDname=\"".$jxDname."\";",$player);
	$player=preg_replace("/jxEname=(.*?)\";/is","jxEname=\"".$jxEname."\";",$player);
	$player=preg_replace("/jxFname=(.*?)\";/is","jxFname=\"".$jxFname."\";",$player);
	$player=preg_replace("/jxGname=(.*?)\";/is","jxGname=\"".$jxGname."\";",$player);
	$player=preg_replace("/jxHname=(.*?)\";/is","jxHname=\"".$jxHname."\";",$player);
	$player=preg_replace("/jxIname=(.*?)\";/is","jxIname=\"".$jxIname."\";",$player);
	$player=preg_replace("/jxAapi=(.*?)\";/is","jxAapi=\"".$jxAapi."\";",$player);
	$player=preg_replace("/jxBapi=(.*?)\";/is","jxBapi=\"".$jxBapi."\";",$player);
	$player=preg_replace("/jxCapi=(.*?)\";/is","jxCapi=\"".$jxCapi."\";",$player);
	$player=preg_replace("/jxDapi=(.*?)\";/is","jxDapi=\"".$jxDapi."\";",$player);
	$player=preg_replace("/jxEapi=(.*?)\";/is","jxEapi=\"".$jxEapi."\";",$player);
	$player=preg_replace("/jxFapi=(.*?)\";/is","jxFapi=\"".$jxFapi."\";",$player);
	$player=preg_replace("/jxGapi=(.*?)\";/is","jxGapi=\"".$jxGapi."\";",$player);
	$player=preg_replace("/jxHapi=(.*?)\";/is","jxHapi=\"".$jxHapi."\";",$player);
	$player=preg_replace("/jxIapi=(.*?)\";/is","jxIapi=\"".$jxIapi."\";",$player);
	$player=preg_replace("/forcejx=(.*?)\";/is","forcejx=\"".$forcejx."\";",$player);
	$player=preg_replace("/unforcejx=(.*?)\";/is","unforcejx=\"".$unforcejx."\";",$player);
	$fp = fopen($m_file,'w');
	flock($fp,3);
	fwrite($fp,$player);
	fclose($fp);
	ShowMsg("成功保存设置!","admin_player.php");
	exit;
}
elseif($action=="save")
{
	$e_id = (isset($e_id) && is_array($e_id)) ? array_values(array_filter(array_map('intval',$e_id))) : array();
	if(empty($e_id))
	{
		ShowMsg("请选择要修改的项目","-1");
		exit();
	}
	$xml = simplexml_load_file($playerKindsfile);
	if(!$xml){$xml = simplexml_load_string(file_get_contents($playerKindsfile));}
	$i = 0;
	$found = 0;
	foreach($xml as $player){
		$i++;
		if(in_array($i,$e_id)){
			if(!isset(${'sort'.$i}) || !isset(${'postfix'.$i}) || !isset(${'flag'.$i}) || !isset(${'info'.$i}))
			{
				ShowMsg("提交数据不完整，请返回重试！","-1");
				exit();
			}
			$postfix = stripslashes(${'postfix'.$i});
			if(!preg_match('/^[0-9a-zA-Z_\-]+$/',$postfix))
			{
				ShowMsg("后缀含有非法字符，请返回检查！","-1");
				exit();
			}
			$player['sort']=intval(${'sort'.$i});
			$player['postfix']=$postfix;
			$player['flag']=gb2utf8(stripslashes(${'flag'.$i}));
			if ($postfix === 'dm') { $player['flag'] = 'Video.js 弹幕播放'; }
			if ($postfix === 'jplayer') { $player['flag'] = 'Video.js 音频播放'; }
			$player->intro=gb2utf8(stripslashes(${'info'.$i}));
			$found++;
			}
	}
	if($found==0)
	{
		ShowMsg("所选播放来源不存在！","-1");
		exit();
	}
	$xml->asXML($playerKindsfile);
	ShowMsg("成功保存设置!","admin_player.php?action=boardsource");
	exit;
}
elseif($action=="boardsource")
{
	include(sea_ADMIN.'/templets/admin_player.htm');
	exit();
}
elseif($action=="modifysourceban")
{
	$id = intval($id);
	$xml = simplexml_load_file($playerKindsfile);
	if(!$xml){$xml = simplexml_load_string(file_get_contents($playerKindsfile));}
	$i=0;
	$found=false;
	foreach($xml as $player){
		$i++;
		if($i==$id){
			if($player['open']==0)
			$player['open']=1;
			else
			$player['open']=0;
			$found=true;
			}
		}
	if(!$found)
	{
		ShowMsg("需要操作的播放来源不存在！","-1");
		exit();
	}
	$xml->asXML($playerKindsfile);
	header('Location: admin_player.php?action=boardsource');
	exit();
}
elseif($action=="modifysource")
{
	$id = intval($id);
	$xml = simplexml_load_file($playerKindsfile);
	if(!$xml){$xml = simplexml_load_string(file_get_contents($playerKindsfile));}
	$i=0;
	$found=false;
	foreach($xml as $player){
		$i++;
		if($i==$id){
			$postfix = stripslashes($postfix);
			if(!preg_match('/^[0-9a-zA-Z_\-]+$/',$postfix))
			{
				ShowMsg("后缀含有非法字符，请返回检查！","-1");
				exit();
			}
			$player['sort']=intval($sort);
			$player['postfix']=$postfix;
			$player->intro=gb2utf8(stripslashes($info));
			$found=true;
			}
	}
	if(!$found)
	{
		ShowMsg("需要修改的播放来源不存在！","-1");
		exit();
	}
	$xml->asXML($playerKindsfile);
	echo "<script>alert('修改成功！');</script>";
	exit();
}
elseif($action=="addnew")
{
	//add new
	$playername=isset($_POST['playername'])?$_POST['playername']:'';
	$info=isset($_POST['info'])?$_POST['info']:'';
	$order=isset($_POST['order'])?intval($_POST['order']):0;
	$trail=isset($_POST['trail'])?stripslashes($_POST['trail']):'';
	if($playername==''||$trail==''||!isset($_POST['order'])||$_POST['order']=='')
	{
		ShowMsg("请输入播放器名字，后缀，排序。","-1");
		exit();
	}
	if(!preg_match('/^[0-9a-zA-Z_\-]+$/',$trail))
	{
		ShowMsg("后缀含有非法字符，只允许字母、数字、下划线和横线！","-1");
		exit();
	}
	$defaultfolder="../js/player";
	if(empty($filedir)) $filedir=$defaultfolder;
	if($filedir!=$defaultfolder){
		ShowMsg("只能把模板添加在{$defaultfolder}文件夹","admin_player.php?action=boardsource");
		exit;
	}
	if(file_exists($filedir."/".$trail.".html")){
		ShowMsg("已存在该文件请更换名称","-1");
		exit;
	}
	//先创建模板文件，成功后再写入XML，避免产生孤儿条目
	$content = isset($content)?$content:'';
	createTextFile($content,$filedir."/".$trail.".html");
	if(!file_exists($filedir."/".$trail.".html"))
	{
		ShowMsg("创建播放器模板文件失败！","-1");
		exit();
	}
	$playername = gb2utf8($playername);
	$info = gb2utf8($info);
	$doc = new DOMDocument();
	$doc->formatOutput = true;
	$doc->load($playerKindsfile);
	$root = $doc->documentElement;
	$index = $doc->createElement('player');
	$root->appendChild($index);

	$open = $doc->createAttribute("open");
	$openvalue = $doc->createTextNode('1');
	$open->appendChild($openvalue);
	$index->appendChild($open);

	$sort = $doc->createAttribute("sort");
	$sortvalue = $doc->createTextNode($order);
	$sort->appendChild($sortvalue);
	$index->appendChild($sort);

	$postfix = $doc->createAttribute("postfix");
	$postfixvalue = $doc->createTextNode($trail);
	$postfix->appendChild($postfixvalue);
	$index->appendChild($postfix);

	$flag = $doc->createAttribute("flag");
	$flagvalue = $doc->createTextNode($playername);
	$flag->appendChild($flagvalue);
	$index->appendChild($flag);

	$des = $doc->createAttribute("des");
	$desvalue = $doc->createTextNode("");
	$des->appendChild($desvalue);
	$index->appendChild($des);

	$intro = $doc->createElement("intro");
	$introvalue = $doc->createCDATASection($info);
	$intro->appendChild($introvalue);
	$index->appendChild($intro);

	$doc->save($playerKindsfile);
	ShowMsg("操作成功！","admin_player.php?action=boardsource");
	exit();
}
elseif($action=="delete")
{
	$id = intval($id);
	$xml = simplexml_load_file($playerKindsfile);
	if(!$xml){$xml = simplexml_load_string(file_get_contents($playerKindsfile));}
	$i=0;
	$found=false;
	$postfix='';
	foreach($xml as $player){
		$i++;
		if($i==$id){
			$postfix=(string)$player['postfix'];
			unset($xml->player[$i-1]); //索引从0开始。
			$found=true;
			break;
			}
	}
	if(!$found)
	{
		ShowMsg("需要删除的播放来源不存在！","-1");
		exit();
	}
	$xml->asXML($playerKindsfile);
	//文件名取自被删条目的postfix属性，白名单校验后才删除，不再信任外部playerfile参数
	if(preg_match('/^[0-9a-zA-Z_\-]+$/',$postfix))
	{
		$filedir='../js/player/'.$postfix.'.html';
		if(file_exists($filedir)) unlink($filedir);
	}
	ShowMsg("操作成功！","admin_player.php?action=boardsource");
	exit();
}
else
{
	$fp = fopen($m_file,'r');
	$player = fread($fp,filesize($m_file));
	fclose($fp);
	$playerWidth=getrulevalue($player,"playerw='","';");
	$playerHeight=getrulevalue($player,"playerh='","';");
	$mplayerWidth=getrulevalue($player,"mplayerw='","';");
	$mplayerHeight=getrulevalue($player,"mplayerh='","';");
	$playerBeforeAdUrl=getrulevalue($player,"adsPage=\"","\";");
	$playerBeforeTime=getrulevalue($player,"adsTime=",";");
	
	$jxAname=getrulevalue($player,"jxAname=\"","\";");
	$jxBname=getrulevalue($player,"jxBname=\"","\";");
	$jxCname=getrulevalue($player,"jxCname=\"","\";");
	$jxDname=getrulevalue($player,"jxDname=\"","\";");
	$jxEname=getrulevalue($player,"jxEname=\"","\";");
	$jxFname=getrulevalue($player,"jxFname=\"","\";");
	$jxGname=getrulevalue($player,"jxGname=\"","\";");
	$jxHname=getrulevalue($player,"jxHname=\"","\";");
	$jxIname=getrulevalue($player,"jxIname=\"","\";");
	
	$jxAapi=getrulevalue($player,"jxAapi=\"","\";");
	$jxBapi=getrulevalue($player,"jxBapi=\"","\";");
	$jxCapi=getrulevalue($player,"jxCapi=\"","\";");
	$jxDapi=getrulevalue($player,"jxDapi=\"","\";");
	$jxEapi=getrulevalue($player,"jxEapi=\"","\";");
	$jxFapi=getrulevalue($player,"jxFapi=\"","\";");
	$jxGapi=getrulevalue($player,"jxGapi=\"","\";");
	$jxHapi=getrulevalue($player,"jxHapi=\"","\";");
	$jxIapi=getrulevalue($player,"jxIapi=\"","\";");
	
	$forcejx=getrulevalue($player,"forcejx=\"","\";");
	$unforcejx=getrulevalue($player,"unforcejx=\"","\";");
	if (in_array($forcejx, array('ck', 'dp'), true)) {
		$forcejx = 'dm';
		$player = preg_replace('/forcejx="(ck|dp)";/', 'forcejx="dm";', $player);
		@file_put_contents($m_file, $player, LOCK_EX);
	}
	$dmConfig = dm_load_config(true);
	$playerAdsConfig = ads_load_config(true);
	$adStats = array();
	$dsql->SetQuery('SELECT ad_id,SUM(impressions) AS impressions,SUM(completes) AS completes,SUM(skips) AS skips,SUM(clicks) AS clicks FROM sea_player_ad_stat_daily GROUP BY ad_id');
	$dsql->Execute('admin_ad_totals');
	while ($stat = $dsql->GetArray('admin_ad_totals')) { $adStats[$stat['ad_id']] = $stat; }
	$memberGroups = array();
	$dsql->SetQuery('SELECT gid,gname FROM sea_member_group ORDER BY gid ASC');
	$dsql->Execute('admin_player_groups');
	while ($group = $dsql->GetArray('admin_player_groups')) { $memberGroups[] = $group; }
	$activeTab = preg_replace('/[^a-z]/', '', (string)($_GET['tab'] ?? 'player')) ?: 'player';
	$editAdId = preg_replace('/[^A-Za-z0-9_\-]/', '', (string)($_GET['edit'] ?? ''));
	
	include(sea_ADMIN.'/templets/admin_player.htm');
	exit();
}

function getrulevalue($content,$str1,$str2)
{
	if(!empty($content) && !empty($str1) && !empty($str2)){
		$labelRule = buildregx($str1."(.*?)".$str2,"is");
		preg_match_all($labelRule,$content,$ar);
		return $ar[1][0];
	}
}
?>
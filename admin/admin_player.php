<?php 
require_once(dirname(__FILE__)."/config.php");
require_once(sea_INC."/meili_search.php");
require_once(sea_INC."/charset.func.php");
require_once(sea_INC."/danmaku.php");
require_once(sea_INC."/player_ads.php");
require_once(sea_INC."/player_badge.php");
require_once(sea_INC."/player_parse.php");


CheckPurview();
if(empty($action))
{
	$action = '';
}
global $cfg_ismakeplay,$cfg_alertwinw,$cfg_alertwinh;
$m_file = sea_ROOT."/js/play.js";
$playerKindsfile = sea_DATA."/admin/playerKinds.xml";
if ($action === 'save_parse') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { ShowMsg('请通过后台表单提交海洋解析配置', '-1'); exit; }
    $interfaces = isset($_POST['interfaces']) && is_array($_POST['interfaces']) ? $_POST['interfaces'] : array();
    // 公共初始化会对 POST 统一 addslashes；写入独立 PHP 配置前还原本次输入。
    foreach ($interfaces as $parseIndex => $parseRow) {
        if (is_array($parseRow)) {
            foreach ($parseRow as $parseKey => $parseValue) {
                if (is_string($parseValue)) $interfaces[$parseIndex][$parseKey] = stripslashes($parseValue);
            }
        } elseif (is_string($parseRow)) {
            $interfaces[$parseIndex] = stripslashes($parseRow);
        }
    }
    foreach ($interfaces as $parseRow) {
        $checkUrl = is_array($parseRow) ? trim((string)($parseRow['url'] ?? ($parseRow['api'] ?? ''))) : trim((string)$parseRow);
        if ($checkUrl !== '' && !parse_valid_http_url($checkUrl)) {
            ShowMsg('解析接口地址必须是完整的 http:// 或 https:// 地址', '-1');
            exit;
        }
    }
    if (!parse_save_config($interfaces)) {
        ShowMsg('海洋·解析配置保存失败，请检查 data/admin 目录写入权限', '-1');
    }
    ShowMsg('海洋·解析配置已保存', 'admin_player.php?tab=parse');
    exit;
}
if ($action === 'save_badge') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { ShowMsg('请通过后台表单提交播放器角标设置', '-1'); exit; }
    if (!badge_save_config($_POST)) {
        ShowMsg('角标配置保存失败，请检查 data/admin 目录写入权限', '-1');
    }
    ShowMsg('海洋·角标配置已保存', 'admin_player.php?tab=badge');
    exit;
}
if ($action === 'save_ads') {
    $adsConfig = ads_load_config(true);
    $ads = isset($_POST['ads']) && is_array($_POST['ads']) ? $_POST['ads'] : array();
    // 未随本次表单提交的既有广告保持不变；删除只通过独立的 ad_delete 动作执行。
    $normalized = array_values($adsConfig['ads']);
    $indexById = array();
    foreach ($normalized as $index => $oldAd) {
        if (isset($oldAd['id'])) $indexById[$oldAd['id']] = $index;
    }
    foreach ($ads as $id => $input) {
        if (!is_array($input)) continue;
        $input['id'] = preg_match('/^[A-Za-z0-9_\-]{3,40}$/', (string)$id) ? (string)$id : '';
        $current = null;
        foreach ($adsConfig['ads'] as $oldAd) {
            if ($oldAd['id'] === $id) { $current = $oldAd; break; }
        }
        if (array_key_exists('enabled', $input)) $input['enabled'] = !empty($input['enabled']) ? 1 : 0;
        if (array_key_exists('skip_enabled', $input)) $input['skip_enabled'] = !empty($input['skip_enabled']) ? 1 : 0;
        if (array_key_exists('closable', $input)) $input['closable'] = !empty($input['closable']) ? 1 : 0;
        foreach (array('web', 'mobile', 'tv') as $terminal) {
            if (isset($input['terminals'][$terminal])) $input['terminals'][$terminal] = !empty($input['terminals'][$terminal]) ? 1 : 0;
        }
        $ad = ads_normalize_ad($input, $current);
        if ($input['id'] === '') continue;
        $ad['id'] = $input['id'];
        if (isset($indexById[$ad['id']])) {
            $normalized[$indexById[$ad['id']]] = $ad;
        } else {
            $indexById[$ad['id']] = count($normalized);
            $normalized[] = $ad;
        }
    }
    $adsConfig['ads'] = $normalized;
    if (!ads_save_config($adsConfig)) {
        ShowMsg('广告配置保存失败，请检查 data/admin 目录写入权限', '-1');
    }
    ShowMsg('海洋·广告配置已保存', 'admin_player.php?tab=ads');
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
	if ($_SERVER['REQUEST_METHOD'] !== 'POST') { ShowMsg('请通过后台表单提交播放器设置', '-1'); exit; }
	$forcejx = (string)($forcejx ?? 'dm');
	if (in_array($forcejx, array('ck', 'dp'), true)) { $forcejx = 'dm'; $_POST['forcejx'] = 'dm'; }
	if (!in_array($forcejx, array('no', 'jiexi', 'dm', 'art'), true)) { $forcejx = 'no'; }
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
	$player=preg_replace("/jxAapi=(.*?)\";/is","jxAapi=\"".$jxAapi."\";",$player);
	$player=preg_replace("/jxBapi=(.*?)\";/is","jxBapi=\"".$jxBapi."\";",$player);
	$player=preg_replace("/jxCapi=(.*?)\";/is","jxCapi=\"".$jxCapi."\";",$player);
	$player=preg_replace("/jxDapi=(.*?)\";/is","jxDapi=\"".$jxDapi."\";",$player);
	$player=preg_replace("/jxEapi=(.*?)\";/is","jxEapi=\"".$jxEapi."\";",$player);
	$player=preg_replace("/forcejx=(.*?)\";/is","forcejx=\"".$forcejx."\";",$player);
	$player=preg_replace("/unforcejx=(.*?)\";/is","unforcejx=\"".$unforcejx."\";",$player);
	$fp = fopen($m_file,'w');
	flock($fp,3);
	fwrite($fp,$player);
	fclose($fp);
	ShowMsg("基础设置已保存!","admin_player.php?tab=player");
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
	if ($_SERVER['REQUEST_METHOD'] !== 'POST') { ShowMsg('请通过后台表单操作播放来源', '-1'); exit; }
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
			$oldPostfix = isset($player['postfix']) ? (string)$player['postfix'] : '';
			$player['sort']=intval($sort);
			$player['postfix']=$postfix;
			$player->intro=gb2utf8(stripslashes($info));
			$found=true;
			if ($oldPostfix !== $postfix && function_exists('meili_enqueue_all_videos')) {
				meili_enqueue_all_videos();
			}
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
	if ($_SERVER['REQUEST_METHOD'] !== 'POST') { ShowMsg('请通过后台表单删除播放来源', '-1'); exit; }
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
	
	$jxAapi=getrulevalue($player,"jxAapi=\"","\";");
	$jxBapi=getrulevalue($player,"jxBapi=\"","\";");
	$jxCapi=getrulevalue($player,"jxCapi=\"","\";");
	$jxDapi=getrulevalue($player,"jxDapi=\"","\";");
	$jxEapi=getrulevalue($player,"jxEapi=\"","\";");
	
	$forcejx=getrulevalue($player,"forcejx=\"","\";");
	$unforcejx=getrulevalue($player,"unforcejx=\"","\";");
	if (in_array($forcejx, array('ck', 'dp'), true)) {
		$forcejx = 'dm';
		$player = preg_replace('/forcejx="(ck|dp)";/', 'forcejx="dm";', $player);
		@file_put_contents($m_file, $player, LOCK_EX);
	}
	if (!in_array($forcejx, array('no', 'jiexi', 'dm', 'art'), true)) {
		$forcejx = 'no';
	}
	$playerAdsConfig = ads_load_config(true);
	$playerBadgeConfig = badge_load_config(true);
	$playerParseConfig = parse_load_config(true);
	$activeTab = preg_replace('/[^a-z]/', '', (string)($_GET['tab'] ?? 'player')) ?: 'player';
	if (!in_array($activeTab, array('ads', 'badge', 'parse'), true)) $activeTab = 'player';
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
<?php 
header('Content-Type:text/html;charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
if(function_exists("opcache_reset")){opcache_reset();} 
require_once(dirname(__FILE__)."/config.php");
CheckPurview();

if(empty($dopost))
{
	$dopost = "";
}
$configfile = sea_DATA.'/config.cache.inc.php';
$publishareatxt=sea_DATA."/admin/publisharea.txt";
$publishyeartxt=sea_DATA."/admin/publishyear.txt";
$publishyuyantxt=sea_DATA."/admin/publishyuyan.txt";
$iplisttxt=sea_DATA."/admin/iplist.txt";
$vertxt=sea_DATA."/admin/verlist.txt";
$m_file = sea_ROOT."/js/play.js";
$jump_file = sea_ROOT."/js/seajump.js";

//保存配置的改动
if($dopost=="save")
{
	admin_csrf_check();
	//合并旧配置：以现有配置为基础，POST仅覆盖提供的键，防止部分提交清空配置
	$cfgMerged = array();
	if(file_exists($configfile))
	{
		$loadCfg = function($f){ include $f; return get_defined_vars(); };
		$cfgMerged = $loadCfg($configfile);
		unset($cfgMerged['f']);
	}
	foreach($_POST as $k=>$v)
	{
		if(strpos($k,'edit___')!==0) continue;
		$name = substr($k,7);
		//配置键名白名单，禁止写入任意PHP变量
		if(!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/',$name))
		{
			ShowMsg("存在非法的配置项名称，已拒绝保存！","-1");
			exit();
		}
		if(is_array($v)) $v = implode(',',$v);
		$cfgMerged[$name] = stripslashes($v);
	}
	// 缓存过期时间：1-1440 分钟，非法值回退 5 分钟
	if (isset($cfgMerged['cfg_cachetime'])) {
		$cacheMinutes = intval($cfgMerged['cfg_cachetime']);
		if ($cacheMinutes < 1 || $cacheMinutes > 1440) {
			$cacheMinutes = 5;
		}
		$cfgMerged['cfg_cachetime'] = strval($cacheMinutes);
	}
	// 缓存标识：只允许字母、数字、下划线、点、短横线，空值回退 seacms
	if (isset($cfgMerged['cfg_cachemark'])) {
		$cacheMark = preg_replace('/[^a-zA-Z0-9_.\-]/', '', (string)$cfgMerged['cfg_cachemark']);
		if ($cacheMark === '') {
			$cacheMark = 'seacms';
		}
		$cfgMerged['cfg_cachemark'] = $cacheMark;
	}
	// 可信代理列表：支持 IPv4、IPv6 及 CIDR（每行或逗号分隔），丢弃非法项并规范化
	if (isset($_POST['edit___cfg_trusted_proxies'])) {
		$proxyRaw = isset($cfgMerged['cfg_trusted_proxies']) ? (string)$cfgMerged['cfg_trusted_proxies'] : '';
		$proxyRules = function_exists('sea_ip_normalize_rule_list') ? sea_ip_normalize_rule_list($proxyRaw, 200) : array();
		$cfgMerged['cfg_trusted_proxies'] = implode(',', $proxyRules);
	}
	//备用线路设置：规范化开关与线路列表（仅在提交了对应字段时处理，兼容部分提交）
	if(isset($_POST['edit___cfg_backup_line_enable']))
	{
		$cfgMerged['cfg_backup_line_enable'] = (isset($cfgMerged['cfg_backup_line_enable']) && $cfgMerged['cfg_backup_line_enable']=='1') ? '1' : '0';
	}
	if(isset($_POST['edit___cfg_backup_line_interval']))
	{
		$backupInterval = isset($cfgMerged['cfg_backup_line_interval']) ? intval($cfgMerged['cfg_backup_line_interval']) : 24;
		if($backupInterval < 0) $backupInterval = 0;
		if($backupInterval > 8760) $backupInterval = 8760;
		$cfgMerged['cfg_backup_line_interval'] = strval($backupInterval);
	}
	if(isset($_POST['edit___cfg_backup_line_title']))
	{
		$backupTitle = isset($cfgMerged['cfg_backup_line_title']) ? trim($cfgMerged['cfg_backup_line_title']) : '';
		if($backupTitle==='') $backupTitle = '备用线路';
		$cfgMerged['cfg_backup_line_title'] = cn_substr($backupTitle,50);
	}
	if(isset($_POST['edit___cfg_backup_line_list']))
	{
		$backupLineRaw = isset($cfgMerged['cfg_backup_line_list']) ? str_replace('，',',',$cfgMerged['cfg_backup_line_list']) : '';
		$backupLineArr = array();
		foreach(preg_split("/\r\n|\r|\n/",$backupLineRaw) as $backupLine)
		{
			$backupLine = trim($backupLine);
			if($backupLine==='') continue;
			$backupSep = strpos($backupLine,',');
			if($backupSep===false) continue;
			$backupName = trim(substr($backupLine,0,$backupSep));
			$backupUrl = trim(substr($backupLine,$backupSep+1));
			if($backupUrl==='' || !preg_match('#^https?://[^\s]+$#i',$backupUrl)) continue;
			if($backupName==='') $backupName = $backupUrl;
			$backupName = cn_substr($backupName,50);
			$backupUrl = cn_substr($backupUrl,500);
			$backupLineArr[] = $backupName.','.$backupUrl;
			if(count($backupLineArr)>=50) break;
		}
		$cfgMerged['cfg_backup_line_list'] = implode("\r\n",$backupLineArr);
	}
	// 会员互动：弹幕三态、发送间隔、审核与统一举报隐藏阈值
	if (isset($_POST['edit___cfg_dm_switch'])) {
		$dmSwitch = (string)$_POST['edit___cfg_dm_switch'];
		$cfgMerged['cfg_dm_switch'] = in_array($dmSwitch, array('0','1','2'), true) ? $dmSwitch : '0';
	}
	if (isset($_POST['edit___cfg_dm_times'])) {
		$cfgMerged['cfg_dm_times'] = strval(max(0, min(3600, intval($_POST['edit___cfg_dm_times']))));
	}
	if (isset($_POST['edit___cfg_dm_publish_hidden'])) {
		$cfgMerged['cfg_dm_publish_hidden'] = intval($_POST['edit___cfg_dm_publish_hidden']) === 1 ? '1' : '0';
	}
	if (isset($_POST['edit___cfg_comment_publish_hidden'])) {
		$cfgMerged['cfg_comment_publish_hidden'] = intval($_POST['edit___cfg_comment_publish_hidden']) === 1 ? '1' : '0';
	}
	if (isset($_POST['edit___cfg_report_hide'])) {
		$cfgMerged['cfg_report_hide'] = strval(max(0, min(10000, intval($_POST['edit___cfg_report_hide']))));
	}
	//拦截检测：规范化开关、提示方式、间隔与延迟（仅在提交了对应字段时处理，兼容部分提交）
	if(isset($_POST['edit___cfg_adblock_enable']))
	{
		$cfgMerged['cfg_adblock_enable'] = (isset($cfgMerged['cfg_adblock_enable']) && $cfgMerged['cfg_adblock_enable']=='1') ? '1' : '0';
	}
	//提示方式支持多选，允许同时展示顶部横幅、底部横幅与中间弹窗
	if(isset($_POST['adblock_mode_present']))
	{
		$adblockModeArr = array();
		$adblockModeRaw = isset($_POST['edit___cfg_adblock_mode']) ? (array)$_POST['edit___cfg_adblock_mode'] : array();
		foreach($adblockModeRaw as $adblockModeItem)
		{
			$adblockModeItem = trim($adblockModeItem);
			if($adblockModeItem==='banner') $adblockModeItem = 'top';
			if(in_array($adblockModeItem,array('top','bottom','modal'),true) && !in_array($adblockModeItem,$adblockModeArr,true)) $adblockModeArr[] = $adblockModeItem;
		}
		if(empty($adblockModeArr)) $adblockModeArr[] = 'top';
		$cfgMerged['cfg_adblock_mode'] = implode(',',$adblockModeArr);
	}
	if(isset($_POST['edit___cfg_adblock_title']))
	{
		$adblockTitle = isset($cfgMerged['cfg_adblock_title']) ? trim($cfgMerged['cfg_adblock_title']) : '';
		if($adblockTitle==='') $adblockTitle = '检测到广告拦截插件';
		$cfgMerged['cfg_adblock_title'] = cn_substr($adblockTitle,50);
	}
	if(isset($_POST['edit___cfg_adblock_notice']))
	{
		$adblockNotice = isset($cfgMerged['cfg_adblock_notice']) ? trim($cfgMerged['cfg_adblock_notice']) : '';
		if($adblockNotice==='') $adblockNotice = '本站依赖广告维持运营，请关闭广告拦截插件后刷新页面。';
		$cfgMerged['cfg_adblock_notice'] = cn_substr($adblockNotice,500);
	}
	if(isset($_POST['edit___cfg_adblock_button']))
	{
		$adblockButton = isset($cfgMerged['cfg_adblock_button']) ? trim($cfgMerged['cfg_adblock_button']) : '';
		if($adblockButton==='') $adblockButton = '我已关闭';
		$cfgMerged['cfg_adblock_button'] = cn_substr($adblockButton,20);
	}
	if(isset($_POST['edit___cfg_adblock_link']))
	{
		$adblockLink = isset($cfgMerged['cfg_adblock_link']) ? trim($cfgMerged['cfg_adblock_link']) : '';
		if($adblockLink!=='' && !preg_match('#^https?://[^\s]+$#i',$adblockLink)) $adblockLink = '';
		$cfgMerged['cfg_adblock_link'] = cn_substr($adblockLink,500);
	}
	if(isset($_POST['edit___cfg_adblock_interval']))
	{
		$adblockInterval = isset($cfgMerged['cfg_adblock_interval']) ? intval($cfgMerged['cfg_adblock_interval']) : 24;
		if($adblockInterval < 0) $adblockInterval = 0;
		if($adblockInterval > 8760) $adblockInterval = 8760;
		$cfgMerged['cfg_adblock_interval'] = strval($adblockInterval);
	}
	if(isset($_POST['edit___cfg_adblock_delay']))
	{
		$adblockDelay = isset($cfgMerged['cfg_adblock_delay']) ? intval($cfgMerged['cfg_adblock_delay']) : 1500;
		if($adblockDelay < 500) $adblockDelay = 500;
		if($adblockDelay > 10000) $adblockDelay = 10000;
		$cfgMerged['cfg_adblock_delay'] = strval($adblockDelay);
	}
	foreach($cfgMerged as $k=>$v)
	{
		${'edit___'.$k} = $v;
	}
	//目录名白名单校验，防止moveFolder路径穿越
	$dirKeys = array('cfg_channel_name','cfg_content_name','cfg_play_name','cfg_album_name','cfg_filesuffix','cfg_news_name','cfg_newspart_name','cfg_article_name','cfg_channel_name2','cfg_content_name2','cfg_play_name2');
	foreach($dirKeys as $dk)
	{
		if(isset($cfgMerged[$dk]) && !m_ereg("^[0-9a-zA-Z_\-]+$",$cfgMerged[$dk]))
		{
			ShowMsg("目录名含有非法字符，只允许字母、数字、下划线和横线！","-1");
			exit();
		}
	}
	if(!m_ereg("^[0-9a-zA-Z_\-]+$",$edit___cfg_df_style) || !m_ereg("^[0-9a-zA-Z_\-]+$",$edit___cfg_df_html) || !m_ereg("^[0-9a-zA-Z_\-]+$",$edit___cfg_ads_dir) || !m_ereg("^[0-9a-zA-Z_\-]+$",$edit___cfg_upload_dir) || !m_ereg("^[0-9a-zA-Z_\-]+$",$edit___cfg_backup_dir) || (isset($edit___cfg_member_style) && $edit___cfg_member_style!='' && !m_ereg("^[0-9a-zA-Z_\-]+$",$edit___cfg_member_style))){
		ShowMsg("请检查模板与路径设置里的文件夹路径设置是否含有非法字符！","-1");
		exit;
	}
	if ($edit___cfg_runmode=='2'&&$edit___cfg_automake=='1')
	{
		$content=loadFile(sea_DATA."/admin/RewriteRule.config");
		$content = str_replace("{cmspath}",$edit___cfg_cmspath,$content);
		$content = str_replace("{channelDirName3}",$edit___cfg_channel_name3,$content);
		$content = str_replace("{channelpagename3}",$edit___cfg_channelpage_name3,$content);
		$content = str_replace("{contentdirname3}",$edit___cfg_content_name3,$content);
		$content = str_replace("{contentpagename3}",$edit___cfg_contentpage_name3,$content);
		$content = str_replace("{playdirname3}",$edit___cfg_play_name3,$content);
		$content = str_replace("{channelDirName}",$edit___cfg_channel_name,$content);
		$content = str_replace("{contentDirName}",$edit___cfg_content_name,$content);
		$content = str_replace("{playDirName}",$edit___cfg_play_name,$content);
		$content = str_replace("{topicDirName}",$edit___cfg_album_name,$content);
		$content = str_replace("{topicListName}",$edit___cfg_filesuffix,$content);
		$content = str_replace("{fileSuffix}",$edit___cfg_filesuffix2,$content);
		$content = str_replace("{fileSuffix3}",$edit___cfg_filesuffix3,$content);
		$content = str_replace("{newsName}",$edit___cfg_news_name,$content);
		$content = str_replace("{newsName3}",$edit___cfg_news_name3,$content);
		$content = str_replace("{newspartName}",$edit___cfg_newspart_name,$content);
		$content = str_replace("{newspartName3}",$edit___cfg_newspart_name3,$content);
		$content = str_replace("{articleName}",$edit___cfg_article_name,$content);
		$content = str_replace("{articleName3}",$edit___cfg_article_name3,$content);
		$content = str_replace("{newspartpageName3}",$edit___cfg_newspartpage_name3,$content);
		$content = str_replace("{articlepageName3}",$edit___cfg_articlepage_name3,$content);
		createTextFile($content,sea_ROOT."/httpd.ini");
		$content=loadFile(sea_DATA."/admin/ApacheRule.config");
		$content = str_replace("{cmspath}",$edit___cfg_cmspath,$content);
		$content = str_replace("{channelDirName3}",$edit___cfg_channel_name3,$content);
		$content = str_replace("{channelpagename3}",$edit___cfg_channelpage_name3,$content);
		$content = str_replace("{contentdirname3}",$edit___cfg_content_name3,$content);
		$content = str_replace("{contentpagename3}",$edit___cfg_contentpage_name3,$content);
		$content = str_replace("{playdirname3}",$edit___cfg_play_name3,$content);
		$content = str_replace("{channelDirName}",$edit___cfg_channel_name,$content);
		$content = str_replace("{contentDirName}",$edit___cfg_content_name,$content);
		$content = str_replace("{playDirName}",$edit___cfg_play_name,$content);
		$content = str_replace("{topicDirName}",$edit___cfg_album_name,$content);
		$content = str_replace("{topicListName}",$edit___cfg_filesuffix,$content);
		$content = str_replace("{fileSuffix}",$edit___cfg_filesuffix2,$content);
		$content = str_replace("{fileSuffix3}",$edit___cfg_filesuffix3,$content);
		$content = str_replace("{newsName}",$edit___cfg_news_name,$content);
		$content = str_replace("{newsName3}",$edit___cfg_news_name3,$content);
		$content = str_replace("{newspartName}",$edit___cfg_newspart_name,$content);
		$content = str_replace("{newspartName3}",$edit___cfg_newspart_name3,$content);
		$content = str_replace("{articleName}",$edit___cfg_article_name,$content);
		$content = str_replace("{articleName3}",$edit___cfg_article_name3,$content);
		$content = str_replace("{newspartpageName3}",$edit___cfg_newspartpage_name3,$content);
		$content = str_replace("{articlepageName3}",$edit___cfg_articlepage_name3,$content);
		createTextFile($content,sea_ROOT."/.htaccess");
	}
	$configstr = '';
	foreach($cfgMerged as $k=>$v)
	{
		if(is_array($v)) $v = implode(',',$v);
		$v = cn_substr(str_replace("'","\'",str_replace("\\","\\\\",$v)),99999);
		$configstr .="\${$k} = '$v';\r\n";
	}
	if(!is_writeable($configfile))
	{
		echo "配置文件'{$configfile}'不支持写入，无法修改系统配置参数！";
		exit();
	}

	$moveType=$edit___cfg_runmode;
	$moveType2=$edit___cfg_makemode;
	switch ($moveType) {
		case "1":
			$dir_channel=$edit___cfg_channel_name; if(empty($dir_channel)) exit("栏目页目录名不能为空");
			$dir_content=$edit___cfg_content_name; if(empty($dir_content)) exit("内容页目录名不能为空");
			$dir_play=$edit___cfg_play_name; if(empty($dir_play)) exit("播放页目录名不能为空");
			$dir_topic=$edit___cfg_album_name; if(empty($dir_topic)) exit("专题主目录名不能为空");
			$dir_topicpage=$edit___cfg_filesuffix;if(empty($dir_topicpage)) exit("专题页目录名不能为空");
			$dir_news=$edit___cfg_news_name;if(empty($dir_news)) exit("新闻主目录名不能为空");
			$dir_newspage=$edit___cfg_newspart_name;if(empty($dir_newspage)) exit("栏目页目录名不能为空");
			$dir_article=$edit___cfg_article_name;if(empty($dir_article)) exit("文章页目录名不能为空");
			if (isEqualOther($dir_channel."||".$dir_content."||".$dir_play."||".$dir_topic."||".$dir_topicpage."||".$dir_news."||".$dir_newspage."||".$dir_article)) exit("目录名不能存在雷同");
			moveFolder($cfg_channel_name,$dir_channel);
			moveFolder($cfg_content_name,$dir_content);
			moveFolder($cfg_play_name,$dir_play);
			moveFolder($cfg_album_name,$dir_topic);
			moveFolder($cfg_filesuffix, $dir_topicpage);			
			moveFolder($cfg_news_name, $dir_news);
			moveFolder($cfg_newspart_name, $dir_newspage);
			moveFolder($cfg_article_name, $dir_article);
		break;
		case "0":
			if($moveType2=="dir2"){
				$dir_channel=$edit___cfg_channel_name2; if(empty($dir_channel)) exit("栏目页目录名不能为空");
				$dir_content=$edit___cfg_content_name2; if(empty($dir_content)) exit("内容页目录名不能为空");
				$dir_play=$edit___cfg_play_name2; if(empty($dir_play)) exit("播放页目录名不能为空");
				$dir_topic=$edit___cfg_album_name; if(empty($dir_topic)) exit("专题目录名不能为空");
				$dir_topicpage=$edit___cfg_filesuffix;if(empty($dir_topicpage)) exit("专题页目录名不能为空");
				$dir_news=$edit___cfg_news_name;if(empty($dir_news)) exit("新闻主目录名不能为空");
				$dir_newspage=$edit___cfg_newspart_name;if(empty($dir_newspage)) exit("栏目页目录名不能为空");
				$dir_article=$edit___cfg_article_name;if(empty($dir_article)) exit("文章页目录名不能为空");
				if (isEqualOther($dir_channel."||".$dir_content."||".$dir_play."||".$dir_topic."||".$dir_topicpage."||".$dir_news."||".$dir_newspage."||".$dir_article)) exit("目录名不能存在雷同");
			}
		break;
	}
	if(empty($edit___cfg_df_html)) exit("模板文件所在文件夹不能为空");
	if(empty($edit___cfg_upload_dir)) exit("图片文件夹不能为空");
	if(empty($edit___cfg_ads_dir)) exit("JS广告文件夹不能为空");
	moveFolder('templets/'.$cfg_df_style.'/'.$cfg_df_html,'templets/'.$cfg_df_style.'/'.$edit___cfg_df_html);
	moveFolder($cfg_upload_dir,$edit___cfg_upload_dir);
	moveFolder('js/'.$cfg_ads_dir,'js/'.$edit___cfg_ads_dir);

	$fp = fopen($configfile,'w');
	flock($fp,3);
	fwrite($fp,"<"."?php\r\n");
	fwrite($fp,$configstr);
	fwrite($fp,"?".">");
	fclose($fp);
	clearstatcache(true, $configfile);
	if(function_exists('opcache_invalidate')){@opcache_invalidate($configfile, true);}
	$fpp = fopen($m_file,'r');
	$player = fread($fpp,filesize($m_file));
	fclose($fpp);
	$player=preg_replace("/alertwinw='(\d+)';/is","alertwinw='".intval($edit___cfg_alertwinw)."';",$player);
	$player=preg_replace("/alertwinh='(\d+)';/is","alertwinh='".intval($edit___cfg_alertwinh)."';",$player);
	$player=preg_replace("/alertwin='(\d+)';/is","alertwin='".intval($edit___cfg_isalertwin)."';",$player);
	$fpp = fopen($m_file,'w');
	flock($fpp,3);
	fwrite($fpp,$player);
	fclose($fpp);
	//仅在POST提供对应字段时写入，防止部分提交清空数据文件
	if(isset($_POST['iplist']))
	{
		$fp = @fopen($iplisttxt,'w');
		flock($fp,3);
		fwrite($fp,$iplist);
		fclose($fp);
	}
	if(isset($_POST['publisharea']))
	{
		$areaarr = preg_split("/\r\n|\r|\n|\|/", (string)$publisharea);
		$fp = @fopen($publishareatxt,'w');
		@flock($fp,3);
		foreach($areaarr as $areaItem)
		{
			$areaItem = trim($areaItem);
			if($areaItem==='') continue;
			@fwrite($fp,$areaItem."\r\n");
		}
		@fclose($fp);
	}
	if(isset($_POST['publishyear']))
	{
		$yeararr = preg_split("/\r\n|\r|\n|\|/", (string)$publishyear);
		$fp = @fopen($publishyeartxt,'w');
		@flock($fp,3);
		foreach($yeararr as $yearItem)
		{
			$yearItem = trim($yearItem);
			if($yearItem==='') continue;
			@fwrite($fp,$yearItem."\r\n");
		}
		@fclose($fp);
	}
	if(isset($_POST['publishyuyan']))
	{
		$yuyanarr = preg_split("/\r\n|\r|\n|\|/", (string)$publishyuyan);
		$fp = @fopen($publishyuyantxt,'w');
		@flock($fp,3);
		foreach($yuyanarr as $yuyanItem)
		{
			$yuyanItem = trim($yuyanItem);
			if($yuyanItem==='') continue;
			@fwrite($fp,$yuyanItem."\r\n");
		}
		@fclose($fp);
	}
	if(isset($_POST['ver']))
	{
		$verarr = preg_split("/\r\n|\r|\n|\|/", (string)$ver);
		$fp = @fopen($vertxt,'w');
		@flock($fp,3);
		foreach($verarr as $verItem)
		{
			$verItem = trim($verItem);
			if($verItem==='') continue;
			@fwrite($fp,$verItem."\r\n");
		}
		@fclose($fp);
	}

	$fp = fopen($jump_file,'r');
	$player = fread($fp,filesize($jump_file));
	fclose($fp);
	//JS单引号字符串转义，防止配置值注入脚本
	$jsEscape = function($s){
		$s = str_replace("\\","\\\\",$s);
		$s = str_replace("'","\\'",$s);
		$s = str_replace("\r","\\r",$s);
		$s = str_replace("\n","\\n",$s);
		$s = str_replace("</","<\\/",$s);
		return $s;
	};
	//整行锚定+识别转义引号的完整字符串字面量，避免匹配到mhost内部或残留可执行片段
	$jsReplace = function($content,$name,$value) use ($jsEscape){
		$pattern = '/^var\s+'.$name.'\s*=\s*\'(?:[^\'\\\\]|\\\\.)*\'\s*;/m';
		return preg_replace_callback($pattern,function($m) use ($jsEscape,$name,$value){ return "var ".$name."='".$jsEscape($value)."';"; },$content);
	};
	$player=$jsReplace($player,'mskin',$edit___cfg_mskin);
	$player=$jsReplace($player,'host',$edit___cfg_basehost);
	$player=$jsReplace($player,'mhost',$edit___cfg_mhost);
	$fp = fopen($jump_file,'w');
	flock($fp,3);
	fwrite($fp,$player);
	fclose($fp);
	
	ShowMsg("成功更改站点配置！","admin_config.php");
	exit();
}

include(sea_ADMIN.'/templets/admin_config.htm');
exit();

function isEqualOther($str)
{
	$strArray=explode("||",$str);
	$isEqualOther=false;
	foreach($strArray as $v)
	{
		$temarray=explode("|".$v."|","|".$str."|");
		if (count($temarray)>2){
			$isEqualOther=true;
			return $isEqualOther;
		}
	}
	return $isEqualOther;
}
?>
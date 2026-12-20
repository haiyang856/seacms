<?php
error_reporting(1);
// 基础安全响应头（统一在入口输出，防止各页面遗漏）
if (PHP_SAPI !== 'cli' && !headers_sent()) {
	header('X-Content-Type-Options: nosniff');
	header('Referrer-Policy: strict-origin-when-cross-origin');
	header('X-Frame-Options: SAMEORIGIN');
	header("Content-Security-Policy: default-src 'self' 'unsafe-inline' 'unsafe-eval' data: blob: http: https:; img-src 'self' data: blob: http: https:; media-src 'self' data: blob: http: https:; frame-src 'self' http: https:;");
}
require_once('webscan.php');
if (!defined('sea_INC')) {
	define('sea_INC', preg_replace("|[/\\\]{1,}|",'/',dirname(__FILE__) ) );
}
if (!defined('sea_ROOT')) {
	define('sea_ROOT', preg_replace("|[/\\\]{1,}|",'/',substr(sea_INC,0,-8) ) );
}
if (!defined('sea_DATA')) {
	define('sea_DATA', sea_ROOT.'/data');
}
require_once(sea_INC."/filter.inc.php");
$starttime = microtime();
require_once(sea_INC.'/common.func.php');
// 三级分销：记录推广链接邀请码（30 天，以最后一次有效点击为准）
if (!empty($_GET['ref']) && is_string($_GET['ref'])) {
    $__seaRef = preg_replace('/[^A-Za-z0-9]/', '', $_GET['ref']);
    if ($__seaRef !== '' && strlen($__seaRef) <= 16 && (!isset($_COOKIE['sea_dist_ref']) || $_COOKIE['sea_dist_ref'] !== $__seaRef)) {
        setcookie('sea_dist_ref', $__seaRef, time() + 2592000, '/');
        $_COOKIE['sea_dist_ref'] = $__seaRef;
    }
}
//检查和注册外部提交的变量
$jpurl='//'.$_SERVER['SERVER_NAME'];
foreach($_REQUEST as $_k=>$_v)
{
	if( strlen($_k)>0 && m_eregi('^(cfg_|GLOBALS|_GET|_POST|_COOKIE|_REQUEST|_SERVER|_FILES|_SESSION)',$_k))
	{
		Header("Location:$jpurl");
		exit('err1');
	}
}

foreach($_GET as $_k=>$_v)
{
	if( strlen($_k)>0 && m_eregi('^(cfg_|GLOBALS|_GET|_POST|_COOKIE|_REQUEST|_SERVER|_FILES|_SESSION)',$_k))
	{
		Header("Location:$jpurl");
		exit('err2');
	}
}

foreach($_POST as $_k=>$_v)
{
	if( strlen($_k)>0 && m_eregi('^(cfg_|GLOBALS|_GET|_POST|_COOKIE|_REQUEST|_SERVER|_FILES|_SESSION)',$_k))
	{
		Header("Location:$jpurl");
		exit('err3');
	}
}

foreach($_COOKIE as $_k=>$_v)
{
	if( strlen($_k)>0 && m_eregi('^(cfg_|GLOBALS|_GET|_POST|_COOKIE|_REQUEST|_SERVER|_FILES|_SESSION)',$_k))
	{
		Header("Location:$jpurl");
		exit('err4');
	}
}

foreach($_FILES as $_k=>$_v)
{
	if( strlen($_k)>0 && m_eregi('^(cfg_|GLOBALS|_GET|_POST|_COOKIE|_REQUEST|_SERVER|_FILES|_SESSION)',$_k))
	{
		Header("Location:$jpurl");
		exit('err5');
	}
}

foreach($_SERVER as $_k=>$_v)
{
	if( strlen($_k)>0 && m_eregi('^(cfg_|GLOBALS|_GET|_POST|_COOKIE|_REQUEST|_SERVER|_FILES|_SESSION)',$_k))
	{
		Header("Location:$jpurl");
		exit('err6');
	}
}

foreach($_SESSION ?? [] as $_k=>$_v)
{
	if( strlen($_k)>0 && m_eregi('^(cfg_|GLOBALS|_GET|_POST|_COOKIE|_REQUEST|_SERVER|_FILES|_SESSION)',$_k))
	{
		Header("Location:$jpurl");
		exit('err7');
	}
}

function isMobile()
{
    // 如果有HTTP_X_WAP_PROFILE则一定是移动设备
    if (isset ($_SERVER['HTTP_X_WAP_PROFILE']))
    {
        return true;
    }
    // 如果via信息含有wap则一定是移动设备
    if (isset ($_SERVER['HTTP_VIA']))
    {
        // 找不到为flase,否则为true
        return stristr($_SERVER['HTTP_VIA'], "wap") ? true : false;
    }
    // 脑残法，判断手机发送的客户端标志,兼容性有待提高
    if (isset ($_SERVER['HTTP_USER_AGENT']))
    {
        $clientkeywords = array ('nokia',
            'sony',
            'ericsson',
            'mot',
            'samsung',
            'htc',
            'sgh',
            'lg',
            'sharp',
            'sie-',
            'philips',
            'panasonic',
            'alcatel',
            'lenovo',
            'iphone',
            'ipod',
            'blackberry',
            'meizu',
            'android',
            'netfront',
            'symbian',
            'ucweb',
            'windowsce',
            'palm',
            'operamini',
            'operamobi',
            'openwave',
            'nexusone',
            'cldc',
            'midp',
            'wap',
            'mobile'
            );
        // 从HTTP_USER_AGENT中查找手机浏览器的关键字
        if (preg_match("/(" . implode('|', $clientkeywords) . ")/i", strtolower($_SERVER['HTTP_USER_AGENT'])))
        {
            return true;
        }
    }
    // 协议法，因为有可能不准确，放到最后判断
    if (isset ($_SERVER['HTTP_ACCEPT']))
    {
        // 如果只支持wml并且不支持html那一定是移动设备
        // 如果支持wml和html但是wml在html之前则是移动设备
        if ((strpos($_SERVER['HTTP_ACCEPT'], 'vnd.wap.wml') !== false) && (strpos($_SERVER['HTTP_ACCEPT'], 'text/html') === false || (strpos($_SERVER['HTTP_ACCEPT'], 'vnd.wap.wml') < strpos($_SERVER['HTTP_ACCEPT'], 'text/html'))))
        {
            return true;
        }
    }
    return false;
}

$isMobile=isMobile();
if($isMobile){$GLOBALS['isMobile']=1;}else{$GLOBALS['isMobile']=0;}

function _RunMagicQuotes(&$svar)
{
	// PHP 8 已移除 magic_quotes,统一做转义以保持原有数据流行为
	if (is_array($svar)) {
		foreach ($svar as $_k => $_v) {
			$svar[$_k] = _RunMagicQuotes($_v);
		}
	} else {
		$svar = addslashes($svar);
	}
	return $svar;
}

 //系统相关变量检测
if(!isset($needFilter))
{
	$needFilter = false;
}
$registerGlobals = @ini_get("register_globals");
$isUrlOpen = @ini_get("allow_url_fopen");
$isSafeMode = @ini_get("safe_mode");
if( m_eregi('windows', @getenv('OS')) )
{
	$isSafeMode = false;
}

//Session统一运行时（私有目录、独立 Cookie 命名空间与节流清理）
require_once(sea_INC.'/session_runtime.php');
$timestamp = time();

//数据库配置文件
require_once(sea_DATA.'/common.inc.php');

//系统配置参数
//require_once(sea_DATA."/config.cache.inc.php");

//时区设置
	$time51 = $cfg_cli_time * -1;
	@date_default_timezone_set('Etc/GMT'.$time51);

$cfg_isUrlOpen = @ini_get("allow_url_fopen");

//站点根目录
//$cfg_basedir = m_eregi_replace($cfg_cmspath.'include$','',sea_INC);
$cfg_basedir = m_eregi_replace('include$','',sea_INC);

//模板的存放目录
$cfg_templets_dir = 'templets';

$cfg_phpurl = '/'.$cfg_cmspath;

//附件目录
$cfg_medias_dir = '/'.$cfg_cmspath.$cfg_upload_dir;

//上传的普通图片的路径,建议按默认
$cfg_image_dir = $cfg_medias_dir.'/allimg';

//上传的缩略图
$ddcfg_image_dir = $cfg_medias_dir.'/litimg';

//系统摘要信息，****请不要删除本项**** 否则系统无法正确接收系统漏洞或升级信息
$verLockFile = sea_ROOT.'/data/admin/ver.json';
$verLocal = '';
$verTime = $timestamp;
if(file_exists($verLockFile)){
	$verData = json_decode(file_get_contents($verLockFile),true);
	if(is_array($verData)){
		if(isset($verData['ver'])){
			$verLocal = $verData['ver'];
		}
		if(!empty($verData['time'])){
			$verTime = (int)$verData['time'];
		}
	}
}
$cfg_version =$verLocal;
$cfg_version_time = date('Y-m-d',$verTime);
$cfg_soft_lang = 'utf-8';
$cfg_softname = '海洋影视内容管理系统';
$cfg_soft_enname = 'seaseacms';
$cfg_soft_devteam = '海洋官方团队';

//新建目录的权限，如果你使用别的属性，本程不保证程序能顺利在Linux或Unix系统运行
$cfg_dir_purview = 0755;

/*if($cfg_sendmail_bysmtp=='Y' && !empty($cfg_smtp_usermail))
{
	$cfg_adminemail = $cfg_smtp_usermail;
}*/

if(!isset($cfg_NotPrintHead)) {
	header("Content-Type: text/html; charset={$cfg_soft_lang}");
}

if($_FILES)
{
	require_once(sea_INC.'/uploadsafe.inc.php');
}

//引入数据库类
require_once(sea_INC.'/sql.class.php');
require_once(sea_INC.'/db_transaction.php');
require_once(sea_INC.'/updatesql.class.php');

// 前台会员长期登录：数据库就绪后恢复 Session，避免 Session 回收导致意外退出。
// 后台请求不在这里延长管理员会话，也不使用会员长期凭据。
$__seaAdminScript = str_replace('\\', '/', (string)($_SERVER['SCRIPT_FILENAME'] ?? ''));
$__seaAdminDir = '';
if ($__seaAdminScript !== '' && strpos($__seaAdminScript, rtrim(str_replace('\\', '/', sea_ROOT), '/') . '/') === 0) {
    $__seaRelativeScript = substr($__seaAdminScript, strlen(rtrim(str_replace('\\', '/', sea_ROOT), '/')) + 1);
    $__seaAdminDir = (string)strtok($__seaRelativeScript, '/');
}
$__seaIsAdminRequest = defined('sea_ADMIN')
    || ($__seaAdminDir !== '' && is_file(sea_ROOT . '/' . $__seaAdminDir . '/config.php') && is_file(sea_ROOT . '/' . $__seaAdminDir . '/login.php'))
    || (isset($GLOBALS['admin_path']) && $GLOBALS['admin_path'] !== '' && strpos($__seaAdminScript, '/' . trim((string)$GLOBALS['admin_path'], '/') . '/') !== false);
if (PHP_SAPI !== 'cli' && empty($__seaIsAdminRequest) && stripos((string)($_SERVER['SCRIPT_NAME'] ?? ''), '/include/json.php') === false) {
    set_exception_handler(function ($e) {
        if ($e instanceof SeaSqlSecurityException) {
            if (!headers_sent()) {
                http_response_code(403);
                header('Content-Type: text/plain; charset=utf-8');
                header('X-Content-Type-Options: nosniff');
            }
            echo '请求包含不安全内容，已拒绝。';
            return;
        }
        error_log('[WEB EXCEPTION] type=' . get_class($e) . ' code=' . intval($e->getCode()));
        if (!headers_sent()) http_response_code(500);
        echo '系统繁忙，请稍后再试。';
    });
}
if (!$__seaIsAdminRequest && PHP_SAPI !== 'cli') {
    require_once(sea_INC.'/member_session.php');
    require_once(sea_INC.'/member_auth.php');
    // 匿名无状态浏览不创建 Session 文件；仅带会话/会员凭据 Cookie 或访问会员中心时启动
    $__seaScriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $__seaNeedFrontSession = !empty($_COOKIE[SEA_SESSION_FRONT_NAME])
        || !empty($_COOKIE[SEA_MEMBER_REMEMBER_COOKIE])
        || !empty($_COOKIE[SEA_MEMBER_LOGOUT_PENDING_COOKIE])
        || strpos($__seaScriptName, '/member/') !== false;
    if ($__seaNeedFrontSession) {
        sea_member_session_start();
        sea_member_auth_bootstrap();
    }
}

if (PHP_SAPI !== 'cli' && empty($__seaIsAdminRequest)
    && stripos((string)($_SERVER['SCRIPT_NAME'] ?? ''), '/include/json.php') === false) {
    ob_start(function ($buffer) {
        if (!is_string($buffer) || $buffer === '' || stripos($buffer, '<head') === false) return $buffer;
        if (stripos($buffer, 'sea-csrf-token') !== false) return $buffer;
        return preg_replace('/(<head\b[^>]*>)/i', '$1' . sea_form_csrf_meta(), $buffer, 1);
    });
}

require_once(sea_INC.'/image.class.php');
require_once(sea_INC.'/collection.class.php');
//全局常用函数
require_once(sea_INC.'/link.func.php');
require_once(sea_INC.'/mkhtml.func.php');

//引入语言包
if (!isset($lang) || !is_array($lang)) { $lang = array(); }
require_once(sea_INC.'/lang.php');
//计划任务
include sea_DATA.'/cron.cache.php';
include sea_INC.'/cron.func.php';
if(!defined('SEA_CLI_TASK') && $cronnextrun && $cronnextrun <= $timestamp) {
	if($cron = $dsql->GetOne("SELECT * FROM sea_crons WHERE available>'0' AND nextrun<=$timestamp ORDER BY nextrun")) {
		$cron=is_array($cron)?$cron:array(); $lockfile = sea_DATA.'/runcron_'.$cron['cronid'].'.lock';
		$cron['filename'] = str_replace(array('..', '/', '\\'), '', $cron['filename']);
		$filename=$cron['filename'];
		if(strpos($filename,'$')!==false){$filenameArr=explode("$",$filename);$filename=$filenameArr[0];}
		if(strpos($filename,'#')!==false){$filenameArr=explode("#",$filename);$filename=$filenameArr[0];}
		$cronfile = sea_INC.'/crons/'.$filename;
		if(is_writable($lockfile) && filemtime($lockfile) > $timestamp - 600) {
		} else {
			@touch($lockfile);
		}
		@set_time_limit(1000);
		@ignore_user_abort(TRUE);
		cronnextrun($cron);
		if(!include_once $cronfile) {
		}
		@unlink($lockfile);
	}
	$nextrun = $dsql->GetOne("SELECT nextrun FROM sea_crons WHERE available>'0' ORDER BY nextrun");
	if(!$nextrun === FALSE) {
		updatecronscache();
	}
}
?>
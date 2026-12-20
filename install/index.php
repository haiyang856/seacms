<?php 
@set_time_limit(0);
error_reporting(1);
$verMsg = ' V12.x UTF8';
$s_lang = 'utf-8';
$dfDbname = 'seacms';
$errmsg = '';
$insLockfile = dirname(__FILE__).'/install_lock.txt';

define('sea_INC',dirname(__FILE__).'/../include');
define('sea_DATA',dirname(__FILE__).'/../data');
define('sea_ROOT',preg_replace("|[\\\/]install|",'',dirname(__FILE__)));
header("Content-Type: text/html; charset={$s_lang}");

require_once(sea_ROOT.'/install/install.inc.php');
require_once(sea_INC.'/common.file.func.php');

function install_input($key, $default = '')
{
	$raw = null;
	if (isset($_POST[$key]) && !is_array($_POST[$key])) {
		$raw = $_POST[$key];
	} elseif (isset($_GET[$key]) && !is_array($_GET[$key])) {
		$raw = $_GET[$key];
	}
	if ($raw === null) {
		return $default;
	}
	$val = (string)$raw;
	return RunMagicQuotes($val);
}

$step = install_input('step', '0');
$dbhost = install_input('dbhost', '');
$dbuser = install_input('dbuser', '');
$dbpwd = install_input('dbpwd', '');
$dbname = install_input('dbname', '');
$dbport = install_input('dbport', '3306');
// 表前缀与数据库编码固定，不允许自定义
$dbprefix = 'sea_';
$dblang = 'utf8mb4';
$adminuser = install_input('adminuser', '');
$adminpwd = install_input('adminpwd', '');
$webname = install_input('webname', '');
$baseurl = install_input('baseurl', '');
$cmspath = install_input('cmspath', '');
$inuc = install_input('inuc', '0');

if( file_exists(dirname(__FILE__).'/install_lock.txt') )
{
	exit(" 程序已运行安装，如果你确定要重新安装，请先删除 install/install_lock.txt 文件。");
}

if(empty($step))
{
	$step = 0;
}

$PHP_SELF = (!empty($_SERVER['PHP_SELF'])) ? $_SERVER['PHP_SELF'] : $_SERVER['SCRIPT_NAME'];

// 协议检测:优先依据 HTTPS/REQUEST_SCHEME,兼容反向代理场景
$isHttps = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
    || (isset($_SERVER['REQUEST_SCHEME']) && strtolower($_SERVER['REQUEST_SCHEME']) === 'https')
    || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)
    || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'])[0])) === 'https');
$siteScheme = $isHttps ? 'https' : 'http';
// 主机名:HTTP_HOST 由浏览器请求头提供,FPM 下 SERVER_NAME 可能为空或占位值,故优先 HTTP_HOST
$siteHost = !empty($_SERVER['HTTP_HOST']) ? preg_replace("/[^A-Za-z0-9\.\:\-]/", '', $_SERVER['HTTP_HOST']) : $_SERVER['SERVER_NAME'];
$bbserver = $siteScheme.'://'.$siteHost;
$default_ucapi = $bbserver.'/ucenter';
$default_appurl = $bbserver.substr($PHP_SELF, 0, strpos($PHP_SELF, 'install/') - 1);
if ($baseurl === '') { $baseurl = $bbserver; }
if ($webname === '') { $webname = '影视大全'; }
if ($dbport === '') { $dbport = '3306'; }

if($step==0)
{
	include('./templates/step-0.html');
	exit();
}
 
if($step==1)
{
	include('./templates/step-1.html');
	exit();
}

else if($step==2)
{
	 $nondirect = 0;
	 $phpv = phpversion();
	 $sp_os = PHP_OS;
	 //$sp_gd = gdversion();
	 $sp_server = $_SERVER['SERVER_SOFTWARE'];
	 $sp_host = (empty($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_HOST'] : $_SERVER['REMOTE_ADDR']);
	 $sp_name = $_SERVER['SERVER_NAME'];
	 $sp_max_execution_time = ini_get('max_execution_time');
	 $sp_allow_reference = (ini_get('allow_call_time_pass_reference') ? '<font color=green>[√]On</font>' : '<font color=red>[×]Off</font>');
   $sp_allow_url_fopen = (ini_get('allow_url_fopen') ? '<font color=green>[√]On</font>' : '<font color=red>[×]Off</font>');
   $sp_fsockopen = (function_exists('fsockopen')?'<font color=green>[√]On</font>' : '<font color=red>[×]Off</font>');
   $sp_iconv = (function_exists('iconv')?'<font color=green>[√]On</font>' : '<font color=red>[×]Off</font>');
   $sp_safe_mode = (ini_get('safe_mode') ? '<font color=red>[×]On</font>' : '<font color=green>[√]Off</font>');
   $sp_gd = (function_exists('imagecreate') ? '<font color=green>[√]On</font>' : '<font color=red>[×]Off</font>');
   $sp_curl = (function_exists('curl_init') ? '<font color=green>[√]On</font>' : '<font color=#B8860B>[×]Off</font>');
   $sp_mysql = (function_exists('mysqli_connect') ? '<font color=green>[√]On</font>' : '<font color=red>[×]Off</font>');

   if($sp_mysql=='<font color=red>[×]Off</font>')
   {
   		$sp_mysqli_err = true;
   }
   else
   {
   		$sp_mysqli_err = false;
   }

   $spAdminDir = 'admin';
   if (!is_dir(sea_ROOT . '/admin')) {
       foreach ((array)glob(sea_ROOT . '/*', GLOB_ONLYDIR) as $spDir) {
           if (is_file($spDir . '/config.php') && is_file($spDir . '/login.php')) {
               $spAdminDir = basename($spDir);
               break;
           }
       }
   }
   $sp_testdirs = array(       
        '/',
        '/data',
        '/data/admin',
        '/data/cache',
        '/data/mark',
		'/install',
        '/uploads/allimg',
        '/uploads/editor',
        '/uploads/litimg',
		'/' . $spAdminDir,
		'/' . $spAdminDir . '/ebak/bdata',
		'/' . $spAdminDir . '/ebak/zip',
		'/js',
		'/js/player',      
   );
	 include('./templates/step-2.html');
	 exit();
}
else if($step==3)
{
	@include sea_DATA.'/config.ucenter.php';
  if(!empty($_SERVER['REQUEST_URI']))
  {
  	$scriptName = $_SERVER['REQUEST_URI'];
  }
  else
  {
  	$scriptName = $_SERVER['PHP_SELF'];
  }

  $basepath = m_eregi_replace('install(.*)$','',$scriptName);
  $basepath = ltrim($basepath,'/');
  if(!empty($_SERVER['HTTP_HOST']))
  {
  	$baseurl = $siteScheme.'://'.$_SERVER['HTTP_HOST'];
  }
  else
  {
  	$baseurl = $siteScheme.'://'.$_SERVER['SERVER_NAME'];
  }

  $rnd_cookieEncode = chr(mt_rand(ord('A'),ord('Z'))).chr(mt_rand(ord('a'),ord('z'))).chr(mt_rand(ord('A'),ord('Z'))).chr(mt_rand(ord('A'),ord('Z'))).chr(mt_rand(ord('a'),ord('z'))).mt_rand(1000,9999).chr(mt_rand(ord('A'),ord('Z')));

 	$ucapi = defined('UC_API') && UC_API ? UC_API : $default_ucapi;
  include('./templates/step-3.html');
	exit();
}

else if($step==4)
{
  @include sea_DATA.'/config.ucenter.php';
  $configfile = sea_DATA.'/config.ucenter.php';
  // PHP 8 兼容:文件不存在或为空时不能 fread(0),改为直接写入默认内容
  $inuc = isset($inuc) ? (is_numeric($inuc) ? intval($inuc) : 0) : 0;
  if (!file_exists($configfile) || filesize($configfile) == 0) {
      $configstr = "<?php\r\n//UCenter 整合开关\r\ndefine('INTEG_UC', " . $inuc . ");\r\n?>";
      $fp = fopen($configfile, 'w');
      flock($fp, LOCK_EX);
      fwrite($fp, $configstr);
      fclose($fp);
  } else {
      $handle = fopen($configfile,'r');
      $configstr = fread($handle,filesize($configfile));
      $configstr = trim($configstr);
      $configstr = substr($configstr, -2) == '?>' ? substr($configstr, 0, -2) : $configstr;
      fclose($handle);
      $integUc = defined('INTEG_UC') ? INTEG_UC : 0;
      $configstr = str_replace("define('INTEG_UC', ".addslashes($integUc).")", "define('INTEG_UC', ".$inuc.")", $configstr);
      $fp = fopen($configfile,'w');
      flock($fp,3);
      fwrite($fp,$configstr);
      fclose($fp);
  }
  

  // PHP 8:未经过 step=3 表单时引导回上一步,并关闭 mysqli 异常抛出以保留原有 or die 行为
  if ($dbhost === '' || $dbuser === '' || $dbname === '') {
      echo "<script>alert('请先完成数据库配置(步骤3)！');location.href='index.php?step=3';</script>";
      exit();
  }
  mysqli_report(MYSQLI_REPORT_OFF);

  $dbPortInt = intval($dbport) > 0 ? intval($dbport) : 3306;
  $conn = mysqli_connect($dbhost,$dbuser,$dbpwd,'',$dbPortInt) or die("<script>alert('数据库服务器或登录密码无效，\\n\\n无法连接数据库，请重新设定！');history.go(-1);</script>");

  $dbnameSql = '`'.str_replace('`', '``', $dbname).'`';
  mysqli_query($conn,"CREATE DATABASE IF NOT EXISTS ".$dbnameSql);
	
  mysqli_select_db($conn,$dbname) or die("<script>alert('选择数据库失败，可能是你没权限，请预先创建一个数据库！');history.go(-1);</script>");

  //获得数据库版本信息
  $rs = mysqli_query($conn,"SELECT VERSION();");
  $row = mysqli_fetch_array($rs);
  $mysqlVersions = explode('.',trim($row[0]));
  $mysqlVersion = $mysqlVersions[0].".".$mysqlVersions[1];

  //检查排序规则兼容性（MySQL 5.6 与 MySQL 9.x 均支持 utf8mb4_unicode_ci）
  $collationChk = mysqli_query($conn,"SELECT COLLATION_NAME FROM information_schema.COLLATIONS WHERE COLLATION_NAME='utf8mb4_unicode_ci'");
  if(!$collationChk || mysqli_num_rows($collationChk)==0)
  {
      mysqli_close($conn);
      echo "<script>alert('当前 MySQL 不支持 utf8mb4_unicode_ci 排序规则，请使用 MySQL 5.5.3 及以上版本！');history.go(-1);</script>";
      exit();
  }

  //标准字符集API：同步服务器与客户端库状态，替代遗留的 character_set_client=binary 直通写法
  mysqli_set_charset($conn,$dblang);
  // 保留非严格模式兼容旧版空字符串写入数值列；启用 ONLY_FULL_GROUP_BY 暴露非法分组查询
  mysqli_query($conn,"SET sql_mode='ONLY_FULL_GROUP_BY,NO_ENGINE_SUBSTITUTION';");

  $fp = fopen(dirname(__FILE__)."/common.inc.php","r");
  $configStr1 = fread($fp,filesize(dirname(__FILE__)."/common.inc.php"));
  fclose($fp);

  $fp = fopen(dirname(__FILE__)."/config.cache.inc.php","r");
  $configStr2 = fread($fp,filesize(dirname(__FILE__)."/config.cache.inc.php"));
  fclose($fp);

  //common.inc.php
  $configStr1 = str_replace("~dbhost~",$dbhost,$configStr1);
	$configStr1 = str_replace("~dbname~",$dbname,$configStr1);
	$configStr1 = str_replace("~dbport~",$dbport,$configStr1);
	$configStr1 = str_replace("~dbuser~",$dbuser,$configStr1);
	$configStr1 = str_replace("~dbpwd~",$dbpwd,$configStr1);
	$configStr1 = str_replace("~dbprefix~",$dbprefix,$configStr1);
	$configStr1 = str_replace("~dblang~",$dblang,$configStr1);

  @chmod(sea_ROOT.'/data',0777);
  $fp = fopen(sea_ROOT."/data/common.inc.php","w") or die("<script>alert('写入配置失败，请检查../data目录是否可写入！');history.go(-1);</script>");
  fwrite($fp,$configStr1);
  fclose($fp);

	//config.cache.inc.php
	$cmspath = trim(m_ereg_replace('/{1,}','/',$cmspath));
	//if($cmspath!='' && !m_ereg('^/',$cmspath)) $cmspath = '/'.$cmspath;
	$cookie_encode=md5(time());
	if($cmspath=='') $indexUrl = '/';
	else $indexUrl = $cmspath;
	$cachemark='E'.$dbname.MyDate('His',time());
	$configStr2 = str_replace("~baseurl~",$baseurl,$configStr2);
	$configStr2 = str_replace("~basepath~",$cmspath,$configStr2);
	$configStr2 = str_replace("~indexurl~",$indexUrl,$configStr2);
	$configStr2 = str_replace("~webname~",$webname,$configStr2);
	$configStr2 = str_replace("~cachemark~",$cachemark,$configStr2);
	$configStr2 = str_replace("~cookie_encode~",$cookie_encode,$configStr2);

	$fp = fopen(sea_ROOT.'/data/config.cache.inc.php','w');
  fwrite($fp,$configStr2);
  fclose($fp);

  $fp = fopen(sea_ROOT.'/data/config.cache.bak.php','w');
  fwrite($fp,$configStr2);
  fclose($fp);

  if($mysqlVersion >= 4.1)
  {
  	$sql4tmp = "ENGINE=MyISAM DEFAULT CHARSET=".$dblang;
  }
  
  //创建数据表
  
  $query = '';
  $fp = fopen(dirname(__FILE__).'/seacms.sql','r');
	while(!feof($fp))
	{
		 $line = rtrim(fgets($fp,1024));
		 if(m_ereg(";$",$line))
		 {
			   $query .= $line."\n";
			   $query = str_replace('sea_',$dbprefix,$query);
			   if($mysqlVersion < 4.1)
			   {
			   		$rs = mysqli_query($conn,$query);
			   }
			   else
			   {
			   		if(m_eregi('CREATE',$query))
			   		{
			   			$rs = mysqli_query($conn,m_eregi_replace('TYPE=MyISAM',$sql4tmp,$query));
			   		}
			   		else
			   		{
			   			$rs = mysqli_query($conn,$query);
			   		}
			   }
			   if($rs===false)
			   {
			   	$sqlerr = addslashes(mysqli_error($conn));
			   	@fclose($fp);
			   	mysqli_close($conn);
			   	echo "<script>alert('创建数据表失败：$sqlerr');history.go(-1);</script>";
			   	exit();
			   }
			   $query='';
		 }
		 else if(!m_ereg("^(//|--)",$line))
		 {
			   $query .= $line;
		 }
	}
	fclose($fp);	
	//导入默认数据
	$query = '';
	$fp = fopen(dirname(__FILE__).'/seacmsdata.sql','r');
	while(!feof($fp))
	{
		 $line = rtrim(fgets($fp,1024));
		 if(m_ereg(";$",$line))
		 {
			   $query .= $line;
			   $query = str_replace('sea_',$dbprefix,$query);
			   if($mysqlVersion < 4.1) $rs = mysqli_query($conn,$query);
			   else $rs = mysqli_query($conn,str_replace('#~lang~#',$dblang,$query));
			   if($rs===false)
			   {
				   $sqlerr = addslashes(mysqli_error($conn));
				   fclose($fp);
				   mysqli_close($conn);
				   echo "<script>alert('导入默认数据失败：$sqlerr');history.go(-1);</script>";
				   exit();
			   }
			   $query='';
		 }
		 else if(!m_ereg("^(//|--)",$line))
		 {
			   $query .= $line;
		 }
	}
	fclose($fp);

	//默认所有用户组授权全部分类，但不包含“免积分播放收费视频”(权限值4)
	$typeTids = array();
	$typeRes = mysqli_query($conn, "SELECT tid FROM `{$dbprefix}type` WHERE tptype=0 ORDER BY tid ASC");
	if($typeRes)
	{
		while($typeRow = mysqli_fetch_row($typeRes))
		{
			$typeTids[] = intval($typeRow[0]);
		}
		mysqli_free_result($typeRes);
	}
	$gtypeAll = mysqli_real_escape_string($conn, implode(',', $typeTids));
	$groupquery = "UPDATE `{$dbprefix}member_group` SET gtype='$gtypeAll', g_auth='1,2,3'";
	if(!mysqli_query($conn,$groupquery))
	{
		$sqlerr = addslashes(mysqli_error($conn));
		mysqli_close($conn);
		echo "<script>alert('初始化用户组权限失败：$sqlerr');history.go(-1);</script>";
		exit();
	}
	@unlink(sea_ROOT.'/data/cache/all_group.php');

	//增加管理员帐号
	$adminquery = "INSERT INTO `{$dbprefix}admin` (name,password,logincount,loginip,logintime,groupid,state) VALUES ('$adminuser', '".mysqli_real_escape_string($conn, password_hash($adminpwd, PASSWORD_DEFAULT))."', 0, '127.0.0.1', '".time()."', 1, 1);";
	if(!mysqli_query($conn,$adminquery))
	{
		$sqlerr = addslashes(mysqli_error($conn));
		mysqli_close($conn);
		echo "<script>alert('创建管理员失败：$sqlerr');history.go(-1);</script>";
		exit();
	}
	
	$flinkquery = "INSERT INTO `{$dbprefix}flink` (`id`, `sortrank`, `url`, `webname`, `msg`, `email`, `logo`, `dtime`, `ischeck`) VALUES (NULL, '0', 'http://www.seacms.net', '海洋cms', '', '', '', '1432312055', '1');";
	mysqli_query($conn,$flinkquery);

  mysqli_close($conn);

  	//锁定安装程序
  	$fp = fopen($insLockfile,'w');
  	fwrite($fp,'ok');
  	fclose($fp);
	//修改后台文件夹名称
	function randomkeys($length)   
	{   
    $pattern = 'abcdefghijklmnopqrstuvwxyz0123456789';  
    $key = '';
    for($i=0;$i<$length;$i++)
    {
        $key .= $pattern[mt_rand(0, strlen($pattern) - 1)];
    }
    return $key;   
	}
	  
	$spAdminDir = 'admin';
	if (!is_dir(sea_ROOT . '/admin')) {
		foreach ((array)glob(sea_ROOT . '/*', GLOB_ONLYDIR) as $spDir) {
			if (is_file($spDir . '/config.php') && is_file($spDir . '/login.php')) {
				$spAdminDir = basename($spDir);
				break;
			}
		}
	}
	$newadminname=randomkeys(8);
  	$jpath=sea_ROOT.'/'.$spAdminDir;
	$xpath=sea_ROOT.'/'.$newadminname;
	$cadmin=@rename($jpath,$xpath);
	if($cadmin==true){$cadmininfo=$baseurl.'/'.$newadminname;}
	else{$cadmininfo=$baseurl.'/'.$spAdminDir;}
	
	include('./templates/step-5.html');
  	exit();

}

else if($step==10)
{
	header("Pragma:no-cache\r\n");
  header("Cache-Control:no-cache\r\n");
  header("Expires:0\r\n");
	mysqli_report(MYSQLI_REPORT_OFF);
	$dbPortInt = intval($dbport) > 0 ? intval($dbport) : 3306;
	$conn = @mysqli_connect($dbhost,$dbuser,$dbpwd,'',$dbPortInt);
	if($conn)
	{
	  $rs = @mysqli_select_db($conn,$dbname);
	  if($rs)
	  {
		    echo "<font color='green'>信息正确</font>";
	  }
	  else
	  {
	      echo "<font color='red'>数据库不存在或无权访问，请先在 MySQL 中创建数据库！</font>";
	  }
	}
	else
	{
		echo "<font color='red'>数据库连接失败！</font>";
	}
	if ($conn instanceof mysqli) {
		@mysqli_close($conn);
	}
	exit();
}

function dfopen($url, $limit = 0, $post = '', $cookie = '', $bysocket = FALSE, $ip = '', $timeout = 15, $block = TRUE) {
	$return = '';
	$matches = parse_url($url);
	$host = $matches['host'];
	$path = $matches['path'] ? $matches['path'].(isset($matches['query']) && $matches['query'] ? '?'.$matches['query'] : '') : '/';
	$port = !empty($matches['port']) ? $matches['port'] : 80;

	if($post) {
		$out = "POST $path HTTP/1.0\r\n";
		$out .= "Accept: */*\r\n";
		$out .= "Accept-Language: zh-cn\r\n";
		$out .= "Content-Type: application/x-www-form-urlencoded\r\n";
		$out .= "User-Agent: $_SERVER[HTTP_USER_AGENT]\r\n";
		$out .= "Host: $host\r\n";
		$out .= 'Content-Length: '.strlen($post)."\r\n";
		$out .= "Connection: Close\r\n";
		$out .= "Cache-Control: no-cache\r\n";
		$out .= "Cookie: $cookie\r\n\r\n";
		$out .= $post;
	} else {
		$out = "GET $path HTTP/1.0\r\n";
		$out .= "Accept: */*\r\n";
		$out .= "Accept-Language: zh-cn\r\n";
		$out .= "User-Agent: $_SERVER[HTTP_USER_AGENT]\r\n";
		$out .= "Host: $host\r\n";
		$out .= "Connection: Close\r\n";
		$out .= "Cookie: $cookie\r\n\r\n";
	}

	if(function_exists('fsockopen')) {
		$fp = @fsockopen(($ip ? $ip : $host), $port, $errno, $errstr, $timeout);
	} elseif (function_exists('pfsockopen')) {
		$fp = @pfsockopen(($ip ? $ip : $host), $port, $errno, $errstr, $timeout);
	} else {
		$fp = false;
	}

	if(!$fp) {
		return '';
	} else {
		stream_set_blocking($fp, $block);
		stream_set_timeout($fp, $timeout);
		@fwrite($fp, $out);
		$status = stream_get_meta_data($fp);
		if(!$status['timed_out']) {
			while (!feof($fp)) {
				if(($header = @fgets($fp)) && ($header == "\r\n" ||  $header == "\n")) {
					break;
				}
			}

			$stop = false;
			while(!feof($fp) && !$stop) {
				$data = fread($fp, ($limit == 0 || $limit > 8192 ? 8192 : $limit));
				$return .= $data;
				if($limit) {
					$limit -= strlen($data);
					$stop = $limit <= 0;
				}
			}
		}
		@fclose($fp);
		return $return;
	}
}

function save_uc_config($config, $file) {

	$success = false;
	mysqli_report(MYSQLI_REPORT_OFF);

	list($appauthkey, $appid, $ucdbhost, $ucdbname, $ucdbuser, $ucdbpw, $ucdbcharset, $uctablepre, $uccharset, $ucapi, $ucip) = $config;

	$link = mysqli_connect($ucdbhost, $ucdbuser, $ucdbpw);
	$uc_connnect = $link && mysqli_select_db($link,$ucdbname) ? 'mysql' : '';

	$date = gmdate("Y-m-d H:i:s", time() + 3600 * 8);
	$year = date('Y');
	$config = <<<EOT
<?php 


define('UC_CONNECT', '$uc_connnect');

define('UC_DBHOST', '$ucdbhost');
define('UC_DBUSER', '$ucdbuser');
define('UC_DBPW', '$ucdbpw');
define('UC_DBNAME', '$ucdbname');
define('UC_DBCHARSET', '$ucdbcharset');
define('UC_DBTABLEPRE', '`$ucdbname`.$uctablepre');
define('UC_DBCONNECT', 0);

define('UC_CHARSET', '$uccharset');
define('UC_KEY', '$appauthkey');
define('UC_API', '$ucapi');
define('UC_APPID', '$appid');
define('UC_IP', '$ucip');
define('UC_PPP', 20);
?>
EOT;

	if($fp = fopen($file, 'w')) {
		fwrite($fp, $config);
		fclose($fp);
		$success = true;
	}
	return $success;
}
?>

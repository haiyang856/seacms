<?php 
$__seaCronCli = (PHP_SAPI === 'cli');
if ($__seaCronCli && !defined('sea_INC')) {
	// CLI 模式：自动加载系统运行环境，供服务器定时任务或命令行调用
	$_SERVER['SERVER_NAME'] = isset($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : 'localhost';
	$_SERVER['HTTP_HOST'] = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
	$_SERVER['REQUEST_URI'] = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/cli';
	$_SERVER['SCRIPT_NAME'] = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/include/crons/'.basename(__FILE__);
	$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'];
	$_SERVER['REMOTE_ADDR'] = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1';
	define('sea_ROOT', str_replace('\\', '/', dirname(__DIR__, 2)));
	define('sea_INC', sea_ROOT.'/include');
	define('sea_DATA', sea_ROOT.'/data');
	define('SEA_CLI_TASK', true);
	require_once(sea_ROOT.'/include/common.php');
	$__seaCronObLevel = null;
} else {
	// 隐藏任务执行过程中的全部输出，避免被访客看到
	$__seaCronObLevel = ob_get_level();
	@ob_start(function ($buffer) { return ''; });
}
if(!defined('sea_INC')||!defined('sea_ROOT')||!defined('sea_DATA'))
{
	exit("Request Error!");
}
if ($__seaCronCli) {
	$rid1 = isset($argv[1]) ? trim($argv[1]) : '';
	$var_url1 = isset($argv[2]) ? trim($argv[2]) : '';
	$downpic = isset($argv[3]) ? intval($argv[3]) : 1;
	$__seaCronUsage = "用法: php include/crons/".basename(__FILE__)." <资源ID> <资源接口URL> [是否下载图片=1]\n";
	if (in_array('--help', $argv ?? array(), true) || in_array('-h', $argv ?? array(), true)) {
		echo $__seaCronUsage;
		exit(0);
	}
	if ($rid1 === '' || $var_url1 === '') {
		fwrite(STDERR, $__seaCronUsage);
		exit(1);
	}
	echo "[CLI] ".basename(__FILE__)." 开始执行：资源ID={$rid1}，资源接口={$var_url1}\n";
}
@set_time_limit(0);
ob_implicit_flush(false);
require_once(sea_DATA."/mark/inc_photowatermark_config.php");
$isref=1;//是否使用sock采集 0为不是用，1为使用
$ressite=$rid1;

gatherDay($var_url1);
//清理缓存
autocache_clear(sea_ROOT.'/data/cache');

function gatherDay($var_url1){
	global $rid1;
	if($rid=='seazmt3zz2cmszmt')
	{
		$weburl=$var_url1."-cid--h-24";
	}
	else
	{
		$weburl=$var_url1.(strpos($var_url1,'?')!==false?"&":"?")."ac=videolist&t=0&h=24";
	}
    autoIntoDatabase($weburl);
}

function autoIntoDatabase($url,$page=1)
{
	@session_write_close();
	global $dsql,$col,$isref,$rid1;
	$weburl=$url."&pg=".$page;
	if($rid=='seazmt3zz2cmszmt')
	{
		$weburl=$url."-p-{$page}";
	}
	$content=cget($weburl,$isref);
	$content=filterChar($content);
	$xml = simplexml_load_string($content, 'SimpleXMLElement', LIBXML_NOCDATA); 
	if(!$xml){	$xml =  simplexml_load_string(cget($weburl,0), 'SimpleXMLElement', LIBXML_NOCDATA); }
	$temparr=array();
	$temparr=getrulevaluearra($content,'v');
	$pagecount = $xml->list['pagecount'];
	$page = $xml->list['page'];	
	$pagesize = $xml->list['pagesize'];
	$recordcount = $xml->list['recordcount'];
	foreach($xml->list->video as $video)
	{
		$xmltid =  $video->tid;//影片分类id
		$name =  $video->name;//影片名称
		$localId = getBindedLocalIda($rid1.'_'.$xmltid);//入库后本地id
		$data = "$$".$video->dl->dd;
		if(!empty($name)&&!empty($data))
		{
			$col->xml_db($video,$localId);
		}
	}	//foreach
	if(intval($page) < intval($pagecount))autoIntoDatabase($url,$page+1);
}

function getBindedLocalIda($libId)
{
	global $dsql;
	$row = $dsql->GetOne("select count(*) as dd from sea_type where unionid<>''");
	if(!is_array($row)) return '';
	$sqlStr="select tid,unionid from sea_type where unionid<>''";
	$dsql->SetQuery($sqlStr);
	$dsql->Execute('unionid_list');
	while($row=$dsql->GetObject('unionid_list'))
	{
		$unionArray=explode(",",$row->unionid); $arrayLen2=count($unionArray);
		for($i=0;$i<$arrayLen2;$i++){
			if (trim($unionArray[$i])==trim($libId)) return $row->tid;
		}
	}
}

function getrulevaluearra($content,$str)
{
	if(!empty($content) && !empty($str)){
		$labelRule = buildregx("<".$str.">(.*?)"."</".$str.">","is");
		preg_match_all($labelRule,$content,$ar);
		return $ar[1];
	}
}


function autocache_clear($dir) {
  $dh=@opendir($dir);
  while ($file=@readdir($dh)) {
    if($file!="." && $file!="..") {
      $fullpath=$dir."/".$file;
      if(is_file($fullpath)) {
          @unlink($fullpath);
      }
    }
  }
  closedir($dh); 
}

if ($__seaCronCli) {
	echo "[CLI] ".basename(__FILE__)." 执行完成\n";
} else {
	// 隐藏任务执行过程中的全部输出
	while (ob_get_level() > $__seaCronObLevel) {
		@ob_end_clean();
	}
}
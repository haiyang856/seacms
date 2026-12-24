<?php 
require_once(dirname(__FILE__)."/config.php");
require(sea_INC.'/image.func.php');
require_once("../include/common.php");
require_once(sea_INC.'/meili_search.php');
$mysqlver=$dsql->GetOne("select VERSION()");

// ========== 在线升级提示（检测逻辑与 admin_update.php 一致） ==========
$updTipRepo     = 'haiyang856/seacms';
$updTipBranch   = 'main';
$updTipLocal    = sea_ROOT.'/data/admin/ver.json';
$updTipCache    = sea_ROOT.'/data/admin/ver_check.json';
$updTipCacheTTL = 86400; // 检测结果缓存 24 小时，避免每次打开首页都请求 GitHub

function index_body_ver_norm($data)
{
	if (!is_array($data) || !isset($data['ver'])) return null;
	return array(
		'ver'  => (string)$data['ver'],
		'time' => isset($data['time']) ? (int)$data['time'] : 0,
		'info' => (isset($data['info']) && is_array($data['info'])) ? $data['info'] : array()
	);
}

function index_body_read_ver($file)
{
	if (!is_file($file)) return null;
	return index_body_ver_norm(json_decode(@file_get_contents($file), true));
}

function index_body_fetch_ver($url, $timeout)
{
	if (!function_exists('curl_init')) return null;
	$ch = curl_init($url);
	curl_setopt_array($ch, array(
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_FOLLOWLOCATION => true,
		CURLOPT_MAXREDIRS      => 5,
		CURLOPT_CONNECTTIMEOUT => $timeout,
		CURLOPT_TIMEOUT        => $timeout,
		CURLOPT_SSL_VERIFYPEER => true,
		CURLOPT_SSL_VERIFYHOST => 2,
		CURLOPT_USERAGENT      => 'SeaCMS-Updater/1.0'
	));
	$body = curl_exec($ch);
	$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	if ($body === false || $code < 200 || $code >= 400) return null;
	return index_body_ver_norm(json_decode($body, true));
}

$updTipLocalVer = index_body_read_ver($updTipLocal);
if ($updTipLocalVer === null) $updTipLocalVer = array('ver' => '', 'time' => 0, 'info' => array());
$updTipRemoteVer = null;

// 优先使用未过期的缓存结果
if (is_file($updTipCache)) {
	$updTipCached = json_decode(@file_get_contents($updTipCache), true);
	if (is_array($updTipCached) && isset($updTipCached['ctime'], $updTipCached['data'])) {
		if (time() - (int)$updTipCached['ctime'] < $updTipCacheTTL) {
			$updTipRemoteVer = index_body_ver_norm($updTipCached['data']);
		}
	}
}

// 缓存过期或不存在时重新检测（总耗时控制在 5 秒内）
if ($updTipRemoteVer === null) {
	$updTipRaw  = 'https://raw.githubusercontent.com/'.$updTipRepo.'/'.$updTipBranch.'/data/admin/ver.json';
	$updTipUrls = array(
		$updTipRaw,
		'https://ghproxy.net/'.$updTipRaw,
		'https://gh-proxy.com/'.$updTipRaw,
		'https://ghfast.top/'.$updTipRaw
	);
	$updTipStart = microtime(true);
	foreach ($updTipUrls as $updTipUrl) {
		if (microtime(true) - $updTipStart > 5) break;
		$updTipRemoteVer = index_body_fetch_ver($updTipUrl, 3);
		if ($updTipRemoteVer !== null) break;
	}
	if ($updTipRemoteVer !== null) {
		@file_put_contents($updTipCache, json_encode(array(
			'ctime' => time(),
			'data'  => $updTipRemoteVer
		), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
	} elseif (isset($updTipCached) && is_array($updTipCached) && isset($updTipCached['data'])) {
		// 检测失败时退回上次的检测结果
		$updTipRemoteVer = index_body_ver_norm($updTipCached['data']);
	}
}

// 判断是否有更新（与 admin_update.php 的 hasUpdate 规则一致：服务器时间戳与本地不一致即算有升级）
$updTipHasNew = false;
if ($updTipRemoteVer !== null) {
	$updTipHasNew = ((int)$updTipRemoteVer['time'] !== (int)$updTipLocalVer['time']);
}
$updTipLocalTimeText = $updTipLocalVer['time'] > 0 ? date('Y-m-d', $updTipLocalVer['time']) : '未知';
$updTipRemoteTimeText = ($updTipRemoteVer !== null && $updTipRemoteVer['time'] > 0) ? date('Y-m-d', $updTipRemoteVer['time']) : '未知';

// ========== 仪表盘数据采集 ==========
// 内容统计（与 admin_info.htm 原始查询一致）
$vodTotal = $dsql->GetOne("select count(*) as dd from sea_data");
$vodTotal=is_array($vodTotal)?$vodTotal:array();
$newsTotal = $dsql->GetOne("select count(*) as dd from sea_news");
$newsTotal=is_array($newsTotal)?$newsTotal:array();
$userTotal = $dsql->GetOne("select count(*) as dd from sea_member");
$userTotal=is_array($userTotal)?$userTotal:array();
$todayUser = $dsql->GetOne("select count(*) as dd from sea_member where TO_DAYS(from_unixtime(regtime)) = TO_DAYS(NOW())");
$todayUser=is_array($todayUser)?$todayUser:array();
$gbookWait = $dsql->GetOne("select count(*) as dd from sea_guestbook where ischeck=0");
$errWait = $dsql->GetOne("select count(*) as dd from sea_erradd where ischeck=0");
$gbookWait=is_array($gbookWait)?$gbookWait:array(); $errWait=is_array($errWait)?$errWait:array();

// 互动内容隐藏项与未处理举报（表不存在时按 0 处理，避免影响首页）
function index_body_safe_count($sql)
{
	global $dsql;
	$result = @mysqli_query($dsql->linkID, $sql);
	if (!$result) return 0;
	$row = mysqli_fetch_row($result);
	mysqli_free_result($result);
	return $row ? intval($row[0]) : 0;
}
$videoCommentHidden = index_body_safe_count("select count(*) from sea_comment where m_type=0 and report_hidden=1");
$newsCommentHidden = index_body_safe_count("select count(*) from sea_comment where m_type=1 and report_hidden=1");
$danmakuHidden = index_body_safe_count("select count(*) from sea_danmaku_list where status=3");
$danmakuReportWait = index_body_safe_count("select count(*) from sea_danmaku_report where status=0");
$videoCommentReportWait = index_body_safe_count("select count(*) from sea_comment_report where status=0 and m_type=0");
$newsCommentReportWait = index_body_safe_count("select count(*) from sea_comment_report where status=0 and m_type=1");

$totalWait = intval($gbookWait['dd'] ?? 0) + intval($errWait['dd'] ?? 0)
	+ $videoCommentHidden + $newsCommentHidden + $danmakuHidden
	+ $danmakuReportWait + $videoCommentReportWait + $newsCommentReportWait;

// 远程图片数（与 admin_info.htm 一致）
$remotePic = $dsql->GetOne("select count(*) as dd from sea_data where instr(v_pic,'#err')=0 and instr(v_pic,'http')!=0");
$remotePicNews = $dsql->GetOne("select count(*) as dd from sea_news where instr(n_pic,'#err')=0 and instr(n_pic,'http')!=0");
$remotePic=is_array($remotePic)?$remotePic:array(); $remotePicNews=is_array($remotePicNews)?$remotePicNews:array(); $remotePicTotal = $remotePic['dd'] + $remotePicNews['dd'];

// 分类数量
$vodTypeTotal = $dsql->GetOne("select count(*) as dd from sea_type where tptype=0");
$newsTypeTotal = $dsql->GetOne("select count(*) as dd from sea_type where tptype=1");
$vodTypeTotal=is_array($vodTypeTotal)?$vodTypeTotal:array(); $newsTypeTotal=is_array($newsTypeTotal)?$newsTypeTotal:array(); $allTypeTotal = $vodTypeTotal['dd'] + $newsTypeTotal['dd'];

// 今日新增
$todayVod = $dsql->GetOne("select count(*) as dd from sea_data where TO_DAYS(from_unixtime(v_addtime)) = TO_DAYS(NOW()) AND v_recycled != 1");
$todayVod=is_array($todayVod)?$todayVod:array();
$todayNews = $dsql->GetOne("select count(*) as dd from sea_news where TO_DAYS(from_unixtime(n_addtime)) = TO_DAYS(NOW()) AND n_recycled != 1");
$todayNews=is_array($todayNews)?$todayNews:array();

// Gzip 压缩是否实际开启（PHP zlib / 输出压缩处理器 / Nginx gzip）
$gzipOn = false;
$gzipSource = '';
$zlibCompression = @ini_get('zlib.output_compression');
if ($zlibCompression && strtolower((string)$zlibCompression) !== 'off' && (string)$zlibCompression !== '0') {
	$gzipOn = true;
	$gzipSource = 'PHP zlib';
} else {
	foreach (ob_list_handlers() as $h) {
		if (stripos($h, 'ob_gzhandler') !== false || stripos($h, 'zlib') !== false) {
			$gzipOn = true;
			$gzipSource = 'PHP 输出压缩';
			break;
		}
	}
}
if (!$gzipOn) {
	foreach (array('/Applications/ServBay/etc/nginx/nginx.conf', '/etc/nginx/nginx.conf', '/usr/local/etc/nginx/nginx.conf') as $nginxConf) {
		if (is_file($nginxConf) && is_readable($nginxConf)) {
			$nginxRaw = @file_get_contents($nginxConf);
			if (is_string($nginxRaw) && preg_match('/(^|\n)\s*gzip\s+on\s*;/i', $nginxRaw)) {
				$gzipOn = true;
				$gzipSource = 'Nginx gzip';
			}
			break;
		}
	}
}
$gzipEnabled = $gzipOn ? 'ON' : 'OFF';

// 安全检测
$safeMode = @ini_get("safe_mode") ? 'ON' : 'OFF';
// OPcache 字节码缓存状态（register_globals 自 PHP 5.4 移除，改为检测 PHP 8 的 OPcache）
$opcacheStatus = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
$opcacheEnabled = is_array($opcacheStatus) ? 'ON' : 'OFF';
// JIT 即时编译状态（magic_quotes_gpc 自 PHP 5.4 移除，改为检测 PHP 8 的 JIT，依赖 OPcache）
$jitEnabled = (is_array($opcacheStatus) && !empty($opcacheStatus['jit']['enabled'])) ? 'ON' : 'OFF';
$allowUrlFopen = filter_var(@ini_get("allow_url_fopen"), FILTER_VALIDATE_BOOLEAN) ? 'ON' : 'OFF';
$maxExecTime = @ini_get("max_execution_time");
if($maxExecTime === false || $maxExecTime === '' || $maxExecTime === null){
	$maxExecTime = 30;
}
$memoryLimit = @get_cfg_var("memory_limit") ?: '无';
$uploadMax = @ini_get("post_max_size");
$phpVer = @phpversion();
$gdVer = @gdversion();
$serverSoft = @$_SERVER['SERVER_SOFTWARE'];
$serverOS = PHP_OS;
$hostIP = @gethostbyname($_SERVER['SERVER_NAME']);
$serverPort = $_SERVER['SERVER_PORT'];
$mysqlVer = $mysqlver['0'];

// ========== 首页顶部：性能与加速状态检测 ==========
// Meilisearch 状态
$meiliCfg = meili_config_read();
$meiliCircuitOpen = function_exists('meili_circuit_is_open') ? meili_circuit_is_open() : false;
$meiliHealth = array('ok' => false, 'elapsed_ms' => 0, 'data' => null);
if ((isset($meiliCfg['enabled']) ? $meiliCfg['enabled'] : 'off') === 'on') {
	try {
		$meiliHealth = meili_http_request($meiliCfg, 'GET', '/health', null, 500);
	} catch (Throwable $e) {
		$meiliHealth = array('ok' => false, 'elapsed_ms' => 0, 'data' => null);
	}
}
$meiliAvailable = !empty($meiliHealth['ok']) && is_array($meiliHealth['data']) && (isset($meiliHealth['data']['status']) ? $meiliHealth['data']['status'] : '') === 'available';
if ((isset($meiliCfg['enabled']) ? $meiliCfg['enabled'] : 'off') !== 'on') {
	$meiliState = array('class' => 'off', 'label' => '未启用', 'detail' => '后台配置中未开启');
} elseif ($meiliAvailable) {
	$meiliState = array('class' => 'ok', 'label' => '运行正常', 'detail' => '健康检查 ' . intval($meiliHealth['elapsed_ms']) . ' ms' . ($meiliCircuitOpen ? ' · 熔断冷却中' : ''));
} elseif ($meiliCircuitOpen) {
	$meiliState = array('class' => 'warn', 'label' => '熔断中', 'detail' => '已自动回退 MySQL，等待服务恢复');
} else {
	$meiliState = array('class' => 'err', 'label' => '服务异常', 'detail' => '已自动回退 MySQL 保障搜索可用');
}

// Redis 状态（phpredis 扩展优先，未加载时用原始 Socket PING 探测服务）
$redisHost = isset($GLOBALS['cfg_redishost']) && trim((string)$GLOBALS['cfg_redishost']) !== '' ? trim((string)$GLOBALS['cfg_redishost']) : '127.0.0.1';
$redisPort = isset($GLOBALS['cfg_redisport']) ? intval($GLOBALS['cfg_redisport']) : 6379;
if ($redisPort <= 0) {
	$redisPort = 6379;
}
$redisPsw = isset($GLOBALS['cfg_redispsw']) ? (string)$GLOBALS['cfg_redispsw'] : '';
$redisCacheType = isset($GLOBALS['cfg_cachetype']) ? (string)$GLOBALS['cfg_cachetype'] : 'file';
$redisExt = class_exists('Redis');
$redisReachable = false;
if ($redisExt) {
	try {
		$redisObj = new Redis();
		if (@$redisObj->connect($redisHost, $redisPort, 0.5)) {
			if ($redisPsw !== '') {
				@$redisObj->auth($redisPsw);
			}
			$pong = @$redisObj->ping();
			$redisReachable = ($pong === true || $pong === '+PONG' || $pong === 'PONG');
		}
		@$redisObj->close();
	} catch (Throwable $e) {
		$redisReachable = false;
	}
}
if (!$redisReachable) {
	$redisFp = @fsockopen($redisHost, $redisPort, $redisErrno, $redisErrstr, 0.5);
	if (is_resource($redisFp)) {
		@stream_set_timeout($redisFp, 0, 500000);
		$redisProbeOk = true;
		if ($redisPsw !== '') {
			$authCmd = "*2\r\n$4\r\nAUTH\r\n$" . strlen($redisPsw) . "\r\n" . $redisPsw . "\r\n";
			@fwrite($redisFp, $authCmd);
			$authLine = @fgets($redisFp, 512);
			if (!is_string($authLine) || strpos($authLine, '+OK') !== 0) {
				$redisProbeOk = false;
			}
		}
		if ($redisProbeOk) {
			@fwrite($redisFp, "PING\r\n");
			$pongLine = @fgets($redisFp, 512);
			$redisReachable = is_string($pongLine) && stripos($pongLine, '+PONG') !== false;
		}
		@fclose($redisFp);
	}
}
$redisBenefit = '缓存前台热点数据与查询结果，减少 MySQL 重复查询，提升高并发响应速度';
$redisCacheEnabled = isset($GLOBALS['cfg_iscache']) && (string)$GLOBALS['cfg_iscache'] === '1';
if ($redisCacheType === 'redis' && $redisCacheEnabled) {
	if ($redisReachable && $redisExt) {
		$redisState = array('class' => 'ok', 'label' => '运行正常', 'detail' => '前台已接入 Redis 缓存');
	} elseif ($redisReachable && !$redisExt) {
		$redisState = array('class' => 'err', 'label' => '扩展未加载', 'detail' => '前台 Redis 可达，但 phpredis 扩展未加载');
	} else {
		$redisState = array('class' => 'err', 'label' => '连接失败', 'detail' => '前台已配置 Redis 缓存但无法连接服务');
	}
} else {
	if ($redisReachable) {
		$redisState = array('class' => 'warn', 'label' => '未启用', 'detail' => $redisCacheType === 'redis' ? '前台 Redis 缓存开关未开启' : '前台当前缓存方式：文件缓存');
		$redisBenefit = '开启 Redis 缓存后可减少前台 MySQL 重复查询、降低数据库压力并提升并发响应速度';
	} else {
		$redisState = array('class' => 'off', 'label' => '未启用', 'detail' => $redisCacheType === 'redis' ? '前台 Redis 缓存开关未开启' : '前台当前缓存方式：文件缓存');
		$redisBenefit = '开启 Redis 缓存后可减少前台 MySQL 重复查询、降低数据库压力并提升并发响应速度';
	}
}

// 系统缓存状态（缓存开关 / 缓存类型 / 数据库缓存）
$cacheSwitch = isset($GLOBALS['cfg_iscache']) ? (string)$GLOBALS['cfg_iscache'] : '0';
$cacheTypeRaw = isset($GLOBALS['cfg_cachetype']) ? (string)$GLOBALS['cfg_cachetype'] : 'file';
$cacheTypeName = ($cacheTypeRaw === 'redis') ? 'Redis' : '文件';
$sqlCacheOn = isset($GLOBALS['cfg_issqlcache']) && (string)$GLOBALS['cfg_issqlcache'] === '1';
$cacheExpire = isset($GLOBALS['cfg_cachetime']) ? intval($GLOBALS['cfg_cachetime']) : 0;
if ($cacheSwitch === '1') {
	$cacheState = array(
		'class' => 'ok',
		'label' => '已开启',
		'detail' => '类型：' . $cacheTypeName . ' · 数据库缓存：' . ($sqlCacheOn ? '开启' : '关闭') . (!$sqlCacheOn ? ' · 周期' . $cacheExpire . '分钟' : ''),
	);
} else {
	$cacheState = array(
		'class' => 'warn',
		'label' => '未开启',
		'detail' => '缓存已关闭 · 类型：' . $cacheTypeName . ' · 数据库缓存：' . ($sqlCacheOn ? '开启' : '关闭'),
	);
}

$perfItems = array(
	array(
		'name' => 'OPcache',
		'class' => $opcacheEnabled === 'ON' ? 'ok' : 'warn',
		'label' => $opcacheEnabled === 'ON' ? '已开启' : '未开启',
		'detail' => $opcacheEnabled === 'ON' ? 'PHP 字节码缓存已生效' : '建议开启 opcache.enable=1',
		'benefit' => '缓存 PHP 预编译字节码，减少重复解析编译，降低 CPU 占用并加快响应速度',
	),
	array(
		'name' => 'JIT',
		'class' => $jitEnabled === 'ON' ? 'ok' : ($opcacheEnabled === 'ON' ? 'warn' : 'off'),
		'label' => $jitEnabled === 'ON' ? '已开启' : '未开启',
		'detail' => $jitEnabled === 'ON' ? '热点代码即时编译已生效' : ($opcacheEnabled === 'ON' ? '建议开启 opcache.jit 与 jit_buffer_size' : '需先开启 OPcache'),
		'benefit' => '将热点代码编译为机器码，减少解释执行开销，提升 PHP 8 计算密集场景性能',
	),
	array(
		'name' => 'Gzip',
		'class' => $gzipOn ? 'ok' : 'warn',
		'label' => $gzipOn ? '已开启' : '未开启',
		'detail' => $gzipOn ? '已启用：' . $gzipSource : '建议开启 PHP zlib 或 Nginx gzip',
		'benefit' => '压缩 HTML/CSS/JS 等文本响应，减少约 60%-80% 传输体积，加快页面加载并节省带宽',
	),
	array(
		'name' => 'Cache',
		'class' => $cacheState['class'],
		'label' => $cacheState['label'],
		'detail' => $cacheState['detail'],
		'benefit' => '缓存页面与查询结果，减少重复 SQL 查询与模板解析，降低数据库和 CPU 压力',
	),
	array(
		'name' => 'Meilisearch',
		'class' => $meiliState['class'],
		'label' => $meiliState['label'],
		'detail' => $meiliState['detail'],
		'benefit' => '搜索/筛选毫秒级响应，复杂查询不压 MySQL，异常自动回退保障可用',
	),
	array(
		'name' => 'Redis',
		'class' => $redisState['class'],
		'label' => $redisState['label'],
		'detail' => $redisState['detail'],
		'benefit' => $redisBenefit,
	),
);

// 函数检测（本项目实际使用的23个常被限制的关键PHP函数）
$needFuncs = array(
	// 代码/命令执行类（高危，主机商常禁）
	'eval','exec','shell_exec','proc_open','system','popen','passthru',
	// 网络连接类（采集/邮件依赖）
	'fsockopen','pfsockopen','stream_socket_client','dir',
	// 文件系统类（上传/备份依赖）
	'scandir','symlink','ini_set','putenv','chmod',
	// 编码处理类（模板/缓存依赖）
	'base64_decode','unserialize','openssl_encrypt',
	// 信息泄露类
	'phpinfo','mail',
	// 字符编码类（中文内容依赖）
	'iconv','mb_strlen'
);
$funcStatus = array();
foreach($needFuncs as $k){
	if($k === 'eval'){
		// eval 是语言结构，function_exists('eval') 恒为 false；PHP 7+ 无法通过 disable_functions 禁用
		$funcStatus[$k] = true;
		continue;
	}
	$funcStatus[$k] = function_exists($k);
}
$funcOkCount = count(array_filter($funcStatus));
$funcAllCount = count($funcStatus);
$funcOkAll = ($funcOkCount == $funcAllCount);

// 待审比例条
$maxWait = max(intval($gbookWait['dd'] ?? 0), intval($errWait['dd'] ?? 0), $videoCommentHidden, $newsCommentHidden, $danmakuHidden, $danmakuReportWait, $videoCommentReportWait, $newsCommentReportWait, 1);
	//require(sea_INC.'/inc/inc_fun_funAdmin.php');
	//$verLockFile = sea_ROOT.'/data/admin/ver.txt';
	//$fp = fopen($verLockFile,'r');
	//$upTime = trim(fread($fp,64));
	//fclose($fp);
	//$oktime = substr($upTime,0,4).'-'.substr($upTime,4,2).'-'.substr($upTime,6,2);
	//$oktimear = array(0,0,0,0,0);
	//$oktimear = explode('.',$upTime);
	//$oktime = $oktimear[2].'-'.$oktimear[3].'-'.$oktimear[4];
	//$offUrl = SpGetNewInfo();
function CmsgetDirSize($dir)
{ 
	$handle = opendir($dir);
	$sizeResult = '';
	while (false!==($FolderOrFile = readdir($handle)))
	{ 
		if($FolderOrFile != "." && $FolderOrFile != "..") 
		{ 
			if(is_dir("$dir/$FolderOrFile"))
			{ 
				$sizeResult += getDirSize("$dir/$FolderOrFile"); 
			}
			else
			{ 
				$sizeResult += filesize("$dir/$FolderOrFile"); 
			}
		}    
	}
	closedir($handle);
	return $sizeResult;
}
	// 单位自动转换函数
	$info=''; // 不再加载外部版本信息脚本，避免离线环境产生控制台 500 与外部请求
function CmsgetRealSize($size)
{ 
	$kb = 1024;         // Kilobyte
	$mb = 1024 * $kb;   // Megabyte
	$gb = 1024 * $mb;   // Gigabyte
	$tb = 1024 * $gb;   // Terabyte
	if($size == 0){
		return "0 B";
	}
	else if($size < $mb)
	{ 
     	return round($size/$kb,2)." K";
	}
	else if($size < $gb)
	{ 
    	return round($size/$mb,2)." M";
	}
	else if($size < $tb)
	{ 
    	return round($size/$gb,2)." G";
	}
	else
	{ 
     	return round($size/$tb,2)." T";
	}
}
function CmsgetTemplateType($filename){
	switch(strtolower($filename)){
		case 'index.html':
			$getTemplateType="首页模版";
			break;
		case "head.html":
			$getTemplateType="模板头文件";
			break;
		case "cascade.html":
			$getTemplateType="筛选页文件";
			break;	
		case "foot.html":
			$getTemplateType="模板尾文件";
			break;
		case "play.html":
			$getTemplateType="播放页模板";
			break;
		case "map.html":
			$getTemplateType="HTML地图页模板";
			break;
		case "search.html":
			$getTemplateType="搜索页模板";
			break;
		case "topic.html":
			$getTemplateType="专题页模板";
			break;
		case "topicindex.html":
			$getTemplateType="专题首页模板";
			break;
		case "comment.html":
			$getTemplateType="评论页模板";
			break;
		case "channel.html":
			$getTemplateType="分类页模板";
			break;
		case "openplay.html":
			$getTemplateType="播放页模板(弹窗模式)";
			break;
		case "content.html":
			$getTemplateType="内容页模板";
			break;
		case "gbook.html":
			$getTemplateType="留言本页面模板";
			break;
		case "login.html":
            $getTemplateType="登陆页面模板";
            break;
        case "news.html":
            $getTemplateType="文章内容页面模板";
            break;
        case "newsindex.html":
            $getTemplateType="文章首页面模板";
            break;
        case "newspage.html":
            $getTemplateType="文章列表页面模板";
            break;
		case "newssearch.html":
			$getTemplateType="文章搜索页面模板";
			break;
		case "reg.html":
			$getTemplateType="会员注册页面模板";
			break;
		case "newsmap.html":
			$getTemplateType="文章地图页面模板";
			break;
		case "newsjs.html":
			$getTemplateType="文章js调用模板";
			break;		
		default:
			if(stristr($filename,'.gif') or stristr($filename,'.jpg') or stristr($filename,'.png')){
				$getTemplateType="图片文件";
				}
			elseif(stristr($filename,'.css')){
				 $getTemplateType="样式文件";
				}
			elseif(stristr($filename,'self')){
				 $getTemplateType="自定义模板";
				}
			elseif(stristr($filename,'http.txt')){
				 $getTemplateType="伪静态配置模板";
				}
			elseif(stristr($filename,'.html') or stristr($filename,'.htm')){
				 $getTemplateType="静态页面文件";
				}
			elseif(stristr($filename,'.js')){
				$getTemplateType="脚本文件";
				}	
			else{
				$getTemplateType="其它文件";
				}
	}
	return $getTemplateType;
}
	$serverDay = date('Y-m-d');
	include(sea_ADMIN.'/templets/index_body.htm');
// ========== 以下函数仅用于定义，模板已自包含 ==========
function CMSdownSinglePic($picUrl,$vid,$vname,$filePath,$infotype)
{
	$spanstr=empty($infotype) ? "" : "<br/>";
	if(empty($picUrl) || substr($picUrl,0,7)!='http://'){
		echo "数据<font color=red>".$vname."</font>的图片路径错误1,请检查图片地址是否有效  ".$spanstr;
		return false;
	}
	$fileext=getFileFormat($filePath);
	$ps=preg_split("/",$picUrl);
	$filename=urldecode($ps[count($ps)-1]);
	if ($fileext!="" && strpos("|.jpg|.gif|.png|.bmp|.jpeg|",strtolower($fileext))>0){
		if(!(strpos($picUrl,".ykimg.com/")>0)){
			if(empty($filename) || strpos($filename,".")==0){
				echo "数据<font color=red>".$vname."</font>的图片路径错误2,请检查图片地址是否有效 ".$spanstr;
				return false;
			}
		}
		$imgStream=getRemoteContent(substr($picUrl,0,strrpos($picUrl,'/')+1).str_replace('+','%20',urlencode($filename)));
		$createStreamFileFlag=createStreamFile($imgStream,$filePath);
		if($createStreamFileFlag){
			$streamLen=strlen($imgStream);
			if($streamLen<2048){
				echo "数据<font color=red>".$vname."</font>的图片下载发生错误5,请检查图片地址是否有效  ".$spanstr;
				return false;
			}else{
				return number_format($streamLen/1024,2);
			}
		}else{
			if(empty($vid)){
				echo "数据<font color=red>".$vname."</font>的图片下载发生错误3,请检查图片地址是否有效  ".$spanstr;
				return false;
			}else{
				echo "数据<font color=red>".$vname."</font>的图片下载发生错误4,id为<font color=red>".$vid."</font>,请检查图片地址是否有效  ".$spanstr;
				return false;
			}
		}
	}else{
		echo "数据<font color=red>".$vname."</font>的图片下载发生错误6,请检查图片地址是否有效  ".$spanstr;
		return false;
	}
}

// 模板已自包含，以下为函数定义保留
function CmsmakeTypeOptionSelected_Multiple($topId, $separateStr, $span, $compareValue, $tptype=0)
{
	$tlist=getTypeListsOnCache($tptype);
	if ($topId!=0){$span.=$separateStr;}else{$span="";}
	if($compareValue==""){
$ids_arr="";}else{
$ids_arr = preg_split('[,]',$compareValue);} 
	foreach($tlist as $row)
	{
		
		if($row->upid==$topId)
		{
			
			for($i=0;$i<count($ids_arr);$i++)
			{
				if ($row->tid==$ids_arr[$i]){
					$selectedStr=" checked=checked";
					break;
					}
					else
					{
					$selectedStr="";
					}
			}
			
			echo "<input name=v_type_extra[] type=checkbox value=".$row->tid." ".$selectedStr.">".$row->tname."&nbsp;&nbsp;";
			makeTypeOptionSelected_Multiple($row->tid,$separateStr,$span,$compareValue,$tptype);
			
		}
	}
	if (!empty($span)){$span=substr($span,(strlen($span)-strlen($separateStr)));}
	
}


function CmsmakeTypeOptionSelected_Jq($topId, $separateStr, $span, $compareValue, $tptype=0)
{
	$tlist=getjqTypeListsOnCache($tptype);
	if ($topId!=0){$span.=$separateStr;}else{$span="";}
	if($compareValue==""){
$ids_arr="";}else{
$ids_arr = preg_split('[,]',$compareValue);}  
	foreach($tlist as $row)
	{
		
		if($row->upid==$topId)
		{
			
			for($i=0;$i<count($ids_arr);$i++)
			{
				if ($row->tname==$ids_arr[$i]){
					$selectedStr=" checked=checked";
					break;
					}
					else
					{
					$selectedStr="";
					}
			}
			
			echo "<input name=v_jqtype_extra[] type=checkbox value=".$row->tname." ".$selectedStr.">".$row->tname."&nbsp;&nbsp;";
			makeTypeOptionSelected_Jq($row->tid,$separateStr,$span,$compareValue,$tptype);
			
		}
	}
	if (!empty($span)){$span=substr($span,(strlen($span)-strlen($separateStr)));}
	
}
function CmsmakeTypeOptionSelected_Jq2($topId, $separateStr, $span, $compareValue, $tptype=0)
{
	$tlist=getjqTypeListsOnCache($tptype);
	if ($topId!=0){$span.=$separateStr;}else{$span="";}
	if($compareValue==""){
$ids_arr="";}else{
$ids_arr = preg_split('[,]',$compareValue);}  
	foreach($tlist as $row)
	{
		
		
			
			for($i=0;$i<count($ids_arr);$i++)
			{
				if ($row->tname==$ids_arr[$i]){
					$selectedStr=" checked=checked";
					break;
					}
					else
					{
					$selectedStr="";
					}
			}
			
			echo "<input name=v_jqtype_extra[] type=checkbox value=".$row->tname." ".$selectedStr.">".$row->tname."&nbsp;&nbsp;";
			
			
		
	}
	if (!empty($span)){$span=substr($span,(strlen($span)-strlen($separateStr)));}
	
}

function Cmsgetreferer()
{
	if(isset($_SERVER['HTTP_REFERER']))
	$refurl=$_SERVER['HTTP_REFERER'];
	$url='';
	if(!empty($refurl)){
		$refurlar=explode('/',$refurl);
		$i=count($refurlar)-1;
		$url=$refurlar[$i];
	}
	return $url;
}
?>


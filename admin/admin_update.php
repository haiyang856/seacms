<?php
/**
 * 在线升级（基于 GitHub 仓库）
 * 功能：版本检测 / 线路回退下载 / 文件权限修正 / 后台目录映射 / 数据库结构增量升级 / 缓存清理
 */
@set_time_limit(0);
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
@ini_set('display_errors', '0');

require_once(dirname(__FILE__).'/config.php');
CheckPurview('');
@header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
@header('Pragma: no-cache');
@header('Expires: 0');

/* ================= 基础配置 ================= */
$updAdminDir   = basename(str_replace('\\', '/', dirname(__FILE__)));
$updRepo       = 'haiyang856/seacms';
$updBranch     = 'main';
$updOfficialZip = 'https://github.com/'.$updRepo.'/archive/refs/heads/'.$updBranch.'.zip';
$updRawPath    = 'data/admin/ver.json';
$updOfficialRaw = 'https://raw.githubusercontent.com/'.$updRepo.'/'.$updBranch.'/'.$updRawPath;
$updMirrors    = array('https://ghproxy.net/', 'https://gh-proxy.com/', 'https://ghfast.top/');
$updDir        = sea_ROOT.'/data/update';
$updZip        = $updDir.'/update.zip';
$updPkg        = $updDir.'/pkg';
$updProgress   = $updDir.'/progress.json';
$updVerFile    = sea_ROOT.'/data/admin/ver.json';
$updCollate    = 'utf8mb4_unicode_ci';
$updHandoff    = $updDir.'/handoff.json';
$updJobFile    = $updDir.'/job.json';
$updJobLog     = $updDir.'/job.log';
$updJobLock    = $updDir.'/job.lock';
$updStepBudget = 5.0;
$updCopyBatch  = 500;
$updHeavyBytes = 104857600;
$updHeavyRows  = 500000;
/* 交接协议标记：升级包内的 admin_update.php 必须包含该标记才允许覆盖当前升级程序 */
define('UPD_RESUME_PROTOCOL', 'sea-upd-resume-v1');

class UpdError extends Exception
{
	public $errCode;
	public $errDetail;
	public function __construct($code, $detail = '')
	{
		parent::__construct($detail);
		$this->errCode = $code;
		$this->errDetail = $detail;
	}
}

/* ================= 通用工具 ================= */
function upd_json($data)
{
	if (empty($GLOBALS['upd_json_done'])) $GLOBALS['upd_json_done'] = true;
	if (!headers_sent()) {
		@header('Content-Type: application/json; charset=utf-8');
		@header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
		@header('Pragma: no-cache');
		@header('Expires: 0');
	}
	echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit();
}

function upd_error_codes()
{
	static $map = null;
	if ($map !== null) return $map;
	$map = array(
		'sea-01' => array('title' => '数据库执行超时', 'retryable' => true,  'continuable' => false, 'hint' => '可点击重试；若反复超时请检查数据库负载或锁等待。'),
		'sea-02' => array('title' => '数据库连接失败', 'retryable' => true,  'continuable' => false, 'hint' => '请检查数据库服务是否正常及 data/common.inc.php 配置。'),
		'sea-03' => array('title' => '数据库语句执行失败', 'retryable' => true,  'continuable' => false, 'hint' => '可展开技术详情查看数据库返回原因。'),
		'sea-04' => array('title' => '数据库结构校验失败', 'retryable' => true,  'continuable' => false, 'hint' => '请检查升级包与数据库结构是否匹配。'),
		'sea-05' => array('title' => '数据修复失败', 'retryable' => true,  'continuable' => false, 'hint' => '可点击重试，已处理的批次不会重复执行。'),
		'sea-06' => array('title' => '影子表创建失败', 'retryable' => true,  'continuable' => false, 'hint' => '请检查数据库权限和磁盘空间后重试。'),
		'sea-07' => array('title' => '影子表数据复制失败', 'retryable' => true,  'continuable' => false, 'hint' => '可点击重试，将从已保存的游标继续复制。'),
		'sea-08' => array('title' => '数据表切换失败', 'retryable' => true,  'continuable' => false, 'hint' => '可重试当前步骤，程序会自动校验表状态。'),
		'sea-09' => array('title' => '旧表清理失败', 'retryable' => true,  'continuable' => true,  'hint' => '旧备份表可保留，不影响系统运行。'),
		'sea-10' => array('title' => '磁盘空间不足', 'retryable' => true,  'continuable' => false, 'hint' => '请释放服务器磁盘空间后重试。'),
		'sea-11' => array('title' => '文件或目录不可写', 'retryable' => true,  'continuable' => false, 'hint' => '请检查目录权限后重试。'),
		'sea-12' => array('title' => '升级包损坏或版本校验失败', 'retryable' => true,  'continuable' => false, 'hint' => '请重新下载或上传完整的 ZIP 升级包后重试。'),
		'sea-13' => array('title' => '文件覆盖失败', 'retryable' => true,  'continuable' => false, 'hint' => '请检查文件权限后点击重试，已覆盖的文件会重新校验覆盖。'),
		'sea-14' => array('title' => '升级状态或任务锁异常', 'retryable' => true,  'continuable' => false, 'hint' => '请确认没有其他标签页正在执行升级后重试。'),
		'sea-15' => array('title' => '维护模式切换失败', 'retryable' => true,  'continuable' => false, 'hint' => '请检查站点配置写入权限后重试。'),
		'sea-16' => array('title' => '版本号写入失败', 'retryable' => true,  'continuable' => true,  'hint' => '请检查 data/admin 目录权限后重试。'),
		'sea-17' => array('title' => '网络请求中断', 'retryable' => true,  'continuable' => true,  'hint' => '升级进度已保存，可重试或刷新页面继续。'),
		'sea-18' => array('title' => '缓存清理失败', 'retryable' => true,  'continuable' => true,  'hint' => '可重试清理，或继续完成升级并稍后手动清理缓存。'),
		'sea-19' => array('title' => '请求校验失败', 'retryable' => true,  'continuable' => false, 'hint' => '请刷新升级页面后重试。'),
		'sea-20' => array('title' => '升级包下载失败', 'retryable' => true,  'continuable' => false, 'hint' => '请检查网络后重试，或手动上传升级包。'),
		'sea-21' => array('title' => '升级包上传失败', 'retryable' => true,  'continuable' => false, 'hint' => '请检查文件大小限制和目录权限后重试。'),
		'sea-99' => array('title' => '未知错误', 'retryable' => true,  'continuable' => false, 'hint' => '可展开技术详情查看原因，或点击重试。')
	);
	return $map;
}

function upd_error_payload($code, $detail = '', $extra = array())
{
	$map = upd_error_codes();
	if (!isset($map[$code])) $code = 'sea-99';
	$item = $map[$code];
	$data = array(
		'ok'          => false,
		'code'        => $code,
		'title'       => $item['title'],
		'message'     => '错误代码'.$code.'，'.$item['title'].'！',
		'detail'      => (string)$detail,
		'hint'        => $item['hint'],
		'retryable'   => (bool)$item['retryable'],
		'continuable' => (bool)$item['continuable'],
		'time'        => date('Y-m-d H:i:s')
	);
	foreach ($extra as $k => $v) {
		if ($k === 'continuable' && $v) $data['continuable'] = true;
		elseif ($k === 'continuable' && !$v) { /* 保留错误码默认值 */ }
		else $data[$k] = $v;
	}
	return $data;
}

function upd_fail($code, $detail = '', $extra = array())
{
	upd_json(upd_error_payload($code, $detail, $extra));
}

function upd_read_json_file($file)
{
	if (!is_file($file)) return null;
	@clearstatcache(true, $file);
	$raw = @file_get_contents($file);
	if ($raw === false || trim($raw) === '') return null;
	$data = json_decode($raw, true);
	return is_array($data) ? $data : null;
}

function upd_write_json_file($file, $data)
{
	$dir = dirname($file);
	if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return false;
	$tmp = $file.'.tmp.'.getmypid().'.'.mt_rand(1000, 9999);
	$json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
	if ($json === false) return false;
	if (@file_put_contents($tmp, $json, LOCK_EX) === false) return false;
	if (!@rename($tmp, $file)) {
		@unlink($tmp);
		return false;
	}
	@clearstatcache(true, $file);
	return true;
}

function upd_job_log_append($line)
{
	global $updJobLog;
	@file_put_contents($updJobLog, '['.date('Y-m-d H:i:s').'] '.$line."\n", FILE_APPEND | LOCK_EX);
}

function upd_db_error_code($message)
{
	$m = strtolower((string)$message);
	if (strpos($m, 'timed out') !== false || strpos($m, 'timeout') !== false || strpos($m, 'lock wait') !== false || strpos($m, 'deadlock') !== false || strpos($m, 'max execution') !== false || strpos($m, 'execution time') !== false) return 'sea-01';
	if (strpos($m, 'connect') !== false || strpos($m, 'gone away') !== false || strpos($m, 'lost connection') !== false || strpos($m, 'server has gone') !== false || strpos($m, '2002') !== false || strpos($m, '2006') !== false || strpos($m, '2013') !== false) return 'sea-02';
	return 'sea-03';
}

function upd_db_connect_or_fail()
{
	$db = upd_db_connect();
	if (!$db) throw new UpdError('sea-02', '数据库连接失败，请检查 data/common.inc.php');
	return $db;
}

function upd_write_ver_cache($data)
{
	$file = sea_ROOT.'/data/admin/ver_check.json';
	return (bool)@file_put_contents($file, json_encode(array(
		'ctime' => time(),
		'data'  => $data
	), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

function upd_csrf_ok()
{
	$token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : (isset($_GET['csrf_token']) ? $_GET['csrf_token'] : '');
	return !empty($_SESSION['admin_csrf_token']) && is_string($token) && $token === $_SESSION['admin_csrf_token'];
}

function upd_size_text($bytes)
{
	if ($bytes >= 1073741824) return round($bytes / 1073741824, 2).' GB';
	if ($bytes >= 1048576) return round($bytes / 1048576, 2).' MB';
	if ($bytes >= 1024) return round($bytes / 1024, 1).' KB';
	return $bytes.' B';
}

function upd_local_version()
{
	global $updVerFile;
	$def = array('ver' => '', 'time' => 0, 'info' => array());
	if (!is_file($updVerFile)) return $def;
	$data = json_decode(@file_get_contents($updVerFile), true);
	if (!is_array($data)) return $def;
	return array(
		'ver'  => isset($data['ver']) ? (string)$data['ver'] : '',
		'time' => isset($data['time']) ? (int)$data['time'] : 0,
		'info' => (isset($data['info']) && is_array($data['info'])) ? $data['info'] : array()
	);
}

function upd_rmdir($dir)
{
	if (!is_dir($dir)) return true;
	$items = @scandir($dir);
	if (!is_array($items)) return false;
	foreach ($items as $item) {
		if ($item === '.' || $item === '..') continue;
		$path = $dir.'/'.$item;
		if (is_dir($path) && !is_link($path)) upd_rmdir($path);
		else @unlink($path);
	}
	return @rmdir($dir);
}

function upd_ensure_dir($dir)
{
	if (!is_dir($dir)) @mkdir($dir, 0755, true);
	if (!is_dir($dir)) return false;
	if (!is_writable($dir)) {
		@chmod($dir, 0755);
		clearstatcache(true, $dir);
	}
	return is_writable($dir);
}

/* ================= 网络请求 ================= */
function upd_http_get($url, $timeout = 8)
{
	if (!function_exists('curl_init')) return array('ok' => false, 'error' => 'cURL 扩展未安装');
	$ch = curl_init($url);
	curl_setopt_array($ch, array(
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_FOLLOWLOCATION => true,
		CURLOPT_MAXREDIRS      => 5,
		CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
		CURLOPT_TIMEOUT        => $timeout,
		CURLOPT_SSL_VERIFYPEER => true,
		CURLOPT_SSL_VERIFYHOST => 2,
		CURLOPT_USERAGENT      => 'SeaCMS-Updater/1.0'
	));
	$body = curl_exec($ch);
	$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	$err  = curl_error($ch);
	if ($body === false || $code < 200 || $code >= 400) {
		return array('ok' => false, 'code' => $code, 'error' => $err !== '' ? $err : 'HTTP '.$code);
	}
	return array('ok' => true, 'code' => $code, 'body' => $body);
}

function upd_url_sources($official, $mirrors)
{
	$urls = array($official);
	foreach ($mirrors as $m) $urls[] = rtrim($m, '/').'/'.$official;
	return $urls;
}

function upd_fetch_latest()
{
	global $updOfficialRaw, $updMirrors;
	$errors = array();
	foreach (upd_url_sources($updOfficialRaw, $updMirrors) as $url) {
		$r = upd_http_get($url, 8);
		if ($r['ok']) {
			$d = json_decode($r['body'], true);
			if (is_array($d) && isset($d['ver'])) {
				return array(
					'ok'     => true,
					'source' => $url,
					'errors' => $errors,
					'data'   => array(
						'ver'  => (string)$d['ver'],
						'time' => isset($d['time']) ? (int)$d['time'] : 0,
						'info' => (isset($d['info']) && is_array($d['info'])) ? $d['info'] : array()
					)
				);
			}
			$errors[] = $url.'：返回内容不是有效的版本 JSON';
		} else {
			$errors[] = $url.'：'.$r['error'];
		}
	}
	return array('ok' => false, 'errors' => $errors);
}

function upd_probe_zip()
{
	global $updOfficialZip, $updMirrors;
	$errors = array();
	foreach (upd_url_sources($updOfficialZip, $updMirrors) as $url) {
		$ch = curl_init($url);
		curl_setopt_array($ch, array(
			CURLOPT_NOBODY         => true,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS      => 5,
			CURLOPT_CONNECTTIMEOUT => 6,
			CURLOPT_TIMEOUT        => 10,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_USERAGENT      => 'SeaCMS-Updater/1.0'
		));
		curl_exec($ch);
		$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$len  = (int)curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
		$err  = curl_error($ch);
		if ($code >= 200 && $code < 400 && ($len <= 0 || $len > 10240)) {
			return array('ok' => true, 'url' => $url, 'size' => $len, 'official' => ($url === $updOfficialZip));
		}
		$errors[] = $url.'：'.($err !== '' ? $err : 'HTTP '.$code);
	}
	return array('ok' => false, 'errors' => $errors);
}

function upd_download_to($url, $dest)
{
	$fp = @fopen($dest, 'wb');
	if (!$fp) return array('ok' => false, 'error' => '无法写入升级包文件，请检查 data/update 目录权限');
	$last = 0;
	$ch = curl_init($url);
	curl_setopt_array($ch, array(
		CURLOPT_FILE           => $fp,
		CURLOPT_FOLLOWLOCATION => true,
		CURLOPT_MAXREDIRS      => 5,
		CURLOPT_CONNECTTIMEOUT => 10,
		CURLOPT_TIMEOUT        => 600,
		CURLOPT_SSL_VERIFYPEER => true,
		CURLOPT_SSL_VERIFYHOST => 2,
		CURLOPT_USERAGENT      => 'SeaCMS-Updater/1.0',
		CURLOPT_NOPROGRESS     => false,
		CURLOPT_PROGRESSFUNCTION => function ($ch, $dt, $dn, $ut, $un) use (&$last, $url) {
			$now = microtime(true);
			if ($now - $last < 0.4 && ($dt <= 0 || $dn < $dt)) return 0;
			$last = $now;
			$percent = $dt > 0 ? round($dn * 100 / $dt, 1) : 0;
			@file_put_contents($GLOBALS['updProgress'], json_encode(array(
				'status'   => 'downloading',
				'url'      => $url,
				'download' => $dn,
				'total'    => $dt,
				'percent'  => $percent
			), JSON_UNESCAPED_UNICODE));
			return 0;
		}
	));
	curl_exec($ch);
	$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	$err  = curl_error($ch);
	fclose($fp);
	if ($code < 200 || $code >= 400 || $err !== '') {
		@unlink($dest);
		return array('ok' => false, 'error' => $err !== '' ? $err : 'HTTP '.$code);
	}
	if (!is_file($dest) || filesize($dest) < 1024) {
		@unlink($dest);
		return array('ok' => false, 'error' => '下载文件过小，可能不是有效的升级包');
	}
	return array('ok' => true);
}

/* ================= 动作：版本检测 ================= */
function upd_action_check()
{
	$local  = upd_local_version();
	$latest = upd_fetch_latest();
	$probe  = upd_probe_zip();
	$local['time_text'] = $local['time'] > 0 ? date('Y-m-d', $local['time']) : '';
	if (!$latest['ok']) {
		upd_json(array(
			'ok'      => false,
			'message' => '无法获取 GitHub 最新版本信息',
			'local'   => $local,
			'network' => $probe,
			'errors'  => $latest['errors']
		));
	}
	$latestData = $latest['data'];
	upd_write_ver_cache($latestData);
	$latestData['time_text'] = $latestData['time'] > 0 ? date('Y-m-d', $latestData['time']) : '';
	$hasUpdate = ((int)$latestData['time'] !== (int)$local['time']);
	upd_json(array(
		'ok'        => true,
		'local'     => $local,
		'latest'    => $latestData,
		'hasUpdate' => $hasUpdate,
		'source'    => $latest['source'],
		'network'   => $probe,
		'errors'    => $latest['errors']
	));
}

/* ================= 动作：下载升级包 ================= */
function upd_action_download()
{
	global $updZip, $updDir, $updProgress, $updOfficialZip, $updMirrors;
	if (!upd_csrf_ok()) upd_fail('sea-19', 'CSRF 校验失败，请刷新页面重试');
	@set_time_limit(0);
	if (!upd_ensure_dir($updDir)) upd_fail('sea-11', 'data/update 目录不可写');
	@file_put_contents($updDir.'/.htaccess', "Require all denied\nDeny from all\n");
	@unlink($updProgress);

	$sources = upd_url_sources($updOfficialZip, $updMirrors);
	$errors  = array();
	for ($attempt = 1; $attempt <= 3; $attempt++) {
		$url = $sources[($attempt - 1) % count($sources)];
		@file_put_contents($updProgress, json_encode(array(
			'status'   => 'downloading',
			'url'      => $url,
			'percent'  => 0,
			'download' => 0,
			'total'    => 0,
			'attempt'  => $attempt
		), JSON_UNESCAPED_UNICODE));
		$res = upd_download_to($url, $updZip);
		if ($res['ok']) {
			$zip = new ZipArchive();
			$opened = ($zip->open($updZip) === true);
			$num = $opened ? $zip->numFiles : 0;
			if ($opened) $zip->close();
			if ($opened && $num > 0) {
				$size = filesize($updZip);
				@file_put_contents($updProgress, json_encode(array(
					'status' => 'done', 'percent' => 100, 'download' => $size, 'total' => $size, 'url' => $url
				), JSON_UNESCAPED_UNICODE));
				upd_json(array('ok' => true, 'source' => $url, 'size' => $size, 'size_text' => upd_size_text($size)));
			}
			@unlink($updZip);
			$res = array('ok' => false, 'error' => '下载内容不是有效的 ZIP 升级包');
		}
		$errors[] = '第 '.$attempt.' 次（'.$url.'）：'.$res['error'];
	}
	@file_put_contents($updProgress, json_encode(array('status' => 'error', 'percent' => 0, 'message' => '连续 3 次下载失败'), JSON_UNESCAPED_UNICODE));
	upd_json(array_merge(upd_error_payload('sea-20', implode('；', array_slice($errors, 0, 2)), array(
		'official' => $updOfficialZip,
		'mirrors'  => upd_url_sources($updOfficialZip, $updMirrors)
	)), array(
		'errors'   => $errors,
		'manual'   => 'data/update/update.zip'
	)));
}

/* ================= 动作：本地上传升级包 ================= */
function upd_action_upload()
{
	global $updZip, $updDir, $updProgress;
	if (!upd_csrf_ok()) upd_fail('sea-19', 'CSRF 校验失败，请刷新页面重试');
	if (!upd_ensure_dir($updDir)) upd_fail('sea-11', 'data/update 目录不可写');
	if (!isset($_FILES['file']) || !is_array($_FILES['file'])) upd_fail('sea-21', '未接收到上传文件');
	$f = $_FILES['file'];
	if (!empty($f['error'])) {
		$map = array(
			UPLOAD_ERR_INI_SIZE   => '文件超过服务器 upload_max_filesize 限制（'.ini_get('upload_max_filesize').'）',
			UPLOAD_ERR_FORM_SIZE  => '文件超过表单允许大小',
			UPLOAD_ERR_PARTIAL    => '文件仅上传了一部分，请重试',
			UPLOAD_ERR_NO_FILE    => '未选择文件',
			UPLOAD_ERR_NO_TMP_DIR => '服务器缺少临时目录',
			UPLOAD_ERR_CANT_WRITE => '服务器临时目录不可写',
			UPLOAD_ERR_EXTENSION  => '上传被 PHP 扩展拦截'
		);
		upd_fail('sea-21', isset($map[$f['error']]) ? $map[$f['error']] : '上传失败（错误码 '.$f['error'].'）');
	}
	if (!is_uploaded_file($f['tmp_name'])) upd_fail('sea-21', '上传文件校验失败');
	$size = @filesize($f['tmp_name']);
	if ($size <= 0) upd_fail('sea-21', '上传文件为空');
	$zip = new ZipArchive();
	if ($zip->open($f['tmp_name']) !== true) upd_fail('sea-12', '文件不是有效的 ZIP 升级包');
	$hasSql = false;
	for ($i = 0; $i < $zip->numFiles; $i++) {
		$name = str_replace('\\', '/', $zip->getNameIndex($i));
		if (preg_match('#(^|/)install/seacms\.sql$#i', $name)) { $hasSql = true; break; }
	}
	$zip->close();
	if (!$hasSql) upd_fail('sea-12', '升级包中未找到 install/seacms.sql，请确认下载的是完整升级包');
	if (!@move_uploaded_file($f['tmp_name'], $updZip)) upd_fail('sea-21', '升级包保存失败，请检查 data/update 目录权限');
	@file_put_contents($updProgress, json_encode(array('status' => 'done', 'percent' => 100, 'download' => $size, 'total' => $size, 'url' => '本地上传'), JSON_UNESCAPED_UNICODE));
	upd_json(array('ok' => true, 'size' => $size, 'size_text' => upd_size_text($size)));
}

/* ================= 动作：进度查询 ================= */
function upd_action_progress()
{
	global $updProgress;
	$data = array('status' => 'idle', 'percent' => 0, 'download' => 0, 'total' => 0);
	if (is_file($updProgress)) {
		$tmp = json_decode(@file_get_contents($updProgress), true);
		if (is_array($tmp)) $data = $tmp;
	}
	upd_json($data);
}

/* ================= 步骤日志收集 ================= */
function upd_emit($status, $msg, $extra = array())
{
	if (!isset($GLOBALS['upd_logs']) || !is_array($GLOBALS['upd_logs'])) $GLOBALS['upd_logs'] = array();
	$GLOBALS['upd_logs'][] = array_merge(array('status' => $status, 'msg' => $msg, 't' => date('H:i:s')), $extra);
	upd_job_log_append('['.$status.'] '.$msg);
}

/* ================= 文件规则 ================= */
function upd_should_skip($rel)
{
	$rel = ltrim(str_replace('\\', '/', $rel), '/');
	if ($rel === '') return true;
	if (preg_match('#(^|/)(\.git|\.github|\.workbuddy)(/|$)#', $rel)) return true;
	if (strpos($rel, '.DS_Store') !== false) return true;
	if (preg_match('#^templets/default(/|$)#i', $rel)) return true;
	if (preg_match('#^member/templets/default(/|$)#i', $rel)) return true;
	if ($rel === 'install/install_lock.txt') return true;
	if ($rel === 'js/play.js') return true;
	if ($rel === 'js/seajump.js') return true;
	return false;
}

function upd_map_rel($rel)
{
	global $updAdminDir;
	$rel = ltrim(str_replace('\\', '/', $rel), '/');
	if (preg_match('#^admin/#', $rel)) return $updAdminDir.'/'.substr($rel, 6);
	return $rel;
}

/* ================= 数据库结构升级 ================= */
function upd_map_table($name, $prefix)
{
	if (strpos($name, 'sea_') === 0) return $prefix.substr($name, 4);
	return $name;
}

function upd_effective_prefix($db, $prefix)
{
	if ($prefix !== '') return $prefix;
	$res = @$db->query("SHOW TABLES LIKE 'sea\\_admin'");
	if ($res instanceof mysqli_result) {
		$has = ($res->num_rows > 0);
		$res->free();
		if ($has) return 'sea_';
	}
	return '';
}

function upd_db_connect()
{
	global $cfg_dbhost, $cfg_dbuser, $cfg_dbpwd, $cfg_dbname, $cfg_dbport;
	if (!class_exists('mysqli')) return null;
	mysqli_report(MYSQLI_REPORT_OFF);
	$port = (int)($cfg_dbport ? $cfg_dbport : 3306);
	$db = @new mysqli($cfg_dbhost, $cfg_dbuser, $cfg_dbpwd, $cfg_dbname, $port);
	if ($db->connect_errno) return null;
	@$db->set_charset('utf8mb4');
	// 保留非严格模式兼容旧版空字符串写入数值列；启用 ONLY_FULL_GROUP_BY 暴露非法分组查询
	@$db->query("SET sql_mode='ONLY_FULL_GROUP_BY,NO_ENGINE_SUBSTITUTION'");
	return $db;
}

function upd_split_defs($body)
{
	$out = array();
	$buf = '';
	$depth = 0;
	$quote = null;
	$len = strlen($body);
	for ($i = 0; $i < $len; $i++) {
		$c = $body[$i];
		if ($quote !== null) {
			$buf .= $c;
			if ($c === '\\' && $i + 1 < $len) {
				$buf .= $body[++$i];
			} elseif ($c === $quote) {
				$quote = null;
			}
			continue;
		}
		if ($c === "'" || $c === '"') {
			$quote = $c;
			$buf .= $c;
			continue;
		}
		if ($c === '(') $depth++;
		if ($c === ')') $depth--;
		if ($c === ',' && $depth === 0) {
			$out[] = trim($buf);
			$buf = '';
			continue;
		}
		$buf .= $c;
	}
	if (trim($buf) !== '') $out[] = trim($buf);
	return $out;
}

function upd_parse_schema($sql, $prefix = '')
{
	$tables = array();
	if (preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([a-zA-Z0-9_]+)`?\s*\((.*?)\)\s*(ENGINE=[^;]*);/is', $sql, $m, PREG_SET_ORDER)) {
		foreach ($m as $one) {
			$sourceName = $one[1];
			$targetName = upd_map_table($sourceName, $prefix);
			$raw = $one[0];
			if ($targetName !== $sourceName) {
				$raw = preg_replace(
					'/^(\s*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?)'.preg_quote($sourceName, '/').'(`?)/i',
					'${1}'.$targetName.'${2}',
					$raw,
					1
				);
			}
			$tables[$targetName] = array(
				'name'    => $targetName,
				'defs'    => upd_split_defs($one[2]),
				'options' => trim($one[3]),
				'raw'     => $raw
			);
		}
	}
	return $tables;
}

function upd_parse_column($def)
{
	if (preg_match('/^`([^`]+)`\s+(.+)$/s', $def, $m)) {
		return array('name' => $m[1], 'def' => trim($m[2]));
	}
	return null;
}

function upd_col_type($def)
{
	if (preg_match('/^([a-zA-Z]+(?:\s*\([^)]*\))?(?:\s+unsigned)?(?:\s+zerofill)?)/i', $def, $m)) {
		return strtolower(preg_replace('/\s+/', ' ', trim($m[1])));
	}
	return '';
}

function upd_normalize_type($type)
{
	$type = strtolower(preg_replace('/\s+/', ' ', trim($type)));
	$type = preg_replace('/\(\s+/', '(', $type);
	$type = preg_replace('/\s+\)/', ')', $type);
	// MySQL 8.0.19+ 不再保留整数显示宽度，比较前统一去掉，避免每次升级重复 MODIFY
	$type = preg_replace('/^(tinyint|smallint|mediumint|int|integer|bigint)\(\d+\)/', '$1', $type);
	return trim($type);
}

function upd_norm_cols($cols)
{
	$out = array();
	foreach (explode(',', $cols) as $c) {
		$c = trim($c);
		$c = preg_replace('/\(\s*\d+\s*\)\s*$/', '', $c);
		$c = preg_replace('/\s+(ASC|DESC)$/i', '', $c);
		$c = trim($c, "` \t");
		if ($c !== '') $out[] = $c;
	}
	return $out;
}

function upd_index_sig_cols($cols)
{
	$out = array();
	foreach (explode(',', $cols) as $c) {
		$c = trim($c);
		$c = preg_replace('/\s+(ASC|DESC)$/i', '', $c);
		$c = str_replace('`', '', $c);
		$c = strtolower(preg_replace('/\s+/', '', $c));
		if ($c !== '') $out[] = $c;
	}
	return $out;
}

function upd_index_raw_cols($cols)
{
	$out = array();
	foreach (explode(',', $cols) as $c) {
		$c = trim($c);
		$c = preg_replace('/\s+(ASC|DESC)$/i', '', $c);
		$c = str_replace('`', '', $c);
		if ($c === '') continue;
		if (preg_match('/^([a-zA-Z0-9_]+)\s*(\(\s*\d+\s*\))?$/', $c, $m)) {
			$out[] = '`'.$m[1].'`'.(isset($m[2]) ? preg_replace('/\s+/', '', $m[2]) : '');
		} else {
			$out[] = '`'.trim($c).'`';
		}
	}
	return $out;
}

function upd_parse_index($def)
{
	if (preg_match('/^PRIMARY\s+KEY\s*\((.*)\)$/is', $def, $m)) {
		return array(
			'name'     => 'PRIMARY',
			'unique'   => true,
			'kind'     => 'PRIMARY',
			'cols'     => upd_norm_cols($m[1]),
			'raw_cols' => upd_index_raw_cols($m[1]),
			'sig'      => upd_index_sig_cols($m[1])
		);
	}
	if (preg_match('/^(UNIQUE|FULLTEXT|SPATIAL)?\s*KEY\s+`([^`]+)`\s*\((.*?)\)(\s+USING\s+\w+)?$/is', $def, $m)) {
		return array(
			'name'     => $m[2],
			'unique'   => (strtoupper($m[1]) === 'UNIQUE'),
			'kind'     => strtoupper($m[1]),
			'cols'     => upd_norm_cols($m[3]),
			'raw_cols' => upd_index_raw_cols($m[3]),
			'sig'      => upd_index_sig_cols($m[3])
		);
	}
	return null;
}

function upd_type_family($type)
{
	$type = upd_normalize_type($type);
	$textRank = array('tinytext' => 1, 'text' => 2, 'mediumtext' => 3, 'longtext' => 4);
	if (isset($textRank[$type])) return array('text', $textRank[$type]);
	if (preg_match('/^(var)?char\((\d+)\)/', $type, $m)) {
		return array('char', (int)$m[2]);
	}
	$base = strtolower(preg_replace('/[\s(].*$/', '', $type));
	$intRank = array('tinyint' => 1, 'smallint' => 2, 'mediumint' => 3, 'int' => 4, 'integer' => 4, 'bigint' => 5);
	if (isset($intRank[$base])) return array('int', $intRank[$base]);
	return null;
}

function upd_string_byte_capacity($type)
{
	$type = upd_normalize_type($type);
	if (preg_match('/^(?:var)?char\((\d+)\)/', $type, $m)) {
		/* utf8mb4 每字符最多占 4 字节，按保守上限估算容量 */
		return (int)$m[1] * 4;
	}
	$map = array('tinytext' => 255, 'text' => 65535, 'mediumtext' => 16777215, 'longtext' => 4294967295);
	return isset($map[$type]) ? $map[$type] : null;
}

function upd_is_downgrade($oldType, $newType)
{
	$a = upd_type_family($oldType);
	$b = upd_type_family($newType);
	if (!$a || !$b) return false;
	if ($a[0] === $b[0]) return $b[1] < $a[1];
	$oldString = ($a[0] === 'char' || $a[0] === 'text');
	$newString = ($b[0] === 'char' || $b[0] === 'text');
	if ($oldString && $newString) {
		$oldCap = upd_string_byte_capacity($oldType);
		$newCap = upd_string_byte_capacity($newType);
		return $oldCap !== null && $newCap !== null && $newCap < $oldCap;
	}
	return false;
}

function upd_column_fits_new_type($db, $tableName, $colName, $newType)
{
	$type = upd_normalize_type($newType);
	$tableSql = '`'.str_replace('`', '``', $tableName).'`';
	$colSql = '`'.str_replace('`', '``', $colName).'`';
	if (preg_match('/^(?:var)?char\((\d+)\)/', $type, $m)) {
		$res = @$db->query("SELECT MAX(CHAR_LENGTH(".$colSql.")) AS mx FROM ".$tableSql);
		if (!($res instanceof mysqli_result)) return false;
		$row = $res->fetch_row();
		$res->free();
		$max = (isset($row[0]) && $row[0] !== null) ? intval($row[0]) : 0;
		return $max <= (int)$m[1];
	}
	$map = array('tinytext' => 255, 'text' => 65535, 'mediumtext' => 16777215, 'longtext' => 4294967295);
	if (isset($map[$type])) {
		$res = @$db->query("SELECT MAX(LENGTH(".$colSql.")) AS mx FROM ".$tableSql);
		if (!($res instanceof mysqli_result)) return false;
		$row = $res->fetch_row();
		$res->free();
		$max = (isset($row[0]) && $row[0] !== null) ? intval($row[0]) : 0;
		return $max <= $map[$type];
	}
	return true;
}

function upd_duplicate_groups($db, $tableName, $columns, $includeNulls = false)
{
	$tableSql = '`'.str_replace('`', '``', $tableName).'`';
	$columnSql = implode(',', array_map(function ($col) {
		return '`'.str_replace('`', '``', $col).'`';
	}, $columns));
	$where = '';
	if (!$includeNulls) {
		$notNull = array_map(function ($col) {
			return '`'.str_replace('`', '``', $col).'` IS NOT NULL';
		}, $columns);
		$where = ' WHERE '.implode(' AND ', $notNull);
	}
	$sql = "SELECT COUNT(*) FROM (SELECT {$columnSql} FROM {$tableSql}{$where} GROUP BY {$columnSql} HAVING COUNT(*)>1) AS `upd_duplicate_groups`";
	$res = @$db->query($sql);
	if (!($res instanceof mysqli_result)) {
		throw new RuntimeException('检查表 '.$tableName.' 重复数据失败：'.$db->error);
	}
	$row = $res->fetch_row();
	$res->free();
	return intval($row[0] ?? 0);
}

function upd_preflight_unique_indexes($db, $schema, $existing)
{
	$issues = array();
	foreach ($schema as $tableName => $table) {
		if (!isset($existing[$tableName])) continue;
		$tn = $db->real_escape_string($tableName);
		$oldCols = array();
		$res = @$db->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".$tn."'");
		if ($res instanceof mysqli_result) {
			while ($row = $res->fetch_assoc()) $oldCols[strtolower($row['COLUMN_NAME'])] = true;
			$res->free();
		}
		$oldIdx = array();
		$res = @$db->query("SELECT INDEX_NAME,NON_UNIQUE,GROUP_CONCAT(CONCAT(LOWER(COLUMN_NAME),IF(SUB_PART IS NULL,'',CONCAT('(',SUB_PART,')'))) ORDER BY SEQ_IN_INDEX) AS cols FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".$tn."' GROUP BY INDEX_NAME,NON_UNIQUE");
		if ($res instanceof mysqli_result) {
			while ($row = $res->fetch_assoc()) {
				$oldIdx[strtoupper($row['INDEX_NAME'])] = array(
					'cols' => strtolower($row['cols']),
					'unique' => intval($row['NON_UNIQUE']) === 0
				);
			}
			$res->free();
		}
		foreach ($table['defs'] as $def) {
			$idx = upd_parse_index($def);
			if (!$idx || !$idx['unique'] || empty($idx['cols'])) continue;
			foreach ($idx['raw_cols'] as $rawCol) {
				if (preg_match('/\(\s*\d+\s*\)$/', $rawCol)) continue 2;
			}
			$columns = array_map('strtolower', $idx['cols']);
			if (array_diff($columns, array_keys($oldCols))) continue;
			$key = strtoupper($idx['name']);
			$newCompareCols = strtolower(str_replace('`', '', implode(',', $idx['raw_cols'])));
			$needsUnique = !isset($oldIdx[$key])
				|| !$oldIdx[$key]['unique']
				|| $oldIdx[$key]['cols'] !== $newCompareCols;
			if (!$needsUnique) continue;
			$groups = upd_duplicate_groups($db, $tableName, $columns, $idx['name'] === 'PRIMARY');
			if ($groups > 0) $issues[] = $tableName.'.'.$idx['name'].' 有 '.$groups.' 组重复键';
		}
	}
	return $issues;
}

/* ================= 重复唯一键自动修复 ================= */
function upd_parse_default($def)
{
	/* 去掉 COMMENT 内容，避免注释中的 default 字样干扰判断 */
	$clean = preg_replace("/\s+COMMENT\s+'(?:[^'\\\\]|\\\\.)*'/i", '', $def);
	if (!preg_match('/\bDEFAULT\s+(\'(?:[^\'\\\\]|\\\\.)*\'|[^\s,]+)/i', $clean, $m)) {
		return array('has' => false, 'value' => null);
	}
	$v = $m[1];
	if ($v !== '' && $v[0] === "'") {
		$v = substr($v, 1, -1);
		$v = str_replace(array("\\'", '\\\\'), array("'", '\\'), $v);
		return array('has' => true, 'value' => $v);
	}
	if (strtoupper($v) === 'NULL') {
		return array('has' => true, 'value' => null);
	}
	return array('has' => true, 'value' => $v);
}

function upd_old_index_map($db, $tableName)
{
	$tn = $db->real_escape_string($tableName);
	$out = array();
	$res = @$db->query("SELECT INDEX_NAME,NON_UNIQUE,GROUP_CONCAT(CONCAT(LOWER(COLUMN_NAME),IF(SUB_PART IS NULL,'',CONCAT('(',SUB_PART,')'))) ORDER BY SEQ_IN_INDEX) AS cols FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".$tn."' GROUP BY INDEX_NAME,NON_UNIQUE");
	if ($res instanceof mysqli_result) {
		while ($row = $res->fetch_assoc()) {
			$out[strtoupper($row['INDEX_NAME'])] = array(
				'cols' => strtolower($row['cols']),
				'unique' => intval($row['NON_UNIQUE']) === 0
			);
		}
		$res->free();
	}
	return $out;
}

function upd_old_columns_map($db, $tableName)
{
	$tn = $db->real_escape_string($tableName);
	$out = array();
	$res = @$db->query("SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".$tn."' ORDER BY ORDINAL_POSITION");
	if ($res instanceof mysqli_result) {
		while ($row = $res->fetch_assoc()) $out[strtolower($row['COLUMN_NAME'])] = $row;
		$res->free();
	}
	return $out;
}

function upd_table_pk_column($db, $tableName)
{
	$tn = $db->real_escape_string($tableName);
	$res = @$db->query("SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".$tn."' AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX");
	if (!($res instanceof mysqli_result)) return null;
	$cols = array();
	while ($row = $res->fetch_row()) $cols[] = $row[0];
	$res->free();
	return count($cols) === 1 ? $cols[0] : null;
}

function upd_new_column_effective_value($def)
{
	$nullable = !preg_match('/\bNOT\s+NULL\b/i', $def);
	$d = upd_parse_default($def);
	if ($d['has']) return $d['value'];
	if ($nullable) return null;
	$type = upd_normalize_type(upd_col_type($def));
	if (preg_match('/^(tinyint|smallint|mediumint|int|integer|bigint|decimal|numeric|float|double|real|bit|bool|boolean|year)\b/', $type)) return '0';
	if (preg_match('/^enum\(\s*\'((?:[^\'\\\\]|\\\\.)*)\'/i', $type, $m)) {
		return str_replace(array("\\'", '\\\\'), array("'", '\\'), $m[1]);
	}
	if (preg_match('/^(datetime|timestamp)\b/', $type)) return '0000-00-00 00:00:00';
	if (preg_match('/^date\b/', $type)) return '0000-00-00';
	if (preg_match('/^time\b/', $type)) return '00:00:00';
	return '';
}

function upd_column_char_length($def)
{
	$type = upd_normalize_type(upd_col_type($def));
	if (preg_match('/^(?:var)?char\((\d+)\)/', $type, $m)) return (int)$m[1];
	$map = array('tinytext' => 255, 'text' => 65535, 'mediumtext' => 16777215, 'longtext' => 4294967295);
	return isset($map[$type]) ? $map[$type] : null;
}

function upd_sql_quote($db, $value)
{
	return "'".$db->real_escape_string((string)$value)."'";
}

function upd_unique_conflict_count($db, $tableName, $parts, $includeNulls = false)
{
	$tblSql = '`'.str_replace('`', '``', $tableName).'`';
	$exprs = array();
	$notNull = array();
	foreach ($parts as $p) {
		$c = '`'.str_replace('`', '``', $p['name']).'`';
		$exprs[] = $p['prefix'] !== null ? 'LEFT('.$c.','.(int)$p['prefix'].')' : $c;
		$notNull[] = $c.' IS NOT NULL';
	}
	$where = $includeNulls ? '' : ' WHERE '.implode(' AND ', $notNull);
	$sql = 'SELECT COUNT(*) FROM (SELECT '.implode(',', $exprs).' FROM '.$tblSql.$where.' GROUP BY '.implode(',', $exprs).' HAVING COUNT(*)>1) AS `upd_conflict`';
	$res = @$db->query($sql);
	if (!($res instanceof mysqli_result)) return 0;
	$row = $res->fetch_row();
	$res->free();
	return intval($row[0] ?? 0);
}

function upd_repair_ensure_column($db, $tableName, $table, $colDef, &$oldCols)
{
	$lc = strtolower($colDef['name']);
	if (isset($oldCols[$lc])) return true;
	$order = array();
	foreach ($table['defs'] as $def) {
		$c = upd_parse_column($def);
		if ($c) $order[] = strtolower($c['name']);
	}
	$pos = array_search($lc, $order, true);
	$prevCol = null;
	for ($i = ($pos === false ? count($order) : $pos) - 1; $i >= 0; $i--) {
		if (isset($oldCols[$order[$i]])) { $prevCol = $oldCols[$order[$i]]['COLUMN_NAME']; break; }
	}
	$sql = 'ALTER TABLE `'.str_replace('`', '``', $tableName).'` ADD COLUMN `'.str_replace('`', '``', $colDef['name']).'` '.$colDef['def']
		.($prevCol !== null ? ' AFTER `'.str_replace('`', '``', $prevCol).'`' : ' FIRST');
	if (!$db->query($sql)) {
		upd_emit('warn', '表 '.$tableName.' 自动补齐列 '.$colDef['name'].' 失败：'.$db->error);
		return false;
	}
	$oldCols[$lc] = array(
		'COLUMN_NAME' => $colDef['name'],
		'COLUMN_TYPE' => upd_col_type($colDef['def']),
		'IS_NULLABLE' => preg_match('/\bNOT\s+NULL\b/i', $colDef['def']) ? 'NO' : 'YES',
		'COLUMN_DEFAULT' => null,
		'EXTRA' => ''
	);
	return true;
}

function upd_repair_single_column_unique($db, $tableName, $colInfo, $prefixLen)
{
	$col = $colInfo['COLUMN_NAME'];
	$tblSql = '`'.str_replace('`', '``', $tableName).'`';
	$colSql = '`'.str_replace('`', '``', $col).'`';
	$pkName = upd_table_pk_column($db, $tableName);
	if ($pkName === null) return 0;
	$pkSql = '`'.str_replace('`', '``', $pkName).'`';
	$type = upd_normalize_type($colInfo['COLUMN_TYPE']);
	$maxLen = $prefixLen !== null ? (int)$prefixLen : 0;
	if ($maxLen <= 0) {
		if (preg_match('/^(?:var)?char\((\d+)\)/i', $type, $m)) {
			$maxLen = (int)$m[1];
		} elseif (preg_match('/^(tinytext|text|mediumtext|longtext)$/i', $type, $m)) {
			$map = array('tinytext' => 255, 'text' => 65535, 'mediumtext' => 16777215, 'longtext' => 4294967295);
			$maxLen = $map[strtolower($m[1])];
		} else {
			$maxLen = 191;
		}
	}
	$nullable = (strtoupper((string)$colInfo['IS_NULLABLE']) === 'YES');
	$keyExpr = $prefixLen !== null ? 'LEFT('.$colSql.','.(int)$prefixLen.')' : $colSql;
	$fixed = 0;
	$guard = 0;
	while ($guard < 500) {
		$guard++;
		$res = @$db->query("SELECT ".$keyExpr." AS k, COUNT(*) AS c FROM ".$tblSql." WHERE ".$colSql." IS NOT NULL GROUP BY ".$keyExpr." HAVING c > 1 LIMIT 50");
		if (!($res instanceof mysqli_result)) break;
		$keys = array();
		while ($r = $res->fetch_assoc()) $keys[] = (string)$r['k'];
		$res->free();
		if (empty($keys)) break;
		$progress = false;
		foreach ($keys as $k) {
			$cond = $keyExpr.' = '.upd_sql_quote($db, $k);
			$rr = @$db->query("SELECT ".$pkSql." AS pk, ".$colSql." AS v FROM ".$tblSql." WHERE ".$cond." ORDER BY ".$pkSql." ASC LIMIT 500");
			if (!($rr instanceof mysqli_result)) continue;
			$rows = array();
			while ($x = $rr->fetch_assoc()) $rows[] = $x;
			$rr->free();
			$first = true;
			foreach ($rows as $row) {
				if ($first) { $first = false; continue; }
				$val = (string)$row['v'];
				$pkVal = $row['pk'];
				$pkCond = is_numeric($pkVal) ? (string)$pkVal : upd_sql_quote($db, $pkVal);
				if ($nullable && trim($val) === '') {
					if ($db->query("UPDATE ".$tblSql." SET ".$colSql." = NULL WHERE ".$pkSql." = ".$pkCond)) {
						$fixed++;
						$progress = true;
					}
					continue;
				}
				$base = trim($val) === '' ? 'dup' : $val;
				$suffix = '_'.$pkVal;
				$candidate = $base;
				for ($try = 1; $try <= 1000; $try++) {
					$suf = $try === 1 ? $suffix : $suffix.'_'.$try;
					$keep = $maxLen - strlen($suf);
					if ($keep < 1) $keep = 1;
					$head = function_exists('mb_substr') ? mb_substr($base, 0, $keep, 'UTF-8') : substr($base, 0, $keep);
					$candidate = $head.$suf;
					$chk = @$db->query("SELECT 1 FROM ".$tblSql." WHERE ".$keyExpr." = ".upd_sql_quote($db, $candidate)." AND ".$pkSql." <> ".$pkCond." LIMIT 1");
					$exists = ($chk instanceof mysqli_result) && $chk->num_rows > 0;
					if ($chk instanceof mysqli_result) $chk->free();
					if (!$exists) break;
				}
				if ($db->query("UPDATE ".$tblSql." SET ".$colSql." = ".upd_sql_quote($db, $candidate)." WHERE ".$pkSql." = ".$pkCond)) {
					$fixed++;
					$progress = true;
				}
			}
		}
		if (!$progress) break;
	}
	return $fixed;
}

function upd_repair_multi_column_unique_delete($db, $tableName, $parts)
{
	$pkName = upd_table_pk_column($db, $tableName);
	if ($pkName === null) return 0;
	$tblSql = '`'.str_replace('`', '``', $tableName).'`';
	$pkSql = '`'.str_replace('`', '``', $pkName).'`';
	$joins = array();
	$notNull = array();
	foreach ($parts as $p) {
		$c = '`'.str_replace('`', '``', $p['name']).'`';
		$expr = $p['prefix'] !== null ? 'LEFT('.$c.','.(int)$p['prefix'].')' : $c;
		$joins[] = 'a.'.$expr.' = b.'.$expr;
		$notNull[] = 'a.'.$c.' IS NOT NULL';
	}
	$sql = 'DELETE a FROM '.$tblSql.' a INNER JOIN '.$tblSql.' b ON '.implode(' AND ', $joins)
		.' AND a.'.$pkSql.' > b.'.$pkSql
		.' WHERE '.implode(' AND ', $notNull);
	if (!$db->query($sql)) return 0;
	return max(0, (int)$db->affected_rows);
}

function upd_repair_backfill_unique_column($db, $tableName, $colDef)
{
	$tblSql = '`'.str_replace('`', '``', $tableName).'`';
	$colSql = '`'.str_replace('`', '``', $colDef['name']).'`';
	$type = upd_normalize_type(upd_col_type($colDef['def']));
	$isString = (bool)preg_match('/^(?:var)?char|text/i', $type);
	$db->query("SET @upd_legacy_seq := 0");
	if ($isString) {
		$maxLen = upd_column_char_length($colDef['def']);
		if ($maxLen === null) $maxLen = 191;
		$prefix = $maxLen >= 12 ? 'legacy_' : 'l';
		$sql = "UPDATE ".$tblSql." SET ".$colSql." = CONCAT('".$prefix."', (@upd_legacy_seq := @upd_legacy_seq + 1))";
	} else {
		$sql = "UPDATE ".$tblSql." SET ".$colSql." = (@upd_legacy_seq := @upd_legacy_seq + 1)";
	}
	if ($db->query($sql)) return max(0, (int)$db->affected_rows);
	return 0;
}

function upd_repair_duplicate_unique_indexes($db, $schema, $existing)
{
	$totalFixed = 0;
	foreach ($schema as $tableName => $table) {
		if (!isset($existing[$tableName])) continue;
		$oldIdx = upd_old_index_map($db, $tableName);
		$oldCols = upd_old_columns_map($db, $tableName);
		if (empty($oldCols)) continue;
		$colDefs = array();
		foreach ($table['defs'] as $def) {
			$c = upd_parse_column($def);
			if ($c) $colDefs[strtolower($c['name'])] = $c;
		}
		foreach ($table['defs'] as $def) {
			$idx = upd_parse_index($def);
			if (!$idx || !$idx['unique'] || empty($idx['cols'])) continue;
			$key = strtoupper($idx['name']);
			$newCompareCols = strtolower(str_replace('`', '', implode(',', $idx['raw_cols'])));
			$needsUnique = !isset($oldIdx[$key])
				|| !$oldIdx[$key]['unique']
				|| $oldIdx[$key]['cols'] !== $newCompareCols;
			if (!$needsUnique) continue;

			$parts = array();
			$skip = false;
			foreach ($idx['cols'] as $i => $cname) {
				$lc = strtolower($cname);
				$raw = isset($idx['raw_cols'][$i]) ? $idx['raw_cols'][$i] : '';
				$prefixLen = null;
				if (preg_match('/\(\s*(\d+)\s*\)$/', $raw, $pm)) $prefixLen = (int)$pm[1];
				if (isset($oldCols[$lc])) {
					$parts[] = array('name' => $oldCols[$lc]['COLUMN_NAME'], 'existing' => true, 'prefix' => $prefixLen);
				} else {
					if (!isset($colDefs[$lc])) { $skip = true; break; }
					$cd = $colDefs[$lc];
					if (stripos($cd['def'], 'auto_increment') !== false) { $skip = true; break; }
					$eff = upd_new_column_effective_value($cd['def']);
					if ($eff === null) { $skip = true; break; }
					$parts[] = array('name' => $cd['name'], 'existing' => false, 'prefix' => $prefixLen);
				}
			}
			if ($skip || empty($parts)) continue;

			/* 先补齐唯一索引涉及的新增列，便于检测与回填 */
			foreach ($parts as $pi => $p) {
				if ($p['existing']) continue;
				$cd = $colDefs[strtolower($p['name'])];
				if (!upd_repair_ensure_column($db, $tableName, $table, $cd, $oldCols)) {
					$skip = true;
					break;
				}
			}
			if ($skip) continue;

			$groups = upd_unique_conflict_count($db, $tableName, $parts, $idx['name'] === 'PRIMARY');
			if ($groups <= 0) continue;

			$fixed = 0;
			$newPart = null;
			foreach ($parts as $p) {
				if (!$p['existing']) { $newPart = $p; break; }
			}
			if ($newPart !== null) {
				$cd = $colDefs[strtolower($newPart['name'])];
				$fixed = upd_repair_backfill_unique_column($db, $tableName, $cd);
				if ($fixed > 0) {
					upd_emit('warn', '表 '.$tableName.' 的唯一索引 '.$idx['name'].' 存在重复数据，已为新增列 '.$newPart['name'].' 回填唯一值（'.$fixed.' 行）');
				}
			} elseif (count($parts) === 1) {
				$p = $parts[0];
				$fixed = upd_repair_single_column_unique($db, $tableName, $oldCols[strtolower($p['name'])], $p['prefix']);
				if ($fixed > 0) {
					upd_emit('warn', '表 '.$tableName.' 的唯一索引 '.$idx['name'].' 存在重复数据，已自动修复 '.$p['name'].'（'.$fixed.' 行）');
				}
			} else {
				$fixed = upd_repair_multi_column_unique_delete($db, $tableName, $parts);
				if ($fixed > 0) {
					upd_emit('warn', '表 '.$tableName.' 的唯一索引 '.$idx['name'].' 存在重复数据，已自动删除重复行（'.$fixed.' 行）');
				}
			}
			$totalFixed += $fixed;
		}
	}
	return $totalFixed;
}

function upd_apply_schema($sql)
{
	global $cfg_dbprefix;
	$db = upd_db_connect();
	if (!$db) return array(null, '数据库连接失败，请检查 data/common.inc.php');
	$prefix = upd_effective_prefix($db, isset($cfg_dbprefix) ? (string)$cfg_dbprefix : '');
	$schema = upd_parse_schema($sql, $prefix);
	if (empty($schema)) return array(null, '未能从 install/seacms.sql 解析出建表语句');

	$stats = array('created' => 0, 'altered' => 0, 'cols_add' => 0, 'cols_mod' => 0, 'idx_add' => 0, 'idx_fix' => 0, 'skipped' => 0, 'optimized' => 0, 'errors' => array());
	$existing = array();
	$res = $db->query("SELECT TABLE_NAME,ENGINE,TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()");
	if (!$res) {
		$db->close();
		return array(null, '读取数据库表列表失败：'.$db->error);
	}
	while ($row = $res->fetch_assoc()) $existing[$row['TABLE_NAME']] = $row;
	$res->free();

	try {
		/* 自动修复旧数据中会导致唯一索引创建失败的重复值（空串、重复键、新增唯一列等） */
		$repairedRows = upd_repair_duplicate_unique_indexes($db, $schema, $existing);
		if ($repairedRows > 0) {
			upd_emit('warn', '已自动修复旧数据重复值共 '.$repairedRows.' 处，继续执行升级');
		}
		$uniqueIssues = upd_preflight_unique_indexes($db, $schema, $existing);
	} catch (Throwable $e) {
		$db->close();
		return array(null, $e->getMessage());
	}
	if ($uniqueIssues) {
		$db->close();
		return array($stats, '唯一索引预检查未通过，尚未修改表结构：'.implode('；', $uniqueIssues).'。自动修复后仍存在重复数据（可能缺少主键或修复失败），请先备份并定向清理重复数据。');
	}

	foreach ($schema as $tableName => $table) {
		$tn = $db->real_escape_string($tableName);
		$createSql = preg_replace('/ENGINE=\w+/i', 'ENGINE=InnoDB', $table['raw']);
		$createSql = preg_replace('/DEFAULT\s+CHARSET=\w+(\s+COLLATE=\w+)?/i', 'DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', $createSql);

		if (!isset($existing[$tableName])) {
			if ($db->query($createSql)) {
				$stats['created']++;
				upd_emit('success', '已创建新表 '.$tableName);
			} else {
				$stats['errors'][] = $tableName.' 建表失败：'.$db->error;
				upd_emit('error', $tableName.' 建表失败：'.$db->error);
			}
			continue;
		}

		$clauses = array();
		$changed = false;

		/* 列对比 */
		$oldCols = array();
		$r = $db->query("SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".$tn."' ORDER BY ORDINAL_POSITION");
		if ($r) {
			while ($c = $r->fetch_assoc()) $oldCols[strtolower($c['COLUMN_NAME'])] = $c;
		}
		$prev = null;
		foreach ($table['defs'] as $def) {
			$col = upd_parse_column($def);
			if (!$col) continue;
			$name = $col['name'];
			$key = strtolower($name);
			if (!isset($oldCols[$key])) {
				$clause = 'ADD COLUMN `'.$name.'` '.$col['def'].($prev !== null ? ' AFTER `'.$prev.'`' : ' FIRST');
				$clauses[] = $clause;
				$stats['cols_add']++;
				$changed = true;
			} else {
				$oc = $oldCols[$key];
				$newType = upd_normalize_type(upd_col_type($col['def']));
				$oldType = upd_normalize_type($oc['COLUMN_TYPE']);
				$newNull = preg_match('/\bNOT\s+NULL\b/i', $col['def']) ? 'NO' : 'YES';
				$newAuto = stripos($col['def'], 'auto_increment') !== false;
				$oldAuto = stripos($oc['EXTRA'], 'auto_increment') !== false;
				$typeDiff = ($newType !== $oldType);
				if ($typeDiff && upd_is_downgrade($oldType, $newType)) {
					if (!upd_column_fits_new_type($db, $tableName, $name, $newType)) {
						$stats['skipped']++;
						upd_emit('warn', '表 '.$tableName.' 字段 '.$name.' 本地类型更大且现有数据超出新类型容量，已跳过修改以免数据截断');
						$prev = $name;
						continue;
					}
					upd_emit('warn', '表 '.$tableName.' 字段 '.$name.' 类型容量收紧，已校验现有数据长度未超出新类型，继续执行修改');
				}
				if ($typeDiff || $newNull !== $oc['IS_NULLABLE'] || $newAuto !== $oldAuto) {
					$clauses[] = 'MODIFY COLUMN `'.$name.'` '.$col['def'];
					$stats['cols_mod']++;
					$changed = true;
				}
			}
			$prev = $name;
		}

		/* 索引对比 */
		$oldIdx = array();
		$r = $db->query("SELECT INDEX_NAME,NON_UNIQUE,GROUP_CONCAT(CONCAT(LOWER(COLUMN_NAME),IF(SUB_PART IS NULL,'',CONCAT('(',SUB_PART,')'))) ORDER BY SEQ_IN_INDEX) cols FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".$tn."' GROUP BY INDEX_NAME,NON_UNIQUE");
		if ($r) {
			while ($i = $r->fetch_assoc()) {
				$oldIdx[strtoupper($i['INDEX_NAME'])] = array(
					'cols' => strtolower($i['cols']),
					'unique' => intval($i['NON_UNIQUE']) === 0
				);
			}
		}
		foreach ($table['defs'] as $def) {
			$idx = upd_parse_index($def);
			if (!$idx) continue;
			$idxKey = strtoupper($idx['name']);
			$cols = implode(',', $idx['raw_cols']);
			$newCols = implode(',', $idx['raw_cols']);
			$newCompareCols = strtolower(str_replace('`', '', $newCols));
			$needsRebuild = isset($oldIdx[$idxKey]) && (
				$oldIdx[$idxKey]['cols'] !== $newCompareCols
				|| $idx['unique'] !== $oldIdx[$idxKey]['unique']
			);
			if (!isset($oldIdx[$idxKey])) {
				if ($idx['name'] === 'PRIMARY') {
					$clauses[] = 'ADD PRIMARY KEY ('.$cols.')';
				} elseif ($idx['kind'] === 'FULLTEXT' || $idx['kind'] === 'SPATIAL') {
					$clauses[] = 'ADD '.$idx['kind'].' KEY `'.$idx['name'].'` ('.$cols.')';
				} else {
					$clauses[] = 'ADD '.($idx['unique'] ? 'UNIQUE ' : '').'KEY `'.$idx['name'].'` ('.$cols.')';
				}
				$stats['idx_add']++;
				$changed = true;
			} elseif ($needsRebuild) {
				if (!empty($idx['cols'])) {
					if ($idx['name'] === 'PRIMARY') {
						$clauses[] = 'DROP PRIMARY KEY';
						$clauses[] = 'ADD PRIMARY KEY ('.$cols.')';
					} else {
						$clauses[] = 'DROP INDEX `'.$idx['name'].'`';
						if ($idx['kind'] === 'FULLTEXT' || $idx['kind'] === 'SPATIAL') {
							$clauses[] = 'ADD '.$idx['kind'].' KEY `'.$idx['name'].'` ('.$cols.')';
						} else {
							$clauses[] = 'ADD '.($idx['unique'] ? 'UNIQUE ' : '').'KEY `'.$idx['name'].'` ('.$cols.')';
						}
					}
					$stats['idx_fix']++;
					$changed = true;
				}
			}
		}

		/* 引擎与字符集 */
		$needConvert = (strcasecmp((string)$existing[$tableName]['TABLE_COLLATION'], 'utf8mb4_unicode_ci') !== 0);
		$engineDiff = (strcasecmp((string)$existing[$tableName]['ENGINE'], 'InnoDB') !== 0);
		if ($needConvert || $engineDiff || !empty($clauses)) {
			if ($needConvert) {
				$clauses[] = 'CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
				if ($engineDiff) {
					$clauses[] = 'ENGINE=InnoDB';
				}
			} else {
				$clauses[] = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_unicode_ci';
			}
		}

		if (!empty($clauses)) {
			$alterSql = 'ALTER TABLE `'.$tableName.'` '.implode(', ', $clauses);
			if ($db->query($alterSql)) {
				$stats['altered']++;
				$changed = true;
				upd_emit('success', '表 '.$tableName.' 结构已更新');
			} else {
				$stats['errors'][] = $tableName.' 升级失败：'.$db->error;
				upd_emit('error', $tableName.' 升级失败：'.$db->error);
			}
		}
		if ($changed) {
			$db->query('OPTIMIZE TABLE `'.$tableName.'`');
			$stats['optimized']++;
		}
	}
	$db->close();
	if ($stats['skipped'] > 0) {
		upd_emit('info', '跳过 '.$stats['skipped'].' 个本地定义更大或不同的列/索引，未做破坏性修改');
	}
	return array($stats, null);
}

/* ================= 分步升级：任务规划 ================= */
function upd_make_task($type, $params = array(), $extras = array())
{
	$task = array(
		'id'         => 0,
		'type'       => $type,
		'params'     => $params,
		'status'     => 'pending',
		'cursor'     => array(),
		'attempts'   => 0,
		'error'      => '',
		'skippable'  => false,
		'created_at' => time(),
		'updated_at' => time()
	);
	foreach ($extras as $k => $v) $task[$k] = $v;
	return $task;
}

function upd_shadow_name($tableName, $suffix)
{
	$max = 64 - strlen($suffix);
	if ($max < 1) $max = 48;
	return substr($tableName, 0, $max).$suffix;
}

function upd_table_meta_row($db, $tableName)
{
	$tn = $db->real_escape_string($tableName);
	$res = @$db->query("SELECT TABLE_NAME,ENGINE,TABLE_COLLATION,DATA_LENGTH,INDEX_LENGTH,TABLE_ROWS FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".$tn."'");
	if (!($res instanceof mysqli_result)) return null;
	$row = $res->fetch_assoc();
	$res->free();
	return $row ? $row : null;
}

function upd_table_cols_meta($db, $tableName)
{
	$tn = $db->real_escape_string($tableName);
	$out = array();
	$res = @$db->query("SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".$tn."' ORDER BY ORDINAL_POSITION");
	if ($res instanceof mysqli_result) {
		while ($row = $res->fetch_assoc()) $out[strtolower($row['COLUMN_NAME'])] = $row;
		$res->free();
	}
	return $out;
}

function upd_table_idx_meta($db, $tableName)
{
	$tn = $db->real_escape_string($tableName);
	$out = array();
	$res = @$db->query("SELECT INDEX_NAME,NON_UNIQUE,GROUP_CONCAT(CONCAT(LOWER(COLUMN_NAME),IF(SUB_PART IS NULL,'',CONCAT('(',SUB_PART,')'))) ORDER BY SEQ_IN_INDEX) AS cols FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".$tn."' GROUP BY INDEX_NAME,NON_UNIQUE");
	if ($res instanceof mysqli_result) {
		while ($row = $res->fetch_assoc()) {
			$out[strtoupper($row['INDEX_NAME'])] = array(
				'cols'   => strtolower($row['cols']),
				'unique' => intval($row['NON_UNIQUE']) === 0
			);
		}
		$res->free();
	}
	return $out;
}

function upd_inspect_table_diff($db, $tableName, $table, $metaRow)
{
	$oldCols = upd_table_cols_meta($db, $tableName);
	$oldIdx  = upd_table_idx_meta($db, $tableName);
	$colDiff = false;
	foreach ($table['defs'] as $def) {
		$col = upd_parse_column($def);
		if (!$col) continue;
		$key = strtolower($col['name']);
		if (!isset($oldCols[$key])) { $colDiff = true; break; }
		$oc = $oldCols[$key];
		$newType = upd_normalize_type(upd_col_type($col['def']));
		$oldType = upd_normalize_type($oc['COLUMN_TYPE']);
		$newNull = preg_match('/\bNOT\s+NULL\b/i', $col['def']) ? 'NO' : 'YES';
		$newAuto = stripos($col['def'], 'auto_increment') !== false;
		$oldAuto = stripos($oc['EXTRA'], 'auto_increment') !== false;
		if ($newType !== $oldType || $newNull !== $oc['IS_NULLABLE'] || $newAuto !== $oldAuto) { $colDiff = true; break; }
	}
	$idxDiff = false;
	foreach ($table['defs'] as $def) {
		$idx = upd_parse_index($def);
		if (!$idx) continue;
		$key = strtoupper($idx['name']);
		$newCompareCols = strtolower(str_replace('`', '', implode(',', $idx['raw_cols'])));
		if (!isset($oldIdx[$key]) || $oldIdx[$key]['cols'] !== $newCompareCols || (bool)$idx['unique'] !== (bool)$oldIdx[$key]['unique']) {
			$idxDiff = true;
			break;
		}
	}
	$needConvert = (isset($metaRow['TABLE_COLLATION']) && strcasecmp((string)$metaRow['TABLE_COLLATION'], 'utf8mb4_unicode_ci') !== 0);
	$engineDiff  = (isset($metaRow['ENGINE']) && strcasecmp((string)$metaRow['ENGINE'], 'InnoDB') !== 0);
	return array(
		'col_diff'     => $colDiff,
		'idx_diff'     => $idxDiff,
		'need_convert' => $needConvert,
		'engine_diff'  => $engineDiff,
		'any'          => ($colDiff || $idxDiff || $needConvert || $engineDiff)
	);
}

function upd_table_needs_unique_repair($db, $tableName, $table)
{
	$oldIdx = upd_table_idx_meta($db, $tableName);
	foreach ($table['defs'] as $def) {
		$idx = upd_parse_index($def);
		if (!$idx || !$idx['unique'] || empty($idx['cols'])) continue;
		$key = strtoupper($idx['name']);
		$newCompareCols = strtolower(str_replace('`', '', implode(',', $idx['raw_cols'])));
		$needsUnique = !isset($oldIdx[$key]) || !$oldIdx[$key]['unique'] || $oldIdx[$key]['cols'] !== $newCompareCols;
		if ($needsUnique) return true;
	}
	return false;
}

function upd_plan_schema($sql)
{
	global $cfg_dbprefix, $updHeavyBytes, $updHeavyRows;
	$db = upd_db_connect_or_fail();
	$prefix = upd_effective_prefix($db, isset($cfg_dbprefix) ? (string)$cfg_dbprefix : '');
	$schema = upd_parse_schema($sql, $prefix);
	if (empty($schema)) {
		$db->close();
		throw new UpdError('sea-04', '未能从 install/seacms.sql 解析出建表语句');
	}
	$existing = array();
	$res = @$db->query("SELECT TABLE_NAME,ENGINE,TABLE_COLLATION,DATA_LENGTH,INDEX_LENGTH,TABLE_ROWS FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()");
	if (!$res) {
		$err = $db->error;
		$db->close();
		throw new UpdError('sea-03', '读取数据库表列表失败：'.$err);
	}
	while ($row = $res->fetch_assoc()) $existing[$row['TABLE_NAME']] = $row;
	$res->free();

	$repairTasks = array();
	$schemaTasks = array();
	foreach ($schema as $tableName => $table) {
		if (!isset($existing[$tableName])) {
			$schemaTasks[] = upd_make_task('create_table', array('table' => $tableName));
			continue;
		}
		if (upd_table_needs_unique_repair($db, $tableName, $table)) {
			$repairTasks[] = upd_make_task('repair_table', array('table' => $tableName));
		}
		$diff = upd_inspect_table_diff($db, $tableName, $table, $existing[$tableName]);
		if (!$diff['any']) continue;
		$size = intval($existing[$tableName]['DATA_LENGTH']) + intval($existing[$tableName]['INDEX_LENGTH']);
		$rows = intval($existing[$tableName]['TABLE_ROWS']);
		$heavy = ($size > $updHeavyBytes || $rows > $updHeavyRows);
		if ($heavy) {
			$shadow = upd_shadow_name($tableName, '__upd_new');
			$backup = upd_shadow_name($tableName, '__upd_old');
			$schemaTasks[] = upd_make_task('rebuild_init', array('table' => $tableName, 'shadow' => $shadow, 'backup' => $backup));
			$schemaTasks[] = upd_make_task('rebuild_copy', array('table' => $tableName, 'shadow' => $shadow, 'backup' => $backup), array('cursor' => array('last_id' => null, 'offset' => 0, 'copied' => 0, 'mode' => '')));
			$schemaTasks[] = upd_make_task('rebuild_swap', array('table' => $tableName, 'shadow' => $shadow, 'backup' => $backup));
			$schemaTasks[] = upd_make_task('rebuild_drop_old', array('table' => $tableName, 'shadow' => $shadow, 'backup' => $backup), array('skippable' => true));
		} else {
			$schemaTasks[] = upd_make_task('ddl_direct', array('table' => $tableName));
		}
	}
	$db->close();
	$tasks = array_merge($repairTasks, $schemaTasks);
	foreach ($tasks as $i => $t) $tasks[$i]['id'] = $i + 1;
	return $tasks;
}

/* ================= 分步升级：数据库任务执行 ================= */
function upd_load_package_schema($db)
{
	global $updHandoff, $cfg_dbprefix;
	$handoff = upd_read_json_file($updHandoff);
	if (!$handoff || empty($handoff['package_root'])) throw new UpdError('sea-12', '未找到升级包交接信息');
	$sqlFile = rtrim($handoff['package_root'], '/').'/install/seacms.sql';
	$sql = @file_get_contents($sqlFile);
	if ($sql === false || trim($sql) === '') throw new UpdError('sea-12', '读取升级包内 install/seacms.sql 失败');
	$prefix = upd_effective_prefix($db, isset($cfg_dbprefix) ? (string)$cfg_dbprefix : '');
	return upd_parse_schema($sql, $prefix);
}

function upd_execute_create_table($db, $task)
{
	global $updCollate;
	$tableName = $task['params']['table'];
	$schema = upd_load_package_schema($db);
	if (!isset($schema[$tableName])) throw new UpdError('sea-04', '升级包中未找到表 '.$tableName.' 的定义');
	if (upd_table_meta_row($db, $tableName) !== null) {
		upd_emit('info', '数据表 '.$tableName.' 已存在，跳过创建');
		return array('task_done' => true, 'msg' => '');
	}
	$raw = $schema[$tableName]['raw'];
	$createSql = preg_replace('/ENGINE=\w+/i', 'ENGINE=InnoDB', $raw);
	$createSql = preg_replace('/DEFAULT\s+CHARSET=\w+(\s+COLLATE=\w+)?/i', 'DEFAULT CHARSET=utf8mb4 COLLATE='.$updCollate, $createSql);
	if (!$db->query($createSql)) throw new UpdError('sea-03', '数据表 '.$tableName.' 建表失败：'.$db->error);
	upd_emit('success', '已创建新表 '.$tableName);
	return array('task_done' => true, 'msg' => '已创建新表 '.$tableName);
}

function upd_execute_repair_table($db, $task)
{
	$tableName = $task['params']['table'];
	$schema = upd_load_package_schema($db);
	if (!isset($schema[$tableName])) return array('task_done' => true, 'msg' => '');
	$meta = upd_table_meta_row($db, $tableName);
	if ($meta === null) return array('task_done' => true, 'msg' => '');
	try {
		$fixed = upd_repair_duplicate_unique_indexes($db, array($tableName => $schema[$tableName]), array($tableName => $meta));
	} catch (Throwable $e) {
		$msg = $e->getMessage();
		throw new UpdError(upd_db_error_code($msg) === 'sea-01' || upd_db_error_code($msg) === 'sea-02' ? upd_db_error_code($msg) : 'sea-05', '数据修复失败：'.$msg);
	}
	if ($fixed > 0) upd_emit('warn', '表 '.$tableName.' 已自动修复重复数据 '.$fixed.' 处');
	return array('task_done' => true, 'msg' => $fixed > 0 ? '表 '.$tableName.' 数据修复完成' : '');
}

function upd_execute_ddl_direct($db, $task)
{
	global $updCollate;
	$tableName = $task['params']['table'];
	$schema = upd_load_package_schema($db);
	if (!isset($schema[$tableName])) throw new UpdError('sea-04', '升级包中未找到表 '.$tableName.' 的定义');
	$table = $schema[$tableName];
	$metaRow = upd_table_meta_row($db, $tableName);
	if ($metaRow === null) throw new UpdError('sea-04', '数据表 '.$tableName.' 不存在');

	$clauses = array();
	$oldCols = upd_table_cols_meta($db, $tableName);
	$prev = null;
	foreach ($table['defs'] as $def) {
		$col = upd_parse_column($def);
		if (!$col) continue;
		$name = $col['name'];
		$key = strtolower($name);
		if (!isset($oldCols[$key])) {
			$clauses[] = 'ADD COLUMN `'.$name.'` '.$col['def'].($prev !== null ? ' AFTER `'.$prev.'`' : ' FIRST');
		} else {
			$oc = $oldCols[$key];
			$newType = upd_normalize_type(upd_col_type($col['def']));
			$oldType = upd_normalize_type($oc['COLUMN_TYPE']);
			$newNull = preg_match('/\bNOT\s+NULL\b/i', $col['def']) ? 'NO' : 'YES';
			$newAuto = stripos($col['def'], 'auto_increment') !== false;
			$oldAuto = stripos($oc['EXTRA'], 'auto_increment') !== false;
			$typeDiff = ($newType !== $oldType);
			if ($typeDiff && upd_is_downgrade($oldType, $newType)) {
				if (!upd_column_fits_new_type($db, $tableName, $name, $newType)) {
					upd_emit('warn', '表 '.$tableName.' 字段 '.$name.' 本地类型更大且现有数据超出新类型容量，已跳过修改以免数据截断');
					$prev = $name;
					continue;
				}
				upd_emit('warn', '表 '.$tableName.' 字段 '.$name.' 类型容量收紧，已校验现有数据长度未超出新类型，继续执行修改');
			}
			if ($typeDiff || $newNull !== $oc['IS_NULLABLE'] || $newAuto !== $oldAuto) {
				$clauses[] = 'MODIFY COLUMN `'.$name.'` '.$col['def'];
			}
		}
		$prev = $name;
	}

	$oldIdx = upd_table_idx_meta($db, $tableName);
	foreach ($table['defs'] as $def) {
		$idx = upd_parse_index($def);
		if (!$idx) continue;
		$idxKey = strtoupper($idx['name']);
		$cols = implode(',', $idx['raw_cols']);
		$newCompareCols = strtolower(str_replace('`', '', $cols));
		$needsRebuild = isset($oldIdx[$idxKey]) && ($oldIdx[$idxKey]['cols'] !== $newCompareCols || (bool)$idx['unique'] !== (bool)$oldIdx[$idxKey]['unique']);
		if (!isset($oldIdx[$idxKey])) {
			if ($idx['name'] === 'PRIMARY') $clauses[] = 'ADD PRIMARY KEY ('.$cols.')';
			elseif ($idx['kind'] === 'FULLTEXT' || $idx['kind'] === 'SPATIAL') $clauses[] = 'ADD '.$idx['kind'].' KEY `'.$idx['name'].'` ('.$cols.')';
			else $clauses[] = 'ADD '.($idx['unique'] ? 'UNIQUE ' : '').'KEY `'.$idx['name'].'` ('.$cols.')';
		} elseif ($needsRebuild && !empty($idx['cols'])) {
			if ($idx['name'] === 'PRIMARY') {
				$clauses[] = 'DROP PRIMARY KEY';
				$clauses[] = 'ADD PRIMARY KEY ('.$cols.')';
			} else {
				$clauses[] = 'DROP INDEX `'.$idx['name'].'`';
				if ($idx['kind'] === 'FULLTEXT' || $idx['kind'] === 'SPATIAL') $clauses[] = 'ADD '.$idx['kind'].' KEY `'.$idx['name'].'` ('.$cols.')';
				else $clauses[] = 'ADD '.($idx['unique'] ? 'UNIQUE ' : '').'KEY `'.$idx['name'].'` ('.$cols.')';
			}
		}
	}

	$needConvert = (strcasecmp((string)$metaRow['TABLE_COLLATION'], $updCollate) !== 0);
	$engineDiff = (strcasecmp((string)$metaRow['ENGINE'], 'InnoDB') !== 0);
	if ($needConvert || $engineDiff || !empty($clauses)) {
		if ($needConvert) {
			$clauses[] = 'CONVERT TO CHARACTER SET utf8mb4 COLLATE '.$updCollate;
			if ($engineDiff) $clauses[] = 'ENGINE=InnoDB';
		} else {
			$clauses[] = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE='.$updCollate;
		}
	}
	if (empty($clauses)) return array('task_done' => true, 'msg' => '表 '.$tableName.' 结构无需更新');
	$sql = 'ALTER TABLE `'.str_replace('`', '``', $tableName).'` '.implode(', ', $clauses);
	if (!$db->query($sql)) {
		$err = $db->error;
		throw new UpdError(upd_db_error_code($err), '表 '.$tableName.' 升级失败：'.$err);
	}
	upd_emit('success', '表 '.$tableName.' 结构已更新');
	return array('task_done' => true, 'msg' => '表 '.$tableName.' 结构已更新');
}

function upd_build_shadow_create($db, $tableName, $table, $shadow)
{
	global $updCollate;
	$tsql = '`'.str_replace('`', '``', $tableName).'`';
	$res = @$db->query('SHOW CREATE TABLE '.$tsql);
	if (!($res instanceof mysqli_result)) throw new UpdError('sea-06', '读取表 '.$tableName.' 结构失败：'.$db->error);
	$row = $res->fetch_row();
	$res->free();
	if (!$row || empty($row[1])) throw new UpdError('sea-06', '读取表 '.$tableName.' 结构失败');
	$create = $row[1];
	if (!preg_match('/^CREATE\s+TABLE\s+`[^`]+`\s*\((.*)\)\s*(ENGINE=.*)$/is', $create, $m)) {
		throw new UpdError('sea-06', '解析表 '.$tableName.' 结构失败');
	}
	$existingDefs = upd_split_defs($m[1]);
	$oldColDefs = array();
	$oldIdxDefs = array();
	foreach ($existingDefs as $def) {
		$col = upd_parse_column($def);
		if ($col) {
			$oldColDefs[strtolower($col['name'])] = $def;
			continue;
		}
		$idx = upd_parse_index($def);
		if ($idx) $oldIdxDefs[strtoupper($idx['name'])] = $def;
	}

	$outCols = array();
	$outIdxs = array();
	$usedCols = array();
	$usedIdx = array();
	foreach ($table['defs'] as $def) {
		$col = upd_parse_column($def);
		if ($col) {
			$lc = strtolower($col['name']);
			$usedCols[$lc] = true;
			if (isset($oldColDefs[$lc])) {
				$oldBody = preg_replace('/^`[^`]+`\s+/', '', $oldColDefs[$lc]);
				$oldType = upd_normalize_type(upd_col_type($oldBody));
				$newType = upd_normalize_type(upd_col_type($col['def']));
				if (upd_is_downgrade($oldType, $newType)) {
					upd_emit('warn', '表 '.$tableName.' 字段 '.$col['name'].' 本地类型更大，影子表保留原字段定义以免数据截断');
					$outCols[] = $oldColDefs[$lc];
					continue;
				}
			}
			$outCols[] = $def;
			continue;
		}
		$idx = upd_parse_index($def);
		if ($idx) $usedIdx[strtoupper($idx['name'])] = true;
		$outIdxs[] = $def;
	}
	/* 保留本地额外字段/索引，不做破坏性删除 */
	foreach ($existingDefs as $def) {
		$col = upd_parse_column($def);
		if ($col) {
			if (!isset($usedCols[strtolower($col['name'])])) $outCols[] = $def;
			continue;
		}
		$idx = upd_parse_index($def);
		if ($idx && !isset($usedIdx[strtoupper($idx['name'])])) $outIdxs[] = $def;
	}
	$outDefs = array_merge($outCols, $outIdxs);
	$shadowSql = '`'.str_replace('`', '``', $shadow).'`';
	return 'CREATE TABLE '.$shadowSql.' ('."\n".implode(",\n", $outDefs)."\n".') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE='.$updCollate;
}

function upd_execute_rebuild_init($db, $task)
{
	$tableName = $task['params']['table'];
	$shadow = $task['params']['shadow'];
	$schema = upd_load_package_schema($db);
	if (!isset($schema[$tableName])) throw new UpdError('sea-04', '升级包中未找到表 '.$tableName.' 的定义');
	if (upd_table_meta_row($db, $tableName) === null) throw new UpdError('sea-04', '数据表 '.$tableName.' 不存在');
	if (upd_table_meta_row($db, $shadow) !== null) {
		if (!$db->query('DROP TABLE `'.str_replace('`', '``', $shadow).'`')) throw new UpdError('sea-06', '清理旧影子表失败：'.$db->error);
	}
	$createSql = upd_build_shadow_create($db, $tableName, $schema[$tableName], $shadow);
	if (!$db->query($createSql)) throw new UpdError('sea-06', '创建影子表 '.$shadow.' 失败：'.$db->error);
	upd_emit('success', '已创建表 '.$tableName.' 的影子表 '.$shadow);
	return array('task_done' => true, 'msg' => '已创建影子表 '.$shadow);
}

function upd_fetch_shadow_columns($db, $source, $shadow)
{
	$res = @$db->query("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('".$db->real_escape_string($source)."','".$db->real_escape_string($shadow)."') ORDER BY ORDINAL_POSITION");
	if (!($res instanceof mysqli_result)) throw new UpdError('sea-07', '读取影子表字段失败：'.$db->error);
	$src = array();
	$dst = array();
	while ($row = $res->fetch_assoc()) {
		if ($row['TABLE_NAME'] === $source) $src[strtolower($row['COLUMN_NAME'])] = $row['COLUMN_NAME'];
		else $dst[strtolower($row['COLUMN_NAME'])] = $row['COLUMN_NAME'];
	}
	$res->free();
	$cols = array();
	foreach ($src as $lc => $name) {
		if (isset($dst[$lc])) $cols[] = '`'.str_replace('`', '``', $name).'`';
	}
	if (empty($cols)) throw new UpdError('sea-07', '源表与影子表没有可复制字段');
	return implode(',', $cols);
}

function upd_sql_pk_value($value, $isNumeric)
{
	if ($value === null) return 'NULL';
	if ($isNumeric) return (string)$value;
	return "'".str_replace("'", "''", (string)$value)."'";
}

function upd_execute_rebuild_copy($db, &$job, &$task)
{
	global $updCopyBatch, $updStepBudget;
	$tableName = $task['params']['table'];
	$shadow = $task['params']['shadow'];
	if (upd_table_meta_row($db, $tableName) === null) throw new UpdError('sea-07', '源表 '.$tableName.' 不存在');
	if (upd_table_meta_row($db, $shadow) === null) throw new UpdError('sea-07', '影子表 '.$shadow.' 不存在');
	$cols = upd_fetch_shadow_columns($db, $tableName, $shadow);
	$tsql = '`'.str_replace('`', '``', $tableName).'`';
	$ssql = '`'.str_replace('`', '``', $shadow).'`';
	$pk = upd_table_pk_column($db, $tableName);
	if (!isset($task['cursor']) || !is_array($task['cursor'])) $task['cursor'] = array();
	if (!array_key_exists('last_id', $task['cursor'])) $task['cursor']['last_id'] = null;
	if (!isset($task['cursor']['offset'])) $task['cursor']['offset'] = 0;
	if (!isset($task['cursor']['copied'])) $task['cursor']['copied'] = 0;

	$budget = (float)$updStepBudget;
	$start = microtime(true);
	$batch = max(50, (int)$updCopyBatch);
	$done = false;
	$numbPk = false;
	if ($pk !== null) {
		$res = @$db->query("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".$db->real_escape_string($tableName)."' AND COLUMN_NAME='".$db->real_escape_string($pk)."'");
		if ($res instanceof mysqli_result) {
			$r = $res->fetch_row();
			$res->free();
			$dt = strtolower((string)($r ? $r[0] : ''));
			$numbPk = in_array($dt, array('tinyint','smallint','mediumint','int','bigint','decimal','numeric','float','double'));
		}
		$pksql = '`'.str_replace('`', '``', $pk).'`';
	}

	while ((microtime(true) - $start) < $budget) {
		if ($pk !== null) {
			if ($task['cursor']['last_id'] === null) {
				$q = 'SELECT '.$pksql.' FROM '.$tsql.' ORDER BY '.$pksql.' ASC LIMIT '.$batch;
			} else {
				$q = 'SELECT '.$pksql.' FROM '.$tsql.' WHERE '.$pksql.' > '.upd_sql_pk_value($task['cursor']['last_id'], $numbPk).' ORDER BY '.$pksql.' ASC LIMIT '.$batch;
			}
			$res = @$db->query($q);
			if (!($res instanceof mysqli_result)) throw new UpdError('sea-07', '读取表 '.$tableName.' 主键失败：'.$db->error);
			$pks = array();
			while ($row = $res->fetch_row()) $pks[] = $row[0];
			$res->free();
			if (empty($pks)) { $done = true; break; }
			$lastPk = $pks[count($pks) - 1];
			$where = $pksql.' <= '.upd_sql_pk_value($lastPk, $numbPk);
			if ($task['cursor']['last_id'] !== null) $where .= ' AND '.$pksql.' > '.upd_sql_pk_value($task['cursor']['last_id'], $numbPk);
			$ins = 'INSERT INTO '.$ssql.' ('.$cols.') SELECT '.$cols.' FROM '.$tsql.' WHERE '.$where.' ORDER BY '.$pksql.' ASC';
			if (!$db->query($ins)) throw new UpdError('sea-07', '复制表 '.$tableName.' 数据失败：'.$db->error);
			$aff = max(0, (int)$db->affected_rows);
			$task['cursor']['last_id'] = $lastPk;
			$task['cursor']['copied'] = intval($task['cursor']['copied']) + $aff;
			$task['updated_at'] = time();
			if (!upd_write_json_file($GLOBALS['updJobFile'], $job)) {
				throw new UpdError('sea-10', '写入升级任务进度失败，请检查磁盘空间与 data/update 目录权限');
			}
			if (count($pks) < $batch) { $done = true; break; }
		} else {
			$off = intval($task['cursor']['offset']);
			$ins = 'INSERT INTO '.$ssql.' ('.$cols.') SELECT '.$cols.' FROM '.$tsql.' LIMIT '.$off.','.$batch;
			if (!$db->query($ins)) throw new UpdError('sea-07', '复制表 '.$tableName.' 数据失败：'.$db->error);
			$aff = max(0, (int)$db->affected_rows);
			$task['cursor']['offset'] = $off + $aff;
			$task['cursor']['copied'] = intval($task['cursor']['copied']) + $aff;
			$task['updated_at'] = time();
			if (!upd_write_json_file($GLOBALS['updJobFile'], $job)) {
				throw new UpdError('sea-10', '写入升级任务进度失败，请检查磁盘空间与 data/update 目录权限');
			}
			if ($aff <= 0) { $done = true; break; }
			if ($aff < $batch) { $done = true; break; }
		}
	}
	$copied = intval($task['cursor']['copied']);
	if ($done) {
		upd_emit('success', '表 '.$tableName.' 数据复制完成，共 '.$copied.' 行');
		return array('task_done' => true, 'msg' => '表 '.$tableName.' 数据复制完成（'.$copied.' 行）');
	}
	upd_emit('info', '表 '.$tableName.' 数据复制中，已复制 '.$copied.' 行');
	return array('task_done' => false, 'msg' => '表 '.$tableName.' 数据复制中（已复制 '.$copied.' 行）');
}

function upd_execute_rebuild_swap($db, $task)
{
	$tableName = $task['params']['table'];
	$shadow = $task['params']['shadow'];
	$backup = $task['params']['backup'];
	if (upd_table_meta_row($db, $shadow) === null) {
		/* 响应丢失后重试：影子表已消失且旧备份表存在，说明上一次 RENAME 已成功 */
		if (upd_table_meta_row($db, $tableName) !== null && upd_table_meta_row($db, $backup) !== null) {
			upd_emit('info', '表 '.$tableName.' 已完成切换，跳过重复切换');
			return array('task_done' => true, 'msg' => '表 '.$tableName.' 已切换完成');
		}
		throw new UpdError('sea-08', '影子表 '.$shadow.' 不存在，无法切换');
	}
	if (upd_table_meta_row($db, $tableName) === null) throw new UpdError('sea-08', '源表 '.$tableName.' 不存在，无法切换');
	if (upd_table_meta_row($db, $backup) !== null) {
		if (!$db->query('DROP TABLE `'.str_replace('`', '``', $backup).'`')) throw new UpdError('sea-08', '清理旧备份表 '.$backup.' 失败：'.$db->error);
	}
	$sql = 'RENAME TABLE `'.str_replace('`', '``', $tableName).'` TO `'.str_replace('`', '``', $backup).'`, `'.str_replace('`', '``', $shadow).'` TO `'.str_replace('`', '``', $tableName).'`';
	if (!$db->query($sql)) throw new UpdError('sea-08', '数据表 '.$tableName.' 切换失败：'.$db->error);
	upd_emit('success', '表 '.$tableName.' 已切换到新结构，旧表备份为 '.$backup);
	return array('task_done' => true, 'msg' => '表 '.$tableName.' 已切换到新结构');
}

function upd_execute_rebuild_drop_old($db, $task)
{
	$tableName = $task['params']['table'];
	$backup = $task['params']['backup'];
	if (upd_table_meta_row($db, $backup) === null) return array('task_done' => true, 'msg' => '');
	if (!$db->query('DROP TABLE `'.str_replace('`', '``', $backup).'`')) throw new UpdError('sea-09', '删除旧备份表 '.$backup.' 失败：'.$db->error);
	upd_emit('success', '旧备份表 '.$backup.' 已清理');
	return array('task_done' => true, 'msg' => '旧备份表 '.$backup.' 已清理');
}

function upd_execute_task($db, &$job, &$task)
{
	$type = $task['type'];
	switch ($type) {
		case 'create_table':     return upd_execute_create_table($db, $task);
		case 'repair_table':     return upd_execute_repair_table($db, $task);
		case 'ddl_direct':       return upd_execute_ddl_direct($db, $task);
		case 'rebuild_init':     return upd_execute_rebuild_init($db, $task);
		case 'rebuild_copy':     return upd_execute_rebuild_copy($db, $job, $task);
		case 'rebuild_swap':     return upd_execute_rebuild_swap($db, $task);
		case 'rebuild_drop_old': return upd_execute_rebuild_drop_old($db, $task);
		default: throw new UpdError('sea-99', '未知数据库任务类型：'.$type);
	}
}

function upd_task_error_code($task, $message)
{
	$dbCode = upd_db_error_code($message);
	if ($dbCode === 'sea-01' || $dbCode === 'sea-02') return $dbCode;
	$map = array(
		'create_table' => 'sea-03',
		'repair_table' => 'sea-05',
		'ddl_direct' => 'sea-03',
		'rebuild_init' => 'sea-06',
		'rebuild_copy' => 'sea-07',
		'rebuild_swap' => 'sea-08',
		'rebuild_drop_old' => 'sea-09'
	);
	return isset($map[$task['type']]) ? $map[$task['type']] : 'sea-99';
}

function upd_job_current_index($job)
{
	if (empty($job['tasks'])) return null;
	foreach ($job['tasks'] as $i => $t) {
		if (!in_array($t['status'], array('done', 'skipped'), true)) return $i;
	}
	return null;
}

function upd_job_summary($job)
{
	$total = isset($job['tasks']) ? count($job['tasks']) : 0;
	$doneCount = 0;
	if ($total > 0) {
		foreach ($job['tasks'] as $t) if (in_array($t['status'], array('done', 'skipped'), true)) $doneCount++;
	}
	$idx = upd_job_current_index($job);
	$percent = $total > 0 ? (int)round($doneCount * 100 / $total) : 0;
	if ($idx === null && $total > 0) $percent = 100;
	$current = null;
	if ($idx !== null && isset($job['tasks'][$idx])) {
		$t = $job['tasks'][$idx];
		$current = array('id' => $t['id'], 'type' => $t['type'], 'table' => isset($t['params']['table']) ? $t['params']['table'] : '', 'status' => $t['status'], 'attempts' => $t['attempts']);
	}
	return array(
		'job_id'     => isset($job['job_id']) ? $job['job_id'] : '',
		'stage'      => isset($job['stage']) ? $job['stage'] : '',
		'total'      => $total,
		'done_count' => $doneCount,
		'percent'    => $percent,
		'current'    => $current,
		'done'       => ($idx === null),
		'last_error' => isset($job['last_error']) && $job['last_error'] ? $job['last_error'] : null,
		'updated_at' => isset($job['updated_at']) ? $job['updated_at'] : 0
	);
}

function upd_job_lock_acquire()
{
	global $updJobLock, $updDir;
	if (!upd_ensure_dir($updDir)) return null;
	$fp = @fopen($updJobLock, 'c');
	if (!$fp) return null;
	if (!@flock($fp, LOCK_EX | LOCK_NB)) {
		@fclose($fp);
		return null;
	}
	$GLOBALS['upd_lock_fp'] = $fp;
	return $fp;
}

function upd_run_one_step($job)
{
	$idx = upd_job_current_index($job);
	if ($idx === null) return array('ok' => true, 'done' => true, 'state' => upd_job_summary($job));
	$job['current'] = $idx;
	$task = &$job['tasks'][$idx];
	$task['status'] = 'running';
	$task['updated_at'] = time();
	$job['updated_at'] = time();
	upd_write_json_file($GLOBALS['updJobFile'], $job);
	$logs = array();
	$db = null;
	try {
		$db = upd_db_connect_or_fail();
		$res = upd_execute_task($db, $job, $task);
		$db->close();
		$db = null;
		$task['updated_at'] = time();
		if (!empty($res['task_done'])) {
			$task['status'] = 'done';
			$task['finished_at'] = time();
			$task['error'] = '';
		} else {
			$task['status'] = 'running';
		}
		$job['last_error'] = null;
		$job['updated_at'] = time();
		upd_write_json_file($GLOBALS['updJobFile'], $job);
		$logs = isset($GLOBALS['upd_logs']) ? $GLOBALS['upd_logs'] : array();
		return array(
			'ok' => true,
			'done' => false,
			'state' => upd_job_summary($job),
			'logs' => $logs,
			'message' => isset($res['msg']) ? $res['msg'] : '',
			'task_done' => !empty($res['task_done'])
		);
	} catch (Throwable $e) {
		if ($db) $db->close();
		$code = ($e instanceof UpdError) ? $e->errCode : upd_task_error_code($task, $e->getMessage());
		$detail = ($e instanceof UpdError) ? $e->errDetail : $e->getMessage();
		$task['status'] = 'failed';
		$task['attempts'] = intval($task['attempts']) + 1;
		$task['error'] = $detail;
		$task['updated_at'] = time();
		$extra = array(
			'task_id' => isset($task['id']) ? $task['id'] : 0,
			'step' => $task['type'],
			'table' => isset($task['params']['table']) ? $task['params']['table'] : '',
			'attempts' => $task['attempts'],
			'continuable' => !empty($task['skippable'])
		);
		$payload = upd_error_payload($code, $detail, $extra);
		$job['last_error'] = $payload;
		$job['updated_at'] = time();
		upd_write_json_file($GLOBALS['updJobFile'], $job);
		$payload['logs'] = isset($GLOBALS['upd_logs']) ? $GLOBALS['upd_logs'] : array();
		$payload['state'] = upd_job_summary($job);
		return array('ok' => false, 'error' => $payload);
	}
}

/* ================= 动作：准备并覆盖文件（完成后刷新交给新脚本） ================= */
function upd_action_prepare()
{
	global $updZip, $updPkg, $updDir, $updProgress, $updAdminDir, $updHandoff, $updJobFile, $updJobLog, $updVerFile;
	if (!upd_csrf_ok()) upd_fail('sea-19', 'CSRF 校验失败，请刷新页面重试');
	if (!is_file($updZip)) upd_fail('sea-12', '未找到升级包，请先下载或手动上传至 data/update/update.zip');
	$zip = new ZipArchive();
	if ($zip->open($updZip) !== true) upd_fail('sea-12', '升级包无法打开或已损坏');
	upd_rmdir($updPkg);
	if (!upd_ensure_dir($updPkg)) upd_fail('sea-11', '无法创建解压目录 data/update/pkg');
	if (!$zip->extractTo($updPkg)) {
		$zip->close();
		upd_fail('sea-12', '解压失败，请检查磁盘空间与目录权限');
	}
	$zip->close();
	$root = null;
	if (is_file($updPkg.'/install/seacms.sql')) $root = $updPkg;
	else {
		$dirs = glob($updPkg.'/*', GLOB_ONLYDIR);
		if (is_array($dirs)) {
			foreach ($dirs as $d) {
				if (is_file($d.'/install/seacms.sql')) { $root = $d; break; }
			}
		}
	}
	if ($root === null) upd_fail('sea-12', '升级包结构异常：未找到 install/seacms.sql');

	$pkgVerFile = $root.'/data/admin/ver.json';
	$pkgTime = 0;
	$pkgData = array();
	if (is_file($pkgVerFile)) {
		$pkgData = json_decode(@file_get_contents($pkgVerFile), true);
		if (is_array($pkgData) && isset($pkgData['time'])) $pkgTime = (int)$pkgData['time'];
	}
	$localVer = upd_local_version();
	if ($pkgTime > 0 && $pkgTime === (int)$localVer['time']) {
		upd_rmdir($updPkg);
		upd_json(array('ok' => true, 'reload' => false, 'message' => '升级包版本和当前版本一致，无需升级。'));
	}

	$fileMap = array();
	$skipped = 0;
	$selfSkipped = false;
	try {
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::SELF_FIRST
		);
		foreach ($it as $file) {
			$rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
			$isFile = $file->isFile();
			if (upd_should_skip($rel)) { if ($isFile) $skipped++; continue; }
			$dest = sea_ROOT.'/'.upd_map_rel($rel);
			if (strpos($rel, 'data/') === 0) {
				if (file_exists($dest)) { if ($isFile) $skipped++; continue; }
				if (!$isFile) { @mkdir($dest, 0755, true); continue; }
				$fileMap[$rel] = $dest;
				continue;
			}
			if (!$isFile) continue;
			/* 升级包内 admin_update.php 需要支持交接协议；旧版本升级包不覆盖当前升级程序 */
			if ($rel === 'admin/admin_update.php' && strpos((string)@file_get_contents($file->getPathname()), UPD_RESUME_PROTOCOL) === false) {
				$selfSkipped = true;
				$skipped++;
				continue;
			}
			$fileMap[$rel] = $dest;
		}
	} catch (Throwable $e) {
		upd_fail('sea-12', '遍历升级包文件失败：'.$e->getMessage());
	}

	$broken = array();
	$checkedDirs = array();
	foreach ($fileMap as $rel => $dest) {
		$dir = dirname($dest);
		if (!isset($checkedDirs[$dir])) {
			$checkedDirs[$dir] = true;
			if (!upd_ensure_dir($dir)) { $broken[] = $dir.'（目录不可写）'; continue; }
		}
		if (is_file($dest) && !is_writable($dest)) {
			@chmod($dest, 0664);
			clearstatcache(true, $dest);
			if (!is_writable($dest)) $broken[] = $dest;
		}
	}
	if (!empty($broken)) {
		upd_fail('sea-11', '存在无法写入的文件或目录：'.implode('；', array_slice($broken, 0, 5)));
	}

	$copied = 0;
	$failed = 0;
	$failFiles = array();
	foreach ($fileMap as $rel => $dest) {
		$dir = dirname($dest);
		if (!is_dir($dir) && !@mkdir($dir, 0755, true)) { $failed++; $failFiles[] = $rel; continue; }
		$tmp = $dest.'.upd_tmp_'.getmypid();
		$in = @fopen($root.'/'.$rel, 'rb');
		$out = @fopen($tmp, 'wb');
		if (!$in || !$out) {
			if ($in) fclose($in);
			if ($out) fclose($out);
			@unlink($tmp);
			$failed++; $failFiles[] = $rel;
			continue;
		}
		$ok = stream_copy_to_stream($in, $out);
		fclose($in);
		fclose($out);
		if ($ok === false) { @unlink($tmp); $failed++; $failFiles[] = $rel; continue; }
		$oldPerm = is_file($dest) ? (@fileperms($dest) & 0777) : null;
		if ($oldPerm !== null) @chmod($tmp, $oldPerm);
		if (!@rename($tmp, $dest)) {
			@unlink($tmp);
			if (!@copy($root.'/'.$rel, $dest)) { $failed++; $failFiles[] = $rel; continue; }
		}
		$copied++;
	}
	if ($failed > 0) {
		upd_fail('sea-13', '有 '.$failed.' 个文件覆盖失败：'.implode('；', array_slice($failFiles, 0, 5)));
	}

	/* 缓存处理：不使用任何缓存，强制失效 OPcache */
	clearstatcache(true);
	if (function_exists('opcache_invalidate')) {
		@opcache_invalidate(__FILE__, true);
		foreach ($fileMap as $rel => $dest) {
			if (preg_match('/\.php$/i', $dest)) @opcache_invalidate($dest, true);
		}
	}
	if (function_exists('opcache_reset')) @opcache_reset();

	$handoff = array(
		'stage'        => 'db_pending',
		'package_root' => $root,
		'zip_path'     => $updZip,
		'package_ver'  => (is_array($pkgData) && isset($pkgData['ver'])) ? (string)$pkgData['ver'] : '',
		'package_time' => $pkgTime,
		'admin_dir'    => $updAdminDir,
		'files_copied' => $copied,
		'files_skipped'=> $skipped,
		'self_keep'    => $selfSkipped,
		'created_at'   => time(),
		'updated_at'   => time()
	);
	if (!upd_write_json_file($updHandoff, $handoff)) upd_fail('sea-14', '写入升级交接状态失败，请检查 data/update 目录权限');
	@unlink($updJobFile);
	@unlink($updJobLog);
	upd_json(array(
		'ok'       => true,
		'reload'   => true,
		'url'      => 'admin_update.php?upd_resume=1&_='.time(),
		'copied'   => $copied,
		'skipped'  => $skipped,
		'message'  => '文件覆盖完成：更新 '.$copied.' 个文件，跳过 '.$skipped.' 个。正在加载新版本升级程序继续数据库升级...',
		'self_keep' => $selfSkipped
	));
}

/* ================= 动作：数据库分步升级 ================= */
function upd_action_db_start()
{
	global $updJobFile, $updHandoff;
	if (!upd_csrf_ok()) upd_fail('sea-19', 'CSRF 校验失败，请刷新页面重试');
	if (!upd_job_lock_acquire()) upd_fail('sea-14', '已有另一个升级任务正在执行，请稍后重试');
	$job = upd_read_json_file($updJobFile);
	if ($job) {
		$sum = upd_job_summary($job);
		if (!empty($sum['last_error'])) {
			$sum['last_error']['state'] = $sum;
			$sum['last_error']['logs'] = array();
			upd_json($sum['last_error']);
		}
		upd_json(array('ok' => true, 'state' => $sum, 'logs' => array(), 'message' => '检测到未完成升级任务，继续执行'));
	}
	$handoff = upd_read_json_file($updHandoff);
	if (!$handoff || empty($handoff['package_root']) || !is_dir($handoff['package_root'])) {
		upd_fail('sea-12', '未找到有效的升级包交接状态，请重新开始升级');
	}
	$sqlFile = rtrim($handoff['package_root'], '/').'/install/seacms.sql';
	if (!is_file($sqlFile)) upd_fail('sea-12', '升级包内缺少 install/seacms.sql');
	$sql = @file_get_contents($sqlFile);
	if ($sql === false || trim($sql) === '') upd_fail('sea-12', '读取升级包内 install/seacms.sql 失败');
	try {
		$tasks = upd_plan_schema($sql);
	} catch (Throwable $e) {
		$code = ($e instanceof UpdError) ? $e->errCode : 'sea-04';
		$detail = ($e instanceof UpdError) ? $e->errDetail : $e->getMessage();
		upd_fail($code, $detail, array('step' => 'schema_plan'));
	}
	$job = array(
		'job_id'        => uniqid('upd_', true),
		'stage'         => 'db_running',
		'tasks'         => $tasks,
		'current'       => 0,
		'created_at'    => time(),
		'updated_at'    => time(),
		'lock'          => array('owner' => getmypid().'-'.mt_rand(1000, 9999), 'heartbeat' => time()),
		'last_error'    => null,
		'package_ver'   => isset($handoff['package_ver']) ? $handoff['package_ver'] : '',
		'package_time'  => isset($handoff['package_time']) ? $handoff['package_time'] : 0
	);
	if (!upd_write_json_file($updJobFile, $job)) upd_fail('sea-14', '写入升级任务状态失败，请检查 data/update 目录权限');
	$sum = upd_job_summary($job);
	$total = count($tasks);
	upd_json(array(
		'ok' => true,
		'state' => $sum,
		'logs' => array(array('status' => 'info', 'msg' => '数据库升级任务已生成，共 '.$total.' 个步骤', 't' => date('H:i:s'))),
		'message' => '数据库升级任务已生成'
	));
}

function upd_action_db_step()
{
	global $updJobFile;
	if (!upd_csrf_ok()) upd_fail('sea-19', 'CSRF 校验失败，请刷新页面重试');
	if (!upd_job_lock_acquire()) upd_fail('sea-14', '已有另一个升级任务正在执行，请稍后重试');
	$job = upd_read_json_file($updJobFile);
	if (!$job || empty($job['tasks'])) upd_fail('sea-14', '未找到数据库升级任务，请刷新页面重试');
	$mode = isset($_POST['mode']) ? (string)$_POST['mode'] : '';
	if ($mode === 'retry' || $mode === 'continue') {
		$taskId = isset($_POST['task_id']) ? intval($_POST['task_id']) : 0;
		$found = null;
		foreach ($job['tasks'] as $i => $t) if (intval($t['id']) === $taskId) { $found = $i; break; }
		if ($found === null) upd_fail('sea-14', '未找到要恢复的升级步骤');
		$err = isset($job['last_error']) ? $job['last_error'] : null;
		if ($mode === 'retry') {
			$job['tasks'][$found]['status'] = 'pending';
			$job['tasks'][$found]['error'] = '';
			$job['last_error'] = null;
			$job['current'] = $found;
			$job['updated_at'] = time();
			upd_write_json_file($updJobFile, $job);
		} else {
			$task = $job['tasks'][$found];
			$canContinue = (!empty($err) && !empty($err['continuable'])) || !empty($task['skippable']);
			if (!$canContinue) upd_fail('sea-14', '当前步骤未完成，不能跳过继续');
			$job['tasks'][$found]['status'] = 'skipped';
			$job['tasks'][$found]['updated_at'] = time();
			$job['last_error'] = null;
			$job['updated_at'] = time();
			upd_write_json_file($updJobFile, $job);
			$sum = upd_job_summary($job);
			upd_json(array('ok' => true, 'continued' => true, 'done' => $sum['done'], 'state' => $sum, 'logs' => array(array('status' => 'warn', 'msg' => '已跳过失败步骤，继续后续升级任务', 't' => date('H:i:s'))), 'message' => '已跳过失败步骤'));
		}
	} else {
		if (!empty($job['last_error'])) {
			$sum = upd_job_summary($job);
			$job['last_error']['state'] = $sum;
			$job['last_error']['logs'] = array();
			upd_json($job['last_error']);
		}
	}
	$res = upd_run_one_step($job);
	if (empty($res['ok'])) {
		upd_json($res['error']);
	}
	$res['logs'] = isset($res['logs']) ? $res['logs'] : array();
	upd_json($res);
}

function upd_action_db_status()
{
	global $updJobFile, $updHandoff;
	$job = upd_read_json_file($updJobFile);
	if ($job) {
		upd_json(array('ok' => true, 'state' => upd_job_summary($job), 'has_job' => true));
	}
	$handoff = upd_read_json_file($updHandoff);
	upd_json(array('ok' => true, 'state' => null, 'has_job' => false, 'handoff' => is_array($handoff)));
}

function upd_action_finish()
{
	global $updJobFile, $updHandoff, $updPkg, $updZip, $updProgress, $updJobLog, $updVerFile;
	if (!upd_csrf_ok()) upd_fail('sea-19', 'CSRF 校验失败，请刷新页面重试');
	if (!upd_job_lock_acquire()) upd_fail('sea-14', '已有另一个升级任务正在执行，请稍后重试');
	$job = upd_read_json_file($updJobFile);
	if ($job) {
		$sum = upd_job_summary($job);
		if (!$sum['done']) upd_fail('sea-14', '尚有未完成的数据库升级步骤，不能结束升级');
	}
	$skip = isset($_POST['skip']) && $_POST['skip'] === '1';
	$handoff = upd_read_json_file($updHandoff);
	$logs = array();
	$cacheFail = 0;
	$warnings = array();
	$fail = null;
	if (!($skip && $job && !empty($job['last_error']) && isset($job['last_error']['step']) && $job['last_error']['step'] === 'finish_cache')) {
		list($cacheCount, $cacheFail) = upd_clear_cache();
		if ($cacheFail > 0) {
			$payload = upd_error_payload('sea-18', '有 '.$cacheFail.' 个缓存文件清理失败', array('step' => 'finish_cache', 'continuable' => true));
			if (!$skip) {
				if ($job) {
					$job['last_error'] = $payload;
					$job['updated_at'] = time();
					upd_write_json_file($updJobFile, $job);
				}
				upd_json($payload);
			}
			$warnings[] = '缓存清理存在失败项，已按继续处理';
		} else {
			$logs[] = array('status' => 'success', 'msg' => '缓存清理完成，共清理 '.$cacheCount.' 个缓存文件', 't' => date('H:i:s'));
		}
	}
	$verWritten = false;
	$verError = '';
	if ($handoff && !empty($handoff['package_root'])) {
		$pkgVer = rtrim($handoff['package_root'], '/').'/data/admin/ver.json';
		if (is_file($pkgVer)) {
			$verData = json_decode(@file_get_contents($pkgVer), true);
			if (is_array($verData) && isset($verData['ver'])) {
				$verWritten = (bool)@file_put_contents($updVerFile, json_encode($verData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
				if (!$verWritten) $verError = '版本号写入失败，请检查 data/admin 目录权限';
			} else $verError = '升级包版本信息格式异常';
		} else $verError = '升级包中未找到 data/admin/ver.json';
	} else $verError = '未找到有效的升级交接信息';
	if (!$verWritten) {
		$payload = upd_error_payload('sea-16', $verError, array('step' => 'finish_version', 'continuable' => true));
		if (!$skip) {
			if ($job) {
				$job['last_error'] = $payload;
				$job['updated_at'] = time();
				upd_write_json_file($updJobFile, $job);
			}
			upd_json($payload);
		}
		$warnings[] = $verError.'（已继续）';
	} else {
		$logs[] = array('status' => 'success', 'msg' => '版本号已更新', 't' => date('H:i:s'));
	}
	upd_rmdir($updPkg);
	@unlink($updZip);
	@unlink($updProgress);
	@unlink($updHandoff);
	@unlink($updJobFile);
	@unlink($updJobLog);
	@unlink($GLOBALS['updJobLock']);
	$logs[] = array('status' => 'success', 'msg' => '升级临时文件已清理', 't' => date('H:i:s'));
	upd_json(array(
		'ok' => true,
		'done' => true,
		'message' => '升级流程全部完成'.($warnings ? '（存在警告，请查看日志）' : ''),
		'warnings' => $warnings,
		'logs' => $logs
	));
}

/* ================= 缓存清理 ================= */
function upd_clear_cache()
{
	$count = 0;
	$fail = 0;
	$cacheDir = sea_ROOT.'/data/cache';
	if (is_dir($cacheDir)) {
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($cacheDir, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ($it as $file) {
			if ($file->isFile()) {
				if (@unlink($file->getPathname())) $count++;
				else $fail++;
			}
		}
	}
	if (function_exists('opcache_reset')) @opcache_reset();
	return array($count, $fail);
}

/* ================= 动作：执行升级（NDJSON 流） ================= */
function upd_action_upgrade()
{
	global $updZip, $updPkg, $updDir, $updProgress, $updAdminDir, $updVerFile;

	@header('Content-Type: application/x-ndjson; charset=utf-8');
	@header('X-Accel-Buffering: no');
	while (ob_get_level() > 0) { @ob_end_flush(); }

	register_shutdown_function(function () {
		$e = error_get_last();
		if ($e && in_array($e['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true)) {
			upd_emit('error', '升级异常终止：'.$e['message']);
		}
	});

	if (!upd_csrf_ok()) {
		upd_emit('error', 'CSRF 校验失败，请刷新页面重试');
		exit();
	}
	if (!is_file($updZip)) {
		upd_emit('error', '未找到升级包，请先下载或手动上传至 data/update/update.zip');
		exit();
	}

	$zip = new ZipArchive();
	if ($zip->open($updZip) !== true) {
		upd_emit('error', '升级包无法打开或已损坏');
		exit();
	}

	/* 1. 解压 */
	upd_emit('info', '开始解压升级包...');
	upd_rmdir($updPkg);
	if (!upd_ensure_dir($updPkg)) {
		upd_emit('error', '无法创建解压目录 data/update/pkg');
		exit();
	}
	if (!$zip->extractTo($updPkg)) {
		$zip->close();
		upd_emit('error', '解压失败，请检查磁盘空间与目录权限');
		exit();
	}
	$zip->close();
	$root = null;
	if (is_file($updPkg.'/install/seacms.sql')) {
		$root = $updPkg;
	} else {
		$dirs = glob($updPkg.'/*', GLOB_ONLYDIR);
		if (is_array($dirs)) {
			foreach ($dirs as $d) {
				if (is_file($d.'/install/seacms.sql')) { $root = $d; break; }
			}
		}
	}
	if ($root === null) {
		upd_emit('error', '升级包结构异常：未找到 install/seacms.sql');
		exit();
	}
	upd_emit('success', '解压完成');

	/* 1.5 升级包版本一致性校验 */
	$pkgVerFile = $root.'/data/admin/ver.json';
	$pkgTime = 0;
	if (is_file($pkgVerFile)) {
		$pkgData = json_decode(@file_get_contents($pkgVerFile), true);
		if (is_array($pkgData) && isset($pkgData['time'])) $pkgTime = (int)$pkgData['time'];
	}
	$localVer = upd_local_version();
	if ($pkgTime > 0 && $pkgTime === (int)$localVer['time']) {
		upd_rmdir($updPkg);
		upd_emit('success', '升级包版本和当前版本一致，无需升级。');
		exit();
	}

	/* 2. 递归遍历，权限校验与修正 */
	upd_emit('info', '开始递归校验文件权限...');
	$fileMap = array();
	$skipped = 0;
	$it = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
		RecursiveIteratorIterator::SELF_FIRST
	);
	foreach ($it as $file) {
		$rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
		$isFile = $file->isFile();
		if (upd_should_skip($rel)) { if ($isFile) $skipped++; continue; }
		$dest = sea_ROOT.'/'.upd_map_rel($rel);
		/* data 目录及其子目录只新增本地不存在的内容，已有文件/目录不修改不替换 */
		if (strpos($rel, 'data/') === 0) {
			if (file_exists($dest)) { if ($isFile) $skipped++; continue; }
			if (!$isFile) { @mkdir($dest, 0755, true); continue; }
			$fileMap[$rel] = $dest;
			continue;
		}
		if (!$isFile) continue;
		$fileMap[$rel] = $dest;
	}
	$fixed = 0;
	$broken = array();
	$checkedDirs = array();
	foreach ($fileMap as $rel => $dest) {
		$dir = dirname($dest);
		if (!isset($checkedDirs[$dir])) {
			$checkedDirs[$dir] = true;
			if (!upd_ensure_dir($dir)) {
				$broken[] = $dir.'（目录不可写）';
				continue;
			}
		}
		if (is_file($dest) && !is_writable($dest)) {
			@chmod($dest, 0664);
			clearstatcache(true, $dest);
			if (is_writable($dest)) $fixed++;
			else $broken[] = $dest;
		}
	}
	if (!empty($broken)) {
		$shown = array_slice($broken, 0, 8);
		upd_emit('error', '存在无法修正权限的文件，已中止升级：');
		foreach ($shown as $b) upd_emit('error', $b);
		if (count($broken) > count($shown)) upd_emit('error', '……其余 '. (count($broken) - count($shown)) .' 项未显示');
		exit();
	}
	upd_emit('success', '权限校验完成'.($fixed > 0 ? '，自动修正 '.$fixed.' 个文件权限' : '，无需修正'));

	/* 3. 覆盖文件（templets/default 已排除，admin 目录已映射） */
	upd_emit('info', '开始覆盖升级文件（templets/default、member/templets/default 已排除，data 目录仅新增不覆盖，后台目录映射为 '.$updAdminDir.'）...');
	$copied = 0;
	$failed = 0;
	$failFiles = array();
	foreach ($fileMap as $rel => $dest) {
		$dir = dirname($dest);
		if (!is_dir($dir) && !@mkdir($dir, 0755, true)) { $failed++; $failFiles[] = $rel; continue; }
		$in = @fopen($root.'/'.$rel, 'rb');
		$out = @fopen($dest, 'wb');
		if (!$in || !$out) {
			if ($in) fclose($in);
			if ($out) fclose($out);
			$failed++;
			$failFiles[] = $rel;
			continue;
		}
		$ok = stream_copy_to_stream($in, $out);
		fclose($in);
		fclose($out);
		if ($ok === false) { $failed++; $failFiles[] = $rel; }
		else $copied++;
	}
	if ($failed > 0) {
		upd_emit('error', '有 '.$failed.' 个文件覆盖失败，升级中止（数据库未改动）：');
		foreach (array_slice($failFiles, 0, 8) as $f) upd_emit('error', $f);
		exit();
	}
	upd_emit('success', '文件覆盖完成：更新 '.$copied.' 个文件，跳过 '.$skipped.' 个（templets/default、member/templets/default、已存在的 data 文件）');

	/* 4. 数据库结构升级 */
	upd_emit('info', '开始比对并升级数据库结构...');
	$sqlFile = $root.'/install/seacms.sql';
	$sqlContent = @file_get_contents($sqlFile);
	if ($sqlContent === false || trim($sqlContent) === '') {
		upd_emit('error', '读取升级包内 install/seacms.sql 失败');
		exit();
	}
	list($dbStats, $dbError) = upd_apply_schema($sqlContent);
	if ($dbError !== null) {
		upd_emit('error', $dbError);
		exit();
	}
	upd_emit('success', '数据库升级完成：新建表 '.$dbStats['created'].'，变更表 '.$dbStats['altered'].'，新增列 '.$dbStats['cols_add'].'，修改列 '.$dbStats['cols_mod'].'，新增索引 '.$dbStats['idx_add'].'，优化表 '.$dbStats['optimized']);
	if (!empty($dbStats['errors'])) {
		foreach ($dbStats['errors'] as $e) upd_emit('error', $e);
		upd_emit('error', '数据库升级存在错误，升级包已保留以便排查');
		exit();
	}

	/* 5. 清理缓存 */
	upd_emit('info', '开始清理系统缓存...');
	list($cacheCount, $cacheFail) = upd_clear_cache();
	if ($cacheFail > 0) upd_emit('error', '有 '.$cacheFail.' 个缓存文件清理失败');
	else upd_emit('success', '缓存清理完成，共清理 '.$cacheCount.' 个缓存文件');

	/* 6. 写入版本号 */
	$pkgVer = $root.'/data/admin/ver.json';
	$verWritten = false;
	if (is_file($pkgVer)) {
		$verData = json_decode(@file_get_contents($pkgVer), true);
		if (is_array($verData) && isset($verData['ver'])) {
			$verWritten = (bool)@file_put_contents($updVerFile, json_encode($verData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
		}
	}
	if ($verWritten) upd_emit('success', '版本号已更新');
	else upd_emit('error', '版本号写入失败，请检查 data/admin 目录权限');

	/* 7. 清理升级文件 */
	upd_emit('info', '清理升级临时文件...');
	upd_rmdir($updPkg);
	@unlink($updZip);
	@unlink($updProgress);
	if (!is_file($updZip)) upd_emit('success', '升级包已删除');
	else upd_emit('error', '升级包删除失败，请手动删除 data/update/update.zip');

	upd_emit('success', '升级流程全部完成，当前版本 '.($verWritten ? '已同步为最新版本' : '未更新（见上方错误）'));
	exit();
}

/* ================= 动作分发 ================= */
$updAct = isset($_GET['act']) ? $_GET['act'] : '';
/* 动作请求提前释放后台 Session 锁，避免升级过程中进度轮询阻塞 */
if ($updAct !== '') {
	@session_write_close();
	register_shutdown_function(function () {
		if (!empty($GLOBALS['upd_json_done'])) return;
		$e = error_get_last();
		if ($e && in_array($e['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true)) {
			if (!headers_sent()) {
				@header('Content-Type: application/json; charset=utf-8');
				@header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
			}
			echo json_encode(upd_error_payload('sea-99', 'PHP 致命错误：'.$e['message']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		}
	});
}
if ($updAct === 'check') { upd_action_check(); }
if ($updAct === 'download') { upd_action_download(); }
if ($updAct === 'upload') { upd_action_upload(); }
if ($updAct === 'progress') { upd_action_progress(); }
if ($updAct === 'prepare') { upd_action_prepare(); }
if ($updAct === 'db_start') { upd_action_db_start(); }
if ($updAct === 'db_step') { upd_action_db_step(); }
if ($updAct === 'db_status') { upd_action_db_status(); }
if ($updAct === 'finish') { upd_action_finish(); }

/* ================= 页面 ================= */
$updLocal = upd_local_version();
$updLocalTimeText = $updLocal['time'] > 0 ? date('Y-m-d', $updLocal['time']) : '未知';
$updCsrf = admin_csrf_token();
$updUploadMaxText = ini_get('upload_max_filesize');
$updMirrorUrls = upd_url_sources($updOfficialZip, $updMirrors);
$updHandoffState = upd_read_json_file($updHandoff);
$updJobState = upd_read_json_file($updJobFile);
$updHasResume = (is_array($updHandoffState) || (is_array($updJobState) && !empty($updJobState['tasks'])));
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8" />
<meta name="robots" content="noindex,nofollow" />
<title>在线升级</title>
<link href="img/style.css" rel="stylesheet" type="text/css" />
<style>
.upd-card{margin-bottom:14px;}
.upd-row{padding:10px 14px;font-size:13px;line-height:1.9;}
.upd-label{color:#666;display:inline-block;}
.upd-ver{font-weight:bold;color:#1a5fb4;}
.upd-muted{color:#888;}
.upd-log{list-style:none;margin:0;padding:8px 14px;font-family:Menlo,Consolas,monospace;font-size:12px;max-height:320px;overflow:auto;background:#fafafa;border:1px solid #e5e5e5;}
.upd-log li{padding:3px 0;border-bottom:1px dashed #eee;word-break:break-all;}
.upd-success{color:#0a7d32;}
.upd-tip-ok{color:#0a7d32;font-weight:bold;}
.upd-tip-new{color:#d0021b;font-weight:bold;}
.upd-spinner{display:inline-block;width:12px;height:12px;border:2px solid #c9d6e3;border-top-color:#1a73e8;border-radius:50%;margin-right:5px;vertical-align:-2px;animation:upd-spin .7s linear infinite;}
@keyframes upd-spin{to{transform:rotate(360deg);}}
#changelog{line-height:1.55;max-height:300px;overflow-y:auto;}
#changelog li{color:#3f8f61;list-style:none;line-height:1.5;margin:1px 0;white-space:pre-wrap;}
.upd-error{color:#c62828;}
.upd-info{color:#555;}
.upd-time{color:#aaa;margin-right:6px;}
.upd-bar{height:22px;background:#eceff3;border-radius:11px;overflow:hidden;margin:6px 0 4px;max-width:680px;}
.upd-bar-inner{height:100%;width:0;background:linear-gradient(90deg,#3b82f6,#22c55e);color:#fff;font-size:12px;text-align:center;line-height:22px;transition:width .25s ease;}
.upd-btn{border:0;background:#1a73e8;color:#fff;padding:8px 20px;border-radius:4px;cursor:pointer;font-size:13px;margin-right:8px;-webkit-tap-highlight-color:transparent;}
.upd-btn:hover,.upd-btn:active,.upd-btn:focus{border:0 !important;box-shadow:none !important;transform:none !important;transition:none !important;outline:0;font-size:13px;padding:8px 20px;}
.upd-btn:disabled{background:#b9c6d8;cursor:not-allowed;}
.upd-btn.gray{background:#6b7280;}
.upd-links{background:#fff8e6;border:1px solid #f0d58c;padding:12px 16px;font-size:12px;line-height:2;}
.upd-links a{color:#1a5fb4;word-break:break-all;}
.upd-errbox{background:#fff5f5;border:1px solid #f0b4b4;color:#8a1f1f;padding:12px 16px;font-size:13px;line-height:1.9;margin-bottom:14px;}
.upd-errbox .upd-errcode{display:inline-block;background:#c62828;color:#fff;border-radius:3px;padding:1px 8px;font-weight:bold;margin-right:8px;}
.upd-errbox .upd-errdetail{background:#fff;border:1px solid #f3d1d1;padding:8px;margin:6px 0;white-space:pre-wrap;word-break:break-all;font-size:12px;max-height:180px;overflow:auto;color:#6b1b1b;}
.upd-errbox .upd-errhint{color:#a14a4a;font-size:12px;margin:4px 0 8px;}
</style>
</head>
<body>
<script type="text/JavaScript">if(parent.$('admincpnav')) parent.$('admincpnav').innerHTML='后台首页&nbsp;&raquo;&nbsp;工具&nbsp;&raquo;&nbsp;在线升级';</script>
<div class="r_main">
<div class="r_content">
<div class="r_content_1">

<table border="0" cellpadding="0" cellspacing="0" align="center" class="tb upd-card">
<tr class="thead"><th colspan="2">版本信息</th></tr>
<tr><td class="upd-row" colspan="2">
	<span class="upd-label">当前版本：</span><span class="upd-ver" id="localVer"><?php echo htmlspecialchars($updLocal['ver'] !== '' ? $updLocal['ver'] : '未知', ENT_QUOTES, 'utf-8'); ?></span>
	<span class="upd-muted" id="localTime">（<?php echo $updLocalTimeText; ?>）</span>
	&nbsp;&nbsp;<span class="upd-label">最新版本：</span><span class="upd-ver" id="latestVer">检测中...</span>
	<span class="upd-muted" id="latestTime"></span>
	<div id="netInfo" class="upd-muted" style="margin-top:6px;"></div>
</td></tr>
<tr><td class="upd-row">
	<button type="button" class="upd-btn gray" id="btnRecheck">重新检测</button>
	<span id="checkTip" class="upd-muted"></span>
</td></tr>
</table>

<div id="changelogBox" style="display:none;">
<table border="0" cellpadding="0" cellspacing="0" align="center" class="tb upd-card">
<tr class="thead"><th>更新日志</th></tr>
<tr><td class="upd-row"><ul id="changelog" style="margin:0;padding-left:18px;line-height:2;"></ul></td></tr>
<tr><td class="upd-row">
	<button type="button" class="upd-btn" id="btnUpgrade">确认升级</button>
	<span class="upd-muted">升级前请确保 data 目录可写，建议先备份数据库。</span>
</td></tr>
</table>
</div>

<div id="progressWrap" style="display:none;">
<table border="0" cellpadding="0" cellspacing="0" align="center" class="tb upd-card">
<tr class="thead"><th>升级进度</th></tr>
<tr><td class="upd-row">
	<div class="upd-bar"><div class="upd-bar-inner" id="updBar">0%</div></div>
	<div id="dlInfo" class="upd-muted">等待开始...</div>
</td></tr>
</table>
</div>

<div id="errorBox" class="upd-errbox" style="display:none;">
	<div><span class="upd-errcode" id="errorCode">sea-99</span><b id="errorMain">错误</b></div>
	<div class="upd-errhint" id="errorHint"></div>
	<div class="upd-errdetail" id="errorDetailWrap" style="display:none;"><pre id="errorDetail" style="margin:0;white-space:pre-wrap;word-break:break-all;"></pre></div>
	<button type="button" class="upd-btn" id="btnErrRetry">重试当前步骤</button>
	<button type="button" class="upd-btn" id="btnErrContinue" style="display:none;">继续升级</button>
	<button type="button" class="upd-btn gray" id="btnErrDetail">查看技术详情</button>
</div>

<table border="0" cellpadding="0" cellspacing="0" align="center" class="tb upd-card">
<tr class="thead"><th>升级进度</th></tr>
<tr><td class="upd-row" style="padding:0;">
	<ul class="upd-log" id="stepLog"><li class="upd-info">等待操作...</li></ul>
</td></tr>
</table>

<div id="manualBox" class="upd-links" style="display:none;">
	<b id="manualTitle">自动下载失败，请手动下载升级包：</b><br />
	1. 点击下方官方或加速地址下载 ZIP 升级包（也可访问 <a href="https://github.com/<?php echo htmlspecialchars($updRepo, ENT_QUOTES, 'utf-8'); ?>" target="_blank">GitHub 仓库</a> 手动下载）；<br />
	2. 选择已下载的 ZIP 文件，点击「上传并升级」，程序会自动上传并开始升级；<br />
	3. 也可将文件命名为 <b>update.zip</b> 上传到服务器 <b>data/update/</b> 目录，再点击「使用已上传的升级包继续」。<br />
	<span class="upd-muted">单个文件不超过 <?php echo htmlspecialchars($updUploadMaxText, ENT_QUOTES, 'utf-8'); ?>。</span><br /><br />
	官方地址：<a id="manualOfficial" href="#" target="_blank"></a><br />
	<?php foreach ($updMirrorUrls as $i => $u) { if ($i === 0) continue; ?>
	加速地址 <?php echo $i; ?>：<a href="<?php echo htmlspecialchars($u, ENT_QUOTES, 'utf-8'); ?>" target="_blank"><?php echo htmlspecialchars($u, ENT_QUOTES, 'utf-8'); ?></a><br />
	<?php } ?>
	<br /><input type="file" id="manualFile" accept=".zip,application/zip" />
	<button type="button" class="upd-btn" id="btnUpload">上传并升级</button>
	<button type="button" class="upd-btn gray" id="btnManual">使用已上传的升级包继续</button>
	<div id="uploadTip" class="upd-muted" style="margin-top:6px;"></div>
</div>

</div>
</div>
</div>
<?php viewFoot(); ?>
<script type="text/javascript">
var TOKEN = <?php echo json_encode($updCsrf); ?>;
var OFFICIAL = <?php echo json_encode($updOfficialZip, JSON_UNESCAPED_SLASHES); ?>;
var HAS_RESUME = <?php echo $updHasResume ? 'true' : 'false'; ?>;
var busy = false;
var errRetryFn = null;
var errContinueFn = null;

function $(id){ return document.getElementById(id); }
function csrfForm(){
	var fd = new FormData();
	fd.append('csrf_token', TOKEN);
	return fd;
}
function showManual(title){
	if (title) $('manualTitle').textContent = title;
	$('manualOfficial').textContent = OFFICIAL;
	$('manualOfficial').href = OFFICIAL;
	$('manualBox').style.display = 'block';
}
function addStep(status, msg){
	var li = document.createElement('li');
	li.className = 'upd-' + (status === 'success' ? 'success' : (status === 'error' ? 'error' : 'info'));
	var t = document.createElement('span');
	t.className = 'upd-time';
	t.textContent = new Date().toTimeString().substr(0, 8);
	li.appendChild(t);
	li.appendChild(document.createTextNode((status === 'success' ? '✓ ' : (status === 'error' ? '✗ ' : '· ')) + msg));
	var log = $('stepLog');
	if (log.children.length === 1 && log.children[0].className === 'upd-info') log.innerHTML = '';
	log.appendChild(li);
	log.scrollTop = log.scrollHeight;
}
function appendLogs(logs){
	if (!logs || !logs.length) return;
	for (var i = 0; i < logs.length; i++) {
		var one = logs[i];
		if (one && one.msg) addStep(one.status || 'info', one.msg);
	}
}
function fmtSize(n){
	if (!n) return '0 B';
	if (n >= 1048576) return (n / 1048576).toFixed(2) + ' MB';
	if (n >= 1024) return (n / 1024).toFixed(1) + ' KB';
	return n + ' B';
}
function setBusy(v){
	busy = v;
	$('btnUpgrade').disabled = v;
	$('btnRecheck').disabled = v;
	$('btnManual').disabled = v;
	$('btnUpload').disabled = v;
}
function hideError(){
	$('errorBox').style.display = 'none';
	errRetryFn = null;
	errContinueFn = null;
}
function normalizeError(j){
	var e = j || {};
	if (!e.code) e.code = 'sea-99';
	if (!e.title) e.title = '未知错误';
	if (!e.message) e.message = '错误代码' + e.code + '，' + e.title + '！';
	if (typeof e.retryable === 'undefined') e.retryable = true;
	if (typeof e.continuable === 'undefined') e.continuable = false;
	return e;
}
function networkError(detail){
	return {
		ok: false,
		code: 'sea-17',
		title: '网络请求中断',
		message: '错误代码sea-17，网络请求中断！',
		detail: detail ? String(detail) : '',
		hint: '升级进度已保存，可重试或刷新页面继续。',
		retryable: true,
		continuable: true
	};
}
function showError(j, retryFn, continueFn){
	var e = normalizeError(j);
	$('errorCode').textContent = e.code;
	$('errorMain').textContent = e.message;
	$('errorHint').textContent = e.hint || '';
	$('errorDetail').textContent = e.detail || '无技术详情';
	$('errorDetailWrap').style.display = 'none';
	$('errorBox').style.display = 'block';
	errRetryFn = retryFn || null;
	errContinueFn = continueFn || null;
	$('btnErrRetry').style.display = (e.retryable && errRetryFn) ? 'inline-block' : 'none';
	$('btnErrContinue').style.display = (e.continuable && errContinueFn) ? 'inline-block' : 'none';
	addStep('error', e.message + (e.detail ? '（' + e.detail + '）' : ''));
}
function updateProgressFromState(st){
	if (!st) return;
	$('progressWrap').style.display = 'block';
	var pct = (typeof st.percent === 'number') ? st.percent : 0;
	if (st.done) pct = 100;
	$('updBar').style.width = pct + '%';
	$('updBar').textContent = pct + '%';
	if (typeof st.total === 'number' && st.total > 0) {
		var txt = '数据库升级：已完成 ' + (st.done_count || 0) + ' / ' + st.total + ' 步';
		if (st.current && st.current.type) {
			txt += '　当前步骤：' + st.current.type;
			if (st.current.table) txt += '（' + st.current.table + '）';
		}
		$('dlInfo').textContent = txt;
	}
}
function renderVersion(j){
	if (j.local) {
		$('localVer').textContent = j.local.ver || '未知';
		if (j.local.time_text) $('localTime').textContent = '（' + j.local.time_text + '）';
	}
	if (j.latest) {
		$('latestVer').textContent = j.latest.ver || '未知';
		$('latestTime').textContent = j.latest.time_text ? '（' + j.latest.time_text + '）' : '';
		var list = $('changelog');
		list.innerHTML = '';
		var info = j.latest.info || [];
		if (!info.length) {
			var li = document.createElement('li');
			li.textContent = '暂无更新说明';
			list.appendChild(li);
		} else {
			for (var i = 0; i < info.length; i++) {
				var li = document.createElement('li');
				li.textContent = String(info[i]);
				list.appendChild(li);
			}
		}
		$('changelogBox').style.display = j.hasUpdate ? 'block' : 'none';
		$('checkTip').textContent = j.hasUpdate ? '发现可用更新' : '当前已是最新版本';
		$('checkTip').className = j.hasUpdate ? 'upd-tip-new' : 'upd-tip-ok';
	} else {
		$('latestVer').textContent = '获取失败';
	}
	if (j.network) {
		if (j.network.ok) {
			$('netInfo').textContent = '升级线路：' + (j.network.official ? 'GitHub 官方可用' : '官方不可用，已探测到可用加速线路');
		} else {
			$('netInfo').textContent = '升级线路：全部不可用，请检查网络或手动下载';
		}
	}
}
function checkVersion(){
	if (busy || HAS_RESUME) return;
	$('checkTip').innerHTML = '<span class="upd-spinner"></span>检测中...';
	$('checkTip').className = 'upd-muted';
	$('latestVer').textContent = '检测中...';
	fetch('?act=check&_=' + Date.now())
		.then(function(r){ return r.json(); })
		.then(function(j){
			renderVersion(j);
			if (!j.ok) {
				$('checkTip').textContent = '检测失败：' + (j.message || '网络异常');
				$('checkTip').className = 'upd-muted';
				$('changelogBox').style.display = 'none';
				showManual('无法获取 GitHub 最新版本信息，请手动下载升级包：');
				addStep('error', '无法获取 GitHub 最新版本信息，可以手动升级。如已完成升级，则无需理会。');
			}
		})
		.catch(function(){ $('checkTip').textContent = '检测失败：网络请求异常'; $('checkTip').className = 'upd-muted'; showManual('网络请求异常，无法获取 GitHub 最新版本信息，请手动下载升级包：'); });
}
function pollProgress(){
	fetch('?act=progress&_=' + Date.now())
		.then(function(r){ return r.json(); })
		.then(function(j){
			var pct = j.status === 'done' ? 100 : (j.percent || 0);
			$('updBar').style.width = pct + '%';
			$('updBar').textContent = pct + '%';
			var txt = '已下载 ' + fmtSize(j.download || 0);
			if (j.total) txt += ' / ' + fmtSize(j.total);
			if (j.url) txt += '　来源：' + j.url;
			if (j.attempt) txt += '　第 ' + j.attempt + ' 次尝试';
			$('dlInfo').textContent = txt;
		})
		.catch(function(){});
}
function doDownload(){
	if (busy) return;
	hideError();
	setBusy(true);
	$('progressWrap').style.display = 'block';
	$('updBar').style.width = '0%';
	$('updBar').textContent = '0%';
	$('dlInfo').textContent = '正在连接下载源...';
	addStep('info', '开始下载升级包，优先使用 GitHub 官方地址...');
	var timer = setInterval(pollProgress, 400);
	pollProgress();
	fetch('?act=download', { method: 'POST', body: csrfForm(), cache: 'no-store' })
		.then(function(r){ return r.json(); })
		.then(function(j){
			clearInterval(timer);
			if (j.ok) {
				pollProgress();
				addStep('success', '升级包下载完成（' + j.size_text + '，来源：' + j.source + '）');
				setBusy(false);
				runUpgrade();
			} else {
				setBusy(false);
				showManual('自动下载失败，请手动下载升级包：');
				showError(j, doDownload, null);
			}
		})
		.catch(function(e){
			clearInterval(timer);
			setBusy(false);
			showManual('网络异常，自动下载失败，请手动下载升级包：');
			showError(networkError(e), doDownload, null);
		});
}
function runUpgrade(){
	if (busy) return;
	hideError();
	setBusy(true);
	$('progressWrap').style.display = 'block';
	$('dlInfo').textContent = '正在校验并覆盖升级文件...';
	$('updBar').style.width = '20%';
	$('updBar').textContent = '20%';
	addStep('info', '开始校验升级包并覆盖程序文件...');
	fetch('?act=prepare', { method: 'POST', body: csrfForm(), cache: 'no-store' })
		.then(function(r){ return r.json(); })
		.then(function(j){
			if (j.ok) {
				hideError();
				if (j.reload) {
					addStep('success', j.message || '文件覆盖完成，正在加载新版本升级程序...');
					$('updBar').style.width = '100%';
					$('updBar').textContent = '100%';
					window.location.href = j.url || ('admin_update.php?upd_resume=1&_=' + Date.now());
				} else {
					setBusy(false);
					addStep('success', j.message || '无需升级');
					checkVersion();
				}
			} else {
				setBusy(false);
				showError(j, runUpgrade, null);
			}
		})
		.catch(function(e){
			setBusy(false);
			showError(networkError(e), runUpgrade, null);
		});
}
function dbErrorHandlers(j, ctx){
	var err = normalizeError(j);
	var isFinish = (ctx === 'finish') || (j && typeof j.step === 'string' && j.step.indexOf('finish_') === 0);
	var retry = function(){
		setBusy(true);
		hideError();
		if (isFinish) finishUpgrade(false);
		else if (j.task_id) dbStep('retry', j.task_id);
		else if (ctx === 'start') dbStart();
		else dbStep();
	};
	var cont = null;
	if (err.continuable) {
		cont = function(){
			setBusy(true);
			hideError();
			if (isFinish) finishUpgrade(true);
			else if (j.task_id) dbStep('continue', j.task_id);
			else if (ctx === 'start') dbStart();
			else dbStep();
		};
	}
	return {retry: retry, cont: cont};
}
function handleDbError(j, ctx){
	if (j && j.state) updateProgressFromState(j.state);
	setBusy(false);
	var h = dbErrorHandlers(j, ctx);
	showError(j, h.retry, h.cont);
}
function handleDbNetwork(e, ctx){
	setBusy(false);
	var err = networkError(e);
	var retry = function(){
		setBusy(true);
		hideError();
		if (ctx === 'finish') finishUpgrade(false);
		else if (ctx === 'start') dbStart();
		else dbStep();
	};
	var cont = function(){
		window.location.href = 'admin_update.php?upd_resume=1&_=' + Date.now();
	};
	showError(err, retry, cont);
}
function dbStart(){
	hideError();
	setBusy(true);
	$('progressWrap').style.display = 'block';
	$('dlInfo').textContent = '正在初始化数据库升级任务...';
	addStep('info', '正在初始化数据库升级任务...');
	fetch('?act=db_start', { method: 'POST', body: csrfForm(), cache: 'no-store' })
		.then(function(r){ return r.json(); })
		.then(function(j){
			if (j.logs) appendLogs(j.logs);
			if (!j.ok) { handleDbError(j, 'start'); return; }
			hideError();
			if (j.state) updateProgressFromState(j.state);
			if (j.state && j.state.done) { finishUpgrade(false); return; }
			dbStep();
		})
		.catch(function(e){ handleDbNetwork(e, 'start'); });
}
function dbStep(mode, taskId){
	var fd = csrfForm();
	if (mode) fd.append('mode', mode);
	if (taskId) fd.append('task_id', String(taskId));
	fetch('?act=db_step', { method: 'POST', body: fd, cache: 'no-store' })
		.then(function(r){ return r.json(); })
		.then(function(j){
			if (j.logs) appendLogs(j.logs);
			if (!j.ok) { handleDbError(j, 'step'); return; }
			hideError();
			if (j.state) updateProgressFromState(j.state);
			if (j.continued) { setTimeout(function(){ dbStep(); }, 60); return; }
			if (j.done || (j.state && j.state.done)) {
				addStep('success', '数据库升级步骤全部完成');
				finishUpgrade(false);
				return;
			}
			setTimeout(function(){ dbStep(); }, 60);
		})
		.catch(function(e){ handleDbNetwork(e, 'step'); });
}
function finishUpgrade(skip){
	hideError();
	setBusy(true);
	var fd = csrfForm();
	if (skip) fd.append('skip', '1');
	addStep('info', skip ? '继续完成升级收尾...' : '开始清理缓存、写入版本号并清理临时文件...');
	fetch('?act=finish', { method: 'POST', body: fd, cache: 'no-store' })
		.then(function(r){ return r.json(); })
		.then(function(j){
			if (j.logs) appendLogs(j.logs);
			if (!j.ok) { handleDbError(j, 'finish'); return; }
			HAS_RESUME = false;
			hideError();
			if (j.warnings && j.warnings.length) {
				for (var i = 0; i < j.warnings.length; i++) addStep('warn', j.warnings[i]);
			}
			updateProgressFromState({percent:100, done_count:1, total:1, done:true});
			addStep('success', j.message || '升级流程全部完成');
			setBusy(false);
			setTimeout(function(){ checkVersion(); }, 600);
		})
		.catch(function(e){ handleDbNetwork(e, 'finish'); });
}
function uploadPackage(){
	if (busy) return;
	var inp = $('manualFile');
	if (!inp.files || !inp.files.length) {
		$('uploadTip').className = 'upd-error';
		$('uploadTip').textContent = '请先选择 ZIP 升级包';
		return;
	}
	var f = inp.files[0];
	if (!/\.zip$/i.test(f.name)) {
		$('uploadTip').className = 'upd-error';
		$('uploadTip').textContent = '仅支持 .zip 格式的升级包';
		return;
	}
	hideError();
	setBusy(true);
	$('uploadTip').className = 'upd-muted';
	$('uploadTip').textContent = '正在上传 ' + f.name + '（' + fmtSize(f.size) + '）...';
	addStep('info', '开始上传本地升级包：' + f.name + '（' + fmtSize(f.size) + '）');
	var fd = csrfForm();
	fd.append('file', f);
	fetch('?act=upload', { method: 'POST', body: fd, cache: 'no-store' })
		.then(function(r){ return r.json(); })
		.then(function(j){
			if (j.ok) {
				$('uploadTip').className = 'upd-success';
				$('uploadTip').textContent = '上传完成（' + j.size_text + '），开始升级...';
				addStep('success', '升级包上传完成（' + j.size_text + '）');
				setBusy(false);
				runUpgrade();
			} else {
				setBusy(false);
				$('uploadTip').className = 'upd-error';
				$('uploadTip').textContent = j.message || '上传失败';
				showError(j, uploadPackage, null);
			}
		})
		.catch(function(e){
			setBusy(false);
			$('uploadTip').className = 'upd-error';
			$('uploadTip').textContent = '上传请求异常：' + e;
			showError(networkError(e), uploadPackage, null);
		});
}
$('btnErrRetry').onclick = function(){
	if (errRetryFn) { var fn = errRetryFn; hideError(); fn(); }
};
$('btnErrContinue').onclick = function(){
	if (errContinueFn) { var fn = errContinueFn; hideError(); fn(); }
};
$('btnErrDetail').onclick = function(){
	var w = $('errorDetailWrap');
	w.style.display = w.style.display === 'none' ? 'block' : 'none';
};
$('btnRecheck').onclick = checkVersion;
$('btnUpgrade').onclick = doDownload;
$('btnUpload').onclick = uploadPackage;
$('btnManual').onclick = function(){
	if (busy) return;
	addStep('info', '尝试使用 data/update/update.zip...');
	runUpgrade();
};
if (HAS_RESUME) {
	hideError();
	setBusy(true);
	$('progressWrap').style.display = 'block';
	$('changelogBox').style.display = 'none';
	addStep('info', '检测到未完成的升级流程，正在加载新版本升级程序继续...');
	setTimeout(function(){ dbStart(); }, 150);
} else {
	checkVersion();
}
</script>
</body>
</html>

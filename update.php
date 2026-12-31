<?php
/**
 * 数据库结构对齐升级脚本
 *
 * 用法：将本文件放在网站根目录，浏览器访问后按提示确认升级。
 * 流程：检测 PHP 版本 / 版本时间戳 / 数据库连接与排序规则 -> 用户确认 ->
 *       按 install/seacms.sql 对齐数据库结构与索引 ->
 *       自动删除本脚本 -> 提示手动检查并进入首页。
 */

@set_time_limit(0);
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
@ini_set('display_errors', '0');
@ini_set('zlib.output_compression', '0');

define('UPD_ROOT', rtrim(str_replace('\\', '/', dirname(__FILE__)), '/'));
define('UPD_VERSION_TIME', '1798219999');
define('UPD_VER_FILE', UPD_ROOT.'/data/admin/ver.json');
define('UPD_SQL_FILE', UPD_ROOT.'/install/seacms.sql');
define('UPD_COLLATE', 'utf8mb4_unicode_ci');
define('UPD_PHP_MIN', '8.0');
define('UPD_JOB_FILE', UPD_ROOT.'/data/update/upd_job.json');
define('UPD_JOB_LOG', UPD_ROOT.'/data/update/upd_job.log');
define('UPD_JOB_LOCK', UPD_ROOT.'/data/update/upd_job.lock');
$updDir = UPD_ROOT.'/data/update';
$updJobFile = UPD_JOB_FILE;
$updJobLog = UPD_JOB_LOG;
$updJobLock = UPD_JOB_LOCK;
$updStepBudget = 5.0;
$updCopyBatch = 500;
$updHeavyBytes = 104857600;
$updHeavyRows = 500000;
$updCollate = UPD_COLLATE;

$GLOBALS['upd_done'] = false;
$GLOBALS['upd_body_open'] = false;

register_shutdown_function(function () {
	if (!empty($GLOBALS['upd_done']) || !empty($GLOBALS['upd_json_mode'])) return;
	$err = error_get_last();
	if (!$err || !in_array($err['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true)) return;
	if (!empty($GLOBALS['upd_body_open'])) {
		echo '<li class="step step-error"><span class="ico">✗</span><span class="txt">'.upd_h('脚本异常终止：'.$err['message']).'</span></li>';
		echo '</ul></div>';
		upd_foot();
	} else {
		echo '<div class="alert alert-error">'.upd_h('脚本异常终止：'.$err['message']).'</div>';
	}
});

/* ================= 页面基础 ================= */
function upd_h($s)
{
	return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function upd_flush()
{
	if (function_exists('ob_flush') && ob_get_level() > 0) {
		@ob_flush();
	}
	@flush();
}

function upd_head($title, $subtitle = '')
{
	$GLOBALS['upd_body_open'] = true;
	echo '<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>'.upd_h($title).'</title>
<style>
*{box-sizing:border-box;}
body{margin:0;padding:28px 16px 60px;background:#f2f5fa;color:#243043;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Hiragino Sans GB","Microsoft YaHei",Arial,sans-serif;font-size:14px;line-height:1.75;}
.wrap{max-width:860px;margin:0 auto;}
.header{background:linear-gradient(135deg,#1a73e8,#0b4ea2);color:#fff;padding:26px 30px;border-radius:14px 14px 0 0;box-shadow:0 6px 22px rgba(16,60,120,.16);}
.header h1{margin:0;font-size:22px;font-weight:600;letter-spacing:.5px;}
.header p{margin:8px 0 0;font-size:13px;opacity:.88;}
.card{background:#fff;padding:24px 30px;box-shadow:0 10px 30px rgba(16,60,120,.10);border-radius:0 0 14px 14px;}
.card + .card{margin-top:18px;border-radius:14px;}
.card h2{margin:0 0 14px;font-size:16px;font-weight:600;color:#1b2b45;padding-bottom:10px;border-bottom:1px solid #edf1f7;}
.muted{color:#7a8699;font-size:12.5px;}
.kv{display:flex;flex-wrap:wrap;gap:8px 26px;margin:10px 0 18px;}
.kv span{display:inline-block;}
.kv b{color:#1a73e8;font-weight:600;}
.alert{border-radius:10px;padding:14px 18px;margin:12px 0;font-size:14px;line-height:1.9;}
.alert strong{display:block;margin-bottom:4px;font-size:15px;}
.alert p{margin:6px 0 0;}
.alert-error{background:#fff1f0;border:1px solid #ffccc7;color:#b42318;}
.alert-warn{background:#fffbe6;border:1px solid #ffe58f;color:#8a6100;}
.alert-ok{background:#f0fbf4;border:1px solid #b7ebc9;color:#0a7d32;}
.log{list-style:none;margin:0;padding:0;max-height:420px;overflow:auto;background:#fafcff;border:1px solid #e6edf7;border-radius:10px;}
.step{display:flex;align-items:flex-start;gap:9px;padding:8px 14px;border-bottom:1px dashed #e7eef8;font-size:13px;word-break:break-all;}
.step:last-child{border-bottom:0;}
.step .ico{flex:0 0 16px;font-weight:700;text-align:center;line-height:22px;}
.step .txt{flex:1 1 auto;min-width:0;}
.step .time{flex:0 0 auto;color:#a4aebb;font-size:11.5px;line-height:22px;}
.step-success .ico,.step-success .txt{color:#0a7d32;}
.step-error .ico,.step-error .txt{color:#c62828;}
.step-warn .ico,.step-warn .txt{color:#a26a00;}
.step-info .ico,.step-info .txt{color:#4a5768;}
.actions{margin-top:22px;display:flex;flex-wrap:wrap;gap:12px;align-items:center;}
.btn{display:inline-block;padding:11px 30px;border:0;border-radius:8px;background:linear-gradient(135deg,#1a73e8,#0b57c2);color:#fff!important;text-decoration:none;font-size:15px;font-weight:600;letter-spacing:1px;cursor:pointer;box-shadow:0 6px 16px rgba(26,115,232,.28);transition:transform .15s ease,box-shadow .15s ease;}
.btn:hover{transform:translateY(-1px);box-shadow:0 9px 20px rgba(26,115,232,.36);}
.btn-gray{background:linear-gradient(135deg,#8a97a8,#6e7b8c);box-shadow:0 6px 16px rgba(110,123,140,.25);}
.btn-gray:hover{box-shadow:0 9px 20px rgba(110,123,140,.32);}
.path{display:inline-block;margin:4px 0;padding:5px 10px;background:#f3f6fb;border:1px solid #e2e9f3;border-radius:6px;font-family:Menlo,Consolas,monospace;font-size:12.5px;color:#24486e;word-break:break-all;}
code{font-family:Menlo,Consolas,monospace;background:#f3f6fb;padding:1px 5px;border-radius:4px;color:#24486e;}
ul.plain{margin:8px 0 0;padding-left:20px;}
ul.plain li{margin:4px 0;}
.upd-progress{height:22px;background:#eef3fa;border-radius:11px;overflow:hidden;margin:8px 0;border:1px solid #dce6f3;}
.upd-pct{height:100%;width:0;background:linear-gradient(135deg,#1a73e8,#0b57c2);color:#fff;font-size:12px;line-height:22px;text-align:center;transition:width .25s ease;}
.upd-errbox{background:#fff5f5;border:1px solid #f0b4b4;color:#8a1f1f;padding:12px 16px;font-size:13px;line-height:1.9;margin:12px 0;}
.upd-errbox .upd-errcode{display:inline-block;background:#c62828;color:#fff;border-radius:3px;padding:1px 8px;font-weight:bold;margin-right:8px;}
.upd-errbox .upd-errdetail{background:#fff;border:1px solid #f3d1d1;padding:8px;margin:6px 0;white-space:pre-wrap;word-break:break-all;font-size:12px;max-height:180px;overflow:auto;color:#6b1b1b;}
.upd-errbox .upd-errhint{color:#a14a4a;font-size:12px;margin:4px 0 8px;}
@media (max-width:640px){
	body{padding:14px 10px 40px;}
	.header{padding:20px 18px;border-radius:12px 12px 0 0;}
	.card{padding:18px;border-radius:0 0 12px 12px;}
	.header h1{font-size:18px;}
}
</style>
</head>
<body>
<div class="wrap">
	<div class="header">
		<h1>'.upd_h($title).'</h1>
		'.($subtitle !== '' ? '<p>'.upd_h($subtitle).'</p>' : '').'
	</div>';
	upd_flush();
}

function upd_foot()
{
	echo '</div></body></html>';
	upd_flush();
}

function upd_step($status, $msg)
{
	if (!empty($GLOBALS['upd_json_mode'])) {
		if (!isset($GLOBALS['upd_logs']) || !is_array($GLOBALS['upd_logs'])) $GLOBALS['upd_logs'] = array();
		$GLOBALS['upd_logs'][] = array('status' => $status, 'msg' => $msg, 't' => date('H:i:s'));
		upd_job_log_append('['.$status.'] '.$msg);
		return;
	}
	$icons = array('success' => '✓', 'error' => '✗', 'warn' => '!', 'info' => '·');
	$icon = isset($icons[$status]) ? $icons[$status] : '·';
	echo '<li class="step step-'.upd_h($status).'"><span class="ico">'.$icon.'</span><span class="txt">'.upd_h($msg).'</span><span class="time">'.date('H:i:s').'</span></li>';
	upd_flush();
}

function upd_home_url()
{
	$script = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', $_SERVER['SCRIPT_NAME']) : '/update.php';
	$dir = rtrim(dirname($script), '/');
	if ($dir === '' || $dir === '.') return '/index.php';
	return $dir.'/index.php';
}

function upd_home_button($text = '进入首页')
{
	echo '<div class="actions"><a class="btn" href="'.upd_h(upd_home_url()).'">'.upd_h($text).'</a></div>';
}

function upd_fatal($message, $detail = '')
{
	upd_head('升级终止', '当前流程已停止，未继续执行任何数据库操作');
	echo '<div class="card">';
	echo '<div class="alert alert-error"><strong>'.upd_h($message).'</strong>';
	if ($detail !== '') echo '<p>'.upd_h($detail).'</p>';
	echo '</div>';
	echo '<p class="muted">为避免数据风险，升级文件 update.php 已保留，排查并处理问题后可再次访问本页面重试。</p>';
	upd_home_button('返回首页');
	echo '</div>';
	$GLOBALS['upd_done'] = true;
	upd_foot();
	exit();
}

function upd_token()
{
	return hash_hmac('sha256', UPD_VERSION_TIME.'|'.__FILE__, 'seacms-db-align-update');
}

/* ================= 环境检测 ================= */
function upd_check_php()
{
	if (version_compare(PHP_VERSION, UPD_PHP_MIN, '<')) {
		return array('ok' => false, 'current' => PHP_VERSION);
	}
	return array('ok' => true, 'current' => PHP_VERSION);
}

function upd_collect_checks()
{
	$list = array();

	$php = upd_check_php();
	$list[] = array(
		'name'    => 'PHP 版本',
		'status'  => $php['ok'] ? 'ok' : 'error',
		'message' => '当前 '.$php['current'].'，要求 PHP '.UPD_PHP_MIN.' 及以上'
	);
	/* PHP 版本不满足时，其余检测已无意义 */
	if (!$php['ok']) return $list;

	$ver = upd_check_version();
	if ($ver['ok']) {
		$verMsg = '当前版本不新于升级脚本时间戳 '.UPD_VERSION_TIME.'，允许执行结构对齐';
	} elseif ($ver['error'] !== '') {
		$verMsg = $ver['error'];
	} else {
		$verMsg = 'data/admin/ver.json 时间戳与升级脚本不一致，请确认是否使用了对应版本的升级包';
	}
	$list[] = array(
		'name'    => '版本时间戳',
		'status'  => $ver['ok'] ? 'ok' : 'error',
		'message' => $verMsg
	);

	$db = upd_check_database();
	$list[] = array(
		'name'    => '数据库',
		'status'  => $db['ok'] ? 'ok' : 'error',
		'message' => $db['message']
	);

	return $list;
}

function upd_render_checks($checks)
{
	echo '<ul class="log">';
	foreach ($checks as $check) {
		$ok = ($check['status'] === 'ok');
		echo '<li class="step step-'.($ok ? 'success' : 'error').'">'
			.'<span class="ico">'.($ok ? '✓' : '✗').'</span>'
			.'<span class="txt"><b>'.upd_h($check['name']).'</b>：'.upd_h($check['message']).'</span>'
			.'</li>';
	}
	echo '</ul>';
}

/* ================= 版本校验 ================= */
function upd_check_version()
{
	if (!is_file(UPD_VER_FILE)) {
		return array('ok' => false, 'error' => '未找到 data/admin/ver.json 文件');
	}
	if (!is_readable(UPD_VER_FILE)) {
		return array('ok' => false, 'error' => 'data/admin/ver.json 文件不可读取，请检查文件权限');
	}
	$raw = @file_get_contents(UPD_VER_FILE);
	if ($raw === false || trim($raw) === '') {
		return array('ok' => false, 'error' => 'data/admin/ver.json 文件为空或读取失败');
	}
	$raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
	$data = json_decode($raw, true);
	if (!is_array($data)) {
		return array('ok' => false, 'error' => 'data/admin/ver.json 格式异常，不是合法的 JSON：'.json_last_error_msg());
	}
	if (!array_key_exists('time', $data)) {
		return array('ok' => false, 'error' => 'data/admin/ver.json 缺少 time 时间戳字段');
	}
	if (!is_scalar($data['time']) || !is_numeric($data['time'])) {
		return array('ok' => false, 'error' => 'data/admin/ver.json 中的 time 时间戳格式不正确');
	}
	if (intval($data['time']) > intval(UPD_VERSION_TIME)) {
		return array('ok' => false, 'error' => '当前站点版本新于本升级脚本，已阻止旧脚本降级数据库；请使用与当前版本匹配或更新的升级包');
	}
	return array('ok' => true, 'data' => $data);
}

/* ================= 数据库配置与连接 ================= */
function upd_load_db_config()
{
	$file = UPD_ROOT.'/data/common.inc.php';
	if (!is_file($file)) {
		throw new RuntimeException('未找到 data/common.inc.php，请确认网站已完成安装');
	}
	if (!is_readable($file)) {
		throw new RuntimeException('data/common.inc.php 不可读取，请检查文件权限');
	}

	$cfg_dbhost = $cfg_dbport = $cfg_dbname = $cfg_dbuser = $cfg_dbpwd = $cfg_dbprefix = '';
	$level = ob_get_level();
	ob_start();
	include $file;
	while (ob_get_level() > $level) {
		ob_end_clean();
	}

	if (!isset($cfg_dbname) || $cfg_dbname === '' || !isset($cfg_dbuser)) {
		throw new RuntimeException('data/common.inc.php 中缺少数据库名称或用户名配置');
	}

	return array(
		'host'   => isset($cfg_dbhost) ? $cfg_dbhost : 'localhost',
		'port'   => (int)(isset($cfg_dbport) && $cfg_dbport !== '' ? $cfg_dbport : 3306),
		'name'   => $cfg_dbname,
		'user'   => $cfg_dbuser,
		'pwd'    => isset($cfg_dbpwd) ? $cfg_dbpwd : '',
		'prefix' => isset($cfg_dbprefix) ? (string)$cfg_dbprefix : ''
	);
}

function upd_db_connect($cfg)
{
	if (!class_exists('mysqli')) {
		throw new RuntimeException('服务器未启用 mysqli 扩展，无法执行数据库升级');
	}
	mysqli_report(MYSQLI_REPORT_OFF);
	$db = @new mysqli($cfg['host'], $cfg['user'], $cfg['pwd'], $cfg['name'], $cfg['port']);
	if ($db->connect_errno) {
		throw new RuntimeException('数据库连接失败：'.$db->connect_error);
	}
	if (!@$db->set_charset('utf8mb4')) {
		@$db->set_charset('utf8');
	}
	// 保留非严格模式兼容旧版空字符串写入数值列；启用 ONLY_FULL_GROUP_BY 暴露非法分组查询
	@$db->query("SET sql_mode='ONLY_FULL_GROUP_BY,NO_ENGINE_SUBSTITUTION'");
	return $db;
}

function upd_effective_prefix($db, $prefix)
{
	if ($prefix !== '') return $prefix;
	/* 未配置前缀时，优先识别实际存在 sea_ 前缀表的旧站点 */
	$res = @$db->query("SHOW TABLES LIKE 'sea\\_admin'");
	if ($res instanceof mysqli_result) {
		$has = ($res->num_rows > 0);
		$res->free();
		if ($has) return 'sea_';
	}
	return '';
}

function upd_check_db_collation($db)
{
	$collation = $db->real_escape_string(UPD_COLLATE);
	$res = @$db->query("SELECT COLLATION_NAME FROM information_schema.COLLATIONS WHERE COLLATION_NAME = '".$collation."'");
	if ($res instanceof mysqli_result) {
		$has = ($res->num_rows > 0);
		$res->free();
		if ($has) return;
	}

	$version = '';
	$res = @$db->query('SELECT VERSION()');
	if ($res instanceof mysqli_result) {
		$row = $res->fetch_row();
		$version = isset($row[0]) ? (string)$row[0] : '';
		$res->free();
	}

	throw new RuntimeException(
		'当前 MySQL/MariaDB 不支持排序规则 '.UPD_COLLATE
		.'（服务器版本：'.($version !== '' ? $version : '未知').'）'
		.'，该排序规则需要 MySQL 5.5.3+ / MariaDB 10.x+（兼容 MySQL 5.6 与 MySQL 9.x），请检查数据库版本或字符集支持后重试'
	);
}

function upd_check_database()
{
	try {
		$cfg = upd_load_db_config();
		$db = upd_db_connect($cfg);

		$version = '';
		$res = @$db->query('SELECT VERSION()');
		if ($res instanceof mysqli_result) {
			$row = $res->fetch_row();
			$version = isset($row[0]) ? (string)$row[0] : '';
			$res->free();
		}

		upd_check_db_collation($db);
		@$db->close();

		return array(
			'ok'      => true,
			'message' => '连接成功（'.$cfg['host'].':'.$cfg['port'].' / '.$cfg['name'].'）'
				.($version !== '' ? '，MySQL '.$version : '')
				.'，排序规则 '.UPD_COLLATE.' 可用'
		);
	} catch (Throwable $e) {
		return array('ok' => false, 'message' => $e->getMessage());
	}
}

/* ================= SQL 解析 ================= */
function upd_map_table($name, $prefix)
{
	if (strpos($name, 'sea_') === 0) {
		return $prefix.substr($name, 4);
	}
	return $name;
}

function upd_parse_schema($sql, $prefix)
{
	$tables = array();
	if (preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_]+)`?\s*\((.*?)\)\s*(ENGINE=[^;]*);/is', $sql, $matches, PREG_SET_ORDER)) {
		foreach ($matches as $one) {
			$name = $one[1];
			$target = upd_map_table($name, $prefix);
			$raw = $one[0];
			if ($target !== $name) {
				$raw = preg_replace(
					'/^(\s*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?)'.preg_quote($name, '/').'(`?)/i',
					'${1}'.$target.'${2}',
					$raw,
					1
				);
			}
			$tables[$target] = array(
				'name'    => $target,
				'defs'    => upd_split_defs($one[2]),
				'options' => trim($one[3]),
				'raw'     => $raw
			);
		}
	}
	return $tables;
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
	/* MySQL 8.0.19+ 不再保留整数显示宽度，比较时统一去掉 */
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

function upd_norm_default($value)
{
	if ($value === null) return null;
	$value = (string)$value;
	if (preg_match('/^current_timestamp(\(\d*\))?$/i', $value)) return 'CURRENT_TIMESTAMP';
	return $value;
}

function upd_default_changed($parsed, $oldValue)
{
	$newValue = $parsed['has'] ? $parsed['value'] : null;
	return upd_norm_default($newValue) !== upd_norm_default($oldValue);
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

/* ================= 数据库对齐 ================= */
/* ================= 重复唯一键自动修复 ================= */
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
		upd_step('warn', '表 `'.$tableName.'` 自动补齐列 `'.$colDef['name'].'` 失败：'.$db->error);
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
					upd_step('warn', '表 `'.$tableName.'` 的唯一索引 `'.$idx['name'].'` 存在重复数据，已为新增列 `'.$newPart['name'].'` 回填唯一值（'.$fixed.' 行）');
				}
			} elseif (count($parts) === 1) {
				$p = $parts[0];
				$fixed = upd_repair_single_column_unique($db, $tableName, $oldCols[strtolower($p['name'])], $p['prefix']);
				if ($fixed > 0) {
					upd_step('warn', '表 `'.$tableName.'` 的唯一索引 `'.$idx['name'].'` 存在重复数据，已自动修复 `'.$p['name'].'`（'.$fixed.' 行）');
				}
			} else {
				$fixed = upd_repair_multi_column_unique_delete($db, $tableName, $parts);
				if ($fixed > 0) {
					upd_step('warn', '表 `'.$tableName.'` 的唯一索引 `'.$idx['name'].'` 存在重复数据，已自动删除重复行（'.$fixed.' 行）');
				}
			}
			$totalFixed += $fixed;
		}
	}
	return $totalFixed;
}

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
/* ================= 分步升级引擎 ================= */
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
		$defaultDiff = upd_default_changed(upd_parse_default($col['def']), $oc['COLUMN_DEFAULT']);
		if ($newType !== $oldType || $newNull !== $oc['IS_NULLABLE'] || $newAuto !== $oldAuto || $defaultDiff) { $colDiff = true; break; }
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

function upd_plan_schema($schema)
{
	global $updHeavyBytes, $updHeavyRows;
	$cfg = upd_load_db_config();
	$db = upd_db_connect($cfg);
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
	$cfg = upd_load_db_config();
	$prefix = upd_effective_prefix($db, $cfg['prefix']);
	if (!is_file(UPD_SQL_FILE)) throw new UpdError('sea-12', '未找到 install/seacms.sql');
	$sql = @file_get_contents(UPD_SQL_FILE);
	if ($sql === false || trim($sql) === '') throw new UpdError('sea-12', '读取 install/seacms.sql 失败');
	$schema = upd_parse_schema($sql, $prefix);
	if (empty($schema)) throw new UpdError('sea-04', '未能从 install/seacms.sql 解析出建表语句');
	return $schema;
}

function upd_execute_create_table($db, $task)
{
	global $updCollate;
	$tableName = $task['params']['table'];
	$schema = upd_load_package_schema($db);
	if (!isset($schema[$tableName])) throw new UpdError('sea-04', '升级包中未找到表 '.$tableName.' 的定义');
	if (upd_table_meta_row($db, $tableName) !== null) {
		upd_step('info', '数据表 '.$tableName.' 已存在，跳过创建');
		return array('task_done' => true, 'msg' => '');
	}
	$raw = $schema[$tableName]['raw'];
	$createSql = preg_replace('/ENGINE=\w+/i', 'ENGINE=InnoDB', $raw);
	$createSql = preg_replace('/DEFAULT\s+CHARSET=\w+(\s+COLLATE=\w+)?/i', 'DEFAULT CHARSET=utf8mb4 COLLATE='.$updCollate, $createSql);
	if (!$db->query($createSql)) throw new UpdError('sea-03', '数据表 '.$tableName.' 建表失败：'.$db->error);
	upd_step('success', '已创建新表 '.$tableName);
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
	if ($fixed > 0) upd_step('warn', '表 '.$tableName.' 已自动修复重复数据 '.$fixed.' 处');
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
					upd_step('warn', '表 '.$tableName.' 字段 '.$name.' 本地类型更大且现有数据超出新类型容量，已跳过修改以免数据截断');
					$prev = $name;
					continue;
				}
				upd_step('warn', '表 '.$tableName.' 字段 '.$name.' 类型容量收紧，已校验现有数据长度未超出新类型，继续执行修改');
			}
			$defaultDiff = upd_default_changed(upd_parse_default($col['def']), $oc['COLUMN_DEFAULT']);
			if ($typeDiff || $newNull !== $oc['IS_NULLABLE'] || $newAuto !== $oldAuto || $defaultDiff) {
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
	upd_step('success', '表 '.$tableName.' 结构已更新');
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
					upd_step('warn', '表 '.$tableName.' 字段 '.$col['name'].' 本地类型更大，影子表保留原字段定义以免数据截断');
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
	upd_step('success', '已创建表 '.$tableName.' 的影子表 '.$shadow);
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
		upd_step('success', '表 '.$tableName.' 数据复制完成，共 '.$copied.' 行');
		return array('task_done' => true, 'msg' => '表 '.$tableName.' 数据复制完成（'.$copied.' 行）');
	}
	upd_step('info', '表 '.$tableName.' 数据复制中，已复制 '.$copied.' 行');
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
			upd_step('info', '表 '.$tableName.' 已完成切换，跳过重复切换');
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
	upd_step('success', '表 '.$tableName.' 已切换到新结构，旧表备份为 '.$backup);
	return array('task_done' => true, 'msg' => '表 '.$tableName.' 已切换到新结构');
}

function upd_execute_rebuild_drop_old($db, $task)
{
	$tableName = $task['params']['table'];
	$backup = $task['params']['backup'];
	if (upd_table_meta_row($db, $backup) === null) return array('task_done' => true, 'msg' => '');
	if (!$db->query('DROP TABLE `'.str_replace('`', '``', $backup).'`')) throw new UpdError('sea-09', '删除旧备份表 '.$backup.' 失败：'.$db->error);
	upd_step('success', '旧备份表 '.$backup.' 已清理');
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
	if (!is_dir($updDir) && !@mkdir($updDir, 0755, true)) return null;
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


/* ================= 分步动作与主流程 ================= */
function upd_db_connect_or_fail()
{
	try {
		$cfg = upd_load_db_config();
		return upd_db_connect($cfg);
	} catch (Throwable $e) {
		throw new UpdError('sea-02', $e->getMessage());
	}
}

function upd_action_token_ok()
{
	$posted = isset($_POST['token']) ? (string)$_POST['token'] : '';
	return ($posted !== '' && hash_equals(upd_token(), $posted));
}

function upd_action_db_start()
{
	global $updJobFile;
	if (!upd_action_token_ok()) upd_fail('sea-19', '请求校验失败，请刷新升级页面后重试');
	if (!upd_job_lock_acquire()) upd_fail('sea-14', '已有另一个升级任务正在执行，请稍后重试');
	$job = upd_read_json_file($updJobFile);
	if ($job && !empty($job['tasks'])) {
		$sum = upd_job_summary($job);
		if (!empty($sum['last_error'])) {
			$sum['last_error']['state'] = $sum;
			$sum['last_error']['logs'] = array();
			upd_json($sum['last_error']);
		}
		upd_json(array('ok' => true, 'state' => $sum, 'logs' => array(), 'message' => '检测到未完成升级任务，继续执行'));
	}
	try {
		$db = upd_db_connect_or_fail();
		$schema = upd_load_package_schema($db);
		$db->close();
		$tasks = upd_plan_schema($schema);
	} catch (Throwable $e) {
		$code = ($e instanceof UpdError) ? $e->errCode : 'sea-04';
		$detail = ($e instanceof UpdError) ? $e->errDetail : $e->getMessage();
		upd_fail($code, $detail, array('step' => 'schema_plan'));
	}
	$job = array(
		'job_id'     => uniqid('upd_', true),
		'stage'      => 'db_running',
		'tasks'      => $tasks,
		'current'    => 0,
		'created_at' => time(),
		'updated_at' => time(),
		'lock'       => array('owner' => getmypid().'-'.mt_rand(1000, 9999), 'heartbeat' => time()),
		'last_error' => null
	);
	if (!upd_write_json_file($updJobFile, $job)) upd_fail('sea-14', '写入升级任务状态失败，请检查 data/update 目录权限');
	$sum = upd_job_summary($job);
	upd_json(array(
		'ok' => true,
		'state' => $sum,
		'logs' => array(array('status' => 'info', 'msg' => '数据库升级任务已生成，共 '.count($tasks).' 个步骤', 't' => date('H:i:s'))),
		'message' => '数据库升级任务已生成'
	));
}

function upd_action_db_step()
{
	global $updJobFile;
	if (!upd_action_token_ok()) upd_fail('sea-19', '请求校验失败，请刷新升级页面后重试');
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
	if (empty($res['ok'])) upd_json($res['error']);
	$res['logs'] = isset($res['logs']) ? $res['logs'] : array();
	upd_json($res);
}

function upd_action_db_status()
{
	global $updJobFile;
	$job = upd_read_json_file($updJobFile);
	if ($job) upd_json(array('ok' => true, 'state' => upd_job_summary($job), 'has_job' => true));
	upd_json(array('ok' => true, 'state' => null, 'has_job' => false));
}

function upd_action_finish()
{
	global $updJobFile, $updJobLog, $updJobLock;
	if (!upd_action_token_ok()) upd_fail('sea-19', '请求校验失败，请刷新升级页面后重试');
	if (!upd_job_lock_acquire()) upd_fail('sea-14', '已有另一个升级任务正在执行，请稍后重试');
	$job = upd_read_json_file($updJobFile);
	if ($job) {
		$sum = upd_job_summary($job);
		if (!$sum['done']) upd_fail('sea-14', '尚有未完成的数据库升级步骤，不能结束升级');
	}
	$selfFile = __FILE__;
	clearstatcache(true, $selfFile);
	if (function_exists('opcache_invalidate')) @opcache_invalidate($selfFile, true);
	$deleted = @unlink($selfFile);
	clearstatcache(true, $selfFile);
	$stillExists = file_exists($selfFile);
	@unlink($updJobFile);
	@unlink($updJobLog);
	@unlink($updJobLock);
	$logs = array();
	if ($deleted && !$stillExists) $logs[] = array('status' => 'success', 'msg' => '升级脚本已自动删除', 't' => date('H:i:s'));
	else $logs[] = array('status' => 'warn', 'msg' => '升级脚本自动删除失败，请手动删除', 't' => date('H:i:s'));
	ob_start();
	upd_step_log_end($stillExists);
	$html = ob_get_clean();
	upd_json(array(
		'ok' => true,
		'done' => true,
		'deleted' => ($deleted && !$stillExists),
		'still_exists' => $stillExists,
		'message' => '数据库升级流程全部完成',
		'logs' => $logs,
		'html' => $html
	));
}

/* 动作请求分发（先于页面检测执行） */
$updAction = isset($_GET['act']) ? (string)$_GET['act'] : '';
if ($updAction !== '') {
	$GLOBALS['upd_json_mode'] = true;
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
	if ($updAction === 'db_start') upd_action_db_start();
	if ($updAction === 'db_step') upd_action_db_step();
	if ($updAction === 'db_status') upd_action_db_status();
	if ($updAction === 'finish') upd_action_finish();
	upd_fail('sea-99', '未知的升级操作：'.$updAction);
}

/* ================= 主流程 ================= */
$checks = upd_collect_checks();
$failedNames = array();
foreach ($checks as $check) {
	if ($check['status'] !== 'ok') $failedNames[] = $check['name'];
}
if (!empty($failedNames)) {
	upd_head('升级终止', '前置检测未通过，未执行任何数据库操作');
	echo '<div class="card">';
	echo '<h2>检测结果</h2>';
	upd_render_checks($checks);
	echo '<div class="alert alert-error"><strong>检测未通过：'.upd_h(implode('、', $failedNames)).'</strong>';
	echo '<p>请根据上方提示处理问题后刷新本页面重新检测。升级文件 update.php 已保留。</p></div>';
	$refreshUrl = (isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', $_SERVER['SCRIPT_NAME']) : '/update.php').'?t='.time();
	echo '<div class="actions">';
	echo '<a class="btn" href="'.upd_h($refreshUrl).'">刷新重新检测</a>';
	echo '<a class="btn btn-gray" href="'.upd_h(upd_home_url()).'">返回首页</a>';
	echo '</div>';
	echo '</div>';
	$GLOBALS['upd_done'] = true;
	upd_foot();
	exit();
}

function upd_render_run_page($mode)
{
	$token = upd_token();
	$home = upd_home_url();
	upd_head('正在升级数据库', '升级已改为分步执行，请保持页面打开；中断后可刷新本页面继续');
	echo '<div id="app"><div class="card"><h2>升级进度</h2>';
	echo '<div class="upd-progress"><div class="upd-pct" id="updPct">0%</div></div>';
	echo '<p class="muted" id="dlInfo">等待开始...</p>';
	echo '<div class="upd-errbox" id="errorBox" style="display:none;">';
	echo '<div><span class="upd-errcode" id="errorCode">sea-99</span><b id="errorMain"></b></div>';
	echo '<div class="upd-errhint" id="errorHint"></div>';
	echo '<div class="upd-errdetail" id="errorDetailWrap" style="display:none;"><pre id="errorDetail" style="margin:0;white-space:pre-wrap;word-break:break-all;"></pre></div>';
	echo '<button type="button" class="btn" id="btnErrRetry">重试当前步骤</button> ';
	echo '<button type="button" class="btn" id="btnErrContinue" style="display:none;">继续升级</button> ';
	echo '<button type="button" class="btn btn-gray" id="btnErrDetail">查看技术详情</button>';
	echo '</div>';
	echo '<ul class="log" id="stepLog"><li class="step step-info"><span class="ico">·</span><span class="txt">等待开始...</span></li></ul>';
	echo '</div></div>';
	?>
<script type="text/javascript">
var TOKEN = <?php echo json_encode($token); ?>;
var HOME_URL = <?php echo json_encode($home); ?>;
var AUTO_MODE = <?php echo json_encode($mode); ?>;
var errRetryFn = null, errContinueFn = null;
function $(id){ return document.getElementById(id); }
function csrfForm(){ var fd = new FormData(); fd.append('token', TOKEN); return fd; }
function addStep(status, msg){
	var li = document.createElement('li');
	li.className = 'step step-' + (status === 'success' ? 'success' : (status === 'error' ? 'error' : (status === 'warn' ? 'warn' : 'info')));
	var ico = document.createElement('span'); ico.className = 'ico';
	ico.textContent = status === 'success' ? '✓' : (status === 'error' ? '✗' : (status === 'warn' ? '!' : '·'));
	var txt = document.createElement('span'); txt.className = 'txt'; txt.textContent = msg;
	var tm = document.createElement('span'); tm.className = 'time'; tm.textContent = new Date().toTimeString().substr(0,8);
	li.appendChild(ico); li.appendChild(txt); li.appendChild(tm);
	var log = $('stepLog');
	if (log && log.children.length === 1 && log.children[0].className.indexOf('step-info') >= 0) log.innerHTML = '';
	if (log) { log.appendChild(li); log.scrollTop = log.scrollHeight; }
}
function appendLogs(logs){ if(!logs||!logs.length) return; for(var i=0;i<logs.length;i++){ if(logs[i]&&logs[i].msg) addStep(logs[i].status||'info', logs[i].msg); } }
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
	return { ok:false, code:'sea-17', title:'网络请求中断', message:'错误代码sea-17，网络请求中断！', detail:detail?String(detail):'', hint:'升级进度已保存，可重试或刷新页面继续。', retryable:true, continuable:true };
}
function hideError(){ $('errorBox').style.display='none'; errRetryFn=null; errContinueFn=null; }
function showError(j, retryFn, continueFn){
	var e = normalizeError(j);
	$('errorCode').textContent = e.code;
	$('errorMain').textContent = e.message;
	$('errorHint').textContent = e.hint || '';
	$('errorDetail').textContent = e.detail || '无技术详情';
	$('errorDetailWrap').style.display = 'none';
	$('errorBox').style.display = 'block';
	errRetryFn = retryFn || null; errContinueFn = continueFn || null;
	$('btnErrRetry').style.display = (e.retryable && errRetryFn) ? 'inline-block' : 'none';
	$('btnErrContinue').style.display = (e.continuable && errContinueFn) ? 'inline-block' : 'none';
	addStep('error', e.message + (e.detail ? '（' + e.detail + '）' : ''));
}
function updateProgressFromState(st){
	if (!st) return;
	var pct = (typeof st.percent === 'number') ? st.percent : 0;
	if (st.done) pct = 100;
	$('updPct').style.width = pct + '%';
	$('updPct').textContent = pct + '%';
	if (typeof st.total === 'number' && st.total > 0) {
		var txt = '数据库升级：已完成 ' + (st.done_count||0) + ' / ' + st.total + ' 步';
		if (st.current && st.current.type) { txt += '　当前步骤：' + st.current.type; if (st.current.table) txt += '（' + st.current.table + '）'; }
		$('dlInfo').textContent = txt;
	}
}
function dbErrorHandlers(j){
	var err = normalizeError(j);
	var retry = function(){ hideError(); if (j.task_id) dbStep('retry', j.task_id); else dbStart(); };
	var cont = null;
	if (err.continuable) cont = function(){ hideError(); if (j.task_id) dbStep('continue', j.task_id); else dbStart(); };
	return {retry:retry, cont:cont};
}
function handleDbError(j){
	if (j && j.state) updateProgressFromState(j.state);
	var h = dbErrorHandlers(j);
	showError(j, h.retry, h.cont);
}
function handleDbNetwork(e, ctx){
	var retry = function(){
		hideError();
		if (ctx === 'finish') finishUpgrade();
		else if (ctx === 'start') dbStart();
		else dbStep();
	};
	var cont = function(){ window.location.reload(); };
	showError(networkError(e), retry, cont);
}
function dbStart(){
	hideError();
	$('dlInfo').textContent = '正在初始化数据库升级任务...';
	fetch('?act=db_start', { method:'POST', body:csrfForm(), cache:'no-store' })
		.then(function(r){ return r.json(); })
		.then(function(j){
			if (j.logs) appendLogs(j.logs);
			if (!j.ok) { handleDbError(j); return; }
			hideError();
			if (j.state) updateProgressFromState(j.state);
			if (j.state && j.state.done) { finishUpgrade(); return; }
			dbStep();
		})
		.catch(function(e){ handleDbNetwork(e, 'start'); });
}
function dbStep(mode, taskId){
	var fd = csrfForm();
	if (mode) fd.append('mode', mode);
	if (taskId) fd.append('task_id', String(taskId));
	fetch('?act=db_step', { method:'POST', body:fd, cache:'no-store' })
		.then(function(r){ return r.json(); })
		.then(function(j){
			if (j.logs) appendLogs(j.logs);
			if (!j.ok) { handleDbError(j); return; }
			hideError();
			if (j.state) updateProgressFromState(j.state);
			if (j.continued) { setTimeout(function(){ dbStep(); }, 60); return; }
			if (j.done || (j.state && j.state.done)) { addStep('success', '数据库升级步骤全部完成'); finishUpgrade(); return; }
			setTimeout(function(){ dbStep(); }, 60);
		})
		.catch(function(e){ handleDbNetwork(e, 'step'); });
}
function finishUpgrade(){
	hideError();
	addStep('info', '数据库升级步骤完成，正在清理升级脚本...');
	fetch('?act=finish', { method:'POST', body:csrfForm(), cache:'no-store' })
		.then(function(r){ return r.json(); })
		.then(function(j){
			if (j.logs) appendLogs(j.logs);
			if (!j.ok) { handleDbError(j); return; }
			if (j.html) { $('app').innerHTML = j.html; return; }
			addStep('success', j.message || '升级流程全部完成');
		})
		.catch(function(e){ handleDbNetwork(e, 'finish'); });
}
$('btnErrRetry').onclick = function(){ if (errRetryFn) { var fn=errRetryFn; fn(); } };
$('btnErrContinue').onclick = function(){ if (errContinueFn) { var fn=errContinueFn; fn(); } };
$('btnErrDetail').onclick = function(){ var w=$('errorDetailWrap'); w.style.display = w.style.display==='none'?'block':'none'; };
if (AUTO_MODE) {
	addStep('info', AUTO_MODE === 'resume' ? '检测到未完成的升级任务，继续执行...' : '开始数据库结构升级...');
	setTimeout(function(){ dbStart(); }, 100);
}
</script>
	<?php
	$GLOBALS['upd_done'] = true;
	upd_foot();
	exit();
}

$isPost = (isset($_SERVER['REQUEST_METHOD']) && strtoupper($_SERVER['REQUEST_METHOD']) === 'POST');
$existingJob = upd_read_json_file(UPD_JOB_FILE);
$hasJob = is_array($existingJob) && !empty($existingJob['tasks']);

if (!$isPost) {
	if ($hasJob) {
		upd_render_run_page('resume');
	}
	upd_head('数据库结构升级', '请确认是否继续执行数据库结构升级操作');
	echo '<div class="card">';
	echo '<h2>检测结果</h2>';
	upd_render_checks($checks);
	echo '<p class="muted">以上检测均通过。确认无误后，请点击下方按钮开始升级；点击取消则不做任何修改。</p>';
	echo '<div class="actions">';
	echo '<form method="post" action="" style="display:inline-block;margin:0;">';
	echo '<input type="hidden" name="confirm" value="1">';
	echo '<input type="hidden" name="token" value="'.upd_h(upd_token()).'">';
	echo '<button type="submit" class="btn">确认升级，继续执行</button>';
	echo '</form>';
	echo '<a class="btn btn-gray" href="'.upd_h(upd_home_url()).'">取消，返回首页</a>';
	echo '</div>';
	echo '</div>';
	$GLOBALS['upd_done'] = true;
	upd_foot();
	exit();
}

$postedToken = isset($_POST['token']) ? (string)$_POST['token'] : '';
$postedConfirm = isset($_POST['confirm']) ? (string)$_POST['confirm'] : '';
if ($postedConfirm !== '1' || !hash_equals(upd_token(), $postedToken)) {
	upd_fatal('无效的升级请求', '确认信息缺失或校验失败，请返回升级页面重新操作。');
}

upd_render_run_page($hasJob ? 'resume' : 'fresh');

/* ================= 结束页 ================= */
function upd_step_log_end($stillExists)
{
	$path = UPD_ROOT.'/update.php';
	echo '<div class="card">';
	echo '<div class="alert alert-ok"><strong>数据库升级已完成</strong><p>表结构、字段、索引、引擎与字符集已按 install/seacms.sql 完成对齐，数据库连接已关闭。</p></div>';
	echo '<div class="alert alert-warn"><strong>安全检查（重要）</strong>';
	echo '<p>请检查服务器根目录下是否仍存在该升级文件：</p>';
	echo '<span class="path">'.upd_h($path).'</span>';
	if ($stillExists) {
		echo '<p><b>检测到该文件仍然存在，请务必通过 FTP / 文件管理器立即手动删除，以保障系统安全。</b></p>';
	} else {
		echo '<p>脚本已自动删除；如您在其他目录或备份中仍保留该文件，也请一并删除，以保障系统安全。</p>';
	}
	echo '</div>';
	echo '<p class="muted">确认该文件已删除后，可点击下方按钮进入网站首页。</p>';
	upd_home_button('进入首页');
	echo '</div>';
}

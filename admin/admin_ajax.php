<?php 
require_once(dirname(__FILE__)."/config.php");
require_once(sea_INC."/charset.func.php");
require_once(sea_INC."/meili_search.php");
AjaxHead();
if(empty($action))
{
	$action = '';
}
$id = empty($id) ? 0 : intval($id);

if($action=="checkversion")
{
	@header('Content-Type: application/json; charset=utf-8');
	@header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
	$verRepo      = 'haiyang856/seacms';
	$verBranch    = 'main';
	$verLocalFile = sea_ROOT.'/data/admin/ver.json';
	$verCacheFile = sea_ROOT.'/data/admin/ver_check.json';
	$verCacheTTL  = 86400;

	$verNorm = function($data) {
		if (!is_array($data) || !isset($data['ver'])) return null;
		return array(
			'ver'  => (string)$data['ver'],
			'time' => isset($data['time']) ? (int)$data['time'] : 0,
			'info' => (isset($data['info']) && is_array($data['info'])) ? $data['info'] : array()
		);
	};
	$verLocal = array('ver' => '', 'time' => 0, 'info' => array());
	if (is_file($verLocalFile)) {
		$tmp = $verNorm(json_decode(@file_get_contents($verLocalFile), true));
		if ($tmp !== null) $verLocal = $tmp;
	}

	$verRemote = null;
	$verCacheFresh = false;
	if (is_file($verCacheFile)) {
		$verCached = json_decode(@file_get_contents($verCacheFile), true);
		if (is_array($verCached) && isset($verCached['ctime'], $verCached['data'])) {
			$verRemote = $verNorm($verCached['data']);
			if ($verRemote !== null && time() - (int)$verCached['ctime'] < $verCacheTTL) {
				$verCacheFresh = true;
			}
		}
	}

	if (!$verCacheFresh) {
		$verRaw  = 'https://raw.githubusercontent.com/'.$verRepo.'/'.$verBranch.'/data/admin/ver.json';
		// 优先走国内可用代理，最后再直连 GitHub，单次连接超时缩短为 2 秒
		$verUrls = array(
			'https://ghproxy.net/'.$verRaw,
			'https://gh-proxy.com/'.$verRaw,
			'https://ghfast.top/'.$verRaw,
			$verRaw
		);
		$verFetched = null;
		if (function_exists('curl_init')) {
			$verStart = microtime(true);
			foreach ($verUrls as $verUrl) {
				if (microtime(true) - $verStart > 5) break;
				$ch = curl_init($verUrl);
				curl_setopt_array($ch, array(
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_FOLLOWLOCATION => true,
					CURLOPT_MAXREDIRS      => 5,
					CURLOPT_CONNECTTIMEOUT => 2,
					CURLOPT_TIMEOUT        => 3,
					CURLOPT_SSL_VERIFYPEER => true,
					CURLOPT_SSL_VERIFYHOST => 2,
					CURLOPT_USERAGENT      => 'SeaCMS-Updater/1.0'
				));
				$body = curl_exec($ch);
				$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
				if ($body === false || $code < 200 || $code >= 400) continue;
				$tmp = $verNorm(json_decode($body, true));
				if ($tmp !== null) {
					$verFetched = $tmp;
					break;
				}
			}
		}
		if ($verFetched !== null) {
			$verRemote = $verFetched;
			@file_put_contents($verCacheFile, json_encode(array(
				'ctime' => time(),
				'data'  => $verFetched
			), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
		}
	}

	if ($verRemote === null) {
		echo json_encode(array('ok' => 0, 'msg' => '无法获取最新版本信息'), JSON_UNESCAPED_UNICODE);
		exit();
	}
	echo json_encode(array(
		'ok'            => 1,
		'hasNew'        => ((int)$verRemote['time'] !== (int)$verLocal['time']),
		'remoteVer'     => $verRemote['ver'],
		'remoteTimeText'=> $verRemote['time'] > 0 ? date('Y-m-d', $verRemote['time']) : '未知',
		'localVer'      => $verLocal['ver'] !== '' ? $verLocal['ver'] : '未知',
		'localTimeText' => $verLocal['time'] > 0 ? date('Y-m-d', $verLocal['time']) : '未知'
	), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit();
}
elseif($action=="gettopicdes")
{
	$query="select des from `sea_topic` where id='$id'";
	$row=$dsql->GetOne($query);
	if(!$row)
	{
		echo "err";
	}else{
		$row=is_array($row)?$row:array(); echo htmlspecialchars(stripslashes(decodeHtml($row['des'])));
	}
}
elseif($action=="submittopicdes")
{
	$f_id = empty($f_id) ? 0 : intval($f_id);
	$f_des=gbutf8(UnicodeUrl2Gbk(TrimMsg($f_des)));
	$upquery="update `sea_topic` set des='$f_des' where id='$f_id'";
	if(!$dsql->ExecuteNoneQuery($upquery))
	{
		echo "err";
	}else{
		if (function_exists('sea_bump_topic_cache')) { sea_bump_topic_cache(); }
		echo "ok";
	}
}
elseif($action=="submitstate")
{
	$upquery="update `sea_data` set v_state='$state' where v_id='$id'";
	if(!$dsql->ExecuteNoneQuery($upquery)){
		echo "err";
	}else{
		meili_sync_video($id, 'upsert');
		echo "submitok";
	}
}
elseif($action=="select")
{
	echo makeTopicSelect("topicselect","...请选择专题...",$topicid);
	echo "<input type=\"button\" value=\"确定\" onclick='submitVideoTopic($id)' /> <input type=\"button\" value=\"取消\" onclick='closeWin()' />";
}
elseif($action=="submittopic")
{
	$upquery="update `sea_data` set v_topic='$topic' where v_id='$id'";
	if(!$dsql->ExecuteNoneQuery($upquery)){
		echo "err";
	}else{
		meili_sync_video($id, 'upsert');
		echo "submitok";
	}
}
elseif($action=='commend'){
	if($type)
	$upquery="update `sea_news` set n_commend='$commendid' where n_id='$id'";
	else
	$upquery="update `sea_data` set v_commend='$commendid' where v_id='$id'";
	if(!$dsql->ExecuteNoneQuery($upquery))
	{
		echo "err";
	}else{
		if (!$type) meili_sync_video($id, 'upsert');
		echo "submitok";
	}
}
elseif($action=="updatepic")
{
	$row=$dsql->GetOne("select count(*) as dd from sea_data where instr(v_pic,'#err')=0 and instr(v_pic,'http')<>0");
	$row=is_array($row)?$row:array(); $num=$row['dd'];
	echo $num;
}
elseif($action=="checkrepeat")
{
	$v_name=addslashes((string)($_GET["v_name"] ?? ''));
	$row=$dsql->GetOne("select count(*) as dd from sea_data where v_name='$v_name'");
	$row=is_array($row)?$row:array(); $num=$row['dd'];
	if($num==0){echo "ok";}else{echo "err";}
}
elseif($action=="getselflabel")
{
	$query="select tagcontent from `sea_mytag` where aid='$id'";
	$row=$dsql->GetOne($query);
	if(!$row)
	{
		echo "err";
	}else{
		$row=is_array($row)?$row:array(); echo htmlspecialchars($row['tagcontent']);
	}
}
elseif($action=="checkuser")
{
	if(m_ereg("[^0-9a-zA-Z_@!\.-]",$username)) exit('no');
	$row=$dsql->GetOne("select count(*) as dd from sea_admin where name='$username'");
	$row=is_array($row)?$row:array(); $num=$row['dd'];
	if($num==0){echo "0";}else{echo "1";}
}
elseif($action=="updatecache")
{
	$fileOk = cache_clear(sea_ROOT.'/data/cache');
	require_once(sea_ROOT.'/data/config.cache.inc.php');
	// 清理缓存：文件缓存与 Redis 缓存同步清理，不依赖当前前台缓存类型配置
	$redisOk = true;
	$redisErr = '';
	if (class_exists('Redis')) {
		try {
			$redisHost = isset($cfg_redishost) && trim((string)$cfg_redishost) !== '' ? trim((string)$cfg_redishost) : '127.0.0.1';
			$redisPort = isset($cfg_redisport) ? intval($cfg_redisport) : 6379;
			if ($redisPort <= 0) {
				$redisPort = 6379;
			}
			$redisPsw = isset($cfg_redispsw) ? (string)$cfg_redispsw : '';
			$redis = new Redis();
			if (!@$redis->connect($redisHost, $redisPort, 0.5)) {
				$redisOk = false;
				$redisErr = 'Redis 连接失败';
			} else {
				if ($redisPsw !== '' && !@$redis->auth($redisPsw)) {
					$redisOk = false;
					$redisErr = 'Redis 认证失败';
				} else {
					// 仅按本站缓存前缀精确清理，避免 flushall 误删同实例其他应用数据
					if (function_exists('redis_cache_prefix')) {
						$prefix = redis_cache_prefix();
					} else {
						$mark = isset($cfg_cachemark) ? preg_replace('/[^a-zA-Z0-9_.\-]/', '', trim((string)$cfg_cachemark)) : '';
						if ($mark === '') $mark = 'seacms';
						$prefix = rtrim($mark, ':') . ':';
					}
					$pattern = $prefix . '*';
					$iterator = null;
					$loops = 0;
					while ($loops++ < 100000) {
						$keys = @$redis->scan($iterator, $pattern, 500);
						if ($keys === false) {
							$redisOk = false;
							$redisErr = 'Redis 扫描缓存键失败';
							break;
						}
						if (!empty($keys)) {
							if (@$redis->del($keys) === false) {
								$redisOk = false;
								$redisErr = 'Redis 删除缓存键失败';
								break;
							}
						}
						if ($iterator === 0 || $iterator === null) {
							break;
						}
					}
				}
				@$redis->close();
			}
		} catch (Throwable $e) {
			$redisOk = false;
			$redisErr = 'Redis 清理失败: ' . $e->getMessage();
		}
	}
	if (!$fileOk) {
		echo 'err: 文件缓存清理失败，请检查 data/cache 目录写权限';
	} elseif (!$redisOk) {
		echo 'err: ' . preg_replace('/[\r\n]+/', ' ', $redisErr);
	} else {
		echo 'ok';
	}
}
elseif($action=="clearColHis")
{
	delFile(sea_ROOT.'/data/cache/collect_xml.php');
	echo "ok";
}
elseif($action=="locks")
{
	$row=$dsql->GetOne("select password as dd from sea_admin where name='".addslashes(stripslashes((string)$uname))."'");
	$row=is_array($row)?$row:array(); $spwd=(string)($row['dd'] ?? '');
	if($spwd!=='' && sea_password_check(stripslashes((string)$upwd), $spwd)){echo "ok";}else{echo "err";}
}
else
{
echo "ok";
}
?>
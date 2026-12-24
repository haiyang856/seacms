<?php
header('Content-Type:text/html;charset=utf-8');
require_once(dirname(__FILE__)."/config.php");
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
CheckPurview();
require_once(sea_INC.'/ai.php');
require_once(sea_INC.'/meili_search.php');

// AI 处理类接口统一校验总开关，避免关闭总开关后仍被直接调用
function ai_admin_require_open($requireProvider = true)
{
	$cfg = deepseek_load_config();
	if($cfg['open'] !== 'on' || ($requireProvider && empty(deepseek_ai_active_providers($cfg))))
	{
		echo json_encode(array('ok'=>false, 'error'=>'AI 功能未开启'), JSON_UNESCAPED_UNICODE);
		exit;
	}
	return $cfg;
}

// 释放会话锁：AJAX 动作会并发触发多个请求，避免被会话文件锁串行化（页面渲染时不释放，保证 CSRF 令牌可写入会话）
if($action != '' && function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE) session_write_close();

// ====== 批量 AI：获取待处理视频列表 ======
if($action=="batch_list")
{
	header('Content-Type: application/json; charset=utf-8');
	$cfg = deepseek_load_config();
	if($cfg['open'] !== 'on' || empty(deepseek_ai_active_providers($cfg)))
	{
		echo json_encode(array('ok'=>false, 'error'=>'AI 未开启或没有可用的接口'), JSON_UNESCAPED_UNICODE);
		exit;
	}
	$dsql->SetQuery("SELECT v_id,v_name FROM sea_data WHERE v_ai=0 AND v_name<>'' AND v_recycled=0 ORDER BY v_id ASC");
	$dsql->Execute("bl");
	$list = array();
	while($row = $dsql->GetArray("bl"))
	{
		$list[] = array('v_id'=>intval($row['v_id']), 'v_name'=>trim($row['v_name']));
	}
	echo json_encode(array('ok'=>true, 'total'=>count($list), 'list'=>$list), JSON_UNESCAPED_UNICODE);
	exit;
}

// ====== 批量 AI：全局并发槽位（避免多标签/多人同时批量触发接口限流） ======
function ai_batch_acquire_slot($max = 2, $waitSeconds = 20)
{
	$dir = sea_DATA.'/cache';
	if(!is_dir($dir)) @mkdir($dir, 0755, true);
	$deadline = time() + max(1, intval($waitSeconds));
	do
	{
		for($i = 0; $i < $max; $i++)
		{
			$fp = @fopen($dir.'/ai_batch_slot_'.$i.'.lock', 'c');
			if(!$fp) continue;
			if(flock($fp, LOCK_EX | LOCK_NB)) return $fp;
			fclose($fp);
		}
		usleep(200000);
	} while(time() < $deadline);
	return null;
}

// ====== 批量 AI：处理单条视频 ======
if($action=="batch_process")
{
	header('Content-Type: application/json; charset=utf-8');
	ai_admin_require_open();
	@set_time_limit(600);

	// 全局并发限制：拿不到槽位也继续执行（不阻塞），仅起削峰作用
	$__slot = ai_batch_acquire_slot(2, 20);
	if($__slot)
	{
		register_shutdown_function(function() use ($__slot) { @flock($__slot, LOCK_UN); @fclose($__slot); });
	}

	$vid = isset($_POST['v_id']) ? intval($_POST['v_id']) : 0;
	if($vid <= 0) { echo json_encode(array('ok'=>false,'error'=>'无效 v_id')); exit; }

	// 填充项（与视频编辑页 AI 填写范围一致）
	$scopeRaw = isset($_POST['scope']) ? trim($_POST['scope']) : 'basic,content';
	$scope = array();
	foreach(explode(',', $scopeRaw) as $one)
	{
		$one = trim($one);
		if(in_array($one, array('basic','content','episode','role','cast'), true)) $scope[$one] = 1;
	}
	if(empty($scope)) $scope = array('basic'=>1, 'content'=>1);

	// 查视频
	$vrow = $dsql->GetOne("SELECT v_id,v_name,tid,v_ai,v_publishyear,v_publisharea,v_actor,v_director,v_jq FROM sea_data WHERE v_id={$vid}");
	if(!$vrow) { echo json_encode(array('ok'=>false,'error'=>'视频不存在')); exit; }
	$vrow=is_array($vrow)?$vrow:array(); if(intval($vrow['v_ai']) === 1) { echo json_encode(array('ok'=>true,'skipped'=>true,'msg'=>'已标记处理完成')); exit; }

	$vname = trim($vrow['v_name']);
	if($vname === '') { echo json_encode(array('ok'=>false,'error'=>'视频名称为空')); exit; }

	// 站内已知资料与真实集数：给 AI 消歧，并按真实集数限制分集上限
	$aiMeta = array(
		'year'     => intval($vrow['v_publishyear']) > 0 ? intval($vrow['v_publishyear']) : '',
		'area'     => isset($vrow['v_publisharea']) ? trim($vrow['v_publisharea']) : '',
		'actor'    => isset($vrow['v_actor']) ? trim($vrow['v_actor']) : '',
		'director' => isset($vrow['v_director']) ? trim($vrow['v_director']) : '',
		'jqtype'   => isset($vrow['v_jq']) ? trim($vrow['v_jq']) : '',
	);
	$playRow = $dsql->GetOne("SELECT body FROM sea_playdata WHERE v_id={$vid}");
	$totalEp = ai_playdata_episode_count(is_array($playRow) && isset($playRow['body']) ? $playRow['body'] : '');
	$aiMeta['episodes'] = $totalEp;

	$warnings = array();
	$notes    = array();
	$done     = 0;
	$now      = time();

	// 基本资料 / 内容介绍
	if(isset($scope['basic']) || isset($scope['content']))
	{
		// TMDB 优先，未配置或不可用时改用 AI
		$result = ai_tmdb_fetch_video($vname, $aiMeta);
		if(empty($result['ok'])) $result = deepseek_fetch_video($vname, $aiMeta);
		if($result['ok'])
		{
			$d = $result['data'];

			// AI 识别到的是另一部作品：清空资料，避免把别的影视剧数据写进来
			if(!empty($result['mismatch']))
			{
				$refTitle = isset($result['ref']['title']) ? $result['ref']['title'] : '其他作品';
				$refYear  = isset($result['ref']['year']) ? $result['ref']['year'] : '年份不明';
				$warnings[] = '基本资料：AI 识别为《'.$refTitle.'》（'.$refYear.'），与站内资料不一致，已跳过';
				$d = array_fill_keys(array_keys($d), '');
			}

			if(isset($scope['basic']))
			{
				// 仅写入 AI 返回非空的字段，避免拿不到数据时把原有资料清空
				$sets = array();
				if(trim($d['directors']) !== '')     $sets[] = "v_director='".addslashes($d['directors'])."'";
				if(trim($d['actors']) !== '')        $sets[] = "v_actor='".addslashes($d['actors'])."'";
				if(trim($d['keywords']) !== '')      $sets[] = "v_tags='".addslashes($d['keywords'])."'";
				if(trim($d['jqtype']) !== '')        $sets[] = "v_jq='".addslashes($d['jqtype'])."'";
				$v_publishyear = intval($d['release_year']);
				if($v_publishyear > 0)               $sets[] = "v_publishyear={$v_publishyear}";
				if(trim($d['language']) !== '')      $sets[] = "v_lang='".addslashes($d['language'])."'";
				if(trim($d['region']) !== '')        $sets[] = "v_publisharea='".addslashes($d['region'])."'";
				$v_douban = floatval($d['douban_score']);
				if($v_douban > 0)                    $sets[] = "v_douban={$v_douban}";

				if(!empty($sets))
				{
					$upd = "UPDATE sea_data SET ".implode(',', $sets)." WHERE v_id={$vid}";
					if($dsql->ExecuteNoneQuery($upd)) $done++;
					else $warnings[] = '基本资料/SQL更新失败: '.$dsql->GetError();
				}
				else $notes[] = '基本资料：AI 未返回数据';
			}

			if(isset($scope['content']))
			{
				$v_content = trim($d['description']);
				if($v_content !== '')
				{
					$contentSql = addslashes($v_content);
					$dsql->ExecuteNoneQuery("UPDATE sea_content SET body='{$contentSql}' WHERE v_id={$vid}");
					$done++;
				}
				else $notes[] = '内容介绍：AI 未返回数据';
			}
		}
		else
		{
			$warnings[] = '基本资料/'.$result['error'];
		}
	}

	// 分集剧情
	if(isset($scope['episode']))
	{
		// TMDB 优先，未配置或不可用时改用 AI
		$result = ai_tmdb_fetch_episodes($vname, $aiMeta, $totalEp);
		if(empty($result['ok'])) $result = deepseek_fetch_episodes($vname, $aiMeta, $totalEp);
		if($result['ok'])
		{
			if(!empty($result['mismatch']))
			{
				$refTitle = isset($result['ref']['title']) ? $result['ref']['title'] : '其他作品';
				$refYear  = isset($result['ref']['year']) ? $result['ref']['year'] : '年份不明';
				$warnings[] = '分集剧情：AI 识别为《'.$refTitle.'》（'.$refYear.'），与站内资料不一致，已跳过';
			}
			else
			{
				$epCnt = 0;
				foreach($result['episodes'] as $ep)
				{
					$num   = intval($ep['num']);
					$title = isset($ep['title']) ? $ep['title'] : '';
					$plot  = isset($ep['plot']) ? $ep['plot'] : '';
					// 占位内容（未知/暂无…）不写入
					if(deepseek_is_placeholder_title($title)) $title = '';
					if(deepseek_is_placeholder($plot, 120)) $plot = '';
					if($num < 1 || ($title === '' && $plot === '')) continue;
					$dup = $dsql->GetOne("SELECT id FROM sea_v_episode WHERE v_id={$vid} AND e_num={$num}");
					if(is_array($dup)) continue;
					$titleSql = $dsql->realescape($title);
					$plotSql  = $dsql->realescape($plot);
					$dsql->ExecuteNoneQuery("INSERT INTO sea_v_episode(v_id,e_num,e_title,e_plot,e_sort,e_state,addtime) VALUES({$vid},{$num},'{$titleSql}','{$plotSql}',0,1,{$now})");
					$epCnt++;
				}
				if($epCnt > 0) { $done++; $notes[] = '分集剧情：新增 '.$epCnt.' 集'; }
				else $notes[] = '分集剧情：AI 未返回新数据';
				if(!empty($result['partial']) && !empty($result['error'])) $warnings[] = '分集剧情（已获取部分）: '.$result['error'];
			}
		}
		else
		{
			$warnings[] = '分集剧情/'.$result['error'];
		}
	}

	// 角色表 / 演员表（共用一次 AI 请求）
	if(isset($scope['role']) || isset($scope['cast']))
	{
		// TMDB 定角色/演员 + AI 补角色简介；TMDB 不可用时改用纯 AI
		$result = ai_fetch_roles_hybrid($vname, $aiMeta);
		if(empty($result['ok'])) $result = deepseek_fetch_roles($vname, $aiMeta);
		if($result['ok'])
		{
			if(!empty($result['mismatch']))
			{
				$refTitle = isset($result['ref']['title']) ? $result['ref']['title'] : '其他作品';
				$refYear  = isset($result['ref']['year']) ? $result['ref']['year'] : '年份不明';
				$warnings[] = '角色/演员：AI 识别为《'.$refTitle.'》（'.$refYear.'），与站内资料不一致，已跳过';
			}
			else
			{
			$roles = $result['roles'];

			if(isset($scope['role']))
			{
				$roleCnt = 0; $sort = 0;
				foreach($roles as $it)
				{
					$name = isset($it['name']) ? trim($it['name']) : '';
					if($name === '' || deepseek_is_placeholder($name, 40)) continue;
					$nameSql = $dsql->realescape($name);
					$dup = $dsql->GetOne("SELECT id FROM sea_v_role WHERE v_id={$vid} AND r_name='{$nameSql}'");
					if(is_array($dup)) { $sort++; continue; }
					$intro = isset($it['intro']) ? $it['intro'] : '';
					if(deepseek_is_placeholder($intro, 120)) $intro = '';
					$introSql = $dsql->realescape($intro);
					$dsql->ExecuteNoneQuery("INSERT INTO sea_v_role(v_id,r_name,r_intro,r_sort,addtime) VALUES({$vid},'{$nameSql}','{$introSql}',{$sort},{$now})");
					$sort++; $roleCnt++;
				}
				if($roleCnt > 0) { $done++; $notes[] = '角色表：新增 '.$roleCnt.' 个'; }
				else $notes[] = '角色表：AI 未返回新数据';
			}

			if(isset($scope['cast']))
			{
				$castCnt = 0; $sort = 0;
				foreach($roles as $it)
				{
					$actor = isset($it['actor']) ? trim($it['actor']) : '';
					if($actor === '' || deepseek_is_placeholder($actor, 40)) continue;
					$role  = isset($it['name']) ? trim($it['name']) : '';
					if(deepseek_is_placeholder($role, 40)) continue;
					$actorSql = $dsql->realescape($actor);

					$credit = $dsql->GetOne("SELECT id FROM sea_credits WHERE (name='{$actorSql}' OR uniqname='{$actorSql}') AND type=1 ORDER BY ischeck DESC,id ASC LIMIT 1");
					if(is_array($credit))
					{
						$c_id = intval($credit['id']);
					}
					else
					{
						$dsql->ExecuteNoneQuery("INSERT INTO sea_credits(name,uniqname,ename,type,sex,area,birthday,pic,intro,ischeck,addtime) VALUES('{$actorSql}','{$actorSql}','',1,0,'','','','',1,{$now})");
						$c_id = intval($dsql->GetLastID());
						if ($c_id > 0) meili_sync_credit($c_id, 'upsert');
					}

					$role_id = 0;
					if($role !== '')
					{
						$roleSql = $dsql->realescape($role);
						$rr = $dsql->GetOne("SELECT id FROM sea_v_role WHERE v_id={$vid} AND r_name='{$roleSql}'");
						if(is_array($rr))
						{
							$role_id = intval($rr['id']);
						}
						else
						{
							$dsql->ExecuteNoneQuery("INSERT INTO sea_v_role(v_id,r_name,r_intro,r_sort,addtime) VALUES({$vid},'{$roleSql}','',0,{$now})");
							$role_id = intval($dsql->GetLastID());
						}
					}

					$dup = $dsql->GetOne("SELECT id FROM sea_v_cast WHERE v_id={$vid} AND c_id={$c_id} AND role_id={$role_id}");
					if(is_array($dup)) { $sort++; continue; }
					$roleNameSql = $dsql->realescape($role);
					$dsql->ExecuteNoneQuery("INSERT INTO sea_v_cast(v_id,c_id,role_id,role_name,cast_type,cast_sort,addtime) VALUES({$vid},{$c_id},{$role_id},'{$roleNameSql}',1,{$sort},{$now})");
					$sort++; $castCnt++;
				}
				if($castCnt > 0) { $done++; $notes[] = '演员表：新增 '.$castCnt.' 条'; }
				else $notes[] = '演员表：AI 未返回新数据';
			}
			}
		}
		else
		{
			$warnings[] = '角色/演员/'.$result['error'];
		}
	}

	if($done === 0 && !empty($warnings))
	{
		echo json_encode(array('ok'=>false,'error'=>implode('；', $warnings)), JSON_UNESCAPED_UNICODE);
		exit;
	}

	// 标记已处理（下次批量自动跳过；如需重填其它项目请先“重新处理所有数据”）
	$dsql->ExecuteNoneQuery("UPDATE sea_data SET v_ai=1 WHERE v_id={$vid}");

	echo json_encode(array(
		'ok'=>true,
		'skipped'=>false,
		'msg'=>'成功',
		'v_id'=>$vid,
		'v_name'=>$vname,
		'notes'=>$notes,
		'warnings'=>$warnings
	), JSON_UNESCAPED_UNICODE);
	exit;
}

// ====== 重置所有 v_ai=0 ======
if($action=="batch_reset")
{
	header('Content-Type: application/json; charset=utf-8');
	$cnt = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_data WHERE v_recycled=0 AND v_name<>''");
	$cnt=is_array($cnt)?$cnt:array(); $total = intval($cnt['c']);
	if($total === 0){ echo json_encode(array('ok'=>true,'total'=>0)); exit; }
	$dsql->ExecuteNoneQuery("UPDATE sea_data SET v_ai=0 WHERE v_recycled=0 AND v_name<>''");
	echo json_encode(array('ok'=>true,'total'=>$total), JSON_UNESCAPED_UNICODE);
	exit;
}

// ====== 演职人员 AI 填充：统计 ======
if($action=="credits_ai_stats")
{
	header('Content-Type: application/json; charset=utf-8');
	$stats = array(
		'1' => array('total'=>0, 'filled'=>0, 'pending'=>0),
		'2' => array('total'=>0, 'filled'=>0, 'pending'=>0),
	);
	$dsql->SetQuery("SELECT c.type AS tp,COUNT(*) AS total,"
		."SUM(CASE WHEN c.ename<>'' AND c.area<>'' AND c.birthday<>'' AND c.sex>0 AND CHAR_LENGTH(IFNULL(c.intro,''))>=80 THEN 1 ELSE 0 END) AS filled "
		."FROM sea_credits c GROUP BY c.type");
	$dsql->Execute("cs1");
	while($row = $dsql->GetArray("cs1"))
	{
		$tp = intval($row['tp']);
		if(!isset($stats[$tp])) continue;
		$stats[$tp]['total']  = intval($row['total']);
		$stats[$tp]['filled'] = intval($row['filled']);
	}
	$dsql->SetQuery("SELECT c.type AS tp,COUNT(*) AS cnum FROM sea_credits c "
		."LEFT JOIN sea_ai_credits_fill f ON f.cid=c.id "
		."WHERE c.name<>'' AND f.cid IS NULL AND (c.ename='' OR c.area='' OR c.birthday='' OR c.sex=0 OR CHAR_LENGTH(IFNULL(c.intro,''))<80) "
		."GROUP BY c.type");
	$dsql->Execute("cs2");
	while($row = $dsql->GetArray("cs2"))
	{
		$tp = intval($row['tp']);
		if(!isset($stats[$tp])) continue;
		$stats[$tp]['pending'] = intval($row['cnum']);
	}
	$cfg = deepseek_load_config();
	$__picRow = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_credits WHERE name<>'' AND pic=''");
	$__picRow = is_array($__picRow) ? $__picRow : array();
	echo json_encode(array(
		'ok'         => true,
		'aiReady'    => ($cfg['open'] === 'on' && !empty(deepseek_ai_active_providers($cfg))),
		'aiOpen'     => ($cfg['open'] === 'on'),
		'data'       => $stats,
		'picPending' => intval($__picRow['c']),
	), JSON_UNESCAPED_UNICODE);
	exit;
}

// ====== 演职人员 AI 填充：待处理列表 ======
if($action=="credits_ai_list")
{
	header('Content-Type: application/json; charset=utf-8');
	$type = isset($_GET['type']) ? intval($_GET['type']) : 1;
	if($type !== 1 && $type !== 2) $type = 1;

	$dsql->SetQuery("SELECT c.id,c.name FROM sea_credits c "
		."LEFT JOIN sea_ai_credits_fill f ON f.cid=c.id "
		."WHERE c.type={$type} AND c.name<>'' AND f.cid IS NULL "
		."AND (c.ename='' OR c.area='' OR c.birthday='' OR c.sex=0 OR CHAR_LENGTH(IFNULL(c.intro,''))<80) "
		."ORDER BY c.id ASC LIMIT 200");
	$dsql->Execute("cl");
	$list = array();
	while($row = $dsql->GetArray("cl"))
	{
		$list[] = array('id'=>intval($row['id']), 'name'=>trim($row['name']));
	}
	echo json_encode(array('ok'=>true, 'total'=>count($list), 'list'=>$list), JSON_UNESCAPED_UNICODE);
	exit;
}

// ====== 演职人员 AI 填充：批量补全（一次 AI 请求处理多人） ======
if($action=="credits_ai_batch")
{
	header('Content-Type: application/json; charset=utf-8');
	ai_admin_require_open();
	$type = isset($_POST['type']) ? intval($_POST['type']) : 1;
	if($type !== 1 && $type !== 2) $type = 1;
	$idsRaw = isset($_POST['ids']) ? $_POST['ids'] : '';
	$ids = is_array($idsRaw) ? $idsRaw : json_decode($idsRaw, true);
	if(!is_array($ids)) $ids = explode(',', (string)$idsRaw);
	$ids = array_slice(array_values(array_unique(array_map('intval', $ids))), 0, 5);
	$ids = array_values(array_filter($ids));
	if(empty($ids))
	{
		echo json_encode(array('ok'=>false,'error'=>'参数无效'), JSON_UNESCAPED_UNICODE);
		exit;
	}

	$dsql->SetQuery("SELECT id,name FROM sea_credits WHERE type={$type} AND id IN (".implode(',', $ids).")");
	$dsql->Execute("cb");
	$rows = array();
	while($row = $dsql->GetArray("cb"))
	{
		$rows[intval($row['id'])] = trim($row['name']);
	}
	if(empty($rows))
	{
		echo json_encode(array('ok'=>false,'error'=>'记录不存在或类型不匹配'), JSON_UNESCAPED_UNICODE);
		exit;
	}

	$batchItems = array();
	foreach($rows as $id=>$name)
	{
		$batchItems[] = array('cid'=>$id, 'name'=>$name);
	}

	$bres = deepseek_fill_credits_batch($batchItems, $type);
	$outcomes = !empty($bres['results']) ? $bres['results'] : array();
	$failedError = empty($bres['ok']) && !empty($bres['error']) ? $bres['error'] : '';

	// 批量结果缺失时逐条兜底
	foreach($batchItems as $bi)
	{
		if(isset($outcomes[$bi['cid']])) continue;
		$single = deepseek_fill_credits_batch(array($bi), $type);
		if(empty($single['ok']) || empty($single['results'][$bi['cid']])) continue;
		$outcomes[$bi['cid']] = $single['results'][$bi['cid']];
	}

	$resultList = array();
	$failed = array();
	foreach($rows as $id=>$name)
	{
		if(!isset($outcomes[$id]))
		{
			$failed[] = $id;
			continue;
		}
		$d = $outcomes[$id];
		$sets = array();
		if($d['ename'] !== '')    $sets[] = "ename='".$dsql->realescape($d['ename'])."'";
		if(intval($d['sex']) > 0) $sets[] = "sex=".intval($d['sex']);
		if($d['area'] !== '')     $sets[] = "area='".$dsql->realescape($d['area'])."'";
		if($d['birthday'] !== '') $sets[] = "birthday='".$dsql->realescape($d['birthday'])."'";
		if($d['intro'] !== '')    $sets[] = "intro='".$dsql->realescape($d['intro'])."'";

		if(!empty($sets))
		{
			$dsql->ExecuteNoneQuery("UPDATE sea_credits SET ".implode(',', $sets)." WHERE id={$id} AND type={$type}");
			meili_sync_credit($id, 'upsert');
		}
		$now = time();
		$dsql->ExecuteNoneQuery("INSERT INTO sea_ai_credits_fill (cid,addtime) VALUES ({$id},{$now}) ON DUPLICATE KEY UPDATE addtime={$now}");

		$resultList[] = array('cid'=>$id, 'filled'=>empty($sets) ? 0 : 1);
	}

	if(empty($resultList))
	{
		echo json_encode(array(
			'ok'     => false,
			'error'  => $failedError !== '' ? $failedError : 'AI 返回结果不完整',
			'failed' => $failed,
		), JSON_UNESCAPED_UNICODE);
		exit;
	}

	echo json_encode(array(
		'ok'     => true,
		'list'   => $resultList,
		'failed' => $failed,
	), JSON_UNESCAPED_UNICODE);
	exit;
}

// ====== 演职人员 AI 填充：清空填充标记 ======
if($action=="credits_ai_reset")
{
	header('Content-Type: application/json; charset=utf-8');
	$row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_ai_credits_fill");
	$row = is_array($row) ? $row : array();
	$cnt = intval($row['c']);
	$dsql->ExecuteNoneQuery("DELETE FROM sea_ai_credits_fill");
	echo json_encode(array('ok'=>true, 'total'=>$cnt), JSON_UNESCAPED_UNICODE);
	exit;
}

// ====== 演职人员头像：待抓取列表 ======
if($action=="credits_ai_pic_list")
{
	header('Content-Type: application/json; charset=utf-8');
	$dsql->SetQuery("SELECT id,name,ename,type FROM sea_credits "
		."WHERE name<>'' AND pic='' ORDER BY id ASC LIMIT 200");
	$dsql->Execute("cpl");
	$list = array();
	while($row = $dsql->GetArray("cpl"))
	{
		$list[] = array(
			'id'    => intval($row['id']),
			'name'  => trim($row['name']),
			'ename' => trim($row['ename']),
			'type'  => intval($row['type']),
		);
	}
	echo json_encode(array('ok'=>true, 'total'=>count($list), 'list'=>$list), JSON_UNESCAPED_UNICODE);
	exit;
}

// ====== 演职人员头像：批量抓取（TMDB 优先，360 图片搜索兜底） ======
if($action=="credits_ai_pic_batch")
{
	header('Content-Type: application/json; charset=utf-8');
	ai_admin_require_open(false);
	$idsRaw = isset($_POST['ids']) ? $_POST['ids'] : '';
	$ids = is_array($idsRaw) ? $idsRaw : json_decode($idsRaw, true);
	if(!is_array($ids)) $ids = explode(',', (string)$idsRaw);
	$ids = array_slice(array_values(array_unique(array_map('intval', $ids))), 0, 5);
	$ids = array_values(array_filter($ids));
	if(empty($ids))
	{
		echo json_encode(array('ok'=>false,'error'=>'参数无效'), JSON_UNESCAPED_UNICODE);
		exit;
	}

	$dsql->SetQuery("SELECT id,name,ename,type,pic FROM sea_credits WHERE id IN (".implode(',', $ids).")");
	$dsql->Execute("cpb");
	$rows = array();
	while($row = $dsql->GetArray("cpb"))
	{
		$rows[intval($row['id'])] = $row;
	}
	if(empty($rows))
	{
		echo json_encode(array('ok'=>false,'error'=>'记录不存在'), JSON_UNESCAPED_UNICODE);
		exit;
	}

	$list = array();
	$now = time();
	foreach($rows as $id=>$row)
	{
		if(trim($row['pic']) !== '')
		{
			$list[] = array('cid'=>$id, 'ok'=>1, 'pic'=>trim($row['pic']));
			continue;
		}
		$path = credits_fetch_pic($id, trim($row['name']), trim($row['ename']), intval($row['type']));
		if($path !== '')
		{
			$dsql->ExecuteNoneQuery("UPDATE sea_credits SET pic='".$dsql->realescape($path)."' WHERE id={$id}");
			$list[] = array('cid'=>$id, 'ok'=>1, 'pic'=>$path);
		}
		else
		{
			$list[] = array('cid'=>$id, 'ok'=>0, 'pic'=>'');
		}
	}

	echo json_encode(array('ok'=>true, 'list'=>$list), JSON_UNESCAPED_UNICODE);
	exit;
}

// ====== 批量 AI 审查数据合规：数据来源 ======
$censorSources = array(
	'guestbook' => '留言',
	'comment'   => '评论',
	'danmaku'   => '弹幕',
	'erradd'    => '报错',
);

/**
 * 拉取单条用户内容（供 AI 审查 / 删除使用）
 */
function censor_fetch_item($src, $rid)
{
	global $dsql;
	$rid = intval($rid);
	if($rid <= 0) return null;

	if($src === 'guestbook')
	{
		$r = $dsql->GetOne("SELECT id,title,msg,ip,uname FROM sea_guestbook WHERE id={$rid}");
		if(!is_array($r)) return null;
		return array('rid'=>$rid,'v_id'=>0,'stype'=>'留言','title'=>$r['title'],'content'=>$r['msg'],'ip'=>$r['ip']);
	}
	if($src === 'comment')
	{
		$r = $dsql->GetOne("SELECT c.id,c.v_id,c.m_type,c.msg,c.ip, CASE WHEN c.m_type=1 THEN n.n_title ELSE d.v_name END AS title FROM sea_comment c LEFT JOIN sea_data d ON d.v_id=c.v_id AND c.m_type=0 LEFT JOIN sea_news n ON n.n_id=c.v_id AND c.m_type=1 WHERE c.id={$rid}");
		if(!is_array($r)) return null;
		return array('rid'=>$rid,'v_id'=>intval($r['v_id']),'stype'=>(intval($r['m_type'])===1?'新闻评论':'视频评论'),'title'=>$r['title'],'content'=>$r['msg'],'ip'=>$r['ip']);
	}
	if($src === 'danmaku')
	{
		$r = $dsql->GetOne("SELECT dm.cid,dm.id,dm.vid,dm.text,dm.ip,d.v_name AS title FROM sea_danmaku_list dm LEFT JOIN sea_data d ON d.v_id=dm.vid WHERE dm.cid={$rid}");
		if(!is_array($r)) return null;
		return array('rid'=>$rid,'v_id'=>intval($r['vid']),'stype'=>'弹幕','title'=>$r['title'] ?: ('弹幕池 '.$r['id']),'content'=>$r['text'],'ip'=>$r['ip']);
	}
	if($src === 'erradd')
	{
		$r = $dsql->GetOne("SELECT e.id,e.vid,e.errtxt,e.ip,e.author,d.v_name AS title FROM sea_erradd e LEFT JOIN sea_data d ON d.v_id=e.vid WHERE e.id={$rid}");
		if(!is_array($r)) return null;
		return array('rid'=>$rid,'v_id'=>intval($r['vid']),'stype'=>'报错','title'=>$r['title'],'content'=>$r['errtxt'],'ip'=>$r['ip']);
	}
	return null;
}

/**
 * 删除来源数据 + 审查记录
 */
function censor_delete_source($src, $rid)
{
	global $dsql;
	$rid = intval($rid);
	if($rid <= 0) return;

	if($src === 'guestbook')
	{
		$dsql->ExecuteNoneQuery("DELETE FROM sea_guestbook WHERE id={$rid}");
	}
	elseif($src === 'comment')
	{
		require_once sea_INC . '/interaction.php';
		ci_delete_comment(intval($rid));
	}
	elseif($src === 'danmaku')
	{
		$dmRow = $dsql->GetOne("SELECT id FROM sea_danmaku_list WHERE cid={$rid}");
		if (is_array($dmRow)) {
			require_once sea_INC . '/danmaku.php';
			dm_add_event($rid, (string)$dmRow['id'], 'delete');
			$dsql->ExecuteNoneQuery("DELETE FROM sea_danmaku_report WHERE cid={$rid}");
			$dsql->ExecuteNoneQuery("DELETE FROM sea_danmaku_list WHERE cid={$rid}");
		}
	}
	elseif($src === 'erradd')
	{
		$dsql->ExecuteNoneQuery("DELETE FROM sea_erradd WHERE id={$rid}");
	}

	$dsql->ExecuteNoneQuery("DELETE FROM sea_ai_censor WHERE src='".$dsql->realescape($src)."' AND rid={$rid}");
}

/**
 * 各来源审查统计
 */
function censor_source_stats()
{
	global $dsql, $censorSources;

	$stats = array();
	$totalPending = 0;
	$totalBad = 0;
	foreach($censorSources as $src=>$label)
	{
		$done = $dsql->GetOne("SELECT COUNT(*) AS c, SUM(bad) AS b FROM sea_ai_censor WHERE src='{$src}'");
		$done = is_array($done) ? $done : array();
		$doneCount = intval($done['c']);
		$badCount  = intval($done['b']);

		if($src === 'guestbook')      $cnt = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_guestbook WHERE msg<>''");
		elseif($src === 'comment')    $cnt = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_comment WHERE msg<>''");
		elseif($src === 'danmaku')    $cnt = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_danmaku_list WHERE text<>''");
		else                          $cnt = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_erradd WHERE errtxt<>''");
		$cnt = is_array($cnt) ? $cnt : array();
		$total = intval($cnt['c']);

		$pending = max(0, $total - $doneCount);
		$totalPending += $pending;
		$totalBad += $badCount;

		$stats[$src] = array(
			'label'   => $label,
			'total'   => $total,
			'done'    => $doneCount,
			'bad'     => $badCount,
			'pending' => $pending,
		);
	}
	return array('src'=>$stats, 'pending'=>$totalPending, 'bad'=>$totalBad);
}

// ====== 审查：获取某来源待检测列表 ======
if($action=="censor_scan_list")
{
	header('Content-Type: application/json; charset=utf-8');
	$src = isset($_GET['src']) ? trim($_GET['src']) : '';
	if(!isset($censorSources[$src]))
	{
		echo json_encode(array('ok'=>false,'error'=>'无效的来源类型'), JSON_UNESCAPED_UNICODE);
		exit;
	}

	$limit = 200;
	if($src === 'guestbook')
	{
		$sql = "SELECT g.id AS rid,g.title,g.msg AS content,g.ip FROM sea_guestbook g "
			."LEFT JOIN sea_ai_censor a ON a.src='guestbook' AND a.rid=g.id "
			."WHERE a.id IS NULL AND g.msg<>'' ORDER BY g.id ASC LIMIT {$limit}";
	}
	elseif($src === 'comment')
	{
		$sql = "SELECT c.id AS rid,c.v_id,c.m_type,c.msg AS content,c.ip, "
			."CASE WHEN c.m_type=1 THEN n.n_title ELSE d.v_name END AS title "
			."FROM sea_comment c "
			."LEFT JOIN sea_ai_censor a ON a.src='comment' AND a.rid=c.id "
			."LEFT JOIN sea_data d ON d.v_id=c.v_id AND c.m_type=0 "
			."LEFT JOIN sea_news n ON n.n_id=c.v_id AND c.m_type=1 "
			."WHERE a.id IS NULL AND c.msg<>'' ORDER BY c.id ASC LIMIT {$limit}";
	}
	elseif($src === 'danmaku')
	{
		$sql = "SELECT dm.cid AS rid,dm.vid AS v_id,dm.text AS content,dm.ip,d.v_name AS title "
			."FROM sea_danmaku_list dm "
			."LEFT JOIN sea_ai_censor a ON a.src='danmaku' AND a.rid=dm.cid "
			."LEFT JOIN sea_data d ON d.v_id=dm.vid "
			."WHERE a.id IS NULL AND dm.text<>'' ORDER BY dm.cid ASC LIMIT {$limit}";
	}
	else
	{
		$sql = "SELECT e.id AS rid,e.vid AS v_id,e.errtxt AS content,e.ip,d.v_name AS title "
			."FROM sea_erradd e "
			."LEFT JOIN sea_ai_censor a ON a.src='erradd' AND a.rid=e.id "
			."LEFT JOIN sea_data d ON d.v_id=e.vid "
			."WHERE a.id IS NULL AND e.errtxt<>'' ORDER BY e.id ASC LIMIT {$limit}";
	}

	$dsql->SetQuery($sql);
	$dsql->Execute("censor_list");
	$list = array();
	while($row = $dsql->GetArray("censor_list"))
	{
		$list[] = array(
			'rid'     => intval($row['rid']),
			'content' => cn_substr(trim($row['content']), 120),
		);
	}
	echo json_encode(array('ok'=>true,'total'=>count($list),'list'=>$list), JSON_UNESCAPED_UNICODE);
	exit;
}

// ====== 审查：批量 AI 审查（一次请求审查多条） ======
if($action=="censor_scan_batch")
{
	header('Content-Type: application/json; charset=utf-8');
	ai_admin_require_open();
	$src = isset($_POST['src']) ? trim($_POST['src']) : '';
	$ridsRaw = isset($_POST['rids']) ? $_POST['rids'] : '';
	if(!isset($censorSources[$src]))
	{
		echo json_encode(array('ok'=>false,'error'=>'参数无效'), JSON_UNESCAPED_UNICODE);
		exit;
	}
	$rids = is_array($ridsRaw) ? $ridsRaw : json_decode($ridsRaw, true);
	if(!is_array($rids)) $rids = explode(',', (string)$ridsRaw);
	$rids = array_slice(array_values(array_unique(array_map('intval', $rids))), 0, 10);
	$rids = array_values(array_filter($rids));
	if(empty($rids))
	{
		echo json_encode(array('ok'=>false,'error'=>'参数无效'), JSON_UNESCAPED_UNICODE);
		exit;
	}

	$items = array();
	$skipped = array();
	foreach($rids as $rid)
	{
		$item = censor_fetch_item($src, $rid);
		if(!$item){ $skipped[] = $rid; continue; }
		$items[$rid] = $item;
	}

	$batchItems = array();
	foreach($items as $rid=>$item)
	{
		$batchItems[] = array('rid'=>$rid, 'text'=>$item['content'], 'type'=>$item['stype']);
	}

	$outcomes = array();
	$failed   = array();
	if(!empty($batchItems))
	{
		$bres = deepseek_censor_batch($batchItems);
		if(!empty($bres['results'])) $outcomes = $bres['results'];

		// 批量结果缺失或整体失败时，对缺失条目逐条兜底（最多 10 条）
		foreach($batchItems as $bi)
		{
			if(isset($outcomes[$bi['rid']])) continue;
			$single = deepseek_censor_text($bi['text'], $bi['type']);
			if(!$single['ok'])
			{
				$failed[] = $bi['rid'];
				if(empty($bres['ok']) && empty($failedError)) $failedError = $bres['error'];
				continue;
			}
			$outcomes[$bi['rid']] = array(
				'bad'      => intval($single['bad']),
				'category' => $single['category'],
				'level'    => intval($single['level']),
			);
		}
	}

	$resultList = array();
	foreach($items as $rid=>$item)
	{
		if(!isset($outcomes[$rid])) continue;
		$res = $outcomes[$rid];

		$stype   = $dsql->realescape($item['stype']);
		$title   = $dsql->realescape(cn_substr(trim($item['title']), 120));
		$content = $dsql->realescape(cn_substr(trim($item['content']), 2000));
		$cat     = $dsql->realescape($res['category']);
		$ip      = $dsql->realescape($item['ip']);
		$bad     = intval($res['bad']);
		$level   = intval($res['level']);
		$vid     = intval($item['v_id']);
		$now     = time();

		$sql = "INSERT INTO sea_ai_censor (src,rid,v_id,stype,title,content,bad,category,level,ip,addtime) "
			."VALUES ('".$dsql->realescape($src)."',{$rid},{$vid},'{$stype}','{$title}','{$content}',{$bad},'{$cat}',{$level},'{$ip}',{$now}) "
			."ON DUPLICATE KEY UPDATE v_id={$vid},stype='{$stype}',title='{$title}',content='{$content}',bad={$bad},"
			."category='{$cat}',level={$level},ip='{$ip}',addtime={$now}";
		$dsql->ExecuteNoneQuery($sql);

		$resultList[] = array('rid'=>$rid, 'bad'=>$bad, 'category'=>$res['category'], 'level'=>$level);
	}

	if(empty($resultList) && !empty($batchItems))
	{
		echo json_encode(array(
			'ok'      => false,
			'error'   => !empty($failedError) ? $failedError : 'AI 返回结果不完整',
			'skipped' => $skipped,
		), JSON_UNESCAPED_UNICODE);
		exit;
	}

	echo json_encode(array(
		'ok'      => true,
		'list'    => $resultList,
		'skipped' => $skipped,
		'failed'  => $failed,
	), JSON_UNESCAPED_UNICODE);
	exit;
}

// ====== 审查：AI 审查单条内容 ======
if($action=="censor_scan_process")
{
	header('Content-Type: application/json; charset=utf-8');
	ai_admin_require_open();
	$src = isset($_POST['src']) ? trim($_POST['src']) : '';
	$rid = isset($_POST['rid']) ? intval($_POST['rid']) : 0;
	if(!isset($censorSources[$src]) || $rid <= 0)
	{
		echo json_encode(array('ok'=>false,'error'=>'参数无效'), JSON_UNESCAPED_UNICODE);
		exit;
	}

	$item = censor_fetch_item($src, $rid);
	if(!$item)
	{
		// 内容已被删除，直接跳过（不写审查记录）
		echo json_encode(array('ok'=>true,'skipped'=>true), JSON_UNESCAPED_UNICODE);
		exit;
	}

	$text = trim($item['content']);
	$res = null;
	if($text === '')
	{
		$res = array('ok'=>true, 'bad'=>0, 'category'=>'', 'level'=>0, 'reason'=>'空内容');
	}
	else
	{
		$res = deepseek_censor_text($text, $item['stype']);
	}
	if(!$res['ok'])
	{
		echo json_encode(array('ok'=>false,'error'=>$res['error']), JSON_UNESCAPED_UNICODE);
		exit;
	}

	$stype   = $dsql->realescape($item['stype']);
	$title   = $dsql->realescape(cn_substr(trim($item['title']), 120));
	$content = $dsql->realescape(cn_substr($text, 2000));
	$cat     = $dsql->realescape($res['category']);
	$ip      = $dsql->realescape($item['ip']);
	$bad     = intval($res['bad']);
	$level   = intval($res['level']);
	$vid     = intval($item['v_id']);
	$now     = time();

	$sql = "INSERT INTO sea_ai_censor (src,rid,v_id,stype,title,content,bad,category,level,ip,addtime) "
		."VALUES ('".$dsql->realescape($src)."',{$rid},{$vid},'{$stype}','{$title}','{$content}',{$bad},'{$cat}',{$level},'{$ip}',{$now}) "
		."ON DUPLICATE KEY UPDATE v_id={$vid},stype='{$stype}',title='{$title}',content='{$content}',bad={$bad},"
		."category='{$cat}',level={$level},ip='{$ip}',addtime={$now}";
	$dsql->ExecuteNoneQuery($sql);

	echo json_encode(array(
		'ok'       => true,
		'skipped'  => false,
		'bad'      => $bad,
		'category' => $res['category'],
		'level'    => $level,
	), JSON_UNESCAPED_UNICODE);
	exit;
}

// ====== 审查：重置检测记录（重新检测） ======
if($action=="censor_reset")
{
	header('Content-Type: application/json; charset=utf-8');
	$src = isset($_POST['src']) ? trim($_POST['src']) : '';
	if($src !== '' && isset($censorSources[$src]))
	{
		$dsql->ExecuteNoneQuery("DELETE FROM sea_ai_censor WHERE src='".$dsql->realescape($src)."'");
	}
	else
	{
		$dsql->ExecuteNoneQuery("DELETE FROM sea_ai_censor");
	}
	echo json_encode(array('ok'=>true), JSON_UNESCAPED_UNICODE);
	exit;
}

// ====== 审查：删除违规内容（单条 / 批量） ======
if($action=="censor_delete")
{
	$ids = array();
	if(isset($_POST['cid']))       $ids = (array)$_POST['cid'];
	elseif(isset($_GET['cid']))    $ids = array($_GET['cid']);
	$ids = array_values(array_filter(array_map('intval', $ids)));
	$isAjax = (isset($_POST['ajax']) && $_POST['ajax'] == '1');

	if(empty($ids))
	{
		if($isAjax)
		{
			header('Content-Type: application/json; charset=utf-8');
			echo json_encode(array('ok'=>false,'error'=>'请选择需要删除的记录'), JSON_UNESCAPED_UNICODE);
			exit;
		}
		ShowMsg("请选择需要删除的记录","admin_ai.php");
		exit;
	}

	$in = implode(',', $ids);
	$dsql->SetQuery("SELECT id,src,rid FROM sea_ai_censor WHERE id IN({$in})");
	$dsql->Execute("censor_del");
	$rows = array();
	while($row = $dsql->GetArray("censor_del")) $rows[] = $row;

	$del = 0;
	foreach($rows as $row)
	{
		censor_delete_source($row['src'], $row['rid']);
		$del++;
	}

	if($isAjax)
	{
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(array('ok'=>true,'deleted'=>$del), JSON_UNESCAPED_UNICODE);
		exit;
	}
	ShowMsg("成功删除 ".$del." 条内容！","admin_ai.php");
	exit;
}

// ====== 审查：删除全部违规内容（按来源筛选） ======
if($action=="censor_delete_all")
{
	header('Content-Type: application/json; charset=utf-8');
	$fsrc = isset($_POST['fsrc']) ? trim($_POST['fsrc']) : '';
	if(!isset($censorSources[$fsrc])) $fsrc = '';
	$flevel = isset($_POST['flevel']) ? intval($_POST['flevel']) : 0;
	if($flevel < 1 || $flevel > 3) $flevel = 0;

	$where = "bad=1";
	if($fsrc !== '') $where .= " AND src='".$dsql->realescape($fsrc)."'";
	if($flevel > 0) $where .= " AND level={$flevel}";

	$del = 0;
	while(true)
	{
		$dsql->SetQuery("SELECT id,src,rid FROM sea_ai_censor WHERE {$where} LIMIT 500");
		$dsql->Execute("censor_del_all");
		$rows = array();
		while($row = $dsql->GetArray("censor_del_all")) $rows[] = $row;
		if(empty($rows)) break;
		foreach($rows as $row)
		{
			censor_delete_source($row['src'], $row['rid']);
			$del++;
		}
	}

	echo json_encode(array('ok'=>true,'deleted'=>$del), JSON_UNESCAPED_UNICODE);
	exit;
}

// ====== 审查：违规列表（浮窗分页数据） ======
if($action=="censor_bad_list")
{
	header('Content-Type: application/json; charset=utf-8');

	$page  = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
	$fsrc  = isset($_GET['fsrc']) ? trim($_GET['fsrc']) : '';
	if(!isset($censorSources[$fsrc])) $fsrc = '';
	$flevel = isset($_GET['flevel']) ? intval($_GET['flevel']) : 0;
	if($flevel < 1 || $flevel > 3) $flevel = 0;
	$perPage = 20;

	$where = "bad=1";
	if($fsrc !== '') $where .= " AND src='".$dsql->realescape($fsrc)."'";
	if($flevel > 0) $where .= " AND level={$flevel}";

	$rc = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_ai_censor WHERE {$where}");
	$rc = is_array($rc) ? $rc : array();
	$total = intval($rc['c']);
	$pages = max(1, (int)ceil($total / $perPage));
	if($page > $pages) $page = $pages;

	$offset = ($page - 1) * $perPage;
	$dsql->SetQuery("SELECT id,src,stype,title,v_id,content,category,level FROM sea_ai_censor WHERE {$where} ORDER BY id DESC LIMIT {$offset},{$perPage}");
	$dsql->Execute("censor_bad");
	$list = array();
	while($row = $dsql->GetArray("censor_bad"))
	{
		$list[] = array(
			'id'       => intval($row['id']),
			'src'      => $row['src'],
			'stype'    => $row['stype'],
			'title'    => cn_substr($row['title'], 30),
			'v_id'     => intval($row['v_id']),
			'content'  => cn_substr($row['content'], 200),
			'category' => $row['category'],
			'level'    => intval($row['level']),
		);
	}
	echo json_encode(array('ok'=>true,'page'=>$page,'pages'=>$pages,'total'=>$total,'fsrc'=>$fsrc,'list'=>$list), JSON_UNESCAPED_UNICODE);
	exit;
}

// ====== 审查：统计刷新 ======
if($action=="censor_stats")
{
	header('Content-Type: application/json; charset=utf-8');
	$st = censor_source_stats();
	$cfg = deepseek_load_config();
	echo json_encode(array(
		'ok'      => true,
		'src'     => $st['src'],
		'pending' => $st['pending'],
		'bad'     => $st['bad'],
		'aiReady' => ($cfg['open'] === 'on' && !empty(deepseek_ai_active_providers($cfg))),
	), JSON_UNESCAPED_UNICODE);
	exit;
}

// 提供商预设（统一维护，保存、回显、前端自动填充共用）
// 说明：URL 只写到 Base URL，程序会自动追加 /chat/completions；model 为空表示需按账号自行填写
$ai_provider_presets = array(
	// ===== 常用 =====
	'deepseek'     => array('url'=>'https://api.deepseek.com/v1',                            'model'=>'deepseek-v4-flash'),
	'openai'       => array('url'=>'https://api.openai.com/v1',                              'model'=>'gpt-6-luna'),
	'google'       => array('url'=>'https://generativelanguage.googleapis.com/v1beta/openai','model'=>'gemini-3.8-flash'),
	'anthropic'    => array('url'=>'https://api.anthropic.com/v1',                           'model'=>'claude-sonnet-5-5'),
	'qwen'         => array('url'=>'https://dashscope.aliyuncs.com/compatible-mode/v1',       'model'=>'qwen3.7-plus'),
	'moonshot'     => array('url'=>'https://api.moonshot.cn/v1',                             'model'=>'kimi-k2.5'),
	'zhipu'        => array('url'=>'https://open.bigmodel.cn/api/paas/v4',                   'model'=>'glm-5.3'),
	'volcengine'   => array('url'=>'https://ark.cn-beijing.volces.com/api/v3',               'model'=>'doubao-seed-2-1-pro-260915'),
	'hunyuan'      => array('url'=>'https://api.hunyuan.cloud.tencent.com/v1',               'model'=>'hy4-flash'),
	'qianfan'      => array('url'=>'https://qianfan.baidubce.com/v2',                        'model'=>'ernie-5.1'),
	'spark'        => array('url'=>'https://maas-api.cn-huabei-1.xf-yun.com/v2',              'model'=>'spark-x2.5'),

	// ===== 更多国内 =====
	'minimax'      => array('url'=>'https://api.minimaxi.com/v1',                            'model'=>'MiniMax-M2.5'),
	'stepfun'      => array('url'=>'https://api.stepfun.com/v1',                             'model'=>'step-3.7-flash'),
	'sensenova'    => array('url'=>'https://token.sensenova.cn/v1',                          'model'=>'SenseNova-6.8-Flash-Lite'),
	'baichuan'     => array('url'=>'https://api.baichuan-ai.com/v1',                         'model'=>'Baichuan4-Turbo'),
	'yi'           => array('url'=>'https://api.lingyiwanwu.com/v1',                         'model'=>'yi-lightning'),
	'modelscope'   => array('url'=>'https://api-inference.modelscope.cn/v1',                 'model'=>'Qwen/Qwen3-235B-A22B-Instruct-2507'),
	'zai'          => array('url'=>'https://api.z.ai/api/paas/v4',                           'model'=>'glm-5.3'),
	'huawei'       => array('url'=>'https://api.modelarts-maas.com/v1',                      'model'=>''),
	'infini'       => array('url'=>'https://cloud.infini-ai.com/maas/v1',                    'model'=>''),
	'moonshot-intl'=> array('url'=>'https://api.moonshot.ai/v1',                             'model'=>'kimi-k2.5'),
	'qwen-intl'    => array('url'=>'https://dashscope-intl.aliyuncs.com/compatible-mode/v1', 'model'=>'qwen3.7-plus'),
	'minimax-intl' => array('url'=>'https://api.minimax.io/v1',                              'model'=>'MiniMax-M2.5'),

	// ===== 国际 =====
	'xai'          => array('url'=>'https://api.x.ai/v1',                                    'model'=>'grok-5'),
	'mistral'      => array('url'=>'https://api.mistral.ai/v1',                              'model'=>'mistral-large-4-0'),
	'cohere'       => array('url'=>'https://api.cohere.ai/compatibility/v1',                 'model'=>'command-a-plus-05-2026'),
	'perplexity'   => array('url'=>'https://api.perplexity.ai',                              'model'=>'sonar-pro'),
	'upstage'      => array('url'=>'https://api.upstage.ai/v1',                              'model'=>'solar-pro2'),
	'ai21'         => array('url'=>'https://api.ai21.com/studio/v1',                         'model'=>'jamba-large-1.7'),
	'reka'         => array('url'=>'https://api.reka.ai/v1',                                 'model'=>'reka-core'),
	'cerebras'     => array('url'=>'https://api.cerebras.ai/v1',                             'model'=>'llama-3.3-70b'),
	'sambanova'    => array('url'=>'https://api.sambanova.ai/v1',                            'model'=>'DeepSeek-V3.1'),
	'nebius'       => array('url'=>'https://api.studio.nebius.com/v1',                       'model'=>'deepseek-ai/DeepSeek-R1-0528'),
	'hyperbolic'   => array('url'=>'https://api.hyperbolic.xyz/v1',                          'model'=>''),
	'novita'       => array('url'=>'https://api.novita.ai/v3/openai',                        'model'=>''),
	'lambda'       => array('url'=>'https://api.lambdalabs.com/v1',                          'model'=>''),
	'chutes'       => array('url'=>'https://llm.chutes.ai/v1',                               'model'=>''),
	'featherless'  => array('url'=>'https://api.featherless.ai/v1',                          'model'=>''),
	'github'       => array('url'=>'https://models.github.ai/inference',                     'model'=>'openai/gpt-4.1'),

	// ===== 聚合 / 网关 / 本地 =====
	'openrouter'   => array('url'=>'https://openrouter.ai/api/v1',                           'model'=>'openrouter/auto'),
	'siliconflow'  => array('url'=>'https://api.siliconflow.cn/v1',                          'model'=>'deepseek-ai/DeepSeek-V4-Flash'),
	'groq'         => array('url'=>'https://api.groq.com/openai/v1',                         'model'=>'openai/gpt-oss-120b'),
	'together'     => array('url'=>'https://api.together.xyz/v1',                            'model'=>'Qwen/Qwen3.8-Flash'),
	'fireworks'    => array('url'=>'https://api.fireworks.ai/inference/v1',                  'model'=>'accounts/fireworks/routers/deepseek-v4p1-flash-us'),
	'deepinfra'    => array('url'=>'https://api.deepinfra.com/v1/openai',                    'model'=>'deepseek-ai/DeepSeek-V3.2'),
	'vercel'       => array('url'=>'https://ai-gateway.vercel.sh/v1',                        'model'=>''),
	'portkey'      => array('url'=>'https://api.portkey.ai/v1',                              'model'=>''),
	'requesty'     => array('url'=>'https://router.requesty.ai/v1',                          'model'=>''),
	'pollinations' => array('url'=>'https://text.pollinations.ai/openai',                    'model'=>'openai'),
	'ollama'       => array('url'=>'http://127.0.0.1:11434/v1',                              'model'=>''),
	'lmstudio'     => array('url'=>'http://127.0.0.1:1234/v1',                               'model'=>''),
	'vllm'         => array('url'=>'http://127.0.0.1:8000/v1',                               'model'=>''),
	'litellm'      => array('url'=>'http://127.0.0.1:4000/v1',                               'model'=>''),
	'newapi'       => array('url'=>'http://127.0.0.1:3000/v1',                               'model'=>''),
);

// 预设下拉框分组与显示名（与上面的预设数组一一对应，新增预设只需在这里补一行）
$ai_provider_groups = array(
	'常用' => array(
		'deepseek'   => 'DeepSeek（V4 Flash）',
		'openai'     => 'OpenAI（GPT-6 Luna）',
		'google'     => 'Google Gemini（3.8 Flash）',
		'anthropic'  => 'Anthropic Claude（Sonnet 5.5）',
		'qwen'       => '通义千问（Qwen3.7 Plus）',
		'moonshot'   => 'Kimi 月之暗面（K2.5）',
		'zhipu'      => '智谱 GLM（5.3）',
		'volcengine' => '火山方舟 豆包（Seed 2.1 Pro）',
		'hunyuan'    => '腾讯混元（HY4 Flash）',
		'qianfan'    => '百度文心千帆（ERNIE 5.1）',
		'spark'      => '讯飞星火（X2.5）',
	),
	'更多国内' => array(
		'minimax'      => 'MiniMax（M2.5）',
		'stepfun'      => '阶跃星辰（Step 3.7 Flash）',
		'sensenova'    => '商汤日日新（6.8 Flash Lite）',
		'baichuan'     => '百川智能（Baichuan4 Turbo）',
		'yi'           => '零一万物（Yi Lightning）',
		'modelscope'   => '魔搭 ModelScope（Qwen3 235B）',
		'zai'          => '智谱国际站 z.ai（GLM-5.3）',
		'huawei'       => '华为云盘古 ModelArts（需部署 ID）',
		'infini'       => '无问芯穹 Infini-AI（模型名自填）',
		'moonshot-intl'=> 'Kimi 国际站（K2.5）',
		'qwen-intl'    => '通义千问国际站（Qwen3.7 Plus）',
		'minimax-intl' => 'MiniMax 国际站（M2.5）',
	),
	'国际' => array(
		'xai'         => 'xAI Grok（5）',
		'mistral'     => 'Mistral AI（Large 4）',
		'cohere'      => 'Cohere（Command A+）',
		'perplexity'  => 'Perplexity（Sonar Pro）',
		'upstage'     => 'Upstage（Solar Pro 2）',
		'ai21'        => 'AI21（Jamba Large 1.7）',
		'reka'        => 'Reka AI（Core）',
		'cerebras'    => 'Cerebras（Llama 3.3 70B）',
		'sambanova'   => 'SambaNova（DeepSeek V3.1）',
		'nebius'      => 'Nebius（DeepSeek R1）',
		'hyperbolic'  => 'Hyperbolic（模型名自填）',
		'novita'      => 'Novita AI（模型名自填）',
		'lambda'      => 'Lambda（模型名自填）',
		'chutes'      => 'Chutes（模型名自填）',
		'featherless' => 'Featherless（模型名自填）',
		'github'      => 'GitHub Models（GPT-4.1）',
	),
	'聚合 / 网关 / 本地' => array(
		'openrouter'   => 'OpenRouter（Auto）',
		'siliconflow'  => '硅基流动（DeepSeek V4 Flash）',
		'groq'         => 'Groq（GPT-OSS 120B）',
		'together'     => 'Together AI（Qwen3.8 Flash）',
		'fireworks'    => 'Fireworks（DeepSeek V4.1 Flash）',
		'deepinfra'    => 'DeepInfra（DeepSeek V3.2）',
		'vercel'       => 'Vercel AI Gateway（模型名自填）',
		'portkey'      => 'Portkey Gateway（模型名自填）',
		'requesty'     => 'Requesty Router（模型名自填）',
		'pollinations' => 'Pollinations（免费）',
		'ollama'       => 'Ollama（本地）',
		'lmstudio'     => 'LM Studio（本地）',
		'vllm'         => 'vLLM（本地）',
		'litellm'      => 'LiteLLM（本地网关）',
		'newapi'       => 'New API / One API（本地网关）',
	),
);

// 各提供商的可选模型（用于「模型名称」输入框的下拉候选；未列出的提供商回落到预设默认模型）
$ai_model_options = array(
	'deepseek'     => array('deepseek-v4-flash', 'deepseek-v4', 'deepseek-v4-pro', 'deepseek-chat', 'deepseek-reasoner'),
	'openai'       => array('gpt-6-luna', 'gpt-6', 'gpt-6-mini', 'gpt-5.5', 'gpt-5', 'gpt-4.1', 'gpt-4.1-mini'),
	'google'       => array('gemini-3.8-flash', 'gemini-3.8-pro', 'gemini-3-flash', 'gemini-2.5-pro', 'gemini-2.5-flash'),
	'anthropic'    => array('claude-sonnet-5-5', 'claude-opus-5', 'claude-haiku-5', 'claude-sonnet-4-5', 'claude-3-7-sonnet-latest'),
	'qwen'         => array('qwen3.7-plus', 'qwen3.7-max', 'qwen3.7-flash', 'qwen3-max', 'qwen-plus', 'qwen-turbo'),
	'moonshot'     => array('kimi-k2.5', 'kimi-k2', 'kimi-k2-turbo-preview', 'moonshot-v1-128k', 'moonshot-v1-32k', 'moonshot-v1-8k'),
	'zhipu'        => array('glm-5.3', 'glm-5', 'glm-4.7', 'glm-4.6', 'glm-4.5-air'),
	'volcengine'   => array('doubao-seed-2-1-pro-260915', 'doubao-seed-2-1', 'doubao-1-5-pro-256k', 'doubao-1-5-lite-32k'),
	'hunyuan'      => array('hy4-flash', 'hy4', 'hunyuan-t1', 'hunyuan-turbos-latest', 'hunyuan-lite'),
	'qianfan'      => array('ernie-5.1', 'ernie-5.0', 'ernie-4.5-turbo-128k', 'ernie-speed-128k', 'ernie-lite-8k'),
	'spark'        => array('spark-x2.5', 'spark-x2', 'spark-4.0-ultra', 'generalv3.5', '4.0Ultra'),
	'minimax'      => array('MiniMax-M2.5', 'MiniMax-M2', 'MiniMax-Text-01', 'abab6.5s-chat'),
	'stepfun'      => array('step-3.7-flash', 'step-3.7', 'step-3', 'step-2-16k'),
	'sensenova'    => array('SenseNova-6.8-Flash-Lite', 'SenseNova-6.8', 'SenseNova-V6-Pro', 'SenseChat-5'),
	'baichuan'     => array('Baichuan4-Turbo', 'Baichuan4', 'Baichuan3-Turbo', 'Baichuan2-Turbo'),
	'yi'           => array('yi-lightning', 'yi-large', 'yi-medium', 'yi-spark'),
	'modelscope'   => array('Qwen/Qwen3-235B-A22B-Instruct-2507', 'deepseek-ai/DeepSeek-V3.1', 'Qwen/Qwen3-32B'),
	'zai'          => array('glm-5.3', 'glm-5', 'glm-4.6', 'glm-4.5'),
	'infini'       => array('deepseek-v3.1', 'deepseek-r1', 'qwen3-235b-a22b'),
	'moonshot-intl'=> array('kimi-k2.5', 'kimi-k2', 'moonshot-v1-128k'),
	'qwen-intl'    => array('qwen3.7-plus', 'qwen3.7-max', 'qwen-plus'),
	'minimax-intl' => array('MiniMax-M2.5', 'MiniMax-M2', 'MiniMax-Text-01'),
	'xai'          => array('grok-5', 'grok-4', 'grok-4-fast', 'grok-3', 'grok-3-mini'),
	'mistral'      => array('mistral-large-4-0', 'mistral-large-latest', 'mistral-medium-latest', 'magistral-medium-latest', 'codestral-latest'),
	'cohere'       => array('command-a-plus-05-2026', 'command-a-03-2025', 'command-r-plus', 'command-r'),
	'perplexity'   => array('sonar-pro', 'sonar', 'sonar-reasoning-pro', 'sonar-deep-research'),
	'upstage'      => array('solar-pro2', 'solar-pro', 'solar-mini'),
	'ai21'         => array('jamba-large-1.7', 'jamba-large', 'jamba-mini'),
	'reka'         => array('reka-core', 'reka-flash', 'reka-edge'),
	'cerebras'     => array('llama-3.3-70b', 'llama-4-scout-17b-16e-instruct', 'qwen-3-32b', 'gpt-oss-120b'),
	'sambanova'    => array('DeepSeek-V3.1', 'DeepSeek-R1', 'Llama-4-Maverick-17B-128E-Instruct', 'Meta-Llama-3.3-70B-Instruct'),
	'nebius'       => array('deepseek-ai/DeepSeek-R1-0528', 'deepseek-ai/DeepSeek-V3-0324', 'Qwen/Qwen3-235B-A22B'),
	'hyperbolic'   => array('deepseek-ai/DeepSeek-V3-0324', 'meta-llama/Llama-3.3-70B-Instruct', 'Qwen/Qwen2.5-72B-Instruct'),
	'novita'       => array('deepseek/deepseek-v3.1', 'deepseek/deepseek-r1-0528', 'meta-llama/llama-3.3-70b-instruct'),
	'lambda'       => array('deepseek-v3', 'llama3.3-70b-instruct-fp8', 'qwen3-235b-a22b-instruct-2507-fp8'),
	'chutes'       => array('deepseek-ai/DeepSeek-V3', 'deepseek-ai/DeepSeek-R1', 'Qwen/Qwen3-235B-A22B'),
	'featherless'  => array('deepseek-ai/DeepSeek-V3', 'Qwen/Qwen3-32B', 'meta-llama/Meta-Llama-3.1-8B-Instruct'),
	'github'       => array('openai/gpt-4.1', 'openai/gpt-4.1-mini', 'openai/gpt-4o', 'meta/Llama-4-Scout-17B-16E-Instruct'),
	'openrouter'   => array('openrouter/auto', 'openai/gpt-6-luna', 'anthropic/claude-sonnet-5-5', 'google/gemini-3.8-flash', 'deepseek/deepseek-v4-flash'),
	'siliconflow'  => array('deepseek-ai/DeepSeek-V4-Flash', 'deepseek-ai/DeepSeek-V3.2', 'Qwen/Qwen3.8-Flash', 'Qwen/Qwen3-235B-A22B-Instruct-2507'),
	'groq'         => array('openai/gpt-oss-120b', 'llama-3.3-70b-versatile', 'meta-llama/llama-4-scout-17b-16e-instruct', 'qwen/qwen3-32b'),
	'together'     => array('Qwen/Qwen3.8-Flash', 'deepseek-ai/DeepSeek-V3.2', 'meta-llama/Llama-3.3-70B-Instruct-Turbo', 'openai/gpt-oss-120b'),
	'fireworks'    => array('accounts/fireworks/routers/deepseek-v4p1-flash-us', 'accounts/fireworks/models/deepseek-v3p1', 'accounts/fireworks/models/llama-v3p3-70b-instruct'),
	'deepinfra'    => array('deepseek-ai/DeepSeek-V3.2', 'deepseek-ai/DeepSeek-R1-0528', 'meta-llama/Llama-3.3-70B-Instruct', 'Qwen/Qwen3-235B-A22B'),
	'vercel'       => array('openai/gpt-6-luna', 'anthropic/claude-sonnet-5-5', 'google/gemini-3.8-flash', 'deepseek/deepseek-v4-flash'),
	'requesty'     => array('openai/gpt-6-luna', 'anthropic/claude-sonnet-5-5', 'google/gemini-3.8-flash'),
	'pollinations' => array('openai', 'openai-fast', 'mistral', 'deepseek'),
	'ollama'       => array('llama3.3', 'qwen3', 'deepseek-r1', 'gemma3', 'phi4'),
	'lmstudio'     => array('local-model'),
	'vllm'         => array('local-model'),
	'litellm'      => array('gpt-6-luna', 'claude-sonnet-5-5', 'deepseek-v4-flash'),
	'newapi'       => array('gpt-6-luna', 'claude-sonnet-5-5', 'deepseek-v4-flash', 'qwen3.7-plus'),
);

/**
 * 渲染一行「接口配置」
 * $idx 可为数字，也可为占位符 __IDX__（供 JS 模板替换）
 */
function ai_render_provider_row($idx, $row)
{
	global $ai_provider_presets, $ai_provider_groups;

	$i     = htmlspecialchars((string)$idx, ENT_QUOTES);
	$cur   = isset($row['provider']) ? $row['provider'] : 'custom';
	if($cur !== 'custom' && !isset($ai_provider_presets[$cur])) $cur = 'custom';
	$name  = isset($row['name'])  ? $row['name']  : '';
	$url   = isset($row['url'])   ? $row['url']   : '';
	$key   = isset($row['key'])   ? $row['key']   : '';
	$model = isset($row['model']) ? $row['model'] : '';
	$temp  = isset($row['temperature']) ? (string)$row['temperature'] : '';
	$on    = (!isset($row['enabled']) || $row['enabled'] !== 'off');

	$h  = '<div class="ai-provider-row collapsed">';
	$h .= '<div class="ai-provider-row-head">';
	$h .= '<span class="ai-provider-no">接口</span>';
	$h .= '<label class="ai-radio"><input type="hidden" name="p_enabled['.$i.']" value="off">';
	$h .= '<input type="checkbox" name="p_enabled['.$i.']" value="on"'.($on ? ' checked' : '').'> 启用</label>';
	$h .= '<span class="ai-provider-brief"></span>';
	$h .= '<button type="button" class="ai-provider-toggle" onclick="aiProviderToggle(this)">展开</button>';
	$h .= '<button type="button" class="ai-provider-del" onclick="aiProviderRemove(this)">删除</button>';
	$h .= '</div>';
	$h .= '<div class="ai-provider-body" style="display:none;">';
	$h .= '<div class="ai-provider-grid">';

	$h .= '<label>预设</label><div><select name="p_provider['.$i.']" onchange="aiRowProviderChange(this)">';
	$h .= '<option value="custom"'.($cur === 'custom' ? ' selected' : '').'>自定义（自建 / 中转 / 未列出）</option>';
	foreach($ai_provider_groups as $gname => $gitems)
	{
		$h .= '<optgroup label="'.htmlspecialchars($gname).'">';
		foreach($gitems as $k => $label)
		{
			if(!isset($ai_provider_presets[$k])) continue;
			$h .= '<option value="'.htmlspecialchars($k).'"'.($cur === $k ? ' selected' : '').'>'.htmlspecialchars($label).'</option>';
		}
		$h .= '</optgroup>';
	}
	$h .= '</select></div>';

	$h .= '<label>名称</label><div><input type="text" name="p_name['.$i.']" value="'.htmlspecialchars($name).'" placeholder="备注名，如 主力 / 备用" style="width:240px;"></div>';
	$h .= '<label>Base URL</label><div><input type="text" name="p_url['.$i.']" value="'.htmlspecialchars($url).'" placeholder="https://api.deepseek.com/v1" style="width:360px;"></div>';
	$h .= '<label>API Key</label><div><input type="text" name="p_key['.$i.']" value="'.htmlspecialchars($key).'" placeholder="sk-xxxxxxxxxxxx" style="width:360px;"></div>';
	$h .= '<label>模型</label><div><input type="text" name="p_model['.$i.']" list="ai_model_opts_'.$i.'" autocomplete="off" value="'.htmlspecialchars($model).'" placeholder="可下拉选择，也可直接输入" style="width:300px;">';
	$h .= '<datalist id="ai_model_opts_'.$i.'"></datalist></div>';
	$h .= '<label>温度</label><div><input type="text" name="p_temp['.$i.']" value="'.htmlspecialchars($temp).'" style="width:80px;" placeholder="留空=场景默认"> <span class="ai-hint">0 ~ 2</span></div>';

	$h .= '</div>';
	$h .= '<div class="ai-provider-err"></div>';
	$h .= '<div class="ai-provider-row-foot"><button type="submit" class="ai-btn-save-inline" title="保存全部 AI 设置">保存</button></div>';
	$h .= '</div>';
	$h .= '</div>';
	return $h;
}

if($action=="set")
{
	$ai_open            = isset($_POST['ai_open'])            ? $_POST['ai_open']            : 'off';
	$ai_admin_assistant = isset($_POST['ai_admin_assistant']) ? $_POST['ai_admin_assistant'] : 'off';
	$ai_provider        = isset($_POST['ai_provider'])        ? $_POST['ai_provider']        : 'custom';
	$ai_api_url         = isset($_POST['ai_api_url']) && is_string($_POST['ai_api_url'])      ? trim($_POST['ai_api_url'])   : '';
	$ai_api_key         = isset($_POST['ai_api_key']) && is_string($_POST['ai_api_key'])      ? $_POST['ai_api_key']         : '';
	$ai_model           = isset($_POST['ai_model'])   && is_string($_POST['ai_model'])        ? trim($_POST['ai_model'])     : '';
	$ai_temperature     = isset($_POST['ai_temperature']) && is_string($_POST['ai_temperature']) ? trim($_POST['ai_temperature']) : '';
	$ai_search_correct  = isset($_POST['ai_search_correct'])  ? $_POST['ai_search_correct']  : 'off';
	$ai_search_page     = isset($_POST['ai_search_page'])     ? $_POST['ai_search_page']     : 'off';
	$ai_recommend       = isset($_POST['ai_recommend'])       ? $_POST['ai_recommend']       : 'off';
	$ai_tmdb_key        = isset($_POST['ai_tmdb_key'])        ? trim($_POST['ai_tmdb_key'])  : '';
	$ai_input_censor    = isset($_POST['ai_input_censor'])    ? $_POST['ai_input_censor']    : 'off';
	$ai_limit_daily     = isset($_POST['ai_limit_daily'])     ? max(0, intval($_POST['ai_limit_daily']))     : 0;
	$ai_limit_minute    = isset($_POST['ai_limit_minute'])    ? max(0, intval($_POST['ai_limit_minute']))    : 0;

	// ===== 多接口：逐行收集 =====
	$ai_providers = array();
	if(isset($_POST['p_url']) && is_array($_POST['p_url']))
	{
		foreach($_POST['p_url'] as $i => $pUrl)
		{
			$pUrl   = is_string($pUrl) ? trim($pUrl) : '';
			$pKey   = isset($_POST['p_key'][$i])      && is_string($_POST['p_key'][$i])      ? trim($_POST['p_key'][$i])      : '';
			$pModel = isset($_POST['p_model'][$i])    && is_string($_POST['p_model'][$i])    ? trim($_POST['p_model'][$i])    : '';
			$pProv  = isset($_POST['p_provider'][$i]) && is_string($_POST['p_provider'][$i]) ? trim($_POST['p_provider'][$i]) : 'custom';
			$pName  = isset($_POST['p_name'][$i])     && is_string($_POST['p_name'][$i])     ? trim($_POST['p_name'][$i])     : '';
			$pOn    = (isset($_POST['p_enabled'][$i]) && $_POST['p_enabled'][$i] === 'on') ? 'on' : 'off';
			$pTemp  = isset($_POST['p_temp'][$i])     && is_string($_POST['p_temp'][$i])     ? trim($_POST['p_temp'][$i])     : '';
			if($pTemp !== '' && !is_numeric($pTemp)) $pTemp = '';
			if($pTemp !== '') $pTemp = (string)max(0, min(2, floatval($pTemp)));

			// 整行空白视为未使用
			if($pUrl === '' && $pKey === '' && $pModel === '' && $pName === '') continue;

			if($pProv !== 'custom' && isset($ai_provider_presets[$pProv]))
			{
				if($pUrl === '')   $pUrl   = $ai_provider_presets[$pProv]['url'];
				if($pModel === '') $pModel = $ai_provider_presets[$pProv]['model'];
			}
			if($pUrl === '')   $pUrl   = 'https://api.deepseek.com/v1';
			if($pModel === '') $pModel = 'deepseek-v4-flash';
			if($pName === '')  $pName  = ($pProv === 'custom') ? '自定义接口' : $pProv;

			$ai_providers[] = array(
				'enabled'  => $pOn,
				'provider' => $pProv,
				'name'     => $pName,
				'url'      => $pUrl,
				'key'      => $pKey,
				'model'    => $pModel,
				'temperature' => $pTemp,
			);
		}
	}
	else
	{
		// 兼容旧版单接口表单
		if($ai_provider !== 'custom' && isset($ai_provider_presets[$ai_provider]))
		{
			if($ai_api_url === '') $ai_api_url = $ai_provider_presets[$ai_provider]['url'];
			if($ai_model === '')   $ai_model   = $ai_provider_presets[$ai_provider]['model'];
		}
		if($ai_api_url === '') $ai_api_url = 'https://api.deepseek.com/v1';
		if($ai_model === '')   $ai_model   = 'deepseek-v4-flash';
		$ai_providers[] = array(
			'enabled'  => 'on',
			'provider' => $ai_provider,
			'name'     => '默认接口',
			'url'      => $ai_api_url,
			'key'      => $ai_api_key,
			'model'    => $ai_model,
			'temperature' => '',
		);
	}

	// 旧字段同步：优先第一个启用且已填 Key 的接口
	$__pick = null;
	foreach($ai_providers as $__one)
	{
		if($__one['enabled'] === 'on' && $__one['key'] !== '') { $__pick = $__one; break; }
	}
	if($__pick === null)
	{
		foreach($ai_providers as $__one)
		{
			if($__one['key'] !== '') { $__pick = $__one; break; }
		}
	}
	if($__pick === null && !empty($ai_providers)) $__pick = $ai_providers[0];
	$ai_provider = $__pick ? $__pick['provider'] : 'custom';
	$ai_api_url  = $__pick ? $__pick['url']      : '';
	$ai_api_key  = $__pick ? $__pick['key']      : '';
	$ai_model    = $__pick ? $__pick['model']    : 'deepseek-v4-flash';

	// 默认值兜底
	if($ai_temperature == '') $ai_temperature = '0.7';

	// 读取旧配置以保留当前用量，再加锁原子写入
	$__cfg_path = deepseek_ai_config_path();
	$__lock = deepseek_ai_lock();
	$__vars = deepseek_ai_read_vars($__cfg_path);

	$__vars['ai_open']           = $ai_open;
	$__vars['ai_admin_assistant'] = ($ai_admin_assistant === 'on') ? 'on' : 'off';
	$__vars['ai_provider']       = $ai_provider;
	$__vars['ai_providers']      = $ai_providers;
	$__vars['ai_api_url']        = $ai_api_url;
	$__vars['ai_api_key']        = $ai_api_key;
	$__vars['ai_model']          = $ai_model;
	$__vars['ai_temperature']    = $ai_temperature;
	$__vars['ai_search_correct'] = $ai_search_correct;
	$__vars['ai_search_page']    = $ai_search_page;
	$__vars['ai_recommend']      = $ai_recommend;
	$__vars['ai_tmdb_key']       = $ai_tmdb_key;
	$__vars['ai_input_censor']   = $ai_input_censor;
	$__vars['ai_limit_daily']    = $ai_limit_daily;
	$__vars['ai_limit_minute']   = $ai_limit_minute;

	// 当前用量不从表单覆盖，保留文件中的值
	if(!isset($__vars['ai_usage_date']))       $__vars['ai_usage_date'] = '';
	if(!isset($__vars['ai_usage_day']))        $__vars['ai_usage_day'] = 0;
	if(!isset($__vars['ai_usage_minute_key'])) $__vars['ai_usage_minute_key'] = '';
	if(!isset($__vars['ai_usage_minute']))     $__vars['ai_usage_minute'] = 0;

	$__saved = deepseek_ai_write_vars($__cfg_path, $__vars);
	if($__lock) { flock($__lock, LOCK_UN); fclose($__lock); }
	clearstatcache(true, $__cfg_path);
	if(function_exists('opcache_invalidate')) @opcache_invalidate($__cfg_path, true);
	if(!$__saved)
	{
		ShowMsg("保存失败，请检查 data/admin/ai.php 是否可写!","admin_ai.php?tab=settings");
		exit;
	}
	ShowMsg("成功保存设置!","admin_ai.php?tab=settings");
	exit;
}

// 读取配置（新变量优先，旧变量 fallback）
$ai_open           = "off";
$ai_admin_assistant = "on";
$ai_provider       = "custom";
$ai_providers      = array();
$ai_api_url        = "https://api.deepseek.com/v1";
$ai_api_key        = "";
$ai_model          = "deepseek-v4-flash";
$ai_temperature    = "0.7";
$ai_search_correct = "off";
$ai_search_page    = "off";
$ai_recommend      = "off";
$ai_tmdb_key       = "";
$ai_input_censor   = "off";
$ai_limit_daily    = 0;
$ai_limit_minute   = 0;
$ai_usage_date     = "";
$ai_usage_day      = 0;
$ai_usage_minute_key = "";
$ai_usage_minute   = 0;

// 配置文件：优先 /data/admin/ai.php，兼容旧 deepseek.php
$__cfg_file = file_exists("../data/admin/ai.php") ? "../data/admin/ai.php" : "../data/admin/deepseek.php";

$__cfg = array();
if(file_exists($__cfg_file))
{
	ob_start();
	include($__cfg_file);
	ob_end_clean();
	$__cfg['ai_open']           = isset($ai_open)           ? $ai_open           : 'off';
	$__cfg['ai_admin_assistant'] = isset($ai_admin_assistant) ? $ai_admin_assistant : 'on';
	$__cfg['ai_provider']       = isset($ai_provider)       ? $ai_provider       : 'custom';
	$__cfg['ai_providers']      = (isset($ai_providers) && is_array($ai_providers)) ? $ai_providers : array();
	$__cfg['ai_api_url']        = isset($ai_api_url)        ? $ai_api_url        : 'https://api.deepseek.com/v1';
	$__cfg['ai_api_key']        = isset($ai_api_key)        ? $ai_api_key        : '';
	$__cfg['ai_model']          = isset($ai_model)          ? $ai_model          : 'deepseek-v4-flash';
	$__cfg['ai_temperature']    = isset($ai_temperature)    ? $ai_temperature    : '0.7';
	$__cfg['ai_search_correct'] = isset($ai_search_correct) ? $ai_search_correct : 'off';
	$__cfg['ai_search_page']    = isset($ai_search_page)    ? $ai_search_page    : 'off';
	$__cfg['ai_recommend']      = isset($ai_recommend)      ? $ai_recommend      : 'off';
	$__cfg['ai_tmdb_key']       = isset($ai_tmdb_key)       ? $ai_tmdb_key       : '';
	$__cfg['ai_input_censor']   = isset($ai_input_censor)   ? $ai_input_censor   : 'off';
	$__cfg['ai_limit_daily']    = isset($ai_limit_daily)    ? max(0, intval($ai_limit_daily))    : 0;
	$__cfg['ai_limit_minute']   = isset($ai_limit_minute)   ? max(0, intval($ai_limit_minute))   : 0;
	$__cfg['ai_usage_date']     = isset($ai_usage_date)     ? $ai_usage_date     : '';
	$__cfg['ai_usage_day']      = isset($ai_usage_day)      ? max(0, intval($ai_usage_day))      : 0;
	$__cfg['ai_usage_minute_key'] = isset($ai_usage_minute_key) ? $ai_usage_minute_key : '';
	$__cfg['ai_usage_minute']   = isset($ai_usage_minute)   ? max(0, intval($ai_usage_minute))   : 0;

	// 旧变量名 fallback
	if(($__cfg['ai_api_url']=='https://api.deepseek.com/v1' || $__cfg['ai_api_url']=='' ) && isset($deepseek_api_url) && $deepseek_api_url!='')
		$__cfg['ai_api_url'] = $deepseek_api_url;
	if(in_array($__cfg['ai_model'], array('deepseek-chat', 'deepseek-v4-flash'), true) && isset($deepseek_model) && $deepseek_model!='')
		$__cfg['ai_model'] = $deepseek_model;
	if($__cfg['ai_api_key']=='' && isset($deepseek_api_key))
		$__cfg['ai_api_key'] = $deepseek_api_key;
	if($__cfg['ai_temperature']=='0.7' && isset($deepseek_temperature) && $deepseek_temperature!='')
		$__cfg['ai_temperature'] = $deepseek_temperature;
	if(isset($deepseek_open))
		$__cfg['ai_open'] = $deepseek_open;

	extract($__cfg);
}

// 当前用量展示：读取统一状态存储（sea_ai_usage 表），跨天/跨分钟自动归零
$__usageNow        = function_exists('sea_state_ai_usage_get') ? sea_state_ai_usage_get() : array('day' => 0, 'minute' => 0);
$__usageDayShow    = intval($__usageNow['day']);
$__usageMinuteShow = intval($__usageNow['minute']);

// 提供商预设 → 根据 URL 反查预设键名
function ai_guess_provider($provider, $url)
{
	global $ai_provider_presets;
	if($provider !== 'custom' && isset($ai_provider_presets[$provider])) return $provider;
	if($url !== '')
	{
		foreach($ai_provider_presets as $p => $preset)
		{
			if(rtrim($url, '/') === rtrim($preset['url'], '/')) return $p;
		}
	}
	return 'custom';
}

// 多接口配置 → 表单行数据
$ai_provider_rows = array();
if(!empty($ai_providers) && is_array($ai_providers))
{
	foreach($ai_providers as $p)
	{
		if(!is_array($p)) continue;
		$pUrl = isset($p['url']) ? trim($p['url']) : '';
		$ai_provider_rows[] = array(
			'enabled'  => (isset($p['enabled']) && $p['enabled'] === 'off') ? 'off' : 'on',
			'provider' => ai_guess_provider(isset($p['provider']) ? $p['provider'] : 'custom', $pUrl),
			'name'     => isset($p['name']) ? $p['name'] : '',
			'url'      => $pUrl,
			'key'      => isset($p['key']) ? $p['key'] : '',
			'model'    => isset($p['model']) ? $p['model'] : '',
			'temperature' => isset($p['temperature']) ? (string)$p['temperature'] : '',
		);
	}
}
// 旧单接口配置 → 生成一行
if(empty($ai_provider_rows))
{
	$ai_provider_rows[] = array(
		'enabled'  => 'on',
		'provider' => ai_guess_provider($ai_provider, $ai_api_url),
		'name'     => '',
		'url'      => $ai_api_url,
		'key'      => $ai_api_key,
		'model'    => $ai_model,
		'temperature' => '',
	);
}
$ai_provider = $ai_provider_rows[0]['provider'];

// 统计未处理视频数 & 总视频数
$__ai_count = 0;
$__ai_total = 0;
if(isset($dsql))
{
	$__row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_data WHERE v_ai=0 AND v_name<>'' AND v_recycled=0");
	$__row=is_array($__row)?$__row:array(); $__ai_count = intval($__row['c']);
	$__row2 = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_data WHERE v_name<>'' AND v_recycled=0");
	$__row2=is_array($__row2)?$__row2:array(); $__ai_total = intval($__row2['c']);
}

// 合规审查统计
$__censor = censor_source_stats();
$censorStats   = $__censor['src'];
$censorPending = $__censor['pending'];
$censorBad     = $__censor['bad'];
$aiCfg = deepseek_load_config();
$aiOpenOn = ($aiCfg['open'] === 'on');
$aiReady = ($aiOpenOn && !empty(deepseek_ai_active_providers($aiCfg)));

// 演职人员 AI 填充统计
$creditsStats = array(
	'1' => array('label'=>'演员', 'total'=>0, 'filled'=>0, 'pending'=>0),
	'2' => array('label'=>'导演', 'total'=>0, 'filled'=>0, 'pending'=>0),
);
$dsql->SetQuery("SELECT c.type AS tp,COUNT(*) AS total,"
	."SUM(CASE WHEN c.ename<>'' AND c.area<>'' AND c.birthday<>'' AND c.sex>0 AND CHAR_LENGTH(IFNULL(c.intro,''))>=80 THEN 1 ELSE 0 END) AS filled "
	."FROM sea_credits c GROUP BY c.type");
$dsql->Execute("cs1");
while($__row = $dsql->GetArray("cs1"))
{
	$__tp = intval($__row['tp']);
	if(!isset($creditsStats[$__tp])) continue;
	$creditsStats[$__tp]['total']  = intval($__row['total']);
	$creditsStats[$__tp]['filled'] = intval($__row['filled']);
}
$dsql->SetQuery("SELECT c.type AS tp,COUNT(*) AS cnum FROM sea_credits c "
	."LEFT JOIN sea_ai_credits_fill f ON f.cid=c.id "
	."WHERE c.name<>'' AND f.cid IS NULL AND (c.ename='' OR c.area='' OR c.birthday='' OR c.sex=0 OR CHAR_LENGTH(IFNULL(c.intro,''))<80) "
	."GROUP BY c.type");
$dsql->Execute("cs2");
while($__row = $dsql->GetArray("cs2"))
{
	$__tp = intval($__row['tp']);
	if(!isset($creditsStats[$__tp])) continue;
	$creditsStats[$__tp]['pending'] = intval($__row['cnum']);
}
$creditsPending = $creditsStats['1']['pending'] + $creditsStats['2']['pending'];
$creditsTotal   = $creditsStats['1']['total'] + $creditsStats['2']['total'];
$__picRow = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_credits WHERE name<>'' AND pic=''");
$__picRow = is_array($__picRow) ? $__picRow : array();
$creditsPicPending = intval($__picRow['c']);

// ====== 标签切换：看板 / 设置 ======
$aiTab = isset($_GET['tab']) ? preg_replace('/[^a-z]/', '', strtolower((string)$_GET['tab'])) : '';
if(!in_array($aiTab, array('dashboard', 'settings'), true)) $aiTab = 'dashboard';

function ai_dash_num($n)
{
	$n = intval($n);
	if($n >= 100000000) return rtrim(rtrim(number_format($n / 100000000, 2, '.', ''), '0'), '.').' 亿';
	if($n >= 10000) return rtrim(rtrim(number_format($n / 10000, 2, '.', ''), '0'), '.').' 万';
	return number_format($n);
}

function ai_dash_rate($ok, $all)
{
	$all = intval($all);
	if($all <= 0) return '—';
	return round(intval($ok) * 100 / $all, 1).'%';
}

function ai_dash_norm($row)
{
	$row = is_array($row) ? $row : array();
	$calls = isset($row['calls']) ? intval($row['calls']) : 0;
	$success = isset($row['success']) ? intval($row['success']) : 0;
	return array(
		'calls'      => $calls,
		'success'    => $success,
		'fail'       => isset($row['fail']) ? intval($row['fail']) : 0,
		'prompt'     => isset($row['prompt_tokens']) ? intval($row['prompt_tokens']) : 0,
		'completion' => isset($row['completion_tokens']) ? intval($row['completion_tokens']) : 0,
		'total'      => isset($row['total_tokens']) ? intval($row['total_tokens']) : 0,
		'cache'      => isset($row['cache_tokens']) ? intval($row['cache_tokens']) : 0,
		'duration'   => isset($row['duration_ms']) ? intval($row['duration_ms']) : 0,
	);
}

// ====== 看板数据（仅看板页加载） ======
$aiDash = array(
	'ready'  => false,
	'today'  => ai_dash_norm(array()),
	'all'    => ai_dash_norm(array()),
	'days'   => array(),
	'scenes' => array(),
	'models' => array(),
	'badLevel' => array('3'=>0, '2'=>0, '1'=>0, '0'=>0),
	'badCat'   => array(),
);
$__sceneLabels = function_exists('sea_ai_stat_scene_labels') ? sea_ai_stat_scene_labels() : array();

if($aiTab === 'dashboard')
{
	$__todayStr = date('Y-m-d');
	$__fromStr  = date('Y-m-d', strtotime('-6 days'));
	$__fromTs   = strtotime($__fromStr.' 00:00:00');
	$__statTbl  = sea_state_table('ai_stat');
	$__statTblName = str_replace('`', '', $__statTbl);
	$__chk = $dsql->GetOne("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".addslashes($__statTblName)."'");
	$__hasStatTbl = (is_array($__chk) && !empty($__chk));
	$aiDash['ready'] = $__hasStatTbl;

	$__statFields = "SUM(calls) AS calls,SUM(success) AS success,SUM(fail) AS fail,"
		."SUM(prompt_tokens) AS prompt_tokens,SUM(completion_tokens) AS completion_tokens,"
		."SUM(total_tokens) AS total_tokens,SUM(cache_tokens) AS cache_tokens,SUM(duration_ms) AS duration_ms";
	$__dailyRaw = array();

	if($__hasStatTbl)
	{
		$r = $dsql->GetOne("SELECT {$__statFields} FROM {$__statTbl} WHERE stat_date='{$__todayStr}'");
		if(is_array($r)) $aiDash['today'] = ai_dash_norm($r);

		$r = $dsql->GetOne("SELECT {$__statFields} FROM {$__statTbl}");
		if(is_array($r)) $aiDash['all'] = ai_dash_norm($r);

		$dsql->SetQuery("SELECT scene,{$__statFields} FROM {$__statTbl} GROUP BY scene ORDER BY SUM(calls) DESC");
		$dsql->Execute("ai_dash_scene");
		while($r = $dsql->GetArray("ai_dash_scene"))
		{
			$one = ai_dash_norm($r);
			$one['scene'] = isset($r['scene']) ? $r['scene'] : '';
			$aiDash['scenes'][] = $one;
		}

		$dsql->SetQuery("SELECT model,{$__statFields} FROM {$__statTbl} GROUP BY model ORDER BY SUM(calls) DESC LIMIT 20");
		$dsql->Execute("ai_dash_model");
		while($r = $dsql->GetArray("ai_dash_model"))
		{
			$one = ai_dash_norm($r);
			$one['model'] = isset($r['model']) ? $r['model'] : '';
			$aiDash['models'][] = $one;
		}

		$dsql->SetQuery("SELECT stat_date,{$__statFields} FROM {$__statTbl} WHERE stat_date>='{$__fromStr}' GROUP BY stat_date");
		$dsql->Execute("ai_dash_day");
		while($r = $dsql->GetArray("ai_dash_day"))
		{
			$one = ai_dash_norm($r);
			$__dailyRaw[$r['stat_date']] = $one;
		}
	}

	// 前台 AI 每日调用量（sea_ai_usage 仅保留近 7 天）
	$__feRaw = array();
	$__usageTbl = sea_state_table('ai_usage');
	$__usageTblName = str_replace('`', '', $__usageTbl);
	$__chk2 = $dsql->GetOne("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".addslashes($__usageTblName)."'");
	if(is_array($__chk2) && !empty($__chk2))
	{
		$dsql->SetQuery("SELECT period_key,usage_count FROM {$__usageTbl} WHERE usage_type='day' AND period_key>='{$__fromStr}'");
		$dsql->Execute("ai_dash_fe");
		while($r = $dsql->GetArray("ai_dash_fe"))
		{
			$__feRaw[$r['period_key']] = intval($r['usage_count']);
		}
	}

	// 近 7 日合规审查记录 / 新增违规
	$__censorRaw = array();
	$dsql->SetQuery("SELECT FROM_UNIXTIME(addtime,'%Y-%m-%d') AS d,COUNT(*) AS c,SUM(bad) AS b FROM sea_ai_censor WHERE addtime>={$__fromTs} GROUP BY d");
	$dsql->Execute("ai_dash_censor");
	while($r = $dsql->GetArray("ai_dash_censor"))
	{
		$__censorRaw[$r['d']] = array('c'=>intval($r['c']), 'b'=>intval($r['b']));
	}

	for($i = 0; $i < 7; $i++)
	{
		$d = date('Y-m-d', strtotime("-{$i} days"));
		$one = isset($__dailyRaw[$d]) ? $__dailyRaw[$d] : ai_dash_norm(array());
		$one['date'] = $d;
		$one['fe'] = isset($__feRaw[$d]) ? $__feRaw[$d] : 0;
		$one['censor'] = isset($__censorRaw[$d]) ? $__censorRaw[$d]['c'] : 0;
		$one['bad'] = isset($__censorRaw[$d]) ? $__censorRaw[$d]['b'] : 0;
		$aiDash['days'][] = $one;
	}

	// 违规程度分布
	$dsql->SetQuery("SELECT level,COUNT(*) AS c FROM sea_ai_censor WHERE bad=1 GROUP BY level");
	$dsql->Execute("ai_dash_lv");
	while($r = $dsql->GetArray("ai_dash_lv"))
	{
		$lv = intval($r['level']);
		$aiDash['badLevel'][$lv] = intval($r['c']);
	}

	// 违规类别 TOP
	$dsql->SetQuery("SELECT category,COUNT(*) AS c FROM sea_ai_censor WHERE bad=1 AND category<>'' GROUP BY category ORDER BY c DESC LIMIT 8");
	$dsql->Execute("ai_dash_cat");
	while($r = $dsql->GetArray("ai_dash_cat"))
	{
		$aiDash['badCat'][] = array('name'=>$r['category'], 'count'=>intval($r['c']));
	}
}

// 看板辅助展示值
$__dashToday = $aiDash['today'];
$__dashAll   = $aiDash['all'];
$__dashWeekCalls = 0;
$__dashWeekOk    = 0;
foreach($aiDash['days'] as $__d)
{
	$__dashWeekCalls += $__d['calls'];
	$__dashWeekOk    += $__d['success'];
}
$__activeProviders = deepseek_ai_active_providers($aiCfg);
$__providerTotal   = is_array($ai_providers) ? count($ai_providers) : 0;
$__providerActive  = is_array($__activeProviders) ? count($__activeProviders) : 0;
$__dashAvgMs = $__dashToday['calls'] > 0 ? round($__dashToday['duration'] / $__dashToday['calls']) : 0;
$__dashCacheRate = $__dashToday['prompt'] > 0 ? round($__dashToday['cache'] * 100 / $__dashToday['prompt'], 1) : 0;
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<title>AI 接口设置</title>
<link  href="img/style.css" rel="stylesheet" type="text/css" />
<script src="js/common.js" type="text/javascript"></script>
<script src="js/main.js" type="text/javascript"></script>

<style type="text/css">
/* ===== AI 页面统一样式 ===== */
.ai-card{margin-top:16px;border:1px solid #dbe7e4;border-radius:8px;background:#f7fbfa;padding:18px 20px;box-shadow:0 1px 2px rgba(16,40,34,.04);}
.ai-card + .ai-card{margin-top:16px;}
.ai-card-head{display:flex;align-items:center;gap:8px;}
.ai-card-icon{font-size:18px;line-height:1;}
.ai-card-title{font-size:15px;font-weight:700;color:#123c36;}
.ai-card-desc{margin-top:10px;font-size:13px;color:#5b6b68;line-height:1.8;}
.ai-actions{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-top:14px;}
.ai-actions + .ai-actions{margin-top:10px;}
.btn.ai-btn{border:1px solid transparent;border-radius:5px;color:#fff;font-weight:600;font-size:13px;line-height:1;padding:10px 18px;cursor:pointer;box-shadow:0 1px 2px rgba(15,23,42,.12);transition:filter .15s ease;}
.btn.ai-btn:hover{filter:brightness(1.06);}
.btn.ai-btn:disabled{opacity:.55;cursor:not-allowed;box-shadow:none;filter:none;}
.ai-btn-primary{background:#1d4ed8;border-color:#1e40af;}
.ai-btn-danger{background:#bb3754;border-color:#9d354b;}
.ai-btn-teal{background:#0f766e;border-color:#115e59;}
button.btn.ai-btn-teal,button.ai-btn-teal{color:#fff;}
button.btn.ai-btn-teal:hover,button.ai-btn-teal:hover{color:#fff;}
/* 覆盖后台通用 input[type=button] 的白底样式，保证彩色按钮文字可见 */
body input.btn.ai-btn-primary{background:#1d4ed8;border-color:#1e40af;color:#fff;}
body input.btn.ai-btn-primary:hover{background:#1e40af;border-color:#1e3a8a;color:#fff;}
body input.btn.ai-btn-danger{background:#bb3754;border-color:#9d354b;color:#fff;}
body input.btn.ai-btn-danger:hover{background:#9d354b;border-color:#82303f;color:#fff;}
body input.btn.ai-btn-teal{background:#0f766e;border-color:#115e59;color:#fff;}
body input.btn.ai-btn-teal:hover{background:#115e59;border-color:#134e4a;color:#fff;}
.ai-hint{font-size:12px;color:#8a9694;}
/* 批量填充项选择 */
.ai-scope-row{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-top:12px;}
.ai-scope-row .ai-scope-label{font-size:13px;color:#3d4a48;font-weight:600;}
.ai-scope-chip input{display:none;}
.ai-scope-chip span{display:inline-block;padding:5px 12px;border:1px solid #d5dbe1;border-radius:14px;font-size:12px;color:#5b6b68;background:#fff;cursor:pointer;user-select:none;}
.ai-scope-chip input:checked + span{background:#1d4ed8;border-color:#1e40af;color:#fff;}
.ai-count{color:#e67e22;font-weight:700;}
.ai-count-red{color:#dc2626;font-weight:700;}
.ai-count-green{color:#16a34a;font-weight:700;}
.ai-alert{margin-top:12px;border:1px solid #f5c2c7;background:#fde8ea;color:#9d1c24;padding:9px 12px;border-radius:5px;font-size:13px;}
table.ai-table{margin-top:14px;}
table.ai-table td{height:34px;padding:8px 10px;}
table.ai-table td b{color:#33413f;}
/* 设置表单 */
#ai_form .td_border{padding:9px 12px;font-size:13px;color:#3d4a48;line-height:1.9;}
#ai_form input:not([type="radio"]):not([type="checkbox"]):not([type="submit"]):not([type="button"]){height:30px;padding:0 9px;border:1px solid #d5dbe1;border-radius:4px;background:#fff;font-size:13px;color:#1f2937;}
#ai_form select{height:30px;padding:0 6px;border:1px solid #d5dbe1;border-radius:4px;background:#fff;font-size:13px;}
#ai_form input[type="submit"]{padding:8px 26px;border-radius:5px;font-weight:600;letter-spacing:1px;}
.ai-note{padding:10px 12px;border:0;border-radius:5px;font-size:12px;line-height:1.9;background:#eef5f4;color:#4c5c59;}
/* 违规浮窗 */
.ai-modal-head{background:linear-gradient(135deg,#0f766e,#0ea5e9);color:#fff;padding:14px 20px;font-size:15px;font-weight:700;display:flex;justify-content:space-between;align-items:center;flex:none;}
.ai-modal-toolbar{padding:12px 16px;border-bottom:1px solid #eef0f2;display:flex;align-items:center;flex-wrap:wrap;gap:10px;flex:none;font-size:13px;color:#495653;}
.ai-modal-toolbar select{height:30px;padding:0 6px;border:1px solid #d5dbe1;border-radius:4px;background:#fff;}

/* 设置区栅格 */
.ai-settings-section{margin-top:16px;border:1px solid #e6ecea;border-radius:8px;background:#fff;overflow:hidden;}
.ai-settings-section:first-of-type{margin-top:0;}
.ai-settings-head{padding:11px 16px;background:#f3f8f6;border-bottom:1px solid #e6ecea;font-size:14px;font-weight:700;color:#1f4640;}
.ai-field{display:flex;align-items:flex-start;gap:14px;padding:11px 16px;border-bottom:1px dashed #eef2f1;font-size:13px;color:#3d4a48;}
.ai-field:last-child{border-bottom:0;}
.ai-field > label{flex:0 0 128px;text-align:right;color:#6b7a77;line-height:30px;}
.ai-field .ai-ctrl{flex:1;min-width:0;line-height:30px;}
.ai-field .ai-ctrl .ai-hint{margin-left:8px;}
.ai-radio{display:inline-flex;align-items:center;gap:5px;margin-right:16px;color:#33413f;cursor:pointer;}
.ai-form-actions{padding:16px 4px 4px;}
/* 多接口列表 */
.ai-provider-list{margin-top:4px;}
.ai-provider-row{border:1px solid #e2eae8;border-radius:6px;padding:10px 12px 12px;margin-bottom:10px;background:#fbfdfc;}
.ai-provider-row-head{display:flex;align-items:center;gap:14px;margin-bottom:8px;}
.ai-provider-row-head .ai-provider-no{font-weight:700;color:#1f4640;font-size:13px;}
.ai-provider-row.has-error .ai-provider-no::after{content:" ⚠";color:#c0263f;}
.ai-provider-row.collapsed{padding:8px 12px;}
.ai-provider-row.collapsed .ai-provider-row-head{margin-bottom:0;}
.ai-provider-brief{flex:1;min-width:0;color:#5f7270;font-size:12px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
.ai-provider-toggle{border:1px solid #cfe0db;background:#fff;color:#2f6f62;border-radius:4px;padding:2px 10px;font-size:12px;cursor:pointer;flex-shrink:0;}
.ai-provider-toggle:hover{background:#f2f8f6;}
.ai-provider-row-head .ai-provider-del{margin-left:0;border:1px solid #e3c3cb;background:#fff;color:#a93650;border-radius:4px;padding:2px 10px;font-size:12px;cursor:pointer;flex-shrink:0;}
.ai-provider-row-head .ai-provider-del:hover{background:#fbeef1;}
.ai-provider-row-foot{display:flex;justify-content:flex-start;margin-top:10px;padding-top:8px;border-top:1px dashed #e2eae8;}
.ai-btn-save-inline{background:#0f766e;border:1px solid #0f766e;color:#fff;border-radius:4px;padding:5px 20px;font-size:12px;cursor:pointer;}
.ai-btn-save-inline:hover{background:#115e59;border-color:#115e59;}
.ai-provider-grid{display:grid;grid-template-columns:80px 1fr;gap:7px 10px;align-items:center;font-size:13px;color:#6b7a77;}
.ai-provider-grid > label{text-align:right;line-height:1.6;}
.ai-provider-grid input[type="text"]{max-width:100%;box-sizing:border-box;}
.ai-provider-grid input.ai-invalid{border-color:#dc2626 !important;background:#fff5f6 !important;}
.ai-provider-err{display:none;margin-top:8px;padding:6px 9px;border-radius:4px;background:#fdecef;border:1px solid #f3c3cc;color:#b4233d;font-size:12px;line-height:1.6;}
@media screen and (max-width:760px){
	.ai-provider-grid{grid-template-columns:1fr;}
	.ai-provider-grid > label{text-align:left;}
}
@media screen and (max-width:760px){
	.ai-field{flex-direction:column;gap:4px;}
	.ai-field > label{flex:none;text-align:left;line-height:1.6;}
}
/* 标签导航 */
.ai-tabs{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 16px;}
.ai-tabs a{display:inline-block;padding:8px 20px;border:1px solid #dbe7e4;border-radius:6px;text-decoration:none;color:#4c5c59;background:#fff;font-size:13px;line-height:1.5;transition:background .15s,border-color .15s,color .15s;}
.ai-tabs a:hover{border-color:#a9cfc8;background:#f3f9f8;color:#123c36;text-decoration:none;}
.ai-tabs a.on{background:#0f766e;border-color:#0f766e;color:#fff;font-weight:600;}
.ai-tabs a.on:hover{background:#115e59;border-color:#115e59;color:#fff;}
/* 看板 */
.ai-dash-cards{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:0 0 14px;}
.ai-dash-card{border:1px solid #dbe7e4;border-radius:8px;background:#fff;padding:13px 15px;box-shadow:0 1px 2px rgba(16,40,34,.04);}
.ai-dash-label{color:#7b8b88;font-size:12px;margin:0 0 6px;}
.ai-dash-value{font-size:19px;font-weight:700;color:#123c36;line-height:1.35;word-break:break-all;font-variant-numeric:tabular-nums;}
.ai-dash-value small{font-size:12px;font-weight:400;color:#7b8b88;}
.ai-dash-meta{font-size:12px;font-weight:400;color:#5b6b68;line-height:1.7;}
.ai-dash-panel{border:1px solid #dbe7e4;border-radius:8px;background:#fff;margin:0 0 14px;overflow:hidden;box-shadow:0 1px 2px rgba(16,40,34,.04);}
.ai-dash-panel-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:11px 16px;border-bottom:1px solid #eef3f2;background:#f5faf9;}
.ai-dash-panel-head h2{margin:0;font-size:14px;font-weight:700;color:#1f4640;}
.ai-dash-panel-body{overflow-x:auto;}
table.ai-dash-table{width:100%;border-collapse:collapse;}
table.ai-dash-table th,table.ai-dash-table td{padding:9px 12px;border-bottom:1px solid #eef2f1;text-align:left;font-size:13px;color:#33413f;white-space:nowrap;font-variant-numeric:tabular-nums;}
table.ai-dash-table th{background:#f8fbfa;color:#5b6b68;font-size:12px;font-weight:600;}
table.ai-dash-table tr:last-child td{border-bottom:0;}
.ai-dash-empty{padding:26px 16px;text-align:center;color:#98a5a3;font-size:13px;}
.ai-dash-badge{display:inline-block;padding:1px 8px;border-radius:999px;font-size:11px;line-height:18px;white-space:nowrap;background:#eef3f2;color:#4c5c59;}
.ai-dash-badge-ok{background:#e7f7ef;color:#0a7d32;}
.ai-dash-badge-warn{background:#fff4df;color:#a86400;}
.ai-dash-badge-danger{background:#fdecec;color:#b42318;}
.ai-dash-muted{color:#98a5a3;}
.ai-dash-notice{margin:0 0 14px;padding:10px 14px;border:1px solid #f1e3c2;border-left:4px solid #d99a1b;border-radius:6px;background:#fdf8ec;color:#7a5a17;font-size:13px;line-height:1.8;}
.ai-dash-notice a{color:#1d4ed8;}
.ai-dash-bar{display:inline-block;width:90px;height:6px;border-radius:3px;background:#eef3f2;vertical-align:middle;margin-right:6px;overflow:hidden;}
.ai-dash-bar i{display:block;height:100%;background:#0f766e;border-radius:3px;}
@media screen and (max-width:900px){.ai-dash-cards{grid-template-columns:repeat(2,minmax(0,1fr));}}
</style>
</head>
<body>
<script type="text/JavaScript">if(parent.$('admincpnav')) parent.$('admincpnav').innerHTML='后台首页&nbsp;&raquo;&nbsp;管理员&nbsp;&raquo;&nbsp;AI 智能扩展';</script>
<div class="r_main">
  <div class="r_content">
    <div class="r_content_1">
<nav class="ai-tabs">
	<a href="?tab=dashboard" class="<?php echo $aiTab === 'dashboard' ? 'on' : ''; ?>">看板</a>
	<a href="?tab=settings" class="<?php echo $aiTab === 'settings' ? 'on' : ''; ?>">设置</a>
</nav>
<?php if($aiTab === 'dashboard') { ?>
<?php if(!$aiOpenOn || $__providerActive <= 0) { ?>
<div class="ai-dash-notice">AI 功能当前未开启或没有可用接口，看板数据不会继续更新。<a href="?tab=settings">前往设置</a></div>
<?php } ?>
<?php if(!$aiDash['ready']) { ?>
<div class="ai-dash-notice">AI 消耗统计表尚未初始化，首次调用 AI 接口后将自动开始统计 Token 消耗；下方业务数据统计不受影响。</div>
<?php } ?>

<div class="ai-dash-cards">
	<div class="ai-dash-card">
		<div class="ai-dash-label">AI 功能状态</div>
		<div class="ai-dash-value"><?php echo $aiOpenOn ? '<span class="ai-dash-badge ai-dash-badge-ok">已开启</span>' : '<span class="ai-dash-badge ai-dash-badge-danger">已关闭</span>'; ?></div>
		<div class="ai-dash-meta">可用接口 <?php echo intval($__providerActive); ?> / 共 <?php echo intval($__providerTotal); ?> 个</div>
	</div>
	<div class="ai-dash-card">
		<div class="ai-dash-label">今日 AI 调用</div>
		<div class="ai-dash-value"><?php echo ai_dash_num($__dashToday['calls']); ?> <small>次</small></div>
		<div class="ai-dash-meta">成功 <?php echo intval($__dashToday['success']); ?> · 失败 <?php echo intval($__dashToday['fail']); ?> · 成功率 <?php echo ai_dash_rate($__dashToday['success'], $__dashToday['calls']); ?></div>
	</div>
	<div class="ai-dash-card">
		<div class="ai-dash-label">今日 Token 消耗</div>
		<div class="ai-dash-value"><?php echo ai_dash_num($__dashToday['total']); ?></div>
		<div class="ai-dash-meta">输入 <?php echo ai_dash_num($__dashToday['prompt']); ?> · 输出 <?php echo ai_dash_num($__dashToday['completion']); ?> · 缓存命中 <?php echo ai_dash_num($__dashToday['cache']); ?></div>
	</div>
	<div class="ai-dash-card">
		<div class="ai-dash-label">累计 Token 消耗</div>
		<div class="ai-dash-value"><?php echo ai_dash_num($__dashAll['total']); ?></div>
		<div class="ai-dash-meta">累计调用 <?php echo ai_dash_num($__dashAll['calls']); ?> 次 · 成功率 <?php echo ai_dash_rate($__dashAll['success'], $__dashAll['calls']); ?></div>
	</div>
</div>

<div class="ai-dash-cards">
	<div class="ai-dash-card">
		<div class="ai-dash-label">今日前台调用</div>
		<div class="ai-dash-value"><?php echo ai_dash_num($__usageDayShow); ?> <small>次</small></div>
		<div class="ai-dash-meta">本分钟 <?php echo intval($__usageMinuteShow); ?> 次 · 每日限额 <?php echo intval($ai_limit_daily) > 0 ? intval($ai_limit_daily).' 次' : '不限'; ?> · 每分钟限额 <?php echo intval($ai_limit_minute) > 0 ? intval($ai_limit_minute).' 次' : '不限'; ?></div>
	</div>
	<div class="ai-dash-card">
		<div class="ai-dash-label">近 7 日调用</div>
		<div class="ai-dash-value"><?php echo ai_dash_num($__dashWeekCalls); ?> <small>次</small></div>
		<div class="ai-dash-meta">成功 <?php echo ai_dash_num($__dashWeekOk); ?> 次 · 成功率 <?php echo ai_dash_rate($__dashWeekOk, $__dashWeekCalls); ?></div>
	</div>
	<div class="ai-dash-card">
		<div class="ai-dash-label">今日平均耗时</div>
		<div class="ai-dash-value"><?php echo $__dashAvgMs > 0 ? intval($__dashAvgMs).' <small>ms</small>' : '<span class="ai-dash-muted">—</span>'; ?></div>
		<div class="ai-dash-meta">今日缓存命中率 <?php echo $__dashCacheRate; ?>%（命中 <?php echo ai_dash_num($__dashToday['cache']); ?> / 输入 <?php echo ai_dash_num($__dashToday['prompt']); ?>）</div>
	</div>
	<div class="ai-dash-card">
		<div class="ai-dash-label">待处理业务</div>
		<div class="ai-dash-value"><?php echo ai_dash_num($__ai_count + $censorPending + $creditsPending); ?> <small>条</small></div>
		<div class="ai-dash-meta">视频 <?php echo intval($__ai_count); ?> · 合规待检测 <?php echo intval($censorPending); ?> · 待补全人员 <?php echo intval($creditsPending); ?></div>
	</div>
</div>

<div class="ai-dash-panel">
	<div class="ai-dash-panel-head"><h2>近 7 天消耗趋势</h2><span class="ai-dash-meta">按自然日统计</span></div>
	<div class="ai-dash-panel-body">
	<table class="ai-dash-table">
		<thead><tr>
			<th>日期</th><th>调用次数</th><th>成功 / 失败</th><th>成功率</th><th>输入 Token</th><th>输出 Token</th><th>总 Token</th><th>缓存命中</th><th>前台调用</th><th>平均耗时</th><th>审查记录</th><th>新增违规</th>
		</tr></thead>
		<tbody>
		<?php foreach($aiDash['days'] as $__d) { ?>
		<tr>
			<td><?php echo htmlspecialchars($__d['date']); ?></td>
			<td><?php echo intval($__d['calls']); ?></td>
			<td><?php echo intval($__d['success']); ?> / <span class="<?php echo intval($__d['fail']) > 0 ? 'ai-count-red' : 'ai-dash-muted'; ?>"><?php echo intval($__d['fail']); ?></span></td>
			<td><?php echo ai_dash_rate($__d['success'], $__d['calls']); ?></td>
			<td><?php echo number_format(intval($__d['prompt'])); ?></td>
			<td><?php echo number_format(intval($__d['completion'])); ?></td>
			<td><b><?php echo number_format(intval($__d['total'])); ?></b></td>
			<td><?php echo number_format(intval($__d['cache'])); ?></td>
			<td><?php echo intval($__d['fe']); ?></td>
			<td><?php echo $__d['calls'] > 0 ? intval(round($__d['duration'] / $__d['calls'])).' ms' : '<span class="ai-dash-muted">—</span>'; ?></td>
			<td><?php echo intval($__d['censor']); ?></td>
			<td><?php echo intval($__d['bad']) > 0 ? '<span class="ai-count-red">'.intval($__d['bad']).'</span>' : '0'; ?></td>
		</tr>
		<?php } ?>
		</tbody>
	</table>
	</div>
</div>

<div class="ai-dash-panel">
	<div class="ai-dash-panel-head"><h2>按场景消耗</h2><span class="ai-dash-meta">累计统计</span></div>
	<div class="ai-dash-panel-body">
	<?php if(empty($aiDash['scenes'])) { ?>
	<div class="ai-dash-empty">暂无场景消耗数据</div>
	<?php } else { ?>
	<table class="ai-dash-table">
		<thead><tr><th>场景</th><th>调用次数</th><th>成功 / 失败</th><th>成功率</th><th>输入 Token</th><th>输出 Token</th><th>总 Token</th><th>缓存命中</th><th>平均耗时</th></tr></thead>
		<tbody>
		<?php foreach($aiDash['scenes'] as $__s) { $__sName = isset($__sceneLabels[$__s['scene']]) ? $__sceneLabels[$__s['scene']] : ($__s['scene'] !== '' ? $__s['scene'] : '其他'); ?>
		<tr>
			<td><?php echo htmlspecialchars($__sName); ?></td>
			<td><?php echo intval($__s['calls']); ?></td>
			<td><?php echo intval($__s['success']); ?> / <span class="<?php echo intval($__s['fail']) > 0 ? 'ai-count-red' : 'ai-dash-muted'; ?>"><?php echo intval($__s['fail']); ?></span></td>
			<td><?php echo ai_dash_rate($__s['success'], $__s['calls']); ?></td>
			<td><?php echo number_format(intval($__s['prompt'])); ?></td>
			<td><?php echo number_format(intval($__s['completion'])); ?></td>
			<td><b><?php echo number_format(intval($__s['total'])); ?></b></td>
			<td><?php echo number_format(intval($__s['cache'])); ?></td>
			<td><?php echo $__s['calls'] > 0 ? intval(round($__s['duration'] / $__s['calls'])).' ms' : '<span class="ai-dash-muted">—</span>'; ?></td>
		</tr>
		<?php } ?>
		</tbody>
	</table>
	<?php } ?>
	</div>
</div>

<div class="ai-dash-panel">
	<div class="ai-dash-panel-head"><h2>按模型消耗</h2><span class="ai-dash-meta">累计统计，最多显示 20 个模型</span></div>
	<div class="ai-dash-panel-body">
	<?php if(empty($aiDash['models'])) { ?>
	<div class="ai-dash-empty">暂无模型消耗数据</div>
	<?php } else { ?>
	<table class="ai-dash-table">
		<thead><tr><th>模型</th><th>调用次数</th><th>成功 / 失败</th><th>成功率</th><th>输入 Token</th><th>输出 Token</th><th>总 Token</th><th>缓存命中</th></tr></thead>
		<tbody>
		<?php foreach($aiDash['models'] as $__m) { ?>
		<tr>
			<td><?php echo $__m['model'] !== '' ? htmlspecialchars($__m['model']) : '<span class="ai-dash-muted">未知模型</span>'; ?></td>
			<td><?php echo intval($__m['calls']); ?></td>
			<td><?php echo intval($__m['success']); ?> / <span class="<?php echo intval($__m['fail']) > 0 ? 'ai-count-red' : 'ai-dash-muted'; ?>"><?php echo intval($__m['fail']); ?></span></td>
			<td><?php echo ai_dash_rate($__m['success'], $__m['calls']); ?></td>
			<td><?php echo number_format(intval($__m['prompt'])); ?></td>
			<td><?php echo number_format(intval($__m['completion'])); ?></td>
			<td><b><?php echo number_format(intval($__m['total'])); ?></b></td>
			<td><?php echo number_format(intval($__m['cache'])); ?></td>
		</tr>
		<?php } ?>
		</tbody>
	</table>
	<?php } ?>
	</div>
</div>

<div class="ai-dash-panel">
	<div class="ai-dash-panel-head"><h2>批量 AI 处理视频数据</h2><span class="ai-dash-meta">已处理指 v_ai=1 的影片</span></div>
	<div class="ai-dash-panel-body">
	<?php
		$__aiDone = max(0, intval($__ai_total) - intval($__ai_count));
		$__aiPct  = intval($__ai_total) > 0 ? round($__aiDone * 100 / intval($__ai_total), 1) : 0;
	?>
	<table class="ai-dash-table">
		<thead><tr><th>数据范围</th><th>视频总数</th><th>已处理</th><th>待处理</th><th>完成率</th></tr></thead>
		<tbody>
		<tr>
			<td>全部影片</td>
			<td><?php echo intval($__ai_total); ?></td>
			<td><?php echo intval($__aiDone); ?></td>
			<td><?php echo intval($__ai_count) > 0 ? '<span class="ai-count">'.intval($__ai_count).'</span>' : '0'; ?></td>
			<td><span class="ai-dash-bar"><i style="width:<?php echo $__aiPct; ?>%;"></i></span><?php echo $__aiPct; ?>%</td>
		</tr>
		</tbody>
	</table>
	</div>
</div>

<div class="ai-dash-panel">
	<div class="ai-dash-panel-head"><h2>内容合规审查</h2><span class="ai-dash-meta">待检测 <?php echo intval($censorPending); ?> 条 · 违规 <?php echo intval($censorBad); ?> 条</span></div>
	<div class="ai-dash-panel-body">
	<table class="ai-dash-table">
		<thead><tr><th>数据来源</th><th>已检测</th><th>总数</th><th>待检测</th><th>违规记录</th><th>检测进度</th></tr></thead>
		<tbody>
		<?php foreach($censorStats as $src=>$st) { $__cp = intval($st['total']) > 0 ? round(intval($st['done']) * 100 / intval($st['total']), 1) : 0; ?>
		<tr>
			<td><?php echo htmlspecialchars($st['label']); ?></td>
			<td><?php echo intval($st['done']); ?></td>
			<td><?php echo intval($st['total']); ?></td>
			<td><?php echo intval($st['pending']) > 0 ? '<span class="ai-count">'.intval($st['pending']).'</span>' : '0'; ?></td>
			<td><?php echo intval($st['bad']) > 0 ? '<span class="ai-count-red">'.intval($st['bad']).'</span>' : '0'; ?></td>
			<td><span class="ai-dash-bar"><i style="width:<?php echo $__cp; ?>%;"></i></span><?php echo $__cp; ?>%</td>
		</tr>
		<?php } ?>
		</tbody>
	</table>
	<div style="padding:10px 14px;border-top:1px solid #eef2f1;font-size:12px;color:#5b6b68;line-height:1.9;">
		违规程度：<span class="ai-count-red">严重 <?php echo intval($aiDash['badLevel'][3]); ?></span> · 一般 <?php echo intval($aiDash['badLevel'][2]); ?> · 轻微 <?php echo intval($aiDash['badLevel'][1]); ?><?php if(intval($aiDash['badLevel'][0]) > 0) { ?> · 未分级 <?php echo intval($aiDash['badLevel'][0]); ?><?php } ?>
		<?php if(!empty($aiDash['badCat'])) { ?>
		<br>违规类别 TOP：
		<?php foreach($aiDash['badCat'] as $__c) { ?><span class="ai-dash-badge ai-dash-badge-danger" style="margin-right:6px;"><?php echo htmlspecialchars($__c['name']); ?> <?php echo intval($__c['count']); ?></span><?php } ?>
		<?php } ?>
	</div>
	</div>
</div>

<div class="ai-dash-panel">
	<div class="ai-dash-panel-head"><h2>演职人员 AI 补全</h2><span class="ai-dash-meta">共 <?php echo intval($creditsTotal); ?> 人 · 待补头像 <?php echo intval($creditsPicPending); ?> 人</span></div>
	<div class="ai-dash-panel-body">
	<table class="ai-dash-table">
		<thead><tr><th>类型</th><th>总数</th><th>已补全</th><th>待补全</th><th>补全率</th></tr></thead>
		<tbody>
		<?php foreach($creditsStats as $__tp=>$st) { $__rp = intval($st['total']) > 0 ? round(intval($st['filled']) * 100 / intval($st['total']), 1) : 0; ?>
		<tr>
			<td><?php echo htmlspecialchars($st['label']); ?></td>
			<td><?php echo intval($st['total']); ?></td>
			<td><?php echo intval($st['filled']); ?></td>
			<td><?php echo intval($st['pending']) > 0 ? '<span class="ai-count">'.intval($st['pending']).'</span>' : '0'; ?></td>
			<td><span class="ai-dash-bar"><i style="width:<?php echo $__rp; ?>%;"></i></span><?php echo $__rp; ?>%</td>
		</tr>
		<?php } ?>
		</tbody>
	</table>
	</div>
</div>
<?php } else { ?>
<form action="admin_ai.php?action=set" method="post" id="ai_form">
<div class="ai-settings-section">
	<div class="ai-settings-head">AI 接口列表</div>
	<div class="ai-field" style="display:block;border-bottom:0;">
		<div class="ai-hint" style="margin:0 0 10px;">可添加多个接口，「启用」的接口会按顺序轮换调用；某个接口请求失败时自动切换到下一个可用接口</div>
		<div class="ai-provider-list" id="aiProviderList">
			<?php foreach($ai_provider_rows as $i => $row) echo ai_render_provider_row($i, $row); ?>
		</div>
		<button type="button" class="btn ai-btn-teal" onclick="aiProviderAdd()">+ 添加接口</button>
		<script type="text/html" id="aiProwTpl"><?php echo ai_render_provider_row('__IDX__', array('enabled'=>'on','provider'=>'custom','name'=>'','url'=>'','key'=>'','model'=>'')); ?></script>
	</div>
</div>

<div class="ai-settings-section">
	<div class="ai-settings-head">AI 大模型接口设置</div>
	<div class="ai-field">
		<label>功能开关</label>
		<div class="ai-ctrl">
			<label class="ai-radio"><input type="radio" name="ai_open" value="off" <?php if($ai_open=='off') echo 'checked';?>> 关闭</label>
			<label class="ai-radio"><input type="radio" name="ai_open" value="on" <?php if($ai_open=='on') echo 'checked';?>> 开启</label>
		</div>
	</div>
	<div class="ai-field">
		<label>采样温度</label>
		<div class="ai-ctrl">
			<input name="ai_temperature" value="<?php echo htmlspecialchars($ai_temperature);?>" style="width:80px;">
			<span class="ai-hint">全局默认值，接口单独设置温度时以接口为准；0 ~ 2，越接近 0 越稳定</span>
		</div>
	</div>
	<div class="ai-field">
		<label>TMDB API</label>
		<div class="ai-ctrl">
			<input name="ai_tmdb_key" value="<?php echo htmlspecialchars($ai_tmdb_key);?>" style="width:360px;" placeholder="影片资料、角色、分集优先从 TMDB 获取，可留空">
			<span class="ai-hint">在 themoviedb.org 免费申请；头像未命中时用 360 图片搜索兜底</span>
		</div>
	</div>
</div>

<div class="ai-settings-section">
	<div class="ai-settings-head">AI 搜索辅助</div>
	<div class="ai-field">
		<label>搜索纠错</label>
		<div class="ai-ctrl">
			<label class="ai-radio"><input type="radio" name="ai_search_correct" value="off" <?php if($ai_search_correct=='off') echo 'checked';?>> 关闭</label>
			<label class="ai-radio"><input type="radio" name="ai_search_correct" value="on" <?php if($ai_search_correct=='on') echo 'checked';?>> 开启</label>
			<span class="ai-hint">前台搜索时自动纠正错别字，如“流量地球” → “流浪地球”</span>
		</div>
	</div>
	<div class="ai-field">
		<label>AI 独立搜索</label>
		<div class="ai-ctrl">
			<label class="ai-radio"><input type="radio" name="ai_search_page" value="off" <?php if($ai_search_page=='off') echo 'checked';?>> 关闭</label>
			<label class="ai-radio"><input type="radio" name="ai_search_page" value="on" <?php if($ai_search_page=='on') echo 'checked';?>> 开启</label>
			<span class="ai-hint">开启后，前台搜索框选择「AI 搜索」会进入独立 AI 搜索页；需同时开启「功能开关」。关闭任一开关时，页面提示「AI 搜索未开启」。</span>
		</div>
	</div>
</div>

<div class="ai-settings-section">
	<div class="ai-settings-head">前台提交实时合规检测</div>
	<div class="ai-field">
		<label>检测开关</label>
		<div class="ai-ctrl">
			<label class="ai-radio"><input type="radio" name="ai_input_censor" value="off" <?php if($ai_input_censor!='on') echo 'checked';?>> 关闭</label>
			<label class="ai-radio"><input type="radio" name="ai_input_censor" value="on" <?php if($ai_input_censor=='on') echo 'checked';?>> 开启</label>
			<span class="ai-hint">视频评论 / 新闻评论 / 弹幕 / 留言 / 报错内容实时 AI 检测，增加约 0.5~1 秒延迟与 token 费用，超时放行。</span>
		</div>
	</div>
</div>

<div class="ai-settings-section">
	<div class="ai-settings-head">AI 影片推荐</div>
	<div class="ai-field">
		<label>影片推荐</label>
		<div class="ai-ctrl">
			<label class="ai-radio"><input type="radio" name="ai_recommend" value="off" <?php if($ai_recommend=='off') echo 'checked';?>> 关闭</label>
			<label class="ai-radio"><input type="radio" name="ai_recommend" value="on" <?php if($ai_recommend=='on') echo 'checked';?>> 开启</label>
			<span class="ai-hint">开启后前台右下角出现 AI 推荐浮标，访客点击即可对话获取影片推荐（需同时开启「功能开关」）</span>
		</div>
	</div>
</div>

<div class="ai-settings-section">
	<div class="ai-settings-head">后台AI助手</div>
	<div class="ai-field">
		<label>AI 助手</label>
		<div class="ai-ctrl">
			<label class="ai-radio"><input type="radio" name="ai_admin_assistant" value="off" <?php if($ai_admin_assistant!='on') echo 'checked';?>> 关闭</label>
			<label class="ai-radio"><input type="radio" name="ai_admin_assistant" value="on" <?php if($ai_admin_assistant=='on') echo 'checked';?>> 开启</label>
			<span class="ai-hint">开启后后台页面右下角显示 AI 助手浮标（需同时开启「功能开关」）</span>
		</div>
	</div>
</div>

<div class="ai-settings-section">
	<div class="ai-settings-head">前台 AI 调用限额</div>
	<div class="ai-field">
		<label>每日总限额</label>
		<div class="ai-ctrl">
			<input name="ai_limit_daily" value="<?php echo intval($ai_limit_daily);?>" style="width:80px;"> <span class="ai-hint">次；0 表示不限额，按自然日统计，仅限前台 AI 调用</span>
		</div>
	</div>
	<div class="ai-field">
		<label>每分钟限额</label>
		<div class="ai-ctrl">
			<input name="ai_limit_minute" value="<?php echo intval($ai_limit_minute);?>" style="width:80px;"> <span class="ai-hint">次；0 表示不限额，按自然分钟统计，仅限前台 AI 调用</span>
		</div>
	</div>
	<div class="ai-field">
		<label>当前用量</label>
		<div class="ai-ctrl">
			今日 <b><?php echo $__usageDayShow;?></b> 次；本分钟 <b><?php echo $__usageMinuteShow;?></b> 次
			<span class="ai-hint">每次实际 AI 请求计 1 次；命中缓存不计数；管理后台调用不限额、不计数</span>
		</div>
	</div>
</div>

<div class="ai-form-actions">
	<input type="submit" value="确 认" class="btn">
	<div class="ai-note" style="margin-top:12px;">
		* 支持配置多个 OpenAI 兼容接口：勾选「启用」的接口按顺序轮换调用，某个接口失败会自动切换下一个。<br>
		* 如果保存无效，请检查 /data/admin/ai.php 文件权限是否可写。
	</div>
</div>
</form>

<!-- 批量 AI 处理视频数据 -->
<div class="ai-card">
	<div class="ai-card-head"><span class="ai-card-icon">🤖</span><span class="ai-card-title">批量 AI 处理视频数据</span></div>
	<div class="ai-card-desc">系统将自动遍历视频，调用 AI 接口补全所选填充项；成功后自动标记，下次运行跳过。如需更换填充项重新处理，请先点「重新处理所有数据」。</div>
	<div class="ai-scope-row" id="aiFillScope">
		<span class="ai-scope-label">填充项：</span>
		<label class="ai-scope-chip"><input type="checkbox" value="basic" checked><span>基本资料</span></label>
		<label class="ai-scope-chip"><input type="checkbox" value="content" checked><span>内容介绍</span></label>
		<label class="ai-scope-chip"><input type="checkbox" value="episode"><span>分集剧情</span></label>
		<label class="ai-scope-chip"><input type="checkbox" value="role"><span>角色表</span></label>
		<label class="ai-scope-chip"><input type="checkbox" value="cast"><span>演员表</span></label>
		<label class="ai-scope-chip"><input type="checkbox" value="all"><span>全选</span></label>
	</div>
	<div class="ai-actions">
		<input type="button" name="ai_batch_btn" value="🚀 执行批量 AI 处理" class="btn ai-btn ai-btn-primary" onclick="runAiBatch()">
		<input type="button" name="ai_reset_all_btn" value="🔄 重新处理所有数据" class="btn ai-btn ai-btn-danger" onclick="resetAllAiBatch(<?php echo $__ai_total;?>)">
		<span class="ai-hint">待处理 <b class="ai-count"><?php echo $__ai_count;?></b> 条</span>
	</div>
</div>

<!-- 批量 AI 审查数据合规 -->
<div class="ai-card">
	<div class="ai-card-head"><span class="ai-card-icon">🛡️</span><span class="ai-card-title">批量 AI 审查数据合规</span></div>
	<div class="ai-card-desc">系统将自动遍历留言、视频/新闻评论、视频弹幕、报错反馈等用户提交内容，调用 AI 判定是否涉及色情低俗、暴力恐怖、政治敏感、违法犯罪、辱骂攻击、广告垃圾等违规信息；检测过的内容会标记，下次运行自动跳过，仅违规内容进入下方浮窗列表。</div>
	<?php if(!$aiReady){ ?>
	<div class="ai-alert">AI 接口未开启或没有可用接口（需已启用且填好 Key），无法执行审查，请先在上方完成配置。</div>
	<?php } ?>

	<table width="100%" border="0" cellpadding="0" cellspacing="0" class="tb_style ai-table">
	<tbody>
	<tr>
	<td width="12%" height="34" class="td_border" align="center"><b>数据来源</b></td>
	<td width="18%" height="34" class="td_border" align="center"><b>检测进度</b></td>
	<td width="15%" height="34" class="td_border" align="center"><b>待检测</b></td>
	<td width="15%" height="34" class="td_border" align="center"><b>违规记录</b></td>
	<td width="40%" height="34" class="td_border" align="center"><b>操作</b></td>
	</tr>
	<?php foreach($censorStats as $src=>$st){ ?>
	<tr>
	<td height="34" class="td_border" align="center"><?php echo $st['label'];?></td>
	<td height="34" class="td_border" align="center"><span id="censorDone_<?php echo $src;?>"><?php echo intval($st['done']);?></span> / <span id="censorTotal_<?php echo $src;?>"><?php echo intval($st['total']);?></span></td>
	<td height="34" class="td_border" align="center"><span id="censorPending_<?php echo $src;?>" class="ai-count"><?php echo intval($st['pending']);?></span></td>
	<td height="34" class="td_border" align="center"><span id="censorBad_<?php echo $src;?>" class="ai-count-red"><?php echo intval($st['bad']);?></span></td>
	<td height="34" class="td_border" align="center">
	<input type="button" id="censorBtn_<?php echo $src;?>" class="btn" value="检测<?php echo $st['label'];?>" <?php if($st['pending']<=0 || !$aiReady) echo 'disabled';?> onclick="startCensorScan(['<?php echo $src;?>'], false)">
	</td>
	</tr>
	<?php } ?>
	</tbody>
	</table>

	<div class="ai-actions">
		<input type="button" id="censorScanAllBtn" value="🚀 执行批量 AI 审查" class="btn ai-btn ai-btn-primary" <?php if($censorPending<=0 || !$aiReady) echo 'disabled';?> onclick="startCensorScanAll(false)">
		<input type="button" id="censorResetAllBtn" value="🔄 重新审查所有数据" class="btn ai-btn ai-btn-danger" <?php if(!$aiReady) echo 'disabled';?> onclick="startCensorScanAll(true)">
		<input type="button" value="📋 查看违规数据" class="btn ai-btn ai-btn-teal" onclick="openCensorModal()">
		<span class="ai-hint">待检测 <b id="censorPendingTotal" class="ai-count"><?php echo $censorPending;?></b> 条；违规 <b id="censorBadTotal" class="ai-count-red"><?php echo $censorBad;?></b> 条</span>
	</div>
</div>

<!-- AI 批量填充演职人员资料 -->
<div class="ai-card">
	<div class="ai-card-head"><span class="ai-card-icon">🧑‍🎤</span><span class="ai-card-title">AI 批量填充演职人员资料</span></div>
	<div class="ai-card-desc">按姓名调用 AI 补全英文名、性别、地区、生日与 300 字左右人物简介，只覆盖 AI 返回非空字段；处理过的人员会记录标记，下次运行自动跳过，头像不处理。</div>
	<?php if(!$aiReady){ ?>
	<div class="ai-alert">AI 接口未开启或没有可用接口（需已启用且填好 Key），无法执行填充，请先在上方完成配置。</div>
	<?php } ?>

	<table width="100%" border="0" cellpadding="0" cellspacing="0" class="tb_style ai-table">
	<tbody>
	<tr>
	<td width="12%" height="34" class="td_border" align="center"><b>类型</b></td>
	<td width="16%" height="34" class="td_border" align="center"><b>总数</b></td>
	<td width="18%" height="34" class="td_border" align="center"><b>已补全</b></td>
	<td width="16%" height="34" class="td_border" align="center"><b>待补全</b></td>
	<td width="38%" height="34" class="td_border" align="center"><b>操作</b></td>
	</tr>
	<?php foreach($creditsStats as $__tp=>$st){ ?>
	<tr>
	<td height="34" class="td_border" align="center"><?php echo $st['label'];?></td>
	<td height="34" class="td_border" align="center"><span id="creditsTotal_<?php echo $__tp;?>"><?php echo intval($st['total']);?></span></td>
	<td height="34" class="td_border" align="center"><span id="creditsFilled_<?php echo $__tp;?>" class="ai-count-green"><?php echo intval($st['filled']);?></span></td>
	<td height="34" class="td_border" align="center"><span id="creditsPending_<?php echo $__tp;?>" class="ai-count"><?php echo intval($st['pending']);?></span></td>
	<td height="34" class="td_border" align="center">
	<input type="button" id="creditsBtn_<?php echo $__tp;?>" class="btn" value="填充<?php echo $st['label'];?>" <?php if($st['pending']<=0 || !$aiReady) echo 'disabled';?> onclick="startCreditsFill(<?php echo $__tp;?>)">
	</td>
	</tr>
	<?php } ?>
	</tbody>
	</table>

	<div class="ai-actions">
		<input type="button" id="creditsFillAllBtn" value="🚀 执行批量 AI 填充全部" class="btn ai-btn ai-btn-primary" <?php if($creditsPending<=0 || !$aiReady) echo 'disabled';?> onclick="startCreditsFill(0)">
		<input type="button" id="creditsResetAllBtn" value="🔄 清空数据重新填充" class="btn ai-btn ai-btn-danger" <?php if(!$aiReady) echo 'disabled';?> onclick="resetCreditsFill()">
		<span class="ai-hint">待补全 <b id="creditsPendingTotal" class="ai-count"><?php echo $creditsPending;?></b> 人 / 共 <b id="creditsTotalAll"><?php echo $creditsTotal;?></b> 人</span>
	</div>
	<div class="ai-actions">
		<input type="button" id="creditsPicBtn" value="🖼️ 批量获取头像" class="btn ai-btn ai-btn-teal" <?php if($creditsPicPending<=0 || !$aiOpenOn) echo 'disabled';?> onclick="startCreditsPic()">
		<span class="ai-hint">待补头像 <b id="creditsPicPending" class="ai-count-green"><?php echo $creditsPicPending;?></b> 人；优先 TMDB，未配置 TMDB API 或未命中时用 360 图片搜索兜底</span>
	</div>
</div>

<!-- 违规数据浮窗 -->
<div id="censorModal" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.5);z-index:99990;">
<div style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:920px;max-width:95vw;max-height:86vh;background:#fff;border-radius:8px;box-shadow:0 10px 40px rgba(0,0,0,0.35);display:flex;flex-direction:column;overflow:hidden;font-family:微软雅黑,sans-serif;font-size:13px;">
	<div class="ai-modal-head">
		<span>🛡️ AI 检测出的违规数据</span>
		<span style="cursor:pointer;font-weight:normal;font-size:20px;line-height:1;" onclick="closeCensorModal()">×</span>
	</div>
	<div class="ai-modal-toolbar">
		<span>来源筛选：</span>
		<select id="censorFilter" onchange="censorModalPage=1;loadCensorBadList()" style="height:26px;">
		<option value="">全部来源</option>
		<?php foreach($censorSources as $src=>$label){ ?>
		<option value="<?php echo $src;?>"><?php echo $label;?></option>
		<?php } ?>
		</select>
		<span>程度筛选：</span>
		<select id="censorLevelFilter" onchange="censorModalPage=1;loadCensorBadList()" style="height:26px;">
		<option value="">全部程度</option>
		<option value="3">严重</option>
		<option value="2">一般</option>
		<option value="1">轻微</option>
		</select>
		<span style="color:#888;">共 <b id="censorModalTotal" style="color:#dc2626;">0</b> 条</span>
		<span style="margin-left:auto;"></span>
		<input type="button" value="删除选中内容" class="btn" style="background:#dc2626;border-color:#b91c1c;color:#fff;" onclick="deleteCensorSelected()">
		&nbsp;
		<input type="button" value="删除全部违规" class="btn" style="background:#991b1b;border-color:#7f1d1d;color:#fff;" onclick="deleteCensorAll()">
	</div>
	<div id="censorModalBody" style="padding:0 16px 12px;overflow:auto;flex:1;min-height:120px;">
		<div style="padding:30px 0;text-align:center;color:#888;">加载中...</div>
	</div>
	<div id="censorModalPager" style="padding:10px 16px;border-top:1px solid #eef0f2;text-align:center;flex:none;"></div>
</div>
</div>

<script type="text/javascript">
/* ============ 批量 AI 悬浮进度条 ============ */
var _aiBatch = null;

// 后台 POST 请求需要携带 CSRF 令牌（config.php 全局校验）
var AI_CSRF_TOKEN = '<?php echo admin_csrf_token();?>';
function aiCsrfHeaders()
{
	return { 'X-CSRF-Token': AI_CSRF_TOKEN };
}

/* ============ 批量 AI 填充项选择 ============ */
var AI_SCOPE_LABELS = { basic:'基本资料', content:'内容介绍', episode:'分集剧情', role:'角色表', cast:'演员表' };

function aiInitFillScope()
{
	var box = document.getElementById('aiFillScope');
	if(!box) return;
	var all = box.querySelector('input[value=all]');
	var items = box.querySelectorAll('input[type=checkbox]');
	for(var i=0;i<items.length;i++){
		if(items[i] === all) continue;
		items[i].onchange = function(){
			var every = true;
			for(var j=0;j<items.length;j++){
				if(items[j] !== all && !items[j].checked){ every = false; break; }
			}
			if(all) all.checked = every;
		};
	}
	if(all){
		all.onchange = function(){
			for(var i=0;i<items.length;i++){
				if(items[i] !== all) items[i].checked = all.checked;
			}
		};
	}
}

function aiGetFillScopes()
{
	var list = [];
	var box = document.getElementById('aiFillScope');
	if(!box) return ['basic','content'];
	var els = box.querySelectorAll('input[type=checkbox]');
	for(var i=0;i<els.length;i++){
		if(els[i].checked && els[i].value !== 'all') list.push(els[i].value);
	}
	return list;
}
aiInitFillScope();

function runAiBatch()
{
	var cnt = <?php echo $__ai_count;?>;
	if(cnt === 0){
		alert('没有需要处理的视频！所有视频都已标记 v_ai=1。');
		return;
	}
	var scopes = aiGetFillScopes();
	if(scopes.length === 0){
		alert('请至少选择一个填充项！');
		return;
	}
	var scopeNames = [];
	for(var i=0;i<scopes.length;i++) scopeNames.push(AI_SCOPE_LABELS[scopes[i]] || scopes[i]);
	if(!confirm('确认开始批量 AI 处理？\n\n待处理: '+cnt+' 条\n填充项: '+scopeNames.join('、')+'\n执行顺序: id 从小到大（2 条并发）\n已处理过的会自动跳过\n\n注意: 每条调用 AI 接口，耗时较长、消耗 token 额度。')) return;

	_aiBatch = {
		list: [], idx: 0, total: 0, doneCount: 0,
		okCount: 0, errCount: 0, skipCount: 0,
		paused: false, abort: false,
		scope: scopes.join(','),
		warnList: [],
		errList: []
	};
	showAiBatchOverlay();
	fetchAiBatchList();
}

function showAiBatchOverlay()
{
	var mask = document.createElement('div');
	mask.id = 'aiBatchMask';
	mask.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.5);z-index:99998;';
	document.body.appendChild(mask);

	var panel = document.createElement('div');
	panel.id = 'aiBatchPanel';
	panel.style.cssText = 'position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);width:560px;max-width:90vw;background:#fff;border-radius:8px;box-shadow:0 10px 40px rgba(0,0,0,0.35);z-index:99999;font-family:微软雅黑,sans-serif;font-size:13px;overflow:hidden;';
	panel.innerHTML =
		'<div style="background:linear-gradient(135deg,#4f46e5,#7c3aed);color:#fff;padding:14px 20px;font-size:15px;font-weight:bold;">🤖 批量 AI 处理进度</div>'
		+'<div style="padding:20px;">'
		+'<div style="margin-bottom:14px;font-size:12px;color:#888;">加载中...</div>'
		+'<div id="aiBatchCurrent" style="background:#f9f9f9;border:1px solid #eee;padding:10px 12px;border-radius:4px;margin-bottom:14px;min-height:40px;color:#555;">准备开始...</div>'
		+'<div style="margin-bottom:6px;display:flex;justify-content:space-between;font-size:12px;color:#555;">'
		+'<span id="aiBatchProgressText">0 / 0</span>'
		+'<span id="aiBatchPercent">0%</span>'
		+'</div>'
		+'<div style="background:#eee;border-radius:10px;height:14px;overflow:hidden;margin-bottom:14px;">'
		+'<div id="aiBatchBar" style="height:100%;width:0%;background:linear-gradient(90deg,#4f46e5,#7c3aed);transition:width .2s ease;"></div>'
		+'</div>'
		+'<div style="display:flex;gap:6px;font-size:12px;margin-bottom:14px;">'
		+'<span>✅ 成功: <b id="aiBatchOk" style="color:#16a34a;">0</b></span>'
		+'<span>❌ 失败: <b id="aiBatchErr" style="color:#dc2626;">0</b></span>'
		+'<span>⏭️ 跳过: <b id="aiBatchSkip" style="color:#888;">0</b></span>'
		+'</div>'
		+'<div style="text-align:right;display:flex;gap:8px;justify-content:flex-end;">'
		+'<input type="button" id="aiBatchPauseBtn" value="⏸️ 暂停" class="btn" style="background:#f59e0b;border-color:#d97706;color:#fff;padding:6px 14px;" onclick="toggleAiBatchPause()" disabled>'
		+'<input type="button" id="aiBatchAbortBtn" value="⏹️ 中断" class="btn" style="background:#ef4444;border-color:#dc2626;color:#fff;padding:6px 14px;" onclick="abortAiBatch()" disabled>'
		+'</div>'
		+'</div>';
	document.body.appendChild(panel);
}

function updateAiBatchUI()
{
	var b = _aiBatch;
	var percent = b.total > 0 ? Math.floor(b.doneCount * 100 / b.total) : 0;
	var bar = document.getElementById('aiBatchBar');
	var pct = document.getElementById('aiBatchPercent');
	var ptxt = document.getElementById('aiBatchProgressText');
	bar.style.width = percent + '%';
	pct.innerHTML = percent + '%';
	ptxt.innerHTML = b.doneCount + ' / ' + b.total;
	document.getElementById('aiBatchOk').innerHTML = b.okCount;
	document.getElementById('aiBatchErr').innerHTML = b.errCount;
	document.getElementById('aiBatchSkip').innerHTML = b.skipCount;
}

function setAiBatchCurrent(html){ document.getElementById('aiBatchCurrent').innerHTML = html; }
function setAiBatchButtonsEnabled(enabled){
	document.getElementById('aiBatchPauseBtn').disabled = !enabled;
	document.getElementById('aiBatchAbortBtn').disabled = !enabled;
}

async function fetchAiBatchList()
{
	try{
		setAiBatchCurrent('<span style="color:#888;">📋 获取待处理视频列表...</span>');
		var resp = await fetch('admin_ai.php?action=batch_list');
		var data = await resp.json();
		if(!data.ok){
			closeAiBatchOverlay();
			alert(data.error || '获取列表失败');
			return;
		}
		_aiBatch.list = data.list;
		_aiBatch.total = data.total;
		if(_aiBatch.total === 0){
			setAiBatchCurrent('<span style="color:#16a34a;">🎉 没有需要处理的视频！</span>');
			await new Promise(function(r){ setTimeout(r, 1500); });
			closeAiBatchOverlay();
			return;
		}
		setAiBatchButtonsEnabled(true);
		updateAiBatchUI();
		await runAiBatchLoop();
	}catch(e){
		closeAiBatchOverlay();
		alert('获取列表出错: ' + e.message);
	}
}

async function runAiBatchLoop()
{
	var b = _aiBatch;
	var CONCURRENCY = 2;
	function sleep(ms){ return new Promise(function(r){ setTimeout(r, ms); }); }

	setAiBatchCurrent('<span style="color:#888;">开始处理，共 ' + b.total + ' 条（' + CONCURRENCY + ' 条并发）...</span>');

	var nextIdx = 0;
	async function worker()
	{
		while(!b.abort)
		{
			// 暂停等待
			while(b.paused && !b.abort)
			{
				setAiBatchCurrent('<span style="color:#f59e0b;">⏸️ 已暂停 - ' + b.doneCount + ' / ' + b.total + '</span>');
				await sleep(300);
			}
			if(b.abort) break;

			var idx = nextIdx++;
			if(idx >= b.total) break;
			var item = b.list[idx];

			setAiBatchCurrent('<span style="color:#4f46e5;">⚙️ AI 处理中...</span> <span style="color:#e67e22;font-weight:bold;">#'+item.v_id+'</span> <span style="color:#333;">'+item.v_name+'</span> <span style="color:#888;font-size:12px;">('+b.doneCount+'/'+b.total+'，'+CONCURRENCY+' 并发)</span>');

			try{
				var fd = new FormData();
				fd.append('v_id', item.v_id);
				fd.append('scope', b.scope || 'basic,content');
				var resp = await fetch('admin_ai.php?action=batch_process', { method:'POST', headers: aiCsrfHeaders(), body:fd });
				var r = await resp.json();
				if(r.ok){
					if(r.skipped){
						b.skipCount++;
					}else{
						b.okCount++;
					}
					if(r.warnings && r.warnings.length){
						b.warnList.push('#'+item.v_id+' '+item.v_name+'：'+r.warnings.join('；'));
					}
				}else{
					b.errCount++;
					b.errList.push('#'+item.v_id+' '+item.v_name+': '+(r.error||'未知错误'));
				}
			}catch(e){
				b.errCount++;
				b.errList.push('#'+item.v_id+' '+item.v_name+': '+e.message);
			}

			b.doneCount++;
			updateAiBatchUI();
			await sleep(300);
		}
	}

	var workers = [];
	for(var w = 0; w < CONCURRENCY; w++) workers.push(worker());
	await Promise.all(workers);
	finishAiBatch();
}

function finishAiBatch()
{
	var b = _aiBatch;
	setAiBatchButtonsEnabled(false);
	var abortMsg = b.abort ? '<span style="color:#f59e0b;font-weight:bold;">⏹️ 已中断</span><br><br>' : '';
	var html = abortMsg
		+'<div style="font-size:14px;font-weight:bold;margin-bottom:10px;">📊 处理完成</div>'
		+'✅ 成功: <b style="color:#16a34a;">'+b.okCount+'</b> 条<br>'
		+'❌ 失败: <b style="color:#dc2626;">'+b.errCount+'</b> 条<br>'
		+'⏭️ 跳过: <b>'+b.skipCount+'</b> 条';
	if(b.warnList.length > 0){
		html += '<div style="margin-top:10px;font-size:12px;color:#b45309;"><b>部分项目失败（其它已完成）:</b><br>';
		html += b.warnList.map(function(e){ return '• '+e; }).join('<br>');
		html += '</div>';
	}
	if(b.errList.length > 0){
		html += '<div style="margin-top:10px;font-size:12px;color:#dc2626;"><b>失败列表（重新运行按钮可重试）:</b><br>';
		html += b.errList.map(function(e){ return '• '+e; }).join('<br>');
		html += '</div>';
	}
	setAiBatchCurrent(html);
	var pauseBtn = document.getElementById('aiBatchPauseBtn');
	var abortBtn = document.getElementById('aiBatchAbortBtn');
	if(pauseBtn){ pauseBtn.style.display='none'; }
	if(abortBtn){
		abortBtn.value = '关闭';
		abortBtn.disabled = false;
		abortBtn.onclick = closeAiBatchOverlay;
		abortBtn.style.background='#6b7280';
		abortBtn.style.borderColor='#4b5563';
		abortBtn.style.color='#fff';
	}
}

function toggleAiBatchPause()
{
	if(!_aiBatch) return;
	_aiBatch.paused = !_aiBatch.paused;
	var btn = document.getElementById('aiBatchPauseBtn');
	if(_aiBatch.paused){ btn.value='▶️ 继续'; btn.style.background='#16a34a'; btn.style.borderColor='#15803d'; }
	else{ btn.value='⏸️ 暂停'; btn.style.background='#f59e0b'; btn.style.borderColor='#d97706'; }
}

function abortAiBatch()
{
	if(!_aiBatch) return;
	if(!confirm('确定中断？已成功处理的视频已标记，下次运行会自动跳过。')) return;
	_aiBatch.abort = true;
	_aiBatch.paused = false;
}

function closeAiBatchOverlay()
{
	var m = document.getElementById('aiBatchMask'); if(m) m.remove();
	var p = document.getElementById('aiBatchPanel'); if(p) p.remove();
	_aiBatch = null;
	// 刷新待处理数量显示
	setTimeout(function(){ location.reload(); }, 200);
}

function resetAllAiBatch(total)
{
	if(total === 0){
		alert('数据库中没有视频数据！');
		return;
	}
	var scopes = aiGetFillScopes();
	if(scopes.length === 0){
		alert('请至少选择一个填充项！');
		return;
	}
	var scopeNames = [];
	for(var i=0;i<scopes.length;i++) scopeNames.push(AI_SCOPE_LABELS[scopes[i]] || scopes[i]);
	if(!confirm('⚠️ 确认重新处理全部 '+total+' 条视频？\n\n填充项: '+scopeNames.join('、')+'\n仅所选填充项会被重新写入，约需 '+Math.ceil(total*1.5/60)+' 分钟，会消耗 AI token 额度。')) return;

	// 先调后端把所有 v_ai 重置为 0，然后静默开始批量处理
	fetch('admin_ai.php?action=batch_reset', { method:'POST', headers: aiCsrfHeaders() })
		.then(function(r){ return r.json(); })
		.then(function(data){
			if(!data.ok){ alert('重置失败: '+(data.error||'未知错误')); return; }
			runAiBatch();
		})
		.catch(function(e){ alert('重置请求出错: '+e.message); });
}
</script>

<script type="text/javascript">
/* ============ 批量 AI 审查数据合规 ============ */
var CENSOR_LABELS = {
<?php
$parts = array();
foreach($censorSources as $src=>$label){ $parts[] = "'".$src."':'".$label."'"; }
echo implode(',', $parts);
?>
};
var CENSOR_PENDING = {
<?php
$parts = array();
foreach($censorStats as $src=>$st){ $parts[] = "'".$src."':".intval($st['pending']); }
echo implode(',', $parts);
?>
};
var CENSOR_TOTAL = {
<?php
$parts = array();
foreach($censorStats as $src=>$st){ $parts[] = "'".$src."':".intval($st['total']); }
echo implode(',', $parts);
?>
};
var CENSOR_AI_READY = <?php echo $aiReady ? 'true' : 'false';?>;
var _cs = null;
var censorModalPage = 1;
var censorModalPages = 1;

var CENSOR_CSRF_TOKEN = '<?php echo admin_csrf_token();?>';
function censorCsrfHeaders()
{
	return { 'X-CSRF-Token': CENSOR_CSRF_TOKEN };
}

function escapeHtml(str)
{
	return String(str == null ? '' : str)
		.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
		.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

function setCensorText(id, val)
{
	var el = document.getElementById(id);
	if(el) el.innerHTML = val;
}

function startCensorScanAll(reset)
{
	startCensorScan(['guestbook','comment','danmaku','erradd'], reset);
}

function startCensorScan(srcs, reset)
{
	var total = 0;
	for(var i=0;i<srcs.length;i++)
	{
		total += reset ? (CENSOR_TOTAL[srcs[i]] || 0) : (CENSOR_PENDING[srcs[i]] || 0);
	}
	if(total === 0){
		alert('没有需要检测的数据！');
		return;
	}
	if(reset){
		if(!confirm('⚠️ 确认重新审查全部数据？\n\n所有已检测标记会被清空，约需处理 '+total+' 条内容，会消耗大量 AI token 额度。')) return;
	}else{
		if(!confirm('确认开始 AI 内容合规审查？\n\n待检测: '+total+' 条\n每 10 条合并为一次 AI 请求，速度更快、token 更省。')) return;
	}

	_cs = { srcs:srcs, si:0, total:total, done:0, ok:0, bad:0, err:0, skip:0, abort:false, reset:reset };
	showCensorOverlay();
	censorLoop();
}

function showCensorOverlay()
{
	var mask = document.createElement('div');
	mask.id = 'censorMask';
	mask.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.5);z-index:99998;';
	document.body.appendChild(mask);

	var panel = document.createElement('div');
	panel.id = 'censorPanel';
	panel.style.cssText = 'position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);width:600px;max-width:90vw;background:#fff;border-radius:8px;box-shadow:0 10px 40px rgba(0,0,0,0.35);z-index:99999;font-family:微软雅黑,sans-serif;font-size:13px;overflow:hidden;';
	panel.innerHTML =
		'<div style="background:linear-gradient(135deg,#0f766e,#0ea5e9);color:#fff;padding:14px 20px;font-size:15px;font-weight:bold;">🛡️ AI 内容合规审查进度</div>'
		+'<div style="padding:20px;">'
		+'<div id="censorCurrent" style="background:#f9f9f9;border:1px solid #eee;padding:10px 12px;border-radius:4px;margin-bottom:14px;min-height:40px;color:#555;word-break:break-all;">准备开始...</div>'
		+'<div style="margin-bottom:6px;display:flex;justify-content:space-between;font-size:12px;color:#555;">'
		+'<span id="censorProgressText">0 / 0</span>'
		+'<span id="censorPercent">0%</span>'
		+'</div>'
		+'<div style="background:#eee;border-radius:10px;height:14px;overflow:hidden;margin-bottom:14px;">'
		+'<div id="censorBar" style="height:100%;width:0%;background:linear-gradient(90deg,#0f766e,#0ea5e9);transition:width .2s ease;"></div>'
		+'</div>'
		+'<div style="display:flex;gap:10px;font-size:12px;margin-bottom:14px;">'
		+'<span>✅ 已检测: <b id="censorOk" style="color:#16a34a;">0</b></span>'
		+'<span>🚫 违规: <b id="censorBad" style="color:#dc2626;">0</b></span>'
		+'<span>❌ 失败: <b id="censorErr" style="color:#888;">0</b></span>'
		+'</div>'
		+'<div style="text-align:right;">'
		+'<input type="button" id="censorAbortBtn" value="⏹️ 中断" class="btn" style="background:#ef4444;border-color:#dc2626;color:#fff;padding:6px 14px;" onclick="abortCensorScan()">'
		+'</div>'
		+'</div>';
	document.body.appendChild(panel);
}

function updateCensorUI()
{
	var b = _cs;
	var percent = b.total > 0 ? Math.min(100, Math.floor(b.done * 100 / b.total)) : 0;
	document.getElementById('censorBar').style.width = percent + '%';
	document.getElementById('censorPercent').innerHTML = percent + '%';
	document.getElementById('censorProgressText').innerHTML = b.done + ' / ' + b.total;
	document.getElementById('censorOk').innerHTML = b.ok;
	document.getElementById('censorBad').innerHTML = b.bad;
	document.getElementById('censorErr').innerHTML = b.err;
}

function setCensorCurrent(html){ document.getElementById('censorCurrent').innerHTML = html; }

function abortCensorScan()
{
	if(!_cs) return;
	if(!confirm('确定中断？已检测的内容已标记，下次运行会自动跳过。')) return;
	_cs.abort = true;
}

async function censorLoop()
{
	var b = _cs;
	for(b.si = 0; b.si < b.srcs.length; b.si++)
	{
		if(b.abort) break;
		var src = b.srcs[b.si];

		if(b.reset)
		{
			setCensorCurrent('<span style="color:#888;">🔄 正在重置「'+CENSOR_LABELS[src]+'」检测标记...</span>');
			try{
				var fd0 = new FormData();
				fd0.append('src', src);
				await fetch('admin_ai.php?action=censor_reset', { method:'POST', headers: censorCsrfHeaders(), body:fd0 });
			}catch(e){}
		}

		while(!b.abort)
		{
			var data = null;
			try{
				setCensorCurrent('<span style="color:#888;">📋 获取「'+CENSOR_LABELS[src]+'」待检测列表...</span>');
				var resp = await fetch('admin_ai.php?action=censor_scan_list&src=' + encodeURIComponent(src));
				data = await resp.json();
			}catch(e){
				setCensorCurrent('<span style="color:#dc2626;">获取列表出错: '+e.message+'</span>');
				await new Promise(function(r){ setTimeout(r, 1200); });
				break;
			}
			if(!data || !data.ok || !data.list || data.list.length === 0) break;

			var batchProgress = 0;
			var CHUNK = 10;
			for(var i = 0; i < data.list.length; i += CHUNK)
			{
				if(b.abort) break;
				var chunk = data.list.slice(i, i + CHUNK);
				var lastItem = chunk[chunk.length - 1];

				setCensorCurrent('<span style="color:#0f766e;">⚙️ AI 批量审查中...</span> <span style="color:#888;">['+CENSOR_LABELS[src]+' '+chunk.length+' 条/批]</span> <span style="color:#333;"># '+chunk[0].rid+' ~ #'+(lastItem?lastItem.rid:'')+'</span>');

				try{
					var fd = new FormData();
					fd.append('src', src);
					fd.append('rids', JSON.stringify(chunk.map(function(x){ return x.rid; })));
					var r = await fetch('admin_ai.php?action=censor_scan_batch', { method:'POST', headers: censorCsrfHeaders(), body:fd });
					var res = await r.json();

					if(res && res.ok){
						var doneMap = {};
						var resList = res.list || [];
						for(var k = 0; k < resList.length; k++) doneMap[resList[k].rid] = resList[k];

						for(var k = 0; k < chunk.length; k++)
						{
							var rid = chunk[k].rid;
							if(res.skipped && res.skipped.indexOf(rid) >= 0){
								b.skip++;
								batchProgress++;
							}else if(doneMap[rid]){
								b.ok++;
								batchProgress++;
								if(doneMap[rid].bad){
									b.bad++;
									setCensorCurrent('<span style="color:#dc2626;">🚫 违规 ['+CENSOR_LABELS[src]+' #'+rid+'] '+escapeHtml(doneMap[rid].category||'')+'</span>');
								}
							}else{
								b.err++;
							}
							b.done++;
						}
					}else{
						b.err += chunk.length;
						b.done += chunk.length;
						setCensorCurrent('<span style="color:#dc2626;">❌ 本批失败: '+escapeHtml((res&&res.error)||'未知错误')+'</span>');
					}
				}catch(e){
					b.err += chunk.length;
					b.done += chunk.length;
					setCensorCurrent('<span style="color:#dc2626;">❌ 本批网络错误: '+escapeHtml(e.message)+'</span>');
				}

				updateCensorUI();
				await new Promise(function(r){ setTimeout(r, 100); });
			}

			// 整批全部失败（如接口异常/额度不足）时停止，避免无限重试
			if(batchProgress === 0 && !b.abort)
			{
				setCensorCurrent('<span style="color:#dc2626;">❌ 本批全部失败，已停止。请检查 AI 配置后重试。</span>');
				await new Promise(function(r){ setTimeout(r, 1500); });
				break;
			}
		}
	}
	finishCensorScan();
}

function finishCensorScan()
{
	var b = _cs;
	var abortMsg = b.abort ? '<span style="color:#f59e0b;font-weight:bold;">⏹️ 已中断</span><br><br>' : '';
	setCensorCurrent(abortMsg
		+'<div style="font-size:14px;font-weight:bold;margin-bottom:10px;">📊 审查完成</div>'
		+'✅ 已检测: <b style="color:#16a34a;">'+b.ok+'</b> 条<br>'
		+'🚫 违规: <b style="color:#dc2626;">'+b.bad+'</b> 条<br>'
		+'❌ 失败: <b>'+b.err+'</b> 条');
	var btn = document.getElementById('censorAbortBtn');
	if(btn){
		btn.value = '关闭';
		btn.onclick = closeCensorOverlay;
		btn.style.background = '#6b7280';
		btn.style.borderColor = '#4b5563';
		btn.style.color = '#fff';
	}
	refreshCensorStats();
}

function closeCensorOverlay()
{
	var m = document.getElementById('censorMask'); if(m) m.remove();
	var p = document.getElementById('censorPanel'); if(p) p.remove();
	_cs = null;
	refreshCensorStats();
	if(document.getElementById('censorModal').style.display !== 'none') loadCensorBadList();
}

/* ============ 审查统计刷新 ============ */
function refreshCensorStats()
{
	fetch('admin_ai.php?action=censor_stats')
		.then(function(r){ return r.json(); })
		.then(function(d){
			if(!d || !d.ok) return;
			CENSOR_AI_READY = !!d.aiReady;
			var pendingAll = 0, badAll = 0;
			for(var src in d.src)
			{
				var st = d.src[src];
				setCensorText('censorDone_'+src, st.done);
				setCensorText('censorTotal_'+src, st.total);
				setCensorText('censorPending_'+src, st.pending);
				setCensorText('censorBad_'+src, st.bad);
				CENSOR_PENDING[src] = st.pending;
				CENSOR_TOTAL[src] = st.total;
				var btn = document.getElementById('censorBtn_'+src);
				if(btn) btn.disabled = !(st.pending > 0 && CENSOR_AI_READY);
				pendingAll += st.pending;
				badAll += st.bad;
			}
			setCensorText('censorPendingTotal', pendingAll);
			setCensorText('censorBadTotal', badAll);
			var b1 = document.getElementById('censorScanAllBtn');
			if(b1) b1.disabled = !(pendingAll > 0 && CENSOR_AI_READY);
			var b2 = document.getElementById('censorResetAllBtn');
			if(b2) b2.disabled = !CENSOR_AI_READY;
		})
		.catch(function(){});
}

/* ============ 违规数据浮窗 ============ */
var CENSOR_LEVEL_TEXT = {1:'轻微',2:'一般',3:'严重'};
var CENSOR_LEVEL_COLOR = {1:'#16a34a',2:'#e67e22',3:'#dc2626'};

function openCensorModal()
{
	document.getElementById('censorModal').style.display = 'block';
	censorModalPage = 1;
	loadCensorBadList();
}

function closeCensorModal()
{
	document.getElementById('censorModal').style.display = 'none';
}

async function loadCensorBadList()
{
	var fsrc = document.getElementById('censorFilter').value;
	var flevel = document.getElementById('censorLevelFilter').value;
	var body = document.getElementById('censorModalBody');
	body.innerHTML = '<div style="padding:30px 0;text-align:center;color:#888;">加载中...</div>';
	try{
		var resp = await fetch('admin_ai.php?action=censor_bad_list&page=' + censorModalPage + '&fsrc=' + encodeURIComponent(fsrc) + '&flevel=' + encodeURIComponent(flevel));
		var data = await resp.json();
		if(!data.ok){
			body.innerHTML = '<div style="padding:30px 0;text-align:center;color:#dc2626;">'+escapeHtml(data.error||'加载失败')+'</div>';
			return;
		}
		censorModalPage = data.page;
		document.getElementById('censorModalTotal').innerHTML = data.total;
		renderCensorBadRows(data.list);
		renderCensorPager(data.page, data.pages, data.total);
	}catch(e){
		body.innerHTML = '<div style="padding:30px 0;text-align:center;color:#dc2626;">加载出错: '+escapeHtml(e.message)+'</div>';
	}
}

function renderCensorBadRows(list)
{
	var body = document.getElementById('censorModalBody');
	if(!list || list.length === 0){
		body.innerHTML = '<div style="padding:30px 0;text-align:center;color:#888;">暂无违规数据。</div>';
		return;
	}
	var html = '<table width="100%" border="0" cellpadding="0" cellspacing="0" class="tb_style ai-table" style="margin-top:8px;"><tbody>'
		+'<tr class="thead">'
		+'<td width="7%" align="center" style="white-space:nowrap;"><label style="cursor:pointer;white-space:nowrap;"><input type="checkbox" id="censorPickAll" onclick="toggleCensorPickAll(this)" style="vertical-align:middle;"> <b>全选</b></label></td>'
		+'<td width="10%" align="center" style="white-space:nowrap;"><b>来源</b></td>'
		+'<td width="15%" align="center" style="white-space:nowrap;"><b>关联内容</b></td>'
		+'<td width="35%" align="center" style="white-space:nowrap;"><b>违规内容</b></td>'
		+'<td width="11%" align="center" style="white-space:nowrap;"><b>违规类别</b></td>'
		+'<td width="11%" align="center" style="white-space:nowrap;"><b>严重程度</b></td>'
		+'<td width="11%" align="center" style="white-space:nowrap;"><b>操作</b></td>'
		+'</tr>';
	for(var i=0;i<list.length;i++)
	{
		var r = list[i];
		var lv = (r.level >= 1 && r.level <= 3) ? r.level : 1;
		html += '<tr>'
			+'<td height="30" class="td_border" align="center"><input type="checkbox" name="censorPick" value="'+r.id+'"></td>'
			+'<td height="30" class="td_border" align="center" style="white-space:nowrap;">'+escapeHtml(r.stype||'')+'</td>'
			+'<td height="30" class="td_border" align="left">'+(r.title ? escapeHtml(r.title) : '<span style="color:#999;">-</span>')
				+(r.v_id > 0 ? '<br><span style="color:#999;font-size:12px;">ID: '+r.v_id+'</span>' : '')+'</td>'
			+'<td height="30" class="td_border" align="left">'+escapeHtml(String(r.content||'').replace(/^测试[^：:]{0,10}[：:]\s*/, ''))+'</td>'
			+'<td height="30" class="td_border" align="center"><span style="color:#dc2626;">'+escapeHtml(r.category||'')+'</span></td>'
			+'<td height="30" class="td_border" align="center"><span style="color:'+CENSOR_LEVEL_COLOR[lv]+';font-weight:bold;">'+CENSOR_LEVEL_TEXT[lv]+'</span></td>'
			+'<td height="30" class="td_border" align="center"><a href="javascript:;" onclick="deleteCensorOne('+r.id+')" style="color:#dc2626;">删除</a></td>'
			+'</tr>';
	}
	html += '</tbody></table>';
	body.innerHTML = html;
}

function renderCensorPager(page, pages, total)
{
	var box = document.getElementById('censorModalPager');
	if(pages <= 0){ box.innerHTML = ''; return; }
	censorModalPages = pages;

	function link(p, text){
		return '<a href="javascript:;" onclick="censorGoPage('+p+')">'+text+'</a>';
	}

	var pgLen = Math.min(3, pages);
	var pgBefore = Math.ceil(pgLen / 2) - 1;
	var pgBegin, pgEnd;
	if(page - pgBefore < 1){ pgBegin = 1; pgEnd = pgLen; }
	else if(page - pgBefore + pgLen > pages){ pgBegin = pages - pgLen + 1; pgEnd = pages; }
	else { pgBegin = page - pgBefore; pgEnd = page - pgBefore + pgLen - 1; }

	var html = '<div class="cuspages"><div class="pages">页'+page+'/'+pages+' 数'+20+'/'+total+' ';
	html += link(1, '首页') + ' ' + link(page > 1 ? page-1 : 1, '上一页') + ' ';
	for(var p = pgBegin; p <= pgEnd; p++)
	{
		if(p === page) html += '<span><font color="red">'+p+'</font></span>';
		else html += link(p, p);
	}
	html += ' ' + link(page < pages ? page+1 : pages, '下一页') + ' ' + link(pages, '尾页');
	html += '&nbsp;&nbsp;跳转 <input type="text" id="censorSkipPage" value="" onkeyup="this.value=this.value.replace(/[^\\d]+/,\'\')" style="width:40px"/>';
	html += '&nbsp;&nbsp;<input type="button" value="确 定" class="btn" onclick="censorJumpPage()"/>';
	html += '</div></div>';
	box.innerHTML = html;
}

function censorGoPage(p)
{
	if(p < 1 || p > censorModalPages || p === censorModalPage) return;
	censorModalPage = p;
	loadCensorBadList();
}

function censorJumpPage()
{
	var el = document.getElementById('censorSkipPage');
	var p = parseInt(el ? el.value : '', 10) || 1;
	censorGoPage(p);
}

function toggleCensorPickAll(el)
{
	var boxes = document.querySelectorAll('#censorModalBody input[name="censorPick"]');
	for(var i=0;i<boxes.length;i++) boxes[i].checked = !!el.checked;
}

function deleteCensorAll()
{
	var fsrc = document.getElementById('censorFilter').value;
	var flevel = document.getElementById('censorLevelFilter').value;
	var total = parseInt(document.getElementById('censorModalTotal').innerHTML, 10) || 0;
	if(total <= 0){ alert('没有可删除的违规数据'); return; }
	var label = (fsrc ? '「'+(CENSOR_LABELS[fsrc]||fsrc)+'」' : '全部来源')
		+ (flevel ? '「'+CENSOR_LEVEL_TEXT[flevel]+'」' : '全部程度');
	if(!confirm('⚠️ 确认删除'+label+'共 '+total+' 条违规内容？\n\n原始留言/评论/弹幕/报错数据也会一并删除，且不可恢复。')) return;

	var fd = new FormData();
	fd.append('fsrc', fsrc);
	fd.append('flevel', flevel);
	fetch('admin_ai.php?action=censor_delete_all', { method:'POST', headers: censorCsrfHeaders(), body: fd })
		.then(function(r){ return r.json(); })
		.then(function(res){
			if(!res.ok){ alert(res.error || '删除失败'); return; }
			refreshCensorStats();
			censorModalPage = 1;
			loadCensorBadList();
			alert('已删除 ' + res.deleted + ' 条违规内容');
		})
		.catch(function(e){ alert('删除请求出错: ' + e.message); });
}

function deleteCensorOne(id)
{
	doCensorDelete([id], '确定删除该条内容？删除后原始数据也会一并移除，且不可恢复。');
}

function deleteCensorSelected()
{
	var boxes = document.querySelectorAll('#censorModalBody input[name="censorPick"]:checked');
	var ids = [];
	for(var i=0;i<boxes.length;i++) ids.push(parseInt(boxes[i].value, 10));
	if(ids.length === 0){ alert('请先勾选需要删除的违规内容'); return; }
	doCensorDelete(ids, '确定删除选中的 '+ids.length+' 条内容？删除后原始数据也会一并移除，且不可恢复。');
}

async function doCensorDelete(ids, msg)
{
	if(!confirm(msg)) return;
	var fd = new FormData();
	fd.append('ajax', '1');
	for(var i=0;i<ids.length;i++) fd.append('cid[]', ids[i]);
	try{
		var resp = await fetch('admin_ai.php?action=censor_delete', { method:'POST', headers: censorCsrfHeaders(), body: fd });
		var res = await resp.json();
		if(!res.ok){ alert(res.error || '删除失败'); return; }
		refreshCensorStats();
		loadCensorBadList();
	}catch(e){
		alert('删除请求出错: ' + e.message);
	}
}
</script>

<script type="text/javascript">
/* ============ AI 批量填充演职人员资料 ============ */
var _cf = null;

function creditsSetText(id, val)
{
	var el = document.getElementById(id);
	if(el) el.innerHTML = val;
}

function creditsPendingCount(type)
{
	if(type === 0) return parseInt(document.getElementById('creditsPendingTotal').innerHTML, 10) || 0;
	var el = document.getElementById('creditsPending_' + type);
	return el ? (parseInt(el.innerHTML, 10) || 0) : 0;
}

function startCreditsFill(type)
{
	var total = creditsPendingCount(type);
	if(total <= 0){ alert('没有需要补全的演职人员！'); return; }
	var scope = (type === 0) ? '演员 + 导演' : (type === 2 ? '导演' : '演员');
	if(!confirm('确认开始 AI 批量填充演职人员资料？\n\n范围：' + scope + '\n待补全：' + total + ' 人\n每 5 人合并为一次 AI 请求，2 路并发\n处理过的人员会记录标记，下次自动跳过\n\n注意：会消耗 AI token 额度。')) return;

	_cf = { types: (type === 0 ? [1, 2] : [type]), ti: 0, total: total, done: 0, ok: 0, limited: 0, err: 0, abort: false };
	showCreditsOverlay();
	creditsLoop();
}

function showCreditsOverlay()
{
	var mask = document.createElement('div');
	mask.id = 'creditsMask';
	mask.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.5);z-index:99998;';
	document.body.appendChild(mask);

	var panel = document.createElement('div');
	panel.id = 'creditsPanel';
	panel.style.cssText = 'position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);width:600px;max-width:90vw;background:#fff;border-radius:8px;box-shadow:0 10px 40px rgba(0,0,0,0.35);z-index:99999;font-family:微软雅黑,sans-serif;font-size:13px;overflow:hidden;';
	panel.innerHTML =
		'<div style="background:linear-gradient(135deg,#4338ca,#7c3aed);color:#fff;padding:14px 20px;font-size:15px;font-weight:bold;">🧑‍🎤 AI 演职人员资料填充进度</div>'
		+'<div style="padding:20px;">'
		+'<div id="creditsCurrent" style="background:#f9f9f9;border:1px solid #eee;padding:10px 12px;border-radius:4px;margin-bottom:14px;min-height:40px;color:#555;word-break:break-all;">准备开始...</div>'
		+'<div style="margin-bottom:6px;display:flex;justify-content:space-between;font-size:12px;color:#555;">'
		+'<span id="creditsProgressText">0 / 0</span>'
		+'<span id="creditsPercent">0%</span>'
		+'</div>'
		+'<div style="background:#eee;border-radius:10px;height:14px;overflow:hidden;margin-bottom:14px;">'
		+'<div id="creditsBar" style="height:100%;width:0%;background:linear-gradient(90deg,#4338ca,#7c3aed);transition:width .2s ease;"></div>'
		+'</div>'
		+'<div style="display:flex;gap:12px;font-size:12px;margin-bottom:14px;">'
		+'<span>✅ 已填充: <b id="creditsOk" style="color:#16a34a;">0</b></span>'
		+'<span>➖ 资料有限: <b id="creditsLimited" style="color:#e67e22;">0</b></span>'
		+'<span>❌ 失败: <b id="creditsErr" style="color:#888;">0</b></span>'
		+'</div>'
		+'<div style="text-align:right;">'
		+'<input type="button" id="creditsAbortBtn" value="⏹️ 中断" class="btn" style="background:#ef4444;border-color:#dc2626;color:#fff;padding:6px 14px;" onclick="abortCreditsFill()">'
		+'</div>'
		+'</div>';
	document.body.appendChild(panel);
}

function updateCreditsUI()
{
	var b = _cf;
	var percent = b.total > 0 ? Math.min(100, Math.floor(b.done * 100 / b.total)) : 0;
	document.getElementById('creditsBar').style.width = percent + '%';
	document.getElementById('creditsPercent').innerHTML = percent + '%';
	document.getElementById('creditsProgressText').innerHTML = b.done + ' / ' + b.total;
	document.getElementById('creditsOk').innerHTML = b.ok;
	document.getElementById('creditsLimited').innerHTML = b.limited;
	document.getElementById('creditsErr').innerHTML = b.err;
}

function setCreditsCurrent(html){ document.getElementById('creditsCurrent').innerHTML = html; }

function abortCreditsFill()
{
	if(!_cf) return;
	if(!confirm('确定中断？已处理的人员已记录，下次运行会自动跳过。')) return;
	_cf.abort = true;
}

async function creditsLoop()
{
	var b = _cf;
	var CHUNK = 5, CONC = 2;
	function sleep(ms){ return new Promise(function(r){ setTimeout(r, ms); }); }

	for(b.ti = 0; b.ti < b.types.length; b.ti++)
	{
		if(b.abort) break;
		var type = b.types[b.ti];
		var label = (type === 2) ? '导演' : '演员';

		while(!b.abort)
		{
			var list = null;
			try{
				setCreditsCurrent('<span style="color:#888;">📋 获取「' + label + '」待补全列表...</span>');
				var resp = await fetch('admin_ai.php?action=credits_ai_list&type=' + type);
				var data = await resp.json();
				if(!data || !data.ok){
					setCreditsCurrent('<span style="color:#dc2626;">获取列表失败：' + escapeHtml((data && data.error) || '未知错误') + '</span>');
					await sleep(1200);
					break;
				}
				list = data.list || [];
			}catch(e){
				setCreditsCurrent('<span style="color:#dc2626;">获取列表出错：' + escapeHtml(e.message) + '</span>');
				await sleep(1200);
				break;
			}
			if(list.length === 0) break;

			var nextIdx = 0, progressed = 0;

			async function worker()
			{
				while(!b.abort)
				{
					var start = nextIdx;
					nextIdx += CHUNK;
					if(start >= list.length) break;
					var chunk = list.slice(start, start + CHUNK);

					setCreditsCurrent('<span style="color:#4338ca;">⚙️ AI 补全中...</span> <span style="color:#888;">[' + label + ' ' + chunk.length + ' 人/批]</span> <span style="color:#333;">' + escapeHtml(chunk[0].name) + ' 等</span>');

					try{
						var fd = new FormData();
						fd.append('type', type);
						fd.append('ids', JSON.stringify(chunk.map(function(x){ return x.id; })));
						var r = await fetch('admin_ai.php?action=credits_ai_batch', { method:'POST', headers: aiCsrfHeaders(), body: fd });
						var res = await r.json();

						if(res && res.ok){
							var map = {};
							var rl = res.list || [];
							for(var k = 0; k < rl.length; k++) map[rl[k].cid] = rl[k];
							for(var k = 0; k < chunk.length; k++)
							{
								var cid = chunk[k].id;
								if(map[cid]){
									if(map[cid].filled) b.ok++;
									else b.limited++;
									progressed++;
								}else{
									b.err++;
								}
								b.done++;
							}
						}else{
							b.err += chunk.length;
							b.done += chunk.length;
							setCreditsCurrent('<span style="color:#dc2626;">❌ 本批失败：' + escapeHtml((res && res.error) || '未知错误') + '</span>');
						}
					}catch(e){
						b.err += chunk.length;
						b.done += chunk.length;
						setCreditsCurrent('<span style="color:#dc2626;">❌ 本批网络错误：' + escapeHtml(e.message) + '</span>');
					}

					updateCreditsUI();
					await sleep(100);
				}
			}

			await Promise.all([worker(), worker()]);

			if(progressed === 0 && !b.abort)
			{
				setCreditsCurrent('<span style="color:#dc2626;">❌ 本批全部失败，已停止。请检查 AI 配置后重试。</span>');
				await sleep(1500);
				b.abort = true;
			}
		}
	}
	finishCreditsFill();
}

function finishCreditsFill()
{
	var b = _cf;
	var abortMsg = b.abort ? '<span style="color:#f59e0b;font-weight:bold;">⏹️ 已中断</span><br><br>' : '';
	setCreditsCurrent(abortMsg
		+'<div style="font-size:14px;font-weight:bold;margin-bottom:10px;">📊 填充完成</div>'
		+'✅ 已填充: <b style="color:#16a34a;">'+b.ok+'</b> 人<br>'
		+'➖ 资料有限: <b style="color:#e67e22;">'+b.limited+'</b> 人<br>'
		+'❌ 失败: <b>'+b.err+'</b> 人');
	var btn = document.getElementById('creditsAbortBtn');
	if(btn){
		btn.value = '关闭';
		btn.onclick = closeCreditsOverlay;
		btn.style.background = '#6b7280';
		btn.style.borderColor = '#4b5563';
		btn.style.color = '#fff';
	}
	refreshCreditsStats();
}

function closeCreditsOverlay()
{
	var m = document.getElementById('creditsMask'); if(m) m.remove();
	var p = document.getElementById('creditsPanel'); if(p) p.remove();
	_cf = null;
	refreshCreditsStats();
}

function refreshCreditsStats()
{
	fetch('admin_ai.php?action=credits_ai_stats')
		.then(function(r){ return r.json(); })
		.then(function(d){
			if(!d || !d.ok) return;
			var pendingAll = 0, totalAll = 0;
			for(var tp in d.data)
			{
				var st = d.data[tp];
				creditsSetText('creditsTotal_' + tp, st.total);
				creditsSetText('creditsFilled_' + tp, st.filled);
				creditsSetText('creditsPending_' + tp, st.pending);
				var btn = document.getElementById('creditsBtn_' + tp);
				if(btn) btn.disabled = !(st.pending > 0 && d.aiReady);
				pendingAll += st.pending;
				totalAll += st.total;
			}
			creditsSetText('creditsPendingTotal', pendingAll);
			creditsSetText('creditsTotalAll', totalAll);
			creditsSetText('creditsPicPending', d.picPending || 0);
			var pb = document.getElementById('creditsPicBtn');
			if(pb) pb.disabled = !((parseInt(d.picPending, 10) || 0) > 0 && d.aiOpen);
			var b1 = document.getElementById('creditsFillAllBtn');
			if(b1) b1.disabled = !(pendingAll > 0 && d.aiReady);
			var b2 = document.getElementById('creditsResetAllBtn');
			if(b2) b2.disabled = !d.aiReady;
		})
		.catch(function(){});
}

function resetCreditsFill()
{
	if(!confirm('⚠️ 确认清空所有演职人员的 AI 填充标记？\n\n清空后下次运行会重新尝试所有人员，会重复消耗 token。')) return;
	fetch('admin_ai.php?action=credits_ai_reset', { method:'POST', headers: aiCsrfHeaders() })
		.then(function(r){ return r.json(); })
		.then(function(d){
			if(!d.ok){ alert('重置失败：' + (d.error || '未知错误')); return; }
			alert('已清空 ' + d.total + ' 条填充标记');
			refreshCreditsStats();
		})
		.catch(function(e){ alert('重置请求出错：' + e.message); });
}

/* ============ 演职人员头像批量获取 ============ */
var _cp = null;

function showCreditsPicOverlay()
{
	var mask = document.createElement('div');
	mask.id = 'cpMask';
	mask.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.5);z-index:99998;';
	document.body.appendChild(mask);

	var panel = document.createElement('div');
	panel.id = 'cpPanel';
	panel.style.cssText = 'position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);width:600px;max-width:90vw;background:#fff;border-radius:8px;box-shadow:0 10px 40px rgba(0,0,0,0.35);z-index:99999;font-family:微软雅黑,sans-serif;font-size:13px;overflow:hidden;';
	panel.innerHTML =
		'<div style="background:linear-gradient(135deg,#0f766e,#0ea5e9);color:#fff;padding:14px 20px;font-size:15px;font-weight:bold;">🖼️ 演职人员头像获取进度</div>'
		+'<div style="padding:20px;">'
		+'<div id="cpCurrent" style="background:#f9f9f9;border:1px solid #eee;padding:10px 12px;border-radius:4px;margin-bottom:14px;min-height:40px;color:#555;word-break:break-all;">准备开始...</div>'
		+'<div style="margin-bottom:6px;display:flex;justify-content:space-between;font-size:12px;color:#555;">'
		+'<span id="cpText">0 / 0</span><span id="cpPercent">0%</span>'
		+'</div>'
		+'<div style="background:#eee;border-radius:10px;height:14px;overflow:hidden;margin-bottom:14px;">'
		+'<div id="cpBar" style="height:100%;width:0%;background:linear-gradient(90deg,#0f766e,#0ea5e9);transition:width .2s ease;"></div>'
		+'</div>'
		+'<div style="display:flex;gap:12px;font-size:12px;margin-bottom:14px;">'
		+'<span>✅ 成功: <b id="cpOk" style="color:#16a34a;">0</b></span>'
		+'<span>❌ 未获取: <b id="cpErr" style="color:#888;">0</b></span>'
		+'</div>'
		+'<div style="text-align:right;">'
		+'<input type="button" id="cpAbortBtn" value="⏹️ 中断" class="btn" style="background:#ef4444;border-color:#dc2626;color:#fff;padding:6px 14px;" onclick="abortCreditsPic()">'
		+'</div>'
		+'</div>';
	document.body.appendChild(panel);
}

function updateCreditsPicUI()
{
	var b = _cp;
	var percent = b.total > 0 ? Math.min(100, Math.floor(b.done * 100 / b.total)) : 0;
	document.getElementById('cpBar').style.width = percent + '%';
	document.getElementById('cpPercent').innerHTML = percent + '%';
	document.getElementById('cpText').innerHTML = b.done + ' / ' + b.total;
	document.getElementById('cpOk').innerHTML = b.ok;
	document.getElementById('cpErr').innerHTML = b.err;
}

function setCreditsPicCurrent(html){ document.getElementById('cpCurrent').innerHTML = html; }

function abortCreditsPic()
{
	if(!_cp) return;
	if(!confirm('确定中断？已尝试的人员已记录，下次运行会自动跳过。')) return;
	_cp.abort = true;
}

function startCreditsPic()
{
	var total = parseInt(document.getElementById('creditsPicPending').innerHTML, 10) || 0;
	if(total <= 0){ alert('没有需要获取头像的演职人员！'); return; }
	if(!confirm('确认开始批量获取演职人员头像？\n\n待获取：' + total + ' 人\n优先 TMDB，未命中时用 360 图片搜索兜底\n每 5 人一次请求，2 路并发\n\n注意：图片会下载到本地 uploads/credits/。')) return;

	_cp = { total: total, done: 0, ok: 0, err: 0, abort: false };
	showCreditsPicOverlay();
	creditsPicLoop();
}

async function creditsPicLoop()
{
	var b = _cp;
	var CHUNK = 5, CONC = 2;
	function sleep(ms){ return new Promise(function(r){ setTimeout(r, ms); }); }

	while(!b.abort)
	{
		var list = null;
		try{
			setCreditsPicCurrent('<span style="color:#888;">📋 获取待抓取头像列表...</span>');
			var resp = await fetch('admin_ai.php?action=credits_ai_pic_list');
			var data = await resp.json();
			if(!data || !data.ok){
				setCreditsPicCurrent('<span style="color:#dc2626;">获取列表失败：' + escapeHtml((data && data.error) || '未知错误') + '</span>');
				await sleep(1200);
				break;
			}
			list = data.list || [];
		}catch(e){
			setCreditsPicCurrent('<span style="color:#dc2626;">获取列表出错：' + escapeHtml(e.message) + '</span>');
			await sleep(1200);
			break;
		}
		if(list.length === 0) break;

		var nextIdx = 0, progressed = 0;

		async function worker()
		{
			while(!b.abort)
			{
				var start = nextIdx;
				nextIdx += CHUNK;
				if(start >= list.length) break;
				var chunk = list.slice(start, start + CHUNK);

				setCreditsPicCurrent('<span style="color:#0f766e;">🖼️ 搜索并下载头像...</span> <span style="color:#333;">' + escapeHtml(chunk[0].name) + ' 等 ' + chunk.length + ' 人</span>');

				try{
					var fd = new FormData();
					fd.append('ids', JSON.stringify(chunk.map(function(x){ return x.id; })));
					var r = await fetch('admin_ai.php?action=credits_ai_pic_batch', { method:'POST', headers: aiCsrfHeaders(), body: fd });
					var res = await r.json();
					if(res && res.ok){
						var map = {};
						var rl = res.list || [];
						for(var k = 0; k < rl.length; k++) map[rl[k].cid] = rl[k];
						for(var k = 0; k < chunk.length; k++)
						{
							var item = map[chunk[k].id];
							if(item && item.ok){ b.ok++; progressed++; }
							else { b.err++; progressed++; }
							b.done++;
						}
					}else{
						b.err += chunk.length;
						b.done += chunk.length;
						setCreditsPicCurrent('<span style="color:#dc2626;">❌ 本批失败：' + escapeHtml((res && res.error) || '未知错误') + '</span>');
					}
				}catch(e){
					b.err += chunk.length;
					b.done += chunk.length;
					setCreditsPicCurrent('<span style="color:#dc2626;">❌ 本批网络错误：' + escapeHtml(e.message) + '</span>');
				}

				updateCreditsPicUI();
				await sleep(100);
			}
		}

		await Promise.all([worker(), worker()]);

		if(progressed === 0 && !b.abort)
		{
			setCreditsPicCurrent('<span style="color:#dc2626;">❌ 本批全部失败，已停止。</span>');
			await sleep(1500);
			b.abort = true;
		}
	}
	finishCreditsPic();
}

function finishCreditsPic()
{
	var b = _cp;
	var abortMsg = b.abort ? '<span style="color:#f59e0b;font-weight:bold;">⏹️ 已中断</span><br><br>' : '';
	setCreditsPicCurrent(abortMsg
		+'<div style="font-size:14px;font-weight:bold;margin-bottom:10px;">📊 头像获取完成</div>'
		+'✅ 成功: <b style="color:#16a34a;">'+b.ok+'</b> 人<br>'
		+'❌ 未获取: <b>'+b.err+'</b> 人');
	var btn = document.getElementById('cpAbortBtn');
	if(btn){
		btn.value = '关闭';
		btn.onclick = closeCreditsPicOverlay;
		btn.style.background = '#6b7280';
		btn.style.borderColor = '#4b5563';
		btn.style.color = '#fff';
	}
	refreshCreditsStats();
}

function closeCreditsPicOverlay()
{
	var m = document.getElementById('cpMask'); if(m) m.remove();
	var p = document.getElementById('cpPanel'); if(p) p.remove();
	_cp = null;
	refreshCreditsStats();
}
</script>

<script type="text/javascript">
var AI_PROVIDER_PRESETS = <?php echo json_encode($ai_provider_presets, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
var AI_MODEL_OPTIONS    = <?php echo json_encode($ai_model_options, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;

function aiRowModelRefresh(row)
{
    if(!row) return;
    var sel = row.querySelector('select[name^="p_provider"]');
    var dl  = row.querySelector('datalist');
    if(!sel || !dl) return;

    var key = sel.value;
    var list = AI_MODEL_OPTIONS[key] || [];
    if(!list.length && AI_PROVIDER_PRESETS[key] && AI_PROVIDER_PRESETS[key].model)
    {
        list = [AI_PROVIDER_PRESETS[key].model];
    }
    dl.innerHTML = '';
    for(var i = 0; i < list.length; i++)
    {
        var op = document.createElement('option');
        op.value = list[i];
        dl.appendChild(op);
    }
}

function aiRowProviderChange(sel)
{
    var row = aiRowOf(sel);
    if(!row) return;

    var key = sel.value;
    var preset = AI_PROVIDER_PRESETS[key] || null;
    if(key !== 'custom' && preset)
    {
        var urlEl   = row.querySelector('input[name^="p_url"]');
        var modelEl = row.querySelector('input[name^="p_model"]');
        if(urlEl) urlEl.value = preset.url || '';
        if(modelEl && preset.model) modelEl.value = preset.model;
    }
    aiRowModelRefresh(row);
    aiRowBrief(row);
    aiRowValidate(row);
}

function aiRowOf(el)
{
    while(el && !(el.classList && el.classList.contains('ai-provider-row'))) el = el.parentNode;
    return el;
}

function aiMarkInput(el, bad)
{
    if(!el) return;
    if(bad) el.classList.add('ai-invalid');
    else el.classList.remove('ai-invalid');
}

function aiRowBrief(row)
{
    if(!row) return;
    var brief = row.querySelector('.ai-provider-brief');
    if(!brief) return;

    var sel    = row.querySelector('select[name^="p_provider"]');
    var nameEl = row.querySelector('input[name^="p_name"]');
    var modelEl= row.querySelector('input[name^="p_model"]');
    var urlEl  = row.querySelector('input[name^="p_url"]');
    var parts  = [];

    if(nameEl && nameEl.value.trim() !== '') parts.push(nameEl.value.trim());
    if(sel && sel.value !== 'custom' && sel.options[sel.selectedIndex])
    {
        parts.push(sel.options[sel.selectedIndex].text);
    }
    if(modelEl && modelEl.value.trim() !== '') parts.push(modelEl.value.trim());
    else if(urlEl && urlEl.value.trim() !== '') parts.push(urlEl.value.trim());
    if(!parts.length) parts.push('未配置');

    brief.textContent = parts.join(' · ');
    brief.title = (urlEl ? urlEl.value.trim() : '');
}

function aiSetRowCollapsed(row, collapsed)
{
    if(!row) return;
    if(collapsed) row.classList.add('collapsed');
    else row.classList.remove('collapsed');

    var body = row.querySelector('.ai-provider-body');
    if(body) body.style.display = collapsed ? 'none' : 'block';
    var btn = row.querySelector('.ai-provider-toggle');
    if(btn) btn.textContent = collapsed ? '展开' : '收起';
    if(!collapsed) aiRowBrief(row);
}

function aiProviderToggle(btn)
{
    var row = aiRowOf(btn);
    if(!row) return;
    aiSetRowCollapsed(row, !row.classList.contains('collapsed'));
}

function aiRowValidate(row)
{
    if(!row) return true;

    var url   = row.querySelector('input[name^="p_url"]');
    var key   = row.querySelector('input[name^="p_key"]');
    var model = row.querySelector('input[name^="p_model"]');
    var temp  = row.querySelector('input[name^="p_temp"]');
    var en    = row.querySelector('input[type="checkbox"][name^="p_enabled"]');
    if(!url || !key || !model || !temp) return true;

    var on   = en ? en.checked : true;
    var errs = [];
    var badUrl = false, badKey = false, badModel = false, badTemp = false;

    // 整行空白视为未使用，不校验
    var inUse = url.value.trim() !== '' || key.value.trim() !== '' || model.value.trim() !== '';
    if(inUse)
    {
        var uv = url.value.trim();
        if(uv === '')
        {
            badUrl = true; errs.push('请填写 Base URL（需以 http:// 或 https:// 开头）');
        }
        else if(!/^https?:\/\/\S+/i.test(uv))
        {
            badUrl = true; errs.push('Base URL 格式不正确，需以 http:// 或 https:// 开头');
        }
        if(on && key.value.trim() === '')
        {
            badKey = true; errs.push('已启用该接口，请填写 API Key');
        }
        if(on && model.value.trim() === '')
        {
            badModel = true; errs.push('已启用该接口，请填写模型名称');
        }
    }

    var tv = temp.value.trim();
    if(tv !== '')
    {
        var t = parseFloat(tv);
        if(isNaN(t) || t < 0 || t > 2)
        {
            badTemp = true; errs.push('采样温度需为 0 ~ 2 之间的数字，留空则按场景自动');
        }
    }

    aiMarkInput(url, badUrl);
    aiMarkInput(key, badKey);
    aiMarkInput(model, badModel);
    aiMarkInput(temp, badTemp);

    // 有错误时自动展开，避免提示被折叠隐藏
    if(errs.length && row.classList.contains('collapsed')) aiSetRowCollapsed(row, false);
    if(errs.length) row.classList.add('has-error');
    else row.classList.remove('has-error');

    var errEl = row.querySelector('.ai-provider-err');
    if(errEl)
    {
        errEl.textContent = errs.join('；');
        errEl.style.display = errs.length ? 'block' : 'none';
    }
    return errs.length === 0;
}

function aiValidateAll()
{
    var list = document.getElementById('aiProviderList');
    if(!list) return true;

    var rows = list.querySelectorAll('.ai-provider-row');
    var ok = true, firstBadRow = null;
    for(var i = 0; i < rows.length; i++)
    {
        if(!aiRowValidate(rows[i]))
        {
            ok = false;
            if(!firstBadRow) firstBadRow = rows[i];
        }
    }
    if(!ok && firstBadRow)
    {
        if(firstBadRow.scrollIntoView) firstBadRow.scrollIntoView({ block: 'center' });
        var first = firstBadRow.querySelector('.ai-invalid');
        if(first && first.focus) first.focus();
    }
    return ok;
}

function aiProviderRenumber()
{
    var list = document.getElementById('aiProviderList');
    if(!list) return;
    var rows = list.querySelectorAll('.ai-provider-row');
    for(var i = 0; i < rows.length; i++)
    {
        var no = rows[i].querySelector('.ai-provider-no');
        if(no) no.innerHTML = '接口 ' + (i + 1);
    }
}

function aiProviderAdd()
{
    var tpl  = document.getElementById('aiProwTpl');
    var list = document.getElementById('aiProviderList');
    if(!tpl || !list) return;

    var idx  = 'n' + (new Date().getTime()) + Math.floor(Math.random() * 1000);
    var wrap = document.createElement('div');
    wrap.innerHTML = tpl.innerHTML.replace(/__IDX__/g, idx);
    var row = wrap.firstChild;
    if(!row) return;
    list.appendChild(row);
    aiProviderRenumber();
    aiRowModelRefresh(row);
    aiSetRowCollapsed(row, false);
    aiRowBrief(row);
    var first = row.querySelector('input[name^="p_name"]');
    if(first) first.focus();
}

function aiProviderRemove(btn)
{
    var row = aiRowOf(btn);
    if(!row) return;
    var brief = row.querySelector('.ai-provider-brief');
    var label = brief && brief.textContent.trim() ? brief.textContent.trim() : '该接口';
    if(!confirm('确定删除「' + label + '」吗？\n\n删除后需点击「保存」才会生效，且不可恢复。')) return;
    if(row.parentNode) row.parentNode.removeChild(row);
    aiProviderRenumber();
}

(function(){
    var list = document.getElementById('aiProviderList');
    if(!list) return;
    var rows = list.querySelectorAll('.ai-provider-row');
    for(var i = 0; i < rows.length; i++)
    {
        aiRowModelRefresh(rows[i]);
        aiRowBrief(rows[i]);
    }
    aiProviderRenumber();

    // 输入时实时校验，修正后自动清除提示
    list.addEventListener('input', function(e){
        var row = aiRowOf(e.target);
        if(row) { aiRowBrief(row); aiRowValidate(row); }
    });
    list.addEventListener('change', function(e){
        var row = aiRowOf(e.target);
        if(row) { aiRowBrief(row); aiRowValidate(row); }
    });

    // 提交前统一校验，阻止带错误的配置保存
    var form = document.getElementById('ai_form');
    if(form && form.addEventListener)
    {
        form.addEventListener('submit', function(e){
            if(!aiValidateAll())
            {
                if(e.preventDefault) e.preventDefault();
                return false;
            }
        });
    }
})();
</script>
<?php } ?>

</div>
  </div>
</div>
<?php
viewFoot();
?>
</body>
</html>

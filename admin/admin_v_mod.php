<?php
require_once(dirname(__FILE__)."/config.php");
require_once(dirname(__FILE__)."/../include/ai.php");
require_once(sea_INC."/meili_search.php");
CheckPurview();

/**
 * 影片扩展模块（分集剧情 / 角色 / 演员表）AJAX 控制器
 * mod=episode|role|cast
 * action=list|save|delete|search_credit
 */

function vm_h($str) {
	return htmlspecialchars((string)$str, ENT_QUOTES);
}

function vm_json($arr) {
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode($arr, JSON_UNESCAPED_UNICODE);
	exit();
}

function vm_clean_line($str, $max = 120) {
	$str = strip_tags((string)$str);
	$str = preg_replace('/\s+/u', ' ', $str);
	$str = trim($str);
	if (mb_strlen($str, 'UTF-8') > $max) {
		$str = mb_substr($str, 0, $max, 'UTF-8');
	}
	return $str;
}

function vm_clean_text($str, $max = 20000) {
	$str = str_replace(array("\r\n", "\r"), "\n", (string)$str);
	$str = preg_replace('/<br\s*\/?>/i', "\n", $str);
	$str = preg_replace('/<\/(p|div|li|h[1-6])>/i', "\n", $str);
	$str = strip_tags($str);
	$str = preg_replace('/[ \t]+/u', ' ', $str);
	$str = preg_replace('/\n{3,}/', "\n\n", $str);
	$str = trim($str);
	if (mb_strlen($str, 'UTF-8') > $max) {
		$str = mb_substr($str, 0, $max, 'UTF-8');
	}
	return $str;
}

function vm_preview($str, $max = 30) {
	$str = strip_tags((string)$str);
	$str = preg_replace('/\s+/u', ' ', $str);
	$str = trim($str);
	if (mb_strlen($str, 'UTF-8') > $max) {
		$str = mb_substr($str, 0, $max, 'UTF-8') . '...';
	}
	return $str;
}

function vm_video_exists($dsql, $vid) {
	$vid = intval($vid);
	if ($vid <= 0) return false;
	$row = $dsql->GetOne("select v_id from `sea_data` where v_id=$vid");
	return is_array($row);
}

$mod = isset($_GET['mod']) ? trim($_GET['mod']) : '';
if (!in_array($mod, array('episode', 'role', 'cast'), true)) {
	vm_json(array('ok' => false, 'msg' => '模块参数错误'));
}

$action = isset($_GET['action']) ? trim($_GET['action']) : 'list';
$vid = isset($_GET['v_id']) ? intval($_GET['v_id']) : (isset($_POST['v_id']) ? intval($_POST['v_id']) : 0);
$embed = isset($_GET['embed']) ? intval($_GET['embed']) : 0;

if ($action === 'search_credit') {
	$kw = isset($_GET['kw']) ? trim($_GET['kw']) : '';
	$list = array();
	if ($kw !== '') {
		$meiliStart = microtime(true);
		$meiliKeyword = stripslashes((string)$kw);
		$meiliFilters = array(meili_filter_eq('ischeck', 1, true));
		$meiliFilterSummary = 'ischeck = 1';
		$meiliRes = meili_credit_search_rows($meiliKeyword, $meiliFilters, array('type:asc', 'id:desc'), 1, 20, 'id,name,pic,type', 'admin_credits', array('filter_summary' => $meiliFilterSummary));
		if ($meiliRes['ok']) {
			foreach ($meiliRes['rows'] as $row) {
				$list[] = array(
					'id' => intval($row['id']),
					'name' => $row['name'],
					'type' => intval($row['type']),
					'pic' => trim((string)$row['pic'])
				);
			}
		} else {
			$kwSql = $dsql->realescape($kw);
			$dsql->SetQuery("select id,name,pic,type from `sea_credits` where ischeck=1 and name like '%$kwSql%' order by type asc,id desc limit 20");
			$dsql->Execute('vm_credit_search');
			while ($row = $dsql->GetObject('vm_credit_search')) {
				$list[] = array(
					'id' => intval($row->id),
					'name' => $row->name,
					'type' => intval($row->type),
					'pic' => trim((string)$row->pic)
				);
			}
			if (!empty($meiliRes['attempted'])) {
				meili_record_fallback('admin_credits', $meiliKeyword, $meiliFilterSummary, $meiliRes, count($list), $meiliStart);
			}
		}
	}
	vm_json($list);
}

if (!vm_video_exists($dsql, $vid)) {
	if ($embed) {
		echo '<div class="vm-empty">影片不存在或已删除。</div>';
		exit();
	}
	vm_json(array('ok' => false, 'msg' => '影片不存在或已删除'));
}

$baseUrl = 'admin_v_mod.php?mod=' . $mod . '&v_id=' . $vid . '&embed=' . $embed;

/* ===================== 保存 / 删除 ===================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($action === 'save' || $action === 'delete')) {
	admin_csrf_check();
	$id = isset($_POST['id']) ? intval($_POST['id']) : 0;

	if ($action === 'delete') {
		if ($id <= 0) vm_json(array('ok' => false, 'msg' => '参数错误'));
		if ($mod === 'episode') {
			$dsql->ExecuteNoneQuery("delete from `sea_v_episode` where id=$id and v_id=$vid");
		} elseif ($mod === 'role') {
			$rr = $dsql->GetOne("select r_name from `sea_v_role` where id=$id and v_id=$vid");
			if (is_array($rr)) {
				$rn = $dsql->realescape($rr['r_name']);
				$dsql->ExecuteNoneQuery("update `sea_v_cast` set role_id=0, role_name='$rn' where v_id=$vid and role_id=$id and role_name=''");
			}
			$dsql->ExecuteNoneQuery("update `sea_v_cast` set role_id=0 where v_id=$vid and role_id=$id");
			$dsql->ExecuteNoneQuery("delete from `sea_v_role` where id=$id and v_id=$vid");
		} else {
			$dsql->ExecuteNoneQuery("delete from `sea_v_cast` where id=$id and v_id=$vid");
		}
		vm_json(array('ok' => true, 'msg' => '删除成功'));
	}

	if ($mod === 'episode') {
		$e_num = isset($_POST['e_num']) ? intval($_POST['e_num']) : 0;
		$e_title = vm_clean_line(isset($_POST['e_title']) ? $_POST['e_title'] : '', 120);
		$e_plot = vm_clean_text(isset($_POST['e_plot']) ? $_POST['e_plot'] : '', 20000);
		$e_sort = isset($_POST['e_sort']) ? intval($_POST['e_sort']) : 0;
		$e_state = isset($_POST['e_state']) ? intval($_POST['e_state']) : 1;
		if ($e_num < 1) vm_json(array('ok' => false, 'msg' => '集数必须大于 0'));
		$dup = $dsql->GetOne("select id from `sea_v_episode` where v_id=$vid and e_num=$e_num and id<>$id");
		if (is_array($dup)) vm_json(array('ok' => false, 'msg' => '第 ' . $e_num . ' 集已存在'));
		$e_titleSql = $dsql->realescape($e_title);
		$e_plotSql = $dsql->realescape($e_plot);
		if ($id > 0) {
			$dsql->ExecuteNoneQuery("update `sea_v_episode` set e_num=$e_num,e_title='$e_titleSql',e_plot='$e_plotSql',e_sort=$e_sort,e_state=$e_state where id=$id and v_id=$vid");
		} else {
			$now = time();
			$dsql->ExecuteNoneQuery("insert into `sea_v_episode`(v_id,e_num,e_title,e_plot,e_sort,e_state,addtime) values($vid,$e_num,'$e_titleSql','$e_plotSql',$e_sort,$e_state,$now)");
		}
		vm_json(array('ok' => true, 'msg' => '保存成功'));
	}

	if ($mod === 'role') {
		$r_name = vm_clean_line(isset($_POST['r_name']) ? $_POST['r_name'] : '', 80);
		$r_intro = vm_clean_text(isset($_POST['r_intro']) ? $_POST['r_intro'] : '', 5000);
		$r_sort = isset($_POST['r_sort']) ? intval($_POST['r_sort']) : 0;
		if ($r_name === '') vm_json(array('ok' => false, 'msg' => '角色名不能为空'));
		$dup = $dsql->GetOne("select id from `sea_v_role` where v_id=$vid and r_name='" . $dsql->realescape($r_name) . "' and id<>$id");
		if (is_array($dup)) vm_json(array('ok' => false, 'msg' => '该角色已存在'));
		$nameSql = $dsql->realescape($r_name);
		$introSql = $dsql->realescape($r_intro);
		if ($id > 0) {
			$dsql->ExecuteNoneQuery("update `sea_v_role` set r_name='$nameSql',r_intro='$introSql',r_sort=$r_sort where id=$id and v_id=$vid");
		} else {
			$now = time();
			$dsql->ExecuteNoneQuery("insert into `sea_v_role`(v_id,r_name,r_intro,r_sort,addtime) values($vid,'$nameSql','$introSql',$r_sort,$now)");
		}
		vm_json(array('ok' => true, 'msg' => '保存成功'));
	}

	// cast
	$c_id_raw = isset($_POST['c_id']) ? trim($_POST['c_id']) : '';
	$c_id = 0;
	if ($c_id_raw !== '' && strpos($c_id_raw, 'new:') === 0) {
		$newActorName = vm_clean_line(substr($c_id_raw, 4), 50);
		if ($newActorName === '') vm_json(array('ok' => false, 'msg' => '请选择演员'));
		$newActorSql = $dsql->realescape($newActorName);
		$newCredit = $dsql->GetOne("select id from `sea_credits` where (name='$newActorSql' or uniqname='$newActorSql') and type=1 order by ischeck desc,id asc limit 1");
		if (is_array($newCredit)) {
			$c_id = intval($newCredit['id']);
		} else {
			$now = time();
			$dsql->ExecuteNoneQuery("insert into `sea_credits`(name,uniqname,ename,type,sex,area,birthday,pic,intro,ischeck,addtime) values('$newActorSql','$newActorSql','',1,0,'','','','',1,$now)");
			$c_id = intval($dsql->GetLastID());
			if ($c_id > 0) meili_sync_credit($c_id, 'upsert');
		}
	} else {
		$c_id = intval($c_id_raw);
	}
	$role_id = isset($_POST['role_id']) ? intval($_POST['role_id']) : 0;
	$role_name = vm_clean_line(isset($_POST['role_name']) ? $_POST['role_name'] : '', 80);
	$cast_type = 1;
	$cast_sort = isset($_POST['cast_sort']) ? intval($_POST['cast_sort']) : 0;
	if ($c_id <= 0) vm_json(array('ok' => false, 'msg' => '请选择演员'));
	$credit = $dsql->GetOne("select id,name from `sea_credits` where id=$c_id");
	if (!is_array($credit)) vm_json(array('ok' => false, 'msg' => '演职人员不存在'));
	$roleNameSql = $dsql->realescape($role_name);
	if ($role_id > 0) {
		$roleRow = $dsql->GetOne("select r_name from `sea_v_role` where id=$role_id and v_id=$vid");
		if (!is_array($roleRow)) vm_json(array('ok' => false, 'msg' => '角色不存在'));
		$roleNameSql = $dsql->realescape($roleRow['r_name']);
	}
	$dup = $dsql->GetOne("select id from `sea_v_cast` where v_id=$vid and c_id=$c_id and role_id=$role_id and id<>$id");
	if (is_array($dup)) vm_json(array('ok' => false, 'msg' => '该演员与角色的关联已存在'));
	if ($id > 0) {
		$dsql->ExecuteNoneQuery("update `sea_v_cast` set c_id=$c_id,role_id=$role_id,role_name='$roleNameSql',cast_type=$cast_type,cast_sort=$cast_sort where id=$id and v_id=$vid");
	} else {
		$now = time();
		$dsql->ExecuteNoneQuery("insert into `sea_v_cast`(v_id,c_id,role_id,role_name,cast_type,cast_sort,addtime) values($vid,$c_id,$role_id,'$roleNameSql',$cast_type,$cast_sort,$now)");
	}
	vm_json(array('ok' => true, 'msg' => '保存成功'));
}

/* ===================== AI 批量导入 ===================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'ai_import') {
	admin_csrf_check();
	$raw = isset($_POST['items']) ? $_POST['items'] : '';
	$items = json_decode($raw, true);
	if (!is_array($items)) vm_json(array('ok' => false, 'msg' => '导入数据格式错误'));

	$done = 0;
	$skip = 0;
	$now = time();

	if ($mod === 'episode') {
		foreach ($items as $it) {
			if (!is_array($it)) { $skip++; continue; }
			$num = isset($it['num']) ? intval($it['num']) : 0;
			$title = vm_clean_line(isset($it['title']) ? $it['title'] : '', 120);
			$plot = vm_clean_text(isset($it['plot']) ? $it['plot'] : '', 20000);
			// 过滤“未知/暂无…”等占位内容，不写入数据库
			if(function_exists('deepseek_is_placeholder'))
			{
				if(deepseek_is_placeholder_title($title)) $title = '';
				if(deepseek_is_placeholder($plot, 120)) $plot = '';
			}
			if ($num < 1 || ($title === '' && $plot === '')) { $skip++; continue; }
			$dup = $dsql->GetOne("select id from `sea_v_episode` where v_id=$vid and e_num=$num");
			if (is_array($dup)) { $skip++; continue; }
			$titleSql = $dsql->realescape($title);
			$plotSql = $dsql->realescape($plot);
			$dsql->ExecuteNoneQuery("insert into `sea_v_episode`(v_id,e_num,e_title,e_plot,e_sort,e_state,addtime) values($vid,$num,'$titleSql','$plotSql',0,1,$now)");
			$done++;
		}
	} elseif ($mod === 'role') {
		$sort = 0;
		foreach ($items as $it) {
			if (!is_array($it)) { $skip++; continue; }
			$name = vm_clean_line(isset($it['name']) ? $it['name'] : '', 80);
			$intro = vm_clean_text(isset($it['intro']) ? $it['intro'] : '', 2000);
			$isPh = function_exists('deepseek_is_placeholder');
			if ($name === '' || ($isPh && deepseek_is_placeholder($name, 40))) { $skip++; continue; }
			if ($isPh && deepseek_is_placeholder($intro, 120)) $intro = '';
			$nameSql = $dsql->realescape($name);
			$dup = $dsql->GetOne("select id from `sea_v_role` where v_id=$vid and r_name='$nameSql'");
			if (is_array($dup)) { $skip++; continue; }
			$introSql = $dsql->realescape($intro);
			$dsql->ExecuteNoneQuery("insert into `sea_v_role`(v_id,r_name,r_intro,r_sort,addtime) values($vid,'$nameSql','$introSql',$sort,$now)");
			$sort++;
			$done++;
		}
	} else {
		$sort = 0;
		foreach ($items as $it) {
			if (!is_array($it)) { $skip++; continue; }
			$actor = vm_clean_line(isset($it['actor']) ? $it['actor'] : '', 50);
			$role = vm_clean_line(isset($it['role']) ? $it['role'] : '', 80);
			$isPh = function_exists('deepseek_is_placeholder');
			if ($actor === '' || ($isPh && deepseek_is_placeholder($actor, 40))) { $skip++; continue; }
			if ($role !== '' && $isPh && deepseek_is_placeholder($role, 40)) { $skip++; continue; }
			$actorSql = $dsql->realescape($actor);
			$credit = $dsql->GetOne("select id from `sea_credits` where (name='$actorSql' or uniqname='$actorSql') and type=1 order by ischeck desc,id asc limit 1");
			if (is_array($credit)) {
				$c_id = intval($credit['id']);
			} else {
				$dsql->ExecuteNoneQuery("insert into `sea_credits`(name,uniqname,ename,type,sex,area,birthday,pic,intro,ischeck,addtime) values('$actorSql','$actorSql','',1,0,'','','','',1,$now)");
				$c_id = intval($dsql->GetLastID());
				if ($c_id > 0) meili_sync_credit($c_id, 'upsert');
			}
			$role_id = 0;
			if ($role !== '') {
				$roleSql = $dsql->realescape($role);
				$rr = $dsql->GetOne("select id from `sea_v_role` where v_id=$vid and r_name='$roleSql'");
				if (is_array($rr)) {
					$role_id = intval($rr['id']);
				} else {
					$dsql->ExecuteNoneQuery("insert into `sea_v_role`(v_id,r_name,r_intro,r_sort,addtime) values($vid,'$roleSql','',0,$now)");
					$role_id = $dsql->GetLastID();
				}
			}
			$dup = $dsql->GetOne("select id from `sea_v_cast` where v_id=$vid and c_id=$c_id and role_id=$role_id");
			if (is_array($dup)) { $skip++; continue; }
			$roleNameSql = $dsql->realescape($role);
			$dsql->ExecuteNoneQuery("insert into `sea_v_cast`(v_id,c_id,role_id,role_name,cast_type,cast_sort,addtime) values($vid,$c_id,$role_id,'$roleNameSql',1,$sort,$now)");
			$sort++;
			$done++;
		}
	}

	vm_json(array('ok' => true, 'msg' => '导入完成', 'done' => $done, 'skip' => $skip));
}

/* ===================== 列表片段 ===================== */
$editId = isset($_GET['edit']) ? intval($_GET['edit']) : 0;
$csrf = admin_csrf_field();
$listUrl = $baseUrl . '&action=list';
$listUrlH = vm_h($listUrl);

echo '<style>
.vm-wrap{font-size:12px;}
.vm-toolbar{margin-bottom:8px;}
.vm-btn{display:inline-block;padding:5px 12px;border:1px solid #d0d0d0;background:#f7f7f7;color:#333;text-decoration:none;border-radius:2px;cursor:pointer;font-size:12px;}
.vm-btn-refresh{background:#f2f3f5;border-color:#dcdfe3;color:#555;}
.vm-btn-refresh:hover{background:#e9ebee;color:#333;}
.vm-btn-refresh svg{vertical-align:-2px;margin-right:4px;}
.vm-btn-primary{background:#4990e3;border-color:#4990e3;color:#fff;}
.vm-form{background:#fafafa;border:1px solid #e6e6e6;padding:10px;margin-bottom:12px;}
.vm-form table{width:100%;border-collapse:collapse;}
.vm-form td{padding:4px 6px;vertical-align:top;}
.vm-form .vm-label{width:80px;text-align:right;color:#666;}
.vm-form input[type=text],.vm-form input[type=number],.vm-form select{height:26px;padding:2px 6px;border:1px solid #ccc;border-radius:2px;}
.vm-form textarea{width:98%;border:1px solid #ccc;border-radius:2px;padding:6px;}
.vm-actions{margin-top:8px;padding-left:86px;}
.vm-table{width:100%;border-collapse:collapse;}
.vm-table th,.vm-table td{border:1px solid #e5e5e5;padding:6px 8px;text-align:left;}
.vm-table th{background:#f5f5f5;font-weight:normal;color:#666;}
.vm-table .vm-op a,.vm-table .vm-op button{margin-right:8px;color:#4990e3;text-decoration:none;background:none;border:0;cursor:pointer;font-size:12px;padding:0;}
.vm-credit-wrap{position:relative;}
.vm-credit-results{position:absolute;left:0;top:28px;z-index:99;background:#fff;border:1px solid #ddd;max-height:200px;overflow:auto;display:block;}
.vm-credit-results a{display:block;padding:5px 10px;color:#333;text-decoration:none;}
.vm-credit-results a:hover{background:#eef5ff;}
.vm-empty{padding:20px;color:#999;}
.vm-thumb{width:36px;height:36px;border-radius:50%;object-fit:cover;vertical-align:middle;margin-right:6px;}
.vm-plot{color:#666;line-height:18px;max-width:420px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block;}
</style>';

echo '<div class="vm-wrap" data-vid="' . $vid . '">' . $csrf;
echo '<div class="vm-toolbar"><a class="vm-btn vm-btn-refresh" href="javascript:;" data-vm-url="' . $listUrlH . '"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"></polyline><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path></svg>刷新列表</a>';
if ($editId > 0) {
	echo ' <a class="vm-btn" href="javascript:;" data-vm-url="' . $listUrlH . '">取消编辑</a>';
}
echo '</div>';

/* ---------- 分集剧情 ---------- */
if ($mod === 'episode') {
	$editRow = null;
	if ($editId > 0) {
		$editRow = $dsql->GetOne("select * from `sea_v_episode` where id=$editId and v_id=$vid");
	}
	$fId = is_array($editRow) ? intval($editRow['id']) : 0;
	$fNum = is_array($editRow) ? intval($editRow['e_num']) : 0;
	$fTitle = is_array($editRow) ? $editRow['e_title'] : '';
	$fPlot = is_array($editRow) ? $editRow['e_plot'] : '';
	$fSort = is_array($editRow) ? intval($editRow['e_sort']) : 0;
	$fState = is_array($editRow) ? intval($editRow['e_state']) : 1;

	echo '<div class="vm-form" data-vm-form data-vm-action="' . vm_h('admin_v_mod.php?mod=episode&action=save&v_id=' . $vid) . '">';
	echo '<input type="hidden" name="v_id" value="' . $vid . '"><input type="hidden" name="id" value="' . $fId . '">';
	echo '<table>';
	echo '<tr><td class="vm-label">集数：</td><td><input type="number" name="e_num" min="1" max="9999" value="' . ($fNum > 0 ? $fNum : '') . '" style="width:90px;"> <span style="color:#999;">从 1 开始</span></td></tr>';
	echo '<tr><td class="vm-label">标题：</td><td><input type="text" name="e_title" maxlength="120" value="' . vm_h($fTitle) . '" style="width:420px;"></td></tr>';
	echo '<tr><td class="vm-label">剧情：</td><td><textarea name="e_plot" rows="6" placeholder="纯文本，段落用换行分隔，保存时会自动去除 HTML">' . vm_h($fPlot) . '</textarea></td></tr>';
	echo '<tr><td class="vm-label">排序：</td><td><input type="number" name="e_sort" value="' . $fSort . '" style="width:90px;"> &nbsp;状态：<select name="e_state"><option value="1"' . ($fState === 1 ? ' selected' : '') . '>显示</option><option value="0"' . ($fState === 0 ? ' selected' : '') . '>隐藏</option></select></td></tr>';
	echo '</table>';
	echo '<div class="vm-actions"><button type="button" class="vm-btn vm-btn-primary" data-vm-submit>' . ($fId > 0 ? '保存修改' : '新增分集') . '</button></div>';
	echo '</div>';

	$dsql->SetQuery("select id,e_num,e_title,e_plot,e_sort,e_state from `sea_v_episode` where v_id=$vid order by e_num desc,e_sort desc");
	$dsql->Execute('vm_episode_list');
	echo '<table class="vm-table"><tr><th style="width:70px;">集数</th><th style="width:180px;">标题</th><th>剧情</th><th style="width:60px;">排序</th><th style="width:60px;">状态</th><th style="width:110px;">操作</th></tr>';
	$count = 0;
	while ($row = $dsql->GetObject('vm_episode_list')) {
		$count++;
		echo '<tr>';
		echo '<td>' . intval($row->e_num) . '</td>';
		echo '<td>' . vm_h($row->e_title) . '</td>';
		echo '<td><div class="vm-plot">' . vm_h(vm_preview($row->e_plot, 30)) . '</div></td>';
		echo '<td>' . intval($row->e_sort) . '</td>';
		echo '<td>' . (intval($row->e_state) === 1 ? '显示' : '隐藏') . '</td>';
		echo '<td class="vm-op"><a href="javascript:;" data-vm-url="' . vm_h($listUrl . '&edit=' . intval($row->id)) . '">编辑</a>';
		echo '<a href="javascript:;" data-vm-delete data-vm-action="' . vm_h('admin_v_mod.php?mod=episode&action=delete&v_id=' . $vid) . '" data-vm-id="' . intval($row->id) . '" data-vm-confirm="确定删除第 ' . intval($row->e_num) . ' 集剧情吗？">删除</a>';
		echo '</td></tr>';
	}
	if ($count === 0) {
		echo '<tr><td colspan="6" style="text-align:center;color:#999;padding:20px;">暂无分集剧情</td></tr>';
	}
	echo '</table>';
}

/* ---------- 角色 ---------- */
if ($mod === 'role') {
	$editRow = null;
	if ($editId > 0) {
		$editRow = $dsql->GetOne("select * from `sea_v_role` where id=$editId and v_id=$vid");
	}
	$fId = is_array($editRow) ? intval($editRow['id']) : 0;
	$fName = is_array($editRow) ? $editRow['r_name'] : '';
	$fIntro = is_array($editRow) ? $editRow['r_intro'] : '';
	$fSort = is_array($editRow) ? intval($editRow['r_sort']) : 0;

	echo '<div class="vm-form" data-vm-form data-vm-action="' . vm_h('admin_v_mod.php?mod=role&action=save&v_id=' . $vid) . '">';
	echo '<input type="hidden" name="v_id" value="' . $vid . '"><input type="hidden" name="id" value="' . $fId . '">';
	echo '<table>';
	echo '<tr><td class="vm-label">角色名：</td><td><input type="text" name="r_name" maxlength="80" value="' . vm_h($fName) . '" style="width:260px;"></td></tr>';
	echo '<tr><td class="vm-label">角色介绍：</td><td><textarea name="r_intro" rows="5" placeholder="纯文本，段落用换行分隔">' . vm_h($fIntro) . '</textarea></td></tr>';
	echo '<tr><td class="vm-label">排序：</td><td><input type="number" name="r_sort" value="' . $fSort . '" style="width:90px;"></td></tr>';
	echo '</table>';
	echo '<div class="vm-actions"><button type="button" class="vm-btn vm-btn-primary" data-vm-submit>' . ($fId > 0 ? '保存修改' : '新增角色') . '</button></div>';
	echo '</div>';

	$dsql->SetQuery("select id,r_name,r_intro,r_sort from `sea_v_role` where v_id=$vid order by r_sort asc,id asc");
	$dsql->Execute('vm_role_list');
	$roles = array();
	$roleIds = array();
	while ($row = $dsql->GetObject('vm_role_list')) {
		$roles[] = $row;
		$roleIds[] = intval($row->id);
	}
	$roleActors = array();
	if (count($roleIds) > 0) {
		$ridStr = implode(',', $roleIds);
		$dsql->SetQuery("select c.role_id,cr.name from `sea_v_cast` c left join `sea_credits` cr on cr.id=c.c_id where c.v_id=$vid and c.cast_type=1 and c.role_id in($ridStr) order by c.cast_sort asc,c.id asc");
		$dsql->Execute('vm_role_actors');
		while ($row = $dsql->GetObject('vm_role_actors')) {
			$rid = intval($row->role_id);
			if (!isset($roleActors[$rid])) $roleActors[$rid] = array();
			$roleActors[$rid][] = $row->name;
		}
	}
	echo '<table class="vm-table"><tr><th style="width:180px;">角色名</th><th>角色介绍</th><th style="width:180px;">关联演员</th><th style="width:60px;">排序</th><th style="width:110px;">操作</th></tr>';
	$count = 0;
	foreach ($roles as $row) {
		$count++;
		$rid = intval($row->id);
		echo '<tr>';
		echo '<td>' . vm_h($row->r_name) . '</td>';
		echo '<td><div class="vm-plot">' . vm_h(vm_preview($row->r_intro, 30)) . '</div></td>';
		echo '<td>' . (isset($roleActors[$rid]) ? vm_h(implode('、', $roleActors[$rid])) : '<span style="color:#bbb;">未关联</span>') . '</td>';
		echo '<td>' . intval($row->r_sort) . '</td>';
		echo '<td class="vm-op"><a href="javascript:;" data-vm-url="' . vm_h($listUrl . '&edit=' . $rid) . '">编辑</a>';
		echo '<a href="javascript:;" data-vm-delete data-vm-action="' . vm_h('admin_v_mod.php?mod=role&action=delete&v_id=' . $vid) . '" data-vm-id="' . $rid . '" data-vm-confirm="确定删除该角色吗？已关联的演员会保留在演员表中。">删除</a>';
		echo '</td></tr>';
	}
	if ($count === 0) {
		echo '<tr><td colspan="5" style="text-align:center;color:#999;padding:20px;">暂无角色</td></tr>';
	}
	echo '</table>';
}

/* ---------- 演员表 ---------- */
if ($mod === 'cast') {
	$editRow = null;
	if ($editId > 0) {
		$editRow = $dsql->GetOne("select * from `sea_v_cast` where id=$editId and v_id=$vid");
	}
	$fId = is_array($editRow) ? intval($editRow['id']) : 0;
	$fCid = is_array($editRow) ? intval($editRow['c_id']) : 0;
	$fRoleId = is_array($editRow) ? intval($editRow['role_id']) : 0;
	$fRoleName = is_array($editRow) ? $editRow['role_name'] : '';
	$fSort = is_array($editRow) ? intval($editRow['cast_sort']) : 0;
	$fActorName = '';
	if ($fCid > 0) {
		$tmpCredit = $dsql->GetOne("select name from `sea_credits` where id=$fCid");
		if (is_array($tmpCredit)) $fActorName = $tmpCredit['name'];
	}
	if ($fRoleId > 0 && $fRoleName === '') {
		$tmpRole = $dsql->GetOne("select r_name from `sea_v_role` where id=$fRoleId and v_id=$vid");
		if (is_array($tmpRole)) $fRoleName = $tmpRole['r_name'];
	}

	// 演员来源：影片主演字段
	$actorNames = array();
	$vActorRow = $dsql->GetOne("select v_actor from `sea_data` where v_id=$vid");
	if (is_array($vActorRow)) {
		$vActor = str_replace(array('，', '、', '/', '|', '；', ';'), ',', trim((string)$vActorRow['v_actor']));
		foreach (explode(',', $vActor) as $one) {
			$one = preg_replace('/\s+/u', ' ', trim($one));
			$one = mb_substr($one, 0, 50, 'UTF-8');
			if ($one === '') continue;
			if (in_array($one, array('内详', '未知', '不详', '暂无', '无', '演员'), true)) continue;
			$actorNames[$one] = 1;
		}
		$actorNames = array_keys($actorNames);
	}
	$actorOptions = array();
	$seenCids = array();
	foreach ($actorNames as $one) {
		$oneSql = $dsql->realescape($one);
		$tmpCr = $dsql->GetOne("select id,name from `sea_credits` where (name='$oneSql' or uniqname='$oneSql') and type=1 order by ischeck desc,id asc limit 1");
		if (is_array($tmpCr)) {
			$cid = intval($tmpCr['id']);
			if (!isset($seenCids[$cid])) {
				$seenCids[$cid] = 1;
				$actorOptions[$cid] = $tmpCr['name'];
			}
		} else {
			$actorOptions['new:' . $one] = $one . '（未建档，保存时自动创建）';
		}
	}
	if ($fCid > 0 && !isset($seenCids[$fCid])) {
		$actorOptions = array($fCid => $fActorName) + $actorOptions;
	}

	echo '<div class="vm-form" data-vm-form data-vm-action="' . vm_h('admin_v_mod.php?mod=cast&action=save&v_id=' . $vid) . '">';
	echo '<input type="hidden" name="v_id" value="' . $vid . '"><input type="hidden" name="id" value="' . $fId . '">';
	echo '<table>';
	echo '<tr><td class="vm-label">演员：</td><td>';
	if (count($actorOptions) === 0) {
		echo '<span style="color:#c00;">该影片主演字段为空，请先在“基础资料”填写主演并保存。</span>';
	} else {
		echo '<select name="c_id" style="min-width:240px;">';
		foreach ($actorOptions as $optVal => $optLabel) {
			echo '<option value="' . vm_h($optVal) . '"' . ((string)$optVal === (string)$fCid ? ' selected' : '') . '>' . vm_h($optLabel) . '</option>';
		}
		echo '</select> <span style="color:#999;">来自影片主演字段，缺失演员保存时自动建档</span>';
	}
	echo '</td></tr>';
	echo '<tr><td class="vm-label">角色：</td><td><select name="role_id" onchange="var f=this.closest(\'[data-vm-form]\');var o=this.options[this.selectedIndex];if(f&&f.querySelector(\'[name=role_name]\')){f.querySelector(\'[name=role_name]\').value=o.getAttribute(\'data-name\')||\'\';}"><option value="0" data-name="">无对应角色</option>';
	$dsql->SetQuery("select id,r_name from `sea_v_role` where v_id=$vid order by r_sort asc,id asc");
	$dsql->Execute('vm_cast_roles');
	while ($roleRow = $dsql->GetObject('vm_cast_roles')) {
		echo '<option value="' . intval($roleRow->id) . '" data-name="' . vm_h($roleRow->r_name) . '"' . (intval($roleRow->id) === $fRoleId ? ' selected' : '') . '>' . vm_h($roleRow->r_name) . '</option>';
	}
	echo '</select> &nbsp;或手填：<input type="text" name="role_name" maxlength="80" value="' . vm_h($fRoleName) . '" style="width:150px;"></td></tr>';
	echo '<tr><td class="vm-label">排序：</td><td><input type="number" name="cast_sort" value="' . $fSort . '" style="width:90px;"></td></tr>';
	echo '</table>';
	echo '<div class="vm-actions"><button type="button" class="vm-btn vm-btn-primary" data-vm-submit>' . ($fId > 0 ? '保存修改' : '新增演员关联') . '</button></div>';
	echo '</div>';

	$dsql->SetQuery("select c.id,c.c_id,c.role_id,c.role_name,c.cast_type,c.cast_sort,cr.name,cr.pic,r.r_name as master_role from `sea_v_cast` c left join `sea_credits` cr on cr.id=c.c_id left join `sea_v_role` r on r.id=c.role_id where c.v_id=$vid order by c.cast_sort asc,c.id asc");
	$dsql->Execute('vm_cast_list');
	echo '<table class="vm-table"><tr><th style="width:180px;">演员</th><th style="width:180px;">角色</th><th style="width:60px;">排序</th><th style="width:110px;">操作</th></tr>';
	$count = 0;
	while ($row = $dsql->GetObject('vm_cast_list')) {
		$count++;
		$roleShow = trim((string)$row->master_role) !== '' ? $row->master_role : $row->role_name;
		echo '<tr>';
		echo '<td>';
		if (trim((string)$row->pic) !== '') {
			$pic = trim($row->pic);
			if (strpos(' ' . $pic, '://') === false) $pic = '/' . $GLOBALS['cfg_cmspath'] . ltrim($pic, '/');
			echo '<img class="vm-thumb" src="' . vm_h($pic) . '" alt="">';
		}
		echo vm_h($row->name) . '</td>';
		echo '<td>' . ($roleShow !== '' ? vm_h($roleShow) : '<span style="color:#bbb;">无</span>') . '</td>';
		echo '<td>' . intval($row->cast_sort) . '</td>';
		echo '<td class="vm-op"><a href="javascript:;" data-vm-url="' . vm_h($listUrl . '&edit=' . intval($row->id)) . '">编辑</a>';
		echo '<a href="javascript:;" data-vm-delete data-vm-action="' . vm_h('admin_v_mod.php?mod=cast&action=delete&v_id=' . $vid) . '" data-vm-id="' . intval($row->id) . '" data-vm-confirm="确定删除该演员关联吗？">删除</a>';
		echo '</td></tr>';
	}
	if ($count === 0) {
		echo '<tr><td colspan="4" style="text-align:center;color:#999;padding:20px;">暂无演员关联</td></tr>';
	}
	echo '</table>';
}

echo '</div>';

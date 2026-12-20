<?php
require_once(dirname(__FILE__)."/config.php");
require_once(sea_INC."/oss/bootstrap.php");
require_once(sea_INC."/meili_search.php");
CheckPurview();

$action = isset($_GET['action']) ? trim($_GET['action']) : 'list';
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

function credits_resize_pic($filePath, $maxSide = 200) {
	if (!extension_loaded('gd')) return;
	$info = @getimagesize($filePath);
	if (!$info || empty($info[0]) || empty($info[1])) return;
	$width = intval($info[0]);
	$height = intval($info[1]);
	if ($width <= $maxSide && $height <= $maxSide) return;
	$type = intval($info[2]);
	$src = null;
	switch ($type) {
		case IMAGETYPE_JPEG:
			$src = @imagecreatefromjpeg($filePath);
			break;
		case IMAGETYPE_PNG:
			$src = @imagecreatefrompng($filePath);
			break;
		case IMAGETYPE_GIF:
			$src = @imagecreatefromgif($filePath);
			break;
		case IMAGETYPE_WEBP:
			$src = @imagecreatefromwebp($filePath);
			break;
	}
	if (!$src) return;
	$scale = $maxSide / max($width, $height);
	$newWidth = max(1, intval(round($width * $scale)));
	$newHeight = max(1, intval(round($height * $scale)));
	$dst = imagecreatetruecolor($newWidth, $newHeight);
	if (!$dst) {
		return;
	}
	if ($type !== IMAGETYPE_JPEG) {
		imagealphablending($dst, false);
		imagesavealpha($dst, true);
		imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
	}
	imagecopyresampled($dst, $src, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
	switch ($type) {
		case IMAGETYPE_JPEG:
			imagejpeg($dst, $filePath, 85);
			break;
		case IMAGETYPE_PNG:
			imagepng($dst, $filePath, 6);
			break;
		case IMAGETYPE_GIF:
			imagegif($dst, $filePath);
			break;
		case IMAGETYPE_WEBP:
			imagewebp($dst, $filePath, 85);
			break;
	}
}

function credits_upload_pic() {
	if (!isset($_FILES['picfile']) || !is_array($_FILES['picfile']) || $_FILES['picfile']['error'] !== 0) {
		return '';
	}
	$file = $_FILES['picfile'];
	if ($file['size'] <= 0 || $file['size'] > 2 * 1024 * 1024) {
		ShowMsg('头像文件大小需在 2MB 以内！', '-1');
		exit();
	}
	$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
	if (!in_array($ext, array('jpg', 'jpeg', 'png', 'gif', 'webp'), true)) {
		ShowMsg('头像仅支持 jpg、jpeg、png、gif、webp 格式！', '-1');
		exit();
	}
	$info = @getimagesize($file['tmp_name']);
	if (!$info || empty($info[0])) {
		ShowMsg('上传文件不是有效图片！', '-1');
		exit();
	}
	$subDir = 'uploads/credits/' . date('Ym') . '/';
	$absDir = dirname(__FILE__) . '/../' . $subDir;
	if (!is_dir($absDir) && !@mkdir($absDir, 0755, true)) {
		ShowMsg('上传目录创建失败，请检查 uploads 目录权限！', '-1');
		exit();
	}
	$fileName = date('YmdHis') . mt_rand(1000, 9999) . '.' . $ext;
	if (!@move_uploaded_file($file['tmp_name'], $absDir . $fileName)) {
		ShowMsg('头像上传失败，请检查目录权限！', '-1');
		exit();
	}
	credits_resize_pic($absDir . $fileName, 200);
	$stored = SeaUploadService::storeLocalFile($absDir . $fileName, $subDir . $fileName);
	return $stored['url'];
}

function credits_sync_from_video() {
	global $dsql;
	$names = array(1 => array(), 2 => array());
	$dsql->SetQuery("select v_actor,v_director from `sea_data` where v_recycled=0 and (v_actor<>'' or v_director<>'')");
	$dsql->Execute('csv');
	while ($row = $dsql->GetArray('csv')) {
		foreach (array('v_actor' => 1, 'v_director' => 2) as $field => $ctype) {
			$val = isset($row[$field]) ? trim($row[$field]) : '';
			if ($val === '') continue;
			$val = str_replace(array('，', '、', '/', '|', '；', ';'), ',', $val);
			foreach (explode(',', $val) as $one) {
				$one = preg_replace('/\s+/u', ' ', trim($one));
				$one = mb_substr($one, 0, 50, 'UTF-8');
				if ($one === '') continue;
				if (in_array($one, array('演员', '导演'), true)) continue;
				if (function_exists('deepseek_is_placeholder') && deepseek_is_placeholder($one, 40)) continue;
				$names[$ctype][$one] = 1;
			}
		}
	}
	$exists = array(1 => array(), 2 => array());
	$dsql->SetQuery("select name,type from `sea_credits`");
	$dsql->Execute('cse');
	while ($row = $dsql->GetArray('cse')) {
		$ctype = intval($row['type']);
		if (isset($exists[$ctype])) $exists[$ctype][trim($row['name'])] = 1;
	}
	$inserted = 0;
	$insertedIds = array();
	$now = time();
	foreach ($names as $ctype => $set) {
		foreach (array_keys($set) as $nm) {
			if (isset($exists[$ctype][$nm])) continue;
			$nmSql = $dsql->realescape($nm);
			$dsql->ExecuteNoneQuery("insert into `sea_credits`(name,uniqname,ename,type,sex,area,birthday,pic,intro,ischeck,addtime) values('$nmSql','$nmSql','',$ctype,0,'','','','',1,$now)");
			$newCreditId = intval($dsql->GetLastID());
			if ($newCreditId > 0) $insertedIds[] = $newCreditId;
			$exists[$ctype][$nm] = 1;
			$inserted++;
		}
	}
	if ($insertedIds) {
		meili_sync_credits($insertedIds, 'upsert', 10);
	}
	return array('actor' => count($names[1]), 'director' => count($names[2]), 'inserted' => $inserted);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	admin_csrf_check();
	$postAction = isset($_POST['postaction']) ? trim($_POST['postaction']) : '';
	if ($postAction === 'save') {
		$saveId = isset($_POST['id']) ? intval($_POST['id']) : 0;
		$name = isset($_POST['name']) ? trim($_POST['name']) : '';
		$uniqname = isset($_POST['uniqname']) ? trim($_POST['uniqname']) : '';
		$ename = isset($_POST['ename']) ? trim($_POST['ename']) : '';
		$ctype = isset($_POST['type']) ? intval($_POST['type']) : 0;
		$sex = isset($_POST['sex']) ? intval($_POST['sex']) : 0;
		$area = isset($_POST['area']) ? trim($_POST['area']) : '';
		$birthday = isset($_POST['birthday']) ? trim($_POST['birthday']) : '';
		$intro = isset($_POST['intro']) ? trim($_POST['intro']) : '';
		$ischeck = isset($_POST['ischeck']) ? intval($_POST['ischeck']) : 1;
		$pic = isset($_POST['oldpic']) ? trim($_POST['oldpic']) : '';
		if ($name === '' || mb_strlen($name, 'UTF-8') > 50) {
			ShowMsg('姓名不能为空且不能超过 50 个字符！', '-1');
			exit();
		}
		if ($uniqname === '') $uniqname = $name;
		if (mb_strlen($uniqname, 'UTF-8') > 100) {
			ShowMsg('防重名不能超过 100 个字符！', '-1');
			exit();
		}
		if ($ctype !== 1 && $ctype !== 2) {
			ShowMsg('请选择正确的类型（演员或导演）！', '-1');
			exit();
		}
		if ($sex < 0 || $sex > 2) $sex = 0;
		$ischeck = $ischeck === 0 ? 0 : 1;
		if ($birthday !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthday)) {
			ShowMsg('生日格式应为 YYYY-MM-DD！', '-1');
			exit();
		}
		if ($pic !== '' && strpos($pic, '://') === false) {
			$pic = preg_replace('/[^a-zA-Z0-9_\-\/\.]/', '', $pic);
			if (strpos($pic, 'uploads/credits/') !== 0) $pic = '';
		} elseif ($pic !== '' && !preg_match('#^https?://#i', $pic)) {
			$pic = '';
		}
		$oldPicDb = '';
		if ($saveId > 0) {
			$oldRow = $dsql->GetOne("select pic from `sea_credits` where id=$saveId");
			if (is_array($oldRow)) $oldPicDb = trim((string)$oldRow['pic']);
		}
		$newPic = credits_upload_pic();
		if ($newPic !== '') {
			$pic = $newPic;
			if ($oldPicDb !== '' && $oldPicDb !== $pic) {
				SeaUploadService::deleteFile($oldPicDb);
			}
		}
		$dupRow = $dsql->GetOne("select id from `sea_credits` where uniqname='" . addslashes($uniqname) . "' and type=$ctype and id<>$saveId");
		if (is_array($dupRow)) {
			ShowMsg('同一防重名、同一类型的演职人员已存在！', '-1');
			exit();
		}
		$nameSql = addslashes($name);
		$uniqnameSql = addslashes($uniqname);
		$enameSql = addslashes($ename);
		$areaSql = addslashes($area);
		$birthdaySql = addslashes($birthday);
		$introSql = addslashes($intro);
		$picSql = addslashes($pic);
		if ($saveId > 0) {
			$dsql->ExecuteNoneQuery("update `sea_credits` set name='$nameSql',uniqname='$uniqnameSql',ename='$enameSql',type=$ctype,sex=$sex,area='$areaSql',birthday='$birthdaySql',pic='$picSql',intro='$introSql',ischeck=$ischeck where id=$saveId");
			meili_sync_credit($saveId, 'upsert');
		} else {
			$addtime = time();
			$dsql->ExecuteNoneQuery("insert into `sea_credits`(name,uniqname,ename,type,sex,area,birthday,pic,intro,ischeck,addtime) values('$nameSql','$uniqnameSql','$enameSql',$ctype,$sex,'$areaSql','$birthdaySql','$picSql','$introSql',$ischeck,$addtime)");
			$newCreditId = intval($dsql->GetLastID());
			if ($newCreditId > 0) meili_sync_credit($newCreditId, 'upsert');
		}
		ShowMsg('演职人员保存成功！', 'admin_credits.php');
		exit();
	}
	if ($postAction === 'sync_from_video') {
		$sync = credits_sync_from_video();
		ShowMsg('从视频数据提取完成：演员 ' . $sync['actor'] . ' 人、导演 ' . $sync['director'] . ' 人，新增 ' . $sync['inserted'] . ' 条记录。', 'admin_credits.php');
		exit();
	}
	if ($postAction === 'ajax_update_uniqname') {
		header('Content-Type: application/json; charset=utf-8');
		$uid = isset($_POST['id']) ? intval($_POST['id']) : 0;
		$newUniq = isset($_POST['uniqname']) ? trim($_POST['uniqname']) : '';
		$res = array('code' => 1, 'msg' => '修改失败！');
		if ($uid <= 0) {
			$res['msg'] = '参数错误！';
		} elseif ($newUniq === '' || mb_strlen($newUniq, 'UTF-8') > 100) {
			$res['msg'] = '防重名不能为空且不能超过 100 个字符！';
		} else {
			$row = $dsql->GetOne("select id,type from `sea_credits` where id=$uid");
			if (!is_array($row)) {
				$res['msg'] = '记录不存在！';
			} else {
				$uidType = intval($row['type']);
				$dup = $dsql->GetOne("select id from `sea_credits` where uniqname='" . addslashes($newUniq) . "' and type=$uidType and id<>$uid");
				if (is_array($dup)) {
					$res['msg'] = '同一防重名、同一类型的演职人员已存在！';
				} else {
					$newUniqSql = addslashes($newUniq);
					$dsql->ExecuteNoneQuery("update `sea_credits` set uniqname='$newUniqSql' where id=$uid");
					meili_sync_credit($uid, 'upsert');
					$res = array('code' => 0, 'msg' => '', 'uniqname' => $newUniq);
				}
			}
		}
		echo json_encode($res, JSON_UNESCAPED_UNICODE);
		exit();
	}
	if ($postAction === 'delete') {
		$delId = isset($_POST['id']) ? intval($_POST['id']) : 0;
		if ($delId > 0) {
			$dsql->ExecuteNoneQuery("delete from `sea_credits` where id=$delId");
			meili_sync_credit($delId, 'delete');
		}
		ShowMsg('删除成功！', 'admin_credits.php');
		exit();
	}
	if ($postAction === 'batch_delete') {
		$ids = isset($_POST['ids']) && is_array($_POST['ids']) ? $_POST['ids'] : array();
		$ids = array_filter(array_map('intval', $ids));
		if (count($ids) == 0) {
			ShowMsg('请选择要删除的记录！', '-1');
			exit();
		}
		$ids = array_values(array_unique($ids));
		$dsql->ExecuteNoneQuery("delete from `sea_credits` where id in (" . implode(',', $ids) . ")");
		meili_sync_credits($ids, 'delete');
		ShowMsg('批量删除成功！', 'admin_credits.php');
		exit();
	}
}

$editRow = null;
if (($action === 'edit' || $action === 'add') && $id > 0) {
	$row = $dsql->GetOne("select * from `sea_credits` where id=$id");
	if (is_array($row)) $editRow = $row;
}

$kw = isset($_GET['kw']) ? trim($_GET['kw']) : '';
$filterType = isset($_GET['ftype']) ? intval($_GET['ftype']) : 0;
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
if ($page < 1) $page = 1;
$pageSize = 20;
$where = " where 1=1";
if ($kw !== '') $where .= " and (name like '%" . addslashes($kw) . "%' or uniqname like '%" . addslashes($kw) . "%')";
if ($filterType === 1 || $filterType === 2) $where .= " and type=$filterType";
$meiliStart = microtime(true);
$meiliAttempt = null;
$meiliKeyword = stripslashes((string)$kw);
$meiliFilters = array();
if ($filterType === 1 || $filterType === 2) {
	$meiliFilters[] = meili_filter_eq('type', $filterType, true);
}
$meiliFilterSummary = implode(' AND ', $meiliFilters);
$meiliRes = ($kw !== '' || $filterType === 1 || $filterType === 2) ? meili_credit_search_rows($meiliKeyword, $meiliFilters, array('id:desc'), $page, $pageSize, '*', 'admin_credits', array('filter_summary' => $meiliFilterSummary)) : array('ok' => false);
$meiliUsed = false;
if ($meiliRes['ok']) {
	$total = intval($meiliRes['total']);
	$totalPage = $total > 0 ? ceil($total / $pageSize) : 1;
	if ($page > $totalPage) {
		$page = $totalPage;
		$meiliRes = meili_credit_search_rows($meiliKeyword, $meiliFilters, array('id:desc'), $page, $pageSize, '*', 'admin_credits', array('filter_summary' => $meiliFilterSummary));
		if ($meiliRes['ok']) {
			$total = intval($meiliRes['total']);
			$totalPage = $total > 0 ? ceil($total / $pageSize) : 1;
		}
	}
	$rows = array();
	if (!empty($meiliRes['ok'])) {
		foreach ($meiliRes['rows'] as $row) {
			$rows[] = (object)$row;
		}
		$meiliUsed = true;
	}
}
if (!$meiliUsed) {
	$countRow = $dsql->GetOne("select count(*) as dd from `sea_credits`" . $where);
	$total = is_array($countRow) ? intval($countRow['dd']) : 0;
	$totalPage = $total > 0 ? ceil($total / $pageSize) : 1;
	if ($page > $totalPage) $page = $totalPage;
	$offset = ($page - 1) * $pageSize;
	$rows = array();
	$dsql->SetQuery("select * from `sea_credits`" . $where . " order by id desc limit $offset,$pageSize");
	$dsql->Execute('creditslist');
	while ($r = $dsql->GetObject('creditslist')) {
		$rows[] = $r;
	}
	unset($r);
	if (!empty($meiliRes['attempted'])) {
		meili_record_fallback('admin_credits', $meiliKeyword, $meiliFilterSummary, $meiliRes, $total, $meiliStart);
	}
}

?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>演职人员管理</title>
<link href="img/style.css" rel="stylesheet">
<style>
body{font-size:13px;color:#333;}
.wrap{padding:12px 16px;overflow-x:auto;}
.filter{margin:10px 0;padding:10px;background:#F9FBFD;border:1px solid #dbe6ee;}
.filter input[type=text]{height:28px;box-sizing:border-box;padding:0 6px;}
.filter select{height:28px;box-sizing:border-box;}
.batch-bar{margin:10px 0;padding:8px 10px;background:#F9FBFD;border:1px solid #dbe6ee;display:flex;align-items:center;gap:14px;}
.batch-bar label{cursor:pointer;user-select:none;}
.btn{height:28px;line-height:26px;padding:0 12px;margin-right:6px;border:1px solid #c6dbe7;background:#f7fbfd;color:#0B4796;cursor:pointer;}
.btn-primary{background:#E8F0FE;border-color:#b9d3f5;}
body .filter input[type=submit]{height:auto;padding:5px 12px;font-size:12px;}
.btn-danger{background:#FEF3F2;color:#B42318;border-color:#f3c8c4;}
table.list{width:100%;border-collapse:collapse;background:#fff;}
table.list td,table.list th{border-bottom:1px solid #e6eef4;padding:6px;text-align:left;white-space:nowrap;}
table.list img.avatar{width:36px;height:36px;border-radius:50%;object-fit:cover;background:#eee;}
.form-table{width:100%;border-collapse:collapse;background:#fff;}
.form-table td{padding:8px;border-bottom:1px solid #e6eef4;}
.form-table td.label{width:120px;color:#666;text-align:right;}
.form-table input[type=text],.form-table select,.form-table textarea{width:360px;box-sizing:border-box;padding:4px 6px;}
.tip{color:#888;font-size:12px;}
</style>
</head>
<body>
<div class="wrap">
<div class="S_info">演职人员管理</div>
<?php if ($editRow !== null || $action === 'add'): ?>
	<?php
	$isEdit = $editRow !== null;
	$formId = $isEdit ? intval($editRow['id']) : 0;
	$fName = $isEdit ? htmlspecialchars($editRow['name'], ENT_QUOTES) : '';
	$fUniqname = $isEdit ? htmlspecialchars($editRow['uniqname'], ENT_QUOTES) : '';
	$fEname = $isEdit ? htmlspecialchars($editRow['ename'], ENT_QUOTES) : '';
	$fType = $isEdit ? intval($editRow['type']) : 1;
	$fSex = $isEdit ? intval($editRow['sex']) : 0;
	$fArea = $isEdit ? htmlspecialchars($editRow['area'], ENT_QUOTES) : '';
	$fBirthday = $isEdit ? htmlspecialchars($editRow['birthday'], ENT_QUOTES) : '';
	$fPic = $isEdit ? trim($editRow['pic']) : '';
	$fIntro = $isEdit ? htmlspecialchars($editRow['intro'], ENT_QUOTES) : '';
	$fCheck = $isEdit ? intval($editRow['ischeck']) : 1;
	?>
	<form method="post" enctype="multipart/form-data" action="admin_credits.php">
	<?php echo admin_csrf_field(); ?>
	<input type="hidden" name="postaction" value="save">
	<input type="hidden" name="id" value="<?php echo $formId; ?>">
	<input type="hidden" name="oldpic" value="<?php echo htmlspecialchars($fPic, ENT_QUOTES); ?>">
	<table class="form-table">
		<tr><td class="label">姓名：</td><td><input type="text" name="name" value="<?php echo $fName; ?>" maxlength="50" required> <span class="tip">必填</span></td></tr>
		<tr><td class="label">防重名：</td><td><input type="text" name="uniqname" value="<?php echo $fUniqname; ?>" maxlength="100" placeholder="如：周星驰 xxx"> <span class="tip">留空则默认与姓名一致；在视频的演员/导演字段填写该值即可精确匹配，避免同名串数据。</span></td></tr>
		<tr><td class="label">英文名：</td><td><input type="text" name="ename" value="<?php echo $fEname; ?>" maxlength="80"></td></tr>
		<tr><td class="label">类型：</td><td>
			<select name="type">
				<option value="1"<?php echo $fType === 1 ? ' selected' : ''; ?>>演员</option>
				<option value="2"<?php echo $fType === 2 ? ' selected' : ''; ?>>导演</option>
			</select>
		</td></tr>
		<tr><td class="label">性别：</td><td>
			<select name="sex">
				<option value="0"<?php echo $fSex === 0 ? ' selected' : ''; ?>>未知</option>
				<option value="1"<?php echo $fSex === 1 ? ' selected' : ''; ?>>男</option>
				<option value="2"<?php echo $fSex === 2 ? ' selected' : ''; ?>>女</option>
			</select>
		</td></tr>
		<tr><td class="label">地区：</td><td><input type="text" name="area" value="<?php echo $fArea; ?>" maxlength="30"></td></tr>
		<tr><td class="label">生日：</td><td><input type="text" name="birthday" value="<?php echo $fBirthday; ?>" placeholder="YYYY-MM-DD"></td></tr>
		<tr><td class="label">头像：</td><td>
			<?php
			$fPicSrc = $fPic;
			if ($fPicSrc !== '' && strpos($fPicSrc, '://') === false && strpos($fPicSrc, '//') !== 0) {
				$fPicSrc = '/' . $cfg_cmspath . ltrim($fPicSrc, '/');
			}
			?>
			<?php if ($fPic !== ''): ?><img class="avatar" src="<?php echo htmlspecialchars($fPicSrc, ENT_QUOTES); ?>" style="width:80px;height:80px;border-radius:50%;object-fit:cover;vertical-align:middle;margin-right:8px;"><?php endif; ?>
			<input type="file" name="picfile" accept="image/*">
			<div class="tip">支持 jpg/png/gif/webp，2MB 以内；超过 200px 自动压缩，路径保存为 uploads/credits/年月/。</div>
		</td></tr>
		<tr><td class="label">简介：</td><td><textarea name="intro" rows="5"><?php echo $fIntro; ?></textarea></td></tr>
		<tr><td class="label">状态：</td><td>
			<select name="ischeck">
				<option value="1"<?php echo $fCheck === 1 ? ' selected' : ''; ?>>启用</option>
				<option value="0"<?php echo $fCheck === 0 ? ' selected' : ''; ?>>停用</option>
			</select>
		</td></tr>
		<tr><td class="label"></td><td>
			<input type="submit" class="btn btn-primary" value="保存">
			<input type="button" class="btn" value="返回列表" onclick="location.href='admin_credits.php'">
		</td></tr>
	</table>
	</form>
<?php else: ?>
	<div class="filter">
		<form method="get" action="admin_credits.php" style="display:inline-block;">
			<input type="text" name="kw" value="<?php echo htmlspecialchars($kw, ENT_QUOTES); ?>" placeholder="姓名关键词" style="width:180px;">
			<select name="ftype">
				<option value="0">全部类型</option>
				<option value="1"<?php echo $filterType === 1 ? ' selected' : ''; ?>>演员</option>
				<option value="2"<?php echo $filterType === 2 ? ' selected' : ''; ?>>导演</option>
			</select>
			<input type="submit" class="btn" value="筛选">
		</form>
		<input type="button" class="btn btn-primary" value="新增演职人员" onclick="location.href='admin_credits.php?action=add'">
		<input type="button" class="btn" value="从现有视频数据提取" style="background:#3e7e8d;border-color:#2d80ae;color:#fff;" onclick="if(confirm('确定从现有视频数据提取演员/导演吗？已存在的不会重复添加。')) document.getElementById('syncForm').submit();">
		<form method="post" action="admin_credits.php" id="syncForm" style="display:none;">
			<?php echo admin_csrf_field(); ?>
			<input type="hidden" name="postaction" value="sync_from_video">
		</form>
		<form method="post" action="admin_credits.php" id="batchForm" style="display:none;">
			<?php echo admin_csrf_field(); ?>
			<input type="hidden" name="postaction" value="batch_delete">
			<div id="batchIds"></div>
		</form>
	</div>
	<table class="list">
		<thead class="thead">
			<tr>
				<th style="width:40px;"><a href="javascript:void(0);" style="color:#2d8cf0;cursor:pointer;" onclick="var a=document.getElementsByName('ids[]');var c=a.length>0&&!a[0].checked;for(var i=0;i<a.length;i++){a[i].checked=c;}">全选</a></th>
				<th style="width:50px;">ID</th>
				<th style="width:60px;">头像</th>
				<th>姓名</th>
				<th>防重名</th>
				<th style="width:120px;white-space:nowrap;">英文名</th>
				<th style="width:70px;">类型</th>
				<th style="width:70px;">地区</th>
				<th style="width:110px;">生日</th>
				<th style="width:60px;">状态</th>
				<th style="width:110px;">添加时间</th>
				<th style="width:150px;">操作</th>
			</tr>
		</thead>
		<tbody>
		<?php if (count($rows) == 0): ?>
			<tr><td colspan="12" style="text-align:center;color:#999;padding:20px;">暂无演职人员数据</td></tr>
		<?php endif; ?>
		<?php foreach ($rows as $r): ?>
			<?php
			$rPic = trim($r->pic) !== '' ? trim($r->pic) : 'uploads/user/a.png';
			if (strpos(' ' . $rPic, '://') === false) $rPic = '/' . $cfg_cmspath . ltrim($rPic, '/');
			?>
			<tr>
				<td><input type="checkbox" name="ids[]" value="<?php echo intval($r->id); ?>"></td>
				<td><?php echo intval($r->id); ?></td>
				<td><img class="avatar" src="<?php echo htmlspecialchars($rPic, ENT_QUOTES); ?>"></td>
				<td><?php echo htmlspecialchars($r->name, ENT_QUOTES); ?></td>
				<td><span id="uniqname_<?php echo intval($r->id); ?>"><?php echo htmlspecialchars($r->uniqname, ENT_QUOTES); ?></span><a href="javascript:void(0);" title="修改防重名" style="color:#2d8cf0;margin-left:4px;vertical-align:middle;" onclick="editUniqname(<?php echo intval($r->id); ?>);"><svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4z"/></svg></a></td>
				<td style="white-space:nowrap;"><?php echo htmlspecialchars($r->ename, ENT_QUOTES); ?></td>
				<td><?php echo intval($r->type) === 2 ? '导演' : '演员'; ?></td>
				<td><?php echo htmlspecialchars($r->area, ENT_QUOTES); ?></td>
				<td><?php echo htmlspecialchars($r->birthday, ENT_QUOTES); ?></td>
				<td><?php echo intval($r->ischeck) === 1 ? '启用' : '停用'; ?></td>
				<td><?php echo intval($r->addtime) > 0 ? MyDate('Y-m-d H:i', $r->addtime) : ''; ?></td>
				<td>
					<a href="admin_credits.php?action=edit&amp;id=<?php echo intval($r->id); ?>">编辑</a>
					&nbsp;|&nbsp;
					<form method="post" action="admin_credits.php" style="display:inline;" onsubmit="return confirm('确定删除该演职人员吗？');">
						<?php echo admin_csrf_field(); ?>
						<input type="hidden" name="postaction" value="delete">
						<input type="hidden" name="id" value="<?php echo intval($r->id); ?>">
						<button type="submit" style="border:0;background:none;color:#B42318;cursor:pointer;padding:0;">删除</button>
					</form>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<div class="batch-bar">
		<label><input type="checkbox" id="checkAllIds" onclick="var a=document.getElementsByName('ids[]');for(var i=0;i<a.length;i++){a[i].checked=this.checked;}"> 全选</label>
		<input type="button" class="btn btn-danger" value="批量删除" onclick="batchDelete();">
	</div>
	<div class="cuspages">
		<div class="pages">
			<?php
			$qs = array();
			if ($kw !== '') $qs[] = 'kw=' . urlencode($kw);
			if ($filterType > 0) $qs[] = 'ftype=' . $filterType;
			$qsBase = count($qs) > 0 ? implode('&', $qs) . '&' : '';
			$pagelistLen = min(3, $totalPage);
			$beforePages = intval(ceil($pagelistLen / 2) - 1);
			if ($page - $beforePages < 1) {
				$beginPage = 1;
				$endPage = $pagelistLen;
			} elseif ($page - $beforePages + $pagelistLen > $totalPage) {
				$beginPage = $totalPage - $pagelistLen + 1;
				$endPage = $totalPage;
			} else {
				$beginPage = $page - $beforePages;
				$endPage = $page - $beforePages + $pagelistLen - 1;
			}
			$pageUrl = 'admin_credits.php?' . $qsBase . 'page=';
			?>
页<?php echo $page; ?>/<?php echo $totalPage; ?> 数<?php echo $pageSize; ?>/<?php echo $total; ?>
			<a href="<?php echo $pageUrl; ?>1">首页</a>
			<a href="<?php echo $pageUrl . max(1, $page - 1); ?>">上一页</a>
			<?php for ($p = $beginPage; $p <= $endPage; $p++) { ?>
				<?php if ($p == $page) { ?>
					<span><font color=red><?php echo $p; ?></font></span>
				<?php } else { ?>
					<a href="<?php echo $pageUrl . $p; ?>"><?php echo $p; ?></a>
				<?php } ?>
			<?php } ?>
			<a href="<?php echo $pageUrl . min($totalPage, $page + 1); ?>">下一页</a>
			<a href="<?php echo $pageUrl . $totalPage; ?>">尾页</a>&nbsp;&nbsp;跳转
			<input type="text" id="skip" value="" onkeyup="this.value=this.value.replace(/[^\d]+/,'')" style="width:40px"/>
			&nbsp;&nbsp;
			<input type="button" value="确 定" class="btn" onclick="location.href='<?php echo $pageUrl; ?>'+document.getElementById('skip').value;"/>
		</div>
	</div>
<?php endif; ?>
</div>
<script>
function editUniqname(id){
	var span = document.getElementById('uniqname_' + id);
	if(!span || span.getAttribute('data-editing') === '1') return;
	var oldVal = span.textContent;
	span.setAttribute('data-editing', '1');
	span.textContent = '';
	var input = document.createElement('input');
	input.type = 'text';
	input.value = oldVal;
	input.maxLength = 100;
	input.style.width = '130px';
	input.style.height = '22px';
	input.style.boxSizing = 'border-box';
	input.style.padding = '0 4px';
	span.appendChild(input);
	input.focus();
	try { input.setSelectionRange(input.value.length, input.value.length); } catch(e) {}
	var done = false;
	function finish(val){
		done = true;
		span.removeAttribute('data-editing');
		span.textContent = val;
	}
	function save(){
		if(done) return;
		var val = input.value.replace(/^\s+|\s+$/g, '');
		if(val === ''){ alert('防重名不能为空！'); input.focus(); return; }
		if(val === oldVal){ finish(oldVal); return; }
		done = true;
		var tk = document.querySelector('meta[name="csrf-token"]');
		var body = new URLSearchParams();
		body.append('postaction', 'ajax_update_uniqname');
		body.append('id', id);
		body.append('uniqname', val);
		fetch('admin_credits.php', {
			method: 'POST',
			headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-CSRF-Token': tk ? tk.content : ''},
			body: body.toString()
		}).then(function(r){ return r.json(); }).then(function(res){
			if(res && res.code === 0){
				finish(res.uniqname);
			}else{
				alert((res && res.msg) ? res.msg : '修改失败！');
				done = false;
				input.focus();
				try { input.setSelectionRange(input.value.length, input.value.length); } catch(e) {}
			}
		}).catch(function(){
			alert('请求失败，请重试！');
			done = false;
			input.focus();
			try { input.setSelectionRange(input.value.length, input.value.length); } catch(e) {}
		});
	}
	input.addEventListener('keydown', function(e){
		if(e.key === 'Enter' || e.keyCode === 13){ e.preventDefault(); save(); }
		else if(e.key === 'Escape' || e.keyCode === 27){ e.preventDefault(); finish(oldVal); }
	});
	input.addEventListener('blur', function(){ if(!done) save(); });
}
function batchDelete(){
	var checked = document.querySelectorAll('input[name="ids[]"]:checked');
	if(checked.length === 0){ alert('请选择要删除的记录！'); return; }
	if(!confirm('确定删除选中的 ' + checked.length + ' 条记录吗？')) return;
	var box = document.getElementById('batchIds');
	box.innerHTML = '';
	for(var i=0;i<checked.length;i++){
		var h = document.createElement('input');
		h.type = 'hidden';
		h.name = 'ids[]';
		h.value = checked[i].value;
		box.appendChild(h);
	}
	document.getElementById('batchForm').submit();
}
</script>
<?php viewFoot(); ?>
</body>
</html>

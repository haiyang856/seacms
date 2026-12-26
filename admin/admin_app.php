<?php
header('Content-Type:text/html;charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
require_once(dirname(__FILE__) . "/config.php");
CheckPurview();

function app_cfg_defaults()
{
	return array(
		'app_open'          => 'off',
		'app_open_tv'       => 'off',
		'app_pwa_app'       => 'on',
		'app_pwa_site'      => 'off',
		'app_pwa_gap'       => '168',
		'app_name'          => '影视大全',
		'app_url'           => '',
		'app_url_tv'        => '',
		'app_icon'          => '/app/mobile/icons/icon-192.png',
		'app_name_tv'       => '影视大全',
		'app_icon_tv'       => '/app/mobile/icons/icon-192.png',
		'app_splash_image'  => '/pic/slide/splash.jpg',
		'app_splash_link'   => '#/',
		'app_splash_duration' => '5',
		'app_splash_gap'    => '2',
		'app_splash_countdown' => 'on',
		'app_splash_close'  => 'on',
		'app_splash_tv_image'  => '',
		'app_splash_tv_link'   => '#/',
		'app_splash_tv_duration' => '5',
		'app_splash_tv_gap'    => '2',
		'app_splash_tv_countdown' => 'on',
		'app_splash_tv_close'  => 'on',
		'app_about_html'      => '',
		'app_about_tv_html'   => '',
		'app_notice_html'     => '',
		'app_notice_gap'      => '24',
		'app_notice_close'    => '我知道了',
		'app_notice_tv_html'  => '',
		'app_notice_tv_gap'   => '24',
		'app_notice_tv_close' => '我知道了',
	);
}

function app_cfg_file()
{
	return dirname(__FILE__) . '/../data/admin/app.php';
}

function app_cfg_read()
{
	$cfg = app_cfg_defaults();
	$file = app_cfg_file();
	if (file_exists($file)) {
		include($file);
		foreach (array_keys($cfg) as $key) {
			if (isset($$key) && is_scalar($$key)) {
				$cfg[$key] = (string)$$key;
			}
		}
	}
	return $cfg;
}

function app_cfg_clean_text($value, $max = 60)
{
	$value = trim(strip_tags((string)$value));
	return mb_substr($value, 0, $max, 'UTF-8');
}

function app_cfg_clean_url($value)
{
	$value = trim((string)$value);
	if ($value === '') {
		return '';
	}
	if (preg_match('#^(https?:)?//#i', $value) || $value[0] === '/') {
		return $value;
	}
	return '';
}

function app_cfg_clean_link($value)
{
	$value = trim((string)$value);
	if ($value === '') {
		return '';
	}
	if ($value[0] === '#' || $value[0] === '/') {
		return $value;
	}
	if (preg_match('#^https?://#i', $value)) {
		return $value;
	}
	return '';
}

function app_cfg_clean_code($value)
{
	return trim((string)$value);
}

function app_cfg_clean_html($value)
{
	return mb_substr(trim((string)$value), 0, 20000, 'UTF-8');
}

// 读取一组开屏配置（手机端前缀 app_splash_，TV 端前缀 app_splash_tv_）。
function app_cfg_post_splash($post, $prefix, $old)
{
	$duration = isset($post[$prefix . 'duration']) ? (int)$post[$prefix . 'duration'] : (int)$old[$prefix . 'duration'];
	if ($duration < 1 || $duration > 30) {
		$duration = 5;
	}
	$gap = isset($post[$prefix . 'gap']) ? (int)$post[$prefix . 'gap'] : (int)$old[$prefix . 'gap'];
	if ($gap < 0 || $gap > 720) {
		$gap = 2;
	}
	return array(
		'image'     => isset($post[$prefix . 'image']) ? app_cfg_clean_url($post[$prefix . 'image']) : $old[$prefix . 'image'],
		'link'      => isset($post[$prefix . 'link']) ? app_cfg_clean_link($post[$prefix . 'link']) : $old[$prefix . 'link'],
		'duration'  => (string)$duration,
		'gap'       => (string)$gap,
		'countdown' => isset($post[$prefix . 'countdown']) ? ($post[$prefix . 'countdown'] === 'on' ? 'on' : 'off') : $old[$prefix . 'countdown'],
		'close'     => isset($post[$prefix . 'close']) ? ($post[$prefix . 'close'] === 'on' ? 'on' : 'off') : $old[$prefix . 'close'],
	);
}

// 读取一组通知配置（手机端前缀 app_notice_，TV 端前缀 app_notice_tv_）。
function app_cfg_post_notice($post, $prefix, $old)
{
	$gap = isset($post[$prefix . 'gap']) ? (int)$post[$prefix . 'gap'] : (int)$old[$prefix . 'gap'];
	if ($gap < 0 || $gap > 8760) {
		$gap = 24;
	}
	$close = isset($post[$prefix . 'close']) ? app_cfg_clean_text($post[$prefix . 'close'], 12) : $old[$prefix . 'close'];
	if ($close === '') {
		$close = '我知道了';
	}
	return array(
		'html'  => isset($post[$prefix . 'html']) ? app_cfg_clean_html($post[$prefix . 'html']) : $old[$prefix . 'html'],
		'gap'   => (string)$gap,
		'close' => $close,
	);
}

// 输出单个平台的开屏配置卡片（手机端 / TV 端共用同一套字段结构）。
function appcfg_splash_card($group, $cfg)
{
	$prefix = $group['prefix'];
	?>
	<div class="appcfg-card">
		<div class="appcfg-card-head">
			<div class="appcfg-ico"><?php echo $group['icon']; ?></div>
			<div>
				<h2><?php echo $group['title']; ?></h2>
				<p><?php echo $group['desc']; ?></p>
			</div>
		</div>
		<div class="appcfg-card-body">
			<div class="appcfg-field">
				<label>开屏图片</label>
				<div class="appcfg-control">
					<div class="appcfg-upload-row">
						<input type="text" class="appcfg-input" id="<?php echo $prefix; ?>image" name="<?php echo $prefix; ?>image" value="<?php echo htmlspecialchars($cfg[$prefix . 'image'], ENT_QUOTES); ?>" placeholder="/pic/slide/splash.jpg" />
						<button type="button" class="appcfg-btn-upload" id="<?php echo $prefix; ?>image_upload">上传图片</button>
						<input type="file" id="<?php echo $prefix; ?>image_file" accept="image/*" hidden />
					</div>
					<p class="appcfg-note">支持 jpg、png、gif、webp，4MB 以内，图片保存至 uploads/app/。<?php echo $group['tip']; ?></p>
					<img class="appcfg-preview" id="<?php echo $prefix; ?>image_preview" src="<?php echo htmlspecialchars($cfg[$prefix . 'image'], ENT_QUOTES); ?>" alt=""<?php if ($cfg[$prefix . 'image'] === '') echo ' style="display:none"'; ?> />
				</div>
			</div>
			<div class="appcfg-field">
				<label>点击跳转</label>
				<div class="appcfg-control">
					<input type="text" class="appcfg-input" name="<?php echo $prefix; ?>link" value="<?php echo htmlspecialchars($cfg[$prefix . 'link'], ENT_QUOTES); ?>" />
					<p class="appcfg-note">支持 APP 内部路径（以 / 或 # 开头）或 http(s) 外链，留空则图片不可点击。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>展示时长</label>
				<div class="appcfg-control">
					<input type="number" class="appcfg-input appcfg-input--sm" name="<?php echo $prefix; ?>duration" min="1" max="30" value="<?php echo htmlspecialchars($cfg[$prefix . 'duration'], ENT_QUOTES); ?>" />
					<p class="appcfg-note">单位：秒，范围 1-30，到达时长后自动关闭。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>重复显示周期</label>
				<div class="appcfg-control">
					<input type="number" class="appcfg-input appcfg-input--sm" name="<?php echo $prefix; ?>gap" min="0" max="720" value="<?php echo htmlspecialchars($cfg[$prefix . 'gap'], ENT_QUOTES); ?>" />
					<p class="appcfg-note">单位：小时，范围 0-720；0 表示每次打开都显示。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>显示倒计时</label>
				<div class="appcfg-control">
					<label class="appcfg-radio"><input type="radio" class="radio" name="<?php echo $prefix; ?>countdown" value="on"<?php if ($cfg[$prefix . 'countdown'] === 'on') echo ' checked'; ?> /> 显示</label>
					<label class="appcfg-radio"><input type="radio" class="radio" name="<?php echo $prefix; ?>countdown" value="off"<?php if ($cfg[$prefix . 'countdown'] === 'off') echo ' checked'; ?> /> 不显示</label>
				</div>
			</div>
			<div class="appcfg-field">
				<label>显示关闭按钮</label>
				<div class="appcfg-control">
					<label class="appcfg-radio"><input type="radio" class="radio" name="<?php echo $prefix; ?>close" value="on"<?php if ($cfg[$prefix . 'close'] === 'on') echo ' checked'; ?> /> 显示</label>
					<label class="appcfg-radio"><input type="radio" class="radio" name="<?php echo $prefix; ?>close" value="off"<?php if ($cfg[$prefix . 'close'] === 'off') echo ' checked'; ?> /> 不显示</label>
					<p class="appcfg-note">选择不显示时，开屏图片仍会按展示时长自动关闭。</p>
				</div>
			</div>
		</div>
	</div>
	<?php
}

// 输出单个平台的关于内容卡片。
function appcfg_about_card($field, $cfg)
{
	$isTv = strpos($field, '_tv_') !== false;
	?>
	<div class="appcfg-card">
		<div class="appcfg-card-head">
			<div class="appcfg-ico">
				<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><line x1="12" y1="11" x2="12" y2="16"/><line x1="12" y1="8" x2="12" y2="8.01"/></svg>
			</div>
			<div>
				<h2><?php echo $isTv ? 'TV 端关于内容' : '手机端关于内容'; ?></h2>
				<p><?php echo $isTv ? 'TV「设置 → 关于影视 TV」中的内容，支持 HTML' : '手机端「我的」页面点击「关于」时弹出的内容，支持 HTML'; ?></p>
			</div>
		</div>
		<div class="appcfg-card-body">
			<div class="appcfg-field">
				<label>关于内容</label>
				<div class="appcfg-control">
					<textarea class="appcfg-textarea" name="<?php echo $field; ?>" style="height:124px"><?php echo htmlspecialchars($cfg[$field], ENT_QUOTES); ?></textarea>
					<p class="appcfg-note"><?php echo $isTv ? '支持 HTML 标签；留空时 TV 显示内置说明。' : '支持 HTML 标签，可填写应用介绍、版本说明、联系方式等；留空时显示「暂无内容」。'; ?></p>
				</div>
			</div>
		</div>
	</div>
	<?php
}

// 输出单个平台的通知信息卡片（手机端前缀 app_notice_，TV 端前缀 app_notice_tv_）。
function appcfg_notice_card($prefix, $cfg)
{
	$isTv = strpos($prefix, '_tv_') !== false;
	?>
	<div class="appcfg-card">
		<div class="appcfg-card-head">
			<div class="appcfg-ico">
				<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 8-3 8h18s-3-1-3-8"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
			</div>
			<div>
				<h2><?php echo $isTv ? 'TV 端通知信息' : '手机端通知信息'; ?></h2>
				<p>本端进入时弹出的通知窗口，支持 HTML，可按周期重复显示</p>
			</div>
		</div>
		<div class="appcfg-card-body">
			<div class="appcfg-field">
				<label>通知内容</label>
				<div class="appcfg-control">
					<textarea class="appcfg-textarea" name="<?php echo $prefix; ?>html" style="height:110px"><?php echo htmlspecialchars($cfg[$prefix . 'html'], ENT_QUOTES); ?></textarea>
					<p class="appcfg-note">支持 HTML 标签，留空则不弹窗。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>显示周期</label>
				<div class="appcfg-control">
					<input type="number" class="appcfg-input appcfg-input--sm" name="<?php echo $prefix; ?>gap" min="0" max="8760" value="<?php echo htmlspecialchars($cfg[$prefix . 'gap'], ENT_QUOTES); ?>" />
					<p class="appcfg-note">单位：小时，范围 0-8760；0 表示每次进入都弹窗，默认 24 小时。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>关闭按钮文字</label>
				<div class="appcfg-control">
					<input type="text" class="appcfg-input appcfg-input--sm" name="<?php echo $prefix; ?>close" value="<?php echo htmlspecialchars($cfg[$prefix . 'close'], ENT_QUOTES); ?>" maxlength="12" placeholder="我知道了" />
					<p class="appcfg-note">最多 12 个字，留空则使用「我知道了」。</p>
				</div>
			</div>
		</div>
	</div>
	<?php
}

if ($action === 'upload') {
	header('Content-Type: application/json; charset=utf-8');
	$field = isset($_POST['field']) ? (string)$_POST['field'] : '';
	if (!in_array($field, array('app_icon', 'app_icon_tv', 'app_splash_image', 'app_splash_tv_image'), true)) {
		echo json_encode(array('code' => 400, 'msg' => '非法的上传字段'), JSON_UNESCAPED_UNICODE);
		exit;
	}
	if (!isset($_FILES['file']) || !is_array($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
		echo json_encode(array('code' => 400, 'msg' => '请选择要上传的图片'), JSON_UNESCAPED_UNICODE);
		exit;
	}
	$file = $_FILES['file'];
	if ($file['size'] <= 0 || $file['size'] > 4 * 1024 * 1024) {
		echo json_encode(array('code' => 400, 'msg' => '图片大小需在 4MB 以内'), JSON_UNESCAPED_UNICODE);
		exit;
	}
	$info = @getimagesize($file['tmp_name']);
	$extMap = array(IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp');
	if (!$info || !isset($extMap[$info[2]])) {
		echo json_encode(array('code' => 400, 'msg' => '仅支持 jpg、png、gif、webp 图片'), JSON_UNESCAPED_UNICODE);
		exit;
	}
	$subDir = 'uploads/app/';
	$absDir = dirname(__FILE__) . '/../' . $subDir;
	if (!is_dir($absDir) && !@mkdir($absDir, 0755, true)) {
		echo json_encode(array('code' => 500, 'msg' => '上传目录创建失败，请检查 uploads 目录权限'), JSON_UNESCAPED_UNICODE);
		exit;
	}
	$fileName = date('YmdHis') . mt_rand(1000, 9999) . '.' . $extMap[$info[2]];
	if (!@move_uploaded_file($file['tmp_name'], $absDir . $fileName)) {
		echo json_encode(array('code' => 500, 'msg' => '图片上传失败，请检查目录权限'), JSON_UNESCAPED_UNICODE);
		exit;
	}
	echo json_encode(array('code' => 200, 'msg' => '上传成功', 'url' => '/' . $subDir . $fileName), JSON_UNESCAPED_UNICODE);
	exit;
}

if ($action === 'save') {
	admin_csrf_check();
	$old = app_cfg_read();
	$cfg = $old;

	$cfg['app_open']     = isset($_POST['app_open']) ? ($_POST['app_open'] === 'off' ? 'off' : 'on') : $old['app_open'];
	$cfg['app_open_tv']  = isset($_POST['app_open_tv']) ? ($_POST['app_open_tv'] === 'on' ? 'on' : 'off') : $old['app_open_tv'];
	$cfg['app_pwa_app']  = isset($_POST['app_pwa_app']) ? ($_POST['app_pwa_app'] === 'off' ? 'off' : 'on') : $old['app_pwa_app'];
	$cfg['app_pwa_site'] = isset($_POST['app_pwa_site']) ? ($_POST['app_pwa_site'] === 'on' ? 'on' : 'off') : $old['app_pwa_site'];
	$pwaGap = isset($_POST['app_pwa_gap']) ? (int)$_POST['app_pwa_gap'] : (int)$old['app_pwa_gap'];
	if ($pwaGap < 0 || $pwaGap > 8760) {
		$pwaGap = 168;
	}
	$cfg['app_pwa_gap'] = (string)$pwaGap;
	$cfg['app_name']     = isset($_POST['app_name']) ? app_cfg_clean_text($_POST['app_name'], 30) : $old['app_name'];
	if ($cfg['app_name'] === '') {
		$cfg['app_name'] = '影视大全';
	}
	$cfg['app_name_tv']  = isset($_POST['app_name_tv']) ? app_cfg_clean_text($_POST['app_name_tv'], 30) : $old['app_name_tv'];
	if ($cfg['app_name_tv'] === '') {
		$cfg['app_name_tv'] = '影视大全';
	}
	$cfg['app_url']          = isset($_POST['app_url']) ? app_cfg_clean_url($_POST['app_url']) : $old['app_url'];
	$cfg['app_url_tv']       = isset($_POST['app_url_tv']) ? app_cfg_clean_url($_POST['app_url_tv']) : $old['app_url_tv'];
	$cfg['app_icon']         = isset($_POST['app_icon']) ? app_cfg_clean_url($_POST['app_icon']) : $old['app_icon'];
	$cfg['app_icon_tv']      = isset($_POST['app_icon_tv']) ? app_cfg_clean_url($_POST['app_icon_tv']) : $old['app_icon_tv'];
	$splash = app_cfg_post_splash($_POST, 'app_splash_', $old);
	foreach ($splash as $key => $value) {
		$cfg['app_splash_' . $key] = $value;
	}
	$splashTv = app_cfg_post_splash($_POST, 'app_splash_tv_', $old);
	foreach ($splashTv as $key => $value) {
		$cfg['app_splash_tv_' . $key] = $value;
	}
	$cfg['app_about_html']      = isset($_POST['app_about_html']) ? app_cfg_clean_html($_POST['app_about_html']) : $old['app_about_html'];
	$cfg['app_about_tv_html']   = isset($_POST['app_about_tv_html']) ? app_cfg_clean_html($_POST['app_about_tv_html']) : $old['app_about_tv_html'];
	$notice = app_cfg_post_notice($_POST, 'app_notice_', $old);
	foreach ($notice as $key => $value) {
		$cfg['app_notice_' . $key] = $value;
	}
	$noticeTv = app_cfg_post_notice($_POST, 'app_notice_tv_', $old);
	foreach ($noticeTv as $key => $value) {
		$cfg['app_notice_tv_' . $key] = $value;
	}

	$str = '<?php  ';
	foreach ($cfg as $key => $value) {
		$str .= '$' . $key . ' = ' . var_export($value, true) . '; ';
	}
	$str .= ' ?>';
	$fp = @fopen(app_cfg_file(), 'w');
	if (!$fp) {
		ShowMsg('保存失败，请检查 data/admin/app.php 是否可写!', 'admin_app.php');
		exit;
	}
	fwrite($fp, $str);
	fclose($fp);
	clearstatcache(true, app_cfg_file());
	if (function_exists('opcache_invalidate')) {
		@opcache_invalidate(app_cfg_file(), true);
	}
	ShowMsg('成功保存设置!', 'admin_app.php');
	exit;
}

$cfg = app_cfg_read();
$configWritable = (is_file(app_cfg_file()) && is_writable(app_cfg_file())) || (!is_file(app_cfg_file()) && is_writable(dirname(app_cfg_file())));
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>APP 配置</title>
<link href="img/style.css?v=20261213b" rel="stylesheet" type="text/css" />
<script src="js/common.js" type="text/javascript"></script>
<script src="js/main.js" type="text/javascript"></script>
<style type="text/css">
.appcfg-page{max-width:1120px;margin:0 auto;padding:10px 14px 12px;font-size:13px;line-height:1.5;color:#303133;}
.appcfg-page *{box-sizing:border-box;}
.appcfg-meta{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin:0 0 12px;}
.appcfg-meta-item{background:#fff;border:1px solid #e6e9ef;border-radius:10px;padding:10px 14px;min-height:58px;box-shadow:0 1px 2px rgba(16,24,40,.03);}
.appcfg-meta-item span{display:block;font-size:12px;color:#8a94a6;margin-bottom:4px;}
.appcfg-meta-item code{font-family:Menlo,Consolas,monospace;font-size:13px;color:#2b3a5e;word-break:break-all;}
.appcfg-meta-item em{font-style:normal;font-size:14px;font-weight:600;}
.appcfg-ok{color:#0a7d32;}
.appcfg-bad{color:#c62828;}
.appcfg-card{background:#fff;border:1px solid #e6e9ef;border-radius:10px;margin-bottom:10px;box-shadow:0 1px 2px rgba(16,24,40,.04);overflow:hidden;transition:box-shadow .2s;}
.appcfg-card:hover{box-shadow:0 2px 8px rgba(16,24,40,.06);}
.appcfg-card-head{display:flex;align-items:center;gap:10px;padding:10px 14px;border-bottom:1px solid #eef1f6;background:linear-gradient(180deg,#fbfdff,#f7fafd);}
.appcfg-ico{width:28px;height:28px;border-radius:8px;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#3b82f6,#60a5fa);color:#fff;flex-shrink:0;box-shadow:0 2px 6px rgba(59,130,246,.25);}
.appcfg-ico svg{width:15px;height:15px;}
.appcfg-card-head h2{margin:0;font-size:14px;line-height:20px;font-weight:600;color:#1f2a44;}
.appcfg-card-head p{margin:1px 0 0;font-size:12px;line-height:17px;color:#8a94a6;}
.appcfg-card-body{padding:0 14px 6px;}
.appcfg-field{display:grid;grid-template-columns:120px 1fr;gap:12px;align-items:start;padding:8px 0;border-bottom:1px dashed #eef1f6;}
.appcfg-field:last-child{border-bottom:none;padding-bottom:4px;}
.appcfg-field > label{padding-top:6px;text-align:right;color:#5b6475;font-size:13px;line-height:20px;}
.appcfg-control{min-width:0;}
.appcfg-input{width:100%;max-width:520px;height:32px;line-height:30px;padding:0 10px;border:1px solid #d8dee8;border-radius:6px;background:#fff;font-size:13px;color:#303133;font-family:inherit;transition:border-color .2s,box-shadow .2s;}
.appcfg-input--sm{max-width:120px;}
.appcfg-upload-row{display:flex;align-items:center;gap:8px;max-width:640px;}
.appcfg-upload-row .appcfg-input{flex:1;max-width:none;}
.appcfg-btn-upload{flex:0 0 auto;height:32px;padding:0 14px;border:1px solid #3b82f6;border-radius:6px;background:#fff;color:#2563eb;font-size:13px;cursor:pointer;transition:background .2s;}
.appcfg-btn-upload:hover{background:#eff6ff;}
.appcfg-btn-upload:disabled{opacity:.6;cursor:default;}
.appcfg-input:focus{outline:none;border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,.14);}
.appcfg-textarea{width:100%;max-width:560px;height:104px;padding:8px 10px;border:1px solid #d8dee8;border-radius:6px;font-family:Menlo,Consolas,monospace;font-size:13px;line-height:20px;resize:vertical;color:#303133;}
.appcfg-textarea:focus{outline:none;border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,.14);}
.appcfg-note{margin-top:4px;font-size:12px;line-height:18px;color:#8a94a6;}
.appcfg-tip{padding:8px 12px;border-radius:6px;background:#f0f7ff;border:1px solid #d6e8ff;color:#4b6a8a;font-size:12px;line-height:19px;}
.appcfg-help{margin:0 0 10px;border:1px solid #e6e9ef;border-radius:10px;background:#fff;overflow:hidden;box-shadow:0 1px 2px rgba(16,24,40,.04);}
.appcfg-help__head{display:flex;align-items:center;gap:10px;padding:10px 14px;border-bottom:1px solid #eef1f6;background:linear-gradient(180deg,#fbfdff,#f6faff);}
.appcfg-help__ico{width:24px;height:24px;border-radius:7px;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#3b82f6,#60a5fa);color:#fff;flex:0 0 auto;box-shadow:0 2px 6px rgba(59,130,246,.25);}
.appcfg-help__ico svg{width:14px;height:14px;}
.appcfg-help__head strong{display:block;font-size:14px;line-height:19px;color:#1f2a44;}
.appcfg-help__head > div > span{font-size:12px;line-height:17px;color:#8a94a6;}
.appcfg-help ul{display:grid;grid-template-columns:repeat(auto-fit,minmax(420px,1fr));gap:8px;margin:0;padding:10px 12px 12px;list-style:none;}.appcfg-help li{position:relative;float:none;width:auto;height:auto;margin:0;padding:8px 10px 8px 18px;border:1px solid #eef2f8;border-radius:7px;background:#fbfcfe;font-size:13px;line-height:20px;color:#5b6577;transition:border-color .2s,background .2s;}
.appcfg-help li::before{content:"";position:absolute;left:8px;top:16px;width:4px;height:4px;border-radius:50%;background:#3b82f6;}
.appcfg-help li:hover{border-color:#d6e4fb;background:#f5f9ff;}
.appcfg-help b{color:#1f2a44;font-weight:600;}
.appcfg-help code{padding:1px 5px;border-radius:4px;background:#eef3fa;color:#3f5b7d;font-family:Menlo,Consolas,monospace;font-size:12px;}
.appcfg-radio{display:inline-flex;align-items:center;gap:5px;margin-right:16px;padding-top:6px;font-size:13px;cursor:pointer;}
.appcfg-preview{display:block;margin-top:6px;max-width:180px;max-height:90px;border:1px solid #eef1f6;border-radius:6px;background:#f6f8fb;padding:4px;object-fit:contain;}
.appcfg-savebar{position:sticky;bottom:0;z-index:9;display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:12px;padding:10px 14px;background:rgba(255,255,255,.96);border:1px solid #e6e9ef;border-radius:10px;box-shadow:0 -2px 10px rgba(16,24,40,.07);}
.appcfg-savebar span{font-size:12px;color:#8a94a6;}
.appcfg-btn{display:inline-block;height:32px;line-height:30px;padding:0 18px;border-radius:6px;border:1px solid #3b82f6;background:#3b82f6;color:#fff;font-size:13px;font-weight:500;cursor:pointer;font-family:inherit;box-shadow:0 2px 6px rgba(59,130,246,.25);}
.appcfg-btn:hover{background:#2f6fe0;border-color:#2f6fe0;}
.appcfg-tabs{display:flex;gap:4px;max-width:420px;margin:10px 0;padding:4px;background:#eef2f7;border-radius:9px;}
.appcfg-tab{display:inline-flex;align-items:center;justify-content:center;gap:6px;flex:1;height:32px;border:none;border-radius:7px;background:transparent;color:#5b6475;font-size:13px;font-family:inherit;cursor:pointer;transition:background .2s,color .2s,box-shadow .2s;}
.appcfg-tab svg{width:15px;height:15px;opacity:.85;}
.appcfg-tab:hover{color:#2563eb;}
.appcfg-tab.is-active{background:#fff;color:#2563eb;font-weight:600;box-shadow:0 1px 3px rgba(16,24,40,.12);}
.appcfg-panel[hidden]{display:none;}
@media (max-width:900px){.appcfg-meta{grid-template-columns:repeat(2,1fr);}}
@media (max-width:640px){
  .appcfg-page{padding:10px 10px 12px;}
  .appcfg-meta{grid-template-columns:1fr;}
  .appcfg-field{grid-template-columns:1fr;gap:6px;}
  .appcfg-field > label{text-align:left;padding-top:0;}
  .appcfg-input{max-width:100%;}
  .appcfg-tabs{max-width:none;}
}
</style>
</head>
<body>
<script type="text/JavaScript">if(parent && parent.$ && parent.$('admincpnav')) parent.$('admincpnav').innerHTML='后台首页&nbsp;&raquo;&nbsp;首页&nbsp;&raquo;&nbsp;APP 配置';</script>
<div class="r_main">
<div class="r_content">
<div class="r_content_1">
<div class="appcfg-page">

	<div class="appcfg-help">
		<div class="appcfg-help__head">
			<span class="appcfg-help__ico">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><line x1="12" y1="11" x2="12" y2="16"/><line x1="12" y1="8" x2="12" y2="8.01"/></svg>
			</span>
			<div>
				<strong>使用说明</strong>
				<span>APP 配置帮助</span>
			</div>
		</div>
		<ul>
			<li><b>手机 APP 入口</b>：前台 H5 应用位于 <code>/app/mobile/</code>，请在「APP 访问网址」填写对外地址，用于打包、分享与安装跳转。</li>
			<li><b>TV 大屏入口</b>：电视端位于 <code>/app/tv/</code>，手机扫码配对页与接口位于该目录；局域网使用时请通过站点所在电脑的实际 IP 访问。</li>
			<li><b>微信公众号入口</b>：微信回调地址已迁移至 <code>/app/weixin/</code>，需同步更新微信公众平台的服务器配置。</li>
			<li><b>PWA 提示</b>：仅用于手机 APP 界面与网站前台，不影响 TV；提示按重复周期展示，已在独立窗口或打包 App 内打开时自动跳过。</li>
			<li><b>二次开发</b>：手机端 React 源文件位于 <code>app/mobile/app-src/</code>，TV 端源文件位于 <code>app/tv/tv-src/</code>；因 node_modules 包文件过大，需要自行下载复制到源文件目录。</li>
			<li><b>打包说明</b>：打包 .apk/.ipa/.hap 时请在 WebView 的 User-Agent 中追加 <b style="color:#d32f2f;">SeaApp</b> 标识。</li>
		</ul>
	</div>

	<form action="admin_app.php?action=save" method="post" id="app_form">
	<?php echo admin_csrf_field(); ?>

	<?php
	$splashGroups = array(
		'phone' => array(
			'prefix' => 'app_splash_',
			'title'  => '手机端开屏图片',
			'desc'   => '手机 APP 首页启动时展示，留空则不展示；建议使用竖版图片',
			'tip'    => '手机端建议使用竖版图片（如 1080×1920），点击跳转可指向手机端路由。',
			'icon'   => '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="2" width="14" height="20" rx="3"/><line x1="10" y1="18" x2="14" y2="18"/></svg>',
		),
		'tv' => array(
			'prefix' => 'app_splash_tv_',
			'title'  => 'TV 端开屏图片',
			'desc'   => 'TV 大屏首页启动时展示，留空则不展示；建议使用 16:9 横版图片',
			'tip'    => 'TV 端建议使用 16:9 横版图片（如 1920×1080），跳转需填写 TV 端存在的路由。',
			'icon'   => '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="13" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/></svg>',
		),
	);
	?>
	<div class="appcfg-tabs" role="tablist" aria-label="APP 端设置">
		<button type="button" class="appcfg-tab is-active" data-tab="phone" role="tab" aria-selected="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="7" y="2" width="10" height="20" rx="2"/><line x1="11" y1="18" x2="13" y2="18"/></svg><span>手机端 APP</span></button>
		<button type="button" class="appcfg-tab" data-tab="tv" role="tab" aria-selected="false"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="13" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg><span>TV 端 APP</span></button>
	</div>

	<div class="appcfg-panel" data-panel="phone">

	<div class="appcfg-card">
		<div class="appcfg-card-head">
			<div class="appcfg-ico">
				<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="2" width="14" height="20" rx="3"/><line x1="10" y1="18" x2="14" y2="18"/></svg>
			</div>
			<div>
				<h2>手机端基础设置</h2>
				<p>手机 APP 开关、名称、访问网址与图标</p>
			</div>
		</div>
		<div class="appcfg-card-body">
			<div class="appcfg-field">
				<label>APP 开关</label>
				<div class="appcfg-control">
					<label class="appcfg-radio"><input type="radio" class="radio" name="app_open" value="on"<?php if ($cfg['app_open'] === 'on') echo ' checked'; ?> /> 开启</label>
					<label class="appcfg-radio"><input type="radio" class="radio" name="app_open" value="off"<?php if ($cfg['app_open'] !== 'on') echo ' checked'; ?> /> 关闭</label>
					<p class="appcfg-note">仅控制手机 APP；关闭后手机端显示“已关闭”。两端都关闭时，除授权握手与公开配置外的接口停止提供数据。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>APP 名称</label>
				<div class="appcfg-control">
					<input type="text" class="appcfg-input" name="app_name" value="<?php echo htmlspecialchars($cfg['app_name'], ENT_QUOTES); ?>" maxlength="30" />
					<p class="appcfg-note">用于手机 APP 页面标题与安装提示，留空则使用「影视大全」。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>APP 访问网址</label>
				<div class="appcfg-control">
					<input type="text" class="appcfg-input" name="app_url" value="<?php echo htmlspecialchars($cfg['app_url'], ENT_QUOTES); ?>" placeholder="https://example.com/app/mobile/" />
					<p class="appcfg-note">APP 对外访问地址，例如 https://example.com/app/mobile/，用于打包或外部跳转；留空则使用 /app/mobile/。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>APP 图标</label>
				<div class="appcfg-control">
					<div class="appcfg-upload-row">
						<input type="text" class="appcfg-input" id="app_icon" name="app_icon" value="<?php echo htmlspecialchars($cfg['app_icon'], ENT_QUOTES); ?>" placeholder="/app/mobile/icons/icon-192.png" />
						<button type="button" class="appcfg-btn-upload" id="app_icon_upload">上传图片</button>
						<input type="file" id="app_icon_file" accept="image/*" hidden />
					</div>
					<p class="appcfg-note">用于手机 APP 安装提示与主屏幕图标，支持站内路径或完整地址，也可直接上传；图片保存至 uploads/app/。</p>
					<img class="appcfg-preview" id="app_icon_preview" src="<?php echo htmlspecialchars($cfg['app_icon'], ENT_QUOTES); ?>" alt=""<?php if ($cfg['app_icon'] === '') echo ' style="display:none"'; ?> />
				</div>
			</div>
		</div>
	</div>

	<div class="appcfg-card">
		<div class="appcfg-card-head">
			<div class="appcfg-ico">
				<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
			</div>
			<div>
				<h2>PWA 安装提示</h2>
				<p>分别控制 APP 界面与网站前台是否显示“添加到主屏幕”提示</p>
			</div>
		</div>
		<div class="appcfg-card-body">
			<div class="appcfg-field">
				<label>APP 界面提示</label>
				<div class="appcfg-control">
					<label class="appcfg-radio"><input type="radio" class="radio" name="app_pwa_app" value="on"<?php if ($cfg['app_pwa_app'] === 'on') echo ' checked'; ?> /> 开启</label>
					<label class="appcfg-radio"><input type="radio" class="radio" name="app_pwa_app" value="off"<?php if ($cfg['app_pwa_app'] === 'off') echo ' checked'; ?> /> 关闭</label>
				</div>
			</div>
			<div class="appcfg-field">
				<label>网站前台提示</label>
				<div class="appcfg-control">
					<label class="appcfg-radio"><input type="radio" class="radio" name="app_pwa_site" value="on"<?php if ($cfg['app_pwa_site'] === 'on') echo ' checked'; ?> /> 开启</label>
					<label class="appcfg-radio"><input type="radio" class="radio" name="app_pwa_site" value="off"<?php if ($cfg['app_pwa_site'] === 'off') echo ' checked'; ?> /> 关闭</label>
					<p class="appcfg-note">开启后，手机浏览器访问网站时显示安装提示。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>重复显示周期</label>
				<div class="appcfg-control">
					<input type="number" class="appcfg-input appcfg-input--sm" name="app_pwa_gap" min="0" max="8760" value="<?php echo htmlspecialchars($cfg['app_pwa_gap'], ENT_QUOTES); ?>" />
					<p class="appcfg-note">单位：小时，范围 0-8760；0 表示每次访问都提示（默认 168 小时，即 7 天）。APP 界面与网站前台共用该周期。</p>
				</div>
			</div>
			<div class="appcfg-tip">打包 APK / IPA 时，请在 WebView 的 User-Agent 中追加 <strong>SeaApp</strong> 标识。程序检测到 Capacitor / Cordova 或 UA 包含 SeaApp 时，将不再显示安装提示。</div>
		</div>
	</div>

	<?php appcfg_splash_card($splashGroups['phone'], $cfg); ?>
	<?php appcfg_about_card('app_about_html', $cfg); ?>
	<?php appcfg_notice_card('app_notice_', $cfg); ?>

	</div>

	<div class="appcfg-panel" data-panel="tv" hidden>

	<div class="appcfg-card">
		<div class="appcfg-card-head">
			<div class="appcfg-ico">
				<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="13" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/></svg>
			</div>
			<div>
				<h2>TV 端基础设置</h2>
				<p>TV 端 APP 开关、访问网址、品牌名称与图标</p>
			</div>
		</div>
		<div class="appcfg-card-body">
			<div class="appcfg-field">
				<label>APP 开关</label>
				<div class="appcfg-control">
					<label class="appcfg-radio"><input type="radio" class="radio" name="app_open_tv" value="on"<?php if ($cfg['app_open_tv'] === 'on') echo ' checked'; ?> /> 开启</label>
					<label class="appcfg-radio"><input type="radio" class="radio" name="app_open_tv" value="off"<?php if ($cfg['app_open_tv'] !== 'on') echo ' checked'; ?> /> 关闭</label>
					<p class="appcfg-note">仅控制 TV 端；关闭后 TV 显示“已关闭”。两端都关闭时，除授权握手与公开配置外的接口停止提供数据。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>APP 名称</label>
				<div class="appcfg-control">
					<input type="text" class="appcfg-input" name="app_name_tv" value="<?php echo htmlspecialchars($cfg['app_name_tv'], ENT_QUOTES); ?>" maxlength="30" />
					<p class="appcfg-note">显示在 TV 左上角品牌区与停用提示页，留空则使用「影视大全」。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>APP 访问网址</label>
				<div class="appcfg-control">
					<input type="text" class="appcfg-input" name="app_url_tv" value="<?php echo htmlspecialchars($cfg['app_url_tv'], ENT_QUOTES); ?>" placeholder="https://example.com/app/tv/" />
					<p class="appcfg-note">TV 端对外访问地址，例如 https://example.com/app/tv/，用于外链分享与跳转；留空则使用 /app/tv/。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>APP 图标</label>
				<div class="appcfg-control">
					<div class="appcfg-upload-row">
						<input type="text" class="appcfg-input" id="app_icon_tv" name="app_icon_tv" value="<?php echo htmlspecialchars($cfg['app_icon_tv'], ENT_QUOTES); ?>" placeholder="/app/mobile/icons/icon-192.png" />
						<button type="button" class="appcfg-btn-upload" id="app_icon_tv_upload">上传图片</button>
						<input type="file" id="app_icon_tv_file" accept="image/*" hidden />
					</div>
					<p class="appcfg-note">用于 TV 左上角品牌图标，支持站内路径或完整地址，也可直接上传；图片保存至 uploads/app/。</p>
					<img class="appcfg-preview" id="app_icon_tv_preview" src="<?php echo htmlspecialchars($cfg['app_icon_tv'], ENT_QUOTES); ?>" alt=""<?php if ($cfg['app_icon_tv'] === '') echo ' style="display:none"'; ?> />
				</div>
			</div>
		</div>
	</div>
	<?php appcfg_splash_card($splashGroups['tv'], $cfg); ?>
	<?php appcfg_about_card('app_about_tv_html', $cfg); ?>
	<?php appcfg_notice_card('app_notice_tv_', $cfg); ?>
	</div>

	<div class="appcfg-savebar">
		<button type="submit" class="appcfg-btn">保存设置</button>
	</div>
	</form>

</div>
</div>
</div>
</div>
<script>
(function () {
	var tokenInput = document.querySelector('#app_form input[name="csrf_token"]');
	var token = tokenInput ? tokenInput.value : '';

	var tabs = document.querySelectorAll('.appcfg-tab');
	var panels = document.querySelectorAll('.appcfg-panel');
	Array.prototype.forEach.call(tabs, function (tab) {
		tab.addEventListener('click', function () {
			var name = tab.getAttribute('data-tab');
			Array.prototype.forEach.call(tabs, function (item) {
				var active = item === tab;
				item.classList.toggle('is-active', active);
				item.setAttribute('aria-selected', active ? 'true' : 'false');
			});
			Array.prototype.forEach.call(panels, function (panel) {
				panel.hidden = panel.getAttribute('data-panel') !== name;
			});
		});
	});

	function bindUpload(field) {
		var input = document.getElementById(field);
		var file = document.getElementById(field + '_file');
		var button = document.getElementById(field + '_upload');
		var preview = document.getElementById(field + '_preview');
		if (!input || !file || !button) return;

		button.addEventListener('click', function () {
			file.click();
		});

		file.addEventListener('change', function () {
			var picked = file.files && file.files[0];
			if (!picked) return;
			if (!/^image\//.test(picked.type)) {
				alert('请选择图片文件');
				file.value = '';
				return;
			}
			if (picked.size > 4 * 1024 * 1024) {
				alert('图片大小不能超过 4MB');
				file.value = '';
				return;
			}
			var data = new FormData();
			data.append('file', picked);
			data.append('field', field);
			if (token) data.append('csrf_token', token);

			var label = button.textContent;
			button.disabled = true;
			button.textContent = '上传中...';
			fetch('admin_app.php?action=upload', {
				method: 'POST',
				body: data,
				credentials: 'same-origin'
			})
				.then(function (res) { return res.json(); })
				.then(function (res) {
					if (res && res.code === 200 && res.url) {
						input.value = res.url;
						if (preview) {
							preview.src = res.url;
							preview.style.display = '';
						}
					} else {
						alert((res && res.msg) || '上传失败');
					}
				})
				.catch(function () {
					alert('上传失败，请重试');
				})
				.finally(function () {
					button.disabled = false;
					button.textContent = label;
					file.value = '';
				});
		});
	}

	bindUpload('app_icon');
	bindUpload('app_icon_tv');
	bindUpload('app_splash_image');
	bindUpload('app_splash_tv_image');
})();
</script>
<?php viewFoot(); ?>
</body>
</html>

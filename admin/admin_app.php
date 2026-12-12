<?php
header('Content-Type:text/html;charset=utf-8');
require_once(dirname(__FILE__) . "/config.php");
CheckPurview();

function app_cfg_defaults()
{
	return array(
		'app_open'          => 'off',
		'app_pwa_app'       => 'on',
		'app_pwa_site'      => 'off',
		'app_pwa_gap'       => '168',
		'app_name'          => '影视大全',
		'app_url'           => '',
		'app_icon'          => '/app/mobile/icons/icon-192.png',
		'app_splash_image'  => '/pic/slide/splash.jpg',
		'app_splash_link'   => '#/',
		'app_splash_duration' => '5',
		'app_splash_gap'    => '2',
		'app_splash_countdown' => 'on',
		'app_splash_close'  => 'on',
		'app_ad_top_code'   => '',
		'app_ad_bottom_code' => '',
		'app_ad_play_video'   => '',
		'app_ad_play_link'    => '',
		'app_ad_play_skip'    => '5',
		'app_about_html'      => '',
		'app_notice_html'     => '',
		'app_notice_gap'      => '24',
		'app_notice_close'    => '我知道了',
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
		foreach ($cfg as $key => $old) {
			if (isset($$key)) {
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

if ($action === 'upload') {
	header('Content-Type: application/json; charset=utf-8');
	$field = isset($_POST['field']) ? (string)$_POST['field'] : '';
	if (!in_array($field, array('app_icon', 'app_splash_image'), true)) {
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
	$cfg['app_url']          = isset($_POST['app_url']) ? app_cfg_clean_url($_POST['app_url']) : $old['app_url'];
	$cfg['app_icon']         = isset($_POST['app_icon']) ? app_cfg_clean_url($_POST['app_icon']) : $old['app_icon'];
	$cfg['app_splash_image'] = isset($_POST['app_splash_image']) ? app_cfg_clean_url($_POST['app_splash_image']) : $old['app_splash_image'];
	$cfg['app_splash_link']  = isset($_POST['app_splash_link']) ? app_cfg_clean_link($_POST['app_splash_link']) : $old['app_splash_link'];
	$splashDuration = isset($_POST['app_splash_duration']) ? (int)$_POST['app_splash_duration'] : (int)$old['app_splash_duration'];
	if ($splashDuration < 1 || $splashDuration > 30) {
		$splashDuration = 5;
	}
	$cfg['app_splash_duration'] = (string)$splashDuration;
	$splashGap = isset($_POST['app_splash_gap']) ? (int)$_POST['app_splash_gap'] : (int)$old['app_splash_gap'];
	if ($splashGap < 0 || $splashGap > 720) {
		$splashGap = 2;
	}
	$cfg['app_splash_gap'] = (string)$splashGap;
	$cfg['app_splash_countdown'] = isset($_POST['app_splash_countdown']) ? ($_POST['app_splash_countdown'] === 'on' ? 'on' : 'off') : $old['app_splash_countdown'];
	$cfg['app_splash_close'] = isset($_POST['app_splash_close']) ? ($_POST['app_splash_close'] === 'on' ? 'on' : 'off') : $old['app_splash_close'];
	$cfg['app_ad_top_code']    = isset($_POST['app_ad_top_code']) ? app_cfg_clean_code($_POST['app_ad_top_code']) : $old['app_ad_top_code'];
	$cfg['app_ad_bottom_code'] = isset($_POST['app_ad_bottom_code']) ? app_cfg_clean_code($_POST['app_ad_bottom_code']) : $old['app_ad_bottom_code'];
	$cfg['app_ad_play_video']   = isset($_POST['app_ad_play_video']) ? app_cfg_clean_url($_POST['app_ad_play_video']) : $old['app_ad_play_video'];
	$cfg['app_ad_play_link']    = isset($_POST['app_ad_play_link']) ? app_cfg_clean_link($_POST['app_ad_play_link']) : $old['app_ad_play_link'];
	$cfg['app_ad_play_skip']    = isset($_POST['app_ad_play_skip']) ? max(0, min(60, (int)$_POST['app_ad_play_skip'])) : $old['app_ad_play_skip'];
	$cfg['app_about_html']      = isset($_POST['app_about_html']) ? app_cfg_clean_html($_POST['app_about_html']) : $old['app_about_html'];
	$cfg['app_notice_html']     = isset($_POST['app_notice_html']) ? app_cfg_clean_html($_POST['app_notice_html']) : $old['app_notice_html'];
	$noticeGap = isset($_POST['app_notice_gap']) ? (int)$_POST['app_notice_gap'] : (int)$old['app_notice_gap'];
	if ($noticeGap < 0 || $noticeGap > 8760) {
		$noticeGap = 24;
	}
	$cfg['app_notice_gap'] = (string)$noticeGap;
	$cfg['app_notice_close'] = isset($_POST['app_notice_close']) ? app_cfg_clean_text($_POST['app_notice_close'], 12) : $old['app_notice_close'];
	if ($cfg['app_notice_close'] === '') {
		$cfg['app_notice_close'] = '我知道了';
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
<link href="img/style.css" rel="stylesheet" type="text/css" />
<script src="js/common.js" type="text/javascript"></script>
<script src="js/main.js" type="text/javascript"></script>
<style type="text/css">
.appcfg-page{max-width:1080px;margin:0 auto;padding:16px 18px 28px;font-size:13px;color:#303133;}
.appcfg-page *{box-sizing:border-box;}
.appcfg-meta{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin:0 0 16px;}
.appcfg-meta-item{background:#fff;border:1px solid #e6e9ef;border-radius:8px;padding:11px 14px;min-height:62px;}
.appcfg-meta-item span{display:block;font-size:11px;color:#8a94a6;letter-spacing:.5px;margin-bottom:5px;}
.appcfg-meta-item code{font-family:Menlo,Consolas,monospace;font-size:12px;color:#2b3a5e;word-break:break-all;}
.appcfg-meta-item em{font-style:normal;font-size:13px;font-weight:600;}
.appcfg-ok{color:#0a7d32;}
.appcfg-bad{color:#c62828;}
.appcfg-card{background:#fff;border:1px solid #e6e9ef;border-radius:10px;margin-bottom:16px;box-shadow:0 1px 3px rgba(16,24,40,.04);overflow:hidden;}
.appcfg-card-head{display:flex;align-items:center;gap:11px;padding:13px 18px;border-bottom:1px solid #eef1f6;background:#fbfcfe;}
.appcfg-ico{width:32px;height:32px;border-radius:8px;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#3b82f6,#60a5fa);color:#fff;flex-shrink:0;}
.appcfg-card-head h2{margin:0;font-size:14px;font-weight:600;color:#1f2a44;}
.appcfg-card-head p{margin:3px 0 0;font-size:11px;color:#8a94a6;}
.appcfg-card-body{padding:4px 18px 14px;}
.appcfg-field{display:grid;grid-template-columns:150px 1fr;gap:12px;align-items:start;padding:12px 0;border-bottom:1px dashed #eef1f6;}
.appcfg-field:last-child{border-bottom:none;padding-bottom:4px;}
.appcfg-field > label{padding-top:8px;text-align:right;color:#5b6475;font-size:12px;}
.appcfg-control{min-width:0;}
.appcfg-input{width:100%;max-width:520px;height:34px;line-height:32px;padding:0 10px;border:1px solid #d8dee8;border-radius:6px;background:#fff;font-size:13px;color:#303133;font-family:inherit;transition:border-color .2s,box-shadow .2s;}
.appcfg-input--sm{max-width:120px;}
.appcfg-upload-row{display:flex;align-items:center;gap:8px;max-width:640px;}
.appcfg-upload-row .appcfg-input{flex:1;max-width:none;}
.appcfg-btn-upload{flex:0 0 auto;height:34px;padding:0 14px;border:1px solid #3b82f6;border-radius:6px;background:#fff;color:#2563eb;font-size:13px;cursor:pointer;transition:background .2s;}
.appcfg-btn-upload:hover{background:#eff6ff;}
.appcfg-btn-upload:disabled{opacity:.6;cursor:default;}
.appcfg-input:focus{outline:none;border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,.14);}
.appcfg-textarea{width:100%;max-width:560px;height:110px;padding:8px 10px;border:1px solid #d8dee8;border-radius:6px;font-family:Menlo,Consolas,monospace;font-size:12px;line-height:18px;resize:vertical;color:#303133;}
.appcfg-textarea:focus{outline:none;border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,.14);}
.appcfg-note{margin-top:5px;font-size:11px;line-height:18px;color:#8a94a6;}
.appcfg-tip{padding:10px 12px;border-radius:6px;background:#f0f7ff;border:1px solid #d6e8ff;color:#4b6a8a;font-size:12px;line-height:20px;}
.appcfg-help{margin:0 0 16px;padding:12px 16px;border:1px solid #e6e9ef;border-radius:10px;background:#fff;}
.appcfg-help__head{display:flex;align-items:baseline;gap:8px;margin-bottom:6px;}
.appcfg-help__head strong{font-size:14px;color:#303133;}
.appcfg-help__head span{font-size:12px;color:#8a94a6;}
.appcfg-help ul{margin:0;padding-left:18px;}
.appcfg-help li{font-size:12px;line-height:20px;color:#5b6577;margin:2px 0;}
.appcfg-help b{color:#303133;font-weight:600;}
.appcfg-help code{padding:1px 5px;border-radius:4px;background:#f3f5f9;color:#4b6a8a;font-family:Menlo,Consolas,monospace;font-size:11px;}
.appcfg-radio{display:inline-flex;align-items:center;gap:5px;margin-right:18px;padding-top:7px;cursor:pointer;}
.appcfg-preview{display:block;margin-top:8px;max-width:220px;max-height:120px;border:1px solid #eef1f6;border-radius:6px;background:#f6f8fb;padding:4px;object-fit:contain;}
.appcfg-savebar{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:18px;padding:12px 18px;background:#fff;border:1px solid #e6e9ef;border-radius:10px;}
.appcfg-savebar span{font-size:12px;color:#8a94a6;}
.appcfg-btn{display:inline-block;height:34px;line-height:32px;padding:0 18px;border-radius:6px;border:1px solid #3b82f6;background:#3b82f6;color:#fff;font-size:13px;cursor:pointer;font-family:inherit;}
.appcfg-btn:hover{background:#2f6fe0;border-color:#2f6fe0;}
@media (max-width:900px){.appcfg-meta{grid-template-columns:repeat(2,1fr);}}
@media (max-width:640px){
  .appcfg-page{padding:10px 10px 20px;}
  .appcfg-meta{grid-template-columns:1fr;}
  .appcfg-field{grid-template-columns:1fr;gap:6px;}
  .appcfg-field > label{text-align:left;padding-top:0;}
  .appcfg-input{max-width:100%;}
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
			<strong>使用说明</strong>
			<span>APP 配置帮助</span>
		</div>
		<ul>
			<li><b>手机 APP 入口</b>：前台 H5 应用位于 <code>/app/mobile/</code>，请在「APP 访问网址」填写对外地址，用于打包、分享与安装跳转。</li>
			<li><b>TV 大屏入口</b>：电视端位于 <code>/app/tv/</code>，手机扫码配对页与接口位于该目录；局域网使用时请通过站点所在电脑的实际 IP 访问。</li>
			<li><b>微信公众号入口</b>：微信回调地址已迁移至 <code>/app/weixin/</code>，需同步更新微信公众平台的服务器配置。</li>
			<li><b>总开关</b>：手机 APP 与 TV 同时生效。关闭后显示“已关闭”状态，除授权握手与公开配置外的接口停止返回数据。</li>
			<li><b>名称与图标</b>：同时用于手机 APP 和 TV；TV 显示在左上角品牌区与停用提示页。</li>
			<li><b>开屏与广告</b>：开屏广告、顶部/底部代码位、播放前视频广告同时适用于手机 APP 和 TV；TV 使用遥控器焦点与大屏布局。</li>
			<li><b>PWA 提示</b>：仅用于手机 APP 界面与网站前台，不影响 TV；提示按重复周期展示，已在独立窗口或打包 App 内打开时自动跳过。</li>
			<li><b>二次开发</b>：手机端 React 源文件位于 <code>app/mobile/app-src/</code>，TV 端源文件位于 <code>app/tv/tv-src/</code>；因 node_modules 包文件过大，需要自行下载复制到源文件目录。</li>
			<li><b>打包说明</b>：打包 APK/IPA 时请在 WebView 的 User-Agent 中追加 <code>SeaApp</code> 标识，并加载 APP 访问网址。</li>
		</ul>
	</div>

	<form action="admin_app.php?action=save" method="post" id="app_form">
	<?php echo admin_csrf_field(); ?>

	<div class="appcfg-card">
		<div class="appcfg-card-head">
			<div class="appcfg-ico">
				<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="2" width="14" height="20" rx="3"/><line x1="10" y1="18" x2="14" y2="18"/></svg>
			</div>
			<div>
				<h2>基础设置</h2>
				<p>控制手机 APP 与 TV 是否可用，以及双端共用的名称与图标</p>
			</div>
		</div>
		<div class="appcfg-card-body">
			<div class="appcfg-field">
				<label>APP 总开关</label>
				<div class="appcfg-control">
					<label class="appcfg-radio"><input type="radio" class="radio" name="app_open" value="on"<?php if ($cfg['app_open'] === 'on') echo ' checked'; ?> /> 开启</label>
					<label class="appcfg-radio"><input type="radio" class="radio" name="app_open" value="off"<?php if ($cfg['app_open'] === 'off') echo ' checked'; ?> /> 关闭</label>
					<p class="appcfg-note">关闭后手机 APP 与 TV 均显示“已关闭”，除授权握手与公开配置外的接口停止提供数据。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>APP 名称</label>
				<div class="appcfg-control">
					<input type="text" class="appcfg-input" name="app_name" value="<?php echo htmlspecialchars($cfg['app_name'], ENT_QUOTES); ?>" maxlength="30" />
					<p class="appcfg-note">用于手机 APP / TV 页面标题、TV 左上角名称及安装提示，留空则使用「影视大全」。</p>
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
					<p class="appcfg-note">用于手机 APP 安装提示及 TV 品牌图标，支持站内路径或完整地址，也可直接上传；图片保存至 uploads/app/。</p>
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

	<div class="appcfg-card">
		<div class="appcfg-card-head">
			<div class="appcfg-ico">
				<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
			</div>
			<div>
				<h2>开屏广告</h2>
				<p>手机 APP 与 TV 首页启动时展示，留空则不展示；TV 使用独立的重复显示记录</p>
			</div>
		</div>
		<div class="appcfg-card-body">
			<div class="appcfg-field">
				<label>广告图片</label>
				<div class="appcfg-control">
					<div class="appcfg-upload-row">
						<input type="text" class="appcfg-input" id="app_splash_image" name="app_splash_image" value="<?php echo htmlspecialchars($cfg['app_splash_image'], ENT_QUOTES); ?>" placeholder="/pic/slide/splash.jpg" />
						<button type="button" class="appcfg-btn-upload" id="app_splash_image_upload">上传图片</button>
						<input type="file" id="app_splash_image_file" accept="image/*" hidden />
					</div>
					<p class="appcfg-note">支持 jpg、png、gif、webp，4MB 以内，图片保存至 uploads/app/。</p>
					<img class="appcfg-preview" id="app_splash_image_preview" src="<?php echo htmlspecialchars($cfg['app_splash_image'], ENT_QUOTES); ?>" alt=""<?php if ($cfg['app_splash_image'] === '') echo ' style="display:none"'; ?> />
				</div>
			</div>
			<div class="appcfg-field">
				<label>点击跳转</label>
				<div class="appcfg-control">
					<input type="text" class="appcfg-input" name="app_splash_link" value="<?php echo htmlspecialchars($cfg['app_splash_link'], ENT_QUOTES); ?>" placeholder="#/" />
					<p class="appcfg-note">支持 APP 内部路径（以 / 或 # 开头）或 http(s) 外链，留空则图片不可点击。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>展示时长</label>
				<div class="appcfg-control">
					<input type="number" class="appcfg-input appcfg-input--sm" name="app_splash_duration" min="1" max="30" value="<?php echo htmlspecialchars($cfg['app_splash_duration'], ENT_QUOTES); ?>" />
					<p class="appcfg-note">单位：秒，范围 1-30，到达时长后自动关闭。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>重复显示周期</label>
				<div class="appcfg-control">
					<input type="number" class="appcfg-input appcfg-input--sm" name="app_splash_gap" min="0" max="720" value="<?php echo htmlspecialchars($cfg['app_splash_gap'], ENT_QUOTES); ?>" />
					<p class="appcfg-note">单位：小时，范围 0-720；0 表示每次打开 APP 都显示。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>显示倒计时</label>
				<div class="appcfg-control">
					<label class="appcfg-radio"><input type="radio" class="radio" name="app_splash_countdown" value="on"<?php if ($cfg['app_splash_countdown'] === 'on') echo ' checked'; ?> /> 显示</label>
					<label class="appcfg-radio"><input type="radio" class="radio" name="app_splash_countdown" value="off"<?php if ($cfg['app_splash_countdown'] === 'off') echo ' checked'; ?> /> 不显示</label>
				</div>
			</div>
			<div class="appcfg-field">
				<label>显示关闭按钮</label>
				<div class="appcfg-control">
					<label class="appcfg-radio"><input type="radio" class="radio" name="app_splash_close" value="on"<?php if ($cfg['app_splash_close'] === 'on') echo ' checked'; ?> /> 显示</label>
					<label class="appcfg-radio"><input type="radio" class="radio" name="app_splash_close" value="off"<?php if ($cfg['app_splash_close'] === 'off') echo ' checked'; ?> /> 不显示</label>
					<p class="appcfg-note">选择不显示时，广告仍会按展示时长自动关闭。</p>
				</div>
			</div>
		</div>
	</div>

	<div class="appcfg-card">
		<div class="appcfg-card-head">
			<div class="appcfg-ico">
				<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>
			</div>
			<div>
				<h2>APP / TV 广告位</h2>
				<p>顶部、底部与播放前广告同时适用于手机 APP 和 TV，留空则不展示</p>
			</div>
		</div>
		<div class="appcfg-card-body">
			<div class="appcfg-field">
				<label>顶部广告代码</label>
				<div class="appcfg-control">
					<textarea class="appcfg-textarea" name="app_ad_top_code"><?php echo htmlspecialchars($cfg['app_ad_top_code'], ENT_QUOTES); ?></textarea>
					<p class="appcfg-note">支持 HTML / JS 广告代码，展示在手机 APP 与 TV 页面内容顶部，留空则不展示。TV 广告在独立沙箱框架中运行，不参与遥控器焦点导航。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>底部广告代码</label>
				<div class="appcfg-control">
					<textarea class="appcfg-textarea" name="app_ad_bottom_code"><?php echo htmlspecialchars($cfg['app_ad_bottom_code'], ENT_QUOTES); ?></textarea>
					<p class="appcfg-note">支持 HTML / JS 广告代码，展示在手机 APP 与 TV 页面内容底部，留空则不展示。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>播放前广告视频</label>
				<div class="appcfg-control">
					<input type="text" class="appcfg-input" name="app_ad_play_video" value="<?php echo htmlspecialchars($cfg['app_ad_play_video'], ENT_QUOTES); ?>" placeholder="https://example.com/ad.mp4" />
					<p class="appcfg-note">支持 mp4 / m3u8 视频地址，留空则不展示；TV 每集播放前展示，广告结束或跳过后才加载正片。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>播放前广告链接</label>
				<div class="appcfg-control">
					<input type="text" class="appcfg-input" name="app_ad_play_link" value="<?php echo htmlspecialchars($cfg['app_ad_play_link'], ENT_QUOTES); ?>" placeholder="#/" />
					<p class="appcfg-note">支持 APP 内部路径（以 / 或 # 开头）或 http(s) 外链。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>跳过广告时间</label>
				<div class="appcfg-control">
					<input type="number" class="appcfg-input appcfg-input--sm" name="app_ad_play_skip" min="0" max="60" value="<?php echo htmlspecialchars($cfg['app_ad_play_skip'], ENT_QUOTES); ?>" />
					<p class="appcfg-note">单位：秒，范围 0-60；设置为多少秒后可以点击「跳过广告」，0 表示广告开始即可跳过（默认 5 秒）。</p>
				</div>
			</div>
		</div>
	</div>

	<div class="appcfg-card">
		<div class="appcfg-card-head">
			<div class="appcfg-ico">
				<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><line x1="12" y1="11" x2="12" y2="16"/><line x1="12" y1="8" x2="12" y2="8.01"/></svg>
			</div>
			<div>
				<h2>关于内容</h2>
				<p>手机 APP 与 TV「我的」页面点击「关于」时弹出的内容，支持 HTML</p>
			</div>
		</div>
		<div class="appcfg-card-body">
			<div class="appcfg-field">
				<label>关于内容</label>
				<div class="appcfg-control">
					<textarea class="appcfg-textarea" name="app_about_html" style="height:170px" placeholder="&lt;p&gt;本应用为影视点播客户端，内容均来自网络公开资源。&lt;/p&gt;"><?php echo htmlspecialchars($cfg['app_about_html'], ENT_QUOTES); ?></textarea>
					<p class="appcfg-note">支持 HTML 标签，可填写应用介绍、版本说明、联系方式等；留空时手机 APP 显示「暂无内容」。</p>
				</div>
			</div>
		</div>
	</div>

	<div class="appcfg-card">
		<div class="appcfg-card-head">
			<div class="appcfg-ico">
				<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 8-3 8h18s-3-1-3-8"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
			</div>
			<div>
				<h2>通知信息</h2>
				<p>手机 APP 与 TV 进入时弹出的通知窗口，支持 HTML，可按周期重复显示</p>
			</div>
		</div>
		<div class="appcfg-card-body">
			<div class="appcfg-field">
				<label>通知内容</label>
				<div class="appcfg-control">
					<textarea class="appcfg-textarea" name="app_notice_html" style="height:140px" placeholder="&lt;p&gt;欢迎使用本应用，如有问题请前往留言板反馈。&lt;/p&gt;"><?php echo htmlspecialchars($cfg['app_notice_html'], ENT_QUOTES); ?></textarea>
					<p class="appcfg-note">支持 HTML 标签，留空则不弹窗。手机 APP 与 TV 分别记录展示时间。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>显示周期</label>
				<div class="appcfg-control">
					<input type="number" class="appcfg-input appcfg-input--sm" name="app_notice_gap" min="0" max="8760" value="<?php echo htmlspecialchars($cfg['app_notice_gap'], ENT_QUOTES); ?>" />
					<p class="appcfg-note">单位：小时，范围 0-8760；0 表示每次进入都弹窗，默认 24 小时。</p>
				</div>
			</div>
			<div class="appcfg-field">
				<label>关闭按钮文字</label>
				<div class="appcfg-control">
					<input type="text" class="appcfg-input appcfg-input--sm" name="app_notice_close" value="<?php echo htmlspecialchars($cfg['app_notice_close'], ENT_QUOTES); ?>" maxlength="12" placeholder="我知道了" />
					<p class="appcfg-note">最多 12 个字，留空则使用「我知道了」。</p>
				</div>
			</div>
		</div>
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
	bindUpload('app_splash_image');
})();
</script>
<?php viewFoot(); ?>
</body>
</html>

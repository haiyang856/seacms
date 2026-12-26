<?php
header('Content-Type:text/html;charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
require_once(dirname(__FILE__) . "/config.php");
require_once(dirname(__FILE__) . "/include/messaging_admin.inc.php");
CheckPurview();

$smsFile = sea_ROOT . '/data/admin/sms.php';

$smsKeys = array(
    'sms_enable', 'sms_provider',
    'sms_aliyun_ak', 'sms_aliyun_sk', 'sms_aliyun_sign', 'sms_aliyun_region',
    'sms_aliyun_tpl_register', 'sms_aliyun_tpl_findpwd', 'sms_aliyun_tpl_notify',
    'sms_tencent_secretid', 'sms_tencent_secretkey', 'sms_tencent_sdkappid', 'sms_tencent_sign', 'sms_tencent_region',
    'sms_tencent_tpl_register', 'sms_tencent_tpl_findpwd', 'sms_tencent_tpl_notify',
    'sms_notify_params', 'sms_test_phone',
);

if ($action == 'set') {
    $kv = array();
    foreach ($smsKeys as $key) {
        $kv[$key] = isset($_POST[$key]) ? trim(stripslashes((string)$_POST[$key])) : '';
    }
    $kv['sms_enable'] = (isset($_POST['sms_enable']) && $_POST['sms_enable'] === '1') ? '1' : '0';
    if (!in_array($kv['sms_provider'], array('aliyun', 'tencent'), true)) {
        $kv['sms_provider'] = 'aliyun';
    }
    if ($kv['sms_notify_params'] !== '') {
        $decoded = json_decode($kv['sms_notify_params'], true);
        if (!is_array($decoded)) {
            ShowMsg('通知模板变量必须是 JSON 数组，例如 ["name","time"]', '-1');
            exit();
        }
        $kv['sms_notify_params'] = json_encode(array_values($decoded), JSON_UNESCAPED_UNICODE);
    }
    $ok1 = admin_save_config($smsFile, $kv);
    $ok2 = admin_msg_switch_save('sms', $_POST);
    if ($ok1 && $ok2) {
        ShowMsg('成功保存设置!', 'admin_sms.php');
    } else {
        ShowMsg('保存失败，请检查 data/admin 目录写入权限', '-1');
    }
    exit;
}

if ($action == 'test') {
    require_once(sea_ROOT . '/include/messaging/sms.php');
    $phone = isset($_POST['test_phone']) ? trim(stripslashes((string)$_POST['test_phone'])) : '';
    $res = sms_send($phone, 'register', array('code' => '123456'));
    if ($res['ok']) {
        ShowMsg('测试短信已发送，请查收（模板变量 code=123456）', 'admin_sms.php');
    } else {
        ShowMsg('发送失败：' . htmlspecialchars($res['msg'], ENT_QUOTES, 'UTF-8'), '-1');
    }
    exit;
}

function sms_val($key, $default = '')
{
    return htmlspecialchars((string)msg_cfg($key, $default), ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<title>短信服务设置</title>
<link href="img/style.css" rel="stylesheet" type="text/css" />
<script src="js/common.js" type="text/javascript"></script>
<script src="js/main.js" type="text/javascript"></script>
</head>
<body>
<script type="text/JavaScript">if(parent.$('admincpnav')) parent.$('admincpnav').innerHTML='后台首页&nbsp;&raquo;&nbsp;系统&nbsp;&raquo;&nbsp;短信服务设置';</script>
<div class="r_main">
  <div class="r_content">
    <div class="r_content_1">
<form action="admin_sms.php?action=set" method="post">
<table width="100%" border="0" cellpadding="0" cellspacing="0" class="tb_style">
<tbody>
<tr class="thead"><td colspan="5" class="td_title">短信服务设置</td></tr>
<tr><td align="left" height="30" class="td_border">
<label><input type="checkbox" name="sms_enable" value="1" <?php echo msg_sms_enabled() ? 'checked="checked"' : ''; ?>> 启用短信服务</label>
 * 关闭后前台短信验证码与后台通知均不可用
</td></tr>
<tr><td align="left" height="30" class="td_border">
短信服务商：
<select name="sms_provider">
<option value="aliyun" <?php echo msg_cfg('sms_provider', 'aliyun') === 'aliyun' ? 'selected="selected"' : ''; ?>>阿里云</option>
<option value="tencent" <?php echo msg_cfg('sms_provider', 'aliyun') === 'tencent' ? 'selected="selected"' : ''; ?>>腾讯云</option>
</select>
 * 切换服务商不会清空另一家的参数
</td></tr>

<tr class="thead"><td colspan="5" class="td_title">阿里云短信</td></tr>
<tr><td align="left" height="30" class="td_border">AccessKeyId：<input name="sms_aliyun_ak" size="46" value="<?php echo sms_val('sms_aliyun_ak'); ?>"> * 建议使用仅授权短信服务的子账号</td></tr>
<tr><td align="left" height="30" class="td_border">AccessKeySecret：<input name="sms_aliyun_sk" size="46" value="<?php echo sms_val('sms_aliyun_sk'); ?>"></td></tr>
<tr><td align="left" height="30" class="td_border">短信签名：<input name="sms_aliyun_sign" size="30" value="<?php echo sms_val('sms_aliyun_sign'); ?>"> * 需与阿里云审核通过的签名完全一致</td></tr>
<tr><td align="left" height="30" class="td_border">地域：<input name="sms_aliyun_region" size="20" value="<?php echo sms_val('sms_aliyun_region', 'cn-hangzhou'); ?>"> * 默认 cn-hangzhou</td></tr>
<tr><td align="left" height="30" class="td_border">注册验证码模板：<input name="sms_aliyun_tpl_register" size="24" value="<?php echo sms_val('sms_aliyun_tpl_register'); ?>"> * 模板变量：code</td></tr>
<tr><td align="left" height="30" class="td_border">找回密码模板：<input name="sms_aliyun_tpl_findpwd" size="24" value="<?php echo sms_val('sms_aliyun_tpl_findpwd'); ?>"> * 模板变量：code</td></tr>
<tr><td align="left" height="30" class="td_border">通知模板：<input name="sms_aliyun_tpl_notify" size="24" value="<?php echo sms_val('sms_aliyun_tpl_notify'); ?>"> * 模板变量见下方「通知变量名」</td></tr>

<tr class="thead"><td colspan="5" class="td_title">腾讯云短信</td></tr>
<tr><td align="left" height="30" class="td_border">SecretId：<input name="sms_tencent_secretid" size="46" value="<?php echo sms_val('sms_tencent_secretid'); ?>"></td></tr>
<tr><td align="left" height="30" class="td_border">SecretKey：<input name="sms_tencent_secretkey" size="46" value="<?php echo sms_val('sms_tencent_secretkey'); ?>"></td></tr>
<tr><td align="left" height="30" class="td_border">SdkAppId：<input name="sms_tencent_sdkappid" size="20" value="<?php echo sms_val('sms_tencent_sdkappid'); ?>"></td></tr>
<tr><td align="left" height="30" class="td_border">短信签名：<input name="sms_tencent_sign" size="30" value="<?php echo sms_val('sms_tencent_sign'); ?>"></td></tr>
<tr><td align="left" height="30" class="td_border">地域：<input name="sms_tencent_region" size="20" value="<?php echo sms_val('sms_tencent_region', 'ap-guangzhou'); ?>"> * 默认 ap-guangzhou</td></tr>
<tr><td align="left" height="30" class="td_border">注册验证码模板：<input name="sms_tencent_tpl_register" size="24" value="<?php echo sms_val('sms_tencent_tpl_register'); ?>"> * 模板变量：code</td></tr>
<tr><td align="left" height="30" class="td_border">找回密码模板：<input name="sms_tencent_tpl_findpwd" size="24" value="<?php echo sms_val('sms_tencent_tpl_findpwd'); ?>"> * 模板变量：code</td></tr>
<tr><td align="left" height="30" class="td_border">通知模板：<input name="sms_tencent_tpl_notify" size="24" value="<?php echo sms_val('sms_tencent_tpl_notify'); ?>"> * 变量按顺序对应</td></tr>

<tr class="thead"><td colspan="5" class="td_title">通知变量</td></tr>
<tr><td align="left" height="30" class="td_border">通知变量名（JSON 数组）：<input name="sms_notify_params" size="46" value="<?php echo sms_val('sms_notify_params'); ?>"> * 例如 ["name","time"]，与模板占位符一一对应</td></tr>

<?php admin_msg_switch_form('sms'); ?>

<tr><td align="left" height="30" class="td_border">
<input type="submit" value="确 认" class="btn">
&nbsp;&nbsp;<input type="button" value="发送自定义短信通知" class="btn" onclick="location.href='admin_sms_notify.php';">
</td></tr>
</tbody>
</table>
</form>

<form action="admin_sms.php?action=test" method="post" style="margin-top:12px;">
<table width="100%" border="0" cellpadding="0" cellspacing="0" class="tb_style">
<tbody>
<tr class="thead"><td colspan="5" class="td_title">发送测试</td></tr>
<tr><td align="left" height="30" class="td_border">
手机号：<input name="test_phone" size="20" value="<?php echo sms_val('sms_test_phone'); ?>">
<input type="submit" value="发送测试短信" class="btn">
 * 使用已保存的「注册验证码」模板，变量 code=123456；请先保存配置
</td></tr>
</tbody>
</table>
</form>
    </div>
  </div>
</div>
</body>
</html>

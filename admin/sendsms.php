<?php
/**
 * 会员单发短信（独立页面，模板 ID 每次填写，不占用短信服务的通知模板）
 */
header('Content-Type:text/html;charset=utf-8');
require_once(dirname(__FILE__) . "/config.php");
require_once(sea_ROOT . '/include/messaging/sms.php');
CheckPurview();

$ac = isset($_GET['ac']) ? $_GET['ac'] : '';
$uid = isset($_GET['uid']) ? intval($_GET['uid']) : 0;

if ($ac === 'post') {
    $uid = isset($_POST['uid']) ? intval($_POST['uid']) : 0;
    $tpl = isset($_POST['tpl']) ? trim(stripslashes((string)$_POST['tpl'])) : '';
    $varsRaw = isset($_POST['vars']) ? trim(stripslashes((string)$_POST['vars'])) : '';

    $row = $dsql->GetOne("SELECT id,username,phone FROM sea_member WHERE id=$uid");
    if (!is_array($row)) {
        ShowMsg('会员不存在', 'admin_memberslist.php');
        exit();
    }
    if (empty($row['phone']) || !preg_match('/^1[3-9]\d{9}$/', $row['phone'])) {
        ShowMsg('该会员未绑定有效手机号', '-1');
        exit();
    }
    if ($tpl === '') {
        ShowMsg('请填写短信模板 ID', '-1');
        exit();
    }
    $params = array();
    if ($varsRaw !== '') {
        $lines = preg_split('/\r\n|\r|\n/', $varsRaw);
        $i = 0;
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $i++;
            $pos = strpos($line, '=');
            if ($pos === false) {
                $params['p' . $i] = $line;
            } else {
                $key = trim(substr($line, 0, $pos));
                $params[$key !== '' ? $key : ('p' . $i)] = trim(substr($line, $pos + 1));
            }
        }
    }
    $res = sms_send_with_template($row['phone'], $tpl, $params);
    if ($res['ok']) {
        ShowMsg('短信发送成功！', 'sendsms.php?uid=' . $uid);
    } else {
        ShowMsg('短信发送失败：' . htmlspecialchars($res['msg'], ENT_QUOTES, 'UTF-8'), '-1');
    }
    exit();
}

$row = $dsql->GetOne("SELECT id,username,phone FROM sea_member WHERE id=$uid");
if (!is_array($row)) {
    ShowMsg('会员不存在', 'admin_memberslist.php');
    exit();
}
$phone = trim((string)$row['phone']);
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<title>发送短信</title>
<link href="img/style.css" rel="stylesheet" type="text/css" />
<script src="js/common.js" type="text/javascript"></script>
<script src="js/main.js" type="text/javascript"></script>
</head>
<body>
<script type="text/JavaScript">if(parent.$('admincpnav')) parent.$('admincpnav').innerHTML='后台首页&nbsp;&raquo;&nbsp;用户&nbsp;&raquo;&nbsp;发送短信';</script>
<div class="r_main">
  <div class="r_content">
    <div class="r_content_1">
<form action="?ac=post" method="post">
<input type="hidden" name="uid" value="<?php echo intval($row['id']); ?>" />
<table width="100%" border="0" cellpadding="0" cellspacing="0" class="tb_style">
<tbody>
<tr class="thead"><td colspan="5" class="td_title">发送短信</td></tr>
<tr><td width="80%" align="left" height="30" class="td_border">
用户账户：<input type="text" value="<?php echo htmlspecialchars($row['username'], ENT_QUOTES, 'UTF-8'); ?>" style="width:300px;" readonly="readonly" />
</td></tr>
<tr><td width="80%" align="left" height="30" class="td_border">
手机号：<input type="text" value="<?php echo htmlspecialchars($phone, ENT_QUOTES, 'UTF-8'); ?>" style="width:300px;" readonly="readonly" />
<?php if ($phone === '') { echo '<span style="color:#c00;">未绑定手机号，无法发送</span>'; } ?>
</td></tr>
<tr><td width="80%" align="left" height="30" class="td_border">
模板 ID：<input type="text" name="tpl" value="" style="width:300px;" placeholder="填写短信模板 ID" />
</td></tr>
<tr><td width="80%" align="left" class="td_border">
模板变量（每行一个，格式 <b>变量名=值</b>，无变量可留空）：<br />
<textarea name="vars" style="width:600px; height:100px;" placeholder="name=张三&#10;time=2026-11-27"></textarea>
</td></tr>
<tr><td width="10%" align="left" height="30" class="td_border">
<input type="submit" value="发 送" class="btn" <?php echo $phone === '' ? 'disabled="disabled"' : ''; ?> />
&nbsp;&nbsp;<input type="button" value="返 回" class="btn" onclick="location.href='admin_memberslist.php';" />
</td></tr>
<tr><td width="90%" align="left" height="30" class="td_border">
* 使用「短信服务」中已配置的服务商、签名与密钥；模板 ID 在此单独填写，与短信通知模板互不影响。<br />
* 腾讯云按变量行顺序传参，阿里云按变量名传参。
</td></tr>
</tbody></table>
</form>
    </div>
  </div>
</div>
<?php viewFoot(); ?>
</body>
</html>

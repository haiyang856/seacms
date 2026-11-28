<?php
header('Content-Type:text/html;charset=utf-8');
require_once(dirname(__FILE__) . "/config.php");
require_once(dirname(__FILE__) . "/include/messaging_admin.inc.php");
CheckPurview();

$preUid = isset($_GET['uid']) ? intval($_GET['uid']) : 0;

$groups = array();
$dsql->Execute('sms_notify_groups', "SELECT gid,gname FROM sea_member_group ORDER BY gid ASC");
while ($group = $dsql->GetArray('sms_notify_groups')) {
    $groups[] = $group;
}

$notifyNames = array();
$rawNames = trim((string)msg_cfg('sms_notify_params'));
if ($rawNames !== '') {
    $decoded = json_decode($rawNames, true);
    if (is_array($decoded)) {
        $notifyNames = array_values($decoded);
    }
}

$summary = '';
if ($action == 'send') {
    require_once(sea_ROOT . '/include/messaging/sms.php');

    $isAjax = isset($_POST['ajax']) && $_POST['ajax'] === '1';
    $fail = function ($msg) use ($isAjax) {
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            echo json_encode(array('ok' => false, 'msg' => $msg), JSON_UNESCAPED_UNICODE);
            exit();
        }
        ShowMsg($msg, '-1');
        exit();
    };

    $scope = isset($_POST['scope']) ? $_POST['scope'] : 'uid';
    $uidRaw = isset($_POST['uid']) ? trim(stripslashes((string)$_POST['uid'])) : '';
    $gid = isset($_POST['gid']) ? intval($_POST['gid']) : 0;
    $batch = admin_msg_notify_batch_size(isset($_POST['batch']) ? $_POST['batch'] : 10);
    $valuesRaw = isset($_POST['values']) ? trim(stripslashes((string)$_POST['values'])) : '';
    $values = $valuesRaw === '' ? array() : preg_split('/\r\n|\r|\n/', $valuesRaw);
    $values = array_map('trim', $values);

    if ($valuesRaw !== '' && count($values) !== count($notifyNames)) {
        $fail('变量值行数（' . count($values) . '）与已配置的变量名数量（' . count($notifyNames) . '）不一致');
    }
    $params = array();
    foreach ($notifyNames as $i => $name) {
        $params[$name] = isset($values[$i]) ? $values[$i] : '';
    }

    $scopeResult = admin_msg_notify_scope_where($scope, $uidRaw, $gid);
    if (!$scopeResult['ok']) {
        $fail($scopeResult['msg']);
    }
    $where = $scopeResult['where'] . " AND state=1 AND phone IS NOT NULL AND phone<>''";

    $totalRow = $dsql->GetOne("SELECT COUNT(*) AS dd FROM sea_member WHERE $where");
    $total = is_array($totalRow) ? intval($totalRow['dd']) : 0;
    $offset = $isAjax ? max(0, intval(isset($_POST['offset']) ? $_POST['offset'] : 0)) : 0;
    $limit = $isAjax ? $batch : 200;

    $rows = array();
    if ($total > 0 && $offset < $total) {
        $dsql->Execute('sms_notify', "SELECT id,username,phone FROM sea_member WHERE $where ORDER BY id ASC LIMIT $offset,$limit");
        while ($row = $dsql->GetArray('sms_notify')) {
            $rows[] = $row;
        }
    }

    $okCount = 0;
    $failCount = 0;
    $firstError = '';
    foreach ($rows as $row) {
        $res = sms_send($row['phone'], 'notify', $params);
        if ($res['ok']) {
            $okCount++;
        } else {
            $failCount++;
            if ($firstError === '') {
                $firstError = $res['msg'];
            }
        }
        usleep(200000);
    }

    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(array(
            'ok' => true,
            'total' => $total,
            'offset' => $offset,
            'processed' => count($rows),
            'success' => $okCount,
            'fail' => $failCount,
            'firstError' => $firstError,
            'done' => ($offset + count($rows)) >= $total,
        ), JSON_UNESCAPED_UNICODE);
        exit();
    }

    $summary = '本次处理 ' . count($rows) . ' 人：成功 ' . $okCount . ' 条，失败 ' . $failCount . ' 条。'
        . ($firstError !== '' ? '首个错误：' . htmlspecialchars($firstError, ENT_QUOTES, 'UTF-8') : '')
        . '（单次最多 200 人）';
}
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<title>短信通知</title>
<link href="img/style.css" rel="stylesheet" type="text/css" />
<script src="js/common.js" type="text/javascript"></script>
<script src="js/main.js" type="text/javascript"></script>
</head>
<body>
<script type="text/JavaScript">if(parent.$('admincpnav')) parent.$('admincpnav').innerHTML='后台首页&nbsp;&raquo;&nbsp;系统&nbsp;&raquo;&nbsp;短信通知';</script>
<div class="r_main">
  <div class="r_content">
    <div class="r_content_1">
<div style="padding:6px 0;"><a href="admin_sms.php">&laquo; 返回短信服务</a></div>
<?php if ($summary !== '') { ?>
<table width="100%" border="0" cellpadding="0" cellspacing="0" class="tb_style" style="margin-bottom:10px;">
<tbody><tr><td align="left" height="30" class="td_border"><?php echo $summary; ?></td></tr></tbody>
</table>
<?php } ?>
<div id="notify_progress" style="display:none;margin-bottom:10px;">
  <div style="height:18px;background:#e9e9e9;border-radius:9px;overflow:hidden;">
    <div id="notify_bar" style="height:18px;width:0;background:#4caf50;transition:width .2s;"></div>
  </div>
  <div id="notify_status" style="padding-top:6px;font-size:13px;color:#555;">准备发送...</div>
</div>
<form id="notify_form" action="admin_sms_notify.php?action=send" method="post">
<table width="100%" border="0" cellpadding="0" cellspacing="0" class="tb_style">
<tbody>
<tr class="thead"><td colspan="5" class="td_title">自定义短信通知</td></tr>
<tr><td align="left" height="30" class="td_border">
发送范围：
<select name="scope" onchange="document.getElementById('row_uid').style.display=this.value=='uid'?'':'none';document.getElementById('row_gid').style.display=this.value=='group'?'':'none';">
<option value="uid"<?php echo $preUid > 0 ? ' selected="selected"' : ''; ?>>指定会员 ID</option>
<option value="group">指定会员组</option>
<option value="all">全部会员</option>
</select>
</td></tr>
<tr id="row_uid"><td align="left" height="30" class="td_border">会员 ID：<input name="uid" size="30" value="<?php echo $preUid > 0 ? $preUid : ''; ?>"> * 多个 ID 用逗号分隔，如 1,2,3</td></tr>
<tr id="row_gid" style="display:none;"><td align="left" height="30" class="td_border">会员组：<select name="gid">
<?php foreach ($groups as $group) { ?>
<option value="<?php echo intval($group['gid']); ?>"<?php echo intval($group['gid']) === 2 ? ' selected="selected"' : ''; ?>><?php echo htmlspecialchars($group['gname'], ENT_QUOTES, 'UTF-8') . '（ID:' . intval($group['gid']) . '）'; ?></option>
<?php } ?>
</select></td></tr>
<tr><td align="left" height="30" class="td_border">
通知模板变量名：<?php echo $notifyNames ? htmlspecialchars(implode('、', $notifyNames), ENT_QUOTES, 'UTF-8') : '未配置（请在「短信服务」页填写通知变量名，如 ["name","time"]）'; ?>
</td></tr>
<tr><td align="left" height="30" class="td_border">
变量值（每行一个，顺序与变量名一致）：<br />
<textarea name="values" rows="5" cols="60"></textarea>
</td></tr>
<tr><td align="left" height="30" class="td_border">
每次发送数量：<input type="number" name="batch" value="10" min="1" max="100" style="width:80px;"> 人 * 范围 1–100，建议 10–20，批次越小越稳定
</td></tr>
<tr><td align="left" height="30" class="td_border">
使用「短信服务」页已保存的通知模板与签名；收件人须已绑定手机号；支持分批发送，进度条实时显示进度。
</td></tr>
<tr><td align="left" height="30" class="td_border">
<input type="submit" value="发送通知" class="btn">
&nbsp;&nbsp;<input type="button" value="返 回" class="btn" onclick="location.href='admin_sms.php';">
</td></tr>
</tbody>
</table>
</form>
<script>
(function(){
  var form = document.getElementById('notify_form');
  if (!form) return;
  var box = document.getElementById('notify_progress');
  var bar = document.getElementById('notify_bar');
  var status = document.getElementById('notify_status');
  var btn = form.querySelector('input[type="submit"]');
  var sending = false;

  form.addEventListener('submit', function(e){
    e.preventDefault();
    if (sending) return;
    if (!confirm('确认向所选会员发送短信通知？')) return;
    sending = true;
    btn.disabled = true;
    box.style.display = '';
    bar.style.width = '0%';
    status.textContent = '正在统计收件人...';

    var offset = 0, success = 0, fail = 0, total = 0, firstError = '';
    function next(){
      var fd = new FormData(form);
      fd.set('ajax', '1');
      fd.set('offset', offset);
      fetch(form.getAttribute('action'), {method:'POST', body:fd, credentials:'same-origin'})
        .then(function(r){ return r.json(); })
        .then(function(d){
          if (!d.ok) throw new Error(d.msg || '发送失败');
          total = d.total || 0;
          success += d.success || 0;
          fail += d.fail || 0;
          if (d.firstError && !firstError) firstError = d.firstError;
          offset += d.processed || 0;
          var pct = total > 0 ? Math.min(100, Math.round(offset / total * 100)) : 100;
          bar.style.width = pct + '%';
          status.textContent = '已处理 ' + offset + ' / ' + total + ' 人，成功 ' + success + '，失败 ' + fail;
          if (d.done) {
            if (total === 0) {
              status.textContent = '没有符合条件的收件人。';
            } else {
              status.textContent += (firstError ? '；首个错误：' + firstError : '') + '。发送完成。';
            }
            sending = false;
            btn.disabled = false;
            return;
          }
          if (!d.processed) throw new Error('批次处理异常');
          setTimeout(next, 100);
        })
        .catch(function(err){
          status.textContent = '发送中断：' + err.message;
          sending = false;
          btn.disabled = false;
        });
    }
    next();
  });
})();
</script>
    </div>
  </div>
</div>
</body>
</html>

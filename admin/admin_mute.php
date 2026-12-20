<?php
header('Content-Type:text/html;charset=utf-8');
require_once(dirname(__FILE__) . '/config.php');
require_once sea_INC . '/interaction.php';
require_once sea_INC . '/danmaku.php';
CheckPurview();

$adminName = (string)($cuserLogin->userName ?? ($_SESSION['sea_admin_name'] ?? 'admin'));
$muteTable = ci_table('danmaku_mute');
$memberTable = ci_table('member');

function admin_mute_json($data, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isAjax = (string)($_POST['ajax'] ?? '') === '1';
    $do = (string)($_POST['do'] ?? '');
    $uid = intval($_POST['uid'] ?? 0);
    if ($do === 'unmute_all') {
        $now = time();
        $countRow = $dsql->GetOne("SELECT COUNT(DISTINCT uid) AS c FROM $muteTable WHERE until=0 OR until>$now");
        $count = intval($countRow['c'] ?? 0);
        $ok = true;
        if ($count > 0) {
            $ok = (bool)$dsql->ExecuteNoneQuery("UPDATE $muteTable SET until=1,updatetime=$now WHERE until=0 OR until>$now");
        }
        $allMsg = !$ok ? '批量解除失败，请稍后重试' : ($count > 0 ? '已解除 ' . $count . ' 个会员的禁言' : '当前没有有效禁言');
        if ($isAjax) {
            admin_mute_json(array('ok' => (bool)$ok, 'msg' => $allMsg, 'count' => $count), $ok ? 200 : 500);
        }
        ShowMsg($allMsg, $ok ? 'admin_mute.php' : '-1');
    }
    if ($uid <= 0) {
        if ($isAjax) {
            admin_mute_json(array('ok' => false, 'msg' => '请指定有效会员 UID'), 400);
        }
        ShowMsg('请指定有效会员 UID', '-1');
    }
    $member = $dsql->GetOne("SELECT id,username FROM $memberTable WHERE id=$uid LIMIT 1");
    if (!is_array($member)) {
        if ($isAjax) {
            admin_mute_json(array('ok' => false, 'msg' => '会员不存在'), 404);
        }
        ShowMsg('会员不存在', '-1');
    }
    $reason = trim(stripslashes((string)($_POST['reason'] ?? '')));
    if ($do === 'unmute') {
        if (!ci_mute_status($uid)['muted']) {
            if ($isAjax) {
                admin_mute_json(array('ok' => false, 'msg' => '该会员当前没有有效禁言'), 400);
            }
            ShowMsg('该会员当前没有有效禁言', 'admin_mute.php');
        }
        $ok = ci_set_mute($uid, '', $reason, $adminName);
        if ($isAjax) {
            if ($ok) {
                admin_mute_json(array(
                    'ok' => true,
                    'msg' => '已解除禁言，会员现在可以重新发表评论和弹幕',
                    'status' => '已解除',
                    'status_class' => 'inactive',
                    'until_text' => '-'
                ));
            }
            admin_mute_json(array('ok' => false, 'msg' => '解除失败，请稍后重试'), 500);
        }
        ShowMsg($ok ? '已解除禁言，会员现在可以重新发表评论和弹幕' : '解除失败，请稍后重试', $ok ? 'admin_mute.php' : '-1');
    }
    if ($do !== 'set') {
        if ($isAjax) {
            admin_mute_json(array('ok' => false, 'msg' => '未知操作'), 400);
        }
        ShowMsg('未知操作', '-1');
    }
    $daysRaw = trim((string)($_POST['days'] ?? ''));
    if ($daysRaw !== '' && !preg_match('/^\d+$/D', $daysRaw)) {
        if ($isAjax) {
            admin_mute_json(array('ok' => false, 'msg' => '禁言天数只能为留空、0 或正整数'), 400);
        }
        ShowMsg('禁言天数只能为留空、0 或正整数', '-1');
    }
    if ($daysRaw !== '' && intval($daysRaw) > 36500) {
        if ($isAjax) {
            admin_mute_json(array('ok' => false, 'msg' => '禁言天数不能超过 36500 天'), 400);
        }
        ShowMsg('禁言天数不能超过 36500 天', '-1');
    }
    $ok = ci_set_mute($uid, $daysRaw, $reason, $adminName);
    if (!$ok) {
        if ($isAjax) {
            admin_mute_json(array('ok' => false, 'msg' => '禁言保存失败，请检查会员和天数'), 400);
        }
        ShowMsg('禁言保存失败，请检查会员和天数', '-1');
    }
    $message = $daysRaw === '' ? '已解除禁言' : ($daysRaw === '0' ? '已设置为永久禁言' : '已从当前时间起禁言 ' . intval($daysRaw) . ' 天');
    if ($isAjax) {
        admin_mute_json(array('ok' => true, 'msg' => $message, 'uid' => $uid));
    }
    ShowMsg($message, 'admin_mute.php?uid=' . $uid);
    exit;
}

$q = trim(stripslashes((string)($_GET['q'] ?? '')));
$status = (string)($_GET['status'] ?? 'all');
if (!in_array($status, array('all', 'active', 'inactive'), true)) {
    $status = 'all';
}
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 30;
$offset = ($page - 1) * $limit;
$now = time();
$where = '1=1';
if ($q !== '') {
    $safeQ = ci_escape($q);
    if (preg_match('/^\d+$/D', $q)) {
        $where .= " AND (m.uid=" . intval($q) . " OR m.username LIKE '%$safeQ%' OR u.username LIKE '%$safeQ%')";
    } else {
        $where .= " AND (m.username LIKE '%$safeQ%' OR u.username LIKE '%$safeQ%')";
    }
}
if ($status === 'active') {
    $where .= " AND (m.until=0 OR m.until>$now)";
} elseif ($status === 'inactive') {
    $where .= " AND m.until<>0 AND m.until<=$now";
}
$join = " LEFT JOIN $memberTable u ON u.id=m.uid";
$totalRow = $dsql->GetOne("SELECT COUNT(*) AS c FROM $muteTable m $join WHERE $where");
$total = intval($totalRow['c'] ?? 0);
$totalPages = max(1, (int)ceil($total / $limit));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $limit;
}
$rows = array();
$dsql->SetQuery("SELECT m.*,u.username AS current_username FROM $muteTable m $join WHERE $where ORDER BY m.id DESC LIMIT $offset,$limit");
$dsql->Execute('admin_mute_list');
while ($row = $dsql->GetArray('admin_mute_list')) {
    $rows[] = $row;
}

$prefillUid = max(0, intval($_GET['uid'] ?? 0));
$prefillName = '';
if ($prefillUid > 0) {
    $prefill = $dsql->GetOne("SELECT username FROM $memberTable WHERE id=$prefillUid LIMIT 1");
    $prefillName = is_array($prefill) ? (string)$prefill['username'] : '';
}
function admin_mute_status_label($until)
{
    $until = intval($until);
    if ($until === 0) {
        return array('永久禁言', 'active');
    }
    if ($until > time()) {
        return array('禁言中', 'active');
    }
    if ($until === 1) {
        return array('已解除', 'inactive');
    }
    return array('已到期', 'inactive');
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<title>禁言管理</title>
<link href="img/style.css?v=20261213b" rel="stylesheet" type="text/css" />
<script src="js/common.js"></script>
<script src="js/main.js"></script>
<style>
.ci-wrap{padding:16px;font-size:13px;color:#344054}.ci-tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px}.ci-tabs a{padding:7px 15px;border:1px solid #d8dee8;border-radius:6px;text-decoration:none;color:#475467;background:#fff}.ci-tabs a.on{background:#2f6fed;border-color:#2f6fed;color:#fff}.ci-panel{background:#fff;border:1px solid #e4e7ec;border-radius:8px;padding:14px;margin-bottom:14px}.ci-form{display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap}.ci-field{display:flex;flex-direction:column;gap:5px}.ci-field label{color:#667085;font-size:12px}.ci-field input,.ci-field select{height:34px;padding:0 9px;border:1px solid #d0d5dd;border-radius:5px;min-width:120px;box-sizing:border-box;margin:0}.ci-field .wide{min-width:240px}.ci-btn{display:inline-block;padding:6px 12px;border:1px solid #d0d5dd;border-radius:5px;background:#fff;color:#344054;text-decoration:none;cursor:pointer;line-height:18px;box-sizing:border-box;margin:0}.ci-form>.ci-btn{height:34px;padding:0 14px;display:inline-flex;align-items:center;justify-content:center}.ci-btn.primary{background:#2f6fed;border-color:#2f6fed;color:#fff}.ci-btn.danger{color:#b42318;border-color:#f0b4ae}.ci-note{flex:1 1 100%;color:#667085;line-height:20px}.ci-table{width:100%;border-collapse:collapse;background:#fff}.ci-table th,.ci-table td{padding:9px 8px;border-bottom:1px solid #edf0f4;text-align:left;vertical-align:top}.ci-table th{background:#f6f8fb;white-space:nowrap}.ci-table td{word-break:break-word}.ci-user{min-width:120px}.ci-uid{white-space:nowrap;font-weight:600}.ci-reason{min-width:170px;max-width:300px}.ci-time{white-space:nowrap;color:#475467}.ci-badge{display:inline-block;padding:2px 8px;border-radius:10px;font-size:12px;white-space:nowrap}.ci-badge.active{background:#fff0e6;color:#b54708}.ci-badge.inactive{background:#eef2f6;color:#667085}.ci-inline{display:inline}.ci-pager{display:flex;gap:10px;align-items:center;margin-top:12px;flex-wrap:wrap}.ci-empty{text-align:center;color:#98a2b3;padding:30px}.ci-actions{white-space:nowrap}.ci-actions form{margin:0}
@media(max-width:900px){.ci-panel{overflow-x:auto}.ci-table{min-width:980px}.ci-field input,.ci-field select{min-width:105px}}
.ci-toast{position:fixed;left:50%;top:24px;transform:translateX(-50%);padding:9px 18px;border-radius:6px;background:#101828;color:#fff;line-height:20px;z-index:9999;opacity:0;pointer-events:none;transition:opacity .2s}.ci-toast.show{opacity:1}.ci-toast.error{background:#b42318}.ci-btn:disabled{opacity:.6;cursor:default}.ci-actions .ci-btn{height:24px;padding:0 8px;font-size:12px;line-height:16px;display:inline-flex;align-items:center;justify-content:center;vertical-align:middle}
</style>
</head>
<body>
<script>if(parent.$('admincpnav')) parent.$('admincpnav').innerHTML='后台首页&nbsp;&raquo;&nbsp;扩展&nbsp;&raquo;&nbsp;禁言管理';</script>
<div class="ci-wrap">
  <section class="ci-panel" id="mute-form">
    <form method="post" action="admin_mute.php" class="ci-form">
      <?php echo admin_csrf_field(); ?>
      <input type="hidden" name="do" value="set">
      <div class="ci-field"><label for="uid">会员 UID</label><input id="uid" name="uid" type="number" min="1" required value="<?php echo $prefillUid ?: ''; ?>"></div>
      <div class="ci-field"><label>会员名</label><input type="text" value="<?php echo ci_e($prefillName); ?>" disabled placeholder="输入 UID 后以数据库为准"></div>
      <div class="ci-field"><label for="days">禁言天数</label><input id="days" name="days" type="text" inputmode="numeric" value="1" style="width:110px"></div>
      <div class="ci-field"><label for="reason">原因</label><input id="reason" class="wide" name="reason" type="text" maxlength="255" value="违反会员互动规则"></div>
      <button class="ci-btn primary" type="submit">新增 / 重设禁言</button>
      <div class="ci-note">从本次保存时刻起计算；<strong>0 为永久，数字表示禁言天数，留空为解除</strong>。重设会覆盖当前到期时间，不在旧期限上累加。</div>
    </form>
  </section>

  <section class="ci-panel">
    <form method="get" action="admin_mute.php" class="ci-form">
      <div class="ci-field"><label for="q">UID / 用户名</label><input id="q" name="q" value="<?php echo ci_e($q); ?>" placeholder="输入 UID 或用户名"></div>
      <div class="ci-field"><label for="status">状态</label><select id="status" name="status">
        <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>全部记录</option>
        <option value="active" <?php echo $status === 'active' ? 'selected' : ''; ?>>有效禁言</option>
        <option value="inactive" <?php echo $status === 'inactive' ? 'selected' : ''; ?>>已解除 / 已到期</option>
      </select></div>
      <button class="ci-btn primary" type="submit">查找</button>
      <a class="ci-btn" href="admin_mute.php">重置</a>
      <button type="button" class="ci-btn danger" onclick="muteUnmuteAll(this)">一键解除所有用户</button>
    </form>
  </section>

  <section class="ci-panel" style="padding:0;overflow:hidden">
    <table class="ci-table">
      <thead><tr><th>UID</th><th>会员名</th><th>原因</th><th>开始时间</th><th>到期时间</th><th>状态</th><th>操作</th></tr></thead>
      <tbody>
      <?php if (!$rows) { ?><tr><td colspan="7" class="ci-empty">没有符合条件的禁言记录</td></tr><?php } ?>
      <?php foreach ($rows as $row) {
          $until = intval($row['until']);
          list($statusText, $statusClass) = admin_mute_status_label($until);
          $active = $until === 0 || $until > time();
          $uid = intval($row['uid']);
          $name = (string)($row['current_username'] !== null && $row['current_username'] !== '' ? $row['current_username'] : $row['username']);
      ?>
        <tr>
          <td class="ci-uid"><?php echo $uid; ?></td>
          <td class="ci-user"><?php echo ci_e($name); ?></td>
          <td class="ci-reason"><?php echo ci_e($row['reason']); ?></td>
          <td class="ci-time"><?php echo intval($row['addtime']) > 0 ? date('Y-m-d H:i', intval($row['addtime'])) : '-'; ?></td>
          <td class="ci-time ci-until"><?php echo $until === 0 ? '永久' : ($until > 1 ? date('Y-m-d H:i', $until) : '-'); ?></td>
          <td><span class="ci-badge <?php echo $statusClass; ?>"><?php echo $statusText; ?></span></td>
          <td class="ci-actions">
            <a class="ci-btn" href="admin_mute.php?uid=<?php echo $uid; ?>#mute-form">重设</a>
            <?php if ($active) { ?>
            <button type="button" class="ci-btn danger" data-uid="<?php echo $uid; ?>" onclick="muteUnmute(this)">解除</button>
            <?php } ?>
          </td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
    <?php if ($total > 0) { ?>
    <div style="padding:0 14px 14px"><?php echo admin_standard_pager($total, $page, $limit, array('q' => $q, 'status' => $status)); ?></div>
    <?php } ?>
  </section>
</div>
<script>
function muteCsrf(){
  var meta=document.querySelector('meta[name="csrf-token"]');
  if(meta&&meta.content) return meta.content;
  var field=document.querySelector('input[name="csrf_token"]');
  return field?field.value:'';
}
function muteToast(msg,isError){
  var box=document.getElementById('ciToast');
  if(!box){box=document.createElement('div');box.id='ciToast';document.body.appendChild(box);}
  box.textContent=msg;
  box.className='ci-toast show'+(isError?' error':'');
  clearTimeout(box._timer);
  box._timer=setTimeout(function(){box.className='ci-toast';},2600);
}
function mutePost(params){
  var body=new URLSearchParams();
  body.append('csrf_token',muteCsrf());
  body.append('ajax','1');
  Object.keys(params).forEach(function(key){body.append(key,params[key]);});
  return fetch('admin_mute.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},body:body.toString()}).then(function(res){return res.json();});
}
function muteUnmute(btn){
  var uid=parseInt(btn.getAttribute('data-uid'),10)||0;
  if(uid<=0||btn.disabled) return;
  btn.disabled=true;
  mutePost({do:'unmute',uid:uid})
    .then(function(res){
      if(!res||!res.ok){
        btn.disabled=false;
        muteToast((res&&res.msg)||'操作失败',true);
        return;
      }
      var tr=btn.closest('tr');
      if(tr){
        var badge=tr.querySelector('.ci-badge');
        if(badge){badge.className='ci-badge '+(res.status_class||'inactive');badge.textContent=res.status||'已解除';}
        var untilCell=tr.querySelector('.ci-until');
        if(untilCell) untilCell.textContent=res.until_text||'-';
      }
      btn.parentNode.removeChild(btn);
      muteToast(res.msg||'已解除禁言');
    })
    .catch(function(){
      btn.disabled=false;
      muteToast('网络错误，请重试',true);
    });
}
function muteUnmuteAll(btn){
  if(btn.disabled) return;
  btn.disabled=true;
  mutePost({do:'unmute_all'})
    .then(function(res){
      btn.disabled=false;
      if(!res||!res.ok){
        muteToast((res&&res.msg)||'操作失败',true);
        return;
      }
      document.querySelectorAll('.ci-badge.active').forEach(function(badge){
        badge.className='ci-badge inactive';
        badge.textContent='已解除';
        var tr=badge.closest('tr');
        var untilCell=tr?tr.querySelector('.ci-until'):null;
        if(untilCell) untilCell.textContent='-';
      });
      document.querySelectorAll('button[data-uid]').forEach(function(b){b.parentNode.removeChild(b);});
      muteToast(res.msg||'已解除所有用户禁言');
    })
    .catch(function(){
      btn.disabled=false;
      muteToast('网络错误，请重试',true);
    });
}
</script>
<?php viewFoot(); ?>
</body>
</html>

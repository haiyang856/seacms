<?php
header('Content-Type:text/html;charset=utf-8');
require_once(dirname(__FILE__) . '/config.php');
require_once sea_INC . '/danmaku.php';
CheckPurview();
dm_ensure_schema();

function admin_dm_json($data, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = (string)($_POST['do'] ?? '');
    $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? array_values(array_unique(array_map('intval', $_POST['ids']))) : array();
    $ids = array_filter($ids, function ($id) { return $id > 0; });
    if (in_array($do, array('delete', 'hide', 'restore', 'approve', 'reject'), true)) {
        if (!$ids) {
            ShowMsg('请选择弹幕', '-1');
        }
        $now = time();
        $idList = implode(',', $ids);
        $rows = array();
        $dsql->SetQuery("SELECT cid,id,uid FROM sea_danmaku_list WHERE cid IN ($idList)");
        $dsql->Execute('admin_dm_rows');
        while ($row = $dsql->GetArray('admin_dm_rows')) {
            $rows[] = $row;
        }
        if ($do === 'delete') {
            $dsql->ExecuteNoneQuery("DELETE FROM sea_danmaku_list WHERE cid IN ($idList)");
            $dsql->ExecuteNoneQuery("DELETE FROM sea_danmaku_report WHERE cid IN ($idList)");
            $dsql->ExecuteNoneQuery("DELETE FROM sea_ai_censor WHERE src='danmaku' AND rid IN ($idList)");
            foreach ($rows as $row) {
                dm_add_event(intval($row['cid']), (string)$row['id'], 'delete');
            }
        } else {
            $status = $do === 'restore' || $do === 'approve' ? 1 : ($do === 'reject' ? 2 : 3);
            $reason = $do === 'hide' ? '管理员隐藏' : ($do === 'reject' ? '管理员驳回' : '');
            $safeReason = dm_escape($reason);
            $dsql->ExecuteNoneQuery("UPDATE sea_danmaku_list SET status=$status,hidden_reason='$safeReason',update_time=$now WHERE cid IN ($idList)");
            foreach ($rows as $row) {
                if ($status === 1) {
                    dm_add_event(intval($row['cid']), (string)$row['id'], 'restore');
                } else {
                    dm_add_event(intval($row['cid']), (string)$row['id'], 'hide');
                }
            }
        }
        ShowMsg('操作成功', 'admin_dm.php?tab=danmaku');
    }
    if ($do === 'mute') {
        $uid = intval($_POST['uid'] ?? 0);
        $username = dm_clean_text($_POST['username'] ?? '');
        $hours = max(0, min(87600, intval($_POST['hours'] ?? 24)));
        $reason = mb_substr(dm_clean_text($_POST['reason'] ?? '违反弹幕规则'), 0, 255, 'UTF-8');
        if ($uid <= 0 && $username === '') {
            ShowMsg('请指定会员', '-1');
        }
        if ($uid <= 0) {
            $safeName = dm_escape($username);
            $member = $dsql->GetOne("SELECT id,username FROM sea_member WHERE username='$safeName' LIMIT 1");
            $uid = is_array($member) ? intval($member['id']) : 0;
        }
        if ($uid <= 0) {
            ShowMsg('会员不存在；游客禁言请使用 IP/设备记录，当前版本请通过用户 UID 禁言', '-1');
        }
        $until = $hours > 0 ? time() + $hours * 3600 : 0;
        $safeName = dm_escape($username);
        if ($safeName === '') {
            $member = $dsql->GetOne("SELECT username FROM sea_member WHERE id=$uid");
            $safeName = dm_escape($member['username'] ?? '');
        }
        $safeReason = dm_escape($reason);
        $admin = dm_escape((string)($_SESSION['admin_name'] ?? $_SESSION['sea_admin_name'] ?? 'admin'));
        $now = time();
        $exists = $dsql->GetOne("SELECT id FROM sea_danmaku_mute WHERE uid=$uid AND (until=0 OR until>$now) LIMIT 1");
        if (is_array($exists)) {
            $dsql->ExecuteNoneQuery("UPDATE sea_danmaku_mute SET until=$until,reason='$safeReason',admin_name='$admin',updatetime=$now WHERE id=" . intval($exists['id']));
        } else {
            $dsql->ExecuteNoneQuery("INSERT INTO sea_danmaku_mute(uid,username,actor_key,scope,until,reason,admin_name,addtime,updatetime) VALUES($uid,'$safeName','','all',$until,'$safeReason','$admin',$now,$now)");
        }
        ShowMsg('禁言已保存', 'admin_dm.php?tab=mute');
    }
    if ($do === 'unmute') {
        $id = intval($_POST['id'] ?? 0);
        $dsql->ExecuteNoneQuery("UPDATE sea_danmaku_mute SET until=1,updatetime=" . time() . " WHERE id=$id");
        ShowMsg('已解除禁言', 'admin_dm.php?tab=mute');
    }
    ShowMsg('未知操作', '-1');
}

$tab = preg_replace('/[^a-z]/', '', (string)($_GET['tab'] ?? 'danmaku')) ?: 'danmaku';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 30;
$offset = ($page - 1) * $limit;
$where = '1=1';
$keyword = trim((string)($_GET['keyword'] ?? ''));
$user = trim((string)($_GET['user'] ?? ''));
$status = isset($_GET['status']) && $_GET['status'] !== '' ? intval($_GET['status']) : -1;
$vid = intval($_GET['vid'] ?? 0);
$reportOnly = $tab === 'report';
if ($keyword !== '') {
    $safe = dm_escape($keyword);
    $where .= " AND dm.text LIKE '%$safe%'";
}
if ($user !== '') {
    $safe = dm_escape($user);
    $where .= " AND dm.user LIKE '%$safe%'";
}
if ($vid > 0) {
    $where .= " AND dm.vid=$vid";
}
if ($status >= 0 && in_array($status, array(0, 1, 2, 3), true)) {
    $where .= " AND dm.status=$status";
}
if ($reportOnly) {
    $where .= ' AND dm.report_count>0';
}
$totalRow = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_danmaku_list dm WHERE $where");
$total = intval($totalRow['c'] ?? 0);
$dsql->SetQuery("SELECT dm.*,d.v_name FROM sea_danmaku_list dm LEFT JOIN sea_data d ON d.v_id=dm.vid WHERE $where ORDER BY dm.cid DESC LIMIT $offset,$limit");
$dsql->Execute('admin_dm_list');
$items = array();
while ($row = $dsql->GetArray('admin_dm_list')) {
    $items[] = $row;
}
$mutes = array();
$dsql->SetQuery('SELECT * FROM sea_danmaku_mute ORDER BY id DESC LIMIT 200');
$dsql->Execute('admin_dm_mutes');
while ($row = $dsql->GetArray('admin_dm_mutes')) {
    $mutes[] = $row;
}
$statusLabels = array(0 => '待审核', 1 => '已通过', 2 => '已驳回', 3 => '举报隐藏');
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>弹幕管理</title>
<link href="img/style.css" rel="stylesheet" type="text/css" />
<script src="js/common.js"></script>
<script src="js/main.js"></script>
<style>
.dm-wrap{padding:14px;font-size:13px}.dm-tabs{display:flex;gap:6px;margin-bottom:12px}.dm-tabs a{padding:7px 16px;border:1px solid #dfe3ea;border-radius:6px;text-decoration:none;color:#555}.dm-tabs a.on{background:#2f6fed;color:#fff;border-color:#2f6fed}.dm-filter{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px}.dm-filter input,.dm-filter select{height:32px;padding:0 8px;border:1px solid #d8dee8;border-radius:5px}.dm-table{width:100%;border-collapse:collapse;background:#fff}.dm-table th,.dm-table td{padding:8px;border-bottom:1px solid #edf0f4;text-align:left;vertical-align:top}.dm-table th{background:#f6f8fb;white-space:nowrap}.dm-text{max-width:360px;word-break:break-all}.dm-muted{color:#8a94a6}.dm-status{display:inline-block;padding:2px 7px;border-radius:10px;background:#eef2f7;font-size:12px}.dm-status.s0{background:#fff4df;color:#a86400}.dm-status.s1{background:#e7f8ee;color:#0a7d32}.dm-status.s2{background:#fdecec;color:#b42318}.dm-status.s3{background:#fff0e6;color:#b54708}.dm-actions{display:flex;gap:5px;flex-wrap:wrap;white-space:nowrap}.dm-actions button{padding:3px 8px;border:1px solid #d8dee8;background:#fff;border-radius:4px;cursor:pointer}.dm-actions button.danger{color:#c62828;border-color:#f0c4c4}.dm-pager{margin-top:12px;display:flex;gap:10px;align-items:center}.dm-note{padding:10px 12px;margin-bottom:12px;background:#fff8e8;border:1px solid #f1dba8;border-radius:6px;color:#7a5310;line-height:20px}.dm-inline{display:inline}.dm-mute-form{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:14px}.dm-mute-form input{height:32px;padding:0 8px;border:1px solid #d8dee8;border-radius:5px}
</style>
</head>
<body>
<script>if(parent.$('admincpnav')) parent.$('admincpnav').innerHTML='后台首页&nbsp;&raquo;&nbsp;系统&nbsp;&raquo;&nbsp;弹幕管理';</script>
<div class="dm-wrap">
  <nav class="dm-tabs">
    <a href="?tab=danmaku" class="<?php echo !$reportOnly && $tab !== 'mute' ? 'on' : ''; ?>">弹幕列表</a>
    <a href="?tab=report" class="<?php echo $reportOnly ? 'on' : ''; ?>">举报复审</a>
    <a href="?tab=mute" class="<?php echo $tab === 'mute' ? 'on' : ''; ?>">禁言管理</a>
  </nav>
  <div class="dm-note">历史弹幕永久保留；“彻底删除”会直接物理删除且不可恢复。举报自动隐藏的弹幕可恢复。旧 ck/dp 播放数据和旧静态播放页本次不迁移，如需恢复请自行改用 dm 播放来源并重新生成页面。</div>
<?php if ($tab !== 'mute') { ?>
  <form method="get" class="dm-filter">
    <input type="hidden" name="tab" value="<?php echo dm_e($tab); ?>">
    <input name="keyword" value="<?php echo dm_e($keyword); ?>" placeholder="弹幕内容">
    <input name="user" value="<?php echo dm_e($user); ?>" placeholder="用户名">
    <input name="vid" value="<?php echo $vid; ?>" placeholder="影片ID" size="8">
    <select name="status"><option value="-1">全部状态</option>
      <?php foreach ($statusLabels as $key => $label) { ?><option value="<?php echo $key; ?>" <?php echo $status === $key ? 'selected' : ''; ?>><?php echo $label; ?></option><?php } ?>
    </select>
    <button class="btn" type="submit">筛选</button>
    <a class="btn" href="?tab=<?php echo dm_e($tab); ?>">重置</a>
  </form>
  <form method="post" id="dmBatchForm" onsubmit="return confirm('确定执行所选操作？物理删除不可恢复。');">
    <?php echo admin_csrf_field(); ?>
    <input type="hidden" name="do" id="dmDo" value="">
    <div style="margin-bottom:8px;display:flex;gap:6px">
      <button type="button" class="btn" onclick="dmBatch('approve')">通过</button>
      <button type="button" class="btn" onclick="dmBatch('hide')">隐藏</button>
      <button type="button" class="btn" onclick="dmBatch('restore')">恢复</button>
      <button type="button" class="btn" onclick="dmBatch('delete')">彻底删除</button>
    </div>
    <table class="dm-table">
      <thead><tr><th><input type="checkbox" onclick="document.querySelectorAll('.dm-check').forEach(function(c){c.checked=this.checked},this)"></th><th>ID/影片</th><th>弹幕内容</th><th>用户/时间点</th><th>状态/举报</th><th>发送时间/来源</th><th>操作</th></tr></thead>
      <tbody>
      <?php if (!$items) { ?><tr><td colspan="7" style="text-align:center;color:#999;padding:28px">暂无数据</td></tr><?php } ?>
      <?php foreach ($items as $row) { $cid = intval($row['cid']); $st = intval($row['status']); $vidRow = intval($row['vid']); $sourceNo = intval($row['source_no']); $episodeNo = intval($row['episode_no']); ?>
        <tr>
          <td><input class="dm-check" type="checkbox" name="ids[]" value="<?php echo $cid; ?>"></td>
          <td>#<?php echo $cid; ?><br><span class="dm-muted"><?php echo dm_e($row['v_name'] ?: ('影片ID:' . $vidRow)); ?></span><?php if ($vidRow > 0) { ?><br><a href="../video/?<?php echo $vidRow; ?>-<?php echo $sourceNo; ?>-<?php echo $episodeNo; ?>&dmtime=<?php echo round(floatval($row['videotime']), 3); ?>" target="_blank">定位播放</a><?php } ?></td>
          <td class="dm-text"><?php echo dm_e($row['text']); ?><?php if ($row['hidden_reason'] !== '') { ?><br><small class="dm-muted"><?php echo dm_e($row['hidden_reason']); ?></small><?php } ?></td>
          <td><?php echo dm_e($row['user']); ?><br><span class="dm-muted"><?php echo gmdate('i:s', max(0, intval($row['videotime']))); ?> / <?php echo round(floatval($row['videotime']), 1); ?>s</span></td>
          <td><span class="dm-status s<?php echo $st; ?>"><?php echo $statusLabels[$st] ?? $st; ?></span><br>举报 <?php echo intval($row['report_count']); ?></td>
          <td><?php echo date('Y-m-d H:i', intval($row['time'])); ?><br><span class="dm-muted"><?php echo dm_e($row['source']); ?></span></td>
          <td><div class="dm-actions">
            <?php if ($st !== 1) { ?><button type="submit" name="do" value="approve" onclick="return dmOne(this,'approve')">通过</button><?php } ?>
            <?php if ($st === 1) { ?><button type="submit" name="do" value="hide" onclick="return dmOne(this,'hide')">隐藏</button><?php } ?>
            <?php if ($st === 3 || $st === 2) { ?><button type="submit" name="do" value="restore" onclick="return dmOne(this,'restore')">恢复</button><?php } ?>
            <?php if (intval($row['uid']) > 0) { ?><button type="button" onclick="dmMute(<?php echo intval($row['uid']); ?>,'<?php echo dm_e($row['user']); ?>')">禁言</button><?php } ?>
            <button class="danger" type="submit" name="do" value="delete" onclick="return dmOne(this,'delete')">删除</button>
          </div></td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
  </form>
  <div class="dm-pager"><span>共 <?php echo $total; ?> 条，第 <?php echo $page; ?> / <?php echo max(1, ceil($total / $limit)); ?> 页</span>
    <?php if ($page > 1) { ?><a href="?tab=<?php echo dm_e($tab); ?>&page=<?php echo $page - 1; ?>&keyword=<?php echo urlencode($keyword); ?>&user=<?php echo urlencode($user); ?>&status=<?php echo $status; ?>&vid=<?php echo $vid; ?>">上一页</a><?php } ?>
    <?php if ($page * $limit < $total) { ?><a href="?tab=<?php echo dm_e($tab); ?>&page=<?php echo $page + 1; ?>&keyword=<?php echo urlencode($keyword); ?>&user=<?php echo urlencode($user); ?>&status=<?php echo $status; ?>&vid=<?php echo $vid; ?>">下一页</a><?php } ?>
  </div>
<?php } else { ?>
  <form method="post" class="dm-mute-form">
    <?php echo admin_csrf_field(); ?><input type="hidden" name="do" value="mute">
    <input name="uid" type="number" placeholder="会员UID" required>
    <input name="username" placeholder="用户名（可选）">
    <input name="hours" type="number" value="24" min="0" style="width:90px" title="小时，0为永久">
    <input name="reason" value="违反弹幕规则" size="30">
    <button class="btn" type="submit">新增/延长禁言</button><span class="dm-muted">小时为 0 表示永久；禁言全站生效，不自动隐藏历史弹幕。</span>
  </form>
  <table class="dm-table"><thead><tr><th>ID</th><th>会员</th><th>到期时间</th><th>原因</th><th>操作员</th><th>操作</th></tr></thead><tbody>
  <?php foreach ($mutes as $mute) { $until = intval($mute['until']); ?>
    <tr><td><?php echo intval($mute['id']); ?></td><td>UID:<?php echo intval($mute['uid']); ?> <?php echo dm_e($mute['username']); ?></td><td><?php echo $until === 0 ? '永久' : ($until > time() ? date('Y-m-d H:i', $until) : '已过期'); ?></td><td><?php echo dm_e($mute['reason']); ?></td><td><?php echo dm_e($mute['admin_name']); ?></td><td><?php if ($until === 0 || $until > time()) { ?><form method="post" class="dm-inline"><?php echo admin_csrf_field(); ?><input type="hidden" name="do" value="unmute"><input type="hidden" name="id" value="<?php echo intval($mute['id']); ?>"><button type="submit">解除</button></form><?php } ?></td></tr>
  <?php } if (!$mutes) { ?><tr><td colspan="6" style="text-align:center;color:#999;padding:24px">暂无禁言记录</td></tr><?php } ?>
  </tbody></table>
<?php } ?>
</div>
<script>
function dmBatch(action){
  var checked=document.querySelectorAll('.dm-check:checked');
  if(!checked.length){alert('请先选择弹幕');return;}
  if(action==='delete' && !confirm('彻底删除后不可恢复，确定继续？')) return;
  document.getElementById('dmDo').value=action;
  document.getElementById('dmBatchForm').submit();
}
function dmOne(button,action){
  document.getElementById('dmDo').value=action;
  if(action==='delete') return confirm('确定彻底删除？此操作不可恢复。');
  return true;
}
function dmMute(uid,username){
  var form=document.querySelector('.dm-mute-form');
  if(form){form.querySelector('[name=uid]').value=uid;form.querySelector('[name=username]').value=username;form.scrollIntoView({behavior:'smooth'});}
  else{location.href='?tab=mute&uid='+uid;}
}
</script>
</body>
</html>

<?php
header('Content-Type:text/html;charset=utf-8');
require_once(dirname(__FILE__) . '/config.php');
require_once sea_INC . '/danmaku.php';
require_once sea_INC . '/interaction.php';
require_once sea_INC . '/meili_search.php';
CheckPurview();

$adminName = (string)($cuserLogin->userName ?? ($_SESSION['sea_admin_name'] ?? 'admin'));

$legacyTab = preg_replace('/[^a-z]/', '', (string)($_GET['tab'] ?? ''));
if ($legacyTab === 'mute') {
    header('Location: admin_mute.php');
    exit;
}
if ($legacyTab === 'report') {
    header('Location: admin_report.php?type=danmaku');
    exit;
}

function admin_dm_json($data, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isAjax = (string)($_POST['ajax'] ?? '') === '1';
    $do = (string)($_POST['do'] ?? '');
    $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? array_values(array_unique(array_map('intval', $_POST['ids']))) : array();
    $ids = array_filter($ids, function ($id) { return $id > 0; });
    if ($do === 'mute') {
        $uid = intval($_POST['uid'] ?? 0);
        $days = trim((string)($_POST['days'] ?? ''));
        $reason = trim((string)($_POST['reason'] ?? ''));
        if ($uid <= 0) {
            if ($isAjax) {
                admin_dm_json(array('ok' => false, 'msg' => '会员不存在'), 400);
            }
            ShowMsg('会员不存在', '-1');
        }
        if ($days !== '' && !preg_match('/^\d+$/D', $days)) {
            if ($isAjax) {
                admin_dm_json(array('ok' => false, 'msg' => '禁言天数只能为留空、0 或正整数'), 400);
            }
            ShowMsg('禁言天数只能为留空、0 或正整数', '-1');
        }
        if ($days !== '' && intval($days) > 36500) {
            if ($isAjax) {
                admin_dm_json(array('ok' => false, 'msg' => '禁言天数不能超过 36500 天'), 400);
            }
            ShowMsg('禁言天数不能超过 36500 天', '-1');
        }
        $ok = ci_set_mute($uid, $days, $reason, $adminName);
        $msg = !$ok ? '禁言保存失败，请检查会员和天数' : ($days === '' ? '已解除禁言' : ($days === '0' ? '已设置为永久禁言' : '已禁言 ' . intval($days) . ' 天'));
        if ($isAjax) {
            admin_dm_json(array('ok' => (bool)$ok, 'msg' => $msg), $ok ? 200 : 400);
        }
        ShowMsg($msg, $ok ? 'admin_dm.php' : '-1');
    }
    if ($do === 'showall') {
        $now = time();
        $rows = array();
        $dsql->SetQuery("SELECT cid,id FROM sea_danmaku_list WHERE status=3");
        $dsql->Execute('admin_dm_showall');
        while ($row = $dsql->GetArray('admin_dm_showall')) {
            $rows[] = $row;
        }
        $dsql->ExecuteNoneQuery("UPDATE sea_danmaku_list SET status=1,hidden_reason='',update_time=$now WHERE status=3");
        if ($rows) {
            $showAllIds = array();
            foreach ($rows as $row) {
                $showAllIds[] = intval($row['cid']);
            }
            meili_sync_danmakus($showAllIds, 'upsert');
        }
        foreach ($rows as $row) {
            dm_add_event(intval($row['cid']), (string)$row['id'], 'restore');
        }
        $showAllMsg = '已将 ' . count($rows) . ' 条隐藏弹幕恢复为显示';
        if ($isAjax) {
            admin_dm_json(array('ok' => true, 'msg' => $showAllMsg, 'count' => count($rows)));
        }
        ShowMsg($showAllMsg, 'admin_dm.php');
    }
    if (in_array($do, array('delete', 'hide', 'restore'), true)) {
        if (!$ids) {
            if ($isAjax) {
                admin_dm_json(array('ok' => false, 'msg' => '请选择弹幕'), 400);
            }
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
        $newStatus = null;
        if ($do === 'delete') {
            $dsql->ExecuteNoneQuery("DELETE FROM sea_danmaku_list WHERE cid IN ($idList)");
            $dsql->ExecuteNoneQuery("DELETE FROM sea_danmaku_report WHERE cid IN ($idList)");
            $dsql->ExecuteNoneQuery("DELETE FROM sea_ai_censor WHERE src='danmaku' AND rid IN ($idList)");
            meili_sync_danmakus($ids, 'delete');
            foreach ($rows as $row) {
                dm_add_event(intval($row['cid']), (string)$row['id'], 'delete');
            }
        } else {
            $newStatus = $do === 'restore' ? 1 : 3;
            $reason = $do === 'hide' ? '管理员隐藏' : '';
            $safeReason = dm_escape($reason);
            $dsql->ExecuteNoneQuery("UPDATE sea_danmaku_list SET status=$newStatus,hidden_reason='$safeReason',update_time=$now WHERE cid IN ($idList)");
            meili_sync_danmakus($ids, 'upsert');
            foreach ($rows as $row) {
                if ($newStatus === 1) {
                    dm_add_event(intval($row['cid']), (string)$row['id'], 'restore');
                } else {
                    dm_add_event(intval($row['cid']), (string)$row['id'], 'hide');
                }
            }
        }
        if ($isAjax) {
            admin_dm_json(array('ok' => true, 'msg' => '操作成功', 'status' => $newStatus, 'ids' => array_values($ids)));
        }
        ShowMsg('操作成功', 'admin_dm.php?tab=danmaku');
    }
    if ($isAjax) {
        admin_dm_json(array('ok' => false, 'msg' => '未知操作'), 400);
    }
    ShowMsg('未知操作', '-1');
}

$tab = 'danmaku';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 30;
$offset = ($page - 1) * $limit;
$where = '1=1';
$keyword = trim((string)($_GET['keyword'] ?? ''));
$user = trim((string)($_GET['user'] ?? ''));
$statusOptions = array('all' => '全部状态', 'hide' => '隐藏', 'show' => '显示', 'reporthide' => '举报隐藏', 'adminhide' => '管理员隐藏');
$status = (string)($_GET['status'] ?? 'all');
if (!isset($statusOptions[$status])) {
    $status = 'all';
}
$vid = intval($_GET['vid'] ?? 0);
$sortOptions = array(
    'time_desc' => '发送时间 新→旧',
    'time_asc' => '发送时间 旧→新',
    'report_desc' => '举报数量 多→少',
    'vcount_desc' => '视频弹幕数 多→少',
);
$sort = (string)($_GET['sort'] ?? 'time_desc');
if (!isset($sortOptions[$sort])) {
    $sort = 'time_desc';
}
$orderSql = 'dm.time DESC, dm.cid DESC';
$sortJoin = '';
if ($sort === 'time_asc') {
    $orderSql = 'dm.time ASC, dm.cid ASC';
} elseif ($sort === 'report_desc') {
    $orderSql = 'dm.report_count DESC, dm.cid DESC';
} elseif ($sort === 'vcount_desc') {
    $sortJoin = ' LEFT JOIN (SELECT vid, COUNT(*) AS vcnt FROM sea_danmaku_list GROUP BY vid) vc ON vc.vid=dm.vid';
    $orderSql = 'vc.vcnt DESC, dm.cid DESC';
}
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
if ($status === 'hide') {
    $where .= " AND dm.status=3";
} elseif ($status === 'show') {
    $where .= " AND dm.status=1";
} elseif ($status === 'reporthide') {
    $where .= " AND dm.status=3 AND dm.hidden_reason LIKE '%举报%'";
} elseif ($status === 'adminhide') {
    $where .= " AND dm.status=3 AND dm.hidden_reason LIKE '%管理员%'";
}
$meiliStart = microtime(true);
$meiliAttempt = null;
$meiliUsed = false;
$meiliKeyword = '';
$meiliFilterSummary = '';
$meiliEligible = ($sort === 'time_desc' || $sort === 'time_asc')
    && !($keyword !== '' && $user !== '')
    && !($status === 'reporthide' || $status === 'adminhide')
    && ($keyword !== '' || $user !== '' || $vid > 0 || $status === 'hide' || $status === 'show' || $sort !== 'time_desc');
if ($meiliEligible) {
    $meiliFilters = array();
    if ($vid > 0) {
        $meiliFilters[] = meili_filter_eq('vid', $vid, true);
    }
    if ($status === 'hide') {
        $meiliFilters[] = meili_filter_eq('status', 3, true);
    } elseif ($status === 'show') {
        $meiliFilters[] = meili_filter_eq('status', 1, true);
    }
    $meiliFilterSummary = implode(' AND ', $meiliFilters);
    $meiliSort = $sort === 'time_asc' ? array('time:asc', 'id:asc') : array('time:desc', 'id:desc');
    $meiliOptions = array('filter_summary' => $meiliFilterSummary);
    if ($keyword !== '') {
        $meiliKeyword = stripslashes((string)$keyword);
        $meiliOptions['attributes_to_search_on'] = array('text');
    } elseif ($user !== '') {
        $meiliKeyword = stripslashes((string)$user);
        $meiliOptions['attributes_to_search_on'] = array('user');
    }
    if ($meiliKeyword !== '') {
        $meiliOptions['matching_strategy'] = 'all';
    }
    $meiliRes = meili_danmaku_search_rows($meiliKeyword, $meiliFilters, $meiliSort, $page, $limit, $meiliOptions);
    if ($meiliRes['ok']) {
        $total = intval($meiliRes['total']);
        $totalPages = max(1, (int)ceil($total / $limit));
        if ($page > $totalPages) {
            $page = $totalPages;
            $meiliRes = meili_danmaku_search_rows($meiliKeyword, $meiliFilters, $meiliSort, $page, $limit, $meiliOptions);
            if ($meiliRes['ok']) {
                $total = intval($meiliRes['total']);
                $totalPages = max(1, (int)ceil($total / $limit));
            }
        }
        if (!empty($meiliRes['ok'])) {
            $offset = ($page - 1) * $limit;
            $items = $meiliRes['rows'];
            $meiliUsed = true;
        }
    } elseif (!empty($meiliRes['attempted'])) {
        $meiliAttempt = $meiliRes;
    }
}
if (!$meiliUsed) {
    $totalRow = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_danmaku_list dm WHERE $where");
    $total = intval($totalRow['c'] ?? 0);
    $totalPages = max(1, (int)ceil($total / $limit));
    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $limit;
    }
    $dsql->SetQuery("SELECT dm.*,d.v_name FROM sea_danmaku_list dm LEFT JOIN sea_data d ON d.v_id=dm.vid$sortJoin WHERE $where ORDER BY $orderSql LIMIT $offset,$limit");
    $dsql->Execute('admin_dm_list');
    $items = array();
    while ($row = $dsql->GetArray('admin_dm_list')) {
        $items[] = $row;
    }
    if (is_array($meiliAttempt)) {
        meili_record_fallback('admin_dm', $meiliKeyword, $meiliFilterSummary, $meiliAttempt, $total, $meiliStart);
    }
}
$statusLabels = array(1 => '显示', 3 => '隐藏');

function admin_dm_source_tag($source)
{
    $raw = trim((string)$source);
    $key = strtolower($raw);
    $map = array(
        'web' => array(
            'label' => 'Web',
            'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>',
        ),
        'mobile' => array(
            'label' => 'Mobile',
            'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/></svg>',
        ),
        'tv' => array(
            'label' => 'TV',
            'icon' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="13" rx="2"/><path d="M8 3l4 4 4-4"/></svg>',
        ),
    );
    if (!isset($map[$key])) {
        return '<span class="dm-source">' . dm_e($raw !== '' ? $raw : '未知') . '</span>';
    }
    return '<span class="dm-source dm-src-' . $key . '">' . $map[$key]['icon'] . '<span>' . $map[$key]['label'] . '</span></span>';
}
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>弹幕管理</title>
<link href="img/style.css?v=20261213b" rel="stylesheet" type="text/css" />
<script src="js/common.js"></script>
<script src="js/main.js"></script>
<style>
.dm-wrap{padding:14px;font-size:13px}.dm-tabs{display:flex;gap:6px;margin-bottom:12px}.dm-tabs a{padding:7px 16px;border:1px solid #dfe3ea;border-radius:6px;text-decoration:none;color:#555}.dm-tabs a.on{background:#2f6fed;color:#fff;border-color:#2f6fed}.dm-filter{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:10px}.dm-filter input,.dm-filter select{height:32px;padding:0 8px;border:1px solid #d8dee8;border-radius:5px}.dm-filter .dist-btn{display:inline-flex;align-items:center;justify-content:center;height:32px;padding:0 16px;margin:0;box-sizing:border-box;line-height:1}.dm-wrap .dist-btn:hover{box-shadow:none}.dm-table{width:100%;border-collapse:collapse;background:#fff}.dm-table th,.dm-table td{padding:8px;border-bottom:1px solid #edf0f4;text-align:left;vertical-align:top}.dm-table th{background:#f6f8fb;white-space:nowrap}.dm-text{max-width:360px;word-break:break-all}.dm-muted{color:#8a94a6}.dm-status{display:inline-block;padding:1px 6px;border-radius:9px;background:#eef2f7;font-size:11px;line-height:16px}.dm-status.s0{background:#fff4df;color:#a86400}.dm-status.s1{background:#e7f8ee;color:#0a7d32}.dm-status.s2{background:#fdecec;color:#b42318}.dm-status.s3{background:#fff0e6;color:#b54708}.dm-report{display:inline-block;margin-top:3px;padding:0 6px;border-radius:8px;background:#f2f4f7;color:#667085;font-size:10px;line-height:15px}.dm-report.has{background:#fef3f2;color:#b42318}.dm-source{display:inline-flex;align-items:center;gap:3px;margin-top:4px;padding:0 6px 0 4px;border-radius:8px;background:#f2f4f7;color:#475467;font-size:10px;line-height:15px}.dm-source svg{width:11px;height:11px;flex:none}.dm-src-web{background:#eff4ff;color:#1552b8}.dm-src-mobile{background:#e7f8ee;color:#0a7d32}.dm-src-tv{background:#f4f0ff;color:#5b34b5}.dm-time{white-space:nowrap;color:#475467}.dm-actions{display:flex;gap:4px;flex-wrap:nowrap;white-space:nowrap;align-items:center}.dm-actions .dist-btn{flex:none;padding:2px 7px;font-size:11px;line-height:16px;border-radius:4px}.dm-batch-bar{display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin-top:10px;padding:10px;background:#fff;border:1px solid #edf0f4;border-radius:6px}.dm-batch-bar .dm-muted{margin-left:4px}.dm-checkall{display:inline-flex;align-items:center;gap:4px;cursor:pointer;white-space:nowrap}.dm-toast{position:fixed;left:50%;bottom:36px;transform:translate(-50%,12px);max-width:80%;padding:9px 16px;border-radius:6px;background:rgba(16,24,40,.9);color:#fff;font-size:13px;line-height:18px;opacity:0;pointer-events:none;transition:opacity .18s,transform .18s;z-index:9999}.dm-toast.show{opacity:1;transform:translate(-50%,0)}.dm-toast.error{background:#b42318}.dm-overlay{position:fixed;inset:0;background:rgba(16,24,40,.45);display:flex;align-items:center;justify-content:center;z-index:9998}.dm-modal{width:340px;max-width:92vw;background:#fff;border-radius:8px;padding:16px;box-shadow:0 12px 32px rgba(16,24,40,.2)}.dm-modal-title{font-size:14px;font-weight:600;color:#1d2939;margin-bottom:12px}.dm-modal-row{display:flex;align-items:center;gap:10px;margin-bottom:10px;color:#475467}.dm-modal-row input{flex:1;height:30px;border:1px solid #d0d5dd;border-radius:5px;padding:0 8px}.dm-modal-tip{color:#98a2b3;font-size:12px;line-height:18px;margin-bottom:12px}.dm-modal-actions{display:flex;justify-content:flex-end;gap:8px}.dm-pager{margin-top:12px;display:flex;gap:10px;align-items:center}.dm-inline{display:inline}
</style>
</head>
<body>
<script>if(parent.$('admincpnav')) parent.$('admincpnav').innerHTML='后台首页&nbsp;&raquo;&nbsp;扩展&nbsp;&raquo;&nbsp;弹幕管理';</script>
<div class="dm-wrap">
  <form method="get" class="dm-filter">
    <input type="hidden" name="tab" value="danmaku">
    <input name="keyword" value="<?php echo dm_e($keyword); ?>" placeholder="弹幕内容">
    <input name="user" value="<?php echo dm_e($user); ?>" placeholder="用户名">
    <input name="vid" value="<?php echo $vid > 0 ? $vid : ''; ?>" placeholder="影片ID" size="8">
    <select name="status">
      <?php foreach ($statusOptions as $key => $label) { ?><option value="<?php echo $key; ?>" <?php echo $status === $key ? 'selected' : ''; ?>><?php echo $label; ?></option><?php } ?>
    </select>
    <select name="sort">
      <?php foreach ($sortOptions as $key => $label) { ?><option value="<?php echo $key; ?>" <?php echo $sort === $key ? 'selected' : ''; ?>><?php echo $label; ?></option><?php } ?>
    </select>
    <button class="dist-btn primary" type="submit">筛选</button>
    <a class="dist-btn" href="admin_dm.php">重置</a>
    <button class="dist-btn" type="submit" form="dmShowAllForm" onclick="return confirm('将全部隐藏的弹幕恢复为显示？');">一键全部恢复</button>
  </form>
  <form method="post" id="dmShowAllForm" style="display:none">
    <?php echo admin_csrf_field(); ?>
    <input type="hidden" name="do" value="showall">
  </form>
  <form method="post" id="dmBatchForm" onsubmit="return confirm('确定执行所选操作？物理删除不可恢复。');">
    <?php echo admin_csrf_field(); ?>
    <input type="hidden" name="do" id="dmDo" value="">
    <table class="dm-table">
      <thead><tr><th><input type="checkbox" id="dmCheckAll" onchange="dmSetAll(this.checked)"></th><th>影片</th><th>弹幕内容</th><th>用户/时间点</th><th>状态/举报</th><th>发送时间/来源</th><th>操作</th></tr></thead>
      <tbody>
      <?php if (!$items) { ?><tr><td colspan="7" style="text-align:center;color:#999;padding:28px">暂无数据</td></tr><?php } ?>
      <?php foreach ($items as $row) { $cid = intval($row['cid']); $st = intval($row['status']); $vidRow = intval($row['vid']); $sourceNo = intval($row['source_no']); $episodeNo = intval($row['episode_no']); ?>
        <tr id="dm-row-<?php echo $cid; ?>" data-uid="<?php echo intval($row['uid']); ?>">
          <td><input class="dm-check" type="checkbox" name="ids[]" value="<?php echo $cid; ?>" onchange="dmSyncSelectAll()"></td>
          <td><strong><?php echo dm_e($row['v_name'] ?: '未知影片'); ?></strong> <?php if ($vidRow > 0) { ?><span class="dm-muted"><?php echo $vidRow; ?></span><?php } ?><?php if ($vidRow > 0) { ?><br><a href="../video/?<?php echo $vidRow; ?>-<?php echo $sourceNo; ?>-<?php echo $episodeNo; ?>&dmtime=<?php echo round(floatval($row['videotime']), 3); ?>" target="_blank">定位播放</a><?php } ?></td>
          <td class="dm-text"><?php echo dm_e($row['text']); ?><?php if ($row['hidden_reason'] !== '') { ?><br><small class="dm-muted"><?php echo dm_e($row['hidden_reason']); ?></small><?php } ?></td>
          <td><?php echo dm_e($row['user']); ?><br><span class="dm-muted"><?php echo gmdate('i:s', max(0, intval($row['videotime']))); ?> / <?php echo round(floatval($row['videotime']), 1); ?>s</span></td>
          <td><span class="dm-status s<?php echo $st; ?>"><?php echo $statusLabels[$st] ?? $st; ?></span><br><span class="dm-report<?php echo intval($row['report_count']) > 0 ? ' has' : ''; ?>">举报 <?php echo intval($row['report_count']); ?></span></td>
          <td class="dm-time"><?php echo date('Y-m-d H:i', intval($row['time'])); ?><br><?php echo admin_dm_source_tag($row['source']); ?></td>
          <td><div class="dm-actions" id="dm-actions-<?php echo $cid; ?>">
            <?php if ($st === 1) { ?><button type="button" class="dist-btn warn" onclick="dmRowAction(<?php echo $cid; ?>,'hide')">隐藏</button><?php } ?>
            <?php if ($st !== 1) { ?><button type="button" class="dist-btn primary" onclick="dmRowAction(<?php echo $cid; ?>,'restore')">恢复</button><?php } ?>
            <?php if (intval($row['uid']) > 0) { ?><button type="button" class="dist-btn" onclick="dmMuteOpen(<?php echo intval($row['uid']); ?>)">禁言</button><?php } ?>
            <button type="button" class="dist-btn danger" onclick="dmRowAction(<?php echo $cid; ?>,'delete')">删除</button>
          </div></td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
    <div class="dm-batch-bar">
      <label class="dm-checkall"><input type="checkbox" class="checkbox" id="dmSelectAll" style="margin:0" onchange="dmSetAll(this.checked)">全选</label>
      <button type="button" class="dist-btn warn" onclick="dmBatch('hide')">隐藏</button>
      <button type="button" class="dist-btn" onclick="dmBatch('restore')">恢复</button>
      <button type="button" class="dist-btn danger" onclick="dmBatch('delete')">彻底删除</button>
      <span class="dm-muted" id="dmSelectedTip">已选 0 条</span>
    </div>
  </form>
  <?php if ($total > 0) { ?>
  <?php echo admin_standard_pager($total, $page, $limit, array('tab' => $tab, 'keyword' => $keyword, 'user' => $user, 'status' => $status, 'vid' => $vid, 'sort' => $sort)); ?>
  <?php } ?>
</div>
<script>
function dmCheckedCount(){
  return document.querySelectorAll('.dm-check:checked').length;
}
function dmSetAll(checked){
  document.querySelectorAll('.dm-check').forEach(function(c){c.checked=checked;});
  dmSyncSelectAll();
}
function dmSyncSelectAll(){
  var total=document.querySelectorAll('.dm-check').length;
  var checked=dmCheckedCount();
  var all=total>0 && checked===total;
  document.getElementById('dmSelectAll').checked=all;
  document.getElementById('dmCheckAll').checked=all;
  document.getElementById('dmSelectedTip').textContent='已选 '+checked+' 条';
}
function dmBatch(action){
  var checked=document.querySelectorAll('.dm-check:checked');
  if(!checked.length){alert('请先选择弹幕');return;}
  if(action==='delete' && !confirm('彻底删除后不可恢复，确定继续？')) return;
  document.getElementById('dmDo').value=action;
  document.getElementById('dmBatchForm').submit();
}
function dmCsrf(){
  var meta=document.querySelector('meta[name="csrf-token"]');
  if(meta&&meta.content) return meta.content;
  var field=document.querySelector('#dmBatchForm input[name="csrf_token"]');
  return field?field.value:'';
}
function dmPost(params){
  var body=new URLSearchParams();
  body.append('csrf_token',dmCsrf());
  body.append('ajax','1');
  Object.keys(params).forEach(function(key){
    var value=params[key];
    if(Object.prototype.toString.call(value)==='[object Array]'){
      value.forEach(function(item){body.append(key,item);});
    }else{
      body.append(key,value);
    }
  });
  return fetch('admin_dm.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},body:body.toString()}).then(function(res){return res.json();});
}
function dmToast(msg,isError){
  var box=document.getElementById('dmToast');
  if(!box){box=document.createElement('div');box.id='dmToast';document.body.appendChild(box);}
  box.textContent=msg;
  box.className='dm-toast show'+(isError?' error':'');
  clearTimeout(box._timer);
  box._timer=setTimeout(function(){box.className='dm-toast';},2200);
}
function dmRowAction(cid,action){
  dmPost({'do':action,'ids[]':[cid]}).then(function(res){
    if(!res||!res.ok){dmToast((res&&res.msg)||'操作失败',true);return;}
    if(action==='delete'){
      dmRemoveRow(cid);
    }else{
      var tr=document.getElementById('dm-row-'+cid);
      var uid=tr?(parseInt(tr.getAttribute('data-uid'),10)||0):0;
      dmRenderRow(cid,res.status,uid);
    }
    dmToast(res.msg||'操作成功');
  }).catch(function(){dmToast('网络错误，请重试',true);});
}
function dmRenderRow(cid,status,uid){
  var tr=document.getElementById('dm-row-'+cid);
  if(!tr) return;
  var labels={1:'显示',3:'隐藏'};
  var badge=tr.querySelector('.dm-status');
  if(badge){badge.className='dm-status s'+status;badge.textContent=labels[status]||('状态'+status);}
  var acts=document.getElementById('dm-actions-'+cid);
  if(!acts) return;
  var html='';
  if(status!==1) html+='<button type="button" class="dist-btn primary" onclick="dmRowAction('+cid+',\'restore\')">恢复</button>';
  if(status===1) html+='<button type="button" class="dist-btn warn" onclick="dmRowAction('+cid+',\'hide\')">隐藏</button>';
  if(uid>0) html+='<button type="button" class="dist-btn" onclick="dmMuteOpen('+uid+')">禁言</button>';
  html+='<button type="button" class="dist-btn danger" onclick="dmRowAction('+cid+',\'delete\')">删除</button>';
  acts.innerHTML=html;
}
function dmRemoveRow(cid){
  var tr=document.getElementById('dm-row-'+cid);
  if(tr) tr.parentNode.removeChild(tr);
  var tbody=document.querySelector('.dm-table tbody');
  if(tbody&&!tbody.querySelector('tr')){
    tbody.innerHTML='<tr><td colspan="7" style="text-align:center;color:#999;padding:28px">暂无数据</td></tr>';
  }
  dmSyncSelectAll();
}
function dmMuteOpen(uid){
  var overlay=document.createElement('div');
  overlay.className='dm-overlay';
  overlay.innerHTML='<div class="dm-modal"><div class="dm-modal-title">禁言会员 UID:'+uid+'</div>'
    +'<div class="dm-modal-row"><label for="dmMuteDays">禁言天数</label><input id="dmMuteDays" type="text" inputmode="numeric" value="3"></div>'
    +'<div class="dm-modal-row"><label for="dmMuteReason">原因</label><input id="dmMuteReason" type="text" maxlength="255" value="弹幕违规"></div>'
    +'<div class="dm-modal-tip">数字表示禁言天数；0 为永久禁言；留空为解除禁言。</div>'
    +'<div class="dm-modal-actions"><button type="button" class="dist-btn" data-dm-cancel>取消</button><button type="button" class="dist-btn primary" data-dm-ok>确定</button></div></div>';
  document.body.appendChild(overlay);
  overlay.addEventListener('click',function(event){
    if(event.target===overlay||event.target.hasAttribute('data-dm-cancel')) overlay.parentNode.removeChild(overlay);
  });
  overlay.querySelector('[data-dm-ok]').addEventListener('click',function(){
    var days=overlay.querySelector('#dmMuteDays').value.trim();
    var reason=overlay.querySelector('#dmMuteReason').value.trim();
    if(days!==''&&!/^\d+$/.test(days)){dmToast('禁言天数只能为留空、0 或正整数',true);return;}
    dmPost({'do':'mute','uid':uid,'days':days,'reason':reason}).then(function(res){
      overlay.parentNode.removeChild(overlay);
      dmToast((res&&res.msg)||'操作完成',!res||!res.ok);
    }).catch(function(){dmToast('网络错误，请重试',true);});
  });
}
</script>
<?php viewFoot(); ?>
</body>
</html>

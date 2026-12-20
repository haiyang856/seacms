<?php
header('Content-Type:text/html;charset=utf-8');
require_once(dirname(__FILE__) . '/config.php');
require_once sea_INC . '/interaction.php';
require_once sea_INC . '/danmaku.php';
CheckPurview();

$type = (string)($_POST['type'] ?? $_GET['type'] ?? '');
$requestMType = $_POST['m_type'] ?? $_GET['m_type'] ?? null;
if ($type === '' && $requestMType !== null) {
    $type = intval($requestMType) === 1 ? 'newscomment' : 'comment';
}
if ($type === 'news') {
    $type = 'newscomment';
}
if (!in_array($type, array('danmaku', 'comment', 'newscomment'), true)) {
    $type = 'danmaku';
}
$mType = $type === 'newscomment' ? 1 : 0;
$isDanmaku = $type === 'danmaku';
$adminName = (string)($cuserLogin->userName ?? ($_SESSION['sea_admin_name'] ?? 'admin'));
$now = time();

function admin_report_redirect($type, $handle, $state, $page = 1)
{
    $query = http_build_query(array('type' => $type, 'handle' => $handle, 'state' => $state, 'page' => max(1, intval($page))));
    ShowMsg('操作成功', 'admin_report.php?' . $query);
    exit;
}

function admin_report_json($data, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function admin_report_fail($msg, $isAjax)
{
    if ($isAjax) {
        admin_report_json(array('ok' => false, 'msg' => $msg), 400);
    }
    ShowMsg($msg, '-1');
    exit;
}

function admin_report_status_meta($status)
{
    $status = intval($status);
    $map = array(
        1 => array('正常公开', 'visible'),
        3 => array('举报隐藏', 'hidden'),
    );
    return isset($map[$status]) ? $map[$status] : array('状态' . $status, 'pending');
}

function admin_report_scope($isDanmaku, $mType, $handle, $state)
{
    $reportTable = $isDanmaku ? ci_table('danmaku_report') : ci_table('comment_report');
    $contentTable = $isDanmaku ? ci_table('danmaku_list') : ci_table('comment');
    $idField = $isDanmaku ? 'cid' : 'id';
    $where = array('1=1');
    $pendingJoin = '';
    if ($isDanmaku) {
        if ($handle === 'pending') {
            $where[] = 'r.status=0';
        } elseif ($handle === 'done') {
            $pendingJoin = " LEFT JOIN $reportTable rp ON rp.cid=c.$idField AND rp.status=0";
            $where[] = 'rp.rid IS NULL';
        }
        if ($state === 'hidden') {
            $where[] = 'c.status=3';
        } elseif ($state === 'visible') {
            $where[] = 'c.status=1';
        }
    } else {
        $where[] = "c.m_type=$mType";
        if ($handle === 'pending') {
            $where[] = 'r.status=0';
        } elseif ($handle === 'done') {
            $pendingJoin = " LEFT JOIN $reportTable rp ON rp.cid=c.$idField AND rp.status=0 AND rp.m_type=$mType";
            $where[] = 'rp.rid IS NULL';
        }
        if ($state === 'hidden') {
            $where[] = 'c.report_hidden=1';
        } elseif ($state === 'visible') {
            $where[] = 'c.report_hidden=0';
        }
    }
    $reportTypeCondition = $isDanmaku ? '' : " AND r.m_type=$mType";
    $reportJoin = " INNER JOIN $reportTable r ON r.cid=c.$idField$reportTypeCondition";
    return array(
        'content_table' => $contentTable,
        'report_table' => $reportTable,
        'id_field' => $idField,
        'join' => $pendingJoin . $reportJoin,
        'where' => implode(' AND ', $where)
    );
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isAjax = (string)($_POST['ajax'] ?? '') === '1';
    $do = (string)($_POST['do'] ?? '');
    $cid = intval($_POST['cid'] ?? 0);
    $handle = (string)($_POST['handle'] ?? 'all');
    $state = (string)($_POST['state'] ?? 'all');
    $returnPage = max(1, intval($_POST['page'] ?? 1));
    if (!in_array($handle, array('all', 'pending', 'done'), true)) {
        $handle = 'all';
    }
    if (!in_array($state, array('all', 'hidden', 'visible'), true)) {
        $state = 'all';
    }
    if (in_array($do, array('approve_all', 'processed_all', 'delete_all_reports'), true)) {
        $scope = admin_report_scope($isDanmaku, $mType, $handle, $state);
        $contentTable = $scope['content_table'];
        $batchReportTable = $scope['report_table'];
        $batchIdField = $scope['id_field'];
        $batchJoin = $scope['join'];
        $batchWhere = $scope['where'];
        $batchIds = array();
        $dsql->SetQuery("SELECT DISTINCT c.$batchIdField AS id FROM $contentTable c $batchJoin WHERE $batchWhere");
        $dsql->Execute('admin_report_batch_ids');
        while ($batchRow = $dsql->GetArray('admin_report_batch_ids')) {
            $batchIds[] = intval($batchRow['id']);
        }
        $batchTypeCond = $isDanmaku ? '' : " AND m_type=$mType";
        $safeAdmin = ci_escape($adminName);
        if ($do === 'approve_all') {
            if ($batchIds) {
                $idList = implode(',', $batchIds);
                if ($isDanmaku) {
                    $restoreRows = array();
                    $dsql->SetQuery("SELECT cid,id FROM " . ci_table('danmaku_list') . " WHERE cid IN ($idList) AND status=3");
                    $dsql->Execute('admin_report_batch_hide');
                    while ($restoreRow = $dsql->GetArray('admin_report_batch_hide')) {
                        $restoreRows[] = $restoreRow;
                    }
                    if ($restoreRows) {
                        $dsql->ExecuteNoneQuery("UPDATE " . ci_table('danmaku_list') . " SET status=1,hidden_reason='',update_time=$now WHERE cid IN ($idList) AND status=3");
                        foreach ($restoreRows as $restoreRow) {
                            dm_add_event(intval($restoreRow['cid']), (string)$restoreRow['id'], 'restore');
                        }
                    }
                } else {
                    $hiddenIds = array();
                    $dsql->SetQuery("SELECT id FROM $contentTable WHERE id IN ($idList) AND report_hidden=1");
                    $dsql->Execute('admin_report_batch_hidden');
                    while ($hiddenRow = $dsql->GetArray('admin_report_batch_hidden')) {
                        $hiddenIds[] = intval($hiddenRow['id']);
                    }
                    if ($hiddenIds) {
                        $hiddenList = implode(',', $hiddenIds);
                        $dsql->ExecuteNoneQuery("UPDATE $contentTable SET report_hidden=0,hidden_reason='' WHERE id IN ($hiddenList)");
                        ci_delete_comment_caches($hiddenIds);
                    }
                }
                $dsql->ExecuteNoneQuery("UPDATE $batchReportTable SET status=1,handle_time=$now,handle_admin='$safeAdmin' WHERE cid IN ($idList)$batchTypeCond");
            }
            $batchMsg = $batchIds ? ('已驳回 ' . count($batchIds) . ' 条内容的举报，并恢复其可见性') : '当前筛选范围内没有需要驳回的举报';
        } elseif ($do === 'processed_all') {
            $batchCount = 0;
            if ($batchIds) {
                $idList = implode(',', $batchIds);
                $countRow = $dsql->GetOne("SELECT COUNT(*) AS num FROM $batchReportTable WHERE cid IN ($idList)$batchTypeCond");
                $batchCount = intval($countRow['num'] ?? 0);
                $dsql->ExecuteNoneQuery("UPDATE $batchReportTable SET status=1,handle_time=$now,handle_admin='$safeAdmin' WHERE cid IN ($idList)$batchTypeCond");
            }
            $batchMsg = $batchCount ? ('已将 ' . $batchCount . ' 条举报标记为已处理') : '当前筛选范围内没有待标记的举报';
        } else {
            $batchCount = 0;
            if ($batchIds) {
                $idList = implode(',', $batchIds);
                $countRow = $dsql->GetOne("SELECT COUNT(*) AS num FROM $batchReportTable WHERE cid IN ($idList)$batchTypeCond");
                $batchCount = intval($countRow['num'] ?? 0);
                $dsql->ExecuteNoneQuery("DELETE FROM $batchReportTable WHERE cid IN ($idList)$batchTypeCond");
            }
            $batchMsg = $batchCount ? ('已删除 ' . $batchCount . ' 条举报记录') : '当前筛选范围内没有可删除的举报';
        }
        if ($isAjax) {
            admin_report_json(array('ok' => true, 'msg' => $batchMsg, 'count' => count($batchIds)));
        }
        ShowMsg($batchMsg, 'admin_report.php?' . http_build_query(array('type' => $type, 'handle' => $handle, 'state' => $state)));
        exit;
    }
    if ($cid <= 0) {
        admin_report_fail('请指定有效内容 ID', $isAjax);
    }
    if (!in_array($do, array('hide', 'restore', 'approve', 'delete', 'processed'), true)) {
        admin_report_fail('未知复审操作', $isAjax);
    }

    if ($isDanmaku) {
        $row = $dsql->GetOne("SELECT cid,id,vid,status FROM " . ci_table('danmaku_list') . " WHERE cid=$cid LIMIT 1");
        if (!is_array($row)) {
            admin_report_fail('弹幕不存在或已删除', $isAjax);
        }
        $poolId = (string)$row['id'];
        if ($do === 'delete') {
            $dsql->ExecuteNoneQuery("DELETE FROM " . ci_table('danmaku_list') . " WHERE cid=$cid LIMIT 1");
            $dsql->ExecuteNoneQuery("DELETE FROM " . ci_table('danmaku_report') . " WHERE cid=$cid");
            $dsql->ExecuteNoneQuery("DELETE FROM " . ci_table('ai_censor') . " WHERE src='danmaku' AND rid=$cid");
            dm_add_event($cid, $poolId, 'delete');
            if ($isAjax) {
                admin_report_json(array('ok' => true, 'msg' => '已删除该弹幕及相关举报', 'deleted' => true));
            }
        } elseif ($do === 'processed' || $do === 'approve') {
            if ($do === 'approve') {
                $safeAdmin = ci_escape($adminName);
                $dsql->ExecuteNoneQuery("UPDATE " . ci_table('danmaku_list') . " SET status=1,hidden_reason='',update_time=$now WHERE cid=$cid");
                if (intval($row['status']) !== 1) {
                    dm_add_event($cid, $poolId, 'restore');
                }
            }
            $safeAdmin = ci_escape($adminName);
            $dsql->ExecuteNoneQuery("UPDATE " . ci_table('danmaku_report') . " SET status=1,handle_time=$now,handle_admin='$safeAdmin' WHERE cid=$cid");
            if ($isAjax) {
                $status = $do === 'approve' ? 1 : intval($row['status']);
                list($statusText, $statusClass) = admin_report_status_meta($status);
                admin_report_json(array(
                    'ok' => true,
                    'msg' => $do === 'approve' ? '已驳回举报并恢复该弹幕' : '已标记举报为已处理',
                    'hidden' => $status === 3,
                    'status_text' => $statusText,
                    'status_class' => $statusClass,
                    'reports_done' => true
                ));
            }
        } else {
            $status = $do === 'hide' ? 3 : 1;
            $reason = $do === 'hide' ? '管理员复审隐藏' : '';
            $safeReason = ci_escape($reason);
            $dsql->ExecuteNoneQuery("UPDATE " . ci_table('danmaku_list') . " SET status=$status,hidden_reason='$safeReason',update_time=$now WHERE cid=$cid");
            dm_add_event($cid, $poolId, $status === 1 ? 'restore' : 'hide');
            if ($isAjax) {
                list($statusText, $statusClass) = admin_report_status_meta($status);
                admin_report_json(array(
                    'ok' => true,
                    'msg' => $do === 'hide' ? '已隐藏该弹幕' : '已恢复该弹幕',
                    'hidden' => $status === 3,
                    'status_text' => $statusText,
                    'status_class' => $statusClass,
                    'reports_done' => false
                ));
            }
        }
    } else {
        $commentTable = ci_table('comment');
        $row = $dsql->GetOne("SELECT id,v_id,m_type,ischeck,report_hidden FROM $commentTable WHERE id=$cid AND m_type=$mType LIMIT 1");
        if (!is_array($row)) {
            admin_report_fail('评论不存在、已删除或类型不匹配', $isAjax);
        }
        if ($do === 'delete') {
            if (!ci_delete_comment($cid)) {
                admin_report_fail('评论删除失败，请稍后重试', $isAjax);
            }
            if ($isAjax) {
                admin_report_json(array('ok' => true, 'msg' => '已删除该评论及相关举报', 'deleted' => true));
            }
        } elseif ($do === 'processed') {
            $safeAdmin = ci_escape($adminName);
            $dsql->ExecuteNoneQuery("UPDATE " . ci_table('comment_report') . " SET status=1,handle_time=$now,handle_admin='$safeAdmin' WHERE cid=$cid AND m_type=$mType");
            if ($isAjax) {
                $isHidden = intval($row['report_hidden']) === 1;
                admin_report_json(array(
                    'ok' => true,
                    'msg' => '已标记举报为已处理',
                    'hidden' => $isHidden,
                    'status_text' => $isHidden ? '举报隐藏' : '正常公开',
                    'status_class' => $isHidden ? 'hidden' : 'visible',
                    'reports_done' => true
                ));
            }
        } else {
            $hidden = $do === 'hide' ? 1 : 0;
            $reason = $hidden ? '管理员复审隐藏' : '';
            if (!ci_set_comment_hidden($cid, $hidden, $adminName, $reason)) {
                admin_report_fail('评论状态更新失败', $isAjax);
            }
            if ($do === 'approve') {
                $safeAdmin = ci_escape($adminName);
                $dsql->ExecuteNoneQuery("UPDATE " . ci_table('comment_report') . " SET status=1,handle_time=$now,handle_admin='$safeAdmin' WHERE cid=$cid AND m_type=$mType");
            }
            if ($isAjax) {
                $isHidden = $hidden === 1;
                admin_report_json(array(
                    'ok' => true,
                    'msg' => $do === 'hide' ? '已隐藏该评论' : ($do === 'approve' ? '已驳回举报并恢复该评论' : '已恢复该评论'),
                    'hidden' => $isHidden,
                    'status_text' => $isHidden ? '举报隐藏' : '正常公开',
                    'status_class' => $isHidden ? 'hidden' : 'visible',
                    'reports_done' => $do === 'approve'
                ));
            }
        }
    }
    admin_report_redirect($type, $handle, $state, $returnPage);
}

$handle = (string)($_GET['handle'] ?? 'all');
$state = (string)($_GET['state'] ?? 'all');
$page = max(1, intval($_GET['page'] ?? 1));
if (!in_array($handle, array('all', 'pending', 'done'), true)) {
    $handle = 'all';
}
if (!in_array($state, array('all', 'hidden', 'visible'), true)) {
    $state = 'all';
}
$limit = 20;
$offset = ($page - 1) * $limit;
$scope = admin_report_scope($isDanmaku, $mType, $handle, $state);
$reportTable = $scope['report_table'];
$contentTable = $scope['content_table'];
$contentAlias = 'c';
$idField = $scope['id_field'];
$scopeJoin = $scope['join'];
$whereSql = $scope['where'];
if ($isDanmaku) {
    $join = " LEFT JOIN " . ci_table('data') . " v ON v.v_id=c.vid";
} elseif ($mType === 0) {
    $join = " LEFT JOIN " . ci_table('data') . " v ON v.v_id=c.v_id";
} else {
    $join = " LEFT JOIN " . ci_table('news') . " v ON v.n_id=c.v_id";
}
$join .= $scopeJoin;
$countRow = $dsql->GetOne("SELECT COUNT(DISTINCT c.$idField) AS num FROM $contentTable c $scopeJoin WHERE $whereSql");
$total = intval($countRow['num'] ?? 0);
$totalPages = max(1, (int)ceil($total / $limit));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $limit;
}
$select = $isDanmaku ? 'c.*,v.v_name' : 'c.*,v.' . ($mType === 1 ? 'n_title' : 'v_name') . ' AS content_title';
$order = $isDanmaku ? 'c.cid DESC' : 'c.id DESC';
$items = array();
$dsql->SetQuery("SELECT DISTINCT $select FROM $contentTable c $join WHERE $whereSql ORDER BY $order LIMIT $offset,$limit");
$dsql->Execute('admin_report_content');
while ($row = $dsql->GetArray('admin_report_content')) {
    $items[] = $row;
}

$reportsByCid = array();
if ($items) {
    $cids = array();
    foreach ($items as $item) {
        $cids[] = intval($item[$idField]);
    }
    $cidList = implode(',', $cids);
    $reporterJoin = " LEFT JOIN " . ci_table('member') . " u ON u.id=r.uid";
    $typeCondition = $isDanmaku ? '' : " AND r.m_type=$mType";
    $dsql->SetQuery("SELECT r.*,u.username AS reporter_name FROM $reportTable r $reporterJoin WHERE r.cid IN ($cidList)$typeCondition ORDER BY r.rid DESC");
    $dsql->Execute('admin_report_rows');
    while ($report = $dsql->GetArray('admin_report_rows')) {
        $reportsByCid[intval($report['cid'])][] = $report;
    }
}

$mutedUids = array();
if ($items) {
    $authorUids = array();
    foreach ($items as $item) {
        $itemUid = intval($item['uid']);
        if ($itemUid > 0) {
            $authorUids[$itemUid] = $itemUid;
        }
    }
    if ($authorUids) {
        $uidList = implode(',', array_values($authorUids));
        $dsql->SetQuery("SELECT DISTINCT uid FROM " . ci_table('danmaku_mute') . " WHERE uid IN ($uidList) AND (until=0 OR until>$now)");
        $dsql->Execute('admin_report_mutes');
        while ($muteRow = $dsql->GetArray('admin_report_mutes')) {
            $mutedUids[intval($muteRow['uid'])] = true;
        }
    }
}

$threshold = intval(ci_config('report_hide', 5));
$pendingReports = array('danmaku' => 0, 'comment' => 0, 'newscomment' => 0);
// 仅按举报记录统计待处理条数；查询失败时保持为 0，不阻断页面。
$pendingCountSql = array(
    'danmaku' => "SELECT COUNT(*) AS num FROM " . ci_table('danmaku_report') . " WHERE status=0",
    'comment' => "SELECT COUNT(*) AS num FROM " . ci_table('comment_report') . " WHERE status=0 AND m_type=0",
    'newscomment' => "SELECT COUNT(*) AS num FROM " . ci_table('comment_report') . " WHERE status=0 AND m_type=1",
);
foreach ($pendingCountSql as $pendingType => $countSql) {
    $countRow = @$dsql->GetOne($countSql);
    if (is_array($countRow)) {
        $pendingReports[$pendingType] = intval($countRow['num'] ?? 0);
    }
}
$tabLinks = array(
    'danmaku' => '弹幕',
    'comment' => '视频评论',
    'newscomment' => '新闻评论',
);
function admin_report_time($value)
{
    $value = (string)$value;
    if ($value === '' || $value === '0') {
        return '-';
    }
    if (ctype_digit($value)) {
        return date('Y-m-d H:i', intval($value));
    }
    return $value;
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<title>举报复审</title>
<link href="img/style.css?v=20261213b" rel="stylesheet" type="text/css" />
<script src="js/common.js"></script>
<script src="js/main.js"></script>
<style>
.ci-wrap{padding:16px;font-size:13px;color:#344054}.ci-tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px}.ci-tabs a{padding:7px 16px;border:1px solid #d8dee8;border-radius:6px;text-decoration:none;color:#475467;background:#fff}.ci-tabs a.on{background:#2f6fed;border-color:#2f6fed;color:#fff}.ci-tab-count{display:inline-block;min-width:18px;height:18px;line-height:18px;padding:0 5px;margin-left:6px;border-radius:9px;background:#d92d20;color:#fff;font-size:11px;font-weight:600;text-align:center;vertical-align:1px;box-sizing:border-box}.ci-tabs a.on .ci-tab-count{background:#fff;color:#d92d20}.ci-note{padding:9px 12px;background:#f5f8ff;border:1px solid #d9e4ff;border-radius:6px;color:#475467;line-height:20px;margin-bottom:12px}.ci-filters{display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;background:#fff;border:1px solid #e4e7ec;border-radius:8px;padding:12px;margin-bottom:14px}.ci-field{display:flex;flex-direction:column;gap:5px}.ci-field label{font-size:12px;color:#667085}.ci-field select{height:35px;padding:0 8px;border:1px solid #d0d5dd;border-radius:5px;min-width:130px;box-sizing:border-box;margin:0}.ci-btn{display:inline-block;padding:5px 10px;border:1px solid #d0d5dd;border-radius:5px;background:#fff;color:#344054;text-decoration:none;cursor:pointer;line-height:18px;font-size:12px;box-sizing:border-box;margin:0}.ci-filters>.ci-btn{height:35px;padding:0 13px;display:inline-flex;align-items:center;justify-content:center}.ci-btn.primary{background:#2f6fed;border-color:#2f6fed;color:#fff}.ci-btn.danger{color:#b42318;border-color:#f0b4ae}.ci-btn.warn{color:#b54708;border-color:#f0d3ae}.ci-card{background:#fff;border:1px solid #e4e7ec;border-radius:8px;margin-bottom:12px;overflow:hidden}.ci-card-head{display:flex;justify-content:space-between;gap:12px;padding:10px 13px;background:#f8fafc;border-bottom:1px solid #edf0f4;flex-wrap:wrap}.ci-card-title{font-weight:600;color:#1d2939}.ci-meta{color:#667085;line-height:20px}.ci-body{display:grid;grid-template-columns:minmax(280px,1.15fr) minmax(320px,1fr);gap:0}.ci-content{padding:13px;border-right:1px solid #edf0f4;min-width:0}.ci-content-text{margin:8px 0;padding:10px;background:#f9fafb;border-radius:6px;line-height:21px;white-space:pre-wrap;word-break:break-word;max-height:190px;overflow:auto}.ci-reports{padding:11px 13px;min-width:0}.ci-report{padding:7px 0;border-bottom:1px dashed #eaecf0;line-height:20px;word-break:break-word}.ci-report:last-child{border-bottom:0}.ci-reason{display:inline-block;padding:1px 7px;border-radius:9px;background:#fff0e6;color:#b54708;margin-right:5px}.ci-detail{color:#475467}.ci-badge{display:inline-block;padding:2px 8px;border-radius:10px;font-size:12px;white-space:nowrap}.ci-badge.pending{background:#fff4df;color:#a86400}.ci-badge.done{background:#e7f8ee;color:#0a7d32}.ci-badge.hidden{background:#fdecec;color:#b42318}.ci-badge.visible{background:#e7f8ee;color:#0a7d32}.ci-actions{display:flex;gap:6px;flex-wrap:wrap;padding:10px 13px;border-top:1px solid #edf0f4;background:#fcfcfd}.ci-actions form{margin:0}.ci-pager{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin:14px 0}.ci-empty{text-align:center;color:#98a2b3;padding:38px;background:#fff;border:1px solid #e4e7ec;border-radius:8px}.ci-danger-note{color:#b42318}.ci-btn:disabled{opacity:.6;cursor:default}.ci-toast{position:fixed;left:50%;top:24px;transform:translateX(-50%);padding:9px 18px;border-radius:6px;background:#101828;color:#fff;line-height:20px;z-index:9999;opacity:0;pointer-events:none;transition:opacity .2s}.ci-toast.show{opacity:1}.ci-toast.error{background:#b42318}.ci-overlay{position:fixed;inset:0;background:rgba(16,24,40,.45);z-index:9998;display:flex;align-items:center;justify-content:center}.ci-modal{background:#fff;border-radius:8px;padding:16px;width:340px;max-width:92vw;box-shadow:0 12px 32px rgba(16,24,40,.2)}.ci-modal-title{font-weight:600;margin-bottom:12px}.ci-modal-row{display:flex;flex-direction:column;gap:5px;margin-bottom:10px}.ci-modal-row label{font-size:12px;color:#667085}.ci-modal-row input{height:34px;padding:0 9px;border:1px solid #d0d5dd;border-radius:5px;box-sizing:border-box;margin:0}.ci-modal-tip{color:#98a2b3;font-size:12px;line-height:18px;margin-bottom:12px}.ci-modal-actions{display:flex;justify-content:flex-end;gap:8px}
@media(max-width:960px){.ci-body{grid-template-columns:1fr}.ci-content{border-right:0;border-bottom:1px solid #edf0f4}.ci-card-head{display:block}.ci-card-head>*{margin-bottom:5px}}
</style>
</head>
<body>
<script>if(parent.$('admincpnav')) parent.$('admincpnav').innerHTML='后台首页&nbsp;&raquo;&nbsp;扩展&nbsp;&raquo;&nbsp;举报复审';</script>
<div class="ci-wrap" data-type="<?php echo ci_e($type); ?>" data-handle="<?php echo ci_e($handle); ?>" data-state="<?php echo ci_e($state); ?>" data-page="<?php echo $page; ?>">
  <nav class="ci-tabs">
    <?php foreach ($tabLinks as $key => $label) { ?><a href="admin_report.php?type=<?php echo $key; ?>" class="<?php echo $type === $key ? 'on' : ''; ?>"><?php echo $label; ?><?php if ($pendingReports[$key] > 0) { ?><span class="ci-tab-count" title="待处理举报 <?php echo $pendingReports[$key]; ?> 条"><?php echo $pendingReports[$key]; ?></span><?php } ?></a><?php } ?>
  </nav>
  <div class="ci-note">
    当前统一自动隐藏阈值：<strong><?php echo $threshold; ?></strong> 次。
    <?php if ($threshold === 0) { ?>阈值为 0 时不自动隐藏，但举报仍会记录并进入复审。<?php } else { ?>不同会员有效举报达到阈值后自动隐藏。<?php } ?>
    评论“隐藏/恢复”只改变是否公开，不改变其他信息；删除会同时清理举报记录和评论缓存。
  </div>

  <form method="get" action="admin_report.php" class="ci-filters">
    <input type="hidden" name="type" value="<?php echo ci_e($type); ?>">
    <div class="ci-field"><label for="handle">举报处理</label><select id="handle" name="handle">
      <option value="all" <?php echo $handle === 'all' ? 'selected' : ''; ?>>全部举报</option>
      <option value="pending" <?php echo $handle === 'pending' ? 'selected' : ''; ?>>待处理</option>
      <option value="done" <?php echo $handle === 'done' ? 'selected' : ''; ?>>已处理</option>
    </select></div>
    <div class="ci-field"><label for="state">内容状态</label><select id="state" name="state">
      <option value="all" <?php echo $state === 'all' ? 'selected' : ''; ?>>全部内容状态</option>
      <option value="hidden" <?php echo $state === 'hidden' ? 'selected' : ''; ?>>举报隐藏</option>
      <option value="visible" <?php echo $state === 'visible' ? 'selected' : ''; ?>>正常公开</option>
    </select></div>
    <button class="ci-btn primary" type="submit">筛选</button>
    <a class="ci-btn" href="admin_report.php?type=<?php echo ci_e($type); ?>">重置</a>
    <button type="button" class="ci-btn" onclick="reportBatch('approve_all')">一键驳回所有</button>
    <button type="button" class="ci-btn" onclick="reportBatch('processed_all')">一键标记已处理所有</button>
    <button type="button" class="ci-btn danger" onclick="reportBatch('delete_all_reports')">一键删除所有举报</button>
  </form>

  <?php if (!$items) { ?><div class="ci-empty">当前分区和筛选条件下没有被举报内容</div><?php } ?>
  <?php foreach ($items as $item) {
      $cid = intval($item[$idField]);
      $reports = $reportsByCid[$cid] ?? array();
      $pendingCount = 0;
      foreach ($reports as $report) {
          if (intval($report['status']) === 0) {
              $pendingCount++;
          }
      }
      if ($isDanmaku) {
          $status = intval($item['status']);
          $hidden = $status === 3;
          $statusText = array(1 => '正常公开', 3 => '举报隐藏')[$status] ?? ('状态' . $status);
          $author = (string)$item['user'];
          $vid = intval($item['vid']);
          $contentTitle = (string)($item['v_name'] ?: ('影片 ID:' . $vid));
          $contentText = (string)$item['text'];
          $contentMeta = '弹幕 #' . $cid . ' / 影片 ' . $vid . ' / 发送者 UID:' . intval($item['uid']) . ' ' . $author;
      } else {
          $hidden = ci_comment_is_hidden($item);
          $statusText = $hidden ? '举报隐藏' : '正常公开';
          $author = (string)$item['username'];
          $vid = intval($item['v_id']);
          $contentTitle = (string)($item['content_title'] ?: (($mType === 1 ? '新闻 ID:' : '影片 ID:') . $vid));
          $contentText = (string)$item['msg'];
          $contentMeta = '评论 #' . $cid . ' / 内容 ID ' . $vid . ' / 发布者 UID:' . intval($item['uid']) . ' ' . $author;
      }
  ?>
  <article class="ci-card" data-cid="<?php echo $cid; ?>" data-hidden="<?php echo $hidden ? 1 : 0; ?>">
    <div class="ci-card-head">
      <div><span class="ci-card-title"><?php echo ci_e($contentTitle); ?></span><br><span class="ci-meta"><?php echo ci_e($contentMeta); ?></span></div>
      <div>
        <span class="ci-badge ci-status-badge <?php echo $hidden ? 'hidden' : 'visible'; ?>"><?php echo ci_e($statusText); ?></span>
        <span class="ci-badge ci-report-badge <?php echo $pendingCount > 0 ? 'pending' : 'done'; ?>"><?php echo $pendingCount > 0 ? '待处理 ' . $pendingCount : '举报已处理'; ?></span>
        <span class="ci-meta">记录举报 <?php echo count($reports); ?> 条</span>
      </div>
    </div>
    <div class="ci-body">
      <div class="ci-content">
        <div class="ci-meta">发布时间：<?php echo admin_report_time($item[$isDanmaku ? 'time' : 'dtime'] ?? 0); ?><?php if (!empty($item['hidden_reason'])) { ?> / <?php echo ci_e($item['hidden_reason']); ?><?php } ?></div>
        <div class="ci-content-text"><?php echo ci_e($contentText); ?></div>
        <?php if (intval($item['uid']) > 0) { $authorUid = intval($item['uid']); $authorMuted = !empty($mutedUids[$authorUid]); ?><button type="button" class="ci-btn" data-uid="<?php echo $authorUid; ?>" data-name="<?php echo ci_e($author); ?>"<?php echo $authorMuted ? ' disabled' : ''; ?> onclick="reportMuteOpen(this)"><?php echo $authorMuted ? '已禁言' : '禁言发布者'; ?></button><?php } ?>
      </div>
      <div class="ci-reports">
        <?php if (!$reports) { ?><div class="ci-meta">举报明细已随内容删除或不存在。</div><?php } ?>
        <?php foreach ($reports as $report) { ?>
        <div class="ci-report">
          <span class="ci-reason"><?php echo ci_e($report['reason']); ?></span>
          <span class="ci-badge <?php echo intval($report['status']) === 0 ? 'pending' : 'done'; ?>"><?php echo intval($report['status']) === 0 ? '待处理' : '已处理'; ?></span><br>
          <strong><?php echo ci_e($report['reporter_name'] ?: ('UID:' . intval($report['uid']))); ?></strong>
          <span class="ci-meta">(UID:<?php echo intval($report['uid']); ?>) · <?php echo admin_report_time($report[$isDanmaku ? 'time' : 'addtime'] ?? 0); ?></span>
          <?php if (trim((string)$report['detail']) !== '') { ?><div class="ci-detail">补充：<?php echo ci_e($report['detail']); ?></div><?php } ?>
          <?php if (intval($report['status']) === 1 && !empty($report['handle_admin'])) { ?><div class="ci-meta">处理人：<?php echo ci_e($report['handle_admin']); ?> <?php echo admin_report_time($report['handle_time']); ?></div><?php } ?>
        </div>
        <?php } ?>
      </div>
    </div>
    <div class="ci-actions">
      <button type="button" class="ci-btn <?php echo $hidden ? '' : 'warn'; ?>" data-do="toggle" onclick="reportToggle(this)"><?php echo $hidden ? '恢复内容' : '隐藏内容'; ?></button>
      <button type="button" class="ci-btn primary" onclick="reportAction(this,'approve')">驳回举报</button>
      <button type="button" class="ci-btn" onclick="reportAction(this,'processed')">仅标记已处理</button>
      <button type="button" class="ci-btn danger" onclick="reportAction(this,'delete')">删除内容</button>
    </div>
  </article>
  <?php } ?>

  <?php if ($total > 0) { ?>
  <?php echo admin_standard_pager($total, $page, $limit, array('type' => $type, 'handle' => $handle, 'state' => $state)); ?>
  <?php } ?>
</div>
<script>
function reportCsrf(){
  var meta=document.querySelector('meta[name="csrf-token"]');
  if(meta&&meta.content) return meta.content;
  var field=document.querySelector('input[name="csrf_token"]');
  return field?field.value:'';
}
function reportEsc(value){
  return String(value).replace(/[&<>"']/g,function(c){
    return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
  });
}
function reportToast(msg,isError){
  var box=document.getElementById('ciToast');
  if(!box){box=document.createElement('div');box.id='ciToast';document.body.appendChild(box);}
  box.textContent=msg;
  box.className='ci-toast show'+(isError?' error':'');
  clearTimeout(box._timer);
  box._timer=setTimeout(function(){box.className='ci-toast';},2600);
}
function reportPost(params){
  var wrap=document.querySelector('.ci-wrap');
  var body=new URLSearchParams();
  body.append('csrf_token',reportCsrf());
  body.append('ajax','1');
  body.append('type',wrap?wrap.getAttribute('data-type'):'');
  body.append('handle',wrap?wrap.getAttribute('data-handle'):'all');
  body.append('state',wrap?wrap.getAttribute('data-state'):'all');
  body.append('page',wrap?wrap.getAttribute('data-page'):'1');
  Object.keys(params).forEach(function(key){body.append(key,params[key]);});
  return fetch('admin_report.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},body:body.toString()}).then(function(res){return res.json();});
}
function reportBatch(action){
  var tips={
    approve_all:'确定驳回当前筛选范围内的所有举报？被举报隐藏的内容将恢复显示。',
    processed_all:'确定将当前筛选范围内的所有举报标记为已处理？',
    delete_all_reports:'确定删除当前筛选范围内的所有举报记录？举报记录不可恢复，内容本身不受影响。'
  };
  if(!confirm(tips[action]||'确定执行该操作？')) return;
  var btns=document.querySelectorAll('.ci-filters button');
  btns.forEach(function(b){b.disabled=true;});
  reportPost({do:action,cid:0}).then(function(res){
    btns.forEach(function(b){b.disabled=false;});
    if(!res||!res.ok){
      reportToast((res&&res.msg)||'操作失败',true);
      return;
    }
    reportToast(res.msg||'操作成功');
    setTimeout(function(){location.reload();},800);
  }).catch(function(){
    btns.forEach(function(b){b.disabled=false;});
    reportToast('网络错误，请重试',true);
  });
}
function reportSetBusy(card,busy){
  card.querySelectorAll('.ci-actions button').forEach(function(b){b.disabled=busy;});
}
function reportApplyState(card,res){
  if(typeof res.hidden==='boolean') card.setAttribute('data-hidden',res.hidden?'1':'0');
  var badge=card.querySelector('.ci-status-badge');
  if(badge&&res.status_text){
    badge.textContent=res.status_text;
    badge.className='ci-badge ci-status-badge '+(res.status_class||'pending');
  }
  var toggle=card.querySelector('.ci-actions button[data-do="toggle"]');
  if(toggle&&typeof res.hidden==='boolean'){
    toggle.textContent=res.hidden?'恢复内容':'隐藏内容';
    toggle.className='ci-btn'+(res.hidden?'':' warn');
  }
}
function reportMarkReports(card){
  var badge=card.querySelector('.ci-report-badge');
  if(badge){badge.textContent='举报已处理';badge.className='ci-badge ci-report-badge done';}
  card.querySelectorAll('.ci-report .ci-badge').forEach(function(b){b.textContent='已处理';b.className='ci-badge done';});
}
function reportToggle(btn){
  var card=btn.closest('.ci-card');
  if(!card) return;
  reportAction(btn,card.getAttribute('data-hidden')==='1'?'restore':'hide');
}
function reportAction(btn,action){
  var card=btn.closest('.ci-card');
  if(!card) return;
  var cid=parseInt(card.getAttribute('data-cid'),10)||0;
  if(cid<=0) return;
  if(action==='delete'&&!confirm('确定彻底删除该内容？举报记录将一并删除，且不可恢复。')) return;
  reportSetBusy(card,true);
  reportPost({do:action,cid:cid}).then(function(res){
    reportSetBusy(card,false);
    if(!res||!res.ok){
      reportToast((res&&res.msg)||'操作失败',true);
      return;
    }
    if(res.deleted){
      card.parentNode.removeChild(card);
      reportToast(res.msg||'已删除');
      return;
    }
    reportApplyState(card,res);
    if(res.reports_done) reportMarkReports(card);
    if(action==='approve'){
      btn.textContent='已驳回';
      btn.disabled=true;
    }
    reportToast(res.msg||'操作成功');
  }).catch(function(){
    reportSetBusy(card,false);
    reportToast('网络错误，请重试',true);
  });
}
function reportMuteOpen(btn){
  var uid=parseInt(btn.getAttribute('data-uid'),10)||0;
  if(uid<=0) return;
  var name=btn.getAttribute('data-name')||'';
  var overlay=document.createElement('div');
  overlay.className='ci-overlay';
  overlay.innerHTML='<div class="ci-modal"><div class="ci-modal-title">禁言发布者 UID:'+uid+(name?'（'+reportEsc(name)+'）':'')+'</div>'
    +'<div class="ci-modal-row"><label for="reportMuteDays">禁言天数</label><input id="reportMuteDays" type="text" inputmode="numeric" value="3"></div>'
    +'<div class="ci-modal-row"><label for="reportMuteReason">原因</label><input id="reportMuteReason" type="text" maxlength="255" value="违规内容被举报"></div>'
    +'<div class="ci-modal-tip">数字表示禁言天数；0 为永久禁言；留空为解除禁言。</div>'
    +'<div class="ci-modal-actions"><button type="button" class="ci-btn" data-ci-cancel>取消</button><button type="button" class="ci-btn primary" data-ci-ok>确定</button></div></div>';
  document.body.appendChild(overlay);
  overlay.addEventListener('click',function(event){
    if(event.target===overlay||event.target.hasAttribute('data-ci-cancel')) overlay.parentNode.removeChild(overlay);
  });
  overlay.querySelector('[data-ci-ok]').addEventListener('click',function(){
    var days=overlay.querySelector('#reportMuteDays').value.trim();
    var reason=overlay.querySelector('#reportMuteReason').value.trim();
    if(days!==''&&!/^\d+$/.test(days)){reportToast('禁言天数只能为留空、0 或正整数',true);return;}
    var body=new URLSearchParams();
    body.append('csrf_token',reportCsrf());
    body.append('ajax','1');
    body.append('do','set');
    body.append('uid',uid);
    body.append('days',days);
    body.append('reason',reason);
    fetch('admin_mute.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},body:body.toString()})
      .then(function(res){return res.json();})
      .then(function(res){
        overlay.parentNode.removeChild(overlay);
        if(res&&res.ok){
          btn.textContent='已禁言';
          btn.disabled=true;
        }
        reportToast((res&&res.msg)||'操作完成',!res||!res.ok);
      })
      .catch(function(){reportToast('网络错误，请重试',true);});
  });
}
</script>
<?php viewFoot(); ?>
</body>
</html>

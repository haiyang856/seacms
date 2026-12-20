<?php
/**
 * 用户中心 - 我的弹幕
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}
require_once sea_INC . '/danmaku.php';

$uid = intval($uid ?? 0);

// 删除本人弹幕
if ($member_action === 'del_dm') {
    member_csrf_check(true);
    $cid = intval($_POST['cid'] ?? $_GET['cid'] ?? 0);
    if ($cid > 0) {
        dm_delete_mine($uid, $cid);
    }
    ShowMsg('恭喜，成功删除一条弹幕！', 'index.php?action=danmaku');
    exit();
}

$page = max(1, intval($_GET['page'] ?? 1));
$data = dm_mine($uid, $page, 20, -1);
$pageInfo = member_pagination($data['total'], 20);
$data = dm_mine($uid, $pageInfo['page'], 20, -1);
$rows = array();
foreach ($data['items'] as $item) {
    $linkHtml = '';
    if ($item['vid'] > 0) {
        $video = $dsql->GetOne('SELECT tid,v_name FROM sea_data WHERE v_id=' . intval($item['vid']));
        if (is_array($video)) {
            $link = getPlayLink2(intval($video['tid']), $item['vid'], '', '', $item['source_no'], $item['episode_no']);
            $link .= (strpos($link, '?') === false ? '?' : '&') . 'dmtime=' . round($item['time'], 3);
            $linkHtml = '<a href="' . member_e($link) . '" target="_blank">跳到该时间点</a>';
        }
    }
    $rows[] = array(
        'cid' => intval($item['cid']),
        'title' => member_e($item['video_title'] ?: '影片已删除'),
        'linkhtml' => $linkHtml,
        'msg' => member_e($item['text']),
        'time' => date('Y-m-d H:i', intval($item['send_time'])),
        'playtime' => gmdate('i:s', max(0, intval($item['time']))),
        'delurl' => member_url('del_dm', 'cid=' . intval($item['cid']) . '&csrf_token=' . urlencode(member_csrf_token()))
    );
}
$memberTpl->setLoop('danmaku', $rows);
member_set_page($pageInfo, 'index.php?action=danmaku');
member_set('totalcount', $data['total']);
member_render('danmaku.html');

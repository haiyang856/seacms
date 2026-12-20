<?php
/**
 * 用户中心 - 视频购买记录
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}

$row = $dsql->GetOne("SELECT COUNT(DISTINCT b.vid) AS dd FROM sea_buy b STRAIGHT_JOIN sea_data d ON d.v_id=b.vid WHERE b.uid=$uid");
$total = is_array($row) ? intval($row['dd']) : 0;
$pageInfo = member_pagination($total, 20);
$offset = $pageInfo['offset'];
$pageSize = $pageInfo['pagesize'];

$rows = array();
$items = array();
$vids = array();
$dsql->SetQuery("SELECT b.vid,MAX(b.kptime) AS kptime FROM sea_buy b STRAIGHT_JOIN sea_data d ON d.v_id=b.vid WHERE b.uid=$uid GROUP BY b.vid ORDER BY kptime DESC LIMIT $offset,$pageSize");
$dsql->Execute('member_buy');
while ($item = $dsql->GetArray('member_buy')) {
    $items[] = $item;
    $vid = intval($item['vid']);
    $vids[$vid] = $vid;
}

$videos = array();
if (!empty($vids)) {
    $vidList = implode(',', $vids);
    $dsql->SetQuery("select v_id,v_hit,v_state,v_pic,v_name,v_enname,v_note,v_addtime,tid from sea_data where v_id IN ($vidList)");
    $dsql->Execute('member_buy_data');
    while ($video = $dsql->GetArray('member_buy_data')) {
        $videos[intval($video['v_id'])] = $video;
    }
}

foreach ($items as $item) {
    $vid = intval($item['vid']);
    if (!isset($videos[$vid]) || !is_array($videos[$vid])) {
        continue;
    }
    $video = $videos[$vid];
    $link = getContentLink($video['tid'], $item['vid'], "", date('Y-n', $video['v_addtime']), $video['v_enname']);
    $rows[] = array(
        'vid' => $vid,
        'name' => member_e($video['v_name']),
        'link' => member_e($link),
        'pic' => member_e($video['v_pic']),
        'hit' => intval($video['v_hit']),
        'state' => member_e($video['v_state']),
        'note' => member_e($video['v_note']),
        'time' => MyDate('', $item['kptime'])
    );
}
$memberTpl->setLoop('buy', $rows);
member_set_page($pageInfo, 'index.php?action=buy');
member_set('totalcount', $total);

member_render('buy.html');

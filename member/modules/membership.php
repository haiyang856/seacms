<?php
/**
 * 用户中心 - 会员购买记录 / 购买会员组
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}

//购买会员组
if ($member_action == 'hyz') {
    member_csrf_check(true);
    $gidBuy = intval($gid ?? 0);
    if (empty($gidBuy)) {
        ShowMsg("请选择要购买的会员组", "index.php?action=cc");
        exit;
    }
    $mon = intval($mon ?? 0);
    if (!in_array($mon, array(1, 3, 6, 12), true)) {
        ShowMsg("请选择要购买的时长", "index.php?action=cc");
        exit;
    }
    require_once(sea_ROOT . '/include/vip_purchase.php');
    $result = vip_purchase_create($uid, $gidBuy, $mon, 'web');
    if (empty($result['ok'])) {
        ShowMsg($result['msg'], "-1");
        exit;
    }
    $_SESSION['sea_user_group'] = intval($result['data']['gid']);
    ShowMsg("恭喜！购买会员组成功！", "index.php?action=cc");
    exit;
}

$uname = $dsql->realescape((string)($_SESSION['sea_user_name'] ?? ''));
$row = $dsql->GetOne("select count(id) as dd from sea_hyzbuy where uname='$uname'");
$total = is_array($row) ? intval($row['dd']) : 0;
$pageInfo = member_pagination($total, 20);
$offset = $pageInfo['offset'];
$pageSize = $pageInfo['pagesize'];

$rows = array();
$dsql->SetQuery("select * from sea_hyzbuy where uname='$uname' ORDER BY paytime DESC limit $offset,$pageSize");
$dsql->Execute('member_membership');
while ($item = $dsql->GetArray('member_membership')) {
    $rows[] = array(
        'time' => MyDate('', $item['paytime']),
        'mon' => intval($item['mon']),
        'points' => intval($item['paypoints']),
        'gname' => member_e(member_group_name($item['gid']))
    );
}
$memberTpl->setLoop('membership', $rows);
member_set_page($pageInfo, 'index.php?action=buy2');
member_set('totalcount', $total);

member_render('membership.html');

<?php
/**
 * 会员组购买统一服务（Web 会员中心与 App 接口共用）
 * 通过行锁 + 条件扣分保证积分、会员组、购买记录一致，防止负数购买与并发双花
 */

function vip_purchase_discount($mon)
{
    $map = array(1 => 'cfg_vipoff_1', 3 => 'cfg_vipoff_3', 6 => 'cfg_vipoff_6', 12 => 'cfg_vipoff_12');
    if (!isset($map[$mon])) {
        return 1;
    }
    $key = $map[$mon];
    $val = isset($GLOBALS[$key]) ? floatval($GLOBALS[$key]) : 0;
    return $val > 0 ? $val : 1;
}

/**
 * 购买会员组
 *
 * @param int    $uid    会员 ID
 * @param int    $gidBuy 目标会员组 ID
 * @param int    $mon    购买时长（仅允许 1/3/6/12 个月）
 * @param string $source 来源标识（web/app）
 * @return array ['ok'=>bool,'code'=>int,'msg'=>string,'data'=>array]
 */
function vip_purchase_create($uid, $gidBuy, $mon, $source = 'web')
{
    global $dsql;

    $uid = intval($uid);
    if ($uid <= 0) {
        return array('ok' => false, 'code' => 401, 'msg' => '请先登录');
    }
    $gidBuy = intval($gidBuy);
    if ($gidBuy <= 2) {
        return array('ok' => false, 'code' => 400, 'msg' => '请选择要购买的会员组');
    }
    $mon = intval($mon);
    if (!in_array($mon, array(1, 3, 6, 12), true)) {
        return array('ok' => false, 'code' => 400, 'msg' => '请选择要购买的时长');
    }

    $group = $dsql->GetOne("SELECT gid,gname,g_upgrade FROM sea_member_group WHERE gid=$gidBuy");
    if (!is_array($group)) {
        return array('ok' => false, 'code' => 404, 'msg' => '会员组不存在');
    }
    $upgrade = intval($group['g_upgrade']);
    if ($upgrade <= 0) {
        return array('ok' => false, 'code' => 400, 'msg' => '该会员组不可购买');
    }
    $price = intval(round($upgrade * $mon * vip_purchase_discount($mon)));
    if ($price <= 0) {
        return array('ok' => false, 'code' => 400, 'msg' => '会员价格异常');
    }

    if (empty($dsql->linkID)) {
        $dsql->Open(false);
    }
    if (!@mysqli_begin_transaction($dsql->linkID)) {
        return array('ok' => false, 'code' => 500, 'msg' => '系统繁忙，请稍后重试');
    }

    $member = $dsql->GetOne("SELECT id,username,points,gid,vipendtime FROM sea_member WHERE id=$uid LIMIT 1 FOR UPDATE");
    if (!is_array($member)) {
        @mysqli_rollback($dsql->linkID);
        return array('ok' => false, 'code' => 404, 'msg' => '会员信息不存在');
    }

    $points = intval($member['points']);
    if ($points < $price) {
        @mysqli_rollback($dsql->linkID);
        return array('ok' => false, 'code' => 400, 'msg' => '积分不足');
    }

    $now = time();
    $currentGid = intval($member['gid']);
    $currentEnd = intval($member['vipendtime']);
    $baseTime = ($currentGid === $gidBuy && $currentEnd > 0) ? $currentEnd : $now;
    $vipendtime = $baseTime + 2678400 * $mon;
    $newPoints = $points - $price;

    // 条件更新再次约束余额，防止任何绕过的并发扣减
    $updateSql = "UPDATE sea_member SET points=points-$price,gid=$gidBuy,vipendtime='$vipendtime' WHERE id=$uid AND points>=$price LIMIT 1";
    $affected = intval($dsql->ExecuteNoneQuery2($updateSql));
    if ($affected !== 1) {
        @mysqli_rollback($dsql->linkID);
        return array('ok' => false, 'code' => 400, 'msg' => '积分不足');
    }

    $unameEsc = $dsql->realescape((string)$member['username']);
    $insertSql = "INSERT INTO sea_hyzbuy(uname,gid,paypoints,mon,paytime) VALUES('$unameEsc',$gidBuy,$price,$mon,$now)";
    $inserted = intval($dsql->ExecuteNoneQuery2($insertSql));
    if ($inserted !== 1) {
        @mysqli_rollback($dsql->linkID);
        return array('ok' => false, 'code' => 500, 'msg' => '开通失败，请稍后重试');
    }

    if (!@mysqli_commit($dsql->linkID)) {
        @mysqli_rollback($dsql->linkID);
        return array('ok' => false, 'code' => 500, 'msg' => '开通失败，请稍后重试');
    }

    // 分销计佣在购买事务提交后执行，避免嵌套事务提前提交购买结果
    if (is_file(sea_ROOT . '/include/dist/bootstrap.php')) {
        require_once(sea_ROOT . '/include/dist/bootstrap.php');
        if (function_exists('dist_commission_on_consume')) {
            dist_commission_on_consume($uid, $price, 2, $gidBuy, dist_new_no('H'));
            dist_try_activate($uid);
        }
    }

    return array(
        'ok' => true,
        'code' => 200,
        'msg' => '会员开通成功',
        'data' => array(
            'uid' => $uid,
            'username' => (string)$member['username'],
            'gid' => $gidBuy,
            'gname' => (string)$group['gname'],
            'mon' => $mon,
            'price' => $price,
            'points' => $newPoints,
            'vipendtime' => $vipendtime
        )
    );
}

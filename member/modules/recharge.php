<?php
/**
 * 用户中心 - 充值记录（充值卡 / 在线充值 / 分销提成）与充值卡充值
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}
require_once(sea_INC . '/netpay/order.php');

//充值卡充值
if ($member_action == 'cz') {
    member_csrf_check();
    $key = isset($_POST['cckkey']) ? trim((string)$_POST['cckkey']) : '';
    $key = RemoveXSS(stripslashes($key));
    if ($key === '' || !preg_match('/^[0-9A-Za-z_\-]{6,80}$/', $key)) {
        ShowMsg('充值卡号格式不正确', 'index.php?action=buy3');
        exit;
    }
    $card = sea_db_get_one('SELECT id,climit,status,uid FROM sea_cck WHERE ckey=? LIMIT 1', 's', [$key]);
    if (!is_array($card)) {
        ShowMsg('充值卡不存在，请核对后重试', 'index.php?action=buy3');
        exit;
    }
    $points = intval($card['climit']);
    if ($points <= 0) {
        ShowMsg('充值卡面值异常，请联系管理员', 'index.php?action=buy3');
        exit;
    }
    $cardId = intval($card['id']);
    $uname = (string)$_SESSION['sea_user_name'];
    $ip = substr((string)netpay_client_ip(), 0, 45);
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 255) : '';
    $now = time();
    $orderno = 'C' . $cardId . '_' . substr(hash('sha256', 'card:' . $cardId . ':' . $uid), 0, 20);
    $prior = sea_db_get_one('SELECT id,status FROM sea_paylog WHERE orderno=? AND uid=? AND card_id=? LIMIT 1', 'sii', [$orderno, $uid, $cardId]);
    if (is_array($prior) && intval($prior['status']) === 1) {
        ShowMsg('该充值已到账，请勿重复兑换', 'index.php?action=buy3');
        exit;
    }
    if (intval($card['status']) !== 0 && intval($card['uid']) !== $uid) {
        ShowMsg('该充值卡已被使用', 'index.php?action=buy3');
        exit;
    }
    try {
        sea_db_tx_begin();
        $claimed = sea_db_execute("UPDATE sea_cck SET status='1',usetime=NOW(),uname=?,uid=?,rtype=1 WHERE id=? AND status='0'", 'sii', [$uname, $uid, $cardId]);
        if ($claimed['affected_rows'] !== 1) throw new RuntimeException('card_used');
        $credited = sea_db_execute("UPDATE sea_member SET points=points+? WHERE id=?", 'ii', [$points, $uid]);
        if ($credited['affected_rows'] !== 1) throw new RuntimeException('member_update_failed');
        $log = sea_db_execute("INSERT INTO sea_paylog
            (orderno,uid,uname,rtype,channel,amount,currency,points,ratio,status,trade_no,card_id,card_key,parent_uid,dist_level,dist_rate,remark,ip,user_agent,ext,addtime,paytime)
            VALUES (?,?,?,1,'card',0,'POINTS',?,0,1,'',?,'',0,0,0,'充值卡充值',?,?,'',?,?)",
            'sisiissii', [$orderno, $uid, $uname, $points, $cardId, $ip, $ua, $now, $now]);
        $paylogId = intval($log['insert_id']);
        if ($paylogId <= 0) throw new RuntimeException('paylog_insert_failed');
        $linked = sea_db_execute('UPDATE sea_cck SET paylog_id=? WHERE id=? AND uid=?', 'iii', [$paylogId, $cardId, $uid]);
        if ($linked['affected_rows'] !== 1) throw new RuntimeException('card_link_failed');
        sea_db_tx_commit();
    } catch (Throwable $e) {
        sea_db_tx_rollback();
        if ($e->getMessage() === 'card_used' || sea_db_is_duplicate($e)) {
            ShowMsg('该充值卡已被使用或已处理，请勿重复提交', 'index.php?action=buy3');
        } else {
            error_log('[WEB RECHARGE CARD] uid=' . $uid . ' card=' . $cardId . ' err=' . intval($e->getCode()));
            ShowMsg('充值未完成，请稍后核对余额或联系管理员', 'index.php?action=buy3');
        }
        exit;
    }
    ShowMsg('恭喜！充值成功，' . $points . ' 积分已到账！', 'index.php?action=buy3');
    exit;
}

//记录类型筛选：0 全部 1 充值卡 2 在线支付 3 分销 7 其它（签到/推广链接/注册赠送）
$currt = isset($_GET['t']) ? intval($_GET['t']) : 0;
if (!in_array($currt, array(0, 1, 2, 3, 7), true)) {
    $currt = 0;
}
$where = "uid={$uid}";
if ($currt === 7) {
    $where .= " AND rtype IN (4,5,6)";
} elseif ($currt > 0) {
    $where .= " AND rtype={$currt}";
}
$row = $dsql->GetOne("SELECT COUNT(*) AS dd FROM sea_paylog WHERE {$where}");
$total = is_array($row) ? intval($row['dd']) : 0;
$pageInfo = member_pagination($total, 20);
$offset = $pageInfo['offset'];
$pageSize = $pageInfo['pagesize'];

$rows = array();
$dsql->SetQuery("SELECT * FROM sea_paylog WHERE {$where} ORDER BY id DESC limit {$offset},{$pageSize}");
$dsql->Execute('member_recharge');
while ($item = $dsql->GetArray('member_recharge')) {
    $rtype = intval($item['rtype']);
    $status = intval($item['status']);
    $currency = strtoupper($item['currency']);
    $amount = number_format(floatval($item['amount']), 2, '.', '');
    if ($currency === 'USDT') {
        $amountText = rtrim(rtrim($amount, '0'), '.') . ' USDT';
    } elseif (floatval($amount) > 0 && $currency === 'CNY') {
        $amountText = '￥' . $amount;
    } else {
        $amountText = '-';
    }
    $rows[] = array(
        'time'        => date('Y-m-d H:i:s', intval($item['addtime'])),
        'type'        => member_e(netpay_rtype_name($rtype)),
        'typeclass'   => 'rtype-' . $rtype,
        'channel'     => member_e(netpay_channel_name($item['channel'])),
        'amount'      => member_e($amountText),
        'points'      => intval($item['points']),
        'status'      => member_e(netpay_status_name($status)),
        'statusclass' => in_array($status, array(0, 1, 4), true) ? 'pstatus-' . $status : 'pstatus-unknown',
        'orderno'     => member_e($item['orderno']),
        'paylink'     => ($status === 0 && $rtype === 2)
            ? '<a href="index.php?action=netpay&do=pay&orderno=' . member_e(rawurlencode($item['orderno'])) . '" style="margin-left:6px;color:#2563eb;white-space:nowrap;">继续支付</a>'
            : '',
        'remark'      => member_e($item['remark']),
    );
}
$memberTpl->setLoop('recharge', $rows);
member_set_page($pageInfo, 'index.php?action=buy3' . ($currt > 0 ? '&t=' . $currt : ''));

$summary = netpay_summary($uid);
member_sets(array(
    'total'           => $total,
    'currt'           => $currt,
    'sum_card_points' => number_format($summary['card_points']),
    'sum_online_cny'  => number_format($summary['online_cny'], 2, '.', ''),
    'sum_online_usdt' => rtrim(rtrim(number_format($summary['online_usdt'], 2, '.', ''), '0'), '.'),
    'sum_dist_points' => number_format($summary['dist_points']),
    'sum_sign_points' => number_format($summary['sign_points']),
    'sum_promo_points' => number_format($summary['promo_points']),
    'sum_reg_points' => number_format($summary['reg_points']),
));

member_render('recharge.html');

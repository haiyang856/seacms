<?php
/**
 * 在线充值支付完成同步跳转
 * MPAY / Stripe / PayPal 在此完成同步验单与入账，其余渠道直接跳回充值记录
 */
@ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);

require_once(dirname(dirname(__FILE__)) . '/common.php');
require_once(dirname(__FILE__) . '/order.php');

$channel = isset($_GET['channel']) ? strtolower(trim((string)$_GET['channel'])) : '';
$memberBase = netpay_base_url() . '/member/index.php';
$target = $memberBase . '?action=buy3&paydone=1';

if (isset($_GET['canceled'])) {
    $target = $memberBase . '?action=netpay';
} elseif ($channel === 'mpay') {
    require_once(dirname(__FILE__) . '/mpay.php');
    $result = netpay_mpay_handle_return($_GET);
    if (!empty($result['ok'])) {
        $credit = netpay_credit_order(
            $result['orderno'],
            isset($result['trade_no']) ? $result['trade_no'] : '',
            isset($result['amount']) ? $result['amount'] : null,
            'mpay'
        );
        if (empty($credit['ok'])) {
            $target = $memberBase . '?action=netpay';
        }
    } else {
        $target = $memberBase . '?action=netpay';
    }
} elseif ($channel === 'stripe' || $channel === 'paypal') {
    require_once(dirname(__FILE__) . '/' . $channel . '.php');
    if ($channel === 'stripe') {
        $result = netpay_stripe_handle_return($_GET);
    } else {
        $result = netpay_paypal_handle_return($_GET);
    }
    if (!empty($result['ok'])) {
        $credit = netpay_credit_order(
            $result['orderno'],
            isset($result['trade_no']) ? $result['trade_no'] : '',
            isset($result['amount']) ? $result['amount'] : null,
            $channel
        );
        if (empty($credit['ok'])) {
            $target = $memberBase . '?action=netpay';
        }
    } else {
        $target = $memberBase . '?action=netpay';
    }
}

header('Location: ' . $target, true, 302);
exit;

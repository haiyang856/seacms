<?php
/**
 * 在线充值支付回调统一入口
 * 访问方式：/include/netpay/notify.php?channel=alipay|alipay_face|wechat|mazfu|mpay|usdt|stripe|paypal
 */
@ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);

require_once(dirname(dirname(__FILE__)) . '/common.php');
require_once(dirname(__FILE__) . '/order.php');

$channel = isset($_GET['channel']) ? strtolower(trim((string)$_GET['channel'])) : '';
if (!in_array($channel, array('alipay', 'alipay_face', 'wechat', 'mazfu', 'mpay', 'usdt', 'stripe', 'paypal'), true)) {
    http_response_code(400);
    echo 'invalid channel';
    exit;
}

/**
 * 统一处理验签结果
 */
function netpay_notify_handle($result, $channel)
{
    if (!empty($result['ok'])) {
        $credit = netpay_credit_order($result['orderno'], $result['trade_no'], $result['amount'], $channel);
        if ($credit['ok']) {
            return true;
        }
        return false;
    }
    if (!empty($result['ignore'])) {
        return true;
    }
    return false;
}

if ($channel === 'alipay' || $channel === 'alipay_face') {
    header('Content-Type: text/plain; charset=utf-8');
    require_once(dirname(__FILE__) . '/alipay.php');
    $result = netpay_alipay_verify_notify($_POST);
    echo netpay_notify_handle($result, $channel) ? 'success' : 'fail';
    exit;
}

if ($channel === 'wechat') {
    header('Content-Type: text/xml; charset=utf-8');
    require_once(dirname(__FILE__) . '/wechat.php');
    $raw = file_get_contents('php://input');
    $result = netpay_wechat_verify_notify($raw);
    echo netpay_wechat_reply(netpay_notify_handle($result, 'wechat'), isset($result['error']) ? $result['error'] : '');
    exit;
}

if ($channel === 'mazfu') {
    header('Content-Type: text/plain; charset=utf-8');
    require_once(dirname(__FILE__) . '/mazfu.php');
    $input = array_merge($_GET, $_POST);
    // channel 是本站路由参数，不属于第三方签名数据，必须排除后再验签
    unset($input['channel']);
    $result = netpay_mazfu_verify_notify($input);
    echo netpay_notify_handle($result, 'mazfu') ? 'success' : 'fail';
    exit;
}

if ($channel === 'mpay') {
    header('Content-Type: text/plain; charset=utf-8');
    require_once(dirname(__FILE__) . '/mpay.php');
    // MPAY 通知地址中已有的查询参数（包含本站 channel）会一并参与签名，保留原始 GET 参数验签
    $result = netpay_mpay_verify_notify($_GET);
    echo netpay_notify_handle($result, 'mpay') ? 'success' : 'fail';
    exit;
}

if ($channel === 'usdt') {
    header('Content-Type: text/plain; charset=utf-8');
    require_once(dirname(__FILE__) . '/usdt.php');
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        echo 'fail';
        exit;
    }
    $result = netpay_usdt_verify_notify($data);
    $ok = netpay_notify_handle($result, 'usdt');
    echo $ok ? 'ok' : 'fail';
    exit;
}

if ($channel === 'stripe') {
    header('Content-Type: text/plain; charset=utf-8');
    require_once(dirname(__FILE__) . '/stripe.php');
    $raw = file_get_contents('php://input');
    $sig = isset($_SERVER['HTTP_STRIPE_SIGNATURE']) ? (string)$_SERVER['HTTP_STRIPE_SIGNATURE'] : '';
    $result = netpay_stripe_verify_notify($raw, $sig);
    if (netpay_notify_handle($result, 'stripe')) {
        echo 'success';
    } else {
        http_response_code(400);
        echo 'fail';
    }
    exit;
}

if ($channel === 'paypal') {
    header('Content-Type: text/plain; charset=utf-8');
    require_once(dirname(__FILE__) . '/paypal.php');
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    $result = netpay_paypal_verify_notify(is_array($data) ? $data : array());
    if (netpay_notify_handle($result, 'paypal')) {
        echo 'ok';
    } else {
        http_response_code(400);
        echo 'fail';
    }
    exit;
}

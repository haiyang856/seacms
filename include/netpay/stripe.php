<?php
/**
 * Stripe Checkout（托管收银台，信用卡收单）
 * 文档：https://docs.stripe.com/api/checkout/sessions
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}
require_once(dirname(__FILE__) . '/order.php');

function netpay_stripe_api_base($config)
{
    $base = isset($config['stripe_api_base']) && $config['stripe_api_base'] !== ''
        ? $config['stripe_api_base'] : 'https://api.stripe.com';
    return rtrim($base, '/');
}

/**
 * 调用 Stripe API（body 为 null 时使用 GET）
 */
function netpay_stripe_request($path, $body, $config, $timeout = 20)
{
    $payload = null;
    if ($body !== null) {
        $payload = is_array($body) ? http_build_query($body) : (string)$body;
    }
    $headers = array(
        'Authorization: Bearer ' . $config['stripe_secret_key'],
        'Content-Type: application/x-www-form-urlencoded',
        'Accept: application/json',
    );
    return netpay_http_request(netpay_stripe_api_base($config) . $path, $payload, $headers, $timeout);
}

/**
 * @return array ok/data|error
 */
function netpay_stripe_json($resp)
{
    if (empty($resp['ok'])) {
        return array(false, isset($resp['error']) ? $resp['error'] : 'HTTP 请求失败');
    }
    $data = json_decode($resp['body'], true);
    if (!is_array($data)) {
        return array(false, 'Stripe 返回数据异常');
    }
    if (isset($data['error'])) {
        $msg = isset($data['error']['message']) ? $data['error']['message'] : '未知错误';
        return array(false, (string)$msg);
    }
    return array(true, $data);
}

function netpay_stripe_create($order)
{
    $config = netpay_load_config();
    if ($config['stripe_enable'] !== 'on') {
        return array('ok' => false, 'error' => 'Stripe 支付未开启');
    }
    if ($config['stripe_secret_key'] === '' || !netpay_url_is_valid($config['stripe_api_base'])) {
        return array('ok' => false, 'error' => 'Stripe 配置不完整');
    }
    $charge = netpay_order_charge($order, 'stripe');
    if ($charge === false) {
        return array('ok' => false, 'error' => 'Stripe 收款币种或汇率配置无效');
    }
    $unitAmount = intval(round($charge['value'] * 100));
    if ($unitAmount <= 0) {
        return array('ok' => false, 'error' => 'Stripe 支付金额无效');
    }
    $subject = mb_substr($config['pay_subject'], 0, 120, 'UTF-8') . '-' . $order['orderno'];
    $params = array(
        'mode'                                    => 'payment',
        'payment_method_types[0]'                 => 'card',
        'client_reference_id'                     => $order['orderno'],
        'success_url'                             => netpay_return_url('stripe') . '&session_id={CHECKOUT_SESSION_ID}',
        'cancel_url'                              => netpay_return_url('stripe') . '&canceled=1',
        'line_items[0][quantity]'                 => '1',
        'line_items[0][price_data][currency]'     => strtolower($charge['currency']),
        'line_items[0][price_data][unit_amount]'  => (string)$unitAmount,
        'line_items[0][price_data][product_data][name]' => $subject,
        'metadata[orderno]'                       => $order['orderno'],
    );
    list($ok, $data) = netpay_stripe_json(netpay_stripe_request('/v1/checkout/sessions', $params, $config));
    if (!$ok) {
        return array('ok' => false, 'error' => 'Stripe 下单失败：' . $data);
    }
    $url = isset($data['url']) ? (string)$data['url'] : '';
    if (!netpay_url_is_valid($url)) {
        return array('ok' => false, 'error' => 'Stripe 未返回有效收银台地址');
    }
    return array('ok' => true, 'type' => 'redirect', 'url' => $url);
}

/**
 * 校验 Stripe Checkout Session，并返回统一入账结果
 */
function netpay_stripe_session_result($session)
{
    if (!is_array($session)) {
        return array('ok' => false, 'error' => 'Stripe 会话数据异常');
    }
    $orderno = '';
    if (isset($session['metadata']['orderno'])) {
        $orderno = trim((string)$session['metadata']['orderno']);
    }
    if ($orderno === '' && isset($session['client_reference_id'])) {
        $orderno = trim((string)$session['client_reference_id']);
    }
    if (!preg_match('/^[0-9A-Za-z]{6,64}$/', $orderno)) {
        return array('ok' => false, 'error' => 'Stripe 订单号无效');
    }
    $paymentStatus = isset($session['payment_status']) ? strtolower((string)$session['payment_status']) : '';
    if ($paymentStatus !== 'paid') {
        return array('ok' => false, 'error' => 'Stripe 支付未完成', 'pending' => true, 'ignore' => true);
    }
    $order = netpay_get_order($orderno);
    if (empty($order)) {
        return array('ok' => false, 'error' => 'Stripe 订单不存在');
    }
    $charge = netpay_order_charge($order, 'stripe');
    if ($charge === false) {
        return array('ok' => false, 'error' => 'Stripe 订单币种配置异常');
    }
    $currency = isset($session['currency']) ? strtolower((string)$session['currency']) : '';
    if ($currency !== '' && $currency !== strtolower($charge['currency'])) {
        return array('ok' => false, 'error' => 'Stripe 收款币种不匹配');
    }
    $paidMinor = isset($session['amount_total']) ? intval($session['amount_total']) : 0;
    if (abs($paidMinor / 100 - $charge['value']) > 0.01) {
        return array('ok' => false, 'error' => 'Stripe 支付金额不匹配');
    }
    if (!empty($session['payment_intent'])) {
        $tradeNo = (string)$session['payment_intent'];
    } elseif (!empty($session['id'])) {
        $tradeNo = (string)$session['id'];
    } else {
        $tradeNo = '';
    }
    return array('ok' => true, 'orderno' => $orderno, 'trade_no' => $tradeNo, 'amount' => null);
}

/**
 * 同步跳回：查询 Session 完成入账校验
 */
function netpay_stripe_handle_return($query)
{
    $config = netpay_load_config();
    if ($config['stripe_enable'] !== 'on' || $config['stripe_secret_key'] === '') {
        return array('ok' => false, 'error' => 'Stripe 支付未开启');
    }
    $sessionId = isset($query['session_id']) ? trim((string)$query['session_id']) : '';
    if (!preg_match('/^cs_[0-9A-Za-z_]{10,200}$/', $sessionId)) {
        return array('ok' => false, 'error' => 'Stripe 会话号无效');
    }
    list($ok, $data) = netpay_stripe_json(netpay_stripe_request('/v1/checkout/sessions/' . rawurlencode($sessionId), null, $config));
    if (!$ok) {
        return array('ok' => false, 'error' => 'Stripe 查询失败：' . $data);
    }
    if (!isset($data['id']) || $data['id'] !== $sessionId) {
        return array('ok' => false, 'error' => 'Stripe 会话不匹配');
    }
    return netpay_stripe_session_result($data);
}

/**
 * Stripe Webhook 签名：Stripe-Signature: t=时间戳,v1=签名
 */
function netpay_stripe_verify_signature($payload, $sigHeader, $secret)
{
    $secret = trim((string)$secret);
    $sigHeader = trim((string)$sigHeader);
    if ($secret === '' || $sigHeader === '') {
        return false;
    }
    $timestamp = null;
    $signatures = array();
    foreach (explode(',', $sigHeader) as $part) {
        $kv = explode('=', trim($part), 2);
        if (count($kv) !== 2) {
            continue;
        }
        if ($kv[0] === 't') {
            $timestamp = intval($kv[1]);
        } elseif ($kv[0] === 'v1') {
            $signatures[] = $kv[1];
        }
    }
    if ($timestamp === null || empty($signatures) || abs(time() - $timestamp) > 300) {
        return false;
    }
    $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
    foreach ($signatures as $signature) {
        if (hash_equals($expected, $signature)) {
            return true;
        }
    }
    return false;
}

function netpay_stripe_verify_notify($raw, $sigHeader)
{
    $config = netpay_load_config();
    if (empty($config['stripe_webhook_secret'])) {
        return array('ok' => false, 'error' => 'Stripe Webhook 密钥未配置');
    }
    $event = json_decode((string)$raw, true);
    if (!is_array($event)) {
        return array('ok' => false, 'error' => 'Stripe 通知数据异常');
    }
    if (!netpay_stripe_verify_signature((string)$raw, $sigHeader, $config['stripe_webhook_secret'])) {
        return array('ok' => false, 'error' => 'Stripe 签名验证失败');
    }
    $type = isset($event['type']) ? (string)$event['type'] : '';
    if (!in_array($type, array('checkout.session.completed', 'checkout.session.async_payment_succeeded'), true)) {
        return array('ok' => false, 'ignore' => true, 'error' => '忽略的事件');
    }
    $object = isset($event['data']['object']) ? $event['data']['object'] : array();
    return netpay_stripe_session_result($object);
}

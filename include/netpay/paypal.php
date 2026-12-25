<?php
/**
 * PayPal Orders v2（国际收单，同步跳回自动 capture）
 * 文档：https://developer.paypal.com/docs/api/orders/v2/
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}
require_once(dirname(__FILE__) . '/order.php');

function netpay_paypal_api_base($config)
{
    $base = isset($config['paypal_api_base']) && $config['paypal_api_base'] !== ''
        ? $config['paypal_api_base'] : 'https://api-m.paypal.com';
    return rtrim($base, '/');
}

/**
 * 获取 PayPal OAuth2 访问令牌（进程内缓存）
 */
function netpay_paypal_token($config)
{
    static $cache = array();
    $cacheKey = netpay_paypal_api_base($config) . '|' . $config['paypal_client_id'] . '|' . md5((string)$config['paypal_client_secret']);
    if (isset($cache[$cacheKey]) && $cache[$cacheKey]['expire'] > time() + 30) {
        return $cache[$cacheKey]['token'];
    }
    $basic = base64_encode($config['paypal_client_id'] . ':' . $config['paypal_client_secret']);
    $resp = netpay_http_request(
        netpay_paypal_api_base($config) . '/v1/oauth2/token',
        'grant_type=client_credentials',
        array(
            'Authorization: Basic ' . $basic,
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: application/json',
        ),
        20
    );
    if (empty($resp['ok'])) {
        return '';
    }
    $data = json_decode($resp['body'], true);
    if (!is_array($data) || empty($data['access_token'])) {
        return '';
    }
    $ttl = isset($data['expires_in']) ? intval($data['expires_in']) : 3600;
    $cache[$cacheKey] = array(
        'token'  => (string)$data['access_token'],
        'expire' => time() + max(60, $ttl - 60),
    );
    return (string)$data['access_token'];
}

/**
 * 调用 PayPal REST API（$body 为 null 时使用 GET）
 */
function netpay_paypal_request($path, $body, $config, $token, $timeout = 25)
{
    $payload = null;
    if ($body !== null) {
        $payload = is_string($body) ? $body : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    $headers = array(
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json',
        'Accept: application/json',
    );
    return netpay_http_request(netpay_paypal_api_base($config) . $path, $payload, $headers, $timeout);
}

function netpay_paypal_create($order)
{
    $config = netpay_load_config();
    if ($config['paypal_enable'] !== 'on') {
        return array('ok' => false, 'error' => 'PayPal 支付未开启');
    }
    if ($config['paypal_client_id'] === '' || $config['paypal_client_secret'] === '' || !netpay_url_is_valid($config['paypal_api_base'])) {
        return array('ok' => false, 'error' => 'PayPal 配置不完整');
    }
    $charge = netpay_order_charge($order, 'paypal');
    if ($charge === false) {
        return array('ok' => false, 'error' => 'PayPal 收款币种或汇率配置无效');
    }
    $subject = mb_substr($config['pay_subject'] . '-' . $order['orderno'], 0, 127, 'UTF-8');
    $siteName = isset($GLOBALS['cfg_webname']) ? trim(strip_tags((string)$GLOBALS['cfg_webname'])) : '';
    if ($siteName === '') {
        $siteName = '积分充值';
    }
    $token = netpay_paypal_token($config);
    if ($token === '') {
        return array('ok' => false, 'error' => 'PayPal 访问令牌获取失败，请检查 Client ID 与 Secret');
    }
    $payload = array(
        'intent'         => 'CAPTURE',
        'purchase_units' => array(
            array(
                'reference_id' => $order['orderno'],
                'custom_id'    => $order['orderno'],
                'description'  => $subject,
                'amount'       => array(
                    'currency_code' => $charge['currency'],
                    'value'         => number_format($charge['value'], 2, '.', ''),
                ),
            ),
        ),
        'application_context' => array(
            'brand_name'          => mb_substr($siteName, 0, 127, 'UTF-8'),
            'shipping_preference' => 'NO_SHIPPING',
            'user_action'         => 'PAY_NOW',
            'return_url'          => netpay_return_url('paypal'),
            'cancel_url'          => netpay_return_url('paypal') . '&canceled=1',
        ),
    );
    $resp = netpay_paypal_request('/v2/checkout/orders', $payload, $config, $token);
    $data = json_decode($resp['body'], true);
    if (empty($resp['ok']) || !is_array($data)) {
        $error = !empty($resp['error']) ? $resp['error'] : '返回数据异常';
        return array('ok' => false, 'error' => 'PayPal 下单失败：' . $error);
    }
    if (isset($data['name']) && isset($data['message'])) {
        $msg = isset($data['details'][0]['description']) ? $data['details'][0]['description'] : $data['message'];
        return array('ok' => false, 'error' => 'PayPal 下单失败：' . $msg);
    }
    $approve = '';
    if (isset($data['links']) && is_array($data['links'])) {
        foreach ($data['links'] as $link) {
            if (isset($link['rel'], $link['href']) && $link['rel'] === 'approve') {
                $approve = (string)$link['href'];
                break;
            }
        }
    }
    if (!netpay_url_is_valid($approve)) {
        return array('ok' => false, 'error' => 'PayPal 未返回支付地址');
    }
    return array('ok' => true, 'type' => 'redirect', 'url' => $approve);
}

/**
 * 从订单/收款数据中提取 capture 结果
 * @return array ok/orderno/trade_no/paid_value/paid_currency
 */
function netpay_paypal_capture_data($data)
{
    if (!is_array($data)) {
        return array('ok' => false, 'error' => 'PayPal 订单数据异常');
    }
    $unit = isset($data['purchase_units'][0]) && is_array($data['purchase_units'][0]) ? $data['purchase_units'][0] : array();
    $orderno = '';
    if (isset($unit['custom_id'])) {
        $orderno = trim((string)$unit['custom_id']);
    }
    if ($orderno === '' && isset($unit['reference_id'])) {
        $orderno = trim((string)$unit['reference_id']);
    }
    $capture = isset($unit['payments']['captures'][0]) && is_array($unit['payments']['captures'][0]) ? $unit['payments']['captures'][0] : array();
    $status = isset($capture['status']) ? strtoupper((string)$capture['status']) : '';
    if ($status !== 'COMPLETED') {
        return array('ok' => false, 'error' => 'PayPal 交易未完成', 'pending' => true, 'ignore' => true);
    }
    return array(
        'ok'            => true,
        'orderno'       => $orderno,
        'trade_no'      => isset($capture['id']) ? (string)$capture['id'] : '',
        'paid_value'    => isset($capture['amount']['value']) ? floatval($capture['amount']['value']) : 0,
        'paid_currency' => isset($capture['amount']['currency_code']) ? strtoupper((string)$capture['amount']['currency_code']) : '',
    );
}

/**
 * 捕获 PayPal 订单（买家批准后由服务端完成收款）
 */
function netpay_paypal_capture_order($orderId, $config)
{
    $token = netpay_paypal_token($config);
    if ($token === '') {
        return array('ok' => false, 'error' => 'PayPal 访问令牌获取失败');
    }
    $resp = netpay_paypal_request('/v2/checkout/orders/' . rawurlencode($orderId) . '/capture', '{}', $config, $token);
    $data = json_decode($resp['body'], true);
    if (is_array($data) && isset($data['status']) && strtoupper((string)$data['status']) === 'COMPLETED') {
        return netpay_paypal_capture_data($data);
    }
    $issue = '';
    if (is_array($data) && isset($data['details'][0]['issue'])) {
        $issue = strtoupper((string)$data['details'][0]['issue']);
    }
    if ($issue === 'ORDER_ALREADY_CAPTURED') {
        $get = netpay_paypal_request('/v2/checkout/orders/' . rawurlencode($orderId), null, $config, $token);
        $orderData = json_decode($get['body'], true);
        if (is_array($orderData) && isset($orderData['status']) && strtoupper((string)$orderData['status']) === 'COMPLETED') {
            return netpay_paypal_capture_data($orderData);
        }
    }
    $msg = 'PayPal 收款失败';
    if (is_array($data)) {
        if (isset($data['details'][0]['description'])) {
            $msg = (string)$data['details'][0]['description'];
        } elseif (isset($data['message'])) {
            $msg = (string)$data['message'];
        }
    } elseif (!empty($resp['error'])) {
        $msg = (string)$resp['error'];
    }
    return array('ok' => false, 'error' => $msg);
}

/**
 * 校验 capture 金额、币种与订单是否一致
 */
function netpay_paypal_validate_capture($result)
{
    if (empty($result['ok'])) {
        return $result;
    }
    $orderno = isset($result['orderno']) ? (string)$result['orderno'] : '';
    if (!preg_match('/^[0-9A-Za-z]{6,64}$/', $orderno)) {
        return array('ok' => false, 'error' => 'PayPal 订单号无效');
    }
    $order = netpay_get_order($orderno);
    if (empty($order)) {
        return array('ok' => false, 'error' => 'PayPal 订单不存在');
    }
    $charge = netpay_order_charge($order, 'paypal');
    if ($charge === false) {
        return array('ok' => false, 'error' => 'PayPal 订单币种配置异常');
    }
    if (!empty($result['paid_currency']) && $result['paid_currency'] !== $charge['currency']) {
        return array('ok' => false, 'error' => 'PayPal 收款币种不匹配');
    }
    if ((int)round(floatval($result['paid_value']) * 100) < (int)round($charge['value'] * 100)) {
        return array('ok' => false, 'error' => 'PayPal 支付金额不匹配');
    }
    return array(
        'ok'       => true,
        'orderno'  => $orderno,
        'trade_no' => isset($result['trade_no']) ? (string)$result['trade_no'] : '',
        'amount'   => null,
    );
}

/**
 * 同步跳回：capture 订单并完成入账校验
 */
function netpay_paypal_handle_return($query)
{
    $config = netpay_load_config();
    if ($config['paypal_enable'] !== 'on' || $config['paypal_client_id'] === '' || $config['paypal_client_secret'] === '') {
        return array('ok' => false, 'error' => 'PayPal 支付未开启');
    }
    $orderId = isset($query['token']) ? trim((string)$query['token']) : '';
    if (!preg_match('/^[0-9A-Za-z\-]{6,64}$/', $orderId)) {
        return array('ok' => false, 'error' => 'PayPal 订单号无效');
    }
    return netpay_paypal_validate_capture(netpay_paypal_capture_order($orderId, $config));
}

/**
 * 通过 PayPal 接口校验 Webhook 签名
 */
function netpay_paypal_verify_webhook($event, $config)
{
    $webhookId = trim((string)$config['paypal_webhook_id']);
    if ($webhookId === '') {
        return false;
    }
    $headers = array(
        'transmission_id'   => isset($_SERVER['HTTP_PAYPAL_TRANSMISSION_ID']) ? (string)$_SERVER['HTTP_PAYPAL_TRANSMISSION_ID'] : '',
        'transmission_time' => isset($_SERVER['HTTP_PAYPAL_TRANSMISSION_TIME']) ? (string)$_SERVER['HTTP_PAYPAL_TRANSMISSION_TIME'] : '',
        'cert_url'          => isset($_SERVER['HTTP_PAYPAL_CERT_URL']) ? (string)$_SERVER['HTTP_PAYPAL_CERT_URL'] : '',
        'auth_algo'         => isset($_SERVER['HTTP_PAYPAL_AUTH_ALGO']) ? (string)$_SERVER['HTTP_PAYPAL_AUTH_ALGO'] : '',
        'transmission_sig'  => isset($_SERVER['HTTP_PAYPAL_TRANSMISSION_SIG']) ? (string)$_SERVER['HTTP_PAYPAL_TRANSMISSION_SIG'] : '',
    );
    if (in_array('', $headers, true)) {
        return false;
    }
    $token = netpay_paypal_token($config);
    if ($token === '') {
        return false;
    }
    $body = $headers + array('webhook_id' => $webhookId, 'webhook_event' => $event);
    $resp = netpay_paypal_request('/v1/notifications/verify-webhook-signature', $body, $config, $token);
    $data = json_decode($resp['body'], true);
    return is_array($data) && isset($data['verification_status']) && $data['verification_status'] === 'SUCCESS';
}

function netpay_paypal_verify_notify($event)
{
    $config = netpay_load_config();
    if (!is_array($event) || empty($event['event_type'])) {
        return array('ok' => false, 'error' => 'PayPal 通知数据异常');
    }
    if (!netpay_paypal_verify_webhook($event, $config)) {
        return array('ok' => false, 'error' => 'PayPal 签名验证失败');
    }
    $type = strtoupper((string)$event['event_type']);
    $resource = isset($event['resource']) && is_array($event['resource']) ? $event['resource'] : array();
    if ($type === 'PAYMENT.CAPTURE.COMPLETED') {
        $orderno = isset($resource['custom_id']) ? trim((string)$resource['custom_id']) : '';
        if ($orderno === '' && isset($resource['supplementary_data']['related_ids']['order_id'])) {
            $orderId = (string)$resource['supplementary_data']['related_ids']['order_id'];
            if (preg_match('/^[0-9A-Za-z\-]{6,64}$/', $orderId)) {
                $token = netpay_paypal_token($config);
                if ($token !== '') {
                    $get = netpay_paypal_request('/v2/checkout/orders/' . rawurlencode($orderId), null, $config, $token);
                    $orderData = json_decode($get['body'], true);
                    if (is_array($orderData) && isset($orderData['purchase_units'][0]) && is_array($orderData['purchase_units'][0])) {
                        $unit = $orderData['purchase_units'][0];
                        if (!empty($unit['custom_id'])) {
                            $orderno = trim((string)$unit['custom_id']);
                        } elseif (isset($unit['reference_id'])) {
                            $orderno = trim((string)$unit['reference_id']);
                        }
                    }
                }
            }
        }
        return netpay_paypal_validate_capture(array(
            'ok'            => true,
            'orderno'       => $orderno,
            'trade_no'      => isset($resource['id']) ? (string)$resource['id'] : '',
            'paid_value'    => isset($resource['amount']['value']) ? floatval($resource['amount']['value']) : 0,
            'paid_currency' => isset($resource['amount']['currency_code']) ? strtoupper((string)$resource['amount']['currency_code']) : '',
        ));
    }
    if ($type === 'CHECKOUT.ORDER.APPROVED') {
        $orderId = isset($resource['id']) ? trim((string)$resource['id']) : '';
        if (!preg_match('/^[0-9A-Za-z\-]{6,64}$/', $orderId)) {
            return array('ok' => false, 'error' => 'PayPal 订单号无效');
        }
        return netpay_paypal_validate_capture(netpay_paypal_capture_order($orderId, $config));
    }
    return array('ok' => false, 'ignore' => true, 'error' => '忽略的事件');
}

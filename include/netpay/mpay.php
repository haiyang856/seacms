<?php
/**
 * MPAY（易支付 V1，MD5 签名）
 * 文档：https://github.com/techhaha/mpay/blob/v1/docs/wiki/V1-16-易支付V1接口参考.md
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}
require_once(dirname(__FILE__) . '/config.php');

/**
 * 解析网关地址，拼接 submit/mapi/api 入口
 * 兼容填写站点根地址或完整的 /submit.php、/mapi.php、/api.php
 * @return array|false
 */
function netpay_mpay_endpoints($config)
{
    $gateway = isset($config['mpay_gateway']) ? trim((string)$config['mpay_gateway']) : '';
    if (!netpay_url_is_valid($gateway)) {
        return false;
    }
    $parts = parse_url($gateway);
    $scheme = isset($parts['scheme']) ? strtolower((string)$parts['scheme']) : '';
    $host = isset($parts['host']) ? (string)$parts['host'] : '';
    if ($scheme === '' || $host === '') {
        return false;
    }
    $port = isset($parts['port']) ? ':' . intval($parts['port']) : '';
    $path = isset($parts['path']) ? (string)$parts['path'] : '';
    $path = preg_replace('#/(submit|mapi|api)\.php$#i', '', rtrim($path, '/'));
    $base = $scheme . '://' . $host . $port . $path;
    return array(
        'base'   => $base,
        'submit' => $base . '/submit.php',
        'mapi'   => $base . '/mapi.php',
        'api'    => $base . '/api.php',
    );
}

/**
 * 易支付 V1 MD5 签名：排除 sign、sign_type 及空值（字符串 "0" 保留），ASCII 排序，原始值拼接后追加 KEY
 */
function netpay_mpay_sign($params, $key)
{
    unset($params['sign'], $params['sign_type']);
    ksort($params, SORT_STRING);
    $parts = array();
    foreach ($params as $k => $v) {
        if ($v === null || $v === '' || is_array($v) || is_object($v)) {
            continue;
        }
        $parts[] = $k . '=' . $v;
    }
    return md5(implode('&', $parts) . $key);
}

/**
 * 校验易支付 V1 签名：sign_type=MD5、32 位小写 MD5、hash_equals 比对
 */
function netpay_mpay_verify_sign($params, $key)
{
    if (!is_array($params) || $key === '') {
        return false;
    }
    $signType = isset($params['sign_type']) ? (string)$params['sign_type'] : '';
    $sign = isset($params['sign']) ? (string)$params['sign'] : '';
    if ($signType !== 'MD5' || !preg_match('/^[a-f0-9]{32}$/D', $sign)) {
        return false;
    }
    return hash_equals(netpay_mpay_sign($params, $key), $sign);
}

/**
 * 付款端设备类型（MPAY mapi.php 的 device 枚举）
 */
function netpay_mpay_device()
{
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? strtolower((string)$_SERVER['HTTP_USER_AGENT']) : '';
    if ($ua === '') {
        return 'pc';
    }
    if (strpos($ua, 'micromessenger') !== false) {
        return 'wechat';
    }
    if (strpos($ua, 'alipayclient') !== false) {
        return 'alipay';
    }
    if (strpos($ua, 'qq/') !== false || strpos($ua, 'mqqbrowser') !== false) {
        return 'qq';
    }
    return netpay_is_mobile() ? 'mobile' : 'pc';
}

function netpay_mpay_create($order)
{
    $config = netpay_load_config();
    if ($config['mpay_enable'] !== 'on') {
        return array('ok' => false, 'error' => 'MPAY 支付未开启');
    }
    $endpoints = netpay_mpay_endpoints($config);
    if ($endpoints === false || $config['mpay_pid'] === '' || $config['mpay_key'] === '') {
        return array('ok' => false, 'error' => 'MPAY 配置不完整');
    }
    if (!preg_match('/^\d{1,32}$/', $config['mpay_pid'])) {
        return array('ok' => false, 'error' => 'MPAY 商户 ID 格式不正确');
    }
    $ext = array();
    if (!empty($order['ext'])) {
        $decoded = json_decode($order['ext'], true);
        if (is_array($decoded)) {
            $ext = $decoded;
        }
    }
    $type = isset($ext['mpay_type']) ? strtolower((string)$ext['mpay_type']) : '';
    $typeMap = netpay_mpay_type_map();
    if (!isset($typeMap[$type])) {
        return array('ok' => false, 'error' => 'MPAY 支付方式无效');
    }
    if ($config['mpay_' . $type] !== 'on') {
        return array('ok' => false, 'error' => $typeMap[$type]['desc'] . '通道未开启');
    }
    $subject = trim((string)$config['pay_subject']);
    if ($subject === '') {
        $subject = '站内积分充值';
    }
    $params = array(
        'pid'          => $config['mpay_pid'],
        'out_trade_no' => $order['orderno'],
        'name'         => mb_strcut($subject, 0, 120, 'UTF-8'),
        'money'        => number_format(floatval($order['amount']), 2, '.', ''),
        'type'         => $type,
        'clientip'     => netpay_client_ip(),
        'device'       => netpay_mpay_device(),
        'notify_url'   => netpay_notify_url('mpay'),
        'return_url'   => netpay_return_url('mpay'),
    );
    $params['sign'] = netpay_mpay_sign($params, $config['mpay_key']);
    $params['sign_type'] = 'MD5';
    $resp = netpay_http_request(
        $endpoints['mapi'],
        http_build_query($params, '', '&', PHP_QUERY_RFC3986),
        array('Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'),
        20
    );
    if (!$resp['ok']) {
        // 结果不明：超时或连接中断不代表未受理，保留原订单以便用同一订单号重试
        return array(
            'ok'         => false,
            'keep_order' => true,
            'error'      => '支付请求结果待确认，请稍后在充值记录中继续支付',
        );
    }
    if (intval($resp['code']) === 429) {
        return array(
            'ok'         => false,
            'keep_order' => true,
            'error'      => '支付请求过于频繁，请稍后再试',
        );
    }
    if (intval($resp['code']) < 200 || intval($resp['code']) >= 300) {
        $errData = json_decode(isset($resp['body']) ? (string)$resp['body'] : '', true);
        if (is_array($errData) && isset($errData['code']) && intval($errData['code']) === 0) {
            $msg = isset($errData['msg']) ? trim((string)$errData['msg']) : '';
            return array('ok' => false, 'error' => 'MPAY 下单失败：' . mb_substr($msg !== '' ? $msg : '请求被拒绝', 0, 80, 'UTF-8'));
        }
        return array(
            'ok'         => false,
            'keep_order' => true,
            'error'      => '支付服务暂时不可用，请稍后在充值记录中继续支付',
        );
    }
    $data = json_decode($resp['body'], true);
    if (!is_array($data)) {
        return array(
            'ok'         => false,
            'keep_order' => true,
            'error'      => '支付返回数据异常，请稍后在充值记录中继续支付',
        );
    }
    $code = isset($data['code']) ? intval($data['code']) : 0;
    if ($code !== 1) {
        $msg = isset($data['msg']) ? trim((string)$data['msg']) : '';
        if ($msg === '') {
            $msg = '未知错误';
        }
        return array('ok' => false, 'error' => 'MPAY 下单失败：' . mb_substr($msg, 0, 80, 'UTF-8'));
    }
    $payurl = isset($data['payurl']) ? (string)$data['payurl'] : '';
    if (!netpay_url_is_valid($payurl)) {
        return array(
            'ok'         => false,
            'keep_order' => true,
            'error'      => 'MPAY 未返回有效收银台地址，请稍后在充值记录中继续支付',
        );
    }
    return array('ok' => true, 'type' => 'redirect', 'url' => $payurl);
}

/**
 * 校验 MPAY 异步通知（GET 原始参数）
 * 通知地址中已有的查询参数（包含本站 channel）会一并参与签名，优先全参数验签，失败再去掉 channel 复查
 */
function netpay_mpay_verify_notify($input)
{
    $config = netpay_load_config();
    if (!is_array($input) || $config['mpay_key'] === '' || $config['mpay_pid'] === '') {
        return array('ok' => false, 'error' => 'MPAY 配置不完整');
    }
    foreach (array('pid', 'trade_no', 'out_trade_no', 'type', 'name', 'money', 'trade_status', 'sign', 'sign_type') as $field) {
        if (!isset($input[$field]) || !is_string($input[$field]) || $input[$field] === '') {
            return array('ok' => false, 'error' => '通知数据不完整');
        }
    }
    $verified = netpay_mpay_verify_sign($input, $config['mpay_key']);
    if (!$verified && isset($input['channel'])) {
        $withoutChannel = $input;
        unset($withoutChannel['channel']);
        $verified = netpay_mpay_verify_sign($withoutChannel, $config['mpay_key']);
    }
    if (!$verified) {
        return array('ok' => false, 'error' => 'MPAY 签名验证失败');
    }
    if (!hash_equals($config['mpay_pid'], (string)$input['pid'])) {
        return array('ok' => false, 'error' => 'MPAY 商户号不匹配');
    }
    if ($input['trade_status'] !== 'TRADE_SUCCESS') {
        return array('ok' => false, 'error' => '交易未成功', 'ignore' => true);
    }
    if (!preg_match('/^[0-9A-Za-z]{6,64}$/', $input['out_trade_no'])) {
        return array('ok' => false, 'error' => '订单号格式不正确');
    }
    if (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $input['money'])) {
        return array('ok' => false, 'error' => '通知金额格式不正确');
    }
    return array(
        'ok'       => true,
        'orderno'  => (string)$input['out_trade_no'],
        'trade_no' => (string)$input['trade_no'],
        'amount'   => floatval($input['money']),
    );
}

/**
 * 服务端查询 MPAY 订单（api.php?act=order，KEY 认证，不签名）
 * @return array|false
 */
function netpay_mpay_query_order($orderno)
{
    $config = netpay_load_config();
    $endpoints = netpay_mpay_endpoints($config);
    if ($endpoints === false || $config['mpay_pid'] === '' || $config['mpay_key'] === '') {
        return false;
    }
    $params = array(
        'act'          => 'order',
        'pid'          => $config['mpay_pid'],
        'key'          => $config['mpay_key'],
        'out_trade_no' => $orderno,
    );
    $resp = netpay_http_request(
        $endpoints['api'],
        http_build_query($params, '', '&', PHP_QUERY_RFC3986),
        array('Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'),
        15
    );
    if (!$resp['ok'] || intval($resp['code']) < 200 || intval($resp['code']) >= 300) {
        return false;
    }
    $data = json_decode($resp['body'], true);
    if (!is_array($data) || !isset($data['code']) || intval($data['code']) !== 1) {
        return false;
    }
    if (!isset($data['out_trade_no']) || (string)$data['out_trade_no'] !== (string)$orderno) {
        return false;
    }
    return $data;
}

/**
 * 同步跳回：服务端查单确认支付成功后返回统一入账结果
 */
function netpay_mpay_handle_return($query)
{
    $config = netpay_load_config();
    if ($config['mpay_enable'] !== 'on') {
        return array('ok' => false, 'error' => 'MPAY 支付未开启');
    }
    $orderno = isset($query['out_trade_no']) ? trim((string)$query['out_trade_no']) : '';
    if (!preg_match('/^[0-9A-Za-z]{6,64}$/', $orderno)) {
        return array('ok' => false, 'error' => '订单号无效');
    }
    $order = netpay_get_order($orderno);
    if (empty($order) || $order['channel'] !== 'mpay') {
        return array('ok' => false, 'error' => '订单不存在');
    }
    if (intval($order['status']) === 1) {
        return array(
            'ok'       => true,
            'orderno'  => $orderno,
            'trade_no' => isset($order['trade_no']) ? (string)$order['trade_no'] : '',
            'amount'   => null,
        );
    }
    if (intval($order['status']) !== 0) {
        return array('ok' => false, 'error' => '订单状态异常');
    }
    $data = netpay_mpay_query_order($orderno);
    if ($data === false) {
        return array('ok' => false, 'error' => 'MPAY 查单失败');
    }
    if (!isset($data['status']) || intval($data['status']) !== 1) {
        return array('ok' => false, 'error' => 'MPAY 订单尚未支付成功');
    }
    if (isset($data['pid']) && !hash_equals($config['mpay_pid'], (string)$data['pid'])) {
        return array('ok' => false, 'error' => 'MPAY 商户号不匹配');
    }
    $money = isset($data['money']) ? round(floatval($data['money']), 2) : 0;
    $expect = round(floatval($order['amount']), 2);
    if ((int)round($money * 100) < (int)round($expect * 100)) {
        return array('ok' => false, 'error' => 'MPAY 支付金额不匹配');
    }
    $tradeNo = '';
    if (isset($data['trade_no']) && (string)$data['trade_no'] !== '') {
        $tradeNo = (string)$data['trade_no'];
    } elseif (isset($data['api_trade_no'])) {
        $tradeNo = (string)$data['api_trade_no'];
    }
    return array(
        'ok'       => true,
        'orderno'  => $orderno,
        'trade_no' => $tradeNo,
        'amount'   => $money,
    );
}

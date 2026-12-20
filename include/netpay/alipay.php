<?php
/**
 * 标准支付宝手机网站支付（alipay.trade.wap.pay，RSA2）
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}
require_once(dirname(__FILE__) . '/config.php');

function netpay_alipay_private_pem($key)
{
    $key = trim((string)$key);
    if ($key === '') {
        return '';
    }
    if (strpos($key, '-----BEGIN') !== false) {
        return str_replace("\r", '', $key);
    }
    $body = preg_replace('/\s+/', '', $key);
    return "-----BEGIN PRIVATE KEY-----\n" . chunk_split($body, 64, "\n") . "-----END PRIVATE KEY-----\n";
}

function netpay_alipay_public_pem($key)
{
    $key = trim((string)$key);
    if ($key === '') {
        return '';
    }
    if (strpos($key, '-----BEGIN CERTIFICATE-----') !== false) {
        return str_replace("\r", '', $key);
    }
    if (strpos($key, '-----BEGIN') !== false) {
        return str_replace("\r", '', $key);
    }
    $body = preg_replace('/\s+/', '', $key);
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split($body, 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/**
 * 待签名字符串：除 sign 外全部参与，按 ASCII 排序
 */
function netpay_alipay_sign_content($params, $exclude = array('sign'))
{
    ksort($params, SORT_STRING);
    $parts = array();
    foreach ($params as $k => $v) {
        if (in_array($k, $exclude, true)) {
            continue;
        }
        if ($v === null || $v === '') {
            continue;
        }
        if (is_array($v) || is_object($v)) {
            continue;
        }
        $parts[] = $k . '=' . $v;
    }
    return implode('&', $parts);
}

function netpay_alipay_sign($content, $privateKey)
{
    $pem = netpay_alipay_private_pem($privateKey);
    $res = $pem === '' ? false : @openssl_pkey_get_private($pem);
    if ($res === false) {
        return false;
    }
    $signature = '';
    $ok = @openssl_sign($content, $signature, $res, OPENSSL_ALGO_SHA256);
    return $ok ? base64_encode($signature) : false;
}

function netpay_alipay_verify($content, $sign, $publicKey)
{
    $pem = netpay_alipay_public_pem($publicKey);
    if ($pem === '' || $sign === '') {
        return false;
    }
    $pub = @openssl_pkey_get_public($pem);
    if ($pub === false && strpos($pem, 'CERTIFICATE') !== false) {
        $cert = @openssl_x509_read($pem);
        if ($cert !== false) {
            $pub = @openssl_pkey_get_public($cert);
        }
    }
    if ($pub === false) {
        return false;
    }
    $result = @openssl_verify($content, base64_decode($sign, true), $pub, OPENSSL_ALGO_SHA256);
    return intval($result) === 1;
}

/**
 * 生成支付宝支付表单
 */
function netpay_alipay_create($order)
{
    $config = netpay_load_config();
    if ($config['alipay_enable'] !== 'on') {
        return array('ok' => false, 'error' => '支付宝支付未开启');
    }
    if ($config['alipay_appid'] === '' || $config['alipay_private_key'] === '' || !netpay_url_is_valid($config['alipay_gateway'])) {
        return array('ok' => false, 'error' => '支付宝配置不完整');
    }
    $expireMinutes = max(1, intval(ceil(intval($config['pay_order_expire']) / 60)));
    $mobile = netpay_is_mobile();
    $bizContent = array(
        'out_trade_no'    => $order['orderno'],
        'total_amount'    => number_format(floatval($order['amount']), 2, '.', ''),
        'subject'         => mb_substr($config['pay_subject'], 0, 60, 'UTF-8') . '-' . $order['orderno'],
        'product_code'    => $mobile ? 'QUICK_WAP_WAY' : 'FAST_INSTANT_TRADE_PAY',
        'timeout_express' => $expireMinutes . 'm',
    );
    if ($mobile) {
        $bizContent['quit_url'] = netpay_return_url('alipay');
    }
    $params = array(
        'app_id'      => $config['alipay_appid'],
        // 移动端使用手机网站支付，桌面端使用电脑网站支付（收银台展示扫码）
        'method'      => $mobile ? 'alipay.trade.wap.pay' : 'alipay.trade.page.pay',
        'format'      => 'JSON',
        'charset'     => 'utf-8',
        'sign_type'   => 'RSA2',
        'timestamp'   => date('Y-m-d H:i:s'),
        'version'     => '1.0',
        'notify_url'  => netpay_notify_url('alipay'),
        'return_url'  => netpay_return_url('alipay'),
        'biz_content' => json_encode($bizContent, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    );
    $sign = netpay_alipay_sign(netpay_alipay_sign_content($params), $config['alipay_private_key']);
    if ($sign === false) {
        return array('ok' => false, 'error' => '支付宝私钥格式不正确，签名失败');
    }
    $params['sign'] = $sign;
    return array('ok' => true, 'type' => 'form', 'html' => netpay_auto_form($config['alipay_gateway'], $params, 'POST'));
}

/**
 * 支付宝当面付（扫码支付，alipay.trade.precreate）
 * 复用标准支付宝的 APPID、应用私钥、支付宝公钥与网关地址
 */
function netpay_alipay_face_create($order)
{
    $config = netpay_load_config();
    if ($config['alipay_face_enable'] !== 'on') {
        return array('ok' => false, 'error' => '支付宝当面付未开启');
    }
    if ($config['alipay_appid'] === '' || $config['alipay_private_key'] === '' || $config['alipay_public_key'] === ''
        || !netpay_url_is_valid($config['alipay_gateway'])) {
        return array('ok' => false, 'error' => '支付宝当面付配置不完整');
    }
    $orderno = (string)$order['orderno'];
    // 同一订单重复发起时复用未过期的二维码，避免重复预下单
    if (session_status() === PHP_SESSION_ACTIVE) {
        $cacheKey = 'netpay_ali_face_' . $orderno;
        $valid = max(30, max(60, intval($config['pay_order_expire'])) - 60);
        if (!empty($_SESSION[$cacheKey]['qr_code']) && intval($_SESSION[$cacheKey]['time']) > time() - $valid) {
            $cached = (string)$_SESSION[$cacheKey]['qr_code'];
            return array('ok' => true, 'type' => 'alipay_qr', 'code_url' => $cached, 'html' => netpay_alipay_face_qr_page($order, $cached));
        }
    }
    $expireMinutes = max(1, intval(ceil(intval($config['pay_order_expire']) / 60)));
    $bizContent = array(
        'out_trade_no'    => $orderno,
        'total_amount'    => number_format(floatval($order['amount']), 2, '.', ''),
        'subject'         => mb_substr($config['pay_subject'], 0, 60, 'UTF-8') . '-' . $orderno,
        'timeout_express' => $expireMinutes . 'm',
    );
    $params = array(
        'app_id'      => $config['alipay_appid'],
        'method'      => 'alipay.trade.precreate',
        'format'      => 'JSON',
        'charset'     => 'utf-8',
        'sign_type'   => 'RSA2',
        'timestamp'   => date('Y-m-d H:i:s'),
        'version'     => '1.0',
        'notify_url'  => netpay_notify_url('alipay_face'),
        'biz_content' => json_encode($bizContent, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    );
    $sign = netpay_alipay_sign(netpay_alipay_sign_content($params), $config['alipay_private_key']);
    if ($sign === false) {
        return array('ok' => false, 'error' => '支付宝私钥格式不正确，签名失败');
    }
    $params['sign'] = $sign;
    $resp = netpay_http_request(
        $config['alipay_gateway'],
        http_build_query($params),
        array('Content-Type: application/x-www-form-urlencoded; charset=utf-8'),
        20
    );
    if (!$resp['ok']) {
        return array('ok' => false, 'error' => '支付宝当面付下单请求失败：' . $resp['error']);
    }
    $body = (string)$resp['body'];
    $data = json_decode($body, true);
    if (!is_array($data)) {
        return array('ok' => false, 'error' => '支付宝当面付返回数据异常');
    }
    if (isset($data['alipay_trade_precreate_response'])) {
        // 校验支付宝响应签名，防止响应被篡改
        if (isset($data['sign']) && is_string($data['sign']) && $data['sign'] !== ''
            && preg_match('/"alipay_trade_precreate_response"\s*:\s*(\{.*\})\s*,\s*"sign"\s*:/s', $body, $m)) {
            if (!netpay_alipay_verify($m[1], $data['sign'], $config['alipay_public_key'])) {
                return array('ok' => false, 'error' => '支付宝响应签名验证失败');
            }
        }
        $result = $data['alipay_trade_precreate_response'];
    } elseif (isset($data['error_response'])) {
        $result = $data['error_response'];
    } else {
        return array('ok' => false, 'error' => '支付宝当面付返回数据异常');
    }
    if (!is_array($result) || !isset($result['code']) || (string)$result['code'] !== '10000') {
        $err = '';
        if (is_array($result)) {
            $err = isset($result['sub_msg']) ? (string)$result['sub_msg'] : (isset($result['msg']) ? (string)$result['msg'] : '');
        }
        return array('ok' => false, 'error' => '支付宝当面付下单失败：' . ($err !== '' ? $err : '未知错误'));
    }
    if (empty($result['qr_code'])) {
        return array('ok' => false, 'error' => '支付宝当面付未返回二维码地址');
    }
    $qrCode = (string)$result['qr_code'];
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['netpay_ali_face_' . $orderno] = array('qr_code' => $qrCode, 'time' => time());
    }
    return array('ok' => true, 'type' => 'alipay_qr', 'code_url' => $qrCode, 'html' => netpay_alipay_face_qr_page($order, $qrCode));
}

/**
 * 支付宝当面付扫码页：展示二维码并轮询订单状态
 */
function netpay_alipay_face_qr_page($order, $qrCode)
{
    $libUrl = netpay_base_url() . '/pic/member/qrcode.min.js';
    $queryUrl = netpay_base_url() . '/include/netpay/query.php?orderno=' . urlencode($order['orderno']);
    $returnUrl = netpay_base_url() . '/member/index.php?action=buy3&paydone=1';
    $amount = number_format(floatval($order['amount']), 2, '.', '');
    $points = intval($order['points']);
    $orderno = netpay_html($order['orderno']);
    $qrEsc = netpay_html($qrCode);
    $libEsc = netpay_html($libUrl);
    $queryEsc = netpay_html($queryUrl);
    $returnEsc = netpay_html($returnUrl);
    return '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>支付宝扫码支付</title><style>'
        . 'body{margin:0;background:#f4f6f8;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC",sans-serif;color:#1f2937}'
        . '.np-wrap{max-width:460px;margin:40px auto;background:#fff;border-radius:14px;box-shadow:0 8px 30px rgba(0,0,0,.08);padding:28px 24px;text-align:center}'
        . '.np-title{font-size:20px;font-weight:600;margin:0 0 6px}.np-sub{color:#6b7280;font-size:13px;margin-bottom:18px}'
        . '.np-amount{font-size:30px;font-weight:700;color:#e11d48;margin:10px 0 4px}.np-points{color:#059669;font-size:14px;margin-bottom:18px}'
        . '.np-qr{width:256px;height:256px;box-sizing:border-box;margin:0 auto;border:1px solid #e5e7eb;border-radius:10px;padding:8px;background:#fff}'
        . '.np-qr img,.np-qr canvas{display:block;width:240px;height:240px}'
        . '.np-code{word-break:break-all;color:#9ca3af;font-size:11px;margin-top:12px}'
        . '.np-link{display:inline-block;margin-top:18px;color:#1677ff;text-decoration:none;font-size:14px}'
        . '.np-status{margin-top:14px;color:#6b7280;font-size:13px}'
        . '</style></head><body><div class="np-wrap">'
        . '<h1 class="np-title">支付宝扫码支付</h1><div class="np-sub">请使用支付宝扫一扫完成支付</div>'
        . '<div class="np-amount">￥' . $amount . '</div>'
        . '<div class="np-points">到账积分：' . $points . '</div>'
        . '<div class="np-qr" id="npQr" data-link="' . $qrEsc . '"></div>'
        . '<div class="np-code">' . $qrEsc . '</div>'
        . '<div class="np-status" id="npStatus">等待支付结果...</div>'
        . '<a class="np-link" href="' . $returnEsc . '">支付完成后返回充值记录</a>'
        . '<div class="np-code">订单号：' . $orderno . '</div>'
        . '</div><script src="' . $libEsc . '"></script>'
        . '<script>(function(){var el=document.getElementById("npQr");if(!el)return;var link=el.getAttribute("data-link")||"";'
        . 'if(!window.QRCode||link===""){el.innerHTML="<div style=\'padding:12px;font-size:12px;color:#6b7280;line-height:1.7\'>二维码组件未加载，请复制下方支付链接在支付宝中打开</div>";return;}'
        . 'new QRCode(el,{text:link,width:240,height:240,colorDark:"#000000",colorLight:"#ffffff",correctLevel:QRCode.CorrectLevel.M});})();</script>'
        . '<script>(function(){var t=0;var timer=setInterval(function(){'
        . 'if(++t>200){clearInterval(timer);return;}'
        . 'fetch("' . $queryEsc . '",{credentials:"same-origin"}).then(function(r){return r.json()}).then(function(d){'
        . 'if(d&&d.status===1){clearInterval(timer);document.getElementById("npStatus").textContent="支付成功，正在跳转...";location.href="' . $returnEsc . '";}'
        . '}).catch(function(){});},3000);})();</script></body></html>';
}

/**
 * 校验支付宝异步通知
 */
function netpay_alipay_verify_notify($post)
{
    $config = netpay_load_config();
    if (!is_array($post) || empty($post['sign']) || empty($post['out_trade_no'])) {
        return array('ok' => false, 'error' => '缺少必要参数');
    }
    if (empty($config['alipay_public_key'])) {
        return array('ok' => false, 'error' => '支付宝公钥未配置');
    }
    $params = $post;
    $sign = (string)$params['sign'];
    unset($params['sign'], $params['sign_type']);
    $content = netpay_alipay_sign_content($params);
    if (!netpay_alipay_verify($content, $sign, $config['alipay_public_key'])) {
        return array('ok' => false, 'error' => '支付宝签名验证失败');
    }
    if (isset($params['app_id']) && $config['alipay_appid'] !== '' && !hash_equals($config['alipay_appid'], (string)$params['app_id'])) {
        return array('ok' => false, 'error' => '支付宝 APPID 不匹配');
    }
    $tradeStatus = isset($params['trade_status']) ? (string)$params['trade_status'] : '';
    if (!in_array($tradeStatus, array('TRADE_SUCCESS', 'TRADE_FINISHED'), true)) {
        return array('ok' => false, 'error' => '交易未成功', 'ignore' => true);
    }
    return array(
        'ok'       => true,
        'orderno'  => (string)$params['out_trade_no'],
        'trade_no' => isset($params['trade_no']) ? (string)$params['trade_no'] : '',
        'amount'   => isset($params['total_amount']) ? floatval($params['total_amount']) : 0,
    );
}

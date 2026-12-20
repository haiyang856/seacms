<?php
/**
 * 前台验证码发送接口（JSON）
 * 入参：scene=register|findpwd  channel=sms|email  target=手机号/邮箱/用户名  validate=图形验证码
 */
require_once(dirname(__DIR__) . '/include/common.php');
require_once(sea_ROOT . '/include/messaging/service.php');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function msg_json($code, $msg, $data = array())
{
    echo json_encode(array('code' => $code, 'msg' => $msg, 'data' => $data), JSON_UNESCAPED_UNICODE);
    exit;
}

function msg_post($key)
{
    return isset($_POST[$key]) ? trim(stripslashes((string)$_POST[$key])) : '';
}

$scene = msg_post('scene');
$channel = msg_post('channel');
$target = msg_post('target');
$validate = msg_post('validate');

if (!code_is_scene($scene) || !code_is_channel($channel) || $target === '') {
    msg_json(1001, '参数错误');
}

// 同源校验（存在 Origin/Referer 时必须与当前站点一致）
$host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
if ($host === '') {
    $host = strtolower((string)($_SERVER['SERVER_NAME'] ?? ''));
}
$host = preg_replace('/:\d+$/', '', $host);
$checkHost = '';
if (!empty($_SERVER['HTTP_ORIGIN'])) {
    $checkHost = strtolower((string)parse_url($_SERVER['HTTP_ORIGIN'], PHP_URL_HOST));
} elseif (!empty($_SERVER['HTTP_REFERER'])) {
    $checkHost = strtolower((string)parse_url($_SERVER['HTTP_REFERER'], PHP_URL_HOST));
}
if ($host !== '' && $checkHost !== '' && $checkHost !== $host) {
    msg_json(1001, '请求来源不合法');
}

// 先校验图形验证码，避免未验证请求探测开关、账号是否存在或触发发送
if (!msg_check_captcha($validate)) {
    msg_json(1002, '图形验证码不正确');
}

// 业务开关与通道可用性
if ($scene === 'register' && !msg_regverify_on($channel)) {
    msg_json(1004, '注册验证未启用');
}
if ($scene === 'findpwd' && !msg_findpwd_on($channel)) {
    msg_json(1004, '找回密码功能未启用');
}
if ($channel === 'sms') {
    if (!msg_sms_enabled()) {
        msg_json(1004, '短信通道未启用');
    }
} else {
    if (!msg_mail_enabled()) {
        msg_json(1004, '邮件通道未启用');
    }
    if (trim((string)msg_cfg('smtpserver')) === '' || trim((string)msg_cfg('smtpusermail')) === '') {
        msg_json(1004, '邮件通道未配置');
    }
}

$uid = 0;
$sendTarget = $target;
if ($scene === 'register') {
    if ($channel === 'sms') {
        if (!preg_match('/^1[3-9]\d{9}$/', $target)) {
            msg_json(1001, '手机号格式不正确');
        }
        $t = $dsql->realescape($target);
        $row = $dsql->GetOne("SELECT id FROM sea_member WHERE phone='$t'");
        if (is_array($row)) {
            msg_json(1005, '该账号已注册');
        }
    } else {
        if (!filter_var($target, FILTER_VALIDATE_EMAIL)) {
            msg_json(1001, '邮箱格式不正确');
        }
        $t = $dsql->realescape($target);
        $row = $dsql->GetOne("SELECT id FROM sea_member WHERE email='$t'");
        if (is_array($row)) {
            msg_json(1005, '该账号已注册');
        }
    }
} else {
    $u = $dsql->realescape($target);
    $row = $dsql->GetOne("SELECT id,phone,email,state FROM sea_member WHERE username='$u' OR email='$u' OR phone='$u' LIMIT 1");
    if (!is_array($row) || intval($row['state']) !== 1) {
        msg_json(1005, '账号不存在或已禁用');
    }
    $uid = intval($row['id']);
    if ($channel === 'sms') {
        if (empty($row['phone']) || !preg_match('/^1[3-9]\d{9}$/', $row['phone'])) {
            msg_json(1005, '该账号未绑定手机号');
        }
        $sendTarget = $row['phone'];
    } else {
        if (empty($row['email']) || !filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
            msg_json(1005, '该账号未绑定邮箱');
        }
        $sendTarget = $row['email'];
    }
}

$result = msg_send_verification($scene, $channel, $sendTarget, $uid);
if (!$result['ok']) {
    switch ($result['code']) {
        case 'INTERVAL':
            $remain = isset($result['remain']) ? intval($result['remain']) : 0;
            msg_json(1003, '请求过于频繁，请稍后再试', array('remain' => $remain));
            break;
        case 'LIMIT':
            msg_json(1007, '操作过于频繁，请稍后再试');
            break;
        case 'BAD_TARGET':
        case 'PARAM':
            msg_json(1001, '参数错误');
            break;
        case 'CONFIG':
            msg_json(1004, '通道未配置');
            break;
        default:
            msg_json(1006, '验证码发送失败，请稍后重试');
    }
}

msg_json(0, '验证码已发送', array(
    'interval' => intval($result['interval']),
    'expire' => intval($result['ttl']),
    'masked' => msg_mask_target($sendTarget, $channel),
));

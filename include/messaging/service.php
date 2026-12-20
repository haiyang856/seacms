<?php
/**
 * 验证码发送编排：图形验证码 → 频控 → 占位 → 网关 → 失败回滚
 */
require_once(dirname(__FILE__) . '/config.php');
require_once(dirname(__FILE__) . '/code.php');
require_once(dirname(__FILE__) . '/sms.php');
require_once(dirname(__FILE__) . '/mailer.php');

if (!function_exists('msg_check_captcha')) {
    /**
     * 校验并立即销毁图形验证码，防重放
     */
    function msg_check_captcha($input)
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            require_once dirname(__DIR__) . '/session_runtime.php';
            sea_front_session_start();
        }
        $expect = isset($_SESSION['sea_ckstr']) ? strtolower(trim((string)$_SESSION['sea_ckstr'])) : '';
        $got = strtolower(trim(stripslashes((string)$input)));
        unset($_SESSION['sea_ckstr']);
        unset($_SESSION['sea_ckstr_last']);
        if ($expect === '' || $got === '') {
            return false;
        }
        return hash_equals($expect, $got);
    }
}

if (!function_exists('msg_session_throttle')) {
    /**
     * 同一 IP 同一渠道 30 秒内只允许发送一次（服务端状态，清 Cookie 无法绕过）
     */
    function msg_session_throttle($channel)
    {
        $channel = strtolower((string)$channel);
        $ip = function_exists('code_client_ip') ? code_client_ip() : (function_exists('GetIP') ? GetIP() : (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
        $remain = 0;
        $ok = sea_state_window_hit('msg:interval:' . $channel . ':' . $ip, 1, 30, $remain);
        if ($ok) {
            return array('ok' => true, 'remain' => 0);
        }
        return array('ok' => false, 'remain' => $remain > 0 ? $remain : 30);
    }
}

if (!function_exists('msg_ip_throttle')) {
    /**
     * 单 IP 验证码发送配额：10 次/小时、20 次/日（服务端状态，按真实 IP 计数）
     */
    function msg_ip_throttle()
    {
        $ip = function_exists('code_client_ip') ? code_client_ip() : (function_exists('GetIP') ? GetIP() : (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
        $items = array(
            array('bucket' => 'msg:hour:' . $ip, 'limit' => 10, 'window' => 3600, 'code' => 'HOUR_LIMIT'),
            array('bucket' => 'msg:day:' . $ip, 'limit' => 20, 'window' => 86400, 'code' => 'DAY_LIMIT')
        );
        $remain = 0;
        $deniedIndex = null;
        if (!sea_state_window_multi_hit($items, $remain, $deniedIndex)) {
            $code = ($deniedIndex !== null && isset($items[$deniedIndex]['code'])) ? $items[$deniedIndex]['code'] : 'HOUR_LIMIT';
            return array('ok' => false, 'code' => $code, 'remain' => $remain);
        }
        return array('ok' => true);
    }
}

if (!function_exists('msg_send_verification')) {
    /**
     * 生成并发送验证码
     * @return array ok/code/remain/ttl/interval
     */
    function msg_send_verification($scene, $channel, $target, $uid)
    {
        if (!code_is_scene($scene) || !code_is_channel($channel)) {
            return array('ok' => false, 'code' => 'PARAM');
        }
        $throttle = msg_session_throttle($channel);
        if (!$throttle['ok']) {
            return array('ok' => false, 'code' => 'INTERVAL', 'remain' => $throttle['remain']);
        }
        $ipCheck = msg_ip_throttle();
        if (!$ipCheck['ok']) {
            return array('ok' => false, 'code' => 'LIMIT');
        }

        $placeholder = code_send_placeholder($scene, $channel, $target, $uid);
        if (!$placeholder['ok']) {
            return $placeholder;
        }

        if ($channel === 'sms') {
            $res = sms_send($target, $scene, array('code' => $placeholder['code']));
        } else {
            $webname = isset($GLOBALS['cfg_webname']) ? $GLOBALS['cfg_webname'] : 'SeaCMS';
            $subject = '【' . $webname . '】验证码';
            $body = mail_code_body($placeholder['code'], $placeholder['ttl'], $webname);
            $res = mail_send($target, $subject, $body);
        }
        if (empty($res['ok'])) {
            code_rollback($scene, $channel, $target, $placeholder['prev']);
            return array(
                'ok' => false,
                'code' => isset($res['code']) ? $res['code'] : 'SEND',
                'msg' => isset($res['msg']) ? $res['msg'] : '',
            );
        }
        return array(
            'ok' => true,
            'interval' => $placeholder['interval'],
            'ttl' => $placeholder['ttl'],
        );
    }
}

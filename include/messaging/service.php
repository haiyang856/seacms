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
            @session_start();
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
     * 同一会话同一渠道 30 秒内只允许发送一次
     */
    function msg_session_throttle($channel)
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }
        $now = time();
        $last = isset($_SESSION['msg_send_ts'][$channel]) ? intval($_SESSION['msg_send_ts'][$channel]) : 0;
        if ($last > 0 && ($now - $last) < 30) {
            return array('ok' => false, 'remain' => 30 - ($now - $last));
        }
        $_SESSION['msg_send_ts'][$channel] = $now;
        return array('ok' => true, 'remain' => 0);
    }
}

if (!function_exists('msg_ip_throttle')) {
    /**
     * 单 IP 10 次/小时、20 次/日
     */
    function msg_ip_throttle()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }
        $now = time();
        $hour = isset($_SESSION['msg_ip_hour']) && is_array($_SESSION['msg_ip_hour']) ? $_SESSION['msg_ip_hour'] : array('t' => $now, 'n' => 0);
        if (($now - intval($hour['t'])) >= 3600) {
            $hour = array('t' => $now, 'n' => 0);
        }
        if (intval($hour['n']) >= 10) {
            return array('ok' => false, 'code' => 'HOUR_LIMIT');
        }
        $day = isset($_SESSION['msg_ip_day']) && is_array($_SESSION['msg_ip_day']) ? $_SESSION['msg_ip_day'] : array('t' => $now, 'n' => 0);
        if (($now - intval($day['t'])) >= 86400) {
            $day = array('t' => $now, 'n' => 0);
        }
        if (intval($day['n']) >= 20) {
            return array('ok' => false, 'code' => 'DAY_LIMIT');
        }
        $hour['n'] = intval($hour['n']) + 1;
        $day['n'] = intval($day['n']) + 1;
        $_SESSION['msg_ip_hour'] = $hour;
        $_SESSION['msg_ip_day'] = $day;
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

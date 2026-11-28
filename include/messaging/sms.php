<?php
/**
 * 短信网关调度 + HTTP 工具
 */
require_once(dirname(__FILE__) . '/config.php');

if (!function_exists('msg_http_post')) {
    function msg_http_post($url, $body, $headers = array())
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
            curl_setopt($ch, CURLOPT_TIMEOUT, 5);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            $res = curl_exec($ch);
            $err = curl_error($ch);
            curl_close($ch);
            if ($res === false) {
                return array('ok' => false, 'body' => '', 'msg' => $err ? $err : 'curl error');
            }
            return array('ok' => true, 'body' => $res, 'msg' => '');
        }
        $ctx = stream_context_create(array(
            'http' => array(
                'method' => 'POST',
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'timeout' => 5,
                'ignore_errors' => true,
            ),
            'ssl' => array('verify_peer' => false, 'verify_peer_name' => false),
        ));
        $res = @file_get_contents($url, false, $ctx);
        if ($res === false) {
            return array('ok' => false, 'body' => '', 'msg' => 'network error');
        }
        return array('ok' => true, 'body' => $res, 'msg' => '');
    }
}

if (!function_exists('sms_send_with_template')) {
    /**
     * 指定模板发送（不做场景模板映射）
     * @param string $phone 手机号
     * @param string $tpl   模板 ID
     * @param array  $params 模板变量（阿里云按键名，腾讯云按顺序取值）
     */
    function sms_send_with_template($phone, $tpl, $params = array())
    {
        if (!msg_sms_enabled()) {
            return array('ok' => false, 'code' => 'CONFIG', 'msg' => '短信服务未启用');
        }
        $phone = trim((string)$phone);
        if (!preg_match('/^1[3-9]\d{9}$/', $phone)) {
            return array('ok' => false, 'code' => 'BAD_TARGET', 'msg' => '手机号格式不正确');
        }
        $provider = msg_cfg('sms_provider', 'aliyun');
        $tpl = trim((string)$tpl);
        $sign = trim((string)msg_cfg('sms_' . $provider . '_sign'));
        if ($tpl === '' || $sign === '') {
            return array('ok' => false, 'code' => 'CONFIG', 'msg' => '短信签名或模板未配置');
        }
        if ($provider === 'tencent') {
            require_once(dirname(__FILE__) . '/sms_tencent.php');
            return tencent_send_sms($phone, $sign, $tpl, $params);
        }
        require_once(dirname(__FILE__) . '/sms_aliyun.php');
        return aliyun_send_sms($phone, $sign, $tpl, $params);
    }
}

if (!function_exists('sms_send')) {
    /**
     * @param string $phone 手机号
     * @param string $scene register|findpwd|notify
     * @param array  $params 验证码场景为 array('code'=>xxx)；通知场景为变量键值对
     */
    function sms_send($phone, $scene, $params = array())
    {
        $provider = msg_cfg('sms_provider', 'aliyun');
        $tpl = trim((string)msg_cfg('sms_' . $provider . '_tpl_' . $scene));
        if ($scene === 'notify') {
            $tplParams = is_array($params) ? $params : array();
        } else {
            $tplParams = array('code' => isset($params['code']) ? (string)$params['code'] : '');
            if ($tplParams['code'] === '') {
                return array('ok' => false, 'code' => 'PARAM', 'msg' => '验证码为空');
            }
        }
        return sms_send_with_template($phone, $tpl, $tplParams);
    }
}

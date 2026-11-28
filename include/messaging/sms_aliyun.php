<?php
/**
 * 阿里云短信（SendSms，RPC 签名）
 */
require_once(dirname(__FILE__) . '/config.php');
require_once(dirname(__FILE__) . '/sms.php');

if (!function_exists('aliyun_percent_encode')) {
    function aliyun_percent_encode($str)
    {
        return str_replace(array('+', '*', '%7E'), array('%20', '%2A', '~'), urlencode((string)$str));
    }
}

if (!function_exists('aliyun_send_sms')) {
    function aliyun_send_sms($phone, $sign, $tpl, $params)
    {
        $ak = trim((string)msg_cfg('sms_aliyun_ak'));
        $sk = trim((string)msg_cfg('sms_aliyun_sk'));
        $region = trim((string)msg_cfg('sms_aliyun_region', 'cn-hangzhou'));
        if ($ak === '' || $sk === '') {
            return array('ok' => false, 'code' => 'CONFIG', 'msg' => '阿里云 AccessKey 未配置');
        }
        if ($region === '') {
            $region = 'cn-hangzhou';
        }
        $query = array(
            'AccessKeyId' => $ak,
            'Action' => 'SendSms',
            'Format' => 'JSON',
            'RegionId' => $region,
            'SignatureMethod' => 'HMAC-SHA1',
            'SignatureNonce' => md5(uniqid((string)mt_rand(), true)),
            'SignatureVersion' => '1.0',
            'Timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            'Version' => '2017-05-25',
            'PhoneNumbers' => $phone,
            'SignName' => $sign,
            'TemplateCode' => $tpl,
            'TemplateParam' => json_encode($params, JSON_UNESCAPED_UNICODE),
        );
        ksort($query);
        $canonical = '';
        foreach ($query as $k => $v) {
            $canonical .= '&' . aliyun_percent_encode($k) . '=' . aliyun_percent_encode($v);
        }
        $canonical = ltrim($canonical, '&');
        $stringToSign = 'POST&%2F&' . aliyun_percent_encode($canonical);
        $query['Signature'] = base64_encode(hash_hmac('sha1', $stringToSign, $sk . '&', true));

        $body = http_build_query($query);
        $res = msg_http_post('https://dysmsapi.aliyuncs.com/', $body, array('Content-Type: application/x-www-form-urlencoded'));
        if (!$res['ok']) {
            return array('ok' => false, 'code' => 'NETWORK', 'msg' => $res['msg']);
        }
        $data = json_decode($res['body'], true);
        if (!is_array($data)) {
            return array('ok' => false, 'code' => 'NETWORK', 'msg' => '响应解析失败');
        }
        $code = isset($data['Code']) ? (string)$data['Code'] : '';
        if ($code === 'OK') {
            return array('ok' => true, 'code' => 'OK', 'msg' => '', 'raw' => $data);
        }
        return array('ok' => false, 'code' => 'BIZ', 'msg' => isset($data['Message']) ? $data['Message'] : $code, 'raw' => $data);
    }
}

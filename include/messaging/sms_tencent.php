<?php
/**
 * 腾讯云短信（SendSms，TC3-HMAC-SHA256）
 */
require_once(dirname(__FILE__) . '/config.php');
require_once(dirname(__FILE__) . '/sms.php');

if (!function_exists('tencent_send_sms')) {
    function tencent_send_sms($phone, $sign, $tpl, $params)
    {
        $secretId = trim((string)msg_cfg('sms_tencent_secretid'));
        $secretKey = trim((string)msg_cfg('sms_tencent_secretkey'));
        $sdkAppId = trim((string)msg_cfg('sms_tencent_sdkappid'));
        $region = trim((string)msg_cfg('sms_tencent_region', 'ap-guangzhou'));
        if ($secretId === '' || $secretKey === '' || $sdkAppId === '') {
            return array('ok' => false, 'code' => 'CONFIG', 'msg' => '腾讯云密钥或 SdkAppId 未配置');
        }
        if ($region === '') {
            $region = 'ap-guangzhou';
        }
        $phoneNumber = (strpos($phone, '+') === 0) ? $phone : '+86' . $phone;
        $payload = array(
            'PhoneNumberSet' => array($phoneNumber),
            'SmsSdkAppId' => $sdkAppId,
            'SignName' => $sign,
            'TemplateId' => $tpl,
            'TemplateParamSet' => array_values($params),
        );
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $host = 'sms.tencentcloudapi.com';
        $service = 'sms';
        $action = 'SendSms';
        $version = '2021-01-11';
        $timestamp = time();
        $date = gmdate('Y-m-d', $timestamp);

        $ct = 'application/json; charset=utf-8';
        $canonicalHeaders = "content-type:" . $ct . "\nhost:" . $host . "\n";
        $signedHeaders = 'content-type;host';
        $canonicalRequest = "POST\n/\n\n" . $canonicalHeaders . "\n" . $signedHeaders . "\n" . hash('sha256', $body);
        $credentialScope = $date . '/' . $service . '/tc3_request';
        $stringToSign = "TC3-HMAC-SHA256\n" . $timestamp . "\n" . $credentialScope . "\n" . hash('sha256', $canonicalRequest);
        $secretDate = hash_hmac('sha256', $date, 'TC3' . $secretKey, true);
        $secretService = hash_hmac('sha256', $service, $secretDate, true);
        $secretSigning = hash_hmac('sha256', 'tc3_request', $secretService, true);
        $signature = hash_hmac('sha256', $stringToSign, $secretSigning);
        $authorization = 'TC3-HMAC-SHA256 Credential=' . $secretId . '/' . $credentialScope
            . ', SignedHeaders=' . $signedHeaders . ', Signature=' . $signature;

        $headers = array(
            'Authorization: ' . $authorization,
            'Content-Type: ' . $ct,
            'Host: ' . $host,
            'X-TC-Action: ' . $action,
            'X-TC-Timestamp: ' . $timestamp,
            'X-TC-Version: ' . $version,
            'X-TC-Region: ' . $region,
        );
        $res = msg_http_post('https://' . $host, $body, $headers);
        if (!$res['ok']) {
            return array('ok' => false, 'code' => 'NETWORK', 'msg' => $res['msg']);
        }
        $data = json_decode($res['body'], true);
        if (!is_array($data) || !isset($data['Response'])) {
            return array('ok' => false, 'code' => 'NETWORK', 'msg' => '响应解析失败');
        }
        $resp = $data['Response'];
        if (!empty($resp['Error'])) {
            $msg = isset($resp['Error']['Message']) ? $resp['Error']['Message'] : '发送失败';
            return array('ok' => false, 'code' => 'BIZ', 'msg' => $msg, 'raw' => $resp);
        }
        return array('ok' => true, 'code' => 'OK', 'msg' => '', 'raw' => $resp);
    }
}

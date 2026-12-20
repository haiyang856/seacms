<?php
/**
 * SSO 专用 HTTP 请求工具（带超时、HTTPS 校验）
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}

/**
 * @param string       $url
 * @param array|string $body   数组按表单编码，字符串原样提交
 * @param array        $headers
 * @param int          $timeout
 * @return array array('ok'=>bool,'body'=>string,'code'=>int,'error'=>string)
 */
function sso_http_request($url, $body = null, $headers = array(), $timeout = 15)
{
    if (!sso_url_is_valid($url)) {
        return array('ok' => false, 'body' => '', 'code' => 0, 'error' => '无效的请求地址');
    }
    $timeout = max(3, min(60, intval($timeout)));
    if (is_array($body)) {
        $body = http_build_query($body, '', '&');
        $hasType = false;
        foreach ($headers as $h) {
            if (stripos($h, 'content-type:') === 0) {
                $hasType = true;
                break;
            }
        }
        if (!$hasType) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }
    }
    if (empty($headers)) {
        $headers = array('Accept: application/json');
    } elseif (!preg_grep('/^accept:/i', $headers)) {
        $headers[] = 'Accept: application/json';
    }
    if (!preg_grep('/^user-agent:/i', $headers)) {
        $headers[] = 'User-Agent: SeaCMS-SSO/1.0';
    }

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $result = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = $errno ? curl_error($ch) : '';
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        if ($errno) {
            return array('ok' => false, 'body' => '', 'code' => $code, 'error' => $error);
        }
        return array('ok' => true, 'body' => (string)$result, 'code' => $code, 'error' => '');
    }

    $opts = array('http' => array(
        'timeout'       => $timeout,
        'ignore_errors' => true,
        'header'        => implode("\r\n", $headers),
    ));
    if ($body !== null) {
        $opts['http']['method'] = 'POST';
        $opts['http']['content'] = $body;
    }
    $ctx = stream_context_create($opts);
    $result = @file_get_contents($url, false, $ctx);
    if ($result === false) {
        return array('ok' => false, 'body' => '', 'code' => 0, 'error' => 'HTTP 请求失败');
    }
    $code = 0;
    $responseHeaders = array();
    if (function_exists('http_get_last_response_headers')) {
        $lastHeaders = http_get_last_response_headers();
        if (is_array($lastHeaders)) {
            $responseHeaders = $lastHeaders;
        }
    } else {
        $definedVars = get_defined_vars();
        if (isset($definedVars['http_response_header']) && is_array($definedVars['http_response_header'])) {
            $responseHeaders = $definedVars['http_response_header'];
        }
    }
    if (isset($responseHeaders[0]) && preg_match('/\s(\d{3})\s/', $responseHeaders[0], $m)) {
        $code = intval($m[1]);
    }
    return array('ok' => true, 'body' => (string)$result, 'code' => $code, 'error' => '');
}

/**
 * 请求并解析 JSON
 */
function sso_http_json($url, $body = null, $headers = array(), $timeout = 15)
{
    $resp = sso_http_request($url, $body, $headers, $timeout);
    if (!$resp['ok']) {
        return array('ok' => false, 'data' => array(), 'error' => $resp['error'], 'code' => $resp['code']);
    }
    $data = json_decode($resp['body'], true);
    if (!is_array($data)) {
        return array('ok' => false, 'data' => array(), 'error' => '返回数据不是合法 JSON', 'code' => $resp['code']);
    }
    return array('ok' => true, 'data' => $data, 'error' => '', 'code' => $resp['code']);
}

function sso_b64url_encode($data)
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function sso_b64url_decode($data)
{
    $data = strtr((string)$data, '-_', '+/');
    $pad = strlen($data) % 4;
    if ($pad) {
        $data .= str_repeat('=', 4 - $pad);
    }
    return base64_decode($data, true);
}

/**
 * 解析 JWT 的载荷（不校验签名，仅用于读取声明）
 */
function sso_jwt_payload($jwt)
{
    $parts = explode('.', (string)$jwt);
    if (count($parts) < 2) {
        return array();
    }
    $json = sso_b64url_decode($parts[1]);
    $data = $json === false ? null : json_decode($json, true);
    return is_array($data) ? $data : array();
}

/**
 * 从 JSONP 响应中取出 JSON（QQ 接口兼容）
 */
function sso_strip_jsonp($body)
{
    $body = trim((string)$body);
    if ($body === '') {
        return $body;
    }
    if ($body[0] === '{' || $body[0] === '[') {
        return $body;
    }
    if (preg_match('/^[A-Za-z_$][A-Za-z0-9_$]*\s*\((.*)\)\s*;?$/s', $body, $m)) {
        return trim($m[1]);
    }
    return $body;
}

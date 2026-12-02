<?php
/**
 * 存储驱动基类：配置读取、HTTP 请求、通用工具
 */
abstract class SeaStorageBase implements SeaStorageInterface
{
    protected $cfg;
    protected $lastError = '';

    public function __construct($cfg)
    {
        $this->cfg = is_array($cfg) ? $cfg : array();
    }

    public function lastError()
    {
        return $this->lastError;
    }

    protected function option($key, $default = '')
    {
        if (isset($this->cfg[$key]) && $this->cfg[$key] !== '') {
            return $this->cfg[$key];
        }
        return $default;
    }

    protected function boolOption($key, $default = false)
    {
        if (!isset($this->cfg[$key]) || $this->cfg[$key] === '') {
            return $default;
        }
        return in_array((string)$this->cfg[$key], array('1', 'true', 'on', 'yes'), true);
    }

    /**
     * 规范化对象键：去掉开头斜杠、合并重复斜杠
     */
    protected function normalizeKey($objectKey)
    {
        $key = str_replace('\\', '/', (string)$objectKey);
        $key = preg_replace('#/+#', '/', $key);
        return ltrim($key, '/');
    }

    /**
     * URL 路径编码（保留 /）
     */
    protected function encodePath($path)
    {
        $path = $this->normalizeKey($path);
        $segments = explode('/', $path);
        foreach ($segments as $i => $seg) {
            $segments[$i] = rawurlencode($seg);
        }
        return implode('/', $segments);
    }

    /**
     * 根据扩展名推断 MIME
     */
    protected function mimeType($filename)
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $map = array(
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
            'gif' => 'image/gif', 'webp' => 'image/webp', 'bmp' => 'image/bmp',
            'svg' => 'image/svg+xml', 'ico' => 'image/x-icon',
            'flv' => 'video/x-flv', 'swf' => 'application/x-shockwave-flash'
        );
        return isset($map[$ext]) ? $map[$ext] : 'application/octet-stream';
    }

    /**
     * 通用 cURL 请求
     * @return array{code:int,body:string,error:string,headers:array}
     */
    protected function httpRequest($method, $url, $headers = array(), $body = null, $timeout = 60)
    {
        if (!function_exists('curl_init')) {
            return array('code' => 0, 'body' => '', 'error' => '服务器未启用 cURL 扩展', 'headers' => array());
        }
        $ch = curl_init();
        $respHeaders = array();
        $headerLines = array('Expect:');
        foreach ($headers as $k => $v) {
            $headerLines[] = $k . ': ' . $v;
        }
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headerLines);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $this->boolOption('ssl', true));
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $this->boolOption('ssl', true) ? 2 : 0);
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($ch, $line) use (&$respHeaders) {
            $p = strpos($line, ':');
            if ($p !== false) {
                $name = strtolower(trim(substr($line, 0, $p)));
                $respHeaders[$name] = trim(substr($line, $p + 1));
            }
            return strlen($line);
        });
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $resp = curl_exec($ch);
        $err = curl_error($ch);
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        curl_close($ch);
        return array('code' => $code, 'body' => $resp === false ? '' : $resp, 'error' => $err, 'headers' => $respHeaders);
    }

    /**
     * 以文件流方式上传（避免整文件读入内存），支持从指定偏移读取指定长度
     * @return array{code:int,body:string,error:string,headers:array}
     */
    protected function httpUploadStream($url, $headers, $filePath, $offset, $length, $timeout = 300)
    {
        if (!function_exists('curl_init')) {
            return array('code' => 0, 'body' => '', 'error' => '服务器未启用 cURL 扩展', 'headers' => array());
        }
        $fh = @fopen($filePath, 'rb');
        if ($fh === false) {
            return array('code' => 0, 'body' => '', 'error' => '无法读取本地文件', 'headers' => array());
        }
        if ($offset > 0) {
            fseek($fh, $offset);
        }
        $ch = curl_init();
        $respHeaders = array();
        $headerLines = array('Expect:', 'Content-Length: ' . intval($length));
        foreach ($headers as $k => $v) {
            if (strcasecmp($k, 'Content-Length') === 0) {
                continue;
            }
            $headerLines[] = $k . ': ' . $v;
        }
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_UPLOAD, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
        curl_setopt($ch, CURLOPT_INFILE, $fh);
        curl_setopt($ch, CURLOPT_INFILESIZE, intval($length));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headerLines);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $this->boolOption('ssl', true));
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $this->boolOption('ssl', true) ? 2 : 0);
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($ch, $line) use (&$respHeaders) {
            $p = strpos($line, ':');
            if ($p !== false) {
                $name = strtolower(trim(substr($line, 0, $p)));
                $respHeaders[$name] = trim(substr($line, $p + 1));
            }
            return strlen($line);
        });
        $resp = curl_exec($ch);
        $err = curl_error($ch);
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        curl_close($ch);
        fclose($fh);
        return array('code' => $code, 'body' => $resp === false ? '' : $resp, 'error' => $err, 'headers' => $respHeaders);
    }

    /**
     * 把 HTTP / cURL 失败转换为简洁、可读且不泄露内部 Key 的提示
     */
    protected function describeHttpError($action, $res)
    {
        $code = isset($res['code']) ? intval($res['code']) : 0;
        if ($code === 0) {
            $err = isset($res['error']) ? (string)$res['error'] : '';
            if (stripos($err, 'resolve host') !== false) {
                $why = '域名解析失败';
            } elseif (stripos($err, 'timed out') !== false) {
                $why = '连接超时';
            } elseif (stripos($err, 'SSL') !== false || stripos($err, 'certificate') !== false) {
                $why = 'SSL 证书校验失败';
            } elseif (stripos($err, 'connect') !== false) {
                $why = '无法连接服务端点';
            } else {
                $why = '网络请求失败';
            }
            return $action . '失败：' . $why . '，请检查 Endpoint、网络与 SSL 设置';
        }
        $body = isset($res['body']) ? (string)$res['body'] : '';
        $s3code = '';
        $s3msg = '';
        if ($body !== '' && preg_match('#<Code>\s*([^<]+?)\s*</Code>#i', $body, $m)) {
            $s3code = $m[1];
        }
        if ($body !== '' && preg_match('#<Message>\s*([^<]*?)\s*</Message>#i', $body, $m2)) {
            $s3msg = $m2[1];
        }
        $map = array(
            'InvalidAccessKeyId' => 'Access Key 不存在',
            'SignatureDoesNotMatch' => '签名不匹配，请检查 Secret Key',
            'AccessDenied' => '拒绝访问，请检查账号权限',
            'NoSuchBucket' => '存储桶不存在',
            'NoSuchKey' => '对象不存在',
            'BucketAlreadyExists' => '存储桶已存在',
            'RequestTimeTooSkewed' => '服务器时间与存储服务偏差过大',
            'EntityTooLarge' => '文件超过存储服务限制',
            'InvalidPart' => '分片校验失败',
            'NoSuchUpload' => '分片上传会话不存在或已过期',
        );
        if ($s3code !== '') {
            $detail = isset($map[$s3code]) ? $map[$s3code] : ($s3msg !== '' ? $s3msg : $s3code);
            return $action . '失败：HTTP ' . $code . '（' . $s3code . '：' . $detail . '）';
        }
        return $action . '失败：HTTP ' . $code . '（服务端返回异常响应）';
    }

    /**
     * 判断 HTTP 状态码是否表示成功
     */
    protected function isSuccessCode($code)
    {
        return $code >= 200 && $code < 300;
    }

    protected function setError($msg)
    {
        $this->lastError = $msg;
        return false;
    }

    /**
     * 默认测试：上传并删除一个临时对象
     */
    public function testConnection()
    {
        $testKey = '__seacms_conn_test__/' . md5(uniqid('', true)) . '.txt';
        $tmp = tempnam(sys_get_temp_dir(), 'seaoss');
        if ($tmp === false) {
            return $this->setError('无法创建临时文件');
        }
        file_put_contents($tmp, 'seacms oss connection test ' . date('Y-m-d H:i:s'));
        $ok = $this->uploadFile($tmp, $testKey);
        @unlink($tmp);
        if ($ok) {
            $this->deleteObject($testKey);
        }
        return $ok;
    }
}

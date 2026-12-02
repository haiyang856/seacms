<?php
/**
 * 腾讯云 COS 原生接口驱动
 */
class SeaStorageTencentCos extends SeaStorageBase
{
    protected function bucketHost()
    {
        $endpoint = preg_replace('#^https?://#', '', trim($this->option('endpoint')));
        if ($endpoint === '') {
            $endpoint = $this->option('bucket') . '.cos.' . $this->option('region', 'ap-guangzhou') . '.myqcloud.com';
        }
        return rtrim($endpoint, '/');
    }

    protected function objectUrl($key)
    {
        $url = 'https://' . $this->bucketHost();
        if ($key !== '') {
            $url .= '/' . $this->encodePath($key);
        }
        return $url;
    }

    public function uploadFile($localPath, $objectKey)
    {
        $body = @file_get_contents($localPath);
        if ($body === false) {
            return $this->setError('无法读取本地文件：' . $localPath);
        }
        return $this->send('PUT', $objectKey, $body, $this->mimeType($localPath));
    }

    protected function send($method, $objectKey, $body, $mime)
    {
        $key = $this->normalizeKey($objectKey);
        $url = $this->objectUrl($key);
        $path = '/' . $this->encodePath($key);
        $host = $this->bucketHost();
        $now = time();
        $signTime = $now . ';' . ($now + 3600);
        $keyTime = $signTime;
        $httpString = strtolower($method) . "\n" . $path . "\n\nhost=" . $host . "\n";
        $sha1HttpString = sha1($httpString);
        $stringToSign = "sha1\n" . $signTime . "\n" . $sha1HttpString . "\n";
        $sk = $this->option('secret_key');
        $ak = $this->option('access_key');
        if ($ak === '' || $sk === '') {
            return $this->setError('未配置 SecretId / SecretKey');
        }
        $signKey = hash_hmac('sha1', $keyTime, $sk);
        $signature = hash_hmac('sha1', $stringToSign, $signKey);
        $auth = 'q-sign-algorithm=sha1&q-ak=' . $ak . '&q-sign-time=' . $signTime
            . '&q-key-time=' . $keyTime . '&q-header-list=host&q-url-param-list=&q-signature=' . $signature;

        $headers = array(
            'Host' => $host,
            'Authorization' => $auth,
            'Content-Type' => $mime,
            'Content-Length' => (string)strlen($body),
        );
        $res = $this->httpRequest($method, $url, $headers, $body);
        if (!$this->isSuccessCode($res['code'])) {
            return $this->setError(strtoupper($method) . ' 失败 HTTP ' . $res['code'] . ' ' . $res['body'] . ' ' . $res['error']);
        }
        return true;
    }

    public function deleteObject($objectKey)
    {
        return $this->send('DELETE', $objectKey, '', '');
    }

    public function exists($objectKey)
    {
        $key = $this->normalizeKey($objectKey);
        $url = $this->objectUrl($key);
        $host = $this->bucketHost();
        $now = time();
        $signTime = $now . ';' . ($now + 3600);
        $httpString = "head\n/" . $this->encodePath($key) . "\n\nhost=" . $host . "\n";
        $stringToSign = "sha1\n" . $signTime . "\n" . sha1($httpString) . "\n";
        $sk = $this->option('secret_key');
        $ak = $this->option('access_key');
        if ($ak === '' || $sk === '') {
            return false;
        }
        $signKey = hash_hmac('sha1', $signTime, $sk);
        $signature = hash_hmac('sha1', $stringToSign, $signKey);
        $auth = 'q-sign-algorithm=sha1&q-ak=' . $ak . '&q-sign-time=' . $signTime
            . '&q-key-time=' . $signTime . '&q-header-list=host&q-url-param-list=&q-signature=' . $signature;
        $res = $this->httpRequest('HEAD', $url, array('Host' => $host, 'Authorization' => $auth), null, 20);
        return $res['code'] >= 200 && $res['code'] < 300;
    }

    public function publicUrl($objectKey)
    {
        $key = $this->encodePath($objectKey);
        $base = trim($this->option('public_url'));
        if ($base !== '') {
            return rtrim($base, '/') . '/' . $key;
        }
        return $this->objectUrl($key);
    }
}

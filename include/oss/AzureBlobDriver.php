<?php
/**
 * Azure Blob Storage 原生接口驱动（SharedKey 签名）
 */
class SeaStorageAzureBlob extends SeaStorageBase
{
    protected function account()
    {
        return $this->option('azure_account');
    }

    protected function container()
    {
        return $this->option('azure_container');
    }

    protected function baseUrl()
    {
        $endpoint = trim($this->option('endpoint'));
        if ($endpoint === '') {
            $endpoint = 'https://' . $this->account() . '.blob.core.windows.net';
        }
        return rtrim($endpoint, '/');
    }

    protected function objectUrl($key)
    {
        $url = $this->baseUrl() . '/' . rawurlencode($this->container());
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
        $key = $this->normalizeKey($objectKey);
        $mime = $this->mimeType($localPath);
        $headers = array(
            'x-ms-date' => gmdate('D, d M Y H:i:s \G\M\T'),
            'x-ms-version' => '2021-08-06',
            'x-ms-blob-type' => 'BlockBlob',
            'Content-Type' => $mime,
            'Content-Length' => (string)strlen($body),
        );
        $auth = $this->authorization('PUT', $key, $headers);
        if ($auth === false) {
            return false;
        }
        $headers['Authorization'] = $auth;
        $res = $this->httpRequest('PUT', $this->objectUrl($key), $headers, $body);
        if (!$this->isSuccessCode($res['code'])) {
            return $this->setError('上传失败 HTTP ' . $res['code'] . ' ' . $res['body'] . ' ' . $res['error']);
        }
        return true;
    }

    public function deleteObject($objectKey)
    {
        $key = $this->normalizeKey($objectKey);
        $headers = array(
            'x-ms-date' => gmdate('D, d M Y H:i:s \G\M\T'),
            'x-ms-version' => '2021-08-06',
        );
        $auth = $this->authorization('DELETE', $key, $headers);
        if ($auth === false) {
            return false;
        }
        $headers['Authorization'] = $auth;
        $res = $this->httpRequest('DELETE', $this->objectUrl($key), $headers, null);
        if (!$this->isSuccessCode($res['code']) && $res['code'] != 404) {
            return $this->setError('删除失败 HTTP ' . $res['code'] . ' ' . $res['body']);
        }
        return true;
    }

    public function exists($objectKey)
    {
        $key = $this->normalizeKey($objectKey);
        $headers = array(
            'x-ms-date' => gmdate('D, d M Y H:i:s \G\M\T'),
            'x-ms-version' => '2021-08-06',
        );
        $auth = $this->authorization('HEAD', $key, $headers);
        if ($auth === false) {
            return false;
        }
        $headers['Authorization'] = $auth;
        $res = $this->httpRequest('HEAD', $this->objectUrl($key), $headers, null, 20);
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

    protected function authorization($method, $key, &$headers)
    {
        $account = $this->account();
        $keyBase64 = $this->option('azure_key');
        if ($account === '' || $keyBase64 === '') {
            return $this->setError('未配置 Azure 账户或密钥');
        }
        $lower = array();
        foreach ($headers as $k => $v) {
            $lk = strtolower($k);
            if (strpos($lk, 'x-ms-') === 0) {
                $lower[$lk] = trim($v);
            }
        }
        ksort($lower);
        $canonicalHeaders = '';
        foreach ($lower as $k => $v) {
            $canonicalHeaders .= $k . ':' . $v . "\n";
        }
        $canonicalResource = '/' . $account . '/' . $this->container() . '/' . $key;

        $contentLength = '';
        foreach ($headers as $k => $v) {
            if (strcasecmp($k, 'Content-Length') === 0 && intval($v) > 0) {
                $contentLength = (string)intval($v);
            }
        }
        $contentType = '';
        foreach ($headers as $k => $v) {
            if (strcasecmp($k, 'Content-Type') === 0) {
                $contentType = $v;
            }
        }
        $date = '';
        foreach ($headers as $k => $v) {
            if (strcasecmp($k, 'x-ms-date') === 0) {
                $date = '';
            }
        }
        $stringToSign = $method . "\n\n\n" . $contentLength . "\n\n" . $contentType . "\n" . $date . "\n\n\n\n\n"
            . $canonicalHeaders . $canonicalResource;
        $sig = base64_encode(hash_hmac('sha256', $stringToSign, base64_decode($keyBase64), true));
        return 'SharedKey ' . $account . ':' . $sig;
    }
}

<?php
/**
 * 阿里云 OSS 原生接口驱动
 */
class SeaStorageAliyunOss extends SeaStorageBase
{
    protected function bucketHost()
    {
        $endpoint = preg_replace('#^https?://#', '', trim($this->option('endpoint')));
        if ($endpoint === '') {
            $endpoint = 'oss-' . $this->option('region', 'cn-hangzhou') . '.aliyuncs.com';
        }
        return $this->option('bucket') . '.' . rtrim($endpoint, '/');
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
        $key = $this->normalizeKey($objectKey);
        $mime = $this->mimeType($localPath);
        $date = gmdate('D, d M Y H:i:s \G\M\T');
        $headers = array(
            'Date' => $date,
            'Content-Type' => $mime,
            'Content-Length' => (string)strlen($body),
        );
        $auth = $this->authorization('PUT', $key, $mime, $date);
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
        $date = gmdate('D, d M Y H:i:s \G\M\T');
        $headers = array('Date' => $date);
        $auth = $this->authorization('DELETE', $key, '', $date);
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
        $date = gmdate('D, d M Y H:i:s \G\M\T');
        $headers = array('Date' => $date);
        $auth = $this->authorization('HEAD', $key, '', $date);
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

    protected function authorization($method, $key, $contentType, $date)
    {
        $ak = $this->option('access_key');
        $sk = $this->option('secret_key');
        if ($ak === '' || $sk === '') {
            return $this->setError('未配置 Access Key / Secret Key');
        }
        $resource = '/' . $this->option('bucket') . '/' . $key;
        $stringToSign = $method . "\n\n" . $contentType . "\n" . $date . "\n" . $resource;
        $signature = base64_encode(hash_hmac('sha1', $stringToSign, $sk, true));
        return 'OSS ' . $ak . ':' . $signature;
    }
}

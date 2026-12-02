<?php
/**
 * 七牛云 Kodo 原生接口驱动
 */
class SeaStorageQiniu extends SeaStorageBase
{
    protected function base64Url($data)
    {
        return str_replace(array('+', '/'), array('-', '_'), base64_encode($data));
    }

    protected function uploadToken($key)
    {
        $policy = json_encode(array(
            'scope' => $this->option('bucket') . ':' . $key,
            'deadline' => time() + 3600,
        ));
        $encodedPolicy = $this->base64Url($policy);
        $sign = $this->base64Url(hash_hmac('sha1', $encodedPolicy, $this->option('secret_key'), true));
        return $this->option('access_key') . ':' . $sign . ':' . $encodedPolicy;
    }

    protected function manageToken($path)
    {
        $signingStr = "POST\n" . $path . "\n";
        $sign = $this->base64Url(hash_hmac('sha1', $signingStr, $this->option('secret_key'), true));
        return $this->option('access_key') . ':' . $sign;
    }

    public function uploadFile($localPath, $objectKey)
    {
        if (!function_exists('curl_init')) {
            return $this->setError('服务器未启用 cURL 扩展');
        }
        $key = $this->normalizeKey($objectKey);
        $endpoint = trim($this->option('endpoint'));
        if ($endpoint === '') {
            $endpoint = 'https://up.qiniup.com';
        }
        $token = $this->uploadToken($key);
        $post = array(
            'token' => $token,
            'key' => $key,
            'file' => new CURLFile($localPath, $this->mimeType($localPath), basename($localPath)),
        );
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $endpoint);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
        curl_setopt($ch, CURLOPT_TIMEOUT, 120);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $this->boolOption('ssl', true));
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $this->boolOption('ssl', true) ? 2 : 0);
        $resp = curl_exec($ch);
        $err = curl_error($ch);
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        curl_close($ch);
        if (($code < 200 || $code >= 300) || $resp === false) {
            return $this->setError('上传失败 HTTP ' . $code . ' ' . $resp . ' ' . $err);
        }
        $data = json_decode($resp, true);
        if (!is_array($data) || empty($data['key'])) {
            return $this->setError('七牛返回数据异常：' . $resp);
        }
        return true;
    }

    public function deleteObject($objectKey)
    {
        $key = $this->normalizeKey($objectKey);
        $entry = $this->base64Url($this->option('bucket') . ':' . $key);
        $path = '/delete/' . $entry;
        $token = $this->manageToken($path);
        $host = trim($this->option('rs_host'));
        if ($host === '') {
            $host = 'https://rs.qiniuapi.com';
        }
        $res = $this->httpRequest('POST', rtrim($host, '/') . $path, array('Authorization' => 'QBox ' . $token), '');
        if (!$this->isSuccessCode($res['code']) && $res['code'] != 612) {
            return $this->setError('删除失败 HTTP ' . $res['code'] . ' ' . $res['body']);
        }
        return true;
    }

    public function exists($objectKey)
    {
        $key = $this->normalizeKey($objectKey);
        $entry = $this->base64Url($this->option('bucket') . ':' . $key);
        $path = '/stat/' . $entry;
        $token = $this->manageToken($path);
        $host = trim($this->option('rs_host'));
        if ($host === '') {
            $host = 'https://rs.qiniuapi.com';
        }
        $res = $this->httpRequest('POST', rtrim($host, '/') . $path, array('Authorization' => 'QBox ' . $token), '', 20);
        return $res['code'] == 200;
    }

    public function publicUrl($objectKey)
    {
        $key = $this->encodePath($objectKey);
        $base = trim($this->option('public_url'));
        if ($base === '') {
            $base = 'https://' . $this->option('bucket') . '.qiniudn.com';
        }
        return rtrim($base, '/') . '/' . $key;
    }
}

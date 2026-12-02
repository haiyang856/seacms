<?php
/**
 * Amazon S3 及全部 S3 兼容协议驱动
 * 适用：自建 MinIO、AWS S3、华为云 OBS、Google Cloud Storage(S3 互操作)、
 *       Wasabi、DigitalOcean Spaces、Backblaze B2、Cloudflare R2
 */
class SeaStorageS3 extends SeaStorageBase
{
    const MULTIPART_THRESHOLD = 5242880; // 5MiB，超过则启用分片上传
    const PART_SIZE = 5242880;           // 分片大小 5MiB（除最后一片外不得小于 5MiB）

    public function uploadFile($localPath, $objectKey)
    {
        if (!is_file($localPath)) {
            return $this->setError('无法读取本地文件：' . $localPath);
        }
        $size = @filesize($localPath);
        if ($size === false) {
            return $this->setError('无法读取本地文件：' . $localPath);
        }
        $mime = $this->mimeType($localPath);
        if ($size >= self::MULTIPART_THRESHOLD) {
            return $this->uploadMultipart($localPath, $objectKey, $size, $mime);
        }
        return $this->putFile($localPath, $objectKey, $size, $mime);
    }

    protected function resolveRegion()
    {
        $region = $this->option('region');
        if ($region !== '') {
            return $region;
        }
        $provider = isset($this->cfg['provider']) ? $this->cfg['provider'] : 'aws';
        switch ($provider) {
            case 'do': return 'nyc3';
            case 'b2': return 'us-west-004';
            case 'huawei': return 'cn-north-4';
            default: return 'us-east-1';
        }
    }

    /**
     * 小文件：流式单次 PUT（不将整文件读入内存）
     */
    protected function putFile($localPath, $objectKey, $size, $mime)
    {
        $key = $this->normalizeKey($objectKey);
        $url = $this->objectUrl($key);
        // 使用 UNSIGNED-PAYLOAD 以支持流式上传，避免为计算哈希而读取整个文件
        $headers = array(
            'Content-Type' => $mime,
            'x-amz-content-sha256' => 'UNSIGNED-PAYLOAD',
        );
        $signed = $this->signV4('PUT', $url, $headers, 'UNSIGNED-PAYLOAD');
        if ($signed === false) {
            return false;
        }
        $res = $this->httpUploadStream($url, $signed, $localPath, 0, $size, 300);
        if (!$this->isSuccessCode($res['code'])) {
            return $this->setError($this->describeHttpError('上传', $res));
        }
        return true;
    }

    /**
     * 大文件：S3 Multipart Upload，按 5MiB 分片流式上传并支持失败重试
     */
    protected function uploadMultipart($localPath, $objectKey, $size, $mime)
    {
        $key = $this->normalizeKey($objectKey);
        $url = $this->objectUrl($key);
        $initUrl = $url . '?uploads';
        $headers = array(
            'Content-Type' => $mime,
            'x-amz-content-sha256' => 'UNSIGNED-PAYLOAD',
        );
        $signed = $this->signV4('POST', $initUrl, $headers, 'UNSIGNED-PAYLOAD');
        if ($signed === false) {
            return false;
        }
        $res = $this->httpRequest('POST', $initUrl, $signed, '', 60);
        if (!$this->isSuccessCode($res['code'])) {
            return $this->setError($this->describeHttpError('初始化分片上传', $res));
        }
        if (!preg_match('#<UploadId>([^<]+)</UploadId>#i', $res['body'], $m)) {
            return $this->setError('初始化分片上传失败：未返回 UploadId');
        }
        $uploadId = $m[1];
        $parts = array();
        $partNumber = 1;
        $offset = 0;
        while ($offset < $size) {
            $length = min(self::PART_SIZE, $size - $offset);
            $partUrl = $url . '?partNumber=' . $partNumber . '&uploadId=' . rawurlencode($uploadId);
            $pres = null;
            for ($try = 1; $try <= 3; $try++) {
                $partHeaders = array(
                    'Content-Type' => $mime,
                    'x-amz-content-sha256' => 'UNSIGNED-PAYLOAD',
                );
                $signedPart = $this->signV4('PUT', $partUrl, $partHeaders, 'UNSIGNED-PAYLOAD');
                if ($signedPart === false) {
                    $this->abortMultipart($url, $uploadId);
                    return false;
                }
                $pres = $this->httpUploadStream($partUrl, $signedPart, $localPath, $offset, $length, 300);
                if ($this->isSuccessCode($pres['code'])) {
                    break;
                }
            }
            if ($pres === null || !$this->isSuccessCode($pres['code'])) {
                $this->abortMultipart($url, $uploadId);
                if ($pres === null) {
                    return $this->setError('上传分片 ' . $partNumber . ' 失败：多次重试仍未成功');
                }
                return $this->setError($this->describeHttpError('上传分片 ' . $partNumber, $pres));
            }
            $etag = isset($pres['headers']['etag']) ? $pres['headers']['etag'] : '';
            if ($etag === '') {
                $this->abortMultipart($url, $uploadId);
                return $this->setError('上传分片 ' . $partNumber . ' 失败：未返回 ETag');
            }
            $parts[] = array('n' => $partNumber, 'etag' => $etag);
            $offset += $length;
            $partNumber++;
        }
        $xml = '<CompleteMultipartUpload>';
        foreach ($parts as $p) {
            $xml .= '<Part><PartNumber>' . $p['n'] . '</PartNumber><ETag>' . htmlspecialchars($p['etag'], ENT_QUOTES) . '</ETag></Part>';
        }
        $xml .= '</CompleteMultipartUpload>';
        $payloadHash = hash('sha256', $xml);
        $completeUrl = $url . '?uploadId=' . rawurlencode($uploadId);
        $completeHeaders = array(
            'Content-Type' => 'application/xml',
            'x-amz-content-sha256' => $payloadHash,
        );
        $signedComplete = $this->signV4('POST', $completeUrl, $completeHeaders, $payloadHash);
        if ($signedComplete === false) {
            $this->abortMultipart($url, $uploadId);
            return false;
        }
        $cres = $this->httpRequest('POST', $completeUrl, $signedComplete, $xml, 120);
        if (!$this->isSuccessCode($cres['code'])) {
            $this->abortMultipart($url, $uploadId);
            return $this->setError($this->describeHttpError('合并分片', $cres));
        }
        return true;
    }

    protected function abortMultipart($url, $uploadId)
    {
        $payloadHash = hash('sha256', '');
        $abortUrl = $url . '?uploadId=' . rawurlencode($uploadId);
        $signed = $this->signV4('DELETE', $abortUrl, array('x-amz-content-sha256' => $payloadHash), $payloadHash);
        if ($signed !== false) {
            $this->httpRequest('DELETE', $abortUrl, $signed, null, 30);
        }
    }

    public function deleteObject($objectKey)
    {
        $key = $this->normalizeKey($objectKey);
        $url = $this->objectUrl($key);
        $payloadHash = hash('sha256', '');
        $signed = $this->signV4('DELETE', $url, array('x-amz-content-sha256' => $payloadHash), $payloadHash);
        if ($signed === false) {
            return false;
        }
        $res = $this->httpRequest('DELETE', $url, $signed, null);
        if (!$this->isSuccessCode($res['code']) && $res['code'] != 404) {
            return $this->setError($this->describeHttpError('删除', $res));
        }
        return true;
    }

    public function exists($objectKey)
    {
        $key = $this->normalizeKey($objectKey);
        $url = $this->objectUrl($key);
        $payloadHash = hash('sha256', '');
        $signed = $this->signV4('HEAD', $url, array('x-amz-content-sha256' => $payloadHash), $payloadHash);
        if ($signed === false) {
            return false;
        }
        $res = $this->httpRequest('HEAD', $url, $signed, null, 20);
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

    /**
     * 生成对象访问 URL（带桶名的 S3 地址）
     */
    protected function objectUrl($key)
    {
        $endpoint = rtrim($this->option('endpoint'), '/');
        $provider = isset($this->cfg['provider']) ? $this->cfg['provider'] : 'aws';
        if ($endpoint === '') {
            $region = $this->option('region', '');
            switch ($provider) {
                case 'wasabi':
                    $region = $region === '' ? 'us-east-1' : $region;
                    $endpoint = 'https://s3.' . $region . '.wasabisys.com';
                    break;
                case 'do':
                    $region = $region === '' ? 'nyc3' : $region;
                    $endpoint = 'https://' . $region . '.digitaloceanspaces.com';
                    break;
                case 'b2':
                    $region = $region === '' ? 'us-west-004' : $region;
                    $endpoint = 'https://s3.' . $region . '.backblazeb2.com';
                    break;
                case 'huawei':
                    $region = $region === '' ? 'cn-north-4' : $region;
                    $endpoint = 'https://obs.' . $region . '.myhuaweicloud.com';
                    break;
                case 'gcs':
                    $endpoint = 'https://storage.googleapis.com';
                    break;
                default:
                    $region = $region === '' ? 'us-east-1' : $region;
                    $endpoint = $region === 'us-east-1'
                        ? 'https://s3.amazonaws.com'
                        : 'https://s3.' . $region . '.amazonaws.com';
                    break;
            }
        } elseif (!preg_match('#^https?://#i', $endpoint)) {
            $endpoint = 'http://' . $endpoint;
        }
        $bucket = $this->option('bucket');
        $pathStyle = $this->boolOption('path_style', false);
        $parts = parse_url($endpoint);
        $scheme = isset($parts['scheme']) ? $parts['scheme'] : 'https';
        $host = isset($parts['host']) ? $parts['host'] : $endpoint;
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';
        $basePath = isset($parts['path']) ? rtrim($parts['path'], '/') : '';

        if ($pathStyle) {
            $url = $scheme . '://' . $host . $port . $basePath . '/' . $bucket;
        } else {
            $url = $scheme . '://' . $bucket . '.' . $host . $port . $basePath;
        }
        if ($key !== '') {
            $url .= '/' . $this->encodePath($key);
        }
        return $url;
    }

    /**
     * AWS Signature V4 签名
     * @return array|false 返回可直接交给 cURL 的 header 数组
     */
    protected function signV4($method, $url, $headers, $payloadHash)
    {
        $ak = $this->option('access_key');
        $sk = $this->option('secret_key');
        if ($ak === '' || $sk === '') {
            return $this->setError('未配置 Access Key / Secret Key');
        }
        $parts = parse_url($url);
        $host = isset($parts['host']) ? $parts['host'] : '';
        if (isset($parts['port'])) {
            $host .= ':' . $parts['port'];
        }
        $canonicalUri = isset($parts['path']) && $parts['path'] !== '' ? $parts['path'] : '/';
        $canonicalQuery = '';
        if (isset($parts['query']) && $parts['query'] !== '') {
            parse_str($parts['query'], $q);
            ksort($q);
            $pairs = array();
            foreach ($q as $k => $v) {
                $pairs[] = rawurlencode($k) . '=' . rawurlencode($v);
            }
            $canonicalQuery = implode('&', $pairs);
        }

        $amzDate = gmdate('Ymd\THis\Z');
        $dateStamp = substr($amzDate, 0, 8);
        $headers['Host'] = $host;
        $headers['x-amz-date'] = $amzDate;

        $lower = array();
        foreach ($headers as $k => $v) {
            $lower[strtolower($k)] = trim((string)$v);
        }
        ksort($lower);
        $canonicalHeaders = '';
        foreach ($lower as $k => $v) {
            $canonicalHeaders .= $k . ':' . $v . "\n";
        }
        $signedHeaders = implode(';', array_keys($lower));

        $canonicalRequest = $method . "\n" . $canonicalUri . "\n" . $canonicalQuery . "\n"
            . $canonicalHeaders . "\n" . $signedHeaders . "\n" . $payloadHash;

        $region = $this->resolveRegion();
        $service = 's3';
        $scope = $dateStamp . '/' . $region . '/' . $service . '/aws4_request';
        $stringToSign = "AWS4-HMAC-SHA256\n" . $amzDate . "\n" . $scope . "\n" . hash('sha256', $canonicalRequest);

        $kDate = hash_hmac('sha256', $dateStamp, 'AWS4' . $sk, true);
        $kRegion = hash_hmac('sha256', $region, $kDate, true);
        $kService = hash_hmac('sha256', $service, $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);

        $headers['Authorization'] = 'AWS4-HMAC-SHA256 Credential=' . $ak . '/' . $scope
            . ', SignedHeaders=' . $signedHeaders . ', Signature=' . $signature;
        return $headers;
    }
}

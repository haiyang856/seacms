<?php
/**
 * 对象存储管理器：配置读写、驱动工厂、统一上传入口
 *
 * 扩展方式：新增一个实现 SeaStorageInterface 的驱动类，
 * 然后在 providerDefinitions() 中注册服务商与字段即可，
 * 上传核心（UploadService / upload.php / 迁移工具）无需任何修改。
 */
class SeaStorageManager
{
    protected static $config = null;
    protected static $driver = null;

    /** 所有可配置字段的元数据 */
    public static function fieldDefinitions()
    {
        return array(
            'endpoint' => array('label' => '服务端点 Endpoint', 'type' => 'text', 'hint' => '如 https://s3.us-east-1.amazonaws.com；MinIO 如 http://127.0.0.1:9000；留空使用默认端点'),
            'region' => array('label' => '区域 Region', 'type' => 'text', 'hint' => '如 us-east-1 / ap-guangzhou / cn-hangzhou；部分服务商可填 auto'),
            'bucket' => array('label' => '存储空间 Bucket', 'type' => 'text', 'hint' => '存储桶名称'),
            'access_key' => array('label' => 'Access Key / SecretId', 'type' => 'text', 'hint' => '访问密钥 ID'),
            'secret_key' => array('label' => 'Secret Key / SecretKey', 'type' => 'password', 'hint' => '访问密钥 Secret，注意保密'),
            'public_url' => array('label' => '公开访问域名', 'type' => 'text', 'hint' => '如 https://cdn.example.com，留空则使用服务商默认域名'),
            'path_prefix' => array('label' => '对象前缀', 'type' => 'text', 'hint' => '可选，如 site1；最终对象键为 前缀/相对路径'),
            'delete_local' => array('label' => '上传至 OSS 后，是否删除本地图片', 'type' => 'select', 'options' => array('0' => '保留本地副本（推荐）', '1' => '删除本地图片'), 'hint' => '删除后历史访问将完全依赖对象存储，请确认 CDN/存储可访问'),
            'path_style' => array('label' => '路径风格访问', 'type' => 'select', 'options' => array('0' => '否（虚拟主机 bucket.domain）', '1' => '是（domain/bucket）'), 'hint' => 'MinIO / R2 通常选择“是”'),
            'ssl' => array('label' => '校验 SSL 证书', 'type' => 'select', 'options' => array('1' => '开启', '0' => '关闭（自签证书）'), 'hint' => '自建服务使用自签证书时可关闭'),
            'rs_host' => array('label' => '七牛管理接口域名', 'type' => 'text', 'hint' => '默认 https://rs.qiniuapi.com'),
            'azure_account' => array('label' => 'Azure 存储账户', 'type' => 'text', 'hint' => 'Storage Account Name'),
            'azure_key' => array('label' => 'Azure 账户密钥', 'type' => 'password', 'hint' => 'Storage Account Key'),
            'azure_container' => array('label' => 'Azure 容器 Container', 'type' => 'text', 'hint' => 'Blob 容器名称'),
            'ftp_host' => array('label' => 'FTP 服务器', 'type' => 'text', 'hint' => 'IP 或域名，不含 http://'),
            'ftp_port' => array('label' => 'FTP 端口', 'type' => 'text', 'hint' => '一般为 21'),
            'ftp_user' => array('label' => 'FTP 用户名', 'type' => 'text', 'hint' => ''),
            'ftp_pass' => array('label' => 'FTP 密码', 'type' => 'password', 'hint' => ''),
            'ftp_root' => array('label' => 'FTP 根目录', 'type' => 'text', 'hint' => '如 /www/，根目录为 /'),
            'ftp_url' => array('label' => 'FTP 访问地址', 'type' => 'text', 'hint' => '如 https://static.example.com，末尾不要带 /'),
        );
    }

    /** 服务商注册表 */
    public static function providerDefinitions()
    {
        $s3fields = array('endpoint', 'region', 'bucket', 'access_key', 'secret_key', 'public_url', 'path_prefix', 'path_style', 'ssl');
        return array(
            'local' => array('label' => '本地存储（默认）', 'driver' => '', 'fields' => array()),
            'ftp' => array('label' => '自建 FTP', 'driver' => 'SeaStorageFtp',
                'fields' => array('ftp_host', 'ftp_port', 'ftp_user', 'ftp_pass', 'ftp_root', 'ftp_url', 'path_prefix')),
            'minio' => array('label' => '自建 MinIO', 'driver' => 'SeaStorageS3', 'fields' => $s3fields),
            'aliyun' => array('label' => '阿里云 OSS', 'driver' => 'SeaStorageAliyunOss',
                'fields' => array('region', 'endpoint', 'bucket', 'access_key', 'secret_key', 'public_url', 'path_prefix', 'ssl')),
            'tencent' => array('label' => '腾讯云 COS', 'driver' => 'SeaStorageTencentCos',
                'fields' => array('region', 'endpoint', 'bucket', 'access_key', 'secret_key', 'public_url', 'path_prefix', 'ssl')),
            'qiniu' => array('label' => '七牛云 Kodo', 'driver' => 'SeaStorageQiniu',
                'fields' => array('bucket', 'access_key', 'secret_key', 'public_url', 'endpoint', 'rs_host', 'path_prefix', 'ssl')),
            'huawei' => array('label' => '华为云 OBS', 'driver' => 'SeaStorageS3', 'fields' => $s3fields),
            'azure' => array('label' => 'Azure Blob Storage', 'driver' => 'SeaStorageAzureBlob',
                'fields' => array('azure_account', 'azure_key', 'azure_container', 'endpoint', 'public_url', 'path_prefix', 'ssl')),
            'gcs' => array('label' => 'Google Cloud Storage', 'driver' => 'SeaStorageS3', 'fields' => $s3fields),
            'aws' => array('label' => 'Amazon S3', 'driver' => 'SeaStorageS3', 'fields' => $s3fields),
            'wasabi' => array('label' => 'Wasabi', 'driver' => 'SeaStorageS3', 'fields' => $s3fields),
            'do' => array('label' => 'DigitalOcean Spaces', 'driver' => 'SeaStorageS3', 'fields' => $s3fields),
            'b2' => array('label' => 'Backblaze B2', 'driver' => 'SeaStorageS3', 'fields' => $s3fields),
            'r2' => array('label' => 'Cloudflare R2', 'driver' => 'SeaStorageS3', 'fields' => $s3fields),
        );
    }

    public static function defaultConfig()
    {
        return array(
            'enabled' => '0',
            'sync_upload' => '1',
            'provider' => 'local',
            'endpoint' => '',
            'region' => '',
            'bucket' => '',
            'access_key' => '',
            'secret_key' => '',
            'public_url' => '',
            'path_prefix' => '',
            'delete_local' => '0',
            'path_style' => '0',
            'ssl' => '1',
            'rs_host' => '',
            'azure_account' => '',
            'azure_key' => '',
            'azure_container' => '',
            'ftp_host' => '',
            'ftp_port' => '21',
            'ftp_user' => '',
            'ftp_pass' => '',
            'ftp_root' => '/',
            'ftp_url' => '',
        );
    }

    public static function configPath()
    {
        return sea_DATA . '/config.oss.php';
    }

    public static function loadConfig($force = false)
    {
        if (self::$config !== null && !$force) {
            return self::$config;
        }
        $cfg = self::defaultConfig();
        $file = self::configPath();
        if (is_file($file)) {
            include $file;
            if (isset($cfg_oss) && is_array($cfg_oss)) {
                $cfg = array_merge($cfg, $cfg_oss);
            }
        }
        self::$config = $cfg;
        return self::$config;
    }

    public static function saveConfig($cfg)
    {
        $defaults = self::defaultConfig();
        $clean = array();
        foreach ($defaults as $k => $v) {
            if (isset($cfg[$k]) && is_scalar($cfg[$k])) {
                $clean[$k] = (string)$cfg[$k];
            } else {
                $clean[$k] = $v;
            }
        }
        if (!isset(self::providerDefinitions()[$clean['provider']])) {
            $clean['provider'] = 'local';
        }
        $content = "<?php\n// 对象存储配置（由后台自动生成）\n\$cfg_oss = " . var_export($clean, true) . ";\n?>";
        $ok = @file_put_contents(self::configPath(), $content, LOCK_EX);
        if ($ok !== false) {
            clearstatcache(true, self::configPath());
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate(self::configPath(), true);
            }
            self::$config = $clean;
            self::$driver = null;
        }
        return $ok !== false;
    }

    public static function enabled($cfg = null)
    {
        $cfg = $cfg === null ? self::loadConfig() : $cfg;
        $provider = isset($cfg['provider']) ? $cfg['provider'] : 'local';
        $defs = self::providerDefinitions();
        return (isset($cfg['enabled']) && $cfg['enabled'] == '1')
            && $provider !== 'local'
            && isset($defs[$provider])
            && $defs[$provider]['driver'] !== '';
    }

    /** 新上传图片是否同步上传到 OSS（不影响迁移工具） */
    public static function syncUploadEnabled($cfg = null)
    {
        $cfg = $cfg === null ? self::loadConfig() : $cfg;
        return self::enabled($cfg) && (!isset($cfg['sync_upload']) || $cfg['sync_upload'] == '1');
    }

    /**
     * 创建当前配置对应的驱动
     * @return SeaStorageInterface|null
     */
    public static function create($cfg = null)
    {
        $cfg = $cfg === null ? self::loadConfig() : $cfg;
        $provider = isset($cfg['provider']) ? $cfg['provider'] : 'local';
        $defs = self::providerDefinitions();
        if (!isset($defs[$provider]) || $defs[$provider]['driver'] === '') {
            return null;
        }
        self::requireDriver($defs[$provider]['driver']);
        $class = $defs[$provider]['driver'];
        if (!class_exists($class)) {
            return null;
        }
        return new $class($cfg);
    }

    public static function driver($force = false)
    {
        if (self::$driver !== null && !$force) {
            return self::$driver;
        }
        self::$driver = self::create();
        return self::$driver;
    }

    protected static function requireDriver($class)
    {
        $map = array(
            'SeaStorageS3' => 'S3Driver.php',
            'SeaStorageAliyunOss' => 'AliyunOssDriver.php',
            'SeaStorageTencentCos' => 'TencentCosDriver.php',
            'SeaStorageQiniu' => 'QiniuDriver.php',
            'SeaStorageAzureBlob' => 'AzureBlobDriver.php',
            'SeaStorageFtp' => 'FtpDriver.php',
        );
        if (isset($map[$class]) && !class_exists($class, false)) {
            require_once dirname(__FILE__) . '/' . $map[$class];
        }
    }

    /** 将站内相对路径转换为对象键（可附加前缀） */
    public static function objectKey($relativePath, $cfg = null)
    {
        $cfg = $cfg === null ? self::loadConfig() : $cfg;
        $rel = ltrim(str_replace('\\', '/', (string)$relativePath), '/');
        $prefix = trim(isset($cfg['path_prefix']) ? $cfg['path_prefix'] : '', '/');
        return $prefix === '' ? $rel : $prefix . '/' . $rel;
    }

    public static function publicUrl($objectKey, $cfg = null)
    {
        $driver = $cfg === null ? self::driver() : self::create($cfg);
        if (!$driver) {
            return '';
        }
        return $driver->publicUrl($objectKey);
    }

    /**
     * 上传本地文件到对象存储
     * @return bool
     */
    public static function upload($localPath, $objectKey, &$err = null, $cfg = null)
    {
        $driver = $cfg === null ? self::driver() : self::create($cfg);
        if (!$driver) {
            $err = '未启用或未配置对象存储驱动';
            return false;
        }
        $ok = $driver->uploadFile($localPath, $objectKey);
        if (!$ok) {
            $err = $driver->lastError();
        }
        return $ok;
    }

    public static function delete($objectKey, &$err = null)
    {
        $driver = self::driver();
        if (!$driver) {
            $err = '未启用对象存储';
            return false;
        }
        $ok = $driver->deleteObject($objectKey);
        if (!$ok) {
            $err = $driver->lastError();
        }
        return $ok;
    }

    /** 当前存储对外的访问地址（FTP 使用 ftp_url） */
    protected static function publicBase($cfg)
    {
        $provider = isset($cfg['provider']) ? $cfg['provider'] : 'local';
        if ($provider === 'ftp') {
            $base = trim(isset($cfg['ftp_url']) ? $cfg['ftp_url'] : '');
            if ($base === '') {
                $base = 'http://' . trim(isset($cfg['ftp_host']) ? $cfg['ftp_host'] : '');
                $root = trim(isset($cfg['ftp_root']) ? $cfg['ftp_root'] : '', '/');
                if ($root !== '') {
                    $base .= '/' . $root;
                }
            }
            return $base;
        }
        return trim(isset($cfg['public_url']) ? $cfg['public_url'] : '');
    }

    /**
     * 根据访问 URL 反推对象键并删除
     */
    public static function deleteByUrl($url)
    {
        if (!self::enabled() || !is_string($url) || $url === '') {
            return false;
        }
        $cfg = self::loadConfig();
        $key = '';
        $public = rtrim(self::publicBase($cfg), '/');
        if ($public !== '' && strpos($url, $public . '/') === 0) {
            $key = substr($url, strlen($public) + 1);
        } else {
            // 非公开域名前缀的 URL 必须先确认属于当前对象存储自身域名，拒绝外域 URL
            if (!self::isOwnUrl($url, $cfg)) {
                return false;
            }
            $p = parse_url($url);
            if (!is_array($p) || empty($p['path'])) {
                return false;
            }
            $key = rawurldecode((string)$p['path']);
            $key = ltrim(str_replace('\\', '/', $key), '/');
            $bucket = isset($cfg['bucket']) ? (string)$cfg['bucket'] : '';
            if ($bucket !== '' && strpos($key, $bucket . '/') === 0) {
                $key = substr($key, strlen($bucket) + 1);
            }
        }
        $key = ltrim(str_replace('\\', '/', $key), '/');
        $prefix = trim(isset($cfg['path_prefix']) ? $cfg['path_prefix'] : '', '/');
        if ($prefix !== '' && strpos($key, $prefix . '/') === 0) {
            $key = substr($key, strlen($prefix) + 1);
        }
        if ($key === '' || strpos($key, '..') !== false || strpos($key, "\0") !== false) {
            return false;
        }
        // 仅允许删除上传目录下的对象，避免按任意 path 反推桶内其他对象
        if (!preg_match('#^uploads/#', $key)) {
            return false;
        }
        // deleteByUrl 传入的是去掉前缀后的站内相对路径，需要再次补回前缀
        return self::delete(self::objectKey($key));
    }

    /** 是否为当前对象存储自身返回的地址（避免采集时重复下载） */
    public static function isOwnUrl($url, $cfg = null)
    {
        $cfg = $cfg === null ? self::loadConfig() : $cfg;
        if (!self::enabled($cfg)) {
            return false;
        }
        if (!is_string($url) || $url === '') {
            return false;
        }
        $public = self::publicBase($cfg);
        if ($public !== '' && strpos($url, rtrim($public, '/') . '/') === 0) {
            return true;
        }
        $endpoint = trim(isset($cfg['endpoint']) ? $cfg['endpoint'] : '');
        if ($endpoint !== '' && strpos($url, rtrim($endpoint, '/') . '/') === 0) {
            return true;
        }
        // 兼容虚拟主机风格（bucket.endpoint）的自身域名
        $u = parse_url($url);
        if (is_array($u) && !empty($u['host'])) {
            $urlHost = strtolower((string)$u['host']);
            $hosts = array();
            if ($public !== '') {
                $p = parse_url($public);
                if (!empty($p['host'])) $hosts[] = strtolower((string)$p['host']);
            }
            if ($endpoint !== '') {
                $e = parse_url($endpoint);
                if (!empty($e['host'])) {
                    $hosts[] = strtolower((string)$e['host']);
                    $bucket = trim(isset($cfg['bucket']) ? (string)$cfg['bucket'] : '');
                    if ($bucket !== '') $hosts[] = strtolower($bucket . '.' . $e['host']);
                }
            }
            if (in_array($urlHost, $hosts, true)) {
                return true;
            }
        }
        return false;
    }

    /** 是否为站内本地相对路径 */
    public static function isLocalPath($value)
    {
        $value = trim((string)$value);
        if ($value === '') {
            return false;
        }
        if (preg_match('#^(https?:)?//#i', $value) || stripos($value, 'data:') === 0) {
            return false;
        }
        return true;
    }

    /** 写入异常日志 */
    public static function logException($scene, $key, $message)
    {
        $file = sea_DATA . '/oss_exception.log';
        // 日志超过 1MB 时先清空，避免无限增长
        if (@filesize($file) > 1024 * 1024) {
            @file_put_contents($file, '', LOCK_EX);
        }
        $line = date('Y-m-d H:i:s') . "\t" . $scene . "\t" . $key . "\t" . str_replace(array("\r", "\n"), ' ', (string)$message) . "\n";
        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }
}

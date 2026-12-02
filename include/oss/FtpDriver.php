<?php
/**
 * 自建 FTP 存储驱动
 */
class SeaStorageFtp extends SeaStorageBase
{
    protected $conn = null;

    protected function connect()
    {
        if ($this->conn) {
            return true;
        }
        if (!function_exists('ftp_connect')) {
            return $this->setError('服务器未启用 FTP 扩展');
        }
        $host = $this->option('ftp_host');
        $port = intval($this->option('ftp_port', 21));
        if ($host === '') {
            return $this->setError('未配置 FTP 服务器地址');
        }
        $this->conn = @ftp_connect($host, $port, 15);
        if (!$this->conn) {
            return $this->setError('连接 FTP 服务器失败');
        }
        if (!@ftp_login($this->conn, $this->option('ftp_user'), $this->option('ftp_pass'))) {
            @ftp_close($this->conn);
            $this->conn = null;
            return $this->setError('FTP 用户名或密码错误');
        }
        @ftp_pasv($this->conn, true);
        return true;
    }

    protected function root()
    {
        $root = '/' . trim($this->option('ftp_root'), '/');
        return $root === '/' ? '/' : rtrim($root, '/') . '/';
    }

    protected function ensureDir($dir)
    {
        $parts = array_filter(explode('/', trim($dir, '/')));
        $path = '';
        foreach ($parts as $part) {
            $path .= '/' . $part;
            if (!@ftp_chdir($this->conn, $path)) {
                if (!@ftp_mkdir($this->conn, $path)) {
                    return false;
                }
            }
        }
        return true;
    }

    public function uploadFile($localPath, $objectKey)
    {
        if (!$this->connect()) {
            return false;
        }
        $key = $this->normalizeKey($objectKey);
        $remote = $this->root() . $key;
        $dir = dirname($remote);
        if (!$this->ensureDir($dir)) {
            return $this->setError('FTP 目录创建失败：' . $dir);
        }
        $ok = @ftp_put($this->conn, $remote, $localPath, FTP_BINARY);
        if (!$ok) {
            return $this->setError('FTP 上传失败：' . $remote);
        }
        return true;
    }

    public function deleteObject($objectKey)
    {
        if (!$this->connect()) {
            return false;
        }
        $remote = $this->root() . $this->normalizeKey($objectKey);
        if (!@ftp_delete($this->conn, $remote)) {
            return $this->setError('FTP 删除失败：' . $remote);
        }
        return true;
    }

    public function exists($objectKey)
    {
        if (!$this->connect()) {
            return false;
        }
        $remote = $this->root() . $this->normalizeKey($objectKey);
        return @ftp_size($this->conn, $remote) >= 0;
    }

    public function publicUrl($objectKey)
    {
        $key = $this->encodePath($objectKey);
        $base = trim($this->option('ftp_url'));
        if ($base === '') {
            $base = 'http://' . $this->option('ftp_host');
            $root = trim($this->option('ftp_root'), '/');
            if ($root !== '') {
                $base .= '/' . $root;
            }
        }
        return rtrim($base, '/') . '/' . $key;
    }

    public function testConnection()
    {
        // 与其它驱动一致：实际上传并删除临时文件，可同时验证写权限
        return parent::testConnection();
    }

    public function __destruct()
    {
        if ($this->conn) {
            @ftp_close($this->conn);
        }
    }
}

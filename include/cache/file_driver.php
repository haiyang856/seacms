<?php
/**
 * 文件缓存驱动。
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}
require_once __DIR__ . '/ttl.php';

if (!class_exists('SeaCacheFileDriver')) {
    class SeaCacheFileDriver
    {
        protected function cacheFile($name)
        {
            global $cfg_cachemark;
            $mark = isset($cfg_cachemark) ? (string)$cfg_cachemark : '';
            return sea_ROOT . '/data/cache/' . $mark . $name . '.inc';
        }

        protected function cacheTtl()
        {
            global $cfg_cachetime;
            return sea_cache_tier_ttl('meta', isset($cfg_cachetime) ? $cfg_cachetime : 5);
        }

        public function setCache($p_cacheName, $sql = '', $arr = '')
        {
            global $dsql;
            $cacheFile = $this->cacheFile($p_cacheName);
            $expired = !file_exists($cacheFile) || (time() - $this->cacheTtl() > @filemtime($cacheFile));
            if (!$expired) {
                return true;
            }
            if (!empty($sql)) {
                $cacher = array();
                if (is_object($dsql) && method_exists($dsql, 'SetQuery')) {
                    $dsql->SetQuery($sql);
                    $dsql->Execute('hw');
                    while ($cache = $dsql->GetObject('hw')) {
                        $cacher[] = $cache;
                    }
                }
            } else {
                $cacher = $arr;
            }
            if (!empty($p_cacheName)) {
                $dir = dirname($cacheFile);
                if (!is_dir($dir)) {
                    @mkdir($dir, 0755, true);
                }
                $ok = @file_put_contents($cacheFile, serialize($cacher), LOCK_EX);
                if ($ok === false) {
                    return false;
                }
            }
            return true;
        }

        public function getCache($p_cacheName)
        {
            $cacheFile = $this->cacheFile($p_cacheName);
            if (is_file($cacheFile)) {
                $raw = @file_get_contents($cacheFile);
                if (!is_string($raw) || $raw === '') {
                    return array();
                }
                $cacheData = @unserialize($raw);
                return is_array($cacheData) ? $cacheData : array();
            }
            return array();
        }

        public function chkFileCache($cacheName)
        {
            $cacheFile = $this->cacheFile($cacheName);
            if (!is_file($cacheFile)) {
                return false;
            }
            $mtime = @filemtime($cacheFile);
            if ($mtime === false) {
                return false;
            }
            return (time() - $this->cacheTtl() <= $mtime);
        }

        public function setFileCache($cacheName, $cacheValue)
        {
            if (!$cacheName) {
                return false;
            }
            $cacheFile = $this->cacheFile($cacheName);
            $dir = dirname($cacheFile);
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            return @file_put_contents($cacheFile, $cacheValue, LOCK_EX) !== false;
        }

        public function getFileCache($cacheName)
        {
            $cacheFile = $this->cacheFile($cacheName);
            if (!is_file($cacheFile)) {
                return '';
            }
            $cacheSize = @filesize($cacheFile);
            if ($cacheSize === false || $cacheSize <= 0) {
                return '';
            }
            $raw = @file_get_contents($cacheFile);
            return is_string($raw) ? $raw : '';
        }

        public function deleteCache($cacheName)
        {
            $cacheFile = $this->cacheFile($cacheName);
            if (is_file($cacheFile)) {
                return @unlink($cacheFile);
            }
            return true;
        }
    }
}

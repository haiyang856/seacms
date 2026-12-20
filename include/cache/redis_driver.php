<?php
/**
 * Redis 缓存驱动：复用统一连接，Redis 异常时自动回退文件缓存。
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}
require_once __DIR__ . '/file_driver.php';
require_once dirname(__DIR__) . '/redis.func.php';

if (!class_exists('SeaCacheRedisDriver')) {
    class SeaCacheRedisDriver
    {
        protected $fallback;

        public function __construct()
        {
            $this->fallback = new SeaCacheFileDriver();
        }

        protected function key($name)
        {
            return redis_cache_prefix() . $name;
        }

        protected function ttl()
        {
            global $cfg_cachetime;
            return sea_cache_tier_ttl('meta', isset($cfg_cachetime) ? $cfg_cachetime : 5);
        }

        protected function redisUsable()
        {
            return sea_redis_client() !== null;
        }

        public function setCache($p_cacheName, $sql = '', $arr = '')
        {
            global $dsql;
            if (!$this->redisUsable()) {
                return $this->fallback->setCache($p_cacheName, $sql, $arr);
            }
            $key = $this->key($p_cacheName);
            $ttl = sea_redis_ttl($key);
            if ($ttl > 0) {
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
                $ok = sea_redis_set($key, serialize($cacher), $this->ttl());
                if ($ok === false) {
                    return $this->fallback->setCache($p_cacheName, $sql, $arr);
                }
                return $ok;
            }
            return true;
        }

        public function getCache($p_cacheName)
        {
            if (!$this->redisUsable()) {
                return $this->fallback->getCache($p_cacheName);
            }
            $raw = sea_redis_get($this->key($p_cacheName));
            if ($raw === false || !is_string($raw) || $raw === '') {
                if (sea_redis_client() === null) {
                    return $this->fallback->getCache($p_cacheName);
                }
                return array();
            }
            $cacheData = @unserialize($raw);
            return is_array($cacheData) ? $cacheData : array();
        }

        public function chkFileCache($cacheName)
        {
            if (!$this->redisUsable()) {
                return $this->fallback->chkFileCache($cacheName);
            }
            $ttl = sea_redis_ttl($this->key($cacheName));
            if ($ttl === -2 && sea_redis_client() === null) {
                return $this->fallback->chkFileCache($cacheName);
            }
            return $ttl > 0;
        }

        public function setFileCache($cacheName, $cacheValue)
        {
            if (!$this->redisUsable()) {
                return $this->fallback->setFileCache($cacheName, $cacheValue);
            }
            $ok = sea_redis_set($this->key($cacheName), $cacheValue, $this->ttl());
            if ($ok === false) {
                return $this->fallback->setFileCache($cacheName, $cacheValue);
            }
            return $ok;
        }

        public function getFileCache($cacheName)
        {
            if (!$this->redisUsable()) {
                return $this->fallback->getFileCache($cacheName);
            }
            $raw = sea_redis_get($this->key($cacheName));
            if ($raw === false || !is_string($raw)) {
                if (sea_redis_client() === null) {
                    return $this->fallback->getFileCache($cacheName);
                }
                return '';
            }
            return $raw;
        }

        public function deleteCache($cacheName)
        {
            $ok = true;
            if ($this->redisUsable()) {
                $ok = sea_redis_delete($this->key($cacheName));
            }
            $this->fallback->deleteCache($cacheName);
            return $ok;
        }
    }
}

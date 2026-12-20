<?php
/**
 * 缓存分层 TTL 计算（纯函数，不依赖 Redis 扩展）。
 * 后台 cfg_cachetime 为唯一基准（分钟），按缓存类型分层并封顶。
 */
if (!function_exists('sea_cache_tier_ttl')) {
    function sea_cache_tier_ttl($tier, $cfgCachetime = null)
    {
        $minutes = intval($cfgCachetime);
        if ($minutes < 1 || $minutes > 1440) {
            $minutes = 5;
        }
        $base = $minutes * 60;
        switch ((string)$tier) {
            case 'meta':
                return min($base * 4, 3600);
            case 'count':
                return min($base * 2, 1800);
            case 'search':
                return max(30, min($base, 60));
            case 'page':
            default:
                return $base;
        }
    }
}

<?php
/**
 * 前台 AI 推荐 / 独立 AI 搜索配置读取
 *
 * 只读取 data/admin/ai.php，不连接数据库。
 */
if(!function_exists('ai_rec_config'))
{
    function ai_rec_config()
    {
        $file = dirname(__DIR__).'/data/admin/ai.php';
        if(!file_exists($file)) $file = dirname(__DIR__).'/data/admin/deepseek.php';

        $ai_open          = 'off';
        $ai_recommend     = 'off';
        $ai_search_page   = 'off';
        $ai_api_key       = '';
        $deepseek_open    = '';

        if(file_exists($file)) include $file;

        if($ai_open !== 'on' && $deepseek_open === 'on') $ai_open = 'on';

        return array(
            'open'           => $ai_open,
            'recommend'      => $ai_recommend,
            'api_key'        => $ai_api_key,
            'search_page'    => $ai_search_page,
            // 右下角 AI 浮标
            'enabled'        => ($ai_open === 'on' && $ai_recommend === 'on' && $ai_api_key !== ''),
            // 独立 AI 搜索页：只看 AI 总开关 + AI 独立搜索开关
            'search_enabled' => ($ai_open === 'on' && $ai_search_page === 'on'),
        );
    }
}

<?php
/**
 * AI 大模型通用模块（OpenAI 兼容协议）
 *
 * 配置文件位置: /data/admin/ai.php（兼容旧 deepseek.php）
 * 支持任意 OpenAI 兼容接口：DeepSeek / OpenAI / Gemini / Claude / 通义千问 / Kimi / 智谱 / 火山方舟 / 混元 / 千帆 / 星火 / MiniMax / xAI / OpenRouter / Ollama 等
 *
 * 配置变量名：
 *   $ai_open            = 'on' | 'off'
 *   $ai_providers       = array(...)  多接口配置，每项含 enabled/provider/name/url/key/model
 *   $ai_provider        = 'custom' 或 admin_ai.php 中 $ai_provider_presets 的任意键名（兼容旧配置）
 *   $ai_api_url         = 'https://api.deepseek.com/v1'
 *   $ai_api_key         = 'sk-xxxx'
 *   $ai_model           = 'deepseek-v4-flash'
 *   $ai_temperature     = '0.7'
 *   $ai_search_correct  = 'on' | 'off'
 *
 * 兼容旧变量名（自动 fallback）：$deepseek_open / $deepseek_api_url / ... 仍可用
 */

if(!defined('sea_INC'))
{
    if(defined('sea_ADMIN'))
    {
        define('sea_INC', dirname(__FILE__));
    }
    else
    {
        exit("Request Error!");
    }
}
require_once(dirname(__FILE__) . '/state_store.php');

/**
 * AI 消耗统计：场景名称映射（后台看板展示用）
 *
 * @return array
 */
function sea_ai_stat_scene_labels()
{
    return array(
        'video'          => '影片资料',
        'episode'        => '分集剧情',
        'role'           => '角色表',
        'role_intro'     => '角色简介',
        'credits'        => '演职人员资料',
        'censor'         => '内容合规审查',
        'recommend'      => '影片推荐',
        'suggest'        => '推荐片名建议',
        'hot'            => '热门影片',
        'search_correct' => '搜索纠错',
        'help'           => '后台 AI 助手',
        'reslib'         => '资源库分类映射',
        'dedup'          => '智能去重',
    );
}

/**
 * AI 消耗统计表建表语句（表缺失时自动创建，失败静默忽略）
 *
 * @param string $table 已转义的表名（含反引号）
 * @return string
 */
function sea_ai_stat_table_sql($table)
{
    return "CREATE TABLE IF NOT EXISTS {$table} ("
        ."`stat_date` date NOT NULL,"
        ."`scene` varchar(30) NOT NULL DEFAULT '',"
        ."`model` varchar(64) NOT NULL DEFAULT '',"
        ."`calls` int unsigned NOT NULL DEFAULT 0,"
        ."`success` int unsigned NOT NULL DEFAULT 0,"
        ."`fail` int unsigned NOT NULL DEFAULT 0,"
        ."`prompt_tokens` bigint unsigned NOT NULL DEFAULT 0,"
        ."`completion_tokens` bigint unsigned NOT NULL DEFAULT 0,"
        ."`total_tokens` bigint unsigned NOT NULL DEFAULT 0,"
        ."`cache_tokens` bigint unsigned NOT NULL DEFAULT 0,"
        ."`duration_ms` bigint unsigned NOT NULL DEFAULT 0,"
        ."`updated_at` int unsigned NOT NULL DEFAULT 0,"
        ."PRIMARY KEY (`stat_date`,`scene`,`model`),"
        ."KEY `idx_model` (`model`)"
        .") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
}

/**
 * 记录一次 AI 接口调用消耗（按天 + 场景 + 模型聚合）
 *
 * @param string $scene      场景标识
 * @param string $model      模型名称
 * @param bool   $ok         是否成功
 * @param array  $usage      API 返回的 usage（prompt_tokens / completion_tokens / total_tokens 等）
 * @param int    $durationMs 耗时（毫秒）
 * @return void
 */
function sea_ai_stat_record($scene, $model, $ok, $usage = array(), $durationMs = 0)
{
    if(!function_exists('sea_state_db_run') || !function_exists('sea_state_table')) return;

    $scene = preg_replace('/[^a-z0-9_]/', '', strtolower((string)$scene));
    if($scene === '') $scene = 'other';

    $model = trim((string)$model);
    if(function_exists('mb_substr')) $model = mb_substr($model, 0, 64, 'UTF-8');
    else $model = substr($model, 0, 64);

    $usage = is_array($usage) ? $usage : array();
    $prompt     = isset($usage['prompt_tokens']) ? max(0, intval($usage['prompt_tokens'])) : 0;
    $completion = isset($usage['completion_tokens']) ? max(0, intval($usage['completion_tokens'])) : 0;
    $total      = isset($usage['total_tokens']) ? max(0, intval($usage['total_tokens'])) : ($prompt + $completion);
    $cache      = 0;
    if(isset($usage['prompt_cache_hit_tokens'])) $cache = max(0, intval($usage['prompt_cache_hit_tokens']));
    elseif(isset($usage['prompt_tokens_details']['cached_tokens'])) $cache = max(0, intval($usage['prompt_tokens_details']['cached_tokens']));

    $table = sea_state_table('ai_stat');
    $sql = "INSERT INTO {$table}"
        ." (`stat_date`,`scene`,`model`,`calls`,`success`,`fail`,`prompt_tokens`,`completion_tokens`,`total_tokens`,`cache_tokens`,`duration_ms`,`updated_at`)"
        ." VALUES (?,?,?,1,?,?,?,?,?,?,?,?)"
        ." ON DUPLICATE KEY UPDATE"
        ." `calls`=`calls`+1,"
        ." `success`=`success`+VALUES(`success`),"
        ." `fail`=`fail`+VALUES(`fail`),"
        ." `prompt_tokens`=`prompt_tokens`+VALUES(`prompt_tokens`),"
        ." `completion_tokens`=`completion_tokens`+VALUES(`completion_tokens`),"
        ." `total_tokens`=`total_tokens`+VALUES(`total_tokens`),"
        ." `cache_tokens`=`cache_tokens`+VALUES(`cache_tokens`),"
        ." `duration_ms`=`duration_ms`+VALUES(`duration_ms`),"
        ." `updated_at`=VALUES(`updated_at`)";
    $params = array(
        date('Y-m-d'), $scene, $model,
        $ok ? 1 : 0, $ok ? 0 : 1,
        $prompt, $completion, $total, $cache,
        max(0, intval($durationMs)), time()
    );
    $res = sea_state_db_run($sql, 'sssiiiiiiii', $params);
    if($res === null)
    {
        // 表不存在时自动创建后重试一次（如未执行数据库升级）
        $db = sea_state_db();
        if($db) @mysqli_query($db, sea_ai_stat_table_sql($table));
        sea_state_db_run($sql, 'sssiiiiiiii', $params);
    }
}

/**
 * 加载 AI 配置（自动新旧变量名兼容 + 文件兜底）
 *
 * @return array
 */
function deepseek_load_config($reload = false)
{
    static $cfg = null;
    if($reload) $cfg = null;
    if($cfg !== null) return $cfg;

    // ===== 默认值 =====
    $cfg = array(
        'open'            => 'off',
        'admin_assistant' => 'on',
        'provider'        => 'custom',
        'providers'       => array(),
        'api_url'         => 'https://api.deepseek.com/v1',
        'api_key'         => '',
        'model'           => 'deepseek-chat',
        'temperature'     => '0.7',
        'ai_search_correct' => 'off',
        'ai_recommend'    => 'off',
        'ai_search_page'  => 'off',
        'ai_dedup_batch_size' => 10,
        'ai_dedup_max_pairs' => 300,
        'ai_dedup_daily_limit' => 100,
        'ai_dedup_min_confidence' => 0.75,
        'ai_dedup_auto_apply' => 'off',
        'tmdb_key'        => '',
        'input_censor'    => 'off',
        'censor_secret'   => '',
        'limit_daily'     => 0,
        'limit_minute'    => 0,
        'usage_date'      => '',
        'usage_day'       => 0,
        'usage_minute_key'=> '',
        'usage_minute'    => 0,
    );

    // ===== 旧 → 新 变量名映射表 =====
    $legacyMap = array(
        'deepseek_open'        => 'open',
        'deepseek_api_url'     => 'api_url',
        'deepseek_api_key'     => 'api_key',
        'deepseek_model'       => 'model',
        'deepseek_temperature' => 'temperature',
    );

    // 1) 先尝试新变量名（config.php 已 extract）
    global $ai_open, $ai_admin_assistant, $ai_provider, $ai_api_url, $ai_api_key, $ai_model, $ai_temperature, $ai_search_correct, $ai_recommend, $ai_search_page, $ai_tmdb_key, $ai_input_censor, $ai_censor_secret;
    global $ai_limit_daily, $ai_limit_minute, $ai_usage_date, $ai_usage_day, $ai_usage_minute_key, $ai_usage_minute;
    global $ai_providers, $ai_dedup_batch_size, $ai_dedup_max_pairs, $ai_dedup_daily_limit, $ai_dedup_min_confidence, $ai_dedup_auto_apply;
    if(isset($ai_open))            $cfg['open']            = $ai_open;
    if(isset($ai_admin_assistant)) $cfg['admin_assistant'] = $ai_admin_assistant;
    if(isset($ai_provider))        $cfg['provider']        = $ai_provider;
    if(isset($ai_providers) && is_array($ai_providers)) $cfg['providers'] = $ai_providers;
    if(isset($ai_api_url))         $cfg['api_url']         = $ai_api_url;
    if(isset($ai_api_key))         $cfg['api_key']         = $ai_api_key;
    if(isset($ai_model))           $cfg['model']           = $ai_model;
    if(isset($ai_temperature))     $cfg['temperature']     = $ai_temperature;
    if(isset($ai_search_correct))  $cfg['ai_search_correct'] = $ai_search_correct;
    if(isset($ai_recommend))       $cfg['ai_recommend']    = $ai_recommend;
    if(isset($ai_search_page))     $cfg['ai_search_page']   = $ai_search_page;
    if(isset($ai_dedup_batch_size))$cfg['ai_dedup_batch_size'] = intval($ai_dedup_batch_size);
    if(isset($ai_dedup_max_pairs)) $cfg['ai_dedup_max_pairs'] = intval($ai_dedup_max_pairs);
    if(isset($ai_dedup_daily_limit))$cfg['ai_dedup_daily_limit'] = intval($ai_dedup_daily_limit);
    if(isset($ai_dedup_min_confidence))$cfg['ai_dedup_min_confidence'] = floatval($ai_dedup_min_confidence);
    if(isset($ai_dedup_auto_apply))$cfg['ai_dedup_auto_apply'] = $ai_dedup_auto_apply;
    if(isset($ai_tmdb_key))        $cfg['tmdb_key']        = $ai_tmdb_key;
    if(isset($ai_input_censor))    $cfg['input_censor']    = $ai_input_censor;
    if(isset($ai_censor_secret))   $cfg['censor_secret']   = $ai_censor_secret;
    if(isset($ai_limit_daily))     $cfg['limit_daily']     = intval($ai_limit_daily);
    if(isset($ai_limit_minute))    $cfg['limit_minute']    = intval($ai_limit_minute);
    if(isset($ai_usage_date))      $cfg['usage_date']      = $ai_usage_date;
    if(isset($ai_usage_day))       $cfg['usage_day']       = intval($ai_usage_day);
    if(isset($ai_usage_minute_key))$cfg['usage_minute_key']= $ai_usage_minute_key;
    if(isset($ai_usage_minute))    $cfg['usage_minute']    = intval($ai_usage_minute);

    // 2) 旧变量名 fallback（兼容老 deepseek.php 配置文件）
    global $deepseek_open, $deepseek_api_url, $deepseek_api_key, $deepseek_model, $deepseek_temperature;
    foreach($legacyMap as $legacy => $modern)
    {
        if(empty($cfg[$modern]) && isset($$legacy))
        {
            $cfg[$modern] = $$legacy;
        }
    }

    // 3) api_url 兜底：如果老配置里 api_key 有值但 api_url 空，说明是 DeepSeek 老配置
    if(empty($cfg['api_url']) && !empty($cfg['api_key']))
    {
        $cfg['api_url'] = 'https://api.deepseek.com/v1';
    }

    // 4) 文件兜底（新配置文件路径 /data/admin/ai.php，兼容旧 deepseek.php）
    $cfgFile = dirname(__FILE__).'/../data/admin/ai.php';
    if(!file_exists($cfgFile))
    {
        $cfgFile = dirname(__FILE__).'/../data/admin/deepseek.php';
    }
    if(file_exists($cfgFile))
    {
        include $cfgFile;
        // 多接口配置
        if(isset($ai_providers) && is_array($ai_providers)) $cfg['providers'] = $ai_providers;
        // 新变量名
        if(isset($ai_open))            $cfg['open']            = $ai_open;
        if(isset($ai_admin_assistant)) $cfg['admin_assistant'] = $ai_admin_assistant;
        if(isset($ai_provider))        $cfg['provider']        = $ai_provider;
        if(isset($ai_api_url))         $cfg['api_url']         = $ai_api_url;
        if(isset($ai_api_key))         $cfg['api_key']         = $ai_api_key;
        if(isset($ai_model))           $cfg['model']           = $ai_model;
        if(isset($ai_temperature))     $cfg['temperature']     = $ai_temperature;
        if(isset($ai_search_correct))  $cfg['ai_search_correct'] = $ai_search_correct;
        if(isset($ai_recommend))       $cfg['ai_recommend']    = $ai_recommend;
        if(isset($ai_search_page))     $cfg['ai_search_page']   = $ai_search_page;
        if(isset($ai_dedup_batch_size))$cfg['ai_dedup_batch_size'] = intval($ai_dedup_batch_size);
        if(isset($ai_dedup_max_pairs)) $cfg['ai_dedup_max_pairs'] = intval($ai_dedup_max_pairs);
        if(isset($ai_dedup_daily_limit))$cfg['ai_dedup_daily_limit'] = intval($ai_dedup_daily_limit);
        if(isset($ai_dedup_min_confidence))$cfg['ai_dedup_min_confidence'] = floatval($ai_dedup_min_confidence);
        if(isset($ai_dedup_auto_apply))$cfg['ai_dedup_auto_apply'] = $ai_dedup_auto_apply;
        if(isset($ai_tmdb_key))        $cfg['tmdb_key']        = $ai_tmdb_key;
        if(isset($ai_input_censor))    $cfg['input_censor']    = $ai_input_censor;
        if(isset($ai_censor_secret))   $cfg['censor_secret']   = $ai_censor_secret;
        if(isset($ai_limit_daily))     $cfg['limit_daily']     = intval($ai_limit_daily);
        if(isset($ai_limit_minute))    $cfg['limit_minute']    = intval($ai_limit_minute);
        if(isset($ai_usage_date))      $cfg['usage_date']      = $ai_usage_date;
        if(isset($ai_usage_day))       $cfg['usage_day']       = intval($ai_usage_day);
        if(isset($ai_usage_minute_key))$cfg['usage_minute_key']= $ai_usage_minute_key;
        if(isset($ai_usage_minute))    $cfg['usage_minute']    = intval($ai_usage_minute);
        // 旧变量名兜底
        foreach($legacyMap as $legacy => $modern)
        {
            if(($cfg[$modern] === 'off' || $cfg[$modern] === '' || $cfg[$modern] === null) && isset($$legacy))
            {
                $cfg[$modern] = $$legacy;
            }
        }
    }

    return $cfg;
}

/**
 * AI 配置文件路径
 */
function deepseek_ai_config_path()
{
    return dirname(__FILE__).'/../data/admin/ai.php';
}

/**
 * 取当前可用的接口列表（已启用且 URL / Key / 模型齐全）
 *
 * 新配置优先使用 $ai_providers 多接口数组；若为空的旧配置，
 * 则回落到 $ai_api_url / $ai_api_key / $ai_model 单接口。
 *
 * @return array
 */
function deepseek_ai_active_providers($cfg)
{
    $list = array();
    if(!empty($cfg['providers']) && is_array($cfg['providers']))
    {
        foreach($cfg['providers'] as $p)
        {
            if(!is_array($p)) continue;
            if(isset($p['enabled']) && $p['enabled'] !== 'on') continue;

            $url   = isset($p['url'])   ? trim($p['url'])   : '';
            $key   = isset($p['key'])   ? trim($p['key'])   : '';
            $model = isset($p['model']) ? trim($p['model']) : '';
            if($url === '' || $key === '' || $model === '') continue;

            $name = isset($p['name']) ? trim($p['name']) : '';
            if($name === '') $name = isset($p['provider']) ? (string)$p['provider'] : '接口';
            $list[] = array(
                'name'     => $name,
                'provider' => isset($p['provider']) ? (string)$p['provider'] : 'custom',
                'url'      => $url,
                'key'      => $key,
                'model'    => $model,
                'temperature' => isset($p['temperature']) ? trim((string)$p['temperature']) : '',
            );
        }
        // 多接口配置已存在：全部关闭时返回空，不回落旧单接口
        return $list;
    }

    if(!empty($cfg['api_key']) && !empty($cfg['api_url']) && !empty($cfg['model']))
    {
        $list[] = array(
            'name'     => '默认接口',
            'provider' => $cfg['provider'],
            'url'      => $cfg['api_url'],
            'key'      => $cfg['api_key'],
            'model'    => $cfg['model'],
        );
    }
    return $list;
}

/**
 * 轮换游标：返回本次使用的接口下标，并把游标推进到下一个
 */
function deepseek_ai_rotate_next($count)
{
    return sea_state_ai_rotate_next($count);
}

/**
 * 配置文件读写锁（用于用量计数的原子更新）
 */
function deepseek_ai_lock()
{
    $lockFile = deepseek_ai_config_path().'.lock';
    $fp = @fopen($lockFile, 'c');
    if(!$fp) return false;
    if(!flock($fp, LOCK_EX))
    {
        fclose($fp);
        return false;
    }
    return $fp;
}

/**
 * 读取配置文件中的变量（不依赖 deepseek_load_config 的静态缓存）
 */
function deepseek_ai_read_vars($path)
{
    if(!is_file($path)) return array();

    $__ai_vars = array();
    $__ai_file = $path;
    ob_start();
    include $__ai_file;
    ob_end_clean();

    $keys = array(
        'ai_open', 'ai_admin_assistant', 'ai_provider', 'ai_providers', 'ai_api_url', 'ai_api_key', 'ai_model', 'ai_temperature',
        'ai_search_correct', 'ai_recommend', 'ai_search_page', 'ai_tmdb_key', 'ai_input_censor', 'ai_censor_secret',
        'ai_dedup_batch_size', 'ai_dedup_max_pairs', 'ai_dedup_daily_limit', 'ai_dedup_min_confidence', 'ai_dedup_auto_apply',
        'ai_limit_daily', 'ai_limit_minute',
        'ai_usage_date', 'ai_usage_day', 'ai_usage_minute_key', 'ai_usage_minute',
    );
    foreach($keys as $k)
    {
        if(isset($$k)) $__ai_vars[$k] = $$k;
    }
    return $__ai_vars;
}

/**
 * 原子写入配置文件
 */
function deepseek_ai_write_vars($path, $vars)
{
    $order = array(
        'ai_open', 'ai_admin_assistant', 'ai_provider', 'ai_providers', 'ai_api_url', 'ai_api_key', 'ai_model', 'ai_temperature',
        'ai_search_correct', 'ai_recommend', 'ai_search_page', 'ai_tmdb_key', 'ai_input_censor', 'ai_censor_secret',
        'ai_dedup_batch_size', 'ai_dedup_max_pairs', 'ai_dedup_daily_limit', 'ai_dedup_min_confidence', 'ai_dedup_auto_apply',
        'ai_limit_daily', 'ai_limit_minute',
        'ai_usage_date', 'ai_usage_day', 'ai_usage_minute_key', 'ai_usage_minute',
    );
    $intKeys = array('ai_dedup_batch_size', 'ai_dedup_max_pairs', 'ai_dedup_daily_limit', 'ai_limit_daily', 'ai_limit_minute', 'ai_usage_day', 'ai_usage_minute');

    $defaults = array(
        'ai_open' => 'off', 'ai_admin_assistant' => 'on',
        'ai_dedup_batch_size' => 10, 'ai_dedup_max_pairs' => 300,
        'ai_dedup_daily_limit' => 100, 'ai_dedup_min_confidence' => '0.75', 'ai_dedup_auto_apply' => 'off',
    );
    $str = '<?php  ';
    foreach($order as $k)
    {
        $v = isset($vars[$k]) ? $vars[$k] : (isset($defaults[$k]) ? $defaults[$k] : (in_array($k, $intKeys, true) ? 0 : ''));
        if(in_array($k, $intKeys, true))
        {
            $str .= '$'.$k.' = '.max(0, intval($v)).'; ';
        }
        elseif(is_array($v))
        {
            $str .= '$'.$k.' = '.var_export($v, true).'; ';
        }
        else
        {
            $str .= '$'.$k.' = "'.addslashes((string)$v).'"; ';
        }
    }
    $str .= " ?>";

    $tmp = $path.'.tmp.'.getmypid();
    if(@file_put_contents($tmp, $str, LOCK_EX) === false) return false;
    if(!@rename($tmp, $path))
    {
        @unlink($tmp);
        return false;
    }
    // 立即清除 OPcache 与文件状态缓存，避免保存后跳转仍读到旧配置
    clearstatcache(true, $path);
    if(function_exists('opcache_invalidate')) @opcache_invalidate($path, true);
    return true;
}

/**
 * 前台 AI 调用限额检查
 *
 * 返回 true 表示放行并计 1 次；false 表示已超限。
 * 管理后台定义 AI_LIMIT_BYPASS 常量后不限额、不计数。
 * 每日/每分钟限额为 0 时表示不限额。
 */
function deepseek_limit_allow()
{
    if(defined('AI_LIMIT_BYPASS') && AI_LIMIT_BYPASS) return true;

    $vars = deepseek_ai_read_vars(deepseek_ai_config_path());
    $dailyLimit  = isset($vars['ai_limit_daily'])  ? max(0, intval($vars['ai_limit_daily']))  : 0;
    $minuteLimit = isset($vars['ai_limit_minute']) ? max(0, intval($vars['ai_limit_minute'])) : 0;

    return sea_state_ai_quota_consume($dailyLimit, $minuteLimit);
}

/**
 * 从 AI 回复文本中提取第一个完整的 JSON 对象或数组
 *
 * 为什么需要这个？
 *   OpenAI 协议的 response_format=json_object 只有部分模型支持（GPT / DeepSeek / Moonshot 支持，
 *   通义千问 qwen-turbo/qwen-plus 不支持）。所以我们去掉了这个硬约束，
 *   改成在 prompt 里要求 "输出严格 JSON"，然后 PHP 端用正则兜底提取。
 *
 * @param string $content AI 原始回复
 * @return string|null 第一个完整 JSON 块，失败返回 null
 */
function deepseek_extract_json($content)
{
    $content = trim($content);
    if($content === '') return null;

    // 1) 直接 json_decode 尝试（AI 真吐了纯 JSON 的情况）
    $d = json_decode($content, true);
    if(is_array($d)) return $content;

    // 2) 剥离 ```json ... ``` 代码块标记
    $stripped = preg_replace('/^\s*```(?:json|JSON)?\s*/', '', $content);
    $stripped = preg_replace('/\s*```\s*$/', '', $stripped);
    $d2 = json_decode(trim($stripped), true);
    if(is_array($d2)) return trim($stripped);

    // 3) 平衡括号算法，找第一个完整 {} 或 [] 块
    $len = strlen($content);
    $start = -1;
    $depth = 0;
    $inStr = false;
    $escape = false;
    $char = '';

    for($i = 0; $i < $len; $i++)
    {
        $char = $content[$i];
        if($escape) { $escape = false; continue; }
        if($char === '\\' && $inStr) { $escape = true; continue; }
        if($char === '"') { $inStr = !$inStr; continue; }
        if($inStr) continue;

        if(($char === '{' || $char === '[') && $start === -1)
        {
            $start = $i;
            $depth = 1;
        }
        elseif($start !== -1 && ($char === '{' || $char === '['))
        {
            $depth++;
        }
        elseif($start !== -1 && ($char === '}' || $char === ']'))
        {
            $depth--;
            if($depth === 0)
            {
                $chunk = substr($content, $start, $i - $start + 1);
                $d3 = json_decode($chunk, true);
                if(is_array($d3)) return $chunk;
                $start = -1;
            }
        }
    }

    // 4) 兜底：用最简正则匹配（嵌套可能不准，但简单场景够用）
    if(preg_match('/\{[^{}]*\}/', $content, $m))
    {
        $d4 = json_decode($m[0], true);
        if(is_array($d4)) return $m[0];
    }

    return null;
}

/**
 * 调用 AI Chat Completions（OpenAI 兼容协议）
 *
 * @param array  $messages       对话历史 [['role'=>'system'|'user','content'=>'...'], ...]
 * @param float  $temperature    默认 0.7
 * @param bool   $expectJson     是否期望返回 JSON（影响 prompt 提示与上限兜底）
 * @param int    $timeoutSeconds 超时秒数（默认 60；搜索纠正场景建议 5）
 * @return array ['ok'=>true,'content'=>'...'] 或 ['ok'=>false,'error'=>'...']
 */
/**
 * 域名解析兜底
 *
 * 部分环境下 PHP-FPM 的 getaddrinfo 受限，cURL 会报
 * "Could not resolve host"。且 dns_get_record 在该环境下需要约 30 秒，
 * 因此改用按 IP 直连的 DoH(JSON) 接口解析，并做 10 分钟短时缓存，
 * 结果再配合 CURLOPT_RESOLVE 绕过受限的系统解析。
 */
function deepseek_dns_resolve($host)
{
    $host = trim((string)$host);
    if($host === '') return array();

    $cacheDir  = dirname(__FILE__).'/../data/cache';
    $cacheFile = $cacheDir.'/ai_dns_'.md5($host).'.json';

    // 1) 短时缓存（10 分钟）
    if(is_file($cacheFile) && (time() - intval(@filemtime($cacheFile))) < 600)
    {
        $cached = json_decode((string)@file_get_contents($cacheFile), true);
        if(is_array($cached) && !empty($cached))
        {
            $valid = array();
            foreach($cached as $one)
            {
                if(filter_var($one, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) $valid[] = $one;
            }
            if(!empty($valid)) return array_values(array_unique($valid));
        }
    }

    $ips = array();

    // 2) 系统解析（CLI 下通常可用；FPM 受限时会立即失败）
    $ip = @gethostbyname($host);
    if($ip !== $host && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4))
    {
        $ips[] = $ip;
    }

    // 3) DoH(JSON) 兜底：按 IP 直连，不依赖系统解析
    if(empty($ips) && function_exists('curl_init'))
    {
        $endpoints = array(
            array('url' => 'https://223.5.5.5/resolve?name='.rawurlencode($host).'&type=A', 'accept' => ''),
            array('url' => 'https://1.1.1.1/dns-query?name='.rawurlencode($host).'&type=A', 'accept' => 'application/dns-json'),
        );
        foreach($endpoints as $ep)
        {
            $ch = curl_init($ep['url']);
            $opts = array(
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT        => 5,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            );
            if($ep['accept'] !== '') $opts[CURLOPT_HTTPHEADER] = array('Accept: '.$ep['accept']);
            curl_setopt_array($ch, $opts);
            $body = curl_exec($ch);
            if($body === false) continue;

            $data = json_decode($body, true);
            if(!is_array($data) || empty($data['Answer']) || !is_array($data['Answer'])) continue;
            foreach($data['Answer'] as $ans)
            {
                $type = isset($ans['type']) ? intval($ans['type']) : 0;
                $val  = isset($ans['data']) ? $ans['data'] : '';
                if($type === 1 && filter_var($val, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4))
                {
                    $ips[] = $val;
                }
            }
            if(!empty($ips)) break;
        }
    }

    $ips = array_values(array_unique($ips));

    // 4) 写缓存
    if(!empty($ips))
    {
        if(!is_dir($cacheDir)) @mkdir($cacheDir, 0755, true);
        @file_put_contents($cacheFile, json_encode($ips), LOCK_EX);
    }

    return $ips;
}

/**
 * 若系统解析不可用（如 PHP-FPM 下 getaddrinfo 受限），返回 CURLOPT_RESOLVE 列表
 */
function deepseek_curl_resolve_option($host, $port)
{
    $resolve = array();
    if(empty($host)) return $resolve;

    $ip = @gethostbyname($host);
    if($ip !== $host && filter_var($ip, FILTER_VALIDATE_IP))
    {
        return $resolve; // 系统解析正常，无需干预
    }

    $ips = deepseek_dns_resolve($host);
    foreach($ips as $one)
    {
        $resolve[] = $host.':'.intval($port).':'.$one;
    }
    return $resolve;
}

function deepseek_chat($messages, $temperature = 0.7, $expectJson = false, $timeoutSeconds = 60, $maxTokensOverride = 0, $scene = '')
{
    $cfg = deepseek_load_config();

    if($cfg['open'] !== 'on')
    {
        return array('ok'=>false, 'error'=>'AI 功能未开启', 'retryable'=>false);
    }

    // 多接口：取所有已启用且配置完整的接口，按游标轮换
    $providers = deepseek_ai_active_providers($cfg);
    if(empty($providers))
    {
        $error = empty($cfg['api_key']) ? 'AI API Key 未配置' : 'AI 接口未配置或全部关闭';
        return array('ok'=>false, 'error'=>$error, 'retryable'=>false);
    }

    // 前台 AI 调用限额（管理后台定义 AI_LIMIT_BYPASS 后不限额、不计数）
    if(!deepseek_limit_allow())
    {
        return array('ok'=>false, 'error'=>'AI 服务暂不可用', 'limited'=>true, 'retryable'=>false);
    }

    // 兜底上限：仅未单独指定上限的调用使用；JSON 场景放宽，避免截断
    $maxTokens = $expectJson ? 3000 : 1500;
    if(intval($maxTokensOverride) > 0) $maxTokens = intval($maxTokensOverride);

    // 结构化输出用低温，降低 JSON 变形的概率
    $temperature = floatval($temperature);
    if($expectJson) $temperature = min(0.3, $temperature);

    $count = count($providers);
    $start = deepseek_ai_rotate_next($count);
    // 单接口保留 3 次重试；多接口时每个接口 1 次，失败立即换下一个
    $maxAttempts = ($count > 1) ? 1 : 3;

    $lastError = '未知错误';
    for($i = 0; $i < $count; $i++)
    {
        $one = $providers[($start + $i) % $count];

        // 接口级参数：单独设置时优先生效，留空/0 则沿用全局与场景默认
        $oneTemp = isset($one['temperature']) ? trim((string)$one['temperature']) : '';
        $effTemp = $temperature;
        if($oneTemp !== '' && is_numeric($oneTemp))
        {
            $effTemp = max(0, min(2, floatval($oneTemp)));
        }

        $result = deepseek_chat_provider($one, $messages, $effTemp, $maxTokens, (bool)$expectJson, $timeoutSeconds, $maxAttempts, $scene);
        if(!empty($result['ok'])) return $result;
        $lastError = $result['error'];
    }

    return array('ok'=>false, 'error'=>$lastError, 'retryable'=>true);
}

/**
 * 使用指定接口发起一次对话请求（含失败重试与 JSON 参数回退）
 *
 * @param array $one 接口配置：url / key / model / name
 * @return array ['ok'=>true,'content'=>string] 或 ['ok'=>false,'error'=>string]
 */
function deepseek_chat_provider($one, $messages, $temperature, $maxTokens, $jsonFormat, $timeoutSeconds, $maxAttempts, $scene = '')
{
    $startedAt = microtime(true);
    // 拼接口地址：兼容用户是否漏了 /chat/completions
    $apiUrl = rtrim($one['url'], '/');
    if(stripos($apiUrl, '/chat/completions') === false)
    {
        $apiUrl .= '/chat/completions';
    }

    $jsonFormatFallback = false;
    $lastError = '未知错误';
    $maxAttempts = max(1, intval($maxAttempts));

    for($attempt = 1; $attempt <= $maxAttempts; $attempt++)
    {
        $payload = array(
            'model'       => $one['model'],
            'messages'    => $messages,
            'temperature' => $temperature,
            'max_tokens'  => $maxTokens,
            'stream'      => false,
        );
        if($jsonFormat) $payload['response_format'] = array('type'=>'json_object');

        $res = deepseek_chat_post($apiUrl, $payload, $one['key'], $timeoutSeconds);

        $raw       = $res['raw'];
        $httpCode  = $res['http'];
        $curlErrno = $res['errno'];
        $retryable = false;

        if($raw === false)
        {
            // 6=DNS 7=连接失败 28=超时 35=SSL握手 52=空响应 55/56=发送/接收失败
            $retryable = in_array($curlErrno, array(6,7,28,35,52,55,56), true);
            $lastError = 'CURL 错误: '.$res['error'];
        }
        elseif($httpCode === 200)
        {
            $resp = json_decode($raw, true);
            if(!is_array($resp))
            {
                $retryable = true;
                $lastError = 'API 响应 JSON 解析失败: '.mb_substr($raw, 0, 200, 'UTF-8');
            }
            elseif(isset($resp['error']))
            {
                $lastError = 'API 错误: '.json_encode($resp['error'], JSON_UNESCAPED_UNICODE);
            }
            else
            {
                $content = '';
                if(!empty($resp['choices'][0]['message']['content']))
                {
                    $content = $resp['choices'][0]['message']['content'];
                }
                if(trim($content) === '')
                {
                    $retryable = true;
                    $lastError = 'AI 返回空内容';
                }
                else
                {
                    $usage = isset($resp['usage']) && is_array($resp['usage']) ? $resp['usage'] : array();
                    sea_ai_stat_record($scene, isset($one['model']) ? $one['model'] : '', true, $usage, round((microtime(true) - $startedAt) * 1000));
                    return array('ok'=>true, 'content'=>$content);
                }
            }
        }
        else
        {
            $lastError = "HTTP {$httpCode}: ".mb_substr((string)$raw, 0, 300, 'UTF-8');
            $retryable = ($httpCode === 408 || $httpCode === 429 || $httpCode >= 500);

            // 供应商不支持 response_format：去掉参数重试一次（不消耗重试次数）
            if($httpCode === 400 && $jsonFormat && !$jsonFormatFallback)
            {
                $jsonFormat = false;
                $jsonFormatFallback = true;
                $attempt--;
                continue;
            }
        }

        if(!$retryable || $attempt >= $maxAttempts) break;

        // 指数退避 + 抖动；429 优先使用 Retry-After
        $delay = ($res['retry_after'] > 0) ? min(10, $res['retry_after']) : (1 << ($attempt - 1));
        $delay += mt_rand(0, 300) / 1000;
        usleep((int)($delay * 1000000));
    }

    sea_ai_stat_record($scene, isset($one['model']) ? $one['model'] : '', false, array(), round((microtime(true) - $startedAt) * 1000));
    return array('ok'=>false, 'error'=>$lastError, 'retryable'=>true);
}

/**
 * 单次 AI 请求（不含重试），返回原始响应与 Retry-After
 *
 * @return array ['raw'=>string|false, 'http'=>int, 'errno'=>int, 'error'=>string, 'retry_after'=>int]
 */
function deepseek_chat_post($apiUrl, $payload, $apiKey, $timeoutSeconds)
{
    $ch = curl_init();
    $headers = array();
    curl_setopt_array($ch, array(
        CURLOPT_URL            => $apiUrl,
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => intval($timeoutSeconds),
        CURLOPT_CONNECTTIMEOUT => min(5, intval($timeoutSeconds)),
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HEADERFUNCTION => function($ch, $line) use (&$headers) {
            $p = strpos($line, ':');
            if($p !== false) $headers[strtolower(trim(substr($line, 0, $p)))] = trim(substr($line, $p + 1));
            return strlen($line);
        },
        CURLOPT_HTTPHEADER     => array(
            'Content-Type: application/json',
            'Authorization: Bearer '.$apiKey,
        ),
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ));

    // 系统 DNS 受限时提前指定 IP，避免首次请求等待解析失败
    $urlParts   = parse_url($apiUrl);
    $urlHost    = isset($urlParts['host']) ? $urlParts['host'] : '';
    $urlScheme  = isset($urlParts['scheme']) ? strtolower($urlParts['scheme']) : 'https';
    $urlPort    = isset($urlParts['port']) ? intval($urlParts['port']) : ($urlScheme === 'https' ? 443 : 80);
    $preResolve = deepseek_curl_resolve_option($urlHost, $urlPort);
    if(!empty($preResolve))
    {
        curl_setopt($ch, CURLOPT_RESOLVE, $preResolve);
    }

    $raw = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    $curlErrno = curl_errno($ch);

    // DNS 受限兜底（errno=6 Could not resolve host）：DoH 解析后指定 IP 重试
    if($raw === false && $curlErrno === 6)
    {
        $parts  = parse_url($apiUrl);
        $host   = isset($parts['host']) ? $parts['host'] : '';
        $scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : 'https';
        $port   = isset($parts['port']) ? intval($parts['port']) : ($scheme === 'https' ? 443 : 80);
        $ips    = $host ? deepseek_dns_resolve($host) : array();
        if(!empty($ips))
        {
            $resolve = array();
            foreach($ips as $ip) $resolve[] = $host.':'.$port.':'.$ip;
            curl_setopt($ch, CURLOPT_RESOLVE, $resolve);
            $raw      = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr  = curl_error($ch);
            $curlErrno = curl_errno($ch);
        }
    }

    $retryAfter = 0;
    if(isset($headers['retry-after']) && $headers['retry-after'] !== '')
    {
        if(is_numeric($headers['retry-after'])) $retryAfter = intval($headers['retry-after']);
        else {
            $ts = strtotime($headers['retry-after']);
            if($ts) $retryAfter = max(0, $ts - time());
        }
    }

    return array('raw'=>$raw, 'http'=>intval($httpCode), 'errno'=>intval($curlErrno), 'error'=>$curlErr, 'retry_after'=>$retryAfter);
}

/**
 * 结构化 JSON 请求：解析失败时自动让模型重排一次，减少“非合法 JSON”失败
 *
 * @return array ['ok'=>true,'data'=>array,'content'=>string] 或 ['ok'=>false,'error'=>string]
 */
function deepseek_chat_json($messages, $temperature = 0.2, $timeoutSeconds = 120, $maxTokensOverride = 0, $scene = '')
{
    $result = deepseek_chat($messages, $temperature, true, $timeoutSeconds, $maxTokensOverride, $scene);
    if(!$result['ok']) return array('ok'=>false, 'error'=>$result['error']);

    $raw = trim($result['content']);
    $jsonStr = deepseek_extract_json($raw);
    $data = ($jsonStr !== null) ? json_decode($jsonStr, true) : null;
    if(is_array($data)) return array('ok'=>true, 'data'=>$data, 'content'=>$raw);

    // 解析失败补救：把上次输出交给模型重新整理为合法 JSON（只补一次）
    $repair = array(
        array('role'=>'system', 'content'=>'你是严格的 JSON 格式化助手。只输出一个合法 JSON 对象，不要解释、不要 Markdown、不要代码块标记。'),
        array('role'=>'user',   'content'=>"请把下面内容整理为严格合法的 JSON，保持原有字段和数据不变：\n".mb_substr($raw, 0, 6000, 'UTF-8')),
    );
    $fix = deepseek_chat($repair, 0, true, $timeoutSeconds, $maxTokensOverride, $scene);
    if($fix['ok'])
    {
        $fixRaw = trim($fix['content']);
        $fixJson = deepseek_extract_json($fixRaw);
        $fixData = ($fixJson !== null) ? json_decode($fixJson, true) : null;
        if(is_array($fixData)) return array('ok'=>true, 'data'=>$fixData, 'content'=>$fixRaw);
    }

    return array('ok'=>false, 'error'=>'AI 返回非合法 JSON: '.mb_substr($raw, 0, 200, 'UTF-8'));
}

/**
 * 海洋 CMS AI 帮助问答（后台右下角 AI 帮助按钮）
 *
 * @param string $question
 * @param string $context
 * @return array
 */
function deepseek_ask_help($question, $context = '')
{
    $question = trim($question);
    if($question === '')
    {
        return array('ok'=>false, 'error'=>'请输入您的问题');
    }
    $cfg = deepseek_load_config();
    if(isset($cfg['admin_assistant']) && $cfg['admin_assistant'] !== 'on')
    {
        return array('ok'=>false, 'error'=>'后台AI助手未开启');
    }

    $systemPrompt = <<<'SYS'
你是海洋 CMS（SeaCMS）的资深技术支持专家。你非常熟悉海洋 CMS 的后台结构、模板语法、采集规则、会员系统、支付接口、SEO 设置、视频播放数据、资源库API、自定义字段、jqtype 剧情分类、v_tags 关键词、v_director/v_actor 字段、静态化、FTP 远程发布、SMTP 邮件、IP 安全、AI 增强等所有功能。

回答要求：
1. 用中文简洁回答，优先给出可操作的步骤/代码/配置示例。
2. 涉及海洋 CMS 时，给出准确的字段名、表名（sea_data、sea_content、sea_playdata、sea_jqtype 等）、模板标签、后台菜单路径。
3. 如果问题超出范围，直接说"抱歉，我主要解答海洋 CMS 相关问题"。
4. 回答分点清晰，避免大段文字堆砌。
SYS;

    $userContent = "用户问题：{$question}\n\n";
    if(!empty($context))
    {
        $userContent .= "【当前页面上下文】\n{$context}\n\n";
        $userContent .= "请结合以上上下文，针对用户的海洋 CMS 问题给出解答。";
    }
    else
    {
        $userContent .= "请针对用户的海洋 CMS 问题给出解答。";
    }

    $messages = array(
        array('role' => 'system', 'content' => $systemPrompt),
        array('role' => 'user',   'content' => $userContent),
    );

    $result = deepseek_chat($messages, 0.3, false, 120, 3000, 'help');
    if(!$result['ok']) return $result;

    return array('ok'=>true, 'answer'=>trim($result['content']));
}

/**
 * AI 搜索关键词纠正（前台 search.php）
 *
 * @param string $keyword
 * @return array ['ok'=>true, 'original'=>'...', 'corrected'=>'...', 'changed'=>bool]
 */
function deepseek_correct_keyword($keyword)
{
    $keyword = trim($keyword);
    if($keyword === '')
    {
        return array('ok'=>false, 'error'=>'关键词为空');
    }

    $cfg = deepseek_load_config();
    if($cfg['open'] !== 'on' || $cfg['ai_search_correct'] !== 'on' || empty(deepseek_ai_active_providers($cfg)))
    {
        return array('ok'=>false, 'error'=>'AI搜索辅助未开启');
    }

    // 过短关键词跳过（AI 瞎改风险高）
    if(mb_strlen($keyword) <= 2)
    {
        return array('ok'=>true, 'original'=>$keyword, 'corrected'=>$keyword, 'changed'=>false);
    }

    $systemPrompt = <<<'SYS'
你是中文影视搜索关键词纠正助手。判断用户输入的影视搜索关键词是否存在错别字、谐音误用、口语化、常见打字错误，并给出纠正建议。

规则：
1. 正确的关键词 → 只输出: ORIGINAL
2. 需要纠正 → 只输出: CORRECTED:纠正后的词
3. 保持保守：只改"大概率是错的"情况；拿不准就输出 ORIGINAL
4. 专有名词、片名、人名、导演演员名、外语、正确英文一律输出 ORIGINAL
SYS;

    $messages = array(
        array('role' => 'system', 'content' => $systemPrompt),
        array('role' => 'user',   'content' => "纠正这个影视搜索关键词：{$keyword}"),
    );

    $result = deepseek_chat($messages, 0.0, false, 5, 500, 'search_correct');
    if(!$result['ok'])
    {
        if(!empty($result['limited']))
        {
            return array('ok'=>false, 'error'=>'AI 服务暂不可用', 'limited'=>true);
        }
        return array('ok'=>true, 'original'=>$keyword, 'corrected'=>$keyword, 'changed'=>false);
    }

    $content = trim($result['content']);
    if(stripos($content, 'CORRECTED:') !== false)
    {
        $corrected = trim(substr($content, strpos($content, ':') + 1));
        $corrected = trim($corrected, "\"'。.,.!?）)】]》 \t\r\n");
        if($corrected !== '' && $corrected !== $keyword)
        {
            return array('ok'=>true, 'original'=>$keyword, 'corrected'=>$corrected, 'changed'=>true);
        }
    }

    return array('ok'=>true, 'original'=>$keyword, 'corrected'=>$keyword, 'changed'=>false);
}

/**
 * 基础文本清洗：HTML 实体解码、去标签、统一空白
 */
function ai_clean_text_basic($str)
{
    $str = (string)$str;
    if(function_exists('mb_check_encoding') && !mb_check_encoding($str, 'UTF-8'))
    {
        $str = mb_convert_encoding($str, 'UTF-8', 'UTF-8');
    }
    $str = html_entity_decode($str, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $str = strip_tags($str);
    $str = str_replace(array("\xC2\xA0", "\xE3\x80\x80"), ' ', $str);
    $str = preg_replace('/[\r\n\t]+/u', ' ', $str);
    $str = preg_replace('/\s+/u', ' ', $str);
    if($str === null) $str = '';
    return trim($str);
}

/**
 * 片名基础清洗：去掉首尾书名号、引号等包裹符号
 */
function ai_title_clean_basic($name)
{
    $str = ai_clean_text_basic($name);
    $prev = null;
    while($prev !== $str)
    {
        $prev = $str;
        $str = preg_replace('/^[\s《〈「『“”"\'‘’]+/u', '', $str);
        $str = preg_replace('/[\s》〉」』“”"\'‘’]+$/u', '', $str);
        $str = trim((string)$str);
    }
    return $str;
}

/**
 * 判断年份是否在可信范围（默认不允许超过当前年份 + 1）
 */
function ai_year_is_trusted($year, $futureSlack = 1)
{
    $year = intval($year);
    if($year < 1900) return false;
    return $year <= intval(date('Y')) + max(0, intval($futureSlack));
}

/**
 * 解析片名：归一化、拆出尾随年份/季数/版本标记，生成查询变体
 *
 * @return array ['original','title','year','season','version','variants',...]
 */
function ai_parse_title_query($name, $meta = array())
{
    $original = ai_title_clean_basic($name);
    $text = $original;
    $season = '';
    $versions = array();

    // 1) 去掉尾部括号中的版本标记，如 (短剧版)、(国语)、(HD)
    for($i = 0; $i < 2; $i++)
    {
        if(preg_match('/\s*[\(（\[\【]\s*([^()（）\[\]【】]{1,24})\s*[\)）\]】]\s*$/u', $text, $m))
        {
            $inside = trim($m[1]);
            if($inside !== '' && preg_match('/(?:短剧|电视剧|电影|动画|国语|粤语|中字|高清|HD|TS|BD|完结|全集|版|预告|花絮)/iu', $inside))
            {
                $versions[] = $inside;
                $text = trim((string)mb_substr($text, 0, mb_strlen($text, 'UTF-8') - mb_strlen($m[0], 'UTF-8'), 'UTF-8'));
                continue;
            }
        }
        break;
    }

    // 2) 拆出季数标记（第X季 / Season N / S0N）
    $seasonPatterns = array(
        '/[\s\-—_·:：]*第\s*([0-9一二三四五六七八九十百零〇]+)\s*季\s*$/u',
        '/[\s\-—_·:：]*\b(?:Season|Series)\s*([0-9]{1,2})\s*$/iu',
        '/[\s\-—_·:：]*\bS([0-9]{1,2})\s*$/iu',
    );
    foreach($seasonPatterns as $pat)
    {
        if(preg_match($pat, $text, $m))
        {
            $num = trim((string)$m[1]);
            $season = preg_match('/^\d+$/', $num) ? ('第'.intval($num).'季') : ('第'.$num.'季');
            $text = trim((string)mb_substr($text, 0, mb_strlen($text, 'UTF-8') - mb_strlen($m[0], 'UTF-8'), 'UTF-8'));
            break;
        }
    }

    // 3) 拆出尾随年份，如 人生赢家2026 / 某剧(2026) / 某剧 2026年
    $titleYear = 0;
    if(preg_match('/[\s\-—_·:：]*[\(（\[\【]?\s*((?:19|20)\d{2})\s*[\)）\]】]?\s*(?:年|版)?\s*$/u', $text, $m))
    {
        $candidateYear = intval($m[1]);
        $prefixLen = mb_strlen($text, 'UTF-8') - mb_strlen($m[0], 'UTF-8');
        $prefix = $prefixLen > 0 ? trim((string)mb_substr($text, 0, $prefixLen, 'UTF-8')) : '';
        // 整个片名就是年份（如《2012》《1917》）时不拆；年份过高（如《银翼杀手2049》）也不拆
        if($prefix !== '' && preg_match('/[\p{L}]/u', $prefix) && $candidateYear <= intval(date('Y')) + 2)
        {
            $titleYear = $candidateYear;
            $text = $prefix;
        }
    }

    // 4) 再清理一次尾部版本括号与分隔符
    for($i = 0; $i < 2; $i++)
    {
        if(preg_match('/\s*[\(（\[\【]\s*([^()（）\[\]【】]{1,24})\s*[\)）\]】]\s*$/u', $text, $m))
        {
            $inside = trim($m[1]);
            if($inside !== '' && preg_match('/(?:短剧|电视剧|电影|动画|国语|粤语|中字|高清|HD|TS|BD|完结|全集|版|预告|花絮)/iu', $inside))
            {
                $versions[] = $inside;
                $text = trim((string)mb_substr($text, 0, mb_strlen($text, 'UTF-8') - mb_strlen($m[0], 'UTF-8'), 'UTF-8'));
                continue;
            }
        }
        break;
    }
    $text = preg_replace('/[\s\-—_·:：,，、]+$/u', '', $text);
    $text = trim((string)$text);
    if($text === '') $text = $original;

    // 5) 查询变体：主标题 + 紧凑形式 + 明确分隔的别名（最多 4 个）
    $variants = array();
    $addVariant = function($v) use (&$variants, $text) {
        $v = ai_title_clean_basic($v);
        if($v !== '' && $v !== $text && !in_array($v, $variants, true)) $variants[] = $v;
    };
    $compact = preg_replace('/\s+/u', '', $text);
    if($compact !== '' && $compact !== $text) $addVariant($compact);
    if(preg_match('/\s+[\/|｜]\s+|｜/u', $text))
    {
        foreach(preg_split('/\s*[\/|｜]\s*/u', $text) as $part) $addVariant($part);
    }
    $variants = array_slice($variants, 0, 4);

    $dbYear = 0;
    if(is_array($meta) && isset($meta['year']))
    {
        $dbYear = intval(preg_replace('/\D/', '', (string)$meta['year']));
    }
    $yearHint = 0;
    if($dbYear > 0 && ai_year_is_trusted($dbYear, 1)) $yearHint = $dbYear;
    elseif($titleYear > 0 && ai_year_is_trusted($titleYear, 1)) $yearHint = $titleYear;

    return array(
        'original'   => $original,
        'title'      => $text,
        'year'       => $yearHint,
        'db_year'    => $dbYear,
        'title_year' => $titleYear,
        'season'     => $season,
        'version'    => implode(' ', array_values(array_unique($versions))),
        'variants'   => $variants,
    );
}

/**
 * 地区名称归一化（把站内“大陆/港/台”等映射为模型/来源常用名称）
 */
function ai_normalize_area($area)
{
    $area = ai_clean_text_basic($area);
    if($area === '' || deepseek_is_placeholder($area, 40)) return '';

    $map = array(
        '大陆'   => '中国大陆',
        '内地'   => '中国大陆',
        '中国大陆' => '中国大陆',
        '香港'   => '中国香港',
        '港'     => '中国香港',
        '中国香港' => '中国香港',
        '台湾'   => '中国台湾',
        '台'     => '中国台湾',
        '中国台湾' => '中国台湾',
        '澳门'   => '中国澳门',
        '澳'     => '中国澳门',
        '中国澳门' => '中国澳门',
    );
    if(isset($map[$area])) return $map[$area];
    return mb_substr($area, 0, 40, 'UTF-8');
}

/**
 * 清洗作品识别提示（年份/地区/类型/导演/主演/季数等）
 * 过滤占位内容、拆分空格分隔的中文名单、丢弃不可信年份。
 */
function ai_clean_work_meta($meta, $parsed = null)
{
    if(!is_array($meta)) return array();
    $out = array();

    $year = 0;
    if(isset($meta['year']))
    {
        $year = intval(preg_replace('/\D/', '', (string)$meta['year']));
    }
    $yearTrusted = ($year > 0 && ai_year_is_trusted($year, 1));
    if(!$yearTrusted && is_array($parsed) && isset($parsed['year']))
    {
        $py = intval($parsed['year']);
        if($py > 0 && ai_year_is_trusted($py, 1))
        {
            $year = $py;
            $yearTrusted = true;
        }
    }
    if($yearTrusted) $out['year'] = $year;

    if(isset($meta['season']))
    {
        $season = ai_clean_text_basic($meta['season']);
        if($season !== '' && !deepseek_is_placeholder($season, 40)) $out['season'] = $season;
    }
    elseif(is_array($parsed) && !empty($parsed['season']))
    {
        $out['season'] = $parsed['season'];
    }
    if(is_array($parsed) && !empty($parsed['version']))
    {
        $out['version'] = $parsed['version'];
    }
    elseif(isset($meta['version']))
    {
        $version = ai_clean_text_basic($meta['version']);
        if($version !== '' && !deepseek_is_placeholder($version, 40)) $out['version'] = $version;
    }

    if(isset($meta['area']))
    {
        $area = ai_normalize_area($meta['area']);
        if($area !== '') $out['area'] = $area;
    }
    foreach(array('jqtype', 'director', 'actor') as $k)
    {
        if(!isset($meta[$k])) continue;
        $list = deepseek_name_list($meta[$k]);
        if(!empty($list))
        {
            $out[$k] = implode(',', $k === 'jqtype' ? array_slice($list, 0, 8) : $list);
        }
    }
    if(isset($meta['episodes'])) $out['episodes'] = max(0, intval($meta['episodes']));

    return $out;
}

/**
 * 统一入口：清洗片名与本地提示，供各 AI/TMDB 函数复用
 */
function ai_prepare_video_input($name, $meta = array())
{
    $parsed = ai_parse_title_query($name, $meta);
    $cleanMeta = ai_clean_work_meta($meta, $parsed);
    return array(
        'title'    => $parsed['title'],
        'original' => $parsed['original'],
        'meta'     => $cleanMeta,
        'query'    => $parsed,
    );
}

/**
 * 构造作品识别信息文本，供 AI 消歧（同名 / 翻拍 / 多版本）
 *
 * @param array $meta 可含 year/season/area/jqtype/director/actor/version
 * @return string
 */
function deepseek_work_meta_text($meta)
{
    if(!is_array($meta)) return '';
    $meta = ai_clean_work_meta($meta);

    $map = array(
        'year'     => '年份',
        'season'   => '季数',
        'area'     => '地区',
        'jqtype'   => '类型',
        'director' => '导演',
        'actor'    => '主要演员',
        'version'  => '版本提示',
    );

    $lines = array();
    foreach($map as $k=>$label)
    {
        $v = isset($meta[$k]) ? trim((string)$meta[$k]) : '';
        if($v === '') continue;
        $lines[] = $label.'：'.mb_substr($v, 0, 300, 'UTF-8');
    }

    return implode("\n", $lines);
}

/**
 * 把 JSON 里的 true/false/"true"/"1" 等写法统一成布尔值
 */
function deepseek_flag_true($v)
{
    if(is_bool($v)) return $v;
    if(is_numeric($v)) return intval($v) === 1;
    if(is_string($v)) return in_array(strtolower(trim($v)), array('1','true','yes','y','是'), true);
    return false;
}

/**
 * 拆分人名列表（逗号/顿号/斜杠等分隔），并过滤占位内容
 */
function deepseek_name_list($str)
{
    $out = array();
    $str = ai_clean_text_basic($str);
    if($str === '') return $out;

    foreach(preg_split('/[,，、\/|｜;；&＆]+/u', $str) as $chunk)
    {
        $chunk = trim($chunk);
        if($chunk === '') continue;

        // 站内演员常见“张三 李四”空格分隔；仅对含中文的片段按空白拆分，避免拆散英文人名
        $parts = array($chunk);
        if(preg_match('/[\x{4e00}-\x{9fff}]/u', $chunk) && preg_match('/\s/u', $chunk))
        {
            $parts = preg_split('/\s+/u', $chunk);
        }
        foreach($parts as $one)
        {
            $one = trim((string)$one);
            $one = preg_replace('/^[\s"\'\x{2018}\x{2019}\x{201C}\x{201D}]+|[\s"\'\x{2018}\x{2019}\x{201C}\x{201D}]+$/u', '', $one);
            if($one === null) $one = '';
            if($one === '' || deepseek_is_placeholder($one, 40)) continue;
            $out[$one] = 1;
        }
    }
    return array_keys($out);
}

/**
 * 判断两组人名是否有交集
 *
 * 演员/导演名单本来就不唯一，只要存在任意一个相同（或互相包含）的名字，
 * 就视为同一部作品；不要求两边完全一致。
 */
function deepseek_names_overlap($a, $b)
{
    $a = deepseek_name_list($a);
    $b = deepseek_name_list($b);
    if(empty($a) || empty($b)) return true;

    foreach($a as $x)
    {
        foreach($b as $y)
        {
            if($x === $y) return true;
            if(mb_strpos($y, $x, 0, 'UTF-8') !== false) return true;
            if(mb_strpos($x, $y, 0, 'UTF-8') !== false) return true;
        }
    }
    return false;
}

/**
 * 判断 AI 识别的作品是否与本地资料冲突
 *
 * 优先比对年份；本地没有年份时，若模型自认版本不确定（ambiguous），
 * 或本地演员/导演与 AI 返回的对应人员完全没有交集，也判定为不一致。
 *
 * @param array  $ref         AI 返回的 work 字段
 * @param array  $meta        本地已知资料
 * @param string $aiActors    AI 返回的演员列表（逗号分隔，可为空）
 * @param string $aiDirectors AI 返回的导演列表（逗号分隔，可为空）
 * @return bool
 */
function deepseek_work_mismatch($ref, $meta, $aiActors = '', $aiDirectors = '')
{
    if(!is_array($ref)) return false;

    // 模型自己承认无法确定是哪一个版本：宁可跳过，也不要写错资料
    if(isset($ref['ambiguous']) && deepseek_flag_true($ref['ambiguous'])) return true;

    if(!is_array($meta)) return false;
    $meta = ai_clean_work_meta($meta);

    $refYear   = isset($ref['year']) ? intval(preg_replace('/\D/', '', (string)$ref['year'])) : 0;
    $localYear = isset($meta['year']) ? intval(preg_replace('/\D/', '', (string)$meta['year'])) : 0;

    if($refYear > 0 && $localYear > 0) return $refYear !== $localYear;

    // 本地缺年份：用本地演员与 AI 演员交叉校验
    $localActors = isset($meta['actor']) ? trim($meta['actor']) : '';
    if($localActors !== '' && trim((string)$aiActors) !== '' && !deepseek_names_overlap($localActors, $aiActors))
    {
        return true;
    }

    // 本地缺年份：用本地导演与 AI 导演交叉校验
    $localDirectors = isset($meta['director']) ? trim($meta['director']) : '';
    if($localDirectors !== '' && trim((string)$aiDirectors) !== '' && !deepseek_names_overlap($localDirectors, $aiDirectors))
    {
        return true;
    }

    return false;
}

/**
 * 从播放地址串推算真实总集数
 * 格式：来源$$第1集$地址#第2集$地址$$$来源2$$...
 *
 * @param string $playdata
 * @return int
 */
function ai_playdata_episode_count($playdata)
{
    $playdata = trim((string)$playdata);
    if($playdata === '') return 0;

    $max = 0;
    foreach(explode('$$$', $playdata) as $source)
    {
        $cnt = 0;
        foreach(explode('#', $source) as $ep)
        {
            if(trim($ep) !== '') $cnt++;
        }
        if($cnt > $max) $max = $cnt;
    }

    return $max;
}

/**
 * 去掉简介开头的片名（含《》和“电影/电视剧”等前缀），避免 AI 痕迹过重
 */
function ai_strip_title_prefix($text, $title)
{
    $text  = trim((string)$text);
    $title = trim((string)$title);
    if($text === '' || $title === '') return $text;

    $q = preg_quote($title, '/');
    $patterns = array(
        '/^(?:电影|电视剧|剧集|动画|影片)?\s*《'.$q.'》\s*(?:[：:，,、\-—]\s*)?/u',
        '/^(?:电影|电视剧|剧集|动画|影片)?\s*'.$q.'\s*[：:，,、\-—]\s*/u',
    );
    foreach($patterns as $p)
    {
        $new = preg_replace($p, '', $text);
        if($new !== null && trim($new) !== '' && $new !== $text)
        {
            $new = trim($new);
            // “《X》是一部…”去掉片名后补主语，避免出现“是一部…”的残句
            if(mb_substr($new, 0, 1, 'UTF-8') === '是') $new = '该片'.$new;
            $text = $new;
            break;
        }
    }
    return $text;
}

/**
 * 主入口：根据影片名称拉取 AI 增强信息
 *
 * @param string $videoName
 * @param array  $meta 站内已知资料（年份/地区/类型/导演/主演），用于消歧
 * @return array ['ok'=>true, 'data'=> [...]] 或 ['ok'=>false, 'error'=>'...']
 */
function deepseek_fetch_video($videoName, $meta = array())
{
    $prep = ai_prepare_video_input($videoName, $meta);
    $videoName = $prep['title'];
    $meta = $prep['meta'];
    if($videoName === '')
    {
        return array('ok'=>false, 'error'=>'影片名称不能为空');
    }

    $metaText = deepseek_work_meta_text($meta);
    $identifyTip = $metaText === ''
        ? '用户只提供了片名。若该片名对应多个版本且无法确定是哪一部，把 work.ambiguous 设为 true，所有资料字段一律留空，严禁猜测硬编。'
        : "本站已有资料：\n{$metaText}\n请先判断这些资料与片名是否为同一部作品；若年份等关键信息与你的判断冲突，视为不是同一部作品，所有资料字段一律留空。";

    $systemPrompt = <<<SYS
你是资深影视资料编辑，擅长中文影视资料整理。请根据用户提供的影片名称，补全影片信息。严格遵守以下要求：

0. 作品识别：{$identifyTip}
1. 输出必须是严格的 JSON 对象（不要任何 Markdown、代码块标记、解释文字），像 {"work":{...},"directors":"...", ...} 这样。
2. 所有用逗号分隔的字段必须只使用英文逗号 "," 分隔。
3. 字段含义如下：
   - work           : 先输出你识别到的作品：{"title":"片名","year":"4位年份，不确定留空","type":"电影/电视剧/动画，不确定留空","ambiguous":false}
   - directors      : 导演，英文逗号","分隔（如"郭帆,张艺谋"）
   - actors         : 主要演员 3-6 位，英文逗号","分隔（如"吴京,屈楚萧,李光洁"）
   - keywords       : 核心关键词 5-8 个，英文逗号","分隔（如"科幻,流浪地球,郭帆,吴京,中国大陆,2019,灾难"）
   - jqtype         : 剧情小分类 2-3 个，英文逗号","分隔（如"科幻,冒险,灾难"）
   - release_year   : 发行年份 4 位数字，找不到填空字符串
   - language       : 主要语言（如"汉语普通话""英语"），找不到填空字符串
   - region         : 发行地区（如"中国大陆""美国"），找不到填空字符串
   - douban_score   : 豆瓣评分 0-10 数字，找不到填空字符串
   - description    : 600 字左右的影片介绍，4 段式：①剧情梗概 ②阵容幕后 ③主题反响 ④综合评价；段落间空行；SEO 规范；550-650 字；不要以片名、书名号或“本片/该剧/影片”开头，直接从剧情切入，正文中避免反复重复片名
4. 严禁编造数据，拿不准的字段一律填空字符串 ""；无法确认为同一部作品时，除 work 外全部留空。
5. 若片名存在同名不同版本（翻拍、动画/真人、不同年份等），而本站没有提供足够信息（如年份、演员）让你确定是哪一部，把 work.ambiguous 设为 true，其余字段全部留空，不要猜一个版本来填。

输出示例（严格 JSON，不要任何其他文字）：
{"work":{"title":"流浪地球","year":"2019","type":"电影","ambiguous":false},"directors":"郭帆","actors":"吴京,屈楚萧,李光洁","keywords":"科幻,流浪地球,郭帆,吴京,中国大陆,2019,灾难","jqtype":"科幻,冒险,灾难","release_year":"2019","language":"汉语普通话","region":"中国大陆","douban_score":"7.9","description":"..."}
SYS;

    $userContent = "请补全以下影片的资料：《{$videoName}》";
    if($metaText !== '') $userContent .= "\n\n本站已有资料（请以此为准，不要写成别的版本）：\n{$metaText}";

    $messages = array(
        array('role' => 'system', 'content' => $systemPrompt),
        array('role' => 'user',   'content' => $userContent),
    );

    $result = deepseek_chat_json($messages, 0.2, 180, 6000, 'video');  // 提高上限，避免字段被截断
    if(!$result['ok']) return $result;

    $data = $result['data'];
    if(isset($data['data']) && is_array($data['data'])) $data = $data['data'];
    else if(isset($data['data']) && is_string($data['data']))
    {
        $nested = json_decode($data['data'], true);
        if(is_array($nested)) $data = $nested;
    }

    // 规范化字段（白名单过滤 + 类型修正）
    $schema = array(
        'directors'     => '',
        'actors'        => '',
        'keywords'      => '',
        'jqtype'        => '',
        'release_year'  => '',
        'language'      => '',
        'region'        => '',
        'douban_score'  => '',
        'description'   => '',
    );
    // 兼容模型把列表字段返回为数组或使用近义键名
    $aliases = array(
        'directors'    => array('director', '导演'),
        'actors'       => array('actor', 'stars', 'cast', '主演', '演员'),
        'keywords'     => array('tags', '关键词'),
        'jqtype'       => array('genres', 'genre', '剧情分类'),
        'release_year' => array('year', 'releaseYear', 'publishyear', 'pubyear', '上映年份', '发行年份'),
        'language'     => array('lang', '语言'),
        'region'       => array('area', '地区', '国家'),
        'douban_score' => array('score', 'douban', 'doubanScore', '豆瓣评分'),
        'description'  => array('intro', 'summary', '简介', '剧情简介', '内容介绍'),
    );
    foreach($schema as $k=>$v)
    {
        $keys = array_merge(array($k), isset($aliases[$k]) ? $aliases[$k] : array());
        $val = deepseek_find_value($data, $keys);
        if($val === null) continue;
        if(is_array($val))
        {
            $parts = array();
            foreach($val as $one)
            {
                if(is_array($one))
                {
                    if(isset($one['name'])) $one = $one['name'];
                    else if(isset($one['actor'])) $one = $one['actor'];
                    else if(isset($one['演员'])) $one = $one['演员'];
                }
                if(is_string($one) || is_numeric($one))
                {
                    $one = trim((string)$one);
                    if($one !== '') $parts[] = $one;
                }
            }
            $schema[$k] = implode(',', $parts);
        }
        else if(is_string($val) || is_numeric($val))
        {
            $schema[$k] = trim((string)$val);
        }
    }

    // 分隔符统一清洗
    $commaKeys = array('directors', 'actors', 'keywords', 'jqtype');
    foreach($commaKeys as $k)
    {
        if($schema[$k] !== '')
        {
            $schema[$k] = str_replace(array('，', '、', '；', ';', '/'), ',', $schema[$k]);
            $schema[$k] = preg_replace('/\s*,\s*/u', ',', $schema[$k]);
            $schema[$k] = trim($schema[$k], ',');
        }
    }

    // 过滤“未知 / 暂无 / 无法确认”等占位内容：取不到就留空，不写入数据库
    foreach($commaKeys as $k)
    {
        if($schema[$k] === '') continue;
        $clean = array();
        foreach(explode(',', $schema[$k]) as $one)
        {
            $one = trim($one);
            if($one === '' || deepseek_is_placeholder($one, 40)) continue;
            if(!in_array($one, $clean, true)) $clean[] = $one;
        }
        $schema[$k] = implode(',', $clean);
    }
    foreach(array('release_year', 'language', 'region', 'douban_score') as $k)
    {
        if(deepseek_is_placeholder($schema[$k], 40)) $schema[$k] = '';
    }
    if(deepseek_is_placeholder($schema['description'], 120)) $schema['description'] = '';
    if($schema['description'] !== '') $schema['description'] = ai_strip_title_prefix($schema['description'], $videoName);

    // 作品不一致时丢弃全部资料，避免把别的影视剧资料写进来
    $ref = isset($data['work']) && is_array($data['work']) ? $data['work'] : array();
    if(deepseek_work_mismatch($ref, $meta, $schema['actors'], $schema['directors']))
    {
        foreach($schema as $k=>$v) $schema[$k] = '';
        return array('ok'=>true, 'data'=>$schema, 'mismatch'=>true, 'ref'=>$ref);
    }

    return array('ok'=>true, 'data'=>$schema);
}

/**
 * 在嵌套 JSON 中递归查找指定字段
 */
function deepseek_find_value($arr, $keys)
{
    if(!is_array($arr)) return null;
    foreach($keys as $key)
    {
        if(array_key_exists($key, $arr))
        {
            $v = $arr[$key];
            if(is_array($v) || is_string($v) || is_numeric($v)) return $v;
        }
    }
    foreach($arr as $v)
    {
        if(is_array($v))
        {
            $r = deepseek_find_value($v, $keys);
            if($r !== null) return $r;
        }
    }
    return null;
}

/**
 * 纯文本单行清洗（去 HTML、压缩空白、截断）
 */
function deepseek_plain_line($str, $max = 120)
{
    $str = strip_tags((string)$str);
    $str = preg_replace('/\s+/u', ' ', $str);
    $str = trim($str);
    if(mb_strlen($str, 'UTF-8') > $max) $str = mb_substr($str, 0, $max, 'UTF-8');
    return $str;
}

/**
 * 纯文本段落清洗（保留换行、去 HTML、截断）
 */
function deepseek_plain_text($str, $max = 2000)
{
    $str = str_replace(array("\r\n", "\r"), "\n", (string)$str);
    $str = preg_replace('/<br\s*\/?>/i', "\n", $str);
    $str = strip_tags($str);
    $str = preg_replace('/[ \t]+/u', ' ', $str);
    $str = preg_replace('/\n{3,}/', "\n\n", $str);
    $str = trim($str);
    if(mb_strlen($str, 'UTF-8') > $max) $str = mb_substr($str, 0, $max, 'UTF-8');
    return $str;
}

/**
 * 判断文本是否为 AI 的“无数据”占位内容（未知 / 暂无 / 无法确认 …）
 *
 * @param string $str
 * @param int    $maxLen 允许判定为占位的最大长度；简介/剧情等长文本建议传 120
 * @return bool
 */
function deepseek_is_placeholder($str, $maxLen = 80)
{
    $str = ai_clean_text_basic($str);
    if($str === '') return true;

    $key = preg_replace('/^[\s\p{P}\p{S}]+|[\s\p{P}\p{S}]+$/u', '', $str);
    if($key === null) $key = $str;
    $exact = array(
        '未知','暂无','无','不详','内详','待定','未定','未提供','未公开','未收录','未找到','无法确认',
        '暂无资料','暂无信息','暂无数据','暂无相关','无资料','没有','待补充','待完善',
        'none','null','n/a','na','unknown','not found','not available'
    );
    if(in_array(strtolower($key), $exact, true)) return true;

    // 长文本里偶尔出现“暂无/未知”属正常描述，超过长度阈值不再按占位处理
    if(mb_strlen($key, 'UTF-8') > $maxLen) return false;

    $needles = array('暂无','未知','不详','未找到','无法确认','无法提供','未收录','没有找到','无可靠','无相关','暂未提供','未公开','待补充','待完善','无法获取','抱歉','not found','not available','no reliable');

    // 名称/标题等短字段：包含占位词即视为占位
    if($maxLen <= 40)
    {
        foreach($needles as $n)
        {
            if(mb_stripos($key, $n, 0, 'UTF-8') !== false) return true;
        }
        return false;
    }

    // 简介/剧情等长文本：只有“短句且以占位词开头”才算占位，避免误删正常内容
    $len = mb_strlen($key, 'UTF-8');
    if($len <= 40)
    {
        foreach($needles as $n)
        {
            if(mb_stripos($key, $n, 0, 'UTF-8') !== false) return true;
        }
        return false;
    }
    if($len <= 80)
    {
        foreach($needles as $n)
        {
            if(mb_stripos($key, $n, 0, 'UTF-8') === 0) return true;
        }
    }
    return false;
}

/**
 * 仅判断文本整体是否为占位词（用于标题等可能正常包含“未知”的短文本）
 */
function deepseek_is_placeholder_title($str)
{
    $key = ai_clean_text_basic($str);
    $key = preg_replace('/^[\s\p{P}\p{S}]+|[\s\p{P}\p{S}]+$/u', '', $key);
    if($key === null) $key = '';
    if($key === '') return true;
    $set = array('未知','暂无','无','不详','待定','未定','未提供','未公开','未收录','未找到','无标题','暂无标题','未知标题','暂无资料','暂无信息','none','null','n/a','unknown','not found','not available');
    return in_array(strtolower($key), $set, true);
}

/**
 * AI 生成分集剧情（分页生成：每页 15 集，直到取不到新集数为止）
 *
 * @param string $videoName
 * @param array  $meta          站内已知资料，用于消歧
 * @param int    $totalEpisodes 站内真实总集数（>0 时封顶，避免 AI 编造超出集数）
 * @return array ['ok'=>bool, 'episodes'=>[['num'=>1,'title'=>'','plot'=>''], ...], 'error'=>'']
 */
function deepseek_fetch_episodes($videoName, $meta = array(), $totalEpisodes = 0)
{
    $prep = ai_prepare_video_input($videoName, $meta);
    $videoName = $prep['title'];
    $meta = $prep['meta'];
    if($videoName === '') return array('ok'=>false, 'error'=>'影片名称不能为空');

    $pageSize      = 15;   // 每页集数，避免单次输出过长被截断
    $totalEpisodes = max(0, intval($totalEpisodes));
    // 已知真实集数时按集数封顶，否则退回安全上限
    $maxPages      = $totalEpisodes > 0 ? (int)ceil($totalEpisodes / $pageSize) : 60;
    $all           = array();
    $from          = 1;
    $partialErr    = '';

    for($page = 1; $page <= $maxPages; $page++)
    {
        if($totalEpisodes > 0 && $from > $totalEpisodes) break;

        $to = $from + $pageSize - 1;
        if($totalEpisodes > 0) $to = min($to, $totalEpisodes);

        $res = deepseek_fetch_episodes_page($videoName, $from, $to, $meta, $totalEpisodes);
        if(!$res['ok'])
        {
            if(empty($all)) return $res;
            $partialErr = $res['error'];
            break;
        }
        // AI 识别到的是另一部作品，立即停止，避免继续写入别的剧的分集
        if(!empty($res['mismatch']))
        {
            return array(
                'ok'       => true,
                'episodes' => array_values($all),
                'total'    => $totalEpisodes,
                'mismatch' => true,
                'ref'      => isset($res['ref']) ? $res['ref'] : array(),
            );
        }

        $added = 0;
        foreach($res['episodes'] as $ep)
        {
            if($ep['num'] < $from) continue;
            if($totalEpisodes > 0 && $ep['num'] > $totalEpisodes) continue;
            if(isset($all[$ep['num']])) continue;
            $all[$ep['num']] = $ep;
            $added++;
        }
        // 本页没有新集数 → 已到实际集数末尾
        if($added === 0) break;

        $from = max(array_keys($all)) + 1;
    }

    ksort($all);
    $out = array('ok'=>true, 'episodes'=>array_values($all), 'total'=>$totalEpisodes);
    if($partialErr !== '')
    {
        $out['partial'] = true;
        $out['error']   = $partialErr;
    }
    return $out;
}

/**
 * AI 生成分集剧情：单页（第 from ~ to 集）
 */
function deepseek_fetch_episodes_page($videoName, $from, $to, $meta = array(), $totalEpisodes = 0)
{
    $prep = ai_prepare_video_input($videoName, $meta);
    $videoName = $prep['title'];
    $meta = $prep['meta'];
    $from  = max(1, intval($from));
    $to    = max($from, intval($to));
    $count = $to - $from + 1;

    $metaText = deepseek_work_meta_text($meta);
    $identifyTip = $metaText === ''
        ? '用户只提供了片名。若该片名对应多个版本且无法确定是哪一部，把 work.ambiguous 设为 true，episodes 返回空数组，严禁硬编。'
        : "本站已有资料：\n{$metaText}\n请先判断这些资料与片名是否为同一部作品；若年份等关键信息与你的判断冲突，视为不是同一部作品，把 work.ambiguous 设为 true，episodes 返回空数组，严禁硬编。";
    $totalTip = intval($totalEpisodes) > 0 ? "该剧站内共收录 ".intval($totalEpisodes)." 集，任何超出该集数的内容一律不要输出。" : '';

    $systemPrompt = <<<SYS
你是资深影视资料编辑。请根据影片名称，整理该剧第 {$from} 集到第 {$to} 集的分集剧情。

0. 作品识别：{$identifyTip}
1. 只输出严格 JSON，不要任何 Markdown、代码块标记或解释文字：
{"work":{"title":"片名","year":"4位年份，不确定留空","type":"电影/电视剧/动画","ambiguous":false},"episodes":[{"num":{$from},"title":"分集标题","plot":"剧情简介"}]}
2. num 必须是 {$from} 到 {$to} 之间的整数，按顺序输出；只输出确实存在的集数，若该范围没有任何可确认的集数，返回 {"work":{...},"episodes":[]}。
3. title 无标题时填空字符串。
4. plot 为纯文本剧情简介，单集 200-500 字，不要 HTML，不要换行。
5. 最多输出 {$count} 集，严禁编造。
{$totalTip}
SYS;

    $messages = array(
        array('role' => 'system', 'content' => $systemPrompt),
        array('role' => 'user',   'content' => "请整理《{$videoName}》第 {$from} 集到第 {$to} 集的分集剧情"),
    );

    // 每页 15 集 × 最多 500 字，8000 tokens 足够且不易截断
    $result = deepseek_chat_json($messages, 0.2, 240, 8000, 'episode');
    if(!$result['ok']) return $result;

    $data = $result['data'];
    // 作品不一致时直接返回空，避免写入别的影视剧的分集
    $ref = isset($data['work']) && is_array($data['work']) ? $data['work'] : array();
    if(deepseek_work_mismatch($ref, $meta))
    {
        return array('ok'=>true, 'episodes'=>array(), 'mismatch'=>true, 'ref'=>$ref);
    }

    $list = isset($data['episodes']) && is_array($data['episodes']) ? $data['episodes'] : array();
    $out = array();
    foreach($list as $item)
    {
        if(!is_array($item)) continue;
        $num = isset($item['num']) ? intval($item['num']) : 0;
        if($num < $from || $num > $to) continue;
        $title = deepseek_plain_line(isset($item['title']) ? $item['title'] : '', 120);
        $plot  = deepseek_plain_text(isset($item['plot']) ? $item['plot'] : '', 500);
        // 过滤“未知/暂无…”占位内容
        if(deepseek_is_placeholder_title($title)) $title = '';
        if(deepseek_is_placeholder($plot, 120)) $plot = '';
        if($title === '' && $plot === '') continue;
        $out[$num] = array('num'=>$num, 'title'=>$title, 'plot'=>$plot);
    }
    ksort($out);
    return array('ok'=>true, 'episodes'=>array_values($out));
}

/**
 * AI 生成角色及饰演演员
 *
 * @param string $videoName
 * @param array  $meta 站内已知资料（年份/地区/类型/导演/主演），用于消歧
 * @return array ['ok'=>bool, 'roles'=>[['name'=>'','intro'=>'','actor'=>''], ...], 'error'=>'']
 */
function deepseek_fetch_roles($videoName, $meta = array())
{
    $prep = ai_prepare_video_input($videoName, $meta);
    $videoName = $prep['title'];
    $meta = $prep['meta'];
    if($videoName === '') return array('ok'=>false, 'error'=>'影片名称不能为空');

    $metaText = deepseek_work_meta_text($meta);
    $identifyTip = $metaText === ''
        ? '用户只提供了片名。若该片名对应多个版本且无法确定是哪一部，把 work.ambiguous 设为 true，roles 返回空数组，严禁硬编。'
        : "本站已有资料：\n{$metaText}\n请先判断这些资料与片名是否为同一部作品；若年份等关键信息与你的判断冲突，视为不是同一部作品，把 work.ambiguous 设为 true，roles 返回空数组，严禁硬编。";

    $systemPrompt = <<<SYS
你是资深影视资料编辑。请根据影片名称，整理主要角色及饰演演员。
只输出严格 JSON，不要任何 Markdown、代码块标记或解释文字：
{"work":{"title":"片名","year":"4位年份，不确定留空","type":"电影/电视剧/动画","ambiguous":false},"roles":[{"name":"角色名","intro":"角色介绍","actor":"饰演演员"}]}
0. 作品识别：{$identifyTip}
要求：
1. name 必填；intro 为 100-500 字纯文本角色介绍，最多 500 字，不要 HTML。
2. actor 为饰演该角色的演员姓名，不确定时填空字符串。
3. 最多 30 个角色，按重要程度排序；总字数控制在 5000 字以内。
4. 严禁编造。
SYS;

    $messages = array(
        array('role' => 'system', 'content' => $systemPrompt),
        array('role' => 'user',   'content' => "请整理以下影片的主要角色：《{$videoName}》"),
    );

    $result = deepseek_chat_json($messages, 0.2, 240, 8000, 'role');
    if(!$result['ok']) return $result;

    $data = $result['data'];
    $list = isset($data['roles']) && is_array($data['roles']) ? $data['roles'] : array();

    // 作品不一致时直接返回空，避免写入别的影视剧的角色
    $ref = isset($data['work']) && is_array($data['work']) ? $data['work'] : array();
    $aiActors = array();
    foreach($list as $one)
    {
        if(is_array($one) && isset($one['actor'])) $aiActors[] = $one['actor'];
    }
    if(deepseek_work_mismatch($ref, $meta, implode(',', $aiActors)))
    {
        return array('ok'=>true, 'roles'=>array(), 'mismatch'=>true, 'ref'=>$ref);
    }
    $out = array();
    foreach($list as $item)
    {
        if(!is_array($item)) continue;
        $name = deepseek_plain_line(isset($item['name']) ? $item['name'] : '', 80);
        // 角色名为“未知/暂无…”等占位内容时整条丢弃
        if($name === '' || deepseek_is_placeholder($name, 40)) continue;
        $intro = deepseek_plain_text(isset($item['intro']) ? $item['intro'] : '', 500);
        if(deepseek_is_placeholder($intro, 120)) $intro = '';
        $actor = deepseek_plain_line(isset($item['actor']) ? $item['actor'] : '', 50);
        if(deepseek_is_placeholder($actor, 40)) $actor = '';
        $out[$name] = array('name'=>$name, 'intro'=>$intro, 'actor'=>$actor);
        if(count($out) >= 30) break;
    }
    return array('ok'=>true, 'roles'=>array_values($out));
}

/**
 * 批量处理多条影片名称
 *
 * @param array $videoNames ['流浪地球', '盗梦空间', ...]
 * @return array
 */
function deepseek_fetch_video_batch($videoNames)
{
    if(!is_array($videoNames)) return array();
    $out = array();
    foreach($videoNames as $i=>$name)
    {
        $out[$i] = deepseek_fetch_video($name);
        usleep(200000);
    }
    return $out;
}

/**
 * AI 影片推荐：根据访客需求，从本站候选片单中挑选影片
 *
 * @param string $question   访客输入的需求，如“推荐几部科幻片”
 * @param array  $candidates 候选片单，每项含 id/name/year/area/genre/douban/note/director/actor
 * @param array  $history    最近几轮对话 [['role'=>'user'|'assistant','content'=>'...'], ...]
 * @param string $siteName   网站名称
 * @param array  $hotTitles  近期热门片名，仅作推荐风格参考
 * @return array ['ok'=>true,'reply'=>'...','movies'=>[['id'=>..,'reason'=>'..'], ...]]
 */
function deepseek_recommend_movies($question, $candidates, $history = array(), $siteName = '', $hotTitles = array())
{
    $question = trim($question);
    if($question === '')
    {
        return array('ok'=>false, 'error'=>'请输入您想看的内容');
    }
    if(!is_array($candidates) || count($candidates) === 0)
    {
        return array('ok'=>true, 'reply'=>'片库里暂时没有找到合适的影片，换个说法再试试吧。', 'movies'=>array());
    }

    $siteName = trim($siteName) !== '' ? trim($siteName) : '本站';

    $systemPrompt = <<<SYS
你是「{$siteName}」网站的 AI 影片推荐官，负责根据访客的喜好从系统提供的候选片单中挑选影片。

规则：
1. 只能推荐候选片单中真实存在的影片，严禁编造片单之外的片名或 ID。
2. 综合考虑类型、地区、年份、导演、演员、心情和观看场景，挑选最匹配的影片。
3. 推荐 3-5 部；如果候选片单里确实没有合适的，就诚实说明，movies 返回空数组。
4. reply 使用自然、热情的中文口语，60-140 字，简单说明推荐思路；每次的措辞、开头和推荐词都要随机多变，避免固定套话；不要分点、不要 Markdown、不要表情符号。
5. 每部影片的 reason 用 15-35 字说明为什么推荐给这位访客。

只输出严格 JSON（不要代码块、不要多余文字）：
{"reply":"整体推荐语","movies":[{"id":123,"reason":"推荐理由"}]}
SYS;

    // 组装候选片单文本
    $lines = array();
    foreach($candidates as $c)
    {
        $id = intval(isset($c['id']) ? $c['id'] : 0);
        $name = trim(isset($c['name']) ? $c['name'] : '');
        if($id <= 0 || $name === '') continue;

        $year   = intval(isset($c['year']) ? $c['year'] : 0);
        $area   = trim(isset($c['area']) ? $c['area'] : '');
        $genre  = trim(isset($c['genre']) ? $c['genre'] : '');
        $note   = trim(isset($c['note']) ? $c['note'] : '');
        $douban = floatval(isset($c['douban']) ? $c['douban'] : 0);
        $people = trim((isset($c['director']) ? $c['director'] : '').','.(isset($c['actor']) ? $c['actor'] : ''), ',');

        $lines[] = $id.'|'.mb_substr($name, 0, 40, 'UTF-8')
            .'|'.($year > 0 ? $year : '')
            .'|'.mb_substr($area, 0, 20, 'UTF-8')
            .'|'.mb_substr($genre, 0, 30, 'UTF-8')
            .'|'.($douban > 0 ? $douban : '')
            .'|'.mb_substr($note, 0, 16, 'UTF-8')
            .'|'.mb_substr($people, 0, 24, 'UTF-8');
    }

    $messages = array(
        array('role' => 'system', 'content' => $systemPrompt),
    );

    // 最近对话上下文（最多 6 条）
    if(is_array($history))
    {
        $history = array_slice($history, -6);
        foreach($history as $h)
        {
            if(!is_array($h)) continue;
            $role = isset($h['role']) ? $h['role'] : '';
            $content = isset($h['content']) ? trim($h['content']) : '';
            if(($role === 'user' || $role === 'assistant') && $content !== '')
            {
                $messages[] = array('role' => $role, 'content' => mb_substr($content, 0, 300, 'UTF-8'));
            }
        }
    }

    $hotText = '';
    if(is_array($hotTitles) && count($hotTitles) > 0)
    {
        $names = array();
        foreach(array_slice($hotTitles, 0, 8) as $t)
        {
            $t = trim((string)$t);
            if($t !== '') $names[] = $t;
        }
        if($names)
        {
            $hotText = "\n平台近期热门参考（仅作风格参考，严禁推荐候选片单之外的作品）：".implode('、', $names)."\n";
        }
    }

    $messages[] = array(
        'role' => 'user',
        'content' => "访客需求：{$question}\n{$hotText}\n候选片单（id|片名|年份|地区|类型|豆瓣|备注|导演演员）：\n".implode("\n", $lines)."\n\n请根据以上候选片单，严格按 JSON 格式输出。",
    );

    $result = deepseek_chat($messages, 0.85, true, 120, 4000, 'recommend');
    if(!$result['ok']) return $result;

    $raw = trim($result['content']);
    $jsonStr = deepseek_extract_json($raw);
    $data = $jsonStr !== null ? json_decode($jsonStr, true) : null;

    // 模型未按 JSON 返回：把原文作为推荐语兜底
    if(!is_array($data))
    {
        $fallback = trim(preg_replace('/^```[a-zA-Z]*\s*|\s*```$/', '', $raw));
        return array('ok'=>true, 'reply'=>mb_substr($fallback, 0, 600, 'UTF-8'), 'movies'=>array());
    }

    $reply = isset($data['reply']) && is_string($data['reply']) ? trim($data['reply']) : '';
    if($reply === '') $reply = '根据你的需求，为你挑选了这几部影片：';

    $valid = array();
    foreach($candidates as $c)
    {
        if(isset($c['id'])) $valid[intval($c['id'])] = $c;
    }

    $movies = array();
    $used = array();
    $list = isset($data['movies']) && is_array($data['movies']) ? $data['movies'] : array();
    foreach($list as $m)
    {
        if(!is_array($m)) continue;
        $id = intval(isset($m['id']) ? $m['id'] : 0);
        if($id <= 0 || !isset($valid[$id]) || isset($used[$id])) continue;
        $used[$id] = 1;
        $item = $valid[$id];
        $item['reason'] = isset($m['reason']) && is_string($m['reason'])
            ? mb_substr(trim($m['reason']), 0, 80, 'UTF-8')
            : '';
        $movies[] = $item;
        if(count($movies) >= 5) break;
    }

    return array('ok'=>true, 'reply'=>mb_substr($reply, 0, 600, 'UTF-8'), 'movies'=>$movies);
}

/**
 * AI 根据访客需求给出匹配片名（站内关键词无结果时兜底）
 *
 * @param string $question 访客需求
 * @param string $siteName 网站名称
 * @param int    $count    期望数量
 * @return array ['ok'=>true,'titles'=>['片名1','片名2',...]]
 */
function deepseek_suggest_titles($question, $siteName = '', $count = 10)
{
    $count = max(5, min(15, intval($count)));
    $siteName = trim($siteName) !== '' ? trim($siteName) : '本站';

    $messages = array(
        array(
            'role' => 'system',
            'content' => "你是「{$siteName}」的影视推荐助手。根据访客需求列出最匹配的影视作品片名，只输出严格 JSON，不要代码块，不要多余文字。",
        ),
        array(
            'role' => 'user',
            'content' => "访客需求：{$question}\n请列出 {$count} 部最匹配的影视作品片名，电影和剧集均可。\n"
                ."输出格式：{\"titles\":[\"片名1\",\"片名2\"]}\n片名不要加书名号。",
        ),
    );

    $result = deepseek_chat($messages, 0.5, true, 120, 4000, 'suggest');
    if(!$result['ok']) return $result;

    $jsonStr = deepseek_extract_json(trim($result['content']));
    $data = $jsonStr !== null ? json_decode($jsonStr, true) : null;
    if(!is_array($data) || !isset($data['titles']) || !is_array($data['titles']))
    {
        return array('ok'=>false, 'error'=>'AI 返回的片名解析失败');
    }

    $titles = array();
    foreach($data['titles'] as $t)
    {
        if(!is_string($t)) continue;

        $t = trim($t, "《》“”\"' ");
        if($t === '' || mb_strlen($t, 'UTF-8') > 40) continue;
        if(!in_array($t, $titles)) $titles[] = $t;
        if(count($titles) >= $count) break;
    }

    if(count($titles) === 0)
    {
        return array('ok'=>false, 'error'=>'AI 未返回片名');
    }

    return array('ok'=>true, 'titles'=>$titles);
}

/**
 * AI 获取近期热门影视资源
 *
 * @param string $siteName 网站名称
 * @param int    $count    期望数量
 * @return array ['ok'=>true,'items'=>[['title'=>'..','type'=>'..','reason'=>'..'], ...]]
 */
function deepseek_hot_movies($siteName = '', $count = 12)
{
    $count = max(6, min(20, intval($count)));
    $siteName = trim($siteName) !== '' ? trim($siteName) : '本站';

    $messages = array(
        array(
            'role' => 'system',
            'content' => "你是「{$siteName}」的影视趋势助手，负责整理近期热度较高的电影、剧集和动画。只输出严格 JSON，不要代码块，不要多余文字。",
        ),
        array(
            'role' => 'user',
            'content' => "请列出最近一两年（尽量接近当前时间）讨论度和热度较高的影视作品 {$count} 部，覆盖电影、剧集、动画，避免重复。\n"
                ."输出格式：{\"items\":[{\"title\":\"片名\",\"type\":\"电影/剧集/动画\",\"reason\":\"一句话热度说明\"}]}\n"
                ."片名不要加书名号，reason 不超过 30 字。",
        ),
    );

    $result = deepseek_chat($messages, 0.6, true, 120, 4000, 'hot');
    if(!$result['ok']) return $result;

    $jsonStr = deepseek_extract_json(trim($result['content']));
    $data = $jsonStr !== null ? json_decode($jsonStr, true) : null;
    if(!is_array($data) || !isset($data['items']) || !is_array($data['items']))
    {
        return array('ok'=>false, 'error'=>'AI 返回的热门影视内容解析失败');
    }

    $types = array('电影', '剧集', '电视剧', '动画', '综艺', '纪录片');
    $items = array();
    $seen = array();
    foreach($data['items'] as $it)
    {
        if(!is_array($it)) continue;

        $title = isset($it['title']) ? trim($it['title']) : '';
        $title = trim($title, "《》“”\"' ");
        if($title === '' || mb_strlen($title, 'UTF-8') > 40 || isset($seen[$title])) continue;
        $seen[$title] = 1;

        $type = isset($it['type']) ? trim($it['type']) : '影视';
        if(!in_array($type, $types)) $type = '影视';
        $reason = isset($it['reason']) ? mb_substr(trim($it['reason']), 0, 50, 'UTF-8') : '';

        $items[] = array('title'=>$title, 'type'=>$type, 'reason'=>$reason);
        if(count($items) >= $count) break;
    }

    if(count($items) === 0)
    {
        return array('ok'=>false, 'error'=>'AI 未返回热门影视资源');
    }

    return array('ok'=>true, 'items'=>$items);
}

/**
 * AI 内容合规审查：判断一段用户提交内容是否违规
 *
 * @param string $text      待审查内容
 * @param string $typeLabel 内容类型（留言/视频评论/新闻评论/弹幕/报错）
 * @return array ['ok'=>true,'bad'=>0|1,'category'=>'','level'=>0-3,'reason'=>''] 或 ['ok'=>false,'error'=>'']
 */
function deepseek_censor_text($text, $typeLabel = '用户内容')
{
    $text = trim($text);
    if($text === '')
    {
        return array('ok'=>true, 'bad'=>0, 'category'=>'', 'level'=>0, 'reason'=>'空内容');
    }
    $text = mb_substr($text, 0, 800, 'UTF-8');

    $systemPrompt = <<<'SYS'
你是专业的网络内容合规审核员，负责审核用户提交到中文影视网站的内容（留言、评论、弹幕、报错反馈）。
请判断内容是否违反中国大陆网络内容管理规定，重点识别以下违规类型：
- 色情低俗：性描写、色情暗示、招嫖、低俗擦边
- 暴力恐怖：血腥暴力、恐怖主义、极端主义、虐待、自残
- 政治敏感：攻击国家领导人、分裂国家、煽动颠覆、敏感政治事件
- 违法犯罪：毒品、赌博、诈骗、买卖违禁品、传授犯罪方法
- 辱骂攻击：人身攻击、地域歧视、侮辱谩骂
- 广告垃圾：赌博/色情/诈骗类广告、无意义刷屏引流
- 其他违规

正常讨论剧情、演员、画面，或提交播放报错反馈等，均属于合规内容，不要误判。
只输出严格 JSON，不要代码块，不要多余文字，格式：
{"violation":true或false,"category":"违规类型（合规时为空字符串）","level":1到3的整数（1轻微 2一般 3严重，合规时为0）,"reason":"不超过50字的简要判定理由"}
SYS;

    $messages = array(
        array('role'=>'system', 'content'=>$systemPrompt),
        array('role'=>'user',   'content'=>"内容类型：{$typeLabel}\n待审核内容：\n{$text}"),
    );

    $result = deepseek_chat($messages, 0.1, true, 60, 2500, 'censor');
    if(!$result['ok']) return $result;

    $jsonStr = deepseek_extract_json(trim($result['content']));
    $data = $jsonStr !== null ? json_decode($jsonStr, true) : null;
    if(!is_array($data))
    {
        return array('ok'=>false, 'error'=>'AI 返回非合法 JSON: '.$result['content']);
    }

    $violation = false;
    if(isset($data['violation']))
    {
        $v = $data['violation'];
        if($v === true || $v === 1 || $v === '1') $violation = true;
        elseif(is_string($v) && strtolower(trim($v)) === 'true') $violation = true;
    }

    $categories = array('色情低俗','暴力恐怖','政治敏感','违法犯罪','辱骂攻击','广告垃圾','其他违规');
    $category = isset($data['category']) && is_string($data['category']) ? trim($data['category']) : '';
    if(!$violation) $category = '';
    elseif(!in_array($category, $categories)) $category = '其他违规';

    $level = isset($data['level']) ? intval($data['level']) : 0;
    $level = $violation ? max(1, min(3, $level > 0 ? $level : 1)) : 0;

    $reason = isset($data['reason']) && is_string($data['reason']) ? mb_substr(trim($data['reason']), 0, 80, 'UTF-8') : '';

    return array(
        'ok'       => true,
        'bad'      => $violation ? 1 : 0,
        'category' => $category,
        'level'    => $level,
        'reason'   => $reason,
    );
}

/**
 * 批量合规审查（一次请求审查多条内容，减少往返次数与提示词重复开销）
 *
 * @param array $items 每项 array('rid'=>int, 'text'=>string, 'type'=>string)
 * @return array array('ok'=>bool, 'results'=>array(rid=>array('bad','category','level')), 'error'=>string)
 */
function deepseek_censor_batch($items)
{
    $results = array();
    $valid = array();

    foreach($items as $it)
    {
        $rid = isset($it['rid']) ? intval($it['rid']) : 0;
        if($rid <= 0) continue;
        $text = isset($it['text']) ? trim($it['text']) : '';
        if($text === '')
        {
            $results[$rid] = array('bad'=>0, 'category'=>'', 'level'=>0);
            continue;
        }
        $valid[] = array(
            'rid'  => $rid,
            'text' => mb_substr($text, 0, 400, 'UTF-8'),
            'type' => isset($it['type']) && $it['type'] !== '' ? $it['type'] : '用户内容',
        );
    }

    if(empty($valid)) return array('ok'=>true, 'results'=>$results);

    $lines = array();
    foreach($valid as $i => $v)
    {
        $lines[] = ($i + 1).'. [id='.$v['rid'].'] 类型：'.$v['type'].' 内容：'.$v['text'];
    }

    $systemPrompt = <<<'SYS'
你是专业的网络内容合规审核员，负责审核用户提交到中文影视网站的内容（留言、评论、弹幕、报错反馈）。
请判断内容是否违反中国大陆网络内容管理规定，重点识别以下违规类型：
- 色情低俗：性描写、色情暗示、招嫖、低俗擦边
- 暴力恐怖：血腥暴力、恐怖主义、极端主义、虐待、自残
- 政治敏感：攻击国家领导人、分裂国家、煽动颠覆、敏感政治事件
- 违法犯罪：毒品、赌博、诈骗、买卖违禁品、传授犯罪方法
- 辱骂攻击：人身攻击、地域歧视、侮辱谩骂
- 广告垃圾：赌博/色情/诈骗类广告、无意义刷屏引流
- 其他违规

正常讨论剧情、演员、画面，或提交播放报错反馈等，均属于合规内容，不要误判。
请逐条判断。只输出严格 JSON 数组，不要代码块，不要多余文字，格式：
[{"id":1,"violation":true或false,"category":"违规类型（合规时为空字符串）","level":1到3的整数（1轻微 2一般 3严重，合规时为0）}]
其中 id 必须原样使用输入中给出的 id，且每条输入都要有对应输出。
SYS;

    $messages = array(
        array('role'=>'system', 'content'=>$systemPrompt),
        array('role'=>'user',   'content'=>"待审核内容（共 ".count($valid)." 条）：\n".implode("\n", $lines)),
    );

    $result = deepseek_chat($messages, 0.1, true, 60, 2500, 'censor');
    if(!$result['ok']) return array('ok'=>false, 'error'=>$result['error'], 'results'=>$results);

    $jsonStr = deepseek_extract_json(trim($result['content']));
    $data = $jsonStr !== null ? json_decode($jsonStr, true) : null;
    if(!is_array($data))
    {
        return array('ok'=>false, 'error'=>'AI 返回非合法 JSON', 'results'=>$results);
    }
    if(isset($data['results']) && is_array($data['results'])) $data = $data['results'];
    if(isset($data['id'])) $data = array($data);

    $categories = array('色情低俗','暴力恐怖','政治敏感','违法犯罪','辱骂攻击','广告垃圾','其他违规');
    $byId = array();
    foreach($data as $row)
    {
        if(!is_array($row) || !isset($row['id'])) continue;
        $rid = intval($row['id']);
        if($rid <= 0) continue;

        $violation = false;
        if(isset($row['violation']))
        {
            $v = $row['violation'];
            if($v === true || $v === 1 || $v === '1') $violation = true;
            elseif(is_string($v) && strtolower(trim($v)) === 'true') $violation = true;
        }

        $category = isset($row['category']) && is_string($row['category']) ? trim($row['category']) : '';
        if(!$violation) $category = '';
        elseif(!in_array($category, $categories, true)) $category = '其他违规';

        $level = isset($row['level']) ? intval($row['level']) : 0;
        $level = $violation ? max(1, min(3, $level > 0 ? $level : 1)) : 0;

        $byId[$rid] = array('bad'=>$violation ? 1 : 0, 'category'=>$category, 'level'=>$level);
    }

    foreach($valid as $v)
    {
        if(isset($byId[$v['rid']])) $results[$v['rid']] = $byId[$v['rid']];
    }

    return array('ok'=>true, 'results'=>$results);
}

/**
 * 批量补全演职人员资料（一次请求处理多人，输出全部字段 + 约300字简介）
 *
 * @param array $items 每项 array('cid'=>int, 'name'=>string)
 * @param int   $type  1=演员 2=导演
 * @return array ['ok'=>bool, 'results'=>array(cid=>array('ename','sex','area','birthday','intro')), 'error'=>string]
 */
function deepseek_fill_credits_batch($items, $type = 1)
{
    $typeLabel = (intval($type) === 2) ? '导演' : '演员';

    $valid = array();
    foreach($items as $it)
    {
        $cid = isset($it['cid']) ? intval($it['cid']) : 0;
        $name = isset($it['name']) ? trim($it['name']) : '';
        if($cid <= 0 || $name === '') continue;
        $valid[] = array('cid'=>$cid, 'name'=>mb_substr($name, 0, 50, 'UTF-8'));
    }
    if(empty($valid)) return array('ok'=>true, 'results'=>array());

    $lines = array();
    foreach($valid as $i => $v)
    {
        $lines[] = ($i + 1).'. [id='.$v['cid'].'] 姓名：'.$v['name'];
    }

    $systemPrompt = <<<'SYS'
你是中文影视资料数据库的资料整理助手。请根据演职人员的姓名和类型，补全其公开资料。
只输出严格 JSON 数组，不要代码块，不要多余文字，格式：
[{"id":1,"ename":"英文名或罗马音（无则空字符串）","sex":"男或女（不确定为空字符串）","area":"地区，如 中国内地 / 中国香港 / 美国（不确定为空字符串）","birthday":"YYYY-MM-DD（只有年份或不确定时为空字符串）","intro":"260到340字的中文人物简介"}]
要求：
- id 必须原样使用输入中给出的 id，每条输入都要有对应输出
- 严禁编造：不确定的字段一律留空字符串
- intro 基于公开可确认的信息（出道经历、代表作、奖项、表演风格等），不得虚构作品或荣誉
- 同名人物可能存在多个，请按给定类型（演员/导演）判断
- 若该人物公开资料确实很少，如实说明“公开资料较少”，只写可确认内容，长度可少于 260 字
SYS;

    $messages = array(
        array('role'=>'system', 'content'=>$systemPrompt),
        array('role'=>'user',   'content'=>"类型：{$typeLabel}\n待补全名单（共 ".count($valid)." 人）：\n".implode("\n", $lines)),
    );

    $result = deepseek_chat($messages, 0.3, true, 120, 4000, 'credits');
    if(!$result['ok']) return array('ok'=>false, 'error'=>$result['error'], 'results'=>array());

    $jsonStr = deepseek_extract_json(trim($result['content']));
    $data = $jsonStr !== null ? json_decode($jsonStr, true) : null;
    if(!is_array($data)) return array('ok'=>false, 'error'=>'AI 返回非合法 JSON', 'results'=>array());
    if(isset($data['results']) && is_array($data['results'])) $data = $data['results'];

    $results = array();
    foreach($data as $row)
    {
        if(!is_array($row) || !isset($row['id'])) continue;
        $cid = intval($row['id']);
        if($cid <= 0) continue;

        $ename = isset($row['ename']) && is_string($row['ename']) ? trim($row['ename']) : '';
        $ename = mb_substr($ename, 0, 80, 'UTF-8');
        if(deepseek_is_placeholder($ename, 60)) $ename = '';

        $sex = 0;
        if(isset($row['sex']) && is_string($row['sex']))
        {
            $s = trim($row['sex']);
            if($s === '男') $sex = 1;
            elseif($s === '女') $sex = 2;
        }

        $area = isset($row['area']) && is_string($row['area']) ? trim($row['area']) : '';
        $area = mb_substr($area, 0, 30, 'UTF-8');
        if(deepseek_is_placeholder($area, 40)) $area = '';

        $birthday = isset($row['birthday']) && is_string($row['birthday']) ? trim($row['birthday']) : '';
        if(!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $birthday, $m) || !checkdate(intval($m[2]), intval($m[3]), intval($m[1])))
        {
            $birthday = '';
        }

        $intro = isset($row['intro']) && is_string($row['intro']) ? trim($row['intro']) : '';
        $intro = mb_substr($intro, 0, 1000, 'UTF-8');
        if(deepseek_is_placeholder($intro, 120)) $intro = '';

        $results[$cid] = array(
            'ename'    => $ename,
            'sex'      => $sex,
            'area'     => $area,
            'birthday' => $birthday,
            'intro'    => $intro,
        );
    }

    return array('ok'=>true, 'results'=>$results);
}

/**
 * 通用 HTTP GET（演职人员头像抓取用，带 DNS 受限兜底）
 */
function credits_http_get($url, $timeout = 10, $referer = '')
{
    $ch = curl_init();
    curl_setopt_array($ch, array(
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => intval($timeout),
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36',
        CURLOPT_HTTPHEADER     => array('Accept-Language: zh-CN,zh;q=0.9'),
    ));
    if($referer !== '') curl_setopt($ch, CURLOPT_REFERER, $referer);

    $parts  = parse_url($url);
    $host   = isset($parts['host']) ? $parts['host'] : '';
    $scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : 'https';
    $port   = isset($parts['port']) ? intval($parts['port']) : ($scheme === 'https' ? 443 : 80);
    if($host !== '')
    {
        $resolve = deepseek_curl_resolve_option($host, $port);
        if(!empty($resolve)) curl_setopt($ch, CURLOPT_RESOLVE, $resolve);
    }

    $body = curl_exec($ch);
    $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
    if($body === false || $code < 200 || $code >= 300)
    {
        return array('ok'=>false, 'code'=>$code, 'body'=>'');
    }
    return array('ok'=>true, 'code'=>$code, 'body'=>$body);
}

/**
 * TMDB 人物搜索（api.tmdb.org 在部分地区可直连，api.themoviedb.org 作为备用域名）
 */
function credits_tmdb_candidates($name)
{
    $cfg = deepseek_load_config();
    if($cfg['open'] !== 'on') return array();
    $key = isset($cfg['tmdb_key']) ? trim($cfg['tmdb_key']) : '';
    if($key === '' || trim($name) === '') return array();

    $query = urlencode(trim($name));
    $bases = array('https://api.tmdb.org/3', 'https://api.themoviedb.org/3');
    foreach($bases as $base)
    {
        $url = $base.'/search/person?api_key='.urlencode($key).'&language=zh-CN&query='.$query;
        $r = credits_http_get($url, 8);
        if(!$r['ok']) continue;
        $data = json_decode($r['body'], true);
        if(!is_array($data) || !isset($data['results']) || !is_array($data['results'])) continue;
        return $data['results'];
    }
    return array();
}

/**
 * 从 TMDB 候选中挑选最匹配的人（同名/英文名/职业/热度综合打分）
 */
function credits_pick_tmdb_candidate($results, $name, $ename, $type)
{
    $wantDept = (intval($type) === 2) ? 'Directing' : 'Acting';
    $best = null;
    $bestScore = -1;
    foreach($results as $p)
    {
        if(!is_array($p) || empty($p['profile_path'])) continue;
        $score = 0;
        $pname = isset($p['name']) ? trim($p['name']) : '';
        $orig  = isset($p['original_name']) ? trim($p['original_name']) : '';
        if($pname === $name) $score += 50;
        if($ename !== '')
        {
            if($orig !== '' && strcasecmp($orig, $ename) === 0) $score += 40;
            if(!empty($p['also_known_as']) && is_array($p['also_known_as']))
            {
                foreach($p['also_known_as'] as $aka)
                {
                    if(strcasecmp(trim($aka), $ename) === 0){ $score += 20; break; }
                }
            }
        }
        $dept = isset($p['known_for_department']) ? $p['known_for_department'] : '';
        if($dept === $wantDept) $score += 20;
        $score += intval(min(10, isset($p['popularity']) ? $p['popularity'] : 0));
        if($score > $bestScore){ $bestScore = $score; $best = $p; }
    }
    return ($best !== null && $bestScore >= 50) ? $best : null;
}

/**
 * 下载头像并压缩到 200px，保存到 uploads/credits/年月/，返回相对路径
 */
function credits_download_pic($url, $cid, $referer = '')
{
    $r = credits_http_get($url, 20, $referer);
    if(!$r['ok'] || strlen($r['body']) < 4000) return '';

    $tmp = tempnam(sys_get_temp_dir(), 'creditpic');
    if($tmp === false) return '';
    file_put_contents($tmp, $r['body']);
    $info = @getimagesize($tmp);
    $size = @filesize($tmp);
    if(!$info || empty($info[0]) || empty($info[1]) || $info[0] < 120 || $info[1] < 120 || $size > 8 * 1024 * 1024)
    {
        @unlink($tmp);
        return '';
    }

    $src = @imagecreatefromstring(file_get_contents($tmp));
    @unlink($tmp);
    if(!$src) return '';

    $w = $info[0];
    $h = $info[1];
    $scale = 200 / max($w, $h);
    if($scale > 1) $scale = 1;
    $nw = max(1, (int)round($w * $scale));
    $nh = max(1, (int)round($h * $scale));
    $dst = imagecreatetruecolor($nw, $nh);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

    $rel = 'uploads/credits/'.date('Ym').'/';
    $dir = dirname(__FILE__).'/../'.$rel;
    if(!is_dir($dir)) @mkdir($dir, 0777, true);

    $saved = false;
    $relPath = '';
    if(is_dir($dir))
    {
        $fn = 'credits_'.intval($cid).'_'.substr(md5(uniqid('', true)), 0, 8).'.jpg';
        $saved = @imagejpeg($dst, $dir.$fn, 88);
        if($saved) $relPath = $rel.$fn;
    }
    if($saved)
    {
        require_once(dirname(__FILE__).'/oss/bootstrap.php');
        $stored = SeaUploadService::storeLocalFile($dir.$fn, $relPath);
        $relPath = $stored['url'];
    }
    return $saved ? $relPath : '';
}

/**
 * 360 图片搜索（TMDB 未命中时的兜底来源，按“姓名 + 演员/导演”检索）
 */
function credits_so_pic_url($name, $type)
{
    $name = trim($name);
    if($name === '') return '';
    $kw = $name.' '.(intval($type) === 2 ? '导演' : '演员');
    $url = 'https://image.so.com/j?q='.urlencode($kw).'&src=srp&sn=0&pn=10';
    $r = credits_http_get($url, 8, 'https://image.so.com/');
    if(!$r['ok']) return '';

    $data = json_decode($r['body'], true);
    if(!is_array($data) || empty($data['list']) || !is_array($data['list'])) return '';

    foreach($data['list'] as $it)
    {
        if(!is_array($it)) continue;
        $img = isset($it['img']) ? trim($it['img']) : '';
        if($img === '' || stripos($img, 'http') !== 0) continue;
        $w = isset($it['width']) ? intval($it['width']) : 0;
        $h = isset($it['height']) ? intval($it['height']) : 0;
        if($w < 300 || $h < 300) continue;
        $title = isset($it['title']) ? $it['title'] : '';
        if($title !== '' && mb_strpos($title, $name, 0, 'UTF-8') === false) continue;
        return $img;
    }
    return '';
}

/**
 * 获取演职人员头像：TMDB 优先，360 图片搜索兜底；成功返回本地相对路径，失败返回空字符串
 */
function credits_fetch_pic($cid, $name, $ename, $type)
{
    $cfg = deepseek_load_config();
    if($cfg['open'] !== 'on') return '';
    $cid  = intval($cid);
    $name = trim($name);
    if($cid <= 0 || $name === '') return '';

    $cands = credits_tmdb_candidates($name);
    if(!empty($cands))
    {
        $pick = credits_pick_tmdb_candidate($cands, $name, trim((string)$ename), $type);
        if($pick)
        {
            $path = credits_download_pic('https://image.tmdb.org/t/p/w300'.$pick['profile_path'], $cid);
            if($path !== '') return $path;
        }
    }

    $so = credits_so_pic_url($name, $type);
    if($so !== '')
    {
        $path = credits_download_pic($so, $cid, 'https://image.so.com/');
        if($path !== '') return $path;
    }
    return '';
}

/**
 * TMDB API（未配置返回空字符串）
 */
function ai_tmdb_key()
{
    $cfg = deepseek_load_config();
    if($cfg['open'] !== 'on') return '';
    return isset($cfg['tmdb_key']) ? trim($cfg['tmdb_key']) : '';
}

/**
 * TMDB GET 请求（双域名兜底）
 *
 * @param string $path   如 /search/movie
 * @param array  $params 查询参数
 * @return array|null
 */
function ai_tmdb_get($path, $params = array())
{
    $key = ai_tmdb_key();
    if($key === '') return null;

    $params['api_key'] = $key;
    $qs = http_build_query($params);

    foreach(array('https://api.tmdb.org/3', 'https://api.themoviedb.org/3') as $base)
    {
        $r = credits_http_get($base.$path.'?'.$qs, 12);
        if(!$r['ok']) continue;
        $data = json_decode($r['body'], true);
        if(is_array($data)) return $data;
    }
    return null;
}

/**
 * 标题归一化：去空格与常见标点，便于同名比较
 */
function ai_tmdb_norm_title($s)
{
    $s = mb_strtolower(trim((string)$s), 'UTF-8');
    $s = preg_replace('/[\s\x{3000}·・:：,，.。!！?？\-—_（）()【】\[\]《》"“”\'’]+/u', '', $s);
    return $s;
}

/**
 * 计算 TMDB 搜索结果与目标影片的匹配分，-1 表示完全不相关
 */
function ai_tmdb_title_score($title, $orig, $name, $year, $date, $popularity, $voteCount)
{
    $nt = ai_tmdb_norm_title($title);
    $no = ai_tmdb_norm_title($orig);
    $nq = ai_tmdb_norm_title($name);
    if($nq === '') return -1;

    $score = -1;
    if($nt === $nq || ($no !== '' && $no === $nq))
    {
        $score = 100;
    }
    elseif($nt !== '' && (mb_strpos($nt, $nq, 0, 'UTF-8') !== false || mb_strpos($nq, $nt, 0, 'UTF-8') !== false))
    {
        $score = 60;
    }
    elseif($no !== '' && (mb_strpos($no, $nq, 0, 'UTF-8') !== false || mb_strpos($nq, $no, 0, 'UTF-8') !== false))
    {
        $score = 50;
    }
    if($score < 0) return -1;

    $y  = intval(substr((string)$date, 0, 4));
    $ly = intval($year);
    if($ly > 0 && $y > 0)
    {
        $diff = abs($y - $ly);
        if($diff === 0)      $score += 50;
        elseif($diff === 1)  $score += 15;
        else                 $score -= min(60, $diff * 10);
    }

    $score += min(10, intval($popularity));
    $score += min(10, intval($voteCount) / 100);
    return $score;
}

/**
 * 在 TMDB 中查找影片（电影 / 剧集），返回最佳候选
 *
 * @return array|null ['media_type'=>'movie'|'tv','id'=>int,'row'=>array,'score'=>int,'year'=>int]
 */
function ai_tmdb_find($name, $meta = array())
{
    $prep = ai_prepare_video_input($name, $meta);
    $name = $prep['title'];
    $meta = $prep['meta'];
    if($name === '' || ai_tmdb_key() === '') return null;

    $year    = isset($meta['year']) ? intval($meta['year']) : 0;
    $totalEp = isset($meta['episodes']) ? intval($meta['episodes']) : 0;

    $queries = array($name);
    $compact = preg_replace('/\s+/u', '', $name);
    if($compact !== '' && $compact !== $name) $queries[] = $compact;
    if(isset($prep['query']['variants']) && is_array($prep['query']['variants']))
    {
        foreach($prep['query']['variants'] as $v)
        {
            if($v !== '' && !in_array($v, $queries, true)) $queries[] = $v;
        }
    }
    $queries = array_values(array_unique($queries));

    $best = null;
    $bestScore = -1;

    foreach($queries as $q)
    {
        $base = array('query'=>$q, 'language'=>'zh-CN', 'include_adult'=>'false');

        $movieParams = $base;
        if($year > 0) $movieParams['year'] = $year;
        $movie = ai_tmdb_get('/search/movie', $movieParams);
        if($year > 0 && (empty($movie['results']) || !is_array($movie['results'])))
        {
            $movie = ai_tmdb_get('/search/movie', $base);
        }

        $tvParams = $base;
        if($year > 0) $tvParams['first_air_date_year'] = $year;
        $tv = ai_tmdb_get('/search/tv', $tvParams);
        if($year > 0 && (empty($tv['results']) || !is_array($tv['results'])))
        {
            $tv = ai_tmdb_get('/search/tv', $base);
        }

        foreach(array('movie'=>$movie, 'tv'=>$tv) as $type=>$res)
        {
            if(!isset($res['results']) || !is_array($res['results'])) continue;

            foreach($res['results'] as $row)
            {
                if(!is_array($row) || empty($row['id'])) continue;

                $title = ($type === 'movie') ? (isset($row['title']) ? $row['title'] : '') : (isset($row['name']) ? $row['name'] : '');
                $orig  = ($type === 'movie') ? (isset($row['original_title']) ? $row['original_title'] : '') : (isset($row['original_name']) ? $row['original_name'] : '');
                $date  = ($type === 'movie') ? (isset($row['release_date']) ? $row['release_date'] : '') : (isset($row['first_air_date']) ? $row['first_air_date'] : '');

                $score = ai_tmdb_title_score(
                    $title, $orig, $name, $year, $date,
                    isset($row['popularity']) ? $row['popularity'] : 0,
                    isset($row['vote_count']) ? $row['vote_count'] : 0
                );
                if($score < 0) continue;

                // 站内集数 >1 时优先剧集；单集（电影）优先电影
                if($totalEp > 1 && $type === 'tv') $score += 12;
                if($totalEp > 0 && $totalEp <= 1 && $type === 'movie') $score += 12;

                if($score > $bestScore)
                {
                    $bestScore = $score;
                    $best = array(
                        'media_type' => $type,
                        'id'         => intval($row['id']),
                        'row'        => $row,
                        'score'      => $score,
                        'year'       => intval(substr($date, 0, 4)),
                    );
                }
            }
        }
    }

    if($best === null || $bestScore < 50) return null;
    // 年份差超过 2 年视为不同版本，交给后续逻辑兜底
    if($year > 0 && $best['year'] > 0 && abs($best['year'] - $year) > 2) return null;

    return $best;
}

/**
 * 拉取 TMDB 影片详情（含 credits / keywords）
 */
function ai_tmdb_detail($pick)
{
    if(!is_array($pick) || empty($pick['id'])) return null;
    $path = ($pick['media_type'] === 'tv' ? '/tv/' : '/movie/').intval($pick['id']);
    return ai_tmdb_get($path, array('language'=>'zh-CN', 'append_to_response'=>'credits,keywords'));
}

/**
 * TMDB 语言代码 → 中文名称
 */
function ai_tmdb_language($code)
{
    $map = array(
        'zh'=>'汉语普通话','cn'=>'汉语普通话','en'=>'英语','ja'=>'日语','ko'=>'韩语',
        'fr'=>'法语','de'=>'德语','es'=>'西班牙语','it'=>'意大利语','ru'=>'俄语',
        'th'=>'泰语','hi'=>'印地语','pt'=>'葡萄牙语','ar'=>'阿拉伯语','sv'=>'瑞典语',
        'da'=>'丹麦语','nl'=>'荷兰语','pl'=>'波兰语','tr'=>'土耳其语',
    );
    $code = strtolower(trim((string)$code));
    return isset($map[$code]) ? $map[$code] : '';
}

/**
 * TMDB 国家/地区代码 → 中文名称
 */
function ai_tmdb_region($codes)
{
    $map = array(
        'CN'=>'中国大陆','HK'=>'中国香港','TW'=>'中国台湾','US'=>'美国','JP'=>'日本','KR'=>'韩国',
        'GB'=>'英国','FR'=>'法国','DE'=>'德国','IN'=>'印度','TH'=>'泰国','ES'=>'西班牙',
        'IT'=>'意大利','CA'=>'加拿大','AU'=>'澳大利亚','RU'=>'俄罗斯','NZ'=>'新西兰',
        'SG'=>'新加坡','MY'=>'马来西亚','PH'=>'菲律宾','VN'=>'越南','ID'=>'印度尼西亚',
        'BR'=>'巴西','MX'=>'墨西哥','SE'=>'瑞典','DK'=>'丹麦','NO'=>'挪威','NL'=>'荷兰',
        'PL'=>'波兰','TR'=>'土耳其','IE'=>'爱尔兰','BE'=>'比利时','CH'=>'瑞士','AT'=>'奥地利',
        'IL'=>'以色列','IR'=>'伊朗','AR'=>'阿根廷',
    );
    foreach((array)$codes as $c)
    {
        $c = strtoupper(trim((string)$c));
        if(isset($map[$c])) return $map[$c];
    }
    return '';
}

/**
 * TMDB 影片资料：优先用于后台“AI 填写 / 批量处理”
 *
 * @return array ['ok'=>bool,'data'=>array,'source'=>'tmdb','error'=>'']
 */
function ai_tmdb_fetch_video($name, $meta = array())
{
    $cfg = deepseek_load_config();
    if($cfg['open'] !== 'on') return array('ok'=>false, 'error'=>'AI 功能未开启');
    if(ai_tmdb_key() === '') return array('ok'=>false, 'error'=>'TMDB 未配置');

    $prep = ai_prepare_video_input($name, $meta);
    $name = $prep['title'];
    $meta = $prep['meta'];
    $pick = ai_tmdb_find($name, $meta);
    if($pick === null) return array('ok'=>false, 'error'=>'TMDB 未找到匹配影片');

    $d = ai_tmdb_detail($pick);
    if(!is_array($d)) return array('ok'=>false, 'error'=>'TMDB 详情获取失败');

    $type = $pick['media_type'];

    // 导演：剧集优先 created_by，电影取 crew 中 Director
    $directors = array();
    if(isset($d['created_by']) && is_array($d['created_by']))
    {
        foreach($d['created_by'] as $c)
        {
            if(!empty($c['name'])) $directors[] = trim($c['name']);
        }
    }
    if(empty($directors) && isset($d['credits']['crew']) && is_array($d['credits']['crew']))
    {
        foreach($d['credits']['crew'] as $c)
        {
            if(isset($c['job']) && $c['job'] === 'Director' && !empty($c['name'])) $directors[] = trim($c['name']);
        }
    }
    $directors = array_slice(array_values(array_unique($directors)), 0, 3);

    // 演员：按 credits 顺序取前 6 位
    $actors = array();
    if(isset($d['credits']['cast']) && is_array($d['credits']['cast']))
    {
        foreach($d['credits']['cast'] as $c)
        {
            if(empty($c['name'])) continue;
            $actors[] = trim($c['name']);
            if(count($actors) >= 6) break;
        }
    }

    // 关键词
    $keywords = array();
    $kw = array();
    if(isset($d['keywords']['keywords']) && is_array($d['keywords']['keywords'])) $kw = $d['keywords']['keywords'];
    elseif(isset($d['keywords']['results']) && is_array($d['keywords']['results'])) $kw = $d['keywords']['results'];
    foreach($kw as $k)
    {
        if(empty($k['name'])) continue;
        $keywords[] = trim($k['name']);
        if(count($keywords) >= 8) break;
    }

    // 类型
    $genres = array();
    if(isset($d['genres']) && is_array($d['genres']))
    {
        foreach($d['genres'] as $g)
        {
            if(!empty($g['name'])) $genres[] = trim($g['name']);
        }
    }

    $date = ($type === 'movie') ? (isset($d['release_date']) ? $d['release_date'] : '') : (isset($d['first_air_date']) ? $d['first_air_date'] : '');
    $year = substr($date, 0, 4);

    $regionCodes = array();
    if($type === 'tv' && isset($d['origin_country']) && is_array($d['origin_country']))
    {
        $regionCodes = $d['origin_country'];
    }
    elseif(isset($d['production_countries']) && is_array($d['production_countries']))
    {
        foreach($d['production_countries'] as $c)
        {
            if(!empty($c['iso_3166_1'])) $regionCodes[] = $c['iso_3166_1'];
        }
    }

    $overview = isset($d['overview']) ? trim($d['overview']) : '';
    if(deepseek_is_placeholder($overview, 80)) $overview = '';

    $data = array(
        'directors'    => implode(',', $directors),
        'actors'       => implode(',', $actors),
        'keywords'     => implode(',', $keywords),
        'jqtype'       => implode(',', array_slice(array_values(array_unique($genres)), 0, 3)),
        'release_year' => $year,
        'language'     => ai_tmdb_language(isset($d['original_language']) ? $d['original_language'] : ''),
        'region'       => ai_tmdb_region($regionCodes),
        'douban_score' => '',
        'description'  => mb_substr(($overview === '' ? '' : ai_strip_title_prefix($overview, $name)), 0, 2000, 'UTF-8'),
    );

    return array(
        'ok'     => true,
        'data'   => $data,
        'source' => 'tmdb',
        'ref'    => array(
            'title' => isset($d['title']) ? $d['title'] : (isset($d['name']) ? $d['name'] : ''),
            'year'  => $year,
            'type'  => ($type === 'tv') ? '电视剧' : '电影',
        ),
    );
}

/**
 * TMDB 角色表：角色名 + 饰演演员（TMDB 不含角色简介，intro 留空）
 */
function ai_tmdb_fetch_roles($name, $meta = array())
{
    $cfg = deepseek_load_config();
    if($cfg['open'] !== 'on') return array('ok'=>false, 'error'=>'AI 功能未开启');
    if(ai_tmdb_key() === '') return array('ok'=>false, 'error'=>'TMDB 未配置');

    $pick = ai_tmdb_find($name, $meta);
    if($pick === null) return array('ok'=>false, 'error'=>'TMDB 未找到匹配影片');

    $d = ai_tmdb_detail($pick);
    if(!is_array($d)) return array('ok'=>false, 'error'=>'TMDB 详情获取失败');

    $roles = array();
    $seen  = array();
    if(isset($d['credits']['cast']) && is_array($d['credits']['cast']))
    {
        foreach($d['credits']['cast'] as $c)
        {
            $actor = isset($c['name']) ? trim($c['name']) : '';
            $role  = isset($c['character']) ? trim($c['character']) : '';
            if($actor === '' || $role === '' || isset($seen[$role])) continue;
            if(deepseek_is_placeholder($actor, 40) || deepseek_is_placeholder($role, 40)) continue;
            $seen[$role] = 1;
            $roles[] = array('name'=>$role, 'intro'=>'', 'actor'=>$actor);
            if(count($roles) >= 30) break;
        }
    }

    return array('ok'=>true, 'roles'=>$roles, 'source'=>'tmdb');
}

/**
 * 给已有角色名单补写角色介绍（混合模式：TMDB 定角色/演员，AI 只写简介）
 *
 * @param string $videoName
 * @param array  $roles 每项含 name/actor/intro
 * @param array  $meta  站内已知资料，用于消歧
 * @return array ['ok'=>bool,'roles'=>array,'error'=>'']
 */
function deepseek_fill_role_intros($videoName, $roles, $meta = array())
{
    $prep = ai_prepare_video_input($videoName, $meta);
    $videoName = $prep['title'];
    $meta = $prep['meta'];
    if($videoName === '' || !is_array($roles) || empty($roles))
    {
        return array('ok'=>false, 'error'=>'没有可补充的角色');
    }

    $lines = array();
    $keep  = array();
    $i = 0;
    foreach($roles as $r)
    {
        $i++;
        $name  = isset($r['name']) ? trim($r['name']) : '';
        if($name === '') continue;
        $actor = isset($r['actor']) ? trim($r['actor']) : '';
        $lines[] = $i.'. 角色：'.$name.($actor !== '' ? '（饰演：'.$actor.'）' : '');
        $keep[$i] = array(
            'name'  => $name,
            'actor' => $actor,
            'intro' => isset($r['intro']) ? trim($r['intro']) : '',
        );
    }
    if(empty($keep)) return array('ok'=>false, 'error'=>'角色名单为空');

    $metaText = deepseek_work_meta_text($meta);
    $identifyTip = $metaText === ''
        ? '用户只提供了片名。若该片名对应多个版本且无法确定是哪一部，所有 intro 留空，严禁硬编。'
        : "本站已有资料：\n{$metaText}\n若这些资料与片名不是同一部作品，所有 intro 留空，严禁硬编。";

    $systemPrompt = <<<SYS
你是资深影视资料编辑。请根据影片名称和给定的角色名单，为每个角色补写中文角色介绍。

0. 作品识别：{$identifyTip}
1. 只输出严格 JSON，不要任何 Markdown、代码块标记或解释文字：
{"roles":[{"index":1,"name":"角色名","intro":"角色介绍"}]}
2. index、name 必须与输入完全一致，不要新增、删除或改名。
3. intro 为 100-300 字纯文本，写角色身份、性格、在剧情中的作用，不要 HTML，不要换行。
4. 演员姓名仅用于辅助识别角色，不要写演员私生活；无法确认的信息不要编造。
SYS;

    $userContent = "影片：《{$videoName}》";
    if($metaText !== '') $userContent .= "\n本站已有资料：\n{$metaText}";
    $userContent .= "\n角色名单：\n".implode("\n", $lines);

    $messages = array(
        array('role' => 'system', 'content' => $systemPrompt),
        array('role' => 'user',   'content' => $userContent),
    );

    $result = deepseek_chat_json($messages, 0.3, 120, 8000, 'role_intro');
    if(!$result['ok']) return array('ok'=>false, 'error'=>$result['error']);

    $data = $result['data'];
    $list = isset($data['roles']) && is_array($data['roles']) ? $data['roles'] : array();

    $byIndex = array();
    $byName  = array();
    foreach($list as $one)
    {
        if(!is_array($one)) continue;

        $intro = isset($one['intro']) && is_string($one['intro']) ? deepseek_plain_text($one['intro'], 500) : '';
        if(deepseek_is_placeholder($intro, 120)) $intro = '';
        if($intro === '') continue;

        if(isset($one['index'])) $byIndex[intval($one['index'])] = $intro;
        $n = isset($one['name']) ? trim($one['name']) : '';
        if($n !== '') $byName[$n] = $intro;
    }

    $out = array();
    foreach($keep as $idx=>$r)
    {
        $intro = $r['intro'];
        if(isset($byIndex[$idx])) $intro = $byIndex[$idx];
        elseif(isset($byName[$r['name']])) $intro = $byName[$r['name']];

        $out[] = array('name'=>$r['name'], 'intro'=>$intro, 'actor'=>$r['actor']);
    }

    return array('ok'=>true, 'roles'=>$out, 'source'=>'tmdb+ai');
}

/**
 * 角色混合模式：TMDB 定角色/演员，AI 补角色简介；TMDB 不可用时交回调用方走纯 AI
 */
function ai_fetch_roles_hybrid($name, $meta = array())
{
    $r = ai_tmdb_fetch_roles($name, $meta);
    if(empty($r['ok'])) return $r;

    $roles = isset($r['roles']) && is_array($r['roles']) ? $r['roles'] : array();
    if(!empty($roles))
    {
        $fill = deepseek_fill_role_intros($name, $roles, $meta);
        if(!empty($fill['ok']) && !empty($fill['roles']))
        {
            $roles = $fill['roles'];
            $r['source'] = 'tmdb+ai';
        }
    }

    $r['roles'] = $roles;
    return $r;
}

/**
 * TMDB 分集：按季/集顺序映射为连续集数；电影返回空分集
 */
function ai_tmdb_fetch_episodes($name, $meta = array(), $totalEpisodes = 0)
{
    $cfg = deepseek_load_config();
    if($cfg['open'] !== 'on') return array('ok'=>false, 'error'=>'AI 功能未开启');
    if(ai_tmdb_key() === '') return array('ok'=>false, 'error'=>'TMDB 未配置');

    $pick = ai_tmdb_find($name, $meta);
    if($pick === null) return array('ok'=>false, 'error'=>'TMDB 未找到匹配影片');

    // 电影没有分集，视为已处理，避免再让 AI 编造
    if($pick['media_type'] !== 'tv') return array('ok'=>true, 'episodes'=>array(), 'total'=>0, 'source'=>'tmdb');

    $d = ai_tmdb_get('/tv/'.intval($pick['id']), array('language'=>'zh-CN'));
    if(!is_array($d)) return array('ok'=>false, 'error'=>'TMDB 详情获取失败');

    $seasons = isset($d['seasons']) && is_array($d['seasons']) ? $d['seasons'] : array();
    usort($seasons, function($a, $b){
        $sa = isset($a['season_number']) ? intval($a['season_number']) : 0;
        $sb = isset($b['season_number']) ? intval($b['season_number']) : 0;
        return $sa - $sb;
    });

    $totalEpisodes = max(0, intval($totalEpisodes));
    $out = array();
    $num = 0;

    foreach($seasons as $s)
    {
        $sn = isset($s['season_number']) ? intval($s['season_number']) : 0;
        if($sn <= 0) continue; // 跳过特别篇
        if($totalEpisodes > 0 && $num >= $totalEpisodes) break;

        $sd = ai_tmdb_get('/tv/'.intval($pick['id']).'/season/'.$sn, array('language'=>'zh-CN'));
        if(!is_array($sd) || empty($sd['episodes']) || !is_array($sd['episodes'])) continue;

        $eps = $sd['episodes'];
        usort($eps, function($a, $b){
            $ea = isset($a['episode_number']) ? intval($a['episode_number']) : 0;
            $eb = isset($b['episode_number']) ? intval($b['episode_number']) : 0;
            return $ea - $eb;
        });

        foreach($eps as $e)
        {
            $num++;
            if($totalEpisodes > 0 && $num > $totalEpisodes) break;

            $title = isset($e['name']) ? trim($e['name']) : '';
            $plot  = isset($e['overview']) ? trim($e['overview']) : '';
            if(deepseek_is_placeholder_title($title)) $title = '';
            if(deepseek_is_placeholder($plot, 120)) $plot = '';
            if($title === '' && $plot === '') continue;

            $out[] = array('num'=>$num, 'title'=>$title, 'plot'=>$plot);
        }
    }

    return array('ok'=>true, 'episodes'=>$out, 'total'=>count($out), 'source'=>'tmdb');
}

/**
 * 前台提交实时合规检测：是否开启
 */
function ai_input_censor_enabled()
{
    $cfg = deepseek_load_config();
    // 必须同时满足「AI 大模型总开关开启」与「实时合规检测开关开启」
    $masterOpen = isset($cfg['open']) && $cfg['open'] === 'on';
    return $masterOpen && isset($cfg['input_censor']) && $cfg['input_censor'] === 'on';
}

/**
 * 实时检测票据密钥（首次使用时自动生成并写入配置文件）
 */
function ai_input_censor_secret()
{
    $cfg = deepseek_load_config();
    $sec = isset($cfg['censor_secret']) ? trim($cfg['censor_secret']) : '';
    if($sec !== '') return $sec;

    $path = deepseek_ai_config_path();
    $lock = deepseek_ai_lock();
    $vars = deepseek_ai_read_vars($path);
    if(!empty($vars['ai_censor_secret']))
    {
        $sec = $vars['ai_censor_secret'];
    }
    else
    {
        $sec = bin2hex(random_bytes(16));
        $vars['ai_censor_secret'] = $sec;
        deepseek_ai_write_vars($path, $vars);
    }
    if($lock){ flock($lock, LOCK_UN); fclose($lock); }
    return $sec;
}

function ai_input_censor_norm_scene($scene)
{
    return preg_replace('/[^a-z]/', '', strtolower((string)$scene));
}

function ai_input_censor_norm_text($text)
{
    $text = (string)$text;
    $normalized = preg_replace('/\s+/u', ' ', $text);
    if($normalized === null)
    {
        $normalized = $text;
    }
    return trim($normalized);
}

function ai_input_censor_ticket_sign($content, $scene, $exp, $nonce)
{
    $scene = ai_input_censor_norm_scene($scene);
    return hash_hmac('sha256', $scene.'|'.md5(ai_input_censor_norm_text($content)).'|'.intval($exp).'|'.$nonce, ai_input_censor_secret());
}

/**
 * 生成放行票据：scene|内容哈希|过期时间戳|一次性 nonce 的 HMAC
 */
function ai_input_censor_ticket($content, $scene, $exp)
{
    $nonce = bin2hex(random_bytes(8));
    return $nonce . '.' . ai_input_censor_ticket_sign($content, $scene, $exp, $nonce);
}

/**
 * 校验放行票据（120 秒内有效，校验 content/scene/ts 绑定并确保一次性使用）
 */
function ai_input_censor_verify($content, $scene, $ticket, $ts)
{
    $ts = intval($ts);
    $ticket = is_string($ticket) ? trim($ticket) : '';
    if($ticket === '' || $ts <= 0) return false;
    $now = time();
    if($ts < $now - 120 || $ts > $now + 60) return false;
    if(!preg_match('/^([a-f0-9]{16})\.([a-f0-9]{64})$/', $ticket, $m)) return false;
    $nonce = $m[1];
    $expected = ai_input_censor_ticket_sign($content, $scene, $ts, $nonce);
    if(!hash_equals($expected, $m[2])) return false;

    // 一次性 nonce：窗口期内禁止重放（Redis 优先、MySQL 兜底）
    $ttl = $ts + 120 - $now;
    if($ttl < 1) $ttl = 1;
    return sea_state_censor_nonce_claim($nonce, $ttl);
}

/**
 * 前台 AJAX 检测：返回 array('ok'=>1,'bad'=>0/1,'ticket'=>string,'ts'=>int)
 * 仅当 bad=0 时签发可用票据；AI 异常时放行（fail-open）并签发票据。
 */
function ai_input_censor_api_check($text, $scene)
{
    if(!ai_input_censor_enabled())
    {
        return array('ok'=>1, 'bad'=>0, 'off'=>1, 'ticket'=>'', 'ts'=>0);
    }
    $scene = ai_input_censor_norm_scene($scene);
    if(!in_array($scene, array('comment', 'newscomment', 'gbook', 'err', 'danmaku'), true))
    {
        return array('ok'=>0, 'error'=>'参数无效');
    }
    $text = trim((string)$text);
    if($text === '') return array('ok'=>1, 'bad'=>0, 'ticket'=>'', 'ts'=>0);

    $ts = time();

    $r = deepseek_censor_text($text, '用户提交内容');
    if(empty($r['ok']))
    {
        return array('ok'=>1, 'bad'=>0, 'fail'=>1, 'ticket'=>ai_input_censor_ticket($text, $scene, $ts), 'ts'=>$ts);
    }

    $bad = !empty($r['bad']) ? 1 : 0;
    return array(
        'ok'     => 1,
        'bad'    => $bad,
        'ticket' => $bad === 0 ? ai_input_censor_ticket($text, $scene, $ts) : '',
        'ts'     => $bad === 0 ? $ts : 0,
    );
}

/**
 * 服务端提交守卫：
 * - 开关关闭 / 内容为空 → 放行；
 * - 携带票据时严格校验（绑定 content/scene/ts、一次性使用），校验失败直接拦截；
 * - 未携带票据（如 App 接口）由服务端当场调用 AI 判定，AI 故障放行。
 *
 * @return bool true=允许提交，false=检测到不合规
 */
function ai_input_censor_guard($text, $scene, $ticket, $ts)
{
    if(!ai_input_censor_enabled()) return true;

    $text = trim((string)$text);
    if($text === '') return true;

    $ticket = is_string($ticket) ? trim($ticket) : '';
    if($ticket !== '')
    {
        return ai_input_censor_verify($text, $scene, $ticket, $ts);
    }

    $r = deepseek_censor_text($text, '用户提交内容');
    if(empty($r['ok'])) return true;
    return empty($r['bad']);
}

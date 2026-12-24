<?php
/**
 * 影片去重优化核心库（内容对比去重）
 * 仅处理影片数据：sea_data / sea_content / sea_playdata / sea_v_episode / sea_v_role / sea_v_cast / sea_tags
 */

if(!defined('sea_INC'))
{
    if(defined('sea_ADMIN')) define('sea_INC', dirname(__FILE__));
    else exit('Request Error!');
}

/* ================= 配置 ================= */

function dedup_config_path()
{
    return dirname(__FILE__) . '/../data/admin/dedup.php';
}

function dedup_default_config()
{
    return array(
        'dedup_trash_days'      => 30,
        'dedup_log_days'        => 90,
        'dedup_ignore_words'    => '高清,超清,蓝光,HD,BD,TC,TS,CAM,1080P,4K,中字,国语,粤语,双语,完整版,未删减,导演剪辑版,全集,完结',
    );
}

function dedup_load_config($reload = false)
{
    static $cfg = null;
    if($cfg !== null && !$reload) return $cfg;
    $cfg = dedup_default_config();
    $file = dedup_config_path();
    if(is_file($file))
    {
        $vars = array();
        include $file;
        if(is_array($vars))
        {
            foreach($cfg as $k => $v)
            {
                if(isset($vars[$k])) $cfg[$k] = $vars[$k];
            }
        }
    }
    $cfg['dedup_trash_days'] = max(1, intval($cfg['dedup_trash_days']));
    $cfg['dedup_log_days'] = max(1, intval($cfg['dedup_log_days']));
    return $cfg;
}

function dedup_save_config(array $input)
{
    $cfg = dedup_default_config();
    $cfg['dedup_trash_days'] = max(1, min(3650, isset($input['dedup_trash_days']) ? intval($input['dedup_trash_days']) : 30));
    $cfg['dedup_log_days'] = max(1, min(3650, isset($input['dedup_log_days']) ? intval($input['dedup_log_days']) : 90));
    $words = isset($input['dedup_ignore_words']) && is_string($input['dedup_ignore_words']) ? trim($input['dedup_ignore_words']) : '';
    $cfg['dedup_ignore_words'] = $words !== '' ? $words : dedup_default_config()['dedup_ignore_words'];

    $lines = array("<?php", "// 影片去重优化配置（自动生成）");
    foreach($cfg as $k => $v)
    {
        $lines[] = '$vars[\'' . $k . '\'] = ' . var_export($v, true) . ';';
    }
    $lines[] = '?>';
    $file = dedup_config_path();
    $dir = dirname($file);
    if(!is_dir($dir)) @mkdir($dir, 0755, true);
    $ok = @file_put_contents($file, implode("\n", $lines) . "\n", LOCK_EX);
    if($ok !== false)
    {
        clearstatcache(true, $file);
        if(function_exists('opcache_invalidate')) @opcache_invalidate($file, true);
        dedup_load_config(true);
    }
    return $ok !== false;
}

/* ================= 建表 ================= */

function dedup_table_sqls()
{
    return array(
        "CREATE TABLE IF NOT EXISTS `sea_dedup_fp` (
          `v_id` int unsigned NOT NULL,
          `title_norm` varchar(255) NOT NULL DEFAULT '',
          `title_hash` char(32) NOT NULL DEFAULT '',
          `title_year_hash` char(32) NOT NULL DEFAULT '',
          `year` smallint NOT NULL DEFAULT 0,
          `area` varchar(20) NOT NULL DEFAULT '',
          `tid` smallint unsigned NOT NULL DEFAULT 0,
          `content_hash` char(32) NOT NULL DEFAULT '',
          `content_simhash` char(16) NOT NULL DEFAULT '',
          `url_set_hash` char(32) NOT NULL DEFAULT '',
          `url_count` smallint unsigned NOT NULL DEFAULT 0,
          `has_down` tinyint unsigned NOT NULL DEFAULT 0,
          `complete_score` tinyint unsigned NOT NULL DEFAULT 0,
          `source_ver` int unsigned NOT NULL DEFAULT 0,
          `updated_at` int unsigned NOT NULL DEFAULT 0,
          PRIMARY KEY (`v_id`),
          KEY `idx_title` (`title_hash`),
          KEY `idx_title_year` (`title_year_hash`),
          KEY `idx_content` (`content_hash`),
          KEY `idx_sim` (`content_simhash`),
          KEY `idx_urlset` (`url_set_hash`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `sea_dedup_key` (
          `v_id` int unsigned NOT NULL,
          `key_type` tinyint unsigned NOT NULL,
          `key_hash` char(32) NOT NULL,
          `extra` varchar(64) NOT NULL DEFAULT '',
          PRIMARY KEY (`key_type`,`key_hash`,`v_id`),
          KEY `idx_vid` (`v_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `sea_dedup_task` (
          `id` int unsigned NOT NULL AUTO_INCREMENT,
          `mode` varchar(10) NOT NULL DEFAULT 'content',
          `scope_json` text,
          `status` varchar(12) NOT NULL DEFAULT 'pending',
          `stage` varchar(12) NOT NULL DEFAULT 'fp',
          `cursor` int unsigned NOT NULL DEFAULT 0,
          `pair_cursor` bigint unsigned NOT NULL DEFAULT 0,
          `total_docs` int unsigned NOT NULL DEFAULT 0,
          `processed_docs` int unsigned NOT NULL DEFAULT 0,
          `pair_total` int unsigned NOT NULL DEFAULT 0,
          `pair_judged` int unsigned NOT NULL DEFAULT 0,
          `stats_json` text,
          `admin_id` varchar(30) NOT NULL DEFAULT '',
          `created_at` int unsigned NOT NULL DEFAULT 0,
          `updated_at` int unsigned NOT NULL DEFAULT 0,
          `finished_at` int unsigned NOT NULL DEFAULT 0,
          PRIMARY KEY (`id`),
          KEY `idx_status` (`status`,`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `sea_dedup_pair` (
          `id` bigint unsigned NOT NULL AUTO_INCREMENT,
          `task_id` int unsigned NOT NULL,
          `a_id` int unsigned NOT NULL,
          `b_id` int unsigned NOT NULL,
          `score` decimal(5,2) NOT NULL DEFAULT 0,
          `level` tinyint unsigned NOT NULL DEFAULT 0,
          `match_json` text,
          `ai_verdict` varchar(16) NOT NULL DEFAULT '',
          `ai_confidence` decimal(5,2) NOT NULL DEFAULT 0,
          `ai_reason` varchar(255) NOT NULL DEFAULT '',
          `ai_master_id` int unsigned NOT NULL DEFAULT 0,
          `ai_merge_advice` varchar(20) NOT NULL DEFAULT '',
          `ai_model` varchar(64) NOT NULL DEFAULT '',
          `ai_time` int unsigned NOT NULL DEFAULT 0,
          `status` tinyint unsigned NOT NULL DEFAULT 0,
          `created_at` int unsigned NOT NULL DEFAULT 0,
          `updated_at` int unsigned NOT NULL DEFAULT 0,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uk_pair` (`task_id`,`a_id`,`b_id`),
          KEY `idx_task_level` (`task_id`,`level`,`status`),
          KEY `idx_ids` (`a_id`,`b_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `sea_dedup_cluster` (
          `id` bigint unsigned NOT NULL AUTO_INCREMENT,
          `task_id` int unsigned NOT NULL,
          `cluster_key` char(32) NOT NULL,
          `member_ids` text NOT NULL,
          `master_id` int unsigned NOT NULL DEFAULT 0,
          `level` tinyint unsigned NOT NULL DEFAULT 1,
          `score` decimal(5,2) NOT NULL DEFAULT 0,
          `match_json` text,
          `ai_verdict` varchar(16) NOT NULL DEFAULT '',
          `ai_confidence` decimal(5,2) NOT NULL DEFAULT 0,
          `ai_reason` varchar(255) NOT NULL DEFAULT '',
          `ai_master_id` int unsigned NOT NULL DEFAULT 0,
          `status` tinyint unsigned NOT NULL DEFAULT 0,
          `handled_by` varchar(30) NOT NULL DEFAULT '',
          `handled_at` int unsigned NOT NULL DEFAULT 0,
          `created_at` int unsigned NOT NULL DEFAULT 0,
          `updated_at` int unsigned NOT NULL DEFAULT 0,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uk_cluster` (`task_id`,`cluster_key`),
          KEY `idx_task_status` (`task_id`,`level`,`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `sea_dedup_ai_cache` (
          `cache_key` char(40) NOT NULL,
          `a_id` int unsigned NOT NULL,
          `b_id` int unsigned NOT NULL,
          `verdict` varchar(16) NOT NULL,
          `confidence` decimal(5,2) NOT NULL DEFAULT 0,
          `reason` varchar(255) NOT NULL DEFAULT '',
          `canonical_title` varchar(120) NOT NULL DEFAULT '',
          `master_id` int unsigned NOT NULL DEFAULT 0,
          `merge_advice` varchar(20) NOT NULL DEFAULT '',
          `model` varchar(64) NOT NULL DEFAULT '',
          `raw_json` text,
          `created_at` int unsigned NOT NULL DEFAULT 0,
          PRIMARY KEY (`cache_key`),
          KEY `idx_pair` (`a_id`,`b_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `sea_dedup_ignore` (
          `a_id` int unsigned NOT NULL,
          `b_id` int unsigned NOT NULL,
          `admin_id` varchar(30) NOT NULL DEFAULT '',
          `created_at` int unsigned NOT NULL DEFAULT 0,
          PRIMARY KEY (`a_id`,`b_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `sea_dedup_trash` (
          `id` bigint unsigned NOT NULL AUTO_INCREMENT,
          `log_id` bigint unsigned NOT NULL DEFAULT 0,
          `v_id` int unsigned NOT NULL,
          `title` varchar(255) NOT NULL DEFAULT '',
          `snapshot_json` longtext NOT NULL,
          `created_at` int unsigned NOT NULL DEFAULT 0,
          `restored_at` int unsigned NOT NULL DEFAULT 0,
          `purge_after` int unsigned NOT NULL DEFAULT 0,
          PRIMARY KEY (`id`),
          KEY `idx_vid` (`v_id`),
          KEY `idx_purge` (`restored_at`,`purge_after`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `sea_dedup_log` (
          `id` bigint unsigned NOT NULL AUTO_INCREMENT,
          `task_id` int unsigned NOT NULL DEFAULT 0,
          `cluster_id` bigint unsigned NOT NULL DEFAULT 0,
          `action` varchar(16) NOT NULL,
          `master_id` int unsigned NOT NULL DEFAULT 0,
          `target_ids` text NOT NULL,
          `detail_json` text,
          `admin_id` varchar(30) NOT NULL DEFAULT '',
          `created_at` int unsigned NOT NULL DEFAULT 0,
          PRIMARY KEY (`id`),
          KEY `idx_task` (`task_id`),
          KEY `idx_time` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    );
}

function dedup_ensure_tables($dsql)
{
    static $done = false;
    if($done) return;
    $names = array('sea_dedup_fp','sea_dedup_key','sea_dedup_task','sea_dedup_pair','sea_dedup_cluster','sea_dedup_ai_cache','sea_dedup_ignore','sea_dedup_trash','sea_dedup_log');
    $in = "'" . implode("','", $names) . "'";
    $row = $dsql->GetOne("SELECT COUNT(*) AS c FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ({$in})");
    if(!is_array($row) || intval($row['c']) < count($names))
    {
        foreach(dedup_table_sqls() as $sql)
        {
            $dsql->ExecuteNoneQuery($sql);
        }
    }
    // 兼容旧版本字段长度：成员/目标 ID 列表可能超过 varchar(512)
    $col = $dsql->GetOne("SELECT DATA_TYPE FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='sea_dedup_cluster' AND column_name='member_ids'");
    if(is_array($col) && strtolower((string)$col['DATA_TYPE']) !== 'text')
    {
        $dsql->ExecuteNoneQuery("ALTER TABLE sea_dedup_cluster MODIFY member_ids TEXT NOT NULL");
    }
    $col = $dsql->GetOne("SELECT DATA_TYPE FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='sea_dedup_log' AND column_name='target_ids'");
    if(is_array($col) && strtolower((string)$col['DATA_TYPE']) !== 'text')
    {
        $dsql->ExecuteNoneQuery("ALTER TABLE sea_dedup_log MODIFY target_ids TEXT NOT NULL");
    }
    $done = true;
}

/* ================= 文本与指纹 ================= */

function dedup_noise_words()
{
    $cfg = dedup_load_config();
    $words = preg_split('/[,，\s]+/u', (string)$cfg['dedup_ignore_words']);
    $out = array();
    foreach((array)$words as $w)
    {
        $w = trim($w);
        if($w !== '') $out[] = $w;
    }
    return $out;
}

function dedup_normalize_title($title)
{
    $s = html_entity_decode((string)$title, ENT_QUOTES, 'UTF-8');
    $s = trim($s);
    if($s === '') return '';
    if(function_exists('mb_convert_kana')) $s = @mb_convert_kana($s, 'as', 'UTF-8');
    $s = function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
    // 去掉括号内的年份等修饰前先保留原文用于年份提取
    $noise = dedup_noise_words();
    if(!empty($noise))
    {
        foreach($noise as $w)
        {
            $nw = dedup_normalize_basic($w);
            if($nw !== '') $s = str_replace($nw, '', $s);
        }
    }
    // 去掉“更新至12集”“第3集”等进度信息
    $s = preg_replace('/更新至?\d+集/u', '', $s);
    $s = preg_replace('/第\d+集/u', '', $s);
    $s = dedup_normalize_basic($s);
    return $s;
}

function dedup_normalize_basic($s)
{
    $s = html_entity_decode((string)$s, ENT_QUOTES, 'UTF-8');
    if(function_exists('mb_convert_kana')) $s = @mb_convert_kana($s, 'as', 'UTF-8');
    $s = function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
    $s = preg_replace('/[\s\x{3000}\p{P}\p{S}]+/u', '', $s);
    return trim((string)$s);
}

function dedup_parse_year($year, $title)
{
    $y = intval($year);
    $maxYear = intval(date('Y')) + 2;
    if($y >= 1900 && $y <= $maxYear) return $y;
    if(preg_match('/[（(]\s*((?:19|20)\d{2})\s*[)）]/u', (string)$title, $m))
    {
        $yy = intval($m[1]);
        if($yy >= 1900 && $yy <= $maxYear) return $yy;
    }
    return 0;
}

function dedup_plain_text($html)
{
    $s = (string)$html;
    $s = preg_replace('/<script[^>]*>.*?<\/script>/is', '', $s);
    $s = preg_replace('/<style[^>]*>.*?<\/style>/is', '', $s);
    $s = strip_tags($s);
    $s = html_entity_decode($s, ENT_QUOTES, 'UTF-8');
    $s = preg_replace('/[\s\x{3000}]+/u', '', $s);
    return trim((string)$s);
}

/**
 * 64 位 SimHash（拆成两个 32 位向量输出 16 位十六进制）
 */
function dedup_simhash($text)
{
    $text = preg_replace('/[^\p{L}\p{N}]+/u', '', (string)$text);
    if($text === '') return '';
    $len = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
    $tokens = array();
    if($len <= 2)
    {
        $tokens[$text] = 1;
    }
    else
    {
        $prev = '';
        for($i = 0; $i < $len; $i++)
        {
            $ch = function_exists('mb_substr') ? mb_substr($text, $i, 1, 'UTF-8') : $text[$i];
            if($prev !== '')
            {
                $tok = $prev . $ch;
                if(!isset($tokens[$tok])) $tokens[$tok] = 0;
                $tokens[$tok]++;
            }
            $prev = $ch;
        }
    }
    if(empty($tokens)) return '';
    $v1 = array_fill(0, 32, 0);
    $v2 = array_fill(0, 32, 0);
    foreach($tokens as $tok => $weight)
    {
        $h1 = crc32($tok);
        $h2 = crc32('s#' . $tok);
        for($b = 0; $b < 32; $b++)
        {
            $mask = 1 << $b;
            $v1[$b] += (($h1 & $mask) ? $weight : -$weight);
            $v2[$b] += (($h2 & $mask) ? $weight : -$weight);
        }
    }
    $hex = '';
    foreach(array($v1, $v2) as $vec)
    {
        $val = 0;
        for($b = 0; $b < 32; $b++)
        {
            if($vec[$b] > 0) $val |= (1 << $b);
        }
        $hex .= sprintf('%08x', $val & 0xFFFFFFFF);
    }
    return $hex;
}

function dedup_hamming_hex($h1, $h2)
{
    $h1 = strtolower((string)$h1);
    $h2 = strtolower((string)$h2);
    if(strlen($h1) !== 16 || strlen($h2) !== 16) return 64;
    $pop = array(0=>0,1=>1,2=>1,3=>2,4=>1,5=>2,6=>2,7=>3,8=>1,9=>2,10=>2,11=>3,12=>2,13=>3,14=>3,15=>4);
    $dist = 0;
    for($i = 0; $i < 16; $i++)
    {
        $a = hexdec($h1[$i]);
        $b = hexdec($h2[$i]);
        $dist += $pop[$a ^ $b];
    }
    return $dist;
}

function dedup_norm_url($url)
{
    $url = trim((string)$url);
    if($url === '') return '';
    $url = preg_replace('/#.*$/', '', $url);
    $url = preg_replace('/\?.*$/', '', $url);
    $url = strtolower($url);
    $url = rtrim($url, '/');
    return $url;
}

/**
 * 从播放/下载地址串中提取归一化 URL 哈希集合
 */
function dedup_extract_urls($body)
{
    $body = trim((string)$body);
    if($body === '') return array();
    $hashes = array();
    $blocks = explode('$$$', $body);
    foreach($blocks as $block)
    {
        $block = trim($block);
        if($block === '') continue;
        $parts = explode('$$', $block);
        $epStr = isset($parts[1]) ? $parts[1] : '';
        if($epStr === '') $epStr = $block;
        $items = explode('#', $epStr);
        foreach($items as $item)
        {
            $item = trim($item);
            if($item === '') continue;
            $fields = explode('$', $item);
            $url = '';
            foreach($fields as $f)
            {
                $f = trim($f);
                if(stripos($f, '://') !== false || stripos($f, '.m3u8') !== false || stripos($f, '.mp4') !== false)
                {
                    $url = $f;
                    break;
                }
            }
            if($url === '' && isset($fields[1])) $url = trim($fields[1]);
            $nu = dedup_norm_url($url);
            if($nu === '') continue;
            $hashes[md5($nu)] = 1;
            if(count($hashes) >= 200) break 2;
        }
    }
    return array_keys($hashes);
}

/**
 * 由一条影片记录生成指纹与键
 */
function dedup_build_fp($row)
{
    $title = isset($row['v_name']) ? trim((string)$row['v_name']) : '';
    $titleNorm = dedup_normalize_title($title);
    $year = dedup_parse_year(isset($row['v_publishyear']) ? $row['v_publishyear'] : 0, $title);
    $area = isset($row['v_publisharea']) ? trim((string)$row['v_publisharea']) : '';
    $contentText = dedup_plain_text(isset($row['content_body']) ? $row['content_body'] : '');
    $contentHash = $contentText !== '' ? md5($contentText) : '';
    $simhash = $contentText !== '' ? dedup_simhash($contentText) : '';

    $urls = array();
    if(!empty($row['play_body'])) $urls = array_merge($urls, dedup_extract_urls($row['play_body']));
    if(!empty($row['down_body'])) $urls = array_merge($urls, dedup_extract_urls($row['down_body']));
    $urls = array_values(array_unique($urls));
    sort($urls);
    $urlSetHash = !empty($urls) ? md5(implode('', $urls)) : '';
    $urlCount = count($urls);
    $hasDown = !empty($row['down_body']) ? 1 : 0;

    $complete = 0;
    if($title !== '') $complete++;
    if($year > 0) $complete++;
    if($area !== '') $complete++;
    if(!empty($row['v_director'])) $complete++;
    if(!empty($row['v_actor'])) $complete++;
    if($contentText !== '') $complete++;
    if(!empty($row['v_pic'])) $complete++;
    if(!empty($row['play_body'])) $complete++;
    if($hasDown) $complete++;

    $fp = array(
        'v_id'             => intval($row['v_id']),
        'title_norm'       => $titleNorm,
        'title_hash'       => $titleNorm !== '' ? md5($titleNorm) : '',
        'title_year_hash'  => $titleNorm !== '' ? md5($titleNorm . '|' . $year) : '',
        'year'             => $year,
        'area'             => $area,
        'tid'              => intval($row['tid']),
        'content_hash'     => $contentHash,
        'content_simhash'  => $simhash,
        'url_set_hash'     => $urlSetHash,
        'url_count'        => $urlCount,
        'has_down'         => $hasDown,
        'complete_score'   => $complete,
        'source_ver'       => intval($row['v_addtime']),
        'updated_at'       => time(),
    );

    $keys = array();
    // 别名 / 英文名
    foreach(array('v_nickname' => 1, 'v_enname' => 2) as $field => $type)
    {
        $val = isset($row[$field]) ? trim((string)$row[$field]) : '';
        if($val === '') continue;
        $parts = preg_split('/[\/,，、|｜;；]+/u', $val);
        foreach((array)$parts as $p)
        {
            $p = preg_replace('/[（(].*?[)）]/u', '', $p);
            $n = dedup_normalize_basic($p);
            if(function_exists('mb_strlen') ? mb_strlen($n, 'UTF-8') < 2 : strlen($n) < 2) continue;
            $keys[$type . ':' . md5($n)] = array('key_type' => $type, 'key_hash' => md5($n));
        }
    }
    // 播放/下载 URL
    foreach($urls as $uh)
    {
        $keys['3:' . $uh] = array('key_type' => 3, 'key_hash' => $uh);
    }
    // SimHash 4 带
    if(strlen($simhash) === 16)
    {
        for($i = 0; $i < 4; $i++)
        {
            $band = substr($simhash, $i * 4, 4);
            $kh = md5('sim' . $i . '|' . $band);
            $keys['4:' . $kh] = array('key_type' => 4, 'key_hash' => $kh, 'extra' => $band);
        }
    }
    return array('fp' => $fp, 'keys' => array_values($keys));
}

/* ================= 范围与任务 ================= */

function dedup_scope_where($scope, $alias = 'd')
{
    $where = array();
    if(empty($scope['include_hidden'])) $where[] = "{$alias}.v_recycled=0";
    if(!empty($scope['tids']) && is_array($scope['tids']))
    {
        $tids = array();
        foreach($scope['tids'] as $t) { $t = intval($t); if($t > 0) $tids[] = $t; }
        if(!empty($tids)) $where[] = "{$alias}.tid IN (" . implode(',', $tids) . ")";
    }
    if(!empty($scope['date_start'])) $where[] = "{$alias}.v_addtime>=" . intval($scope['date_start']);
    if(!empty($scope['date_end'])) $where[] = "{$alias}.v_addtime<=" . intval($scope['date_end']);
    if(!empty($scope['id_start'])) $where[] = "{$alias}.v_id>=" . intval($scope['id_start']);
    if(!empty($scope['id_end'])) $where[] = "{$alias}.v_id<=" . intval($scope['id_end']);
    $where[] = "{$alias}.v_name<>''";
    return ' WHERE ' . implode(' AND ', $where);
}

function dedup_count_scope($dsql, $scope)
{
    $row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_data d" . dedup_scope_where($scope));
    return is_array($row) ? intval($row['c']) : 0;
}

function dedup_task_get($dsql, $taskId)
{
    $row = $dsql->GetOne("SELECT * FROM sea_dedup_task WHERE id=" . intval($taskId));
    if(!is_array($row)) return null;
    $row['scope'] = json_decode(isset($row['scope_json']) ? $row['scope_json'] : '', true);
    if(!is_array($row['scope'])) $row['scope'] = array();
    $row['stats'] = json_decode(isset($row['stats_json']) ? $row['stats_json'] : '', true);
    if(!is_array($row['stats'])) $row['stats'] = array();
    return $row;
}

function dedup_task_save($dsql, $taskId, array $fields)
{
    $sets = array();
    foreach($fields as $k => $v)
    {
        if($k === 'stats') { $sets[] = "stats_json='" . $dsql->realescape(json_encode($v, JSON_UNESCAPED_UNICODE)) . "'"; }
        elseif($k === 'scope') { $sets[] = "scope_json='" . $dsql->realescape(json_encode($v, JSON_UNESCAPED_UNICODE)) . "'"; }
        elseif(in_array($k, array('status','stage','admin_id'), true)) { $sets[] = "`$k`='" . $dsql->realescape((string)$v) . "'"; }
        else { $sets[] = "`$k`=" . intval($v); }
    }
    if(empty($sets)) return true;
    $sets[] = 'updated_at=' . time();
    return $dsql->ExecuteNoneQuery("UPDATE sea_dedup_task SET " . implode(',', $sets) . " WHERE id=" . intval($taskId));
}

function dedup_meili_sync($vid, $action)
{
    if(function_exists('meili_sync_video'))
    {
        @meili_sync_video(intval($vid), $action);
    }
}

/* ================= 指纹构建 ================= */

function dedup_fetch_scope_rows($dsql, $scope, $afterId, $limit)
{
    $limit = max(1, intval($limit));
    $where = dedup_scope_where($scope);
    if($afterId > 0) $where .= ($where === '' ? ' WHERE ' : ' AND ') . "d.v_id>" . intval($afterId);
    $sql = "SELECT d.v_id,d.v_name,d.v_enname,d.v_nickname,d.v_publishyear,d.v_publisharea,d.v_director,d.v_actor,d.v_pic,d.tid,d.v_addtime,d.v_hit,d.v_recycled,d.v_total,"
         . " c.body AS content_body, p.body AS play_body, p.body1 AS down_body"
         . " FROM sea_data d"
         . " LEFT JOIN sea_content c ON c.v_id=d.v_id"
         . " LEFT JOIN sea_playdata p ON p.v_id=d.v_id"
         . $where
         . " ORDER BY d.v_id ASC LIMIT 0," . $limit;
    $dsql->SetQuery($sql);
    $dsql->Execute('dedup_scope_rows');
    $rows = array();
    while($r = $dsql->GetArray('dedup_scope_rows'))
    {
        $rows[] = $r;
    }
    return $rows;
}

function dedup_build_fp_chunk($dsql, $scope, $afterId, $limit)
{
    $rows = dedup_fetch_scope_rows($dsql, $scope, $afterId, $limit);
    if(empty($rows)) return array('processed' => 0, 'last_id' => $afterId, 'done' => true);

    $vids = array();
    foreach($rows as $r) $vids[] = intval($r['v_id']);
    $vidList = implode(',', $vids);

    $dsql->ExecuteNoneQuery("DELETE FROM sea_dedup_key WHERE v_id IN (" . $vidList . ")");
    $dsql->ExecuteNoneQuery("DELETE FROM sea_dedup_fp WHERE v_id IN (" . $vidList . ")");

    $fpValues = array();
    $keyValues = array();
    $lastId = $afterId;
    foreach($rows as $r)
    {
        $vid = intval($r['v_id']);
        $lastId = max($lastId, $vid);
        $built = dedup_build_fp($r);
        $fp = $built['fp'];
        $fpValues[] = "(" . $vid . ",'" . $dsql->realescape($fp['title_norm']) . "','" . $fp['title_hash'] . "','" . $fp['title_year_hash'] . "',"
            . intval($fp['year']) . ",'" . $dsql->realescape($fp['area']) . "'," . intval($fp['tid']) . ",'" . $fp['content_hash'] . "','" . $fp['content_simhash'] . "','"
            . $fp['url_set_hash'] . "'," . intval($fp['url_count']) . "," . intval($fp['has_down']) . "," . intval($fp['complete_score']) . ","
            . intval($fp['source_ver']) . "," . intval($fp['updated_at']) . ")";
        foreach($built['keys'] as $k)
        {
            $keyValues[] = "(" . $vid . "," . intval($k['key_type']) . ",'" . $k['key_hash'] . "','" . $dsql->realescape(isset($k['extra']) ? $k['extra'] : '') . "')";
        }
    }
    foreach(array_chunk($fpValues, 50) as $chunk)
    {
        $dsql->ExecuteNoneQuery("INSERT INTO sea_dedup_fp (v_id,title_norm,title_hash,title_year_hash,year,area,tid,content_hash,content_simhash,url_set_hash,url_count,has_down,complete_score,source_ver,updated_at) VALUES " . implode(',', $chunk));
    }
    foreach(array_chunk($keyValues, 400) as $chunk)
    {
        $dsql->ExecuteNoneQuery("INSERT IGNORE INTO sea_dedup_key (v_id,key_type,key_hash,extra) VALUES " . implode(',', $chunk));
    }
    return array('processed' => count($rows), 'last_id' => $lastId, 'done' => count($rows) < $limit);
}

/* ================= 候选生成 ================= */

function dedup_candidate_rule_count()
{
    return 6;
}

/**
 * 执行第 $ruleIndex 条候选召回 SQL（集合级插入，INSERT IGNORE 去重）
 */
function dedup_candidate_rule($dsql, $taskId, $ruleIndex, $now)
{
    $taskId = intval($taskId);
    $now = intval($now);
    // 未勾选的检测规则跳过对应候选召回，减少无用候选对
    $task = dedup_task_get($dsql, $taskId);
    $scope = ($task && isset($task['scope']) && is_array($task['scope'])) ? $task['scope'] : array();
    $rules = isset($scope['rules']) && is_array($scope['rules']) ? $scope['rules'] : array();
    $ruleMap = array(0 => 'title', 1 => 'title_year', 2 => 'content', 3 => 'alias', 4 => 'url', 5 => 'content');
    $ri = intval($ruleIndex);
    if(!empty($rules) && isset($ruleMap[$ri]) && empty($rules[$ruleMap[$ri]]))
    {
        $row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_dedup_pair WHERE task_id={$taskId}");
        return is_array($row) ? intval($row['c']) : 0;
    }
    $base = "INSERT IGNORE INTO sea_dedup_pair (task_id,a_id,b_id,created_at,updated_at) ";
    switch(intval($ruleIndex))
    {
        case 0:
            $sql = $base . "SELECT {$taskId}, a.v_id, b.v_id, {$now}, {$now} FROM sea_dedup_fp a INNER JOIN sea_dedup_fp b ON b.title_hash=a.title_hash AND a.title_hash<>'' AND a.v_id<b.v_id";
            break;
        case 1:
            $sql = $base . "SELECT {$taskId}, a.v_id, b.v_id, {$now}, {$now} FROM sea_dedup_fp a INNER JOIN sea_dedup_fp b ON b.title_year_hash=a.title_year_hash AND a.title_year_hash<>'' AND a.v_id<b.v_id";
            break;
        case 2:
            $sql = $base . "SELECT {$taskId}, a.v_id, b.v_id, {$now}, {$now} FROM sea_dedup_fp a INNER JOIN sea_dedup_fp b ON b.content_hash=a.content_hash AND a.content_hash<>'' AND a.v_id<b.v_id";
            break;
        case 3:
            $sql = $base . "SELECT {$taskId}, ka.v_id, kb.v_id, {$now}, {$now} FROM sea_dedup_key ka INNER JOIN sea_dedup_key kb ON kb.key_type=ka.key_type AND kb.key_hash=ka.key_hash AND ka.key_type IN (1,2) AND ka.v_id<kb.v_id";
            break;
        case 4:
            $sql = $base . "SELECT {$taskId}, ka.v_id, kb.v_id, {$now}, {$now} FROM sea_dedup_key ka INNER JOIN sea_dedup_key kb ON kb.key_type=ka.key_type AND kb.key_hash=ka.key_hash AND ka.key_type=3 AND ka.v_id<kb.v_id";
            break;
        default:
            $sql = $base . "SELECT {$taskId}, ka.v_id, kb.v_id, {$now}, {$now} FROM sea_dedup_key ka INNER JOIN sea_dedup_key kb ON kb.key_type=ka.key_type AND kb.key_hash=ka.key_hash AND ka.key_type=4 AND ka.v_id<kb.v_id";
            break;
    }
    $dsql->ExecuteNoneQuery($sql);
    $row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_dedup_pair WHERE task_id={$taskId}");
    return is_array($row) ? intval($row['c']) : 0;
}

/* ================= 评分 ================= */

function dedup_score_pairs_chunk($dsql, $taskId, $limit)
{
    $taskId = intval($taskId);
    $limit = max(1, intval($limit));
    $dsql->SetQuery("SELECT * FROM sea_dedup_pair WHERE task_id={$taskId} AND level=0 ORDER BY id ASC LIMIT 0,{$limit}");
    $dsql->Execute('dedup_unscored');
    $pairs = array();
    while($p = $dsql->GetArray('dedup_unscored')) $pairs[] = $p;
    if(empty($pairs)) return array('processed' => 0, 'done' => true, 'keep' => 0);

    $task = dedup_task_get($dsql, $taskId);
    $scope = $task ? $task['scope'] : array();
    $rules = isset($scope['rules']) && is_array($scope['rules']) ? $scope['rules'] : array();
    $threshold = isset($scope['threshold']) ? floatval($scope['threshold']) : 0.85;
    $allowCross = isset($scope['allow_cross_tid']) ? (bool)$scope['allow_cross_tid'] : true;

    $ids = array();
    foreach($pairs as $p) { $ids[] = intval($p['a_id']); $ids[] = intval($p['b_id']); }
    $ids = array_values(array_unique($ids));
    $idList = implode(',', $ids);

    $fpMap = array();
    $dsql->SetQuery("SELECT * FROM sea_dedup_fp WHERE v_id IN ({$idList})");
    $dsql->Execute('dedup_fp_map');
    while($r = $dsql->GetArray('dedup_fp_map')) $fpMap[intval($r['v_id'])] = $r;

    $keyMap = array();
    $dsql->SetQuery("SELECT v_id,key_type,key_hash FROM sea_dedup_key WHERE key_type IN (1,2,3) AND v_id IN ({$idList})");
    $dsql->Execute('dedup_key_map');
    while($k = $dsql->GetArray('dedup_key_map'))
    {
        $keyMap[intval($k['v_id'])][intval($k['key_type'])][$k['key_hash']] = 1;
    }

    // 已标记“非重复”的记录对在后续扫描中跳过
    $ignoreMap = array();
    $dsql->SetQuery("SELECT a_id,b_id FROM sea_dedup_ignore WHERE a_id IN ({$idList}) AND b_id IN ({$idList})");
    $dsql->Execute('dedup_ignore_map');
    while($ig = $dsql->GetArray('dedup_ignore_map'))
    {
        $ia = intval($ig['a_id']);
        $ib = intval($ig['b_id']);
        $ignoreMap[min($ia, $ib) . '-' . max($ia, $ib)] = 1;
    }

    $keep = 0;
    foreach($pairs as $p)
    {
        $a = intval($p['a_id']);
        $b = intval($p['b_id']);
        if(isset($ignoreMap[$a . '-' . $b]))
        {
            $dsql->ExecuteNoneQuery("DELETE FROM sea_dedup_pair WHERE id=" . intval($p['id']));
            continue;
        }
        if(!isset($fpMap[$a]) || !isset($fpMap[$b]))
        {
            $dsql->ExecuteNoneQuery("DELETE FROM sea_dedup_pair WHERE id=" . intval($p['id']));
            continue;
        }
        $fa = $fpMap[$a];
        $fb = $fpMap[$b];
        $score = 0.0;
        $hit = array();
        $conflicts = array();

        $sameTitle = ($fa['title_hash'] !== '' && $fa['title_hash'] === $fb['title_hash']);
        if($sameTitle && !empty($rules['title']))
        {
            $score += 0.35;
            $hit[] = 'R1:title';
        }
        $yearA = intval($fa['year']);
        $yearB = intval($fb['year']);
        $areaA = trim((string)$fa['area']);
        $areaB = trim((string)$fb['area']);
        $sameYearArea = ($yearA > 0 && $yearA === $yearB && $areaA !== '' && $areaA === $areaB);
        if($sameYearArea && !empty($rules['title_year']))
        {
            $score += 0.15;
            $hit[] = 'R2:year_area';
        }
        // 别名/英文名交叉
        if(!empty($rules['alias']))
        {
            $aliasHit = false;
            foreach(array(1, 2) as $kt)
            {
                $ka = isset($keyMap[$a][$kt]) ? $keyMap[$a][$kt] : array();
                $kb = isset($keyMap[$b][$kt]) ? $keyMap[$b][$kt] : array();
                if(!empty($ka) && !empty($kb) && count(array_intersect_key($ka, $kb)) > 0)
                {
                    $aliasHit = true;
                    break;
                }
            }
            if($aliasHit)
            {
                $score += 0.15;
                $hit[] = 'R3:alias';
            }
        }
        // 播放地址重叠
        $jaccard = 0.0;
        $shared = 0;
        if(!empty($rules['url']))
        {
            $ua = isset($keyMap[$a][3]) ? $keyMap[$a][3] : array();
            $ub = isset($keyMap[$b][3]) ? $keyMap[$b][3] : array();
            $shared = count(array_intersect_key($ua, $ub));
            $union = count($ua + $ub);
            if($shared > 0 && $union > 0)
            {
                $jaccard = $shared / $union;
                $score += min(0.20, 0.10 + 0.10 * $jaccard);
                $hit[] = 'R4:url_overlap';
            }
        }
        // 正文相似
        $contentSim = 0.0;
        if(!empty($rules['content']))
        {
            if($fa['content_hash'] !== '' && $fa['content_hash'] === $fb['content_hash'])
            {
                $contentSim = 1.0;
                $score += 0.10;
                $hit[] = 'R5:content_hash';
            }
            elseif(strlen($fa['content_simhash']) === 16 && strlen($fb['content_simhash']) === 16)
            {
                $dist = dedup_hamming_hex($fa['content_simhash'], $fb['content_simhash']);
                $contentSim = max(0.0, 1.0 - $dist / 64.0);
                if($contentSim >= $threshold)
                {
                    $score += 0.10 * $contentSim;
                    $hit[] = 'R5:content_sim';
                }
            }
        }
        if(intval($fa['tid']) === intval($fb['tid']) && !empty($rules['tid']))
        {
            $score += 0.05;
            $hit[] = 'R6:same_tid';
        }
        // 冲突惩罚
        $yearConflict = false;
        if($yearA > 0 && $yearB > 0 && abs($yearA - $yearB) >= 2)
        {
            $yearConflict = true;
            $score -= 0.30;
            $conflicts[] = 'year_gap';
        }
        if(!$allowCross && intval($fa['tid']) !== intval($fb['tid']))
        {
            $dsql->ExecuteNoneQuery("DELETE FROM sea_dedup_pair WHERE id=" . intval($p['id']));
            continue;
        }
        $score = max(0.0, min(1.0, $score));

        $level = 0;
        $strongExact = ($sameTitle && $sameYearArea && count($hit) >= 3 && $score >= 0.85);
        if((($score >= 0.90 && count($hit) >= 2) || $strongExact) && !$yearConflict) $level = 1;
        elseif($score >= 0.75) $level = 2;
        elseif($score >= 0.55) $level = 3;

        if($level === 0)
        {
            $dsql->ExecuteNoneQuery("DELETE FROM sea_dedup_pair WHERE id=" . intval($p['id']));
            continue;
        }
        if($yearConflict && $level === 1) $level = 2;
        $detail = array(
            'rules' => $hit,
            'url_jaccard' => round($jaccard, 4),
            'content_similarity' => round($contentSim, 4),
            'conflicts' => $conflicts,
            'note' => $yearConflict ? '同名不同年，建议人工复核' : '',
        );
        $dsql->ExecuteNoneQuery("UPDATE sea_dedup_pair SET score=" . round($score, 2) . ",level=" . $level
            . ",match_json='" . $dsql->realescape(json_encode($detail, JSON_UNESCAPED_UNICODE)) . "',updated_at=" . time()
            . " WHERE id=" . intval($p['id']));
        $keep++;
    }
    // 统计剩余未评分
    $row = $dsql->GetOne("SELECT COUNT(*) AS c FROM sea_dedup_pair WHERE task_id={$taskId} AND level=0");
    $left = is_array($row) ? intval($row['c']) : 0;
    return array('processed' => count($pairs), 'done' => ($left === 0), 'keep' => $keep);
}

/* ================= 聚类 ================= */

function dedup_master_recommend($fp, $data)
{
    $score = 0.0;
    if($fp)
    {
        $score += min(9, intval($fp['complete_score'])) / 9.0 * 40.0;
        if(intval($fp['url_count']) > 0) $score += 20.0;
        if(intval($fp['has_down']) > 0) $score += 10.0;
    }
    $hit = $data && isset($data['v_hit']) ? intval($data['v_hit']) : 0;
    $score += min($hit, 10000) / 10000.0 * 15.0;
    $score += 10.0; // 加入时间项：同组内相对比较
    if($data && intval($data['v_recycled']) === 0) $score += 5.0;
    return round($score, 2);
}

function dedup_cluster_task($dsql, $taskId)
{
    $taskId = intval($taskId);
    $dsql->ExecuteNoneQuery("DELETE FROM sea_dedup_cluster WHERE task_id={$taskId}");
    $dsql->SetQuery("SELECT * FROM sea_dedup_pair WHERE task_id={$taskId} AND level IN (1,2,3) AND status=0 ORDER BY score DESC, id ASC");
    $dsql->Execute('dedup_cluster_pairs');
    $parent = array();
    $find = function($x) use (&$parent, &$find) {
        if(!isset($parent[$x])) $parent[$x] = $x;
        if($parent[$x] !== $x) $parent[$x] = $find($parent[$x]);
        return $parent[$x];
    };
    $union = function($a, $b) use (&$parent, $find) {
        $ra = $find($a);
        $rb = $find($b);
        if($ra !== $rb) $parent[$rb] = $ra;
    };
    $pairRows = array();
    while($p = $dsql->GetArray('dedup_cluster_pairs'))
    {
        $a = intval($p['a_id']);
        $b = intval($p['b_id']);
        $union($a, $b);
        $pairRows[] = $p;
    }
    if(empty($pairRows)) return 0;

    $groups = array();
    foreach($pairRows as $p)
    {
        $root = $find(intval($p['a_id']));
        if(!isset($groups[$root])) $groups[$root] = array('members' => array(), 'pairs' => array());
        $groups[$root]['members'][intval($p['a_id'])] = 1;
        $groups[$root]['members'][intval($p['b_id'])] = 1;
        $groups[$root]['pairs'][] = $p;
    }

    $allIds = array();
    foreach($groups as $g) $allIds = array_merge($allIds, array_keys($g['members']));
    $allIds = array_values(array_unique($allIds));
    $dataMap = array();
    $fpMap = array();
    if(!empty($allIds))
    {
        $idList = implode(',', $allIds);
        $dsql->SetQuery("SELECT v_id,v_name,v_hit,v_addtime,v_recycled,v_publishyear,v_publisharea,tid FROM sea_data WHERE v_id IN ({$idList})");
        $dsql->Execute('dedup_cluster_data');
        while($d = $dsql->GetArray('dedup_cluster_data')) $dataMap[intval($d['v_id'])] = $d;
        $dsql->SetQuery("SELECT * FROM sea_dedup_fp WHERE v_id IN ({$idList})");
        $dsql->Execute('dedup_cluster_fp');
        while($f = $dsql->GetArray('dedup_cluster_fp')) $fpMap[intval($f['v_id'])] = $f;
    }

    $now = time();
    $created = 0;
    foreach($groups as $g)
    {
        $members = array_keys($g['members']);
        if(count($members) < 2) continue;
        $scored = array();
        foreach($members as $vid)
        {
            $scored[$vid] = dedup_master_recommend(isset($fpMap[$vid]) ? $fpMap[$vid] : null, isset($dataMap[$vid]) ? $dataMap[$vid] : null);
        }
        uksort($scored, function($x, $y) use ($scored) {
            if($scored[$x] == $scored[$y]) return $x < $y ? -1 : 1;
            return $scored[$x] < $scored[$y] ? 1 : -1;
        });
        $sorted = array_keys($scored);
        $master = max($members);
        $maxLevel = 9;
        $maxScore = 0;
        $bestPair = null;
        foreach($g['pairs'] as $p)
        {
            if(intval($p['level']) < $maxLevel) $maxLevel = intval($p['level']);
            if(floatval($p['score']) > $maxScore) { $maxScore = floatval($p['score']); $bestPair = $p; }
        }
        $clusterKey = md5(implode(',', $sorted));
        $matchJson = $bestPair ? (string)$bestPair['match_json'] : '';
        $sql = "INSERT INTO sea_dedup_cluster (task_id,cluster_key,member_ids,master_id,level,score,match_json,status,created_at,updated_at) VALUES ("
            . $taskId . ",'" . $clusterKey . "','" . implode(',', $sorted) . "'," . intval($master) . "," . intval($maxLevel) . ","
            . round($maxScore, 2) . ",'" . $dsql->realescape($matchJson) . "',0,{$now},{$now})";
        $dsql->ExecuteNoneQuery($sql);
        $created++;
    }
    return $created;
}

/* ================= 分组详情 ================= */

function dedup_group_detail($dsql, $clusterId)
{
    $cluster = $dsql->GetOne("SELECT * FROM sea_dedup_cluster WHERE id=" . intval($clusterId));
    if(!is_array($cluster)) return null;
    $members = array_values(array_filter(array_map('intval', explode(',', (string)$cluster['member_ids']))));
    if(empty($members)) return null;
    // 默认主记录统一取 ID 最大的记录
    $cluster['master_id'] = max($members);
    $idList = implode(',', $members);
    $rows = array();
    $dsql->SetQuery("SELECT d.*, t.tname, c.body AS content_body, p.body AS play_body, p.body1 AS down_body FROM sea_data d LEFT JOIN sea_type t ON t.tid=d.tid LEFT JOIN sea_content c ON c.v_id=d.v_id LEFT JOIN sea_playdata p ON p.v_id=d.v_id WHERE d.v_id IN ({$idList})");
    $dsql->Execute('dedup_detail_rows');
    while($r = $dsql->GetArray('dedup_detail_rows')) $rows[intval($r['v_id'])] = $r;
    $outRows = array();
    foreach($members as $vid)
    {
        if(!isset($rows[$vid])) continue;
        $r = $rows[$vid];
        $content = dedup_plain_text(isset($r['content_body']) ? $r['content_body'] : '');
        $playSources = array();
        if(function_exists('meili_parse_playdata'))
        {
            $pd = meili_parse_playdata(isset($r['play_body']) ? $r['play_body'] : '');
            $playSources = isset($pd['froms']) ? $pd['froms'] : array();
        }
        $outRows[] = array(
            'v_id' => $vid,
            'v_name' => (string)$r['v_name'],
            'v_enname' => (string)$r['v_enname'],
            'v_nickname' => (string)$r['v_nickname'],
            'v_publishyear' => (string)$r['v_publishyear'],
            'v_publisharea' => (string)$r['v_publisharea'],
            'v_lang' => (string)$r['v_lang'],
            'tid' => intval($r['tid']),
            'tname' => (string)$r['tname'],
            'v_director' => (string)$r['v_director'],
            'v_actor' => (string)$r['v_actor'],
            'v_total' => (string)$r['v_total'],
            'v_tags' => (string)$r['v_tags'],
            'v_hit' => intval($r['v_hit']),
            'v_addtime' => intval($r['v_addtime']),
            'v_addtime_text' => date('Y-m-d H:i', intval($r['v_addtime'])),
            'v_pic' => (string)$r['v_pic'],
            'v_recycled' => intval($r['v_recycled']),
            'v_isunion' => intval($r['v_isunion']),
            'content_excerpt' => function_exists('mb_substr') ? mb_substr($content, 0, 160, 'UTF-8') : substr($content, 0, 160),
            'content_len' => function_exists('mb_strlen') ? mb_strlen($content, 'UTF-8') : strlen($content),
            'play_count' => count($playSources),
            'play_sources' => $playSources,
            'has_play' => trim((string)$r['play_body']) !== '' ? 1 : 0,
            'has_down' => trim((string)$r['down_body']) !== '' ? 1 : 0,
        );
    }
    $cluster['match_detail'] = json_decode(isset($cluster['match_json']) ? $cluster['match_json'] : '', true);
    return array('cluster' => $cluster, 'rows' => $outRows);
}

/* ================= 快照 / 删除 / 恢复 ================= */

function dedup_collect_tags($dsql, $vid)
{
    $vid = intval($vid);
    $tags = array();
    $dsql->SetQuery("SELECT tag,tagid,vids FROM sea_tags WHERE vids LIKE '%{$vid}%'");
    $dsql->Execute('dedup_tags_collect');
    while($t = $dsql->GetArray('dedup_tags_collect'))
    {
        $list = array_filter(array_map('trim', explode(',', (string)$t['vids'])));
        if(in_array((string)$vid, $list, true)) $tags[] = (string)$t['tag'];
    }
    return $tags;
}

function dedup_snapshot_video($dsql, $vid)
{
    $vid = intval($vid);
    $snap = array('v_id' => $vid, 'tables' => array(), 'tags' => dedup_collect_tags($dsql, $vid));
    foreach(array('sea_data', 'sea_content', 'sea_playdata', 'sea_v_episode', 'sea_v_role', 'sea_v_cast') as $table)
    {
        $dsql->SetQuery("SELECT * FROM {$table} WHERE v_id={$vid}");
        $dsql->Execute('dedup_snap_' . $table);
        $rows = array();
        while($r = $dsql->GetArray('dedup_snap_' . $table))
        {
            $clean = array();
            foreach($r as $col => $val)
            {
                if(is_string($col)) $clean[$col] = $val;
            }
            if(!empty($clean)) $rows[] = $clean;
        }
        $snap['tables'][$table] = $rows;
    }
    return $snap;
}

function dedup_clean_tags($dsql, $vid)
{
    $vid = intval($vid);
    $dsql->SetQuery("SELECT tagid,vids FROM sea_tags WHERE vids LIKE '%{$vid}%'");
    $dsql->Execute('dedup_tags_clean');
    $rows = array();
    while($t = $dsql->GetArray('dedup_tags_clean')) $rows[] = $t;
    foreach($rows as $t)
    {
        $list = array_filter(array_map('trim', explode(',', (string)$t['vids'])), function($x) use ($vid) { return $x !== '' && $x !== (string)$vid; });
        $newVids = implode(',', $list);
        $cnt = count($list);
        if($cnt <= 0)
        {
            $dsql->ExecuteNoneQuery("DELETE FROM sea_tags WHERE tagid=" . intval($t['tagid']));
        }
        else
        {
            $dsql->ExecuteNoneQuery("UPDATE sea_tags SET vids='" . $dsql->realescape($newVids) . "',usenum={$cnt} WHERE tagid=" . intval($t['tagid']));
        }
    }
}

function dedup_restore_tags($dsql, $vid, $tags)
{
    $vid = intval($vid);
    if(empty($tags) || !is_array($tags)) return;
    foreach($tags as $tag)
    {
        $tag = trim((string)$tag);
        if($tag === '') continue;
        $row = $dsql->GetOne("SELECT tagid,vids FROM sea_tags WHERE tag='" . $dsql->realescape($tag) . "' LIMIT 1");
        if(is_array($row))
        {
            $list = array_filter(array_map('trim', explode(',', (string)$row['vids'])), function($x) { return $x !== ''; });
            if(!in_array((string)$vid, $list, true)) $list[] = (string)$vid;
            $dsql->ExecuteNoneQuery("UPDATE sea_tags SET vids='" . $dsql->realescape(implode(',', $list)) . "',usenum=" . count($list) . " WHERE tagid=" . intval($row['tagid']));
        }
        else
        {
            $dsql->ExecuteNoneQuery("INSERT INTO sea_tags (tag,usenum,vids) VALUES ('" . $dsql->realescape($tag) . "',1,'{$vid}')");
        }
    }
}

function dedup_delete_video_data($dsql, $vid)
{
    $vid = intval($vid);
    foreach(array('sea_data', 'sea_content', 'sea_playdata', 'sea_v_episode', 'sea_v_role', 'sea_v_cast') as $table)
    {
        $dsql->ExecuteNoneQuery("DELETE FROM {$table} WHERE v_id={$vid}");
    }
    $dsql->ExecuteNoneQuery("DELETE FROM sea_dedup_fp WHERE v_id={$vid}");
    $dsql->ExecuteNoneQuery("DELETE FROM sea_dedup_key WHERE v_id={$vid}");
    dedup_clean_tags($dsql, $vid);
    dedup_meili_sync($vid, 'delete');
}

function dedup_cleanup_expired_logs($dsql)
{
    $cfg = dedup_load_config();
    $days = max(1, intval($cfg['dedup_log_days']));
    $cutoff = time() - $days * 86400;
    return max(0, intval($dsql->ExecuteNoneQuery2("DELETE FROM sea_dedup_log WHERE created_at > 0 AND created_at < {$cutoff}")));
}

function dedup_log_insert($dsql, $taskId, $clusterId, $action, $masterId, array $targetIds, $detail, $adminId)
{
    $sql = "INSERT INTO sea_dedup_log (task_id,cluster_id,action,master_id,target_ids,detail_json,admin_id,created_at) VALUES ("
        . intval($taskId) . "," . intval($clusterId) . ",'" . $dsql->realescape($action) . "'," . intval($masterId) . ",'"
        . $dsql->realescape(implode(',', array_map('intval', $targetIds))) . "','"
        . $dsql->realescape(json_encode($detail, JSON_UNESCAPED_UNICODE)) . "','" . $dsql->realescape($adminId) . "'," . time() . ")";
    $dsql->ExecuteNoneQuery($sql);
    return intval($dsql->GetLastID());
}

function dedup_merge_play_body($master, $target)
{
    $master = trim((string)$master);
    $target = trim((string)$target);
    if($master === '') return $target;
    if($target === '') return $master;
    $blocks = array();
    foreach(array($master, $target) as $body)
    {
        foreach(explode('$$$', $body) as $b)
        {
            $b = trim($b);
            if($b === '') continue;
            $blocks[$b] = 1;
        }
    }
    return implode('$$$', array_keys($blocks));
}

function dedup_apply_group($dsql, $clusterId, $masterId, $action, $options, $adminId)
{
    $cfg = dedup_load_config();
    $cluster = $dsql->GetOne("SELECT * FROM sea_dedup_cluster WHERE id=" . intval($clusterId));
    if(!is_array($cluster)) throw new Exception('分组不存在');
    if(intval($cluster['status']) === 2) throw new Exception('该分组已处理');
    $members = array_values(array_filter(array_map('intval', explode(',', (string)$cluster['member_ids']))));
    $masterId = intval($masterId);
    if(!in_array($masterId, $members, true)) throw new Exception('主记录不在分组内');
    $targets = array_values(array_filter($members, function($x) use ($masterId) { return $x !== $masterId; }));
    if(empty($targets)) throw new Exception('没有需要处理的重复记录');
    if(!in_array($action, array('merge', 'merge_hide', 'delete', 'hide'), true)) throw new Exception('不支持的操作');

    $masterRow = $dsql->GetOne("SELECT * FROM sea_data WHERE v_id={$masterId}");
    if(!is_array($masterRow)) throw new Exception('主记录不存在');

    $dsql->ExecuteNoneQuery("START TRANSACTION");
    try
    {
        $trashIds = array();
        $purgeAfter = time() + intval($cfg['dedup_trash_days']) * 86400;
        $merged = array();

        if($action === 'merge' || $action === 'merge_hide')
        {
            $fillEmpty = !empty($options['fill_empty']);
            $mergePlay = !empty($options['merge_play']);
            $mergeDown = !empty($options['merge_down']);
            $transferExtra = !empty($options['transfer_extra']);
            $longerContent = !empty($options['longer_content']);

            $masterContentRow = $dsql->GetOne("SELECT body FROM sea_content WHERE v_id={$masterId}");
            $masterBody = is_array($masterContentRow) ? (string)$masterContentRow['body'] : '';
            $masterPlayRow = $dsql->GetOne("SELECT body,body1 FROM sea_playdata WHERE v_id={$masterId}");
            $masterPlay = is_array($masterPlayRow) ? (string)$masterPlayRow['body'] : '';
            $masterDown = is_array($masterPlayRow) ? (string)$masterPlayRow['body1'] : '';
            $sets = array();
            $masterTags = array_filter(array_map('trim', explode(',', (string)$masterRow['v_tags'])));

            foreach($targets as $tid)
            {
                $trow = $dsql->GetOne("SELECT * FROM sea_data WHERE v_id={$tid}");
                if(!is_array($trow)) continue;
                if($fillEmpty)
                {
                    $scalarMap = array(
                        'v_enname' => 'v_enname', 'v_nickname' => 'v_nickname', 'v_director' => 'v_director',
                        'v_actor' => 'v_actor', 'v_publishyear' => 'v_publishyear', 'v_publisharea' => 'v_publisharea',
                        'v_lang' => 'v_lang', 'v_total' => 'v_total', 'v_jq' => 'v_jq', 'v_pic' => 'v_pic'
                    );
                    foreach($scalarMap as $field)
                    {
                        $mv = isset($masterRow[$field]) ? trim((string)$masterRow[$field]) : '';
                        $tv = isset($trow[$field]) ? trim((string)$trow[$field]) : '';
                        if(($mv === '' || $mv === '0') && $tv !== '' && $tv !== '0')
                        {
                            $masterRow[$field] = $tv;
                            $sets[$field] = "`{$field}`='" . $dsql->realescape($tv) . "'";
                        }
                    }
                    // 标签合并去重（限制长度）
                    $ttags = array_filter(array_map('trim', explode(',', (string)$trow['v_tags'])));
                    foreach($ttags as $tg)
                    {
                        if($tg !== '' && !in_array($tg, $masterTags, true)) $masterTags[] = $tg;
                    }
                }
                if($longerContent)
                {
                    $tc = $dsql->GetOne("SELECT body FROM sea_content WHERE v_id={$tid}");
                    $tbody = is_array($tc) ? (string)$tc['body'] : '';
                    if(strlen($tbody) > strlen($masterBody))
                    {
                        $masterBody = $tbody;
                        $merged['content'] = true;
                    }
                }
                $tp = $dsql->GetOne("SELECT body,body1 FROM sea_playdata WHERE v_id={$tid}");
                if($mergePlay && is_array($tp))
                {
                    $newPlay = dedup_merge_play_body($masterPlay, (string)$tp['body']);
                    if($newPlay !== $masterPlay) { $masterPlay = $newPlay; $merged['play'] = true; }
                }
                if($mergeDown && is_array($tp))
                {
                    $newDown = dedup_merge_play_body($masterDown, (string)$tp['body1']);
                    if($newDown !== $masterDown) { $masterDown = $newDown; $merged['down'] = true; }
                }
                if($transferExtra)
                {
                    foreach(array('sea_v_episode', 'sea_v_role', 'sea_v_cast') as $extraTable)
                    {
                        $cntRow = $dsql->GetOne("SELECT COUNT(*) AS c FROM {$extraTable} WHERE v_id={$masterId}");
                        $cnt = is_array($cntRow) ? intval($cntRow['c']) : 0;
                        if($cnt === 0)
                        {
                            $dsql->ExecuteNoneQuery("UPDATE {$extraTable} SET v_id={$masterId} WHERE v_id={$tid}");
                        }
                    }
                }
            }
            if(!empty($masterTags))
            {
                $tagsStr = implode(',', $masterTags);
                if(function_exists('cn_substrR')) $tagsStr = cn_substrR($tagsStr, 30);
                $sets['v_tags'] = "`v_tags`='" . $dsql->realescape($tagsStr) . "'";
            }
            if(!empty($sets))
            {
                if(!$dsql->ExecuteNoneQuery("UPDATE sea_data SET " . implode(',', $sets) . " WHERE v_id={$masterId}"))
                    throw new Exception('更新主记录失败');
            }
            if(!empty($merged['content']) || trim($masterBody) !== '')
            {
                $bodySql = $dsql->realescape($masterBody);
                $exists = $dsql->GetOne("SELECT v_id FROM sea_content WHERE v_id={$masterId}");
                if(is_array($exists)) $dsql->ExecuteNoneQuery("UPDATE sea_content SET body='{$bodySql}' WHERE v_id={$masterId}");
                else $dsql->ExecuteNoneQuery("INSERT INTO sea_content (v_id,tid,body) VALUES ({$masterId}," . intval($masterRow['tid']) . ",'{$bodySql}')");
            }
            if($mergePlay || $mergeDown)
            {
                $exists = $dsql->GetOne("SELECT v_id FROM sea_playdata WHERE v_id={$masterId}");
                $playSql = $dsql->realescape($masterPlay);
                $downSql = $dsql->realescape($masterDown);
                if(is_array($exists)) $dsql->ExecuteNoneQuery("UPDATE sea_playdata SET body='{$playSql}',body1='{$downSql}' WHERE v_id={$masterId}");
                else $dsql->ExecuteNoneQuery("INSERT INTO sea_playdata (v_id,tid,body,body1) VALUES ({$masterId}," . intval($masterRow['tid']) . ",'{$playSql}','{$downSql}')");
            }
        }

        if($action === 'merge' || $action === 'delete')
        {
            foreach($targets as $tid)
            {
                $trow = $dsql->GetOne("SELECT v_id,v_name FROM sea_data WHERE v_id={$tid}");
                if(!is_array($trow)) continue;
                $snap = dedup_snapshot_video($dsql, $tid);
                $snapJson = json_encode($snap, JSON_UNESCAPED_UNICODE);
                $trashSql = "INSERT INTO sea_dedup_trash (v_id,title,snapshot_json,created_at,restored_at,purge_after) VALUES ("
                    . $tid . ",'" . $dsql->realescape((string)$trow['v_name']) . "','" . $dsql->realescape($snapJson) . "'," . time() . ",0,{$purgeAfter})";
                if(!$dsql->ExecuteNoneQuery($trashSql)) throw new Exception('写入回收站失败，已中止删除');
                $trashId = intval($dsql->GetLastID());
                $trashIds[$tid] = $trashId;
                dedup_delete_video_data($dsql, $tid);
            }
        }
        elseif($action === 'hide' || $action === 'merge_hide')
        {
            // 隐藏 + 锁定：不删除影片，采集时自动跳过，避免重新入库
            foreach($targets as $tid)
            {
                $dsql->ExecuteNoneQuery("UPDATE sea_data SET v_recycled=1, v_isunion='1' WHERE v_id={$tid}");
                dedup_meili_sync($tid, 'upsert');
            }
        }

        if($action === 'merge' || $action === 'merge_hide')
        {
            dedup_meili_sync($masterId, 'upsert');
            if(function_exists('clearTypeCache')) @clearTypeCache();
        }

        $logDetail = array('action' => $action, 'options' => $options, 'trash_ids' => $trashIds, 'merged' => array_keys($merged), 'hide_lock' => in_array($action, array('hide', 'merge_hide'), true) ? 1 : 0);
        $logId = dedup_log_insert($dsql, intval($cluster['task_id']), intval($cluster['id']), $action, $masterId, $targets, $logDetail, $adminId);
        if(!empty($trashIds))
        {
            $dsql->ExecuteNoneQuery("UPDATE sea_dedup_trash SET log_id=" . intval($logId) . " WHERE id IN (" . implode(',', array_map('intval', $trashIds)) . ")");
        }
        $dsql->ExecuteNoneQuery("UPDATE sea_dedup_cluster SET status=2,handled_by='" . $dsql->realescape($adminId) . "',handled_at=" . time() . ",updated_at=" . time() . " WHERE id=" . intval($clusterId));
        $dsql->ExecuteNoneQuery("UPDATE sea_dedup_pair SET status=2,updated_at=" . time() . " WHERE task_id=" . intval($cluster['task_id']) . " AND a_id IN (" . implode(',', $members) . ") AND b_id IN (" . implode(',', $members) . ")");
        $dsql->ExecuteNoneQuery("COMMIT");
        return array('ok' => true, 'action' => $action, 'master_id' => $masterId, 'targets' => $targets, 'trash_ids' => $trashIds, 'log_id' => $logId);
    }
    catch(Exception $e)
    {
        $dsql->ExecuteNoneQuery("ROLLBACK");
        throw $e;
    }
}

function dedup_restore_trash($dsql, $trashId, $adminId)
{
    $row = $dsql->GetOne("SELECT * FROM sea_dedup_trash WHERE id=" . intval($trashId));
    if(!is_array($row)) throw new Exception('回收站记录不存在');
    if(intval($row['restored_at']) > 0) throw new Exception('该记录已恢复');
    $vid = intval($row['v_id']);
    $exists = $dsql->GetOne("SELECT v_id FROM sea_data WHERE v_id={$vid}");
    if(is_array($exists)) throw new Exception('目标 ID 已被占用，无法自动恢复');
    $snap = json_decode((string)$row['snapshot_json'], true);
    if(!is_array($snap) || empty($snap['tables'])) throw new Exception('快照数据损坏');

    $dsql->ExecuteNoneQuery("START TRANSACTION");
    try
    {
        foreach($snap['tables'] as $table => $rows)
        {
            if(!in_array($table, array('sea_data','sea_content','sea_playdata','sea_v_episode','sea_v_role','sea_v_cast'), true)) continue;
            foreach((array)$rows as $r)
            {
                if(!is_array($r) || empty($r)) continue;
                $cols = array();
                $vals = array();
                foreach($r as $col => $val)
                {
                    if(!is_string($col) || !preg_match('/^[a-zA-Z0-9_]+$/', $col)) continue;
                    $cols[] = "`{$col}`";
                    $vals[] = ($val === null) ? 'NULL' : "'" . $dsql->realescape((string)$val) . "'";
                }
                if(empty($cols)) continue;
                $sqlIns = "INSERT INTO {$table} (" . implode(',', $cols) . ") VALUES (" . implode(',', $vals) . ")";
                if(!$dsql->ExecuteNoneQuery($sqlIns))
                {
                    throw new Exception('恢复数据失败：' . $dsql->GetError());
                }
            }
        }
        dedup_restore_tags($dsql, $vid, isset($snap['tags']) ? $snap['tags'] : array());
        dedup_meili_sync($vid, 'upsert');
        if(function_exists('clearTypeCache')) @clearTypeCache();
        $dsql->ExecuteNoneQuery("UPDATE sea_dedup_trash SET restored_at=" . time() . " WHERE id=" . intval($trashId));
        dedup_log_insert($dsql, 0, 0, 'restore', $vid, array($vid), array('trash_id' => intval($trashId)), $adminId);
        $dsql->ExecuteNoneQuery("COMMIT");
        return array('ok' => true, 'v_id' => $vid);
    }
    catch(Exception $e)
    {
        $dsql->ExecuteNoneQuery("ROLLBACK");
        throw $e;
    }
}

/* ================= 忽略 ================= */

function dedup_ignore_pair($dsql, $aId, $bId, $adminId)
{
    $a = min(intval($aId), intval($bId));
    $b = max(intval($aId), intval($bId));
    if($a <= 0 || $b <= 0 || $a === $b) return false;
    return $dsql->ExecuteNoneQuery("INSERT IGNORE INTO sea_dedup_ignore (a_id,b_id,admin_id,created_at) VALUES ({$a},{$b},'" . $dsql->realescape($adminId) . "'," . time() . ")");
}

function dedup_unignore_pair($dsql, $aId, $bId)
{
    $a = min(intval($aId), intval($bId));
    $b = max(intval($aId), intval($bId));
    $ok = $dsql->ExecuteNoneQuery("DELETE FROM sea_dedup_ignore WHERE a_id={$a} AND b_id={$b}");
    // 重新打开因忽略而关闭的候选对与分组，使记录对可在当前任务中重新查看
    $now = time();
    $dsql->ExecuteNoneQuery("UPDATE sea_dedup_pair SET status=0,updated_at={$now} WHERE a_id={$a} AND b_id={$b} AND status=1");
    $dsql->ExecuteNoneQuery("UPDATE sea_dedup_cluster SET status=0,updated_at={$now} WHERE status=1 AND FIND_IN_SET({$a},member_ids) AND FIND_IN_SET({$b},member_ids)");
    return $ok;
}

<?php
/**
 * TV 只读拼音搜索适配器。
 * 不修改 CMS 代码、不修改数据库结构；复用 v_enname / v_name 等现有字段。
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/php-bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    exit(json_encode(['code' => 405, 'msg' => '仅支持 GET 请求'], JSON_UNESCAPED_UNICODE));
}

$keyword = strtolower(trim((string)($_GET['keyword'] ?? '')));
$page = max(1, (int)($_GET['page'] ?? 1));
$pageSize = min(50, max(1, (int)($_GET['pagesize'] ?? 30)));
$offset = ($page - 1) * $pageSize;

if ($keyword === '' || strlen($keyword) > 40 || !preg_match('/^[a-z][a-z0-9 ]*$/', $keyword)) {
    http_response_code(400);
    exit(json_encode(['code' => 400, 'msg' => '请输入有效的拼音或首字母关键词'], JSON_UNESCAPED_UNICODE));
}
$keyword = preg_replace('/\s+/', '', $keyword);
if ($keyword === '') {
    http_response_code(400);
    exit(json_encode(['code' => 400, 'msg' => '请输入搜索关键词'], JSON_UNESCAPED_UNICODE));
}

$root = dirname(__DIR__, 2);
$configFile = $root . '/data/common.inc.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit(json_encode(['code' => 500, 'msg' => '搜索服务暂不可用'], JSON_UNESCAPED_UNICODE));
}
require $configFile;
require_once $root . '/include/redis.func.php';
if (!defined('sea_INC')) {
    define('sea_INC', $root . '/include');
}
require_once $root . '/include/common.func.php';
$host = (string)($cfg_dbhost ?? '127.0.0.1');
$user = (string)($cfg_dbuser ?? '');
$pass = (string)($cfg_dbpwd ?? '');
$name = (string)($cfg_dbname ?? '');
$port = (int)($cfg_dbport ?? 3306);
$prefix = (string)($cfg_dbprefix ?? 'sea_');
if (!preg_match('/^[a-zA-Z0-9_]+$/', $prefix)) {
    http_response_code(500);
    exit(json_encode(['code' => 500, 'msg' => '数据表前缀配置无效'], JSON_UNESCAPED_UNICODE));
}

mysqli_report(MYSQLI_REPORT_OFF);
$conn = @mysqli_connect($host, $user, $pass, $name, $port ?: 3306);
if (!$conn) {
    http_response_code(500);
    exit(json_encode(['code' => 500, 'msg' => '搜索服务暂时不可用'], JSON_UNESCAPED_UNICODE));
}
mysqli_set_charset($conn, 'utf8mb4');
// 保留非严格模式兼容旧版空字符串写入数值列；启用 ONLY_FULL_GROUP_BY 暴露非法分组查询
mysqli_query($conn, "SET sql_mode='ONLY_FULL_GROUP_BY,NO_ENGINE_SUBSTITUTION'");

$GLOBALS['cfg_dbprefix'] = $prefix;
$GLOBALS['meili_mysqli'] = $conn;
require_once $root . '/include/meiliserach.php';
require_once $root . '/include/meili_search.php';

$table = '`' . $prefix . 'data`';
$safeKeyword = mysqli_real_escape_string($conn, $keyword);
$first = substr($keyword, 0, 1);

/*
 * 首字母无法直接通过 v_enname 的 LIKE 完整匹配。
 * 对纯字母短词，先按首字符缩小范围，再在 PHP 中生成完整首字母串。
 * 全拼直接使用 v_enname，避免对长拼音也扫描全部候选。
 */
$isSingleLetter = strlen($keyword) === 1;
$isInitials = strlen($keyword) <= 12 && preg_match('/^[a-z]+$/', $keyword);
if ($isSingleLetter) {
    // 单字母按 CMS 已有首字母分类浏览，避免对上万条数据逐个生成首字母。
    $where = "v_recycled=0 AND v_letter='" . strtoupper($safeKeyword) . "'";
} else {
    $where = "v_recycled=0 AND (
        v_enname LIKE '%" . $safeKeyword . "%'
        OR REPLACE(LOWER(v_name), ' ', '') LIKE '%" . $safeKeyword . "%'
    ";
    if ($isInitials) {
        $where .= " OR v_enname LIKE '" . $first . "%'";
    }
    $where .= ')';
}

$fields = 'v_id,tid,v_name,v_nickname,v_actor,v_director,v_pic,v_spic,v_state,v_hit,v_digg,v_tread,'
    . 'v_score,v_scorenum,v_commend,v_addtime,v_publishyear,v_publisharea,v_lang,v_note,v_letter,v_money,v_enname';

$meiliStart = microtime(true);
$meiliAttempt = null;
$meiliFilters = ['recycled' => 0];
if ($isSingleLetter) {
    $meiliFilters['letter'] = strtoupper($keyword);
}
$meiliFilterList = meili_build_video_filters($meiliFilters);
$meiliFilterSummary = implode(' AND ', $meiliFilterList);
$meiliOptions = [
    'filter_summary' => $meiliFilterSummary,
    'sort' => ['v_hit:desc', 'v_id:desc'],
];
if (!$isSingleLetter) {
    $meiliOptions['attributes_to_search_on'] = ['v_enname', 'pinyin_initials'];
    $meiliOptions['matching_strategy'] = 'all';
}
$meiliRes = meili_video_search_rows('tv', $isSingleLetter ? '' : $keyword, $meiliFilterList, 'hit', $page, $pageSize, $fields, true, $meiliOptions);
if ($meiliRes['ok']) {
    $list = [];
    foreach ($meiliRes['rows'] as $row) {
        $pinyin = strtolower(preg_replace('/[^a-z0-9]/i', '', (string)$row['v_enname']));
        if ($isSingleLetter) {
            $matchType = ($pinyin !== '' && strpos($pinyin, $keyword) !== false) ? 'pinyin' : 'initials';
        } else {
            $matchType = ($pinyin !== '' && strpos($pinyin, $keyword) === 0) ? 'pinyin' : 'initials';
        }
        $list[] = [
            'id' => $row['v_id'],
            'type_id' => $row['tid'],
            'name' => $row['v_name'],
            'nickname' => $row['v_nickname'],
            'actor' => $row['v_actor'],
            'director' => $row['v_director'],
            'pic' => $row['v_pic'],
            'spic' => $row['v_spic'],
            'state' => $row['v_state'],
            'hit' => $row['v_hit'],
            'digg' => $row['v_digg'],
            'tread' => $row['v_tread'],
            'score' => $row['v_score'],
            'scorenum' => $row['v_scorenum'],
            'commend' => $row['v_commend'],
            'addtime' => $row['v_addtime'],
            'year' => $row['v_publishyear'],
            'area' => $row['v_publisharea'],
            'lang' => $row['v_lang'],
            'note' => $row['v_note'],
            'letter' => $row['v_letter'],
            'money' => $row['v_money'],
            'match_type' => $matchType
        ];
    }
    $total = (int)$meiliRes['total'];
    exit(json_encode([
        'code' => 200,
        'msg' => 'success',
        'data' => [
            'list' => $list,
            'total' => $total,
            'page' => $page,
            'pagesize' => $pageSize,
            'totalpage' => (int)ceil($total / $pageSize),
            'mode' => $isSingleLetter ? 'letter' : 'pinyin',
            'capped' => false
        ]
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}
if (!empty($meiliRes['attempted'])) {
    $meiliAttempt = $meiliRes;
}

// 单字母直接走数据库分页；多字母先取候选，再按完整拼音/首字母排序分页。
$candidateLimit = $isInitials ? 12000 : 3000;
$sqlLimit = $isSingleLetter ? "$offset,$pageSize" : (string)$candidateLimit;
$sql = "SELECT $fields FROM $table WHERE $where ORDER BY v_hit DESC, v_id DESC LIMIT $sqlLimit";
$result = mysqli_query($conn, $sql);
if (!$result) {
    mysqli_close($conn);
    http_response_code(500);
    exit(json_encode(['code' => 500, 'msg' => '搜索查询失败'], JSON_UNESCAPED_UNICODE));
}

$items = [];
$rowsScanned = 0;
$singleLetterTotal = 0;
if ($isSingleLetter) {
    $countResult = mysqli_query($conn, "SELECT COUNT(*) AS total FROM $table WHERE $where");
    $countRow = $countResult ? mysqli_fetch_assoc($countResult) : ['total' => 0];
    $singleLetterTotal = (int)($countRow['total'] ?? 0);
}
while ($row = mysqli_fetch_assoc($result)) {
    $rowsScanned += 1;
    $pinyin = strtolower(preg_replace('/[^a-z0-9]/i', '', (string)$row['v_enname']));
    $initials = '';

    // 无拼音库依赖：v_enname 是无空格全拼，不能仅靠正则准确切分音节。
    // 首字母由 CMS 同一拼音函数按中文片名生成，保证多音字策略与录入一致。
    if ($isInitials) {
        $title = (string)$row['v_name'];
        $initials = tvSearchInitials($title);
        if ($initials === '') {
            // 拼音函数遇到残缺 UTF-8 时可能返回下划线，回退到已有首字母字段。
            $letter = strtolower(preg_replace('/[^a-z0-9]/i', '', (string)$row['v_letter']));
            $initials = $letter . $pinyin;
        }
    }

    $fullMatch = $pinyin !== '' && strpos($pinyin, $keyword) !== false;
    $initialMatch = $initials !== '' && strpos($initials, $keyword) !== false;
    if (!$isSingleLetter && !$fullMatch && !$initialMatch) continue;

    $fullPrefix = $pinyin !== '' && strpos($pinyin, $keyword) === 0;
    $initialPrefix = $initials !== '' && strpos($initials, $keyword) === 0;
    $rank = ($fullPrefix || $initialPrefix) ? 0 : 1;
    if ($fullMatch && $fullPrefix) $rank = -1;

    $items[] = [
        'rank' => $rank,
        'hit' => (int)$row['v_hit'],
        'row' => $row,
        'match' => $fullMatch ? 'pinyin' : 'initials'
    ];
}
mysqli_free_result($result);
mysqli_close($conn);
$GLOBALS['meili_mysqli'] = null;

usort($items, static function ($a, $b) {
    if ($a['rank'] !== $b['rank']) return $a['rank'] <=> $b['rank'];
    if ($a['hit'] !== $b['hit']) return $b['hit'] <=> $a['hit'];
    return (int)$b['row']['v_id'] <=> (int)$a['row']['v_id'];
});

$total = $isSingleLetter ? $singleLetterTotal : count($items);
$pageItems = $isSingleLetter ? $items : array_slice($items, $offset, $pageSize);
$list = array_map(static function ($entry) {
    $row = $entry['row'];
    return [
        'id' => $row['v_id'],
        'type_id' => $row['tid'],
        'name' => $row['v_name'],
        'nickname' => $row['v_nickname'],
        'actor' => $row['v_actor'],
        'director' => $row['v_director'],
        'pic' => $row['v_pic'],
        'spic' => $row['v_spic'],
        'state' => $row['v_state'],
        'hit' => $row['v_hit'],
        'digg' => $row['v_digg'],
        'tread' => $row['v_tread'],
        'score' => $row['v_score'],
        'scorenum' => $row['v_scorenum'],
        'commend' => $row['v_commend'],
        'addtime' => $row['v_addtime'],
        'year' => $row['v_publishyear'],
        'area' => $row['v_publisharea'],
        'lang' => $row['v_lang'],
        'note' => $row['v_note'],
        'letter' => $row['v_letter'],
        'money' => $row['v_money'],
        'match_type' => $entry['match']
    ];
}, $pageItems);

if (is_array($meiliAttempt)) {
    meili_record_fallback('tv', $keyword, $meiliFilterSummary, $meiliAttempt, $total, $meiliStart);
}

exit(json_encode([
    'code' => 200,
    'msg' => 'success',
    'data' => [
        'list' => $list,
        'total' => $total,
        'page' => $page,
        'pagesize' => $pageSize,
        'totalpage' => (int)ceil($total / $pageSize),
        'mode' => $isSingleLetter ? 'letter' : 'pinyin',
        'capped' => !$isSingleLetter && $rowsScanned >= $candidateLimit
    ]
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

/**
 * 优先复用 CMS 的拼音表生成首字母；只读取函数文件，不初始化 CMS。
 * 若不可用，则使用 v_enname 首字符与英文/数字保留，至少保证英文缩写可匹配。
 */
function tvSearchInitials(string $title): string
{
    static $ready = false;
    static $available = false;
    if (!$ready) {
        $ready = true;
        $functionFile = dirname(__DIR__, 2) . '/include/common.func.php';
        if (is_file($functionFile) && !defined('sea_INC')) {
            define('sea_INC', dirname(__DIR__, 2) . '/include');
            require_once $functionFile;
        }
        $available = function_exists('Pinyin');
    }
    if ($available) {
        // 仅在 TV 适配器内抑制个别脏数据触发的拼音函数警告，避免破坏 JSON。
        $previous = error_reporting(0);
        ob_start();
        try {
            $value = strtolower((string)Pinyin($title, true));
        } catch (Throwable $error) {
            $value = '';
        } finally {
            ob_end_clean();
            error_reporting($previous);
        }
        return preg_replace('/[^a-z0-9]/', '', $value);
    }
    return '';
}

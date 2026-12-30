<?php
/**
 * 海洋CMS API接口 - json.php
 * 用于提供完整的JSON数据接口给APP调用
 */

// 错误报告设置
error_reporting(0);

// 关闭 common.php 的默认 HTML 头，保持 JSON 输出
$cfg_NotPrintHead = true;

// 会话由 common.php 统一按会员中心参数启动，保证 App 登录后旧页面同步在线

// 引入公共文件
require_once(__DIR__ . '/common.php');
require_once sea_INC . '/interaction.php';
require_once sea_INC . '/player_rules.php';
require_once sea_INC . '/meili_search.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

// ==================== API全局配置 ====================
// API开关：true=开启，false=关闭
define('API_ENABLED', true);

// API关闭时的提示信息
define('API_DISABLED_MSG', 'API服务已关闭，请联系管理员');

// 开屏广告默认值（配置文件 data/admin/app.php 不存在时使用）
define('API_SPLASH_IMAGE', '/pic/slide/splash.jpg');
define('API_SPLASH_LINK', '#/');

// 授权参数
define('API_TOKEN_TTL', 7200);      // 令牌有效期（秒）
define('API_SIGN_WINDOW', 300);     // 写操作时间戳容差（秒）
define('API_UA_BIND', true);        // 令牌绑定 UA
define('API_ALLOW_JSONP', false);   // 是否允许 JSONP（默认关闭）
define('API_LEGACY_OPEN', false);   // 旧客户端是否豁免令牌

// 获取请求参数
$ac = isset($_GET['ac']) ? trim($_GET['ac']) : 'siteinfo';
$callback = isset($_GET['callback']) ? trim($_GET['callback']) : '';

// 定义API返回函数
function json_output($data, $code = 200, $msg = 'success') {
    if ($code >= 400 && $code <= 599) {
        http_response_code($code);
    }
    $result = [
        'code' => $code,
        'msg' => $msg,
        'data' => $data,
        'time' => time()
    ];
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
    exit;
}

set_exception_handler(function (Throwable $e) {
    if ($e instanceof SeaSqlSecurityException) {
        json_output(null, 403, '请求包含不安全参数');
    }
    error_log('[API EXCEPTION] ' . basename((string)($_SERVER['SCRIPT_NAME'] ?? ''))
        . ' code=' . intval($e->getCode()) . ' type=' . get_class($e));
    json_output(null, 500, '服务暂时不可用，请稍后重试');
});

// ==================== 授权工具 ====================
// 运行时数据文件：密钥 + 频控 + 重放缓存
function api_guard_file() {
    return dirname(__DIR__) . '/data/api_guard.php';
}

function api_store_read() {
    $path = api_guard_file();
    $data = [];
    if (is_file($path)) {
        $raw = (string)@file_get_contents($path);
        $pos = strpos($raw, '{');
        if ($pos !== false) {
            $tmp = json_decode(substr($raw, $pos), true);
            if (is_array($tmp)) {
                $data = $tmp;
            }
        }
    }
    $data['secret'] = isset($data['secret']) && is_string($data['secret']) ? $data['secret'] : '';
    return $data;
}

function api_store_write($data) {
    $path = api_guard_file();
    $content = "<?php exit; ?>\n" . json_encode($data, JSON_UNESCAPED_UNICODE);
    $tmp = $path . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
        return false;
    }
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

function api_store_mutate($fn) {
    $fp = @fopen(api_guard_file() . '.lock', 'c');
    if (!$fp) {
        return null;
    }
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        return null;
    }
    $data = api_store_read();
    $result = $fn($data);
    $ok = api_store_write($data);
    flock($fp, LOCK_UN);
    fclose($fp);
    return $ok ? $result : null;
}

function api_secret() {
    $data = api_store_read();
    if ($data['secret'] !== '') {
        return $data['secret'];
    }
    $secret = api_store_mutate(function (&$d) {
        if ($d['secret'] === '') {
            $d['secret'] = bin2hex(random_bytes(32));
        }
        return $d['secret'];
    });
    return is_string($secret) && strlen($secret) >= 32 ? $secret : null;
}

function api_b64url($bin) {
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function api_b64url_decode($str) {
    return base64_decode(strtr((string)$str, '-_', '+/'));
}

function api_ua_hash() {
    return substr(hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 16);
}

function api_client_ip() {
    return function_exists('GetIP') ? GetIP() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
}

function api_token_issue() {
    $secret = api_secret();
    if (!$secret) {
        return null;
    }
    $payload = ['e' => time() + API_TOKEN_TTL, 'u' => api_ua_hash(), 'n' => bin2hex(random_bytes(6))];
    $body = api_b64url(json_encode($payload));
    return $body . '.' . api_b64url(hash_hmac('sha256', $body, $secret, true));
}

function api_request_token() {
    $token = $_SERVER['HTTP_X_APP_TOKEN'] ?? '';
    return is_string($token) ? trim($token) : '';
}

function api_token_verify($token) {
    $secret = api_secret();
    if (!$secret) {
        return false;
    }
    $parts = explode('.', (string)$token);
    if (count($parts) !== 2) {
        return false;
    }
    $expect = api_b64url(hash_hmac('sha256', $parts[0], $secret, true));
    if (!hash_equals($expect, $parts[1])) {
        return false;
    }
    $payload = json_decode(api_b64url_decode($parts[0]), true);
    if (!is_array($payload) || !isset($payload['e']) || intval($payload['e']) < time()) {
        return false;
    }
    if (API_UA_BIND && isset($payload['u']) && !hash_equals((string)$payload['u'], api_ua_hash())) {
        return false;
    }
    return true;
}

function api_raw_body() {
    static $raw = null;
    if ($raw === null) {
        $raw = (string)file_get_contents('php://input');
    }
    return $raw;
}

function api_params() {
    static $params = null;
    if ($params !== null) {
        return $params;
    }
    $params = array_merge($_GET, $_POST);
    $raw = trim(api_raw_body());
    if ($raw !== '' && ($raw[0] === '{' || $raw[0] === '[')) {
        $json = json_decode($raw, true);
        if (is_array($json)) {
            $params = array_merge($params, $json);
        }
    }
    return $params;
}

function api_origin_host($url) {
    $p = parse_url((string)$url);
    return isset($p['host']) ? strtolower($p['host']) : '';
}

function api_check_origin() {
    $expect = strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
    foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $key) {
        if (!empty($_SERVER[$key])) {
            $host = api_origin_host($_SERVER[$key]);
            if ($host !== '' && $host !== $expect) {
                json_output(null, 403, '来源不合法');
            }
        }
    }
}

// ==================== APP 配置 ====================
// 读取 data/admin/app.php，读取失败时回落到内置默认值
function api_app_config() {
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }
    $cfg = [
        'open' => 'off',
        'open_tv' => 'off',
        'pwa_app' => 'on',
        'pwa_site' => 'off',
        'pwa_gap' => '168',
        'name' => '影视大全',
        'url' => '',
        'url_tv' => '',
        'icon' => '/app/mobile/icons/icon-192.png',
        'name_tv' => '影视大全',
        'icon_tv' => '/app/mobile/icons/icon-192.png',
        'splash_image' => API_SPLASH_IMAGE,
        'splash_link' => API_SPLASH_LINK,
        'splash_duration' => '5',
        'splash_gap' => '2',
        'splash_countdown' => 'on',
        'splash_close' => 'on',
        'splash_tv_image' => '',
        'splash_tv_link' => API_SPLASH_LINK,
        'splash_tv_duration' => '5',
        'splash_tv_gap' => '2',
        'splash_tv_countdown' => 'on',
        'splash_tv_close' => 'on',
        'ad_top_code' => '',
        'ad_bottom_code' => '',
        'ad_play_video' => '',
        'ad_play_link' => '',
        'ad_play_skip' => '5',
        'about_html' => '',
        'notice_html' => '',
        'notice_gap' => '24',
        'notice_close' => '我知道了',
        'about_tv_html' => '',
        'notice_tv_html' => '',
        'notice_tv_gap' => '24',
        'notice_tv_close' => '我知道了'
    ];
    $file = dirname(__DIR__) . '/data/admin/app.php';
    if (is_file($file)) {
        include($file);
        $map = [
            'open' => 'app_open',
            'open_tv' => 'app_open_tv',
            'pwa_app' => 'app_pwa_app',
            'pwa_site' => 'app_pwa_site',
            'pwa_gap' => 'app_pwa_gap',
            'name' => 'app_name',
            'url' => 'app_url',
            'url_tv' => 'app_url_tv',
            'icon' => 'app_icon',
            'name_tv' => 'app_name_tv',
            'icon_tv' => 'app_icon_tv',
            'splash_image' => 'app_splash_image',
            'splash_link' => 'app_splash_link',
            'splash_duration' => 'app_splash_duration',
            'splash_gap' => 'app_splash_gap',
            'splash_countdown' => 'app_splash_countdown',
            'splash_close' => 'app_splash_close',
            'splash_tv_image' => 'app_splash_tv_image',
            'splash_tv_link' => 'app_splash_tv_link',
            'splash_tv_duration' => 'app_splash_tv_duration',
            'splash_tv_gap' => 'app_splash_tv_gap',
            'splash_tv_countdown' => 'app_splash_tv_countdown',
            'splash_tv_close' => 'app_splash_tv_close',
            'ad_top_code' => 'app_ad_top_code',
            'ad_bottom_code' => 'app_ad_bottom_code',
            'ad_play_video' => 'app_ad_play_video',
            'ad_play_link' => 'app_ad_play_link',
            'ad_play_skip' => 'app_ad_play_skip',
            'about_html' => 'app_about_html',
            'notice_html' => 'app_notice_html',
            'notice_gap' => 'app_notice_gap',
            'notice_close' => 'app_notice_close',
            'about_tv_html' => 'app_about_tv_html',
            'notice_tv_html' => 'app_notice_tv_html',
            'notice_tv_gap' => 'app_notice_tv_gap',
            'notice_tv_close' => 'app_notice_tv_close'
        ];
        foreach ($map as $key => $var) {
            if (isset($$var)) {
                $cfg[$key] = (string)$$var;
            }
        }
        // 旧配置没有 TV 独立开关、网址、开屏、名称与图标时沿用手机端设置。
        if (!isset($app_open_tv)) {
            $cfg['open_tv'] = $cfg['open'];
        }
        if (!isset($app_url_tv)) {
            $cfg['url_tv'] = $cfg['url'];
        }
        // 旧配置没有 TV 独立关于内容与通知信息时沿用手机端设置。
        if (!isset($app_about_tv_html)) {
            $cfg['about_tv_html'] = $cfg['about_html'];
        }
        if (!isset($app_notice_tv_html)) {
            $cfg['notice_tv_html'] = $cfg['notice_html'];
            $cfg['notice_tv_gap'] = $cfg['notice_gap'];
            $cfg['notice_tv_close'] = $cfg['notice_close'];
        }
        if (!isset($app_splash_tv_image)) {
            foreach (['image', 'link', 'duration', 'gap', 'countdown', 'close'] as $suffix) {
                $cfg['splash_tv_' . $suffix] = $cfg['splash_' . $suffix];
            }
        }
        // 旧配置没有 TV 独立名称与图标时沿用手机端设置。
        if (!isset($app_name_tv)) {
            $cfg['name_tv'] = $cfg['name'];
        }
        if (!isset($app_icon_tv)) {
            $cfg['icon_tv'] = $cfg['icon'];
        }
    }
    if ($cfg['name'] === '') {
        $cfg['name'] = '影视大全';
    }
    return $cfg;
}

// APP 对外公开配置（不含敏感信息）
function api_app_public() {
    $cfg = api_app_config();
    require_once(sea_ROOT . '/include/dist/config.php');
    return [
        'enabled' => $cfg['open'] === 'on',
        'enabled_tv' => $cfg['open_tv'] === 'on',
        'name' => $cfg['name'],
        'url' => $cfg['url'],
        'url_tv' => $cfg['url_tv'],
        'icon' => $cfg['icon'],
        'name_tv' => $cfg['name_tv'] !== '' ? $cfg['name_tv'] : $cfg['name'],
        'icon_tv' => $cfg['icon_tv'],
        'pwa_app' => $cfg['pwa_app'] === 'on',
        'pwa_site' => $cfg['pwa_site'] === 'on',
        'pwa_gap' => max(0, min(8760, (int)$cfg['pwa_gap'])),
        'dist_enabled' => dist_enabled(),
        'comments_enabled' => intval($GLOBALS['cfg_gbookstart'] ?? 1) !== 0,
        'danmaku_enabled' => ci_dm_enabled(),
        'splash' => [
            'image' => $cfg['splash_image'],
            'link' => $cfg['splash_link'],
            'duration' => max(1, min(30, (int)$cfg['splash_duration'])),
            'gap' => max(0, min(720, (int)$cfg['splash_gap'])),
            'countdown' => $cfg['splash_countdown'] === 'on',
            'closable' => $cfg['splash_close'] === 'on'
        ],
        'splash_tv' => [
            'image' => $cfg['splash_tv_image'],
            'link' => $cfg['splash_tv_link'],
            'duration' => max(1, min(30, (int)$cfg['splash_tv_duration'])),
            'gap' => max(0, min(720, (int)$cfg['splash_tv_gap'])),
            'countdown' => $cfg['splash_tv_countdown'] === 'on',
            'closable' => $cfg['splash_tv_close'] === 'on'
        ],
        'ads' => [
            'top' => ['code' => $cfg['ad_top_code']],
            'bottom' => ['code' => $cfg['ad_bottom_code']],
            'player_pre' => [
                'video' => $cfg['ad_play_video'],
                'link' => $cfg['ad_play_link'],
                'skip' => max(0, min(60, (int)$cfg['ad_play_skip']))
            ]
        ],
        'about' => [
            'html' => $cfg['about_html']
        ],
        'about_tv' => [
            'html' => $cfg['about_tv_html']
        ],
        'notice' => [
            'html' => $cfg['notice_html'],
            'gap' => max(0, min(8760, (int)$cfg['notice_gap'])),
            'close' => $cfg['notice_close'] !== '' ? $cfg['notice_close'] : '我知道了'
        ],
        'notice_tv' => [
            'html' => $cfg['notice_tv_html'],
            'gap' => max(0, min(8760, (int)$cfg['notice_tv_gap'])),
            'close' => $cfg['notice_tv_close'] !== '' ? $cfg['notice_tv_close'] : '我知道了'
        ]
    ];
}

function api_is_write_ac($ac) {
    if ($ac === 'distwithdraw' || $ac === 'danmakeprefs') {
        // 同一 action 兼具 GET 列表/配置与 POST 写操作，仅对 POST 校验签名
        return isset($_SERVER['REQUEST_METHOD']) && strtoupper((string)$_SERVER['REQUEST_METHOD']) === 'POST';
    }
    if (in_array($ac, [
        'login', 'register', 'logout', 'ai', 'guestbook', 'comment', 'commentreport', 'commentvote', 'score', 'errand',
        'danmakusend', 'danmakureport', 'danmakeprefs', 'delmydanmaku', 'playeradevent',
        'saveprofile', 'delmessage', 'delmycomment', 'delmyguestbook', 'delmyerror', 'replycomment',
        'buyvip', 'buyvideo', 'unlockplaypassword', 'rechargecard', 'paycreate', 'distbind', 'oauthunbind'
    ], true)) {
        return true;
    }
    if ($ac === 'favorite') {
        $params = api_params();
        $op = isset($params['action']) ? (string)$params['action'] : 'list';
        return in_array($op, ['add', 'del', 'dels'], true);
    }
    return false;
}

function api_verify_write($ac, $token) {
    $ts = intval($_SERVER['HTTP_X_APP_TS'] ?? 0);
    $nonce = trim((string)($_SERVER['HTTP_X_APP_NONCE'] ?? ''));
    $sign = trim((string)($_SERVER['HTTP_X_APP_SIGN'] ?? ''));
    if ($ts <= 0 || abs(time() - $ts) > API_SIGN_WINDOW || $nonce === '' || $sign === '') {
        return false;
    }
    $msg = $ts . '|' . $nonce . '|' . $ac . '|' . hash('sha256', api_raw_body());
    $expect = api_b64url(hash_hmac('sha256', $msg, $token, true));
    if (!hash_equals($expect, $sign)) {
        return false;
    }
    return sea_state_api_nonce_claim($nonce, API_SIGN_WINDOW);
}

function api_guard($ac) {
    api_check_origin();
    if (API_LEGACY_OPEN || $ac === 'auth' || $ac === 'appconfig') {
        return;
    }
    $token = api_request_token();
    if ($token === '' || !api_token_verify($token)) {
        json_output(null, 401, '授权校验失败，请重新进入');
    }
    if (api_is_write_ac($ac)) {
        if (!api_verify_write($ac, $token)) {
            json_output(null, 401, '请求签名校验失败');
        }
    }
}

function api_current_uid() {
    return intval($_SESSION['sea_user_id'] ?? 0);
}

function api_require_member() {
    $uid = api_current_uid();
    if ($uid <= 0) {
        json_output(['login' => false], 2001, '请先登录');
    }
    return $uid;
}

function api_member_brief($uid) {
    global $dsql;
    $member = $dsql->GetOne("select id,username,email,phone,gid,points,pic,vipendtime,regtime from sea_member where id=" . intval($uid));
    if (!is_array($member)) {
        return null;
    }
    $fav = $dsql->GetOne("select count(*) as dd from sea_favorite where uid=" . intval($uid));
    $group = $dsql->GetOne("select gname from sea_member_group where gid=" . intval($member['gid']));
    return [
        'id' => intval($member['id']),
        'username' => $member['username'],
        'email' => $member['email'],
        'phone' => $member['phone'],
        'gid' => intval($member['gid']),
        'group_name' => is_array($group) ? $group['gname'] : '注册用户',
        'points' => intval($member['points']),
        'pic' => $member['pic'],
        'vipendtime' => intval($member['vipendtime']),
        'regtime' => intval($member['regtime']),
        'favorite_count' => is_array($fav) ? intval($fav['dd']) : 0,
        'points_name' => api_points_name(),
        'vip_endtime' => intval($member['vipendtime']),
        'kami_url' => (string)($GLOBALS['cfg_kami'] ?? '')
    ];
}

function api_escape($value) {
    global $dsql;
    $value = (string)$value;
    return method_exists($dsql, 'realescape') ? $dsql->realescape($value) : addslashes($value);
}

// 全体会员通知（后台 data/admin/notify.php 配置）
function api_member_notices() {
    $file = sea_ROOT . '/data/admin/notify.php';
    if (!is_file($file)) {
        return array();
    }
    $notify1 = $notify2 = $notify3 = '';
    include $file;
    $list = array();
    foreach (array($notify1, $notify2, $notify3) as $text) {
        $text = trim((string)$text);
        if ($text !== '') {
            $list[] = $text;
        }
    }
    return $list;
}

// 会员中心：分页参数
function api_page_args($params, $defaultSize = 20) {
    $page = isset($params['page']) ? max(1, intval($params['page'])) : 1;
    $pagesize = isset($params['pagesize']) ? max(1, min(50, intval($params['pagesize']))) : $defaultSize;
    return array($page, $pagesize, ($page - 1) * $pagesize);
}

// 会员中心：统一分页输出
function api_page_payload($list, $total, $page, $pagesize) {
    $total = intval($total);
    return array(
        'list' => $list,
        'total' => $total,
        'page' => intval($page),
        'pagesize' => intval($pagesize),
        'totalpage' => $pagesize > 0 ? intval(ceil($total / $pagesize)) : 0
    );
}

// 会员中心：手机号规范化（国内 11 位，国际号码统一 +区号）
function api_normalize_phone($raw) {
    $raw = trim((string)$raw);
    if ($raw === '') {
        return '';
    }
    $hasPlus = strpos($raw, '+') === 0;
    $digits = preg_replace('/\D+/', '', $raw);
    if ($digits === '') {
        return '';
    }
    if (!$hasPlus && strpos($digits, '00') === 0) {
        $digits = substr($digits, 2);
        $hasPlus = true;
    }
    if (preg_match('/^86(1[3-9]\d{9})$/', $digits, $match)) {
        return $match[1];
    }
    if (!$hasPlus && preg_match('/^1[3-9]\d{9}$/', $digits)) {
        return $digits;
    }
    if ($hasPlus && $digits !== '' && $digits[0] !== '0' && strlen($digits) >= 7 && strlen($digits) <= 15) {
        return '+' . $digits;
    }
    return '';
}

// 会员中心：保存 Base64 头像，返回 [bool, 路径或错误信息]
function api_save_avatar($uid, $data) {
    if (!preg_match('#^data:image/(png|jpe?g|gif|webp);base64,(.+)$#i', (string)$data, $match)) {
        return array(false, '头像格式不正确');
    }
    $ext = strtolower($match[1]);
    if ($ext === 'jpeg') {
        $ext = 'jpg';
    }
    $bin = base64_decode($match[2], true);
    if ($bin === false || $bin === '') {
        return array(false, '头像数据无效');
    }
    if (strlen($bin) > 2048000) {
        return array(false, '头像文件不能超过 2MB');
    }
    if (!@getimagesizefromstring($bin)) {
        return array(false, '头像文件必须是图片');
    }
    $ym = date('Y-n');
    $dir = 'uploads/user/' . $ym;
    $abs = sea_ROOT . '/' . $dir;
    if (!is_dir($abs)) {
        @mkdir($abs, 0777, true);
    }
    $file = $dir . '/' . intval($uid) . '_' . time() . '.' . $ext;
    if (@file_put_contents(sea_ROOT . '/' . $file, $bin) === false) {
        return array(false, '头像保存失败');
    }
    return array(true, $file);
}

// 会员中心：会员组时长折扣
function api_vip_discount($mon) {
    $map = array(1 => 'cfg_vipoff_1', 3 => 'cfg_vipoff_3', 6 => 'cfg_vipoff_6', 12 => 'cfg_vipoff_12');
    if (!isset($map[$mon])) {
        return 1;
    }
    $key = $map[$mon];
    $val = isset($GLOBALS[$key]) ? floatval($GLOBALS[$key]) : 0;
    return $val > 0 ? $val : 1;
}

// 会员中心：完整资料与统计
function api_member_profile($uid) {
    global $dsql;
    $uid = intval($uid);
    $member = $dsql->GetOne("select id,username,email,phone,gid,points,pic,vipendtime,regtime,logincount,state,msgstate,msgbody from sea_member where id=$uid");
    if (!is_array($member)) {
        return null;
    }
    $group = $dsql->GetOne("select gname from sea_member_group where gid=" . intval($member['gid']));
    $uname = api_escape($member['username']);
    $fav = $dsql->GetOne("select count(*) as dd from sea_favorite where uid=$uid");
    $cmt = $dsql->GetOne("select count(*) as dd from sea_comment where uid=$uid");
    $gb = $dsql->GetOne("select count(*) as dd from sea_guestbook where uname='$uname'");
    $err = $dsql->GetOne("select count(*) as dd from sea_erradd where author='$uname'");
    $buy = $dsql->GetOne("select count(distinct vid) as dd from sea_buy where uid=$uid");
    $vipbuy = $dsql->GetOne("select count(*) as dd from sea_hyzbuy where uname='$uname'");
    $danmaku = $dsql->GetOne("select count(*) as dd from sea_danmaku_list where uid=$uid");
    require_once(sea_ROOT . '/include/dist/config.php');
    require_once(sea_ROOT . '/include/sso/config.php');
    $promolink = '';
    if (intval($GLOBALS['cfg_ipoints']) > 0) {
        $base = rtrim((string)($GLOBALS['cfg_basehost'] ?? ''), '/');
        if ($base === '') {
            $base = ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://') . (string)($_SERVER['HTTP_HOST'] ?? '');
        }
        $promolink = $base . '/member/i.php?uid=' . $uid;
    }
    $msgbody = trim((string)($member['msgbody'] ?? ''));
    return array(
        'id' => intval($member['id']),
        'username' => $member['username'],
        'email' => (string)$member['email'],
        'phone' => (string)$member['phone'],
        'gid' => intval($member['gid']),
        'group_name' => is_array($group) ? $group['gname'] : '注册用户',
        'points' => intval($member['points']),
        'pic' => (string)$member['pic'],
        'vipendtime' => intval($member['vipendtime']),
        'regtime' => intval($member['regtime']),
        'logincount' => intval($member['logincount']),
        'state' => intval($member['state']),
        'favorite_count' => is_array($fav) ? intval($fav['dd']) : 0,
        'counts' => array(
            'favorite' => is_array($fav) ? intval($fav['dd']) : 0,
            'comment' => is_array($cmt) ? intval($cmt['dd']) : 0,
            'guestbook' => is_array($gb) ? intval($gb['dd']) : 0,
            'error' => is_array($err) ? intval($err['dd']) : 0,
            'buy' => is_array($buy) ? intval($buy['dd']) : 0,
            'vipbuy' => is_array($vipbuy) ? intval($vipbuy['dd']) : 0,
            'danmaku' => is_array($danmaku) ? intval($danmaku['dd']) : 0
        ),
        'fx_enabled' => function_exists('dist_enabled') && dist_enabled(),
        'sso_enabled' => function_exists('sso_master_enabled') && sso_master_enabled(),
        'upic_enabled' => intval($GLOBALS['cfg_upic']) === 1,
        'points_name' => api_points_name(),
        'message' => ((string)($member['msgstate'] ?? 'y') !== 'y' && $msgbody !== '') ? $msgbody : '',
        'promolink' => $promolink,
        'kami_url' => (string)($GLOBALS['cfg_kami'] ?? '')
    );
}

// ==================== 播放授权、按集购买与支付状态 ====================
function api_points_name() {
    $name = trim((string)($GLOBALS['cfg_pointsname'] ?? ''));
    return $name !== '' ? $name : '积分';
}

function api_play_password_qr() {
    $qr = trim((string)($GLOBALS['cfg_ewm'] ?? ''));
    return $qr !== '' ? $qr : '/pic/ewm.png';
}

// 与 getPlayUrlList()/Queryurl() 的集数规则保持一致，返回从 0 开始的集序号。
function api_charge_episode_indexes($rule, $count) {
    $rule = trim((string)$rule);
    $count = max(0, intval($count));
    if ($count === 0 || $rule === '') {
        return [];
    }
    $indexes = [];
    if (strpos($rule, 's') !== false) {
        $limit = max(0, intval(str_ireplace('s', '', $rule)));
        if ($limit > 0) {
            $indexes = range(0, min($count, $limit) - 1);
        }
    } elseif (strpos($rule, 'e') !== false) {
        $limit = max(0, intval(str_ireplace('e', '', $rule)));
        $start = max(0, $count - $limit);
        if ($limit > 0) {
            $indexes = range($start, $count - 1);
        }
    } elseif (strpos($rule, 'a') !== false) {
        $indexes = range(0, $count - 1);
    } elseif (strpos($rule, 'f') !== false) {
        $start = max(0, intval(str_ireplace('f', '', $rule)));
        if ($start < $count) {
            $indexes = range($start, $count - 1);
        }
    } else {
        foreach (explode(',', $rule) as $value) {
            $episode = intval($value) - 1;
            if ($episode >= 0 && $episode < $count) {
                $indexes[] = $episode;
            }
        }
    }
    return array_values(array_unique(array_map('intval', $indexes)));
}

function api_play_source_groups($playdata) {
    if (!is_string($playdata) || $playdata === '') {
        return [];
    }
    $groups = [];
    foreach (explode('$$$', $playdata) as $sourceNo => $group) {
        if ($group === '') {
            continue;
        }
        $parts = explode('$$', $group, 2);
        $episodes = [];
        $rawEpisodes = isset($parts[1]) ? explode('#', $parts[1]) : [];
        foreach ($rawEpisodes as $originalIndex => $rawEpisode) {
            if ($rawEpisode === '') {
                continue;
            }
            $fields = explode('$', $rawEpisode);
            $url = trim((string)($fields[1] ?? ''));
            if ($url === '') {
                // 保留 CMS 原始位置，避免后续收费/密码集序号整体偏移；展示层会过滤。
                continue;
            }
            $episodes[] = [
                'index' => intval($originalIndex),
                'name' => (string)($fields[0] ?? ''),
                'url' => $url,
                'from' => trim((string)($fields[2] ?? ''))
            ];
        }
        $rawCount = count($rawEpisodes);
        if ($episodes) {
            $groups[] = ['index' => count($groups), 'source_no' => intval($sourceNo), 'name' => (string)$parts[0], 'count' => $rawCount, 'episodes' => $episodes];
        }
    }
    return $groups;
}

function api_play_password_unlocked($vid) {
    $unlocked = $_SESSION['sea_play_passwords'] ?? [];
    return is_array($unlocked) && !empty($unlocked[intval($vid)]);
}

function api_video_access($video) {
    global $dsql;
    $vid = intval($video['v_id'] ?? 0);
    $uid = api_current_uid();
    $money = max(0, intval($video['v_money'] ?? 0));
    $try = max(0, intval($video['v_try'] ?? 0));
    $logged = $uid > 0;
    $payAll = false;
    $balance = 0;
    if ($logged) {
        $memberRow = $dsql->GetOne("select gid,points,vipendtime from sea_member where id=$uid");
        if (is_array($memberRow)) {
            $balance = intval($memberRow['points']);
            $currentGid = intval($memberRow['gid']);
            if ($currentGid > 2 && intval($memberRow['vipendtime']) > 0 && intval($memberRow['vipendtime']) < time()) {
                $currentGid = 2;
            }
            $_SESSION['sea_user_group'] = $currentGid > 0 ? $currentGid : 2;
        }
    } else {
        $_SESSION['sea_user_group'] = 1;
    }
    if ($vid > 0 && intval($video['tid'] ?? 0) > 0 && function_exists('getUserAuth')) {
        $payAll = (bool)getUserAuth(intval($video['tid']), 'pay');
    }
    $purchased = [];
    if ($logged && $vid > 0) {
        $dsql->SetQuery("select vfrom from sea_buy where uid=$uid and vid=$vid");
        $dsql->Execute('api_buy_episodes');
        while ($row = $dsql->GetArray('api_buy_episodes')) {
            $purchased[] = intval($row['vfrom']);
        }
        $purchased = array_values(array_unique($purchased));
    }
    $groups = api_play_source_groups((string)($video['v_playdata'] ?? ($video['playdata'] ?? '')));
    $sourceAccess = [];
    foreach ($groups as $group) {
        $count = intval($group['count'] ?? 0);
        foreach ($group['episodes'] as $episode) {
            $count = max($count, intval($episode['index']) + 1);
        }
        $restricted = api_charge_episode_indexes($video['v_vip'] ?? '', $count);
        $charged = $money > 0 ? $restricted : [];
        $hasPassword = trim((string)($video['v_psd'] ?? '')) !== '';
        $episodeAccess = [];
        foreach ($group['episodes'] as $episode) {
            $index = intval($episode['index']);
            $chargeable = in_array($index, $charged, true);
            $bought = in_array($index, $purchased, true);
            $episodeAccess[] = [
                'index' => $index,
                'chargeable' => $chargeable,
                'purchased' => $bought,
                'accessible' => !$chargeable || $payAll || $bought,
                'price' => $chargeable ? $money : 0,
                'password_required' => $hasPassword && ($video['v_vip'] === '' || !in_array($index, $restricted, true))
            ];
        }
        $sourceAccess[] = ['index' => intval($group['index']), 'episodes' => $episodeAccess];
    }
    return [
        'vid' => $vid,
        'logged_in' => $logged,
        'points' => $balance,
        'points_name' => api_points_name(),
        'money' => $money,
        'try_seconds' => $try,
        'pay_all' => $payAll,
        'purchased_episodes' => $purchased,
        'password_required' => trim((string)($video['v_psd'] ?? '')) !== '',
        'password_unlocked' => api_play_password_unlocked($vid),
        'password_qr' => api_play_password_qr(),
        'sources' => $sourceAccess
    ];
}

function api_player_context($vid, $sourceIndex, $episodeIndex) {
    global $dsql;
    $vid = intval($vid);
    $sourceIndex = max(0, intval($sourceIndex));
    $episodeIndex = intval($episodeIndex);
    if ($vid <= 0 || $episodeIndex < 0) {
        json_output(null, 400, '请选择要播放的剧集');
    }

    $video = $dsql->GetOne("select d.v_id,d.tid,d.v_money,d.v_try,d.v_vip,d.v_psd,p.body as playdata from sea_data d left join sea_playdata p on p.v_id=d.v_id where d.v_id=$vid and d.v_recycled=0");
    if (!is_array($video)) {
        json_output(null, 404, '视频不存在');
    }
    $groups = api_play_source_groups((string)($video['playdata'] ?? ''));
    if (!isset($groups[$sourceIndex])) {
        json_output(null, 404, '播放线路不存在');
    }
    $group = $groups[$sourceIndex];
    $selectedEpisode = null;
    foreach ($group['episodes'] as $item) {
        if (intval($item['index']) === $episodeIndex) {
            $selectedEpisode = $item;
            break;
        }
    }
    if (!$selectedEpisode) {
        json_output(null, 404, '当前线路剧集不存在或没有可播放地址');
    }

    $access = api_video_access($video);
    $episodeAccess = null;
    foreach ($access['sources'] as $sourceAccess) {
        if (intval($sourceAccess['index']) !== $sourceIndex) {
            continue;
        }
        foreach ($sourceAccess['episodes'] as $item) {
            if (intval($item['index']) === $episodeIndex) {
                $episodeAccess = $item;
                break 2;
            }
        }
    }
    if (!is_array($episodeAccess)) {
        json_output(null, 404, '当前剧集观看权限不存在');
    }

    $base = [
        'vid' => $vid,
        'source' => $sourceIndex,
        'episode' => $episodeIndex,
        'episode_name' => (string)$selectedEpisode['name'],
        'original_from' => (string)($selectedEpisode['from'] ?? ''),
        'resume_supported' => false,
        'trial_control_supported' => false
    ];

    $resolved = player_rules_resolve(
        (string)($selectedEpisode['from'] ?? ''),
        (string)$selectedEpisode['url']
    );
    // 所有播放来源都执行播放密码与单集收费拦截；
    // 试看与自动连播仅最终使用海洋播放器（dm / art）时支持。
    $accessControl = true;
    $isArtPlayer = in_array($resolved['selected_from'], array('dm', 'art'), true);
    $trySeconds = $isArtPlayer ? max(0, intval($access['try_seconds'] ?? 0)) : 0;

    if (!empty($episodeAccess['password_required']) && empty($access['password_unlocked'])) {
        return array_merge($base, [
            'mode' => 'blocked',
            'blocked' => 'password',
            'reason' => 'password_required',
            'selected_from' => $resolved['selected_from'],
            'access_control' => true,
            'effective_access' => ['accessible' => false, 'password_required' => true, 'chargeable' => false]
        ]);
    }

    $chargeLocked = $accessControl
        && !empty($episodeAccess['chargeable'])
        && empty($episodeAccess['accessible'])
        && $trySeconds <= 0;
    if ($chargeLocked) {
        return array_merge($base, [
            'mode' => 'blocked',
            'blocked' => 'purchase',
            'reason' => 'purchase_required',
            'selected_from' => $resolved['selected_from'],
            'access_control' => true,
            'effective_access' => ['accessible' => false, 'password_required' => false, 'chargeable' => true]
        ]);
    }

    $trialAllowed = $isArtPlayer
        && !empty($episodeAccess['chargeable'])
        && empty($episodeAccess['accessible'])
        && $trySeconds > 0;
    $result = array_merge($base, [
        'selected_from' => $resolved['selected_from'],
        'mode' => $resolved['mode'],
        'reason' => $resolved['reason'],
        'template' => $resolved['template'],
        'access_control' => $accessControl,
        'effective_access' => [
            'accessible' => $accessControl ? !empty($episodeAccess['accessible']) : true,
            'password_required' => $accessControl ? !empty($episodeAccess['password_required']) : false,
            'chargeable' => $accessControl ? !empty($episodeAccess['chargeable']) : false,
            'trial_only' => $trialAllowed
        ],
        'trial_allowed' => $trialAllowed,
        'web_trial_uncontrolled' => false,
        'resume_supported' => $resolved['mode'] === 'native',
        'trial_control_supported' => $trialAllowed && $resolved['mode'] === 'native'
    ]);

    if ($resolved['mode'] === 'web') {
        // 票据保存在 Session 中，匿名访问时按需启动会话
        if (session_status() !== PHP_SESSION_ACTIVE && function_exists('sea_front_session_start')) {
            sea_front_session_start();
        }
        $ticket = player_rules_create_ticket([
            'vid' => $vid,
            'vfrom' => $sourceIndex,
            'vpart' => $episodeIndex,
            'now' => (string)$selectedEpisode['url'],
            'pn' => $resolved['selected_from'],
            'template' => $resolved['template'],
            'interfaces' => player_rules_load()['interfaces']
        ]);
        if ($ticket === '') {
            json_output(null, 503, '播放上下文创建失败，请稍后重试');
        }
        $result['host_url'] = player_rules_site_base_path() . '/app/player/host.php?ticket=' . rawurlencode($ticket);
        $result['parse_interfaces'] = player_rules_public_interfaces($resolved['parser_slots']);
    } elseif ($resolved['mode'] === 'external_info' || $resolved['mode'] === 'cloud_info') {
        $rawUrl = (string)$selectedEpisode['url'];
        $link = $rawUrl;
        $password = '';
        if ($resolved['mode'] === 'cloud_info') {
            $parts = explode(',', $rawUrl, 2);
            $link = trim($parts[0]);
            $password = trim((string)($parts[1] ?? ''));
        }
        $result['link'] = $link;
        $result['password'] = $password;
        $scheme = strtolower((string)(parse_url($link, PHP_URL_SCHEME) ?? ''));
        $result['link_valid'] = in_array($scheme, ['http', 'https'], true);
    }

    return $result;
}

function api_named_lock($name, $timeout = 5) {
    global $dsql;
    $lockName = 'seacms_' . substr(hash('sha256', $name), 0, 40);
    $row = $dsql->GetOne("select get_lock('$lockName'," . max(1, intval($timeout)) . ") as locked");
    return is_array($row) && intval($row['locked']) === 1;
}

function api_named_unlock($name) {
    global $dsql;
    $lockName = 'seacms_' . substr(hash('sha256', $name), 0, 40);
    $dsql->GetOne("select release_lock('$lockName') as released");
}

// 会员中心：评论目标名称（视频 / 文章）
function api_content_name($vid, $mtype) {
    global $dsql;
    $vid = intval($vid);
    if ($vid <= 0) {
        return array('name' => '', 'pic' => '');
    }
    if (intval($mtype) === 1) {
        $news = $dsql->GetOne("select n_title,n_pic from sea_news where n_id=$vid");
        if (is_array($news)) {
            return array('name' => (string)$news['n_title'], 'pic' => (string)$news['n_pic']);
        }
        return array('name' => '', 'pic' => '');
    }
    $video = $dsql->GetOne("select v_name,v_pic from sea_data where v_id=$vid");
    return is_array($video)
        ? array('name' => (string)$video['v_name'], 'pic' => (string)$video['v_pic'])
        : array('name' => '', 'pic' => '');
}

// 搜索词过滤：去掉会触发 SQL 安全检查的字符与关键字
function api_keyword($value) {
    $value = strip_tags((string)$value);
    $value = preg_replace('/[()\'"`;\\\\]/u', '', $value);
    $value = preg_replace('/\b(select|union|benchmark|load_file|outfile)\b/i', '', $value);
    return api_escape(trim($value));
}

// JSONP 默认关闭，避免跨站读取数据
if ($callback !== '' && !API_ALLOW_JSONP) {
    json_output(null, 400, '不支持JSONP调用');
}

// ==================== API开关检查 ====================
if (!API_ENABLED) {
    json_output([
        'api_status' => 'disabled',
        'timestamp' => time()
    ], 503, API_DISABLED_MSG);
}

// 授权校验
api_guard($ac);

// APP 开关：手机端与 TV 端都关闭后，除握手与配置读取外其余接口停止提供数据
$__appCfg = api_app_config();
if ($__appCfg['open'] !== 'on' && $__appCfg['open_tv'] !== 'on' && $ac !== 'auth' && $ac !== 'appconfig') {
    json_output(['app_status' => 'disabled'], 403, 'APP 功能已关闭');
}

// 获取网站配置信息
function get_site_config() {
    global $dsql;
    $config = [];
    
    // 从配置文件读取基础信息
    $config['site_name'] = $GLOBALS['cfg_webname'];
    $config['site_url'] = $GLOBALS['cfg_basehost'];
    $config['site_keywords'] = $GLOBALS['cfg_keywords'];
    $config['site_description'] = $GLOBALS['cfg_description'];
    $config['site_icp'] = $GLOBALS['cfg_beian'];
    $config['site_copyright'] = $GLOBALS['cfg_powerby'];
    $config['site_version'] = $GLOBALS['cfg_version'];
    
    // 获取统计数据
    $total_video = $dsql->GetOne("SELECT COUNT(*) as count FROM sea_data WHERE v_recycled=0");
    $total_news = $dsql->GetOne("SELECT COUNT(*) as count FROM sea_news WHERE n_recycled=0");
    $total_member = $dsql->GetOne("SELECT COUNT(*) as count FROM sea_member");
    $total_comment = $dsql->GetOne("SELECT COUNT(*) as count FROM sea_comment WHERE ischeck=1 AND report_hidden=0");
    
    $config['total_video'] = $total_video['count'];
    $config['total_news'] = $total_news['count'];
    $config['total_member'] = $total_member['count'];
    $config['total_comment'] = $total_comment['count'];
    
    return $config;
}

// 构建分类树（一次查询，避免递归执行同名查询覆盖结果集）
function build_type_tree($rows, $upid) {
    $types = [];
    foreach ($rows as $row) {
        if (intval($row['upid']) !== intval($upid)) {
            continue;
        }
        $type = [
            'id' => $row['tid'],
            'name' => $row['tname'],
            'upid' => $row['upid'],
            'order' => $row['torder']
        ];
        $type['children'] = build_type_tree($rows, $row['tid']);
        $types[] = $type;
    }
    return $types;
}

// 获取视频分类列表
function get_video_types() {
    global $dsql;
    static $rows = null;
    if ($rows === null) {
        $rows = [];
        $dsql->SetQuery("SELECT tid,tname,upid,torder FROM sea_type WHERE tptype=0 AND ishidden=0 ORDER BY torder ASC");
        $dsql->Execute('all_video_types');
        while($row = $dsql->GetArray('all_video_types')) {
            $rows[] = $row;
        }
    }
    return build_type_tree($rows, 0);
}

// 获取文章分类列表
function get_news_types() {
    global $dsql;
    static $rows = null;
    $newsListChannelAllowed = function_exists('meili_cache_channel_allowed') ? meili_cache_channel_allowed('news_list') : true;
    $cacheEnabled = $newsListChannelAllowed && function_exists('redis_opt_active') && redis_opt_active('list_cache_enabled') && function_exists('redis_opt_cache_get');
    $cacheKey = '';
    if ($rows === null) {
        $rows = [];
        if ($cacheEnabled) {
            $ver = function_exists('redis_opt_version') ? redis_opt_version('news') : '1';
            $cacheKey = 'news:types:v' . $ver;
            $cached = redis_opt_cache_get($cacheKey, $found);
            if ($found && is_array($cached)) {
                $rows = $cached;
            }
        }
        if (!$rows) {
            $rows = [];
            $dsql->SetQuery("SELECT tid,tname,upid,torder FROM sea_type WHERE tptype=1 AND ishidden=0 ORDER BY torder ASC");
            $dsql->Execute('all_news_types');
            while($row = $dsql->GetArray('all_news_types')) {
                $rows[] = $row;
            }
            if ($cacheEnabled && $cacheKey !== '' && $rows) {
                $ttl = function_exists('meili_news_cache_ttl') ? meili_news_cache_ttl() : 60;
                redis_opt_cache_set($cacheKey, $rows, $ttl);
            }
        }
    }
    return build_type_tree($rows, 0);
}

// 获取视频列表
function get_video_list($params = []) {
    global $dsql;
    $page = isset($params['page']) ? max(1, intval($params['page'])) : 1;
    $pagesize = isset($params['pagesize']) ? max(1, min(60, intval($params['pagesize']))) : 20;
    $type = isset($params['type']) ? intval($params['type']) : 0;
    $order = isset($params['order']) ? trim($params['order']) : 'time';
    $keyword = isset($params['keyword']) ? api_keyword(trim($params['keyword'])) : '';
    $state = isset($params['state']) ? intval($params['state']) : -1;
    $area = isset($params['area']) ? api_escape(trim($params['area'])) : '';
    $year = isset($params['year']) ? api_escape(trim($params['year'])) : '';
    $letter = isset($params['letter']) ? api_escape(trim($params['letter'])) : '';
    $lang = isset($params['lang']) ? api_escape(trim($params['lang'])) : '';
    $jq = isset($params['jq']) ? api_escape(trim($params['jq'])) : '';
    $commend = isset($params['commend']) ? intval($params['commend']) : -1;
    $free = isset($params['free']) ? intval($params['free']) : 0;
    
    $offset = ($page - 1) * $pagesize;
    $where = ['v_recycled=0'];
    
    if ($type > 0) {
        $typeIds = [intval($type)];
        $dsql->SetQuery("SELECT tid FROM sea_type WHERE upid='" . intval($type) . "'");
        $dsql->Execute('sub_types');
        while($sub = $dsql->GetArray('sub_types')) {
            $typeIds[] = intval($sub['tid']);
        }
        $where[] = "tid IN (" . implode(',', $typeIds) . ")";
    }
    if ($keyword) {
        $where[] = "(v_name LIKE '%$keyword%' OR v_actor LIKE '%$keyword%' OR v_director LIKE '%$keyword%' OR v_nickname LIKE '%$keyword%')";
    }
    if ($state >= 0) {
        // state=1 连载中（已更新集数大于 0），state=0 完结
        $where[] = $state > 0 ? "v_state>0" : "v_state='0'";
    }
    if ($area) {
        $where[] = "v_publisharea='$area'";
    }
    if ($year) {
        $where[] = "v_publishyear='$year'";
    }
    if ($letter) {
        $where[] = "v_letter='$letter'";
    }
    if ($lang) {
        $where[] = "v_lang='$lang'";
    }
    if ($jq) {
        $where[] = "v_jq LIKE '%$jq%'";
    }
    if ($commend >= 0) {
        $where[] = "v_commend='$commend'";
    }
    if ($free === 1) {
        $where[] = "v_money='0'";
    }
    
    $where_str = implode(' AND ', $where);
    
    // 排序
    $order_map = [
        'time' => 'v_addtime DESC',
        'timeasc' => 'v_addtime ASC',
        'hit' => 'v_hit DESC',
        'hitasc' => 'v_hit ASC',
        'score' => 'CASE WHEN v_scorenum > 0 AND NOT (v_scorenum = 1 AND v_score = 0) THEN v_score / v_scorenum ELSE 0 END DESC',
        'id' => 'v_id DESC',
        'idasc' => 'v_id ASC',
        'commend' => 'v_commend DESC',
        'random' => 'RAND()'
    ];
    $order_str = isset($order_map[$order]) ? $order_map[$order] : $order_map['time'];

    $meiliStart = microtime(true);
    $meiliAttempt = null;
    $meiliKeyword = '';
    $meiliFilterSummary = '';
    $meiliEligible = ($order !== 'random') && ($year === '' || preg_match('/^[0-9]+$/', (string)$year));
    if ($meiliEligible) {
        {
            $meiliFilters = ['recycled' => 0];
            if ($type > 0) {
                $meiliFilters['type_ids'] = $type;
            }
            if ($state >= 0) {
                $meiliFilters['is_finished'] = $state > 0 ? 1 : 0;
            }
            if ($area !== '') {
                $meiliFilters['area'] = stripslashes($area);
            }
            if ($year !== '') {
                $meiliFilters['year'] = intval($year);
            }
            if ($letter !== '') {
                $meiliFilters['letter'] = stripslashes($letter);
            }
            if ($lang !== '') {
                $meiliFilters['lang'] = stripslashes($lang);
            }
            if ($jq !== '') {
                $meiliFilters['jq'] = stripslashes($jq);
            }
            if ($commend >= 0) {
                $meiliFilters['commend'] = $commend;
            }
            if ($free === 1) {
                $meiliFilters['is_paid'] = 0;
            }
            $meiliKeyword = $keyword !== '' ? stripslashes($keyword) : '';
            $meiliFilterList = meili_build_video_filters($meiliFilters);
            $meiliFilterSummary = implode(' AND ', $meiliFilterList);
            $meiliOrder = $order === 'score' ? 'score_avg' : $order;
            if (!in_array($meiliOrder, ['time', 'timeasc', 'hit', 'hitasc', 'id', 'idasc', 'commend', 'score_avg'], true)) {
                $meiliOrder = 'time';
            }
            $meiliSelect = 'v_id,tid,v_name,v_nickname,v_actor,v_director,v_pic,v_spic,v_state,v_hit,v_digg,v_tread,v_score,v_scorenum,v_commend,v_addtime,v_publishyear,v_publisharea,v_lang,v_note,v_letter,v_money';
            $meiliRes = meili_video_search_rows('mobile', $meiliKeyword, $meiliFilterList, $meiliOrder, $page, $pagesize, $meiliSelect, true, ['filter_summary' => $meiliFilterSummary]);
            if ($meiliRes['ok']) {
                $list = [];
                foreach ($meiliRes['rows'] as $row) {
                    $scoreNum = sea_score_effective_num($row['v_score'], $row['v_scorenum']);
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
                        'score' => $scoreNum > 0 ? round($row['v_score'] / $scoreNum, 1) : 0,
                        'scorenum' => $scoreNum,
                        'commend' => $row['v_commend'],
                        'addtime' => $row['v_addtime'],
                        'year' => $row['v_publishyear'],
                        'area' => $row['v_publisharea'],
                        'lang' => $row['v_lang'],
                        'note' => $row['v_note'],
                        'letter' => $row['v_letter'],
                        'money' => $row['v_money']
                    ];
                }
                $total = intval($meiliRes['total']);
                return [
                    'list' => $list,
                    'total' => $total,
                    'page' => $page,
                    'pagesize' => $pagesize,
                    'totalpage' => ceil($total / $pagesize)
                ];
            }
            if (!empty($meiliRes['attempted'])) {
                $meiliAttempt = $meiliRes;
            }
        }
    }

    // 获取总数
    $count_sql = "SELECT COUNT(*) as total FROM sea_data WHERE $where_str";
    $count = $dsql->GetOne($count_sql);
    $total = is_array($count) ? intval($count['total']) : 0;
    
    // 获取数据
    $list = [];
    $sql = "SELECT v_id,tid,v_name,v_nickname,v_actor,v_director,v_pic,v_spic,v_state,v_hit,v_digg,v_tread,v_score,v_scorenum,v_commend,v_addtime,v_publishyear,v_publisharea,v_lang,v_note,v_letter,v_money FROM sea_data WHERE $where_str ORDER BY $order_str LIMIT $offset,$pagesize";
    $dsql->SetQuery($sql);
    $dsql->Execute('videos');
    while($row = $dsql->GetArray('videos')) {
        $scoreNum = sea_score_effective_num($row['v_score'], $row['v_scorenum']);
        $video = [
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
            'score' => $scoreNum > 0 ? round($row['v_score'] / $scoreNum, 1) : 0,
            'scorenum' => $scoreNum,
            'commend' => $row['v_commend'],
            'addtime' => $row['v_addtime'],
            'year' => $row['v_publishyear'],
            'area' => $row['v_publisharea'],
            'lang' => $row['v_lang'],
            'note' => $row['v_note'],
            'letter' => $row['v_letter'],
            'money' => $row['v_money']
        ];
        $list[] = $video;
    }
    if (is_array($meiliAttempt)) {
        meili_record_fallback('mobile', $meiliKeyword, $meiliFilterSummary, $meiliAttempt, $total, $meiliStart);
    }
    
    return [
        'list' => $list,
        'total' => $total,
        'page' => $page,
        'pagesize' => $pagesize,
        'totalpage' => ceil($total / $pagesize)
    ];
}

// 获取视频详情
function get_video_detail($id) {
    global $dsql;
    $id = intval($id);
    
    // 基本信息
    $video = $dsql->GetOne("SELECT * FROM sea_data WHERE v_id='$id'");
    if (!$video) {
        return null;
    }

    // 访问详情页累加热度
    $dsql->ExecuteNoneQuery("UPDATE sea_data SET v_hit=v_hit+1 WHERE v_id='$id'");
    $video['v_hit'] = intval($video['v_hit']) + 1;
    // 详细内容
    $content = $dsql->GetOne("SELECT body FROM sea_content WHERE v_id='$id'");
    $video['body'] = $content ? $content['body'] : '';
    
    // 播放地址
    $playdata = $dsql->GetOne("SELECT * FROM sea_playdata WHERE v_id='$id'");
    $video['playdata'] = $playdata ? $playdata['body'] : '';
    $video['v_playdata'] = $video['playdata'];
    $video['downloaddata'] = $playdata ? $playdata['body1'] : '';
    
    // 分类名称
    $type = $dsql->GetOne("SELECT tname FROM sea_type WHERE tid='{$video['tid']}'");
    $typename = $type ? $type['tname'] : '';
    $scoreNum = sea_score_effective_num($video['v_score'], $video['v_scorenum']);
    
    return [
        'v_id' => intval($video['v_id']),
        'v_name' => $video['v_name'],
        'v_pic' => $video['v_pic'],
        'v_note' => $video['v_note'],
        'v_score' => $scoreNum > 0 ? round($video['v_score'] / $scoreNum, 1) : 0,
        'v_scorenum' => $scoreNum,
        'v_hit' => $video['v_hit'],
        'v_publishyear' => $video['v_publishyear'],
        'v_publisharea' => $video['v_publisharea'],
        'v_lang' => $video['v_lang'],
        'v_actor' => $video['v_actor'],
        'v_director' => $video['v_director'],
        'v_content' => $video['body'],
        'v_playdata' => $video['v_playdata'],
        'v_money' => intval($video['v_money']),
        'v_try' => intval($video['v_try']),
        'v_vip' => (string)$video['v_vip'],
        'v_psd_enabled' => trim((string)$video['v_psd']) !== '',
        'tid' => intval($video['tid']),
        'typename' => $typename,
        'body' => $video['body'],
        'playdata' => $video['playdata'],
        'points_name' => api_points_name(),
        'play_password_qr' => api_play_password_qr(),
        'access' => api_video_access($video)
    ];
}

// 获取文章列表
function get_news_list($params = []) {
    global $dsql;
    $page = isset($params['page']) ? max(1, intval($params['page'])) : 1;
    $pagesize = isset($params['pagesize']) ? max(1, min(50, intval($params['pagesize']))) : 20;
    $type = isset($params['type']) ? intval($params['type']) : 0;
    $keyword = isset($params['keyword']) ? api_keyword(trim($params['keyword'])) : '';
    
    $offset = ($page - 1) * $pagesize;
    $where = ['n_recycled=0'];
    
    if ($type > 0) {
        $where[] = "tid='$type'";
    }
    if ($keyword) {
        $where[] = "(n_title LIKE '%$keyword%' OR n_keyword LIKE '%$keyword%')";
    }
    
    $where_str = implode(' AND ', $where);
    
    $total = null;
    $rows = [];
    $meiliOk = false;
    if (function_exists('meili_news_search_ids')) {
        $mCfg = meili_config_read();
        $mFilters = array('recycled' => 0);
        if ($type > 0) {
            $mFilters['type_ids'] = array($type);
        }
        $mFilterList = meili_build_news_filters($mFilters);
        $mRes = meili_news_search_ids($mCfg, $keyword, $mFilterList, 'time', $page, $pagesize, array('channel' => 'news_list', 'cache_channel' => 'news_list', 'filter_summary' => 'api_news_list', 'attributes_to_search_on' => array('n_title', 'n_keyword')));
        if ($mRes['ok']) {
            $total = intval($mRes['total']);
            $meiliOk = true;
            $ids = array_values(array_filter(array_map('intval', $mRes['ids'])));
            if ($ids) {
                $idList = implode(',', $ids);
                $select = "SELECT n_id,tid,n_title,n_pic,n_author,n_hit,n_digg,n_tread,n_addtime,n_outline,n_note FROM sea_news WHERE n_id IN ($idList) ORDER BY FIELD(n_id,$idList)";
                $dsql->SetQuery($select);
                $dsql->Execute('news_meili');
                while($row = $dsql->GetArray('news_meili')) {
                    $rows[] = $row;
                }
            }
        }
    }
    if (!$meiliOk) {
        // 获取总数
        $count = $dsql->GetOne("SELECT COUNT(*) as total FROM sea_news WHERE $where_str");
        $total = $count['total'];
        
        // 获取数据
        $sql = "SELECT n_id,tid,n_title,n_pic,n_author,n_hit,n_digg,n_tread,n_addtime,n_outline,n_note FROM sea_news WHERE $where_str ORDER BY n_addtime DESC LIMIT $offset,$pagesize";
        $dsql->SetQuery($sql);
        $dsql->Execute('news');
        while($row = $dsql->GetArray('news')) {
            $rows[] = $row;
        }
    }
    $list = [];
    foreach ($rows as $row) {
        $news = [
            'id' => $row['n_id'],
            'type_id' => $row['tid'],
            'title' => $row['n_title'],
            'pic' => $row['n_pic'],
            'author' => $row['n_author'],
            'hit' => $row['n_hit'],
            'digg' => $row['n_digg'],
            'tread' => $row['n_tread'],
            'addtime' => $row['n_addtime'],
            'outline' => $row['n_outline'],
            'note' => $row['n_note']
        ];
        $list[] = $news;
    }
    
    return [
        'list' => $list,
        'total' => $total,
        'page' => $page,
        'pagesize' => $pagesize,
        'totalpage' => ceil($total / $pagesize)
    ];
}

// 获取文章详情
function get_news_detail($id) {
    global $dsql;
    $id = intval($id);
    $news = function_exists('meili_news_detail_row') ? meili_news_detail_row($id) : null;
    if (!$news) {
        $news = $dsql->GetOne("SELECT * FROM sea_news WHERE n_id='$id'");
    }
    if (!$news) {
        return null;
    }
    // 分类名称
    $type = $dsql->GetOne("SELECT tname FROM sea_type WHERE tid='{$news['tid']}'");
    $news['typename'] = $type ? $type['tname'] : '';
    return $news;
}

// 获取评论列表
function get_comment_list($params = []) {
    global $dsql;
    $page = isset($params['page']) ? max(1, intval($params['page'])) : 1;
    $pagesize = isset($params['pagesize']) ? max(1, min(50, intval($params['pagesize']))) : 20;
    $vid = isset($params['vid']) ? intval($params['vid']) : 0;
    $typeid = isset($params['typeid']) ? intval($params['typeid']) : 0;
    
    $offset = ($page - 1) * $pagesize;
    $where = ['ischeck=1', 'report_hidden=0'];
    
    $where[] = 'm_type=0';
    if ($vid > 0) {
        $where[] = "v_id='$vid'";
    }
    if ($typeid > 0) {
        $where[] = "typeid='$typeid'";
    }
    
    $where_str = implode(' AND ', $where);
    
    $count = $dsql->GetOne("SELECT COUNT(*) as total FROM sea_comment WHERE $where_str");
    $total = $count['total'];
    
    $list = [];
    $commentIds = [];
    $sql = "SELECT id,uid,v_id,typeid,username,dtime,reply,msg,agree,anti,pic,vote,report_count FROM sea_comment WHERE $where_str ORDER BY dtime DESC LIMIT $offset,$pagesize";
    $dsql->SetQuery($sql);
    $dsql->Execute('comments');
    while($row = $dsql->GetArray('comments')) {
        $commentIds[] = intval($row['id']);
        $list[] = $row;
    }
    $voteStatuses = ci_comment_vote_statuses($commentIds, ci_comment_voter_key(api_current_uid()));
    $memberIds = [];
    $memberNames = [];
    $replyParentIds = [];
    foreach ($list as $row) {
        $uid = intval($row['uid']);
        if ($uid > 0) {
            $memberIds[$uid] = $uid;
        }
        $username = trim((string)$row['username']);
        if ($username !== '') {
            $memberNames[$username] = $username;
        }
        $replyParentId = intval($row['reply'] ?? 0);
        if ($replyParentId > 0) {
            $replyParentIds[$replyParentId] = $replyParentId;
        }
    }
    // 查询被回复评论的作者，供各端在回复内容前展示 @用户名
    $replyNames = [];
    if ($replyParentIds) {
        $dsql->SetQuery("SELECT id,username FROM sea_comment WHERE id IN (" . implode(',', array_values($replyParentIds)) . ")");
        $dsql->Execute('comment_reply_parents');
        while ($parent = $dsql->GetArray('comment_reply_parents')) {
            $replyNames[intval($parent['id'])] = trim((string)$parent['username']);
        }
    }
    $avatarsById = [];
    $avatarsByName = [];
    if ($memberIds || $memberNames) {
        $memberWhere = [];
        if ($memberIds) {
            $memberWhere[] = 'id IN (' . implode(',', array_values($memberIds)) . ')';
        }
        if ($memberNames) {
            $escapedNames = array_map('api_escape', array_values($memberNames));
            $memberWhere[] = "username IN ('" . implode("','", $escapedNames) . "')";
        }
        $memberQuery = "SELECT id,username,pic FROM sea_member WHERE " . implode(' OR ', $memberWhere);
        $dsql->SetQuery($memberQuery);
        $dsql->Execute('comment_member_avatars');
        while ($member = $dsql->GetArray('comment_member_avatars')) {
            $avatar = trim((string)($member['pic'] ?? ''));
            if ($avatar === '') {
                continue;
            }
            $avatarsById[intval($member['id'])] = $avatar;
            $avatarsByName[(string)$member['username']] = $avatar;
        }
    }
    foreach ($list as $index => $row) {
        $cid = intval($row['id']);
        $uid = intval($row['uid']);
        $username = (string)$row['username'];
        $replyParentId = intval($row['reply'] ?? 0);
        $list[$index]['reply'] = $replyParentId;
        $list[$index]['reply_username'] = $replyParentId > 0 && array_key_exists($replyParentId, $replyNames)
            ? ($replyNames[$replyParentId] !== '' ? $replyNames[$replyParentId] : '匿名用户')
            : '';
        $list[$index]['agree'] = max(0, intval($row['agree']));
        $list[$index]['anti'] = max(0, intval($row['anti']));
        $list[$index]['myvote'] = intval($voteStatuses[$cid] ?? 0);
        $list[$index]['avatar'] = $avatarsById[$uid] ?? $avatarsByName[$username] ?? '';
    }
    
    return [
        'list' => $list,
        'total' => $total,
        'page' => $page,
        'pagesize' => $pagesize,
        'totalpage' => ceil($total / $pagesize)
    ];
}

// 获取留言列表
function get_guestbook_list($params = []) {
    global $dsql;
    $page = isset($params['page']) ? max(1, intval($params['page'])) : 1;
    $pagesize = isset($params['pagesize']) ? max(1, min(50, intval($params['pagesize']))) : 20;
    
    $offset = ($page - 1) * $pagesize;
    
    $count = $dsql->GetOne("SELECT COUNT(*) as total FROM sea_guestbook WHERE ischeck=1");
    $total = $count['total'];
    
    $list = [];
    // 仅返回公开字段，剔除 ip、uid、mid 等内部信息
    $sql = "SELECT id,title,uname,msg,posttime,dtime FROM sea_guestbook WHERE ischeck=1 ORDER BY dtime DESC LIMIT $offset,$pagesize";
    $dsql->SetQuery($sql);
    $dsql->Execute('guestbook');
    while($row = $dsql->GetArray('guestbook')) {
        $list[] = [
            'id' => intval($row['id']),
            'title' => (string)$row['title'],
            'uname' => (string)$row['uname'],
            'msg' => (string)$row['msg'],
            'posttime' => intval($row['posttime']),
            'dtime' => intval($row['dtime'])
        ];
    }
    
    return [
        'list' => $list,
        'total' => $total,
        'page' => $page,
        'pagesize' => $pagesize,
        'totalpage' => ceil($total / $pagesize)
    ];
}

// 获取会员收藏列表
function get_favorite_list($uid, $params = []) {
    global $dsql;
    $uid = intval($uid);
    $page = isset($params['page']) ? max(1, intval($params['page'])) : 1;
    $pagesize = isset($params['pagesize']) ? max(1, min(50, intval($params['pagesize']))) : 20;
    
    $offset = ($page - 1) * $pagesize;
    
    $count = $dsql->GetOne("SELECT COUNT(*) as total FROM sea_favorite WHERE uid='$uid'");
    $total = $count['total'];
    
    $list = [];
    $sql = "SELECT f.*,d.v_name,d.v_pic FROM sea_favorite f LEFT JOIN sea_data d ON f.vid=d.v_id WHERE f.uid='$uid' ORDER BY f.kptime DESC LIMIT $offset,$pagesize";
    $dsql->SetQuery($sql);
    $dsql->Execute('favorites');
    while($row = $dsql->GetArray('favorites')) {
        $list[] = $row;
    }
    
    return [
        'list' => $list,
        'total' => $total,
        'page' => $page,
        'pagesize' => $pagesize,
        'totalpage' => ceil($total / $pagesize)
    ];
}

// 获取会员信息（仅公开字段，敏感信息不返回）
function get_member_info($uid) {
    global $dsql;
    $uid = intval($uid);
    $member = $dsql->GetOne("SELECT id,username,gid,points,pic,vipendtime,regtime FROM sea_member WHERE id='$uid'");
    if (!is_array($member)) {
        return null;
    }
    $group = $dsql->GetOne("SELECT gname FROM sea_member_group WHERE gid=" . intval($member['gid']));
    return [
        'id' => intval($member['id']),
        'username' => (string)$member['username'],
        'gid' => intval($member['gid']),
        'group_name' => is_array($group) ? (string)$group['gname'] : '注册用户',
        'points' => intval($member['points']),
        'pic' => (string)$member['pic'],
        'vipendtime' => intval($member['vipendtime']),
        'regtime' => intval($member['regtime'])
    ];
}

// 获取专题列表
function get_topic_list($params = []) {
    global $dsql;
    $page = isset($params['page']) ? max(1, intval($params['page'])) : 1;
    $pagesize = isset($params['pagesize']) ? max(1, min(50, intval($params['pagesize']))) : 20;
    
    $offset = ($page - 1) * $pagesize;
    
    $count = $dsql->GetOne("SELECT COUNT(*) as total FROM sea_topic");
    $total = $count['total'];
    
    $list = [];
    $sql = "SELECT * FROM sea_topic ORDER BY addtime DESC LIMIT $offset,$pagesize";
    $dsql->SetQuery($sql);
    $dsql->Execute('topics');
    while($row = $dsql->GetArray('topics')) {
        $list[] = $row;
    }
    
    return [
        'list' => $list,
        'total' => $total,
        'page' => $page,
        'pagesize' => $pagesize,
        'totalpage' => ceil($total / $pagesize)
    ];
}

// 获取专题详情
function get_topic_detail($id) {
    global $dsql;
    $id = intval($id);
    if ($id <= 0) {
        return null;
    }
    $topic = $dsql->GetOne("SELECT * FROM sea_topic WHERE id='$id'");
    if (!$topic) {
        return null;
    }

    $ids = [];
    $raw = isset($topic['vod']) ? (string) $topic['vod'] : '';
    foreach (explode('ttttt', $raw) as $piece) {
        $vid = intval(trim($piece));
        if ($vid > 0) {
            $ids[] = $vid;
        }
    }
    $ids = array_values(array_unique($ids));

    $list = [];
    if ($ids) {
        $idStr = implode(',', $ids);
        $dsql->SetQuery("SELECT v_id,tid,v_name,v_pic,v_spic,v_state,v_hit,v_score,v_scorenum,v_commend,v_addtime,v_publishyear,v_publisharea,v_note FROM sea_data WHERE v_id IN ($idStr) AND v_recycled=0");
        $dsql->Execute('topic_videos');
        $rows = [];
        while ($row = $dsql->GetArray('topic_videos')) {
            $scoreNum = sea_score_effective_num($row['v_score'], $row['v_scorenum']);
            $rows[intval($row['v_id'])] = [
                'id' => $row['v_id'],
                'type_id' => $row['tid'],
                'name' => $row['v_name'],
                'pic' => $row['v_pic'],
                'spic' => $row['v_spic'],
                'state' => $row['v_state'],
                'hit' => $row['v_hit'],
                'score' => $scoreNum > 0 ? round($row['v_score'] / $scoreNum, 1) : 0,
                'scorenum' => $scoreNum,
                'commend' => $row['v_commend'],
                'addtime' => $row['v_addtime'],
                'year' => $row['v_publishyear'],
                'area' => $row['v_publisharea'],
                'note' => $row['v_note']
            ];
        }
        foreach ($ids as $vid) {
            if (isset($rows[$vid])) {
                $list[] = $rows[$vid];
            }
        }
    }

    return [
        'topic' => [
            'id' => $topic['id'],
            'name' => $topic['name'],
            'enname' => $topic['enname'],
            'pic' => $topic['pic'],
            'spic' => $topic['spic'],
            'des' => $topic['des'],
            'content' => $topic['content'],
            'addtime' => $topic['addtime']
        ],
        'list' => $list,
        'total' => count($list)
    ];
}

// AI 搜索：根据访客描述从片库中挑选影片
function ai_search_answer($message, $history = []) {
    global $dsql;

    require_once(__DIR__ . '/ai_recommend_config.php');
    $conf = ai_rec_config();
    if ($conf['open'] !== 'on' || $conf['search_page'] !== 'on') {
        return ['ok' => false, 'error' => 'AI 搜索暂未开启'];
    }
    require_once(__DIR__ . '/ai.php');
    if (!function_exists('deepseek_recommend_movies')) {
        return ['ok' => false, 'error' => 'AI 服务暂不可用'];
    }

    // 从描述中匹配分类
    $typeIds = [];
    $dsql->SetQuery("SELECT tid,tname FROM sea_type WHERE tname<>''");
    $dsql->Execute('ai_types');
    $types = [];
    while ($row = $dsql->GetArray('ai_types')) {
        $types[] = $row;
    }
    foreach ($types as $type) {
        if (mb_strpos($message, $type['tname']) !== false) {
            $typeIds[] = intval($type['tid']);
            $dsql->SetQuery("SELECT tid FROM sea_type WHERE upid='" . intval($type['tid']) . "'");
            $dsql->Execute('ai_sub_types');
            while ($sub = $dsql->GetArray('ai_sub_types')) {
                $typeIds[] = intval($sub['tid']);
            }
            break;
        }
    }
    $typeIds = array_values(array_unique($typeIds));

    $where = 'd.v_recycled=0';
    if ($typeIds) {
        $where .= ' AND d.tid IN (' . implode(',', $typeIds) . ')';
    }

    $sql = "SELECT d.v_id,d.v_name,d.v_pic,d.v_note,d.v_publishyear,d.v_publisharea,d.v_score,d.v_actor,d.v_director,t.tname
            FROM sea_data d LEFT JOIN sea_type t ON t.tid=d.tid
            WHERE $where ORDER BY d.v_hit DESC LIMIT 40";
    $dsql->SetQuery($sql);
    $dsql->Execute('ai_candidates');

    $candidates = [];
    $cards = [];
    while ($row = $dsql->GetArray('ai_candidates')) {
        $id = intval($row['v_id']);
        $candidates[] = [
            'id' => $id,
            'name' => $row['v_name'],
            'year' => intval($row['v_publishyear']),
            'area' => $row['v_publisharea'],
            'genre' => $row['tname'],
            'note' => $row['v_note'],
            'douban' => floatval($row['v_score']),
            'director' => $row['v_director'],
            'actor' => $row['v_actor']
        ];
        $scoreNum = sea_score_effective_num($row['v_score'], $row['v_scorenum']);
        $cards[$id] = [
            'id' => $id,
            'name' => $row['v_name'],
            'pic' => $row['v_pic'],
            'note' => $row['v_note'],
            'score' => $scoreNum > 0 ? round($row['v_score'] / $scoreNum, 1) : 0,
            'year' => $row['v_publishyear'],
            'area' => $row['v_publisharea']
        ];
    }

    $siteName = isset($GLOBALS['cfg_webname']) ? $GLOBALS['cfg_webname'] : '本站';
    $result = deepseek_recommend_movies($message, $candidates, $history, $siteName);
    if (!$result['ok']) {
        return ['ok' => false, 'error' => isset($result['error']) && $result['error'] ? $result['error'] : 'AI 服务暂不可用'];
    }

    $movies = [];
    if (!empty($result['movies']) && is_array($result['movies'])) {
        foreach ($result['movies'] as $movie) {
            $id = intval(isset($movie['id']) ? $movie['id'] : 0);
            if (isset($cards[$id])) {
                $card = $cards[$id];
                $card['reason'] = isset($movie['reason']) ? $movie['reason'] : '';
                $movies[] = $card;
            }
        }
    }

    return [
        'ok' => true,
        'reply' => isset($result['reply']) ? $result['reply'] : '',
        'movies' => $movies
    ];
}

// 提交留言（需登录，审核后展示）
function add_guestbook($uid, $message) {
    global $dsql;

    $member = api_member_brief($uid);
    if (!$member) {
        return ['ok' => false, 'error' => '请先登录'];
    }

    $message = trim(strip_tags((string) $message));
    if (mb_strlen($message, 'UTF-8') < 2) {
        return ['ok' => false, 'error' => '留言内容太短'];
    }
    if (mb_strlen($message, 'UTF-8') > 300) {
        $message = mb_substr($message, 0, 300, 'UTF-8');
    }

    // 留言间隔限频：与网页端 gbook.php 共用同一 IP 桶
    $feedbackTimes = intval($GLOBALS['cfg_feedback_times'] ?? 0);
    if ($feedbackTimes > 0 && !sea_server_limit_hit('guestbook:ip:' . api_client_ip(), 1, $feedbackTimes)) {
        return ['ok' => false, 'error' => '发布频繁，请稍后再操作！'];
    }

    // 前台提交实时合规检测（后台开关开启时生效；接口无票据，服务端直接调 AI）
    if (is_file(sea_INC . '/ai.php')) {
        require_once sea_INC . '/ai.php';
        if (!ai_input_censor_guard($message, 'gbook', '', '')) {
            return ['ok' => false, 'error' => '检测到不合规内容', 'reason' => 'ai_rejected'];
        }
    }

    $uname = api_escape($member['username']);
    $msg = api_escape($message);
    $ip = api_escape(api_client_ip());
    $now = time();
    // 是否审核由后台「留言审核」配置决定
    $needCheck = isset($GLOBALS['cfg_feedbackcheck']) && intval($GLOBALS['cfg_feedbackcheck']) === 1;
    $ischeck = $needCheck ? 0 : 1;

    $sql = "INSERT INTO sea_guestbook(uid,title,posttime,uname,ip,dtime,ischeck,msg)
            VALUES('" . intval($uid) . "','留言','$now','$uname','$ip','$now','$ischeck','$msg')";
    if (!$dsql->ExecuteNoneQuery($sql)) {
        return ['ok' => false, 'error' => '留言提交失败'];
    }

    return [
        'ok' => true,
        'needcheck' => $needCheck,
        'msg' => $needCheck ? '留言已提交，审核通过后展示' : '留言已发布'
    ];
}

// 发表评论（按后台评论开关控制游客/登录/关闭）
function add_comment($uid, $vid, $message) {
    global $dsql;

    $uid = intval($uid);
    $gate = ci_comment_can_publish($uid);
    if (empty($gate['ok'])) {
        return ['ok' => false, 'code' => intval($gate['code']), 'reason' => $gate['reason'], 'error' => $gate['msg']];
    }

    $member = $uid > 0 ? api_member_brief($uid) : null;
    if ($uid > 0 && !$member) {
        return ['ok' => false, 'error' => '请先登录'];
    }
    $username = $member ? (string)$member['username'] : '';
    $avatar = $member ? (string)($member['pic'] ?? '') : '';

    $vid = intval($vid);
    $video = $dsql->GetOne("SELECT tid FROM sea_data WHERE v_id='$vid' AND v_recycled=0");
    if (!is_array($video)) {
        return ['ok' => false, 'error' => '影片不存在'];
    }

    $muteCheck = ci_assert_can_publish($uid);
    if (empty($muteCheck['ok'])) {
        return ['ok' => false, 'error' => $muteCheck['msg'], 'reason' => 'muted', 'until' => intval($muteCheck['until'] ?? 0)];
    }

    $message = trim(strip_tags((string) $message));
    $message = preg_replace('/\s+/u', ' ', $message);
    if (mb_strlen($message, 'UTF-8') < 2) {
        return ['ok' => false, 'error' => '评论内容太短'];
    }
    if (mb_strlen($message, 'UTF-8') > 500) {
        $message = mb_substr($message, 0, 500, 'UTF-8');
    }
    if (ci_banned_hit($message) !== false) {
        return ['ok' => false, 'error' => '评论包含禁止发布的内容'];
    }
    if (is_file(sea_INC . '/ai.php')) {
        require_once sea_INC . '/ai.php';
        if (!ai_input_censor_guard($message, 'comment', '', '')) {
            return ['ok' => false, 'error' => '检测到不合规内容', 'reason' => 'ai_rejected'];
        }
    }
    $message = ci_filter_words($message);

    // 评论间隔限频：与网页端 cfg_comment_times 配置保持一致
    $commentTimes = intval($GLOBALS['cfg_comment_times'] ?? 0);
    if ($commentTimes > 0 && !sea_server_limit_hit('comment:ip:' . api_client_ip(), 1, $commentTimes)) {
        return ['ok' => false, 'code' => 429, 'reason' => 'rate_limited', 'error' => '评论太快，请休息一下再来评论！'];
    }

    $uname = api_escape($username);
    $msg = api_escape($message);
    $ip = api_escape(api_client_ip());
    $typeid = intval($video['tid']);
    $now = time();
    // 已取消评论审核：评论直接发布，后台「会员交互」可设置发布后默认隐藏
    $needCheck = false;
    $ischeck = 1;
    $publishHidden = ci_config('comment_publish_hidden', 0) ? 1 : 0;
    $hiddenReason = api_escape($publishHidden ? '评论发布后默认隐藏' : '');

    $sql = "INSERT INTO sea_comment(uid,v_id,typeid,username,ip,ischeck,report_hidden,hidden_reason,dtime,msg)
            VALUES('" . intval($uid) . "','$vid','$typeid','$uname','$ip','$ischeck','$publishHidden','$hiddenReason','$now','$msg')";
    if (!$dsql->ExecuteNoneQuery($sql)) {
        return ['ok' => false, 'error' => '评论提交失败'];
    }
    $newCommentId = intval($dsql->GetLastID());
    if ($newCommentId > 0) {
        meili_sync_comment($newCommentId, 'upsert');
    }
    ci_delete_comment_cache(0, $vid);

    $response = [
        'ok' => true,
        'needcheck' => $needCheck,
        'hidden' => (bool)$publishHidden,
        'msg' => '评论已发布'
    ];
    // 发布后默认隐藏时不回传评论对象，避免客户端本地乐观展示未公开内容
    if (!$publishHidden) {
        $response['comment'] = [
            'id' => $newCommentId,
            'uid' => intval($uid),
            'username' => $username,
            'avatar' => $avatar,
            'msg' => $message,
            'dtime' => $now,
            'agree' => 0,
            'anti' => 0,
            'myvote' => 0,
            'report_count' => 0
        ];
    }
    return $response;
}

// 影片评分（1-10 分，同一会话每部影片仅可评分一次）
function add_score($vid, $score) {
    global $dsql;

    $vid = intval($vid);
    $score = intval($score);
    if ($vid <= 0 || $score < 1 || $score > 10) {
        return ['ok' => false, 'error' => '评分参数错误'];
    }

    $video = $dsql->GetOne("SELECT v_id FROM sea_data WHERE v_id='$vid' AND v_recycled=0");
    if (!is_array($video)) {
        return ['ok' => false, 'error' => '影片不存在'];
    }

    $uid = api_current_uid();
    $actor = $uid > 0 ? ('u:' . $uid) : ('ip:' . api_client_ip());
    if (!sea_state_score_claim('video_score', $vid, $actor, 86400)) {
        return ['ok' => false, 'error' => '您已评分过该影片'];
    }

    $sql = "UPDATE sea_data SET v_scorenum=CASE WHEN v_scorenum=1 AND v_score=0 THEN 1 WHEN v_scorenum=0 THEN 1 ELSE v_scorenum+1 END, v_score=v_score+$score WHERE v_id='$vid'";
    if (!$dsql->ExecuteNoneQuery($sql)) {
        return ['ok' => false, 'error' => '评分失败，请稍后重试'];
    }

    $row = $dsql->GetOne("SELECT v_score,v_scorenum FROM sea_data WHERE v_id='$vid'");
    $sum = $row ? floatval($row['v_score']) : 0;
    $num = $row ? sea_score_effective_num($sum, $row['v_scorenum']) : 0;

    return [
        'ok' => true,
        'msg' => '评分成功，感谢参与',
        'score' => $num > 0 ? round($sum / $num, 1) : 0,
        'scorenum' => $num
    ];
}

// 播放报错反馈
function add_errand($vid, $message) {
    global $dsql;

    $vid = intval($vid);
    if ($vid <= 0) {
        return ['ok' => false, 'error' => '参数错误'];
    }

    $video = $dsql->GetOne("SELECT v_id FROM sea_data WHERE v_id='$vid' AND v_recycled=0");
    if (!is_array($video)) {
        return ['ok' => false, 'error' => '影片不存在'];
    }

    $message = trim(strip_tags((string) $message));
    if ($message === '') {
        $message = '播放页反馈播放异常';
    }
    if (mb_strlen($message, 'UTF-8') > 500) {
        $message = mb_substr($message, 0, 500, 'UTF-8');
    }

    // 报错间隔限频：与网页端 err.php 共用同一 IP 桶
    $feedbackTimes = intval($GLOBALS['cfg_feedback_times'] ?? 0);
    if ($feedbackTimes > 0 && !sea_server_limit_hit('erradd:ip:' . api_client_ip(), 1, $feedbackTimes)) {
        return ['ok' => false, 'error' => '提交过快，歇会再来报错吧'];
    }

    // 前台提交实时合规检测（后台开关开启时生效；接口无票据，服务端直接调 AI）
    if (is_file(sea_INC . '/ai.php')) {
        require_once sea_INC . '/ai.php';
        if (!ai_input_censor_guard($message, 'err', '', '')) {
            return ['ok' => false, 'error' => '检测到不合规内容', 'reason' => 'ai_rejected'];
        }
    }

    $uid = api_current_uid();
    $member = $uid > 0 ? api_member_brief($uid) : null;
    $author = $member ? $member['username'] : '游客';

    $author = api_escape($author);
    $errtxt = api_escape($message);
    $ip = api_escape(api_client_ip());
    $now = time();

    $sql = "INSERT INTO sea_erradd(vid,author,ip,errtxt,sendtime,ischeck)
            VALUES('$vid','$author','$ip','$errtxt','$now',0)";
    if (!$dsql->ExecuteNoneQuery($sql)) {
        return ['ok' => false, 'error' => '报错提交失败'];
    }

    return ['ok' => true, 'msg' => '报错已提交，感谢反馈'];
}

// 获取友情链接
function get_link_list($type = '') {
    global $dsql;
    $list = [];
    $where = 'ischeck=1';
    if ($type !== '') {
        $typeEsc = $dsql->realescape($type);
        $where .= " AND logo='$typeEsc'";
    }
    $sql = "SELECT * FROM sea_flink WHERE $where ORDER BY sortrank ASC";
    $dsql->SetQuery($sql);
    $dsql->Execute('links');
    while($row = $dsql->GetArray('links')) {
        $list[] = $row;
    }
    return $list;
}

// 获取搜索热词
function get_hot_keywords($limit = 20) {
    global $dsql;
    $list = [];
    $sql = "SELECT keyword,count FROM sea_search_keywords ORDER BY count DESC LIMIT $limit";
    $dsql->SetQuery($sql);
    $dsql->Execute('keywords');
    while($row = $dsql->GetArray('keywords')) {
        $list[] = $row;
    }
    return $list;
}

// 获取筛选选项
function get_filter_options() {
    global $dsql;
    $options = [];
    
    // 年代 / 地区 / 语言：读取后台筛选配置文件（每行一项）
    $read_admin_list = function ($filename) {
        $list = [];
        $path = sea_DATA . '/admin/' . $filename;
        if (is_file($path)) {
            $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (is_array($lines)) {
                foreach ($lines as $line) {
                    $value = trim(str_replace(["\xEF\xBB\xBF", "\r"], '', $line));
                    if ($value !== '') {
                        $list[] = $value;
                    }
                }
            }
        }
        return $list;
    };

    $options['years'] = $read_admin_list('publishyear.txt');
    $options['areas'] = $read_admin_list('publisharea.txt');
    $options['langs'] = $read_admin_list('publishyuyan.txt');
    
    // 剧情（剧情分类）
    $jqs = [];
    $dsql->SetQuery("SELECT tname FROM sea_jqtype WHERE ishidden=0 ORDER BY tid ASC");
    $dsql->Execute('jqs');
    while($row = $dsql->GetArray('jqs')) {
        if ($row['tname']) {
            $jqs[] = $row['tname'];
        }
    }
    $options['jqs'] = $jqs;
    
    // 首字母
    $letters = [];
    $dsql->SetQuery("SELECT DISTINCT v_letter FROM sea_data WHERE v_letter!='' AND v_recycled=0 ORDER BY v_letter ASC");
    $dsql->Execute('letters');
    while($row = $dsql->GetArray('letters')) {
        if ($row['v_letter']) {
            $letters[] = $row['v_letter'];
        }
    }
    $options['letters'] = $letters;
    
    return $options;
}

function api_check_captcha($validate) {
    if (intval($GLOBALS['cfg_feedback_ck']) !== 1) {
        return true;
    }
    $svali = strtolower((string)($_SESSION['sea_ckstr'] ?? ''));
    $validate = strtolower(trim((string)$validate));
    if ($svali === '' || $validate === '' || !hash_equals($svali, $validate)) {
        return false;
    }
    if (function_exists('ResetVdValue')) {
        ResetVdValue();
    }
    return true;
}

// ==================== 弹幕与播放器广告 ====================
if (in_array($ac, ['danmakuconfig','danmakulist','danmakusync','danmakusend','danmakureport','danmakemine','delmydanmaku','danmakeprefs','playerads','playeradevent'], true)) {
    require_once sea_INC . '/danmaku.php';
    require_once sea_INC . '/player_ads.php';
    dm_cleanup();
    $params = api_params();
    $uid = api_current_uid();
    $clientHeader = strtolower((string)($_SERVER['HTTP_X_APP_CLIENT'] ?? ''));
    $terminal = strpos($clientHeader, 'tv') === 0 ? 'tv' : 'mobile';
    if ($ac === 'danmakuconfig') {
        json_output(dm_public_config($uid, $terminal));
    }
    if ($ac === 'danmakulist') {
        json_output(dm_list($params, $uid));
    }
    if ($ac === 'danmakusync') {
        json_output(dm_sync($params, $uid));
    }
    if ($ac === 'danmakusend') {
        $result = dm_send($params, $uid, $terminal);
        if (empty($result['ok'])) {
            $code = intval($result['code'] ?? 400);
            json_output(['reason' => $result['reason'] ?? 'rejected'], $code, $result['msg'] ?? '发送失败');
        }
        json_output($result, 200, '发送成功');
    }
    if ($ac === 'danmakureport') {
        $result = dm_report($params, $uid);
        if (empty($result['ok'])) {
            json_output(['reason' => $result['reason'] ?? 'rejected'], intval($result['code'] ?? 400), $result['msg'] ?? '举报失败');
        }
        json_output($result, 200, $result['msg'] ?? '举报成功');
    }
    if ($ac === 'danmakemine') {
        api_require_member();
        json_output(dm_mine($uid, intval($params['page'] ?? 1), intval($params['limit'] ?? 20), intval($params['status'] ?? -1)));
    }
    if ($ac === 'delmydanmaku') {
        api_require_member();
        $cid = intval($params['id'] ?? $params['cid'] ?? 0);
        if ($cid <= 0) {
            json_output(null, 400, '参数错误');
        }
        if (!dm_delete_mine($uid, $cid)) {
            json_output(null, 404, '弹幕不存在或无权删除');
        }
        json_output(['id' => $cid], 200, '弹幕已删除');
    }
    if ($ac === 'danmakeprefs') {
        api_require_member();
        $result = dm_preferences($uid, ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? $params : null);
        if (empty($result['ok'])) {
            json_output(null, intval($result['code'] ?? 400), $result['msg'] ?? '读取失败');
        }
        json_output($result);
    }
    if ($ac === 'playerads') {
        json_output(ads_for_playback($params, $uid, $terminal));
    }
    if ($ac === 'playeradevent') {
        $result = ads_record_event($params, $uid, $terminal);
        if (empty($result['ok'])) {
            json_output(null, intval($result['code'] ?? 400), $result['msg'] ?? '上报失败');
        }
        json_output($result);
    }
}

// API路由处理
switch($ac) {
    // 授权握手
    case 'auth':
        $token = api_token_issue();
        if (!$token) {
            json_output(null, 503, '授权服务不可用，请检查 data 目录写入权限');
        }
        $__appPublic = api_app_public();
        $__regChannels = array('sms' => false, 'email' => false);
        if (is_file(sea_ROOT . '/include/messaging/config.php')) {
            require_once(sea_ROOT . '/include/messaging/config.php');
            $__regChannels = msg_regverify_channels();
        }
        json_output([
            'token' => $token,
            'expires_in' => API_TOKEN_TTL,
            'server_time' => time(),
            'captcha' => intval($GLOBALS['cfg_feedback_ck']) === 1,
            'captcha_url' => 'include/vdimgck.php',
            'reg_sms' => !empty($__regChannels['sms']),
            'reg_mail' => !empty($__regChannels['email']),
            'reg_verify' => !empty($__regChannels['sms']) || !empty($__regChannels['email']),
            'app' => $__appPublic,
            'splash' => $__appPublic['splash']
        ]);
        break;

    // APP 公开配置（供网站前台安装提示使用，无需令牌）
    case 'appconfig':
        json_output(api_app_public());
        break;
    
    // 会员登录
    case 'login':
        if (session_status() !== PHP_SESSION_ACTIVE && function_exists('sea_front_session_start')) {
            sea_front_session_start();
        }
        $params = api_params();
        $userid = isset($params['userid']) ? trim((string)$params['userid']) : '';
        if ($userid === '' && isset($params['username'])) {
            $userid = trim((string)$params['username']);
        }
        $pwd = isset($params['pwd']) ? (string)$params['pwd'] : '';
        if ($pwd === '' && isset($params['password'])) {
            $pwd = (string)$params['password'];
        }
        if ($userid === '' || $pwd === '') {
            json_output(null, 400, '请输入用户名和密码');
        }
        if (!api_check_captcha($params['validate'] ?? '')) {
            json_output(null, 400, '验证码不正确');
        }
        $failKey = sea_login_fail_key($userid);
        if (sea_login_fail_locked($failKey, 5, 900)) {
            json_output(null, 429, '尝试次数过多，请15分钟后再试');
        }
        $safeUser = addslashes(cn_substr(RemoveXSS(stripslashes($userid)), 60));
        $row = $dsql->GetOne("select * from sea_member where state=1 and username='$safeUser'");
        $stored = is_array($row) ? (string)$row['password'] : '';
        $needsRehash = false;
        $pwdOk = is_array($row) && sea_password_check($pwd, $stored, $needsRehash);
        if (!is_array($row) || !$pwdOk) {
            sea_login_fail_add($failKey, 900);
            json_output(null, 400, '密码错误或账户已被禁用');
        }
        $uid = intval($row['id']);
        if ($needsRehash) {
            $newHash = addslashes(password_hash($pwd, PASSWORD_DEFAULT));
            $dsql->ExecuteNoneQuery("update sea_member set password='$newHash' where id=$uid");
        }
        sea_login_fail_clear($failKey);
        unset($_SESSION['member_login_fail']);
        session_regenerate_id(true);
        $gid = intval($row['gid']);
        if (intval($row['vipendtime']) > 0 && intval($row['vipendtime']) < time() && $gid !== 2) {
            $gid = 2;
            $dsql->ExecuteNoneQuery("update sea_member set gid=2 where id=$uid");
        }
        $_SESSION['sea_user_id'] = $uid;
        $_SESSION['sea_user_name'] = $row['username'];
        $_SESSION['sea_user_group'] = $gid > 0 ? $gid : 2;
        $_SESSION['hashstr'] = md5($GLOBALS['cfg_dbpwd'] . $GLOBALS['cfg_dbname'] . $GLOBALS['cfg_dbuser'] . 'front');
        sea_member_auth_revoke(false);
        sea_member_auth_issue($uid);
        sea_member_session_persist_cookie();
        ci_merge_guest_comment_votes($uid);
        $dsql->ExecuteNoneQuery("update sea_member set logincount=logincount+1 where id=$uid");
        json_output([
            'login' => true,
            'member' => api_member_brief($uid)
        ], 200, '登录成功');
        break;
    
    // 注册时检测用户名是否可用
    case 'checkuser':
        if (intval($GLOBALS['cfg_user']) !== 1) {
            json_output(['available' => false, 'message' => '系统已关闭会员功能'], 200, '系统已关闭会员功能');
        }
        $params = api_params();
        $username = trim((string)($params['username'] ?? ''));
        if ($username === '') {
            json_output(['available' => false, 'message' => '请输入用户名'], 200, '请输入用户名');
        }
        if (mb_strlen($username) < 3 || mb_strlen($username) > 20) {
            json_output(['available' => false, 'message' => '用户名长度需为3-20个字符'], 200, '用户名长度需为3-20个字符');
        }
        if (!preg_match('/^[a-zA-Z0-9_\x{4e00}-\x{9fa5}]+$/u', $username)) {
            json_output(['available' => false, 'message' => '用户名仅支持中英文、数字和下划线'], 200, '用户名仅支持中英文、数字和下划线');
        }
        if (intval($GLOBALS['cfg_feedback_ck']) === 1) {
            $validate = isset($params['validate']) ? (string)$params['validate'] : '';
            if ($validate === '' || !api_check_captcha($validate)) {
                json_output(['available' => true, 'message' => '用户名可用', 'checked' => false], 200, '用户名可用');
            }
        }
        $safeUser = addslashes(RemoveXSS(stripslashes(cn_substr($username, 200))));
        $exists = $dsql->GetOne("select id from sea_member where username='$safeUser'");
        if (is_array($exists)) {
            json_output(['available' => false, 'message' => '该用户名已被占用'], 200, '该用户名已被占用');
        }
        json_output(['available' => true, 'message' => '用户名可用'], 200, '用户名可用');
        break;
    
    // 会员注册
    case 'register':
        if (session_status() !== PHP_SESSION_ACTIVE && function_exists('sea_front_session_start')) {
            sea_front_session_start();
        }
        if (intval($GLOBALS['cfg_user']) !== 1) {
            json_output(null, 403, '系统已关闭会员功能');
        }
        $params = api_params();
        $username = trim((string)($params['username'] ?? ''));
        $pwd = (string)($params['password'] ?? '');
        $pwd2 = (string)($params['repassword'] ?? ($params['password2'] ?? ''));
        $email = trim((string)($params['email'] ?? ''));
        $phone = trim((string)($params['phone'] ?? ''));
        if ($username === '' || $pwd === '') {
            json_output(null, 400, '请填写用户名和密码');
        }
        if ($pwd !== $pwd2) {
            json_output(null, 400, '两次输入密码不一致');
        }
        if (mb_strlen($pwd, 'UTF-8') < 6) {
            json_output(null, 400, '密码长度不能少于6位');
        }
        if (mb_strlen($username) < 3 || mb_strlen($username) > 20) {
            json_output(null, 400, '用户名长度需为3-20个字符');
        }
        if (!preg_match('/^[a-zA-Z0-9_\x{4e00}-\x{9fa5}]+$/u', $username)) {
            json_output(null, 400, '用户名仅支持中英文、数字和下划线');
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json_output(null, 400, '请正确填写邮箱');
        }
        if ($phone !== '' && !preg_match('/^1[3-9]\d{9}$/', $phone)) {
            json_output(null, 400, '请填写正确的手机号');
        }
        // 三级分销：校验邀请码，开启时有效码在注册后自动绑定
        $distRef = '';
        if (isset($params['ref']) && is_string($params['ref'])) {
            $distRef = preg_replace('/[^A-Za-z0-9]/', '', $params['ref']);
        }
        require_once(sea_ROOT . '/include/dist/config.php');
        if ($distRef !== '') {
            if (!dist_enabled()) {
                $distRef = '';
            } elseif (!preg_match('/^[A-Za-z0-9]{4,16}$/', $distRef)) {
                json_output(null, 400, '邀请码格式不正确');
            } else {
                $distInv = $dsql->GetOne("SELECT u.uid,u.status,m.state AS mstate FROM sea_dist_user u LEFT JOIN sea_member m ON m.id=u.uid WHERE u.invite_code='" . addslashes($distRef) . "' limit 1");
                if (!is_array($distInv) || intval($distInv['status']) !== 1 || intval($distInv['mstate']) !== 1) {
                    json_output(null, 400, '邀请码不存在，请核对或留空');
                }
            }
        }
        if (!api_check_captcha($params['validate'] ?? '')) {
            json_output(null, 400, '验证码不正确');
        }
        require_once(sea_ROOT . '/include/messaging/config.php');
        $regChannels = msg_regverify_channels();
        $smsVerify = !empty($regChannels['sms']);
        $mailVerify = !empty($regChannels['email']);
        if ($smsVerify || $mailVerify) {
            require_once(sea_ROOT . '/include/messaging/service.php');
            $smsCode = trim((string)($params['sms_code'] ?? ''));
            $mailCode = trim((string)($params['email_code'] ?? ''));
            $verified = false;
            if ($smsCode !== '') {
                if (!$smsVerify) {
                    json_output(null, 400, '短信注册验证未启用');
                }
                if ($phone === '') {
                    json_output(null, 400, '请先填写手机号');
                }
                $vr = code_verify('register', 'sms', $phone, $smsCode);
                if (!empty($vr['ok'])) {
                    $verified = true;
                } else {
                    json_output(null, 400, '短信验证码不正确或已过期');
                }
            } elseif ($mailCode !== '') {
                if (!$mailVerify) {
                    json_output(null, 400, '邮件注册验证未启用');
                }
                $vr = code_verify('register', 'email', $email, $mailCode);
                if (!empty($vr['ok'])) {
                    $verified = true;
                } else {
                    json_output(null, 400, '邮件验证码不正确或已过期');
                }
            }
            if (!$verified) {
                $tip = ($smsVerify && $mailVerify) ? '请先获取并填写短信或邮件验证码' : ($smsVerify ? '请先获取并填写短信验证码' : '请先获取并填写邮件验证码');
                json_output(null, 400, $tip);
            }
        }
        $safeUser = addslashes(RemoveXSS(stripslashes(cn_substr($username, 200))));
        $safeEmail = addslashes(RemoveXSS($email));
        $safePhone = $phone === '' ? '' : addslashes($phone);
        $exists = $dsql->GetOne("select id from sea_member where username='$safeUser'");
        if (is_array($exists)) {
            json_output(null, 400, '用户已存在');
        }
        $exists = $dsql->GetOne("select id from sea_member where email='$safeEmail'");
        if (is_array($exists)) {
            json_output(null, 400, '邮箱已存在');
        }
        if ($safePhone !== '') {
            $exists = $dsql->GetOne("select id from sea_member where phone='$safePhone'");
            if (is_array($exists)) {
                json_output(null, 400, '该手机号已注册');
            }
        }
        $hash = password_hash($pwd, PASSWORD_DEFAULT);
        $now = time();
        $ip = api_client_ip();
        $phoneSql = $safePhone === '' ? 'NULL' : "'$safePhone'";
        $regpoints = intval($GLOBALS['cfg_regpoints']);
        $dsql->ExecuteNoneQuery("INSERT INTO `sea_member`(id,username,password,email,phone,regtime,regip,state,gid,points,logincount,stime,vipendtime,msgstate,pic)
            VALUES ('','$safeUser','$hash','$safeEmail',$phoneSql,'$now','$ip','1','2','$regpoints','1','1533686888','0','y','uploads/user/a.png')");
        $newRow = $dsql->GetOne("select id from sea_member where username='$safeUser'");
        if (!is_array($newRow)) {
            json_output(null, 500, '注册失败，请稍后重试');
        }
        $uid = intval($newRow['id']);
        if (function_exists('meili_sync_member')) meili_sync_member($uid, 'upsert');
        session_regenerate_id(true);
        $_SESSION['sea_user_id'] = $uid;
        $_SESSION['sea_user_name'] = $username;
        $_SESSION['sea_user_group'] = 2;
        $_SESSION['hashstr'] = md5($GLOBALS['cfg_dbpwd'] . $GLOBALS['cfg_dbname'] . $GLOBALS['cfg_dbuser'] . 'front');
        sea_member_auth_revoke(false);
        sea_member_auth_issue($uid);
        sea_member_session_persist_cookie();
        ci_merge_guest_comment_votes($uid);
        $dsql->ExecuteNoneQuery("update sea_member set logincount=logincount+1 where id=$uid");
        if ($distRef !== '') {
            require_once(sea_ROOT . '/include/dist/bootstrap.php');
            dist_bind($uid, $distRef, 1, 'app');
        }
        json_output([
            'login' => true,
            'member' => api_member_brief($uid)
        ], 200, '注册成功');
        break;
    
    // 退出登录
    case 'logout':
        sea_member_auth_revoke();
        sea_member_auth_clear_logout_pending();
        sea_member_session_destroy();
        json_output(['login' => false], 200, '已退出登录');
        break;
    
    // 当前会员信息
    case 'myinfo':
        $uid = api_current_uid();
        if ($uid <= 0) {
            json_output(['login' => false], 2001, '未登录');
        }
        $member = api_member_brief($uid);
        if (!$member) {
            unset($_SESSION['sea_user_id'], $_SESSION['sea_user_name'], $_SESSION['sea_user_group'], $_SESSION['hashstr']);
            json_output(['login' => false], 2001, '未登录');
        }
        $msg = $dsql->GetOne("select msgstate, msgbody from sea_member where id=$uid");
        $msgbody = is_array($msg) ? trim((string)($msg['msgbody'] ?? '')) : '';
        $member['message'] = (is_array($msg) && (string)($msg['msgstate'] ?? 'y') !== 'y' && $msgbody !== '') ? $msgbody : '';
        $member['notices'] = api_member_notices();
        $member['login'] = true;
        json_output($member);
        break;
    
    // 收藏
    case 'favorite':
        $uid = api_require_member();
        $params = api_params();
        $op = isset($params['action']) ? trim((string)$params['action']) : 'list';
        $vid = isset($params['vid']) ? intval($params['vid']) : 0;
        if ($op === 'add' || $op === 'del') {
            if ($vid <= 0) {
                json_output(null, 400, '参数错误');
            }
            $video = $dsql->GetOne("select v_id from sea_data where v_id=$vid and v_recycled=0");
            if (!is_array($video)) {
                json_output(null, 404, '视频不存在');
            }
            $exists = $dsql->GetOne("select id from sea_favorite where uid=$uid and vid=$vid");
            if ($op === 'add') {
                if (!is_array($exists)) {
                    $dsql->ExecuteNoneQuery("insert into sea_favorite(uid,vid,kptime) values($uid,$vid," . time() . ")");
                }
            } else {
                $dsql->ExecuteNoneQuery("delete from sea_favorite where uid=$uid and vid=$vid");
            }
            $fav = $dsql->GetOne("select count(*) as dd from sea_favorite where uid=$uid");
            json_output([
                'favorited' => $op === 'add',
                'favorite_count' => is_array($fav) ? intval($fav['dd']) : 0
            ], 200, $op === 'add' ? '已收藏' : '已取消收藏');
        }
        if ($op === 'state') {
            $row = $dsql->GetOne("select id from sea_favorite where uid=$uid and vid=$vid");
            json_output(['favorited' => is_array($row)]);
        }
        if ($op === 'dels') {
            $ids = isset($params['ids']) ? (string)$params['ids'] : '';
            $clean = [];
            foreach (explode(',', $ids) as $idv) {
                $idv = intval($idv);
                if ($idv > 0) {
                    $clean[] = $idv;
                }
            }
            if (!$clean) {
                json_output(null, 400, '请选择要删除的收藏');
            }
            $dsql->ExecuteNoneQuery("delete from sea_favorite where uid=$uid and id in (" . implode(',', $clean) . ")");
            $fav = $dsql->GetOne("select count(*) as dd from sea_favorite where uid=$uid");
            json_output([
                'favorite_count' => is_array($fav) ? intval($fav['dd']) : 0
            ], 200, '已删除收藏');
        }
        $favData = get_favorite_list($uid, api_params());
        $favList = [];
        foreach ((isset($favData['list']) ? $favData['list'] : []) as $row) {
            $favList[] = [
                'id' => intval($row['id']),
                'vid' => intval($row['vid']),
                'name' => isset($row['v_name']) ? $row['v_name'] : '',
                'pic' => isset($row['v_pic']) ? $row['v_pic'] : '',
                'kptime' => intval($row['kptime'])
            ];
        }
        json_output([
            'list' => $favList,
            'total' => isset($favData['total']) ? intval($favData['total']) : count($favList),
            'page' => isset($favData['page']) ? intval($favData['page']) : 1,
            'totalpage' => isset($favData['totalpage']) ? intval($favData['totalpage']) : 1
        ]);
        break;
    
    // ==================== 会员中心 ====================

    // 会员中心资料与统计
    case 'myprofile':
        $uid = api_require_member();
        $profile = api_member_profile($uid);
        if (!$profile) {
            json_output(['login' => false], 2001, '请先登录');
        }
        $profile['login'] = true;
        json_output($profile);
        break;

    // 保存资料 / 密码 / 头像
    case 'saveprofile':
        $uid = api_require_member();
        $params = api_params();
        $row = $dsql->GetOne("select * from sea_member where id=$uid");
        if (!is_array($row)) {
            json_output(null, 2001, '请先登录');
        }
        $sets = [];
        if (array_key_exists('email', $params)) {
            $email = trim((string)$params['email']);
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                json_output(null, 400, '请输入正确的邮箱地址');
            }
            $sets[] = "email='" . api_escape(cn_substr(RemoveXSS(stripslashes($email)), 100)) . "'";
        }
        if (array_key_exists('phone', $params)) {
            $phoneInput = trim((string)$params['phone']);
            $phone = api_normalize_phone($phoneInput);
            if ($phoneInput !== '' && $phone === '') {
                json_output(null, 400, '请输入正确的手机号，国外号码请加国际区号');
            }
            if ($phone !== '') {
                $pe = api_escape($phone);
                $dup = $dsql->GetOne("select id from sea_member where phone='$pe' and id<>$uid limit 1");
                if (is_array($dup)) {
                    json_output(null, 400, '该手机号已被其他账号绑定');
                }
                $sets[] = "phone='$pe'";
            } else {
                $sets[] = "phone=NULL";
            }
        }
        $newpwd = trim((string)($params['newpwd'] ?? ''));
        if ($newpwd !== '') {
            $newpwd2 = trim((string)($params['newpwd2'] ?? ''));
            if ($newpwd2 !== '' && $newpwd !== $newpwd2) {
                json_output(null, 400, '两次输入密码不一致');
            }
            $oldpwd = (string)($params['oldpwd'] ?? '');
            $stored = (string)$row['password'];
            $needsRehashOld = false;
            $pwdOk = sea_password_check($oldpwd, $stored, $needsRehashOld);
            if (!$pwdOk) {
                json_output(null, 400, '旧密码错误');
            }
            $sets[] = "password='" . api_escape(password_hash($newpwd, PASSWORD_DEFAULT)) . "'";
        }
        $pic = isset($params['pic']) ? (string)$params['pic'] : '';
        $newpic = (string)$row['pic'];
        if (intval($params['pic_remove'] ?? 0) === 1) {
            $newpic = 'uploads/user/a.png';
        } elseif ($pic !== '' && strpos($pic, 'data:image/') === 0) {
            if (intval($GLOBALS['cfg_upic']) !== 1) {
                json_output(null, 400, '头像上传功能未开启');
            }
            $saved = api_save_avatar($uid, $pic);
            if (!$saved[0]) {
                json_output(null, 400, $saved[1]);
            }
            $newpic = $saved[1];
        }
        if ($newpic !== (string)$row['pic']) {
            $sets[] = "pic='" . api_escape($newpic) . "'";
        }
        if ($sets) {
            $dsql->ExecuteNoneQuery("update sea_member set " . implode(',', $sets) . " where id=$uid");
        }
        $profile = api_member_profile($uid);
        $profile['login'] = true;
        json_output($profile, 200, '资料已更新');
        break;

    // 删除站内消息
    case 'delmessage':
        $uid = api_require_member();
        $dsql->ExecuteNoneQuery("update sea_member set msgstate='y' where id=$uid");
        json_output(['message' => ''], 200, '站内消息已删除');
        break;

    // 我的收藏
    case 'myfavorites':
        $uid = api_require_member();
        list($page, $pagesize, $offset) = api_page_args(api_params(), 20);
        $row = $dsql->GetOne("select count(*) as dd from sea_favorite where uid=$uid");
        $total = is_array($row) ? intval($row['dd']) : 0;
        $list = [];
        $dsql->SetQuery("select f.id,f.vid,f.kptime,d.v_name,d.v_pic,d.v_note,d.v_score,d.v_scorenum from sea_favorite f left join sea_data d on d.v_id=f.vid where f.uid=$uid order by f.kptime desc limit $offset,$pagesize");
        $dsql->Execute('my_fav');
        while ($item = $dsql->GetArray('my_fav')) {
            $scoreNum = sea_score_effective_num($item['v_score'], $item['v_scorenum']);
            $list[] = [
                'id' => intval($item['id']),
                'vid' => intval($item['vid']),
                'name' => (string)$item['v_name'],
                'pic' => (string)$item['v_pic'],
                'note' => (string)$item['v_note'],
                'score' => $scoreNum > 0 ? round($item['v_score'] / $scoreNum, 1) : 0,
                'kptime' => intval($item['kptime'])
            ];
        }
        json_output(api_page_payload($list, $total, $page, $pagesize));
        break;

    // 我的评论
    case 'mycomments':
        $uid = api_require_member();
        list($page, $pagesize, $offset) = api_page_args(api_params(), 20);
        $row = $dsql->GetOne("select count(*) as dd from sea_comment where uid=$uid");
        $total = is_array($row) ? intval($row['dd']) : 0;
        $list = [];
        $dsql->SetQuery("select id,v_id,m_type,msg,dtime,ischeck,report_hidden,reply from sea_comment where uid=$uid order by dtime desc, id desc limit $offset,$pagesize");
        $dsql->Execute('my_cmt');
        while ($item = $dsql->GetArray('my_cmt')) {
            $target = api_content_name($item['v_id'], $item['m_type']);
            $list[] = [
                'id' => intval($item['id']),
                'vid' => intval($item['v_id']),
                'mtype' => intval($item['m_type']),
                'name' => $target['name'],
                'pic' => $target['pic'],
                'msg' => (string)$item['msg'],
                'dtime' => intval($item['dtime']),
                'ischeck' => intval($item['ischeck']),
                'report_hidden' => intval($item['report_hidden']),
                'reply' => intval($item['reply'])
            ];
        }
        json_output(api_page_payload($list, $total, $page, $pagesize));
        break;

    // 删除我的评论
    case 'delmycomment':
        $uid = api_require_member();
        $id = intval(api_params()['id'] ?? 0);
        if ($id <= 0) {
            json_output(null, 400, '参数错误');
        }
        $owned = $dsql->GetOne("SELECT id FROM sea_comment WHERE id=$id AND uid=$uid LIMIT 1");
        if (!is_array($owned)) {
            json_output(null, 404, '评论不存在或无权删除');
        }
        ci_delete_comment($id);
        json_output(['id' => $id], 200, '评论已删除');
        break;

    // 回复我的
    case 'myreplies':
        $uid = api_require_member();
        list($page, $pagesize, $offset) = api_page_args(api_params(), 20);
        $ids = [];
        $dsql->SetQuery("select id from sea_comment where uid=$uid");
        $dsql->Execute('my_reply_ids');
        while ($item = $dsql->GetArray('my_reply_ids')) {
            $ids[] = intval($item['id']);
        }
        if (!$ids) {
            json_output(api_page_payload([], 0, $page, $pagesize));
        }
        $idStr = implode(',', $ids);
        $row = $dsql->GetOne("select count(*) as dd from sea_comment where reply in ($idStr)");
        $total = is_array($row) ? intval($row['dd']) : 0;
        $list = [];
        $dsql->SetQuery("select id,v_id,m_type,username,msg,dtime,ischeck,reply from sea_comment where reply in ($idStr) order by dtime desc, id desc limit $offset,$pagesize");
        $dsql->Execute('my_replies');
        while ($item = $dsql->GetArray('my_replies')) {
            $target = api_content_name($item['v_id'], $item['m_type']);
            $origin = $dsql->GetOne("select msg from sea_comment where id=" . intval($item['reply']));
            $list[] = [
                'id' => intval($item['id']),
                'vid' => intval($item['v_id']),
                'mtype' => intval($item['m_type']),
                'name' => $target['name'],
                'pic' => $target['pic'],
                'username' => (string)$item['username'] !== '' ? (string)$item['username'] : '匿名用户',
                'msg' => (string)$item['msg'],
                'origin' => is_array($origin) ? (string)$origin['msg'] : '',
                'dtime' => intval($item['dtime']),
                'ischeck' => intval($item['ischeck'])
            ];
        }
        json_output(api_page_payload($list, $total, $page, $pagesize));
        break;

    // 回复评论
    case 'replycomment':
        $uid = api_current_uid();
        $gate = ci_comment_can_publish($uid);
        if (empty($gate['ok'])) {
            json_output(['reason' => $gate['reason']], intval($gate['code']), $gate['msg']);
        }
        $params = api_params();
        $rid = intval($params['rid'] ?? 0);
        $msg = trim(strip_tags((string)($params['msg'] ?? '')));
        if ($rid <= 0 || $msg === '') {
            json_output(null, 400, '请输入回复内容');
        }
        if (mb_strlen($msg, 'UTF-8') < 2) {
            json_output(null, 400, '回复内容太短');
        }
        if (mb_strlen($msg, 'UTF-8') > 500) {
            $msg = mb_substr($msg, 0, 500, 'UTF-8');
        }
        $origin = $dsql->GetOne("select id,v_id,m_type from sea_comment where id=$rid");
        if (!is_array($origin)) {
            json_output(null, 404, '评论不存在');
        }
        $muteCheck = ci_assert_can_publish($uid);
        if (empty($muteCheck['ok'])) {
            json_output(['reason' => 'muted', 'until' => intval($muteCheck['until'] ?? 0)], 403, $muteCheck['msg']);
        }
        if (ci_banned_hit($msg) !== false) {
            json_output(null, 400, '评论包含禁止发布的内容');
        }
        if (is_file(sea_INC . '/ai.php')) {
            require_once sea_INC . '/ai.php';
            if (!ai_input_censor_guard($msg, intval($origin['m_type']) === 1 ? 'newscomment' : 'comment', '', '')) {
                json_output(['reason' => 'ai_rejected'], 400, '检测到不合规内容');
            }
        }
        $msg = ci_filter_words($msg);
        // 评论间隔限频（服务端原子计数，与网页端共用 comment:ip 桶）
        $commentTimes = intval($GLOBALS['cfg_comment_times'] ?? 0);
        if ($commentTimes > 0 && !sea_server_limit_hit('comment:ip:' . api_client_ip(), 1, $commentTimes)) {
            json_output(['reason' => 'rate_limited'], 429, '评论太快，请休息一下再来评论！');
        }
        $member = $uid > 0 ? api_member_brief($uid) : null;
        if ($uid > 0 && !$member) {
            json_output(null, 2001, '请先登录');
        }
        $uname = api_escape($member ? (string)$member['username'] : '');
        $msgDb = api_escape($msg);
        $ip = api_escape(api_client_ip());
        $now = time();
        $needCheck = false;
        $ischeck = 1;
        $publishHidden = ci_config('comment_publish_hidden', 0) ? 1 : 0;
        $hiddenReason = api_escape($publishHidden ? '评论发布后默认隐藏' : '');
        $vid = intval($origin['v_id']);
        $mtype = intval($origin['m_type']);
        $sql = "INSERT INTO sea_comment(uid,v_id,username,ip,ischeck,report_hidden,hidden_reason,reply,dtime,msg,m_type)
                VALUES('" . intval($uid) . "','$vid','$uname','$ip','$ischeck','$publishHidden','$hiddenReason','$rid','$now','$msgDb','$mtype')";
        if (!$dsql->ExecuteNoneQuery($sql)) {
            json_output(null, 500, '回复失败，请稍后再试');
        }
        $newReplyId = intval($dsql->GetLastID());
        if ($newReplyId > 0) {
            meili_sync_comment($newReplyId, 'upsert');
        }
        ci_delete_comment_cache($mtype, $vid);
        json_output([
            'id' => $newReplyId,
            'needcheck' => $needCheck
        ], 200, $needCheck ? '回复已提交，审核通过后展示' : '回复成功');
        break;

    // 我的留言
    case 'myguestbook':
        $uid = api_require_member();
        $member = api_member_brief($uid);
        $uname = api_escape($member['username']);
        list($page, $pagesize, $offset) = api_page_args(api_params(), 20);
        $row = $dsql->GetOne("select count(*) as dd from sea_guestbook where uname='$uname'");
        $total = is_array($row) ? intval($row['dd']) : 0;
        $list = [];
        $dsql->SetQuery("select id,title,msg,dtime,ischeck from sea_guestbook where uname='$uname' order by dtime desc, id desc limit $offset,$pagesize");
        $dsql->Execute('my_gb');
        while ($item = $dsql->GetArray('my_gb')) {
            $list[] = [
                'id' => intval($item['id']),
                'title' => (string)$item['title'],
                'msg' => (string)$item['msg'],
                'dtime' => intval($item['dtime']),
                'ischeck' => intval($item['ischeck'])
            ];
        }
        json_output(api_page_payload($list, $total, $page, $pagesize));
        break;

    // 删除我的留言
    case 'delmyguestbook':
        $uid = api_require_member();
        $member = api_member_brief($uid);
        $uname = api_escape($member['username']);
        $id = intval(api_params()['id'] ?? 0);
        if ($id <= 0) {
            json_output(null, 400, '参数错误');
        }
        $dsql->ExecuteNoneQuery("delete from sea_guestbook where id=$id and uname='$uname'");
        json_output(['id' => $id], 200, '留言已删除');
        break;

    // 我的报错
    case 'myerrors':
        $uid = api_require_member();
        $member = api_member_brief($uid);
        $uname = api_escape($member['username']);
        list($page, $pagesize, $offset) = api_page_args(api_params(), 20);
        $row = $dsql->GetOne("select count(*) as dd from sea_erradd where author='$uname'");
        $total = is_array($row) ? intval($row['dd']) : 0;
        $list = [];
        $dsql->SetQuery("select e.id,e.vid,e.errtxt,e.sendtime,e.ischeck,d.v_name from sea_erradd e left join sea_data d on d.v_id=e.vid where e.author='$uname' order by e.sendtime desc, e.id desc limit $offset,$pagesize");
        $dsql->Execute('my_err');
        while ($item = $dsql->GetArray('my_err')) {
            $list[] = [
                'id' => intval($item['id']),
                'vid' => intval($item['vid']),
                'name' => (string)$item['v_name'],
                'errtxt' => (string)$item['errtxt'],
                'sendtime' => intval($item['sendtime']),
                'ischeck' => intval($item['ischeck'])
            ];
        }
        json_output(api_page_payload($list, $total, $page, $pagesize));
        break;

    // 删除我的报错
    case 'delmyerror':
        $uid = api_require_member();
        $member = api_member_brief($uid);
        $uname = api_escape($member['username']);
        $id = intval(api_params()['id'] ?? 0);
        if ($id <= 0) {
            json_output(null, 400, '参数错误');
        }
        $dsql->ExecuteNoneQuery("delete from sea_erradd where id=$id and author='$uname'");
        json_output(['id' => $id], 200, '报错已删除');
        break;

    // 视频购买记录
    case 'mybuys':
        $uid = api_require_member();
        list($page, $pagesize, $offset) = api_page_args(api_params(), 20);
        $row = $dsql->GetOne("select count(distinct vid) as dd from sea_buy where uid=$uid");
        $total = is_array($row) ? intval($row['dd']) : 0;
        $list = [];
        $dsql->SetQuery("select vid,max(kptime) as kptime,sum(vpaypoints) as paypoints from sea_buy where uid=$uid group by vid order by kptime desc limit $offset,$pagesize");
        $dsql->Execute('my_buy');
        while ($item = $dsql->GetArray('my_buy')) {
            $video = $dsql->GetOne("select v_name,v_pic,v_note from sea_data where v_id=" . intval($item['vid']));
            if (!is_array($video)) {
                continue;
            }
            $list[] = [
                'vid' => intval($item['vid']),
                'name' => (string)$video['v_name'],
                'pic' => (string)$video['v_pic'],
                'note' => (string)$video['v_note'],
                'paypoints' => intval($item['paypoints']),
                'kptime' => intval($item['kptime'])
            ];
        }
        json_output(api_page_payload($list, $total, $page, $pagesize));
        break;

    // 校验播放密码；真实密码永不由详情接口返回
    case 'unlockplaypassword':
        if (session_status() !== PHP_SESSION_ACTIVE && function_exists('sea_front_session_start')) {
            sea_front_session_start();
        }
        $params = api_params();
        $vid = intval($params['vid'] ?? 0);
        $password = (string)($params['password'] ?? '');
        $video = $dsql->GetOne("select v_id,v_psd from sea_data where v_id=$vid and v_recycled=0");
        if (!is_array($video)) {
            json_output(null, 404, '影片不存在');
        }
        $storedPassword = (string)($video['v_psd'] ?? '');
        if ($storedPassword === '' || hash_equals($storedPassword, $password)) {
            if (!isset($_SESSION['sea_play_passwords']) || !is_array($_SESSION['sea_play_passwords'])) {
                $_SESSION['sea_play_passwords'] = [];
            }
            $_SESSION['sea_play_passwords'][$vid] = time();
            json_output(['vid' => $vid, 'unlocked' => true], 200, '密码正确');
        }
        json_output(['vid' => $vid, 'unlocked' => false], 400, '密码不正确，请重新输入');
        break;

    // 按影片与集序号购买；vfrom 与 Web 一致，跨播放线路生效
    case 'buyvideo':
        $uid = api_require_member();
        $params = api_params();
        $vid = intval($params['vid'] ?? 0);
        $episode = intval($params['episode'] ?? ($params['ep'] ?? -1));
        $sourceIndex = max(0, intval($params['source'] ?? ($params['s'] ?? 0)));
        if ($vid <= 0 || $episode < 0) {
            json_output(null, 400, '请选择要购买的剧集');
        }
        $video = $dsql->GetOne("select d.*,p.body as playdata from sea_data d left join sea_playdata p on p.v_id=d.v_id where d.v_id=$vid and d.v_recycled=0");
        if (!is_array($video)) {
            json_output(null, 404, '影片不存在');
        }
        $groups = api_play_source_groups((string)($video['playdata'] ?? ''));
        if (!isset($groups[$sourceIndex])) {
            json_output(null, 404, '播放线路不存在');
        }
        $selectedGroup = $groups[$sourceIndex];
        $episodeExists = false;
        foreach ($selectedGroup['episodes'] as $item) {
            if (intval($item['index']) === $episode) {
                $episodeExists = true;
                break;
            }
        }
        if (!$episodeExists) {
            json_output(null, 404, '当前线路剧集不存在或没有可播放地址');
        }
        $episodeCount = intval($selectedGroup['count'] ?? 0);
        foreach ($selectedGroup['episodes'] as $item) {
            $episodeCount = max($episodeCount, intval($item['index']) + 1);
        }
        $price = max(0, intval($video['v_money']));
        $chargedIndexes = $price > 0 ? api_charge_episode_indexes($video['v_vip'], $episodeCount) : [];
        if ($price <= 0 || !in_array($episode, $chargedIndexes, true)) {
            $freeAccess = api_video_access($video);
            json_output(['purchased' => false, 'accessible' => true, 'points' => $freeAccess['points'], 'points_name' => api_points_name(), 'access' => $freeAccess], 200, '本集无需购买');
        }
        if (getUserAuth(intval($video['tid']), 'pay')) {
            $vipAccess = api_video_access($video);
            json_output(['purchased' => false, 'accessible' => true, 'pay_all' => true, 'points' => $vipAccess['points'], 'points_name' => api_points_name(), 'access' => $vipAccess], 200, '当前会员组可免费观看收费视频');
        }
        $purchaseError = '';
        $purchaseMessage = '购买成功';
        $purchasedNow = false;
        $existing = sea_db_get_one(
            'SELECT id,vpaypoints FROM sea_buy WHERE uid=? AND vid=? AND vfrom=? LIMIT 1',
            'iii', [$uid, $vid, $episode]
        );
        if (is_array($existing)) {
            $purchaseMessage = '本集已购买，无需重复支付';
        } else {
            $memberRow = sea_db_get_one('SELECT username,points FROM sea_member WHERE id=? LIMIT 1', 'i', [$uid]);
            $balance = is_array($memberRow) ? intval($memberRow['points']) : 0;
            if (!is_array($memberRow)) {
                $purchaseError = '会员不存在，请重新登录';
            } elseif ($balance < $price) {
                $purchaseError = '余额不足，还差 ' . ($price - $balance) . ' ' . api_points_name();
            } else {
                require_once(sea_ROOT . '/include/dist/bootstrap.php');
                $distOrderNo = function_exists('dist_new_no') ? dist_new_no('V') : ('V' . date('YmdHis') . $uid . random_int(1000, 9999));
                try {
                    sea_db_tx_begin();
                    // Unique (uid,vid,vfrom) is the final idempotency guard. Insert
                    // first so a duplicate cannot be followed by a points deduction.
                    sea_db_execute(
                        'INSERT INTO sea_buy(uid,vid,vfrom,vpaypoints,kptime) VALUES(?,?,?,?,?)',
                        'iiiii', [$uid, $vid, $episode, $price, time()]
                    );
                    $debit = sea_db_execute(
                        'UPDATE sea_member SET points=points-? WHERE id=? AND points>=?',
                        'iii', [$price, $uid, $price]
                    );
                    if ($debit['affected_rows'] !== 1) {
                        throw new RuntimeException('insufficient_points');
                    }
                    sea_db_tx_commit();
                    $purchasedNow = true;
                } catch (Throwable $e) {
                    sea_db_tx_rollback();
                    if (sea_db_is_duplicate($e)) {
                        $purchaseMessage = '本集已购买，无需重复支付';
                    } elseif ($e->getMessage() === 'insufficient_points') {
                        $purchaseError = '余额不足或账户状态已变化，请刷新后重试';
                    } else {
                        error_log('[BUY VIDEO] uid=' . $uid . ' vid=' . $vid . ' err=' . intval($e->getCode()));
                        $purchaseError = '购买未完成，未扣除积分，请稍后重试';
                    }
                }
                if ($purchasedNow) {
                    if (function_exists('dist_commission_on_consume')) {
                        // Distribution is post-commit and idempotent by order number;
                        // a temporary failure must not roll back the purchased right.
                        try {
                            dist_commission_on_consume($uid, $price, 1, $vid, $distOrderNo);
                            dist_try_activate($uid);
                        } catch (Throwable $e) {
                            error_log('[BUY VIDEO DIST] uid=' . $uid . ' vid=' . $vid . ' err=' . intval($e->getCode()));
                        }
                    }
                }
            }
        }
        if ($purchaseError !== '') {
            $freshBalanceRow = $dsql->GetOne("select points from sea_member where id=$uid");
            json_output([
                'access' => api_video_access($video),
                'points' => is_array($freshBalanceRow) ? intval($freshBalanceRow['points']) : 0,
                'points_name' => api_points_name()
            ], 400, $purchaseError);
        }
        $access = api_video_access($video);
        json_output([
            'purchased' => true,
            'purchased_now' => $purchasedNow,
            'accessible' => true,
            'price' => $price,
            'points' => $access['points'],
            'points_name' => api_points_name(),
            'access' => $access
        ], 200, $purchaseMessage);
        break;

    // 查询本人在线充值订单状态
    case 'paystatus':
        $uid = api_require_member();
        require_once(sea_ROOT . '/include/netpay/order.php');
        $params = api_params();
        $orderno = trim((string)($params['orderno'] ?? ''));
        if ($orderno === '' || !preg_match('/^[0-9A-Za-z]{6,64}$/', $orderno)) {
            json_output(null, 400, '订单号不正确');
        }
        $order = netpay_get_order($orderno);
        if (empty($order) || intval($order['uid']) !== $uid) {
            json_output(null, 404, '订单不存在');
        }
        $balanceRow = $dsql->GetOne("select points from sea_member where id=$uid");
        json_output([
            'orderno' => (string)$order['orderno'],
            'status' => intval($order['status']),
            'status_name' => netpay_status_name(intval($order['status'])),
            'points' => intval($order['points']),
            'points_balance' => is_array($balanceRow) ? intval($balanceRow['points']) : 0,
            'points_name' => api_points_name(),
            'amount' => floatval($order['amount']),
            'currency' => (string)$order['currency'],
            'paid' => intval($order['status']) === 1
        ]);
        break;

    // 可购买会员组
    case 'vipgroups':
        $uid = api_require_member();
        $member = $dsql->GetOne("select gid,points from sea_member where id=$uid");
        if (!is_array($member)) {
            json_output(null, 2001, '请先登录');
        }
        $current = $dsql->GetOne("select g_upgrade from sea_member_group where gid=" . intval($member['gid']));
        $upgrade = is_array($current) ? intval($current['g_upgrade']) : 0;
        $list = [];
        $dsql->SetQuery("select gid,gname,g_upgrade from sea_member_group where gid>2 and g_upgrade>=$upgrade order by g_upgrade asc");
        $dsql->Execute('vip_groups');
        while ($item = $dsql->GetArray('vip_groups')) {
            $prices = [];
            foreach ([1, 3, 6, 12] as $mon) {
                $prices[(string)$mon] = intval(round(intval($item['g_upgrade']) * $mon * api_vip_discount($mon)));
            }
            $list[] = [
                'gid' => intval($item['gid']),
                'name' => (string)$item['gname'],
                'upgrade' => intval($item['g_upgrade']),
                'prices' => $prices
            ];
        }
        json_output([
            'points' => intval($member['points']),
            'gid' => intval($member['gid']),
            'groups' => $list,
            'points_name' => api_points_name()
        ]);
        break;

    // 购买会员组
    case 'buyvip':
        $uid = api_require_member();
        $params = api_params();
        $gidBuy = intval($params['gid'] ?? 0);
        $mon = intval($params['mon'] ?? 0);
        if ($gidBuy <= 2 || !in_array($mon, [1, 3, 6, 12], true)) {
            json_output(null, 400, '请选择会员组和时长');
        }
        require_once(sea_ROOT . '/include/vip_purchase.php');
        $result = vip_purchase_create($uid, $gidBuy, $mon, 'app');
        if (empty($result['ok'])) {
            $code = intval($result['code'] ?? 400);
            if ($code === 401) {
                $code = 2001;
            }
            json_output(null, $code, $result['msg'] ?? '购买失败');
        }
        $_SESSION['sea_user_group'] = intval($result['data']['gid']);
        $profile = api_member_profile($uid);
        if (!is_array($profile)) {
            $profile = array();
        }
        $profile['login'] = true;
        json_output($profile, 200, '会员开通成功');
        break;

    // 充值卡充值
    case 'rechargecard':
        $uid = api_require_member();
        $params = api_params();
        $key = trim((string)($params['key'] ?? ($params['cckkey'] ?? '')));
        $key = RemoveXSS(stripslashes($key));
        if ($key === '' || !preg_match('/^[0-9A-Za-z_\-]{6,80}$/', $key)) {
            json_output(null, 400, '充值卡号格式不正确');
        }
        $card = sea_db_get_one('SELECT id,climit,status,uid FROM sea_cck WHERE ckey=? LIMIT 1', 's', [$key]);
        if (!is_array($card)) {
            json_output(null, 404, '充值卡不存在，请核对后重试');
        }
        $points = intval($card['climit']);
        if ($points <= 0) {
            json_output(null, 400, '充值卡面值异常，请联系管理员');
        }
        $cardId = intval($card['id']);
        $member = api_member_brief($uid);
        if (!is_array($member)) {
            json_output(null, 401, '会员不存在，请重新登录');
        }
        $orderno = 'C' . $cardId . '_' . substr(hash('sha256', 'card:' . $cardId . ':' . $uid), 0, 20);
        $prior = sea_db_get_one('SELECT points,status FROM sea_paylog WHERE orderno=? AND uid=? AND card_id=? LIMIT 1', 'sii', [$orderno, $uid, $cardId]);
        if (is_array($prior) && intval($prior['status']) === 1) {
            $balanceRow = sea_db_get_one('SELECT points FROM sea_member WHERE id=? LIMIT 1', 'i', [$uid]);
            json_output(['points' => $points, 'balance' => intval($balanceRow['points'] ?? 0), 'idempotent' => true], 200, '该充值已到账，请勿重复兑换');
        }
        if (intval($card['status']) !== 0 && intval($card['uid']) !== $uid) {
            json_output(null, 400, '该充值卡已被使用');
        }
        $findCommittedCardOrder = function () use ($orderno, $uid, $cardId) {
            for ($i = 0; $i < 4; $i++) {
                $prior = sea_db_get_one('SELECT status FROM sea_paylog WHERE orderno=? AND uid=? AND card_id=? LIMIT 1', 'sii', [$orderno, $uid, $cardId]);
                if (is_array($prior) && intval($prior['status']) === 1) return $prior;
                if ($i < 3) usleep(50000);
            }
            return null;
        };
        $now = time();
        try {
            sea_db_tx_begin();
            $claimed = sea_db_execute(
                "UPDATE sea_cck SET status='1',usetime=NOW(),uname=?,uid=?,rtype=1 WHERE id=? AND status='0'",
                'sii', [$member['username'], $uid, $cardId]
            );
            if ($claimed['affected_rows'] !== 1) {
                throw new RuntimeException('card_used');
            }
            $credited = sea_db_execute('UPDATE sea_member SET points=points+? WHERE id=?', 'ii', [$points, $uid]);
            if ($credited['affected_rows'] !== 1) throw new RuntimeException('member_update_failed');
            $log = sea_db_execute(
                "INSERT INTO sea_paylog(orderno,uid,uname,rtype,channel,amount,currency,points,ratio,status,trade_no,card_id,card_key,parent_uid,dist_level,dist_rate,remark,ip,user_agent,ext,addtime,paytime)
                 VALUES(?,?,?,1,'card',0,'POINTS',?,0,1,'',?,'',0,0,0,'充值卡充值',?,'','',?,?)",
                'sisiisii', [$orderno, $uid, $member['username'], $points, $cardId, api_client_ip(), $now, $now]
            );
            $paylogId = intval($log['insert_id']);
            if ($paylogId <= 0) throw new RuntimeException('paylog_insert_failed');
            $linked = sea_db_execute('UPDATE sea_cck SET paylog_id=? WHERE id=? AND uid=?', 'iii', [$paylogId, $cardId, $uid]);
            if ($linked['affected_rows'] !== 1) throw new RuntimeException('card_link_failed');
            sea_db_tx_commit();
        } catch (Throwable $e) {
            sea_db_tx_rollback();
            if ($e->getMessage() === 'card_used' || sea_db_is_duplicate($e)) {
                $prior = $findCommittedCardOrder();
                if (is_array($prior)) {
                    $balanceRow = sea_db_get_one('SELECT points FROM sea_member WHERE id=? LIMIT 1', 'i', [$uid]);
                    json_output(['points' => $points, 'balance' => intval($balanceRow['points'] ?? 0), 'idempotent' => true], 200, '该充值已到账，请勿重复兑换');
                }
                if ($e->getMessage() === 'card_used') {
                    json_output(null, 400, '该充值卡已被使用');
                }
            }
            error_log('[RECHARGE CARD] uid=' . $uid . ' card=' . $cardId . ' err=' . intval($e->getCode()));
            json_output(null, 500, '充值未完成，请稍后核对余额或联系管理员');
        }
        $balanceRow = sea_db_get_one('SELECT points FROM sea_member WHERE id=? LIMIT 1', 'i', [$uid]);
        json_output([
            'points' => $points,
            'balance' => is_array($balanceRow) ? intval($balanceRow['points']) : 0
        ], 200, '充值成功，' . $points . ' 积分已到账');
        break;

    // 在线充值支付方式
    case 'paychannels':
        api_require_member();
        require_once(sea_ROOT . '/include/netpay/order.php');
        $channels = netpay_available_channels();
        $uid = api_current_uid();
        $balance = 0;
        if ($uid > 0) {
            $balanceRow = $dsql->GetOne("select points from sea_member where id=$uid");
            $balance = is_array($balanceRow) ? intval($balanceRow['points']) : 0;
        }
        json_output([
            'channels' => $channels,
            'enabled' => count($channels) > 0,
            'min' => floatval(netpay_cfg('pay_min_money', 1)),
            'max' => floatval(netpay_cfg('pay_max_money', 5000)),
            'points_per_yuan' => intval(netpay_cfg('pay_cny_points', 100)),
            'usdt_points' => intval(netpay_cfg('pay_usdt_points', 700)),
            'points_name' => api_points_name(),
            'points' => $balance,
            'kami_url' => (string)($GLOBALS['cfg_kami'] ?? '')
        ]);
        break;

    // 创建在线充值订单
    case 'paycreate':
        $uid = api_require_member();
        require_once(sea_ROOT . '/include/netpay/order.php');
        $params = api_params();
        $amount = trim((string)($params['amount'] ?? ''));
        $channel = strtolower(trim((string)($params['channel'] ?? '')));
        $sub = strtolower(trim((string)($params['sub'] ?? '')));
        if ($amount === '' || $channel === '') {
            json_output(null, 400, '请填写充值金额并选择支付方式');
        }
        $currency = $channel === 'usdt' ? 'USDT' : 'CNY';
        $member = api_member_brief($uid);
        $created = netpay_create_order($uid, $member['username'], $amount, $currency, $channel, ['sub' => $sub]);
        if (!$created['ok']) {
            json_output(null, 400, $created['error']);
        }
        $order = $created['order'];
        $pay = netpay_start_payment($order);
        if (empty($pay['ok'])) {
            if (empty($pay['keep_order'])) {
                netpay_close_order($order['orderno'], '发起支付失败');
            }
            json_output(null, 400, isset($pay['error']) ? $pay['error'] : '发起支付失败');
        }
        json_output([
            'orderno' => $order['orderno'],
            'amount' => $order['amount'],
            'currency' => $order['currency'],
            'points' => intval($order['points']),
            'type' => $pay['type'],
            'url' => isset($pay['url']) ? $pay['url'] : '',
            'html' => isset($pay['html']) ? $pay['html'] : '',
            'code_url' => isset($pay['code_url']) ? $pay['code_url'] : ''
        ], 200, '订单已创建');
        break;

    // 充值/积分记录
    case 'paylogs':
        $uid = api_require_member();
        require_once(sea_ROOT . '/include/netpay/order.php');
        $params = api_params();
        $currt = intval($params['t'] ?? 0);
        if (!in_array($currt, [0, 1, 2, 3, 7], true)) {
            $currt = 0;
        }
        $where = "uid=$uid";
        if ($currt === 7) {
            $where .= " and rtype in (4,5,6)";
        } elseif ($currt > 0) {
            $where .= " and rtype=$currt";
        }
        list($page, $pagesize, $offset) = api_page_args($params, 20);
        $row = $dsql->GetOne("select count(*) as dd from sea_paylog where $where");
        $total = is_array($row) ? intval($row['dd']) : 0;
        $list = [];
        $dsql->SetQuery("select * from sea_paylog where $where order by id desc limit $offset,$pagesize");
        $dsql->Execute('my_paylogs');
        while ($item = $dsql->GetArray('my_paylogs')) {
            $currency = strtoupper((string)$item['currency']);
            $amount = number_format(floatval($item['amount']), 2, '.', '');
            if ($currency === 'USDT') {
                $amountText = rtrim(rtrim($amount, '0'), '.') . ' USDT';
            } elseif (floatval($amount) > 0 && $currency === 'CNY') {
                $amountText = '￥' . $amount;
            } else {
                $amountText = '-';
            }
            $list[] = [
                'id' => intval($item['id']),
                'orderno' => (string)$item['orderno'],
                'time' => intval($item['addtime']),
                'type' => netpay_rtype_name(intval($item['rtype'])),
                'rtype' => intval($item['rtype']),
                'channel' => netpay_channel_name((string)$item['channel']),
                'amount' => $amountText,
                'points' => intval($item['points']),
                'status' => intval($item['status']),
                'status_name' => netpay_status_name(intval($item['status'])),
                'remark' => (string)$item['remark']
            ];
        }
        $summary = netpay_summary($uid);
        json_output(array_merge(api_page_payload($list, $total, $page, $pagesize), [
            'currt' => $currt,
            'summary' => [
                'card_points' => intval($summary['card_points']),
                'online_cny' => floatval($summary['online_cny']),
                'online_usdt' => floatval($summary['online_usdt']),
                'dist_points' => intval($summary['dist_points']),
                'sign_points' => intval($summary['sign_points']),
                'promo_points' => intval($summary['promo_points']),
                'reg_points' => intval($summary['reg_points'])
            ]
        ]));
        break;

    // 分销概览
    case 'distoverview':
        $uid = api_require_member();
        require_once(sea_ROOT . '/include/dist/bootstrap.php');
        if (!dist_enabled()) {
            json_output(['enabled' => false], 200, '分销功能暂未开启');
        }
        $activate = dist_try_activate($uid);
        $user = dist_user_get($uid);
        $active = !empty($user) && intval($user['status']) === 1;
        $overview = dist_member_overview($uid);
        $relation = dist_relation_get($uid);
        $parentName = '';
        if (!empty($relation) && intval($relation['parent_uid']) > 0) {
            $parent = $dsql->GetOne("select username from sea_member where id=" . intval($relation['parent_uid']));
            $parentName = is_array($parent) ? dist_mask_name($parent['username']) : '';
        }
        $canBind = false;
        if ($parentName === '') {
            $hasPaid = $dsql->GetOne("select id from sea_dist_order where buyer_uid=$uid limit 1");
            $hasChild = $dsql->GetOne("select uid from sea_dist_relation where parent_uid=$uid and status=1 limit 1");
            $regDays = intval(dist_cfg('register_days', 7));
            $memberRow = $dsql->GetOne("select regtime from sea_member where id=$uid");
            $regTime = is_array($memberRow) ? intval($memberRow['regtime']) : 0;
            $withinReg = ($regDays <= 0) || ($regTime > 0 && $regTime > time() - $regDays * 86400);
            $canBind = !is_array($hasPaid) && !is_array($hasChild) && $withinReg;
        }
        $baseUrl = rtrim((string)($GLOBALS['cfg_basehost'] ?? ''), '/');
        if ($baseUrl === '') {
            $baseUrl = ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://') . (string)($_SERVER['HTTP_HOST'] ?? '');
        }
        $code = $active ? (string)$user['invite_code'] : '';
        $link = $code !== '' ? $baseUrl . '/?ref=' . rawurlencode($code) : '';
        $share = $code !== '' ? '我在' . (string)($GLOBALS['cfg_webname'] ?? '本站') . '发现了不错的影视内容，注册即可观看：' . $link : '';
        $acct = $overview['account'];
        json_output([
            'enabled' => true,
            'active' => $active,
            'status' => intval(!empty($user) ? $user['status'] : 0),
            'status_name' => dist_user_status_name(!empty($user) ? $user['status'] : 0),
            'grade_name' => $active ? dist_grade_name($user['grade']) : '',
            'reason' => isset($activate['message']) ? $activate['message'] : '',
            'account' => [
                'total' => floatval($acct['total_amount']),
                'pending' => floatval($acct['pending_amount']),
                'available' => floatval($acct['available_amount']),
                'frozen' => floatval($acct['frozen_amount']),
                'withdrawn' => floatval($acct['withdrawn_amount']),
                'negative' => floatval($acct['negative_amount']),
                'points_converted' => floatval($acct['points_converted'])
            ],
            'team' => [
                'level1' => intval($overview['team'][1]),
                'level2' => intval($overview['team'][2]),
                'level3' => intval($overview['team'][3])
            ],
            'consume' => $overview['consume'],
            'threshold' => $overview['threshold'],
            'progress' => intval($overview['progress']),
            'invite_code' => $code,
            'invite_link' => $link,
            'share_text' => $share,
            'parent' => $parentName,
            'can_bind' => $canBind,
            'register_days' => intval(dist_cfg('register_days', 7)),
            'min_withdraw' => floatval(dist_cfg('min_withdraw', 100)),
            'exchange_rate' => intval(dist_cfg('exchange_rate', 100)),
            'observe_days' => intval(dist_cfg('observe_days', 7))
        ]);
        break;

    // 分销团队
    case 'distteam':
        $uid = api_require_member();
        require_once(sea_ROOT . '/include/dist/bootstrap.php');
        if (!dist_enabled()) {
            json_output(['enabled' => false, 'list' => [], 'total' => 0], 200, '分销功能暂未开启');
        }
        $params = api_params();
        $level = intval($params['level'] ?? 1);
        if (!in_array($level, [1, 2, 3], true)) {
            $level = 1;
        }
        list($page, $pagesize, $offset) = api_page_args($params, 20);
        $data = dist_team_list($uid, $level, $offset, $pagesize);
        $list = [];
        foreach ($data['rows'] as $item) {
            $list[] = [
                'uid' => intval($item['uid']),
                'name' => (string)$item['name'],
                'level' => intval($item['level']),
                'regtime' => (string)$item['regtime'],
                'bindtime' => (string)$item['bindtime'],
                'source' => (string)$item['source'],
                'active' => (string)$item['active'],
                'contribute' => (string)$item['contribute']
            ];
        }
        $payload = api_page_payload($list, $data['total'], $page, $pagesize);
        $payload['level'] = $level;
        json_output($payload);
        break;

    // 分销佣金
    case 'distcommissions':
        $uid = api_require_member();
        require_once(sea_ROOT . '/include/dist/bootstrap.php');
        if (!dist_enabled()) {
            json_output(['enabled' => false, 'list' => [], 'total' => 0], 200, '分销功能暂未开启');
        }
        $params = api_params();
        $status = intval($params['status'] ?? -1);
        if ($status < -1 || $status > 5) {
            $status = -1;
        }
        list($page, $pagesize, $offset) = api_page_args($params, 20);
        $data = dist_commission_list($uid, $status, $offset, $pagesize);
        $list = [];
        foreach ($data['rows'] as $item) {
            $list[] = [
                'time' => (string)$item['time'],
                'order' => (string)$item['order'],
                'buyer' => (string)$item['buyer'],
                'level' => (string)$item['level'],
                'base' => (string)$item['base'],
                'rate' => (string)$item['rate'],
                'amount' => (string)$item['amount'],
                'status' => (string)$item['status'],
                'settle' => (string)$item['settle'],
                'remark' => (string)$item['remark']
            ];
        }
        $payload = api_page_payload($list, $data['total'], $page, $pagesize);
        $payload['status'] = $status;
        json_output($payload);
        break;

    // 绑定推荐人
    case 'distbind':
        $uid = api_require_member();
        require_once(sea_ROOT . '/include/dist/bootstrap.php');
        if (!dist_enabled()) {
            json_output(null, 403, '分销功能暂未开启');
        }
        $ref = trim((string)(api_params()['ref'] ?? ''));
        $res = dist_bind($uid, $ref, 2, 'app');
        if (empty($res['ok'])) {
            json_output(null, 400, $res['message']);
        }
        json_output(['message' => $res['message']], 200, $res['message']);
        break;

    // 分销提现 / 转积分 / 撤销
    case 'distwithdraw':
        $uid = api_require_member();
        require_once(sea_ROOT . '/include/dist/bootstrap.php');
        if (!dist_enabled()) {
            json_output(null, 403, '分销功能暂未开启');
        }
        $params = api_params();
        if (isset($_SERVER['REQUEST_METHOD']) && strtoupper((string)$_SERVER['REQUEST_METHOD']) === 'POST') {
            $op = trim((string)($params['op'] ?? ''));
            if ($op === 'apply') {
                $amount = dist_parse_amount($params['amount'] ?? '');
                if ($amount === false) {
                    json_output(null, 400, '请输入正确的提现金额');
                }
                $channel = trim((string)($params['channel'] ?? 'manual'));
                $account = RemoveXSS((string)($params['account_info'] ?? ''));
                $res = dist_withdraw_apply($uid, $amount, $channel, $account);
                if (empty($res['ok'])) {
                    json_output(null, 400, $res['message']);
                }
                json_output(['message' => $res['message']], 200, $res['message']);
            }
            if ($op === 'convert') {
                $amount = dist_parse_amount($params['amount'] ?? '');
                if ($amount === false) {
                    json_output(null, 400, '请输入正确的兑换金额');
                }
                $res = dist_convert_points($uid, $amount);
                if (empty($res['ok'])) {
                    json_output(null, 400, $res['message']);
                }
                json_output(['message' => $res['message'], 'points' => intval($res['points'])], 200, $res['message']);
            }
            if ($op === 'cancel') {
                $id = intval($params['id'] ?? 0);
                $res = dist_withdraw_cancel($id, $uid);
                if (empty($res['ok'])) {
                    json_output(null, 400, $res['message']);
                }
                json_output(['message' => $res['message']], 200, $res['message']);
            }
            json_output(null, 400, '未知操作');
        }
        list($page, $pagesize, $offset) = api_page_args($params, 20);
        $data = dist_withdraw_list($uid, $offset, $pagesize);
        $list = [];
        foreach ($data['rows'] as $item) {
            $list[] = [
                'id' => intval($item['id']),
                'no' => (string)$item['no'],
                'time' => (string)$item['time'],
                'amount' => (string)$item['amount'],
                'fee' => (string)$item['fee'],
                'real' => (string)$item['real'],
                'channel' => (string)$item['channel'],
                'status' => (string)$item['status'],
                'status_code' => intval(substr((string)$item['statusclass'], 2)),
                'can_cancel' => intval($item['can_cancel'])
            ];
        }
        $payload = api_page_payload($list, $data['total'], $page, $pagesize);
        $acct = dist_account_get($uid);
        $payload['account'] = [
            'available' => empty($acct) ? 0 : floatval($acct['available_amount']),
            'frozen' => empty($acct) ? 0 : floatval($acct['frozen_amount']),
            'pending' => empty($acct) ? 0 : floatval($acct['pending_amount']),
            'withdrawn' => empty($acct) ? 0 : floatval($acct['withdrawn_amount']),
            'negative' => empty($acct) ? 0 : floatval($acct['negative_amount'])
        ];
        $payload['min_withdraw'] = floatval(dist_cfg('min_withdraw', 100));
        $payload['exchange_rate'] = intval(dist_cfg('exchange_rate', 100));
        json_output($payload);
        break;

    // 账号绑定列表
    case 'oauthbindings':
        $uid = api_require_member();
        require_once(sea_ROOT . '/include/sso/config.php');
        if (!sso_master_enabled()) {
            json_output(['enabled' => false, 'providers' => []], 200, '账号绑定功能未开启');
        }
        $coreUrl = rtrim(sso_base_url(), '/');
        $list = [];
        foreach (sso_enabled_providers() as $provider => $meta) {
            $providerEsc = api_escape($provider);
            $bind = $dsql->GetOne("select nickname,addtime from sea_member_oauth where uid=$uid and provider='$providerEsc' order by id asc limit 1");
            $isBound = is_array($bind);
            $list[] = [
                'provider' => $provider,
                'name' => $meta['name'],
                'bound' => $isBound,
                'nickname' => $isBound ? (string)$bind['nickname'] : '',
                'time' => $isBound ? intval($bind['addtime']) : 0,
                'bind_url' => $coreUrl . sso_entry_url($provider) . '&bind=1'
            ];
        }
        json_output(['enabled' => true, 'providers' => $list]);
        break;

    // 解绑账号
    case 'oauthunbind':
        $uid = api_require_member();
        require_once(sea_ROOT . '/include/sso/config.php');
        if (!sso_master_enabled()) {
            json_output(null, 403, '账号绑定功能未开启');
        }
        $provider = strtolower(trim((string)(api_params()['provider'] ?? '')));
        $map = sso_provider_map();
        if (!isset($map[$provider])) {
            json_output(null, 400, '不支持的登录渠道');
        }
        $providerEsc = api_escape($provider);
        $dsql->ExecuteNoneQuery("delete from sea_member_oauth where uid=$uid and provider='$providerEsc'");
        json_output(['provider' => $provider], 200, '已解除绑定');
        break;

    // 网站信息
    case 'siteinfo':
        $__appPublic = api_app_public();
        $data = [
            'site' => get_site_config(),
            'video_types' => get_video_types(),
            'news_types' => get_news_types(),
            'hot_keywords' => get_hot_keywords(10),
            'filter_options' => get_filter_options(),
            'splash' => $__appPublic['splash']
        ];
        json_output($data);
        break;
    
    // 视频相关
    case 'videolist':
        $data = get_video_list($_GET);
        json_output($data);
        break;
    
    case 'videodetail':
        $id = isset($_GET['id']) ? intval($_GET['id']) : 0;
        if (!$id) {
            json_output(null, 400, '参数错误');
        }
        $data = get_video_detail($id);
        if ($data) {
            json_output($data);
        } else {
            json_output(null, 404, '视频不存在');
        }
        break;

    case 'videoaccess':
        $id = isset($_GET['id']) ? intval($_GET['id']) : intval($_GET['vid'] ?? 0);
        if (!$id) {
            json_output(null, 400, '参数错误');
        }
        $video = $dsql->GetOne("select d.v_id,d.tid,d.v_money,d.v_try,d.v_vip,d.v_psd,p.body as playdata from sea_data d left join sea_playdata p on p.v_id=d.v_id where d.v_id=$id and d.v_recycled=0");
        if (!is_array($video)) {
            json_output(null, 404, '视频不存在');
        }
        $access = api_video_access($video);
        $access['v_psd_enabled'] = trim((string)$video['v_psd']) !== '';
        $access['password_qr'] = api_play_password_qr();
        json_output($access);
        break;

    case 'playercontext':
        $contextParams = api_params();
        json_output(api_player_context(
            intval($contextParams['id'] ?? ($contextParams['vid'] ?? 0)),
            intval($contextParams['s'] ?? ($contextParams['source'] ?? 0)),
            intval($contextParams['e'] ?? ($contextParams['episode'] ?? -1))
        ));
        break;

    case 'playparse':
        require_once sea_INC . '/player_parse.php';
        $parseParams = api_params();
        $parseUrl = parse_input_url($parseParams['url'] ?? '');
        $parseFrom = parse_clean_text($parseParams['from'] ?? '', 60);
        if ($parseUrl === '') {
            json_output(null, 400, '缺少播放地址');
        }
        json_output(parse_resolve_all($parseUrl, $parseFrom));
        break;
    
    case 'videotypes':
        $data = get_video_types();
        json_output($data);
        break;
    
    // 文章相关
    case 'newslist':
        $data = get_news_list($_GET);
        json_output($data);
        break;
    
    case 'newsdetail':
        $id = isset($_GET['id']) ? intval($_GET['id']) : 0;
        if (!$id) {
            json_output(null, 400, '参数错误');
        }
        $data = get_news_detail($id);
        if ($data) {
            json_output($data);
        } else {
            json_output(null, 404, '文章不存在');
        }
        break;
    
    case 'newstypes':
        $data = get_news_types();
        json_output($data);
        break;
    
    // 评论相关
    case 'commentlist':
        $data = get_comment_list($_GET);
        json_output($data);
        break;
    
    // 留言相关
    case 'guestbooklist':
        $data = get_guestbook_list($_GET);
        json_output($data);
        break;
    
    // 会员相关
    case 'memberinfo':
        $selfUid = api_current_uid();
        if ($selfUid <= 0) {
            json_output(null, 401, '请先登录');
        }
        $uidParam = isset($_GET['uid']) ? intval($_GET['uid']) : 0;
        if (isset($_GET['uid']) && $uidParam <= 0) {
            json_output(null, 400, '参数错误');
        }
        if ($uidParam > 0 && $uidParam !== $selfUid) {
            json_output(null, 403, '无权查看其他会员信息');
        }
        $data = get_member_info($selfUid);
        if ($data) {
            json_output($data);
        } else {
            json_output(null, 404, '会员不存在');
        }
        break;
    
    case 'favoritelist':
        $selfUid = api_current_uid();
        if ($selfUid <= 0) {
            json_output(null, 401, '请先登录');
        }
        $uidParam = isset($_GET['uid']) ? intval($_GET['uid']) : 0;
        if (isset($_GET['uid']) && $uidParam <= 0) {
            json_output(null, 400, '参数错误');
        }
        if ($uidParam > 0 && $uidParam !== $selfUid) {
            json_output(null, 403, '无权查看其他会员收藏');
        }
        $data = get_favorite_list($selfUid, $_GET);
        json_output($data);
        break;
    
    // 专题相关
    case 'topiclist':
        $data = get_topic_list($_GET);
        json_output($data);
        break;
    
    // AI 搜索
    case 'ai':
        $params = api_params();
        $message = isset($params['message']) ? trim(strip_tags((string) $params['message'])) : '';
        if ($message === '') {
            json_output(null, 400, '请输入想看的内容');
        }
        if (mb_strlen($message, 'UTF-8') > 300) {
            $message = mb_substr($message, 0, 300, 'UTF-8');
        }
        $history = [];
        if (isset($params['history']) && is_string($params['history'])) {
            $decoded = json_decode($params['history'], true);
            if (is_array($decoded)) {
                $history = array_slice($decoded, -6);
            }
        }
        $result = ai_search_answer($message, $history);
        if (!$result['ok']) {
            json_output(null, 400, $result['error']);
        }
        json_output($result);
        break;

    // 提交留言
    case 'guestbook':
        $uid = api_require_member();
        $params = api_params();
        $message = isset($params['message']) ? (string) $params['message'] : '';
        $result = add_guestbook($uid, $message);
        if (!$result['ok']) {
            json_output(null, 400, $result['error']);
        }
        json_output(['msg' => $result['msg']]);
        break;

    // 发表评论
    case 'comment':
        $uid = api_current_uid();
        $params = api_params();
        $vid = isset($params['vid']) ? intval($params['vid']) : 0;
        $message = isset($params['message']) ? (string) $params['message'] : '';
        $result = add_comment($uid, $vid, $message);
        if (!$result['ok']) {
            json_output(['reason' => $result['reason'] ?? 'rejected'], intval($result['code'] ?? 400), $result['error']);
        }
        unset($result['ok']);
        json_output($result);
        break;

    // 举报视频/新闻评论（登录会员，同一评论仅计一次）
    case 'commentreport':
        $uid = api_require_member();
        $params = api_params();
        $cid = intval($params['cid'] ?? $params['id'] ?? 0);
        $reason = trim((string)($params['reason'] ?? ''));
        $detail = trim((string)($params['detail'] ?? ''));
        $result = ci_report_comment($cid, $uid, $reason, $detail, api_client_ip());
        if (empty($result['ok'])) {
            json_output(['reason' => $result['reason'] ?? 'rejected'], intval($result['code'] ?? 400), $result['msg'] ?? '举报失败');
        }
        json_output($result, 200, $result['msg'] ?? '举报成功');
        break;

    // 评论顶/踩：再次点击同项取消，顶踩之间可直接切换
    case 'commentvote':
        $uid = api_current_uid();
        $params = api_params();
        $cid = intval($params['cid'] ?? $params['id'] ?? 0);
        $vote = intval($params['vote'] ?? 0);
        if ($vote !== 1 && $vote !== -1) {
            json_output(null, 400, '投票类型错误');
        }
        $result = ci_react_comment($cid, $uid, $vote);
        if (empty($result['ok'])) {
            json_output(['reason' => $result['reason'] ?? 'rejected'], intval($result['code'] ?? 400), $result['msg'] ?? '投票失败');
        }
        unset($result['ok']);
        $message = $result['msg'] ?? '操作成功';
        unset($result['msg']);
        json_output($result, 200, $message);
        break;

    // 影片评分
    case 'score':
        $params = api_params();
        $vid = isset($params['vid']) ? intval($params['vid']) : 0;
        $rawScore = isset($params['score']) ? $params['score'] : null;
        if (is_int($rawScore)) {
            $score = $rawScore;
        } elseif (is_string($rawScore) && preg_match('/^\d{1,2}$/', trim($rawScore))) {
            $score = intval(trim($rawScore));
        } else {
            $score = 0;
        }
        $result = add_score($vid, $score);
        if (!$result['ok']) {
            json_output(null, 400, $result['error']);
        }
        unset($result['ok']);
        json_output($result);
        break;

    // 播放报错
    case 'errand':
        $params = api_params();
        $vid = isset($params['vid']) ? intval($params['vid']) : 0;
        $message = isset($params['message']) ? (string) $params['message'] : '';
        $result = add_errand($vid, $message);
        if (!$result['ok']) {
            json_output(null, 400, $result['error']);
        }
        json_output(['msg' => $result['msg']]);
        break;

    case 'topicdetail':
        $data = get_topic_detail(isset($_GET['id']) ? $_GET['id'] : 0);
        if ($data) {
            json_output($data);
        } else {
            json_output(null, 404, '专题不存在');
        }
        break;
    
    // 友情链接
    case 'linklist':
        $type = isset($_GET['type']) ? trim((string)$_GET['type']) : '';
        $type = mb_substr($type, 0, 100, 'UTF-8');
        $data = get_link_list($type);
        json_output($data);
        break;
    
    // 搜索热词
    case 'hotkeywords':
        $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 20;
        $data = get_hot_keywords($limit);
        json_output($data);
        break;
    
    // 筛选选项
    case 'filteroptions':
        $data = get_filter_options();
        json_output($data);
        break;
    
    // 首页数据聚合
    case 'home':
        $__appPublic = api_app_public();
        $data = [
            'site' => get_site_config(),
            'hot_videos' => get_video_list(['order' => 'hit', 'pagesize' => 10]),
            'new_videos' => get_video_list(['order' => 'time', 'pagesize' => 10]),
            'recommend_videos' => get_video_list(['commend' => 1, 'pagesize' => 10]),
            'news' => get_news_list(['pagesize' => 10]),
            'hot_keywords' => get_hot_keywords(10),
            'splash' => $__appPublic['splash']
        ];
        json_output($data);
        break;
    
    default:
        json_output([
            'doc' => '海洋CMS API接口文档',
            'version' => '1.2.0',
            'api_enabled' => API_ENABLED,
            'endpoints' => [
                'auth' => '获取调用令牌（授权握手）',
                'siteinfo' => '获取网站基本信息',
                'home' => '获取首页聚合数据',
                'videolist' => '获取视频列表',
                'videodetail' => '获取视频详情',
                'videotypes' => '获取视频分类',
                'newslist' => '获取文章列表',
                'newsdetail' => '获取文章详情',
                'newstypes' => '获取文章分类',
                'commentlist' => '获取评论列表',
                'comment' => '发表评论（需登录）',
                'score' => '影片评分（1-10分）',
                'guestbooklist' => '获取留言列表',
                'memberinfo' => '获取会员信息',
                'favoritelist' => '获取收藏列表',
                'topiclist' => '获取专题列表',
                'linklist' => '获取友情链接',
                'hotkeywords' => '获取热门搜索词',
                'filteroptions' => '获取筛选选项',
                'login' => '会员登录',
                'register' => '会员注册',
                'logout' => '退出登录',
                'myinfo' => '当前会员信息',
                'favorite' => '收藏（add/del/state/list）'
            ]
        ]);
        break;
}
?>
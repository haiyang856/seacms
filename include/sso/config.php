<?php
/**
 * 三方登录（SSO）核心配置与公共函数
 * 配置文件：data/admin/sso.php（后台保存后实时生效）
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}

/**
 * 默认配置
 */
function sso_default_config()
{
    return array(
        // 通用
        'sso_enable'          => 'off',
        'sso_base'            => '',
        'sso_auto_register'   => 'on',
        'sso_default_gid'     => '2',
        'sso_username_prefix' => 'sso_',
        'sso_redirect'        => 'member',
        'sso_redirect_custom' => '',
        'sso_sync_profile'    => 'on',
        'sso_allow_bind'      => 'on',
        // 微信
        'wechat_enable'       => 'off',
        'wechat_appid'        => '',
        'wechat_secret'       => '',
        'wechat_scope'        => 'snsapi_login',
        // QQ
        'qq_enable'           => 'off',
        'qq_appid'            => '',
        'qq_appkey'           => '',
        // 微博
        'weibo_enable'        => 'off',
        'weibo_appkey'        => '',
        'weibo_appsecret'     => '',
        // 抖音
        'douyin_enable'       => 'off',
        'douyin_client_key'   => '',
        'douyin_client_secret' => '',
        // 支付宝
        'alipay_enable'       => 'off',
        'alipay_appid'        => '',
        'alipay_private_key'  => '',
        'alipay_public_key'   => '',
        'alipay_gateway'      => 'https://openapi.alipay.com/gateway.do',
        // 谷歌
        'google_enable'       => 'off',
        'google_client_id'    => '',
        'google_client_secret' => '',
        // 苹果
        'apple_enable'        => 'off',
        'apple_client_id'     => '',
        'apple_team_id'       => '',
        'apple_key_id'        => '',
        'apple_private_key'   => '',
    );
}

/**
 * 渠道定义：name 展示名、fields 启用时必填项、glyph 图标字符
 */
function sso_provider_map()
{
    return array(
        'wechat' => array(
            'name'   => '微信',
            'fields' => array('wechat_appid', 'wechat_secret'),
        ),
        'qq' => array(
            'name'   => 'QQ',
            'fields' => array('qq_appid', 'qq_appkey'),
        ),
        'weibo' => array(
            'name'   => '微博',
            'fields' => array('weibo_appkey', 'weibo_appsecret'),
        ),
        'douyin' => array(
            'name'   => '抖音',
            'fields' => array('douyin_client_key', 'douyin_client_secret'),
        ),
        'alipay' => array(
            'name'   => '支付宝',
            'fields' => array('alipay_appid', 'alipay_private_key', 'alipay_public_key'),
        ),
        'google' => array(
            'name'   => '谷歌',
            'fields' => array('google_client_id', 'google_client_secret'),
        ),
        'apple' => array(
            'name'   => '苹果',
            'fields' => array('apple_client_id', 'apple_team_id', 'apple_key_id', 'apple_private_key'),
        ),
    );
}

function sso_config_file()
{
    return sea_DATA . '/admin/sso.php';
}

/**
 * 读取配置（文件缺失时使用默认值）
 */
function sso_load_config($reload = false)
{
    static $config = null;
    if ($config !== null && !$reload) {
        return $config;
    }
    $config = sso_default_config();
    $file = sso_config_file();
    if (is_file($file)) {
        $sso_config = null;
        $ret = @include $file;
        if (is_array($ret)) {
            $config = array_merge($config, $ret);
        } elseif (is_array($sso_config)) {
            $config = array_merge($config, $sso_config);
        }
    }
    return $config;
}

function sso_cfg($key, $default = '')
{
    $config = sso_load_config();
    return isset($config[$key]) ? $config[$key] : $default;
}

/**
 * 原子写入配置
 * @return array array(bool, string)
 */
function sso_save_config($config)
{
    $file = sso_config_file();
    $dir = dirname($file);
    if (!is_dir($dir)) {
        return array(false, '配置目录不存在');
    }
    if (is_file($file) && !is_writable($file)) {
        return array(false, '配置文件不可写：data/admin/sso.php');
    }
    if (!is_file($file) && !is_writable($dir)) {
        return array(false, '配置目录不可写：data/admin');
    }
    $content = "<?php\n"
        . "// 三方登录 SSO 配置（由后台自动生成，请勿手工修改为可执行代码）\n"
        . "if (!defined('sea_INC')) { exit('Request Error!'); }\n"
        . "return " . var_export($config, true) . ";\n";
    $tmp = $file . '.tmp' . getmypid();
    if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
        return array(false, '写入临时配置文件失败');
    }
    @chmod($tmp, 0640);
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return array(false, '替换配置文件失败，请检查目录权限');
    }
    @chmod($file, 0640);
    clearstatcache(true, $file);
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($file, true);
    }
    return array(true, '');
}

function sso_onoff($value)
{
    return $value === 'on' ? 'on' : 'off';
}

function sso_url_is_valid($url)
{
    if (!is_string($url) || $url === '') {
        return false;
    }
    $parts = @parse_url($url);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return false;
    }
    if (!in_array(strtolower($parts['scheme']), array('http', 'https'), true)) {
        return false;
    }
    if (isset($parts['user']) || isset($parts['pass'])) {
        return false;
    }
    return true;
}

/**
 * 校验并规范化配置
 * @return array array('ok'=>bool,'config'=>array,'errors'=>array)
 */
function sso_validate_config($input)
{
    if (!is_array($input)) {
        $input = array();
    }
    $config = sso_default_config();
    foreach (array_keys($config) as $key) {
        if (isset($input[$key]) && is_string($input[$key])) {
            $config[$key] = trim($input[$key]);
        }
    }
    // 开关字段
    $switches = array(
        'sso_enable', 'sso_auto_register', 'sso_sync_profile', 'sso_allow_bind',
        'wechat_enable', 'qq_enable', 'weibo_enable', 'douyin_enable',
        'alipay_enable', 'google_enable', 'apple_enable'
    );
    foreach ($switches as $key) {
        $config[$key] = (isset($input[$key]) && $input[$key] === 'on') ? 'on' : 'off';
    }

    $errors = array();

    // 通用
    if ($config['sso_base'] !== '' && !sso_url_is_valid($config['sso_base'])) {
        $errors[] = 'SSO 回调基础地址格式不正确（需以 http:// 或 https:// 开头）';
    }
    $config['sso_default_gid'] = intval($config['sso_default_gid']);
    if ($config['sso_default_gid'] <= 0) {
        $config['sso_default_gid'] = 2;
    }
    $prefix = preg_replace('/[^A-Za-z0-9_]/', '', $config['sso_username_prefix']);
    if ($prefix === '') {
        $prefix = 'sso_';
    }
    $config['sso_username_prefix'] = substr($prefix, 0, 6);
    if (!in_array($config['sso_redirect'], array('member', 'referer', 'custom'), true)) {
        $config['sso_redirect'] = 'member';
    }
    if ($config['sso_redirect'] === 'custom') {
        if ($config['sso_redirect_custom'] === '' || !sso_url_is_valid($config['sso_redirect_custom'])) {
            $errors[] = '自定义登录后跳转地址格式不正确';
        }
    }
    if (!in_array($config['wechat_scope'], array('snsapi_login', 'snsapi_userinfo'), true)) {
        $config['wechat_scope'] = 'snsapi_login';
    }
    if ($config['alipay_gateway'] === '' || !sso_url_is_valid($config['alipay_gateway'])) {
        $config['alipay_gateway'] = 'https://openapi.alipay.com/gateway.do';
    }

    // 各渠道启用时必填项
    $map = sso_provider_map();
    foreach ($map as $provider => $meta) {
        if ($config[$provider . '_enable'] !== 'on') {
            continue;
        }
        foreach ($meta['fields'] as $field) {
            if (!isset($config[$field]) || $config[$field] === '') {
                $errors[] = $meta['name'] . '已开启，但必填项未填写完整';
                break;
            }
        }
    }

    return array('ok' => empty($errors), 'config' => $config, 'errors' => $errors);
}

/**
 * SSO 总开关
 */
function sso_master_enabled()
{
    return sso_cfg('sso_enable', 'off') === 'on';
}

/**
 * 渠道是否已启用且配置完整
 */
function sso_provider_ready($provider)
{
    if (!sso_master_enabled()) {
        return false;
    }
    $map = sso_provider_map();
    if (!isset($map[$provider])) {
        return false;
    }
    $config = sso_load_config();
    if (!isset($config[$provider . '_enable']) || $config[$provider . '_enable'] !== 'on') {
        return false;
    }
    foreach ($map[$provider]['fields'] as $field) {
        if (!isset($config[$field]) || $config[$field] === '') {
            return false;
        }
    }
    return true;
}

/**
 * 已启用渠道列表
 */
function sso_enabled_providers()
{
    $list = array();
    foreach (sso_provider_map() as $provider => $meta) {
        if (sso_provider_ready($provider)) {
            $list[$provider] = $meta;
        }
    }
    return $list;
}

/**
 * 站点基础地址（用于拼接回调地址）
 */
function sso_base_url()
{
    $custom = trim((string)sso_cfg('sso_base'));
    if ($custom !== '' && sso_url_is_valid($custom)) {
        return rtrim($custom, '/');
    }
    $https = false;
    if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') {
        $https = true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'])[0])) === 'https') {
        $https = true;
    }
    if (!empty($_SERVER['REQUEST_SCHEME']) && strtolower($_SERVER['REQUEST_SCHEME']) === 'https') {
        $https = true;
    }
    if (!empty($_SERVER['SERVER_PORT']) && intval($_SERVER['SERVER_PORT']) === 443) {
        $https = true;
    }
    $host = isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : '';
    if (!preg_match('/^[0-9a-zA-Z\.\-]+(:\d{1,5})?$/', $host)) {
        $fallback = isset($GLOBALS['cfg_basehost']) ? (string)$GLOBALS['cfg_basehost'] : '';
        if (preg_match('#^https?://#i', $fallback)) {
            return rtrim($fallback, '/');
        }
        $host = isset($_SERVER['SERVER_NAME']) ? preg_replace('/[^0-9a-zA-Z\.\-]/', '', $_SERVER['SERVER_NAME']) : 'localhost';
    }
    $cmspath = isset($GLOBALS['cfg_cmspath']) ? trim((string)$GLOBALS['cfg_cmspath'], '/') : '';
    return ($https ? 'https' : 'http') . '://' . $host . ($cmspath !== '' ? '/' . $cmspath : '');
}

function sso_callback_url($provider)
{
    return sso_base_url() . '/member/oauth.php?provider=' . urlencode($provider);
}

/**
 * 前台登录入口地址（相对站点根）
 */
function sso_entry_url($provider)
{
    $cmspath = isset($GLOBALS['cfg_cmspath']) ? trim((string)$GLOBALS['cfg_cmspath'], '/') : '';
    return '/' . ($cmspath !== '' ? $cmspath . '/' : '') . 'member/oauth.php?provider=' . urlencode($provider);
}

/**
 * 数据表兜底创建（老站未执行升级时也能使用）
 */
function sso_ensure_table()
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    global $dsql;
    if (!is_object($dsql)) {
        return;
    }
    $row = $dsql->GetOne("SHOW TABLES LIKE 'sea_member_oauth'");
    if (is_array($row)) {
        return;
    }
    $sql = "CREATE TABLE IF NOT EXISTS `sea_member_oauth` (
      `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
      `uid` mediumint(8) unsigned NOT NULL DEFAULT '0',
      `provider` varchar(20) NOT NULL DEFAULT '',
      `openid` varchar(128) NOT NULL DEFAULT '',
      `unionid` varchar(128) NOT NULL DEFAULT '',
      `nickname` varchar(100) NOT NULL DEFAULT '',
      `avatar` varchar(255) NOT NULL DEFAULT '',
      `email` varchar(255) NOT NULL DEFAULT '',
      `addtime` int(10) unsigned NOT NULL DEFAULT '0',
      `lasttime` int(10) unsigned NOT NULL DEFAULT '0',
      PRIMARY KEY (`id`),
      UNIQUE KEY `uk_provider_openid` (`provider`,`openid`),
      KEY `idx_uid` (`uid`),
      KEY `idx_unionid` (`provider`,`unionid`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci";
    $dsql->ExecuteNoneQuery($sql);
}

/**
 * HTML 转义
 */
function sso_html($str)
{
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

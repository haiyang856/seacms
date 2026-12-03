<?php
/**
 * 三方登录统一入口（发起授权 / 回调登录）
 */
ini_set('session.cookie_httponly', '1');
$__memIsHttps = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
    || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
    || (!empty($_SERVER['REQUEST_SCHEME']) && strtolower($_SERVER['REQUEST_SCHEME']) === 'https')
    || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'])[0])) === 'https');
ini_set('session.cookie_secure', $__memIsHttps ? '1' : '0');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once(dirname(__DIR__) . '/include/common.php');
require_once(sea_ROOT . '/include/sso/config.php');
require_once(sea_ROOT . '/include/sso/http.php');
require_once(sea_ROOT . '/include/sso/providers.php');

if ($cfg_user == 0) {
    ShowMsg('系统已关闭会员功能!', '../index.php');
    exit();
}

$provider = '';
if (isset($_GET['provider']) && is_string($_GET['provider'])) {
    $provider = strtolower(trim($_GET['provider']));
} elseif (isset($_POST['provider']) && is_string($_POST['provider'])) {
    $provider = strtolower(trim($_POST['provider']));
}

$map = sso_provider_map();
if (!isset($map[$provider])) {
    sso_fail('不支持的登录方式');
}
if (!sso_provider_ready($provider)) {
    sso_fail('该登录方式尚未开启，请使用账号密码登录');
}

sso_ensure_table();

$code = isset($_GET['code']) && is_string($_GET['code']) ? trim($_GET['code']) : (isset($_POST['code']) && is_string($_POST['code']) ? trim($_POST['code']) : '');
$stateInput = isset($_GET['state']) && is_string($_GET['state']) ? trim($_GET['state']) : (isset($_POST['state']) && is_string($_POST['state']) ? trim($_POST['state']) : '');

if ($code === '') {
    if (isset($_GET['error']) || isset($_POST['error'])) {
        sso_fail('已取消授权或授权失败，请重试');
    }
    // 发起授权
    $state = bin2hex(random_bytes(16));
    $_SESSION['sso_state'] = array(
        'provider' => $provider,
        'state'    => $state,
        'time'     => time(),
        'bind'     => (isset($_GET['bind']) && $_GET['bind'] === '1') ? 1 : 0,
        'redirect' => sso_local_redirect(isset($_GET['redirect']) && is_string($_GET['redirect']) ? $_GET['redirect'] : ''),
    );
    $auth = sso_provider_authorize_url($provider, $state);
    if (!$auth['ok']) {
        sso_fail($auth['error']);
    }
    header('Location: ' . $auth['url'], true, 302);
    exit;
}

// 校验 state
$saved = isset($_SESSION['sso_state']) && is_array($_SESSION['sso_state']) ? $_SESSION['sso_state'] : array();
unset($_SESSION['sso_state']);
if (empty($saved['state']) || empty($saved['provider']) || $saved['provider'] !== $provider
    || $stateInput === '' || !hash_equals((string)$saved['state'], $stateInput)
    || time() - intval($saved['time']) > 600) {
    sso_fail('授权状态已失效，请重新发起登录');
}

$rawUser = isset($_POST['user']) && is_string($_POST['user']) ? $_POST['user'] : '';
$result = sso_provider_fetch_profile($provider, $code, $rawUser);
if (!$result['ok']) {
    sso_fail($result['error']);
}
$profile = $result['profile'];
$openid = (string)$profile['openid'];
$unionid = (string)$profile['unionid'];
if ($openid === '' || strlen($openid) > 128) {
    sso_fail('授权信息异常，请重新登录');
}

$now = time();
$openidEsc = $dsql->realescape($openid);
$providerEsc = $dsql->realescape($provider);
$bind = $dsql->GetOne("SELECT * FROM sea_member_oauth WHERE provider='$providerEsc' AND openid='$openidEsc' LIMIT 1");
if (!is_array($bind) && $unionid !== '') {
    $unionEsc = $dsql->realescape($unionid);
    $bind = $dsql->GetOne("SELECT * FROM sea_member_oauth WHERE provider='$providerEsc' AND unionid='$unionEsc' LIMIT 1");
}

$loggedUid = intval(isset($_SESSION['sea_user_id']) ? $_SESSION['sea_user_id'] : 0);
if ($loggedUid > 0) {
    $loggedRow = $dsql->GetOne("SELECT id FROM sea_member WHERE id=$loggedUid AND state=1 LIMIT 1");
    if (!is_array($loggedRow)) {
        $loggedUid = 0;
    }
}
$config = sso_load_config();
$isBind = !empty($saved['bind']);

// 用户中心「账号绑定」发起的绑定流程
if ($isBind) {
    if ($loggedUid <= 0) {
        sso_fail('请先登录会员账号后再绑定');
    }
    if (is_array($bind) && intval($bind['uid']) > 0) {
        if (intval($bind['uid']) === $loggedUid) {
            ShowMsg('该渠道已绑定当前账号！', 'index.php?action=oauthbind', 0, 1500);
            exit;
        }
        sso_fail('该' . $map[$provider]['name'] . '账号已绑定其他会员，请更换账号绑定');
    }
    if ($config['sso_allow_bind'] !== 'on') {
        sso_fail('当前账号不允许绑定三方登录，请联系管理员');
    }
    $other = $dsql->GetOne("SELECT id FROM sea_member_oauth WHERE uid=$loggedUid AND provider='$providerEsc' LIMIT 1");
    if (is_array($other)) {
        sso_fail('当前账号已绑定其他' . $map[$provider]['name'] . '账号，请先解绑后再试');
    }
    if (!sso_save_binding($loggedUid, $provider, $profile)) {
        sso_fail('绑定失败，请稍后重试');
    }
    ShowMsg('绑定成功！', 'index.php?action=oauthbind', 0, 1500);
    exit;
}

if (is_array($bind) && intval($bind['uid']) > 0) {
    $uid = intval($bind['uid']);
    $nickEsc = $dsql->realescape(cn_substr((string)$profile['nickname'], 100));
    $avatarEsc = $dsql->realescape(substr((string)$profile['avatar'], 0, 255));
    $dsql->ExecuteNoneQuery("UPDATE sea_member_oauth SET lasttime=$now, nickname='$nickEsc', avatar='$avatarEsc' WHERE id=" . intval($bind['id']));
    sso_member_login($uid);
    ShowMsg('登录成功，正在进入会员中心！', sso_redirect_after_login($saved), 0, 2000);
    exit;
}

// 未绑定：已登录会员可以直接绑定
if ($loggedUid > 0) {
    if ($config['sso_allow_bind'] !== 'on') {
        sso_fail('当前账号不允许绑定三方登录，请联系管理员');
    }
    $other = $dsql->GetOne("SELECT id FROM sea_member_oauth WHERE uid=$loggedUid AND provider='$providerEsc' LIMIT 1");
    if (is_array($other)) {
        sso_fail('当前账号已绑定其他' . $map[$provider]['name'] . '账号，请先解绑后再试');
    }
    $ok = sso_save_binding($loggedUid, $provider, $profile);
    if (!$ok) {
        sso_fail('绑定失败，请稍后重试');
    }
    ShowMsg('绑定成功！', sso_redirect_after_login($saved), 0, 2000);
    exit;
}

// 未登录且未绑定：按配置自动注册或提示
if ($config['sso_auto_register'] !== 'on') {
    sso_fail('该' . $map[$provider]['name'] . '账号尚未绑定会员，请先登录会员账号后绑定');
}

$newRow = sso_create_member($profile, $config);
if (empty($newRow)) {
    sso_fail('自动创建会员失败，请稍后重试或联系管理员');
}
$ok = sso_save_binding(intval($newRow['id']), $provider, $profile);
if (!$ok) {
    sso_fail('账号绑定失败，请稍后重试');
}
sso_member_login(intval($newRow['id']));
ShowMsg('登录成功，正在进入会员中心！', sso_redirect_after_login($saved), 0, 2000);
exit;

/* ================= 内部函数 ================= */

function sso_fail($message)
{
    ShowMsg($message, 'login.php', 0, 3000);
    exit;
}

/**
 * 只保留站内跳转地址
 */
function sso_local_redirect($url)
{
    $url = trim((string)$url);
    if ($url === '' || strpos($url, '//') === 0 || strpos($url, '/') !== 0 || strpos($url, '\\') !== false) {
        return '';
    }
    return $url;
}

function sso_redirect_after_login($saved)
{
    $config = sso_load_config();
    if ($config['sso_redirect'] === 'custom' && sso_url_is_valid($config['sso_redirect_custom'])) {
        return $config['sso_redirect_custom'];
    }
    if ($config['sso_redirect'] === 'referer' && !empty($saved['redirect'])) {
        return $saved['redirect'];
    }
    $cmspath = isset($GLOBALS['cfg_cmspath']) ? trim((string)$GLOBALS['cfg_cmspath'], '/') : '';
    return '/' . ($cmspath !== '' ? $cmspath . '/' : '') . 'member/index.php';
}

/**
 * 建立会员登录会话（与 member/login.php 保持一致）
 */
function sso_member_login($uid)
{
    global $dsql, $cfg_dbpwd, $cfg_dbname, $cfg_dbuser, $__memIsHttps;
    $uid = intval($uid);
    $row = $dsql->GetOne("SELECT * FROM sea_member WHERE id=$uid AND state=1");
    if (!is_array($row)) {
        sso_fail('会员账号不存在或已被禁用，请联系管理员');
    }
    $gid = intval($row['gid']);
    if (intval($row['vipendtime']) < time() && $gid != 2) {
        $gid = 2;
        $dsql->ExecuteNoneQuery("UPDATE `sea_member` SET gid=2 WHERE id=$uid");
    }
    session_regenerate_id(true);
    $_SESSION['sea_user_id'] = $uid;
    $_SESSION['sea_user_name'] = $row['username'];
    $_SESSION['sea_user_group'] = $gid;
    $_SESSION['hashstr'] = md5($cfg_dbpwd . $cfg_dbname . $cfg_dbuser . 'front');
    setcookie(session_name(), session_id(), time() + 2592000, '/', '', !empty($__memIsHttps), true);
    $dsql->ExecuteNoneQuery("UPDATE `sea_member` SET logincount=logincount+1 WHERE id=$uid");
}

/**
 * 写入绑定关系
 */
function sso_save_binding($uid, $provider, $profile)
{
    global $dsql;
    $uid = intval($uid);
    if ($uid <= 0) {
        return false;
    }
    $now = time();
    $providerEsc = $dsql->realescape($provider);
    $openidEsc = $dsql->realescape(substr((string)$profile['openid'], 0, 128));
    $unionidEsc = $dsql->realescape(substr((string)$profile['unionid'], 0, 128));
    $nickEsc = $dsql->realescape(cn_substr((string)$profile['nickname'], 100));
    $avatarEsc = $dsql->realescape(substr((string)$profile['avatar'], 0, 255));
    $emailEsc = $dsql->realescape(substr((string)$profile['email'], 0, 255));
    $dsql->ExecuteNoneQuery("INSERT INTO sea_member_oauth
        (uid,provider,openid,unionid,nickname,avatar,email,addtime,lasttime)
        VALUES
        ($uid,'$providerEsc','$openidEsc','$unionidEsc','$nickEsc','$avatarEsc','$emailEsc',$now,$now)");
    $row = $dsql->GetOne("SELECT id FROM sea_member_oauth WHERE provider='$providerEsc' AND openid='$openidEsc' LIMIT 1");
    return is_array($row);
}

/**
 * 自动创建会员
 */
function sso_create_member($profile, $config)
{
    global $dsql;
    $prefix = preg_replace('/[^A-Za-z0-9_]/', '', (string)$config['sso_username_prefix']);
    if ($prefix === '') {
        $prefix = 'sso_';
    }
    $prefix = substr($prefix, 0, 6);
    $username = '';
    for ($i = 0; $i < 5; $i++) {
        $candidate = substr($prefix . substr(bin2hex(random_bytes(6)), 0, 8), 0, 20);
        $candidateEsc = addslashes($candidate);
        $exists = $dsql->GetOne("SELECT id FROM sea_member WHERE username='$candidateEsc' LIMIT 1");
        if (!is_array($exists)) {
            $username = $candidate;
            break;
        }
    }
    if ($username === '') {
        return array();
    }

    $emailSql = "''";
    $email = trim((string)$profile['email']);
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $emailEsc = $dsql->realescape(cn_substr($email, 200));
        $used = $dsql->GetOne("SELECT id FROM sea_member WHERE email='$emailEsc' LIMIT 1");
        if (!is_array($used)) {
            $emailSql = "'$emailEsc'";
        }
    }

    $usernameEsc = addslashes($username);
    $pwdEsc = addslashes(password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT));
    $now = time();
    $ip = addslashes(GetIP());
    $gid = intval($config['sso_default_gid']);
    if ($gid < 2) {
        $gid = 2;
    }
    $points = intval(isset($GLOBALS['cfg_regpoints']) ? $GLOBALS['cfg_regpoints'] : 0);
    if ($points < 0) {
        $points = 0;
    }
    $pic = 'uploads/user/a.png';
    if ($config['sso_sync_profile'] === 'on' && !empty($profile['avatar']) && preg_match('#^https?://#i', $profile['avatar'])) {
        $pic = substr((string)$profile['avatar'], 0, 255);
    }
    $picEsc = $dsql->realescape($pic);

    $dsql->ExecuteNoneQuery("INSERT INTO `sea_member`
        (id,username,password,email,phone,regtime,regip,state,gid,points,logincount,stime,vipendtime,msgstate,pic)
        VALUES
        ('','$usernameEsc','$pwdEsc',$emailSql,NULL,'$now','$ip','1','$gid','$points','1','1533686888','$now','y','$picEsc')");
    $row = $dsql->GetOne("SELECT * FROM sea_member WHERE username='$usernameEsc' LIMIT 1");
    if (!is_array($row)) {
        return array();
    }
    if ($points > 0) {
        require_once(sea_ROOT . '/include/netpay/order.php');
        netpay_log_points(intval($row['id']), 6, 'reg', $points, '注册赠送积分');
    }
    return $row;
}

<?php
/**
 * SSO 渠道实现：授权地址与用户信息获取
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}
require_once(dirname(__FILE__) . '/config.php');
require_once(dirname(__FILE__) . '/http.php');

/**
 * 生成授权跳转地址
 * @return array array('ok'=>bool,'url'=>string,'error'=>string)
 */
function sso_provider_authorize_url($provider, $state)
{
    $config = sso_load_config();
    $callback = sso_callback_url($provider);
    switch ($provider) {
        case 'wechat':
            $scope = $config['wechat_scope'] === 'snsapi_userinfo' ? 'snsapi_userinfo' : 'snsapi_login';
            $base = $scope === 'snsapi_userinfo'
                ? 'https://open.weixin.qq.com/connect/oauth2/authorize'
                : 'https://open.weixin.qq.com/connect/qrconnect';
            $url = $base . '?' . http_build_query(array(
                'appid'         => $config['wechat_appid'],
                'redirect_uri'  => $callback,
                'response_type' => 'code',
                'scope'         => $scope,
                'state'         => $state,
            )) . '#wechat_redirect';
            return array('ok' => true, 'url' => $url, 'error' => '');

        case 'qq':
            $url = 'https://graph.qq.com/oauth2.0/authorize?' . http_build_query(array(
                'response_type' => 'code',
                'client_id'     => $config['qq_appid'],
                'redirect_uri'  => $callback,
                'state'         => $state,
                'scope'         => 'get_user_info',
            ));
            return array('ok' => true, 'url' => $url, 'error' => '');

        case 'weibo':
            $url = 'https://api.weibo.com/oauth2/authorize?' . http_build_query(array(
                'client_id'     => $config['weibo_appkey'],
                'redirect_uri'  => $callback,
                'response_type' => 'code',
                'state'         => $state,
            ));
            return array('ok' => true, 'url' => $url, 'error' => '');

        case 'douyin':
            $url = 'https://open.douyin.com/platform/oauth/connect/?' . http_build_query(array(
                'client_key'    => $config['douyin_client_key'],
                'response_type' => 'code',
                'scope'         => 'user_info',
                'redirect_uri'  => $callback,
                'state'         => $state,
            ));
            return array('ok' => true, 'url' => $url, 'error' => '');

        case 'alipay':
            $url = 'https://openauth.alipay.com/oauth2/publicAppAuthorize.htm?' . http_build_query(array(
                'app_id'       => $config['alipay_appid'],
                'scope'        => 'auth_user',
                'redirect_uri' => $callback,
                'state'        => $state,
            ));
            return array('ok' => true, 'url' => $url, 'error' => '');

        case 'google':
            $url = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query(array(
                'client_id'     => $config['google_client_id'],
                'redirect_uri'  => $callback,
                'response_type' => 'code',
                'scope'         => 'openid email profile',
                'state'         => $state,
                'prompt'        => 'select_account',
            ));
            return array('ok' => true, 'url' => $url, 'error' => '');

        case 'apple':
            $url = 'https://appleid.apple.com/auth/authorize?' . http_build_query(array(
                'client_id'     => $config['apple_client_id'],
                'redirect_uri'  => $callback,
                'response_type' => 'code id_token',
                'scope'         => 'name email',
                'response_mode' => 'form_post',
                'state'         => $state,
            ));
            return array('ok' => true, 'url' => $url, 'error' => '');
    }
    return array('ok' => false, 'url' => '', 'error' => '不支持的登录渠道');
}

/**
 * 回调换取用户资料
 * @param string $provider
 * @param string $code
 * @param string $rawUser Apple 首次授权携带的 user JSON
 * @return array array('ok'=>bool,'profile'=>array,'error'=>string)
 */
function sso_provider_fetch_profile($provider, $code, $rawUser = '')
{
    switch ($provider) {
        case 'wechat':
            return sso_fetch_wechat($code);
        case 'qq':
            return sso_fetch_qq($code);
        case 'weibo':
            return sso_fetch_weibo($code);
        case 'douyin':
            return sso_fetch_douyin($code);
        case 'alipay':
            return sso_fetch_alipay($code);
        case 'google':
            return sso_fetch_google($code);
        case 'apple':
            return sso_fetch_apple($code, $rawUser);
    }
    return array('ok' => false, 'profile' => array(), 'error' => '不支持的登录渠道');
}

function sso_profile_result($openid, $nickname, $avatar, $email = '', $unionid = '')
{
    $openid = trim((string)$openid);
    if ($openid === '') {
        return array('ok' => false, 'profile' => array(), 'error' => '未获取到账号唯一标识');
    }
    return array('ok' => true, 'profile' => array(
        'openid'   => $openid,
        'unionid'  => trim((string)$unionid),
        'nickname' => trim((string)$nickname),
        'avatar'   => trim((string)$avatar),
        'email'    => trim((string)$email),
    ), 'error' => '');
}

/* ---------------- 微信 ---------------- */
function sso_fetch_wechat($code)
{
    $config = sso_load_config();
    $resp = sso_http_json('https://api.weixin.qq.com/sns/oauth2/access_token?' . http_build_query(array(
        'appid'      => $config['wechat_appid'],
        'secret'     => $config['wechat_secret'],
        'code'       => $code,
        'grant_type' => 'authorization_code',
    )));
    if (!$resp['ok'] || empty($resp['data']['openid'])) {
        $err = isset($resp['data']['errmsg']) ? $resp['data']['errmsg'] : $resp['error'];
        return array('ok' => false, 'profile' => array(), 'error' => '微信授权失败：' . ($err !== '' ? $err : '未返回 openid'));
    }
    $data = $resp['data'];
    $nickname = '';
    $avatar = '';
    $info = sso_http_json('https://api.weixin.qq.com/sns/userinfo?' . http_build_query(array(
        'access_token' => $data['access_token'],
        'openid'       => $data['openid'],
        'lang'         => 'zh_CN',
    )));
    if ($info['ok'] && isset($info['data']['openid'])) {
        $nickname = isset($info['data']['nickname']) ? $info['data']['nickname'] : '';
        $avatar = isset($info['data']['headimgurl']) ? $info['data']['headimgurl'] : '';
    }
    if ($nickname === '') {
        $nickname = '微信用户';
    }
    $unionid = isset($data['unionid']) ? $data['unionid'] : '';
    return sso_profile_result($data['openid'], $nickname, $avatar, '', $unionid);
}

/* ---------------- QQ ---------------- */
function sso_fetch_qq($code)
{
    $config = sso_load_config();
    $resp = sso_http_request('https://graph.qq.com/oauth2.0/token?' . http_build_query(array(
        'grant_type'    => 'authorization_code',
        'client_id'     => $config['qq_appid'],
        'client_secret' => $config['qq_appkey'],
        'code'          => $code,
        'redirect_uri'  => sso_callback_url('qq'),
        'fmt'           => 'json',
    )));
    if (!$resp['ok']) {
        return array('ok' => false, 'profile' => array(), 'error' => 'QQ 授权失败：' . $resp['error']);
    }
    $token = json_decode(sso_strip_jsonp($resp['body']), true);
    if (!is_array($token) || empty($token['access_token'])) {
        $err = is_array($token) && isset($token['error_description']) ? $token['error_description'] : '未获取到 access_token';
        return array('ok' => false, 'profile' => array(), 'error' => 'QQ 授权失败：' . $err);
    }
    $accessToken = $token['access_token'];
    $openid = isset($token['openid']) ? $token['openid'] : '';
    if ($openid === '') {
        $me = sso_http_request('https://graph.qq.com/oauth2.0/me?' . http_build_query(array(
            'access_token' => $accessToken,
            'fmt'          => 'json',
        )));
        $meData = $me['ok'] ? json_decode(sso_strip_jsonp($me['body']), true) : null;
        if (is_array($meData) && !empty($meData['openid'])) {
            $openid = $meData['openid'];
        }
    }
    if ($openid === '') {
        return array('ok' => false, 'profile' => array(), 'error' => 'QQ 授权失败：未获取到 openid');
    }
    $nickname = '';
    $avatar = '';
    $info = sso_http_json('https://graph.qq.com/user/get_user_info?' . http_build_query(array(
        'access_token'      => $accessToken,
        'oauth_consumer_key' => $config['qq_appid'],
        'openid'            => $openid,
        'fmt'               => 'json',
    )));
    if ($info['ok'] && isset($info['data']['ret']) && intval($info['data']['ret']) === 0) {
        $nickname = isset($info['data']['nickname']) ? $info['data']['nickname'] : '';
        $avatar = isset($info['data']['figureurl_qq_2']) ? $info['data']['figureurl_qq_2'] : (isset($info['data']['figureurl_qq_1']) ? $info['data']['figureurl_qq_1'] : '');
    }
    if ($nickname === '') {
        $nickname = 'QQ 用户';
    }
    return sso_profile_result($openid, $nickname, $avatar);
}

/* ---------------- 微博 ---------------- */
function sso_fetch_weibo($code)
{
    $config = sso_load_config();
    $resp = sso_http_json('https://api.weibo.com/oauth2/access_token', array(
        'client_id'     => $config['weibo_appkey'],
        'client_secret' => $config['weibo_appsecret'],
        'grant_type'    => 'authorization_code',
        'code'          => $code,
        'redirect_uri'  => sso_callback_url('weibo'),
    ));
    if (!$resp['ok'] || empty($resp['data']['access_token']) || empty($resp['data']['uid'])) {
        $err = isset($resp['data']['error_description']) ? $resp['data']['error_description'] : $resp['error'];
        return array('ok' => false, 'profile' => array(), 'error' => '微博授权失败：' . ($err !== '' ? $err : '未获取到访问令牌'));
    }
    $accessToken = $resp['data']['access_token'];
    $uid = (string)$resp['data']['uid'];
    $nickname = '';
    $avatar = '';
    $info = sso_http_json('https://api.weibo.com/2/users/show.json?' . http_build_query(array(
        'access_token' => $accessToken,
        'uid'          => $uid,
    )));
    if ($info['ok'] && isset($info['data']['idstr'])) {
        $nickname = isset($info['data']['screen_name']) ? $info['data']['screen_name'] : '';
        $avatar = isset($info['data']['avatar_large']) ? $info['data']['avatar_large'] : (isset($info['data']['profile_image_url']) ? $info['data']['profile_image_url'] : '');
    }
    if ($nickname === '') {
        $nickname = '微博用户';
    }
    return sso_profile_result($uid, $nickname, $avatar);
}

/* ---------------- 抖音 ---------------- */
function sso_fetch_douyin($code)
{
    $config = sso_load_config();
    $resp = sso_http_json('https://open.douyin.com/oauth/access_token/', json_encode(array(
        'client_key'    => $config['douyin_client_key'],
        'client_secret' => $config['douyin_client_secret'],
        'code'          => $code,
        'grant_type'    => 'authorization_code',
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), array('Content-Type: application/json'));
    if (!$resp['ok'] || empty($resp['data']['data']['access_token']) || empty($resp['data']['data']['open_id'])) {
        $err = '';
        if (isset($resp['data']['data']['description'])) {
            $err = $resp['data']['data']['description'];
        } elseif (isset($resp['data']['message'])) {
            $err = $resp['data']['message'];
        } else {
            $err = $resp['error'];
        }
        return array('ok' => false, 'profile' => array(), 'error' => '抖音授权失败：' . ($err !== '' ? $err : '未获取到访问令牌'));
    }
    $data = $resp['data']['data'];
    $openid = (string)$data['open_id'];
    $unionid = isset($data['union_id']) ? $data['union_id'] : '';
    $nickname = '';
    $avatar = '';
    $info = sso_http_json('https://open.douyin.com/oauth/userinfo/?' . http_build_query(array(
        'access_token' => $data['access_token'],
        'open_id'      => $openid,
    )));
    if ($info['ok'] && isset($info['data']['data'])) {
        $nickname = isset($info['data']['data']['nickname']) ? $info['data']['data']['nickname'] : '';
        $avatar = isset($info['data']['data']['avatar']) ? $info['data']['data']['avatar'] : '';
    } elseif ($info['ok'] && isset($info['data']['nickname'])) {
        $nickname = isset($info['data']['nickname']) ? $info['data']['nickname'] : '';
        $avatar = isset($info['data']['avatar']) ? $info['data']['avatar'] : '';
    }
    if ($nickname === '') {
        $nickname = '抖音用户';
    }
    return sso_profile_result($openid, $nickname, $avatar, '', $unionid);
}

/* ---------------- 支付宝 ---------------- */
function sso_fetch_alipay($code)
{
    $config = sso_load_config();
    require_once(dirname(dirname(__FILE__)) . '/netpay/alipay.php');

    $params = array(
        'app_id'      => $config['alipay_appid'],
        'method'      => 'alipay.system.oauth.token',
        'format'      => 'JSON',
        'charset'     => 'utf-8',
        'sign_type'   => 'RSA2',
        'timestamp'   => date('Y-m-d H:i:s'),
        'version'     => '1.0',
        'grant_type'  => 'authorization_code',
        'code'        => $code,
    );
    $sign = netpay_alipay_sign(netpay_alipay_sign_content($params), $config['alipay_private_key']);
    if ($sign === false) {
        return array('ok' => false, 'profile' => array(), 'error' => '支付宝授权失败：应用私钥格式不正确');
    }
    $params['sign'] = $sign;
    $resp = sso_http_json($config['alipay_gateway'], $params);
    if (!$resp['ok'] || empty($resp['data']['alipay_system_oauth_token_response']['access_token'])) {
        $err = isset($resp['data']['error_response']['sub_msg']) ? $resp['data']['error_response']['sub_msg'] : $resp['error'];
        return array('ok' => false, 'profile' => array(), 'error' => '支付宝授权失败：' . ($err !== '' ? $err : '未获取到访问令牌'));
    }
    $token = $resp['data']['alipay_system_oauth_token_response'];
    $accessToken = $token['access_token'];
    $userId = isset($token['user_id']) ? (string)$token['user_id'] : '';
    if ($userId === '') {
        return array('ok' => false, 'profile' => array(), 'error' => '支付宝授权失败：未获取到用户标识');
    }

    $params2 = array(
        'app_id'      => $config['alipay_appid'],
        'method'      => 'alipay.user.info.share',
        'format'      => 'JSON',
        'charset'     => 'utf-8',
        'sign_type'   => 'RSA2',
        'timestamp'   => date('Y-m-d H:i:s'),
        'version'     => '1.0',
        'auth_token'  => $accessToken,
    );
    $sign2 = netpay_alipay_sign(netpay_alipay_sign_content($params2), $config['alipay_private_key']);
    if ($sign2 !== false) {
        $params2['sign'] = $sign2;
        $info = sso_http_json($config['alipay_gateway'], $params2);
    } else {
        $info = array('ok' => false, 'data' => array());
    }
    $nickname = '';
    $avatar = '';
    if (!empty($info['ok']) && isset($info['data']['alipay_user_info_share_response'])) {
        $u = $info['data']['alipay_user_info_share_response'];
        $nickname = isset($u['nick_name']) ? $u['nick_name'] : '';
        $avatar = isset($u['avatar']) ? $u['avatar'] : '';
    }
    if ($nickname === '') {
        $nickname = '支付宝用户';
    }
    return sso_profile_result($userId, $nickname, $avatar);
}

/* ---------------- 谷歌 ---------------- */
function sso_fetch_google($code)
{
    $config = sso_load_config();
    $resp = sso_http_json('https://oauth2.googleapis.com/token', array(
        'code'          => $code,
        'client_id'     => $config['google_client_id'],
        'client_secret' => $config['google_client_secret'],
        'redirect_uri'  => sso_callback_url('google'),
        'grant_type'    => 'authorization_code',
    ));
    if (!$resp['ok'] || empty($resp['data']['access_token'])) {
        $err = isset($resp['data']['error_description']) ? $resp['data']['error_description'] : $resp['error'];
        return array('ok' => false, 'profile' => array(), 'error' => '谷歌授权失败：' . ($err !== '' ? $err : '未获取到访问令牌'));
    }
    $accessToken = $resp['data']['access_token'];
    $info = sso_http_json('https://openidconnect.googleapis.com/v1/userinfo', null, array('Authorization: Bearer ' . $accessToken));
    if (!$info['ok'] || empty($info['data']['sub'])) {
        return array('ok' => false, 'profile' => array(), 'error' => '谷歌授权失败：未获取到用户信息');
    }
    $u = $info['data'];
    return sso_profile_result(
        $u['sub'],
        isset($u['name']) ? $u['name'] : '谷歌用户',
        isset($u['picture']) ? $u['picture'] : '',
        isset($u['email']) ? $u['email'] : ''
    );
}

/* ---------------- 苹果 ---------------- */
function sso_fetch_apple($code, $rawUser = '')
{
    $config = sso_load_config();
    $clientSecret = sso_apple_client_secret($config);
    if ($clientSecret === '') {
        return array('ok' => false, 'profile' => array(), 'error' => '苹果授权失败：私钥格式不正确');
    }
    $resp = sso_http_json('https://appleid.apple.com/auth/token', array(
        'client_id'     => $config['apple_client_id'],
        'client_secret' => $clientSecret,
        'code'          => $code,
        'grant_type'    => 'authorization_code',
        'redirect_uri'  => sso_callback_url('apple'),
    ));
    if (!$resp['ok'] || empty($resp['data']['id_token'])) {
        $err = isset($resp['data']['error']) ? $resp['data']['error'] : $resp['error'];
        return array('ok' => false, 'profile' => array(), 'error' => '苹果授权失败：' . ($err !== '' ? $err : '未获取到身份令牌'));
    }
    $claims = sso_jwt_payload($resp['data']['id_token']);
    if (empty($claims['sub'])) {
        return array('ok' => false, 'profile' => array(), 'error' => '苹果授权失败：身份令牌缺少用户标识');
    }
    if (isset($claims['iss']) && $claims['iss'] !== 'https://appleid.apple.com') {
        return array('ok' => false, 'profile' => array(), 'error' => '苹果授权失败：身份令牌签发方不正确');
    }
    if (isset($claims['aud']) && $claims['aud'] !== $config['apple_client_id']) {
        return array('ok' => false, 'profile' => array(), 'error' => '苹果授权失败：身份令牌受众不匹配');
    }
    if (isset($claims['exp']) && intval($claims['exp']) < time() - 60) {
        return array('ok' => false, 'profile' => array(), 'error' => '苹果授权失败：身份令牌已过期');
    }

    $nickname = '';
    if (is_string($rawUser) && $rawUser !== '') {
        $user = json_decode($rawUser, true);
        if (is_array($user) && isset($user['name']) && is_array($user['name'])) {
            $nickname = trim((string)(isset($user['name']['firstName']) ? $user['name']['firstName'] : '') . ' ' . (string)(isset($user['name']['lastName']) ? $user['name']['lastName'] : ''));
        }
    }
    if ($nickname === '') {
        $nickname = '苹果用户';
    }
    $email = isset($claims['email']) ? $claims['email'] : '';
    return sso_profile_result($claims['sub'], $nickname, '', $email);
}

/**
 * 生成苹果 client_secret（ES256 JWT）
 */
function sso_apple_client_secret($config)
{
    $key = trim((string)$config['apple_private_key']);
    if ($key === '') {
        return '';
    }
    if (strpos($key, '-----BEGIN') !== false) {
        $pem = str_replace("\r", '', $key);
    } else {
        $pem = "-----BEGIN PRIVATE KEY-----\n" . chunk_split(preg_replace('/\s+/', '', $key), 64, "\n") . "-----END PRIVATE KEY-----\n";
    }
    $res = @openssl_pkey_get_private($pem);
    if ($res === false) {
        return '';
    }
    $header = sso_b64url_encode(json_encode(array('alg' => 'ES256', 'kid' => $config['apple_key_id'])));
    $payload = sso_b64url_encode(json_encode(array(
        'iss' => $config['apple_team_id'],
        'iat' => time(),
        'exp' => time() + 15552000,
        'aud' => 'https://appleid.apple.com',
        'sub' => $config['apple_client_id'],
    )));
    $input = $header . '.' . $payload;
    $signature = '';
    $ok = @openssl_sign($input, $signature, $res, OPENSSL_ALGO_SHA256);
    if (PHP_VERSION_ID < 80000 && is_resource($res)) {
        @openssl_free_key($res);
    }
    if (!$ok) {
        return '';
    }
    return $input . '.' . sso_b64url_encode(sso_ecdsa_der_to_raw($signature));
}

/**
 * ECDSA DER 签名转 JWT 需要的 R||S 原始格式
 */
function sso_ecdsa_der_to_raw($der)
{
    $len = strlen($der);
    if ($len < 8 || ord($der[0]) !== 0x30) {
        return $der;
    }
    $offset = 2;
    if (ord($der[1]) & 0x80) {
        $offset = 2 + (ord($der[1]) & 0x7f);
    }
    if (!isset($der[$offset + 1]) || ord($der[$offset]) !== 0x02) {
        return $der;
    }
    $rlen = ord($der[$offset + 1]);
    $r = substr($der, $offset + 2, $rlen);
    $offset2 = $offset + 2 + $rlen;
    if (!isset($der[$offset2 + 1]) || ord($der[$offset2]) !== 0x02) {
        return $der;
    }
    $slen = ord($der[$offset2 + 1]);
    $s = substr($der, $offset2 + 2, $slen);
    $r = ltrim($r, "\x00");
    $s = ltrim($s, "\x00");
    return str_pad($r, 32, "\x00", STR_PAD_LEFT) . str_pad($s, 32, "\x00", STR_PAD_LEFT);
}

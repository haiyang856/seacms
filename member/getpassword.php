<?php
/**
 * 前台找回密码（三步：验证账号并发送验证码 → 校验验证码 → 设置新密码）
 */
require_once(dirname(__DIR__) . '/include/common.php');
require_once(sea_INC . '/main.class.php');
require_once(sea_ROOT . '/include/messaging/config.php');
require_once(sea_ROOT . '/include/messaging/service.php');

if ($cfg_user == 0) {
    ShowMsg('系统已关闭会员功能!', '../index.php');
    exit();
}
if (!msg_findpwd_enabled()) {
    ShowMsg('找回密码功能未开启!', 'login.php');
    exit();
}

function pwd_post($key)
{
    return isset($_POST[$key]) ? stripslashes((string)$_POST[$key]) : '';
}

function pwd_channels()
{
    $list = array();
    if (msg_sms_enabled() && msg_findpwd_on('sms')) {
        $list['sms'] = '手机短信';
    }
    if (msg_mail_enabled() && msg_findpwd_on('email') && trim((string)msg_cfg('smtpserver')) !== '' && trim((string)msg_cfg('smtpusermail')) !== '') {
        $list['email'] = '邮件';
    }
    return $list;
}

$step = isset($_POST['step']) ? intval($_POST['step']) : 0;
$error = '';
$viewData = array();

if ($step === 1) {
    $account = trim(pwd_post('account'));
    $channel = trim(pwd_post('channel'));
    $validate = pwd_post('validate');
    $channels = pwd_channels();

    if ($account === '') {
        $error = '请输入用户名、邮箱或手机号';
    } elseif (!isset($channels[$channel])) {
        $error = '请选择可用的验证方式';
    } elseif (!msg_check_captcha($validate)) {
        $error = '图形验证码不正确';
    } else {
        $a = $dsql->realescape($account);
        $row = $dsql->GetOne("SELECT id,phone,email,state FROM sea_member WHERE username='$a' OR email='$a' OR phone='$a' LIMIT 1");
        if (!is_array($row) || intval($row['state']) !== 1) {
            $error = '账号不存在或已禁用';
        } else {
            $uid = intval($row['id']);
            if ($channel === 'sms') {
                if (empty($row['phone']) || !preg_match('/^1[3-9]\d{9}$/', $row['phone'])) {
                    $error = '该账号未绑定手机号';
                } else {
                    $target = $row['phone'];
                }
            } else {
                if (empty($row['email']) || !filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
                    $error = '该账号未绑定邮箱';
                } else {
                    $target = $row['email'];
                }
            }
            if ($error === '') {
                $res = msg_send_verification('findpwd', $channel, $target, $uid);
                if ($res['ok']) {
                    $_SESSION['sea_pwdreset_pending'] = array(
                        'uid' => $uid,
                        'channel' => $channel,
                        'target' => $target,
                        'time' => time(),
                    );
                    unset($_SESSION['sea_pwdreset_token']);
                    $viewData = array(
                        'step' => 2,
                        'channel' => $channel,
                        'masked' => msg_mask_target($target, $channel),
                        'ttl' => intval($res['ttl']),
                    );
                } else {
                    if ($res['code'] === 'INTERVAL') {
                        $error = '请求过于频繁，请 ' . intval($res['remain']) . ' 秒后再试';
                    } elseif ($res['code'] === 'LIMIT') {
                        $error = '操作过于频繁，请稍后再试';
                    } elseif ($res['code'] === 'CONFIG') {
                        $error = '验证通道未配置，请联系管理员';
                    } else {
                        $error = '验证码发送失败，请稍后重试';
                    }
                }
            }
        }
    }
} elseif ($step === 2) {
    $code = trim(pwd_post('code'));
    $pending = isset($_SESSION['sea_pwdreset_pending']) && is_array($_SESSION['sea_pwdreset_pending']) ? $_SESSION['sea_pwdreset_pending'] : null;
    if (!$pending) {
        $error = '验证已失效，请重新获取验证码';
    } elseif ((time() - intval($pending['time'])) > 86400) {
        unset($_SESSION['sea_pwdreset_pending']);
        $error = '验证已失效，请重新获取验证码';
    } elseif (!preg_match('/^\d{6}$/', $code)) {
        $error = '请输入 6 位数字验证码';
    } else {
        $res = code_verify('findpwd', $pending['channel'], $pending['target'], $code);
        if ($res['ok']) {
            $token = bin2hex(random_bytes(16));
            $_SESSION['sea_pwdreset_token'] = array(
                'uid' => intval($pending['uid']),
                'token' => $token,
                'time' => time(),
            );
            unset($_SESSION['sea_pwdreset_pending']);
            $viewData = array('step' => 3, 'token' => $token);
        } else {
            $error = ($res['code'] === 'EXPIRED' || $res['code'] === 'NOTFOUND') ? '验证码已过期，请重新获取' : '验证码不正确';
        }
    }
    if ($error !== '' && isset($pending['channel'])) {
        $viewData = array(
            'step' => 2,
            'channel' => $pending['channel'],
            'masked' => msg_mask_target($pending['target'], $pending['channel']),
            'ttl' => code_ttl($pending['channel']),
        );
    }
} elseif ($step === 3) {
    $token = trim(pwd_post('token'));
    $pwd = isset($_POST['pwd']) && is_string($_POST['pwd']) ? $_POST['pwd'] : '';
    $pwd2 = isset($_POST['pwd2']) && is_string($_POST['pwd2']) ? $_POST['pwd2'] : '';
    $reset = isset($_SESSION['sea_pwdreset_token']) && is_array($_SESSION['sea_pwdreset_token']) ? $_SESSION['sea_pwdreset_token'] : null;

    if (!$reset || $token === '' || !hash_equals((string)$reset['token'], $token)) {
        $error = '重置凭证已失效，请重新获取验证码';
    } elseif ((time() - intval($reset['time'])) > 600) {
        unset($_SESSION['sea_pwdreset_token']);
        $error = '重置凭证已过期，请重新获取验证码';
    } elseif ($pwd === '' || $pwd !== $pwd2) {
        $error = '两次输入的密码不一致或密码为空';
        $viewData = array('step' => 3, 'token' => $token);
    } else {
        $uid = intval($reset['uid']);
        $hash = $dsql->realescape(password_hash($pwd, PASSWORD_DEFAULT));
        $dsql->ExecuteNoneQuery("UPDATE sea_member SET password='$hash' WHERE id=$uid");
        unset($_SESSION['sea_pwdreset_token']);
        unset($_SESSION['sea_pwdreset_pending']);
        unset($_SESSION['member_login_fail']);
        session_regenerate_id(true);
        ShowMsg('密码重置成功，请使用新密码登录!', 'login.php', 0, 3000);
        exit();
    }
}

if ($error !== '') {
    ShowMsg($error, '-1');
    exit();
}

// 输出页面
$channels = pwd_channels();
if (empty($channels)) {
    ShowMsg('找回密码通道未配置，请联系管理员!', 'login.php');
    exit();
}
if (empty($viewData)) {
    $viewData = array('step' => 1, 'channels' => $channels);
}

$tempfile = sea_ROOT . "/templets/" . $GLOBALS['cfg_df_style'] . "/" . $GLOBALS['cfg_df_html'] . "/getpassword.html";
if ($GLOBALS['cfg_mskin'] != 0 && $GLOBALS['cfg_mskin'] != 3 && $GLOBALS['cfg_mskin'] != 4 && $GLOBALS['isMobile'] == 1) {
    $mobileFile = sea_ROOT . "/templets/" . $GLOBALS['cfg_df_mstyle'] . "/" . $GLOBALS['cfg_df_html'] . "/getpassword.html";
    if (is_file($mobileFile)) {
        $tempfile = $mobileFile;
    }
}
$content = loadFile($tempfile);
$t = $content;
$t = $mainClassObj->parseTopAndFoot($t);
$t = $mainClassObj->parseHistory($t);
$t = $mainClassObj->parseSelf($t);
$t = $mainClassObj->parseGlobal($t);
$t = $mainClassObj->parseAreaList($t);
$t = $mainClassObj->parseNewsAreaList($t);
$t = $mainClassObj->parseMenuList($t, "");
$t = $mainClassObj->parseVideoList($t, -444, '', '');
$t = $mainClassObj->parseNewsList($t, -444, '', '');
$t = $mainClassObj->parseCommentList($t, 0);
$t = $mainClassObj->parseGbookList($t);
$t = $mainClassObj->parseTopicList($t);
$t = replaceCurrentTypeId($t, -444);
$t = $mainClassObj->parseIf($t);
$t = str_replace('{getpassword:form}', getpassword_form($viewData), $t);
$t = str_replace('{seacms:runinfo}', getRunTime($t1), $t);
$t = str_replace('{seacms:member}', front_member(), $t);
echo $t;
exit();

function getpassword_form($viewData)
{
    $cmspath = $GLOBALS['cfg_cmspath'];
    $action = '/' . $cmspath . 'member/getpassword.php';
    $html = '<ul>';
    if (intval($viewData['step']) === 1) {
        $options = '';
        foreach ($viewData['channels'] as $k => $name) {
            $options .= '<option value="' . $k . '">' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</option>';
        }
        $html .= '<form id="f_getpwd" action="' . $action . '" method="post">'
            . '<input type="hidden" name="step" value="1" />'
            . '<li><input type="text" name="account" class="form-control" placeholder="用户名 / 邮箱 / 手机号" autofocus /></li>'
            . '<li><select name="channel" class="form-control">' . $options . '</select></li>'
            . '<li><img id="vdimgck" src="../include/vdimgck.php" alt="看不清？点击更换" align="absmiddle" class="pull-right" style="width:70px;height:32px;" onClick="this.src=this.src+\'?\'+Math.random()"/><input type="text" name="validate" placeholder="验证码" class="form-control" style="width:50%;" /></li>'
            . '<li><input type="submit" value="发送验证码" class="btn btn-block btn-warning" /></li>'
            . '<li class="text-center"><a class="text-muted" href="./login.php">返回登录</a></li>'
            . '</form>';
    } elseif (intval($viewData['step']) === 2) {
        $html .= '<form id="f_getpwd" action="' . $action . '" method="post">'
            . '<input type="hidden" name="step" value="2" />'
            . '<li>验证码已发送至 ' . htmlspecialchars($viewData['masked'], ENT_QUOTES, 'UTF-8') . '</li>'
            . '<li><input type="text" name="code" maxlength="6" class="form-control" placeholder="6 位数字验证码" autofocus /></li>'
            . '<li><input type="submit" value="下一步" class="btn btn-block btn-warning" /></li>'
            . '<li class="text-center"><a class="text-muted" href="./getpassword.php">重新获取验证码</a></li>'
            . '</form>';
    } else {
        $html .= '<form id="f_getpwd" action="' . $action . '" method="post">'
            . '<input type="hidden" name="step" value="3" />'
            . '<input type="hidden" name="token" value="' . htmlspecialchars($viewData['token'], ENT_QUOTES, 'UTF-8') . '" />'
            . '<li><input type="password" name="pwd" class="form-control" placeholder="新密码" /></li>'
            . '<li><input type="password" name="pwd2" class="form-control" placeholder="确认新密码" /></li>'
            . '<li><input type="submit" value="重置密码" class="btn btn-block btn-warning" /></li>'
            . '</form>';
    }
    $html .= '</ul>';
    return $html;
}

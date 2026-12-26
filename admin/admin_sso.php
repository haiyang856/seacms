<?php
header('Content-Type:text/html;charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
require_once(dirname(__FILE__) . "/config.php");
require_once(sea_INC . "/sso/config.php");
require_once(sea_INC . "/sso/buttons.php");
CheckPurview();

$errors = array();
$config = sso_load_config(true);

if ($action === 'save') {
    admin_csrf_check();
    $result = sso_validate_config($_POST);
    $config = $result['config'];
    if (!$result['ok']) {
        $errors = $result['errors'];
    } else {
        list($ok, $msg) = sso_save_config($config);
        if (!$ok) {
            $errors[] = $msg;
        } else {
            sso_load_config(true);
            ShowMsg("三方登录配置已保存，配置实时生效！", "admin_sso.php");
            exit;
        }
    }
}

function sso_admin_input($name, $value, $type = 'text', $attrs = '')
{
    $classAttr = strpos($attrs, 'class=') === false ? ' class="sso-input"' : '';
    return '<input type="' . $type . '" name="' . sso_html($name) . '" value="' . sso_html($value) . '"' . $classAttr . ' ' . $attrs . ' />';
}

function sso_admin_switch($name, $value)
{
    $on = $value === 'on';
    return '<div class="sso-seg">'
        . '<label class="sso-seg-on"><input type="radio" name="' . sso_html($name) . '" value="on"' . ($on ? ' checked' : '') . ' /><span>开启</span></label>'
        . '<label class="sso-seg-off"><input type="radio" name="' . sso_html($name) . '" value="off"' . (!$on ? ' checked' : '') . ' /><span>关闭</span></label>'
        . '</div>';
}

function sso_admin_secret($name, $value, $placeholder = '')
{
    $id = 'sso-sec-' . preg_replace('/[^a-z0-9_]/i', '', $name);
    return '<div class="sso-secret">'
        . '<input type="password" id="' . $id . '" name="' . sso_html($name) . '" value="' . sso_html($value) . '" class="sso-input" autocomplete="new-password" placeholder="' . sso_html($placeholder) . '" />'
        . '<button type="button" class="sso-eye" data-target="' . $id . '">显示</button>'
        . '</div>';
}

function sso_admin_copy($value)
{
    return '<div class="sso-copybox">'
        . '<input type="text" readonly class="sso-input sso-mono" value="' . sso_html($value) . '" />'
        . '<button type="button" class="sso-copy" data-copy="' . sso_html($value) . '">复制</button>'
        . '</div>';
}

function sso_admin_card_head($ico, $title, $desc, $switchHtml = '')
{
    return '<div class="sso-card-head"><div class="sso-card-title">'
        . $ico
        . '<div><h2>' . $title . '</h2><p>' . $desc . '</p></div>'
        . '</div>' . $switchHtml . '</div>';
}

$configFile = sso_config_file();
$configWritable = (is_file($configFile) && is_writable($configFile)) || (!is_file($configFile) && is_writable(dirname($configFile)));
$enabledCount = 0;
foreach (array_keys(sso_provider_map()) as $providerKey) {
    if (sso_provider_ready($providerKey)) {
        $enabledCount++;
    }
}
$baseUrl = sso_base_url();

$groupOptions = '';
$dsql->SetQuery("SELECT gid,gname FROM sea_member_group ORDER BY gid ASC");
$dsql->Execute('sso_group_list');
while ($g = $dsql->GetObject('sso_group_list')) {
    $gid = intval($g->gid);
    $groupOptions .= '<option value="' . $gid . '"' . (intval($config['sso_default_gid']) === $gid ? ' selected' : '') . '>' . sso_html($g->gname) . '（gid=' . $gid . '）</option>';
}
if ($groupOptions === '') {
    $groupOptions = '<option value="2" selected>默认会员组（gid=2）</option>';
}
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>SSO三方登录</title>
<link href="img/style.css" rel="stylesheet" type="text/css" />
<script src="js/common.js" type="text/javascript"></script>
<script src="js/main.js" type="text/javascript"></script>
<style type="text/css">
.sso-page{max-width:1080px;margin:0 auto;padding:16px 18px 28px;font-size:13px;color:#303133;}
.sso-page *{box-sizing:border-box;}
.sso-meta{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin:0 0 16px;}
.sso-meta-item{background:#fff;border:1px solid #e6e9ef;border-radius:8px;padding:11px 14px;min-height:62px;}
.sso-meta-item span{display:block;font-size:11px;color:#8a94a6;letter-spacing:.5px;margin-bottom:5px;}
.sso-meta-item code{font-family:Menlo,Consolas,monospace;font-size:12px;color:#2b3a5e;word-break:break-all;}
.sso-meta-item em{font-style:normal;font-size:13px;font-weight:600;}
.sso-ok{color:#0a7d32;}
.sso-bad{color:#c62828;}
.sso-btn-main{display:inline-block;height:34px;line-height:32px;padding:0 16px;border-radius:6px;border:1px solid transparent;font-size:13px;cursor:pointer;text-decoration:none;background:#3b82f6;border-color:#3b82f6;color:#fff;box-shadow:0 3px 10px rgba(59,130,246,.35);font-family:inherit;}
.sso-btn-main:hover{background:#2f6fe0;border-color:#2f6fe0;color:#fff;}
.sso-tabs{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 14px;padding:5px;background:#eef1f6;border-radius:8px;}
.sso-tabs a{padding:6px 14px;border-radius:6px;color:#5b6475;text-decoration:none;font-size:12px;transition:all .2s;}
.sso-tabs a:hover{background:#fff;color:#2563eb;}
.sso-tabs a.active{background:#fff;color:#2563eb;font-weight:600;box-shadow:0 1px 4px rgba(0,0,0,.08);}
.sso-card{background:#fff;border:1px solid #e6e9ef;border-radius:10px;margin-bottom:16px;box-shadow:0 1px 3px rgba(16,24,40,.04);overflow:hidden;scroll-margin-top:12px;}
.sso-card-head{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:13px 18px;border-bottom:1px solid #eef1f6;background:#fbfcfe;}
.sso-card-title{display:flex;align-items:center;gap:11px;}
.sso-ico{width:32px;height:32px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:13px;color:#fff;font-weight:600;flex-shrink:0;background:linear-gradient(135deg,#64748b,#94a3b8);}
.sso-ico svg{width:17px;height:17px;display:block;}
.sso-ico .sso-glyph{font-size:11px;}
.sso-ico-wechat{background:linear-gradient(135deg,#07c160,#3ddc84);}
.sso-ico-qq{background:linear-gradient(135deg,#12b7f5,#5fd0ff);}
.sso-ico-weibo{background:linear-gradient(135deg,#e6162d,#ff5a6e);}
.sso-ico-douyin{background:linear-gradient(135deg,#161823,#3a3d4d);}
.sso-ico-alipay{background:linear-gradient(135deg,#1677ff,#3b9cff);}
.sso-ico-google{background:linear-gradient(135deg,#4285f4,#34a853);}
.sso-ico-apple{background:linear-gradient(135deg,#111,#444);}
.sso-card-title h2{margin:0;font-size:14px;font-weight:600;color:#1f2a44;}
.sso-card-title p{margin:3px 0 0;font-size:11px;color:#8a94a6;}
.sso-card-body{padding:4px 18px 14px;}
.sso-field{display:grid;grid-template-columns:150px 1fr;gap:12px;align-items:start;padding:12px 0;border-bottom:1px dashed #eef1f6;}
.sso-field:last-child{border-bottom:none;padding-bottom:4px;}
.sso-field > label{padding-top:8px;text-align:right;color:#5b6475;font-size:12px;}
.sso-control{min-width:0;}
.sso-input{width:100%;max-width:460px;height:34px;line-height:32px;padding:0 10px;border:1px solid #d8dee8;border-radius:6px;background:#fff;font-size:13px;color:#303133;font-family:inherit;transition:border-color .2s,box-shadow .2s;}
.sso-input:focus{outline:none;border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,.14);}
.sso-input[readonly]{background:#f6f8fb;color:#5b6475;}
.sso-input.sso-small{max-width:150px;}
.sso-input.sso-mono{font-family:Menlo,Consolas,monospace;font-size:12px;}
.sso-textarea{width:100%;max-width:560px;height:92px;padding:8px 10px;border:1px solid #d8dee8;border-radius:6px;font-family:Menlo,Consolas,monospace;font-size:12px;line-height:18px;resize:vertical;color:#303133;}
.sso-textarea:focus{outline:none;border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,.14);}
.sso-note{margin-top:5px;font-size:11px;line-height:18px;color:#8a94a6;}
.sso-note code{font-family:Menlo,Consolas,monospace;color:#5b6475;}
.sso-seg{display:inline-flex;padding:3px;background:#eef1f6;border-radius:7px;}
.sso-seg label{cursor:pointer;position:relative;}
.sso-seg input{position:absolute;opacity:0;width:0;height:0;}
.sso-seg span{display:block;padding:5px 16px;border-radius:5px;font-size:12px;color:#6b7280;transition:all .18s;}
.sso-seg-on input:checked + span{background:#e7f8ee;color:#0a7d32;box-shadow:inset 0 0 0 1px #b7ebc8;font-weight:600;}
.sso-seg-off input:checked + span{background:#fff;color:#c62828;box-shadow:inset 0 0 0 1px #f0c4c4;font-weight:600;}
.sso-secret,.sso-copybox{display:flex;gap:8px;max-width:460px;}
.sso-secret .sso-input,.sso-copybox .sso-input{flex:1;min-width:0;}
.sso-eye,.sso-copy{height:34px;padding:0 12px;border:1px solid #d8dee8;background:#f8fafc;border-radius:6px;font-size:12px;color:#5b6475;cursor:pointer;white-space:nowrap;font-family:inherit;transition:all .2s;}
.sso-eye:hover,.sso-copy:hover{border-color:#3b82f6;color:#2563eb;background:#f0f6ff;}
.sso-select{height:34px;padding:0 8px;border:1px solid #d8dee8;border-radius:6px;background:#fff;font-size:13px;color:#303133;min-width:220px;}
.sso-error{background:#fff1f0;border:1px solid #ffccc7;color:#a8071a;padding:11px 16px;border-radius:8px;margin:0 0 14px;font-size:12px;line-height:22px;}
.sso-error strong{display:block;margin-bottom:2px;}
.sso-savebar{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:18px;padding:12px 18px;background:#fff;border:1px solid #e6e9ef;border-radius:10px;}
.sso-savebar span{font-size:12px;color:#8a94a6;}
@media (max-width:900px){.sso-meta{grid-template-columns:repeat(2,1fr);}}
@media (max-width:640px){
  .sso-page{padding:10px 10px 20px;}
  .sso-meta{grid-template-columns:1fr;}
  .sso-field{grid-template-columns:1fr;gap:6px;}
  .sso-field > label{text-align:left;padding-top:0;}
  .sso-input,.sso-textarea,.sso-secret,.sso-copybox{max-width:100%;}
  .sso-tabs a{padding:6px 10px;}
}
</style>
</head>
<body>
<script type="text/JavaScript">if(parent && parent.$ && parent.$('admincpnav')) parent.$('admincpnav').innerHTML='后台首页&nbsp;&raquo;&nbsp;系统&nbsp;&raquo;&nbsp;SSO三方登录';</script>
<div class="r_main">
<div class="r_content">
<div class="r_content_1">
<div class="sso-page">

    <div class="sso-meta">
        <div class="sso-meta-item">
            <span>配置文件</span>
            <code>data/admin/sso.php</code>
        </div>
        <div class="sso-meta-item">
            <span>写入权限</span>
            <em class="<?php echo $configWritable ? 'sso-ok' : 'sso-bad'; ?>"><?php echo $configWritable ? '可读写' : '不可写'; ?></em>
        </div>
        <div class="sso-meta-item">
            <span>已启用渠道</span>
            <em class="<?php echo $enabledCount > 0 ? 'sso-ok' : 'sso-bad'; ?>"><?php echo $enabledCount; ?> / 7</em>
        </div>
        <div class="sso-meta-item">
            <span>回调基础地址</span>
            <code><?php echo sso_html($baseUrl); ?></code>
        </div>
    </div>

    <nav class="sso-tabs">
        <a href="#sso-common" class="active">通用设置</a>
        <a href="#sso-wechat">微信</a>
        <a href="#sso-qq">QQ</a>
        <a href="#sso-weibo">微博</a>
        <a href="#sso-douyin">抖音</a>
        <a href="#sso-alipay">支付宝</a>
        <a href="#sso-google">谷歌</a>
        <a href="#sso-apple">苹果</a>
    </nav>

    <form id="ssoForm" action="admin_sso.php?action=save" method="post" autocomplete="off">
    <?php echo admin_csrf_field(); ?>

    <?php if (!empty($errors)) { ?>
    <div class="sso-error">
        <strong>保存失败，请检查以下问题：</strong>
        <?php foreach ($errors as $err) { echo '· ' . sso_html($err) . '<br />'; } ?>
    </div>
    <?php } ?>

    <section class="sso-card" id="sso-common">
        <?php echo sso_admin_card_head('<span class="sso-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.07 0l2.12-2.12a5 5 0 0 0-7.07-7.07L10.7 5.23"/><path d="M14 11a5 5 0 0 0-7.07 0L4.81 13.12a5 5 0 0 0 7.07 7.07l1.41-1.41"/></svg></span>', '通用设置', '自动注册、会员组与跳转规则'); ?>
        <div class="sso-card-body">
            <div class="sso-field">
                <label>SSO 总开关</label>
                <div class="sso-control">
                    <?php echo sso_admin_switch('sso_enable', $config['sso_enable']); ?>
                    <div class="sso-note">关闭后前台隐藏全部三方登录按钮，并隐藏用户中心「账号绑定」入口；各渠道的单独开关保持不变。</div>
                </div>
            </div>
            <div class="sso-field">
                <label>回调基础地址</label>
                <div class="sso-control">
                    <?php echo sso_admin_input('sso_base', $config['sso_base'], 'text', 'placeholder="留空自动识别当前域名" maxlength="200"'); ?>
                    <div class="sso-note">站点部署在反向代理/CDN 后识别错误时填写，例如 <code>https://www.example.com</code>。修改后各渠道回调地址会同步变化，需到开放平台同步更新。</div>
                </div>
            </div>
            <div class="sso-field">
                <label>自动注册会员</label>
                <div class="sso-control">
                    <?php echo sso_admin_switch('sso_auto_register', $config['sso_auto_register']); ?>
                    <div class="sso-note">开启后，未绑定过会员的三方账号首次登录会自动创建会员；关闭后只能由已登录会员在回调时绑定。</div>
                </div>
            </div>
            <div class="sso-field">
                <label>默认会员组</label>
                <div class="sso-control">
                    <select name="sso_default_gid" class="sso-select"><?php echo $groupOptions; ?></select>
                    <div class="sso-note">自动注册会员时使用该会员组。</div>
                </div>
            </div>
            <div class="sso-field">
                <label>自动用户名前缀</label>
                <div class="sso-control">
                    <?php echo sso_admin_input('sso_username_prefix', $config['sso_username_prefix'], 'text', 'maxlength="6" class="sso-input sso-small"'); ?>
                    <div class="sso-note">仅支持字母、数字、下划线，最多 6 位，后面拼接 8 位随机串。</div>
                </div>
            </div>
            <div class="sso-field">
                <label>登录后跳转</label>
                <div class="sso-control">
                    <select name="sso_redirect" class="sso-select">
                        <option value="member"<?php echo $config['sso_redirect'] === 'member' ? ' selected' : ''; ?>>会员中心</option>
                        <option value="referer"<?php echo $config['sso_redirect'] === 'referer' ? ' selected' : ''; ?>>回到发起页（仅站内）</option>
                        <option value="custom"<?php echo $config['sso_redirect'] === 'custom' ? ' selected' : ''; ?>>自定义地址</option>
                    </select>
                    <div style="margin-top:8px;"><?php echo sso_admin_input('sso_redirect_custom', $config['sso_redirect_custom'], 'text', 'placeholder="https://www.example.com/member/index.php" maxlength="200"'); ?></div>
                </div>
            </div>
            <div class="sso-field">
                <label>同步头像昵称</label>
                <div class="sso-control">
                    <?php echo sso_admin_switch('sso_sync_profile', $config['sso_sync_profile']); ?>
                    <div class="sso-note">自动注册时把三方头像作为会员头像（会员头像为空时）。昵称保存在绑定记录中。</div>
                </div>
            </div>
            <div class="sso-field">
                <label>允许已登录会员绑定</label>
                <div class="sso-control">
                    <?php echo sso_admin_switch('sso_allow_bind', $config['sso_allow_bind']); ?>
                    <div class="sso-note">已登录会员点击三方登录时，把当前三方账号绑定到该会员。</div>
                </div>
            </div>
        </div>
    </section>

    <section class="sso-card" id="sso-wechat">
        <?php echo sso_admin_card_head('<span class="sso-ico sso-ico-wechat">' . sso_provider_icon('wechat') . '</span>', '微信登录', '开放平台网站应用扫码 / 公众号网页授权', sso_admin_switch('wechat_enable', $config['wechat_enable'])); ?>
        <div class="sso-card-body">
            <div class="sso-field">
                <label>APPID</label>
                <div class="sso-control"><?php echo sso_admin_input('wechat_appid', $config['wechat_appid'], 'text', 'maxlength="64"'); ?></div>
            </div>
            <div class="sso-field">
                <label>AppSecret</label>
                <div class="sso-control"><?php echo sso_admin_secret('wechat_secret', $config['wechat_secret'], '公众号 / 网站应用 AppSecret'); ?></div>
            </div>
            <div class="sso-field">
                <label>授权范围</label>
                <div class="sso-control">
                    <select name="wechat_scope" class="sso-select">
                        <option value="snsapi_login"<?php echo $config['wechat_scope'] === 'snsapi_login' ? ' selected' : ''; ?>>snsapi_login（PC 扫码）</option>
                        <option value="snsapi_userinfo"<?php echo $config['wechat_scope'] === 'snsapi_userinfo' ? ' selected' : ''; ?>>snsapi_userinfo（公众号内）</option>
                    </select>
                    <div class="sso-note">PC 扫码需开放平台「网站应用」；公众号内网页授权使用 snsapi_userinfo。</div>
                </div>
            </div>
            <div class="sso-field">
                <label>回调地址</label>
                <div class="sso-control"><?php echo sso_admin_copy(sso_callback_url('wechat')); ?>
                    <div class="sso-note">填入开放平台「授权回调域」（不带协议与路径）或公众号「网页授权域名」。</div>
                </div>
            </div>
        </div>
    </section>

    <section class="sso-card" id="sso-qq">
        <?php echo sso_admin_card_head('<span class="sso-ico sso-ico-qq">' . sso_provider_icon('qq') . '</span>', 'QQ 登录', 'QQ 互联网站应用', sso_admin_switch('qq_enable', $config['qq_enable'])); ?>
        <div class="sso-card-body">
            <div class="sso-field">
                <label>APP ID</label>
                <div class="sso-control"><?php echo sso_admin_input('qq_appid', $config['qq_appid'], 'text', 'maxlength="64"'); ?></div>
            </div>
            <div class="sso-field">
                <label>APP Key</label>
                <div class="sso-control"><?php echo sso_admin_secret('qq_appkey', $config['qq_appkey'], 'QQ 互联 APP Key'); ?></div>
            </div>
            <div class="sso-field">
                <label>回调地址</label>
                <div class="sso-control"><?php echo sso_admin_copy(sso_callback_url('qq')); ?></div>
            </div>
        </div>
    </section>

    <section class="sso-card" id="sso-weibo">
        <?php echo sso_admin_card_head('<span class="sso-ico sso-ico-weibo">' . sso_provider_icon('weibo') . '</span>', '微博登录', '微博开放平台网站接入', sso_admin_switch('weibo_enable', $config['weibo_enable'])); ?>
        <div class="sso-card-body">
            <div class="sso-field">
                <label>App Key</label>
                <div class="sso-control"><?php echo sso_admin_input('weibo_appkey', $config['weibo_appkey'], 'text', 'maxlength="64"'); ?></div>
            </div>
            <div class="sso-field">
                <label>App Secret</label>
                <div class="sso-control"><?php echo sso_admin_secret('weibo_appsecret', $config['weibo_appsecret'], '微博开放平台 App Secret'); ?></div>
            </div>
            <div class="sso-field">
                <label>回调地址</label>
                <div class="sso-control"><?php echo sso_admin_copy(sso_callback_url('weibo')); ?></div>
            </div>
        </div>
    </section>

    <section class="sso-card" id="sso-douyin">
        <?php echo sso_admin_card_head('<span class="sso-ico sso-ico-douyin">' . sso_provider_icon('douyin') . '</span>', '抖音登录', '抖音开放平台网站应用', sso_admin_switch('douyin_enable', $config['douyin_enable'])); ?>
        <div class="sso-card-body">
            <div class="sso-field">
                <label>Client Key</label>
                <div class="sso-control"><?php echo sso_admin_input('douyin_client_key', $config['douyin_client_key'], 'text', 'maxlength="64"'); ?></div>
            </div>
            <div class="sso-field">
                <label>Client Secret</label>
                <div class="sso-control"><?php echo sso_admin_secret('douyin_client_secret', $config['douyin_client_secret'], '抖音开放平台 Client Secret'); ?></div>
            </div>
            <div class="sso-field">
                <label>回调地址</label>
                <div class="sso-control"><?php echo sso_admin_copy(sso_callback_url('douyin')); ?></div>
            </div>
        </div>
    </section>

    <section class="sso-card" id="sso-alipay">
        <?php echo sso_admin_card_head('<span class="sso-ico sso-ico-alipay">' . sso_provider_icon('alipay') . '</span>', '支付宝登录', '支付宝开放平台「获取会员信息」', sso_admin_switch('alipay_enable', $config['alipay_enable'])); ?>
        <div class="sso-card-body">
            <div class="sso-field">
                <label>APPID</label>
                <div class="sso-control"><?php echo sso_admin_input('alipay_appid', $config['alipay_appid'], 'text', 'maxlength="32"'); ?></div>
            </div>
            <div class="sso-field">
                <label>应用私钥</label>
                <div class="sso-control">
                    <textarea name="alipay_private_key" class="sso-textarea" placeholder="支持 PKCS8/PKCS1，可粘贴纯 Base64 或完整 PEM"><?php echo sso_html($config['alipay_private_key']); ?></textarea>
                    <div class="sso-note">仅保存在服务器配置文件中，不会写入日志。</div>
                </div>
            </div>
            <div class="sso-field">
                <label>支付宝公钥</label>
                <div class="sso-control">
                    <textarea name="alipay_public_key" class="sso-textarea" placeholder="支付宝公钥或支付宝公钥证书"><?php echo sso_html($config['alipay_public_key']); ?></textarea>
                </div>
            </div>
            <div class="sso-field">
                <label>网关地址</label>
                <div class="sso-control">
                    <?php echo sso_admin_input('alipay_gateway', $config['alipay_gateway'], 'text', 'maxlength="200"'); ?>
                    <div class="sso-note">正式环境：<code>https://openapi.alipay.com/gateway.do</code>，需签约「获取会员信息」。</div>
                </div>
            </div>
            <div class="sso-field">
                <label>回调地址</label>
                <div class="sso-control"><?php echo sso_admin_copy(sso_callback_url('alipay')); ?></div>
            </div>
        </div>
    </section>

    <section class="sso-card" id="sso-google">
        <?php echo sso_admin_card_head('<span class="sso-ico sso-ico-google">' . sso_provider_icon('google') . '</span>', '谷歌登录', 'Google OAuth 2.0', sso_admin_switch('google_enable', $config['google_enable'])); ?>
        <div class="sso-card-body">
            <div class="sso-field">
                <label>Client ID</label>
                <div class="sso-control"><?php echo sso_admin_input('google_client_id', $config['google_client_id'], 'text', 'maxlength="200"'); ?></div>
            </div>
            <div class="sso-field">
                <label>Client Secret</label>
                <div class="sso-control"><?php echo sso_admin_secret('google_client_secret', $config['google_client_secret'], 'Google OAuth Client Secret'); ?></div>
            </div>
            <div class="sso-field">
                <label>回调地址</label>
                <div class="sso-control"><?php echo sso_admin_copy(sso_callback_url('google')); ?>
                    <div class="sso-note">需在 Google Cloud Console 的 OAuth 凭据中添加为「已获授权的重定向 URI」。</div>
                </div>
            </div>
        </div>
    </section>

    <section class="sso-card" id="sso-apple">
        <?php echo sso_admin_card_head('<span class="sso-ico sso-ico-apple">' . sso_provider_icon('apple') . '</span>', '苹果登录', 'Sign in with Apple（需 HTTPS）', sso_admin_switch('apple_enable', $config['apple_enable'])); ?>
        <div class="sso-card-body">
            <div class="sso-field">
                <label>Service ID</label>
                <div class="sso-control"><?php echo sso_admin_input('apple_client_id', $config['apple_client_id'], 'text', 'maxlength="200" placeholder="例如 com.example.web"'); ?></div>
            </div>
            <div class="sso-field">
                <label>Team ID</label>
                <div class="sso-control"><?php echo sso_admin_input('apple_team_id', $config['apple_team_id'], 'text', 'maxlength="32"'); ?></div>
            </div>
            <div class="sso-field">
                <label>Key ID</label>
                <div class="sso-control"><?php echo sso_admin_input('apple_key_id', $config['apple_key_id'], 'text', 'maxlength="32"'); ?></div>
            </div>
            <div class="sso-field">
                <label>私钥（.p8）</label>
                <div class="sso-control">
                    <textarea name="apple_private_key" class="sso-textarea" placeholder="-----BEGIN PRIVATE KEY----- ... -----END PRIVATE KEY-----"><?php echo sso_html($config['apple_private_key']); ?></textarea>
                    <div class="sso-note">在 Apple Developer 中创建 Sign in with Apple 的 Key 并下载 .p8 文件，粘贴完整内容。</div>
                </div>
            </div>
            <div class="sso-field">
                <label>回调地址</label>
                <div class="sso-control"><?php echo sso_admin_copy(sso_callback_url('apple')); ?>
                    <div class="sso-note">需在 Apple Developer 的 Service ID 中配置 Return URL，且必须为 HTTPS 域名。</div>
                </div>
            </div>
        </div>
    </section>

    <div class="sso-savebar">
        <span>配置保存至 data/admin/sso.php，保存后立即生效。</span>
        <div>
            <button type="submit" class="sso-btn-main">保存配置</button>
        </div>
    </div>

    </form>

</div>
</div>
</div>
</div>
<script type="text/javascript">
(function(){
    var page = document.querySelector('.sso-page');
    if (!page) { return; }

    function copyText(text, btn){
        function done(){
            var old = btn.innerHTML;
            btn.innerHTML = '已复制';
            setTimeout(function(){ btn.innerHTML = old; }, 1500);
        }
        function fallback(){
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            try { document.execCommand('copy'); done(); } catch (e) {}
            document.body.removeChild(ta);
        }
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done, fallback);
        } else {
            fallback();
        }
    }

    var tabs = page.querySelectorAll('.sso-tabs a');
    var cards = page.querySelectorAll('.sso-card');

    function showTab(hash){
        var target = (hash || '').replace(/^#/, '');
        var matched = false;
        for (var i = 0; i < cards.length; i++) {
            if (cards[i].id === target) { matched = true; break; }
        }
        if (!matched && cards.length) { target = cards[0].id; }
        for (var i = 0; i < tabs.length; i++) {
            tabs[i].className = tabs[i].getAttribute('href') === '#' + target ? 'active' : '';
        }
        for (var i = 0; i < cards.length; i++) {
            cards[i].style.display = cards[i].id === target ? '' : 'none';
        }
    }

    showTab(tabs.length ? tabs[0].getAttribute('href') : '');

    page.onclick = function(e){
        var t = e.target || e.srcElement;
        if (t.className && (' ' + t.className + ' ').indexOf(' sso-copy ') >= 0) {
            copyText(t.getAttribute('data-copy') || '', t);
            return;
        }
        if (t.className && (' ' + t.className + ' ').indexOf(' sso-eye ') >= 0) {
            var input = document.getElementById(t.getAttribute('data-target'));
            if (input) {
                var show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                t.innerHTML = show ? '隐藏' : '显示';
            }
            return;
        }
        for (var i = 0; i < tabs.length; i++) {
            if (tabs[i] === t) {
                e.preventDefault();
                showTab(tabs[i].getAttribute('href'));
                return;
            }
        }
    };
})();
</script>
<?php viewFoot(); ?>
</body>
</html>

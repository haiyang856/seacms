<?php
/**
 * 用户中心 - 账号绑定
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}
require_once(sea_ROOT . '/include/sso/config.php');

if (!sso_master_enabled()) {
    ShowMsg('账号绑定功能未开启', 'index.php');
    exit();
}

$providerMap = sso_provider_map();

// 解绑
if ($member_action == 'unbind') {
    member_csrf_check();
    $provider = isset($_POST['provider']) && is_string($_POST['provider']) ? strtolower(trim($_POST['provider'])) : '';
    if (!isset($providerMap[$provider])) {
        ShowMsg('不支持的登录渠道', 'index.php?action=oauthbind');
        exit();
    }
    $providerEsc = $dsql->realescape($provider);
    $dsql->ExecuteNoneQuery("DELETE FROM sea_member_oauth WHERE uid=$uid AND provider='$providerEsc'");
    ShowMsg('已解除绑定', 'index.php?action=oauthbind');
    exit();
}

$rows = array();
$boundCount = 0;
foreach (sso_enabled_providers() as $provider => $meta) {
    $providerEsc = $dsql->realescape($provider);
    $bind = $dsql->GetOne("SELECT * FROM sea_member_oauth WHERE uid=$uid AND provider='$providerEsc' ORDER BY id ASC LIMIT 1");
    $isBound = is_array($bind);
    if ($isBound) {
        $boundCount++;
    }
    $rows[] = array(
        'provider'  => member_e($provider),
        'name'      => member_e($meta['name']),
        'bound'     => $isBound ? '1' : '0',
        'boundtext' => $isBound ? '已绑定' : '未绑定',
        'nickname'  => $isBound ? member_e($bind['nickname']) : '—',
        'time'      => $isBound ? MyDate('', intval($bind['addtime'])) : '—',
        'bindurl'   => member_e(sso_entry_url($provider) . '&bind=1'),
    );
}

$memberTpl->setLoop('bindlist', $rows);
member_set('boundcount', $boundCount);
member_set('providercount', count($rows));

member_render('oauthbind.html');

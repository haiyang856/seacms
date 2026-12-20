<?php
require_once __DIR__.'/../include/session_runtime.php'; sea_front_session_start();
require_once(dirname(__DIR__)."/include/common.php");
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST' || !sea_form_csrf_check('logout')) {
    http_response_code(405);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>确认退出</title><form method="post" action="exit.php">';
    echo sea_form_csrf_field('logout');
    echo '<button type="submit">确认退出登录</button></form> <a href="index.php">返回会员中心</a>';
    exit;
}
sea_member_auth_revoke();
sea_member_auth_clear_logout_pending();
sea_member_session_destroy();
//生成同步退出的代码
ShowMsg("您已退出登录！","../index.php",0,3000);
?>
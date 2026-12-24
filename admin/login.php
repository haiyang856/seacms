<?php 
//彻底禁止蜘蛛抓取
if(preg_match("/(googlebot|baiduspider|sogou|360spider|bingbot|Yahoo|spider|bot)/i", $_SERVER['HTTP_USER_AGENT']))
{header('HTTP/1.1 403 Forbidden'); header("status: 403 Forbidden");}

// 后台目录安全检测（AJAX 登录请求跳过）
$__isAjaxLogin = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
    && strtolower(trim((string)$_SERVER['HTTP_X_REQUESTED_WITH'])) === 'xmlhttprequest';
if (!$__isAjaxLogin) {
    $__adminDirName = basename(str_replace('\\', '/', dirname(__FILE__)));
    $__forbiddenKeywords = array('admin', 'login', 'panel', 'backup', 'denglu', 'guanli', 'houtai', 'manage', 'system', 'xitong', 'backend', 'console', 'control', 'houduan', 'dashboard');
    $__adminDirLower = strtolower($__adminDirName);
    $__lenTooShort = strlen($__adminDirName) < 8;
    $__matchedKeywords = array();
    foreach ($__forbiddenKeywords as $__kw) {
        if (strpos($__adminDirLower, $__kw) !== false) {
            $__matchedKeywords[] = $__kw;
        }
    }
    if ($__lenTooShort || !empty($__matchedKeywords)) {
        if (!headers_sent()) {
            http_response_code(403);
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
        }
        if ($__lenTooShort && !empty($__matchedKeywords)) {
            $__reason = '目录名长度不足 8 位 + 包含禁用关键词';
        } elseif ($__lenTooShort) {
            $__reason = '目录名长度不足 8 位';
        } else {
            $__reason = '包含禁用关键词';
        }
        $__matchedText = !empty($__matchedKeywords) ? implode('、', $__matchedKeywords) : '无';
        $__dirLen = strlen($__adminDirName);
        $__lenOk = !$__lenTooShort;
        $__kwOk = empty($__matchedKeywords);
        $__lenClass = $__lenOk ? 'rule-ok' : 'rule-bad';
        $__kwClass = $__kwOk ? 'rule-ok' : 'rule-bad';
        $__lenMark = $__lenOk ? '<span class="mark mark-ok">&#10003;</span>' : '<span class="mark mark-bad">&#10005;</span>';
        $__kwMark = $__kwOk ? '<span class="mark mark-ok">&#10003;</span>' : '<span class="mark mark-bad">&#10005;</span>';
        $__kwHtml = '';
        foreach ($__forbiddenKeywords as $__kw) {
            $__hit = in_array($__kw, $__matchedKeywords, true);
            $__kwHtml .= '<span class="kw' . ($__hit ? ' kw-hit' : '') . '">' . htmlspecialchars($__kw, ENT_QUOTES, 'UTF-8') . '</span>';
        }
        $__html = <<<HTML
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>访问已禁止</title>
<style>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:14px;background:linear-gradient(135deg,#0f172a 0%,#1e293b 55%,#334155 100%);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Hiragino Sans GB","Microsoft YaHei",sans-serif;color:#1f2937}
.card{width:100%;max-width:460px;background:#fff;border-radius:14px;overflow:hidden;box-shadow:0 18px 50px rgba(0,0,0,.35)}
.head{display:flex;align-items:center;gap:12px;padding:16px 18px;background:linear-gradient(135deg,#dc2626,#ea580c);color:#fff}
.icon{flex:0 0 38px;width:38px;height:38px;border-radius:50%;background:rgba(255,255,255,.18);display:flex;align-items:center;justify-content:center}
.icon svg{width:21px;height:21px}
.head h1{margin:0;font-size:16px;line-height:1.45;font-weight:700;letter-spacing:.3px}
.body{padding:14px 18px 16px}
.section{margin-bottom:12px}
.label{margin:0 0 6px;font-size:12px;font-weight:700;color:#64748b;letter-spacing:.3px}
.rules{margin:0;padding:8px 10px;list-style:none;background:#f8fafc;border:1px solid #e2e8f0;border-radius:9px;font-size:12px;line-height:1.7;color:#334155}
.rules li{display:flex;align-items:center;gap:6px;padding-left:1px}
.rule-ok{color:#15803d}
.rule-bad{color:#b91c1c}
.mark{display:inline-flex;align-items:center;justify-content:center;width:15px;height:15px;border-radius:50%;font-size:10px;font-weight:700;color:#fff;flex:0 0 15px;line-height:1}
.mark-ok{background:#16a34a}
.mark-bad{background:#dc2626}
.info-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:6px}
.info-box{background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:6px 8px}
.info-box .k{font-size:11px;color:#6b7280;margin-bottom:2px}
.info-box .v{font-size:12px;font-weight:600;color:#111827;word-break:break-all}
.info-box .v.danger{color:#dc2626}
.hint{margin:0 0 6px;font-size:11px;line-height:1.6;color:#64748b}
.kw-wrap{display:flex;flex-wrap:wrap;gap:5px}
.kw{display:inline-block;padding:2px 7px;border-radius:999px;background:#f1f5f9;color:#475569;font-size:11px;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}
.kw-hit{background:#fee2e2;color:#b91c1c;border:1px solid #fecaca;font-weight:700}
.tips{border-top:1px solid #e5e7eb;padding-top:10px;font-size:11px;line-height:1.7;color:#64748b}
.tips p{margin:0}
.tips .strong{color:#dc2626;font-weight:700}
</style>
</head>
<body>
<div class="card">
  <div class="head">
    <div class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 2.8 19.2A1.5 1.5 0 0 0 4.1 21.5h15.8a1.5 1.5 0 0 0 1.3-2.3L12 3z"/><path d="M12 9v4.5"/><path d="M12 17.5h.01"/></svg></div>
    <h1>安全无价 · 当前目录名禁止使用</h1>
  </div>
  <div class="body">
    <div class="section">
      <p class="label">修改规则</p>
      <ul class="rules">
        <li class="{$__lenClass}">{$__lenMark}<span>后台目录名长度不小于 8 位</span></li>
        <li class="{$__kwClass}">{$__kwMark}<span>不含禁用的关键词</span></li>
      </ul>
      <p class="hint" style="margin-top:10px">判定方式：目录名长度小于 8 位，或包含任一禁用关键词。</p>
    </div>
    <div class="section">
      <p class="label">禁用关键词</p>
      <div class="kw-wrap">{$__kwHtml}</div>
    </div>
  </div>
</div>
</body>
</html>
HTML;
        exit($__html);
    }
}

require_once(dirname(__FILE__).'/../include/common.php');
require_once(sea_INC."/check.admin.php");
if(empty($dopost))
{
	$dopost = '';
}
// 兼容未携带 dopost 隐藏域的表单提交
if($dopost=='' && isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD']==='POST'
	&& (isset($_POST['userid']) || isset($_POST['pwd'])))
{
	$dopost = 'login';
}
$hashstr=md5($cfg_dbpwd.$cfg_dbname.$cfg_dbuser); //构造session安全码
//检测安装目录安全性
if( is_dir(dirname(__FILE__).'/../install') )
{
	if(!file_exists(dirname(__FILE__).'/../install/install_lock.txt') )
	{
  	$fp = fopen(dirname(__FILE__).'/../install/install_lock.txt', 'w') or die('安装目录无写入权限，无法进行写入锁定文件，请安装完毕删除安装目录！');
  	fwrite($fp,'ok');
  	fclose($fp);
	}
}


//ip检测（统一使用 GetIP，支持 IPv6 与可信代理）
$uip = GetIP();
require_once("../data/admin/ip.php");
if($v=="1" AND !sea_ip_list_matches($uip,$ip)){die('IP address is forbidden access');}

function isAjaxRequest() {
    return isset($_SERVER['HTTP_X_REQUESTED_WITH']) && 
           strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}

function ajaxReturn($code, $msg, $data = null) {
    header('Content-Type: application/json; charset=utf-8');
    $result = array(
        'code' => $code,
        'msg' => $msg
    );
    if($data !== null) {
        $result['data'] = $data;
    }
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
    exit();
}

//登录检测
$admindirs = explode('/',str_replace("\\",'/',dirname(__FILE__)));
$admindir = $admindirs[count($admindirs)-1];
$v=file_get_contents("../data/admin/adminvcode.txt");
$adminFailKey = strtolower(trim(isset($userid) ? (string)$userid : '')) . '|' . GetIP();

if($dopost=='login' AND $v==1)
{
		$validate = empty($validate) ? '' : strtolower(trim($validate));
		$svali = strtolower(GetCkVdValue());
		
			if($validate=='' || $validate != $svali)
			{
				ResetVdValue();

				if(isAjaxRequest()) {
					ajaxReturn(0, '验证码不正确!');
				} else {
					ShowMsg('验证码不正确!','-1');
					exit();
				}

			}

	else
	{
		//登录失败频率限制：5次失败锁定15分钟
		if(sea_state_login_fail_locked($adminFailKey, 5, 900, 'admin'))
		{
			if(isAjaxRequest()) { ajaxReturn(0, '尝试次数过多，请15分钟后再试'); } else { ShowMsg('尝试次数过多，请15分钟后再试','-1'); exit(); }
		}
		$cuserLogin = new userLogin($admindir);
		if(!empty($userid) && !empty($pwd))
		{
			$res = $cuserLogin->checkUser($userid,$pwd);

			//success
			if($res==1)
			{
				sea_state_login_fail_clear($adminFailKey, 'admin');
				session_regenerate_id(true);
				$cuserLogin->keepUser();
				$_SESSION['hashstr']=$hashstr; sea_admin_auth_login_bind((int)$cuserLogin->userID);
				if(isAjaxRequest()) {
					$redirectUrl = !empty($gotopage) ? $gotopage : 'index.php';
					ajaxReturn(1, '成功登录，正在转向管理主页！', array('url' => $redirectUrl));
				} else {
					if(!empty($gotopage))
					{
						ShowMsg('成功登录，正在转向管理管理主页！',$gotopage);
						exit();
					}
					else
					{
						ShowMsg('成功登录，正在转向管理管理主页！',"index.php");
						exit();
					}
				}
			}

			//error
			else if($res==-1)
			{
				sea_state_login_fail_add($adminFailKey, 900, 'admin');
				if(isAjaxRequest()) {
					ajaxReturn(0, '用户名不存在!');
				} else {
					ShowMsg('你的用户名不存在!','-1');
					exit();
				}
			}
			else
			{
				sea_state_login_fail_add($adminFailKey, 900, 'admin');
				if(isAjaxRequest()) {
					ajaxReturn(0, '密码错误!');
				} else {
					ShowMsg('你的密码错误!','-1');
					exit();
				}
			}
		}

		//password empty
		else
		{
			if(isAjaxRequest()) {
				ajaxReturn(0, '用户名和密码没填写完整!');
			} else {
				ShowMsg('用户和密码没填写完整!','-1');
				exit();
			}
		}
	}
}

if($dopost=='login' AND $v==0)
{
		//登录失败频率限制：5次失败锁定15分钟
		if(sea_state_login_fail_locked($adminFailKey, 5, 900, 'admin'))
		{
			if(isAjaxRequest()) { ajaxReturn(0, '尝试次数过多，请15分钟后再试'); } else { ShowMsg('尝试次数过多，请15分钟后再试','-1'); exit(); }
		}
		$cuserLogin = new userLogin($admindir);
		if(!empty($userid) && !empty($pwd))
		{
			$res = $cuserLogin->checkUser($userid,$pwd);

			//success
			if($res==1)
			{
				sea_state_login_fail_clear($adminFailKey, 'admin');
				session_regenerate_id(true);
				$cuserLogin->keepUser();
				$_SESSION['hashstr']=$hashstr; sea_admin_auth_login_bind((int)$cuserLogin->userID);
				if(isAjaxRequest()) {
					$redirectUrl = !empty($gotopage) ? $gotopage : 'index.php';
					ajaxReturn(1, '成功登录，正在转向管理主页！', array('url' => $redirectUrl));
				} else {
					if(!empty($gotopage))
					{
						ShowMsg('成功登录，正在转向管理管理主页！',$gotopage);
						exit();
					}
					else
					{
						ShowMsg('成功登录，正在转向管理管理主页！',"index.php");
						exit();
					}
				}
			}

			//error
			else if($res==-1)
			{
				sea_state_login_fail_add($adminFailKey, 900, 'admin');
				if(isAjaxRequest()) {
					ajaxReturn(0, '用户名不存在!');
				} else {
					ShowMsg('你的用户名不存在!','-1');
					exit();
				}
			}
			else
			{
				sea_state_login_fail_add($adminFailKey, 900, 'admin');
				if(isAjaxRequest()) {
					ajaxReturn(0, '密码错误!');
				} else {
					ShowMsg('你的密码错误!','-1');
					exit();
				}
			}
		}

		//password empty
		else
		{
			if(isAjaxRequest()) {
				ajaxReturn(0, '用户名和密码没填写完整!');
			} else {
				ShowMsg('用户和密码没填写完整!','-1');
				exit();
			}
		}

}
include('templets/login.htm');

?>
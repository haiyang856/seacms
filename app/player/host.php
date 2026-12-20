<?php
/**
 * App / TV 旧版 Web 播放器的同源宿主。
 * 播放上下文只通过当前 Session 中的短期票据传递，不接受 URL 任意指定模板或地址。
 */
require_once dirname(__DIR__) . '/php-bootstrap.php';

define('sea_INC', str_replace('\\', '/', dirname(__DIR__, 2) . '/include'));
define('sea_ROOT', str_replace('\\', '/', dirname(sea_INC)));

require_once sea_INC . '/member_session.php';
require_once sea_INC . '/player_rules.php';

sea_member_session_start();

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

function sea_player_host_fail($message)
{
    http_response_code(400);
    echo '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>无法加载播放器</title><style>body{margin:0;background:#08090c;color:#d7d7dc;font:14px/1.7 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:24px;box-sizing:border-box;text-align:center}.box{max-width:460px}.title{font-size:17px;color:#fff;margin-bottom:8px}</style></head><body><div class="box"><div class="title">无法加载播放器</div><div>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</div></div></body></html>';
    exit;
}

$ticket = isset($_GET['ticket']) && is_string($_GET['ticket']) ? trim($_GET['ticket']) : '';
if (!preg_match('/^[a-f0-9]{64}$/', $ticket)) {
    sea_player_host_fail('播放上下文无效，请返回重新进入播放页。');
}
$records = isset($_SESSION['sea_app_player_tickets']) && is_array($_SESSION['sea_app_player_tickets'])
    ? $_SESSION['sea_app_player_tickets']
    : array();
if (!isset($records[$ticket]) || !is_array($records[$ticket])) {
    sea_player_host_fail('播放上下文已失效，请返回重新进入播放页。');
}
$context = $records[$ticket];
$rawEpisodeUrl = (string)($context['now'] ?? '');
if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F<>"\']/', $rawEpisodeUrl)) {
    sea_player_host_fail('当前播放地址包含不安全字符，请切换其他线路。');
}
if (intval($context['expires_at'] ?? 0) < time()) {
    unset($_SESSION['sea_app_player_tickets'][$ticket]);
    sea_player_host_fail('播放上下文已过期，请返回重新进入播放页。');
}

$template = player_rules_clean_from($context['template'] ?? '');
if ($template === '' || player_rules_template_path($template) === null) {
    sea_player_host_fail('播放器模板不存在，请切换其他线路。');
}

$scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
$siteBase = rtrim(str_replace('\\', '/', dirname($scriptName, 3)), '/');
if ($siteBase === '/' || $siteBase === '.') {
    $siteBase = '';
}
$templateUrl = $siteBase . '/js/player/' . rawurlencode($template) . '.html';

$interfaces = isset($context['interfaces']) && is_array($context['interfaces']) ? $context['interfaces'] : array();
$jsInterfaces = array();
foreach (range('A', 'I') as $slot) {
    $row = isset($interfaces[$slot]) && is_array($interfaces[$slot]) ? $interfaces[$slot] : array();
    $jsInterfaces[$slot] = array(
        'name' => (string)($row['name'] ?? ''),
        'url' => (string)($row['url'] ?? '')
    );
}

$contextForJs = array(
    'now' => (string)($context['now'] ?? ''),
    'pn' => (string)($context['pn'] ?? $template),
    'vid' => intval($context['vid'] ?? 0),
    'vfrom' => intval($context['vfrom'] ?? 0),
    'vpart' => intval($context['vpart'] ?? 0),
    'next' => '',
    'prePage' => '',
    'nextPage' => '',
    'playerw' => '100%',
    'playerh' => '100%',
    'adsPage' => 'about:blank',
    'adsTime' => 0,
    'interfaces' => $jsInterfaces,
    'templateUrl' => $templateUrl
);
$json = json_encode($contextForJs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
if ($json === false) {
    sea_player_host_fail('播放地址包含无法识别的字符，请切换其他线路。');
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no">
<title>播放器</title>
<style>
  html,body{width:100%;height:100%;margin:0;padding:0;background:#000;overflow:hidden}
  #sea-template-frame{display:block;width:100%;height:100%;border:0;background:#000}
  #sea-host-loading{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:#a7a7b0;font:13px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;pointer-events:none}
  #sea-host-loading.is-hidden{display:none}
</style>
</head>
<body>
<div id="sea-host-loading">正在加载播放器…</div>
<iframe id="sea-template-frame" name="seaTemplateFrame" title="视频播放器"
  sandbox="allow-scripts allow-same-origin allow-forms allow-popups allow-popups-to-escape-sandbox"
  allow="autoplay; fullscreen; encrypted-media; picture-in-picture; clipboard-write"
  allowfullscreen webkitallowfullscreen mozallowfullscreen></iframe>
<script>
(function () {
  'use strict';
  var context = <?php echo $json; ?>;
  window.__SEA_APP_PLAYER_HOST__ = true;
  window.now = context.now;
  window.pn = context.pn;
  window.vid = context.vid;
  window.vfrom = context.vfrom;
  window.vpart = context.vpart;
  window.next = '';
  window.prePage = '';
  window.nextPage = '';
  window.playerw = context.playerw;
  window.playerh = context.playerh;
  window.adsPage = context.adsPage;
  window.adsTime = context.adsTime;
  ['A','B','C','D','E','F','G','H','I'].forEach(function (slot) {
    var item = context.interfaces[slot] || {};
    window['jx' + slot + 'name'] = item.name || '';
    window['jx' + slot + 'api'] = item.url || '';
  });

  var frame = document.getElementById('sea-template-frame');
  var loading = document.getElementById('sea-host-loading');
  var currentSlot = '';

  function postToApp(message) {
    try {
      if (window.parent && window.parent !== window) {
        window.parent.postMessage(Object.assign({ source: 'sea-player-host' }, message), '*');
      }
    } catch (error) { /* 跨域父页面无需通信 */ }
  }

  frame.addEventListener('load', function () {
    loading.classList.add('is-hidden');
    postToApp({ type: 'ready', template: context.templateUrl });
  });
  frame.src = context.templateUrl;

  window.addEventListener('message', function (event) {
    if (event.origin !== window.location.origin) return;
    if (event.source === frame.contentWindow) {
      var templateData = event.data;
      if (templateData && templateData.source === 'sea-template' && templateData.type === 'parser-ready' && /^[A-E]$/.test(templateData.slot || '')) {
        postToApp({ type: 'parser-changed', slot: templateData.slot, userInitiated: false });
      }
      return;
    }
    if (event.source !== window.parent) return;
    var data = event.data;
    if (!data || data.source !== 'sea-app-player') return;
    if (data.type === 'reload') {
      try { frame.contentWindow.location.reload(); } catch (error) { frame.src = context.templateUrl; }
      return;
    }
    if (data.type !== 'parser-select') return;
    var slot = String(data.slot || '').toUpperCase();
    if (!/^[A-E]$/.test(slot) || !window['jx' + slot + 'api']) return;
    try {
      var child = frame.contentWindow;
      if (!child || typeof child.seaAppSelectParser !== 'function') {
        postToApp({ type: 'error', message: '当前解析页面不支持切换接口' });
        return;
      }
      if (child.seaAppSelectParser(slot)) {
        currentSlot = slot;
        postToApp({ type: 'parser-changed', slot: slot });
      }
    } catch (error) {
      postToApp({ type: 'error', message: '解析接口切换失败，请重新加载' });
    }
  });

  postToApp({ type: 'host-ready' });
})();
</script>
</body>
</html>

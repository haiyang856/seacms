<?php
/**
 * 后台 - 对象存储配置与一键迁移
 */
header('Content-Type:text/html;charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
require_once(dirname(__FILE__) . "/config.php");
require_once(sea_INC . "/oss/bootstrap.php");
CheckPurview();

$action = isset($_REQUEST['action']) ? strtolower(trim($_REQUEST['action'])) : '';

function oss_json($data)
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** 从 POST 收集配置（保留未提交项） */
function oss_collect_config()
{
    $cfg = SeaStorageManager::loadConfig();
    $defaults = SeaStorageManager::defaultConfig();
    foreach ($defaults as $k => $v) {
        if ($k === 'enabled' || $k === 'sync_upload') {
            $cfg[$k] = isset($_POST[$k]) && $_POST[$k] == '1' ? '1' : '0';
        } elseif (isset($_POST[$k]) && is_scalar($_POST[$k])) {
            $cfg[$k] = trim((string)$_POST[$k]);
        }
    }
    return $cfg;
}

/** 将驱动返回的错误整理为可读提示，避免直接输出 XML / 内部 Key */
function oss_friendly_error($msg)
{
    $msg = trim((string)$msg);
    if ($msg === '') {
        return '连接失败，请检查配置';
    }
    $code = '';
    $text = '';
    if (preg_match('#<Code>\s*([^<]+?)\s*</Code>#i', $msg, $m)) {
        $code = $m[1];
    }
    if (preg_match('#<Message>\s*([^<]*?)\s*</Message>#i', $msg, $m2)) {
        $text = $m2[1];
    }
    $map = array(
        'InvalidAccessKeyId' => 'Access Key 不存在',
        'SignatureDoesNotMatch' => '签名不匹配，请检查 Secret Key',
        'AccessDenied' => '拒绝访问，请检查账号权限',
        'NoSuchBucket' => '存储桶不存在',
        'NoSuchKey' => '对象不存在',
        'RequestTimeTooSkewed' => '服务器时间与存储服务偏差过大',
    );
    if ($code !== '') {
        $detail = isset($map[$code]) ? $map[$code] : ($text !== '' ? $text : $code);
        return $code . '：' . $detail;
    }
    if (strpos($msg, '<') !== false) {
        $msg = trim(strip_tags($msg));
    }
    if (function_exists('mb_substr')) {
        $msg = mb_substr($msg, 0, 200, 'UTF-8');
    } else {
        $msg = substr($msg, 0, 200);
    }
    return $msg;
}

if ($action === 'save') {
    $cfg = oss_collect_config();
    $providers = SeaStorageManager::providerDefinitions();
    if (!isset($providers[$cfg['provider']])) {
        ShowMsg('未知的存储服务商', '-1');
        exit;
    }
    if (!SeaStorageManager::saveConfig($cfg)) {
        ShowMsg('配置写入失败，请检查 data 目录写权限', '-1');
        exit;
    }
    ShowMsg('对象存储配置已保存', 'admin_oss.php');
    exit;
}

if ($action === 'test') {
    $cfg = oss_collect_config();
    if (!SeaStorageManager::enabled($cfg)) {
        oss_json(array('ok' => false, 'message' => '当前未启用对象存储或选择的是本地存储'));
    }
    $driver = SeaStorageManager::create($cfg);
    if (!$driver) {
        oss_json(array('ok' => false, 'message' => '无法初始化存储驱动'));
    }
    $ok = $driver->testConnection();
    oss_json(array('ok' => (bool)$ok, 'message' => $ok ? '连接成功，读写权限正常' : oss_friendly_error($driver->lastError())));
}

if ($action === 'migrate_start') {
    $state = SeaOssMigrator::start($dsql);
    oss_json(array('ok' => true, 'state' => $state));
}

if ($action === 'migrate_run') {
    if (!SeaStorageManager::enabled()) {
        oss_json(array('ok' => false, 'message' => '请先配置并启用对象存储'));
    }
    $limit = isset($_POST['limit']) ? max(1, min(50, intval($_POST['limit']))) : 20;
    $res = SeaOssMigrator::runBatch($dsql, $limit);
    oss_json(array('ok' => true, 'state' => $res['state'], 'log' => $res['log']));
}

if ($action === 'migrate_retry') {
    if (!SeaStorageManager::enabled()) {
        oss_json(array('ok' => false, 'message' => '请先配置并启用对象存储'));
    }
    $limit = isset($_POST['limit']) ? max(1, min(50, intval($_POST['limit']))) : 10;
    $res = SeaOssMigrator::retryBatch($dsql, $limit);
    oss_json(array('ok' => true, 'retry' => $res));
}

if ($action === 'migrate_reset') {
    SeaOssMigrator::reset();
    oss_json(array('ok' => true));
}

if ($action === 'migrate_clear') {
    SeaOssMigrator::clearFailures();
    oss_json(array('ok' => true));
}

if ($action === 'logs') {
    oss_json(array(
        'ok' => true,
        'failures' => SeaOssMigrator::failures(100),
        'exceptions' => SeaOssMigrator::exceptionLog(100),
        'state' => SeaOssMigrator::state(),
    ));
}

$cfg = SeaStorageManager::loadConfig();
$providers = SeaStorageManager::providerDefinitions();
$fieldDefs = SeaStorageManager::fieldDefinitions();

// 计算每个字段被哪些服务商使用（用于前端联动显示）
$fieldProviders = array();
foreach ($providers as $pkey => $p) {
    foreach ($p['fields'] as $f) {
        if (!isset($fieldProviders[$f])) {
            $fieldProviders[$f] = array();
        }
        $fieldProviders[$f][] = $pkey;
    }
}
$state = SeaOssMigrator::state();
$migrateMode = ($action === 'migrate');
include(sea_ADMIN . '/templets/admin_oss.htm');

<?php
/**
 * 对象存储模块引导文件
 * 可在后台、会员中心、编辑器等任意入口安全引入
 */
if (!defined('sea_INC')) {
    define('sea_INC', str_replace('\\', '/', dirname(dirname(__FILE__))));
}
if (!defined('sea_ROOT')) {
    define('sea_ROOT', str_replace('\\', '/', dirname(sea_INC)));
}
if (!defined('sea_DATA')) {
    define('sea_DATA', sea_ROOT . '/data');
}

require_once dirname(__FILE__) . '/StorageInterface.php';
require_once dirname(__FILE__) . '/StorageBase.php';
require_once dirname(__FILE__) . '/StorageManager.php';
require_once dirname(__FILE__) . '/UploadService.php';
require_once dirname(__FILE__) . '/Uploader.php';
require_once dirname(__FILE__) . '/Migrator.php';

<?php
/**
 * App 入口统一运行设置。
 * 错误仅写入服务器日志，不直接输出到页面或 JSON 响应，避免破坏通讯协议。
 */
if (!defined('SEA_APP_BOOTSTRAP_LOADED')) {
    define('SEA_APP_BOOTSTRAP_LOADED', 1);

    @ini_set('display_errors', '0');
    @ini_set('display_startup_errors', '0');
    @ini_set('html_errors', '0');
    @ini_set('log_errors', '1');
    error_reporting(E_ALL);

    // App 接口只接收标量参数；数组参数直接置空，避免字符串转换警告或类型错误。
    foreach (['_GET', '_POST', '_REQUEST'] as $requestBag) {
        if (!isset($GLOBALS[$requestBag]) || !is_array($GLOBALS[$requestBag])) continue;
        foreach ($GLOBALS[$requestBag] as $key => $value) {
            if (is_array($value) || is_object($value)) $GLOBALS[$requestBag][$key] = '';
        }
    }

    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        // @ 抑制的语句不重复记录；CMS 后续降低 error_reporting 也不影响警告留痕。
        if (error_reporting() !== 0) {
            error_log(sprintf('[%s] %s in %s on line %d', 'App PHP', $message, $file, $line));
        }
        // 阻止标准处理器把警告文本打印到响应正文。
        return true;
    });
}

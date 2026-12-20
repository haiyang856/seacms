<?php
if (!defined('sea_INC')) {
    exit('Request Error!');
}
@set_time_limit(120);
if (!function_exists('meili_auto_sync_run')) {
    require_once sea_INC . '/meiliserach.php';
    require_once sea_INC . '/meili_search.php';
}
meili_auto_sync_run(200, 'cms');

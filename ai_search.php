<?php
/**
 * 独立 AI 搜索页
 *
 *   仅当 AI 总开关（ai_open）与 AI 独立搜索开关（ai_search_page）同时开启时可用。
 */
error_reporting(0);
@header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

require_once(__DIR__.'/include/gpc.filter.php');
require_once(__DIR__.'/include/common.php');
require_once(sea_INC.'/main.class.php');
require_once(__DIR__.'/include/ai_recommend_config.php');

$searchword = isset($_GET['searchword']) && is_string($_GET['searchword']) ? $_GET['searchword'] : '';
$searchword = trim(strip_tags($searchword));
$searchword = FilterSearch(stripslashes($searchword));
$searchword = RemoveXSS($searchword);
$searchword = trim(cn_substr($searchword, 100));

$cfg = ai_rec_config();
$aiSearchEnabled = !empty($cfg['search_enabled']);

$templatePath = "/templets/".$GLOBALS['cfg_df_style']."/".$GLOBALS['cfg_df_html']."/ai_search.html";
$content = parseAiSearchPart($templatePath);

$content = str_replace('{seacms:aisearchword}', htmlspecialchars($searchword, ENT_QUOTES, 'UTF-8'), $content);
$content = str_replace('{seacms:aisearch_urlword}', rawurlencode($searchword), $content);
$content = str_replace('{seacms:aisearch_enabled}', $aiSearchEnabled ? '1' : '0', $content);
$content = str_replace('{seacms:runinfo}', getRunTime(isset($t1) ? $t1 : microtime(true)), $content);

echo $content;

function parseAiSearchPart($templatePath)
{
    global $mainClassObj;
    $currentTypeId = isset($GLOBALS['currentTypeId']) ? $GLOBALS['currentTypeId'] : 0;

    $content = loadFile(sea_ROOT.$templatePath);
    $content = $mainClassObj->parseTopAndFoot($content);
    $content = $mainClassObj->parseSelf($content);
    $content = $mainClassObj->parseGlobal($content);
    $content = $mainClassObj->parseMenuList($content, "", $currentTypeId);
    $content = $mainClassObj->parseVideoList($content, $currentTypeId, '', '');
    $content = $mainClassObj->parseNewsList($content, $currentTypeId, '', '');
    $content = $mainClassObj->parseCommentList($content, 0);
    $content = $mainClassObj->parseGbookList($content);
    $content = $mainClassObj->parseTopicList($content);
    $content = replaceCurrentTypeId($content, -444);
    $content = $mainClassObj->parseIf($content);
    $content = str_replace("{seacms:member}", front_member(), $content);

    return $content;
}

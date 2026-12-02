<?php
/**
 * 后台统一上传入口
 *
 * 兼容既有调用方式：
 *   upload.php                 影片海报（v_pic）
 *   upload.php?type=slide      影片幻灯图（v_spic）
 *   upload.php?type=bg         影片背景图（v_gpic）
 *   upload.php?type=topic      专题图片（onUploadBack 回调）
 *   upload.php?is=slide&id=x  首页幻灯片（item_urlN）
 *   upload.php?type=litimg     缩略图（v_pic）
 * 所有列表/新闻/专题共用本入口，上传后自动路由到已配置的对象存储。
 */
require_once(dirname(__FILE__) . "/config.php");
require_once(sea_INC . "/oss/bootstrap.php");
require_once(sea_DATA . "/mark/inc_photowatermark_config.php");

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    exit('非法上传，请使用表单提交');
}

$type = isset($_REQUEST['type']) ? strtolower(trim($_REQUEST['type'])) : '';
if ($type === '' && isset($_REQUEST['is']) && $_REQUEST['is'] === 'slide') {
    $type = 'ads';
}
if ($type === '') {
    $type = 'poster';
}

$types = array(
    'poster' => array(
        'saveDir' => $cfg_upload_dir . '/allimg', 'subDir' => 'Ym', 'width' => intval($cfg_ddimg_width),
        'watermark' => isset($photo_markup) && $photo_markup == 1, 'field' => 'v_pic', 'maxSize' => 5120,
    ),
    'slide' => array(
        'saveDir' => $cfg_upload_dir . '/s', 'subDir' => 'Ym', 'width' => intval($cfg_ddimg_width),
        'watermark' => isset($photo_markup) && $photo_markup == 1, 'field' => 'v_spic', 'maxSize' => 5120,
    ),
    'bg' => array(
        'saveDir' => $cfg_upload_dir . '/g', 'subDir' => 'Ym', 'width' => intval($cfg_ddimg_width),
        'watermark' => isset($photo_markup) && $photo_markup == 1, 'field' => 'v_gpic', 'maxSize' => 5120,
    ),
    'topic' => array(
        'saveDir' => $cfg_upload_dir . '/zt', 'subDir' => 'Ym', 'width' => 300,
        'watermark' => false, 'field' => '', 'maxSize' => 5120,
    ),
    'ads' => array(
        'saveDir' => 'pic/slide', 'subDir' => '', 'width' => intval($cfg_ddimg_width),
        'watermark' => isset($photo_markup) && $photo_markup == 1, 'field' => '', 'maxSize' => 5120, 'localOnly' => true,
    ),
    'litimg' => array(
        'saveDir' => $cfg_upload_dir . '/litimg', 'subDir' => 'Ym', 'width' => intval($cfg_ddimg_width),
        'watermark' => false, 'field' => 'v_pic', 'maxSize' => 2048,
    ),
    'avatar' => array(
        'saveDir' => 'uploads/user', 'subDir' => 'Y-n', 'width' => 100,
        'watermark' => false, 'field' => '', 'maxSize' => 2048,
    ),
    'editor' => array(
        'saveDir' => 'uploads/editor', 'subDir' => 'Ymd', 'width' => 0,
        'watermark' => false, 'field' => '', 'maxSize' => 5120,
    ),
);
if (!isset($types[$type])) {
    $type = 'poster';
}
$conf = $types[$type];

$isEditor = ($type === 'editor');
$uploadField = 'file1';
if ($isEditor) {
    $editorDir = isset($_REQUEST['dir']) ? strtolower(trim($_REQUEST['dir'])) : 'image';
    if (!in_array($editorDir, array('image', 'file', 'media', 'flash'), true)) {
        $editorDir = 'image';
    }
    $conf['saveDir'] = 'uploads/editor/' . $editorDir;
    $uploadField = isset($_FILES['imgFile']) ? 'imgFile' : 'file1';
}

$mark = array(
    'markup' => isset($photo_markup) ? $photo_markup : 0,
    'type' => isset($photo_marktype) ? $photo_marktype : 0,
    'wwidth' => isset($photo_wwidth) ? $photo_wwidth : 0,
    'wheight' => isset($photo_wheight) ? $photo_wheight : 0,
    'waterpos' => isset($photo_waterpos) ? $photo_waterpos : 0,
    'watertext' => isset($photo_watertext) ? $photo_watertext : '',
    'fontsize' => isset($photo_fontsize) ? $photo_fontsize : 12,
    'fontcolor' => isset($photo_fontcolor) ? $photo_fontcolor : '#ffffff',
    'marktrans' => isset($photo_marktrans) ? $photo_marktrans : 90,
    'diaphaneity' => isset($photo_diaphaneity) ? $photo_diaphaneity : 60,
    'img' => isset($photo_markimg) ? $photo_markimg : '',
);

try {
    $uploader = new SeaUploader(array(
        'saveDir' => $conf['saveDir'],
        'subDir' => $conf['subDir'],
        'imageWidth' => $conf['width'],
        'watermark' => $conf['watermark'],
        'maxSize' => $conf['maxSize'],
        'localOnly' => !empty($conf['localOnly']),
        'mark' => $mark,
    ));
    $result = $uploader->save($uploadField);
    $url = $result['url'];

    if ($isEditor) {
        $editorUrl = $url;
        if (strpos($editorUrl, 'http') !== 0 && strpos($editorUrl, '//') !== 0) {
            $editorUrl = '/' . ltrim($editorUrl, '/');
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array('error' => 0, 'url' => $editorUrl), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($type === 'ads') {
        $id = isset($_REQUEST['id']) ? intval($_REQUEST['id']) : 0;
        // 首页幻灯片由 Flash 组件拼接 pic/slide/ 域名，此处只返回文件名
        $slideName = basename($result['relative']);
        echo "<script>parent.document.getElementById('item_url" . $id . "').value='" . addslashes($slideName) . "';</script>";
    } elseif ($type === 'topic') {
        echo "<script>parent.onUploadBack('" . addslashes($url) . "');</script>";
    } elseif ($conf['field'] !== '') {
        echo "<script>parent.document.getElementById('addform')." . $conf['field'] . ".value='" . addslashes($url) . "';</script>";
    }
    echo "<table><tr><td bgcolor=#FBFEFF>上传成功！[<a href=# onclick=history.go(-1)>重新上传</a>]</td></tr></table>";
    exit;
} catch (Exception $e) {
    $msg = $e->getMessage();
    if ($isEditor) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array('error' => 1, 'message' => $msg), JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo "<table><tr><td bgcolor=#FBFEFF>" . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8')
        . "[　<a href=# onclick=history.go(-1)>重新上传</a>　]</td></tr></table>";
    exit;
}

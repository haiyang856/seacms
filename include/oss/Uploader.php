<?php
/**
 * 统一图片/文件上传处理类
 * 负责：安全校验、格式校验、大小限制、目录生成、缩放、水印，并统一路由到对象存储
 */
class SeaUploader
{
    public $saveDir = 'uploads/allimg';
    public $subDir = 'Ym';
    public $allowExts = array('jpg', 'gif', 'png', 'webp', 'jpeg', 'bmp');
    public $maxSize = 5120; // KB
    public $imageWidth = 0;
    public $thumbWidth = 100;
    public $watermark = false;
    public $localOnly = false;
    public $mark = array();

    public $field = 'file1';
    public $fileName = '';
    public $fileExt = '';
    public $fileSize = 0;
    public $width = 0;
    public $height = 0;
    public $mime = '';
    public $destination = '';
    public $relativePath = '';
    public $fileUrl = '';
    public $isImage = false;

    public function __construct($options = array())
    {
        $this->config($options);
    }

    public function config($options)
    {
        if (is_array($options)) {
            foreach ($options as $key => $val) {
                if ($val !== null && property_exists($this, $key)) {
                    $this->$key = $val;
                }
            }
        }
        return $this;
    }

    protected function ext($filename)
    {
        $pos = strrpos($filename, '.');
        return $pos === false ? '' : substr($filename, $pos + 1);
    }

    public function save($field = 'file1')
    {
        $this->check($field);
        if ($this->isImage) {
            $this->saveToImage();
            if ($this->watermark && $this->width > 0 && isset($this->mark['markup']) && $this->mark['markup'] == 1) {
                $this->applyWatermark();
            }
        } else {
            $this->saveToFile();
        }

        $remote = false;
        if ($this->localOnly) {
            // 首页幻灯片由 Flash 组件按同域相对路径读取，不能改写为远程地址
            $this->fileUrl = $this->relativePath;
        } else {
            $stored = SeaUploadService::storeLocalFile(sea_ROOT . '/' . $this->relativePath, $this->relativePath);
            $this->fileUrl = $stored['url'];
            $remote = !empty($stored['remote']);
        }
        return array(
            'name' => $this->fileName,
            'ext' => $this->fileExt,
            'size' => $this->fileSize,
            'path' => sea_ROOT . '/' . $this->relativePath,
            'relative' => $this->relativePath,
            'url' => $this->fileUrl,
            'remote' => $remote,
            'isimage' => $this->isImage ? '1' : '0',
            'width' => $this->width,
            'height' => $this->height,
        );
    }

    protected function check($field)
    {
        $this->field = $field;
        if (!isset($_FILES[$field]) || !is_array($_FILES[$field]) || !is_uploaded_file($_FILES[$field]['tmp_name'])) {
            throw new RuntimeException('非法上传，请重新选择文件');
        }
        if ($_FILES[$field]['error'] > 0) {
            throw new RuntimeException('文件上传出错，错误码：' . $_FILES[$field]['error']);
        }
        if ($_FILES[$field]['size'] > $this->maxSize * 1024) {
            throw new RuntimeException('上传文件大小超过系统限制（' . $this->maxSize . 'KB）');
        }
        $this->fileName = $_FILES[$field]['name'];
        $this->fileSize = intval($_FILES[$field]['size']);
        $this->fileExt = strtolower($this->ext($this->fileName));
        if (!in_array($this->fileExt, $this->allowExts, true)) {
            throw new RuntimeException('上传文件的格式未经允许');
        }
        $this->isImage = in_array($this->fileExt, array('jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'), true);
        if ($this->isImage) {
            $info = @getimagesize($_FILES[$field]['tmp_name']);
            if (!$info || empty($info[0]) || empty($info[1])) {
                throw new RuntimeException('上传文件不是有效图片');
            }
            $this->width = intval($info[0]);
            $this->height = intval($info[1]);
            $this->mime = isset($info['mime']) ? $info['mime'] : '';
        }
    }

    protected function saveToFile()
    {
        $name = 'file_' . date('dHis') . '_' . mt_rand(1000, 9999) . '.' . $this->fileExt;
        $this->makePaths($name);
        if (!@copy($_FILES[$this->field]['tmp_name'], $this->destination)) {
            throw new RuntimeException('保存上传文件失败，请检查目录权限');
        }
        @chmod($this->destination, 0644);
    }

    protected function saveToImage()
    {
        $name = substr(md5($this->fileName . microtime(true)), 0, 16) . '.' . $this->fileExt;
        $this->makePaths($name);
        $tmp = $_FILES[$this->field]['tmp_name'];

        if (!function_exists('imagecreatetruecolor') || $this->imageWidth <= 0 || $this->width <= $this->imageWidth) {
            if (!@copy($tmp, $this->destination)) {
                throw new RuntimeException('保存上传图片失败，请检查目录权限');
            }
        } else {
            $this->resizeImage($tmp, $this->destination, $this->imageWidth);
        }
        @chmod($this->destination, 0644);
    }

    protected function makePaths($name)
    {
        $dir = trim($this->saveDir, '/');
        if ($this->subDir !== '') {
            $dir .= '/' . date($this->subDir);
        }
        $this->relativePath = $dir . '/' . $name;
        $absDir = sea_ROOT . '/' . $dir;
        if (!is_dir($absDir) && !@mkdir($absDir, 0755, true)) {
            throw new RuntimeException('创建目录失败，请检查 uploads 目录权限：' . $dir);
        }
        $this->destination = $absDir . '/' . $name;
    }

    protected function resizeImage($source, $dest, $width)
    {
        $height = intval($width / ($this->width / max(1, $this->height)));
        $newImage = @imagecreatetruecolor($width, $height);
        if (!$newImage) {
            throw new RuntimeException('图片处理失败：无法创建图像');
        }
        switch ($this->mime) {
            case 'image/gif':
                $src = @imagecreatefromgif($source);
                $func = 'imagegif';
                break;
            case 'image/png':
                $src = @imagecreatefrompng($source);
                $func = 'imagepng';
                imagealphablending($newImage, false);
                imagesavealpha($newImage, true);
                break;
            case 'image/webp':
                $src = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($source) : false;
                $func = 'imagewebp';
                break;
            default:
                $src = @imagecreatefromjpeg($source);
                $func = 'imagejpeg';
                break;
        }
        if (!$src) {
            if (!@copy($source, $dest)) {
                throw new RuntimeException('图片处理失败：无法读取原图');
            }
            return;
        }
        imagecopyresampled($newImage, $src, 0, 0, 0, 0, $width, $height, $this->width, $this->height);
        if ($func === 'imagejpeg') {
            imagejpeg($newImage, $dest, 90);
        } else {
            $func($newImage, $dest);
        }
        imagedestroy($src);
        imagedestroy($newImage);
    }

    protected function applyWatermark()
    {
        $file = $this->destination;
        if (!is_file($file) || !($srcInfo = @getimagesize($file))) {
            return;
        }
        if (isset($this->mark['type']) && $this->mark['type'] == 1) {
            $this->textWatermark($file, $srcInfo);
        } else {
            $this->imageWatermark($file, $srcInfo);
        }
    }

    protected function imageWatermark($file, $srcInfo)
    {
        $markImg = sea_DATA . '/mark/' . (isset($this->mark['img']) ? $this->mark['img'] : '');
        if (!is_file($markImg) || !($waterInfo = @getimagesize($markImg))) {
            return;
        }
        switch ($waterInfo[2]) {
            case 1: $water = @imagecreatefromgif($markImg); break;
            case 2: $water = @imagecreatefromjpeg($markImg); break;
            case 3: $water = @imagecreatefrompng($markImg); break;
            case 18: $water = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($markImg) : false; break;
            default: $water = false; break;
        }
        if (!$water) {
            return;
        }
        switch ($srcInfo[2]) {
            case 1: $src = @imagecreatefromgif($file); break;
            case 2: $src = @imagecreatefromjpeg($file); break;
            case 3: $src = @imagecreatefrompng($file); break;
            case 18: $src = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file) : false; break;
            default: $src = false; break;
        }
        if (!$src) {
            imagedestroy($water);
            return;
        }
        $w = intval(isset($this->mark['wwidth']) ? $this->mark['wwidth'] : 0);
        $h = intval(isset($this->mark['wheight']) ? $this->mark['wheight'] : 0);
        if ($w <= 0 || $h <= 0) {
            imagedestroy($water);
            imagedestroy($src);
            return;
        }
        list($posx, $posy) = $this->waterPosition($srcInfo[0], $srcInfo[1], $w, $h, isset($this->mark['waterpos']) ? intval($this->mark['waterpos']) : 0, true);
        @imagealphablending($src, true);
        @imagecopymerge($src, $water, $posx, $posy, 0, 0, $w, $h, isset($this->mark['diaphaneity']) ? intval($this->mark['diaphaneity']) : 60);
        $this->writeImage($src, $file, $srcInfo[2], isset($this->mark['marktrans']) ? intval($this->mark['marktrans']) : 90);
        imagedestroy($water);
        imagedestroy($src);
    }

    protected function textWatermark($file, $srcInfo)
    {
        switch ($srcInfo[2]) {
            case 1: $src = @imagecreatefromgif($file); break;
            case 2: $src = @imagecreatefromjpeg($file); break;
            case 3: $src = @imagecreatefrompng($file); break;
            case 18: $src = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file) : false; break;
            default: $src = false; break;
        }
        if (!$src) {
            return;
        }
        $text = isset($this->mark['watertext']) ? $this->mark['watertext'] : '';
        $fontsize = intval(isset($this->mark['fontsize']) ? $this->mark['fontsize'] : 12);
        $color = isset($this->mark['fontcolor']) ? $this->mark['fontcolor'] : '#ffffff';
        if (strlen($color) != 7) {
            $color = '#ffffff';
        }
        $r = hexdec(substr($color, 1, 2));
        $g = hexdec(substr($color, 3, 2));
        $b = hexdec(substr($color, 5, 2));
        $box = @imagettfbbox($fontsize * 2.5, 0, sea_DATA . '/mark/simhei.ttf', $text);
        $tw = $box ? abs($box[2] - $box[6]) : strlen($text) * $fontsize * 2;
        $th = $box ? abs($box[3] - $box[7]) : $fontsize * 2;
        list($posx, $posy) = $this->waterPosition($srcInfo[0], $srcInfo[1], $tw, $th, isset($this->mark['waterpos']) ? intval($this->mark['waterpos']) : 0, false);
        @imagealphablending($src, true);
        @imagestring($src, $fontsize, $posx, $posy, $text, imagecolorallocate($src, $r, $g, $b));
        $this->writeImage($src, $file, $srcInfo[2], isset($this->mark['marktrans']) ? intval($this->mark['marktrans']) : 90);
        imagedestroy($src);
    }

    protected function waterPosition($sw, $sh, $w, $h, $pos, $random)
    {
        switch ($pos) {
            case 0: return $random ? array(mt_rand(0, max(0, $sw - $w)), mt_rand(0, max(0, $sh - $h))) : array(0, 0);
            case 1: return array(0, 0);
            case 2: return array(max(0, $sw - $w), 0);
            case 3: return array(0, max(0, $sh - $h));
            case 4: return array(max(0, $sw - $w), max(0, $sh - $h));
            default: return array(max(0, $sw - $w), max(0, $sh - $h));
        }
    }

    protected function writeImage($img, $file, $type, $quality)
    {
        switch ($type) {
            case 1: @imagegif($img, $file, $quality); break;
            case 2: @imagejpeg($img, $file, $quality); break;
            case 3: @imagepng($img, $file, $quality); break;
            case 18: if (function_exists('imagewebp')) @imagewebp($img, $file, $quality); break;
            default: break;
        }
    }
}

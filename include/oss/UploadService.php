<?php
/**
 * 上传落盘后统一路由到对象存储
 */
class SeaUploadService
{
    /**
     * 将已保存到本地的文件同步到对象存储
     * @param string $absPath 本地绝对路径
     * @param string $relativePath 站内相对路径（如 uploads/allimg/202612/a.jpg）
     * @param bool|null $deleteLocal 是否删除本地文件，null 使用全局配置
     * @return array{url:string,remote:bool,key?:string,error?:string}
     */
    public static function storeLocalFile($absPath, $relativePath, $deleteLocal = null)
    {
        $rel = ltrim(str_replace('\\', '/', (string)$relativePath), '/');
        $cfg = SeaStorageManager::loadConfig();
        if (!SeaStorageManager::syncUploadEnabled($cfg)) {
            return array('url' => $rel, 'remote' => false);
        }
        $key = SeaStorageManager::objectKey($rel, $cfg);
        $err = null;
        if (SeaStorageManager::upload($absPath, $key, $err, $cfg)) {
            $url = SeaStorageManager::publicUrl($key, $cfg);
            $del = $deleteLocal === null
                ? (isset($cfg['delete_local']) && $cfg['delete_local'] == '1')
                : (bool)$deleteLocal;
            if ($del && is_file($absPath)) {
                @unlink($absPath);
            }
            return array('url' => $url, 'remote' => true, 'key' => $key);
        }
        SeaStorageManager::logException('upload', $key, $err);
        // 对象存储失败时回退本地路径，保证上传流程不中断
        return array('url' => $rel, 'remote' => false, 'error' => $err);
    }

    /**
     * 删除文件（本地相对路径或 OSS URL）
     */
    public static function deleteFile($value)
    {
        $value = trim((string)$value);
        if ($value === '') {
            return false;
        }
        if (SeaStorageManager::isLocalPath($value)) {
            $rel = ltrim(str_replace('\\', '/', $value), '/');
            if (strpos($rel, '..') !== false || strpos($rel, "\0") !== false || !preg_match('#^uploads/#', $rel)) {
                return false;
            }
            $abs = sea_ROOT . '/' . $rel;
            return is_file($abs) ? @unlink($abs) : false;
        }
        return SeaStorageManager::deleteByUrl($value);
    }
}

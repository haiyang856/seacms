<?php
/**
 * 对象存储驱动统一接口
 * 新增服务商只需实现本接口并在 StorageManager 注册，无需改动上传核心逻辑
 */
interface SeaStorageInterface
{
    /**
     * 上传本地文件到对象存储
     * @param string $localPath 本地绝对路径
     * @param string $objectKey 对象键（相对存储桶，不含桶名）
     * @return bool 成功返回 true，失败返回 false（错误信息见 lastError()）
     */
    public function uploadFile($localPath, $objectKey);

    /**
     * 删除对象
     * @param string $objectKey
     * @return bool
     */
    public function deleteObject($objectKey);

    /**
     * 判断对象是否存在
     * @param string $objectKey
     * @return bool
     */
    public function exists($objectKey);

    /**
     * 生成对象的公开访问地址
     * @param string $objectKey
     * @return string
     */
    public function publicUrl($objectKey);

    /**
     * 测试连接及读写权限
     * @return bool
     */
    public function testConnection();

    /**
     * 最近一次错误信息
     * @return string
     */
    public function lastError();
}

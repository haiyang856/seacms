<?php
/**
 * 本地历史图片批量迁移到对象存储
 * 支持分页进度、失败记录与重试
 */
class SeaOssMigrator
{
    public static function stateFile()
    {
        return sea_DATA . '/oss_migrate_state.json';
    }

    public static function failedFile()
    {
        return sea_DATA . '/oss_migrate_failed.jsonl';
    }

    public static function sources()
    {
        return array(
            array('key' => 'vod', 'label' => '影片海报/幻灯/背景图', 'table' => 'sea_data', 'pk' => 'v_id',
                'fields' => array('v_pic', 'v_spic', 'v_gpic'), 'type' => 'image'),
            array('key' => 'news', 'label' => '新闻海报/幻灯/背景图', 'table' => 'sea_news', 'pk' => 'n_id',
                'fields' => array('n_pic', 'n_spic', 'n_gpic'), 'type' => 'image'),
            array('key' => 'topic', 'label' => '专题图片', 'table' => 'sea_topic', 'pk' => 'id',
                'fields' => array('pic', 'spic', 'gpic'), 'type' => 'image'),
            array('key' => 'member', 'label' => '用户头像', 'table' => 'sea_member', 'pk' => 'id',
                'fields' => array('pic'), 'type' => 'image'),
            array('key' => 'credits', 'label' => '演职人员头像', 'table' => 'sea_credits', 'pk' => 'id',
                'fields' => array('pic'), 'type' => 'image'),
            array('key' => 'news_html', 'label' => '新闻正文图片', 'table' => 'sea_news', 'pk' => 'n_id',
                'fields' => array('n_content'), 'type' => 'html'),
            array('key' => 'topic_html', 'label' => '专题正文图片', 'table' => 'sea_topic', 'pk' => 'id',
                'fields' => array('content'), 'type' => 'html'),
            array('key' => 'content_html', 'label' => '影片正文图片', 'table' => 'sea_content', 'pk' => 'v_id',
                'fields' => array('body'), 'type' => 'html'),
            array('key' => 'myad_html', 'label' => '广告图片', 'table' => 'sea_myad', 'pk' => 'aid',
                'fields' => array('adsbody'), 'type' => 'html'),
        );
    }

    protected static function readState()
    {
        $file = self::stateFile();
        if (is_file($file)) {
            $data = json_decode((string)@file_get_contents($file), true);
            if (is_array($data)) {
                return $data;
            }
        }
        return null;
    }

    protected static function writeState($state)
    {
        @file_put_contents(self::stateFile(), json_encode($state, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    public static function state()
    {
        return self::readState();
    }

    /**
     * 初始化迁移任务（统计各数据源行数）
     */
    public static function start($dsql)
    {
        $sources = self::sources();
        $counts = array();
        $total = 0;
        foreach ($sources as $i => $src) {
            $row = $dsql->GetOne('select count(*) as dd from `' . $src['table'] . '`');
            $count = is_array($row) ? intval($row['dd']) : 0;
            $counts[$i] = $count;
            $total += $count;
        }
        $state = array(
            'source' => 0,
            'offset' => 0,
            'total' => $total,
            'processed' => 0,
            'migrated' => 0,
            'failed' => 0,
            'counts' => $counts,
            'finished' => $total === 0,
            'started_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        );
        self::writeState($state);
        return $state;
    }

    public static function reset()
    {
        @unlink(self::stateFile());
        return true;
    }

    public static function clearFailures()
    {
        @file_put_contents(self::failedFile(), '');
        return true;
    }

    /**
     * 执行一批迁移
     * @return array{state:array,log:array}
     */
    public static function runBatch($dsql, $limit = 20)
    {
        $state = self::readState();
        if ($state === null) {
            $state = self::start($dsql);
        }
        $sources = self::sources();
        $log = array();
        if (!empty($state['finished'])) {
            return array('state' => $state, 'log' => array('全部迁移任务已完成'));
        }
        $fetchedTotal = 0;

        while ($fetchedTotal < $limit) {
            $si = intval($state['source']);
            if (!isset($sources[$si])) {
                $state['finished'] = true;
                break;
            }
            $src = $sources[$si];
            $rowCount = isset($state['counts'][$si]) ? intval($state['counts'][$si]) : 0;
            if ($state['offset'] >= $rowCount) {
                $state['source'] = $si + 1;
                $state['offset'] = 0;
                continue;
            }
            $remain = min($limit - $fetchedTotal, $rowCount - intval($state['offset']));
            if ($remain <= 0) {
                $state['source'] = $si + 1;
                $state['offset'] = 0;
                continue;
            }
            $offset = intval($state['offset']);
            $fieldList = '`' . $src['pk'] . '`,`' . implode('`,`', $src['fields']) . '`';
            $sql = 'select ' . $fieldList . ' from `' . $src['table'] . '` order by `' . $src['pk'] . '` asc limit ' . $offset . ',' . $remain;
            $dsql->SetQuery($sql);
            $dsql->Execute('oss_mig');
            $rows = array();
            while ($row = $dsql->GetArray('oss_mig')) {
                $rows[] = $row;
            }
            if (empty($rows)) {
                $state['source'] = $si + 1;
                $state['offset'] = 0;
                continue;
            }
            foreach ($rows as $row) {
                $state['processed']++;
                foreach ($src['fields'] as $field) {
                    $res = self::migrateValue($dsql, $src, $row, $field);
                    $state['migrated'] += $res['migrated'];
                    $state['failed'] += $res['failed'];
                    foreach ($res['logs'] as $msg) {
                        $log[] = $msg;
                    }
                }
                $fetchedTotal++;
            }
            $state['offset'] = $offset + count($rows);
            if ($state['offset'] >= $rowCount) {
                $state['source'] = $si + 1;
                $state['offset'] = 0;
            }
        }
        if (intval($state['source']) >= count($sources)) {
            $state['finished'] = true;
        }
        $state['updated_at'] = date('Y-m-d H:i:s');
        self::writeState($state);
        if (empty($log)) {
            $log[] = '本批处理完成，继续...';
        }
        return array('state' => $state, 'log' => $log);
    }

    protected static function migrateValue($dsql, $src, $row, $field)
    {
        $result = array('migrated' => 0, 'failed' => 0, 'logs' => array());
        $id = intval($row[$src['pk']]);
        $value = isset($row[$field]) ? (string)$row[$field] : '';
        if ($value === '') {
            return $result;
        }
        if ($src['type'] === 'html') {
            $html = $value;
            $pattern = '/(?:src|data-src)\s*=\s*(["\'])(.*?)\1/i';
            if (!preg_match_all($pattern, $html, $matches)) {
                return $result;
            }
            $urls = array_unique($matches[2]);
            foreach ($urls as $url) {
                $url = trim($url);
                if (!SeaStorageManager::isLocalPath($url)) {
                    continue;
                }
                $ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
                if (!in_array($ext, array('jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'), true)) {
                    continue;
                }
                $mig = self::migrateLocalPath($url);
                if ($mig['ok']) {
                    $html = str_replace($url, $mig['url'], $html);
                    $result['migrated']++;
                } else {
                    $result['failed']++;
                    self::logFailure($src['table'], $src['pk'], $id, $field, $url, $mig['error']);
                    $result['logs'][] = '失败：' . $src['table'] . '#' . $id . ' ' . $field . ' ' . $mig['error'];
                }
            }
            if ($html !== $value) {
                $dsql->ExecuteNoneQuery('update `' . $src['table'] . '` set `' . $field . "`='" . addslashes($html) . "' where `" . $src['pk'] . '`=' . $id);
            }
            return $result;
        }

        $clean = preg_replace('/#.*$/', '', $value);
        $clean = trim($clean);
        if ($clean === '' || !SeaStorageManager::isLocalPath($clean)) {
            return $result;
        }
        $mig = self::migrateLocalPath($clean);
        if ($mig['ok']) {
            $dsql->ExecuteNoneQuery('update `' . $src['table'] . '` set `' . $field . "`='" . addslashes($mig['url']) . "' where `" . $src['pk'] . '`=' . $id);
            $result['migrated']++;
        } else {
            $result['failed']++;
            self::logFailure($src['table'], $src['pk'], $id, $field, $clean, $mig['error']);
            $result['logs'][] = '失败：' . $src['table'] . '#' . $id . ' ' . $field . ' ' . $mig['error'];
        }
        return $result;
    }

    public static function migrateLocalPath($path)
    {
        $rel = ltrim(str_replace('\\', '/', (string)$path), '/');
        $abs = sea_ROOT . '/' . $rel;
        if (!is_file($abs)) {
            return array('ok' => false, 'error' => '本地文件不存在：' . $rel);
        }
        $key = SeaStorageManager::objectKey($rel);
        $err = null;
        if (!SeaStorageManager::upload($abs, $key, $err)) {
            return array('ok' => false, 'error' => $err);
        }
        return array('ok' => true, 'url' => SeaStorageManager::publicUrl($key), 'key' => $key);
    }

    public static function logFailure($table, $pk, $id, $field, $value, $error)
    {
        $entry = array(
            'time' => date('Y-m-d H:i:s'),
            'table' => $table,
            'pk' => $pk,
            'id' => $id,
            'field' => $field,
            'value' => $value,
            'error' => $error,
        );
        @file_put_contents(self::failedFile(), json_encode($entry, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
    }

    public static function failures($limit = 200)
    {
        $file = self::failedFile();
        if (!is_file($file)) {
            return array();
        }
        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $out = array();
        foreach (array_slice((array)$lines, -$limit) as $line) {
            $data = json_decode($line, true);
            if (is_array($data)) {
                $out[] = $data;
            }
        }
        return $out;
    }

    /**
     * 重试失败记录（按行去重，重新读取当前值迁移）
     */
    public static function retryBatch($dsql, $limit = 10)
    {
        $file = self::failedFile();
        if (!is_file($file)) {
            return array('done' => 0, 'remain' => 0, 'logs' => array('没有失败记录'));
        }
        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $entries = array();
        foreach ((array)$lines as $line) {
            $data = json_decode($line, true);
            if (is_array($data)) {
                $key = $data['table'] . '|' . $data['id'] . '|' . $data['field'];
                $entries[$key] = $data;
            }
        }
        $sources = self::sources();
        $srcMap = array();
        foreach ($sources as $src) {
            $srcMap[$src['table']] = $src;
        }
        $done = 0;
        $remainEntries = $entries;
        foreach ($entries as $key => $entry) {
            if ($done >= $limit) {
                break;
            }
            if (!isset($srcMap[$entry['table']])) {
                unset($remainEntries[$key]);
                continue;
            }
            $src = $srcMap[$entry['table']];
            if (!in_array($entry['field'], $src['fields'], true)) {
                unset($remainEntries[$key]);
                continue;
            }
            $row = $dsql->GetOne('select `' . $src['pk'] . '`,`' . $entry['field'] . '` from `' . $src['table'] . '` where `' . $src['pk'] . '`=' . intval($entry['id']));
            if (!is_array($row)) {
                unset($remainEntries[$key]);
                continue;
            }
            $res = self::migrateValue($dsql, $src, $row, $entry['field']);
            $done++;
            if ($res['failed'] === 0) {
                unset($remainEntries[$key]);
            }
        }
        $content = '';
        foreach ($remainEntries as $entry) {
            $content .= json_encode($entry, JSON_UNESCAPED_UNICODE) . "\n";
        }
        @file_put_contents($file, $content, LOCK_EX);
        return array('done' => $done, 'remain' => count($remainEntries), 'logs' => array('已重试 ' . $done . ' 条，剩余失败 ' . count($remainEntries) . ' 条'));
    }

    public static function exceptionLog($limit = 100)
    {
        $file = sea_DATA . '/oss_exception.log';
        if (!is_file($file)) {
            return array();
        }
        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        return array_slice((array)$lines, -$limit);
    }
}

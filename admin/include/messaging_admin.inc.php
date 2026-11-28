<?php
/**
 * 后台配置读写工具 + 邮件/短信共享配置表单
 * 依赖：zzz/config.php 已加载（含 admin_cfg_escape、msg_cfg）
 */
require_once(dirname(dirname(__DIR__)) . '/include/messaging/config.php');

if (!function_exists('admin_config_load')) {
    function admin_config_load($file)
    {
        if (!is_file($file)) {
            return array();
        }
        include $file;
        $vars = get_defined_vars();
        unset($vars['file']);
        return $vars;
    }
}

if (!function_exists('admin_save_config')) {
    /**
     * 合并式保存配置文件：只覆盖传入的键，其余键原样保留
     */
    function admin_save_config($file, $kv)
    {
        $vars = admin_config_load($file);
        foreach ($kv as $k => $v) {
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $k)) {
                continue;
            }
            $vars[$k] = (string)$v;
        }
        $str = "<?php\n";
        foreach ($vars as $k => $v) {
            $str .= '$' . $k . ' = "' . admin_cfg_escape($v) . '";' . "\n";
        }
        $str .= "?>";
        $tmp = $file . '.tmp' . getmypid();
        if (@file_put_contents($tmp, $str) === false) {
            return false;
        }
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            return false;
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
        return true;
    }
}

if (!function_exists('admin_msg_switch_form')) {
    /**
     * 输出指定渠道的验证配置（短信 / 邮件各自独立）
     * 字段名不能以 cfg_ 开头：common.php 会直接拒绝此类请求参数
     */
    function admin_msg_switch_form($channel = 'sms')
    {
        $ch = msg_channel_key($channel);
        $label = $ch === 'sms' ? '短信' : '邮件';
        $find = msg_findpwd_on($ch) ? ' checked="checked"' : '';
        $reg = msg_regverify_on($ch) ? ' checked="checked"' : '';
        $interval = htmlspecialchars((string)msg_interval($ch), ENT_QUOTES, 'UTF-8');
        $ttl = htmlspecialchars((string)code_ttl($ch), ENT_QUOTES, 'UTF-8');
        echo '<tr class="thead"><td colspan="5" class="td_title">' . $label . '验证配置</td></tr>';
        echo '<tr><td align="left" height="30" class="td_border">'
            . '<label><input type="checkbox" name="' . $ch . '_findpwd_on" value="1"' . $find . '> 启用' . $label . '找回密码</label>'
            . ' * 开启后前台找回密码页可使用' . $label . '渠道接收验证码'
            . '</td></tr>';
        echo '<tr><td align="left" height="30" class="td_border">'
            . '<label><input type="checkbox" name="' . $ch . '_regverify_on" value="1"' . $reg . '> 启用' . $label . '注册验证</label>'
            . ' * 开启后注册必须完成' . $label . '验证码校验'
            . '</td></tr>';
        echo '<tr><td align="left" height="30" class="td_border">'
            . '调用间隔时间：<input type="number" name="' . $ch . '_interval" value="' . $interval . '" min="30" max="600" style="width:90px;"> 秒'
            . ' * 同一目标两次发送的最小间隔，范围 30–600 秒'
            . '</td></tr>';
        echo '<tr><td align="left" height="30" class="td_border">'
            . '验证码有效期：<input type="number" name="' . $ch . '_ttl" value="' . $ttl . '" min="120" max="86400" style="width:90px;"> 秒'
            . ' * 默认 7200 秒（2 小时），范围 120–86400 秒'
            . '</td></tr>';
    }
}

if (!function_exists('admin_msg_notify_scope_where')) {
    /**
     * 解析通知发送范围，返回 where 条件或错误信息
     * @return array ok/where/msg
     */
    function admin_msg_notify_scope_where($scope, $uidRaw, $gid)
    {
        $uids = array();
        foreach (preg_split('/[,，\s]+/u', (string)$uidRaw) as $item) {
            $id = intval($item);
            if ($id > 0) {
                $uids[$id] = $id;
            }
        }
        if (!in_array($scope, array('uid', 'group', 'all'), true)) {
            $scope = 'uid';
        }
        if ($scope === 'uid') {
            if (empty($uids)) {
                return array('ok' => false, 'msg' => '请填写会员 ID，多个 ID 用逗号分隔');
            }
            return array('ok' => true, 'where' => "id IN (" . implode(',', $uids) . ")");
        }
        if ($scope === 'group') {
            if ($gid <= 0) {
                return array('ok' => false, 'msg' => '请选择会员组');
            }
            return array('ok' => true, 'where' => "gid=$gid");
        }
        return array('ok' => true, 'where' => '1=1');
    }
}

if (!function_exists('admin_msg_notify_batch_size')) {
    /**
     * 每批发送数量，范围 1–100
     */
    function admin_msg_notify_batch_size($value)
    {
        $n = intval($value);
        if ($n < 1) {
            $n = 10;
        }
        if ($n > 100) {
            $n = 100;
        }
        return $n;
    }
}

if (!function_exists('admin_msg_switch_save')) {
    /**
     * 保存指定渠道的验证配置，返回是否成功
     */
    function admin_msg_switch_save($channel, $post)
    {
        $ch = msg_channel_key($channel);
        $interval = intval(isset($post[$ch . '_interval']) ? $post[$ch . '_interval'] : 60);
        if ($interval < 30) {
            $interval = 30;
        }
        if ($interval > 600) {
            $interval = 600;
        }
        $ttl = intval(isset($post[$ch . '_ttl']) ? $post[$ch . '_ttl'] : 7200);
        if ($ttl < 120) {
            $ttl = 120;
        }
        if ($ttl > 86400) {
            $ttl = 86400;
        }
        $root = defined('sea_ROOT') ? sea_ROOT : dirname(dirname(__DIR__));
        return admin_save_config($root . '/data/admin/msg.php', array(
            $ch . '_findpwd_on' => (isset($post[$ch . '_findpwd_on']) && $post[$ch . '_findpwd_on'] === '1') ? '1' : '0',
            $ch . '_regverify_on' => (isset($post[$ch . '_regverify_on']) && $post[$ch . '_regverify_on'] === '1') ? '1' : '0',
            $ch . '_interval' => (string)$interval,
            $ch . '_ttl' => (string)$ttl,
        ));
    }
}

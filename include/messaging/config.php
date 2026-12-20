<?php
/**
 * 邮件 / 短信服务共享配置读取
 * 配置文件：data/admin/msg.php、data/admin/sms.php、data/admin/smtp.php
 */
if (!function_exists('msg_include_vars')) {
    function msg_include_vars($file)
    {
        include $file;
        $vars = get_defined_vars();
        unset($vars['file']);
        return $vars;
    }
}

if (!function_exists('msg_admin_config')) {
    function msg_admin_config()
    {
        static $cfg = null;
        if ($cfg !== null) {
            return $cfg;
        }
        $root = defined('sea_ROOT') ? sea_ROOT : dirname(dirname(__DIR__));
        $cfg = array();
        foreach (array('msg', 'sms', 'smtp') as $name) {
            $file = $root . '/data/admin/' . $name . '.php';
            if (is_file($file)) {
                $vars = msg_include_vars($file);
                foreach ($vars as $k => $v) {
                    $cfg[$k] = $v;
                }
            }
        }
        return $cfg;
    }
}

if (!function_exists('msg_cfg')) {
    function msg_cfg($key, $default = '')
    {
        $cfg = msg_admin_config();
        if (isset($cfg[$key]) && $cfg[$key] !== '') {
            return $cfg[$key];
        }
        $defaults = array(
            'sms_findpwd_on' => '0',
            'sms_regverify_on' => '0',
            'sms_interval' => '60',
            'sms_ttl' => '7200',
            'mail_findpwd_on' => '0',
            'mail_regverify_on' => '0',
            'mail_interval' => '60',
            'mail_ttl' => '7200',
            'mail_enable' => '1',
            'sms_enable' => '0',
            'sms_provider' => 'aliyun',
            'sms_aliyun_region' => 'cn-hangzhou',
            'sms_tencent_region' => 'ap-guangzhou',
        );
        if ($default !== '') {
            return $default;
        }
        return isset($defaults[$key]) ? $defaults[$key] : '';
    }
}

if (!function_exists('msg_channel_key')) {
    function msg_channel_key($channel)
    {
        return ($channel === 'email' || $channel === 'mail') ? 'mail' : 'sms';
    }
}

if (!function_exists('msg_chan_cfg')) {
    function msg_chan_cfg($channel, $name, $default = '')
    {
        return msg_cfg(msg_channel_key($channel) . '_' . $name, $default);
    }
}

if (!function_exists('msg_interval')) {
    function msg_interval($channel = 'sms')
    {
        $v = intval(msg_chan_cfg($channel, 'interval', '60'));
        if ($v < 30) {
            $v = 30;
        }
        if ($v > 600) {
            $v = 600;
        }
        return $v;
    }
}

if (!function_exists('code_ttl')) {
    function code_ttl($channel = 'sms')
    {
        $v = intval(msg_chan_cfg($channel, 'ttl', '7200'));
        if ($v < 120) {
            $v = 120;
        }
        if ($v > 86400) {
            $v = 86400;
        }
        return $v;
    }
}

if (!function_exists('msg_findpwd_on')) {
    function msg_findpwd_on($channel)
    {
        return msg_chan_cfg($channel, 'findpwd_on', '0') === '1';
    }
}

if (!function_exists('msg_regverify_on')) {
    function msg_regverify_on($channel)
    {
        return msg_chan_cfg($channel, 'regverify_on', '0') === '1';
    }
}

if (!function_exists('msg_findpwd_enabled')) {
    function msg_findpwd_enabled()
    {
        return (msg_sms_enabled() && msg_findpwd_on('sms')) || (msg_mail_enabled() && msg_findpwd_on('email'));
    }
}

if (!function_exists('msg_regverify_enabled')) {
    function msg_regverify_enabled()
    {
        return (msg_sms_enabled() && msg_regverify_on('sms')) || (msg_mail_enabled() && msg_regverify_on('email'));
    }
}

if (!function_exists('msg_sms_enabled')) {
    function msg_sms_enabled()
    {
        return msg_cfg('sms_enable', '0') === '1';
    }
}

if (!function_exists('msg_regverify_channels')) {
    /**
     * 当前实际可用的注册验证渠道（开关开启且通道已配置）
     */
    function msg_regverify_channels()
    {
        $smtpReady = trim((string)msg_cfg('smtpserver')) !== '' && trim((string)msg_cfg('smtpusermail')) !== '';
        return array(
            'sms' => msg_sms_enabled() && msg_regverify_on('sms'),
            'email' => msg_mail_enabled() && msg_regverify_on('email') && $smtpReady
        );
    }
}

if (!function_exists('msg_mail_enabled')) {
    function msg_mail_enabled()
    {
        return msg_cfg('mail_enable') === '1';
    }
}

if (!function_exists('msg_mask_target')) {
    function msg_mask_target($target, $channel)
    {
        $target = (string)$target;
        if ($channel === 'sms') {
            if (strlen($target) >= 7) {
                return substr($target, 0, 3) . '****' . substr($target, -4);
            }
            return substr($target, 0, 2) . '****';
        }
        $pos = strpos($target, '@');
        if ($pos === false) {
            return '****';
        }
        $name = substr($target, 0, $pos);
        $domain = substr($target, $pos);
        if (strlen($name) <= 2) {
            return substr($name, 0, 1) . '***' . $domain;
        }
        return substr($name, 0, 2) . '***' . $domain;
    }
}

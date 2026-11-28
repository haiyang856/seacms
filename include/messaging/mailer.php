<?php
/**
 * 邮件发送（复用 PHPMailer 与 data/admin/smtp.php）
 */
require_once(dirname(__FILE__) . '/config.php');

if (!function_exists('mail_send')) {
    function mail_send($to, $subject, $body)
    {
        if (!msg_mail_enabled()) {
            return array('ok' => false, 'code' => 'CONFIG', 'msg' => '邮件服务未启用');
        }
        $to = trim((string)$to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return array('ok' => false, 'code' => 'BAD_TARGET', 'msg' => '邮箱格式不正确');
        }
        $host = trim((string)msg_cfg('smtpserver'));
        $port = intval(msg_cfg('smtpserverport', '465'));
        $fromMail = trim((string)msg_cfg('smtpusermail'));
        $fromName = trim((string)msg_cfg('smtpname'));
        $user = trim((string)msg_cfg('smtpuser'));
        $pass = (string)msg_cfg('smtppass');
        if ($host === '' || $fromMail === '' || $user === '' || $pass === '') {
            return array('ok' => false, 'code' => 'CONFIG', 'msg' => '邮件服务未配置');
        }
        if ($port <= 0) {
            $port = 465;
        }
        if ($fromName === '') {
            $fromName = msg_cfg('cfg_webname', 'SeaCMS');
        }

        $root = defined('sea_ROOT') ? sea_ROOT : dirname(dirname(__DIR__));
        require_once($root . '/include/class.phpmailer.php');

        try {
            $mail = new PHPMailer();
            $mail->SMTPDebug = 0;
            $mail->isSMTP();
            $mail->SMTPAuth = true;
            $mail->Host = $host;
            $mail->SMTPSecure = 'ssl';
            $mail->Port = $port;
            $mail->CharSet = 'UTF-8';
            $mail->FromName = $fromName;
            $mail->Username = $user;
            $mail->Password = $pass;
            $mail->From = $fromMail;
            $mail->isHTML(true);
            $mail->addAddress($to);
            $mail->Subject = '=?utf-8?B?' . base64_encode($subject) . '?=';
            $mail->Body = $body;
            $ok = $mail->send();
        } catch (Exception $e) {
            return array('ok' => false, 'code' => 'NETWORK', 'msg' => '邮件发送异常');
        }
        if (!$ok) {
            return array('ok' => false, 'code' => 'NETWORK', 'msg' => '邮件发送失败');
        }
        return array('ok' => true, 'code' => 'OK', 'msg' => '');
    }
}

if (!function_exists('mail_code_body')) {
    function mail_code_body($code, $ttl, $webname)
    {
        $minutes = max(1, intval($ttl / 60));
        $webname = htmlspecialchars((string)$webname, ENT_QUOTES, 'UTF-8');
        $code = htmlspecialchars((string)$code, ENT_QUOTES, 'UTF-8');
        return '<div style="font-family:Arial,\'Microsoft YaHei\',sans-serif;font-size:14px;color:#333;line-height:1.8;">'
            . '<p>您好，您在 ' . $webname . ' 的验证码为：</p>'
            . '<p style="font-size:24px;font-weight:bold;letter-spacing:4px;color:#e54d42;">' . $code . '</p>'
            . '<p>验证码 ' . $minutes . ' 分钟内有效，请勿泄露给他人。</p>'
            . '<p>如非本人操作，请忽略本邮件。</p></div>';
    }
}

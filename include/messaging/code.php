<?php
/**
 * 验证码存储与校验（sea_sms_code）
 * 规则：验证成功只置空 code 并保留行；每次使用前清理 30 天前的历史行
 */
require_once(dirname(__FILE__) . '/config.php');

if (!function_exists('msg_dsql')) {
    function msg_dsql()
    {
        global $dsql;
        return $dsql;
    }
}

if (!function_exists('code_cleanup_history')) {
    function code_cleanup_history()
    {
        $db = msg_dsql();
        if (!$db) {
            return;
        }
        $before = time() - 2592000; // 30 天
        $db->ExecuteNoneQuery("DELETE FROM `sea_sms_code` WHERE sendtime < " . intval($before));
    }
}

if (!function_exists('code_is_scene')) {
    function code_is_scene($scene)
    {
        return in_array($scene, array('register', 'findpwd'), true);
    }
}

if (!function_exists('code_is_channel')) {
    function code_is_channel($channel)
    {
        return in_array($channel, array('sms', 'email'), true);
    }
}

if (!function_exists('code_client_ip')) {
    function code_client_ip()
    {
        if (function_exists('GetIP')) {
            $ip = GetIP();
        } else {
            $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
        }
        return substr(preg_replace('/[^0-9a-fA-F\.\:]/', '', (string)$ip), 0, 16);
    }
}

/**
 * 写入验证码占位（含调用间隔判断）
 * @return array ok/code/remain/ttl/interval/prev/code_value
 */
if (!function_exists('code_send_placeholder')) {
    function code_send_placeholder($scene, $channel, $target, $uid)
    {
        if (!code_is_scene($scene) || !code_is_channel($channel)) {
            return array('ok' => false, 'code' => 'PARAM');
        }
        $target = trim((string)$target);
        if ($target === '') {
            return array('ok' => false, 'code' => 'PARAM');
        }
        $db = msg_dsql();
        if (!$db) {
            return array('ok' => false, 'code' => 'DB');
        }
        code_cleanup_history();

        $now = time();
        $ttl = code_ttl($channel);
        $interval = msg_interval($channel);
        $uid = intval($uid);
        $ip = $db->realescape(code_client_ip());
        $t = $db->realescape($target);
        $s = $db->realescape($scene);
        $c = $db->realescape($channel);

        $row = $db->GetOne("SELECT `id`,`code`,`sendtime`,`expiretime` FROM `sea_sms_code` WHERE scene='$s' AND channel='$c' AND target='$t'");
        $prev = array('code' => '', 'sendtime' => 0, 'expiretime' => 0);
        if (is_array($row)) {
            $prev = array(
                'code' => (string)$row['code'],
                'sendtime' => intval($row['sendtime']),
                'expiretime' => intval($row['expiretime']),
            );
            if ($prev['sendtime'] > 0) {
                $remain = $interval - ($now - $prev['sendtime']);
                if ($remain > 0) {
                    return array('ok' => false, 'code' => 'INTERVAL', 'remain' => $remain);
                }
            }
        }

        $codeValue = sprintf('%06d', random_int(0, 999999));
        $expire = $now + $ttl;

        $upd = "UPDATE `sea_sms_code` SET code='$codeValue', sendtime=$now, expiretime=$expire, attempts=0, ip='$ip', uid=$uid"
             . " WHERE scene='$s' AND channel='$c' AND target='$t' AND ($now - sendtime) >= $interval";
        $n = $db->ExecuteNoneQuery2($upd);
        if ($n < 1) {
            $ins = "INSERT INTO `sea_sms_code` (scene,channel,target,uid,code,sendtime,expiretime,attempts,ip)"
                 . " VALUES ('$s','$c','$t',$uid,'$codeValue',$now,$expire,0,'$ip')";
            $n2 = $db->ExecuteNoneQuery2($ins);
            if ($n2 < 1) {
                $chk = $db->GetOne("SELECT sendtime FROM `sea_sms_code` WHERE scene='$s' AND channel='$c' AND target='$t'");
                if (is_array($chk)) {
                    $remain = $interval - ($now - intval($chk['sendtime']));
                    return array('ok' => false, 'code' => 'INTERVAL', 'remain' => $remain > 0 ? $remain : 1);
                }
                return array('ok' => false, 'code' => 'DB');
            }
        }

        return array(
            'ok' => true,
            'code' => $codeValue,
            'interval' => $interval,
            'ttl' => $ttl,
            'prev' => $prev,
        );
    }
}

if (!function_exists('code_rollback')) {
    function code_rollback($scene, $channel, $target, $prev)
    {
        $db = msg_dsql();
        if (!$db || !is_array($prev)) {
            return;
        }
        $s = $db->realescape($scene);
        $c = $db->realescape($channel);
        $t = $db->realescape($target);
        $code = $db->realescape(isset($prev['code']) ? $prev['code'] : '');
        $sendtime = intval(isset($prev['sendtime']) ? $prev['sendtime'] : 0);
        $expiretime = intval(isset($prev['expiretime']) ? $prev['expiretime'] : 0);
        $db->ExecuteNoneQuery("UPDATE `sea_sms_code` SET code='$code', sendtime=$sendtime, expiretime=$expiretime, attempts=0"
            . " WHERE scene='$s' AND channel='$c' AND target='$t'");
    }
}

/**
 * 校验并消费验证码：成功仅置空 code，行与 sendtime 保留
 */
if (!function_exists('code_verify')) {
    function code_verify($scene, $channel, $target, $input)
    {
        $input = preg_replace('/\D/', '', (string)$input);
        if (strlen($input) !== 6) {
            return array('ok' => false, 'code' => 'MISMATCH');
        }
        $db = msg_dsql();
        if (!$db) {
            return array('ok' => false, 'code' => 'DB');
        }
        code_cleanup_history();

        $now = time();
        $s = $db->realescape($scene);
        $c = $db->realescape($channel);
        $t = $db->realescape($target);
        $row = $db->GetOne("SELECT `id`,`code`,`expiretime`,`attempts` FROM `sea_sms_code` WHERE scene='$s' AND channel='$c' AND target='$t'");
        if (!is_array($row)) {
            return array('ok' => false, 'code' => 'NOTFOUND');
        }
        if ((string)$row['code'] === '' || intval($row['expiretime']) < $now || intval($row['attempts']) >= 10) {
            return array('ok' => false, 'code' => 'EXPIRED');
        }
        if (!hash_equals((string)$row['code'], $input)) {
            $id = intval($row['id']);
            $db->ExecuteNoneQuery2("UPDATE `sea_sms_code` SET attempts=attempts+1, code=IF(attempts+1>=10,'',code)"
                . " WHERE id=$id AND code<>''");
            return array('ok' => false, 'code' => 'MISMATCH');
        }
        $id = intval($row['id']);
        $esc = $db->realescape($input);
        $n = $db->ExecuteNoneQuery2("UPDATE `sea_sms_code` SET code=''"
            . " WHERE id=$id AND code='$esc' AND code<>'' AND expiretime>=$now AND attempts<10");
        if ($n < 1) {
            return array('ok' => false, 'code' => 'MISMATCH');
        }
        return array('ok' => true);
    }
}

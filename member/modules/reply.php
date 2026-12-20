<?php
/**
 * 用户中心 - 回复我的
 */
if (!defined('sea_INC')) {
    exit('Request Error!');
}

//回复评论
if ($member_action == 'savereply') {
    member_csrf_check();
    if ($cfg_gbookstart == '0') {
        exit;
    }
    $msg = (string)($_POST['msg'] ?? '');
    if ($msg == '') {
        ShowMsg('请输入回复内容！', 'index.php?action=Rc', 0, 3000);
        exit();
    }
    $ischeck = 1;    if ($cfg_feedback_ck == '1') {
        $validate = strtolower(trim((string)($_POST['validate'] ?? '')));
        $svali = strtolower(trim(GetCkVdValue()));
        $vdOk = $validate !== '' && $svali !== '' && hash_equals($svali, $validate);
        ResetVdValue();
        if (!$vdOk) {
            ShowMsg('验证码错误！', 'index.php?action=Rc', 0, 3000);
            exit();
        }
    }
    $ip = GetIP();
    $dtime = time();
    if (!empty($cfg_comment_times)) {
        $last = $dsql->GetOne("SELECT dtime FROM `sea_comment` WHERE `ip` = '$ip' ORDER BY `id` desc ");
        $last = is_array($last) ? $last : array();
        if ($dtime - intval($last['dtime'] ?? 0) < $cfg_comment_times) {
            ShowMsg('评论太快，请休息一下再来评论！', 'index.php?action=Rc', 0, 3000);
            exit();
        }
    }
    $msg = cn_substrR(TrimMsg(unescape($msg)), 1000);
    if (!empty($cfg_banwords)) {
        $myarr = explode('|', $cfg_banwords);
        foreach ($myarr as $word) {
            if ($word !== '' && strpos($msg, $word) !== false) {
                ShowMsg('您发表的评论中有禁用词语！', 'index.php?action=Rc', 0, 3000);
                exit();
            }
        }
    }
    $tmpname = addslashes(cn_substr(RemoveXSS(stripslashes($_SESSION['sea_user_name'])), 20));
    $rid = intval($rid ?? 0);
    if ($rid <= 0) {
        ShowMsg('原评论不存在或已被删除！', 'index.php?action=Rc', 0, 3000);
        exit();
    }
    // 以被回复评论的真实数据为准，避免提交参数被篡改或无对应内容
    $originComment = $dsql->GetOne("SELECT id,v_id,m_type FROM sea_comment WHERE id=$rid");
    if (!is_array($originComment)) {
        ShowMsg('原评论不存在或已被删除！', 'index.php?action=Rc', 0, 3000);
        exit();
    }
    $rvid = intval($originComment['v_id']);
    $itype = intval($originComment['m_type']);
    // 前台提交实时合规检测（后台开关开启时生效；票据有效则直接放行）
    require_once(sea_INC.'/ai.php');
    if (!ai_input_censor_guard($msg, $itype == 1 ? 'newscomment' : 'comment', $_POST['ai_ticket'] ?? '', $_POST['ai_ts'] ?? 0)) {
        ShowMsg('检测到不合规内容！', 'index.php?action=Rc', 0, 3000);
        exit();
    }
    require_once sea_INC . '/interaction.php';
    $muteCheck = ci_assert_can_publish($uid);
    if (empty($muteCheck['ok'])) {
        ShowMsg($muteCheck['msg'], '-1', 0, 3000);
        exit();
    }
    if ($msg != '') {
        $msg = _Replace_Badword($msg);
        require_once sea_INC . '/interaction.php';
        $msg = ci_filter_words($msg);
        // TrimMsg/cn_substrR 已做转义，这里不能再 addslashes，否则反斜杠会被重复转义
        $msgDb = $msg;
        $publishHidden = ci_config('comment_publish_hidden', 0) ? 1 : 0;
        $hiddenReason = $publishHidden ? '评论发布后默认隐藏' : '';
        $inquery = "INSERT INTO `sea_comment`(`v_id`,`uid`,`username`,`ip`,`ischeck`,`report_hidden`,`hidden_reason`,`reply`,`agree`,`anti`,`dtime`,`msg`,`m_type`) VALUES ('$rvid','$uid','$tmpname','$ip',$ischeck,$publishHidden,'$hiddenReason',$rid,0,0,'$dtime','$msgDb','$itype'); ";
        if (!$dsql->ExecuteNoneQuery($inquery)) {
            echo $dsql->GetError();
            exit();
        }
        $newReplyId = intval($dsql->GetLastID());
        if ($newReplyId > 0 && function_exists('meili_sync_comment')) meili_sync_comment($newReplyId, 'upsert');
        ci_delete_comment_cache($itype, $rvid);
    }
    delfile(sea_ROOT . "/data/cache/review/$itype/$rvid.js");
    ShowMsg('恭喜，成功回复一条评论！', 'index.php?action=Rc', 0, 3000);
    exit();
}

$uname = $dsql->realescape((string)($_SESSION['sea_user_name'] ?? ''));
$pcount = 20;
// 优先按 uid 归属查询本人评论；兼容早期 uid=0 的历史评论按用户名匹配
$myCommentWhere = "uid=" . intval($uid);
if ($uname !== '') {
    $myCommentWhere .= " OR (uid=0 AND username='$uname')";
}

$ids = array();
$dsql->SetQuery("SELECT id from sea_comment WHERE $myCommentWhere");
$dsql->Execute('member_reply_ids');
while ($item = $dsql->GetArray('member_reply_ids')) {
    $ids[] = intval($item['id']);
}
$idStr = empty($ids) ? '0' : implode(',', $ids);

$total = 0;
$pageInfo = member_pagination(0, $pcount);
if ($idStr !== '0') {
    $row = $dsql->GetOne("select count(id) as dd from sea_comment where reply in($idStr) AND ischeck=1 AND report_hidden=0");
    $total = is_array($row) ? intval($row['dd']) : 0;
    $pageInfo = member_pagination($total, $pcount);
}
$offset = $pageInfo['offset'];

$rows = array();
$dsql->SetQuery("select * from sea_comment where reply in($idStr) AND ischeck=1 AND report_hidden=0 ORDER BY dtime DESC limit $offset,$pcount");
$dsql->Execute('member_reply');
while ($item = $dsql->GetArray('member_reply')) {
    $content = member_content_link($item['v_id'], $item['m_type']);
    $origin = $dsql->GetOne("select id,msg from sea_comment where id=" . intval($item['reply']));
    $originMsg = is_array($origin) ? $origin['msg'] : '';
    $username = $item['username'] == "" ? '匿名用户' : $item['username'];
    $rows[] = array(
        'id' => intval($item['id']),
        'vid' => intval($item['v_id']),
        'mtype' => intval($item['m_type']),
        'title' => member_e($content['type'] . cn_substrR($content['name'], 30)),
        'link' => member_e($content['link']),
        'time' => MyDate('', $item['dtime']),
        'origin' => $originMsg,
        'msg' => $item['msg'],
        'username' => member_e($username),
        'replyurl' => "javascript:showR(" . intval($item['id']) . "," . intval($item['v_id']) . "," . intval($item['m_type']) . ")"
    );
}
$memberTpl->setLoop('reply', $rows);
member_set_page($pageInfo, 'index.php?action=Rc');
member_set('totalcount', $total);

//验证码
if ($cfg_feedback_ck == '1') {
    $vimgHtml = '<input type="text" name="validate" id="vdcode" placeholder="验证码" class="form-control member-vcode" autocomplete="off"> <img id="vdimgck" src="../include/vdimgck.php" class="member-vimg" alt="验证码" onclick="this.src=\'../include/vdimgck.php?\'+(new Date().getTime());">';
} else {
    $vimgHtml = '';
}
$memberTpl->setVar('vimg', $vimgHtml);
$memberTpl->setVar('vimg_js', json_encode($vimgHtml));
$memberTpl->setVar('gbookstart', $cfg_gbookstart);

member_render('reply.html');

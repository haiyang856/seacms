<?php 
header('Content-Type:text/html;charset=utf-8');
require_once(dirname(__FILE__)."/config.php");
CheckPurview();
if($action=="set")
{
	$v2=intval($_POST['v'] ?? 0);
	$o2=intval($_POST['o'] ?? 1);
	if(!in_array($v2, array(0, 1), true)) $v2=0;
	if(!in_array($o2, array(1, 2, 3, 4), true)) $o2=1;
	$vo=$v2.'#'.$o2;
	$open=fopen("../data/admin/isapi.txt","w" );
	fwrite($open,$vo);
	fclose($open);
	ShowMsg("成功保存设置!","admin_isapi.php");
	exit;
}

?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<title>资源API开关</title>
<link  href="img/style.css" rel="stylesheet" type="text/css" />
<link  href="img/style.css" rel="stylesheet" type="text/css" />
<script src="js/common.js" type="text/javascript"></script>
<script src="js/main.js" type="text/javascript"></script>
</head>
<body>
<script type="text/JavaScript">if(parent.$('admincpnav')) parent.$('admincpnav').innerHTML='后台首页&nbsp;&raquo;&nbsp;资源发布&nbsp;&raquo;&nbsp;资源API开关';</script>
<div class="r_main">
  <div class="r_content">
    <div class="r_content_1">
<form action="admin_isapi.php?action=set" method="post">
<table width="100%" border="0" cellpadding="0" cellspacing="0" class="tb_style">
<tbody><tr class="thead">
<td colspan="5" class="td_title">资源API插件</td>
</tr>

<?php
$vo1=explode('#',file_get_contents("../data/admin/isapi.txt")); 
$v1=$vo1[0];
$o1=$vo1[1];
if($o1=="" OR empty($o1)){$o1=1;}
?>

<tr>
<td width="80%" align="left" height="30" class="td_border">
资源接口开关：&nbsp;&nbsp;<input type="radio" name="v" value="0" <?php  if($v1==0) echo 'checked';?>>关闭
&nbsp;&nbsp;
<input type="radio" name="v" value="1" <?php  if($v1==1) echo 'checked';?>>开启
</td>
</tr>

<tr>
<td width="80%" align="left" height="30" class="td_border">
资源排序方式：&nbsp;&nbsp;<input type="radio" name="o" value="1" <?php  if($o1==1) echo 'checked';?>>时间倒序
&nbsp;&nbsp;<input type="radio" name="o" value="2" <?php  if($o1==2) echo 'checked';?>>时间正序
&nbsp;&nbsp;<input type="radio" name="o" value="3" <?php  if($o1==3) echo 'checked';?>>ID倒叙
&nbsp;&nbsp;<input type="radio" name="o" value="4" <?php  if($o1==4) echo 'checked';?>>ID正序


</td>
</tr>



<tr>
<td width="10%" align="left" height="30" class="td_border">
<input type="submit" value="确 认" class="btn" >
</td>
</tr>
<tr>
<td style="padding-top: 10px;">
<div style="padding: 12px 16px;border: 1px solid #d6e6e2;border-radius: 6px;background-color: #f5faf9;font-size: 13px;line-height: 24px;color: #4a5a58;">
  <div style="font-size: 14px;font-weight: bold;color: #2f7d6d;margin-bottom: 8px;">资源接口说明</div>
  <div style="font-weight: bold;color: #3d4b4a;margin-bottom: 2px;">一、接口用处</div>
  <div>&nbsp;&nbsp;1、网站资源采集。</div>
  <div>&nbsp;&nbsp;2、为影视仓、TVbox、OK影视、喵影视等影视壳提供视频源。</div>
  <div>&nbsp;&nbsp;3、输出的 XML 格式资源可被灵活调用。</div>
  <div style="border-top: 1px dashed #d6e6e2;margin: 10px 0;"></div>
  <div style="font-weight: bold;color: #3d4b4a;margin-bottom: 2px;">二、调用信息</div>
  <div>&nbsp;&nbsp;接口访问地址：<span style="font-family: Consolas, Menlo, monospace;color: #2f7d6d;">您的域名/zyapi.php</span></div>
  <div>&nbsp;&nbsp;开关文件：<span style="font-family: Consolas, Menlo, monospace;color: #2f7d6d;">/data/admin/isapi.txt</span>（如修改无效，请检查该文件权限是否可写）</div>
</div>
</td>
</tr>
</tbody></table>
</form>
</div>

		</div>
	</div>
</div>

<?php 
viewFoot();
?>
</body>
</html>
<?php 
require_once(dirname(__FILE__)."/config.php");
require_once sea_INC.'/interaction.php';
require_once sea_INC.'/meili_search.php';
CheckPurview();
$ver = isset($ver) ? $ver : '';
if(empty($ac))
{
	$ac = '';
}


include(sea_ADMIN.'/templets/admin_memberslist.htm');
exit();

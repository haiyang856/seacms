<?php 

require_once(dirname(__FILE__)."/config.php");
require_once(sea_DATA."/config.user.inc.php");
require_once(sea_INC.'/ai.php');
require_once(sea_INC.'/oss/bootstrap.php');
require_once(sea_INC.'/meili_search.php');



if(empty($action))
{
	$action = '';
}
// 列表页筛选参数的默认值(PHP 8 未定义变量告警)
foreach(array('v_recycled','v_isunion','v_ismoney','v_ispsd','order','type','etype','keyword','v_state','v_commend','repeat','allrepeat','topic','playfrom','downfrom','empty','rlen','jqtype','area','year','yuyan','letter','commend','ver','reweek','whereStr','whereorder','jumpurl') as $__vname)
{
	if(!isset($$__vname)) $$__vname='';
}
if(!isset($TotalPage)) $TotalPage=0;
if(!isset($TotalResult)) $TotalResult=0;
if(!isset($numPerPage)) $numPerPage=20;
if(!isset($limitstart)) $limitstart=0;

if($action=="add")
{
$row=array('v_publishyear'=>'','v_lang'=>'','v_publisharea'=>'','v_ver'=>'');
$makePlayerSelectStr=str_replace("'","\'",makePlayerSelect(""));
$makeDownSelectStr = str_replace("'","\'",makedownSelect(""));
$deepseek_cfg = deepseek_load_config();
$deepseek_open = $deepseek_cfg['open'];
include(sea_ADMIN.'/templets/admin_video.htm');
exit();
}
elseif($action=="edit")
{
	$id = isset($id) && is_numeric($id) ? $id : 0;
	//读取影片信息
	$query = "select d.*,c.body as v_content,p.body as v_playdata,p.body1 as v_downdata from sea_data d left join `sea_content` c on c.v_id=d.v_id left join `sea_playdata` p on p.v_id=d.v_id  where d.v_id='$id' ";
	$vrow = $dsql->GetOne($query);
	if(!is_array($vrow))
	{
		ShowMsg("读取影片基本信息出错!","-1");
		exit();
	}
	$v_color = $vrow['v_color'];
	$vtype = $vrow['tid'];
	$vextratype = $vrow['v_extratype'];
	$vextrajqtype = $vrow['v_jq'];
	$v_playdata=$vrow['v_playdata'];
	$v_content=$vrow['v_content'];
	$v_downdata=$vrow['v_downdata'];
	$makePlayerSelectStr=str_replace("'","\'",makePlayerSelect(""));
	$makeDownSelectStr = str_replace("'","\'",makedownSelect(""));
	// 加载 DeepSeek 配置，供模板里判定是否显示 AI 按钮
	$deepseek_cfg = deepseek_load_config();
	$deepseek_open = $deepseek_cfg['open'];
	include(sea_ADMIN.'/templets/admin_video_edit.htm');
	exit();
}
elseif($action=="save")
{
	// 表单可选字段默认值，避免 PHP 8 未定义变量告警
	foreach(array('v_name','v_type','v_actor','v_director','v_publishyear','v_publisharea','v_note','v_tags','v_lang','v_color','v_nickname','v_tvs','v_company','v_len','v_total','v_pic','v_spic','v_gpic','v_ver','v_psd','v_try','v_longtxt','v_digg','v_tread','v_state','v_topic','v_hit','v_money','v_rank','v_vip','v_commend','v_dayhit','v_weekhit','v_monthhit','v_score','v_scorenum','v_douban','v_mtime','v_imdb','isupdatetime','ping','v_playurl','m_downurl','v_playfrom','m_downfrom','v_id','v_oldtags') as $__vname)
	{
		if(!isset($$__vname)) $$__vname='';
	}
	if(trim($v_name) == '')
	{
		ShowMsg("影片名不能为空！","-1");
		exit();
	}
	if(empty($v_type))
	{
		ShowMsg("请选择分类！","-1");
		exit();
	}
	$v_playurl = empty($v_playurl) ? '' : repairUrlForm($v_playurl,$v_playfrom);
	$m_downurl = empty($m_downurl) ? '' : dwonUrlForm($m_downurl,$m_downfrom);
	$v_playdata = empty($v_playurl) ? '' : transferUrl($v_playfrom,$v_playurl);
	$v_downdata = empty($m_downurl) ? '' : transferUrl($m_downfrom,$m_downurl);
	$tid = empty($v_type) ? 0 : intval($v_type);
	$v_state = empty($v_state) ? 0 : intval($v_state);
	$v_topic = empty($v_topic) ? 0 : intval($v_topic);
	$v_hit = empty($v_hit) ? 0 : intval($v_hit);
	$v_addtime = time();
	$v_money = empty($v_money) ? 0 : intval($v_money);
	$v_rank = empty($v_rank) ? 0 : intval($v_rank);
	$v_name = htmlspecialchars(cn_substrR($v_name,250));
	$v_name = str_replace(array('\\','()','\''),'/',$v_name);
	$v_color = isset($v_color) ? $v_color : '';
	$v_actor = htmlspecialchars(cn_substrR($v_actor,200));
	$v_actor = str_replace('%', ' ', $v_actor);
	if($v_actor=="" OR empty($v_actor)){$v_actor="内详";}
	$v_publishyear = empty($v_publishyear) ? date('Y') : intval($v_publishyear);
	$v_publisharea = cn_substrR($v_publisharea,20);
	$v_note = cn_substrR($v_note,30);
	$v_tags = cn_substrR(strtolower($v_tags),255);
	$v_tags = str_replace('%', ' ', $v_tags);
	$v_tags = htmlspecialchars($v_tags);
	$v_director = htmlspecialchars(cn_substrR($v_director,200));
	$v_director = str_replace('%', ' ', $v_director);
	if($v_director=="" OR empty($v_director)){$v_director="内详";}
	$v_lang = cn_substrR($v_lang,10);
	$v_commend =  empty($v_commend) ? 0 : intval($v_commend);
	$v_enname = empty($v_enname)?Pinyin($v_name):$v_enname;
	$v_enname = getUniqueEnname($v_enname, (trim($acttype) == 'edit' && !empty($v_id)) ? intval($v_id) : 0, $v_name);
	$v_letter = strtoupper(substr($v_enname,0,1));
	$v_extratype = isset($_POST['v_type_extra']) ? $_POST['v_type_extra'] : array();
	$v_extrajqtype = isset($_POST['v_jqtype_extra']) ? $_POST['v_jqtype_extra'] : array();
	$v_longtxt = addslashes($_POST['v_longtxt'] ?? '');
	$v_psd = addslashes($_POST['v_psd'] ?? '');
	$v_try = addslashes($_POST['v_try'] ?? '');
	$v_vip = addslashes($_POST['v_vip'] ?? '');

	$v_extratype=isset($_POST['v_type_extra'])?implode(",",array_map('intval',(array)$_POST['v_type_extra'])):''; //获取扩展分类数组
	$v_jq=isset($_POST['v_jqtype_extra'])?implode(",",array_map('addslashes',(array)$_POST['v_jqtype_extra'])):''; //获取剧情分类数组
	
	$v_nickname = htmlspecialchars(cn_substrR($v_nickname,200));
	$v_reweek = isset($_POST['v_reweek'])?implode(",",$v_reweek):'';
	$v_douban = empty($v_douban) ? 0 : $v_douban;
	$v_mtime = empty($v_mtime) ? 0 : $v_mtime;
	$v_imdb = empty($v_imdb) ? 0 : $v_imdb;
	$v_tvs = cn_substrR($v_tvs,200);
	$v_company = cn_substrR($v_company,200);
	$v_dayhit = empty($v_dayhit) ? 0 : intval($v_dayhit);
	$v_weekhit = empty($v_weekhit) ? 0 : intval($v_weekhit);
	$v_monthhit = empty($v_monthhit) ? 0 : intval($v_monthhit);
	$v_score = empty($v_score) ? 0 : intval($v_score);
	$v_scorenum = empty($v_scorenum) ? 0 : intval($v_scorenum);
	$v_daytime = $v_addtime;
	$v_weektime = $v_addtime;
	$v_monthtime = $v_addtime;
	$v_len = cn_substrR($v_len,200);
	$v_total = cn_substrR($v_total,200);	
	$v_digg = empty($v_digg) ? 0 : intval($v_digg);
	$v_tread = empty($v_tread) ? 0 : intval($v_tread);
	
	if (substr($v_tags, -1) == ',') {
		$v_tags = substr($v_tags, 0, strlen($v_tags)-1);
	}
	$v_pic = cn_substrR($v_pic,255);
	$v_spic = cn_substrR($v_spic,255);
	$v_gpic = cn_substrR($v_gpic,255);
	$v_content=HtmlReplace(stripslashes($v_content),-1);
	switch (trim($acttype)) 
	{
		case "add":
			$insertSql = "insert into sea_data(tid,v_name,v_letter,v_state,v_topic,v_hit,v_money,v_vip,v_rank,v_actor,v_color,v_publishyear,v_publisharea,v_pic,v_spic,v_gpic,v_addtime,v_note,v_tags,v_lang,v_score,v_scorenum,v_director,v_enname,v_commend,v_extratype,v_jq,v_nickname,v_reweek,v_douban,v_mtime,v_imdb,v_tvs,v_company,v_dayhit,v_weekhit,v_monthhit,v_len,v_total,v_daytime,v_weektime,v_monthtime,v_ver,v_psd,v_try,v_longtxt,v_digg,v_tread) values ('$tid','$v_name','$v_letter','$v_state','$v_topic','$v_hit','$v_money','$v_vip','$v_rank','$v_actor','$v_color','$v_publishyear','$v_publisharea','$v_pic','$v_spic','$v_gpic','$v_addtime','$v_note','$v_tags','$v_lang','$v_score','$v_scorenum','$v_director','$v_enname','$v_commend','$v_extratype','$v_jq','$v_nickname','$v_reweek','$v_douban','$v_mtime','$v_imdb','$v_tvs','$v_company','$v_dayhit','$v_weekhit','$v_monthhit','$v_len','$v_total','$v_daytime','$v_weektime','$v_monthtime','$v_ver','$v_psd','$v_try','$v_longtxt','$v_digg','$v_tread')";
			if($dsql->ExecuteNoneQuery($insertSql))
			{
				$v_id = $dsql->GetLastID();
				$dsql->ExecuteNoneQuery("INSERT INTO `sea_content`(`v_id`,`tid`,`body`) VALUES ('$v_id','$tid','$v_content')");
				$dsql->ExecuteNoneQuery("INSERT INTO `sea_playdata`(`v_id`,`tid`,`body`,`body1`) VALUES ('$v_id','$tid','$v_playdata','$v_downdata')");
				addtags($v_tags,$v_id);
				clearTypeCache();
				meili_sync_video($v_id, 'upsert');
				
				//推送新增
				if(!empty($ping))	
				{   
					@include("../data/admin/ping.php");
					$u='http://';
					$u.=$_SERVER['HTTP_HOST'];
					$u.=getContentLink($tid,$v_id,"",date('Y-n',$v_addtime),$v_enname);
					$urls = array($u);
					$api = 'http://data.zz.baidu.com/urls?site=';
					$api.= $weburl;
					$api.= '&token=';
					$api.= $token;
					$ch = curl_init();
					$options =  array(
						CURLOPT_URL => $api,
						CURLOPT_POST => true,
						CURLOPT_RETURNTRANSFER => true,
						CURLOPT_POSTFIELDS => implode("\n", $urls),
						CURLOPT_HTTPHEADER => array('Content-Type: text/plain'),
					);
					curl_setopt_array($ch, $options);
					$result = curl_exec($ch);
				}
					selectMsg("添加成功,是否继续添加","admin_video.php?action=add","admin_video.php");

				
			}
			else
			{
				$gerr = $dsql->GetError();
				ShowMsg("把数据保存到数据库主表 `sea_data` 时出错。".str_replace('"','',$gerr),"javascript:;");
				exit();
			}
		break;
		case "edit":
			$v_id = isset($v_id) && is_numeric($v_id) ? $v_id : 0;
			$v_extratype=isset($_POST['v_type_extra'])?implode(",",$_POST['v_type_extra']):''; //获取扩展分类数组
			$v_jq=isset($_POST['v_jqtype_extra'])?implode(",",$_POST['v_jqtype_extra']):''; //获取扩展分类数组

			// 保存前读取旧图片地址，用于清理已替换的 OSS 对象
			$oldPics = $dsql->GetOne("select v_pic,v_spic,v_gpic from sea_data where v_id=".$v_id);
	
			$updateSql = "tid = '$tid',v_name = '$v_name',v_letter = '$v_letter',v_state = '$v_state',v_topic = '$v_topic',v_hit = '$v_hit',v_money = '$v_money',v_vip = '$v_vip',v_rank = '$v_rank',v_actor = '$v_actor',v_color = '$v_color',v_publishyear = '$v_publishyear',v_publisharea = '$v_publisharea',v_pic = '$v_pic',v_spic = '$v_spic',v_gpic = '$v_gpic',v_note = '$v_note',v_tags = '$v_tags',v_lang='$v_lang',v_director='$v_director',v_enname='$v_enname',v_extratype='$v_extratype',v_jq='$v_jq',v_nickname='$v_nickname',v_reweek='$v_reweek',v_douban='$v_douban',v_mtime='$v_mtime',v_imdb='$v_imdb',v_tvs='$v_tvs',v_company='$v_company',v_dayhit='$v_dayhit',v_weekhit='$v_weekhit',v_monthhit='$v_monthhit',v_len='$v_len',v_total='$v_total',v_score='$v_score',v_scorenum='$v_scorenum',v_ver='$v_ver',v_psd='$v_psd',v_try='$v_try',v_longtxt='$v_longtxt',v_digg='$v_digg',v_tread='$v_tread'";
			if(!empty($isupdatetime)) $updateSql .= ",v_addtime='$v_addtime'";
			$updateSql = "update sea_data set ".$updateSql." where v_id=".$v_id;
			if(!$dsql->ExecuteNoneQuery($updateSql))
			{
				ShowMsg('更新影片出错，请检查',-1);
				exit();
			}
			if(!$dsql->ExecuteNoneQuery("update `sea_content` set `body`='$v_content' where v_id='$v_id'"))
			{
				ShowMsg("更新影片内容时出错，请检查原因！",-1);
				exit();
			}
			if(!$dsql->ExecuteNoneQuery("update `sea_playdata` set `body`='$v_playdata',`body1`='$v_downdata' where v_id='$v_id'"))
			{
				ShowMsg("更新影片播放数据时出错，请检查原因！",-1);
				exit();
			}

			// 图片地址已替换时，清理旧的 OSS 对象（仅删除本项目对象存储中的地址）
			if(is_array($oldPics))
			{
				$newPics = array('v_pic'=>$v_pic, 'v_spic'=>$v_spic, 'v_gpic'=>$v_gpic);
				foreach($newPics as $picField=>$newPic)
				{
					$newPic = trim((string)$newPic);
					$oldPic = isset($oldPics[$picField]) ? trim((string)$oldPics[$picField]) : '';
					if($oldPic !== '' && $newPic !== '' && $oldPic !== $newPic && SeaStorageManager::isOwnUrl($oldPic))
					{
						SeaUploadService::deleteFile($oldPic);
					}
				}
			}
			$v_oldtags = $v_oldtags ? strtolower(addslashes($v_oldtags)) : '';
			updatetags($v_id, $v_tags, $v_oldtags);
			meili_sync_video($v_id, 'upsert');
			
			//推送更新
				if(!empty($ping))	
				{   
					@include("../data/admin/ping.php");
					$u='http://';
					$u.=$_SERVER['HTTP_HOST'];
					$u.=getContentLink($tid,$v_id,"",date('Y-n',$v_addtime),$v_enname);
					$urls = array($u);
					$api = 'http://data.zz.baidu.com/update?site=';
					$api.= $weburl;
					$api.= '&token=';
					$api.= $token;
					$ch = curl_init();
					$options =  array(
						CURLOPT_URL => $api,
						CURLOPT_POST => true,
						CURLOPT_RETURNTRANSFER => true,
						CURLOPT_POSTFIELDS => implode("\n", $urls),
						CURLOPT_HTTPHEADER => array('Content-Type: text/plain'),
					);
					curl_setopt_array($ch, $options);
					$result = curl_exec($ch);
				}
			$v_back='admin_video.php?action=edit&id='.$v_id;
			if($cfg_runmode=='0'){
				$trow = $dsql->GetOne("select ishidden from sea_type where tid=".$tid);
				$trow=is_array($trow)?$trow:array(); if($trow['ishidden']==1){
					ShowMsg("影片更新成功",$v_back);
					exit();
				}else{
					ShowMsg("影片更新成功，转向生成页面！","admin_makehtml.php?action=single&id=".$v_id."&from=".urlencode($v_back));
					exit();
				}
			}else{
				ShowMsg("影片更新成功",$v_back);
				exit();
			}
			break;
	}
}
elseif($action=="lock")
{
	$back=$Pirurl;
	$id = isset($id) && is_numeric($id) ? $id : 0;
	$dsql->ExecuteNoneQuery("update `sea_data` set v_isunion = '1' where v_id='$id'");
	meili_sync_video($id, 'upsert');
	ShowMsg("影片锁定成功",$back);
	exit();
}
elseif($action=="unlock")
{
	$back=$Pirurl;
	$id = isset($id) && is_numeric($id) ? $id : 0;
	$dsql->ExecuteNoneQuery("update `sea_data` set v_isunion = '0' where v_id='$id'");
	meili_sync_video($id, 'upsert');
	ShowMsg("影片解锁成功",$back);
	exit();
}
elseif($action=="lockall")
{
	$back=$Pirurl;
	if(empty($e_id))
	{
		ShowMsg("请选择需要锁定/解锁的影片","-1");
		exit();
	}
	$dsql->SetQuery("select v_id,v_isunion from `sea_data` where v_id in (".implode(',',$e_id).")");
	$dsql->Execute("lockdata");
	while($rs = $dsql->GetArray("lockdata"))
	{
		$dsql->ExecuteNoneQuery("update `sea_data` set v_isunion = '".($rs['v_isunion']==1?0:1)."' where v_id=".$rs['v_id']);
	}
	meili_sync_videos(array_map('intval', (array)$e_id), 'upsert');
	ShowMsg("影片锁定/解锁成功",$back);
	exit();
}
elseif($action=="del")
{
	$back=$Pirurl;
	$id = isset($id) && is_numeric($id) ? $id : 0;
	$vtypeAndPic=$dsql->GetOne("select tid,v_pic,v_addtime,v_enname from sea_data where v_id=".$id);
	$vtypeAndPic=is_array($vtypeAndPic)?$vtypeAndPic:array(); $vtype=$vtypeAndPic['tid'];
	$vpic=$vtypeAndPic['v_pic'];
	if(strpos($vpic,'uploads/')===0) delFile("../".$vpic);
	//delContentFile($vtype,$id,date('Y-n',$vtypeAndPic['v_addtime']),$vtypeAndPic['v_enname']);
	$dsql->ExecuteNoneQuery("delete from sea_data where v_id=".$id);
	$dsql->ExecuteNoneQuery("delete From `sea_content` where v_id='$id'");
	$dsql->ExecuteNoneQuery("delete From `sea_playdata` where v_id='$id'");
	$dsql->ExecuteNoneQuery("delete From `sea_v_episode` where v_id='$id'");
	$dsql->ExecuteNoneQuery("delete From `sea_v_role` where v_id='$id'");
	$dsql->ExecuteNoneQuery("delete From `sea_v_cast` where v_id='$id'");
	clearTypeCache();
	meili_sync_video($id, 'delete');
	ShowMsg("影片删除成功",$back);
	exit();
}
elseif($action=="restoreall")
{
	$back=$Pirurl;
	if(empty($e_id))
	{
		ShowMsg("请选择需要还原的影片","-1");
		exit();
	}
	$ids = implode(',',$e_id);
	$sqlStr="update sea_data set v_recycled=0 where v_id in(".$ids.")";
	$dsql->ExecuteNoneQuery($sqlStr);
	meili_sync_videos(array_map('intval', (array)$e_id), 'upsert');
	ShowMsg("还原操作成功",$back);
	exit();


}
elseif($action=="delall")
{
	$back=$Pirurl;
	if(empty($e_id))
	{
		ShowMsg("请选择需要删除的影片","-1");
		exit();
	}
	
	foreach($e_id as $id){
	$vtypeAndPic=$dsql->GetOne("select tid,v_pic,v_addtime,v_enname from sea_data where v_id=".$id);
	$vtypeAndPic=is_array($vtypeAndPic)?$vtypeAndPic:array(); $vtype=$vtypeAndPic['tid'];
	$vpic=$vtypeAndPic['v_pic'];
	if(strpos($vpic,'uploads/')===0) delFile("../".$vpic);
	//delContentFile($vtype,$id,date('Y-n',$vtypeAndPic['v_addtime']),$vtypeAndPic['v_enname']);
	}
	
	$ids = implode(',',$e_id);
	/*$sqlStr="select v_id,tid,v_enname,v_addtime from sea_data where v_id in(".$ids.")";
	$dsql->SetQuery($sqlStr);
	$dsql->Execute('video_delall');
	while($row=$dsql->GetObject('video_delall'))
	{
		delContentFile($row->tid,$row->v_id,date('Y-n',$row->v_addtime),$row->v_enname);
	}*/
	$dsql->ExecuteNoneQuery("delete from sea_data where v_id in(".$ids.")");
	$dsql->ExecuteNoneQuery("delete From `sea_content` where v_id in(".$ids.")");
	$dsql->ExecuteNoneQuery("delete From `sea_playdata` where v_id in(".$ids.")");
	$dsql->ExecuteNoneQuery("delete From `sea_v_episode` where v_id in(".$ids.")");
	$dsql->ExecuteNoneQuery("delete From `sea_v_role` where v_id in(".$ids.")");
	$dsql->ExecuteNoneQuery("delete From `sea_v_cast` where v_id in(".$ids.")");
	clearTypeCache();
	meili_sync_videos(array_map('intval', (array)$e_id), 'delete');
	ShowMsg("影片删除成功",$back);
	exit();
}
elseif($action=="psettopic")
{
	$back=$Pirurl;
	if(empty($e_id))
	{
		ShowMsg("请选择需要设置专题的影片","-1");
		exit();
	}
	$ids = implode(',',$e_id);
	$dsql->ExecuteNoneQuery("update sea_data set v_topic=".$ptopic." where v_id in(".$ids.")");
	meili_sync_videos(array_map('intval', (array)$e_id), 'upsert');
	ShowMsg("专题操作成功",$back);
	exit();
}
elseif($action=="psettype")
{
	$back=$Pirurl;
	if(empty($e_id))
	{
		ShowMsg("请选择需要移动分类的影片","-1");
		exit();
	}
	$ids = implode(',',$e_id);
	$dsql->ExecuteNoneQuery("update sea_data set tid=".$movetype." where v_id in(".$ids.")");
	meili_sync_videos(array_map('intval', (array)$e_id), 'upsert');
	ShowMsg("批量移动影片成功",$back);
	exit();
}
elseif($action=="deltypedata")
{
	$back=$Pirurl;
	$movetype = isset($movetype) && is_numeric($movetype) ? $movetype : 0;
	$dsql->ExecuteNoneQuery("delete e from `sea_v_episode` e inner join sea_data d on d.v_id=e.v_id where d.tid=".$movetype);
	$dsql->ExecuteNoneQuery("delete r from `sea_v_role` r inner join sea_data d on d.v_id=r.v_id where d.tid=".$movetype);
	$dsql->ExecuteNoneQuery("delete c from `sea_v_cast` c inner join sea_data d on d.v_id=c.v_id where d.tid=".$movetype);
	$delIds = array();
	$dsql->SetQuery("select v_id from sea_data where tid=".$movetype);
	$dsql->Execute('meili_del_type_videos');
	while ($delRow = $dsql->GetArray('meili_del_type_videos')) {
		$delIds[] = intval($delRow['v_id']);
	}
	$dsql->ExecuteNoneQuery("delete from sea_data where tid=".$movetype);
	if ($delIds) {
		meili_sync_videos($delIds, 'delete');
	}
	ShowMsg("删除分类数据成功",$back);
	exit();
}
elseif($action=="hide")
{
	$back=$Pirurl;
	if(empty($id))
	{
		ShowMsg("请选择需要隐藏的影片","-1");
		exit();
	}
	$dsql->ExecuteNoneQuery("update sea_data set v_recycled=1 where v_id=".$id);
	meili_sync_video($id, 'upsert');
	ShowMsg("隐藏影片成功",$back);
	exit();
	
		
}
elseif($action=="restore")
{
	$back=$Pirurl;
	if(empty($id))
	{
		ShowMsg("请选择需要还原的影片","-1");
		exit();
	}
	$dsql->ExecuteNoneQuery("update sea_data set v_recycled=0 where v_id=".$id);
	meili_sync_video($id, 'upsert');
	ShowMsg("还原影片成功",$back);
	exit();	
}
elseif($action=="ai_help")
{
	header('Content-Type: application/json; charset=utf-8');
	$question = isset($_POST['question']) ? trim($_POST['question']) : '';
	$context  = isset($_POST['context'])  ? trim($_POST['context'])  : '';
	$result = deepseek_ask_help($question, $context);
	if(!$result['ok'])
	{
		echo json_encode(array('ok'=>false, 'error'=>$result['error']), JSON_UNESCAPED_UNICODE);
		exit;
	}
	echo json_encode(array('ok'=>true, 'answer'=>$result['answer']), JSON_UNESCAPED_UNICODE);
	exit;
}
elseif($action=="ai_fetch")
{
	header('Content-Type: application/json; charset=utf-8');
	$__aiCfg = deepseek_load_config();
	if($__aiCfg['open'] !== 'on' || empty(deepseek_ai_active_providers($__aiCfg)))
	{
		echo json_encode(array('ok'=>false,'error'=>'AI 功能未开启'), JSON_UNESCAPED_UNICODE);
		exit;
	}
	@set_time_limit(600);
	$vname = isset($_POST['v_name']) ? trim($_POST['v_name']) : '';
	if($vname === '')
	{
		echo json_encode(array('ok'=>false, 'error'=>'影片名称不能为空'), JSON_UNESCAPED_UNICODE);
		exit;
	}

	$scopeRaw = isset($_POST['scope']) ? trim($_POST['scope']) : 'basic,content';
	$scope = array();
	foreach(explode(',', $scopeRaw) as $one)
	{
		$one = trim($one);
		if(in_array($one, array('basic','content','episode','role','cast'), true)) $scope[$one] = 1;
	}
	if(empty($scope)) $scope = array('basic'=>1, 'content'=>1);

	// 站内已知资料与真实集数：给 AI 消歧，并按真实集数限制分集上限
	$vid = isset($_POST['v_id']) ? intval($_POST['v_id']) : 0;
	$aiMeta = array();
	if($vid > 0)
	{
		$vrow = $dsql->GetOne("SELECT v_publishyear,v_publisharea,v_actor,v_director,v_jq FROM sea_data WHERE v_id={$vid}");
		if(is_array($vrow))
		{
			$aiMeta['year']     = intval($vrow['v_publishyear']) > 0 ? intval($vrow['v_publishyear']) : '';
			$aiMeta['area']     = isset($vrow['v_publisharea']) ? trim($vrow['v_publisharea']) : '';
			$aiMeta['actor']    = isset($vrow['v_actor']) ? trim($vrow['v_actor']) : '';
			$aiMeta['director'] = isset($vrow['v_director']) ? trim($vrow['v_director']) : '';
			$aiMeta['jqtype']   = isset($vrow['v_jq']) ? trim($vrow['v_jq']) : '';
		}
	}
	// 表单当前值优先（未保存也能参与消歧）
	foreach(array('year'=>'v_publishyear','area'=>'v_publisharea','actor'=>'v_actor','director'=>'v_director') as $__k=>$__f)
	{
		$__v = isset($_POST[$__f]) ? trim(strip_tags($_POST[$__f])) : '';
		if($__v !== '') $aiMeta[$__k] = $__v;
	}

	$totalEp = 0;
	if($vid > 0)
	{
		$playRow = $dsql->GetOne("SELECT body FROM sea_playdata WHERE v_id={$vid}");
		$totalEp = ai_playdata_episode_count(is_array($playRow) && isset($playRow['body']) ? $playRow['body'] : '');
	}
	$aiMeta['episodes'] = $totalEp;

	$out = array(
		'ok'       => true,
		'data'     => null,
		'episodes' => array(),
		'roles'    => array(),
		'warnings' => array(),
	);

	// 基本资料 / 内容介绍
	if(isset($scope['basic']) || isset($scope['content']))
	{
		// TMDB 优先，未配置或不可用时改用 AI
		$result = ai_tmdb_fetch_video($vname, $aiMeta);
		if(empty($result['ok'])) $result = deepseek_fetch_video($vname, $aiMeta);
		if($result['ok'])
		{
			if(!empty($result['mismatch']))
			{
				$refTitle = isset($result['ref']['title']) ? $result['ref']['title'] : '其他作品';
				$refYear  = isset($result['ref']['year']) ? $result['ref']['year'] : '年份不明';
				$out['warnings'][] = '基本资料：AI 识别为《'.$refTitle.'》（'.$refYear.'），与站内资料不一致，已跳过';
			}
			else
			{
				$data = $result['data'];
				$out['data'] = array(
					'directors'     => $data['directors'],
					'actors'        => $data['actors'],
					'keywords'      => $data['keywords'],
					'jqtype'        => $data['jqtype'],
					'release_year'  => $data['release_year'],
					'language'      => $data['language'],
					'region'        => $data['region'],
					'douban_score'  => $data['douban_score'],
					'description'   => $data['description'],
				);
			}
		}
		else
		{
			$out['warnings'][] = '基本资料/' . $result['error'];
		}
	}

	// 分集剧情
	if(isset($scope['episode']))
	{
		// TMDB 优先，未配置或不可用时改用 AI
		$result = ai_tmdb_fetch_episodes($vname, $aiMeta, $totalEp);
		if(empty($result['ok'])) $result = deepseek_fetch_episodes($vname, $aiMeta, $totalEp);
		if($result['ok'])
		{
			if(!empty($result['mismatch']))
			{
				$refTitle = isset($result['ref']['title']) ? $result['ref']['title'] : '其他作品';
				$refYear  = isset($result['ref']['year']) ? $result['ref']['year'] : '年份不明';
				$out['warnings'][] = '分集剧情：AI 识别为《'.$refTitle.'》（'.$refYear.'），与站内资料不一致，已跳过';
			}
			else
			{
				$out['episodes'] = $result['episodes'];
				if(!empty($result['partial']) && !empty($result['error'])) $out['warnings'][] = '分集剧情（已获取部分）/' . $result['error'];
			}
		}
		else $out['warnings'][] = '分集剧情/' . $result['error'];
	}

	// 角色表 / 演员表 共用一次角色生成
	if(isset($scope['role']) || isset($scope['cast']))
	{
		// TMDB 定角色/演员 + AI 补角色简介；TMDB 不可用时改用纯 AI
		$result = ai_fetch_roles_hybrid($vname, $aiMeta);
		if(empty($result['ok'])) $result = deepseek_fetch_roles($vname, $aiMeta);
		if($result['ok'])
		{
			if(!empty($result['mismatch']))
			{
				$refTitle = isset($result['ref']['title']) ? $result['ref']['title'] : '其他作品';
				$refYear  = isset($result['ref']['year']) ? $result['ref']['year'] : '年份不明';
				$out['warnings'][] = '角色/演员：AI 识别为《'.$refTitle.'》（'.$refYear.'），与站内资料不一致，已跳过';
			}
			else
			{
				$out['roles'] = $result['roles'];
			}
		}
		else $out['warnings'][] = '角色/演员/' . $result['error'];
	}

	if($out['data'] === null && empty($out['episodes']) && empty($out['roles']) && !empty($out['warnings']))
	{
		$out['ok'] = false;
		$out['error'] = implode('；', $out['warnings']);
	}

	echo json_encode($out, JSON_UNESCAPED_UNICODE);
	exit;
}
else
{
	include(sea_ADMIN.'/templets/admin_video_main.htm');
	exit();
}

function getAreaSelect($selectName,$strSelect,$areaId)
{
	$publishareatxt=sea_DATA."/admin/publisharea.txt";
	$publisharea = array();
	if(filesize($publishareatxt)>0)
	{
		$publisharea = file($publishareatxt);
	}
	$str = '<select name="select1" id="select1"  onChange="v_publisharea.value=select1.value;v_publisharea.select()">';
	if(!empty($strSelect)) $str .= "<option value=''>".$strSelect."</option>";
	foreach($publisharea as &$area)
	{
		$area=str_replace("\r\n","",$area);
		if(!empty($areaId) && ($area==$areaId)) $str .= "<option value='".$area."' selected>$area</option>";
		else $str .= "<option value='".$area."'>$area</option>";
	}
	if(!in_array($areaId,$publisharea)&&!empty($areaId))
	$str .= "<option value='".$areaId."' selected>$areaId</option>";
	$str .= '</select><input type="text" style="width:60px;" value="'.$areaId.'" name="v_publisharea">';
	return $str;
}

function getYuyanSelect($selectName,$strSelect,$yuyanId)
{
	$publishareatxt=sea_DATA."/admin/publishyuyan.txt";
	$publisharea = array();
	if(filesize($publishareatxt)>0)
	{
		$publisharea = file($publishareatxt);
	}
	$str = '<select name="select2" id="select2" onChange="v_lang.value=select2.value;v_lang.select()">';
	if(!empty($strSelect)) $str .= "<option value=''>".$strSelect."</option>";
	foreach($publisharea as &$area)
	{
		$area=str_replace("\r\n","",$area);
		if(!empty($yuyanId) && ($area==$yuyanId)) $str .= "<option value='".$area."' selected>$area</option>";
		else $str .= "<option value='".$area."'>$area</option>";
	}
	if(!in_array($yuyanId,$publisharea)&&!empty($yuyanId))
	$str .= "<option value='".$yuyanId."' selected>$yuyanId</option>";
	$str .= '</select><input type="text" style="width:60px;" value="'.$yuyanId.'" name="v_lang">';
	return $str;

}


function getYearSelect($selectName,$strSelect,$yearId)
{
	$publishyeartxt=sea_DATA."/admin/publishyear.txt";
	$publishyear = array();
	if(filesize($publishyeartxt)>0)
	{
		$publishyear = file($publishyeartxt);
	}
	$str = '<select name="select3" id="select3"  onChange="v_publishyear.value=select3.value;v_publishyear.select()">';
	if(!empty($strSelect)) $str .= "<option value=''>".$strSelect."</option>";
	foreach($publishyear as &$year)
	{
		$year=str_replace("\r\n","",$year);
		if(!empty($yearId) && ($year==$yearId)) $str .= "<option value='".$year."' selected>$year</option>";
		else $str .= "<option value='".$year."'>$year</option>";
	}
	if(!in_array($yearId,$publishyear)&&!empty($yearId))
	$str .= "<option value='".$yearId."' selected>$yearId</option>";
	$str .= '</select><input type="text" style="width:60px;" value="'.$yearId.'" name="v_publishyear">';
	return $str;
}

function getVerSelect($selectName,$strSelect,$verId)
{
	$vertxt=sea_DATA."/admin/verlist.txt";
	$ver = array();
	if(filesize($vertxt)>0)
	{
		$ver = file($vertxt);
	}
	$str = '<select name="select4" id="select4"  onChange="v_ver.value=select4.value;v_ver.select()">';
	if(!empty($strSelect)) $str .= "<option value=''>".$strSelect."</option>";
	foreach($ver as &$v)
	{
		$v=str_replace("\r\n","",$v);
		if(!empty($verId) && ($v==$verId)) $str .= "<option value='".$v."' selected>$v</option>";
		else $str .= "<option value='".$v."'>$v</option>";
	}
	if(!in_array($verId,$ver)&&!empty($verId))
	$str .= "<option value='".$verId."' selected>$verId</option>";
	$str .= '</select><input type="text" style="width:60px;" value="'.$verId.'" name="v_ver">';
	return $str;
}

function makeRankSelect($selectName,$strSelect,$rankId)
{
	global $dsql,$cfg_iscache;
	$sql="select `rank`,membername from sea_arcrank order by id asc";
	if($cfg_iscache){
	$mycachefile=md5('array_Rank_Lists_all');
	setCache($mycachefile,$sql);
	$rows=getCache($mycachefile);
	}else{
	$rows=array();
	$dsql->SetQuery($sql);
	$dsql->Execute('al');
	while($rowr=$dsql->GetObject('al'))
	{
	$rows[]=$rowr;
	}
	unset($rowr);
	}
	$str = "<select name='".$selectName."' >";
	if(!empty($strSelect)) $str .= "<option value=''>".$strSelect."</option>";
	foreach($rows as $row)
	{
		if(!empty($rankId) && ($row->rank==$rankId)) $str .= "<option value='".$row->rank."' selected>$row->membername</option>";
		$str .= "<option value='".$row->rank."'>$row->membername</option>";
	}
	$str .= "</select>";
	return $str;
}

function makePlayerSelect($flag)
{
	$playerArray=array();
	$m_file = sea_DATA."/admin/playerKinds.xml";
	$allstr = '';
	$xml = simplexml_load_file($m_file);
	if(!$xml){$xml = simplexml_load_string(file_get_contents($m_file));}
	$i = 0;
	$a = 0;
	foreach($xml as $player){
		$i++;
		if($flag==$player['flag']){
			$selectstr=" selected";
			}else{
			$selectstr="";
			}
			$allstr .="<option value='".$player['flag']."' $selectstr>".$player['flag']."</option>";
			
	}
return $allstr;
}

function makedownSelect($flag)
{
	$playerArray=array();
	$m_file = sea_DATA."/admin/downKinds.xml";
	
	$allstr = '';
	$xml = simplexml_load_file($m_file);
	if(!$xml){$xml = simplexml_load_string(file_get_contents($m_file));}
	$i = 0;
	$a = 0;
	foreach($xml as $player){
		$i++;
		if($flag==$player['flag']){
			$selectstr=" selected";
			}else{
			$selectstr="";
			}
			$allstr .="<option value='".$player['flag']."' $selectstr>".$player['flag']."</option>";
			
	}
return $allstr;
}

function dwonUrlForm($downurl,$downfrom)
{
	$rstr='';
	foreach($downurl as $k=>$v)
	{
	$v = trim($v);
	if($v!='')
	{
	$rstr=$rstr.repairStr($v,'down').', ';
	}else{
	$rstr=$rstr.', ';
	}
	}
return rtrim($rstr, ", ");
}

function repairUrlForm($playurl,$playfrom)
{
	$rstr='';
	if (count((array)$playurl)!=count((array)$playfrom))
	{
		ShowMsg("未为每个数据选择数据来源！","-1");
		return ;
	}
	foreach($playurl as $k=>$v)
	{
	$v = trim($v);
	if($v!='')
	{
	$rstr=$rstr.repairStr($v,getReferedId($playfrom[$k])).', ';
	}else{
	$rstr=$rstr.', ';
	}
	}
return rtrim($rstr, ", ");
}

function repairStr($vstr,$playfrom)
{
	// 兼容 CRLF / LF / CR 换行，统一后再按行拆分剧集，避免仅 LF 提交时多集地址粘连
	$vstr = str_replace(array("\r\n","\r"), "\n", (string)$vstr);
	$vstr = explode("\n", $vstr);
	$vstr = array_values(array_filter($vstr, function($line){ return trim($line) !== ''; }));
	$stru="";
	foreach($vstr as $j=>$playurl)
	{
	$strurl = explode('$',$playurl);
	$i=count($strurl);
	if ($i==1){
	$jj=$j+1;
	$stru=$stru.'第'.$jj.'集$'.$playurl.'$'.$playfrom.chr(13).chr(10);
	}elseif ($i==2){
	$stru=$stru.$playurl.'$'.$playfrom.chr(13).chr(10);
	}else{
	$stru=$stru.$playurl.chr(13).chr(10);
	}
	}
return $stru;
}

function transferUrl($fromStr,$playStr)
{
	$playStr = (string)$playStr;
	$fromStr = (array)$fromStr;
	$playStr=str_replace(array("$$","#"),"",$playStr);
	$playStr=str_replace(array("\r\n","\r"),"\n",$playStr);
	$playStr=str_replace("\n","#",$playStr);
	$playStr=rtrim(rtrim($playStr, ","),"#");
	$fromArray=$fromStr;
	$playArray=explode(", ",$playStr);
	$fromLen=count((array)$fromArray);
	$playLen=count($playArray);
/*	if($fromLen!=$playLen){
		ShowMsg("来源或者地址没有填写完整！","-1");
		exit;
	}
	if($fromLen==0){
		$transferUrl=trim($fromArray[0])."$$".trim(rtrim($playArray[0],"#"));
		return  $transferUrl;
	}*/
	$resultStr="";
	/*for($i=1;$i<=$fromLen;$i++){
		$j=$i-1;
		if(empty($fromArray[$i]) and !empty($playArray[$j])){
			ShowMsg("来源没有填写完整！$i","-1");
			exit;
		}elseif($playArray[$j]=='')
		{	
			$resultStr.='';
		}
		else{
			$resultStr=$resultStr.trim($fromArray[$i])."$$".trim(rtrim($playArray[$j],"#"))."$$$";
		}
	}*/
	$j=0;
	foreach($fromArray as $i=>$from)
	{
		
		if(empty($from) and !empty($playArray[$j])){
			ShowMsg("来源没有填写完整！$i","-1");
			exit;
		}elseif($playArray[$j]=='')
		{	
			$resultStr.='';
		}
		else{
			$resultStr=$resultStr.trim($from)."$$".trim(rtrim($playArray[$j],"#"))."$$$";
		}
		$j++;
	}
	$transferUrl=rtrim($resultStr,"$$$");
	return  $transferUrl;
}

function clearTypeCache()
{
	if (function_exists('sea_clear_type_cache')) {
		sea_clear_type_cache();
		return;
	}
	global $cfg_iscache,$cfg_cachemark;
	if($cfg_iscache)
	{
		$TypeCacheFile=sea_DATA."/cache/".$cfg_cachemark.md5('array_Type_Lists_all').".inc";
		if(is_file($TypeCacheFile)) unlink($TypeCacheFile);
	}
}

function addtags($v_tags,$v_id)
{
	global $dsql;
	if($v_tags)
	{
		if(strpos($v_tags,',')>0)
		{
			$tagdb = explode(',', $v_tags);
		}else{
			$tagdb = explode(' ', $v_tags);
		}
		$tagnum = count($tagdb);
		for($i=0; $i<$tagnum; $i++)
		{
			$tagdb[$i] = trim($tagdb[$i]);
			if ($tagdb[$i]) 
			{
				$tag = $dsql->GetOne("SELECT tagid,vids FROM sea_tags WHERE tag='$tagdb[$i]'");
				if(!$tag) {
					$dsql->ExecuteNoneQuery("INSERT INTO sea_tags (tag,usenum,vids) VALUES ('$tagdb[$i]', '1', '$v_id')");
				}else{
					$tag=is_array($tag)?$tag:array(); $vids = $tag['vids'].','.$v_id;
					$dsql->ExecuteNoneQuery("UPDATE sea_tags SET usenum=usenum+1, vids='$vids' WHERE tag='$tagdb[$i]'");
				}
			}
			unset($vids);
		}
	}
}

function makeTopicOptions($strSelect)
{
	global $dsql,$cfg_iscache;
	$sql="select id,name from sea_topic order by sort asc";
	if($cfg_iscache){
	$mycachefile=md5('array_Topic_Lists_all');
	setCache($mycachefile,$sql);
	$rows=getCache($mycachefile);
	}else{
	$rows=array();
	$dsql->SetQuery($sql);
	$dsql->Execute('al');
	while($rowr=$dsql->GetObject('al'))
	{
	$rows[]=$rowr;
	}
	unset($rowr);
	}
	if(count($rows)==0) $str = "<option value='-1'>".$strSelect."</option>";
	foreach($rows as $row)
	{
		$str .= "<option value='".$row->id."'>$row->name</option>";
	}
	return $str;
}

function isVideoMake($v_id,$contentUrl)
{
	$contentUrl=str_replace($GLOBALS['cfg_cmspath'],'',$contentUrl);
	echo "<a href=\"admin_makehtml.php?action=single&id=$v_id\">";
	if(file_exists('..'.$contentUrl)){
		echo "<img src='img/yes.gif' border='0' title='点击生成HTML' />";
	}else{
		echo "<img src='img/no.gif' border='0' title='点击生成HTML' />";
	}
	echo "</a>";
}

// 修改Tags并处理数量
function updatetags($videoid, $newkeywords, $oldkeywords) {
	global $dsql;
	if (substr($newkeywords, -1) == ',') {
		$newkeywords = substr($newkeywords, 0, strlen($newkeywords)-1);
	}
	$arrtag		= explode(',', $newkeywords);
	$arrold		= explode(',', $oldkeywords);
	$arrtag_num	= count($arrtag);
	$arrold_num	= count($arrold);

	for($i=0; $i<$arrtag_num; $i++) {
		if (!in_array($arrtag[$i], $arrold)) {
			$arrtag[$i] = trim($arrtag[$i]);
			if ($arrtag[$i]) {
				$tag  = $dsql->GetOne("SELECT tagid,vids FROM sea_tags WHERE tag='$arrtag[$i]'");
				if(!$tag) {
					$dsql->ExecuteNoneQuery("INSERT INTO sea_tags (tag,usenum,vids) VALUES ('$arrtag[$i]', '1', '$videoid')");
				} else {						
					$tag=is_array($tag)?$tag:array(); $vids = $tag['vids'].','.$videoid;
					$dsql->ExecuteNoneQuery("UPDATE sea_tags SET usenum=usenum+1, vids='$vids' WHERE tag='$arrtag[$i]'");
				}
			}
		}
		unset($aids);
	}

	for($i=0; $i<$arrold_num; $i++) {
		if ($arrold[$i] && !in_array($arrold[$i], $arrtag)) {
			$tag = $dsql->GetOne("SELECT vids FROM sea_tags WHERE tag='$arrold[$i]'");
			$tag=is_array($tag)?$tag:array(); $tag['vids'] = str_replace(','.$videoid, '', $tag['vids']);
			$tag['vids'] = str_replace($videoid.',', '', $tag['vids']);
			$dsql->ExecuteNoneQuery("UPDATE sea_tags SET usenum=usenum-1, vids='".$tag['vids']."' WHERE tag='$arrold[$i]'");
		}
	}
	$dsql->ExecuteNoneQuery("DELETE FROM sea_tags WHERE usenum='0'");
}

/*function delContentFile($v_type,$v_id,$sdate,$enname)
{
	$contentPath=getContentLink($v_type,$v_id,"",$sdate,$enname);
	if(!empty($contentPath)){
		delFile('..'.$contentPath);
	}
}*/

function zzget($txt)
{
	if($txt=='area'){$txt=sea_DATA."/admin/publisharea.txt";}
	elseif($txt=='year'){$txt=sea_DATA."/admin/publishyear.txt";}
	elseif($txt=='yuyan'){$txt=sea_DATA."/admin/publishyuyan.txt";}
	elseif($txt=='ver'){$txt=sea_DATA."/admin/verlist.txt";}
	else{return '<option value=0>无内容</option>';exit();}
	$cc = array();
	$str = '';
	if(filesize($txt)>0)
	{
		$cc = file($txt);
	}
	if(!empty($strSelect)) $str .= "<option value=''>".$strSelect."</option>";
	foreach($cc as &$cc)
	{
		$cc=str_replace("\r\n","",$cc);
		$str .= "<option value='".$cc."'>$cc</option>";
	}
	return $str;
}

function getjqs($type=0)
{
	global $dsql,$cfg_iscache;
	$sql="select tid,upid,tname,ishidden,-1 as tcount from sea_jqtype group by tid,upid,tname,ishidden order by upid asc,tid asc";
	$rows=array();
	$dsql->SetQuery($sql);
	$dsql->Execute('al');
	while($rowr=$dsql->GetObject('al'))
	{
	$rows[]=$rowr;
	}
	unset($rowr);
	return $rows;
}

function getjqsOnCache($type=0)
{
	global $cfg_iscache;
	static $gadminjqtypelist0;
	static $gadminjqtypelist1;
	$cacheName="obj_get_admin_jqtype_list_".$type;
	if(!is_array(${'gadminjqtypelist'.$type}))
	{
		if($cfg_iscache){
			if (chkFileCache($cacheName)){${'gadminjqtypelist'.$type}=unserialize(getFileCache($cacheName));}else{${'gadminjqtypelist'.$type}=getjqs($type);setFileCache($cacheName,serialize(${'gadminjqtypelist'.$type}));}	
		}else{
			${'gadminjqtypelist'.$type}=getjqs($type);
		}
	}
	return ${'gadminjqtypelist'.$type};
}

function getjqslectADD($type=0)
{
	$rows=getjqsOnCache();
	foreach($rows as $row)
	{
		
			if($row->tptype==$tptype)
			{
				echo "<input name=v_jqtype_extra[] type=checkbox value=".$row->tname.">".$row->tname."&nbsp;&nbsp;";
				
			}
		
	}
}

function getjqslectEDIT($topId, $separateStr, $span, $compareValue, $tptype=0)
{
	$tlist=getjqsOnCache();

	if($compareValue==""){
$ids_arr=array();}else{
$ids_arr = preg_split('[,]',$compareValue);}

	// 用于记录哪些 compareValue 已经在 tlist 中出现过
	$found_arr=array();

	foreach($tlist as $row)
	{
			$selectedStr="";
			for($i=0;$i<count($ids_arr);$i++)
			{
				if ($row->tname==$ids_arr[$i]){
					$selectedStr=" checked=checked";
					$found_arr[$ids_arr[$i]]=true;
					break;
					}
			}

			echo "<label class='tag-label'><input name=v_jqtype_extra[] type=checkbox value=".$row->tname." ".$selectedStr."> <span class='tag-text'>".$row->tname."</span></label>";
	}

	// 如果已有列表没有本影片的剧情分类，则在最后增加该剧情分类显示
	if(!empty($ids_arr)){
		foreach($ids_arr as $val){
			$val=trim($val);
			if($val!=='' && !isset($found_arr[$val])){
				echo "<label class='tag-label'><input name=v_jqtype_extra[] type=checkbox value=\"".$val."\" checked=checked> <span class='tag-text'>".$val."</span></label>";
			}
		}
	}
}

function makeTypeOption2_Beautify($topId,$separateStr,$tptype=0)
{
	$tlist=getTypeListsOnCache($tptype);
	if ($topId!=0){$separateStr.=$separateStr;}else{$separateStr="";}
	foreach($tlist as $row)
	{
		if($row->upid==$topId)
		{
			echo "<label class='tag-label'><input name=v_type_extra[] type=checkbox value=".$row->tid."> <span class='tag-text'>".$row->tname."</span></label>";
			makeTypeOption2_Beautify($row->tid,$separateStr,$tptype);
		}
	}
}

function getjqslectADD_Beautify()
{
	$rows=getjqsOnCache();
	foreach($rows as $row)
	{
		echo "<label class='tag-label'><input name=v_jqtype_extra[] type=checkbox value=".$row->tname."> <span class='tag-text'>".$row->tname."</span></label>";
	}
}
?>
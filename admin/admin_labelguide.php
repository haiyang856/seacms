<?php 
require_once(dirname(__FILE__)."/config.php");
CheckPurview('');

/**
 * 输出视频/文章分类 JSON，供标签向导生成分类下拉
 * @param int $tptype 0=视频分类 1=文章分类
 */
function labelguide_type_json($tptype = 0)
{
	$rows = getTypeListsOnCache($tptype);
	$out = array();
	foreach($rows as $row)
	{
		$out[] = array(
			'id'   => (string)$row->tid,
			'upid' => (string)$row->upid,
			'name' => $row->tname
		);
	}
	echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}

/**
 * 输出专题 JSON，供专题相关标签生成下拉
 */
function labelguide_topic_json()
{
	global $dsql;
	$sql = "select id,name from sea_topic order by sort asc";
	$rows = array();
	$dsql->SetQuery($sql);
	$dsql->Execute('al');
	while($row = $dsql->GetObject('al'))
	{
		$rows[] = array('id' => (string)$row->id, 'name' => $row->name);
	}
	echo json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}

include(sea_ADMIN.'/templets/admin_labelguide.htm');
exit();
?>

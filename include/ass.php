<?php
require_once __DIR__ . '/session_runtime.php';

require_once(__DIR__."/common.php");
require_once(sea_INC."/main.class.php");
// 该端点以 <script> JSONP 方式被播放器加载，需声明 JavaScript 类型以兼容 nosniff 安全响应头
if (!headers_sent()) {
	header('Content-Type: application/javascript; charset=utf-8');
}

//参数过滤(FILTER_SANITIZE_STRING 已在 PHP 8 中移除,改用显式校验)
$cb = preg_match('/^[A-Za-z0-9_]{1,100}$/', $_GET['cb'] ?? '') ? $_GET['cb'] : 'callback';
$wd = isset($_GET['wd']) ? trim(strip_tags($_GET['wd'])) : '';
$url = isset($_GET['url']) ? filter_var($_GET['url'], FILTER_SANITIZE_URL) : '';
$vid=intval($_GET['vid'] ?? 0);
$vfrom=$_GET['vfrom'] ?? '';
$vpart=intval($_GET['vpart'] ?? 0)+1;

$sug=array('q'=>"",'p'=>false,'s'=>array(''));

if($wd=='' && $url=='')
{
   $sug['p']=true;
   $sug['q']="input error！";
   echo $cb."(".json_encode($sug).");" ;
   exit();
}

$myObj = new SetQuerybyseacms();

if($wd!=''){
	
	$sug['q']=$wd;
	$sug['s']=$myObj->Querykey($wd,"v_name",10);
	
	}elseif($url!=''){
	$sug['q']=$url;
	$sug['s']=$myObj->Queryurl($vid,$vfrom,$vpart);
	
}

echo $myObj->out_json($cb,$sug);

//seacms 查询类 by nohacks.cn
class SetQuerybyseacms
{
  public $dsql;

  public function Querykey($keyword,$key,$num)
  
   {

	global $dsql,$cfg_iscache,$cfg_search_type;
	
	if($cfg_search_type =='0'){return '搜索系统已关闭！';	}

	$rows=array();
	
	$this->dsql = $dsql;
	
	//转义 LIKE 通配符与反斜杠，再按当前数据库连接转义字符串，避免 SQL 注入
	$likeKeyword = str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), (string)$keyword);
	$likeKeyword = $this->dsql->realescape($likeKeyword);
	
    $sql = "SELECT * FROM `sea_data` WHERE `v_name` like '%".$likeKeyword."%'";

    if (!is_null($num)) { $sql=$sql."LIMIT 0,".intval($num)."";}
				
	  //执行查询
		 $this->dsql->SetQuery($sql);
         $this->dsql->Execute('zz');
		 $aa=$this->dsql->GetTotalRow('zz');
                               
			if($aa>0){
									
				  while($row = $this->dsql->GetAssoc('zz'))
					    {
																	
						 $rows[]=$row[$key];
									
					    }
								
						 unset($rowr);
                     }
         		 
	  return $rows;
  }
  
   public function Queryurl($vid,$from,$part)
  
   {
   	
   	global $dsql,$cfg_pointsname;

		//echo $url.$vid.$vfrom,$vpart;
   		$row=$dsql->GetOne("SELECT * FROM `sea_playdata` WHERE `v_id` ='$vid'");
		
       //来源分组
        $row=is_array($row)?$row:array(); $fromArray1=explode("$$$",$row['body']); $fromArray2=explode("$$",$fromArray1[$from]);
       
       //剧集分组
        $pratArray=explode("#",$fromArray2[1]);
        
       //取所有地址
       foreach ($pratArray as $key=>$val){
      	
      	   $Array=explode("$",$val);
      	 
      	   $urlArray[$key]=$Array[1];
      	 
        }
	  $houz=getfileSuffix();
	  
	$row2=$dsql->GetOne("SELECT tid,v_vip,v_try,v_money FROM sea_data where v_id=".$vid);
	$row2=is_array($row2)?$row2:array(); $vip=$row2['v_vip'];
	$try=$row2['v_try'];
	$vType=$row2['tid'];
	$jifen=$row2['v_money'];
	if($jifen=="" OR empty($jifen)){$jifen=0;}
	if($starget!=""){
		$target=" target=\"".$starget."\"";
	}else{
		$target=" target=\"_blank\"";
	}
	$urlArray2=$pratArray;
	$urlCount=count($urlArray2);
	
	//检测授权
	if(getUserAuth($vType, "pay")){$isauth='y';}else{$isauth='n';}
	
	if(strpos($vip,'s')!==false)
	{
		$vips=str_ireplace('s', "", $vip);
		$viparr=array_flip(array_slice($urlArray2,0,$vips,true));
	}
	elseif(strpos($vip,'e')!==false)
	{
		$vipe=str_ireplace('e', "", $vip);
		$vipes=$urlCount - $vipe;
		$viparr=array_flip(array_slice($urlArray2,$vipes,$vipe,true));
	}
	elseif(strpos($vip,'a')!==false)
	{
			$viparr=array_flip(array_slice($urlArray2,0,$urlCount,true));
	}
	elseif(strpos($vip,'f')!==false)
	{
		$vips=str_ireplace('f', "", $vip);
		$viparr=array_flip(array_slice($urlArray2,$vips,NULL,true));
	}
	else
	{
		$viparr2=explode(',',$vip);
		foreach ($viparr2 as $value)
		{
		  $viparr[]=intval($value)-1;
		}
	}
	
$uid = intval($_SESSION['sea_user_id'] ?? 0);

	$dsql->SetQuery("SELECT vfrom FROM sea_buy where vid='$vid' and uid='$uid'");
	$dsql->Execute('vipdel');
	while($rowvipdel=$dsql->GetObject('vipdel'))
            {
                   $vipdelarr[] = $rowvipdel->vfrom;
            }
	  
	  if(empty($viparr)){$viparr=array(-1,-2);}
	  if(empty($vipdelarr)){$vipdelarr=array(-1);}
	  $viparr2=array_diff($viparr,$vipdelarr);
      return  array('num'=>sizeof($urlArray),'part'=>$part,'url'=>$urlArray[$prat],'video'=>$urlArray,'houz'=>$houz,'vipp'=>$viparr2,'try'=>$try,'jifen'=>$jifen,'jifenname'=>$cfg_pointsname,'isauth'=>$isauth);

     return '';

   }
  
     public function out_json($Callback,$data)
  
   {
	   $str=$Callback."(".json_encode($data).");" ;
	    
	   return  $str;
	   	    
   }
	   	   
  }
				
?> 




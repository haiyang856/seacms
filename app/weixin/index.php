<?php
require_once dirname(__DIR__) . '/php-bootstrap.php';

$seaRoot = dirname(__DIR__, 2);
require_once $seaRoot . '/include/common.php';
require_once $seaRoot . '/include/main.class.php';
require_once $seaRoot . '/include/link.func.php';
require_once $seaRoot . '/data/admin/weixin.php';
require_once $seaRoot . '/data/common.inc.php';
//////////////////////////////////
define('SINA_APPKEY', 'dwztoken'); // PHP8: 裸常量按字符串字面量处理
function curlQuery($url) {
    $addHead = array(
        "Content-type: application/json"
    );
    $curl_obj = curl_init();
    curl_setopt($curl_obj, CURLOPT_URL, $url);
    curl_setopt($curl_obj, CURLOPT_HTTPHEADER, $addHead);
    curl_setopt($curl_obj, CURLOPT_HEADER, 0);
    curl_setopt($curl_obj, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($curl_obj, CURLOPT_TIMEOUT, 15);
    $result = curl_exec($curl_obj);
    return $result;
}
function sinaShortenUrl($long_url) {
   
    $url = 'http://api.t.sina.com.cn/short_url/shorten.json?source=' . SINA_APPKEY . '&url_long=' . $long_url;
    $result = curlQuery($url);
    $json = json_decode($result);
    if (isset($json->error) || !isset($json[0]->url_short) || $json[0]->url_short == '')
        return $long_url;
    else
        return $json[0]->url_short;
}

////////////////////////////////

if (defined('isopen') && isopen === 'n') {
    header('Content-Type: text/plain; charset=utf-8');
    die('微信接口已关闭，请联系管理员开启！');
}
define('TOKEN', 'weixin');
class wechatCallbackapiTest
{
	public $dsql;

	public function CheckUrl($url)
	{		
	return preg_match('/(http|https|ftp):\/\/[\w.]+[\w\/]*[\w.]*\??[\w=&\+\%]*/is',$url);	
	}
	public function valid()
    {
        $echoStr = isset($_GET["echostr"]) ? $_GET["echostr"] : '';
        // 所有请求（含普通消息与事件）统一先校验微信签名
        if (!$this->checkSignature()) {
            http_response_code(403);
            exit('Forbidden');
        }
        if ($echoStr == "") {
            $this->responseMsg();
        } else {
            echo $echoStr;
            exit;
        }
    }
	
   
    public function responseMsg()
    {
		global $dsql;
		$this->dsql = $dsql;
		$postStr = (string)file_get_contents('php://input');
		if ($postStr !== ''){
				$previousUseErrors = libxml_use_internal_errors(true);
              	$postObj = simplexml_load_string($postStr, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
              	libxml_clear_errors();
              	libxml_use_internal_errors($previousUseErrors);
              	if ($postObj === false) { echo 'success'; exit; }
                $fromUsername = (string)($postObj->FromUserName ?? '');
                $toUsername = (string)($postObj->ToUserName ?? '');
                $keyword = trim((string)($postObj->Content ?? ''));

				$event = (string)($postObj->Event ?? '');
                $time = time();
                $textTpl = "<xml>
							<ToUserName><![CDATA[%s]]></ToUserName>
							<FromUserName><![CDATA[%s]]></FromUserName>
							<CreateTime>%s</CreateTime>
							<MsgType><![CDATA[%s]]></MsgType>
							<Content><![CDATA[%s]]></Content>
							<FuncFlag>0</FuncFlag>
							</xml>";    		
				switch($postObj->MsgType)
				{
					case 'event':
						if($event == 'subscribe')
						{
						//关注后的回复
							$contentStr = follow;
							$msgType = 'text';
							$textTpl = sprintf($textTpl, $fromUsername, $toUsername, $time, $msgType, $contentStr);
							echo $textTpl;
						}
						break;
					case 'text':
						if($keyword !="帮助" and $keyword !="留言" and $keyword !=msg1a  and $keyword !=msg2a  and $keyword !=msg3a  and $keyword !=msg4a  and $keyword !=msg5a and !is_numeric($keyword) and substr($keyword , 0 , 4) !="http")
						{	
							$newsTpl = "<xml>
							<ToUserName><![CDATA[%s]]></ToUserName>
							<FromUserName><![CDATA[%s]]></FromUserName>
							<CreateTime>%s</CreateTime>
							<MsgType><![CDATA[news]]></MsgType>
							<ArticleCount>1</ArticleCount>
							<Articles>
							<item>
							<Title><![CDATA[%s]]></Title> 
							<Description><![CDATA[%s]]></Description>
							<PicUrl><![CDATA[%s]]></PicUrl>
							<Url><![CDATA[%s]]></Url>
							</item>							
							</Articles>
							</xml>";
									

									$txt = '';
									$safeKeyword = mysqli_real_escape_string($this->dsql->linkID, $keyword);
									$sql = "SELECT * FROM `sea_data` WHERE `v_name` like '%".$safeKeyword."%' LIMIT 0,".max(1, (int)sql_num);
							        $this->dsql->SetQuery($sql);
						            $this->dsql->Execute('zz');
									//$itemCount = 0;
									$aa=$this->dsql->GetTotalRow('zz');

								if($aa>0){
								while($row = $this->dsql->GetAssoc('zz'))
								{
									$title = "".$row['v_name']."";
									$des ="";
									$rq=date('Y-n',$row['v_addtime']);
									if(topage == "d")
									{$url =url.getContentLink($row['tid'],$row['v_id'],'',$rq,$row['v_enname']);}
									else
                                    {
										require_once dirname(__DIR__, 2) . '/data/config.cache.inc.php';
										$url =url."/video/?".$row['v_id']."-0-0".$GLOBALS['cfg_filesuffix2'];}
									
									 // 检测图片是否本地									
									if($this->CheckUrl("".$row['v_pic']."")){										
										$picUrl1 ="".$row['v_pic']."";										
									}else{										
										$picUrl1 =url."/".$row['v_pic'];
										}
									// 添加更多链接									
									//if ($itemCount==(sql_num-1) ) {
																				
							         //$title='更多请点击>>';
								     //$url="".url."/search.php?searchword=".$keyword."";
							   																	
								   //}
								//$contentStr .= sprintf($newsTplItem, $title, $des, $picUrl1,$url);
									if(dwz=='y'){$url=sinaShortenUrl($url);}
									$txt .= "<a href='".$url."'>·".$title."</a>\n";					
									//++$itemCount;	
								}							
								//$newsTplHeader = sprintf($newsTplHeader, $fromUsername, $toUsername, $time, $itemCount);
								//$resultStr =  $newsTplHeader. $contentStr. $newsTplFooter;
								$url2=url."/search.php?searchword=".urlencode($keyword);
								if(dwz=='y'){$url2=sinaShortenUrl($url2);}
								$contentStr = $txt."<a href='".$url2."'>【搜索更多...】</a>";

								$msgType = 'text';
								$resultStr = sprintf($textTpl, $fromUsername, $toUsername, $time, $msgType, $contentStr);
							
								echo $resultStr; 
								}
								else
								{
									$newsTpl = "<xml>
										<ToUserName><![CDATA[%s]]></ToUserName>
										<FromUserName><![CDATA[%s]]></FromUserName>
										<CreateTime>%s</CreateTime>
										<MsgType><![CDATA[news]]></MsgType>
										<ArticleCount>1</ArticleCount>
										<Articles>
										<item>
										<Title><![CDATA[%s]]></Title> 
										<Description><![CDATA[%s]]></Description>
										<PicUrl><![CDATA[%s]]></PicUrl>
										<Url><![CDATA[%s]]></Url>
										</item>							
										</Articles>
										</xml>";						
								
								//没有查找到的时候的回复
										$title = noc;										
										$des1 ="";										
										$picUrl1 =dpic;										
										$url="".url."/gbook.php";
										if(dwz=='y'){$url=sinaShortenUrl($url);}
										$resultStr= sprintf($newsTpl, $fromUsername, $toUsername, $time, $title, $des1, $picUrl1, $url) ;
									    echo $resultStr; 	

								}
				
									
								}
						elseif(is_numeric($keyword))
						{
							$newsTpl = "<xml>
							<ToUserName><![CDATA[%s]]></ToUserName>
							<FromUserName><![CDATA[%s]]></FromUserName>
							<CreateTime>%s</CreateTime>
							<MsgType><![CDATA[news]]></MsgType>
							<ArticleCount>1</ArticleCount>
							<Articles>
							<item>
							<Title><![CDATA[%s]]></Title> 
							<Description><![CDATA[%s]]></Description>
							<PicUrl><![CDATA[%s]]></PicUrl>
							<Url><![CDATA[%s]]></Url>
							</item>							
							</Articles>
							</xml>";	
							
							$videoId = (int)$keyword;
							$row=$this->dsql->GetOne("SELECT `v_name`,`v_psd` FROM `sea_data` WHERE `v_id` =$videoId");
							$vname=$row['v_name'] ?? '';
							if(empty($vname) OR $vname==NULL)
							{$txt="该视频ID不存在。";}
							elseif(($row['v_psd'] ?? '') === '')
							{$txt="视频《".$vname."》不需要密码。";}
							else
							{$txt="视频《".$vname."》已设置观看密码，请登录站点后在视频详情页按提示验证观看。";}
						
							$contentStr = "$txt";

							$msgType = 'text';
							$resultStr = sprintf($textTpl, $fromUsername, $toUsername, $time, $msgType, $contentStr);
							echo $resultStr;
						}
						else
						{
							$newsTpl = "<xml>
							<ToUserName><![CDATA[%s]]></ToUserName>
							<FromUserName><![CDATA[%s]]></FromUserName>
							<CreateTime>%s</CreateTime>
							<MsgType><![CDATA[news]]></MsgType>
							<ArticleCount>1</ArticleCount>
							<Articles>
							<item>
							<Title><![CDATA[%s]]></Title> 
							<Description><![CDATA[%s]]></Description>
							<PicUrl><![CDATA[%s]]></PicUrl>
							<Url><![CDATA[%s]]></Url>
							</item>							
							</Articles>
							</xml>";	
 						
						if($keyword==msg1a)						
						{			
						 $contentStr = msg1b;
						 $msgType = 'text';
						 $textTpl = sprintf($textTpl, $fromUsername, $toUsername, $time, $msgType, $contentStr);
						 echo $textTpl;
						}
						if($keyword==msg2a)						
						{			
						 $contentStr = msg2b;
						 $msgType = 'text';
						 $textTpl = sprintf($textTpl, $fromUsername, $toUsername, $time, $msgType, $contentStr);
						 echo $textTpl;
						}
						if($keyword==msg3a)						
						{			
						 $contentStr = msg3b;
						 $msgType = 'text';
						 $textTpl = sprintf($textTpl, $fromUsername, $toUsername, $time, $msgType, $contentStr);
						 echo $textTpl;
						}
						if($keyword==msg4a)						
						{			
						 $contentStr = msg4b;
						 $msgType = 'text';
						 $textTpl = sprintf($textTpl, $fromUsername, $toUsername, $time, $msgType, $contentStr);
						 echo $textTpl;
						}
						if($keyword==msg5a)						
						{			
						 $contentStr = msg5b;
						 $msgType = 'text';
						 $textTpl = sprintf($textTpl, $fromUsername, $toUsername, $time, $msgType, $contentStr);
						 echo $textTpl;
						}
						
						if($keyword=="帮助")
						
						{			
						 $contentStr = help;
						 $msgType = 'text';
						 $textTpl = sprintf($textTpl, $fromUsername, $toUsername, $time, $msgType, $contentStr);
						 echo $textTpl;						
						}						
						
						if($keyword=="留言")
						{
										$title = '点击进入留言本';
										
										$des1 ="";
										//图片地址
										$picUrl1 =dpic;
										//跳转链接
										$url="".url."/gbook.php";
										if(dwz=='y'){$url=sinaShortenUrl($url);}
										$resultStr= sprintf($newsTpl, $fromUsername, $toUsername, $time, $title, $des1, $picUrl1, $url) ;
									
										echo $resultStr; 	
						}
						
						//VIP播放									
						if($this->CheckUrl(".$keyword."))
					    {
										
										
								       $title = '点击开始播放';
										
										$des1 ="";
										//图片地址
										$picUrl1 =dpic;
										//跳转链接
										$url="".ckmov_url."".$keyword."";

										$resultStr= sprintf($newsTpl, $fromUsername, $toUsername, $time, $title, $des1, $picUrl1, $url) ;
									
										echo $resultStr; 		
													
																													
					 }
						
						
						
						
							$contentStr = help;

							$msgType = 'text';
							$resultStr = sprintf($textTpl, $fromUsername, $toUsername, $time, $msgType, $contentStr);
							echo $resultStr;
						}					
						
						
						break;
					default:
						break;
				}						

        }else {
        	echo "你好！欢迎进入".title."微信公众号";
        	exit;
        }
    }
		
	private function checkSignature()
	{
        // you must define TOKEN by yourself
        if (!defined("TOKEN")) {
            throw new Exception('TOKEN is not defined!');
        }
        
        $signature = isset($_GET["signature"]) && is_string($_GET["signature"]) ? $_GET["signature"] : '';
        $timestamp = isset($_GET["timestamp"]) && is_string($_GET["timestamp"]) ? $_GET["timestamp"] : '';
        $nonce = isset($_GET["nonce"]) && is_string($_GET["nonce"]) ? $_GET["nonce"] : '';
        if($signature === '' || $timestamp === '' || $nonce === '' || !ctype_digit($timestamp)){
            return false;
        }
        // 校验时间戳有效期，降低重放风险
        if(abs(time() - intval($timestamp)) > 600){
            return false;
        }
		$token = TOKEN;
		$tmpArr = array($token, $timestamp, $nonce);
        // use SORT_STRING rule
		sort($tmpArr, SORT_STRING);
		$tmpStr = sha1( implode( $tmpArr ) );
		
		return hash_equals($tmpStr, $signature);
	}
}

$wechatObj = new wechatCallbackapiTest();
$wechatObj->valid();

?>
<?php
require_once __DIR__ . '/session_runtime.php';
if (! defined ( 'sea_INC' )) {
	exit ( "Request Error!" );
}
require_once(dirname(__FILE__) . '/template_expr.php');

if (! function_exists ( 'meili_news_search_ids' )) {
	require_once (dirname ( __FILE__ ) . '/meili_search.php');
}

$t1 = ExecTime ();

class MainClass_Template {
	public $dsql;
	public $templateDir;
	function __construct() {
		global $dsql, $cfg_basedir, $cfg_df_style, $cfg_df_html,$cfg_mskin,$cfg_df_mstyle;
		$this->dsql = $dsql;
		if($GLOBALS['cfg_mskin']==0 OR $GLOBALS['cfg_mskin']==3 OR $GLOBALS['cfg_mskin']==4 OR $GLOBALS['isMobile']==0)
		{$this->templateDir = $cfg_basedir . "templets/" . $cfg_df_style . "/" . $cfg_df_html . "/";}
		if($GLOBALS['cfg_mskin']!=0 AND $GLOBALS['cfg_mskin']!=3 AND $GLOBALS['cfg_mskin']!=4  AND $GLOBALS['isMobile']==1)
		{$this->templateDir = $cfg_basedir . "templets/" . $cfg_df_mstyle . "/" . $cfg_df_html . "/";}
	}
	function parseTopAndFoot($content) {
		global $cfg_gbookstart;
		$content = str_replace ( "{seacms:top}", loadFile ( $this->templateDir . "head.html" ), $content );
		$content = str_replace ( "{seacms:foot}", loadFile ( $this->templateDir . "foot.html" ), $content );
		if (strpos ( $content, "{seacms:load " )) {
			preg_match_all ( "/{seacms:load (.*?)}/is", $content, $matches );
			foreach ( $matches [1] as $k => $match ) {
				$m = trim ( $match );
				if (file_exists ( $this->templateDir . $m )) {
					$content = str_replace ( $matches [0] [$k], $this->parseStrip ( loadFile ( $this->templateDir . $m ) ), $content );
				}
			}
		}
		if($GLOBALS['cfg_mskin']==0 OR $GLOBALS['cfg_mskin']==3 OR $GLOBALS['cfg_mskin']==4 OR $GLOBALS['isMobile']==0)
		{$content = str_replace ( "images/", "/" . $GLOBALS ['cfg_cmspath'] . "templets/" . $GLOBALS ['cfg_df_style'] . "/images/", $content );}
		if($GLOBALS['cfg_mskin']!=0 AND $GLOBALS['cfg_mskin']!=3 AND $GLOBALS['cfg_mskin']!=4  AND $GLOBALS['isMobile']==1)
		{$content = str_replace ( "images/", "/" . $GLOBALS ['cfg_cmspath'] . "templets/" . $GLOBALS ['cfg_df_mstyle'] . "/images/", $content );}
		if ($cfg_gbookstart) {
			$content = str_replace ( "{seacms:gbook}", "/{seacms:sitepath}gbook.php", $content );
		} else {
			$content = str_replace ( "{seacms:gbook}", "/{seacms:sitepath}gbook.php", $content );
		}
		// AI 搜索入口：仅总开关与独立 AI 搜索开关同时开启时显示
		if (strpos ( $content, "{seacms:ai_search_" ) !== false) {
			require_once ( dirname ( __FILE__ ) . '/ai_recommend_config.php' );
			$__aiRecCfg = ai_rec_config ();
			$__aiSearchEnabled = ! empty ( $__aiRecCfg ['search_enabled'] );
			$content = str_replace ( "{seacms:ai_search_head_item}", $__aiSearchEnabled ? '<p class="ai" data-action="/ai_search.php">AI 搜索</p>' : '', $content );
			$content = str_replace ( "{seacms:ai_search_top_btn}", $__aiSearchEnabled ? '<a class="btn btn-sm btn-default pull-right" id="aiSearchEntry" href="/ai_search.php">AI 智能找片</a>' : '', $content );
			$content = str_replace ( "{seacms:ai_search_zero_tip}", $__aiSearchEnabled ? '<div id="aiZeroTip" class="myui-panel myui-panel-bg clearfix" style="display:none;margin-bottom:15px;"><div class="myui-panel-box clearfix" style="padding:18px;"><p style="margin:0 0 10px;">没有找到相关影片？让 AI 帮你换个方向找片。</p><a id="aiZeroLink" class="btn btn-sm btn-warm" href="/ai_search.php">让 AI 帮你找片</a></div></div>' : '', $content );
		}
		$content = $this->parseStrip ( $content );
		return $content;
	}
	function parseSelf($content) {
		if (strpos ( $content, '{self:' ) === false) {
			return $content;
		} else {
			global $cfg_issqlcache;
			$labelRule = buildregx ( "{self:(.*?)}", "is" );
			preg_match_all ( $labelRule, $content, $sar );
			$sql = "select tagname,tagcontent from sea_mytag";
			if ($cfg_issqlcache) {
				$mycachefile = md5 ( 'mytag' );
				setCache ( $mycachefile, $sql );
				$rows = getCache ( $mycachefile );
			} else {
				$rows = array ();
				$this->dsql->SetQuery ( $sql );
				$this->dsql->Execute ( 'parseSelf' );
				while ( $rowr = $this->dsql->GetObject ( 'parseSelf' ) ) {
					$rows [] = $rowr;
				}
				unset ( $rowr );
			}
			$trow = array ();
			foreach ( $rows as $row ) {
				$singleAttrValue = explode ( "$$$", $row->tagcontent );
				$singleLength = count ( $singleAttrValue );
				if ($singleLength > 0) {
					$singleNum = mt_rand ( 0, $singleLength - 1 );
					$trow [$row->tagname] = $singleAttrValue [$singleNum];
				} else {
					$trow [$row->tagname] = $row->tagcontent;
				}
			}
			
			$arlen = count ( $sar [1] );
			for($m = 0; $m < $arlen; $m ++) {
				$labelName = trim ( $sar [1] [$m] );
				if (isset ( $trow [$labelName] )) {
					$content = str_replace ( $sar [0] [$m], $trow [$labelName], $content );
				}
			}
			return $content;
		}
	}
	function parseStrip($content) {
		if (strpos ( $content, "{/seacms:strip}" ) === false) {
			return $content;
		} else {
			preg_match_all ( "@(<script.*?>.*?</script>)@is", $content, $scptMch );
			$i = - 1;
			$scptArr = array ();
			foreach ( $scptMch [1] as $scpt ) {
				$i ++;
				$scptArr [] = $scpt;
				$content = str_replace ( $scpt, "<[script." . $i . "]>", $content );
			}
			preg_match_all ( "@{seacms:strip}(.*?){/seacms:strip}@is", $content, $matches );
			foreach ( $matches [1] as $k => $match ) {
				$content = str_replace ( $matches [0] [$k], preg_replace ( "/[\t ]*[\r\n]+[\t ]*/is", "", $match ), $content );
			}
			if ($i > - 1) {
				for($i; $i >= 0; $i --) {
					$content = str_replace ( "<[script." . $i . "]>", $scptArr [$i], $content );
				}
			}
			return $content;
		}
	}
	function parseGlobal($content) {
		if (strpos ( $content, '{seacms:letterlist}' ) > 0)
			$content = str_replace ( "{seacms:letterlist}", getletterlist (), $content );
		if (strpos ( $content, '{seacms:indexlink}' ) > 0)
			$content = str_replace ( "{seacms:indexlink}", getIndexLink (), $content );
		if (strpos ( $content, '{seacms:newslink}' ) > 0)
			$content = str_replace ( "{seacms:newslink}", getnewsxLink (), $content );
		if (strpos ( $content, '{seacms:topiclink}' ) > 0)
			$content = str_replace ( "{seacms:topiclink}", getTopicIndexLink ( 1 ), $content );
		$content = str_replace ( "{seacms:siteurl}", $GLOBALS ['cfg_basehost'], $content );
		$content = str_replace ( "{seacms:sitepath}", $GLOBALS ['cfg_cmspath'], $content );
		$content = str_replace ( "{seacms:adfolder}", $GLOBALS ['cfg_ads_dir'], $content );
		$content = str_replace ( "{seacms:sitename}", $GLOBALS ['cfg_webname'], $content );
		$content = str_replace ( "{seacms:kami}", $GLOBALS ['cfg_kami'] ?? '', $content );
		$content = str_replace ( "{seacms:ewm}", $GLOBALS ['cfg_ewm'], $content );
		$content = str_replace ( "{seacms:copyright}", decodeHtml ( $GLOBALS ['cfg_powerby'] ), $content );
		$content = str_replace ( "{seacms:des}", decodeHtml ( $GLOBALS ['cfg_description'] ), $content );
		$content = str_replace ( "{seacms:sitevisitjs}", stripslashes ( $GLOBALS ['cfg_sitevisitejs'] ), $content );
		$content = str_replace ( "{seacms:sitenotice}", decodeHtml ( $GLOBALS ['cfg_site_notice'] ), $content );
		$content = str_replace ( "{seacms:vipname}", $_SESSION['sea_user_name'] ?? '', $content );
		$content = str_replace ( "{seacms:vipid}", $_SESSION['sea_user_id'] ?? '', $content );
		$content = str_replace ( "{seacms:vipgid}", $_SESSION['sea_user_group'] ?? '', $content );
		if (strpos ( $content, "{seacms:hotkeywords" ) !== false) {
			$labelHaveLen = buildregx ( "{seacms:hotkeywords\s+len=(\d+)?\s*}", "is" );
			preg_match_all ( $labelHaveLen, $content, $labelHaveLenar );
			$HaveLenarcount = count ( $labelHaveLenar [0] );
			if ($HaveLenarcount) {
				for($hm = 0; $hm < $HaveLenarcount; $hm ++) {
					$strLen = $labelHaveLenar [1] [$hm];
					$strByLen = lib_hotwords ( $strLen );
					$content = str_replace ( $labelHaveLenar [0] [$hm], $strByLen, $content );
				}
			} else {
				$content = str_replace ( "{seacms:hotkeywords}", lib_hotwords (), $content );
			}
		}
		$content = str_replace ( "{seacms:keywords}", site_keywords (), $content );
		// $content=str_replace("{seacms:beian}",$GLOBALS['cfg_beian'],$content);
		if (strpos ( $content, '{seacms:allcount}' ) > 0)
			$content = str_replace ( "{seacms:allcount}", getDataCount ( "all" ), $content );
		if (strpos ( $content, '{seacms:daycount}' ) > 0)
			$content = str_replace ( "{seacms:daycount}", getDataCount ( "day" ), $content );
		if (strpos ( $content, '{seacms:allcountnews}' ) > 0)
			$content = str_replace ( "{seacms:allcountnews}", getNewsDataCount ( "all" ), $content );
		if (strpos ( $content, '{seacms:daycountnews}' ) > 0)
			$content = str_replace ( "{seacms:daycountnews}", getNewsDataCount ( "day" ), $content );
		
		$content = $this->parseSlide ( $content );
		$content = $this->parseCascadeList ( $content, 'type' );
		$content = $this->parseCascadeList ( $content, 'year' );
		$content = $this->parseCascadeList ( $content, 'area' );
		$content = $this->parseCascadeList ( $content, 'letter' );
		$content = $this->parseCascadeList ( $content, 'lang' );
		$content = $this->parseCascadeList ( $content, 'jq' );
		$content = $this->parseCascadeList ( $content, 'state' );
		$content = $this->parseCascadeList ( $content, 'ver' );
		$content = $this->parseCascadeList ( $content, 'money' );
		if ($GLOBALS ['cfg_runmode'] == '0')
			$content = str_replace ( "{seacms:runinfo}", "", $content );
		$content = str_replace ( "{seacms:shang}", '<a href="#" onclick="shang(prePage,sssss)">上一集</a>', $content );
		$content = str_replace ( "{seacms:xia}", '<a href="#" onclick="xia(nextPage,zno)">下一集</a>', $content );
		return $content;
	}
	function parseCascadeList($content, $str = "") {
		global $lang;
		if (strpos ( $content, 'caslist}' ) === false) {
			return $content;
		}
		$labelRule = "{seacms:" . $str . "caslist(.*?)}(.*?){/seacms:" . $str . "caslist}";
		$attrDictionary = array ();
		$labelRule = buildregx ( $labelRule, "is" );
		preg_match_all ( $labelRule, $content, $mar );
		$arlen = count ( $mar [1] );
		for($m = 0; $m < $arlen; $m ++) {
			$loopstrTotal = "";
			$attrStr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $mar [1] [$m] ) );
			$loopstrMenulist = $mar [2] [$m];
			$attrDictionary = $this->parseAttr ( $attrStr );
			$vtype = empty ( $attrDictionary ["type"] ) ? "all" : $attrDictionary ["type"];
			switch (trim ( $str )) {
				case "type" :
				case "sectype" :
					if ($vtype == 'top') {
						$rsArray = getMenuArray ( 0, "upid" );
					} elseif ($vtype == 'all' || $vtype == '') {
						$rsArray = getMenuArray ( 0, "upid", 0, true );
					} else {
						$vtypear = explode ( ',', $vtype );
						foreach ( $vtypear as $vtypestr ) {
							$vtypearr [] = trim ( $vtypestr );
							if (! is_numeric ( trim ( $vtypestr ) ))
								exit ( $lang ['channellistInfo'] ['1'] );
						}
						$vtype = implode ( ',', $vtypearr );
						unset ( $vtypearr );
						$rsArray = getMenuArray ( $vtype, "tid" );
					}
					break;
				case "year" :
					$publishyeartxt = sea_DATA . "/admin/publishyear.txt";
					$publishyear = array ();
					if (filesize ( $publishyeartxt ) > 0) {
						$publishyear = file ( $publishyeartxt );
					}
					$rsArray = $publishyear;
					array_push ( $rsArray, "more" );
					break;
				case "area" :
					$publishareatxt = sea_DATA . "/admin/publisharea.txt";
					$publisharea = array ();
					if (filesize ( $publishareatxt ) > 0) {
						$publisharea = file ( $publishareatxt );
					}
					$rsArray = $publisharea;
					break;
				case "lang" :
					$publishyuyantxt = sea_DATA . "/admin/publishyuyan.txt";
					$publishyuyan = array ();
					if (filesize ( $publishyuyantxt ) > 0) {
						$publishyuyan = file ( $publishyuyantxt );
					}
					$rsArray = $publishyuyan;
					break;
				case "ver" :
					$vertxt = sea_DATA . "/admin/verlist.txt";
					$ver = array ();
					if (filesize ( $vertxt ) > 0) {
						$ver = file ( $vertxt );
					}
					$rsArray = $ver;
					break;
				case "letter" :
					$rsArray = array (
							'A',
							'B',
							'C',
							'D',
							'E',
							'F',
							'G',
							'H',
							'I',
							'J',
							'K',
							'L',
							'M',
							'N',
							'O',
							'P',
							'Q',
							'R',
							'S',
							'T',
							'U',
							'V',
							'W',
							'X',
							'Y',
							'Z',
							'0-9'
					);
					break;
				case "state" :
					$rsArray = array (
							'w',
							'l'
					);
					break;
				case "money" :
					$rsArray = array (
							's',
							'm'
					);
					break;
				case "jq" :
					$sql = "select tname from sea_jqtype where ishidden=0";
					$this->dsql->SetQuery ( $sql );
					$this->dsql->Execute ( 'zz' );
					while ( $rowr = $this->dsql->GetObject ( 'zz' ) ) {
						$rows [] = $rowr->tname;
					}
					$rsArray = $rows;
					break;
			}
			$labelRuleField = buildregx ( "\[" . $str . "caslist:(.*?)\]", "is" );
			preg_match_all ( $labelRuleField, $loopstrMenulist, $menuar );
			$matchfieldarr = $menuar [1];
			$matchfieldstrarr = $menuar [0];
			$loopstrTotal = "";
			$i = 1;
			if (is_array ( $rsArray )) {
				foreach ( $rsArray as $row ) {
					$loopstrMlistNew = $loopstrMenulist;
					foreach ( $matchfieldarr as $f => $matchfieldstr ) {
						$matchfieldvalue = $matchfieldstrarr [$f];
						$matchfieldstr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $matchfieldstr ) );
						$fieldName = $matchfieldstr;
						switch (trim ( $fieldName )) {
							case "i" :
								$loopstrMlistNew = str_replace ( $matchfieldvalue, $i, $loopstrMlistNew );
								break;
							case "value" :
								if (trim ( $str ) == "type" || trim ( $str ) == "sectype") {
									$loopstrMlistNew = str_replace ( $matchfieldvalue, trim ( str_replace ( "\r\n", "", $row ['tname'] ) ), $loopstrMlistNew );
								} elseif (trim ( $str ) == "state") {
									if ($row == 'w') {
										$state = "完结";
									} else {
										$state = "连载中";
									}
									$loopstrMlistNew = str_replace ( $matchfieldvalue, trim ( str_replace ( "\r\n", "", $state ) ), $loopstrMlistNew );
								} elseif (trim ( $str ) == "money") {
									if ($row == 's') {
										$money = "收费";
									} else {
										$money = "免费";
									}
									$loopstrMlistNew = str_replace ( $matchfieldvalue, trim ( str_replace ( "\r\n", "", $money ) ), $loopstrMlistNew );
								} else {
									$loopstrMlistNew = str_replace ( $matchfieldvalue, trim ( str_replace ( "\r\n", "", $row ) ), $loopstrMlistNew );
								}
								break;
							case "link" :
								$v = (trim ( $str ) == "type" || trim ( $str ) == "sectype") ? $row ['tid'] : trim ( $row );
								$loopstrMlistNew = str_replace ( $matchfieldvalue, getCascadeLink ( $str, $v,'' ), $loopstrMlistNew );
								break;
							case "tid" :
								$loopstrMlistNew = str_replace ( $matchfieldvalue, $row ['tid'], $loopstrMlistNew );
								break;
						}
					}
					$i = $i + 1;
					$loopstrTotal .= $loopstrMlistNew;
				}
				unset ( $rsArray );
			}
			$content = str_replace ( $mar [0] [$m], $loopstrTotal, $content );
		}
		if (strpos ( $content, "{seacms:sectypecaslist" )) {
			return $this->parseCascadeList ( $content, "sectype" );
		} else {
			return $content;
		}
	}
	function parseSearchItemList($content, $str, $jqupid) {
		if (strpos ( $content, 'itemlist}' ) === false) {
			return $content;
		}
		$labelRule = "{seacms:" . $str . "itemlist(.*?)}(.*?){/seacms:" . $str . "itemlist}";
		$attrDictionary = array ();
		$labelRule = buildregx ( $labelRule, "is" );
		preg_match_all ( $labelRule, $content, $mar );
		$arlen = count ( $mar [1] );
		for($m = 0; $m < $arlen; $m ++) {
			$loopstrTotal = "";
			$attrStr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $mar [1] [$m] ) );
			$loopstrMenulist = $mar [2] [$m];
			$attrDictionary = $this->parseAttr ( $attrStr );
			$vtype = empty ( $attrDictionary ["type"] ) ? "all" : $attrDictionary ["type"];
			switch (trim ( $str )) {
				case "type" :
				case "sectype" :
					if ($vtype == 'top') {
						$rsArray = getMenuArray ( 0, "upid" );
					} elseif ($vtype == 'all') {
						$rsArray = getMenuArray ( 0, "upid", 0, true );
					} else {
						$vtypear = explode ( ',', $vtype );
						foreach ( $vtypear as $vtypestr ) {
							$vtypearr [] = trim ( $vtypestr );
							if (! is_numeric ( trim ( $vtypestr ) ))
								exit ( $lang ['channellistInfo'] ['1'] );
						}
						$vtype = implode ( ',', $vtypearr );
						unset ( $vtypearr );
						$rsArray = getMenuArray ( $vtype, "tid" );
					}
					array_splice ( $rsArray, 0, 0, array (
							array (
									'tid' => '全部',
									'tname' => '全部'
							)
					) );
					break;
				case "year" :
					$publishyeartxt = sea_DATA . "/admin/publishyear.txt";
					$publishyear = array ();
					if (filesize ( $publishyeartxt ) > 0) {
						$publishyear = file ( $publishyeartxt );
					}
					$rsArray = $publishyear;
					array_push ( $rsArray, "more" );
					array_splice ( $rsArray, 0, 0, '全部' );
					break;
				case "ver" :
					$vertxt = sea_DATA . "/admin/verlist.txt";
					$ver = array ();
					if (filesize ( $vertxt ) > 0) {
						$ver = file ( $vertxt );
					}
					$rsArray = $ver;
					array_splice ( $rsArray, 0, 0, '全部' );
					break;
				case "area" :
					$publishareatxt = sea_DATA . "/admin/publisharea.txt";
					$publisharea = array ();
					if (filesize ( $publishareatxt ) > 0) {
						$publisharea = file ( $publishareatxt );
					}
					$rsArray = $publisharea;
					array_splice ( $rsArray, 0, 0, '全部' );
					break;
				case "lang" :
					$publishyuyantxt = sea_DATA . "/admin/publishyuyan.txt";
					$publishyuyan = array ();
					if (filesize ( $publishyuyantxt ) > 0) {
						$publishyuyan = file ( $publishyuyantxt );
					}
					$rsArray = $publishyuyan;
					array_splice ( $rsArray, 0, 0, '全部' );
					break;
				case "letter" :
					$rsArray = array (
							'A',
							'B',
							'C',
							'D',
							'E',
							'F',
							'G',
							'H',
							'I',
							'J',
							'K',
							'L',
							'M',
							'N',
							'O',
							'P',
							'Q',
							'R',
							'S',
							'T',
							'U',
							'V',
							'W',
							'X',
							'Y',
							'Z',
							'0-9'
					);
					array_splice ( $rsArray, 0, 0, '全部' );
					break;
				case "state" :
					$rsArray = array (
							'w',
							'l'
					);
					array_splice ( $rsArray, 0, 0, '全部' );
					break;
				case "money" :
					$rsArray = array (
							's',
							'm'
					);
					array_splice ( $rsArray, 0, 0, '全部' );
					break;
				case "jq" :
					$sql = "select tname from sea_jqtype where ishidden=0 AND upid='$jqupid'";
					$this->dsql->SetQuery ( $sql );
					$this->dsql->Execute ( 'zz' );
					while ( $rowr = $this->dsql->GetObject ( 'zz' ) ) {
						$rows [] = $rowr->tname;
					}
					$rsArray = $rows;
					array_splice ( $rsArray, 0, 0, '全部' );
					break;
			}
			$labelRuleField = buildregx ( "\[" . $str . "itemlist:(.*?)\]", "is" );
			preg_match_all ( $labelRuleField, $loopstrMenulist, $menuar );
			$matchfieldarr = $menuar [1];
			$matchfieldstrarr = $menuar [0];
			$loopstrTotal = "";
			$i = 1;
			if (is_array ( $rsArray )) {
				foreach ( $rsArray as $row ) {
					$loopstrMlistNew = $loopstrMenulist;
					foreach ( $matchfieldarr as $f => $matchfieldstr ) {
						$matchfieldvalue = $matchfieldstrarr [$f];
						$matchfieldstr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $matchfieldstr ) );
						$fieldName = $matchfieldstr;
						switch (trim ( $fieldName )) {
							case "i" :
								$loopstrMlistNew = str_replace ( $matchfieldvalue, $i, $loopstrMlistNew );
								break;
							case "value" :
								if (trim ( $str ) == "type" || trim ( $str ) == "sectype") {
									$loopstrMlistNew = str_replace ( $matchfieldvalue, trim ( str_replace ( "\r\n", "", $row ['tname'] ) ), $loopstrMlistNew );
								} elseIf (trim ( $str ) == "state") {
									if ($row == 'w') {
										$row = "完结";
									} elseif ($row == 'l') {
										$row = "连载中";
									} else {
										$row = "全部";
									}
									$loopstrMlistNew = str_replace ( $matchfieldvalue, trim ( str_replace ( "\r\n", "", $row ) ), $loopstrMlistNew );
								} elseIf (trim ( $str ) == "money") {
									if ($row == 's') {
										$row = "收费";
									} elseif ($row == 'm') {
										$row = "免费";
									} else {
										$row = "全部";
									}
									$loopstrMlistNew = str_replace ( $matchfieldvalue, trim ( str_replace ( "\r\n", "", $row ) ), $loopstrMlistNew );
								} else {
									$loopstrMlistNew = str_replace ( $matchfieldvalue, trim ( str_replace ( "\r\n", "", $row ) ), $loopstrMlistNew );
								}
								break;
							case "link" :
								global $schwhere;
								$v = (trim ( $str ) == "type" || trim ( $str ) == "sectype") ? $row ['tid'] : trim ( $row );
								$loopstrMlistNew = str_replace ( $matchfieldvalue, getItemLink ( $str, $v, $schwhere ), $loopstrMlistNew );
								break;
							case "tid" :
								$loopstrMlistNew = str_replace ( $matchfieldvalue, ($row ['tid'] == "全部" ? '' : $row ['tid']), $loopstrMlistNew );
								break;
						}
					}
					$i = $i + 1;
					$loopstrTotal .= $loopstrMlistNew;
				}
				unset ( $rsArray );
			}
			$content = str_replace ( $mar [0] [$m], $loopstrTotal, $content );
		}
		if (strpos ( $content, "{seacms:sectypeitemlist" )) {
			return $this->parseCascadeList ( $content, "sectype" );
		} else {
			return $content;
		}
	}
	function parseMenuList($content, $str = "", $currentTypeId = -444) {
		$labelRule = "{seacms:" . $str . "menulist(.*?)}(.*?){/seacms:" . $str . "menulist}";
		$attrDictionary = array ();
		$labelRule = buildregx ( $labelRule, "is" );
		preg_match_all ( $labelRule, $content, $mar );
		$arlen = count ( $mar [1] );
		for($m = 0; $m < $arlen; $m ++) {
			$loopstrTotal = "";
			$attrStr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $mar [1] [$m] ) );
			$loopstrMenulist = $mar [2] [$m];
			$attrDictionary = $this->parseAttr ( $attrStr );
			$vtype = empty ( $attrDictionary ["type"] ) ? "top" : $attrDictionary ["type"];
			$vby = $attrDictionary ["by"] ?? '';
			unset ( $attrDictionary );
			switch (trim ( $vtype )) {
				case "top" :
					if ($vby == 'news')
						$rsArray = getMenuArray ( 0, "upid", 1 );
					else
						$rsArray = getMenuArray ( 0, "upid" );
					break;
				case "son" :
					$curUpId = GetTopid ( $currentTypeId );
					$curUpIdnews = GetTopid ( $currentTypeId,1 );

					if ($curUpId != "")
						$curUpId = $curUpId;
					else
						$curUpId = - 444;
					if ($vby == 'news') {
						if ($curUpIdnews != 0) {
							$rsArray = getMenuArray ( $curUpIdnews, "upid", 1 );
						} else {
							$rsArray = getMenuArray ( $currentTypeId, "upid", 1 );
						}
					} else {
						if ($curUpId != 0) {
							$rsArray = getMenuArray ( $curUpId, "upid" );
						} else {
							$rsArray = getMenuArray ( $currentTypeId, "upid" );
						}
					}
					break;
				case "all" :
					if ($vby == 'news') {
						$rsArray = getMenuArray ( 0, "upid", 1, true );
					} else {
						$rsArray = getMenuArray ( 0, "upid", 0, true );
					}
					break;
				default :
					$vtypear = explode ( ',', $vtype );
					foreach ( $vtypear as $vtypestr ) {
						$vtypearr [] = trim ( $vtypestr );
						if (! is_numeric ( trim ( $vtypestr ) ))
							exit ( $lang ['channellistInfo'] ['1'] );
					}
					$vtype = implode ( ',', $vtypearr );
					unset ( $vtypearr );
					if ($vby == 'news') {
						if (empty ( $str )) {
							$rsArray = getMenuArray ( $vtype, "tid", 1 );
						} else {
							$rsArray = getMenuArray ( $vtype, "upid", 1 );
						}
					} else {
						if (empty ( $str )) {
							$rsArray = getMenuArray ( $vtype, "tid" );
						} else {
							$rsArray = getMenuArray ( $vtype, "upid" );
						}
					}
			}
			$labelRuleField = buildregx ( "\[" . $str . "menulist:(.*?)\]", "is" );
			preg_match_all ( $labelRuleField, $loopstrMenulist, $menuar );
			$matchfieldarr = $menuar [1];
			$matchfieldstrarr = $menuar [0];
			$loopstrTotal = "";
			$i = 1;
			if (is_array ( $rsArray )) {
				foreach ( $rsArray as $row ) {
					$loopstrMlistNew = $loopstrMenulist;
					foreach ( $matchfieldarr as $f => $matchfieldstr ) {
						$matchfieldvalue = $matchfieldstrarr [$f];
						$matchfieldstr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $matchfieldstr ) );
						$fieldName = $matchfieldstr;
						switch (trim ( $fieldName )) {
							case "i" :
								$loopstrMlistNew = str_replace ( $matchfieldvalue, $i, $loopstrMlistNew );
								break;
							case "typeid" :
								$loopstrMlistNew = str_replace ( $matchfieldvalue, $row ['tid'], $loopstrMlistNew );
								break;
							case "typename" :
								$loopstrMlistNew = str_replace ( $matchfieldvalue, $row ['tname'], $loopstrMlistNew );
								break;
							case "upid" :
								$loopstrMlistNew = str_replace ( $matchfieldvalue, $row ['upid'], $loopstrMlistNew );
								break;
							case "link" :
								if ($vby == 'news')
									$loopstrMlistNew = str_replace ( $matchfieldvalue, getnewspageLink ( $row ['tid'] ), $loopstrMlistNew );
								else
									$loopstrMlistNew = str_replace ( $matchfieldvalue, getChannelPagesLink ( $row ['tid'] ), $loopstrMlistNew );
								break;
						}
					}
					$i = $i + 1;
					$loopstrTotal .= $loopstrMlistNew;
				}
				unset ( $rsArray );
			}
			$content = str_replace ( $mar [0] [$m], $loopstrTotal, $content );
		}
		if (strpos ( $content, "{seacms:smallmenulist" )) {
			return $this->parseMenuList ( $content, "small", $currentTypeId );
		} else {
			return $content;
		}
	}
	function parseAreaList($content) {
		if (strpos ( $content, '{seacms:arealist' ) === false) {
			return $content;
		} else {
			$attrDictionary = array ();
			$labelRule = buildregx ( "{seacms:arealist(.*?)}(.*?){/seacms:arealist}", "is" );
			$labelRuleVideolist = buildregx ( "{seacms:videolist(.*?)}(.*?){/seacms:videolist}", "is" );
			preg_match_all ( $labelRule, $content, $ar );
			$arlen = count ( $ar [1] );
			$typeStr = getTypeId ( 0 );
			$tids = getMenuArray ( $typeStr, 'tid' );
			for($m = 0; $m < $arlen; $m ++) {
				$attrStr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $ar [1] [$m] ) );
				$loopArealist = $ar [2] [$m];
				$attrDictionary = $this->parseAttr ( $attrStr );
				$areaType = empty ( $attrDictionary ["areatype"] ) ? "all" : $attrDictionary ["areatype"];
				$letterHas = $attrDictionary ["letter"] ?? '';
				$tagHas = $attrDictionary ["tag"];
				if (! empty ( $letterHas ))
					$areaType = "letter";
				if ($areaType == "letter") {
					if (empty ( $letterHas ) || $letterHas == "all")
						$letterHas = "A,B,C,D,E,F,G,H,I,J,K,L,M,N,O,P,Q,R,S,T,U,V,W,X,Y,Z";
					$letterHasArray = explode ( ",", strtoupper ( $letterHas ) );
					$letterlen = count ( $letterHasArray );
					$k = 0;
					for($j = 0; $j < $letterlen; $j ++) {
						if (! empty ( $letterHasArray [$j] )) {
							$k = $j + 1;
							$singleStrAreaList = $loopArealist;
							$singleStrAreaList = str_replace ( "[arealist:i]", $k, $singleStrAreaList );
							$singleStrAreaList = str_replace ( "[arealist:typename]", $letterHasArray [$j], $singleStrAreaList );
							if (strpos ( $singleStrAreaList, "[arealist:count]" ) > 0) {
								$row = $this->dsql->GetOne ( "select count(*) as dd from `sea_data` where v_letter='" . $letterHasArray [$j] . "'" );
								$singleStrAreaList = str_replace ( "[arealist:count]", $row ['dd'], $singleStrAreaList );
								$singleStrAreaList = str_replace ( "[arealist:link]", "/" . $GLOBALS ['cfg_cmspath'] . "search.php?searchword=" . $letterHasArray [$j], $singleStrAreaList );
								preg_match_all ( $labelRuleVideolist, $singleStrAreaList, $arv );
								$arvlen = count ( $arv [1] );
								for($n = 0; $n < $arvlen; $n ++) {
									$videoListStr = str_replace ( "arealetter", $letterHasArray [$j], $arv [0] [$n] );
									$videoListStr = str_replace ( "areatype", "all", $videoListStr );
									$singleStrAreaList = str_replace ( $arv [0] [$n], $videoListStr, $singleStrAreaList );
								}
							}
							$totalStrAreaList = $totalStrAreaList . $singleStrAreaList;
						}
					}
				} elseif ($areaType == "tag") {
					if (empty ( $tagHas ))
						$tagHas = "all";
					$tagHas = explode ( ",", $tagHas );
					foreach ( $tagHas as $j => $tg ) {
						if (! empty ( $tg )) {
							$k = $j + 1;
							$tmp = $loopArealist;
							$tmp = str_replace ( "[arealist:i]", $k, $tmp );
							$tmp = str_replace ( "[arealist:typename]", $tagHas [$j], $tmp );
							$row = array ();
							if (strpos ( $tmp, "[arealist:count]" ) > 0) {
								$row = $this->dsql->GetOne ( "SELECT COUNT(*) as dd FROM sea_data WHERE v_name LIKE '%" . $tagHas [$j] . "%' OR v_actor like '%" . $tagHas [$j] . "%' OR  v_director like '%" . $tagHas [$j] . "%'" );
							}
							$tmp = str_replace ( "[arealist:count]", $row ['dd'], $tmp );
							$tmp = str_replace ( "[arealist:link]", "/" . $GLOBALS ['cfg_cmspath'] . "search.php?searchword=" . $tagHas [$j], $tmp );
							preg_match_all ( $labelRuleVideolist, $tmp, $arv );
							$arvlen = count ( $arv [1] );
							for($n = 0; $n < $arvlen; $n ++) {
								$videoListStr = str_replace ( "areatag", $tagHas [$j], $arv [0] [$n] );
								$videoListStr = str_replace ( "areatype", "all", $videoListStr );
								$tmp = str_replace ( $arv [0] [$n], $videoListStr, $tmp );
							}
							$totalStrAreaList = $totalStrAreaList . $tmp;
						}
					}
				} else {
					if ($areaType == "all") {
						$areaTypeArray = explode ( ",", $typeStr );
					} else {
						$areaTypeArray = explode ( ",", $areaType );
					}
					$arealen = count ( $areaTypeArray );
					$k = 0;
					for($j = 0; $j < $arealen; $j ++) {
						$currentAreaType = intval ( trim ( $areaTypeArray [$j] ) );
						if (empty ( $currentAreaType )) {
							$singleStrAreaList = "";
						} else {
							$k = $j + 1;
							$singleStrAreaList = $loopArealist;
							$singleStrAreaList = str_replace ( "[arealist:i]", $k, $singleStrAreaList );
							$singleStrAreaList = str_replace ( "[arealist:typename]", getTypeName ( $currentAreaType ), $singleStrAreaList );
							$singleStrAreaList = str_replace ( "[arealist:typeid]", $currentAreaType, $singleStrAreaList );
							if (strpos ( $singleStrAreaList, "[arealist:count]" ) > 0)
								$singleStrAreaList = str_replace ( "[arealist:count]", getNumPerType ( $currentAreaType ), $singleStrAreaList );
							$singleStrAreaList = str_replace ( "[arealist:link]", getChannelPagesLink ( $currentAreaType ), $singleStrAreaList );
							preg_match_all ( $labelRuleVideolist, $singleStrAreaList, $arv );
							$arvlen = count ( $arv [1] );
							for($n = 0; $n < $arvlen; $n ++) {
								$videoListStr = str_replace ( "areatype", $currentAreaType, $arv [0] [$n] );
								$singleStrAreaList = str_replace ( $arv [0] [$n], $videoListStr, $singleStrAreaList );
							}
						}
						$totalStrAreaList = $totalStrAreaList . $singleStrAreaList;
					}
				}
				$content = str_replace ( $ar [0] [$m], $totalStrAreaList, $content );
				$totalStrAreaList = "";
			}
			return $content;
		}
	}
	function parseNewsAreaList($content) {
		if (strpos ( $content, '{seacms:newsarealist' ) === false) {
			return $content;
		} else {
			$attrDictionary = array ();
			$labelRule = buildregx ( "{seacms:newsarealist(.*?)}(.*?){/seacms:newsarealist}", "is" );
			$labelRuleVideolist = buildregx ( "{seacms:newslist(.*?)}(.*?){/seacms:newslist}", "is" );
			preg_match_all ( $labelRule, $content, $ar );
			$arlen = count ( $ar [1] );
			$typeStr = getTypeId ( 0, 1 );
			$tids = getMenuArray ( $typeStr, 'tid', 1 );
			for($m = 0; $m < $arlen; $m ++) {
				$attrStr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $ar [1] [$m] ) );
				$loopArealist = $ar [2] [$m];
				$attrDictionary = $this->parseAttr ( $attrStr );
				$areaType = empty ( $attrDictionary ["areatype"] ) ? "all" : $attrDictionary ["areatype"];
				$letterHas = $attrDictionary ["letter"] ?? '';
				if (! empty ( $letterHas ))
					$areaType = "letter";
				if ($areaType == "letter") {
					if (empty ( $letterHas ) || $letterHas == "all")
						$letterHas = "A,B,C,D,E,F,G,H,I,J,K,L,M,N,O,P,Q,R,S,T,U,V,W,X,Y,Z";
					$letterHasArray = explode ( ",", strtoupper ( $letterHas ) );
					$letterlen = count ( $letterHasArray );
					$k = 0;
					for($j = 0; $j < $letterlen; $j ++) {
						if (! empty ( $letterHasArray [$j] )) {
							$k = $j + 1;
							$singleStrAreaList = $loopArealist;
							$singleStrAreaList = str_replace ( "[arealist:i]", $k, $singleStrAreaList );
							$singleStrAreaList = str_replace ( "[arealist:typename]", $letterHasArray [$j], $singleStrAreaList );
							if (strpos ( $singleStrAreaList, "[arealist:count]" ) > 0) {
								$row = $this->dsql->GetOne ( "select count(*) as dd from `sea_news` where n_letter='" . $letterHasArray [$j] . "'" );
								$singleStrAreaList = str_replace ( "[arealist:count]", $row ['dd'], $singleStrAreaList );
								$singleStrAreaList = str_replace ( "[arealist:link]", "/" . $GLOBALS ['cfg_cmspath'] . "search.php?searchtype=4&searchword=" . $letterHasArray [$j], $singleStrAreaList );
								preg_match_all ( $labelRuleVideolist, $singleStrAreaList, $arv );
								$arvlen = count ( $arv [1] );
								for($n = 0; $n < $arvlen; $n ++) {
									$videoListStr = str_replace ( "arealetter", $letterHasArray [$j], $arv [0] [$n] );
									$videoListStr = str_replace ( "areatype", "all", $videoListStr );
									$singleStrAreaList = str_replace ( $arv [0] [$n], $videoListStr, $singleStrAreaList );
								}
							}
							$totalStrAreaList = $totalStrAreaList . $singleStrAreaList;
						}
					}
				} else {
					if ($areaType == "all") {
						$areaTypeArray = explode ( ",", $typeStr );
					} else {
						$areaTypeArray = explode ( ",", $areaType );
					}
					$arealen = count ( $areaTypeArray );
					$k = 0;
					for($j = 0; $j < $arealen; $j ++) {
						$currentAreaType = intval ( trim ( $areaTypeArray [$j] ) );
						if (empty ( $currentAreaType )) {
							$singleStrAreaList = "";
						} else {
							$k = $j + 1;
							$singleStrAreaList = $loopArealist;
							$singleStrAreaList = str_replace ( "[arealist:i]", $k, $singleStrAreaList );
							$singleStrAreaList = str_replace ( "[arealist:typename]", getNewsTypeName ( $currentAreaType ), $singleStrAreaList );
							$singleStrAreaList = str_replace ( "[arealist:typeid]", $currentAreaType, $singleStrAreaList );
							if (strpos ( $singleStrAreaList, "[arealist:count]" ) > 0)
								$singleStrAreaList = str_replace ( "[arealist:count]", getNumPerTypeOfNews ( $currentAreaType ), $singleStrAreaList );
							$singleStrAreaList = str_replace ( "[arealist:link]", getnewspageLink ( $currentAreaType ), $singleStrAreaList );
							preg_match_all ( $labelRuleVideolist, $singleStrAreaList, $arv );
							$arvlen = count ( $arv [1] );
							for($n = 0; $n < $arvlen; $n ++) {
								$videoListStr = str_replace ( "areatype", $currentAreaType, $arv [0] [$n] );
								$singleStrAreaList = str_replace ( $arv [0] [$n], $videoListStr, $singleStrAreaList );
							}
						}
						$totalStrAreaList = $totalStrAreaList . $singleStrAreaList;
					}
				}
				$content = str_replace ( $ar [0] [$m], $totalStrAreaList, $content );
				$totalStrAreaList = "";
			}
			return $content;
		}
	}
	function parseAttr($attrStr) {
		$attrArray = explode ( ' ', $attrStr );
		$strLen = count ( $attrArray );
		for($i = 0; $i < $strLen; $i ++) {
			$singleAttr = explode ( chr ( 61 ), $attrArray [$i] );
			$singleAttrKey = $singleAttr [0];
			$singleAttrValue = $singleAttr [1] ?? '';
			$attrDictionary [$singleAttrKey] = $singleAttrValue;
		}
		return $attrDictionary;
	}
	function parseNewsList($content, $currentTypeId, $vtag) {
		if (strpos ( $content, '{seacms:newslist' ) === false) {
			return $content;
		} else {
			global $cfg_issqlcache;
			$attrDictionary = array ();
			$labelRule = buildregx ( "{seacms:newslist(.*?)}(.*?){/seacms:newslist}", "is" );
			preg_match_all ( $labelRule, $content, $ar );
			$arlen = count ( $ar [1] );
			for($m = 0; $m < $arlen; $m ++) {
				$attrStr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $ar [1] [$m] ) );
				$loopstrVideoList = $ar [2] [$m];
				$attrDictionary = $this->parseAttr ( $attrStr );
				$vnum = empty ( $attrDictionary ["num"] ) ? 10 : intval ( $attrDictionary ["num"] );
				$vorder = $attrDictionary ["order"];
				$vtype = empty ( $attrDictionary ["type"] ) ? "all" : $attrDictionary ["type"];
				$vtime = empty ( $attrDictionary ["time"] ) ? "time" : $attrDictionary ["time"];
				$vstart = empty ( $attrDictionary ["start"] ) ? 0 : intval ( $attrDictionary ["start"] ) - 1;
				$vid = $attrDictionary ["id"] ?? '';
				$vcommend = $attrDictionary ["commend"] ?? '';
				$vletter = $attrDictionary ["letter"] ?? '';
				$vrel = $attrDictionary ["rel"] ?? '';
				unset ( $attrDictionary );
				$orderStr = " order by n_addtime desc";
				switch ($vorder) {
					case "id" :
						$orderStr = " order by n_id desc";
						break;
					case "hit" :
						$orderStr = " order by n_hit desc";
						break;
					case "time" :
						$orderStr = " order by n_addtime desc";
						break;
					case "commend" :
						$orderStr = " order by n_commend desc";
						break;
					case "digg" :
						$orderStr = " order by n_digg desc";
						break;
					case "hot" :
						$orderStr = " order by n_hit desc";
						break;
					case "random" :
						$orderStr = " order by rand() desc";
						break;
				}
				$vtypeStr = "";
				if ($vtype != "all") {
					if ($vtype == "current") {
						$vtypeStr = getTypeId ( $currentTypeId, 1 );
					} else {
						if (strpos ( $vtype, ',' ) > 0) {
							$vtypeArray = explode ( ",", $vtype );
							foreach ( $vtypeArray as $vtypestra ) {
								$vtypeStr = $vtypeStr . getTypeId ( $vtypestra, 1 ) . ",";
							}
							$vtypeStr = rtrim ( $vtypeStr, "," );
						} else {
							$vtypeStr = getTypeId ( $vtype, 1 );
						}
					}
					if (strpos ( $vtypeStr, ',' ) > 0)
						$whereType = " and m.tid in ($vtypeStr) ";
					else
						$whereType = " and m.tid='$vtypeStr' ";
				} else {
					$whereType = "";
				}
				if (! empty ( $vid )) {
					if (strpos ( $vid, ',' ) > 0)
						$whereId = " and m.n_id in ($vid) ";
					else
						$whereId = " and m.n_id='$vid' ";
				} else {
					$whereId = "";
				}
				if (! empty ( $vtag ) and $vrel == "n") {
					$whereVtag = " and m.n_keyword ='$vtag'";
				} else {
					$whereVtag = "";
				}
				if (! empty ( $vletter ))
					$whereLetter = " and m.n_letter ='" . strtoupper ( $vletter ) . "' ";
				else
					$whereLetter = "";
				if (! empty ( $vcommend )) {
					switch (trim ( $vcommend )) {
						case "all" :
							$whereCommend = " and  m.n_commend>0";
							break;
						default :
							if (strpos ( $vcommend, ',' ) > 0)
								$whereCommend = " and m.n_commend in($vcommend)";
							else
								$whereCommend = " and m.n_commend='$vcommend'";
					}
				} else {
					$whereCommend = "";
				}
				switch (trim ( $vtime )) {
					case "day" :
						$ntime = gmmktime ( 0, 0, 0, gmdate ( 'm' ), gmdate ( 'd' ), gmdate ( 'Y' ) );
						$limitday = $ntime - (1 * 24 * 3600);
						$whereTime = " and m.n_addtime>" . $limitday;
						break;
					case "week" :
						$ntime = gmmktime ( 0, 0, 0, gmdate ( 'm' ), gmdate ( 'd' ), gmdate ( 'Y' ) );
						$limitday = $ntime - (7 * 24 * 3600);
						$whereTime = " and m.n_addtime>" . $limitday;
						break;
					case "month" :
						$ntime = gmmktime ( 0, 0, 0, gmdate ( 'm' ), gmdate ( 'd' ), gmdate ( 'Y' ) );
						$limitday = $ntime - (30 * 24 * 3600);
						$whereTime = " and m.n_addtime>" . $limitday;
						break;
					default :
						$whereTime = "";
				}
				$whereStr = str_replace ( "where  and ", "where ", " where m.n_recycled=0" . $whereType . $whereLetter . $whereTime . $whereCommend . $whereId . $whereVtag );
				if (trim ( $whereStr ) == "where")
					$whereStr = "";
				if (function_exists ( 'meili_news_search_ids' ) && $vorder != 'random' && intval ( $vstart ) <= 0) {
					$mCfg = meili_config_read ();
					$mFilters = array ('recycled' => 0);
					if ($vtype != "all") {
						$mTypeParts = array_values ( array_filter ( array_map ( 'intval', explode ( ',', (string)$vtypeStr ) ) ) );
						if ($mTypeParts)
							$mFilters ['type_ids'] = $mTypeParts;
					}
					if (! empty ( $vid )) {
						$mNewsIds = array_values ( array_filter ( array_map ( 'intval', explode ( ',', (string)$vid ) ) ) );
						if ($mNewsIds)
							$mFilters ['n_id'] = $mNewsIds;
					}
					if (! empty ( $vtag ) and $vrel == "n")
						$mFilters ['n_keyword'] = (string)$vtag;
					if (! empty ( $vletter ))
						$mFilters ['letter'] = strtoupper ( (string)$vletter );
					if (! empty ( $vcommend )) {
						$cv = trim ( (string)$vcommend );
						if ($cv === 'all') {
							$mFilters ['commend_gt'] = 0;
						} elseif (strpos ( $cv, ',' ) !== false) {
							$mFilters ['commend_in'] = array_values ( array_filter ( array_map ( 'intval', explode ( ',', $cv ) ) ) );
						} else {
							$mFilters ['commend'] = intval ( $cv );
						}
					}
					if ($vtime === 'day' || $vtime === 'week' || $vtime === 'month') {
						$mNow = gmmktime ( 0, 0, 0, gmdate ( 'm' ), gmdate ( 'd' ), gmdate ( 'Y' ) );
						$mDays = $vtime === 'day' ? 1 : ($vtime === 'week' ? 7 : 30);
						$mFilters ['time_after'] = $mNow - ($mDays * 24 * 3600);
					}
					$mFilterList = meili_build_news_filters ( $mFilters );
					$mOrder = in_array ( $vorder, array ('id', 'hit', 'hot', 'time', 'commend', 'digg' ), true ) ? (string)$vorder : 'time';
					$mRes = meili_news_search_ids ( $mCfg, '', $mFilterList, $mOrder, 1, max ( 1, intval ( $vnum ) ), array ('channel' => 'news_list', 'cache_channel' => 'news_list', 'filter_summary' => 'newslist:' . md5 ( implode ( '|', $mFilterList ) ) ) );
					if ($mRes ['ok']) {
						$mIds = is_array ( $mRes ['ids'] ) ? array_values ( array_filter ( array_map ( 'intval', $mRes ['ids'] ) ) ) : array ();
						if ($mIds) {
							$whereStr = ' where m.n_id in (' . implode ( ',', $mIds ) . ')';
							$orderStr = ' order by FIELD(m.n_id,' . implode ( ',', $mIds ) . ')';
						} else {
							$whereStr = ' where 1=0';
							$orderStr = '';
						}
						$vstart = 0;
						$vnum = max ( 1, count ( $mIds ) );
					}
				}
				$sql = "select m.* from sea_news m " . $whereStr . $orderStr . " LIMIT $vstart,$vnum";
				if ($cfg_issqlcache) {
					$mycachefile = md5 ( 'videolist' . $whereStr . $orderStr . $vstart . $vnum );
					setCache ( $mycachefile, $sql );
					$rows = getCache ( $mycachefile );
				} else {
					$rows = array ();
					$this->dsql->SetQuery ( $sql );
					$this->dsql->Execute ( 'al' );
					while ( $rowr = $this->dsql->GetObject ( 'al' ) ) {
						$rows [] = $rowr;
					}
					unset ( $rowr );
				}
				$labelRuleField = buildregx ( "\[newslist:(.*?)\]", "is" );
				preg_match_all ( $labelRuleField, $content, $lar );
				$matchfieldarr = $lar [1];
				$matchfieldstrarr = $lar [0];
				$loopstrTotal = "";
				$i = $vstart + 1;
				$n = 1;
				foreach ( $rows as $row ) {
					$loopstrVlistNew = $loopstrVideoList;
					foreach ( $matchfieldarr as $f => $matchfieldstr ) {
						$matchfieldvalue = $matchfieldstrarr [$f];
						$matchfieldstr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $matchfieldstr ) );
						if (strpos ( $matchfieldstr, " " ) > 0) {
							$fieldtemparr = explode ( " ", $matchfieldstr );
							$fieldName = $fieldtemparr [0];
							$fieldAttr = $fieldtemparr [1];
						} else {
							$fieldName = $matchfieldstr;
							$fieldAttr = "";
						}
						switch (trim ( $fieldName )) {
							case "i" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $i, $loopstrVlistNew );
								break;
							case "n" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $n, $loopstrVlistNew );
								break;
							case "id" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->n_id, $loopstrVlistNew );
								break;
							case "typename" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, getNewsTypeName ( $row->tid ), $loopstrVlistNew );
								break;
							case "typelink" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, getnewspageLink ( $row->tid ), $loopstrVlistNew );
								break;
							case "name" :
							case "title" :
								$v_name = $row->n_title;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$namelen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_name = ! empty ( $namelen ) && strlen ( $v_name ) > $namelen ? trimmed_title ( $v_name, $namelen ) : $v_name;
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $v_name, $loopstrVlistNew );
								break;
							case "colorname" :
							case "colortitle" :
								$v_color = $row->n_color;
								$v_name = $row->n_title;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$colornamelen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_name = ! empty ( $colornamelen ) && strlen ( $v_name ) > $colornamelen ? trimmed_title ( $v_name, $colornamelen ) : $v_name;
								$v_name = $v_color ? "<font color=" . $v_color . ">" . $v_name . "</font>" : $v_name;
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $v_name, $loopstrVlistNew );
								break;
							case "note" :
								$v_note = $row->n_note;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$notelen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_note = ! empty ( $notelen ) && strlen ( $v_note ) > $notelen ? trimmed_title ( $v_note, $notelen ) : $v_note;
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $v_note, $loopstrVlistNew );
								break;
							case "link" :
							case "newslink" :
							case "playlink" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, getArticleLink ( $row->tid, $row->n_id, '' ), $loopstrVlistNew );
								break;
							case "pic" :
								$v_pic = $row->n_pic;
								
								if (! empty ( $v_pic )) {
									if (strpos ( ' ' . $v_pic, '://' ) > 0) {
										$loopstrVlistNew = str_replace ( $matchfieldvalue, $v_pic, $loopstrVlistNew );
									} else {
										$loopstrVlistNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . ltrim ( $v_pic, '/' ), $loopstrVlistNew );
									}
								} else {
									$loopstrVlistNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . 'pic/nopic.gif', $loopstrVlistNew );
								}
								break;
							case "spic" :
								$v_pic = $row->n_spic;
								
								if (! empty ( $v_pic )) {
									if (strpos ( ' ' . $v_pic, '://' ) > 0) {
										$loopstrVlistNew = str_replace ( $matchfieldvalue, $v_pic, $loopstrVlistNew );
									} else {
										$loopstrVlistNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . ltrim ( $v_pic, '/' ), $loopstrVlistNew );
									}
								} else {
									$loopstrVlistNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . 'pic/nopic.gif', $loopstrVlistNew );
								}
								break;
							case "gpic" :
								$v_pic = $row->n_gpic;
								
								if (! empty ( $v_pic )) {
									if (strpos ( ' ' . $v_pic, '://' ) > 0) {
										$loopstrVlistNew = str_replace ( $matchfieldvalue, $v_pic, $loopstrVlistNew );
									} else {
										$loopstrVlistNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . ltrim ( $v_pic, '/' ), $loopstrVlistNew );
									}
								} else {
									$loopstrVlistNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . 'pic/nopic.gif', $loopstrVlistNew );
								}
								break;
							case "keyword" :
								$v_actor = $row->n_keyword;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$actorlen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_actor = ! empty ( $actorlen ) && strlen ( $v_actor ) > $actorlen ? trimmed_title ( $v_actor, $actorlen ) : $v_actor;
								$v_actor = getnewsKeywordsList ( $v_actor, "&nbsp;" );
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $v_actor, $loopstrVlistNew );
								break;
							case "author" :
								$v_actor = $row->n_author;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$actorlen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_actor = ! empty ( $actorlen ) && strlen ( $v_actor ) > $actorlen ? trimmed_title ( $v_actor, $actorlen ) : $v_actor;
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $v_actor, $loopstrVlistNew );
								break;
							case "des" :
							case "content" :
								$v_des = Html2Text ( $row->n_content );
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$deslen = empty ( $fieldAttr ) ? 200 : intval ( $fieldAttrarr [1] );
								$v_des = preg_replace ( '/\{news\:video(.*?)\}/is', '', $v_des );
								$v_des = ! empty ( $deslen ) && strlen ( $v_des ) > $deslen ? trimmed_title ( $v_des, $deslen ) : $v_des;
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $v_des, $loopstrVlistNew );
								break;
							case "outline" :
								$outline = Html2Text ( $row->n_outline );
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$deslen = empty ( $fieldAttr ) ? 200 : intval ( $fieldAttrarr [1] );
								$outline = ! empty ( $deslen ) && strlen ( $outline ) > $deslen ? trimmed_title ( $outline, $deslen ) : $outline;
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $outline, $loopstrVlistNew );
								break;
							case "hit" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->n_hit, $loopstrVlistNew );
								break;
							case "addtime" :
							case "time" :
								$timestyle = "";
								$videoTime = $row->n_addtime;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$timestyle = empty ( $fieldAttr ) ? "m-d" : $fieldAttrarr [1];
								switch (trim ( $timestyle )) {
									case "yyyy-mm-dd" :
										$loopstrVlistNew = str_replace ( $matchfieldvalue, MyDate ( "Y-m-d", $videoTime ), $loopstrVlistNew );
										break;
									case "yy-mm-dd" :
										$loopstrVlistNew = str_replace ( $matchfieldvalue, MyDate ( "y-m-d", $videoTime ), $loopstrVlistNew );
										break;
									case "yyyy-m-d" :
										$loopstrVlistNew = str_replace ( $matchfieldvalue, MyDate ( "Y-n-j", $videoTime ), $loopstrVlistNew );
										break;
									case "mm-dd" :
									default :
										$loopstrVlistNew = str_replace ( $matchfieldvalue, MyDate ( "m-d", $videoTime ), $loopstrVlistNew );
								}
								break;
							case "from" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->n_from, $loopstrVlistNew );
								break;
							case "commend" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->n_commend, $loopstrVlistNew );
								break;
							case "letter" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->n_letter, $loopstrVlistNew );
								break;
							case "digg" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->n_digg, $loopstrVlistNew );
								break;
							case "tread" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->n_tread, $loopstrVlistNew );
								break;
							case "scorenum" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->n_score, $loopstrVlistNew );
								break;
							case "scorenumer" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, sea_score_effective_num ( $row->n_score, $row->n_scorenum ), $loopstrVlistNew );
								break;
							case "score" :
								$score = sea_score_average ( $row->n_score, $row->n_scorenum );
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $score, $loopstrVlistNew );
								break;
						}
					}
					$i = $i + 1;
					$n = $n + 1;
					$loopstrTotal = $loopstrTotal . $loopstrVlistNew;
				}
				$content = str_replace ( $ar [0] [$m], $loopstrTotal, $content );
			}
			return $content;
		}
	}
	function parseVideoList($content, $currentTypeId, $topicId, $vtag) {
		if (strpos ( $content, '{seacms:videolist' ) === false) {
			return $content;
		} else {
			global $cfg_issqlcache, $cfg_runmode, $id, $vid;
			$attrDictionary = array ();
			$labelRule = buildregx ( "{seacms:videolist(.*?)}(.*?){/seacms:videolist}", "is" );
			preg_match_all ( $labelRule, $content, $ar );
			$arlen = count ( $ar [1] );
			for($m = 0; $m < $arlen; $m ++) {
				$attrStr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $ar [1] [$m] ) );
				$loopstrVideoList = $ar [2] [$m];
				if (strpos ( $loopstrVideoList, "[videolist:des" ) > 0) {
					$field_des = "c.body as v_content";
					$left_des = " left join `sea_content` c on c.v_id=m.v_id ";
				} else {
					$field_des = 0;
					$left_des = "";
				}
				if (strpos ( $loopstrVideoList, "[videolist:from]" ) > 0) {
					$field_playdata = "p.body as v_playdata";
					$left_playdata = " left join `sea_playdata` p on p.v_id=m.v_id ";
				} else {
					$field_playdata = 0;
					$left_playdata = "";
				}
				$attrDictionary = $this->parseAttr ( $attrStr );
				$vnum = empty ( $attrDictionary ["num"] ) ? 10 : intval ( $attrDictionary ["num"] );
				$vorder = $attrDictionary ["order"];
				$vtype = empty ( $attrDictionary ["type"] ) ? "all" : $attrDictionary ["type"];
				$vtime = empty ( $attrDictionary ["time"] ) ? "time" : $attrDictionary ["time"];
				$vstart = empty ( $attrDictionary ["start"] ) ? 0 : intval ( $attrDictionary ["start"] ) - 1;
				$vstate = ! isset ( $attrDictionary ["state"] ) ? "all" : $attrDictionary ["state"];
				$vcommend = $attrDictionary ["commend"] ?? '';
				$vletter = $attrDictionary ["letter"] ?? '';
				$vlang = $attrDictionary ["lang"] ?? '';
				$varea = $attrDictionary ["area"] ?? '';
				$vyear = $attrDictionary ["year"] ?? '';
				$vsid = $attrDictionary ["sid"] ?? '';
				$vtopic = $attrDictionary ["zt"] ?? '';
				$vjq = $attrDictionary ["jq"] ?? '';
				$vtvs = $attrDictionary ["tvs"] ?? '';
				$vver = $attrDictionary ["ver"] ?? '';
				$vcompany = $attrDictionary ["company"] ?? '';
				$vreweek = $attrDictionary ["reweek"] ?? '';
				$vrel = $attrDictionary ["rel"] ?? '';
				$vdirector = $attrDictionary ["director"] ?? '';
				$vactor = $attrDictionary ["actor"] ?? '';
				unset ( $attrDictionary );
				switch ($vorder) {
					case "id" :
						$orderStr = " order by v_id desc";
						break;
					case "year" :
						$orderStr = " order by v_publishyear desc";
						break;
					case "scorenum" :
						$orderStr = " order by v_scorenum desc";
						break;
					case "hit" :
						$orderStr = " order by v_hit desc";
						break;
					case "dayhit" :
						$orderStr = " order by v_dayhit desc";
						break;
					case "weekhit" :
						$orderStr = " order by v_weekhit desc";
						break;
					case "monthhit" :
						$orderStr = " order by v_monthhit desc";
						break;
					case "time" :
						$orderStr = " order by v_addtime desc";
						break;
					case "commend" :
						$orderStr = " order by v_commend desc";
						break;
					case "digg" :
						$orderStr = " order by v_digg desc";
						break;
					case "hot" :
						$orderStr = " order by v_hit desc";
						break;
					case "score" :
						$orderStr = " order by v_score desc";
						break;
					case "douban" :
						$orderStr = " order by v_douban desc";
						break;
					case "mtime" :
						$orderStr = " order by v_mtime desc";
						break;
					case "imdb" :
						$orderStr = " order by v_imdb desc";
						break;
					case "idasc" :
						$orderStr = " order by v_id asc";
						break;
					case "yearasc" :
						$orderStr = " order by v_publishyear asc";
						break;
					case "scorenumasc" :
						$orderStr = " order by v_scorenum asc";
						break;
					case "hitasc" :
						$orderStr = " order by v_hit asc";
						break;
					case "timeasc" :
						$orderStr = " order by v_addtime asc";
						break;
					case "commendasc" :
						$orderStr = " order by v_commend asc";
						break;
					case "diggasc" :
						$orderStr = " order by v_digg asc";
						break;
					case "hotasc" :
						$orderStr = " order by v_hit asc";
						break;
					case "scoreasc" :
						$orderStr = " order by v_score asc";
						break;
					case "random" :
						$orderStr = " order by rand() desc";
						break;
					case "pl" :
						$orderStr = "";
						$PLnumSQL="SELECT v_id, COUNT(v_id) AS count FROM sea_comment GROUP BY v_id ORDER BY count DESC LIMIT $vnum";
						$this->dsql->SetQuery ( $PLnumSQL );
						$this->dsql->Execute ( 'al' );
						while ( $rowr = $this->dsql->GetObject ( 'al' ) ) {
							$rows [] = $rowr->v_id;
							}
						$plid = implode (",", $rows);
						$wherePLid = " and  m.v_id in ($plid) order by FIELD(v_id,$plid)";
						break;
					case "sc" :
						$orderStr = "";
						$SCnumSQL="SELECT vid, COUNT(vid) AS count FROM sea_favorite GROUP BY vid ORDER BY count DESC LIMIT $vnum";
						$this->dsql->SetQuery ( $SCnumSQL );
						$this->dsql->Execute ( 'al' );
						while ( $rowr = $this->dsql->GetObject ( 'al' ) ) {
							$rows [] = $rowr->vid;
							}
						$scid = implode (",", $rows);
						$whereSCid = " and  m.v_id in ($scid) order by FIELD(v_id,$scid)";
						break;
				}
				$vtypeStr = "";
				$extrasql = "";
				$whereRel = "";
				$whereSid = "";
				$wherePLid = "";
				$whereSCid = "";
				$whereNtag = "";
				$whereVer = "";
				$whereDirector = "";
				$whereActor = "";
				if ($vtype != "all") {
					if ($vtype == "current") {
						$vtypeStr = getTypeId ( $currentTypeId );
					} else {
						if (strpos ( $vtype, ',' ) > 0) {
							$vtypeArray = explode ( ",", $vtype );
							foreach ( $vtypeArray as $vtypestra ) {
								$vtypeStr = $vtypeStr . getTypeId ( $vtypestra ) . ",";
								$extrasql .= " or FIND_IN_SET('" . $vtypestra . "',m.v_extratype)<>0 ";
							}
							$vtypeStr = rtrim ( $vtypeStr, "," );
						} else {
							$vtypeStr = getTypeId ( $vtype );
							$extrasql .= " or FIND_IN_SET('" . $vtypeStr . "',m.v_extratype)<>0 ";
						}
					}
					if ($currentTypeId != "")
						$extrasql .= " or FIND_IN_SET('" . $currentTypeId . "',m.v_extratype)<>0 ";
					if (strpos ( $vtypeStr, ',' ) > 0)
						$whereType = " and (m.tid in ($vtypeStr) " . $extrasql . ") ";
					else
						$whereType = " and (m.tid='$vtypeStr'  " . $extrasql . ") ";
				} else {
					$whereType = "";
				}
				if (! empty ( $vrel )) {
					$zid = $GLOBALS ['zid'];
					if ($id != 0 or $id != "") {
						$sql = "select v_name,v_actor,v_director from sea_data where v_id=$id limit 1";
					}
					if ($vid != 0 or $vid != "") {
						$sql = "select v_name,v_actor,v_director from sea_data where v_id=$vid limit 1";
					}
					if ($zid != 0 or $zid != "") {
						$sql = "select v_name,v_actor,v_director from sea_data where v_id=$zid limit 1";
					}
					$zrel = array ();
					$this->dsql->SetQuery ( $sql );
					$this->dsql->Execute ( 'al' );
					while ( $relr = $this->dsql->GetObject ( 'al' ) ) {
						$zrel [] = $relr;
					}
					
					$rel_d = explode ( ",", str_replace ( " ", ",", $zrel ['0']->v_director ) );
					$rel_y = explode ( ",", str_replace ( " ", ",", $zrel ['0']->v_actor ) );
					$rel_r = substr ( $zrel ['0']->v_name, 0, 9 );
					unset ( $zrel );
					switch ($vrel) {
						case "d" :
							foreach ( $rel_d as $value ) {
								$d_str .= "'%" . $value . "%'#";
							}
							$d_str = rtrim ( $d_str, "#" );
							$d_str = str_replace ( "#", " or m.v_director like ", $d_str );
							$whereRel = " and m.v_director like $d_str ";
							break;
						case "y" :
							foreach ( $rel_y as $value ) {
								$y_str .= "'%" . $value . "%'#";
							}
							$y_str = rtrim ( $y_str, "#" );
							$y_str = str_replace ( "#", " or m.v_actor like ", $y_str );
							$whereRel = " and (m.v_actor like $y_str) ";
							break;
						case "r" :
							$whereRel = " and m.v_name like '%$rel_r%'";
							break;
					}
				} else {
					$whereRel = "";
				}
				
				if ($vrel == "v") {
					$whereNtag = " and m.v_name = '$vtag'";
				} else {
					$whereNtag = "";
				}
				
				if (! empty ( $vletter ))
					if (strlen ( $vletter ) > 1) {
						$whereLetter = " and m.v_letter  between '0' and '9'";
					} else {
						$whereLetter = " and m.v_letter ='" . strtoupper ( $vletter ) . "' ";
					}
				else
					$whereLetter = "";
				if (! empty ( $vlang ))
					$whereLang = " and m.v_lang ='" .$vlang. "' ";
				else
					$whereLang = "";
				if (! empty ( $varea ))
					$whereArea = " and m.v_publisharea ='" .$varea. "' ";
				else
					$whereArea = "";
				if (! empty ( $vyear ))
					$whereYear = " and m.v_publishyear ='" .$vyear. "' ";
				else
					$whereYear = "";
				if (! empty ( $vjq ))
					$whereJq = " and m.v_jq like '%$vjq%'";
				else
					$whereJq = "";
				if (! empty ( $vreweek ))
					$whereReweek = " and m.v_reweek like '%$vreweek%'";
				else
					$whereReweek = "";
				if (! empty ( $vtvs ))
					$whereTvs = " and m.v_tvs ='" .$vtvs. "' ";
				else
					$whereTvs = "";
				if (! empty ( $vver ))
					$whereVer = " and m.v_ver ='" .$vver. "' ";
				else
					$whereVer = "";
				
				if (! empty ( $vdirector ))
					$whereDirector = " and m.v_director like '%".$vdirector."%'";
				else
					$whereDirector = "";
				
				if (! empty ( $vactor ))
					$whereActor = " and m.v_actor like '%".$vactor."%'";
				else
					$whereActor = "";
				
				if (! empty ( $vcompany ))
					$whereCompany = " and m.v_company ='" .$vcompany. "' ";
				else
					$whereCompany = "";
				if (! empty ( $vstate )) {
					switch (trim ( $vstate )) {
						case "l" :
							$whereState = " and m.v_state>0";
							break;
						case "w" :
							$whereState = " and m.v_state=0";
							break;
						case "all" :
							$whereState = "";
							break;
					}
				} else {
					$whereState = "";
				}
				if (! empty ( $vcommend )) {
					switch (trim ( $vcommend )) {
						case "all" :
							$whereCommend = " and  m.v_commend>0";
							break;
						default :
							if (strpos ( $vcommend, ',' ) > 0)
								$whereCommend = " and m.v_commend in($vcommend)";
							else
								$whereCommend = " and m.v_commend='$vcommend'";
					}
				} else {
					$whereCommend = "";
				}
				// 按专题
				if (! empty ( $vtopic )) {
					$sql = "select vod from sea_topic where id=$vtopic limit 1";
					$this->dsql->SetQuery ( $sql );
					$this->dsql->Execute ( 'al' );
					$relr = $this->dsql->GetObject ( 'al' );
					$topic_vid = str_replace ( "ttttt", ",", $relr->vod );
					$topic_vid = str_replace ( "0,", "", $topic_vid );
					if (! empty ( $topic_vid ) and $topic_vid != "") {
						$whereTopic = " and  m.v_id in ($topic_vid)";
					} else {
						$whereTopic = " and  m.v_id = 0";
					}
				} else {
					$whereTopic = "";
				}
				
				// 按指定id
				if (! empty ( $vsid )) {
					$whereSid = " and  m.v_id in ($vsid)";
				} else {
					$whereSid = "";
				}

				switch (trim ( $vtime )) {
					case "day" :
						$ntime = gmmktime ( 0, 0, 0, gmdate ( 'm' ), gmdate ( 'd' ), gmdate ( 'Y' ) );
						$limitday = $ntime - (1 * 24 * 3600);
						$whereTime = " and m.v_addtime>" . $limitday;
						break;
					case "week" :
						$ntime = gmmktime ( 0, 0, 0, gmdate ( 'm' ), gmdate ( 'd' ), gmdate ( 'Y' ) );
						$limitday = $ntime - (7 * 24 * 3600);
						$whereTime = " and m.v_addtime>" . $limitday;
						break;
					case "month" :
						$ntime = gmmktime ( 0, 0, 0, gmdate ( 'm' ), gmdate ( 'd' ), gmdate ( 'Y' ) );
						$limitday = $ntime - (30 * 24 * 3600);
						$whereTime = " and m.v_addtime>" . $limitday;
						break;
					default :
						$whereTime = "";
				}
				$whereStr = str_replace ( "where  and ", "where ", " where m.v_recycled=0" . $whereType . $whereLetter . $whereLang . $whereArea . $whereYear . $whereTopic . $whereTime . $whereState . $whereCommend . $whereJq . $whereReweek . $whereTvs . $whereCompany . $whereRel . $whereSid .  $wherePLid . $whereSCid . $whereNtag . $whereVer . $whereDirector . $whereActor );
				if (trim ( $whereStr ) == "where")
					$whereStr = "";
				$sql = "select m.*," . $field_des . "," . $field_playdata . " from sea_data m " . $left_des . $left_playdata . $whereStr . $orderStr . " LIMIT $vstart,$vnum";
				//echo $sql.'<br>';die;
				if ($cfg_issqlcache || $cfg_runmode == '0') {
					$mycachefile = md5 ( 'videolist' . $whereStr . $orderStr . $vstart . $vnum );
					setCache ( $mycachefile, $sql );
					$rows = getCache ( $mycachefile );
				} else {
					$rows = array ();
					$this->dsql->SetQuery ( $sql );
					$this->dsql->Execute ( 'al' );
					while ( $rowr = $this->dsql->GetObject ( 'al' ) ) {
						$rows [] = $rowr;
					}
					unset ( $rowr );
				}
				$labelRuleField = buildregx ( "\[videolist:(.*?)\]", "is" );
				preg_match_all ( $labelRuleField, $content, $lar );
				$matchfieldarr = $lar [1];
				$matchfieldstrarr = $lar [0];
				$loopstrTotal = "";
				$i = $vstart + 1;
				$n = 1;
				foreach ( $rows as $row ) {
					$loopstrVlistNew = $loopstrVideoList;
					foreach ( $matchfieldarr as $f => $matchfieldstr ) {
						$matchfieldvalue = $matchfieldstrarr [$f];
						$matchfieldstr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $matchfieldstr ) );
						if (strpos ( $matchfieldstr, " " ) > 0) {
							$fieldtemparr = explode ( " ", $matchfieldstr );
							$fieldName = $fieldtemparr [0];
							$fieldAttr = $fieldtemparr [1];
						} else {
							$fieldName = $matchfieldstr;
							$fieldAttr = "";
						}
						switch (trim ( $fieldName )) {
							case "id" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_id, $loopstrVlistNew );
								break;
							case "typeid" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->tid, $loopstrVlistNew );
								break;
							case "typename" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, getTypeNameOnCache ( $row->tid ), $loopstrVlistNew );
								break;
							case "director" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_director, $loopstrVlistNew );
								break;
							case "money" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_money, $loopstrVlistNew );
								break;
							case "lang" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_lang, $loopstrVlistNew );
								break;
							case "letter" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_letter, $loopstrVlistNew );
								break;
							case "name" :
								$v_name = $row->v_name;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$namelen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_name = ! empty ( $namelen ) && strlen ( $v_name ) > $namelen ? trimmed_title ( $v_name, $namelen ) : $v_name;
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $v_name, $loopstrVlistNew );
								break;
							case "colorname" :
								$v_color = $row->v_color;
								$v_name = $row->v_name;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$colornamelen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_name = ! empty ( $colornamelen ) && strlen ( $v_name ) > $colornamelen ? trimmed_title ( $v_name, $colornamelen ) : $v_name;
								$v_name = $v_color ? "<font color=" . $v_color . ">" . $v_name . "</font>" : $v_name;
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $v_name, $loopstrVlistNew );
								break;
							case "note" :
								$v_note = $row->v_note;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$notelen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_note = ! empty ( $notelen ) && strlen ( $v_note ) > $notelen ? trimmed_title ( $v_note, $notelen ) : $v_note;
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $v_note, $loopstrVlistNew );
								break;
							case "actor" :
								$v_actor = $row->v_actor;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$actorlen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_actor = ! empty ( $actorlen ) && strlen ( $v_actor ) > $actorlen ? trimmed_title ( $v_actor, $actorlen ) : $v_actor;
								$v_actor = getKeywordsList ( $v_actor, "&nbsp;" );
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $v_actor, $loopstrVlistNew );
								break;
							case "nolinkactor" :
								$v_actor = $row->v_actor;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$actorlen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_actor = ! empty ( $actorlen ) && strlen ( $v_actor ) > $actorlen ? trimmed_title ( $v_actor, $actorlen ) : $v_actor;
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $v_actor, $loopstrVlistNew );
								break;
							case "des" :
								$v_des = htmlspecialchars_decode ( $row->v_content );
								$v_des = Html2Text ( $v_des );
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$deslen = empty ( $fieldAttr ) ? 200 : intval ( $fieldAttrarr [1] );
								$v_des = ! empty ( $deslen ) && strlen ( $v_des ) > $deslen ? trimmed_title ( $v_des, $deslen ) : $v_des;
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $v_des, $loopstrVlistNew );
								break;
							case "time" :
								$timestyle = "";
								$videoTime = $row->v_addtime;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$timestyle = empty ( $fieldAttr ) ? "m-d" : $fieldAttrarr [1];
								switch (trim ( $timestyle )) {
									case "yyyy-mm-dd" :
										$loopstrVlistNew = str_replace ( $matchfieldvalue, MyDate ( "Y-m-d", $videoTime ), $loopstrVlistNew );
										break;
									case "yy-mm-dd" :
										$loopstrVlistNew = str_replace ( $matchfieldvalue, MyDate ( "y-m-d", $videoTime ), $loopstrVlistNew );
										break;
									case "yyyy-m-d" :
										$loopstrVlistNew = str_replace ( $matchfieldvalue, MyDate ( "Y-n-j", $videoTime ), $loopstrVlistNew );
										break;
									case "mm-dd" :
									default :
										$loopstrVlistNew = str_replace ( $matchfieldvalue, MyDate ( "m-d", $videoTime ), $loopstrVlistNew );
								}
								break;
							case "i" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $i, $loopstrVlistNew );
								break;
							case "n" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $n, $loopstrVlistNew );
								break;
							case "typelink" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, getChannelPagesLink ( $row->tid ), $loopstrVlistNew );
								break;
							case "link" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, getContentLink ( $row->tid, $row->v_id, "link", date ( 'Y-n', $row->v_addtime ), $row->v_enname ), $loopstrVlistNew );
								break;
							case "playlink" :
								if ($GLOBALS ['cfg_isalertwin'] == 1)
									$playlink_str = "javascript:openWin('" . getPlayLink2 ( $row->tid, $row->v_id, date ( 'Y-n', $row->v_addtime ), $row->v_enname ) . "'," . ($GLOBALS ['cfg_alertwinw']) . "," . ($GLOBALS ['cfg_alertwinh']) . ",250,100,1)";
								else
									$playlink_str = getPlayLink2 ( $row->tid, $row->v_id, date ( 'Y-n', $row->v_addtime ), $row->v_enname );
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $playlink_str, $loopstrVlistNew );
								break;
							case "favLink" :
																if (isset ( $_SESSION ['sea_user_auth'] ) || $GLOBALS ['cfg_user'] == 1) {
									$uid = $_SESSION ['sea_user_id'] ?? '';
									$favLink_str = "javascript:AddFav('" . $row->v_id . "','$uid')";
								} else {
									$favLink_str = "#";
								}
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $favLink_str, $loopstrVlistNew );
								break;
							case "pic" :
								$v_pic = $row->v_pic;
								 
								if (! empty ( $v_pic )) {
									if (strpos ( ' ' . $v_pic, '://' ) > 0) {
										$loopstrVlistNew = str_replace ( $matchfieldvalue, $v_pic, $loopstrVlistNew );
									} else {
										$loopstrVlistNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . ltrim ( $v_pic, '/' ), $loopstrVlistNew );
									}
								} else {
									$loopstrVlistNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . 'pic/nopic.gif', $loopstrVlistNew );
								}
								break;
							case "spic" :
								$v_spic = $row->v_spic;
								
								if (! empty ( $v_spic )) {
									if (strpos ( ' ' . $v_spic, '://' ) > 0) {
										$loopstrVlistNew = str_replace ( $matchfieldvalue, $v_spic, $loopstrVlistNew );
									} else {
										$loopstrVlistNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . ltrim ( $v_spic, '/' ), $loopstrVlistNew );
									}
								} else {
									$loopstrVlistNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . 'pic/nopic.gif', $loopstrVlistNew );
								}
								break;
							case "gpic" :
								$v_gpic = $row->v_gpic;
								
								if (! empty ( $v_gpic )) {
									if (strpos ( ' ' . $v_gpic, '://' ) > 0) {
										$loopstrVlistNew = str_replace ( $matchfieldvalue, $v_gpic, $loopstrVlistNew );
									} else {
										$loopstrVlistNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . ltrim ( $v_gpic, '/' ), $loopstrVlistNew );
									}
								} else {
									$loopstrVlistNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . 'pic/nopic.gif', $loopstrVlistNew );
								}
								break;
							case "hit" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_hit, $loopstrVlistNew );
								break;
							case "dayhit" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_dayhit, $loopstrVlistNew );
								break;
							case "weekhit" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_weekhit, $loopstrVlistNew );
								break;
							case "monthhit" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_monthhit, $loopstrVlistNew );
								break;
							case "nickname" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_nickname, $loopstrVlistNew );
								break;
							case "reweek" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_reweek, $loopstrVlistNew );
								break;
							case "vodlen" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_len, $loopstrVlistNew );
								break;
							case "vodtotal" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_total, $loopstrVlistNew );
								break;
							case "douban" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_douban, $loopstrVlistNew );
								break;
							case "mtime" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_mtime, $loopstrVlistNew );
								break;
							case "imdb" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_imdb, $loopstrVlistNew );
								break;
							case "tvs" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_tvs, $loopstrVlistNew );
								break;
							case "company" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_company, $loopstrVlistNew );
								break;
							case "state" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_state, $loopstrVlistNew );
								break;
							case "publishtime" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_publishyear, $loopstrVlistNew );
								break;
							case "ver" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_ver, $loopstrVlistNew );
								break;
							case "longtxt" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_longtxt, $loopstrVlistNew );
								break;
							case "publisharea" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_publisharea, $loopstrVlistNew );
								break;
							case "commend" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_commend, $loopstrVlistNew );
								break;
							case "digg" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_digg, $loopstrVlistNew );
								break;
							case "tread" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_tread, $loopstrVlistNew );
								break;
							case "scorenum" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_score, $loopstrVlistNew );
								break;
							case "scorenumer" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, sea_score_effective_num ( $row->v_score, $row->v_scorenum ), $loopstrVlistNew );
								break;
							case "score" :
								$score = sea_score_average ( $row->v_score, $row->v_scorenum );
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $score, $loopstrVlistNew );
								break;
							case "from" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, getFromStr ( $row->v_playdata ), $loopstrVlistNew );
								break;
							case "keyword" :
								$v_tags = getKeywordsList ( $row->v_tags, "&nbsp;" );
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $v_tags, $loopstrVlistNew );
								break;
							case "nolinkkeyword" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_tags, $loopstrVlistNew );
								break;
							case "jqtype" :
								$v_jq = getJqList ( $row->v_jq, "&nbsp;" );
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $v_jq, $loopstrVlistNew );
								break;
							case "nolinkjqtype" :
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $row->v_jq, $loopstrVlistNew );
								break;
							case "plnum" :
								$PLnumSQL=$this->dsql->getOne("select count(id) as dd from sea_comment where v_id=".$row->v_id);
								$vPLnum=$PLnumSQL['dd'];
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $vPLnum, $loopstrVlistNew );
								break;
							case "scnum" :
								$SCnumSQL=$this->dsql->getOne("select count(id) as dd from sea_favorite where vid=".$row->v_id);
								$vSCnum=$SCnumSQL['dd'];
								$loopstrVlistNew = str_replace ( $matchfieldvalue, $vSCnum, $loopstrVlistNew );
								break;
						}
					}
					$i = $i + 1;
					$n = $n + 1;
					$loopstrTotal = $loopstrTotal . $loopstrVlistNew;
				}
				unset ( $rows );
				$content = str_replace ( $ar [0] [$m], $loopstrTotal, $content );
			}
			return $content;
		}
	}
	function parsePageList($content, $typeId, $currentPage, $TotalPage, $TotalResult, $pageListType, $currentTypeId = -444) {
		global $cfg_issqlcache, $lang;
		$attrDictionary = array ();
		$labelRule = buildregx ( "{seacms:" . $pageListType . "list(.*?)}(.*?){/seacms:" . $pageListType . "list}", "is" );
		$labelRuleField = "\[" . $pageListType . "list:(.*?)\]";
		$labelRulePagelist = "\[" . $pageListType . "list:pagenumber(.*?)\]";
		if (strpos ( $content, "[" . $pageListType . "list:des" ) > 0) {
			$field_des = "c.body as v_content";
			$left_des = " left join `sea_content` c on c.v_id=m.v_id ";
		} else {
			$field_des = 0;
			$left_des = "";
		}
		if (strpos ( $content, "[" . $pageListType . "list:from" ) > 0) {
			$field_playdata = "p.body as v_playdata";
			$left_playdata = " left join `sea_playdata` p on p.v_id=m.v_id ";
		} else {
			$field_playdata = 0;
			$left_playdata = "";
		}
		preg_match_all ( $labelRule, $content, $ar );
		$arlen = count ( $ar [1] );
		for($m = 0; $m < $arlen; $m ++) {
			$attrStr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $ar [1] [$m] ) );
			$loopstrChannel = $ar [2] [$m];
			$attrDictionary = $this->parseAttr ( $attrStr );
			$vsize = empty ( $attrDictionary ["size"] ) ? 12 : max ( 1, intval ( $attrDictionary ["size"] ) );
			$vorder = empty ( $attrDictionary ["order"] ) ? "time" : $attrDictionary ["order"];
			unset ( $attrDictionary );
			if (intval ( $currentPage ) > intval ( $TotalPage ))
				$currentPage = $TotalPage;
			$limitstart = ($currentPage - 1) * $vsize;
			if ($limitstart < 0)
				$limitstart = 0;
			switch ($vorder) {
				case "id" :
					$orderStr = " order by m.v_id desc";
					break;
				case "year" :
					$orderStr = " order by m.v_publishyear desc";
					break;
				case "hit" :
					$orderStr = " order by m.v_hit desc";
					break;
				case "dayhit" :
					$orderStr = " order by v_dayhit desc";
					break;
				case "weekhit" :
					$orderStr = " order by v_weekhit desc";
					break;
				case "monthhit" :
					$orderStr = " order by v_monthhit desc";
					break;
				case "time" :
					$orderStr = " order by m.v_addtime desc";
					break;
				case "name" :
					$orderStr = " order by m.v_name asc";
					break;
				case "digg" :
					$orderStr = " order by m.v_digg desc";
					break;
				case "hot" :
					$orderStr = " order by m.v_hit desc";
					break;
				case "score" :
					$orderStr = " order by m.v_score desc";
					break;
				case "douban" :
					$orderStr = " order by m.v_douban desc";
					break;
				case "mtime" :
					$orderStr = " order by m.v_mtime desc";
					break;
				case "imdb" :
					$orderStr = " order by m.v_imdb desc";
					break;
				case "letter" :
					$orderStr = " order by m.v_letter asc";
					break;
				// asc
				case "idasc" :
					$orderStr = " order by m.v_id asc";
					break;
				case "yearasc" :
					$orderStr = " order by m.v_publishyear asc";
					break;
				case "hitasc" :
					$orderStr = " order by m.v_hit asc";
					break;
				case "timeasc" :
					$orderStr = " order by m.v_addtime asc";
					break;
				case "diggasc" :
					$orderStr = " order by m.v_digg asc";
					break;
				case "hotasc" :
					$orderStr = " order by m.v_hit asc";
					break;
			}
			/**
			 * **修复扩展分类不生成
			 * if($typeId!=""){
			 * $nowid = $typeId;
			 *
			 * if(strpos($typeId, ",")>0)
			 * {
			 * $tempid = preg_split('[,]',$typeId);
			 * $nowid = $tempid[0];
			 * }
			 * $extrasql = " or FIND_IN_SET('".$nowid."',m.v_extratype)<>0 ";
			 *
			 * }
			 * else{
			 * $extrasql = "";
			 * }
			 * 修复扩展分类不生成*******
			 */
			$extrasql = " or m.v_extratype in (" . $typeId . ")";
			switch ($pageListType) {
				case "channel" :
					$whereStr = " where (m.tid in (" . $typeId . ") " . $extrasql . ") and m.v_recycled=0 ";
					break;
				case "tag" :
					$whereStr = " where m.v_recycled=0 and m.v_id in (" . $typeId . ")";
					break;
				case "search" :
					global $searchtype, $searchword;
					switch (intval ( $searchtype )) {
						case - 1 :
							$whereStr = " where m.v_recycled=0 and (m.v_name like '%$searchword%' or m.v_actor like '%$searchword%' or m.v_director like '%$searchword%' or m.v_nickname like '%$searchword%' or m.v_tags like '%$searchword%')";
							break;
						case 1 :
							$whereStr = " where m.v_recycled=0 and m.v_name like '%$searchword%'";
							break;
					}
					break;
				case "cascade" :
					global $tid, $year, $letter, $area, $yuyan, $order, $jq, $state, $money, $ver;
					if ($year == "全部") {
						$year = "";
					}
					if ($letter == "全部") {
						$letter = "";
					}
					if ($area == "全部") {
						$area = "";
					}
					if ($yuyan == "全部") {
						$yuyan = "";
					}
					if ($jq == "全部") {
						$jq = "";
					}
					if ($state == "全部") {
						$state = "";
					}
					if ($money == "全部") {
						$money = "";
					}
					if ($ver == "全部") {
						$ver = "";
					}
					$whereStr = " where v_recycled=0";
					if (! empty ( $tid ))
						$whereStr .= " and (m.tid in (" . getTypeIdOnCache ( $tid ) . ") or FIND_IN_SET('" . $tid . "',m.v_extratype)<>0)";
					if ($year == "more") {
						$publishyeartxt = sea_DATA . "/admin/publishyear.txt";
						$publishyear = array ();
						if (filesize ( $publishyeartxt ) > 0) {
							$publishyear = file ( $publishyeartxt );
						}
						$yearArray = $publishyear;
						$yeartxt = implode ( ',', $yearArray );
						$whereStr .= " and v_publishyear not in ($yeartxt)";
					}
					if (! empty ( $year ) and $year != "more") {
						$whereStr .= " and v_publishyear='$year'";
					}
					
					if ($letter == "0-9") {
						$whereStr .= " and v_letter in ('0','1','2','3','4','5','6','7','8','9')";
					}
					if (! empty ( $letter ) and $letter != "0-9") {
						$whereStr .= " and v_letter='$letter'";
					}
					
					if ($state == 'l')
						$whereStr .= " and v_state!=0";
					if ($state == 'w')
						$whereStr .= " and v_state=0";
					if ($money == 's')
						$whereStr .= " and v_money!=0";
					if ($money == 'm')
						$whereStr .= " and v_money=0";
					if (! empty ( $ver ) and $ver != "")
						$whereStr .= " and v_ver='$ver'";
					if (! empty ( $area ) and $area != "")
						$whereStr .= " and v_publisharea='$area'";
					if (! empty ( $yuyan ) and $yuyan != "")
						$whereStr .= " and v_lang='$yuyan'";
					if (! empty ( $jq ) and $jq != "")
						$whereStr .= " and v_jq like '%$jq%'";
					if ($order == 'id')
						$orderStr = " order by v_id desc";
					if ($order == 'time')
						$orderStr = " order by v_addtime desc";
					if ($order == 'hit')
						$orderStr = " order by v_hit desc";
					if ($order == 'score')
						$orderStr = " order by v_score desc";
					if ($order == 'douban')
						$orderStr = " order by v_douban desc";
					if ($order == 'mtime')
						$orderStr = " order by v_mtime desc";
					if ($order == 'imdb')
						$orderStr = " order by v_imdb desc";
					if ($order == 'commend')
						$orderStr = " order by v_commend desc";
					if ($order == 'idasc')
						$orderStr = " order by v_id asc";
					if ($order == 'timeasc')
						$orderStr = " order by v_addtime asc";
					if ($order == 'hitasc')
						$orderStr = " order by v_hit asc";
					if ($order == 'commendasc')
						$orderStr = " order by v_commend asc";
					break;
					break;
				case "topicpage" :
					
					// echo '====='.$typeId.'===='; //专题id
					$sql = "select vod from sea_topic where id='$typeId'";
					$rows = array ();
					$this->dsql->SetQuery ( $sql );
					$this->dsql->Execute ( 'al' );
					while ( $rowr = $this->dsql->GetObject ( 'al' ) ) {
						$rows [] = $rowr;
					}
					unset ( $rowr );
					$zpagevid = str_replace ( "ttttt", ",", $rows [0]->vod );
					$whereStr = " where m.v_recycled=0 and m.v_id in ($zpagevid)";
					break;
			}
			if ($pageListType === 'channel' && function_exists('meili_video_search_ids') && function_exists('meili_channel_is_enabled')) {
				$mCfg = meili_config_read();
				$mOrders = array('id', 'idasc', 'year', 'yearasc', 'hit', 'hitasc', 'dayhit', 'weekhit', 'monthhit', 'time', 'timeasc', 'digg', 'diggasc', 'hot', 'hotasc', 'score', 'scoreasc', 'douban', 'mtime', 'imdb');
				if (meili_channel_is_enabled($mCfg, 'video_list') && in_array($vorder, $mOrders, true)) {
					$mTypeIds = array_values(array_filter(array_map('intval', explode(',', (string)$typeId))));
					if ($mTypeIds) {
						$mFilters = meili_build_video_filters(array('recycled' => 0, 'type_ids_in' => $mTypeIds));
						$mPage = max(1, intval($currentPage));
						$mRes = meili_video_search_ids($mCfg, '', $mFilters, $vorder, $mPage, $vsize, array('channel' => 'video_list', 'cache_channel' => 'video_list', 'filter_summary' => 'video_list:' . implode(',', $mTypeIds)));
						if (!empty($mRes['ok'])) {
							$mIds = isset($mRes['ids']) && is_array($mRes['ids']) ? array_values(array_filter(array_map('intval', $mRes['ids']))) : array();
							if ($mIds) {
								$whereStr = " where m.v_id in (" . implode(',', $mIds) . ")";
								$orderStr = " order by FIELD(m.v_id," . implode(',', $mIds) . ")";
								$limitstart = 0;
								$vsize = count($mIds);
							} else {
								$whereStr = " where 1=0";
								$orderStr = "";
								$limitstart = 0;
								$vsize = 1;
								$TotalResult = 0;
							}
							$GLOBALS['meili_web_result_used'] = true;
						}
					}
				}
			}
			if (!empty($GLOBALS['meili_web_result']) && is_array($GLOBALS['meili_web_result']) && empty($GLOBALS['meili_web_result_used'])) {
				$mw = $GLOBALS['meili_web_result'];
				$mwType = isset($mw['type']) ? $mw['type'] : '';
				$mwMatch = ($pageListType === 'search' && $mwType === 'search') || ($pageListType === 'cascade' && $mwType === 'cascade');
				if ($mwMatch) {
					$mwIds = isset($mw['ids']) && is_array($mw['ids']) ? array_values(array_filter(array_map('intval', $mw['ids']))) : array();
					if ($mwIds) {
						$whereStr = " where m.v_id in (" . implode(',', $mwIds) . ")";
						$orderStr = " order by FIELD(m.v_id," . implode(',', $mwIds) . ")";
						$limitstart = 0;
						$vsize = count($mwIds);
					} else {
						$whereStr = " where 1=0";
						$orderStr = "";
						$limitstart = 0;
						$vsize = 1;
						$TotalResult = 0;
					}
					$GLOBALS['meili_web_result_used'] = true;
				}
			}
			$sql = "select m.*," . $field_des . "," . $field_playdata . " from sea_data m " . $left_des . $left_playdata . $whereStr . " " . $orderStr . " limit $limitstart,$vsize";
			$labelRuleField = buildregx ( $labelRuleField, "is" );
			preg_match_all ( $labelRuleField, $content, $lar );
			$matchfieldarr = $lar [1];
			$matchfieldstrarr = $lar [0];
			$loopstrTotal = "";
			if ($TotalResult == 0) {
				if ($pageListType == "channel")
					$loopstrTotal = $lang ['channellistInfo'] ['0'];
				if ($pageListType == "search")
					$loopstrTotal = $lang ['searchlistInfo'] ['0'] . $searchword . $lang ['searchlistInfo'] ['1'];
				if ($pageListType == "topicpage")
					$loopstrTotal = $lang ['topicpageInfo'] ['0'];
			} else {
				if ($cfg_issqlcache) {
					$mycachefile = md5 ( 'PageList' . $whereStr . $orderStr . $limitstart . $row );
					setCache ( $mycachefile, $sql );
					$rows = getCache ( $mycachefile );
				} else {
					$rows = array ();
					$this->dsql->SetQuery ( $sql );
					$this->dsql->Execute ( $pageListType . 'list' );
					while ( $rowr = $this->dsql->GetObject ( $pageListType . 'list' ) ) {
						$rows [] = $rowr;
					}
					unset ( $rowr );
				}
				$i = 1;
				foreach ( $rows as $row ) {
					$loopstrChannelNew = $loopstrChannel;
					foreach ( $matchfieldarr as $f => $matchfieldstr ) {
						$matchfieldvalue = $matchfieldstrarr [$f];
						$matchfieldstr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $matchfieldstr ) );
						if (strpos ( $matchfieldstr, " " ) > 0) {
							$fieldtemparr = explode ( " ", $matchfieldstr );
							$fieldName = $fieldtemparr [0];
							$fieldAttr = $fieldtemparr [1];
						} else {
							$fieldName = $matchfieldstr;
							$fieldAttr = "";
						}
						switch (trim ( $fieldName )) {
							case "i" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $i, $loopstrChannelNew );
								break;
							case "id" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_id, $loopstrChannelNew );
								break;
							case "typeid" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->tid, $loopstrChannelNew );
								break;
							case "typename" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, getTypeNameOnCache ( $row->tid ) . getExtraTypeName ( $row->v_extratype ), $loopstrChannelNew );
								break;
							case "linktypename" :
								$connector = "</a>";
								$loopstrChannelNew = str_replace ( $matchfieldvalue, "<a href=\"" . getChannelPagesLink ( $row->tid ) . "\">" . getTypeName ( $row->tid ) . $connector . getExtraTypeName ( $row->v_extratype, $connector ) . $connector, $loopstrChannelNew );
								break;
							case "typelink" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, getChannelPagesLink ( $row->tid ), $loopstrChannelNew );
								break;
							case "name" :
								$v_name = $row->v_name;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$namelen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_name = ! empty ( $namelen ) && strlen ( $v_name ) > $namelen ? trimmed_title ( $v_name, $namelen ) : $v_name;
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_name, $loopstrChannelNew );
								break;
							case "colorname" :
								$v_color = $row->v_color;
								$v_name = $row->v_name;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$colornamelen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_name = ! empty ( $colornamelen ) && strlen ( $v_name ) > $colornamelen ? trimmed_title ( $v_name, $colornamelen ) : $v_name;
								$v_name = $v_color ? "<font color=" . $v_color . ">" . $v_name . "</font>" : $v_name;
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_name, $loopstrChannelNew );
								break;
							case "note" :
								$v_note = $row->v_note;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$notelen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_note = ! empty ( $notelen ) && strlen ( $v_note ) > $notelen ? trimmed_title ( $v_note, $notelen ) : $v_note;
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_note, $loopstrChannelNew );
								break;
							case "link" :
								$sdate = date ( 'Y-n', $row->v_addtime );
								$loopstrChannelNew = str_replace ( $matchfieldvalue, getContentLink ( $row->tid, $row->v_id, "link", $sdate, $row->v_enname ), $loopstrChannelNew );
								break;
							case "pic" :
								$v_pic = $row->v_pic;
								 
								if (! empty ( $v_pic )) {
									if (strpos ( ' ' . $v_pic, '://' ) > 0) {
										$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_pic, $loopstrChannelNew );
									} else {
										$loopstrChannelNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . ltrim ( $v_pic, '/' ), $loopstrChannelNew );
									}
								} else {
									$loopstrChannelNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . 'pic/nopic.gif', $loopstrChannelNew );
								}
								break;
							case "spic" :
								$v_spic = $row->v_spic;
								
								if (! empty ( $v_spic )) {
									if (strpos ( ' ' . $v_spic, '://' ) > 0) {
										$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_spic, $loopstrChannelNew );
									} else {
										$loopstrChannelNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . ltrim ( $v_spic, '/' ), $loopstrChannelNew );
									}
								} else {
									$loopstrChannelNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . 'pic/nopic.gif', $loopstrChannelNew );
								}
								break;
							case "gpic" :
								$v_gpic = $row->v_gpic;
								
								if (! empty ( $v_gpic )) {
									if (strpos ( ' ' . $v_gpic, '://' ) > 0) {
										$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_gpic, $loopstrChannelNew );
									} else {
										$loopstrChannelNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . ltrim ( $v_gpic, '/' ), $loopstrChannelNew );
									}
								} else {
									$loopstrChannelNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . 'pic/nopic.gif', $loopstrChannelNew );
								}
								break;
							case "actor" :
								$v_actor = $row->v_actor;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$actorlen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_actor = ! empty ( $actorlen ) && strlen ( $v_actor ) > $actorlen ? trimmed_title ( $v_actor, $actorlen ) : $v_actor;
								$v_actor = getKeywordsList ( $v_actor, "&nbsp;" );
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_actor, $loopstrChannelNew );
								break;
							case "nolinkactor" :
								$v_actor = $row->v_actor;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$actorlen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_actor = ! empty ( $actorlen ) && strlen ( $v_actor ) > $actorlen ? trimmed_title ( $v_actor, $actorlen ) : $v_actor;
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_actor, $loopstrChannelNew );
								break;
							case "hit" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_hit, $loopstrChannelNew );
								break;
							case "dayhit" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_dayhit, $loopstrChannelNew );
								break;
							case "weekhit" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_weekhit, $loopstrChannelNew );
								break;
							case "monthhit" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_monthhit, $loopstrChannelNew );
								break;
							case "nickname" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_nickname, $loopstrChannelNew );
								break;
							case "reweek" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_reweek, $loopstrChannelNew );
								break;
							case "vodlen" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_len, $loopstrChannelNew );
								break;
							case "vodtotal" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_total, $loopstrChannelNew );
								break;
							case "douban" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_douban, $loopstrChannelNew );
								break;
							case "mtime" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_mtime, $loopstrChannelNew );
								break;
							case "imdb" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_imdb, $loopstrChannelNew );
								break;
							case "tvs" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_tvs, $loopstrChannelNew );
								break;
							case "company" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_company, $loopstrChannelNew );
								break;
							case "des" :
								$v_des = htmlspecialchars_decode ( $row->v_content );
								$v_des = Html2Text ( $v_des );
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$deslen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_des = ! empty ( $deslen ) && strlen ( $v_des ) > $deslen ? trimmed_title ( $v_des, $deslen ) : $v_des;
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_des, $loopstrChannelNew );
								break;
							case "time" :
								$timestyle = "";
								$videoTime = $row->v_addtime;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$timestyle = empty ( $fieldAttr ) ? "m-d" : $fieldAttrarr [1];
								switch (trim ( $timestyle )) {
									case "yyyy-mm-dd" :
										$loopstrChannelNew = str_replace ( $matchfieldvalue, MyDate ( "Y-m-d", $videoTime ), $loopstrChannelNew );
										break;
									case "yy-mm-dd" :
										$loopstrChannelNew = str_replace ( $matchfieldvalue, MyDate ( "y-m-d", $videoTime ), $loopstrChannelNew );
										break;
									case "yyyy-m-d" :
										$loopstrChannelNew = str_replace ( $matchfieldvalue, MyDate ( "Y-n-j", $videoTime ), $loopstrChannelNew );
										break;
									case "mm-dd" :
									default :
										$loopstrChannelNew = str_replace ( $matchfieldvalue, MyDate ( "m-d", $videoTime ), $loopstrChannelNew );
								}
								break;
							case "from" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, getFromStr ( $row->v_playdata ), $loopstrChannelNew );
								break;
							case "state" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_state, $loopstrChannelNew );
								break;
							case "commend" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_commend, $loopstrChannelNew );
								break;
							case "publishtime" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_publishyear, $loopstrChannelNew );
								break;
							case "ver" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_ver, $loopstrChannelNew );
								break;
							case "longtxt" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_longtxt, $loopstrChannelNew );
								break;
							case "publisharea" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_publisharea, $loopstrChannelNew );
								break;
							case "playlink" :
								if ($GLOBALS ['cfg_isalertwin'] == 1)
									$playlink_str = "javascript:openWin('" . getPlayLink2 ( $row->tid, $row->v_id, date ( 'Y-n', $row->v_addtime ), $row->v_enname ) . "'," . ($GLOBALS ['cfg_alertwinw']) . "," . ($GLOBALS ['cfg_alertwinh']) . ",250,100,1)";
								else
									$playlink_str = getPlayLink2 ( $row->tid, $row->v_id, date ( 'Y-n', $row->v_addtime ), $row->v_enname );
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $playlink_str, $loopstrChannelNew );
								break;
							case "favLink" :
																if (isset ( $_SESSION ['sea_user_auth'] ) || $GLOBALS ['cfg_user'] == 1) {
									$uid = $_SESSION ['sea_user_id'] ?? '';
									$favLink_str = "javascript:AddFav('" . $row->v_id . "','$uid')";
								} else {
									$favLink_str = "#";
								}
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $favLink_str, $loopstrChannelNew );
								break;
							case "director" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_director, $loopstrChannelNew );
								break;
							case "money" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_money, $loopstrChannelNew );
								break;
							case "lang" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_lang, $loopstrChannelNew );
								break;
							case "digg" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_digg, $loopstrChannelNew );
								break;
							case "tread" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_tread, $loopstrChannelNew );
								break;
							case "scorenum" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_score, $loopstrChannelNew );
								break;
							case "scorenumer" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, sea_score_effective_num ( $row->v_score, $row->v_scorenum ), $loopstrChannelNew );
								break;
							case "score" :
								$score = sea_score_average ( $row->v_score, $row->v_scorenum );
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $score, $loopstrChannelNew );
								break;
							case "keyword" :
								$v_tags = getKeywordsList ( $row->v_tags, "&nbsp;" );
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_tags, $loopstrChannelNew );
								break;
							case "nolinkkeyword" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_tags, $loopstrChannelNew );
								break;
							case "jqtype" :
								$v_jq = getJqList ( $row->v_jq, "&nbsp;" );
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_jq, $loopstrChannelNew );
								break;
							case "nolinkjqtype" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_jq, $loopstrChannelNew );
								break;
							case "plnum" :
								$PLnumSQL=$this->dsql->getOne("select count(id) as dd from sea_comment where v_id=".$row->v_id);
								$vPLnum=$PLnumSQL['dd'];
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $vPLnum, $loopstrChannelNew );
								break;
						}
					}
					$i = $i + 1;
					$loopstrTotal = $loopstrTotal . $loopstrChannelNew;
				}
				unset ( $rows );
			}
			$content = str_replace ( $ar [0] [$m], $loopstrTotal, $content );
		}
		$labelRulePagelist = buildregx ( $labelRulePagelist, "is" );
		preg_match_all ( $labelRulePagelist, $content, $plar );
		$arlen = count ( $plar [1] );
		for($p = 0; $p < $arlen; $p ++) {
			if ($TotalResult == 0) {
				$content = str_replace ( $plar [0] [$p], "", $content );
			} else {
				$fieldAttr = $plar [1] [$p];
				$fieldAttr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $fieldAttr ) );
				$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
				$lenPagelist = empty ( $fieldAttr ) ? 10 : intval ( $fieldAttrarr [1] );
				$strPagelist = pageNumberLinkInfo ( $currentPage, $lenPagelist, $TotalPage, $pageListType, $TotalResult, $currentTypeId );
				$content = str_replace ( $plar [0] [$p], $strPagelist, $content );
			}
		}
		$tpages = $TotalPage == 0 ? 1 : $TotalPage;
		if (strpos ( $content, "{/" . $pageListType . "list:pagenumber}" ) > 0) {
			preg_match_all ( "|{" . $pageListType . "list:pagenumber(.*?)}(.*?){/" . $pageListType . "list:pagenumber}|is", $content, $matchesPagelist );
			foreach ( $matchesPagelist [1] as $k => $matchPagelist ) {
				$attr = $this->parseAttr ( $matchPagelist );
				$len = $attr ['len'];
				$len = empty ( $len ) ? 10 : $len;
				$strPagelist = $matchesPagelist [2] [$k];
				$strPagelist = makePageNumberLoop2 ( $currentPage, $len, $tpages, $strPagelist, $pageListType, $currentTypeId );
				$content = str_replace ( $matchesPagelist [0] [$k], $strPagelist, $content );
			}
		}
		$content = str_replace ( "{" . $pageListType . "list:page}", $currentPage, $content );
		$content = str_replace ( "{" . $pageListType . "list:pagecount}", $tpages, $content );
		$content = str_replace ( "{" . $pageListType . "list:recordcount}", $TotalResult, $content );
		$content = str_replace ( "{" . $pageListType . "list:firstlink}", getPageLink ( 1, $pageListType, $currentTypeId ), $content );
		$content = str_replace ( "{" . $pageListType . "list:backlink}", getPageLink ( $currentPage - 1, $pageListType, $currentTypeId ), $content );
		$content = str_replace ( "{" . $pageListType . "list:nextlink}", getPageLink ( $currentPage + 1, $pageListType, $currentTypeId ), $content );
		$content = str_replace ( "{" . $pageListType . "list:lastlink}", getPageLink ( $tpages, $pageListType, $currentTypeId ), $content );
		if (function_exists('meili_slowlog_pending_flush')) {
			meili_slowlog_pending_flush('video_search');
			meili_slowlog_pending_flush('filter');
		}
		$GLOBALS['meili_web_result'] = null;
		$GLOBALS['meili_web_result_used'] = false;
		return $content;
	}
	function parseNewsPageList($content, $typeId, $currentPage, $totalPages, $pageListType, $currentTypeId = -444) {
		global $cfg_issqlcache, $lang;
		$attrDictionary = array ();
		$labelRule = buildregx ( "{seacms:" . $pageListType . "list(.*?)}(.*?){/seacms:" . $pageListType . "list}", "is" );
		$labelRuleField = "\[" . $pageListType . "list:(.*?)\]";
		$labelRulePagelist = "\[" . $pageListType . "list:pagenumber(.*?)\]";
		preg_match_all ( $labelRule, $content, $ar );
		$arlen = count ( $ar [1] );
		for($m = 0; $m < $arlen; $m ++) {
			$attrStr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $ar [1] [$m] ) );
			$loopstrChannel = $ar [2] [$m];
			$attrDictionary = $this->parseAttr ( $attrStr );
			$vsize = empty ( $attrDictionary ["size"] ) ? 12 : max ( 1, intval ( $attrDictionary ["size"] ) );
			$vorder = empty ( $attrDictionary ["order"] ) ? "time" : $attrDictionary ["order"];
			if (intval ( $currentPage ) > intval ( $totalPages ))
				$currentPage = $totalPages;
			unset ( $attrDictionary );
			$limitstart = ($currentPage - 1) * $vsize;
			if ($limitstart < 0)
				$limitstart = 0;
			$row = $vsize;
			switch ($vorder) {
				case "id" :
					$orderStr = " order by n_id desc";
					break;
				case "hit" :
					$orderStr = " order by n_hit desc";
					break;
				case "time" :
					$orderStr = " order by n_addtime desc";
					break;
				case "name" :
					$orderStr = " order by n_title asc";
					break;
				case "digg" :
					$orderStr = " order by n_digg desc";
					break;
				case "hot" :
					$orderStr = " order by n_hit desc";
					break;
				case "letter" :
					$orderStr = " order by n_letter asc";
					break;
			}
			switch ($pageListType) {
				case "newspage" :
					$whereStr = " where n_recycled=0 and tid in (" . $typeId . ")";
					break;
				case "newssearch" :
					global $searchtype, $searchword;
					switch (intval ( $searchtype )) {
						case - 1 :
							$whereStr = " where n_recycled=0 and (n_title like '%$searchword%' or n_keyword like '%$searchword%' or n_author like '%$searchword%' or n_from like '%$searchword%')";
							break;
						case 1 :
							$whereStr = " where n_recycled=0 and n_title like '%$searchword%'";
							break;
					}
					break;
				case "topicnewspage" :
					
					// echo '====='.$typeId.'===='; //专题id
					$sql = "select news from sea_topic where id='$typeId'";
					//die($sql);
					$rows = array ();
					$this->dsql->SetQuery ( $sql );
					$this->dsql->Execute ( 'al' );
					$rowr = $this->dsql->GetObject ( 'al' );
					$zpagevid = str_replace ( "ttttt", ",", $rowr->news );
					$whereStr = " where n_recycled=0 and n_id in ($zpagevid)";
				
					break;
			}
			$meiliNewsUsed = false;
			if (function_exists ( 'meili_news_search_ids' )) {
				if ($pageListType === 'newspage') {
					$mCfg = meili_config_read ();
					$mTypeIds = array_values ( array_filter ( array_map ( 'intval', explode ( ',', (string)$typeId ) ) ) );
					$mFilters = meili_build_news_filters ( array ('recycled' => 0, 'type_ids' => $mTypeIds ) );
					$mOrder = $vorder === 'id' ? 'id' : ($vorder === 'name' ? 'name' : ($vorder === 'digg' ? 'digg' : ($vorder === 'letter' ? 'letter' : ($vorder === 'hit' || $vorder === 'hot' ? 'hit' : 'time'))));
					$mRes = meili_news_search_ids ( $mCfg, '', $mFilters, $mOrder, $currentPage, $vsize, array ('channel' => 'news_list', 'cache_channel' => 'news_list', 'filter_summary' => 'newspage:' . implode ( ',', $mTypeIds ) ) );
					if ($mRes ['ok']) {
						$mIds = is_array ( $mRes ['ids'] ) ? array_values ( array_filter ( array_map ( 'intval', $mRes ['ids'] ) ) ) : array ();
						if ($mIds) {
							$whereStr = ' where n_id in (' . implode ( ',', $mIds ) . ')';
							$orderStr = ' order by FIELD(n_id,' . implode ( ',', $mIds ) . ')';
						} else {
							$whereStr = ' where 1=0';
							$orderStr = '';
						}
						$limitstart = 0;
						$row = max ( 1, count ( $mIds ) );
						$TotalResult = intval ( $mRes ['total'] );
						$meiliNewsUsed = true;
					}
				} elseif ($pageListType === 'newssearch' && ! empty ( $GLOBALS ['meili_news_result'] ) && is_array ( $GLOBALS ['meili_news_result'] ) && empty ( $GLOBALS ['meili_news_result_used'] )) {
					$mn = $GLOBALS ['meili_news_result'];
					if ((isset ( $mn ['type'] ) ? $mn ['type'] : '') === 'newssearch') {
						$mIds = isset ( $mn ['ids'] ) && is_array ( $mn ['ids'] ) ? array_values ( array_filter ( array_map ( 'intval', $mn ['ids'] ) ) ) : array ();
						if ($mIds) {
							$whereStr = ' where n_id in (' . implode ( ',', $mIds ) . ')';
							$orderStr = ' order by FIELD(n_id,' . implode ( ',', $mIds ) . ')';
						} else {
							$whereStr = ' where 1=0';
							$orderStr = '';
						}
						$limitstart = 0;
						$row = max ( 1, count ( $mIds ) );
						$TotalResult = intval ( isset ( $mn ['total'] ) ? $mn ['total'] : 0 );
						$meiliNewsUsed = true;
						$GLOBALS ['meili_news_result_used'] = true;
					}
				}
			}
			$sql = "select * from sea_news " . $whereStr . " " . $orderStr . " limit $limitstart,$row";
			//die($sql);
			if (! $meiliNewsUsed) {
				$cquery = "Select count(*) as dd From `sea_news` " . $whereStr;
				$row = $this->dsql->GetOne ( $cquery );
				if (is_array ( $row )) {
					$TotalResult = $row ['dd'];
				} else {
					$TotalResult = 0;
				}
			}
			$TotalPage = ceil ( $TotalResult / $vsize );
			$labelRuleField = buildregx ( $labelRuleField, "is" );
			preg_match_all ( $labelRuleField, $content, $lar );
			$matchfieldarr = $lar [1];
			$matchfieldstrarr = $lar [0];
			$loopstrTotal = "";
			$i = 1;
			if ($TotalResult == 0) {
				$loopstrTotal = $lang ['channellistInfo'] ['0'];
			} else {
				if ($cfg_issqlcache) {
					$mycachefile = md5 ( 'newsPageList' . $whereStr . $orderStr . $limitstart . $row );
					setCache ( $mycachefile, $sql );
					$rows = getCache ( $mycachefile );
				} else {
					$rows = array ();
					$this->dsql->SetQuery ( $sql );
					$this->dsql->Execute ( 'newsPageList' );
					while ( $rowr = $this->dsql->GetObject ( 'newsPageList' ) ) {
						$rows [] = $rowr;
					}
					unset ( $rowr );
				}
				foreach ( $rows as $row ) {
					$loopstrChannelNew = $loopstrChannel;
					foreach ( $matchfieldarr as $f => $matchfieldstr ) {
						$matchfieldvalue = $matchfieldstrarr [$f];
						$matchfieldstr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $matchfieldstr ) );
						if (strpos ( $matchfieldstr, " " ) > 0) {
							$fieldtemparr = explode ( " ", $matchfieldstr );
							$fieldName = $fieldtemparr [0];
							$fieldAttr = $fieldtemparr [1];
						} else {
							$fieldName = $matchfieldstr;
							$fieldAttr = "";
						}
						switch (trim ( $fieldName )) {
							case "id" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->n_id, $loopstrChannelNew );
								break;
							case "typeid" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->tid, $loopstrChannelNew );
								break;
							case "name" :
							case "title" :
								$v_name = $row->n_title;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$namelen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_name = ! empty ( $namelen ) && strlen ( $v_name ) > $namelen ? trimmed_title ( $v_name, $namelen ) : $v_name;
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_name, $loopstrChannelNew );
								break;
							case "colortitle" :
							case "colorname" :
								$v_color = $row->n_color;
								$v_name = $row->n_title;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$colornamelen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_name = ! empty ( $colornamelen ) && strlen ( $v_name ) > $colornamelen ? trimmed_title ( $v_name, $colornamelen ) : $v_name;
								$v_name = $v_color ? "<font color=" . $v_color . ">" . $v_name . "</font>" : $v_name;
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_name, $loopstrChannelNew );
								break;
							case "note" :
								$v_note = $row->n_note;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$notelen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_note = ! empty ( $notelen ) && strlen ( $v_note ) > $notelen ? trimmed_title ( $v_note, $notelen ) : $v_note;
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_note, $loopstrChannelNew );
								break;
							case "author" :
							    $v_des = Html2Text ( $row->n_author );
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$deslen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_des = preg_replace ( '/\{news\:video(.*?)\}/is', '', $v_des );
								$v_des = ! empty ( $deslen ) && strlen ( $v_des ) > $deslen ? trimmed_title ( $v_des, $deslen ) : $v_des;
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_des, $loopstrChannelNew );
								break;
							case "keyword" :
								$v_actor = $row->n_keyword;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$actorlen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_actor = ! empty ( $actorlen ) && strlen ( $v_actor ) > $actorlen ? trimmed_title ( $v_actor, $actorlen ) : $v_actor;
								$v_actor = getnewsKeywordsList( $v_actor, "&nbsp;" );
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_actor, $loopstrChannelNew );
								break;
							case "content" :
							case "des" :
								$v_des = Html2Text ( $row->n_content );
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$deslen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_des = preg_replace ( '/\{news\:video(.*?)\}/is', '', $v_des );
								$v_des = ! empty ( $deslen ) && strlen ( $v_des ) > $deslen ? trimmed_title ( $v_des, $deslen ) : $v_des;
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_des, $loopstrChannelNew );
								break;
							case "outline" :
								$v_des = Html2Text ( $row->n_outline );
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$deslen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_des = ! empty ( $deslen ) && strlen ( $v_des ) > $deslen ? trimmed_title ( $v_des, $deslen ) : $v_des;
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_des, $loopstrChannelNew );
								break;
							case "time" :
								$timestyle = "";
								$videoTime = $row->n_addtime;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$timestyle = empty ( $fieldAttr ) ? "m-d" : $fieldAttrarr [1];
								switch (trim ( $timestyle )) {
									case "yyyy-mm-dd" :
										$loopstrChannelNew = str_replace ( $matchfieldvalue, MyDate ( "Y-m-d", $videoTime ), $loopstrChannelNew );
										break;
									case "yy-mm-dd" :
										$loopstrChannelNew = str_replace ( $matchfieldvalue, MyDate ( "y-m-d", $videoTime ), $loopstrChannelNew );
										break;
									case "yyyy-m-d" :
										$loopstrChannelNew = str_replace ( $matchfieldvalue, MyDate ( "Y-n-j", $videoTime ), $loopstrChannelNew );
										break;
									case "mm-dd" :
									default :
										$loopstrChannelNew = str_replace ( $matchfieldvalue, MyDate ( "m-d", $videoTime ), $loopstrChannelNew );
								}
								break;
							case "i" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $i, $loopstrChannelNew );
								break;
							case "digg" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->n_digg, $loopstrChannelNew );
								break;
							case "score" :
								$score = sea_score_average ( $row->n_score, $row->n_scorenum );
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $score, $loopstrChannelNew );
								break;
							case "tread" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->n_tread, $loopstrChannelNew );
								break;
							case "scorenum" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->n_score, $loopstrChannelNew );
								break;
							case "scorenumer" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, sea_score_effective_num ( $row->n_score, $row->n_scorenum ), $loopstrChannelNew );
								break;
							case "typename" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, getNewsTypeNameOnCache ( $row->tid ), $loopstrChannelNew );
								break;
							case "typelink" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, getnewspageLink ( $row->tid ), $loopstrChannelNew );
								break;
							case "link" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, getArticleLink ( $row->tid, $row->n_id, '' ), $loopstrChannelNew );
								break;
							case "pic" :
								$v_pic = $row->n_pic;
								
								if (! empty ( $v_pic )) {
									if (strpos ( ' ' . $v_pic, '://' ) > 0) {
										$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_pic, $loopstrChannelNew );
									} else {
										$loopstrChannelNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . ltrim ( $v_pic, '/' ), $loopstrChannelNew );
									}
								} else {
									$loopstrChannelNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . 'pic/nopic.gif', $loopstrChannelNew );
								}
								
								break;
							case "spic" :
								$v_pic = $row->n_spic;
								
								if (! empty ( $v_pic )) {
									if (strpos ( ' ' . $v_pic, '://' ) > 0) {
										$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_pic, $loopstrChannelNew );
									} else {
										$loopstrChannelNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . ltrim ( $v_pic, '/' ), $loopstrChannelNew );
									}
								} else {
									$loopstrChannelNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . 'pic/nopic.gif', $loopstrChannelNew );
								}
								
								break;
							case "gpic" :
								$v_pic = $row->n_gpic;
								
								if (! empty ( $v_pic )) {
									if (strpos ( ' ' . $v_pic, '://' ) > 0) {
										$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_pic, $loopstrChannelNew );
									} else {
										$loopstrChannelNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . ltrim ( $v_pic, '/' ), $loopstrChannelNew );
									}
								} else {
									$loopstrChannelNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . 'pic/nopic.gif', $loopstrChannelNew );
								}
								
								break;
							case "hit" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->n_hit, $loopstrChannelNew );
								break;
							case "letter" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->n_letter, $loopstrChannelNew );
								break;
							case "commend" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->n_commend, $loopstrChannelNew );
								break;
							case "from" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->n_from, $loopstrChannelNew );
								break;
						}
					}
					$i = $i + 1;
					$loopstrTotal = $loopstrTotal . $loopstrChannelNew;
				}
			}
			$content = str_replace ( $ar [0] [$m], $loopstrTotal, $content );
		}
		$labelRulePagelist = buildregx ( $labelRulePagelist, "is" );
		preg_match_all ( $labelRulePagelist, $content, $plar );
		$arlen = count ( $plar [1] );
		for($p = 0; $p < $arlen; $p ++) {
			if ($TotalResult == 0) {
				$content = str_replace ( $plar [0] [$p], "", $content );
			} else {
				$fieldAttr = $plar [1] [$p];
				$fieldAttr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $fieldAttr ) );
				$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
				$lenPagelist = empty ( $fieldAttr ) ? 10 : intval ( $fieldAttrarr [1] );
				$strPagelist = pageNumberLinkInfo ( $currentPage, $lenPagelist, $TotalPage, $pageListType, $TotalResult, $currentTypeId );
				$content = str_replace ( $plar [0] [$p], $strPagelist, $content );
			}
		}
		$tpages = $TotalPage == 0 ? 1 : $TotalPage;
		if (strpos ( $content, "{/" . $pageListType . "list:pagenumber}" ) > 0) {
			preg_match_all ( "|{" . $pageListType . "list:pagenumber(.*?)}(.*?){/" . $pageListType . "list:pagenumber}|is", $content, $matchesPagelist );
			foreach ( $matchesPagelist [1] as $k => $matchPagelist ) {
				$attr = $this->parseAttr ( $matchPagelist );
				$len = $attr ['len'];
				$len = empty ( $len ) ? 10 : $len;
				$strPagelist = $matchesPagelist [2] [$k];
				$strPagelist = makePageNumberLoop2 ( $currentPage, $len, $tpages, $strPagelist, $pageListType, $currentTypeId );
				$content = str_replace ( $matchesPagelist [0] [$k], $strPagelist, $content );
			}
		}
		$content = str_replace ( "{" . $pageListType . "list:page}", $currentPage, $content );
		$content = str_replace ( "{" . $pageListType . "list:pagecount}", $tpages, $content );
		$content = str_replace ( "{" . $pageListType . "list:recordcount}", $TotalResult, $content );
		$content = str_replace ( "{" . $pageListType . "list:firstlink}", getPageLink ( 1, $pageListType, $currentTypeId ), $content );
		$content = str_replace ( "{" . $pageListType . "list:backlink}", getPageLink ( $currentPage - 1, $pageListType, $currentTypeId ), $content );
		$content = str_replace ( "{" . $pageListType . "list:nextlink}", getPageLink ( $currentPage + 1, $pageListType, $currentTypeId ), $content );
		$content = str_replace ( "{" . $pageListType . "list:lastlink}", getPageLink ( $tpages, $pageListType, $currentTypeId ), $content );
		return $content;
	}
	function parseTopicList($content) {
		global $lang;
		if (strpos ( $content, '{seacms:topiclist' ) === false) {
			return $content;
		} else {
			global $cfg_issqlcache;
			$attrDictionary = array ();
			$labelRule = buildregx ( "{seacms:topiclist(.*?)}(.*?){/seacms:topiclist}", "is" );
			preg_match_all ( $labelRule, $content, $ar );
			$arlen = count ( $ar [1] );
			for($m = 0; $m < $arlen; $m ++) {
				$attrStr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $ar [1] [$m] ) );
				$loopstrTopiclist = $ar [2] [$m];
				$attrDictionary = $this->parseAttr ( $attrStr );
				$id = empty ( $attrDictionary ["id"] ) ? 'all' : $attrDictionary ["id"];
				$num = empty ( $attrDictionary ["num"] ) ? 10 : $attrDictionary ["num"];
				$start = empty ( $attrDictionary ["start"] ) ? 0 : $attrDictionary ["start"] - 1;
				unset ( $attrDictionary );
				if ($id != 'all') {
					if (strpos ( $id, ',' ) > 0)
						$whereTopic = " where id in (" . $id . ")";
					else
						$whereTopic = " where id = " . $id;
				} else {
					$whereTopic = "";
				}
				$cquery = "Select count(*) as dd From `sea_topic`";
				$row = $this->dsql->GetOne ( $cquery );
				if (is_array ( $row )) {
					$TotalResult = $row ['dd'];
				} else {
					$TotalResult = 0;
				}
				$sql = "select * from sea_topic" . $whereTopic . " order by sort desc limit $start,$num";
				$rows = array();
				if ($TotalResult == 0) {
					$loopstrTotal = $lang ['topicpageInfo'] ['0'];
				} else {
					if ($cfg_issqlcache) {
						$mycachefile = md5 ( 'topiclist' );
						setCache ( $mycachefile, $sql );
						$rows = getCache ( $mycachefile );
					} else {
						$rows = array ();
						$this->dsql->SetQuery ( $sql );
						$this->dsql->Execute ( 'topiclist' );
						while ( $rowr = $this->dsql->GetObject ( 'topiclist' ) ) {
							$rows [] = $rowr;
						}
						unset ( $rowr );
					}
				}
				$labelRuleField = buildregx ( "\[topiclist:(.*?)\]", "is" );
				preg_match_all ( $labelRuleField, $content, $lar );
				$matchfieldarr = $lar [1];
				$matchfieldstrarr = $lar [0];
				$loopstrTotal = "";
				$i = $start;
				$n = 1;
				foreach ( $rows as $row ) {
					$loopstrTopiclistNew = $loopstrTopiclist;
					foreach ( $matchfieldarr as $f => $matchfieldstr ) {
						$matchfieldvalue = $matchfieldstrarr [$f];
						$matchfieldstr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $matchfieldstr ) );
						if (strpos ( $matchfieldstr, " " ) > 0) {
							$fieldtemparr = explode ( " ", $matchfieldstr );
							$fieldName = $fieldtemparr [0];
							$fieldAttr = $fieldtemparr [1];
						} else {
							$fieldName = $matchfieldstr;
							$fieldAttr = "";
						}
						switch (trim ( $fieldName )) {
							case "i" :
								$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $i, $loopstrTopiclistNew );
								break;
							case "n" :
								$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $n, $loopstrTopiclistNew );
								break;
							case "id" :
								$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $row->id, $loopstrTopiclistNew );
								break;
							case "name" :
								$name = $row->name;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$namelen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$name = ! empty ( $namelen ) && strlen ( $name ) > $namelen ? trimmed_title ( $name, $namelen ) : $name;
								$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $name, $loopstrTopiclistNew );
								break;
							case "count" :
								$loopstrTopiclistNew = str_replace ( $matchfieldvalue, getTopicNum ( $row->id ), $loopstrTopiclistNew );
								break;
							case "pic" :
								$pic = $row->pic;
								if (! empty ( $pic )) {
									if (strpos ( ' ' . $pic, '://' ) > 0) {
										$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $pic, $loopstrTopiclistNew );
									} else {
										$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $GLOBALS ['cfg_cmspath'] . "/" . $pic, $loopstrTopiclistNew );
									}
								} else {
									$loopstrTopiclistNew = str_replace ( $matchfieldvalue, "/" . $GLOBALS ['cfg_cmspath'] . "pic/nopic.gif", $loopstrTopiclistNew );
								}
								break;
							case "spic" :
								$pic = $row->spic;
								if (! empty ( $pic )) {
									if (strpos ( ' ' . $pic, '://' ) > 0) {
										$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $pic, $loopstrTopiclistNew );
									} else {
										$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $GLOBALS ['cfg_cmspath'] . "/" . $pic, $loopstrTopiclistNew );
									}
								} else {
									$loopstrTopiclistNew = str_replace ( $matchfieldvalue, "/" . $GLOBALS ['cfg_cmspath'] . "pic/nopic.gif", $loopstrTopiclistNew );
								}
								break;
							case "gpic" :
								$pic = $row->gpic;
								if (! empty ( $pic )) {
									if (strpos ( ' ' . $pic, '://' ) > 0) {
										$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $pic, $loopstrTopiclistNew );
									} else {
										$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $GLOBALS ['cfg_cmspath'] . "/" . $pic, $loopstrTopiclistNew );
									}
								} else {
									$loopstrTopiclistNew = str_replace ( $matchfieldvalue, "/" . $GLOBALS ['cfg_cmspath'] . "pic/nopic.gif", $loopstrTopiclistNew );
								}
								break;
							case "link" :
								if ($GLOBALS ['cfg_runmode'] == '0') {
									$topicLink = "/" . $GLOBALS ['cfg_cmspath'] . $GLOBALS ['cfg_filesuffix'] . "/" . $row->enname . $GLOBALS ['cfg_filesuffix2'];
								}
								if ($GLOBALS ['cfg_runmode'] == '1')
								{
									$topicLink = "/" . $GLOBALS ['cfg_cmspath'] . $GLOBALS ['cfg_filesuffix'] . "/?" . $row->id . $GLOBALS ['cfg_filesuffix2'];
								}
								if ($GLOBALS ['cfg_runmode'] == '2') {
									$topicLink = "/" . $GLOBALS ['cfg_cmspath'] . $GLOBALS ['cfg_filesuffix'] . "/" . $row->id . $GLOBALS ['cfg_filesuffix2'];
								}
								$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $topicLink, $loopstrTopiclistNew );
								break;
							case "des" :
								$des = htmlspecialchars_decode ( $row->des );
								$des = Html2Text ( $des );
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$deslen = empty ( $fieldAttr ) ? 200 : intval ( $fieldAttrarr [1] );
								$des = ! empty ( $deslen ) && strlen ( $des ) > $deslen ? trimmed_title ( $des, $deslen ) : $des;
								$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $des, $loopstrTopiclistNew );
								break;
							case "keyword" :
								$des = Html2Text ( $row->keyword );
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$deslen = empty ( $fieldAttr ) ? 200 : intval ( $fieldAttrarr [1] );
								$des = ! empty ( $deslen ) && strlen ( $des ) > $deslen ? trimmed_title ( $des, $deslen ) : $des;
								$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $des, $loopstrTopiclistNew );
								break;
							case "content" :
								$des = Html2Text ( $row->content );
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$deslen = empty ( $fieldAttr ) ? 200 : intval ( $fieldAttrarr [1] );
								$des = ! empty ( $deslen ) && strlen ( $des ) > $deslen ? trimmed_title ( $des, $deslen ) : $des;
								$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $des, $loopstrTopiclistNew );
								break;
							case "addtime" :
								$timestyle = "";
								$videoTime = $row->addtime;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$timestyle = empty ( $fieldAttr ) ? "m-d" : $fieldAttrarr [1];
								switch (trim ( $timestyle )) {
									case "yyyy-mm-dd" :
										$loopstrTopiclistNew = str_replace ( $matchfieldvalue, MyDate ( "Y-m-d", $videoTime ), $loopstrTopiclistNew );
										break;
									case "yy-mm-dd" :
										$loopstrTopiclistNew = str_replace ( $matchfieldvalue, MyDate ( "y-m-d", $videoTime ), $loopstrTopiclistNew );
										break;
									case "yyyy-m-d" :
										$loopstrTopiclistNew = str_replace ( $matchfieldvalue, MyDate ( "Y-n-j", $videoTime ), $loopstrTopiclistNew );
										break;
									case "mm-dd" :
									default :
										$loopstrTopiclistNew = str_replace ( $matchfieldvalue, MyDate ( "m-d", $videoTime ), $loopstrTopiclistNew );
								}
								break;
						}
					}
					$i = $i + 1;
					$n = $n + 1;
					$loopstrTotal .= $loopstrTopiclistNew;
				}
				$content = str_replace ( $ar [0] [$m], $loopstrTotal, $content );
			}
			return $content;
		}
	}
	function parseTopicIndexList($content, $currentPage) {
		global $lang;
		if (strpos ( $content, '{seacms:topicindexlist' ) === false) {
			return $content;
		} else {
			global $cfg_issqlcache;
			$attrDictionary = array ();
			$labelRule = buildregx ( "{seacms:topicindexlist(.*?)}(.*?){/seacms:topicindexlist}", "is" );
			preg_match_all ( $labelRule, $content, $ar );
			$arlen = count ( $ar [1] );
			for($m = 0; $m < $arlen; $m ++) {
				$attrStr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $ar [1] [$m] ) );
				$loopstrTopiclist = $ar [2] [$m];
				$attrDictionary = $this->parseAttr ( $attrStr );
				$vsize = empty ( $attrDictionary ["size"] ) ? 12 : max ( 1, intval ( $attrDictionary ["size"] ) );
				unset ( $attrDictionary );
				$cquery = "Select count(*) as dd From `sea_topic`";
				$row = $this->dsql->GetOne ( $cquery );
				if (is_array ( $row )) {
					$TotalResult = $row ['dd'];
				} else {
					$TotalResult = 0;
				}
				$TotalPage = ceil ( $TotalResult / $vsize );
				$limitstart = ($currentPage - 1) * $vsize;
				$sql = "select * from sea_topic order by sort desc limit $limitstart,$vsize";
				if ($TotalResult == 0) {
					$loopstrTotal = $lang ['topicpageInfo'] ['0'];
				} else {
					if ($cfg_issqlcache) {
						$mycachefile = md5 ( 'topicindexlist' );
						setCache ( $mycachefile, $sql );
						$rows = getCache ( $mycachefile );
					} else {
						$rows = array ();
						$this->dsql->SetQuery ( $sql );
						$this->dsql->Execute ( 'topicindexlist' );
						while ( $rowr = $this->dsql->GetObject ( 'topicindexlist' ) ) {
							$rows [] = $rowr;
						}
						unset ( $rowr );
					}
					$loopstrTotal = "";
				}
				$labelRuleField = buildregx ( "\[topicindexlist:(.*?)\]", "is" );
				preg_match_all ( $labelRuleField, $content, $lar );
				$matchfieldarr = $lar [1];
				$matchfieldstrarr = $lar [0];
				$i = 1;
				foreach ( $rows ?? [] as $row ) {
					$loopstrTopiclistNew = $loopstrTopiclist;
					foreach ( $matchfieldarr as $f => $matchfieldstr ) {
						$matchfieldvalue = $matchfieldstrarr [$f];
						$matchfieldstr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $matchfieldstr ) );
						if (strpos ( $matchfieldstr, " " ) > 0) {
							$fieldtemparr = explode ( " ", $matchfieldstr );
							$fieldName = $fieldtemparr [0];
							$fieldAttr = $fieldtemparr [1];
						} else {
							$fieldName = $matchfieldstr;
							$fieldAttr = "";
						}
						switch (trim ( $fieldName )) {
							case "i" :
								$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $i, $loopstrTopiclistNew );
								break;
							case "name" :
								$name = $row->name;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$namelen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$name = ! empty ( $namelen ) && strlen ( $name ) > $namelen ? trimmed_title ( $name, $namelen ) : $name;
								$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $name, $loopstrTopiclistNew );
								break;
							case "count" :
								$loopstrTopiclistNew = str_replace ( $matchfieldvalue, getTopicNum ( $row->id ), $loopstrTopiclistNew );
								break;
							case "pic" :
								$pic = $row->pic;
								if (! empty ( $pic )) {
									if (strpos ( ' ' . $pic, '://' ) > 0) {
										$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $pic, $loopstrTopiclistNew );
									} else {
										$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $GLOBALS ['cfg_cmspath'] . "/" . $pic, $loopstrTopiclistNew );
									}
								} else {
									$loopstrTopiclistNew = str_replace ( $matchfieldvalue, "/" . $GLOBALS ['cfg_cmspath'] . "pic/nopic.gif", $loopstrTopiclistNew );
								}
								break;
							case "spic" :
								$pic = $row->spic;
								if (! empty ( $pic )) {
									if (strpos ( ' ' . $pic, '://' ) > 0) {
										$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $pic, $loopstrTopiclistNew );
									} else {
										$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $GLOBALS ['cfg_cmspath'] . "/" . $pic, $loopstrTopiclistNew );
									}
								} else {
									$loopstrTopiclistNew = str_replace ( $matchfieldvalue, "/" . $GLOBALS ['cfg_cmspath'] . "pic/nopic.gif", $loopstrTopiclistNew );
								}
								break;
							case "gpic" :
								$pic = $row->gpic;
								if (! empty ( $pic )) {
									if (strpos ( ' ' . $pic, '://' ) > 0) {
										$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $pic, $loopstrTopiclistNew );
									} else {
										$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $GLOBALS ['cfg_cmspath'] . "/" . $pic, $loopstrTopiclistNew );
									}
								} else {
									$loopstrTopiclistNew = str_replace ( $matchfieldvalue, "/" . $GLOBALS ['cfg_cmspath'] . "pic/nopic.gif", $loopstrTopiclistNew );
								}
								break;
							case "link" :
								if ($GLOBALS ['cfg_runmode'] == '0') {
									$topicLink = "/" . $GLOBALS ['cfg_cmspath'] . $GLOBALS ['cfg_filesuffix'] . "/" . $row->enname . $GLOBALS ['cfg_filesuffix2'];
								}
								if ($GLOBALS ['cfg_runmode'] == '1')
								{
									$topicLink = "/" . $GLOBALS ['cfg_cmspath'] . $GLOBALS ['cfg_filesuffix'] . "/?" . $row->id . $GLOBALS ['cfg_filesuffix2'];
								}
								if ($GLOBALS ['cfg_runmode'] == '2') {
									$topicLink = "/" . $GLOBALS ['cfg_cmspath'] . $GLOBALS ['cfg_filesuffix'] . "/" . $row->id . $GLOBALS ['cfg_filesuffix2'];
								}
								$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $topicLink, $loopstrTopiclistNew );
								break;
							case "des" :
								$des = Html2Text ( $row->des );
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$deslen = empty ( $fieldAttr ) ? 200 : intval ( $fieldAttrarr [1] );
								$des = ! empty ( $deslen ) && strlen ( $des ) > $deslen ? trimmed_title ( $des, $deslen ) : $des;
								$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $des, $loopstrTopiclistNew );
								break;
							case "keyword" :
								$des = Html2Text ( $row->keyword );
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$deslen = empty ( $fieldAttr ) ? 200 : intval ( $fieldAttrarr [1] );
								$des = ! empty ( $deslen ) && strlen ( $des ) > $deslen ? trimmed_title ( $des, $deslen ) : $des;
								$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $des, $loopstrTopiclistNew );
								break;
							case "content" :
								$des = Html2Text ( $row->content );
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$deslen = empty ( $fieldAttr ) ? 200 : intval ( $fieldAttrarr [1] );
								$des = ! empty ( $deslen ) && strlen ( $des ) > $deslen ? trimmed_title ( $des, $deslen ) : $des;
								$loopstrTopiclistNew = str_replace ( $matchfieldvalue, $des, $loopstrTopiclistNew );
								break;
							case "addtime" :
								$timestyle = "";
								$videoTime = $row->addtime;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$timestyle = empty ( $fieldAttr ) ? "m-d" : $fieldAttrarr [1];
								switch (trim ( $timestyle )) {
									case "yyyy-mm-dd" :
										$loopstrTopiclistNew = str_replace ( $matchfieldvalue, MyDate ( "Y-m-d", $videoTime ), $loopstrTopiclistNew );
										break;
									case "yy-mm-dd" :
										$loopstrTopiclistNew = str_replace ( $matchfieldvalue, MyDate ( "y-m-d", $videoTime ), $loopstrTopiclistNew );
										break;
									case "yyyy-m-d" :
										$loopstrTopiclistNew = str_replace ( $matchfieldvalue, MyDate ( "Y-n-j", $videoTime ), $loopstrTopiclistNew );
										break;
									case "mm-dd" :
									default :
										$loopstrTopiclistNew = str_replace ( $matchfieldvalue, MyDate ( "m-d", $videoTime ), $loopstrTopiclistNew );
								}
								break;
						}
					}
					$i = $i + 1;
					$loopstrTotal .= $loopstrTopiclistNew;
				}
				$content = str_replace ( $ar [0] [$m], $loopstrTotal, $content );
			}
			preg_match_all ( "/\[topicindexlist:pagenumber(.*?)\]/is", $content, $matchesPagelist );
			foreach ( $matchesPagelist [1] as $k => $matchPagelist ) {
				if ($TotalPage == 0) {
					$content = str_replace ( $matchesPagelist [0] [$k], '', $content );
				} else {
					$attr = $this->parseAttr ( $matchPagelist );
					$len = $attr ['len'];
					$len = empty ( $len ) ? 10 : $len;
					$strPagelist = pageNumberLinkInfo ( $currentPage, $len, $TotalPage, "topicindex", $TotalResult );
					$content = str_replace ( $matchesPagelist [0] [$k], $strPagelist, $content );
				}
			}
			$tpages = $TotalPage == 0 ? 1 : $TotalPage;
			if (strpos ( $content, "{/topicindexlist:pagenumber}" ) > 0) {
				preg_match_all ( "|{topicindexlist:pagenumber(.*?)}(.*?){/topicindexlist:pagenumber}|is", $content, $matchesPagelist );
				foreach ( $matchesPagelist [1] as $k => $matchPagelist ) {
					$attr = $this->parseAttr ( $matchPagelist );
					$len = $attr ['len'];
					$len = empty ( $len ) ? 10 : $len;
					$strPagelist = $matchesPagelist [2] [$k];
					$strPagelist = makePagenumberLoop ( $currentPage, $len, $tpages, $strPagelist );
					$content = str_replace ( $matchesPagelist [0] [$k], $strPagelist, $content );
				}
			}
			$content = str_replace ( "{topicindexlist:page}", $currentPage, $content );
			$content = str_replace ( "{topicindexlist:pagecount}", $tpages, $content );
			$content = str_replace ( "{topicindexlist:recordcount}", $TotalResult, $content );
			$content = str_replace ( "{topicindexlist:firstlink}", getTopicIndexLink ( 1 ), $content );
			$content = str_replace ( "{topicindexlist:backlink}", getTopicIndexLink ( $currentPage - 1 ), $content );
			$content = str_replace ( "{topicindexlist:nextlink}", getTopicIndexLink ( $currentPage + 1 ), $content );
			$content = str_replace ( "{topicindexlist:lastlink}", getTopicIndexLink ( $tpages ), $content );
			return $content;
		}
	}
	/**
	 * 解析 {playpage:playlistmax} 增强播放列表标签
	 * 在原有播放列表标签基础上，支持通过 {playlistmax:list} 对每个播放来源下的每一集单独循环输出
	 */
	function parsePlayListMax($content, $dataId, $typeid, $sdate, $enname, $playorDownData) {
		$labelRule = buildregx ( "{playpage:playlistmax}(.*?){/playpage:playlistmax}", "is" );
		preg_match_all ( $labelRule, $content, $ar );
		$arlen = count ( $ar [1] );
		if ($arlen == 0) {
			return $content;
		}
		$PlayerIntroArray = getPlayerIntroArray ();
		$playerDic = getPlayerKindsArray ();
		$playDataArray = getPlayurlArray ( $playorDownData );
		$vnum1 = substr_count ( $playorDownData, '$$' );
		$vnum = ($vnum1 == 0) ? 0 : count ( $playDataArray );
		$listRule = buildregx ( "{playlistmax:list}(.*?){/playlistmax:list}", "is" );
		for($m = 0; $m < $arlen; $m ++) {
			$loopstrPlaylist = $ar [1] [$m];
			$loopstrTotal = array ();
			$k = 0;
			for($i = 0; $i <= $vnum; $i ++) {
				if (!isset ( $playDataArray [$i] )) {
					continue;
				}
				$singlePlayData = explode ( "$$", $playDataArray [$i] );
				$fromFlag = isset ( $singlePlayData [0] ) ? $singlePlayData [0] : '';
				$videoUrl = isset ( $singlePlayData [1] ) ? $singlePlayData [1] : '';
				$playerSingleInfoArray = isset ( $playerDic [$fromFlag] ) ? $playerDic [$fromFlag] : array ();
				if (!isset ( $playerSingleInfoArray ['open'] ) || $playerSingleInfoArray ['open'] != 1) {
					continue;
				}
				$k = $k + 1;
				$loopstrPlaylistNew = $loopstrPlaylist;
				// 分集单独循环输出
				if (preg_match ( $listRule, $loopstrPlaylistNew, $listMatch )) {
					$listTpl = $listMatch [1];
					$episodeArray = explode ( "#", $videoUrl );
					$listHtml = '';
					foreach ( $episodeArray as $idx => $episode ) {
						if ($episode === '') {
							continue;
						}
						$singleUrlArray = explode ( "$", $episode );
						$episodeName = isset ( $singleUrlArray [0] ) ? $singleUrlArray [0] : '';
						$episodeLink = getPlayLink2 ( $typeid, $dataId, $sdate, $enname, $i, $idx );
						$listHtmlNew = str_replace ( "[list:name]", $episodeName, $listTpl );
						$listHtmlNew = str_replace ( "[list:link]", $episodeLink, $listHtmlNew );
						$listHtml .= $listHtmlNew;
					}
					$loopstrPlaylistNew = str_replace ( $listMatch [0], $listHtml, $loopstrPlaylistNew );
				}
				// 播放来源级标签
				$loopstrPlaylistNew = str_replace ( "[playlist:i]", $k, $loopstrPlaylistNew );
				$loopstrPlaylistNew = str_replace ( "[playlist:s]", isset ( $playerSingleInfoArray ['sort'] ) ? $playerSingleInfoArray ['sort'] : '', $loopstrPlaylistNew );
				$loopstrPlaylistNew = str_replace ( "[playlist:from]", $fromFlag, $loopstrPlaylistNew );
				$loopstrPlaylistNew = str_replace ( "[playlist:num]", count ( explode ( "#", $videoUrl ) ), $loopstrPlaylistNew );
				$loopstrPlaylistNew = str_replace ( "[playlist:ename]", isset ( $playerSingleInfoArray ['postfix'] ) ? $playerSingleInfoArray ['postfix'] : '', $loopstrPlaylistNew );
				$loopstrPlaylistNew = str_replace ( "[playlist:intro]", isset ( $playerSingleInfoArray ['intro'] ) ? $playerSingleInfoArray ['intro'] : '', $loopstrPlaylistNew );
				$j = getArrayElementID ( $PlayerIntroArray, "flag", $fromFlag );
				if ($j === false || $j === null) {
					$j = '';
				}
				if (!isset ( $loopstrTotal [$j] )) {
					$loopstrTotal [$j] = '';
				}
				$loopstrTotal [$j] .= $loopstrPlaylistNew;
			}
			krsort ( $loopstrTotal );
			$loopstrTotal = join ( "\n", $loopstrTotal );
			$content = str_replace ( $ar [0] [$m], $loopstrTotal, $content );
		}
		return $content;
	}
	function parsePlayList($content, $dataId, $typeid, $sdate, $enname, $playorDownData, $str = 'play') {
		if (strpos ( $content, '{playpage:playlistmax}' ) !== false) {
			$content = $this->parsePlayListMax ( $content, $dataId, $typeid, $sdate, $enname, $playorDownData );
		}
		if (strpos ( $content, '{playpage:playlist' ) === false && strpos ( $content, '{playpage:downlist' ) === false) {
			return $content;
		} else {
			$PlayerIntroArray = getPlayerIntroArray ();
			$playerDic = getPlayerKindsArray ();
			$DownIntroArray = getDownIntroArray ();
			$labelRule = buildregx ( "{playpage:" . $str . "list(.*?)}(.*?){/playpage:" . $str . "list}", "is" );
			preg_match_all ( $labelRule, $content, $ar );
			$arlen = count ( $ar [1] );
			for($m = 0; $m < $arlen; $m ++) {
				$attrStr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $ar [1] [$m] ) );
				$loopstrPlaylist = $ar [2] [$m];
				$playDataArray = getPlayurlArray ( $playorDownData );
				// $vnum=count($playDataArray);
				// echo $playorDownData;
				// echo "<hr>";
				$vnum1 = substr_count ( $playorDownData, '$$' );
				if ($vnum1 == 0) {
					$vnum = 0;
				} else {
					$vnum = count ( $playDataArray );
				}
				$labelRuleField = buildregx ( "\[" . $str . "list:(.*?)\]", "is" );
				preg_match_all ( $labelRuleField, $loopstrPlaylist, $lar );
				$matchfieldarr = $lar [1];
				$matchfieldstrarr = $lar [0];
				$loopstrTotal = array ();
				$k = 0;
				if ($str == 'down') {
					for($i = 0; $i < $vnum; $i ++) {
						$singlePlayData = explode ( "$$", isset($playDataArray [$i]) ? $playDataArray [$i] : '' );
						$videoFrom = $i;
						$videoUrl = isset($singlePlayData [1]) ? $singlePlayData [1] : '';
						$loopstrPlaylistNew = $loopstrPlaylist;
						if ($videoUrl != "") {
							$k = $k + 1;
							foreach ( $matchfieldarr as $f => $matchfieldstr ) {
								$matchfieldvalue = $matchfieldstrarr [$f];
								$matchfieldstr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $matchfieldstr ) );
								if (strpos ( $matchfieldstr, " " ) > 0) {
									$fieldtemparr = explode ( " ", $matchfieldstr );
									$fieldName = $fieldtemparr [0];
									$fieldAttr = $fieldtemparr [1];
								} else {
									$fieldName = $matchfieldstr;
									$fieldAttr = "";
								}
								switch (trim ( $fieldName )) {
									case "from" :
										$loopstrPlaylistNew = str_replace ( $matchfieldvalue, $singlePlayData [0], $loopstrPlaylistNew );
										break;
									case "link" :
										$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
										$target = empty ( $fieldAttr ) ? "" : $fieldAttrarr [1];
										$urlStr = getDownUrlList ( $videoUrl, $target,$k );
										$loopstrPlaylistNew = str_replace ( $matchfieldvalue, $urlStr, $loopstrPlaylistNew );
										break;
									case "linkstr" :
										$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
										$target = empty ( $fieldAttr ) ? "" : $fieldAttrarr [1];
										$urlStr = getDownUrlList2 ( $videoUrl, $target, 'li', $k, true );
										$loopstrPlaylistNew = str_replace ( $matchfieldvalue, $urlStr, $loopstrPlaylistNew );
										break;
									case "i" :
										$loopstrPlaylistNew = str_replace ( $matchfieldvalue, $k, $loopstrPlaylistNew );
										break;
									case "num" :
										$numarr=explode('#',$videoUrl);
										$loopstrPlaylistNew = str_replace ( $matchfieldvalue, count($numarr), $loopstrPlaylistNew );
										break;
								}
							}
						} else {
							$loopstrPlaylistNew = "";
						}
						$j = getArrayElementID ( $DownIntroArray, "flag", $singlePlayData [0] );
						$loopstrTotal [$j] .= $loopstrPlaylistNew;
					}
				} else {
					for($i = 0; $i <= $vnum; $i ++) {
						$singlePlayData = explode ( "$$", isset($playDataArray [$i]) ? $playDataArray [$i] : '' );
						$videoFrom = $i;
						$videoUrl = isset($singlePlayData [1]) ? $singlePlayData [1] : '';
						$playerSingleInfoArray = isset($playerDic [$singlePlayData [0]]) ? $playerDic [$singlePlayData [0]] : array();
						$loopstrPlaylistNew = $loopstrPlaylist;
						if (isset($playerSingleInfoArray ['open']) && $playerSingleInfoArray ['open'] == 1) {
							$k = $k + 1;
							foreach ( $matchfieldarr as $f => $matchfieldstr ) {
								$matchfieldvalue = $matchfieldstrarr [$f];
								$matchfieldstr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $matchfieldstr ) );
								if (strpos ( $matchfieldstr, " " ) > 0) {
									$fieldtemparr = explode ( " ", $matchfieldstr );
									$fieldName = $fieldtemparr [0];
									$fieldAttr = $fieldtemparr [1];
								} else {
									$fieldName = $matchfieldstr;
									$fieldAttr = "";
								}
								switch (trim ( $fieldName )) {
									case "from" :
										$loopstrPlaylistNew = str_replace ( $matchfieldvalue, $singlePlayData [0], $loopstrPlaylistNew );
										break;
									case "intro" :
										$loopstrPlaylistNew = str_replace ( $matchfieldvalue, $playerSingleInfoArray ['intro'], $loopstrPlaylistNew );
										break;
									case "ename" :
										$loopstrPlaylistNew = str_replace ( $matchfieldvalue, $playerSingleInfoArray ['postfix'], $loopstrPlaylistNew );
										break;
									case "link" :
										$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
										$target = empty ( $fieldAttr ) ? "" : $fieldAttrarr [1];
										$urlStr = getPlayUrlList ( $videoFrom, $videoUrl, $typeid, $dataId, $target, $sdate, $enname );
										$loopstrPlaylistNew = str_replace ( $matchfieldvalue, $urlStr, $loopstrPlaylistNew );
										break;
									case "url" :
										$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
										$target = empty ( $fieldAttr ) ? "" : $fieldAttrarr [1];
										$urlStr = getPlayUrlList2 ( $videoFrom, $videoUrl, $typeid, $dataId, $target, $sdate, $enname );
										$loopstrPlaylistNew = str_replace ( $matchfieldvalue, $urlStr, $loopstrPlaylistNew );
										break;
									case "nolinkurl" :
										$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
										$target = empty ( $fieldAttr ) ? "" : $fieldAttrarr [1];
										$urlStr = getPlayUrlList3 ( $videoFrom, $videoUrl, $typeid, $dataId, $target, $sdate, $enname );
										$loopstrPlaylistNew = str_replace ( $matchfieldvalue, $urlStr, $loopstrPlaylistNew );
										break;
									case "i" :
										$loopstrPlaylistNew = str_replace ( $matchfieldvalue, $k, $loopstrPlaylistNew );
										break;
									case "s" :
										$loopstrPlaylistNew = str_replace ( $matchfieldvalue, $playerSingleInfoArray ['sort'], $loopstrPlaylistNew );
										break;
									case "num" :
										$numarr=explode('#',$videoUrl);
										$loopstrPlaylistNew = str_replace ( $matchfieldvalue, count($numarr), $loopstrPlaylistNew );
										break;
								}
							}
						} else {
							$loopstrPlaylistNew = "";
						}
						$j = getArrayElementID ( $PlayerIntroArray, "flag", $singlePlayData [0] );
						if ($j === false || $j === null) { $j = ''; }
						if (!isset($loopstrTotal [$j])) { $loopstrTotal [$j] = ''; }
						$loopstrTotal [$j] .= $loopstrPlaylistNew;
					}
				}
				krsort ( $loopstrTotal );
				$loopstrTotal = join ( "\n", $loopstrTotal );
				$content = str_replace ( $ar [0] [$m], $loopstrTotal, $content );
				$content = str_replace ( "{playpage:" . $str . "listlen}", $vnum, $content );
			}
			return $content;
		}
	}
	function paresPreNextVideo($content, $dataId, $typeFlag, $vtype) {
		$preNextLabel = "{playpage:prenext}";
		if (strpos ( $content, $preNextLabel ) === false) {
			return $content;
		} else {
			$rown = $this->dsql->GetOne ( "select v_id as nextid ,v_name as nextname,v_addtime,v_enname from sea_data where tid='$vtype' and v_id<" . $dataId . " order by v_id desc" );
			if (is_array ( $rown )) {
				$nextid = $rown ["nextid"];
				$nextname = $rown ["nextname"];
			} else {
				$nextid = 0;
			}
			$rowl = $this->dsql->GetOne ( "select v_id as lastid ,v_name as lastname,v_addtime,v_enname from sea_data where tid='$vtype' and v_id>" . $dataId . " order by v_id asc" );
			if (is_array ( $rowl )) {
				$lastid = $rowl ["lastid"];
				$lastname = $rowl ["lastname"];
			} else {
				$lastid = 0;
			}
			if ($typeFlag == "parse_play_") {
				if ($lastid == 0)
					$mystr = "<span>上一篇:没有了</span> ";
				else
					$mystr = "<span>上一篇:<a href=" . getPlayLink2 ( $vtype, $lastid, date ( 'Y-n', $rowl ['v_addtime'] ), $rowl ['v_enname'] ) . ">" . $lastname . "</a></span> ";
				if ($nextid == 0)
					$mystr .= "<span>下一篇:没有了</span>";
				else
					$mystr .= "<span>下一篇:<a href=" . getPlayLink2 ( $vtype, $nextid, date ( 'Y-n', $rown ['v_addtime'] ), $rown ['v_enname'] ) . ">" . $nextname . "</a></span>";
			} else {
				if ($lastid == 0)
					$mystr = "<span>上一篇:没有了</span> ";
				else
					$mystr = "<span>上一篇:<a href=" . getContentLink ( $vtype, $lastid, "link", date ( 'Y-n', $rowl ['v_addtime'] ), $rowl ['v_enname'] ) . ">" . $lastname . "</a></span> ";
				if ($nextid == 0)
					$mystr .= "<span>下一篇:没有了</span>";
				else
					$mystr .= "<span>下一篇:<a href=" . getContentLink ( $vtype, $nextid, "link", date ( 'Y-n', $rown ['v_addtime'] ), $rown ['v_enname'] ) . ">" . $nextname . "</a></span>";
			}
			$content = str_replace ( $preNextLabel, $mystr, $content );
			return $content;
		}
	}
	
	function paresPreVideo($content, $dataId, $typeFlag, $vtype) {
		$preNextLabel = "{playpage:pre}";
		if (strpos ( $content, $preNextLabel ) === false) {
			return $content;
		} else {
			$rown = $this->dsql->GetOne ( "select v_id as nextid ,v_name as nextname,v_addtime,v_enname from sea_data where tid='$vtype' and v_id<" . $dataId . " order by v_id desc" );
			if (is_array ( $rown )) {
				$nextid = $rown ["nextid"];
				$nextname = $rown ["nextname"];
			} else {
				$nextid = 0;
			}
			$rowl = $this->dsql->GetOne ( "select v_id as lastid ,v_name as lastname,v_addtime,v_enname from sea_data where tid='$vtype' and v_id>" . $dataId . " order by v_id asc" );
			if (is_array ( $rowl )) {
				$lastid = $rowl ["lastid"];
				$lastname = $rowl ["lastname"];
			} else {
				$lastid = 0;
			}
			if ($typeFlag == "parse_play_") {
				if ($lastid == 0)
					$mystr = "<span>上一篇:没有了</span> ";
				else
					$mystr = "<span>上一篇:<a href=" . getPlayLink2 ( $vtype, $lastid, date ( 'Y-n', $rowl ['v_addtime'] ), $rowl ['v_enname'] ) . ">" . $lastname . "</a></span> ";
			} else {
				if ($lastid == 0)
					$mystr = "<span>上一篇:没有了</span> ";
				else
					$mystr = "<span>上一篇:<a href=" . getContentLink ( $vtype, $lastid, "link", date ( 'Y-n', $rowl ['v_addtime'] ), $rowl ['v_enname'] ) . ">" . $lastname . "</a></span> ";
			}
			$content = str_replace ( $preNextLabel, $mystr, $content );
			return $content;
		}
	}
	
	function paresNextVideo($content, $dataId, $typeFlag, $vtype) {
		$preNextLabel = "{playpage:next}";
		if (strpos ( $content, $preNextLabel ) === false) {
			return $content;
		} else {
			$rown = $this->dsql->GetOne ( "select v_id as nextid ,v_name as nextname,v_addtime,v_enname from sea_data where tid='$vtype' and v_id<" . $dataId . " order by v_id desc" );
			if (is_array ( $rown )) {
				$nextid = $rown ["nextid"];
				$nextname = $rown ["nextname"];
			} else {
				$nextid = 0;
			}
			$rowl = $this->dsql->GetOne ( "select v_id as lastid ,v_name as lastname,v_addtime,v_enname from sea_data where tid='$vtype' and v_id>" . $dataId . " order by v_id asc" );
			if (is_array ( $rowl )) {
				$lastid = $rowl ["lastid"];
				$lastname = $rowl ["lastname"];
			} else {
				$lastid = 0;
			}
			if ($typeFlag == "parse_play_") {
				if ($nextid == 0)
					$mystr .= "<span>下一篇:没有了</span>";
				else
					$mystr .= "<span>下一篇:<a href=" . getPlayLink2 ( $vtype, $nextid, date ( 'Y-n', $rown ['v_addtime'] ), $rown ['v_enname'] ) . ">" . $nextname . "</a></span>";
			} else {
				if ($nextid == 0)
					$mystr .= "<span>下一篇:没有了</span>";
				else
					$mystr .= "<span>下一篇:<a href=" . getContentLink ( $vtype, $nextid, "link", date ( 'Y-n', $rown ['v_addtime'] ), $rown ['v_enname'] ) . ">" . $nextname . "</a></span>";
			}
			$content = str_replace ( $preNextLabel, $mystr, $content );
			return $content;
		}
	}
	
	function parseLinkList($content) {
		global $cfg_issqlcache;
		if (strpos ( $content, '{seacms:linklist' ) === false) {
			return $content;
		} else {
			$attrDictionary = array ();
			$labelRule = buildregx ( "{seacms:linklist(.*?)}(.*?){/seacms:linklist}", "is" );
			preg_match_all ( $labelRule, $content, $ar );
			$arlen = count ( $ar [1] );
			for($m = 0; $m < $arlen; $m ++) {
				$attrStr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $ar [1] [$m] ) );
				$loopstrLinklist = $ar [2] [$m];
				$attrDictionary = $this->parseAttr ( $attrStr );
				$vtype = empty ( $attrDictionary ["type"] ) ? "font" : $attrDictionary ["type"];
				switch ($vtype) {
					case "font" :
						$whereStr = " logo='' ";
						break;
					case "pic" :
						$whereStr = " logo!='' ";
						break;
					default :
						$whereStr = " logo='' ";
				}
				$sql = "select url,webname,msg,logo from sea_flink where " . $whereStr . " AND ischeck=1 order by sortrank";
				$labelRuleField = buildregx ( "\[linklist:(.*?)\]", "is" );
				preg_match_all ( $labelRuleField, $loopstrLinklist, $flar );
				$matchfieldarr = $flar [1];
				$matchfieldstrarr = $flar [0];
				$loopstrTotal = "";
				$i = 1;
				if ($cfg_issqlcache) {
					$mycachefile = md5 ( 'flinklist' . $whereStr );
					setCache ( $mycachefile, $sql );
					$rows = getCache ( $mycachefile );
				} else {
					$rows = array ();
					$this->dsql->SetQuery ( $sql );
					$this->dsql->Execute ( 'flinklist' );
					while ( $rowr = $this->dsql->GetObject ( 'flinklist' ) ) {
						$rows [] = $rowr;
					}
					unset ( $rowr );
				}
				foreach ( $rows as $row ) {
					$loopstrLinklistNew = $loopstrLinklist;
					foreach ( $matchfieldarr as $f => $matchfieldstr ) {
						$matchfieldvalue = $matchfieldstrarr [$f];
						$matchfieldstr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $matchfieldstr ) );
						if (strpos ( $matchfieldstr, chr ( 32 ) ) > 0) {
							$fieldtemparr = explode ( chr ( 32 ), $matchfieldstr );
							$fieldName = $fieldtemparr [0];
							$fieldAttr = $fieldtemparr [1];
						} else {
							$fieldName = $matchfieldstr;
							$fieldAttr = "";
						}
						switch (trim ( $fieldName )) {
							case "name" :
								$loopstrLinklistNew = str_replace ( $matchfieldvalue, $row->webname, $loopstrLinklistNew );
								break;
							case "link" :
								$loopstrLinklistNew = str_replace ( $matchfieldvalue, $row->url, $loopstrLinklistNew );
								break;
							case "pic" :
								$loopstrLinklistNew = str_replace ( $matchfieldvalue, $row->logo, $loopstrLinklistNew );
								break;
							case "des" :
								$v_des = Html2Text ( $row->msg );
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$deslen = empty ( $fieldAttr ) ? 100 : intval ( $fieldAttrarr [1] );
								$v_des = ! empty ( $deslen ) && strlen ( $v_des ) > $deslen ? trimmed_title ( $v_des, $deslen ) : $v_des;
								$loopstrLinklistNew = str_replace ( $matchfieldvalue, $v_des, $loopstrLinklistNew );
								break;
							case "i" :
								$loopstrLinklistNew = str_replace ( $matchfieldvalue, $i, $loopstrLinklistNew );
								break;
						}
					}
					$i = $i + 1;
					$loopstrTotal = $loopstrTotal . $loopstrLinklistNew;
				}
				$content = str_replace ( $ar [0] [$m], $loopstrTotal, $content );
			}
			return $content;
		}
	}
	/**
	 * 规范化 {if:} 条件表达式：剥离模板标签符号（引号内不处理）。
	 * 条件不再拼接为 PHP 代码执行，而是交给 SeaTemplateExpr 安全求值。
	 */
	function parseStrIf($strIf) {
		$strIf = ( string ) $strIf;
		$out = '';
		$len = strlen ( $strIf );
		$quote = '';
		for($i = 0; $i < $len; $i ++) {
			$c = $strIf [$i];
			if ($quote !== '') {
				$out .= $c;
				if ($c === '\\' && $i + 1 < $len) {
					$out .= $strIf [++ $i];
					continue;
				}
				if ($c === $quote) {
					$quote = '';
				}
				continue;
			}
			if ($c === "'" || $c === '"') {
				$quote = $c;
				$out .= $c;
				continue;
			}
			if ($c === '{' || $c === '}' || $c === ':' || $c === '[' || $c === ']') {
				continue;
			}
			$out .= $c;
		}
		return trim ( $out );
	}
	/**
	 * 模板条件安全求值：不使用 eval()，仅支持白名单表达式与函数。
	 * 解析失败或表达式非法时记录日志并降级为条件不成立。
	 */
	function safeEval($expr) {
		try {
			return (bool) SeaTemplateExpr::evaluate ( $expr );
		} catch (Throwable $e) {
			error_log("[SeaCMS parseIf] 条件求值失败: " . $e->getMessage() . " | expr=" . $expr);
			return false;
		}
	}
	function parseIf($content) {
		if (strpos ( $content, '{if:' ) === false) {
			return $content;
		} else {
			$labelRule = buildregx ( "{if:(.*?)}(.*?){end if}", "is" );
			$labelRule2 = "{elseif";
			$labelRule3 = "{else}";
			preg_match_all ( $labelRule, $content, $iar );
			$iarok = array();
			foreach ( $iar as $v ) {
				$iarok [] = str_ireplace ( array (
						'$_GET',
						'$_POST',
						'$_COOKIE',
						'$_REQUEST',
						'$_SESSION',
						'$_SERVER'
				), 'seacms', $v );
			}
			$iar = $iarok;
			$arlen = count ( $iar [0] );
			for($m = 0; $m < $arlen; $m ++) {
				$strIf = $iar [1] [$m];
				$strIf = $this->parseStrIf ( $strIf );
				$strThen = $iar [2] [$m];
				$strThen = $this->parseSubIf ( $strThen );
				if (strpos ( $strThen, $labelRule2 ) === false) {
					if (strpos ( $strThen, $labelRule3 ) >= 0) {
						$elsearray = explode ( $labelRule3, $strThen );
						$strThen1 = $elsearray [0];
						$strElse1 = isset ( $elsearray [1] ) ? $elsearray [1] : '';
						if ($this->safeEval ( $strIf )) {
							$content = str_replace ( $iar [0] [$m], $strThen1, $content );
						} else {
							$content = str_replace ( $iar [0] [$m], $strElse1, $content );
						}
					} else {
						if ($this->safeEval ( $strIf )) {
							$content = str_replace ( $iar [0] [$m], $strThen, $content );
						} else {
							$content = str_replace ( $iar [0] [$m], "", $content );
						}
					}
				} else {
					$elseIfArray = explode ( $labelRule2, $strThen );
					$elseIfArrayLen = count ( $elseIfArray );
					$elseIfSubArray = explode ( $labelRule3, $elseIfArray [$elseIfArrayLen - 1] );
					$resultStr = isset ( $elseIfSubArray [1] ) ? $elseIfSubArray [1] : '';
					$matched = false;
					$then0 = $elseIfArray [0];
					if ($this->safeEval ( $strIf )) {
						$resultStr = $then0;
						$matched = true;
					}
					for($elseIfLen = 1; $elseIfLen < $elseIfArrayLen; $elseIfLen ++) {
						$strElseIf = getSubStrByFromAndEnd ( $elseIfArray [$elseIfLen], ":", "}", "" );
						$strElseIfThen = getSubStrByFromAndEnd ( $elseIfArray [$elseIfLen], "}", "", "start" );
						$_posElse = strpos ( $strElseIfThen, "{else" );
						if ($_posElse !== false) {
							$strElseIfThen = substr ( $strElseIfThen, 0, $_posElse );
						}
						$strElseIf = $this->parseStrIf ( $strElseIf );
						if (! $matched && $this->safeEval ( $strElseIf )) {
							$resultStr = $strElseIfThen;
							$matched = true;
						}
					}
					$strElseIf0 = getSubStrByFromAndEnd ( $elseIfSubArray [0], ":", "}", "" );
					$strElseIfThen0 = getSubStrByFromAndEnd ( $elseIfSubArray [0], "}", "", "start" );
					$strElseIf0 = $this->parseStrIf ( $strElseIf0 );
					if (! $matched && $this->safeEval ( $strElseIf0 )) {
						$resultStr = $strElseIfThen0;
						$matched = true;
					}
					$content = str_replace ( $iar [0] [$m], $resultStr, $content );
				}
			}
			return $content;
		}
	}
	function parseSubIf($content) {
		if (strpos ( $content, '{subif:' ) === false) {
			return $content;
		} else {
			$labelRule = buildregx ( "{subif:(.*?)}(.*?){end subif}", "is" );
			$labelRule2 = "{elseif";
			$labelRule3 = "{else}";
			preg_match_all ( $labelRule, $content, $iar );
			$iarok = array();
			foreach ( $iar as $v ) {
				$iarok [] = str_ireplace ( array (
						'$_GET',
						'$_POST',
						'$_COOKIE',
						'$_REQUEST',
						'$_SESSION',
						'$_SERVER'
				), 'seacms', $v );
			}
			$iar = $iarok;
			$arlen = count ( $iar [0] );
			for($m = 0; $m < $arlen; $m ++) {
				$strIf = $iar [1] [$m];
				$strIf = $this->parseStrIf ( $strIf );
				$strThen = $iar [2] [$m];
				$strThen = $this->parseIf ( $strThen );
				if (strpos ( $strThen, $labelRule2 ) === false) {
					if (strpos ( $strThen, $labelRule3 ) >= 0) {
						$elsearray = explode ( $labelRule3, $strThen );
						$strThen1 = $elsearray [0];
						$strElse1 = isset ( $elsearray [1] ) ? $elsearray [1] : '';
						if ($this->safeEval ( $strIf )) {
							$content = str_replace ( $iar [0] [$m], $strThen1, $content );
						} else {
							$content = str_replace ( $iar [0] [$m], $strElse1, $content );
						}
					} else {
						if ($this->safeEval ( $strIf )) {
							$content = str_replace ( $iar [0] [$m], $strThen, $content );
						} else {
							$content = str_replace ( $iar [0] [$m], "", $content );
						}
					}
				} else {
					$elseIfArray = explode ( $labelRule2, $strThen );
					$elseIfArrayLen = count ( $elseIfArray );
					$elseIfSubArray = explode ( $labelRule3, $elseIfArray [$elseIfArrayLen - 1] );
					$resultStr = isset ( $elseIfSubArray [1] ) ? $elseIfSubArray [1] : '';
					$matched = false;
					$then0 = $elseIfArray [0];
					if ($this->safeEval ( $strIf )) {
						$resultStr = $then0;
						$matched = true;
					}
					for($elseIfLen = 1; $elseIfLen < $elseIfArrayLen; $elseIfLen ++) {
						$strElseIf = getSubStrByFromAndEnd ( $elseIfArray [$elseIfLen], ":", "}", "" );
						$strElseIfThen = getSubStrByFromAndEnd ( $elseIfArray [$elseIfLen], "}", "", "start" );
						$_posElse = strpos ( $strElseIfThen, "{else" );
						if ($_posElse !== false) {
							$strElseIfThen = substr ( $strElseIfThen, 0, $_posElse );
						}
						$strElseIf = $this->parseStrIf ( $strElseIf );
						if (! $matched && $this->safeEval ( $strElseIf )) {
							$resultStr = $strElseIfThen;
							$matched = true;
						}
					}
					$strElseIf0 = getSubStrByFromAndEnd ( $elseIfSubArray [0], ":", "}", "" );
					$strElseIfThen0 = getSubStrByFromAndEnd ( $elseIfSubArray [0], "}", "", "start" );
					$strElseIf0 = $this->parseStrIf ( $strElseIf0 );
					if (! $matched && $this->safeEval ( $strElseIf0 )) {
						$resultStr = $strElseIfThen0;
						$matched = true;
					}
					$content = str_replace ( $iar [0] [$m], $resultStr, $content );
				}
			}
			return $content;
		}
	}
	function parsePlayPageSpecial($content) {
		if (strpos ( $content, "{playpage:mark" ) > 0) {
			$y = getSubStrByFromAndEnd_en ( $content, "{playpage:mark", "}", "" );
			$q = $this->parseAttr ( $y );
			$l = $q ['len'];
			$c = $q ['style'];
			$l = empty ( $l ) ? 5 : $l;
			$c = empty ( $c ) ? 0 : 1;
			$content = str_replace ( "{playpage:mark" . $y . "}", "<script type=\"text/javascript\">markVideo({playpage:id},0,0,0," . $l . "," . $c . ");markVideo2({playpage:id}," . $c . "," . $l . ");</script>", $content );
		}
		$content = str_replace ( "{playpage:reporterr}", "<a  href=\"javascript:viod()\" onclick=\"reportErr({playpage:id})\">报错</a>", $content );
		$content = str_replace ( "{playpage:digg}", "<span id=\"digg_num\">{playpage:diggnum}</span><a  href=\"javascript:viod()\" onclick=\"diggVideo({playpage:id},'digg_num')\">顶一下</a>", $content );
		$content = str_replace ( "{playpage:tread}", "<span id=\"tread_num\">{playpage:treadnum}</span><a  href=\"javascript:viod()\" onclick=\"treadVideo({playpage:id},'tread_num')\">踩一下</a>", $content );
		$content = str_replace ( "{playpage:commentenabled}", ((string)($GLOBALS ['cfg_gbookstart'] ?? '1') !== '0') ? '1' : '0', $content );
		$content = str_replace ( "{playpage:comment}", "<div  id=\"comment_list\">评论加载中...</div><script>viewComment(\"/" . $GLOBALS ['cfg_cmspath'] . "comment.php?id={playpage:id}&type=0\",\"\")</script>", $content );
		$content = str_replace ( "{playpage:hit}", "<span id=\"hit\">加载中...</span><script>getVideoHit('{playpage:id}')</script>", $content );
		return $content;
	}
	function parseSlide($content) {
		if (strpos ( $content, '{seacms:slide' ) === false) {
			return $content;
		} else {
			$slideStr2 = getSubStrByFromAndEnd_en ( $content, "{seacms:slide", "}", "" );
			$slidewarr = $this->parseAttr ( $slideStr2 );
			$slidew = $slidewarr ['width'];
			if (empty ( $slidew ))
				$slidew = '400';
			$slideharr = $this->parseAttr ( $slideStr2 );
			$slideh = $slideharr ['height'];
			if (empty ( $slideh ))
				$slideh = '280';
			$content = str_replace ( "{seacms:slide" . $slideStr2 . "}", "<script>loadSlide('" . $slidew . "','" . $slideh . "',sitePath)</script>", $content );
			return $content;
		}
	}
	function parseCommentList($content, $currentVid = 0) {
		if (strpos ( $content, '{seacms:commentlist' ) === false) {
			return $content;
		}
		global $cfg_issqlcache, $cfg_runmode, $id, $vid;
		$labelRule = buildregx ( "{seacms:commentlist(.*?)}(.*?){/seacms:commentlist}", "is" );
		preg_match_all ( $labelRule, $content, $ar );
		$arlen = count ( $ar [1] );
		$labelRuleField = buildregx ( "\[commentlist:(.*?)\]", "is" );
		$videoTagMap = array (
			'vname' => 'v_name', 'venname' => 'v_enname', 'vcolor' => 'v_color', 'vcolorname' => 'v_color',
			'vstate' => 'v_state', 'vpublishyear' => 'v_publishyear', 'varea' => 'v_publisharea',
			'vlang' => 'v_lang', 'vletter' => 'v_letter', 'vnote' => 'v_note', 'vactor' => 'v_actor',
			'vnolinkactor' => 'v_actor', 'vdirector' => 'v_director', 'vnickname' => 'v_nickname',
			'vtags' => 'v_tags', 'vnolinktags' => 'v_tags', 'vjq' => 'v_jq', 'vnolinkjq' => 'v_jq',
			'vextratype' => 'v_extratype', 'vpic' => 'v_pic', 'vspic' => 'v_spic', 'vgpic' => 'v_gpic',
			'vhit' => 'v_hit', 'vdayhit' => 'v_dayhit', 'vweekhit' => 'v_weekhit', 'vmonthhit' => 'v_monthhit',
			'vmoney' => 'v_money', 'vvip' => 'v_vip', 'vrank' => 'v_rank', 'vdigg' => 'v_digg',
			'vtread' => 'v_tread', 'vcommend' => 'v_commend', 'vwrong' => 'v_wrong', 'vismake' => 'v_ismake',
			'visunion' => 'v_isunion', 'vtopic' => 'v_topic', 'vaddtime' => 'v_addtime', 'vscore' => 'v_score',
			'vscorenum' => 'v_scorenum', 'vdouban' => 'v_douban', 'vmtime' => 'v_mtime', 'vimdb' => 'v_imdb',
			'vtvs' => 'v_tvs', 'vcompany' => 'v_company', 'vreweek' => 'v_reweek', 'vodlen' => 'v_len',
			'vodtotal' => 'v_total', 'vver' => 'v_ver', 'vpsd' => 'v_psd', 'vlongtxt' => 'v_longtxt',
			'vpush' => 'v_push', 'vtry' => 'v_try', 'vai' => 'v_ai', 'vtypeid' => 'tid'
		);
		$videoDerived = array ( 'vlink', 'vplaylink', 'vtypename', 'vtypelink', 'vdes', 'vfrom', 'vplnum', 'vscnum' );
		$newsTagMap = array (
			'ntitle' => 'n_title', 'nentitle' => 'n_entitle', 'ncolor' => 'n_color', 'ncolorname' => 'n_color',
			'npic' => 'n_pic', 'nspic' => 'n_spic', 'ngpic' => 'n_gpic', 'nhit' => 'n_hit', 'nmoney' => 'n_money',
			'nrank' => 'n_rank', 'ndigg' => 'n_digg', 'ntread' => 'n_tread', 'ncommend' => 'n_commend',
			'nauthor' => 'n_author', 'naddtime' => 'n_addtime', 'nnote' => 'n_note', 'nletter' => 'n_letter',
			'nisunion' => 'n_isunion', 'noutline' => 'n_outline', 'nkeyword' => 'n_keyword', 'nfrom' => 'n_from',
			'nscore' => 'n_score', 'nscorenum' => 'n_scorenum', 'ncontent' => 'n_content', 'ntypeid' => 'tid'
		);
		$newsDerived = array ( 'nlink', 'ntypename', 'ntypelink', 'ndes' );
		for($m = 0; $m < $arlen; $m ++) {
			$attrStr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $ar [1] [$m] ) );
			$loopstrComment = $ar [2] [$m];
			$attrDictionary = $this->parseAttr ( $attrStr );
			$vnum = empty ( $attrDictionary ["num"] ) ? 10 : intval ( $attrDictionary ["num"] );
			if ($vnum < 1)
				$vnum = 10;
			if ($vnum > 100)
				$vnum = 100;
			$vstart = empty ( $attrDictionary ["start"] ) ? 0 : intval ( $attrDictionary ["start"] ) - 1;
			if ($vstart < 0)
				$vstart = 0;
			$vorder = empty ( $attrDictionary ["order"] ) ? "time" : trim ( $attrDictionary ["order"] );
			$vtype = empty ( $attrDictionary ["type"] ) ? "video" : trim ( $attrDictionary ["type"] );
			$vvid = isset ( $attrDictionary ["vid"] ) ? trim ( $attrDictionary ["vid"] ) : "";
			$vuid = isset ( $attrDictionary ["uid"] ) ? intval ( $attrDictionary ["uid"] ) : 0;
			$vusername = isset ( $attrDictionary ["username"] ) ? trim ( $attrDictionary ["username"] ) : "";
			$vreply = isset ( $attrDictionary ["reply"] ) ? trim ( $attrDictionary ["reply"] ) : "all";
			$vtime = isset ( $attrDictionary ["time"] ) ? trim ( $attrDictionary ["time"] ) : "";
			$vpage = isset ( $attrDictionary ["page"] ) ? intval ( $attrDictionary ["page"] ) : 0;
			$vpagesize = isset ( $attrDictionary ["pagesize"] ) ? intval ( $attrDictionary ["pagesize"] ) : 12;
			unset ( $attrDictionary );
			$forceEmpty = false;
			if (strtolower ( $vvid ) == "current") {
				if (intval ( $currentVid ) > 0) {
					$vvid = intval ( $currentVid );
				} elseif (isset ( $id ) && intval ( $id ) > 0) {
					$vvid = intval ( $id );
				} elseif (isset ( $vid ) && intval ( $vid ) > 0) {
					$vvid = intval ( $vid );
				} elseif (isset ( $GLOBALS ['zid'] ) && intval ( $GLOBALS ['zid'] ) > 0) {
					$vvid = intval ( $GLOBALS ['zid'] );
				} else {
					$vvid = "";
					$forceEmpty = true;
				}
			}
			if ($vpage > 0) {
				if ($vpage < 1)
					$vpage = 1;
				if ($vpagesize < 1)
					$vpagesize = 12;
				if ($vpagesize > 100)
					$vpagesize = 100;
				$vnum = $vpagesize;
				$vstart = ($vpage - 1) * $vpagesize;
			}
			$orderStr = " order by c.dtime desc";
			switch ($vorder) {
				case "id" :
					$orderStr = " order by c.id desc";
					break;
				case "idasc" :
					$orderStr = " order by c.id asc";
					break;
				case "timeasc" :
					$orderStr = " order by c.dtime asc";
					break;
				case "agree" :
				case "hot" :
					$orderStr = " order by c.agree desc";
					break;
				case "agreeasc" :
					$orderStr = " order by c.agree asc";
					break;
				case "anti" :
					$orderStr = " order by c.anti desc";
					break;
				case "antiasc" :
					$orderStr = " order by c.anti asc";
					break;
				case "random" :
					$orderStr = " order by rand()";
					break;
				case "time" :
				default :
					$orderStr = " order by c.dtime desc";
			}
			$typeVal = 0;
			if ($vtype == "news" || $vtype === "1")
				$typeVal = 1;
			$whereType = " and c.m_type=" . $typeVal;
			$whereStr = " where c.ischeck=1 and c.report_hidden=0" . $whereType;
			if ($vvid !== "") {
				$vidArray = array ();
				foreach ( explode ( ",", $vvid ) as $vidItem ) {
					$vidItem = intval ( $vidItem );
					if ($vidItem > 0)
						$vidArray [] = $vidItem;
				}
				if (count ( $vidArray ) > 0) {
					$whereStr .= " and c.v_id in (" . implode ( ",", $vidArray ) . ")";
				} else {
					$forceEmpty = true;
				}
			}
			if ($vuid > 0)
				$whereStr .= " and c.uid=" . $vuid;
			if ($vusername !== "")
				$whereStr .= " and c.username='" . addslashes ( $vusername ) . "'";
			if ($vreply === "0") {
				$whereStr .= " and c.reply=0";
			} elseif ($vreply === "1") {
				$whereStr .= " and c.reply>0";
			}
			switch (trim ( $vtime )) {
				case "day" :
					$ntime = gmmktime ( 0, 0, 0, gmdate ( 'm' ), gmdate ( 'd' ), gmdate ( 'Y' ) );
					$whereStr .= " and c.dtime>" . ($ntime - 86400);
					break;
				case "week" :
					$ntime = gmmktime ( 0, 0, 0, gmdate ( 'm' ), gmdate ( 'd' ), gmdate ( 'Y' ) );
					$whereStr .= " and c.dtime>" . ($ntime - 7 * 86400);
					break;
				case "month" :
					$ntime = gmmktime ( 0, 0, 0, gmdate ( 'm' ), gmdate ( 'd' ), gmdate ( 'Y' ) );
					$whereStr .= " and c.dtime>" . ($ntime - 30 * 86400);
					break;
			}
			preg_match_all ( $labelRuleField, $loopstrComment, $lar );
			$matchfieldarr = $lar [1];
			$matchfieldstrarr = $lar [0];
			$usedTags = array ();
			foreach ( $matchfieldarr as $fieldScanStr ) {
				$fieldScanStr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $fieldScanStr ) );
				$fieldScanArr = explode ( " ", $fieldScanStr );
				$usedTags [] = strtolower ( $fieldScanArr [0] );
			}
			$usedTags = array_unique ( $usedTags );
			$needMember = count ( array_intersect ( $usedTags, array ( 'avatar', 'nickname', 'ulevel' ) ) ) > 0;
			$needVideo = count ( array_intersect ( $usedTags, array_merge ( array_keys ( $videoTagMap ), $videoDerived ) ) ) > 0;
			if ($typeVal !== 0)
				$needVideo = false;
			$needNews = count ( array_intersect ( $usedTags, array_merge ( array_keys ( $newsTagMap ), $newsDerived ) ) ) > 0;
			if ($typeVal !== 1)
				$needNews = false;
			$needContent = $needVideo && in_array ( 'vdes', $usedTags );
			$needPlaydata = $needVideo && in_array ( 'vfrom', $usedTags );
			$selectArr = array ( 'c.id', 'c.uid', 'c.v_id', 'c.username', 'c.msg', 'c.dtime', 'c.reply', 'c.agree', 'c.anti', 'c.pic', 'c.vote', 'c.m_type', 'c.ip' );
			$joinStr = "";
			if ($needMember) {
				$selectArr [] = 'mb.pic as m_pic';
				$selectArr [] = 'mb.gid as m_gid';
				$joinStr .= " left join `sea_member` mb on mb.id=c.uid ";
			}
			if ($needVideo) {
				$videoCols = array ( 'm.tid' );
				foreach ( $usedTags as $usedTag ) {
					if (isset ( $videoTagMap [$usedTag] ))
						$videoCols [] = 'm.' . $videoTagMap [$usedTag];
				}
				if (in_array ( 'vlink', $usedTags ) || in_array ( 'vplaylink', $usedTags )) {
					$videoCols [] = 'm.v_addtime';
					$videoCols [] = 'm.v_enname';
				}
				if (in_array ( 'vscore', $usedTags ) || in_array ( 'vscorenum', $usedTags )) {
					$videoCols [] = 'm.v_score';
					$videoCols [] = 'm.v_scorenum';
				}
				$videoCols = array_unique ( $videoCols );
				$selectArr = array_merge ( $selectArr, $videoCols );
				$joinStr .= " left join `sea_data` m on m.v_id=c.v_id and c.m_type=0 ";
			}
			if ($needNews) {
				$newsCols = array ( 'n.tid' );
				foreach ( $usedTags as $usedTag ) {
					if (isset ( $newsTagMap [$usedTag] ))
						$newsCols [] = 'n.' . $newsTagMap [$usedTag];
				}
				if (in_array ( 'nscore', $usedTags ) || in_array ( 'nscorenum', $usedTags )) {
					$newsCols [] = 'n.n_score';
					$newsCols [] = 'n.n_scorenum';
				}
				$newsCols = array_unique ( $newsCols );
				$selectArr = array_merge ( $selectArr, $newsCols );
				$joinStr .= " left join `sea_news` n on n.n_id=c.v_id and c.m_type=1 ";
			}
			if ($needContent) {
				$selectArr [] = 'ct.body as v_content';
				$joinStr .= " left join `sea_content` ct on ct.v_id=c.v_id ";
			}
			if ($needPlaydata) {
				$selectArr [] = 'pd.body as v_playdata';
				$joinStr .= " left join `sea_playdata` pd on pd.v_id=c.v_id ";
			}
			$sql = "select " . implode ( ",", $selectArr ) . " from `sea_comment` c " . $joinStr . $whereStr . $orderStr . " limit $vstart,$vnum";
			$totalPage = 0;
			$totalResult = 0;
			if ($vpage > 0) {
				$countRow = $this->dsql->GetOne ( "select count(*) as dd from `sea_comment` c" . $whereStr );
				if (is_array ( $countRow ))
					$totalResult = intval ( $countRow ['dd'] );
				$totalPage = $vpagesize > 0 ? ceil ( $totalResult / $vpagesize ) : 0;
			}
			if ($forceEmpty) {
				$rows = array ();
			} elseif ($cfg_issqlcache || $cfg_runmode == '0') {
				$mycachefile = md5 ( 'commentlist' . $sql );
				setCache ( $mycachefile, $sql );
				$rows = getCache ( $mycachefile );
				if (! is_array ( $rows ))
					$rows = array ();
			} else {
				$rows = array ();
				$this->dsql->SetQuery ( $sql );
				$this->dsql->Execute ( 'commentlist' );
				while ( $rowr = $this->dsql->GetObject ( 'commentlist' ) ) {
					$rows [] = $rowr;
				}
				unset ( $rowr );
			}
			$plnumCache = array ();
			$scnumCache = array ();
			$loopstrTotal = "";
			$i = $vstart + 1;
			$n = 1;
			foreach ( $rows as $row ) {
				$loopstrCommentNew = $loopstrComment;
				foreach ( $matchfieldarr as $f => $matchfieldstr ) {
					$matchfieldvalue = $matchfieldstrarr [$f];
					$matchfieldstr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $matchfieldstr ) );
					if (strpos ( $matchfieldstr, " " ) > 0) {
						$fieldtemparr = explode ( " ", $matchfieldstr );
						$fieldName = strtolower ( $fieldtemparr [0] );
						$fieldAttr = $fieldtemparr [1];
					} else {
						$fieldName = strtolower ( $matchfieldstr );
						$fieldAttr = "";
					}
					$fieldAttrVal = "";
					if ($fieldAttr != "") {
						$fieldAttrArr = explode ( chr ( 61 ), $fieldAttr );
						$fieldAttrVal = isset ( $fieldAttrArr [1] ) ? $fieldAttrArr [1] : "";
					}
					switch ( trim ( $fieldName ) ) {
						case "id" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $row->id, $loopstrCommentNew );
							break;
						case "vid" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $row->v_id, $loopstrCommentNew );
							break;
						case "uid" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $row->uid, $loopstrCommentNew );
							break;
						case "username" :
							$v_username = str_replace(array('{','}'),array('&#123;','&#125;'),$row->username);
							if ($fieldAttrVal != "" && strlen ( $v_username ) > intval ( $fieldAttrVal ))
								$v_username = trimmed_title ( $v_username, intval ( $fieldAttrVal ) );
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $v_username, $loopstrCommentNew );
							break;
						case "msg" :
							$v_msg = str_replace(array('{','}'),array('&#123;','&#125;'),stripslashes ( $row->msg ));
							if ($fieldAttrVal != "" && strlen ( $v_msg ) > intval ( $fieldAttrVal ))
								$v_msg = trimmed_title ( $v_msg, intval ( $fieldAttrVal ) );
							$loopstrCommentNew = str_replace ( $matchfieldvalue, showFace ( $v_msg ), $loopstrCommentNew );
							break;
						case "time" :
							$timestyle = $fieldAttrVal == "" ? "m-d" : $fieldAttrVal;
							switch ( trim ( $timestyle ) ) {
								case "yyyy-mm-dd" :
									$timeStr = MyDate ( "Y-m-d", $row->dtime );
									break;
								case "yy-mm-dd" :
									$timeStr = MyDate ( "y-m-d", $row->dtime );
									break;
								case "yyyy-m-d" :
									$timeStr = MyDate ( "Y-n-j", $row->dtime );
									break;
								case "mm-dd" :
								default :
									$timeStr = MyDate ( "m-d", $row->dtime );
							}
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $timeStr, $loopstrCommentNew );
							break;
						case "ip" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, preg_replace ( '/((?:\d+\.){3})\d+/', "\\1*", $row->ip ), $loopstrCommentNew );
							break;
						case "agree" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $row->agree, $loopstrCommentNew );
							break;
						case "anti" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $row->anti, $loopstrCommentNew );
							break;
						case "reply" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $row->reply, $loopstrCommentNew );
							break;
						case "mtype" :
						case "m_type" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $row->m_type, $loopstrCommentNew );
							break;
						case "pic" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $row->pic, $loopstrCommentNew );
							break;
						case "vote" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $row->vote, $loopstrCommentNew );
							break;
						case "avatar" :
							$v_face = isset ( $row->m_pic ) ? trim ( $row->m_pic ) : "";
							if ($v_face == "")
								$v_face = "uploads/user/a.png";
							if (strpos ( ' ' . $v_face, '://' ) === false)
								$v_face = '/' . $GLOBALS ['cfg_cmspath'] . ltrim ( $v_face, '/' );
							$v_face = seacms_tpl_escape ( $v_face );
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $v_face, $loopstrCommentNew );
							break;
						case "nickname" :
							$v_nick = (string) $row->username;
							if ($fieldAttrVal != "" && strlen ( $v_nick ) > intval ( $fieldAttrVal ))
								$v_nick = trimmed_title ( $v_nick, intval ( $fieldAttrVal ) );
							$v_nick = seacms_tpl_escape ( $v_nick );
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $v_nick, $loopstrCommentNew );
							break;
						case "ulevel" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, isset ( $row->m_gid ) ? $row->m_gid : "", $loopstrCommentNew );
							break;
						case "vname" :
							$v_val = isset ( $row->v_name ) ? $row->v_name : "";
							if ($fieldAttrVal != "" && strlen ( $v_val ) > intval ( $fieldAttrVal ))
								$v_val = trimmed_title ( $v_val, intval ( $fieldAttrVal ) );
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $v_val, $loopstrCommentNew );
							break;
						case "vcolorname" :
							$v_val = isset ( $row->v_name ) ? $row->v_name : "";
							if ($fieldAttrVal != "" && strlen ( $v_val ) > intval ( $fieldAttrVal ))
								$v_val = trimmed_title ( $v_val, intval ( $fieldAttrVal ) );
							if (isset ( $row->v_color ) && $row->v_color != "")
								$v_val = "<font color=" . $row->v_color . ">" . $v_val . "</font>";
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $v_val, $loopstrCommentNew );
							break;
						case "vnote" :
							$v_val = isset ( $row->v_note ) ? $row->v_note : "";
							if ($fieldAttrVal != "" && strlen ( $v_val ) > intval ( $fieldAttrVal ))
								$v_val = trimmed_title ( $v_val, intval ( $fieldAttrVal ) );
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $v_val, $loopstrCommentNew );
							break;
						case "vactor" :
							$v_val = isset ( $row->v_actor ) ? $row->v_actor : "";
							if ($fieldAttrVal != "" && strlen ( $v_val ) > intval ( $fieldAttrVal ))
								$v_val = trimmed_title ( $v_val, intval ( $fieldAttrVal ) );
							$loopstrCommentNew = str_replace ( $matchfieldvalue, getKeywordsList ( $v_val, "&nbsp;" ), $loopstrCommentNew );
							break;
						case "vnolinkactor" :
							$v_val = isset ( $row->v_actor ) ? $row->v_actor : "";
							if ($fieldAttrVal != "" && strlen ( $v_val ) > intval ( $fieldAttrVal ))
								$v_val = trimmed_title ( $v_val, intval ( $fieldAttrVal ) );
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $v_val, $loopstrCommentNew );
							break;
						case "vtags" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, getKeywordsList ( isset ( $row->v_tags ) ? $row->v_tags : "", "&nbsp;" ), $loopstrCommentNew );
							break;
						case "vnolinktags" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, isset ( $row->v_tags ) ? $row->v_tags : "", $loopstrCommentNew );
							break;
						case "vjq" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, getJqList ( isset ( $row->v_jq ) ? $row->v_jq : "", "&nbsp;" ), $loopstrCommentNew );
							break;
						case "vnolinkjq" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, isset ( $row->v_jq ) ? $row->v_jq : "", $loopstrCommentNew );
							break;
						case "vpic" :
						case "vspic" :
						case "vgpic" :
							$fieldCol = $fieldName == "vspic" ? "v_spic" : ($fieldName == "vgpic" ? "v_gpic" : "v_pic");
							$v_val = isset ( $row->$fieldCol ) ? trim ( $row->$fieldCol ) : "";
							if ($v_val == "") {
								$v_val = '/' . $GLOBALS ['cfg_cmspath'] . 'pic/nopic.gif';
							} elseif (strpos ( ' ' . $v_val, '://' ) === false) {
								$v_val = '/' . $GLOBALS ['cfg_cmspath'] . ltrim ( $v_val, '/' );
							}
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $v_val, $loopstrCommentNew );
							break;
						case "vaddtime" :
							$timestyle = $fieldAttrVal == "" ? "yyyy-mm-dd" : $fieldAttrVal;
							$v_time = isset ( $row->v_addtime ) ? $row->v_addtime : 0;
							switch ( trim ( $timestyle ) ) {
								case "yyyy-mm-dd" :
									$timeStr = MyDate ( "Y-m-d", $v_time );
									break;
								case "yy-mm-dd" :
									$timeStr = MyDate ( "y-m-d", $v_time );
									break;
								case "yyyy-m-d" :
									$timeStr = MyDate ( "Y-n-j", $v_time );
									break;
								case "mm-dd" :
								default :
									$timeStr = MyDate ( "m-d", $v_time );
							}
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $timeStr, $loopstrCommentNew );
							break;
						case "vscore" :
							$v_scorenum = isset ( $row->v_scorenum ) ? $row->v_scorenum : 0;
							$v_score = sea_score_average ( $row->v_score, $v_scorenum );
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $v_score, $loopstrCommentNew );
							break;
						case "vscorenum" :
							$v_score_num = sea_score_effective_num ( $row->v_score, $row->v_scorenum );
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $v_score_num, $loopstrCommentNew );
							break;
						case "vlink" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, getContentLink ( $row->tid, $row->v_id, "link", date ( 'Y-n', $row->v_addtime ), $row->v_enname ), $loopstrCommentNew );
							break;
						case "vplaylink" :
							if ($GLOBALS ['cfg_isalertwin'] == 1)
								$playlink_str = "javascript:openWin('" . getPlayLink2 ( $row->tid, $row->v_id, date ( 'Y-n', $row->v_addtime ), $row->v_enname ) . "'," . ($GLOBALS ['cfg_alertwinw']) . "," . ($GLOBALS ['cfg_alertwinh']) . ",250,100,1)";
							else
								$playlink_str = getPlayLink2 ( $row->tid, $row->v_id, date ( 'Y-n', $row->v_addtime ), $row->v_enname );
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $playlink_str, $loopstrCommentNew );
							break;
						case "vtypename" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, getTypeNameOnCache ( $row->tid ), $loopstrCommentNew );
							break;
						case "vtypelink" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, getChannelPagesLink ( $row->tid ), $loopstrCommentNew );
							break;
						case "vdes" :
							$v_des = Html2Text ( htmlspecialchars_decode ( isset ( $row->v_content ) ? $row->v_content : "" ) );
							$deslen = $fieldAttrVal == "" ? 200 : intval ( $fieldAttrVal );
							if ($deslen > 0 && strlen ( $v_des ) > $deslen)
								$v_des = trimmed_title ( $v_des, $deslen );
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $v_des, $loopstrCommentNew );
							break;
						case "vfrom" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, getFromStr ( isset ( $row->v_playdata ) ? $row->v_playdata : "" ), $loopstrCommentNew );
							break;
						case "vplnum" :
							$cacheVid = intval ( $row->v_id );
							if (! isset ( $plnumCache [$cacheVid] )) {
								$plRow = $this->dsql->GetOne ( "select count(*) as dd from `sea_comment` where v_id=$cacheVid and ischeck=1 and report_hidden=0" );
								$plnumCache [$cacheVid] = is_array ( $plRow ) ? intval ( $plRow ['dd'] ) : 0;
							}
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $plnumCache [$cacheVid], $loopstrCommentNew );
							break;
						case "vscnum" :
							$cacheVid = intval ( $row->v_id );
							if (! isset ( $scnumCache [$cacheVid] )) {
								$scRow = $this->dsql->GetOne ( "select count(*) as dd from `sea_favorite` where vid=$cacheVid" );
								$scnumCache [$cacheVid] = is_array ( $scRow ) ? intval ( $scRow ['dd'] ) : 0;
							}
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $scnumCache [$cacheVid], $loopstrCommentNew );
							break;
						case "ntitle" :
							$n_val = isset ( $row->n_title ) ? $row->n_title : "";
							if ($fieldAttrVal != "" && strlen ( $n_val ) > intval ( $fieldAttrVal ))
								$n_val = trimmed_title ( $n_val, intval ( $fieldAttrVal ) );
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $n_val, $loopstrCommentNew );
							break;
						case "ncolorname" :
							$n_val = isset ( $row->n_title ) ? $row->n_title : "";
							if ($fieldAttrVal != "" && strlen ( $n_val ) > intval ( $fieldAttrVal ))
								$n_val = trimmed_title ( $n_val, intval ( $fieldAttrVal ) );
							if (isset ( $row->n_color ) && $row->n_color != "")
								$n_val = "<font color=" . $row->n_color . ">" . $n_val . "</font>";
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $n_val, $loopstrCommentNew );
							break;
						case "nkeyword" :
							$n_val = isset ( $row->n_keyword ) ? $row->n_keyword : "";
							if ($fieldAttrVal != "" && strlen ( $n_val ) > intval ( $fieldAttrVal ))
								$n_val = trimmed_title ( $n_val, intval ( $fieldAttrVal ) );
							$loopstrCommentNew = str_replace ( $matchfieldvalue, getnewsKeywordsList ( $n_val, "&nbsp;" ), $loopstrCommentNew );
							break;
						case "nauthor" :
							$n_val = isset ( $row->n_author ) ? $row->n_author : "";
							if ($fieldAttrVal != "" && strlen ( $n_val ) > intval ( $fieldAttrVal ))
								$n_val = trimmed_title ( $n_val, intval ( $fieldAttrVal ) );
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $n_val, $loopstrCommentNew );
							break;
						case "noutline" :
							$n_val = Html2Text ( htmlspecialchars_decode ( isset ( $row->n_outline ) ? $row->n_outline : "" ) );
							$nlen = $fieldAttrVal == "" ? 200 : intval ( $fieldAttrVal );
							if ($nlen > 0 && strlen ( $n_val ) > $nlen)
								$n_val = trimmed_title ( $n_val, $nlen );
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $n_val, $loopstrCommentNew );
							break;
						case "ndes" :
						case "ncontent" :
							$n_val = Html2Text ( htmlspecialchars_decode ( isset ( $row->n_content ) ? $row->n_content : "" ) );
							$n_val = preg_replace ( '/\{news\:video(.*?)\}/is', '', $n_val );
							$nlen = $fieldAttrVal == "" ? 200 : intval ( $fieldAttrVal );
							if ($nlen > 0 && strlen ( $n_val ) > $nlen)
								$n_val = trimmed_title ( $n_val, $nlen );
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $n_val, $loopstrCommentNew );
							break;
						case "naddtime" :
							$timestyle = $fieldAttrVal == "" ? "yyyy-mm-dd" : $fieldAttrVal;
							$n_time = isset ( $row->n_addtime ) ? $row->n_addtime : 0;
							switch ( trim ( $timestyle ) ) {
								case "yyyy-mm-dd" :
									$timeStr = MyDate ( "Y-m-d", $n_time );
									break;
								case "yy-mm-dd" :
									$timeStr = MyDate ( "y-m-d", $n_time );
									break;
								case "yyyy-m-d" :
									$timeStr = MyDate ( "Y-n-j", $n_time );
									break;
								case "mm-dd" :
								default :
									$timeStr = MyDate ( "m-d", $n_time );
							}
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $timeStr, $loopstrCommentNew );
							break;
						case "npic" :
						case "nspic" :
						case "ngpic" :
							$fieldCol = $fieldName == "nspic" ? "n_spic" : ($fieldName == "ngpic" ? "n_gpic" : "n_pic");
							$n_val = isset ( $row->$fieldCol ) ? trim ( $row->$fieldCol ) : "";
							if ($n_val == "") {
								$n_val = '/' . $GLOBALS ['cfg_cmspath'] . 'pic/nopic.gif';
							} elseif (strpos ( ' ' . $n_val, '://' ) === false) {
								$n_val = '/' . $GLOBALS ['cfg_cmspath'] . ltrim ( $n_val, '/' );
							}
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $n_val, $loopstrCommentNew );
							break;
						case "nscore" :
							$n_scorenum = isset ( $row->n_scorenum ) ? $row->n_scorenum : 0;
							$n_val = sea_score_average ( $row->n_score, $n_scorenum );
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $n_val, $loopstrCommentNew );
							break;
						case "nscorenum" :
							$n_score_num = sea_score_effective_num ( $row->n_score, $row->n_scorenum );
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $n_score_num, $loopstrCommentNew );
							break;
						case "nlink" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, getArticleLink ( $row->tid, $row->v_id, '' ), $loopstrCommentNew );
							break;
						case "ntypename" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, getNewsTypeName ( $row->tid ), $loopstrCommentNew );
							break;
						case "ntypelink" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, getnewspageLink ( $row->tid ), $loopstrCommentNew );
							break;
						case "i" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $i, $loopstrCommentNew );
							break;
						case "n" :
							$loopstrCommentNew = str_replace ( $matchfieldvalue, $n, $loopstrCommentNew );
							break;
						default :
							if (isset ( $videoTagMap [$fieldName] )) {
								$fieldCol = $videoTagMap [$fieldName];
								$v_val = isset ( $row->$fieldCol ) ? $row->$fieldCol : "";
								$loopstrCommentNew = str_replace ( $matchfieldvalue, $v_val, $loopstrCommentNew );
							} elseif (isset ( $newsTagMap [$fieldName] )) {
								$fieldCol = $newsTagMap [$fieldName];
								$v_val = isset ( $row->$fieldCol ) ? $row->$fieldCol : "";
								$loopstrCommentNew = str_replace ( $matchfieldvalue, $v_val, $loopstrCommentNew );
							}
					}
				}
				$i = $i + 1;
				$n = $n + 1;
				$loopstrTotal = $loopstrTotal . $loopstrCommentNew;
			}
			unset ( $rows );
			$content = str_replace ( $ar [0] [$m], $loopstrTotal, $content );
			$labelRulePage = buildregx ( "\[commentlist:pagenumber(.*?)\]", "is" );
			preg_match_all ( $labelRulePage, $content, $plar );
			$plarlen = count ( $plar [1] );
			for($p = 0; $p < $plarlen; $p ++) {
				if ($vpage > 0 && $totalPage > 0) {
					$plenAttr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $plar [1] [$p] ) );
					$plenArr = explode ( chr ( 61 ), $plenAttr );
					$plen = $plenAttr == "" ? 10 : intval ( $plenArr [1] );
					$pageVid = is_numeric ( $vvid ) ? intval ( $vvid ) : 0;
					$pageStr = pageNumberLinkInfo ( $vpage, $plen, $totalPage, 'comment', $totalResult, $pageVid );
					$content = str_replace ( $plar [0] [$p], $pageStr, $content );
				} else {
					$content = str_replace ( $plar [0] [$p], "", $content );
				}
			}
		}
		return $content;
	}
	function parseCreditsList($content, $row = array()) {
		if (strpos ( $content, '{playpage:creditslist' ) === false) {
			return $content;
		}
		global $cfg_issqlcache, $cfg_runmode, $cfg_cmspath;
		$labelRule = buildregx ( "{playpage:creditslist(.*?)}(.*?){/playpage:creditslist}", "is" );
		preg_match_all ( $labelRule, $content, $ar );
		$arlen = count ( $ar [1] );
		if ($arlen == 0) {
			return $content;
		}
		$worksRule = buildregx ( "{creditslist:works}(.*?){/creditslist:works}", "is" );
		$labelRuleField = buildregx ( "\[creditslist:(.*?)\]", "is" );
		$currentVid = 0;
		if (is_object ( $row )) {
			$currentVid = isset ( $row->v_id ) ? intval ( $row->v_id ) : 0;
			$row = get_object_vars ( $row );
		} elseif (is_array ( $row )) {
			$currentVid = isset ( $row ['v_id'] ) ? intval ( $row ['v_id'] ) : 0;
		}
		if ($currentVid <= 0 && isset ( $GLOBALS ['id'] )) {
			$currentVid = intval ( $GLOBALS ['id'] );
		}
		if ($currentVid <= 0) {
			return str_replace ( $ar [0], "", $content );
		}
		if (! is_array ( $row ) || ! isset ( $row ['v_actor'] )) {
			$tmpRow = $this->dsql->GetOne ( "select v_actor,v_director from `sea_data` where v_id=$currentVid" );
			$row = is_array ( $tmpRow ) ? $tmpRow : array ();
		}
		for($m = 0; $m < $arlen; $m ++) {
			$attrStr = trim ( preg_replace ( "/[\r\n\t\f ]+/", " ", $ar [1] [$m] ) );
			$loopstrCredits = $ar [2] [$m];
			$attrDictionary = $this->parseAttr ( $attrStr );
			$ctypeStr = isset ( $attrDictionary ['type'] ) ? strtolower ( trim ( $attrDictionary ['type'] ) ) : "";
			$vnum = empty ( $attrDictionary ['num'] ) ? 20 : intval ( $attrDictionary ['num'] );
			if ($vnum < 1)
				$vnum = 20;
			if ($vnum > 50)
				$vnum = 50;
			$worksnum = empty ( $attrDictionary ['worksnum'] ) ? 6 : intval ( $attrDictionary ['worksnum'] );
			if ($worksnum < 1)
				$worksnum = 6;
			if ($worksnum > 12)
				$worksnum = 12;
			$worksorder = isset ( $attrDictionary ['worksorder'] ) ? strtolower ( trim ( $attrDictionary ['worksorder'] ) ) : "addtime";
			unset ( $attrDictionary );
			if ($ctypeStr === "actor" || $ctypeStr === "1") {
				$ctype = 1;
				$typeName = "演员";
				$typeField = "v_actor";
			} elseif ($ctypeStr === "director" || $ctypeStr === "2") {
				$ctype = 2;
				$typeName = "导演";
				$typeField = "v_director";
			} else {
				$content = str_replace ( $ar [0] [$m], "", $content );
				continue;
			}
			$nameStr = isset ( $row [$typeField] ) ? $row [$typeField] : "";
			$nameStr = str_replace ( array ( "，", "、", "；", ";", "/" ), ",", $nameStr );
			$segments = array ();
			foreach ( explode ( ",", trim ( $nameStr ) ) as $tmpSeg ) {
				$tmpSeg = trim ( preg_replace ( '/\s+/u', ' ', $tmpSeg ) );
				if ($tmpSeg !== "" && ! in_array ( $tmpSeg, $segments, true ))
					$segments [] = $tmpSeg;
			}
			if (count ( $segments ) == 0) {
				$content = str_replace ( $ar [0] [$m], "", $content );
				continue;
			}
			$nameTokens = array ();
			foreach ( $segments as $tmpSeg ) {
				foreach ( preg_split ( '/\s+/u', $tmpSeg ) as $tmpName ) {
					$tmpName = trim ( $tmpName );
					if ($tmpName !== "" && ! in_array ( $tmpName, $nameTokens, true ))
						$nameTokens [] = $tmpName;
				}
			}
			$uniqQuotes = array ();
			foreach ( $segments as $tmpSeg )
				$uniqQuotes [] = "'" . addslashes ( $tmpSeg ) . "'";
			$nameQuotes = array ();
			foreach ( $nameTokens as $tmpName )
				$nameQuotes [] = "'" . addslashes ( $tmpName ) . "'";
			$csql = "select id,name,uniqname,type,ename,pic,area,birthday,intro from `sea_credits` where ischeck=1 and (uniqname in (" . implode ( ",", $uniqQuotes ) . ") or name in (" . implode ( ",", $nameQuotes ) . "))";
			$crows = array ();
			$this->dsql->SetQuery ( $csql );
			$this->dsql->Execute ( "creditsinfo" );
			while ( $cr = $this->dsql->GetObject ( "creditsinfo" ) ) {
				$crows [] = $cr;
			}
			unset ( $cr );
			$creditByUniq = array ();
			$creditByName = array ();
			foreach ( $crows as $cr ) {
				$crUniq = isset ( $cr->uniqname ) ? trim ( $cr->uniqname ) : "";
				if ($crUniq !== "" && (! isset ( $creditByUniq [$crUniq] ) || intval ( $cr->type ) === $ctype))
					$creditByUniq [$crUniq] = $cr;
				$crName = $cr->name;
				if (! isset ( $creditByName [$crName] ) || intval ( $cr->type ) === $ctype)
					$creditByName [$crName] = $cr;
			}
			$units = array ();
			foreach ( $segments as $tmpSeg ) {
				if (isset ( $creditByUniq [$tmpSeg] )) {
					$units [] = array ( "key" => $tmpSeg, "name" => $creditByUniq [$tmpSeg]->name, "person" => $creditByUniq [$tmpSeg] );
					continue;
				}
				foreach ( preg_split ( '/\s+/u', $tmpSeg ) as $tmpName ) {
					$tmpName = trim ( $tmpName );
					if ($tmpName === "")
						continue;
					$person = isset ( $creditByName [$tmpName] ) ? $creditByName [$tmpName] : null;
					$units [] = array ( "key" => $tmpName, "name" => $person ? $person->name : $tmpName, "person" => $person );
				}
			}
			$seenKeys = array ();
			$finalUnits = array ();
			foreach ( $units as $unit ) {
				if (isset ( $seenKeys [$unit ["key"]] ))
					continue;
				$seenKeys [$unit ["key"]] = 1;
				$finalUnits [] = $unit;
				if (count ( $finalUnits ) >= $vnum)
					break;
			}
			$units = $finalUnits;
			$needWorks = strpos ( $loopstrCredits, '{creditslist:works}' ) !== false;
			$worksMap = array ();
			if ($needWorks) {
			$likeArr = array ();
			foreach ( $units as $unit ) {
				$escName = addcslashes ( addslashes ( $unit ["key"] ), '%_\\' );
				$likeArr [] = "d." . $typeField . " like '%" . $escName . "%'";
			}
			$wlimit = $vnum * $worksnum * 3;
			if ($wlimit < 20)
				$wlimit = 20;
			if ($wlimit > 300)
				$wlimit = 300;
			$worder = $worksorder == "hit" ? " order by d.v_hit desc" : " order by d.v_addtime desc";
			$wsql = "select d.v_id,d.v_name,d.v_pic,d.v_publishyear,d.v_addtime,d.v_hit,d.v_score,d.v_scorenum,d.tid,d.v_enname,d." . $typeField . " as person_field from `sea_data` d where d.v_recycled=0 and d.v_id<>$currentVid and (" . implode ( " or ", $likeArr ) . ")" . $worder . " limit $wlimit";
			if ($cfg_issqlcache || $cfg_runmode == '0') {
				$wkey = md5 ( 'creditslist' . $wsql );
				setCache ( $wkey, $wsql );
				$wrows = getCache ( $wkey );
				if (! is_array ( $wrows ))
					$wrows = array ();
			} else {
				$wrows = array ();
				$this->dsql->SetQuery ( $wsql );
				$this->dsql->Execute ( "creditsworks" );
				while ( $wr = $this->dsql->GetObject ( "creditsworks" ) ) {
					$wrows [] = $wr;
				}
				unset ( $wr );
			}
			foreach ( $wrows as $workRow ) {
				$personField = isset ( $workRow->person_field ) ? $workRow->person_field : "";
				$tokStr = str_replace ( array ( "，", "、", "；", ";", "/" ), ",", $personField );
				$workSegs = array ();
				$workTokens = array ();
				foreach ( explode ( ",", $tokStr ) as $tmpSeg ) {
					$tmpSeg = trim ( preg_replace ( '/\s+/u', ' ', $tmpSeg ) );
					if ($tmpSeg === "")
						continue;
					$workSegs [] = $tmpSeg;
					foreach ( preg_split ( '/\s+/u', $tmpSeg ) as $tmpToken ) {
						$tmpToken = trim ( $tmpToken );
						if ($tmpToken !== "")
							$workTokens [] = $tmpToken;
					}
				}
				foreach ( $units as $unit ) {
					$ukey = $unit ["key"];
					if (! in_array ( $ukey, $workSegs, true ) && ! in_array ( $ukey, $workTokens, true ))
						continue;
					if (! isset ( $worksMap [$ukey] ))
						$worksMap [$ukey] = array ();
					if (count ( $worksMap [$ukey] ) < $worksnum)
						$worksMap [$ukey] [] = $workRow;
				}
			}
			}
			$loopstrTotal = "";
			$i = 1;
			$n = 1;
			foreach ( $units as $unit ) {
				$pname = $unit ["name"];
				$item = $loopstrCredits;
				$person = $unit ["person"];
				$personId = $person ? intval ( $person->id ) : 0;
				$pPic = $person && trim ( $person->pic ) != "" ? trim ( $person->pic ) : "uploads/user/a.png";
				if (strpos ( ' ' . $pPic, '://' ) === false)
					$pPic = '/' . $cfg_cmspath . ltrim ( $pPic, '/' );
				$pLink = '/' . $cfg_cmspath . 'search.php?searchword=' . urlencode ( $pname );
				$pEname = $person ? $person->ename : "";
				$pArea = $person ? $person->area : "";
				$pBirthday = $person ? $person->birthday : "";
				$pIntro = $person ? strip_tags ( $person->intro ) : "";
				$pWorks = isset ( $worksMap [$unit ["key"]] ) ? $worksMap [$unit ["key"]] : array ();
				if (preg_match_all ( $worksRule, $item, $war )) {
					foreach ( $war [0] as $wk => $wfull ) {
						$wbody = $war [1] [$wk];
						$whtml = "";
						$wi = 1;
						foreach ( $pWorks as $workRow ) {
							$witem = $wbody;
							preg_match_all ( $labelRuleField, $wbody, $wlar );
							foreach ( $wlar [1] as $wf => $wfieldstr ) {
								$wfieldvalue = $wlar [0] [$wf];
								$wfieldstr = trim ( preg_replace ( "/[\r\n\t\f ]+/", " ", $wfieldstr ) );
								if (strpos ( $wfieldstr, " " ) > 0) {
									$wtmpArr = explode ( " ", $wfieldstr );
									$wfName = strtolower ( $wtmpArr [0] );
									$wfAttr = $wtmpArr [1];
								} else {
									$wfName = strtolower ( $wfieldstr );
									$wfAttr = "";
								}
								$wfAttrVal = "";
								if ($wfAttr != "") {
									$wtmpVal = explode ( chr ( 61 ), $wfAttr );
									$wfAttrVal = isset ( $wtmpVal [1] ) ? $wtmpVal [1] : "";
								}
								switch ( trim ( $wfName ) ) {
									case "i" :
									case "n" :
										$wval = $wi;
										break;
									case "workid" :
										$wval = $workRow->v_id;
										break;
									case "workname" :
										$wval = $workRow->v_name;
										if ($wfAttrVal != "" && strlen ( $wval ) > intval ( $wfAttrVal ))
											$wval = trimmed_title ( $wval, intval ( $wfAttrVal ) );
										break;
									case "worklink" :
										$wval = getContentLink ( $workRow->tid, $workRow->v_id, "link", MyDate ( 'Y-n', $workRow->v_addtime ), $workRow->v_enname );
										break;
									case "workpic" :
										$wval = trim ( $workRow->v_pic ) != "" ? $workRow->v_pic : "pic/nopic.gif";
										break;
									case "workyear" :
										$wval = $workRow->v_publishyear;
										break;
									case "worktypename" :
										$wval = getTypeNameOnCache ( $workRow->tid );
										break;
									case "workscore" :
										$w_scorenum = sea_score_effective_num ( $workRow->v_score, $workRow->v_scorenum );
										$wval = $w_scorenum > 0 ? round ( $workRow->v_score / $w_scorenum, 1 ) : "0.0";
										break;
									case "workhit" :
										$wval = $workRow->v_hit;
										break;
									default :
										continue 2;
								}
								$witem = str_replace ( $wfieldvalue, $wval, $witem );
							}
							$whtml .= $witem;
							$wi ++;
						}
						$item = str_replace ( $wfull, $whtml, $item );
					}
				}
				preg_match_all ( $labelRuleField, $item, $plar );
				foreach ( $plar [1] as $pf => $pfieldstr ) {
					$pfieldvalue = $plar [0] [$pf];
					$pfieldstr = trim ( preg_replace ( "/[\r\n\t\f ]+/", " ", $pfieldstr ) );
					if (strpos ( $pfieldstr, " " ) > 0) {
						$ptmpArr = explode ( " ", $pfieldstr );
						$pfieldName = strtolower ( $ptmpArr [0] );
						$pfieldAttr = $ptmpArr [1];
					} else {
						$pfieldName = strtolower ( $pfieldstr );
						$pfieldAttr = "";
					}
					$pfieldAttrVal = "";
					if ($pfieldAttr != "") {
						$ptmpVal = explode ( chr ( 61 ), $pfieldAttr );
						$pfieldAttrVal = isset ( $ptmpVal [1] ) ? $ptmpVal [1] : "";
					}
					switch ( trim ( $pfieldName ) ) {
						case "i" :
							$pval = $i;
							break;
						case "n" :
							$pval = $n;
							break;
						case "id" :
							$pval = $personId;
							break;
						case "name" :
							$pval = htmlspecialchars ( $pname, ENT_QUOTES );
							if ($pfieldAttrVal != "" && strlen ( $pname ) > intval ( $pfieldAttrVal ))
								$pval = trimmed_title ( $pval, intval ( $pfieldAttrVal ) );
							break;
						case "type" :
							$pval = $typeName;
							break;
						case "typeid" :
							$pval = $ctype;
							break;
						case "link" :
							$pval = htmlspecialchars ( $pLink, ENT_QUOTES );
							break;
						case "pic" :
							$pval = htmlspecialchars ( $pPic, ENT_QUOTES );
							break;
						case "ename" :
							$pval = htmlspecialchars ( $pEname, ENT_QUOTES );
							if ($pfieldAttrVal != "" && strlen ( $pEname ) > intval ( $pfieldAttrVal ))
								$pval = trimmed_title ( $pval, intval ( $pfieldAttrVal ) );
							break;
						case "area" :
							$pval = htmlspecialchars ( $pArea, ENT_QUOTES );
							break;
						case "birthday" :
							$pval = htmlspecialchars ( $pBirthday, ENT_QUOTES );
							break;
						case "intro" :
							$pval = htmlspecialchars ( $pIntro, ENT_QUOTES );
							if ($pfieldAttrVal != "" && strlen ( $pIntro ) > intval ( $pfieldAttrVal ))
								$pval = trimmed_title ( $pval, intval ( $pfieldAttrVal ) );
							break;
						case "worksnum" :
							$pval = count ( $pWorks );
							break;
						default :
							continue 2;
					}
					$item = str_replace ( $pfieldvalue, $pval, $item );
				}
				$loopstrTotal .= $item;
				$i ++;
				$n ++;
			}
			$content = str_replace ( $ar [0] [$m], $loopstrTotal, $content );
		}
		return $content;
	}

	/**
	 * 获取影片模块数据所属影片ID
	 */
	function getVModuleVid($row) {
		if (is_object ( $row ) && isset ( $row->v_id ))
			return intval ( $row->v_id );
		if (is_array ( $row ) && isset ( $row ['v_id'] ))
			return intval ( $row ['v_id'] );
		if (isset ( $GLOBALS ['vId'] ))
			return intval ( $GLOBALS ['vId'] );
		if (isset ( $GLOBALS ['id'] ))
			return intval ( $GLOBALS ['id'] );
		return 0;
	}

	/**
	 * 获取分集/角色/演员表生成播放链接所需的基础信息
	 */
	function getVModuleBaseInfo($row, $vid) {
		$info = array ('tid' => 0, 'v_addtime' => 0, 'v_enname' => '' );
		if (is_object ( $row ))
			$row = get_object_vars ( $row );
		if (is_array ( $row )) {
			$info ['tid'] = isset ( $row ['tid'] ) ? intval ( $row ['tid'] ) : 0;
			$info ['v_addtime'] = isset ( $row ['v_addtime'] ) ? intval ( $row ['v_addtime'] ) : 0;
			$info ['v_enname'] = isset ( $row ['v_enname'] ) ? $row ['v_enname'] : '';
		}
		if ($info ['tid'] <= 0 || $info ['v_addtime'] <= 0 || $info ['v_enname'] === '') {
			$tmp = $this->dsql->GetOne ( "select tid,v_addtime,v_enname from `sea_data` where v_id=" . intval ( $vid ) );
			if (is_array ( $tmp )) {
				if ($info ['tid'] <= 0)
					$info ['tid'] = intval ( $tmp ['tid'] );
				if ($info ['v_addtime'] <= 0)
					$info ['v_addtime'] = intval ( $tmp ['v_addtime'] );
				if ($info ['v_enname'] === '')
					$info ['v_enname'] = $tmp ['v_enname'];
			}
		}
		return $info;
	}

	/**
	 * 解析 [xxxlist:field len=10] 字段属性
	 */
	function getVModuleFieldAttr($fieldStr) {
		$fieldStr = trim ( preg_replace ( "/[\r\n\t\f ]+/", " ", $fieldStr ) );
		$parts = explode ( " ", $fieldStr );
		$name = strtolower ( trim ( $parts [0] ) );
		$len = 0;
		$plen = count ( $parts );
		for($i = 1; $i < $plen; $i ++) {
			$tmp = explode ( "=", $parts [$i] );
			if (strtolower ( trim ( $tmp [0] ) ) === 'len' && isset ( $tmp [1] ))
				$len = intval ( $tmp [1] );
		}
		return array ('name' => $name, 'len' => $len );
	}

	/**
	 * 纯文本字段输出：默认转义 + 换行，len 模式下截断
	 */
	function vmodText($text, $len = 0, $nl2br = false) {
		$text = (string) $text;
		if ($len > 0) {
			return htmlspecialchars ( trimmed_title ( trim ( strip_tags ( $text ) ), $len ), ENT_QUOTES );
		}
		$text = htmlspecialchars ( $text, ENT_QUOTES );
		return $nl2br ? nl2br ( $text ) : $text;
	}

	function vmodSexText($sex) {
		$sex = intval ( $sex );
		if ($sex === 1)
			return '男';
		if ($sex === 2)
			return '女';
		return '未知';
	}

	function vmodPicUrl($pic) {
		$pic = trim ( (string) $pic );
		if ($pic === '')
			$pic = 'uploads/user/a.png';
		if (strpos ( ' ' . $pic, '://' ) === false)
			$pic = '/' . $GLOBALS ['cfg_cmspath'] . ltrim ( $pic, '/' );
		return htmlspecialchars ( $pic, ENT_QUOTES );
	}

	function vmodActorLink($name) {
		return '/' . $GLOBALS ['cfg_cmspath'] . 'search.php?searchword=' . urlencode ( $name );
	}

	/**
	 * {playpage:episodelist} 分集剧情列表
	 */
	function parseEpisodeList($content, $row = array()) {
		if (strpos ( $content, '{playpage:episodelist' ) === false)
			return $content;
		$labelRule = buildregx ( "{playpage:episodelist(.*?)}(.*?){/playpage:episodelist}", "is" );
		$vid = $this->getVModuleVid ( $row );
		if ($vid <= 0)
			return preg_replace ( $labelRule, '', $content );
		preg_match_all ( $labelRule, $content, $ar );
		$arlen = count ( $ar [1] );
		$base = $this->getVModuleBaseInfo ( $row, $vid );
		$fieldRule = buildregx ( "\[episodelist:(.*?)\]", "is" );
		for($m = 0; $m < $arlen; $m ++) {
			$attr = $this->parseAttr ( trim ( preg_replace ( "/[\r\n\t\f ]+/", " ", $ar [1] [$m] ) ) );
			$num = isset ( $attr ['num'] ) ? intval ( $attr ['num'] ) : 100;
			if ($num < 1)
				$num = 100;
			if ($num > 500)
				$num = 500;
			$order = 'e_num ASC,e_sort ASC';
			$orderAttr = isset ( $attr ['order'] ) ? strtolower ( trim ( $attr ['order'] ) ) : '';
			if ($orderAttr === 'desc')
				$order = 'e_num DESC,e_sort DESC';
			elseif ($orderAttr === 'sort')
				$order = 'e_sort ASC,e_num ASC';
			$from = isset ( $attr ['from'] ) ? intval ( $attr ['from'] ) : 0;
			$loopstr = $ar [2] [$m];
			$total = '';
			$i = 1;
			$n = 0;
			$this->dsql->SetQuery ( "select id,e_num,e_title,e_plot from `sea_v_episode` where v_id=$vid and e_state=1 order by $order limit $num" );
			$this->dsql->Execute ( "vmod_episode" );
			while ( $er = $this->dsql->GetObject ( "vmod_episode" ) ) {
				$item = $loopstr;
				preg_match_all ( $fieldRule, $item, $fm );
				$fcount = count ( $fm [1] );
				for($fk = 0; $fk < $fcount; $fk ++) {
					$full = $fm [0] [$fk];
					$fa = $this->getVModuleFieldAttr ( $fm [1] [$fk] );
					switch ($fa ['name']) {
						case 'i' :
							$val = $i;
							break;
						case 'n' :
							$val = $n;
							break;
						case 'id' :
							$val = intval ( $er->id );
							break;
						case 'num' :
							$val = intval ( $er->e_num );
							break;
						case 'title' :
							$val = $this->vmodText ( $er->e_title, $fa ['len'] );
							break;
						case 'plot' :
							$val = $this->vmodText ( $er->e_plot, $fa ['len'], $fa ['len'] <= 0 );
							break;
						case 'playlink' :
							$val = getPlayLink2 ( $base ['tid'], $vid, date ( 'Y-n', $base ['v_addtime'] ), $base ['v_enname'], $from, intval ( $er->e_num ) - 1 );
							break;
						default :
							continue 2;
					}
					$item = str_replace ( $full, $val, $item );
				}
				$total .= $item;
				$i ++;
				$n ++;
			}
			unset ( $er );
			$content = str_replace ( $ar [0] [$m], $total, $content );
		}
		return $content;
	}

	/**
	 * {playpage:rolelist} 角色列表，角色只存本身，演员通过 sea_v_cast 关联
	 */
	function parseRoleList($content, $row = array()) {
		if (strpos ( $content, '{playpage:rolelist' ) === false)
			return $content;
		$labelRule = buildregx ( "{playpage:rolelist(.*?)}(.*?){/playpage:rolelist}", "is" );
		$vid = $this->getVModuleVid ( $row );
		if ($vid <= 0)
			return preg_replace ( $labelRule, '', $content );
		preg_match_all ( $labelRule, $content, $ar );
		$arlen = count ( $ar [1] );
		$fieldRule = buildregx ( "\[rolelist:(.*?)\]", "is" );
		for($m = 0; $m < $arlen; $m ++) {
			$attr = $this->parseAttr ( trim ( preg_replace ( "/[\r\n\t\f ]+/", " ", $ar [1] [$m] ) ) );
			$num = isset ( $attr ['num'] ) ? intval ( $attr ['num'] ) : 20;
			if ($num < 1)
				$num = 20;
			if ($num > 100)
				$num = 100;
			$order = 'r_sort ASC,id ASC';
			if (isset ( $attr ['order'] ) && strtolower ( trim ( $attr ['order'] ) ) === 'name')
				$order = 'r_name ASC';
			$roles = array ();
			$this->dsql->SetQuery ( "select id,r_name,r_intro,r_sort from `sea_v_role` where v_id=$vid order by $order limit $num" );
			$this->dsql->Execute ( "vmod_role" );
			while ( $rr = $this->dsql->GetObject ( "vmod_role" ) )
				$roles [] = $rr;
			unset ( $rr );
			$actorMap = array ();
			if (count ( $roles ) > 0) {
				$rids = array ();
				foreach ( $roles as $rr )
					$rids [] = intval ( $rr->id );
				$ridStr = implode ( ',', $rids );
				$asql = "select c.role_id,c.c_id,c.cast_sort,cr.name,cr.sex,cr.pic,cr.ename,cr.area,cr.birthday,cr.intro from `sea_v_cast` c left join `sea_credits` cr on cr.id=c.c_id where c.v_id=$vid and c.cast_type=1 and c.role_id in($ridStr) order by c.cast_sort asc,c.id asc";
				$this->dsql->SetQuery ( $asql );
				$this->dsql->Execute ( "vmod_role_actor" );
				while ( $cr = $this->dsql->GetObject ( "vmod_role_actor" ) ) {
					$rid = intval ( $cr->role_id );
					if (! isset ( $actorMap [$rid] ))
						$actorMap [$rid] = $cr;
				}
				unset ( $cr );
			}
			$loopstr = $ar [2] [$m];
			$total = '';
			$i = 1;
			$n = 0;
			foreach ( $roles as $rr ) {
				$rid = intval ( $rr->id );
				$actor = isset ( $actorMap [$rid] ) ? $actorMap [$rid] : null;
				$item = $loopstr;
				preg_match_all ( $fieldRule, $item, $fm );
				$fcount = count ( $fm [1] );
				for($fk = 0; $fk < $fcount; $fk ++) {
					$full = $fm [0] [$fk];
					$fa = $this->getVModuleFieldAttr ( $fm [1] [$fk] );
					switch ($fa ['name']) {
						case 'i' :
							$val = $i;
							break;
						case 'n' :
							$val = $n;
							break;
						case 'id' :
							$val = $rid;
							break;
						case 'name' :
							$val = $this->vmodText ( $rr->r_name, $fa ['len'] );
							break;
						case 'intro' :
							$val = $this->vmodText ( $rr->r_intro, $fa ['len'], $fa ['len'] <= 0 );
							break;
						case 'sort' :
							$val = intval ( $rr->r_sort );
							break;
						case 'actor' :
							$val = $actor ? $this->vmodText ( $actor->name, $fa ['len'] ) : '';
							break;
						case 'actorid' :
							$val = $actor ? intval ( $actor->c_id ) : 0;
							break;
						case 'pic' :
							$val = $actor ? $this->vmodPicUrl ( $actor->pic ) : '';
							break;
						case 'sex' :
							$val = $actor ? $this->vmodSexText ( $actor->sex ) : '';
							break;
						case 'sexid' :
							$val = $actor ? intval ( $actor->sex ) : 0;
							break;
						case 'ename' :
							$val = $actor ? $this->vmodText ( $actor->ename, $fa ['len'] ) : '';
							break;
						case 'area' :
							$val = $actor ? $this->vmodText ( $actor->area, $fa ['len'] ) : '';
							break;
						case 'birthday' :
							$val = $actor ? $this->vmodText ( $actor->birthday, $fa ['len'] ) : '';
							break;
						case 'actorintro' :
							$val = $actor ? $this->vmodText ( $actor->intro, $fa ['len'], $fa ['len'] <= 0 ) : '';
							break;
						case 'actorlink' :
							$val = $actor ? htmlspecialchars ( $this->vmodActorLink ( $actor->name ), ENT_QUOTES ) : '';
							break;
						default :
							continue 2;
					}
					$item = str_replace ( $full, $val, $item );
				}
				$total .= $item;
				$i ++;
				$n ++;
			}
			$content = str_replace ( $ar [0] [$m], $total, $content );
		}
		return $content;
	}

	/**
	 * {playpage:castlist} 演员表：演员 -> 角色
	 */
	function parseCastList($content, $row = array()) {
		if (strpos ( $content, '{playpage:castlist' ) === false)
			return $content;
		$labelRule = buildregx ( "{playpage:castlist(.*?)}(.*?){/playpage:castlist}", "is" );
		$vid = $this->getVModuleVid ( $row );
		if ($vid <= 0)
			return preg_replace ( $labelRule, '', $content );
		preg_match_all ( $labelRule, $content, $ar );
		$arlen = count ( $ar [1] );
		$fieldRule = buildregx ( "\[castlist:(.*?)\]", "is" );
		for($m = 0; $m < $arlen; $m ++) {
			$attr = $this->parseAttr ( trim ( preg_replace ( "/[\r\n\t\f ]+/", " ", $ar [1] [$m] ) ) );
			$num = isset ( $attr ['num'] ) ? intval ( $attr ['num'] ) : 50;
			if ($num < 1)
				$num = 50;
			if ($num > 200)
				$num = 200;
			$ctype = isset ( $attr ['type'] ) ? intval ( $attr ['type'] ) : 1;
			if ($ctype != 1 && $ctype != 2)
				$ctype = 1;
			$order = 'c.cast_sort ASC,c.id ASC';
			if (isset ( $attr ['order'] ) && strtolower ( trim ( $attr ['order'] ) ) === 'addtime')
				$order = 'c.addtime DESC,c.id DESC';
			$loopstr = $ar [2] [$m];
			$total = '';
			$i = 1;
			$n = 0;
			$csql = "select c.id,c.role_id,c.role_name,c.cast_type,c.cast_sort,c.c_id,cr.name,cr.sex,cr.pic,cr.ename,cr.area,cr.birthday,cr.intro,r.r_name as master_role_name,r.r_intro as role_intro from `sea_v_cast` c left join `sea_credits` cr on cr.id=c.c_id left join `sea_v_role` r on r.id=c.role_id where c.v_id=$vid and c.cast_type=$ctype order by $order limit $num";
			$this->dsql->SetQuery ( $csql );
			$this->dsql->Execute ( "vmod_cast" );
			while ( $cr = $this->dsql->GetObject ( "vmod_cast" ) ) {
				$item = $loopstr;
				preg_match_all ( $fieldRule, $item, $fm );
				$fcount = count ( $fm [1] );
				for($fk = 0; $fk < $fcount; $fk ++) {
					$full = $fm [0] [$fk];
					$fa = $this->getVModuleFieldAttr ( $fm [1] [$fk] );
					switch ($fa ['name']) {
						case 'i' :
							$val = $i;
							break;
						case 'n' :
							$val = $n;
							break;
						case 'id' :
							$val = intval ( $cr->id );
							break;
						case 'actor' :
							$val = $this->vmodText ( $cr->name, $fa ['len'] );
							break;
						case 'actorid' :
							$val = intval ( $cr->c_id );
							break;
						case 'pic' :
							$val = $this->vmodPicUrl ( $cr->pic );
							break;
						case 'sex' :
							$val = $this->vmodSexText ( $cr->sex );
							break;
						case 'sexid' :
							$val = intval ( $cr->sex );
							break;
						case 'ename' :
							$val = $this->vmodText ( $cr->ename, $fa ['len'] );
							break;
						case 'area' :
							$val = $this->vmodText ( $cr->area, $fa ['len'] );
							break;
						case 'birthday' :
							$val = $this->vmodText ( $cr->birthday, $fa ['len'] );
							break;
						case 'actorintro' :
							$val = $this->vmodText ( $cr->intro, $fa ['len'], $fa ['len'] <= 0 );
							break;
						case 'actorlink' :
							$val = htmlspecialchars ( $this->vmodActorLink ( $cr->name ), ENT_QUOTES );
							break;
						case 'role' :
							$roleName = trim ( (string) $cr->master_role_name ) !== '' ? $cr->master_role_name : $cr->role_name;
							$val = $this->vmodText ( $roleName, $fa ['len'] );
							break;
						case 'roleid' :
							$val = intval ( $cr->role_id );
							break;
						case 'roleintro' :
							$val = $this->vmodText ( $cr->role_intro, $fa ['len'], $fa ['len'] <= 0 );
							break;
						case 'type' :
							$val = intval ( $cr->cast_type ) === 2 ? '导演' : '演员';
							break;
						case 'typeid' :
							$val = intval ( $cr->cast_type );
							break;
						case 'sort' :
							$val = intval ( $cr->cast_sort );
							break;
						default :
							continue 2;
					}
					$item = str_replace ( $full, $val, $item );
				}
				$total .= $item;
				$i ++;
				$n ++;
			}
			unset ( $cr );
			$content = str_replace ( $ar [0] [$m], $total, $content );
		}
		return $content;
	}

	/**
	 * 播放页本集剧情：查询当前集后输出
	 */
	function parseCurrentEpisode($content, $row = array(), $episodeIndex = -1) {
		if (strpos ( $content, '{playpage:episodeplot' ) === false && strpos ( $content, '{playpage:episodetitle' ) === false && strpos ( $content, '{playpage:episodenum}' ) === false)
			return $content;
		$num = intval ( $episodeIndex ) + 1;
		$title = '';
		$plot = '';
		$vid = $this->getVModuleVid ( $row );
		if ($vid > 0 && $num > 0) {
			$er = $this->dsql->GetOne ( "select e_title,e_plot from `sea_v_episode` where v_id=$vid and e_num=$num and e_state=1 limit 1" );
			if (is_array ( $er )) {
				$title = $er ['e_title'];
				$plot = $er ['e_plot'];
			}
		}
		return $this->parseCurrentEpisodeText ( $content, $num > 0 ? $num : 0, $title, $plot );
	}

	/**
	 * 本集剧情文本替换（静态生成逐集调用）
	 */
	function parseCurrentEpisodeText($content, $num, $title, $plot) {
		$plotRule = buildregx ( "{playpage:episodeplot(.*?)}", "is" );
		preg_match_all ( $plotRule, $content, $pm );
		$plen = count ( $pm [1] );
		for($p = 0; $p < $plen; $p ++) {
			$fa = $this->getVModuleFieldAttr ( $pm [1] [$p] );
			$val = $this->vmodText ( $plot, $fa ['len'], $fa ['len'] <= 0 );
			$content = str_replace ( $pm [0] [$p], $val, $content );
		}
		$titleRule = buildregx ( "{playpage:episodetitle(.*?)}", "is" );
		preg_match_all ( $titleRule, $content, $tm );
		$tlen = count ( $tm [1] );
		for($t = 0; $t < $tlen; $t ++) {
			$fa = $this->getVModuleFieldAttr ( $tm [1] [$t] );
			$val = $this->vmodText ( $title, $fa ['len'] );
			$content = str_replace ( $tm [0] [$t], $val, $content );
		}
		$content = str_replace ( "{playpage:episodenum}", intval ( $num ) > 0 ? intval ( $num ) : '', $content );
		return $content;
	}

	function parseGbookList($content) {
		if (strpos ( $content, '{seacms:gbooklist' ) === false) {
			return $content;
		}
		global $cfg_issqlcache, $cfg_runmode, $cfg_feedbackstart;
		$labelRule = buildregx ( "{seacms:gbooklist(.*?)}(.*?){/seacms:gbooklist}", "is" );
		preg_match_all ( $labelRule, $content, $ar );
		$arlen = count ( $ar [1] );
		if ($cfg_feedbackstart == '0') {
			$content = str_replace ( $ar [0], "", $content );
			return preg_replace ( "/\[gbooklist:pagenumber(.*?)\]/is", "", $content );
		}
		$labelRuleField = buildregx ( "\[gbooklist:(.*?)\]", "is" );
		for($m = 0; $m < $arlen; $m ++) {
			$attrStr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $ar [1] [$m] ) );
			$loopstrGbook = $ar [2] [$m];
			$attrDictionary = $this->parseAttr ( $attrStr );
			$vnum = empty ( $attrDictionary ["num"] ) ? 10 : intval ( $attrDictionary ["num"] );
			if ($vnum < 1)
				$vnum = 10;
			if ($vnum > 100)
				$vnum = 100;
			$vstart = empty ( $attrDictionary ["start"] ) ? 0 : intval ( $attrDictionary ["start"] ) - 1;
			if ($vstart < 0)
				$vstart = 0;
			$vorder = empty ( $attrDictionary ["order"] ) ? "id" : trim ( $attrDictionary ["order"] );
			$vuid = isset ( $attrDictionary ["uid"] ) ? intval ( $attrDictionary ["uid"] ) : 0;
			$vusername = isset ( $attrDictionary ["username"] ) ? trim ( $attrDictionary ["username"] ) : "";
			$vtime = isset ( $attrDictionary ["time"] ) ? trim ( $attrDictionary ["time"] ) : "";
			$vpage = isset ( $attrDictionary ["page"] ) ? intval ( $attrDictionary ["page"] ) : 0;
			$vpagesize = isset ( $attrDictionary ["pagesize"] ) ? intval ( $attrDictionary ["pagesize"] ) : 12;
			unset ( $attrDictionary );
			if ($vpage > 0) {
				if (isset ( $_GET ['page'] ) && intval ( $_GET ['page'] ) > 0)
					$vpage = intval ( $_GET ['page'] );
				if ($vpagesize < 1)
					$vpagesize = 12;
				if ($vpagesize > 100)
					$vpagesize = 100;
				$vnum = $vpagesize;
				$vstart = ($vpage - 1) * $vpagesize;
			}
			$orderStr = " order by g.id desc";
			switch (strtolower ( $vorder )) {
				case "idasc" :
					$orderStr = " order by g.id asc";
					break;
				case "time" :
				case "timedesc" :
					$orderStr = " order by g.dtime desc";
					break;
				case "timeasc" :
					$orderStr = " order by g.dtime asc";
					break;
				case "random" :
					$orderStr = " order by rand()";
					break;
				case "id" :
				case "iddesc" :
				default :
					$orderStr = " order by g.id desc";
			}
			$whereStr = " where g.ischeck=1";
			if ($vuid > 0)
				$whereStr .= " and g.uid=" . $vuid;
			if ($vusername !== "")
				$whereStr .= " and g.uname='" . addslashes ( $vusername ) . "'";
			switch (trim ( $vtime )) {
				case "day" :
					$ntime = gmmktime ( 0, 0, 0, gmdate ( 'm' ), gmdate ( 'd' ), gmdate ( 'Y' ) );
					$whereStr .= " and g.dtime>" . ($ntime - 86400);
					break;
				case "week" :
					$ntime = gmmktime ( 0, 0, 0, gmdate ( 'm' ), gmdate ( 'd' ), gmdate ( 'Y' ) );
					$whereStr .= " and g.dtime>" . ($ntime - 7 * 86400);
					break;
				case "month" :
					$ntime = gmmktime ( 0, 0, 0, gmdate ( 'm' ), gmdate ( 'd' ), gmdate ( 'Y' ) );
					$whereStr .= " and g.dtime>" . ($ntime - 30 * 86400);
					break;
			}
			preg_match_all ( $labelRuleField, $loopstrGbook, $lar );
			$matchfieldarr = $lar [1];
			$matchfieldstrarr = $lar [0];
			$usedTags = array ();
			foreach ( $matchfieldarr as $fieldScanStr ) {
				$fieldScanStr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $fieldScanStr ) );
				$fieldScanArr = explode ( " ", $fieldScanStr );
				$usedTags [] = strtolower ( $fieldScanArr [0] );
			}
			$usedTags = array_unique ( $usedTags );
			$needMember = count ( array_intersect ( $usedTags, array ( 'avatar', 'nickname', 'ulevel' ) ) ) > 0;
			$selectArr = array ( 'g.id', 'g.uid', 'g.title', 'g.mid', 'g.posttime', 'g.uname', 'g.msg', 'g.ip', 'g.dtime', 'g.ischeck' );
			$joinStr = "";
			if ($needMember) {
				$selectArr [] = 'mb.pic as m_pic';
				$selectArr [] = 'mb.gid as m_gid';
				$joinStr .= " left join `sea_member` mb on mb.id=g.uid ";
			}
			$sql = "select " . implode ( ",", $selectArr ) . " from `sea_guestbook` g " . $joinStr . $whereStr . $orderStr . " limit $vstart,$vnum";
			$totalPage = 0;
			$totalResult = 0;
			if ($vpage > 0) {
				$countRow = $this->dsql->GetOne ( "select count(*) as dd from `sea_guestbook` g" . $whereStr );
				if (is_array ( $countRow ))
					$totalResult = intval ( $countRow ['dd'] );
				$totalPage = $vpagesize > 0 ? ceil ( $totalResult / $vpagesize ) : 0;
			}
			if ($cfg_issqlcache || $cfg_runmode == '0') {
				$mycachefile = md5 ( 'gbooklist' . $sql );
				setCache ( $mycachefile, $sql );
				$rows = getCache ( $mycachefile );
				if (! is_array ( $rows ))
					$rows = array ();
			} else {
				$rows = array ();
				$this->dsql->SetQuery ( $sql );
				$this->dsql->Execute ( 'gbooklist' );
				while ( $rowr = $this->dsql->GetObject ( 'gbooklist' ) ) {
					$rows [] = $rowr;
				}
				unset ( $rowr );
			}
			$loopstrTotal = "";
			$i = $vstart + 1;
			$n = 1;
			foreach ( $rows as $row ) {
				$loopstrGbookNew = $loopstrGbook;
				foreach ( $matchfieldarr as $f => $matchfieldstr ) {
					$matchfieldvalue = $matchfieldstrarr [$f];
					$matchfieldstr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $matchfieldstr ) );
					if (strpos ( $matchfieldstr, " " ) > 0) {
						$fieldtemparr = explode ( " ", $matchfieldstr );
						$fieldName = strtolower ( $fieldtemparr [0] );
						$fieldAttr = $fieldtemparr [1];
					} else {
						$fieldName = strtolower ( $matchfieldstr );
						$fieldAttr = "";
					}
					$fieldAttrVal = "";
					if ($fieldAttr != "") {
						$fieldAttrArr = explode ( chr ( 61 ), $fieldAttr );
						$fieldAttrVal = isset ( $fieldAttrArr [1] ) ? $fieldAttrArr [1] : "";
					}
					switch ( trim ( $fieldName ) ) {
						case "i" :
							$loopstrGbookNew = str_replace ( $matchfieldvalue, $i, $loopstrGbookNew );
							break;
						case "n" :
							$loopstrGbookNew = str_replace ( $matchfieldvalue, $n, $loopstrGbookNew );
							break;
						case "id" :
							$loopstrGbookNew = str_replace ( $matchfieldvalue, $row->id, $loopstrGbookNew );
							break;
						case "uid" :
							$loopstrGbookNew = str_replace ( $matchfieldvalue, $row->uid, $loopstrGbookNew );
							break;
						case "mid" :
							$loopstrGbookNew = str_replace ( $matchfieldvalue, $row->mid, $loopstrGbookNew );
							break;
						case "ischeck" :
							$loopstrGbookNew = str_replace ( $matchfieldvalue, $row->ischeck, $loopstrGbookNew );
							break;
						case "uname" :
							$g_val = str_replace(array('{','}'),array('&#123;','&#125;'),stripslashes ( $row->uname ));
							if ($fieldAttrVal != "" && strlen ( $g_val ) > intval ( $fieldAttrVal ))
								$g_val = trimmed_title ( $g_val, intval ( $fieldAttrVal ) );
							$loopstrGbookNew = str_replace ( $matchfieldvalue, $g_val, $loopstrGbookNew );
							break;
						case "title" :
							$g_val = str_replace(array('{','}'),array('&#123;','&#125;'),stripslashes ( $row->title ));
							if ($fieldAttrVal != "" && strlen ( $g_val ) > intval ( $fieldAttrVal ))
								$g_val = trimmed_title ( $g_val, intval ( $fieldAttrVal ) );
							$loopstrGbookNew = str_replace ( $matchfieldvalue, $g_val, $loopstrGbookNew );
							break;
						case "msg" :
							$g_val = str_replace(array('{','}'),array('&#123;','&#125;'),stripslashes ( $row->msg ));
							if ($fieldAttrVal != "" && strlen ( $g_val ) > intval ( $fieldAttrVal ))
								$g_val = trimmed_title ( $g_val, intval ( $fieldAttrVal ) );
							$loopstrGbookNew = str_replace ( $matchfieldvalue, showFace ( $g_val ), $loopstrGbookNew );
							break;
						case "time" :
							$timestyle = $fieldAttrVal == "" ? "m-d" : $fieldAttrVal;
							switch ( trim ( $timestyle ) ) {
								case "yyyy-mm-dd" :
									$timeStr = MyDate ( "Y-m-d", $row->dtime );
									break;
								case "yy-mm-dd" :
									$timeStr = MyDate ( "y-m-d", $row->dtime );
									break;
								case "yyyy-m-d" :
									$timeStr = MyDate ( "Y-n-j", $row->dtime );
									break;
								case "mm-dd" :
								default :
									$timeStr = MyDate ( "m-d", $row->dtime );
							}
							$loopstrGbookNew = str_replace ( $matchfieldvalue, $timeStr, $loopstrGbookNew );
							break;
						case "posttime" :
							$timestyle = $fieldAttrVal == "" ? "m-d" : $fieldAttrVal;
							$postTime = isset ( $row->posttime ) ? intval ( $row->posttime ) : 0;
							if ($postTime <= 0) {
								$timeStr = "";
							} else {
								switch ( trim ( $timestyle ) ) {
									case "yyyy-mm-dd" :
										$timeStr = MyDate ( "Y-m-d", $postTime );
										break;
									case "yy-mm-dd" :
										$timeStr = MyDate ( "y-m-d", $postTime );
										break;
									case "yyyy-m-d" :
										$timeStr = MyDate ( "Y-n-j", $postTime );
										break;
									case "mm-dd" :
									default :
										$timeStr = MyDate ( "m-d", $postTime );
								}
							}
							$loopstrGbookNew = str_replace ( $matchfieldvalue, $timeStr, $loopstrGbookNew );
							break;
						case "ip" :
							$loopstrGbookNew = str_replace ( $matchfieldvalue, preg_replace ( '/((?:\d+\.){3})\d+/', "\\1*", $row->ip ), $loopstrGbookNew );
							break;
						case "avatar" :
							$g_face = isset ( $row->m_pic ) ? trim ( $row->m_pic ) : "";
							if ($g_face == "")
								$g_face = "uploads/user/a.png";
							if (strpos ( ' ' . $g_face, '://' ) === false)
								$g_face = '/' . $GLOBALS ['cfg_cmspath'] . ltrim ( $g_face, '/' );
							$g_face = seacms_tpl_escape ( $g_face );
							$loopstrGbookNew = str_replace ( $matchfieldvalue, $g_face, $loopstrGbookNew );
							break;
						case "nickname" :
							$g_nick = (string) $row->uname;
							if ($fieldAttrVal != "" && strlen ( $g_nick ) > intval ( $fieldAttrVal ))
								$g_nick = trimmed_title ( $g_nick, intval ( $fieldAttrVal ) );
							$g_nick = seacms_tpl_escape ( $g_nick );
							$loopstrGbookNew = str_replace ( $matchfieldvalue, $g_nick, $loopstrGbookNew );
							break;
						case "ulevel" :
							$loopstrGbookNew = str_replace ( $matchfieldvalue, isset ( $row->m_gid ) ? $row->m_gid : "", $loopstrGbookNew );
							break;
					}
				}
				$i = $i + 1;
				$n = $n + 1;
				$loopstrTotal = $loopstrTotal . $loopstrGbookNew;
			}
			unset ( $rows );
			$content = str_replace ( $ar [0] [$m], $loopstrTotal, $content );
			$labelRulePage = buildregx ( "\[gbooklist:pagenumber(.*?)\]", "is" );
			preg_match_all ( $labelRulePage, $content, $plar );
			$plarlen = count ( $plar [1] );
			for($p = 0; $p < $plarlen; $p ++) {
				if ($vpage > 0 && $totalPage > 0) {
					$plenAttr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $plar [1] [$p] ) );
					$plenArr = explode ( chr ( 61 ), $plenAttr );
					$plen = $plenAttr == "" ? 10 : intval ( $plenArr [1] );
					if ($plen < 1)
						$plen = 10;
					$baseUrl = isset ( $_SERVER ['REQUEST_URI'] ) ? $_SERVER ['REQUEST_URI'] : '';
					$baseUrl = preg_replace ( '/([?&])page=\d+&?/', '$1', $baseUrl );
					$baseUrl = rtrim ( $baseUrl, '?&' );
					$sep = strpos ( $baseUrl, '?' ) === false ? '?' : '&';
					$baseUrl = htmlspecialchars ( $baseUrl, ENT_QUOTES );
					$startPage = max ( 1, $vpage - intval ( $plen / 2 ) );
					$endPage = min ( $totalPage, $startPage + $plen - 1 );
					$startPage = max ( 1, $endPage - $plen + 1 );
					$pageStr = "";
					if ($vpage > 1)
						$pageStr .= '<a href="' . $baseUrl . $sep . 'page=' . ($vpage - 1) . '">上一页</a>';
					for($pp = $startPage; $pp <= $endPage; $pp ++) {
						if ($pp == $vpage)
							$pageStr .= '<span class="current">' . $pp . '</span>';
						else
							$pageStr .= '<a href="' . $baseUrl . $sep . 'page=' . $pp . '">' . $pp . '</a>';
					}
					if ($vpage < $totalPage)
						$pageStr .= '<a href="' . $baseUrl . $sep . 'page=' . ($vpage + 1) . '">下一页</a>';
					$content = str_replace ( $plar [0] [$p], $pageStr, $content );
				} else {
					$content = str_replace ( $plar [0] [$p], "", $content );
				}
			}
		}
		return $content;
	}
	function parseHistory($content) {
		$content = str_replace ( "{seacms:showhistory}", "<a href=\"javascript:void(0)\" onclick=\"\$MH.showHistory(1);\">我的观看历史</a>", $content );
		if (strpos ( $content, '{seacms:maxhistory' ) === false) {
			return $content;
		} else {
			$y = getSubStrByFromAndEnd_en ( $content, "{seacms:maxhistory", "}", "" );
			$q = $this->parseAttr ( $y );
			$w = $q ['width'];
			$h = $q ['height'];
			$i = $q ['num'];
			$c = $q ['style'];
			unset ( $q );
			if (empty ( $w ))
				$w = 960;
			if (empty ( $h ))
				$h = 170;
			if (empty ( $i ))
				$i = 10;
			$content = str_replace ( "{seacms:maxhistory" . $y . "}", "<script type=\"text/javascript\" src=\"/" . $GLOBALS ['cfg_cmspath'] . "js/history.js\"></script><script type=\"text/javascript\">\$MH.limit=" . $i . ";\$MH.WriteHistoryBox(" . $w . "," . $h . ",'" . $c . "');\$MH.recordHistory({name:'{playpage:name}',link:'{playpage:url}',pic:'{playpage:pic}'})</script>", $content );
			return $content;
		}
		return $content;
	}
	function parseNewsPageSpecial($content) {
		if (strpos ( $content, '{news:mark' ) > 0) {
			$y = getSubStrByFromAndEnd_en ( $content, "{news:mark", "}", "" );
			$q = $this->parseAttr ( $y );
			$l = $q ['len'];
			
			$c = $q ['style'];
			$l = empty ( $l ) ? 5 : $l;
			$c = (empty ( $c ) || $c == 'radio') ? 0 : 1;
			$content = str_replace ( "{news:mark" . $y . "}", "<script type=\"text/javascript\">markNews({news:id},0,0,0," . $l . "," . $c . ");markNews2({news:id}," . $c . "," . $l . ");</script>", $content );
		}
		$content = str_replace ( "{news:digg}", "<span id=\"digg_num\">{news:diggnum}</span><a href=\"javascript:void(0)\" onclick=\"diggNews({news:id},'digg_num')\">顶一下</a>", $content );
		$content = str_replace ( "{news:tread}", "<span id=\"tread_num\">{news:treadnum}</span><a href=\"javascript:void(0)\" onclick=\"treadNews({news:id},'tread_num')\">踩一下</a>", $content );
		$content = str_replace ( "{news:commentenabled}", ((string)($GLOBALS ['cfg_gbookstart'] ?? '1') !== '0') ? '1' : '0', $content );
		$content = str_replace ( "{news:comment}", "<div  id=\"comment_list\">评论加载中..</div><script>viewComment(\"/" . $GLOBALS ['cfg_cmspath'] . "comment.php?id={news:id}&type=1\",\"\")</script>", $content );
		$content = str_replace ( "{news:hit}", "<span id=\"hit\">加载中</span><script type='text/javascript'>getNewsHit('{news:id}')</script>", $content );
		return $content;
	}
	function paresPreNextNews($content, $dataId, $typeFlag, $vtype) {
		$preNextLabel = "{news:prenext}";
		if (strpos ( $content, $preNextLabel ) === false) {
			return $content;
		} else {
			$rown = $this->dsql->GetOne ( "select n_id as nextid ,n_title as nextname from sea_news where tid='$vtype' and n_id<" . $dataId . " order by n_id desc" );
			if (is_array ( $rown )) {
				$nextid = $rown ["nextid"];
				$nextname = $rown ["nextname"];
			} else {
				$nextid = 0;
			}
			$rowl = $this->dsql->GetOne ( "select n_id as lastid ,n_title as lastname from sea_news where tid='$vtype' and n_id>" . $dataId . " order by n_id asc" );
			if (is_array ( $rowl )) {
				$lastid = $rowl ["lastid"];
				$lastname = $rowl ["lastname"];
			} else {
				$lastid = 0;
			}
			if ($lastid == 0)
				$mystr = "<span>上一篇:没有了</span> ";
			else
				$mystr = "<span>上一篇:<a href=" . getArticleLink ( $vtype, $lastid, '' ) . ">" . $lastname . "</a></span> ";
			if ($nextid == 0)
				$mystr .= "<span>下一篇:没有了</span>";
			else
				$mystr .= "<span>下一篇:<a href=" . getArticleLink ( $vtype, $nextid, '' ) . ">" . $nextname . "</a></span>";
			$content = str_replace ( $preNextLabel, $mystr, $content );
			return $content;
		}
	}

	function paresPreNews($content, $dataId, $typeFlag, $vtype) {
		$preNextLabel = "{news:pre}";
		if (strpos ( $content, $preNextLabel ) === false) {
			return $content;
		} else {
			$rown = $this->dsql->GetOne ( "select n_id as nextid ,n_title as nextname from sea_news where tid='$vtype' and n_id<" . $dataId . " order by n_id desc" );
			if (is_array ( $rown )) {
				$nextid = $rown ["nextid"];
				$nextname = $rown ["nextname"];
			} else {
				$nextid = 0;
			}
			$rowl = $this->dsql->GetOne ( "select n_id as lastid ,n_title as lastname from sea_news where tid='$vtype' and n_id>" . $dataId . " order by n_id asc" );
			if (is_array ( $rowl )) {
				$lastid = $rowl ["lastid"];
				$lastname = $rowl ["lastname"];
			} else {
				$lastid = 0;
			}
			if ($lastid == 0)
				$mystr = "<span>上一篇:没有了</span> ";
			else
				$mystr = "<span>上一篇:<a href=" . getArticleLink ( $vtype, $lastid, '' ) . ">" . $lastname . "</a></span> ";
			
			$content = str_replace ( $preNextLabel, $mystr, $content );
			return $content;
		}
	}
	
	function paresNextNews($content, $dataId, $typeFlag, $vtype) {
		$preNextLabel = "{news:next}";
		if (strpos ( $content, $preNextLabel ) === false) {
			return $content;
		} else {
			$rown = $this->dsql->GetOne ( "select n_id as nextid ,n_title as nextname from sea_news where tid='$vtype' and n_id<" . $dataId . " order by n_id desc" );
			if (is_array ( $rown )) {
				$nextid = $rown ["nextid"];
				$nextname = $rown ["nextname"];
			} else {
				$nextid = 0;
			}
			$rowl = $this->dsql->GetOne ( "select n_id as lastid ,n_title as lastname from sea_news where tid='$vtype' and n_id>" . $dataId . " order by n_id asc" );
			if (is_array ( $rowl )) {
				$lastid = $rowl ["lastid"];
				$lastname = $rowl ["lastname"];
			} else {
				$lastid = 0;
			}
			if ($nextid == 0)
				$mystr .= "<span>下一篇:没有了</span>";
			else
				$mystr .= "<span>下一篇:<a href=" . getArticleLink ( $vtype, $nextid, '' ) . ">" . $nextname . "</a></span>";
			$content = str_replace ( $preNextLabel, $mystr, $content );
			return $content;
		}
	}
	
	function parseNews($content, $title, $color, $txt, $addtime) {
		$labelRule = buildregx ( "{news:([\s\S]+?)}", "is" );
		preg_match_all ( $labelRule, $content, $matches );
		$mtlen = count ( $matches [1] );
		for($m = 0; $m < $mtlen; $m ++) {
			$matchfieldvalue = $matches [0] [$m];
			$attrStr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $matches [1] [$m] ) );
			if (strpos ( $attrStr, " " ) > 0) {
				$fieldtemparr = explode ( " ", $attrStr );
				$fieldName = $fieldtemparr [0];
				$fieldAttr = $fieldtemparr [1];
			} else {
				$fieldName = $attrStr;
				$fieldAttr = "";
			}
			switch (trim ( $fieldName )) {
				case "title" :
					$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
					$titlelen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
					$title = ! empty ( $titlelen ) && strlen ( $title ) > $titlelen ? trimmed_title ( $title, $titlelen ) : $title;
					$content = str_replace ( $matchfieldvalue, $title, $content );
					break;
				case "colortitle" :
					$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
					$titlelen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
					$title = ! empty ( $titlelen ) && strlen ( $title ) > $titlelen ? trimmed_title ( $title, $titlelen ) : $title;
					if (! empty ( $color ))
						$title = "<font color='" . $color . "'>" . $title . "</font>";
					$content = str_replace ( $matchfieldvalue, $title, $content );
					break;
				case "content" :
					$txt = Html2Text ( $txt );
					$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
					$txtlen = empty ( $fieldAttr ) ? 200 : intval ( $fieldAttrarr [1] );
					$txt = ! empty ( $txtlen ) && strlen ( $txt ) > $txtlen ? trimmed_title ( $txt, $txtlen ) : $txt;
					$content = str_replace ( $matchfieldvalue, $txt, $content );
					break;
				case "addtime" :
				case "time" :
					$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
					$timestyle = empty ( $fieldAttr ) ? "m-d" : $fieldAttrarr [1];
					switch (trim ( $timestyle )) {
						case "yyyy-mm-dd" :
							$content = str_replace ( $matchfieldvalue, MyDate ( "Y-m-d", $addtime ), $content );
							break;
						case "yy-mm-dd" :
							$content = str_replace ( $matchfieldvalue, MyDate ( "y-m-d", $addtime ), $content );
							break;
						case "yyyy-m-d" :
							$content = str_replace ( $matchfieldvalue, MyDate ( "Y-n-j", $addtime ), $content );
							break;
						case "mm-dd" :
						default :
							$content = str_replace ( $matchfieldvalue, MyDate ( "m-d", $addtime ), $content );
							break;
					}
					break;
			}
		}
		return $content;
	}
	function paresVideoInNews($content) {
		global $cfg_playaddr_enc, $dsql;
		if (strpos ( $content, '{news:video' ) === false) {
			return $content;
		} else {
			$labelRule = buildregx ( "{news:video([\s\S]+?)}", "is" );
			preg_match_all ( $labelRule, $content, $matches );
			$matchfieldvalue = $matches [0] [0];
			$attrStr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $matches [1] [0] ) );
			$attrDictionary = $this->parseAttr ( $attrStr );
			$vid = empty ( $attrDictionary ["vid"] ) ? '' : $attrDictionary ["vid"];
			if (empty ( $vid ))
				return $content;
			$vidArr = explode ( ',', $vid );
			$row = $dsql->GetOne ( "select body as v_playdata from sea_playdata where v_id=" . $vidArr [0] );
			if ($cfg_playaddr_enc == 'escape') {
				$row=is_array($row)?$row:array(); $content = str_replace ( $matchfieldvalue, "<script>var VideoInfoList=unescape(\"" . escape ( $row ['v_playdata'] ) . "\");var paras='" . $vid . "'.split(',');_lOlOl10l(paras[2],paras[1])</script>", $content );
			} elseif ($cfg_playaddr_enc == 'base64') {
				$content = str_replace ( $matchfieldvalue, "<script>var VideoInfoList=base64decode(\"" . base64_encode ( $row ['v_playdata'] ) . "\");var paras='" . $vid . "'.split(',');_lOlOl10l(paras[2],paras[1])</script>", $content );
			} else {
				$content = str_replace ( $matchfieldvalue, "<script>var VideoInfoList=\"" . $row ['v_playdata'] . "\";var paras='" . $vid . "'.split(',');_lOlOl10l(paras[2],paras[1])</script>", $content );
			}
		}
		return $content;
	}
	function parseCustomList($pSize, $order, $lang, $type, $maxpage, $time, $area, $year, $letter, $commend, $state, $jq, $content, $typeId, $currentPage, $TotalPage, $TotalResult, $pageListType, $currentTypeId = -444) {
		global $cfg_issqlcache;
		$attrDictionary = array ();
		$labelRule = buildregx ( "{seacms:" . $pageListType . "list(.*?)}(.*?){/seacms:" . $pageListType . "list}", "is" );
		$labelRuleField = "\[" . $pageListType . "list:(.*?)\]";
		$labelRulePagelist = "\[" . $pageListType . "list:pagenumber(.*?)\]";
		if (strpos ( $content, "[" . $pageListType . "list:des" ) > 0) {
			$field_des = "c.body as v_content";
			$left_des = " left join `sea_content` c on c.v_id=m.v_id ";
		} else {
			$field_des = 0;
			$left_des = "";
		}
		if (strpos ( $content, "[" . $pageListType . "list:from" ) > 0) {
			$field_playdata = "p.body as v_playdata";
			$left_playdata = " left join `sea_playdata` p on p.v_id=m.v_id ";
		} else {
			$field_playdata = 0;
			$left_playdata = "";
		}
		$whereStr = " where v_recycled=0";
		if (! empty ( $type ))
			$whereStr .= " and m.tid in ($type)";
		if (! empty ( $year ))
			$whereStr .= " and m.v_publishyear='$year'";
		if (! empty ( $letter ))
			$whereStr .= " and m.v_letter='$letter'";
		if (! empty ( $area ))
			$whereStr .= " and m.v_publisharea='$area'";
		if (! empty ( $lang ))
			$whereStr .= " and m.v_lang='$lang'";
		if (! empty ( $jq ))
			$whereStr .= " and m.v_jq like '%$jq%'";
		preg_match_all ( $labelRule, $content, $ar );
		$arlen = count ( $ar [1] );
		for($m = 0; $m < $arlen; $m ++) {
			$attrStr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $ar [1] [$m] ) );
			$loopstrChannel = $ar [2] [$m];
			$attrDictionary = $this->parseAttr ( $attrStr );
			$vsize = empty ( $attrDictionary ["size"] ) ? 12 : max ( 1, intval ( $attrDictionary ["size"] ) );
			$vorder = empty ( $attrDictionary ["order"] ) ? "time" : $attrDictionary ["order"];
			unset ( $attrDictionary );
			if (intval ( $currentPage ) > intval ( $TotalPage ))
				$currentPage = $TotalPage;
			$limitstart = ($currentPage - 1) * $vsize;
			if ($limitstart < 0)
				$limitstart = 0;
			switch ($order) {
				case "id" :
					$orderStr = " order by m.v_id desc";
					break;
				case "year" :
					$orderStr = " order by m.v_publishyear desc";
					break;
				case "hit" :
					$orderStr = " order by m.v_hit desc";
					break;
				case "dayhit" :
					$orderStr = " order by v_dayhit desc";
					break;
				case "weekhit" :
					$orderStr = " order by v_weekhit desc";
					break;
				case "monthhit" :
					$orderStr = " order by v_monthhit desc";
					break;
				case "time" :
					$orderStr = " order by m.v_addtime desc";
					break;
				case "name" :
					$orderStr = " order by m.v_name asc";
					break;
				case "digg" :
					$orderStr = " order by m.v_digg desc";
					break;
				case "hot" :
					$orderStr = " order by m.v_hit desc";
					break;
				case "score" :
					$orderStr = " order by m.v_score desc";
					break;
				case "douban" :
					$orderStr = " order by m.v_douban desc";
					break;
				case "mtime" :
					$orderStr = " order by m.v_mtime desc";
					break;
				case "imdb" :
					$orderStr = " order by m.v_imdb desc";
					break;
				case "letter" :
					$orderStr = " order by m.v_letter asc";
					break;
				// asc
				case "idasc" :
					$orderStr = " order by m.v_id asc";
					break;
				case "yearasc" :
					$orderStr = " order by m.v_publishyear asc";
					break;
				case "hitasc" :
					$orderStr = " order by m.v_hit asc";
					break;
				case "timeasc" :
					$orderStr = " order by m.v_addtime asc";
					break;
				case "diggasc" :
					$orderStr = " order by m.v_digg asc";
					break;
				case "hotasc" :
					$orderStr = " order by m.v_hit asc";
					break;
			}
			
			$sql = "select m.*," . $field_des . "," . $field_playdata . " from sea_data m " . $left_des . $left_playdata . $whereStr . " " . $orderStr . " limit $limitstart,$vsize";
			$labelRuleField = buildregx ( $labelRuleField, "is" );
			preg_match_all ( $labelRuleField, $content, $lar );
			$matchfieldarr = $lar [1];
			$matchfieldstrarr = $lar [0];
			$loopstrTotal = "";
			if ($TotalResult == 0) {
				$loopstrTotal = "暂无结果";
			} else {
				if ($cfg_issqlcache) {
					$mycachefile = md5 ( 'PageList' . $whereStr . $orderStr . $limitstart . $row );
					setCache ( $mycachefile, $sql );
					$rows = getCache ( $mycachefile );
				} else {
					$rows = array ();
					$this->dsql->SetQuery ( $sql );
					$this->dsql->Execute ( $pageListType . 'list' );
					while ( $rowr = $this->dsql->GetObject ( $pageListType . 'list' ) ) {
						$rows [] = $rowr;
					}
					unset ( $rowr );
				}
				$i = 1;
				foreach ( $rows as $row ) {
					$loopstrChannelNew = $loopstrChannel;
					foreach ( $matchfieldarr as $f => $matchfieldstr ) {
						$matchfieldvalue = $matchfieldstrarr [$f];
						$matchfieldstr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $matchfieldstr ) );
						if (strpos ( $matchfieldstr, " " ) > 0) {
							$fieldtemparr = explode ( " ", $matchfieldstr );
							$fieldName = $fieldtemparr [0];
							$fieldAttr = $fieldtemparr [1];
						} else {
							$fieldName = $matchfieldstr;
							$fieldAttr = "";
						}
						switch (trim ( $fieldName )) {
							case "i" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $i, $loopstrChannelNew );
								break;
							case "id" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_id, $loopstrChannelNew );
								break;
							case "typeid" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->tid, $loopstrChannelNew );
								break;
							case "typename" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, getTypeNameOnCache ( $row->tid ) . getExtraTypeName ( $row->v_extratype ), $loopstrChannelNew );
								break;
							case "linktypename" :
								$connector = "</a>";
								$loopstrChannelNew = str_replace ( $matchfieldvalue, "<a href=\"" . getChannelPagesLink ( $row->tid ) . "\">" . getTypeName ( $row->tid ) . $connector . getExtraTypeName ( $row->v_extratype, $connector ) . $connector, $loopstrChannelNew );
								break;
							case "typelink" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, getChannelPagesLink ( $row->tid ), $loopstrChannelNew );
								break;
							case "name" :
								$v_name = $row->v_name;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$namelen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_name = ! empty ( $namelen ) && strlen ( $v_name ) > $namelen ? trimmed_title ( $v_name, $namelen ) : $v_name;
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_name, $loopstrChannelNew );
								break;
							case "colorname" :
								$v_color = $row->v_color;
								$v_name = $row->v_name;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$colornamelen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_name = ! empty ( $colornamelen ) && strlen ( $v_name ) > $colornamelen ? trimmed_title ( $v_name, $colornamelen ) : $v_name;
								$v_name = $v_color ? "<font color=" . $v_color . ">" . $v_name . "</font>" : $v_name;
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_name, $loopstrChannelNew );
								break;
							case "note" :
								$v_note = $row->v_note;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$notelen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_note = ! empty ( $notelen ) && strlen ( $v_note ) > $notelen ? trimmed_title ( $v_note, $notelen ) : $v_note;
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_note, $loopstrChannelNew );
								break;
							case "link" :
								$sdate = date ( 'Y-n', $row->v_addtime );
								$loopstrChannelNew = str_replace ( $matchfieldvalue, getContentLink ( $row->tid, $row->v_id, "link", $sdate, $row->v_enname ), $loopstrChannelNew );
								break;
							case "pic" :
								$v_pic = $row->v_pic;
								
								if (! empty ( $v_pic )) {
									if (strpos ( ' ' . $v_pic, '://' ) > 0) {
										$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_pic, $loopstrChannelNew );
									} else {
										$loopstrChannelNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . ltrim ( $v_pic, '/' ), $loopstrChannelNew );
									}
								} else {
									$loopstrChannelNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . 'pic/nopic.gif', $loopstrChannelNew );
								}
								break;
							case "spic" :
								$v_spic = $row->v_spic;
								
								if (! empty ( $v_spic )) {
									if (strpos ( ' ' . $v_spic, '://' ) > 0) {
										$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_spic, $loopstrChannelNew );
									} else {
										$loopstrChannelNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . ltrim ( $v_spic, '/' ), $loopstrChannelNew );
									}
								} else {
									$loopstrChannelNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . 'pic/nopic.gif', $loopstrChannelNew );
								}
								break;
							case "gpic" :
								$v_gpic = $row->v_gpic;
								
								if (! empty ( $v_gpic )) {
									if (strpos ( ' ' . $v_gpic, '://' ) > 0) {
										$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_gpic, $loopstrChannelNew );
									} else {
										$loopstrChannelNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . ltrim ( $v_gpic, '/' ), $loopstrChannelNew );
									}
								} else {
									$loopstrChannelNew = str_replace ( $matchfieldvalue, '/' . $GLOBALS ['cfg_cmspath'] . 'pic/nopic.gif', $loopstrChannelNew );
								}
								break;
							case "actor" :
								$v_actor = $row->v_actor;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$actorlen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_actor = ! empty ( $actorlen ) && strlen ( $v_actor ) > $actorlen ? trimmed_title ( $v_actor, $actorlen ) : $v_actor;
								$v_actor = getKeywordsList ( $v_actor, "&nbsp;" );
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_actor, $loopstrChannelNew );
								break;
							case "nolinkactor" :
								$v_actor = $row->v_actor;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$actorlen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_actor = ! empty ( $actorlen ) && strlen ( $v_actor ) > $actorlen ? trimmed_title ( $v_actor, $actorlen ) : $v_actor;
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_actor, $loopstrChannelNew );
								break;
							case "hit" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_hit, $loopstrChannelNew );
								break;
							case "dayhit" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_dayhit, $loopstrChannelNew );
								break;
							case "weekhit" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_weekhit, $loopstrChannelNew );
								break;
							case "monthhit" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_monthhit, $loopstrChannelNew );
								break;
							case "nickname" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_nickname, $loopstrChannelNew );
								break;
							case "reweek" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_reweek, $loopstrChannelNew );
								break;
							case "vodlen" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_len, $loopstrChannelNew );
								break;
							case "vodtotal" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_total, $loopstrChannelNew );
								break;
							case "douban" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_douban, $loopstrChannelNew );
								break;
							case "mtime" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_mtime, $loopstrChannelNew );
								break;
							case "imdb" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_imdb, $loopstrChannelNew );
								break;
							case "tvs" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_tvs, $loopstrChannelNew );
								break;
							case "company" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_company, $loopstrChannelNew );
								break;
							case "des" :
								$v_des = htmlspecialchars_decode ( $row->v_content );
								$v_des = Html2Text ( $v_des );
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$deslen = empty ( $fieldAttr ) ? "" : intval ( $fieldAttrarr [1] );
								$v_des = ! empty ( $deslen ) && strlen ( $v_des ) > $deslen ? trimmed_title ( $v_des, $deslen ) : $v_des;
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_des, $loopstrChannelNew );
								break;
							case "time" :
								$timestyle = "";
								$videoTime = $row->v_addtime;
								$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
								$timestyle = empty ( $fieldAttr ) ? "m-d" : $fieldAttrarr [1];
								switch (trim ( $timestyle )) {
									case "yyyy-mm-dd" :
										$loopstrChannelNew = str_replace ( $matchfieldvalue, MyDate ( "Y-m-d", $videoTime ), $loopstrChannelNew );
										break;
									case "yy-mm-dd" :
										$loopstrChannelNew = str_replace ( $matchfieldvalue, MyDate ( "y-m-d", $videoTime ), $loopstrChannelNew );
										break;
									case "yyyy-m-d" :
										$loopstrChannelNew = str_replace ( $matchfieldvalue, MyDate ( "Y-n-j", $videoTime ), $loopstrChannelNew );
										break;
									case "mm-dd" :
									default :
										$loopstrChannelNew = str_replace ( $matchfieldvalue, MyDate ( "m-d", $videoTime ), $loopstrChannelNew );
								}
								break;
							case "from" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, getFromStr ( $row->v_playdata ), $loopstrChannelNew );
								break;
							case "state" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_state, $loopstrChannelNew );
								break;
							case "commend" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_commend, $loopstrChannelNew );
								break;
							case "publishtime" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_publishyear, $loopstrChannelNew );
								break;
							case "ver" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_ver, $loopstrChannelNew );
								break;
							case "longtxt" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_longtxt, $loopstrChannelNew );
								break;
							case "publisharea" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_publisharea, $loopstrChannelNew );
								break;
							case "playlink" :
								if ($GLOBALS ['cfg_isalertwin'] == 1)
									$playlink_str = "javascript:openWin('" . getPlayLink2 ( $row->tid, $row->v_id, date ( 'Y-n', $row->v_addtime ), $row->v_enname ) . "'," . ($GLOBALS ['cfg_alertwinw']) . "," . ($GLOBALS ['cfg_alertwinh']) . ",250,100,1)";
								else
									$playlink_str = getPlayLink2 ( $row->tid, $row->v_id, date ( 'Y-n', $row->v_addtime ), $row->v_enname );
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $playlink_str, $loopstrChannelNew );
								break;
							case "favLink" :
																if (isset ( $_SESSION ['sea_user_auth'] ) || $GLOBALS ['cfg_user'] == 1) {
									$uid = $_SESSION ['sea_user_id'] ?? '';
									$favLink_str = "javascript:AddFav('" . $row->v_id . "','$uid')";
								} else {
									$favLink_str = "#";
								}
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $favLink_str, $loopstrChannelNew );
								break;
							case "director" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_director, $loopstrChannelNew );
								break;
							case "money" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_money, $loopstrChannelNew );
								break;
							case "lang" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_lang, $loopstrChannelNew );
								break;
							case "digg" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_digg, $loopstrChannelNew );
								break;
							case "tread" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_tread, $loopstrChannelNew );
								break;
							case "scorenum" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_score, $loopstrChannelNew );
								break;
							case "scorenumer" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, sea_score_effective_num ( $row->v_score, $row->v_scorenum ), $loopstrChannelNew );
								break;
							case "score" :
								$score = sea_score_average ( $row->v_score, $row->v_scorenum );
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $score, $loopstrChannelNew );
								break;
							case "keyword" :
								$v_tags = getKeywordsList ( $row->v_tags, "&nbsp;" );
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_tags, $loopstrChannelNew );
								break;
							case "nolinkkeyword" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_tags, $loopstrChannelNew );
								break;
							case "jqtype" :
								$v_jq = getJqList ( $row->v_jq, "&nbsp;" );
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $v_jq, $loopstrChannelNew );
								break;
							case "nolinkjqtype" :
								$loopstrChannelNew = str_replace ( $matchfieldvalue, $row->v_jq, $loopstrChannelNew );
								break;
						}
					}
					$i = $i + 1;
					$loopstrTotal = $loopstrTotal . $loopstrChannelNew;
				}
				unset ( $rows );
			}
			$content = str_replace ( $ar [0] [$m], $loopstrTotal, $content );
		}
		$labelRulePagelist = buildregx ( $labelRulePagelist, "is" );
		preg_match_all ( $labelRulePagelist, $content, $plar );
		$arlen = count ( $plar [1] );
		for($p = 0; $p < 6; $p ++) {
			if ($TotalResult == 0) {
				$content = str_replace ( $plar [0] [$p], "", $content );
			} else {
				$fieldAttr = $plar [1] [$p];
				$fieldAttr = trim ( preg_replace ( "/[ \r\n\t\f]{1,}/", " ", $fieldAttr ) );
				$fieldAttrarr = explode ( chr ( 61 ), $fieldAttr );
				$lenPagelist = empty ( $fieldAttr ) ? 10 : intval ( $fieldAttrarr [1] );
				$strPagelist = pageNumberLinkInfo ( $currentPage, $lenPagelist, $TotalPage, $pageListType, $TotalResult, $currentTypeId );
				$content = str_replace ( $plar [0] [$p], $strPagelist, $content );
			}
		}
		$tpages = 6;
		if (strpos ( $content, "{/" . $pageListType . "list:pagenumber}" ) > 0) {
			preg_match_all ( "|{" . $pageListType . "list:pagenumber(.*?)}(.*?){/" . $pageListType . "list:pagenumber}|is", $content, $matchesPagelist );
			foreach ( $matchesPagelist [1] as $k => $matchPagelist ) {
				$attr = $this->parseAttr ( $matchPagelist );
				$len = $attr ['len'];
				$len = empty ( $len ) ? 10 : $len;
				$strPagelist = $matchesPagelist [2] [$k];
				$strPagelist = makePageNumberLoop ( $currentPage, $len, $tpages, $strPagelist, $pageListType, $currentTypeId );
				$content = str_replace ( $matchesPagelist [0] [$k], $strPagelist, $content );
			}
		}
		$content = str_replace ( "{" . $pageListType . "list:page}", $currentPage, $content );
		$content = str_replace ( "{" . $pageListType . "list:pagecount}", $tpages, $content );
		$content = str_replace ( "{" . $pageListType . "list:recordcount}", $TotalResult, $content );
		$content = str_replace ( "{" . $pageListType . "list:firstlink}", getPageLink ( 1, $pageListType, $currentTypeId ), $content );
		$content = str_replace ( "{" . $pageListType . "list:backlink}", getPageLink ( $currentPage - 1, $pageListType, $currentTypeId ), $content );
		$content = str_replace ( "{" . $pageListType . "list:nextlink}", getPageLink ( $currentPage + 1, $pageListType, $currentTypeId ), $content );
		$content = str_replace ( "{" . $pageListType . "list:lastlink}", getPageLink ( $tpages, $pageListType, $currentTypeId ), $content );
		return $content;
	}
}

$mainClassObj = new MainClass_Template ();
?>
/* 海洋CMS 模板标签向导：数据与交互 */
(function () {
	'use strict';

	var LG_TYPES = window.LG_TYPES || [];
	var LG_NEWSTYPES = window.LG_NEWSTYPES || [];
	var LG_TOPICS = window.LG_TOPICS || [];

	function v(c, d, len, style) {
		return { c: c, d: d || '', len: len || 0, style: !!style };
	}
	function grp(t) {
		return { g: t };
	}
	function esc(s) {
		return String(s === null || s === undefined ? '' : s)
			.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
	}

	/* ---------------- 公共字段 ---------------- */
	var VIDEO_VARS = [
		v('i', '数据排列位'),
		v('n', '排列位（从 1 开始）'),
		v('id', '数据实际 ID'),
		v('typeid', '数据所在分类 ID'),
		v('typename', '数据分类中文名'),
		v('typelink', '数据分类链接'),
		v('name', '数据名称', 10),
		v('colorname', '彩色数据名称', 3),
		v('note', '影片备注信息', 10),
		v('link', '数据内容页链接'),
		v('playlink', '数据播放页链接'),
		v('pic', '图片'),
		v('spic', '幻灯图片'),
		v('gpic', '背景图片'),
		v('money', '所需积分数'),
		v('actor', '主演', 3),
		v('nolinkactor', '无链接主演'),
		v('director', '导演'),
		v('lang', '语言'),
		v('hit', '点击量'),
		v('dayhit', '当日点击数'),
		v('weekhit', '本周点击数'),
		v('monthhit', '本月点击数'),
		v('nickname', '影片别名'),
		v('reweek', '更新周期'),
		v('vodlen', '影片时长'),
		v('vodtotal', '影片总集数'),
		v('douban', '豆瓣评分'),
		v('mtime', '时光网评分'),
		v('imdb', 'IMDB 评分'),
		v('tvs', '上映电视台'),
		v('company', '发行公司'),
		v('des', '描述', 30),
		v('time', '添加时间', 0, true),
		v('from', '数据来源'),
		v('commend', '推荐状态值'),
		v('state', '连载状态'),
		v('publishtime', '数据发行年份'),
		v('ver', '视频版本'),
		v('longtxt', '备用说明'),
		v('publisharea', '数据发行地区'),
		v('letter', '数据名称首字母'),
		v('digg', '顶次数'),
		v('tread', '踩次数'),
		v('keyword', 'SEO 关键字'),
		v('score', '评分'),
		v('scorenum', '评分总数'),
		v('scorenumer', '评分总人数'),
		v('jqtype', '剧情分类名称（带链接）'),
		v('nolinkjqtype', '剧情分类名称（不带链接）'),
		v('plnum', '评论数'),
		v('scnum', '收藏数')
	];

	function articleVars(linkCode) {
		return [
			v('i', '文章排列位'),
			v('n', '文章排列位（从 1 开始）'),
			v('id', '文章实际 ID'),
			v('typename', '分类中文名'),
			v('typelink', '分类链接'),
			v('title', '文章标题', 10),
			v('colortitle', '彩色文章标题', 3),
			v('note', '文章属性'),
			v(linkCode, '文章内容页链接'),
			v('pic', '图片'),
			v('spic', '幻灯图片'),
			v('gpic', '背景图片'),
			v('keyword', '关键词'),
			v('author', '作者', 3),
			v('outline', '文章简述', 10),
			v('content', '文章正文'),
			v('hit', '点击量'),
			v('time', '文章添加时间', 0, true),
			v('from', '文章来源'),
			v('commend', '文章推荐状态值'),
			v('letter', '文章首字母'),
			v('digg', '顶次数'),
			v('tread', '踩次数'),
			v('score', '评分'),
			v('scorenum', '评分总数'),
			v('scorenumer', '评分总人数')
		];
	}

	function pv(prefix, extra) {
		var arr = [
			{ t: '[' + prefix + ':pagenumber len=10]', d: '固定分页标签' },
			{ t: '{' + prefix + ':pagenumber len=10}\n[pagenumber:page]\n{/' + prefix + ':pagenumber}', d: '自定义分页循环，内部可用 [pagenumber:page]、[pagenumber:link]' },
			{ t: '{' + prefix + ':page}', d: '当前页数' },
			{ t: '{' + prefix + ':pagecount}', d: '总页数' },
			{ t: '{' + prefix + ':recordcount}', d: '总数据条数' },
			{ t: '{' + prefix + ':firstlink}', d: '第一页链接' },
			{ t: '{' + prefix + ':backlink}', d: '上一页链接' },
			{ t: '{' + prefix + ':nextlink}', d: '下一页链接' },
			{ t: '{' + prefix + ':lastlink}', d: '最后一页链接' }
		];
		return extra ? arr.concat(extra) : arr;
	}

	/* ---------------- 视频列表 ---------------- */
	var VIDEO_ORDER = [
		['time', '时间（最新）'], ['id', '影片 ID'], ['hit', '点击量'], ['commend', '推荐星级'],
		['digg', '顶次数'], ['score', '评分'], ['random', '随机'],
		['timeasc', '时间正序'], ['idasc', 'ID 正序'], ['hitasc', '点击量正序']
	];

	var LG_CATS = [
		{
			id: 'video', name: '视频标签', items: [
				{
					key: 'videolist', name: '影片列表', tag: 'seacms:videolist', prefix: 'videolist',
					desc: '按分类、排序、时间、地区、语言等条件循环调用视频数据，是最常用的视频列表标签。',
					params: [
						{ k: 'num', label: '数据条数', type: 'text', def: '10', hint: '默认 10' },
						{ k: 'start', label: '调用起点', type: 'text', def: '1', hint: '默认从第 1 条开始' },
						{ k: 'order', label: '排序方式', type: 'select', def: 'time', opts: VIDEO_ORDER },
						{ k: 'type', label: '数据分类', type: 'cat', catType: 0, def: 'all', hint: 'all 为全部，多个分类用逗号分隔' },
						{ k: 'time', label: '发布时间', type: 'select', def: '', opts: [['', '不限制'], ['day', '当天'], ['week', '当周'], ['month', '当月']] },
						{ k: 'commend', label: '推荐级别', type: 'select', def: '', opts: [['', '不限'], ['all', '所有推荐'], ['1', '1 星'], ['2', '2 星'], ['3', '3 星'], ['4', '4 星'], ['5', '5 星']] },
						{ k: 'letter', label: '名称首字母', type: 'text', def: '', hint: '如 a' },
						{ k: 'lang', label: '语言', type: 'text', def: '', hint: '如 国语、英语' },
						{ k: 'area', label: '地区', type: 'text', def: '', hint: '如 大陆、美国' },
						{ k: 'year', label: '上映年份', type: 'text', def: '', hint: '如 2025' },
						{ k: 'state', label: '连载状态', type: 'select', def: '', opts: [['', '不限'], ['l', '连载'], ['w', '非连载']] },
						{ k: 'ver', label: '视频版本', type: 'text', def: '', hint: '如 预告片' },
						{ k: 'sid', label: '指定视频 ID', type: 'text', def: '', hint: '多个用逗号分隔' },
						{ k: 'zt', label: '指定专题 ID', type: 'text', def: '', hint: '仅支持一个' },
						{ k: 'jq', label: '剧情分类', type: 'text', def: '', hint: '如 爱情' },
						{ k: 'reweek', label: '更新周期', type: 'text', def: '' },
						{ k: 'tvs', label: '上映电视台', type: 'text', def: '' },
						{ k: 'company', label: '制作公司', type: 'text', def: '' },
						{ k: 'rel', label: '相关资源', type: 'select', def: '', opts: [['', '不启用'], ['v', '相关视频（新闻内容页）'], ['d', '同导演影片'], ['y', '同演员影片'], ['r', '相似名称影片']] }
					],
					vars: VIDEO_VARS,
					example: '{seacms:videolist num=10 order=time type=1,2}\n  <a href="[videolist:link]" title="[videolist:name]">\n    <img src="[videolist:pic]" alt="[videolist:name]">\n    <span>[videolist:name len=12]</span>\n  </a>\n{/seacms:videolist}'
				},
				{
					key: 'arealist', name: '视频区域块列表', tag: 'seacms:arealist', prefix: 'arealist',
					desc: '按一级分类分组循环，外层只输出分类信息，必须嵌套 videolist 才能显示影片。',
					params: [
						{ k: 'areatype', label: '区域分类', type: 'cat', catType: 0, def: 'all', hint: 'all 输出全部一级分类区域块' },
						{ k: 'letter', label: '名称首字母', type: 'text', def: '', hint: '也可按首字母分组，如 a,b,c' }
					],
					vars: [v('i', '区域块排序位'), v('typename', '区域块中类型名称'), v('count', '区域块数据数量'), v('link', '区域块分类链接')],
					inner: '{seacms:videolist num=5 order=time type=areatype}\n  <a href="[videolist:link]">[videolist:name]</a>\n{/seacms:videolist}',
					example: '{seacms:arealist areatype=1,2,6}\n  <h2><a href="[arealist:link]">[arealist:typename]</a>（[arealist:count]）</h2>\n  {seacms:videolist num=5 order=time type=areatype}\n    <a href="[videolist:link]">[videolist:name]</a>\n  {/seacms:videolist}\n{/seacms:arealist}'
				},
				{
					key: 'channellist', name: '频道分页列表', tag: 'seacms:channellist', prefix: 'channellist',
					desc: '频道列表页专用，自动按当前频道分类输出视频，并支持分页。',
					params: [
						{ k: 'size', label: '每页数据条数', type: 'text', def: '12', hint: '默认 12' },
						{ k: 'order', label: '排序方式', type: 'select', def: 'time', opts: VIDEO_ORDER }
					],
					vars: VIDEO_VARS,
					pagination: { len: 10 },
					pageVars: pv('channellist'),
					example: '{seacms:channellist size=12 order=time}\n  <a href="[channellist:link]">[channellist:name]</a>\n{/seacms:channellist}\n[channellist:pagenumber len=10]'
				},
				{
					key: 'searchlist', name: '搜索列表', tag: 'seacms:searchlist', prefix: 'searchlist',
					desc: '搜索结果列表页专用，支持分页与排序。',
					params: [
						{ k: 'size', label: '每页数据条数', type: 'text', def: '12', hint: '默认 12' },
						{ k: 'order', label: '排序方式', type: 'select', def: 'time', opts: VIDEO_ORDER }
					],
					vars: VIDEO_VARS,
					pagination: { len: 10 },
					pageVars: pv('searchlist'),
					example: '{seacms:searchlist size=12 order=time}\n  <a href="[searchlist:link]">[searchlist:name]</a>\n{/seacms:searchlist}\n[searchlist:pagenumber len=10]'
				},
				{
					key: 'customvideolist', name: '自定义页列表', tag: 'seacms:customvideolist', prefix: 'customvideolist',
					desc: '自定义模板页专用，可按分类、首字母、语言、地区、年份、剧情调用视频并生成分页。',
					params: [
						{ k: 'size', label: '每页数据条数', type: 'text', def: '10', hint: '默认 10' },
						{ k: 'maxpage', label: '最多生成页数', type: 'text', def: '', hint: '留空只生成 1 页' },
						{ k: 'order', label: '排序方式', type: 'select', def: 'time', opts: VIDEO_ORDER },
						{ k: 'type', label: '数据分类', type: 'cat', catType: 0, def: 'all', hint: '必须是最终分类' },
						{ k: 'letter', label: '名称首字母', type: 'text', def: '' },
						{ k: 'lang', label: '语言', type: 'text', def: '' },
						{ k: 'area', label: '地区', type: 'text', def: '' },
						{ k: 'year', label: '上映年份', type: 'text', def: '' },
						{ k: 'jq', label: '剧情分类', type: 'text', def: '' }
					],
					vars: VIDEO_VARS,
					pagination: { len: 10 },
					pageVars: pv('customvideolist'),
					example: '{seacms:customvideolist size=10 maxpage=10 order=time type=1}\n  <a href="[customvideolist:link]">[customvideolist:name]</a>\n{/seacms:customvideolist}'
				}
			]
		},
		{
			id: 'article', name: '文章标签', items: [
				{
					key: 'newslist', name: '文章列表', tag: 'seacms:newslist', prefix: 'newslist',
					desc: '按分类、排序、时间、首字母、文章 ID 等条件循环调用文章。',
					params: [
						{ k: 'num', label: '数据条数', type: 'text', def: '10', hint: '默认 10' },
						{ k: 'order', label: '排序方式', type: 'select', def: 'time', opts: [['time', '时间'], ['id', '文章 ID'], ['hit', '点击量'], ['commend', '推荐星级'], ['digg', '顶次数'], ['random', '随机'], ['score', '评分']] },
						{ k: 'type', label: '文章分类', type: 'cat', catType: 1, def: 'all', hint: 'all 为全部，多个分类用逗号分隔' },
						{ k: 'time', label: '发布时间', type: 'select', def: '', opts: [['', '不限制'], ['day', '当天'], ['week', '当周'], ['month', '当月']] },
						{ k: 'start', label: '调用起点', type: 'text', def: '1' },
						{ k: 'letter', label: '标题首字母', type: 'text', def: '' },
						{ k: 'id', label: '指定文章 ID', type: 'text', def: '', hint: '多个用逗号分隔，all 为全部' },
						{ k: 'rel', label: '相关资源', type: 'select', def: '', opts: [['', '不启用'], ['v', '相关视频'], ['n', '相关文章']] },
						{ k: 'commend', label: '推荐级别', type: 'select', def: '', opts: [['', '不限'], ['all', '所有推荐'], ['1', '1 星'], ['2', '2 星'], ['3', '3 星'], ['4', '4 星'], ['5', '5 星']] }
					],
					vars: articleVars('newslink'),
					example: '{seacms:newslist num=10 order=time type=all time=day}\n  <a href="[newslist:newslink]">[newslist:title len=20]</a>\n{/seacms:newslist}'
				},
				{
					key: 'newsarealist', name: '文章区域块列表', tag: 'seacms:newsarealist', prefix: 'arealist',
					desc: '按文章一级分类分组循环，外层输出分类信息，需嵌套 newslist 输出文章。',
					params: [
						{ k: 'areatype', label: '区域分类', type: 'cat', catType: 1, def: 'all', hint: 'all 输出全部一级分类区域块' }
					],
					vars: [v('i', '区域块排序位'), v('typename', '区域块中类型名称'), v('count', '区域块数据数量'), v('link', '区域块分类链接')],
					inner: '{seacms:newslist num=40 order=time type=areatype}\n  <a href="[newslist:newslink]">[newslist:title]</a>\n{/seacms:newslist}',
					example: '{seacms:newsarealist areatype=all}\n  <h2><a href="[arealist:link]">[arealist:typename]</a></h2>\n  {seacms:newslist num=40 order=time type=areatype}\n    <a href="[newslist:newslink]">[newslist:title]</a>\n  {/seacms:newslist}\n{/seacms:newsarealist}'
				},
				{
					key: 'newspagelist', name: '文章列表页', tag: 'seacms:newspagelist', prefix: 'newspagelist',
					desc: '文章列表页专用，按当前文章分类输出并支持分页。',
					params: [
						{ k: 'size', label: '每页条数', type: 'text', def: '10', hint: '默认 10' },
						{ k: 'order', label: '排序方式', type: 'select', def: 'time', opts: [['time', '时间'], ['id', 'ID'], ['hit', '点击量']] }
					],
					vars: articleVars('link'),
					pagination: { len: 10 },
					pageVars: pv('newspagelist', [
						{ t: '{newspagelist:typeid}', d: '当前分类 ID' },
						{ t: '{newspagelist:upid}', d: '上级分类 ID' },
						{ t: '{newspagelist:typename}', d: '分类名称' },
						{ t: '{newspagelist:keywords}', d: '分类关键词' },
						{ t: '{newspagelist:description}', d: '分类简介' }
					]),
					example: '{seacms:newspagelist size=10 order=time}\n  <a href="[newspagelist:link]">[newspagelist:title]</a>\n{/seacms:newspagelist}\n[newspagelist:pagenumber len=10]'
				},
				{
					key: 'newssearchlist', name: '文章搜索列表', tag: 'seacms:newssearchlist', prefix: 'newssearchlist',
					desc: '文章搜索结果页专用，支持分页。',
					params: [
						{ k: 'size', label: '每页条数', type: 'text', def: '10' },
						{ k: 'order', label: '排序方式', type: 'select', def: 'time', opts: [['time', '时间'], ['id', 'ID'], ['hit', '点击量']] }
					],
					vars: articleVars('link'),
					pagination: { len: 10 },
					pageVars: pv('newssearchlist', [
						{ t: '{seacms:newssearchword}', d: '搜索关键词' },
						{ t: '{seacms:newssearchnum}', d: '搜索结果数' }
					]),
					example: '{seacms:newssearchlist size=10 order=time}\n  <a href="[newssearchlist:link]">[newssearchlist:title]</a>\n{/seacms:newssearchlist}'
				}
			]
		},
		{
			id: 'menu', name: '菜单与链接', items: [
				{
					key: 'menulist', name: '菜单导航列表', tag: 'seacms:menulist', prefix: 'menulist',
					desc: '调用视频或文章分类菜单，可输出一级菜单、全部菜单或子菜单，并支持双层嵌套。',
					params: [
						{ k: 'type', label: '菜单类型', type: 'text', def: 'top', hint: 'top 一级菜单，all 全部，son 子菜单，也可填分类 ID（多个用逗号）' },
						{ k: 'by', label: '菜单数据源', type: 'select', def: 'video', opts: [['video', '视频分类'], ['news', '文章分类（by=news）']] }
					],
					vars: [v('i', '菜单项排序位'), v('typename', '菜单项名称'), v('typeid', '菜单项 ID'), v('upid', '父级菜单项 ID'), v('link', '菜单项链接')],
					example: '{seacms:menulist type=top}\n  [menulist:typename]\n  {seacms:smallmenulist type=[menulist:typeid]}\n    [smallmenulist:typename]\n  {/seacms:smallmenulist}\n{/seacms:menulist}'
				},
				{
					key: 'smallmenulist', name: '子菜单列表', tag: 'seacms:smallmenulist', prefix: 'smallmenulist',
					desc: '嵌套在 menulist 中输出二级分类，type 表示父级分类 ID。',
					params: [
						{ k: 'type', label: '父级分类 ID', type: 'text', def: '[menulist:typeid]', required: true, hint: '通常写 [menulist:typeid] 跟随外层循环' },
						{ k: 'by', label: '菜单数据源', type: 'select', def: 'video', opts: [['video', '视频分类'], ['news', '文章分类（by=news）']] }
					],
					vars: [v('i', '菜单项排序位'), v('typename', '菜单项名称'), v('typeid', '菜单项 ID'), v('upid', '父级菜单项 ID'), v('link', '菜单项链接')],
					example: '{seacms:menulist type=top}\n  [menulist:typename]\n  {seacms:smallmenulist type=[menulist:typeid]}\n    <a href="[smallmenulist:link]">[smallmenulist:typename]</a>\n  {/seacms:smallmenulist}\n{/seacms:menulist}'
				},
				{
					key: 'linklist', name: '友情链接列表', tag: 'seacms:linklist', prefix: 'linklist',
					desc: '循环调用后台友情链接，支持图片链接与文字链接。',
					params: [
						{ k: 'type', label: '链接类型', type: 'select', def: 'pic', required: true, opts: [['pic', '图片友情链接'], ['font', '文字友情链接']] }
					],
					vars: [v('i', '链接项排列位'), v('name', '链接名称', 10), v('link', '链接地址'), v('pic', '链接图片'), v('des', '链接描述', 20)],
					example: '{seacms:linklist type=pic}\n  <a href="[linklist:link]" title="[linklist:name]"><img src="[linklist:pic]" alt="[linklist:name]"></a>\n{/seacms:linklist}'
				}
			]
		},
		{
			id: 'topic', name: '专题标签', items: [
				{
					key: 'topiclist', name: '专题列表', tag: 'seacms:topiclist', prefix: 'topiclist',
					desc: '调用指定专题或全部专题，支持条数与起点控制。',
					params: [
						{ k: 'id', label: '专题选择', type: 'topic', def: 'all', hint: 'all 为全部，多个专题 ID 用逗号分隔' },
						{ k: 'num', label: '专题条数', type: 'text', def: '10', hint: '默认 10' },
						{ k: 'start', label: '调用起点', type: 'text', def: '1' }
					],
					vars: [v('i', '专题排序位'), v('n', '排序位（从 1 开始）'), v('id', '专题 ID'), v('name', '专题名称'), v('link', '专题链接'), v('count', '专题包含的数据数量'), v('pic', '专题图片'), v('spic', '幻灯图片'), v('gpic', '背景图片'), v('addtime', '添加时间'), v('keyword', '专题关键词'), v('des', '专题描述'), v('content', '专题介绍')],
					example: '{seacms:topiclist id=all num=10}\n  <a href="[topiclist:link]">[topiclist:name]</a>\n{/seacms:topiclist}'
				},
				{
					key: 'topicindexlist', name: '专题列表页', tag: 'seacms:topicindexlist', prefix: 'topicindexlist',
					desc: '专题列表页专用，按分页输出全部专题。',
					params: [
						{ k: 'size', label: '每页数据条数', type: 'text', def: '12', hint: '默认 12' }
					],
					vars: [v('i', '专题排序位'), v('n', '专题排列位（从 1 开始）'), v('name', '专题名称'), v('count', '专题包含的数据数量'), v('pic', '专题图片'), v('link', '专题链接'), v('des', '专题描述'), v('spic', '幻灯图片'), v('gpic', '背景图片'), v('keyword', '关键词'), v('addtime', '添加时间'), v('content', '专题介绍')],
					pagination: { len: 10 },
					pageVars: pv('topicindexlist'),
					example: '{seacms:topicindexlist size=12}\n  <a href="[topicindexlist:link]">[topicindexlist:name]</a>\n{/seacms:topicindexlist}\n[topicindexlist:pagenumber len=10]'
				},
				{
					key: 'topicpagelist', name: '专题视频列表', tag: 'seacms:topicpagelist', prefix: 'topicpagelist',
					desc: '专题页专用视频列表，自动输出当前专题下的视频并支持分页。',
					params: [
						{ k: 'size', label: '每页数据条数', type: 'text', def: '5' },
						{ k: 'order', label: '排序方式', type: 'select', def: 'time', opts: VIDEO_ORDER }
					],
					vars: VIDEO_VARS,
					pagination: { len: 10 },
					pageVars: pv('topicpagelist'),
					example: '{seacms:topicpagelist size=5 order=time}\n  <a href="[topicpagelist:link]">[topicpagelist:name]</a>\n{/seacms:topicpagelist}\n[topicpagelist:pagenumber len=10]'
				},
				{
					key: 'topicnewspagelist', name: '专题文章列表', tag: 'seacms:topicnewspagelist', prefix: 'topicnewspagelist',
					desc: '专题页专用文章列表，专题内文章不支持分页。',
					params: [
						{ k: 'size', label: '调用文章条数', type: 'text', def: '15' },
						{ k: 'order', label: '排序方式', type: 'select', def: 'time', opts: [['time', '时间'], ['id', 'ID'], ['hit', '点击量']] }
					],
					vars: articleVars('link'),
					example: '{seacms:topicnewspagelist size=15 order=time}\n  <a href="[topicnewspagelist:link]">[topicnewspagelist:title]</a>\n{/seacms:topicnewspagelist}'
				},
				{
					key: 'topic-vars', name: '专题页专属变量', tag: '',
					desc: '仅在专题页模板中生效的专题信息变量。',
					refs: [
						{ g: '专题信息' },
						{ t: '{seacms:topicname}', d: '专题名称' },
						{ t: '{seacms:topicdes}', d: '专题描述' },
						{ t: '{seacms:topickeyword}', d: '专题关键词' },
						{ t: '{seacms:currrent_topic_id}', d: '当前专题 ID' },
						{ t: '{seacms:topicpic}', d: '专题图片' },
						{ t: '{seacms:topicspic}', d: '幻灯图片' },
						{ t: '{seacms:topicgpic}', d: '背景图片' },
						{ t: '{seacms:topicaddtime}', d: '添加时间' },
						{ t: '{seacms:topiccontent}', d: '专题介绍' }
					]
				}
			]
		},
		{
			id: 'filter', name: '筛选与搜索', items: [
				{
					key: 'cascadelist', name: '级联筛选列表', tag: 'seacms:cascadelist', prefix: 'cascadelist',
					desc: '级联筛选列表页专用，配合筛选条件标签实现分类、地区、年份、语言等多条件筛选。',
					params: [
						{ k: 'size', label: '每页数据条数', type: 'text', def: '12' },
						{ k: 'order', label: '排序方式', type: 'select', def: 'time', opts: VIDEO_ORDER }
					],
					vars: VIDEO_VARS,
					pagination: { len: 10 },
					pageVars: pv('cascadelist'),
					example: '{seacms:cascadelist size=12 order=time}\n  <a href="[cascadelist:link]">[cascadelist:name]</a>\n{/seacms:cascadelist}\n[cascadelist:pagenumber len=10]'
				},
				{
					key: 'caslist', name: '级联筛选条件', special: 'caslist',
					desc: '输出级联筛选的各维度条件列表，可选择分类、地区、年份、首字母、语言、剧情、连载、版本、收费等维度。'
				},
				{
					key: 'itemlist', name: '筛选条件标签', tag: '',
					desc: '级联筛选页的条件输出标签，每个标签内可用 [xxxitemlist:tid]、[xxxitemlist:link]、[xxxitemlist:value]。',
					refs: [
						{ g: '条件列表标签' },
						{ t: '{seacms:typeitemlist type=all}', d: '分类条件，type 可为 all、top 或分类 ID' },
						{ t: '{seacms:areaitemlist}', d: '地区条件' },
						{ t: '{seacms:yearitemlist}', d: '年份条件' },
						{ t: '{seacms:letteritemlist}', d: '首字母条件' },
						{ t: '{seacms:langitemlist}', d: '语言条件' },
						{ t: '{seacms:moneyitemlist}', d: '收费条件' },
						{ t: '{seacms:jqitemlist}', d: '剧情分类条件' },
						{ t: '{seacms:stateitemlist}', d: '连载状态条件' },
						{ t: '{seacms:veritemlist}', d: '视频版本条件' },
						{ t: '[xxxitemlist:tid]', d: '条件项 ID' },
						{ t: '[xxxitemlist:link]', d: '条件项筛选链接' },
						{ t: '[xxxitemlist:value]', d: '条件项名称' }
					],
					notes: [
						'为避免页面干扰，需将 href 参数写在标签最后，例如：<a href="#">演示</a>',
						'xxx 对应 type、area、year、letter、lang、money、jq、state、ver。'
					]
				},
				{
					key: 'search-vars', name: '搜索页变量', tag: '',
					desc: '视频/文章搜索页与高级筛选中可用的当前条件变量与排序链接。',
					refs: [
						{ g: '搜索关键词' },
						{ t: '{seacms:searchword}', d: '搜索关键字名称' },
						{ t: '{seacms:searchnum}', d: '搜索结果数目' },
						{ t: '{seacms:newssearchword}', d: '文章搜索关键词' },
						{ t: '{seacms:newssearchnum}', d: '文章搜索结果数' },
						{ g: '高级搜索当前选中值' },
						{ t: '{searchpage:letter}', d: '当前选中的首字母' },
						{ t: '{searchpage:year}', d: '当前选中的年份' },
						{ t: '{searchpage:money}', d: '当前选中的收费情况' },
						{ t: '{searchpage:area}', d: '当前选中的地区' },
						{ t: '{searchpage:lang}', d: '当前选中的语言' },
						{ t: '{searchpage:type}', d: '当前选中的分类 ID' },
						{ t: '{searchpage:typename}', d: '当前选中的分类名' },
						{ t: '{searchpage:state}', d: '当前选中的连载状态' },
						{ t: '{searchpage:ver}', d: '当前选择的视频版本' },
						{ t: '{searchpage:jq}', d: '当前选择的剧情分类' },
						{ g: '排序' },
						{ t: '{searchpage:ordername}', d: '当前排序方式名称' },
						{ t: '{searchpage:order-xxx-link}', d: '排序方式链接，xxx 为排序字段，如 time、hit、score' }
					]
				},
				{
					key: 'channel-vars', name: '频道页变量', tag: '',
					desc: '频道列表页模板中可用的频道信息与 SEO 变量。',
					refs: [
						{ t: '{channelpage:typeid}', d: '当前分类 ID' },
						{ t: '{channelpage:upid}', d: '上级分类 ID' },
						{ t: '{channelpage:typename}', d: '当前分类中文名称' },
						{ t: '{channelpage:typetext}', d: '频道页当前位置' },
						{ t: '{channelpage:title}', d: '频道列表页 SEO 标题' },
						{ t: '{channelpage:keywords}', d: '频道模板关键词' },
						{ t: '{channelpage:description}', d: '频道模板描述' },
						{ t: '{channelpage:order-xxx-link}', d: '排序方式链接，xxx 为排序字段' }
					]
				}
			]
		},
		{
			id: 'content', name: '内容页与播放页', items: [
				{
					key: 'play-params', name: '播放地址格式与播放器参数', tag: '',
					desc: '播放/下载地址填写规范与播放器可用的 JS 变量，用于排查播放器与地址配置问题。',
					notes: [
						'标准地址格式：集数$地址$后缀，例如 第一集$https://www.xxx.com/video/1.mp4$ckplayer。每行一集，必须包含集数、地址、后缀三部分。',
						'云盘无密码直接写地址；有密码写「地址,密码」；CKplayer/Dplayer 字幕写「地址|字幕」；弹幕播放器写「地址,aid」。',
						'播放器参数（JS 变量）：parent.now 播放地址、parent.vid 视频 ID、parent.vfrom 播放器、parent.vpart 当前分集、parent.prePage 上一页地址、parent.nextPage 下一集地址。',
						'播放器宽度与高度使用 parent.playerw、parent.playerh；解析接口使用 parent.jxAname、parent.jxAapi（B/C/D/E 同理）。',
						'播放器需全屏时，在 iframe 上添加 allowfullscreen="allowfullscreen" 及各浏览器前缀的 allowfullscreen 属性。'
					]
				},
				{
					key: 'playpage-basic', name: '播放页基础与影片信息', tag: '',
					desc: '内容页、播放页模板通用变量，用于输出影片基础信息、影片资料与点击统计。',
					refs: [
						{ g: '基本信息' },
						{ t: '{playpage:textlink}', d: '内容页或播放页的当前位置' },
						{ t: '{playpage:id}', d: '影片 ID' },
						{ t: '{playpage:upid}', d: '父分类 ID' },
						{ t: '{playpage:typeid}', d: '分类 ID' },
						{ t: '{playpage:name}', d: '影片名称，支持 len 控制长度' },
						{ t: '{playpage:encodename}', d: '片名的 URL 编码，用于传递参数' },
						{ t: '{playpage:link}', d: '站内内容页链接' },
						{ t: '{playpage:playlink}', d: '立即播放链接' },
						{ t: '{playpage:url}', d: '外链地址' },
						{ g: '影片信息' },
						{ t: '{playpage:publishtime}', d: '发行年份' },
						{ t: '{playpage:ver}', d: '视频版本' },
						{ t: '{playpage:publisharea}', d: '发行地区' },
						{ t: '{playpage:actor}', d: '有链接主演，支持 len' },
						{ t: '{playpage:nolinkactor}', d: '无链接主演，可作为页面描述' },
						{ t: '{playpage:director}', d: '带链接导演' },
						{ t: '{playpage:nolinkdirector}', d: '无链接导演信息' },
						{ t: '{playpage:pic}', d: '图片' },
						{ t: '{playpage:spic}', d: '幻灯图片' },
						{ t: '{playpage:gpic}', d: '背景图片' },
						{ t: '{playpage:money}', d: '所需积分数' },
						{ t: '{playpage:addtime}', d: '更新时间' },
						{ t: '{playpage:addtime2}', d: '百度 SEO 格式时间' },
						{ t: '{playpage:state}', d: '连载状态，非连载为 0' },
						{ t: '{playpage:des}', d: '影片介绍，支持 len' },
						{ t: '{playpage:commend}', d: '推荐星级数字 1-5，不推荐为 0' },
						{ t: '{playpage:typename}', d: '分类中文名称' },
						{ t: '{playpage:typelink}', d: '分类链接' },
						{ t: '{playpage:note}', d: '备注信息' },
						{ t: '{playpage:lang}', d: '语言' },
						{ g: '点击统计' },
						{ t: '{playpage:hit}', d: '人气，必须有此标签点击数才会增加' },
						{ t: '{playpage:dayhit}', d: '当日点击数' },
						{ t: '{playpage:weekhit}', d: '本周点击数' },
						{ t: '{playpage:monthhit}', d: '本月点击数' },
						{ g: '其他信息' },
						{ t: '{playpage:nickname}', d: '影片别名' },
						{ t: '{playpage:reweek}', d: '更新周期' },
						{ t: '{playpage:vodlen}', d: '影片时长' },
						{ t: '{playpage:vodtotal}', d: '影片总集数' },
						{ t: '{playpage:douban}', d: '豆瓣评分' },
						{ t: '{playpage:mtime}', d: '时光网评分' },
						{ t: '{playpage:imdb}', d: 'IMDB 评分' },
						{ t: '{playpage:tvs}', d: '上映电视台' },
						{ t: '{playpage:company}', d: '发行公司' },
						{ t: '{playpage:reporterr}', d: '报错标签' },
						{ t: '{playpage:keywords}', d: 'SEO 关键字' },
						{ t: '{playpage:nolinkkeywords}', d: 'SEO 关键字（无链接）' },
						{ t: '{playpage:jqtype}', d: '剧情分类名称（带链接）' },
						{ t: '{playpage:nolinkjqtype}', d: '剧情分类名称（不带链接）' },
						{ t: '{playpage:desktopurl}', d: '下载快捷方式到桌面链接' },
						{ t: '{playpage:longtxt}', d: '备用说明，支持长文本' }
					]
				},
				{
					key: 'playpage-interact', name: '评分互动与播放页变量', tag: '',
					desc: '评分、顶踩、评论、上下集、播放列表与播放器相关变量。',
					refs: [
						{ g: '评分互动' },
						{ t: '{playpage:mark len=10}', d: '评分标签，len=10 表示 0-10 分，style=star 为星星样式' },
						{ t: '{playpage:digg}', d: '顶标签，显示顶数目及顶操作' },
						{ t: '{playpage:tread}', d: '踩标签，显示踩数目及踩操作' },
						{ t: '{playpage:diggnum}', d: '只显示顶数字' },
						{ t: '{playpage:treadnum}', d: '只显示踩数字' },
						{ t: '{playpage:score}', d: '评分数字' },
						{ t: '{playpage:scorenum}', d: '评分总数' },
						{ t: '{playpage:scorenumer}', d: '评分总人数' },
						{ t: '{playpage:plnum}', d: '评论数' },
						{ t: '{playpage:scnum}', d: '收藏数' },
						{ g: '相关资源' },
						{ t: '{playpage:prenext}', d: '上一个/下一个视频标签' },
						{ t: '{playpage:pre}', d: '上一个视频' },
						{ t: '{playpage:next}', d: '下一个视频' },
						{ t: '{playpage:preplaylink}', d: '上一集播放链接' },
						{ t: '{playpage:nextplaylink}', d: '下一集播放链接' },
						{ t: '{playpage:comment}', d: '评论标签' },
						{ t: '{playpage:playlistlen}', d: '播放列表总组数，需放在播放列表后' },
						{ t: '{playpage:downlistlen}', d: '下载列表总组数，需放在下载列表后' },
						{ g: '播放页独有' },
						{ t: '{playpage:playurlinfo}', d: '播放地址数据信息，必须在 {playpage:player} 前调用' },
						{ t: '{playpage:player}', d: '播放器调用标签' },
						{ t: '{playpage:from}', d: '播放来源名称' },
						{ t: '{playpage:ename}', d: '播放来源英文名称' },
						{ t: '{playpage:dz}', d: '播放地址' },
						{ t: '{playpage:predz}', d: '上一集真实地址' },
						{ t: '{playpage:nextdz}', d: '下一集真实地址' },
						{ t: '{playpage:alldz}', d: '全部真实地址' },
						{ t: '{playpage:part}', d: '某集名称标签' },
						{ g: '本集剧情' },
						{ t: '{playpage:episodenum}', d: '当前集数' },
						{ t: '{playpage:episodetitle}', d: '当前集标题，支持 len' },
						{ t: '{playpage:episodeplot}', d: '当前集剧情，支持 len' }
					]
				},
				{
					key: 'news-vars', name: '文章内容页变量', tag: '',
					desc: '文章内容页模板专用变量，包含文章信息、导航、评分、SEO 与内容分页。',
					refs: [
						{ g: '基本信息' },
						{ t: '{news:textlink}', d: '文章内容页当前位置' },
						{ t: '{news:id}', d: '文章 ID' },
						{ t: '{news:upid}', d: '文章父分类 ID' },
						{ t: '{news:note}', d: '文章属性' },
						{ t: '{news:link}', d: '文章内链接地址' },
						{ t: '{news:url}', d: '文章外链接地址' },
						{ t: '{news:typeid}', d: '文章分类 ID' },
						{ t: '{news:title len=10}', d: '文章标题，支持 len' },
						{ t: '{news:outline}', d: '文章简述，支持 len' },
						{ g: '内容信息' },
						{ t: '{news:author}', d: '作者' },
						{ t: '{news:from}', d: '来源' },
						{ t: '{news:pic}', d: '图片地址' },
						{ t: '{news:spic}', d: '幻灯图片' },
						{ t: '{news:gpic}', d: '背景图片' },
						{ t: '{news:addtime}', d: '时间' },
						{ t: '{news:addtime2}', d: '百度 SEO 格式时间' },
						{ t: '{news:content}', d: '文章正文' },
						{ t: '{news:commend}', d: '文章星级，1-5，不推荐为 0' },
						{ t: '{news:typename}', d: '分类中文名称' },
						{ t: '{news:hit}', d: '文章点击率' },
						{ g: '导航与评论' },
						{ t: '{news:prenext}', d: '上一个/下一个文章标签' },
						{ t: '{news:pre}', d: '上一篇文章' },
						{ t: '{news:next}', d: '下一篇文章' },
						{ t: '{news:comment}', d: '评论标签' },
						{ g: '评分互动' },
						{ t: '{news:mark len=10}', d: '评分标签，style=star 为星星样式' },
						{ t: '{news:digg}', d: '顶标签' },
						{ t: '{news:tread}', d: '踩标签' },
						{ t: '{news:diggnum}', d: '只显示顶数字' },
						{ t: '{news:treadnum}', d: '只显示踩数字' },
						{ t: '{news:score}', d: '评分数字' },
						{ t: '{news:scorenum}', d: '评分总数' },
						{ t: '{news:scorenumer}', d: '评分总人数' },
						{ g: 'SEO 与内容分页' },
						{ t: '{news:keyword}', d: 'SEO 关键字，支持超级链接模式' },
						{ t: '{news:nolinkkeywords}', d: 'SEO 关键字（无链接）' },
						{ t: '{news:encodetitle}', d: 'URL 编码的文章标题' },
						{ t: '{news:subtitle}', d: '分页副标题' },
						{ t: '{news:subcontent}', d: '按分页符输出文章正文' },
						{ t: '{news:subpagenumber len=10}', d: '分页数字列表' }
					],
					notes: [
						'文章内容页可用 {seacms:videolist rel=v} 调用与文章关键词同名的相关视频。'
					]
				},
				{
					key: 'mark', name: '评分标签', tag: 'playpage:mark', prefix: 'playpage', single: true,
					desc: '生成评分控件，len 控制分数上限，style=star 输出星星评分样式。内容页与播放页均可用，文章页请把前缀改为 news:mark。',
					params: [
						{ k: 'len', label: '评分上限', type: 'text', def: '10', required: true, hint: 'len=10 表示 0-10 分' },
						{ k: 'style', label: '评分样式', type: 'select', def: '', opts: [['', '默认样式'], ['star', '星星评分（style=star）']] }
					],
					example: '{playpage:mark len=10 style=star}'
				},
				{
					key: 'playlist', name: '播放列表循环', tag: 'playpage:playlist', prefix: 'playlist',
					desc: '循环输出当前影片的播放来源与播放地址。',
					vars: [v('i', '播放地址实际序号'), v('s', '播放来源排序数值'), v('link', '播放地址链接，可加 target=_self/_blank/_top'), v('url', '实际播放地址（带链接）'), v('nolinkurl', '实际播放地址（不带链接）'), v('from', '播放来源名称'), v('num', '当前来源的播放地址个数'), v('ename', '播放来源英文名称'), v('intro', '播放格式说明')],
					example: '{playpage:playlist}\n  <span>[playlist:from]（[playlist:num]）</span>\n  <a href="[playlist:link]" target="_self">[playlist:url]</a>\n{/playpage:playlist}'
				},
				{
					key: 'playlistmax', name: '增强播放列表', tag: 'playpage:playlistmax', prefix: 'playlist',
					desc: '在播放列表基础上，支持对每个播放来源下的每一集单独循环输出，分集标签写在 {playlistmax:list} 与 {/playlistmax:list} 之间。',
					vars: [v('i', '播放地址实际序号'), v('s', '播放来源排序数值'), v('from', '播放来源名称'), v('num', '当前来源的播放地址个数'), v('ename', '播放来源英文名称'), v('intro', '播放格式说明')],
					inner: '{playlistmax:list}\n  <a href="[list:link]">[list:name]</a>\n{/playlistmax:list}',
					example: '{playpage:playlistmax}\n  <h3>[playlist:from]</h3>\n  {playlistmax:list}\n    <a href="[list:link]">[list:name]</a>\n  {/playlistmax:list}\n{/playpage:playlistmax}'
				},
				{
					key: 'downlist', name: '下载列表循环', tag: 'playpage:downlist', prefix: 'downlist',
					desc: '循环输出当前影片的下载来源与下载地址。',
					vars: [v('i', '下载地址排列位'), v('link', '下载地址链接'), v('linkstr', '实际下载地址'), v('from', '下载来源'), v('num', '当前来源的下载地址个数')],
					example: '{playpage:downlist}\n  <span>[downlist:from]</span>\n  <a href="[downlist:link]">[downlist:linkstr]</a>\n{/playpage:downlist}'
				},
				{
					key: 'creditslist', name: '演职人员列表', tag: 'playpage:creditslist', prefix: 'creditslist',
					desc: '调用当前影片的演员或导演，并按姓名关联该人员的其他作品。只读取当前影片的演职人员。',
					params: [
						{ k: 'type', label: '人员类型', type: 'select', def: 'actor', required: true, opts: [['actor', '演员（actor）'], ['director', '导演（director）']] },
						{ k: 'num', label: '最多输出人数', type: 'text', def: '20', hint: '上限 50' },
						{ k: 'worksnum', label: '每人作品数', type: 'text', def: '6', hint: '上限 12' },
						{ k: 'worksorder', label: '作品排序', type: 'select', def: 'addtime', opts: [['addtime', '按入库时间倒序'], ['hit', '按点击量倒序']] }
					],
					vars: [v('i', '累计序号'), v('n', '从 1 开始的序号'), v('name', '姓名', 10), v('type', '类型文字：演员/导演'), v('typeid', '类型 ID'), v('link', '站内搜索链接'), v('pic', '人员头像'), v('id', '人员资料 ID'), v('ename', '英文名'), v('area', '地区'), v('birthday', '生日'), v('intro', '简介', 80), v('worksnum', '实际匹配到的作品数量')],
					inner: '{creditslist:works}\n  <a href="[creditslist:worklink]">[creditslist:workname len=6]</a>\n{/creditslist:works}',
					example: '{playpage:creditslist type=actor num=12 worksnum=4}\n  <img src="[creditslist:pic]" alt="[creditslist:name]">\n  <a href="[creditslist:link]">[creditslist:name]</a>\n  {creditslist:works}\n    <a href="[creditslist:worklink]">[creditslist:workname len=6]</a>\n  {/creditslist:works}\n{/playpage:creditslist}'
				},
				{
					key: 'episodelist', name: '分集剧情列表', tag: 'playpage:episodelist', prefix: 'episodelist',
					desc: '调用当前影片的分集剧情，后台在视频编辑的分集剧情中维护。',
					params: [
						{ k: 'num', label: '最多输出集数', type: 'text', def: '100', hint: '上限 500' },
						{ k: 'order', label: '排序', type: 'select', def: 'asc', opts: [['asc', '按集数正序（第 1 集在前）'], ['desc', '按集数倒序（最新集在前）'], ['sort', '按排序值正序']] },
						{ k: 'from', label: '播放来源序号', type: 'text', def: '0', hint: '生成播放链接时使用' }
					],
					vars: [v('i', '循环序号（从 1 开始）'), v('n', '循环序号（从 0 开始）'), v('id', '分集记录 ID'), v('num', '集数'), v('title', '分集标题', 20), v('plot', '分集剧情', 300), v('playlink', '该集播放页链接')],
					example: '{playpage:episodelist num=100 order=asc}\n  <h3>第[episodelist:num]集 [episodelist:title]</h3>\n  <p>[episodelist:plot len=300]</p>\n{/playpage:episodelist}'
				},
				{
					key: 'rolelist', name: '角色列表', tag: 'playpage:rolelist', prefix: 'rolelist',
					desc: '调用当前影片的角色、角色介绍及关联演员资料。',
					params: [
						{ k: 'num', label: '最多输出角色数', type: 'text', def: '20', hint: '上限 100' },
						{ k: 'order', label: '排序', type: 'select', def: 'sort', opts: [['sort', '按角色排序值'], ['name', '按角色名升序']] }
					],
					vars: [v('i', '循环序号'), v('n', '从 0 开始的序号'), v('id', '角色 ID'), v('name', '角色名', 10), v('intro', '角色介绍', 80), v('sort', '角色排序值'), v('actor', '关联演员姓名'), v('actorid', '演员资料 ID'), v('pic', '演员头像'), v('sex', '演员性别文字'), v('sexid', '性别原始值'), v('ename', '演员英文名'), v('area', '演员地区'), v('birthday', '演员生日'), v('actorintro', '演员资料简介', 80), v('actorlink', '演员站内搜索链接')],
					example: '{playpage:rolelist num=20 order=sort}\n  <img src="[rolelist:pic]" alt="[rolelist:name]">\n  <strong>[rolelist:name]</strong>\n  <span>[rolelist:actor]</span>\n  <p>[rolelist:intro len=80]</p>\n{/playpage:rolelist}'
				},
				{
					key: 'castlist', name: '演员表列表', tag: 'playpage:castlist', prefix: 'castlist',
					desc: '调用当前影片的演员及其饰演角色，头像、性别与资料来自演职人员表。',
					params: [
						{ k: 'num', label: '最多输出人数', type: 'text', def: '50', hint: '上限 200' },
						{ k: 'type', label: '类型', type: 'select', def: '1', opts: [['1', '演员'], ['2', '导演']] },
						{ k: 'order', label: '排序', type: 'select', def: 'sort', opts: [['sort', '按排序值升序'], ['addtime', '按添加时间倒序']] }
					],
					vars: [v('i', '循环序号'), v('n', '从 0 开始的序号'), v('id', '演员关联记录 ID'), v('actor', '演员姓名', 10), v('actorid', '演员资料 ID'), v('pic', '演员头像'), v('sex', '性别文字'), v('sexid', '性别原始值'), v('ename', '英文名'), v('area', '地区'), v('birthday', '生日'), v('actorintro', '演员资料简介', 80), v('actorlink', '站内搜索链接'), v('role', '饰演角色', 10), v('roleid', '关联角色 ID'), v('roleintro', '角色介绍', 80), v('type', '类型文字：演员/导演'), v('typeid', '类型原始值'), v('sort', '演员排序值')],
					example: '{playpage:castlist num=50 type=1}\n  <img src="[castlist:pic]" alt="[castlist:actor]">\n  <strong>[castlist:actor]</strong>\n  <span>饰 [castlist:role]</span>\n{/playpage:castlist}'
				}
			]
		},
		{
			id: 'comment', name: '留言与评论', items: [
				{
					key: 'gbooklist', name: '留言列表', tag: 'seacms:gbooklist', prefix: 'gbooklist',
					desc: '可在任意模板调用留言本中已审核的留言，支持分页、会员筛选与时间筛选。',
					params: [
						{ k: 'num', label: '输出条数', type: 'text', def: '10', hint: '1 ~ 100' },
						{ k: 'start', label: '起始条数', type: 'text', def: '1' },
						{ k: 'order', label: '排序方式', type: 'select', def: 'id', opts: [['id', '最新在前'], ['idasc', '最早在前'], ['time', '时间倒序'], ['timeasc', '时间正序'], ['random', '随机']] },
						{ k: 'uid', label: '指定会员 ID', type: 'text', def: '' },
						{ k: 'username', label: '指定留言人', type: 'text', def: '', hint: '精确匹配' },
						{ k: 'time', label: '时间范围', type: 'select', def: '', opts: [['', '不限'], ['day', '当天'], ['week', '近 7 天'], ['month', '近 30 天']] },
						{ k: 'page', label: '分页模式', type: 'check', v: '1', checkLabel: '开启分页（读取 URL 的 page 参数）' },
						{ k: 'pagesize', label: '每页条数', type: 'text', def: '12', hint: '分页模式下有效' }
					],
					vars: [
						grp('留言字段'),
						v('i', '累计序号'), v('n', '从 1 开始的序号'), v('id', '留言 ID'), v('uid', '会员 ID，游客为 0'), v('mid', '关联留言 ID'),
						v('uname', '留言人名称', 8), v('nickname', '会员昵称', 8), v('avatar', '会员头像 URL'), v('ulevel', '会员组 ID'),
						v('title', '留言标题', 12), v('msg', '留言内容（自动解析表情）', 50), v('time', '留言时间', 0, true), v('posttime', 'posttime 字段时间', 0, true), v('ip', '留言 IP，末段打码'), v('ischeck', '审核状态，前台恒为 1')
					],
					pagination: { len: 10, def: false },
					example: '{seacms:gbooklist num=5 order=id}\n  <img src="[gbooklist:avatar]">\n  <strong>[gbooklist:nickname len=8]</strong>\n  <p>[gbooklist:msg len=45]</p>\n  <em>[gbooklist:time style=mm-dd]</em>\n{/seacms:gbooklist}'
				},
				{
					key: 'commentlist', name: '评论列表', tag: 'seacms:commentlist', prefix: 'commentlist',
					desc: '全站评论调用标签，可调用视频评论或文章评论，并按需关联会员、影片或文章信息。',
					params: [
						{ k: 'num', label: '输出条数', type: 'text', def: '10', hint: '最大 100' },
						{ k: 'start', label: '起始条数', type: 'text', def: '1' },
						{ k: 'order', label: '排序方式', type: 'select', def: 'time', opts: [['time', '最新'], ['timeasc', '最早'], ['id', 'ID'], ['agree', '顶最多'], ['anti', '踩最多'], ['hot', '热门'], ['random', '随机']] },
						{ k: 'type', label: '评论类型', type: 'select', def: 'video', opts: [['video', '影片评论（video）'], ['news', '文章评论（news）']] },
						{ k: 'vid', label: '关联内容 ID', type: 'text', def: '', hint: '多个用逗号分隔，current 表示当前内容页' },
						{ k: 'uid', label: '指定会员 ID', type: 'text', def: '' },
						{ k: 'username', label: '指定用户名', type: 'text', def: '' },
						{ k: 'reply', label: '回复范围', type: 'select', def: 'all', opts: [['all', '全部'], ['0', '仅主楼'], ['1', '仅回复']] },
						{ k: 'time', label: '时间范围', type: 'select', def: '', opts: [['', '不限'], ['day', '当天'], ['week', '近 7 天'], ['month', '近 30 天']] },
						{ k: 'page', label: '分页模式', type: 'check', v: '1', checkLabel: '开启分页' },
						{ k: 'pagesize', label: '每页条数', type: 'text', def: '12' }
					],
					vars: [
						grp('评论字段'),
						v('i', '序号（累计）'), v('n', '序号（从 1 开始）'), v('id', '评论 ID'), v('vid', '关联内容 ID'), v('uid', '会员 ID'),
						v('username', '用户名', 8), v('msg', '评论内容（自动解析表情）', 60), v('time', '评论时间', 0, true), v('ip', 'IP，末段打码'),
						v('agree', '顶数'), v('anti', '踩数'), v('reply', '父评论 ID'), v('mtype', '评论类型 0 影片 1 文章'), v('pic', '评论附图'), v('vote', '评分'),
						grp('会员头像字段'),
						v('avatar', '用户头像'), v('nickname', '会员昵称', 8), v('ulevel', '会员组 ID'),
						grp('视频字段'),
						v('vname', '影片名称', 12), v('venname', '英文名'), v('vcolorname', '带颜色影片名'), v('vstate', '连载状态'), v('vpublishyear', '上映年份'),
						v('varea', '上映地区'), v('vlang', '语言'), v('vletter', '首字母'), v('vnote', '备注', 10), v('vactor', '主演（带链接）', 3),
						v('vnolinkactor', '主演（无链接）', 3), v('vdirector', '导演'), v('vnickname', '影片别名'), v('vtags', '标签（带链接）'), v('vnolinktags', '标签（无链接）'),
						v('vjq', '剧情分类（带链接）'), v('vnolinkjq', '剧情分类（无链接）'), v('vextratype', '扩展分类'), v('vpic', '封面图'), v('vspic', '幻灯图'),
						v('vgpic', '背景图'), v('vhit', '总点击'), v('vdayhit', '日点击'), v('vweekhit', '周点击'), v('vmonthhit', '月点击'),
						v('vmoney', '所需积分'), v('vvip', 'VIP 权限'), v('vrank', '权重'), v('vdigg', '顶'), v('vtread', '踩'),
						v('vcommend', '推荐星级'), v('vwrong', '报错数'), v('vismake', '是否生成'), v('visunion', '联盟资源'), v('vtopic', '专题 ID'),
						v('vaddtime', '入库时间', 0, true), v('vscore', '平均评分'), v('vscorenum', '评分次数'), v('vdouban', '豆瓣评分'), v('vmtime', '时光网评分'),
						v('vimdb', 'IMDB 评分'), v('vtvs', '电视台'), v('vcompany', '制作公司'), v('vreweek', '更新周期'), v('vodlen', '时长'),
						v('vodtotal', '总集数'), v('vver', '版本'), v('vpsd', '播放密码'), v('vlongtxt', '长文本'), v('vpush', '推送标记'),
						v('vtry', '试看标记'), v('vai', 'AI 标记'), v('vtypeid', '分类 ID'), v('vtypename', '分类名称'), v('vtypelink', '分类链接'),
						v('vlink', '内容页链接'), v('vplaylink', '播放页链接'), v('vdes', '影片简介', 100), v('vfrom', '播放来源'), v('vplnum', '影片评论数'), v('vscnum', '影片收藏数'),
						grp('新闻字段（type=news 时生效）'),
						v('ntitle', '新闻标题', 16), v('nentitle', '英文标题'), v('ncolorname', '带颜色新闻标题'), v('npic', '新闻封面'), v('nspic', '新闻幻灯图'),
						v('ngpic', '新闻背景图'), v('nlink', '新闻内容页链接'), v('ntypeid', '新闻分类 ID'), v('ntypename', '新闻分类名称'), v('ntypelink', '新闻分类链接'),
						v('nauthor', '作者'), v('nfrom', '来源'), v('naddtime', '发布时间', 0, true), v('nhit', '点击数'), v('nmoney', '所需积分'),
						v('nrank', '权重'), v('ndigg', '顶'), v('ntread', '踩'), v('ncommend', '推荐等级'), v('nletter', '首字母'),
						v('nisunion', '联盟资源标记'), v('nnote', '备注', 10), v('nkeyword', '关键词（带链接）', 20), v('noutline', '新闻摘要', 100), v('ndes', '正文摘要', 100),
						v('ncontent', '正文摘要', 100), v('nscore', '平均评分'), v('nscorenum', '评分次数')
					],
					pagination: { len: 10, def: false },
					example: '{seacms:commentlist num=6 order=time type=video reply=0}\n  <img src="[commentlist:avatar]" alt="[commentlist:nickname]">\n  <strong>[commentlist:nickname len=8]</strong>\n  <a href="[commentlist:vlink]">《[commentlist:vname len=14]》</a>\n  <p>[commentlist:msg len=50]</p>\n{/seacms:commentlist}'
				},
				{
					key: 'gbook-form', name: '留言板表单变量', tag: '',
					desc: '仅在留言模板 gbook.html 中生效，且在 IF 判断前完成替换，可直接用于条件判断。',
					refs: [
						{ t: '{gbook:action}', d: '留言表单提交地址' },
						{ t: '{gbook:userid}', d: '当前登录会员 ID，未登录为 0' },
						{ t: '{gbook:uname}', d: '留言昵称，未登录为「匿名网友」' },
						{ t: '{gbook:captcha}', d: '是否开启图形验证码：1 开启、0 关闭' },
						{ t: '{gbook:pagesize}', d: '留言列表每页条数' },
						{ t: '{gbook:total}', d: '已审核留言总数' }
					],
					notes: [
						'留言总开关关闭时，{seacms:gbooklist} 整块输出为空；前台固定只输出已审核留言。',
						'表单提交字段：userid、m_author、m_content、validate（开启验证码时必填）。'
					]
				}
			]
		},
		{
			id: 'global', name: '全局与基础', items: [
				{
					key: 'global-common', name: '全局通用标签', tag: '',
					desc: '所有模板均可使用的页面结构、站点信息、会员与数据统计标签。',
					refs: [
						{ g: '页面结构' },
						{ t: '{seacms:top}', d: '页面头部' },
						{ t: '{seacms:foot}', d: '页面尾部' },
						{ t: '{seacms:indexlink}', d: '首页链接' },
						{ t: '{seacms:topiclink}', d: '专题首页链接' },
						{ t: '{seacms:newslink}', d: '文章首页链接' },
						{ t: '{seacms:gbook}', d: '留言链接标签' },
						{ t: '{seacms:load head.html}', d: '载入附加模板文件' },
						{ g: '站点信息' },
						{ t: '{seacms:siteurl}', d: '网址' },
						{ t: '{seacms:sitename}', d: '站点名称' },
						{ t: '{seacms:des}', d: '站点描述' },
						{ t: '{seacms:sitenotice}', d: '站点公告/关键词' },
						{ t: '{seacms:sitepath}', d: '程序安装路径' },
						{ t: '{seacms:copyright}', d: '版权、备案信息，支持 HTML' },
						{ t: '{seacms:keywords}', d: '搜索关键字（后台设置）' },
						{ t: '{seacms:adfolder}', d: '广告文件夹名，默认 ads' },
						{ t: '{seacms:sitevisitjs}', d: '网站统计代码' },
						{ t: '{seacms:ewm}', d: '二维码图片地址' },
						{ t: '{seacms:kami}', d: '充值卡购买地址' },
						{ g: '会员与数据统计' },
						{ t: '{seacms:member}', d: '会员登录、注册区域' },
						{ t: '{seacms:vipname}', d: '会员用户名，静态模式无效' },
						{ t: '{seacms:vipid}', d: '会员 ID，静态模式无效' },
						{ t: '{seacms:vipgid}', d: '会员用户组 ID，静态模式无效' },
						{ t: '{seacms:allcount}', d: '网站视频数据总量' },
						{ t: '{seacms:daycount}', d: '当天更新视频数量' },
						{ t: '{seacms:allcountnews}', d: '网站文章数据总量' },
						{ t: '{seacms:daycountnews}', d: '当天更新文章数量' },
						{ g: '其他功能' },
						{ t: '{seacms:letterlist}', d: '首字母排序列表' },
						{ t: '{seacms:showhistory}', d: '我的观看历史显示/隐藏按钮，需配合 maxhistory 盒子' },
						{ t: '{seacms:currenttypeid}', d: '当前分类 ID，分类/内容/播放页有效' },
						{ t: '{seacms:strip}<html></html>{/seacms:strip}', d: '压缩移除多余空格、换行与制表符' }
					]
				},
				{
					key: 'slide', name: '幻灯片标签', tag: 'seacms:slide', prefix: 'seacms', single: true,
					desc: '输出首页幻灯片，width 与 height 控制幻灯片宽高。',
					params: [
						{ k: 'width', label: '宽度', type: 'text', def: '450', required: true },
						{ k: 'height', label: '高度', type: 'text', def: '233', required: true }
					],
					example: '{seacms:slide width=450 height=233}'
				},
				{
					key: 'maxhistory', name: '观看历史盒子', tag: 'seacms:maxhistory', prefix: 'seacms', single: true,
					desc: '观看历史盒子显示标签，配合 {seacms:showhistory} 使用。',
					params: [
						{ k: 'width', label: '宽度', type: 'text', def: '960', required: true },
						{ k: 'height', label: '高度', type: 'text', def: '190', required: true },
						{ k: 'num', label: '显示条数', type: 'text', def: '10', required: true },
						{ k: 'style', label: '样式', type: 'select', def: 'pic', opts: [['pic', '图片（pic）'], ['font', '文字（font）']] }
					],
					example: '{seacms:showhistory}\n{seacms:maxhistory width=960 height=190 num=10 style=pic}'
				},
				{
					key: 'hotkeywords', name: '热门搜索关键字', tag: 'seacms:hotkeywords', prefix: 'seacms', single: true,
					desc: '输出搜索次数最多的热门关键词，len 控制个数。',
					params: [
						{ k: 'len', label: '关键词个数', type: 'text', def: '5', required: true }
					],
					example: '{seacms:hotkeywords len=5}'
				},
				{
					key: 'if', name: 'IF 条件判断', special: 'if',
					desc: '支持 PHP 语句与多 elseif 判断，可在所有循环列表标签内使用。判断条件内的标签名需用双引号包裹。'
				},
				{
					key: 'custom-self', name: '自定义标签与 TAG 页', tag: '',
					desc: '调用后台自定义标签，以及 TAG 标签页专用变量。',
					refs: [
						{ g: '自定义标签' },
						{ t: '{self:tagname}', d: '调用后台「模板 → 自定义标签」中定义的标签' },
						{ g: 'TAG 标签页' },
						{ t: '{seacms:tag}', d: 'TAG 名称' },
						{ t: '{seacms:tagnum}', d: 'TAG 的数目' }
					],
					notes: [
						'自定义标签内容支持多个随机显示，使用 $$$ 分隔，例如 aa$$$bb$$$cc$$$dd。',
						'tagname 替换为后台自定义标签的实际标签名。'
					]
				},
				{
					key: 'ai-search', name: 'AI 搜索页标签', tag: '',
					desc: '独立 AI 搜索页模板 ai_search.html 专用标签，需在后台开启「AI 独立搜索」。',
					refs: [
						{ t: '{seacms:aisearchword}', d: '当前搜索词，已做 HTML 转义' },
						{ t: '{seacms:aisearch_urlword}', d: 'URL 编码后的搜索词' },
						{ t: '{seacms:aisearch_enabled}', d: 'AI 独立搜索是否开启，输出 1 或 0' }
					],
					notes: [
						'AI 总开关与 AI 独立搜索开关任一关闭时，页面显示「AI 搜索未开启」。',
						'对话接口为 ai_recommend.php?action=chat，携带 source=page 表示独立搜索页请求。'
					]
				},
				{
					key: 'diy', name: '万能调用模块', tag: '',
					desc: '动态调用任意内容，如新更新、热门排行等，替代传统自定义页面，实现免生成实时更新。',
					notes: [
						'重命名根目录下的 diy.php 为想要的名字，如 hot.php、new.php。',
						'在模板目录添加对应模板文件，如 hot.html、new.html，文件名与 PHP 文件名保持一致。',
						'访问 www.网址.com/new.php 查看效果；此模块支持缓存和多模板，与自定义页面模块互不干扰。'
					]
				}
			]
		},
		{
			id: 'member', name: '用户中心', items: [
				{
					key: 'member-vars', name: '会员资料变量', tag: '',
					desc: '仅在 /member 用户中心模块模板内生效的会员资料与页面变量。',
					refs: [
						{ g: '会员资料（所有用户中心页面可用）' },
						{ t: '{member:username}', d: '当前会员账户名' },
						{ t: '{member:userid}', d: '会员 ID' },
						{ t: '{member:group}', d: '会员组名称' },
						{ t: '{member:groupid}', d: '会员组 ID' },
						{ t: '{member:points}', d: '积分数量' },
						{ t: '{member:pointsname}', d: '积分名称' },
						{ t: '{member:email}', d: '会员邮箱' },
						{ t: '{member:phone}', d: '会员手机号，未绑定时为空' },
						{ t: '{member:logincount}', d: '登录次数' },
						{ t: '{member:vipendtime}', d: '会员到期时间' },
						{ t: '{member:pic}', d: '会员头像地址' },
						{ t: '{member:signhtml}', d: '签到按钮 HTML' },
						{ t: '{member:promolink}', d: '推广链接' },
						{ t: '{member:kamiurl}', d: '充值卡购买地址' },
						{ t: '{member:kamistyle}', d: '未配置充值卡地址时的隐藏样式' },
						{ t: '{member:exiturl}', d: '退出登录地址' },
						{ t: '{member:homeurl}', d: '网站首页地址' },
						{ t: '{member:curr}', d: '当前操作标识，与 action 参数一致' },
						{ t: '{member:loggedin}', d: '是否登录：1 登录，0 未登录' },
						{ t: '{member:year}', d: '当前年份' },
						{ t: '{member:sitename}', d: '站点名称' },
						{ t: '{member:tplurl}', d: '当前主题目录地址' },
						{ t: '{member:csrftoken}', d: 'CSRF 令牌，充值表单必须携带' },
						{ t: '{member:notice1}', d: '第一条站内通知内容' },
						{ t: '{member:notice1style}', d: '第一条通知显示/隐藏样式' },
						{ t: '{member:notice2}', d: '第二条站内通知内容' },
						{ t: '{member:notice2style}', d: '第二条通知显示/隐藏样式' },
						{ t: '{member:notice3}', d: '第三条站内通知内容' },
						{ t: '{member:notice3style}', d: '第三条通知显示/隐藏样式' },
						{ t: '{member:membermsg}', d: '管理员站内消息，保留换行' },
						{ t: '{member:membermsgstyle}', d: '站内消息显示/隐藏样式' },
						{ g: '页面专属变量（仅对应页面有效）' },
						{ t: '{member:msgbody}', d: '基本资料管理员留言内容' },
						{ t: '{member:vipoff1}', d: '1 个月会员组折扣系数' },
						{ t: '{member:vipoff3}', d: '3 个月会员组折扣系数' },
						{ t: '{member:vipoff6}', d: '6 个月会员组折扣系数' },
						{ t: '{member:vipoff12}', d: '12 个月会员组折扣系数' },
						{ t: '{member:oldpic}', d: '修改资料原头像路径' },
						{ t: '{member:upichidden}', d: '关闭头像上传时的隐藏样式' },
						{ t: '{member:vimg}', d: '验证码输入框与图片 HTML' },
						{ t: '{member:gbookstart}', d: '留言板开关：1 开启，0 关闭' },
						{ t: '{member:listcount}', d: '当前页收藏条数' },
						{ t: '{member:totalcount}', d: '列表数据总条数' },
						{ t: '{member:currt}', d: '充值记录当前筛选类型' },
						{ t: '{member:sum_card_points}', d: '充值卡充值积分总额' },
						{ t: '{member:sum_online_cny}', d: '在线充值人民币总额' },
						{ t: '{member:sum_online_usdt}', d: '在线充值 USDT 总额' },
						{ t: '{member:sum_dist_points}', d: '分销提成积分总额' },
						{ t: '{member:sum_sign_points}', d: '签到奖励积分总额' },
						{ t: '{member:sum_promo_points}', d: '推广链接奖励积分总额' },
						{ t: '{member:sum_reg_points}', d: '注册赠送积分总额' },
						{ t: '{member:pay_cny_points}', d: '人民币兑积分比例' },
						{ t: '{member:pay_usdt_points}', d: 'USDT 兑积分比例' },
						{ t: '{member:pay_min_money}', d: '单笔最小充值金额' },
						{ t: '{member:pay_max_money}', d: '单笔最大充值金额' },
						{ t: '{member:pay_channels}', d: '支付方式单选框 HTML' },
						{ t: '{member:pay_presets}', d: '金额快捷按钮 HTML' },
						{ t: '{member:pay_disabled}', d: '无可用支付方式时输出 disabled' },
						{ t: '{member:pay_empty_style}', d: '无支付方式时显示样式' },
						{ t: '{member:pay_form_style}', d: '有支付方式时表单显示样式' },
						{ t: '{member:pay_rate_hint}', d: '积分兑换比例提示文案' },
						{ t: '{member:pay_limit_hint}', d: '单笔限额提示文案' },
						{ t: '{member:vimg_js}', d: '验证码区域 JSON 字符串' },
						{ g: '分页与操作' },
						{ t: '[member:pager len=5]', d: '统一分页条，len 控制页码数量' },
						{ t: '{member:page}', d: '当前页码' },
						{ t: '{member:pagecount}', d: '总页数' },
						{ t: '{member:total}', d: '数据总条数' },
						{ t: '{member:pagesize}', d: '每页条数' }
					]
				},
				{
					key: 'member-favorite', name: '我的收藏循环', tag: 'member:favorite', prefix: 'favorite',
					desc: '用户中心「我的收藏」列表循环，空数据时使用 {member:favorite-empty}。',
					vars: [v('id', '收藏 ID'), v('vid', '影片 ID'), v('name', '影片名称'), v('link', '影片链接'), v('pic', '影片图片'), v('hit', '点击量'), v('state', '连载状态'), v('note', '备注'), v('time', '收藏时间'), v('delurl', '取消收藏链接')],
					example: '{member:favorite}\n  <a href="[favorite:link]"><img src="[favorite:pic]">[favorite:name]</a>\n  <em>[favorite:time]</em>\n  <a href="[favorite:delurl]">取消收藏</a>\n{/member:favorite}\n{member:favorite-empty}<p>暂无收藏</p>{/member:favorite-empty}'
				},
				{
					key: 'member-buy', name: '视频购买循环', tag: 'member:buy', prefix: 'buy',
					desc: '用户中心「视频购买」记录循环。',
					vars: [v('vid', '影片 ID'), v('name', '影片名称'), v('link', '影片链接'), v('pic', '影片图片'), v('hit', '点击量'), v('state', '连载状态'), v('note', '备注'), v('time', '购买时间')],
					example: '{member:buy}\n  <a href="[buy:link]">[buy:name]</a>\n  <em>[buy:time]</em>\n{/member:buy}'
				},
				{
					key: 'member-membership', name: '会员购买循环', tag: 'member:membership', prefix: 'membership',
					desc: '用户中心「会员购买记录」循环。',
					vars: [v('time', '购买时间'), v('mon', '购买月数'), v('points', '消耗积分'), v('gname', '会员组名称')],
					example: '{member:membership}\n  <span>[membership:time]</span>\n  <span>[membership:gname]</span>\n  <span>[membership:mon] 个月</span>\n  <span>[membership:points]</span>\n{/member:membership}'
				},
				{
					key: 'member-recharge', name: '充值记录循环', tag: 'member:recharge', prefix: 'recharge',
					desc: '用户中心「充值记录」循环，包含充值卡、在线支付、分销、签到、推广、注册赠送等类型。',
					vars: [v('time', '充值时间'), v('type', '充值类型名称'), v('typeclass', '类型样式类名'), v('channel', '支付渠道'), v('amount', '金额/积分，已格式化'), v('points', '积分数量'), v('status', '订单状态名称'), v('statusclass', '状态样式类名'), v('orderno', '订单号'), v('remark', '备注')],
					example: '{member:recharge}\n  <tr>\n    <td>[recharge:time]</td>\n    <td class="[recharge:typeclass]">[recharge:type]</td>\n    <td>[recharge:amount]</td>\n    <td>[recharge:points]</td>\n    <td class="[recharge:statusclass]">[recharge:status]</td>\n  </tr>\n{/member:recharge}\n{member:recharge-empty}<tr><td colspan="7">暂无充值记录</td></tr>{/member:recharge-empty}'
				},
				{
					key: 'member-gb', name: '我的留言循环', tag: 'member:gb', prefix: 'gb',
					desc: '用户中心「我的留言」循环。',
					vars: [v('id', '留言 ID'), v('title', '留言标题'), v('msg', '留言内容'), v('time', '留言时间'), v('delurl', '删除链接')],
					example: '{member:gb}\n  <h4>[gb:title]</h4>\n  <p>[gb:msg]</p>\n  <em>[gb:time]</em>\n{/member:gb}'
				},
				{
					key: 'member-comment', name: '我的评论循环', tag: 'member:comment', prefix: 'comment',
					desc: '用户中心「我的评论」循环。',
					vars: [v('id', '评论 ID'), v('title', '内容标题'), v('link', '内容链接'), v('msg', '评论内容'), v('time', '评论时间'), v('delurl', '删除链接')],
					example: '{member:comment}\n  <a href="[comment:link]">[comment:title]</a>\n  <p>[comment:msg]</p>\n  <em>[comment:time]</em>\n{/member:comment}'
				},
				{
					key: 'member-reply', name: '回复我的循环', tag: 'member:reply', prefix: 'reply',
					desc: '用户中心「回复我的」循环。',
					vars: [v('id', '回复 ID'), v('vid', '内容 ID'), v('mtype', '内容类型'), v('title', '内容标题'), v('link', '内容链接'), v('time', '回复时间'), v('origin', '原评论内容'), v('msg', '回复内容'), v('username', '回复人'), v('replyurl', '回复链接')],
					example: '{member:reply}\n  <strong>[reply:username]</strong>\n  <p>[reply:msg]</p>\n  <em>[reply:time]</em>\n{/member:reply}'
				},
				{
					key: 'member-err', name: '我的报错循环', tag: 'member:err', prefix: 'err',
					desc: '用户中心「我的报错」循环。',
					vars: [v('id', '报错 ID'), v('title', '内容标题'), v('link', '内容链接'), v('msg', '报错内容'), v('time', '报错时间'), v('replytext', '回复内容'), v('delurl', '删除链接')],
					example: '{member:err}\n  <a href="[err:link]">[err:title]</a>\n  <p>[err:msg]</p>\n  <em>[err:time]</em>\n{/member:err}'
				},
				{
					key: 'member-grouplist', name: '会员组升级循环', tag: 'member:grouplist', prefix: 'grouplist',
					desc: '用户中心可升级/可续费会员组循环。',
					vars: [v('gid', '会员组 ID'), v('gname', '会员组名称'), v('upgrade', '升级/续费标识'), v('label', '会员组标签')],
					example: '{member:grouplist}\n  <span>[grouplist:gname]</span>\n  <em>[grouplist:label]</em>\n{/member:grouplist}'
				},
				{
					key: 'member-fx-vars', name: '分销中心变量', tag: '',
					desc: '分销中心页面可用的身份、账户、团队与提现变量。',
					refs: [
						{ g: '身份与配置' },
						{ t: '{member:fx_enabled}', d: '分销功能是否开启：1/0' },
						{ t: '{member:fx_curr}', d: '分销中心模块标识，固定为 fx' },
						{ t: '{member:fx_tab}', d: '当前分销页面标识' },
						{ t: '{member:fx_status}', d: '分销身份状态名称' },
						{ t: '{member:fx_grade}', d: '分销等级名称' },
						{ t: '{member:fx_invite_code}', d: '我的邀请码' },
						{ t: '{member:fx_invite_link}', d: '我的邀请链接' },
						{ t: '{member:fx_share_text}', d: '推广分享文案' },
						{ t: '{member:fx_parent}', d: '上级分销员用户名' },
						{ t: '{member:fx_has_parent}', d: '是否已绑定上级：1/0' },
						{ t: '{member:fx_can_bind}', d: '当前是否允许补绑上级：1/0' },
						{ t: '{member:fx_register_days}', d: '注册后可绑定上级的天数' },
						{ t: '{member:fx_email}', d: '当前会员邮箱' },
						{ t: '{member:fx_wait_title}', d: '未开通页标题' },
						{ t: '{member:fx_reason}', d: '分销开通/审核提示信息' },
						{ t: '{member:fx_consume}', d: '已消费金额' },
						{ t: '{member:fx_threshold}', d: '开通分销所需消费门槛' },
						{ t: '{member:fx_progress}', d: '消费达标进度百分比' },
						{ t: '{member:fx_observe_days}', d: '佣金观察期天数' },
						{ t: '{member:fx_newbie_observe_days}', d: '新用户观察期天数' },
						{ g: '账户与团队' },
						{ t: '{member:fx_total}', d: '累计佣金（元）' },
						{ t: '{member:fx_pending}', d: '待结算佣金（元）' },
						{ t: '{member:fx_available}', d: '可提现余额（元）' },
						{ t: '{member:fx_frozen}', d: '提现冻结金额（元）' },
						{ t: '{member:fx_withdrawn}', d: '已提现金额（元）' },
						{ t: '{member:fx_negative}', d: '负余额（元）' },
						{ t: '{member:fx_points_converted}', d: '佣金兑换积分累计金额（元）' },
						{ t: '{member:fx_min_withdraw}', d: '最低提现金额（元）' },
						{ t: '{member:fx_exchange_rate}', d: '积分兑换比例' },
						{ t: '{member:fx_team1}', d: '一级团队人数' },
						{ t: '{member:fx_team2}', d: '二级团队人数' },
						{ t: '{member:fx_team3}', d: '三级团队人数' },
						{ t: '{member:fx_team_total}', d: '当前层级团队总人数' },
						{ t: '{member:fx_level}', d: '当前查看的团队层级：1/2/3' },
						{ t: '{member:fx_st}', d: '佣金状态筛选值' },
						{ t: '{member:fx_commission_total}', d: '佣金记录总条数' },
						{ t: '{member:fx_withdraw_total}', d: '提现记录总条数' }
					]
				},
				{
					key: 'member-fx-team', name: '分销团队循环', tag: 'member:fx_team', prefix: 'fx_team',
					desc: '分销中心「我的团队」成员循环。',
					vars: [v('name', '成员名称'), v('level', '团队层级'), v('regtime', '注册时间'), v('bindtime', '绑定时间'), v('active', '消费状态文案'), v('activeclass', '消费状态样式类'), v('contribute', '贡献佣金')],
					example: '{member:fx_team}\n  <span>[fx_team:name]</span>\n  <em>[fx_team:level]</em>\n{/member:fx_team}'
				},
				{
					key: 'member-fx-commission', name: '佣金明细循环', tag: 'member:fx_commission', prefix: 'fx_commission',
					desc: '分销中心「佣金明细」循环。',
					vars: [v('time', '时间'), v('order', '订单号'), v('buyer', '购买人'), v('level', '佣金层级'), v('base', '计算基数'), v('rate', '佣金比例'), v('amount', '佣金金额'), v('status', '状态名称'), v('statusclass', '状态样式类'), v('settle', '结算时间')],
					example: '{member:fx_commission}\n  <tr>\n    <td>[fx_commission:time]</td>\n    <td>[fx_commission:buyer]</td>\n    <td>[fx_commission:amount]</td>\n    <td class="[fx_commission:statusclass]">[fx_commission:status]</td>\n  </tr>\n{/member:fx_commission}'
				},
				{
					key: 'member-fx-withdraw', name: '提现记录循环', tag: 'member:fx_withdraw', prefix: 'fx_withdraw',
					desc: '分销中心「提现记录」循环，可撤销的提现单会输出 cancel_html。',
					vars: [v('id', '提现 ID'), v('no', '提现单号'), v('time', '申请时间'), v('amount', '提现金额'), v('fee', '手续费'), v('real', '实际到账'), v('channel', '收款方式'), v('status', '状态名称'), v('statusclass', '状态样式类'), v('can_cancel', '是否可撤销'), v('cancel_html', '撤销按钮表单')],
					example: '{member:fx_withdraw}\n  <tr>\n    <td>[fx_withdraw:time]</td>\n    <td>[fx_withdraw:amount]</td>\n    <td>[fx_withdraw:status]</td>\n    <td>[fx_withdraw:cancel_html]</td>\n  </tr>\n{/member:fx_withdraw}'
				},
				{
					key: 'login-register', name: '登录与注册页变量', tag: '',
					desc: '登录页 login.html 与注册页 reg.html 专用变量，均可在 IF 判断前直接使用。',
					refs: [
						{ g: '登录页 {login:xxx}' },
						{ t: '{login:action}', d: '登录表单提交地址' },
						{ t: '{login:captcha}', d: '是否开启图形验证码：1/0' },
						{ t: '{login:findpwd}', d: '是否显示忘记密码入口：1/0' },
						{ t: '{login:regurl}', d: '注册页链接' },
						{ t: '{login:getpwdurl}', d: '找回密码页链接' },
						{ t: '{login:ssocount}', d: '已启用的三方登录渠道数量' },
						{ t: '{login:sso}', d: '全部已启用渠道的登录按钮组' },
						{ t: '{login:sso:wechat}', d: '单个渠道按钮，可用 wechat、qq、weibo、douyin、alipay、google、apple' },
						{ g: '注册页 {register:xxx}' },
						{ t: '{register:action}', d: '注册表单提交地址' },
						{ t: '{register:captcha}', d: '是否显示图形验证码：1/0' },
						{ t: '{register:ref}', d: '是否显示邀请码输入框：1/0' },
						{ t: '{register:refvalue}', d: '邀请码回填值' },
						{ t: '{register:sms}', d: '是否启用短信验证通道：1/0' },
						{ t: '{register:mail}', d: '是否启用邮件验证通道：1/0' },
						{ t: '{register:verify}', d: '是否启用注册验证逻辑' },
						{ t: '{register:loginurl}', d: '已有账号登录链接' },
						{ t: '{register:ssocount}', d: '已启用的三方登录渠道数量' },
						{ t: '{register:sso}', d: '全部已启用渠道的登录按钮组' },
						{ t: '{register:sso:wechat}', d: '单个渠道按钮' }
					],
					notes: [
						'登录表单必须包含隐藏域 <input type="hidden" name="dopost" value="login" />，否则提交后只会重新显示登录页。',
						'登录页模板位于 templets/主题/html/login.html，注册页模板位于 templets/主题/html/reg.html。',
						'三方登录按钮 HTML 由系统生成，未开启的渠道不会输出任何内容。'
					]
				}
			]
		}
	];
	/* ---------------- 索引与渲染 ---------------- */
	var activeItem = null;

	LG_CATS.forEach(function (cat) {
		cat.items.forEach(function (it) {
			it.cat = cat;
		});
	});

	function itemText(it) {
		var s = (it.name || '') + ' ' + (it.key || '') + ' ' + (it.tag || '') + ' ' + (it.desc || '');
		if (it.refs) {
			it.refs.forEach(function (r) {
				if (!r.g) { s += ' ' + r.t + ' ' + r.d; }
			});
		}
		return s.toLowerCase();
	}

	function fillSelect(sel, list) {
		var html = '<option value="all">选择分类追加</option>';
		list.forEach(function (t) {
			html += '<option value="' + esc(t.id) + '">' + esc(t.name) + '</option>';
		});
		sel.innerHTML = html;
	}

	function populateSelects() {
		var nodes;
		nodes = document.querySelectorAll('#lgDetail select[data-cat]');
		Array.prototype.forEach.call(nodes, function (sel) {
			fillSelect(sel, sel.getAttribute('data-tptype') === '1' ? LG_NEWSTYPES : LG_TYPES);
		});
		nodes = document.querySelectorAll('#lgDetail select[data-topic]');
		Array.prototype.forEach.call(nodes, function (sel) {
			var html = '<option value="all">选择专题追加</option>';
			LG_TOPICS.forEach(function (t) {
				html += '<option value="' + esc(t.id) + '">' + esc(t.name) + '</option>';
			});
			html += '<option value="__all__">全部专题（all）</option>';
			sel.innerHTML = html;
		});
	}

	function renderNav(keyword) {
		var kw = (keyword || '').trim().toLowerCase();
		var html = '';
		var count = 0;
		LG_CATS.forEach(function (cat) {
			var items = cat.items.filter(function (it) {
				return !kw || itemText(it).indexOf(kw) > -1;
			});
			if (!items.length) { return; }
			html += '<div class="lg-navgroup"><div class="lg-navtitle">' + esc(cat.name) + '</div>';
			items.forEach(function (it) {
				count++;
				html += '<button type="button" class="lg-navitem' + (activeItem && activeItem.key === it.key ? ' active' : '') + '" data-key="' + esc(it.key) + '">'
					+ '<span>' + esc(it.name) + '</span><em>' + esc(it.tag || '参考') + '</em></button>';
			});
			html += '</div>';
		});
		document.getElementById('lgNav').innerHTML = html || '<div class="lg-empty">没有匹配的标签</div>';
		return count;
	}

	function renderHead(item) {
		var syn = '{' + item.tag + (item.single ? '' : ' ...') + '}';
		var html = '<div class="lg-cardhead"><div class="lg-crumb">' + esc(item.cat.name) + ' / 标签向导</div><h2>' + esc(item.name) + '</h2>';
		if (item.desc) { html += '<p>' + esc(item.desc) + '</p>'; }
		if (item.tag) {
			html += '<div class="lg-syntax"><code>{' + esc(item.tag) + (item.single ? '' : ' ...') + '}</code>'
				+ '<button type="button" class="lg-mini" style="margin-top:0" data-copy="' + esc(syn) + '">复制</button></div>';
		}
		return html + '</div>';
	}

	function renderParams(item) {
		if (!item.params || !item.params.length) { return ''; }
		var html = '<div class="lg-section"><h3>参数设置</h3><div class="lg-fields">';
		item.params.forEach(function (p) {
			html += '<div class="lg-field"><label>' + esc(p.label) + '</label>';
			if (p.type === 'select') {
				html += '<select data-p="' + esc(p.k) + '">';
				p.opts.forEach(function (o) {
					html += '<option value="' + esc(o[0]) + '"' + (o[0] === p.def ? ' selected' : '') + '>' + esc(o[1]) + '</option>';
				});
				html += '</select>';
			} else if (p.type === 'cat') {
				html += '<div class="lg-catrow"><select data-cat="' + esc(p.k) + '" data-tptype="' + (p.catType || 0) + '"></select>'
					+ '<input type="text" data-p="' + esc(p.k) + '" value="' + esc(p.def || '') + '"></div>';
			} else if (p.type === 'topic') {
				html += '<div class="lg-catrow"><select data-topic="' + esc(p.k) + '"></select>'
					+ '<input type="text" data-p="' + esc(p.k) + '" value="' + esc(p.def || '') + '"></div>';
			} else if (p.type === 'check') {
				html += '<label class="lg-inline"><input type="checkbox" data-pcheck="' + esc(p.k) + '" value="' + esc(p.v || '1') + '"> ' + esc(p.checkLabel || '启用') + '</label>';
			} else {
				html += '<input type="text" data-p="' + esc(p.k) + '" value="' + esc(p.def || '') + '">';
			}
			if (p.hint) { html += '<span class="lg-hint">' + esc(p.hint) + '</span>'; }
			html += '</div>';
		});
		return html + '</div></div>';
	}

	function renderVars(item) {
		if (!item.vars || !item.vars.length) { return ''; }
		var html = '<div class="lg-section"><h3>选择输出变量</h3><div class="lg-vars">';
		item.vars.forEach(function (x) {
			if (x.g) {
				html += '<div class="lg-vargroup">' + esc(x.g) + '</div>';
				return;
			}
			html += '<div class="lg-var"><label><input type="checkbox" data-v="' + esc(x.c) + '"><span>' + esc(x.d) + '</span></label>'
				+ '<code>[' + esc(item.prefix) + ':' + esc(x.c) + ']</code>';
			if (x.len) {
				html += '<input type="number" min="1" class="lg-len" data-vlen="' + esc(x.c) + '" value="' + x.len + '" title="截取长度">';
			}
			if (x.style) {
				html += '<select class="lg-style" data-vstyle="' + esc(x.c) + '" title="时间格式">'
					+ '<option value="">时间格式</option><option value="yyyy-mm-dd">yyyy-mm-dd</option>'
					+ '<option value="yy-mm-dd">yy-mm-dd</option><option value="mm-dd">mm-dd</option></select>';
			}
			html += '</div>';
		});
		html += '</div>';
		if (item.pagination) {
			html += '<label class="lg-pageopt"><input type="checkbox" data-page="1" ' + (item.pagination.def === false ? '' : 'checked') + '> 同时输出分页标签'
				+ ' <input type="number" min="1" class="lg-len" data-pagelen value="' + item.pagination.len + '">（分页标签需放在循环外）</label>';
		}
		return html + '</div>';
	}

	function renderOutput(item) {
		return '<div class="lg-section"><h3>' + (item.single ? '生成标签' : '生成标签代码') + '</h3>'
			+ '<div class="lg-actions"><button type="button" class="lg-btn" data-gen="1">' + (item.single ? '生成标签' : '生成代码') + '</button>'
			+ '<button type="button" class="lg-btn ghost" data-reset="1">重置</button></div>'
			+ '<textarea id="lgOut" class="lg-out" readonly placeholder="点击生成按钮后，这里会输出可直接粘贴到模板中的代码"></textarea>'
			+ '<button type="button" class="lg-mini" data-copy-target="lgOut">复制代码</button></div>';
	}

	function renderRefList(title, refs) {
		var html = '<div class="lg-section"><h3>' + esc(title) + '</h3>';
		var groups = [];
		var cur = null;
		refs.forEach(function (r) {
			if (r.g || !cur) {
				cur = { title: r.g || '', items: [] };
				groups.push(cur);
				if (r.g) { return; }
			}
			cur.items.push(r);
		});
		groups.forEach(function (g) {
			if (g.title) { html += '<div class="lg-refgroup">' + esc(g.title) + '</div>'; }
			html += '<div class="lg-taglist">';
			g.items.forEach(function (r) {
				html += '<button type="button" class="lg-tagitem" data-copy="' + esc(r.t) + '"><code>' + esc(r.t) + '</code><span>' + esc(r.d) + '</span><em>复制</em></button>';
			});
			html += '</div>';
		});
		return html + '</div>';
	}

	function renderNotes(notes) {
		if (!notes || !notes.length) { return ''; }
		var html = '<div class="lg-section"><h3>使用说明</h3><ul class="lg-notes">';
		notes.forEach(function (n) { html += '<li>' + esc(n) + '</li>'; });
		return html + '</ul></div>';
	}

	function renderGenerator(item) {
		var html = renderParams(item) + renderVars(item) + renderOutput(item);
		if (item.pageVars && item.pageVars.length) { html += renderRefList('分页变量与分页标签', item.pageVars); }
		if (item.example) { html += '<div class="lg-section"><h3>参考示例</h3><pre class="lg-code">' + esc(item.example) + '</pre></div>'; }
		if (item.notes) { html += renderNotes(item.notes); }
		return html;
	}

	function renderIf() {
		var html = '<div class="lg-section"><h3>条件设置</h3><div class="lg-fields">'
			+ '<div class="lg-field"><label>判断条件</label><input type="text" id="lgIfCond" value="&quot;[videolist:i]&quot;%2==0">'
			+ '<span class="lg-hint">判断条件内的标签名需用双引号包裹，如 &quot;[videolist:i]&quot;</span></div></div>'
			+ '<label class="lg-blocklabel">条件成立时输出</label><textarea id="lgIfThen" class="lg-out small" rows="3"><li>[videolist:name]</li></textarea>'
			+ '<label class="lg-blocklabel">否则输出（可留空）</label><textarea id="lgIfElse" class="lg-out small" rows="3"><li>[videolist:name]</li></textarea>'
			+ '</div>';
		html += '<div class="lg-section"><h3>生成 IF 标签</h3><div class="lg-actions"><button type="button" class="lg-btn" id="lgIfGen">生成代码</button></div>'
			+ '<textarea id="lgOut" class="lg-out" rows="8" readonly></textarea><button type="button" class="lg-mini" data-copy-target="lgOut">复制代码</button></div>';
		html += renderRefList('常用示例', [
			{ g: '单条件判断' },
			{ t: '{if:"[videolist:i]"%2==0}<li class="odd">[videolist:name]</li>{end if}', d: '奇偶行判断' },
			{ t: '{if:"{playpage:name}"=测试}<span>测试影片</span>{end if}', d: '判断字符串相等' },
			{ g: '多条件判断' },
			{ t: '{if:"[videolist:i]"*2==6}<b>6</b>{elseif:"[videolist:i]"%3==0}<b>3的倍数</b>{else}<b>其它</b>{end if}', d: 'elseif 多分支' },
			{ t: '{if:"[videolist:time style=yyyy-mm-dd]"==date(\'Y-m-d\')} color="red"{end if}[videolist:time style=mm-dd]', d: '判断当日更新' },
			{ g: '嵌套判断' },
			{ t: '{if:[videolist:i]%2==0}<b>[videolist:name]</b>{subif:[videolist:i]%3==0}<em>3的倍数</em>{end subif}{end if}', d: 'if 内嵌 subif' }
		]);
		return html;
	}

	function renderCaslist() {
		var dims = [['type', '分类'], ['area', '地区'], ['year', '年份'], ['letter', '首字母'], ['lang', '语言'], ['jq', '剧情分类'], ['state', '连载状态'], ['ver', '视频版本'], ['money', '收费']];
		var html = '<div class="lg-section"><h3>筛选维度</h3><div class="lg-fields"><div class="lg-field"><label>选择维度</label><select id="lgCasType">';
		dims.forEach(function (d) {
			html += '<option value="' + d[0] + '">' + d[1] + '（' + d[0] + 'caslist）</option>';
		});
		html += '</select><span class="lg-hint">不同维度对应不同标签名，如 {seacms:typecaslist}</span></div></div></div>';
		html += '<div class="lg-section"><h3>选择输出变量</h3><div class="lg-vars">'
			+ '<div class="lg-var"><label><input type="checkbox" data-cv="i"><span>菜单项排序位</span></label><code>[caslist:i]</code></div>'
			+ '<div class="lg-var"><label><input type="checkbox" data-cv="value" checked><span>菜单项名称</span></label><code>[caslist:value]</code></div>'
			+ '<div class="lg-var"><label><input type="checkbox" data-cv="link"><span>菜单项链接</span></label><code>[caslist:link]</code></div>'
			+ '</div></div>';
		html += '<div class="lg-section"><h3>生成标签代码</h3><div class="lg-actions"><button type="button" class="lg-btn" id="lgCasGen">生成代码</button></div>'
			+ '<textarea id="lgOut" class="lg-out" readonly></textarea><button type="button" class="lg-mini" data-copy-target="lgOut">复制代码</button></div>';
		html += '<div class="lg-section"><h3>参考示例</h3><pre class="lg-code">{seacms:typecaslist}\n  [typecaslist:value]\n{/seacms:typecaslist}\n\n{seacms:areacaslist}\n  [areacaslist:value]\n{/seacms:areacaslist}</pre></div>';
		return html;
	}

	function renderDetail(item) {
		var html = '<div class="lg-card">' + renderHead(item);
		if (item.special === 'if') { html += renderIf(); }
		else if (item.special === 'caslist') { html += renderCaslist(); }
		else if (item.refs || item.notes) { html += (item.refs ? renderRefList('标签参考', item.refs) : '') + renderNotes(item.notes); }
		else { html += renderGenerator(item); }
		html += '</div>';
		document.getElementById('lgDetail').innerHTML = html;
		populateSelects();
	}

	function setOut(text) {
		var t = document.getElementById('lgOut');
		if (!t) { return; }
		t.value = text;
		try { t.focus(); t.setSelectionRange(0, 0); } catch (e) { }
		toast('已生成标签代码');
	}

	function collectParams(item) {
		var attrs = [];
		if (!item.params) { return attrs; }
		item.params.forEach(function (p) {
			if (p.type === 'check') {
				var cb = document.querySelector('#lgDetail [data-pcheck="' + p.k + '"]');
				if (cb && cb.checked) { attrs.push(p.k + '=' + (p.v || '1')); }
				return;
			}
			var el = document.querySelector('#lgDetail [data-p="' + p.k + '"]');
			if (!el) { return; }
			var val = (el.value || '').trim();
			if (val === '') { return; }
			if (!p.required && p.def !== undefined && val === p.def) { return; }
			attrs.push(p.k + '=' + val);
		});
		return attrs;
	}

	function genItem(item) {
		if (!item || !item.tag) { return; }
		var attrs = collectParams(item);
		var open = '{' + item.tag + (attrs.length ? ' ' + attrs.join(' ') : '') + '}';
		if (item.single) { setOut(open); return; }
		var lines = [open];
		if (item.vars) {
			item.vars.forEach(function (x) {
				if (x.g) { return; }
				var cb = document.querySelector('#lgDetail [data-v="' + x.c + '"]');
				if (!cb || !cb.checked) { return; }
				var code = '[' + item.prefix + ':' + x.c;
				var lenEl = document.querySelector('#lgDetail [data-vlen="' + x.c + '"]');
				if (lenEl && lenEl.value !== '' && String(x.len) !== lenEl.value) { code += ' len=' + lenEl.value; }
				var stEl = document.querySelector('#lgDetail [data-vstyle="' + x.c + '"]');
				if (stEl && stEl.value) { code += ' style=' + stEl.value; }
				lines.push('  ' + code + ']');
			});
		}
		if (item.inner) {
			item.inner.split('\n').forEach(function (l) { lines.push(l ? '  ' + l : ''); });
		}
		lines.push('{/' + item.tag + '}');
		if (item.pagination) {
			var pcb = document.querySelector('#lgDetail [data-page="1"]');
			if (pcb && pcb.checked) {
				var plen = document.querySelector('#lgDetail [data-pagelen]');
				var len = plen ? plen.value : '';
				var code2;
				if (item.pagination.pattern === 'memberPager') {
					code2 = '[member:pager' + (len && len !== '5' ? ' len=' + len : '') + ']';
				} else {
					code2 = '[' + item.prefix + ':pagenumber' + (len && String(item.pagination.len) !== len ? ' len=' + len : '') + ']';
				}
				lines.push('');
				lines.push(code2);
			}
		}
		setOut(lines.join('\n'));
	}

	function genIf() {
		var cond = (document.getElementById('lgIfCond').value || '').trim();
		var then = document.getElementById('lgIfThen').value;
		var els = document.getElementById('lgIfElse').value;
		var out = '{if:' + cond + '}\n' + then;
		if (els.replace(/\s/g, '') !== '') { out += '\n{else}\n' + els; }
		out += '\n{end if}';
		setOut(out);
	}

	function genCaslist() {
		var key = document.getElementById('lgCasType').value;
		var prefix = key + 'caslist';
		var lines = ['{seacms:' + prefix + '}'];
		['i', 'value', 'link'].forEach(function (n) {
			var cb = document.querySelector('#lgDetail [data-cv="' + n + '"]');
			if (cb && cb.checked) { lines.push('  [' + prefix + ':' + n + ']'); }
		});
		if (lines.length === 1) { lines.push('  [' + prefix + ':value]'); }
		lines.push('{/seacms:' + prefix + '}');
		setOut(lines.join('\n'));
	}

	/* ---------------- 复制与交互 ---------------- */
	var toastTimer = null;
	function toast(msg) {
		var t = document.getElementById('lgToast');
		t.textContent = msg;
		t.className = 'lg-toast show';
		clearTimeout(toastTimer);
		toastTimer = setTimeout(function () { t.className = 'lg-toast'; }, 1600);
	}

	function copyText(text) {
		if (!text) { return; }
		var ta = document.createElement('textarea');
		ta.value = text;
		ta.style.position = 'fixed';
		ta.style.left = '-9999px';
		document.body.appendChild(ta);
		ta.select();
		var ok = false;
		try { ok = document.execCommand('copy'); } catch (e) { }
		document.body.removeChild(ta);
		if (!ok && navigator.clipboard) {
			navigator.clipboard.writeText(text);
			ok = true;
		}
		toast(ok ? '已复制到剪贴板' : '复制失败，请手动选择复制');
	}

	function appendValue(input, val) {
		if (!input) { return; }
		if (val === 'all' || val === '__all__') { input.value = 'all'; return; }
		var parts = (input.value && input.value !== 'all') ? input.value.split(',') : [];
		if (parts.indexOf(val) === -1) { parts.push(val); }
		input.value = parts.join(',');
	}

	function activate(key) {
		var found = null;
		LG_CATS.forEach(function (cat) {
			cat.items.forEach(function (it) { if (it.key === key) { found = it; } });
		});
		if (!found) { return; }
		activeItem = found;
		renderNav(document.getElementById('lgSearch').value);
		renderDetail(found);
		document.getElementById('lgDetail').scrollIntoView({ block: 'nearest' });
	}

	function init() {
		var first = LG_CATS[0].items[0];
		activeItem = first;
		renderNav('');
		renderDetail(first);

		document.getElementById('lgNav').addEventListener('click', function (e) {
			var btn = e.target.closest ? e.target.closest('.lg-navitem') : null;
			if (!btn) { return; }
			activate(btn.getAttribute('data-key'));
		});

		var searchEl = document.getElementById('lgSearch');
		searchEl.addEventListener('input', function () {
			searchEl.parentNode.classList.toggle('has-kw', this.value.trim() !== '');
			renderNav(this.value);
		});
		document.getElementById('lgSearchReset').addEventListener('click', function () {
			searchEl.value = '';
			searchEl.parentNode.classList.remove('has-kw');
			renderNav('');
			searchEl.focus();
		});

		document.getElementById('lgDetail').addEventListener('click', function (e) {
			var t = e.target;
			if (!t.closest) { return; }
			var gen = t.closest('[data-gen]');
			if (gen) { genItem(activeItem); return; }
			var reset = t.closest('[data-reset]');
			if (reset) { renderDetail(activeItem); return; }
			var copyBtn = t.closest('[data-copy]');
			if (copyBtn) { copyText(copyBtn.getAttribute('data-copy')); return; }
			var copyTarget = t.closest('[data-copy-target]');
			if (copyTarget) {
				var out = document.getElementById(copyTarget.getAttribute('data-copy-target'));
				if (out) { copyText(out.value); }
				return;
			}
			if (t.id === 'lgIfGen') { genIf(); return; }
			if (t.id === 'lgCasGen') { genCaslist(); return; }
		});

		document.getElementById('lgDetail').addEventListener('change', function (e) {
			var sel = e.target;
			if (!sel.getAttribute) { return; }
			var catKey = sel.getAttribute('data-cat');
			if (catKey) {
				var input = document.querySelector('#lgDetail [data-p="' + catKey + '"]');
				appendValue(input, sel.value);
				sel.selectedIndex = 0;
				return;
			}
			var topicKey = sel.getAttribute('data-topic');
			if (topicKey) {
				var tinput = document.querySelector('#lgDetail [data-p="' + topicKey + '"]');
				appendValue(tinput, sel.value);
				sel.selectedIndex = 0;
			}
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();

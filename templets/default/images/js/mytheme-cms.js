/* 评分展示：1 颗星 = 1 分（含半星），数值为站点平均分 */
function mtScoreWords(v){
	return v > 4 ? '力荐' : v > 3 ? '推荐' : v > 2 ? '还行' : v > 1 ? '较差' : v > 0 ? '很差' : '';
}
function mtScorePaint(v){
	var $r = $('#rating');
	if (!$r.length) { return; }
	$r.find('.branch').text(v > 0 ? v.toFixed(1) : '暂无');
	$r.find('ul.rating li').each(function (i) {
		var n = i + 1;
		var cls = n <= v ? 'fa-star' : (n - 0.5 <= v ? 'fa-star-half-o' : 'fa-star-o');
		$(this).find('.fa').removeClass('fa-star fa-star-half-o fa-star-o').addClass(cls);
	});
	$r.find('#ratewords').text(mtScoreWords(v));
}
function mtScoreText(r){
	return typeof r === 'string' ? r : ((r && typeof r.responseText === 'string') ? r.responseText : '');
}
function mtSyncScore(){
	var $r = $('#rating');
	if (!$r.length) { return; }
	var id = $r.attr('data-id');
	MyTheme.Ajax("/include/ajax.php?id=" + id + "&action=videoscore&timestamp=" + new Date().getTime(), 'get', 'text', '', function (r) {
		var arr;
		try { arr = JSON.parse(mtScoreText(r).replace(/^\s+|\s+$/g, '')); } catch (e) { return; }
		if (!arr || arr.length < 4) { return; }
		var v = arr[3] > 0 ? Math.round(arr[2] / arr[3] * 10) / 10 : 0;
		window.mtScoreAvg = v;
		mtScorePaint(v);
	});
}

var Myui = {
	'Score':function(){
		var hadpingfen = 0;
		$("ul.rating li").each(function(i) {
			var $title = $(this).attr("title");
			var $lis = $("ul.rating li");
			var num = $(this).index();
			var n = num + 1;
			$(this).click(function () {
					if (hadpingfen > 0) {
						layer.msg("您已经评过分啦");
					}
					else {
						$lis.removeClass("active");
						$("ul.rating li:lt(" + n + ")").find(".fa").addClass("fa-star").removeClass("fa-star-o");
						$("#ratewords").html($title);
						var score = $(this).attr("val");
						var nocache =  new Date().getTime();
						var csrfToken = $('meta[name="sea-csrf-token"]').attr('content') || '';
						MyTheme.Ajax("/include/ajax.php?id="+$('#rating').attr('data-id')+"&action=score&score="+score+"&timestamp="+nocache,'post','text',{csrf_token:csrfToken},function(r){
							var txt = mtScoreText(r);
							if(txt.indexOf("havescore")!=-1){
								layer.msg("您已经评过分啦");
								hadpingfen = 1;
								mtSyncScore();
							}
							else if($.trim(txt)===''){
								hadpingfen = 1;
								layer.msg("感谢参与！");
								mtSyncScore();
							}
							else {
								layer.msg("评分失败，请稍后重试");
								mtSyncScore();
							}
						},function(){
							layer.msg("评分失败，请稍后重试");
						});
					}
				}
			).hover(function () {
				this.myTitle = this.title;
				this.title = "";
				$(this).nextAll().find(".fa").addClass("fa-star-o").removeClass("fa-star fa-star-half-o");
				$(this).prevAll().find(".fa").addClass("fa-star").removeClass("fa-star-o fa-star-half-o");
				$(this).find(".fa").addClass("fa-star").removeClass("fa-star-o fa-star-half-o");
				$("#ratewords").html($title);
			}, function () {
				this.title = this.myTitle;
				$("ul.rating li:lt(" + n + ")").removeClass("hover");
				/* 移出后恢复为站点平均分对应的星级 */
				if (typeof window.mtScoreAvg === 'number') { mtScorePaint(window.mtScoreAvg); }
			});
		});
	},
	'Autocomplete': function() {
		$('#wd').keyup(function(){
			var keywords = $(this).val();
			if (keywords=='') { $('#word').hide(); return };
			$.ajax({
				url: '/include/ass.php?wd=' + keywords,
				dataType: 'jsonp',
				jsonp: 'cb', 
				beforeSend:function(){
					$('.wordlist').append('<li>正在加载。。。</li>');
				},
				success:function(data){
					$('#word').show();
					$('.wordlist').empty();
					if (data.s==''){
						$('.wordlist').append('<li>未找到与 "' + keywords + '"相关的结果</li>');
					}
					$.each(data.s, function(){
						$('.wordlist').append('<li>'+ this +'</li>');
					});
				},
				error:function(){
					$('#word').show();
					$('.wordlist').empty();
					$('#word').append('<li>查找"' + keywords + '"失败</li>');
				}
			});
		});
		$(document).on('click','.wordlist li',function(){
			var word = $(this).text();
			$('#wd').val(word);
			$('#word').hide();
			$('.submit').trigger('click');触发搜索事件
		})		
		var clear = function(){ $('#word').hide();}
		$("input").blur(function(){			    
			 setTimeout(clear,500); 		
		});
	},
	'Other': {
		'Topbg': function(high){				
			$(".myui-topbg").css({"height":high});
			$("#header-top").addClass("color");
			$(window).scroll(function(){
				if($(window).scrollTop()>10){
					$("#header-top").removeClass("color");
				}else if($(window).scrollTop()<110){
					$("#header-top").addClass("color");
				}
			});
		}	
	}
};

$(function(){	
	Myui.Autocomplete();
});
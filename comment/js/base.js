var mini = function() {
	function b(l, m) {
		m = m || document;
		if (!/^[\w\-_#]+$/.test(l) && m.querySelectorAll) return f(m.querySelectorAll(l));
		if (l.indexOf(",") > -1) {
			l = l.split(/,/g);
			for (var n = [], h = 0, j = l.length; h < j; ++h) n = n.concat(b(l[h], m));
			return o(n)
		}
		l = l.match(c);
		j = l.pop();
		n = (j.match(g) || k)[1];
		h = !n && (j.match(e) || k)[1];
		j = !n && (j.match(i) || k)[1];
		if (h && !j && m.getElementsByClassName) j = f(m.getElementsByClassName(h));
		else {
			j = !n && f(m.getElementsByTagName(j || "*"));
			if (h) j = a(j, "className", RegExp("(^|\\s)" + h + "(\\s|$)"));
			if (n) return (m = m.getElementById(n)) ? [m] : []
		}
		return l[0] && j[0] ? d(l, j) : j
	}
	function f(l) {
		try {
			return Array.prototype.slice.call(l)
		} catch(m) {
			for (var n = [], h = 0, j = l.length; h < j; ++h) n[h] = l[h];
			return n
		}
	}
	function d(l, m, n) {
		var h = l.pop();
		if (h === ">") return d(l, m, true);
		var j = [],
		q = -1,
		p = (h.match(g) || k)[1],
		r = !p && (h.match(e) || k)[1];
		h = !p && (h.match(i) || k)[1];
		var v = -1,
		u, s, t;
		for (h = h && h.toLowerCase(); u = m[++v];) {
			s = u.parentNode;
			do {
				t = (t = (t = !h || h === "*" || h === s.nodeName.toLowerCase()) && (!p || s.id === p)) && (!r || RegExp("(^|\\s)" + r + "(\\s|$)").test(s.className));
				if (n || t) break
			} while ( s = s.parentNode );
			if (t) j[++q] = u
		}
		return l[0] && j[0] ? d(l, j) : j
	}
	function a(l, m, n) {
		for (var h = -1,j, q = -1,p = []; j = l[++h];) if (n.test(j[m])) p[++q] = j;
		return p
	}
	var c = /(?:[\w\-\\.#]+)+(?:\[\w+?=([\'"])?(?:\\\1|.)+?\1\])?|\*|>/ig,
	e = /^(?:[\w\-_]+)?\.([\w\-_]+)/,
	g = /^(?:[\w\-_]+)?#([\w\-_]+)/,
	i = /^([\w\*\-_]+)/,
	k = [null, null],
	o = function() {
		var l = +new Date,
		m = function() {
			var n = 1;
			return function(h) {
				var j = h[l],
				q = n++;
				if (!j) {
					h[l] = q;
					return true
				}
				return false
			}
		} ();
		return function(n) {
			for (var h = n.length,j = [], q = -1, p = 0, r; p < h; ++p) {
				r = n[p];
				if (m(r)) j[++q] = r
			}
			l += 1;
			return j
		}
	} ();
	return b
} ();
if (typeof Le == "undefined") var Le = {};
Function.prototype.method = function(b, f) {
	this.prototype[b] = f;
	return this
};
(function() {
	Le.register = function(b) {
		function f(d,m) {
			if (typeof d == "string") {
				d = mini(d,m);
				if (!d || d == "" || typeof d == "undefined" == "undefined") return false;
				if (d.length == 1) this.el = d[0];
				else if (d.length > 1) this.el = d
			} else if (d.nodeType == 1) this.el = d
		}
		f.method(b.each,function(d) {
			if (this.el) {
				if (this.el.length) for (var a = 0,
				c = this.el.length; a < c; ++a) d.call(this, this.el[a], a);
				else d.call(this, this.el);
				return this
			}
		}).method(b.hasClass,function(d, a) {
			this.each(function(c) {
				var e = c.className.split(/\s+/).toString().indexOf(d) > -1 ? true: false; (function() {
					a(e)
				})()
			});
			return this
		}).method(b.addClass,function(d) {
			this.each(function(a) {
				for (var c = (d || "").split(/\s+/), e = 0; e < c.length; e++) {
					var g = c[e];
					this.hasClass(a,
					function(i) {
						i || (a.className += (a.className ? " ": "") + g)
					})
				}
			});
			return this
		}).method(b.removeClass,function(d) {
			this.each(function(a) {
				if (d != undefined) {
					for (var c = a.className.split(/\s+/), e = [], g = 0, i = c.length; g < i; ++g) {
						var k = c[g];
						k != d && e.push(k)
					}
					a.className = e.join(" ")
				} else a.className = ""
			});
			return this
		}).method(b.replaceClass,function(d, a) {
			this.removeClass(d);
			this.addClass(a);
			return this
		}).method(b.css,function(d, a) {
			this.each(function(c) {
				c.style[d] = a
			});
			return this
		}).method(b.setCSS,function(d) {
			for (var a in d) d.hasOwnProperty(a) && this.css(a, d[a]);
			return this
		}).method(b.attr,function(d, a) {
			var ret=[];
			this.each(function(c) {
				ret.push(c.getAttribute(d));
				if(a!==undefined) c.setAttribute(d, a);
			});
			return ret.length>1 ? ret : ret.pop();
		}).method(b.removeAttr,function(d) {
			this.each(function(c) {
				c.removeAttribute(d);
			});
			return this
		}).method(b.val,function(a) {
			var ret=this.el.value;
			if(a!=undefined) this.el.value=a;
			return ret;
		}).method(b.show,function(d) {
			if (d == 0) this.css("display", "");
			else d == 1 ? this.css("display", "") : this.css("display", "block");
			return this
		}).method(b.hide,function() {
			this.css("display", "none");
			return this
		}).method(b.toggle,function(d) {
			this.each(function(a) {
				if (a.style.display == "none"){
					if (d){
						d == 1 ? (a.style.display = "inline") : (a.style.display = "");
					}else{
						a.style.display = "block";
					}
				}else{
					a.style.display = "none";
				}
			});
			return this
		}).method(b.bind,function(d, a) {
			var c = function(e) {
				var g = function(ev) {
					a.call(e,ev)
				};
				if (window.addEventListener) e.addEventListener(d, g, false);
				else window.attachEvent && e.attachEvent("on" + d, g)
			};
			if (this.el) {
				this.el.length == 0 ? c(this.el) : this.each(function(e) {
					c(e)
				});
				return this
			}
		}).method(b.html,function(a) {
			this.each(function (c){
				c.innerHTML=a;
			});
			return this
		}).method(b.focus,function() {
			this.el.focus();
			return this
		}).method(b.remove,function(d) {
			d && this.el.removeChild(d);
			return this
		});
		window[b.namespace] = function(d) {
			return new f(d)
		};
		Le.extendChain = function(d, a) {
			f.method(d, a)
		}
	}
})();
Le.register({
	namespace: "$",
	each: "each",
	addClass: "addClass",
	hasClass: "hasClass",
	removeClass: "removeClass",
	replaceClass: "replaceClass",
	setCSS: "setCSS",
	css: "css",
	attr: "attr",
	val: "val",
	show: "show",
	hide: "hide",
	toggle: "toggle",
	bind: "bind",
	focus: "focus",
	html: "html",
	remove: "remove",
	removeAttr: "removeAttr"
});

var Json=(function (){
	var $=["MSXML2.XMLHTTP", "Microsoft.XMLHTTP",window.XMLHttpRequest],_=[],
		http=function (){
			for(var i=0,x;i<_.length;i++) if (_[i].readyState == 0 || _[i].readyState == 4) return _[i];
			for(i=0;i<$.length;i++){
				try{
					if (window.XMLHttpRequest) {
					x=typeof $[i] == "function" ? new $[i]() : new XMLHttpRequest($[i]);
				}else
				{
					x=typeof $[i] == "function" ? new $[i]() : new ActiveXObject($[i]);
				}
					
					break;
				}catch(ig){
					x=null;
				}
			}
			if(!x){
				throw "Cannot init XMLHttpRequest object!";
				return false;
			}else{
				return _[_.length]=x;
			}
		};
	return function (url,sfun,efun,timeout){
		var o=http(),x=0,t=timeout || 3600000,sf=sfun || function (){},ef=efun || function (){};
		o.open("get",url,true);
		x=window.setTimeout(function (){
			o.abort()
		},t);
		o.onreadystatechange=function (){
			if(o.readyState == 4){
				window.clearTimeout(x);
				if(o.status == 200){
					try{
						var a = JSON.parse(o.responseText);
						sf.call(o,a);
					}catch(e){
						ef.call(o);
					}
				}else{
					ef.call(o);
				}
			}
		};
		o.send("");
	}
})();
var viewmsg=(function (){
var $=["MSXML2.XMLHTTP", "Microsoft.XMLHTTP",window.XMLHttpRequest],_=[],
		http=function (){
			for(var i=0,x;i<_.length;i++) if (_[i].readyState == 0 || _[i].readyState == 4) return _[i];
			for(i=0;i<$.length;i++){
				try{
				if (window.XMLHttpRequest) {
					x=typeof $[i] == "function" ? new $[i]() : new XMLHttpRequest($[i]);
				}else
				{
					x=typeof $[i] == "function" ? new $[i]() : new ActiveXObject($[i]);
				}
					break;
				}catch(ig){
					x=null;
				}
			}
			if(!x){
				throw "Cannot init XMLHttpRequest object!";
				return false;
			}else{
				return _[_.length]=x;
			}
		};
	return function (id,type,page){
		var o=http();
		o.open("get","api/send.php?gid="+id+"&type="+type+"&page="+page,true);
		o.onreadystatechange=function (){
			if(o.readyState == 4){
			  ShowMsg(o.responseText);
			 }
		};
		o.send("");
}
})();	

//iframeheight
function resizeiframe(){
    try{var frames=parent.document.documentElement.getElementsByTagName("iframe");
        for(var i=0;i<frames.length;i++){
            if(frames[i].getAttribute('name')=='comment'){
                frames[i].style.height=document.body.scrollHeight+"px";
                var topPos=location.href.indexOf("#top");
                if(topPos>0){location.href=location.href.substring(0,topPos)+"#top1"}
				setTimeout('resizeiframe();',1);
                break;
            }
        }
    }catch(e){ return;}
}


//cookie
var user = function(){var getcookie = function(name){var cookievalue = "",search = name + "="; if(document.cookie.length > 0){offset = document.cookie.indexOf(search); if (offset != -1){ offset += search.length; end = document.cookie.indexOf(";", offset); if (end == -1) end = document.cookie.length; cookieValue = unescape(document.cookie.substring(offset, end)) }}return cookievalue;},uid=getcookie("uid"),uname=getcookie("username");return {"id":uid||0,"name":uname||"","nick":"","face":"",upfile:""};}();
//init
(function(){
	$("#tit").html(""+unescape(param.gname)+"相关评论");
	//viewmsg(param.gid,param.type,1);
	if(parseInt(param.allowup) === 1)viewform1();
	if(parseInt(param.islogin) === 1)
	{
		$("#anonymous").hide();
		$("#anonylabel").hide();
	}
	if(parseInt(param.iscaptcha)==0)$("#iscaptcha").hide();
	fetch('api/report.php?ac=config',{credentials:'same-origin'}).then(function(r){return r.json();}).then(function(res){
		commentReportConfig = res.data || {};
		if(commentReportConfig.csrf_token){
			var form=document.getElementById('form2');
			if(form && !form.querySelector('input[name=csrf_token]')){
				var csrf=document.createElement('input');csrf.type='hidden';csrf.name='csrf_token';csrf.value=commentReportConfig.csrf_token;form.appendChild(csrf);
			}
		}
	}).catch(function(){});
	page(param.type,param.gid,param.page);
	$("#ctype").val(param.type);
	$("#gid").val(param.gid);
	$("#uid").val(user.id);
	$("#uname").val(user.name);
	$("#unick").val(user.nick);
	$(".exit").bind('click',function(){$("#editor").hide();})
	$("#anonymous").bind('click',function(){
		$("#anonylabel").html(this.checked ? '<input type="text" name="tmpname" id="tmpname" value="匿名" maxlength="20" onkeydown="if(event.keyCode == 13) {submitform();}"/>' : '匿名');
	});
	$("#cmt").bind('click',function(){
		if(document.getElementById('editor').style.display=="none"){$("#editor").show();}
		else{$("#editor").hide();}
	});
	$("#talk").bind('keydown',function(ev){
		if(ev.ctrlKey && ev.keyCode == 13 || ev.altKey && ev.keyCode == 83) {
			return submitform();
		}
	});
})();
function trim(s){return s.replace(/[\t\s]+/g,"");}
//allowuppic
function viewform1(){
	$("#uploadpic").html('<form id="form1" name="form1" style="padding:0;margin:0" action="api/send.php?action=1" method="post" target="myiframe" enctype="multipart/form-data">图片：<input type="file" name="pfile" id="pfile" style="cursor:pointer;*padding-top:2px;" onchange="user.upfile=\'\';"/><input type="checkbox" name="vote" id="vote" value="1" checked />参加评选</form>');
	$("#uploadpic").show();
}
//page
function page(t,g,p,c){
	Json("api/index.php?type="+t+"&gid="+g+"&page="+p+"&ran="+Math.random(),function(data){
	show(data)
	});
	return false;
}
// Time format conversion function
function formatTime(timeStr) {
	var now = new Date();
	var time;
	
	// Check if it's a timestamp or a date string
	if (typeof timeStr === 'string' && timeStr.indexOf('/') > -1) {
		// Convert date string like "2023/12/25 10:30:45" to date object
		timeStr = timeStr.replace(/\//g, '-');
		time = new Date(timeStr);
	} else {
		// It's a timestamp
		time = new Date(parseInt(timeStr) * 1000);
	}
	
	var diff = now - time;
	var minutes = Math.floor(diff / 60000);
	var hours = Math.floor(diff / 3600000);
	var days = Math.floor(diff / 86400000);
	
	if (minutes < 1) {
		return '刚刚';
	}
	else if (minutes < 60) {
		return minutes + '分钟前';
	} else if (hours < 24) {
		return hours + '小时前';
	} else if (days === 1) {
		// Yesterday
		var hours = time.getHours();
		var minutes = time.getMinutes();
		return '昨天 ' + (hours < 10 ? '0' + hours : hours) + ':' + (minutes < 10 ? '0' + minutes : minutes);
	} else if (days < 3) {
		// 2-3 days ago
		var hours = time.getHours();
		var minutes = time.getMinutes();
		return days + '天前 ' + (hours < 10 ? '0' + hours : hours) + ':' + (minutes < 10 ? '0' + minutes : minutes);
	} else {
		// More than 3 days, keep original format but replace / with - and remove seconds
		var year = time.getFullYear();
		var month = time.getMonth() + 1;
		var day = time.getDate();
		var hours = time.getHours();
		var minutes = time.getMinutes();
		return year + '-' + (month < 10 ? '0' + month : month) + '-' + (day < 10 ? '0' + day : day) + ' ' + (hours < 10 ? '0' + hours : hours) + ':' + (minutes < 10 ? '0' + minutes : minutes);
	}
}

function commentEscHtml(str){
	return String(str == null ? '' : str).replace(/[&<>"']/g, function(ch){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch];});
}
// 后台回复会以 <span>管理员回复： …</span> 追加在评论末尾，这里拆出来单独渲染，避免标签被转义后原样输出
var commentAdminReplyRe = /(?:<br\s*\/?>\s*)?<span>\s*管理员回复：\s*([\s\S]*?)<\/span>\s*/gi;
function commentDecodeEntities(str){
	return String(str == null ? '' : str)
		.replace(/&nbsp;/gi, ' ')
		.replace(/&lt;/gi, '<')
		.replace(/&gt;/gi, '>')
		.replace(/&quot;/gi, '"')
		.replace(/&#0*39;/g, "'")
		.replace(/&#0*34;/g, '"')
		.replace(/&amp;/gi, '&');
}
function commentSplitAdminReply(raw){
	var replies = [];
	var content = String(raw == null ? '' : raw).replace(commentAdminReplyRe, function(match, body){
		var text = String(body)
			.replace(/<br\s*\/?>/gi, '\n')
			.replace(/<[^>]*>/g, '');
		text = commentDecodeEntities(text).replace(/[ \t]+\n/g, '\n').replace(/\n{3,}/g, '\n\n').trim();
		if(text) replies.push(text);
		return '';
	});
	return {content: content, replies: replies};
}
function commentJsString(str){
	return "'" + String(str == null ? '' : str)
		.replace(/\\/g,'\\\\')
		.replace(/'/g,"\\'")
		.replace(/\r/g,'\\r')
		.replace(/\n/g,'\\n')
		.replace(/</g,'\\x3c')
		.replace(/>/g,'\\x3e')
		.replace(/\u2028/g,'\\u2028')
		.replace(/\u2029/g,'\\u2029') + "'";
}

//view
function show(data){
	var mobj=data.mlist,mol=data.mlist.length,robj=data.rlist,pobj=data.page;
	var htmlstr=[],htmlstr1=[],uname,ctxt,ctime,allowreply,pagenum_s,pagenum_e;
	var _regex = function(str,rep){return str.replace(/\[em:(\d+):]/gi,rep).replace(/[\t\s]/gi,rep);};
	var tmp1,tmp2,tmp3;
	for(var i=0;i<mol;i++){
		allowreply = true;
		tmp1 = mobj[i];
		var cmid = parseInt(tmp1.cmid, 10) || 0;
		var voteNum = parseInt(tmp1.vote, 10) || 0;
		var aginstNum = parseInt(tmp1.aginst, 10) || 0;
		var agreeNum = parseInt(tmp1.agree, 10) || 0;
		var contentParts = commentSplitAdminReply(tmp1.content);
		uname = tmp1.anony ? (tmp1.from || "匿名")+"网友" : tmp1.tmp || tmp1.nick || (tmp1.from || "匿名")+"网友";
		uname = commentEscHtml(uname);
		ctxt = _regex(String(contentParts.content || ''),"");
		htmlstr.push("<div class=\"row\"><div id=\"aface\" ><img src=\"/"+commentEscHtml(tmp1.upic)+"\"></div>");
		htmlstr.push("<h3><span class=\"cm-user-name\">" + uname + "</span>");
		if(tmp1.star)htmlstr.push("<span class=\"star\">"+star(tmp1.star)+"</span>");
		htmlstr.push("<label>"+formatTime(tmp1.time)+"</label></h3>");
		htmlstr.push("<div class=\"con\">");
		//reply_S
		if(tmp1.reply){
			tmp2 = String(tmp1.reply).split(",");
			// 直接回复顶层评论时 reply 只有一个父级 ID，也需要展示 @被回复用户名
			if(tmp2[0] && tmp2[0] !== "0"){
				tmp3 = robj[tmp2[0]];
				if(tmp3){
					var replyName = tmp3.anony ? (tmp3.from || "匿名")+"网友" : tmp3.tmp || tmp3.nick || (tmp3.from || "匿名")+"网友";
					htmlstr.push("<div class=\"reply\">");
					htmlstr.push("<span class=\"at\">@");
					htmlstr.push(commentEscHtml(replyName));
					htmlstr.push("</span>");	
					htmlstr.push("</div>");
				}
				

			} 
			if(tmp2.length>=200)allowreply=false;
		}
		//reply_E
		htmlstr.push("<div class=\"mycon\">");
		if(tmp1.pic && parseInt(tmp1.check, 10)){
			htmlstr.push("<img src=\"upload/"+commentEscHtml(tmp1.pic)+"\" />");
			htmlstr.push(parseInt(tmp1.allow, 10) ? "<span class=\"flower\" onclick=\"clk(this,"+cmid+","+voteNum+",4);\">献花["+voteNum+"]</span><br/>" : "<br/>");
		}
		else if(tmp1.pic)htmlstr.push("<span style=\"color:#f00\">[图片审核中]</span><br/>");
		htmlstr.push(commentEscHtml(contentParts.content).replace(/\[em:(\d+):]/gi,"<img src=\"images/cmt/$1.gif\" />").replace(/[\r\n]{1,2}/gi,"<br />"));
		for(var r=0;r<contentParts.replies.length;r++){
			htmlstr.push("<div class=\"admin-reply\"><strong>管理员回复</strong><p>"+commentEscHtml(contentParts.replies[r]).replace(/[\r\n]{1,2}/gi,"<br />")+"</p></div>");
		}
		htmlstr.push("</div>");
		htmlstr.push("</div>");
		htmlstr.push("<div class=\"menu\">");
		htmlstr.push("<button type=\"button\" class=\"cm-report-btn\" data-cid=\"" + cmid + "\" title=\"举报\" aria-label=\"举报该评论\"><svg viewBox=\"0 0 24 24\" aria-hidden=\"true\"><path d=\"M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z\"/><path d=\"M12 9v4\"/><path d=\"M12 17h.01\"/></svg></button>");
		htmlstr.push("<a href=\"#\" onclick=\"return clk(this,"+cmid+","+aginstNum+",3);\" class=\"item3\">"+aginstNum+"</a>");
		htmlstr.push("<a href=\"#\" onclick=\"return clk(this,"+cmid+","+agreeNum+",2);\" class=\"item2\">"+agreeNum+"</a>");
		if(allowreply)htmlstr.push("<a href=\"#cmt\" onclick=\"reply("+cmid+","+commentEscHtml(commentJsString(ctxt.substring(0,20)))+");\" class=\"item1\">回复</a>");
		htmlstr.push("</div>");
		htmlstr.push("</div>");
	}
	//page
	if(pobj.count){
		pagenum_s = Math.floor((parseInt(pobj.page)-1)/2)*2+1;
		pagenum_e = pagenum_s + 2;
		htmlstr1.push("<a href=\"#\" onclick=\"return page("+param.type+","+param.gid+",1);\">&#8249;&#8249;</a><a href=\"#\" onclick=\"return page("+param.type+","+param.gid+","+(pobj.page-1)+");\">&#8249;</a>");
		//if(pagenum_s >= 11)htmlstr.push("<a href=\"#\" onclick=\"page("+param.type+","+param.gid+","+(pagenum_e-19)+");\" class=\"non\">...</a>");
		for(var z = pagenum_s;z<=(pobj.count>pagenum_e?pagenum_e:pobj.count);z++){
			if(z==pobj.page)htmlstr1.push("<span>"+z+"</span>");
			else htmlstr1.push("<a href=\"#\" onclick=\"return page("+param.type+","+param.gid+","+z+");\">"+z+"</a>");
		}
		//if(pagenum_e<pobj.count)htmlstr.push("<a href=\"#\" onclick=\"page("+param.type+","+param.gid+","+(pagenum_e+1)+");\" class=\"non\">...</a>");
		htmlstr1.push("<a href=\"#\" onclick=\"return page("+param.type+","+param.gid+","+(pobj.page+1)+");\"> &#8250;</a><a href=\"#\" onclick=\"return page("+param.type+","+param.gid+","+pobj.count+");\">&#8250;&#8250;</a>");
		$("#pager").html(htmlstr1.join(""));
	}
	//write
	$("#comment").html(htmlstr.join(""));
	bindCommentReports();
	resizeiframe();
}

var commentReportConfig = null;
function bindCommentReports(){
	var buttons = document.querySelectorAll('.cm-report-btn');
	for(var i=0;i<buttons.length;i++){
		buttons[i].onclick = function(e){
			if(e) e.preventDefault();
			openCommentReport(parseInt(this.getAttribute('data-cid'),10), this);
		};
	}
}
function openCommentReport(cid, trigger){
	if(!cid) return;
	if(!commentReportConfig){
		fetch('api/report.php?ac=config', {credentials:'same-origin'}).then(function(r){return r.json();}).then(function(res){
			commentReportConfig = res.data || {};
			showCommentReportDialog(cid, trigger);
		}).catch(function(){ alert('举报功能暂时不可用，请稍后重试'); });
	}else{
		showCommentReportDialog(cid, trigger);
	}
}
function fitReportMaskToViewport(mask){
	var frame, parentWin = window.parent;
	try{ frame = window.frameElement; }catch(e){ frame = null; }
	if(!frame || !parentWin || parentWin === window || typeof frame.getBoundingClientRect !== 'function') return;
	var rect = frame.getBoundingClientRect();
	var viewH = parentWin.innerHeight || document.documentElement.clientHeight || 0;
	var docH = Math.max(document.body.scrollHeight, document.documentElement.scrollHeight);
	var start = Math.max(0, -rect.top);
	var end = Math.min(docH, viewH - rect.top);
	var height = Math.max(120, end - start);
	mask.style.position = 'absolute';
	mask.style.top = start + 'px';
	mask.style.bottom = 'auto';
	mask.style.left = '0';
	mask.style.right = '0';
	mask.style.height = height + 'px';
}
function showCommentReportDialog(cid, trigger){
	var old = document.getElementById('cmReportMask');
	if(old) old.parentNode.removeChild(old);
	var reasons = (commentReportConfig && commentReportConfig.reasons) || ['违法违禁','色情低俗','广告诈骗','人身攻击','侵犯隐私','剧透','引战','恶意刷屏'];
	var mask = document.createElement('div');
	mask.id = 'cmReportMask';
	mask.className = 'cm-report-mask';
	var box = document.createElement('div');
	box.className = 'cm-report-dialog';
	var title = document.createElement('strong');
	title.textContent = '举报评论';
	var close = document.createElement('button');
	close.type = 'button'; close.className = 'cm-report-close'; close.textContent = '×'; close.setAttribute('aria-label','关闭');
	var select = document.createElement('select');
	for(var i=0;i<reasons.length;i++){
		var opt = document.createElement('option'); opt.value = reasons[i]; opt.textContent = reasons[i]; select.appendChild(opt);
	}
	var detail = document.createElement('textarea'); detail.maxLength = 255; detail.placeholder = '补充说明（选填，最多255字）';
	var actions = document.createElement('div'); actions.className = 'cm-report-actions';
	var cancel = document.createElement('button'); cancel.type='button'; cancel.textContent='取消';
	var submit = document.createElement('button'); submit.type='button'; submit.className='primary'; submit.textContent='提交举报';
	var hostWin = (window.parent && window.parent !== window) ? window.parent : null;
	var reposition = function(){ fitReportMaskToViewport(mask); };
	var remove = function(){
		if(hostWin){ try{ hostWin.removeEventListener('scroll', reposition); hostWin.removeEventListener('resize', reposition); }catch(e){} }
		if(mask.parentNode) mask.parentNode.removeChild(mask);
		if(trigger && trigger.focus) trigger.focus();
	};
	close.onclick = remove; cancel.onclick = remove;
	mask.onclick = function(e){ if(e.target === mask) remove(); };
	submit.onclick = function(){
		submit.disabled = true; submit.textContent = '提交中…';
		fetch('api/report.php', {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/json','X-CSRF-Token':commentReportConfig.csrf_token}, body:JSON.stringify({cid:cid, reason:select.value, detail:detail.value})})
			.then(function(r){return r.json().then(function(b){return {ok:r.ok, body:b};});})
			.then(function(res){
				if(!res.ok || !res.body || res.body.code >= 400) throw new Error((res.body && res.body.msg) || '举报失败');
				alert(res.body.msg || '举报成功，感谢你的反馈'); remove();
			})
			.catch(function(err){ alert(err.message || '举报失败，请稍后重试'); submit.disabled=false; submit.textContent='提交举报'; });
	};
	box.appendChild(title); box.appendChild(close); box.appendChild(select); box.appendChild(detail); actions.appendChild(cancel); actions.appendChild(submit); box.appendChild(actions); mask.appendChild(box); document.body.appendChild(mask);
	reposition();
	if(hostWin){ try{ hostWin.addEventListener('scroll', reposition, {passive:true}); hostWin.addEventListener('resize', reposition); }catch(e){} }
	close.focus();
}


function ShowMsg(msg)
{
	var _div = document.getElementById("comment");
	_div.innerHTML = msg;
}




//face
$("#face img").each(function (c,i){c.onclick=function(){insertFace(i+1);}});
function insertFace(num) {
	var reg = /\[em:(.+?):]/gi;
	var texts = "[em:"+num+":]";
	var obj = document.getElementById("talkwhat");
	var pos=obj.value.match(reg);
	if(pos != null && pos.length>2){alert("添加表情不能超过3个");return false;}
	$("#talkwhat").focus();
	if(typeof (obj.selectionStart) != 'undefined') {
		var opn = obj.selectionEnd + 0;
		obj.value = obj.value.substr(0, obj.selectionEnd) + texts + obj.value.substr(obj.selectionEnd);
		obj.selectionStart = opn + texts.length;
		obj.selectionEnd = obj.selectionStart;
	} else if(document.selection && document.selection.createRange) {
		var sel = document.selection.createRange();
		sel.collapse(false);
		sel.text = texts;
		sel.select();
	} else {
		obj.value += texts;
	}
}

//userrank
function star(n){
	var starlist = "";
	var n1 = 0, n2 = 0;
	var a = new Array([81,27,9,3,1],["<img src=\"images/cmt/diadem.gif\" />","<img src=\"images/cmt/diamond.gif\" />","<img src=\"images/cmt/sun.gif\" />","<img src=\"images/cmt/moon.gif\" />","<img src=\"images/cmt/star.gif\" />"]);
	n = Math.floor(n/50)+1;
	for(var b=0;b<a[0].length;b++){
		n = n-n2;
		n1 = Math.floor(n/a[0][b]);
		n2 = n1 * a[0][b]; 
		if(n1>0){
			for(var i=1;i<=n1;i++){
				starlist += a[1][b];
			}
		}
	}
	return starlist;
}
function reply(cmid,cmcon){
	$("#cparent").val(cmid);
	$("#editor").show();
	$("#cancel").show();
	document.getElementById('talkwhat').scrollIntoView({ block: "end" });
	$("#cancel").html("回复："+commentEscHtml(cmcon)+"&nbsp;&nbsp;<a href=\"#\" onclick=\"$('#cancel').html('');$('#cparent').val(0);$('#cancel').hide();return false;\">取消</a>");
}
function clk(o,i,n,t){
	if(typeof o.num == "undefined")o.num = n;
	o.num = parseInt(o.num)+1;
	o.innerHTML = (t==2)?"已同意[+"+o.num+"]":(t==3)?"已反对[-"+o.num+"]":"已献花["+o.num+"]";
	$(o).removeAttr("onclick");
	$(o).bind("click",function(e){return false;});
	/*$.get("api/send.asp",{"gid":i,"action":t,"ran":Math.random()});*/
	var csrf=commentReportConfig&&commentReportConfig.csrf_token?encodeURIComponent(commentReportConfig.csrf_token):'';
	(new Image()).src='api/send.php?gid='+i+'&action='+t+'&csrf_token='+csrf+'&ran='+Math.random();
	return false;
}
var _getcaptchaBusy = false;
function getcaptcha(){
	if(_getcaptchaBusy) return false;
	_getcaptchaBusy = true;
	var uri = "../include/vdimgck.php?r="+Math.random();;
	$("#gcaptcha").val("");
	$('#gcaptcha').focus();
	$("#getcode").css('display','inline');
	$("#codeimg").html("<img src=\""+uri+"\" align=\"middle\" />");
	setTimeout(function(){_getcaptchaBusy = false;}, 150);
	return false;
}
//submit
function commentCheckCaptchaThen(next){
	if(parseInt(param.iscaptcha)!=1){ next(); return; }
	var form=document.getElementById('form2');
	var syncCsrf=function(){
		if(form && commentReportConfig && commentReportConfig.csrf_token && !form.querySelector('input[name=csrf_token]')){
			var csrf=document.createElement('input');csrf.type='hidden';csrf.name='csrf_token';csrf.value=commentReportConfig.csrf_token;form.appendChild(csrf);
		}
	};
	var doCheck=function(){
		var fd=new FormData();
		fd.append('gid', param.gid);
		fd.append('ctype', param.type);
		fd.append('captcha', $('#gcaptcha').val());
		fd.append('csrf_token', commentReportConfig.csrf_token);
		fetch('api/send.php?action=checkcaptcha',{method:'POST',body:fd,credentials:'same-origin'})
			.then(function(r){return r.json();})
			.then(function(d){
				if(d && d.ok){ next(); }
				else { alert((d && d.msg) ? d.msg : '验证码错误！'); }
			})
			.catch(function(){ next(); });
	};
	if(!commentReportConfig || !commentReportConfig.csrf_token){
		fetch('api/report.php?ac=config',{credentials:'same-origin'}).then(function(r){return r.json();}).then(function(res){
			commentReportConfig=res.data||{};
			syncCsrf();
			if(commentReportConfig && commentReportConfig.csrf_token){ doCheck(); }
			else { alert('页面安全令牌获取失败，请刷新后重试'); }
		}).catch(function(){ alert('页面安全令牌获取失败，请刷新后重试'); });
	} else {
		syncCsrf();
		doCheck();
	}
}
function submitform(){
	var captchastr = trim($("#gcaptcha").val()),str=trim($("#talkwhat").val()),msgLen=str.length;
	if(parseInt(param.iscaptcha)=='1'){
		if(!captchastr){alert("验证码不能为空！");return false;}
	}
	if(!str){alert("评论内容不能为空！");return false;}
	if(msgLen < 2){alert("评论内容至少需要 2 个字符！");return false;}
	if(msgLen > 500){alert("评论内容不能超过500字！");return false;}
	else $("#captcha").val($("#gcaptcha").val());
	commentCheckCaptchaThen(function(){
		seaAiCheckThen(parseInt(param.type,10) === 1 ? 'newscomment' : 'comment', str, function(){ submit_2(user.upfile || ""); });
	});
}
function submit_2(path){
	if(!commentReportConfig || !commentReportConfig.csrf_token){
		fetch('api/report.php?ac=config',{credentials:'same-origin'}).then(function(r){return r.json();}).then(function(res){
			commentReportConfig=res.data||{};
			var form=document.getElementById('form2');
			if(form && commentReportConfig.csrf_token && !form.querySelector('input[name=csrf_token]')){
				var csrf=document.createElement('input');csrf.type='hidden';csrf.name='csrf_token';csrf.value=commentReportConfig.csrf_token;form.appendChild(csrf);
			}
			submit_2(path);
		}).catch(function(){ alert('页面安全令牌获取失败，请刷新后重试'); });
		return;
	}
	var ay=$("#anonymous").attr("checked")
	$("#pvote").val($("#vote").attr("checked")?1:0);
	$("#ppath").val(path || "");
	$("#utmpname").val(ay ? $("#tmpname").val() : user.name);
	$("#anony").val(ay ? 1 : 0);
	//$("#submit1").attr("disabled","disabled");
	seaAiFillTicket(document.getElementById('form2'));
	$("#form2").el.submit();
}
function success(url){
	if(parseInt(param.allowup) === 1)viewform1();
	$("#ppath").val("");
	$("#cancel").hide();
	$("#cparent").val(0);
	$("#cancel").html("");
	$("#talkwhat").val("");
	$("#gcaptcha").val("");
	$("#getcode").hide();
	$("#submit1").attr("value"," 发表评论 ");
	//$("#submit1").attr("disabled","");
	user.upfile='';
	page(param.type,param.gid,1);
}
function cerr(str){
	$("#getcode").hide();
	$("#submit1").attr("value"," 发表评论 ");
	$("#submit1").attr("disabled","");
	alert(str);
}
function onSendBack(ok,filename,msg){
	if(ok==true){
		if(filename==""){
			success();
		}else{
			user.upfile=filename;submit_2(filename);
		}
	}else{
		cerr(msg);
	}
}
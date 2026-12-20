/**
 * 前台提交内容实时合规检测（配合 include/ai_censor_api.php）
 * 用法：seaAiCheckThen(scene, text, function(){ 真正提交 });
 * 服务端开关关闭时接口返回 off，直接放行。
 */
(function(){
	function addHidden(form, name, value){
		var el = document.createElement('input');
		el.type = 'hidden';
		el.name = name;
		el.value = value;
		form.appendChild(el);
	}

	window.seaAiFillTicket = function(form){
		if(!form) return;
		var t = window.SEA_AI_TICKET;
		if(!t || !t.ticket) return;
		addHidden(form, 'ai_ticket', t.ticket);
		addHidden(form, 'ai_ts', t.ts);
	};

	window.seaAiCheckThen = function(scene, text, next, cancel){
		text = (text || '').trim();
		if(!text){ next(); return; }

		var url = window.SEA_AI_CHECK_URL || '/include/ai_censor_api.php';
		var fd = new FormData();
		fd.append('scene', scene);
		fd.append('content', text);
		window.SEA_AI_TICKET = null;

		fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function(r){ return r.json(); })
			.then(function(d){
				if(d && d.ok && d.bad){
					alert('检测到不合规内容！');
					if(typeof cancel === 'function') cancel(d);
					return;
				}
				if(d && d.ticket){
					window.SEA_AI_TICKET = { ticket: d.ticket, ts: d.ts };
				}
				next();
			})
			.catch(function(){
				// 网络异常不阻断提交（服务端仍会兜底检测）
				next();
			});
	};
})();

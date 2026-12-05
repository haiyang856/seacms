/* 独立 AI 搜索页 */
(function(){
	if(window.__seaAiSearchPageInit) return;
	window.__seaAiSearchPageInit = true;

	var app = document.getElementById('aiSearchApp');
	if(!app) return;

	var enabled = app.getAttribute('data-enabled') === '1';
	var initialWord = (app.getAttribute('data-word') || '').replace(/^\s+|\s+$/g, '');
	var apiBase = '/' + (window.sitePath || '') + 'ai_recommend.php';

	var thread = document.getElementById('aipThread');
	var input = document.getElementById('aipInput');
	var sendBtn = document.getElementById('aipSend');
	var regenerateBtn = document.getElementById('aipRegenerate');
	var clearBtn = document.getElementById('aipClear');
	var hotBox = document.getElementById('aipHotList');
	var recentBox = document.getElementById('aipRecentList');

	var history = [];
	var sending = false;
	var typingRow = null;
	var SPARK_SVG = '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path d="M12 2.5l2 5.4 5.4 2-5.4 2-2 5.4-2-5.4-5.4-2 5.4-2 2-5.4z" fill="#fff"/><path d="M18.8 14.6l.8 2.2 2.2.8-2.2.8-.8 2.2-.8-2.2-2.2-.8 2.2-.8.8-2.2z" fill="#fff" opacity=".85"/></svg>';

	initHeaderSearch();

	if(!enabled) return;

	function initHeaderSearch(){
		var text = document.querySelector('.search-select .text');
		var form = document.getElementById('search');
		if(text) text.textContent = 'AI 搜索';
		if(form) form.setAttribute('action', '/ai_search.php');
	}

	function esc(str){
		return String(str == null ? '' : str).replace(/[&<>"']/g, function(ch){
			return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch];
		});
	}

	function formatText(str){
		return esc(str).replace(/\r\n|\r|\n/g, '<br>');
	}

	function scrollBottom(){
		setTimeout(function(){ thread.scrollTop = thread.scrollHeight; }, 30);
	}

	function avatarEl(){
		var el = document.createElement('div');
		el.className = 'aip-avatar';
		el.innerHTML = SPARK_SVG;
		return el;
	}

	function addMsg(role, text){
		var row = document.createElement('div');
		row.className = 'aip-msg ' + (role === 'user' ? 'user' : 'bot');
		var bubble = document.createElement('div');
		bubble.className = 'aip-bubble';
		bubble.innerHTML = formatText(text);

		if(role === 'user'){
			row.appendChild(bubble);
		}else{
			var content = document.createElement('div');
			content.className = 'aip-content';
			content.appendChild(bubble);
			row.appendChild(avatarEl());
			row.appendChild(content);
		}
		thread.appendChild(row);
		scrollBottom();
		return row;
	}

	function addMovies(contentEl, movies){
		if(!movies || !movies.length) return;

		var wrap = document.createElement('div');
		wrap.className = 'aip-movies';

		for(var i = 0; i < movies.length; i++){
			var m = movies[i] || {};
			var card = document.createElement('a');
			card.className = 'aip-movie';
			card.href = m.url || '#';
			card.target = '_blank';
			card.rel = 'noopener';

			var img = document.createElement('img');
			img.alt = m.name || '';
			img.src = m.pic || '';
			img.loading = 'lazy';
			img.onerror = function(){ this.style.visibility = 'hidden'; };
			card.appendChild(img);

			var main = document.createElement('div');
			main.className = 'aip-movie-main';

			var name = document.createElement('div');
			name.className = 'aip-movie-name';
			name.textContent = m.name || '';
			main.appendChild(name);

			var metaParts = [];
			if(m.year) metaParts.push(m.year);
			if(m.area) metaParts.push(m.area);
			if(m.genre) metaParts.push(m.genre);

			var meta = document.createElement('div');
			meta.className = 'aip-movie-meta';
			if(parseFloat(m.douban) > 0){
				var b1 = document.createElement('span');
				b1.className = 'aip-badge';
				b1.textContent = '豆瓣 ' + m.douban;
				meta.appendChild(b1);
			}else if(parseFloat(m.score) > 0){
				var b2 = document.createElement('span');
				b2.className = 'aip-badge';
				b2.textContent = '站内 ' + m.score;
				meta.appendChild(b2);
			}
			meta.appendChild(document.createTextNode(metaParts.join(' · ')));
			main.appendChild(meta);

			if(m.reason){
				var reason = document.createElement('div');
				reason.className = 'aip-movie-reason';
				reason.textContent = m.reason;
				main.appendChild(reason);
			}
			card.appendChild(main);

			var go = document.createElement('span');
			go.className = 'aip-movie-go';
			go.innerHTML = '&rsaquo;';
			card.appendChild(go);

			wrap.appendChild(card);
		}

		contentEl.appendChild(wrap);
	}

	function addAllResultsLink(contentEl, word){
		if(!word) return;
		var link = document.createElement('a');
		link.className = 'aip-all-link';
		link.href = '/search.php?searchword=' + encodeURIComponent(word);
		link.textContent = '查看站内全部结果 →';
		contentEl.appendChild(link);
	}

	function showTyping(){
		typingRow = document.createElement('div');
		typingRow.className = 'aip-msg bot';

		var dots = document.createElement('div');
		dots.className = 'aip-typing';
		dots.innerHTML = '<i></i><i></i><i></i>';

		typingRow.appendChild(avatarEl());
		typingRow.appendChild(dots);
		thread.appendChild(typingRow);
		scrollBottom();
	}

	function hideTyping(){
		if(typingRow && typingRow.parentNode) typingRow.parentNode.removeChild(typingRow);
		typingRow = null;
	}

	function setSending(state){
		sending = state;
		sendBtn.disabled = state;
	}

	function findContent(row){
		var nodes = row.getElementsByTagName('div');
		for(var i = 0; i < nodes.length; i++){
			if(nodes[i].className === 'aip-content') return nodes[i];
		}
		return null;
	}

	function sendMessage(text, options){
		options = options || {};
		text = String(text == null ? '' : text).replace(/^\s+|\s+$/g, '');
		if(text === '' || sending) return;

		setSending(true);
		addMsg('user', text);
		input.value = '';
		resizeInput();
		showTyping();

		var payload = 'message=' + encodeURIComponent(text)
			+ '&history=' + encodeURIComponent(JSON.stringify(history.slice(-6)))
			+ '&source=page';

		var xhr = new XMLHttpRequest();
		var finished = false;

		function finish(){
			if(finished) return;
			finished = true;
			hideTyping();
			setSending(false);
		}

		xhr.open('POST', apiBase + '?action=chat', true);
		xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
		xhr.timeout = 90000;
		xhr.ontimeout = function(){
			finish();
			addMsg('bot', 'AI 响应超时了，请稍后重试，或先看看站内搜索结果。');
		};
		xhr.onerror = function(){
			finish();
			addMsg('bot', '网络开小差了，请稍后重试。');
		};
		xhr.onreadystatechange = function(){
			if(xhr.readyState !== 4) return;
			if(finished) return;
			finish();

			var data = null;
			try{ data = JSON.parse(xhr.responseText); }catch(e){}

			if(xhr.status === 200 && data && data.ok){
				var row = addMsg('bot', data.reply || '');
				var box = findContent(row);
				if(box) addMovies(box, data.movies);
				if(options.initial && box) addAllResultsLink(box, text);
				scrollBottom();

				history.push({role: 'user', content: text});
				history.push({role: 'assistant', content: data.reply || ''});
				if(history.length > 10) history = history.slice(-10);

				if(options.initial) recordRecent(text);
			}else{
				var err = (data && data.error) ? data.error : 'AI 服务暂时不可用，请稍后再试。';
				var row2 = addMsg('bot', err);
				var box2 = findContent(row2);
				if(box2 && text) addAllResultsLink(box2, text);
			}
		};
		xhr.send(payload);
	}

	function welcome(){
		addMsg('bot', '你好，我是 AI 推荐官。告诉我你想看的类型、演员或心情，我来帮你从站内挑片。');
		addChips(['推荐几部高分悬疑剧', '适合周末放松的喜剧', '类似《流浪地球》的电影', '有没有适合全家一起看的电影']);
		scrollBottom();
	}

	function addChips(list){
		var wrap = document.createElement('div');
		wrap.className = 'aip-examples';
		wrap.style.margin = '0 0 14px 41px';
		for(var i = 0; i < list.length; i++){
			(function(text){
				var chip = document.createElement('button');
				chip.type = 'button';
				chip.textContent = text;
				chip.onclick = function(){ sendMessage(text); };
				wrap.appendChild(chip);
			})(list[i]);
		}
		thread.appendChild(wrap);
	}

	function resizeInput(){
		input.style.height = '42px';
		var h = input.scrollHeight;
		if(h > 110) h = 110;
		input.style.height = h + 'px';
	}

	function clearThread(){
		thread.innerHTML = '';
		history = [];
		welcome();
	}

	function recentKey(){ return 'sea_ai_search_recent'; }

	function getRecent(){
		try{
			var raw = localStorage.getItem(recentKey());
			var list = raw ? JSON.parse(raw) : [];
			return Object.prototype.toString.call(list) === '[object Array]' ? list : [];
		}catch(e){ return []; }
	}

	function recordRecent(word){
		word = String(word || '').replace(/^\s+|\s+$/g, '');
		if(word === '') return;
		var list = getRecent().filter(function(item){ return item !== word; });
		list.unshift(word);
		if(list.length > 6) list = list.slice(0, 6);
		try{ localStorage.setItem(recentKey(), JSON.stringify(list)); }catch(e){}
		renderRecent();
	}

	function renderRecent(){
		if(!recentBox) return;
		recentBox.innerHTML = '';
		var list = getRecent();
		if(!list.length){
			var empty = document.createElement('span');
			empty.className = 'aip-side-empty';
			empty.textContent = '暂无记录';
			recentBox.appendChild(empty);
			return;
		}
		for(var i = 0; i < list.length; i++){
			(function(word){
				var link = document.createElement('a');
				link.href = '/ai_search.php?searchword=' + encodeURIComponent(word);
				link.textContent = word;
				recentBox.appendChild(link);
			})(list[i]);
		}
	}

	function loadHot(){
		if(!hotBox) return;
		var xhr = new XMLHttpRequest();
		xhr.open('POST', apiBase + '?action=hot&_t=' + (new Date()).getTime(), true);
		xhr.timeout = 30000;
		xhr.onreadystatechange = function(){
			if(xhr.readyState !== 4) return;
			var data = null;
			try{ data = JSON.parse(xhr.responseText); }catch(e){}
			if(xhr.status !== 200 || !data || !data.ok || !data.items || !data.items.length){
				hotBox.innerHTML = '<span class="aip-side-empty">暂无热门推荐</span>';
				return;
			}
			renderHot(data.items);
		};
		xhr.onerror = xhr.ontimeout = function(){
			hotBox.innerHTML = '<span class="aip-side-empty">暂无热门推荐</span>';
		};
		xhr.send(null);
	}

	function renderHot(items){
		hotBox.innerHTML = '';
		var count = 0;
		for(var i = 0; i < items.length && count < 6; i++){
			var item = items[i] || {};
			var title = String(item.title || '').replace(/^\s+|\s+$/g, '');
			if(title === '') continue;

			var node;
			if(item.matched && item.url){
				node = document.createElement('a');
				node.href = item.url;
				node.target = '_blank';
				node.rel = 'noopener';
			}else{
				node = document.createElement('button');
				node.type = 'button';
				node.onclick = (function(t){
					return function(){ sendMessage('《' + t + '》'); };
				})(title);
			}
			node.textContent = title;
			if(item.reason) node.title = item.reason;
			hotBox.appendChild(node);
			count++;
		}
		if(count === 0) hotBox.innerHTML = '<span class="aip-side-empty">暂无热门推荐</span>';
	}

	// 事件
	sendBtn.onclick = function(){ sendMessage(input.value); };
	input.oninput = resizeInput;
	input.onkeydown = function(e){
		e = e || window.event;
		if(e.keyCode === 13 && !e.shiftKey){
			if(e.preventDefault) e.preventDefault();
			sendMessage(input.value);
			return false;
		}
	};

	regenerateBtn.onclick = function(){
		if(sending) return;
		sendMessage(history.length ? '换一批，风格类似但不要重复刚才推荐的影片' : '推荐几部近期热门的影片');
	};

	clearBtn.onclick = function(){
		if(sending) return;
		clearThread();
		try{ input.focus(); }catch(e){}
	};

	var exampleWrap = document.querySelector('.aip-examples');
	if(exampleWrap){
		exampleWrap.onclick = function(e){
			var target = e.target || e.srcElement;
			if(target && target.getAttribute && target.getAttribute('data-q')){
				sendMessage(target.getAttribute('data-q'));
			}
		};
	}

	// 初始化
	renderRecent();
	loadHot();

	if(initialWord !== ''){
		sendMessage(initialWord, {initial: true});
	}else{
		welcome();
		try{ input.focus(); }catch(e){}
	}
})();

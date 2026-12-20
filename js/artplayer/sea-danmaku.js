/* SeaCMS ArtPlayer danmaku adapter. Keeps the existing moderation API and React panel contract. */
(function (global) {
  'use strict';

  var MODE_FROM_PLUGIN = ['right', 'top', 'bottom'];

  function clamp(value, min, max) { return Math.max(min, Math.min(max, value)); }
  function escapeHtml(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, function (ch) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
    });
  }
  function preferredUsername() {
    try {
      var member = JSON.parse(localStorage.getItem('sea_member') || 'null');
      return member && member.username ? String(member.username) : '';
    } catch (e) { return ''; }
  }

  function nowMs() {
    return global.performance && global.performance.now ? global.performance.now() : Date.now();
  }

  function defaultSettings() {
    return { show: 1, opacity: .9, font_scale: 1, area: .75, speed: 1, density: 'standard', modes: [0, 1, 2], color: '#FFFFFF', mode: 0, anti_overlap: 1, sync_video: 0 };
  }

  // 静默读取浏览器本地保存的弹幕设置，供播放器创建时直接使用，避免面板先显示默认值。
  function readLocalSettings() {
    var settings = defaultSettings();
    try {
      var saved = JSON.parse(localStorage.getItem('sea_danmaku_prefs') || 'null');
      if (saved && saved.settings) Object.assign(settings, saved.settings);
    } catch (e) { /* 隐私模式下使用默认设置 */ }
    return settings;
  }

  function pluginOptionsFromSettings(settings, terminal) {
    var area = clamp(Number(settings.area) || .75, .25, 1);
    var baseSize = terminal === 'tv' ? 30 : terminal === 'mobile' ? 18 : 24;
    return {
      visible: Boolean(Number(settings.show)),
      opacity: clamp(Number.isFinite(Number(settings.opacity)) ? Number(settings.opacity) : .9, 0, 1),
      speed: Number(clamp(5 / (Number(settings.speed) || 1), 1, 10).toFixed(2)),
      margin: [10, area >= .95 ? 10 : String(Math.round((1 - area) * 100)) + '%'],
      fontSize: Math.round(baseSize * (Number(settings.font_scale) || 1)),
      modes: Array.isArray(settings.modes) && settings.modes.length ? settings.modes.map(Number) : [0, 1, 2],
      color: settings.color || '#FFFFFF',
      mode: clamp(Math.round(Number(settings.mode) || 0), 0, 2),
      antiOverlap: settings.anti_overlap == null ? true : Boolean(Number(settings.anti_overlap)),
      synchronousPlayback: Boolean(Number(settings.sync_video))
    };
  }

  // 内置弹幕渲染层：不依赖插件 worker，保证 Web / 手机 / TV 内核都能正常显示。
  function DanmakuRenderer(options) {
    this.video = options.video || null;
    this.container = options.container || null;
    this.terminal = options.terminal || 'web';
    this.items = [];
    this.cursor = 0;
    this.active = [];
    this.spawnGuard = [];
    this.rowCursor = 0;
    this.timer = 0;
    this.lastTime = 0;
    this.fontSize = this.terminal === 'tv' ? 30 : this.terminal === 'mobile' ? 18 : 24;
    this.area = 0.75;
    this.speed = 1;
    this.rowGap = 0.85;
    this.settings = { show: 1, opacity: 0.9, font_scale: 1, area: 0.75, speed: 1, density: 'standard', modes: [0, 1, 2] };
    this.modes = [0, 1, 2];
    this.enabled = false;
    this.layer = null;
    this.createLayer();
  }

  DanmakuRenderer.prototype.createLayer = function () {
    var host = null;
    try {
      if (this.video && this.video.closest) host = this.video.closest('.art-video-player');
    } catch (e) { host = null; }
    if (!host) host = this.container || (this.video && this.video.parentElement) || null;
    if (!host) return;
    try {
      if (global.getComputedStyle(host).position === 'static') host.style.position = 'relative';
    } catch (e) { /* 保持原有定位 */ }
    var layer = document.createElement('div');
    layer.className = 'sea-danmaku-layer';
    layer.setAttribute('aria-hidden', 'true');
    layer.style.cssText = 'position:absolute;left:0;top:0;right:0;bottom:0;overflow:hidden;pointer-events:none;z-index:11;';
    host.appendChild(layer);
    this.layer = layer;
    this.host = host;
  };

  DanmakuRenderer.prototype.apply = function (settings, enabled) {
    if (settings) Object.assign(this.settings, settings || {});
    var s = this.settings;
    var nextModes = Array.isArray(s.modes) && s.modes.length ? s.modes.map(Number) : [0, 1, 2];
    var modesChanged = nextModes.join(',') !== this.modes.join(',');
    this.modes = nextModes;
    this.enabled = Boolean(enabled);
    this.fontSize = Math.round((this.terminal === 'tv' ? 30 : this.terminal === 'mobile' ? 18 : 24) * (Number(s.font_scale) || 1));
    this.area = clamp(Number(s.area) || 0.75, 0.25, 1);
    this.speed = clamp(Number(s.speed) || 1, 0.5, 2);
    this.rowGap = { compact: 1.15, standard: 0.85, dense: 0.55 }[s.density] || 0.85;
    if (modesChanged) this.dropDisallowed();
    if (!this.layer) return;
    var show = this.enabled && Boolean(s.show);
    this.layer.style.display = show ? 'block' : 'none';
    this.layer.style.opacity = String(clamp(Number(s.opacity) || 0.9, 0.25, 1));
    if (!show) this.clear();
  };

  // 插件面板的「按类型屏蔽」：0 滚动 / 1 顶部 / 2 底部。
  DanmakuRenderer.prototype.modeAllowed = function (mode) {
    var index = mode === 'top' ? 1 : mode === 'bottom' ? 2 : 0;
    return this.modes.indexOf(index) >= 0;
  };

  DanmakuRenderer.prototype.dropDisallowed = function () {
    var kept = [];
    for (var i = 0; i < this.active.length; i += 1) {
      var entry = this.active[i];
      if (this.modeAllowed(entry.mode)) {
        kept.push(entry);
        continue;
      }
      if (entry.node.parentNode) entry.node.parentNode.removeChild(entry.node);
    }
    this.active = kept;
  };

  DanmakuRenderer.prototype.load = function (items) {
    this.clear();
    this.items = (items || []).slice().sort(function (a, b) { return a.time - b.time || a.cid - b.cid; });
    this.rewind(this.video ? Number(this.video.currentTime) || 0 : 0);
    this.start();
  };

  DanmakuRenderer.prototype.add = function (item, currentTime) {
    if (!item) return;
    var time = Number(item.time) || 0;
    var index = 0;
    while (index < this.items.length && this.items[index].time < time) index += 1;
    this.items.splice(index, 0, item);
    if (index < this.cursor) this.cursor += 1;
    if (this.enabled && this.settings.show && Math.abs(time - (Number(currentTime) || 0)) < 6) {
      this.cursor = Math.max(this.cursor, index + 1);
      this.spawn(item);
    }
  };

  DanmakuRenderer.prototype.start = function () {
    var self = this;
    if (this.timer) return;
    // 基于定时器驱动，避免部分内核/后台标签页暂停 requestAnimationFrame 后弹幕不显示。
    this.timer = global.setInterval(function () {
      try { self.tick(); } catch (e) { /* 单帧异常不应中断渲染 */ }
    }, this.terminal === 'tv' ? 50 : 16);
  };

  DanmakuRenderer.prototype.stop = function () {
    if (this.timer) {
      global.clearInterval(this.timer);
      this.timer = 0;
    }
  };

  DanmakuRenderer.prototype.tick = function () {
    var video = this.video;
    if (!video || !this.layer) return;
    var time = Number(video.currentTime) || 0;
    if (Math.abs(time - this.lastTime) > 1.5) this.rewind(time);
    this.lastTime = time;
    // 暂停/结束时保留已显示的弹幕，并按视频时间停止位移与过期计时。
    if (video.paused || video.ended) return;
    if (!this.enabled || !this.settings.show) return;
    this.advance(time);
    while (this.cursor < this.items.length && this.items[this.cursor].time <= time + 0.05) {
      var item = this.items[this.cursor];
      this.cursor += 1;
      if (item.time >= time - 0.4) this.spawn(item);
    }
  };

  // 滚动弹幕完全由视频时间驱动，因此暂停、拖动进度条与变速播放都能保持一致。
  DanmakuRenderer.prototype.advance = function (time) {
    for (var i = this.active.length - 1; i >= 0; i -= 1) {
      var entry = this.active[i];
      if (!entry.scroll) {
        if (time >= entry.expireAt) this.expire(entry);
        continue;
      }
      var progress = clamp((time - entry.scroll.startAt) / entry.scroll.duration, 0, 1);
      var x = entry.scroll.fromX + (entry.scroll.toX - entry.scroll.fromX) * progress;
      entry.node.style.transform = 'translateX(' + x.toFixed(1) + 'px)';
      if (progress >= 1) this.expire(entry);
    }
  };

  DanmakuRenderer.prototype.rewind = function (time) {
    this.clear();
    var index = 0;
    var target = Number(time) || 0;
    while (index < this.items.length && this.items[index].time < target - 0.4) index += 1;
    this.cursor = index;
    this.lastTime = target;
  };

  DanmakuRenderer.prototype.nextRow = function (maxRows) {
    var now = nowMs();
    var minGap = (700 / Math.max(1, this.speed)) * this.rowGap;
    var pick = -1;
    for (var i = 0; i < maxRows; i += 1) {
      var index = (this.rowCursor + i) % maxRows;
      if (!this.spawnGuard[index] || now - this.spawnGuard[index] >= minGap) {
        pick = index;
        break;
      }
    }
    if (pick < 0) pick = this.rowCursor % maxRows;
    this.spawnGuard[pick] = now;
    this.rowCursor = (pick + 1) % maxRows;
    return pick;
  };

  DanmakuRenderer.prototype.spawn = function (item) {
    var layer = this.layer;
    if (!layer || !item) return;
    var mode = item.mode || 'right';
    if (!this.modeAllowed(mode)) return;
    var width = layer.clientWidth || 0;
    var height = layer.clientHeight || 0;
    if (!width || !height) return;
    var fontSize = Math.round(this.fontSize * (item.size === 'small' ? 0.85 : item.size === 'large' ? 1.25 : 1));
    var node = document.createElement('div');
    node.className = 'sea-danmaku-item';
    node.dataset.cid = String(item.cid || '');
    node.dataset.state = 'emit';
    node.textContent = String(item.text || '');
    node.style.cssText = 'position:absolute;left:0;top:0;white-space:pre;'
      + 'pointer-events:auto;cursor:pointer;'
      + 'font-family:"PingFang SC","Microsoft YaHei",-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;'
      + 'font-weight:600;line-height:1.25;text-shadow:0 1px 2px rgba(0,0,0,.85);will-change:transform;';
    node.style.fontSize = fontSize + 'px';
    node.style.color = item.color || '#FFFFFF';
    node.style.opacity = String(clamp(Number(this.settings.opacity) || 0.9, 0.25, 1));
    layer.appendChild(node);
    var nodeWidth = node.offsetWidth || 0;
    var nodeHeight = node.offsetHeight || fontSize;
    var lineHeight = nodeHeight + Math.max(4, Math.round(fontSize * 0.3));
    var maxRows = Math.max(1, Math.floor(((height * this.area) - 8) / lineHeight));
    if (mode === 'top' || mode === 'bottom') {
      node.style.left = '50%';
      node.style.transform = 'translateX(-50%)';
      var rowIndex = this.nextRow(maxRows);
      var top = mode === 'top' ? 8 + rowIndex * lineHeight : height - 8 - nodeHeight - rowIndex * lineHeight;
      node.style.top = Math.max(0, top) + 'px';
      this.trackLife(node, mode, null);
      return;
    }
    var scrollRow = this.nextRow(maxRows);
    node.style.top = (8 + scrollRow * lineHeight) + 'px';
    var distance = width + nodeWidth;
    var pps = Math.max(90, width / 7) * this.speed;
    var duration = Math.max(3.5, distance / pps);
    node.style.transform = 'translateX(' + width + 'px)';
    this.trackLife(node, mode, {
      fromX: width, toX: -nodeWidth, duration: duration,
      startAt: this.video ? Number(this.video.currentTime) || 0 : 0
    });
  };

  DanmakuRenderer.prototype.trackLife = function (node, mode, scroll) {
    var entry = {
      node: node, mode: mode || 'right', scroll: scroll || null,
      expireAt: (scroll ? scroll.startAt + scroll.duration + 0.2 : (Number(this.video && this.video.currentTime) || 0) + 4)
    };
    this.active.push(entry);
    return entry;
  };

  DanmakuRenderer.prototype.expire = function (entry) {
    this.forget(entry);
    if (entry.node.parentNode) entry.node.parentNode.removeChild(entry.node);
  };

  DanmakuRenderer.prototype.forget = function (entry) {
    var index = this.active.indexOf(entry);
    if (index >= 0) this.active.splice(index, 1);
  };

  DanmakuRenderer.prototype.clear = function () {
    for (var i = 0; i < this.active.length; i += 1) {
      if (this.active[i].node.parentNode) this.active[i].node.parentNode.removeChild(this.active[i].node);
    }
    this.active = [];
    this.spawnGuard = [];
    this.rowCursor = 0;
  };

  DanmakuRenderer.prototype.destroy = function () {
    this.stop();
    this.clear();
    this.items = [];
    if (this.layer && this.layer.parentNode) this.layer.parentNode.removeChild(this.layer);
    this.layer = null;
  };

  function DanmakuEngine(options) {
    this.options = Object.assign({
      api: '/include/player_api.php', vid: 0, sourceNo: null, episodeNo: null,
      terminal: 'web', video: null, player: null, container: null,
      pluginRender: !(options && options.terminal === 'tv'),
      currentUser: '', nativeEmitter: false,
      onNotice: function () {}, onAuthRequired: function () {}
    }, options || {});
    this.video = this.options.video;
    this.player = this.options.player || (this.video && this.video._seaArt) || null;
    this.container = this.options.container;
    this.catalog = new Map();
    this.timeIndex = [];
    this.config = null;
    this.csrf = '';
    this.destroyed = false;
    this.loadSerial = 0;
    this.prefs = {
      settings: defaultSettings(), settings_update_time: 0
    };
    this.renderer = null;
    // pluginRender：使用 ArtPlayer 弹幕插件自带的渲染层；内置渲染器仅保留给 TV。
    if (!this.options.pluginRender) {
      try {
        this.renderer = new DanmakuRenderer({ video: this.video, container: this.container, terminal: this.options.terminal });
      } catch (e) { this.renderer = null; }
    }
    this.bindRendererClick();
    if (this.video) this.video._seaDanmaku = this;
  }

  DanmakuEngine.prototype.request = function (ac, params, method) {
    var opts = { method: method || 'GET', credentials: 'same-origin', headers: { Accept: 'application/json' } };
    var url = this.options.api;
    if (method === 'POST') {
      opts.headers['Content-Type'] = 'application/json';
      opts.headers['X-CSRF-Token'] = this.csrf;
      opts.body = JSON.stringify(Object.assign({ ac: ac }, params || {}));
    } else {
      var query = new URLSearchParams(Object.assign({ ac: ac }, params || {}));
      url += (url.indexOf('?') >= 0 ? '&' : '?') + query.toString();
    }
    return fetch(url, opts).then(function (response) {
      return response.json().catch(function () { return { code: response.status, msg: '服务器响应异常' }; }).then(function (body) {
        if (!response.ok || (body.code && body.code >= 400)) {
          var error = new Error(body.msg || '请求失败');
          error.code = body.code || response.status;
          error.reason = body.data && body.data.reason;
          throw error;
        }
        return body.data || body;
      });
    });
  };

  DanmakuEngine.prototype.plugin = function () {
    try {
      return this.player && this.player.plugins && this.player.plugins.artplayerPluginDanmuku;
    } catch (e) { return null; }
  };

  // 点击屏幕上的弹幕文字：在文字旁弹出“复制/举报”气泡。
  DanmakuEngine.prototype.bindRendererClick = function () {
    var layer = this.renderer && this.renderer.layer;
    if (!layer && this.options.pluginRender) {
      layer = this.player && this.player.template && this.player.template.$danmuku;
    }
    if (!layer || this.clickBound) return;
    this.clickBound = true;
    var self = this;
    // 播放器可能在 mousedown/pointerdown 阶段先处理播放状态；若等 click 再拦截，
    // 移动弹幕可能已离开坐标，最终点击落到视频上。只拦截弹幕文字，不影响空白区域。
    var guardPlayerGesture = function (event) {
      var target = event.target;
      if (target && target.closest && target.closest('[data-state="emit"]')) {
        event.stopPropagation();
      }
    };
    layer.addEventListener('pointerdown', guardPlayerGesture, true);
    layer.addEventListener('mousedown', guardPlayerGesture, true);
    layer.addEventListener('touchstart', guardPlayerGesture, true);
    // 插件每次取回复用节点都会重写 cssText，仅靠 CSS !important 无法稳定覆盖内联
    // pointer-events:none。监听可见事件，在节点进入 emit 状态后恢复文字命中。
    if (this.options.pluginRender && this.player) {
      this.player.on('artplayerPluginDanmuku:visible', function (danmu) {
        var node = danmu && danmu.$ref;
        if (!node || self.destroyed) return;
        node.style.pointerEvents = 'auto';
        node.style.cursor = 'context-menu';
        if (danmu.id) node.dataset.cid = String(danmu.id);
      });
    }
    layer.addEventListener('click', function (event) {
      var node = event.target && event.target.closest ? event.target.closest('.sea-danmaku-item') : null;
      if (!node && self.options.pluginRender && event.target && event.target.parentNode === layer) {
        node = event.target;
      }
      if (!node) return;
      event.preventDefault();
      event.stopPropagation();
      var cid = Number(node.dataset.cid || node.dataset.id || 0);
      var item = (cid > 0 && self.catalog.get(cid)) || null;
      if (!item && !cid) {
        // 仅对没有身份字段的历史/外部条目做唯一文本匹配；同文多条时不猜测举报对象。
        var text = String(node.textContent || '').trim();
        var matches = [];
        self.catalog.forEach(function (entry) {
          if (String(entry.text).trim() === text) matches.push(entry);
        });
        if (matches.length === 1) item = matches[0];
        if (!item) item = { cid: 0, text: text, user: '' };
      }
      self.showItemPopover(item, node);
    }, true);
  };

  DanmakuEngine.prototype.hideItemPopover = function () {
    if (this.popover && this.popover.parentNode) this.popover.parentNode.removeChild(this.popover);
    this.popover = null;
  };

  DanmakuEngine.prototype.copyItemText = function (text) {
    var value = String(text || '');
    if (!value) return;
    var self = this;
    var done = function () { self.options.onNotice('已复制'); };
    var fallback = function () {
      var input = document.createElement('textarea');
      input.value = value;
      input.setAttribute('readonly', '');
      input.style.cssText = 'position:fixed;left:-9999px;top:0;opacity:0;';
      document.body.appendChild(input);
      var copied = false;
      try {
        input.focus();
        input.select();
        input.setSelectionRange(0, value.length);
        copied = document.execCommand('copy');
      } catch (e) { copied = false; }
      input.remove();
      if (copied) done();
      else self.options.onNotice('复制失败，请手动选择：' + value);
    };
    if (global.navigator && navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(value).then(done, fallback);
      return;
    }
    fallback();
  };

  DanmakuEngine.prototype.reportItem = function (item) {
    var cid = Number(item && item.cid || 0);
    if (!cid) { this.options.onNotice('该弹幕暂不支持举报'); return; }
    // 登录态以服务端下发的配置为准（客户端缓存的 uid 可能过期），任一来源判定已登录即可。
    var loggedIn = Boolean(this.config && this.config.logged_in) || Number(this.options.uid || 0) > 0;
    if (!loggedIn) {
      this.options.onNotice('请先登录后再举报');
      try { this.options.onAuthRequired(); } catch (e) { /* 登录入口由宿主提供 */ }
      return;
    }
    this.showReportReasons(item);
  };

  DanmakuEngine.prototype.hideReportReasons = function () {
    if (this.reportMask && this.reportMask.parentNode) this.reportMask.parentNode.removeChild(this.reportMask);
    this.reportMask = null;
  };

  // 举报浮窗：列出可选原因，替代原先只能文本输入的方式。
  DanmakuEngine.prototype.showReportReasons = function (item) {
    var host = (this.renderer && this.renderer.host) || this.container;
    if (!host) return;
    this.hideReportReasons();
    var reasons = (this.config && this.config.report_reasons) || ['违法违禁', '色情低俗', '广告诈骗', '人身攻击', '侵犯隐私', '剧透', '引战', '恶意刷屏'];
    var mask = document.createElement('div');
    mask.className = 'sea-dm-report-mask';
    // 遮罩只处理空白处关闭；不能使用捕获阶段 stopPropagation，否则会拦截按钮点击。
    mask.addEventListener('click', function (event) {
      if (event.target !== mask) return;
      event.preventDefault();
      event.stopPropagation();
      this.hideReportReasons();
    }.bind(this));
    var panel = document.createElement('div');
    panel.className = 'sea-dm-report';
    var title = document.createElement('strong');
    title.textContent = '举报原因';
    panel.appendChild(title);
    // 附带被举报弹幕的原内容，便于确认举报对象。
    var quote = document.createElement('div');
    quote.className = 'sea-dm-report-quote';
    quote.textContent = String(item.text || '');
    panel.appendChild(quote);
    var list = document.createElement('div');
    list.className = 'sea-dm-report-list';
    var self = this;
    var selected = '';
    var reasonButtons = [];
    var submit = document.createElement('button');
    submit.type = 'button';
    submit.className = 'sea-dm-report-submit';
    submit.textContent = '提交举报';
    submit.disabled = true;
    reasons.forEach(function (reason) {
      var button = document.createElement('button');
      button.type = 'button';
      button.textContent = reason;
      button.addEventListener('click', function (event) {
        event.preventDefault();
        event.stopPropagation();
        selected = reason;
        reasonButtons.forEach(function (item) { item.classList.toggle('is-on', item === button); });
        submit.disabled = false;
      });
      reasonButtons.push(button);
      list.appendChild(button);
    });
    panel.appendChild(list);
    var actions = document.createElement('div');
    actions.className = 'sea-dm-report-actions';
    submit.addEventListener('click', function (event) {
      event.preventDefault();
      event.stopPropagation();
      if (!selected) return;
      self.hideReportReasons();
      self.sendReport(item, selected);
    });
    var cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.className = 'sea-dm-report-cancel';
    cancel.textContent = '取消';
    cancel.addEventListener('click', function (event) {
      event.preventDefault();
      event.stopPropagation();
      self.hideReportReasons();
    });
    actions.appendChild(cancel);
    actions.appendChild(submit);
    panel.appendChild(actions);
    mask.appendChild(panel);
    host.appendChild(mask);
    this.reportMask = mask;
  };

  DanmakuEngine.prototype.sendReport = function (item, reason) {
    var cid = Number(item && item.cid || 0);
    var self = this;
    this.report(cid, String(reason || '').trim()).then(function () {
      self.options.onNotice('举报成功');
    }).catch(function (error) {
      self.options.onNotice((error && error.message) || '举报失败');
    });
  };

  DanmakuEngine.prototype.showItemPopover = function (item, anchorNode) {
    var host = (this.renderer && this.renderer.host) || this.container;
    if (!host || !anchorNode || !anchorNode.parentNode) return;
    this.hideItemPopover();
    var hostRect = host.getBoundingClientRect();
    var rect = anchorNode.getBoundingClientRect();
    var pop = document.createElement('div');
    pop.className = 'sea-dm-pop';
    var copy = document.createElement('button');
    copy.type = 'button';
    copy.textContent = '复制';
    var report = document.createElement('button');
    report.type = 'button';
    report.textContent = '举报';
    pop.appendChild(copy);
    pop.appendChild(report);
    host.appendChild(pop);
    var width = pop.offsetWidth || 112;
    var height = pop.offsetHeight || 34;
    var left = Math.min(Math.max(4, rect.left - hostRect.left), Math.max(4, host.clientWidth - width - 4));
    var top = rect.bottom - hostRect.top + 6;
    if (top + height > host.clientHeight) top = Math.max(4, rect.top - hostRect.top - height - 6);
    pop.style.left = Math.round(left) + 'px';
    pop.style.top = Math.round(top) + 'px';
    this.popover = pop;
    var self = this;
    copy.addEventListener('click', function (event) {
      event.preventDefault();
      event.stopPropagation();
      self.hideItemPopover();
      self.copyItemText(item.text);
    });
    report.addEventListener('click', function (event) {
      event.preventDefault();
      event.stopPropagation();
      self.hideItemPopover();
      self.reportItem(item);
    });
    var closer = function (event) {
      if (self.popover && !self.popover.contains(event.target)) {
        self.hideItemPopover();
      }
      document.removeEventListener('click', closer, true);
    };
    setTimeout(function () { document.addEventListener('click', closer, true); }, 0);
  };

  DanmakuEngine.prototype.init = function () {
    var self = this;
    // 不等待网络：先读取本机偏好并显示输入条，配置返回后再以站点开关和云端设置校准。
    this.loadLocalPrefs();
    this.applyPrefs();
    return this.request('config').then(function (config) {
      if (self.destroyed) return config;
      self.config = config;
      self.csrf = config.csrf_token || '';
      self.bindPluginToggle();
      if (config.defaults) Object.assign(self.prefs.settings, config.defaults);
      self.loadLocalPrefs();
      self.applyPrefs();
      if (config.enabled) {
        self.loadAll();
        if (self.options.uid > 0 && !self.localOnlySettings()) self.loadCloudPrefs();
      } else {
        self.applyPrefs();
      }
      return config;
    }).catch(function (error) {
      self.options.onNotice(error.message || '弹幕配置读取失败');
    });
  };

  DanmakuEngine.prototype.storageKey = function () { return 'sea_danmaku_prefs'; };

  DanmakuEngine.prototype.loadLocalPrefs = function () {
    try {
      var saved = JSON.parse(localStorage.getItem(this.storageKey()) || 'null');
      if (saved) {
        Object.assign(this.prefs.settings, saved.settings || {});
        this.prefs.settings_update_time = Number(saved.settings_update_time || 0);
        // 清除旧版本留在本机的屏蔽词、屏蔽用户及版本字段。
        var removed = false;
        ['blocked_words', 'blocked_users', 'blocks_update_time', 'blocks_revision'].forEach(function (key) {
          if (Object.prototype.hasOwnProperty.call(saved, key)) {
            delete saved[key];
            removed = true;
          }
        });
        if (removed) localStorage.setItem(this.storageKey(), JSON.stringify(this.prefs));
      }
    } catch (e) { /* 隐私模式下使用内存偏好 */ }
  };

  DanmakuEngine.prototype.saveLocalPrefs = function () {
    this.prefs.settings_update_time = Date.now();
    try { localStorage.setItem(this.storageKey(), JSON.stringify(this.prefs)); } catch (e) { /* ignore */ }
    this.applyPrefs();
    if (this.options.uid > 0 && !this.localOnlySettings()) this.saveCloudPrefs();
  };

  // Web / TV 显示设置只保存在当前设备；手机端同步显示设置到账号。
  DanmakuEngine.prototype.localOnlySettings = function () {
    return this.options.terminal === 'web' || this.options.terminal === 'tv';
  };

  DanmakuEngine.prototype.loadCloudPrefs = function () {
    var self = this;
    return this.request('prefs').then(function (result) {
      var cloud = result.preferences || result;
      var local = self.prefs;
      if (!self.localOnlySettings() && Number(cloud.settings_update_time || 0) > Number(local.settings_update_time || 0)) {
        Object.assign(local.settings, cloud.settings || {});
      }
      local.settings_update_time = Math.max(Number(local.settings_update_time || 0), Number(cloud.settings_update_time || 0));
      self.applyPrefs();
      self.saveCloudPrefs();
    }).catch(function () {});
  };

  DanmakuEngine.prototype.saveCloudPrefs = function () {
    if (this.options.uid <= 0 || !this.config || !this.config.enabled) return;
    var self = this;
    clearTimeout(this.cloudTimer);
    this.cloudTimer = setTimeout(function () {
      var payload = {};
      if (!self.localOnlySettings()) {
        payload.settings = self.prefs.settings;
        payload.settings_update_time = self.prefs.settings_update_time;
      }
      // Web/TV 不写云端偏好，避免产生无意义请求。
      if (self.localOnlySettings()) return;
      self.request('prefs', payload, 'POST').catch(function () {});
    }, 500);
  };

  DanmakuEngine.prototype.bindPluginToggle = function () {
    var self = this;
    if (!this.player || this._toggleBound) return;
    this._toggleBound = true;
    // 插件自带设置面板仍在使用，这里把面板的可视参数同步到内置渲染层，
    // 否则用户调整不透明度/显示区域/字号/速度时只会改到未启用的插件画布。
    try {
      this.player.on('artplayerPluginDanmuku:config', function (option) {
        if (self._applying || !option || self.destroyed) return;
        var baseSize = self.options.terminal === 'tv' ? 30 : self.options.terminal === 'mobile' ? 18 : 24;
        var next = {};
        if (option.visible != null) next.show = option.visible ? 1 : 0;
        if (option.opacity != null) next.opacity = clamp(Number.isFinite(Number(option.opacity)) ? Number(option.opacity) : .9, 0, 1);
        var fontSize = parseFloat(option.fontSize);
        if (fontSize) {
          var maxFontScale = self.options.pluginRender ? 120 / baseSize : 1.5;
          var minFontScale = self.options.pluginRender ? 12 / baseSize : 4 / baseSize;
          next.font_scale = clamp(fontSize / baseSize, minFontScale, maxFontScale);
        }
        if (option.speed != null) {
          var maxSpeedScale = self.options.pluginRender ? 5 : 2;
          next.speed = clamp(5 / (Number(option.speed) || 5), .5, maxSpeedScale);
        }
        if (option.antiOverlap != null) next.anti_overlap = option.antiOverlap ? 1 : 0;
        if (option.synchronousPlayback != null) next.sync_video = option.synchronousPlayback ? 1 : 0;
        if (Array.isArray(option.modes)) next.modes = option.modes.map(Number).sort();
        // 颜色/发送模式记忆目前只用于手机端原生发送面板，避免改变 Web 既有行为。
        if (self.options.pluginRender && option.color) next.color = String(option.color).toUpperCase();
        if (self.options.pluginRender && option.mode != null) next.mode = clamp(Math.round(Number(option.mode) || 0), 0, 2);
        if (option.margin && option.margin.length > 1) {
          var bottom = option.margin[1];
          var percent = null;
          if (typeof bottom === 'string' && bottom.indexOf('%') >= 0) {
            percent = parseFloat(bottom);
          } else if (typeof bottom === 'number' && self.video && self.video.clientHeight > 0) {
            percent = bottom / self.video.clientHeight * 100;
          }
          if (percent != null) next.area = clamp(1 - percent / 100, .25, 1);
        }
        var changed = false;
        Object.keys(next).forEach(function (key) {
          if (String(self.prefs.settings[key]) !== String(next[key])) {
            self.prefs.settings[key] = next[key];
            changed = true;
          }
        });
        if (changed) self.saveLocalPrefs();
      });
    } catch (e) { /* 插件不存在时忽略 */ }
  };

  DanmakuEngine.prototype.applyPrefs = function () {
    if (this.destroyed) return;
    var self = this;
    var settings = this.prefs.settings;
    // 配置尚未返回时按“未明确关闭”处理，先恢复本地输入偏好；返回 enabled=false 后再隐藏。
    var enabled = !this.config || Boolean(this.config.enabled);
    if (this.renderer) this.renderer.apply(settings, enabled);
    // 手机端关闭全站弹幕时，在宿主根节点标记禁用态：整条工具条、浮层和弹幕层都由 CSS 隐藏。
    if (this.options.pluginRender && this.container && this.container.classList) {
      this.container.classList.toggle('sea-dm-disabled', !enabled);
    }
    var plugin = this.plugin();
    if (!plugin) return;
    // 旋转滑块拖动中，插件 config 事件会同步偏好并触发本方法；暂停回写，避免 DOM 被旧值重置。
    if (this._seaSliderDragging) return;
    var config = Object.assign(pluginOptionsFromSettings(settings, this.options.terminal), {
      // 功能关闭时弹幕内容、发送条与设置入口全部隐藏；开启时恢复用户自己的显示偏好。
      visible: this.options.pluginRender ? (enabled && Boolean(Number(settings.show))) : Boolean(Number(settings.show)),
      emitter: this.options.pluginRender ? (enabled && Boolean(this.options.nativeEmitter)) : Boolean(this.options.nativeEmitter),
      maxLength: 120,
      lockTime: 1,
      COLOR: this.config && this.config.colors && this.config.colors.length ? this.config.colors : ['#FFFFFF']
    });
    if (this.options.nativeEmitter) {
      config.beforeEmit = function (danmu) { return self.beforeNativeEmit(danmu); };
    }
    this._applying = true;
    try { plugin.config(config); } catch (e) { /* 插件配置失败不影响内置渲染 */ }
    this._applying = false;
    // 插件用 JSON.stringify 比较配置变更，函数恒为 undefined 会被判定为未变化而丢弃，这里直接写入确保生效。
    if (this.options.nativeEmitter) {
      try { plugin.option.beforeEmit = function (danmu) { return self.beforeNativeEmit(danmu); }; } catch (e) { /* 忽略 */ }
    }
    // Web/手机由插件绘制弹幕；TV 保留自有渲染器，只使用插件输入条。
    var pluginLayer = this.container && this.container.querySelector ? this.container.querySelector('.art-danmuku') : null;
    if (!pluginLayer && plugin.template) pluginLayer = plugin.template.$danmuku || null;
    if (pluginLayer) pluginLayer.style.display = this.options.pluginRender && enabled ? '' : 'none';
    // 模式（滚动/顶部/底部）变化时重建插件队列，保持与内置渲染层一致的过滤逻辑。
    if (this.options.pluginRender) {
      var modesKey = (this.prefs.settings.modes || [0, 1, 2]).join(',');
      if (modesKey !== this._modesKey) {
        this._modesKey = modesKey;
        this.pluginReplace(this.timeIndex);
      }
    }
  };

  // 把内置弹幕数据转换为插件格式：mode 0 滚动 / 1 顶部 / 2 底部。
  DanmakuEngine.prototype.pluginItem = function (item) {
    var mode = item.mode === 'top' ? 1 : item.mode === 'bottom' ? 2 : 0;
    var mapped = {
      id: String(item.cid || ''),
      text: String(item.text || ''),
      time: Number(item.time) || 0,
      color: item.color || '#FFFFFF',
      mode: mode
    };
    // 与 Web 一致：小/大字号按同一个缩放比例渲染。
    if (item.size === 'small' || item.size === 'large') {
      var base = this.options.terminal === 'tv' ? 30 : this.options.terminal === 'mobile' ? 18 : 24;
      var scale = (Number(this.prefs.settings.font_scale) || 1) * (item.size === 'small' ? 0.85 : 1.25);
      mapped.style = { fontSize: Math.round(base * scale) + 'px' };
    }
    return mapped;
  };

  DanmakuEngine.prototype.pluginReplace = function (list) {
    var plugin = this.plugin();
    if (!plugin || typeof plugin.load !== 'function') return;
    var self = this;
    var modes = (this.prefs.settings.modes || [0, 1, 2]).map(Number);
    var payload = (list || []).map(function (item) { return self.pluginItem(item); }).filter(function (item) {
      return modes.indexOf(item.mode) >= 0;
    });
    try {
      // 通过 option.danmuku + 无参 load() 触发插件清空并重建队列。
      plugin.option.danmuku = payload;
      var task = plugin.load();
      if (task && task.catch) task.catch(function () {});
    } catch (e) { /* 插件不可用时保持静默 */ }
  };

  DanmakuEngine.prototype.poolParams = function () {
    return {
      vid: Number(this.options.vid || 0),
      source_no: Number(this.options.sourceNo != null ? this.options.sourceNo : this.options.source_no) || 0,
      episode_no: Number(this.options.episodeNo != null ? this.options.episodeNo : this.options.episode_no) || 0
    };
  };

  DanmakuEngine.prototype.currentTime = function () {
    return this.video && Number.isFinite(this.video.currentTime) ? this.video.currentTime : 0;
  };

  DanmakuEngine.prototype.loadAll = function (cursor) {
    if (!this.config || !this.config.enabled || this.destroyed) return Promise.resolve();
    var self = this;
    var serial = ++this.loadSerial;
    var after = Number(cursor || 0);
    var params = Object.assign(this.poolParams(), { all: 1, cursor: after, limit: 500 });
    return this.request('list', params).then(function (result) {
      if (self.destroyed || serial !== self.loadSerial) return;
      var rows = result.items || [];
      rows.forEach(function (item) {
        item.cid = Number(item.cid);
        item.time = Number(item.time) || 0;
        item.mode = MODE_FROM_PLUGIN[item.mode] || item.mode || 'right';
        after = Math.max(after, item.cid);
        self.catalog.set(item.cid, item);
      });
      if (result.has_more && rows.length) return self.loadAll(after);
      self.timeIndex = Array.from(self.catalog.values()).sort(function (a, b) { return a.time - b.time || a.cid - b.cid; });
      if (self.options.pluginRender) self.pluginReplace(self.timeIndex);
      else if (self.renderer) self.renderer.load(self.timeIndex);
      return result;
    }).catch(function () {});
  };

  DanmakuEngine.prototype.seek = function () {
    if (this.options.pluginRender) {
      var plugin = this.plugin();
      if (plugin && typeof plugin.reset === 'function') plugin.reset();
      return;
    }
    if (this.renderer && !this.destroyed) this.renderer.rewind(this.currentTime());
  };

  DanmakuEngine.prototype.send = function (input) {
    var self = this;
    var payload = Object.assign(this.poolParams(), {
      time: this.currentTime(),
      text: input.text,
      mode: input.mode || 'right',
      color: input.color || '#FFFFFF',
      size: input.size || 'normal',
      client_msg_id: input.client_msg_id || (Date.now().toString(36) + Math.random().toString(36).slice(2, 12))
    });
    if (global.SEA_AI_TICKET && global.SEA_AI_TICKET.ticket) {
      payload.ai_ticket = global.SEA_AI_TICKET.ticket;
      payload.ai_ts = global.SEA_AI_TICKET.ts;
      global.SEA_AI_TICKET = null;
    }
    return this.request('send', payload, 'POST').then(function (result) {
      if (result.result === 'published' && result.cid) {
        var ownItem = {
          cid: Number(result.cid), time: payload.time, text: payload.text, color: payload.color,
          mode: payload.mode, size: payload.size, user: self.options.currentUser || '游客', is_self: true
        };
        self.catalog.set(ownItem.cid, ownItem);
        var inserted = false;
        for (var i = self.timeIndex.length - 1; i >= 0; i--) {
          if (self.timeIndex[i].time <= ownItem.time) { self.timeIndex.splice(i + 1, 0, ownItem); inserted = true; break; }
        }
        if (!inserted) self.timeIndex.unshift(ownItem);
        if (self.options.pluginRender) {
          var plugin = self.plugin();
          if (plugin && typeof plugin.emit === 'function') {
            // 接口返回时播放时间已前进，按当前时间入队，避免错过插件的调度窗口。
            var emitItem = self.pluginItem(ownItem);
            emitItem.time = self.currentTime();
            var task = plugin.emit(emitItem);
            if (task && task.catch) task.catch(function () {});
          }
        } else if (self.renderer) self.renderer.add(ownItem, self.currentTime());
      }
      return result;
    });
  };

  // ArtPlayer native emitter: the server remains authoritative. Returning false prevents an
  // unapproved/pending item from being optimistically rendered twice.
  DanmakuEngine.prototype.beforeNativeEmit = function (danmu) {
    var self = this;
    var config = this.config || {};
    // 手机端发送结果使用画面中央的大字号提示；Web/TV 未提供该回调时保持原通知方式。
    var notifySend = function (message) {
      if (typeof self.options.onSendNotice === 'function') self.options.onSendNotice(message);
      else self.options.onNotice(message);
    };
    if (typeof this.options.canSend === 'function' && !this.options.canSend()) {
      notifySend('购买或解锁本集后才能发送弹幕');
      return Promise.resolve(false);
    }
    if (config.can_send === false) {
      var reason = config.reason;
      notifySend(reason === 'muted' ? '你已被禁言，暂时不能发送弹幕'
        : reason === 'disabled' ? '弹幕功能已关闭'
        : reason === 'login_required' ? '请先登录后再发布弹幕'
        : '当前没有发送弹幕的权限');
      return Promise.resolve(false);
    }
    var input = {
      text: danmu.text,
      mode: MODE_FROM_PLUGIN[Number(danmu.mode)] || 'right',
      color: danmu.color || '#FFFFFF',
      size: 'normal'
    };
    var clearInput = function () {
      var root = self.player && self.player.template && self.player.template.$player;
      var inputEl = (root && root.querySelector('.apd-input'))
        || (self.container && self.container.querySelector && self.container.querySelector('.apd-input'));
      if (inputEl) inputEl.value = '';
    };
    var submit = function () {
      return self.send(input).then(function (result) {
        clearInput();
        notifySend('弹幕已发送');
        return false;
      }).catch(function (error) {
        notifySend(error.message || '弹幕发送失败');
        return false;
      });
    };
    // Web 的 AI 预检作为统一发送链的一环，避免 plugin.config 覆盖页面自己的 beforeEmit。
    if (typeof this.options.beforeNativeSend === 'function') {
      return Promise.resolve(this.options.beforeNativeSend(input)).then(function (allowed) {
        return allowed === false ? false : submit();
      }).catch(function () { return false; });
    }
    return submit();
  };

  DanmakuEngine.prototype.report = function (cid, reason, detail) {
    return this.request('report', { cid: cid, reason: reason, detail: detail || '' }, 'POST');
  };

  DanmakuEngine.prototype.itemsNear = function (range) {
    var now = this.currentTime();
    var span = Number(range) || 60;
    var list = [];
    this.catalog.forEach(function (item) {
      if (Math.abs(Number(item.time) - now) <= span) list.push(item);
    });
    return list.sort(function (a, b) { return a.time - b.time; });
  };

  DanmakuEngine.prototype.setCurrentUser = function (user, uid) {
    this.options.currentUser = user || '';
    this.options.uid = Number(uid || 0);
  };

  DanmakuEngine.prototype.destroy = function () {
    this.destroyed = true;
    this.loadSerial += 1;
    clearTimeout(this.cloudTimer);
    this.hideItemPopover();
    this.hideReportReasons();
    if (this.video && this.video._seaDanmaku === this) this.video._seaDanmaku = null;
    if (this.renderer) {
      try { this.renderer.destroy(); } catch (e) { /* player may already be destroyed */ }
      this.renderer = null;
    }
    this.catalog.clear();
    this.timeIndex = [];
  };

  global.SeaDanmakuEngine = DanmakuEngine;
  global.SeaDanmaku = {
    escapeHtml: escapeHtml,
    preferredUsername: preferredUsername,
    readLocalSettings: readLocalSettings,
    pluginOptions: pluginOptionsFromSettings
  };
})(window);

/* SeaCMS Video.js danmaku engine. No framework dependency. */
(function (global) {
  'use strict';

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

  function DanmakuEngine(options) {
    this.options = Object.assign({
      api: '/include/player_api.php',
      vid: 0, sourceNo: 0, episodeNo: 0,
      terminal: 'web',
      video: null,
      container: null,
      currentUser: '',
      onNotice: function () {},
      onAuthRequired: function () {}
    }, options || {});
    this.video = this.options.video;
    this.container = this.options.container;
    this.items = new Map();
    this.events = [];
    this.cursor = 0;
    this.loadedFrom = -1;
    this.loadedTo = -1;
    this.tracks = [];
    this.running = false;
    this.raf = 0;
    this.pollTimer = 0;
    this.lastFrame = 0;
    this.lastPoll = 0;
    this.config = null;
    this.prefs = {
      settings: { show: 1, opacity: .9, font_scale: 1, area: .75, speed: 1, density: 'standard' },
      blocked_words: [], blocked_users: [], settings_update_time: 0, blocks_update_time: 0
    };
    this.csrf = '';
    this.dpr = 1;
    this.width = 0;
    this.height = 0;
    this.lastSyncAt = 0;
    this.destroyed = false;
    this.bindResize();
  }

  DanmakuEngine.prototype.request = function (ac, params, method) {
    var opts = { method: method || 'GET', credentials: 'same-origin', headers: { 'Accept': 'application/json' } };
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

  DanmakuEngine.prototype.init = function () {
    var self = this;
    return this.request('config').then(function (config) {
      self.config = config;
      self.csrf = config.csrf_token || '';
      if (config.defaults) Object.assign(self.prefs.settings, config.defaults);
      self.loadLocalPrefs();
      self.applyPrefs();
      if (config.enabled) {
        self.loadWindow(true);
        self.start();
      }
      if (self.options.uid > 0) self.loadCloudPrefs();
      return config;
    }).catch(function (error) {
      self.options.onNotice(error.message || '弹幕配置读取失败');
    });
  };

  DanmakuEngine.prototype.storageKey = function () {
    return 'sea_danmaku_prefs';
  };

  DanmakuEngine.prototype.loadLocalPrefs = function () {
    try {
      var saved = JSON.parse(localStorage.getItem(this.storageKey()) || 'null');
      if (saved) {
        Object.assign(this.prefs.settings, saved.settings || {});
        this.prefs.blocked_words = Array.isArray(saved.blocked_words) ? saved.blocked_words : [];
        this.prefs.blocked_users = Array.isArray(saved.blocked_users) ? saved.blocked_users : [];
        this.prefs.settings_update_time = Number(saved.settings_update_time || 0);
        this.prefs.blocks_update_time = Number(saved.blocks_update_time || 0);
      }
    } catch (e) {}
  };

  DanmakuEngine.prototype.saveLocalPrefs = function () {
    this.prefs.settings_update_time = Date.now();
    this.prefs.blocks_update_time = Date.now();
    try { localStorage.setItem(this.storageKey(), JSON.stringify(this.prefs)); } catch (e) {}
    this.applyPrefs();
    if (this.options.uid > 0) this.saveCloudPrefs();
  };

  DanmakuEngine.prototype.loadCloudPrefs = function () {
    var self = this;
    return this.request('prefs').then(function (result) {
      var cloud = result.preferences || result;
      var local = self.prefs;
      if (Number(cloud.settings_update_time || 0) > Number(local.settings_update_time || 0)) {
        Object.assign(local.settings, cloud.settings || {});
      }
      local.blocked_words = Array.from(new Set((local.blocked_words || []).concat(cloud.blocked_words || [])));
      local.blocked_users = Array.from(new Set((local.blocked_users || []).concat(cloud.blocked_users || [])));
      local.settings_update_time = Math.max(Number(local.settings_update_time || 0), Number(cloud.settings_update_time || 0));
      local.blocks_update_time = Date.now();
      self.applyPrefs();
      self.saveCloudPrefs();
    }).catch(function () {});
  };

  DanmakuEngine.prototype.saveCloudPrefs = function () {
    if (this.options.uid <= 0) return;
    var self = this;
    clearTimeout(this.cloudTimer);
    this.cloudTimer = setTimeout(function () {
      self.request('prefs', {
        settings: self.prefs.settings,
        blocked_words: self.prefs.blocked_words,
        blocked_users: self.prefs.blocked_users,
        settings_update_time: self.prefs.settings_update_time,
        blocks_update_time: self.prefs.blocks_update_time
      }, 'POST').catch(function () {});
    }, 500);
  };

  DanmakuEngine.prototype.applyPrefs = function () {
    if (!this.canvas) return;
    this.canvas.style.opacity = String(clamp(Number(this.prefs.settings.opacity) || .9, .25, 1));
    this.resize();
  };

  DanmakuEngine.prototype.mountCanvas = function () {
    if (this.canvas || !this.container) return;
    this.canvas = document.createElement('canvas');
    this.canvas.className = 'sea-danmaku-canvas';
    this.canvas.setAttribute('aria-hidden', 'true');
    this.ctx = this.canvas.getContext('2d');
    this.container.appendChild(this.canvas);
    this.resize();
  };

  DanmakuEngine.prototype.bindResize = function () {
    var self = this;
    if (typeof ResizeObserver !== 'undefined' && this.container) {
      this.resizeObserver = new ResizeObserver(function () { self.resize(); });
      this.resizeObserver.observe(this.container);
    }
    this.onWindowResize = function () { self.resize(); };
    global.addEventListener('resize', this.onWindowResize, { passive: true });
  };

  DanmakuEngine.prototype.resize = function () {
    if (!this.canvas || !this.container) return;
    var rect = this.container.getBoundingClientRect();
    this.width = Math.max(1, rect.width);
    this.height = Math.max(1, rect.height);
    this.dpr = Math.min(2, global.devicePixelRatio || 1);
    this.canvas.width = Math.round(this.width * this.dpr);
    this.canvas.height = Math.round(this.height * this.dpr);
    this.canvas.style.width = this.width + 'px';
    this.canvas.style.height = this.height + 'px';
    this.ctx.setTransform(this.dpr, 0, 0, this.dpr, 0, 0);
    this.tracks = [];
    this.draw(0, true);
  };

  DanmakuEngine.prototype.enabled = function () {
    return Boolean(this.config && this.config.enabled && this.prefs.settings.show);
  };

  DanmakuEngine.prototype.start = function () {
    if (this.running || this.destroyed) return;
    this.mountCanvas();
    this.running = true;
    this.lastFrame = performance.now();
    this.loop(this.lastFrame);
    this.schedulePoll();
  };

  DanmakuEngine.prototype.stop = function () {
    this.running = false;
    cancelAnimationFrame(this.raf);
    clearTimeout(this.pollTimer);
  };

  DanmakuEngine.prototype.destroy = function () {
    this.destroyed = true;
    this.stop();
    clearTimeout(this.cloudTimer);
    if (this.resizeObserver) this.resizeObserver.disconnect();
    global.removeEventListener('resize', this.onWindowResize);
    if (this.canvas && this.canvas.parentNode) this.canvas.parentNode.removeChild(this.canvas);
    this.items.clear();
  };

  DanmakuEngine.prototype.schedulePoll = function () {
    var self = this;
    clearTimeout(this.pollTimer);
    if (!this.running) return;
    var interval = Math.max(5, Number(this.config && this.config.sync_interval) || 15) * 1000;
    this.pollTimer = setTimeout(function () {
      if (!self.destroyed && self.running && !document.hidden) self.sync();
      self.schedulePoll();
    }, interval);
  };

  DanmakuEngine.prototype.poolParams = function () {
    return { vid: this.options.vid, source_no: this.options.sourceNo, episode_no: this.options.episodeNo };
  };

  DanmakuEngine.prototype.currentTime = function () {
    return this.video && Number.isFinite(this.video.currentTime) ? this.video.currentTime : 0;
  };

  DanmakuEngine.prototype.loadWindow = function (force) {
    if (!this.config || !this.config.enabled) return Promise.resolve();
    var now = this.currentTime();
    var span = Math.max(60, Number(this.config.window_seconds) || 180);
    if (!force && now >= this.loadedFrom && now <= this.loadedTo - 20) return Promise.resolve();
    this.loadedFrom = Math.max(0, now - 30);
    this.loadedTo = now + span;
    var self = this;
    var params = Object.assign(this.poolParams(), { from: this.loadedFrom, to: this.loadedTo, limit: 500 });
    return this.request('list', params).then(function (result) {
      (result.items || []).forEach(function (item) { self.addItem(item, false); });
      self.cursor = Math.max(self.cursor, Number(result.high_water_event || 0));
      self.draw(0, true);
    }).catch(function () {});
  };

  DanmakuEngine.prototype.sync = function () {
    var self = this;
    return this.request('sync', Object.assign(this.poolParams(), { after_event: this.cursor, limit: 200 })).then(function (result) {
      if (result.resync) {
        self.cursor = 0;
        self.items.clear();
        return self.loadWindow(true);
      }
      (result.events || []).forEach(function (event) {
        self.cursor = Math.max(self.cursor, Number(event.event_id || 0));
        if (event.action === 'delete' || event.action === 'hide') {
          self.items.delete(Number(event.cid));
        } else if (event.item) {
          self.addItem(event.item, false);
        }
      });
      self.lastSyncAt = Date.now();
    }).catch(function () {});
  };

  DanmakuEngine.prototype.addItem = function (item, own) {
    if (!item || this.items.has(Number(item.cid))) return;
    if (this.isBlocked(item)) return;
    var fontSize = this.fontSize(item.size);
    var trackHeight = fontSize + 10;
    var area = clamp(Number(this.prefs.settings.area) || .75, .25, 1);
    var maxTracks = Math.max(1, Math.floor((this.height * area - 44) / trackHeight));
    var mode = ['top', 'bottom'].indexOf(item.mode) >= 0 ? item.mode : 'right';
    var track = 0;
    if (mode === 'right') {
      var best = 0;
      var bestScore = Infinity;
      for (var i = 0; i < maxTracks; i++) {
        var t = this.tracks[i];
        var score = !t ? 0 : Math.max(0, t.freeAt - this.currentTime());
        if (score < bestScore) { bestScore = score; best = i; }
      }
      track = best;
    } else {
      track = Math.floor(Math.random() * maxTracks);
    }
    var text = String(item.text || '');
    var width = this.measureText(text, fontSize);
    var speed = (70 + width / Math.max(4, text.length) * 55) * (Number(this.prefs.settings.speed) || 1);
    var data = {
      cid: Number(item.cid), text: text, color: item.color || '#fff', mode: mode,
      time: Number(item.time) || 0, user: item.user || '游客', own: Boolean(own || item.is_self),
      fontSize: fontSize, width: width, track: track, x: this.width + 8,
      born: this.currentTime(), life: mode === 'right' ? (this.width + width + 40) / speed : 4.5,
      age: 0, expired: false
    };
    if (mode === 'right') {
      var previous = this.tracks[track];
      if (previous && previous.item && previous.item.x + previous.item.width > this.width - 20) {
        data.x = previous.item.x + previous.item.width + 30;
      }
      this.tracks[track] = { item: data, freeAt: this.currentTime() + 1 + width / speed };
    }
    this.items.set(data.cid, data);
    if (this.items.size > 1200) {
      var firstKey = this.items.keys().next().value;
      this.items.delete(firstKey);
    }
  };

  DanmakuEngine.prototype.isBlocked = function (item) {
    var words = this.prefs.blocked_words || [];
    for (var i = 0; i < words.length; i++) {
      if (words[i] && String(item.text).indexOf(words[i]) >= 0) return true;
    }
    if (item.user && item.user !== '游客' && (this.prefs.blocked_users || []).indexOf(item.user) >= 0) return true;
    return false;
  };

  DanmakuEngine.prototype.fontSize = function (size) {
    var base = clamp(this.width / 48, 13, 23) * (Number(this.prefs.settings.font_scale) || 1);
    if (size === 'small') return Math.round(base * .82);
    if (size === 'large') return Math.round(base * 1.2);
    return Math.round(base);
  };

  DanmakuEngine.prototype.measureText = function (text, size) {
    if (!this.ctx) return text.length * size;
    this.ctx.font = '600 ' + size + 'px "PingFang SC","Microsoft YaHei",sans-serif';
    return this.ctx.measureText(text).width;
  };

  DanmakuEngine.prototype.loop = function (now) {
    if (!this.running || this.destroyed) return;
    var dt = Math.min(.1, (now - this.lastFrame) / 1000);
    this.lastFrame = now;
    if (this.video && !this.video.paused && !document.hidden) this.draw(dt, false);
    this.raf = requestAnimationFrame(this.loop.bind(this));
  };

  DanmakuEngine.prototype.draw = function (dt, reset) {
    if (!this.ctx || !this.canvas) return;
    this.ctx.clearRect(0, 0, this.width, this.height);
    if (!this.enabled()) return;
    var current = this.currentTime();
    var self = this;
    var area = clamp(Number(this.prefs.settings.area) || .75, .25, 1);
    var maxTracks = Math.max(1, Math.floor((this.height * area - 44) / 30));
    this.items.forEach(function (item) {
      if (Math.abs(current - item.time) > 12 && item.mode !== 'right') { item.expired = true; return; }
      if (item.mode === 'right') {
        if (!self.video || !self.video.paused) item.x -= dt * (90 + item.width / Math.max(1, item.text.length) * 45) * (Number(self.prefs.settings.speed) || 1);
        if (item.x + item.width < -20) { item.expired = true; return; }
      } else {
        item.age += dt;
        if (item.age > item.life || Math.abs(current - item.time) > 3) { item.expired = true; return; }
      }
      var y;
      if (item.mode === 'bottom') y = self.height - 64 - item.track * (item.fontSize + 8);
      else y = 50 + item.track * (item.fontSize + 8);
      if (y > self.height * area) return;
      var x = item.mode === 'right' ? item.x : Math.max(12, (self.width - item.width) / 2);
      self.ctx.font = '600 ' + item.fontSize + 'px "PingFang SC","Microsoft YaHei",sans-serif';
      self.ctx.textBaseline = 'top';
      self.ctx.lineWidth = Math.max(2, item.fontSize / 9);
      self.ctx.strokeStyle = 'rgba(0,0,0,.72)';
      self.ctx.shadowColor = 'rgba(0,0,0,.55)';
      self.ctx.shadowBlur = 3;
      self.ctx.strokeText(item.text, x, y);
      self.ctx.fillStyle = item.color;
      self.ctx.fillText(item.text, x, y);
      item.hit = { x: x, y: y, width: item.width, height: item.fontSize + 6 };
    });
    Array.from(this.items.entries()).forEach(function (entry) {
      if (entry[1].expired) self.items.delete(entry[0]);
    });
  };

  DanmakuEngine.prototype.seek = function () {
    this.items.clear();
    this.loadedFrom = -1;
    this.loadedTo = -1;
    this.loadWindow(true);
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
    return this.request('send', payload, 'POST').then(function (result) {
      if (result.result === 'published' && result.cid) {
        self.addItem({ cid: result.cid, time: payload.time, text: payload.text, color: payload.color, mode: payload.mode, size: payload.size, user: self.options.currentUser || '游客', is_self: true }, true);
      }
      return result;
    });
  };

  DanmakuEngine.prototype.report = function (cid, reason, detail) {
    return this.request('report', { cid: cid, reason: reason, detail: detail || '' }, 'POST');
  };

  DanmakuEngine.prototype.itemsNear = function (range) {
    var now = this.currentTime();
    var span = Number(range) || 60;
    var list = [];
    this.items.forEach(function (item) {
      if (Math.abs(item.time - now) <= span) list.push(item);
    });
    return list.sort(function (a, b) { return a.time - b.time; });
  };

  DanmakuEngine.prototype.hitTest = function (x, y) {
    var found = null;
    this.items.forEach(function (item) {
      if (item.hit && x >= item.hit.x && x <= item.hit.x + item.hit.width && y >= item.hit.y && y <= item.hit.y + item.hit.height) found = item;
    });
    return found;
  };

  DanmakuEngine.prototype.setCurrentUser = function (user, uid) {
    this.options.currentUser = user || '';
    this.options.uid = Number(uid || 0);
  };

  global.SeaDanmakuEngine = DanmakuEngine;
  global.SeaDanmaku = { escapeHtml: escapeHtml, preferredUsername: preferredUsername };
})(window);

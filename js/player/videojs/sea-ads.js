/* SeaCMS player ads scheduler. DOM rendering is abstraction based for Web/React. */
(function (global) {
  'use strict';

  function uuid() {
    if (global.crypto && crypto.randomUUID) return crypto.randomUUID().replace(/-/g, '');
    return Date.now().toString(36) + Math.random().toString(36).slice(2) + Date.now().toString(36);
  }
  function safeLink(link) {
    if (!link || /^(javascript|data|vbscript):/i.test(link)) return null;
    if (/^(https?:\/\/|\/|\.\/|\.\.\/|#)/i.test(link)) return link;
    return null;
  }

  function AdScheduler(options) {
    this.options = Object.assign({
      api: '/include/player_api.php',
      terminal: 'web',
      video: null,
      mediaContainer: null,
      mount: null,
      onPause: function () {},
      onResume: function () {},
      onNotice: function () {},
      onNavigate: function () {},
      canPlay: function () { return true; },
      csrf: ''
    }, options || {});
    this.video = this.options.video;
    this.ads = [];
    this.events = new Set();
    this.playedCues = new Set();
    this.pausedByAd = false;
    this.active = null;
    this.destroyed = false;
    this.midCount = 0;
    this.lastTime = 0;
    this.localCounts = this.readCounts();
  }

  AdScheduler.prototype.request = function (ac, params, method) {
    var opts = { method: method || 'GET', credentials: 'same-origin', headers: { 'Accept': 'application/json' } };
    var url = this.options.api;
    if (method === 'POST') {
      opts.headers['Content-Type'] = 'application/json';
      opts.headers['X-CSRF-Token'] = this.options.csrf || '';
      opts.body = JSON.stringify(Object.assign({ ac: ac }, params || {}));
    } else {
      url += (url.indexOf('?') >= 0 ? '&' : '?') + new URLSearchParams(Object.assign({ ac: ac }, params || {})).toString();
    }
    return fetch(url, opts).then(function (r) { return r.json(); }).then(function (body) { return body.data || body; });
  };

  AdScheduler.prototype.readCounts = function () {
    try { return JSON.parse(sessionStorage.getItem('sea_ad_counts') || '{}'); } catch (e) { return {}; }
  };
  AdScheduler.prototype.saveCounts = function () {
    try { sessionStorage.setItem('sea_ad_counts', JSON.stringify(this.localCounts)); } catch (e) {}
  };

  AdScheduler.prototype.load = function (pool) {
    var self = this;
    this.pool = pool || {};
    return this.request('ads', Object.assign({}, pool, { terminal: this.options.terminal })).then(function (result) {
      self.ads = result.ads || [];
      self.bindMedia();
      self.renderStatic();
      var pre = self.get('pre');
      if (pre && self.options.canPlay()) self.playBlocking(pre, 'pre');
    }).catch(function () {});
  };

  AdScheduler.prototype.get = function (slot) {
    for (var i = 0; i < this.ads.length; i++) if (this.ads[i].slot === slot) return this.ads[i];
    return null;
  };

  AdScheduler.prototype.bindMedia = function () {
    if (!this.video || this.bound) return;
    this.bound = true;
    var self = this;
    this.onPlay = function () {
      if (self.active && self.active.slot === 'pause') self.finish();
      if (self.pausedByAd && !self.active) { /* resume requested by user during ad */ }
    };
    this.onPause = function () {
      if (self.active || self.seekingByAd || !self.options.canPlay()) return;
      if (self.video && self.video.ended) return;
      var pauseAd = self.get('pause');
      if (pauseAd) self.playBlocking(pauseAd, 'pause', true);
    };
    this.onTime = function () { self.checkMid(); };
    this.onEnded = function () { self.playedCues.clear(); self.midCount = 0; };
    this.video.addEventListener('pause', this.onPause);
    this.video.addEventListener('play', this.onPlay);
    this.video.addEventListener('timeupdate', this.onTime);
    this.video.addEventListener('ended', this.onEnded);
  };

  AdScheduler.prototype.destroy = function () {
    this.destroyed = true;
    if (this.video && this.bound) {
      this.video.removeEventListener('pause', this.onPause);
      this.video.removeEventListener('play', this.onPlay);
      this.video.removeEventListener('timeupdate', this.onTime);
      this.video.removeEventListener('ended', this.onEnded);
    }
    this.clearNode();
  };

  AdScheduler.prototype.event = function (ad, type) {
    var key = ad.id + ':' + type + ':' + (this.pool.vid || 0) + ':' + (this.pool.episode_no || 0);
    if (this.events.has(key)) return;
    this.events.add(key);
    var eventUuid = uuid();
    this.request('adevent', {
      event_uuid: eventUuid, ad_id: ad.id, event_type: type,
      vid: this.pool.vid || 0, source_no: this.pool.source_no || 0, episode_no: this.pool.episode_no || 0
    }, 'POST').catch(function () {});
  };

  AdScheduler.prototype.click = function (ad, link) {
    var href = safeLink(link || ad.text_url);
    if (!href) return;
    this.event(ad, 'click');
    this.options.onNavigate(href);
  };

  AdScheduler.prototype.renderStatic = function () {
    var top = this.get('top');
    if (top) this.renderTop(top);
    var sticker = this.get('sticker');
    if (sticker) this.renderSticker(sticker);
  };

  AdScheduler.prototype.make = function (tag, className, text) {
    var el = document.createElement(tag);
    if (className) el.className = className;
    if (text != null) el.textContent = text;
    return el;
  };

  AdScheduler.prototype.renderTop = function (ad) {
    var parent = this.options.mediaContainer;
    if (!parent || parent.querySelector('.sea-ad-top')) return;
    var bar = this.make('div', 'sea-ad-top');
    var text = this.make('span', 'sea-ad-top__text', ad.text || ad.material.title || '广告');
    if (safeLink(ad.material.link || ad.text_url)) {
      text.style.cursor = 'pointer';
      text.addEventListener('click', this.click.bind(this, ad, ad.material.link || ad.text_url));
    }
    var close = this.make('button', 'sea-ad-top__close', '×');
    close.setAttribute('aria-label', '关闭广告');
    close.onclick = function () { bar.remove(); };
    bar.appendChild(text); bar.appendChild(close);
    parent.appendChild(bar);
    this.event(ad, 'impression');
  };

  AdScheduler.prototype.renderSticker = function (ad) {
    var parent = this.options.mediaContainer;
    if (!parent) return;
    var material = ad.material || {};
    if (!material.url) return;
    var node = this.make('div', 'sea-ad-sticker');
    var s = ad.sticker || {};
    node.style.left = (s.x || 70) + '%';
    node.style.top = (s.y || 12) + '%';
    node.style.width = (s.width || 24) + '%';
    if (s.height) node.style.maxHeight = (s.height || 18) + '%';
    var media;
    if (material.type === 'video') {
      media = document.createElement('video'); media.src = material.url; media.muted = true; media.loop = true; media.autoplay = true; media.playsInline = true;
    } else {
      media = document.createElement('img'); media.src = material.url; media.alt = material.title || '广告';
    }
    var link = safeLink(material.link);
    if (link) {
      media.style.cursor = 'pointer';
      media.addEventListener('click', this.click.bind(this, ad, link));
    }
    var close = this.make('button', 'sea-ad-sticker__close', '×');
    close.onclick = function () { node.remove(); };
    node.appendChild(media); node.appendChild(close);
    parent.appendChild(node);
    this.stickerNode = node;
    this.event(ad, 'impression');
    var self = this;
    this.stickerTimer = setInterval(function () {
      if (!self.video || !node.parentNode) return;
      var t = self.video.currentTime || 0;
      var visible = (!s.start || t >= s.start) && (!s.end || t <= s.end);
      node.style.display = visible ? '' : 'none';
    }, 1000);
  };

  AdScheduler.prototype.playBlocking = function (ad, slot, userPause) {
    if (this.active || this.destroyed) return;
    var parent = this.options.mediaContainer;
    if (!parent) return;
    var material = ad.material || {};
    if (!material.url) return;
    var video = this.video;
    this.active = { ad: ad, slot: slot, userPause: Boolean(userPause), startedAt: Date.now() };
    this.pausedByAd = true;
    this.wasPlaying = video && !video.paused && !video.ended;
    if (video && this.wasPlaying) { this.seekingByAd = true; video.pause(); this.seekingByAd = false; }
    this.options.onPause(slot);
    this.event(ad, 'impression');

    var layer = this.make('div', 'sea-ad-layer sea-ad-layer--' + slot);
    var box = this.make('div', 'sea-ad-box');
    var media;
    if (material.type === 'video') {
      media = document.createElement('video');
      media.src = material.url; media.playsInline = true; media.preload = 'auto';
      media.muted = slot === 'pause';
      if (slot !== 'pause') media.muted = false;
    } else {
      media = document.createElement('img'); media.src = material.url; media.alt = material.title || '广告';
    }
    var link = safeLink(material.link);
    if (link) {
      media.classList.add('sea-ad-clickable');
      media.addEventListener('click', this.click.bind(this, ad, link));
    }
    box.appendChild(media);
    var info = this.make('div', 'sea-ad-info');
    var title = this.make('span', 'sea-ad-title', material.title || ad.name || '广告');
    info.appendChild(title);
    var countdown = this.make('span', 'sea-ad-countdown', '');
    var skip = this.make('button', 'sea-ad-skip', '');
    skip.disabled = true;
    info.appendChild(countdown); info.appendChild(skip); box.appendChild(info); layer.appendChild(box); parent.appendChild(layer);
    this.layer = layer;
    var self = this;
    var left = Math.max(0, Number(ad.skip_after) || 0);
    var canSkip = Number(ad.skip_enabled) === 1;
    var imageDuration = Math.max(1, Number(material.duration) || 5);
    var elapsed = 0;
    var finished = false;

    function update() {
      if (finished) return;
      var remain = Math.max(0, left - elapsed);
      if (canSkip && elapsed >= left) {
        skip.disabled = false; skip.textContent = '跳过广告'; countdown.textContent = '广告可关闭';
      } else if (canSkip) {
        skip.textContent = remain + 's 后可跳过'; countdown.textContent = '广告 ' + remain + 's';
      } else {
        skip.style.display = 'none'; countdown.textContent = '广告播放中';
      }
    }
    function finish(skipped) {
      if (finished) return;
      finished = true;
      clearInterval(timer);
      if (skipped) self.event(ad, 'skip'); else self.event(ad, 'complete');
      self.finish();
    }
    skip.onclick = function () { if (!skip.disabled) finish(true); };
    if (Number(ad.closable) === 1 && slot !== 'pre') {
      var close = this.make('button', 'sea-ad-close', '×');
      close.onclick = function () { finish(true); };
      layer.appendChild(close);
    }
    var timer = setInterval(function () {
      elapsed += 1; update();
      if (material.type === 'image' && elapsed >= imageDuration) finish(false);
    }, 1000);
    update();
    if (material.type === 'video') {
      media.addEventListener('ended', function () { finish(false); });
      media.addEventListener('error', function () { finish(true); });
      var playPromise = media.play();
      if (playPromise && playPromise.catch) playPromise.catch(function () { media.muted = true; media.play().catch(function () { finish(true); }); });
    } else if (!canSkip && imageDuration > 0) {
      countdown.textContent = imageDuration + 's';
    }
    // 超时兜底，避免广告资源异常导致正片永久暂停。
    this.failTimer = setTimeout(function () { finish(true); }, Math.max(15, (Number(material.duration) || 30) + 30) * 1000);
    this.finishCurrent = function () { finish(true); };
  };

  AdScheduler.prototype.finish = function () {
    if (!this.active) return;
    clearTimeout(this.failTimer);
    var slot = this.active.slot;
    var wasPlaying = this.wasPlaying;
    var userPause = this.active.userPause;
    this.clearNode();
    this.active = null;
    this.pausedByAd = false;
    this.options.onResume(slot, { resume: wasPlaying && !userPause });
    if (slot === 'mid') this.midCount += 1;
  };

  AdScheduler.prototype.clearNode = function () {
    if (this.layer && this.layer.parentNode) this.layer.parentNode.removeChild(this.layer);
    this.layer = null;
    if (this.stickerNode && this.stickerNode.parentNode) this.stickerNode.parentNode.removeChild(this.stickerNode);
    clearInterval(this.stickerTimer);
  };

  AdScheduler.prototype.checkMid = function () {
    var ad = this.get('mid');
    if (!ad || this.active || !this.video || !ad.mid) return;
    var duration = Number(this.video.duration) || 0;
    var current = Number(this.video.currentTime) || 0;
    var rules = ad.mid;
    var cues = [];
    (rules.seconds || []).forEach(function (t) { cues.push(Number(t)); });
    if (duration > 0) (rules.percent || []).forEach(function (p) { cues.push(duration * Number(p) / 100); });
    if (rules.interval > 0 && duration > 0) {
      for (var t = Number(rules.interval); t < duration; t += Number(rules.interval)) cues.push(t);
    }
    if (this.midCount >= Number(rules.max_per_episode || 1)) return;
    if (duration > 0 && current > duration - Number(rules.min_end_gap || 30)) return;
    for (var i = 0; i < cues.length; i++) {
      var cue = Math.round(cues[i]);
      if (current >= cue && current < cue + 1.5 && !this.playedCues.has(cue)) {
        this.playedCues.add(cue);
        this.playBlocking(ad, 'mid');
        break;
      }
    }
  };

  global.SeaAdScheduler = AdScheduler;
})(window);

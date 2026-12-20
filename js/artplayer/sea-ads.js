/* SeaCMS player ads scheduler. DOM rendering is abstraction based for Web/React. */
(function (global) {
  'use strict';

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
    this.playedCues = new Set();
    this.pausedByAd = false;
    this.active = null;
    this.destroyed = false;
    this.midCount = 0;
    this.lastTime = 0;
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

  AdScheduler.prototype.load = function (pool) {
    var self = this;
    this.pool = pool || {};
    return this.request('ads', Object.assign({}, pool, { terminal: this.options.terminal })).then(function (result) {
      self.ads = result.ads || [];
      self.bindMedia();
      self.renderStatic();
      self.renderBadge(result.badge);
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
      // 自动播放被拒或降级时的 pause 不是用户主动暂停，不应触发暂停广告。
      var policy = self.video && self.video._seaArt && self.video._seaArt.__seaMediaPolicy;
      if (policy && /^(?:trying|pending|blocked|interrupted|loading)/.test(policy.state)) return;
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
    this.clearStatic();
  };

  AdScheduler.prototype.click = function (ad, link) {
    var href = safeLink(link || ad.text_url);
    if (!href) return;
    this.options.onNavigate(href);
  };

  AdScheduler.prototype.renderStatic = function () {
    var self = this;
    // 重复加载时先清掉上一轮的常驻广告，避免叠加。
    this.clearStatic();
    var top = this.get('top');
    if (top) this.renderTop(top);
    (this.ads || []).forEach(function (ad) {
      if (ad.slot === 'sticker') self.renderSticker(ad);
    });
  };

  AdScheduler.prototype.renderBadge = function (badge) {
    var parent = this.options.mediaContainer;
    if (!badge || !badge.image || !parent) return;
    var existing = parent.querySelector('.sea-ad-badge');
    if (existing) existing.remove();
    var self = this;
    var link = safeLink(badge.link);
    var node = document.createElement(link ? 'a' : 'div');
    node.className = 'sea-ad-badge';
    var pos = badge.position || 'tr';
    var width = Math.max(3, Math.min(30, Number(badge.width) || 10));
    var opacity = Math.max(0, Math.min(100, Number(badge.opacity) === 0 ? 0 : (Number(badge.opacity) || 90))) / 100;
    node.style.cssText = 'position:absolute;z-index:15;display:block;width:' + width + '%;opacity:' + opacity + ';pointer-events:auto;'
      + (pos.charAt(0) === 'b' ? 'bottom:14%;' : 'top:3%;')
      + (pos.charAt(1) === 'l' ? 'left:3%;' : 'right:3%;');
    var img = document.createElement('img');
    img.src = badge.image;
    img.alt = '角标';
    img.style.cssText = 'display:block;width:100%;height:auto;border:0;';
    node.appendChild(img);
    if (link) {
      node.href = link;
      node.addEventListener('click', function (e) {
        e.preventDefault();
        self.click({ text_url: link }, link);
      });
    }
    parent.appendChild(node);
  };

  AdScheduler.prototype.make = function (tag, className, text) {
    var el = document.createElement(tag);
    if (className) el.className = className;
    if (text != null) el.textContent = text;
    return el;
  };

  AdScheduler.prototype.renderTop = function (ad) {
    var parent = this.options.mediaContainer;
    if (!parent) return;
    var existing = parent.querySelector('.sea-ad-top');
    if (existing) existing.remove();
    var bar = this.make('div', 'sea-ad-top');
    var text = this.make('span', 'sea-ad-top__text', ad.text || '广告');
    text.style.animationDuration = Math.max(8, Math.min(40, (ad.text || '').length * 0.5)) + 's';
    if (safeLink(ad.material.link || ad.text_url)) {
      text.style.cursor = 'pointer';
      text.addEventListener('click', this.click.bind(this, ad, ad.material.link || ad.text_url));
    }
    var close = this.make('button', 'sea-ad-top__close', '×');
    close.setAttribute('aria-label', '关闭广告');
    close.onclick = function () { bar.remove(); };
    bar.appendChild(text);
    if (Number(ad.closable) === 1) bar.appendChild(close);
    parent.appendChild(bar);
    this.topNode = bar;
    var seconds = Number(ad.top_seconds) || 0;
    if (seconds > 0) {
      var node = bar;
      setTimeout(function () { if (node.parentNode) node.parentNode.removeChild(node); }, seconds * 1000);
    }
  };

  AdScheduler.prototype.renderSticker = function (ad) {
    var parent = this.options.mediaContainer;
    if (!parent) return;
    var material = ad.material || {};
    if (!material.url) return;
    var node = this.make('div', 'sea-ad-sticker');
    var s = ad.sticker || {};
    node.style.left = (s.x != null ? s.x : 70) + '%';
    node.style.top = (s.y != null ? s.y : 12) + '%';
    node.style.width = (s.width != null ? s.width : 24) + '%';
    if (s.height) node.style.maxHeight = s.height + '%';
    var media;
    if (material.type === 'video') {
      media = document.createElement('video'); media.src = material.url; media.muted = true; media.loop = true; media.autoplay = true; media.playsInline = true;
    } else {
      media = document.createElement('img'); media.src = material.url; media.alt = '';
    }
    var link = safeLink(material.link);
    if (link) {
      media.style.cursor = 'pointer';
      media.addEventListener('click', this.click.bind(this, ad, link));
    }
    var close = this.make('button', 'sea-ad-sticker__close', '×');
    close.onclick = function () { node.remove(); };
    node.appendChild(media);
    if (Number(ad.closable) === 1) node.appendChild(close);
    parent.appendChild(node);
    if (this.video) {
      var t0 = this.video.currentTime || 0;
      node.style.display = ((!s.start || t0 >= s.start) && (!s.end || t0 <= s.end)) ? '' : 'none';
    }
    if (!this.stickerNodes) this.stickerNodes = [];
    if (!this.stickerTimers) this.stickerTimers = [];
    this.stickerNodes.push(node);
    var self = this;
    var timer = setInterval(function () {
      if (!self.video || !node.parentNode) return;
      var t = self.video.currentTime || 0;
      var visible = (!s.start || t >= s.start) && (!s.end || t <= s.end);
      node.style.display = visible ? '' : 'none';
    }, 1000);
    this.stickerTimers.push(timer);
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

    var layer = this.make('div', 'sea-ad-layer sea-ad-layer--' + slot);
    // 暂停广告压在控制栏下方，避免遮挡播放/进度等控件。
    if (slot === 'pause') layer.style.zIndex = '11';
    var box = this.make('div', 'sea-ad-box');
    var media;
    if (material.type === 'video') {
      media = document.createElement('video');
      media.src = material.url; media.playsInline = true; media.preload = 'auto';
      media.muted = slot === 'pause';
      if (slot !== 'pause') media.muted = false;
    } else {
      media = document.createElement('img'); media.src = material.url; media.alt = '';
    }
    this.activeMedia = media;
    var link = safeLink(material.link);
    if (link) {
      media.classList.add('sea-ad-clickable');
      media.addEventListener('click', this.click.bind(this, ad, link));
    }
    box.appendChild(media);
    var info = this.make('div', 'sea-ad-info');
    var countdown = this.make('span', 'sea-ad-countdown', '');
    var skip = this.make('button', 'sea-ad-skip', '');
    skip.disabled = true;
    info.appendChild(countdown); info.appendChild(skip); box.appendChild(info); layer.appendChild(box); parent.appendChild(layer);
    this.layer = layer;
    var self = this;
    var left = Math.max(0, Number(ad.skip_after) || 0);
    var canSkip = Number(ad.skip_enabled) === 1;
    // 展示时长以素材设置为准：图片默认 5 秒；视频未设置时读取视频元数据时长。
    var shownDuration = material.type === 'image'
      ? Math.max(1, Number(material.duration) || 5)
      : Math.max(0, Number(material.duration) || 0);
    var elapsed = 0;
    var finished = false;

    function update() {
      if (finished) return;
      if (canSkip) {
        if (elapsed >= left) {
          skip.disabled = false; skip.textContent = '跳过广告';
        } else {
          skip.disabled = true; skip.textContent = (left - elapsed) + 's 后可跳过';
        }
      } else {
        skip.style.display = 'none';
      }
      // 倒计时始终显示广告剩余展示秒数
      countdown.textContent = shownDuration > 0 ? Math.max(0, shownDuration - elapsed) + 's' : '广告播放中';
    }
    function finish(skipped) {
      if (finished) return;
      finished = true;
      clearInterval(timer);
      self.finish();
    }
    skip.onclick = function () { if (!skip.disabled) finish(true); };
    if (Number(ad.closable) === 1 && slot !== 'pre') {
      layer.classList.add('sea-ad-layer--closable');
      var close = this.make('button', 'sea-ad-close', '×');
      close.onclick = function () { finish(true); };
      layer.appendChild(close);
    }
    var timer = setInterval(function () {
      elapsed += 1; update();
      // 展示秒数到期后自动跳过广告
      if (shownDuration > 0 && elapsed >= shownDuration) finish(false);
    }, 1000);
    update();
    if (material.type === 'video') {
      media.addEventListener('loadedmetadata', function () {
        if (!shownDuration && isFinite(media.duration) && media.duration > 0) {
          shownDuration = Math.ceil(media.duration);
          update();
        }
      });
      media.addEventListener('ended', function () { finish(false); });
      media.addEventListener('error', function () { finish(true); });
      var playPromise = media.play();
      if (playPromise && playPromise.catch) playPromise.catch(function () { media.muted = true; media.play().catch(function () { finish(true); }); });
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
    // 播放前与中插广告结束后始终恢复正片播放；暂停广告仅在用户未主动暂停时恢复。
    var resume = !userPause && this.options.canPlay() && (wasPlaying || slot === 'pre' || slot === 'mid');
    this.options.onResume(slot, { resume: resume });
    if (slot === 'mid') this.midCount += 1;
  };

  AdScheduler.prototype.clearNode = function () {
    // 仅清理阻塞型广告（播放前/暂停/插播）的遮罩，常驻广告另行清理。
    if (this.layer && this.layer.parentNode) this.layer.parentNode.removeChild(this.layer);
    this.layer = null;
    if (this.activeMedia && typeof this.activeMedia.pause === 'function') {
      try { this.activeMedia.pause(); this.activeMedia.removeAttribute('src'); this.activeMedia.load(); } catch (e) {}
    }
    this.activeMedia = null;
  };

  AdScheduler.prototype.clearStatic = function () {
    // 清理常驻广告：顶部滚动文字与贴片。
    if (this.topNode && this.topNode.parentNode) this.topNode.parentNode.removeChild(this.topNode);
    this.topNode = null;
    (this.stickerNodes || []).forEach(function (node) {
      if (node.parentNode) node.parentNode.removeChild(node);
    });
    (this.stickerTimers || []).forEach(clearInterval);
    this.stickerNodes = [];
    this.stickerTimers = [];
  };

  AdScheduler.prototype.checkMid = function () {
    var ad = this.get('mid');
    if (!ad || this.active || !this.video || !ad.mid) return;
    var duration = Number(this.video.duration) || 0;
    var current = Number(this.video.currentTime) || 0;
    var rules = ad.mid;
    var cues = [];
    (rules.seconds || []).forEach(function (t) { cues.push(Number(t)); });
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

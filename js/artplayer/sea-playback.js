/* 三端共用：解析结果归一化、全局清晰度队列、候选失败顺延。 */
(function (global) {
  'use strict'

  var DIRECT_RE = /\.(?:mp4|webm|ogg|ogv|m3u8|flv|mpd|mov|m4v)(?:[;]|$)/i

  function isDirectMedia(url) {
    var value = String(url || '')
    if (!value) return false
    var path = value.split(/[?#]/, 1)[0]
    return DIRECT_RE.test(path)
  }

  function mediaKind(url, hint) {
    var text = String(hint || '') + ' ' + String(url || '')
    if (/m3u8|apple\.mpegurl|\bhls\b/i.test(text)) return 'hls'
    if (/\.flv(?:[?#;]|$)|\bflv\b|x-flv/i.test(text)) return 'flv'
    if (/\.mpd(?:[?#;]|$)|\bdash\b|dash\+xml/i.test(text)) return 'dash'
    if (/\.(?:mp4|webm|ogg|ogv|mov|m4v)(?:[?#;]|$)/i.test(text)) return 'video'
    return 'auto'
  }

  // canPlayType 只能表示“可能支持”，无法识别部分 Chrome 版本的原生 HLS 兼容问题。
  // iOS / Safari 优先原生；其他平台先尝试 hls.js，不可用时再回退原生。
  function prefersNativeHls(video) {
    var nav = global.navigator || {}
    var ua = String(nav.userAgent || '')
    var platform = String(nav.platform || '')
    var isIOS = /iPad|iPhone|iPod/i.test(ua) || (platform === 'MacIntel' && Number(nav.maxTouchPoints) > 1)
    var isSafari = /Safari/i.test(ua) && !/Chrome|Chromium|CriOS|FxiOS|Edg|OPR|SamsungBrowser|Android/i.test(ua)
    if (!isIOS && !isSafari) return false
    if (!video || typeof video.canPlayType !== 'function') return true
    return Boolean(video.canPlayType('application/vnd.apple.mpegurl'))
  }

  function normalizeData(data, originalUrl) {
    if (isDirectMedia(originalUrl)) {
      return {
        qualities: [{ key: 'default', label: '默认', height: 0, candidates: [{ url: originalUrl, type: mediaKind(originalUrl), interface: -1 }] }],
        default_key: 'default', multiple: false, manual_required: false, direct: true
      }
    }
    var qualities = Array.isArray(data && data.qualities) ? data.qualities : []
      .map(function (group) {
        var candidates = Array.isArray(group && group.candidates) ? group.candidates : []
          .filter(function (item) { return item && item.url })
          .map(function (item) {
            return { url: String(item.url), type: item.type || mediaKind(item.url), interface: Number(item.interface) || 0 }
          })
        return {
          key: String(group.key || group.label || 'default'),
          label: String(group.label || group.key || '默认'),
          height: Number(group.height) || 0,
          candidates: candidates
        }
      })
      .filter(function (group) { return group.candidates.length })
    return {
      qualities: qualities,
      default_key: data && data.default_key,
      multiple: qualities.length > 1,
      manual_required: Boolean(data && data.manual_required),
      direct: false
    }
  }

  function PlaybackManager(options) {
    this.options = options || {}
    this.groups = []
    this.queue = []
    this.index = 0
    this.current = null
    this.currentGroup = null
    this.selectedKey = null
    this.status = 'idle'
    this.destroyed = false
    this.runId = 0
    this.attemptId = 0
    this.failed = false
    this.started = false
    this.watchdog = 0
    this.loadPromise = null
    this.direct = false
    this.resumeAt = 0
  }

  PlaybackManager.prototype.emit = function (extra) {
    if (this.destroyed) return
    var state = {
      groups: this.groups,
      selectedKey: this.selectedKey,
      currentKey: this.currentGroup ? this.currentGroup.key : this.selectedKey,
      currentLabel: this.currentGroup ? this.currentGroup.label : '',
      status: this.status,
      current: this.current,
      manualRequired: Boolean(this.data && this.data.manual_required)
    }
    if (extra) Object.keys(extra).forEach(function (key) { state[key] = extra[key] })
    if (typeof this.options.onState === 'function') this.options.onState(state)
  }

  PlaybackManager.prototype.clearWatchdog = function () {
    if (this.watchdog) global.clearTimeout(this.watchdog)
    this.watchdog = 0
  }

  PlaybackManager.prototype.disposeCurrent = function () {
    this.clearWatchdog()
    if (this.current && typeof this.options.dispose === 'function') {
      try { this.options.dispose(this.current.extras, this.current.candidate) } catch (e) {}
    }
    this.current = null
  }

  PlaybackManager.prototype.destroy = function () {
    this.destroyed = true
    this.runId += 1
    this.attemptId += 1
    this.disposeCurrent()
  }

  PlaybackManager.prototype.start = function () {
    var self = this
    this.runId += 1
    var runId = this.runId
    this.destroyed = false
    this.disposeCurrent()
    this.queue = []
    this.groups = []
    this.selectedKey = null
    this.status = 'parsing'
    this.data = null
    this.direct = false
    this.emit()
    var originalUrl = String(this.options.url || '')
    if (originalUrl.indexOf('//') === 0 && global.location && global.location.protocol) originalUrl = global.location.protocol + originalUrl
    else if (originalUrl.charAt(0) === '/' && global.location) originalUrl = global.location.origin + originalUrl
    var parsePromise = isDirectMedia(originalUrl)
      ? Promise.resolve(null)
      : Promise.resolve().then(function () { return self.options.parse(originalUrl) })
    parsePromise.then(function (result) {
      if (self.destroyed || runId !== self.runId) return
      var data = normalizeData(result, originalUrl)
      self.data = data
      self.direct = Boolean(data.direct)
      self.groups = data.qualities
      if (!self.groups.length) {
        self.status = 'error'
        self.emit({ error: '无法获取播放地址' })
        if (self.options.onFinal) self.options.onFinal('无法获取播放地址')
        return
      }
      if (data.manual_required && !data.default_key) {
        self.status = 'manual'
        self.selectedKey = self.groups[0].key
        self.emit()
        if (self.options.onManual) self.options.onManual()
        return
      }
      var startIndex = 0
      if (data.default_key) {
        var found = self.groupIndex(data.default_key)
        if (found >= 0) startIndex = found
      }
      self.buildQueue(startIndex)
      self.playNext(true)
    }).catch(function () {
      if (self.destroyed || runId !== self.runId) return
      self.status = 'error'
      self.emit({ error: '无法获取播放地址' })
      if (self.options.onFinal) self.options.onFinal('无法获取播放地址')
    })
  }

  PlaybackManager.prototype.retry = function () {
    this.start()
  }

  PlaybackManager.prototype.groupIndex = function (key) {
    for (var i = 0; i < this.groups.length; i += 1) {
      if (this.groups[i].key === key) return i
    }
    return -1
  }

  PlaybackManager.prototype.buildQueue = function (startIndex) {
    this.queue = []
    for (var i = Math.max(0, startIndex); i < this.groups.length; i += 1) {
      var group = this.groups[i]
      for (var j = 0; j < group.candidates.length; j += 1) {
        this.queue.push({ group: group, candidate: group.candidates[j] })
      }
    }
    this.index = 0
  }

  PlaybackManager.prototype.select = function (key) {
    var index = this.groupIndex(key)
    if (index < 0) return
    var position = this.options.capturePosition ? Number(this.options.capturePosition()) || 0 : 0
    this.runId += 1
    this.disposeCurrent()
    this.resumeAt = position
    if (this.options.onResume) this.options.onResume(this.resumeAt)
    this.selectedKey = key
    this.buildQueue(index)
    this.playNext(false)
  }

  PlaybackManager.prototype.playNext = function (resetAttempt) {
    var self = this
    if (this.destroyed) return
    if (this.index >= this.queue.length) {
      this.disposeCurrent()
      this.status = 'error'
      this.emit({ error: '无法获取播放地址' })
      if (this.options.onFinal) this.options.onFinal('无法获取播放地址')
      return
    }
    var item = this.queue[this.index]
    this.index += 1
    if (!item || !item.candidate) { this.playNext(); return }
    this.disposeCurrent()
    if (resetAttempt) {
      this.resumeAt = this.options.capturePosition ? Number(this.options.capturePosition()) || 0 : 0
      if (this.resumeAt > 1 && this.options.onResume) this.options.onResume(this.resumeAt)
    } else if (this.resumeAt > 1 && this.options.onResume) {
      this.options.onResume(this.resumeAt)
    }
    this.selectedKey = item.group.key
    this.currentGroup = item.group
    this.status = 'loading'
    this.started = false
    this.failed = false
    var attemptId = ++this.attemptId
    this.current = { extras: {}, candidate: item.candidate, attemptId: attemptId }
    this.emit()
    this.clearWatchdog()
    // 原始地址为直连媒体时，Web 端不做开播超时判定，也不把等待误判为地址失效。
    if (!(this.direct && this.options.disableDirectFallback)) {
      this.watchdog = global.setTimeout(function () {
        if (!self.current || self.current.attemptId !== attemptId || self.started) return
        self.failCurrent(attemptId, 'timeout')
      }, Number(this.options.startTimeout) || 12000)
    }

    Promise.resolve()
      .then(function () { return self.options.load(item.candidate, attemptId) })
      .then(function (extras) {
        if (self.destroyed || !self.current || self.current.attemptId !== attemptId) {
          if (extras && self.options.dispose) { try { self.options.dispose(extras, item.candidate) } catch (e) {} }
          return
        }
        self.current.extras = extras || {}
      })
      .catch(function () {
        self.failCurrent(attemptId, 'load')
      })
  }

  PlaybackManager.prototype.ready = function (attemptId) {
    if (!this.current || (attemptId != null && this.current.attemptId !== attemptId)) return
    // 已可解码但因浏览器自动播放策略暂停时，不应把“未出画”误判为地址失效。
    this.started = true
    this.status = 'ready'
    this.clearWatchdog()
    this.emit()
  }

  PlaybackManager.prototype.playing = function (attemptId) {
    if (!this.current || (attemptId != null && this.current.attemptId !== attemptId)) return
    this.started = true
    this.status = 'playing'
    this.clearWatchdog()
    this.emit()
    if (this.options.onPlaying) this.options.onPlaying()
  }

  PlaybackManager.prototype.failCurrent = function (attemptId, reason) {
    if (this.destroyed || !this.current) return
    if (attemptId != null && this.current.attemptId !== attemptId) return
    if (this.failed) return
    this.failed = true
    this.clearWatchdog()
    if (this.direct && this.options.disableDirectFallback) {
      // 直连地址没有可顺延的候选：保留当前媒体现场，直接进入失败状态，不清理、不换源。
      this.status = 'error'
      this.emit({ error: '无法获取播放地址', reason: reason || 'error' })
      if (this.options.onFinal) this.options.onFinal('无法获取播放地址')
      return
    }
    this.resumeAt = this.options.capturePosition ? Number(this.options.capturePosition()) || this.resumeAt : this.resumeAt
    if (this.resumeAt < 1) this.resumeAt = 0
    this.status = 'switching'
    this.emit({ reason: reason || 'error' })
    var self = this
    // 让旧媒体的 error 事件先结束，再清理并加载下一候选。
    global.setTimeout(function () {
      if (self.destroyed || !self.current || self.current.attemptId !== attemptId) return
      self.disposeCurrent()
      self.playNext(false)
    }, 30)
  }

  PlaybackManager.prototype.currentAttemptId = function () {
    return this.current ? this.current.attemptId : 0
  }

  function mountQualityControl(art, manager) {
    if (!art || !art.controls || typeof art.controls.add !== 'function') return null
    if (art.__seaQualityControl && typeof art.__seaQualityControl.bind === 'function') {
      return art.__seaQualityControl.bind(manager)
    }
    var style = document.getElementById('sea-quality-style')
    if (!style) {
      style = document.createElement('style')
      style.id = 'sea-quality-style'
      style.textContent = '.sea-quality-menu{position:absolute;right:10px;bottom:64px;z-index:80;min-width:112px;max-height:220px;overflow-y:auto;padding:5px;border:1px solid rgba(255,255,255,.14);border-radius:8px;background:rgba(12,13,17,.96);box-shadow:0 8px 24px rgba(0,0,0,.35);display:none}.sea-quality-menu.is-open{display:block}.sea-quality-menu button{display:flex;width:100%;align-items:center;justify-content:space-between;gap:14px;height:34px;padding:0 10px;border:0;border-radius:5px;background:transparent;color:#d8d8dc;font-size:12px;white-space:nowrap;cursor:pointer}.sea-quality-menu button:hover,.sea-quality-menu button:focus{background:rgba(255,255,255,.1);outline:0}.sea-quality-menu button.is-active{color:#ff9d19}.sea-quality-menu button span{font-size:10px;color:#888}.art-control-seaQuality{min-width:38px}.art-control-seaQuality .sea-quality-trigger{height:100%;padding:0 3px;border:0;background:none;color:inherit;font:inherit;font-size:12px;cursor:pointer}.sea-quality-toast{position:absolute;left:50%;top:16%;transform:translateX(-50%);z-index:45;padding:6px 12px;border-radius:14px;background:rgba(0,0,0,.68);color:#fff;font-size:12px;pointer-events:none}'
      document.head.appendChild(style)
    }
    var menu = document.createElement('div')
    menu.className = 'sea-quality-menu'
    var toast = 0
    var root = art.template && art.template.$player
    if (root) root.appendChild(menu)
    var lastGroups = []
    var lastKey = ''

    function close() {
      menu.classList.remove('is-open')
      menu.setAttribute('aria-hidden', 'true')
      var trigger = root && root.querySelector('.sea-quality-trigger')
      if (trigger) trigger.setAttribute('aria-expanded', 'false')
    }
    function open() {
      if (!lastGroups.length || (lastGroups.length < 2 && !(currentManager.data && currentManager.data.manual_required))) return
      menu.classList.add('is-open')
      menu.setAttribute('aria-hidden', 'false')
    }
    function showToast(text) {
      if (!root || !text) return
      var node = root.querySelector('.sea-quality-toast')
      if (!node) { node = document.createElement('div'); node.className = 'sea-quality-toast'; root.appendChild(node) }
      node.textContent = text
      node.style.display = 'block'
      global.clearTimeout(toast)
      toast = global.setTimeout(function () { node.style.display = 'none' }, 1800)
    }
    function render(state) {
      var groups = state.groups || []
      lastGroups = groups
      lastKey = state.currentKey || state.selectedKey
      var control = root && root.querySelector('.art-control-seaQuality')
      var visible = groups.length > 1 || state.manualRequired
      if (control) control.style.display = visible ? '' : 'none'
      var trigger = control && control.querySelector('.sea-quality-trigger')
      if (trigger) trigger.textContent = state.currentLabel || (groups[0] && groups[0].label) || '清晰度'
      if (!visible) {
        close()
        art.seaUpdateResponsiveControls && art.seaUpdateResponsiveControls()
        return
      }
      var signature = groups.map(function (g) { return g.key }).join('|') + '#' + lastKey
      if (menu.dataset.signature !== signature) {
        menu.dataset.signature = signature
        menu.textContent = ''
        groups.forEach(function (group) {
          var button = document.createElement('button')
          button.type = 'button'
          button.dataset.key = group.key
          button.setAttribute('role', 'menuitemradio')
          button.setAttribute('aria-checked', group.key === lastKey ? 'true' : 'false')
          if (group.key === lastKey) button.className = 'is-active'
          var label = document.createElement('b')
          label.textContent = group.label
          var hint = document.createElement('span')
          hint.textContent = group.height >= 4320 ? '8K' : (group.height >= 2160 ? '超清' : '')
          button.appendChild(label)
          button.appendChild(hint)
          button.addEventListener('click', function (event) {
            event.preventDefault()
            event.stopPropagation()
            currentManager.select(group.key)
            close()
          })
          menu.appendChild(button)
        })
      } else {
        Array.prototype.forEach.call(menu.children, function (button) {
          var active = button.dataset.key === lastKey
          button.classList.toggle('is-active', active)
          button.setAttribute('aria-checked', active ? 'true' : 'false')
        })
      }
      art.seaUpdateResponsiveControls && art.seaUpdateResponsiveControls()
    }
    function toggle(event) {
      if (event) { event.preventDefault(); event.stopPropagation() }
      if (menu.classList.contains('is-open')) close(); else open()
      try { art.controls.show = true } catch (e) {}
      var button = root && root.querySelector('.sea-quality-trigger')
      if (button) button.setAttribute('aria-expanded', menu.classList.contains('is-open') ? 'true' : 'false')
    }
    try {
      art.controls.add({
        name: 'seaQuality',
        position: 'right',
        index: 60,
        html: '<button type="button" class="sea-quality-trigger" aria-haspopup="menu" aria-expanded="false">清晰度</button>'
      })
      var trigger = root && root.querySelector('.sea-quality-trigger')
      if (trigger) trigger.addEventListener('click', toggle)
    } catch (e) { return null }
    document.addEventListener('pointerdown', function (event) {
      if (!menu.classList.contains('is-open')) return
      if (menu.contains(event.target) || (event.target.closest && event.target.closest('.art-control-seaQuality'))) return
      close()
    }, true)
    var currentManager = manager
    var previousStateHandler = manager.options.onState
    manager.options.onState = function (state) {
      if (previousStateHandler) previousStateHandler(state)
      render(state)
      if (state.status === 'switching' && state.currentLabel) showToast('正在切换播放线路…')
      if (state.status === 'playing' && state.currentKey && state.currentKey !== currentManager._seaLastNotifiedKey) {
        if (currentManager._seaLastNotifiedKey) showToast('已切换至 ' + state.currentLabel)
        currentManager._seaLastNotifiedKey = state.currentKey
      }
    }
    render({ groups: manager.groups, currentLabel: '', manualRequired: false })
    var handle = {
      update: render,
      close: close,
      bind: function (nextManager) {
        close()
        currentManager = nextManager
        previousStateHandler = nextManager.options.onState
        nextManager.options.onState = function (state) {
          if (previousStateHandler) previousStateHandler(state)
          render(state)
          if (state.status === 'playing' && state.currentKey && state.currentKey !== nextManager._seaLastNotifiedKey) {
            nextManager._seaLastNotifiedKey = state.currentKey
          }
        }
        render({ groups: nextManager.groups, currentLabel: '', manualRequired: false })
        return handle
      }
    }
    art.__seaQualityControl = handle
    return handle
  }

  // 三端共用：横竖屏切换控件。仅手机/平板、且处于全屏时显示；旋转整个播放容器（含控制栏）。
  function mountRotateControl(art, options) {
    if (!art || !art.controls || typeof art.controls.add !== 'function') return null
    if (art.__seaRotateControl) return art.__seaRotateControl
    options = options || {}
    if (options.mobile === false) return null
    var root = art.template && art.template.$player
    var target = options.target || root
    var view = (target && target.ownerDocument && target.ownerDocument.defaultView) || window
    var desired = null // null 跟随设备；landscape/portrait 为用户指定方向
    var fullscreen = false

    function physicalOrientation() {
      var size = viewportSize()
      return size.width > size.height ? 'landscape' : 'portrait'
    }

    function effectiveOrientation() {
      return desired || physicalOrientation()
    }

    function viewportSize() {
      return { width: view.innerWidth || 0, height: view.innerHeight || 0 }
    }

    function applyViewportVars() {
      if (!target) return
      var size = viewportSize()
      target.style.setProperty('--sea-screen-w', size.width + 'px')
      target.style.setProperty('--sea-screen-h', size.height + 'px')
    }

    function updateControl() {
      var control = art.controls && art.controls.seaRotate
      if (!control) return
      control.style.display = fullscreen ? '' : 'none'
      var orientation = effectiveOrientation()
      var label = orientation === 'landscape' ? '切换为竖屏' : '切换为横屏'
      control.setAttribute('aria-label', label)
      control.setAttribute('title', label)
    }

    function refreshPlayer() {
      ;[0, 180, 420].forEach(function (delay) {
        window.setTimeout(function () {
          try {
            art.emit('resize')
            art.seaRefreshResponsiveControls && art.seaRefreshResponsiveControls()
          } catch (e) { /* 播放器销毁后无需刷新 */ }
        }, delay)
      })
    }

    function render() {
      var forced = fullscreen && Boolean(desired) && desired !== physicalOrientation()
      if (target) {
        if (forced) {
          applyViewportVars()
          target.setAttribute('data-sea-orient', desired)
          if (view.document && view.document.documentElement) view.document.documentElement.classList.add('sea-rotate-lock')
        } else {
          target.removeAttribute('data-sea-orient')
          target.style.removeProperty('--sea-screen-w')
          target.style.removeProperty('--sea-screen-h')
          if (view.document && view.document.documentElement) view.document.documentElement.classList.remove('sea-rotate-lock')
        }
      }
      updateControl()
      refreshPlayer()
    }

    function setOrientation(next) {
      desired = next === 'landscape' || next === 'portrait' ? next : null
      if (desired && typeof options.onManualChange === 'function') options.onManualChange(desired)
      render()
      return effectiveOrientation()
    }

    function toggle() {
      if (!fullscreen) return false
      return setOrientation(effectiveOrientation() === 'landscape' ? 'portrait' : 'landscape')
    }

    // 由各端全屏状态变化时调用；退出全屏自动恢复跟随设备并隐藏入口。
    function syncFullscreen(value) {
      var next = Boolean(value)
      if (fullscreen === next) return
      fullscreen = next
      if (!next) desired = null
      render()
    }

    function onViewportChange() {
      render()
    }

    try {
      art.controls.add({
        name: 'seaRotate',
        position: 'right',
        index: 35,
        tooltip: '横屏/竖屏',
        html: '<i class="art-icon art-icon-sea-rotate"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" style="fill:none;stroke:currentColor" aria-hidden="true"><rect x="8.5" y="6.5" width="7" height="11" rx="1.6"/><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/></svg></i>',
        click: toggle
      })
    } catch (e) { return null }

    window.addEventListener('resize', onViewportChange)
    window.addEventListener('orientationchange', onViewportChange)
    if (view !== window) {
      view.addEventListener('resize', onViewportChange)
      view.addEventListener('orientationchange', onViewportChange)
    }
    art.on('destroy', function () {
      window.removeEventListener('resize', onViewportChange)
      window.removeEventListener('orientationchange', onViewportChange)
      if (view !== window) {
        view.removeEventListener('resize', onViewportChange)
        view.removeEventListener('orientationchange', onViewportChange)
      }
      fullscreen = false
      desired = null
      if (target) {
        target.removeAttribute('data-sea-orient')
        target.style.removeProperty('--sea-screen-w')
        target.style.removeProperty('--sea-screen-h')
      }
      if (view.document && view.document.documentElement) view.document.documentElement.classList.remove('sea-rotate-lock')
    })
    updateControl()

    var handle = {
      toggle: toggle,
      syncFullscreen: syncFullscreen,
      setOrientation: setOrientation,
      isManual: function () { return Boolean(desired) },
      get orientation() { return effectiveOrientation() }
    }
    art.__seaRotateControl = handle
    art.seaRotate = handle
    return handle
  }

  // CSS 整体旋转后，原插件按 clientX 计算横向滑块会失效。
  // 仅在强制旋转时直接接管四个滑块，并通过公开 plugin.config 同步配置；未旋转仍走原逻辑。
  function mountRotatedDanmakuSliders(art) {
    if (!art || !art.template || !art.template.$player || art.__seaRotatedSliders) return
    var root = art.template.$player
    var target = root.closest('.sea-player-shell,.player') || root
    var doc = root.ownerDocument
    var view = doc.defaultView || window
    var session = null
    var suppressClickUntil = 0

    var DEFAULT_MARGIN_STEPS = [
      { name: '1/4', value: [10, '75%'] },
      { name: '半屏', value: [10, '50%'] },
      { name: '3/4', value: [10, '25%'] },
      { name: '满屏', value: [10, 10] }
    ]
    var DEFAULT_SPEED_STEPS = [
      { name: '极慢', value: 10 },
      { name: '较慢', value: 7.5 },
      { name: '适中', value: 5 },
      { name: '较快', value: 2.5 },
      { name: '极快', value: 1 }
    ]

    function orientation() {
      var value = target.getAttribute('data-sea-orient')
      if (value === 'landscape' || value === 'portrait') return value
      if (doc.documentElement.classList.contains('sea-rotate-lock')) {
        var shell = doc.querySelector('.sea-player-shell')
        return shell && shell.getAttribute('data-sea-orient')
      }
      return null
    }

    function rowFromEvent(event) {
      if (!event.target || !event.target.closest) return null
      return event.target.closest('.apd-config-opacity,.apd-config-margin,.apd-config-fontSize,.apd-config-speed')
    }

    function optionsFor(row) {
      var plugin = art.plugins && art.plugins.artplayerPluginDanmuku
      var option = plugin && plugin.option || {}
      if (row.classList.contains('apd-config-opacity')) {
        return { key: 'opacity', min: Number(option.OPACITY && option.OPACITY.min) || 0, max: Number(option.OPACITY && option.OPACITY.max) || 100, steps: [] }
      }
      if (row.classList.contains('apd-config-margin')) {
        var margin = option.MARGIN && option.MARGIN.steps
        return { key: 'margin', steps: Array.isArray(margin) && margin.length ? margin : DEFAULT_MARGIN_STEPS }
      }
      if (row.classList.contains('apd-config-fontSize')) {
        return { key: 'fontSize', min: Number(option.FONT_SIZE && option.FONT_SIZE.min) || 12, max: Number(option.FONT_SIZE && option.FONT_SIZE.max) || 120, steps: [] }
      }
      var speed = option.SPEED && option.SPEED.steps
      return { key: 'speed', steps: Array.isArray(speed) && speed.length ? speed : DEFAULT_SPEED_STEPS }
    }

    function block(event) {
      if (event.cancelable) event.preventDefault()
      event.stopImmediatePropagation()
    }

    function update(point) {
      if (!session || !point) return
      var row = session.row
      var slider = row.querySelector('.apd-slider')
      if (!slider) return
      var rect = slider.getBoundingClientRect()
      if (!rect.height) return
      var direction = orientation()
      var progress = direction === 'landscape'
        ? (Number(point.clientY) - rect.top) / rect.height
        : 1 - (Number(point.clientY) - rect.top) / rect.height
      progress = Math.max(0, Math.min(1, progress))
      var options = optionsFor(row)
      var value
      var step = null
      if (options.steps.length) {
        value = Math.round(progress * (options.steps.length - 1))
        step = options.steps[value]
      } else {
        value = Math.round(options.min + progress * (options.max - options.min))
      }
      if (session.value === value) return
      session.value = value
      session.progress = progress
      session.label = step ? step.name : (options.key === 'opacity' ? value + '%' : value + 'px')

      function paint() {
        var currentRow = doc.querySelector('.apd-config-' + options.key)
        if (!currentRow) return
        var currentSlider = currentRow.querySelector('.apd-slider')
        var valueNode = currentRow.querySelector('.apd-value')
        var dot = currentSlider && currentSlider.querySelector('.apd-slider-dot')
        var fill = currentSlider && currentSlider.querySelector('.apd-slider-progress')
        if (dot) dot.style.left = (progress * 100) + '%'
        if (fill && !options.steps.length) fill.style.width = (progress * 100) + '%'
        if (valueNode) valueNode.textContent = session.label
      }
      paint()

      var engine = art.__seaDanmakuEngine
      if (engine) engine._seaSliderDragging = true
      var plugin = art.plugins && art.plugins.artplayerPluginDanmuku
      if (plugin && typeof plugin.config === 'function') {
        var payload = {}
        if (options.key === 'opacity') payload.opacity = value / 100
        else if (options.key === 'fontSize') payload.fontSize = value
        else if (step) payload[options.key] = step.value
        try { plugin.config(payload) } catch (e) { /* 配置失败不中断拖动 */ }
      }
      // 某些配置会同步重建面板；在当前节点上再绘制一次，避免显示被旧值覆盖。
      view.requestAnimationFrame(paint)
      if (art.controls) {
        art.controls.show = true
        art.controls.timer = Date.now()
      }
      try { root.dispatchEvent(new view.Event('sea:control-activity', { bubbles: true })) } catch (e) { /* ignore */ }
    }

    function start(event, row, touch) {
      if (!orientation()) return false
      block(event)
      session = { row: row, touch: touch, pointerId: event.pointerId, value: null }
      row.style.touchAction = 'none'
      update(event)
      return true
    }

    function onPointerDown(event) {
      var row = rowFromEvent(event)
      if (!row || !orientation()) return
      if (Date.now() < suppressClickUntil) { block(event); return }
      start(event, row, false)
    }
    function onPointerMove(event) {
      if (!session || session.touch) return
      if (session.pointerId != null && event.pointerId != null && event.pointerId !== session.pointerId) return
      block(event)
      update(event)
    }
    function finishSession() {
      var engine = art.__seaDanmakuEngine
      if (engine) {
        engine._seaSliderDragging = false
        if (typeof engine.applyPrefs === 'function') {
          try { engine.applyPrefs() } catch (e) { /* ignore */ }
        }
      }
      session = null
    }
    function endPointer(event) {
      if (!session || session.touch) return
      if (event && session.pointerId != null && event.pointerId != null && event.pointerId !== session.pointerId) return
      if (event) { block(event); update(event) }
      finishSession()
      suppressClickUntil = Date.now() + 400
    }
    function onTouchStart(event) {
      var row = rowFromEvent(event)
      if (!row || !orientation()) return
      if (session && !session.touch) { block(event); return }
      var point = event.touches && event.touches[0]
      if (point) start(point, row, true)
    }
    function onTouchMove(event) {
      if (!session || !session.touch) return
      block(event)
      var point = event.touches && event.touches[0]
      if (point) update(point)
    }
    function onTouchEnd(event) {
      if (!session || !session.touch) return
      block(event)
      var point = event.changedTouches && event.changedTouches[0]
      if (point) update(point)
      finishSession()
      suppressClickUntil = Date.now() + 700
    }
    function onClick(event) {
      var row = rowFromEvent(event)
      if (!row || !orientation()) return
      block(event)
    }

    root.addEventListener('pointerdown', onPointerDown, true)
    root.addEventListener('touchstart', onTouchStart, { capture: true, passive: false })
    root.addEventListener('click', onClick, true)
    doc.addEventListener('pointermove', onPointerMove, { capture: true, passive: false })
    doc.addEventListener('pointerup', endPointer, true)
    doc.addEventListener('pointercancel', endPointer, true)
    doc.addEventListener('touchmove', onTouchMove, { capture: true, passive: false })
    doc.addEventListener('touchend', onTouchEnd, { capture: true, passive: false })
    doc.addEventListener('touchcancel', onTouchEnd, true)
    art.__seaRotatedSliders = true
    art.on('destroy', function () {
      root.removeEventListener('pointerdown', onPointerDown, true)
      root.removeEventListener('touchstart', onTouchStart, true)
      root.removeEventListener('click', onClick, true)
      doc.removeEventListener('pointermove', onPointerMove, { capture: true })
      doc.removeEventListener('pointerup', endPointer, true)
      doc.removeEventListener('pointercancel', endPointer, true)
      doc.removeEventListener('touchmove', onTouchMove, { capture: true })
      doc.removeEventListener('touchend', onTouchEnd, true)
      doc.removeEventListener('touchcancel', onTouchEnd, true)
    })
  }

  // 将弹幕设置菜单固定放在“弹幕互动”下方；若互动入口稍后注册也可重新排序。
  function addDanmakuSetting(art, options) {
    if (!art || !art.setting || typeof art.setting.add !== 'function') return null
    options = options || {}
    var control = art.setting.find('danmakuSettings')
    if (!control) {
      try {
        control = art.setting.add({
          name: 'danmakuSettings',
          html: '弹幕设置',
          tooltip: '',
          icon: '<i class="art-icon art-icon-sea-dm-settings"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/></svg></i>',
          onClick: function () { return '' }
        })
      } catch (e) {
        return null
      }
    }
    // 切集后弹幕面板可能已重建，每次绑定都更新为当前处理函数。
    control.onClick = function () {
      try { art.setting.show = false } catch (e) { /* ignore */ }
      if (typeof options.onClick === 'function') options.onClick()
      return ''
    }
    function placeAfterInteraction() {
      var setting = art.setting
      var interaction = setting && setting.find('danmakuInteraction')
      var settings = setting && setting.find('danmakuSettings')
      if (!interaction || !settings) return
      var list = setting.option
      if (Array.isArray(list)) {
        var from = list.indexOf(settings)
        if (from >= 0) list.splice(from, 1)
        var at = list.indexOf(interaction)
        if (at >= 0) list.splice(at + 1, 0, settings)
        else list.push(settings)
      }
      if (interaction.$item && settings.$item && interaction.$item.parentElement === settings.$item.parentElement) {
        var parent = interaction.$item.parentElement
        if (interaction.$item.nextSibling !== settings.$item) {
          parent.insertBefore(settings.$item, interaction.$item.nextSibling)
        }
      }
    }
    placeAfterInteraction()
    art.seaPlaceDanmakuSetting = placeAfterInteraction
    return { control: control, placeAfterInteraction: placeAfterInteraction }
  }

  // Web 与手机 App 共用：按控制栏的真实可用宽度逐级收起次要入口。
  // 非全屏时下一集始终隐藏；全屏时顺序：下一集 → 全局设置 → 清晰度/旋转 → 弹幕设置 → 输入区 → 整个弹幕区。
  // 播放、音量、全屏始终恢复 display，不参与折叠。
  function mountResponsiveControls(art, options) {
    if (!art || !art.controls || !art.template || !art.template.$player) return null
    options = options || {}
    var root = art.template.$player
    var target = options.target || root
    var view = (target && target.ownerDocument && target.ownerDocument.defaultView) || window
    var frame = 0
    var fallbackTimer = 0
    var resizeObserver = null
    var mutationObserver = null
    var INPUT_MIN_WIDTH = 80
    var EPSILON = 0.5

    function outerWidth(el) {
      if (!el) return 0
      var cs = view.getComputedStyle(el)
      if (cs.display === 'none' || cs.visibility === 'hidden' || cs.position === 'absolute') return 0
      var width = el.offsetWidth || 0
      if (!width) return 0
      return width + (Number.parseFloat(cs.marginLeft) || 0) + (Number.parseFloat(cs.marginRight) || 0)
    }

    function gapOf(el) {
      if (!el) return 0
      var cs = view.getComputedStyle(el)
      return Number.parseFloat(cs.columnGap || cs.gap) || 0
    }

    // 计算中间弹幕区在“输入框 80px”状态下所需的最小宽度。
    // 不直接累加当前输入框宽度，避免上一轮压缩结果影响下一轮判断。
    function minimumCenterWidth(center, withInput, withSend) {
      if (!center) return 0
      var dm = center.querySelector('.art-controls-center > .artplayer-plugin-danmuku')
      if (!dm || view.getComputedStyle(dm).display === 'none') return 0
      var centerStyle = view.getComputedStyle(center)
      var total = (Number.parseFloat(centerStyle.paddingLeft) || 0) + (Number.parseFloat(centerStyle.paddingRight) || 0)
      var directCount = 0
      var emitter = dm.querySelector('.apd-emitter')

      Array.prototype.forEach.call(dm.children, function (child) {
        if (child === emitter) return
        var width = outerWidth(child)
        if (width > 0) {
          total += width
          directCount += 1
        }
      })

      if (emitter) {
        var emitterWidth = 0
        var emitterCount = 0
        Array.prototype.forEach.call(emitter.children, function (child) {
          var isInput = child.classList.contains('apd-input')
          var isSend = child.classList.contains('apd-send')
          if (isInput && !withInput) return
          if (isSend && !withSend) return
          if (isInput) {
            emitterWidth += INPUT_MIN_WIDTH
            emitterCount += 1
            return
          }
          var width = outerWidth(child)
          if (width > 0) {
            emitterWidth += width
            emitterCount += 1
          }
        })
        if (emitterCount) {
          emitterWidth += gapOf(emitter) * Math.max(0, emitterCount - 1)
          total += emitterWidth
          directCount += 1
        }
      }

      if (directCount > 1) total += gapOf(dm) * (directCount - 1)
      return total
    }

    function isFullscreen() {
      if (typeof options.isFullscreen === 'function') return Boolean(options.isFullscreen())
      return Boolean(art.fullscreen || art.fullscreenWeb || target.getAttribute('data-sea-fullscreen-mode'))
    }

    function applyStage(stage) {
      // React 会重写手机端 .player 的 className；折叠状态必须放在它不管理的 data 属性上。
      var flags = {
        seaNextCollapsed: !isFullscreen() || stage >= 1,
        seaSettingCollapsed: stage >= 2,
        seaExtraCollapsed: stage >= 3,
        seaDmConfigCollapsed: stage >= 4,
        seaDmInputCollapsed: stage >= 5,
        seaDmBarCollapsed: stage >= 6
      }
      Object.keys(flags).forEach(function (key) {
        var value = flags[key] ? '1' : '0'
        target.dataset[key] = value
        // 手机端 React 可能重写外层 .player 的未知属性；ArtPlayer 根节点由本模块维护。
        root.dataset[key] = value
      })
      var input = root.querySelector('.art-controls-center .apd-input')
      if (input) input.style.minWidth = stage < 5 ? INPUT_MIN_WIDTH + 'px' : ''
    }

    function keepEssentialControls() {
      // 只清除本控制器可能写入的内联隐藏，不覆盖业务方按功能提供的样式。
      ;['playAndPause', 'volume', 'seaFullscreen'].forEach(function (name) {
        var control = art.controls && art.controls[name]
        if (control) control.style.removeProperty('display')
      })
    }

    function update() {
      frame = 0
      if (!root.isConnected) return
      keepEssentialControls()
      var controls = root.querySelector('.art-controls')
      var left = root.querySelector('.art-controls-left')
      var center = root.querySelector('.art-controls-center')
      var right = root.querySelector('.art-controls-right')
      if (!controls || !center || !left || !right) {
        applyStage(6)
        return
      }

      var stage = 0
      for (; stage <= 5; stage += 1) {
        applyStage(stage)
        var withInput = stage < 5
        var required = minimumCenterWidth(center, withInput, stage < 5)
        // 不能用 getBoundingClientRect：整个播放器 CSS 旋转后，返回的是旋转后的坐标轴。
        // offsetLeft/offsetWidth 是未变换的布局尺寸，横屏旋转时才能正确判断三栏是否重叠。
        var leftStart = left.offsetLeft
        var leftEnd = left.offsetLeft + left.offsetWidth
        var centerStart = center.offsetLeft
        var centerEnd = center.offsetLeft + center.offsetWidth
        var rightStart = right.offsetLeft
        var rightEnd = right.offsetLeft + right.offsetWidth
        // ArtPlayer 手机端左右栏有负外边距，会超出 controls 自身宽度；边界应对齐播放器根节点。
        var rowStart = -controls.offsetLeft
        var rowEnd = root.clientWidth - controls.offsetLeft
        var centerFits = !required || center.clientWidth + EPSILON >= required
        // 弹幕尚未加载时 required 可能为 0，因此还必须检查左右按钮是否越界、三栏是否重叠。
        var rowFits = leftStart >= rowStart - 1 &&
          rightEnd <= rowEnd + 1 &&
          leftEnd <= centerStart + 1 &&
          centerEnd <= rightStart + 1
        if (centerFits && rowFits) break
      }
      if (stage >= 6) applyStage(6)
      target.dataset.seaCoreCompact = stage >= 6 ? '1' : '0'
      root.dataset.seaCoreCompact = stage >= 6 ? '1' : '0'
      if (stage >= 2 && art.setting && art.setting.show) {
        try { art.setting.show = false } catch (e) { /* ignore */ }
      }
      if (stage >= 3 && art.__seaQualityControl) art.__seaQualityControl.close()
      if (stage >= 4) {
        Array.prototype.forEach.call(root.querySelectorAll('.sea-dm-native-pop[data-dm-popup="config"].is-open'), function (panel) {
          panel.classList.remove('is-open')
        })
      }
      if (stage >= 5) {
        var active = view.document.activeElement
        if (active && active.classList && active.classList.contains('apd-input')) {
          try { active.blur() } catch (e) { /* ignore */ }
        }
      }
      if (stage >= 6) {
        Array.prototype.forEach.call(root.querySelectorAll('.sea-dm-native-pop.is-open'), function (panel) {
          panel.classList.remove('is-open')
        })
      }
    }

    function schedule() {
      if (frame) view.cancelAnimationFrame(frame)
      if (fallbackTimer) view.clearTimeout(fallbackTimer)
      // 后台标签/部分 WebView 可能暂停 rAF；保留定时器兜底，避免初始极窄宽度不折叠。
      fallbackTimer = view.setTimeout(function () {
        fallbackTimer = 0
        if (frame) {
          view.cancelAnimationFrame(frame)
          frame = 0
        }
        update()
      }, 80)
      frame = view.requestAnimationFrame(function () {
        frame = 0
        if (fallbackTimer) {
          view.clearTimeout(fallbackTimer)
          fallbackTimer = 0
        }
        update()
      })
    }

    art.seaUpdateResponsiveControls = schedule
    art.seaUpdateResponsiveControls.update = update
    art.seaRefreshResponsiveControls = update
    art.on('resize', schedule)
    view.addEventListener('resize', schedule)
    view.visualViewport && view.visualViewport.addEventListener('resize', schedule)
    if (view.ResizeObserver) {
      resizeObserver = new view.ResizeObserver(schedule)
      resizeObserver.observe(target)
    }
    var controlsRoot = root.querySelector('.art-controls')
    if (view.MutationObserver && controlsRoot) {
      mutationObserver = new view.MutationObserver(schedule)
      mutationObserver.observe(controlsRoot, { childList: true, subtree: true })
    }
    update()
    var timeout = view.setTimeout(schedule, 300)
    art.on('destroy', function () {
      if (frame) view.cancelAnimationFrame(frame)
      if (fallbackTimer) view.clearTimeout(fallbackTimer)
      view.clearTimeout(timeout)
      resizeObserver && resizeObserver.disconnect()
      mutationObserver && mutationObserver.disconnect()
      view.removeEventListener('resize', schedule)
      view.visualViewport && view.visualViewport.removeEventListener('resize', schedule)
    })
    return { update: update, schedule: schedule }
  }

  function autoplayErrorName(error) {
    return String(error && (error.name || error.code) || '')
  }

  function isAutoplayDenied(error) {
    if (!error) return false
    var name = autoplayErrorName(error)
    if (name === 'NotAllowedError' || name === 'NotAllowed' || name === '1' && /autoplay|gesture/i.test(error.message || '')) return true
    // 部分旧 WebView 会用 SecurityError 表达“需要用户手势”，但不能把所有安全错误都当成自动播放限制。
    return name === 'SecurityError' && /autoplay|user gesture|gesture|permission/i.test(String(error.message || ''))
  }

  function isPlayInterrupted(error) {
    var name = autoplayErrorName(error)
    return name === 'AbortError' || name === 'Abort'
  }

  function MediaPolicy(art, options) {
    this.art = art
    this.video = art.video
    this.options = options || {}
    this.scope = this.options.scope || 'web'
    this.storageKey = 'sea_media_sound_intent'
    this.soundIntent = this.readIntent()
    this.audibleAutoplayBlocked = false
    this.fallbackUsed = false
    this.requestSerial = 0
    this.sourceSerial = 0
    this.inFlight = null
    this.destroyed = false
    this.state = 'idle'
    this.errorName = ''
    this.blocked = false
    this.lastMuted = Boolean(this.video.muted)
    this.lastVolume = Number(this.video.volume)
    this.lastAudibleVolume = this.lastVolume > 0 ? this.lastVolume : 1
    this.expectedMute = null
    this.expectedVolume = null
    this.callbacks = {
      onBlocked: this.options.onBlocked || function () {},
      onPlaybackStart: this.options.onPlaybackStart || function () {},
      onPlayError: this.options.onPlayError || function () {}
    }
    var self = this
    this.onVolumeChange = function () { self.handleVolumeChange() }
    this.onPlayEvent = function () { self.handlePlayEvent() }
    this.onPlaybackStartEvent = function () { self.handlePlaybackStart() }
    this.onPause = function () { self.handlePause() }
    this.onEnded = function () { self.handleEnded() }
    this.onSourceChanged = function () { self.updateSoundHint() }
    this.video.addEventListener('volumechange', this.onVolumeChange)
    this.video.addEventListener('play', this.onPlayEvent)
    this.video.addEventListener('playing', this.onPlaybackStartEvent)
    this.video.addEventListener('pause', this.onPause)
    this.video.addEventListener('ended', this.onEnded)
    this.video.addEventListener('emptied', this.onSourceChanged)
    this.video.addEventListener('loadedmetadata', this.onSourceChanged)
    art.on('destroy', function () { self.destroy() })
    this.soundHint = createSoundHint(art, this)
    this.handleVolumeChange(true)
  }

  MediaPolicy.prototype.readIntent = function () {
    try {
      var value = global.sessionStorage.getItem(this.storageKey)
      return value === 'on' || value === 'off' ? value : 'auto'
    } catch (e) { return 'auto' }
  }

  MediaPolicy.prototype.writeIntent = function () {
    try {
      if (this.soundIntent === 'auto') global.sessionStorage.removeItem(this.storageKey)
      else global.sessionStorage.setItem(this.storageKey, this.soundIntent)
    } catch (e) { /* 隐私模式下仅在当前实例保留 */ }
  }

  MediaPolicy.prototype.setCallbacks = function (callbacks) {
    var self = this
    if (!callbacks) return
    ;['onBlocked', 'onPlaybackStart', 'onPlayError'].forEach(function (name) {
      if (typeof callbacks[name] === 'function') self.callbacks[name] = callbacks[name]
    })
  }

  MediaPolicy.prototype.snapshot = function () {
    return {
      state: this.state,
      soundIntent: this.soundIntent,
      muted: Boolean(this.video.muted),
      volume: Number(this.video.volume),
      blocked: this.blocked,
      fallbackUsed: this.fallbackUsed,
      audibleAutoplayBlocked: this.audibleAutoplayBlocked,
      requestId: this.requestSerial,
      sourceId: this.sourceSerial,
      errorName: this.errorName
    }
  }

  MediaPolicy.prototype.emitState = function () {
    try { this.art.emit('sea:mediapolicy', this.snapshot()) } catch (e) { /* 状态事件不影响播放 */ }
  }

  MediaPolicy.prototype.setState = function (state) {
    this.state = state
    var container = this.options.container
    if (container && container.classList) {
      container.classList.toggle('sea-media-blocked', state === 'blocked-needs-gesture')
      container.classList.toggle('sea-media-playing', state === 'playing-audible' || state === 'playing-muted')
    }
    this.emitState()
  }

  MediaPolicy.prototype.setIntent = function (intent) {
    this.soundIntent = intent
    this.writeIntent()
    if (intent === 'on') {
      this.video.__seaSoundUnlocked = true
      this.fallbackUsed = false
    }
    this.updateSoundHint()
  }

  MediaPolicy.prototype.setMuted = function (muted) {
    muted = Boolean(muted)
    this.expectedMute = this.video.muted === muted ? null : muted
    this.lastMuted = muted
    this.video.muted = muted
  }

  MediaPolicy.prototype.restoreAudibleVolume = function () {
    if (Number(this.video.volume) > 0) return
    var volume = this.lastAudibleVolume > 0 ? this.lastAudibleVolume : 1
    this.expectedVolume = volume
    this.lastVolume = volume
    this.video.volume = volume
  }

  MediaPolicy.prototype.applySoundForRequest = function (options) {
    var userGesture = Boolean(options && options.userGesture)
    if (this.soundIntent === 'off') {
      this.setMuted(true)
    } else if (this.audibleAutoplayBlocked && !userGesture) {
      // 声音意愿为 on 也不等于新片源获得自动播放授权；无人交互时先静音，用户点击再试有声。
      this.setMuted(true)
    } else {
      // 默认有声优先；用户手势中的播放可以重新申请有声权限。
      this.setMuted(false)
      this.restoreAudibleVolume()
    }
  }

  MediaPolicy.prototype.prepareSource = function () {
    this.sourceSerial += 1
    this.requestSerial += 1
    this.inFlight = null
    this.fallbackUsed = false
    this.blocked = false
    this.errorName = ''
    this.setState('loading')
    return this.sourceSerial
  }

  MediaPolicy.prototype.cancel = function () {
    this.requestSerial += 1
    this.inFlight = null
    this.blocked = false
    this.setState('paused')
  }

  MediaPolicy.prototype.isCurrent = function (requestId) {
    return !this.destroyed && requestId === this.requestSerial
  }

  MediaPolicy.prototype.play = function (options) {
    options = options || {}
    if (this.destroyed) return Promise.resolve({ status: 'destroyed' })
    if (!options.userGesture && global.document && global.document.hidden) {
      return Promise.resolve({ status: 'hidden' })
    }
    if (!this.video.paused && !this.video.ended) {
      this.blocked = false
      return Promise.resolve({ status: 'already-playing' })
    }
    // 同一请求的 metadata/canplay/resume 多次触发时合并，避免旧 Promise 把新片源静音。
    if (this.inFlight && !options.userGesture && !options.force) return this.inFlight.promise
    var requestId = ++this.requestSerial
    if (options.userGesture) this.fallbackUsed = false
    this.blocked = false
    this.errorName = ''
    if (options.preserveSound !== true) this.applySoundForRequest(options)
    this.setState(this.video.muted || Number(this.video.volume) === 0 ? 'trying-muted' : 'trying-audible')
    var self = this
    var allowFallback = options.reason !== 'sound-unlock' && (!options.userGesture || this.soundIntent === 'auto')
    var promise = this.attempt(requestId, false, allowFallback).then(function (result) {
      if (self.isCurrent(requestId) && self.inFlight && self.inFlight.id === requestId) self.inFlight = null
      return result
    })
    this.inFlight = { id: requestId, promise: promise }
    return promise
  }

  MediaPolicy.prototype.attempt = function (requestId, isFallback, allowFallback) {
    if (!this.isCurrent(requestId)) return Promise.resolve({ status: 'stale' })
    var self = this
    var startedAudible = !this.video.muted && Number(this.video.volume) > 0
    function rejected(error) {
      if (!self.isCurrent(requestId)) return { status: 'stale' }
      var canFallback = allowFallback !== false && !isFallback && !self.fallbackUsed && self.soundIntent !== 'off' &&
        startedAudible && !(global.document && global.document.hidden)
      if (isAutoplayDenied(error) && canFallback) {
        self.audibleAutoplayBlocked = true
        self.fallbackUsed = true
        // 这是策略性降级，不是用户主动静音，因此不写 soundIntent=off。
        self.setMuted(true)
        self.setState('trying-muted')
        return self.attempt(requestId, true, allowFallback)
      }
      return self.handleFailure(error, requestId, isFallback)
    }
    var result
    try {
      result = this.video.play()
    } catch (error) {
      return Promise.resolve(rejected(error))
    }
    // 旧 WebView 的 play() 可能不返回 Promise；以 play/playing 事件作为成功信号，不做高频轮询。
    if (!result || typeof result.then !== 'function') {
      this.setState('pending')
      return Promise.resolve({ status: 'pending' })
    }
    return result.then(function () {
      if (!self.isCurrent(requestId)) return { status: 'stale' }
      self.blocked = false
      self.setState(self.video.muted || Number(self.video.volume) === 0 ? 'playing-muted' : 'playing-audible')
      self.callbacks.onPlaybackStart(self.snapshot())
      return { status: 'playing', muted: Boolean(self.video.muted) }
    }, rejected)
  }

  MediaPolicy.prototype.handleFailure = function (error, requestId, isFallback) {
    if (!this.isCurrent(requestId)) return { status: 'stale' }
    this.errorName = autoplayErrorName(error)
    if (isPlayInterrupted(error)) {
      this.setState('interrupted')
      return { status: 'aborted' }
    }
    if (isAutoplayDenied(error)) {
      this.blocked = true
      this.setState('blocked-needs-gesture')
      this.callbacks.onBlocked(this.snapshot())
      return { status: 'blocked', reason: this.errorName }
    }
    this.setState('play-error')
    this.callbacks.onPlayError(this.snapshot(), error)
    return { status: 'error', reason: this.errorName || 'unknown' }
  }

  MediaPolicy.prototype.handlePlayEvent = function () {
    if (this.destroyed || this.inFlight) return
    // 外部控件直接调用 play() 时也同步状态；策略器自己的请求仍等待 playing 或 Promise 成功。
    this.setState(this.video.muted || Number(this.video.volume) === 0 ? 'playing-muted' : 'playing-audible')
  }

  MediaPolicy.prototype.handlePlaybackStart = function () {
    if (this.destroyed) return
    var silent = Boolean(this.video.muted) || Number(this.video.volume) === 0
    this.blocked = false
    this.errorName = ''
    if (!silent) this.audibleAutoplayBlocked = false
    if (this.inFlight) this.inFlight = null
    this.setState(silent ? 'playing-muted' : 'playing-audible')
    this.callbacks.onPlaybackStart(this.snapshot())
    this.updateSoundHint()
  }

  MediaPolicy.prototype.handlePause = function () {
    if (this.destroyed || this.inFlight || this.blocked) return
    // play() 尚未落定或已确认需要手势时，pause 可能是拒绝的伴随事件，不能取消降级请求。
    if (/^(?:loading|trying|pending|blocked)/.test(this.state)) return
    this.requestSerial += 1
    this.setState('paused-by-user')
  }

  MediaPolicy.prototype.handleEnded = function () {
    if (this.inFlight || /^(?:loading|trying|pending)/.test(this.state)) return
    this.requestSerial += 1
    this.inFlight = null
    this.setState('ended')
  }

  MediaPolicy.prototype.handleVolumeChange = function (initial) {
    if (this.destroyed) return
    var muted = Boolean(this.video.muted)
    var volume = Number(this.video.volume)
    var muteChanged = muted !== this.lastMuted
    // 浏览器拒绝有声播放时也可能自动改 muted；播放尝试期间不把它误记为用户选择。
    var playInProgress = /^(?:trying|pending)/.test(this.state) || Boolean(this.inFlight)
    if (muteChanged) {
      var internalMute = this.expectedMute === muted
      if (!internalMute && !playInProgress) this.setIntent(muted ? 'off' : 'on')
      this.lastMuted = muted
    }
    this.expectedMute = null
    var volumeChanged = volume !== this.lastVolume
    if (volumeChanged) {
      var internalVolume = this.expectedVolume === volume
      if (!internalVolume && !playInProgress) {
        if (volume === 0 && this.lastVolume > 0) this.setIntent('off')
        else if (volume > 0 && this.lastVolume === 0) this.setIntent('on')
      }
      if (volume > 0) this.lastAudibleVolume = volume
      this.lastVolume = volume
    }
    this.expectedVolume = null
    if (initial && volume > 0) this.lastAudibleVolume = volume
    this.updateSoundHint()
  }

  MediaPolicy.prototype.enableSound = function (event) {
    if (event) {
      event.preventDefault()
      event.stopPropagation()
    }
    // 必须在用户手势调用栈内同步完成解除静音和 play()，不能先等待异步桥接或 Promise。
    this.setIntent('on')
    this.setMuted(false)
    this.restoreAudibleVolume()
    this.updateSoundHint()
    if (this.video.paused && !this.video.ended) {
      return this.play({ reason: 'sound-unlock', userGesture: true, force: true, preserveSound: true })
    }
    return Promise.resolve({ status: 'audible' })
  }

  MediaPolicy.prototype.hasSource = function () {
    var video = this.video
    return Boolean(video.currentSrc || video.getAttribute('src') || (video.querySelector && video.querySelector('source[src]')))
  }

  MediaPolicy.prototype.updateSoundHint = function () {
    if (this.soundHint) this.soundHint.update()
  }

  MediaPolicy.prototype.destroy = function () {
    if (this.destroyed) return
    this.destroyed = true
    this.requestSerial += 1
    this.inFlight = null
    this.video.removeEventListener('volumechange', this.onVolumeChange)
    this.video.removeEventListener('play', this.onPlayEvent)
    this.video.removeEventListener('playing', this.onPlaybackStartEvent)
    this.video.removeEventListener('pause', this.onPause)
    this.video.removeEventListener('ended', this.onEnded)
    this.video.removeEventListener('emptied', this.onSourceChanged)
    this.video.removeEventListener('loadedmetadata', this.onSourceChanged)
    if (this.soundHint) this.soundHint.destroy()
    var container = this.options.container
    if (container && container.classList) container.classList.remove('sea-media-blocked', 'sea-media-playing')
    try { delete this.art.__seaMediaPolicy } catch (e) { this.art.__seaMediaPolicy = null }
  }

  // 只检测播放器自身的 muted/volume，不读取也无法读取手机硬件静音开关。
  function createSoundHint(art, policy) {
    var video = policy.video
    var container = policy.options.container
    if (!container) container = art.template && art.template.$player && art.template.$player.parentNode
    if (!container) return null
    var button = document.createElement('button')
    button.type = 'button'
    button.className = 'sea-sound-hint'
    button.setAttribute('aria-label', '开启声音')
    button.setAttribute('aria-hidden', 'true')
    button.tabIndex = -1
    button.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 5 6.5 9H3v6h3.5L11 19V5z"/><path d="m16 9 5 6M21 9l-5 6"/></svg><span>开启声音</span>'
    container.appendChild(button)
    var destroyed = false

    function update() {
      if (destroyed) return
      var silent = Boolean(video.muted) || Number(video.volume) === 0
      var visible = policy.hasSource() && silent
      button.classList.toggle('is-visible', visible)
      button.setAttribute('aria-hidden', visible ? 'false' : 'true')
      button.tabIndex = visible ? 0 : -1
    }

    function unlock(event) { policy.enableSound(event) }
    function cleanup() {
      if (destroyed) return
      destroyed = true
      button.removeEventListener('click', unlock)
      if (button.parentNode) button.parentNode.removeChild(button)
      try { delete art.__seaSoundHint } catch (e) { art.__seaSoundHint = null }
    }
    button.addEventListener('click', unlock)
    art.on('video:ready', update)
    art.on('video:play', update)
    art.on('video:playing', update)
    art.__seaSoundHint = { update: update, unlock: unlock, destroy: cleanup, button: button }
    update()
    return { update: update, destroy: cleanup, button: button }
  }

  function mountMediaPolicy(art, options) {
    if (!art || !art.video) return null
    if (art.__seaMediaPolicy) {
      art.__seaMediaPolicy.setCallbacks(options)
      return art.__seaMediaPolicy
    }
    art.__seaMediaPolicy = new MediaPolicy(art, options)
    return art.__seaMediaPolicy
  }

  function getMediaPolicy(art) {
    return art && art.__seaMediaPolicy || null
  }

  // 兼容旧调用名；现在返回策略实例，声音按钮仍可通过 policy.soundHint 或 art.__seaSoundHint 访问。
  function mountSoundHint(art, options) {
    return mountMediaPolicy(art, options)
  }

  global.SeaPlayback = {
    isDirectMedia: isDirectMedia,
    mediaKind: mediaKind,
    prefersNativeHls: prefersNativeHls,
    normalizeData: normalizeData,
    Manager: PlaybackManager,
    mountQualityControl: mountQualityControl,
    mountRotateControl: mountRotateControl,
    mountRotatedDanmakuSliders: mountRotatedDanmakuSliders,
    mountResponsiveControls: mountResponsiveControls,
    mountMediaPolicy: mountMediaPolicy,
    getMediaPolicy: getMediaPolicy,
    mountSoundHint: mountSoundHint,
    addDanmakuSetting: addDanmakuSetting
  }
})(typeof window !== 'undefined' ? window : globalThis)

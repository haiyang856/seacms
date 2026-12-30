import Artplayer from 'artplayer'
import artplayerPluginDanmuku from 'artplayer-plugin-danmuku'
import { apiGet, apiPost } from '../api/client'
import '../../../../../js/artplayer/sea-playback.js'

// 手机端拒绝系统播放器接管：全屏改为扩展播放页容器，保留弹幕、试看与购买等 DOM 覆盖层。
Artplayer.FULLSCREEN_WEB_IN_BODY = false

const engineUrl = '/js/artplayer/sea-danmaku.js?v=20261217fastinput1'
const adsUrl = '/js/artplayer/sea-ads.js?v=20261217media1'
const engineVersion = '20261217media1'
let engineLoading = null

function configureAspectRatioSetting(art) {
  const setting = art.setting
  const ratio = setting?.find?.('aspect-ratio')
  const speed = setting?.find?.('playback-rate')
  if (!ratio || !speed) return
  // 仅保留设置按钮内的入口，不额外增加桌面右键菜单中的比例项。
  if (art.contextmenu?.cache?.has?.('aspectRatio')) art.contextmenu.remove('aspectRatio')
  ratio.html = '视频比例'
  const player = art.template?.$player
  if (!ratio.selector.some((item) => item.value === 'cover')) {
    ratio.selector.push({ value: 'cover', name: 'aspect-ratio-cover', html: '铺满全屏' })
    setting.format()
  }
  const coverItem = setting.find('aspect-ratio-cover')
  const syncCoverUI = () => {
    if (player?.dataset.seaFit !== 'cover' || !coverItem) return
    ratio.tooltip = '铺满全屏'
    ratio.selector.forEach((item) => {
      item.default = item === coverItem
      item.$item?.classList.toggle('art-current', item === coverItem)
    })
  }
  const originalMounted = ratio.mounted
  ratio.mounted = function (...args) {
    const result = originalMounted?.apply(this, args)
    art.on('aspectRatio', syncCoverUI)
    return result
  }
  const originalSelect = ratio.onSelect
  ratio.onSelect = function (item, element, event) {
    if (player) {
      if (item.value === 'cover') player.dataset.seaFit = 'cover'
      else delete player.dataset.seaFit
    }
    if (item.value === 'cover') {
      syncCoverUI()
      return item.html
    }
    return originalSelect.call(this, item, element, event)
  }
  // ArtPlayer 默认先渲染播放速度；将视频比例移动到它上方（包含菜单数据与 DOM 顺序）。
  const root = setting.option
  const oldIndex = root.indexOf(ratio)
  if (oldIndex >= 0) root.splice(oldIndex, 1)
  const speedIndex = root.indexOf(speed)
  root.splice(speedIndex >= 0 ? speedIndex : 0, 0, ratio)
  if (ratio.$item && speed.$item?.parentElement === ratio.$item.parentElement) {
    speed.$item.parentElement.insertBefore(ratio.$item, speed.$item)
  }
}

function loadScript(src) {
  return new Promise((resolve, reject) => {
    const existing = document.querySelector(`script[src="${src}"]`)
    if (existing) {
      if (existing.dataset.loaded === '1') resolve()
      else {
        existing.addEventListener('load', resolve, { once: true })
        existing.addEventListener('error', reject, { once: true })
      }
      return
    }
    const script = document.createElement('script')
    script.src = src.includes('?') ? src : `${src}?v=${engineVersion}`
    script.async = true
    script.onload = () => { script.dataset.loaded = '1'; resolve() }
    script.onerror = reject
    document.body.appendChild(script)
  })
}

export function loadPlayerEngines() {
  if (window.SeaDanmakuEngine && window.SeaAdScheduler) return Promise.resolve()
  if (!engineLoading) engineLoading = Promise.all([loadScript(engineUrl), loadScript(adsUrl)])
  return engineLoading
}

// 与 Web 一致：播放器创建时就恢复本地弹幕设置，避免原生滑块先显示默认值。
function readInitialDanmakuOptions(isTv) {
  let saved = {}
  try {
    const prefs = JSON.parse(localStorage.getItem('sea_danmaku_prefs') || 'null')
    if (prefs && prefs.settings) saved = prefs.settings
  } catch (e) { /* 隐私模式下使用默认值 */ }
  const area = Math.max(0.25, Math.min(1, Number(saved.area) || 0.75))
  const baseSize = isTv ? 30 : 18
  const speed = Math.max(1, Math.min(10, 5 / (Number(saved.speed) || 1)))
  return {
    visible: saved.show == null ? true : Boolean(Number(saved.show)),
    opacity: Math.max(0.25, Math.min(1, Number(saved.opacity) || 0.9)),
    speed: Number(speed.toFixed(2)),
    margin: [10, area >= 0.95 ? 10 : `${Math.round((1 - area) * 100)}%`],
    fontSize: Math.round(baseSize * (Number(saved.font_scale) || 1)),
    modes: Array.isArray(saved.modes) && saved.modes.length ? saved.modes.map(Number) : [0, 1, 2],
    color: saved.color || '#FFFFFF',
    mode: Math.max(0, Math.min(2, Number(saved.mode) || 0)),
    antiOverlap: saved.anti_overlap == null ? true : Boolean(Number(saved.anti_overlap)),
    synchronousPlayback: Boolean(Number(saved.sync_video))
  }
}

function directMediaPlayer(video, url) {
  if (/\.m3u8(\?|$)/i.test(url) && video.canPlayType('application/vnd.apple.mpegurl')) {
    video.src = url
    return Promise.resolve({})
  }
  video.src = url
  return Promise.resolve({})
}

// 双击只保留播放/暂停；系统全屏统一由自定义按钮切换为应用内全屏。
Artplayer.DBCLICK_FULLSCREEN = false

export function createVideoPlayer(hostEl, options = {}) {
  const mount = document.createElement('div')
  mount.className = 'sea-art-mount'
  hostEl.appendChild(mount)
  const artNative = options.artNative === true
  const isTv = options.controls === false && !artNative
  const fullscreenRoot = hostEl.closest?.('.player') || hostEl
  const art = new Artplayer({
    container: mount,
    url: options.url || '',
    type: options.type || '',
    autoplay: false,
    preload: 'auto',
    volume: 1,
    muted: false,
    playsInline: true,
    isLive: false,
    live: false,
    setting: !isTv,
    playbackRate: !isTv,
    aspectRatio: !isTv,
    screenshot: false,
    flip: false,
    fullscreen: artNative,
    fullscreenWeb: artNative,
    pip: false,
    airplay: false,
    subtitleOffset: false,
    miniProgressBar: !isTv,
    mutex: true,
    hotkey: !isTv,
    lock: !isTv,
    gesture: !isTv,
    fastForward: false,
    autoPlayback: false,
    autoOrientation: false,
    theme: '#ff8a00',
    lang: 'zh-cn',
    moreVideoAttr: {
      controls: false,
      preload: 'auto',
      playsinline: true,
      'webkit-playsinline': 'true',
      'x5-playsinline': 'true',
      'x5-video-player-type': 'h5-page'
    },
    ...(artNative ? {} : { controls: [] }),
    plugins: artNative ? [] : [artplayerPluginDanmuku({
      danmuku: [],
      emitter: true,
      visible: true,
      maxLength: 120,
      lockTime: 1,
      antiOverlap: true,
      synchronousPlayback: false,
      heatmap: false,
      theme: 'dark',
      // 始终挂载到控制栏中央，窄屏通过收缩输入框适配。
      width: 0,
      FONT_SIZE: { min: 12, max: 72 },
      ...readInitialDanmakuOptions(isTv)
    })]
  })
  const video = art.video
  // ArtPlayer 的 moreVideoAttr 使用属性赋值，带连字符的 X5/旧 iOS 属性不会落到标签上；
  // 显式 setAttribute 才能启用内联/同层播放，减少浏览器强制系统全屏接管。
  video.setAttribute('playsinline', 'true')
  video.setAttribute('webkit-playsinline', 'true')
  video.setAttribute('x5-playsinline', 'true')
  video.setAttribute('x5-video-player-type', 'h5-page')
  video.className = `${video.className || ''} player__video`.trim()
  video._seaArt = art
  if (!isTv && !artNative) configureAspectRatioSetting(art)
  const isMobileDevice = /Android|iPhone|iPad|iPod|HarmonyOS|Mobile/i.test(navigator.userAgent)
    || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)
  if (!isTv && !artNative) {
    try {
      window.SeaPlayback?.mountRotateControl?.(art, {
        target: fullscreenRoot,
        mobile: isMobileDevice,
        onManualChange: (orientation) => handleManualOrientation(orientation)
      })
    } catch (e) { /* 旋转控件不影响播放 */ }
  }
  try {
    if (art.controls?.subtitle) art.controls.remove('subtitle')
    if (art.controls?.['subtitle-offset']) art.controls.remove('subtitle-offset')
  } catch (e) { /* 未注册的控件无需清理 */ }
  // 优先对整个播放容器使用系统 Fullscreen API；不调用 video.webkitEnterFullscreen，
  // 避免部分 WebView 用原生播放器接管后丢失弹幕、购买层和自定义控制栏。
  const fullscreenDocument = fullscreenRoot.ownerDocument || document
  let fullscreenMode = null // web | native
  let systemFullscreen = false
  let orientationLocked = false
  let fullscreenDestroyed = false
  let fullscreenRequestId = 0

  const nativeFullscreenElement = () => fullscreenDocument.fullscreenElement || fullscreenDocument.webkitFullscreenElement || null

  const releaseOrientationLock = () => {
    if (!orientationLocked) return
    orientationLocked = false
    try { screen.orientation?.unlock?.() } catch (e) { /* 不支持或已释放 */ }
  }

  const lockLandscape = () => {
    if (orientationLocked || art.seaRotate?.isManual?.()) return
    try {
      const request = screen.orientation?.lock?.('landscape')
      orientationLocked = true
      if (request && typeof request.catch === 'function') request.catch(() => { orientationLocked = false })
    } catch (e) { orientationLocked = false /* iOS / 部分 WebView 不支持方向锁定 */ }
  }

  const renderFullscreenIcon = () => {
    const control = art.controls?.seaFullscreen
    if (!control) return
    const enter = control.querySelector('.sea-fs-enter')
    const exit = control.querySelector('.sea-fs-exit')
    if (enter) enter.style.display = fullscreenMode ? 'none' : 'inline-flex'
    if (exit) exit.style.display = fullscreenMode ? 'inline-flex' : 'none'
    control.setAttribute('aria-label', fullscreenMode ? '退出全屏' : '全屏')
  }
  const refreshFullscreenLayout = () => {
    if (!fullscreenMode) return
    // iOS 旋转后的 innerHeight / visualViewport 可能分多次更新，延迟补算避免停留在旧尺寸。
    ;[0, 80, 240, 520].forEach((delay) => {
      window.setTimeout(() => {
        if (!fullscreenMode) return
        try { art.emit('resize') } catch (e) { /* 播放器销毁后无需刷新 */ }
      }, delay)
    })
  }
  const updateFullscreenState = (mode, notify = true) => {
    const nextMode = mode || null
    if (!nextMode) releaseOrientationLock()
    fullscreenMode = nextMode
    // className 由 React 参与维护，使用 data 属性避免全屏重渲染覆盖标记。
    if (fullscreenMode) fullscreenRoot.setAttribute('data-sea-fullscreen-mode', fullscreenMode)
    else fullscreenRoot.removeAttribute('data-sea-fullscreen-mode')
    renderFullscreenIcon()
    art.seaRotate?.syncFullscreen?.(Boolean(fullscreenMode))
    if (notify) options.onFullscreenChange?.(Boolean(fullscreenMode))
    art.seaRefreshResponsiveControls?.()
    refreshFullscreenLayout()
  }
  const onViewportChange = () => refreshFullscreenLayout()
  const onSystemFullscreenChange = () => {
    if (fullscreenDestroyed) return
    const element = nativeFullscreenElement()
    const active = element === fullscreenRoot || element === mount || element === art.template?.$player
    if (active) {
      if (!fullscreenMode) {
        exitSystemFullscreen()
        return
      }
      systemFullscreen = true
      updateFullscreenState('native')
      lockLandscape()
    } else if (systemFullscreen) {
      systemFullscreen = false
      updateFullscreenState(null)
    }
  }
  const onNativeArtFullscreen = () => {
    if (fullscreenDestroyed) return
    try { art.emit('resize') } catch (e) { /* 忽略窗口尺寸刷新失败 */ }
  }
  if (artNative) {
    fullscreenDocument.addEventListener('fullscreenchange', onNativeArtFullscreen)
    fullscreenDocument.addEventListener('webkitfullscreenchange', onNativeArtFullscreen)
  } else {
    fullscreenDocument.addEventListener('fullscreenchange', onSystemFullscreenChange)
    fullscreenDocument.addEventListener('webkitfullscreenchange', onSystemFullscreenChange)
  }
  window.addEventListener('resize', onViewportChange)
  window.addEventListener('orientationchange', onViewportChange)
  window.screen?.orientation?.addEventListener?.('change', onViewportChange)
  window.visualViewport?.addEventListener?.('resize', onViewportChange)

  const handleManualOrientation = (orientation) => {
    // 只解除系统方向锁，不退出 Fullscreen API；否则状态栏会随系统全屏退出而重新出现。
    releaseOrientationLock()
    if (!systemFullscreen && !nativeFullscreenElement()) return
    // 支持时申请目标方向；不支持或被拒绝时，seaRotate 的 CSS 旋转仍在系统全屏内部生效。
    try {
      const request = screen.orientation?.lock?.(orientation)
      orientationLocked = true
      if (request && typeof request.catch === 'function') request.catch(() => { orientationLocked = false })
    } catch (e) {
      orientationLocked = false
    }
  }

  const exitSystemFullscreen = () => {
    if (!nativeFullscreenElement()) return Promise.resolve()
    try {
      const result = fullscreenDocument.exitFullscreen
        ? fullscreenDocument.exitFullscreen()
        : fullscreenDocument.webkitExitFullscreen?.()
      return result && typeof result.catch === 'function' ? result.catch(() => {}) : Promise.resolve()
    } catch (e) { return Promise.resolve() }
  }

  const enterSystemFullscreen = async (requestId) => {
    const request = fullscreenRoot.requestFullscreen || fullscreenRoot.webkitRequestFullscreen
    if (typeof request !== 'function') return false
    try {
      // 必须在点击手势内同步调用，不能先 await 其他原生桥或网络请求。
      const result = request.call(fullscreenRoot)
      if (result && typeof result.then === 'function') await result
      if (fullscreenDestroyed || !fullscreenMode) {
        exitSystemFullscreen()
        return false
      }
      if (requestId !== fullscreenRequestId) {
        if (!fullscreenMode) exitSystemFullscreen()
        return false
      }
      // 老式 webkit 接口可能无返回值；以 fullscreenElement 或随后的 change 事件为准。
      if (!nativeFullscreenElement()) return false
      systemFullscreen = true
      updateFullscreenState('native')
      lockLandscape()
      return true
    } catch (e) {
      // WebView 未实现、权限策略拒绝或 iOS 不支持：保留应用内全屏。
      return false
    }
  }

  art.on('destroy', () => {
    fullscreenDestroyed = true
    fullscreenRequestId += 1
    if (artNative) {
      fullscreenDocument.removeEventListener('fullscreenchange', onNativeArtFullscreen)
      fullscreenDocument.removeEventListener('webkitfullscreenchange', onNativeArtFullscreen)
    } else {
      releaseOrientationLock()
      exitSystemFullscreen()
      fullscreenDocument.removeEventListener('fullscreenchange', onSystemFullscreenChange)
      fullscreenDocument.removeEventListener('webkitfullscreenchange', onSystemFullscreenChange)
    }
    window.removeEventListener('resize', onViewportChange)
    window.removeEventListener('orientationchange', onViewportChange)
    window.screen?.orientation?.removeEventListener?.('change', onViewportChange)
    window.visualViewport?.removeEventListener?.('resize', onViewportChange)
    fullscreenRoot.removeAttribute('data-sea-fullscreen-mode')
  })
  art.seaFullscreen = {
    set: (open, notify = true) => {
      const requestId = ++fullscreenRequestId
      if (open) {
        const nativeElement = nativeFullscreenElement()
        if (nativeElement === fullscreenRoot || nativeElement === mount) {
          systemFullscreen = true
          updateFullscreenState('native', notify)
          lockLandscape()
          return
        }
        // 先立即显示应用内全屏，再争取系统沉浸式；失败时用户看不到回退过程。
        updateFullscreenState('web', notify)
        enterSystemFullscreen(requestId)
      } else {
        systemFullscreen = false
        releaseOrientationLock()
        updateFullscreenState(null, notify)
        exitSystemFullscreen()
      }
    },
    get: () => Boolean(fullscreenMode),
    isSystem: () => systemFullscreen,
    refresh: refreshFullscreenLayout
  }
  if (artNative) {
    art.seaFullscreen = {
      set: (open, notify = true) => {
        try { art.fullscreen = Boolean(open) } catch (e) { /* 原生全屏由 Artplayer 处理 */ }
        if (notify) options.onFullscreenChange?.(Boolean(open))
      },
      get: () => Boolean(art.fullscreen),
      isSystem: () => Boolean(art.fullscreen),
      refresh: () => { try { art.emit('resize') } catch (e) { /* 忽略刷新异常 */ } }
    }
  }
  art.on('control', (visible) => {
    const shown = typeof art.controls?.show === 'boolean' ? art.controls.show : Boolean(visible)
    options.onControlsVisibilityChange?.(shown)
  })
  art.on('ready', () => options.onControlsVisibilityChange?.(true))
  if (!isTv && !artNative) {
    const responsiveControls = window.SeaPlayback.mountResponsiveControls(art, {
      target: fullscreenRoot,
      isFullscreen: () => Boolean(fullscreenMode)
    })
    const scheduleResponsiveControls = () => responsiveControls?.schedule()
    const updateEpisodeNav = () => {
      const control = art.controls?.seaEpisodeNext
      if (!control) return
      const disabled = !options.getEpisodeNavState?.()?.next
      control.classList.toggle('is-disabled', disabled)
      control.setAttribute('aria-disabled', disabled ? 'true' : 'false')
      control.tabIndex = disabled ? -1 : 0
      responsiveControls?.update()
    }
    art.seaUpdateEpisodeNav = updateEpisodeNav
    try {
      art.controls.add({
        name: 'seaEpisodeNext',
        position: 'left',
        index: 25,
        tooltip: '下一集',
        html: '<i class="art-icon art-icon-sea-episode"><svg width="21" height="21" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M15 5h2v14h-2V5zM5 5l10 7-10 7V5z"/></svg></i>',
        click: () => options.onNavigateEpisode?.()
      })
    } catch (e) { /* 控件注册失败不影响播放 */ }
    updateEpisodeNav()
  }
  if (!isTv && !artNative) {
    try {
      art.controls.add({
        name: 'seaFullscreen',
        position: 'right',
        index: 70,
        tooltip: '全屏',
        html: '<i class="art-icon art-icon-sea-fullscreen"><svg class="sea-fs-enter" width="22" height="22" viewBox="0 0 24 24" fill="currentColor"><path d="M4 4h6v2H6v4H4V4zm10 0h6v6h-2V6h-4V4zM4 14h2v4h4v2H4v-6zm14 0h2v6h-6v-2h4v-4z"/></svg><svg class="sea-fs-exit" style="display:none" width="22" height="22" viewBox="0 0 24 24" fill="currentColor"><path d="M9 4h2v5H6V7h3V4zm4 0h2v3h3v2h-5V4zM6 15h5v5H9v-3H6v-2zm7 0h5v2h-3v3h-2v-5z"/></svg></i>',
        click: () => art.seaFullscreen.set(!art.seaFullscreen.get())
      })
    } catch (e) { /* 控件注册失败时不影响播放 */ }
  }
  if (!isTv) {
    if (!artNative) {
      const center = document.createElement('button')
      center.type = 'button'
      center.className = 'sea-center-play'
      center.setAttribute('aria-label', '开始播放')
      center.innerHTML = '<span class="sea-center-play__icon" aria-hidden="true"></span>'
      const showCenter = () => { center.classList.add('is-visible') }
      const hideCenter = () => { center.classList.remove('is-visible') }
      center.addEventListener('click', (event) => {
        event.preventDefault()
        event.stopPropagation()
        art.__seaMediaPolicy?.play({ reason: 'center-play', userGesture: true, force: true }).catch(() => {})
      })
      mount.appendChild(center)
      art.on('video:play', hideCenter)
      art.on('video:playing', hideCenter)
      art.on('video:pause', showCenter)
      art.on('video:ended', showCenter)
      art.on('ready', showCenter)
    }
    window.SeaPlayback?.mountMediaPolicy?.(art, { scope: 'mobile', container: mount })
  }
  art.on('destroy', () => { try { delete video._seaArt } catch (e) { video._seaArt = null } })
  if (options.onMediaElement) options.onMediaElement(video)
  return art
}

function mediaElement(player) {
  return player && player.video ? player.video : null
}

function notifyMediaFailure(player, attemptId) {
  const manager = player?.__seaPlaybackManager
  if (manager?.current && !manager._seaIgnoreErrors) manager.failCurrent(attemptId ?? manager.currentAttemptId(), 'engine')
}

export async function setMediaSource(player, url, type = '', attemptId = 0) {
  const video = mediaElement(player)
  if (!video) throw new Error('播放器尚未就绪')
  const kind = type || window.SeaPlayback.mediaKind(url)
  if (kind === 'flv' || /\.flv(\?|$)/i.test(url)) {
    const { default: flvjs } = await import('flv.js')
    if (!flvjs.isSupported()) throw new Error('当前浏览器不支持 FLV')
    const flv = flvjs.createPlayer({ type: 'flv', url, isLive: false })
    flv.on(flvjs.Events.ERROR, () => notifyMediaFailure(player, attemptId))
    flv.attachMediaElement(video)
    flv.load()
    return { flv }
  }
  if (kind === 'dash' || /\.mpd(\?|$)/i.test(url)) {
    const dash = await import('dashjs')
    const instance = dash.MediaPlayer().create()
    instance.on(dash.MediaPlayer.events.ERROR, () => notifyMediaFailure(player, attemptId))
    instance.initialize(video, url, false)
    return { dash: instance }
  }
  if ((kind === 'hls' || /\.m3u8(\?|$)/i.test(url)) && !video.canPlayType('application/vnd.apple.mpegurl')) {
    const { default: Hls } = await import('hls.js')
    if (Hls.isSupported()) {
      const hls = new Hls({ maxBufferLength: 30, enableWorker: true })
      hls.on(Hls.Events.ERROR, (_event, data) => { if (data?.fatal) notifyMediaFailure(player, attemptId) })
      hls.loadSource(url)
      hls.attachMedia(video)
      return { hls }
    }
  }
  await directMediaPlayer(video, url)
  return {}
}

export function mountQualityControl(player, manager) {
  return window.SeaPlayback.mountQualityControl(player, manager)
}

function apiAdapter(request) {
  request.request = function (ac, params, method) {
    const actionMap = {
      config: 'danmakuconfig', list: 'danmakulist', sync: 'danmakusync', send: 'danmakusend',
      report: 'danmakureport', prefs: 'danmakeprefs', ads: 'playerads', adevent: 'playeradevent'
    }
    const action = actionMap[ac] || ac
    const payload = { ...(params || {}) }
    delete payload.ac
    const promise = method === 'POST' ? apiPost(action, payload) : apiGet(action, payload, { cache: 0 })
    return promise.then((data) => {
      if (ac === 'config' || ac === 'prefs') return { ...data, csrf_token: '' }
      return data
    })
  }
  return request
}

export async function createDanmaku(options) {
  await loadPlayerEngines()
  const player = options.player || options.video?._seaArt || null
  // 手机端与 Web 一致使用 ArtPlayer 弹幕插件自带的渲染层，不再启用内置渲染器。
  const engine = new window.SeaDanmakuEngine({ ...options, player, pluginRender: true })
  if (player) player.__seaDanmakuEngine = engine
  apiAdapter(engine)
  const root = options.container && options.container.closest ? options.container.closest('.player') : null
  // 先用本地偏好显示输入条，避免等待弹幕配置接口期间整条控制栏空缺；
  // 配置确认全站关闭后，applyPrefs 会立即补上 sea-dm-disabled。
  const plugin = player?.plugins?.artplayerPluginDanmuku
  window.SeaPlayback.mountRotatedDanmakuSliders(player)
  if (plugin && options.nativeEmitter) {
    // 直接写入，避免插件 config() 的 JSON 比较丢弃函数型配置。
    try { plugin.option.beforeEmit = (danmu) => engine.beforeNativeEmit(danmu) } catch (e) { /* ignore */ }
  }
  await engine.init()
  engine.applyPrefs()
  // 触屏没有 hover：点击“弹幕设置/弹幕样式”图标展开原生面板，再次点击或点外部关闭。
  const bar = root?.querySelector('.artplayer-plugin-danmuku')
  // 弹幕条始终位于控制栏中部；≥512px 时使用宽屏字号与浮层布局。
  const dockBar = () => {
    if (!bar || !player?.template?.$controlsCenter || !player?.template?.$player) return
    const wide = player.template.$player.clientWidth >= 512
    // wide 仅用于设置浮层与字号；弹幕条在所有宽度下都固定于控制栏中央。
    root?.classList.toggle('dm-wide-controls', wide)
    const target = player.template.$controlsCenter
    if (bar.parentElement !== target) target.appendChild(bar)
    if (player.controls) {
      player.controls.show = true
      player.controls.timer = Date.now()
    }
  }
  dockBar()
  player?.seaRefreshResponsiveControls?.()
  player?.on?.('resize', dockBar)
  if (typeof ResizeObserver === 'function' && player?.template?.$player) {
    const observer = new ResizeObserver(dockBar)
    observer.observe(player.template.$player)
    player?.on?.('destroy', () => observer.disconnect())
  }
  let nativePopupOpen = () => false
  if (bar) {
    const configWrap = bar.querySelector('.apd-config')
    const styleWrap = bar.querySelector('.apd-style')
    const popups = []
    // 原生面板默认相对图标向上弹出，窄屏播放器高度不足会超出画面。
    // 移到播放器根节点内，但保留插件的 .artplayer-plugin-danmuku 作用域 class，
    // 这样滑块、颜色、模式仍使用 ArtPlayer 自己的 DOM、CSS 与事件。
    if (player?.template?.$player) {
      ;[configWrap, styleWrap].forEach((wrap) => {
        const panel = wrap?.querySelector('.apd-config-panel,.apd-style-panel')
        if (!panel) return
        const shell = document.createElement('div')
        shell.className = 'artplayer-plugin-danmuku sea-dm-native-pop'
        shell.dataset.dmPopup = panel.classList.contains('apd-config-panel') ? 'config' : 'style'
        player.template.$player.appendChild(shell)
        shell.appendChild(panel)
        popups.push({ wrap, panel, shell })
      })
    }
    const closePanels = (except) => popups.forEach((item) => {
      if (item !== except) item.shell.classList.remove('is-open')
    })
    const configPopup = popups.find((item) => item.shell.dataset.dmPopup === 'config')
    if (configPopup) {
      root?.setAttribute('data-sea-dm-settings-in-menu', '1')
      player.template.$player.setAttribute('data-sea-dm-settings-in-menu', '1')
      configPopup.wrap.style.setProperty('display', 'none', 'important')
      configPopup.wrap.setAttribute('aria-hidden', 'true')
      window.SeaPlayback.addDanmakuSetting(player, {
        onClick: () => {
          closePanels(configPopup)
          configPopup.shell.classList.add('is-open')
          if (player?.controls) {
            player.controls.show = true
            player.controls.timer = Date.now()
          }
          root?.classList.remove('dm-bar-hidden')
        }
      })
    } else {
      root?.removeAttribute('data-sea-dm-settings-in-menu')
      player.template.$player.removeAttribute('data-sea-dm-settings-in-menu')
    }
    nativePopupOpen = () => popups.some((item) => item.shell.classList.contains('is-open'))
    player?.seaRefreshResponsiveControls?.()
    popups.forEach((item) => {
      const { wrap, panel, shell } = item
      if (!wrap || wrap.dataset.touchBound === '1') return
      wrap.dataset.touchBound = '1'
      const icon = wrap.querySelector('.apd-config-icon,.apd-style-icon')
      icon?.addEventListener('click', (event) => {
        event.preventDefault()
        event.stopPropagation()
        const open = shell.classList.contains('is-open')
        closePanels(item)
        shell.classList.toggle('is-open', !open)
        if (player?.controls) player.controls.show = true
        root?.classList.remove('dm-bar-hidden')
      })
      // 拖动滑块、选择模式/颜色时保持面板和控制条展开。
      const holdControls = () => {
        if (player?.controls) {
          player.controls.show = true
          player.controls.timer = Date.now()
        }
        root?.classList.remove('dm-bar-hidden')
      }
      panel.addEventListener('pointerdown', holdControls)
      panel.addEventListener('pointermove', holdControls)
      panel.addEventListener('click', holdControls)
    })
    const onDocPointer = (event) => {
      if (!event.target.closest?.('.apd-config,.apd-style,.sea-dm-native-pop,.art-setting-item[data-name="danmakuSettings"]')) closePanels(null)
    }
    document.addEventListener('pointerdown', onDocPointer, true)
    player?.on?.('destroy', () => document.removeEventListener('pointerdown', onDocPointer, true))
    // 移动端 ArtPlayer 会把点击空白解释为切换控制栏；点弹幕条时不收起控制栏。
    const keepBar = (event) => {
      if (event.target.closest?.('.artplayer-plugin-danmuku,.sea-dm-native-pop')) {
        event.stopPropagation()
        if (player?.controls) {
          player.controls.show = true
          player.controls.timer = Date.now()
        }
        root?.classList.remove('dm-bar-hidden')
      }
    }
    root?.addEventListener('click', keepBar, false)
    root?.addEventListener('touchstart', keepBar, { passive: true })
    player?.on?.('destroy', () => {
      root?.removeEventListener('click', keepBar, false)
      root?.removeEventListener('touchstart', keepBar)
    })
  }
  // 弹幕工具与输入条跟随播放器控制栏显隐（输入框聚焦时 Artplayer 自身会保持控制栏显示）。
  if (root && player && typeof player.on === 'function') {
    const applyBar = (visible) => {
      const locked = !visible && nativePopupOpen()
      root.classList.toggle('dm-bar-hidden', locked ? false : !visible)
    }
    player.on('control', applyBar)
    applyBar(player.controls ? Boolean(player.controls.show) : true)
  }
  return engine
}

export async function createAdScheduler(options) {
  await loadPlayerEngines()
  const scheduler = new window.SeaAdScheduler(options)
  apiAdapter(scheduler)
  return scheduler
}

export function destroyPlayer(player, extras) {
  if (extras?.flv) { try { extras.flv.destroy() } catch (e) {} }
  if (extras?.dash) { try { extras.dash.reset() } catch (e) {} }
  if (extras?.hls) { try { extras.hls.destroy() } catch (e) {} }
  if (player?.__seaPlaybackManager) { try { player.__seaPlaybackManager.destroy() } catch (e) {} }
  if (player && !player.isDestroy) player.destroy(true)
}

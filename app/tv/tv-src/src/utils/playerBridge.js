import Artplayer from 'artplayer'
import artplayerPluginDanmuku from 'artplayer-plugin-danmuku'
import { apiGet, apiPost } from '../api/client'
import '../../../../../js/artplayer/sea-playback.js'

const engineUrl = '/js/artplayer/sea-danmaku.js?v=20261216blocks'
const adsUrl = '/js/artplayer/sea-ads.js?v=20261213n'
const engineVersion = '20261213a'
let engineLoading = null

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

export function createVideoPlayer(hostEl, options = {}) {
  const mount = document.createElement('div')
  mount.className = 'sea-art-mount'
  hostEl.appendChild(mount)
  const artNative = options.artNative === true
  const isTv = options.controls === false && !artNative
  const art = new Artplayer({
    container: mount,
    url: options.url || '',
    autoplay: false,
    preload: 'auto',
    volume: 1,
    muted: false,
    playsInline: true,
    isLive: false,
    setting: !isTv,
    playbackRate: !isTv,
    aspectRatio: artNative,
    screenshot: false,
    flip: false,
    fullscreen: artNative ? true : !isTv,
    fullscreenWeb: artNative,
    pip: false,
    airplay: false,
    subtitleOffset: false,
    miniProgressBar: false,
    mutex: true,
    hotkey: !isTv,
    lock: false,
    gesture: !isTv,
    fastForward: false,
    autoPlayback: false,
    autoOrientation: false,
    theme: '#e8b66f',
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
      emitter: false,
      visible: true,
      maxLength: 120,
      lockTime: 1,
      antiOverlap: true,
      synchronousPlayback: false,
      heatmap: false,
      theme: 'dark',
      speed: 5,
      margin: [10, '25%'],
      opacity: 0.9,
      fontSize: 30
    })]
  })
  const video = art.video
  video.className = `${video.className || ''} player__video`.trim()
  video._seaArt = art
  art.on('destroy', () => { try { delete video._seaArt } catch (e) { video._seaArt = null } })
  if (options.onMediaElement) options.onMediaElement(video)
  return art
}

function notifyMediaFailure(player, attemptId) {
  const manager = player?.__seaPlaybackManager
  if (manager?.current && !manager._seaIgnoreErrors) manager.failCurrent(attemptId ?? manager.currentAttemptId(), 'engine')
}

export async function setMediaSource(player, url, type = '', attemptId = 0) {
  const video = player?.video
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
  if (kind === 'hls' && !window.SeaPlayback.prefersNativeHls(video)) {
    try {
      const { default: Hls } = await import('hls.js')
      if (Hls.isSupported()) {
        const hls = new Hls({ maxBufferLength: 30, enableWorker: true })
        hls.on(Hls.Events.ERROR, (_event, data) => { if (data?.fatal) notifyMediaFailure(player, attemptId) })
        hls.loadSource(url)
        hls.attachMedia(video)
        return { hls }
      }
    } catch (error) {
      // hls.js 加载失败或当前环境不支持 MSE 时，保留原生 HLS 回退。
    }
  }
  video.src = url
  return {}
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
  // TV 同样使用 artplayer-plugin-danmuku 的渲染、队列与显示配置；
  // SeaDanmakuEngine 只负责站点数据、审核、举报和偏好同步。
  const engine = new window.SeaDanmakuEngine({ ...options, player, pluginRender: true })
  apiAdapter(engine)
  const plugin = player?.plugins?.artplayerPluginDanmuku
  if (plugin) plugin.config({ emitter: false })
  await engine.init()
  engine.applyPrefs()
  return engine
}

export async function createAdScheduler(options) {
  await loadPlayerEngines()
  const scheduler = new window.SeaAdScheduler(options)
  apiAdapter(scheduler)
  return scheduler
}

export function destroyPlayer(player, extras) {
  if (player?.__seaPlaybackManager) { try { player.__seaPlaybackManager.destroy() } catch (e) {} }
  if (extras?.flv) { try { extras.flv.destroy() } catch (e) {} }
  if (extras?.dash) { try { extras.dash.reset() } catch (e) {} }
  if (extras?.hls) { try { extras.hls.destroy() } catch (e) {} }
  if (player && !player.isDestroy) player.destroy(true)
}

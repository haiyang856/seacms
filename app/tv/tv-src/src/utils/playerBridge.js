import videojs from 'video.js'
import 'video.js/dist/video-js.css'
import { apiGet, apiPost } from '../api/client'

const engineUrl = '/js/player/videojs/sea-danmaku.js'
const adsUrl = '/js/player/videojs/sea-ads.js'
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
    script.src = `${src}?v=20261212`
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
  const videoEl = document.createElement('video')
  videoEl.className = 'video-js'
  videoEl.setAttribute('playsinline', '')
  videoEl.setAttribute('webkit-playsinline', 'true')
  hostEl.appendChild(videoEl)
  const player = videojs(videoEl, {
    controls: options.controls !== false,
    autoplay: false,
    preload: 'auto',
    playsinline: true,
    fill: true,
    language: 'zh-CN',
    playbackRates: [0.5, 0.75, 1, 1.25, 1.5, 2],
    html5: { vhs: { maxBufferLength: 30 } },
    controlBar: options.controls === false ? false : undefined
  })
  const techEl = player.el().querySelector('video')
  if (techEl) {
    techEl.className = `${techEl.className || ''} player__video`.trim()
    if (options.onMediaElement) options.onMediaElement(techEl)
  }
  return player
}

export async function setMediaSource(player, url) {
  if (!/\.(m3u8|mp4|webm|ogg|mov|m4v|flv|mpd)(\?|$)/i.test(url)) {
    throw new Error('当前地址不是可直接播放的媒体文件，请切换线路或使用解析播放')
  }
  if (/\.flv(\?|$)/i.test(url)) {
    const { default: flvjs } = await import('flv.js')
    if (!flvjs.isSupported()) throw new Error('当前浏览器不支持 FLV')
    const flv = flvjs.createPlayer({ type: 'flv', url, isLive: false })
    flv.attachMediaElement(player.el().querySelector('video'))
    flv.load()
    return { flv }
  }
  if (/\.mpd(\?|$)/i.test(url)) {
    const dash = await import('dashjs')
    const instance = dash.MediaPlayer().create()
    instance.initialize(player.el().querySelector('video'), url, false)
    return { dash: instance }
  }
  player.src({
    src: url,
    type: /\.m3u8(\?|$)/i.test(url) ? 'application/x-mpegURL' : /\.webm(\?|$)/i.test(url) ? 'video/webm' : 'video/mp4'
  })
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
  const engine = new window.SeaDanmakuEngine(options)
  apiAdapter(engine)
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
  if (player && !player.isDisposed()) player.dispose()
}

// 腾讯 X5（TBS）内核桥接。
// TV 客户端原生壳注入 window.SeaTVKernel 后，Web 端通过以下协议控制内核：
//   getStatus(): JSON 字符串 { supported, active: 'x5'|'system', x5Installed, x5Version, downloading, progress, message }
//   installKernel(): 触发 TBS 内核下载与安装
//   setKernelMode(mode: 'system'|'x5'): 保存下次启动使用的内核
//   restartApp(): 重启客户端
// 原生侧通过 window.__seaTvKernelEvent(payload) 回传状态：
//   { type: 'progress', progress: 0-100, message } / { type: 'installed' } / { type: 'error', message } / { type: 'status', ... }
const MODE_KEY = 'mujing.tv.kernel.mode'
const PROMPT_KEY = 'mujing.tv.kernel.prompted'
const PREVIEW_KEY = 'sea_kernel_preview'
const POLL_INTERVAL = 2000
const POLL_TIMEOUT = 15 * 60 * 1000

const listeners = new Set()
let bridgeState = {}
let state = createState()
let pollTimer = 0
let pollDeadline = 0

function readStorage(key) {
  try { return localStorage.getItem(key) } catch (error) { return null }
}

function writeStorage(key, value) {
  try { localStorage.setItem(key, value) } catch (error) { /* 本地存储不可用时仅影响当前会话 */ }
}

function parseJSON(value) {
  if (!value) return {}
  if (typeof value === 'object') return value
  try { return JSON.parse(String(value)) || {} } catch (error) { return {} }
}

function isPreviewMode() {
  try {
    if (new URLSearchParams(window.location.search).get(PREVIEW_KEY) === '1') return true
    const hash = window.location.hash || ''
    const query = hash.indexOf('?')
    return query >= 0 && new URLSearchParams(hash.slice(query + 1)).get(PREVIEW_KEY) === '1'
  } catch (error) {
    return false
  }
}

export function getKernelBridge() {
  const direct = window.SeaTVKernel
  if (direct && (typeof direct.getStatus === 'function' || typeof direct.installKernel === 'function')) return direct
  const nested = window.SeaTV && window.SeaTV.kernel
  if (nested && (typeof nested.getStatus === 'function' || typeof nested.installKernel === 'function')) return nested
  return null
}

function getKernelMode() {
  return readStorage(MODE_KEY) === 'system' ? 'system' : 'x5'
}

function hasKernelPrompted() {
  return readStorage(PROMPT_KEY) === '1'
}

export function markKernelPrompted() {
  writeStorage(PROMPT_KEY, '1')
}

function clampProgress(value) {
  const number = Number(value)
  if (!Number.isFinite(number)) return 0
  return Math.max(0, Math.min(100, Math.round(number)))
}

function createState() {
  const ua = navigator.userAgent || ''
  const bridge = getKernelBridge()
  const raw = bridgeState || {}
  const uaX5 = /TBS\//i.test(ua) || /MQQBrowser\//i.test(ua)
  const versionMatch = ua.match(/TBS\/([\d.]+)/i) || ua.match(/TBS[ /]?([\d.]+)/i)
  const active = raw.active === 'x5' || raw.active === 'system' ? raw.active : (uaX5 ? 'x5' : 'system')
  const android = /Android/i.test(ua)
  return {
    bridge: !!bridge,
    android,
    embedded: /SeaApp/i.test(ua) || !!bridge,
    preview: isPreviewMode(),
    promptable: isPreviewMode() || (android && !!bridge),
    active,
    preference: getKernelMode(),
    x5Installed: typeof raw.x5Installed === 'boolean' ? raw.x5Installed : active === 'x5',
    x5Version: String(raw.x5Version || (versionMatch ? versionMatch[1] : '') || ''),
    supported: typeof raw.supported === 'boolean' ? raw.supported : !!bridge,
    downloading: !!raw.downloading,
    progress: clampProgress(raw.progress),
    message: String(raw.message || '')
  }
}

function publish(extra) {
  state = { ...createState(), ...(extra || {}) }
  listeners.forEach((listener) => {
    try { listener(state) } catch (error) { /* 单个订阅异常不影响其它页面 */ }
  })
  return state
}

export function getKernelState() {
  return state
}

export function refreshKernelState() {
  const bridge = getKernelBridge()
  if (bridge && typeof bridge.getStatus === 'function') {
    try {
      const data = parseJSON(bridge.getStatus())
      if (data && Object.keys(data).length) bridgeState = { ...bridgeState, ...data }
    } catch (error) { /* 内核服务不可用时保持当前状态 */ }
  }
  return publish()
}

export function subscribeKernel(listener) {
  listeners.add(listener)
  listener(state)
  return () => listeners.delete(listener)
}

function stopPolling() {
  if (pollTimer) {
    window.clearInterval(pollTimer)
    pollTimer = 0
  }
}

function startPolling() {
  stopPolling()
  pollDeadline = Date.now() + POLL_TIMEOUT
  pollTimer = window.setInterval(() => {
    const next = refreshKernelState()
    if (!next.downloading || next.x5Installed || Date.now() > pollDeadline) stopPolling()
  }, POLL_INTERVAL)
}

if (typeof window !== 'undefined') {
  window.__seaTvKernelEvent = (payload) => {
    const data = parseJSON(payload)
    if (!data?.type) return
    if (data.type === 'progress') {
      bridgeState = { ...bridgeState, downloading: true, progress: clampProgress(data.progress), message: String(data.message || bridgeState.message || '') }
    } else if (data.type === 'installed') {
      bridgeState = { ...bridgeState, downloading: false, progress: 100, x5Installed: true, message: String(data.message || 'X5 内核安装完成') }
      stopPolling()
      window.setTimeout(refreshKernelState, 600)
    } else if (data.type === 'error') {
      bridgeState = { ...bridgeState, downloading: false, message: String(data.message || 'X5 内核安装失败') }
      stopPolling()
    } else if (data.type === 'status') {
      const { type, ...rest } = data
      bridgeState = { ...bridgeState, ...rest }
      if (!rest.downloading) stopPolling()
    } else {
      return
    }
    publish()
  }
}

export function setKernelMode(mode) {
  const next = mode === 'system' ? 'system' : 'x5'
  writeStorage(MODE_KEY, next)
  const bridge = getKernelBridge()
  if (bridge) {
    const setter = bridge.setKernelMode || bridge.setMode
    if (typeof setter === 'function') {
      try { setter.call(bridge, next) } catch (error) { /* 由客户端在下次启动时读取本地偏好 */ }
    }
  }
  const updated = publish()
  return updated.active !== next
}

export function installKernel() {
  const bridge = getKernelBridge()
  if (!bridge) {
    const error = new Error('当前 TV 客户端不支持安装 X5 内核，请升级客户端后重试')
    error.code = 'no-bridge'
    throw error
  }
  if (!state.supported) {
    const error = new Error('当前设备暂不支持 X5 内核')
    error.code = 'unsupported'
    throw error
  }
  const installer = bridge.installKernel || bridge.downloadKernel || bridge.installX5
  if (typeof installer !== 'function') {
    const error = new Error('当前 TV 客户端未提供内核下载能力')
    error.code = 'no-bridge'
    throw error
  }
  bridgeState = { ...bridgeState, downloading: true, progress: 0, message: '正在准备下载…' }
  publish()
  try {
    installer.call(bridge)
  } catch (error) {
    bridgeState = { ...bridgeState, downloading: false, message: '内核下载启动失败，请稍后重试' }
    publish()
    throw new Error('内核下载启动失败，请稍后重试')
  }
  startPolling()
  return true
}

export function restartKernelApp() {
  const bridge = getKernelBridge()
  if (!bridge) return false
  const restart = bridge.restartApp || bridge.restart
  if (typeof restart !== 'function') return false
  try {
    restart.call(bridge)
    return true
  } catch (error) {
    return false
  }
}

export function shouldPromptKernelInstall() {
  if (hasKernelPrompted()) return false
  const current = refreshKernelState()
  if (!current.promptable) return false
  if (current.preference === 'system') return false
  if (current.active === 'x5' || current.x5Installed) return false
  return true
}

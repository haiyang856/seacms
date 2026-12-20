// 仅在视频实际播放时保持屏幕常亮；暂停、结束、切集和离开播放页必须释放。
let wantsAwake = false
let wakeLock = null
let requestId = 0
let acquiring = false
let visibilityBound = false

function safeCall(result) {
  if (result && typeof result.catch === 'function') result.catch(() => {})
}

function postNative(action, enabled) {
  const message = { source: 'SeaApp', action, enabled }
  try {
    window.dispatchEvent(new CustomEvent('sea:wakelockchange', { detail: message }))
  } catch (err) {
    /* 旧 WebView 不支持 CustomEvent 时忽略 */
  }

  const cap = window.Capacitor
  let plugin = cap?.Plugins?.KeepAwake
  if (!plugin && typeof cap?.registerPlugin === 'function') {
    try { plugin = cap.registerPlugin('KeepAwake') } catch (err) { /* 未安装插件 */ }
  }
  if (plugin) {
    try {
      if (enabled && typeof plugin.keepAwake === 'function') safeCall(plugin.keepAwake())
      if (!enabled && typeof plugin.allowSleep === 'function') safeCall(plugin.allowSleep())
    } catch (err) { /* 继续尝试其他原生通道 */ }
  }

  try {
    const plusDevice = window.plus?.device
    if (plusDevice && typeof plusDevice.setWakelock === 'function') {
      plusDevice.setWakelock(enabled)
    }
  } catch (err) { /* 非 HTML5+ 环境 */ }

  try {
    const insomnia = window.plugins?.insomnia
    if (insomnia) {
      if (enabled && typeof insomnia.keepAwake === 'function') insomnia.keepAwake()
      if (!enabled && typeof insomnia.allowSleepAgain === 'function') insomnia.allowSleepAgain()
    }
  } catch (err) { /* 未安装 Insomnia 插件 */ }

  const rn = window.ReactNativeWebView
  if (rn && typeof rn.postMessage === 'function') {
    try { rn.postMessage(JSON.stringify({ ...message, type: 'sea:wakelock' })) } catch (err) { /* ignore */ }
  }

  const handlers = window.webkit?.messageHandlers
  const ios = handlers?.SeaWakeLock || handlers?.SeaApp
  if (ios && typeof ios.postMessage === 'function') {
    try { ios.postMessage(message) } catch (err) { /* ignore */ }
  }

  const android = window.SeaWakeLock || window.SeaApp
  if (android) {
    try {
      if (typeof android.setKeepScreenOn === 'function') android.setKeepScreenOn(enabled)
      else if (typeof android.keepAwake === 'function') {
        if (enabled) android.keepAwake()
        else if (typeof android.allowSleep === 'function') android.allowSleep()
      } else if (typeof android.postMessage === 'function') {
        android.postMessage(JSON.stringify(message))
      }
    } catch (err) { /* ignore */ }
  }
}

async function acquireBrowserLock(id) {
  if (!wantsAwake || wakeLock || acquiring || document.visibilityState === 'hidden') return
  const navigatorLock = navigator.wakeLock
  if (!navigatorLock || typeof navigatorLock.request !== 'function') return
  acquiring = true
  try {
    const lock = await navigatorLock.request('screen')
    if (id !== requestId || !wantsAwake || document.visibilityState === 'hidden') {
      safeCall(lock.release())
      return
    }
    wakeLock = lock
    const onRelease = () => {
      if (wakeLock === lock) wakeLock = null
    }
    if (typeof lock.addEventListener === 'function') lock.addEventListener('release', onRelease)
  } catch (err) {
    // 低电量模式、权限或非安全上下文可能拒绝；原生桥接仍可独立工作。
  } finally {
    acquiring = false
  }
}

export function setVideoAwake(playing) {
  wantsAwake = Boolean(playing)
  const id = ++requestId
  postNative('setKeepScreenOn', wantsAwake)

  if (!wantsAwake) {
    const current = wakeLock
    wakeLock = null
    if (current) safeCall(current.release())
    return
  }

  acquireBrowserLock(id)
  if (!visibilityBound) {
    visibilityBound = true
    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'visible' && wantsAwake) {
        acquireBrowserLock(++requestId)
        postNative('setKeepScreenOn', true)
      } else if (document.visibilityState === 'hidden') {
        requestId += 1
        postNative('setKeepScreenOn', false)
        const current = wakeLock
        wakeLock = null
        if (current) safeCall(current.release())
      }
    })
  }
}

export function releaseVideoAwake() {
  setVideoAwake(false)
}

// iOS 27 Home Screen PWA 回归兜底：viewport-fit=cover 失效时 env(safe-area-inset-*) 会返回 0，
// 系统状态栏与底部 Home 指示条会压住页面内容。用 screen.height 与可视高度的差值补回安全区变量。
const MAX_GAP = 80 // 状态栏保留区上限，避免 iPad 分屏、Stage Manager 或键盘弹起导致误判放大
const LANDSCAPE_SIDE_INSET = 44 // 刘海/灵动岛 iPhone 横屏时两侧的保守留白
let probe = null
let bound = false

function isStandalone() {
  return window.navigator.standalone === true
    || window.matchMedia?.('(display-mode: standalone)').matches
}

function readEnvInsets() {
  if (!probe) {
    probe = document.createElement('div')
    probe.style.cssText = 'position:fixed;left:0;top:0;width:0;height:0;visibility:hidden;pointer-events:none;padding-top:env(safe-area-inset-top,0px);padding-bottom:env(safe-area-inset-bottom,0px);padding-left:env(safe-area-inset-left,0px);padding-right:env(safe-area-inset-right,0px)'
    document.body.appendChild(probe)
  }
  const cs = window.getComputedStyle(probe)
  return {
    top: Number.parseFloat(cs.paddingTop) || 0,
    bottom: Number.parseFloat(cs.paddingBottom) || 0,
    left: Number.parseFloat(cs.paddingLeft) || 0,
    right: Number.parseFloat(cs.paddingRight) || 0
  }
}

function computeInsets() {
  const env = readEnvInsets()
  const docEl = document.documentElement
  const vv = window.visualViewport
  const ua = navigator.userAgent || ''
  const isIpad = /iPad/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)
  const isIphone = /iPhone|iPod/i.test(ua)
  const viewHeight = Math.max(window.innerHeight || 0, docEl.clientHeight || 0, vv?.height || 0)
  const screenHeight = window.screen?.height || 0
  const screenWidth = window.screen?.width || 0
  const rawGap = Math.round(screenHeight - viewHeight)
  const gap = rawGap > 0 && rawGap <= MAX_GAP ? rawGap : 0
  const longSide = Math.max(screenWidth, screenHeight)
  const ratio = screenWidth && screenHeight ? longSide / Math.min(screenWidth, screenHeight) : 0
  const notchIphone = isIphone && ratio >= 1.9
  // 横屏需同时满足可视宽大于高且接近屏幕长边，避免键盘弹起把高度压小后误判为横屏。
  const innerWidth = window.innerWidth || 0
  const innerHeight = window.innerHeight || 0
  const landscape = innerWidth > innerHeight && longSide > 0 && Math.abs(innerWidth - longSide) <= 2

  let { top, bottom, left, right } = env
  // 分别判断：仅某侧 env 为 0 时才用差值兜底，避免部分返回导致整体失效。
  if (landscape) {
    if (notchIphone && env.left === 0 && env.right === 0) {
      left = LANDSCAPE_SIDE_INSET
      right = LANDSCAPE_SIDE_INSET
    }
  } else if (gap > 0) {
    if (env.top === 0) top = gap
    if (env.bottom === 0) {
      if (notchIphone) bottom = 34
      else if (isIpad) bottom = 20
    }
  }
  return { top, bottom, left, right }
}

export function syncSafeAreaFallback() {
  const docEl = document.documentElement
  if (!isStandalone()) {
    docEl.style.removeProperty('--sea-safe-top')
    docEl.style.removeProperty('--sea-safe-bottom')
    docEl.style.removeProperty('--sea-safe-left')
    docEl.style.removeProperty('--sea-safe-right')
    return
  }
  const insets = computeInsets()
  docEl.style.setProperty('--sea-safe-top', `${Math.round(insets.top)}px`)
  docEl.style.setProperty('--sea-safe-bottom', `${Math.round(insets.bottom)}px`)
  docEl.style.setProperty('--sea-safe-left', `${Math.round(insets.left)}px`)
  docEl.style.setProperty('--sea-safe-right', `${Math.round(insets.right)}px`)
}

export function bindSafeAreaFallback() {
  if (bound) return
  bound = true
  const run = () => syncSafeAreaFallback()
  window.addEventListener('resize', run)
  window.addEventListener('orientationchange', run)
  window.visualViewport?.addEventListener?.('resize', run)
  window.screen?.orientation?.addEventListener?.('change', run)
  run()
}

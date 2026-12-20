let stack = []
let currentRoute = ''

const LIBRARY_RETURN_PREFIX = 'sea-library-return:'
const LIBRARY_RETURN_LEGACY = 'sea-library-return'

export function readLibraryReturn(path, entryKey) {
  try {
    const raw = entryKey
      ? sessionStorage.getItem(LIBRARY_RETURN_PREFIX + entryKey)
      : sessionStorage.getItem(LIBRARY_RETURN_LEGACY)
    const saved = JSON.parse(raw || 'null')
    if (!saved || saved.path !== path) return null
    return saved
  } catch (error) {
    return null
  }
}

export function saveLibraryReturn(payload, entryKey) {
  try {
    const value = JSON.stringify(payload)
    if (entryKey) sessionStorage.setItem(LIBRARY_RETURN_PREFIX + entryKey, value)
    // 兼容没有 history key 的入口，也便于外部调试读取最近一次位置。
    sessionStorage.setItem(LIBRARY_RETURN_LEGACY, value)
  } catch (error) { /* 隐私模式或存储已满时仅丢失恢复位置 */ }
}

function isPlayerRoute(route) {
  return String(route || '').startsWith('/play/')
}

export function recordRoute(route, action = 'PUSH') {
  const next = String(route || '')
  if (!next || next === currentRoute) return
  if (action === 'PUSH') {
    stack.push(next)
  } else if (action === 'REPLACE') {
    if (stack.length) stack[stack.length - 1] = next
    else stack.push(next)
  } else if (action === 'POP') {
    if (stack.length > 1) stack.pop()
    else if (stack.length === 1) stack[0] = next
    else stack.push(next)
  }
  currentRoute = next
}

export function canGoBack() {
  return stack.length > 1
}

export function previousRoute() {
  return stack.length > 1 ? stack[stack.length - 2] : ''
}

export function goBack(navigate, fallback = '/') {
  if (canGoBack()) navigate(-1)
  else navigate(fallback, { replace: true })
}

// 播放器内的换集使用 replace，因此退出时只需返回一次详情页。
export function leavePlayer(navigate, videoId) {
  const detailPath = `/detail/${videoId}`
  if (previousRoute().startsWith(detailPath)) navigate(-1)
  else navigate(detailPath, { replace: true })
}

export function replaceEpisode(navigate, path) {
  navigate(path, { replace: true })
}

export { isPlayerRoute }

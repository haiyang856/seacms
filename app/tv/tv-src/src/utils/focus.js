let pendingKey = ''
const memory = new Map()
let currentPath = ''
let renderedPath = ''
let restoreSequence = 0

const HEADER_CLEARANCE = 16

export function setPendingFocus(key) {
  pendingKey = key || ''
}

export function rememberFocus(path, key) {
  if (path && key) memory.set(path, key)
}

function headerHeight() {
  const header = document.querySelector('.tv-header')
  return header ? header.getBoundingClientRect().height : 0
}

function revealInScrollContainer(element) {
  const reduce = document.body.classList.contains('reduce-motion') || document.body.classList.contains('low-power')
  let node = element.parentElement
  while (node && node !== document.body) {
    const style = getComputedStyle(node)
    if (/(auto|scroll)/.test(style.overflowY) && node.scrollHeight - node.clientHeight > 2) {
      const rect = element.getBoundingClientRect()
      const box = node.getBoundingClientRect()
      const pad = 14
      let delta = 0
      if (rect.top < box.top + pad) delta = rect.top - box.top - pad
      else if (rect.bottom > box.bottom - pad) delta = rect.bottom - box.bottom + pad
      if (delta) node.scrollBy({ top: delta, behavior: reduce ? 'auto' : 'smooth' })
      return
    }
    node = node.parentElement
  }
}

export function revealFocusedElement(element, smooth = false) {
  if (!element || element.closest('.tv-header')) return
  revealInScrollContainer(element)
  const rect = element.getBoundingClientRect()
  if (rect.width < 2 || rect.height < 2) return
  const topBound = headerHeight() + HEADER_CLEARANCE
  const bottomBound = window.innerHeight - 28
  let delta = 0
  if (rect.top < topBound) delta = rect.top - topBound
  else if (rect.bottom > bottomBound) delta = rect.bottom - bottomBound
  if (delta) {
    const reduce = document.body.classList.contains('reduce-motion') || document.body.classList.contains('low-power')
    const root = document.documentElement
    const previousBehavior = root.style.scrollBehavior
    // behavior:auto 仍可能继承 html 的 smooth，旧 WebView 上会出现定位滞后。
    root.style.scrollBehavior = 'auto'
    window.scrollBy({ top: delta, behavior: smooth && !reduce ? 'smooth' : 'auto' })
    root.style.scrollBehavior = previousBehavior
  }
}

export function focusByKey(key) {
  if (!key) return false
  const escaped = window.CSS?.escape ? CSS.escape(key) : String(key).replace(/["\\]/g, '\\$&')
  const target = document.querySelector(`[data-focus-key="${escaped}"]`)
  if (!target || target.disabled || target.closest('[hidden]')) return false
  const style = getComputedStyle(target)
  if (style.display === 'none' || style.visibility === 'hidden') return false
  const rect = target.getBoundingClientRect()
  if (rect.width < 2 || rect.height < 2) return false
  const scrollX = window.scrollX
  const scrollY = window.scrollY
  target.focus({ preventScroll: true })
  // 部分旧 WebView 不支持 preventScroll，首屏自动聚焦会把整个主视觉向上拖走。
  if (window.scrollX !== scrollX || window.scrollY !== scrollY) window.scrollTo(scrollX, scrollY)
  return true
}

export function restorePageFocus(path, fallback, preferFallback = false) {
  if (document.querySelector('.modal-backdrop')) return
  const requestedKey = pendingKey
  pendingKey = ''
  const pathChanged = renderedPath !== path
  renderedPath = path
  currentPath = path
  const sequence = ++restoreSequence
  const key = requestedKey || (preferFallback ? fallback : (memory.get(path) || fallback))
  const desiredScrollY = window.scrollY
  let attempt = 0
  const tryFocus = () => {
    if (sequence !== restoreSequence || currentPath !== path || document.querySelector('.modal-backdrop')) return
    const active = document.activeElement
    const activeInMain = active && active !== document.body && active !== document.documentElement && active.closest?.('#view')
    // 同一路径的筛选重渲染保留用户焦点；新页面或明确指定的导航焦点必须接管。
    if (!pathChanged && !requestedKey && !preferFallback && activeInMain) return
    if (focusByKey(key)) {
      requestAnimationFrame(() => { if (window.scrollY !== desiredScrollY) window.scrollTo(0, desiredScrollY) })
      return
    }
    const main = document.querySelector('#view')
    const first = [...(main?.querySelectorAll('a[href], button:not([disabled]), input') || [])].find(isVisible)
    if (first) {
      const scrollX = window.scrollX
      const scrollY = window.scrollY
      first.focus({ preventScroll: true })
      if (window.scrollX !== scrollX || window.scrollY !== scrollY) window.scrollTo(scrollX, scrollY)
      requestAnimationFrame(() => { if (window.scrollY !== desiredScrollY) window.scrollTo(0, desiredScrollY) })
      return
    }
    attempt += 1
    if (attempt < 40) window.setTimeout(tryFocus, attempt < 3 ? 60 : 200)
  }
  requestAnimationFrame(tryFocus)
}

export function setCurrentFocusPath(path) {
  currentPath = path
}

export function getCurrentFocusPath() {
  return currentPath
}

export function isVisible(element) {
  if (!element || element.disabled || element.hidden) return false
  if (element.closest('[hidden]')) return false
  let node = element
  while (node && node.nodeType === 1) {
    const style = getComputedStyle(node)
    if (style.display === 'none' || style.visibility === 'hidden' || Number(style.opacity) === 0 || style.pointerEvents === 'none') return false
    node = node.parentElement
  }
  const rect = element.getBoundingClientRect()
  return rect.width > 2 && rect.height > 2
}

export function moveFocus(direction) {
  const modal = document.querySelector('.modal-backdrop')
  const root = modal || document
  const selector = 'a[href], button, input, select, [tabindex="0"]'
  const candidates = Array.from(root.querySelectorAll(selector)).filter((element) => {
    if (element.disabled || element.tabIndex < 0 || element.type === 'hidden') return false
    return isVisible(element)
  })
  if (!candidates.length) return
  const active = document.activeElement
  if (!active || !active.matches(selector) || !isVisible(active)) {
    // 焦点丢失时优先回到当前页面内容区，避免跳回顶部导航。
    const view = modal || document.querySelector('#view')
    const first = [...(view?.querySelectorAll(selector) || [])].find(isVisible) || candidates[0]
    first.focus({ preventScroll: true })
    revealFocusedElement(first)
    return
  }
  const from = active.getBoundingClientRect()
  const fromCenter = { x: from.left + from.width / 2, y: from.top + from.height / 2 }
  let best = null
  let bestScore = Infinity
  candidates.forEach((candidate) => {
    if (candidate === active) return
    const rect = candidate.getBoundingClientRect()
    const center = { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 }
    let main
    let cross
    if (direction === 'right') {
      main = center.x - fromCenter.x
      cross = Math.abs(center.y - fromCenter.y)
      if (main <= 8) return
    } else if (direction === 'left') {
      main = fromCenter.x - center.x
      cross = Math.abs(center.y - fromCenter.y)
      if (main <= 8) return
    } else if (direction === 'down') {
      main = center.y - fromCenter.y
      cross = Math.abs(center.x - fromCenter.x)
      if (main <= 8) return
    } else {
      main = fromCenter.y - center.y
      cross = Math.abs(center.x - fromCenter.x)
      if (main <= 8) return
    }
    const score = main + cross * (direction === 'left' || direction === 'right' ? 2.1 : 1.5)
    if (score < bestScore) { bestScore = score; best = candidate }
  })
  if (!best) return
  best.focus({ preventScroll: true })
  if (best.closest('.tv-header') && direction === 'up') {
    const root = document.documentElement
    const previousBehavior = root.style.scrollBehavior
    root.style.scrollBehavior = 'auto'
    window.scrollTo(0, 0)
    root.style.scrollBehavior = previousBehavior
  } else {
    revealFocusedElement(best)
  }
  const rail = best.closest('.rail')
  if (rail) {
    const rect = best.getBoundingClientRect()
    const railRect = rail.getBoundingClientRect()
    if (rect.right > railRect.right - 24) rail.scrollBy({ left: rect.right - railRect.right + 48, behavior: 'auto' })
    else if (rect.left < railRect.left + 24) rail.scrollBy({ left: rect.left - railRect.left - 48, behavior: 'auto' })
  }
}

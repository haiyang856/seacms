let pendingKey = ''
const memory = new Map()
let currentPath = ''

export function setPendingFocus(key) {
  pendingKey = key || ''
}

export function rememberFocus(path, key) {
  if (path && key) memory.set(path, key)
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
  target.focus({ preventScroll: true })
  return true
}

export function restorePageFocus(path, fallback) {
  if (document.querySelector('.modal-backdrop')) return
  const key = pendingKey || memory.get(path) || fallback
  pendingKey = ''
  requestAnimationFrame(() => {
    if (document.querySelector('.modal-backdrop')) return
    if (!focusByKey(key)) {
      const main = document.querySelector('#view')
      const first = main?.querySelector('a[href], button:not([disabled]), input')
      if (first) first.focus({ preventScroll: true })
    }
  })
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
  const style = getComputedStyle(element)
  if (style.display === 'none' || style.visibility === 'hidden' || Number(style.opacity) === 0) return false
  const rect = element.getBoundingClientRect()
  return rect.width > 2 && rect.height > 2
}

export function moveFocus(direction) {
  const modal = document.querySelector('.modal-backdrop')
  const root = modal || document
  const candidates = Array.from(root.querySelectorAll('a[href], button, input, [tabindex="0"]')).filter((element) => {
    if (element.disabled || element.tabIndex < 0 || element.type === 'hidden') return false
    return isVisible(element)
  })
  if (!candidates.length) return
  const active = document.activeElement
  if (!active || !active.matches('a,button,input,[tabindex="0"]') || !isVisible(active)) {
    candidates[0].focus()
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
  const reduce = document.body.classList.contains('reduce-motion')
  best.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'nearest', inline: 'nearest' })
  const rail = best.closest('.rail')
  if (rail) {
    const rect = best.getBoundingClientRect()
    const railRect = rail.getBoundingClientRect()
    if (rect.right > railRect.right - 24) rail.scrollBy({ left: rect.right - railRect.right + 48, behavior: reduce ? 'auto' : 'smooth' })
    else if (rect.left < railRect.left + 24) rail.scrollBy({ left: rect.left - railRect.left - 48, behavior: reduce ? 'auto' : 'smooth' })
  }
}

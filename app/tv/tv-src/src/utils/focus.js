let pendingKey = ''
const memory = new Map()
let currentPath = ''
let renderedPath = ''
let restoreSequence = 0

const HEADER_CLEARANCE = 16
const FOCUS_SELECTOR = 'a[href], button, input, textarea, select, [tabindex="0"]'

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

function reduceMotion() {
  return document.body.classList.contains('reduce-motion') || document.body.classList.contains('low-power')
}

function bottomOverlayHeight() {
  const workspace = document.querySelector('.workspace')
  if (!workspace) return 0
  const value = Number.parseFloat(getComputedStyle(workspace).getPropertyValue('--tv-bottom-ad'))
  return Number.isFinite(value) ? value : 0
}

function focusableList(root) {
  return Array.from(root.querySelectorAll(FOCUS_SELECTOR)).filter((element) => {
    if (element.disabled || element.tabIndex < 0 || element.type === 'hidden') return false
    if (element.getAttribute('aria-disabled') === 'true') return false
    return isVisible(element)
  })
}

function horizontalOverlap(a, b) {
  return Math.min(a.right, b.right) - Math.max(a.left, b.left)
}

function verticalOverlap(a, b) {
  return Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top)
}

function centerOf(rect) {
  return { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 }
}

function scrollIntoContainer(element) {
  const rect = element.getBoundingClientRect()
  let node = element.parentElement
  while (node && node !== document.body) {
    const style = getComputedStyle(node)
    const canScrollY = /(auto|scroll)/.test(style.overflowY) && node.scrollHeight - node.clientHeight > 2
    const canScrollX = /(auto|scroll)/.test(style.overflowX) && node.scrollWidth - node.clientWidth > 2
    if (canScrollY || canScrollX) {
      const box = node.getBoundingClientRect()
      const pad = 14
      let top = 0
      let left = 0
      if (canScrollY) {
        if (rect.top < box.top + pad) top = rect.top - box.top - pad
        else if (rect.bottom > box.bottom - pad) top = rect.bottom - box.bottom + pad
      }
      if (canScrollX) {
        if (rect.left < box.left + pad) left = rect.left - box.left - pad
        else if (rect.right > box.right - pad) left = rect.right - box.right + pad
      }
      if (top || left) node.scrollBy({ top, left, behavior: reduceMotion() ? 'auto' : 'smooth' })
      // 抽屉自身就是滚动容器时，不再继续滚动背后的页面。
      if (node.closest?.('.tv-comment-drawer, .tv-danmaku-drawer, .tv-comment-report, .modal')) return
    }
    node = node.parentElement
  }
}

export function revealFocusedElement(element, smooth = false) {
  if (!element || element.closest('.tv-header')) return
  scrollIntoContainer(element)
  const rect = element.getBoundingClientRect()
  if (rect.width < 2 || rect.height < 2) return
  const topBound = headerHeight() + HEADER_CLEARANCE
  const bottomBound = window.innerHeight - 28 - bottomOverlayHeight()
  let delta = 0
  if (rect.top < topBound) delta = rect.top - topBound
  else if (rect.bottom > bottomBound) delta = rect.bottom - bottomBound
  if (delta) {
    const root = document.documentElement
    const previousBehavior = root.style.scrollBehavior
    // behavior:auto 仍可能继承 html 的 smooth，旧 WebView 上会出现定位滞后。
    root.style.scrollBehavior = 'auto'
    window.scrollBy({ top: delta, behavior: smooth && !reduceMotion() ? 'smooth' : 'auto' })
    root.style.scrollBehavior = previousBehavior
  }
}

export function setWindowScrollY(y) {
  const root = document.documentElement
  const previousBehavior = root.style.scrollBehavior
  root.style.scrollBehavior = 'auto'
  window.scrollTo(0, Math.max(0, Number(y) || 0))
  root.style.scrollBehavior = previousBehavior
}

export function focusByKey(key) {
  if (!key) return false
  const escaped = window.CSS?.escape ? CSS.escape(key) : String(key).replace(/["\\]/g, '\\$&')
  const target = document.querySelector(`[data-focus-key="${escaped}"]`)
  if (!target || target.disabled || target.closest('[hidden]')) return false
  if (!isVisible(target)) return false
  const scrollX = window.scrollX
  const scrollY = window.scrollY
  target.focus({ preventScroll: true })
  // 部分旧 WebView 不支持 preventScroll，首屏自动聚焦会把整个主视觉向上拖走。
  if (window.scrollX !== scrollX || window.scrollY !== scrollY) window.scrollTo(scrollX, scrollY)
  return true
}

export function restorePageFocus(path, fallback, preferFallback = false, savedScrollY = null) {
  if (document.querySelector('.modal-backdrop')) return
  const requestedKey = pendingKey
  pendingKey = ''
  const pathChanged = renderedPath !== path
  renderedPath = path
  currentPath = path
  const sequence = ++restoreSequence
  const key = requestedKey || (preferFallback ? fallback : (memory.get(path) || fallback))
  const desiredScrollY = Number.isFinite(Number(savedScrollY)) ? Number(savedScrollY) : window.scrollY
  let attempt = 0
  const tryFocus = () => {
    if (sequence !== restoreSequence || currentPath !== path || document.querySelector('.modal-backdrop')) return
    const active = document.activeElement
    const activeInMain = active && active !== document.body && active !== document.documentElement && active.closest?.('#view')
    // 同一路径的筛选重渲染保留用户焦点；新页面或明确指定的导航焦点必须接管。
    if (!pathChanged && !requestedKey && !preferFallback && activeInMain) return
    if (focusByKey(key)) {
      requestAnimationFrame(() => { if (window.scrollY !== desiredScrollY) setWindowScrollY(desiredScrollY) })
      return
    }
    // 返回列表时页面可能仍在入场动画、懒加载或恢复分页。先等待记忆中的目标卡片，
    // 不能因首帧 isVisible=false 就立刻把焦点降级到顶部筛选。
    attempt += 1
    if (attempt < 40) {
      window.setTimeout(tryFocus, attempt < 5 ? 60 : 160)
      return
    }
    const main = document.querySelector('#view')
    const first = focusableList(main || document)[0]
    if (first) {
      const scrollX = window.scrollX
      const scrollY = window.scrollY
      first.focus({ preventScroll: true })
      if (window.scrollX !== scrollX || window.scrollY !== scrollY) window.scrollTo(scrollX, scrollY)
      requestAnimationFrame(() => { if (window.scrollY !== desiredScrollY) setWindowScrollY(desiredScrollY) })
    }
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
  if (element.getAttribute?.('aria-disabled') === 'true') return false
  if (element.closest('[hidden]')) return false
  let node = element
  while (node && node.nodeType === 1) {
    const style = getComputedStyle(node)
    if (style.display === 'none' || style.visibility === 'hidden' || Number(style.opacity) === 0 || style.pointerEvents === 'none') return false
    // 隐藏的播放器控制栏仍保留 DOM 尺寸和 pointer-events，必须显式排除。
    if (node.classList?.contains('player-shell') && node.classList.contains('is-idle')) {
      if (element.closest?.('.player-top, .player-bottom')) return false
    }
    if (node.hasAttribute?.('inert')) return false
    node = node.parentElement
  }
  const rect = element.getBoundingClientRect()
  return rect.width > 2 && rect.height > 2
}

function gridParent(element) {
  let node = element.parentElement
  while (node && node !== document.body) {
    if (getComputedStyle(node).display === 'grid') return node
    node = node.parentElement
  }
  return null
}

// 网格中左右到头时，切换到相邻行的首项/末项，符合电视网格浏览习惯。
function wrapInGrid(active, direction, candidates) {
  const grid = gridParent(active)
  if (!grid) return null
  const items = candidates.filter((item) => grid.contains(item))
  if (!items.length) return null
  const rows = []
  items.forEach((item) => {
    const rect = item.getBoundingClientRect()
    const row = rows.find((entry) => Math.abs(entry.top - rect.top) <= 8)
    if (row) row.items.push({ item, rect })
    else rows.push({ top: rect.top, items: [{ item, rect }] })
  })
  rows.sort((a, b) => a.top - b.top)
  rows.forEach((row) => row.items.sort((a, b) => a.rect.left - b.rect.left))
  // 单列布局（例如设置页）左右键不跨行，避免与上下键语义冲突。
  if (rows.reduce((max, row) => Math.max(max, row.items.length), 0) < 2) return null
  const activeRow = rows.findIndex((row) => row.items.some((entry) => entry.item === active))
  if (activeRow < 0) return null
  const targetRow = rows[activeRow + (direction === 'right' ? 1 : -1)]
  if (!targetRow) return null
  return direction === 'right' ? targetRow.items[0].item : targetRow.items[targetRow.items.length - 1].item
}

export function moveFocus(direction, scopeRoot = null) {
  const modals = Array.from(document.querySelectorAll('.modal-backdrop'))
  const modal = modals[modals.length - 1]
  const root = scopeRoot || modal || document
  const candidates = focusableList(root)
  if (!candidates.length) return
  const active = document.activeElement
  if (!active || !active.matches(FOCUS_SELECTOR) || !root.contains(active) || !isVisible(active)) {
    // 焦点丢失时优先回到当前弹层或页面内容区，避免跳到背景。
    const scope = root === document ? (modal || document.querySelector('#view') || document) : root
    const first = (scope === document ? candidates : focusableList(scope))[0] || candidates[0]
    first.focus({ preventScroll: true })
    revealFocusedElement(first)
    return
  }
  const from = active.getBoundingClientRect()
  const fromCenter = centerOf(from)
  const vertical = direction === 'up' || direction === 'down'
  let best = null
  let bestScore = Infinity
  candidates.forEach((candidate) => {
    if (candidate === active) return
    const rect = candidate.getBoundingClientRect()
    const center = centerOf(rect)
    let main
    let cross
    let overlapRatio
    if (direction === 'right') {
      main = center.x - fromCenter.x
      if (main <= 6) return
      // 左右移动只在同一视觉横带内进行，避免跳到顶部导航等无关区域。
      if (verticalOverlap(from, rect) <= 0) return
      cross = Math.abs(center.y - fromCenter.y)
      overlapRatio = verticalOverlap(from, rect) / Math.max(1, Math.min(from.height, rect.height))
    } else if (direction === 'left') {
      main = fromCenter.x - center.x
      if (main <= 6) return
      if (verticalOverlap(from, rect) <= 0) return
      cross = Math.abs(center.y - fromCenter.y)
      overlapRatio = verticalOverlap(from, rect) / Math.max(1, Math.min(from.height, rect.height))
    } else if (direction === 'down') {
      main = center.y - fromCenter.y
      if (main <= 6) return
      cross = Math.abs(center.x - fromCenter.x)
      overlapRatio = horizontalOverlap(from, rect) / Math.max(1, Math.min(from.width, rect.width))
    } else {
      main = fromCenter.y - center.y
      if (main <= 6) return
      cross = Math.abs(center.x - fromCenter.x)
      overlapRatio = horizontalOverlap(from, rect) / Math.max(1, Math.min(from.width, rect.width))
    }
    // 同列/同行（有重叠）时优先按主轴距离排序，横向偏移只作轻微修正；
    // 整行元素与行内小按钮的横向中心差很大，权重过高会让相邻行被更远的整行抢走。
    // 无重叠时加大横向偏移惩罚，优先保持视线方向。
    const crossWeight = overlapRatio >= 0.35 ? 0.25 : 3.2
    const score = main + cross * crossWeight
    if (score < bestScore) { bestScore = score; best = candidate }
  })
  if (!best && !vertical) best = wrapInGrid(active, direction, candidates)
  if (!best) return
  best.focus({ preventScroll: true })
  if (best.closest('.tv-header') && direction === 'up') {
    const rootEl = document.documentElement
    const previousBehavior = rootEl.style.scrollBehavior
    rootEl.style.scrollBehavior = 'auto'
    window.scrollTo(0, 0)
    rootEl.style.scrollBehavior = previousBehavior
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

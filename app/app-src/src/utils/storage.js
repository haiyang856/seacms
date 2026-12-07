const HISTORY_KEY = 'sea_app_history'
const SEARCH_KEY = 'sea_app_search'

function read(key, fallback) {
  try {
    const raw = localStorage.getItem(key)
    if (!raw) return fallback
    const data = JSON.parse(raw)
    return data == null ? fallback : data
  } catch (err) {
    return fallback
  }
}

function write(key, value) {
  try {
    localStorage.setItem(key, JSON.stringify(value))
  } catch (err) {
    /* 忽略存储异常 */
  }
}

export function getHistory() {
  const list = read(HISTORY_KEY, [])
  return Array.isArray(list) ? list : []
}

export function addHistory(video) {
  if (!video || !video.id) return null
  const list = getHistory()
  const prev = list.find((one) => String(one.id) === String(video.id))
  const item = {
    si: 0,
    ei: 0,
    epName: '',
    position: 0,
    duration: 0,
    ...(prev || {}),
    id: video.id,
    name: video.name || (prev && prev.name) || '',
    pic: video.pic || (prev && prev.pic) || '',
    note: video.note || (prev && prev.note) || '',
    score: video.score || (prev && prev.score) || 0,
    time: Math.floor(Date.now() / 1000)
  }
  if (video.si !== undefined) item.si = Number(video.si) || 0
  if (video.ei !== undefined) item.ei = Number(video.ei) || 0
  if (video.epName !== undefined) item.epName = String(video.epName || '')
  if (video.position !== undefined) item.position = Math.max(0, Number(video.position) || 0)
  if (video.duration !== undefined) item.duration = Math.max(0, Number(video.duration) || 0)
  const rest = list.filter((one) => String(one.id) !== String(item.id))
  rest.unshift(item)
  write(HISTORY_KEY, rest.slice(0, 30))
  return item
}

// 更新播放进度（集数与时间点）
export function updateHistoryProgress(id, patch) {
  if (!id || !patch) return null
  const list = getHistory()
  const index = list.findIndex((one) => String(one.id) === String(id))
  if (index < 0) return null
  const item = { ...list[index], ...patch, time: Math.floor(Date.now() / 1000) }
  list[index] = item
  write(HISTORY_KEY, list)
  return item
}

// 观看进度百分比
export function historyProgress(item) {
  const duration = Number(item && item.duration)
  const position = Number(item && item.position)
  if (!duration || !position) return 0
  return Math.max(0, Math.min(99, Math.round((position / duration) * 100)))
}

// 观看记录角标：集数 + 进度
export function historyLabel(item) {
  if (!item) return ''
  const parts = []
  if (item.epName) parts.push(item.epName)
  const percent = historyProgress(item)
  if (percent > 0) {
    parts.push(`已看 ${percent}%`)
  } else if (Number(item.position) > 0) {
    const total = Math.floor(Number(item.position))
    parts.push(`看到 ${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`)
  }
  return parts.join(' · ')
}

// 直接续播链接
export function historyPlayLink(item) {
  if (!item) return '/me'
  return `/play/${item.id}?s=${Number(item.si) || 0}&e=${Number(item.ei) || 0}`
}

export function clearHistory() {
  write(HISTORY_KEY, [])
}

export function getSearchHistory() {
  const list = read(SEARCH_KEY, [])
  return Array.isArray(list) ? list : []
}

export function addSearchHistory(keyword) {
  const word = String(keyword || '').trim()
  if (!word) return
  const list = getSearchHistory().filter((one) => one !== word)
  list.unshift(word)
  write(SEARCH_KEY, list.slice(0, 12))
}

export function clearSearchHistory() {
  write(SEARCH_KEY, [])
}

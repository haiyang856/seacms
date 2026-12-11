const KEY = 'mujing.tv.cms.v2'

export const defaultSettings = {
  autoRotate: true,
  autoplayNext: true,
  reduceMotion: window.matchMedia?.('(prefers-reduced-motion: reduce)').matches || false,
  quality: 'auto'
}

export function loadLocal() {
  try {
    const saved = JSON.parse(localStorage.getItem(KEY) || '{}')
    return {
      guestFavorites: Array.isArray(saved.guestFavorites) ? saved.guestFavorites.slice(0, 200) : [],
      history: saved.history && typeof saved.history === 'object' ? saved.history : {},
      searches: Array.isArray(saved.searches) ? saved.searches.slice(0, 8) : [],
      settings: { ...defaultSettings, ...(saved.settings || {}) }
    }
  } catch (error) {
    return { guestFavorites: [], history: {}, searches: [], settings: { ...defaultSettings } }
  }
}

export function saveLocal(state) {
  try {
    localStorage.setItem(KEY, JSON.stringify({
      guestFavorites: state.guestFavorites,
      history: state.history,
      searches: state.searches,
      settings: state.settings
    }))
  } catch (error) {
    // 浏览器禁用本地存储时，当前会话仍可使用。
  }
}

export function persistPatch(patch) {
  try {
    const current = loadLocal()
    saveLocal({ ...current, ...patch })
  } catch (error) {
    // ignore
  }
}

export function compactMovie(video) {
  return {
    id: video.id,
    typeId: video.typeId,
    title: video.title,
    pic: video.pic,
    note: video.note,
    score: video.score,
    year: video.year,
    area: video.area,
    typeName: video.typeName,
    parentTypeName: video.parentTypeName
  }
}

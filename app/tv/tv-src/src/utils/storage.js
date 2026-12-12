const KEY = 'mujing.tv.cms.v2'
const IMAGE_CACHE_MIGRATION_KEY = `${KEY}.image-cache-500-migrated`
let imageCacheMigrationChecked = false

export const defaultSettings = {
  autoRotate: true,
  autoplayNext: true,
  reduceMotion: window.matchMedia?.('(prefers-reduced-motion: reduce)').matches || false,
  quality: 'auto',
  imageCacheSize: 500
}

function migrateImageCacheSetting(saved, savedSettings) {
  if (imageCacheMigrationChecked) return savedSettings
  imageCacheMigrationChecked = true
  try {
    if (localStorage.getItem(IMAGE_CACHE_MIGRATION_KEY) === '1') return savedSettings
    if (Object.prototype.hasOwnProperty.call(savedSettings, 'imageCacheSize') && Number(savedSettings.imageCacheSize) === 200) {
      const migratedSettings = { ...savedSettings, imageCacheSize: 500 }
      savedSettings = migratedSettings
      // 立即写回完整原始状态，避免 React 保存 effect 尚未执行时中断导致迁移丢失。
      localStorage.setItem(KEY, JSON.stringify({ ...saved, settings: migratedSettings }))
    }
    // 无论是否命中旧值都留下标记，避免用户以后主动选择 200MB 时被再次迁移。
    localStorage.setItem(IMAGE_CACHE_MIGRATION_KEY, '1')
  } catch (error) {
    // 本地存储不可用时仅在当前页面会话内避免重复迁移，下次加载再尝试。
  }
  return savedSettings
}

export function loadLocal() {
  try {
    const saved = JSON.parse(localStorage.getItem(KEY) || '{}')
    const savedSettings = saved.settings && typeof saved.settings === 'object' ? saved.settings : {}
    return {
      guestFavorites: Array.isArray(saved.guestFavorites) ? saved.guestFavorites.slice(0, 200) : [],
      history: saved.history && typeof saved.history === 'object' ? saved.history : {},
      searches: Array.isArray(saved.searches) ? saved.searches.slice(0, 8) : [],
      settings: { ...defaultSettings, ...migrateImageCacheSetting(saved, savedSettings) }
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

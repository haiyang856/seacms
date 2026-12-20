export const THEME_STORAGE_KEY = 'sea_app_theme'
export const DEFAULT_THEME = 'dark'

// colors 严格按照各方案“主要颜色、次要颜色、再次颜色”的顺序用于色板预览。
export const THEMES = [
  {
    id: 'system',
    name: '跟随系统',
    colors: ['#0a0a0c', '#f4f6f8', '#ff7a2f', '#b8470b', '#8a5a00'],
    background: '#0a0a0c'
  },
  {
    id: 'dark',
    name: '深色主题',
    colors: ['#ff7a2f', '#ffb545', '#1a1a20', '#ffffff', '#0a0a0c'],
    background: '#0a0a0c'
  },
  {
    id: 'light',
    name: '浅色主题',
    colors: ['#f4f6f8', '#ffffff', '#f57c2e', '#ffb545', '#1b222a'],
    background: '#f4f6f8'
  },
  {
    id: 'spring',
    name: '春野流光',
    colors: ['#59a55d', '#efdb56', '#7d9dc6', '#eca23f', '#ca4d2a'],
    background: '#f3f7ef'
  },
  {
    id: 'dusk',
    name: '暮色鎏金',
    colors: ['#0c0b10', '#707da6', '#ccad9d', '#b08e4a', '#863b34'],
    background: '#0c0b10'
  },
  {
    id: 'navy',
    name: '藏青古韵',
    colors: ['#022f69', '#d6c17a', '#d8d0be', '#6b724b', '#7c3e2f'],
    background: '#022858'
  },
  {
    id: 'neon',
    name: '霓虹幻境',
    colors: ['#20b0dc', '#3fcd41', '#dfe446', '#fda251', '#e82eb4'],
    background: '#070b12'
  },
  {
    id: 'coral',
    name: '珊瑚暖阳',
    colors: ['#fd814e', '#fcbc52', '#a4d984', '#f588af', '#f26386'],
    background: '#fff6f1'
  },
  {
    id: 'earth',
    name: '大地沉香',
    colors: ['#41240b', '#9c4823', '#d6aa7e', '#8b842f', '#a6bdb0'],
    background: '#1b1008'
  },
  {
    id: 'lake',
    name: '湖光翠影',
    colors: ['#065758', '#00999f', '#bcedd8', '#feee30', '#81d2e3'],
    background: '#041b1d'
  },
  {
    id: 'cobalt',
    name: '钴蓝金辉',
    colors: ['#2c6aa5', '#d9ae2c', '#ddc655', '#d88c27', '#64894d'],
    background: '#f3f6fb'
  },
  {
    id: 'ink',
    name: '墨绿秋痕',
    colors: ['#46734f', '#caab6c', '#d0ccaf', '#617f97', '#9a352d'],
    background: '#0d1611'
  }
]

const THEME_IDS = new Set(THEMES.map((theme) => theme.id))

export function normalizeTheme(value) {
  return THEME_IDS.has(value) ? value : DEFAULT_THEME
}

export function getThemePreference() {
  try {
    const raw = localStorage.getItem(THEME_STORAGE_KEY)
    if (!raw) return DEFAULT_THEME
    let value = raw
    try {
      value = JSON.parse(raw)
    } catch (err) {
      // 兼容直接写入主题 id 的旧版本或调试值。
    }
    return normalizeTheme(value)
  } catch (err) {
    return DEFAULT_THEME
  }
}

export function saveThemePreference(theme) {
  const next = normalizeTheme(theme)
  try {
    localStorage.setItem(THEME_STORAGE_KEY, JSON.stringify(next))
  } catch (err) {
    /* 隐私模式或存储已满时仍保留本次会话内的即时切换。 */
  }
  return next
}

export function resolveTheme(preference) {
  const normalized = normalizeTheme(preference)
  if (normalized !== 'system') return normalized
  try {
    return window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark'
  } catch (err) {
    return 'dark'
  }
}

// 所有普通页面（含播放页外围）共享主题；播放器内部由 themes.css 单独恢复原始深色变量。
export function applyTheme(preference) {
  const preferred = normalizeTheme(preference)
  const resolved = resolveTheme(preferred)
  const tone = ['light', 'spring', 'coral', 'cobalt'].includes(resolved) ? 'light' : 'dark'
  const root = document.documentElement
  root.dataset.theme = resolved
  root.dataset.themePreference = preferred
  root.dataset.themeTone = tone
  root.dataset.themed = resolved === 'dark' ? 'false' : 'true'
  root.style.colorScheme = tone

  const meta = document.querySelector('meta[name="theme-color"]')
  if (meta) {
    const theme = THEMES.find((item) => item.id === resolved)
    meta.setAttribute('content', (theme && theme.background) || '#0a0a0c')
  }
}

export function applyStoredTheme() {
  applyTheme(getThemePreference())
}

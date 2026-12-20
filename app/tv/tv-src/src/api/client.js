import sha256 from 'js-sha256'

const API = '../../include/json.php'
const CLIENT = 'tv/1.0'
let token = ''
let tokenExpire = 0
let handshakeTask = null
let bootInfo = null
const cache = new Map()

export class AppError extends Error {
  constructor(message, code, data) {
    super(message || '请求失败')
    this.name = 'AppError'
    this.code = Number(code) || 0
    this.data = data
  }
}

export class AuthError extends AppError {
  constructor(message) {
    super(message || '请先登录', 2001)
    this.name = 'AuthError'
  }
}

function buildUrl(ac, params) {
  const url = new URL(API, document.baseURI)
  url.searchParams.set('ac', ac)
  Object.entries(params || {}).forEach(([key, value]) => {
    if (value === undefined || value === null || value === '' || value === '全部') return
    url.searchParams.set(key, value)
  })
  return url.toString()
}

function nonce() {
  return `${Date.now().toString(36)}-${Math.random().toString(36).slice(2)}`
}

function hexToBase64Url(hex) {
  let binary = ''
  for (let i = 0; i < hex.length; i += 2) binary += String.fromCharCode(parseInt(hex.substr(i, 2), 16))
  return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '')
}

export async function ensureToken(force = false) {
  if (!force && token && Date.now() < tokenExpire - 60000) return token
  if (handshakeTask) return handshakeTask
  handshakeTask = fetch(buildUrl('auth'), {
    credentials: 'same-origin',
    headers: { 'X-App-Client': CLIENT }
  }).then(async (response) => {
    const json = await response.json().catch(() => null)
    if (!json || json.code !== 200 || !json.data?.token) {
      throw new AppError(json?.msg || '授权服务不可用', json?.code || response.status, json?.data)
    }
    token = json.data.token
    tokenExpire = Date.now() + Number(json.data.expires_in || 7200) * 1000
    bootInfo = json.data
    return token
  }).catch((error) => {
    token = ''
    if (error instanceof AppError) throw error
    throw new AppError('无法连接数据服务，请检查网络后重试', -1)
  }).finally(() => { handshakeTask = null })
  return handshakeTask
}

async function call(ac, params = {}, options = {}) {
  const method = options.method || 'GET'
  const ttl = options.cache || 0
  const cacheKey = method === 'GET' ? buildUrl(ac, params) : ''

  if (ac === 'logout') {
    document.cookie = `sea_member_logout_pending=1; Max-Age=31536000; path=/; SameSite=Lax${location.protocol === 'https:' ? '; Secure' : ''}`
  }
  if (ttl && cache.has(cacheKey)) {
    const entry = cache.get(cacheKey)
    if (entry.expire > Date.now()) return entry.data
    cache.delete(cacheKey)
  }

  await ensureToken()
  let lastError = null
  for (let attempt = 0; attempt < 2; attempt += 1) {
    const headers = { 'X-App-Client': CLIENT, 'X-App-Token': token }
    let body
    if (method === 'POST') {
      body = new URLSearchParams()
      Object.entries(params).forEach(([key, value]) => {
        if (value !== undefined && value !== null) body.append(key, value)
      })
      body = body.toString()
      const ts = Math.floor(Date.now() / 1000)
      const random = nonce()
      headers['Content-Type'] = 'application/x-www-form-urlencoded;charset=UTF-8'
      headers['X-App-Ts'] = String(ts)
      headers['X-App-Nonce'] = random
      headers['X-App-Sign'] = hexToBase64Url(sha256.hmac(token, `${ts}|${random}|${ac}|${sha256(body)}`))
    }
    let response
    try {
      response = await fetch(buildUrl(ac, method === 'GET' ? params : null), {
        method, headers, body, credentials: 'same-origin'
      })
    } catch (error) {
      throw new AppError('网络连接异常，请稍后重试', -1)
    }
    const json = await response.json().catch(() => null)
    if (!json) throw new AppError('数据服务返回异常', response.status)
    if (json.code === 200) {
      if (ttl) cache.set(cacheKey, { data: json.data, expire: Date.now() + ttl * 1000 })
      return json.data
    }
    if (json.code === 401 && attempt === 0) {
      await ensureToken(true)
      continue
    }
    if (json.code === 2001) throw new AuthError(json.msg)
    throw new AppError(json.msg || '请求失败', json.code, json.data)
  }
  throw lastError || new AppError('授权校验失败，请刷新重试', 401)
}

export const apiGet = (ac, params, options = {}) => call(ac, params, { ...options, method: 'GET' })
export const apiPost = (ac, params) => call(ac, params, { method: 'POST' })

// 纯字母关键词使用 TV 自己的只读拼音适配接口，不改变 CMS json.php。
export function isPinyinKeyword(keyword) {
  const value = String(keyword || '').trim().toLowerCase()
  return /^[a-z][a-z0-9 ]*$/.test(value) && /[a-z]/.test(value)
}

export function normalizePinyinKeyword(keyword) {
  return String(keyword || '').trim().toLowerCase().replace(/\s+/g, '')
}

export async function pinyinSearch({ keyword, page = 1, pagesize = 30 }) {
  const endpoint = import.meta.env.DEV ? '/search.php' : './search.php'
  const url = new URL(endpoint, document.baseURI)
  url.searchParams.set('keyword', keyword)
  url.searchParams.set('page', String(page))
  url.searchParams.set('pagesize', String(pagesize))
  let response
  try {
    response = await fetch(url.toString(), { credentials: 'same-origin' })
  } catch (error) {
    throw new AppError('拼音搜索连接失败，请检查网络后重试', -1)
  }
  const json = await response.json().catch(() => null)
  if (!json) throw new AppError('拼音搜索服务返回异常', response.status)
  if (json.code !== 200) throw new AppError(json.msg || '拼音搜索失败', json.code)
  return json.data
}
export const clearApiCache = () => cache.clear()
export const getBootInfo = () => bootInfo

export function siteRootUrl() {
  return new URL(siteBaseUrl(), window.location.origin).toString()
}

function siteBaseUrl() {
  // TV 固定部署在 /app/tv/，从当前文档推导站点根目录，兼容子目录部署。
  const marker = '/app/tv/'
  const pathname = window.location.pathname
  const index = pathname.indexOf(marker)
  if (index >= 0) return pathname.slice(0, index + 1)
  const parts = pathname.split('/').filter(Boolean)
  parts.pop()
  return `${window.location.origin}/${parts.join('/')}${parts.length ? '/' : ''}`
}

export function resolveAsset(path) {
  if (!path) return ''
  let value = String(path).trim()
  if (!value) return ''
  if (value.startsWith('data:') || value.startsWith('blob:')) return value
  if (value.startsWith('//')) value = `${window.location.protocol}${value}`
  if (/^http:\/\//i.test(value) && window.location.protocol === 'https:') value = value.replace(/^http:\/\//i, 'https://')
  if (/^https?:\/\//i.test(value)) return value
  const base = siteBaseUrl()
  if (value.startsWith('/')) return `${window.location.origin}${value}`
  if (value.startsWith('./')) value = value.slice(2)
  return new URL(value, `${window.location.origin}${base}`).toString()
}

export function originalAsset(path) {
  return resolveAsset(path)
}

export function proxyImageUrl(value) {
  const source = resolveAsset(value)
  if (!/^https?:\/\//i.test(source)) return source
  const endpoint = import.meta.env.DEV ? '/app/tv/image.php' : new URL('./image.php', document.baseURI).toString()
  const url = new URL(endpoint, document.baseURI)
  url.searchParams.set('url', source)
  url.searchParams.set('fallback', '1')
  url.searchParams.set('v', '2')
  return url.toString()
}

export function decodeText(value) {
  if (value === undefined || value === null) return ''
  const textarea = document.createElement('textarea')
  textarea.innerHTML = String(value)
  return textarea.value
}

export function stripHtml(value) {
  let text = String(value || '')
  // 采集内容可能经过一次或两次 HTML 实体编码，先解码再移除标签。
  for (let i = 0; i < 2; i += 1) {
    text = decodeText(text)
    text = text.replace(/<[^>]*>/g, ' ')
  }
  return decodeText(text).replace(/\s+/g, ' ').trim()
}

let categoryNames = new Map()
export function setCategoryNames(types) {
  const map = new Map()
  const walk = (items, parent) => {
    items.forEach((item) => {
      map.set(Number(item.id), item.name)
      if (parent) map.set(`parent:${item.id}`, parent.name)
      if (item.children?.length) walk(item.children, item)
    })
  }
  walk(types || [], null)
  categoryNames = map
}

export function categoryName(id) {
  return categoryNames.get(Number(id)) || ''
}

export function normalizeVideo(raw = {}) {
  const id = Number(raw.id ?? raw.v_id ?? raw.vid ?? 0)
  const typeId = Number(raw.type_id ?? raw.tid ?? 0)
  const note = decodeText(raw.note || raw.v_note || '')
  const scoreValue = Number(raw.score ?? raw.v_score ?? 0)
  const score = Number.isFinite(scoreValue) ? Math.min(10, Math.max(0, scoreValue)) : 0
  const video = {
    id,
    typeId,
    title: decodeText(raw.name || raw.v_name || raw.title || '未命名影片'),
    pic: resolveAsset(raw.pic || raw.v_pic || raw.spic || raw.v_spic || ''),
    originalPic: originalAsset(raw.pic || raw.v_pic || raw.spic || raw.v_spic || ''),
    note,
    score,
    scoreNum: Number(raw.scorenum ?? raw.v_scorenum ?? 0),
    year: decodeText(raw.year || raw.v_publishyear || ''),
    area: decodeText(raw.area || raw.v_publisharea || ''),
    lang: decodeText(raw.lang || raw.v_lang || ''),
    actor: decodeText(raw.actor || raw.v_actor || ''),
    director: decodeText(raw.director || raw.v_director || ''),
    description: stripHtml(raw.description || raw.v_content || raw.body || raw.content || ''),
    hit: Number(raw.hit ?? raw.v_hit ?? 0),
    addtime: Number(raw.addtime ?? raw.v_addtime ?? 0),
    state: Number(raw.state ?? raw.v_state ?? 0),
    money: Number(raw.money ?? raw.v_money ?? 0),
    playdata: raw.playdata || raw.v_playdata || '',
    raw
  }
  // 分类配置可能晚于列表返回，使用 getter 在渲染时读取最新分类名称。
  Object.defineProperty(video, 'typeName', {
    enumerable: true,
    configurable: true,
    get: () => decodeText(raw.typename || raw.type_name || categoryName(typeId))
  })
  Object.defineProperty(video, 'parentTypeName', {
    enumerable: true,
    configurable: true,
    get: () => categoryNames.get(`parent:${typeId}`) || ''
  })
  return video
}

export function formatHeat(value) {
  const number = Number(value || 0)
  return number > 9999 ? `${(number / 10000).toFixed(1)}万` : String(number)
}

export function formatTime(seconds) {
  if (!Number.isFinite(seconds) || seconds < 0) return '00:00'
  const total = Math.floor(seconds)
  const hours = Math.floor(total / 3600)
  const minutes = Math.floor((total % 3600) / 60)
  const secs = total % 60
  const mm = String(minutes).padStart(2, '0')
  const ss = String(secs).padStart(2, '0')
  return hours ? `${String(hours).padStart(2, '0')}:${mm}:${ss}` : `${mm}:${ss}`
}

export function formatEpisodeName(name, index) {
  const text = decodeText(name || '').trim()
  return text || `第${index + 1}集`
}

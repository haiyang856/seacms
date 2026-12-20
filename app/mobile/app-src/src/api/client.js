import sha256 from 'js-sha256'

const CONFIG = window.__APP_CONFIG__ || {}
const API = CONFIG.api || '../../include/json.php'

let token = ''
let tokenExpire = 0
let boot = null
let handshakeTask = null
const cache = new Map()

export class AuthError extends Error {
  constructor(message) {
    super(message || '请先登录')
    this.name = 'AuthError'
    this.code = 2001
  }
}

export class AppError extends Error {
  constructor(message, code) {
    super(message || '请求失败')
    this.name = 'AppError'
    this.code = code || 0
  }
}

function buildUrl(ac, params) {
  const url = new URL(API, document.baseURI)
  url.searchParams.set('ac', ac)
  Object.entries(params || {}).forEach(([key, value]) => {
    if (value === undefined || value === null || value === '') return
    url.searchParams.set(key, value)
  })
  return url.toString()
}

function randomNonce() {
  return Math.random().toString(36).slice(2) + Date.now().toString(36)
}

function hexToBase64Url(hex) {
  let bin = ''
  for (let i = 0; i < hex.length; i += 2) {
    bin += String.fromCharCode(parseInt(hex.substr(i, 2), 16))
  }
  return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '')
}

export function ensureToken(force = false) {
  if (!force && token && Date.now() < tokenExpire - 60000) {
    return Promise.resolve(token)
  }
  if (handshakeTask) return handshakeTask
  handshakeTask = fetch(buildUrl('auth'), {
    credentials: 'same-origin',
    headers: { 'X-App-Client': 'h5/1.0' }
  })
    .then((res) => res.json())
    .then((json) => {
      if (!json || json.code !== 200 || !json.data || !json.data.token) {
        token = ''
        throw new AppError((json && json.msg) || '授权服务不可用', json && json.code)
      }
      token = json.data.token
      tokenExpire = Date.now() + (json.data.expires_in || 7200) * 1000
      boot = json.data
      return token
    })
    .catch((err) => {
      token = ''
      if (err instanceof AppError) throw err
      throw new AppError('网络连接失败，请稍后重试', -1)
    })
    .finally(() => {
      handshakeTask = null
    })
  return handshakeTask
}

export function getBootInfo() {
  return boot
}

async function call(ac, params, options = {}) {
  const method = options.method || 'GET'
  const cacheTtl = options.cache || 0
  const cacheKey = method === 'GET' ? buildUrl(ac, params) : ''

  if (ac === 'logout') {
    // 即使断网，下次连上服务器也先撤销长期设备令牌，避免退出后又被自动登录。
    document.cookie = `sea_member_logout_pending=1; Max-Age=31536000; path=/; SameSite=Lax${location.protocol === 'https:' ? '; Secure' : ''}`
    window.dispatchEvent(new Event('sea:member-logout'))
  }

  if (cacheTtl && cacheKey && cache.has(cacheKey)) {
    const hit = cache.get(cacheKey)
    if (hit.expire > Date.now()) return hit.data
    cache.delete(cacheKey)
  }

  await ensureToken()
  if (options.signal && options.signal.aborted) throw new DOMException('Aborted', 'AbortError')

  for (let attempt = 0; attempt < 2; attempt += 1) {
    const url = buildUrl(ac, method === 'GET' ? params : null)
    const headers = {
      'X-App-Client': 'h5/1.0',
      'X-App-Token': token
    }
    let body

    if (method !== 'GET') {
      const form = new URLSearchParams()
      Object.entries(params || {}).forEach(([key, value]) => {
        if (value === undefined || value === null) return
        form.append(key, value)
      })
      body = form.toString()
      const ts = Math.floor(Date.now() / 1000)
      const nonce = randomNonce()
      headers['Content-Type'] = 'application/x-www-form-urlencoded;charset=UTF-8'
      headers['X-App-Ts'] = String(ts)
      headers['X-App-Nonce'] = nonce
      headers['X-App-Sign'] = hexToBase64Url(
        sha256.hmac(token, `${ts}|${nonce}|${ac}|${sha256(body)}`)
      )
    }

    let res
    try {
      res = await fetch(url, { method, headers, body, credentials: 'same-origin', signal: options.signal })
    } catch (err) {
      if (err && err.name === 'AbortError') throw err
      throw new AppError('网络异常，请稍后重试', -1)
    }

    const json = await res.json().catch(() => null)
    if (!json) {
      throw new AppError('接口返回异常', res.status)
    }
    if (json.code === 200) {
      if (cacheTtl) {
        cache.set(cacheKey, { data: json.data, expire: Date.now() + cacheTtl * 1000 })
      }
      return json.data
    }
    if (json.code === 401 && attempt === 0) {
      await ensureToken(true)
      continue
    }
    if (json.code === 2001) {
      throw new AuthError(json.msg)
    }
    if (json.code === 503 && json.data && json.data.api_status === 'disabled') {
      throw new AppError('接口服务已关闭', 503)
    }
    throw new AppError(json.msg, json.code)
  }

  throw new AppError('授权校验失败，请刷新重试', 401)
}

export function apiGet(ac, params, options = {}) {
  return call(ac, params, { ...options, method: 'GET' })
}

export function apiPost(ac, params) {
  return call(ac, params, { method: 'POST' })
}

export function clearApiCache() {
  cache.clear()
}

function siteRootUrl() {
  // 手机端默认位于 /app/mobile/，据此兼容站点部署在子目录的情况。
  const marker = '/app/mobile/'
  const pathname = window.location.pathname
  const index = pathname.indexOf(marker)
  if (index >= 0) return `${window.location.origin}${pathname.slice(0, index + 1)}`
  return new URL('../../', document.baseURI).toString()
}

export function resolveAsset(path) {
  if (!path) return ''
  let value = String(path).trim()
  if (!value) return ''
  if (value.startsWith('data:') || value.startsWith('blob:')) return value
  if (value.startsWith('//')) value = `${window.location.protocol}${value}`
  if (/^https?:\/\//i.test(value)) return value
  // 以 / 开头的地址遵循 Web 根目录；uploads/... 等相对地址按 CMS 根目录解析。
  if (value.startsWith('/')) return new URL(value, window.location.origin).toString()
  return new URL(value.replace(/^\.\//, ''), siteRootUrl()).toString()
}

export function proxyImageUrl(path) {
  const source = resolveAsset(path)
  let parsed
  try {
    parsed = new URL(source)
  } catch (err) {
    return source
  }
  if (!/^https?:$/i.test(parsed.protocol) || parsed.origin === window.location.origin) return source
  const endpoint = new URL('app/tv/image.php', siteRootUrl())
  endpoint.searchParams.set('url', source)
  endpoint.searchParams.set('fallback', '1')
  endpoint.searchParams.set('v', '2')
  return endpoint.toString()
}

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

  if (cacheTtl && cacheKey && cache.has(cacheKey)) {
    const hit = cache.get(cacheKey)
    if (hit.expire > Date.now()) return hit.data
    cache.delete(cacheKey)
  }

  await ensureToken()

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
      res = await fetch(url, { method, headers, body, credentials: 'same-origin' })
    } catch (err) {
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

export function resolveAsset(path) {
  if (!path) return ''
  if (/^https?:\/\//i.test(path)) return path
  if (path.startsWith('//')) return `https:${path}`
  if (path.startsWith('/')) return path
  return `/${path.replace(/^\.\//, '')}`
}

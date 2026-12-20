const DB_NAME = 'seacms-tv-image-cache'
const DB_VERSION = 1
const META_STORE = 'meta'
const BLOB_STORE = 'blobs'
const DEFAULT_LIMIT = 500 * 1024 * 1024
const MAX_IMAGE_BYTES = 12 * 1024 * 1024
const TOUCH_INTERVAL = 24 * 60 * 60 * 1000

let dbPromise = null
let limitBytes = DEFAULT_LIMIT
let usageBytes = null
let cleanupTimer = 0
let cleanupPromise = null
let cacheEpoch = 0
const pending = new Map()
const listeners = new Set()
// 内存副本：返回列表页时可直接同步生成本地图片地址，无需再读 IndexedDB 或回源。
const memoryBlobs = new Map()
const memoryUrls = new Map()
const MEMORY_LIMIT = 180

function rememberBlob(key, blob) {
  if (!key || !blob) return
  if (memoryBlobs.has(key)) memoryBlobs.delete(key)
  memoryBlobs.set(key, blob)
  while (memoryBlobs.size > MEMORY_LIMIT) memoryBlobs.delete(memoryBlobs.keys().next().value)
}

export function getMemoryImage(key) {
  if (!key) return null
  return memoryBlobs.get(key) || null
}

export function rememberImageUrl(key, url) {
  if (!key || !url) return
  const previous = memoryUrls.get(key)
  if (previous === url) return
  if (previous) {
    memoryUrls.delete(key)
    try { URL.revokeObjectURL(previous) } catch (error) { /* ignore */ }
  }
  memoryUrls.set(key, url)
  while (memoryUrls.size > MEMORY_LIMIT) {
    const [oldKey, oldUrl] = memoryUrls.entries().next().value
    memoryUrls.delete(oldKey)
    try { URL.revokeObjectURL(oldUrl) } catch (error) { /* ignore */ }
  }
}

// 直接给出可用的本地图片地址：优先复用已创建的 blob 地址，其次用内存副本现建。
export function imageUrlFor(key) {
  if (!key) return ''
  const known = memoryUrls.get(key)
  if (known) return known
  const blob = memoryBlobs.get(key)
  return blob ? imageUrlFromBlob(key, blob) : ''
}

export function imageUrlFromBlob(key, blob) {
  if (!key || !blob) return ''
  let url = ''
  try { url = URL.createObjectURL(blob) } catch (error) { return '' }
  rememberImageUrl(key, url)
  return url
}

export function forgetMemoryImage(key) {
  if (!key) return
  memoryBlobs.delete(key)
  const url = memoryUrls.get(key)
  if (url) {
    memoryUrls.delete(key)
    try { URL.revokeObjectURL(url) } catch (error) { /* ignore */ }
  }
}

function supported() {
  return typeof window !== 'undefined' && 'indexedDB' in window && 'IDBKeyRange' in window
}

function openDatabase() {
  if (!supported()) return Promise.resolve(null)
  if (dbPromise) return dbPromise
  dbPromise = new Promise((resolve) => {
    const request = indexedDB.open(DB_NAME, DB_VERSION)
    request.onupgradeneeded = () => {
      const db = request.result
      if (!db.objectStoreNames.contains(META_STORE)) {
        const meta = db.createObjectStore(META_STORE, { keyPath: 'key' })
        meta.createIndex('lastUsed', 'lastUsed')
      }
      if (!db.objectStoreNames.contains(BLOB_STORE)) db.createObjectStore(BLOB_STORE, { keyPath: 'key' })
    }
    request.onsuccess = () => resolve(request.result)
    request.onerror = () => resolve(null)
    request.onblocked = () => resolve(null)
  })
  return dbPromise
}

function transactionDone(transaction) {
  return new Promise((resolve) => {
    transaction.oncomplete = () => resolve(true)
    transaction.onerror = () => resolve(false)
    transaction.onabort = () => resolve(false)
  })
}

function notify() {
  listeners.forEach((listener) => {
    try { listener(usageBytes) } catch (error) { /* ignore */ }
  })
}

function bytes(value) {
  const number = Number(value)
  return Number.isFinite(number) && number > 0 ? number : 0
}

export function formatImageCacheSize(value) {
  const size = bytes(value)
  if (size <= 0) return '0 MB'
  if (size < 1024 * 1024) return `${Math.max(1, Math.round(size / 1024))} KB`
  if (size < 1024 * 1024 * 1024) return `${(size / 1024 / 1024).toFixed(size < 10 * 1024 * 1024 ? 1 : 0)} MB`
  return `${(size / 1024 / 1024 / 1024).toFixed(2)} GB`
}

export function isImageCacheSupported() {
  return supported()
}

export function subscribeImageCache(listener) {
  listeners.add(listener)
  if (usageBytes !== null) listener(usageBytes)
  return () => listeners.delete(listener)
}

export async function refreshImageCacheUsage() {
  const db = await openDatabase()
  if (!db) return 0
  const value = await new Promise((resolve) => {
    const request = db.transaction(META_STORE, 'readonly').objectStore(META_STORE).getAll()
    request.onsuccess = () => resolve((request.result || []).reduce((sum, item) => sum + bytes(item.size), 0))
    request.onerror = () => resolve(usageBytes || 0)
  })
  usageBytes = value
  notify()
  return value
}

export function configureImageCache(megabytes) {
  const mb = Number(megabytes)
  limitBytes = Number.isFinite(mb) && mb >= 0 ? Math.floor(mb) * 1024 * 1024 : DEFAULT_LIMIT
  if (limitBytes === 0) clearImageCache()
  else scheduleCleanup(0)
}

export async function getCachedImage(key) {
  if (!key || limitBytes <= 0) return null
  const db = await openDatabase()
  if (!db) return null
  const meta = await new Promise((resolve) => {
    const request = db.transaction(META_STORE, 'readonly').objectStore(META_STORE).get(key)
    request.onsuccess = () => resolve(request.result || null)
    request.onerror = () => resolve(null)
  })
  if (!meta) return null
  const blob = await new Promise((resolve) => {
    const request = db.transaction(BLOB_STORE, 'readonly').objectStore(BLOB_STORE).get(key)
    request.onsuccess = () => resolve(request.result?.blob || null)
    request.onerror = () => resolve(null)
  })
  if (!blob) {
    deleteImage(key).catch(() => {})
    return null
  }
  rememberBlob(key, blob)
  const now = Date.now()
  if (!meta.lastUsed || now - meta.lastUsed > TOUCH_INTERVAL) {
    const tx = db.transaction(META_STORE, 'readwrite')
    tx.objectStore(META_STORE).put({ ...meta, lastUsed: now })
    transactionDone(tx).catch(() => {})
  }
  return blob
}

async function removeKeys(db, keys) {
  if (!keys.length) return
  const tx = db.transaction([META_STORE, BLOB_STORE], 'readwrite')
  const metaStore = tx.objectStore(META_STORE)
  const blobStore = tx.objectStore(BLOB_STORE)
  keys.forEach((item) => {
    const key = typeof item === 'string' ? item : item.key
    metaStore.delete(key)
    blobStore.delete(key)
  })
  const ok = await transactionDone(tx)
  if (ok && usageBytes !== null) usageBytes = Math.max(0, usageBytes - keys.reduce((sum, item) => sum + bytes(typeof item === 'string' ? 0 : item.size), 0))
  if (ok) notify()
}

export async function deleteImage(key) {
  const db = await openDatabase()
  if (!db) return
  const meta = await new Promise((resolve) => {
    const request = db.transaction(META_STORE, 'readonly').objectStore(META_STORE).get(key)
    request.onsuccess = () => resolve(request.result || null)
    request.onerror = () => resolve(null)
  })
  await removeKeys(db, [{ key, size: meta?.size || 0 }])
}

export async function clearImageCache() {
  cacheEpoch += 1
  pending.clear()
  memoryBlobs.clear()
  memoryUrls.forEach((url) => { try { URL.revokeObjectURL(url) } catch (error) { /* ignore */ } })
  memoryUrls.clear()
  window.clearTimeout(cleanupTimer)
  cleanupTimer = 0
  const db = await openDatabase()
  if (!db) return
  const tx = db.transaction([META_STORE, BLOB_STORE], 'readwrite')
  tx.objectStore(META_STORE).clear()
  tx.objectStore(BLOB_STORE).clear()
  const ok = await transactionDone(tx)
  if (ok) {
    usageBytes = 0
    notify()
  }
}

async function putImage(key, blob) {
  const db = await openDatabase()
  if (!db || limitBytes <= 0 || !blob) return false
  if (blob.size > MAX_IMAGE_BYTES || blob.size > limitBytes * 0.5) return false
  const now = Date.now()
  const old = await new Promise((resolve) => {
    const request = db.transaction(META_STORE, 'readonly').objectStore(META_STORE).get(key)
    request.onsuccess = () => resolve(request.result || null)
    request.onerror = () => resolve(null)
  })
  const meta = { key, size: blob.size, type: blob.type || '', storedAt: now, lastUsed: now }
  const tx = db.transaction([META_STORE, BLOB_STORE], 'readwrite')
  tx.objectStore(META_STORE).put(meta)
  tx.objectStore(BLOB_STORE).put({ key, blob })
  const ok = await transactionDone(tx)
  if (ok) {
    rememberBlob(key, blob)
    if (usageBytes === null) await refreshImageCacheUsage()
    else usageBytes = Math.max(0, usageBytes - bytes(old?.size) + blob.size)
    notify()
    scheduleCleanup(400)
  }
  return ok
}

function scheduleCleanup(delay = 500) {
  if (cleanupTimer) window.clearTimeout(cleanupTimer)
  cleanupTimer = window.setTimeout(() => {
    cleanupTimer = 0
    cleanupImageCache().catch(() => {})
  }, delay)
}

export async function cleanupImageCache() {
  if (cleanupPromise) return cleanupPromise
  cleanupPromise = (async () => {
    const db = await openDatabase()
    if (!db) return
    const items = await new Promise((resolve) => {
      const request = db.transaction(META_STORE, 'readonly').objectStore(META_STORE).getAll()
      request.onsuccess = () => resolve(request.result || [])
      request.onerror = () => resolve([])
    })
    let total = items.reduce((sum, item) => sum + bytes(item.size), 0)
    usageBytes = total
    if (total <= limitBytes) { notify(); return }
    items.sort((a, b) => (a.lastUsed || a.storedAt || 0) - (b.lastUsed || b.storedAt || 0))
    const removed = []
    for (const item of items) {
      if (total <= limitBytes) break
      removed.push(item)
      total -= bytes(item.size)
    }
    await removeKeys(db, removed)
    usageBytes = total
    notify()
  })().finally(() => { cleanupPromise = null })
  return cleanupPromise
}

async function fetchBlob(url) {
  const sameOrigin = new URL(url, window.location.href).origin === window.location.origin
  const controller = typeof AbortController === 'function' ? new AbortController() : null
  const timer = controller ? window.setTimeout(() => controller.abort(), 15000) : 0
  try {
    const response = await fetch(url, {
      method: 'GET',
      credentials: sameOrigin ? 'same-origin' : 'omit',
      referrerPolicy: 'no-referrer',
      cache: 'default',
      signal: controller?.signal
    })
    if (!response.ok) throw new Error('image download failed')
    const blob = await response.blob()
    if (!blob || !blob.type.startsWith('image/') || blob.size <= 0 || blob.size > MAX_IMAGE_BYTES) throw new Error('invalid image')
    return blob
  } finally {
    if (timer) window.clearTimeout(timer)
  }
}

function isProxyUrl(url) {
  try {
    const parsed = new URL(url, window.location.href)
    return /\/app\/tv\/image\.php$/i.test(parsed.pathname) && parsed.searchParams.has('url')
  } catch (error) {
    return false
  }
}

// <img> 首次显示成功后在后台保存副本；跨域读取失败时改走同源图片代理。
export function cacheImageAfterLoad(key, source, proxyUrl) {
  if (!key || !/^https?:\/\//i.test(source) || limitBytes <= 0) return Promise.resolve(false)
  if (pending.has(key)) return pending.get(key)
  const epoch = cacheEpoch
  const task = (async () => {
    let blob = null
    try { blob = await fetchBlob(source) } catch (error) { /* try proxy below */ }
    if (!blob && proxyUrl && !isProxyUrl(source)) {
      try { blob = await fetchBlob(proxyUrl) } catch (error) { /* 下次浏览再试 */ }
    }
    if (!blob || epoch !== cacheEpoch || limitBytes <= 0) return false
    return putImage(key, blob)
  })().catch(() => false).finally(() => pending.delete(key))
  pending.set(key, task)
  return task
}

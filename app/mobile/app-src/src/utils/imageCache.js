const DB_NAME = 'seacms-mobile-cache'
const DB_VERSION = 1
const META_STORE = 'meta'
const BLOB_STORE = 'blobs'
export const DEFAULT_IMAGE_CACHE_LIMIT = 1024 * 1024 * 1024
const MAX_ITEM_BYTES = 12 * 1024 * 1024
const TOUCH_INTERVAL = 24 * 60 * 60 * 1000

let dbPromise = null
let usageBytes = null
let staticBytes = 0
let cleanupTimer = 0
let cleanupPromise = null
let cacheEpoch = 0
const pending = new Map()
const listeners = new Set()

function idbSupported() {
  return typeof window !== 'undefined' && 'indexedDB' in window && 'IDBKeyRange' in window
}

export function isCacheSupported() {
  return idbSupported() || (typeof window !== 'undefined' && 'caches' in window)
}

function openDatabase() {
  if (!idbSupported()) return Promise.resolve(null)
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
  const total = Math.max(0, Number(usageBytes) || 0) + Math.max(0, staticBytes)
  listeners.forEach((listener) => listener(total))
}

export function formatCacheSize(value) {
  const size = Math.max(0, Number(value) || 0)
  if (size >= 1024 * 1024 * 1024) return `${(size / 1024 / 1024 / 1024).toFixed(size >= 10 * 1024 ** 3 ? 0 : 1)} GB`
  if (size >= 1024 * 1024) return `${Math.round(size / 1024 / 1024)} MB`
  if (size >= 1024) return `${Math.round(size / 1024)} KB`
  return `${size} B`
}

export function subscribeCacheUsage(listener) {
  listeners.add(listener)
  if (usageBytes !== null) listener((usageBytes || 0) + staticBytes)
  return () => listeners.delete(listener)
}

export async function getCachedImage(key) {
  if (!key) return null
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
    deleteCachedImage(key).catch(() => {})
    return null
  }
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
    metaStore.delete(item.key)
    blobStore.delete(item.key)
  })
  const ok = await transactionDone(tx)
  if (ok && usageBytes !== null) {
    usageBytes = Math.max(0, usageBytes - keys.reduce((sum, item) => sum + item.size, 0))
  }
  if (ok) notify()
}

export async function deleteCachedImage(key) {
  const db = await openDatabase()
  if (!db) return
  const meta = await new Promise((resolve) => {
    const request = db.transaction(META_STORE, 'readonly').objectStore(META_STORE).get(key)
    request.onsuccess = () => resolve(request.result || null)
    request.onerror = () => resolve(null)
  })
  await removeKeys(db, [{ key, size: Number(meta?.size) || 0 }])
}

async function readStaticCacheBytes() {
  if (!('caches' in window)) return 0
  let total = 0
  try {
    const names = (await caches.keys()).filter((name) => name.startsWith('mujing-mobile-'))
    for (const name of names) {
      const cache = await caches.open(name)
      const requests = await cache.keys()
      for (const request of requests) {
        const response = await cache.match(request)
        if (!response) continue
        try {
          const blob = await response.blob()
          total += blob.size || 0
        } catch (err) {
          // 跨域 opaque 响应无法读取大小时不计入统计。
        }
      }
    }
  } catch (err) {
    return staticBytes
  }
  return total
}

export async function refreshCacheUsage() {
  staticBytes = await readStaticCacheBytes()
  const db = await openDatabase()
  if (!db) {
    usageBytes = 0
    notify()
    return staticBytes
  }
  const value = await new Promise((resolve) => {
    const request = db.transaction(META_STORE, 'readonly').objectStore(META_STORE).getAll()
    request.onsuccess = () => resolve((request.result || []).reduce((sum, item) => sum + (Number(item.size) || 0), 0))
    request.onerror = () => resolve(usageBytes || 0)
  })
  usageBytes = value
  notify()
  return value + staticBytes
}

function scheduleCleanup(delay = 600) {
  window.clearTimeout(cleanupTimer)
  cleanupTimer = window.setTimeout(() => {
    cleanupTimer = 0
    cleanupCache().catch(() => {})
  }, delay)
}

export async function cleanupCache() {
  if (cleanupPromise) return cleanupPromise
  cleanupPromise = (async () => {
    const db = await openDatabase()
    if (!db) return
    const items = await new Promise((resolve) => {
      const request = db.transaction(META_STORE, 'readonly').objectStore(META_STORE).getAll()
      request.onsuccess = () => resolve(request.result || [])
      request.onerror = () => resolve([])
    })
    let total = items.reduce((sum, item) => sum + (Number(item.size) || 0), 0)
    usageBytes = total
    if (total <= DEFAULT_IMAGE_CACHE_LIMIT) {
      notify()
      return
    }
    items.sort((a, b) => (Number(a.lastUsed) || Number(a.storedAt) || 0) - (Number(b.lastUsed) || Number(b.storedAt) || 0))
    const removed = []
    for (const item of items) {
      if (total <= DEFAULT_IMAGE_CACHE_LIMIT) break
      const size = Number(item.size) || 0
      removed.push({ key: item.key, size })
      total -= size
    }
    await removeKeys(db, removed)
    usageBytes = total
    notify()
  })().finally(() => {
    cleanupPromise = null
  })
  return cleanupPromise
}

async function putImage(key, blob) {
  const db = await openDatabase()
  if (!db || !blob || blob.size <= 0 || blob.size > MAX_ITEM_BYTES) return false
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
    if (usageBytes === null) usageBytes = await refreshImageOnlyUsage()
    else usageBytes = Math.max(0, usageBytes - (Number(old?.size) || 0) + blob.size)
    notify()
    scheduleCleanup()
  }
  return ok
}

async function refreshImageOnlyUsage() {
  const db = await openDatabase()
  if (!db) return 0
  return new Promise((resolve) => {
    const request = db.transaction(META_STORE, 'readonly').objectStore(META_STORE).getAll()
    request.onsuccess = () => resolve((request.result || []).reduce((sum, item) => sum + (Number(item.size) || 0), 0))
    request.onerror = () => resolve(0)
  })
}

async function fetchBlob(url, sameOrigin) {
  const controller = typeof AbortController === 'function' ? new AbortController() : null
  const timer = controller ? window.setTimeout(() => controller.abort(), 30000) : 0
  try {
    const response = await fetch(url, {
      method: 'GET',
      credentials: sameOrigin ? 'same-origin' : 'omit',
      referrerPolicy: 'no-referrer',
      cache: 'default',
      signal: controller?.signal
    })
    if (!response.ok) throw new Error('cache download failed')
    const blob = await response.blob()
    if (!blob || !blob.type.startsWith('image/') || blob.size <= 0 || blob.size > MAX_ITEM_BYTES) {
      throw new Error('invalid image')
    }
    return blob
  } finally {
    if (timer) window.clearTimeout(timer)
  }
}

// 图片显示成功后保存可读副本；跨域直连无法读取时改走同源代理。
export function cacheImageAfterLoad(key, source, proxyUrl) {
  if (!key || !/^https?:/i.test(source) || pending.has(key)) return Promise.resolve(false)
  const epoch = cacheEpoch
  const task = (async () => {
    let blob = null
    const sameOrigin = (() => {
      try {
        return new URL(source, window.location.href).origin === window.location.origin
      } catch (err) {
        return false
      }
    })()
    try {
      blob = await fetchBlob(source, sameOrigin)
    } catch (err) {
      if (proxyUrl && proxyUrl !== source) {
        try {
          blob = await fetchBlob(proxyUrl, true)
        } catch (proxyError) {
          blob = null
        }
      }
    }
    if (!blob || epoch !== cacheEpoch) return false
    return putImage(key, blob)
  })().catch(() => false).finally(() => pending.delete(key))
  pending.set(key, task)
  return task
}

export async function clearAppCache() {
  cacheEpoch += 1
  pending.clear()
  window.clearTimeout(cleanupTimer)
  cleanupTimer = 0
  const db = await openDatabase()
  if (db) {
    await new Promise((resolve) => {
      const tx = db.transaction([META_STORE, BLOB_STORE], 'readwrite')
      tx.objectStore(META_STORE).clear()
      tx.objectStore(BLOB_STORE).clear()
      tx.oncomplete = resolve
      tx.onerror = resolve
      tx.onabort = resolve
    })
  }
  if ('caches' in window) {
    const names = (await caches.keys()).filter((name) => name.startsWith('mujing-mobile-'))
    await Promise.all(names.map((name) => caches.delete(name)))
  }
  usageBytes = 0
  staticBytes = 0
  notify()
}

const CACHE = 'mujing-mobile-mxwb39yb'
const PRECACHE = ['./', './index.html', './manifest.json', './icons/icon-192.png', './icons/icon-512.png']

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches
      .open(CACHE)
      .then((cache) => cache.addAll(PRECACHE))
      .then(() => self.skipWaiting())
      .catch(() => self.skipWaiting())
  )
})

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches
      .keys()
      .then((keys) => Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key))))
      .then(() => self.clients.claim())
  )
})

self.addEventListener('fetch', (event) => {
  const request = event.request
  if (request.method !== 'GET') return

  const url = new URL(request.url)
  if (url.origin !== self.location.origin) return

  // 接口与运行时配置始终走网络，避免缓存授权令牌与接口地址
  if (url.pathname.indexOf('json.php') !== -1 || url.pathname.endsWith('/config.js')) return

  if (request.mode === 'navigate') {
    // 入口始终优先获取最新 HTML，避免旧 index.html 长期引用已清理的旧哈希资源。
    event.respondWith(fetch(request, { cache: 'no-cache' }).catch(() => caches.match('./index.html')))
    return
  }

  if (
    url.pathname.indexOf('/assets/') !== -1 ||
    url.pathname.indexOf('/icons/') !== -1 ||
    url.pathname.endsWith('/manifest.json')
  ) {
    event.respondWith(
      caches.match(request).then(
        (hit) =>
          hit ||
          fetch(request).then((response) => {
            const copy = response.clone()
            caches.open(CACHE).then((cache) => cache.put(request, copy))
            return response
          })
      )
    )
  }
})

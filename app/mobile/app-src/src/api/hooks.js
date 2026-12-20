import { useCallback, useEffect, useRef, useState } from 'react'
import { apiGet } from '../api/client'

export function useRemote(loader, deps = [], initial = null) {
  const loaderRef = useRef(loader)
  loaderRef.current = loader
  const [state, setState] = useState({ data: initial, loading: true, error: null })
  const [tick, setTick] = useState(0)

  useEffect(() => {
    const onLogout = () => {
      setState((prev) => ({
        ...prev,
        data: prev.data && Object.prototype.hasOwnProperty.call(prev.data, 'login') ? { ...prev.data, login: false } : prev.data,
        loading: false,
        error: null
      }))
    }
    window.addEventListener('sea:member-logout', onLogout)
    return () => window.removeEventListener('sea:member-logout', onLogout)
  }, [])

  useEffect(() => {
    let alive = true
    setState((prev) => ({ ...prev, loading: true, error: null }))
    loaderRef.current()
      .then((data) => {
        if (alive) setState({ data, loading: false, error: null })
      })
      .catch((error) => {
        if (alive) setState((prev) => ({ ...prev, loading: false, error }))
      })
    return () => {
      alive = false
    }
  }, [...deps, tick])

  return { ...state, reload: () => setTick((n) => n + 1) }
}

const videoFeedCache = new Map()
const FEED_CACHE_LIMIT = 20

function cacheFeed(key, value) {
  videoFeedCache.delete(key)
  videoFeedCache.set(key, value)
  while (videoFeedCache.size > FEED_CACHE_LIMIT) {
    const oldest = videoFeedCache.keys().next().value
    videoFeedCache.delete(oldest)
  }
}

const mergeById = (prev, list) => {
  const seen = new Set(prev.map((item) => item.id))
  const added = []
  for (const item of list || []) {
    if (item == null || seen.has(item.id)) continue
    seen.add(item.id)
    added.push(item)
  }
  return added.length ? prev.concat(added) : prev
}

export function useVideoFeed(baseParams, pageSize = 24, maxPages = Infinity) {
  const key = `${JSON.stringify(baseParams)}|${pageSize}|${maxPages}`
  const baseRef = useRef(baseParams)
  baseRef.current = baseParams
  const cached = videoFeedCache.get(key)
  const [items, setItems] = useState(cached?.items || [])
  const [page, setPage] = useState(cached?.page || 0)
  const [loading, setLoading] = useState(!cached)
  const [hasMore, setHasMore] = useState(cached?.hasMore !== false)
  const seq = useRef(0)
  const cacheKeyRef = useRef(key)
  const abortRef = useRef(null)

  useEffect(() => {
    if (cacheKeyRef.current !== key) {
      cacheKeyRef.current = key
      return
    }
    cacheFeed(key, { items, page, hasMore })
  }, [key, items, page, hasMore])

  useEffect(() => {
    const rid = ++seq.current
    const saved = videoFeedCache.get(key)
    if (saved?.items?.length) {
      setItems(saved.items)
      setPage(saved.page || 1)
      setHasMore(saved.hasMore !== false)
      setLoading(false)
      return () => { seq.current += 1 }
    }
    setItems([])
    setPage(0)
    setHasMore(true)
    setLoading(true)
    const controller = new AbortController()
    abortRef.current = controller
    apiGet('videolist', { ...baseRef.current, page: 1, pagesize: pageSize }, { signal: controller.signal })
      .then((data) => {
        if (rid !== seq.current) return
        setItems(mergeById([], (data && data.list) || []))
        setPage(1)
        setHasMore(1 < Number((data && data.totalpage) || 0) && 1 < maxPages)
        setLoading(false)
      })
      .catch((err) => {
        if (err && err.name === 'AbortError') return
        if (rid === seq.current) {
          setHasMore(false)
          setLoading(false)
        }
      })
    return () => {
      seq.current += 1
      controller.abort()
      if (abortRef.current) abortRef.current.abort()
    }
  }, [key, pageSize, maxPages])

  const loadMore = useCallback(() => {
    if (loading || !hasMore || page >= maxPages) return
    const rid = seq.current
    const next = page + 1
    const controller = new AbortController()
    abortRef.current = controller
    setLoading(true)
    apiGet('videolist', { ...baseRef.current, page: next, pagesize: pageSize }, { signal: controller.signal })
      .then((data) => {
        if (rid !== seq.current) return
        setItems((prev) => mergeById(prev, (data && data.list) || []))
        setPage(next)
        setHasMore(next < Number((data && data.totalpage) || 0) && next < maxPages)
        setLoading(false)
      })
      .catch((err) => {
        if (err && err.name === 'AbortError') return
        if (rid === seq.current) setLoading(false)
      })
  }, [hasMore, loading, page, pageSize, maxPages])

  return { items, loading, hasMore, loadMore }
}

export function useInfiniteScroll(onReachEnd, enabled = true) {
  const sentinelRef = useRef(null)
  const callbackRef = useRef(onReachEnd)
  callbackRef.current = onReachEnd
  useEffect(() => {
    if (!enabled || !sentinelRef.current) return undefined
    const observer = new IntersectionObserver(
      (entries) => {
        if (entries.some((entry) => entry.isIntersecting)) callbackRef.current()
      },
      { rootMargin: '240px 0px' }
    )
    observer.observe(sentinelRef.current)
    return () => observer.disconnect()
  }, [enabled])
  return sentinelRef
}

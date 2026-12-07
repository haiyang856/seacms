import { useCallback, useEffect, useRef, useState } from 'react'
import { apiGet } from '../api/client'

export function useRemote(loader, deps = [], initial = null) {
  const loaderRef = useRef(loader)
  loaderRef.current = loader
  const [state, setState] = useState({ data: initial, loading: true, error: null })
  const [tick, setTick] = useState(0)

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

export function useVideoFeed(baseParams, pageSize = 24) {
  const key = JSON.stringify(baseParams)
  const baseRef = useRef(baseParams)
  baseRef.current = baseParams
  const [items, setItems] = useState([])
  const [page, setPage] = useState(0)
  const [loading, setLoading] = useState(true)
  const [hasMore, setHasMore] = useState(true)
  const seq = useRef(0)

  useEffect(() => {
    const rid = ++seq.current
    setItems([])
    setPage(0)
    setHasMore(true)
    setLoading(true)
    apiGet('videolist', { ...baseRef.current, page: 1, pagesize: pageSize })
      .then((data) => {
        if (rid !== seq.current) return
        const list = (data && data.list) || []
        setItems(list)
        setPage(1)
        setHasMore(1 < Number((data && data.totalpage) || 0))
        setLoading(false)
      })
      .catch(() => {
        if (rid === seq.current) {
          setHasMore(false)
          setLoading(false)
        }
      })
  }, [key, pageSize])

  const loadMore = useCallback(() => {
    if (loading || !hasMore) return
    const rid = seq.current
    const next = page + 1
    setLoading(true)
    apiGet('videolist', { ...baseRef.current, page: next, pagesize: pageSize })
      .then((data) => {
        if (rid !== seq.current) return
        setItems((prev) => prev.concat((data && data.list) || []))
        setPage(next)
        setHasMore(next < Number((data && data.totalpage) || 0))
        setLoading(false)
      })
      .catch(() => setLoading(false))
  }, [hasMore, loading, page, pageSize])

  return { items, loading, hasMore, loadMore }
}

export function useInfiniteScroll(onReachEnd, enabled = true) {
  const sentinelRef = useRef(null)
  useEffect(() => {
    if (!enabled || !sentinelRef.current) return undefined
    const observer = new IntersectionObserver(
      (entries) => {
        if (entries.some((entry) => entry.isIntersecting)) onReachEnd()
      },
      { rootMargin: '240px 0px' }
    )
    observer.observe(sentinelRef.current)
    return () => observer.disconnect()
  }, [enabled, onReachEnd])
  return sentinelRef
}

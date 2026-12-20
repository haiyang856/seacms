import { useCallback, useEffect, useRef, useState } from 'react'
import { apiGet, normalizeVideo } from '../api/client'

// 页面卸载后仍保留最近一次列表快照，返回列表页时直接复用，避免整页重新请求。
// TTL 取 2 小时，覆盖"看一部影片再返回"的完整会话，同时让陈旧数据有刷新上限。
const SNAPSHOT_TTL = 2 * 60 * 60 * 1000
const SNAPSHOT_LIMIT = 24
const snapshots = new Map()

function snapshotKeyOf(key, pageSize) {
  return `${key}|${pageSize}`
}

function readSnapshot(key) {
  const snapshot = snapshots.get(key)
  if (!snapshot) return null
  return Date.now() - snapshot.at <= SNAPSHOT_TTL ? snapshot : null
}

function writeSnapshot(key, value) {
  snapshots.delete(key)
  snapshots.set(key, { ...value, at: Date.now() })
  while (snapshots.size > SNAPSHOT_LIMIT) snapshots.delete(snapshots.keys().next().value)
}

export function clearVideoFeedSnapshots() {
  snapshots.clear()
}

export default function useVideoFeed(params = {}, pageSize = 30, enabled = true, fetchPage = null, initialPage = 1) {
  const key = JSON.stringify(params)
  const cacheKey = snapshotKeyOf(key, pageSize)
  const wantedPage = Math.max(1, Number(initialPage) || 1)
  const boot = enabled ? readSnapshot(cacheKey) : null
  const usableBoot = boot && boot.page >= wantedPage ? boot : null
  const paramsRef = useRef(params)
  paramsRef.current = params
  const fetchPageRef = useRef(fetchPage)
  fetchPageRef.current = fetchPage
  const seq = useRef(0)
  const [items, setItems] = useState(() => usableBoot?.items || [])
  const [page, setPage] = useState(() => usableBoot?.page || 0)
  const [total, setTotal] = useState(() => usableBoot?.total || 0)
  const [totalPages, setTotalPages] = useState(() => usableBoot?.totalPages || 0)
  const [loading, setLoading] = useState(() => !usableBoot && enabled)
  const [loadingMore, setLoadingMore] = useState(false)
  const [error, setError] = useState(null)
  const [tick, setTick] = useState(0)

  useEffect(() => {
    const requestId = ++seq.current
    setError(null)
    // 命中未过期的内存快照：直接展示，不再发起列表请求。
    const snapshot = enabled && tick === 0 ? readSnapshot(cacheKey) : null
    if (snapshot && snapshot.page >= wantedPage) {
      setItems(snapshot.items)
      setPage(snapshot.page)
      setTotal(snapshot.total)
      setTotalPages(snapshot.totalPages)
      setLoading(false)
      return undefined
    }
    setItems([])
    setPage(0)
    setTotal(0)
    setTotalPages(0)
    if (!enabled) { setLoading(false); return undefined }
    setLoading(true)
    const pages = Array.from({ length: wantedPage }, (_, index) => index + 1)
    const loader = fetchPageRef.current
    const loadPage = (pageNumber) => {
      const request = { ...paramsRef.current, page: pageNumber, pagesize: pageSize }
      return loader ? loader(request) : apiGet('videolist', request)
    }
    Promise.all(pages.map(loadPage))
      .then((responses) => {
        if (requestId !== seq.current) return
        const seen = new Set()
        const rows = []
        responses.forEach((data) => {
          ;(data?.list || []).map(normalizeVideo).filter((item) => item.id).forEach((item) => {
            if (!seen.has(item.id)) { seen.add(item.id); rows.push(item) }
          })
        })
        const data = responses[0] || {}
        const nextTotal = Number(data?.total || 0)
        const nextTotalPages = Number(data?.totalpage || 0)
        setItems(rows)
        setPage(wantedPage)
        setTotal(nextTotal)
        setTotalPages(nextTotalPages)
        writeSnapshot(cacheKey, { items: rows, page: wantedPage, total: nextTotal, totalPages: nextTotalPages })
      })
      .catch((err) => { if (requestId === seq.current) setError(err) })
      .finally(() => { if (requestId === seq.current) setLoading(false) })
    return () => { if (requestId === seq.current) seq.current += 1 }
  }, [cacheKey, enabled, tick, wantedPage, pageSize])

  const loadMore = useCallback(async () => {
    if (loading || loadingMore || page <= 0 || page >= totalPages) return
    const requestId = seq.current
    const next = page + 1
    setLoadingMore(true)
    setError(null)
    try {
      const request = { ...paramsRef.current, page: next, pagesize: pageSize }
      const loader = fetchPageRef.current
      const data = loader ? await loader(request) : await apiGet('videolist', request)
      if (requestId !== seq.current) return
      const nextTotalPages = Number(data?.totalpage || totalPages)
      setItems((prev) => {
        const ids = new Set(prev.map((item) => item.id))
        const rows = prev.concat((data?.list || []).map(normalizeVideo).filter((item) => item.id && !ids.has(item.id)))
        // 同步更新快照，返回列表页时可直接还原到已加载的分页。
        writeSnapshot(cacheKey, { items: rows, page: next, total: Number(data?.total || total) || total, totalPages: nextTotalPages })
        return rows
      })
      setPage(next)
      setTotalPages(nextTotalPages)
    } catch (err) {
      if (requestId === seq.current) setError(err)
    } finally {
      if (requestId === seq.current) setLoadingMore(false)
    }
  }, [cacheKey, loading, loadingMore, page, pageSize, total, totalPages])

  const reload = useCallback(() => setTick((value) => value + 1), [])
  return { items, page, total, totalPages, loading, loadingMore, error, loadMore, reload, hasMore: page > 0 && page < totalPages }
}

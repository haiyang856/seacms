import { useCallback, useEffect, useRef, useState } from 'react'
import { apiGet, normalizeVideo } from '../api/client'

export default function useVideoFeed(params = {}, pageSize = 30, enabled = true, fetchPage = null) {
  const key = JSON.stringify(params)
  const paramsRef = useRef(params)
  paramsRef.current = params
  const fetchPageRef = useRef(fetchPage)
  fetchPageRef.current = fetchPage
  const seq = useRef(0)
  const [items, setItems] = useState([])
  const [page, setPage] = useState(0)
  const [total, setTotal] = useState(0)
  const [totalPages, setTotalPages] = useState(0)
  const [loading, setLoading] = useState(true)
  const [loadingMore, setLoadingMore] = useState(false)
  const [error, setError] = useState(null)
  const [tick, setTick] = useState(0)

  useEffect(() => {
    const requestId = ++seq.current
    setItems([])
    setPage(0)
    setTotal(0)
    setTotalPages(0)
    setError(null)
    if (!enabled) { setLoading(false); return undefined }
    setLoading(true)
    const request = { ...paramsRef.current, page: 1, pagesize: pageSize }
    const loader = fetchPageRef.current
    const promise = loader ? loader(request) : apiGet('videolist', request)
    promise
      .then((data) => {
        if (requestId !== seq.current) return
        setItems((data?.list || []).map(normalizeVideo).filter((item) => item.id))
        setPage(1)
        setTotal(Number(data?.total || 0))
        setTotalPages(Number(data?.totalpage || 0))
      })
      .catch((err) => { if (requestId === seq.current) setError(err) })
      .finally(() => { if (requestId === seq.current) setLoading(false) })
    return () => { if (requestId === seq.current) seq.current += 1 }
  }, [key, pageSize, enabled, tick])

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
      setItems((prev) => {
        const ids = new Set(prev.map((item) => item.id))
        return prev.concat((data?.list || []).map(normalizeVideo).filter((item) => item.id && !ids.has(item.id)))
      })
      setPage(next)
      setTotalPages(Number(data?.totalpage || totalPages))
    } catch (err) {
      if (requestId === seq.current) setError(err)
    } finally {
      if (requestId === seq.current) setLoadingMore(false)
    }
  }, [loading, loadingMore, page, totalPages])

  const reload = useCallback(() => setTick((value) => value + 1), [])
  return { items, page, total, totalPages, loading, loadingMore, error, loadMore, reload, hasMore: page > 0 && page < totalPages }
}

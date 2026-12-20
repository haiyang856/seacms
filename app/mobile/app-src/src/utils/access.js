import { useCallback, useEffect, useRef, useState } from 'react'
import { apiGet } from '../api/client'

export function normalizeAccess(data) {
  if (!data || typeof data !== 'object') return null

  if (data.access && typeof data.access === 'object') {
    return {
      ...data.access,
      points: data.points ?? data.access.points,
      points_name: data.points_name || data.access.points_name,
      password_qr: data.play_password_qr || data.access.password_qr,
      v_psd_enabled:
        data.v_psd_enabled ?? data.access.v_psd_enabled ?? data.access.password_required
    }
  }

  if (
    data.sources ||
    data.password_required !== undefined ||
    data.password_unlocked !== undefined ||
    data.v_psd_enabled !== undefined
  ) {
    return {
      ...data,
      v_psd_enabled: data.v_psd_enabled ?? data.password_required
    }
  }

  return null
}

export function episodeAccess(access, sourceIndex, episodeIndex) {
  const index = Math.max(0, Number(episodeIndex) || 0)
  const sources = Array.isArray(access && access.sources) ? access.sources : []
  const wantedSource = Math.max(0, Number(sourceIndex) || 0)
  const source =
    sources.find((item) => Number(item && item.index) === wantedSource) ||
    sources[wantedSource] ||
    sources[0]
  const episodes = (source && Array.isArray(source.episodes) && source.episodes) || []

  return (
    episodes.find((item) => Number(item && item.index) === index) || {
      index,
      chargeable: true,
      purchased: false,
      accessible: false,
      price: Number(access && access.money) || 0,
      missing: true
    }
  )
}

export function trialSeconds(access, episode) {
  if (!access || !episode || !episode.chargeable || episode.accessible) return 0
  return Math.max(0, Number(access.try_seconds) || 0)
}

export function episodeHasBadge(access, sourceIndex, episodeIndex) {
  return Boolean(episodeBadge(access, episodeAccess(access, sourceIndex, episodeIndex)))
}

export function episodeBadge(access, episode) {
  if (!episode || !episode.chargeable) return null
  if (episode.purchased) return { type: 'purchased', label: '已购' }
  if (access && access.pay_all) return { type: 'vip', label: '会员' }
  if (!episode.accessible) return { type: 'charge', label: '收费' }
  return { type: 'vip', label: '会员' }
}

export function formatTrialCountdown(seconds) {
  const total = Math.max(0, Math.ceil(Number(seconds) || 0))
  const minutes = Math.floor(total / 60)
  const rest = total % 60
  return `${String(minutes).padStart(2, '0')}:${String(rest).padStart(2, '0')}`
}

export function useVideoAccess(id, detailData) {
  const [access, setAccess] = useState(null)
  const requestRef = useRef(0)
  const freshRef = useRef(0)

  useEffect(() => {
    requestRef.current += 1
    freshRef.current = 0
    setAccess(null)
  }, [id])

  useEffect(() => {
    const next = normalizeAccess(detailData)
    if (!next || freshRef.current) return
    if (next.vid !== undefined && Number(next.vid) !== Number(id)) return
    setAccess(next)
  }, [id, detailData])

  const refreshAccess = useCallback(async () => {
    if (!id) return null
    const request = ++requestRef.current
    const data = await apiGet('videoaccess', { id }, { cache: 0 })
    const next = normalizeAccess(data)
    if (!next || request !== requestRef.current) return next
    freshRef.current = Date.now()
    setAccess((prev) => ({ ...(prev || {}), ...next }))
    return next
  }, [id])

  useEffect(() => {
    if (!id) return undefined
    let alive = true
    const request = ++requestRef.current
    apiGet('videoaccess', { id }, { cache: 0 })
      .then((data) => {
        if (!alive || request !== requestRef.current) return
        const next = normalizeAccess(data)
        if (!next) return
        freshRef.current = Date.now()
        setAccess((prev) => ({ ...(prev || {}), ...next }))
      })
      .catch(() => {
        // 详情中的授权快照仍可用于展示，下次购买/解锁时会再次刷新。
      })
    return () => {
      alive = false
    }
  }, [id])

  const applyAccess = useCallback((payload) => {
    const next = normalizeAccess(payload)
    if (!next) return null
    requestRef.current += 1
    freshRef.current = Date.now()
    setAccess((prev) => ({ ...(prev || {}), ...next }))
    return next
  }, [])

  const patchAccess = useCallback((patch) => {
    if (!patch) return
    requestRef.current += 1
    freshRef.current = Date.now()
    setAccess((prev) => ({ ...(prev || {}), ...patch }))
  }, [])

  const detailAccess = normalizeAccess(detailData)
  const usableDetail =
    detailAccess &&
    (detailAccess.vid === undefined || Number(detailAccess.vid) === Number(id))
      ? detailAccess
      : null

  const safeAccess =
    access && access.vid !== undefined && Number(access.vid) !== Number(id) ? null : access

  return { access: safeAccess || usableDetail, refreshAccess, applyAccess, patchAccess }
}

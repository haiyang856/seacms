import { useEffect, useRef, useState } from 'react'

const THRESHOLD = 60
const MAX_DISTANCE = 110
const DAMPING = 0.5

export default function PullToRefresh() {
  const [distance, setDistance] = useState(0)
  const [refreshing, setRefreshing] = useState(false)
  const distanceRef = useRef(0)
  const startY = useRef(null)
  const refreshingRef = useRef(false)

  useEffect(() => {
    const update = (value) => {
      distanceRef.current = value
      setDistance(value)
    }

    const canPull = () => {
      if (refreshingRef.current) return false
      if (window.scrollY > 0) return false
      if (document.body.classList.contains('no-scroll')) return false
      return true
    }

    const onStart = (e) => {
      if (e.touches.length !== 1 || !canPull()) {
        startY.current = null
        return
      }
      startY.current = e.touches[0].clientY
    }

    const onMove = (e) => {
      if (startY.current === null) return
      if (e.touches.length !== 1 || refreshingRef.current) {
        startY.current = null
        update(0)
        return
      }
      const delta = e.touches[0].clientY - startY.current
      if (delta <= 0 || window.scrollY > 0) {
        if (distanceRef.current) update(0)
        return
      }
      e.preventDefault()
      update(Math.min(MAX_DISTANCE, delta * DAMPING))
    }

    const onEnd = () => {
      if (startY.current === null) return
      startY.current = null
      if (distanceRef.current >= THRESHOLD) {
        refreshingRef.current = true
        setRefreshing(true)
        update(THRESHOLD)
        window.setTimeout(() => window.location.reload(), 320)
      } else {
        update(0)
      }
    }

    window.addEventListener('touchstart', onStart, { passive: true })
    window.addEventListener('touchmove', onMove, { passive: false })
    window.addEventListener('touchend', onEnd)
    window.addEventListener('touchcancel', onEnd)
    return () => {
      window.removeEventListener('touchstart', onStart)
      window.removeEventListener('touchmove', onMove)
      window.removeEventListener('touchend', onEnd)
      window.removeEventListener('touchcancel', onEnd)
    }
  }, [])

  if (!distance && !refreshing) return null

  const ready = distance >= THRESHOLD
  const label = refreshing ? '刷新中...' : ready ? '松开刷新' : '下拉刷新'

  return (
    <div
      className={`ptr${refreshing ? ' ptr--refreshing' : ''}${refreshing ? '' : ' ptr--dragging'}`}
      style={{
        transform: `translate(-50%, ${distance - 56}px)`,
        opacity: refreshing ? 1 : Math.min(1, distance / 48)
      }}
    >
      <span
        className="ptr__icon"
        style={refreshing ? undefined : { transform: `rotate(${distance * 4}deg)` }}
      >
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
          <path d="M12 4v14" />
          <path d="M6 12l6 6 6-6" />
        </svg>
      </span>
      <span className="ptr__label">{label}</span>
    </div>
  )
}

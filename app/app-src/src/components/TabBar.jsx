import { useEffect, useRef, useState } from 'react'
import { NavLink, useLocation, useNavigate } from 'react-router-dom'
import { ArrowUpIcon, GridIcon, HomeIcon, RankIcon, TopicIcon, UserIcon } from './Icons'

const tabs = [
  { to: '/', label: '首页', icon: HomeIcon },
  { to: '/rank', label: '榜单', icon: RankIcon },
  { to: '/channel', label: '影视库', icon: GridIcon },
  { to: '/topics', label: '专题', icon: TopicIcon },
  { to: '/me', label: '我的', icon: UserIcon }
]

function activeIndex(pathname) {
  if (pathname === '/') return 0
  if (pathname.startsWith('/rank')) return 1
  if (pathname.startsWith('/channel')) return 2
  if (pathname.startsWith('/topics') || pathname.startsWith('/topic/')) return 3
  if (pathname.startsWith('/me') || pathname.startsWith('/member') || pathname.startsWith('/guestbook')) return 4
  return -1
}

const SWIPE_IGNORE = '.shelf, .chips, .filterbar, .ai-composer, .hero, .player, input, textarea, select, video'

export default function TabBar() {
  const location = useLocation()
  const navigate = useNavigate()
  const rippleId = useRef(0)
  const [ripples, setRipples] = useState([])
  const [showTop, setShowTop] = useState(false)
  const index = activeIndex(location.pathname)

  useEffect(() => {
    const onScroll = () => setShowTop(window.scrollY > window.innerHeight)
    onScroll()
    window.addEventListener('scroll', onScroll, { passive: true })
    return () => window.removeEventListener('scroll', onScroll)
  }, [location.pathname])

  const dropRipple = (event) => {
    const rect = event.currentTarget.getBoundingClientRect()
    const id = rippleId.current + 1
    rippleId.current = id
    setRipples((prev) => [...prev, { id, x: event.clientX - rect.left, y: event.clientY - rect.top }])
    setTimeout(() => {
      setRipples((prev) => prev.filter((item) => item.id !== id))
    }, 700)
  }

  // 左右滑动切换栏目
  useEffect(() => {
    if (index < 0) return undefined

    let startX = 0
    let startY = 0
    let startTime = 0
    let ignore = false

    const onStart = (event) => {
      ignore = Boolean(event.target.closest(SWIPE_IGNORE))
      if (ignore) return
      const touch = event.touches[0]
      startX = touch.clientX
      startY = touch.clientY
      startTime = Date.now()
    }

    const onEnd = (event) => {
      if (ignore) return
      const touch = event.changedTouches[0]
      const dx = touch.clientX - startX
      const dy = touch.clientY - startY
      if (Date.now() - startTime > 700) return
      if (Math.abs(dx) < 60 || Math.abs(dx) < Math.abs(dy) * 1.4) return
      const next = index + (dx < 0 ? 1 : -1)
      if (next >= 0 && next < tabs.length) {
        navigate(tabs[next].to)
      }
    }

    document.addEventListener('touchstart', onStart, { passive: true })
    document.addEventListener('touchend', onEnd, { passive: true })
    return () => {
      document.removeEventListener('touchstart', onStart)
      document.removeEventListener('touchend', onEnd)
    }
  }, [index, navigate])

  return (
    <nav className="tabbar" aria-label="主导航" onPointerDown={dropRipple}>
      {ripples.map((ripple) => (
        <span
          key={ripple.id}
          className="tabbar__ripple"
          aria-hidden="true"
          style={{ left: ripple.x, top: ripple.y }}
        />
      ))}
      {tabs.map((tab, i) => {
        if (i === 0 && showTop) {
          return (
            <button
              key="top"
              type="button"
              className="tabbar__item"
              aria-label="返回顶部"
              onClick={() => window.scrollTo({ top: 0, behavior: 'smooth' })}
            >
              <span className="tabbar__icon">
                <ArrowUpIcon size={22} />
              </span>
              <span className="tabbar__label">顶部</span>
            </button>
          )
        }
        return (
          <NavLink
            key={tab.to}
            to={tab.to}
            end={tab.to === '/'}
            className={({ isActive }) => `tabbar__item${isActive ? ' is-active' : ''}`}
          >
            {({ isActive }) => (
              <>
                <span className="tabbar__icon">
                  <tab.icon size={22} active={isActive} />
                </span>
                <span className="tabbar__label">{tab.label}</span>
              </>
            )}
          </NavLink>
        )
      })}
    </nav>
  )
}

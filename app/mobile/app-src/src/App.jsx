import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react'
import { Outlet, ScrollRestoration, useLocation, useNavigationType, useOutletContext } from 'react-router-dom'
import TabBar from './components/TabBar'
import SplashAd from './components/SplashAd'
import Notice from './components/Notice'
import PwaPrompt from './components/PwaPrompt'
import AdCode from './components/AdCode'
import PullToRefresh from './components/PullToRefresh'
import { apiGet, ensureToken, getBootInfo } from './api/client'
import { applyTheme, getThemePreference, THEME_STORAGE_KEY } from './utils/theme'
import Home from './pages/Home'
import Short from './pages/Short'
import Channel from './pages/Channel'
import Rank from './pages/Rank'
import Search from './pages/Search'
import Detail from './pages/Detail'
import Play from './pages/Play'
import Mine from './pages/Mine'
import Login from './pages/Login'
import Register from './pages/Register'
import Topics from './pages/Topics'
import Topic from './pages/Topic'
import Ai from './pages/Ai'
import Guestbook from './pages/Guestbook'
import Member from './pages/Member'
import MemberProfile from './pages/member/Profile'
import MemberList from './pages/member/Lists'
import MemberVip from './pages/member/Vip'
import MemberRecharge from './pages/member/Recharge'
import MemberDistribution from './pages/member/Distribution'
import MemberBind from './pages/member/Bind'

const returnFocus = new Map()
const escapeAttribute = (value) => String(value).replace(/\\/g, '\\\\').replace(/"/g, '\\"')
const SCROLL_STORAGE_KEY = 'react-router-scroll-positions'

function readSavedScroll(key) {
  try {
    const map = JSON.parse(sessionStorage.getItem(SCROLL_STORAGE_KEY) || '{}')
    return Math.max(0, Number(map[key]) || 0)
  } catch (err) {
    return 0
  }
}

// 位置保存与 POP 即时恢复交给 <ScrollRestoration/>（data router 按 location.key 存 sessionStorage）。
// 这里只补两件事：等异步内容高度稳定后把滚动夹回目标值，并把焦点还给被点击的卡片。
function useReturnRestore() {
  const location = useLocation()
  const navigationType = useNavigationType()
  const restoring = useRef(false)

  useLayoutEffect(() => {
    const entry = returnFocus.get(location.key) || null
    const y = entry ? entry.y : readSavedScroll(location.key)
    const target = entry ? { videoId: entry.videoId, token: entry.token } : null
    const isBack = navigationType === 'POP' && (y > 0 || target)
    if (!isBack) return undefined

    let cancelled = false
    let timer = 0
    let attempts = 0
    let stableHeight = 0
    let stableRounds = 0
    let focused = false

    const stopRestore = () => {
      cancelled = true
      restoring.current = false
      window.clearTimeout(timer)
    }

    const restoreFocus = () => {
      if (focused || !target) return
      const nodes = document.querySelectorAll(`[data-return-token="${escapeAttribute(target.token)}"]`)
      const fallbackNodes = nodes.length ? nodes : document.querySelectorAll(`[data-video-id="${escapeAttribute(target.videoId)}"]`)
      const node = Array.from(fallbackNodes).find((item) => item instanceof HTMLElement)
      if (!node) return
      try {
        node.focus({ preventScroll: true })
      } catch (err) {
        node.focus()
      }
      focused = true
      node.classList.add('is-return-focus')
      window.setTimeout(() => node.classList.remove('is-return-focus'), 1800)
    }

    const applyScroll = () => {
      if (cancelled) return
      const maxScroll = Math.max(0, document.documentElement.scrollHeight - window.innerHeight)
      const reachable = Math.min(y, maxScroll)
      if (reachable > 0) window.scrollTo(0, reachable)
      restoreFocus()
      const height = document.documentElement.scrollHeight
      stableRounds = height === stableHeight ? stableRounds + 1 : 0
      stableHeight = height
      attempts += 1
      const reached = Math.abs(window.scrollY - reachable) <= 2
      const waitingForCard = Boolean(target) && !focused
      const settled = reached && stableRounds >= 3 && !waitingForCard
      if (settled || attempts >= 160) {
        restoring.current = false
        returnFocus.delete(location.key)
        return
      }
      timer = window.setTimeout(applyScroll, 60)
    }

    const onInteract = () => {
      if (restoring.current) {
        returnFocus.delete(location.key)
        stopRestore()
      }
    }

    restoring.current = true
    timer = window.setTimeout(applyScroll, 0)
    window.addEventListener('wheel', onInteract, { passive: true })
    window.addEventListener('touchstart', onInteract, { passive: true })
    window.addEventListener('mousedown', onInteract)
    return () => {
      stopRestore()
      window.removeEventListener('wheel', onInteract)
      window.removeEventListener('touchstart', onInteract)
      window.removeEventListener('mousedown', onInteract)
    }
  }, [location.key, navigationType])
}

function RecordNavigation() {
  const location = useLocation()
  useEffect(() => {
    const onClick = (event) => {
      const trigger = event.target.closest?.('[data-video-id]')
      if (!trigger) return
      returnFocus.set(location.key, {
        videoId: trigger.dataset.videoId,
        token: trigger.dataset.returnToken || `video-${trigger.dataset.videoId}`,
        y: window.scrollY
      })
    }
    document.addEventListener('click', onClick, true)
    return () => document.removeEventListener('click', onClick, true)
  }, [location.key])
  return null
}

export default function App() {
  const location = useLocation()
  const initialHome = useRef(location.pathname === '/')
  const [splash, setSplash] = useState(null)
  const [appCfg, setAppCfg] = useState(null)
  const [bootError, setBootError] = useState(null)
  const [retryKey, setRetryKey] = useState(0)
  const [bootReady, setBootReady] = useState(false)
  const [topAdHeight, setTopAdHeight] = useState(0)
  const [bottomAdHeight, setBottomAdHeight] = useState(0)

  useReturnRestore()

  const isPlayRoute = location.pathname === '/play' || location.pathname.startsWith('/play/')

  useLayoutEffect(() => {
    const syncTheme = () => {
      document.documentElement.dataset.route = isPlayRoute ? 'play' : 'app'
      applyTheme(getThemePreference())
    }
    const onStorage = (event) => {
      if (event.key === THEME_STORAGE_KEY) syncTheme()
    }
    syncTheme()
    const media = window.matchMedia('(prefers-color-scheme: light)')
    media.addEventListener('change', syncTheme)
    window.addEventListener('storage', onStorage)
    return () => {
      media.removeEventListener('change', syncTheme)
      window.removeEventListener('storage', onStorage)
    }
  }, [isPlayRoute])

  useEffect(() => {
    let alive = true
    setBootError(null)
    ensureToken()
      .then(() => {
        if (!alive) return
        const boot = getBootInfo()
        if (boot && boot.app) {
          setAppCfg(boot.app)
        }
        const splashData = (boot && boot.app && boot.app.splash) || (boot && boot.splash)
        if (splashData && splashData.image) {
          setSplash(splashData)
        }
        setBootReady(true)
      })
      .catch((err) => {
        if (alive) setBootError(err)
      })
    return () => {
      alive = false
    }
  }, [retryKey])

  const closeSplash = useCallback(() => setSplash(null), [])

  useEffect(() => {
    let disposed = false
    let checking = false
    const keepMemberAlive = () => {
      if (disposed || checking || document.visibilityState === 'hidden') return
      checking = true
      // 服务端会依据长期设备凭据自动恢复 Session；网络/服务异常时保留页面现有状态。
      apiGet('myinfo', {}, { cache: 0 })
        .catch(() => {})
        .finally(() => { checking = false })
    }
    const timer = window.setInterval(keepMemberAlive, 30 * 60 * 1000)
    document.addEventListener('visibilitychange', keepMemberAlive)
    window.addEventListener('online', keepMemberAlive)
    return () => {
      disposed = true
      window.clearInterval(timer)
      document.removeEventListener('visibilitychange', keepMemberAlive)
      window.removeEventListener('online', keepMemberAlive)
    }
  }, [])

  useEffect(() => {
    if (!appCfg) return
    if (appCfg.name) {
      document.title = appCfg.name
      let titleMeta = document.querySelector('meta[name="apple-mobile-web-app-title"]')
      if (!titleMeta) {
        titleMeta = document.createElement('meta')
        titleMeta.setAttribute('name', 'apple-mobile-web-app-title')
        document.head.appendChild(titleMeta)
      }
      titleMeta.setAttribute('content', appCfg.name)
    }
    if (appCfg.icon) {
      let touchIcon = document.querySelector('link[rel="apple-touch-icon"]')
      if (!touchIcon) {
        touchIcon = document.createElement('link')
        touchIcon.setAttribute('rel', 'apple-touch-icon')
        document.head.appendChild(touchIcon)
      }
      touchIcon.setAttribute('href', appCfg.icon)
    }
  }, [appCfg])

  if (appCfg && appCfg.enabled === false) {
    return (
      <div className="app">
        <div className="app-closed">
          <strong>{appCfg.name || '影视大全'}</strong>
          <p>APP 暂未开放，请稍后再试</p>
        </div>
      </div>
    )
  }

  const ads = (appCfg && appCfg.ads) || {}

  return (
    <div className={`app${location.pathname.startsWith('/play/') ? ' app--play' : ''}`}>
      <RecordNavigation />
      <ScrollRestoration />
      <AdCode ad={ads.top} position="top" onHeight={setTopAdHeight} />
      <div
        className="route-view"
        key={location.pathname}
        style={{
          paddingTop: topAdHeight ? topAdHeight + 'px' : undefined,
          paddingBottom: bottomAdHeight ? bottomAdHeight + 'px' : undefined
        }}
      >
        <Outlet
          context={{
            topAdHeight,
            commentsEnabled: appCfg ? appCfg.comments_enabled !== false : null
          }}
        />
      </div>
      <AdCode ad={ads.bottom} position="bottom" onHeight={setBottomAdHeight} />

      <TabBar />
      <PullToRefresh />
      {appCfg && appCfg.pwa_app ? (
        <PwaPrompt name={appCfg.name} icon={appCfg.icon} gapHours={appCfg.pwa_gap} />
      ) : null}
      {initialHome.current && splash && location.pathname === '/' ? (
        <SplashAd
          image={splash.image}
          link={splash.link}
          duration={splash.duration}
          gap={splash.gap}
          countdown={splash.countdown}
          closable={splash.closable}
          onClose={closeSplash}
        />
      ) : null}
      {bootReady && !splash && appCfg && appCfg.notice && appCfg.notice.html ? (
        <Notice notice={appCfg.notice} />
      ) : null}
      {bootError ? (
        <div className="boot-error">
          <p>{bootError.message || '服务暂时不可用'}</p>
          <button type="button" className="btn btn--primary" onClick={() => setRetryKey((n) => n + 1)}>
            重新连接
          </button>
        </div>
      ) : null}
    </div>
  )
}

function PlayRoute() {
  const { topAdHeight, commentsEnabled } = useOutletContext()
  return <Play topAdHeight={topAdHeight} commentsEnabled={commentsEnabled} />
}

export const appRoutes = [
  { path: '/', element: <Home /> },
  { path: '/short', element: <Short /> },
  { path: '/channel', element: <Channel /> },
  { path: '/topics', element: <Topics /> },
  { path: '/topic/:id', element: <Topic /> },
  { path: '/ai', element: <Ai /> },
  { path: '/guestbook', element: <Guestbook /> },
  { path: '/member', element: <Member /> },
  { path: '/member/profile', element: <MemberProfile /> },
  { path: '/member/favorites', element: <MemberList type="favorites" /> },
  { path: '/member/comments', element: <MemberList type="comments" /> },
  { path: '/member/danmaku', element: <MemberList type="danmaku" /> },
  { path: '/member/replies', element: <MemberList type="replies" /> },
  { path: '/member/guestbook', element: <MemberList type="guestbook" /> },
  { path: '/member/errors', element: <MemberList type="errors" /> },
  { path: '/member/buys', element: <MemberList type="buys" /> },
  { path: '/member/vip', element: <MemberVip /> },
  { path: '/member/recharge', element: <MemberRecharge /> },
  { path: '/member/distribution', element: <MemberDistribution /> },
  { path: '/member/bind', element: <MemberBind /> },
  { path: '/rank', element: <Rank /> },
  { path: '/search', element: <Search /> },
  { path: '/detail/:id', element: <Detail /> },
  { path: '/play/:id', element: <PlayRoute /> },
  { path: '/me', element: <Mine /> },
  { path: '/login', element: <Login /> },
  { path: '/register', element: <Register /> },
  { path: '*', element: <Home /> }
]

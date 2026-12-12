import { useCallback, useEffect, useRef, useState } from 'react'
import { Route, Routes, useLocation } from 'react-router-dom'
import TabBar from './components/TabBar'
import SplashAd from './components/SplashAd'
import Notice from './components/Notice'
import PwaPrompt from './components/PwaPrompt'
import AdCode from './components/AdCode'
import PullToRefresh from './components/PullToRefresh'
import { ensureToken, getBootInfo } from './api/client'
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

const scrollPositions = new Map()

function useScrollMemory() {
  const location = useLocation()
  const key = location.pathname + location.search
  const restoring = useRef(false)

  useEffect(() => {
    const y = scrollPositions.get(key) || 0
    let cancelled = false
    let timer = 0
    let attempts = 0

    const stopRestore = () => {
      cancelled = true
      restoring.current = false
      window.clearTimeout(timer)
    }

    // 页面内容可能是异步加载的，多次尝试直到能滚动到目标位置
    const applyScroll = () => {
      if (cancelled) return
      window.scrollTo(0, y)
      attempts += 1
      if (attempts < 30 && Math.abs(window.scrollY - y) > 2) {
        timer = window.setTimeout(applyScroll, 60)
      } else {
        restoring.current = false
      }
    }

    const onInteract = () => stopRestore()
    const onScroll = () => {
      if (!restoring.current) scrollPositions.set(key, window.scrollY)
    }

    restoring.current = true
    timer = window.setTimeout(applyScroll, 0)
    window.addEventListener('wheel', onInteract, { passive: true })
    window.addEventListener('touchstart', onInteract, { passive: true })
    window.addEventListener('mousedown', onInteract)
    window.addEventListener('scroll', onScroll, { passive: true })
    return () => {
      window.clearTimeout(timer)
      window.removeEventListener('wheel', onInteract)
      window.removeEventListener('touchstart', onInteract)
      window.removeEventListener('mousedown', onInteract)
      window.removeEventListener('scroll', onScroll)
      scrollPositions.set(key, window.scrollY)
    }
  }, [key])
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

  useScrollMemory()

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
    <div className="app">
      <AdCode ad={ads.top} position="top" onHeight={setTopAdHeight} />
      <div
        className="route-view"
        key={location.pathname}
        style={{
          paddingTop: topAdHeight ? topAdHeight + 'px' : undefined,
          paddingBottom: bottomAdHeight ? bottomAdHeight + 'px' : undefined
        }}
      >
        <Routes>
          <Route path="/" element={<Home />} />
          <Route path="/short" element={<Short />} />
          <Route path="/channel" element={<Channel />} />
          <Route path="/topics" element={<Topics />} />
          <Route path="/topic/:id" element={<Topic />} />
          <Route path="/ai" element={<Ai />} />
          <Route path="/guestbook" element={<Guestbook />} />
          <Route path="/member" element={<Member />} />
          <Route path="/member/profile" element={<MemberProfile />} />
          <Route path="/member/favorites" element={<MemberList type="favorites" />} />
          <Route path="/member/comments" element={<MemberList type="comments" />} />
          <Route path="/member/danmaku" element={<MemberList type="danmaku" />} />
          <Route path="/member/replies" element={<MemberList type="replies" />} />
          <Route path="/member/guestbook" element={<MemberList type="guestbook" />} />
          <Route path="/member/errors" element={<MemberList type="errors" />} />
          <Route path="/member/buys" element={<MemberList type="buys" />} />
          <Route path="/member/vip" element={<MemberVip />} />
          <Route path="/member/recharge" element={<MemberRecharge />} />
          <Route path="/member/distribution" element={<MemberDistribution />} />
          <Route path="/member/bind" element={<MemberBind />} />
          <Route path="/rank" element={<Rank />} />
          <Route path="/search" element={<Search />} />
          <Route path="/detail/:id" element={<Detail />} />
          <Route path="/play/:id" element={<Play />} />
          <Route path="/me" element={<Mine />} />
          <Route path="/login" element={<Login />} />
          <Route path="/register" element={<Register />} />
          <Route path="*" element={<Home />} />
        </Routes>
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

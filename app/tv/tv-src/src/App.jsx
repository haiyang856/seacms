import React, { useCallback, useEffect, useRef, useState } from 'react'
import { HashRouter, Link, Route, Routes, useLocation, useNavigate } from 'react-router-dom'
import { AppProvider, useApp } from './context/AppContext'
import Icon from './components/Icon'
import Home from './pages/Home'
import Library from './pages/Library'
import Rank from './pages/Rank'
import Search from './pages/Search'
import Detail from './pages/Detail'
import Player from './pages/Player'
import Mine from './pages/Mine'
import Settings from './pages/Settings'
import { moveFocus, rememberFocus, restorePageFocus, setCurrentFocusPath } from './utils/focus'
import { resolveAsset } from './api/client'
import { AppCodeAd, AppSplash } from './components/Promotions'

const META = {
  home: ['MUJING CINEMA', '为你精选'], library: ['EXPLORE', '片库'], rank: ['TOP CHARTS', '榜单'],
  search: ['FIND A STORY', '搜索'], mine: ['MY SPACE', '我的'], settings: ['PREFERENCES', '设置'],
  detail: ['FILM DETAILS', '影片详情'], player: ['NOW PLAYING', '正在播放']
}
const NAV = [
  ['home', '首页', 'home', '/'], ['search', '搜索', 'search', '/search'],
  ['library', '片库', 'grid', '/library'], ['rank', '榜单', 'trophy', '/rank'],
  ['mine', '我的', 'user', '/mine']
]

function parseRoute(pathname) {
  if (pathname === '/' || pathname === '') return { name: 'home', key: '/' }
  const parts = pathname.split('/').filter(Boolean)
  if (parts[0] === 'detail') return { name: 'detail', id: parts[1], key: pathname }
  if (parts[0] === 'play') return { name: 'player', id: parts[1], key: pathname }
  return { name: META[parts[0]] ? parts[0] : 'notfound', key: pathname }
}

function Chrome() {
  const location = useLocation()
  const navigate = useNavigate()
  const route = parseRoute(location.pathname)
  const { site, member, toast, appConfig, appDisabled, retrySite } = useApp()
  const [clock, setClock] = useState('--:--')
  const [splashVisible, setSplashVisible] = useState(false)
  const [splashChecked, setSplashChecked] = useState(false)
  const [bottomAdHeight, setBottomAdHeight] = useState(0)
  const lastPath = useRef('')
  const scrollMemory = useRef(new Map())
  const isPlayer = route.name === 'player'

  useEffect(() => {
    if (!appConfig || splashChecked || route.name !== 'home') return
    setSplashChecked(true)
    const splash = appConfig.splash
    if (!splash?.image) return
    const gap = Math.max(0, Math.min(720, Number(splash.gap) || 0))
    try {
      const last = Number(localStorage.getItem('mujing.tv.splash.at') || 0)
      if (gap <= 0 || !last || Date.now() - last >= gap * 3600000) setSplashVisible(true)
    } catch (error) {
      setSplashVisible(true)
    }
  }, [appConfig, splashChecked, route.name])

  useEffect(() => {
    const update = () => {
      const now = new Date()
      setClock(`${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`)
    }
    update()
    const timer = setInterval(update, 30000)
    return () => clearInterval(timer)
  }, [])

  useEffect(() => {
    document.body.dataset.route = route.name
    document.title = `${META[route.name]?.[1] || '页面不存在'} · ${appConfig?.name || site?.site_name || '幕境 TV'}`
    const previous = lastPath.current
    if (previous && previous !== location.pathname) {
      const rails = {}
      document.querySelectorAll('[data-rail]').forEach((rail) => { rails[rail.dataset.rail] = rail.scrollLeft })
      scrollMemory.current.set(previous, { y: window.scrollY, rails })
    }
    const saved = scrollMemory.current.get(location.pathname)
    window.scrollTo(0, saved?.y || 0)
    if (saved?.rails) requestAnimationFrame(() => {
      document.querySelectorAll('[data-rail]').forEach((rail) => {
        if (saved.rails[rail.dataset.rail] !== undefined) rail.scrollLeft = saved.rails[rail.dataset.rail]
      })
    })
    setCurrentFocusPath(location.pathname)
    const fallback = route.name === 'home' ? 'hero-play' : route.name === 'library' ? 'filter-type-0' : route.name === 'rank' ? 'rank-hot' : route.name === 'search' ? 'search-input' : route.name === 'mine' ? 'mine-library' : route.name === 'settings' ? 'setting-autoRotate' : route.name === 'detail' ? 'detail-play' : route.name === 'player' ? 'player-range' : ''
    restorePageFocus(location.pathname, fallback)
    lastPath.current = location.pathname
  }, [location.pathname, location.search, route.name, site?.site_name, appConfig?.name]) // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    const onFocus = (event) => {
      if (event.target?.dataset?.focusKey && !document.querySelector('.modal-backdrop')) rememberFocus(location.pathname, event.target.dataset.focusKey)
    }
    const onKey = (event) => {
      document.body.classList.add('using-keys')
      // 播放器、输入框或弹窗已处理的按键不再触发全局空间导航。
      if (event.defaultPrevented) return
      if (event.key === 'Tab') {
        const modal = document.querySelector('.modal-backdrop')
        if (modal) {
          const nodes = [...modal.querySelectorAll('a[href],button:not([disabled]),input')].filter((el) => el.offsetParent !== null)
          if (!nodes.length) return
          const first = nodes[0]
          const last = nodes[nodes.length - 1]
          if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus() }
          else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus() }
        }
        return
      }
      if (['Escape', 'GoBack', 'BrowserBack', 'MediaBack'].includes(event.key) || (event.key === 'Backspace' && !['INPUT', 'TEXTAREA'].includes(document.activeElement?.tagName))) {
        event.preventDefault()
        if (document.querySelector('.modal-backdrop')) {
          document.querySelector('[data-modal-close]')?.click()
        } else if (route.name === 'player') {
          navigate(`/detail/${route.id}`)
        } else if (window.history.length > 1 && route.name !== 'home') {
          navigate(-1)
        } else navigate('/')
        return
      }
      if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) {
        if (['INPUT', 'TEXTAREA', 'SELECT'].includes(event.target?.tagName) && ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) return
        if (route.name === 'player' && !document.querySelector('.modal-backdrop')) {
          if (event.key === 'ArrowDown' && document.activeElement?.id === 'player-range') return
          if (['ArrowLeft', 'ArrowRight'].includes(event.key) && document.activeElement?.id === 'player-range') return
        }
        event.preventDefault()
        moveFocus(event.key.replace('Arrow', '').toLowerCase())
      }
    }
    const onPointer = () => document.body.classList.remove('using-keys')
    document.addEventListener('focusin', onFocus)
    document.addEventListener('keydown', onKey)
    document.addEventListener('pointerdown', onPointer)
    return () => {
      document.removeEventListener('focusin', onFocus)
      document.removeEventListener('keydown', onKey)
      document.removeEventListener('pointerdown', onPointer)
    }
  }, [location.pathname, route.name, route.id, navigate])

  const activeNav = route.name === 'detail' ? 'library' : route.name
  if (appDisabled) return <div className="tv-app-disabled" role="alert">
    {appConfig?.icon ? <img src={resolveAsset(appConfig.icon)} alt="" /> : <span className="disabled-brand"><Icon name="brand" size={44} /></span>}
    <h1>{appConfig?.name || '影视大全'}暂未开放</h1>
    <p>管理员已关闭 APP / TV 服务，请稍后再试或联系站点管理员。</p>
    <button className="btn btn-primary focusable" type="button" onClick={retrySite} autoFocus>重新检查</button>
  </div>
  return <>
    {!isPlayer ? <header className="tv-header">
      <Link className="brand" to="/" aria-label={`${appConfig?.name || '幕境'}首页`} data-focus-key="brand"><span className="brand-mark">{appConfig?.icon ? <img className="brand-app-icon" src={resolveAsset(appConfig.icon)} alt="" /> : <Icon name="brand" size={32} />}</span><span className="brand-name">{appConfig?.name || '幕境'}<span>TV</span></span></Link>
      <nav className="main-nav" aria-label="主导航">{[...NAV, ['settings', '设置', 'settings', '/settings']].map(([name, label, icon, to]) => <Link key={name} className={`nav-item${activeNav === name ? ' is-active' : ''}`} to={to} data-nav={name} data-focus-key={`nav-${name}`} aria-current={activeNav === name ? 'page' : undefined}><span className="nav-icon"><Icon name={icon} size={23} /></span><span>{label}</span></Link>)}</nav>
      <div className="tv-header-tools"><span className="source-pill"><i />{site ? '已连接' : '连接中'}</span><span className="topbar-clock">{clock}</span><Link className="topbar-user focusable" to="/mine" data-focus-key="topbar-user"><span className="user-avatar">{member?.username?.slice(0, 1).toUpperCase() || 'T'}</span><span className="user-name">{member?.username || '访客'}</span></Link></div>
    </header> : null}
    {!isPlayer ? <div className={`workspace${appConfig?.ads?.top?.code ? ' has-top-ad' : ''}`} style={{ '--tv-bottom-ad': `${bottomAdHeight}px` }}>
      <AppCodeAd code={appConfig?.ads?.top?.code} position="top" />
      <main id="view" tabIndex={-1}>
        <Routes>
          <Route path="/" element={<Home />} />
          <Route path="/library" element={<Library />} />
          <Route path="/rank" element={<Rank />} />
          <Route path="/search" element={<Search />} />
          <Route path="/detail/:id" element={<Detail />} />
          <Route path="/play/:id/:source/:episode" element={<Player />} />
          <Route path="/mine" element={<Mine />} />
          <Route path="/settings" element={<Settings />} />
          <Route path="*" element={<div className="page-container"><div className="empty-state"><span className="empty-icon"><Icon name="film" size={34} /></span><h2>页面不存在</h2><p>请从左侧导航返回首页或片库。</p><Link className="btn btn-primary" to="/">返回首页</Link></div></div>} />
        </Routes>
      </main>
      <AppCodeAd code={appConfig?.ads?.bottom?.code} position="bottom" onHeight={setBottomAdHeight} />
    </div> : <main id="view"><Routes><Route path="/play/:id/:source/:episode" element={<Player />} /><Route path="*" element={<Player />} /></Routes></main>}
    <div className={`toast${toast ? ' is-visible' : ''}`} role="status" aria-live="polite" style={bottomAdHeight ? { bottom: `calc(2.4rem + ${bottomAdHeight}px)` } : undefined}>{toast}</div>
    {splashVisible && appConfig?.splash?.image ? <AppSplash splash={appConfig.splash} appName={appConfig.name} onClose={() => setSplashVisible(false)} /> : null}
  </>
}

export default function App() {
  return <AppProvider><HashRouter><Chrome /></HashRouter></AppProvider>
}

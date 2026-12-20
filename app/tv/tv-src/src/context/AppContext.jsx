import React, { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react'
import { apiGet, apiPost, ensureToken, getBootInfo, normalizeVideo, setCategoryNames } from '../api/client'
import { compactMovie, defaultSettings, loadLocal, saveLocal } from '../utils/storage'
import { configureImageCache, refreshImageCacheUsage } from '../utils/imageCache'

const AppContext = createContext(null)

export function AppProvider({ children }) {
  const initial = useMemo(() => {
    const loaded = loadLocal()
    // 在子组件读取图片前应用用户的缓存开关，避免启动瞬间读取旧副本。
    configureImageCache(loaded.settings.imageCacheSize)
    return loaded
  }, [])
  const [site, setSite] = useState(null)
  const [appConfig, setAppConfig] = useState(() => getBootInfo()?.app || null)
  const [appDisabled, setAppDisabled] = useState(false)
  const [types, setTypes] = useState([])
  const [filters, setFilters] = useState({ years: [], areas: [], langs: [], jqs: [] })
  const [siteLoading, setSiteLoading] = useState(true)
  const [siteError, setSiteError] = useState(null)
  const [siteRetry, setSiteRetry] = useState(0)

  const [member, setMember] = useState(null)
  const [authChecking, setAuthChecking] = useState(true)
  const [serverFavorites, setServerFavorites] = useState([])
  const [favoriteStates, setFavoriteStates] = useState({})
  const [favoriteBusy, setFavoriteBusy] = useState(0)
  const localRef = useRef(initial)
  const historyRef = useRef(initial.history)
  const [guestFavorites, setGuestFavorites] = useState(initial.guestFavorites)
  const [history, setHistory] = useState(initial.history)
  const [searches, setSearches] = useState(initial.searches)
  const [settings, setSettings] = useState(initial.settings)
  const [toast, setToast] = useState('')
  const toastTimer = useRef(0)

  const showToast = useCallback((message) => {
    window.clearTimeout(toastTimer.current)
    setToast(message)
    toastTimer.current = window.setTimeout(() => setToast(''), 2800)
  }, [])

  useEffect(() => {
    let alive = true
    setSiteLoading(true)
    setAppDisabled(false)
    ensureToken(siteRetry > 0).then(() => {
      if (!alive) return null
      const app = getBootInfo()?.app || null
      setAppConfig(app)
      if (app && app.enabled_tv === false) {
        setAppDisabled(true)
        setSiteLoading(false)
        return null
      }
      return apiGet('siteinfo', {}, { cache: 300 })
    }).then((data) => {
      if (!alive || !data) return
      const videoTypes = data?.video_types || []
      setSite(data?.site || {})
      setTypes(videoTypes)
      setFilters(data?.filter_options || {})
      setCategoryNames(videoTypes)
      setSiteError(null)
    }).catch((error) => {
      if (!alive) return
      if (error?.data?.app_status === 'disabled' || error?.code === 403 && error.message.includes('关闭')) {
        setAppDisabled(true)
      } else {
        setSiteError(error)
      }
    }).finally(() => { if (alive) setSiteLoading(false) })
    return () => { alive = false }
  }, [siteRetry])

  const loadFavorites = useCallback(async () => {
    try {
      const data = await apiGet('myfavorites', { page: 1, pagesize: 100 }, { cache: 0 })
      setServerFavorites((data?.list || []).map(normalizeVideo).filter((item) => item.id))
    } catch (error) {
      if (error.code !== 2001 && error?.data?.app_status !== 'disabled') showToast(error.message || '收藏列表读取失败')
    }
  }, [showToast])

  const refreshMember = useCallback(async (silent = false) => {
    if (!silent) setAuthChecking(true)
    try {
      const data = await apiGet('myinfo')
      setMember(data?.login ? data : null)
      if (data?.login) {
        await loadFavorites()
      }
      else { setServerFavorites([]); setFavoriteStates({}) }
      return data
    } catch (error) {
      // 只有明确未登录才清理会员状态；断网、超时和服务异常不能把用户“踢下线”。
      if (error?.code === 2001) {
        setMember(null)
        setServerFavorites([])
        setFavoriteStates({})
      }
      return null
    } finally {
      if (!silent) setAuthChecking(false)
    }
  }, [loadFavorites])

  useEffect(() => {
    if (appDisabled) return undefined
    refreshMember()
  }, [refreshMember, appDisabled])

  useEffect(() => {
    if (appDisabled) return undefined
    let checking = false
    const onVisible = () => {
      if (document.visibilityState === 'visible' && !checking) {
        checking = true
        refreshMember(true).finally(() => { checking = false })
      }
    }
    const timer = window.setInterval(onVisible, 30 * 60 * 1000)
    document.addEventListener('visibilitychange', onVisible)
    window.addEventListener('online', onVisible)
    return () => {
      window.clearInterval(timer)
      document.removeEventListener('visibilitychange', onVisible)
      window.removeEventListener('online', onVisible)
    }
  }, [refreshMember, appDisabled])

  useEffect(() => {
    // historyRef 始终是最新值，避免退出播放器时旧 state effect 覆盖刚写入的进度。
    localRef.current = { guestFavorites, history: historyRef.current, searches, settings }
    saveLocal(localRef.current)
  }, [guestFavorites, history, searches, settings])

  useEffect(() => {
    document.body.classList.toggle('reduce-motion', !!settings.reduceMotion)
  }, [settings.reduceMotion])

  useEffect(() => {
    configureImageCache(settings.imageCacheSize)
    refreshImageCacheUsage()
  }, [settings.imageCacheSize])

  const favoriteItems = member ? serverFavorites : guestFavorites.map((item) => normalizeVideo(item))
  const favoriteIds = useMemo(() => favoriteItems.map((item) => Number(item.id)), [favoriteItems])

  const isFavorite = useCallback((id) => {
    const numericId = Number(id)
    if (member && Object.prototype.hasOwnProperty.call(favoriteStates, numericId)) return !!favoriteStates[numericId]
    if (member) return serverFavorites.some((item) => item.id === numericId)
    return guestFavorites.some((item) => Number(item.id) === numericId)
  }, [member, serverFavorites, guestFavorites, favoriteStates])

  const checkFavoriteState = useCallback(async (id) => {
    if (!member) return isFavorite(id)
    try {
      const data = await apiGet('favorite', { action: 'state', vid: id })
      const favorited = !!data?.favorited
      setFavoriteStates((prev) => ({ ...prev, [id]: favorited }))
      return favorited
    } catch (error) {
      return isFavorite(id)
    }
  }, [member, isFavorite])

  const toggleFavorite = useCallback(async (video) => {
    if (!video?.id || favoriteBusy) return
    const id = video.id
    if (!member) {
      const exists = guestFavorites.some((item) => Number(item.id) === id)
      setGuestFavorites((prev) => exists ? prev.filter((item) => Number(item.id) !== id) : [compactMovie(video), ...prev].slice(0, 200))
      showToast(exists ? '已取消本机收藏' : '已收藏到本机，登录后可同步到账号')
      return
    }
    setFavoriteBusy(id)
    const exists = isFavorite(id)
    try {
      const data = await apiPost('favorite', { action: exists ? 'del' : 'add', vid: id })
      setFavoriteStates((prev) => ({ ...prev, [id]: !exists }))
      if (data?.favorited === false || exists) {
        setServerFavorites((prev) => prev.filter((item) => item.id !== id))
        showToast('已取消账号收藏')
      } else {
        setServerFavorites((prev) => [compactMovie(video), ...prev.filter((item) => item.id !== id)])
        showToast('已收藏到账号')
      }
    } catch (error) {
      if (error.code === 2001) showToast('登录状态已失效，请重新登录')
      else showToast(error.message || '收藏操作失败')
    } finally {
      setFavoriteBusy(0)
    }
  }, [member, guestFavorites, serverFavorites, favoriteBusy, isFavorite, showToast])

  const clearFavorites = useCallback(() => {
    if (!member) setGuestFavorites([])
  }, [member])

  const saveProgress = useCallback((video, progress) => {
    if (!video?.id) return
    const next = {
      ...historyRef.current,
      [video.id]: {
        ...(historyRef.current[video.id] || {}),
        ...compactMovie(video),
        ...progress,
        updated: Date.now()
      }
    }
    historyRef.current = next
    setHistory(next)
    // 播放退出时立即落盘，避免路由切换与 React effect 之间的时序造成进度丢失。
    localRef.current = { ...localRef.current, history: next }
    saveLocal(localRef.current)
  }, [])

  const removeHistory = useCallback((id) => {
    const next = { ...historyRef.current }
    delete next[id]
    historyRef.current = next
    setHistory(next)
  }, [])

  const clearHistory = useCallback(() => {
    historyRef.current = {}
    setHistory({})
  }, [])

  const addSearch = useCallback((keyword) => {
    const value = String(keyword || '').trim().slice(0, 40)
    if (!value) return
    setSearches((prev) => [value, ...prev.filter((item) => item !== value)].slice(0, 8))
  }, [])

  const clearSearches = useCallback(() => setSearches([]), [])

  const updateSettings = useCallback((key, value) => {
    setSettings((prev) => ({ ...prev, [key]: value === undefined ? !prev[key] : value }))
  }, [])

  const resetSettings = useCallback(() => setSettings({ ...defaultSettings }), [])

  const logout = useCallback(async () => {
    try { await apiPost('logout', {}) } catch (error) { /* 本地仍退出 */ }
    setMember(null)
    setServerFavorites([])
    setFavoriteStates({})
    showToast('已退出账号，本机收藏与观看记录仍保留')
  }, [showToast])

  const retrySite = useCallback(() => setSiteRetry((n) => n + 1), [])

  const brandName = String(appConfig?.name_tv || site?.site_name || '本站').trim() || '本站'

  const value = {
    site, types, filters, siteLoading, siteError, retrySite, brandName,
    appConfig, appDisabled, member, authChecking, refreshMember, logout,
    favoriteItems, favoriteIds, favoriteStates, isFavorite, checkFavoriteState, toggleFavorite, clearFavorites, favoriteBusy,
    history, saveProgress, removeHistory, clearHistory,
    searches, addSearch, clearSearches,
    settings, updateSettings, resetSettings,
    toast, showToast
  }

  return <AppContext.Provider value={value}>{children}</AppContext.Provider>
}

export function useApp() {
  const context = useContext(AppContext)
  if (!context) throw new Error('useApp must be used inside AppProvider')
  return context
}

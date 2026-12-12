import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { apiGet, apiPost, formatTime, normalizeVideo } from '../api/client'
import { parsePlaySources, isHls, isNativeVideo, playableUrl } from '../utils/play'
import { useApp } from '../context/AppContext'
import useRemote from '../hooks/useRemote'
import Icon from '../components/Icon'
import Modal from '../components/Modal'
import { focusByKey, moveFocus } from '../utils/focus'
import { leavePlayer, replaceEpisode } from '../utils/navigation'
import TvDanmakuPanel from '../components/TvDanmakuPanel'
import RemotePairing from '../components/RemotePairing'
import { createVideoPlayer, setMediaSource, createDanmaku, createAdScheduler, destroyPlayer } from '../utils/playerBridge'
import { PasswordModal, PurchaseModal, TrialCountdown, EpisodeAccessBadge } from '../components/PlaybackAccess'
import { episodeAccess, normalizeAccess, trialSeconds } from '../utils/access'

export default function Player() {
  const { id, source: sourceParam, episode: episodeParam } = useParams()
  const requestedSourceIndex = Math.max(0, Number(sourceParam) || 0)
  const requestedEpisodeIndex = Math.max(0, Number(episodeParam) || 0)
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const { history, saveProgress, settings, showToast, appConfig, member, refreshMember } = useApp()
  const { data, loading, error, reload } = useRemote(() => apiGet('videodetail', { id }, { cache: 30 }), [id])
  const video = useMemo(() => data ? normalizeVideo(data) : null, [data])
  const sources = useMemo(() => parsePlaySources(data?.playdata || data?.v_playdata), [data])
  const sourceIndex = sources[requestedSourceIndex] ? requestedSourceIndex : 0
  const source = sources[sourceIndex] || sources[0] || null
  const episodeIndex = source ? Math.min(requestedEpisodeIndex, Math.max(0, source.episodes.length - 1)) : requestedEpisodeIndex
  const episode = source?.episodes[Math.min(episodeIndex, Math.max(0, (source?.episodes.length || 1) - 1))] || null
  const url = episode ? playableUrl(episode.url) : ''
  const [access, setAccess] = useState(null)
  const [accessLoading, setAccessLoading] = useState(true)
  const [accessError, setAccessError] = useState('')
  const [password, setPassword] = useState('')
  const [passwordBusy, setPasswordBusy] = useState(false)
  const [passwordError, setPasswordError] = useState('')
  const [purchaseOpen, setPurchaseOpen] = useState(false)
  const [purchaseBusy, setPurchaseBusy] = useState(false)
  const [purchaseError, setPurchaseError] = useState('')
  const originalEpisodeIndex = episode?.index ?? episodeIndex
  const accessEpisode = useMemo(() => episodeAccess(access, sourceIndex, originalEpisodeIndex), [access, sourceIndex, originalEpisodeIndex])
  const passwordRequired = !!accessEpisode.password_required || (!access?.sources?.length && !!access?.password_required)
  const passwordLocked = passwordRequired && !access?.password_unlocked
  const needsPurchase = !!accessEpisode.chargeable && !accessEpisode.accessible
  const trialLimit = trialSeconds(access, accessEpisode)
  const canPlayMedia = !!access && !accessLoading && !passwordLocked && (!needsPurchase || trialLimit > 0 || accessEpisode.accessible)
  const accessRef = useRef({ needsPurchase, trialLimit, passwordLocked })
  accessRef.current = { needsPurchase, trialLimit, passwordLocked }
  const trialEndedRef = useRef(false)

  const shellRef = useRef(null)
  const videoRef = useRef(null)
  const mediaHostRef = useRef(null)
  const playerRef = useRef(null)
  const danmakuRef = useRef(null)
  const adsRef = useRef(null)
  const [dmEngine, setDmEngine] = useState(null)
  const [dmPanelOpen, setDmPanelOpen] = useState(false)
  const [dmRemoteOpen, setDmRemoteOpen] = useState(false)
  const dmPairRef = useRef(null)
  const hlsRef = useRef(null)
  const lastSaveRef = useRef(0)
  const endedRef = useRef(false)
  const resumeRef = useRef(0)
  const [ready, setReady] = useState(false)
  const [playing, setPlaying] = useState(false)
  const [playerError, setPlayerError] = useState('')
  const [currentTime, setCurrentTime] = useState(0)
  const [duration, setDuration] = useState(0)
  const [volume, setVolume] = useState(1)
  const [muted, setMuted] = useState(false)
  const [speed, setSpeed] = useState(1)
  const [showEpisodes, setShowEpisodes] = useState(false)
  const [idle, setIdle] = useState(false)
  const [attempt, setAttempt] = useState(0)
  const [exitPrompt, setExitPrompt] = useState(false)
  const [seekFeedback, setSeekFeedback] = useState(null)
  const adVisible = false
  const idleTimer = useRef(0)
  const nextTimer = useRef(0)
  const exitTimer = useRef(0)
  const seekTimer = useRef(0)
  const exitArmedRef = useRef(false)

  useEffect(() => {
    let alive = true
    setAccessLoading(true)
    setAccessError('')
    apiGet('videoaccess', { id }, { cache: 0 }).then((result) => {
      if (alive) setAccess(normalizeAccess(result))
    }).catch((err) => {
      if (alive) setAccessError(err.message || '观看权限读取失败')
    }).finally(() => { if (alive) setAccessLoading(false) })
    return () => { alive = false }
  }, [id, member?.id])

  useEffect(() => {
    if (data?.access) setAccess((prev) => prev || normalizeAccess(data))
  }, [data])

  useEffect(() => {
    const saved = history[id]
    const remembered = saved?.source === sourceIndex && saved?.episode === episodeIndex && saved.position > 5 && (!saved.duration || saved.position < saved.duration * .94) ? saved.position : 0
    const dmTime = Math.max(0, Number(searchParams.get('dmtime')) || 0)
    resumeRef.current = dmTime > 0 ? dmTime : (accessRef.current.needsPurchase && accessRef.current.trialLimit > 0 ? 0 : remembered)
    endedRef.current = false
    trialEndedRef.current = false
    setPurchaseOpen(false)
    setPurchaseError('')
    setPassword('')
    setPasswordError('')
    setCurrentTime(resumeRef.current)
    setPlayerError('')
    setReady(false)
  }, [id, sourceIndex, episodeIndex]) // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    if (!access || accessLoading) return
    const el = videoRef.current
    if (passwordLocked || (needsPurchase && trialLimit <= 0)) {
      el?.pause()
      if (el && trialLimit <= 0) { try { el.currentTime = 0 } catch (error) { /* metadata 未就绪 */ } }
      if (needsPurchase && trialLimit <= 0) setPurchaseOpen(true)
    } else if (needsPurchase && trialLimit > 0) {
      if (el && el.currentTime >= trialLimit) {
        el.pause()
        try { el.currentTime = trialLimit } catch (error) { /* ignore */ }
        trialEndedRef.current = true
        setPurchaseOpen(true)
      }
    }
  }, [access, accessLoading, passwordLocked, needsPurchase, trialLimit])

  const save = useCallback((force = false) => {
    const el = videoRef.current
    if (!el || !video || !episode || !Number.isFinite(el.currentTime) || el.currentTime < 1) return
    const now = Date.now()
    if (!force && now - lastSaveRef.current < 4500) return
    lastSaveRef.current = now
    saveProgress(video, {
      source: sourceIndex,
      episode: episodeIndex,
      episodeName: episode.name,
      position: el.currentTime,
      duration: Number.isFinite(el.duration) ? el.duration : 0,
      url: episode.url
    })
  }, [video, episode, sourceIndex, episodeIndex, saveProgress])

  const showControls = useCallback(() => {
    setIdle(false)
    window.clearTimeout(idleTimer.current)
    const el = videoRef.current
    if (el && !el.paused && !el.ended) {
      idleTimer.current = window.setTimeout(() => {
        if (!document.querySelector('.modal-backdrop') && !document.activeElement?.closest?.('.episode-drawer')) setIdle(true)
      }, 5000)
    }
  }, [])

  const disarmExit = useCallback(() => {
    exitArmedRef.current = false
    window.clearTimeout(exitTimer.current)
    setExitPrompt(false)
  }, [])
  const armExit = useCallback(() => {
    exitArmedRef.current = true
    setExitPrompt(true)
    window.clearTimeout(exitTimer.current)
    exitTimer.current = window.setTimeout(() => {
      exitArmedRef.current = false
      setExitPrompt(false)
    }, 5000)
  }, [])

  const seekBy = useCallback((delta) => {
    const el = videoRef.current
    if (!el || !Number.isFinite(el.duration)) return
    const trialCap = accessRef.current.needsPurchase ? accessRef.current.trialLimit : 0
    if (trialCap > 0 && el.currentTime >= trialCap) { setPurchaseOpen(true); return }
    const next = Math.round(Math.max(0, Math.min(trialCap > 0 ? trialCap : Math.max(0, el.duration - 0.5), el.currentTime + delta)))
    el.currentTime = next
    setCurrentTime(next)
    setDuration(el.duration || 0)
    setSeekFeedback({ delta, position: next, duration: el.duration || 0 })
    window.clearTimeout(seekTimer.current)
    seekTimer.current = window.setTimeout(() => setSeekFeedback(null), 2000)
    disarmExit()
    showControls()
    if (!document.activeElement?.closest?.('.player-controls, .player-top, .player-progress-row')) {
      requestAnimationFrame(() => focusByKey('player-range'))
    }
  }, [showControls, disarmExit])

  useEffect(() => () => {
    window.clearTimeout(exitTimer.current)
    window.clearTimeout(seekTimer.current)
  }, [])

  const exitResetRef = useRef('')
  useEffect(() => {
    const routeKey = `${id}:${sourceIndex}:${episodeIndex}`
    if (exitResetRef.current && exitResetRef.current !== routeKey) disarmExit()
    exitResetRef.current = routeKey
  }, [id, sourceIndex, episodeIndex]) // eslint-disable-line react-hooks/exhaustive-deps

  const handleBack = useCallback(() => {
    if (dmPanelOpen) { setDmPanelOpen(false); requestAnimationFrame(() => focusByKey('player-danmaku')); return true }
    if (showEpisodes || document.querySelector('.modal-backdrop') || adVisible || passwordLocked || purchaseOpen) return false
    if (!idle) {
      setIdle(true)
      window.clearTimeout(idleTimer.current)
      if (document.activeElement?.closest?.('.player-controls, .player-top, .player-progress-row')) {
        document.activeElement?.blur?.()
      }
      armExit()
      return true
    }
    if (!exitArmedRef.current) {
      armExit()
      return true
    }
    window.clearTimeout(exitTimer.current)
    save(true)
    leavePlayer(navigate, id)
    return true
  }, [idle, showEpisodes, adVisible, passwordLocked, purchaseOpen, armExit, navigate, id, save, dmPanelOpen])

  useEffect(() => {
    const onBack = (event) => {
      if (event.defaultPrevented) return
      if (handleBack()) {
        event.preventDefault()
        event.stopPropagation()
      }
    }
    window.addEventListener('tv:player-back', onBack)
    return () => window.removeEventListener('tv:player-back', onBack)
  }, [handleBack])

  useEffect(() => {
    const host = mediaHostRef.current
    if (!host || !url || adVisible || !canPlayMedia) return undefined
    let cancelled = false
    let mediaExtras = {}
    if (!playerRef.current) playerRef.current = createVideoPlayer(host, { controls: false, onMediaElement: (media) => { videoRef.current = media } })
    const player = playerRef.current
    const el = videoRef.current
    setPlayerError('')
    setReady(false)
    const onLoaded = () => {
      setDuration(el.duration || 0)
      if (resumeRef.current > 0 && resumeRef.current < el.duration) el.currentTime = resumeRef.current
      if (accessRef.current.needsPurchase && accessRef.current.trialLimit > 0 && el.currentTime >= accessRef.current.trialLimit) {
        el.currentTime = Math.max(0, accessRef.current.trialLimit - .2)
      }
      el.playbackRate = speed
      setReady(true)
      el.play().catch(() => {})
    }
    const onTime = () => {
      const limit = accessRef.current.needsPurchase ? accessRef.current.trialLimit : 0
      if (limit > 0 && el.currentTime >= limit) {
        el.pause()
        try { el.currentTime = limit } catch (error) { /* ignore */ }
        if (!trialEndedRef.current) {
          trialEndedRef.current = true
          setPurchaseError('')
          setPurchaseOpen(true)
        }
      }
      setCurrentTime(el.currentTime || 0)
      if (el.duration) setDuration(el.duration)
      save()
    }
    const onSeeked = () => {
      const limit = accessRef.current.needsPurchase ? accessRef.current.trialLimit : 0
      if (limit > 0 && el.currentTime > limit) {
        try { el.currentTime = limit } catch (error) { /* ignore */ }
        el.pause()
        trialEndedRef.current = true
        setPurchaseOpen(true)
      }
      save(true)
    }
    const onPlay = () => { setPlaying(true); showControls() }
    const onPause = () => { setPlaying(false); showControls(); save(true) }
    const onWaiting = () => setReady(false)
    const onPlaying = () => { setReady(true); setPlayerError('') }
    const onError = () => { if (!cancelled) { setReady(true); setPlayerError('当前线路无法播放，可切换其他线路或稍后重试。') } }
    const onEnded = () => {
      setPlaying(false)
      save(true)
      if (endedRef.current) return
      endedRef.current = true
      const gate = accessRef.current
      if (!gate.needsPurchase && !gate.passwordLocked && settings.autoplayNext && source && episodeIndex < source.episodes.length - 1) {
        showToast(`即将播放${source.episodes[episodeIndex + 1].name}`)
        window.clearTimeout(nextTimer.current)
        nextTimer.current = window.setTimeout(() => replaceEpisode(navigate, `/play/${id}/${sourceIndex}/${episodeIndex + 1}`), 1300)
      } else showToast('本集播放结束')
    }
    el.addEventListener('loadedmetadata', onLoaded)
    el.addEventListener('timeupdate', onTime)
    el.addEventListener('seeked', onSeeked)
    el.addEventListener('play', onPlay)
    el.addEventListener('pause', onPause)
    el.addEventListener('waiting', onWaiting)
    el.addEventListener('playing', onPlaying)
    el.addEventListener('canplay', onPlaying)
    el.addEventListener('error', onError)
    el.addEventListener('ended', onEnded)

    setMediaSource(player, url).then((extras) => {
      if (cancelled) return
      mediaExtras = extras || {}
      setReady(true)
      el.play().catch(() => {})
    }).catch(() => { if (!cancelled) onError() })
    const onVisibility = () => { if (document.hidden) { el.pause(); save(true) } }
    document.addEventListener('visibilitychange', onVisibility)
    return () => {
      cancelled = true
      // 卸载阶段 videoRef 可能已被 React 置空，必须使用 effect 捕获的元素实例。
      if (video && episode && Number.isFinite(el.currentTime) && el.currentTime >= 1) {
        saveProgress(video, {
          source: sourceIndex,
          episode: episodeIndex,
          episodeName: episode.name,
          position: el.currentTime,
          duration: Number.isFinite(el.duration) ? el.duration : 0,
          url: episode.url
        })
      }
      window.clearTimeout(idleTimer.current)
      document.removeEventListener('visibilitychange', onVisibility)
      el.removeEventListener('loadedmetadata', onLoaded)
      el.removeEventListener('timeupdate', onTime)
      el.removeEventListener('seeked', onSeeked)
      el.removeEventListener('play', onPlay)
      el.removeEventListener('pause', onPause)
      el.removeEventListener('waiting', onWaiting)
      el.removeEventListener('playing', onPlaying)
      el.removeEventListener('canplay', onPlaying)
      el.removeEventListener('error', onError)
      el.removeEventListener('ended', onEnded)
      if (hlsRef.current) { hlsRef.current.destroy(); hlsRef.current = null }
      if (mediaExtras.flv) mediaExtras.flv.destroy()
      if (mediaExtras.dash) mediaExtras.dash.reset()
      window.clearTimeout(nextTimer.current)
      el.pause()
      player.reset()
      videoRef.current = null
    }
  }, [url, attempt, adVisible, canPlayMedia]) // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => () => {
    danmakuRef.current?.destroy()
    adsRef.current?.destroy()
    if (playerRef.current) destroyPlayer(playerRef.current)
  }, [])

  useEffect(() => {
    const el = videoRef.current
    const container = shellRef.current
    if (!el || !container || !canPlayMedia || !episode) return undefined
    let cancelled = false
    const pool = { vid: Number(id), source_no: Number(source?.source_no ?? sourceIndex), episode_no: originalEpisodeIndex }
    createDanmaku({ ...pool, api: 'danmaku', terminal: 'tv', video: el, container, uid: Number(member?.id || 0), currentUser: member?.username || '' }).then((engine) => {
      if (cancelled) { engine.destroy(); return }
      danmakuRef.current = engine
      setDmEngine(engine)
    }).catch(() => {})
    createAdScheduler({ ...pool, api: 'playerads', terminal: 'tv', video: el, mediaContainer: container,
      onResume: (_slot, state) => { if (state?.resume) el.play().catch(() => {}) },
      onNavigate: (href) => { if (href.startsWith('/')) navigate(href) },
      canPlay: () => !passwordLocked && !purchaseOpen && !trialEndedRef.current
    }).then((scheduler) => {
      if (cancelled) { scheduler.destroy(); return }
      adsRef.current = scheduler
      scheduler.load(pool)
    }).catch(() => {})
    const onSeeked = () => danmakuRef.current?.seek()
    const onPair = (event) => { dmPairRef.current = event.detail || null }
    window.addEventListener('sea-dm-pair', onPair)
    el.addEventListener('seeked', onSeeked)
    return () => {
      cancelled = true
      window.removeEventListener('sea-dm-pair', onPair)
      el.removeEventListener('seeked', onSeeked)
      danmakuRef.current?.destroy()
      adsRef.current?.destroy()
      danmakuRef.current = null
      adsRef.current = null
      setDmEngine(null)
    }
  }, [id, sourceIndex, originalEpisodeIndex, url, canPlayMedia, Boolean(episode), member?.id])

  useEffect(() => {
    const onKey = (event) => {
      if (dmPanelOpen) return
      if (event.defaultPrevented || showEpisodes || adVisible || document.querySelector('.modal-backdrop')) return
      const isBack = ['Escape', 'GoBack', 'BrowserBack', 'MediaBack'].includes(event.key) || event.key === 'Backspace'
      if (exitArmedRef.current && !isBack) disarmExit()
      const el = videoRef.current
      if (!el) return
      if (idle && ['ArrowUp', 'ArrowDown'].includes(event.key)) {
        event.preventDefault()
        event.stopPropagation()
        showControls()
        requestAnimationFrame(() => focusByKey(event.key === 'ArrowUp' ? 'player-range' : 'player-toggle'))
        return
      }
      if (['AudioVolumeUp', 'VolumeUp'].includes(event.key)) { event.preventDefault(); el.volume = Math.min(1, el.volume + .1); showToast(`音量 ${Math.round(el.volume * 100)}%`); return }
      if (['AudioVolumeDown', 'VolumeDown'].includes(event.key)) { event.preventDefault(); el.volume = Math.max(0, el.volume - .1); showToast(`音量 ${Math.round(el.volume * 100)}%`); return }
      if (['AudioVolumeMute', 'VolumeMute'].includes(event.key)) { event.preventDefault(); el.muted = !el.muted; setMuted(el.muted); return }
      if (event.key === 'ArrowDown' && document.activeElement?.id === 'player-range') { event.preventDefault(); focusByKey('player-toggle'); return }
      if (event.key === 'ArrowUp' && document.activeElement?.closest?.('.player-controls')) { event.preventDefault(); focusByKey('player-range'); return }
      if (['ArrowLeft', 'ArrowRight'].includes(event.key)) {
        const onRange = document.activeElement?.id === 'player-range'
        if (idle || onRange || !document.activeElement?.closest?.('button,select,input')) {
          event.preventDefault()
          event.stopPropagation()
          seekBy(event.key === 'ArrowLeft' ? -10 : 10)
          return
        }
      }
      if (['Enter', ' '].includes(event.key) && (!document.activeElement?.closest?.('.player-controls, .player-top') || idle)) {
        if (event.key === ' ' || event.key === 'Enter') {
          event.preventDefault()
          event.stopPropagation()
          togglePlay()
          return
        }
      }
      if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key) && event.target?.tagName !== 'SELECT') {
        event.preventDefault()
        event.stopPropagation()
        moveFocus(event.key.replace('Arrow', '').toLowerCase())
      }
    }
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [showEpisodes, showControls, showToast, adVisible, idle, seekBy, disarmExit, armExit, dmPanelOpen])

  const togglePlay = () => {
    const el = videoRef.current
    if (!el || accessRef.current.passwordLocked) return
    if (accessRef.current.needsPurchase && accessRef.current.trialLimit <= 0) { setPurchaseOpen(true); return }
    if (el.paused && accessRef.current.needsPurchase && accessRef.current.trialLimit > 0 && el.currentTime >= accessRef.current.trialLimit) { setPurchaseOpen(true); return }
    if (el.paused) el.play().catch(() => showToast('请再次按确认键开始播放'))
    else el.pause()
    showControls()
  }
  const seek = (value) => {
    const el = videoRef.current
    if (!el || !Number.isFinite(el.duration)) return
    const requested = Math.round(Number(value))
    const trialCap = accessRef.current.needsPurchase ? accessRef.current.trialLimit : 0
    const next = trialCap > 0 ? Math.min(requested, trialCap) : requested
    const delta = Math.round(next - el.currentTime)
    el.currentTime = next
    setCurrentTime(el.currentTime)
    if (Math.abs(delta) >= 1) {
      setSeekFeedback({ delta, position: next, duration: el.duration || 0 })
      window.clearTimeout(seekTimer.current)
      seekTimer.current = window.setTimeout(() => setSeekFeedback(null), 2000)
      disarmExit()
      showControls()
    }
  }
  const changeVolume = (delta) => {
    const el = videoRef.current
    if (!el) return
    el.volume = Math.max(0, Math.min(1, el.volume + delta))
    el.muted = false
    setVolume(el.volume)
    setMuted(false)
  }
  const toggleMute = () => {
    const el = videoRef.current
    if (!el) return
    el.muted = !el.muted
    setMuted(el.muted)
  }
  const cycleSpeed = () => {
    const speeds = [1, 1.25, 1.5, 2]
    const next = speeds[(speeds.indexOf(speed) + 1) % speeds.length]
    setSpeed(next)
    if (videoRef.current) videoRef.current.playbackRate = next
    showToast(`播放速度 ${next}×`)
  }
  const fullscreen = () => {
    if (!document.fullscreenElement) document.documentElement.requestFullscreen?.().catch(() => showToast('当前浏览器不支持全屏'))
    else document.exitFullscreen?.()
  }
  const retry = () => {
    setPlayerError('')
    if (hlsRef.current) { hlsRef.current.destroy(); hlsRef.current = null }
    setAttempt((value) => value + 1)
  }
  const goDetail = () => leavePlayer(navigate, id)

  const unlockPassword = async (event) => {
    event?.preventDefault()
    if (passwordBusy || !password) { if (!password) setPasswordError('请输入播放密码'); return }
    setPasswordBusy(true)
    setPasswordError('')
    try {
      await apiPost('unlockplaypassword', { id, vid: id, password })
      setAccess((prev) => ({ ...(prev || {}), password_required: true, password_unlocked: true }))
      showToast('密码正确，已解锁本影片')
    } catch (err) {
      setPasswordError(err.message || '密码不正确，请重新输入')
    } finally {
      setPasswordBusy(false)
    }
  }

  const buyEpisode = async () => {
    if (purchaseBusy) return
    if (!member) { showToast('请先登录后购买'); navigate('/mine'); return }
    if (accessEpisode.accessible) { setPurchaseOpen(false); return }
    if (Number(access?.points || 0) < Number(accessEpisode.price || access?.money || 0)) {
      navigate('/member-center')
      return
    }
    setPurchaseBusy(true)
    setPurchaseError('')
    try {
      const result = await apiPost('buyvideo', { vid: id, episode: originalEpisodeIndex, source: sourceIndex })
      if (result?.access) setAccess(normalizeAccess(result.access))
      setAccess((prev) => ({ ...(prev || {}), points: result?.points ?? prev?.points }))
      await refreshMember()
      trialEndedRef.current = false
      setPurchaseOpen(false)
      showToast(result?.purchased_now === false ? '本集已购买，无需重复支付' : '购买成功，正在播放完整版')
      const el = videoRef.current
      if (el) {
        if (el.currentTime >= (trialLimit || 0)) el.currentTime = Math.max(0, trialLimit - .2)
        el.play().catch(() => { setReady(true) })
      }
    } catch (err) {
      setPurchaseError(err.message || '购买失败，请稍后重试')
      if (err?.data?.access) setAccess(normalizeAccess(err.data.access))
    } finally {
      setPurchaseBusy(false)
    }
  }

  if (loading && !video) return <div className="player-loading-page"><span className="spinner" /><p>正在读取播放地址…</p></div>
  if (error || !video) return <div className="player-error player-error-static"><Icon name="film" size={42} /><h2>无法读取影片</h2><p>{error?.message || '影片不存在'}</p><div><button className="btn btn-primary focusable" onClick={reload}>重新加载</button><button className="btn btn-quiet focusable" onClick={goDetail}>返回详情</button></div></div>
  if (!sources.length || !episode) return <div className="player-error player-error-static"><Icon name="film" size={42} /><h2>暂无可播放地址</h2><p>该影片还没有添加播放数据，请返回详情选择其他影片。</p><div><button className="btn btn-primary focusable" onClick={goDetail}>返回详情</button></div></div>

  return <div ref={shellRef} className={`player-shell${idle ? ' is-idle' : ''}`} onMouseMove={showControls}>
    <div ref={mediaHostRef} id="player-media-host" className="player-media-host" />
    <div className="player-shade" />
    {needsPurchase && trialLimit > 0 && !purchaseOpen ? <TrialCountdown seconds={Math.max(0, trialLimit - currentTime)} /> : null}
    {seekFeedback ? <div className="player-seek-feedback" role="status" aria-live="polite">
      <span className="player-seek-icon"><Icon name={seekFeedback.delta < 0 ? 'left' : 'right'} size={34} /></span>
      <strong>{seekFeedback.delta < 0 ? '快退' : '快进'} {Math.abs(Math.round(seekFeedback.delta))} 秒</strong>
      <span>{formatTime(seekFeedback.position)} <i>/</i> {formatTime(seekFeedback.duration)}</span>
      <em>{seekFeedback.delta < 0 ? '−' : '+'}{Math.abs(Math.round(seekFeedback.delta))}s</em>
    </div> : null}
    {exitPrompt ? <div className="player-exit-prompt" role="status"><Icon name="left" size={20} />再按一次返回键退出播放</div> : null}
    <header className="player-top" aria-hidden={idle ? 'true' : undefined}>
      <button className="icon-button player-back focusable" type="button" onClick={goDetail} data-focus-key="player-back" aria-label="返回详情"><Icon name="left" size={26} /></button>
      <div><h1>{video.title}</h1><p>{source.name} · {episode.name}{source.episodes.length > 1 ? ` · 第 ${episodeIndex + 1}/${source.episodes.length} 集` : ''} · 本机续播</p></div>
    </header>
    {!ready && !playerError ? <div className="player-loading"><span className="spinner" /></div> : null}
    {!playing && ready && !playerError ? <div className="player-center"><button className="big-play focusable" type="button" onClick={togglePlay} data-focus-key="player-big-play" aria-label="播放"><Icon name="play" size={38} /></button></div> : null}
    <div className="player-bottom" aria-hidden={idle ? 'true' : undefined}>
      <div className="player-progress-row"><span className="player-time">{formatTime(currentTime)}</span><input id="player-range" className="player-range focusable" type="range" min="0" max={duration || 100} step="1" value={currentTime} style={{ '--progress': `${duration ? currentTime / duration * 100 : 0}%` }} onChange={(e) => seek(e.target.value)} data-focus-key="player-range" aria-label="播放进度" /><span className="player-time">{formatTime(duration)}</span></div>
      <div className="player-controls">
        <button className="player-control player-control-main focusable" type="button" onClick={togglePlay} data-focus-key="player-toggle" aria-label="暂停或播放"><Icon name={playing ? 'pause' : 'play'} size={25} /></button>
        {source.episodes.length > 1 ? <>
          <button className="player-control focusable" type="button" onClick={() => episodeIndex > 0 && replaceEpisode(navigate, `/play/${id}/${sourceIndex}/${episodeIndex - 1}`)} data-focus-key="player-prev" disabled={episodeIndex <= 0} aria-label="上一集"><Icon name="prev" /></button>
          <button className="player-control focusable" type="button" onClick={() => episodeIndex < source.episodes.length - 1 && replaceEpisode(navigate, `/play/${id}/${sourceIndex}/${episodeIndex + 1}`)} data-focus-key="player-next" disabled={episodeIndex >= source.episodes.length - 1} aria-label="下一集"><Icon name="next" /></button>
          <button className="player-control focusable" type="button" onClick={() => setShowEpisodes(true)} data-focus-key="player-episodes"><Icon name="list" /><span className="control-label">选集</span></button>
        </> : null}
        <button className="player-control focusable" type="button" onClick={() => { setDmPanelOpen(true); showControls() }} data-focus-key="player-danmaku" aria-label="弹幕"><Icon name="comment" /><span className="control-label">弹幕</span></button>
        <button className="player-control focusable" type="button" onClick={toggleMute} data-focus-key="player-mute" aria-label="静音"><Icon name={muted || volume === 0 ? 'mute' : 'volume'} /></button>
        <button className="player-control focusable" type="button" onClick={cycleSpeed} data-focus-key="player-speed"><span id="player-speed">{speed.toFixed(2).replace(/0$/, '')}×</span></button>
        <span className="player-control-spacer" />
        <span className="player-hint">← → 快退 / 快进 10 秒 · 确认键暂停 · 返回键隐藏控制栏</span>
        {sources.length > 1 ? <select className="player-source-select focusable" value={sourceIndex} onChange={(e) => replaceEpisode(navigate, `/play/${id}/${Number(e.target.value)}/0`)} data-focus-key="player-source" aria-label="切换线路">{sources.map((item, index) => <option key={item.name} value={index}>{item.name}</option>)}</select> : null}
        <button className="player-control focusable" type="button" onClick={fullscreen} data-focus-key="player-fullscreen" aria-label="全屏"><Icon name="fullscreen" /></button>
      </div>
    </div>
    {playerError ? <div className="player-error"><Icon name="film" size={38} /><h2>暂时无法播放</h2><p>{playerError}</p><div><button className="btn btn-primary focusable" onClick={retry} data-focus-key="player-retry">重新加载</button>{sources.length > 1 ? <button className="btn btn-quiet focusable" onClick={() => replaceEpisode(navigate, `/play/${id}/${(sourceIndex + 1) % sources.length}/0`)}>切换下一线路</button> : null}<button className="btn btn-quiet focusable" onClick={goDetail}>返回详情</button></div></div> : null}
    <TvDanmakuPanel engine={dmEngine} visible={dmPanelOpen && !dmRemoteOpen} onClose={() => { setDmPanelOpen(false); requestAnimationFrame(() => focusByKey('player-danmaku')) }} onToast={showToast} onScan={() => setDmRemoteOpen(true)} />
    {dmRemoteOpen ? <RemotePairing scope="danmaku" continuous pool={{ vid: id, source_no: source?.source_no ?? sourceIndex, episode_no: originalEpisodeIndex, episode_name: episode?.name || '' }} showToast={showToast}
      onClose={() => { setDmRemoteOpen(false); dmPairRef.current = null }}
      onCommand={async (command) => {
        if (command?.type !== 'danmaku' || !danmakuRef.current) return
        let ok = false
        let message = '发送失败'
        try {
          const result = await danmakuRef.current.send(command.payload)
          ok = true
          message = result.result === 'pending' ? '已提交审核' : '发送成功'
          showToast(message)
        } catch (err) { message = err.message || '发送失败'; showToast(message) }
        const pair = dmPairRef.current
        if (pair?.session && pair?.tv_token) {
          const url = new URL('./remote.php', document.baseURI)
          url.searchParams.set('action', 'result')
          url.searchParams.set('session', pair.session)
          url.searchParams.set('token', pair.tv_token)
          const body = new URLSearchParams({ ok: ok ? '1' : '0', message })
          fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' }, body }).catch(() => {})
        }
      }} /> : null}
    {passwordLocked ? <PasswordModal videoId={id} access={access} password={password} setPassword={setPassword} busy={passwordBusy} error={passwordError} onSubmit={unlockPassword} onBack={goDetail} /> : null}
    {purchaseOpen && !passwordLocked ? <PurchaseModal videoId={id} episodeName={episode.name} access={access} price={accessEpisode.price || access?.money} busy={purchaseBusy} error={purchaseError} loggedIn={!!member} onBuy={buyEpisode} onRecharge={() => navigate('/member-center')} onVip={() => navigate('/member-center')} onLogin={() => { setPurchaseOpen(false); navigate('/mine') }} onBack={goDetail} onDismiss={() => setPurchaseOpen(false)} /> : null}
    {accessError && !access ? <div className="player-error"><Icon name="shield" size={38} /><h2>观看权限读取失败</h2><p>{accessError}</p><button className="btn btn-primary focusable" onClick={() => apiGet('videoaccess', { id }, { cache: 0 }).then(setAccess).catch((err) => showToast(err.message))}>重新检查</button></div> : null}
    {showEpisodes ? <Modal title="选集" description={`${video.title} · ${source.name}`} onClose={() => setShowEpisodes(false)} drawer>
      <div className="source-tabs">{sources.map((item, index) => <button type="button" key={item.name} className={`source-tab focusable${index === sourceIndex ? ' is-selected' : ''}`} onClick={() => replaceEpisode(navigate, `/play/${id}/${index}/0`)} data-focus-key="player-modal-source">{item.name}</button>)}</div>
      <div className="episode-grid">{source.episodes.map((item, index) => <button type="button" className={`episode-button focusable${index === episodeIndex ? ' is-current' : ''}`} key={`${item.url}-${index}`} onClick={() => { setShowEpisodes(false); replaceEpisode(navigate, `/play/${id}/${sourceIndex}/${index}`) }} data-focus-key={`player-episode-${index}`} title={item.name}><span className="episode-name"><span className="episode-name-text">{item.name}</span></span><EpisodeAccessBadge access={access} sourceIndex={sourceIndex} episodeIndex={item.index ?? index} /></button>)}</div>
    </Modal> : null}
  </div>
}

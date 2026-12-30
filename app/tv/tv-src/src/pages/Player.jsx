import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import QRCode from 'qrcode'
import { useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { apiGet, apiPost, formatTime, normalizeVideo } from '../api/client'
import { parsePlaySources, isHls, isNativeVideo } from '../utils/play'
import { useApp } from '../context/AppContext'
import useRemote from '../hooks/useRemote'
import Icon from '../components/Icon'
import Modal from '../components/Modal'
import { focusByKey, moveFocus } from '../utils/focus'
import { leavePlayer, replaceEpisode } from '../utils/navigation'
import TvDanmakuPanel from '../components/TvDanmakuPanel'
import TvCommentsDrawer from '../components/TvCommentsDrawer'
import RemotePairing from '../components/RemotePairing'
import { createVideoPlayer, setMediaSource, createDanmaku, createAdScheduler, destroyPlayer } from '../utils/playerBridge'
import { PasswordModal, PurchaseModal, TrialCountdown, EpisodeAccessBadge } from '../components/PlaybackAccess'
import WebPlayerStage, { PlayerInfoStage } from '../components/WebPlayerStage'
import { episodeAccess, normalizeAccess, trialSeconds } from '../utils/access'

const MENU_KEYS = ['ContextMenu', 'Menu', 'MediaMenu', 'TopMenu', 'MediaTopMenu']
const ASPECT_OPTIONS = [
  { value: 'default', label: '默认比例' },
  { value: 'stretch', label: '拉伸全屏' },
  { value: '16:9', label: '16:9' },
  { value: '4:3', label: '4:3' }
]

function PlayerLoading({ staticPage = false, buffer = false }) {
  return <div className={`player-loading${staticPage ? ' player-loading-static' : ''}${buffer ? ' player-loading-buffer' : ''}`} role="status" aria-label={buffer ? '缓冲中' : '视频加载中'}>
    <span className="player-loading-orbit"><i /><i /><b><Icon name="play" size={22} /></b></span>
  </div>
}

export default function Player() {
  const { id, source: sourceParam, episode: episodeParam } = useParams()
  const requestedSourceIndex = Math.max(0, Number(sourceParam) || 0)
  const requestedEpisodeIndex = Math.max(0, Number(episodeParam) || 0)
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const { history, saveProgress, settings, updateSettings, showToast, appConfig, member, refreshMember } = useApp()
  const danmakuEnabled = appConfig?.danmaku_enabled === true
  const commentsEnabled = appConfig?.comments_enabled === true
  const { data, loading, error, reload } = useRemote(() => apiGet('videodetail', { id }, { cache: 30 }), [id])
  const video = useMemo(() => data ? normalizeVideo(data) : null, [data])
  const sources = useMemo(() => parsePlaySources(data?.playdata || data?.v_playdata), [data])
  const sourceIndex = sources[requestedSourceIndex] ? requestedSourceIndex : 0
  const source = sources[sourceIndex] || sources[0] || null
  const episodeIndex = source ? Math.min(requestedEpisodeIndex, Math.max(0, source.episodes.length - 1)) : requestedEpisodeIndex
  const episode = source?.episodes[Math.min(episodeIndex, Math.max(0, (source?.episodes.length || 1) - 1))] || null
  // 仅用于判断是否存在片源；解析请求必须保留数据库原始 URL，不能提前强制替换协议。
  const url = episode ? String(episode.url || '').trim() : ''
  const [access, setAccess] = useState(null)
  const [accessLoading, setAccessLoading] = useState(true)
  const [accessError, setAccessError] = useState('')
  const [password, setPassword] = useState('')
  const [passwordBusy, setPasswordBusy] = useState(false)
  const [passwordError, setPasswordError] = useState('')
  const [purchaseOpen, setPurchaseOpen] = useState(false)
  const [purchaseBusy, setPurchaseBusy] = useState(false)
  const [purchaseError, setPurchaseError] = useState('')
  const [playerContext, setPlayerContext] = useState(null)
  const [contextLoading, setContextLoading] = useState(true)
  const [contextError, setContextError] = useState('')
  const [parserOpen, setParserOpen] = useState(false)
  const [activeParser, setActiveParser] = useState('')
  const [infoQr, setInfoQr] = useState('')
  const parserTriggerRef = useRef('player-parser')
  const parserCloseGuardRef = useRef(0)
  const MENU_KEYS = ['ContextMenu', 'Menu', 'MediaMenu', 'TopMenu', 'MediaTopMenu']
  const originalEpisodeIndex = episode?.index ?? episodeIndex
  const accessEpisode = useMemo(() => episodeAccess(access, sourceIndex, originalEpisodeIndex), [access, sourceIndex, originalEpisodeIndex])
  const contextUnavailable = Boolean(contextError) && !contextLoading && !playerContext
  const contextPending = !playerContext && contextLoading
  const accessControl = playerContext ? playerContext.access_control === true : true
  const artPlayerMode = ['dm', 'art'].includes(playerContext?.selected_from)
  const artNativeMode = playerContext?.selected_from === 'art'
  const playbackEpisode = playerContext?.effective_access
    ? { ...accessEpisode, ...playerContext.effective_access }
    : accessEpisode
  const passwordRequired = accessControl && (!!playbackEpisode.password_required || (!access?.sources?.length && !!access?.password_required))
  const passwordLocked = passwordRequired && !access?.password_unlocked
  const needsPurchase = accessControl && !!playbackEpisode.chargeable && !playbackEpisode.accessible
  const trialLimit = accessControl && artPlayerMode ? trialSeconds(access, playbackEpisode) : 0
  const contextPasswordBlocked = playerContext?.mode === 'blocked' && playerContext.blocked === 'password'
  const contextPurchaseBlocked = playerContext?.mode === 'blocked' && playerContext.blocked === 'purchase'
  const effectivePasswordLocked = accessControl && !contextUnavailable && !contextPending && (passwordLocked || contextPasswordBlocked)
  const effectiveNeedsPurchase = accessControl && !contextUnavailable && !contextPending && (needsPurchase || contextPurchaseBlocked)
  const contextMode = playerContext?.mode || ''
  const nativeMode = contextMode === 'native'
  const nativeExtractAllowed = nativeMode && playerContext?.selected_from !== 'jiexi'
  const webMode = contextMode === 'web'
  const jiexiMode = webMode && playerContext?.selected_from === 'jiexi'
  const infoMode = contextMode === 'external_info' || contextMode === 'cloud_info'
  const parserInterfaces = Array.isArray(playerContext?.parse_interfaces) ? playerContext.parse_interfaces : []
  const accessReady = !accessControl || (!!access && !accessLoading)
  const mediaAccessAllowed = !accessControl || (!effectivePasswordLocked && (!effectiveNeedsPurchase || trialLimit > 0 || playbackEpisode.accessible))
  const canPlayMedia = nativeMode && accessReady && mediaAccessAllowed
  // 与 canPlayMedia 等价但不含 accessLoading：会员信息刷新时不会把播放源打断重建。
  const mediaAllowed = nativeMode && (!accessControl || !!access) && mediaAccessAllowed
  const contextGateOpen = !contextUnavailable && (effectivePasswordLocked || (effectiveNeedsPurchase && trialLimit <= 0 && !playbackEpisode.accessible))
  const accessRef = useRef({ needsPurchase, trialLimit, passwordLocked, artPlayer: artPlayerMode })
  accessRef.current = { needsPurchase: effectiveNeedsPurchase, trialLimit, passwordLocked: effectivePasswordLocked, artPlayer: artPlayerMode }
  const trialEndedRef = useRef(false)

  const shellRef = useRef(null)
  const videoRef = useRef(null)
  const mediaHostRef = useRef(null)
  const webPlayerRef = useRef(null)
  const playerRef = useRef(null)
  const danmakuRef = useRef(null)
  const adsRef = useRef(null)
  const [dmEngine, setDmEngine] = useState(null)
  const [dmVisible, setDmVisible] = useState(true)
  const [dmPanelOpen, setDmPanelOpen] = useState(false)
  const [dmRemoteOpen, setDmRemoteOpen] = useState(false)
  const [commentsOpen, setCommentsOpen] = useState(false)
  const dmPairRef = useRef(null)
  const hlsRef = useRef(null)
  const lastSaveRef = useRef(0)
  const endedRef = useRef(false)
  const resumeRef = useRef(0)
  const lastPosRef = useRef(0)
  const durationRef = useRef(0)
  // 手动拖动进度时取消尚未完成的自动续播，避免和用户操作争抢 currentTime。
  const cancelResumeRef = useRef(null)
  const [accessReload, setAccessReload] = useState(0)
  const [contextRevision, setContextRevision] = useState(0)
  const [ready, setReady] = useState(false)
  const [buffering, setBuffering] = useState(false)
  const [clock, setClock] = useState(() => new Date())
  const [playing, setPlaying] = useState(false)
  const [playerError, setPlayerError] = useState('')
  const [playbackNotice, setPlaybackNotice] = useState('')
  const [qualities, setQualities] = useState([])
  const [currentQuality, setCurrentQuality] = useState('')
  const [qualityOpen, setQualityOpen] = useState(false)
  const playbackManagerRef = useRef(null)
  const qualityTriggerRef = useRef('player-quality')
  const [currentTime, setCurrentTime] = useState(0)
  const [duration, setDuration] = useState(0)
  const [volume, setVolume] = useState(1)
  const [muted, setMuted] = useState(false)
  const [speed, setSpeed] = useState(1)
  const [speedNotice, setSpeedNotice] = useState(false)
  const [aspectNotice, setAspectNotice] = useState(false)
  const [showEpisodes, setShowEpisodes] = useState(false)
  const episodeTriggerRef = useRef('player-episodes')
  const [idle, setIdle] = useState(false)
  const [attempt, setAttempt] = useState(0)
  const [exitPrompt, setExitPrompt] = useState(false)
  const [seekFeedback, setSeekFeedback] = useState(null)
  const interactionEnabledRef = useRef({ danmaku: danmakuEnabled, comments: commentsEnabled })
  interactionEnabledRef.current = { danmaku: danmakuEnabled, comments: commentsEnabled }
  const adVisible = false
  const idleTimer = useRef(0)
  const bufferTimer = useRef(0)
  const nextTimer = useRef(0)
  const exitTimer = useRef(0)
  const seekTimer = useRef(0)
  const speedTimer = useRef(0)
  const aspectTimer = useRef(0)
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
  }, [id, member?.id, accessReload])

  useEffect(() => {
    if (data?.access) setAccess((prev) => prev || normalizeAccess(data))
  }, [data])

  useEffect(() => {
    if (!id || !episode) return undefined
    let alive = true
    setContextLoading(true)
    setContextError('')
    setPlayerContext(null)
    setParserOpen(false)
    setInfoQr('')
    apiGet('playercontext', {
      id,
      s: sourceIndex,
      e: originalEpisodeIndex
    }, { cache: 0 }).then((result) => {
      if (!alive) return
      setPlayerContext(result || null)
      if (result?.mode === 'web') {
        const slots = result.parse_interfaces || []
        let saved = ''
        try {
          const index = Number(localStorage.getItem('jxnum'))
          if (Number.isInteger(index) && index >= 0 && index < 5) saved = 'ABCDE'[index]
        } catch (error) { /* 使用第一个可用接口 */ }
        setActiveParser(slots.some((item) => item.slot === saved) ? saved : (slots[0]?.slot || ''))
        saveProgress(video, {
          source: sourceIndex,
          episode: episodeIndex,
          episodeName: episode.name,
          position: 0,
          duration: 0,
          url: episode.url,
          progressMode: 'web',
          resumeSupported: false
        })
      } else if (result?.mode === 'external_info' || result?.mode === 'cloud_info') {
        saveProgress(video, {
          source: sourceIndex,
          episode: episodeIndex,
          episodeName: episode.name,
          position: 0,
          duration: 0,
          url: episode.url,
          progressMode: 'web',
          resumeSupported: false
        })
        if (result.link_valid && result.link) {
          QRCode.toDataURL(result.link, {
            width: 360,
            margin: 1,
            errorCorrectionLevel: 'M',
            color: { dark: '#111318', light: '#ffffff' }
          }).then((qr) => { if (alive) setInfoQr(qr) }).catch(() => {})
        }
      }
    }).catch((err) => {
      if (alive) setContextError(err?.message || '播放配置读取失败，请重试')
    }).finally(() => {
      if (alive) setContextLoading(false)
    })
    return () => { alive = false }
  }, [id, sourceIndex, originalEpisodeIndex, Boolean(episode), episode?.url, attempt, contextRevision]) // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    const saved = history[id]
    const savedPosition = Number(saved?.position) || 0
    const savedDuration = Number(saved?.duration) || 0
    const sameEpisode = Number(saved?.source) === sourceIndex && Number(saved?.episode) === episodeIndex
    // 电视内核可能把 HLS 窗口时长当成总时长（小于实际播放位置），这种时长不可信，不能据此判定已看完。
    const finished = savedDuration > 0 && savedPosition <= savedDuration + 5 && savedPosition >= savedDuration * .94
    const remembered = sameEpisode && savedPosition > 5 && !finished ? savedPosition : 0
    const dmTime = Math.max(0, Number(searchParams.get('dmtime')) || 0)
    resumeRef.current = dmTime > 0 ? dmTime : (accessRef.current.needsPurchase && accessRef.current.trialLimit > 0 ? 0 : remembered)
    durationRef.current = 0
    endedRef.current = false
    trialEndedRef.current = false
    lastPosRef.current = 0
    setPurchaseOpen(false)
    setCommentsOpen(false)
    setDmPanelOpen(false)
    setDmRemoteOpen(false)
    setPurchaseError('')
    setPassword('')
    setPasswordError('')
    setAspectNotice(false)
    setCurrentTime(resumeRef.current)
    setPlayerError('')
    setReady(false)
    setBuffering(false)
  }, [id, sourceIndex, episodeIndex]) // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    if (contextUnavailable || contextPending || !accessControl || !access || accessLoading) return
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
  }, [access, accessLoading, passwordLocked, needsPurchase, trialLimit, accessControl, contextUnavailable, contextPending])

  const save = useCallback((force = false) => {
    const el = videoRef.current
    if (!el || !video || !episode || !Number.isFinite(el.currentTime) || el.currentTime < 1) return
    const now = Date.now()
    if (!force && now - lastSaveRef.current < 4500) return
    lastSaveRef.current = now
    const currentDuration = Number.isFinite(el.duration) && el.duration > 0 ? el.duration : 0
    // 只记录播放过程中见过的最大时长，避免 HLS 窗口时长把已保存的总时长覆盖成更小的值。
    if (currentDuration > durationRef.current) durationRef.current = currentDuration
    saveProgress(video, {
      source: sourceIndex,
      episode: episodeIndex,
      episodeName: episode.name,
      position: el.currentTime,
      duration: durationRef.current >= el.currentTime - 5 ? durationRef.current : 0,
      url: episode.url
    })
  }, [video, episode, sourceIndex, episodeIndex, saveProgress])

  const showControls = useCallback(() => {
    setIdle(false)
    window.clearTimeout(idleTimer.current)
    const el = videoRef.current
    if (el && !el.paused && !el.ended) {
      idleTimer.current = window.setTimeout(() => {
        const overlayOpen = document.querySelector('.modal-backdrop, .tv-comment-backdrop, .tv-dm-backdrop')
        if (overlayOpen) return
        // 焦点停在控制栏上也照常隐藏，避免控制栏一直不消失；隐藏前释放焦点，防止按键触发隐形按钮。
        const active = document.activeElement
        if (active?.closest?.('.player-top, .player-bottom')) active.blur?.()
        setIdle(true)
      }, 10000)
    }
  }, [])

  const restoreControlFocus = useCallback((key) => {
    setIdle(false)
    window.clearTimeout(idleTimer.current)
    let attempts = 0
    const tryFocus = () => {
      if (focusByKey(key)) { showControls(); return }
      attempts += 1
      if (attempts < 10) requestAnimationFrame(tryFocus)
    }
    requestAnimationFrame(tryFocus)
  }, [showControls])

  const closeEpisodes = useCallback(() => {
    const key = episodeTriggerRef.current || 'player-episodes'
    setShowEpisodes(false)
    restoreControlFocus(key)
    window.setTimeout(() => focusByKey(key), 80)
  }, [restoreControlFocus])

  // 后台关闭互动功能时，立即收起对应面板，避免焦点留在已移除的按钮上。
  useEffect(() => {
    if (danmakuEnabled) return
    const wasOpen = dmPanelOpen || dmRemoteOpen
    setDmPanelOpen(false)
    setDmRemoteOpen(false)
    danmakuRef.current?.destroy()
    danmakuRef.current = null
    setDmEngine(null)
    if (wasOpen || document.activeElement?.closest?.('.tv-danmaku-drawer, .tv-remote-pairing, .modal-backdrop')) {
      restoreControlFocus('player-toggle')
    }
  }, [danmakuEnabled, dmPanelOpen, dmRemoteOpen, restoreControlFocus])

  useEffect(() => {
    if (commentsEnabled) return
    const wasOpen = commentsOpen
    setCommentsOpen(false)
    if (wasOpen || document.activeElement?.closest?.('.tv-comment-drawer, .tv-comment-backdrop')) {
      restoreControlFocus('player-toggle')
    }
  }, [commentsEnabled, commentsOpen, restoreControlFocus])

  const closeParserMenu = useCallback(() => {
    const key = parserTriggerRef.current || 'player-parser'
    parserCloseGuardRef.current = Date.now()
    setParserOpen(false)
    restoreControlFocus(key)
    window.setTimeout(() => focusByKey(key), 80)
  }, [restoreControlFocus])

  const interactionOpen = dmPanelOpen || commentsOpen || dmRemoteOpen || showEpisodes || purchaseOpen || effectivePasswordLocked || qualityOpen || parserOpen
  useEffect(() => {
    if (!interactionOpen) return
    setIdle(false)
    window.clearTimeout(idleTimer.current)
  }, [interactionOpen])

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
    cancelResumeRef.current?.()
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
  }, [showControls, disarmExit])

  useEffect(() => () => {
    window.clearTimeout(exitTimer.current)
    window.clearTimeout(seekTimer.current)
    window.clearTimeout(aspectTimer.current)
  }, [])

  // 右上角时钟。
  useEffect(() => {
    const clockTimer = window.setInterval(() => setClock(new Date()), 10000)
    return () => window.clearInterval(clockTimer)
  }, [])

  const exitResetRef = useRef('')
  useEffect(() => {
    const routeKey = `${id}:${sourceIndex}:${episodeIndex}`
    if (exitResetRef.current && exitResetRef.current !== routeKey) disarmExit()
    exitResetRef.current = routeKey
  }, [id, sourceIndex, episodeIndex]) // eslint-disable-line react-hooks/exhaustive-deps

  const closeQualityMenu = useCallback(() => {
    setQualityOpen(false)
    restoreControlFocus(qualityTriggerRef.current || 'player-quality')
  }, [restoreControlFocus])

  const handleBack = useCallback(() => {
    if (commentsOpen || dmRemoteOpen) return true
    if (qualityOpen) { closeQualityMenu(); return true }
    if (parserOpen) { closeParserMenu(); return true }
    if (dmPanelOpen) { setDmPanelOpen(false); restoreControlFocus('player-danmaku'); return true }
    if (showEpisodes) { closeEpisodes(); return true }
    if (document.querySelector('.modal-backdrop') || adVisible || effectivePasswordLocked || purchaseOpen) return false
    // 部分遥控器会在关闭弹窗的同一次返回操作中继续派发播放页返回事件；
    // 此时只恢复控制栏焦点，不能继续隐藏控制栏或进入退出确认。
    const parserClosedAt = parserCloseGuardRef.current
    if (parserClosedAt && Date.now() - parserClosedAt < 300) {
      parserCloseGuardRef.current = 0
      showControls()
      restoreControlFocus(parserTriggerRef.current || 'player-parser')
      return true
    }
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
  }, [idle, showEpisodes, adVisible, effectivePasswordLocked, purchaseOpen, armExit, navigate, id, save, dmPanelOpen, commentsOpen, dmRemoteOpen, closeEpisodes, qualityOpen, closeQualityMenu, parserOpen, closeParserMenu, showControls, restoreControlFocus])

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
    if (!host || !url || adVisible || !mediaAllowed || !nativeExtractAllowed) return undefined
    let cancelled = false
    let readyFallback = 0
    // 续播目标需要持续校验：部分电视内核会忽略加载初期的 seek，或在播放列表就绪后把位置重置回 0。
    let resumeTarget = 0
    let resumeConfirms = 0
    let resumeMetadataReady = false
    let resumeDeadline = 0
    let resumeTimer = 0
    let mediaExtras = {}
    if (!playerRef.current) playerRef.current = createVideoPlayer(host, { controls: false, artNative: artNativeMode, onMediaElement: (media) => { videoRef.current = media } })
    const player = playerRef.current
    const el = videoRef.current || player?.video || null
    if (!el) return undefined
    videoRef.current = el
    setPlayerError('')
    setPlaybackNotice('')
    setQualities([])
    setCurrentQuality('')
    setQualityOpen(false)
    setReady(false)
    setBuffering(false)
    const stopResumeGuard = () => {
      resumeTarget = 0
      resumeConfirms = 0
      window.clearTimeout(resumeTimer)
      resumeTimer = 0
      if (cancelResumeRef.current === stopResumeGuard) cancelResumeRef.current = null
    }
    const guardResume = () => {
      if (!resumeTarget || cancelled) return
      const target = resumeTarget
      if (performance.now() > resumeDeadline) { stopResumeGuard(); return }
      // 必须等新媒体元数据就绪后才认定成功，避免把上一个播放源的位置误当成续播完成。
      if (resumeMetadataReady && Math.abs(el.currentTime - target) <= 4) {
        resumeConfirms += 1
        // 连续两次确认位置稳定，避免 seek 刚设置就被内核重置而误判成功。
        if (resumeConfirms >= 2) { stopResumeGuard(); return }
      } else {
        resumeConfirms = 0
      }
      try {
        if (Math.abs(el.currentTime - target) > 2) el.currentTime = target
      } catch (error) { /* 媒体尚未就绪或暂不可跳转，下一轮再试 */ }
      window.clearTimeout(resumeTimer)
      resumeTimer = window.setTimeout(guardResume, 700)
    }
    const startResumeGuard = (target) => {
      stopResumeGuard()
      resumeMetadataReady = false
      if (!(target > 1)) return
      resumeTarget = target
      resumeDeadline = performance.now() + 30000
      cancelResumeRef.current = stopResumeGuard
      guardResume()
    }
    const onLoaded = () => {
      resumeMetadataReady = true
      setDuration(el.duration || 0)
      guardResume()
      if (accessRef.current.needsPurchase && accessRef.current.trialLimit > 0 && el.currentTime >= accessRef.current.trialLimit) {
        el.currentTime = Math.max(0, accessRef.current.trialLimit - .2)
      }
      el.playbackRate = speed
      // 元数据阶段还没有首帧，保留加载层直到首帧解码完成，避免露出灰黑空帧。
      el.play().catch(() => { if (!cancelled) setReady(true) })
    }
    const onTime = () => {
      // 播放时间真正开始走动才算首帧呈现，此时才撤掉加载层。
      if (!cancelled && el.currentTime > 0) onFrame()
      const limit = accessRef.current.needsPurchase ? accessRef.current.trialLimit : 0
      if (limit > 0 && el.currentTime >= limit && !el.paused) {
        el.pause()
        try { el.currentTime = limit } catch (error) { /* ignore */ }
        if (!trialEndedRef.current) {
          trialEndedRef.current = true
          setPurchaseError('')
          setPurchaseOpen(true)
        }
      }
      lastPosRef.current = el.currentTime || 0
      setCurrentTime(el.currentTime || 0)
      if (el.duration) setDuration(el.duration)
      save()
    }
    const onSeeked = () => {
      window.clearTimeout(bufferTimer.current)
      setBuffering(false)
      onDataReady()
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
    const onWaiting = () => {
      // 快进快退会短暂触发 waiting：只显示轻量缓冲指示，不再整屏变黑，避免画面闪烁。
      window.clearTimeout(bufferTimer.current)
      bufferTimer.current = window.setTimeout(() => { if (!cancelled) setBuffering(true) }, 400)
    }
    const onFrame = () => {
      window.clearTimeout(readyFallback)
      readyFallback = 0
      window.clearTimeout(bufferTimer.current)
      setBuffering(false)
      setReady(true)
      setPlayerError('')
    }
    // 数据就绪不等于画面就绪：电视内核对视频做硬件合成，过早撤掉加载层会露出灰黑占位，
    // 因此只把它当作兜底，2.6 秒后仍未出画面才撤层。
    const onDataReady = () => {
      guardResume()
      if (readyFallback) return
      readyFallback = window.setTimeout(() => { if (!cancelled) onFrame() }, 2600)
    }
    const onError = () => {
      const manager = playbackManagerRef.current
      if (manager?.current && !manager._seaIgnoreErrors) manager.failCurrent(manager.currentAttemptId(), 'media')
      else if (!cancelled) { window.clearTimeout(bufferTimer.current); setBuffering(false); setReady(true); setPlayerError('当前线路无法播放，可切换其他线路或稍后重试。') }
    }
    const onEnded = () => {
      setPlaying(false)
      save(true)
      if (endedRef.current) return
      endedRef.current = true
      const gate = accessRef.current
      if (gate.artPlayer && !gate.needsPurchase && !gate.passwordLocked && settings.autoplayNext && source && episodeIndex < source.episodes.length - 1) {
        showToast(`即将播放${source.episodes[episodeIndex + 1].name}`)
        window.clearTimeout(nextTimer.current)
        nextTimer.current = window.setTimeout(() => replaceEpisode(navigate, `/play/${id}/${sourceIndex}/${episodeIndex + 1}`), 1300)
      } else showToast('本集播放结束')
    }
    el.addEventListener('loadedmetadata', onLoaded)
    el.addEventListener('loadeddata', onDataReady)
    el.addEventListener('timeupdate', onTime)
    el.addEventListener('seeked', onSeeked)
    el.addEventListener('play', onPlay)
    el.addEventListener('pause', onPause)
    el.addEventListener('waiting', onWaiting)
    const onPlaying = () => {
      onFrame()
      if (playbackManagerRef.current === manager) manager.playing(manager.currentAttemptId())
    }
    el.addEventListener('playing', onPlaying)
    const onCanPlay = () => {
      onDataReady()
      if (playbackManagerRef.current === manager) manager.ready(manager.currentAttemptId())
    }
    el.addEventListener('canplay', onCanPlay)
    el.addEventListener('error', onError)
    el.addEventListener('ended', onEnded)

    // 不依赖 loadedmetadata：播放源一开始加载就确定续播目标，事件迟到或未触发时仍能恢复。
    startResumeGuard(lastPosRef.current > 1 ? lastPosRef.current : resumeRef.current)

    const removeExtras = (extras) => {
      if (extras?.flv) { try { extras.flv.destroy() } catch (e) {} }
      if (extras?.dash) { try { extras.dash.reset() } catch (e) {} }
      if (extras?.hls) { try { extras.hls.destroy() } catch (e) {} }
    }
    const manager = new window.SeaPlayback.Manager({
      url: episode?.url || url,
      from: episode?.player || source?.name || '',
      parse: (originalUrl) => apiGet('playparse', { url: originalUrl, from: episode?.player || source?.name || '' }, { cache: 0 }).then((data) => {
        if (artNativeMode && data && Array.isArray(data.qualities) && data.qualities.length) {
          return { ...data, default_key: data.default_key || data.qualities[0].key, manual_required: false }
        }
        return data
      }),
      load: async (candidate) => {
        const extras = await setMediaSource(player, candidate.url, candidate.type, manager.currentAttemptId())
        if (cancelled) { removeExtras(extras); return extras }
        mediaExtras = extras || {}
        if (typeof el.requestVideoFrameCallback === 'function') {
          try { el.requestVideoFrameCallback(() => { if (!cancelled) onFrame() }) } catch (e) { /* ignore */ }
        }
        el.play().catch(() => { if (!cancelled) setReady(true) })
        return extras
      },
      dispose: (extras) => {
        manager._seaIgnoreErrors = true
        removeExtras(extras)
        try { el.removeAttribute('src'); el.load() } catch (e) {}
        window.setTimeout(() => { manager._seaIgnoreErrors = false }, 100)
      },
      capturePosition: () => Number(el.currentTime) || 0,
      onResume: (position) => {
        resumeRef.current = position
        lastPosRef.current = position
        if (position > 1) startResumeGuard(position)
      },
      onState: (state) => {
        if (cancelled) return
        setQualities(state.groups || [])
        setCurrentQuality(state.currentKey || state.selectedKey || '')
        if (state.status === 'parsing') { setPlayerError(''); setPlaybackNotice('正在解析播放地址…'); setReady(false) }
        else if (state.status === 'loading') { setPlayerError(''); setPlaybackNotice(''); setReady(false) }
        else if (state.status === 'switching') { setPlaybackNotice('正在切换播放地址…'); setReady(false) }
        else if (state.status === 'manual') { setPlaybackNotice('请选择清晰度后播放'); setPlayerError(''); setReady(true) }
        else if (state.status === 'error') { setPlaybackNotice(''); setPlayerError('无法获取播放地址'); setReady(true) }
        else if (state.status === 'playing') { setPlaybackNotice(''); setPlayerError('') }
      }
    })
    playbackManagerRef.current = manager
    player.__seaPlaybackManager = manager
    manager.start()
    const onVisibility = () => { if (document.hidden) { el.pause(); save(true) } }
    document.addEventListener('visibilitychange', onVisibility)
    return () => {
      cancelled = true
      manager.destroy()
      if (playbackManagerRef.current === manager) playbackManagerRef.current = null
      if (player.__seaPlaybackManager === manager) delete player.__seaPlaybackManager
      // 卸载阶段 videoRef 可能已被 React 置空，必须使用 effect 捕获的元素实例。
      if (video && episode && Number.isFinite(el.currentTime) && el.currentTime >= 1) {
        const currentDuration = Number.isFinite(el.duration) && el.duration > 0 ? el.duration : 0
        if (currentDuration > durationRef.current) durationRef.current = currentDuration
        saveProgress(video, {
          source: sourceIndex,
          episode: episodeIndex,
          episodeName: episode.name,
          position: el.currentTime,
          duration: durationRef.current >= el.currentTime - 5 ? durationRef.current : 0,
          url: episode.url
        })
      }
      window.clearTimeout(idleTimer.current)
      window.clearTimeout(speedTimer.current)
      window.clearTimeout(bufferTimer.current)
      window.clearTimeout(readyFallback)
      stopResumeGuard()
      document.removeEventListener('visibilitychange', onVisibility)
      el.removeEventListener('loadedmetadata', onLoaded)
      el.removeEventListener('loadeddata', onDataReady)
      el.removeEventListener('timeupdate', onTime)
      el.removeEventListener('seeked', onSeeked)
      el.removeEventListener('play', onPlay)
      el.removeEventListener('pause', onPause)
      el.removeEventListener('waiting', onWaiting)
      el.removeEventListener('playing', onPlaying)
      el.removeEventListener('canplay', onCanPlay)
      el.removeEventListener('error', onError)
      el.removeEventListener('ended', onEnded)
      if (hlsRef.current) { hlsRef.current.destroy(); hlsRef.current = null }
      if (mediaExtras.flv) mediaExtras.flv.destroy()
      if (mediaExtras.dash) mediaExtras.dash.reset()
      if (mediaExtras.hls) mediaExtras.hls.destroy()
      window.clearTimeout(nextTimer.current)
      lastPosRef.current = Number.isFinite(el.currentTime) ? el.currentTime : lastPosRef.current
      el.pause()
      player.reset()
      videoRef.current = null
    }
  }, [url, attempt, adVisible, mediaAllowed, nativeExtractAllowed, artNativeMode]) // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => () => {
    danmakuRef.current?.destroy()
    adsRef.current?.destroy()
    if (playerRef.current) destroyPlayer(playerRef.current)
  }, [])

  useEffect(() => {
    const el = videoRef.current
    const container = shellRef.current
    if (!el || !container || !canPlayMedia || !episode || !nativeMode) return undefined
    let cancelled = false
    const pool = { vid: Number(id), source_no: Number(source?.source_no ?? sourceIndex), episode_no: originalEpisodeIndex }
    if (danmakuEnabled && !artNativeMode) {
      createDanmaku({ ...pool, api: 'danmaku', terminal: 'tv', video: el, container, uid: Number(member?.id || 0), currentUser: member?.username || '' }).then((engine) => {
        if (cancelled || !interactionEnabledRef.current.danmaku) { engine.destroy(); return }
        danmakuRef.current = engine
        setDmVisible(engine.plugin()?.option?.visible !== false)
        setDmEngine(engine)
      }).catch(() => {})
    }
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
      setDmVisible(true)
    }
  }, [id, sourceIndex, originalEpisodeIndex, url, canPlayMedia, nativeMode, Boolean(episode), member?.id, danmakuEnabled, artNativeMode])

  useEffect(() => {
    const player = playerRef.current
    if (!player || !dmEngine) return undefined
    const sync = () => setDmVisible(dmEngine.plugin()?.option?.visible !== false)
    player.on('artplayerPluginDanmuku:config', sync)
    player.on('artplayerPluginDanmuku:show', sync)
    player.on('artplayerPluginDanmuku:hide', sync)
    return () => {
      player.off?.('artplayerPluginDanmuku:config', sync)
      player.off?.('artplayerPluginDanmuku:show', sync)
      player.off?.('artplayerPluginDanmuku:hide', sync)
    }
  }, [dmEngine])

  const toggleDanmakuVisible = useCallback(() => {
    const engine = danmakuRef.current
    const plugin = engine?.plugin?.()
    if (!plugin) return
    const next = plugin.option.visible === false
    plugin.config({ visible: next })
    setDmVisible(next)
  }, [])

  useEffect(() => {
    if (!showEpisodes) return undefined
    const frame = requestAnimationFrame(() => {
      const current = document.querySelector(`[data-focus-key="player-episode-${episodeIndex}"]`)
        || document.querySelector('.episode-drawer .episode-button')
      current?.focus({ preventScroll: true })
      current?.scrollIntoView({ block: 'nearest', behavior: 'auto' })
    })
    return () => cancelAnimationFrame(frame)
  }, [showEpisodes, episodeIndex])

  useEffect(() => {
    if (!qualityOpen) return undefined
    const frame = requestAnimationFrame(() => {
      const active = document.querySelector(`[data-quality-key="${currentQuality}"]`)
        || document.querySelector('.tv-quality-option')
      active?.focus({ preventScroll: true })
    })
    return () => cancelAnimationFrame(frame)
  }, [qualityOpen, currentQuality])

  useEffect(() => {
    if (!qualityOpen) return undefined
    const onQualityKey = (event) => {
      if (event.key === 'Escape' || event.key === 'GoBack' || event.key === 'BrowserBack' || event.key === 'Backspace') {
        event.preventDefault()
        event.stopPropagation()
        closeQualityMenu()
        return
      }
      if (['ArrowUp', 'ArrowDown'].includes(event.key)) {
        event.preventDefault()
        event.stopPropagation()
        const buttons = Array.from(document.querySelectorAll('.tv-quality-option'))
        const index = buttons.indexOf(document.activeElement)
        const next = event.key === 'ArrowDown'
          ? Math.min(buttons.length - 1, index + 1)
          : Math.max(0, index - 1)
        buttons[next]?.focus({ preventScroll: true })
      }
    }
    window.addEventListener('keydown', onQualityKey, true)
    return () => window.removeEventListener('keydown', onQualityKey, true)
  }, [qualityOpen, closeQualityMenu])

  useEffect(() => {
    const onKey = (event) => {
      if (dmPanelOpen || commentsOpen || dmRemoteOpen || qualityOpen || parserOpen) return
      if (event.defaultPrevented || showEpisodes || adVisible || document.querySelector('.modal-backdrop')) return
      if (MENU_KEYS.includes(event.key)) {
        event.preventDefault()
        event.stopPropagation()
        showControls()
        if (!document.activeElement?.closest?.('.player-controls')) focusByKey('player-toggle')
        return
      }
      const isBack = ['Escape', 'GoBack', 'BrowserBack', 'MediaBack'].includes(event.key) || event.key === 'Backspace'
      if (exitArmedRef.current && !isBack) disarmExit()
      const el = videoRef.current
      if (!el && nativeMode) return
      if (idle && event.key === 'ArrowUp') {
        event.preventDefault()
        event.stopPropagation()
        episodeTriggerRef.current = 'player-episodes'
        setShowEpisodes(true)
        return
      }
      if (event.key === 'ArrowDown' && event.target?.tagName !== 'SELECT') {
        // 播放页按向下键：无论控制栏是隐藏还是已显示，都把焦点放到播放/暂停按钮，
        // 避免焦点停留在海报/body 时方向键被全局导航带走。restoreControlFocus 会等待
        // 控制栏从 is-idle 状态恢复后重试，兼容旧 WebView 首帧尚未渲染的情况。
        event.preventDefault()
        event.stopPropagation()
        restoreControlFocus(nativeMode ? 'player-toggle' : (webMode ? 'player-web-reload' : 'player-episodes'))
        return
      }
      if (!nativeMode) {
        if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key) && event.target?.tagName !== 'SELECT') {
          event.preventDefault()
          event.stopPropagation()
          moveFocus(event.key.replace('Arrow', '').toLowerCase())
        }
        return
      }
      if (['AudioVolumeUp', 'VolumeUp'].includes(event.key)) { event.preventDefault(); el.volume = Math.min(1, el.volume + .1); showToast(`音量 ${Math.round(el.volume * 100)}%`); return }
      if (['AudioVolumeDown', 'VolumeDown'].includes(event.key)) { event.preventDefault(); el.volume = Math.max(0, el.volume - .1); showToast(`音量 ${Math.round(el.volume * 100)}%`); return }
      if (['AudioVolumeMute', 'VolumeMute'].includes(event.key)) { event.preventDefault(); el.muted = !el.muted; setMuted(el.muted); return }
      if (['ArrowLeft', 'ArrowRight'].includes(event.key)) {
        if (idle || !document.activeElement?.closest?.('button,select,input')) {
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
  }, [showEpisodes, showControls, showToast, adVisible, idle, seekBy, disarmExit, armExit, dmPanelOpen, commentsOpen, dmRemoteOpen, qualityOpen, parserOpen, nativeMode, webMode, restoreControlFocus])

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
    cancelResumeRef.current?.()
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
  // 画面比例：默认保持片源比例；拉伸全屏铺满屏幕；16:9 / 4:3 由 ArtPlayer 按容器尺寸计算画面。
  useEffect(() => {
    const player = playerRef.current
    const el = videoRef.current
    if (!player || !el) return
    const ratio = ASPECT_OPTIONS.some((item) => item.value === settings.aspectRatio) ? settings.aspectRatio : 'default'
    const $player = player.template?.$player
    if (ratio === 'stretch') {
      if ($player) {
        delete $player.dataset.aspectRatio
        $player.dataset.seaFit = 'stretch'
      }
      // 清掉 16:9 / 4:3 留下的内联尺寸，交回 CSS 全屏铺满。
      el.style.width = ''
      el.style.height = ''
      el.style.margin = ''
    } else {
      if ($player) delete $player.dataset.seaFit
      player.aspectRatio = ratio === 'default' ? 'default' : ratio
    }
  }, [settings.aspectRatio, ready])

  const selectParser = (slot) => {
    if (!slot) return
    setActiveParser(slot)
    webPlayerRef.current?.selectParser(slot)
    try { localStorage.setItem('jxnum', String('ABCDE'.indexOf(slot))) } catch (error) { /* 隐私模式仅本次有效 */ }
    setParserOpen(false)
    showToast(`已切换至${parserInterfaces.find((item) => item.slot === slot)?.name || `接口 ${slot}`}`)
    const key = parserTriggerRef.current || 'player-parser'
    restoreControlFocus(key)
    // 鼠标/触摸操作时，iframe 可能在弹层卸载后接管焦点；延迟再确认一次。
    window.setTimeout(() => focusByKey(key), 80)
  }
  const selectQuality = (key) => {
    playbackManagerRef.current?.select(key)
    setCurrentQuality(key)
    setQualityOpen(false)
    setPlaybackNotice('正在切换播放地址…')
    restoreControlFocus(qualityTriggerRef.current || 'player-quality')
  }
  const cycleSpeed = () => {
    const speeds = [1, 1.25, 1.5, 2]
    const next = speeds[(speeds.indexOf(speed) + 1) % speeds.length]
    setSpeed(next)
    if (videoRef.current) videoRef.current.playbackRate = next
    // 在倍速按钮上方显示提示条，不占用底部 Toast。
    setSpeedNotice(true)
    window.clearTimeout(speedTimer.current)
    speedTimer.current = window.setTimeout(() => setSpeedNotice(false), 1800)
  }
  const cycleAspect = () => {
    const current = ASPECT_OPTIONS.findIndex((item) => item.value === settings.aspectRatio)
    const next = ASPECT_OPTIONS[(current + 1 + ASPECT_OPTIONS.length) % ASPECT_OPTIONS.length] || ASPECT_OPTIONS[0]
    updateSettings('aspectRatio', next.value)
    // 与倍速一致，在按钮上方显示当前比例提示。
    setAspectNotice(true)
    window.clearTimeout(aspectTimer.current)
    aspectTimer.current = window.setTimeout(() => setAspectNotice(false), 1800)
  }
  const retry = () => {
    setPlayerError('')
    if (hlsRef.current) { hlsRef.current.destroy(); hlsRef.current = null }
    setAttempt((value) => value + 1)
    setAccessReload((value) => value + 1)
  }
  const goDetail = () => leavePlayer(navigate, id)

  // 起流失败（无播放地址 / 权限读取失败 / 长时间无首帧）时给出明确提示，而不是无限加载。
  const blockedError = playerError || (!loading && video && !url ? '该影片暂无可用播放地址，请切换线路或返回详情。' : '') || (!accessLoading && !access && accessError ? (accessError || '观看权限读取失败，请重试。') : '')
  const staticErrorVisible = !loading && Boolean(error || !video)
  useEffect(() => {
    if (!blockedError && !contextError && !staticErrorVisible) return undefined
    let attempts = 0
    let timer = 0
    let frame = 0
    const focusRetry = () => {
      if (document.querySelector('.modal-backdrop')) return
      if (focusByKey('player-retry')) return
      attempts += 1
      if (attempts < 20) timer = window.setTimeout(focusRetry, 60)
    }
    frame = window.requestAnimationFrame(focusRetry)
    return () => {
      window.cancelAnimationFrame(frame)
      window.clearTimeout(timer)
    }
  }, [blockedError, contextError, staticErrorVisible])
  useEffect(() => {
    if (!nativeMode || playerError || playbackNotice || !url || !mediaAllowed || ready) return undefined
    const timer = window.setTimeout(() => setPlayerError('视频加载超时，请重试或切换线路。'), 15000)
    return () => window.clearTimeout(timer)
  }, [playerError, playbackNotice, url, mediaAllowed, ready, attempt, nativeMode])

  const unlockPassword = async (event) => {
    event?.preventDefault()
    if (passwordBusy || !password) { if (!password) setPasswordError('请输入播放密码'); return }
    setPasswordBusy(true)
    setPasswordError('')
    try {
      await apiPost('unlockplaypassword', { id, vid: id, password })
      setAccess((prev) => ({ ...(prev || {}), password_required: true, password_unlocked: true }))
      setContextRevision((value) => value + 1)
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
      setAccessReload((value) => value + 1)
      setContextRevision((value) => value + 1)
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

  if (loading && !video) return <PlayerLoading staticPage />
  if (error || !video) return <div className="player-error player-error-static"><Icon name="film" size={42} /><h2>无法读取影片</h2><p>{error?.message || '影片不存在'}</p><div><button className="btn btn-primary focusable" onClick={reload} data-focus-key="player-retry">重新加载</button><button className="btn btn-quiet focusable" onClick={goDetail}>返回详情</button></div></div>
  if (!sources.length || !episode) return <div className="player-error player-error-static"><Icon name="film" size={42} /><h2>暂无可播放地址</h2><p>该影片还没有添加播放数据，请返回详情选择其他影片。</p><div><button className="btn btn-primary focusable" onClick={goDetail}>返回详情</button></div></div>

  return <div ref={shellRef} className={`player-shell${idle ? ' is-idle' : ''}${artNativeMode ? ' art-native-mode' : ''}`} onMouseMove={showControls}>
    <div ref={mediaHostRef} id="player-media-host" className="player-media-host" style={{ display: nativeMode ? '' : 'none' }} />
    {webMode && !contextGateOpen ? <WebPlayerStage ref={webPlayerRef} context={playerContext} onParserReady={setActiveParser} onNotice={showToast} /> : null}
    {infoMode && !contextGateOpen ? <PlayerInfoStage context={playerContext} qrDataUrl={infoQr} /> : null}
    <div className="player-shade" />
    {nativeMode && effectiveNeedsPurchase && trialLimit > 0 && !purchaseOpen ? <TrialCountdown seconds={Math.max(0, trialLimit - currentTime)} /> : null}
    {seekFeedback ? <div className="player-seek-feedback" role="status" aria-live="polite">
      <span className="player-seek-icon"><Icon name={seekFeedback.delta < 0 ? 'left' : 'right'} size={34} /></span>
      <strong>{seekFeedback.delta < 0 ? '快退' : '快进'} {Math.abs(Math.round(seekFeedback.delta))} 秒</strong>
      <span>{formatTime(seekFeedback.position)} <i>/</i> {formatTime(seekFeedback.duration)}</span>
      <em>{seekFeedback.delta < 0 ? '−' : '+'}{Math.abs(Math.round(seekFeedback.delta))}s</em>
    </div> : null}
    {exitPrompt ? <div className="player-exit-prompt" role="status"><Icon name="left" size={20} />再按一次返回键退出播放</div> : null}
    <header className="player-top" aria-hidden={idle ? 'true' : undefined}>
      <div><h1>{video.title}</h1><p>{source.name} · {episode.name} · 本机续播</p></div>
    </header>
    {ready && !playerError && (!playing || !idle) ? <div className="player-hud">
      <span className="player-hud-time">{`${String(clock.getHours()).padStart(2, '0')}:${String(clock.getMinutes()).padStart(2, '0')}`}</span>
    </div> : null}
    {contextLoading ? <PlayerLoading /> : null}
    {nativeMode && !ready && !blockedError && !contextLoading ? <PlayerLoading /> : null}
    {nativeMode && ready && buffering && !blockedError ? <PlayerLoading buffer /> : null}
    {nativeMode && !artNativeMode && ready && canPlayMedia && !playing && !playerError && !purchaseOpen && !effectivePasswordLocked ? <div className="player-center"><button className="big-play focusable" type="button" onClick={togglePlay} data-focus-key="player-big-play" aria-label="开始播放"><Icon name="play" size={38} /></button></div> : null}
    {!artNativeMode ? <div className="player-bottom" aria-hidden={idle ? 'true' : undefined}>
      {nativeMode ? <div className="player-progress-row"><span className="player-time">{formatTime(currentTime)}</span><input id="player-range" className="player-range" type="range" min="0" max={duration || 100} step="1" value={currentTime} tabIndex={-1} style={{ '--progress': `${duration ? currentTime / duration * 100 : 0}%` }} onChange={(e) => seek(e.target.value)} aria-label="播放进度" /><span className="player-time">{formatTime(duration)}</span></div> : null}
      <div className="player-controls">
        {nativeMode ? <button className="player-control player-control-main focusable" type="button" onClick={togglePlay} data-focus-key="player-toggle" aria-label="暂停或播放"><Icon name={playing ? 'pause' : 'play'} size={22} /><span className="control-label">{playing ? '暂停' : '播放'}</span></button> : null}
        {source.episodes.length > 1 ? <>
          <button className="player-control focusable" type="button" onClick={() => episodeIndex > 0 && replaceEpisode(navigate, `/play/${id}/${sourceIndex}/${episodeIndex - 1}`)} data-focus-key="player-prev" disabled={episodeIndex <= 0} aria-label="上一集"><Icon name="up" /><span className="control-label">上一集</span></button>
          <button className="player-control focusable" type="button" onClick={() => episodeIndex < source.episodes.length - 1 && replaceEpisode(navigate, `/play/${id}/${sourceIndex}/${episodeIndex + 1}`)} data-focus-key="player-next" disabled={episodeIndex >= source.episodes.length - 1} aria-label="下一集"><Icon name="down" /><span className="control-label">下一集</span></button>
          <button className="player-control focusable" type="button" onClick={() => { episodeTriggerRef.current = 'player-episodes'; setShowEpisodes(true) }} data-focus-key="player-episodes"><Icon name="list" /><span className="control-label">选集</span></button>
        </> : null}
        {nativeMode && danmakuEnabled ? <>
          <button className={`player-control player-dm-toggle focusable${dmVisible ? ' is-on' : ' is-off'}`} type="button" onClick={toggleDanmakuVisible} data-focus-key="player-dm-toggle" aria-pressed={dmVisible} aria-label={dmVisible ? '关闭弹幕显示' : '开启弹幕显示'} title={dmVisible ? '关闭弹幕显示' : '开启弹幕显示'}><Icon name={dmVisible ? 'eye' : 'eyeOff'} size={22} /><span className="control-label">{dmVisible ? '弹幕开' : '弹幕关'}</span></button>
          <button className="player-control focusable" type="button" onClick={() => { setDmPanelOpen(true); showControls() }} data-focus-key="player-danmaku" aria-label="弹幕"><Icon name="dmScroll" /><span className="control-label">弹幕</span></button>
        </> : null}
        {commentsEnabled ? <button className="player-control focusable" type="button" onClick={() => { setCommentsOpen(true); showControls() }} data-focus-key="player-comments" aria-label="评论" aria-haspopup="dialog"><Icon name="comment" /><span className="control-label">评论</span></button> : null}
        {webMode ? <button className="player-control focusable" type="button" onClick={() => webPlayerRef.current?.reload()} data-focus-key="player-web-reload" aria-label="重新加载当前解析"><Icon name="refresh" /><span className="control-label">重试解析</span></button> : null}
        {webMode && parserInterfaces.length ? <button className="player-control focusable" type="button" onClick={() => { parserTriggerRef.current = document.activeElement?.dataset?.focusKey || 'player-parser'; setParserOpen(true); showControls() }} data-focus-key="player-parser" aria-label="选择解析线路" aria-haspopup="listbox" aria-expanded={parserOpen}><Icon name="settings" /><span className="control-label">解析线路</span></button> : null}
        {nativeMode && (qualities.length > 1 || playbackNotice === '请选择清晰度后播放') ? <span className="player-quality-wrap">
          <button className="player-control focusable" type="button" onClick={() => { qualityTriggerRef.current = document.activeElement?.dataset?.focusKey || 'player-quality'; setQualityOpen(true); showControls() }} data-focus-key="player-quality" aria-label="清晰度" aria-haspopup="listbox" aria-expanded={qualityOpen}>
            <Icon name="settings" /><span className="control-label">{qualities.find((item) => item.key === currentQuality)?.label || '清晰度'}</span>
          </button>
        </span> : null}
        {nativeMode ? <>
          <span className="player-speed-wrap">
            <button className="player-control focusable" type="button" onClick={cycleSpeed} data-focus-key="player-speed" aria-label="播放速度"><Icon name="gauge" /><span className="control-label" id="player-speed">{speed.toFixed(2).replace(/0$/, '')}×</span></button>
            {speedNotice ? <span className="player-speed-tip" role="status" aria-live="polite">播放速度 {speed.toFixed(2).replace(/0$/, '')}×</span> : null}
          </span>
          <span className="player-aspect-wrap">
            <button className="player-control focusable" type="button" onClick={cycleAspect} data-focus-key="player-aspect" aria-label="画面比例"><Icon name="ratio" /><span className="control-label">{ASPECT_OPTIONS.find((item) => item.value === settings.aspectRatio)?.label || '默认比例'}</span></button>
            {aspectNotice ? <span className="player-speed-tip" role="status" aria-live="polite">画面比例：{ASPECT_OPTIONS.find((item) => item.value === settings.aspectRatio)?.label || '默认比例'}</span> : null}
          </span>
        </> : null}
        <span className="player-control-spacer" />
        {jiexiMode
          ? <span className="player-hint player-hint--jiexi">「解析视频无法暂停和快进」</span>
          : <span className="player-hint">{nativeMode ? '← → 快退 / 快进 10 秒 · 确认键暂停 · 返回键隐藏控制栏' : '方向键选择操作 · 返回键隐藏控制栏或退出'}</span>}
        {sources.length > 1 ? <select className="player-source-select focusable" value={sourceIndex} onChange={(e) => replaceEpisode(navigate, `/play/${id}/${Number(e.target.value)}/0`)} data-focus-key="player-source" aria-label="切换线路">{sources.map((item, index) => <option key={item.name} value={index}>{item.name}</option>)}</select> : null}
      </div>
    </div> : null}
    {qualityOpen && !artNativeMode ? <div className="tv-quality-backdrop" onClick={closeQualityMenu}>
      <div className="tv-quality-menu" role="listbox" aria-label="选择清晰度" onClick={(event) => event.stopPropagation()}>
        <div className="tv-quality-title">清晰度</div>
        {qualities.map((item) => <button type="button" key={item.key} className={`tv-quality-option focusable${item.key === currentQuality ? ' is-active' : ''}`} data-quality-key={item.key} data-focus-key={`quality-${item.key}`} role="option" aria-selected={item.key === currentQuality} onClick={() => selectQuality(item.key)}>
          <span>{item.label}</span>{item.key === currentQuality ? <Icon name="check" size={18} /> : null}
        </button>)}
      </div>
    </div> : null}
    {parserOpen ? <Modal title="解析线路" description="仅列出后台“基础设置”中的 A–E 通用解析接口；播放来源请在选集或线路列表中切换" onClose={closeParserMenu} className="tv-parser-modal">
      <div className="tv-parser-list" role="listbox" aria-label="选择解析接口">
        {parserInterfaces.map((item) => <button type="button" key={item.slot} className={`tv-parser-option focusable${item.slot === activeParser ? ' is-active' : ''}`} data-focus-key={`parser-${item.slot}`} data-autofocus={item.slot === activeParser ? true : undefined} role="option" aria-selected={item.slot === activeParser} onClick={() => selectParser(item.slot)}>
          <span><b>{item.slot}</b>{item.name || `接口 ${item.slot}`}</span>{item.slot === activeParser ? <Icon name="check" size={18} /> : null}
        </button>)}
      </div>
    </Modal> : null}
    {contextMode === 'config_error' ? <div className="player-error"><Icon name="film" size={38} /><h2>尚未配置解析接口</h2><p>请在后台“播放器设置 → 基础设置”中填写至少一个可用的 A–E 通用解析接口。</p><div><button className="btn btn-primary focusable" onClick={retry} data-focus-key="player-retry">重新读取</button><button className="btn btn-quiet focusable" onClick={goDetail}>返回详情</button></div></div> : null}
    {contextError ? <div className="player-error"><Icon name="film" size={38} /><h2>播放配置读取失败</h2><p>{contextError}</p><div><button className="btn btn-primary focusable" onClick={retry} data-focus-key="player-retry">重新加载</button><button className="btn btn-quiet focusable" onClick={goDetail}>返回详情</button></div></div> : null}
    {nativeMode && playbackNotice && !blockedError ? <div className="tv-player-notice" role="status">{playbackNotice}</div> : null}
    {blockedError ? <div className="player-error"><Icon name="film" size={38} /><h2>暂时无法播放</h2><p>{blockedError}</p><div><button className="btn btn-primary focusable" onClick={retry} data-focus-key="player-retry">重新加载</button>{sources.length > 1 ? <button className="btn btn-quiet focusable" onClick={() => replaceEpisode(navigate, `/play/${id}/${(sourceIndex + 1) % sources.length}/0`)}>切换下一线路</button> : null}<button className="btn btn-quiet focusable" onClick={goDetail}>返回详情</button></div></div> : null}
    {danmakuEnabled && !artNativeMode ? <TvDanmakuPanel engine={dmEngine} visible={dmPanelOpen && !dmRemoteOpen} onClose={() => { setDmPanelOpen(false); restoreControlFocus('player-danmaku') }} onToast={showToast} onScan={() => setDmRemoteOpen(true)} /> : null}
    {danmakuEnabled && !artNativeMode && dmRemoteOpen ? <RemotePairing scope="danmaku" continuous pool={{ vid: id, source_no: source?.source_no ?? sourceIndex, episode_no: originalEpisodeIndex, episode_name: episode?.name || '' }} showToast={showToast}
      onClose={() => {
        setDmRemoteOpen(false)
        dmPairRef.current = null
        if (dmPanelOpen) window.sessionStorage.setItem('sea-dm-return-scan', '1')
        window.setTimeout(() => {
          if (dmPanelOpen) focusByKey('tv-dm-scan')
          else restoreControlFocus('player-danmaku')
        }, 120)
      }}
      onCommand={async (command) => {
        if (command?.type !== 'danmaku') return
        const payload = command.payload || {}
        setDmRemoteOpen(false)
        setDmPanelOpen(true)
        try {
          if (!danmakuRef.current) throw new Error('弹幕播放器尚未就绪，请稍后重试')
          const result = await danmakuRef.current.send(payload)
          showToast('弹幕发送成功')
        } catch (error) {
          showToast(error.message || '弹幕发送失败')
        }
        window.setTimeout(() => focusByKey('tv-dm-scan'), 120)
      }} /> : null}
    {commentsEnabled && commentsOpen ? <TvCommentsDrawer videoId={id} videoTitle={video.title} onClose={() => { setCommentsOpen(false); restoreControlFocus('player-comments') }} onToast={showToast} initialFocusKey="player-comments" /> : null}
    {effectivePasswordLocked ? <PasswordModal videoId={id} access={access} password={password} setPassword={setPassword} busy={passwordBusy} error={passwordError} onSubmit={unlockPassword} onBack={goDetail} /> : null}
    {purchaseOpen && !effectivePasswordLocked ? <PurchaseModal videoId={id} episodeName={episode.name} access={access} price={accessEpisode.price || access?.money} busy={purchaseBusy} error={purchaseError} loggedIn={!!member} trialMode={artPlayerMode && Number(access?.try_seconds || 0) > 0} onBuy={buyEpisode} onRecharge={() => navigate('/member-center')} onVip={() => navigate('/member-center')} onLogin={() => { setPurchaseOpen(false); navigate('/mine') }} onBack={goDetail} onDismiss={() => setPurchaseOpen(false)} hideClose={trialEndedRef.current} /> : null}

    {showEpisodes ? <Modal title="选集" description={`${video.title} · ${source.name}`} onClose={closeEpisodes} drawer hideClose className="player-episode-modal" backdropClassName="player-episode-backdrop">
      <div className="source-tabs">{sources.map((item, index) => <button type="button" key={item.name} className={`source-tab focusable${index === sourceIndex ? ' is-selected' : ''}`} onClick={() => replaceEpisode(navigate, `/play/${id}/${index}/0`)} data-focus-key="player-modal-source">{item.name}</button>)}</div>
      <div className="episode-grid">{source.episodes.map((item, index) => <button type="button" className={`episode-button focusable${index === episodeIndex ? ' is-current' : ''}`} key={`${item.url}-${index}`} onClick={() => { setShowEpisodes(false); replaceEpisode(navigate, `/play/${id}/${sourceIndex}/${index}`) }} data-focus-key={`player-episode-${index}`} title={item.name}><span className="episode-name"><span className="episode-name-text">{item.name}</span></span><EpisodeAccessBadge access={access} sourceIndex={sourceIndex} episodeIndex={item.index ?? index} /></button>)}</div>
    </Modal> : null}
  </div>
}

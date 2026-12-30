import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { useLocation, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { apiGet, apiPost, getBootInfo, proxyImageUrl } from '../api/client'
import { useRemote } from '../api/hooks'
import { AlertIcon, BackIcon, ChevronRight, CloseIcon, CommentVoteIcon, GridIcon, HeartIcon, PlayIcon, RefreshIcon, ReportIcon, StarIcon } from '../components/Icons'
import LoadState from '../components/LoadState'
import SafeImage from '../components/SafeImage'
import DanmakuPanel from '../components/DanmakuPanel'
import { createVideoPlayer, setMediaSource, createDanmaku, createAdScheduler, destroyPlayer, mountQualityControl } from '../utils/playerBridge'
import { EpisodeGateBadge, PasswordGate, PurchaseGate } from '../components/PlaybackGate'
import WebPlayerStage, { PlayerInfoStage } from '../components/WebPlayerStage'
import { parsePlaySources, isHls, isNativeVideo } from '../utils/play'
import { releaseVideoAwake, setVideoAwake } from '../utils/wakeLock'
import { addHistory, getHistory, updateHistoryProgress } from '../utils/storage'
import {
  episodeAccess,
  episodeHasBadge,
  formatTrialCountdown,
  trialSeconds,
  useVideoAccess
} from '../utils/access'
import { posterUrl, scoreText, hitText, yearText, areaText, initialOf, stripHtml, splitAdminReply, timeAgo } from '../utils/format'

const AUTOPLAY_KEY = 'sea_app_autoplay_next'
const REPORT_REASONS = ['违法违禁', '色情低俗', '广告诈骗', '人身攻击', '侵犯隐私', '剧透', '引战', '恶意刷屏']

function CommentAvatar({ item }) {
  const avatar = String(item.avatar || item.upic || '').trim()
  const [failed, setFailed] = useState(false)

  useEffect(() => {
    setFailed(false)
  }, [avatar])

  return (
    <span className="comment__avatar">
      {avatar && !failed ? (
        <SafeImage
          src={avatar}
          alt={`${item.username || '匿名用户'}的头像`}
          loading="lazy"
          onFinalError={() => setFailed(true)}
        />
      ) : (
        <i>{initialOf(item.username || '匿')}</i>
      )}
    </span>
  )
}

function autoplayNextEnabled() {
  try {
    const value = localStorage.getItem(AUTOPLAY_KEY)
    return value !== 'false' && value !== '0'
  } catch (err) {
    return true
  }
}

export default function Play({ topAdHeight = 0, commentsEnabled = null }) {
  const { id } = useParams()
  const navigate = useNavigate()
  const location = useLocation()
  const restartRequested = Boolean(location.state && location.state.restart)
  const [params] = useSearchParams()
  const videoRef = useRef(null)
  const mediaHostRef = useRef(null)
  const webPlayerRef = useRef(null)
  const playerRef = useRef(null)
  const danmakuRef = useRef(null)
  const adsRef = useRef(null)
  const [dmEngine, setDmEngine] = useState(null)
  const [dmPanelOpen, setDmPanelOpen] = useState(false)
  const [dmSendTip, setDmSendTip] = useState('')
  const [me, setMe] = useState(null)
  const tipTimer = useRef(0)
  const dmSendTipTimer = useRef(0)
  const resumeRef = useRef(0)
  const progressRef = useRef({ si: 0, ei: 0, epName: '', time: 0, duration: 0 })
  const lastSaveRef = useRef(0)
  const saveProgressRef = useRef(() => {})
  const nextEpisodeTimer = useRef(0)
  const preserveFullscreenRef = useRef(false)
  const trialLockedRef = useRef(false)
  const endedHandledRef = useRef(false)
  const resumeAfterPurchaseRef = useRef(false)
  const restartConsumedRef = useRef('')
  const playbackGateRef = useRef({ chargeLocked: false, accessible: true, trialLimit: 0 })
  const canSendDanmakuRef = useRef(true)
  const [playerError, setPlayerError] = useState('')
  const [playbackNotice, setPlaybackNotice] = useState('')
  const playbackManagerRef = useRef(null)
  const [playerFullscreen, setPlayerFullscreen] = useState(false)
  const [playerControlsVisible, setPlayerControlsVisible] = useState(true)
  const [clockText, setClockText] = useState('')
  const [tapToPlay, setTapToPlay] = useState(false)
  const [retryKey, setRetryKey] = useState(0)
  const [playerContext, setPlayerContext] = useState(null)
  const [contextLoading, setContextLoading] = useState(true)
  const [contextError, setContextError] = useState('')
  const [lineSheetOpen, setLineSheetOpen] = useState(false)
  const [activeParser, setActiveParser] = useState('')
  const [accessRevision, setAccessRevision] = useState(0)
  const [preAdDone, setPreAdDone] = useState(false)
  const [passwordBusy, setPasswordBusy] = useState(false)
  const [passwordError, setPasswordError] = useState('')
  const [purchaseBusy, setPurchaseBusy] = useState(false)
  const [purchaseError, setPurchaseError] = useState('')
  const [trialLocked, setTrialLocked] = useState(false)
  const [trialRemaining, setTrialRemaining] = useState(0)
  const [favorited, setFavorited] = useState(false)
  const [reportBusy, setReportBusy] = useState(false)
  const [actionTip, setActionTip] = useState('')
  const [commentText, setCommentText] = useState('')
  const [commentActive, setCommentActive] = useState(false)
  const [commentBusy, setCommentBusy] = useState(false)
  const [commentTip, setCommentTip] = useState('')
  const [localComments, setLocalComments] = useState([])
  const [comments, setComments] = useState([])
  const [commentTotal, setCommentTotal] = useState(0)
  const [commentPage, setCommentPage] = useState(1)
  const [commentHasMore, setCommentHasMore] = useState(false)
  const [commentLoadingMore, setCommentLoadingMore] = useState(false)
  const [reportingComment, setReportingComment] = useState(null)
  const [replyTo, setReplyTo] = useState(null)
  const [commentVoting, setCommentVoting] = useState({})
  const commentInputRef = useRef(null)
  const commentFormRef = useRef(null)
  const episodeGridRef = useRef(null)

  // className 由 React 统一维护；全屏等状态重渲染不能覆盖桥接层设置的弹幕禁用态。
  const dmDisabled = !dmEngine || !dmEngine.config?.enabled
  const dmEnabled = Boolean(dmEngine?.config?.enabled)

  const showDmSendTip = useCallback((text) => {
    if (!text) return
    setDmSendTip(text)
    window.clearTimeout(dmSendTipTimer.current)
    dmSendTipTimer.current = window.setTimeout(() => setDmSendTip(''), 2600)
  }, [])

  const si = Math.max(0, Number(params.get('s')) || 0)
  const ei = Math.max(0, Number(params.get('e')) || 0)

  const bootInfo = getBootInfo()
  const playAds = (bootInfo && bootInfo.app && bootInfo.app.ads) || {}
  const preAd = playAds.player_pre
  const hasPreAd = false

  const { data, loading, error } = useRemote(
    () => apiGet('videodetail', { id }, { cache: 30 }),
    [id]
  )

  const title = (data && data.v_name) || '播放'
  const pic = proxyImageUrl(posterUrl(data || {}))
  const sources = useMemo(
    () => parsePlaySources(data && (data.playdata || data.v_playdata)),
    [data]
  )
  const sourceIndex = sources[si] ? si : 0
  const source = sources[sourceIndex] || null
  const episodes = (source && source.episodes) || []
  const epIndex = Math.min(ei, Math.max(0, episodes.length - 1))
  const episode = episodes[epIndex] || null
  const url = episode ? episode.url : ''
  const { access, refreshAccess, applyAccess, patchAccess } = useVideoAccess(id, data)
  const originalEpisodeIndex = episode?.index ?? epIndex
  const accessEpisode = episodeAccess(access, sourceIndex, originalEpisodeIndex)
  const contextUnavailable = Boolean(contextError) && !contextLoading && !playerContext
  const contextPending = !playerContext && contextLoading
  const accessControl = playerContext ? playerContext.access_control === true : true
  const artPlayerMode = ['dm', 'art'].includes(playerContext?.selected_from)
  const artNativeMode = playerContext?.selected_from === 'art'
  const playbackEpisode = playerContext?.effective_access
    ? { ...accessEpisode, ...playerContext.effective_access }
    : accessEpisode
  const passwordEnabled = accessControl && (access
    ? Boolean(playbackEpisode.password_required || (!access.sources?.length && (access.v_psd_enabled ?? access.password_required)))
    : Boolean(data && data.v_psd_enabled))
  const passwordUnlocked = !passwordEnabled || Boolean(access && access.password_unlocked)
  const serverPasswordBlocked = playerContext?.mode === 'blocked' && playerContext.blocked === 'password'
  const serverPurchaseBlocked = playerContext?.mode === 'blocked' && playerContext.blocked === 'purchase'
  const passwordGate = accessControl && !contextUnavailable && !contextPending && ((passwordEnabled && !passwordUnlocked) || serverPasswordBlocked)
  const trialLimit = accessControl && artPlayerMode ? trialSeconds(access, playbackEpisode) : 0
  const chargeLocked = accessControl && (Boolean(
    episode && access && playbackEpisode.chargeable && !playbackEpisode.accessible && trialLimit <= 0
  ) || serverPurchaseBlocked)
  const trialGate = accessControl && Boolean(
    episode && access && playbackEpisode.chargeable && !playbackEpisode.accessible && trialLimit > 0
  )
  const blockedByPurchase = accessControl && !contextUnavailable && !contextPending && Boolean(serverPurchaseBlocked || (
    episode &&
      access &&
      playbackEpisode.chargeable &&
      !playbackEpisode.accessible &&
      (chargeLocked || trialLocked)
  ))
  const gateOpen = !contextUnavailable && (passwordGate || blockedByPurchase)
  const canWatch = !access || !playbackEpisode.chargeable || Boolean(playbackEpisode.accessible)
  const playbackAllowed = Boolean(
    url &&
      !contextUnavailable &&
      (access || !accessControl) &&
      passwordUnlocked &&
      (!accessControl || !playbackEpisode.chargeable || playbackEpisode.accessible || trialLimit > 0)
  )
  const gateQr =
    (data && data.play_password_qr) || (access && access.password_qr) || '/pic/ewm.png'
  const contextMode = playerContext?.mode || ''
  const webMode = contextMode === 'web'
  const infoMode = contextMode === 'external_info' || contextMode === 'cloud_info'
  const nativeMode = contextMode === 'native'
  const contextBlocked = contextMode === 'blocked'
  const showNativeStage = nativeMode && playbackAllowed && !contextBlocked && !serverPurchaseBlocked && !serverPasswordBlocked
  const showGate = passwordGate || blockedByPurchase || contextBlocked
  const stageLoading = contextLoading || !access || (playbackAllowed && !playerContext && !contextError)

  playbackGateRef.current = {
    chargeLocked,
    accessible: canWatch && !passwordGate,
    artPlayer: artPlayerMode,
    trialLimit,
    trialGate,
    trialLocked,
    passwordGate,
    epIndex,
    episodesLength: episodes.length,
    si: sourceIndex
  }
  canSendDanmakuRef.current = Boolean(playbackEpisode.accessible && !passwordGate)

  const score = scoreText(data && data.v_score)
  const scorenum = Number((data && data.v_scorenum) || 0)
  const metaLine = [
    data && data.typename,
    yearText(data || {}),
    areaText(data || {}),
    data && data.v_note && String(data.v_note) !== '0' ? data.v_note : ''
  ]
    .filter(Boolean)
    .join(' · ')

  useEffect(() => {
    let alive = true
    setComments([])
    setCommentTotal(0)
    setCommentPage(1)
    setCommentHasMore(false)
    if (commentsEnabled !== true) {
      return () => { alive = false }
    }
    apiGet('commentlist', { vid: id, page: 1, pagesize: 20 }, { cache: 0 })
      .then((res) => {
        if (!alive) return
        setComments((res && res.list) || [])
        setCommentTotal(Number((res && res.total) || 0))
        setCommentHasMore(Boolean(res && Number(res.page) < Number(res.totalpage)))
      })
      .catch(() => {})
    return () => {
      alive = false
    }
  }, [id, commentsEnabled])

  useEffect(() => {
    apiGet('myprofile', {}, { cache: 0 }).then(setMe).catch(() => setMe(null))
  }, [])

  useEffect(() => {
    setPlayerError('')
    setTapToPlay(false)
  }, [url])

  useEffect(() => {
    if (!id || !episode) return undefined
    let alive = true
    setContextLoading(true)
    setContextError('')
    setPlayerContext(null)
    setLineSheetOpen(false)
    setActiveParser('')
    apiGet('playercontext', {
      id,
      s: sourceIndex,
      e: originalEpisodeIndex
    }, { cache: 0 }).then((result) => {
      if (!alive) return
      setPlayerContext(result || null)
      if (result && result.mode !== 'blocked') {
        const isNative = result.mode === 'native'
        updateHistoryProgress(id, {
          si: sourceIndex,
          ei: epIndex,
          epName: episode?.name || '',
          ...(isNative ? {} : { position: 0, duration: 0 }),
          progressMode: isNative ? 'native' : 'web',
          resumeSupported: isNative
        })
      }
      // 权限可能在购买、解锁或会员刷新后变化，同步合并服务端最新快照。
      if (result && result.mode === 'blocked') refreshAccess().catch(() => {})
    }).catch((err) => {
      if (alive) setContextError(err?.message || '播放配置读取失败，请重试')
    }).finally(() => {
      if (alive) setContextLoading(false)
    })
    return () => { alive = false }
  }, [id, sourceIndex, originalEpisodeIndex, Boolean(episode), episode?.url, retryKey, accessRevision]) // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    trialLockedRef.current = false
    endedHandledRef.current = false
    setTrialLocked(false)
    setTrialRemaining(0)
    setPurchaseError('')
    setPasswordError('')
    setPasswordBusy(false)
    setPurchaseBusy(false)
    setActionTip('')
    setDmSendTip('')
    window.clearTimeout(dmSendTipTimer.current)
    const keepFullscreen = preserveFullscreenRef.current || location.state?.preserveFullscreen === true
    preserveFullscreenRef.current = false
    const canPreserve = keepFullscreen && Boolean(playerRef.current?.seaFullscreen?.get?.())
    if (canPreserve) {
      // 自动连播只更换媒体地址，复用同一个页面全屏容器与播放器实例。
      setPlayerFullscreen(true)
      playerRef.current.seaFullscreen.set(true, false)
    } else {
      setPlayerFullscreen(false)
      playerRef.current?.seaFullscreen?.set(false, false)
    }
    resumeAfterPurchaseRef.current = false
    window.clearTimeout(nextEpisodeTimer.current)
  }, [id, sourceIndex, epIndex])

  useEffect(() => {
    const frame = window.requestAnimationFrame(() => playerRef.current?.seaUpdateEpisodeNav?.())
    return () => window.cancelAnimationFrame(frame)
  }, [id, sourceIndex, epIndex, episodes.length])

  useEffect(() => {
    const grid = episodeGridRef.current
    const active = grid?.querySelector('.episode.is-active')
    if (!grid || !active) return undefined
    const frame = window.requestAnimationFrame(() => {
      const activeTop = active.getBoundingClientRect().top - grid.getBoundingClientRect().top + grid.scrollTop
      const target = activeTop - (grid.clientHeight - active.offsetHeight) / 2
      grid.scrollTop = Math.max(0, target)
    })
    return () => window.cancelAnimationFrame(frame)
  }, [id, sourceIndex, epIndex, episodes.length, loading])

  useEffect(() => {
    if (!playerFullscreen) return undefined
    document.body.classList.add('player-fullscreen-lock')
    document.documentElement.classList.add('player-fullscreen-lock')
    const routeView = document.querySelector('.route-view')
    const previousAnimation = routeView?.style.animation
    const previousTransform = routeView?.style.transform
    const previousFilter = routeView?.style.filter
    const previousPerspective = routeView?.style.perspective
    const previousContain = routeView?.style.contain
    // 路由动画/transform/filter 会改变 fixed 的包含块，导致全屏底部停在页面中部。
    if (routeView) {
      routeView.style.animation = 'none'
      routeView.style.transform = 'none'
      routeView.style.filter = 'none'
      routeView.style.perspective = 'none'
      routeView.style.contain = 'none'
    }
    // 全屏容器用 inset:0 四边锚定视口，无需写宽高变量（写死高度会因 innerHeight 不含底部安全区而留黑）。
    // 这里仅触发 ArtPlayer 内部重排，让视频与控制栏跟随视口变化。
    const syncViewport = () => {
      playerRef.current?.seaFullscreen?.refresh?.()
    }
    const timers = [0, 80, 240, 520, 900].map((delay) => window.setTimeout(syncViewport, delay))
    window.addEventListener('resize', syncViewport)
    window.addEventListener('orientationchange', syncViewport)
    window.visualViewport?.addEventListener?.('resize', syncViewport)
    window.screen?.orientation?.addEventListener?.('change', syncViewport)
    // iOS PWA 全屏时禁止下拉刷新：除可滚动浮层与进度/滑块交互外，拦截单指 touchmove 的默认行为。
    const onFullscreenTouchMove = (event) => {
      if (event.touches?.length !== 1) return
      const target = event.target
      if (target?.closest?.('.art-progress,.art-control-progress,.apd-slider,.apd-input,input,textarea,.sea-dm-native-pop')) return
      let node = target
      while (node && node !== document.body && node !== document.documentElement) {
        const style = window.getComputedStyle(node)
        if (/(auto|scroll)/.test(style.overflowY) && node.scrollHeight > node.clientHeight + 1) return
        node = node.parentElement
      }
      if (event.cancelable) event.preventDefault()
    }
    document.addEventListener('touchmove', onFullscreenTouchMove, { passive: false })
    return () => {
      timers.forEach((timer) => window.clearTimeout(timer))
      document.body.classList.remove('player-fullscreen-lock')
      document.documentElement.classList.remove('player-fullscreen-lock')
      if (routeView) {
        routeView.style.animation = previousAnimation || ''
        routeView.style.transform = previousTransform || ''
        routeView.style.filter = previousFilter || ''
        routeView.style.perspective = previousPerspective || ''
        routeView.style.contain = previousContain || ''
      }
      window.removeEventListener('resize', syncViewport)
      window.removeEventListener('orientationchange', syncViewport)
      window.visualViewport?.removeEventListener?.('resize', syncViewport)
      window.screen?.orientation?.removeEventListener?.('change', syncViewport)
      document.removeEventListener('touchmove', onFullscreenTouchMove)
    }
  }, [playerFullscreen])

  useEffect(() => {
    if (!playerFullscreen) return undefined
    const updateClock = () => {
      const now = new Date()
      setClockText(`${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`)
    }
    updateClock()
    const timer = window.setInterval(updateClock, 15000)
    return () => window.clearInterval(timer)
  }, [playerFullscreen])

  useEffect(() => {
    if (trialGate && !trialLockedRef.current) setTrialRemaining(trialLimit)
  }, [id, sourceIndex, epIndex, trialGate, trialLimit, playbackEpisode.accessible])

  useEffect(() => {
    if (!resumeAfterPurchaseRef.current || !playbackEpisode.accessible || passwordGate) return
    resumeAfterPurchaseRef.current = false
    const el = videoRef.current
    if (!el) return
    const target = Math.max(0, Number(resumeRef.current) || 0)
    if (!el.currentSrc && !el.getAttribute('src')) return
    if (target > 0 && Number.isFinite(el.duration) && target < el.duration - 1) {
      try {
        el.currentTime = target
      } catch (err) {
        /* 媒体就绪后仍可从当前位置继续 */
      }
    }
    el._seaArt?.__seaMediaPolicy?.play({ reason: 'purchase-resume' })?.catch(() => setTapToPlay(true))
  }, [playbackEpisode.accessible, passwordGate, playbackAllowed])

  useEffect(() => {
    setCommentText('')
    setCommentActive(false)
    setCommentTip('')
    setLocalComments([])
    setFavorited(false)
  }, [id])

  useEffect(() => {
    if (!data || !data.v_id) return undefined
    let alive = true
    apiGet('favorite', { action: 'state', vid: data.v_id }, { cache: 0 })
      .then((res) => {
        if (alive) setFavorited(Boolean(res && res.favorited))
      })
      .catch(() => {})
    return () => {
      alive = false
    }
  }, [data && data.v_id])

  useEffect(
    () => () => {
      window.clearTimeout(tipTimer.current)
      window.clearTimeout(dmSendTipTimer.current)
      window.clearTimeout(nextEpisodeTimer.current)
    },
    []
  )

  // 记录视频信息，保留已有的集数与播放进度
  useEffect(() => {
    if (!data || !data.v_id) return
    addHistory({
      id: data.v_id,
      name: data.v_name,
      pic,
      note: data.v_note,
      score: data.v_score
    })
  }, [data])

  // 进入播放页时恢复上次观看的集数与进度；未购试看始终从头开始。
  useEffect(() => {
    const hist = getHistory().find((one) => String(one.id) === String(id))
    const sameEpisode =
      Boolean(hist) &&
      Number(hist.si || 0) === sourceIndex &&
      Number(hist.ei || 0) === epIndex
    const historyPosition = sameEpisode ? Math.max(0, Number(hist.position) || 0) : 0
    const routeKey = `${id}:${sourceIndex}:${epIndex}`
    const restartNow = restartRequested && restartConsumedRef.current !== routeKey
    if (restartNow) restartConsumedRef.current = routeKey
    const dmTime = Math.max(0, Number(params.get('dmtime')) || 0)
    const position = dmTime > 0 ? dmTime : (trialGate || restartNow ? 0 : historyPosition)
    resumeRef.current = position
    progressRef.current = {
      si: sourceIndex,
      ei: epIndex,
      epName: episode ? episode.name : '',
      time: position,
      duration: sameEpisode ? Math.max(0, Number(hist.duration) || 0) : 0
    }
    lastSaveRef.current = 0
  }, [id, sourceIndex, epIndex, episode && episode.name, trialGate, trialLimit, restartRequested, params])

  const lockTrialPlayback = useCallback((el) => {
    if (!el) return
    const gate = playbackGateRef.current
    if (!gate.trialGate || gate.accessible || gate.passwordGate) return
    const limit = Math.max(0, Number(gate.trialLimit) || 0)
    try {
      el.pause()
      if (Number.isFinite(el.currentTime) && el.currentTime > limit) {
        el.currentTime = limit
      }
    } catch (err) {
      /* 忽略媒体尚未就绪时的跳转异常 */
    }
    trialLockedRef.current = true
    setTrialLocked(true)
    setTrialRemaining(0)
    setTapToPlay(false)
    saveProgressRef.current()
  }, [])

  useEffect(() => {
    const host = mediaHostRef.current
    if (!host || !url || !playbackAllowed || !nativeMode || serverPurchaseBlocked || serverPasswordBlocked) return undefined

    // 播放前广告未关闭时不加载片源，密码/购买门未解除时同样不加载。
    if (!preAdDone && hasPreAd) return undefined

    let cancelled = false
    let mediaExtras = {}
    let firstStart = true
    if (!playerRef.current) {
      playerRef.current = createVideoPlayer(host, {
        controls: true,
        artNative: artNativeMode,
        onFullscreenChange: setPlayerFullscreen,
        onControlsVisibilityChange: setPlayerControlsVisible,
        onMediaElement: (media) => { videoRef.current = media },
        getEpisodeNavState: () => {
          const current = playbackGateRef.current
          return { next: current.epIndex < current.episodesLength - 1 }
        },
        onNavigateEpisode: () => {
          const current = playbackGateRef.current
          const nextIndex = current.epIndex + 1
          if (nextIndex >= current.episodesLength) return
          goEpisode(nextIndex, current.si, Boolean(playerRef.current?.seaFullscreen?.get?.()))
        }
      })
    }
    const player = playerRef.current
    const el = videoRef.current || player?.video || player?.query?.('video') || null
    if (!el) return undefined
    videoRef.current = el
    const mediaPolicy = window.SeaPlayback.getMediaPolicy(player)

    const start = () => {
      if (cancelled || !el || trialLockedRef.current) return
      mediaPolicy.play({ reason: 'source-ready' }).then(() => setTapToPlay(false)).catch(() => setTapToPlay(true))
    }

    const applyResume = () => {
      const gate = playbackGateRef.current
      const manager = playbackManagerRef.current
      const switchingTarget = Number(manager?.resumeAt) || 0
      const target = switchingTarget > 0
        ? switchingTarget
        : gate.trialGate && !gate.accessible ? 0 : Number(resumeRef.current) || 0
      if (switchingTarget > 0) manager.resumeAt = 0
      if (target > 0 && (!el.duration || target < el.duration - 1)) {
        try {
          el.currentTime = target
        } catch (err) {
          /* 忽略跳转异常 */
        }
      }
      if (gate.trialGate && !gate.accessible && gate.trialLimit > 0 && target > gate.trialLimit) {
        try {
          el.currentTime = gate.trialLimit
        } catch (err) {
          /* 忽略跳转异常 */
        }
      }
    }
    el.addEventListener('loadedmetadata', applyResume)
    const onMediaError = () => {
      const manager = playbackManagerRef.current
      if (manager?.current && !manager._seaIgnoreErrors) manager.failCurrent(manager.currentAttemptId(), 'media')
    }
    el.addEventListener('error', onMediaError)
    const onTimeUpdate = () => handleTimeUpdate()
    const onSeeked = () => handleSeeked()
    const onPlay = () => {
      setVideoAwake(true)
      handlePlay()
    }
    const onPlaying = () => {
      setVideoAwake(true)
      playbackManagerRef.current?.playing(playbackManagerRef.current.currentAttemptId())
    }
    const onPause = () => {
      setVideoAwake(false)
      saveProgressRef.current()
    }
    const onEnded = () => {
      setVideoAwake(false)
      handleEnded()
    }
    const onEmptied = () => setVideoAwake(false)
    const onCanPlay = () => playbackManagerRef.current?.ready(playbackManagerRef.current.currentAttemptId())
    el.addEventListener('canplay', onCanPlay)
    el.addEventListener('timeupdate', onTimeUpdate)
    el.addEventListener('seeked', onSeeked)
    el.addEventListener('play', onPlay)
    el.addEventListener('playing', onPlaying)
    el.addEventListener('pause', onPause)
    el.addEventListener('ended', onEnded)
    el.addEventListener('emptied', onEmptied)

    const removeExtras = (extras) => {
      if (extras?.flv) { try { extras.flv.destroy() } catch (e) {} }
      if (extras?.dash) { try { extras.dash.reset() } catch (e) {} }
      if (extras?.hls) { try { extras.hls.destroy() } catch (e) {} }
    }
    const manager = new window.SeaPlayback.Manager({
      url,
      from: episode?.player || source?.name || '',
      parse: (originalUrl) => apiGet('playparse', { url: originalUrl, from: episode?.player || source?.name || '' }, { cache: 0 }).then((data) => {
        if (artNativeMode && data && Array.isArray(data.qualities) && data.qualities.length) {
          return { ...data, default_key: data.default_key || data.qualities[0].key, manual_required: false }
        }
        return data
      }),
      load: async (candidate) => {
        mediaPolicy.prepareSource()
        const extras = await setMediaSource(player, candidate.url, candidate.type, manager.currentAttemptId())
        if (!cancelled) {
          mediaExtras = extras || {}
          start()
        } else {
          removeExtras(extras)
        }
        return extras
      },
      dispose: (extras) => {
        manager._seaIgnoreErrors = true
        removeExtras(extras)
        try { el.removeAttribute('src'); el.load() } catch (e) {}
        window.setTimeout(() => { manager._seaIgnoreErrors = false }, 100)
      },
      capturePosition: () => Number(el.currentTime) || 0,
      onResume: (position) => { resumeRef.current = position },
      onState: (state) => {
        if (cancelled) return
        if (state.status === 'parsing') { setPlayerError(''); setPlaybackNotice('正在解析播放地址…') }
        else if (state.status === 'loading') { setPlayerError(''); setPlaybackNotice('') }
        else if (state.status === 'switching') setPlaybackNotice('正在切换播放地址…')
        else if (state.status === 'manual') { setPlayerError(''); setPlaybackNotice('请选择清晰度后播放') }
        else if (state.status === 'error') { setPlaybackNotice(''); setPlayerError('无法获取播放地址') }
        else if (state.status === 'playing') { setPlaybackNotice(''); setPlayerError('') }
      }
    })
    playbackManagerRef.current = manager
    player.__seaPlaybackManager = manager
    if (!artNativeMode) mountQualityControl(player, manager)
    manager.start()

    return () => {
      const current = Number(el.currentTime) || 0
      if (current > 0) {
        resumeRef.current = current
        progressRef.current.time = current
        progressRef.current.duration = Number(el.duration) || progressRef.current.duration
        saveProgressRef.current()
      }
      cancelled = true
      manager.destroy()
      if (playbackManagerRef.current === manager) playbackManagerRef.current = null
      if (player.__seaPlaybackManager === manager) delete player.__seaPlaybackManager
      if (mediaExtras.flv) mediaExtras.flv.destroy()
      if (mediaExtras.dash) mediaExtras.dash.reset()
      if (mediaExtras.hls) mediaExtras.hls.destroy()
      el.removeEventListener('loadedmetadata', applyResume)
      el.removeEventListener('timeupdate', onTimeUpdate)
      el.removeEventListener('seeked', onSeeked)
      el.removeEventListener('play', onPlay)
      el.removeEventListener('playing', onPlaying)
      el.removeEventListener('pause', onPause)
      el.removeEventListener('ended', onEnded)
      el.removeEventListener('emptied', onEmptied)
      el.removeEventListener('canplay', onCanPlay)
      el.removeEventListener('error', onMediaError)
      releaseVideoAwake()
      mediaPolicy.cancel()
      player.pause()
      player.reset()
      videoRef.current = null
    }
  }, [
    url,
    retryKey,
    preAdDone,
    hasPreAd,
    playbackAllowed,
    nativeMode,
    serverPurchaseBlocked,
    serverPasswordBlocked,
    trialGate,
    trialLimit,
    playbackEpisode.accessible,
    lockTrialPlayback,
    artNativeMode
  ])

  useEffect(() => () => {
    releaseVideoAwake()
    // 离开播放页前复位应用内全屏状态，避免锁定样式或延迟布局任务残留。
    if (playerRef.current?.seaFullscreen?.get?.()) playerRef.current.seaFullscreen.set(false, false)
    if (danmakuRef.current) danmakuRef.current.destroy()
    if (adsRef.current) adsRef.current.destroy()
    if (playerRef.current) destroyPlayer(playerRef.current)
  }, [])

  useEffect(() => {
    const el = videoRef.current
    const mediaPolicy = el?._seaArt?.__seaMediaPolicy || null
    const container = mediaHostRef.current?.closest('.player')
    if (!el || !container || !playbackAllowed || !episode || !nativeMode) return undefined
    let cancelled = false
    const sourceNo = Number(source?.source_no ?? sourceIndex)
    const uid = Number(me?.id || 0)
    const pool = { vid: Number(id), source_no: sourceNo, episode_no: originalEpisodeIndex }
    if (!artNativeMode) {
      createDanmaku({ ...pool, api: 'danmaku', terminal: 'mobile', video: el, container, uid, currentUser: me?.username || '', nativeEmitter: true, canSend: () => canSendDanmakuRef.current, onNotice: showTip, onSendNotice: showDmSendTip, onAuthRequired: goLogin }).then((engine) => {
        if (cancelled) { engine.destroy(); return }
        danmakuRef.current = engine
        setDmEngine(engine)
      }).catch(() => {})
    }
    createAdScheduler({ ...pool, api: 'playerads', terminal: 'mobile', video: el, mediaContainer: container,
      onNotice: showTip,
      onResume: (_slot, state) => {
        if (!state?.resume) return
        mediaPolicy.play({ reason: 'ad-resume' }).catch(() => {})
      },
      onNavigate: (href) => { if (href.startsWith('/')) navigate(href) },
      canPlay: () => !trialLockedRef.current && !passwordGate && !blockedByPurchase
    }).then((scheduler) => {
      if (cancelled) { scheduler.destroy(); return }
      adsRef.current = scheduler
      scheduler.load(pool)
    }).catch(() => {})
    const onSeeked = () => danmakuRef.current?.seek()
    el.addEventListener('seeked', onSeeked)
    return () => {
      cancelled = true
      el.removeEventListener('seeked', onSeeked)
      if (danmakuRef.current) danmakuRef.current.destroy()
      if (adsRef.current) adsRef.current.destroy()
      danmakuRef.current = null
      adsRef.current = null
      setDmEngine(null)
    }
  }, [id, sourceIndex, originalEpisodeIndex, url, playbackAllowed, nativeMode, Boolean(episode), me?.id, playerError, retryKey, artNativeMode])

  useEffect(() => {
    const player = playerRef.current
    if (!player || !dmEngine || !dmEnabled) {
      // 全站关闭弹幕时，若面板此前处于打开状态也一并收起。
      if (!dmEnabled) setDmPanelOpen(false)
      return undefined
    }
    // 与 Web 一致：播放器设置菜单中的“弹幕互动”打开弹幕列表。
    let control = null
    try {
      control = player.setting.add({
        name: 'danmakuInteraction',
        html: '弹幕互动',
        tooltip: '',
        icon: '<i class="art-icon art-icon-sea-dm"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2.5" y="4.5" width="19" height="13" rx="3"/><path d="M7 9h4M14 9h3M7 13h7M17 13h.01M8 17.5v2l3.5-2"/></svg></i>',
        onClick: () => {
          try { player.setting.show = false } catch (e) { /* ignore */ }
          setDmPanelOpen(true)
          // ArtPlayer 会将返回值写入设置项右侧说明，必须返回空字符串避免显示 undefined。
          return ''
        }
      })
      player.seaPlaceDanmakuSetting?.()
    } catch (e) { /* 菜单已存在或播放器尚未就绪时忽略 */ }
    return () => {
      try {
        if (control && player.setting?.cache?.has?.('danmakuInteraction')) player.setting.remove('danmakuInteraction')
      } catch (e) { /* 播放器销毁后无需清理 */ }
    }
  }, [dmEngine, dmEnabled])

  useEffect(() => {
    const root = mediaHostRef.current?.closest('.player')
    const input = root?.querySelector('.apd-input')
    if (!root || !input) return undefined
    // 输入弹幕或操作原生弹幕设置时保持播放器控制栏和弹幕条可见。
    const arm = () => {
      try { playerRef.current.controls.show = true } catch (e) { /* ignore */ }
      root.classList.remove('dm-bar-hidden')
    }
    input.addEventListener('focus', arm)
    input.addEventListener('input', arm)
    root.addEventListener('focusin', arm)
    return () => {
      input.removeEventListener('focus', arm)
      input.removeEventListener('input', arm)
      root.removeEventListener('focusin', arm)
    }
  }, [dmEngine])

  useEffect(() => {
    if (playerRef.current && !videoRef.current) {
      videoRef.current = playerRef.current.video || playerRef.current.query?.('video') || null
    }
  }, [playerError, retryKey, url])

  const saveProgress = () => {
    const prev = progressRef.current
    if (!prev || !playerContext || contextBlocked) return
    const el = videoRef.current
    const current = el ? Number(el.currentTime) : NaN
    const sameEpisode = prev.si === sourceIndex && prev.ei === epIndex
    const savedEpisode = episodeAccess(access, prev.si, prev.ei)
    const savedTrialSeconds = trialSeconds(access, savedEpisode)
    const trialCap =
      sameEpisode && savedEpisode.chargeable && !savedEpisode.accessible && savedTrialSeconds > 0
        ? savedTrialSeconds
        : 0
    const rawTime = nativeMode && Number.isFinite(current) && current > 0 ? current : (nativeMode ? prev.time : 0)
    const time = trialCap > 0 ? Math.min(rawTime, trialCap) : rawTime
    if (Number.isFinite(current) && current > 0) resumeRef.current = time
    const duration = nativeMode && el && Number(el.duration) > 0 ? Number(el.duration) : (nativeMode ? prev.duration : 0)
    progressRef.current = { ...prev, time, duration }
    updateHistoryProgress(id, {
      si: prev.si,
      ei: prev.ei,
      epName: prev.epName,
      position: Math.max(0, Math.floor(time || 0)),
      duration: Math.max(0, Math.floor(duration || 0)),
      progressMode: nativeMode ? 'native' : 'web',
      resumeSupported: nativeMode
    })
  }
  saveProgressRef.current = saveProgress

  // 离开页面时保存最后进度
  useEffect(() => () => saveProgressRef.current(), [])

  const handleTimeUpdate = () => {
    const el = videoRef.current
    if (!el) return
    const current = Number(el.currentTime) || 0
    const gate = playbackGateRef.current

    if (gate.trialGate && !gate.accessible && !gate.passwordGate) {
      const limit = Math.max(0, Number(gate.trialLimit) || 0)
      if (trialLockedRef.current || current >= limit) {
        if (current > limit) {
          try {
            el.currentTime = limit
          } catch (err) {
            /* 忽略拖动中的跳转异常 */
          }
        }
        lockTrialPlayback(el)
        return
      }
      setTrialRemaining(Math.max(0, limit - current))
    }

    if (current > 0) progressRef.current.time = current
    if (Number(el.duration) > 0) progressRef.current.duration = Number(el.duration)
    // 部分 Android WebView 在片尾只暂停而不派发 ended；实际播放到末尾时补齐连播事件。
    if (!el.paused && Number.isFinite(el.duration) && el.duration > 0 && current >= el.duration - 0.35) {
      handleEnded()
      return
    }
    const now = Date.now()
    if (now - lastSaveRef.current >= 5000) {
      lastSaveRef.current = now
      saveProgress()
    }
  }

  const handleSeeked = () => {
    const el = videoRef.current
    const gate = playbackGateRef.current
    if (!el || !gate.trialGate || gate.accessible || gate.passwordGate) return
    const limit = Math.max(0, Number(gate.trialLimit) || 0)
    if (Number(el.currentTime) >= limit || trialLockedRef.current) {
      try {
        el.currentTime = limit
      } catch (err) {
        /* 忽略跳转异常 */
      }
      lockTrialPlayback(el)
    }
  }

  const handlePlay = () => {
    const el = videoRef.current
    const gate = playbackGateRef.current
    if (!el || !gate.trialGate || gate.accessible || gate.passwordGate) return
    if (trialLockedRef.current || Number(el.currentTime) >= Number(gate.trialLimit) || 0) {
      lockTrialPlayback(el)
    }
  }

  const handleEnded = () => {
    if (endedHandledRef.current) return
    endedHandledRef.current = true
    const el = videoRef.current
    const gate = playbackGateRef.current
    saveProgress()
    if (gate.trialGate && !gate.accessible) {
      lockTrialPlayback(el)
      return
    }
    if (gate.passwordGate || trialLockedRef.current || !gate.accessible) return
    if (!gate.artPlayer) return
    if (!autoplayNextEnabled() || gate.epIndex >= gate.episodesLength - 1) return

    const nextIndex = gate.epIndex + 1
    const nextEpisode = episodes[nextIndex]
    window.clearTimeout(nextEpisodeTimer.current)
    window.clearTimeout(tipTimer.current)
    setActionTip(`即将播放${(nextEpisode && nextEpisode.name) || `第${nextIndex + 1}集`}`)
    tipTimer.current = window.setTimeout(() => setActionTip(''), 2600)
    nextEpisodeTimer.current = window.setTimeout(() => {
      // 倒计时期间用户若已主动退出全屏，不再强制恢复。
      const keepFullscreen = Boolean(playerRef.current?.seaFullscreen?.get?.())
      goEpisode(nextIndex, gate.si, keepFullscreen)
    }, 1200)
  }

  const closePreAd = useCallback(() => setPreAdDone(true), [])

  const goEpisode = (nextIndex, nextSource = sourceIndex, keepFullscreen = false) => {
    window.clearTimeout(nextEpisodeTimer.current)
    saveProgressRef.current()
    preserveFullscreenRef.current = Boolean(keepFullscreen) &&
      Boolean(playerRef.current?.seaFullscreen?.get?.())
    navigate(`/play/${id}?s=${nextSource}&e=${nextIndex}`, {
      replace: true,
      state: preserveFullscreenRef.current ? { preserveFullscreen: true } : {}
    })
  }

  const startPlayback = () => {
    const el = videoRef.current
    if (!el || passwordGate || chargeLocked || trialLockedRef.current) return
    setTapToPlay(false)
    el._seaArt?.__seaMediaPolicy?.play({ reason: 'tap-to-play', userGesture: true, force: true }).catch(() => {})
  }

  const goLogin = () => {
    navigate('/login', { state: { from: location.pathname + location.search } })
  }

  const goDetail = () => navigate(`/detail/${id}`)

  const unlockPassword = async (password) => {
    if (passwordBusy || !password) return
    setPasswordBusy(true)
    setPasswordError('')
    try {
      await apiPost('unlockplaypassword', { vid: id, password })
      patchAccess({ password_unlocked: true, password_required: false })
      setAccessRevision((value) => value + 1)
      try {
        await refreshAccess()
      } catch (err) {
        // 解锁结果已成功，授权刷新失败不阻塞本次播放。
      }
    } catch (err) {
      if (err && err.code === 2001) {
        goLogin()
        return
      }
      setPasswordError((err && err.message) || '密码解锁失败，请重试')
    } finally {
      setPasswordBusy(false)
    }
  }

  const buyCurrentEpisode = async () => {
    if (purchaseBusy || !episode) return
    if (!access || !access.logged_in) {
      goLogin()
      return
    }
    setPurchaseBusy(true)
    setPurchaseError('')
    try {
      const res = await apiPost('buyvideo', { vid: id, episode: originalEpisodeIndex, source: sourceIndex })
      applyAccess(res)
      setAccessRevision((value) => value + 1)
      if (res && res.points !== undefined) patchAccess({ points: res.points })
      resumeAfterPurchaseRef.current = true
      trialLockedRef.current = false
      setTrialLocked(false)
      setPurchaseError('')
      showTip('购买成功，正在继续播放')
      try {
        await refreshAccess()
      } catch (err) {
        // 购买响应已包含最新授权，刷新失败不影响已购状态。
      }
    } catch (err) {
      if (err && err.code === 2001) {
        goLogin()
        return
      }
      setPurchaseError((err && err.message) || '购买失败，请稍后重试')
      try {
        await refreshAccess()
      } catch (refreshError) {
        // 保留后端购买失败提示。
      }
    } finally {
      setPurchaseBusy(false)
    }
  }

  const showTip = (text) => {
    setActionTip(text)
    window.clearTimeout(tipTimer.current)
    tipTimer.current = window.setTimeout(() => setActionTip(''), 2600)
  }

  const toggleFavorite = async () => {
    if (!data || !data.v_id) return
    try {
      const res = await apiPost('favorite', {
        action: favorited ? 'del' : 'add',
        vid: data.v_id
      })
      setFavorited(Boolean(res && res.favorited))
      showTip(res && res.favorited ? '已加入收藏' : '已取消收藏')
    } catch (err) {
      if (err && err.code === 2001) {
        navigate('/login', { state: { from: location.pathname + location.search } })
      } else {
        showTip((err && err.message) || '收藏失败')
      }
    }
  }

  const reportError = async () => {
    if (reportBusy || !data) return
    setReportBusy(true)
    try {
      const detail = [episode ? episode.name : '', source ? source.name : ''].filter(Boolean).join(' · ')
      const res = await apiPost('errand', {
        vid: data.v_id,
        message: `播放异常反馈：${detail || '当前线路'}`
      })
      showTip((res && res.msg) || '报错已提交，感谢反馈')
    } catch (err) {
      showTip((err && err.message) || '报错提交失败')
    } finally {
      setReportBusy(false)
    }
  }

  const retryPlay = () => {
    setPlayerError('')
    setContextError('')
    setLineSheetOpen(false)
    setTapToPlay(false)
    setRetryKey((value) => value + 1)
    showTip('正在重新加载播放器…')
  }

  const copyPlayerText = async (text, message = '地址已复制') => {
    if (!text) return
    try {
      if (navigator.clipboard?.writeText) await navigator.clipboard.writeText(text)
      else {
        const input = document.createElement('textarea')
        input.value = text
        input.style.position = 'fixed'
        input.style.opacity = '0'
        document.body.appendChild(input)
        input.select()
        document.execCommand('copy')
        input.remove()
      }
      showTip(message)
    } catch (error) {
      showTip('复制失败，请长按地址手动复制')
    }
  }

  const openPlayerLink = (link) => {
    if (!/^https?:\/\//i.test(String(link || ''))) return
    window.open(link, '_blank', 'noopener,noreferrer')
  }

  const revealCommentComposer = useCallback(() => {
    const reveal = () => {
      const form = commentFormRef.current
      if (!form || document.activeElement !== commentInputRef.current) return
      const viewport = window.visualViewport
      const visibleTop = viewport ? viewport.offsetTop : 0
      const visibleBottom = visibleTop + (viewport ? viewport.height : window.innerHeight)
      const rect = form.getBoundingClientRect()
      const bottomGap = 16
      if (rect.bottom > visibleBottom - bottomGap) {
        window.scrollBy({ top: rect.bottom - visibleBottom + bottomGap + 12, behavior: 'auto' })
      } else if (rect.top < visibleTop + 12) {
        window.scrollBy({ top: rect.top - visibleTop - 16, behavior: 'auto' })
      }
    }
    requestAnimationFrame(reveal)
    window.setTimeout(reveal, 180)
    window.setTimeout(reveal, 420)
  }, [])

  useEffect(() => {
    const viewport = window.visualViewport
    if (!viewport) return undefined
    const onViewportChange = () => {
      if (document.activeElement === commentInputRef.current) revealCommentComposer()
    }
    viewport.addEventListener('resize', onViewportChange)
    viewport.addEventListener('scroll', onViewportChange)
    return () => {
      viewport.removeEventListener('resize', onViewportChange)
      viewport.removeEventListener('scroll', onViewportChange)
    }
  }, [revealCommentComposer])

  useEffect(() => () => {
    document.body.classList.remove('comment-input-focused', 'no-scroll')
  }, [])

  const replyToComment = (item) => {
    setReplyTo(item)
    setCommentActive(true)
    requestAnimationFrame(() => {
      commentInputRef.current?.focus({ preventScroll: true })
      revealCommentComposer()
    })
  }

  const openCommentReport = (item) => {
    commentInputRef.current?.blur()
    setReportingComment({ item, reason: REPORT_REASONS[2], busy: false, error: '' })
  }

  const closeCommentReport = useCallback(() => {
    setReportingComment((prev) => (prev?.busy ? prev : null))
  }, [])

  useEffect(() => {
    if (!reportingComment) return undefined
    document.body.classList.add('no-scroll')
    const onKeyDown = (event) => {
      if (event.key === 'Escape') closeCommentReport()
    }
    document.addEventListener('keydown', onKeyDown)
    return () => {
      document.body.classList.remove('no-scroll')
      document.removeEventListener('keydown', onKeyDown)
    }
  }, [Boolean(reportingComment), closeCommentReport])

  const reportComment = async () => {
    if (!reportingComment?.item || reportingComment.busy || !reportingComment.reason) return
    const { item, reason } = reportingComment
    setReportingComment((prev) => ({ ...prev, busy: true, error: '' }))
    try {
      const res = await apiPost('commentreport', { cid: item.id, reason })
      setReportingComment(null)
      showTip(res?.msg || '举报成功，感谢你的反馈')
    } catch (err) {
      if (err?.code === 2001) {
        setReportingComment(null)
        navigate('/login', { state: { from: location.pathname + location.search } })
      } else {
        setReportingComment((prev) => ({ ...prev, busy: false, error: err?.message || '举报失败，请稍后重试' }))
      }
    }
  }

  const voteComment = async (item, vote) => {
    const cid = Number(item.id)
    if (!cid || commentVoting[cid]) return
    setCommentVoting((prev) => ({ ...prev, [cid]: vote }))
    try {
      const res = await apiPost('commentvote', { cid, vote })
      const update = (list) => list.map((comment) => (
        Number(comment.id) === cid
          ? {
              ...comment,
              agree: Number(res?.agree ?? comment.agree ?? 0),
              anti: Number(res?.anti ?? comment.anti ?? 0),
              myvote: Number(res?.myvote || 0)
            }
          : comment
      ))
      setComments(update)
      setLocalComments(update)
    } catch (err) {
      showTip(err?.message || '投票失败，请稍后重试')
    } finally {
      setCommentVoting((prev) => {
        const next = { ...prev }
        delete next[cid]
        return next
      })
    }
  }

  const submitComment = async () => {
    const message = commentText.trim()
    if (!message || commentBusy) return
    setCommentBusy(true)
    setCommentTip('')
    try {
      const res = replyTo
        ? await apiPost('replycomment', { rid: replyTo.id, msg: message })
        : await apiPost('comment', { vid: id, message })
      setCommentText('')
      setCommentActive(false)
      setCommentTip((res && res.msg) || (replyTo ? '回复成功' : '评论已发布'))
      if (replyTo) {
        setReplyTo(null)
        const refreshed = await apiGet('commentlist', { vid: id, page: 1, pagesize: 20 }, { cache: 0 })
        setComments((refreshed && refreshed.list) || [])
        setCommentTotal(Number(refreshed?.total || 0))
        setCommentPage(1)
        setCommentHasMore(Boolean(refreshed && Number(refreshed.totalpage) > 1))
      } else if (res && res.needcheck === false && res.comment) {
        setLocalComments((prev) => [res.comment, ...prev])
      }
    } catch (err) {
      if (err && err.code === 2001) {
        setCommentTip('请先登录后再发表评论')
        navigate('/login', { state: { from: location.pathname + location.search } })
      } else {
        setCommentTip((err && err.message) || (replyTo ? '回复失败' : '评论提交失败'))
      }
    } finally {
      setCommentBusy(false)
    }
  }

  const loadMoreComments = async () => {
    if (commentLoadingMore || !commentHasMore) return
    setCommentLoadingMore(true)
    try {
      const nextPage = commentPage + 1
      const res = await apiGet('commentlist', { vid: id, page: nextPage, pagesize: 20 }, { cache: 0 })
      setComments((prev) => [...prev, ...((res && res.list) || [])])
      setCommentTotal(Number((res && res.total) || 0))
      setCommentPage(nextPage)
      setCommentHasMore(Boolean(res && nextPage < Number(res.totalpage)))
    } catch (err) {
      // 加载失败保留当前列表
    } finally {
      setCommentLoadingMore(false)
    }
  }

  const commentList = useMemo(() => {
    const list = comments || []
    const seen = new Set(list.map((item) => String(item.id)))
    const extra = localComments.filter((item) => !seen.has(String(item.id)))
    return [...extra, ...list]
  }, [comments, localComments])
  const commentCount = Number(commentTotal) + localComments.length

  return (
    <div
      className={`page page--play${playerFullscreen ? ' is-player-fullscreen' : ''}`}
      style={{ '--play-sticky-top': `${Math.max(0, Number(topAdHeight) || 0)}px` }}
    >
      <div className={`play-fixed${dmPanelOpen ? ' dm-panel-open' : ''}`}>
      <header className="play-nav">
        <button type="button" className="icon-btn icon-btn--dark" onClick={() => navigate(`/detail/${id}`, { replace: true })} aria-label="返回影片详情">
          <BackIcon size={20} />
        </button>
        <span>{title}</span>
        <span />
      </header>

      <div className={`player${playerFullscreen ? ' is-fullscreen' : ''}${gateOpen ? ' has-gate' : ''}${dmDisabled ? ' sea-dm-disabled' : ''}${artNativeMode ? ' art-native-mode' : ''}`}>
       <div className="player-stage">
        <div ref={mediaHostRef} className={`player-media-host${showNativeStage ? '' : ' is-hidden'}`} />
        {webMode && playbackAllowed && !passwordGate && !blockedByPurchase ? (
          <WebPlayerStage
            ref={webPlayerRef}
            context={playerContext}
            onRetry={retryPlay}
            onNotice={showTip}
            activeSlot={activeParser}
            onActiveSlotChange={setActiveParser}
          />
        ) : null}
        {webMode && playerContext?.selected_from === 'jiexi' && playbackAllowed && !passwordGate && !blockedByPurchase ? (
          <button type="button" className="web-line-trigger" onClick={() => setLineSheetOpen(true)} aria-label="选择解析接口">
            <GridIcon size={14} /><span>线路</span>
          </button>
        ) : null}
        {infoMode && playbackAllowed && !passwordGate && !blockedByPurchase ? (
          <PlayerInfoStage context={playerContext} onCopy={copyPlayerText} onOpen={openPlayerLink} />
        ) : null}
        {contextMode === 'config_error' ? (
          <div className="player__fallback">
            <AlertIcon size={22} />
            <p>尚未配置可用的 A–E 通用解析接口，请联系管理员。</p>
            <button type="button" className="player-fallback__retry" onClick={retryPlay}>重新读取</button>
          </div>
        ) : null}
        {contextError && !contextLoading ? (
          <div className="player__fallback">
            <AlertIcon size={22} />
            <p>{contextError}</p>
            <button type="button" className="player-fallback__retry" onClick={retryPlay}>重新加载</button>
          </div>
        ) : null}
        {!playbackAllowed && !passwordGate && !chargeLocked ? (
          <div className="player__fallback"><PlayIcon size={22} /><p>{loading || !access ? '正在准备播放…' : '暂无可播放地址'}</p></div>
        ) : null}
        {(stageLoading || (!nativeMode && !webMode && !infoMode && !contextError && contextMode !== 'config_error')) && playbackAllowed ? (
          <div className="player__fallback"><PlayIcon size={22} /><p>正在选择播放器…</p></div>
        ) : null}
        {nativeMode && playerError ? (
          <div className="player__fallback">
            <AlertIcon size={22} />
            <p>{playerError}</p>
            <button type="button" className="player-fallback__retry" onClick={retryPlay}>重新解析</button>
          </div>
        ) : null}
        {nativeMode && playbackNotice && !playerError ? <div className="player-parse-notice" role="status">{playbackNotice}</div> : null}

        {playerFullscreen ? (
          <div className={`player-fullscreen-topbar${playerControlsVisible ? ' is-visible' : ''}`}>
            <div className="player-fullscreen-topbar__left">
              <button
                type="button"
                className="player-fullscreen-back"
                onClick={() => playerRef.current?.seaFullscreen?.set(false)}
                aria-label="退出全屏"
              >
                <BackIcon size={22} />
              </button>
              <div className="player-fullscreen-title">
                <strong>{title}</strong>
                <span>{episode ? episode.name : '正片'}</span>
              </div>
            </div>
            <time className="player-fullscreen-clock">{clockText}</time>
          </div>
        ) : null}

        {nativeMode && !artNativeMode ? <DanmakuPanel engine={dmEngine} visible={dmPanelOpen && !gateOpen} onClose={() => setDmPanelOpen(false)} onNotice={showTip} /> : null}

        {dmSendTip ? <div className="player-dm-send-tip" role="status" aria-live="polite">{dmSendTip}</div> : null}

        {nativeMode && !gateOpen && trialGate && !playbackEpisode.accessible && !trialLocked && trialRemaining > 0 ? (
          <span className="player-trial-countdown">
            试看剩余 {formatTrialCountdown(trialRemaining)}
          </span>
        ) : null}

        {passwordGate ? (
          <PasswordGate
            id={id}
            qr={gateQr}
            busy={passwordBusy}
            error={passwordError}
            onUnlock={unlockPassword}
            onBack={goDetail}
          />
        ) : null}

        {!passwordGate && blockedByPurchase ? (
          <PurchaseGate
            episode={accessEpisode}
            access={access}
            busy={purchaseBusy}
            error={purchaseError}
            onBuy={buyCurrentEpisode}
            onLogin={goLogin}
            onRecharge={() => navigate('/member/recharge')}
            onVip={() => navigate('/member/vip')}
            onBack={goDetail}
          />
        ) : null}
       </div>

      </div>

      <div className="player-actions">
        <button
          type="button"
          className="player-act"
          disabled={epIndex <= 0}
          onClick={() => goEpisode(epIndex - 1)}
        >
          <BackIcon size={16} />
          <span>上集</span>
        </button>
        <button
          type="button"
          className="player-act"
          disabled={!episodes.length || epIndex >= episodes.length - 1}
          onClick={() => goEpisode(epIndex + 1)}
        >
          <ChevronRight size={16} />
          <span>下集</span>
        </button>
        <button type="button" className="player-act" disabled={reportBusy} onClick={reportError}>
          <AlertIcon size={16} />
          <span>{reportBusy ? '提交中' : '报错'}</span>
        </button>
        <button
          type="button"
          className={`player-act${favorited ? ' is-on' : ''}`}
          onClick={toggleFavorite}
        >
          <HeartIcon size={16} filled={favorited} />
          <span>{favorited ? '已收藏' : '收藏'}</span>
        </button>
        <button type="button" className="player-act" onClick={retryPlay}>
          <RefreshIcon size={16} />
          <span>重试</span>
        </button>
      </div>
      </div>

      <LoadState loading={loading} error={error} empty={!data}>
        <div className="play-body">
          <div className="play-head">
            <div className="play-head__title">
              <h1>{title}</h1>
              {score ? (
                <span className="play-head__score">
                  <StarIcon size={11} />
                  {score}
                </span>
              ) : null}
            </div>
            {metaLine ? <p className="play-head__meta">{metaLine}</p> : null}
            <div className="play-head__chips">
              <span className="play-head__now">
                正在播放 · {episode ? episode.name : '正片'}
              </span>
              {source ? <span className="play-head__chip">{source.name}</span> : null}
              <span className="play-head__chip">{hitText(data && data.v_hit)} 热度</span>
              {scorenum ? <span className="play-head__chip">{scorenum} 人评分</span> : null}
            </div>
            {data && data.v_actor ? <p className="play-head__line">主演：{data.v_actor}</p> : null}
            {data && data.v_director ? <p className="play-head__line">导演：{data.v_director}</p> : null}
          </div>

          {episodes.length ? (
            <section className="play-episodes">
              <div className="block-head">
                <h2>选集</h2>
                <span>{episodes.length} 集</span>
              </div>
              <div ref={episodeGridRef} className="episode-grid episode-grid--scroll" aria-label="选集列表，可上下滚动">
                {episodes.map((item, index) => (
                  <button
                    key={`${item.url}-${index}`}
                    type="button"
                    className={`episode${index === epIndex ? ' is-active' : ''}${episodeHasBadge(access, sourceIndex, item.index ?? index) ? ' has-badge' : ''}`}
                    onClick={() => goEpisode(index)}
                  >
                    <span className="episode__name">{item.name || `第${index + 1}集`}</span>
                    <EpisodeGateBadge access={access} sourceIndex={sourceIndex} episodeIndex={item.index ?? index} />
                  </button>
                ))}
              </div>
            </section>
          ) : null}

          {sources.length > 1 ? (
            <section className="play-sources">
              <div className="block-head">
                <h2>播放线路</h2>
              </div>
              <div className="source-tabs">
                {sources.map((item, index) => (
                  <button
                    key={`${item.name}-${index}`}
                    type="button"
                    className={index === sourceIndex ? 'is-active' : ''}
                    onClick={() => goEpisode(0, index)}
                  >
                    {item.name}
                  </button>
                ))}
              </div>
            </section>
          ) : null}

          {commentsEnabled === true ? (
          <section className="play-block">
            <div className="block-head">
              <h2>用户评论</h2>
              <span>{commentCount > 0 ? `${commentCount} 条` : '暂无'}</span>
            </div>
            <div className="comment-composer">
              {replyTo ? <div className="comment-reply-target">回复 @{replyTo.username || '匿名用户'}<button type="button" onClick={() => { setReplyTo(null); setCommentText('') }}>取消</button></div> : null}
              <div ref={commentFormRef} className={`comment-form${commentActive || replyTo ? ' is-expanded' : ''}`}>
                <textarea
                  ref={commentInputRef}
                  rows={1}
                  value={commentText}
                  maxLength={500}
                  placeholder={replyTo ? `回复 @${replyTo.username || '匿名用户'}…` : '说说你的看法…'}
                  onFocus={() => {
                    document.body.classList.add('comment-input-focused')
                    setCommentActive(true)
                    revealCommentComposer()
                  }}
                  onBlur={() => {
                    // 延后移除聚焦态，避免点击发表按钮时失焦立即触发布局跳动导致点击事件丢失。
                    window.setTimeout(() => {
                      if (document.activeElement !== commentInputRef.current) {
                        document.body.classList.remove('comment-input-focused')
                      }
                    }, 160)
                    if (!commentText.trim() && !replyTo) setCommentActive(false)
                  }}
                  onChange={(event) => setCommentText(event.target.value)}
                />
                <button
                  type="button"
                  className="btn btn--primary comment-form__submit"
                  disabled={!commentText.trim() || commentBusy}
                  onClick={submitComment}
                >
                  {commentBusy ? '提交中…' : (replyTo ? '发表回复' : '发表评论')}
                </button>
              </div>
              {commentTip ? <p className="comment-form__tip">{commentTip}</p> : null}
            </div>
            {commentList.length ? (
              <>
                <div className="comment-list">
                  {commentList.map((item) => {
                    const { content: commentBody, replies: adminReplies } = splitAdminReply(item.msg)
                    return (
                    <div className="comment" key={item.id}>
                      <CommentAvatar item={item} />
                      <div className="comment__main">
                        <div className="comment__top">
                          <strong>{item.username || '匿名用户'}</strong>
                          <em>{timeAgo(item.dtime)}</em>
                        </div>
                        <p className="comment__content">
                          {item.reply_username ? <span className="comment__reply-at">@{item.reply_username}：</span> : null}
                          {stripHtml(commentBody)}
                        </p>
                        {adminReplies.map((text, index) => (
                          <div className="admin-reply" key={index}>
                            <strong>管理员回复</strong>
                            <p>{text}</p>
                          </div>
                        ))}
                        <div className="comment__meta">
                          <button type="button" className="comment__reply" onClick={() => replyToComment(item)}>回复</button>
                          <span className="comment__votes">
                            <button
                              type="button"
                              className={`comment__vote comment__vote--up${Number(item.myvote) === 1 ? ' is-active' : ''}`}
                              aria-label={`顶，${Number(item.agree) || 0}`}
                              aria-pressed={Number(item.myvote) === 1}
                              disabled={Boolean(commentVoting[item.id])}
                              onClick={() => voteComment(item, 1)}
                            >
                              <CommentVoteIcon size={13} filled={Number(item.myvote) === 1} />
                              <span>{Number(item.agree) || 0}</span>
                            </button>
                            <button
                              type="button"
                              className={`comment__vote comment__vote--down${Number(item.myvote) === -1 ? ' is-active' : ''}`}
                              aria-label={`踩，${Number(item.anti) || 0}`}
                              aria-pressed={Number(item.myvote) === -1}
                              disabled={Boolean(commentVoting[item.id])}
                              onClick={() => voteComment(item, -1)}
                            >
                              <CommentVoteIcon size={13} down filled={Number(item.myvote) === -1} />
                              <span>{Number(item.anti) || 0}</span>
                            </button>
                          </span>
                          <button
                            type="button"
                            className="comment__report-icon"
                            aria-label="举报评论"
                            title="举报"
                            aria-haspopup="dialog"
                            aria-expanded={reportingComment?.item?.id === item.id}
                            onClick={() => openCommentReport(item)}
                          >
                            <ReportIcon size={14} />
                          </button>
                        </div>
                      </div>
                    </div>
                    )
                  })}
                </div>
                {commentHasMore ? (
                  <button
                    type="button"
                    className="comment-more"
                    onClick={loadMoreComments}
                    disabled={commentLoadingMore}
                  >
                    {commentLoadingMore ? '加载中…' : '加载更多'}
                  </button>
                ) : null}
              </>
            ) : (
              <p className="muted">还没有评论，快来说两句</p>
            )}
          </section>
          ) : null}
        </div>
      </LoadState>
      {actionTip ? createPortal(<div className="player-tip" role="status">{actionTip}</div>, document.body) : null}
      {lineSheetOpen ? createPortal(
        <div className="sheet web-line-sheet" role="dialog" aria-modal="true" aria-labelledby="web-line-title">
          <button type="button" className="sheet__mask" aria-label="关闭解析接口" onClick={() => setLineSheetOpen(false)} />
          <div className="sheet__panel">
            <header className="sheet__head">
              <h3 id="web-line-title"><GridIcon size={16} />解析线路</h3>
              <button type="button" className="icon-btn icon-btn--ghost" aria-label="关闭" onClick={() => setLineSheetOpen(false)}>
                <CloseIcon size={18} />
              </button>
            </header>
            <div className="sheet__scroll">
              <p className="web-line-sheet__hint">以下为后台“基础设置”中配置的 A–E 通用解析接口；播放来源请在页面下方“播放线路”中切换。</p>
              <div className="web-line-list">
                {(playerContext?.parse_interfaces || []).map((item) => (
                  <button
                    type="button"
                    key={item.slot}
                    className={item.slot === activeParser ? 'is-active' : ''}
                    onClick={() => {
                      webPlayerRef.current?.selectParser(item.slot)
                      setLineSheetOpen(false)
                    }}
                  >
                    <span className="web-line-list__name">{item.name || `解析接口 ${item.slot}`}</span>
                    <small>{item.slot} 接口</small>
                    {item.slot === activeParser ? <em>当前使用</em> : null}
                  </button>
                ))}
              </div>
              <div className="sheet__foot">
                <button type="button" className="btn btn--ghost" onClick={() => setLineSheetOpen(false)}>关闭</button>
                <button type="button" className="btn btn--primary" onClick={() => { setLineSheetOpen(false); webPlayerRef.current?.reload() }}>
                  <RefreshIcon size={15} />重试当前解析
                </button>
              </div>
            </div>
          </div>
        </div>,
        document.body
      ) : null}
      {reportingComment ? createPortal(
        <div className="sheet comment-report-sheet" role="dialog" aria-modal="true" aria-labelledby="comment-report-title">
          <button
            type="button"
            className="sheet__mask"
            aria-label="关闭举报"
            disabled={reportingComment.busy}
            onClick={closeCommentReport}
          />
          <div className="sheet__panel">
            <header className="sheet__head">
              <h3 id="comment-report-title"><ReportIcon size={16} />举报评论</h3>
              <button
                type="button"
                className="icon-btn icon-btn--ghost"
                aria-label="关闭"
                disabled={reportingComment.busy}
                onClick={closeCommentReport}
              >
                <CloseIcon size={18} />
              </button>
            </header>
            <div className="sheet__scroll">
              <p className="comment-report-sheet__quote">
                @{reportingComment.item.username || '匿名用户'}：{stripHtml(reportingComment.item.msg)}
              </p>
              <div className="sheet__group">
                <h4>请选择举报原因</h4>
                <div className="comment-report-sheet__reasons" role="radiogroup" aria-label="举报原因">
                  {REPORT_REASONS.map((reason) => (
                    <button
                      key={reason}
                      type="button"
                      role="radio"
                      aria-checked={reportingComment.reason === reason}
                      className={reportingComment.reason === reason ? 'is-selected' : ''}
                      disabled={reportingComment.busy}
                      onClick={() => setReportingComment((prev) => ({ ...prev, reason, error: '' }))}
                    >
                      {reason}
                    </button>
                  ))}
                </div>
              </div>
              {reportingComment.error ? <p className="comment-report-sheet__error" role="alert">{reportingComment.error}</p> : null}
              <div className="sheet__foot">
                <button type="button" className="btn btn--ghost" disabled={reportingComment.busy} onClick={closeCommentReport}>取消</button>
                <button type="button" className="btn btn--primary" disabled={reportingComment.busy} onClick={reportComment}>
                  {reportingComment.busy ? '提交中…' : '提交举报'}
                </button>
              </div>
            </div>
          </div>
        </div>,
        document.body
      ) : null}
    </div>
  )
}

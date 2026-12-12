import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { useLocation, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { apiGet, apiPost, getBootInfo, proxyImageUrl } from '../api/client'
import { useRemote } from '../api/hooks'
import { AlertIcon, BackIcon, ChevronRight, HeartIcon, PlayIcon, RefreshIcon, StarIcon } from '../components/Icons'
import LoadState from '../components/LoadState'
import DanmakuPanel from '../components/DanmakuPanel'
import { createVideoPlayer, setMediaSource, createDanmaku, createAdScheduler, destroyPlayer } from '../utils/playerBridge'
import { EpisodeGateBadge, PasswordGate, PurchaseGate } from '../components/PlaybackGate'
import { parsePlaySources, isHls, isNativeVideo } from '../utils/play'
import { addHistory, getHistory, updateHistoryProgress } from '../utils/storage'
import {
  episodeAccess,
  formatTrialCountdown,
  trialSeconds,
  useVideoAccess
} from '../utils/access'
import { posterUrl, scoreText, hitText, yearText, areaText, stripHtml, timeAgo } from '../utils/format'

const AUTOPLAY_KEY = 'sea_app_autoplay_next'

function autoplayNextEnabled() {
  try {
    const value = localStorage.getItem(AUTOPLAY_KEY)
    return value !== 'false' && value !== '0'
  } catch (err) {
    return true
  }
}

export default function Play() {
  const { id } = useParams()
  const navigate = useNavigate()
  const location = useLocation()
  const restartRequested = Boolean(location.state && location.state.restart)
  const [params] = useSearchParams()
  const videoRef = useRef(null)
  const mediaHostRef = useRef(null)
  const playerRef = useRef(null)
  const danmakuRef = useRef(null)
  const adsRef = useRef(null)
  const [dmEngine, setDmEngine] = useState(null)
  const [dmPanelOpen, setDmPanelOpen] = useState(false)
  const [dmEnabled, setDmEnabled] = useState(true)
  const [me, setMe] = useState(null)
  const tipTimer = useRef(0)
  const resumeRef = useRef(0)
  const progressRef = useRef({ si: 0, ei: 0, epName: '', time: 0, duration: 0 })
  const lastSaveRef = useRef(0)
  const saveProgressRef = useRef(() => {})
  const nextEpisodeTimer = useRef(0)
  const trialLockedRef = useRef(false)
  const endedHandledRef = useRef(false)
  const resumeAfterPurchaseRef = useRef(false)
  const restartConsumedRef = useRef('')
  const playbackGateRef = useRef({ chargeLocked: false, accessible: true, trialLimit: 0 })
  const [playerError, setPlayerError] = useState(false)
  const [tapToPlay, setTapToPlay] = useState(false)
  const [retryKey, setRetryKey] = useState(0)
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
  const passwordEnabled = access
    ? Boolean(accessEpisode.password_required || (!access.sources?.length && (access.v_psd_enabled ?? access.password_required)))
    : Boolean(data && data.v_psd_enabled)
  const passwordUnlocked = !passwordEnabled || Boolean(access && access.password_unlocked)
  const passwordGate = passwordEnabled && !passwordUnlocked
  const trialLimit = trialSeconds(access, accessEpisode)
  const chargeLocked = Boolean(
    episode && access && accessEpisode.chargeable && !accessEpisode.accessible && trialLimit <= 0
  )
  const trialGate = Boolean(
    episode && access && accessEpisode.chargeable && !accessEpisode.accessible && trialLimit > 0
  )
  const blockedByPurchase = Boolean(
    episode &&
      access &&
      accessEpisode.chargeable &&
      !accessEpisode.accessible &&
      (chargeLocked || trialLocked)
  )
  const canWatch = !access || !accessEpisode.chargeable || Boolean(accessEpisode.accessible)
  const playbackAllowed = Boolean(
    url &&
      access &&
      passwordUnlocked &&
      (!accessEpisode.chargeable || accessEpisode.accessible || trialLimit > 0)
  )
  const gateQr =
    (data && data.play_password_qr) || (access && access.password_qr) || '/pic/ewm.png'

  playbackGateRef.current = {
    chargeLocked,
    accessible: canWatch && !passwordGate,
    trialLimit,
    trialGate,
    trialLocked,
    passwordGate,
    epIndex,
    episodesLength: episodes.length,
    si: sourceIndex
  }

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
  }, [id])

  useEffect(() => {
    apiGet('myprofile', {}, { cache: 0 }).then(setMe).catch(() => setMe(null))
  }, [])

  useEffect(() => {
    setPlayerError(false)
    setTapToPlay(false)
  }, [url])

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
    resumeAfterPurchaseRef.current = false
    window.clearTimeout(nextEpisodeTimer.current)
  }, [id, sourceIndex, epIndex])

  useEffect(() => {
    if (trialGate && !trialLockedRef.current) setTrialRemaining(trialLimit)
  }, [id, sourceIndex, epIndex, trialGate, trialLimit, accessEpisode.accessible])

  useEffect(() => {
    if (!resumeAfterPurchaseRef.current || !accessEpisode.accessible || passwordGate) return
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
    el.muted = true
    const promise = el.play()
    if (promise && promise.catch) promise.catch(() => setTapToPlay(true))
  }, [accessEpisode.accessible, passwordGate, playbackAllowed])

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
    if (!host || !url || !playbackAllowed) return undefined

    // 播放前广告未关闭时不加载片源，密码/购买门未解除时同样不加载。
    if (!preAdDone && hasPreAd) return undefined

    let cancelled = false
    let mediaExtras = {}
    if (!playerRef.current) {
      playerRef.current = createVideoPlayer(host, { controls: true, onMediaElement: (media) => { videoRef.current = media } })
    }
    const player = playerRef.current
    const el = videoRef.current

    const start = () => {
      if (cancelled || !el || trialLockedRef.current) return
      el.muted = true
      const promise = el.play()
      if (promise && promise.then) {
        promise.then(() => setTapToPlay(false)).catch(() => setTapToPlay(true))
      }
    }

    const applyResume = () => {
      const gate = playbackGateRef.current
      const target = gate.trialGate && !gate.accessible ? 0 : Number(resumeRef.current) || 0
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

    setMediaSource(player, url).then((extras) => {
      if (cancelled) return
      mediaExtras = extras || {}
      start()
    }).catch((mediaError) => {
      console.error('[SeaPlayer] media source failed', mediaError)
      if (!cancelled) setPlayerError(true)
    })

    return () => {
      const current = Number(el.currentTime) || 0
      if (current > 0) {
        resumeRef.current = current
        progressRef.current.time = current
        progressRef.current.duration = Number(el.duration) || progressRef.current.duration
        saveProgressRef.current()
      }
      cancelled = true
      if (mediaExtras.flv) mediaExtras.flv.destroy()
      if (mediaExtras.dash) mediaExtras.dash.reset()
      el.removeEventListener('loadedmetadata', applyResume)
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
    trialGate,
    trialLimit,
    accessEpisode.accessible,
    lockTrialPlayback
  ])

  useEffect(() => () => {
    if (danmakuRef.current) danmakuRef.current.destroy()
    if (adsRef.current) adsRef.current.destroy()
    if (playerRef.current) destroyPlayer(playerRef.current)
  }, [])

  useEffect(() => {
    const el = videoRef.current
    const container = mediaHostRef.current?.closest('.player')
    if (!el || !container || !playbackAllowed || !episode) return undefined
    let cancelled = false
    const sourceNo = Number(source?.source_no ?? sourceIndex)
    const uid = Number(me?.id || 0)
    const pool = { vid: Number(id), source_no: sourceNo, episode_no: originalEpisodeIndex }
    createDanmaku({ ...pool, api: 'danmaku', terminal: 'mobile', video: el, container, uid, currentUser: me?.username || '' }).then((engine) => {
      if (cancelled) { engine.destroy(); return }
      danmakuRef.current = engine
      setDmEngine(engine)
    }).catch(() => {})
    createAdScheduler({ ...pool, api: 'playerads', terminal: 'mobile', video: el, mediaContainer: container,
      onNotice: showTip,
      onResume: (_slot, state) => { if (state?.resume) el.play().catch(() => {}) },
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
  }, [id, sourceIndex, originalEpisodeIndex, url, playbackAllowed, Boolean(episode), me?.id, playerError, retryKey])

  useEffect(() => {
    if (playerRef.current && !videoRef.current) {
      videoRef.current = playerRef.current.el().querySelector('video')
    }
  }, [playerError, retryKey, url])

  const saveProgress = () => {
    const prev = progressRef.current
    if (!prev) return
    const el = videoRef.current
    const current = el ? Number(el.currentTime) : NaN
    const sameEpisode = prev.si === sourceIndex && prev.ei === epIndex
    const savedEpisode = episodeAccess(access, prev.si, prev.ei)
    const savedTrialSeconds = trialSeconds(access, savedEpisode)
    const trialCap =
      sameEpisode && savedEpisode.chargeable && !savedEpisode.accessible && savedTrialSeconds > 0
        ? savedTrialSeconds
        : 0
    const rawTime = Number.isFinite(current) && current > 0 ? current : prev.time
    const time = trialCap > 0 ? Math.min(rawTime, trialCap) : rawTime
    if (Number.isFinite(current) && current > 0) resumeRef.current = time
    const duration = el && Number(el.duration) > 0 ? Number(el.duration) : prev.duration
    progressRef.current = { ...prev, time, duration }
    updateHistoryProgress(id, {
      si: prev.si,
      ei: prev.ei,
      epName: prev.epName,
      position: Math.max(0, Math.floor(time || 0)),
      duration: Math.max(0, Math.floor(duration || 0))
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
    if (!autoplayNextEnabled() || gate.epIndex >= gate.episodesLength - 1) return

    const nextIndex = gate.epIndex + 1
    const nextEpisode = episodes[nextIndex]
    window.clearTimeout(nextEpisodeTimer.current)
    window.clearTimeout(tipTimer.current)
    setActionTip(`即将播放${(nextEpisode && nextEpisode.name) || `第${nextIndex + 1}集`}`)
    tipTimer.current = window.setTimeout(() => setActionTip(''), 2600)
    nextEpisodeTimer.current = window.setTimeout(() => {
      goEpisode(nextIndex, gate.si)
    }, 1200)
  }

  const closePreAd = useCallback(() => setPreAdDone(true), [])

  const goEpisode = (nextIndex, nextSource = sourceIndex) => {
    window.clearTimeout(nextEpisodeTimer.current)
    saveProgress()
    navigate(`/play/${id}?s=${nextSource}&e=${nextIndex}`, { replace: true, state: {} })
  }

  const startPlayback = () => {
    const el = videoRef.current
    if (!el || passwordGate || chargeLocked || trialLockedRef.current) return
    setTapToPlay(false)
    el.play().catch(() => {})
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
    setPlayerError(false)
    setTapToPlay(false)
    setRetryKey((value) => value + 1)
    showTip('正在重新加载播放器…')
  }

  const submitComment = async () => {
    const message = commentText.trim()
    if (!message || commentBusy) return
    setCommentBusy(true)
    setCommentTip('')
    try {
      const res = await apiPost('comment', { vid: id, message })
      setCommentText('')
      setCommentActive(false)
      setCommentTip((res && res.msg) || '评论已发布')
      if (res && res.needcheck === false && res.comment) {
        setLocalComments((prev) => [res.comment, ...prev])
      }
    } catch (err) {
      if (err && err.code === 2001) {
        setCommentTip('请先登录后再发表评论')
        navigate('/login', { state: { from: location.pathname + location.search } })
      } else {
        setCommentTip((err && err.message) || '评论提交失败')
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
    <div className="page page--play">
      <header className="play-nav">
        <button type="button" className="icon-btn icon-btn--dark" onClick={() => navigate(-1)} aria-label="返回">
          <BackIcon size={20} />
        </button>
        <span>{title}</span>
        <span />
      </header>

      <div className="player">
        {playbackAllowed && !playerError ? (
          <div ref={mediaHostRef} className="player-media-host" />
        ) : (
          <div className="player__fallback">
            <PlayIcon size={22} />
            <p>
              {passwordGate
                ? '输入播放密码后观看'
                : chargeLocked
                  ? '本集购买后观看'
                  : loading || !access
                    ? '正在准备播放…'
                    : playerError
                      ? '该线路暂不支持内置播放'
                      : '暂无可播放地址'}
            </p>
          </div>
        )}

        <div className="player-dm-tools">
          <button type="button" className={dmEnabled ? 'on' : ''} onClick={() => {
            if (!dmEngine) return
            const next = dmEngine.prefs.settings.show ? 0 : 1
            dmEngine.prefs.settings.show = next
            dmEngine.saveLocalPrefs()
            setDmEnabled(Boolean(next))
          }}>弹幕 {dmEnabled ? '开' : '关'}</button>
          <button type="button" onClick={() => setDmPanelOpen(true)}>弹幕设置</button>
        </div>
        <DanmakuPanel engine={dmEngine} visible={dmPanelOpen} onClose={() => setDmPanelOpen(false)} onNotice={showTip} onLogin={goLogin} canFullPlay={Boolean(accessEpisode.accessible && !passwordGate)} />

        {trialGate && !accessEpisode.accessible && !trialLocked && trialRemaining > 0 ? (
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



        {tapToPlay && playbackAllowed && !playerError && !passwordGate && !blockedByPurchase ? (
          <button type="button" className="player__tap" onClick={startPlayback}>
            <span className="player__tap-icon">
              <PlayIcon size={22} />
            </span>
            <em>点击播放</em>
          </button>
        ) : null}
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
      {actionTip ? <p className="player-tip">{actionTip}</p> : null}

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
              <div className="episode-grid">
                {episodes.map((item, index) => (
                  <button
                    key={`${item.url}-${index}`}
                    type="button"
                    className={`episode${index === epIndex ? ' is-active' : ''}`}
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

          <section className="play-block">
            <div className="block-head">
              <h2>用户评论</h2>
              <span>{commentCount > 0 ? `${commentCount} 条` : '暂无'}</span>
            </div>
            <div className="comment-composer">
              <div className={`comment-form${commentActive ? ' is-expanded' : ''}`}>
                <textarea
                  rows={1}
                  value={commentText}
                  maxLength={500}
                  placeholder="说说你的看法…"
                  onFocus={() => setCommentActive(true)}
                  onBlur={() => {
                    if (!commentText.trim()) setCommentActive(false)
                  }}
                  onChange={(event) => setCommentText(event.target.value)}
                />
                <button
                  type="button"
                  className="btn btn--primary comment-form__submit"
                  disabled={!commentText.trim() || commentBusy}
                  onClick={submitComment}
                >
                  {commentBusy ? '提交中…' : '发表评论'}
                </button>
              </div>
              {commentTip ? <p className="comment-form__tip">{commentTip}</p> : null}
            </div>
            {commentList.length ? (
              <>
                <div className="comment-list">
                  {commentList.map((item) => (
                    <div className="comment" key={item.id}>
                      <span className="comment__avatar">{(item.username || '匿').slice(0, 1)}</span>
                      <div className="comment__main">
                        <div className="comment__top">
                          <strong>{item.username || '匿名用户'}</strong>
                          <em>{timeAgo(item.dtime)}</em>
                        </div>
                        <p>{stripHtml(item.msg)}</p>
                        <span className="comment__agree">赞同 {item.agree || 0}</span>
                      </div>
                    </div>
                  ))}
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
        </div>
      </LoadState>
    </div>
  )
}

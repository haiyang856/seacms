import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { useLocation, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { apiGet, apiPost, getBootInfo } from '../api/client'
import { useRemote } from '../api/hooks'
import { AlertIcon, BackIcon, ChevronRight, HeartIcon, PlayIcon, RefreshIcon, StarIcon } from '../components/Icons'
import LoadState from '../components/LoadState'
import PlayerAd from '../components/PlayerAd'
import { parsePlaySources, isHls, isNativeVideo } from '../utils/play'
import { addHistory, getHistory, updateHistoryProgress } from '../utils/storage'
import { posterUrl, scoreText, hitText, yearText, areaText, stripHtml, timeAgo } from '../utils/format'

export default function Play() {
  const { id } = useParams()
  const navigate = useNavigate()
  const location = useLocation()
  const [params] = useSearchParams()
  const videoRef = useRef(null)
  const tipTimer = useRef(0)
  const resumeRef = useRef(0)
  const progressRef = useRef({ si: 0, ei: 0, epName: '', time: 0, duration: 0 })
  const lastSaveRef = useRef(0)
  const saveProgressRef = useRef(() => {})
  const [playerError, setPlayerError] = useState(false)
  const [tapToPlay, setTapToPlay] = useState(false)
  const [retryKey, setRetryKey] = useState(0)
  const [preAdDone, setPreAdDone] = useState(false)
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

  const si = Math.max(0, Number(params.get('s') || 0))
  const ei = Math.max(0, Number(params.get('e') || 0))

  const bootInfo = getBootInfo()
  const playAds = (bootInfo && bootInfo.app && bootInfo.app.ads) || {}
  const preAd = playAds.player_pre
  const hasPreAd = Boolean(preAd && preAd.video)

  const { data, loading, error } = useRemote(
    () => apiGet('videodetail', { id }, { cache: 30 }),
    [id]
  )

  const title = (data && data.v_name) || '播放'
  const pic = posterUrl(data || {})
  const sources = useMemo(
    () => parsePlaySources(data && (data.playdata || data.v_playdata)),
    [data]
  )
  const source = sources[si] || sources[0] || null
  const episodes = (source && source.episodes) || []
  const epIndex = Math.min(ei, Math.max(0, episodes.length - 1))
  const episode = episodes[epIndex] || null
  const url = episode ? episode.url : ''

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
    setPlayerError(false)
    setTapToPlay(false)
  }, [url])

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

  useEffect(() => () => window.clearTimeout(tipTimer.current), [])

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

  // 进入播放页时恢复上次观看的集数与进度
  useEffect(() => {
    const hist = getHistory().find((one) => String(one.id) === String(id))
    const sameEpisode = Boolean(hist) && Number(hist.si || 0) === si && Number(hist.ei || 0) === epIndex
    const position = sameEpisode ? Math.max(0, Number(hist.position) || 0) : 0
    resumeRef.current = position
    progressRef.current = {
      si,
      ei: epIndex,
      epName: episode ? episode.name : '',
      time: position,
      duration: sameEpisode ? Math.max(0, Number(hist.duration) || 0) : 0
    }
    lastSaveRef.current = 0
  }, [id, si, epIndex, episode && episode.name])

  useEffect(() => {
    const el = videoRef.current
    if (!el || !url) return undefined

    // 播放前广告未关闭时不加载片源，关闭后再开始播放
    if (!preAdDone && hasPreAd) return undefined

    let hls = null
    let cancelled = false

    const start = () => {
      if (cancelled || !el) return
      el.muted = true
      const promise = el.play()
      if (promise && promise.catch) {
        promise.catch(() => setTapToPlay(true))
      }
    }

    const applyResume = () => {
      const target = Number(resumeRef.current) || 0
      if (target > 3 && (!el.duration || target < el.duration - 3)) {
        try {
          el.currentTime = target
        } catch (err) {
          /* 忽略跳转异常 */
        }
      }
    }
    el.addEventListener('loadedmetadata', applyResume)

    if (isHls(url)) {
      if (el.canPlayType('application/vnd.apple.mpegurl')) {
        el.src = url
        start()
      } else {
        import('hls.js').then(({ default: Hls }) => {
          if (cancelled || !Hls.isSupported()) {
            setPlayerError(true)
            return
          }
          hls = new Hls({ maxBufferLength: 30 })
          hls.loadSource(url)
          hls.attachMedia(el)
          hls.on(Hls.Events.MANIFEST_PARSED, () => start())
          hls.on(Hls.Events.ERROR, (event, info) => {
            if (info && info.fatal) setPlayerError(true)
          })
        }).catch(() => setPlayerError(true))
      }
    } else if (isNativeVideo(url)) {
      el.src = url
      start()
    } else {
      setPlayerError(true)
    }

    return () => {
      const current = Number(el.currentTime) || 0
      if (current > 0) {
        resumeRef.current = current
        progressRef.current.time = current
        progressRef.current.duration = Number(el.duration) || progressRef.current.duration
        saveProgressRef.current()
      }
      cancelled = true
      if (hls) hls.destroy()
      el.removeEventListener('loadedmetadata', applyResume)
      el.removeAttribute('src')
      el.load()
    }
  }, [url, retryKey, preAdDone, hasPreAd])

  const saveProgress = () => {
    const prev = progressRef.current
    if (!prev) return
    const el = videoRef.current
    const current = el ? Number(el.currentTime) : NaN
    const time = Number.isFinite(current) && current > 0 ? current : prev.time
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
    if (current > 0) progressRef.current.time = current
    if (Number(el.duration) > 0) progressRef.current.duration = Number(el.duration)
    const now = Date.now()
    if (now - lastSaveRef.current >= 5000) {
      lastSaveRef.current = now
      saveProgress()
    }
  }

  const closePreAd = useCallback(() => setPreAdDone(true), [])

  const goEpisode = (nextIndex, nextSource = si) => {
    saveProgress()
    navigate(`/play/${id}?s=${nextSource}&e=${nextIndex}`, { replace: true })
  }

  const startPlayback = () => {
    const el = videoRef.current
    if (!el) return
    setTapToPlay(false)
    el.play().catch(() => {})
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
        {url && !playerError ? (
          <video
            ref={videoRef}
            className="player__video"
            controls
            muted
            playsInline
            preload="auto"
            poster={pic}
            onTimeUpdate={handleTimeUpdate}
            onPause={saveProgress}
            onEnded={saveProgress}
          />
        ) : (
          <div className="player__fallback">
            <PlayIcon size={22} />
            <p>{loading ? '正在准备播放…' : playerError ? '该线路暂不支持内置播放' : '暂无可播放地址'}</p>
          </div>
        )}

        {!preAdDone && hasPreAd ? (
          <PlayerAd ad={preAd} onClose={closePreAd} />
        ) : null}

        {tapToPlay && url && !playerError ? (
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
                    {item.name || `第${index + 1}集`}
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
                    className={index === si ? 'is-active' : ''}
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

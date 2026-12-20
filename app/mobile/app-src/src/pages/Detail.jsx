import { useEffect, useMemo, useState } from 'react'
import { useLocation, useNavigate, useParams } from 'react-router-dom'
import { apiGet, apiPost } from '../api/client'
import { useInfiniteScroll, useRemote, useVideoFeed } from '../api/hooks'
import { BackIcon, HeartIcon, PlayIcon, StarIcon } from '../components/Icons'
import PosterCard from '../components/PosterCard'
import SafeImage from '../components/SafeImage'
import LoadState from '../components/LoadState'
import { EpisodeGateBadge } from '../components/PlaybackGate'
import { addHistory, getHistory } from '../utils/storage'
import { parsePlaySources, firstPlayable } from '../utils/play'
import { episodeHasBadge, useVideoAccess } from '../utils/access'
import { hitText, scoreText, stripHtml } from '../utils/format'

function normalize(data, id) {
  if (!data) return null
  return {
    id: Number(data.v_id || id),
    name: data.v_name || '',
    pic: data.v_pic || '',
    note: data.v_note || '',
    score: data.v_score || 0,
    scorenum: data.v_scorenum || 0,
    year: data.v_publishyear && String(data.v_publishyear) !== '0' ? data.v_publishyear : '',
    area: data.v_publisharea && String(data.v_publisharea) !== '0' ? data.v_publisharea : '',
    lang: data.v_lang || '',
    actor: data.v_actor || '',
    director: data.v_director || '',
    typeId: data.tid || 0,
    typeName: data.typename || '',
    hit: data.v_hit || 0,
    content: stripHtml(data.v_content || data.body || ''),
    playdata: data.playdata || data.v_playdata || ''
  }
}

export default function Detail() {
  const { id } = useParams()
  const navigate = useNavigate()
  const location = useLocation()
  const [favorited, setFavorited] = useState(false)
  const [expanded, setExpanded] = useState(false)
  const [sourceIndex, setSourceIndex] = useState(0)
  const [episodeAsc, setEpisodeAsc] = useState(true)
  const [myScore, setMyScore] = useState(0)
  const [rating, setRating] = useState(null)
  const [scoreBusy, setScoreBusy] = useState(false)
  const [scoreTip, setScoreTip] = useState('')

  const { data, loading, error, reload } = useRemote(
    () => apiGet('videodetail', { id }, { cache: 30 }),
    [id]
  )
  const video = useMemo(() => normalize(data, id), [data, id])
  const sources = useMemo(() => parsePlaySources(video && video.playdata), [video])
  const episodes = (sources[sourceIndex] && sources[sourceIndex].episodes) || []
  const playable = firstPlayable(sources)
  const { access } = useVideoAccess(id, data)
  const history = getHistory().find((one) => String(one.id) === String(id)) || null
  const historySi = Math.max(0, Number(history && history.si) || 0)
  const historyEi = Math.max(0, Number(history && history.ei) || 0)
  const hasHistoryEpisode = Boolean(
    history &&
      history.si !== undefined &&
      history.ei !== undefined &&
      sources[historySi] &&
      sources[historySi].episodes[historyEi]
  )
  const historyPosition = Math.max(0, Number(history && history.position) || 0)
  const historyDuration = Math.max(0, Number(history && history.duration) || 0)
  const validResume = Boolean(
    history &&
      hasHistoryEpisode &&
      historyPosition > 5 &&
      (!historyDuration || historyPosition < historyDuration * 0.94)
  )
  const historyEpisodeName =
    (history && history.epName) ||
    (sources[historySi] && sources[historySi].episodes[historyEi]?.name) ||
    `第${historyEi + 1}集`
  const resumeSi = hasHistoryEpisode ? historySi : 0
  const resumeEi = hasHistoryEpisode ? historyEi : 0
  const nearEnded = Boolean(history && hasHistoryEpisode && historyPosition > 5 && !validResume)
  const hasResumableHistory = validResume || nearEnded
  const webHistory = Boolean(history && (history.progressMode === 'web' || history.resumeSupported === false))
  const mainPlaySi = (hasResumableHistory || webHistory) && hasHistoryEpisode ? resumeSi : sourceIndex
  const mainPlayEi = (hasResumableHistory || webHistory) && hasHistoryEpisode ? resumeEi : 0
  const mainPlayRestart = nearEnded && !webHistory
  const mainPlayLabel = webHistory && hasHistoryEpisode
    ? `继续播放·${historyEpisodeName}`
    : validResume
      ? `继续观看·${historyEpisodeName}`
      : nearEnded
        ? `重新观看·${historyEpisodeName}`
        : playable && episodes[0] && episodes[0].name
          ? `播放${episodes[0].name}`
          : '播放'

  const episodeList = useMemo(() => {
    const list = episodes.map((episode, index) => ({ episode, index }))
    return episodeAsc ? list : list.reverse()
  }, [episodes, episodeAsc])

  const relatedFeed = useVideoFeed({ type: video ? video.typeId : 0, order: 'hit' }, 12, 10)
  const relatedSentinel = useInfiniteScroll(relatedFeed.loadMore, relatedFeed.hasMore && !relatedFeed.loading)

  useEffect(() => {
    if (!video) return
    addHistory({
      id: video.id,
      name: video.name,
      pic: video.pic,
      note: video.note,
      score: video.score
    })
  }, [video])

  useEffect(() => {
    setSourceIndex(0)
    setExpanded(false)
    setEpisodeAsc(true)
    setMyScore(0)
    setRating(null)
    setScoreTip('')
  }, [id])

  useEffect(() => {
    if (!video) return
    let alive = true
    apiGet('favorite', { action: 'state', vid: video.id }, { cache: 0 })
      .then((res) => {
        if (alive) setFavorited(Boolean(res && res.favorited))
      })
      .catch(() => {})
    return () => {
      alive = false
    }
  }, [video && video.id])

  const goPlay = (si = sourceIndex, ei = 0, restart = false) => {
    if (!sources.length) {
      navigate(`/play/${id}`)
      return
    }
    navigate(`/play/${id}?s=${si}&e=${ei}`, {
      state: restart ? { restart: true } : undefined
    })
  }

  const toggleFavorite = async () => {
    if (!video) return
    try {
      const res = await apiPost('favorite', {
        action: favorited ? 'del' : 'add',
        vid: video.id
      })
      setFavorited(Boolean(res && res.favorited))
    } catch (err) {
      if (err && err.code === 2001) {
        navigate('/login', { state: { from: location.pathname + location.search } })
      }
    }
  }

  const submitScore = async (value) => {
    if (scoreBusy) return
    setScoreBusy(true)
    setScoreTip('')
    try {
      const res = await apiPost('score', { vid: id, score: value })
      setMyScore(value)
      setRating({ score: res && res.score, scorenum: res && res.scorenum })
      setScoreTip((res && res.msg) || '评分成功，感谢参与')
    } catch (err) {
      setScoreTip((err && err.message) || '评分失败，请稍后重试')
    } finally {
      setScoreBusy(false)
    }
  }

  const relatedItems = relatedFeed.items.filter((item) => String(item.id) !== String(id))
  const displayScore = rating ? scoreText(rating.score) : scoreText(video && video.score)
  const displayScorenum = rating ? rating.scorenum : (video && video.scorenum) || 0

  return (
    <div className="page page--detail">
      <div className="detail__backdrop">
        {video && video.pic ? <SafeImage src={video.pic} alt="" /> : <span />}
      </div>
      <header className="detail__nav">
        <button type="button" className="icon-btn icon-btn--dark" onClick={() => navigate(-1)} aria-label="返回">
          <BackIcon size={20} />
        </button>
        <span className="detail__nav-title">{video ? video.name : '影片详情'}</span>
        <span className="detail__nav-holder" />
      </header>

      <LoadState loading={loading} error={error} empty={!video} onRetry={reload}>
        {video ? (
          <div className="detail__body">
            <section className="detail__hero">
              <div className="detail__poster">
                {video.pic ? <SafeImage src={video.pic} alt={video.name} /> : <span className="detail__poster-fallback" />}
                {scoreText(video.score) ? (
                  <span className="detail__poster-score">
                    <StarIcon size={10} />
                    {scoreText(video.score)}
                  </span>
                ) : null}
              </div>
              <div className="detail__meta">
                <h1>{video.name}</h1>
                <p className="detail__tags">
                  {[video.typeName, video.year, video.area, video.note].filter(Boolean).join(' · ')}
                </p>
                <p className="detail__actor">主演：{video.actor || '暂无演员信息'}</p>
                <p className="detail__actor">导演：{video.director || '暂无导演信息'}</p>
                <div className="detail__stats">
                  <div>
                    <strong>{displayScore || '—'}</strong>
                    <span>{displayScorenum ? `${displayScorenum}人评分` : '暂无评分'}</span>
                  </div>
                  <div>
                    <strong>{hitText(video.hit)}</strong>
                    <span>热度</span>
                  </div>
                </div>
              </div>
            </section>

            <div className="detail__actions">
              <button
                type="button"
                className="btn btn--primary btn--wide"
                onClick={() => goPlay(mainPlaySi, mainPlayEi, mainPlayRestart)}
              >
                <PlayIcon size={14} />
                <span className="m-ellipsis">{mainPlayLabel}</span>
              </button>
              <button
                type="button"
                className={`btn btn--fav${favorited ? ' is-on' : ''}`}
                onClick={toggleFavorite}
              >
                <HeartIcon size={16} filled={favorited} />
                {favorited ? '已收藏' : '收藏'}
              </button>
            </div>

            <section className="detail__block">
              <div className="block-head">
                <h2>影片评分</h2>
                <span>{displayScorenum ? `${displayScorenum}人评分` : '暂无评分'}</span>
              </div>
              <div className="rate-row">
                <div className="rate-stars">
                  {Array.from({ length: 10 }).map((_, index) => (
                    <button
                      key={index}
                      type="button"
                      className={`rate-star${index < myScore ? ' is-on' : ''}`}
                      aria-label={`${index + 1}分`}
                      disabled={scoreBusy}
                      onClick={() => submitScore(index + 1)}
                    >
                      <StarIcon size={18} />
                    </button>
                  ))}
                </div>
                <strong className="rate-value">{displayScore || '—'}</strong>
              </div>
              <p className="rate-tip">{scoreTip || '点击星星为影片打分，满分 10 分'}</p>
            </section>

            {sources.length ? (
              <section className="detail__block">
                <div className="block-head">
                  <h2>播放列表</h2>
                  <div className="block-head__side">
                    <button
                      type="button"
                      className="episode-sort"
                      onClick={() => setEpisodeAsc((value) => !value)}
                    >
                      {episodeAsc ? '正序' : '倒序'}
                    </button>
                    <span>{sources.length} 条线路</span>
                  </div>
                </div>
                {sources.length > 1 ? (
                  <div className="source-tabs">
                    {sources.map((source, index) => (
                      <button
                        key={`${source.name}-${index}`}
                        type="button"
                        className={index === sourceIndex ? 'is-active' : ''}
                        onClick={() => setSourceIndex(index)}
                      >
                        {source.name}
                      </button>
                    ))}
                  </div>
                ) : null}
                <div className="episode-grid episode-grid--scroll">
                  {episodeList.map(({ episode, index }) => (
                    <button
                      key={`${episode.url}-${index}`}
                      type="button"
                      className={`episode${episodeHasBadge(access, sourceIndex, episode.index ?? index) ? ' has-badge' : ''}`}
                      onClick={() => goPlay(sourceIndex, index)}
                    >
                      <span className="episode__name">{episode.name || `第${index + 1}集`}</span>
                      <EpisodeGateBadge access={access} sourceIndex={sourceIndex} episodeIndex={episode.index ?? index} />
                    </button>
                  ))}
                </div>
              </section>
            ) : null}

            {video.content ? (
              <section className="detail__block">
                <div className="block-head">
                  <h2>剧情简介</h2>
                </div>
                <p className={`detail__intro${expanded ? ' is-open' : ''}`}>{video.content}</p>
                <button type="button" className="detail__more" onClick={() => setExpanded((v) => !v)}>
                  {expanded ? '收起' : '展开全部'}
                </button>
              </section>
            ) : null}

            {relatedItems.length || relatedFeed.loading ? (
              <section className="detail__block">
                <div className="block-head">
                  <h2>相关推荐</h2>
                </div>
                <div className="related-grid">
                  {relatedItems.map((item) => (
                    <PosterCard key={item.id} video={item} returnToken={`detail-related-${item.id}`} />
                  ))}
                </div>
                <div ref={relatedSentinel} className="feed-sentinel">
                  {relatedFeed.loading ? '加载中…' : relatedFeed.hasMore ? '上滑加载更多' : '没有更多了'}
                </div>
              </section>
            ) : null}
          </div>
        ) : null}
      </LoadState>
    </div>
  )
}

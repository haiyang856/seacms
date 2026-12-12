import React, { useEffect, useMemo, useRef, useState } from 'react'
import { Link, useLocation, useParams } from 'react-router-dom'
import { apiGet, normalizeVideo } from '../api/client'
import { parsePlaySources } from '../utils/play'
import { useApp } from '../context/AppContext'
import useRemote from '../hooks/useRemote'
import useVideoFeed from '../hooks/useVideoFeed'
import Icon from '../components/Icon'
import VideoImage from '../components/VideoImage'
import Section from '../components/Section'
import Modal from '../components/Modal'
import { ErrorState } from '../components/States'
import { focusByKey } from '../utils/focus'
import { EpisodeAccessBadge } from '../components/PlaybackAccess'
import { normalizeAccess } from '../utils/access'

function formatCredit(value) {
  return String(value || '').replace(/\s*[\/\\／,，、﹐﹑;；|｜]+\s*/g, ' ').replace(/\s+/g, ' ').trim()
}

export default function Detail() {
  const { id } = useParams()
  const { history, isFavorite, toggleFavorite, checkFavoriteState, member } = useApp()
  const location = useLocation()
  const { data, loading, error, reload } = useRemote(() => apiGet('videodetail', { id }, { cache: 30 }), [id])
  const video = useMemo(() => data ? normalizeVideo(data) : null, [data])
  const sources = useMemo(() => parsePlaySources(data?.playdata || data?.v_playdata), [data])
  const saved = history[id]
  const [sourceIndex, setSourceIndex] = useState(0)
  const [showEpisodes, setShowEpisodes] = useState(false)
  const [expanded, setExpanded] = useState(false)
  const [access, setAccess] = useState(null)
  const initialFocusDone = useRef(false)

  useEffect(() => {
    initialFocusDone.current = false
  }, [id])

  useEffect(() => {
    setSourceIndex(saved?.source && sources[saved.source] ? saved.source : 0)
    setShowEpisodes(false)
    setExpanded(false)
  }, [id, sources.length]) // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { if (data?.access) setAccess(normalizeAccess(data)) }, [data])
  useEffect(() => {
    let alive = true
    apiGet('videoaccess', { id }, { cache: 0 }).then((result) => { if (alive) setAccess(normalizeAccess(result)) }).catch(() => {})
    return () => { alive = false }
  }, [id, member?.id, location.key])
  useEffect(() => {
    if (loading || !video || Number(video.id) !== Number(id) || !sources.length || initialFocusDone.current) return undefined
    initialFocusDone.current = true
    const frame = window.requestAnimationFrame(() => {
      const active = document.activeElement
      if (active?.closest?.('.tv-header') || active?.closest?.('.modal-backdrop')) return
      focusByKey('detail-play')
    })
    return () => window.cancelAnimationFrame(frame)
  }, [loading, video, sources.length, id])

  const related = useVideoFeed({ type: video?.typeId || 0, order: 'hit' }, 12, !!video?.typeId)
  if (loading && !video) return <div className="detail-loading"><div className="detail-loading-poster skeleton-block" /><div className="detail-loading-copy"><span className="skeleton-heading skeleton-block" /><span className="skeleton-line" /><span className="skeleton-line" /></div></div>
  if (error || !video) return <ErrorState error={error} onRetry={reload} title="影片加载失败" />

  const favorite = isFavorite(video.id)
  const currentSource = sources[sourceIndex] || sources[0]
  const episodeIndex = saved?.source === sourceIndex && saved?.episode >= 0 ? saved.episode : 0
  const episodeCount = currentSource?.episodes.length || 0
  const playTo = currentSource ? `/play/${video.id}/${sourceIndex}/${Math.min(episodeIndex, episodeCount - 1)}` : null
  const finished = saved?.duration > 0 && saved.position / saved.duration >= .94
  const director = formatCredit(video.director)
  const actor = formatCredit(video.actor)
  const playLabel = !currentSource ? '暂无可用播放源' : finished ? '重新观看' : saved?.position > 5 ? `继续观看${saved.episodeName ? ` · ${saved.episodeName}` : ''}` : episodeCount > 1 ? `播放第 1 集` : '立即播放'
  return <>
    <section className="detail-hero">
      <div className="detail-backdrop"><VideoImage video={video} alt={`${video.title}剧照`} showFallbackTitle={false} /></div>
      <div className="detail-poster" aria-hidden="true"><VideoImage video={video} alt="" /></div>
      <div className="detail-hero-content">
        <span className="eyebrow">{video.note || video.typeName || '影视详情'}{video.parentTypeName ? ` · ${video.parentTypeName}` : ''}</span>
        <h1 className="detail-title">{video.title}</h1>
        <div className="detail-meta"><span className="rating"><Icon name="star" size={17} />{video.score > 0 ? video.score.toFixed(1) : '暂无评分'}</span><span className="meta-dot" /><span>{video.year || '年份未知'}</span><span className="meta-dot" /><span>{video.area || '地区未知'}</span><span className="meta-dot" /><span>{video.typeName || '影视'}</span>{episodeCount > 1 ? <><span className="meta-dot" /><span>{episodeCount} 集</span></> : null}</div>
        <p className={`detail-description${expanded ? ' is-expanded' : ''}`}>{video.description || '暂无影片简介。'}</p>
        {video.description.length > 120 ? <button className="text-button detail-expand focusable" type="button" onClick={() => setExpanded((v) => !v)}>{expanded ? '收起简介' : '展开全部'}</button> : null}
        {director || actor ? <div className="detail-cast detail-cast-simple">
          {director ? <p className="detail-credit"><strong>导演：</strong><span title={director}>{director}</span></p> : null}
          {actor ? <p className="detail-credit"><strong>主演：</strong><span title={actor}>{actor}</span></p> : null}
        </div> : null}
        <div className="detail-actions">
          {playTo ? <Link className="btn btn-primary focusable" to={playTo} data-focus-key="detail-play"><Icon name="play" />{playLabel}</Link> : <button className="btn btn-primary" type="button" disabled><Icon name="info" />暂无播放源</button>}
          <button className="btn btn-glass focusable" type="button" onClick={() => toggleFavorite(video)} data-focus-key="detail-favorite" aria-pressed={favorite}><Icon name={favorite ? 'check' : 'plus'} />{favorite ? '已收藏' : '加入收藏'}</button>
          {episodeCount > 1 ? <button className="btn btn-glass focusable" type="button" onClick={() => setShowEpisodes(true)} data-focus-key="detail-episodes"><Icon name="list" />选集</button> : null}
        </div>
      </div>
    </section>
    <div className="detail-body">
      <div className="detail-columns detail-columns-simple">
        <div>
          {sources.length > 1 ? <section className="detail-block source-block">
            <div className="detail-block-title"><h2>播放线路</h2><span>{sources.length} 条可用线路</span></div>
            <div className="source-tabs">{sources.map((source, index) => <button type="button" key={`${source.name}-${index}`} className={`source-tab focusable${index === sourceIndex ? ' is-selected' : ''}`} onClick={() => setSourceIndex(index)} data-focus-key={`source-${index}`} aria-pressed={index === sourceIndex}>{source.name}<small>{source.episodes.length}集</small></button>)}</div>
          </section> : null}
          {episodeCount > 1 ? <section className="detail-block"><div className="detail-block-title"><h2>选集</h2><span>{currentSource.name} · 共 {episodeCount} 集</span></div><div className="episode-grid" data-episode-grid>{currentSource.episodes.map((episode, index) => <Link className={`episode-button focusable${index === episodeIndex ? ' is-current' : ''}`} to={`/play/${video.id}/${sourceIndex}/${index}`} key={`${episode.url}-${index}`} data-focus-key={`episode-${index}`} title={episode.name}><span className="episode-name"><span className="episode-name-text">{episode.name}</span></span><EpisodeAccessBadge access={access} sourceIndex={sourceIndex} episodeIndex={episode.index ?? index} /></Link>)}</div></section> : null}
        </div>
      </div>
      {related.items.length ? <section className="detail-related"><Section title="相关推荐" subtitle="同分类的热门影片" videos={related.items} context="related" grid limit={6} /></section> : null}
    </div>
    {showEpisodes && currentSource ? <Modal title="选集" description={`${video.title} · ${currentSource.name}`} onClose={() => setShowEpisodes(false)} drawer>
      {sources.length > 1 ? <div className="source-tabs">{sources.map((source, index) => <button type="button" key={source.name} className={`source-tab focusable${index === sourceIndex ? ' is-selected' : ''}`} onClick={() => setSourceIndex(index)} data-focus-key="modal-source">{source.name}</button>)}</div> : null}
      <div className="episode-grid">{currentSource.episodes.map((episode, index) => <Link className={`episode-button focusable${index === episodeIndex ? ' is-current' : ''}`} to={`/play/${video.id}/${sourceIndex}/${index}`} key={`${episode.url}-${index}`} data-focus-key={`modal-episode-${index}`} title={episode.name}><span className="episode-name"><span className="episode-name-text">{episode.name}</span></span><EpisodeAccessBadge access={access} sourceIndex={sourceIndex} episodeIndex={episode.index ?? index} /></Link>)}</div>
    </Modal> : null}
  </>
}

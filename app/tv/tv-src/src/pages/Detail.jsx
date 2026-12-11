import React, { useEffect, useMemo, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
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

export default function Detail() {
  const { id } = useParams()
  const { history, isFavorite, toggleFavorite, checkFavoriteState, member } = useApp()
  const { data, loading, error, reload } = useRemote(() => apiGet('videodetail', { id }, { cache: 30 }), [id])
  const video = useMemo(() => data ? normalizeVideo(data) : null, [data])
  const sources = useMemo(() => parsePlaySources(data?.playdata || data?.v_playdata), [data])
  const saved = history[id]
  const [sourceIndex, setSourceIndex] = useState(0)
  const [showEpisodes, setShowEpisodes] = useState(false)
  const [expanded, setExpanded] = useState(false)

  useEffect(() => {
    setSourceIndex(saved?.source && sources[saved.source] ? saved.source : 0)
    setShowEpisodes(false)
    setExpanded(false)
  }, [id, sources.length]) // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { if (video && member) checkFavoriteState(video.id) }, [video?.id, member]) // eslint-disable-line react-hooks/exhaustive-deps

  const related = useVideoFeed({ type: video?.typeId || 0, order: 'hit' }, 12, !!video?.typeId)
  if (loading && !video) return <div className="detail-loading"><div className="detail-loading-poster skeleton-block" /><div className="detail-loading-copy"><span className="skeleton-heading skeleton-block" /><span className="skeleton-line" /><span className="skeleton-line" /></div></div>
  if (error || !video) return <ErrorState error={error} onRetry={reload} title="影片加载失败" />

  const favorite = isFavorite(video.id)
  const currentSource = sources[sourceIndex] || sources[0]
  const episodeIndex = saved?.source === sourceIndex && saved?.episode >= 0 ? saved.episode : 0
  const episodeCount = currentSource?.episodes.length || 0
  const playTo = currentSource ? `/play/${video.id}/${sourceIndex}/${Math.min(episodeIndex, episodeCount - 1)}` : null
  const finished = saved?.duration > 0 && saved.position / saved.duration >= .94
  const playLabel = !currentSource ? '暂无可用播放源' : finished ? '重新观看' : saved?.position > 5 ? `继续观看${saved.episodeName ? ` · ${saved.episodeName}` : ''}` : episodeCount > 1 ? `播放第 1 集` : '立即播放'
  const details = [
    ['类型', [video.parentTypeName, video.typeName].filter(Boolean).join(' / ')],
    ['地区', video.area], ['年份', video.year], ['语言', video.lang],
    ['导演', video.director], ['主演', video.actor], ['热度', video.hit ? String(video.hit) : '—']
  ].filter(([, value]) => value)

  return <>
    <section className="detail-hero">
      <div className="detail-backdrop"><VideoImage video={video} alt={`${video.title}剧照`} showFallbackTitle={false} /></div>
      <div className="detail-poster" aria-hidden="true"><VideoImage video={video} alt="" /></div>
      <div className="detail-hero-content">
        <span className="eyebrow">{video.note || video.typeName || '影视详情'} · {video.parentTypeName || '海洋 CMS'}</span>
        <h1 className="detail-title">{video.title}</h1>
        <div className="detail-meta"><span className="rating"><Icon name="star" size={17} />{video.score > 0 ? video.score.toFixed(1) : '暂无评分'}</span><span className="meta-dot" /><span>{video.year || '年份未知'}</span><span className="meta-dot" /><span>{video.area || '地区未知'}</span><span className="meta-dot" /><span>{video.typeName || '影视'}</span>{episodeCount > 1 ? <><span className="meta-dot" /><span>{episodeCount} 集</span></> : null}</div>
        <div className="detail-tags">{[video.parentTypeName, video.typeName, video.lang, video.note].filter(Boolean).filter((v, i, list) => list.indexOf(v) === i).map((tag) => <span className="detail-tag" key={tag}>{tag}</span>)}</div>
        <p className={`detail-description${expanded ? ' is-expanded' : ''}`}>{video.description || '暂无影片简介。'}</p>
        {video.description.length > 120 ? <button className="text-button detail-expand focusable" type="button" onClick={() => setExpanded((v) => !v)}>{expanded ? '收起简介' : '展开全部'}</button> : null}
        <p className="detail-cast"><strong>导演</strong>{video.director || '暂无'}<br /><strong>主演</strong>{video.actor || '暂无'}</p>
        <div className="detail-actions">
          {playTo ? <Link className="btn btn-primary focusable" to={playTo} data-focus-key="detail-play"><Icon name="play" />{playLabel}</Link> : <button className="btn btn-primary" type="button" disabled><Icon name="info" />暂无播放源</button>}
          <button className="btn btn-glass focusable" type="button" onClick={() => toggleFavorite(video)} data-focus-key="detail-favorite" aria-pressed={favorite}><Icon name={favorite ? 'check' : 'plus'} />{favorite ? '已收藏' : '加入收藏'}</button>
          {episodeCount > 1 ? <button className="btn btn-glass focusable" type="button" onClick={() => setShowEpisodes(true)} data-focus-key="detail-episodes"><Icon name="list" />选集</button> : null}
        </div>
      </div>
    </section>
    <div className="detail-body">
      <div className="detail-columns">
        <div>
          {sources.length ? <section className="detail-block source-block">
            <div className="detail-block-title"><h2>播放线路</h2><span>{sources.length} 条可用线路</span></div>
            <div className="source-tabs">{sources.map((source, index) => <button type="button" key={`${source.name}-${index}`} className={`source-tab focusable${index === sourceIndex ? ' is-selected' : ''}`} onClick={() => setSourceIndex(index)} data-focus-key={`source-${index}`} aria-pressed={index === sourceIndex}>{source.name}<small>{source.episodes.length}集</small></button>)}</div>
          </section> : null}
          {episodeCount > 1 ? <section className="detail-block"><div className="detail-block-title"><h2>选集</h2><span>{currentSource.name} · 共 {episodeCount} 集</span></div><div className="episode-grid" data-episode-grid>{currentSource.episodes.map((episode, index) => <Link className={`episode-button focusable${index === episodeIndex ? ' is-current' : ''}`} to={`/play/${video.id}/${sourceIndex}/${index}`} key={`${episode.url}-${index}`} data-focus-key={`episode-${index}`} title={episode.name}>{episode.name}</Link>)}</div></section> : null}
          <section className="detail-block"><div className="detail-block-title"><h2>影片简介</h2></div><p className="detail-description detail-description-full">{video.description || '暂无简介。'}</p></section>
        </div>
        <aside className="detail-side"><div className="detail-block-title"><h2>详细信息</h2></div><div className="info-list">{details.map(([label, value]) => <div className="info-row" key={label}><span>{label}</span><p>{value}</p></div>)}</div></aside>
      </div>
      {related.items.length ? <section className="detail-related"><Section title="相关推荐" subtitle="同分类的热门影片" videos={related.items.slice(0, 12)} context="related" /></section> : null}
    </div>
    {showEpisodes && currentSource ? <Modal title="选集" description={`${video.title} · ${currentSource.name}`} onClose={() => setShowEpisodes(false)} drawer>
      <div className="source-tabs">{sources.map((source, index) => <button type="button" key={source.name} className={`source-tab focusable${index === sourceIndex ? ' is-selected' : ''}`} onClick={() => setSourceIndex(index)} data-focus-key="modal-source">{source.name}</button>)}</div>
      <div className="episode-grid">{currentSource.episodes.map((episode, index) => <Link className={`episode-button focusable${index === episodeIndex ? ' is-current' : ''}`} to={`/play/${video.id}/${sourceIndex}/${index}`} key={`${episode.url}-${index}`} data-focus-key={`modal-episode-${index}`}>{episode.name}</Link>)}</div>
    </Modal> : null}
  </>
}

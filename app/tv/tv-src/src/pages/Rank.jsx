import React, { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { useApp } from '../context/AppContext'
import useVideoFeed from '../hooks/useVideoFeed'
import VideoImage from '../components/VideoImage'
import PosterCard from '../components/PosterCard'
import { EmptyState, ErrorState } from '../components/States'
import { formatHeat } from '../api/client'
import { setPendingFocus } from '../utils/focus'

export default function Rank() {
  const { siteError, retrySite } = useApp()
  const [params, setParams] = useSearchParams()
  const tab = params.get('tab') === 'rating' ? 'rating' : 'hot'
  const setTab = (value) => {
    setParams(value === 'rating' ? { tab: 'rating' } : {})
    setPendingFocus(`rank-${value}`)
  }
  const feed = useVideoFeed({ order: tab === 'rating' ? 'score' : 'hit' }, 30)
  const list = feed.items
  return <div className="page-container">
    <div className="page-intro">
      <div><span className="eyebrow">TOP CHARTS</span><h1 style={{ marginTop: 14 }}>每一部，都值得一看</h1><p>根据站点真实{tab === 'rating' ? '评分' : '热度'}排序，数据来自海洋 CMS。</p></div>
      <div className="rank-tabs" role="tablist" aria-label="榜单类型">
        {[['hot', '热播榜'], ['rating', '高分榜']].map(([value, label]) => <button type="button" key={value} className={`rank-tab focusable${tab === value ? ' is-selected' : ''}`} onClick={() => setTab(value)} data-focus-key={`rank-${value}`} role="tab" aria-selected={tab === value}>{label}</button>)}
      </div>
    </div>
    {feed.error && !list.length ? <ErrorState error={feed.error} onRetry={feed.reload} /> : null}
    {feed.loading && !list.length ? <div className="rank-podium">{[0, 1, 2].map((i) => <div className="poster-skeleton" key={i}><span className="skeleton-image" /></div>)}</div> : null}
    {list.length >= 3 ? <div className="rank-podium">
      {list.slice(0, 3).map((movie, index) => <Link className="podium-card focusable" to={`/detail/${movie.id}`} key={movie.id} data-focus-key={`podium-${movie.id}`} aria-label={`第${index + 1}名 ${movie.title}`}>
        <VideoImage video={movie} alt="" /><span className="podium-index">0{index + 1}</span>
        <div className="podium-copy"><h2>{movie.title}</h2><div className="podium-meta"><span>{movie.year}</span><span>{movie.typeName}</span><span className="quality-tag">{movie.parentTypeName || '影视'}</span><span className="rating">{movie.score > 0 ? movie.score.toFixed(1) : '暂无评分'}</span></div></div>
      </Link>)}
    </div> : null}
    {list.length > 3 ? <div className="rank-list">{list.slice(3).map((movie, index) => <Link className="rank-row focusable" to={`/detail/${movie.id}`} key={movie.id} data-focus-key={`rank-row-${movie.id}`}>
      <span className="rank-row-number">{String(index + 4).padStart(2, '0')}</span>
      <span className="rank-row-image"><VideoImage video={movie} alt="" /></span>
      <span className="rank-row-info"><h3>{movie.title}</h3><p>{[movie.year, movie.typeName, movie.area].filter(Boolean).join(' · ')}</p></span>
      <span className="rank-row-heat">{tab === 'rating' ? '站点评分' : '站点热度'}<strong>{tab === 'rating' ? (movie.score > 0 ? movie.score.toFixed(1) : '暂无') : formatHeat(movie.hit)}</strong></span>
    </Link>)}</div> : null}
    {!feed.loading && !list.length && !feed.error ? <EmptyState title="榜单暂无内容" description="请先在海洋 CMS 中添加影片。" /> : null}
    {feed.hasMore ? <div className="load-more-wrap"><button className="btn btn-quiet focusable" type="button" onClick={feed.loadMore} disabled={feed.loadingMore}>{feed.loadingMore ? '加载中…' : '加载更多'}</button></div> : null}
  </div>
}

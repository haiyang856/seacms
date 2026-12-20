import React, { useEffect, useRef } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { useApp } from '../context/AppContext'
import useVideoFeed from '../hooks/useVideoFeed'
import VideoImage from '../components/VideoImage'
import Icon from '../components/Icon'
import { EmptyState, ErrorState } from '../components/States'
import { formatHeat } from '../api/client'
import { revealFocusedElement, setPendingFocus } from '../utils/focus'

function RankMetric({ movie, tab, compact = false }) {
  return <span className={`rank-metric${compact ? ' is-compact' : ''}`}>
    <Icon name={tab === 'rating' ? 'star' : 'trophy'} size={compact ? 14 : 17} />
    <strong>{tab === 'rating' ? (movie.score > 0 ? movie.score.toFixed(1) : '暂无评分') : formatHeat(movie.hit)}</strong>
    {!compact && <small>{tab === 'rating' ? '评分' : '热度'}</small>}
  </span>
}

export default function Rank() {
  const { siteError, retrySite } = useApp()
  const [params, setParams] = useSearchParams()
  const tab = params.get('tab') === 'rating' ? 'rating' : 'hot'
  const setTab = (value) => {
    if (tab === value) return
    setPendingFocus(`rank-${value}`)
    setParams(value === 'rating' ? { tab: 'rating' } : {})
  }
  const feed = useVideoFeed({ order: tab === 'rating' ? 'score' : 'hit' }, 30)
  const list = feed.items
  const champion = list[0]
  const runners = list.slice(1, 3)
  const rest = list.slice(3)
  const loadMoreFocusRef = useRef(false)
  const prevHasMoreRef = useRef(null)

  // 最后一页加载完成后按钮被移除：焦点若仍在按钮上（或随卸载落到 body），交接给最后一张卡片。
  useEffect(() => {
    const had = prevHasMoreRef.current
    prevHasMoreRef.current = feed.hasMore
    if (had !== true || feed.hasMore) return
    const active = document.activeElement
    if (!loadMoreFocusRef.current && active !== document.body) return
    loadMoreFocusRef.current = false
    const cards = document.querySelectorAll('.rank-page a.focusable')
    const last = cards[cards.length - 1]
    if (last) {
      last.focus({ preventScroll: true })
      revealFocusedElement(last)
    }
  }, [feed.hasMore])

  return <div className="page-container rank-page">
    <header className="rank-page-head">
      <div>
        <span className="eyebrow"><Icon name="trophy" size={16} />TOP CHARTS</span>
        <h1>影视风云榜</h1>
        <p>{tab === 'rating' ? '按真实评分排序，发现口碑佳作' : '按真实热度排序，发现当下热门影片'}</p>
      </div>
      <div className="rank-tabs rank-tabs-tv" role="tablist" aria-label="榜单类型">
        <button type="button" className={`rank-tab focusable${tab === 'hot' ? ' is-selected' : ''}`} onClick={() => setTab('hot')} data-focus-key="rank-hot" role="tab" aria-selected={tab === 'hot'}><Icon name="trophy" size={18} />热播榜</button>
        <button type="button" className={`rank-tab focusable${tab === 'rating' ? ' is-selected' : ''}`} onClick={() => setTab('rating')} data-focus-key="rank-rating" role="tab" aria-selected={tab === 'rating'}><Icon name="star" size={18} />高分榜</button>
      </div>
    </header>

    {feed.error && !list.length ? <ErrorState error={feed.error} onRetry={feed.reload} /> : null}
    {feed.loading && !list.length ? <div className="rank-spotlight-grid rank-loading">
      <div className="rank-champion skeleton-block"><span className="skeleton-line" /><span className="skeleton-heading" /></div>
      <div className="rank-runners">{[0, 1].map((i) => <div className="rank-runner skeleton-block" key={i}><span className="skeleton-image" /></div>)}</div>
    </div> : null}

    {champion ? <section className="rank-spotlight-grid" aria-label="榜单前三名">
      <Link className="rank-champion focusable" to={`/detail/${champion.id}`} data-focus-key={`podium-${champion.id}`} aria-label={`第1名 ${champion.title}`}>
        <div className="rank-champion-bg"><VideoImage video={champion} alt="" showFallbackTitle={false} /></div>
        <span className="rank-champion-shade" />
        <span className="rank-crown"><Icon name="trophy" size={17} />冠军</span>
        <span className="rank-champion-number" aria-hidden="true">01</span>
        <div className="rank-champion-copy">
          <span className="rank-kicker">NO.01 · {champion.parentTypeName || champion.typeName || '精选影片'}</span>
          <h2>{champion.title}</h2>
          <div className="rank-champion-meta">
            <RankMetric movie={champion} tab={tab} />
            <span>{champion.year || '年份未知'}</span>
            <span>{champion.typeName || '影视'}</span>
            {champion.area ? <span>{champion.area}</span> : null}
          </div>
          <p>{champion.description || '暂无影片简介，查看详情了解更多。'}</p>
          <span className="rank-detail-action"><Icon name="play" size={18} />查看详情</span>
        </div>
      </Link>
      {runners.length ? <div className="rank-runners">
        {runners.map((movie, index) => {
          const rank = index + 2
          return <Link className="rank-runner focusable" to={`/detail/${movie.id}`} key={movie.id} data-focus-key={`podium-${movie.id}`} aria-label={`第${rank}名 ${movie.title}`}>
            <span className="runner-rank">{String(rank).padStart(2, '0')}</span>
            <span className="runner-poster"><VideoImage video={movie} alt="" /></span>
            <span className="runner-copy">
              <span className="runner-label">RANK {String(rank).padStart(2, '0')}</span>
              <h3>{movie.title}</h3>
              <span className="runner-meta">{[movie.year, movie.typeName].filter(Boolean).join(' · ')}</span>
              <RankMetric movie={movie} tab={tab} compact />
            </span>
            <Icon name="right" size={20} />
          </Link>
        })}
      </div> : null}
    </section> : null}

    {rest.length ? <section className="rank-all">
      <div className="rank-list-head"><h2>完整榜单</h2><span>{tab === 'rating' ? '评分优先' : '热度优先'} · 持续更新</span></div>
      <div className="rank-list rank-list-columns">
        {rest.map((movie, index) => <Link className="rank-row focusable" to={`/detail/${movie.id}`} key={movie.id} data-focus-key={`rank-row-${movie.id}`}>
          <span className={`rank-row-number${index < 3 ? ' is-top' : ''}`}>{String(index + 4).padStart(2, '0')}</span>
          <span className="rank-row-image"><VideoImage video={movie} alt="" /></span>
          <span className="rank-row-info"><h3>{movie.title}</h3><p>{[movie.year, movie.typeName, movie.area].filter(Boolean).join(' · ')}</p></span>
          <span className="rank-row-heat">{tab === 'rating' ? '评分' : '热度'}<strong>{tab === 'rating' ? (movie.score > 0 ? movie.score.toFixed(1) : '暂无') : formatHeat(movie.hit)}</strong></span>
        </Link>)}
      </div>
    </section> : null}

    {!feed.loading && !list.length && !feed.error ? <EmptyState title="榜单暂无内容" description="当前还没有可展示的影片，请稍后再来看看。" /> : null}
    {/* 加载期间不禁用按钮：disabled 会让浏览器移除焦点，loadMore 内部已防重入。 */}
    {feed.hasMore ? <div className="load-more-wrap"><button className="btn btn-quiet focusable" type="button" onClick={feed.loadMore} onFocus={() => { loadMoreFocusRef.current = true }} onBlur={() => { loadMoreFocusRef.current = false }} aria-busy={feed.loadingMore} data-focus-key="rank-load-more">{feed.loadingMore ? '加载中…' : '加载更多'}</button></div> : null}
  </div>
}

import React, { useEffect, useMemo, useRef } from 'react'
import { useSearchParams } from 'react-router-dom'
import { useApp } from '../context/AppContext'
import useVideoFeed from '../hooks/useVideoFeed'
import PosterCard from '../components/PosterCard'
import { EmptyState, ErrorState, LoadingLine, PageSkeleton } from '../components/States'
import { setPendingFocus } from '../utils/focus'

const SORTS = [['hit', '最热'], ['time', '最新'], ['score', '高分']]

function FilterRow({ label, children }) {
  return <div className="filter-row"><span className="filter-label">{label}</span><div className="filter-options" role="group" aria-label={label}>{children}</div></div>
}

export default function Library() {
  const { types, filters, siteError, retrySite } = useApp()
  const [params, setParams] = useSearchParams()
  const topId = params.get('type') || '0'
  const subId = params.get('subtype') || '0'
  const genre = params.get('jq') || '全部'
  const area = params.get('area') || '全部'
  const year = params.get('year') || '全部'
  const lang = params.get('lang') || '全部'
  const requestedSort = params.get('sort')
  const sort = requestedSort === 'new' ? 'time' : (SORTS.some(([value]) => value === requestedSort) ? requestedSort : 'time')
  const topType = types.find((item) => String(item.id) === String(topId))
  const children = topType?.children || []

  const requestParams = useMemo(() => ({
    type: subId !== '0' ? subId : topId !== '0' ? topId : 0,
    jq: genre === '全部' ? '' : genre,
    area: area === '全部' ? '' : area,
    year: year === '全部' ? '' : year,
    lang: lang === '全部' ? '' : lang,
    order: sort
  }), [topId, subId, genre, area, year, lang, sort])
  const feed = useVideoFeed(requestParams, 30)
  const sentinelRef = useRef(null)

  useEffect(() => {
    if (!feed.hasMore || feed.loadingMore || feed.loading) return undefined
    const observer = new IntersectionObserver((entries) => {
      if (entries.some((entry) => entry.isIntersecting)) feed.loadMore()
    }, { rootMargin: '500px 0px' })
    if (sentinelRef.current) observer.observe(sentinelRef.current)
    return () => observer.disconnect()
  }, [feed.hasMore, feed.loadMore, feed.loadingMore, feed.loading])

  const update = (key, value, focusKey) => {
    const next = new URLSearchParams(params)
    if (!value || value === '全部' || value === '0') next.delete(key)
    else next.set(key, value)
    if (key === 'type') next.delete('subtype')
    if (next.toString() !== params.toString()) {
      setPendingFocus(focusKey)
      setParams(next)
      window.scrollTo({ top: 0, behavior: 'auto' })
    }
  }

  if (siteError && !types.length) return <ErrorState error={siteError} onRetry={retrySite} />
  if (!types.length) return <div className="library-page"><PageSkeleton cards={18} /></div>

  return <div className="page-container library-page">
    <div className="page-intro"><div><span className="eyebrow">FILM LIBRARY</span><h1 style={{ marginTop: 14 }}>发现下一部好故事</h1><p>共找到 {feed.total ? feed.total.toLocaleString('zh-CN') : '…'} 部作品，筛选条件会保留在网址中。</p></div></div>
    <div className="filter-bar">
      <FilterRow label="频道">
        <button type="button" className={`filter-chip focusable${topId === '0' ? ' is-selected' : ''}`} onClick={() => update('type', '0', 'filter-type-0')} data-focus-key="filter-type-0" aria-pressed={topId === '0'}>全部</button>
        {types.map((type) => <button type="button" key={type.id} className={`filter-chip focusable${String(topId) === String(type.id) ? ' is-selected' : ''}`} onClick={() => update('type', type.id, `filter-type-${type.id}`)} data-focus-key={`filter-type-${type.id}`} aria-pressed={String(topId) === String(type.id)}>{type.name}</button>)}
      </FilterRow>
      {children.length ? <FilterRow label="分类">
        <button type="button" className={`filter-chip focusable${subId === '0' ? ' is-selected' : ''}`} onClick={() => update('subtype', '0', 'filter-subtype-0')} data-focus-key="filter-subtype-0">全部{subId === '0' ? topType?.name : ''}</button>
        {children.map((type) => <button type="button" key={type.id} className={`filter-chip focusable${String(subId) === String(type.id) ? ' is-selected' : ''}`} onClick={() => update('subtype', type.id, `filter-subtype-${type.id}`)} data-focus-key={`filter-subtype-${type.id}`}>{type.name}</button>)}
      </FilterRow> : null}
      <FilterRow label="题材">
        {['全部', ...(filters.jqs || [])].map((value) => <button type="button" key={value} className={`filter-chip focusable${genre === value ? ' is-selected' : ''}`} onClick={() => update('jq', value, `filter-jq-${value}`)} data-focus-key={`filter-jq-${value}`}>{value}</button>)}
      </FilterRow>
      <FilterRow label="地区">
        {['全部', ...(filters.areas || [])].map((value) => <button type="button" key={value} className={`filter-chip focusable${area === value || (value === '全部' && area === '全部') ? ' is-selected' : ''}`} onClick={() => update('area', value, `filter-area-${value}`)} data-focus-key={`filter-area-${value}`}>{value}</button>)}
      </FilterRow>
      <FilterRow label="年份">
        {['全部', ...(filters.years || [])].map((value) => <button type="button" key={value} className={`filter-chip focusable${year === value ? ' is-selected' : ''}`} onClick={() => update('year', value, `filter-year-${value}`)} data-focus-key={`filter-year-${value}`}>{value}</button>)}
      </FilterRow>
      <FilterRow label="语言">
        {['全部', ...(filters.langs || [])].map((value) => <button type="button" key={value} className={`filter-chip focusable${lang === value ? ' is-selected' : ''}`} onClick={() => update('lang', value, `filter-lang-${value}`)} data-focus-key={`filter-lang-${value}`}>{value}</button>)}
      </FilterRow>
    </div>
    <div className="results-toolbar">
      <p className="results-count">{feed.loading ? '正在筛选…' : <>当前显示<strong>{feed.items.length}</strong> / {feed.total.toLocaleString('zh-CN')} 部</>}</p>
      <div className="sort-options" role="group" aria-label="排序方式">{SORTS.map(([value, label]) => <button type="button" key={value} className={`sort-button focusable${sort === value ? ' is-selected' : ''}`} onClick={() => update('sort', value, `sort-${value}`)} data-focus-key={`sort-${value}`} aria-pressed={sort === value}>{label}</button>)}</div>
    </div>
    {feed.error && !feed.items.length ? <ErrorState error={feed.error} onRetry={feed.reload} title="片库读取失败" /> : null}
    {feed.loading && !feed.items.length ? <div className="video-grid">{Array.from({ length: 18 }, (_, i) => <div className="poster-skeleton" key={i}><span className="skeleton-image" /><span className="skeleton-line" /></div>)}</div> : null}
    {feed.items.length ? <div className="video-grid">{feed.items.map((video, index) => <PosterCard key={`${video.id}-${index}`} video={video} context="library" />)}</div> : null}
    {!feed.loading && !feed.error && !feed.items.length ? <EmptyState title="没有找到匹配的影片" description="试试减少筛选条件，或切换到其他频道与年份。" actionLabel="重置全部筛选" onAction={() => { setPendingFocus('filter-type-0'); setParams({}); }} /> : null}
    {feed.items.length ? <div ref={sentinelRef} className="load-more-wrap">
      {feed.hasMore ? <button className="btn btn-quiet focusable" type="button" onClick={feed.loadMore} disabled={feed.loadingMore} data-focus-key="load-more">{feed.loadingMore ? '正在加载…' : '加载更多影片'}</button> : <p className="list-end">已经浏览到本次筛选的末尾</p>}
      {feed.loadingMore ? <LoadingLine /> : null}
      {feed.error && feed.items.length ? <button className="text-button focusable" type="button" onClick={feed.loadMore}>加载失败，点击重试</button> : null}
    </div> : null}
  </div>
}

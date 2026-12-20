import React, { useEffect, useMemo, useRef } from 'react'
import { useLocation, useNavigationType, useSearchParams } from 'react-router-dom'
import { useApp } from '../context/AppContext'
import useVideoFeed from '../hooks/useVideoFeed'
import PosterCard from '../components/PosterCard'
import { EmptyState, ErrorState, LoadingLine, PageSkeleton } from '../components/States'
import { focusByKey, revealFocusedElement, setPendingFocus, setWindowScrollY } from '../utils/focus'
import { readLibraryReturn, saveLibraryReturn } from '../utils/navigation'

const SORTS = [['hit', '最热'], ['time', '最新'], ['score', '高分']]

function FilterRow({ label, children }) {
  return <div className="filter-row"><span className="filter-label">{label}</span><div className="filter-options" role="group" aria-label={label}>{children}</div></div>
}

// 返回后不要求命中原卡片：优先取视口内第一张完整可见的卡片，其次第一张部分可见的。
function firstVisibleCard() {
  const header = document.querySelector('.tv-header')
  const top = header ? header.getBoundingClientRect().bottom : 0
  const workspace = document.querySelector('.workspace')
  const bottomAd = workspace ? Number.parseFloat(getComputedStyle(workspace).getPropertyValue('--tv-bottom-ad')) || 0 : 0
  const bottom = window.innerHeight - bottomAd
  const cards = document.querySelectorAll('.library-page .video-grid [data-focus-key]')
  let partial = null
  for (const card of cards) {
    const rect = card.getBoundingClientRect()
    if (rect.width < 2 || rect.height < 2) continue
    if (rect.top >= top && rect.bottom <= bottom) return card
    if (!partial && rect.bottom > top && rect.top < bottom) partial = card
  }
  return partial
}

export default function Library() {
  const { types, filters, siteError, retrySite } = useApp()
  const [params, setParams] = useSearchParams()
  const location = useLocation()
  const navigationType = useNavigationType()
  const entryKey = location.key || ''
  const path = `${location.pathname}${location.search}`
  const restoreRef = useRef(null)
  if (!restoreRef.current) {
    const saved = navigationType === 'POP' ? readLibraryReturn(path, entryKey) : null
    restoreRef.current = saved ? { ...saved, returned: true } : { y: 0, page: 1, returned: false }
  }
  const restorePageRef = useRef(restoreRef.current.page || 1)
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
  // 筛选条件变化后是一份全新的结果集，不能继续沿用返回时的页码。
  // 必须在渲染期间、调用 useVideoFeed 之前重置。
  const sentinelRef = useRef(null)
  const scrollYRef = useRef(restoreRef.current.y || 0)
  const restoredRef = useRef(false)
  const loadMoreFocusRef = useRef(false)
  const prevHasMoreRef = useRef(null)
  const pageRef = useRef(restorePageRef.current)
  const requestKey = JSON.stringify(requestParams)
  const previousRequestKeyRef = useRef(requestKey)
  if (previousRequestKeyRef.current !== requestKey) {
    previousRequestKeyRef.current = requestKey
    restorePageRef.current = 1
    scrollYRef.current = 0
    pageRef.current = 1
  }
  const feed = useVideoFeed(requestParams, 30, true, null, restorePageRef.current)
  pageRef.current = feed.page || pageRef.current

  useEffect(() => {
    const rememberScroll = () => { scrollYRef.current = window.scrollY }
    window.addEventListener('scroll', rememberScroll, { passive: true })
    return () => window.removeEventListener('scroll', rememberScroll)
  }, [])

  useEffect(() => {
    const save = () => {
      saveLibraryReturn({ path, page: pageRef.current, y: scrollYRef.current }, entryKey)
    }
    window.addEventListener('pagehide', save)
    return () => { save(); window.removeEventListener('pagehide', save) }
  }, [path, entryKey])

  useEffect(() => {
    const saved = restoreRef.current
    // 仅返回（POP）时接管一次；加载更多引起的 items 变化不得再次恢复。
    if (!saved.returned || restoredRef.current || feed.loading) return undefined
    if (!feed.items.length) {
      restoredRef.current = true
      focusByKey('filter-type-0')
      return undefined
    }
    let attempts = 0
    let timer = 0
    let done = false
    const restore = () => {
      if (done) return
      attempts += 1
      setWindowScrollY(saved.y)
      const target = firstVisibleCard() || (attempts >= 10 ? document.querySelector('.library-page .video-grid [data-focus-key]') : null)
      if (target) {
        done = true
        restoredRef.current = true
        const scrollX = window.scrollX
        const scrollY = window.scrollY
        target.focus({ preventScroll: true })
        // 旧 WebView 不支持 preventScroll，聚焦后需保住已恢复的滚动位置。
        if (window.scrollX !== scrollX || window.scrollY !== scrollY) window.scrollTo(scrollX, scrollY)
        return
      }
      if (attempts < 10) timer = window.setTimeout(restore, 80)
    }
    timer = window.setTimeout(restore, 60)
    return () => { done = true; window.clearTimeout(timer) }
  }, [feed.loading, feed.items.length])

  // 最后一页加载完成后按钮被"已到末尾"提示替换：焦点若仍在按钮上（或随卸载落到 body），
  // 交接给最后一张卡片，避免焦点丢失。
  useEffect(() => {
    const had = prevHasMoreRef.current
    prevHasMoreRef.current = feed.hasMore
    if (had !== true || feed.hasMore) return
    const active = document.activeElement
    if (!loadMoreFocusRef.current && active !== document.body) return
    loadMoreFocusRef.current = false
    const cards = document.querySelectorAll('.library-page .video-grid [data-focus-key]')
    const last = cards[cards.length - 1]
    if (last) {
      last.focus({ preventScroll: true })
      revealFocusedElement(last)
    }
  }, [feed.hasMore])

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
      // 滚动位置由 App 路由 effect 在新历史条目挂载后重置；
      // 这里提前回顶会让旧历史条目的保存效果把原位置覆盖成 0。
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
      {/* 加载期间不禁用按钮：disabled 会让浏览器移除焦点，loadMore 内部已防重入。 */}
      {feed.hasMore ? <button className="btn btn-quiet focusable" type="button" onClick={feed.loadMore} onFocus={() => { loadMoreFocusRef.current = true }} onBlur={() => { loadMoreFocusRef.current = false }} aria-busy={feed.loadingMore} data-focus-key="load-more">{feed.loadingMore ? '正在加载…' : '加载更多影片'}</button> : <p className="list-end">已经浏览到本次筛选的末尾</p>}
      {feed.loadingMore ? <LoadingLine /> : null}
      {feed.error && feed.items.length ? <button className="text-button focusable" type="button" onClick={feed.loadMore}>加载失败，点击重试</button> : null}
    </div> : null}
  </div>
}

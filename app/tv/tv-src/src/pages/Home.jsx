import React, { useEffect, useMemo, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { apiGet, normalizeVideo } from '../api/client'
import { useApp } from '../context/AppContext'
import useRemote from '../hooks/useRemote'
import Icon from '../components/Icon'
import VideoImage from '../components/VideoImage'
import Section from '../components/Section'
import { ErrorState } from '../components/States'
import { focusByKey } from '../utils/focus'

function formatCredit(value) {
  return String(value || '').replace(/\s*[\/\\／,，、﹐﹑;；|｜]+\s*/g, ' ').replace(/\s+/g, ' ').trim()
}

function Hero({ videos, loading = false }) {
  const { history, isFavorite, toggleFavorite, settings, brandName } = useApp()
  const [index, setIndex] = useState(0)
  const [paused, setPaused] = useState(false)
  const navigate = useNavigate()
  const movie = videos[Math.min(index, Math.max(0, videos.length - 1))]
  useEffect(() => { if (index >= videos.length) setIndex(0) }, [videos.length, index])
  useEffect(() => {
    if (!settings.autoRotate || settings.reduceMotion || paused || videos.length < 2) return undefined
    const timer = window.setInterval(() => {
      if (document.hidden || window.scrollY > 140) return
      const hero = document.querySelector('.hero')
      if (hero?.contains(document.activeElement)) return
      setIndex((value) => (value + 1) % videos.length)
    }, 8000)
    return () => window.clearInterval(timer)
  }, [settings.autoRotate, settings.reduceMotion, paused, videos.length])

  if (loading && !movie) return <section className="hero hero-skeleton" aria-label="正在加载精选影片">
    <div className="hero-content">
      <span className="skeleton-line hero-skeleton-eyebrow" />
      <span className="skeleton-heading hero-skeleton-title" />
      <span className="skeleton-line hero-skeleton-meta" />
      <span className="skeleton-line hero-skeleton-copy" />
      <span className="skeleton-line hero-skeleton-copy is-short" />
      <div className="hero-actions"><span className="skeleton-button" /><span className="skeleton-button" /><span className="skeleton-button" /></div>
    </div>
    <span className="hero-poster skeleton-block" />
  </section>
  if (!movie) return <section className="hero hero-empty"><div className="hero-content"><span className="eyebrow">欢迎使用{brandName} TV</span><h1 className="hero-title">发现下一部好故事</h1><p className="hero-description">当前还没有可推荐的影片，可前往片库浏览全部内容。</p><div className="hero-actions"><Link className="btn btn-primary focusable" to="/library" data-focus-key="hero-play"><Icon name="grid" />浏览片库</Link></div></div></section>
  const saved = history[movie.id]
  const favorite = isFavorite(movie.id)
  const director = formatCredit(movie.director)
  const actor = formatCredit(movie.actor)
  const playTo = saved?.source !== undefined && saved?.episode !== undefined
    ? `/play/${movie.id}/${saved.source}/${saved.episode}`
    : `/play/${movie.id}/0/0`

  return <section className="hero" aria-label="精选推荐" onMouseEnter={() => setPaused(true)} onMouseLeave={() => setPaused(false)}>
    <div className="hero-backdrop"><VideoImage video={movie} fetchPriority="high" alt={`${movie.title}剧照`} showFallbackTitle={false} /></div>
    <div className="hero-poster" aria-hidden="true"><VideoImage video={movie} alt="" /></div>
    <div className="hero-content">
      <span className="eyebrow">{movie.note || movie.typeName || '热门精选'}{movie.parentTypeName ? ` · ${movie.parentTypeName}` : ''}</span>
      <h1 className="hero-title">{movie.title}</h1>
      <p className="hero-tagline">{movie.typeName ? `${movie.typeName}${movie.area ? ` · ${movie.area}` : ''}` : '来自真实片库的精选内容'}</p>
      <div className="hero-meta">
        <span className="rating"><Icon name="star" size={15} />{movie.score > 0 ? movie.score.toFixed(1) : '暂无评分'}</span><span className="meta-dot" />
        <span>{movie.year || '年份未知'}</span><span className="meta-dot" />
        <span>{movie.typeName || '影视'}</span>{movie.area ? <><span className="meta-dot" /><span>{movie.area}</span></> : null}
      </div>
      {director || actor ? <div className="hero-credits">
        {director ? <p className="hero-credit"><strong>导演：</strong><span title={director}>{director}</span></p> : null}
        {actor ? <p className="hero-credit"><strong>主演：</strong><span title={actor}>{actor}</span></p> : null}
      </div> : null}
      <div className="hero-actions">
        <Link className="btn btn-primary focusable" to={playTo} data-focus-key="hero-play"><Icon name="play" />{saved?.position > 5 ? '继续观看' : '立即播放'}</Link>
        <Link className="btn btn-glass focusable" to={`/detail/${movie.id}`} data-focus-key="hero-detail"><Icon name="info" />查看详情</Link>
        <button className="btn btn-glass focusable" type="button" onClick={() => toggleFavorite(movie)} data-focus-key="hero-favorite" aria-pressed={favorite}><Icon name={favorite ? 'check' : 'plus'} />{favorite ? '已收藏' : '收藏'}</button>
      </div>
    </div>
    {videos.length > 1 ? <div className="hero-pagination">
      <div className="hero-count"><strong>{String(index + 1).padStart(2, '0')}</strong><span>/ {String(videos.length).padStart(2, '0')}</span></div>
      <div className="hero-dots" role="tablist" aria-label="切换精选影片">{videos.map((item, i) => <button type="button" key={item.id} className={`hero-dot focusable${i === index ? ' is-active' : ''}`} onClick={() => { setIndex(i); focusByKey(`hero-dot-${i}`) }} data-focus-key={`hero-dot-${i}`} role="tab" aria-selected={i === index} aria-label={`第${i + 1}部：${item.title}`} />)}</div>
    </div> : null}
    <div className="hero-bottom-line" aria-hidden="true"><span style={{ width: `${(index + 1) / Math.max(1, videos.length) * 100}%` }} /></div>
  </section>
}

export default function Home() {
  const { history, siteError, retrySite } = useApp()
  const home = useRemote(() => apiGet('home', { pagesize: 12 }, { cache: 600 }), [])
  const hot = useRemote(() => apiGet('videolist', { order: 'hit', pagesize: 20 }, { cache: 600 }), [])
  const latest = useRemote(() => apiGet('videolist', { order: 'time', pagesize: 20 }, { cache: 600 }), [])
  const top = useRemote(() => apiGet('videolist', { order: 'score', pagesize: 20 }, { cache: 600 }), [])

  const heroVideos = useMemo(() => {
    const list = (hot.data?.list || []).map(normalizeVideo).filter((v) => v.id)
    return list.slice(0, 6)
  }, [hot.data])
  const hotVideos = useMemo(() => (hot.data?.list || home.data?.hot_videos?.list || []).map(normalizeVideo).filter((v) => v.id), [hot.data, home.data])
  const newVideos = useMemo(() => (latest.data?.list || home.data?.new_videos?.list || []).map(normalizeVideo).filter((v) => v.id), [latest.data, home.data])
  const topVideos = useMemo(() => (top.data?.list || []).map(normalizeVideo).filter((v) => v.id && v.score > 0), [top.data])
  const historyVideos = useMemo(() => Object.values(history).sort((a, b) => b.updated - a.updated).slice(0, 12).map(normalizeVideo).filter((v) => v.id), [history])

  if (siteError && !home.data) return <ErrorState error={siteError} onRetry={retrySite} />
  const initialLoading = home.loading && !home.data && hot.loading

  return <>
    <Hero videos={heroVideos} loading={home.loading || hot.loading} />
    <div className="home-content">
      {initialLoading ? <>
        <Section title="热门趋势" subtitle="正在读取站点片库" loading grid context="loading" />
        <Section title="近期上新" subtitle="正在整理最新内容" loading grid context="loading-new" />
        <Section title="高分佳作" subtitle="正在读取站点评分" loading grid context="loading-top" />
      </> : <>
        {historyVideos.length >= 6 ? <Section title="继续观看" subtitle="本机保存的播放进度" videos={historyVideos} context="continue" progress grid moreTo="/mine" /> : null}
        <Section title="热门趋势" subtitle="站点真实热播内容" videos={hotVideos} context="trending" grid moreTo="/rank" />
        <Section title="近期上新" subtitle="最新收录，随时开场" videos={newVideos} context="new" grid moreTo="/library?sort=new" />
        <Section title="高分佳作" subtitle="按站点评分排序" videos={topVideos} context="top10" rank grid moreTo="/rank?tab=rating" />
        <section className="content-section home-explore">
          <div className="section-head"><div className="section-title-wrap"><h2 className="section-title">探索更多</h2><span className="section-subtitle">换一种方式，发现好故事</span></div></div>
          <div className="collection-grid">
            <Link className="collection-card collection-library focusable" to="/library" data-focus-key="collection-movie">
              <span className="collection-number">01</span>
              <span className="collection-icon"><Icon name="grid" size={30} /></span>
              <div className="collection-copy"><span>FILM LIBRARY</span><strong>浏览完整片库</strong><small>按频道、题材、地区、年份与语言筛选</small><span className="collection-tags"><i>分类筛选</i><i>高分优先</i></span></div>
              <span className="collection-arrow"><Icon name="right" size={24} /></span>
            </Link>
            <Link className="collection-card collection-rank focusable" to="/rank" data-focus-key="collection-rank">
              <span className="collection-number">02</span>
              <span className="collection-icon"><Icon name="trophy" size={30} /></span>
              <div className="collection-copy"><span>TOP CHARTS</span><strong>查看热播榜单</strong><small>追踪真实热度与站点评分，发现高分佳作</small><span className="collection-tags"><i>热播榜</i><i>高分榜</i></span></div>
              <span className="collection-arrow"><Icon name="right" size={24} /></span>
            </Link>
            <Link className="collection-card collection-search focusable" to="/search" data-focus-key="collection-search">
              <span className="collection-number">03</span>
              <span className="collection-icon"><Icon name="search" size={30} /></span>
              <div className="collection-copy"><span>SMART SEARCH</span><strong>搜索想看的故事</strong><small>支持中文、演员、导演、全拼与首字母</small><span className="collection-tags"><i>片名</i><i>演员</i></span></div>
              <span className="collection-arrow"><Icon name="right" size={24} /></span>
            </Link>
          </div>
        </section>
        <Section title="高分推荐" subtitle="值得细细品味" videos={topVideos.slice(10)} context="editors" grid moreTo="/rank?tab=rating" />
      </>}
    </div>
  </>
}

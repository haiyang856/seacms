import React from 'react'
import { Link } from 'react-router-dom'
import Icon from './Icon'
import PosterCard from './PosterCard'

export default function Section({ title, subtitle, videos = [], context, moreTo, progress = false, rank = false, loading = false, grid = false, limit = 6 }) {
  if (loading) {
    return <section className="content-section">
      <div className="section-head"><div className="section-title-wrap"><h2 className="section-title">{title}</h2>{subtitle ? <span className="section-subtitle">{subtitle}</span> : null}</div></div>
      <div className={grid ? 'section-grid' : 'rail'}>{Array.from({ length: grid ? 6 : 7 }, (_, i) => <div className="poster-skeleton" key={i}><span className="skeleton-image" /><span className="skeleton-line" /></div>)}</div>
    </section>
  }
  const visibleVideos = grid ? videos.slice(0, limit) : videos
  if (!visibleVideos.length) return null
  return <section className="content-section" aria-labelledby={`section-${context}`}>
    <div className="section-head">
      <div className="section-title-wrap"><h2 className="section-title" id={`section-${context}`}>{title}</h2>{subtitle ? <span className="section-subtitle">{subtitle}</span> : null}</div>
      {moreTo ? <Link className="section-more focusable" to={moreTo} data-focus-key={`more-${context}`}>查看全部<Icon name="right" size={16} /></Link> : null}
    </div>
    <div className={grid ? `section-grid${rank ? ' rank-grid' : ''}` : `rail${rank ? ' rank-rail' : ''}`} data-rail={grid ? undefined : context}>
      {visibleVideos.map((video, index) => <PosterCard key={`${video.id}-${index}`} video={video} context={context} progress={progress} rank={rank ? index : undefined} />)}
    </div>
  </section>
}

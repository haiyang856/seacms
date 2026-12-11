import React from 'react'
import { Link } from 'react-router-dom'
import Icon from './Icon'
import PosterCard from './PosterCard'

export default function Section({ title, subtitle, videos = [], context, moreTo, progress = false, rank = false, loading = false }) {
  if (loading) {
    return <section className="content-section">
      <div className="section-head"><div className="section-title-wrap"><h2 className="section-title">{title}</h2>{subtitle ? <span className="section-subtitle">{subtitle}</span> : null}</div></div>
      <div className="rail">{Array.from({ length: 7 }, (_, i) => <div className="poster-skeleton" key={i}><span className="skeleton-image" /><span className="skeleton-line" /></div>)}</div>
    </section>
  }
  if (!videos.length) return null
  return <section className="content-section" aria-labelledby={`section-${context}`}>
    <div className="section-head">
      <div className="section-title-wrap"><h2 className="section-title" id={`section-${context}`}>{title}</h2>{subtitle ? <span className="section-subtitle">{subtitle}</span> : null}</div>
      {moreTo ? <Link className="section-more focusable" to={moreTo} data-focus-key={`more-${context}`}>查看全部<Icon name="right" size={16} /></Link> : null}
    </div>
    <div className={`rail${rank ? ' rank-rail' : ''}`} data-rail={context}>
      {videos.map((video, index) => <PosterCard key={`${video.id}-${index}`} video={video} context={context} progress={progress} rank={rank ? index : undefined} />)}
    </div>
  </section>
}

import React from 'react'
import { Link } from 'react-router-dom'
import Icon from './Icon'
import VideoImage from './VideoImage'
import { useApp } from '../context/AppContext'

export default function PosterCard({ video, context, progress = false, rank, ariaLabel }) {
  const { history } = useApp()
  const focusKey = `${context}-${video.id}`
  const saved = history[video.id]
  const percent = saved?.duration ? Math.min(100, Math.max(0, saved.position / saved.duration * 100)) : 0
  const genres = [video.parentTypeName, video.typeName].filter((name, index, list) => name && list.indexOf(name) === index).slice(0, 2)
  return (
    <Link className={`poster-card focusable${rank !== undefined ? ' rank-card' : ''}`} to={`/detail/${video.id}`} data-focus-key={focusKey} aria-label={ariaLabel || `${video.title}，评分 ${video.score ? video.score.toFixed(1) : '暂无评分'}`}>
      {rank !== undefined ? <span className="rank-number" aria-hidden="true">{String(rank + 1).padStart(2, '0')}</span> : null}
      <div className="poster-visual">
        <VideoImage video={video} />
        {video.note ? <span className="poster-badge">{video.note}</span> : null}
        <span className="poster-quality"><span className="quality-tag">{video.parentTypeName || video.typeName || '影视'}</span></span>
        <span className="poster-rating">{video.score > 0 ? <><Icon name="star" size={13} />{video.score.toFixed(1)}</> : '暂无评分'}</span>
        {progress && saved && percent > 1 ? <>
          <span className="poster-resume"><Icon name="play" size={15} />{saved.episodeName || (saved.episode > 1 ? `第${saved.episode}集` : '继续观看')}</span>
          <span className="poster-progress"><span style={{ width: `${percent}%` }} /></span>
        </> : null}
      </div>
      <div className="poster-info">
        <div className="poster-title-row"><h3 className="poster-title">{video.title}</h3></div>
        <p className="poster-meta">
          <span>{video.typeName || '影视'}</span>
          {genres[0] && genres[0] !== video.typeName ? <span>{genres.join(' / ')}</span> : null}
          <span>{video.year || '年份未知'}</span>
        </p>
      </div>
    </Link>
  )
}

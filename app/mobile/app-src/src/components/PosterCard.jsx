import { memo, useState } from 'react'
import { Link } from 'react-router-dom'
import { scoreText, subtitleOf, initialOf } from '../utils/format'
import { StarIcon } from './Icons'
import SafeImage from './SafeImage'

function PosterCard({
  video,
  variant = 'grid',
  badge,
  showSub = true,
  className = '',
  to,
  progress = 0,
  returnToken = ''
}) {
  const [failed, setFailed] = useState(false)
  const score = scoreText(video.score || video.v_score)
  const note =
    badge !== undefined
      ? badge
      : variant === 'shelf'
        ? video.note || video.v_note
        : ''
  const classes = `poster poster--${variant}${className ? ` ${className}` : ''}`

  return (
    <Link to={to || `/detail/${video.id}`} className={classes} data-video-id={video.id} data-return-token={returnToken || `video-${video.id}`}>
      <div className="poster__frame">
        {!failed ? (
          <SafeImage
            className="poster__img"
            src={video.pic || video.v_pic || video.spic || video.v_spic || ''}
            alt={video.name || ''}
            loading="lazy"
            decoding="async"
            onFinalError={() => setFailed(true)}
          />
        ) : (
          <div className="poster__placeholder" aria-hidden="true">
            <span>{initialOf(video.name)}</span>
          </div>
        )}
        {note ? <span className="poster__corner">{note}</span> : null}
        {score ? (
          <span className="poster__score">
            <StarIcon size={10} />
            {score}
          </span>
        ) : null}
        {progress > 0 ? (
          <span className="poster__progress" aria-hidden="true">
            <i style={{ width: `${Math.min(100, progress)}%` }} />
          </span>
        ) : null}
      </div>
      <div className="poster__info">
        <h3 className="poster__name">{video.name}</h3>
        {showSub ? <p className="poster__sub">{subtitleOf(video)}</p> : null}
      </div>
    </Link>
  )
}

export default memo(PosterCard)

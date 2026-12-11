import { useEffect, useRef, useState } from 'react'
import { resolveAsset } from '../api/client'
import { isHls } from '../utils/play'

const DEFAULT_SKIP = 5

function safeLink(link) {
  const value = (link || '').trim()
  if (/^(#|\/)/.test(value)) return { href: value, external: false }
  if (/^https?:\/\//i.test(value)) return { href: value, external: true }
  return null
}

export default function PlayerAd({ ad, onClose }) {
  const rawSkip = ad && ad.skip !== undefined ? Number(ad.skip) : DEFAULT_SKIP
  const skipAfter = Number.isFinite(rawSkip) ? Math.max(0, Math.min(60, Math.floor(rawSkip))) : DEFAULT_SKIP
  const [left, setLeft] = useState(skipAfter)
  const videoRef = useRef(null)
  const video = (ad && ad.video) || ''
  const hlsUrl = Boolean(video) && isHls(video)
  const nativeHls =
    typeof document !== 'undefined' &&
    Boolean(document.createElement('video').canPlayType('application/vnd.apple.mpegurl'))

  useEffect(() => {
    if (left <= 0) return undefined
    const timer = setTimeout(() => setLeft((value) => value - 1), 1000)
    return () => clearTimeout(timer)
  }, [left])

  // m3u8 广告在非 Safari 内核下使用 hls.js 播放
  useEffect(() => {
    const el = videoRef.current
    if (!el || !hlsUrl || nativeHls) return undefined
    let cancelled = false
    let hls = null
    import('hls.js')
      .then(({ default: Hls }) => {
        if (cancelled) return
        if (!Hls.isSupported()) {
          onClose()
          return
        }
        hls = new Hls()
        hls.loadSource(resolveAsset(video))
        hls.attachMedia(el)
        hls.on(Hls.Events.MANIFEST_PARSED, () => {
          el.play().catch(() => {})
        })
        hls.on(Hls.Events.ERROR, (event, info) => {
          if (info && info.fatal) onClose()
        })
      })
      .catch(() => onClose())
    return () => {
      cancelled = true
      if (hls) hls.destroy()
    }
  }, [hlsUrl, nativeHls, video, onClose])

  if (!video) return null

  const link = safeLink(ad.link)
  const media = (
    <video
      ref={videoRef}
      className="player-ad__video"
      src={!hlsUrl || nativeHls ? resolveAsset(video) : undefined}
      autoPlay
      muted
      playsInline
      preload="auto"
      onEnded={onClose}
      onError={onClose}
    />
  )

  return (
    <div className="player-ad" role="dialog" aria-label="广告">
      {link ? (
        <a
          className="player-ad__link"
          href={link.href}
          {...(link.external ? { target: '_blank', rel: 'noopener noreferrer' } : {})}
        >
          {media}
        </a>
      ) : (
        media
      )}
      <button
        type="button"
        className="player-ad__close"
        onClick={onClose}
        disabled={left > 0}
        aria-label="关闭广告"
      >
        <span>{left > 0 ? `${left}s` : '跳过广告'}</span>
      </button>
    </div>
  )
}

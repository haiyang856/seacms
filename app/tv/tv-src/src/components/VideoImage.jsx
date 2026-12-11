import React, { useState } from 'react'
import { originalAsset } from '../api/client'
import Icon from './Icon'

export default function VideoImage({ video, className = '', fetchPriority, alt = '', showFallbackTitle = true }) {
  const [stage, setStage] = useState(0)
  const sources = [video?.pic, originalAsset(video?.raw?.v_pic || video?.raw?.pic), originalAsset(video?.raw?.v_spic || video?.raw?.spic)]
    .filter((src) => src && !(window.location.protocol === 'https:' && /^http:\/\//i.test(src)))
  const unique = [...new Set(sources)]
  const src = unique[Math.min(stage, Math.max(0, unique.length - 1))]
  const fallback = <span className={`image-fallback ${className}`} aria-hidden="true"><Icon name="film" size={34} />{showFallbackTitle ? <strong>{video?.title || '暂无海报'}</strong> : null}</span>
  if (!src || stage >= unique.length) return fallback
  return <>{fallback}<img className={className} src={src} alt={alt} loading="lazy" decoding="async" fetchPriority={fetchPriority} referrerPolicy="no-referrer" onError={() => setStage((value) => value + 1)} /></>
}

import React, { useEffect, useMemo, useRef, useState } from 'react'
import { originalAsset, proxyImageUrl } from '../api/client'
import Icon from './Icon'
import { cacheImageAfterLoad, deleteImage, forgetMemoryImage, getCachedImage, imageUrlFor, imageUrlFromBlob } from '../utils/imageCache'

function VideoImage({ video, className = '', fetchPriority, alt = '', showFallbackTitle = true }) {
  const initial = video?.pic || originalAsset(video?.raw?.v_pic || video?.raw?.pic || video?.raw?.v_spic || video?.raw?.spic)
  const sources = useMemo(() => {
    if (!initial) return []
    let secure = initial
    try {
      const url = new URL(initial)
      if (url.protocol === 'http:' && url.hostname !== window.location.hostname && !/^\d+\.\d+\.\d+\.\d+$/.test(url.hostname)) {
        secure = initial.replace(/^http:/i, 'https:')
      }
    } catch (error) { /* 非绝对地址保持原样 */ }
    // 直连优先；遇到防盗链、证书、混合内容或连接超时时走同源代理，代理原样返回图片。
    const list = [initial, secure, proxyImageUrl(secure)]
      .filter((src, index, all) => src && all.indexOf(src) === index && !(window.location.protocol === 'https:' && /^http:\/\//i.test(src)))
    return list
  }, [initial])
  const [stage, setStage] = useState(0)
  const [nearViewport, setNearViewport] = useState(false)
  const imageRef = useRef(null)
  const initialRef = useRef(initial)
  const cacheKey = initial || ''
  // 上次浏览已下载过的海报直接复用本地地址，返回列表页时首帧即可显示。
  const [cachedUrl, setCachedUrl] = useState(() => imageUrlFor(cacheKey))
  const [loaded, setLoaded] = useState(() => Boolean(imageUrlFor(cacheKey)))
  const cachedUrlRef = useRef(cachedUrl)
  cachedUrlRef.current = cachedUrl
  const src = cachedUrl || sources[Math.min(stage, Math.max(0, sources.length - 1))]

  useEffect(() => {
    if (initialRef.current === initial) return
    initialRef.current = initial
    setStage(0)
    setLoaded(false)
    setCachedUrl(imageUrlFor(initial))
  }, [initial])

  useEffect(() => {
    if (!initial || !nearViewport) return undefined
    // 已有本地副本时不重复读 IndexedDB。
    if (cachedUrlRef.current) return undefined
    let alive = true
    getCachedImage(initial).then((blob) => {
      if (!alive || !blob) return
      const objectUrl = imageUrlFromBlob(initial, blob)
      if (objectUrl) setCachedUrl(objectUrl)
    }).catch(() => {})
    return () => { alive = false }
  }, [initial, nearViewport])

  useEffect(() => {
    const node = imageRef.current
    if (node?.complete && node.naturalWidth > 0) setLoaded(true)
  }, [src])

  useEffect(() => {
    const node = imageRef.current
    if (!node || nearViewport) return undefined
    if (!('IntersectionObserver' in window)) {
      setNearViewport(true)
      return undefined
    }
    const observer = new IntersectionObserver((entries) => {
      if (entries.some((entry) => entry.isIntersecting)) {
        setNearViewport(true)
        observer.disconnect()
      }
    }, { rootMargin: '360px 0px' })
    observer.observe(node)
    return () => observer.disconnect()
  }, [src, nearViewport, stage])

  useEffect(() => {
    if (!nearViewport || loaded || cachedUrl) return undefined
    // 某些旧 WebView 对挂起的图片既不触发 error 也不触发 load，必须主动超时降级。
    const timer = window.setTimeout(() => {
      if (!loaded) setStage((value) => Math.min(sources.length, value + 1))
    }, stage === 0 ? 2500 : stage === 1 ? 3000 : 22000)
    return () => window.clearTimeout(timer)
  }, [src, nearViewport, loaded, cachedUrl, sources.length, stage])

  if (!src || (!cachedUrl && stage >= sources.length)) {
    return <span className={`image-fallback ${className}`} aria-hidden="true">
      <Icon name="film" size={34} />
      {showFallbackTitle ? <strong>{video?.title || '暂无海报'}</strong> : null}
    </span>
  }
  return <>
    {!loaded ? <span className={`image-loading ${className}`} aria-hidden="true"><span className="image-loading-mark"><Icon name="film" size={28} /></span></span> : null}
    <img
      ref={imageRef}
      className={`${className}${loaded ? ' is-loaded' : ' is-loading'}`}
      src={src}
      alt={alt}
      loading="lazy"
      decoding="async"
      fetchPriority={fetchPriority}
      referrerPolicy="no-referrer"
      onLoad={() => {
        setLoaded(true)
        if (!cachedUrl && src === sources[stage]) cacheImageAfterLoad(cacheKey, src, sources[sources.length - 1])
      }}
      onError={() => {
        setLoaded(false)
        if (cachedUrl) {
          deleteImage(cacheKey).catch(() => {})
          forgetMemoryImage(cacheKey)
          setCachedUrl('')
          setStage(0)
          return
        }
        setStage((value) => value + 1)
      }}
    />
  </>
}

export default React.memo(VideoImage)

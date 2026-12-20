import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { proxyImageUrl, resolveAsset } from '../api/client'
import { cacheImageAfterLoad, deleteCachedImage, getCachedImage } from '../utils/imageCache'

const failedHosts = new Set()

/**
 * 远程封面在部分网络 / WebView 中可能因防盗链、HTTP 混合内容或连接超时而失败。
 * 优先读取本机缓存，其次直连 / HTTPS / 同源图片代理，并在成功后保存副本。
 */
export default function SafeImage({
  src,
  alt = '',
  className = '',
  loading = 'lazy',
  decoding = 'async',
  fetchPriority,
  style,
  onFinalError,
  ...rest
}) {
  const initial = useMemo(() => resolveAsset(src || ''), [src])
  const remoteHost = useMemo(() => {
    try {
      const url = new URL(initial)
      return /^https?:$/i.test(url.protocol) && url.origin !== window.location.origin ? url.hostname : ''
    } catch (err) {
      return ''
    }
  }, [initial])

  const sources = useMemo(() => {
    if (!initial) return []
    if (!remoteHost) return [initial]
    const proxy = proxyImageUrl(initial)
    const secure = /^http:/i.test(initial) ? initial.replace(/^http:/i, 'https:') : ''
    const direct = !(window.location.protocol === 'https:' && /^http:/i.test(initial)) ? initial : ''
    const list = failedHosts.has(remoteHost)
      ? [proxy, direct, secure]
      : [direct, proxy, secure]
    return [...new Set(list.filter(Boolean))]
  }, [initial, remoteHost])

  const [stage, setStage] = useState(0)
  const [loaded, setLoaded] = useState(false)
  const [cachedUrl, setCachedUrl] = useState('')
  const [inView, setInView] = useState(loading !== 'lazy')
  const imageRef = useRef(null)
  const objectUrlRef = useRef('')
  const finalErrorRef = useRef(onFinalError)
  finalErrorRef.current = onFinalError

  const releaseObjectUrl = useCallback(() => {
    if (objectUrlRef.current) URL.revokeObjectURL(objectUrlRef.current)
    objectUrlRef.current = ''
  }, [])

  useEffect(() => {
    setStage(0)
    setLoaded(false)
    setCachedUrl('')
    releaseObjectUrl()
    let alive = true
    // 离屏不读缓存/建 objectURL，避免长列表上百张 blob 常驻内存
    if (inView && initial && /^https?:/i.test(initial)) {
      getCachedImage(initial)
        .then((blob) => {
          if (!alive || !blob) return
          const objectUrl = URL.createObjectURL(blob)
          objectUrlRef.current = objectUrl
          setCachedUrl(objectUrl)
        })
        .catch(() => {})
    }
    return () => {
      alive = false
      releaseObjectUrl()
    }
  }, [initial, inView, releaseObjectUrl])

  useEffect(() => {
    const node = imageRef.current
    if (!node || loading !== 'lazy' || inView) return undefined
    if (!('IntersectionObserver' in window)) {
      setInView(true)
      return undefined
    }
    const observer = new IntersectionObserver(
      (entries) => {
        if (entries.some((entry) => entry.isIntersecting)) {
          setInView(true)
          observer.disconnect()
        }
      },
      { rootMargin: '300px 0px' }
    )
    observer.observe(node)
    return () => observer.disconnect()
  }, [loading, inView, initial, cachedUrl, stage])

  const advance = useCallback(() => {
    if (cachedUrl) {
      deleteCachedImage(initial).catch(() => {})
      releaseObjectUrl()
      setCachedUrl('')
      setStage(0)
      setLoaded(false)
      return
    }
    if (remoteHost && stage === 0 && sources[0] === initial) failedHosts.add(remoteHost)
    setLoaded(false)
    if (stage >= sources.length - 1) {
      setStage(sources.length)
      finalErrorRef.current?.()
      return
    }
    setStage((value) => value + 1)
  }, [cachedUrl, initial, releaseObjectUrl, remoteHost, sources, stage])

  const exhausted = stage >= sources.length
  const current = cachedUrl || (exhausted ? '' : sources[stage])
  const usingProxy = !cachedUrl && current.includes('/app/tv/image.php?')

  useEffect(() => {
    if (!inView || loaded || exhausted || !current) return undefined
    // 代理冷启动可能需要回源及公共图片兜底，给予更长等待时间。
    const timer = window.setTimeout(advance, usingProxy ? 45000 : 8000)
    return () => window.clearTimeout(timer)
  }, [current, inView, loaded, exhausted, usingProxy, cachedUrl, advance])

  if (!initial || !sources.length || exhausted) return null

  return (
    <img
      {...rest}
      ref={imageRef}
      className={className}
      src={current}
      alt={alt}
      style={style}
      loading={loading}
      decoding={decoding}
      fetchPriority={fetchPriority}
      referrerPolicy="no-referrer"
      onLoad={() => {
        setLoaded(true)
        if (!cachedUrl) cacheImageAfterLoad(initial, current, proxyImageUrl(initial))
      }}
      onError={advance}
    />
  )
}

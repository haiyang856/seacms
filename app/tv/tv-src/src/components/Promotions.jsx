import React, { useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { resolveAsset } from '../api/client'
import { isHls } from '../utils/play'
import Icon from './Icon'

const SPLASH_KEY = 'mujing.tv.splash.at'

function internalHref(link) {
  const value = String(link || '').trim()
  if (/^https?:\/\//i.test(value) || value.startsWith('#')) return value
  if (value.startsWith('/')) return `#${value}`
  return ''
}

function useTrap(active, containerRef, onEscape) {
  const escapeRef = useRef(onEscape)
  escapeRef.current = onEscape
  useEffect(() => {
    if (!active) return undefined
    const previous = document.activeElement
    const header = document.querySelector('.tv-header')
    const view = document.querySelector('#view')
    header?.setAttribute('inert', '')
    view?.setAttribute('inert', '')
    const onKeyDown = (event) => {
      if ([' ', 'Spacebar'].includes(event.key)) {
        event.preventDefault()
        event.stopPropagation()
        document.activeElement?.click?.()
      } else if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) {
        event.preventDefault()
        event.stopPropagation()
        const nodes = [...(containerRef.current?.querySelectorAll('a[href],button:not([disabled])') || [])]
          .filter((node) => node.offsetParent !== null)
        if (!nodes.length) return
        const index = nodes.indexOf(document.activeElement)
        const delta = ['ArrowRight', 'ArrowDown'].includes(event.key) ? 1 : -1
        nodes[(index + delta + nodes.length) % nodes.length]?.focus({ preventScroll: true })
      } else if (event.key === 'Escape' || event.key === 'Backspace') {
        event.preventDefault()
        event.stopPropagation()
        escapeRef.current?.()
      }
    }
    document.addEventListener('keydown', onKeyDown, true)
    return () => {
      document.removeEventListener('keydown', onKeyDown, true)
      header?.removeAttribute('inert')
      view?.removeAttribute('inert')
      if (previous?.isConnected && previous !== document.body) {
        previous.focus?.({ preventScroll: true })
      } else {
        const target = document.querySelector('#view [data-focus-key="hero-play"], #view button, #view a[href]')
        target?.focus?.({ preventScroll: true })
      }
    }
  }, [active, containerRef])
}

export function AppSplash({ splash, appName, onClose }) {
  const containerRef = useRef(null)
  const [failed, setFailed] = useState(false)
  const [loaded, setLoaded] = useState(false)
  const [left, setLeft] = useState(() => Math.max(1, Math.min(30, Number(splash?.duration) || 5)))
  const image = splash?.image ? resolveAsset(splash.image) : ''
  const closable = splash?.closable !== false
  const countdown = splash?.countdown !== false
  const link = internalHref(splash?.link)

  useTrap(true, containerRef, () => { if (closable) onClose() })

  useEffect(() => {
    const focusTimer = window.setTimeout(() => {
      containerRef.current?.querySelector(closable ? 'button' : 'a[href]')?.focus({ preventScroll: true })
    }, 30)
    return () => window.clearTimeout(focusTimer)
  }, [closable])

  useEffect(() => {
    if (!loaded) return undefined
    const timer = window.setInterval(() => setLeft((value) => {
      if (value <= 1) {
        window.clearInterval(timer)
        window.setTimeout(onClose, 0)
        return 0
      }
      return value - 1
    }), 1000)
    return () => window.clearInterval(timer)
  }, [loaded]) // eslint-disable-line react-hooks/exhaustive-deps

  const markSeen = () => {
    setLoaded(true)
    try { localStorage.setItem(SPLASH_KEY, String(Date.now())) } catch (error) { /* 忽略存储异常 */ }
  }
  const handleImageError = () => { setFailed(true); onClose() }

  if (!image || failed) return null
  return createPortal(<div ref={containerRef} className="tv-splash" role="dialog" aria-modal="true" aria-label={`${appName || '应用'}开屏广告`}>
    <img className="tv-splash__bg" src={image} alt="" aria-hidden="true" />
    {link ? <a className="tv-splash__link focusable" href={link} onClick={onClose} data-focus-key="splash-link">
      <img className="tv-splash__image" src={image} alt="开屏广告" onLoad={markSeen} onError={handleImageError} />
    </a> : <img className="tv-splash__image" src={image} alt="开屏广告" onLoad={markSeen} onError={handleImageError} />}
    {closable ? <button type="button" className="tv-splash__close focusable" onClick={onClose} data-focus-key="splash-close">
      {countdown ? <span>{left}s</span> : null}<Icon name="close" size={20} />
    </button> : countdown ? <span className="tv-splash__count">{left}s</span> : null}
  </div>, document.getElementById('modal-root') || document.body)
}

const NOTICE_KEY = 'mujing.tv.notice.at'

export function AppNotice({ notice }) {
  const containerRef = useRef(null)
  const [visible, setVisible] = useState(false)
  const html = notice?.html || ''
  const gap = Math.max(0, Math.min(8760, Number(notice?.gap) || 0))
  const buttonText = notice?.close || '我知道了'

  useEffect(() => {
    if (!html) return
    let last = 0
    try { last = Number(localStorage.getItem(NOTICE_KEY) || 0) } catch (error) { last = 0 }
    if (gap > 0 && last > 0 && Date.now() - last < gap * 3600000) return
    setVisible(true)
    try { localStorage.setItem(NOTICE_KEY, String(Date.now())) } catch (error) { /* 忽略存储异常 */ }
  }, [html, gap])

  useTrap(visible, containerRef, () => setVisible(false))

  useEffect(() => {
    if (!visible) return undefined
    const timer = window.setTimeout(() => {
      containerRef.current?.querySelector('button')?.focus({ preventScroll: true })
    }, 30)
    return () => window.clearTimeout(timer)
  }, [visible])

  if (!visible || !html) return null
  return createPortal(<div ref={containerRef} className="tv-notice" role="dialog" aria-modal="true" aria-label="通知">
    <div className="tv-notice__card">
      <h2>通知</h2>
      <div className="tv-notice__body" dangerouslySetInnerHTML={{ __html: html }} />
      <button type="button" className="btn btn-primary tv-notice__action focusable" onClick={() => setVisible(false)} data-focus-key="notice-close">
        {buttonText}
      </button>
    </div>
  </div>, document.getElementById('modal-root') || document.body)
}

function adDocument(code) {
  const reporter = `<script>(function(){function report(){try{var h=Math.max(document.documentElement.scrollHeight,document.body?document.body.scrollHeight:0);parent.postMessage({__mujingTvAd:true,height:h},'*')}catch(e){}}report();setTimeout(report,300);setTimeout(report,1200);if(window.ResizeObserver&&document.body){new ResizeObserver(report).observe(document.body)}window.addEventListener('load',report)})()<\/script>`
  const base = '<style>*{box-sizing:border-box}html,body{margin:0;padding:0;background:#08090b;color:#f5f3ee;overflow:hidden}img{max-width:100%;height:auto;border:0}a{text-decoration:none}</style>'
  const source = base + String(code || '')
  const html = /<\/body>/i.test(source) ? source.replace(/<\/body>/i, `${reporter}</body>`) : source + reporter
  return `<!doctype html>${html}`
}

export function AppCodeAd({ code, position, onHeight }) {
  const frameRef = useRef(null)
  const heightRef = useRef(0)
  const onHeightRef = useRef(onHeight)
  onHeightRef.current = onHeight
  const [height, setHeight] = useState(0)
  const [uiScale, setUiScale] = useState(1)

  useEffect(() => {
    const updateScale = () => setUiScale(Math.max(0.5, parseFloat(getComputedStyle(document.documentElement).fontSize) / 20 || 1))
    updateScale()
    window.addEventListener('resize', updateScale)
    return () => window.removeEventListener('resize', updateScale)
  }, [])

  useEffect(() => {
    onHeightRef.current?.(Math.round(height * uiScale))
  }, [height, uiScale])

  useEffect(() => {
    heightRef.current = 0
    setHeight(0)
    onHeightRef.current?.(0)
    if (!code) return undefined
    const onMessage = (event) => {
      if (event.source !== frameRef.current?.contentWindow || !event.data?.__mujingTvAd) return
      const cap = position === 'bottom' ? 240 : 400
      const next = Math.max(0, Math.min(cap, Math.round(Number(event.data.height) || 0)))
      if (next === heightRef.current) return
      heightRef.current = next
      setHeight(next)
    }
    window.addEventListener('message', onMessage)
    return () => { window.removeEventListener('message', onMessage); onHeightRef.current?.(0) }
  }, [code, position])

  if (!code) return null
  return <div className={`tv-code-ad tv-code-ad--${position}`} style={{ height: `${Math.round(height * uiScale) || 1}px` }}>
    <iframe
      ref={frameRef}
      title={position === 'top' ? '顶部广告' : '底部广告'}
      srcDoc={adDocument(code)}
      sandbox="allow-scripts allow-forms allow-popups"
      scrolling="no"
      tabIndex={-1}
      style={{ width: `${100 / uiScale}%`, height: `${height || 1}px`, transform: `scale(${uiScale})` }}
    />
  </div>
}

export function PlayerPreAd({ ad, onClose }) {
  const containerRef = useRef(null)
  const mediaRef = useRef(null)
  const hlsRef = useRef(null)
  const [left, setLeft] = useState(() => Math.max(0, Math.min(60, Number(ad?.skip) || 0)))
  const video = ad?.video ? resolveAsset(ad.video) : ''
  const link = internalHref(ad?.link)
  const canSkip = left <= 0

  useTrap(true, containerRef, () => { if (canSkip) onClose() })

  useEffect(() => {
    if (left <= 0) return undefined
    const timer = window.setTimeout(() => setLeft((value) => Math.max(0, value - 1)), 1000)
    return () => window.clearTimeout(timer)
  }, [left])

  useEffect(() => {
    if (!canSkip) return
    const timer = window.setTimeout(() => document.querySelector('[data-focus-key="player-ad-skip"]')?.focus({ preventScroll: true }), 30)
    return () => window.clearTimeout(timer)
  }, [canSkip])

  useEffect(() => {
    const el = mediaRef.current
    if (!el || !video) return undefined
    let cancelled = false
    const onError = () => { if (!cancelled) onClose() }
    if (isHls(video) && !el.canPlayType('application/vnd.apple.mpegurl')) {
      import('hls.js').then(({ default: Hls }) => {
        if (cancelled) return
        if (!Hls.isSupported()) { onClose(); return }
        const hls = new Hls()
        hlsRef.current = hls
        hls.loadSource(video)
        hls.attachMedia(el)
        hls.on(Hls.Events.MANIFEST_PARSED, () => el.play().catch(() => {}))
        hls.on(Hls.Events.ERROR, (event, info) => { if (info?.fatal) onError() })
      }).catch(onError)
    } else {
      el.src = video
      el.load()
    }
    return () => {
      cancelled = true
      if (hlsRef.current) { hlsRef.current.destroy(); hlsRef.current = null }
      el.pause()
      el.removeAttribute('src')
      el.load()
    }
  }, [video]) // eslint-disable-line react-hooks/exhaustive-deps

  if (!video) return null
  return createPortal(<div ref={containerRef} className="tv-player-ad" role="dialog" aria-modal="true" aria-label="播放前广告">
    <video ref={mediaRef} className="tv-player-ad__video" autoPlay muted playsInline onEnded={onClose} onError={onClose} />
    <div className="tv-player-ad__shade" />
    <div className="tv-player-ad__actions">
      {link ? <a className="btn btn-glass focusable" href={link} onClick={onClose} target={/^https?:/i.test(link) ? '_blank' : undefined} rel="noopener noreferrer" data-focus-key="player-ad-link">了解详情</a> : null}
      <button type="button" className="btn btn-primary focusable" disabled={!canSkip} onClick={onClose} data-focus-key="player-ad-skip">
        {canSkip ? '跳过广告' : `${left}s 后可跳过`}
      </button>
    </div>
  </div>, document.getElementById('modal-root') || document.body)
}

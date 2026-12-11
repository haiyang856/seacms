import { useEffect, useState } from 'react'
import { resolveAsset } from '../api/client'
import { CloseIcon } from './Icons'

const SPLASH_KEY = 'app_splash_at'
const DEFAULT_DURATION = 5
const DEFAULT_GAP_HOURS = 2

function readAllowed(gapMs) {
  if (gapMs <= 0) return true
  try {
    const last = Number(localStorage.getItem(SPLASH_KEY) || 0)
    return !last || Date.now() - last >= gapMs
  } catch (err) {
    return true
  }
}

export default function SplashAd({
  image,
  link,
  duration = DEFAULT_DURATION,
  gap = DEFAULT_GAP_HOURS,
  countdown = true,
  closable = true,
  onClose
}) {
  const total = Math.min(30, Math.max(1, parseInt(duration, 10) || DEFAULT_DURATION))
  const gapHours = Math.min(720, Math.max(0, Number(gap) || 0))
  const gapMs = gapHours * 60 * 60 * 1000
  const [allowed] = useState(() => readAllowed(gapMs))
  const [visible, setVisible] = useState(Boolean(image) && allowed)
  const [left, setLeft] = useState(total)

  useEffect(() => {
    if (!image || !allowed) return
    try {
      localStorage.setItem(SPLASH_KEY, String(Date.now()))
    } catch (err) {
      /* 忽略存储异常 */
    }
  }, [image, allowed])

  useEffect(() => {
    if (!visible) return undefined
    const timer = setTimeout(() => {
      if (left <= 1) {
        setVisible(false)
        if (onClose) onClose()
      } else {
        setLeft(left - 1)
      }
    }, 1000)
    return () => clearTimeout(timer)
  }, [left, visible, onClose])

  if (!visible || !image) return null

  const linkInfo = (() => {
    const value = (link || '').trim()
    if (/^(#|\/)/.test(value)) return { href: value, external: false }
    if (/^https?:\/\//i.test(value)) return { href: value, external: true }
    return null
  })()
  const close = () => {
    setVisible(false)
    if (onClose) onClose()
  }
  const content = (
    <img className="splash__img" src={resolveAsset(image)} alt="开屏广告" />
  )

  return (
    <div className="splash" role="dialog" aria-label="开屏广告">
      <img className="splash__bg" src={resolveAsset(image)} alt="" aria-hidden="true" />
      {linkInfo ? (
        <a
          className="splash__link"
          href={linkInfo.href}
          {...(linkInfo.external ? { target: '_blank', rel: 'noopener noreferrer' } : {})}
        >
          {content}
        </a>
      ) : (
        content
      )}
      {closable ? (
        <button type="button" className="splash__close" onClick={close} aria-label="关闭广告">
          {countdown ? <span className="splash__count">{left}s</span> : null}
          <CloseIcon size={14} />
        </button>
      ) : countdown ? (
        <span className="splash__count splash__count--solo">{left}s</span>
      ) : null}
    </div>
  )
}

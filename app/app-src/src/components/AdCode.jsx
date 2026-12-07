import { useEffect, useRef } from 'react'

const BASE_STYLE =
  '<style>html,body{margin:0;padding:0;background:transparent;overflow:hidden;}' +
  'img{max-width:100%;border:0;}a{text-decoration:none;}</style>'

export default function AdCode({ ad, position, onHeight }) {
  const frameRef = useRef(null)
  const code = (ad && ad.code) || ''

  useEffect(() => {
    const frame = frameRef.current
    if (!frame || !code) return undefined
    let observer = null

    const resize = () => {
      try {
        const doc = frame.contentDocument
        if (!doc) return
        const height = Math.max(
          doc.documentElement ? doc.documentElement.scrollHeight : 0,
          doc.body ? doc.body.scrollHeight : 0
        )
        if (height > 0) {
          frame.style.height = height + 'px'
          if (onHeight) onHeight(Math.round(frame.parentElement ? frame.parentElement.offsetHeight : height))
        }
      } catch (err) {
        /* 跨域广告无法读取高度时保持默认高度 */
      }
    }

    const onLoad = () => {
      resize()
      setTimeout(resize, 300)
      setTimeout(resize, 1200)
      try {
        if ('ResizeObserver' in window && frame.contentDocument && frame.contentDocument.body) {
          observer = new ResizeObserver(resize)
          observer.observe(frame.contentDocument.body)
        }
      } catch (err) {
        /* 忽略监听失败 */
      }
    }

    frame.addEventListener('load', onLoad)
    const timer = setTimeout(resize, 500)
    return () => {
      window.clearTimeout(timer)
      frame.removeEventListener('load', onLoad)
      if (observer) observer.disconnect()
      if (onHeight) onHeight(0)
    }
  }, [code, onHeight])

  if (!code) return null

  return (
    <div className={`app-ad app-ad--${position}`}>
      <iframe
        ref={frameRef}
        className="app-ad__frame"
        title="广告"
        srcDoc={BASE_STYLE + code}
        scrolling="no"
      />
    </div>
  )
}

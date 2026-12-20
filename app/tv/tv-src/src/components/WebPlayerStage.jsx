import { forwardRef, useEffect, useImperativeHandle, useRef, useState } from 'react'

const WebPlayerStage = forwardRef(function WebPlayerStage({ context, onParserReady, onNotice }, ref) {
  const frameRef = useRef(null)
  const [loaded, setLoaded] = useState(false)
  const hostUrl = context?.host_url || ''

  useEffect(() => {
    setLoaded(false)
  }, [hostUrl])

  useEffect(() => {
    const onMessage = (event) => {
      if (event.origin !== window.location.origin) return
      if (event.source !== frameRef.current?.contentWindow) return
      const data = event.data
      if (!data) return
      if (data.source === 'sea-template' && data.type === 'parser-ready' && data.slot) {
        onParserReady?.(data.slot)
      }
      if (data.source !== 'sea-player-host') return
      if (data.type === 'ready') setLoaded(true)
      if (data.type === 'parser-changed' && data.slot) onParserReady?.(data.slot)
      if (data.type === 'error') onNotice?.(data.message || '播放器加载异常')
    }
    window.addEventListener('message', onMessage)
    return () => window.removeEventListener('message', onMessage)
  }, [onNotice, onParserReady])

  const selectParser = (slot) => {
    if (!slot) return
    try {
      frameRef.current?.contentWindow?.postMessage({
        source: 'sea-app-player',
        type: 'parser-select',
        slot
      }, window.location.origin)
    } catch (error) {
      onNotice?.('暂时无法切换解析接口')
    }
  }

  const reload = () => {
    try {
      frameRef.current?.contentWindow?.postMessage({
        source: 'sea-app-player',
        type: 'reload'
      }, window.location.origin)
    } catch (error) {
      onNotice?.('请重新加载播放页')
    }
  }

  useImperativeHandle(ref, () => ({ selectParser, reload }), [selectParser, reload])

  return <div className="tv-web-player-stage">
    <iframe
      ref={frameRef}
      key={hostUrl}
      className={`tv-web-player-frame${loaded ? ' is-loaded' : ''}`}
      src={hostUrl}
      tabIndex={-1}
      title="网页播放器"
      allow="autoplay; fullscreen; encrypted-media; picture-in-picture"
      allowFullScreen
    />
    {!loaded ? <div className="tv-web-player-loading">正在加载播放器…</div> : null}
  </div>
})

export default WebPlayerStage

export function PlayerInfoStage({ context, qrDataUrl }) {
  const isCloud = context?.mode === 'cloud_info'
  return <div className="tv-player-info">
    <div className="tv-player-info__main">
      <span className="tv-player-info__eyebrow">{isCloud ? '网盘播放来源' : '网页播放来源'}</span>
      <h2>{isCloud ? '请使用网盘观看' : '请在浏览器中打开'}</h2>
      <p>{isCloud ? '复制以下地址和提取码，或使用手机扫码打开。TV 不会自动跳转离开播放页。' : '该来源需要在网页中打开，可使用手机扫码或复制地址。'}</p>
      {context?.link ? <div className="tv-player-info__link">{context.link}</div> : null}
      {isCloud && context?.password ? <div className="tv-player-info__password">提取码 <strong>{context.password}</strong></div> : null}
      {context?.link_valid === false ? <small>该地址不是标准 HTTP(S) 链接，请复制文本后查看。</small> : null}
    </div>
    {qrDataUrl ? <div className="tv-player-info__qr"><img src={qrDataUrl} alt="使用手机打开播放地址" /><span>手机扫码打开</span></div> : null}
  </div>
}

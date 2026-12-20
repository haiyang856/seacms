import { forwardRef, useEffect, useImperativeHandle, useRef, useState } from 'react'

export function selectedParser() {
  const slots = ['A', 'B', 'C', 'D', 'E']
  try {
    const index = Number(localStorage.getItem('jxnum'))
    if (Number.isInteger(index) && index >= 0 && index < slots.length) return slots[index]
  } catch (error) { /* 使用第一个可用接口 */ }
  return ''
}

const WebPlayerStage = forwardRef(function WebPlayerStage({ context, onRetry, onNotice, activeSlot, onActiveSlotChange }, ref) {
  const frameRef = useRef(null)
  const [loaded, setLoaded] = useState(false)
  const interfaces = Array.isArray(context?.parse_interfaces) ? context.parse_interfaces : []
  const hostUrl = context?.host_url || ''

  useEffect(() => {
    setLoaded(false)
    const remembered = selectedParser()
    onActiveSlotChange?.(interfaces.some((item) => item.slot === remembered) ? remembered : (interfaces[0]?.slot || ''))
  }, [hostUrl]) // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    const onMessage = (event) => {
      if (event.origin !== window.location.origin) return
      if (event.source !== frameRef.current?.contentWindow) return
      const data = event.data
      if (!data || data.source !== 'sea-player-host') return
      if (data.type === 'ready') setLoaded(true)
      if (data.type === 'parser-changed') {
        const slot = data.slot || ''
        onActiveSlotChange?.(slot)
        if (slot) {
          try { localStorage.setItem('jxnum', String('ABCDE'.indexOf(slot))) } catch (error) { /* 仅本次有效 */ }
        }
        const item = interfaces.find((one) => one.slot === slot)
        if (data.userInitiated !== false) onNotice?.(`已切换至${item?.name || `接口 ${slot}`}`)
      }
      if (data.type === 'error') onNotice?.(data.message || '播放器加载异常')
    }
    window.addEventListener('message', onMessage)
    return () => window.removeEventListener('message', onMessage)
  }, [interfaces, onNotice])

  const selectParser = (slot) => {
    if (!slot || slot === activeSlot) return
    try {
      frameRef.current?.contentWindow?.postMessage({ source: 'sea-app-player', type: 'parser-select', slot }, window.location.origin)
    } catch (error) {
      onNotice?.('暂时无法切换解析接口')
    }
  }

  const reload = () => {
    try {
      frameRef.current?.contentWindow?.postMessage({ source: 'sea-app-player', type: 'reload' }, window.location.origin)
    } catch (error) {
      onRetry?.()
    }
  }

  useImperativeHandle(ref, () => ({ selectParser, reload }), [activeSlot])

  if (!hostUrl) {
    return <div className="web-player-message"><p>播放地址尚未就绪，请重试。</p><button type="button" onClick={onRetry}>重新加载</button></div>
  }

  return <div className="web-player-stage">
    <iframe
      ref={frameRef}
      key={hostUrl}
      className={`web-player-frame${loaded ? ' is-loaded' : ''}`}
      src={hostUrl}
      title="网页播放器"
      allow="autoplay; fullscreen; encrypted-media; picture-in-picture"
      allowFullScreen
    />
    {!loaded ? <div className="web-player-loading">正在加载播放器…</div> : null}
  </div>
})

export default WebPlayerStage

export function PlayerInfoStage({ context, onCopy, onOpen }) {
  const isCloud = context?.mode === 'cloud_info'
  const link = String(context?.link || '')
  const valid = Boolean(context?.link_valid)
  return <div className="web-player-info">
    <span className="web-player-info__eyebrow">{isCloud ? '网盘播放来源' : '网页播放来源'}</span>
    <h3>{isCloud ? '已为你准备网盘地址' : '该来源需要在网页中打开'}</h3>
    <p>{isCloud ? '可复制地址和提取码，到网盘中打开观看。' : '为避免离开 App，这里不会自动跳转。你可以复制或在浏览器中打开。'}</p>
    {link ? <div className="web-player-info__link">{link}</div> : null}
    {isCloud && context?.password ? <div className="web-player-info__password"><span>提取码</span><strong>{context.password}</strong></div> : null}
    <div className="web-player-info__actions">
      {link ? <button type="button" className="is-primary" onClick={() => onCopy?.(link)}>复制地址</button> : null}
      {isCloud && context?.password ? <button type="button" onClick={() => onCopy?.(context.password, '提取码已复制')}>复制提取码</button> : null}
      {valid ? <button type="button" onClick={() => onOpen?.(link)}>在浏览器打开</button> : null}
    </div>
    {!valid && link ? <small>该地址不是标准 HTTP(S) 链接，仅支持复制查看。</small> : null}
  </div>
}

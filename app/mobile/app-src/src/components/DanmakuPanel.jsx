import { useEffect, useMemo, useState } from 'react'

function formatTime(value) {
  const seconds = Math.max(0, Math.round(Number(value) || 0))
  return `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`
}

// 发送和显示参数使用 ArtPlayer 弹幕插件原生界面；此面板只负责弹幕列表，入口位于播放器设置菜单的“弹幕互动”。
export default function DanmakuPanel({ engine, visible, onClose, onNotice }) {
  const [version, setVersion] = useState(0)
  const config = engine?.config
  const items = useMemo(() => (engine ? engine.itemsNear(60) : []), [engine, version, visible])

  useEffect(() => {
    if (!engine || !visible) return undefined
    const timer = setInterval(() => setVersion((v) => v + 1), 2000)
    return () => clearInterval(timer)
  }, [engine, visible])

  if (!visible || !engine) return null

  const close = () => onClose?.()

  const jump = (time) => {
    if (engine.video) engine.video.currentTime = time
    close()
  }

  const copy = async (value) => {
    try { await navigator.clipboard.writeText(value); onNotice?.('已复制') } catch (e) { onNotice?.(value) }
  }

  const report = (item) => {
    close()
    window.setTimeout(() => {
      if (typeof engine.reportItem === 'function') engine.reportItem(item)
    }, 260)
  }

  return (
    <div className="sea-dm-mobile-mask" onClick={(event) => { if (event.target === event.currentTarget) close() }}>
      <section className="sea-dm-mobile-panel" role="dialog" aria-label="弹幕互动">
        <div className="sea-dm-mobile-handle" />
        <header className="sea-dm-mobile-head"><strong>弹幕互动</strong><button type="button" onClick={close} aria-label="关闭">×</button></header>
        <div className="sea-dm-mobile-body">
          <div className="sea-dm-mobile-list">
            {items.length ? items.map((item) => <div className="sea-dm-mobile-row" key={item.cid}>
              <button type="button" className="sea-dm-mobile-jump" onClick={() => jump(item.time)}>{formatTime(item.time)}</button>
              <p>{item.text}<small>{item.user}</small></p>
              <div>
                <button type="button" onClick={() => jump(item.time)}>跳到此处</button>
                <button type="button" onClick={() => copy(item.text)}>复制</button>
                {config?.gid > 1 || config?.logged_in ? <button type="button" onClick={() => report(item)}>举报</button> : null}
              </div>
            </div>) : <div className="sea-dm-mobile-empty">当前时间附近还没有弹幕</div>}
          </div>
        </div>
      </section>
    </div>
  )
}

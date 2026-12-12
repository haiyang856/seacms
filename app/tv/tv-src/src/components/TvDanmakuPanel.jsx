import { useEffect, useMemo, useState } from 'react'

function fmt(value) {
  const n = Math.max(0, Math.round(Number(value) || 0))
  return `${String(Math.floor(n / 60)).padStart(2, '0')}:${String(n % 60).padStart(2, '0')}`
}

export default function TvDanmakuPanel({ engine, visible, onClose, onToast, onScan }) {
  const [tab, setTab] = useState('quick')
  const [version, setVersion] = useState(0)
  const items = useMemo(() => engine ? engine.itemsNear(60) : [], [engine, version, tab])
  const [settings, setSettings] = useState(engine?.prefs?.settings || {})

  useEffect(() => {
    if (!visible || !engine) return undefined
    const timer = setInterval(() => setVersion((v) => v + 1), 2500)
    setSettings({ ...engine.prefs.settings })
    requestAnimationFrame(() => document.querySelector('[data-dm-focus]')?.focus())
    return () => clearInterval(timer)
  }, [visible, engine])

  useEffect(() => {
    if (!visible) return undefined
    const onKey = (event) => {
      if (event.key === 'Escape' || event.key === 'Backspace' || ['GoBack', 'BrowserBack', 'MediaBack'].includes(event.key)) {
        event.preventDefault(); event.stopPropagation(); onClose?.()
      }
      if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) {
        event.preventDefault(); event.stopPropagation()
        const nodes = Array.from(document.querySelectorAll('.tv-danmaku-drawer .focusable'))
        const current = document.activeElement
        let index = nodes.indexOf(current)
        if (index < 0) index = 0
        const delta = event.key === 'ArrowDown' || event.key === 'ArrowRight' ? 1 : -1
        index = (index + delta + nodes.length) % nodes.length
        nodes[index]?.focus()
      }
    }
    document.addEventListener('keydown', onKey, true)
    return () => document.removeEventListener('keydown', onKey, true)
  }, [visible, onClose])

  if (!visible || !engine) return null

  const sendPhrase = async (text) => {
    try {
      await engine.send({ text, mode: 'right', color: '#FFFFFF', size: 'normal' })
      onToast?.('弹幕已提交')
      setVersion((v) => v + 1)
    } catch (err) { onToast?.(err.message || '发送失败') }
  }
  const set = (key, value) => {
    engine.prefs.settings[key] = value
    setSettings({ ...engine.prefs.settings })
    engine.saveLocalPrefs()
  }
  const report = async (cid) => {
    try { await engine.report(cid, '广告诈骗'); onToast?.('举报成功') } catch (err) { onToast?.(err.message) }
  }

  return <div className="tv-dm-backdrop">
    <aside className="tv-danmaku-drawer" role="dialog" aria-label="弹幕面板">
      <header><h2>弹幕 · 当前集</h2><button className="focusable" data-dm-focus onClick={onClose}>关闭</button></header>
      <nav>{[['quick', '快捷发送'], ['list', '弹幕列表'], ['settings', '显示设置'], ['scan', '扫码输入']].map(([key, label]) => <button key={key} className={`focusable ${tab === key ? 'selected' : ''}`} onClick={() => setTab(key)}>{label}</button>)}</nav>
      <div className="tv-dm-body">
        {tab === 'quick' ? <><p className="tv-dm-hint">{engine.config?.can_send ? '选择快捷短语发送到当前播放时间' : '当前账号或游客身份不能发送，仍可浏览'}</p><div className="tv-dm-quick-grid">{(engine.config?.quick_phrases || []).map((phrase) => <button key={phrase} className="focusable" onClick={() => sendPhrase(phrase)}>{phrase}</button>)}</div></> : null}
        {tab === 'list' ? <div className="tv-dm-list">{items.length ? items.map((item) => <div className="tv-dm-row" key={item.cid}><button className="focusable" onClick={() => { if (engine.video) engine.video.currentTime = item.time; onClose?.() }}><time>{fmt(item.time)}</time><span>{item.text}</span><small>{item.user}</small></button>{engine.options.uid > 0 ? <button className="focusable" onClick={() => report(item.cid)}>举报</button> : null}</div>) : <p className="tv-dm-hint">当前时间附近暂无弹幕</p>}</div> : null}
        {tab === 'settings' ? <div className="tv-dm-settings">
          <label>透明度<input type="range" min=".25" max="1" step=".25" value={settings.opacity || .9} onChange={(e) => set('opacity', Number(e.target.value))} /></label>
          <label>字号<input type="range" min=".75" max="1.5" step=".25" value={settings.font_scale || 1} onChange={(e) => set('font_scale', Number(e.target.value))} /></label>
          <label>区域<input type="range" min=".25" max="1" step=".25" value={settings.area || .75} onChange={(e) => set('area', Number(e.target.value))} /></label>
          <label>速度<input type="range" min=".5" max="2" step=".25" value={settings.speed || 1} onChange={(e) => set('speed', Number(e.target.value))} /></label>
          <button className="focusable" onClick={() => { engine.prefs.blocked_words = []; engine.prefs.blocked_users = []; engine.saveLocalPrefs(); onToast?.('屏蔽列表已清空') }}>清空屏蔽列表</button>
        </div> : null}
        {tab === 'scan' ? <div className="tv-dm-scan"><p>使用手机扫码输入完整弹幕。扫码只中继文字，发送身份仍是当前 TV 登录会员。</p><button className="focusable" onClick={onScan}>生成扫码二维码</button></div> : null}
      </div>
    </aside>
  </div>
}

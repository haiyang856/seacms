import { useEffect, useMemo, useRef, useState } from 'react'

function formatTime(value) {
  const seconds = Math.max(0, Math.round(Number(value) || 0))
  return `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`
}

export default function DanmakuPanel({ engine, visible, onClose, onNotice, onLogin, canFullPlay }) {
  const [tab, setTab] = useState('send')
  const [text, setText] = useState('')
  const [mode, setMode] = useState('right')
  const [size, setSize] = useState('normal')
  const [color, setColor] = useState('#FFFFFF')
  const [sending, setSending] = useState(false)
  const [version, setVersion] = useState(0)
  const [settings, setSettings] = useState({ opacity: 0.9, font_scale: 1, area: 0.75, speed: 1, density: 'standard' })
  const touchStart = useRef(null)
  const config = engine?.config
  const items = useMemo(() => (engine ? engine.itemsNear(60) : []), [engine, version, tab, visible])

  useEffect(() => {
    if (!engine) return undefined
    const timer = setInterval(() => setVersion((v) => v + 1), 2000)
    if (engine.prefs?.settings) setSettings({ ...engine.prefs.settings })
    return () => clearInterval(timer)
  }, [engine, visible])

  if (!visible || !engine) return null

  const updateSetting = (key, value) => {
    engine.prefs.settings[key] = value
    setSettings({ ...engine.prefs.settings })
    engine.saveLocalPrefs()
  }

  const send = async () => {
    const value = text.trim()
    if (!value || sending) return
    if (!canFullPlay) {
      onNotice?.('购买或解锁本集后才能发送弹幕')
      return
    }
    setSending(true)
    try {
      const result = await engine.send({ text: value, mode, size, color })
      setText('')
      onNotice?.(result.result === 'pending' ? '已提交审核，通过后展示' : '弹幕已发送')
      setVersion((v) => v + 1)
    } catch (err) {
      if (err?.code === 2001) onLogin?.()
      onNotice?.(err?.message || '发送失败')
    } finally {
      setSending(false)
    }
  }

  const report = async (cid) => {
    const reason = window.prompt('举报原因：违法违禁/色情低俗/广告诈骗/人身攻击/侵犯隐私/剧透/引战/恶意刷屏', '广告诈骗')
    if (!reason) return
    try {
      await engine.report(cid, reason)
      onNotice?.('举报成功')
    } catch (err) {
      onNotice?.(err?.message || '举报失败')
    }
  }

  const copy = async (value) => {
    try { await navigator.clipboard.writeText(value); onNotice?.('已复制') } catch (e) { onNotice?.(value) }
  }

  const blockWord = (value) => {
    const word = window.prompt('屏蔽关键词', String(value).slice(0, 20))
    if (!word) return
    engine.prefs.blocked_words = Array.from(new Set([...(engine.prefs.blocked_words || []), word]))
    engine.saveLocalPrefs()
    engine.seek()
    onNotice?.('已屏蔽包含该关键词的弹幕')
  }

  const blockUser = (user) => {
    if (!user || user === '游客') return
    engine.prefs.blocked_users = Array.from(new Set([...(engine.prefs.blocked_users || []), user]))
    engine.saveLocalPrefs()
    engine.seek()
    onNotice?.(`已屏蔽用户 ${user}`)
  }

  return (
    <div className="sea-dm-mobile-mask" onTouchStart={(e) => { touchStart.current = e.touches[0]?.clientY }} onTouchEnd={(e) => {
      const start = touchStart.current
      const end = e.changedTouches[0]?.clientY
      if (start && end - start > 80 && e.target === e.currentTarget) onClose?.()
    }}>
      <section className="sea-dm-mobile-panel" role="dialog" aria-label="弹幕面板">
        <div className="sea-dm-mobile-handle" />
        <header className="sea-dm-mobile-head"><strong>弹幕</strong><button type="button" onClick={onClose}>×</button></header>
        <nav className="sea-dm-mobile-tabs">
          <button className={tab === 'send' ? 'on' : ''} onClick={() => setTab('send')}>发送</button>
          <button className={tab === 'list' ? 'on' : ''} onClick={() => setTab('list')}>当前列表</button>
          <button className={tab === 'settings' ? 'on' : ''} onClick={() => setTab('settings')}>设置</button>
        </nav>
        <div className="sea-dm-mobile-body">
          {tab === 'send' ? <>
            {!config?.can_send ? <div className="sea-dm-mobile-tip">当前账号或游客身份不能发送，仍可浏览弹幕。</div> : null}
            {!canFullPlay ? <div className="sea-dm-mobile-tip">本集仅试看、未购买或尚未解锁密码，完整播放后才能发送。</div> : null}
            <textarea value={text} maxLength={config?.max_length || 50} onChange={(e) => setText(e.target.value)} placeholder="发个弹幕，见证当下…" />
            <div className="sea-dm-mobile-count">{text.length}/{config?.max_length || 50}</div>
            <div className="sea-dm-mobile-colors">{(config?.colors || ['#fff']).map((item) => <button key={item} type="button" aria-label={item} className={color === item ? 'on' : ''} style={{ background: item }} onClick={() => setColor(item)} />)}</div>
            <div className="sea-dm-mobile-seg">{[['right', '滚动'], ['top', '顶部'], ['bottom', '底部']].map(([value, label]) => <button key={value} className={mode === value ? 'on' : ''} onClick={() => setMode(value)}>{label}</button>)}</div>
            <div className="sea-dm-mobile-seg">{[['small', '小'], ['normal', '标准'], ['large', '大']].map(([value, label]) => <button key={value} className={size === value ? 'on' : ''} onClick={() => setSize(value)}>{label}</button>)}</div>
            <div className="sea-dm-mobile-quick">{(config?.quick_phrases || []).map((phrase) => <button key={phrase} onClick={() => setText(phrase)}>{phrase}</button>)}</div>
          </> : null}
          {tab === 'list' ? <div className="sea-dm-mobile-list">
            {items.length ? items.map((item) => <div className="sea-dm-mobile-row" key={item.cid}>
              <button className="sea-dm-mobile-jump" onClick={() => { if (engine.video) engine.video.currentTime = item.time; onClose?.() }}>{formatTime(item.time)}</button>
              <p>{item.text}<small>{item.user}</small></p>
              <div><button onClick={() => copy(item.text)}>复制</button><button onClick={() => blockWord(item.text)}>屏蔽词</button>{item.user !== '游客' ? <button onClick={() => blockUser(item.user)}>屏蔽用户</button> : null}{config?.gid > 1 ? <button onClick={() => report(item.cid)}>举报</button> : null}</div>
            </div>) : <div className="sea-dm-mobile-empty">当前时间附近还没有弹幕</div>}
          </div> : null}
          {tab === 'settings' ? <div className="sea-dm-mobile-settings">
            <label>透明度<input type="range" min=".25" max="1" step=".25" value={settings.opacity} onChange={(e) => updateSetting('opacity', Number(e.target.value))} /></label>
            <label>字号<input type="range" min=".75" max="1.5" step=".25" value={settings.font_scale} onChange={(e) => updateSetting('font_scale', Number(e.target.value))} /></label>
            <label>显示区域<input type="range" min=".25" max="1" step=".25" value={settings.area} onChange={(e) => updateSetting('area', Number(e.target.value))} /></label>
            <label>速度<input type="range" min=".5" max="2" step=".25" value={settings.speed} onChange={(e) => updateSetting('speed', Number(e.target.value))} /></label>
            <button onClick={() => { engine.prefs.blocked_words = []; engine.prefs.blocked_users = []; engine.saveLocalPrefs(); onNotice?.('屏蔽列表已清空') }}>清空屏蔽词和用户</button>
          </div> : null}
        </div>
        {tab === 'send' ? <footer className="sea-dm-mobile-send"><button disabled={sending || !text.trim()} onClick={send}>{sending ? '发送中…' : '发送'}</button></footer> : null}
      </section>
    </div>
  )
}

import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useApp } from '../context/AppContext'
import { focusByKey, isVisible, moveFocus, revealFocusedElement } from '../utils/focus'
import Icon from './Icon'
import TvTextComposer, { clampText } from './TvTextComposer'
import { COMMENT_REASONS } from './TvCommentsDrawer'

const BACK_KEYS = ['Escape', 'GoBack', 'BrowserBack', 'MediaBack']
const MENU_KEYS = ['ContextMenu', 'Menu', 'MediaMenu', 'TopMenu']
const DM_SPEEDS = [
  { name: '极慢', value: 10 },
  { name: '较慢', value: 7.5 },
  { name: '适中', value: 5 },
  { name: '较快', value: 2.5 },
  { name: '极快', value: 1 }
]
const DM_MARGINS = [
  { name: '1/4 屏', value: [10, '75%'] },
  { name: '半屏', value: [10, '50%'] },
  { name: '3/4 屏', value: [10, '25%'] },
  { name: '满屏', value: [10, 10] }
]
const DM_MODES = [[0, '滚动'], [1, '顶部'], [2, '底部']]
const SEND_MODES = [
  { value: 'right', label: '滚动', hint: '从右向左', icon: 'dmScroll' },
  { value: 'top', label: '顶部', hint: '固定在上方', icon: 'dmTop' },
  { value: 'bottom', label: '底部', hint: '固定在下方', icon: 'dmBottom' }
]
const FALLBACK_COLORS = ['#FFFFFF', '#FE0302', '#FF7204', '#FFD302', '#00CD00', '#00A1D6']
const COLOR_NAMES = { '#FFFFFF': '白色', '#FE0302': '红色', '#FF7204': '橙色', '#FFD302': '黄色', '#00CD00': '绿色', '#00A1D6': '蓝色' }

function isLightColor(color) {
  const hex = String(color || '').replace('#', '')
  if (!/^[0-9a-f]{6}$/i.test(hex)) return false
  const channels = [0, 2, 4].map((start) => parseInt(hex.slice(start, start + 2), 16) / 255)
  const linear = channels.map((value) => value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4)
  return 0.2126 * linear[0] + 0.7152 * linear[1] + 0.0722 * linear[2] > 0.42
}

function fmt(value) {
  const n = Math.max(0, Math.round(Number(value) || 0))
  return `${String(Math.floor(n / 60)).padStart(2, '0')}:${String(n % 60).padStart(2, '0')}`
}

function danmakuPlugin(engine) {
  try {
    return engine?.plugin?.() || engine?.player?.plugins?.artplayerPluginDanmuku || null
  } catch (error) {
    return null
  }
}

function nearestSpeedIndex(speed) {
  const value = Number(speed) || 5
  let index = 2
  let distance = Infinity
  DM_SPEEDS.forEach((item, candidate) => {
    const diff = Math.abs(item.value - value)
    if (diff < distance) { distance = diff; index = candidate }
  })
  return index
}

function marginIndex(margin) {
  if (!Array.isArray(margin)) return 2
  const index = DM_MARGINS.findIndex((item) => item.value[0] === margin[0] && String(item.value[1]) === String(margin[1]))
  return index >= 0 ? index : 2
}

export default function TvDanmakuPanel({ engine, visible, onClose, onToast, onScan }) {
  const { member } = useApp()
  const navigate = useNavigate()
  const drawerRef = useRef(null)
  const actionLayerRef = useRef(null)
  const reportRef = useRef(null)
  const returnFocusKeyRef = useRef('')
  const sendReturnTabRef = useRef('settings')
  const [tab, setTab] = useState('settings')
  const [actionItem, setActionItem] = useState(null)
  const [reportTarget, setReportTarget] = useState(null)
  const [reportReason, setReportReason] = useState(COMMENT_REASONS[0])
  const [reportBusy, setReportBusy] = useState(false)
  const [reportError, setReportError] = useState('')
  const [version, setVersion] = useState(0)
  const [text, setText] = useState('')
  const [sendMode, setSendMode] = useState('right')
  const [sendColor, setSendColor] = useState('#FFFFFF')
  const [sending, setSending] = useState(false)
  const [sendError, setSendError] = useState('')
  const [sendNotice, setSendNotice] = useState('')
  const items = useMemo(() => engine ? engine.itemsNear(60) : [], [engine, version, tab])
  const [pluginVersion, setPluginState] = useState(0)

  const syncPluginState = useCallback(() => setPluginState((value) => value + 1), [])

  useEffect(() => {
    if (!visible) return
    const returningFromScan = window.sessionStorage.getItem('sea-dm-return-scan') === '1'
    if (!returningFromScan) setTab('settings')
  }, [visible])

  useEffect(() => {
    if (!visible || !engine) return undefined
    syncPluginState()
    setSendError('')
    const restoreScanFocus = window.sessionStorage.getItem('sea-dm-return-scan') === '1'
    if (restoreScanFocus) window.sessionStorage.removeItem('sea-dm-return-scan')
    let attempts = 0
    let timer = 0
    const focusInitial = () => {
      attempts += 1
      const root = drawerRef.current
      const target = (tab === 'send' ? root?.querySelector('[data-focus-key="tv-dm-scan"]') : null)
        || (restoreScanFocus ? root?.querySelector('[data-focus-key="tv-dm-scan"]') : null)
        || (tab !== 'send' ? root?.querySelector('[data-focus-key="tv-dm-open-send"]') : null)
        || root?.querySelector('nav button.selected')
        || root?.querySelector('button:not([disabled])')
      if (target && isVisible(target)) target.focus({ preventScroll: true })
      else if (attempts < 10) timer = window.setTimeout(focusInitial, 50)
    }
    timer = window.setTimeout(focusInitial, 30)
    return () => window.clearTimeout(timer)
  }, [visible, engine, syncPluginState])

  useEffect(() => {
    const player = engine?.player
    if (!visible || !player) return undefined
    player.on('artplayerPluginDanmuku:config', syncPluginState)
    player.on('artplayerPluginDanmuku:show', syncPluginState)
    player.on('artplayerPluginDanmuku:hide', syncPluginState)
    return () => {
      player.off?.('artplayerPluginDanmuku:config', syncPluginState)
      player.off?.('artplayerPluginDanmuku:show', syncPluginState)
      player.off?.('artplayerPluginDanmuku:hide', syncPluginState)
    }
  }, [engine, visible, syncPluginState])

  useEffect(() => {
    if (!visible || !engine?.player) return
    const plugin = danmakuPlugin(engine)
    const root = engine.player.template?.$player
    if (!plugin?.option || !root?.dataset) return
    const option = plugin.option
    const modes = Array.isArray(option.modes) ? option.modes.map(Number) : [0, 1, 2]
    root.dataset.danmukuVisible = String(option.visible !== false)
    root.dataset.danmukuMode0 = String(modes.includes(0))
    root.dataset.danmukuMode1 = String(modes.includes(1))
    root.dataset.danmukuMode2 = String(modes.includes(2))
    root.dataset.danmukuAntiOverlap = String(option.antiOverlap !== false)
    root.dataset.danmukuSyncVideo = String(Boolean(option.synchronousPlayback))
  }, [engine, visible, pluginVersion])

  useEffect(() => {
    if (!visible || !engine) return undefined
    const refreshAfterSeek = () => setVersion((value) => value + 1)
    engine.video?.addEventListener?.('seeked', refreshAfterSeek)
    return () => engine.video?.removeEventListener?.('seeked', refreshAfterSeek)
  }, [visible, engine])

  useEffect(() => {
    // 浏览列表时冻结“当前时间附近”的结果，避免播放进度推进导致焦点行被卸载。
    if (!visible || !engine || tab === 'list') return undefined
    const timer = setInterval(() => setVersion((v) => v + 1), 2500)
    return () => clearInterval(timer)
  }, [visible, engine, tab])

  const closeAction = useCallback(() => {
    const key = returnFocusKeyRef.current
    returnFocusKeyRef.current = ''
    setActionItem(null)
    if (key) requestAnimationFrame(() => focusByKey(key))
  }, [])

  const closeReport = useCallback(() => {
    const key = returnFocusKeyRef.current
    returnFocusKeyRef.current = ''
    setReportTarget(null)
    setReportError('')
    if (key) requestAnimationFrame(() => focusByKey(key))
  }, [])

  const close = useCallback(() => {
    if (reportTarget) { closeReport(); return }
    if (actionItem) { closeAction(); return }
    if (tab === 'send') {
      const target = sendReturnTabRef.current === 'list' ? 'list' : 'settings'
      setTab(target)
      window.setTimeout(() => focusByKey(`tv-dm-tab-${target}`), 80)
      return
    }
    onClose?.()
  }, [actionItem, closeAction, closeReport, onClose, reportTarget, tab])

  const openItemActions = (item, trigger) => {
    returnFocusKeyRef.current = trigger?.dataset?.focusKey || `tv-dm-item-${item.cid}`
    setActionItem(item)
  }

  const seekToItem = (item) => {
    if (engine?.video) engine.video.currentTime = Number(item.time) || 0
    setActionItem(null)
    onToast?.(`已跳转到 ${fmt(item.time)}`)
    onClose?.()
  }

  const openReport = (item) => {
    setActionItem(null)
    setReportTarget(item)
    setReportReason(COMMENT_REASONS[0])
    setReportError('')
  }

  const submitReport = async (event) => {
    event?.preventDefault()
    if (!reportTarget || reportBusy) return
    if (!member) {
      setReportError('请先登录后再举报')
      return
    }
    setReportBusy(true)
    setReportError('')
    try {
      await engine.report(reportTarget.cid, reportReason)
      onToast?.('举报成功，感谢你的反馈')
      closeReport()
    } catch (err) {
      setReportError(err?.message || '举报失败，请稍后重试')
    } finally {
      setReportBusy(false)
    }
  }

  const goLogin = () => {
    onClose?.()
    navigate('/mine')
  }

  useEffect(() => {
    if (!actionItem) return undefined
    const frame = requestAnimationFrame(() => {
      actionLayerRef.current?.querySelector('button')?.focus({ preventScroll: true })
    })
    return () => cancelAnimationFrame(frame)
  }, [actionItem])

  useEffect(() => {
    if (!reportTarget) return undefined
    const frame = requestAnimationFrame(() => {
      const target = reportRef.current?.querySelector('[data-report-reason], button:not([disabled])')
      target?.focus({ preventScroll: true })
    })
    return () => cancelAnimationFrame(frame)
  }, [reportTarget])

  useEffect(() => {
    if (!visible) return undefined
    const onKey = (event) => {
      if (BACK_KEYS.includes(event.key) || (event.key === 'Backspace' && !['INPUT', 'TEXTAREA'].includes(event.target?.tagName))) {
        event.preventDefault()
        event.stopPropagation()
        if (!event.repeat) close()
        return
      }
      if (event.key === 'Tab') {
        const root = reportTarget ? reportRef.current : actionItem ? actionLayerRef.current : drawerRef.current
        const nodes = Array.from(root?.querySelectorAll('button:not([disabled]),input,textarea,select') || []).filter(isVisible)
        if (!nodes.length) return
        const first = nodes[0]
        const last = nodes[nodes.length - 1]
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus() }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus() }
        return
      }
      if (MENU_KEYS.includes(event.key) && tab === 'list' && !actionItem && !reportTarget) {
        const focused = document.activeElement?.closest?.('.tv-dm-item')
        const cid = Number(focused?.dataset?.focusKey?.replace('tv-dm-item-', ''))
        const item = items.find((entry) => Number(entry.cid) === cid)
        if (item) {
          event.preventDefault()
          event.stopPropagation()
          openItemActions(item, document.activeElement)
          return
        }
      }
      if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) {
        const isTextArea = event.target?.tagName === 'TEXTAREA'
        const isRange = event.target?.type === 'range'
        const direction = event.key.replace('Arrow', '').toLowerCase()
        const vertical = direction === 'up' || direction === 'down'
        if (isRange && !vertical) {
          // 方向键由原生 range 处理并触发 onChange；阻止播放器快捷键即可。
          event.stopPropagation()
          window.setTimeout(syncPluginState, 0)
          return
        }
        if (['INPUT', 'TEXTAREA', 'SELECT'].includes(event.target?.tagName) && !(isTextArea && vertical) && !(isRange && vertical)) {
          event.stopPropagation()
          return
        }
        event.preventDefault()
        event.stopPropagation()
        if (vertical && direction === 'down' && document.activeElement?.matches?.('.tv-danmaku-drawer nav button')) {
          const first = drawerRef.current?.querySelector('.tv-dm-body button:not([disabled]), .tv-dm-body textarea, .tv-dm-body input')
          if (first && isVisible(first)) {
            first.focus({ preventScroll: true })
            revealFocusedElement(first)
            return
          }
        }
        // 输入框向上回到扫码入口，向下依次进入弹幕类型、颜色和发送操作。
        if (vertical && direction === 'up' && document.activeElement?.classList?.contains('tv-text-input')) {
          const firstAction = drawerRef.current?.querySelector('[data-focus-key="tv-dm-scan"], .tv-dm-send-options button:not([disabled]), .tv-composer-actions button:not([disabled])')
          if (firstAction && isVisible(firstAction)) {
            firstAction.focus({ preventScroll: true })
            revealFocusedElement(firstAction)
            return
          }
        }
        if (vertical && tab === 'list' && !actionItem && !reportTarget) {
          const cards = Array.from(drawerRef.current?.querySelectorAll('.tv-dm-item') || []).filter(isVisible)
          if (cards.length) {
            const current = cards.indexOf(document.activeElement)
            const nextIndex = direction === 'down' ? current + 1 : current - 1
            // 首条再按上、末条再按下时不拦截，交给二维导航回到标签栏。
            if (current >= 0 && nextIndex >= 0 && nextIndex < cards.length) {
              cards[nextIndex].focus({ preventScroll: true })
              revealFocusedElement(cards[nextIndex])
              return
            }
          }
        }
        // 显示设置按二维位置移动焦点，避免上下键在同一行按钮间横跳。
        const wasInBody = Boolean(document.activeElement?.closest?.('.tv-dm-body'))
        const activeBeforeMove = document.activeElement
        moveFocus(direction, reportTarget ? reportRef.current : actionItem ? actionLayerRef.current : drawerRef.current)
        if (document.activeElement === activeBeforeMove && tab === 'send' && !actionItem && !reportTarget) {
          const scope = drawerRef.current?.querySelector('.tv-dm-send')
          const controls = Array.from(scope?.querySelectorAll('button:not([disabled]), textarea, input, select') || []).filter(isVisible)
          const index = controls.indexOf(activeBeforeMove)
          const delta = direction === 'down' || direction === 'right' ? 1 : -1
          const next = controls[(index + delta + controls.length) % controls.length]
          if (next) {
            next.focus({ preventScroll: true })
            revealFocusedElement(next)
          }
        }
        if (vertical && direction === 'up' && wasInBody && !actionItem && !reportTarget) {
          const focused = document.activeElement
          const selectedTab = drawerRef.current?.querySelector('nav button.selected')
          if (focused?.closest?.('.tv-danmaku-drawer nav') && selectedTab && isVisible(selectedTab)) {
            selectedTab.focus({ preventScroll: true })
            revealFocusedElement(selectedTab)
          }
        }
      }
      if (event.key !== 'Enter') event.stopPropagation()
    }
    document.addEventListener('keydown', onKey, true)
    return () => document.removeEventListener('keydown', onKey, true)
  }, [visible, close, syncPluginState, tab, actionItem, items, reportTarget])

  if (!visible || !engine) return null

  const configuredColors = Array.isArray(engine.config?.colors) && engine.config.colors.length
    ? engine.config.colors
    : FALLBACK_COLORS
  const sendColors = [...new Set(configuredColors.map((color) => String(color || '').toUpperCase()).filter((color) => /^#[0-9A-F]{6}$/.test(color)))]
  if (!sendColors.length) sendColors.push('#FFFFFF')
  const configuredModes = Array.isArray(engine.config?.modes) && engine.config.modes.length
    ? engine.config.modes
    : ['right', 'top', 'bottom']
  const sendModeOptions = SEND_MODES.filter((item) => configuredModes.includes(item.value))
  if (!sendModeOptions.length) sendModeOptions.push(SEND_MODES[0])
  const activeSendMode = sendModeOptions.some((item) => item.value === sendMode) ? sendMode : sendModeOptions[0].value
  const activeSendColor = sendColors.includes(sendColor) ? sendColor : sendColors[0]
  const activeColorName = COLOR_NAMES[activeSendColor] || activeSendColor

  const sendText = async (value) => {
    if (sending) return
    const message = String(value || '').trim()
    if (!message) { setSendError('请输入弹幕内容'); return }
    setSending(true)
    setSendError('')
    try {
      const result = await engine.send({ text: message, mode: activeSendMode, color: activeSendColor, size: 'normal' })
      const notice = '弹幕发送成功'
      setSendNotice(notice)
      setText('')
      setVersion((v) => v + 1)
      onToast?.(notice)
    } catch (err) {
      const messageText = err?.message || '发送失败，请稍后重试'
      setSendError(messageText)
      onToast?.(messageText)
    } finally {
      setSending(false)
    }
  }
  const plugin = danmakuPlugin(engine)
  const option = plugin?.option || {}
  const showDanmaku = option.visible !== false
  const opacityValue = Number(option.opacity)
  const opacityPercent = Math.round((Number.isFinite(opacityValue) ? opacityValue : 0.9) * 100)
  const fontSize = Math.round(Number(option.fontSize) || 30)
  const speedIndex = nearestSpeedIndex(option.speed)
  const areaIndex = marginIndex(option.margin)
  const activeModes = Array.isArray(option.modes) ? option.modes.map(Number) : [0, 1, 2]
  const antiOverlap = option.antiOverlap !== false
  const syncVideo = Boolean(option.synchronousPlayback)
  const updatePlugin = (patch) => {
    if (!plugin) return
    plugin.config(patch)
    syncPluginState()
  }
  const toggleMode = (mode) => {
    const next = activeModes.includes(mode) ? activeModes.filter((item) => item !== mode) : [...activeModes, mode].sort()
    updatePlugin({ modes: next })
  }
  const openSend = () => {
    if (tab === 'settings' || tab === 'list') sendReturnTabRef.current = tab
    setTab('send')
    window.setTimeout(() => focusByKey('tv-dm-scan'), 80)
  }

  return <div className="tv-dm-backdrop">
    <aside ref={drawerRef} className="tv-danmaku-drawer" role="dialog" aria-modal="true" aria-label="弹幕面板">
      <header className="tv-dm-head">
        <div><span className="eyebrow">DANMAKU</span><h2>弹幕 · 当前集</h2></div>
        {engine.config?.enabled === false || tab === 'send' ? null : <button className="btn btn-primary focusable tv-dm-head-action" type="button" data-comment-autofocus onClick={openSend} data-focus-key="tv-dm-open-send"><Icon name="dmScroll" size={18} />发布弹幕</button>}
      </header>
      {engine.config?.enabled === false || tab === 'send' ? null : <nav>{[['settings', '弹幕设置'], ['list', '弹幕列表']].map(([key, label]) => <button type="button" key={key} className={`focusable ${tab === key ? 'selected' : ''}`} onClick={() => setTab(key)} data-focus-key={`tv-dm-tab-${key}`}>{label}</button>)}</nav>}
      <div className="tv-dm-body">
        {tab === 'send' ? <div className="tv-dm-send">
          {engine.config?.enabled === false ? <div className="tv-comment-state"><Icon name="info" size={34} /><h3>弹幕功能已关闭</h3><p>本站当前不加载、不显示也不接受弹幕，你仍可调整其他播放设置。</p></div> : <>
            <p className="tv-dm-hint">文字将发送到当前播放时间，最多 120 个字符。</p>
            <TvTextComposer
              id="tv-danmaku-input"
              value={text}
              onChange={(value) => setText(clampText(value, 120))}
              onSubmit={sendText}
              onScan={onScan}
              maxLength={120}
              minLength={1}
              rows={3}
              busy={sending}
              submitLabel="发送弹幕"
              busyLabel="发送中…"
              placeholder="输入弹幕内容"
              focusPrefix="tv-dm"
              autoFocus={false}
              showKeyboard={false}
              error={sendError}
              notice={sendNotice}
              beforeActions={<div className="tv-dm-send-options">
                <fieldset className="tv-dm-option-group">
                  <legend><span>弹幕类型</span><small>{SEND_MODES.find((item) => item.value === activeSendMode)?.hint}</small></legend>
                  <div className="tv-dm-type-grid" style={{ gridTemplateColumns: `repeat(${sendModeOptions.length}, minmax(0, 1fr))` }}>
                    {sendModeOptions.map((item) => <button
                      type="button"
                      key={item.value}
                      className={`tv-dm-type-choice focusable${activeSendMode === item.value ? ' is-selected' : ''}`}
                      aria-pressed={activeSendMode === item.value}
                      data-focus-key={`tv-dm-send-mode-${item.value}`}
                      onClick={() => setSendMode(item.value)}
                    ><Icon name={item.icon} size={19} /><span>{item.label}</span>{activeSendMode === item.value ? <Icon className="tv-dm-choice-check" name="check" size={14} /> : null}</button>)}
                  </div>
                </fieldset>
                <fieldset className="tv-dm-option-group tv-dm-color-group">
                  <legend><span>文字颜色</span><small>{activeColorName}</small></legend>
                  <div className="tv-dm-color-grid">
                    {sendColors.map((color, index) => <button
                      type="button"
                      key={color}
                      className={`tv-dm-color-choice focusable${activeSendColor === color ? ' is-selected' : ''}`}
                      aria-pressed={activeSendColor === color}
                      aria-label={`${COLOR_NAMES[color] || color}${activeSendColor === color ? '，已选择' : ''}`}
                      title={COLOR_NAMES[color] || color}
                      data-focus-key={`tv-dm-send-color-${index}`}
                      onClick={() => setSendColor(color)}
                      style={{ '--dm-send-color': color }}
                    ><span className="tv-dm-color-swatch">{activeSendColor === color ? <Icon name="check" size={17} className={isLightColor(color) ? 'is-light' : 'is-dark'} /> : null}</span></button>)}
                  </div>
                </fieldset>
              </div>}
            />
          </>}
        </div> : null}
        {tab === 'list' ? <div className="tv-dm-list">{items.length ? <p className="tv-dm-list-hint">按确认键打开弹幕操作</p> : null}{items.length ? items.map((item) => <button type="button" className="tv-dm-item focusable" key={item.cid} data-focus-key={`tv-dm-item-${item.cid}`} aria-haspopup="dialog" aria-label={`${fmt(item.time)}，${item.text}，按确认键打开操作`} onClick={(event) => openItemActions(item, event.currentTarget)} onKeyDown={(event) => {
          if (event.repeat) return
          if (event.key === 'Enter' || event.key === ' ' || event.key === 'Spacebar' || MENU_KEYS.includes(event.key)) {
            event.preventDefault()
            event.stopPropagation()
            openItemActions(item, event.currentTarget)
          }
        }}>
          <span className="tv-dm-item-time"><Icon name="clock" size={14} />{fmt(item.time)}</span>
          <span className="tv-dm-item-content"><strong>{item.text}</strong><small><Icon name="user" size={12} />{item.user || '游客'}</small></span>
        </button>) : <div className="tv-dm-empty"><span className="tv-dm-empty-icon"><Icon name="comment" size={30} /></span><p className="tv-dm-hint">当前时间附近暂无弹幕<br />可返回发布页发送第一条</p><button type="button" className="btn btn-quiet focusable" data-focus-key="tv-dm-empty-send" onClick={openSend}>发布弹幕</button></div>}</div> : null}
        {tab === 'settings' ? <div className="tv-dm-settings">
          <p className="tv-dm-local-save-hint">弹幕设置在本机自动保存</p>
          <button className={`tv-dm-show-toggle focusable${showDanmaku ? ' is-on' : ''}`} type="button" data-focus-key="tv-dm-setting-show" aria-pressed={showDanmaku} onClick={() => updatePlugin({ visible: !showDanmaku })}><span className="tv-dm-setting-icon"><Icon name={showDanmaku ? 'eye' : 'eyeOff'} size={21} /></span><span className="tv-dm-setting-copy"><strong>弹幕显示</strong><small>{showDanmaku ? '画面中显示弹幕' : '暂时隐藏所有弹幕'}</small></span><b>{showDanmaku ? '已开启' : '已关闭'}</b></button>
          <div className="tv-dm-setting-group">
            <span className="tv-dm-setting-label"><Icon name="layers" size={14} />显示类型</span>
            <div className="tv-dm-mode-grid">{DM_MODES.map(([mode, label]) => <button key={mode} type="button" className={`focusable${activeModes.includes(mode) ? ' is-selected' : ''}`} data-focus-key={`tv-dm-mode-${mode}`} aria-pressed={activeModes.includes(mode)} onClick={() => toggleMode(mode)}><Icon name={mode === 0 ? 'dmScroll' : mode === 1 ? 'dmTop' : 'dmBottom'} size={17} />{label}<i>{activeModes.includes(mode) ? '显示' : '屏蔽'}</i></button>)}</div>
          </div>
          <div className="tv-dm-switch-grid">
            <button type="button" className={`focusable${antiOverlap ? ' is-selected' : ''}`} data-focus-key="tv-dm-setting-overlap" aria-pressed={antiOverlap} onClick={() => updatePlugin({ antiOverlap: !antiOverlap })}><Icon name="grid" size={18} /><span>防重叠<small>{antiOverlap ? '已开启' : '已关闭'}</small></span></button>
            <button type="button" className={`focusable${syncVideo ? ' is-selected' : ''}`} data-focus-key="tv-dm-setting-sync" aria-pressed={syncVideo} onClick={() => updatePlugin({ synchronousPlayback: !syncVideo })}><Icon name="refresh" size={18} /><span>同步速度<small>{syncVideo ? '跟随倍速' : '固定速度'}</small></span></button>
          </div>
          <label className="tv-dm-range-row"><span className="tv-dm-setting-icon"><Icon name="eye" size={18} /></span><span className="tv-dm-range-name">不透明度</span><input type="range" data-focus-key="tv-dm-setting-opacity" min="0" max="100" step="5" value={opacityPercent} onChange={(e) => updatePlugin({ opacity: Number(e.target.value) / 100 })} /><b>{opacityPercent}%</b></label>
          <label className="tv-dm-range-row"><span className="tv-dm-setting-icon"><Icon name="layers" size={18} /></span><span className="tv-dm-range-name">显示区域</span><input type="range" data-focus-key="tv-dm-setting-area" min="0" max="3" step="1" value={areaIndex} onChange={(e) => updatePlugin({ margin: DM_MARGINS[Number(e.target.value)].value })} /><b>{DM_MARGINS[areaIndex].name}</b></label>
          <label className="tv-dm-range-row"><span className="tv-dm-setting-icon"><Icon name="font" size={18} /></span><span className="tv-dm-range-name">弹幕字号</span><input type="range" data-focus-key="tv-dm-setting-font" min="12" max="120" step="1" value={fontSize} onChange={(e) => updatePlugin({ fontSize: Number(e.target.value) })} /><b>{fontSize}px</b></label>
          <label className="tv-dm-range-row"><span className="tv-dm-setting-icon"><Icon name="gauge" size={18} /></span><span className="tv-dm-range-name">弹幕速度</span><input type="range" data-focus-key="tv-dm-setting-speed" min="0" max="4" step="1" value={speedIndex} onChange={(e) => updatePlugin({ speed: DM_SPEEDS[Number(e.target.value)].value })} /><b>{DM_SPEEDS[speedIndex].name}</b></label>
          <p className="tv-dm-setting-tip">左右键调整滑杆，上下键切换设置项</p>
        </div> : null}
      </div>
      {actionItem ? <div className="tv-dm-action-backdrop" onMouseDown={(event) => { if (event.target === event.currentTarget) closeAction() }}>
        <div ref={actionLayerRef} className="tv-dm-action-sheet" role="dialog" aria-modal="true" aria-label="弹幕操作">
          <span className="eyebrow">DANMAKU ACTIONS</span>
          <h3>弹幕操作</h3>
          <p><time>{fmt(actionItem.time)}</time>{actionItem.text}</p>
          <div className="tv-dm-action-buttons">
            <button className="focusable" type="button" data-focus-key="tv-dm-action-seek" onClick={() => seekToItem(actionItem)}><Icon name="clock" size={23} /><span>跳转时间点</span><small>{fmt(actionItem.time)}</small></button>
            <button className="focusable tv-dm-action-report" type="button" data-focus-key="tv-dm-action-report" onClick={() => openReport(actionItem)}><Icon name="shield" size={23} /><span>举报</span><small>反馈违规内容</small></button>
          </div>
        </div>
      </div> : null}
      {reportTarget ? <div className="tv-dm-report-backdrop" onMouseDown={(event) => { if (event.target === event.currentTarget && !reportBusy) closeReport() }}>
        <div ref={reportRef} className="tv-dm-report" role="dialog" aria-modal="true" aria-labelledby="tv-dm-report-title">
          <div className="tv-dm-report-head"><div><span className="eyebrow">REPORT DANMAKU</span><h3 id="tv-dm-report-title">举报这条弹幕</h3></div></div>
          <p className="tv-dm-report-excerpt"><time>{fmt(reportTarget.time)}</time>{reportTarget.text}</p>
          {!member ? <div className="tv-comment-login-tip"><span>举报需要登录，被禁言会员仍可举报。</span><button className="btn btn-primary focusable" type="button" onClick={goLogin} data-focus-key="tv-dm-report-login">前往登录</button></div> : <form onSubmit={submitReport}>
            <div className="tv-report-reasons">{COMMENT_REASONS.map((reason, index) => <button key={reason} type="button" className={`focusable${reportReason === reason ? ' is-selected' : ''}`} onClick={() => setReportReason(reason)} data-report-reason={index === 0 ? '' : undefined} data-focus-key={`tv-dm-report-reason-${reason}`} aria-pressed={reportReason === reason}>{reason}</button>)}</div>
            {reportError ? <p className="form-error" role="alert">{reportError}</p> : null}
            <div className="tv-dm-report-actions"><button className="btn btn-quiet focusable" type="button" onClick={closeReport} disabled={reportBusy}>取消</button><button className="btn btn-primary focusable" type="submit" disabled={reportBusy}>{reportBusy ? '提交中…' : '确认举报'}</button></div>
          </form>}
        </div>
      </div> : null}
    </aside>
  </div>
}

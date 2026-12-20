import React, { useEffect, useRef } from 'react'
import Icon from './Icon'

const LETTER_ROWS = [
  ['1', '2', '3', '4', '5', '6', '7', '8', '9', '0'],
  ['Q', 'W', 'E', 'R', 'T', 'Y', 'U', 'I', 'O', 'P'],
  ['A', 'S', 'D', 'F', 'G', 'H', 'J', 'K', 'L'],
  ['Z', 'X', 'C', 'V', 'B', 'N', 'M', '，', '。', '？']
]

export function textLength(value) {
  return Array.from(String(value || '')).length
}

export function clampText(value, maxLength) {
  return Array.from(String(value || '')).slice(0, maxLength).join('')
}

export default function TvTextComposer({
  id = 'tv-text-input',
  value,
  onChange,
  onSubmit,
  onInvalid,
  onScan,
  maxLength = 120,
  minLength = 1,
  placeholder = '请输入内容',
  submitLabel = '发送',
  busyLabel = '提交中…',
  busy = false,
  error = '',
  notice = '',
  focusPrefix = 'tv-text',
  rows = 4,
  compact = false,
  autoFocus = true,
  showKeyboard = true,
  beforeActions = null,
  children = null
}) {
  const inputRef = useRef(null)
  const formRef = useRef(null)

  useEffect(() => {
    if (!autoFocus) return undefined
    const frame = requestAnimationFrame(() => {
      if (!compact) {
        inputRef.current?.focus({ preventScroll: true })
        return
      }
      const initialTarget = formRef.current?.querySelector('[data-composer-initial-focus]')
        || inputRef.current
        || formRef.current?.querySelector('.tv-composer-actions button')
      initialTarget?.focus({ preventScroll: true })
    })
    return () => cancelAnimationFrame(frame)
  }, [compact, autoFocus])

  const replaceSelection = (nextValue, caret) => {
    onChange(clampText(nextValue, maxLength))
    requestAnimationFrame(() => {
      try {
        const position = Math.max(0, Math.min(caret, inputRef.current?.value.length ?? caret))
        inputRef.current?.setSelectionRange(position, position)
      } catch (error) { /* 部分 TV 浏览器不支持 selection API */ }
    })
  }

  const append = (text) => {
    const input = inputRef.current
    const start = input?.selectionStart ?? value.length
    const end = input?.selectionEnd ?? value.length
    const next = `${value.slice(0, start)}${text}${value.slice(end)}`
    replaceSelection(next, start + text.length)
  }

  const backspace = () => {
    const input = inputRef.current
    const start = input?.selectionStart ?? value.length
    const end = input?.selectionEnd ?? value.length
    if (start !== end) {
      replaceSelection(`${value.slice(0, start)}${value.slice(end)}`, start)
      return
    }
    const before = value.slice(0, start)
    const chars = Array.from(before)
    if (!chars.length) return
    const removedLength = chars.pop().length
    replaceSelection(`${chars.join('')}${value.slice(end)}`, start - removedLength)
  }

  const clear = () => {
    onChange('')
    requestAnimationFrame(() => inputRef.current?.focus({ preventScroll: true }))
  }

  const submit = (event) => {
    event?.preventDefault()
    if (busy) return
    const text = String(value || '').trim()
    if (textLength(text) < minLength) {
      onInvalid?.(text)
      return
    }
    onSubmit?.(text)
  }

  return <form ref={formRef} className={`tv-text-composer${compact ? ' is-compact' : ''}`} onSubmit={submit}>
    {onScan ? <button className="remote-entry tv-composer-scan-top focusable" type="button" onClick={onScan} data-composer-initial-focus={compact ? '' : undefined} data-focus-key={`${focusPrefix}-scan`}>
      <span className="remote-entry-icon"><Icon name="qrcode" size={22} /></span>
      <span><strong>手机扫码输入</strong><small>扫码后用手机输入中文，文字同步到下方输入框</small></span>
      <Icon name="right" size={18} />
    </button> : null}
    <label className="sr-only" htmlFor={id}>{placeholder}</label>
    <textarea
      ref={inputRef}
      id={id}
      className="tv-text-input focusable"
      value={value}
      rows={rows}
      maxLength={maxLength}
      autoComplete="off"
      placeholder={placeholder}
      onChange={(event) => onChange(clampText(event.target.value, maxLength))}
      data-focus-key={`${focusPrefix}-input`}
    />
    <div className="tv-text-meta"><span>{compact ? '可直接用遥控器/键盘输入，也可扫码同步文字；内容由电视端提交' : showKeyboard ? '遥控器可直接输入，也可使用下方屏幕键盘' : '可直接输入，也可使用手机扫码输入'}</span><strong>{textLength(value)} / {maxLength}</strong></div>
    {error ? <p className="form-error tv-composer-message" role="alert">{error}</p> : null}
    {notice ? <p className="tv-composer-notice" role="status">{notice}</p> : null}
    {beforeActions}
    <div className="tv-composer-actions">
      <button className="btn btn-primary focusable" type="submit" aria-busy={busy ? 'true' : 'false'} data-empty={textLength(String(value || '').trim()) < minLength ? 'true' : 'false'} data-focus-key={`${focusPrefix}-submit`}>{busy ? busyLabel : submitLabel}</button>
      {children}
    </div>
    {!compact && showKeyboard ? <div className="tv-text-keyboard" aria-label="屏幕键盘">
      {LETTER_ROWS.map((row, rowIndex) => <div className="keyboard-row" key={rowIndex}>
        {row.map((key) => <button className="key focusable" type="button" key={key} onClick={() => append(key)} data-focus-key={`${focusPrefix}-key-${key}`}>{key}</button>)}
      </div>)}
      <div className="keyboard-row keyboard-bottom">
        <button className="key key-action key-space focusable" type="button" onClick={() => append(' ')} data-focus-key={`${focusPrefix}-key-space`} aria-label="空格"><Icon name="space" size={18} /><span>空格</span></button>
        <button className="key key-action focusable" type="button" onClick={backspace} data-focus-key={`${focusPrefix}-key-backspace`} aria-label="回退"><Icon name="backspace" size={18} /><span>回退</span></button>
        <button className="key key-action focusable" type="button" onClick={clear} data-focus-key={`${focusPrefix}-key-clear`} aria-label="清空"><Icon name="trash" size={18} /><span>清空</span></button>
      </div>
    </div> : null}
  </form>
}

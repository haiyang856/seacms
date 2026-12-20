import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { useNavigate } from 'react-router-dom'
import { apiGet, apiPost, stripHtml } from '../api/client'
import { useApp } from '../context/AppContext'
import { focusByKey, isVisible, moveFocus, revealFocusedElement } from '../utils/focus'
import Icon from './Icon'
import MemberAvatar from './MemberAvatar'
import TvTextComposer, { clampText, textLength } from './TvTextComposer'
import RemotePairing from './RemotePairing'

export const COMMENT_REASONS = ['违法违禁', '色情低俗', '广告诈骗', '人身攻击', '侵犯隐私', '剧透', '引战', '恶意刷屏']
const PAGE_SIZE = 20
const BACK_KEYS = ['Escape', 'GoBack', 'BrowserBack', 'MediaBack']
const MENU_KEYS = ['ContextMenu', 'Menu', 'MediaMenu', 'TopMenu']

function commentTime(value) {
  const timestamp = Number(value || 0)
  if (!timestamp) return '时间未知'
  const date = new Date(timestamp * 1000)
  if (Number.isNaN(date.getTime())) return '时间未知'
  const now = new Date()
  const sameYear = date.getFullYear() === now.getFullYear()
  return new Intl.DateTimeFormat('zh-CN', {
    ...(sameYear ? {} : { year: 'numeric' }),
    month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hour12: false
  }).format(date)
}

// 管理员回复被追加在 msg 末尾的 <span>管理员回复： …</span> 中，拆出来单独美化渲染（与手机端同一规则）。
const ADMIN_REPLY_RE = /<span>\s*管理员回复：\s*([\s\S]*?)<\/span>/g
function splitAdminReply(raw) {
  const replies = []
  const content = String(raw || '').replace(ADMIN_REPLY_RE, (_match, body) => {
    const text = stripHtml(body)
    if (text) replies.push(text)
    return ''
  })
  return { content, replies }
}

function normalizeComment(item) {
  const { content, replies } = splitAdminReply(item.msg ?? item.content ?? '')
  return {
    ...item,
    id: Number(item.id ?? item.cid ?? 0),
    uid: Number(item.uid ?? 0),
    username: stripHtml(item.username || '') || '匿名用户',
    avatar: item.avatar || item.upic || '',
    agree: Math.max(0, Number(item.agree ?? item.digg ?? 0)),
    anti: Math.max(0, Number(item.anti ?? item.aginst ?? 0)),
    myvote: [1, -1].includes(Number(item.myvote)) ? Number(item.myvote) : 0,
    content: stripHtml(content),
    replies,
    reply: Number(item.reply ?? 0),
    reply_username: stripHtml(item.reply_username || ''),
    dtime: Number(item.dtime ?? item.addtime ?? 0)
  }
}

export default function TvCommentsDrawer({ videoId, videoTitle = '', onClose, onToast, initialFocusKey = '' }) {
  const { member } = useApp()
  const navigate = useNavigate()
  const drawerRef = useRef(null)
  const reportRef = useRef(null)
  const actionLayerRef = useRef(null)
  const composerWrapRef = useRef(null)
  const requestSeqRef = useRef(0)
  const loadingMoreRef = useRef(false)
  const submittingRef = useRef(false)
  const votingRef = useRef(false)
  const remotePairRef = useRef(null)
  const pendingListFocusRef = useRef('')
  const composerTriggerRef = useRef('')
  const actionTriggerKeyRef = useRef('')
  const previousFocusRef = useRef(document.activeElement)

  const [list, setList] = useState([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [totalPages, setTotalPages] = useState(1)
  const [loading, setLoading] = useState(true)
  const [loadingMore, setLoadingMore] = useState(false)
  const [error, setError] = useState('')
  const [composerOpen, setComposerOpen] = useState(false)
  const [draft, setDraft] = useState('')
  const [submitting, setSubmitting] = useState(false)
  const [submitError, setSubmitError] = useState('')
  const [notice, setNotice] = useState('')
  const [report, setReport] = useState(null)
  const [reportReason, setReportReason] = useState(COMMENT_REASONS[0])
  const [reportBusy, setReportBusy] = useState(false)
  const [reportError, setReportError] = useState('')
  const [remoteOpen, setRemoteOpen] = useState(false)
  const [actionCommentId, setActionCommentId] = useState(0)
  const [replyTarget, setReplyTarget] = useState(null)

  const canLoadMore = page < totalPages
  const actionComment = actionCommentId ? list.find((item) => item.id === actionCommentId) || null : null

  const restoreTrigger = useCallback(() => {
    const previous = previousFocusRef.current
    let attempts = 0
    const tryRestore = () => {
      attempts += 1
      if (previous?.isConnected && isVisible(previous)) {
        previous.focus({ preventScroll: true })
        return
      }
      if (focusByKey(initialFocusKey)) return
      if (attempts < 8) requestAnimationFrame(tryRestore)
    }
    requestAnimationFrame(tryRestore)
  }, [initialFocusKey])

  useEffect(() => {
    const app = document.querySelector('#root')
    if (app) app.inert = true
    const modalRoot = document.getElementById('modal-root')
    if (modalRoot) modalRoot.inert = false
    document.body.classList.add('modal-open')
    let attempts = 0
    let focusTimer = 0
    const focusInitial = () => {
      attempts += 1
      const target = drawerRef.current?.querySelector('[data-comment-autofocus]') || drawerRef.current?.querySelector('button:not([disabled])')
      if (target && isVisible(target)) target.focus({ preventScroll: true })
      else if (attempts < 10) focusTimer = window.setTimeout(focusInitial, 50)
    }
    focusTimer = window.setTimeout(focusInitial, 30)
    return () => {
      window.clearTimeout(focusTimer)
      if (app && !document.querySelector('.modal-backdrop')) app.inert = false
      if (!document.querySelector('.modal-backdrop')) document.body.classList.remove('modal-open')
      restoreTrigger()
    }
  }, [restoreTrigger])

  const loadFirst = useCallback(async ({ silent = false, restoreFocus = false } = {}) => {
    const seq = ++requestSeqRef.current
    if (!silent) setLoading(true)
    setError('')
    try {
      const result = await apiGet('commentlist', { vid: videoId, page: 1, pagesize: PAGE_SIZE }, { cache: 0 })
      if (seq !== requestSeqRef.current) return
      const rows = Array.isArray(result?.list) ? result.list.map(normalizeComment).filter((item) => item.id) : []
      if (restoreFocus) pendingListFocusRef.current = 'comment:tv-comment-write'
      setList(rows)
      setTotal(Number(result?.total || rows.length || 0))
      setPage(1)
      setTotalPages(Math.max(1, Number(result?.totalpage || 1)))
    } catch (err) {
      if (seq === requestSeqRef.current) setError(err?.message || '评论读取失败，请稍后重试')
    } finally {
      if (seq === requestSeqRef.current) setLoading(false)
    }
  }, [videoId])

  useEffect(() => { loadFirst() }, [loadFirst])

  const loadMore = async () => {
    if (loadingMoreRef.current || !canLoadMore) return
    loadingMoreRef.current = true
    pendingListFocusRef.current = 'more'
    setLoadingMore(true)
    try {
      const nextPage = page + 1
      const result = await apiGet('commentlist', { vid: videoId, page: nextPage, pagesize: PAGE_SIZE }, { cache: 0 })
      const rows = Array.isArray(result?.list) ? result.list.map(normalizeComment).filter((item) => item.id) : []
      setList((prev) => {
        const seen = new Set(prev.map((item) => item.id))
        return [...prev, ...rows.filter((item) => !seen.has(item.id))]
      })
      setTotal(Number(result?.total || total))
      setPage(nextPage)
      setTotalPages(Math.max(1, Number(result?.totalpage || nextPage)))
    } catch (err) {
      pendingListFocusRef.current = 'more'
      onToast?.(err?.message || '加载更多失败')
    } finally {
      loadingMoreRef.current = false
      setLoadingMore(false)
    }
  }

  useEffect(() => {
    if (loading || loadingMore || composerOpen || report || actionCommentId) return undefined
    const intent = pendingListFocusRef.current
    if (!intent) return undefined
    const frame = requestAnimationFrame(() => {
      let focused = false
      if (intent === 'more' && canLoadMore) {
        focused = focusByKey('tv-comment-more')
        if (!focused && list.length) focused = focusByKey(`tv-comment-content-${list[list.length - 1].id}`)
      } else if (intent === 'more' && list.length) {
        focused = focusByKey(`tv-comment-content-${list[list.length - 1].id}`)
      } else if (intent.startsWith('comment:')) {
        const key = intent.slice('comment:'.length)
        if (key) focused = focusByKey(key)
      }
      if (!focused) focused = focusByKey('tv-comment-write')
      if (focused) pendingListFocusRef.current = ''
      const active = document.activeElement
      if (drawerRef.current?.contains(active) && active !== document.body) revealFocusedElement(active)
    })
    return () => cancelAnimationFrame(frame)
  }, [loading, loadingMore, canLoadMore, list, composerOpen, report, actionCommentId])

  const publishText = useCallback(async (rawText, source = 'screen') => {
    if (submittingRef.current) return { ok: false, message: '正在提交，请稍候' }
    const message = String(rawText || '').trim()
    if (textLength(message) < 2) {
      const text = '评论至少需要 2 个字符'
      if (source === 'screen') setSubmitError(text)
      return { ok: false, message: text }
    }
    if (textLength(message) > 500) {
      const text = '评论不能超过 500 个字符'
      if (source === 'screen') setSubmitError(text)
      return { ok: false, message: text }
    }
    submittingRef.current = true
    setSubmitting(true)
    if (source === 'screen') setSubmitError('')
    const target = replyTarget
    try {
      const result = target
        ? await apiPost('replycomment', { rid: target.id, msg: message })
        : await apiPost('comment', { vid: videoId, message })
      const successMessage = result?.msg || (target ? '回复已发布' : '评论已发布')
      setNotice(successMessage)
      if (source === 'screen') {
        setDraft('')
        pendingListFocusRef.current = target ? `comment:tv-comment-content-${target.id}` : 'comment:tv-comment-write'
        setReplyTarget(null)
        setComposerOpen(false)
      } else {
        setReplyTarget(null)
      }
      await loadFirst({ silent: true })
      onToast?.(successMessage)
      return { ok: true, message: successMessage }
    } catch (err) {
      const text = err?.message || (target ? '回复提交失败，请稍后重试' : '评论提交失败，请稍后重试')
      if (source === 'screen') setSubmitError(text)
      else {
        setNotice(text)
        onToast?.(text)
      }
      return { ok: false, message: text }
    } finally {
      submittingRef.current = false
      setSubmitting(false)
    }
  }, [videoId, loadFirst, onToast, replyTarget])

  const closeAction = useCallback((itemId = actionCommentId) => {
    const triggerKey = actionTriggerKeyRef.current
    if (triggerKey) pendingListFocusRef.current = `comment:${triggerKey}`
    else if (itemId) pendingListFocusRef.current = `comment:tv-comment-content-${itemId}`
    actionTriggerKeyRef.current = ''
    setActionCommentId(0)
  }, [actionCommentId])

  const openAction = useCallback((item, trigger = null) => {
    if (!item?.id) return
    const activeTrigger = trigger || document.activeElement
    actionTriggerKeyRef.current = activeTrigger?.dataset?.focusKey || `tv-comment-content-${item.id}`
    if (trigger) trigger.focus?.({ preventScroll: true })
    setActionCommentId(item.id)
  }, [])

  const openReply = useCallback((item) => {
    if (!item?.id) return
    actionTriggerKeyRef.current = ''
    setActionCommentId(0)
    setReplyTarget(item)
    setDraft('')
    setSubmitError('')
    setNotice('')
    setComposerOpen(true)
  }, [])

  const cancelReply = useCallback(() => {
    setReplyTarget(null)
    setDraft('')
    setSubmitError('')
    requestAnimationFrame(() => focusByKey('tv-comment-input'))
  }, [])

  const openReport = useCallback((item, trigger = null) => {
    if (!item?.id) return
    setActionCommentId(0)
    setReport({ item, trigger: trigger || document.activeElement })
    setReportReason(COMMENT_REASONS[0])
    setReportError('')
  }, [])

  const closeReport = useCallback(() => {
    const trigger = report?.trigger
    const itemId = report?.item?.id
    if (trigger?.isConnected && isVisible(trigger) && trigger.dataset.focusKey) {
      pendingListFocusRef.current = `comment:${trigger.dataset.focusKey}`
    } else if (itemId) {
      pendingListFocusRef.current = `comment:tv-comment-content-${itemId}`
    }
    actionTriggerKeyRef.current = ''
    setReport(null)
  }, [report])

  useEffect(() => {
    if (!actionCommentId || report) return undefined
    const frame = requestAnimationFrame(() => {
      const target = actionLayerRef.current?.querySelector('[data-comment-action="up"]')
      target?.focus({ preventScroll: true })
    })
    return () => cancelAnimationFrame(frame)
  }, [actionCommentId, report])

  useEffect(() => {
    if (!report) return undefined
    const frame = requestAnimationFrame(() => {
      const target = reportRef.current?.querySelector('[data-report-reason], button:not([disabled])')
      target?.focus({ preventScroll: true })
    })
    return () => cancelAnimationFrame(frame)
  }, [report])

  const voteComment = async (item, vote) => {
    if (!item?.id || votingRef.current) return
    votingRef.current = true
    const previous = { agree: item.agree, anti: item.anti, myvote: item.myvote }
    const removing = item.myvote === vote
    if (actionCommentId === item.id) closeAction(item.id)
    else setActionCommentId(0)
    setList((prev) => prev.map((row) => {
      if (row.id !== item.id) return row
      let agree = row.agree
      let anti = row.anti
      if (row.myvote === 1) agree = Math.max(0, agree - 1)
      if (row.myvote === -1) anti = Math.max(0, anti - 1)
      if (!removing) {
        if (vote === 1) agree += 1
        else anti += 1
      }
      return { ...row, agree, anti, myvote: removing ? 0 : vote }
    }))
    try {
      const result = await apiPost('commentvote', { cid: item.id, vote })
      setList((prev) => prev.map((row) => row.id === item.id ? {
        ...row,
        agree: Math.max(0, Number(result?.agree ?? row.agree)),
        anti: Math.max(0, Number(result?.anti ?? row.anti)),
        myvote: [1, -1].includes(Number(result?.myvote)) ? Number(result.myvote) : 0
      } : row))
      const myvote = Number(result?.myvote || 0)
      onToast?.(myvote === 1 ? '已支持' : myvote === -1 ? '已反对' : '已取消投票')
    } catch (err) {
      setList((prev) => prev.map((row) => row.id === item.id ? { ...row, ...previous } : row))
      onToast?.(err?.message || '投票失败，请稍后重试')
    } finally {
      votingRef.current = false
    }
  }

  const submitReport = async (event) => {
    event?.preventDefault()
    if (!report || reportBusy) return
    if (!member) {
      setReportError('请先登录后再举报')
      return
    }
    setReportBusy(true)
    setReportError('')
    try {
      const result = await apiPost('commentreport', { cid: report.item.id, reason: reportReason })
      const message = result?.msg || (result?.duplicate ? '你已经举报过该评论' : '举报成功，感谢你的反馈')
      onToast?.(message)
      setNotice(message)
      if (result?.hidden) {
        setList((prev) => prev.filter((item) => item.id !== report.item.id))
        setTotal((value) => Math.max(0, value - 1))
        setActionCommentId(0)
      }
      const reportedId = report.item.id
      pendingListFocusRef.current = result?.hidden ? 'comment:tv-comment-write' : `comment:tv-comment-content-${reportedId}`
      setReport(null)
    } catch (err) {
      setReportError(err?.message || '举报失败，请稍后重试')
    } finally {
      setReportBusy(false)
    }
  }

  const closeComposer = useCallback(() => {
    pendingListFocusRef.current = composerTriggerRef.current || 'comment:tv-comment-write'
    setReplyTarget(null)
    setComposerOpen(false)
    setSubmitError('')
  }, [])

  const handleClose = useCallback(() => {
    if (report) { closeReport(); return }
    if (actionCommentId) { closeAction(); return }
    if (composerOpen) { closeComposer(); return }
    onClose?.()
  }, [report, actionCommentId, composerOpen, closeReport, closeAction, closeComposer, onClose])

  useEffect(() => {
    const onKeyDown = (event) => {
      if (remoteOpen) return
      const inDrawer = drawerRef.current?.contains(event.target)
      const directionKey = ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)
      const backKey = BACK_KEYS.includes(event.key) || event.key === 'Backspace'
      if (!inDrawer && !directionKey && !backKey) return
      const activeLayer = report ? reportRef.current : actionCommentId ? actionLayerRef.current : composerOpen ? composerWrapRef.current : drawerRef.current
      if (event.key === 'Tab') {
        const nodes = Array.from((activeLayer || drawerRef.current).querySelectorAll('a[href],button:not([disabled]),textarea,input,select')).filter((node) => node.tabIndex >= 0 && isVisible(node))
        if (!nodes.length) { event.preventDefault(); return }
        const first = nodes[0]
        const last = nodes[nodes.length - 1]
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus() }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus() }
        return
      }
      if (BACK_KEYS.includes(event.key) || (event.key === 'Backspace' && !['TEXTAREA', 'INPUT'].includes(event.target?.tagName))) {
        if (!inDrawer && !BACK_KEYS.includes(event.key)) return
        event.preventDefault()
        event.stopPropagation()
        if (!event.repeat) handleClose()
        return
      }
      if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) {
        const isTextArea = event.target?.tagName === 'TEXTAREA'
        const direction = event.key.replace('Arrow', '').toLowerCase()
        const vertical = direction === 'up' || direction === 'down'
        const readOnlyInput = Boolean(event.target?.readOnly)
        if (['INPUT', 'TEXTAREA', 'SELECT'].includes(event.target?.tagName) && !readOnlyInput && !(isTextArea && vertical)) {
          event.stopPropagation()
          return
        }
        event.preventDefault()
        event.stopPropagation()
        if (composerOpen && event.target?.dataset?.focusKey === 'tv-comment-input' && event.key === 'ArrowUp') {
          const scan = composerWrapRef.current?.querySelector('[data-focus-key="tv-comment-scan"]')
          if (scan && isVisible(scan)) {
            scan.focus({ preventScroll: true })
            revealFocusedElement(scan)
            return
          }
        }
        if (composerOpen && event.target?.dataset?.focusKey === 'tv-comment-scan' && event.key === 'ArrowUp') {
          const back = composerWrapRef.current?.querySelector('[data-focus-key="tv-comment-back-list"]')
          if (back && isVisible(back)) {
            back.focus({ preventScroll: true })
            revealFocusedElement(back)
            return
          }
        }
        if (composerOpen && event.target?.dataset?.focusKey === 'tv-comment-back-list' && event.key === 'ArrowDown') {
          const scan = composerWrapRef.current?.querySelector('[data-focus-key="tv-comment-scan"]')
          if (scan && isVisible(scan)) {
            scan.focus({ preventScroll: true })
            revealFocusedElement(scan)
            return
          }
        }
        // 评论正文是列表内唯一操作焦点，上下键按卡片顺序移动。
        if (!report && !actionComment && !composerOpen && vertical) {
          const active = document.activeElement
          if (direction === 'down' && active?.closest?.('.tv-comment-head')) {
            const firstContent = drawerRef.current?.querySelector('.tv-comment-content')
            if (firstContent && isVisible(firstContent)) {
              firstContent.focus({ preventScroll: true })
              revealFocusedElement(firstContent)
              return
            }
          }
          if (direction === 'down' && active?.matches?.('.tv-comment-content')) {
            const items = Array.from(drawerRef.current?.querySelectorAll('.tv-comment-item') || [])
            const item = active.closest('.tv-comment-item')
            const nextContent = items[items.indexOf(item) + 1]?.querySelector('.tv-comment-content')
            const target = nextContent || drawerRef.current?.querySelector('[data-focus-key="tv-comment-more"]')
            if (target && isVisible(target)) {
              target.focus({ preventScroll: true })
              revealFocusedElement(target)
              return
            }
          }
        }
        const scope = activeLayer || drawerRef.current
        if (!document.activeElement || document.activeElement === document.body || !scope?.contains(document.activeElement)) {
          const first = scope?.querySelector('button:not([disabled]), textarea, input, select')
          if (first && isVisible(first)) first.focus({ preventScroll: true })
          else focusByKey('tv-comment-write')
          return
        }
        const activeBeforeMove = document.activeElement
        moveFocus(direction, scope || drawerRef.current)
        if (document.activeElement === activeBeforeMove && composerOpen) {
          const controls = Array.from((scope || drawerRef.current).querySelectorAll('button:not([disabled]), textarea, input, select')).filter(isVisible)
          const index = controls.indexOf(activeBeforeMove)
          const delta = direction === 'down' || direction === 'right' ? 1 : -1
          const next = controls[(index + delta + controls.length) % controls.length]
          if (next) {
            next.focus({ preventScroll: true })
            revealFocusedElement(next)
          }
        }
        return
      }
      // 播放器在评论打开时自行停用快捷键；菜单键由当前聚焦的评论处理。
      if (event.key === 'MediaPlayPause') event.stopPropagation()
    }
    document.addEventListener('keydown', onKeyDown, true)
    return () => document.removeEventListener('keydown', onKeyDown, true)
  }, [remoteOpen, report, actionCommentId, composerOpen, actionComment, handleClose])

  const receiveRemote = async (command) => {
    if (command?.type !== 'comment') return
    const next = clampText(command.payload?.text || '', 500)
    setRemoteOpen(false)
    setComposerOpen(true)
    setDraft(next)
    setSubmitError('')
    const outcome = await publishText(next, 'remote')
    if (outcome.ok) {
      setComposerOpen(false)
      setDraft('')
      pendingListFocusRef.current = 'comment:tv-comment-write'
    } else {
      setSubmitError(outcome.message || '评论发布失败，请重试')
    }
  }

  const login = () => {
    onClose?.()
    navigate('/mine')
  }

  const comments = useMemo(() => list, [list])

  return <>
    {createPortal(
    <div className="modal-backdrop tv-comment-backdrop" onMouseDown={(event) => { if (event.target === event.currentTarget) onClose?.() }}>
      <aside ref={drawerRef} className="tv-comment-drawer" role="dialog" aria-modal="true" aria-labelledby="tv-comment-title">
        <header className="tv-comment-head">
          <div>
            <span className="eyebrow">COMMENT</span>
            <h2 id="tv-comment-title">评论 · 当前剧</h2>
          </div>
          <div className="tv-comment-head-actions">
            {!composerOpen ? <button className="btn btn-primary focusable" type="button" data-comment-autofocus onClick={(event) => { composerTriggerRef.current = `comment:${event.currentTarget.dataset.focusKey}`; setComposerOpen(true); setActionCommentId(0); setSubmitError(''); setNotice('') }} data-focus-key="tv-comment-write"><Icon name="comment" size={18} />发布评论</button> : null}
          </div>
        </header>

        {composerOpen ? <div ref={composerWrapRef} className="tv-comment-composer-scroll">
          {replyTarget ? <div className="tv-comment-reply-target">
            <span>正在回复 <strong>@{replyTarget.username || '匿名用户'}</strong></span>
            <button className="btn btn-quiet focusable" type="button" onClick={cancelReply} data-focus-key="tv-comment-reply-cancel">取消回复</button>
          </div> : null}
          <TvTextComposer
            id="tv-comment-input"
            value={draft}
            onChange={(value) => setDraft(clampText(value, 500))}
            onSubmit={(text) => publishText(text, 'screen')}
            onInvalid={() => setSubmitError('评论至少需要 2 个字符，请使用手机扫码输入或连接键盘')}
            onScan={() => setRemoteOpen(true)}
            maxLength={500}
            minLength={2}
            rows={4}
            busy={submitting}
            busyLabel="发布中…"
            submitLabel={replyTarget ? '发布回复' : '发布评论'}
            placeholder={replyTarget ? `回复 @${replyTarget.username || '匿名用户'}：输入回复内容，至少 2 个字符` : '输入评论，至少 2 个字符；请遵守社区规范'}
            focusPrefix="tv-comment"
            compact
            error={submitError}
            notice={notice}
          >
            {submitError && submitError.includes('登录') ? <button className="btn btn-quiet focusable" type="button" onClick={login}>登录账号</button> : null}
          </TvTextComposer>
          <p className="tv-comment-policy">评论将执行登录、禁言、禁止词与 AI 合规检查；手机提交后由电视以当前登录会员身份直接发布。</p>
        </div> : <div className="tv-comment-list-scroll">
          {notice ? <div className="tv-comment-success" role="status"><Icon name="check" size={17} />{notice}</div> : null}
          {loading ? <div className="tv-comment-state"><span className="spinner" /><p>正在读取评论…</p></div> : null}
          {error && !comments.length ? <div className="tv-comment-state" role="alert"><Icon name="info" size={34} /><h3>评论暂时无法读取</h3><p>{error}</p><button className="btn btn-quiet focusable" type="button" onClick={() => loadFirst({ restoreFocus: true })} data-focus-key="tv-comment-retry">重新加载</button></div> : null}
          {!loading && !error && !comments.length ? <div className="tv-comment-state tv-comment-empty"><Icon name="comment" size={40} /><h3>还没有评论</h3><p>来说第一条看法吧。按确认键可支持、反对、回复或举报。</p><button className="btn btn-primary focusable" type="button" onClick={(event) => { composerTriggerRef.current = `comment:${event.currentTarget.dataset.focusKey}`; setComposerOpen(true) }} data-focus-key="tv-comment-empty-write">写第一条评论</button></div> : null}
          {comments.length ? <p className="tv-comment-long-press-hint">按确认键打开评论操作</p> : null}
          {comments.length ? <div className="tv-comment-list">
            {comments.map((item) => <article className="tv-comment-item" key={item.id}>
              <MemberAvatar member={{ username: item.username, pic: item.avatar }} className="tv-comment-avatar" />
              <div className="tv-comment-main-wrap">
                <div className="tv-comment-meta"><strong title={item.username}>{item.username}</strong><time>{commentTime(item.dtime)}</time></div>
                <button
                  className="tv-comment-content focusable"
                  type="button"
                  data-focus-key={`tv-comment-content-${item.id}`}
                  aria-haspopup="dialog"
                  aria-label={`评论：${item.reply_username ? '@' + item.reply_username + '：' : ''}${item.content}。按确认键或菜单键打开支持、反对、回复和举报`}
                  onKeyDown={(event) => {
                    if (event.repeat) return
                    if (event.key === 'Enter' || event.key === ' ' || event.key === 'Spacebar' || MENU_KEYS.includes(event.key)) {
                      event.preventDefault()
                      event.stopPropagation()
                      openAction(item, event.currentTarget)
                    }
                  }}
                  onContextMenu={(event) => { event.preventDefault(); event.stopPropagation(); openAction(item, event.currentTarget) }}
                  onClick={(event) => { event.preventDefault(); event.stopPropagation(); openAction(item, event.currentTarget) }}
                >{item.reply_username ? <span className="tv-comment-reply-at">@{item.reply_username}：</span> : null}{item.content}</button>
                {item.replies.length ? <div className="tv-comment-admin-replies">
                  {item.replies.map((text, index) => <div className="tv-comment-admin-reply" key={index}>
                    <span className="tv-comment-admin-reply-tag">管理员回复</span>
                    <p>{text}</p>
                  </div>)}
                </div> : null}
                <div className="tv-comment-item-footer" aria-label={`支持 ${item.agree}，反对 ${item.anti}`}>
                  <span className={`tv-comment-vote-stat${item.myvote === 1 ? ' is-active' : ''}`}><Icon name="thumbUp" size={14} /><b>{item.agree}</b></span>
                  <span className={`tv-comment-vote-stat is-down${item.myvote === -1 ? ' is-active' : ''}`}><Icon name="thumbDown" size={14} /><b>{item.anti}</b></span>
                </div>
              </div>
            </article>)}
          </div> : null}
          {comments.length ? <div className="tv-comment-load-more">
            {error ? <p className="form-error">{error}</p> : null}
            {canLoadMore ? <button className="btn btn-quiet focusable" type="button" onClick={loadMore} disabled={loadingMore} data-focus-key="tv-comment-more">{loadingMore ? '加载中…' : '加载更多评论'}</button> : <span>已经到底了</span>}
          </div> : null}
        </div>}

        {actionComment ? <div className="tv-comment-action-backdrop" onMouseDown={(event) => { if (event.target === event.currentTarget) closeAction(actionComment.id) }}>
          <div ref={actionLayerRef} className="tv-comment-action-sheet" role="dialog" aria-modal="true" aria-labelledby="tv-comment-action-title">
            <div className="tv-comment-action-head"><div><span className="eyebrow">COMMENT ACTIONS</span><h3 id="tv-comment-action-title">评论操作</h3></div></div>
            <p className="tv-comment-action-excerpt">{actionComment.content}</p>
            <div className="tv-comment-action-buttons">
              <button className={`focusable${actionComment.myvote === 1 ? ' is-selected' : ''}`} type="button" onClick={() => voteComment(actionComment, 1)} data-comment-action="up" data-focus-key={`tv-comment-action-up-${actionComment.id}`} aria-pressed={actionComment.myvote === 1}><Icon name="thumbUp" size={21} /><span>支持</span><small>{actionComment.agree}</small></button>
              <button className={`focusable${actionComment.myvote === -1 ? ' is-selected is-down' : ''}`} type="button" onClick={() => voteComment(actionComment, -1)} data-comment-action="down" data-focus-key={`tv-comment-action-down-${actionComment.id}`} aria-pressed={actionComment.myvote === -1}><Icon name="thumbDown" size={21} /><span>反对</span><small>{actionComment.anti}</small></button>
              <button className="focusable tv-comment-action-reply" type="button" onClick={() => openReply(actionComment)} data-comment-action="reply" data-focus-key={`tv-comment-action-reply-${actionComment.id}`}><Icon name="reply" size={21} /><span>回复</span></button>
              <button className="focusable tv-comment-action-report" type="button" onClick={() => openReport(actionComment, document.activeElement)} data-comment-action="report" data-focus-key={`tv-comment-action-report-${actionComment.id}`}><Icon name="shield" size={21} /><span>举报</span></button>
            </div>
          </div>
        </div> : null}

        {report ? <div className="tv-comment-report-backdrop" onMouseDown={(event) => { if (event.target === event.currentTarget && !reportBusy) closeReport() }}>
          <div ref={reportRef} className="tv-comment-report" role="dialog" aria-modal="true" aria-labelledby="tv-comment-report-title">
            <div className="tv-comment-report-head"><div><span className="eyebrow">REPORT COMMENT</span><h3 id="tv-comment-report-title">举报这条评论</h3></div></div>
            <p className="tv-comment-report-excerpt">{report.item.content}</p>
            {!member ? <div className="tv-comment-login-tip"><span>举报需要登录，被禁言会员仍可举报。</span><button className="btn btn-primary focusable" type="button" onClick={login} data-focus-key="tv-comment-report-login">前往登录</button></div> : <form onSubmit={submitReport}>
              <div className="tv-report-reasons">{COMMENT_REASONS.map((reason, index) => <button key={reason} type="button" className={`focusable${reportReason === reason ? ' is-selected' : ''}`} onClick={() => setReportReason(reason)} data-report-reason={index === 0 ? '' : undefined} data-focus-key={`tv-report-reason-${reason}`} aria-pressed={reportReason === reason}>{reason}</button>)}</div>
              {reportError ? <p className="form-error" role="alert">{reportError}</p> : null}
              <div className="tv-comment-report-actions"><button className="btn btn-quiet focusable" type="button" onClick={closeReport} disabled={reportBusy}>取消</button><button className="btn btn-primary focusable" type="submit" disabled={reportBusy}>{reportBusy ? '提交中…' : '确认举报'}</button></div>
            </form>}
          </div>
        </div> : null}
      </aside>
    </div>, document.getElementById('modal-root')
    )}
    {remoteOpen ? <RemotePairing
      scope="comment"
      continuous
      pool={{ vid: videoId, video_title: videoTitle }}
      showToast={onToast}
      onPair={(pair) => { remotePairRef.current = pair }}
      onClose={() => { setRemoteOpen(false); remotePairRef.current = null; requestAnimationFrame(() => focusByKey('tv-comment-scan')) }}
      onCommand={receiveRemote}
    /> : null}
  </>
}

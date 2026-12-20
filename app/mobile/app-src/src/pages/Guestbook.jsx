import { useState } from 'react'
import { Link } from 'react-router-dom'
import { apiGet, apiPost } from '../api/client'
import { useRemote } from '../api/hooks'
import LoadState from '../components/LoadState'
import { BackIcon } from '../components/Icons'
import { stripHtml, splitAdminReply } from '../utils/format'

function formatTime(ts) {
  const value = Number(ts)
  if (!value) return ''
  const date = new Date(value * 1000)
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
}

export default function Guestbook() {
  const [notice, setNotice] = useState('')
  const [message, setMessage] = useState('')
  const [submitting, setSubmitting] = useState(false)

  const { data: me } = useRemote(
    () =>
      apiGet('myinfo').catch((err) => {
        if (err && err.code === 2001) return { login: false }
        throw err
      }),
    []
  )
  const { data, loading, error, reload } = useRemote(
    () => apiGet('guestbooklist', { pagesize: 30 }, { cache: 0 }),
    []
  )
  const logged = Boolean(me && me.login)
  const list = (data && data.list) || []

  const submit = async (event) => {
    event.preventDefault()
    const content = message.trim()
    if (!content || submitting) return
    setSubmitting(true)
    setNotice('')
    try {
      const result = await apiPost('guestbook', { message: content })
      setMessage('')
      setNotice((result && result.msg) || '留言已提交')
      if (result && result.needcheck === false) reload()
    } catch (err) {
      setNotice((err && err.message) || '留言提交失败')
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div className="page page--guestbook">
      <header className="article-nav">
        <button type="button" className="icon-btn" onClick={() => window.history.back()} aria-label="返回">
          <BackIcon size={20} />
        </button>
        <span>留言板</span>
        <span style={{ width: 38 }} />
      </header>

      <section className="gbook-form">
        {logged ? (
          <form onSubmit={submit}>
            <textarea
              value={message}
              onChange={(event) => setMessage(event.target.value)}
              placeholder="说说你的想法或想看的影片…"
              maxLength={300}
              rows={4}
            />
            <div className="gbook-form__foot">
              <span>{message.length}/300</span>
              <button type="submit" className="btn btn--primary" disabled={submitting || !message.trim()}>
                {submitting ? '提交中…' : '发表留言'}
              </button>
            </div>
          </form>
        ) : (
          <p className="gbook-login">
            登录后即可留言，
            <Link to="/login">去登录</Link>
          </p>
        )}
        {notice ? <p className="gbook-notice">{notice}</p> : null}
      </section>

      <section className="section gbook-list">
        <LoadState loading={loading} error={error} empty={!list.length} emptyText="还没有留言，来抢沙发吧" onRetry={reload}>
          {list.map((item) => {
            const { content, replies } = splitAdminReply(item.msg)
            return (
              <article className="gbook-item" key={item.id}>
                <div className="gbook-item__head">
                  <strong>{item.uname || '匿名'}</strong>
                  <span>{formatTime(item.dtime || item.posttime)}</span>
                </div>
                <p>{stripHtml(content)}</p>
                {replies.map((text, index) => (
                  <div className="admin-reply" key={index}>
                    <strong>管理员回复</strong>
                    <p>{text}</p>
                  </div>
                ))}
              </article>
            )
          })}
        </LoadState>
      </section>
    </div>
  )
}

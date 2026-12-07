import { useNavigate } from 'react-router-dom'
import { BackIcon } from '../../components/Icons'

export function MemberNav({ title, right = null }) {
  const navigate = useNavigate()
  return (
    <header className="article-nav">
      <button type="button" className="icon-btn" onClick={() => navigate(-1)} aria-label="返回">
        <BackIcon size={20} />
      </button>
      <span>{title}</span>
      <span className="article-nav__right">{right}</span>
    </header>
  )
}

export function MemberGate({ text = '登录后即可使用会员中心' }) {
  const navigate = useNavigate()
  return (
    <section className="member-guest">
      <p>{text}</p>
      <button type="button" className="btn btn--primary btn--wide" onClick={() => navigate('/login')}>
        去登录
      </button>
    </section>
  )
}

export function LoadMore({ loading, hasMore, onMore }) {
  if (!hasMore) {
    return <p className="m-end">没有更多了</p>
  }
  return (
    <button type="button" className="btn btn--ghost m-more" onClick={onMore} disabled={loading}>
      {loading ? '加载中…' : '加载更多'}
    </button>
  )
}

export function formatDate(ts) {
  const value = Number(ts)
  if (!value) return '—'
  const d = new Date(value * 1000)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

export function formatTime(ts) {
  const value = Number(ts)
  if (!value) return '—'
  const d = new Date(value * 1000)
  return `${formatDate(value)} ${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`
}

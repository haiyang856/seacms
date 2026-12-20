import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { apiGet, apiPost } from '../../api/client'
import LoadState from '../../components/LoadState'
import PosterCard from '../../components/PosterCard'
import { LoadMore, MemberNav, formatTime } from './ui'

const CONFIG = {
  favorites: {
    title: '我的收藏',
    endpoint: 'myfavorites',
    empty: '还没有收藏影片',
    kind: 'grid',
    remove: (id) => apiPost('favorite', { action: 'dels', ids: id })
  },
  buys: {
    title: '视频购买',
    endpoint: 'mybuys',
    empty: '暂无购买记录',
    kind: 'grid'
  },
  comments: {
    title: '我的评论',
    endpoint: 'mycomments',
    empty: '还没有发表过评论',
    remove: (id) => apiPost('delmycomment', { id })
  },
  danmaku: {
    title: '我的弹幕',
    endpoint: 'danmakemine',
    empty: '还没有发送过弹幕',
    confirm: '确定要删除这条弹幕吗？删除后不可恢复。',
    remove: (id) => apiPost('delmydanmaku', { id })
  },
  replies: {
    title: '回复我的',
    endpoint: 'myreplies',
    empty: '还没有人回复你'
  },
  guestbook: {
    title: '我的留言',
    endpoint: 'myguestbook',
    empty: '还没有留言',
    remove: (id) => apiPost('delmyguestbook', { id })
  },
  errors: {
    title: '我的报错',
    endpoint: 'myerrors',
    empty: '还没有提交过报错',
    remove: (id) => apiPost('delmyerror', { id })
  }
}

const listCache = new Map()

export default function MemberList({ type = 'favorites' }) {
  const cfg = CONFIG[type] || CONFIG.favorites
  const cached = listCache.get(type)
  const [items, setItems] = useState(cached ? cached.items : [])
  const [page, setPage] = useState(cached ? cached.page : 0)
  const [totalpage, setTotalpage] = useState(cached ? cached.totalpage : 0)
  const [loading, setLoading] = useState(!cached)
  const [more, setMore] = useState(false)
  const [error, setError] = useState(null)
  const [replyId, setReplyId] = useState(0)
  const [replyText, setReplyText] = useState('')
  const [sending, setSending] = useState(false)
  const [removingId, setRemovingId] = useState(0)

  const fetchPage = (next) =>
    apiGet(cfg.endpoint, { page: next, pagesize: 20 }).then((data) => ({
      list: (data && data.list) || [],
      totalpage: Number((data && data.totalpage) || 0)
    }))

  // 有缓存时先还原，再后台刷新已加载的分页，返回列表时位置不重置
  useEffect(() => {
    let alive = true
    const cachedState = listCache.get(type)
    const targetPages = cachedState && cachedState.page > 0 ? cachedState.page : 1
    setError(null)
    ;(async () => {
      try {
        let all = []
        let tp = 0
        for (let p = 1; p <= targetPages; p += 1) {
          const data = await fetchPage(p)
          all = all.concat(data.list)
          tp = data.totalpage
          if (p >= tp) break
        }
        if (!alive) return
        setItems(all)
        setPage(tp > 0 ? Math.min(targetPages, tp) : 0)
        setTotalpage(tp)
        setLoading(false)
      } catch (err) {
        if (!alive) return
        if (!cachedState) {
          setError(err)
          setLoading(false)
        }
      }
    })()
    return () => {
      alive = false
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [cfg.endpoint, type])

  // 缓存列表状态，从详情页返回时可直接还原
  useEffect(() => {
    if (!loading) {
      listCache.set(type, { items, page, totalpage })
    }
  }, [type, items, page, totalpage, loading])

  const refresh = () => {
    setLoading(true)
    setError(null)
    fetchPage(1)
      .then((data) => {
        setItems(data.list)
        setPage(1)
        setTotalpage(data.totalpage)
        setLoading(false)
      })
      .catch((err) => {
        setError(err)
        setLoading(false)
      })
  }

  const loadMore = () => {
    if (more || page >= totalpage) return
    setMore(true)
    fetchPage(page + 1)
      .then((data) => {
        setItems((prev) => prev.concat(data.list))
        setPage(page + 1)
        setTotalpage(data.totalpage)
      })
      .catch(() => {})
      .finally(() => setMore(false))
  }

  const remove = async (id) => {
    if (!cfg.remove || removingId) return
    if (!(await window.confirm(cfg.confirm || '确认删除这条记录？'))) return
    setRemovingId(id)
    try {
      await cfg.remove(id)
      setItems((prev) => prev.filter((item) => item.id !== id))
    } catch (err) {
      window.alert(err.message || '删除失败')
    } finally {
      setRemovingId(0)
    }
  }

  const sendReply = async (item) => {
    const text = replyText.trim()
    if (!text) return
    setSending(true)
    try {
      await apiPost('replycomment', { rid: item.id, msg: text })
      setReplyId(0)
      setReplyText('')
      window.alert('回复成功')
    } catch (err) {
      window.alert(err.message || '回复失败')
    } finally {
      setSending(false)
    }
  }

  const renderGrid = (withMeta) => (
    <div className="grid grid--3">
      {items.map((item) => (
        <div className="m-fav" key={item.id}>
          <PosterCard
            video={{ id: item.vid, name: item.name, pic: item.pic, note: item.note, score: item.score }}
            showSub={false}
          />
          {withMeta ? <span className="m-fav__meta">消耗 {item.paypoints || 0} 积分</span> : null}
          {cfg.remove ? (
            <button type="button" className="m-fav__del" onClick={() => remove(item.id)}>
              移除
            </button>
          ) : null}
        </div>
      ))}
    </div>
  )

  const renderList = () => (
    <div className="m-list">
      {items.map((item) => {
        if (type === 'comments') {
          return (
            <article className="m-item" key={item.id}>
              <div className="m-item__head">
                <strong>{item.name || '影片'}</strong>
                <span>{formatTime(item.dtime)}</span>
              </div>
              <p className="m-item__text">{item.msg}</p>
              <div className="m-item__foot">
                <span className={`m-tag${item.report_hidden ? ' is-wait' : item.ischeck ? ' is-ok' : ' is-wait'}`}>
                  {item.report_hidden ? '已隐藏' : item.ischeck ? '已通过' : '审核中'}
                </span>
                {item.mtype === 0 ? (
                  <Link className="m-link" to={`/detail/${item.vid}`}>
                    查看影片
                  </Link>
                ) : null}
                <button type="button" className="m-link m-link--danger" onClick={() => remove(item.id)}>
                  删除
                </button>
              </div>
            </article>
          )
        }
        if (type === 'danmaku') {
          return (
            <article className="m-item" key={item.id}>
              <div className="m-item__head"><strong>{item.name || '影片'}</strong><span>{formatTime(item.dtime)}</span></div>
              <p className="m-item__text">{item.msg}</p>
              <div className="m-item__foot">
                <span className="muted">播放点 {Math.floor(Number(item.time || 0) / 60)}:{String(Math.floor(Number(item.time || 0) % 60)).padStart(2, '0')}</span>
                {item.vid > 0 ? <Link className="m-link" to={`/play/${item.vid}?s=${item.source_no || 0}&e=${item.episode_no || 0}&dmtime=${Math.round(item.time || 0)}`}>继续播放</Link> : null}
                <button
                  type="button"
                  className="m-link m-link--danger"
                  disabled={removingId === item.id}
                  onClick={() => remove(item.id)}
                >
                  {removingId === item.id ? '删除中…' : '删除'}
                </button>
              </div>
            </article>
          )
        }
        if (type === 'replies') {
          return (
            <article className="m-item" key={item.id}>
              <div className="m-item__head">
                <strong>{item.username}</strong>
                <span>{formatTime(item.dtime)}</span>
              </div>
              {item.origin ? <p className="m-item__quote">我：{item.origin}</p> : null}
              <p className="m-item__text">{item.msg}</p>
              <div className="m-item__foot">
                <span className={`m-tag${item.ischeck ? ' is-ok' : ' is-wait'}`}>
                  {item.ischeck ? '已展示' : '审核中'}
                </span>
                {item.mtype === 0 ? (
                  <Link className="m-link" to={`/detail/${item.vid}`}>
                    查看影片
                  </Link>
                ) : null}
                <button
                  type="button"
                  className="m-link"
                  onClick={() => {
                    setReplyId(replyId === item.id ? 0 : item.id)
                    setReplyText('')
                  }}
                >
                  回复
                </button>
              </div>
              {replyId === item.id ? (
                <div className="m-reply">
                  <textarea
                    value={replyText}
                    onChange={(e) => setReplyText(e.target.value)}
                    placeholder="回复内容"
                    rows={3}
                    maxLength={500}
                  />
                  <button type="button" className="btn btn--primary btn--sm" disabled={sending} onClick={() => sendReply(item)}>
                    {sending ? '发送中…' : '发送'}
                  </button>
                </div>
              ) : null}
            </article>
          )
        }
        if (type === 'guestbook') {
          return (
            <article className="m-item" key={item.id}>
              <div className="m-item__head">
                <strong>{item.title || '留言'}</strong>
                <span>{formatTime(item.dtime)}</span>
              </div>
              <p className="m-item__text">{item.msg}</p>
              <div className="m-item__foot">
                <span className={`m-tag${item.ischeck ? ' is-ok' : ' is-wait'}`}>
                  {item.ischeck ? '已通过' : '审核中'}
                </span>
                <button type="button" className="m-link m-link--danger" onClick={() => remove(item.id)}>
                  删除
                </button>
              </div>
            </article>
          )
        }
        return (
          <article className="m-item" key={item.id}>
            <div className="m-item__head">
              <strong>{item.name || '影片报错'}</strong>
              <span>{formatTime(item.sendtime)}</span>
            </div>
            <p className="m-item__text">{item.errtxt}</p>
            <div className="m-item__foot">
              <span className={`m-tag${item.ischeck ? ' is-ok' : ' is-wait'}`}>
                {item.ischeck ? '已处理' : '待处理'}
              </span>
              {item.vid ? (
                <Link className="m-link" to={`/detail/${item.vid}`}>
                  查看影片
                </Link>
              ) : null}
              <button type="button" className="m-link m-link--danger" onClick={() => remove(item.id)}>
                删除
              </button>
            </div>
          </article>
        )
      })}
    </div>
  )

  return (
    <div className="page page--member">
      <MemberNav title={cfg.title} />
      <section className="section">
        <LoadState
          loading={loading}
          error={error}
          empty={!items.length}
          emptyText={cfg.empty}
          onRetry={refresh}
        >
          {cfg.kind === 'grid' ? renderGrid(type === 'buys') : renderList()}
          {items.length ? <LoadMore loading={more} hasMore={page < totalpage} onMore={loadMore} /> : null}
        </LoadState>
      </section>
    </div>
  )
}

import { useEffect, useMemo, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { apiGet, apiPost } from '../api/client'
import { useRemote } from '../api/hooks'
import PosterCard from '../components/PosterCard'
import SafeImage from '../components/SafeImage'
import SectionHeader from '../components/SectionHeader'
import { ChevronRight, ClockIcon, HeartIcon, UserIcon, AlertIcon } from '../components/Icons'
import InfoDialog from '../components/InfoDialog'
import { clearHistory, getHistory, historyLabel, historyPlayLink, historyProgress } from '../utils/storage'
import { initialOf } from '../utils/format'
import {
  clearAppCache,
  formatCacheSize,
  isCacheSupported,
  refreshCacheUsage,
  subscribeCacheUsage
} from '../utils/imageCache'

export default function Mine() {
  const navigate = useNavigate()
  const [history, setHistory] = useState(() => getHistory())
  const [cacheBytes, setCacheBytes] = useState(0)
  const [cacheBusy, setCacheBusy] = useState(false)
  const [cacheTip, setCacheTip] = useState('')
  const [aboutHtml, setAboutHtml] = useState(null)
  const [aboutBusy, setAboutBusy] = useState(false)
  const cacheSupported = isCacheSupported()
  const { data: me, loading, reload } = useRemote(
    () =>
      apiGet('myinfo').catch((err) => {
        if (err && err.code === 2001) return { login: false }
        throw err
      }),
    []
  )
  const logged = Boolean(me && me.login)
  const notices = (me && me.notices) || []
  const { data: favorites } = useRemote(
    () => (logged ? apiGet('favorite', { action: 'list', pagesize: 12 }, { cache: 0 }) : Promise.resolve(null)),
    [logged]
  )

  const favList = useMemo(() => (favorites && favorites.list) || [], [favorites])

  useEffect(() => {
    if (!cacheSupported) return undefined
    refreshCacheUsage().catch(() => {})
    return subscribeCacheUsage(setCacheBytes)
  }, [cacheSupported])

  const clearCache = async () => {
    if (cacheBusy) return
    if (!window.confirm('确定清空图片和静态资源缓存吗？不会删除登录状态、观看记录或收藏。')) return
    setCacheBusy(true)
    setCacheTip('正在清空…')
    try {
      await clearAppCache()
      setCacheBytes(0)
      setCacheTip('缓存已清空')
    } catch (err) {
      setCacheTip('清空失败，请稍后重试')
      refreshCacheUsage().catch(() => {})
    } finally {
      setCacheBusy(false)
    }
  }

  const logout = async () => {
    try {
      await apiPost('logout')
    } catch (err) {
      /* 忽略退出异常 */
    }
    reload()
  }

  const clearAllHistory = () => {
    if (!window.confirm('确定清空全部观看记录吗？')) return
    clearHistory()
    setHistory([])
  }

  const openAbout = async () => {
    if (aboutBusy) return
    setAboutBusy(true)
    try {
      const cfg = await apiGet('appconfig', {}, { cache: 60 })
      setAboutHtml((cfg && cfg.about && cfg.about.html) || '<p>暂无内容</p>')
    } catch (err) {
      setAboutHtml('<p>内容加载失败，请稍后再试</p>')
    } finally {
      setAboutBusy(false)
    }
  }

  return (
    <div className="page page--mine">
      <section className="mine-head">
        <div className="mine-head__bg" />
        <div className="mine-user">
          <span className="mine-avatar">
            {logged && me.pic ? (
              <SafeImage src={me.pic} alt="" loading="eager" />
            ) : logged ? (
              <i>{initialOf(me.username)}</i>
            ) : (
              <UserIcon size={24} />
            )}
          </span>
          <div className="mine-user__main">
            {logged ? (
              <>
                <strong>{me.username}</strong>
                <p>{me.gid === 2 ? '普通会员' : 'VIP 会员'} · 积分 {me.points || 0}</p>
              </>
            ) : (
              <>
                <strong>未登录</strong>
                <p>登录后同步收藏与观看记录</p>
              </>
            )}
          </div>
          {!logged && !loading ? (
            <div className="mine-user__actions">
              <button type="button" className="btn btn--primary btn--sm" onClick={() => navigate('/login')}>
                登录
              </button>
              <button type="button" className="btn btn--ghost btn--sm" onClick={() => navigate('/register')}>
                注册
              </button>
            </div>
          ) : null}
        </div>
        <div className="mine-stats">
          <div>
            <strong>{logged ? me.favorite_count || 0 : 0}</strong>
            <span>收藏</span>
          </div>
          <div>
            <strong>{history.length}</strong>
            <span>观看记录</span>
          </div>
          <div>
            <strong>{logged ? me.points || 0 : 0}</strong>
            <span>积分</span>
          </div>
        </div>
      </section>

      {logged && (notices.length || me.message) ? (
        <section className="section">
          <div className="m-card">
            <div className="m-card__head">
              <strong>会员通知</strong>
            </div>
            {notices.map((html, index) => (
              <p
                key={`notice-${index}`}
                className="m-item__text"
                dangerouslySetInnerHTML={{ __html: html }}
              />
            ))}
            {me.message ? <p className="m-item__text">{me.message}</p> : null}
          </div>
        </section>
      ) : null}

      <section className="section">
        <SectionHeader title="我的收藏" />
        {!logged ? (
          <button type="button" className="empty-card" onClick={() => navigate('/login')}>
            <HeartIcon size={18} />
            登录后查看收藏的影片
            <ChevronRight size={14} />
          </button>
        ) : favList.length ? (
          <div className="shelf">
            {favList.map((item) => (
              <PosterCard
                key={item.id}
                video={{
                  id: item.vid,
                  name: item.v_name || item.name,
                  pic: item.v_pic || item.pic,
                  note: item.note
                }}
                variant="shelf"
                showSub={false}
              />
            ))}
          </div>
        ) : (
          <p className="muted">还没有收藏，去影片详情页点个收藏吧</p>
        )}
      </section>

      <section className="section">
        <SectionHeader title="观看记录" more={history.length ? '清空' : ''} onMore={clearAllHistory} />
        {history.length ? (
          <div className="shelf">
            {history.map((item) => (
              <PosterCard
                key={item.id}
                video={item}
                variant="shelf"
                showSub={false}
                badge={historyLabel(item)}
                progress={historyProgress(item)}
                to={historyPlayLink(item)}
              />
            ))}
          </div>
        ) : (
          <p className="muted">暂无观看记录</p>
        )}
      </section>

      {cacheSupported ? (
        <section className="section">
          <div className="m-card cache-card">
            <div className="m-card__head">
              <strong>缓存与存储</strong>
              <span>图片及静态资源当前占用 {formatCacheSize(cacheBytes)}，图片缓存上限 1GB，超出后自动清理最久未使用的内容。</span>
            </div>
            <div className="cache-card__action">
              <span>{cacheTip || '清理后下次浏览需重新加载图片'}</span>
              <button
                type="button"
                className="btn btn--ghost btn--sm"
                onClick={clearCache}
                disabled={cacheBusy}
              >
                {cacheBusy ? '清理中…' : '清空缓存'}
              </button>
            </div>
          </div>
        </section>
      ) : null}

      <section className="section section--menu">
        <Link className="menu-row" to="/member">
          <span className="menu-row__icon">
            <UserIcon size={17} />
          </span>
          会员中心
          <ChevronRight size={15} />
        </Link>
        <Link className="menu-row" to="/guestbook">
          <span className="menu-row__icon">
            <ClockIcon size={17} />
          </span>
          留言板
          <ChevronRight size={15} />
        </Link>
        {logged ? (
          <button type="button" className="menu-row menu-row--danger" onClick={logout}>
            退出登录
          </button>
        ) : null}
        <button type="button" className="menu-row" onClick={openAbout} disabled={aboutBusy}>
          <span className="menu-row__icon">
            <AlertIcon size={17} />
          </span>
          关于
          <ChevronRight size={15} />
        </button>
      </section>

      {aboutHtml !== null ? (
        <InfoDialog title="关于" html={aboutHtml} onClose={() => setAboutHtml(null)} />
      ) : null}
    </div>
  )
}

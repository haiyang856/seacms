import { useEffect, useMemo, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { apiGet, apiPost } from '../api/client'
import { useRemote } from '../api/hooks'
import PosterCard from '../components/PosterCard'
import SafeImage from '../components/SafeImage'
import SectionHeader from '../components/SectionHeader'
import { ChevronRight, ClockIcon, HeartIcon, UserIcon, InfoIcon, LogoutIcon, PaletteIcon, CheckIcon, CloseIcon } from '../components/Icons'
import InfoDialog from '../components/InfoDialog'
import { clearHistory, getHistory, historyLabel, historyPlayLink, historyProgress } from '../utils/storage'
import { initialOf } from '../utils/format'
import { THEMES, applyTheme, getThemePreference, saveThemePreference } from '../utils/theme'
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
  const [themeOpen, setThemeOpen] = useState(false)
  const [themePreference, setThemePreference] = useState(() => getThemePreference())
  const themeTriggerRef = useRef(null)
  const themeCloseRef = useRef(null)
  const cacheSupported = isCacheSupported()
  const activeTheme = THEMES.find((item) => item.id === themePreference) || THEMES[1]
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

  useEffect(() => {
    if (!themeOpen) return undefined
    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    const focusTimer = window.setTimeout(() => themeCloseRef.current?.focus(), 60)
    const onKeyDown = (event) => {
      if (event.key === 'Escape') setThemeOpen(false)
    }
    document.addEventListener('keydown', onKeyDown)
    return () => {
      window.clearTimeout(focusTimer)
      document.removeEventListener('keydown', onKeyDown)
      document.body.style.overflow = previousOverflow
      themeTriggerRef.current?.focus({ preventScroll: true })
    }
  }, [themeOpen])

  const selectTheme = (id) => {
    const next = saveThemePreference(id)
    setThemePreference(next)
    applyTheme(next)
  }

  const onThemeKeyDown = (event, index) => {
    const columns = 4
    let nextIndex = index
    if (event.key === 'ArrowRight') nextIndex = (index + 1) % THEMES.length
    else if (event.key === 'ArrowLeft') nextIndex = (index - 1 + THEMES.length) % THEMES.length
    else if (event.key === 'ArrowDown') nextIndex = (index + columns) % THEMES.length
    else if (event.key === 'ArrowUp') nextIndex = (index - columns + THEMES.length) % THEMES.length
    else if (event.key === 'Home') nextIndex = 0
    else if (event.key === 'End') nextIndex = THEMES.length - 1
    else return
    event.preventDefault()
    const nextTheme = THEMES[nextIndex]
    selectTheme(nextTheme.id)
    document.getElementById(`theme-option-${nextTheme.id}`)?.focus()
  }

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
        <button
          ref={themeTriggerRef}
          type="button"
          className="menu-row theme-menu-row"
          onClick={() => setThemeOpen(true)}
          aria-haspopup="dialog"
          aria-expanded={themeOpen}
        >
          <span className="menu-row__icon">
            <PaletteIcon size={17} />
          </span>
          主题颜色
          <span className="theme-menu-row__value">{activeTheme.name}</span>
          <ChevronRight size={15} />
        </button>
        <button type="button" className="menu-row" onClick={openAbout} disabled={aboutBusy}>
          <span className="menu-row__icon">
            <InfoIcon size={17} />
          </span>
          关于
          <ChevronRight size={15} />
        </button>
        {logged ? (
          <button type="button" className="menu-row menu-row--danger" onClick={logout}>
            <span className="menu-row__icon">
              <LogoutIcon size={17} />
            </span>
            退出登录
          </button>
        ) : null}
      </section>

      {aboutHtml !== null ? (
        <InfoDialog title="关于" html={aboutHtml} onClose={() => setAboutHtml(null)} />
      ) : null}

      {themeOpen ? (
        <div className="sheet theme-sheet" role="dialog" aria-modal="true" aria-labelledby="theme-sheet-title">
          <button type="button" className="sheet__mask" aria-label="关闭主题选择" onClick={() => setThemeOpen(false)} />
          <div className="sheet__panel">
            <header className="sheet__head">
              <div className="theme-sheet__heading">
                <h3 id="theme-sheet-title">主题颜色</h3>
                <p>点选即生效，选择会自动保存在本机</p>
              </div>
              <button
                ref={themeCloseRef}
                type="button"
                className="theme-sheet__close"
                aria-label="关闭"
                onClick={() => setThemeOpen(false)}
              >
                <CloseIcon size={17} />
              </button>
            </header>
            <div className="sheet__scroll">
              <div className="theme-grid" role="radiogroup" aria-label="选择应用主题">
                {THEMES.map((theme, index) => {
                  const selected = themePreference === theme.id
                  const previewBg =
                    theme.id === 'system'
                      ? 'linear-gradient(135deg, #101014 0 49%, #f4f6f8 51% 100%)'
                      : theme.background
                  return (
                    <button
                      key={theme.id}
                      id={`theme-option-${theme.id}`}
                      type="button"
                      role="radio"
                      aria-checked={selected}
                      tabIndex={selected ? 0 : -1}
                      className="theme-option"
                      onClick={() => selectTheme(theme.id)}
                      onKeyDown={(event) => onThemeKeyDown(event, index)}
                    >
                      <span
                        className="theme-option__preview"
                        aria-hidden="true"
                        style={{
                          '--preview-bg': previewBg,
                          '--preview-glow': theme.colors[0],
                          '--preview-c1': theme.colors[0],
                          '--preview-c2': theme.colors[1],
                          '--preview-c3': theme.colors[2]
                        }}
                      >
                        <span className="theme-option__bar" />
                        <span className="theme-option__colors">
                          {theme.colors.map((color, index) => (
                            <i key={`${theme.id}-${index}`} style={{ '--swatch': color }} />
                          ))}
                        </span>
                        {selected ? (
                          <span className="theme-option__check">
                            <CheckIcon size={11} />
                          </span>
                        ) : null}
                      </span>
                      <span className="theme-option__name">{theme.name}</span>
                    </button>
                  )
                })}
              </div>
              <p className="theme-sheet__tip">跟随系统将自动切换深浅外观；播放器内部保持原有界面，播放页其他区域随主题变化。</p>
            </div>
            <div className="sheet__foot theme-sheet__foot">
              <button type="button" className="btn btn--primary" onClick={() => setThemeOpen(false)}>
                完成
              </button>
            </div>
          </div>
        </div>
      ) : null}
    </div>
  )
}

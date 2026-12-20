import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { apiGet, apiPost } from '../api/client'
import { useRemote } from '../api/hooks'
import LoadState from '../components/LoadState'
import SafeImage from '../components/SafeImage'
import SectionHeader from '../components/SectionHeader'
import {
  AlertIcon,
  BackIcon,
  ChevronRight,
  ClockIcon,
  FilmIcon,
  FireIcon,
  HeartIcon,
  LogoutIcon,
  MicIcon,
  PlayIcon,
  SendIcon,
  StarIcon,
  TvIcon,
  UserIcon
} from '../components/Icons'
import { initialOf } from '../utils/format'
import { formatDate, MemberGate } from './member/ui'

export default function Member() {
  const navigate = useNavigate()
  const { data: me, loading, error, reload } = useRemote(
    () =>
      apiGet('myprofile').catch((err) => {
        if (err && err.code === 2001) return { login: false }
        throw err
      }),
    []
  )
  const logged = Boolean(me && me.login)
  const counts = (me && me.counts) || {}
  const pointsName = (me && me.points_name) || '积分'
  const [tip, setTip] = useState('')

  const copyText = async (text) => {
    try {
      await navigator.clipboard.writeText(text)
      setTip('已复制到剪贴板')
    } catch (err) {
      setTip(text)
    }
  }

  const removeMessage = async () => {
    try {
      await apiPost('delmessage')
      reload()
    } catch (err) {
      setTip(err.message || '删除失败')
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

  const menus = [
    { label: '基本资料', to: '/member/profile', icon: <UserIcon size={17} /> },
    { label: '我的收藏', to: '/member/favorites', icon: <StarIcon size={16} />, count: counts.favorite },
    { label: '我的评论', to: '/member/comments', icon: <MicIcon size={16} />, count: counts.comment },
    { label: '我的弹幕', to: '/member/danmaku', icon: <SendIcon size={16} /> },
    { label: '回复我的', to: '/member/replies', icon: <SendIcon size={16} /> },
    { label: '我的留言', to: '/member/guestbook', icon: <ClockIcon size={16} />, count: counts.guestbook },
    { label: '我的报错', to: '/member/errors', icon: <AlertIcon size={16} />, count: counts.error },
    { label: '视频购买', to: '/member/buys', icon: <FilmIcon size={16} />, count: counts.buy },
    { label: '会员购买', to: '/member/vip', icon: <FireIcon size={16} />, count: counts.vipbuy },
    { label: '充值中心', to: '/member/recharge', icon: <PlayIcon size={16} /> }
  ]
  if (me && me.fx_enabled) {
    menus.push({ label: '分销中心', to: '/member/distribution', icon: <TvIcon size={16} /> })
  }
  if (me && me.sso_enabled) {
    menus.push({ label: '账号绑定', to: '/member/bind', icon: <TvIcon size={16} /> })
  }

  return (
    <div className="page page--member">
      <header className="article-nav">
        <button type="button" className="icon-btn" onClick={() => navigate(-1)} aria-label="返回">
          <BackIcon size={20} />
        </button>
        <span>会员中心</span>
        <span className="article-nav__right" />
      </header>

      <LoadState loading={loading} error={error} onRetry={reload}>
        {logged ? (
          <>
            <section className="member-card">
              <div className="member-card__avatar">
                {me.pic ? (
                  <SafeImage src={me.pic} alt={me.username} loading="eager" />
                ) : (
                  <span>{initialOf(me.username)}</span>
                )}
              </div>
              <div className="member-card__main">
                <h1>{me.username}</h1>
                <span className="member-card__badge">{me.group_name || '注册用户'}</span>
              </div>
              <div className="member-card__stats">
                <Link to="/member/recharge">
                  <strong>{me.points || 0}</strong>
                  <span>{pointsName}</span>
                </Link>
                <Link to="/member/favorites">
                  <strong>{counts.favorite || 0}</strong>
                  <span>收藏</span>
                </Link>
              </div>
            </section>

            {me.message ? (
              <section className="section">
                <div className="m-card">
                  <div className="m-card__head">
                    <strong>站内消息</strong>
                  </div>
                  <p className="m-item__text">{me.message}</p>
                  <button type="button" className="btn btn--ghost btn--sm" onClick={removeMessage}>
                    删除消息
                  </button>
                </div>
              </section>
            ) : null}

            <section className="section">
              <div className="m-stat-grid">
                <Link to="/member/comments">
                  <strong>{counts.comment || 0}</strong>
                  <span>评论</span>
                </Link>
                <Link to="/member/guestbook">
                  <strong>{counts.guestbook || 0}</strong>
                  <span>留言</span>
                </Link>
                <Link to="/member/errors">
                  <strong>{counts.error || 0}</strong>
                  <span>报错</span>
                </Link>
                <Link to="/member/buys">
                  <strong>{counts.buy || 0}</strong>
                  <span>已购</span>
                </Link>
                <Link to="/member/danmaku">
                  <strong>{counts.danmaku || 0}</strong>
                  <span>弹幕</span>
                </Link>
                <Link to="/member/profile">
                  <strong>{me.logincount || 0}</strong>
                  <span>登录次数</span>
                </Link>
              </div>
            </section>

            <section className="section">
              <SectionHeader title="账户信息" />
              <div className="member-info">
                <div>
                  <span>邮箱</span>
                  <strong>{me.email || '未绑定'}</strong>
                </div>
                <div>
                  <span>手机</span>
                  <strong>{me.phone || '未绑定'}</strong>
                </div>
                <div>
                  <span>VIP 到期</span>
                  <strong>{me.vipendtime ? formatDate(me.vipendtime) : '未开通'}</strong>
                </div>
                <div>
                  <span>注册时间</span>
                  <strong>{formatDate(me.regtime)}</strong>
                </div>
              </div>
            </section>

            {me.promolink ? (
              <section className="section">
                <div className="m-invite">
                  <div className="m-invite__row">
                    <span>推广链接</span>
                    <strong className="m-ellipsis">{me.promolink}</strong>
                    <button type="button" className="btn btn--ghost btn--sm" onClick={() => copyText(me.promolink)}>
                      复制
                    </button>
                  </div>
                  {tip ? <p className="m-ok">{tip}</p> : null}
                </div>
              </section>
            ) : null}

            <section className="section section--menu m-menu">
              {menus.map((item) => (
                <Link className="menu-row" to={item.to} key={item.to}>
                  <span className="menu-row__icon">{item.icon}</span>
                  <span className="m-menu__label">{item.label}</span>
                  {item.count ? <span className="m-menu__count">{item.count}</span> : null}
                  <ChevronRight size={15} />
                </Link>
              ))}
              <button type="button" className="menu-row menu-row--danger" onClick={logout}>
                <span className="menu-row__icon">
                  <LogoutIcon size={16} />
                </span>
                退出登录
              </button>
            </section>
          </>
        ) : (
          <MemberGate text="登录后可查看会员资料、收藏与订单" />
        )}
      </LoadState>
    </div>
  )
}

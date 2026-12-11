import React, { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useApp } from '../context/AppContext'
import Icon from '../components/Icon'
import Section from '../components/Section'
import Modal from '../components/Modal'
import AuthForms from '../components/AuthForms'
import { EmptyState } from '../components/States'

export default function Mine() {
  const { member, authChecking, logout, favoriteItems, history, clearHistory, clearFavorites, site } = useApp()
  const [authMode, setAuthMode] = useState(null)
  const [confirm, setConfirm] = useState('')
  const navigate = useNavigate()
  const historyItems = Object.values(history).sort((a, b) => b.updated - a.updated)
  return <div className="page-container">
    <section className="mine-profile">
      <div className="profile-avatar">{member?.username?.slice(0, 1).toUpperCase() || 'T'}</div>
      <div className="profile-copy">
        <h1>{member?.username || '访客用户'}</h1>
        <p>{member ? `${member.group_name || '注册会员'} · 账号收藏与网站同步` : '可使用本机收藏与续播，登录后同步海洋 CMS 账号收藏。'}</p>
      </div>
      <div className="profile-stats">
        <div className="profile-stat"><strong>{historyItems.length}</strong><span>本机观看</span></div>
        <div className="profile-stat"><strong>{favoriteItems.length}</strong><span>{member ? '账号收藏' : '本机收藏'}</span></div>
        <div className="profile-stat"><strong>{site?.total_video ? Number(site.total_video).toLocaleString('zh-CN') : '—'}</strong><span>站点影片</span></div>
      </div>
      <div className="profile-account-action">
        {member ? <button className="btn btn-quiet btn-small focusable" type="button" onClick={logout} data-focus-key="logout-button"><Icon name="logout" size={17} />退出登录</button> : <span className="profile-auth-buttons"><button className="btn btn-quiet btn-small focusable" type="button" onClick={() => setAuthMode('register')} data-focus-key="register-button"><Icon name="plus" size={17} />注册</button><button className="btn btn-primary btn-small focusable" type="button" onClick={() => setAuthMode('login')} data-focus-key="login-button"><Icon name="user" size={17} />{authChecking ? '检查登录…' : '登录'}</button></span>}
      </div>
    </section>
    <div className="mine-grid">
      <Link className="mine-shortcut focusable" to="/library" data-focus-key="mine-library"><span className="shortcut-icon"><Icon name="grid" /></span><div><h2>浏览片库</h2><p>按真实频道、地区、年份与题材筛选</p></div><Icon name="right" size={20} /></Link>
      <Link className="mine-shortcut focusable" to="/settings" data-focus-key="mine-settings"><span className="shortcut-icon"><Icon name="settings" /></span><div><h2>播放与偏好设置</h2><p>自动连播、首页轮播与减少动态效果</p></div><Icon name="right" size={20} /></Link>
    </div>
    <section className="mine-section">
      <div className="section-head" style={{ padding: 0, marginBottom: 16 }}><div className="section-title-wrap"><h2 className="section-title">继续观看</h2><span className="section-subtitle">{historyItems.length ? '按影片与线路分别保存进度' : '还没有本机观看记录'}</span></div>{historyItems.length ? <button className="text-button focusable" type="button" onClick={() => setConfirm('history')} data-focus-key="clear-history">清空记录</button> : null}</div>
      {historyItems.length ? <div className="rail" data-rail="mine-history" style={{ paddingLeft: 0, paddingRight: 0 }}>{historyItems.map((video) => <HistoryCard key={video.id} video={video} />)}</div> : <EmptyState title="还没有继续观看的影片" description="播放一部影片后，进度会自动保存在当前电视浏览器。" actionLabel="去发现影片" onAction={() => navigate('/library')} />}
    </section>
    <section className="mine-section">
      <div className="section-head" style={{ padding: 0, marginBottom: 16 }}><div className="section-title-wrap"><h2 className="section-title">我的收藏</h2><span className="section-subtitle">{member ? `来自海洋 CMS 账号${favoriteItems.length >= 100 ? '，仅显示最近100条' : ''}` : '仅保存在当前设备，最多保留200部'}</span></div>{!member && favoriteItems.length ? <button className="text-button focusable" type="button" onClick={() => setConfirm('favorites')} data-focus-key="clear-favorites">清空收藏</button> : null}</div>
      {favoriteItems.length ? <div className="rail" data-rail="mine-favorites" style={{ paddingLeft: 0, paddingRight: 0 }}>{favoriteItems.map((video) => <FavoriteCard key={video.id} video={video} />)}</div> : <EmptyState title="收藏夹还是空的" description={member ? '在影片详情页选择“加入收藏”，即可同步到账号。' : '游客收藏仅保存在本机；登录后可同步到网站账号。'} actionLabel="浏览精选影片" onAction={() => navigate('/')} />}
    </section>
    {authMode ? <AuthForms initialMode={authMode} onClose={() => setAuthMode(null)} /> : null}
    {confirm ? <Modal title={confirm === 'history' ? '清空本机观看记录？' : '清空本机收藏？'} description="此操作只影响当前电视浏览器，不会删除海洋 CMS 账号数据。" onClose={() => setConfirm('')} footer={<><button className="btn btn-quiet focusable" type="button" onClick={() => setConfirm('')}>取消</button><button className="btn btn-danger focusable" type="button" onClick={() => { if (confirm === 'history') clearHistory(); else clearFavorites(); setConfirm('') }} data-autofocus>确认清空</button></>} /> : null}
  </div>
}

function HistoryCard({ video }) {
  const percent = video.duration ? Math.min(100, video.position / video.duration * 100) : 0
  const to = video.source !== undefined ? `/play/${video.id}/${video.source}/${video.episode}` : `/detail/${video.id}`
  return <Link className="poster-card focusable" to={to} data-focus-key={`mine-history-${video.id}`}>
    <div className="poster-visual"><img src={video.pic} alt="" loading="lazy" onError={(e) => { e.currentTarget.style.display = 'none' }} />{percent > 1 ? <span className="poster-progress"><span style={{ width: `${percent}%` }} /></span> : null}<span className="poster-resume"><Icon name="play" size={15} />{video.episodeName || '继续观看'}</span></div>
    <div className="poster-info"><h3 className="poster-title">{video.title}</h3><p className="poster-meta"><span>{video.episodeName || '本机播放记录'}</span>{video.position ? <span>已看 {Math.floor(video.position / 60)} 分钟</span> : null}</p></div>
  </Link>
}

function FavoriteCard({ video }) {
  return <Link className="poster-card focusable" to={`/detail/${video.id}`} data-focus-key={`mine-favorites-${video.id}`}>
    <div className="poster-visual"><img src={video.pic} alt="" loading="lazy" onError={(e) => { e.currentTarget.style.display = 'none' }} /><span className="poster-rating">{video.score > 0 ? video.score.toFixed(1) : '收藏'}</span></div>
    <div className="poster-info"><h3 className="poster-title">{video.title}</h3><p className="poster-meta"><span>{video.typeName || '影视'}</span><span>{video.year || ''}</span></p></div>
  </Link>
}

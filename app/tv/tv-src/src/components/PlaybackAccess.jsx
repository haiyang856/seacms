import React, { useEffect, useState } from 'react'
import Modal from './Modal'
import Icon from './Icon'
import { resolveAsset } from '../api/client'
import { episodeBadge, formatTrialCountdown } from '../utils/access'

export function EpisodeAccessBadge({ access, sourceIndex, episodeIndex }) {
  const wantedSource = Math.max(0, Number(sourceIndex) || 0)
  const source = access?.sources?.find((item) => Number(item.index) === wantedSource) || access?.sources?.[wantedSource] || access?.sources?.[0]
  const episode = source?.episodes?.find((item) => Number(item.index) === Number(episodeIndex))
  const badge = episodeBadge(access, episode)
  if (!badge) return null
  return <span className={`episode-badge episode-badge--${badge.type} episode-${badge.type}-badge`}>{badge.label}</span>
}

export function TrialCountdown({ seconds }) {
  if (!(seconds > 0)) return null
  return <div className="player-trial-countdown" role="status" aria-live="off"><Icon name="clock" size={16} />试看剩余 {formatTrialCountdown(seconds)}</div>
}

function PasswordQr({ access, videoId }) {
  const initial = resolveAsset(access?.password_qr || '/pic/ewm.png')
  const fallback = resolveAsset('/pic/ewm.png')
  const [src, setSrc] = useState(initial)
  useEffect(() => setSrc(initial), [initial])
  return <div className="play-password-qr">
    <img src={src} alt="扫码关注公众号获取播放密码" onError={() => { if (src !== fallback) setSrc(fallback) }} />
    <p>扫码关注公众号<br />回复影片编号 <strong>{videoId}</strong> 获取密码</p>
  </div>
}

export function PasswordModal({ videoId, access, password, setPassword, busy, error, onSubmit, onBack }) {
  return <Modal
    title="本集受播放密码保护"
    description="请输入播放密码，验证通过后即可观看；会员权益不免除独立密码。"
    onClose={onBack}
    hideClose
    className="player-access-modal"
  >
    <div className="play-password-layout">
      <form className="play-password-form" onSubmit={onSubmit}>
        <label htmlFor="tv-play-password">播放密码</label>
        <input id="tv-play-password" className="focusable" type="password" maxLength={30} autoComplete="off" value={password} onChange={(event) => setPassword(event.target.value)} placeholder="请输入播放密码" data-autofocus data-focus-key="play-password-input" />
        {error ? <p className="form-error" role="alert">{error}</p> : null}
        <p className="play-password-tip">没有密码？请扫码关注公众号，回复影片编号 <strong>{videoId}</strong> 获取。</p>
        <div className="access-actions-row" style={{ marginTop: '1rem' }}>
          <button className="btn btn-primary focusable" type="submit" disabled={busy} data-focus-key="play-password-submit">{busy ? '验证中…' : '确认解锁'}</button>
          <button className="btn btn-quiet focusable" type="button" onClick={onBack} data-focus-key="play-password-back">返回详情</button>
        </div>
      </form>
      <PasswordQr access={access} videoId={videoId} />
    </div>
  </Modal>
}

export function PurchaseModal({ videoId, episodeName, access, price, busy, error, loggedIn, onBuy, onRecharge, onVip, onLogin, onBack, onDismiss, hideClose = false, trialMode = false }) {
  const pointsName = access?.points_name || '积分'
  const balance = Number(access?.points || 0)
  const insufficient = loggedIn && balance < price
  return <Modal
    title={trialMode ? '试看已结束，购买观看完整版' : '本集需要购买后观看'}
    description={`${episodeName || '当前剧集'} · 影片编号 ${videoId}`}
    onClose={onDismiss || onBack}
    hideClose={hideClose}
    className="player-access-modal"
  >
    <div className="access-price-card">
      <strong>{price} <small style={{ fontSize: '.8rem' }}>{pointsName}</small></strong>
      <span>购买后可观看本集完整内容，同一影片不同集按集购买</span>
    </div>
    <p className="access-balance-line">{loggedIn ? `当前余额 ${balance} ${pointsName}${insufficient ? '，余额不足' : ''}` : '请先登录后购买'}</p>
    {error ? <p className="form-error" role="alert" style={{ textAlign: 'center' }}>{error}</p> : null}
    <div className="access-actions-row" style={{ marginTop: '1.1rem' }}>
      {!loggedIn ? <button className="btn btn-primary focusable" type="button" onClick={onLogin} data-autofocus data-focus-key="buy-login">登录后购买</button> : <>
        <button className="btn btn-primary focusable" type="button" onClick={onBuy} disabled={busy} data-autofocus data-focus-key="buy-episode">{busy ? '支付中…' : insufficient ? `余额不足，去充值` : `确认支付 ${price} ${pointsName}`}</button>
        {!insufficient ? <button className="btn btn-quiet focusable" type="button" onClick={onVip} data-focus-key="buy-vip">开通会员</button> : null}
      </>}
      <button className="btn btn-quiet focusable" type="button" onClick={onBack} data-focus-key="buy-back-detail">返回详情</button>
    </div>
  </Modal>
}

export function AccessLockedOverlay({ onBuy, onPassword, passwordRequired }) {
  return <div className="player-error player-access-static">
    <Icon name={passwordRequired ? 'shield' : 'lock'} size={40} />
    <h2>{passwordRequired ? '本集需要播放密码' : '购买后观看完整内容'}</h2>
    <p>试看尚未开始或已结束，解锁后可继续播放。</p>
    <div>
      <button className="btn btn-primary focusable" type="button" onClick={passwordRequired ? onPassword : onBuy} data-focus-key="access-open-gate">{passwordRequired ? '输入播放密码' : '查看购买选项'}</button>
    </div>
  </div>
}

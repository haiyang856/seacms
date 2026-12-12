import { useEffect, useState } from 'react'
import { resolveAsset } from '../api/client'
import { episodeAccess, episodeBadge } from '../utils/access'

const FALLBACK_QR = '/pic/ewm.png'

function GateQr({ qr }) {
  const primary = resolveAsset(qr || FALLBACK_QR)
  const fallback = resolveAsset(FALLBACK_QR)
  const [src, setSrc] = useState(primary)
  const [failed, setFailed] = useState(false)

  useEffect(() => {
    setSrc(primary)
    setFailed(false)
  }, [primary])

  if (failed) {
    return (
      <div className="play-gate__qr play-gate__qr--empty">
        <span>二维码暂不可用</span>
      </div>
    )
  }

  return (
    <img
      className="play-gate__qr"
      src={src}
      alt="公众号二维码"
      onError={() => {
        if (src !== fallback) {
          setSrc(fallback)
        } else {
          setFailed(true)
        }
      }}
    />
  )
}

export function EpisodeGateBadge({ access, sourceIndex, episodeIndex }) {
  const info = episodeAccess(access, sourceIndex, episodeIndex)
  const badge = episodeBadge(access, info)
  if (!badge) return null

  return (
    <span className={`episode-badge episode-badge--${badge.type}`}>{badge.label}</span>
  )
}

export function PasswordGate({
  id,
  qr,
  busy = false,
  error = '',
  onUnlock,
  onBack
}) {
  const [password, setPassword] = useState('')

  const submit = (event) => {
    event.preventDefault()
    if (busy || !password.trim()) return
    onUnlock(password.trim())
  }

  return (
    <div className="play-gate play-gate--password" role="dialog" aria-label="播放密码">
      <div className="play-gate__inner">
        <GateQr qr={qr} />
        <p className="play-gate__title">扫码关注公众号，回复影片编号 {id} 获取密码</p>
        <form className="play-gate__password-form" onSubmit={submit}>
          <input
            type="password"
            value={password}
            maxLength={64}
            autoComplete="off"
            placeholder="请输入播放密码"
            aria-label="播放密码"
            onChange={(event) => setPassword(event.target.value)}
          />
          {error ? <p className="play-gate__error">{error}</p> : null}
          <div className="play-gate__password-actions">
            <button
              type="submit"
              className="btn btn--primary play-gate__btn"
              disabled={busy || !password.trim()}
            >
              {busy ? '解锁中…' : '确认解锁'}
            </button>
            <button
              type="button"
              className="btn btn--ghost play-gate__btn"
              onClick={onBack}
            >
              返回详情
            </button>
          </div>
        </form>
      </div>
    </div>
  )
}

export function PurchaseGate({
  episode,
  access,
  busy = false,
  error = '',
  onBuy,
  onLogin,
  onRecharge,
  onVip,
  onBack
}) {
  const loggedIn = Boolean(access && access.logged_in)
  const pointsName = (access && access.points_name) || '积分'
  const price = Math.max(0, Number((episode && episode.price) || (access && access.money) || 0))
  const balance = Math.max(0, Number(access && access.points) || 0)

  return (
    <div className="play-gate play-gate--purchase" role="dialog" aria-label="购买本集">
      <div className="play-gate__inner">
        <p className="play-gate__title">
          {price > 0 ? `本集需 ${price} ${pointsName}购买` : '购买后观看完整本集'}
        </p>
        <p className="play-gate__balance">
          {`当前余额：${loggedIn ? `${balance} ${pointsName}` : '登录后可见'}`}
        </p>
        {error ? <p className="play-gate__error">{error}</p> : null}
        <button
          type="button"
          className="btn btn--primary play-gate__buy"
          disabled={busy}
          onClick={loggedIn ? onBuy : onLogin}
        >
          {busy ? '购买中…' : `确认购买${price > 0 ? ` · ${price} ${pointsName}` : ''}`}
        </button>
        <div className="play-gate__purchase-links">
          <button type="button" onClick={onRecharge}>去充值</button>
          <button type="button" onClick={onVip}>开通会员</button>
          <button type="button" onClick={onBack}>返回详情</button>
        </div>
      </div>
    </div>
  )
}

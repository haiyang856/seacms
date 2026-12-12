import React, { useCallback, useEffect, useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import QRCode from 'qrcode'
import { apiGet, apiPost } from '../api/client'
import { useApp } from '../context/AppContext'
import Icon from '../components/Icon'
import Modal from '../components/Modal'
import { focusByKey } from '../utils/focus'

const MONTHS = [[1, '1个月'], [3, '3个月'], [6, '6个月'], [12, '12个月']]
const AMOUNTS = [10, 30, 50, 100, 200, 500]

function money(value) {
  const number = Number(value)
  return Number.isFinite(number) ? number : 0
}

export default function MemberCenter() {
  const { member, authChecking, refreshMember, showToast } = useApp()
  const navigate = useNavigate()
  const [tab, setTab] = useState('vip')
  const [pointsName, setPointsName] = useState(member?.points_name || '积分')
  const [balance, setBalance] = useState(Number(member?.points || 0))

  useEffect(() => {
    if (member) {
      setBalance(Number(member.points || 0))
      if (member.points_name) setPointsName(member.points_name)
    }
  }, [member])

  const updateBalance = useCallback((value, name) => {
    const nextBalance = Number(value)
    const nextName = name || ''
    setBalance((prev) => Number.isFinite(nextBalance) && prev !== nextBalance ? nextBalance : prev)
    setPointsName((prev) => nextName && prev !== nextName ? nextName : prev)
  }, [])
  const syncMember = useCallback(async (value, name) => {
    updateBalance(value, name)
    await refreshMember()
  }, [updateBalance, refreshMember])

  if (authChecking) return <div className="page-container"><div className="empty-state"><span className="spinner" /><p>正在读取会员资料…</p></div></div>
  if (!member) return <div className="page-container"><div className="empty-state"><span className="empty-icon"><Icon name="user" size={34} /></span><h2>请先登录</h2><p>登录后可购买会员、充值并查看视频购买权益。</p><button className="btn btn-primary focusable" type="button" onClick={() => navigate('/mine')} data-autofocus>前往我的页面登录</button></div></div>

  return <div className="page-container member-center-page">
    <div className="page-intro member-center-intro">
      <div><span className="eyebrow">MEMBERSHIP & WALLET</span><h1 style={{ marginTop: 14 }}>会员与充值</h1><p>{member.username} · {member.group_name || '注册会员'}</p></div>
      <div className="tv-wallet-balance"><span>当前{pointsName}</span><strong>{balance.toLocaleString('zh-CN')}</strong><small>{member.vipendtime ? `VIP 至 ${new Date(member.vipendtime * 1000).toLocaleDateString('zh-CN')}` : '尚未开通 VIP'}</small></div>
    </div>
    <div className="member-center-tabs" role="tablist" aria-label="会员与充值功能">
      {[['vip', '会员组购买', 'trophy'], ['danmaku', '我的弹幕', 'comment'], ['card', '卡密充值', 'shield'], ['online', '在线充值', 'plus']].map(([key, label, icon]) => <button key={key} type="button" role="tab" aria-selected={tab === key} className={`focusable${tab === key ? ' is-selected' : ''}`} onClick={() => setTab(key)} data-focus-key={`member-tab-${key}`}><Icon name={icon} size={19} />{label}</button>)}
    </div>
    {tab === 'vip' ? <VipPanel pointsName={pointsName} balance={balance} onBalance={updateBalance} onPurchased={syncMember} showToast={showToast} /> : null}
    {tab === 'danmaku' ? <MyDanmakuPanel navigate={navigate} /> : null}
    {tab === 'card' ? <CardPanel pointsName={pointsName} onBalance={syncMember} showToast={showToast} /> : null}
    {tab === 'online' ? <OnlinePanel pointsName={pointsName} balance={balance} onBalance={updateBalance} onPurchased={syncMember} showToast={showToast} /> : null}
  </div>
}

function MyDanmakuPanel({ navigate }) {
  const [page, setPage] = useState(1)
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  useEffect(() => {
    let alive = true
    setLoading(true); setError('')
    apiGet('danmakemine', { page, limit: 20 }, { cache: 0 }).then((result) => { if (alive) setData(result) }).catch((err) => { if (alive) setError(err.message || '读取失败') }).finally(() => { if (alive) setLoading(false) })
    return () => { alive = false }
  }, [page])
  const status = ['待审核', '已通过', '已驳回', '举报隐藏']
  return <section className="member-panel">
    <div className="member-panel-head"><div><h2>我的弹幕</h2><p>共 {data?.total || 0} 条，审核状态仅自己可见。</p></div></div>
    {loading ? <div className="empty-state"><span className="spinner" /></div> : null}
    {error ? <p className="form-error">{error}</p> : null}
    {!loading && !data?.items?.length ? <div className="empty-state"><h3>还没有发送过弹幕</h3></div> : null}
    <div className="tv-my-danmaku-list">{(data?.items || []).map((item) => <article key={item.cid} className="tv-my-danmaku-row">
      <div><h3>{item.video_title || '影片已删除'}</h3><p>{item.text}</p><small>{new Date(item.send_time * 1000).toLocaleString('zh-CN')} · 播放点 {Math.floor(item.time / 60)}:{String(Math.floor(item.time % 60)).padStart(2, '0')}</small>{item.reason && item.status !== 1 ? <small>原因：{item.reason}</small> : null}</div>
      <span className={`m-tag${item.status === 1 ? ' is-ok' : ' is-wait'}`}>{status[item.status] || '未知'}</span>
      {item.vid > 0 ? <button className="btn btn-quiet focusable" type="button" onClick={() => navigate(`/play/${item.vid}/${item.source_no || 0}/${item.episode_no || 0}?dmtime=${Math.round(item.time)}`)}>跳转播放</button> : null}
    </article>)}</div>
    {data?.pages > 1 ? <div className="tv-pager"><button className="btn focusable" disabled={page <= 1} onClick={() => setPage((p) => Math.max(1, p - 1))}>上一页</button><span>{page} / {data.pages}</span><button className="btn focusable" disabled={page >= data.pages} onClick={() => setPage((p) => Math.min(data.pages, p + 1))}>下一页</button></div> : null}
  </section>
}

function VipPanel({ pointsName, balance, onBalance, onPurchased, showToast }) {
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [selected, setSelected] = useState(null)
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState('')
  const load = useCallback(() => {
    setError('')
    apiGet('vipgroups', {}, { cache: 0 }).then((result) => {
      setData(result)
      if (result?.points_name) onBalance(result.points, result.points_name)
    }).catch((err) => setError(err.message || '会员组读取失败'))
  }, []) // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(load, [load])

  const confirmBuy = async () => {
    if (!selected || busy) return
    setBusy(true)
    setMessage('')
    try {
      await apiPost('buyvip', { gid: selected.group.gid, mon: selected.mon })
      setMessage(`「${selected.group.name}」${MONTHS.find((item) => item[0] === selected.mon)[1]}开通成功`)
      showToast('会员开通成功')
      setSelected(null)
      load()
      await onPurchased()
    } catch (err) {
      setMessage(err.message || '开通失败')
    } finally {
      setBusy(false)
    }
  }

  return <section className="member-panel">
    <div className="member-panel-head"><div><h2>选择会员组与时长</h2><p>使用{pointsName}支付；会员权限以网站会员组配置为准。</p></div><button className="btn btn-quiet btn-small focusable" type="button" onClick={load} data-focus-key="vip-refresh"><Icon name="refresh" size={16} />刷新</button></div>
    {error ? <p className="form-error">{error}</p> : null}
    {!data && !error ? <div className="empty-state"><span className="spinner" /><p>正在读取会员组…</p></div> : null}
    <div className="tv-vip-grid">
      {(data?.groups || []).map((group) => <article className="tv-vip-card" key={group.gid}>
        <div className="tv-vip-title"><h3>{group.name}</h3><span>{group.upgrade} {pointsName}/月起</span></div>
        <div className="tv-vip-months">{MONTHS.map(([mon, label]) => {
          const price = Number(group.prices?.[String(mon)] || 0)
          return <button type="button" key={mon} className={`tv-vip-plan focusable${balance < price ? ' is-insufficient' : ''}`} onClick={() => setSelected({ group, mon, price })} data-focus-key={`vip-${group.gid}-${mon}`}>
            <span>{label}</span><strong>{price.toLocaleString('zh-CN')}</strong><small>{pointsName}{balance < price ? ' · 余额不足' : ''}</small>
          </button>
        })}</div>
      </article>)}
      {data && !data.groups?.length ? <div className="empty-state"><h3>暂无可购买会员组</h3><p>请联系管理员配置会员组价格。</p></div> : null}
    </div>
    {message ? <p className="member-inline-message" role="status">{message}</p> : null}
    {selected ? <Modal title="确认开通会员" description={`${selected.group.name} · ${MONTHS.find((item) => item[0] === selected.mon)[1]}`} onClose={() => !busy && setSelected(null)} footer={<>
      <button className="btn btn-quiet focusable" type="button" onClick={() => setSelected(null)} disabled={busy}>取消</button>
      <button className="btn btn-primary focusable" type="button" onClick={confirmBuy} disabled={busy} data-autofocus>{busy ? '支付中…' : `确认支付 ${selected.price} ${pointsName}`}</button>
    </>}>
      <div className="purchase-confirm"><p>开通后将从当前余额扣除 <strong>{selected.price}</strong> {pointsName}。</p><p>当前余额：{balance} {pointsName}{balance < selected.price ? '，余额不足，请先充值。' : ''}</p>{balance < selected.price ? <button className="btn btn-quiet focusable" type="button" onClick={() => { setSelected(null); focusByKey('member-tab-online') }}>去充值</button> : null}</div>
    </Modal> : null}
  </section>
}

function CardPanel({ pointsName, onBalance, showToast }) {
  const [key, setKey] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [success, setSuccess] = useState('')
  const submit = async (event) => {
    event?.preventDefault()
    const value = key.trim()
    if (!value) { setError('请输入充值卡卡号'); return }
    if (busy) return
    setBusy(true)
    setError('')
    setSuccess('')
    try {
      const result = await apiPost('rechargecard', { key: value })
      setSuccess(`充值成功：${result.points} ${pointsName}已到账，当前余额 ${result.balance} ${pointsName}`)
      setKey('')
      onBalance(result.balance, pointsName)
      showToast('卡密充值成功')
    } catch (err) {
      setError(err.message || '充值失败')
    } finally {
      setBusy(false)
    }
  }
  return <section className="member-panel card-panel">
    <div className="member-panel-head"><div><h2>卡密充值</h2><p>输入网站发行的充值卡卡号，成功后{pointsName}立即到账。</p></div><Icon name="shield" size={30} /></div>
    <form className="tv-card-form" onSubmit={submit}>
      <label htmlFor="tv-card-key">充值卡卡号</label>
      <input id="tv-card-key" className="focusable" value={key} onChange={(e) => setKey(e.target.value)} maxLength={80} autoComplete="off" placeholder="请输入充值卡卡号" data-focus-key="card-key" />
      {error ? <p className="form-error" role="alert">{error}</p> : null}
      {success ? <p className="member-inline-message is-success" role="status">{success}</p> : null}
      <button className="btn btn-primary focusable" type="submit" disabled={busy} data-focus-key="card-submit">{busy ? '正在充值…' : '确认充值'}</button>
    </form>
  </section>
}

function OnlinePanel({ pointsName, balance, onBalance, onPurchased, showToast }) {
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [amount, setAmount] = useState('30')
  const [custom, setCustom] = useState('')
  const [channelKey, setChannelKey] = useState('')
  const [busy, setBusy] = useState(false)
  const [order, setOrder] = useState(null)
  const [orderError, setOrderError] = useState('')
  const [qr, setQr] = useState('')
  const [checking, setChecking] = useState(false)
  const checkingRef = useRef(false)
  const paidNotifiedRef = useRef('')
  const channels = data?.channels || []
  const selected = channels.find((item) => `${item.channel}|${item.sub || ''}` === channelKey) || channels[0]
  const actualAmount = custom !== '' ? custom : amount
  const ratio = selected?.currency === 'USDT' ? Number(data?.usdt_points || 0) : Number(data?.points_per_yuan || 0)
  const numericAmount = Number(actualAmount)
  const min = Number(data?.min || 0)
  const max = Number(data?.max || 0)
  const validAmount = Number.isFinite(numericAmount) && numericAmount >= min && numericAmount <= max
  const estimate = validAmount && ratio > 0 ? Math.floor(numericAmount * ratio) : 0

  const load = useCallback(() => {
    setError('')
    apiGet('paychannels', {}, { cache: 0 }).then((result) => {
      setData(result)
      if (result?.points_name) onBalance(result.points, result.points_name)
      const first = result?.channels?.[0]
      if (first) setChannelKey(`${first.channel}|${first.sub || ''}`)
    }).catch((err) => setError(err.message || '支付方式读取失败'))
  }, []) // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(load, [load])

  const checkOrder = useCallback(async (orderno, silent = false) => {
    if (!orderno || checkingRef.current) return
    checkingRef.current = true
    if (!silent) setChecking(true)
    try {
      const result = await apiGet('paystatus', { orderno }, { cache: 0 })
      setOrder((prev) => ({ ...(prev || {}), ...result }))
      if (result.paid && paidNotifiedRef.current !== orderno) {
        paidNotifiedRef.current = orderno
        onPurchased(result.points_balance, result.points_name || pointsName)
        showToast(`支付成功，${result.points} ${pointsName}已到账`)
      }
      return result
    } catch (err) {
      if (!silent) setOrderError(err.message || '订单状态查询失败')
    } finally {
      checkingRef.current = false
      if (!silent) setChecking(false)
    }
  }, [onPurchased, pointsName, showToast])

  // 支付期间低速轮询；订单支付成功后停止。
  useEffect(() => {
    if (!order?.orderno || order.paid) return undefined
    const timer = window.setInterval(() => { checkOrder(order.orderno, true) }, 6000)
    return () => window.clearInterval(timer)
  }, [order?.orderno, order?.paid, checkOrder])

  const paymentText = order?.code_url || order?.url || ''
  useEffect(() => {
    let alive = true
    setQr('')
    if (!paymentText) return undefined
    QRCode.toDataURL(paymentText, { width: 360, margin: 1, color: { dark: '#111318', light: '#ffffff' } })
      .then((image) => { if (alive) setQr(image) }).catch(() => {})
    return () => { alive = false }
  }, [paymentText])

  const submit = async () => {
    if (!selected) { setOrderError('请选择支付方式'); return }
    if (!validAmount) { setOrderError(`请输入 ${min} - ${max} 之间的有效金额`); return }
    if (busy) return
    setBusy(true)
    setOrderError('')
    setOrder(null)
    try {
      const result = await apiPost('paycreate', { amount: numericAmount, channel: selected.channel, sub: selected.sub || '' })
      setOrder(result)
    } catch (err) {
      setOrderError(err.message || '发起支付失败')
    } finally {
      setBusy(false)
    }
  }

  if (order) return <section className="member-panel tv-payment-order">
    <div className="member-panel-head"><div><h2>{order.paid ? '支付已完成' : '等待支付'}</h2><p>订单 {order.orderno} · {order.amount} {order.currency} · 预计/订单{pointsName} {order.points}</p></div><span className={`pay-status${order.paid ? ' is-paid' : ''}`}>{order.status_name || (order.paid ? '已支付' : '待支付')}</span></div>
    <div className="tv-payment-body">
      {order.paid ? <div className="payment-success"><Icon name="check" size={54} /><h3>{order.points} {pointsName}已到账</h3><p>当前余额 {balance} {pointsName}</p></div> : <>
        {qr ? <div className="tv-pay-qr"><img src={qr} alt="手机扫码支付" /><span>使用手机扫码完成支付</span></div> : <div className="tv-pay-qr tv-pay-qr-empty"><Icon name="grid" size={42} /><span>当前支付渠道未提供二维码</span></div>}
        <div className="tv-pay-guide"><h3>请在手机上完成付款</h3><p>支付完成后点击“刷新支付状态”。未到账前请勿重复创建订单。</p>{order.url ? <a className="btn btn-quiet focusable" href={order.url} target="_blank" rel="noreferrer" data-focus-key="pay-open-url">打开收银台</a> : null}{order.html ? <PaymentHtml html={order.html} /> : null}<button className="btn btn-primary focusable" type="button" onClick={() => checkOrder(order.orderno)} disabled={checking} data-autofocus data-focus-key="pay-check">{checking ? '查询中…' : '我已完成支付，刷新状态'}</button><button className="btn btn-quiet focusable" type="button" onClick={() => setOrder(null)} data-focus-key="pay-back">返回充值设置</button>{orderError ? <p className="form-error">{orderError}</p> : null}</div>
      </>}
    </div>
  </section>

  return <section className="member-panel online-panel">
    <div className="member-panel-head"><div><h2>在线充值</h2><p>{data?.points_per_yuan ? `1 元 = ${data.points_per_yuan} ${pointsName}` : '支付比例以网站配置为准'}，实际到账按订单计算。</p></div><span className="wallet-inline">余额 <strong>{balance}</strong> {pointsName}</span></div>
    {error ? <p className="form-error">{error}</p> : null}
    {data && !data.enabled ? <div className="empty-state"><h3>暂未开启在线支付</h3><p>请使用卡密充值，或在手机网站会员中心完成充值。</p><button className="btn btn-primary focusable" type="button" onClick={() => setTabFallback()} data-focus-key="online-to-card">使用卡密充值</button></div> : null}
    {data?.enabled ? <div className="tv-pay-layout">
      <div className="tv-amount-column">
        <h3>选择或输入充值金额</h3>
        <div className="tv-amount-grid">{AMOUNTS.map((value) => <button type="button" key={value} className={`tv-amount-button focusable${custom === '' && amount === String(value) ? ' is-selected' : ''}`} onClick={() => { setAmount(String(value)); setCustom('') }} data-focus-key={`amount-${value}`}><strong>¥{value}</strong><span>{Math.floor(value * (selected?.currency === 'USDT' ? Number(data.usdt_points || 0) : Number(data.points_per_yuan || 0)))} {pointsName}</span></button>)}</div>
        <label className="tv-custom-amount">自定义金额<input className="focusable" value={custom} onChange={(e) => setCustom(e.target.value.replace(/[^0-9.]/g, ''))} inputMode="decimal" placeholder={`${min} - ${max}`} data-focus-key="amount-custom" /></label>
        <div className="tv-estimate"><span>预计实际到账</span><strong>{estimate.toLocaleString('zh-CN')}</strong><span>{pointsName}</span></div>
      </div>
      <div className="tv-channel-column">
        <h3>选择支付方式</h3>
        <div className="tv-channel-list">{channels.map((item) => {
          const value = `${item.channel}|${item.sub || ''}`
          return <button type="button" key={value} className={`tv-channel focusable${selected === item ? ' is-selected' : ''}`} onClick={() => setChannelKey(value)} data-focus-key={`channel-${value}`}><strong>{item.name}</strong><span>{item.desc}</span><small>{item.currency}</small></button>
        })}</div>
        {orderError ? <p className="form-error">{orderError}</p> : null}
        <button className="btn btn-primary tv-pay-submit focusable" type="button" onClick={submit} disabled={busy || !validAmount || estimate <= 0} data-focus-key="pay-submit">{busy ? '正在创建订单…' : `充值 ${validAmount ? numericAmount : ''} ${selected?.currency === 'USDT' ? 'USDT' : '元'} · 到账 ${estimate} ${pointsName}`}</button>
      </div>
    </div> : null}
  </section>

  function setTabFallback() {
    document.querySelector('[data-focus-key="member-tab-card"]')?.click()
  }
}

function PaymentHtml({ html }) {
  const [url, setUrl] = useState('')
  useEffect(() => {
    const blob = new Blob([html], { type: 'text/html;charset=utf-8' })
    const objectUrl = URL.createObjectURL(blob)
    setUrl(objectUrl)
    return () => URL.revokeObjectURL(objectUrl)
  }, [html])
  if (!url) return null
  return <a className="btn btn-quiet focusable" href={url} target="_blank" rel="noreferrer" data-focus-key="pay-html-open">打开支付页面</a>
}

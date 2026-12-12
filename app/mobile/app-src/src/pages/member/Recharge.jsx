import { useCallback, useEffect, useState } from 'react'
import { apiGet, apiPost } from '../../api/client'
import { useRemote } from '../../api/hooks'
import LoadState from '../../components/LoadState'
import { LoadMore, MemberNav, formatTime } from './ui'

const FILTERS = [
  { t: 0, label: '全部' },
  { t: 1, label: '充值卡' },
  { t: 2, label: '在线充值' },
  { t: 3, label: '分销' },
  { t: 7, label: '其它' }
]

const AMOUNT_PRESETS = [10, 30, 50, 100, 200]
const AMOUNT_PATTERN = /^[+-]?(?:\d+(?:\.\d*)?|\.\d+)$/

function amountValidationError(rawAmount, min, max) {
  const text = String(rawAmount == null ? '' : rawAmount).trim()
  if (!text) return '请输入充值金额'
  if (!AMOUNT_PATTERN.test(text)) return '请输入正确的充值金额'
  const value = Number(text)
  if (!Number.isFinite(value)) return '请输入正确的充值金额'
  if (/\.\d{3,}$/.test(text)) return '充值金额最多保留两位小数'
  if (value <= 0) return '充值金额必须大于 0'
  if (!Number.isFinite(min) || !Number.isFinite(max) || min <= 0 || max < min) {
    return '充值金额配置异常，请稍后再试'
  }
  if (value < min || value > max) return `充值金额需在 ${min} - ${max} 之间`
  return ''
}

export default function MemberRecharge() {
  const [tab, setTab] = useState('card')

  const { data: payData, loading: payLoading, error: payError } = useRemote(
    () =>
      apiGet('paychannels').catch((err) => {
        if (err && err.code === 2001) return { login: false }
        throw err
      }),
    []
  )

  const [cardKey, setCardKey] = useState('')
  const [cardBusy, setCardBusy] = useState(false)
  const [cardMsg, setCardMsg] = useState('')
  const [cardErr, setCardErr] = useState('')

  const [amount, setAmount] = useState('')
  const [channelKey, setChannelKey] = useState('')
  const [payBusy, setPayBusy] = useState(false)
  const [payErr, setPayErr] = useState('')
  const [payMsg, setPayMsg] = useState('')

  const [logT, setLogT] = useState(0)
  const [logs, setLogs] = useState([])
  const [logPage, setLogPage] = useState(0)
  const [logTotalpage, setLogTotalpage] = useState(0)
  const [logLoading, setLogLoading] = useState(true)
  const [logMore, setLogMore] = useState(false)
  const [logError, setLogError] = useState(null)
  const [summary, setSummary] = useState(null)

  const loadLogs = useCallback(
    (next) =>
      apiGet('paylogs', { t: logT, page: next, pagesize: 20 }).then((data) => {
        const list = (data && data.list) || []
        setLogs((prev) => (next === 1 ? list : prev.concat(list)))
        setLogPage(next)
        setLogTotalpage(Number((data && data.totalpage) || 0))
        setSummary((data && data.summary) || null)
      }),
    [logT]
  )

  useEffect(() => {
    let alive = true
    setLogs([])
    setLogPage(0)
    setLogError(null)
    setLogLoading(true)
    loadLogs(1)
      .catch((err) => {
        if (alive) setLogError(err)
      })
      .finally(() => {
        if (alive) setLogLoading(false)
      })
    return () => {
      alive = false
    }
  }, [loadLogs])

  const pointsName = (payData && payData.points_name) || '积分'
  const channels = (payData && payData.channels) || []
  const onlineEnabled = Boolean(payData && payData.enabled)
  const minAmount = Number(payData && payData.min !== undefined && payData.min !== null ? payData.min : 1)
  const maxAmount = Number(payData && payData.max !== undefined && payData.max !== null ? payData.max : 5000)
  const selectedChannel = channels.find((item) => `${item.channel}|${item.sub || ''}` === channelKey)
  const isUsdt = Boolean(selectedChannel && String(selectedChannel.currency || '').toUpperCase() === 'USDT')
  const cnyRatio = Number(payData && payData.points_per_yuan)
  const usdtRatio = Number(payData && payData.usdt_points)
  const ratio = selectedChannel ? (isUsdt ? usdtRatio : cnyRatio) : NaN
  const ratioValid = Number.isFinite(ratio) && ratio > 0
  const rateRatio = ratio
  const amountError = amountValidationError(amount, minAmount, maxAmount)
  const rawAmount = String(amount).trim()
  const numericAmount = AMOUNT_PATTERN.test(rawAmount) ? Number(rawAmount) : NaN
  const amountInRange =
    Number.isFinite(numericAmount) &&
    numericAmount > 0 &&
    Number.isFinite(minAmount) &&
    Number.isFinite(maxAmount) &&
    minAmount > 0 &&
    maxAmount >= minAmount &&
    numericAmount >= minAmount &&
    numericAmount <= maxAmount
  const expectedPoints =
    amountInRange && ratioValid && Number.isFinite(numericAmount * ratio)
      ? Math.floor(numericAmount * ratio)
      : 0
  const amountPresets = AMOUNT_PRESETS.filter(
    (value) => !amountValidationError(String(value), minAmount, maxAmount)
  )

  const submitCard = async () => {
    const key = cardKey.trim()
    if (!key) {
      setCardErr('请输入充值卡卡号')
      return
    }
    setCardBusy(true)
    setCardErr('')
    setCardMsg('')
    try {
      const res = await apiPost('rechargecard', { key })
      setCardMsg(`充值成功，${res.points || 0} ${pointsName}已到账，当前余额 ${res.balance || 0} ${pointsName}`)
      setCardKey('')
      loadLogs(1).catch(() => {})
    } catch (err) {
      setCardErr(err.message || '充值失败')
    } finally {
      setCardBusy(false)
    }
  }

  const submitPay = async () => {
    setPayErr('')
    setPayMsg('')
    if (!channelKey || !selectedChannel) {
      setPayErr('请选择支付方式')
      return
    }
    const validationError = amountValidationError(amount, minAmount, maxAmount)
    if (validationError) {
      setPayErr(validationError)
      return
    }
    if (!ratioValid || expectedPoints <= 0) {
      setPayErr('兑换比例未配置或当前金额无法获得有效到账数量')
      return
    }
    const [channel, sub] = channelKey.split('|')
    setPayBusy(true)
    try {
      const res = await apiPost('paycreate', { amount: amount.trim(), channel, sub })
      if (res.points !== undefined && res.points !== null) {
        setPayMsg(`订单已创建，本单准确到账 ${res.points} ${pointsName}`)
      }
      if (res.type === 'redirect' && res.url) {
        window.location.href = res.url
        return
      }
      if (res.html) {
        const win = window.open('', '_blank')
        if (win) {
          win.document.write(res.html)
          win.document.close()
        } else {
          setPayErr('请允许弹出窗口以完成支付')
        }
        return
      }
      if (res.code_url) {
        setPayErr(`请使用微信扫码支付：${res.code_url}`)
        return
      }
      setPayErr('支付发起失败，请稍后再试')
    } catch (err) {
      setPayErr(err.message || '支付发起失败')
    } finally {
      setPayBusy(false)
    }
  }

  return (
    <div className="page page--member m-recharge-page">
      <MemberNav title="充值中心" />

      <div className="chips m-tabs">
        <button type="button" className={`chip${tab === 'card' ? ' is-active' : ''}`} onClick={() => setTab('card')}>
          充值卡
        </button>
        <button type="button" className={`chip${tab === 'online' ? ' is-active' : ''}`} onClick={() => setTab('online')}>
          在线充值
        </button>
        <button type="button" className={`chip${tab === 'logs' ? ' is-active' : ''}`} onClick={() => setTab('logs')}>
          充值记录
        </button>
      </div>

      {tab === 'card' ? (
        <section className="section">
          <div className="m-card">
            <div className="m-card__head">
              <strong>充值卡充值</strong>
              <span>卡号充值即时到账</span>
            </div>
            <div className="field">
              <span>充值卡号</span>
              <input value={cardKey} onChange={(e) => setCardKey(e.target.value)} placeholder="请输入充值卡卡号" />
            </div>
            {cardErr ? <p className="auth-error">{cardErr}</p> : null}
            {cardMsg ? <p className="m-ok">{cardMsg}</p> : null}
            <button type="button" className="btn btn--primary btn--wide" disabled={cardBusy} onClick={submitCard}>
              {cardBusy ? '充值中…' : '立即充值'}
            </button>
            {payData && payData.kami_url ? (
              <a className="btn btn--ghost btn--wide" href={payData.kami_url} target="_blank" rel="noreferrer">
                购买充值卡
              </a>
            ) : null}
          </div>
        </section>
      ) : null}

      {tab === 'online' ? (
        <section className="section">
          <LoadState loading={payLoading} error={payError}>
            {payData && payData.login === false ? (
              <p className="muted">请先登录</p>
            ) : onlineEnabled ? (
              <div className="m-card">
                <div className="m-card__head">
                  <strong>在线充值</strong>
                  <span>
                    {Number.isFinite(rateRatio) && rateRatio > 0
                      ? `1 ${selectedChannel && isUsdt ? 'USDT' : '元'} = ${rateRatio} ${pointsName}`
                      : ''}
                  </span>
                </div>
                <div className="field">
                  <span>充值金额（{minAmount} - {maxAmount}）</span>
                  <input
                    value={amount}
                    onChange={(e) => {
                      setAmount(e.target.value)
                      setPayErr('')
                      setPayMsg('')
                    }}
                    placeholder="请输入自定义金额"
                    inputMode="decimal"
                    autoComplete="off"
                  />
                </div>
                {amountPresets.length ? (
                  <div className="m-amount-presets" aria-label="常用金额">
                    {amountPresets.map((value) => (
                      <button
                        type="button"
                        key={value}
                        className={!amountError && Number(amount) === value ? ' is-active' : ''}
                        aria-pressed={!amountError && Number(amount) === value}
                        onClick={() => {
                          setAmount(String(value))
                          setPayErr('')
                          setPayMsg('')
                        }}
                      >
                        {value}
                      </button>
                    ))}
                  </div>
                ) : null}
                <div className="m-channel-list">
                  {channels.map((item) => {
                    const value = `${item.channel}|${item.sub || ''}`
                    return (
                      <button
                        type="button"
                        key={value}
                        className={`m-channel${channelKey === value ? ' is-active' : ''}`}
                        aria-pressed={channelKey === value}
                        onClick={() => {
                          setChannelKey(value)
                          setPayErr('')
                          setPayMsg('')
                        }}
                      >
                        <strong>{item.name}</strong>
                        <span>{item.desc}</span>
                      </button>
                    )
                  })}
                </div>
                {expectedPoints > 0 ? (
                  <p className="m-points-estimate" aria-live="polite">
                    预计到账 <strong>{expectedPoints} {pointsName}</strong>
                  </p>
                ) : null}
                {payMsg ? <p className="m-ok">{payMsg}</p> : null}
                {payErr ? <p className="auth-error">{payErr}</p> : null}
                <button type="button" className="btn btn--primary btn--wide" disabled={payBusy} onClick={submitPay}>
                  {payBusy ? '正在发起支付…' : '去支付'}
                </button>
              </div>
            ) : (
              <div className="m-card">
                <p className="m-empty">管理员暂未开启在线充值，请使用充值卡充值。</p>
              </div>
            )}
          </LoadState>
        </section>
      ) : null}

      {tab === 'logs' ? (
        <section className="section">
          <div className="chips chips--sm m-tabs m-tabs--sub">
            {FILTERS.map((item) => (
              <button
                type="button"
                key={item.t}
                className={`chip${logT === item.t ? ' is-active' : ''}`}
                onClick={() => setLogT(item.t)}
              >
                {item.label}
              </button>
            ))}
          </div>
          {summary ? (
            <div className="m-summary">
              <span>充值卡 {summary.card_points || 0} {pointsName}</span>
              <span>在线 ￥{Number(summary.online_cny || 0).toFixed(2)}</span>
              <span>分销 {summary.dist_points || 0} {pointsName}</span>
            </div>
          ) : null}
          <LoadState loading={logLoading} error={logError} empty={!logs.length} emptyText="暂无充值记录">
            <div className="m-list">
              {logs.map((item) => (
                <article className="m-item" key={item.id}>
                  <div className="m-item__head">
                    <strong>
                      {item.type}
                      {item.channel ? ` · ${item.channel}` : ''}
                    </strong>
                    <span>{formatTime(item.time)}</span>
                  </div>
                  <div className="m-item__foot">
                    <span className={`m-tag${item.status === 1 ? ' is-ok' : ' is-wait'}`}>{item.status_name}</span>
                    <span className="m-item__amount">
                      {item.amount !== '-' ? item.amount : `+${item.points} ${pointsName}`}
                    </span>
                  </div>
                  {item.orderno ? <p className="m-item__meta">订单号：{item.orderno}</p> : null}
                </article>
              ))}
            </div>
            {logs.length ? (
              <LoadMore
                loading={logMore}
                hasMore={logPage < logTotalpage}
                onMore={() => {
                  if (logMore || logPage >= logTotalpage) return
                  setLogMore(true)
                  loadLogs(logPage + 1)
                    .catch(() => {})
                    .finally(() => setLogMore(false))
                }}
              />
            ) : null}
          </LoadState>
        </section>
      ) : null}
    </div>
  )
}

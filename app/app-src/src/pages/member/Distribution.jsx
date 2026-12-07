import { useCallback, useEffect, useState } from 'react'
import { apiGet, apiPost } from '../../api/client'
import { useRemote } from '../../api/hooks'
import LoadState from '../../components/LoadState'
import { LoadMore, MemberGate, MemberNav } from './ui'

const COMMISSION_FILTERS = [
  { value: -1, label: '全部' },
  { value: 0, label: '待结算' },
  { value: 1, label: '可提现' },
  { value: 3, label: '已发放' }
]

export default function MemberDistribution() {
  const { data: overview, loading, error, reload } = useRemote(
    () =>
      apiGet('distoverview').catch((err) => {
        if (err && err.code === 2001) return { login: false }
        throw err
      }),
    []
  )
  const [tab, setTab] = useState('team')
  const [bindRef, setBindRef] = useState('')
  const [bindBusy, setBindBusy] = useState(false)
  const [bindMsg, setBindMsg] = useState('')
  const [bindErr, setBindErr] = useState('')
  const [msg, setMsg] = useState('')
  const [errMsg, setErrMsg] = useState('')

  const active = Boolean(overview && overview.enabled && overview.active)

  const [teamLevel, setTeamLevel] = useState(1)
  const [team, setTeam] = useState([])
  const [teamPage, setTeamPage] = useState(0)
  const [teamTotalpage, setTeamTotalpage] = useState(0)
  const [teamLoading, setTeamLoading] = useState(false)
  const [teamMore, setTeamMore] = useState(false)
  const [teamError, setTeamError] = useState(null)

  const [cStatus, setCStatus] = useState(-1)
  const [commissions, setCommissions] = useState([])
  const [cPage, setCPage] = useState(0)
  const [cTotalpage, setCTotalpage] = useState(0)
  const [cLoading, setCLoading] = useState(false)
  const [cMore, setCMore] = useState(false)
  const [cError, setCError] = useState(null)

  const [withdraws, setWithdraws] = useState([])
  const [wPage, setWPage] = useState(0)
  const [wTotalpage, setWTotalpage] = useState(0)
  const [wLoading, setWLoading] = useState(false)
  const [wMore, setWMore] = useState(false)
  const [wError, setWError] = useState(null)
  const [wAccount, setWAccount] = useState(null)
  const [wdAmount, setWdAmount] = useState('')
  const [wdChannel, setWdChannel] = useState('manual')
  const [wdAccount, setWdAccount] = useState('')
  const [cvAmount, setCvAmount] = useState('')
  const [wBusy, setWBusy] = useState('')

  const loadTeam = useCallback(
    (next) =>
      apiGet('distteam', { level: teamLevel, page: next, pagesize: 20 }).then((data) => {
        const list = (data && data.list) || []
        setTeam((prev) => (next === 1 ? list : prev.concat(list)))
        setTeamPage(next)
        setTeamTotalpage(Number((data && data.totalpage) || 0))
      }),
    [teamLevel]
  )

  const loadCommissions = useCallback(
    (next) =>
      apiGet('distcommissions', { status: cStatus, page: next, pagesize: 20 }).then((data) => {
        const list = (data && data.list) || []
        setCommissions((prev) => (next === 1 ? list : prev.concat(list)))
        setCPage(next)
        setCTotalpage(Number((data && data.totalpage) || 0))
      }),
    [cStatus]
  )

  const loadWithdraws = useCallback(
    (next) =>
      apiGet('distwithdraw', { page: next, pagesize: 20 }).then((data) => {
        const list = (data && data.list) || []
        setWithdraws((prev) => (next === 1 ? list : prev.concat(list)))
        setWPage(next)
        setWTotalpage(Number((data && data.totalpage) || 0))
        setWAccount((data && data.account) || null)
      }),
    []
  )

  useEffect(() => {
    if (!active) return undefined
    let alive = true
    setTeam([])
    setTeamPage(0)
    setTeamError(null)
    setTeamLoading(true)
    loadTeam(1)
      .catch((err) => {
        if (alive) setTeamError(err)
      })
      .finally(() => {
        if (alive) setTeamLoading(false)
      })
    return () => {
      alive = false
    }
  }, [active, loadTeam])

  useEffect(() => {
    if (!active) return undefined
    let alive = true
    setCommissions([])
    setCPage(0)
    setCError(null)
    setCLoading(true)
    loadCommissions(1)
      .catch((err) => {
        if (alive) setCError(err)
      })
      .finally(() => {
        if (alive) setCLoading(false)
      })
    return () => {
      alive = false
    }
  }, [active, loadCommissions])

  useEffect(() => {
    if (!active) return undefined
    let alive = true
    setWithdraws([])
    setWPage(0)
    setWError(null)
    setWLoading(true)
    loadWithdraws(1)
      .catch((err) => {
        if (alive) setWError(err)
      })
      .finally(() => {
        if (alive) setWLoading(false)
      })
    return () => {
      alive = false
    }
  }, [active, loadWithdraws])

  const doBind = async () => {
    const ref = bindRef.trim()
    if (!ref) {
      setBindErr('请输入邀请码')
      return
    }
    setBindBusy(true)
    setBindErr('')
    setBindMsg('')
    try {
      const res = await apiPost('distbind', { ref })
      setBindMsg(res.message || '绑定成功')
      setBindRef('')
      reload()
    } catch (err) {
      setBindErr(err.message || '绑定失败')
    } finally {
      setBindBusy(false)
    }
  }

  const copyText = async (text) => {
    try {
      await navigator.clipboard.writeText(text)
      setMsg('已复制到剪贴板')
    } catch (err) {
      setMsg(text)
    }
  }

  const doWithdrawAction = async (op) => {
    setWBusy(op)
    setErrMsg('')
    setMsg('')
    try {
      if (op === 'apply') {
        if (!wdAmount.trim()) throw new Error('请输入提现金额')
        const res = await apiPost('distwithdraw', {
          op: 'apply',
          amount: wdAmount.trim(),
          channel: wdChannel,
          account_info: wdAccount.trim()
        })
        setMsg(res.message || '提现申请已提交')
        setWdAmount('')
      } else if (op === 'convert') {
        if (!cvAmount.trim()) throw new Error('请输入兑换金额')
        const res = await apiPost('distwithdraw', { op: 'convert', amount: cvAmount.trim() })
        setMsg(res.message || '兑换成功')
        setCvAmount('')
      }
      await loadWithdraws(1)
      reload()
    } catch (err) {
      setErrMsg(err.message || '操作失败')
    } finally {
      setWBusy('')
    }
  }

  const cancelWithdraw = async (id) => {
    if (!window.confirm('确认撤销该提现申请？')) return
    setErrMsg('')
    setMsg('')
    try {
      const res = await apiPost('distwithdraw', { op: 'cancel', id })
      setMsg(res.message || '已撤销')
      await loadWithdraws(1)
      reload()
    } catch (err) {
      setErrMsg(err.message || '撤销失败')
    }
  }

  const logged = Boolean(overview && overview.login !== false)
  const account = (overview && overview.account) || {}

  return (
    <div className="page page--member">
      <MemberNav title="分销中心" />
      <LoadState loading={loading} error={error} onRetry={reload}>
        {!logged ? (
          <MemberGate text="请先登录后使用分销中心" />
        ) : !overview.enabled ? (
          <div className="state">
            <p>分销功能暂未开启</p>
          </div>
        ) : (
          <>
            <section className="section">
              {active ? (
                <div className="m-dist-head">
                  <div>
                    <span>分销身份</span>
                    <strong>{overview.status_name} · {overview.grade_name}</strong>
                  </div>
                  <div>
                    <span>团队人数</span>
                    <strong>
                      {(overview.team.level1 || 0) + (overview.team.level2 || 0) + (overview.team.level3 || 0)}
                    </strong>
                  </div>
                </div>
              ) : (
                <div className="m-card">
                  <div className="m-card__head">
                    <strong>{overview.status_name || '暂未开通'}</strong>
                    <span>{overview.reason || '消费达标后可自动开通'}</span>
                  </div>
                  <div className="m-progress">
                    <div className="m-progress__bar">
                      <i style={{ width: `${Math.max(0, Math.min(100, overview.progress || 0))}%` }} />
                    </div>
                    <p>
                      累计消费 {overview.consume} / {overview.threshold}，达标后自动开通
                    </p>
                  </div>
                  {overview.parent ? <p className="m-item__meta">我的推荐人：{overview.parent}</p> : null}
                  {overview.can_bind ? (
                    <div className="m-reply">
                      <input
                        value={bindRef}
                        onChange={(e) => setBindRef(e.target.value)}
                        placeholder="输入邀请码绑定推荐人"
                      />
                      <button type="button" className="btn btn--primary btn--sm" disabled={bindBusy} onClick={doBind}>
                        {bindBusy ? '绑定中…' : '绑定'}
                      </button>
                    </div>
                  ) : null}
                  {bindErr ? <p className="auth-error">{bindErr}</p> : null}
                  {bindMsg ? <p className="m-ok">{bindMsg}</p> : null}
                </div>
              )}
            </section>

            {active ? (
              <>
                <section className="section">
                  <div className="m-money-grid">
                    <div>
                      <span>待结算</span>
                      <strong>{Number(account.pending || 0).toFixed(2)}</strong>
                    </div>
                    <div>
                      <span>可提现</span>
                      <strong className="is-accent">{Number(account.available || 0).toFixed(2)}</strong>
                    </div>
                    <div>
                      <span>已提现</span>
                      <strong>{Number(account.withdrawn || 0).toFixed(2)}</strong>
                    </div>
                    <div>
                      <span>累计佣金</span>
                      <strong>{Number(account.total || 0).toFixed(2)}</strong>
                    </div>
                  </div>
                </section>

                <section className="section">
                  <div className="m-invite">
                    <div className="m-invite__row">
                      <span>邀请码</span>
                      <strong>{overview.invite_code || '—'}</strong>
                      <button type="button" className="btn btn--ghost btn--sm" onClick={() => copyText(overview.invite_code)}>
                        复制
                      </button>
                    </div>
                    <div className="m-invite__row">
                      <span>推广链接</span>
                      <strong className="m-ellipsis">{overview.invite_link || '—'}</strong>
                      <button type="button" className="btn btn--ghost btn--sm" onClick={() => copyText(overview.invite_link)}>
                        复制
                      </button>
                    </div>
                    {msg ? <p className="m-ok">{msg}</p> : null}
                  </div>
                </section>

                <section className="section">
                  <div className="chips m-tabs">
                    <button type="button" className={`chip${tab === 'team' ? ' is-active' : ''}`} onClick={() => setTab('team')}>
                      我的团队
                    </button>
                    <button
                      type="button"
                      className={`chip${tab === 'commissions' ? ' is-active' : ''}`}
                      onClick={() => setTab('commissions')}
                    >
                      佣金明细
                    </button>
                    <button
                      type="button"
                      className={`chip${tab === 'withdraw' ? ' is-active' : ''}`}
                      onClick={() => setTab('withdraw')}
                    >
                      提现
                    </button>
                  </div>

                  {tab === 'team' ? (
                    <>
                      <div className="chips chips--sm m-tabs m-tabs--sub">
                        {[1, 2, 3].map((level) => (
                          <button
                            type="button"
                            key={level}
                            className={`chip${teamLevel === level ? ' is-active' : ''}`}
                            onClick={() => setTeamLevel(level)}
                          >
                            {level} 级 ({overview.team[`level${level}`] || 0})
                          </button>
                        ))}
                      </div>
                      <LoadState loading={teamLoading} error={teamError} empty={!team.length} emptyText="该层级暂无成员">
                        <div className="m-list">
                          {team.map((item) => (
                            <article className="m-item" key={`${teamLevel}-${item.uid}`}>
                              <div className="m-item__head">
                                <strong>{item.name}</strong>
                                <span>{item.bindtime}</span>
                              </div>
                              <div className="m-item__foot">
                                <span className={`m-tag${item.active === '有效消费' ? ' is-ok' : ' is-wait'}`}>{item.active}</span>
                                <span className="m-item__amount">贡献 {item.contribute}</span>
                              </div>
                            </article>
                          ))}
                        </div>
                        {team.length ? (
                          <LoadMore
                            loading={teamMore}
                            hasMore={teamPage < teamTotalpage}
                            onMore={() => {
                              if (teamMore || teamPage >= teamTotalpage) return
                              setTeamMore(true)
                              loadTeam(teamPage + 1)
                                .catch(() => {})
                                .finally(() => setTeamMore(false))
                            }}
                          />
                        ) : null}
                      </LoadState>
                    </>
                  ) : null}

                  {tab === 'commissions' ? (
                    <>
                      <div className="chips chips--sm m-tabs m-tabs--sub">
                        {COMMISSION_FILTERS.map((item) => (
                          <button
                            type="button"
                            key={item.value}
                            className={`chip${cStatus === item.value ? ' is-active' : ''}`}
                            onClick={() => setCStatus(item.value)}
                          >
                            {item.label}
                          </button>
                        ))}
                      </div>
                      <LoadState loading={cLoading} error={cError} empty={!commissions.length} emptyText="暂无佣金记录">
                        <div className="m-list">
                          {commissions.map((item, index) => (
                            <article className="m-item" key={`${item.order}-${item.level}-${index}`}>
                              <div className="m-item__head">
                                <strong>
                                  {item.level} · {item.buyer}
                                </strong>
                                <span>{item.time}</span>
                              </div>
                              <div className="m-item__foot">
                                <span className={`m-tag${item.status === '已发放' || item.status === '可提现' ? ' is-ok' : ' is-wait'}`}>
                                  {item.status}
                                </span>
                                <span className="m-item__amount">+{item.amount}</span>
                              </div>
                              <p className="m-item__meta">
                                订单 {item.order} · 基数 {item.base} · 比例 {item.rate}
                              </p>
                            </article>
                          ))}
                        </div>
                        {commissions.length ? (
                          <LoadMore
                            loading={cMore}
                            hasMore={cPage < cTotalpage}
                            onMore={() => {
                              if (cMore || cPage >= cTotalpage) return
                              setCMore(true)
                              loadCommissions(cPage + 1)
                                .catch(() => {})
                                .finally(() => setCMore(false))
                            }}
                          />
                        ) : null}
                      </LoadState>
                    </>
                  ) : null}

                  {tab === 'withdraw' ? (
                    <>
                      <div className="m-card">
                        <div className="m-card__head">
                          <strong>申请提现</strong>
                          <span>
                            可提现 {Number((wAccount && wAccount.available) || account.available || 0).toFixed(2)}，最低{' '}
                            {overview.min_withdraw}
                          </span>
                        </div>
                        <div className="field">
                          <span>提现金额</span>
                          <input value={wdAmount} onChange={(e) => setWdAmount(e.target.value)} placeholder="请输入提现金额" inputMode="decimal" />
                        </div>
                        <div className="field">
                          <span>收款方式</span>
                          <select value={wdChannel} onChange={(e) => setWdChannel(e.target.value)}>
                            <option value="manual">人工转账</option>
                            <option value="alipay">支付宝</option>
                            <option value="wechat">微信</option>
                          </select>
                        </div>
                        <div className="field">
                          <span>收款账号 / 备注</span>
                          <input value={wdAccount} onChange={(e) => setWdAccount(e.target.value)} placeholder="收款账号或联系方式" />
                        </div>
                        {errMsg ? <p className="auth-error">{errMsg}</p> : null}
                        <div className="m-form-actions">
                          <button type="button" className="btn btn--primary btn--wide" disabled={wBusy === 'apply'} onClick={() => doWithdrawAction('apply')}>
                            {wBusy === 'apply' ? '提交中…' : '提交提现申请'}
                          </button>
                        </div>
                      </div>

                      <div className="m-card">
                        <div className="m-card__head">
                          <strong>佣金转积分</strong>
                          <span>1 元 = {overview.exchange_rate} 积分</span>
                        </div>
                        <div className="field">
                          <span>兑换金额</span>
                          <input value={cvAmount} onChange={(e) => setCvAmount(e.target.value)} placeholder="请输入兑换金额" inputMode="decimal" />
                        </div>
                        <button type="button" className="btn btn--ghost btn--wide" disabled={wBusy === 'convert'} onClick={() => doWithdrawAction('convert')}>
                          {wBusy === 'convert' ? '兑换中…' : '兑换为积分'}
                        </button>
                        {msg ? <p className="m-ok">{msg}</p> : null}
                      </div>

                      <LoadState loading={wLoading} error={wError} empty={!withdraws.length} emptyText="暂无提现记录">
                        <div className="m-list">
                          {withdraws.map((item) => (
                            <article className="m-item" key={item.id}>
                              <div className="m-item__head">
                                <strong>{item.amount}</strong>
                                <span>{item.time}</span>
                              </div>
                              <div className="m-item__foot">
                                <span className={`m-tag${item.status_code === 3 ? ' is-ok' : ' is-wait'}`}>{item.status}</span>
                                <span className="m-item__amount">实到 {item.real}</span>
                                {item.can_cancel ? (
                                  <button type="button" className="m-link m-link--danger" onClick={() => cancelWithdraw(item.id)}>
                                    撤销
                                  </button>
                                ) : null}
                              </div>
                              <p className="m-item__meta">单号：{item.no}</p>
                            </article>
                          ))}
                        </div>
                        {withdraws.length ? (
                          <LoadMore
                            loading={wMore}
                            hasMore={wPage < wTotalpage}
                            onMore={() => {
                              if (wMore || wPage >= wTotalpage) return
                              setWMore(true)
                              loadWithdraws(wPage + 1)
                                .catch(() => {})
                                .finally(() => setWMore(false))
                            }}
                          />
                        ) : null}
                      </LoadState>
                    </>
                  ) : null}
                </section>
              </>
            ) : null}
          </>
        )}
      </LoadState>
    </div>
  )
}

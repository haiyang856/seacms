import { useState } from 'react'
import { apiGet, apiPost } from '../../api/client'
import { useRemote } from '../../api/hooks'
import LoadState from '../../components/LoadState'
import { MemberGate, MemberNav } from './ui'

const MONTHS = [
  { mon: 1, label: '单月' },
  { mon: 3, label: '三月' },
  { mon: 6, label: '半年' },
  { mon: 12, label: '一年' }
]

export default function MemberVip() {
  const { data, loading, error, reload } = useRemote(
    () =>
      apiGet('vipgroups').catch((err) => {
        if (err && err.code === 2001) return { login: false }
        throw err
      }),
    []
  )
  const [busy, setBusy] = useState('')
  const [msg, setMsg] = useState('')
  const [errMsg, setErrMsg] = useState('')
  const pointsName = (data && data.points_name) || '积分'

  const buy = async (group, mon) => {
    const price = group.prices[String(mon)]
    if (!window.confirm(`确认消耗 ${price} ${pointsName}开通「${group.name}」${MONTHS.find((m) => m.mon === mon).label}？`)) return
    setBusy(`${group.gid}-${mon}`)
    setMsg('')
    setErrMsg('')
    try {
      await apiPost('buyvip', { gid: group.gid, mon })
      setMsg(`「${group.name}」开通成功`)
      reload()
    } catch (err) {
      setErrMsg(err.message || '开通失败')
    } finally {
      setBusy('')
    }
  }

  const logged = Boolean(data && data.login !== false && data && data.groups)

  return (
    <div className="page page--member">
      <MemberNav title="会员购买" />
      <LoadState loading={loading} error={error} onRetry={reload}>
        {logged ? (
          <>
            <section className="section">
              <div className="m-balance">
                <div>
                  <span>我的{pointsName}</span>
                  <strong>{data.points || 0}</strong>
                </div>
                <div>
                  <span>{pointsName}名称</span>
                  <strong>{pointsName}</strong>
                </div>
              </div>
            </section>

            <section className="section">
              <div className="m-vip-list">
                {data.groups.length ? (
                  data.groups.map((group) => (
                    <article className="m-card" key={group.gid}>
                      <div className="m-card__head">
                        <strong>{group.name}</strong>
                        <span>基础 {group.upgrade} {pointsName}/月</span>
                      </div>
                      <div className="m-vip-actions">
                        {MONTHS.map((item) => (
                          <button
                            type="button"
                            className="m-vip-btn"
                            key={item.mon}
                            disabled={busy === `${group.gid}-${item.mon}`}
                            onClick={() => buy(group, item.mon)}
                          >
                            <span>{item.label}</span>
                            <strong>{group.prices[String(item.mon)]} {pointsName}</strong>
                          </button>
                        ))}
                      </div>
                    </article>
                  ))
                ) : (
                  <p className="muted">暂无可开通的会员组</p>
                )}
              </div>
              {errMsg ? <p className="auth-error">{errMsg}</p> : null}
              {msg ? <p className="m-ok">{msg}</p> : null}
            </section>
          </>
        ) : (
          <MemberGate text="请先登录后开通会员" />
        )}
      </LoadState>
    </div>
  )
}

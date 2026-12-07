import { useState } from 'react'
import { apiGet, apiPost } from '../../api/client'
import { useRemote } from '../../api/hooks'
import LoadState from '../../components/LoadState'
import { MemberGate, MemberNav, formatDate } from './ui'

export default function MemberBind() {
  const { data, loading, error, reload } = useRemote(
    () =>
      apiGet('oauthbindings').catch((err) => {
        if (err && err.code === 2001) return { login: false }
        throw err
      }),
    []
  )
  const [busy, setBusy] = useState('')
  const [errMsg, setErrMsg] = useState('')

  const unbind = async (provider) => {
    if (!window.confirm('确认解除该渠道的绑定？')) return
    setBusy(provider)
    setErrMsg('')
    try {
      await apiPost('oauthunbind', { provider })
      reload()
    } catch (err) {
      setErrMsg(err.message || '解绑失败')
    } finally {
      setBusy('')
    }
  }

  const logged = Boolean(data && data.login !== false)
  const providers = (data && data.providers) || []

  return (
    <div className="page page--member">
      <MemberNav title="账号绑定" />
      <LoadState loading={loading} error={error} onRetry={reload}>
        {!logged ? (
          <MemberGate text="请先登录后管理账号绑定" />
        ) : !data.enabled ? (
          <div className="state">
            <p>账号绑定功能未开启</p>
          </div>
        ) : (
          <section className="section">
            <div className="m-list">
              {providers.length ? (
                providers.map((item) => (
                  <article className="m-item" key={item.provider}>
                    <div className="m-item__head">
                      <strong>{item.name}</strong>
                      <span className={`m-tag${item.bound ? ' is-ok' : ' is-wait'}`}>{item.bound ? '已绑定' : '未绑定'}</span>
                    </div>
                    {item.bound ? (
                      <>
                        <p className="m-item__meta">昵称：{item.nickname || '—'}</p>
                        <p className="m-item__meta">绑定时间：{formatDate(item.time)}</p>
                      </>
                    ) : null}
                    <div className="m-item__foot">
                      {item.bound ? (
                        <button
                          type="button"
                          className="m-link m-link--danger"
                          disabled={busy === item.provider}
                          onClick={() => unbind(item.provider)}
                        >
                          {busy === item.provider ? '处理中…' : '解除绑定'}
                        </button>
                      ) : (
                        <button type="button" className="m-link" onClick={() => window.open(item.bind_url, '_blank')}>
                          去绑定
                        </button>
                      )}
                    </div>
                  </article>
                ))
              ) : (
                <p className="muted">暂无可用绑定渠道</p>
              )}
            </div>
            {errMsg ? <p className="auth-error">{errMsg}</p> : null}
          </section>
        )}
      </LoadState>
    </div>
  )
}

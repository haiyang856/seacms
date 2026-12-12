import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { apiGet, apiPost, ensureToken, getBootInfo, resolveAsset } from '../api/client'
import { BackIcon, SparkleIcon } from '../components/Icons'

function readInviteRef() {
  try {
    const fromSearch = new URLSearchParams(window.location.search).get('ref')
    if (fromSearch) return fromSearch
    const hash = window.location.hash || ''
    const idx = hash.indexOf('?')
    if (idx >= 0) {
      return new URLSearchParams(hash.slice(idx + 1)).get('ref') || ''
    }
  } catch (e) {
    // ignore
  }
  return ''
}

export default function Register() {
  const navigate = useNavigate()
  const [form, setForm] = useState({
    username: '',
    email: '',
    phone: '',
    password: '',
    repassword: '',
    validate: '',
    ref: ''
  })
  const [captcha, setCaptcha] = useState(null)
  const [stamp, setStamp] = useState(Date.now())
  const [error, setError] = useState('')
  const [submitting, setSubmitting] = useState(false)
  const [nameState, setNameState] = useState({ status: 'idle', msg: '' })
  const [distEnabled, setDistEnabled] = useState(false)

  useEffect(() => {
    let alive = true
    ensureToken()
      .then(() => {
        if (!alive) return
        const boot = getBootInfo()
        setCaptcha(boot)
        setDistEnabled(Boolean(boot && boot.app && boot.app.dist_enabled))
      })
      .catch(() => {})
    return () => {
      alive = false
    }
  }, [])

  useEffect(() => {
    const ref = readInviteRef().replace(/[^A-Za-z0-9]/g, '')
    if (ref) {
      setForm((prev) => (prev.ref ? prev : { ...prev, ref }))
    }
  }, [])

  useEffect(() => {
    const value = form.username.trim()
    if (value === '') {
      setNameState({ status: 'idle', msg: '' })
      return undefined
    }
    if (value.length < 3 || value.length > 30) {
      setNameState({ status: 'error', msg: '用户名长度需为3-30个字符' })
      return undefined
    }
    if (!/^[a-zA-Z0-9_\u4e00-\u9fa5]+$/.test(value)) {
      setNameState({ status: 'error', msg: '用户名仅支持中英文、数字和下划线' })
      return undefined
    }
    setNameState({ status: 'checking', msg: '正在检测用户名…' })
    let alive = true
    const timer = setTimeout(() => {
      apiGet('checkuser', { username: value })
        .then((res) => {
          if (!alive) return
          if (res && res.available) {
            setNameState({ status: 'ok', msg: '用户名可用' })
          } else {
            setNameState({ status: 'error', msg: (res && res.message) || '该用户名已被占用' })
          }
        })
        .catch(() => {
          if (alive) setNameState({ status: 'idle', msg: '' })
        })
    }, 500)
    return () => {
      alive = false
      clearTimeout(timer)
    }
  }, [form.username])

  const update = (key) => (event) => {
    setForm((prev) => ({ ...prev, [key]: event.target.value }))
  }

  const submit = async (event) => {
    event.preventDefault()
    if (submitting) return
    if (!form.username.trim() || !form.password) {
      setError('请填写用户名和密码')
      return
    }
    if (nameState.status === 'error') {
      setError(nameState.msg || '用户名不可用')
      return
    }
    if (form.password !== form.repassword) {
      setError('两次输入的密码不一致')
      return
    }
    if (!form.email.trim()) {
      setError('请填写邮箱')
      return
    }
    if (distEnabled && form.ref.trim() && !/^[A-Za-z0-9]{4,16}$/.test(form.ref.trim())) {
      setError('邀请码格式不正确')
      return
    }
    setSubmitting(true)
    setError('')
    try {
      await apiPost('register', {
        username: form.username.trim(),
        email: form.email.trim(),
        phone: form.phone.trim(),
        password: form.password,
        repassword: form.repassword,
        validate: form.validate,
        ref: distEnabled ? form.ref.trim() : ''
      })
      navigate('/me', { replace: true })
    } catch (err) {
      setError(err.message || '注册失败')
      setCaptcha({ ...(captcha || {}), _t: Date.now() })
      setStamp(Date.now())
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div className="page page--auth">
      <div className="auth-orb auth-orb--one" />
      <div className="auth-orb auth-orb--two" />
      <header className="auth-nav">
        <button type="button" className="icon-btn icon-btn--ghost" onClick={() => navigate(-1)} aria-label="返回">
          <BackIcon size={20} />
        </button>
      </header>

      <div className="auth-head">
        <span className="auth-logo">
          <SparkleIcon size={22} />
        </span>
        <h1>创建账号</h1>
        <p>注册后可收藏影片、同步观看记录</p>
      </div>

      <form className="auth-form" onSubmit={submit}>
        <label className="field">
          <span>用户名</span>
          <input value={form.username} onChange={update('username')} placeholder="3-30位，支持中英文数字" autoComplete="username" />
          {nameState.status !== 'idle' ? (
            <span
              className={`field-status${
                nameState.status === 'ok' ? ' is-ok' : nameState.status === 'error' ? ' is-bad' : ''
              }`}
            >
              {nameState.msg}
            </span>
          ) : null}
        </label>
        <label className="field">
          <span>邮箱</span>
          <input type="email" value={form.email} onChange={update('email')} placeholder="用于找回密码" autoComplete="email" />
        </label>
        <label className="field">
          <span>手机号（选填）</span>
          <input type="tel" value={form.phone} onChange={update('phone')} placeholder="用于账号绑定" autoComplete="tel" />
        </label>
        {distEnabled ? (
          <label className="field">
            <span>邀请码（选填）</span>
            <input value={form.ref} onChange={update('ref')} placeholder="填写邀请人邀请码" autoComplete="off" />
          </label>
        ) : null}
        <label className="field">
          <span>密码</span>
          <input type="password" value={form.password} onChange={update('password')} placeholder="请设置密码" autoComplete="new-password" />
        </label>
        <label className="field">
          <span>确认密码</span>
          <input
            type="password"
            value={form.repassword}
            onChange={update('repassword')}
            placeholder="请再次输入密码"
            autoComplete="new-password"
          />
        </label>
        {captcha && captcha.captcha ? (
          <label className="field field--captcha">
            <span>验证码</span>
            <div className="captcha-row">
              <input value={form.validate} onChange={update('validate')} placeholder="请输入验证码" inputMode="numeric" />
              <button type="button" className="captcha-img" onClick={() => setStamp(Date.now())}>
                <img
                  src={`${resolveAsset(captcha.captcha_url)}?t=${stamp}`}
                  alt="验证码"
                  referrerPolicy="no-referrer"
                />
              </button>
            </div>
          </label>
        ) : null}

        {error ? <p className="auth-error">{error}</p> : null}

        <button type="submit" className="btn btn--primary btn--wide auth-submit" disabled={submitting}>
          {submitting ? '注册中…' : '注册'}
        </button>
      </form>

      <div className="auth-links">
        <Link to="/login">已有账号，去登录</Link>
      </div>
    </div>
  )
}

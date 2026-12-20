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
    sms_code: '',
    email_code: '',
    validate: '',
    ref: ''
  })
  const [captcha, setCaptcha] = useState(null)
  const [stamp, setStamp] = useState(Date.now())
  const [error, setError] = useState('')
  const [submitting, setSubmitting] = useState(false)
  const [nameState, setNameState] = useState({ status: 'idle', msg: '' })
  const [distEnabled, setDistEnabled] = useState(false)
  const [sendingChannel, setSendingChannel] = useState('')
  const [codeCountdown, setCodeCountdown] = useState({ sms: 0, email: 0 })
  const [codeNotice, setCodeNotice] = useState({ sms: '', email: '' })

  const regSms = Boolean(captcha && captcha.reg_sms)
  const regMail = Boolean(captcha && captcha.reg_mail)
  const regVerify = regSms || regMail
  const captchaEnabled = Boolean(captcha && (captcha.captcha || regVerify))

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
    if (codeCountdown.sms <= 0 && codeCountdown.email <= 0) return undefined
    const timer = setInterval(() => {
      setCodeCountdown((prev) => ({
        sms: Math.max(0, prev.sms - 1),
        email: Math.max(0, prev.email - 1)
      }))
    }, 1000)
    return () => clearInterval(timer)
  }, [codeCountdown.sms > 0, codeCountdown.email > 0])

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
    if (value.length < 3 || value.length > 20) {
      setNameState({ status: 'error', msg: '用户名长度需为3-20个字符' })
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

  const sendCode = async (channel) => {
    if (sendingChannel) return
    const target = channel === 'sms' ? form.phone.trim() : form.email.trim()
    if (!target) {
      setError(channel === 'sms' ? '请先填写手机号' : '请先填写邮箱')
      return
    }
    if (captchaEnabled && !form.validate.trim()) {
      setError('请先填写图形验证码')
      return
    }
    setSendingChannel(channel)
    setError('')
    try {
      const url = new URL('../../member/sendcode.php', document.baseURI)
      const body = new URLSearchParams({
        scene: 'register',
        channel,
        target,
        validate: form.validate.trim()
      })
      const res = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
        body: body.toString()
      })
      const data = await res.json().catch(() => null)
      if (!data) throw new Error('服务器返回异常')
      if (data.code === 0) {
        const interval = (data.data && data.data.interval) || 60
        setCodeCountdown((prev) => ({ ...prev, [channel]: interval }))
        setCodeNotice((prev) => ({
          ...prev,
          [channel]: `验证码已发送${data.data && data.data.masked ? `至 ${data.data.masked}` : ''}`
        }))
        setForm((prev) => ({ ...prev, validate: '' }))
        setStamp(Date.now())
      } else {
        if ([1002, 1003, 1006, 1007].includes(data.code)) {
          setForm((prev) => ({ ...prev, validate: '' }))
          setStamp(Date.now())
        }
        throw new Error(data.msg || '发送失败')
      }
    } catch (err) {
      setError(err.message || '发送失败')
    } finally {
      setSendingChannel('')
    }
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
    if (regVerify) {
      const smsCode = form.sms_code.trim()
      const mailCode = form.email_code.trim()
      if (regSms && regMail && !smsCode && !mailCode) {
        setError('请填写短信或邮件验证码')
        return
      }
      if (regSms && !regMail && !smsCode) {
        setError('请填写短信验证码')
        return
      }
      if (!regSms && regMail && !mailCode) {
        setError('请填写邮件验证码')
        return
      }
      if (smsCode && !form.phone.trim()) {
        setError('请先填写手机号')
        return
      }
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
        sms_code: form.sms_code.trim(),
        email_code: form.email_code.trim(),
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
          <input value={form.username} onChange={update('username')} placeholder="3-20位，支持中英文数字" autoComplete="username" />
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
        {regMail ? (
          <label className="field">
            <span>邮件验证码</span>
            <div className="captcha-row">
              <input
                value={form.email_code}
                onChange={update('email_code')}
                placeholder="6 位邮件验证码"
                inputMode="numeric"
                maxLength={6}
                autoComplete="one-time-code"
              />
              <button
                type="button"
                className="code-btn"
                onClick={() => sendCode('email')}
                disabled={sendingChannel === 'email' || codeCountdown.email > 0}
              >
                {sendingChannel === 'email'
                  ? '发送中…'
                  : codeCountdown.email > 0
                    ? `${codeCountdown.email}s 后重发`
                    : '获取邮件验证码'}
              </button>
            </div>
            {codeNotice.email ? <span className="field-status is-ok">{codeNotice.email}</span> : null}
          </label>
        ) : null}
        <label className="field">
          <span>手机号{regSms ? '（必填）' : '（选填）'}</span>
          <input type="tel" value={form.phone} onChange={update('phone')} placeholder="用于账号绑定" autoComplete="tel" />
        </label>
        {regSms ? (
          <label className="field">
            <span>短信验证码</span>
            <div className="captcha-row">
              <input
                value={form.sms_code}
                onChange={update('sms_code')}
                placeholder="6 位短信验证码"
                inputMode="numeric"
                maxLength={6}
                autoComplete="one-time-code"
              />
              <button
                type="button"
                className="code-btn"
                onClick={() => sendCode('sms')}
                disabled={sendingChannel === 'sms' || codeCountdown.sms > 0}
              >
                {sendingChannel === 'sms'
                  ? '发送中…'
                  : codeCountdown.sms > 0
                    ? `${codeCountdown.sms}s 后重发`
                    : '获取短信验证码'}
              </button>
            </div>
            {codeNotice.sms ? <span className="field-status is-ok">{codeNotice.sms}</span> : null}
          </label>
        ) : null}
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
        {captchaEnabled ? (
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

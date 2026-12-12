import { useEffect, useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import { apiPost, ensureToken, getBootInfo, resolveAsset } from '../api/client'
import { BackIcon, SparkleIcon } from '../components/Icons'

export default function Login() {
  const navigate = useNavigate()
  const location = useLocation()
  const [userid, setUserid] = useState('')
  const [pwd, setPwd] = useState('')
  const [validate, setValidate] = useState('')
  const [captcha, setCaptcha] = useState(null)
  const [stamp, setStamp] = useState(Date.now())
  const [error, setError] = useState('')
  const [submitting, setSubmitting] = useState(false)

  useEffect(() => {
    let alive = true
    ensureToken()
      .then(() => {
        if (alive) setCaptcha(getBootInfo())
      })
      .catch(() => {})
    return () => {
      alive = false
    }
  }, [])

  const submit = async (event) => {
    event.preventDefault()
    if (submitting) return
    if (!userid.trim() || !pwd) {
      setError('请输入用户名和密码')
      return
    }
    setSubmitting(true)
    setError('')
    try {
      await apiPost('login', { userid: userid.trim(), pwd, validate })
      const from = location.state && location.state.from
      if (from) {
        navigate(from, { replace: true })
      } else {
        navigate('/me', { replace: true })
      }
    } catch (err) {
      setError(err.message || '登录失败')
      setValidate('')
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
        <h1>欢迎回来</h1>
        <p>登录后收藏、续看与评论都会同步</p>
      </div>

      <form className="auth-form" onSubmit={submit}>
        <label className="field">
          <span>用户名</span>
          <input
            value={userid}
            onChange={(event) => setUserid(event.target.value)}
            placeholder="请输入用户名"
            autoComplete="username"
          />
        </label>
        <label className="field">
          <span>密码</span>
          <input
            type="password"
            value={pwd}
            onChange={(event) => setPwd(event.target.value)}
            placeholder="请输入密码"
            autoComplete="current-password"
          />
        </label>
        {captcha && captcha.captcha ? (
          <label className="field field--captcha">
            <span>验证码</span>
            <div className="captcha-row">
              <input
                value={validate}
                onChange={(event) => setValidate(event.target.value)}
                placeholder="请输入验证码"
                inputMode="numeric"
              />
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
          {submitting ? '登录中…' : '登录'}
        </button>
      </form>

      <div className="auth-links">
        <Link to="/register">注册新账号</Link>
      </div>
      <p className="auth-note">登录即表示同意本站用户协议与隐私政策</p>
    </div>
  )
}

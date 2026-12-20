import React, { useEffect, useRef, useState } from 'react'
import QRCode from 'qrcode'
import { apiPost, ensureToken, getBootInfo } from '../api/client'
import { useApp } from '../context/AppContext'
import Modal from './Modal'
import Icon from './Icon'

const REMOTE_ENDPOINT = import.meta.env.DEV ? '/remote.php' : './remote.php'

function remoteRequest(action, pair, options = {}) {
  const url = new URL(REMOTE_ENDPOINT, document.baseURI)
  url.searchParams.set('action', action)
  if (pair) {
    url.searchParams.set('session', pair.session)
    url.searchParams.set('token', pair.token)
  }
  const init = { credentials: 'same-origin', ...options }
  if (init.body && typeof init.body === 'string' && !init.headers) {
    init.headers = { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' }
  }
  return fetch(url, init).then(async (response) => {
    const json = await response.json().catch(() => null)
    if (!json || json.code !== 200) {
      const error = new Error(json?.msg || '手机配对服务异常')
      error.code = json?.code || response.status
      throw error
    }
    return json.data
  })
}

function postRemote(action, pair, data) {
  return remoteRequest(action, pair, {
    method: 'POST',
    body: new URLSearchParams(data).toString()
  })
}

function localHostname() {
  return ['127.0.0.1', 'localhost', '::1', '[::1]'].includes(window.location.hostname)
}

export function captchaUrl(stamp) {
  return `../../include/vdimgck.php?t=${stamp}`
}

export function useCaptcha() {
  const [enabled, setEnabled] = useState(!!getBootInfo()?.captcha)
  const [stamp, setStamp] = useState(Date.now())
  useEffect(() => {
    let alive = true
    ensureToken().then(() => {
      if (alive) setEnabled(!!getBootInfo()?.captcha)
    }).catch(() => {})
    return () => { alive = false }
  }, [])
  return { enabled, stamp, refresh: () => setStamp(Date.now()) }
}

export function AuthFields({ mode, values, setValue, captcha, compact = false, regSms = false, regMail = false, onSendCode, sendingChannel = '', codeCountdown = {}, codeNotice = {} }) {
  const field = (key, label, props = {}) => <label key={key}>
    <span>{label}</span>
    <input
      className="focusable"
      value={values[key] || ''}
      onChange={(event) => setValue(key, event.target.value)}
      {...props}
    />
  </label>
  const codeField = (channel, key, label, placeholder) => <label key={key}>
    <span>{label}</span>
    <span className="captcha-line">
      <input
        className="focusable"
        value={values[key] || ''}
        onChange={(event) => setValue(key, event.target.value)}
        maxLength={6}
        inputMode="numeric"
        autoComplete="one-time-code"
        placeholder={placeholder}
      />
      <button
        type="button"
        className="code-btn focusable"
        onClick={() => onSendCode?.(channel)}
        disabled={sendingChannel === channel || (codeCountdown[channel] || 0) > 0}
      >
        {sendingChannel === channel
          ? '发送中…'
          : (codeCountdown[channel] || 0) > 0
            ? `${codeCountdown[channel]}s 后重发`
            : channel === 'sms' ? '获取短信验证码' : '获取邮件验证码'}
      </button>
    </span>
    {codeNotice[channel] ? <small className="code-notice">{codeNotice[channel]}</small> : null}
  </label>
  return <div className={`auth-fields${compact ? ' is-compact' : ''} is-${mode}`}>
    {mode === 'login'
      ? field('userid', '用户名', { autoComplete: 'username', placeholder: '请输入用户名' })
      : field('username', '用户名', { autoComplete: 'username', maxLength: 30, placeholder: '3–30 位中英文、数字或下划线' })}
    {field('password', '密码', { type: 'password', autoComplete: mode === 'login' ? 'current-password' : 'new-password', maxLength: 128, placeholder: '请输入密码' })}
    {mode === 'register' ? <>
      {field('repassword', '确认密码', { type: 'password', autoComplete: 'new-password', maxLength: 128, placeholder: '请再次输入密码' })}
      {field('email', '邮箱（必填）', { type: 'email', autoComplete: 'email', maxLength: 120, placeholder: '用于接收账号相关通知' })}
      {regMail ? codeField('email', 'email_code', '邮件验证码', '6 位邮件验证码') : null}
      {field('phone', regSms ? '手机号（必填）' : '手机号（选填）', { type: 'tel', autoComplete: 'tel', maxLength: 30, placeholder: '请输入手机号' })}
      {regSms ? codeField('sms', 'sms_code', '短信验证码', '6 位短信验证码') : null}
      {values.distEnabled ? field('ref', '邀请码（选填）', { maxLength: 16, placeholder: '4–16 位字母或数字' }) : null}
    </> : null}
    {captcha?.enabled ? <label>
      <span>图形验证码</span>
      <span className="captcha-line">
        <input className="focusable" value={values.validate || ''} onChange={(event) => setValue('validate', event.target.value)} maxLength={12} inputMode="numeric" autoComplete="off" placeholder="请输入计算结果" />
        <button type="button" className="captcha-refresh focusable" onClick={() => { setValue('validate', ''); captcha.refresh() }} title="点击刷新验证码"><img src={captchaUrl(captcha.stamp)} alt="点击刷新验证码" /></button>
      </span>
    </label> : null}
  </div>
}

export default function LoginForm({ onClose, onSuccess, initialMode = 'login' }) {
  const { refreshMember, showToast, brandName } = useApp()
  const [mode, setMode] = useState(initialMode)
  const [values, setValues] = useState({ userid: '', username: '', password: '', repassword: '', email: '', phone: '', sms_code: '', email_code: '', ref: '', validate: '' })
  const [error, setError] = useState('')
  const [distEnabled, setDistEnabled] = useState(!!(getBootInfo()?.app?.dist_enabled ?? getBootInfo()?.dist_enabled))
  const [regSms, setRegSms] = useState(Boolean(getBootInfo()?.reg_sms))
  const [regMail, setRegMail] = useState(Boolean(getBootInfo()?.reg_mail))
  const [sendingChannel, setSendingChannel] = useState('')
  const [codeCountdown, setCodeCountdown] = useState({ sms: 0, email: 0 })
  const [codeNotice, setCodeNotice] = useState({ sms: '', email: '' })
  const [submitting, setSubmitting] = useState(false)
  const [qrOpen, setQrOpen] = useState(false)
  const [pair, setPair] = useState(null)
  const [qr, setQr] = useState('')
  const [remoteState, setRemoteState] = useState('')
  const [pairError, setPairError] = useState('')
  const [expires, setExpires] = useState(600)
  const aliveRef = useRef(true)
  const pairRef = useRef(null)
  const busyRef = useRef(false)
  const captcha = useCaptcha()
  const regVerify = regSms || regMail
  const valuesRef = useRef(values)
  valuesRef.current = values
  const modeRef = useRef(mode)
  modeRef.current = mode

  const setValue = (key, value) => setValues((prev) => ({ ...prev, [key]: value }))
  const resetCaptcha = () => { setValues((prev) => ({ ...prev, validate: '' })); captcha.refresh() }

  useEffect(() => {
    let alive = true
    ensureToken().then(() => {
      if (!alive) return
      const boot = getBootInfo()
      setDistEnabled(!!(boot?.app?.dist_enabled ?? boot?.dist_enabled))
      setRegSms(Boolean(boot?.reg_sms))
      setRegMail(Boolean(boot?.reg_mail))
    }).catch(() => {})
    return () => { alive = false }
  }, [])

  useEffect(() => {
    if (codeCountdown.sms <= 0 && codeCountdown.email <= 0) return undefined
    const timer = window.setInterval(() => {
      setCodeCountdown((prev) => ({
        sms: Math.max(0, prev.sms - 1),
        email: Math.max(0, prev.email - 1)
      }))
    }, 1000)
    return () => window.clearInterval(timer)
  }, [codeCountdown.sms > 0, codeCountdown.email > 0])

  const sendCode = async (channel) => {
    if (sendingChannel) return
    const current = valuesRef.current
    const target = channel === 'sms' ? String(current.phone || '').trim() : String(current.email || '').trim()
    if (!target) {
      setError(channel === 'sms' ? '请先填写手机号' : '请先填写邮箱')
      return
    }
    if ((captcha.enabled || regVerify) && !String(current.validate || '').trim()) {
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
        validate: String(current.validate || '').trim()
      })
      const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
        body: body.toString()
      })
      const data = await response.json().catch(() => null)
      if (!data) throw new Error('服务器返回异常')
      if (data.code === 0) {
        const interval = (data.data && data.data.interval) || 60
        setCodeCountdown((prev) => ({ ...prev, [channel]: interval }))
        setCodeNotice((prev) => ({
          ...prev,
          [channel]: `验证码已发送${data.data && data.data.masked ? `至 ${data.data.masked}` : ''}`
        }))
        setValues((prev) => ({ ...prev, validate: '' }))
        captcha.refresh()
      } else {
        if ([1002, 1003, 1006, 1007].includes(data.code)) {
          setValues((prev) => ({ ...prev, validate: '' }))
          captcha.refresh()
        }
        throw new Error(data.msg || '发送失败')
      }
    } catch (err) {
      setError(err.message || '发送失败')
    } finally {
      setSendingChannel('')
    }
  }

  const authenticate = async (payload = {}) => {
    if (busyRef.current) return
    const actionMode = payload.mode || modeRef.current
    const current = { ...valuesRef.current, ...payload, mode: actionMode }
    if (actionMode === 'login') {
      if (!String(current.userid || '').trim() || !current.password) throw new Error('请输入用户名和密码')
    } else {
      if (!String(current.username || '').trim() || !current.password) throw new Error('请填写用户名和密码')
      if (current.password !== current.repassword) throw new Error('两次输入的密码不一致')
      if (!String(current.email || '').trim() || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(current.email)) throw new Error('请正确填写邮箱')
      if (regVerify) {
        const smsCode = String(current.sms_code || '').trim()
        const mailCode = String(current.email_code || '').trim()
        if (regSms && regMail && !smsCode && !mailCode) throw new Error('请填写短信或邮件验证码')
        if (regSms && !regMail && !smsCode) throw new Error('请填写短信验证码')
        if (!regSms && regMail && !mailCode) throw new Error('请填写邮件验证码')
        if (smsCode && !String(current.phone || '').trim()) throw new Error('请先填写手机号')
      }
    }
    busyRef.current = true
    setSubmitting(true)
    setError('')
    try {
      if (actionMode === 'register') {
        await apiPost('register', {
          username: String(current.username).trim(),
          password: current.password,
          repassword: current.repassword,
          email: String(current.email).trim(),
          phone: String(current.phone || '').trim(),
          sms_code: String(current.sms_code || '').trim(),
          email_code: String(current.email_code || '').trim(),
          ref: distEnabled ? String(current.ref || '').trim() : '',
          validate: String(current.validate || '').trim()
        })
      } else {
        await apiPost('login', {
          userid: String(current.userid).trim(),
          pwd: current.password,
          validate: String(current.validate || '').trim()
        })
      }
      await refreshMember()
      showToast(actionMode === 'register' ? '注册成功，已自动登录' : '登录成功，账号收藏已读取')
      if (pairRef.current) {
        const completedPair = pairRef.current
        pairRef.current = null
        // 保留一次性成功回执，手机下次轮询读取后由服务端立即销毁。
        postRemote('result', completedPair, { ok: '1', message: actionMode === 'register' ? '注册成功' : '登录成功' })
          .catch(() => postRemote('destroy', completedPair, {}).catch(() => {}))
      }
      onSuccess?.()
      onClose()
      return true
    } catch (err) {
      setError(err.message || (actionMode === 'register' ? '注册失败' : '登录失败'))
      resetCaptcha()
      if (pairRef.current) {
        postRemote('result', pairRef.current, { ok: '0', message: err.message || '操作失败' }).catch(() => {})
      }
      return false
    } finally {
      busyRef.current = false
      setSubmitting(false)
    }
  }

  useEffect(() => {
    aliveRef.current = true
    return () => {
      aliveRef.current = false
      if (pairRef.current) postRemote('destroy', pairRef.current, {}).catch(() => {})
    }
  }, [])

  useEffect(() => {
    if (!qrOpen) return undefined
    let timer = 0
    let countdown = 0
    let cancelled = false
    const create = async () => {
      try {
        const data = await postRemote('create', null, { scope: 'auth' })
        if (cancelled) {
          remoteRequest('destroy', { session: data.session, token: data.tv_token }, { method: 'POST' }).catch(() => {})
          return
        }
        const next = { session: data.session, token: data.tv_token }
        pairRef.current = next
        if (!cancelled) {
          setPair(data)
          setExpires(data.expires_in || 600)
        }
        const poll = async () => {
          if (cancelled || !pairRef.current) return
          try {
            const data = await remoteRequest('status', pairRef.current)
            if (data.command?.type === 'auth') {
              setError('')
              setRemoteState('手机资料已接收，正在提交…')
              const payload = data.command.payload
              setMode(payload.mode === 'register' ? 'register' : 'login')
              setValues((prev) => ({ ...prev, ...payload, userid: payload.userid || payload.username }))
              const ok = await authenticate(payload)
              if (ok) return
            }
          } catch (pollError) {
            if (pollError.code === 410 || pollError.code === 403) {
              if (!cancelled) setPairError(pollError.message)
              return
            }
            if (!cancelled) setRemoteState('连接中断，正在重试…')
          }
          if (!cancelled) timer = window.setTimeout(poll, 2000)
        }
        poll()
        countdown = window.setInterval(() => setExpires((v) => Math.max(0, v - 1)), 1000)
      } catch (err) {
        if (!cancelled) setPairError(err.message || '无法创建扫码配对')
      }
    }
    create()
    return () => {
      cancelled = true
      window.clearTimeout(timer)
      window.clearInterval(countdown)
    }
  }, [qrOpen]) // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    if (!qrOpen || !pair) return undefined
    let cancelled = false
    const url = new URL('./remote.html', document.baseURI)
    url.searchParams.set('s', pair.session)
    url.searchParams.set('t', pair.phone_token)
    url.searchParams.set('mode', mode)
    url.searchParams.set('scope', 'auth')
    url.searchParams.set('dist', pair.dist_enabled ? '1' : '0')
    url.searchParams.set('captcha', pair.captcha_enabled ? '1' : '0')
    url.searchParams.set('sms', pair.reg_sms ? '1' : '0')
    url.searchParams.set('mail', pair.reg_mail ? '1' : '0')
    QRCode.toDataURL(url.toString(), { width: 420, margin: 1, errorCorrectionLevel: 'M', color: { dark: '#111318', light: '#f4f1e9' } })
      .then((image) => { if (!cancelled) setQr(image) })
      .catch((error) => { if (!cancelled) setPairError(error.message || '二维码生成失败') })
    return () => { cancelled = true }
  }, [qrOpen, pair, mode])

  const switchMode = (next) => {
    if (submitting || next === mode) return
    const keepQr = qrOpen && !!pairRef.current
    setMode(next)
    setError('')
    setPairError('')
    setRemoteState(keepQr ? '等待手机扫码…' : '')
    setValues((prev) => ({
      ...prev,
      userid: next === 'login' ? (prev.userid || prev.username) : prev.userid,
      username: next === 'register' ? (prev.username || prev.userid) : prev.username,
      password: '',
      repassword: '',
      validate: ''
    }))
    // 扫码切换只更新二维码初始模式，不销毁配对、不重置手机验证码会话。
    if (!keepQr) captcha.refresh()
  }

  const openQr = () => {
    setQrOpen(true)
    setQr('')
    setPair(null)
    setPairError('')
    setError('')
    setRemoteState('等待手机扫码…')
  }

  const closeQr = () => {
    setQrOpen(false)
    setQr('')
    setPair(null)
    setError('')
    setPairError('')
    setRemoteState('')
    if (pairRef.current) postRemote('destroy', pairRef.current, {}).catch(() => {})
    pairRef.current = null
    captcha.refresh()
  }

  return <Modal
    title={mode === 'login' ? `登录${brandName}账号` : `注册${brandName}账号`}
    description={mode === 'login' ? '登录后收藏与网站同步，也可使用手机扫码安全输入。' : '注册成功后自动登录；带 * 的邮箱为站点必填项。'}
    onClose={qrOpen ? closeQr : onClose}
    hideClose
    wide={qrOpen}
    className={`auth-modal${qrOpen ? ' auth-qr-modal' : ''}${mode === 'register' ? ' auth-register-modal' : ''}`}
  >
    <div className="auth-mode-tabs" role="tablist" aria-label="账号操作">
      <button type="button" role="tab" aria-selected={mode === 'login'} className={`focusable${mode === 'login' ? ' is-selected' : ''}`} onClick={() => switchMode('login')} data-focus-key="auth-tab-login">登录</button>
      <button type="button" role="tab" aria-selected={mode === 'register'} className={`focusable${mode === 'register' ? ' is-selected' : ''}`} onClick={() => switchMode('register')} data-focus-key="auth-tab-register">注册新账号</button>
    </div>
    {!qrOpen ? <form className={`tv-login-form${mode === 'register' ? ' is-register-form' : ''}`} onSubmit={(event) => { event.preventDefault(); authenticate() }}>
      <button className="auth-qr-switch auth-qr-switch--first focusable" type="button" onClick={openQr} data-focus-key="auth-qr-open" data-autofocus><Icon name="grid" size={22} /><span><strong>手机扫码{mode === 'login' ? '登录' : '注册'}</strong><small>首选方式：用手机输入，避免电视遥控器逐字填写</small></span><Icon name="right" size={18} /></button>
      <div className="auth-form-divider"><span>或使用账号密码</span></div>
      <AuthFields
        mode={mode}
        values={{ ...values, distEnabled }}
        setValue={setValue}
        captcha={{ ...captcha, enabled: captcha.enabled || (mode === 'register' && regVerify) }}
        regSms={regSms}
        regMail={regMail}
        onSendCode={sendCode}
        sendingChannel={sendingChannel}
        codeCountdown={codeCountdown}
        codeNotice={codeNotice}
      />
      {error ? <p className="form-error" role="alert">{error}</p> : null}
      <button className="btn btn-primary focusable" type="submit" disabled={submitting}>{submitting ? '请稍候…' : mode === 'login' ? '登录' : '注册并登录'}</button>
      <p className="login-note">{mode === 'login' ? '还没有账号？切换到“注册新账号”。' : '注册即创建本站会员账号；若站点开启短信/邮件验证，需按网站提示完成。'}游客仍可使用本机收藏与续播。</p>
    </form> : <div className="auth-qr-layout">
      <div className="auth-qr-panel">
        {qr ? <img className="auth-qr-image" src={qr} alt={`手机扫码${mode === 'login' ? '登录' : '注册'}二维码`} /> : <div className="auth-qr-image auth-qr-loading"><span className="spinner" /></div>}
        <span className="remote-live-dot"><i />{expires > 0 ? `有效期 ${Math.floor(expires / 60)}:${String(expires % 60).padStart(2, '0')}` : '已过期'}</span>
      </div>
      <div className="auth-qr-guide">
        <h3>手机扫码{mode === 'login' ? '登录' : '注册'}</h3>
        <p>扫码后在手机页面填写{mode === 'login' ? '用户名、密码和验证码' : '注册资料与验证码'}，并点击发送。电视会自动完成后续操作。</p>
        <p className="auth-security-note"><Icon name="shield" size={17} />资料仅用于本次登录/注册，指令读取后即清除；不会保存到电视浏览器本地。</p>
        {localHostname() ? <div className="remote-address-tip">
          <strong>当前是本机地址，手机无法直接扫码访问。</strong>
          <span>请使用电脑的局域网 IP 地址打开当前 TV 页面，再重新扫码。</span>
        </div> : null}
        {remoteState ? <p className="auth-remote-state">{remoteState}</p> : null}
        {error || pairError ? <p className="form-error" role="alert">{error || pairError}</p> : null}
        <div className="auth-qr-actions">
          <button className="btn btn-quiet focusable" type="button" onClick={closeQr} data-focus-key="auth-qr-back">返回{mode === 'login' ? '登录' : '注册'}表单</button>
          {pairError ? <button className="btn btn-primary focusable" type="button" onClick={() => { closeQr(); setTimeout(openQr, 0) }}>刷新二维码</button> : null}
        </div>
      </div>
    </div>}
  </Modal>
}

export { LoginForm }

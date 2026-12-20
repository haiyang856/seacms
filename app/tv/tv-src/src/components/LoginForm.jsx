import React, { useEffect, useState } from 'react'
import { apiPost, getBootInfo } from '../api/client'
import { useApp } from '../context/AppContext'
import Modal from './Modal'
import Icon from './Icon'

export default function LoginForm({ onClose, onSuccess }) {
  const { refreshMember, showToast, brandName } = useApp()
  const [userid, setUserid] = useState('')
  const [pwd, setPwd] = useState('')
  const [validate, setValidate] = useState('')
  const [captcha, setCaptcha] = useState(!!getBootInfo()?.captcha)
  const [stamp, setStamp] = useState(Date.now())
  const [error, setError] = useState('')
  const [submitting, setSubmitting] = useState(false)

  useEffect(() => { setCaptcha(!!getBootInfo()?.captcha) }, [])

  const submit = async (event) => {
    event.preventDefault()
    if (submitting) return
    if (!userid.trim() || !pwd) { setError('请输入用户名和密码'); return }
    setSubmitting(true)
    setError('')
    try {
      await apiPost('login', { userid: userid.trim(), pwd, validate })
      await refreshMember()
      showToast('登录成功，账号收藏已读取')
      onSuccess?.()
      onClose()
    } catch (err) {
      setError(err.message || '登录失败')
      setValidate('')
      setStamp(Date.now())
    } finally {
      setSubmitting(false)
    }
  }

  return <Modal title={`登录${brandName}账号`} description="登录后收藏将与其他设备同步；密码不会保存在电视本地。" onClose={onClose} hideClose>
    <form className="tv-login-form" onSubmit={submit}>
      <label><span>用户名</span><input className="focusable" value={userid} onChange={(e) => setUserid(e.target.value)} autoComplete="username" placeholder="请输入用户名" /></label>
      <label><span>密码</span><input className="focusable" type="password" value={pwd} onChange={(e) => setPwd(e.target.value)} autoComplete="current-password" placeholder="请输入密码" /></label>
      {captcha ? <label><span>验证码</span><span className="captcha-line"><input className="focusable" value={validate} onChange={(e) => setValidate(e.target.value)} placeholder="请输入验证码" /><button type="button" className="captcha-refresh focusable" onClick={() => setStamp(Date.now())}><img src={`../../include/vdimgck.php?t=${stamp}`} alt="点击刷新验证码" /></button></span></label> : null}
      {error ? <p className="form-error" role="alert">{error}</p> : null}
      <button className="btn btn-primary focusable" type="submit" disabled={submitting} data-autofocus>{submitting ? '登录中…' : '登录'}</button>
      <p className="login-note">没有账号？可前往网站注册。游客模式仍可使用本机收藏与续播。</p>
    </form>
  </Modal>
}

import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { apiGet, apiPost, resolveAsset } from '../../api/client'
import { useRemote } from '../../api/hooks'
import LoadState from '../../components/LoadState'
import { initialOf } from '../../utils/format'
import { MemberGate, MemberNav } from './ui'

function readAvatar(file) {
  return new Promise((resolve, reject) => {
    const reader = new FileReader()
    reader.onerror = () => reject(new Error('读取图片失败'))
    reader.onload = () => {
      const img = new Image()
      img.onerror = () => reject(new Error('图片格式不支持'))
      img.onload = () => {
        const size = 220
        const scale = Math.min(1, size / Math.max(img.width, img.height))
        const canvas = document.createElement('canvas')
        canvas.width = Math.max(1, Math.round(img.width * scale))
        canvas.height = Math.max(1, Math.round(img.height * scale))
        const ctx = canvas.getContext('2d')
        ctx.drawImage(img, 0, 0, canvas.width, canvas.height)
        resolve(canvas.toDataURL('image/jpeg', 0.86))
      }
      img.src = reader.result
    }
    reader.readAsDataURL(file)
  })
}

export default function MemberProfile() {
  const navigate = useNavigate()
  const { data: me, loading, error, reload } = useRemote(
    () =>
      apiGet('myprofile').catch((err) => {
        if (err && err.code === 2001) return { login: false }
        throw err
      }),
    []
  )
  const [email, setEmail] = useState('')
  const [phone, setPhone] = useState('')
  const [oldpwd, setOldpwd] = useState('')
  const [newpwd, setNewpwd] = useState('')
  const [newpwd2, setNewpwd2] = useState('')
  const [avatar, setAvatar] = useState('')
  const [preview, setPreview] = useState('')
  const [removed, setRemoved] = useState(false)
  const [msg, setMsg] = useState('')
  const [errMsg, setErrMsg] = useState('')
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    if (me && me.login) {
      setEmail(me.email || '')
      setPhone(me.phone || '')
      setPreview(me.pic || '')
    }
  }, [me])

  const pickAvatar = async (event) => {
    const file = event.target.files && event.target.files[0]
    event.target.value = ''
    if (!file) return
    if (file.size > 5 * 1024 * 1024) {
      setErrMsg('图片不能超过 5MB')
      return
    }
    try {
      const dataUrl = await readAvatar(file)
      setAvatar(dataUrl)
      setPreview(dataUrl)
      setRemoved(false)
      setErrMsg('')
    } catch (err) {
      setErrMsg(err.message || '图片处理失败')
    }
  }

  const submit = async (event) => {
    event.preventDefault()
    if (saving) return
    if (newpwd && !oldpwd) {
      setErrMsg('修改密码需填写旧密码')
      return
    }
    if (newpwd && newpwd !== newpwd2) {
      setErrMsg('两次输入密码不一致')
      return
    }
    setSaving(true)
    setErrMsg('')
    setMsg('')
    const payload = { email: email.trim(), phone: phone.trim() }
    if (newpwd) {
      payload.oldpwd = oldpwd
      payload.newpwd = newpwd
      payload.newpwd2 = newpwd2
    }
    if (avatar) payload.pic = avatar
    if (removed) payload.pic_remove = 1
    try {
      await apiPost('saveprofile', payload)
      setMsg('资料已更新')
      setOldpwd('')
      setNewpwd('')
      setNewpwd2('')
      setAvatar('')
      setRemoved(false)
      reload()
    } catch (err) {
      setErrMsg(err.message || '保存失败')
    } finally {
      setSaving(false)
    }
  }

  const logged = Boolean(me && me.login)
  const avatarSrc = preview && preview.startsWith('data:') ? preview : resolveAsset(preview)

  return (
    <div className="page page--member">
      <MemberNav title="基本资料" />
      <LoadState loading={loading} error={error} onRetry={reload}>
        {logged ? (
          <form className="m-form" onSubmit={submit}>
            <div className="m-avatar-edit">
              <span className="member-card__avatar m-avatar-edit__img">
                {avatarSrc ? <img src={avatarSrc} alt="" /> : <span>{initialOf(me.username)}</span>}
              </span>
              <div className="m-avatar-edit__actions">
                {me.upic_enabled ? (
                  <label className="btn btn--ghost btn--sm">
                    更换头像
                    <input type="file" accept="image/*" hidden onChange={pickAvatar} />
                  </label>
                ) : (
                  <span className="m-hint">站点未开启头像上传</span>
                )}
                {me.upic_enabled && avatarSrc ? (
                  <button
                    type="button"
                    className="btn btn--ghost btn--sm"
                    onClick={() => {
                      setPreview('')
                      setAvatar('')
                      setRemoved(true)
                    }}
                  >
                    恢复默认
                  </button>
                ) : null}
              </div>
            </div>

            <div className="field">
              <span>邮箱</span>
              <input value={email} onChange={(e) => setEmail(e.target.value)} placeholder="请输入邮箱" type="email" />
            </div>
            <div className="field">
              <span>手机号</span>
              <input value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="请输入手机号" inputMode="tel" />
            </div>

            <div className="m-form-divider">修改密码（不修改请留空）</div>
            <div className="field">
              <span>旧密码</span>
              <input value={oldpwd} onChange={(e) => setOldpwd(e.target.value)} type="password" autoComplete="current-password" />
            </div>
            <div className="field">
              <span>新密码</span>
              <input value={newpwd} onChange={(e) => setNewpwd(e.target.value)} type="password" autoComplete="new-password" />
            </div>
            <div className="field">
              <span>确认新密码</span>
              <input value={newpwd2} onChange={(e) => setNewpwd2(e.target.value)} type="password" autoComplete="new-password" />
            </div>

            {errMsg ? <p className="auth-error">{errMsg}</p> : null}
            {msg ? <p className="m-ok">{msg}</p> : null}

            <div className="m-form-actions">
              <button type="submit" className="btn btn--primary btn--wide" disabled={saving}>
                {saving ? '保存中…' : '保存修改'}
              </button>
              <button type="button" className="btn btn--ghost" onClick={() => navigate('/member')}>
                返回
              </button>
            </div>
          </form>
        ) : (
          <MemberGate text="请先登录后修改资料" />
        )}
      </LoadState>
    </div>
  )
}

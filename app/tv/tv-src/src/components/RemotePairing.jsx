import React, { useEffect, useRef, useState } from 'react'
import QRCode from 'qrcode'
import Modal from './Modal'
import Icon from './Icon'

const ENDPOINT = import.meta.env.DEV ? '/remote.php' : './remote.php'

function remoteUrl(action, session, token, extra = {}) {
  const url = new URL(ENDPOINT, document.baseURI)
  url.searchParams.set('action', action)
  url.searchParams.set('session', session)
  url.searchParams.set('token', token)
  Object.entries(extra).forEach(([key, value]) => url.searchParams.set(key, value))
  return url
}

export default function RemotePairing({ onClose, onCommand, showToast, scope = 'search', pool = null, continuous = false, onResult = null }) {
  const [pair, setPair] = useState(null)
  const [qr, setQr] = useState('')
  const [error, setError] = useState('')
  const [expires, setExpires] = useState(600)
  const [manualHost, setManualHost] = useState('')
  const aliveRef = useRef(true)
  const commandRef = useRef(onCommand)
  commandRef.current = onCommand
  const sessionRef = useRef(null)

  const destroyPair = (pair) => {
    if (!pair?.session || !pair?.tv_token) return
    const url = remoteUrl('destroy', pair.session, pair.tv_token)
    fetch(url, { method: 'POST', credentials: 'same-origin', keepalive: true }).catch(() => {})
  }

  const closePairing = () => {
    destroyPair(sessionRef.current)
    sessionRef.current = null
    onClose()
  }

  useEffect(() => {
    aliveRef.current = true
    let pollTimer = 0
    let countdownTimer = 0

    const create = async () => {
      try {
        const response = await fetch(remoteUrl('create'), { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' }, body: new URLSearchParams({ scope, ...(pool || {}) }).toString() })
        const json = await response.json()
        if (json.code !== 200) throw new Error(json.msg || '创建配对失败')
        if (!aliveRef.current) return
        const data = json.data
        sessionRef.current = data
        if (scope === 'danmaku') window.dispatchEvent(new CustomEvent('sea-dm-pair', { detail: data }))
        setPair(data)
        setExpires(data.expires_in || 600)

        const url = new URL('./remote.html', document.baseURI)
        // 本机回环地址不能用于手机扫码，优先显示当前主机的局域网地址。
        const hostname = window.location.hostname
        if (!hostname || ['127.0.0.1', 'localhost', '::1'].includes(hostname)) {
          setManualHost(window.location.origin)
        }
        url.searchParams.set('s', data.session)
        url.searchParams.set('t', data.phone_token)
        url.searchParams.set('scope', scope)
        url.searchParams.set('mode', scope === 'danmaku' ? 'danmaku' : 'search')
        const qrData = url.toString()
        const image = await QRCode.toDataURL(qrData, {
          width: 420,
          margin: 1,
          errorCorrectionLevel: 'M',
          color: { dark: '#111318', light: '#f4f1e9' }
        })
        if (aliveRef.current) setQr(image)

        const poll = async () => {
          if (!aliveRef.current || !sessionRef.current) return
          try {
            const current = sessionRef.current
            const response = await fetch(remoteUrl('status', current.session, current.tv_token), { credentials: 'same-origin', cache: 'no-store' })
            const json = await response.json()
            if (json.code === 410) {
              if (aliveRef.current) setError('配对已过期，请关闭后重新打开扫码入口')
              return
            }
            if (json.code === 200 && json.data?.command) {
              await commandRef.current(json.data.command)
              if (continuous && scope === 'danmaku') {
                pollTimer = window.setTimeout(poll, 1000)
                return
              }
              closePairing()
              return
            }
            if (continuous && scope === 'danmaku' && json.data?.result) {
              onResult?.(json.data.result)
            }
          } catch (pollError) {
            // 单次轮询失败不打断配对，下一轮继续。
          }
          if (aliveRef.current) pollTimer = window.setTimeout(poll, 2000)
        }
        poll()
        countdownTimer = window.setInterval(() => setExpires((value) => Math.max(0, value - 1)), 1000)
      } catch (createError) {
        if (aliveRef.current) setError(createError.message || '无法启动手机输入服务')
      }
    }
    create()
    return () => {
      aliveRef.current = false
      window.clearTimeout(pollTimer)
      window.clearInterval(countdownTimer)
      destroyPair(sessionRef.current)
      sessionRef.current = null
    }
  }, []) // eslint-disable-line react-hooks/exhaustive-deps

  const phoneUrl = pair ? (() => {
    const url = new URL('./remote.html', document.baseURI)
    if (manualHost) {
      try {
        const base = new URL(manualHost)
        url.protocol = base.protocol
        url.host = base.host
      } catch (error) { /* 保留当前地址 */ }
    }
    url.searchParams.set('s', pair.session)
    url.searchParams.set('t', pair.phone_token)
    return url.toString()
  })() : ''

  return <Modal title="手机扫码输入" description="手机和电视访问同一个站点，扫码后可输入中文并发送到电视。" onClose={closePairing} wide>
    <div className="remote-pair">
      <div className="remote-qr-panel">
        {qr ? <img className="remote-qr" src={qr} alt="手机输入二维码" /> : <div className="remote-qr remote-qr-loading"><span className="spinner" /></div>}
        <span className={`remote-live-dot${error ? ' is-error' : ''}`}><i />{error ? '配对不可用' : expires > 0 ? `等待手机连接 · ${Math.floor(expires / 60)}:${String(expires % 60).padStart(2, '0')}` : '已过期'}</span>
      </div>
      <div className="remote-guide">
        <h3><span>01</span>打开手机相机扫码</h3>
        <p>使用手机浏览器打开输入页，无需安装 App。</p>
        <h3><span>02</span>输入并发送</h3>
        <p>{scope === 'danmaku' ? '输入弹幕后发送，电视以当前登录会员身份发布，可连续发送。' : '支持中文、全拼、首字母；发送后电视自动显示搜索结果。'}</p>
        {['127.0.0.1', 'localhost', '::1'].includes(window.location.hostname) ? <div className="remote-address-tip">
          <strong>当前使用的是本机地址，手机无法直接访问。</strong>
          <span>请使用电脑的局域网 IP 地址打开当前 TV 页面，再重新扫码。</span>
        </div> : null}
        {phoneUrl ? <div className="remote-manual"><span>无法扫码？在手机浏览器打开</span><code>{phoneUrl}</code></div> : null}
        {error ? <p className="form-error">{error}</p> : null}
        <div className="remote-security"><Icon name="shield" size={16} />{scope === 'danmaku' ? '配对仅用于弹幕文字中继，不转移手机登录态，10 分钟后自动失效。' : '配对仅用于本次搜索，10 分钟后自动失效，不读取账号信息。'}</div>
      </div>
    </div>
  </Modal>
}

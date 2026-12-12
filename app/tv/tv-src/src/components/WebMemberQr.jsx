import React, { useEffect, useState } from 'react'
import QRCode from 'qrcode'
import Modal from './Modal'
import Icon from './Icon'
import { siteRootUrl } from '../api/client'

export function webMemberUrl() {
  return new URL('member', siteRootUrl()).toString()
}

export default function WebMemberQr({ onClose }) {
  const [qr, setQr] = useState('')
  const url = webMemberUrl()
  const localHost = ['127.0.0.1', 'localhost', '::1'].includes(window.location.hostname)
  useEffect(() => {
    let alive = true
    QRCode.toDataURL(url, {
      width: 420,
      margin: 1,
      errorCorrectionLevel: 'M',
      color: { dark: '#111318', light: '#f4f1e9' }
    }).then((image) => { if (alive) setQr(image) }).catch(() => {})
    return () => { alive = false }
  }, [url])
  return <Modal
    title="扫码访问手机版用户中心"
    description="在手机浏览器中打开网站会员中心，管理资料、会员、充值与已购影片。"
    onClose={onClose}
    wide
    className="web-member-qr-modal"
    footer={<button className="btn btn-primary focusable" type="button" onClick={onClose} data-autofocus data-focus-key="web-member-qr-close">知道了</button>}
  >
    <div className="web-member-qr-layout">
      <div className="web-member-qr-panel">
        {qr ? <img src={qr} alt={`手机访问 ${url}`} /> : <div className="remote-qr remote-qr-loading"><span className="spinner" /></div>}
      </div>
      <div className="web-member-qr-guide">
        <h3><Icon name="user" size={21} />手机访问网站会员中心</h3>
        <p>扫码后打开的是 <code>/member</code> 网站会员中心，不是 TV 配对页，也不是手机 App 页面。</p>
        <code className="web-member-url">{url}</code>
        {localHost ? <div className="remote-address-tip">
          <strong>当前使用本机地址，手机无法直接访问。</strong>
          <span>请使用电脑的局域网 IP 或正式域名打开 TV 页面后重新扫码。</span>
        </div> : null}
      </div>
    </div>
  </Modal>
}

import React, { useEffect, useState } from 'react'
import Modal from './Modal'
import Icon from './Icon'
import { installKernel, markKernelPrompted, refreshKernelState, restartKernelApp, setKernelMode, subscribeKernel } from '../utils/kernel'

const BENEFITS = [
  ['play', '更稳定的大屏播放', 'X5 内核对网页视频播放做了专门优化，减少部分电视芯片上的卡顿与黑屏。'],
  ['fullscreen', '更好的兼容性', '改善 4K、H.265 与全屏播放的兼容表现，降低播放器加载失败的概率。'],
  ['download', '随时可以切回', '安装后重启客户端即可切换，在「设置 · 播放内核」中可随时切回内置内核。']
]

export default function KernelInstallPrompt({ onClose }) {
  const [kernel, setKernel] = useState(() => refreshKernelState())
  const [error, setError] = useState('')

  useEffect(() => subscribeKernel((next) => {
    setKernel(next)
    if (next.x5Installed) setError('')
  }), [])

  const close = () => {
    markKernelPrompted()
    onClose()
  }

  const install = () => {
    setError('')
    try {
      installKernel()
    } catch (err) {
      setError(err.message || '安装失败，请稍后重试')
    }
  }

  const useSystem = () => {
    markKernelPrompted()
    setKernelMode('system')
    onClose()
  }

  const restart = () => {
    if (!restartKernelApp()) setError('请完全关闭并重新打开 TV 客户端，内核切换才会生效。')
  }

  const footer = kernel.x5Installed
    ? <>
        <button className="btn btn-quiet focusable" type="button" onClick={close}>稍后重启</button>
        <button className="btn btn-primary focusable" type="button" onClick={restart} data-autofocus><Icon name="refresh" />重启应用</button>
      </>
    : <>
        <button className="btn btn-quiet focusable" type="button" onClick={useSystem}>使用内置内核</button>
        <button className="btn btn-primary focusable" type="button" onClick={install} disabled={kernel.downloading} data-autofocus>
          <Icon name={kernel.downloading ? 'refresh' : 'download'} />{kernel.downloading ? `正在下载 ${kernel.progress}%` : '立即下载并安装'}
        </button>
      </>

  return <Modal title="安装腾讯 X5 内核" description="首次使用建议安装 X5 内核，获得更稳定的大屏视频播放体验。" onClose={close} footer={footer}>
    <div className="kernel-benefits">
      {BENEFITS.map(([icon, title, text]) => <div className="kernel-benefit" key={title}>
        <Icon name={icon} />
        <div><strong>{title}</strong>{text}</div>
      </div>)}
    </div>
    {kernel.downloading ? <div className="kernel-progress" role="progressbar" aria-valuenow={kernel.progress} aria-valuemin="0" aria-valuemax="100"><span style={{ width: `${kernel.progress}%` }} /></div> : null}
    {kernel.message ? <p className="kernel-message">{kernel.message}</p> : null}
    {error ? <p className="kernel-message is-error">{error}</p> : null}
    <p className="kernel-message">X5 内核由腾讯提供，仅在 TV 客户端内安装，不会影响网站账号与观看记录。</p>
  </Modal>
}

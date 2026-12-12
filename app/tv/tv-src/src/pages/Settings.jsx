import React, { useEffect, useState } from 'react'
import { useApp } from '../context/AppContext'
import Icon from '../components/Icon'
import Modal from '../components/Modal'
import { clearImageCache, formatImageCacheSize, isImageCacheSupported, refreshImageCacheUsage, subscribeImageCache } from '../utils/imageCache'
import { installKernel, refreshKernelState, restartKernelApp, setKernelMode, subscribeKernel } from '../utils/kernel'

function Switch({ settingKey, title, description, checked }) {
  const { updateSettings } = useApp()
  return <div className="setting-row setting-row--switch"><div className="setting-copy"><h2>{title}</h2><p>{description}</p></div><button type="button" className="switch focusable" role="switch" aria-checked={checked} aria-label={title} onClick={() => updateSettings(settingKey)} data-focus-key={`setting-${settingKey}`} /></div>
}

function KernelSetting() {
  const { showToast } = useApp()
  const [kernel, setKernel] = useState(() => refreshKernelState())
  const [error, setError] = useState('')
  const needsRestart = kernel.preference === 'x5' ? kernel.x5Installed && kernel.active !== 'x5' : kernel.active === 'x5'
  const running = kernel.active === 'x5' ? `腾讯 X5 内核${kernel.x5Version ? ` ${kernel.x5Version}` : ''}` : '内置内核'
  const detail = kernel.downloading
    ? `正在下载 X5 内核 ${kernel.progress}%…`
    : kernel.active === 'x5'
      ? '当前使用腾讯 X5 内核播放，视频解码与全屏兼容更稳定。'
      : kernel.x5Installed
        ? `X5 内核${kernel.x5Version ? ` ${kernel.x5Version}` : ''} 已安装，重启客户端后切换。`
        : '当前使用系统内置内核，可下载 X5 内核后切换。'
  const envNote = kernel.preview
    ? '预览模式：可查看内核设置与首次安装提示。'
    : !kernel.bridge || !kernel.supported
      ? '腾讯 X5 内核仅在支持内核管理的 TV 客户端内可用，当前环境无法切换。'
      : '切换内核后需要重启客户端生效，网站账号与观看记录不受影响。'

  useEffect(() => {
    refreshKernelState()
    return subscribeKernel(setKernel)
  }, [])

  const choose = (mode) => {
    setError('')
    if (!kernel.bridge && !kernel.preview) {
      showToast('当前环境不支持切换播放内核')
      return
    }
    const needRestart = setKernelMode(mode)
    if (mode === 'system') showToast(needRestart ? '已选择内置内核，重启客户端后生效' : '已选择内置内核')
    else showToast(kernel.x5Installed ? '已选择 X5 内核，重启客户端后生效' : '已选择 X5 内核，请先下载安装')
  }

  const install = () => {
    setError('')
    try {
      installKernel()
    } catch (err) {
      const message = err.message || '内核下载失败，请稍后重试'
      setError(message)
      showToast(message)
    }
  }

  const restart = () => {
    if (!restartKernelApp()) showToast('请完全关闭并重新打开 TV 客户端完成内核切换')
  }

  return <div className="setting-row kernel-setting-row">
    <div className="setting-copy">
      <h2>播放内核</h2>
      <div className="kernel-status-line"><span className={`kernel-status${kernel.active === 'x5' ? '' : ' is-system'}`}>{running}</span></div>
      <p>{detail}</p>
      {kernel.downloading ? <div className="kernel-progress" role="progressbar" aria-valuenow={kernel.progress} aria-valuemin="0" aria-valuemax="100"><span style={{ width: `${kernel.progress}%` }} /></div> : null}
      {kernel.message && !error ? <p className="kernel-message">{kernel.message}</p> : null}
      {error ? <p className="kernel-message is-error">{error}</p> : null}
      <p className="kernel-message">{envNote}</p>
    </div>
    <div className="kernel-actions">
      <div className="segmented" role="group" aria-label="播放内核">{[['system', '内置内核'], ['x5', '腾讯 X5']].map(([value, label]) => <button type="button" key={value} className={`segment-button focusable${kernel.preference === value ? ' is-selected' : ''}`} onClick={() => choose(value)} data-focus-key={`kernel-${value}`} aria-pressed={kernel.preference === value}>{label}</button>)}</div>
      {!kernel.x5Installed ? <button className="btn btn-primary btn-small focusable" type="button" onClick={install} disabled={kernel.downloading} data-focus-key="settings-install-kernel"><Icon name={kernel.downloading ? 'refresh' : 'download'} />{kernel.downloading ? `下载中 ${kernel.progress}%` : '下载并安装'}</button> : null}
      {needsRestart && kernel.bridge ? <button className="btn btn-quiet btn-small focusable" type="button" onClick={restart} data-focus-key="settings-restart-kernel"><Icon name="refresh" />重启应用</button> : null}
      <button className="btn btn-quiet btn-small focusable" type="button" onClick={() => refreshKernelState()} data-focus-key="settings-check-kernel">重新检测</button>
    </div>
  </div>
}

export default function Settings() {
  const { settings, updateSettings, resetSettings, clearHistory, clearFavorites, member, showToast, brandName } = useApp()
  const [modal, setModal] = useState('')
  const [cacheBytes, setCacheBytes] = useState(0)
  const [clearingCache, setClearingCache] = useState(false)
  const cacheSupported = isImageCacheSupported()
  const cacheLimit = Number(settings.imageCacheSize) || 0

  useEffect(() => {
    refreshImageCacheUsage()
    return subscribeImageCache(setCacheBytes)
  }, [])

  const clearCache = async () => {
    setClearingCache(true)
    try {
      await clearImageCache()
      await refreshImageCacheUsage()
      showToast('图片缓存已清空')
      setModal('')
    } catch (error) {
      showToast('图片缓存清空失败，请稍后重试')
    } finally {
      setClearingCache(false)
    }
  }

  return <div className="page-container">
    <div className="page-intro"><div><span className="eyebrow">PREFERENCES</span><h1 style={{ marginTop: 14 }}>设置</h1><p>让播放与浏览更符合电视观看习惯。</p></div></div>
    <div className="settings-list">
      <KernelSetting />
      <Switch settingKey="autoRotate" title="首页自动轮播" description="主视觉每 8 秒切换；遥控器焦点位于轮播区域或页面滚动后暂停。" checked={settings.autoRotate} />
      <Switch settingKey="autoplayNext" title="自动连播下一集" description="当前剧集播放结束后自动进入同线路下一集；电影不会跳转。" checked={settings.autoplayNext} />
      <Switch settingKey="reduceMotion" title="减少界面动态效果" description="关闭页面过渡、海报缩放与平滑滚动，并尊重系统减弱动态效果设置。" checked={settings.reduceMotion} />
      <div className="setting-row"><div className="setting-copy"><h2>首选清晰度</h2><p>仅作为播放偏好保存，实际清晰度取决于采集片源和解析线路。</p></div><div className="segmented" role="group" aria-label="首选清晰度">{[['auto', '自动'], ['1080', '1080P'], ['4k', '4K']].map(([value, label]) => <button type="button" key={value} className={`segment-button focusable${settings.quality === value ? ' is-selected' : ''}`} onClick={() => updateSettings('quality', value)} data-focus-key={`quality-${value}`} aria-pressed={settings.quality === value}>{label}</button>)}</div></div>
      {cacheSupported ? <div className="setting-row cache-setting-row"><div className="setting-copy"><h2>图片缓存</h2><p>当前占用 {formatImageCacheSize(cacheBytes)}{cacheLimit > 0 ? ` / 上限 ${cacheLimit} MB` : ' · 已关闭'}。再次浏览时优先读取本机图片，超出上限自动清理最久未使用的缓存。</p></div><div className="segmented cache-size-options" role="group" aria-label="图片缓存大小">{[[0, '关闭'], [100, '100MB'], [200, '200MB'], [500, '500MB'], [1024, '1GB']].map(([value, label]) => <button type="button" key={value} className={`segment-button focusable${cacheLimit === value ? ' is-selected' : ''}`} onClick={() => updateSettings('imageCacheSize', value)} data-focus-key={`image-cache-${value}`} aria-pressed={cacheLimit === value}>{label}</button>)}</div><button className="btn btn-quiet btn-small focusable" type="button" onClick={() => { if (cacheBytes > 0) setModal('image-cache'); else showToast('当前没有可清空的图片缓存') }} aria-disabled={cacheBytes <= 0 || clearingCache} data-focus-key="settings-clear-image-cache">清空缓存</button></div> : null}
      <div className="setting-row"><div className="setting-copy"><h2>清除本机观看记录</h2><p>删除当前电视上的播放位置与线路记忆，不影响网站账号数据。</p></div><button className="btn btn-quiet btn-small focusable" type="button" onClick={() => setModal('history')} data-focus-key="settings-clear-history">清空记录</button></div>
      <div className="setting-row"><div className="setting-copy"><h2>清除本机收藏</h2><p>{member ? '当前登录的是账号收藏，需在网站或账号中心管理；此按钮仅清理游客收藏。' : '仅删除当前设备保存的游客收藏，不影响账号收藏。'}</p></div><button className="btn btn-quiet btn-small focusable" type="button" onClick={() => setModal('favorites')} data-focus-key="settings-clear-favorites">清理游客收藏</button></div>
    </div>
    <div className="settings-actions">
      <button className="btn btn-quiet focusable" type="button" onClick={() => { resetSettings(); showToast('已恢复默认设置') }} data-focus-key="reset-settings"><Icon name="refresh" />恢复默认设置</button>
      <button className="btn btn-quiet focusable" type="button" onClick={() => setModal('help')} data-focus-key="show-help"><Icon name="help" />遥控器帮助</button>
      <button className="btn btn-quiet focusable" type="button" onClick={() => setModal('about')} data-focus-key="show-about"><Icon name="shield" />关于{brandName} TV</button>
    </div>
    {modal ? <Modal title={modal === 'help' ? '遥控器使用帮助' : modal === 'about' ? `关于${brandName} TV` : modal === 'image-cache' ? '清空图片缓存？' : '确认清理本机数据？'} onClose={() => setModal('')} footer={modal === 'image-cache' || modal === 'history' || modal === 'favorites' ? null : <button className="btn btn-primary focusable" type="button" onClick={() => setModal('')} data-autofocus>知道了</button>}>
      {modal === 'help' ? <div className="modal-about"><p><strong>方向键</strong>：在导航、海报、筛选和按钮之间移动焦点；横向海报会自动滚动到可见区域。</p><p><strong>Enter / 确认</strong>：打开详情、播放或执行操作。</p><p><strong>返回</strong>：先关闭弹窗；普通页面返回上一级，首页返回顶部导航。</p><p><strong>播放器</strong>：返回键第一次隐藏控制栏，5 秒内再按一次退出播放；左右键快退/快进 10 秒并在画面中央显示时间，上/下键唤出控制栏。</p><p><strong>鼠标 / 触屏</strong>：可直接点击和横向滑动海报轨道。</p></div> : null}
      {modal === 'about' ? <div className="modal-about"><p>{brandName} TV 为您提供影片浏览、搜索、收藏、选集与观看进度续播服务。</p><p>登录后，账号收藏可与其他设备同步；游客收藏、搜索历史、偏好设置与播放进度仅保存在当前电视浏览器。</p><p>如遇视频无法播放，请切换线路或稍后重试。</p></div> : null}
      {modal === 'image-cache' ? <div className="modal-about"><p>将删除本机已保存的海报和背景图片副本，当前页面不受影响；下次浏览时需要重新加载图片。收藏、观看记录和账号信息不会被删除。</p></div> : null}
      {modal === 'history' || modal === 'favorites' ? <div className="modal-about"><p>仅清除当前电视浏览器中的{modal === 'history' ? '观看进度与线路记忆' : '游客收藏'}，此操作无法撤销。</p></div> : null}
      {modal === 'image-cache' || modal === 'history' || modal === 'favorites' ? <div className="modal-actions"><button className="btn btn-quiet focusable" onClick={() => setModal('')} data-autofocus>取消</button><button className="btn btn-danger focusable" disabled={clearingCache} data-focus-key="confirm-clear-data" onClick={() => { if (modal === 'image-cache') clearCache(); else { if (modal === 'history') clearHistory(); else clearFavorites(); setModal(''); showToast('本机数据已清空') } }}>{modal === 'image-cache' && clearingCache ? '正在清空…' : '确认清空'}</button></div> : null}
    </Modal> : null}
  </div>
}

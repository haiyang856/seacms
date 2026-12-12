import React, { useEffect, useState } from 'react'
import { useApp } from '../context/AppContext'
import Icon from '../components/Icon'
import Modal from '../components/Modal'
import { clearImageCache, formatImageCacheSize, isImageCacheSupported, refreshImageCacheUsage, subscribeImageCache } from '../utils/imageCache'

function Switch({ settingKey, title, description, checked }) {
  const { updateSettings } = useApp()
  return <div className="setting-row setting-row--switch"><div className="setting-copy"><h2>{title}</h2><p>{description}</p></div><button type="button" className="switch focusable" role="switch" aria-checked={checked} aria-label={title} onClick={() => updateSettings(settingKey)} data-focus-key={`setting-${settingKey}`} /></div>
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

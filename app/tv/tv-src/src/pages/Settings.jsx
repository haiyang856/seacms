import React, { useEffect, useState } from 'react'
import { useApp } from '../context/AppContext'
import Icon from '../components/Icon'
import Modal from '../components/Modal'
import { clearImageCache, formatImageCacheSize, isImageCacheSupported, refreshImageCacheUsage, subscribeImageCache } from '../utils/imageCache'

const QUALITY_OPTIONS = [['auto', '自动'], ['1080', '1080P'], ['4k', '4K']]
const CACHE_OPTIONS = [[0, '关闭'], [100, '100MB'], [200, '200MB'], [500, '500MB'], [1024, '1GB']]

function SettingRow({ focusKey, title, description, pressed, onActivate, className = '', children }) {
  const interactive = Boolean(onActivate)
  const onKeyDown = (event) => {
    if (!interactive) return
    if (event.key === 'Enter' || event.key === ' ') {
      event.preventDefault()
      onActivate()
    }
  }
  return (
    <div
      className={`setting-row${interactive ? ' focusable' : ''}${className ? ` ${className}` : ''}`}
      role={interactive ? 'button' : undefined}
      tabIndex={interactive ? 0 : undefined}
      data-focus-key={interactive ? focusKey : undefined}
      aria-pressed={pressed}
      onClick={interactive ? onActivate : undefined}
      onKeyDown={onKeyDown}
    >
      <div className="setting-copy"><h2>{title}</h2><p>{description}</p></div>
      {children}
    </div>
  )
}

export default function Settings() {
  const { settings, updateSettings, resetSettings, clearHistory, clearFavorites, member, showToast, brandName, appConfig } = useApp()
  const aboutHtml = String(appConfig?.about_tv?.html || '').trim()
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
      <SettingRow focusKey="setting-autoRotate" title="首页自动轮播" description="主视觉每 8 秒切换；遥控器焦点位于轮播区域或页面滚动后暂停。" pressed={settings.autoRotate} onActivate={() => updateSettings('autoRotate')}>
        <span className="switch" aria-checked={settings.autoRotate} />
      </SettingRow>
      <SettingRow focusKey="setting-autoplayNext" title="自动连播下一集" description="当前剧集播放结束后自动进入同线路下一集；电影不会跳转。" pressed={settings.autoplayNext} onActivate={() => updateSettings('autoplayNext')}>
        <span className="switch" aria-checked={settings.autoplayNext} />
      </SettingRow>
      <SettingRow focusKey="setting-reduceMotion" title="减少界面动态效果" description="关闭页面过渡、海报缩放与平滑滚动，并尊重系统减弱动态效果设置。" pressed={settings.reduceMotion} onActivate={() => updateSettings('reduceMotion')}>
        <span className="switch" aria-checked={settings.reduceMotion} />
      </SettingRow>
      <SettingRow focusKey="setting-quality" title="首选清晰度" description="用左右键在清晰度选项间移动，确认键选中；仅作为播放偏好保存，实际清晰度取决于采集片源和解析线路。">
        <span className="segmented" role="group" aria-label="首选清晰度">{QUALITY_OPTIONS.map(([value, label]) => <button type="button" key={value} className={`segment-button focusable${settings.quality === value ? ' is-selected' : ''}`} data-focus-key={`setting-quality-${value}`} onClick={() => updateSettings('quality', value)} aria-pressed={settings.quality === value}>{label}</button>)}</span>
      </SettingRow>
      {cacheSupported ? <SettingRow focusKey="setting-imageCacheSize" className="cache-setting-row" title="图片缓存" description={`当前占用 ${formatImageCacheSize(cacheBytes)}${cacheLimit > 0 ? ` / 上限 ${cacheLimit} MB` : ' · 已关闭'}。用左右键选择缓存上限，超出上限自动清理最久未使用的缓存。`}>
        <span className="segmented cache-size-options" role="group" aria-label="图片缓存大小">{CACHE_OPTIONS.map(([value, label]) => <button type="button" key={value} className={`segment-button focusable${cacheLimit === value ? ' is-selected' : ''}`} data-focus-key={`setting-imageCacheSize-${value}`} onClick={() => updateSettings('imageCacheSize', value)} aria-pressed={cacheLimit === value}>{label}</button>)}</span>
        <button className="btn btn-quiet btn-small focusable" type="button" onClick={() => { if (cacheBytes > 0) setModal('image-cache'); else showToast('当前没有可清空的图片缓存') }} disabled={clearingCache} data-focus-key="settings-clear-image-cache">清空缓存</button>
      </SettingRow> : null}
      <SettingRow focusKey="setting-clear-history" title="清除本机观看记录" description="删除当前电视上的播放位置与线路记忆，不影响网站账号数据。" onActivate={() => setModal('history')}>
        <span className="btn btn-quiet btn-small">清空记录</span>
      </SettingRow>
      <SettingRow focusKey="setting-clear-favorites" title="清除本机收藏" description={member ? '当前登录的是账号收藏，需在网站或账号中心管理；此按钮仅清理游客收藏。' : '仅删除当前设备保存的游客收藏，不影响账号收藏。'} onActivate={() => setModal('favorites')}>
        <span className="btn btn-quiet btn-small">清理游客收藏</span>
      </SettingRow>
    </div>
    <div className="settings-actions">
      <button className="btn btn-quiet focusable" type="button" onClick={() => setModal('reset')} data-focus-key="reset-settings"><Icon name="refresh" />恢复默认设置</button>
      <button className="btn btn-quiet focusable" type="button" onClick={() => setModal('help')} data-focus-key="show-help"><Icon name="help" />遥控器帮助</button>
      <button className="btn btn-quiet focusable" type="button" onClick={() => setModal('about')} data-focus-key="show-about"><Icon name="shield" />关于{brandName} TV</button>
    </div>
    {modal ? <Modal title={modal === 'help' ? '遥控器使用帮助' : modal === 'about' ? `关于${brandName} TV` : modal === 'reset' ? '恢复默认设置？' : modal === 'image-cache' ? '清空图片缓存？' : '确认清理本机数据？'} onClose={() => setModal('')} hideClose={modal === 'help' || modal === 'about'} footer={null}>
      {modal === 'help' ? <div className="modal-about"><p><strong>方向键</strong>：在导航、海报、筛选和按钮之间移动焦点；横向海报会自动滚动到可见区域。</p><p><strong>Enter / 确认</strong>：打开详情、播放或执行操作。</p><p><strong>返回</strong>：先关闭弹窗；普通页面返回上一级，首页返回顶部导航。</p><p><strong>播放器</strong>：返回键第一次隐藏控制栏，5 秒内再按一次退出播放；左右键快退/快进 10 秒并在画面中央显示时间，上/下键唤出控制栏。</p><p><strong>鼠标 / 触屏</strong>：可直接点击和横向滑动海报轨道。</p></div> : null}
      {modal === 'about' ? (aboutHtml ? <div className="modal-about" dangerouslySetInnerHTML={{ __html: aboutHtml }} /> : <div className="modal-about"><p>{brandName} TV 为您提供影片浏览、搜索、收藏、选集与观看进度续播服务。</p><p>登录后，账号收藏可与其他设备同步；游客收藏、搜索历史、偏好设置与播放进度仅保存在当前电视浏览器。</p><p>如遇视频无法播放，请切换线路或稍后重试。</p></div>) : null}
      {modal === 'help' || modal === 'about' ? <div className="modal-actions"><button className="btn btn-primary focusable" type="button" onClick={() => setModal('')} data-autofocus data-focus-key="confirm-info-modal">知道了</button></div> : null}
      {modal === 'image-cache' ? <div className="modal-about"><p>将删除本机已保存的海报和背景图片副本，当前页面不受影响；下次浏览时需要重新加载图片。收藏、观看记录和账号信息不会被删除。</p></div> : null}
      {modal === 'history' || modal === 'favorites' ? <div className="modal-about"><p>仅清除当前电视浏览器中的{modal === 'history' ? '观看进度与线路记忆' : '游客收藏'}，此操作无法撤销。</p></div> : null}
      {modal === 'reset' ? <div className="modal-about"><p>将恢复播放、弹幕、清晰度与图片缓存等偏好设置；本机观看记录、收藏和账号信息不受影响。</p></div> : null}
      {modal === 'reset' ? <div className="modal-actions"><button className="btn btn-quiet focusable" onClick={() => setModal('')} data-autofocus>取消</button><button className="btn btn-primary focusable" data-focus-key="confirm-reset-settings" onClick={() => { resetSettings(); setModal(''); showToast('已恢复默认设置') }}>确认恢复</button></div> : null}
      {modal === 'image-cache' || modal === 'history' || modal === 'favorites' ? <div className="modal-actions"><button className="btn btn-quiet focusable" onClick={() => setModal('')} data-autofocus>取消</button><button className="btn btn-danger focusable" disabled={clearingCache} data-focus-key="confirm-clear-data" onClick={() => { if (modal === 'image-cache') clearCache(); else { if (modal === 'history') clearHistory(); else clearFavorites(); setModal(''); showToast('本机数据已清空') } }}>{modal === 'image-cache' && clearingCache ? '正在清空…' : '确认清空'}</button></div> : null}
    </Modal> : null}
  </div>
}

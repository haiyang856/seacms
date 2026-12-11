import React, { useState } from 'react'
import { useApp } from '../context/AppContext'
import Icon from '../components/Icon'
import Modal from '../components/Modal'

function Switch({ settingKey, title, description, checked }) {
  const { updateSettings } = useApp()
  return <div className="setting-row"><div className="setting-copy"><h2>{title}</h2><p>{description}</p></div><button type="button" className="switch focusable" role="switch" aria-checked={checked} aria-label={title} onClick={() => updateSettings(settingKey)} data-focus-key={`setting-${settingKey}`} /></div>
}

export default function Settings() {
  const { settings, updateSettings, resetSettings, clearHistory, clearFavorites, member, showToast, site } = useApp()
  const [modal, setModal] = useState('')
  return <div className="page-container">
    <div className="page-intro"><div><span className="eyebrow">PREFERENCES</span><h1 style={{ marginTop: 14 }}>设置</h1><p>让播放与浏览更符合电视观看习惯。</p></div></div>
    <div className="settings-list">
      <Switch settingKey="autoRotate" title="首页自动轮播" description="主视觉每 8 秒切换；遥控器焦点位于轮播区域或页面滚动后暂停。" checked={settings.autoRotate} />
      <Switch settingKey="autoplayNext" title="自动连播下一集" description="当前剧集播放结束后自动进入同线路下一集；电影不会跳转。" checked={settings.autoplayNext} />
      <Switch settingKey="reduceMotion" title="减少界面动态效果" description="关闭页面过渡、海报缩放与平滑滚动，并尊重系统减弱动态效果设置。" checked={settings.reduceMotion} />
      <div className="setting-row"><div className="setting-copy"><h2>首选清晰度</h2><p>仅作为播放偏好保存，实际清晰度取决于采集片源和解析线路。</p></div><div className="segmented" role="group" aria-label="首选清晰度">{[['auto', '自动'], ['1080', '1080P'], ['4k', '4K']].map(([value, label]) => <button type="button" key={value} className={`segment-button focusable${settings.quality === value ? ' is-selected' : ''}`} onClick={() => updateSettings('quality', value)} data-focus-key={`quality-${value}`} aria-pressed={settings.quality === value}>{label}</button>)}</div></div>
      <div className="setting-row"><div className="setting-copy"><h2>清除本机观看记录</h2><p>删除当前电视上的播放位置与线路记忆，不影响网站账号数据。</p></div><button className="btn btn-quiet btn-small focusable" type="button" onClick={() => setModal('history')} data-focus-key="settings-clear-history">清空记录</button></div>
      <div className="setting-row"><div className="setting-copy"><h2>清除本机收藏</h2><p>{member ? '当前登录的是账号收藏，需在网站或账号中心管理；此按钮仅清理游客收藏。' : '删除当前设备保存的游客收藏，不影响海洋 CMS 数据。'}</p></div><button className="btn btn-quiet btn-small focusable" type="button" onClick={() => setModal('favorites')} data-focus-key="settings-clear-favorites">清理游客收藏</button></div>
    </div>
    <div className="settings-actions">
      <button className="btn btn-quiet focusable" type="button" onClick={() => { resetSettings(); showToast('已恢复默认设置') }} data-focus-key="reset-settings"><Icon name="refresh" />恢复默认设置</button>
      <button className="btn btn-quiet focusable" type="button" onClick={() => setModal('help')} data-focus-key="show-help"><Icon name="help" />遥控器帮助</button>
      <button className="btn btn-quiet focusable" type="button" onClick={() => setModal('about')} data-focus-key="show-about"><Icon name="shield" />关于接入说明</button>
    </div>
    <div className="about-card"><strong>海洋 CMS 数据接入</strong><br />站点名称：{site?.site_name || '读取中'}。影片、分类、筛选、搜索、详情与播放地址均来自 <code>include/json.php</code>，账号收藏使用真实会员接口。<br />观看进度目前仅保存在当前浏览器；清除站点数据会删除本机记录。远程海报与视频能否加载取决于源站，HTTPS 页面会自动将 HTTP 图片地址升级为 HTTPS。</div>
    {modal ? <Modal title={modal === 'help' ? '遥控器使用帮助' : modal === 'about' ? '关于幕境 TV' : '确认清理本机数据？'} onClose={() => setModal('')} footer={<button className="btn btn-primary focusable" type="button" onClick={() => setModal('')} data-autofocus>知道了</button>}>
      {modal === 'help' ? <div className="modal-about"><p><strong>方向键</strong>：在导航、海报、筛选和按钮之间移动焦点；横向海报会自动滚动到可见区域。</p><p><strong>Enter / 确认</strong>：打开详情、播放或执行操作。</p><p><strong>Esc / 返回</strong>：关闭弹窗、退出播放器或返回上一页。</p><p><strong>播放器</strong>：进度条聚焦时左右快退/快进，按下键进入控制栏；也可使用电视音量键、空格暂停、F 全屏。</p><p><strong>鼠标 / 触屏</strong>：可直接点击和横向滑动海报轨道。</p></div> : null}
      {modal === 'about' ? <div className="modal-about"><p>幕境 TV 使用 React 18、React Router 与 HLS.js 构建，通过海洋 CMS 官方 JSON 接口读取真实站点内容。</p><p>API 客户端复用手机 APP 的令牌握手与 HMAC 写请求签名，TV 客户端标识为 <code>tv/1.0</code>。</p><p>账号收藏保存在海洋 CMS；游客收藏、搜索历史、设置与播放进度保存在本机。未对现有手机端源码和接口结构做修改。</p></div> : null}
      {modal === 'history' || modal === 'favorites' ? <div className="modal-about"><p>仅清除当前电视浏览器中的{modal === 'history' ? '观看进度与线路记忆' : '游客收藏'}，此操作无法撤销。</p></div> : null}
      {(modal === 'history' || modal === 'favorites') ? <div className="modal-actions"><button className="btn btn-quiet focusable" onClick={() => setModal('')}>取消</button><button className="btn btn-danger focusable" onClick={() => { if (modal === 'history') clearHistory(); else clearFavorites(); setModal(''); showToast('本机数据已清空') }}>确认清空</button></div> : null}
    </Modal> : null}
  </div>
}

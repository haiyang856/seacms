import React from 'react'
import Icon from './Icon'

export function EmptyState({ title = '暂时没有内容', description = '', actionLabel, onAction, actionHref, icon = 'film' }) {
  return <div className="empty-state">
    <span className="empty-icon"><Icon name={icon} size={34} /></span>
    <h2>{title}</h2>
    {description ? <p>{description}</p> : null}
    {actionLabel && onAction ? <button className="btn btn-quiet focusable" type="button" onClick={onAction} data-focus-key="empty-action">{actionLabel}</button> : null}
    {actionLabel && actionHref ? <a className="btn btn-quiet focusable" href={actionHref} data-focus-key="empty-action">{actionLabel}</a> : null}
  </div>
}

export function ErrorState({ error, onRetry, title = '内容加载失败' }) {
  const disabled = error?.code === 403 && error?.data?.app_status === 'disabled'
  return <div className="page-container"><div className="error-panel">
    <span className="empty-icon"><Icon name={disabled ? 'shield' : 'refresh'} size={34} /></span>
    <h1>{disabled ? 'APP 数据接口未开启' : title}</h1>
    <p>{disabled ? '请在海洋 CMS 后台开启「APP 功能」，TV 与手机 App 才能读取影片、搜索和收藏数据。' : (error?.message || '请检查网络或接口配置后重试。')}</p>
    {onRetry ? <button className="btn btn-primary focusable" type="button" onClick={onRetry} data-focus-key="retry-button"><Icon name="refresh" />重新加载</button> : null}
  </div></div>
}

export function PageSkeleton({ cards = 10 }) {
  return <div className="page-container"><div className="skeleton-heading skeleton-block" /><div className="skeleton-filters skeleton-block" /><div className="video-grid">{Array.from({ length: cards }, (_, i) => <div className="poster-skeleton" key={i}><span className="skeleton-image" /><span className="skeleton-line" /></div>)}</div></div>
}

export function LoadingLine({ label = '正在加载更多…' }) {
  return <div className="loading-line"><span className="mini-spinner" />{label}</div>
}

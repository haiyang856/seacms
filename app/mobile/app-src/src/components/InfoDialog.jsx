import { useEffect } from 'react'

export default function InfoDialog({ title, html, buttonText = '关闭', onClose }) {
  useEffect(() => {
    document.body.classList.add('no-scroll')
    return () => document.body.classList.remove('no-scroll')
  }, [])

  return (
    <div className="info-dialog" role="dialog" aria-modal="true" aria-label={title || '提示'}>
      <button type="button" className="info-dialog__mask" aria-label="关闭" onClick={onClose} />
      <div className="info-dialog__card">
        {title ? <strong className="info-dialog__title">{title}</strong> : null}
        <div className="info-dialog__body" dangerouslySetInnerHTML={{ __html: html }} />
        <button type="button" className="btn btn--primary info-dialog__action" onClick={onClose}>
          {buttonText}
        </button>
      </div>
    </div>
  )
}

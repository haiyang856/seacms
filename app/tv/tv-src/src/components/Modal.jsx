import React, { useEffect, useRef } from 'react'
import { createPortal } from 'react-dom'
import Icon from './Icon'

export default function Modal({ title, description, onClose, children, footer, wide = false, drawer = false, className = '' }) {
  const cardRef = useRef(null)
  useEffect(() => {
    const previous = document.activeElement
    const app = document.querySelector('#root')
    if (app) app.inert = true
    document.body.classList.add('modal-open')
    requestAnimationFrame(() => {
      const target = cardRef.current?.querySelector('[data-autofocus]') || cardRef.current?.querySelector('button, a, input')
      target?.focus({ preventScroll: true })
    })
    return () => {
      if (app) app.inert = false
      document.body.classList.remove('modal-open')
      if (previous?.isConnected) previous.focus({ preventScroll: true })
    }
  }, [])

  return createPortal(
    <div className="modal-backdrop" onMouseDown={(event) => { if (event.target === event.currentTarget) onClose() }}>
      <div ref={cardRef} className={drawer ? 'episode-drawer' : `modal${wide ? ' modal-wide' : ''}${className ? ` ${className}` : ''}`} role="dialog" aria-modal="true" aria-labelledby="modal-title">
        <div className="modal-head">
          <div><h2 id="modal-title">{title}</h2>{description ? <p>{description}</p> : null}</div>
          <button className="icon-button modal-close focusable" type="button" onClick={onClose} data-modal-close data-focus-key="modal-close" aria-label="关闭"><Icon name="close" /></button>
        </div>
        {children}
        {footer ? <div className="modal-actions">{footer}</div> : null}
      </div>
    </div>, document.getElementById('modal-root')
  )
}

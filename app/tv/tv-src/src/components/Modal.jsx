import React, { useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import Icon from './Icon'

export default function Modal({ title, description, onClose, children, footer, wide = false, drawer = false, className = '', backdropClassName = '', backIcon = false, hideClose = false }) {
  const cardRef = useRef(null)
  const [nested] = useState(() => !!document.querySelector('.modal-backdrop'))
  const nestedRef = useRef(nested)
  useEffect(() => {
    const previous = document.activeElement
    const app = document.querySelector('#root')
    if (app) app.inert = true
    document.body.classList.add('modal-open')
    requestAnimationFrame(() => {
      const candidates = Array.from(cardRef.current?.querySelectorAll('[data-autofocus], button, a, input, select, textarea') || [])
      const visible = (node) => !node.disabled && !node.hidden && node.offsetParent !== null
      const target = candidates.find((node) => node.dataset.autofocus && visible(node))
        || candidates.find(visible)
      target?.focus({ preventScroll: true })
    })
    return () => {
      if (!nestedRef.current) {
        // 弹幕抽屉位于 #root 内且不接管 inert；只有门户 Modal 和评论抽屉需要继续锁定背景。
        const anotherBlockingOverlay = document.querySelector('.modal-backdrop, .tv-comment-backdrop')
        if (app && !anotherBlockingOverlay) app.inert = false
        if (!anotherBlockingOverlay) document.body.classList.remove('modal-open')
      }
      if (previous?.isConnected) previous.focus({ preventScroll: true })
    }
  }, [])

  return createPortal(
    <div className={`modal-backdrop${nested ? ' modal-backdrop-nested' : ''}${backdropClassName ? ` ${backdropClassName}` : ''}`} onMouseDown={(event) => { if (event.target === event.currentTarget) onClose() }}>
      <div ref={cardRef} className={drawer ? `episode-drawer${className ? ` ${className}` : ''}` : `modal${wide ? ' modal-wide' : ''}${className ? ` ${className}` : ''}`} role="dialog" aria-modal="true" aria-labelledby="modal-title">
        <div className="modal-head">
          <div><h2 id="modal-title">{title}</h2>{description ? <p>{description}</p> : null}</div>
          <button className="icon-button modal-close focusable" type="button" onClick={onClose} data-modal-close data-focus-key="modal-close" aria-label={backIcon ? '返回' : '关闭'} hidden={hideClose} tabIndex={hideClose ? -1 : 0}><Icon name={backIcon ? 'left' : 'close'} /></button>
        </div>
        {children}
        {footer ? <div className="modal-actions">{footer}</div> : null}
      </div>
    </div>, document.getElementById('modal-root')
  )
}

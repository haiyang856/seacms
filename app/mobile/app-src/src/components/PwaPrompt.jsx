import { useEffect, useRef, useState } from 'react'
import { resolveAsset } from '../api/client'
import { CloseIcon } from './Icons'

const DISMISS_KEY = 'app_pwa_dismiss'

function isDismissed(gapHours) {
  if (gapHours <= 0) return false
  try {
    const value = Number(localStorage.getItem(DISMISS_KEY) || 0)
    return value > 0 && Date.now() - value < gapHours * 60 * 60 * 1000
  } catch (err) {
    return false
  }
}

function isStandalone() {
  return (
    window.matchMedia('(display-mode: standalone)').matches ||
    window.navigator.standalone === true
  )
}

function isNativeApp() {
  const cap = window.Capacitor
  if (cap && ((typeof cap.isNativePlatform === 'function' && cap.isNativePlatform()) || cap.isNative === true)) {
    return true
  }
  if (window.cordova || window.ReactNativeWebView) return true
  return /SeaApp/i.test(navigator.userAgent || '')
}

export default function PwaPrompt({ name, icon, gapHours = 168 }) {
  const [mode, setMode] = useState(null)
  const deferred = useRef(null)
  const appName = name || '影视大全'
  const appIcon = resolveAsset(icon || '/app/mobile/icons/icon-192.png')
  const gap = Math.min(8760, Math.max(0, Number(gapHours) || 0))

  useEffect(() => {
    if (isNativeApp() || isStandalone() || isDismissed(gap)) return undefined

    const onPrompt = (event) => {
      event.preventDefault()
      deferred.current = event
      setTimeout(() => setMode((current) => current || 'prompt'), 1500)
    }
    const onInstalled = () => {
      setMode(null)
      try {
        localStorage.setItem(DISMISS_KEY, String(Date.now()))
      } catch (err) {
        /* 忽略存储异常 */
      }
    }

    window.addEventListener('beforeinstallprompt', onPrompt)
    window.addEventListener('appinstalled', onInstalled)

    const ua = navigator.userAgent
    const isIOS = /iphone|ipad|ipod/i.test(ua)
    const isSafari = /safari/i.test(ua) && !/crios|fxios|edgios/i.test(ua)
    let iosTimer
    if (isIOS && isSafari) {
      iosTimer = setTimeout(() => setMode((current) => current || 'ios'), 3500)
    }

    return () => {
      window.removeEventListener('beforeinstallprompt', onPrompt)
      window.removeEventListener('appinstalled', onInstalled)
      if (iosTimer) clearTimeout(iosTimer)
    }
  }, [gap])

  const dismiss = () => {
    setMode(null)
    try {
      localStorage.setItem(DISMISS_KEY, String(Date.now()))
    } catch (err) {
      /* 忽略存储异常 */
    }
  }

  const install = async () => {
    if (!deferred.current) return
    deferred.current.prompt()
    try {
      await deferred.current.userChoice
    } catch (err) {
      /* 忽略取消 */
    }
    deferred.current = null
    dismiss()
  }

  if (!mode) return null

  return (
    <aside className="pwa-tip" role="dialog" aria-label="安装应用">
      <img className="pwa-tip__icon" src={appIcon} alt="" />
      <div className="pwa-tip__text">
        <strong>安装{appName}</strong>
        <span>
          {mode === 'ios'
            ? '点击 Safari 底部「分享」，选择「添加到主屏幕」'
            : '添加到桌面，打开更快、全屏观看'}
        </span>
      </div>
      {mode === 'prompt' ? (
        <button type="button" className="pwa-tip__action" onClick={install}>
          安装
        </button>
      ) : null}
      <button type="button" className="pwa-tip__close" onClick={dismiss} aria-label="关闭安装提示">
        <CloseIcon size={14} />
      </button>
    </aside>
  )
}

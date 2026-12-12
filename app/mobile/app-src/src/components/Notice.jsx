import { useEffect, useState } from 'react'
import InfoDialog from './InfoDialog'

const NOTICE_KEY = 'app_notice_at'

function readAllowed(gapHours) {
  if (gapHours <= 0) return true
  try {
    const last = Number(localStorage.getItem(NOTICE_KEY) || 0)
    return !last || Date.now() - last >= gapHours * 3600000
  } catch (err) {
    return true
  }
}

export default function Notice({ notice }) {
  const html = (notice && notice.html) || ''
  const gapHours = Math.min(8760, Math.max(0, Number(notice && notice.gap) || 0))
  const [visible, setVisible] = useState(false)

  useEffect(() => {
    if (!html || !readAllowed(gapHours)) return
    setVisible(true)
    try {
      localStorage.setItem(NOTICE_KEY, String(Date.now()))
    } catch (err) {
      /* 忽略存储异常 */
    }
  }, [html, gapHours])

  if (!visible || !html) return null
  return (
    <InfoDialog title="通知" html={html} buttonText={(notice && notice.close) || '我知道了'} onClose={() => setVisible(false)} />
  )
}

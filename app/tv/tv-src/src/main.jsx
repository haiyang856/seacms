import React from 'react'
import { createRoot } from 'react-dom/client'
import App from './App'
import './styles.css'

if ('scrollRestoration' in window.history) window.history.scrollRestoration = 'manual'

try {
  const cores = Number(navigator.hardwareConcurrency) || 8
  const memory = Number(navigator.deviceMemory) || 8
  if (cores <= 4 || memory <= 4) document.body.classList.add('low-power')
} catch (error) { /* 无法读取硬件信息时保留完整效果 */ }

createRoot(document.getElementById('root')).render(<App />)

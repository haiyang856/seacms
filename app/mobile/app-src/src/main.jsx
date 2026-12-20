import ReactDOM from 'react-dom/client'
import { createHashRouter, RouterProvider } from 'react-router-dom'
import App, { appRoutes } from './App'
import { bindSafeAreaFallback } from './utils/safeArea'
import { applyStoredTheme } from './utils/theme'
import './styles/app.css'
import './styles/themes.css'

bindSafeAreaFallback()
const initialPlayRoute = /^#\/play(?:\/|$)/.test(window.location.hash)
document.documentElement.dataset.route = initialPlayRoute ? 'play' : 'app'
applyStoredTheme()

const router = createHashRouter([
  {
    element: <App />,
    children: appRoutes
  }
])

ReactDOM.createRoot(document.getElementById('root')).render(<RouterProvider router={router} />)

if ('serviceWorker' in navigator && import.meta.env.PROD) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.register('./sw.js').catch(() => {
      /* 注册失败不影响页面使用 */
    })
  })
}

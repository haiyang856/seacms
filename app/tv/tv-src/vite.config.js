import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

export default defineConfig({
  plugins: [react()],
  base: './',
  server: {
    proxy: {
      '/include': { target: 'http://127.0.0.1', changeOrigin: false },
      '/app/tv/image.php': { target: 'http://127.0.0.1', changeOrigin: false },
      '/search.php': { target: 'http://127.0.0.1', changeOrigin: false, rewrite: () => '/app/tv/search.php' }
    }
  },
  build: {
    outDir: '../assets/.tv-build',
    emptyOutDir: true,
    target: ['es2019', 'safari15', 'chrome70'],
    cssCodeSplit: true,
    chunkSizeWarningLimit: 900,
    rollupOptions: {
      output: {
        entryFileNames: 'assets/tv-app.js',
        chunkFileNames: 'assets/tv-chunks/[name]-[hash].js',
        assetFileNames: (assetInfo) => {
          if (/\.css$/i.test(assetInfo.name || '')) return 'assets/tv-app.css'
          return 'assets/tv-chunks/[name]-[hash][extname]'
        }
      }
    }
  }
})

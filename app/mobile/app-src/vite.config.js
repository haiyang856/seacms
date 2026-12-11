import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

export default defineConfig({
  plugins: [react()],
  base: './',
  build: {
    outDir: '../assets/.mobile-build',
    emptyOutDir: true,
    target: ['es2019', 'safari15'],
    cssCodeSplit: true,
    chunkSizeWarningLimit: 900
  }
})

import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

// লোকাল Laravel সার্ভার (php artisan serve)
const backend = 'http://127.0.0.1:8000'

export default defineConfig(({ command }) => ({
  plugins: [react(), tailwindcss()],
  // build ফাইল Laravel-এর public/app-এ যায়; Laravel SpaController index.html সার্ভ করে
  base: command === 'build' ? '/app/' : '/',
  build: {
    outDir: '../backend/public/app',
    emptyOutDir: true,
    sourcemap: false,
    // সার্ভার এটা পড়ে পেজের JS আর ফন্ট আগেই নামাতে বলে (App/Services/Storefront/FirstPaint)
    manifest: 'manifest.json',
    // ছোট ফন্ট CSS-এর ভেতরে ঢুকলে CSS বড় হয় — আলাদা ফাইলই থাক
    assetsInlineLimit: 0,
  },
  server: {
    port: 5173,
    proxy: {
      '/api': backend,
      '/sanctum': backend,
      '/storage': backend,
      '/images': backend,
      '/favicon.png': backend,
    },
  },
}))

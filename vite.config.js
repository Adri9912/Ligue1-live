import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import tailwindcss from '@tailwindcss/vite'

const sanitizeFileName = name => name.replace(/[^A-Za-z0-9_-]/g, '-')

export default defineConfig({
  build: {
    rollupOptions: {
      output: {
        entryFileNames: 'assets/[name]-[hash].js',
        chunkFileNames: 'assets/[name]-[hash].js',
        sanitizeFileName,
        // Rollup déduit [ext] du nom nettoyé, qui ne contient plus de point.
        assetFileNames({ names }) {
          const match = /^(.+)\.(css|woff2|png|svg|js)$/.exec(names[0])
          if (!match) throw new Error(`Extension non servie par Laravel : ${names[0]}`)
          return `assets/${sanitizeFileName(match[1])}-[hash].${match[2]}`
        },
      },
    },
  },
  plugins: [vue(), tailwindcss()],
  server: { host: '127.0.0.1', port: 5173, strictPort: true, proxy: { '/api': { target: 'http://127.0.0.1:8000', changeOrigin: false }, '/emails': { target: 'http://127.0.0.1:8000', changeOrigin: false } } },
})

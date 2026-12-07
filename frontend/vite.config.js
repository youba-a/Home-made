import react from '@vitejs/plugin-react'
import { defineConfig, loadEnv } from 'vite'

// https://vite.dev/config/
export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '')
  const catalogueTarget = env.API_PROXY_TARGET || 'http://127.0.0.1:8000'
  const commandesTarget = env.COMMANDES_PROXY_TARGET || 'http://127.0.0.1:8001'
  const proxy = {
    '/api/v1/commandes': {
      target: commandesTarget,
      changeOrigin: false,
    },
    '/api/v1/propositions': {
      target: commandesTarget,
      changeOrigin: false,
    },
    '/api': {
      target: catalogueTarget,
      changeOrigin: false,
    },
    '/storage': {
      target: catalogueTarget,
      changeOrigin: false,
    },
  }

  return {
    plugins: [react()],
    server: { host: '127.0.0.1', port: 5173, strictPort: true, proxy },
    preview: { host: '127.0.0.1', port: 4173, strictPort: true, proxy },
  }
})

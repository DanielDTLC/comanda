import react from '@vitejs/plugin-react';
import { defineConfig } from 'vite';

const api = 'http://127.0.0.1:8000';

// El resultado queda dentro de Laravel: una sola URL y un solo servidor que arrancar.
export default defineConfig(({ command }) => ({
  base: command === 'build' ? '/app/' : '/',
  plugins: [react()],
  build: { outDir: '../backend/public/app', emptyOutDir: true, manifest: 'assets.json' },
  server: { port: 5173, proxy: { '/api': api, '/img': api } },
}));

import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import { pwaPlugin } from './scripts/pwaPlugin.js';

export default defineConfig({
    plugins: [vue(), pwaPlugin()],
    publicDir: 'frontend/public',
    server: {
        host: '127.0.0.1',
        port: 5173,
        strictPort: true,
        proxy: {
            '/api': {
                target: 'http://127.0.0.1:8000',
                changeOrigin: true,
            },
        },
    },
    build: {
        outDir: 'dist',
    },
    preview: {
        host: '127.0.0.1',
        port: 4173,
        strictPort: true,
        proxy: {
            '/api': { target: 'http://127.0.0.1:8000', changeOrigin: true },
        },
    },
});

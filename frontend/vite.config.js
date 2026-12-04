import { defineConfig, loadEnv } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), '');
    const proxy = {
        '/api': {
            target: process.env.API_PROXY_TARGET || env.API_PROXY_TARGET || 'http://localhost:8000',
            changeOrigin: false,
        },
    };

    return {
        plugins: [react(), tailwindcss()],
        server: {
            host: '0.0.0.0',
            port: 5173,
            strictPort: true,
            proxy,
            watch: { usePolling: true, interval: 1000 },
        },
        preview: {
            host: '0.0.0.0',
            port: 5173,
            strictPort: true,
            proxy,
        },
    };
});

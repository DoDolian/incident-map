import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';

export default defineConfig({
    plugins: [
        laravel({
            input: 'resources/js/app.jsx',
            refresh: true,
        }),
        react(),
    ],
    server: {
        host: '0.0.0.0',
        hmr: {
            host: 'localhost',
            protocol: 'wss',
            clientPort: 8089,
        },
        port: 5173,
        watch: {
            ignored: ['**/storage/framework/views/**'],
            usePolling: true,
        },
    },
    define: {
        'import.meta.env.VITE_RECAPTCHA_SITE_KEY': JSON.stringify(process.env.RECAPTCHA_SITE_KEY),
    },
    build: {
        chunkSizeWarningLimit: 1100,
        rollupOptions: {
            output: {
                manualChunks: {
                    'maplibre-gl': ['maplibre-gl'],
                },
            },
        },
    },
});

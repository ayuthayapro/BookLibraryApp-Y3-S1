import { defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), '');
    return {
        define: {
            'import.meta.env.VITE_NEON_REALTIME_URL': JSON.stringify(env.NEON_REALTIME_URL || ''),
            'import.meta.env.VITE_NEON_AUTH_BASE_URL': JSON.stringify(env.NEON_AUTH_BASE_URL || ''),
        },
        plugins: [
            laravel({
                input: ['resources/css/app.css', 'resources/js/index.jsx'],
                refresh: true,
                fonts: [
                    bunny('Instrument Sans', {
                        weights: [400, 500, 600],
                    }),
                ],
            }),
            react(),
            tailwindcss(),
        ],
        server: {
            watch: {
                ignored: ['**/storage/framework/views/**'],
            },
        },
    };
});

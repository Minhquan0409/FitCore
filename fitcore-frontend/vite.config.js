import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

const backend = process.env.BACKEND_URL ?? 'http://127.0.0.1:8000';

export default defineConfig({
    plugins: [react()],
    server: {
        port: 5173,
        strictPort: true,
        // Gọi API qua cùng một origin với giao diện: cookie phiên và CSRF hoạt động, không cần CORS.
        proxy: {
            '/api': backend,
            '/sanctum': backend,
        },
    },
    test: {
        environment: 'jsdom',
        setupFiles: './src/test/setup.js',
    },
});

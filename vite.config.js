import { defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), ['VITE_', 'APP_URL']);
    const configuredPort = Number.parseInt(env.VITE_PORT ?? '5173', 10);
    const port = Number.isNaN(configuredPort) ? 5173 : configuredPort;

    return {
        plugins: [
            laravel({
                input: ['resources/css/app.css', 'resources/js/app.tsx'],
                refresh: true,
                fonts: [
                    bunny('Inter', {
                        weights: [400, 500, 600],
                    }),
                ],
            }),
            react(),
            tailwindcss(),
        ],
        server: {
            host: '0.0.0.0',
            origin: `http://localhost:${port}`,
            // Setting `origin` above makes laravel-vite-plugin allow only that origin for CORS, which blocks the
            // scripts on the app's own page (APP_URL, such as http://localhost:8080). Allow the app and localhost.
            cors: {
                origin: [
                    /^https?:\/\/(?:(?:[^:]+\.)?localhost|127\.0\.0\.1|\[::1\])(?::\d+)?$/,
                    ...(env.APP_URL ? [env.APP_URL] : []),
                ],
            },
            port,
            strictPort: true,
            watch: {
                ignored: ['**/storage/framework/views/**'],
            },
        },
    };
});

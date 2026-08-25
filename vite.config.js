import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

const ddevPrimaryUrl = process.env.DDEV_PRIMARY_URL ?? 'https://bridge-nwbbc-com.ddev.site';

export default defineConfig({
    server: {
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
        origin: `${ddevPrimaryUrl}:5173`,
        cors: {
            origin: /https?:\/\/([A-Za-z0-9-]+\.)?ddev\.site(?::\d+)?$/,
        },
        hmr: {
            host: new URL(ddevPrimaryUrl).hostname,
            protocol: 'wss',
            clientPort: 5173,
        },
    },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
});

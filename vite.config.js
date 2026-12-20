import { networkInterfaces } from 'node:os';
import { defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), '');

    // Phones on the same network load assets from the laptop's LAN IP while
    // `npm run dev` runs. VITE_DEV_HOST overrides the detected address.
    const lanHost = env.VITE_DEV_HOST || detectLanAddress();

    return {
        plugins: [
            laravel({
                input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/scanner.js'],
                refresh: true,
                fonts: [
                    bunny('Instrument Sans', {
                        weights: [400, 500, 600],
                    }),
                ],
            }),
            tailwindcss(),
        ],
        server: {
            host: lanHost ? '0.0.0.0' : undefined,
            port: 5173,
            strictPort: true,
            cors: true,
            hmr: lanHost ? { host: lanHost } : undefined,
            watch: {
                ignored: ['**/storage/framework/views/**', '**/mobile/**'],
            },
        },
    };
});

/**
 * First private IPv4 address of this machine, so a changed WiFi IP does not
 * leave `public/hot` pointing at an address that no longer exists.
 */
function detectLanAddress() {
    const addresses = Object.values(networkInterfaces())
        .flat()
        .filter((item) => item && item.family === 'IPv4' && !item.internal)
        .map((item) => item.address);

    return (
        addresses.find((address) => /^(192\.168|10\.|172\.(1[6-9]|2\d|3[01])\.)/.test(address)) ??
        null
    );
}

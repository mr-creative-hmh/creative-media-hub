import path from 'node:path';
import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { VitePWA } from 'vite-plugin-pwa';
import { defineConfig, lazyPlugins } from 'vite-plus';

const sharedIgnorePatterns = [
    // Written by Laravel Boost and the skills installer in their own format.
    '.mcp.json',
    'AGENTS.md',
    'CLAUDE.md',
    'boost.json',
    'skills-lock.json',
    '.agents/**',
    '.claude/**',
    '.codex/**',
    '.cursor/**',
    '.github/**',
    'bootstrap/ssr/**',
    'composer.json',
    'dist/**',
    'graphify-out/**',
    'node_modules/**',
    'public/**',
    'resources/js/actions/**',
    'resources/js/components/ui/*',
    'resources/js/routes/**',
    'resources/js/wayfinder/**',
    'resources/views/mail/*',
    'scratch/**',
    'storage/**',
    'tailwind.config.js',
    'vendor/**',
];

export default defineConfig({
    resolve: {
        alias: {
            '@': path.resolve(__dirname, 'resources/js'),
        },
    },
    plugins: lazyPlugins(() => [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
        }),
        inertia(),
        tailwindcss(),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        wayfinder({
            formVariants: true,
            command: 'php -d memory_limit=512M artisan wayfinder:generate',
        }),
        // Installable app. Laravel builds into public/build, but the worker must sit at the
        // site root to control every page, so it and the manifest are written to public/.
        VitePWA({
            outDir: 'public',
            buildBase: '/',
            scope: '/',
            base: '/',
            registerType: 'autoUpdate',
            injectRegister: null,
            // Static public/manifest.webmanifest, so it sits at the root next to the worker.
            manifest: false,
            workbox: {
                globDirectory: 'public',
                // Built assets and the offline page only; video, subtitles and API calls are
                // never matched, so the worker leaves them alone and nothing large is stored.
                globPatterns: [
                    'build/assets/*.{js,css,woff2}',
                    'offline.html',
                    'manifest.webmanifest',
                    'icon-192.png',
                ],
                maximumFileSizeToCacheInBytes: 4 * 1024 * 1024,
                navigateFallback: null,
                cleanupOutdatedCaches: true,
                runtimeCaching: [
                    {
                        // Pages always come from the server (live data, session); when it
                        // cannot be reached, show the "server not reachable" page.
                        urlPattern: ({ request }) =>
                            request.mode === 'navigate',
                        handler: 'NetworkOnly',
                        options: {
                            precacheFallback: { fallbackURL: '/offline.html' },
                        },
                    },
                ],
            },
        }),
    ]),
    server: {
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.codex/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/graphify-out/**',
                '**/scratch/**',
                '**/vendor/**',
            ],
        },
    },
    lint: {
        ignorePatterns: sharedIgnorePatterns,
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: sharedIgnorePatterns,
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            entryPoint: 'resources/css/app.css',
        },
    },
});

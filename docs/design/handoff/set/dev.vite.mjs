// The development server of one tree (tools/dev.sh): the plugins of its own vite.config.js, with a file for its address and a
// store of its own, so that trees that share node_modules do not meet, and the built files of a tree are never shadowed.
import { mkdirSync } from 'node:fs';
import { join } from 'node:path';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';
const own = process.env.PD_DEV;
mkdirSync(own, { recursive: true });
export default defineConfig({
    root: process.cwd(),
    cacheDir: join(own, 'store'),
    plugins: [
        laravel({ input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/outside/index.js'], refresh: false, hotFile: join(own, 'hot') }),
        vue({ template: { transformAssetUrls: { base: null, includeAbsolute: false } } }),
        tailwindcss(),
    ],
    // Nobody keeps a page open here: each picture is a page of its own.
    server: { hmr: false, cors: true, fs: { strict: false }, watch: { ignored: ['**/storage/**', '**/vendor/**', '**/public/**', '**/node_modules/**'] } },
});

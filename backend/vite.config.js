import { readFileSync, readdirSync } from 'node:fs';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';

/** Where the licences of everything others made stand, beside the files they belong to. */
const LICENCES = 'licences.txt';

/** The build writes down what others wrote of the code. What others made of the office's pictures and of the letters joins it, so that one page goes with every copy. */
const noticesOfOthers = () => ({
    name: 'premier:notices-of-others',
    generateBundle: {
        order: 'post',
        handler(_options, bundle) {
            const at = new URL('./resources/office/', import.meta.url);
            const texts = ['What others made of this product, and on what terms. First the pictures and shapes of the office, then the letters, then the code.', readFileSync(new URL('NOTICES.md', at), 'utf8'), ...readdirSync(new URL('licences/', at)).sort().map((name) => `## ${name}\n\n${readFileSync(new URL(`licences/${name}`, at), 'utf8')}`)];
            const letters = new URL('./resources/fonts/', import.meta.url);
            texts.push(...readdirSync(letters).sort().map((name) => `## The letters, ${name}\n\n${readFileSync(new URL(`${name}/OFL.txt`, letters), 'utf8')}`));
            const written = bundle[LICENCES];
            if (!written) throw new Error(`the build wrote no ${LICENCES}`);
            // Apache-2.0 asks for the notice beside the licence.
            const apache = readFileSync(new URL('./node_modules/echarts/NOTICE', import.meta.url), 'utf8');
            written.source = [...texts, String(written.source), `## echarts, NOTICE\n\n${apache}`].join('\n\n---\n\n');
        },
    },
});

export default defineConfig({
    build: { license: { fileName: LICENCES } },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/outside/index.js'],
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        tailwindcss(),
        noticesOfOthers(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});

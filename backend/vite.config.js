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
            written.source = [...texts, String(written.source)].join('\n\n---\n\n');
        },
    },
});

/*
 * How the program is cut into files. Every file is a question of its own to the server, and every sheet of styles that arrives by itself
 * has the whole page looked at again, so what many pages share stands in one file, asked for with the first of them and kept. What the
 * program begins with stays in its own file, and what fewer pages share stays with those that share it.
 */
const cut = () => {
    const [start, alone] = [new Set(), new Set()]; // what stands there before any page, and what is asked for without it
    const isOurs = (id) => /[\\/]resources[\\/]js[\\/].+[\\/]/.test(id) && !alone.has(id);
    const groups = [
        { name: 'start', test: (id) => isOurs(id) && start.has(id) },
        { name: 'parts', test: (id) => isOurs(id) && !start.has(id) && !/[\\/]pages[\\/]/.test(id), minShareCount: 25 },
    ];

    return {
        name: 'premier:cut',
        config: () => ({ build: { rolldownOptions: { output: { codeSplitting: { includeDependenciesRecursively: false, groups } } } } }),
        buildEnd() {
            const follow = (id, seen) => {
                if (seen.has(id)) return;
                seen.add(id);
                this.getModuleInfo(id)?.importedIds.forEach((one) => follow(one, seen));
            };
            for (const id of this.getModuleIds()) {
                if (/[\\/]js[\\/](?:first|outside[\\/]index|i18n[\\/](?:ar|en))\.js$/.test(id)) follow(id, alone);
                if (/[\\/]js[\\/]app\.js$/.test(id)) follow(id, start);
            }
        },
    };
};

export default defineConfig({
    build: { license: { fileName: LICENCES } },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/first.js', 'resources/js/app.js', 'resources/js/outside/index.js'],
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
        cut(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});

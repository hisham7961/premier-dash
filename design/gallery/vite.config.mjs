// The gallery of drawings and movements: a page for ourselves, outside the product's build and never served by it.
//   node backend/node_modules/vite/bin/vite.js --config design/gallery/vite.config.mjs          look at it, http://localhost:5199
//   node design/gallery/shoot.mjs OUT                                                          photograph it
import { createRequire } from 'node:module'; import { existsSync, readFileSync } from 'node:fs'; import { fileURLToPath, pathToFileURL } from 'node:url';
const at = (path) => fileURLToPath(new URL(path, import.meta.url)), web = at('../../backend/'), need = createRequire(`${web}package.json`);
const load = async (name) => (await import(pathToFileURL(need.resolve(name)))).default;
const [vue, tailwind] = [await load('@vitejs/plugin-vue'), await load('@tailwindcss/vite')];
// Alexandria, from where the product keeps it, or from what docs/design/directions/vendor.sh fetched.
const fonts = [process.env.FONTS, at('../../backend/resources/fonts/'), at('../../docs/design/directions/vendor/fonts/')].find((path) => path && existsSync(path));
const deps = need.resolve('vue/package.json').replace(/vue\/package\.json$/, '');

export default {
    root: at('./'), configFile: false, base: './', publicDir: false, cacheDir: process.env.GALLERY_CACHE || at('./.cache'),
    resolve: { alias: [{ find: /^(vue|pinia|vue-router|tailwindcss)$/, replacement: `${deps}$1` }] },
    server: { port: 5199, host: '127.0.0.1', fs: { strict: false } },
    build: { outDir: process.env.GALLERY_OUT || at('./dist'), emptyOutDir: true, assetsInlineLimit: 0 },
    plugins: [
        // Here every address may be opened: there is no reader whose rights could be asked for.
        { name: 'gallery:opens', enforce: 'pre', resolveId: (id) => (id.endsWith('/useOpenable.js') ? at('./opens.js') : null) },
        { name: 'gallery:fonts', configureServer: (server) => { server.middlewares.use('/fonts', (ask, answer, next) => { const name = decodeURIComponent(ask.url.split('?')[0]).replace(/^\//, ''); const file = [`${fonts}/${name}`, `${fonts}/alexandria/${name.replace(/^alexandria-|-wght-normal/g, '')}`].find((path) => existsSync(path)); if (!fonts || !file || file.includes('..')) return next(); answer.setHeader('content-type', 'font/woff2'); return answer.end(readFileSync(file)); }); } },
        vue(), tailwind(),
    ],
};

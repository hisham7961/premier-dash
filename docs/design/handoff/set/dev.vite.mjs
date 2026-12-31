// The development server of one tree (tools/dev.sh): the plugins of its own vite.config.js, with a file for its address and a
// store of its own, so that trees that share node_modules do not meet, and the built files of a tree are never shadowed.
import { mkdirSync, readFileSync, readdirSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';
const own = process.env.PD_DEV;
mkdirSync(own, { recursive: true });
/**
 * What was answered once is answered at once, as long as its file is what it was: every picture is a new browser that asks for the whole
 * program, some hundreds of files, and most of what that cost was the writing out of maps that nobody reads. A style is asked for anew when a
 * sheet of the folder of sheets changed; the one sheet that is made from all pages, a list of a folder, and what is no file go the usual way.
 */
const again = () => ({
    name: 'premier-again',
    configureServer(server) {
        const kept = new Map(), root = server.config.root, sheets = join(root, 'resources/css');
        const stateOf = (file) => { const { size, mtimeMs } = statSync(file); return `${size}:${mtimeMs}`; };
        const styles = () => readdirSync(sheets).map((name) => stateOf(join(sheets, name))).join();
        server.middlewares.use((request, response, next) => {
            const [path, query = ''] = (request.url ?? '').split('?');
            if (request.method !== 'GET' || !/^\/(?:resources\/js|node_modules|@fs)\/.*\.\w+$/.test(path)) return next();
            const file = path.startsWith('/@fs/') ? decodeURI(path.slice(4)) : join(root, decodeURI(path));
            let state; try { state = stateOf(file) + (/style|css/.test(query) ? styles() : ''); } catch { return next(); }
            const one = kept.get(request.url);
            if (one?.state === state) {
                for (const [name, value] of one.headers) response.setHeader(name, value);
                if (one.mark && request.headers['if-none-match'] === one.mark) { response.statusCode = 304; return response.end(); }
                return response.end(one.body);
            }
            const parts = [], { write, end } = response;
            response.write = function (part, ...rest) { if (part) parts.push(Buffer.from(part)); return write.call(this, part, ...rest); };
            response.end = function (part, ...rest) {
                if (part && typeof part !== 'function') parts.push(Buffer.from(part));
                // A list of whatever lies in a folder is made anew each time.
                if (response.statusCode === 200 && !(path.startsWith('/resources/') && readFileSync(file, 'utf8').includes('import.meta.glob('))) {
                    const whole = Buffer.concat(parts), map = /\.(?:vue|js|mjs|ts)$/.test(path) ? whole.lastIndexOf('\n//# sourceMappingURL=data:') : -1;
                    const headers = Object.entries(response.getHeaders()).filter(([name]) => !['content-length', 'date', 'connection', 'transfer-encoding'].includes(name));
                    kept.set(request.url, { state, body: map > 0 ? whole.subarray(0, map) : whole, headers, mark: response.getHeader('etag') });
                }
                return end.call(this, part, ...rest);
            };
            next();
        });
    },
});
export default defineConfig({
    root: process.cwd(),
    cacheDir: join(own, 'store'),
    plugins: [
        again(),
        laravel({ input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/outside/index.js'], refresh: false, hotFile: join(own, 'hot') }),
        vue({ template: { transformAssetUrls: { base: null, includeAbsolute: false } } }),
        tailwindcss(),
    ],
    // Nobody keeps a page open here: each picture is a page of its own.
    server: { hmr: false, cors: true, fs: { strict: false }, watch: { ignored: ['**/storage/**', '**/vendor/**', '**/public/**', '**/node_modules/**'] } },
});

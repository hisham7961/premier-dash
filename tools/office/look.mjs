#!/usr/bin/env node
/**
 * Open the office engine by itself with its invented offices, and take pictures of it.
 *
 *     node tools/office/look.mjs                                   serve it (address is printed, ends with Ctrl+C)
 *     node tools/office/look.mjs --shot OUT.png [office=company people=30 light=dark quality=high] [--do SCRIPT.js] [--size 1600x900] [--wait MS]
 *     node tools/office/look.mjs --film FOLDER [the same] [--frames 24 --every 120]      one picture after another
 *
 * --do runs a file in the page before the picture: `office`, `layout` and `people` stand there; it may return a promise,
 * and what it returns is printed. The numbers of the engine (draws, triangles, time) are printed with each picture. The graphics of
 * this container are worked out by the processor: a time measured here says nothing about a real screen.
 */
import { createRequire } from 'node:module';
import { mkdirSync, readFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const backend = resolve(dirname(fileURLToPath(import.meta.url)), '../../backend');
const need = createRequire(join(backend, 'package.json'));
const { createServer } = await import(need.resolve('vite').replace(/index\.cjs$/, 'dist/node/index.js'));
const args = process.argv.slice(2);
const flag = (name, otherwise) => { const n = args.indexOf(`--${name}`); return n < 0 ? otherwise : args[n + 1]; };
const query = new URLSearchParams(args.filter((a) => /^\w+=/.test(a)).map((a) => a.split(/=(.*)/s).slice(0, 2)));

const server = await createServer({ configFile: false, root: join(backend, 'resources/js/office/look'), logLevel: 'error', server: { port: Number(flag('port', 0)) || undefined, host: '127.0.0.1', fs: { strict: false } }, cacheDir: join(backend, 'storage/framework/cache/office-look') });
await server.listen();
const address = `${server.resolvedUrls.local[0]}?${query}`;
const [shot, film] = [flag('shot'), flag('film')];
if (!shot && !film) {
    console.log(address);
} else {
    const { chromium } = createRequire('/')('playwright');
    const browser = await chromium.launch({ args: ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader'] });
    let failed = false;
    try {
        const [width, height] = flag('size', '1600x900').split('x').map(Number);
        const page = await browser.newPage({ viewport: { width, height }, deviceScaleFactor: Number(flag('scale', 1)) });
        page.on('pageerror', (e) => { failed = true; console.error('page:', e.message); });
        page.on('console', (m) => { if (['error', 'warning'].includes(m.type())) console.error(`${m.type()}:`, m.text().slice(0, 400)); });
        await page.goto(address);
        await page.waitForFunction('window.isReady || window.trouble', null, { timeout: 90_000 });
        if (flag('do')) console.log('did:', JSON.stringify(await page.evaluate(`(async () => { ${readFileSync(flag('do'), 'utf8')} })()`)));
        await page.waitForTimeout(Number(flag('wait', 600)));
        if (shot) await page.screenshot({ path: shot });
        if (film) {
            mkdirSync(film, { recursive: true });
            for (let n = 0; n < Number(flag('frames', 24)); n++) {
                await page.screenshot({ path: join(film, `${String(n).padStart(3, '0')}.png`) });
                await page.waitForTimeout(Number(flag('every', 120)));
            }
        }
        console.log(JSON.stringify(await page.evaluate('({ trouble: window.trouble ?? null, ...office.stats() })')));
    } finally {
        await browser.close();
        await server.close();
    }
    process.exit(failed ? 1 : 0);
}

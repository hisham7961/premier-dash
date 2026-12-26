#!/usr/bin/env node
/**
 * Open the office engine by itself with its invented offices, and take pictures of it.
 *
 *     node tools/office/look.mjs                                   serve it (address is printed, ends with Ctrl+C)
 *     node tools/office/look.mjs --shot OUT.png [office=company people=30 light=dark quality=high] [--do SCRIPT.js] [--size 1600x900] [--wait MS]
 *     node tools/office/look.mjs --film FOLDER [the same] [--frames 24 --every 120]      one picture after another
 *
 * With `steady=1` time goes on by --every and not by the clock: a movement is filmed at its own pace, however slow this machine is.
 * spread=1 puts the people on all floors.
 *
 * --do runs a file in the page before the picture: `office`, `layout` and `people` stand there; it may return a promise,
 * and what it returns is printed. The numbers of the engine (draws, triangles, time) are printed with each picture. The graphics of
 * this container are worked out by the processor: a time measured here says nothing about a real screen.
 */
import { createRequire } from 'node:module';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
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
    const browser = await chromium.launch({ args: ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--enable-precise-memory-info', '--js-flags=--expose-gc'] });
    let failed = false;
    try {
        const [width, height] = flag('size', '1600x900').split('x').map(Number);
        const page = await browser.newPage({ viewport: { width, height }, deviceScaleFactor: Number(flag('scale', 1)) });
        page.setDefaultTimeout(180_000);
        page.on('pageerror', (e) => { failed = true; console.error('page:', e.message); });
        page.on('console', (m) => { if (['error', 'warning'].includes(m.type())) console.error(`${m.type()}:`, m.text().slice(0, 400)); });
        await page.goto(address);
        await page.waitForFunction('window.isReady || window.trouble', null, { timeout: 180_000, polling: 100 });
        const steady = query.has('steady');
        if (steady) await page.evaluate('clearInterval(window.pump)');
        const wait = async (ms) => { if (!steady) await page.waitForTimeout(ms); else for (let left = ms; left > 0; left -= 50) await page.evaluate(`tick(${Math.min(50, left)}, false)`); }; // without a picture
        if (flag('do')) console.log('did:', JSON.stringify(await page.evaluate(`(async () => { ${readFileSync(flag('do'), 'utf8')} })()`)));
        await wait(Number(flag('wait', 600)));
        // with steady and bare the canvas alone, in the moment it was drawn: a slow machine may have let go of it before the page is photographed
        if (shot && steady) await page.evaluate('tick(20); tick(20)');
        if (shot && steady && query.has('bare')) writeFileSync(shot, Buffer.from((await page.evaluate("office.stage?.invalidate(); tick(1); document.getElementById('office').toDataURL('image/png')")).split(',')[1], 'base64'));
        else if (shot) await page.screenshot({ path: shot });
        if (film) {
            mkdirSync(film, { recursive: true });
            for (let n = 0; n < Number(flag('frames', 24)); n++) {
                const to = join(film, `${String(n).padStart(3, '0')}`);
                if (!steady) { await page.screenshot({ path: `${to}.png` }); await wait(Number(flag('every', 120))); continue; }
                await wait(Number(flag('every', 120)) - 50); // the canvas alone, in the moment it was drawn
                writeFileSync(`${to}.jpg`, Buffer.from((await page.evaluate("tick(50); document.getElementById('office').toDataURL('image/jpeg', 0.92)")).split(',')[1], 'base64'));
            }
        }
        console.log(JSON.stringify(await page.evaluate('({ trouble: window.trouble ?? null, ...office.stats() })')));
    } finally {
        await browser.close();
        await server.close();
    }
    process.exit(failed ? 1 : 0);
}

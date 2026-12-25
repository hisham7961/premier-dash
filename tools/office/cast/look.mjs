#!/usr/bin/env node
/**
 * Pictures of the people by themselves.
 *
 *     node tools/office/cast/look.mjs FOLDER SCRIPT.mjs [--size 1600x900]
 *
 * SCRIPT gives back a function `({ page, shot, run }) => …`: `run(fn, value)` runs in the page, where `stage` stands
 * (`resources/js/office/look/cast.js`); `shot(name)` keeps what is seen. The graphics here are worked out by the processor.
 */
import { createRequire } from 'node:module';
import { mkdirSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const backend = resolve(dirname(fileURLToPath(import.meta.url)), '../../../backend');
const need = createRequire(join(backend, 'package.json'));
const { createServer } = await import(need.resolve('vite').replace(/index\.cjs$/, 'dist/node/index.js'));
const [folder, script] = process.argv.slice(2);
const [width, height] = (process.argv[process.argv.indexOf('--size') + 1] ?? '').match(/^\d+x\d+$/) ? process.argv[process.argv.indexOf('--size') + 1].split('x').map(Number) : [1600, 900];
const server = await createServer({ configFile: false, root: join(backend, 'resources/js/office/look'), logLevel: 'error', server: { host: '127.0.0.1', fs: { strict: false } }, cacheDir: join(backend, 'storage/framework/cache/office-look-cast') });
await server.listen();
const { chromium } = createRequire('/')('playwright');
const browser = await chromium.launch({ args: ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader'] });
try {
    mkdirSync(folder, { recursive: true });
    const page = await browser.newPage({ viewport: { width, height } });
    page.on('pageerror', (e) => console.error('page:', e.message));
    page.on('console', (m) => { if (['error', 'warning'].includes(m.type()) && !/GL Driver|PCFSoft/.test(m.text())) console.error(`${m.type()}:`, m.text().slice(0, 600)); });
    await page.goto(`${server.resolvedUrls.local[0]}cast.html`);
    await page.waitForFunction('window.isReady', null, { timeout: 60_000 });
    const run = (fn, value) => page.evaluate(fn, value);
    const shot = (name, type = 'jpeg') => page.screenshot({ path: join(folder, `${name}.${type === 'jpeg' ? 'jpg' : 'png'}`), type, ...(type === 'jpeg' ? { quality: 88 } : {}) });
    await (await import(pathToFileURL(resolve(script)).href)).default({ page, run, shot });
} finally {
    await browser.close();
    await server.close();
}
process.exit(0);

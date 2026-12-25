#!/usr/bin/env node
/**
 * The pictures of the furniture for the catalogue, taken of the very shapes the office is drawn with.
 *
 *     node tools/office/pictures.mjs [KIND ...]     all kinds, or those that are named
 *
 * Into `backend/resources/office/pictures/<kind>.webp`, 320 by 240, without a ground, each under 6 KB. To be run again when a
 * shape in `rooms/*.glb` has changed; the lift and the entrance belong to the walls and have none.
 */
import { createRequire } from 'node:module';
import { execFileSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const backend = resolve(dirname(fileURLToPath(import.meta.url)), '../../backend');
const need = createRequire(join(backend, 'package.json'));
const { createServer } = await import(need.resolve('vite').replace(/index\.cjs$/, 'dist/node/index.js'));
const furniture = JSON.parse(readFileSync(join(backend, 'resources/office/furniture.json'), 'utf8'));
const kinds = Object.entries(furniture.kinds ?? furniture).filter(([name, k]) => !name.startsWith('_') && !k.way).map(([name]) => name);
const asked = process.argv.slice(2).filter((a) => kinds.includes(a));
const to = join(backend, 'resources/office/pictures');
mkdirSync(to, { recursive: true });
const raw = mkdtempSync(join(tmpdir(), 'pictures-')); // as they were taken; `pictures.py` makes them small

const server = await createServer({ configFile: false, root: join(backend, 'resources/js/office/look'), logLevel: 'error', server: { host: '127.0.0.1', fs: { strict: false }, watch: null, hmr: false }, cacheDir: join(backend, 'storage/framework/cache/office-look') });
await server.listen();
const { chromium } = createRequire('/')('playwright');
const browser = await chromium.launch({ args: ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader'] });
let failed = false;
try {
    const page = await browser.newPage({ viewport: { width: 1000, height: 760 }, deviceScaleFactor: 1 });
    page.setDefaultTimeout(180_000);
    page.on('console', (m) => { if (m.type() === 'error') console.error(m.text().slice(0, 300)); });
    page.on('pageerror', (e) => { failed = true; console.error('page:', e.message); });
    await page.goto(`${server.resolvedUrls.local[0]}pictures.html`);
    await page.waitForFunction('window.isReady || window.trouble', null, { polling: 200, timeout: 60_000 }).catch(async () => { throw new Error(`not ready: ${JSON.stringify(await page.evaluate('({ trouble: window.trouble ?? null, office: typeof window.office, stats: window.office?.stats() })'))}`); });
    for (const kind of asked.length ? asked : kinds) {
        writeFileSync(join(raw, `${kind}.png`), Buffer.from((await page.evaluate((k) => window.picture(k), kind)).split(',')[1], 'base64'));
    }
} finally {
    await browser.close();
    await server.close();
}
if (!failed) console.log(String(execFileSync('python3', [fileURLToPath(new URL('pictures.py', import.meta.url)), raw, to])));
rmSync(raw, { recursive: true });
process.exit(failed ? 1 : 0);

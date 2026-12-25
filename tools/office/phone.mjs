#!/usr/bin/env node
/**
 * The small pictures the phone puts its office together from, taken of the very shapes and people the engine draws.
 *
 *     node tools/office/phone.mjs                 all of them, into mobile/assets/office
 *     node tools/office/phone.mjs --raw FOLDER    keep the pictures as they were taken, to pack them again without taking them
 *     node tools/office/phone.mjs --pack FOLDER   only pack what lies there
 *
 * Two looks: `floor` is a storey as the web shows it on a phone, from its narrow side and above, and `front` the house from the
 * street, both without perspective, so that a piece has one picture wherever it stands. `whole` is one person from near.
 * It takes about six minutes with the graphics worked out by the processor. The same machine gives the same bytes; `phone.py`
 * prints a sum of them. To be run again when a shape in `rooms/`, a person in `people/` or a light of the engine has changed.
 */
import { createRequire } from 'node:module';
import { execFileSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const backend = join(root, 'backend');
const args = process.argv.slice(2);
const flag = (name) => { const n = args.indexOf(`--${name}`); return n < 0 ? null : resolve(args[n + 1]); };

const TWICE = 2; // taken twice as large and made small, so that thin lines stay
const LOOKS = {
    floor: { turn: -70, tilt: 44, ppm: 88 },
    front: { turn: 0, tilt: 9, ppm: 42 },
    whole: { turn: 0, tilt: 5, ppm: 230 },
};
const QUARTERS = [0, 90, 180, 270];
const EIGHTHS = [0, 45, 90, 135, 180, 225, 270, 315];
const range = (n) => Array.from({ length: n }, (_, k) => k + 1);

/** What stands in rooms: how many sides it is taken from, and how much room its picture needs. Round things look the same from everywhere. */
const ROUND = ['plant_tall', 'plant_tall_two', 'plant_tall_three', 'plant_low', 'floor_lamp', 'low_table_round', 'table_round_4', 'side_table'];
const TURNING = ['chair_task', 'chair_exec', 'chair_meet', 'chair_guest', 'armchair', 'sofa', 'desk_walnut', 'desk_panel', 'desk_slim', 'set_one', 'set_two', 'set_three', 'set_four'];
const FLAT = ['rug', 'rug_large', 'rug_wide'];
const BURNS = ['set_one', 'set_two', 'set_three', 'set_four', 'executive_desk', 'wall_screen']; // also as they are while nobody works there
const LEFT = ['chair_shell'];
const pieces = (names, look) => names.filter((name) => !LEFT.includes(name)).flatMap((shape) => {
    const sides = ROUND.includes(shape) ? [0] : FLAT.includes(shape) ? [0, 90] : TURNING.includes(shape) && look === 'floor' ? EIGHTHS : QUARTERS;
    return sides.flatMap((facing) => (BURNS.includes(shape) ? [true, false] : [true]).map((on) => ({ name: `${shape}${on ? '' : '~'}_${facing}`, shape, facing, on })));
});

const CHAIR = { seat: 0.47, table: 0.32 };
/** What somebody is seen doing: how, from how many sides, and in which looks. */
const DOINGS = [
    { name: 'type', does: { action: 'type', ...CHAIR }, sides: { floor: QUARTERS, front: QUARTERS } },
    { name: 'read', does: { action: 'read', ...CHAIR }, sides: { floor: QUARTERS } },
    { name: 'wait', does: { action: 'wait', ...CHAIR }, sides: { floor: QUARTERS } },
    { name: 'sit', does: { action: 'sit', ...CHAIR }, sides: { floor: QUARTERS } },
    { name: 'listen', does: { action: 'listen', ...CHAIR }, sides: { floor: EIGHTHS, front: QUARTERS } },
    { name: 'consider', does: { action: 'consider' }, sides: { floor: QUARTERS } },
    { name: 'stand', does: { action: 'stand' }, sides: { floor: EIGHTHS, front: QUARTERS, whole: [18] } },
];
const STEPS = 6; // pictures of one walk
const GREY = '#b4b4b4';
const DRESSES = { usual: null, bare: { cloth: '#000000', accent: '#000000' }, cloth: { cloth: GREY, accent: '#000000' }, accent: { cloth: '#000000', accent: GREY } };

async function take(raw) {
    const need = createRequire(join(backend, 'package.json'));
    const { createServer } = await import(need.resolve('vite').replace(/index\.cjs$/, 'dist/node/index.js'));
    const server = await createServer({ configFile: false, root: join(backend, 'resources/js/office/look'), logLevel: 'error', server: { host: '127.0.0.1', fs: { strict: false }, watch: null, hmr: false }, cacheDir: join(backend, 'storage/framework/cache/office-look') });
    await server.listen();
    const { chromium } = createRequire('/')('playwright');
    const browser = await chromium.launch({ args: ['--use-gl=angle', '--use-angle=swiftshader', '--enable-unsafe-swiftshader'] });
    const list = [];
    const told = { twice: TWICE, looks: LOOKS, steps: STEPS, grey: GREY };
    try {
        const page = await browser.newPage({ viewport: { width: 1400, height: 1200 } });
        page.setDefaultTimeout(180_000);
        page.on('pageerror', (e) => { throw e; });
        await page.goto(`${server.resolvedUrls.local[0]}phone.html`);
        await page.waitForFunction('window.isReady || window.trouble', null, { polling: 200 });
        const trouble = await page.evaluate('window.trouble ?? null');
        if (trouble) throw new Error(trouble);
        const keep = (look, sheet, name, { png, x, y }) => {
            const file = `${look}-${sheet}-${name}.png`;
            writeFileSync(join(raw, file), Buffer.from(png.split(',')[1], 'base64'));
            list.push({ look, sheet, name, file, x, y });
        };
        const large = (look) => ({ ...LOOKS[look], ppm: LOOKS[look].ppm * TWICE });
        const names = await page.evaluate('window.shapes()');
        for (const look of ['floor', 'front']) {
            const reach = look === 'floor' ? { w: 6.6, h: 6.4, up: 3.9 } : { w: 6.6, h: 4, up: 3 };
            for (const { name, ...one } of pieces(names, look)) keep(look, 'rooms', name, await page.evaluate((a) => window.piece(a), { ...one, look: large(look), reach }));
        }
        const { cast, CLOTHS, ACCENTS } = await page.evaluate('window.colours');
        Object.assign(told, { cloths: CLOTHS, accents: ACCENTS });
        const people = async (key, name, sides) => {
            for (const [look, all] of Object.entries(sides)) for (const facing of all) for (const [dress, colours] of Object.entries(DRESSES)) {
                keep(look, key, `${name}_${facing}.${dress}`, await page.evaluate((a) => window.person(a), { facing, dress: colours, look: large(look), reach: { w: 1.9, h: 2.7, up: 2.1 } }));
            }
        };
        for (const key of Object.keys(cast)) {
            const there = await page.evaluate((k) => window.comes(k), key);
            if (!there.fine || !there.walk) throw new Error(`${key}: not whole`);
            for (const { name, does, sides } of DOINGS) { await page.evaluate((a) => window.does(a), does); await people(key, name, sides); }
            const { cycle } = await page.evaluate((a) => window.does(a), { action: 'walk' });
            for (const step of range(STEPS)) { await people(key, `walk${step}`, { floor: EIGHTHS }); await page.evaluate((s) => window.goesOn(s), cycle / STEPS); }
        }
    } finally {
        await browser.close();
        await server.close();
    }
    writeFileSync(join(raw, 'list.json'), JSON.stringify({ ...told, list }));
}

const kept = flag('raw');
const packed = flag('pack');
const raw = packed ?? kept ?? mkdtempSync(join(tmpdir(), 'phone-'));
mkdirSync(raw, { recursive: true });
if (!packed) await take(raw);
console.log(String(execFileSync('python3', [fileURLToPath(new URL('phone.py', import.meta.url)), raw, join(backend, 'resources/office'), join(root, 'mobile/assets/office')])).trim());
if (!packed && !kept) rmSync(raw, { recursive: true });
process.exit(0);

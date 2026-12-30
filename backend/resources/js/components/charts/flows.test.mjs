/*
 * What is allowed, and how. The owner has let the living current back in: a river, falls, threads and a flow between named places
 * are drawn again. The rule each stands under is held here, where an engineer meets it:
 *
 *   River, Falls  what came in, what left on the way and what is left. The server says the sums and not which money went where, so
 *                 no line runs through the trunk from one source to one cost.
 *   Weave         every thread is one thing the server named, from its question to its state.
 *   Network        the links themselves were sent, each with both of its ends.
 *
 * What has no figure is named, hatched, and takes no width. Nothing in any drawing moves without end.
 */
import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { dirname, join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { show } from '../../testing/drawings.mjs';

const HERE = dirname(fileURLToPath(import.meta.url));
const WEB = join(HERE, '../..');
const PHONE = join(HERE, '../../../../../mobile/lib');
const part = async (path) => (await import(path)).default;

function files(root, end) {
    const out = [];
    for (const entry of readdirSync(root)) {
        const path = join(root, entry);
        if (statSync(path).isDirectory()) out.push(...files(path, end));
        else if (entry.endsWith(end)) out.push(path);
    }

    return out;
}

const sources = [{ key: 'kw', name: 'Kuwait', value: '90', hue: 'violet', say: '90 KWD' }, { key: 'om', name: 'عُمان', value: '30', hue: 'azure', say: '30 KWD' }];
const leaves = [{ key: 'goods', name: 'Goods', value: '40', hue: 'amber', say: '40 KWD' }, { key: 'none', name: 'Unnamed cost', value: null, hue: 'graphite', say: 'Not available', isUnsure: true }];
const goal = { key: 'left', name: 'What is left', value: '80', say: '80 KWD', share: '66.7%' };

test('the drawings of water are where the pages look for them, on the web and on the handset', () => {
    for (const name of ['charts/Network.vue', 'current/River.vue', 'current/Falls.vue', 'current/Weave.vue']) assert.ok(files(WEB, '.vue').some((path) => path.endsWith(name)), name);
    assert.ok(files(PHONE, '.dart').some((path) => path.endsWith('draw/flow.dart')));
});

test('River: every source, every cost and what is left are said with their figures, and the unknown one is named', async () => {
    for (const locale of ['en', 'ar']) {
        const page = await show(await part('../current/River.vue'), { label: 'Where the money went', sources, branches: leaves, gates: [{ key: 'in', name: 'Sold', say: '120 KWD' }], goal }, { locale });
        const all = `${page.plain()} ${[page.root, ...page.every()].map(({ props }) => props?.['aria-label'] ?? '').join(' ')}`;
        for (const word of ['Kuwait', '90 KWD', 'عُمان', 'Goods', '40 KWD', 'Unnamed cost', 'Not available', 'What is left', '80 KWD', '66.7%']) assert.ok(all.includes(word), `${locale}: ${word}`);
        page.close();
    }
});

test('River: its lines fade in the trunk, where they would say which money went where', () => {
    const text = readFileSync(join(HERE, '../current/River.vue'), 'utf8');
    assert.match(text, /class="river__streams" :mask=/);
});

test('Falls: what fell out on the way is said with its figure, and so is the pool', async () => {
    const page = await show(await part('../current/Falls.vue'), { label: 'From sold to left', sources, drops: leaves, goal, total: '120' }, { locale: 'en' });
    const all = `${page.plain()} ${[page.root, ...page.every()].map(({ props }) => props?.['aria-label'] ?? '').join(' ')}`;
    for (const word of ['Goods', '40 KWD', 'Unnamed cost', 'What is left', '80 KWD']) assert.ok(all.includes(word), word);
    page.close();
});

test('a page that draws ways between places hands over both ends of every link', () => {
    for (const path of files(WEB, '.vue').filter((one) => !one.endsWith('charts/Network.vue') && /charts\/Network\.vue/.test(readFileSync(one, 'utf8')))) {
        assert.match(readFileSync(path, 'utf8'), /\bfrom\b[\s\S]*\bto\b/, path.slice(WEB.length));
    }
});

test('nothing that is drawn moves without end or holds a colour of its own', () => {
    for (const folder of ['charts', 'marks', 'current']) {
        for (const path of files(join(HERE, '..', folder), '.vue')) {
            const text = readFileSync(path, 'utf8').replaceAll(/\/\*[\s\S]*?\*\//g, '');
            assert.doesNotMatch(text, /animation[^;]*infinite|setInterval\(/, `${path.slice(WEB.length)} moves without end`);
            assert.doesNotMatch(text, /(?<!url\()(?<=[\s:'"(])#[0-9a-f]{3,8}\b/i, `${path.slice(WEB.length)} has a colour of its own`);
        }
    }
});

test('the sheet of the drawings is on every page, so it names nothing a page may have', () => {
    const sheet = readFileSync(new URL('./marks.css', import.meta.url), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '');
    const rules = [...sheet.matchAll(/(?:^|[;}])\s*([^{}@;]+)\{/g)].flatMap(([, names]) => names.split(/,(?![^(]*\))/)).map((one) => one.trim());

    assert.ok(rules.length > 40);
    assert.deepEqual(rules.filter((one) => /^\.(?!mk|drawn|marks|block |is-found > \.mk|part--flush )/.test(one)), []);
});

test('no fall runs over the next, also where one carries most of it and the place is narrow', async () => {
    const { fallsOf } = await import('../current/falls.js');
    const drops = [535, 212, 118, 75, 32, 14].map((value, key) => ({ key, value }));
    const { lanes } = fallsOf({ sources: [{ key: 's', value: 1740 }], drops, total: 1740 }, { width: 330, height: 300, start: 14, end: 6, most: 130 });

    lanes.slice(1).forEach((lane, n) => assert.ok(lane.mid - lane.thick / 2 >= lanes[n].mid + lanes[n].thick / 2 + 3));
});

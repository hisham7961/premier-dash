/*
 * What every drawing without a frame owes its reader: it is drawn in both languages with a figure missing, with noughts, with
 * one thing and with a giant; its names and figures are there for whoever hears the page; and no path is made of what is no number.
 */
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import test from 'node:test';
import { show } from '../../testing/drawings.mjs';
import { groundOf, HUES } from '../charts/looks.js';
import { lacks, settled } from './orbit.js';
import { turned } from './words.js';

const part = async (name) => (await import(`./${name}.vue`)).default;
const KD = { currency: 'KWD', decimals: 3 };
const LONG = 'Gulf United General Trading and Contracting Company';
const items = [['a', 'January', '120400.250'], ['b', 'فبراير', '98000.000'], ['c', LONG, null], ['d', 'April', '-31250.500']].map(([key, name, value]) => ({ key, name, value }));
const up = items.map((one) => ({ ...one, value: one.value?.replace('-', '') ?? null }));
const parts = up.filter(({ value }) => value !== null).map((one, n) => ({ ...one, hue: ['violet', 'teal', 'coral'][n], open: n === 2 }));
const label = 'What happened';

/** Each with the least a page would give it, and what of it must be said. */
const MARKS = {
    Ages: { items, label }, Blocks: { items: up.map((one) => ({ ...one, hue: 'azure' })), label, ...KD }, Bubbles: { items: up, label, ...KD },
    Course: { points: up, label, ...KD }, Dial: { value: 72, goal: 80, label },
    DotField: { items: up.map((one, n) => ({ ...one, value: n === 2 ? null : n * 7 })), label }, Hills: { items: parts, label, ...KD }, Hundred: { parts, label }, Legend: { items: parts, ...KD },
    Orbit: { groups: [{ key: 'g', name: 'What runs out?', items: items.map((one, n) => ({ key: one.key, name: one.name, state: n === 2 ? 'none' : 'act', count: n === 2 ? null : n + 1, say: `${n + 1} papers` })) }], states: [{ key: 'act', name: 'Pressing', hue: 'coral' }, { key: 'none', name: 'Not known', hue: null }], label },
    Abacus: { things: items.map(({ key }) => ({ key })), rows: [{ key: 'late', name: 'Late', say: '2', hue: 'coral', has: ['a', 'c'] }, { key: 'none', name: LONG, say: 'Not known', hue: 'graphite', has: ['d'], isUnsure: true }], label },
    Arches: { arches: [{ key: 'near', hue: 'sky', radius: 136 }, { key: 'far', hue: 'orchid', radius: 204 }], beads: [{ one: { id: 1 }, key: 'near', hue: 'sky', waits: false, says: 'One', x: 184, y: 292, r: 11 }, { one: { id: 2 }, key: 'far', hue: 'orchid', waits: true, says: 'Two', x: 524, y: 292, r: 11 }], chosen: 'near', label: 'Each on its day', wide: 640, foot: 292 },
    KnownRing: { petals: [{ key: 'a', part: 'identity', partName: 'Identity', name: 'What is it called?', stands: 'Settled', state: 'done', waits: false, isNow: false }, { key: 'b', part: 'limits', partName: 'Limits', name: 'How much may be spent?', stands: 'To confirm', state: 'to_confirm', waits: true, isNow: true }], done: 1, of: 'settled of 2', label: 'Every question' },
    Pair: { now: '12.2', before: '11.2' }, Posts: { items, label, ...KD },
    Reaches: { items: [{ key: 'a', name: 'Quality', value: 92 }, { key: 'b', name: 'On time', value: 0 }] }, Ring: { parts, label }, Split: { parts, label },
    Stations: { items: ['done', 'late', 'now', 'ahead', 'unknown'].map((state, key) => ({ key, state, name: `Station ${key}`, stateName: state })), label },
    Tiny: { values: ['1', null, '3', '-2'] }, Twin: { items: [{ key: 'a', name: 'January', first: '100', second: '-20', share: '−20%' }, { key: 'b', name: LONG, first: '80', second: null, share: null }], names: ['Sold', 'Profit'], label, ...KD },
    TaskArc: { items: ['right', 'wrong', 'not_run', 'none'].map((state, key) => ({ key, state, name: `Task ${key}`, stateName: state, group: key > 1 ? 'b' : 'a' })), label },
    Twins: { sure: 'likely', size: 40, against: true },
    Units: { percent: '403.2', label: '403%' },
    NearField: { items: ['94.6', null, '0'].map((fit, key) => ({ key, name: key === 1 ? LONG : `Shop ${key}`, fit, hue: 'coral', kind: 'Direct', to: null, moved: key === 0 })), label, us: 'Us', unknown: 'Not worked out' },
    ValueCourse: { steps: [1, 2].map((n) => ({ at: Date.UTC(2026, n, 1), value: 10 - n, says: `${10 - n} KWD` })), until: Date.UTC(2026, 3, 1), label, days: ['Feb 1', 'Apr 1', 'Today'] },
    GateLine: { effect: 'held', solid: false, big: true },
    Passing: { kinds: [['in', 'teal', 3, 'whole'], ['late', 'amber', 40, 'late'], ['cut', 'coral', 0, 'cut']].map(([key, hue, count, look]) => ({ key, hue, count, look })) },
    Facing: { one: '48.500', other: null }, Reflection: { items: [{ id: 1, days: 0, value: 120400.25, waits: false }, { id: 2, days: 58, value: -98000, waits: false }, { id: 3, days: 58, value: 0, waits: true }], days: (n) => `${n} days`, now: 'Today', label },
    KindShape: { kind: 'forces', isOpen: true },
    Strokes: { parts: [['in', 'teal', 184250, '184,250', 'full'], ['rest', 'teal', 3, null, 'open'], ['out', 'coral', 1, '1', 'empty']].map(([key, hue, n, figure, look]) => ({ key, name: key === 'in' ? LONG : key, hue, n, figure, look })), beside: [{ key: 'gone', name: 'Gone', figure: '2' }], eachSays: (n) => `About ${n}` },
    Fan: { ends: [{ key: 'orders', name: LONG }, { key: 'lots', name: 'stock.lots', isCode: true }], hue: 'teal', look: 'waits' },
    OpenThreads: { n: 6, hue: 'orchid' },
    AgainstUsual: { groups: [{ key: 'a', name: LONG, lanes: [{ key: 'x', name: 'USD', items: [{ id: 1, day: '2026-12-29', found: '0', usual: '455.85' }, { id: 2, day: '2026-12-22', found: '28018.564', usual: '2423.567' }] }, { key: 'y', name: 'tax', items: [{ id: 3, day: '2026-12-01', found: null, usual: null }] }] }], until: '2026-12-30', dayName: (day) => day },
    Threads: { rows: [{ key: 'a', name: LONG, says: 'Counts', ends: [{ key: 'one', look: 'firm' }, { key: 'two', look: 'open' }] }, { key: 'b', name: 'b', says: 'Nobody', ends: [] }], ends: [{ key: 'one', name: LONG }, { key: 'two', name: 'two' }], label },
    Gates: { gates: [{ key: 'a', name: LONG, says: 'The smallest coin', open: null, asked: null }, { key: 'b', name: 'b', says: '1.500', open: 1, asked: 0.4 }], label },
    Streams: { owners: [{ key: 'own', look: 'whole', name: LONG, says: 'Grows', among: [], costs: [{ key: 'a', name: LONG, waits: false }, { key: 'b', name: 'b', waits: true }] }, { key: 'shared', look: 'parted', name: 'Divided', says: null, among: [{ name: 'one', weight: '0' }, { name: 'two', weight: '0' }], costs: [{ key: 'c', name: 'c', waits: false }] }, { key: 'nobody', look: 'lost', name: 'Nobody', says: null, among: [], costs: [{ key: 'd', name: 'd', waits: false }] }], label },
    AgreedWay: { steps: [{ key: 'in', name: 'In', says: 'It begins with', look: 'edge' }, { key: 'made', name: LONG, says: null, look: 'left' }, { key: 'lost', name: 'Lost', says: null, look: 'over' }], between: ['work', null], times: [{ key: 'all', from: 0, to: 2, says: '24 hours' }], label },
    Skyline: { floors: [{ key: 'written', name: 'Written' }, { key: 'seen', name: 'Seen' }], houses: [{ key: 1, name: 'CART-1', says: `CART-1 ${LONG}. Done`, weight: 30, floors: ['full', 'open'] }, { key: 2, name: LONG, says: LONG, weight: 1, floors: ['unknown'] }, { key: 3, name: 'c', says: 'c', weight: 0, floors: [] }], label },
    WayAround: { from: 48, broad: 11 },
    DotLine: { count: 31, added: 2, most: 40 },
    DayThreads: { days: [{ day: '2026-12-01', at: 0, middle: 25 }, { day: '2026-12-03', at: 4, middle: 75, isSeen: true }] },
    HeldMark: { look: 'ahead' }, DoorMark: { state: 'on', isDouble: true }, OpenRing: { open: 18 }, StandMark: { code: 'fresh' }, VisitMark: { look: 'held' }, Seal: { held: 3, begun: 1, of: 8, label },
};
/** The fills, which are no drawing. */
const HELPERS = ['Stretch', 'Textures'];
const heard = (page) => `${page.plain()} ${[page.root, ...page.every()].map(({ props }) => props?.['aria-label'] ?? '').join(' ')}`;

test('every drawing without a frame is held here', () => {
    const files = readdirSync(new URL('.', import.meta.url)).filter((name) => name.endsWith('.vue')).map((name) => name.slice(0, -4));
    assert.deepEqual(files.filter((name) => !HELPERS.includes(name)).sort(), Object.keys(MARKS).sort());
});

for (const [name, props] of Object.entries(MARKS)) {
    test(`${name}: drawn in both languages, with nothing in it that is no number`, async () => {
        for (const locale of ['en', 'ar']) {
            const page = await show(await part(name), props, { locale });
            for (const piece of page.every()) {
                for (const [key, value] of Object.entries(piece.props ?? {})) assert.doesNotMatch(typeof value === 'object' ? JSON.stringify(value) ?? '' : String(value), /NaN|undefined|Infinity/, `${name} ${locale} ${key}`);
            }
            if (props.label) assert.ok(heard(page).includes(props.label), `${name} has no name`);
            page.close();
        }
    });
}

test('what has several things names each of them for whoever hears the page', async () => {
    for (const name of ['Ages', 'Blocks', 'Bubbles', 'DotField', 'Posts', 'Orbit']) {
        const page = await show(await part(name), MARKS[name], { locale: 'en' });
        const all = heard(page);
        for (const word of ['January', 'فبراير', LONG]) assert.ok(all.includes(word), `${name} does not say ${word}`);
        page.close();
    }
});

test('what is said in a row is joined by the comma of the language', async () => {
    for (const name of Object.keys(MARKS)) {
        const page = await show(await part(name), MARKS[name], { locale: 'en' });
        assert.doesNotMatch(heard(page), /،/, name);
        page.close();
    }
});

test('nothing but noughts, one thing alone and a giant beside a dwarf are drawn', async () => {
    const shapes = [[['a', 'January', '0'], ['b', 'February', '0']], [['a', 'January', '7']], [['a', 'January', '999999999.999'], ['b', 'February', '0.001']]].map((all) => all.map(([key, name, value]) => ({ key, name, value })));
    for (const name of ['Ages', 'Blocks', 'Bubbles', 'Posts', 'Course']) {
        for (const all of shapes) {
            const page = await show(await part(name), { [name === 'Course' ? 'points' : 'items']: all, label, ...KD }, { locale: 'ar' });
            for (const piece of page.every()) for (const value of Object.values(piece.props ?? {})) assert.doesNotMatch(String(value), /NaN|Infinity/, name);
            page.close();
        }
    }
});

test('the dots of a whole are a hundred, and the rest goes to the largest rest', async () => {
    const page = await show(await part('Hundred'), { parts: [['a', 1], ['b', 1], ['c', 1]].map(([key, value]) => ({ key, name: key, value })), label }, { locale: 'en' });
    assert.equal(page.every().filter(({ tag }) => tag === 'circle').length, 100);
    assert.equal(page.marks('off').length, 0);
    page.close();
});

test('a line at a gate has its own form for each way it can end, and is open where nothing holds yet', async () => {
    const forms = [];
    for (const effect of ['proceeded', 'released', 'warned', 'held', 'blocked']) {
        for (const solid of [true, false]) {
            const page = await show(await part('GateLine'), { effect, solid });
            const [gate] = [page.root, ...page.every()].filter(({ props }) => /\bgate--/.test(props?.class ?? ''));
            assert.equal(gate.props.class.includes('gate--open'), !solid, effect);
            forms.push(gate.props.class);
            page.close();
        }
    }
    assert.equal(new Set(forms).size, 10);
});

test('a name turns whole, or is left out whole', () => {
    assert.deepEqual(turned('Marsa Hotels', 60), ['Marsa', 'Hotels']);
    assert.equal(turned('Consolidation', 20), null);
});

test('a count in a legend is written as a count, and money with its places', async () => {
    const counts = await show(await part('Legend'), { items: [{ key: 'a', name: 'High', value: 19, hue: 'coral' }], kind: 'count', compact: false });
    assert.doesNotMatch(counts.text(), /19\.0/);
    counts.close();
    const money = await show(await part('Legend'), { items: [{ key: 'a', name: 'Paid', value: '19', hue: 'azure' }], currency: 'KWD', compact: false });
    assert.match(money.text(), /19\.0/);
    money.close();
});

test('no body of an orbit lies on another, and each stays in the part of its question', () => {
    const bodies = [0, 1, 2, 3].flatMap((g) => Array.from({ length: 8 }, (_, n) => ({ key: `${g}${n}`, to: '/there', far: n < 3 ? 150 : n < 6 ? 115 : 80, least: g / 4 + 0.01, most: g / 4 + 0.24, turn: g / 4 + 0.03 + n * 0.02, size: 22 + n * 3 })));
    const all = settled(bodies);
    all.forEach((one, a) => {
        all.slice(a + 1).forEach((other) => assert.ok(lacks(one, other, 0) <= 0.2, `${one.key} lies on ${other.key}`));
        assert.ok(one.turn >= one.least && one.turn <= one.most, one.key);
        assert.equal(one.to, '/there', 'where it leads is kept');
    });
    assert.deepEqual(settled([]), []);
});

test('a white word on the ground of a hue can be read, in the dark and in the light', () => {
    const tokens = readFileSync(new URL('../../../css/tokens.css', import.meta.url), 'utf8'), sheet = readFileSync(new URL('../charts/marks.css', import.meta.url), 'utf8');
    const read = (texts) => new Map(texts.flatMap((text) => [...text.matchAll(/(--[\w-]+):\s*([^;}]+)/g)].map(([, name, value]) => [name, value.trim()])));
    const under = (text, isLight) => [...text.replace(/\/\*[\s\S]*?\*\//g, '').matchAll(/([^{}]+)\{([^{}]*)\}/g)].filter(([, who]) => who.split(',').some((one) => one.trim() === (isLight ? ":root[data-theme='light']" : ':root'))).map(([, , body]) => body);
    const dark = read([...under(tokens, false), ...under(sheet, false)]), light = new Map([...dark, ...read([...under(tokens, true), ...under(sheet, true)])]);
    const colour = (map, value) => { const found = /^var\((--[\w-]+)(?:,\s*(.+))?\)$/.exec(value); return found ? colour(map, map.get(found[1]) ?? found[2]) : value; };
    const light2 = (hex) => { const [r, g, b] = [1, 3, 5].map((at) => Number.parseInt(hex.slice(at, at + 2), 16) / 255).map((c) => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4)); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
    const contrast = (a, b) => { const [x, y] = [light2(a), light2(b)].sort((p, q) => q - p); return (x + 0.05) / (y + 0.05); };
    for (const [theme, map] of [['dark', dark], ['light', light]]) {
        for (const hue of HUES) {
            const [ground, ink] = [colour(map, groundOf(hue)), colour(map, `var(--${hue}-on, #ffffff)`)];
            assert.match(ground, /^#[0-9a-f]{6}$/i, `${theme} ${hue}: ${ground}`);
            assert.ok(contrast(ground, ink) >= 4.5, `${theme} ${hue}: ${contrast(ground, ink).toFixed(2)} of ${ink} on ${ground}`);
        }
    }
});

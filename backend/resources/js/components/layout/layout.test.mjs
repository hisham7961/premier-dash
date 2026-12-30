/*
 * The parts a page is laid out with: what leads, what waits, a sheet, a list beside its record, a form beside its effect, a
 * workbench. What each promises to whoever uses it by keyboard or by ear, and that none of them drops what it is given.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import '../../testing/openPage.mjs'; // reads a .vue file, and gives it what it looks for in a browser

const { createSSRApp, h } = await import('vue');
const { renderToString } = await import('vue/server-renderer');
const { createPinia } = await import('pinia');
const { createMemoryHistory, createRouter } = await import('vue-router');
const { i18nPlugin, setLocale } = await import('../../i18n/index.js');
const part = async (name) => (await import(`./${name}.vue`)).default;

async function drawn(name, props, slots = {}) {
    setLocale('en', true);
    const Page = { render: () => null };
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', name: 'not-found', component: Page }, { path: '/orders', name: 'login', component: Page }, { path: '/:rest(.*)*', name: 'nowhere', component: Page }] });
    const app = createSSRApp({ render: () => h(Part, props, slots) }).use(createPinia()).use(router).use(i18nPlugin);
    const Part = await part(name);

    return (await renderToString(app)).replace(/<!--.*?-->/g, '');
}

const kwd = (value) => ({ state: 'ok', value, currency: 'KWD', decimals: 3 });
const words = (html) => html.replace(/<[^>]+>/g, ' ').replace(/[\u2066-\u2069]/g, '').replace(/\s+/g, ' ').trim();

test('a tile is named by its heading, and has a corner only where its reader may go on', async () => {
    const closed = await drawn('Tile', { title: 'Cash', to: '/nobody/has/this' }, { default: () => 'x' });
    assert.doesNotMatch(closed, /class="way|data-grows/);
    const open = await drawn('Tile', { title: 'Cash', to: '/orders' });
    assert.match(open, /data-grows/);
    assert.match(open, /<a href="\/orders"[^>]*aria-labelledby/);
    const id = closed.match(/aria-labelledby="([^"]+)"/)[1];
    assert.match(closed, new RegExp(`id="${id}"[^>]*>Cash`));
    assert.match(await drawn('Tile', { title: 'Cash', rank: 'signal' }), /class="[^"]*on-signal/);
    assert.match(await drawn('Tile', { title: 'Cash', rank: 'lead' }), /class="[^"]*\bink\b/);
});

test('what leads is named for what it holds, the figure leads and the reading stands under it', async () => {
    const html = await drawn('LeadArea', {
        label: 'Net profit', finding: 'Of every 100 invoiced, 15.8 was left', period: 'December 2026', metric: kwd('235371.857'),
        facts: [{ key: 'r', label: 'Revenue', metric: kwd('1744916.709') }, { key: 'p', label: 'Of the plan', text: '91.8%' }],
    }, { beside: () => 'what waits' });
    const said = words(html);
    for (const one of ['Of every 100 invoiced, 15.8 was left', 'December 2026', 'Net profit', '235,371', '.857', 'KWD', 'Revenue', '1,744,916', 'Of the plan', '91.8%', 'what waits']) assert.ok(said.includes(one), `${one} in ${said}`);
    // The heading names what the tile holds. It is not a sentence and it carries no figure (`SYSTEM.md`, 28 December).
    const title = html.match(/class="[^"]*tile__title[^"]*"[^>]*>([^<]*)/)[1].trim();
    assert.equal(title, 'Net profit');
    assert.match(html, /class="area__reading"[^>]*>Of every 100 invoiced, 15\.8 was left/);
});

test('a figure that is not known keeps its place with the reason, and is never nought', async () => {
    const said = words(await drawn('LeadArea', { label: 'Net profit', metric: { state: 'unavailable', value: null, reason: 'The ledger was not read.' } }));
    assert.match(said, /Net profit/);
    assert.match(said, /The ledger was not read\.|Not available/);
    assert.doesNotMatch(said, /\b0\b/);
});

test('one thing waits on the signal, the others stand under it, and nothing waiting takes no signal', async () => {
    const items = [{ key: 1, title: 'Send reminders', when: 'Today' }, { key: 2, title: 'The return', when: 'In 9 days' }, { key: 3, title: 'The costs', when: '2 days late', isLate: true }];
    const html = await drawn('NeedsYou', { title: 'What needs you', nothing: 'Nothing waits', items });
    assert.equal(html.match(/on-signal/g).length, 1);
    for (const { title, when } of items) assert.ok(words(html).includes(title) && words(html).includes(when), title);
    assert.match(html, /needs__when--late[^>]*><bdi>2 days late/);
    const calm = await drawn('NeedsYou', { title: 'What needs you', nothing: 'Nothing waits', items: [] });
    assert.doesNotMatch(calm, /on-signal/);
    assert.match(words(calm), /Nothing waits/);
});

test('the open row is told apart for the ear, and its record is named after it', async () => {
    const items = [{ id: 1, name: 'Sidra' }, { id: 2, name: 'Nakheel' }];
    const slots = { item: ({ item }) => item.name, reading: ({ item }) => `all of ${item.name}`, nothing: () => 'nobody owes' };
    const of = (props) => drawn('ListAndReading', { items, label: 'Who owes us', nameOf: (row) => row.name, ...props }, slots);
    const first = await of({});
    assert.match(words(first), /all of Sidra/, 'a wide window opens the first row by itself');
    assert.equal(first.match(/aria-current="true"/g).length, 1);
    const second = await of({ chosen: '2' });
    assert.match(second, /aria-current="true"[^>]*>(<!--\[-->)?Nakheel/);
    assert.match(second, /<article[^>]*aria-label="Nakheel"/);
    assert.match(words(second), /Open now: Nakheel/);
    assert.match(words(await of({ told: [1] })), /all of Nakheel/, 'what the lead has told already is not opened a second time');
    assert.match(words(await of({ told: [1, 2] })), /all of Sidra/, 'and with nothing else to open the first is');
    const none = await of({ items: [] });
    assert.match(words(none), /nobody owes/);
    assert.doesNotMatch(none, /<article/);
});

test('a form keeps its effect and its act in it, and says the effect once more as it changes', async () => {
    const html = await drawn('FormAndEffect', { label: 'Order', effectLabel: 'What it will be' }, { default: () => 'fields', summary: () => '7,600', effect: () => 'the owner decides', acts: () => h('button', { type: 'submit' }, 'Send') });
    assert.match(html, /<form[^>]*aria-label="Order"/);
    assert.match(html, /role="status">(<!--\[-->)?7,600/);
    assert.match(html, /aria-expanded="false"/);
    assert.ok(html.indexOf('the owner decides') < html.indexOf('Send') && html.indexOf('Send') < html.indexOf('</form>'));
});

test('a workbench has its piece and its tools, and the settings only while something is in hand', async () => {
    const slots = { default: () => 'the piece', tools: () => 'the tools', hand: () => 'the settings' };
    const props = { label: 'Flow', toolsLabel: 'Steps', handLabel: 'Chosen step' };
    assert.doesNotMatch(words(await drawn('Workbench', props, slots)), /the settings/);
    assert.match(words(await drawn('Workbench', { ...props, hand: true }, slots)), /the tools the piece Chosen step the settings/);
});

test('a register with nothing to draw has what narrows it on its head, once, and every other register has it under the head', async () => {
    const slots = { default: () => 'rows', bar: () => h('input', { type: 'search' }) };
    const props = { label: 'Results', noun: 'Results', held: 38, lenses: [{ key: 'all', label: 'All', held: 38 }, { key: 'draft', label: 'Draft', held: 4 }], on: 'all' };
    for (const [opening, inside] of [['band', true], ['corner', false], ['line', false]]) {
        const html = await drawn('Register', { ...props, opening }, slots);
        const head = html.slice(html.indexOf('<header'), html.indexOf('</header>'));
        assert.equal(html.match(/type="search"/g).length, 1, opening);
        assert.equal(/type="search"/.test(head), inside, opening);
        assert.equal(/aria-pressed="true"[^>]*>All/.test(head), inside, opening);
        assert.match(words(html), /Results 38 .*All 38 Draft 4 rows/, opening);
    }
    // Narrowed to nothing, what was typed stays where it was typed.
    const none = await drawn('Register', { ...props, held: 0, opening: 'band' }, slots);
    assert.match(none.slice(none.indexOf('<header'), none.indexOf('</header>')), /type="search"/);
});

test('what stands under the first window is laid out once that window is painted, and a moment later where none ever is', async () => {
    const { createRenderer } = await import('vue');
    const Later = await part('Later');
    // As much of a page as it takes to see what stands in it.
    const node = (text) => ({ text, up: null, holds: [] });
    const away = (one) => { if (one.up) one.up.holds.splice(one.up.holds.indexOf(one), 1); };
    const surface = {
        createElement: () => node(''), createText: node, createComment: () => node(''), setText: (one, text) => { one.text = text; }, setElementText: (one, text) => { one.text = text; }, patchProp() {},
        insert(one, up, before) { away(one); one.up = up; up.holds.splice(before ? up.holds.indexOf(before) : up.holds.length, 0, one); }, remove: away,
        parentNode: (one) => one.up, nextSibling: (one) => one.up.holds[one.up.holds.indexOf(one) + 1] ?? null,
    };
    const said = (one) => one.text + one.holds.map(said).join('');
    const pictures = [], was = globalThis.requestAnimationFrame, wait = (time) => new Promise((then) => { setTimeout(then, time); });
    globalThis.requestAnimationFrame = (then) => pictures.push(then);
    try {
        for (const isPainted of [true, false]) {
            const page = node('');
            const app = createRenderer(surface).createApp({ render: () => ['the figure ', h(Later, null, { default: () => 'the rest' })] });
            app.mount(page);
            await wait(20);
            assert.equal(said(page), 'the figure ');
            if (isPainted) pictures.splice(0).forEach((then) => then());
            await wait(isPainted ? 20 : 300);
            assert.equal(said(page), 'the figure the rest');
            app.unmount();
        }
    } finally { globalThis.requestAnimationFrame = was; }
});

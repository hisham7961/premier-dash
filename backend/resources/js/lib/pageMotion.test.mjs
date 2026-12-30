/* What becomes what when one page follows another, in a browser that can and for a reader who wants it. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { canMovePages, movePages } from './pageMotion.js';

/** Until the frames asked for have come, however busy the machine is: one turn of the clock after the other, not a while of it. */
const rests = async () => { for (let turn = 0; turn < 6; turn += 1) await new Promise((then) => { setTimeout(then, 0); }); };
const piece = (more = {}) => ({ style: { viewTransitionName: '' }, isConnected: true, ...more });

/** A window with one page in it. `log` holds which piece had the name when the old and the new page were taken. */
function standing({ isCalm = false, can = true } = {}) {
    const seen = { before: null, after: null, times: 0, press: null };
    const [page, next, tile] = [piece(), piece(), piece()];
    let shown = page;
    const names = () => ({ page: page.style.viewTransitionName, next: next.style.viewTransitionName, tile: tile.style.viewTransitionName });
    globalThis.window = globalThis;
    globalThis.matchMedia = (query) => ({ matches: /reduce/.test(query) && isCalm });
    globalThis.requestAnimationFrame = (then) => { setTimeout(then, 0); };
    globalThis.document = {
        addEventListener: (name, act) => { seen.press = act; },
        querySelector: () => shown,
        ...(can ? { startViewTransition(change) {
            seen.times += 1; seen.before = names();
            const finished = Promise.resolve(change()).then(() => { seen.after = names(); });
            return { finished, ready: Promise.resolve() };
        } } : {}),
    };
    const steps = {};
    movePages({ beforeEach: (act) => { steps.begins = act; }, beforeResolve: (act) => { steps.before = act; }, afterEach: (act) => { steps.after = act; } });
    const link = { closest: (what) => (what === '[data-grows]' ? tile : what === 'a, button' ? link : null) };

    return {
        seen, names, steps,
        press: () => seen.press({ target: link }),
        async go(to = '/cash', from = '/') {
            steps.begins();
            await steps.before({ path: to }, { path: from, matched: from ? [{}] : [] });
            shown = next;
            steps.after();
            await rests();
        },
    };
}

test('a tile becomes the page it leads to, and afterwards nothing has a name', async () => {
    const at = standing();
    at.press();
    await at.go();
    assert.deepEqual(at.seen.before, { page: 'none', next: '', tile: 'premier-page' });
    assert.deepEqual([at.seen.after.tile, at.seen.after.next], ['', 'premier-page']);
    assert.deepEqual(at.names(), { page: '', next: '', tile: '' });
});

test('without a tile one page becomes the other', async () => {
    const at = standing();
    await at.go();
    assert.equal(at.seen.before.page, 'premier-page');
    assert.equal(at.seen.after.next, 'premier-page');
});

test('another filter of the same page, and the first page of all, do not move', async () => {
    const at = standing();
    await at.go('/cash', '/cash');
    await at.go('/cash', null);
    assert.equal(at.seen.times, 0);
});

test('an address that leads on before anybody has seen it is no page to move from', async () => {
    const at = standing();
    await at.go('/workforce', null);
    at.steps.after();
    at.steps.begins();
    await at.steps.before({ path: '/workforce/office' }, { path: '/workforce', matched: [{}] });
    at.steps.after();
    assert.equal(at.seen.times, 0, 'the first page stands at once');
    await rests();
    await at.go('/workforce/people', '/workforce/office');
    assert.equal(at.seen.times, 1, 'and what one goes to from there moves');
});

test('whoever asked for less movement, or has a browser that cannot, has the next page at once', async () => {
    const calm = standing({ isCalm: true });
    calm.press();
    assert.equal(canMovePages(), false);
    await calm.go();
    assert.equal(calm.seen.times, 0);
    assert.deepEqual(standing({ can: false }).steps, {});
});

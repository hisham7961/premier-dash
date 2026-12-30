// What keeps the graphics busy begins after the words of the page have been seen, and waits for nothing the browser does not tell.
import assert from 'node:assert/strict';
import test, { mock } from 'node:test';
import { onceItIsSeen } from './firstPicture.js';

globalThis.requestAnimationFrame = (act) => setTimeout(act, 0);
/** Some turns of the clock, one after another: however busy the machine is, what was asked before them has had its turn. */
const soon = async () => { for (let i = 0; i < 6; i += 1) await new Promise((then) => { setTimeout(then, 1); }); };
const isOver = async (promise) => { let is = false; promise.then(() => { is = true; }); await soon(); return () => is; };
/** A browser that tells of its pictures, and what it tells when. */
function browser() {
    const all = new Set();
    const Told = class { static supportedEntryTypes = ['paint']; constructor(act) { this.act = act; } observe() { all.add(this); } disconnect() { all.delete(this); } };
    const before = globalThis.PerformanceObserver;
    globalThis.PerformanceObserver = Told;

    return { all, tell: (name) => [...all].forEach((one) => one.act({ getEntriesByName: (asked) => (asked === name ? [{}] : []) })), back: () => { globalThis.PerformanceObserver = before; } };
}

test('it waits for the first picture of the application, and for no other sign', async () => {
    const { all, tell, back } = browser();
    try {
        const is = await isOver(onceItIsSeen());
        assert.equal(is(), false);
        tell('first-paint'); await soon();
        assert.equal(is(), false, 'a ground without a word on it is no picture yet');
        tell('first-contentful-paint'); await soon();
        assert.equal(is(), true);
        assert.equal(all.size, 0, 'and nobody listens any more');
    } finally { back(); }
});

test('a browser that does not tell of it is asked for one frame and no more', async () => {
    assert.equal((await isOver(onceItIsSeen()))(), true);
});

test('a picture that does not come is not waited for', async () => {
    const { back } = browser();
    mock.timers.enable({ apis: ['setTimeout'] });
    let is = false;
    onceItIsSeen().then(() => { is = true; });
    const turn = async () => { for (let i = 0; i < 5; i += 1) await Promise.resolve(); };
    mock.timers.tick(1); mock.timers.tick(1); await turn();
    mock.timers.tick(1400); await turn();
    assert.equal(is, false);
    mock.timers.tick(200); await turn();
    assert.equal(is, true);
    mock.timers.reset(); back();
});

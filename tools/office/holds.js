/**
 * What holds the engine up, tried in a browser: `node tools/office/look.mjs --shot OUT.png --size 640x400 office=company people=30 bare=1 --do tools/office/holds.js`
 * A page nobody looks at draws nothing; a graphics card that is lost and comes back shows the same picture; twenty openings, one
 * after the other, leave nothing behind. Prints what it saw; `wrong` is empty when all of it holds.
 */
const wrong = [];
const wait = (ms) => new Promise((done) => { setTimeout(done, ms); });
const until = async (what, most = 60_000) => { for (let n = 0; n < most / 100; n++) { if (what()) return true; await wait(100); } return false; };
const canvas = document.getElementById('office');
const frames = () => office.stats().frames;
/** The picture as 64 by 40 brightnesses, taken in the moment it is drawn. */
const picture = (from = canvas) => new Promise((done) => {
    const before = frames();
    const look = () => {
        if (frames() === before) { requestAnimationFrame(look); return; }
        const small = Object.assign(document.createElement('canvas'), { width: 64, height: 40 }).getContext('2d', { willReadFrequently: true });
        small.drawImage(from, 0, 0, 64, 40);
        const { data } = small.getImageData(0, 0, 64, 40);
        done(Array.from({ length: 64 * 40 }, (_, n) => (data[n * 4] + data[n * 4 + 1] + data[n * 4 + 2]) / 3));
    };
    requestAnimationFrame(look);
});
const apart = (a, b) => Number((a.reduce((sum, v, n) => sum + Math.abs(v - b[n]), 0) / a.length).toFixed(2));

// ---- nobody looks
const grew = async (ms) => { const before = frames(); await wait(ms); return frames() - before; };
const seen = await grew(3000);
let hides = true;
Object.defineProperty(document, 'hidden', { configurable: true, get: () => hides });
document.dispatchEvent(new Event('visibilitychange'));
const asked = performance.getEntriesByType('resource').length;
await wait(500);
const hidden = await grew(4000);
const askedWhileHidden = performance.getEntriesByType('resource').length - asked;
hides = false;
document.dispatchEvent(new Event('visibilitychange'));
const again = await grew(3000);
if (hidden || !seen || !again || askedWhileHidden) wrong.push('hidden');

// ---- the graphics card is lost, and comes back
const before = await picture();
const same = apart(before, await picture());
const card = canvas.getContext('webgl2').getExtension('WEBGL_lose_context');
card.loseContext();
const lost = await until(() => window.trouble === 'lost', 5000);
const whileLost = await grew(1500);
card.restoreContext();
const back = await until(() => window.trouble === 'back', 10_000);
await wait(4000);
const after = apart(before, await picture());
if (!lost || !back || whileLost || after > same + 3) wrong.push('lost');
window.trouble = null;

// ---- twenty times
const heap = () => { window.gc?.(); return Number((performance.memory.usedJSHeapSize / 1e6).toFixed(1)); };
const { openOffice, LAYOUTS, sampleFigures } = window.engine;
const many = [];
office.pause();
for (let n = 1; n <= 20; n++) {
    const place = Object.assign(document.createElement('canvas'), { style: 'position:fixed;inset:0;width:320px;height:200px' });
    document.body.append(place);
    let [ready, trouble] = [false, null];
    const one = openOffice(place, { light: 'light', quality: 'low', motion: 'full', onReady() { ready = true; }, onTrouble(what) { trouble = what; } });
    const layout = LAYOUTS.small();
    const some = sampleFigures(layout, 8);
    one.setLayout(layout); one.setFigures(some.figures); one.setGatherings(some.gatherings);
    if (!await until(() => ready || trouble) || trouble) wrong.push(`opening ${n}: ${trouble ?? 'never ready'}`);
    await until(() => one.stats().frames > 1, 5000);
    one.close();
    place.remove();
    await wait(200);
    if (n % 5 === 0 || n === 2) many.push(heap());
}
office.resume();
if (many.at(-1) > many[1] * 1.15) wrong.push('grows');

return { wrong, frames: { seen, hidden, again, askedWhileHidden }, lost: { whileLost, same, after }, heap_mb_after_2_5_10_15_20: many };

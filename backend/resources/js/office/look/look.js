/** The engine by itself with the invented offices: `node tools/office/look.mjs`. Never part of the product. */
import { openOffice } from '../engine.js';
import { LAYOUTS, houseFor, sampleFigures } from '../samples.js';

const asked = new URLSearchParams(location.search);
if (asked.has('steady')) { // time goes on only by tick(ms): a film shows every movement at its own pace, however slowly this machine draws
    const waiting = [];
    let clock = 0;
    window.requestAnimationFrame = (draw) => waiting.push(draw);
    let quiet = false; // what is not shown is worked out and not painted
    const mute = (gl) => { for (const name in gl) if (/^(draw(Elements|Arrays|Range)|multiDraw)/.test(name)) { const own = gl[name]; gl[name] = (...a) => (quiet ? undefined : own.apply(gl, a)); } return gl; };
    const { getContext } = window.HTMLCanvasElement.prototype;
    window.HTMLCanvasElement.prototype.getContext = function context(kind, ...more) {
        const gl = getContext.call(this, kind, ...more);
        if (!gl || !kind.startsWith('webgl') || gl.muted) return gl;
        const { getExtension } = gl;
        gl.getExtension = (name) => { const own = getExtension.call(gl, name); return own && name === 'WEBGL_multi_draw' && !own.muted ? Object.assign(mute(own), { muted: true }) : own; };
        return Object.assign(mute(gl), { muted: true });
    };
    window.tick = (ms, seen = true) => { clock += ms; quiet = !seen; for (const draw of waiting.splice(0)) draw(clock); quiet = false; };
    window.pump = setInterval(() => window.tick(16), 16); // until everything has come
}
const light = asked.get('light') ?? 'light';
document.body.classList.toggle('dark', light === 'dark');
if (asked.has('table')) { // table=5: the houses of so many offices
    const [{ openTable }, { trialOffices }] = await Promise.all([import('../table.js'), import('../stage/tower/trial.js')]);
    window.office = openTable(document.getElementById('office'), { offices: trialOffices(Number(asked.get('table'))), light, quality: asked.get('quality') ?? 'middle', motion: asked.get('motion') ?? 'full', onSpots(spots) { window.spots = spots; }, onReady() { window.isReady = true; }, onTrouble(what) { window.trouble = what; }, onPick(pick) { window.picked = pick; } });
    await new Promise(() => {});
}
// crowd=300: a house with a desk for each of so many, two rooms of eight and four of four on a floor
const crowd = (many) => Array.from({ length: Math.ceil(many / 32) * 6 }, (_, n) => ({ id: `t${n}`, trade: ['finance', 'law', 'strategy', 'commerce', 'marketing', 'operations', 'products', 'data', 'audit', 'people'][n % 10], many: n % 6 < 2 ? 8 : 4 }));
// house=5: a trial house of so many floors, seen from outside (`stage/tower/trial.js`)
const layout = asked.has('crowd') ? houseFor(crowd(Number(asked.get('crowd')))) : asked.has('house') ? (await import('../stage/tower/trial.js')).trialLayout(Number(asked.get('house')), asked.get('id') ?? undefined, asked.has('stone') ? { stone: asked.get('stone'), wood: asked.get('wood'), accent: asked.get('accent') } : undefined) : LAYOUTS[asked.get('office') ?? 'small']();
const people = sampleFigures(layout, Number(asked.get('people') ?? 8), { spread: asked.has('spread') });
const tags = new Map();
const tag = (key, text, kind) => {
    if (!tags.has(key)) { const el = document.createElement('div'); el.className = `tag ${kind}`; el.textContent = text; document.body.append(el); tags.set(key, el); }
    return tags.get(key);
};
const names = new Map(layout.floors.flatMap((f) => f.rooms.map((r) => [r.id, r.label])));
const office = openOffice(document.getElementById('office'), {
    checks: true, light, motion: asked.get('motion') ?? 'full', sign: { name: asked.get('sign') ?? 'Premier', font: asked.get('font') ?? undefined }, start: asked.has('house') || asked.has('outside') ? { building: true } : undefined, quality: asked.get('quality') ?? 'middle',
    marks: { busy: '#0f8a7e', waits: '#c98a1b', review: '#4a6fd0', stopped: '#8b93a1', failed: '#c2413a', done: '#3d8b4f', old: '#a79f92', off: '#a0a6b0' },
    onSpots({ figures, rooms, floors }) {
        window.floors = floors;
        if (asked.has('bare')) return;
        for (const [list, kind] of [[figures, 'figure'], [rooms, 'room']]) for (const s of list) {
            const el = tag(kind + s.id, names.get(s.id) ?? s.id, kind);
            el.style.display = s.seen ? '' : 'none';
            el.style.transform = `translate(${s.x}px, ${s.y}px) translate(-50%, ${kind === 'room' ? '0' : '-100%'})`;
        }
    },
    onReady() { window.isReady = true; },
    onTrouble(what) { window.trouble = what; },
    onPick(pick) { window.picked = pick; if (pick?.kind === 'floor') office.view.goTo({ floor: pick.id }); },
    onPlace(place) { (window.places ??= []).push(place); },
});
office.setLayout(layout);
office.setFigures(people.figures);
office.setGatherings(people.gatherings);
Object.assign(window, { office, layout, people, engine: { openOffice, LAYOUTS, sampleFigures } });
if (asked.has('arrange')) { // arrange=1: somebody arranges the office; `tools` stands in the page
    await new Promise((done) => { const wait = setInterval(() => { if (window.isReady) { clearInterval(wait); done(); } }, 20); });
    window.told = [];
    window.tools = office.arrange({ onChange(next, problems, what) { window.changed = next; window.told.push({ ...what, problems: problems.length }); }, onProblems(list) { window.problems = list; }, onPick(pick) { window.taken = pick; }, onSpots(spots) { window.words = spots; } });
}

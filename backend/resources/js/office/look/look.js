/** The engine by itself with the invented offices: `node tools/office/look.mjs`. Never part of the product. */
import { openOffice } from '../engine.js';
import { LAYOUTS, sampleFigures } from '../samples.js';

const asked = new URLSearchParams(location.search);
const light = asked.get('light') ?? 'light';
document.body.classList.toggle('dark', light === 'dark');
const layout = LAYOUTS[asked.get('office') ?? 'small']();
const people = sampleFigures(layout, Number(asked.get('people') ?? 8));
const tags = new Map();
const tag = (key, text, kind) => {
    if (!tags.has(key)) { const el = document.createElement('div'); el.className = `tag ${kind}`; el.textContent = text; document.body.append(el); tags.set(key, el); }
    return tags.get(key);
};
const names = new Map(layout.floors.flatMap((f) => f.rooms.map((r) => [r.id, r.label])));
const office = openOffice(document.getElementById('office'), {
    light, motion: asked.get('motion') ?? 'full', quality: asked.get('quality') ?? 'auto',
    marks: { busy: '#0f8a7e', waits: '#c98a1b', review: '#4a6fd0', stopped: '#8b93a1', failed: '#c2413a', done: '#3d8b4f', old: '#a79f92', off: '#a0a6b0' },
    onSpots({ figures, rooms }) {
        if (asked.has('bare')) return;
        for (const [list, kind] of [[figures, 'figure'], [rooms, 'room']]) for (const s of list) {
            const el = tag(kind + s.id, names.get(s.id) ?? s.id, kind);
            el.style.display = s.seen ? '' : 'none';
            el.style.transform = `translate(${s.x}px, ${s.y}px) translate(-50%, ${kind === 'room' ? '0' : '-100%'})`;
        }
    },
    onReady() { window.isReady = true; },
    onTrouble(what) { window.trouble = what; },
    onPick(pick) { window.picked = pick; },
});
office.setLayout(layout);
office.setFigures(people.figures);
office.setGatherings(people.gatherings);
Object.assign(window, { office, layout, people });

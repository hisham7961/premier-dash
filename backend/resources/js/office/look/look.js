/** The engine by itself with the invented offices: `node tools/office/look.mjs`. Never part of the product. */
import { openOffice } from '../engine.js';
import { LAYOUTS, sampleFigures } from '../samples.js';

const asked = new URLSearchParams(location.search);
const light = asked.get('light') ?? 'light';
document.body.classList.toggle('dark', light === 'dark');
if (asked.has('table')) { // table=5: the houses of so many offices
    const [{ openTable }, { trialOffices }] = await Promise.all([import('../table.js'), import('../stage/tower/trial.js')]);
    window.office = openTable(document.getElementById('office'), { offices: trialOffices(Number(asked.get('table'))), light, quality: asked.get('quality') ?? 'auto', motion: asked.get('motion') ?? 'full', onSpots(spots) { window.spots = spots; }, onReady() { window.isReady = true; }, onTrouble(what) { window.trouble = what; }, onPick(pick) { window.picked = pick; } });
    await new Promise(() => {});
}
// house=5: a trial house of so many floors, seen from outside (`stage/tower/trial.js`)
const layout = asked.has('house') ? (await import('../stage/tower/trial.js')).trialLayout(Number(asked.get('house')), asked.get('id') ?? undefined, asked.has('stone') ? { stone: asked.get('stone'), wood: asked.get('wood'), accent: asked.get('accent') } : undefined) : LAYOUTS[asked.get('office') ?? 'small']();
const people = sampleFigures(layout, Number(asked.get('people') ?? 8));
const tags = new Map();
const tag = (key, text, kind) => {
    if (!tags.has(key)) { const el = document.createElement('div'); el.className = `tag ${kind}`; el.textContent = text; document.body.append(el); tags.set(key, el); }
    return tags.get(key);
};
const names = new Map(layout.floors.flatMap((f) => f.rooms.map((r) => [r.id, r.label])));
const office = openOffice(document.getElementById('office'), {
    light, motion: asked.get('motion') ?? 'full', sign: { name: asked.get('sign') ?? 'Premier', font: asked.get('font') ?? undefined }, start: asked.has('house') || asked.has('outside') ? { building: true } : undefined, quality: asked.get('quality') ?? 'auto',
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
// what the movements will tell from what they were given: who works, and where a meeting is held
for (const f of people.figures) if (f.posture === 'works_at_desk' || f.posture === 'reads_at_desk') office.stage.work(f.seat, true);
for (const g of people.gatherings) office.stage.meeting(g.room, true);
Object.assign(window, { office, layout, people });

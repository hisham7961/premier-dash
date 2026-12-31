// How far each project is: more than the invented world says. `node tp.mjs PLANS.json PLAN.json DIR` takes what the server answers at
// project-plans and at project-plans/1 and prints what SHOT_GIVE takes. The list: one half built, one whole, one that waits, three without a plan,
// one that is over. Plan 1: every kind of step, one item to be seen; 2 waits; 5 nothing is told; 6 done, with who saw it; 7 nothing named.
import { readFileSync, writeFileSync } from 'node:fs';
const [, , list, single, dir] = process.argv;
const told = JSON.parse(readFileSync(list)), one = JSON.parse(readFileSync(single));
const clone = (from) => JSON.parse(JSON.stringify(from));
const per = (value) => ({ state: 'ok', value, basis: null, meta: { unit: 'percent' } });
const between = (low, high) => ({ ...one.data.progress, low, high, basis: 'Of 1 item nothing is told that would show it.', basis_ar: 'لا يُعرف ما يُثبت بنداً واحداً.' });
const ended = { value: 'ended', title: { text: 'Ended', text_ar: 'انتهت' } };
const [waits, untold, shop] = told.data;
told.data = [waits, untold, { ...shop, progress: between('45.000000', '75.000000') }, { ...shop, id: 6, name: 'The half-year before', project: { id: 4328, name: 'Sahab Cloud example' }, version: 2, progress: per('100.000000') },
    { ...shop, id: 8, name: 'What was agreed in the winter', state: ended, until: '2026-11-07T06:00:03+00:00', progress: null }];
const step = (from, is_shown, is_inferred = false) => ({ ...from, is_shown, is_inferred });
const built = (data, looks) => { data.items.forEach((item, at) => { item.steps = item.steps.map((s, n) => step(s, ...(looks[at % looks.length][n] ?? [false]))); }); };
const Y = [true], I = [true, true], N = [false], U = [null];
const first = clone(one); first.data.progress = between('45.000000', '75.000000');
built(first.data, [[Y, Y, I, Y, N], [Y, Y, Y, Y, N], [Y, Y], [U, U, U, U, N], [Y, I, N, N, N]]);
first.data.items.forEach((item, at) => { item.is_done = [true, false, true, null, false][at]; if (at !== 3) item.shown_by = [`change:${12 + at}`, 'release:v2.0']; });
const done = clone(first); done.data.id = 6; done.data.progress = per('100.000000'); built(done.data, [[Y, Y, Y, Y, Y]]);
done.data.items.forEach((item) => { item.is_done = true; item.shown_by = ['release:v2.0']; item.seen = { by: 'Owner', at: '2026-12-02T08:00:00Z', how: 'Bought a pen with a card in the shop.' }; });
const bare = clone(one); bare.data.id = 7; bare.data.items = bare.data.items.filter((item) => item.needs.value !== 'seen');
const none = clone(one); none.data.id = 5; none.data.progress = untold.progress;
const given = { 'project-plans': told, 'project-plans/1': first, 'project-plans/5': none, 'project-plans/6': done, 'project-plans/7': bare };
console.log(Object.entries(given).map(([at, answer]) => { const file = `${dir}/tp-${at.replace('/', '-')}.json`; writeFileSync(file, JSON.stringify(answer)); return `/${at}=${file}`; }).join(','));

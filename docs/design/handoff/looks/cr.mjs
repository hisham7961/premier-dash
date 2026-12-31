// Whose costs are: more than the invented world says. `node cr.mjs ANSWER.json DIR` takes what the server answers at cost-rules and prints what
// SHOT_GIVE takes: nothing waits, a service is divided by shares written down, seven labels belong to nobody, one rule is over.
import { readFileSync, writeFileSync } from 'node:fs';
const [, , from, dir] = process.argv;
const told = JSON.parse(readFileSync(from));
const [waits, shared, ...rest] = told.data;
const divided = { ...shared, id: 21, about: { ...waits.about, text: 'Costs of Storage', text_ar: 'تكاليف Storage' }, measure: null,
    divided_by: { value: 'named', title: { text: 'Shares written down', text_ar: 'حصص مدوّنة' } }, shares: [{ name: 'Mirsal Code example', weight: '3' }, { name: 'Yaqiz Monitoring example', weight: '1' }] };
told.data = [shared, divided, ...rest, { ...rest[0], id: 22, until_day: '2026-10-31', state: { value: 'ended', title: { text: 'Ended', text_ar: 'انتهت' } } }];
told.meta.labels = ['env = staging', 'team = data', 'team = search', 'job = nightly', 'owner = ali', 'env = test', 'team = edge'].map((value) => ({ value, title: value }));
writeFileSync(`${dir}/cost-rules.json`, JSON.stringify(told));
console.log(`/cost-rules=${dir}/cost-rules.json`);

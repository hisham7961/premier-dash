// writes the addresses of every report into a folder that `tour.mjs --like=` reads: node reports-like.mjs OUT
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
const out = process.argv[2]; mkdirSync(`${out}/says`, { recursive: true });
const t = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8')); const k = t.owner?.token ?? t.owner;
const d = await (await fetch('http://127.0.0.1:8590/api/v1/reports?companies[]=1', { headers: { Authorization: `Bearer ${k}`, Accept: 'application/json' } })).json();
const ids = d.data.flatMap(({ reports }) => reports.map(({ id }) => id));
for (const id of ids) for (const language of ['ar']) writeFileSync(`${out}/says/owner.reports-report-${id}.${language}.desktop.json`, JSON.stringify({ address: `/reports?report=${id}`, page: 'reports', name: 'reports', reader: 'owner', language, width: 'desktop', from: 'the list of all reports', most: { presses: 30, minutes: 2, deep: 3 }, things: [], presses: [] }));
console.log(ids.length, ids.join(' '));

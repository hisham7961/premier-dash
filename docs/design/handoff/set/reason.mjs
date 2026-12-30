#!/usr/bin/env node
// reason.mjs CENTER.KEY [reasons|renamed|faults] < LIST.json : adds reasons to docs/design/coverage/known/CENTER.KEY.json of the tree it is run in, as text, so that no
// other line of the file changes. LIST.json is one entry or a list of them: { "page": "^name$", "what": "…", "why": "…" } (faults with "kind", renamed with "before" and "after").
// A name that stands bare in the page ("invoice") is held to its ends. An entry that is there word for word is not added twice. The file is made where there is none.
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
const [name, part = 'reasons'] = process.argv.slice(2), file = join(process.env.TREE ?? process.cwd(), 'docs/design/coverage/known', `${name}.json`);
const given = JSON.parse(readFileSync(0, 'utf8')), list = Array.isArray(given) ? given : [given];
for (const one of list) { if (!one.why || one.why.length < 12) throw new Error(`no why: ${JSON.stringify(one).slice(0, 120)}`); for (const key of ['page', 'what', 'after', 'before']) if (one[key] && key !== 'before' && part !== 'renamed') new RegExp(one[key]); }
let text = existsSync(file) ? readFileSync(file, 'utf8') : `{\n  "${part}": [\n  ]\n}\n`;
const there = JSON.parse(text); let step = /^( +)"/m.exec(text)?.[1] ?? '  ';
if (!there[part]) text = text.replace(/\s*\}\s*$/, `${Object.keys(there).length ? ',' : ''}\n${step}"${part}": [\n${step}]\n}\n`);
text = text.replace(new RegExp(`^(${step}"${part}": \\[) *\\]`, 'm'), `$1\n${step}]`); // a list with nothing in it stands on one line, and is opened first
const at = text.search(new RegExp(`^${step}"${part}": \\[`, 'm')); if (at < 0) throw new Error(`"${part}" does not stand on a line of its own in ${file}`);
const end = at + /^( *)\](,?)\s*$/m.exec(text.slice(at + 1)).index + 1; // the bracket that closes the list stands alone on its line
const known = new Set((there[part] ?? []).map((one) => JSON.stringify(one))), fresh = list.filter((one) => !known.has(JSON.stringify(one)));
const written = fresh.map((one) => JSON.stringify(one, null, step).split('\n').map((line) => step + step + line).join('\n')).join(',\n');
if (fresh.length) { const head = text.slice(0, end).replace(/\s+$/, ''); text = `${head}${/\[$/.test(head) ? '' : ','}\n${written}\n${text.slice(end)}`; }
JSON.parse(text); writeFileSync(file, text);
console.log(`${name}: ${fresh.length} added to ${part}, ${JSON.parse(text)[part].length} now${fresh.length < list.length ? `; ${list.length - fresh.length} stood there already` : ''}`);

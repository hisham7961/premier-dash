// parity.mjs BACKEND — keys one web dictionary has and the other lacks. Takes a second; says nothing when they agree.
import { pathToFileURL } from 'node:url';
const at = process.argv[2];
const load = async (l) => { const m = await import(pathToFileURL(`${at}/resources/js/i18n/${l}.js`)); return m.default ?? Object.values(m)[0]; };
const forms = new Set(['zero', 'one', 'two', 'few', 'many', 'other']);
const flat = (o, p = '', out = new Set()) => { for (const [k, v] of Object.entries(o)) { const q = p ? `${p}.${k}` : k; if (v && typeof v === 'object' && !Array.isArray(v) && !Object.keys(v).every((x) => forms.has(x))) flat(v, q, out); else out.add(q); } return out; };
const [en, ar] = [flat(await load('en')), flat(await load('ar'))];
for (const k of en) if (!ar.has(k)) console.log(`only in English: ${k}`);
for (const k of ar) if (!en.has(k)) console.log(`only in Arabic: ${k}`);

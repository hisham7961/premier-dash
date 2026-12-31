import { writeFileSync } from 'node:fs';
import { answers } from '/tmp/premier-v4/tmp/shots/dn3/states/rec.mjs';
const token = JSON.parse((await import('node:fs')).readFileSync('/tmp/premier-v4/tmp/design/tokens.json','utf8')).owner;
const [state, path, out] = process.argv.slice(2);
const mod = state.startsWith('kp:') ? (await import('/tmp/premier-v4/tmp/shots/dn3/states/kp.mjs')).answers(state.slice(3)) : state.startsWith('pc:') ? (await import('/tmp/premier-v4/tmp/shots/dn3/states/pc.mjs')).answers(state.slice(3)) : answers(state);
const url = new URL('http://127.0.0.1:8545/api/v1' + path);
const hit = mod.find(([re]) => re.test(url.pathname + url.search));
let body = hit[1];
if (typeof body === 'function') { const r = await fetch(url, { headers: { Authorization: `Bearer ${token.token ?? token}`, Accept: 'application/json' } }); const a = r.ok ? await r.json() : {}; body = body(url, a); }
writeFileSync(out, JSON.stringify(body)); console.log(out, JSON.stringify(body).length);

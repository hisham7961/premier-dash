// unsaid.mjs BEFORE_ROOT AFTER_ROOT : keys of the dictionary the release before named in its code and this one names nowhere, with their words; and whether the same words stand under a key that is used
import { readFileSync, readdirSync, statSync } from 'node:fs'; import { join } from 'node:path'; import { pathToFileURL } from 'node:url';
globalThis.window ??= {};
const files = (dir, out = []) => { for (const n of readdirSync(dir)) { const p = join(dir, n); if (statSync(p).isDirectory()) { if (n !== 'node_modules') files(p, out); } else if (/\.(vue|js|mjs)$/.test(n) && !/\.test\.mjs$/.test(n)) out.push(p); } return out; };
const flat = (o, at = '', out = {}) => { for (const [k, v] of Object.entries(o ?? {})) { const p = at ? `${at}.${k}` : k; if (v && typeof v === 'object' && !Array.isArray(v)) flat(v, p, out); else out[p] = Array.isArray(v) ? v.join(' | ') : String(v); } return out; };
const PLURAL = /\.(zero|one|two|few|many|other)$/;
async function read(root) {
  const js = join(root, 'backend/resources/js'); const all = files(js); const dict = {};
  const mod = await import(pathToFileURL(join(js, 'i18n/ar.js'))); Object.assign(dict, flat(mod.default ?? mod.ar ?? mod));
  for (const f of all.filter((p) => /\/i18n\/.*\/[a-z-]+\.ar\.js$|\/i18n\/[a-z-]+\.ar\.js$/i.test(p))) { try { const m = await import(pathToFileURL(f)); Object.assign(dict, flat(m.default ?? {})); } catch {} }
  const each = all.filter((p) => !p.includes('/i18n/')).map((p) => ({ p, s: readFileSync(p, 'utf8') })); const src = each.map(({ s }) => s).join('\n');
  const where = new Map(); for (const { p, s } of each) for (const m of s.matchAll(/`((?:[^`\\]|\\.)*?\$\{(?:[^`\\]|\\.)*?)`/g)) { const parts = m[1].replace(/\$\{(?:[^{}]|\{[^{}]*\})*\}/g, '\u0000'); if (/^[a-z][\w.\u0000-]+$/i.test(parts) && parts.includes('.')) { if (!where.has(parts)) where.set(parts, new Set()); where.get(parts).add(p); } }
  const fileOf = new Map(each.map(({ p, s }) => [p, s]));
  const lits = new Set(); for (const m of src.matchAll(/['"`]([a-zA-Z][\w-]*(?:\.[\w-]+)+)['"`]/g)) lits.add(m[1]);
  const tails = new Set(); for (const m of src.matchAll(/['"`]\.?((?:[\w-]+\.)*[\w-]+)['"`]/g)) tails.add(m[1]);
  const pats = []; for (const m of src.matchAll(/`((?:[^`\\]|\\.)*?\$\{(?:[^`\\]|\\.)*?)`/g)) { const s = m[1]; if (!/^[\w$.{}()?:'" =!&|><+,\[\]-]+$/.test(s) && s.length > 200) continue; const parts = s.replace(/\$\{(?:[^{}]|\{[^{}]*\})*\}/g, '\u0000'); if (!/^[\w.\u0000-]+$/.test(parts) || !parts.includes('.')) continue; pats.push(parts); }
  const uniq = [...new Set(pats)].filter((p) => /^[a-z]\w*\.[\w.]*/i.test(p) && !p.startsWith('\u0000')).map((p) => new RegExp(`^${p.replace(/\./g, '\\.').replace(/\u0000/g, '[\\w.-]+')}$`));
  const loose = [...new Set(pats)].filter((p) => p.startsWith('\u0000')).map((p) => p.replace(/^\u0000\.?/, '')).filter((p) => /^[\w.]*[a-z]\w*$/i.test(p.split('\u0000').pop() || 'a')).map((p) => p.split('\u0000').pop()).filter((t) => t.length > 1);
  const groups = [...new Set(pats)].filter((p) => /^[a-z]\w*\.[\w.]*/i.test(p) && !p.startsWith('\u0000')).map((p) => new RegExp(`^${p.replace(/\./g, '\\.').replace(/\u0000/g, '([\\w.-]+)')}$`));
  const inner = []; for (const m of src.matchAll(/`((?:[^`\\]|\\.)*?\$\{(?:[^`\\]|\\.)*?)`/g)) { const parts = m[1].replace(/\$\{(?:[^{}]|\{[^{}]*\})*\}/g, '\u0000'); if (/^[\w.\u0000-]+$/.test(parts) && parts.includes('.') && /[a-z]/i.test(parts)) inner.push(parts); }
  const innerRe = [...new Set(inner)].map((p) => new RegExp(`^${p.replace(/\./g, '\\.').replace(/\u0000/g, '([\\w-]+)')}$`));
  return { where, fileOf, dict, lits, uniq, groups, inner: innerRe, tails, src, loose: new Set(loose) };
}
const [before, after] = [await read(process.argv[2]), await read(process.argv[3])];
// A place in a pattern stands for one part of a key; where it would have to stand for several, those must be written somewhere themselves.
const isUsed = (one, key) => { const k = key.replace(PLURAL, ''); if (one.lits.has(k) || one.lits.has(key)) return true; one.memo ??= new Map(); if (one.memo.has(k)) return one.memo.get(k);
  const fits = (whole) => one.groups.some((r) => { const m = r.exec(whole); return m !== null && m.slice(1).every((v) => !v.includes('.') || one.tails.has(v) || one.tails.has(v.replace(PLURAL, '')) || one.inner.some((r2) => { const n = r2.exec(v); return n !== null && n.slice(1).every((w) => !w.includes('.')); })); });
  const said = fits(k) || (k !== key && fits(key)); one.memo.set(k, said); return said; };

// Named in so many words before, and now only fitting a pattern whose file does not say the word that would fill it.
const patterns = [...after.where].filter(([p]) => { const fixed = p.split('.').filter((x) => !x.includes('\u0000')); return fixed.length >= 2 || !/^(legal|strategy|workforce|enterprise)\./.test(p); }).map(([p, files]) => ({ p, files: [...files], r: new RegExp(`^${p.replace(/\./g, '\\.').replace(/\u0000/g, '([\\w.-]+)')}$`) }));
const texts = new Set(); const only = [];
for (const [key, words] of Object.entries(after.dict)) { const k = key.replace(PLURAL, ''); if (after.lits.has(k) || after.lits.has(key)) texts.add(words.trim()); }
for (const [key, words] of Object.entries(before.dict)) { const k = key.replace(PLURAL, ''); if (!(before.lits.has(k) || before.lits.has(key)) || after.lits.has(k) || after.lits.has(key)) continue;
  const fits = patterns.filter(({ r }) => r.test(k)); if (fits.length === 0) { if (!texts.has(words.trim())) only.push(`${k}\t${words.replace(/\s+/g, ' ')}\tno pattern`); continue; }
  const isSaid = fits.some(({ r, files }) => { const v = r.exec(k).slice(1); return files.some((f) => { const s = after.fileOf.get(f); return v.every((x) => new RegExp(`(['"\`.])${x.replace(/[.]/g, '\\.')}(['"\`.])|\\b${x.split('.').pop()}\\s*[:,}]`).test(s)); }); });
  if (!isSaid && !texts.has(words.trim())) only.push(`${k}\t${words.replace(/\s+/g, ' ')}\t${fits[0].p.replace(/\u0000/g, '*')} in ${fits[0].files[0].split('/js/')[1]}`); }
console.error(only.length, 'named only by a pattern'); for (const one of only) console.log(one);

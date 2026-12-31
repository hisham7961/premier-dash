// hold.mjs SAYS_FOLDER [PATTERN] : what my own tour took down held against the release before, by address
import { join } from 'node:path';
const TREE = process.cwd(), A = '/tmp/premier-v4/tmp/design/away', [folder, pattern = '.'] = process.argv.slice(2);
const { comparedAll, knownIn } = await import(join(TREE, 'tools/screens/compare.mjs')); const { toldIn } = await import(join(TREE, 'tools/screens/tour/kept.mjs'));
const after = toldIn(folder).filter((o) => new RegExp(pattern).test(`${o.name} ${o.address}`)), keys = new Set(after.map((o) => `${o.address} ${o.reader} ${o.language} ${o.width}`)), names = new Set(after.map(({ name }) => name));
const before = toldIn(join(A, 'before-phone/says')).filter((o) => keys.has(`${o.address} ${o.reader} ${o.language} ${o.width}`));
const pages = comparedAll(before, after, { ...knownIn(join(TREE, 'docs/design/coverage/known')), fits: ({ name }) => names.has(name) });
for (const p of pages) { const b = before.find((o) => o.address === p.address), a = after.find((o) => o.address === p.address);
  console.log(`== ${p.page} ${p.address}: things ${b?.things?.length} > ${a?.things?.length}; presses ${a?.presses?.length}; folded ${(a?.presses ?? []).filter((o) => o.path.at(-1) === 'folded').map((o) => o.things.length)}; left ${a?.left}; tall ${b?.tall} > ${a?.tall}; ${a?.seconds} s`);
  for (const k of ['gone', 'changed', 'less', 'asks', 'code', 'forms']) for (const o of (p[k] ?? [])) if (k !== 'asks' || !['added', 'later'].includes(o.kind)) console.log(`   ${k}: ${JSON.stringify(o).slice(0, +(process.env.CUT ?? 170))}`); }

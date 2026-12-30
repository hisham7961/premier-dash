// leak.mjs — where a page's own class is called like the root of a part that stands in it: the page's rule then falls on that part too, unasked.
//   cd /tmp/premier-v4/wt/KEY; node /tmp/premier-v4/tools/leak.mjs . FILE.vue…     only these files (without a name: all of them)
// "nowhere of its own" means that the page has no such class itself, so the rule is meant for the part.
import { readFileSync, readdirSync } from 'node:fs'; import { dirname, resolve, relative } from 'node:path'; import { createRequire } from 'node:module';
const root = process.argv[2] ?? process.cwd(), js = `${root}/backend/resources/js`;
const { parse } = createRequire('/home/user/premier-dash/backend/node_modules/')('@vue/compiler-sfc');
const files = readdirSync(js, { recursive: true }).filter((n) => n.endsWith('.vue')).map((n) => `${js}/${n}`);
const read = new Map();
const of = (file) => { if (!read.has(file)) read.set(file, parse(readFileSync(file, 'utf8'), { filename: file }).descriptor); return read.get(file); };
const classes = (node) => { const out = []; for (const p of node.props ?? []) { if (p.type === 6 && p.name === 'class') out.push(...(p.value?.content ?? '').split(/\s+/)); if (p.type === 7 && p.name === 'bind' && p.arg?.content === 'class') { const e = (p.exp?.content ?? '').replace(/[!=]==?\s*['"`][^'"`]*['"`]/g, '');  // a word that something is compared with is no class
         for (const [, c] of e.matchAll(/['"`]([\w-]+)['"`]/g)) out.push(c); for (const [, c] of e.matchAll(/[{,]\s*([\w-]+)\s*:/g)) out.push(c); } } return out.filter(Boolean); };
const kids = (node) => (node.children ?? []).filter((c) => c.type === 1);
const roots = (d) => { const t = d.template?.ast; if (!t) return []; const go = (n) => (n.tag === 'template' || n.tag === 'Transition' || n.tag === 'Teleport' ? kids(n).flatMap(go) : [n]); return kids(t).flatMap(go); };
const imports = (d, file) => { const s = `${d.scriptSetup?.content ?? ''}\n${d.script?.content ?? ''}`; const m = new Map(); for (const [, name, from] of s.matchAll(/import\s+(\w+)\s+from\s+'([^']+\.vue)'/g)) m.set(name, resolve(dirname(file), from)); for (const [, name, from] of s.matchAll(/const\s+(\w+)\s*=\s*defineAsyncComponent\([^']*'([^']+\.vue)'/g)) m.set(name, resolve(dirname(file), from)); return m; };
const rootClasses = (file, seen = new Set()) => { if (seen.has(file)) return []; seen.add(file); let d; try { d = of(file); } catch { return []; } const im = imports(d, file); const list = roots(d); const groups = list.filter((r) => !(r.props ?? []).some((p) => p.type === 7 && /^else/.test(p.name))).length; if (groups > 1 || list.some((r) => (r.props ?? []).some((p) => p.type === 7 && p.name === 'for'))) return []; return true ? list.flatMap((r) => [...classes(r), ...(im.has(r.tag) ? rootClasses(im.get(r.tag), seen) : [])]) : []; };
let n = 0;
const only = process.argv.slice(3);
for (const file of files.filter((one) => !only.length || only.some((n) => one.endsWith(n)))) {
    const d = of(file); const css = d.styles.filter((s) => s.scoped).map((s) => s.content.replace(/\/\*[\s\S]*?\*\//g, '')).join('\n'); if (!css || !d.template?.ast) continue;
    const rules = [...css.matchAll(/([^{};]+)\{([^{}]*)\}/g)].map(([, sel, body]) => ({ sel: sel.trim(), body: body.trim() })).filter(({ sel }) => !sel.startsWith('@') && !/^(from|to|[\d.]+%)/.test(sel));
    const im = imports(d, file); const own = new Map(), at = [];
    const walk = (node) => { if (node.type === 1) { const comp = im.get(node.tag); if (comp) at.push({ tag: node.tag, comp, given: classes(node), line: node.loc.start.line }); else for (const c of classes(node)) own.set(c, (own.get(c) ?? 0) + 1); } for (const c of node.children ?? []) if (c.type === 1) walk(c); if (node.branches) node.branches.forEach(walk); };
    walk(d.template.ast);
    for (const { tag, comp, given, line } of at) for (const c of new Set(rootClasses(comp))) {
        if (given.includes(c)) continue;
        // the last compound of a rule that names the class and is not said through :deep
        const hits = rules.filter(({ sel }) => sel.split(/,(?![^(]*\))/).some((one) => { const last = one.replace(/:deep\([^)]*\)/g, ' ').trim().split(/\s+|>|~|\+/).at(-1) ?? ''; return !/:deep/.test(one) && new RegExp(`\\.${c}(?![\\w-])`).test(last); }));
        if (hits.length) { n++; console.log(`${relative(js, file)}:${line} <${tag}> .${c}${own.has(c) ? '' : ' (nowhere of its own)'} ← ${hits.map(({ sel, body }) => `${sel.replace(/\s+/g, ' ')} { ${body.replace(/\s+/g, ' ').slice(0, 110)} }`).join(' | ').slice(0, 330)}`); }
    }
}
console.log(n, 'places');

// blind.mjs LIST web|phone : of what unsaid.mjs (web) or unsaid-phone.py (phone) lists, the sentences no reason speaks of: the invented world never showed them, so no proof can miss them. Run in the root of a tree; whoever reads the list looks each of them up in both releases.
import { readFileSync, readdirSync } from 'node:fs'; import { execSync } from 'node:child_process';
const [list, which] = process.argv.slice(2);
const K = 'docs/design/coverage/known/';
const reasons = readdirSync(K).filter((f) => f.endsWith('.json')).flatMap((f) => (JSON.parse(readFileSync(K + f, 'utf8')).reasons ?? []).map((r) => ({ ...r, from: f.slice(0, -5) })));
const strip = (s) => s.replace(/[\u064b-\u0652\u2066-\u2069]/g, '');
const rows = readFileSync(list, 'utf8').split('\n').slice(1).filter(Boolean).map((l) => l.split('\t')).filter((c) => which === 'phone' || c[2] === 'no pattern');
let n = 0; const seen = new Set();
for (const [key, words] of rows) {
  if (seen.has(key)) continue; seen.add(key);
  const plain = strip(words).replace(/\{[^}]+\}/g, '3'); const forms = [plain, `"${plain}"`, `"${plain}" (button)`, `"${plain}" (link)`, `3 "${plain}" stands`, `"${plain}" heads`];
  const hit = reasons.find((r) => { if (r.what === '.') return false; let re; try { re = new RegExp(strip(r.what), 'u'); } catch { try { re = new RegExp(strip(r.what)); } catch { return false; } } if (['زخرفة بلا معنى هنا', '"زخرفة بلا معنى هنا"', '"زخرفة بلا معنى هنا" (button)', '"زخرفة" (link)', '3 "زخرفة بلا معنى هنا" stands', '"زخرفة" heads'].some((f) => re.test(f))) return false; return forms.some((f) => re.test(f)); });
  if (hit) continue;
  n++; console.log(`${key} | ${words.slice(0, 110)}`);
}
console.log(n, 'of', seen.size);

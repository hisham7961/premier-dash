// The invented books add up: run `node shared/check.mjs`.
import { readFileSync } from 'node:fs';
globalThis.window = {}; eval(readFileSync(new URL('./data.js', import.meta.url), 'utf8')); const { PD } = window; let bad = 0;
const same = (a, b, what) => { if (Math.abs(a - b) > 0.02) { bad++; console.log('does not add up:', what, a, b); } };
for (const s of ['all', ...PD.companies.map((c) => c.id)]) for (const p of PD.periods) {
  const f = PD.figures(s, p.id), st = PD.steps(s, p.id);
  if (st) { const g = st.findIndex((x) => x.id === 'gross'); same(st.slice(0, g).reduce((a, x) => a + x.value, 0), st[g].value, `${s} ${p.id} gross`); same(st[g].value + st.slice(g + 1, -1).reduce((a, x) => a + x.value, 0), st.at(-1).value, `${s} ${p.id} net`); }
  if (s === 'all') { same(PD.companies.reduce((a, c) => a + PD.figures(c.id, p.id).now.revenue, 0), f.now.revenue, `${p.id} revenue`); const l = PD.flow(p.id); same(l.filter((x) => x[1] === 'group').reduce((a, x) => a + x[2], 0), l.filter((x) => x[0] === 'group').reduce((a, x) => a + x[2], 0), `${p.id} flow`); }
  if (process.argv[2]) console.log(s, p.id, Math.round(f.now.revenue), f.now.net && Math.round(f.now.net), f.now.margin?.toFixed(3), 'chg', f.change('revenue')?.toFixed(3), f.change('net')?.toFixed(3), 'cash', Math.round(f.cash), f.cashChange.toFixed(3), 'late', Math.round(f.late), 'plan', (f.now.revenue / f.now.plan).toFixed(3), f.now.missing.join());
}
for (const c of PD.customers) { same(c.aging.reduce((a, b) => a + b, 0), c.owed, c.id); if (Math.max(...PD.invoicesOf(c).map((x) => x.late)) !== c.days) { bad++; console.log('age', c.id); } same(PD.invoicesOf(c).reduce((a, x) => a + x.value, 0), c.owed, `${c.id} invoices`); }
if (process.argv[2]) console.log(PD.customers.map((c) => c.state[0]).join(''), PD.asks.map((a) => a.amount).join(' '));
console.log(bad ? `${bad} wrong` : 'the books add up'); process.exit(bad ? 1 : 0);

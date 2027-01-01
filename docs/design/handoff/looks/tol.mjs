// What difference may pass, and what contracts promise: answers by hand. `node tol.mjs DIR` reads DIR/ca-raw.json (the answer of `cases/tolerances`)
// and DIR/ag-raw.json (of `terms`) and prints what SHOT_GIVE takes: four kinds have an amount, one waits for this reader, one person decides up to 50;
// of the contracts a draft waits that lacks two things, two more behind it, one was replaced and one is over.
import { readFileSync, writeFileSync } from 'node:fs';
const dir = process.argv[2], read = (name) => JSON.parse(readFileSync(`${dir}/${name}`));
const money = (value, currency = 'AED') => ({ state: 'ok', value: `${Number(value).toFixed(2)}`, currency, decimals: 2 });
const now = (value, percent, why = null) => ({ amount: money(value), percent, approved_by: 'Salem Example', since: '2026-11-20T09:00:00Z', why });
const ties = read('ca-raw.json'), of = (key) => ties.data.rules.find((one) => one.key === key);
ties.data.rules.forEach((one, at) => { if (at > 0 && at < 5) one.now = now(String([5, 12, 40, 100][at - 1]), at === 2 ? '0.5' : null, at === 3 ? 'The provider rounds each payout.' : null); });
of('by_hand').now = now('50', null);
const asked = ties.data.rules[2];
asked.proposed = { amount: money('25'), percent: null };
ties.data.requests = [{ id: 501, may_answer: true, what: { title: { key: 'x', text: 'A new amount that may pass', text_ar: 'مبلغ جديد يُسمح به' } }, about: { title: asked.title }, amount: money('25'), by: 'Mona Example', at: '2026-12-29T09:00:00Z', why: 'Cards in a second currency differ by a little every day.', case: null, kind: asked.key }];
writeFileSync(`${dir}/tolerances.json`, JSON.stringify(ties));
const terms = read('ag-raw.json'), word = (value, text, text_ar) => ({ value, title: { key: 'x', text, text_ar } }), [first, ...rest] = terms.data;
const draft = (id, one, lacks) => ({ ...one, id, state: word('draft', 'Draft', 'مسودة'), approval_id: null, lacks });
const day = word('last_day', 'The last day', 'آخر يوم'), notice = word('notice', 'The notice', 'مهلة الإخطار');
terms.data = [draft(31, rest[0], [day, notice]), draft(32, rest[1], [day, notice, day]), draft(33, rest[2], [day, notice, day]), ...rest,
    { ...rest[3], id: 34, state: word('replaced', 'Replaced', 'حلّ محله غيره') }, { ...rest[4], id: 35, state: word('ended', 'Over', 'انتهى') }];
writeFileSync(`${dir}/terms.json`, JSON.stringify(terms));
console.log(`/cases/tolerances=${dir}/tolerances.json,/terms=${dir}/terms.json`);

// The cases the invented world has none of. `node cs.mjs CASE12.json CASE5.json DIR` takes what the server answers at cases/12 (a record that is asked)
// and at cases/5 (kept back, many ties) and prints what SHOT_GIVE takes: 21 came and nobody expected it, 91 waits for this reader, 92 the same for
// whoever asked, 93 accepted, 94 settled by itself, 95 came back, with what accounts for a part of it and an approved amount.
import { readFileSync, writeFileSync } from 'node:fs';
const [, , asked, kept, dir] = process.argv;
const read = (file) => JSON.parse(readFileSync(file));
const word = (key, text, text_ar) => ({ key, title: { key, text, text_ar } });
const make = (from, change) => { const told = structuredClone(from); change(told.data); return told; };
const one = read(asked), many = read(kept);
const bare = (data) => { data.ties = []; data.request = null; };
const request = (data, may, mine) => { bare(data); data.request = { id: 3, digest: 'x', what: word('accept', 'Accept a difference', 'قبول فرق'), about: word('case', 'Payout po-pay-5, 6,862.125 KWD', 'تحويل po-pay-5، 6,862.125 KWD'), by: mine ? 'Owner' : 'Huda Accounts', at: '2026-12-30T08:00:00Z', why: 'The bank confirmed by phone that it was credited to the old account.', may_answer: may, is_mine: mine }; data.waits_for_a_second = true; };
const step = (data, key, text, text_ar, more = {}) => data.steps.push({ id: 900, what: word(key, text, text_ar), reason: null, at: '2026-12-31T09:20:00Z', by: null, why: null, expected: data.expected, observed: data.observed, ...more });
const given = {
    'cases/21': make(one, (data) => { bare(data); data.observed = data.expected; data.expected = null; data.difference = { ...data.difference, value: '-6862.125' }; data.side = { ...data.side, kind: word('movement', 'Bank movement', 'حركة بنكية'), name: 'mov-7' }; data.about = { ...data.about, kind: data.side.kind, name: 'mov-7' }; }),
    'cases/91': make(one, (data) => request(data, true, false)), 'cases/92': make(one, (data) => request(data, false, true)),
    'cases/93': make(one, (data) => { bare(data); data.state = word('accepted', 'Accepted', 'مقبولة'); data.closes = null; data.notes = []; data.accepted = { by: 'Huda Accounts', why: 'The bank kept it for a fee of the old account and will not give it back.' }; step(data, 'accepted', 'Accepted', 'قُبلت', { by: 'Huda Accounts', why: data.accepted.why }); }),
    'cases/94': make(one, (data) => { bare(data); data.state = word('settled', 'Settled', 'تمت تسويتها'); data.closes = null; data.notes = []; data.observed = data.expected; data.difference = { ...data.difference, value: '0.000' }; step(data, 'settled', 'Settled', 'سُوّيت'); }),
    'cases/95': make(many, (data) => { data.state = word('reopened', 'Opened again', 'فُتحت من جديد'); data.parts = [{ ...word('rounding', 'Rounded', 'تقريب'), amount: { ...data.difference, value: '12.40' } }]; data.tolerance = { ...data.tolerance, value: '25.00' }; data.tolerance_version = 2; }),
};
console.log(Object.entries(given).map(([at, answer]) => { const file = `${dir}/cs-${at.replace('/', '-')}.json`; writeFileSync(file, JSON.stringify(answer)); return `/${at}=${file}`; }).join(','));

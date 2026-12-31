// Supply rules: answers by hand, for nothing was said of it in the invented world. `node su.mjs ANSWER.json DIR [en]` takes what the server
// answers at supply-rules and prints what SHOT_GIVE takes. FILL=waits (a rule waits), look (a count nobody looked at), all (nothing waits).
import { readFileSync, writeFileSync } from 'node:fs';
const [, , from, dir, lang = 'ar'] = process.argv, fill = process.env.FILL ?? 'waits';
const say = (a, e) => (lang === 'en' ? e : a);
const { meta } = JSON.parse(readFileSync(from));
const of = (list, value) => meta[list].find((one) => one.value === value);
const word = (value, text, text_ar) => ({ value, title: { key: `enterprise_supply.rules.states.${value}`, text, text_ar } });
const holds = word('holds', 'Holds', 'سارٍ'), proposed = word('proposed', 'Waits for a second person', 'ينتظر شخصاً ثانياً'), ended = word('ended', 'Ended', 'انتهت');
let id = 0;
const rule = (kind, over) => ({ id: ++id, version: 1, state: holds, kind: of('kinds', kind), bill: null, consignment: null, by: null, shares: [], store: null, says: [], why: '',
    approval_id: null, proposed_by: say('سارة العتيبي', 'Sara Otaibi'), proposed_at: '2026-11-02T08:00:00Z', decided_by: say('خالد الحربي', 'Khalid Harbi'), decided_at: '2026-11-04T08:00:00Z', ...over });
const bill = (kind, by, why, over = {}) => rule('dividing', { bill: of('bills', kind), by: of('drivers', by), why, ...over });
const says = (list, values) => Object.entries(values).map(([key, is]) => ({ ...of(list, key), is }));
const heavy = say('الناقل يحاسبنا على الوزن، فالأثقل يحمل أكثر.', 'The carrier charges by weight, so what is heavier bears more.');
const data = [
    ...(fill === 'waits' ? [bill('storage', 'volume', say('الرفوف تُؤجَّر بالمتر المكعب لا بالقطعة.', 'Shelves are let by the cubic metre and not by the piece.'), { state: proposed, approval_id: 7, decided_by: null, decided_at: null, proposed_at: '2026-12-27T08:00:00Z' })] : []),
    bill('freight', 'weight', heavy), bill('inland', 'weight', heavy),
    bill('insurance', 'value', say('القسط نسبة من قيمة البضاعة.', 'The premium is a part of what the goods are worth.')), bill('duty', 'value', say('الرسم نسبة من القيمة المصرّح بها.', 'The duty is a part of the declared value.')),
    bill('handling', 'quantity', say('كل قطعة تُحمل وتُنزل مرة واحدة.', 'Every piece is lifted once and set down once.')),
    bill('freight', 'share', say('اتفقنا مع المورد على هذه الحصص لهذه الشحنة.', 'We agreed on these shares with the supplier for this consignment.'), { consignment: 'SEA-2026-118', shares: [{ article: 'Nitrile gloves M', part: '35' }, { article: 'Syringe 5 ml', part: '65' }] }),
    rule('score', { says: says('parts', { quality: '40.000000', price: '20.000000', fulfilment: '15.000000', reliability: '25.000000' }), why: say('الجودة تحمينا من المرتجعات أكثر من السعر.', 'Quality keeps returns away more than the price does.') }),
    rule('store', { store: meta.stores[1], says: says('of_a_store', { pieces: '48000.000000', cost_a_month: '2150.000000', least_days: '21.000000', most_days: '75.000000' }), why: say('قيس المخزن بعد توسعة الرفوف.', 'The store was measured after its shelves grew.') }),
    rule('store', { store: meta.stores[0], says: says('of_a_store', { pieces: '6400.000000', cost_a_month: '1480.500000', least_days: '10.000000', most_days: '30.000000' }), why: say('البضاعة المبرّدة لا تحتمل البقاء طويلاً.', 'Cold goods cannot lie for long.') }),
    bill('freight', 'quantity', say('كان الأسهل في البداية.', 'It was the easiest to begin with.'), { state: ended, proposed_at: '2026-03-02T08:00:00Z', decided_at: '2026-03-04T08:00:00Z' }),
];
const found = [word('broken', 'Broken', 'تالف'), word('gone', 'Gone', 'مفقود')];
const apart = (article, name, counted, in_books, look) => ({ article, name, counted, in_books, more: String(counted - in_books), counted_on: '2026-12-21', look });
const counts = [apart('a1', 'Nitrile gloves M', '1120', '1480', null), apart('a2', 'Syringe 5 ml', '905', '930', { found: found[0], by: say('ليلى حداد', 'Layla Haddad'), at: '2026-12-22T09:00:00Z', note: say('علبة واحدة سقطت عند التفريغ.', 'One box fell while it was unloaded.') })];
writeFileSync(`${dir}/su-rules-${fill}-${lang}.json`, JSON.stringify({ data, meta }));
writeFileSync(`${dir}/su-counts-${fill}-${lang}.json`, JSON.stringify({ data: fill === 'all' ? [] : counts, meta: { compared: 14, may_look: true, found } }));
console.log(`/supply-rules=${dir}/su-rules-${fill}-${lang}.json,/stock-differences=${dir}/su-counts-${fill}-${lang}.json`);

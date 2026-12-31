// Processes: answers by hand, for the invented world agreed on none. `node po.mjs ANSWER.json DIR [en]` takes what the server answers at
// operations/agreements and prints what SHOT_GIVE takes. By ?process=: order_to_cash agreed with three times, targets and thoughts,
// fulfilment a change waits, procure_to_pay the first proposal waits, import_to_stock agreed with a target that waits,
// told:returning told by a log with every role, close_of_month nothing.
import { readFileSync, writeFileSync } from 'node:fs';
const [, , from, dir, lang = 'ar'] = process.argv;
const en = lang === 'en';
const say = (a, e) => (en ? e : a);
const { data } = JSON.parse(readFileSync(from));
const of = (key) => data.processes.find((one) => one.key === key);
const named = (key) => { const titles = new Map(of(key).steps.map((s) => [s.key, en ? s.title.text : s.title.text_ar])); return (step) => (step === '*' ? say('الحالة كلها', 'The whole case') : titles.get(step)); };
const between = (name, a, b) => (a === '*' ? name(a) : say(`من ${name(a)} إلى ${name(b)}`, `${name(a)} to ${name(b)}`));
const version = (key, definition, over) => {
    const name = named(key), said = {};
    const put = (label, lines) => { if (lines?.length) said[label] = lines; };
    put('steps', definition.steps?.map(name)); put('begins_with', definition.starts?.map(name)); put('ends_with', definition.ends?.map((some) => some.map(name).join(' + ')));
    put('may_be_left_out', definition.optional?.map(name));
    put('agreed_times', definition.agreed?.map((one) => `${between(name, one.from, one.to)}: ${say(`خلال ${one.hours} ساعة`, `within ${one.hours} hours`)}${one.in === 'working_hours' ? say(' من أيام العمل', ' on working days') : ''}`));
    put('waiting_or_work', Object.entries(definition.is ?? {}).map(([way, is]) => `${between(name, ...way.split('>'))}: ${is === 'wait' ? say('انتظار', 'waiting') : say('عمل', 'work')}`));
    put('teams', Object.entries(definition.teams ?? {}).map(([team, n]) => say(`${team}: ${n} أشخاص`, `${team}: ${n} people`)));
    if (definition.fixed) put('costs_a_month', [`${definition.fixed.amount} ${definition.fixed.currency}`]);
    return { id: 3, version: 2, state: 'approved', name: null, definition, why: say('وعدنا العملاء بأن يصلهم الطلب خلال خمسة أيام.', 'We promised customers their order within five days.'), approval_id: null, said: Object.entries(said).map(([label, lines]) => ({ label, lines })),
        proposed_by: say('سارة العتيبي', 'Sara Otaibi'), proposed_at: '2026-10-02T08:00:00Z', approved_by: say('خالد الحربي', 'Khalid Harbi'), approved_at: '2026-10-05T08:00:00Z', ended_at: null, ...over };
};
const waits = { id: 9, version: 3, state: 'proposed', approval_id: 4, approved_by: null, approved_at: null, proposed_at: '2026-12-27T08:00:00Z' };
const cash = { agreed: [{ from: '*', to: '*', hours: '120', in: 'hours' }, { from: 'confirmed', to: 'shipped', hours: '24', in: 'working_hours' }, { from: 'shipped', to: 'delivered', hours: '72', in: 'hours' }], is: { 'ordered>confirmed': 'wait', 'confirmed>paid': 'wait', 'invoiced>shipped': 'work', 'shipped>delivered': 'wait' }, optional: ['returned', 'cancelled'], teams: { [say('التجهيز', 'Packing')]: 7, [say('خدمة العملاء', 'Customer care')]: 5 }, fixed: { amount: '1850.000', currency: 'KWD' } };
of('order_to_cash').stands = version('order_to_cash', cash);
of('order_to_cash').before = [version('order_to_cash', { ...cash, agreed: [{ from: '*', to: '*', hours: '168', in: 'hours' }], is: {}, teams: {} }, { id: 2, version: 1, state: 'ended', approved_at: '2026-03-01T08:00:00Z', why: say('أول ما اتُّفق عليه.', 'The first agreement.') })];
const door = of('fulfilment').steps.map(({ key }) => key);
of('fulfilment').stands = version('fulfilment', { agreed: [{ from: '*', to: '*', hours: '48', in: 'hours' }], is: {}, optional: [], teams: {} }, { id: 5, version: 1 });
of('fulfilment').waits = version('fulfilment', { agreed: [{ from: '*', to: '*', hours: '36', in: 'hours' }, { from: door[0], to: door[2], hours: '6', in: 'working_hours' }], is: { [`${door[0]}>${door[1]}`]: 'work' }, optional: [door.at(-1)], teams: {} }, { ...waits, version: 2, why: say('شركة الشحن الجديدة تستلم مرتين في اليوم.', 'The new carrier collects twice a day.') });
of('procure_to_pay').waits = version('procure_to_pay', { agreed: [{ from: '*', to: '*', hours: '240', in: 'working_hours' }], is: {}, optional: [], teams: { [say('المشتريات', 'Buying')]: 6 } }, { ...waits, id: 11, version: 1, why: say('يطلب الموردون موعداً ثابتاً للسداد.', 'Suppliers ask for a fixed day of payment.') });
of('import_to_stock').stands = version('import_to_stock', { agreed: [], is: {}, optional: [], teams: {} }, { id: 12, version: 1, why: say('هذه خطوات كل شحنة.', 'These are the steps of every shipment.') });
const back = of('told:returning').steps.map(({ key }) => key);
of('told:returning').stands = version('told:returning', { steps: back, starts: [back[0]], ends: [[back.at(-2)]], exits: [], optional: [back[1]], repeats: [], loose: [], fails: [back.at(-1)], agreed: [{ from: back[0], to: back[2], hours: '36.5', in: 'hours' }], is: { [`${back[0]}>${back[1]}`]: 'wait' }, teams: {} }, { id: 14, version: 1 });
const target = (over) => ({ id: 1, process: 'order_to_cash', measure: 'hours', version: 1, state: 'approved', value: '96', currency: null, says: say('96 ساعة على الأكثر', 'At most 96 hours'), was: say('131 ساعة', '131 hours'), was_from: '2026-07-04', was_to: '2026-10-02', owner: say('ليان الشمري', 'Layan Shammari'), from_day: '2026-10-02', until_day: '2027-03-31', why: say('أكثر الشكاوى عن التأخر.', 'Most complaints are about delay.'), proposed_by: say('سارة العتيبي', 'Sara Otaibi'), approved_by: say('خالد الحربي', 'Khalid Harbi'), approval_id: null, exceptions: [], ...over });
data.targets = [
    target({ exceptions: [{ id: 1, from_day: '2026-11-20', until_day: '2026-12-10', why: say('تخفيضات نهاية العام.', 'The sales at the end of the year.'), is_over: false }] }),
    target({ id: 2, measure: 'in_time', value: '95', says: say('95% على الأقل', 'At least 95%'), was: say('88%', '88%'), until_day: null }),
    target({ id: 3, measure: 'cost_each', says: say('2.500 KWD على الأكثر', 'At most 2.500 KWD'), was: null, state: 'ended' }),
    target({ id: 4, process: 'import_to_stock', state: 'proposed', says: say('480 ساعة على الأكثر', 'At most 480 hours'), was: say('610 ساعة', '610 hours'), why: say('التأخير في الجمارك صار أقصر.', 'Customs take less time now.'), approved_by: null, approval_id: 6 }),
];
const thought = (over) => ({ id: 1, process: { key: 'order_to_cash', name: of('order_to_cash').name }, state: 'open', thought: say('استلام شركة الشحن في المساء يؤخر الطلبات يوماً كاملاً.', 'The carrier collects in the evening and orders lose a whole day.'), test: say('استلام في العاشرة صباحاً لأسبوعين في الرياض.', 'Two weeks of a collection at ten in the morning in Riyadh.'), result: null, tested_on: null, evidence: [], said_by: say('ليان الشمري', 'Layan Shammari'), said_at: '2026-12-10T08:00:00Z', decided_by: null, lock_version: 2, ...over });
data.closed = 1;
const thoughts = [
    thought({ evidence: [{ side: 'for', said: say('ما يُجهّز قبل الظهر يخرج في اليوم التالي.', 'What is packed before noon leaves the next day.'), by: say('سارة العتيبي', 'Sara Otaibi'), at: '2026-12-12T08:00:00Z' }, { side: 'for', said: say('جدة تستلم صباحاً وهي أسرع.', 'Jeddah collects in the morning and is faster.'), by: null, at: '2026-12-14T08:00:00Z' }, { side: 'against', said: say('أيام الجمعة بطيئة أيضاً.', 'Fridays are slow as well.'), by: say('خالد الحربي', 'Khalid Harbi'), at: '2026-12-15T08:00:00Z' }] }),
    thought({ id: 2, thought: say('عدد المجهّزين قليل بعد العيد.', 'Too few people pack after the holidays.') }),
    thought({ id: 3, state: 'refuted', thought: say('الدفع عند الاستلام أبطأ.', 'Paying at the door is slower.'), result: say('لا فرق خلال شهر.', 'No difference over a month.'), tested_on: '2026-11-30', decided_by: say('خالد الحربي', 'Khalid Harbi') }),
];
writeFileSync(`${dir}/po-agreed.json`, JSON.stringify({ data }));
writeFileSync(`${dir}/po-thoughts.json`, JSON.stringify({ data: thoughts }));
console.log(`/operations/agreements=${dir}/po-agreed.json,/operations/hypotheses=${dir}/po-thoughts.json`);

// Experiments, themes: answers by hand, for the invented world holds none. `node ex.mjs DIR` prints what SHOT_GIVE takes.
import { writeFileSync } from 'node:fs';
const dir = process.argv[2];
const one = (id, over) => ({
    id, title: `تجربة ${id}`, question: 'هل يزيد عرض الشحن المجاني من عدد من يشترون؟', expected: 'يشتري من شاهد العرض أكثر بواحد من كل مئة على الأقل.', changed: 'إعلان يذكر الشحن المجاني بدل الإعلان المعتاد.', place: 'الرياض، حساب المتجر الأول', language: 'ar',
    starts_on: '2026-10-01', ends_on: '2026-10-28', planned_until: '2026-10-28', control: 'chance', control_how: 'قسمت المنصة الناس بالمصادفة قبل أول يوم.', left_out_percent: 20, measure: 'bought',
    state: 'read', groups: null, measured: null, result: null, verdict: null, conclusion: null, limits: null,
    written_by: 'سارة العتيبي', read_by: null, read_at: null, created_at: '2026-09-20T08:00:00Z', lock_version: 2, ...over,
});
const read = (id, title, [people, results], [others, theirs], measured, more) => one(id, {
    title, groups: [{ key: 'shown', name: 'من شاهدوا', people, results }, ...(others ? [{ key: 'left_out', name: 'من لم يشاهدوا', people: others, results: theirs }] : [])],
    measured, result: 'randomised', read_by: 'خالد الحربي', read_at: '2026-11-03T09:00:00Z',
    conclusion: 'نبقي ذكر الشحن في إعلانات الشتاء.', limits: 'موسم واحد، والرياض وحدها.', ...more,
});
const gauge = (a, b, d, from, to, lift, extra, more) => ({ rate_shown: a, rate_left_out: b, difference: d, from, to, lift, extra, draw_held: true, why_observed: null, ...more });
const all = {
    1: one(1, { title: 'صور المنتج على خلفية بيضاء', state: 'running', starts_on: '2026-12-14', ends_on: '2027-01-11', planned_until: '2027-01-11', question: 'هل تجذب الصور البسيطة زيارات أكثر؟', measure: 'visited' }),
    2: one(2, { title: 'رسالة تذكير بالسلة', state: 'ended', starts_on: '2026-11-20', ends_on: '2026-12-18', planned_until: '2026-12-25', question: 'هل يعود من ترك سلته إذا ذكّرناه بعد ساعة؟' }),
    3: read(3, 'ذكر الشحن المجاني في الإعلان', [40210, 1286], [10044, 251], gauge('3.20', '2.50', '0.70', '0.35', '1.05', '28.00', '281.4'), { verdict: 'more', decision: { id: 7, state: 'closed', link: '/strategy/decisions/7?entity=1', lessons: [{ id: 1, text: 'ذكر الشحن في السطر الأول ينفع، وتخفيض السعر معه لا يزيد شيئاً.', language: 'ar', state: 'kept' }] } }),
    4: read(4, 'فيديو قصير بدل الصورة', [18400, 368], [17900, 430], gauge('2.00', '2.40', '-0.40', '-0.70', '-0.10', '-16.67', '-73.6', { why_observed: null }), { verdict: 'less', result: 'observed', control: 'chosen', left_out_percent: null, ends_on: '2026-09-20', starts_on: '2026-09-01', planned_until: '2026-09-28' }),
    5: read(5, 'لون الزر في صفحة الدفع', [9100, 273], [9050, 262], gauge('3.00', '2.90', '0.10', '-0.40', '0.60', '3.45', '9.1'), { verdict: 'no_difference' }),
    6: read(6, 'إعلان بلغتين', [90, 6], [80, 4], gauge('6.67', '5.00', '1.67', '-5.36', '8.70', '33.40', '1.5'), { verdict: 'too_little' }),
    7: read(7, 'حملة بداية الموسم', [22000, 640], [], null, { verdict: 'not_compared', result: 'observed', control: 'none', control_how: null, left_out_percent: null }),
    8: one(8, { title: 'توصيل في اليوم نفسه', state: 'drafted', starts_on: null, ends_on: null, planned_until: null, control_how: null }),
    9: one(9, { title: 'هدية مع أول طلب', state: 'drafted', starts_on: '2026-12-29', ends_on: '2027-01-26', planned_until: null }),
};
const given = [];
const put = (name, end, body) => { writeFileSync(`${dir}/${name}.json`, JSON.stringify(body)); given.push(`${end}=${dir}/${name}.json`); };
for (const its of Object.values(all)) put(`ex-${its.id}`, `/experiments/${its.id}`, { data: { decision: null, ...its } });
const rows = Object.values(all).map(({ decision, ...its }) => its);
put('ex-all', '/experiments', { data: rows, meta: { total: rows.length, current_page: 1, last_page: 1, per_page: 25 } });
given.push(`/creative-themes=${dir}/themes.json`);
console.log(given.join(','));
// The themes: a text once for each form and account, as a platform tells them.
const forms = [
    ['شحن مجاني لكل طلب فوق مئة', 'متجر الرياض', ['image', 'image', 'video'], 'الشحن'], ['شحن مجاني لكل طلب فوق مئة', 'متجر جدة', ['image'], 'الشحن'],
    ['هدية مع أول طلب', 'متجر الرياض', ['video', 'carousel'], 'الهدية'], ['وصل الجديد لهذا الموسم', 'متجر الرياض', ['image', 'video', 'video', 'collection'], null],
    ['وصل الجديد لهذا الموسم', 'متجر جدة', ['image'], null], ['خصم نهاية الأسبوع', 'متجر جدة', ['image', 'words'], 'السعر'], [null, 'متجر جدة', [null], null],
];
let count = 0;
const creatives = forms.flatMap(([headline, account, its, theme]) => its.map((format) => ({ source: account === 'متجر جدة' ? 4 : 3, account, key: `k${count += 1}`, headline, format, theme })));
writeFileSync(`${dir}/themes.json`, JSON.stringify({ data: creatives, themes: ['الشحن', 'الهدية', 'السعر'], meta: { total: creatives.length, current_page: 1, last_page: 1, per_page: 25 } }));

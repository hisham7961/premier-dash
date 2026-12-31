// states of one procedure: flow | kept | due | draft | flowdraft | waits | first | then | withheld | none | rule | paper | long | read | slow | broken | choices
const s = (en, ar) => ({ key: 'x', text: en, text_ar: ar });
const HOW = { as_written: s('As written', 'كما هو مكتوب'), skipped: s('A step was left out', 'تُركت خطوة'), other_order: s('In another order', 'بترتيب آخر'), still_open: s('Not finished yet', 'لم تنتهِ بعد') };
const flow = (v) => ({ from: '2026-10-03', to: '2026-12-31', is_known: true, cases: 64, is_all: true, before: 3, counts: [['as_written', 41], ['skipped', 17], ['other_order', 2], ['still_open', 4]].map(([key, count]) => ({ key, title: HOW[key], count })),
  steps: [{ activity: 'match_bank', how: 'skipped', title: HOW.skipped, count: 17 }, { activity: 'open_payout', how: 'other_order', title: HOW.other_order, count: 2 }], otherwise: Array.from({ length: 9 }, (_, i) => ({ key: `PO-10${40 + i}`, began: `2026-12-${10 + i}`, version: 1, how: i % 4 === 3 ? 'other_order' : 'skipped', title: HOW[i % 4 === 3 ? 'other_order' : 'skipped'], steps: [i % 4 === 3 ? 'open_payout' : 'match_bank'], link: i % 2 ? '/enterprise/treasury' : null })), not_measured: [v.steps[2].text] });
export const answers = (state) => {
  if (state === 'broken') return [[/\/procedures\//, { message: 'The server is not there.' }, 500]];
  if (state === 'slow') return [[/\/procedures\//, 'never']];
  if (state === 'refused') return [[/\/procedures\/choices/, (u, a) => a], [/\/procedures$/, { message: 'x', errors: { because: ['Say why.'], title: ['There is one of this name.'] } }, 422]];
  return [[/procedures\/\d+(\?|$)/, (u, a) => {
    if (!a?.data) return a;
    const p = a.data, v = p.versions[0], on = u.searchParams.get('on_day');
    const older = { ...v, id: 80, version: 1, standing: 'replaced', standing_title: s('No longer in force', 'لم تعد سارية'), from: '2025-03-01', to: '2026-06-14', review_on: '2026-03-01', because: 'The first one.', steps: v.steps.slice(0, 2), text: 'Look at the payout.\nLook at the bank.' };
    const next = (standing, title) => ({ ...v, id: 90, version: 3, standing, standing_title: title, because: 'The bank books a day late, and the second step was left out for it.', from: null, to: null, decided_by: null, review_on: null, title: v.title, summary: 'A payout is checked on the day after.', steps: [v.steps[0], { text: 'Wait for the day the bank books it.', is_must: false, activity: null }, { ...v.steps[1], is_must: false }], text: 'The bank books at noon.\nAsk the treasurer where a movement is missing.' });
    const two = () => { v.version = 2; v.from = '2026-06-15'; v.review_on = '2027-06-15'; v.steps.forEach((x, i) => { x.activity = ['open_payout', 'match_bank', null][i]; }); p.versions.push(older); if (on && on < '2026-06-15') p.holds = on < '2025-03-01' ? null : 80; };
    if (['flow', 'kept', 'due', 'flowdraft', 'draft', 'waits', 'then', 'read', 'choices'].includes(state)) two();
    if (['flow', 'flowdraft', 'read', 'choices'].includes(state)) p.followed = flow(v);
    if (state === 'kept') { p.followed = flow(v); p.followed.counts = p.followed.counts.map((x) => ({ ...x, count: x.key === 'as_written' ? 64 : 0 })); p.followed.steps = []; p.followed.otherwise = []; p.followed.not_measured = []; }
    if (state === 'due') { v.is_due = true; v.review_on = '2026-12-20'; }
    if (['draft', 'flowdraft'].includes(state)) p.versions.unshift(next('draft', s('Draft', 'مسودة')));
    if (state === 'waits') { p.versions.unshift(next('waiting', s('Waiting for approval', 'بانتظار الموافقة'))); p.needs_then = []; }
    if (state === 'then') { p.on_day = '2025-09-01'; p.holds = 80; }
    if (state === 'withheld') { p.on_day = '2025-09-01'; p.holds = null; p.is_withheld = true; }
    if (state === 'none') { v.standing = 'replaced'; v.standing_title = older.standing_title; v.from = '2026-01-01'; v.to = '2026-11-30'; p.holds = null; }
    if (state === 'rule') { v.steps = []; v.summary = null; v.text = 'A return is counted on the day the warehouse takes it, and never later than 7 days after the parcel came back.'; p.kind_title = s('Rule', 'قاعدة'); }
    if (state === 'paper') { v.steps = []; v.text = null; v.summary = 'What we ask of a carrier before it takes the first parcel.'; v.paper = { id: 1, title: 'Terms for carriers, signed copy', link: '/legal/documents/1' }; v.paper_has_words = false; v.paper_says_otherwise = true; }
    if (state === 'long') { v.steps = [...v.steps, ...v.steps, ...v.steps, ...v.steps].map((x, i) => ({ ...x, text: i % 3 === 1 ? `${x.text} Then write down the hour and who was told, so that the next one knows where it stands and need not ask again.` : x.text, is_must: i % 5 !== 4 })); v.summary = 'Money that was paid out is money that arrived, or somebody knows why not.'; v.text = 'The payout is what the marketplace says it paid.\n\nThe movement is what the bank says arrived. Between the two lie fees that the marketplace takes before it pays, and days on which no bank books anything.'; }
    if (state === 'read') p.may_keep = false;
    return a;
  }]];
};

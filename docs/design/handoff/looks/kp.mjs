// states of one plan: tried | failed | decide | due | draft | first | waits | over | long | read | plans: calm | nothing | broken | slow
const s = (en, ar) => ({ key: 'x', text: en, text_ar: ar });
const OUT = { held: s('It held', 'صمدت'), partly: s('It held in part', 'صمدت جزئياً'), not_held: s('It did not hold', 'لم تصمد') };
const KIND = { tabletop: s('Talked through at a table', 'نوقشت على الطاولة'), whole: s('All of it was tried', 'جُرِّبت كاملة'), for_real: s('It really happened', 'حدثت فعلاً') };
const trial = (id, outcome, over = {}) => ({ id, version: 1, on_day: '2026-11-14', kind: 'whole', kind_title: KIND.whole, outcome, outcome_title: OUT[outcome], played: 'The card was switched off at ten in the morning.', found: 'The courier had to be called twice before he took cash.', follows: 'Write the second number of the courier on the wall.', took_minutes: 190, papers: [], recorded_by: 'Example head of connections', decision: null, decided_by: null, may_decide: false, ...over });
export const answers = (state) => {
  if (state === 'broken') return [[/continuity\/(plans|things)/, { message: 'The server is not there.' }, 500]];
  if (state === 'slow') return [[/continuity\/(plans|things)/, 'never']];
  if (state === 'nothing') return [[/continuity\/plans(\?|$)/, { data: [], meta: { may_keep: true } }]];
  if (state === 'things-none') return [[/continuity\/things/, { data: { things: [], ties: [] }, meta: { may_keep: true, may_open_a_risk: true } }]];
  if (state === 'things-asked') return [[/continuity\/things/, (u, a) => { a.data.things.slice(0, 5).forEach((t, i) => { if (i < 2) t.state = 'proposed'; }); return a; }]];
  if (state === 'things-first') return [[/continuity\/things/, (u, a) => { a.data.things = a.data.things.slice(0, 4); a.data.things.forEach((t) => { t.state = 'proposed'; t.bears_minutes = null; t.weight = null; t.weight_title = null; t.plan = null; }); return a; }]];
  if (state === 'things-read') return [[/continuity\/things/, (u, a) => { a.meta = { may_keep: false, may_open_a_risk: false }; return a; }]];
  if (state === 'plans-read') return [[/continuity\/plans(\?|$)/, (u, a) => { a.meta = { may_keep: false }; return a; }]];
  if (state === 'plans-calm') return [[/continuity\/plans(\?|$)/, (u, a) => { a.data = a.data.filter((p) => p.version); a.data.forEach((p, i) => { p.state = 'tried'; p.is_tried = true; p.state_title = s('Tried', 'مُجرَّبة'); p.last_tried = '2026-11-14'; p.last_outcome = OUT[i ? 'held' : 'partly']; p.back_within_minutes = 60 * (i + 1); p.loses_at_most_minutes = 60; }); return a; }]];
  return [[/continuity\/plans\/\d+(\?|$)/, (u, a) => {
    const p = a.data, v = p.versions[0];
    const next = (standing, title) => ({ ...v, id: 90, version: 2, standing, standing_title: title, because: 'The courier asked for a second number.', back_within_minutes: 120, from: null, decided_by: null, review_on: null, says: 'Cash first, and the provider is called at once.', steps: [v.steps[2], { ...v.steps[0], within_minutes: 10 }, { text: 'Put a notice on the page of the shop.', who: 'Shop lead', within_minutes: 20 }] });
    if (state === 'tried') { p.exercises = [trial(1, 'held'), trial(2, 'partly', { kind: 'tabletop', kind_title: KIND.tabletop, took_minutes: null, on_day: '2026-08-02', decision: 'We try it whole in the autumn.', decided_by: 'Owner' })]; p.is_tried = true; p.state = 'tried'; p.state_title = s('Tried', 'مُجرَّبة'); }
    if (state === 'failed') { p.exercises = [trial(1, 'not_held', { took_minutes: 700 })]; p.is_tried = true; p.state = 'tried'; }
    if (state === 'decide') { p.exercises = [trial(1, 'partly', { may_decide: true })]; p.is_tried = true; }
    if (state === 'due') { p.is_due = true; p.is_tried = true; p.exercises = [trial(1, 'held')]; v.review_on = '2026-12-20'; p.state = 'due'; p.state_title = s('Due for review', 'حان موعد مراجعتها'); }
    if (state === 'draft') p.versions.unshift(next('draft', s('Draft', 'مسودة')));
    if (state === 'waits') { p.versions.unshift(next('waiting', s('Waiting', 'بانتظار الموافقة'))); p.waits = true; }
    if (state === 'first') { v.standing = 'draft'; v.from = null; v.back_within_minutes = null; }
    if (state === 'over') { p.is_over = true; p.ended_by = 'Owner'; p.ended_why = 'The card is taken by two gateways now.'; v.standing = 'replaced'; v.standing_title = s('Replaced', 'مستبدلة'); p.state_title = s('Ended', 'منتهية'); }
    if (state === 'long') { v.steps = [...v.steps, ...v.steps.map((x, i) => ({ ...x, text: `${x.text} Then write down the hour and who was told, so that the next one knows.`, within_minutes: [15, 180, 400][i] })), { text: 'Say in the evening what is known.', who: null, within_minutes: null }]; v.papers = [{ id: 1, title: 'Agreement with the gateway', link: '/legal/documents/1' }, { id: 2, title: null, link: null }]; }
    if (state === 'read') p.may_keep = false;
    return a;
  }]];
};

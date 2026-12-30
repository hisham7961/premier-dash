/* One matter of the alerts and the weights of the scores, as a person reads and works on them. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { enterpriseCenter } from '../../../testing/enterprise.mjs';
import { plain } from '../../../testing/enterpriseViews.mjs';

const said = (text) => ({ key: 'enterprise_tower.x', text, text_ar: `ع ${text}` });
const at = '/enterprise/companies/7/tower/alerts/guard.incident-3';
const nothing = { take: false, put_off: false, wake: false, close: false, closed_where: null };
const seen = (key, from, over = {}) => ({ key, from: said(from), title: said(`${from} says so`), says: null, severity: 'high', severity_said: said('High'), state: 'new', state_said: said('New'), since: '2026-05-10', due: null, as_of: '2026-05-15T06:00:00Z', until: null, worth: null, who: null, link: null, ...over });
const alert = (over = {}) => ({ data: {
    key: 'guard.incident:3', company: { id: 7, name: 'Example Trading', name_ar: 'شركة المثال' }, title: said('The invented fall'), says: said('It fell twice.'), severity: 'critical', severity_said: said('Critical'), state: 'new', state_said: said('New'),
    since: '2026-05-10', due: null, worth: { state: 'ok', value: '120.000', currency: 'KWD', unit: 'money', decimals: 3 }, sure: said('Sure'), who: null, link: null, areas: [said('Money')], told: [seen('guard.incident:3', 'The guardians'), seen('case:9', 'The money')],
    rank: { version: 2, first: true, why: [said('It is due in two days.')], names: { effect: said('What it costs'), effort: said('How little work it is') }, score: { model: 'tower.priority', model_version: 2, value: '71', coverage: '90', why_none: null, blockers: [], parts: [{ key: 'effect', weight: '3', value: '80', contribution: '60', missing: null }, { key: 'effort', weight: '1', value: null, contribution: null, missing: said('Nobody said how much work it is.') }] } },
    may: nothing, verdicts: [], last_day: '2026-08-13', ...over,
} });
const open = (path, answers, as = {}) => openPage(`/enterprise/${path}${path.includes('?') ? '&' : '?'}entity=7`, { answers: { '/enterprise/center': enterpriseCenter(), ...answers }, ...as });
const read = (page) => plain(page.text());
const has = (page, some) => { for (const one of some) assert.ok(read(page).includes(one), one); };
const hasNot = (page, some) => { for (const one of some) assert.ok(!read(page).includes(one), one); };

test('all who saw it stand under one title, with why it is first and what is not known of it', async () => {
    const page = await open('tower/alerts/guard.incident-3', { [at]: alert() });
    has(page, ['The invented fall', 'It fell twice.', 'Critical', '120', 'Nobody yet', 'The guardians', 'The money', 'As of', 'It stands before everything else', 'It is due in two days.', '71', 'What it costs', 'Nobody said how much work it is.'].map((one) => (one === 'It stands before everything else' ? 'so it stands before everything else' : one)));
    hasNot(page, ['Put off', 'I look after it', 'Bring it back']);
    page.close();
});

test('it is put off with a day and a reason, and what is critical is said to stay in sight', async () => {
    const sent = [];
    const page = await open('tower/alerts/guard.incident-3', { [at]: alert({ may: { ...nothing, put_off: true } }), [`POST ${at}/put-off`]: ({ body }) => { sent.push(body); return alert({ state: 'put_off', state_said: said('Put off'), may: { ...nothing, wake: true } }); } });
    await page.click('Put off');
    has(page, ['A matter that is critical stays in sight while it is put off.', 'At the latest on']);
    await page.fill('Until', '2026-05-20');
    await page.fill('Why', 'The bank answers on Monday');
    await page.click('Put off');
    page.close();
    assert.deepEqual(sent, [{ until: '2026-05-20', why: 'The bank answers on Monday' }]);
});

test('closed it is gone, and the way leads back to the others', async () => {
    const sent = [];
    const page = await open('tower/alerts/guard.incident-3', { [at]: alert({ may: { ...nothing, close: true }, verdicts: [{ key: 'false_alarm', said: said('False alarm') }] }), [`POST ${at}/close`]: ({ body }) => { sent.push(body); return { data: null }; } });
    await page.click('Close it');
    await page.fill('What was it?', 'false_alarm');
    await page.fill('Why', 'It was a holiday');
    await page.click('Close it');
    has(page, ['It no longer wants a hand.', 'All that wants a hand']);
    page.close();
    assert.deepEqual(sent, [{ verdict: 'false_alarm', why: 'It was a holiday' }]);
});

test('what is kept elsewhere is said to end there', async () => {
    const page = await open('tower/alerts/guard.incident-3', { [at]: alert({ may: { ...nothing, closed_where: '/enterprise/treasury?entity=7' } }) });
    has(page, ['It ends where it is kept']);
    assert.equal(page.all('a').filter((link) => link.text().trim() === 'Open where it stands').length, 1, 'The way there is the act, once.');
    page.close();
});

const models = '/strategy/companies/7/score-models';
const model = (over = {}) => ({ key: 'tower.priority', name: 'How soon it matters', name_ar: 'الأولوية', version: 2, least_coverage: '50', parts: [{ key: 'effect', name: 'What it costs', name_ar: 'الأثر', weight: '3' }, { key: 'effort', name: 'Little work', name_ar: 'الجهد', weight: '1' }], history: [{ version: 2, weights: {}, least_coverage: '50', because: 'Money first', by: 'First Person', since: '2026-05-01T00:00:00Z' }], proposal: null, ...over });

test('weights are read with their history, and only those of the tower stand there', async () => {
    const page = await open('tower/weights', { [models]: { data: [model(), model({ key: 'growth.markets', name: 'Another score' })] } });
    has(page, ['How soon it matters', 'What it costs: 3', 'Version 2', '50%', 'Money first', 'First Person']);
    hasNot(page, ['Another score']);
    page.close();
});

test('the kinds of company are weighed under each other out of the same areas, each with a way to propose others', async () => {
    const part = (key, weight) => ({ key, name: `Area ${key}`, name_ar: `قسم ${key}`, weight });
    const kind = (key, name, ...parts) => model({ key: `tower.health.${key}`, name, version: 1, history: [], parts });
    const page = await open('tower/weights', { [models]: { data: [kind('holding', 'A holding', part('money', '3'), part('law', '2')), kind('goods', 'It sells goods', part('money', '3'), part('law', '1'), part('shop', '4')), model()] } });

    has(page, ['Health of a company, by its kind', 'A holding', 'It sells goods', 'Area shop', 'How soon it matters']);
    assert.equal(read(page).split('A score is told when at least 50%').length - 1, 2, 'what the kinds say alike is said once for them, and once for the other score');
    assert.equal(read(page).split('Propose other weights').length - 1, 3);
    page.close();
});

test('a matter that one alone tells is not told twice on its page', async () => {
    const own = seen('guard.incident:3', 'The guardians', { title: said('The invented fall'), says: said('It fell twice.') });
    const page = await open('tower/alerts/guard.incident-3', { [at]: alert({ told: [own] }) });

    assert.equal(read(page).split('It fell twice.').length - 1, 1);
    has(page, ['The guardians']);
    page.close();
});

test('other weights are proposed with why, and one that waits is not proposed over', async () => {
    const sent = [];
    const answers = { [models]: { data: [model()] }, [`POST ${models}/tower.priority/proposals`]: ({ body }) => { sent.push(body); return { data: {} }; } };
    const page = await open('tower/weights', answers);
    await page.click('Propose other weights');
    await page.fill('Little work', '2');
    await page.fill('Why', 'Quick wins first');
    await page.click('Propose other weights');
    page.close();
    assert.deepEqual(sent, [{ weights: { effect: '3', effort: '2' }, least_coverage: '50', because: 'Quick wins first' }]);

    const waits = await open('tower/weights', { [models]: { data: [model({ proposal: { approval_id: 12, by: 'Second Person' } })] } });
    has(waits, ['Second Person proposed other weights.']);
    assert.ok(waits.all('a').some((link) => link.props.href === '/strategy/decisions/requests/12?entity=7'), 'It opens where whoever reads this page may read it.');
    hasNot(waits, ['Propose other weights']);
    waits.close();
});

test('a request is read and answered by whoever is asked, at the address of its company', async () => {
    const where = '/enterprise/companies/7/tower/requests/12';
    const line = { id: 12, operation_label: { en: 'An improvement', ar: 'تحسين' }, status: 'pending', summary: [{ kind: 'words', label: { en: 'What', ar: 'ما هو' }, en: 'Help desk seats', ar: 'مقاعد' }], request_note: 'Nobody uses them', requested_by: 'First Person', requested_at: '2026-05-10T08:00:00Z', may_decide: true, is_mine: false };
    const request = (over = {}) => ({ waiting: over.status === 'approved' ? [] : [line], data: {
        id: 12, operation: 'enterprise.improvement', operation_label: 'An improvement', status: 'pending', summary: line.summary, request_note: 'Nobody uses them', payload_digest: 'd'.repeat(64),
        requested_by: 'First Person', requested_at: '2026-05-10T08:00:00Z', may_decide: true, is_mine: false, may_take_back: false, events: [], payload: {}, why_not_yours: null, ...over,
    } });
    const sent = [];
    let status = 'pending';
    const page = await open('tower/requests/12', { [where]: () => request({ status, may_decide: status === 'pending' }), [`POST ${where}/approval`]: ({ body }) => { sent.push(body); status = 'approved'; return request({ status }); } });
    has(page, ['An improvement', 'Nobody uses them', 'Nothing has changed yet.']);
    await page.click('Read and decide: An improvement');
    await page.click('Approve');
    has(page, ['It no longer waits.', 'All that waits']);
    page.close();
    assert.equal(sent[0].seen_digest, 'd'.repeat(64));
});

/* The memory of an office on the screen: what is told of an item and what is not, which acts are offered, and what each of them sends. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { besideWhatDisagrees } from '../../../lib/workforce/memory.js';
import { openPage } from '../../../testing/openPage.mjs';
import { holderOf } from '../../../testing/workforce.mjs';
import { COMMON, ITEMS, MEMORY_PAGES, item, listOf, memoryAnswers, shownItem, wishes } from '../../../testing/workforceMemory.mjs';

const K = '/workforce/offices/21/knowledge';
const open = (path, answers = {}, { locale = 'en', offices = {} } = {}) => openPage(path, {
    locale, answers: { '/auth/me': holderOf([...MEMORY_PAGES, 'strategy.plan'], { locale }), ...memoryAnswers(offices), ...answers },
});
const sent = (page) => page.asked.filter(({ method, path }) => method !== 'GET' && path.startsWith('/workforce/')).map(({ method, path, body }) => [method, path, body]);
const asked = (page, path) => page.asked.filter((one) => one.path === path).map(({ query }) => Object.fromEntries([...query].filter(([name]) => name !== 'companies[]')));
const buttons = (page) => page.all('button').map((piece) => (piece.props['aria-label'] ?? piece.text()).replace(/[\u2060\u2066-\u2069]/g, '').trim());
const refusal = (status, body) => () => new Response(JSON.stringify(body), { status });

test('the list says of each item whose it is, what it rests on and that it is out of date', async () => {
    const page = await open('/workforce/memory');
    const said = page.text();
    for (const line of [/\d+\s*in use/, /12\s*Company/, /1 waits for approval/, /Department Purchasing/, /Summer buying plan/, /Its source says something else now/, /Under legal hold/, /The text rests on a record that is gone or not open to you/, /Text not open to you/]) assert.match(said, line);
    page.close();
});

test('choosing a layer and which of them are shown asks the server for these alone', async () => {
    const page = await open('/workforce/memory');
    await page.fire(page.all('button').find((piece) => /^\d+\s*Employees/.test(piece.text())), 'click');
    await page.click('Waiting');
    assert.deepEqual(asked(page, K).at(-1), { layer: 'employee', view: 'waiting' });
    page.close();
});

test('nothing yet and nothing found are two different things, and the second leads out', async () => {
    const none = await open('/workforce/memory', { [K]: listOf([]) });
    assert.match(none.text(), /Nothing is remembered yet/);
    none.close();

    const page = await open('/workforce/memory?kind=fact', { [K]: listOf([]) });
    assert.match(page.text(), /Nothing fits what is chosen/);
    await page.click('Show all');
    assert.deepEqual(asked(page, K).at(-1), {});
    page.close();
});

test('an office that remembers nothing says it once whichever of them is chosen, and what is kept elsewhere stays in reach', async () => {
    const none = { counts: { holds: { company: 0, work: 0, employee: 0 }, waiting: { company: 0, work: 0, employee: 0 } } };
    const page = await open('/workforce/memory?stand=waiting', { [K]: listOf([], none) });
    assert.match(page.text(), /Nothing waits for approval/);
    assert.match(page.text(), /My preferences[\s\S]*Common knowledge/);
    assert.doesNotMatch(page.text(), /Find by words|Every kind/, 'nothing to search');
    await page.click('In use');
    assert.match(page.text(), /Nothing is remembered yet/);
    page.close();
});

test('the log counts looks within one minute, and names all it told behind how many more they are', async () => {
    const line = (id, at) => ({ id, at, purpose: 'search', about: null, by: { name: 'Sara' }, through: null, items: ['Shelves', 'Discounts', 'Summer', 'Freight', 'Counting'].map((about, n) => ({ kind: 'knowledge', id: n + 1, about })) });
    const page = await open('/workforce/memory?part=reads', { [`${K}/reads`]: { data: [line(3, '2026-12-01T08:10:40+00:00'), line(2, '2026-12-01T08:10:05+00:00')], meta: { total: 2, current_page: 1, last_page: 1, per_page: 25 } } });
    assert.match(page.text(), /Sara, 2 times(?! since)/);
    for (const name of [/Shelves/, /Counting/, /and 2 more/]) assert.match(page.text(), name);
    await page.click('and 2 more');
    assert.doesNotMatch(page.text(), /and 2 more/);
    page.close();
});

test('a list that could not be checked whole says so', async () => {
    const page = await open('/workforce/memory?stand=outdated', { [K]: listOf(ITEMS, { is_whole: false }) });
    assert.match(page.text(), /Only the newest 500 were checked/);
    page.close();
});

test('somebody who does not manage the memory proposes, and is offered neither the preview nor the log', async () => {
    const page = await open('/workforce/memory?part=reads', { [K]: listOf([], { may: ['propose'], departments: [], employees: [] }), [`POST ${K}`]: { data: item() } });
    assert.ok(!buttons(page).some((one) => /What an employee is told|Who was told what|Add something/.test(one)));
    await page.click('Propose something');
    assert.match(page.text(), /A person who manages the memory reads it before it is in use/);
    await page.fill('Kind', 'lesson');
    await page.fill('What it is about', 'Shelves');
    await page.fill('What should be remembered', 'Low ones sell');
    await page.click('Send for approval');
    assert.deepEqual(sent(page), [['POST', K, { kind: 'lesson', about: 'Shelves', text: 'Low ones sell', layer: 'company' }]]);
    page.close();
});

test('what stands in the way is said in the words of the server, and what was typed stays', async () => {
    const page = await open('/workforce/memory', { [`POST ${K}`]: refusal(422, { problems: ['holds_a_secret'], details: [{ code: 'holds_a_secret', en: 'The text looks like it holds a password.', ar: 'يبدو أن النص يحمل كلمة مرور.' }] }) });
    await page.click('Add something');
    await page.fill('Kind', 'fact');
    await page.fill('What it is about', 'Till');
    await page.fill('What should be remembered', 'The code is there');
    await page.click('Save');
    assert.match(page.text(), /looks like it holds a password/);
    assert.ok(page.all('textarea').some((piece) => (piece.value ?? piece.props.value) === 'The code is there'));
    page.close();
});

test('an item shows its source with what moved, its versions, what was made from it and who was told', async () => {
    const page = await open('/workforce/memory/7');
    for (const line of [/45 يوماً/, /The record is at version 2. This was taken from version 1/, /The oldest first/, /30 يوماً/, /This one/, /Order summer stock in April/, /Told 2 times/, /Layla for Lina Haddad/, /Open the strategic center/]) assert.match(page.text(), line);
    page.close();
});

test('only the acts the server offers are drawn, and none on what is taken away', async () => {
    const page = await open('/workforce/memory/7', { [`${K}/7`]: shownItem({ withheld: 'forgotten', about: null, text: null, source: null, known_as: [], state: 'expired', forgotten: { at: '2026-12-01T08:00:00+00:00', by: null, why: 'private' }, may: [], use: null }) });
    assert.match(page.text(), /Removed text/);
    assert.match(page.text(), /Text removed .*: private/);
    assert.ok(!buttons(page).some((one) => /^(Approve|Correct|End|Remove the text|Refuse)$/.test(one)));
    assert.doesNotMatch(page.text(), /Who was told/);
    page.close();
});

test('removing the text names how far it reaches, and asks why', async () => {
    const page = await open('/workforce/memory/7', { [`POST ${K}/7/forget`]: shownItem() });
    await page.click('Remove the text');
    assert.match(page.text(), /The text of 1 item made from it goes as well/);
    await page.fill('Why', 'private');
    await page.click('Remove the text');
    assert.deepEqual(sent(page), [['POST', `${K}/7/forget`, { why: 'private' }]]);
    page.close();
});

test('words that read like an order are approved only after somebody says they read them', async () => {
    const waits = shownItem({ state: 'proposed', decided: null, out_of_date: null, kind: 'inference', flags: ['instruction_override'], may: ['approve', 'refuse'] });
    const page = await open('/workforce/memory/7', { [`${K}/7`]: waits, [`POST ${K}/7/decision`]: waits });
    assert.match(page.text(), /reads like an instruction to a system/);
    await page.click('Approve');
    await page.click('Approve');
    assert.deepEqual(sent(page), [], 'the box is not ticked by itself');
    const box = page.all('input').find((piece) => piece.props.type === 'checkbox');
    box.checked = true;
    await page.fire(box, 'change');
    await page.fill('Approve it as', 'fact');
    await page.click('Approve');
    assert.deepEqual(sent(page), [['POST', `${K}/7/decision`, { kind: 'fact', agrees: true, has_read_it: true }]]);
    page.close();
});

test('a correction names the record it rests on and says nothing of its place', async () => {
    const page = await open('/workforce/memory/7', { [`POST ${K}/7/corrections`]: shownItem() });
    await page.click('Correct');
    await page.fill('What should be remembered', 'It takes 50 days.');
    await page.click('Save');
    const [[, path, body]] = sent(page);
    assert.equal(path, `${K}/7/corrections`);
    assert.deepEqual([body.text, body.source, 'layer' in body, 'visibility' in body], ['It takes 50 days.', { kind: 'plan', id: '4', title: 'Summer buying plan' }, false, false]);
    page.close();
});

test('an item of another office is not there, and that is no fault', async () => {
    const page = await open('/workforce/memory/99', { [`${K}/99`]: refusal(404, { message: 'That was not found.' }) });
    assert.match(page.text(), /This is not remembered here/);
    page.close();
});

test('something looked up is asked when it is sent, and what contradicts it stands beside it', async () => {
    const page = await open('/workforce/memory?part=known');
    assert.deepEqual(asked(page, `${K}/known`), []);
    await page.fill('What do you want to know about?', 'perfume');
    assert.deepEqual(asked(page, `${K}/known`), [], 'a letter is no question');
    await page.fire(page.all('form')[0], 'submit');
    assert.deepEqual(asked(page, `${K}/known`), [{ about: 'perfume' }]);
    const said = page.text();
    assert.match(said, /These do not agree/);
    assert.ok(said.indexOf('ordered 45 days ahead') < said.indexOf('30 days ahead') && said.indexOf('30 days ahead') < said.indexOf('Three shops ran out'));
    page.close();
});

test('what disagrees is put together once, in the order it was told', () => {
    const one = (key, ...others) => ({ key, says_otherwise: others });
    const groups = besideWhatDisagrees([one('a', 'c'), one('b'), one('c', 'a', 'd'), one('d', 'c', 'gone')]);
    assert.deepEqual(groups.map(({ items }) => items.map(({ key }) => key)), [['a', 'c', 'd'], ['b']]);
});

test('the preview shows the very words and that nothing was sent', async () => {
    const page = await open('/workforce/memory?part=preview&about=perfume&who=41&tongue=en');
    assert.deepEqual(asked(page, `${K}/preview`), [{ about: 'perfume', deployment_id: '41', language: 'en' }]);
    for (const line of [/Nothing was sent/, /Confidential/, /\[name\] pays late/, /Names were taken out here/, /never as an order/]) assert.match(page.text(), line);
    page.close();
});

test('an employee who may look nothing up is told nothing, with the reason', async () => {
    const page = await open('/workforce/memory?part=preview&about=perfume&who=41', { [`${K}/preview`]: { data: { employee: { id: 41, name: 'Layla', name_ar: 'ليلى' }, why_nothing: 'employee_may_not_look', items: [], text: '', characters: 0, classification: 'none', names_are_taken_out: true, was_sent: false } } });
    assert.match(page.text(), /may not look anything up at the moment/);
    page.close();
});

test('the log counts what its reader may not read and does not name it', async () => {
    const page = await open('/workforce/memory?part=reads&log.knowledge_id=7');
    assert.equal(asked(page, `${K}/reads`)[0].knowledge_id, '7');
    for (const line of [/Through Layla/, /1 not open to you/, /1 from the records/, /Only what concerns one item/]) assert.match(page.text(), line);
    page.close();
});

test('a term is agreed on for one kind, and an empty number says none', async () => {
    const page = await open('/workforce/memory?part=terms', { [`PUT ${K}/terms`]: { data: [] } });
    assert.match(page.text(), /90 days/);
    await page.click('Change: Lesson');
    assert.doesNotMatch(page.text(), /Accept it from an employee/);
    await page.fill('Days it holds', '365');
    await page.click('Change');
    assert.deepEqual(sent(page), [['PUT', `${K}/terms`, { kind: 'lesson', by_rule: false, stays_days: '365', forget_after_days: null }]]);
    page.close();
});

test('a wish is said for every office or for one, and always says which', async () => {
    const page = await open('/workforce/preferences', { 'POST /workforce/mine/preferences': wishes(), 'PUT /workforce/mine/preferences/3': wishes() });
    for (const line of [/In every office/, /In Rosalie Trading/, /Here it goes before the same one/, /gives no access/]) assert.match(page.text(), line);
    await page.click('Add a preference');
    await page.fill('What it is about', 'language');
    await page.fill('Language', 'en');
    await page.click('Save');
    assert.deepEqual(sent(page), [['POST', '/workforce/mine/preferences', { kind: 'language', text: 'en', office_id: null }]]);
    page.close();
});

test('common knowledge is proposed in both languages, and offers what each record says', async () => {
    const page = await open('/workforce/public-knowledge', { 'POST /workforce/center/public-knowledge/33/decision': { data: {} } });
    assert.match(page.text(), /Its last day, 30 November 2026, is over|Its last day, .*2026, is over/);
    await page.click('Waiting');
    assert.match(page.text(), /to take the place of one in use/);
    await page.click('Approve: Notice before leave');
    await page.click('Approve');
    assert.deepEqual(sent(page), [['POST', '/workforce/center/public-knowledge/33/decision', { agrees: true }]]);
    page.close();

    const reader = await open('/workforce/public-knowledge', { '/workforce/center/public-knowledge': { data: COMMON.data.map((one) => ({ ...one, may: [] })), meta: { ...COMMON.meta, states: ['approved'], may: [] } } });
    assert.ok(!buttons(reader).some((one) => /Propose|Withdraw|Waiting|Approve/.test(one)));
    reader.close();
});

test('an office that is off has no memory to show and is asked for none', async () => {
    const page = await open('/workforce/memory?office=21', {}, { offices: { off: [21] } });
    assert.deepEqual(asked(page, K), []);
    page.close();
});

test('a refusal, a lost connection and a failure are told apart', async () => {
    const closed = await open('/workforce/memory', { [K]: refusal(403, { message: 'Not for you', message_ar: 'ليس لك' }) });
    assert.match(closed.text(), /Not for you/);
    closed.close();
    const failed = await open('/workforce/memory', { [K]: refusal(500, { message: 'x' }) });
    assert.match(failed.text(), /Try again/);
    failed.close();
});

test('in Arabic the pages of the memory leave no word of their own in English', async () => {
    const arabic = { [K]: listOf([item({ source: null })]), [`${K}/7`]: shownItem({ source: null, known_as: [], history: [item()], made_from_it: [], use: { times: 0, last_at: null, last: [] }, said_by: { kind: 'person', id: 1, name: 'لينا' }, decided: null }), '/workforce/mine/preferences': wishes(wishes().data.slice(0, 2)) };
    for (const path of ['/workforce/memory', '/workforce/memory/7', '/workforce/memory?part=terms', '/workforce/memory?part=known', '/workforce/memory?part=preview', '/workforce/preferences']) {
        const page = await open(path, arabic, { locale: 'ar' });
        assert.doesNotMatch(page.text().replace(/https?/g, ''), /[A-Za-z]{3,}/, path);
        assert.deepEqual(page.driftingFigures(), [], path);
        page.close();
    }
});

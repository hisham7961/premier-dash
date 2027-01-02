/* What waits and what is in force, one version with what is new in it, and a connector written step by step and tried. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { enterpriseCenter } from '../../../testing/enterprise.mjs';
import { plain } from '../../../testing/enterpriseViews.mjs';
import { BOXES, boxesFor, entryOf, fieldOf, restOf, shown, valueAt, whole } from '../../../lib/enterprise/builder.js';

const said = (text, key = 'x') => ({ key, text, text_ar: `ع ${text}` });
const names = { en: 'Shop of invention', ar: 'متجر مخترع' };
const at = '/enterprise/companies/7/builder';
const open = (path, answers, rest = {}) => openPage(path, { answers: { '/enterprise/center': enterpriseCenter(), ...answers }, ...rest });
const read = (page) => plain(page.text());

const version = (over = {}) => ({
    id: 3, key: 'own7_shop', names, version: 2, state: 'waiting', state_label: said('Waiting for approval'), datasets: [{ key: 'orders', label: said('Orders of a store') }], is_own: true, is_shared: false,
    because: 'The shop asks by another word now', written_by: 'Noor', written_at: '2026-12-22T08:00:00Z', decided_by: null, decided_at: null, approval_id: 9, may: [], ...over,
});
const whole2 = (over = {}) => version({
    asks: { hosts: ['api.shop.example'], questions: ['GET /orders'], rights: ['read:orders'], fills: [] }, follows: 1, counts: {}, proven: [{ dataset: 'orders', label: said('Orders of a store'), came: 2, taken: 1, refused: 1, at: '2026-12-22T08:00:00Z', still_holds: false }],
    difference: [
        { what: 'field', what_label: said('Field'), change: 'changed', change_label: said('Changed'), at: 'datasets.orders.map.total', where: said('Orders: Amount'), before: 'total', now: 'sum' },
        { what: 'host', what_label: said('Server'), change: 'added', change_label: said('New'), at: 'hosts.0', where: said('Servers'), before: null, now: 'api.shop.example' },
    ], ...over,
});

const kinds = (...all) => all.map((key) => ({ key, as: 'text', name: said(key) }));
const step = (key, part, over = {}) => ({ key, name: said(`Step ${key}`), says: said(`About ${key}`), is_optional: key === 'messages', part, words: { own: [], of_a_dataset: [], ...over }, problems: [] });
const proposal = (over = {}) => ({
    id: 5, key: 'own7_shop', names, state: 'open', state_label: said('Being written'), came_from: said('Written by hand'), waiting: 1, datasets: [{ key: 'orders', label: said('Orders of a store') }], by: 'Noor', begun_at: null, changed_at: '2026-12-22T08:00:00Z',
    follows: null, became: null, lock_version: 4, may: ['write', 'drop'], problems: 0, left_out: [{ why: 'changes_something', says: said('Questions that change something'), times: 3 }], open: [{ code: 'limits', says: said('How fast it may be asked is not told.') }], questions_found: [], rights_found: [], proven: [],
    pages: [{ address: 'https://docs.shop.example/orders', title: null, read: false, read_on: null, why: said('There is nothing at this address.') }],
    lines: [
        { id: 1, at: 'datasets.orders.map.total', where: said('Orders: Amount'), step: 'fields', value: ['sum', 'money'], because: said('It is called so.'), sure: 'likely', sure_label: said('Likely'), by: said('By its name'), passage: 'sum: the whole', source: null, needs_a_person: true, state: 'waiting', state_label: said('Waits for you') },
        { id: 2, at: 'rows', where: said('Orders: Rows'), step: 'questions', value: 'data', because: said('It says so.'), sure: 'sure', sure_label: said('Sure'), by: said('By its name'), passage: null, source: null, needs_a_person: false, state: 'taken', state_label: said('Taken on') },
    ],
    steps: [
        step('system', { names, area: 'own', api: { version: '1', read_on: '2026-12-22' } }, { own: kinds('names', 'gaps') }), step('host', { hosts: ['api.shop.example'], settings: [{ key: 'shop', names }] }, { own: kinds('hosts', 'settings') }),
        step('sign_in', { auth: { kind: 'bearer', secrets: [{ key: 'token', names: { en: 'Reading key', ar: 'مفتاح القراءة' } }], reads: ['read:orders'] } }, { own: kinds('auth') }),
        step('questions', { datasets: { orders: { ask: { path: '/orders', query: { limit: '{size}' } }, rows: 'data', must: ['data'] } } }, { of_a_dataset: kinds('ask', 'rows', 'must') }),
        step('fields', { datasets: { orders: { map: { key: 'id', total: ['sum', 'money'], odd: 'left.alone' }, says: { en: 'x' } } } }, { of_a_dataset: kinds('map', 'says') }), step('messages', {}, { own: kinds('messages') }),
    ], ...over,
});
const known = { data: { contracts: [{ key: 'own_shop', names: { en: 'Shop of our own', ar: 'متجر خاص بنا' }, version: 1, contract: 'v1', datasets: [], documents: [] }], datasets: [{ key: 'orders', name: said('Orders of a store'), fields: [{ key: 'total', name: said('Amount'), type: 'decimal', must: true }, { key: 'state', name: said('State'), type: 'one_of', must: true }], children: [] }] } };
const writing = (over, more = {}) => ({ [`${at}/proposals/5`]: { data: proposal(over) }, [`${at}/beginnings`]: known, [`${at.replace('/builder', '')}/sources`]: { data: [] }, ...more });

test('a step becomes boxes and comes back as it was, with what has no box kept beside them', () => {
    const part = { ask: { path: '/orders', query: { limit: '{size}' }, headers: { a: 'b' } }, rows: '', must: ['data'] };
    const boxes = boxesFor(BOXES.questions.dataset, part);
    const values = Object.fromEntries(boxes.map((box) => [box.at, shown(valueAt(part, box.at), box)]));
    assert.equal(values['ask.query'], 'limit = {size}');
    assert.deepEqual(whole(restOf(part, boxes), boxes, values), part);
    // A query that no box could show whole stays text, and is not lost.
    const odd = { ask: { path: '/x', query: { ids: ['a', 'b'] } }, rows: 'data' };
    const few = boxesFor(BOXES.questions.dataset, odd);
    assert.ok(!few.some(({ at: place }) => place === 'ask.query'));
    assert.deepEqual(whole(restOf(odd, few), few, Object.fromEntries(few.map((box) => [box.at, shown(valueAt(odd, box.at), box)]))), odd);
    assert.equal(whole('{no json', [], {}), null);
});

test('one field is a row of three, and one that is told in another way keeps its own words', () => {
    for (const entry of ['id', ['sum', 'money:minor'], { 0: 'state', one_of: { new: 'open' } }, { first_of: ['a', 'b'] }, ['a', 'moment', { x: 1 }]]) assert.deepEqual(entryOf(fieldOf(entry)), entry);
    assert.equal(entryOf(fieldOf(undefined)), undefined);
});

test('the list says what waits, what is in force and what is being written, and one is begun with a contract', async () => {
    const sent = [];
    const page = await open('/enterprise/connectors/written?entity=7', {
        [`${at}/versions`]: { data: [version(), version({ id: 2, version: 1, state: 'in_force', state_label: said('In force') })], meta: { may_write: true, sees_writing: true } }, [`${at}/proposals`]: { data: [proposal()], meta: { may_write: true } }, [`${at}/beginnings`]: known,
        [`POST ${at}/proposals`]: ({ body }) => { sent.push(body); return { data: proposal() }; }, ...writing(),
    });
    const text = read(page);
    for (const words of ['Shop of invention', 'Version 2', 'Waiting for your approval', 'Version 1', 'In force', 'Orders of a store', 'One proposed line waits for you', 'The shop asks by another word now']) assert.ok(text.includes(words), words);
    await page.click('Write a connector');
    await page.fill('Name in English', 'Second shop');
    await page.fill('Name in Arabic', 'متجر ثان');
    await page.fill('Short name', 'second');
    await page.fill('Begin with a contract', 'own_shop');
    await page.click('Begin');
    page.close();
    assert.deepEqual(sent, [{ name: 'second', contract: 'own_shop', names: { en: 'Second shop', ar: 'متجر ثان' } }]);
});

test('whoever may only read is asked for nothing that is refused to them', async () => {
    const page = await open('/enterprise/connectors/written?entity=7', { [`${at}/versions`]: { data: [], meta: { may_write: false, sees_writing: false } } });
    const text = read(page);
    page.close();
    assert.ok(text.includes('No connector of your own was written yet') && text.includes('Whoever may write connectors begins one.') && !text.includes('Write a connector') && !text.includes('Being written'));
});

test('a version shows its server before its fields, and goes back only on a yes', async () => {
    const sent = [];
    const page = await open('/enterprise/connectors/written/3?entity=7', { [`${at}/versions/3`]: { data: whole2({ state: 'in_force', state_label: said('In force'), may: ['go_back', 'stop'] }) }, [`POST ${at}/versions/3/back`]: () => { sent.push('back'); return { data: whole2() }; } });
    const text = read(page);
    for (const words of ['api.shop.example', 'GET /orders', 'read:orders', 'Different from version 1', '2 came, 1 fitted, 1 did not.', 'Changed since the try']) assert.ok(text.includes(words), words);
    assert.ok(text.indexOf('Servers New') < text.indexOf('Orders: Amount') || text.indexOf('Orders: Amount') > text.indexOf('Different from version 1'));
    await page.click('More: Shop of invention, version 2');
    await page.click('Go back one version');
    assert.deepEqual(sent, []);
    assert.ok(read(page).includes('Go back to the version before?'));
    page.close();
});

test('proposed lines are taken on by a person, and a step is kept with what has no box', async () => {
    const sent = [];
    const page = await open('/enterprise/connectors/writing/5?entity=7', writing({}, {
        [`POST ${at}/proposals/5/lines`]: ({ body }) => { sent.push(body); return { data: proposal({ lines: [], lock_version: 5 }) }; },
        [`PUT ${at}/proposals/5/steps/fields`]: ({ body }) => { sent.push({ ...body, part: JSON.parse(body.part) }); return { data: proposal({ lines: [], lock_version: 6 }) }; },
    }));
    const text = read(page);
    for (const words of ['Orders: Amount', '["sum","money"]', 'sum: the whole', 'Questions that change something: 3', 'There is nothing at this address.', 'How fast it may be asked is not told.', 'One proposed line waits for you']) assert.ok(text.includes(words), words);
    await page.fill('All of them', true);
    await page.click('Take these on');
    assert.ok(read(page).includes('About system'), 'with no line left to look at, a step is in hand');
    await page.click('Step fields');
    await page.fill('Place of State', 'status');
    await page.fire(page.all('form')[0], 'submit');
    page.close();
    assert.deepEqual(sent[0], { take: [1], leave: [], lock_version: 4 });
    assert.deepEqual(sent[1], { part: { datasets: { orders: { says: { en: 'x' }, map: { odd: 'left.alone', key: 'id', total: ['sum', 'money'], state: 'status' } } } }, lock_version: 5 });
});

test('an example shows its first rows and what is refused, and nothing of a person', async () => {
    const seen = {
        dataset: { key: 'orders', label: said('Orders of a store') }, asked: false, came: 2, taken: 1, refused_all: 1, goes_on: false, missing: ['cursor'], undescribed: [{ place: 'note', seen: 1 }], unknown_words: [{ word: 'parked', times: 1 }], untold: [],
        rows: [{ key: 'A-1', seen_at: null, fields: [{ field: 'total', label: said('Amount'), type: 'decimal', value: '12.500' }, { field: 'customer', label: said('Customer'), type: 'person', value: 'told' }] }], refused: [{ key: 'A-2', field: 'total', why: 'not_a_number', label: said('Amount'), says: said('This is no number.') }],
    };
    const page = await open('/enterprise/connectors/writing/5?entity=7', writing({}, { [`POST ${at}/proposals/5/example`]: ({ body }) => { assert.equal(body.dataset, 'orders'); return { data: seen }; } }));
    await page.fill('An example answer', '{"data":[]}');
    await page.click('Show the first rows');
    const text = read(page);
    page.close();
    for (const words of ['2 rows came: 1 fit, 1 are refused.', '12.500', 'Of a person, not shown', 'This is no number.', 'parked', 'The example is not kept.']) assert.ok(text.includes(words), words);
    assert.ok(!text.includes('told 1'));
});

test('an example that brought one row says so in the words of one', async () => {
    const seen = { dataset: { key: 'orders', label: said('Orders of a store') }, asked: false, came: 1, taken: 1, refused_all: 0, goes_on: false, missing: [], undescribed: [], unknown_words: [], untold: [], rows: [{ key: 'A-1', seen_at: null, fields: [] }], refused: [] };
    const page = await open('/enterprise/connectors/writing/5?entity=7', writing({}, { [`POST ${at}/proposals/5/example`]: { data: seen } }));
    await page.fill('An example answer', '{"data":[]}');
    await page.click('Show the first rows');
    const text = read(page);
    page.close();
    assert.ok(text.includes('One row came: 1 fit, 0 refused.'));
});

test('in Arabic every page is in Arabic, and no figure drifts', async () => {
    const pages = [
        ['/enterprise/connectors/written/3?entity=7', { [`${at}/versions/3`]: { data: whole2({ may: ['withdraw'] }) } }, ['متجر مخترع، النسخة 2', 'سحب']],
        ['/enterprise/connectors/writing/5?entity=7', writing(), ['أسطر مقترحة', 'جرّبه', 'تسليم للاعتماد']],
        ['/enterprise/connectors/writing/5?entity=7', writing({ lines: [], waiting: 0 }), ['حفظ الخطوة', 'لا ينقص شيء', 'جاهز للتسليم']],
    ];

    for (const [path, answers, words] of pages) {
        const page = await open(path, answers, { locale: 'ar' });
        const text = read(page);
        const drifts = page.driftingFigures();
        page.close();
        for (const one of words) assert.ok(text.includes(one), one);
        assert.deepEqual(drifts, []);
        assert.ok(!/enterprise\.builder/.test(text), 'a key stands where words should');
    }
});

test('what went in by itself stands open above what was answered, and only a person says that it is right', async () => {
    const sent = [];
    const line = (id, state, label) => ({ id, at: `x.${id}`, where: said(`Place ${id}`), step: 'questions', value: `value-${id}`, because: said('It says so.'), sure: 'likely', sure_label: said('Likely'), by: said('From the pages'), passage: `words-${id}`, source: null, needs_a_person: false, state, state_label: said(label) });
    const lines = [line(1, 'stood', 'Filled in by itself'), line(2, 'stood', 'Filled in by itself'), line(3, 'taken', 'Taken on')];
    const page = await open('/enterprise/connectors/writing/5?entity=7', writing({ lines, waiting: 0 }, { [`POST ${at}/proposals/5/lines`]: ({ body }) => { sent.push(body); return { data: proposal({ lines: [], lock_version: 5 }) }; } }));
    const text = read(page);
    assert.match(text, /Filled in by themselves: 2\. Look at them\./);
    assert.match(text, /1 answered/);
    assert.match(text, /words-1/);
    assert.doesNotMatch(text, /Nothing of this counts/);
    await page.click('These are right');
    page.close();
    assert.deepEqual(sent.map(({ take, leave }) => [take, leave]), [[[1, 2], []]]);
});

test('a version says what of it was not tried, what is shown in part and that others no longer begin with it', async () => {
    const told = whole2({ state: 'left', shared_says: said('Still shared, and no longer in force.'), not_shown: 7, proven: [{ dataset: 'orders', label: said('Orders of a store'), came: 2, taken: 2, refused: 0, at: '2026-12-22T08:00:00Z', still_holds: true, without: [{ key: 'parts', label: said('Asked in parts') }] }] });
    told.difference[0].is_part = true;
    const page = await open('/enterprise/connectors/written/3?entity=7', { [`${at}/versions/3`]: { data: told } });
    const text = read(page);
    page.close();
    for (const words of [/Not tried: Asked in parts\./, /only the part that differs is shown/, /not listed here: 7/, /Still shared, and no longer in force\./]) assert.match(text, words);
});

test('of several versions that wait each says why, by whom and whose it is', async () => {
    const page = await open('/enterprise/connectors/written?entity=7', { [`${at}/versions`]: { data: [version({ is_own: false }), version({ id: 4, version: 5, because: 'The bank moved its answers', written_by: 'Salem' })], meta: { may_write: false, sees_writing: false } } });
    for (const words of [/The shop asks by another word now/, /The bank moved its answers/, /Salem/, /another company/i]) assert.match(read(page), words);
    page.close();
});

test('a version whose differences are not all shown is not called the same as before', async () => {
    const page = await open('/enterprise/connectors/written/3?entity=7', { [`${at}/versions/3`]: { data: whole2({ difference: [], not_shown: 2 }) } });
    assert.doesNotMatch(read(page), /Nothing differs|nothing is different/i);
    page.close();
});

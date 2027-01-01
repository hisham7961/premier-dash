/* What happened with its trace, what follows of it, and the addresses at which providers tell. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { enterpriseCenter } from '../../../testing/enterprise.mjs';
import { plain } from '../../../testing/enterpriseViews.mjs';
import { factOf, worstOf } from '../../../lib/enterprise/hub.js';

const w = (code, en) => ({ code, en, ar: `ع ${en}` });
const turn = (state, over = {}) => ({ hearer: w('guardians', 'The guardians'), state: w(state, { done: 'Heard', set_aside: 'Set aside', waiting: 'Waiting' }[state]), why: null, came: state === 'done' ? w('woken', 'They look at the company') : null, tries: 0, next_at: null, ended_at: null, ...over });
const event = (id, over = {}) => ({
    id, type: w('order.new', 'A new order'), severity: w('info', 'For information'), occurred_at: '2026-12-20T08:00:00Z', received_at: '2026-12-20T08:01:00Z', source: { id: 3, name: 'Store of invention' },
    about: w('commerce.orders', 'Orders'), about_key: `INV-${id}`, is_withheld: false, turns: [turn('done')],
    facts: [{ key: 'amount', name: w('amount', 'Amount'), kind: 'amount', value: '12.500000', currency: 'KWD', decimals: 3, words: null }], ...over,
});
const at = '/enterprise/companies/7';
const meta = {
    current_page: 1, last_page: 1, per_page: 50, total: 2, types: [w('order.new', 'A new order')], severities: [w('info', 'For information')], turns: [w('set_aside', 'Set aside')], hearers: [w('guardians', 'The guardians'), w('employees', 'AI employees')],
    sources: [{ id: 3, name: 'Store of invention' }], health: { state: 'aside', minutes: 0, due: 0, aside: 1, held_back: 2 }, may: ['again'],
};
const LIST = { '/enterprise/center/hub-health': { data: { state: 'behind', minutes: 14, due: 9, aside: 0, held_back: 0, checked_at: '2026-12-22T09:00:00Z' } }, [`${at}/events`]: { data: [event(1), event(2, { turns: [turn('done'), turn('set_aside', { hearer: w('employees', 'AI employees'), why: w('keeps_failing', 'It kept failing') })] })], meta } };
const open = (path, answers, rest = {}) => openPage(path, { answers: { '/enterprise/center': enterpriseCenter(), ...answers }, ...rest });
const read = (page) => plain(page.text());

test('an amount keeps the decimals of its currency, and the gravest of those who heard speaks for an event', () => {
    assert.match(plain(factOf(event(1).facts[0], 'en')), /^12\.500 KWD$/);
    assert.match(plain(factOf({ kind: 'amount', value: '9.5', currency: 'EUR', decimals: 2, words: null }, 'en')), /^9\.50 EUR$/);
    assert.equal(worstOf([turn('done'), turn('waiting'), turn('set_aside')]).state.code, 'set_aside');
    assert.equal(worstOf([]), null);
});

test('what happened says what came of it, and several are played again once it is said what would come of that', async () => {
    const sent = [];
    const page = await open('/enterprise/events?entity=7', {
        ...LIST,
        [`POST ${at}/events/foresee`]: { data: { happens: 1, each: [{ event_id: 1, hearer: w('guardians', 'The guardians'), what: w('had_it', 'Had it already') }, { event_id: 2, hearer: w('employees', 'AI employees'), what: w('heard_again', 'Hears it again') }] } },
        [`POST ${at}/events/again`]: ({ body }) => { sent.push(body); return { data: { id: 1 } }; },
    });
    const text = read(page);
    for (const words of ['A new order', 'Orders INV-1', '12.500 KWD', 'Store of invention', 'Set aside', '1 was set aside', '2 are held back', 'In all companies', 'waited for 14 minutes']) assert.ok(text.includes(words), words);

    await page.fill('Choose: A new order INV-1', true);
    await page.fill('Choose: A new order INV-2', true);
    assert.match(read(page), /2 events chosen/);
    await page.click('Play again');
    assert.match(read(page), /1 effect would come of it/);
    await page.fill('Why', 'The rule was corrected');
    await page.click('Play again');
    page.close();
    assert.deepEqual(sent, [{ events: [1, 2], why: 'The rule was corrected', hearer: null }]);
});

test('where nothing would come of it, that is said and nothing is asked', async () => {
    const page = await open('/enterprise/events?entity=7', { ...LIST, [`POST ${at}/events/foresee`]: { data: { happens: 0, each: [] } } });
    await page.fill('Choose: A new order INV-1', true);
    await page.click('Play again');
    assert.match(read(page), /Nothing would come of it/);
    page.close();
});

test('one event is followed from the message to what came of it, and what is withheld says so', async () => {
    const one = event(2, {
        message: { id: 5, kind: 'orders/create', state: w('done', 'Worked off'), received_at: '2026-12-20T08:00:30Z', times: 2, read: [{ ...w('new', 'New'), count: 1 }] }, run_id: null, record_id: 9, version: 1, together: 1, hearers: meta.hearers, may: ['again'],
        again: [{ id: 1, why: 'The rule was corrected', hearer: null, by: { id: 1, name: 'Somebody Invented' }, at: '2026-12-21T08:00:00Z', events: 1, under_way: 0, came: [], each: [{ event_id: 2, hearer: w('guardians', 'The guardians'), what: w('had_it', 'Had it already'), came: null, why: null }] }],
        turns: [turn('done'), turn('set_aside', { hearer: w('employees', 'AI employees'), why: w('keeps_failing', 'It kept failing'), tries: 7 })],
    });
    const page = await open('/enterprise/events/2?entity=7', { [`${at}/events/2`]: { data: one } });
    const text = read(page);
    page.close();
    for (const words of ['A message of the provider', 'orders/create', 'arrived 2 times', 'New: 1', '1 more event came the same way', 'They look at the company', 'It kept failing', 'after 7 failures', 'The rule was corrected', 'Had it already']) assert.ok(text.includes(words), words);

    const closed = await open('/enterprise/events/2?entity=7', { [`${at}/events/2`]: { data: { ...one, message: null, run_id: 4, facts: [], is_withheld: true, about_key: null, again: [], turns: [], may: [] } } }, { locale: 'ar' });
    const quiet = read(closed);
    closed.close();
    for (const words of ['مضمونه لمن يحق له', 'وُجد أثناء قراءة المصدر', 'لا أحد يُبلَّغ بهذا النوع']) assert.ok(quiet.includes(words), words);
    assert.ok(!quiet.includes('إعادة التبليغ'));
});

test('what follows of a kind is chosen by whoever administers, and goes back to what is usual', async () => {
    const sent = [];
    const row = (code, en, over = {}) => ({ type: w(code, en), usually: w('info', 'For information'), follows: ['guardians'], from: 'info', usual: ['guardians'], is_chosen: false, chosen_at: null, ...over });
    const page = await open('/enterprise/events/follows?entity=7', {
        [`${at}/event-follows`]: { data: [row('order.new', 'A new order', { is_chosen: true, follows: [] })], choices: meta.hearers, severities: [w('info', 'For information'), w('warning', 'Take care')], may: ['choose'] },
        [`PUT ${at}/event-follows/order.new`]: ({ body }) => { sent.push(body); return { data: {} }; },
    });
    assert.match(read(page), /Written down only/);
    assert.match(read(page), /Chosen here/);
    await page.click('As usual again: A new order');
    await page.click('As usual again');
    page.close();
    assert.deepEqual(sent, [{ follows: null }]);
});

test('the line of health says what is turned away and that nothing came yet, and a message keeps back what it is about', async () => {
    const health = (state, turned_away) => ({ state, minutes: 0, due: 0, turned_away, aside: state === 'aside' ? 1 : 0, held_back: 0 });
    for (const [state, away, words] of [['turned_away', 1, /Messages of a provider are turned away/], ['nothing_yet', 0, /Nothing has come in yet/], ['aside', 1, /1 was set aside.*Messages of a provider are turned away/s]]) {
        const page = await open('/enterprise/events?entity=7', { ...LIST, '/enterprise/center/hub-health': { data: health('fine', 0) }, [`${at}/events`]: { data: [], meta: { ...meta, health: health(state, away) } } });
        assert.match(read(page), words);
        page.close();
    }
    const row = { id: 5, kind: 'orders/create', state: w('done', 'Worked off'), why: null, tries: 0, times: 1, dataset: w('orders', 'Orders'), key: null, is_withheld: true, received_at: '2026-12-20T08:00:30Z', next_at: null, read: [], may: [], source: { id: 3, name: 'Store of invention' } };
    const page = await open('/enterprise/messages?entity=7', { [`${at}/hooks`]: { data: [], refused_days: 7 }, [`${at}/messages`]: { data: [row], meta: { current_page: 1, last_page: 1, per_page: 50, total: 1, states: [] } } });
    assert.match(read(page), /for those who may read this area/);
    page.close();
});

const hook = (over = {}) => ({ id: 4, state: w('open', 'Open'), why_not: null, ends_with: 'x9Qa', lock_version: 2, made_by: null, made_at: '2026-12-01T08:00:00Z', secret_at: null, before_until: null, last_at: '2026-12-20T08:00:00Z', is_quiet: false, refused: [], may: ['secret', 'pause', 'close'], ...over });
const door = (over = {}) => ({ source: { id: 3, name: 'Store of invention' }, how: { en: 'Under Notifications of the shop.', ar: 'ضمن إشعارات المتجر.' }, secret_by: 'theirs', tells: [w('commerce.orders', 'Orders')], hook: null, may: ['make'], ...over });
const NONE = { [`${at}/messages`]: { data: [], meta: { current_page: 1, last_page: 1, per_page: 50, total: 0, states: [] } } };

const CAME = { id: 8, kind: 'orders/create', state: w('done', 'Worked off'), why: null, tries: 0, times: 1, dataset: w('commerce.orders', 'Orders'), key: 'INV-7', is_withheld: false, received_at: '2026-12-20T08:00:00Z', next_at: null, read: [], may: [], source: { id: 3, name: 'Store of invention' } };
const ONE = { data: [CAME], meta: { current_page: 1, last_page: 1, per_page: 50, total: 41, states: [w('done', 'Worked off'), w('set_aside', 'Set aside')] } };

test('the addresses and what came are two answers, and the one that fails leaves the other whole', async () => {
    for (const [lost, stays, gone] of [['hooks', ['Orders INV-7'], ['ends with x9Qa']], ['messages', ['ends with x9Qa', 'Store of invention'], ['Orders INV-7', 'No message came yet']]]) {
        const page = await open('/enterprise/messages?entity=7', { [`${at}/hooks`]: { data: [door({ hook: hook(), may: [] })], refused_days: 7 }, [`${at}/messages`]: ONE, [`${at}/${lost}`]: () => new Response('{}', { status: 500 }) });
        const text = read(page);
        for (const words of [...stays, 'Something went wrong', 'Try again', 'Addresses', 'What came']) assert.ok(text.includes(words), `${lost}: ${words}`);
        for (const words of gone) assert.ok(!text.includes(words), `${lost}: ${words}`);
        page.close();
    }
});

test('where nothing is in the way each source says when its last message came, once, and how many came in all is never what a filter left', async () => {
    const page = await open('/enterprise/messages?entity=7', { [`${at}/hooks`]: { data: [door({ hook: hook(), may: [] }), door({ source: { id: 4, name: 'Second store' }, hook: hook({ id: 5, last_at: null }), may: [] })], refused_days: 7 }, [`${at}/messages`]: ONE });
    const text = read(page);
    assert.match(text, /41\s*messages came/);
    assert.equal(text.split('Last message').length - 1, 2, 'once over the days, once for the source that never sent one');
    assert.match(text, /Last message: None yet/);
    page.close();
    const narrowed = await open('/enterprise/messages?entity=7&state=done', { [`${at}/hooks`]: { data: [door({ hook: hook(), may: [] })], refused_days: 7 }, [`${at}/messages`]: ONE });
    assert.ok(!/messages came/.test(read(narrowed)));
    narrowed.close();
});

test('an address is shown once, and closing it before it was copied is asked about', async () => {
    const page = await open('/enterprise/messages?entity=7', {
        ...NONE, [`${at}/hooks`]: { data: [door()], refused_days: 7 },
        [`POST ${at}/sources/3/hook`]: { data: { hook: hook({ state: w('waits', 'Waits for its secret') }), address: 'https://here.example/api/v1/hooks/abc', secret: null, how: door().how, secret_by: 'theirs', tells: [] } },
    });
    assert.match(read(page), /No address yet/);
    assert.match(read(page), /Store of invention can tell by itself/);
    await page.click('An address for Store of invention');
    assert.match(read(page), /Nothing is registered there from here/);
    await page.click('Make an address');
    const shown = read(page);
    assert.ok(page.all('textarea').some(({ props }) => props.value === 'https://here.example/api/v1/hooks/abc'));
    for (const words of ['Enter this at the provider', 'Under Notifications of the shop', 'bring the secret the provider shows back here']) assert.ok(shown.includes(words), words);
    await page.click('Close');
    assert.match(read(page), /Copy it first/);
    await page.click('Close anyway');
    assert.ok(!page.all('textarea').some(({ props }) => String(props.value).includes('hooks/abc')));
    page.close();
});

test('an address says what was turned away and that its provider went quiet, and each message what came of it', async () => {
    const message = { id: 8, kind: 'orders/create', state: w('set_aside', 'Set aside'), why: w('not_there', 'The source has nothing under this number'), tries: 3, times: 1, dataset: w('commerce.orders', 'Orders'), key: 'INV-7', said_at: null, received_at: '2026-12-20T08:00:00Z', worked_at: null, next_at: null, read: [], may: ['again'], source: { id: 3, name: 'Store of invention' } };
    const sent = [];
    const page = await open('/enterprise/messages?entity=7', {
        [`${at}/hooks`]: { data: [door({ hook: hook({ is_quiet: true, refused: [{ ...w('too_old', 'Too old or ahead of the clock'), times: 12, last_at: '2026-12-20T08:00:00Z', off_by: 3600 }] }), may: [] })], refused_days: 7 },
        [`${at}/messages`]: { data: [message], meta: { current_page: 1, last_page: 1, per_page: 50, total: 1, states: [w('set_aside', 'Set aside')] } },
        [`POST ${at}/messages/8/again`]: ({ body }) => { sent.push(body); return { data: {} }; },
        [`PUT ${at}/hooks/4/state`]: ({ body }) => { sent.push(body); return { data: hook() }; },
    });
    const text = read(page);
    for (const words of ['no message told of', 'Turned away in the last 7 days', 'Too old or ahead of the clock: 12', 'off by 60 minutes', 'Orders INV-7', 'nothing under this number']) assert.ok(text.includes(words), words);
    await page.click('Work it off once more: Orders INV-7');
    await page.fill('Why', 'It was restored there');
    await page.click('Work it off once more');
    await page.click('More: Store of invention');
    await page.click('Pause: Store of invention');
    await page.click('Pause');
    page.close();
    assert.deepEqual(sent, [{ why: 'It was restored there' }, { state: 'paused', lock_version: 2 }]);
});

test('events and messages that do not come keep what they are narrowed by, and the way to what an event sets off', async () => {
    const wrong = () => { throw new Error('this does not answer'); };
    const page = await open('/enterprise/events?entity=7&severity=info', { ...LIST, [`${at}/events`]: wrong });
    for (const words of [/What follows/, /In all companies/]) assert.match(read(page), words);
    assert.match(read(page), /Try again|Retry/i);
    await page.fill('How grave', '');
    assert.equal(page.where().query.severity, undefined);
    page.close();
    const list = await open('/enterprise/messages?entity=7&state=set_aside', { [`${at}/hooks`]: { data: [door({ hook: hook(), may: [] })], refused_days: 7 }, [`${at}/messages`]: wrong });
    await list.fill('State', '');
    assert.equal(list.where().query.state, undefined);
    list.close();
    const none = await open('/enterprise/messages?entity=7', { [`${at}/hooks`]: { data: [], refused_days: 7 }, [`${at}/messages`]: wrong });
    assert.ok(read(none).includes('None of the sources of this company can tell by itself.'), read(none));
    none.close();
});

test('that no message came is said while the addresses do not answer', async () => {
    const page = await open('/enterprise/messages?entity=7', { ...NONE, [`${at}/hooks`]: () => { throw new Error('this does not answer'); } });
    assert.match(read(page), /No message came yet\./);
    page.close();
});

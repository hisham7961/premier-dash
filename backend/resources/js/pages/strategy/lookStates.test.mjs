/* What the pages of research and of what is followed say where one half fails, where only a part was counted, and where nobody looked yet. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { strategyCompanies } from '../../testing/strategy.mjs';

const companies = [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }];
const AT = '/strategy/companies/7';
const wrong = () => { throw new Error('this part does not answer'); };
const none = { data: [], meta: { total: 0, current_page: 1, per_page: 25, last_page: 1, asked: null } };
const code = (one, en) => ({ code: one, en, ar: en });
const sentence = (text) => ({ key: text, text, text_ar: text });

async function told(address, answers = {}, over = {}) {
    const view = await openPage(address, {
        companies, selected: [1],
        answers: { '/strategy/center/companies': strategyCompanies(), [`${AT}/choices`]: { data: {} }, ...answers },
        otherwise: none, ...over,
    });
    const text = view.text();
    view.close();

    return text;
}

const KNOWN = { data: { kinds: [code('competitor', 'Competitor')], public_words: [], limits: { usual: { searches: 4, pages: 12 }, most: { searches: 9, pages: 40 } }, readiness: { gaps: [] }, ways: [{ key: 'one', name: 'One', does: 'search', state: 'ready', is_held: false }], is_exploratory: false } };
const searchRun = (over = {}) => ({ id: 3, kind: code('competitor', 'Competitor'), state: code('waiting', 'Waits for its turn'), reason: null, is_exploratory: false, asked_on: '2026-12-28', asked_by: null, steps: 4, steps_over: 0, finds: 0, ...over });
const sent = { id: 1, words: 'face cream price', origin: [], language: 'en', country: 'KW', state: code('answered', 'Answered'), reason: null, hits: [1, 2], cost: null, currency: null, asked_at: '2026-12-28T08:00:00Z' };

test('searches that do not come are not said to be none, and the fold that holds them opens over the fault', async () => {
    const text = await told('/strategy/research?entity=7', { [`${AT}/research`]: KNOWN, [`${AT}/research/runs`]: wrong });

    assert.doesNotMatch(text, /No research|Nothing (has been|was) (looked|searched) for/i);
    assert.equal(text.match(/Try again|Retry/gi)?.length >= 2, true, text);
});

test('where it does not come what research can work with, no way to search is counted', async () => {
    const text = await told('/strategy/research?entity=7', { [`${AT}/research`]: wrong, [`${AT}/research/runs`]: { data: [searchRun()], meta: none.meta } });

    assert.doesNotMatch(text, /of 0 work now/);
    assert.match(text, /New research/);
});

test('a search that waits says so under its day in the drawing', async () => {
    const view = await openPage('/strategy/research?entity=7', { companies, selected: [1], otherwise: none, answers: { '/strategy/center/companies': strategyCompanies(), [`${AT}/research`]: KNOWN, [`${AT}/research/runs`]: { data: [searchRun(), searchRun({ id: 4, state: code('finished', 'Finished'), finds: 2 })], meta: none.meta } } });
    const states = view.all('small').filter((one) => /runs__state/.test(String(one.props.class))).map((one) => one.text());
    view.close();

    assert.deepEqual(states, ['Waits for its turn']);
});

test('words that left for a watchlist are read before anybody asked for a search', async () => {
    const answers = { [`${AT}/research`]: KNOWN, [`${AT}/research/runs`]: none };
    const withSome = await told('/strategy/research?entity=7', { ...answers, [`${AT}/research/searches`]: { data: [sent], meta: none.meta } });

    assert.match(withSome, /Words that were sent/);
    assert.match(withSome, /face cream price/);
    assert.doesNotMatch(await told('/strategy/research?entity=7', answers), /Words that were sent/);
});

const find = (id, over = {}) => ({ id, kind: code('competitor', 'Competitor'), name: `Shop ${id}`, name_ar: null, address: null, host: `shop${id}.example`, strength: code('strong', 'Strong'), closeness: code('near', 'Near'), relevance: '70.00', coverage: '60.00', confidence: null, why: [], against: [], is_exploratory: false, places: [], decision: code('confirmed', 'Confirmed'), party_id: id, found_on: '2026-12-20', seen_on: '2026-12-20', ...over });
const finds = (data, total = data.length) => ({ data, meta: { ...none.meta, total, last_page: 3, strengths: [{ ...code('strong', 'Strong'), count: total }], kinds: [], decisions: [], closeness: [] } });

test('of more finds than are drawn, what is counted and that none waits is said of the latest alone', async () => {
    const part = await told('/strategy/finds?entity=7', { [`${AT}/finds`]: finds([find(1), find(2)], 240) });

    assert.match(part, /None of the latest 2 finds waits for an answer/);
    assert.match(part, /of the latest 2 finds/);
    assert.match(part, /the latest 2 of 240/);
    assert.doesNotMatch(part, /No find waits for an answer/);

    const whole = await told('/strategy/finds?entity=7', { [`${AT}/finds`]: finds([find(1), find(2)]) });
    assert.match(whole, /No find waits for an answer/);
});

test('two that were found on one site keep each its own name', async () => {
    const text = await told('/strategy/finds?entity=7', { [`${AT}/finds`]: finds([find(1, { host: 'market.example', name: 'Rose House' }), find(2, { host: 'market.example', name: 'Lily Corner' })]) });

    assert.match(text, /Competitor\s*Lily Corner, /);
});

test('a list of finds or of changes that fails keeps what it is narrowed by', async () => {
    assert.match(await told('/strategy/finds?entity=7&search=rose', { [`${AT}/finds`]: wrong }), /Find by name or site/);

    const text = await told('/strategy/watchlists?entity=7', { [`${AT}/watchlists`]: { data: [list()], meta: METAS }, [`${AT}/watch-changes`]: wrong });
    assert.match(text, /Last 90 days/);
    assert.doesNotMatch(text, /No change was seen in this time/);
});

test('a find nobody worked anything out for says so', async () => {
    const one = { ...find(5), strength: code('weak', 'Weak'), relevance: null, coverage: null, score: null, trend: null, claims: [], evidence: { rows: [], withheld: false }, may_be_the_same: [], is_company_of_the_group: null, decided_by: null, decided_at: null, decided_because: null, last_run_id: null, followed: [] };

    assert.match(await told('/strategy/finds/5?entity=7', { [`${AT}/finds/5`]: { data: one } }), /Not enough is known to say how well it fits/);
});

const METAS = { ...none.meta, stands: [code('fresh', 'Seen on time'), code('stale', 'Late'), code('cannot', 'Cannot be opened'), code('suggested', 'Suggested')], kinds: [], weights: [] };
function list(over = {}) {
    return { id: 2, name: 'Rivals here', name_ar: null, about: code('company', 'The company'), about_name: null, party: null, state: code('watched', 'Followed'), paused_because: null, is_the_centers: false, owner: null, stands: { fresh: 1 }, items: 1, changed_at: null, pages_a_month: null, pages_this_month: 3, pages_expected: 8, priority: code('usual', 'Usual'), tells_from: code('major', 'Major'), threshold: '5.00', languages: [], countries: [], left_out: [], follows_suggestions: true, version: 1, followed: [], latest_changes: [], ...over };
}
const thing = (over = {}) => ({ id: 9, name: 'Cream at Rose House', kind: code('price', 'Price'), way: code('page', 'Reads a page'), state: code('watched', 'Followed'), stands: code('fresh', 'Seen on time'), seen_at: '2026-12-20T08:00:00Z', next_at: null, changed_at: null, last: { asked_at: '2026-12-20T08:00:00Z', came_to: null, reason: null }, because: [], list: { id: 2, name: 'Rivals here', name_ar: null, state: code('watched', 'Followed') }, snoozed_until: null, paused_because: null, ...over });
const moved = (over = {}) => ({ id: 1, item_id: 9, item: 'Cream at Rose House', watched: code('price', 'Price'), kind: code('price', 'Price'), about: 'Cream', said: sentence('The price fell.'), weight: code('major', 'Major'), before: '10.000', now: '8.000', currency: 'KWD', decimals: 3, unit: null, percent: '-20.00', observed_at: '2026-12-28T08:00:00Z', seen_before_at: '2026-12-20T08:00:00Z', published_on: null, happened_on: null, names: [], doubts: [code('offer', 'It may be an offer for a few days.')], ...over });

test('the changes are read while the lists do not answer', async () => {
    const text = await told('/strategy/watchlists?entity=7', { [`${AT}/watchlists`]: wrong, [`${AT}/watch-changes`]: { data: [moved()], meta: none.meta } });

    assert.match(text, /The price fell/);
});

test('what moved says what is doubtful in it where it is drawn, and a list nothing is followed on any more says that', async () => {
    const view = await openPage('/strategy/watchlists/2?entity=7', { companies, selected: [1], otherwise: none, answers: { '/strategy/center/companies': strategyCompanies(), [`${AT}/watchlists/2`]: { data: list({ latest_changes: [moved()] }), meta: METAS } } });
    const [drawn, text] = [view.all('p').filter((one) => /moves__doubt/.test(String(one.props.class))).map((one) => one.text()).join(' '), view.text()];
    view.close();

    assert.match(drawn, /It may be an offer for a few days/);
    assert.match(text, /Nothing is followed on this list yet/);
});

test('a thing that is late says on its list what became of the last try', async () => {
    const late = thing({ stands: code('stale', 'Late'), last: { asked_at: '2026-12-27T08:00:00Z', came_to: null, reason: code('slow', 'The site took too long.') } });

    assert.match(await told('/strategy/watchlists/2?entity=7', { [`${AT}/watchlists/2`]: { data: list({ followed: [late] }), meta: METAS } }), /The site took too long/);
});

test('that no suggestion waits is not said to somebody who may not answer the one that does', async () => {
    const answers = { [`${AT}/watchlists/2`]: { data: list({ followed: [thing(), thing({ id: 10, state: code('suggested', 'Suggested'), stands: code('suggested', 'Suggested'), because: [sentence('It sells the same.')] })] }), meta: METAS } };

    assert.doesNotMatch(await told('/strategy/watchlists/2?entity=7', answers, { permissions: ['dashboard.view', 'strategy.view', 'strategy.view_competitors'] }), /no suggestion waits/);
});

test('what was drawn of a followed thing still says until when it holds and what is doubtful in it', async () => {
    const fact = (value) => ({ attribute: code('price', 'Price'), about: 'Cream', currency: 'KWD', unit: null, place: null, value, decimals: 3, valid_until: '2027-01-15', doubts: [code('offer', 'It may be an offer for a few days.')] });
    const one = { ...thing(), now: { facts: [fact('8.000')], unclear: 0 }, before: { facts: [fact('10.000')] }, history: [moved({ doubts: [] })], changes_in_all: 1, visits: 2, words: null, withheld: null, only: null, country: null, every_hours: 24, priority: code('usual', 'Usual'), own_priority: null, threshold: '5.00', own_threshold: null, owner: null, origin: code('person', 'By a person'), cost: { pages: 2, searches: 1, pages_expected: 0, paid: {} }, find_id: null, address: null, link: null,
        searches: [{ id: 1, words: 'cream price', language: 'en', country: 'KW', state: code('waiting', 'Not sent yet'), reason: null, asked_at: null }] };
    const text = await told('/strategy/watched/9?entity=7', { [`${AT}/watched/9`]: { data: one } });

    assert.match(text, /Holds until Jan 15, 2027/);
    assert.match(text, /It may be an offer for a few days/);
    assert.match(text, /cream price/);
    assert.doesNotMatch(text, /Not sent yet\s*—/);
});

test('a standing nothing is in any more can be taken off again', async () => {
    const text = await told('/strategy/coverage?entity=7&stands=cannot', { [`${AT}/coverage`]: { data: { stands: [{ ...code('fresh', 'Seen on time'), count: 1 }], items: [thing()], cost: { pages: 2, renders: 0, searches: 0, pages_expected: 4, paid: {} } } } });

    assert.match(text, /Nothing fits what is chosen above/);
    assert.match(text, /Show all/);
});

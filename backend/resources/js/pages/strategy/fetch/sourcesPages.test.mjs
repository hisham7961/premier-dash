/*
 * The pages about the public web: what each reader is shown of it, what is never shown, and what a press
 * of a button asks the server.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { strategyCompanies } from '../../../testing/strategy.mjs';

const word = (code, en = code, ar = code) => ({ code, en, ar });
const way = (key, more = {}) => ({ key, does: 'search', provider: null, state: 'ready', reason: null, is_on: true, is_held: false, is_paid: false, last_success_at: null, last_error_at: null, last_error: null, ...more });
const ways = [
    way('plain', { limits: { bytes: 4194304, seconds: 20, seconds_between: 3, pages_a_day: 300 }, read_by_an_older_version: 0 }),
    way('browser', { state: 'not_ready', reason: word('browser_is_not_set_up', 'No browser is set up on this server.', 'لم يُجهَّز متصفح على هذا الخادم.'), limits: { seconds: 20, requests: 120 } }),
    way('lists', { state: 'not_ready', reason: word('no_lists_entered', 'No list has been entered.') }), way('named'),
    way('service', { state: 'ready', is_paid: true, provider: 'Brave Search', service: 'brave', has_key: true, price: '0.005', currency: 'USD', searches_a_day: 50, asked_today: 3, answers_for_it: 'Noura' }),
    way('model', { state: 'off', is_on: false, is_paid: true, price: null, currency: 'USD', searches_a_day: null, asked_today: 0, answers_for_it: null }),
];
const sources = (over = {}) => ({ data: {
    is_allowed_here: true, is_paused: false, may_manage: true, adapters: ways, services: [{ key: 'brave', name: 'Brave Search', terms: 'https://brave.example.test/terms' }], lists: [],
    known_lists: [{ kind: 'open_search', name: 'Open register', address: 'https://register.example.test/find?q={words}', language: 'en', country: 'GB', finds: 'news' }],
    counts: { hosts: 2, pages: 31, closed: 1, resting: 0, visits_in_a_day: 4 }, ...over,
} });
const site = { id: 5, host: 'rival.example.test', kind: word('company_site', 'Site of a business'), publisher: 'Rival', standing: word('open', 'Read'), because: null, standing_since: null, robots: 'read', pages: 1, last_success_at: '2026-06-01T08:00:00Z', last_error_at: null, last_error: null, rests_until: null };
const sites = { data: [site], meta: { total: 1, current_page: 1, last_page: 1, per_page: 25, kinds: [site.kind], reasons: [word('it_asked_us', 'The site asked us')] } };
const visit = { id: 1, what: 'page', state: word('read', 'Read'), reason: null, status: 200, bytes: 900, milliseconds: 80, at: '2026-06-01T08:00:00Z' };
const page = { id: 9, address: 'https://rival.example.test/serum', canonical_address: 'https://rival.example.test/serum', title: 'Serum', language: 'en', market: null, state: word('read', 'Read'), reason: null, access: 'open', visited_at: visit.at, read_at: visit.at, changed_at: visit.at };
const full = { data: { ...site, limits: [word('own_words', 'It speaks of itself.')], with_subdomains: false, closed_paths: [], may_render: true, licence: null, terms_address: null, excerpt_length: null, keep_days: null, keeps_wording: true, seconds_between: null, pages_a_day: null, kinds: sites.meta.kinds, reasons: sites.meta.reasons, visits: [visit], read_pages: [page] } };
const fact = { id: 3, item: 1, attribute: word('price', 'Price', 'السعر'), about: 'Serum 30 ml', value: '18.500', unit: null, currency: 'KWD', place: null, language: 'en', excerpt: 'KD 18.500', method: word('json_ld', 'Structured data', 'بيانات منظمة'), nature: word('claim', 'Said by the publisher', 'ادعاء من الناشر'), doubts: [word('page_shows_another_price', 'The page shows another price', 'تعرض الصفحة سعراً آخر')], happened_on: null, published_on: null, observed_on: '2026-06-01', valid_until: null, translations: [{ language: 'ar', words: 'سيروم', by: 'Model A', on: '2026-06-02' }] };
const read = { data: { ...page, host_id: 5, host: site.host, versions: [{ number: 1, because: 'first', kind: 'html', access: 'open', signs: [], published_on: null, modified_on: null, observed_at: visit.at, digest: 'abc' }], facts: [fact], facts_in_all: 1 } };

const RIGHTS = ['strategy.view', 'strategy.view_sources', 'strategy.manage_research', 'strategy.use_ai'];
const open = (path, { permissions = RIGHTS, answers = {}, ...over } = {}) => openPage(path, {
    companies: [{ id: 1, name: 'First Trading' }], selected: [1], permissions, ...over,
    answers: {
        '/strategy/center/companies': strategyCompanies(), '/strategy/center/sources': sources(), '/strategy/center/sources/sites': sites,
        '/strategy/center/sources/sites/5': full, '/strategy/center/sources/pages/9': read, ...answers,
    },
});
const sent = (page, method) => page.asked.filter((one) => one.method === method);

test('each way says how it stands, whom it asks and what it costs, and why it is not ready', async () => {
    const shown = await open('/strategy/sources');
    const first = shown.text();
    assert.ok(first.includes('No browser is set up on this server.') && !first.includes('Brave Search'), 'the one that waits is read first, and the others are chosen');
    await shown.click('Search service');
    const text = shown.text();

    for (const words of ['No browser is set up on this server.', 'Brave Search', '0.005 USD', 'Entered, and shown to nobody', 'rival.example.test', 'Open register', '31']) assert.ok(text.includes(words), words);
    assert.ok(!/strategy\.fetch\.|undefined|\[object/.test(text), text.match(/strategy\.fetch\.\S+|undefined/)?.[0]);
});

test('the same page is whole in Arabic', async () => {
    for (const path of ['/strategy/sources', '/strategy/sources/sites/5', '/strategy/sources/pages/9']) {
        const text = (await open(path, { locale: 'ar' })).text();
        assert.ok(!/strategy\.fetch\.|undefined|\[object/.test(text), `${path}: ${text.match(/strategy\.fetch\.\S+|undefined/)?.[0]}`);
    }
});

test('a reader who may not manage research is told so where the sites would stand, and nothing asks for them', async () => {
    const shown = await open('/strategy/sources', { permissions: RIGHTS.slice(0, 2), answers: { '/strategy/center/sources': sources({ may_manage: false, known_lists: [] }) } });

    assert.ok(!shown.asked.some(({ path }) => path.endsWith('/sources/sites')));
    assert.ok(!shown.text().includes('Stop all reading'));
    assert.ok(!shown.text().includes('rival.example.test'));
});

test('all reading is stopped with one press', async () => {
    const shown = await open('/strategy/sources', { answers: { 'PUT /strategy/center/sources/pause': sources({ is_paused: true }) } });
    await shown.click('Stop all reading');
    assert.deepEqual(sent(shown, 'PUT').map(({ path, body }) => [path, body]), [['/strategy/center/sources/pause', { paused: true }]]);
});

test('a site shows its rules, visits and pages, and a page its facts with the words they were read from', async () => {
    const one = (await open('/strategy/sources/sites/5')).text();
    for (const words of ['Read, and followed', 'As for every site', 'It speaks of itself.', 'Serum']) assert.ok(one.includes(words), words);

    const two = (await open('/strategy/sources/pages/9')).text();
    for (const words of ['18.500 KWD', 'KD 18.500', 'The page shows another price', 'سيروم', 'Model A', 'First reading']) assert.ok(two.includes(words), words);
});

test('of two ways that cannot be used the second keeps its reason and its act as well', async () => {
    const two = ['lists', 'browser'].map((key) => ({ ...ways.find((one) => one.key === key), is_on: true, state: 'not_ready' }));
    const shown = await open('/strategy/sources', { answers: { '/strategy/center/sources': sources({ adapters: two }) } });
    await shown.click('Browser for pages written by a script');
    const text = shown.text();
    for (const one of ['No browser is set up on this server.', 'Look again']) assert.ok(text.includes(one), one);
    shown.close();
});
